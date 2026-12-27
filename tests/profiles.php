<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../profiles/Console.php';
require __DIR__.'/../mock/fixtures.php';
require __DIR__.'/../mock/Storage.php';
function check($ok){
    if (!$ok) throw new \Exception('Failed on line '.debug_backtrace()[0]['line']);
}
function rejects($type,$fn){
    try { $fn(); } catch (\Throwable $e) {check($e instanceof $type);return;}
    throw new \Exception('Expected '.$type);
}
$good=fixture('Healthy');
$bad=fixture('Failed upgrade');
// Changes in local policy must never contaminate the canonical catalogue or release fingerprint.
$fingerprint=libraryFingerprint();
$custom=library(['target'=>'17.3.10','services'=>['api'=>'Enabled'],'required'=>['curl']]);
check($custom['CFG-01'][5]==='Enabled' && library()['CFG-01'][5]==='No site requirement');
check($custom['ENV-01'][5]!==library()['ENV-01'][5] && libraryFingerprint()===$fingerprint);
check($custom['CFG-01'][7](false)[0]==='Warning' && library()['CFG-01'][7](false)[0]==='Not Applicable');
unset($custom['ENV-01']);
check(isset(library()['ENV-01']));
$pre=snapshot($good,'before',true,null);
$post=snapshot($bad,'after',true,$pre);
check(count($post['results'])===46);
$byId=array_column($pre['results'],null,'id');
foreach (['ENV-01','ENV-02','SEC-01'] as $id) {
    check($byId[$id]['status']==='Pass' && displayStatus($byId[$id])==='Observed');
    check($byId[$id]['verification_method']==='Automated observation');
}
$unavailable=snapshot(['auth'=>null]+$good,'SEC-01',true,null);
check(displayStatus($unavailable['results'][0])==='Not Verified');
check(snapshot($good,'SEC-01',true,$unavailable)['results'][0]['comparison']==='Now observed');
check(array_count_values(array_column($post['results'],'comparison'))['Regression']===3);
check($post['results'][0]['comparison']==='Changed');
check(array_count_values(array_column($pre['results'],'status'))===['Pass'=>27,'Not Applicable'=>10,'Not Verified'=>9]);
foreach (PROFILES as $profile=>$_) check(count(scope($profile))>0);
check(count(scope('security'))===10);
check(snapshot(fixture('Misconfigured'),'SEC-02',true,$pre)['results'][0]['comparison']==='Regression');
check(snapshot($good,'ENV-03',true,$post)['results'][0]['comparison']==='Improvement');
$good['database']=fn()=>throw new \Exception('SECRET');
$error=snapshot($good,'ENV-03',true,$pre);
check($error['results'][0]['comparison']==='Unavailable');
foreach (['html','json','csv'] as $format) {
    check(!str_contains(report($error,$format),'SECRET'));
    $report=report($post,$format);
    check(str_contains($report,$post['sha256'])&&str_contains($report,'Regression'));
    if (in_array('--sample',$argv,true)) file_put_contents("example.$format",$report);
}
check(digest(json_decode(report($post,'json'),true))===$post['sha256']);
rejects(\InvalidArgumentException::class,fn()=>scope('unknown'));
rejects(\InvalidArgumentException::class,fn()=>record([],$bad,'after',true,''));
$state=record([],$bad,'quick',true,'');
rejects(\OverflowException::class,fn()=>record($state,$bad,'quick',true,''));
$dir=sys_get_temp_dir().'/larissa-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
$repo=new FileRepository($dir);
$repo->transaction(fn()=>['runs'=>[$pre['run_id']=>$pre]]);
check((new FileRepository($dir))->transaction(fn($s)=>$s)['runs'][$pre['run_id']]['sha256']===$pre['sha256']);
$repo->transaction(function($s)use($repo){
    rejects(\RuntimeException::class,fn()=>$repo->transaction(fn($s)=>$s));
    return $s;
});
$file=$dir.'/runs.json';
file_put_contents($file,str_replace('Healthy','Altered',file_get_contents($file)));
rejects(\RuntimeException::class,fn()=>$repo->transaction(fn($s)=>$s));
unlink($file);
unlink($dir.'/lock');
rmdir($dir);
echo "Regression tests passed\n";
check(compatible($pre,true,true));
check(!compatible($pre,false));
foreach (['legacy','duplicate','changed','revision','partial'] as $case) {
    $other=$pre;
    switch ($case) {
        case 'legacy': unset($other['library_fingerprint']); break;
        case 'duplicate': $other['results'][1]=$other['results'][0]; break;
        case 'changed': $other['library_fingerprint']='other'; break;
        case 'revision': $other['results'][0]['revision']++; break;
        case 'partial': array_pop($other['results']); break;
    }
    rejects(\InvalidArgumentException::class,fn()=>snapshot($bad,'after',true,$other));
}
echo "Baseline checks passed\n";
$diagnostic=selfChecks(['history'=>[$pre]],true);
check($diagnostic['LAR-008'][7]()[0]==='Pass');
$pre['redcap']='altered';
$diagnostic=selfChecks(['history'=>[$pre]],true);
check($diagnostic['LAR-008'][7]()[0]==='Fail');
check($diagnostic['LAR-009'][7]()[0]==='Not Verified');
echo "Self-check history tests passed\n";
