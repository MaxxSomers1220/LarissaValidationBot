<?php
namespace ExternalModules {
    if (PHP_SAPI!=='cli') exit;
    abstract class AbstractExternalModule {}
}
namespace RigbysCloud\LarissaExternalModule {
    require __DIR__.'/../LarissaExternalModule.php';
    require __DIR__.'/../lib/Checks.php';
    require __DIR__.'/../profiles/Runs.php';
    echo "# Test catalogue · ".LarissaExternalModule::VERSION."\n\nIDs are scoped to each table. Dashboard and profile observations overlap. Expected REDCap release is configurable.\n";
    foreach (['Review dashboard'=>Checks::DEFINITIONS,'Verification profiles'=>Profiles\library(),'Self-verification'=>Profiles\selfChecks([],true)] as $name=>$rows) {
        echo "\n## $name\n\n| ID | Check | Method | Expectation | Limitation |\n|---|---|---|---|---|\n";
        foreach ($rows as $id=>$r) {
            $i=count($r)===6?3:4;
            $scope=match ($name) {'Review dashboard'=>'review','Self-verification'=>'self',default=>'profile'};
            echo '| '.implode(' | ',[$scope.'/'.$id,$r[1],$r[$i],$r[$i+1],$r[$i+2]])." |\n";
        }
    }
}
