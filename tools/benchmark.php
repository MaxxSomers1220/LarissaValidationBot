<?php
declare(strict_types=1);

// Offline microbenchmark. Pass a trusted extracted release as argv[1]. Never boot REDCap.
use RigbysCloud\LarissaExternalModule\{Checks,History,LarissaExternalModule,Review};
use RigbysCloud\LarissaExternalModule\Profiles as P;
use RigbysCloud\LarissaExternalModule\Validation\{Archive,Export,Library};

require_once __DIR__.'/../tests/host.php';
$module=new LarissaExternalModule();
$module->folder='larissa_v'.LarissaExternalModule::VERSION;
$module->settings=['larissa-environment'=>'DEV','larissa-site-code'=>'Benchmark'];
invoke($module,'dashboard');
invoke($module,'reports');
$policy=Review::context($module);
$env=P\environment($module);
$history=new History($module);
for ($i=0;$i<25;++$i) $history->save(Checks::execute($module,'all',$policy),[]);

$baseline=P\snapshot($env,'before',false,null);
for ($i=0;$i<26;++$i) {
    $profile=match($i) {
        0=>$baseline,
        25=>P\snapshot($env,'after',false,$baseline),
        default=>P\snapshot($env,'all',false,null),
    };
    $module->log('Larissa profile verification',['lr_run'=>$profile['run_id'],'lr_evidence'=>json_encode($profile,JSON_THROW_ON_ERROR)]);
}
$site=$policy['site'];
$library=Library::plan(Library::initial($site),['scope'=>'Synthetic benchmark']);
for ($i=1;$i<=100;++$i) {
    $id="REQ-$i";
    $library['requirements'][$id]=[
        'id'=>$id,'title'=>"Synthetic check $i",'criteria'=>'Check the recorded reading','expected'=>'Recorded',
        'checks'=>['profile/ENV-01','profile/ENV-02','profile/ENV-03','profile/ENV-04','profile/ENV-05']
    ] + Library::blank();
}
(new Archive($module,$site,Archive::LIBRARY))->append($library,'');
$post=['site'=>$site,'redcap_csrf_token'=>$module->token,'library_id'=>$library['id'],
    'runs'=>['profile/'.$profile['run_id']],'action'=>'json'];
[$status,$json]=invoke($module,'reports','POST',$post);
check($status===200,'benchmark setup');
$packet=json_decode($json,true,24,JSON_THROW_ON_ERROR);
check(count($packet['rows'])===100 && $packet['baseline']['id']===$baseline['run_id'],'baseline selection');
$workloads=[
    'Profiles'=>fn()=>invoke($module,'profiles'),
    'Requirements'=>fn()=>invoke($module,'requirements'),
    'Reports'=>fn()=>invoke($module,'reports'),
    'Selected JSON'=>fn()=>invoke($module,'reports','POST',$post),
    'Packet CSV'=>fn()=>[200,Export::render($packet,'ALL','csv')],
];
$output="Scope              median ms  peak KiB  log reads  bytes\n";
$writes=$module->writes;
$queries=$module->queries;
foreach ($workloads as $label=>$run) {
    $run();
    $times=$peaks=$reads=[];
    for ($i=0;$i<11;++$i) {
        $before=$module->logReads;
        if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
        $start=memory_get_usage();
        $time=hrtime(true);
        [$code,$body]=$run();
        $times[]=(hrtime(true)-$time)/1e6;
        $peaks[]=memory_get_peak_usage()-$start;
        $reads[]=$module->logReads-$before;
        check($code===200 && $body!=='' && $writes===$module->writes && $queries===$module->queries,'passive '.$label);
        $size=strlen($body);
        unset($body);
    }
    sort($times);
    check(count(array_unique($reads))===1,'stable reads for '.$label);
    $output.=sprintf("%-17s %9.2f %9s %10d %7d\n",$label,$times[5],
        function_exists('memory_reset_peak_usage')?(string)round(max($peaks)/1024):'-',$reads[0],$size);
}
echo $output;
