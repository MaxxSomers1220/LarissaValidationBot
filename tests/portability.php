<?php
// Loaded from verify.php after the offline host and module have been initialized.
use RigbysCloud\LarissaExternalModule\{LarissaExternalModule, Facts, Checks, Review, History, Report};
use RigbysCloud\LarissaExternalModule\Profiles as P;
if (PHP_SAPI!=='cli' || !function_exists('invoke')) exit;

$local = new LarissaExternalModule();
$default = Review::context($local);
$observed = Checks::execute($local,'ENV-01',$default);
check($default['target']===Facts::NO_TARGET && str_contains($observed['definitions']['ENV-01'][4],'detection only'),'no implied approval');
check(!str_contains(implode(' ',array_column(Review::assess([],$default,time())['tasks'],'text')),'expected version'),'no release warning without policy');
foreach (['true','TRUE','1','on','off','0','',null,'unknown'] as $signal) {
    $_SERVER=['HTTPS'=>$signal,'HTTP_X_FORWARDED_PROTO'=>'https'];
    $dash=Checks::execute($local,'WEB-01',$default)['results']['WEB-01'];
    $profile=P\execute(P\environment($local),'ENV-05',false)['results'][0];
    $wanted=in_array($signal,['true','TRUE','1','on'],true)?'Pass':'Not Verified';
    check($dash['status']===$wanted && $profile['status']===$wanted && $dash['actual']===$profile['actual'],'proxy agreement');
}
$_SERVER=['HTTPS'=>'on'];
$local->settings=['larissa-environment'=>'UAT','larissa-site-code'=>'North_2',
    'larissa-required-extensions'=>'CURL, json, curl','larissa-target-release'=>'17.3.34'];
$context=Review::context($local);
$env=P\environment($local);
check($env['required']===['curl','json'] && $context['site']==='UAT / North_2','site settings normalized');
$review=Checks::execute($local,'all',$context);
$profileRun=P\snapshot($env,'before',false,null);
$profileRows=array_column($profileRun['results'],null,'fact');
foreach (['ENV-01','ENV-02','DB-01','WEB-01','WEB-02','WEB-03','WEB-04'] as $id) {
    $fact=Facts::REVIEW_KEYS[$id];
    $equivalent=$profileRows[$fact];
    check($review['results'][$id]['status']===$equivalent['status'] &&
        $review['results'][$id]['actual']===$equivalent['actual'],'shared readings '.$fact);
}
check($profileRows['redcap.version']['expected']==='17.3.34','local target in profile');
check($profileRows['database.connectivity']['scoped_id']==='profile/ENV-03','scoped profile key');
$absent=['curl'=>false]+$env;
$missing=P\snapshot($absent,'EXT-3',false,null);
check($missing['results'][0]['status']==='Warning','required extension missing');
$optional=P\snapshot(['required'=>[]]+$absent,'EXT-3',false,$missing);
check(P\displayStatus($optional['results'][0])==='Observed' &&
    $optional['results'][0]['comparison']==='Policy changed','optional is observational');
$unknown=P\snapshot(['curl'=>null]+$absent,'EXT-3',false,null);
check($unknown['results'][0]['status']==='Not Verified','unavailable signal');
try {
    P\snapshot(['site'=>'PROD / West']+$env,'after',false,$profileRun);
    check(false,'cross-environment comparison accepted');
} catch (\InvalidArgumentException $ok) { check(true,'cross-environment blocked'); }
check(invoke($local,'run','POST',runPost($local))[0]===303,'site labelled dashboard');
$stored=(new History($local))->load()[0];
check(Report::document($stored,$context)['results'][2]['scoped_id']==='review/ENV-03','scoped review key');
foreach (['csv','json','html'] as $format) {
    check(str_contains(Report::generate($stored,$format,$context),'UAT / North_2') &&
        str_contains(P\report($profileRun,$format),'UAT / North_2'),'site label in '.$format);
}
$local->settings['larissa-site-code']='Second';
check(!Review::assess([$stored],Review::context($local),time())['full'],'site change invalidates review');
$oldSite=clone $local;
$oldSnap=json_decode($oldSite->logs[0]['lr_evidence'],true);
$oldSnap['schema']=2;
$oldSnap['module']='0.3.3';
$oldSnap['library']='1.1.0';
unset($oldSnap['site']);
$oldSite->logs[0]['lr_evidence']=json_encode($oldSnap);
$prior=(new History($oldSite))->load()[0];
check($prior['site']==='Unspecified' && $prior['target']==='17.3.34' && $prior['module']==='0.3.3','schema 2 target preserved');
foreach (['larissa-site-code'=>'https://example.invalid','larissa-environment'=>'BAD','larissa-target-release'=>'broken','larissa-required-extensions'=>'curl,token'] as $setting=>$invalid) {
    $invalidSite=new LarissaExternalModule();
    $invalidSite->settings[$setting]=$invalid;
    [$code,$content]=invoke($invalidSite,'profiles');
    check($code===422 && !$invalidSite->writes && !str_contains($content,$invalid),'invalid profile setting');
}
if (is_file($root.'/manifest.json')) {
    $pinned=new LarissaExternalModule();
    $pinned->settings['larissa-manifest-sha256']=$pin;
    [$code,$body]=invoke($pinned,'profiles','POST',$selfPost);
    check($code===200 && str_contains($body,'pinned by module setting') && !str_contains($body,$pin),'EM digest without system variable');
}

$features = new LarissaExternalModule();
$GLOBALS['api_enabled']='0';
$GLOBALS['surveys_enabled']='0';
$defaultFeatures=P\environment($features);
foreach (['CFG-01','CFG-02'] as $id) {
    $row=P\execute($defaultFeatures,$id,false)['results'][0];
    check(P\displayStatus($row)==='Observed' && $row['actual']==='Disabled','disabled feature observation');
}
$features->settings=['larissa-api-policy'=>'Enabled','larissa-survey-policy'=>'Disabled'];
$env=P\environment($features);
check(P\execute($env,'CFG-01',false)['results'][0]['status']==='Warning','required API disabled');
check(P\execute($env,'CFG-02',false)['results'][0]['status']==='Pass','survey policy met');
unset($GLOBALS['api_enabled'],$GLOBALS['surveys_enabled']);
check(P\execute(P\environment($features),'CFG-01',false)['results'][0]['status']==='Not Verified','unavailable flag');
$features->settings=['larissa-survey-policy'=>'secret-value'];
[$code,$out]=invoke($features,'profiles');
check($code===422 && !str_contains($out,'secret-value'),'invalid service policy sanitized');
