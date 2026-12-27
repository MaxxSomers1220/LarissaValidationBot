<?php
// CLI integration rehearsal with the protected routes and isolated module double from verify.php.
declare(strict_types=1);

use RigbysCloud\LarissaExternalModule\LarissaExternalModule;
use RigbysCloud\LarissaExternalModule\Profiles as P;
use RigbysCloud\LarissaExternalModule\Validation\{Library,Packet,Export};

if (PHP_SAPI!=='cli' || !function_exists('invoke')) exit;

final class QualificationHost extends LarissaExternalModule
{
    public int $calls=0;
    public bool $dropOther=false;

    public function getSelectedCheckboxes(array $row,string $field): array
    {
        ++$this->calls;
        $selected=[];
        foreach ($row as $key=>$value) {
            [$name,$code]=explode('___',$key);
            if ($name===$field && $value==='1' && (!$this->dropOther || $code!=='3')) $selected[]=$code;
        }
        return $selected;
    }

    public function requireInteger($value): int
    {
        ++$this->calls;
        $result=filter_var($value,FILTER_VALIDATE_INT);
        if ($result===false) throw new InvalidArgumentException('PRIVATE_FIXTURE');
        return $result;
    }

    public function escape(array $values): array
    {
        ++$this->calls;
        array_walk_recursive($values,static function (&$entry) {
            if (is_string($entry)) $entry=htmlspecialchars($entry,ENT_QUOTES,'UTF-8');
        });
        return $values;
    }

    public function sanitizeFieldName(string $input): string
    {
        ++$this->calls;
        return preg_replace('/[^A-Za-z0-9_]/','',$input);
    }

    public function convertIntsToStrings(array $row): array
    {
        ++$this->calls;
        return array_map(static fn($v)=>is_int($v)?(string)$v:$v,$row);
    }
}

$oq=new QualificationHost();
$oq->settings=['larissa-environment'=>'DEV','larissa-site-code'=>'DemoLab'];
$site='DEV / DemoLab';
$token=['redcap_csrf_token'=>$oq->token];
$start=$token+['action'=>'start','profile'=>'logic'];
foreach (['all','operational','before','after'] as $profile) {
    check(!array_diff(P\scope('logic'),P\scope($profile)),'automatic inclusion in '.$profile);
}
foreach (['install','security','quick'] as $profile) {
    check(!array_intersect(P\scope('logic'),P\scope($profile)),'isolated scope '.$profile);
}
$oq->super=false;
check(invoke($oq,'profiles','POST',$start)[0]===403,'non-admin logic suite denied');
$oq->super=true;
check(invoke($oq,'profiles','POST',$start,['pid'=>'7'])[0]===403,'project logic suite denied');
check(invoke($oq,'profiles','POST',['action'=>'OQ-EM1'])[0]===403,'individual token required');
check(invoke($oq,'profiles','GET')[0]===200 && !$oq->calls && !$oq->queries && !$oq->writes,'passive profile catalogue');
[$status,$html]=invoke($oq,'profiles','POST',$start+['rule'=>'IGNORED_FIXTURE','expected'=>'IGNORE']);
check($status===200 && str_contains($html,'Logic and functional tests') && $oq->calls===13 &&
    !$oq->queries && $oq->writes===1,'bounded execution on explicit request');
$before=json_decode($oq->logs[0]['lr_evidence'],true,16,JSON_THROW_ON_ERROR);
check(count($before['results'])===14 && array_unique(array_column($before['results'],'status'))===['Pass']
    && !str_contains($oq->logs[0]['lr_evidence'],'IGNORED_FIXTURE'),'fourteen fixed checks');
check(str_contains(invoke($oq,'profiles','POST',$token+['action'=>'OQ-EM1'])[1],'Wait ten') &&
    $oq->calls===13 && $oq->writes===1,'individual checks share cooldown');
$before['executed']=gmdate('c',time()-60);
$before['started_utc']=gmdate('Y-m-d\TH:i:s\Z',time()-60);
$before['sha256']=P\digest($before);
$oq->logs[0]['lr_evidence']=json_encode($before,JSON_THROW_ON_ERROR);

$oq->dropOther=true;
invoke($oq,'profiles','POST',$start+['base'=>$before['run_id']]);
$after=json_decode($oq->logs[1]['lr_evidence'],true,16,JSON_THROW_ON_ERROR);
$change=array_column($after['results'],'comparison','id');
check($oq->calls===26 && $oq->writes===2 && !$oq->queries && $change['OQ-EM1']==='Regression'
    && count(array_filter($change,static fn($label)=>$label==='Unchanged'))===13,'one simulated checkbox regression');

$post=$token+['site'=>$site,'runs'=>['profile/'.$after['run_id']],'primary'=>'profile'];
$view=static fn(string $action,array $args=[])=>invoke($oq,'reports','POST',['action'=>$action]+$args+$post);
[$status,$html]=$view('view');
check($status===200 && str_contains($html,'Logic and functional tests') && str_contains($html,'REDCap framework functions'),
    'unmapped profile shown in workspace');
