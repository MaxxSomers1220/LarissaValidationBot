<?php
namespace ExternalModules {
    if (PHP_SAPI!=='cli') exit;
    abstract class AbstractExternalModule {}
}
namespace RigbysCloud\LarissaExternalModule {
    require __DIR__.'/../LarissaExternalModule.php';
    require __DIR__.'/../lib/Checks.php';
    require __DIR__.'/../profiles/Runs.php';

    echo "# Test catalogue · ".LarissaExternalModule::VERSION."\n\n";
    echo "IDs are scoped to each table. Some observations overlap. Each mapping key identifies one local check for future requirements mapping. It does not establish coverage or approval.\n\n";
    echo "Both REDCap release checks display **Observed** for successful detection without a target. With a configured target, a match displays **Pass** and a mismatch displays **Warning**. An unavailable release remains **Not Verified**.\n\n";
    echo "Optional PHP extensions and API or survey flags are observations until the site sets an expectation. Deferred services identify follow-up methods only and remain **Not Verified**. See the [methodology](methodology.md).\n";
    foreach (['Review dashboard'=>Checks::DEFINITIONS,'Verification profiles'=>Profiles\library(),'Self-verification'=>Profiles\selfChecks([],true)] as $name=>$rows) {
        echo "\n## $name\n\n| ID | Check | Evidence method | Procedure | Expectation | Limitation | Mapping key |\n|---|---|---|---|---|---|---|\n";
        $scope=match ($name) {'Review dashboard'=>'review','Self-verification'=>'self',default=>'profile'};
        foreach ($rows as $id=>$r) {
            $i=$scope==='review'?3:4;
            $expected=$r[$i+1];
            $assessment=Evidence::assessment($scope.'/'.$id,Facts::NO_TARGET,$expected,$scope==='profile' && $r[7]===null);
            $class=Evidence::classification($scope.'/'.$id,$assessment);
            $method=$class['verification_method'];
            if ($id==='ENV-01' || $assessment==='Observation') {
                $method.=' or '.Evidence::VERIFICATION;
                $expected=match(true) {
                    $id==='ENV-01'=>'Detect release or compare with configured target',
                    str_starts_with($id,'EXT-')=>'Observe or require loaded',
                    default=>'Observe or compare with configured Enabled or Disabled'
                };
            }
            echo '| '.implode(' | ',[$scope.'/'.$id,$r[1],$method,$r[$i],$expected,$r[$i+2],$class['requirement_key']])." |\n";
        }
    }
}
