<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

if (PHP_SAPI !== 'cli') exit;
if ($argc!==2) {
    fwrite(STDERR,"Usage: php tools/preview.php OUTPUT_DIRECTORY\n");
    exit(2);
}
require_once __DIR__.'/../tests/packet-fixture.php';
require_once __DIR__.'/../validation/EvidenceReader.php';
require_once __DIR__.'/../validation/Packet.php';
require_once __DIR__.'/../validation/Printer.php';

$out=$argv[1];
if (!is_dir($out) && !mkdir($out,0700,true)) exit(1);
$packet=Packet::build(...sampleInputs());
foreach (array_merge(['ALL'],Packet::CODES) as $code) {
    $name=$code==='ALL'?'packet':$code;
    if (!file_put_contents("$out/$name.html",Printer::html($packet,$code))) exit(1);
}
require_once __DIR__.'/../validation/Export.php';
foreach (['json','csv'] as $format) {
    if (!file_put_contents("$out/packet.$format",Export::render($packet,'ALL',$format))) exit(1);
}
echo "Fictional offline sample only. No REDCap connection.\n";
