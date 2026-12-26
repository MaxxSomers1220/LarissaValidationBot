<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Profiles;

if (PHP_SAPI!=='cli') exit;
require_once ($argv[1]??dirname(__DIR__)).'/profiles/Store.php';

function expectFunction(bool $condition,string $label): void
{
    if (!$condition) throw new \RuntimeException($label);
}

$outcomes=[
    'OQ-F01'=>'JSON preserved, Edit rejected, CSV preserved, Formula guarded',
    'OQ-F02'=>'Observed, Pass, Warning, Not Verified',
    'OQ-F03'=>'Regression, Policy changed, Improvement, Unavailable',
];
$definitions=array_filter(library(),static fn($row)=>$row[2]==='Evidence functions');
expectFunction(array_keys($definitions)===array_keys($outcomes),'Functional check inventory');
$calls=0;
$env=['scenario'=>'Synthetic','database'=>static function() use (&$calls) { ++$calls; }];
foreach ($outcomes as $id=>$expected) {
    $definition=$definitions[$id];
    expectFunction($definition[0]===null && $definition[2]==='Evidence functions',$id.' input scope');
    expectFunction($definition[5]===$expected && $definition[7](null)===['Pass',$expected],$id.' fixed cases');
    $run=snapshot($env,$id,true,null);
    $result=$run['results'][0];
    expectFunction(count($run['results'])===1 && $result['scoped_id']==='profile/'.$id,$id.' individual scope');
    expectFunction($result['verification_method']==='Automated verification' && $result['display_status']==='Pass'
        && $result['actual']===$expected && $result['expected']===$expected,$id.' retained outcome');
    $json=report($run,'json');
    expectFunction(!str_contains($json,'=1+1') && !str_contains($json,'0123456789abcdef01234567'),$id.' fixture isolation');
    $copy=json_decode($json,true,16,JSON_THROW_ON_ERROR);
    expectFunction(validProfileRun($copy,$run['run_id'],true),$id.' JSON evidence');
    $copy['results'][0]['actual']='Changed after export';
    expectFunction(!validProfileRun($copy,$run['run_id'],true),$id.' altered evidence rejection');
    $rerun=snapshot($env,$id,true,$run);
    expectFunction($rerun['results'][0]['comparison']==='Unchanged',$id.' deterministic baseline');
}
expectFunction($calls===0,'No database probe from functional checks');
echo "All three evidence functions passed, including profile readback and altered results.\n";
