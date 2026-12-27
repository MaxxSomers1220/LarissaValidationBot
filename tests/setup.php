<?php
// First-use behavior through the real handlers with an in-memory Framework double.
declare(strict_types=1);

use RigbysCloud\LarissaExternalModule\{LarissaExternalModule, Review, SystemVerification};
use RigbysCloud\LarissaExternalModule\Validation\Archive;

if (PHP_SAPI!=='cli' || !function_exists('invoke')) exit;

final class SetupHost extends LarissaExternalModule
{
    public array $settingWrites=[];
    public string $failKey='';
    public bool $silent=false;

    public function setSystemSetting(string $key,string $value): void
    {
        $this->settingWrites[]=$key;
        if ($key===$this->failKey) {
            if ($this->silent) return;
            throw new RuntimeException('PRIVATE_SETUP_FAILURE');
        }
        $this->settings[$key]=$value;
    }
}

(function(): void {
    $get=static fn($m)=>invoke($m,'dashboard','GET',[],[],['HTTP_HOST'=>'prod.private.invalid','SERVER_NAME'=>'localhost'])[1];
    $post=static fn($m,$data)=>invoke($m,'run','POST',$data);
    $form=static function($m) use ($get) {
        $html=$get($m);
        check(preg_match('~<form id="lr-system-form"[^>]*>(.*?)</form>~s',$html,$match),'setup form rendered');
        preg_match_all('~<input [^>]*name="([^"]+)"[^>]*value="([^"]*)"~',$match[1],$fields,PREG_SET_ORDER);
        $params=[];
        foreach ($fields as [, $key,$value]) $params[$key]=html_entity_decode($value,ENT_QUOTES,'UTF-8');
        check(str_contains($match[1],'name="larissa_check" value="setup"'),'native save and verify submit');
        return $params+['larissa_check'=>'setup'];
    };
    $stage='larissa-environment';
    $alias='larissa-site-code';
    $host=new SetupHost();
    $home=$get($host);
    check(!str_contains($home,'prod.private.invalid') && !str_contains($home,'localhost') &&
        !$host->queries && !$host->writes && !$host->settingWrites,'GET never persists a suggestion or uses request host');
    check(str_contains($home,'id="lr-advanced"><summary>Advanced tools') &&
        !str_contains($home,'Services requiring separate verification'),'secondary workflows collapsed');
    if (!defined('REDCAP_VERSION')) {
        check(!str_contains($home,'value="setup"') && $post($host,runPost($host,'setup')+
            ['larissa_stage'=>'DEV','larissa_alias'=>'Lab'])[0]===422 && !$host->settingWrites,'no setup for unknown release');
        return;
    }
    capture('setup.html',$home);
    $fields=$form($host);
    check(!isset($fields['larissa_stage']) && str_contains($home,'<option value="" disabled selected>') &&
        substr_count($home,'<option value=')===6 && !str_contains($home,'name="code"'),'no guessed stage or disabled report menu');
    check(preg_match('/^Site-[a-f0-9]{10}$/D',$fields['larissa_alias']) && $fields['larissa_alias']!==$form($host)['larissa_alias'],
        'independent temporary aliases');
    $data=$fields+['larissa_stage'=>'DEV'];
    check($post($host,$fields)[0]===422,'missing stage');
    foreach ([['larissa_stage'=>'production'],['larissa_stage'=>['DEV']],['larissa_alias'=>[]],
        ['larissa_alias'=>''],['larissa_alias'=>'private.example.invalid'],['larissa_alias'=>'TEST / Lab'],
        ['larissa_alias'=>'1Bad'],['larissa_alias'=>str_repeat('x',25)]] as $bad) {
        [$status,$body]=$post($host,$bad+$data);
        check($status===422 && !str_contains($body,'private.example.invalid'),'invalid setup labels rejected');
    }
    check($post($host,['redcap_csrf_token'=>'']+$data)[0]===403,'setup token required');
    check(invoke($host,'run','POST',$data,['pid'=>'42'])[0]===403,'no setup from project');
    check(invoke($host,'run','POST',$data,[],['HTTP_SEC_FETCH_SITE'=>'cross-site'])[0]===403,'no cross-site setup');
    $host->super=false;
    check($post($host,$data)[0]===403,'setup requires a super user');
    $host->super=true;
    check($host->redcap_module_ajax('larissa-run',$data)['status']===400,'settings unavailable through AJAX');
    check(!$host->settingWrites && !$host->writes && !$host->queries,'all rejected requests are passive');

    $broken=clone $host;
    $broken->failRead=true;
    check($post($broken,$data)[0]===503 && !$broken->settingWrites && !$broken->queries,'unreadable log stops setup');
    $stale=clone $host;
    $stale->settings[$stage]='PROD';
    check($post($stale,$data)[0]===409 && !$stale->settingWrites,'settings changed after render');
    $configured=clone $host;
    $configured->settings=[$stage=>'UAT',$alias=>'Existing'];
    check(!str_contains($get($configured),'value="setup"') && str_contains($get($configured),'value="system"') &&
        $post($configured,runPost($configured,'setup')+$data)[0]===422 && !$configured->settingWrites,'fully configured cannot be relabelled');

    foreach ([$stage=>'STAGING',$alias=>'FixedAlias'] as $key=>$value) {
        $partial=clone $host;
        $partial->settings=[$key=>$value];
        $prefill=$form($partial);
        $locked=$key===$stage?'larissa_stage':'larissa_alias';
        $attempt=$prefill+['larissa_stage'=>'TEST'];
        check($prefill[$locked]===$value && $post($partial,[$locked=>$locked==='larissa_stage'?'PROD':'Other']+$attempt)[0]===422
            && !$partial->settingWrites,'existing field locked on server');
        check($post($partial,$attempt)[0]===303 && $partial->settingWrites===[$key===$stage?$alias:$stage] &&
            $partial->settings[$key]===$value && $partial->queries===1 && $partial->writes===4,'fill only missing label');
    }

    foreach ([$stage,$alias] as $key) {
        $broken=clone $host;
        $broken->failKey=$key;
        $broken->silent=$key===$alias;
        [$status,$body]=$post($broken,$data);
        check($status===503 && !str_contains($body,'PRIVATE_SETUP_FAILURE') && !$broken->queries && !$broken->writes,
            'readback failure prevents capture');
        if ($key===$alias) {
            $broken->failKey='';
            check($broken->settings===[$stage=>'DEV'] && $post($broken,$form($broken))[0]===303 &&
                $broken->settingWrites===[$stage,$alias,$alias],'resume after partial save');
        }
    }

    $host->settings['larissa-api-policy']='Enabled';
    check($post($host,$data+['larissa-target-release'=>'1.2.3'])[0]===303 && $host->queries===1 &&
        $host->writes===4 && $host->settingWrites===[$stage,$alias],'one submission captures first packet');
    $code=$data['larissa_alias'];
    check($host->settings===['larissa-api-policy'=>'Enabled',$stage=>'DEV',$alias=>$code],
        'only approved label keys may be written');
    $packet=(new Archive($host,'DEV / '.$code,Archive::PACKET))->load($host->logs[3]['lr_run']);
    check(!$packet['baseline'] && array_unique(array_column($packet['runs'],'site'))===['DEV / '.$code] &&
        $packet['runs'][0]['rows']['profile/ENV-01']['display_status']==='Observed','confirmed site used without setting a target');
    $screen=$get($host);
    check(str_contains($screen,'Latest verification') && str_contains($screen,'Changes since baseline') &&
        str_contains($screen,'Recent activity') && str_contains($screen,'No comparison is available') &&
        substr_count($screen,'form="lr-reports"')===2 && !str_contains($screen,'value="setup"'),'first system summary');
    check($post($host,$data)[0]===409 && $host->queries===1 && count($host->settingWrites)===2,'replay refused');
    $inspect=invoke($host,'dashboard','GET',[],['larissa_run'=>$host->logs[0]['lr_run']])[1];
    check(str_contains($inspect,'id="lr-advanced" open') && str_contains($inspect,'id="lr-individual" open'),
        'explicit dashboard evidence link opens advanced tools');
    $collision=new SetupHost();
    $collision->logs=[$host->logs[3]];
    [$status,$body]=$post($collision,$data);
    check($status===409 && str_contains($body,'already has evidence') && !$collision->settingWrites &&
        !$collision->queries && !$collision->writes,'setup cannot adopt an existing packet history');
    check($post($collision,['larissa_alias'=>'Fresh-Lab_2']+$data)[0]===303 &&
        $collision->settings[$alias]==='Fresh-Lab_2','unique customized alias on separate history');

    // An older unlabelled dashboard record should remain exportable after setup, never silently adopted.
    $legacy=new SetupHost();
    check($post($legacy,runPost($legacy))[0]===303,'unlabelled dashboard check remains available');
    $run=json_decode($legacy->logs[0]['lr_evidence'],true,16,JSON_THROW_ON_ERROR);
    $run['module']='0.3.6';
    $run['started']-=30;
    $legacy->logs[0]['lr_evidence']=json_encode($run,JSON_THROW_ON_ERROR);
    $oldLog=$legacy->logs[0];
    $initial=$get($legacy);
    check(!str_contains(explode('id="lr-advanced"',$initial)[0],'0.3.6') &&
        str_contains($initial,'Historical evidence') && str_contains($initial,'Save and verify system'),
        'legacy history kept behind advanced tools');
    check($post($legacy,$form($legacy)+['larissa_stage'=>'DEV'])[0]===303 &&
        $oldLog===$legacy->logs[0] && !str_contains($get($legacy),'value="setup"'),'old dashboard history is unchanged');
    [$status,$json]=invoke($legacy,'export','POST',exportPost($legacy,$run['id'],'json'));
    check($status===200 && json_decode($json,true)['module_version']==='0.3.6','pre-setup dashboard export');
})();