[$status,$json]=$view('json');
$assessed=json_decode($json,true,24,JSON_THROW_ON_ERROR);
$run=$assessed['runs'][0];
$threshold=$run['rows']['profile/OQ-09'];
check($status===200 && $assessed['baseline']['id']===$before['run_id'] && $assessed['summary']['verified']===0
    && count($assessed['findings']['technical'])===1 && $assessed['findings']['technical'][0]['scoped_id']==='profile/OQ-EM1',
    'actual test findings separate from requirements');
check($threshold['test_group']==='Branching logic' && str_contains($threshold['test_procedure'],'[total_cost] >= 100')
    && str_contains($threshold['actual'],'QA-09-2 100.00 show') && $threshold['check_revision']==='1','frozen threshold and method');
foreach (['OQ-EM4'=>'sanitizeFieldName','OQ-EM5'=>'convertIntsToStrings'] as $id=>$method) {
    $row=$run['rows']['profile/'.$id];
    check($row['test_group']==='REDCap framework functions' && str_contains($row['test_procedure'],$method)
        && $row['check_revision']==='1' && $row['status']==='Pass','frozen native procedure '.$id);
}
foreach (['ALL','OQ','CHG','VSR'] as $code) {
    [$status,$html]=$view('preview',['code'=>$code]);
    check($status===200 && str_contains($html,'Logic and functional tests') && str_contains($html,'profile/OQ-09')
        && str_contains($html,'profile/OQ-EM1') && str_contains($html,$run['document_id'])
        && !str_contains($html,'PRIVATE_FIXTURE'),'test evidence in '.$code);
    if ($code==='OQ') check(str_contains($html,'QA-09-2 100.00 show') &&
        str_contains($html,'[total_cost] &gt;= 100') && str_contains($html,'getSelectedCheckboxes'),'scoped OQ detail');
    if ($code==='CHG') check(str_contains($html,'Regression') && str_contains($html,'Selected codes 1+3')
        && str_contains($html,'Selected codes 1, then 1'),'change detail');
}
[$status,$csv]=$view('csv');
check($status===200 && str_contains($csv,'"test_group","test_name","test_procedure"') &&
    str_contains($csv,'QA-09-2 100.00 show') && str_contains($csv,'getSelectedCheckboxes'),'procedure CSV');

$req=['id'=>'LOCAL-RULE','title'=>'Local workflow','criteria'=>'Field appears on the form.',
    'method'=>'Automated verification','checks'=>['profile/OQ-09'],'expected'=>$threshold['expected'],'review'=>'Reviewed'];
$save=$token+['site'=>$site,'action'=>'save','library_id'=>''];
check(invoke($oq,'requirements','POST',$save+['req'=>$req+['category'=>'IQ','mode'=>'Exact technical criterion']])[0]===422,
    'synthetic checks cannot qualify installation requirements');
check(invoke($oq,'requirements','POST',$save+['req'=>$req+['category'=>'OQ']])[0]===200,'supporting OQ mapping');
$revision=$oq->logs[2]['lr_run'];
$selection=['library_id'=>$revision];
$mapped=json_decode($view('json',$selection)[1],true,24,JSON_THROW_ON_ERROR);
check($mapped['rows']['LOCAL-RULE']['status']==='Observed' && !$mapped['summary']['verified'] &&
    $mapped['rows']['LOCAL-RULE']['evidence'][0]===$threshold,'test result supports local workflow without automatic credit');
check($view('record',['report_head'=>'']+$selection)[0]===200,'save qualification packet');
$frozen=$oq->logs[3]['lr_run'];
$oq->logs=array_slice($oq->logs,2);
foreach (['html','json','csv'] as $format) {
    [$status,$body]=$view('saved',['format'=>$format,'packet_id'=>$frozen,'code'=>'OQ']);
    check($status===200 && str_contains($body,'QA-09-2 100.00 show') && str_contains($body,'getSelectedCheckboxes')
        && str_contains($body,'sanitizeFieldName') && str_contains($body,'convertIntsToStrings'),
        'independent saved evidence '.$format);
}
check($oq->calls===26 && $oq->writes===4 && !$oq->queries,'report generation and replay never ran probes');

// Optional print specimen. Only the fictional host above supplies evidence.
if ($dir=getenv('LARISSA_OQ_PREVIEW')) {
    $example=Library::plan(Library::initial($site),['scope'=>'Offline exercise with simulated REDCap framework methods',
        'change_reference'=>'DEMO-06','change_scope'=>'Simulated loss of checkbox code 3 in the framework test.']);
    $example['example']=true;
    $sample=Packet::build($example,[$run],$assessed['baseline']);
    foreach (['OQ','CHG','VSR','ALL'] as $code) {
        file_put_contents($dir.'/'.$code.'.html',Export::render($sample,$code,'html'));
    }
}
