<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

// A separate fictional specimen for testing page breaks, never a verification source.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/packet-fixture.php';
require_once __DIR__.'/../validation/EvidenceReader.php';
require_once __DIR__.'/../validation/Packet.php';
require_once __DIR__.'/../validation/Printer.php';

[$library,$runs,$baseline] = sampleInputs();
$library['plan']['scope'] = 'Offline pagination stress test';
$library['requirements']['R-06']['checks'] = array_map(
    static fn($n)=>sprintf('profile/LAYOUT-%02d-%s', $n, str_repeat('x', 52)), range(1,51)
);
$library['plan']['responsibilities'] = implode("\n", array_map(static fn($i)=>sprintf('ROLE%03d', $i), range(1,140)));
$library['requirements']['R-13']['procedure'] = implode("\n", array_map(static fn($i)=>sprintf('STEP%03d', $i), range(1,75)));
$runs[0]['baseline'] = $baseline['id'];
echo Printer::html(Packet::build($library, $runs));
