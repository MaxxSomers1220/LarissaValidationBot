<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

if (PHP_SAPI !== 'cli') exit;
if ($argc!==2 || !is_dir($argv[1]) && !mkdir($argv[1],0700,true)) {
    fwrite(STDERR,"Usage: php tools/rehearsal.php OUTPUT_DIRECTORY\n");
    exit(2);
}
require_once __DIR__.'/../tests/upgrade-rehearsal.php';
$packet=upgradeRehearsal();
foreach (['ALL'=>'packet','CHG'=>'CHG','VSR'=>'VSR'] as $code=>$name) {
    foreach (['html','json','csv'] as $format) {
        $path=$argv[1].'/'.$name.'.'.$format;
        $body=Export::render($packet,$code,$format);
        if (file_put_contents($path,$body)!==strlen($body)) exit(1);
    }
}
echo "Fictional offline rehearsal. No connection to REDCap.\n";
