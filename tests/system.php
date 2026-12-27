<?php
// Isolated EM double only. No production logs or REDCap projects.
declare(strict_types=1);

use RigbysCloud\LarissaExternalModule\{Review,SystemVerification};
use RigbysCloud\LarissaExternalModule\Profiles as P;
use RigbysCloud\LarissaExternalModule\Validation\{Archive,Export};

if (PHP_SAPI!=='cli' || !function_exists('invoke')) exit;

(function(): void {
    $host=new QualificationHost();
    $site='DEV / TestSite';
    $view=static fn($m)=>(new SystemVerification($m,Review::context($m)))->overview(false);
    $post=static function($m) use ($view) {
        $runs=array_values(array_filter($m->logs,static fn($r)=>$r['message']==='Larissa verification run'));
        return runPost($m,'system',end($runs)['lr_run']??'empty')+['larissa_system'=>$view($m)['stamp']];
    };
    $submit=static fn($m,$params)=>invoke($m,'run','POST',$params)[0];
    $open=static fn($m,$id,$format='json',$code='ALL')=>invoke($m,'reports','POST',[
        'redcap_csrf_token'=>$m->token,'action'=>'automatic','site'=>$site,'system_id'=>$id,
        'format'=>$format,'code'=>$code
    ]);
    // Age fictional source runs to exercise cooldown boundaries without sleeping.
    $age=static function($m): void {
        foreach ($m->logs as &$event) {
            $run=json_decode($event['lr_evidence'],true,16,JSON_THROW_ON_ERROR);
            if ($event['message']==='Larissa verification run') $run['started']-=30;
            elseif ($event['message']==='Larissa profile verification') {
                $time=strtotime($run['executed'])-30;
                $run['executed']=gmdate('c',$time);
                $run['started_utc']=gmdate('Y-m-d\TH:i:s\Z',$time);
                $run['sha256']=P\digest($run);
            } else continue;
            $event['lr_evidence']=json_encode($run,JSON_THROW_ON_ERROR);
        }
    };
    check(!$view($host)['ready'] && $submit($host,$post($host))===422,'system requires both labels');
    $host->settings=['larissa-environment'=>'DEV','larissa-site-code'=>'TestSite'];
    if (!defined('REDCAP_VERSION')) {
        check(!$view($host)['ready'] && $submit($host,$post($host))===422 && !$host->queries && !$host->writes,
            'unknown release does not group evidence');
        return;
    }
    $first=$post($host);
    check($view($host)['ready'] && !$view($host)['current'] && !$host->calls,'passive empty system view');
    check($submit($host,['larissa_system'=>[]]+$first)===400,'malformed stamp');
    check($submit($host,['larissa_system'=>str_repeat('0',64)]+$first)===409,'stale selection');
    $host->settings['larissa-api-policy']='Enabled';
    check($submit($host,$first)===409,'stale service policy');
    unset($host->settings['larissa-api-policy']);
    $host->super=false;
    check($submit($host,$first)===403 && $open($host,str_repeat('a',24))[0]===403,'system actions require administrator');
    $host->super=true;
    check(!$host->calls && !$host->queries && !$host->writes,'preflight blocks before probes');
    check($submit($host,$first)===303 && $host->writes===4 && $host->queries===1 && $host->calls===13,
        'one bounded action, three confirmed runs and a frozen packet');
    $a=$view($host)['current'];
    check($a['review_id']===$host->logs[0]['lr_run'] && $a['id']===$host->logs[3]['lr_run'] &&
        $a['baseline']==='' && $a['total']===65 && $view($host)['candidate']===$a['profile_id'],'first summary and next baseline');
    $dashboard=invoke($host,'dashboard','GET',[],['larissa_run'=>$a['review_id'],'lr_saved'=>$a['id']])[1];
    check(str_contains($dashboard,'System verification saved') && str_contains($dashboard,$a['id']),'saved redirect');
    check($submit($host,$first)===409 && $submit($host,$post($host))===429 && $host->queries===1,'double submission and cooldown');
    [$status,$original]=$open($host,$a['id']);
    $packet=json_decode($original,true,24,JSON_THROW_ON_ERROR);
    check($status===200 && $packet['library']['revision']===0 && !$packet['example'] && !$packet['rows'] &&
        $packet['summary']['incomplete'] && !$packet['analysis']['available'],'no automatic demonstration or approval');
    check(array_column($packet['runs'],'kind')===['profile','review','self'] && count($packet['runs'][0]['rows'])===46,
        'frozen full profile as primary');
    check(array_keys(array_filter($packet['runs'][0]['rows'],static fn($row)=>!empty($row['installation'])))===
        array_map(static fn($id)=>'profile/'.$id,P\scope('install')),'IQ membership retained at capture');
    check($open($host,$a['id'],'html','IQ')[0]===422,'only the two automatic reports');
    $archive=clone $host;
    $archive->logs=[$archive->logs[3]];
    $reads=$archive->logReads;
    foreach (['html','json','csv'] as $format) foreach (['ALL','CHG'] as $code) {
        [$status,$body]=$open($archive,$a['id'],$format,$code);
        check($status===200 && str_contains($body,$a['id']) && !str_contains($body,$host->token),'archive only '.$format.' '.$code);
    }
    check($archive->logReads===$reads+6 && $archive->calls===13 && $archive->queries===1 && $archive->writes===4,
        'one packet read per export and no live probes or writes');
    $archive->logs[0]['lr_piece1']='tampered';
    check($open($archive,$a['id'])[0]===503,'reject damaged archive');
    check(!$view($archive)['current'] && !$view($archive)['ready'],'damaged payload cannot supply dashboard totals');
    $other=clone $host;
    $other->settings['larissa-site-code']='Other';
    check(!$view($other)['candidate'] && !$view($other)['history'] && $open($other,$a['id'])[0]===422,'site isolation');
    $age($other);
    $standalone=clone $other;
    check($submit($other,$post($other))===303,'new label starts a separate history');
    $isolated=(new Archive($other,'DEV / Other',Archive::PACKET))->load($view($other)['current']['id']);
    check($isolated['runs'][2]['rows']['self/LAR-008']['status']==='Not Verified' && !$isolated['baseline'],
        'system self-check never credits another site');
    invoke($standalone,'profiles','POST',['action'=>'self','redcap_csrf_token'=>$standalone->token]);
    $latest=json_decode(end($standalone->logs)['lr_evidence'],true,16,JSON_THROW_ON_ERROR);
    check(array_column($latest['results'],'status','id')['LAR-008']==='Not Verified','standalone self-check site isolation');
    $age($host);
    $orphan=clone $host;
    array_pop($orphan->logs);
    check(!$view($orphan)['candidate'],'partial combined run never silently promoted');
    $damaged=clone $host;
    $damaged->logs[1]['lr_evidence']='bad';
    check(!$view($damaged)['ready'] && $open($damaged,$a['id'])[1]===$original &&
        $submit($damaged,$post($host))===503 && $damaged->queries===1,'corrupt sources pause execution only');
    $next=$post($host);
    $req=['id'=>'IQ-DB','category'=>'IQ','title'=>'Database connectivity','method'=>'Automated verification',
        'criteria'=>'Check the constant.','expected'=>'One row with the value 1',
        'checks'=>['review/DB-01'],'mode'=>'Exact technical criterion','review'=>'Reviewed'];
    $save=static fn($id,$data)=>invoke($host,'requirements','POST',['site'=>$site,'library_id'=>$id,
        'redcap_csrf_token'=>$host->token,'action'=>'save','req'=>$data,'original'=>$id?'IQ-DB':''])[0];
    check($save('',$req)===200 && $submit($host,$next)===409 && $host->queries===1,'library head protected');
    $lib=end($host->logs)['lr_run'];
    $host->dropOther=true;
    check($submit($host,$post($host))===303,'repeat verification');
    $b=$view($host)['current'];
    $comparison=json_decode($open($host,$b['id'])[1],true,24,JSON_THROW_ON_ERROR);
    check($b['baseline']===$a['profile_id'] && $comparison['analysis']['available'] &&
        $comparison['analysis']['counts']['regression']===1 && $comparison['library']['id']===$lib &&
        $comparison['rows']['IQ-DB']['status']==='Pass','automatic technical comparison and mapped criterion');
    $age($host);
    check($save($lib,['criteria'=>'Confirm the constant result.']+$req)===200,'second local library');
    $host->db='throw';
    check($submit($host,$post($host))===303 && $host->queries===3,'scalar failure captured once');
    $c=$view($host)['current'];
    $revision=json_decode($open($host,$c['id'])[1],true,24,JSON_THROW_ON_ERROR);
    check($revision['previous_library']===$lib && $revision['criteria_changes'] &&
        $revision['runs'][0]['rows']['profile/ENV-03']['status']==='Error' &&
        $revision['runs'][1]['rows']['review/DB-01']['status']==='Error' &&
        !$revision['rows']['IQ-DB']['verified'] && $revision['summary']['incomplete'],'criteria delta separate from technical failure');
    check($open($host,$a['id'])[1]===$original && count($view($host)['history'])===3,'historical replay unchanged');

    // Offline pre-upgrade snapshot in a different release, followed by two system retests.
    $upgrade=new QualificationHost();
    $upgrade->settings=$host->settings;
    $env=P\environment($upgrade);
    $env['redcap']='17.3.4';
    $pre=P\snapshot($env,'before',false,null);
    $repo=new P\LogRepository($upgrade);
    $repo->append($pre);
    check($submit($upgrade,$post($upgrade))===429,'profile cooldown applies to Verify System');
    $age($upgrade);
    $repo->append(P\snapshot($env,'quick',false,null));
    $age($upgrade);
    check($view($upgrade)['candidate']===$pre['run_id'],'exclude partial profiles');
    foreach ([1,2] as $attempt) {
        check($submit($upgrade,$post($upgrade))===303 && $view($upgrade)['current']['baseline']===$pre['run_id'],
            'pre-change reference retained through retest '.$attempt);
        $age($upgrade);
    }
    $missing=clone $upgrade;
    array_shift($missing->logs);
    check($view($missing)['candidate']==='','expired pre-change reference never silently substituted');
    $reset=P\snapshot(P\environment($upgrade),'before',false,null);
    $repo->append($reset);
    check($view($upgrade)['candidate']===$reset['run_id'],'explicit fresh pre-upgrade becomes the next baseline');

    if ($dir=getenv('LARISSA_SYSTEM_PREVIEW')) {
        foreach (['first'=>$packet,'change'=>$comparison,'retest'=>$revision] as $name=>$fixture) {
            $fixture['example']=true;
            foreach (['ALL','CHG'] as $code) {
                file_put_contents($dir.'/'.$name.'-'.$code.'.html',Export::render($fixture,$code,'html'));
            }
        }
    }
})();
