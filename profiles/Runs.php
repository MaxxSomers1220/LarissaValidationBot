<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;
require_once __DIR__.'/Library.php';
require_once __DIR__.'/SelfCheck.php';
require_once __DIR__.'/Report.php';

const PROFILES=['quick'=>'Quick health','all'=>'Full verification','before'=>'Pre-upgrade','after'=>'Post-upgrade','security'=>'Security review','install'=>'Installation qualification','operational'=>'Operational qualification'];

function scope(string $profile): array
{
    $checks=library();
    if (isset($checks[$profile])) return [$profile];
    if (!isset(PROFILES[$profile])) throw new \InvalidArgumentException();
    return array_keys(array_filter($checks,fn($test,$id)=>match($profile){
        'quick'=>in_array($id,['ENV-01','ENV-03','ENV-05','CFG-03']),
        'security'=>$test[2]==='Security'||$id==='ENV-05',
        'install'=>in_array($test[2],['Runtime','Environment'])||$id==='CFG-03',
        'operational'=>$test[2]==='Services'||in_array($id,['ENV-03','ENV-04','ENV-05']),
        default=>true
    },ARRAY_FILTER_USE_BOTH));
}

function change(array $row,?array $prior): string
{
    if (!$prior) return 'New in scope';
    $a=$prior['status'];
    $b=$row['status'];
    if ($a!==$b) {
        $rank=['Pass'=>0,'Warning'=>1,'Fail'=>2];
        if (!isset($rank[$b])) return 'Unavailable';
        if (!isset($rank[$a])) return 'Now verified';
        return $rank[$a]<$rank[$b]?'Regression':'Improvement';
    }
    $value=fn($r)=>$r['id']==='ENV-04'?explode(' ',$r['actual'])[0]:$r['actual'];
    return $value($row)===$value($prior)?'Unchanged':'Changed';
}

function snapshot(array $env,string $profile,bool $mock,?array $base): array
{
    if (($profile==='after' && !$base) || ($base && !compatible($base,$mock,$profile==='after'))) {
        throw new \InvalidArgumentException();
    }
    $run=execute($env,$profile,$mock);
    $run['library_fingerprint']=$profile==='self'?'self-'.VERSION:libraryFingerprint();
    $old=array_column($base['results']??[],null,'id');
    foreach ($run['results'] as &$r) {
        $r['revision']=revision($r['id']);
        $prior=$old[$r['id']]??null;
        $r['previous']=$prior?$prior['status'].' · '.$prior['actual']:'—';
        $r['comparison']=$base?change($r,$prior):'No baseline';
    }
    unset($r);
    $run['run_id']=bin2hex(random_bytes(12));
    $run['profile']=$profile==='self'?'Self-verification':(PROFILES[$profile]??$profile);
    $run['scenario']=$mock?$env['scenario']:'Live';
    $run['baseline']=$base['run_id']??'None';
    $run['outside_scope']=implode(', ',array_diff(array_keys($old),array_column($run['results'],'id')))?:'None';
    $run['sha256']=digest($run);
    return $run;
}

function digest(array $run): string
{
    unset($run['sha256']);
    return hash('sha256',json_encode($run,JSON_THROW_ON_ERROR));
}

// Bump the affected revision when evaluator behavior changes without a metadata change.
const CHECK_REVISIONS = [];

function revision(string $id): int
{
    return CHECK_REVISIONS[$id] ?? 1;
}

function libraryFingerprint(): string
{
    $definitions=[];
    foreach (library() as $id=>$entry) {
        $definitions[$id]=[revision($id),array_slice($entry,0,7),isset($entry[7])];
    }
    ksort($definitions);
    return hash('sha256',json_encode($definitions,JSON_THROW_ON_ERROR));
}

function compatible(array $run,bool $mock,bool $full=false): bool
{
    if (($run['environment']??null)!==($mock?'Mock':'REDCap') ||
        ($run['library_fingerprint']??null)!==libraryFingerprint()) return false;
    $checks=library();
    $seen=[];
    foreach ($run['results'] as $row) {
        $id=$row['id'];
        if (!isset($checks[$id]) || isset($seen[$id]) ||
            ($row['revision']??null)!==revision($id)) return false;
        $seen[$id]=true;
    }
    return $seen && (!$full || !array_diff_key($checks,$seen));
}
