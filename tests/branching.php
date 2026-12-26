<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Profiles;

if (PHP_SAPI!=='cli') exit;
require_once ($argv[1]??dirname(__DIR__)).'/profiles/Branching.php';

function assertBranch(bool $ok,string $description): void
{
    if (!$ok) throw new \RuntimeException($description);
}

// Golden cases from the original offline test plan, independent of the packaged evaluator.
$checks=Branching::definitions();
$source=fopen(__DIR__.'/fixtures/branching-v1.csv','r');
fgetcsv($source,0,',','"','');
$expected=[];
while (($row=fgetcsv($source,0,',','"',''))!==false) {
    [$case,$plan,,$target,$literal,, $field,$value,$visibility]=$row;
    $id='OQ-'.substr($plan,3);
    assertBranch(isset($checks[$id]) && str_contains($checks[$id][3],$target)
        && str_ends_with($checks[$id][4],$literal),$case.' dictionary rule');
    $expected[$id][]=($field==='total_cost'?$value.' ':'').strtolower($visibility);
    assertBranch($case===$plan.'-'.count($expected[$id]),$case.' stable case ID');
}
fclose($source);
assertBranch(count($expected)===6 && array_sum(array_map('count',$expected))===18,'Fixture inventory');
assertBranch(array_keys($checks)===array_keys($expected),'Fixed rule IDs');
foreach ($checks as $id=>[$input,$title,$category,,$method,$wanted,$limits,$evaluate]) {
    assertBranch($input===null && $category==='Branching logic' &&
        str_contains($title,'Synthetic') && str_contains($method,'Larissa') &&
        str_contains($limits,'PHP'),$id.' evidence scope');
    [$status,$actual]=$evaluate(null);
    assertBranch($status==='Pass' && strlen($wanted)<=160 && strlen($actual)<=160,$id.' concise result');
    $count=count($expected[$id]);
    $rows=[];
    foreach ($expected[$id] as $i=>$outcome) {
        $case='QA-'.substr($id,3).'-'.($i+1);
        assertBranch(str_contains($wanted,$case.' '),$case.' expected outcome retained');
        $rows[]="$case $outcome";
    }
    assertBranch($actual==="$count/$count matched · ".implode(', ',$rows),$id.' exact case outcomes');
    assertBranch($evaluate(['case_ready'=>0,'unit_count'=>100])===[$status,$actual],$id.' uses fixed data only');
}

// Change the predicate in memory for this test only. No runtime expression input is exposed.
$run=new \ReflectionMethod(Branching::class,'run');
if (PHP_VERSION_ID<80100) $run->setAccessible(true);
[$status,$actual]=$run->invoke(null,'OQ-09','[total_cost] > 100');
assertBranch($status==='Fail' && $actual==='2/3 matched · QA-09-1 99.96 hide, QA-09-2 100.00 hide mismatch, QA-09-3 100.04 show',
    'A strict threshold fails only at 100.00');
[$status,$actual]=$run->invoke(null,'OQ-18',"[test_outcome] = '2' or [test_outcome] = '3'");
assertBranch($status==='Fail' && str_contains($actual,'QA-18-6 hide mismatch'),'A missing OR term fails the error case');
foreach (["[missing] = '0'","[case_ready] = '1' or unknown","[case_ready] = '1' and [case_ready] = '0'"] as $rule) {
    try {
        $run->invoke(null,'OQ-04',$rule);
        throw new \RuntimeException('Invalid predicate accepted');
    } catch (\UnexpectedValueException) {}
}
assertBranch($checks['OQ-09'][7](null)[0]==='Pass','Original threshold preserved');
echo "Six synthetic branching rules, 18 cases and mutation checks passed\n";
