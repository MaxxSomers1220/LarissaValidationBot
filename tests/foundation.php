<?php
// Run from tests/verify.php with its isolated REDCap host double.
use RigbysCloud\LarissaExternalModule\{Checks, LarissaExternalModule};
use RigbysCloud\LarissaExternalModule\Profiles as P;
if (PHP_SAPI !== 'cli' || !function_exists('invoke')) exit;

function checkFoundationReport(string $kind, array $run, callable $export, string $target, string $label): array
{
    $review = $kind === 'review';
    $id = $review ? $run['id'] : $run['run_id'];
    $json = json_decode($export('json'), true, 16, JSON_THROW_ON_ERROR);
    $html = $export('html');
    check(str_contains($html, '<h1>REDCap Validation and Verification</h1>')
        && str_contains($html, '<title>REDCap Validation and Verification · Report</title>'),
        "$kind descriptive report title");
    $meta = [
        'document_id'=>'LAR-'.strtoupper($kind).'-'.$id, 'document_revision'=>1, 'document_status'=>'For review',
        'evidence_reference'=>$kind.'/'.$id, 'run_id'=>$id, 'environment_label'=>'DEV', 'instance_alias'=>'Lab_1',
        'module_version'=>LarissaExternalModule::VERSION, 'library_version'=>$review ? Checks::LIBRARY : $run['library'],
        'redcap_version'=>$run['redcap']
    ];
    foreach ($meta as $key=>$value) {
        check(($json[$key] ?? null) === $value, "$kind JSON $key");
    }
    $started = $review ? $run['started'] : strtotime($run['executed']);
    check(strtotime($json['started_utc']) === $started && trim($json['scope']) !== '', "$kind time and scope");
    check(str_contains($html, $meta['document_id']) && str_contains($html, $meta['document_status'])
        && str_contains($html, $meta['evidence_reference']), "$kind print identity");
    if (!$review) check($json === $run && P\digest($json) === $run['sha256'], "$kind retained snapshot");

    $stream = fopen('php://memory', 'w+');
    fwrite($stream, $export('csv'));
    rewind($stream);
    $columns = fgetcsv($stream, 0, ',', '"', '');
    $fields = array_merge(array_keys($meta), ['started_utc','scope','scoped_id','requirement_key',
        'status','display_status','verification_method']);
    $keys = [];
    foreach ($json['results'] as $row) {
        $csv = array_combine($columns, fgetcsv($stream, 0, ',', '"', ''));
        $scope = $row['scoped_id'];
        $keys[$scope] = $row['requirement_key'];
        $expected = array_map('strval', array_intersect_key($json + $row, array_flip($fields)));
        check(count($expected) === count($fields) && !array_diff_assoc($expected, $csv), "$scope CSV agreement");
        check($keys[$scope] !== '' && str_contains($html, $keys[$scope])
            && str_contains($html, $row['verification_method']), "$scope printable evidence");
        if ($scope === "$kind/ENV-01") {
            $raw = $label === 'Observed' ? 'Pass' : $label;
            $method = $target === '' ? 'Automated observation' : 'Automated verification';
            check($row['status'] === $raw && $row['display_status'] === $label
                && $row['verification_method'] === $method, "$scope detection and policy");
            $name = $review ? 'REDCap release' : 'REDCap version';
            check(str_contains($html, "$name · $label") && ($label !== 'Observed' || !str_contains($html, "$name · Pass")),
                "$scope print $label");
        }
        if (str_starts_with($scope, 'profile/SVC-')) {
            $method = $scope === 'profile/SVC-3' ? 'Documentary evidence' : 'Manual verification';
            check($row['status'] === 'Not Verified' && $row['display_status'] === 'Not Verified'
                && $row['verification_method'] === $method, "$scope deferred");
        }
        if ($scope === 'profile/EXT-5') {
            check($row['status'] === 'Not Applicable' && $row['display_status'] === 'Observed'
                && $row['verification_method'] === 'Automated observation', 'optional extension observation');
        }
    }
    check(feof($stream) || fgetc($stream) === false, "$kind CSV row count");
    fclose($stream);
    return $keys;
}

$release = defined('REDCAP_VERSION') ? REDCAP_VERSION : null;
$firstKeys = null;
foreach ([['', 'Observed'], [$release ?? '17.3.5', 'Pass'], ['99.0.1', 'Warning']] as [$target, $label]) {
    $keys = [];
    foreach (['review'=>9, 'profile'=>32, 'self'=>10] as $kind=>$count) {
        $host = new LarissaExternalModule();
        $host->settings = ['larissa-environment'=>'DEV', 'larissa-site-code'=>'Lab_1', 'larissa-target-release'=>$target];
        if ($kind === 'review') {
            check(invoke($host, 'run', 'POST', runPost($host))[0] === 303, 'save review');
        } else {
            $params = ['action'=>$kind === 'self' ? 'self' : 'start', 'profile'=>'all', 'redcap_csrf_token'=>$host->token];
            check(invoke($host, 'profiles', 'POST', $params)[0] === 200, "save $kind");
        }
        $logs = $host->logs;
        if ($kind === 'review') {
            $summary = $release === null ? 'Not Verified' : $label;
            check(str_contains($logs[0]['lr_checks'], 'ENV-01='.$summary), 'human-readable log summary');
        }
        $run = json_decode($logs[0]['lr_evidence'], true, 16, JSON_THROW_ON_ERROR);
        [$code, $screen] = invoke($host, $kind === 'review' ? 'dashboard' : 'profiles');
        $documentId = 'LAR-'.strtoupper($kind).'-'.($run['id'] ?? $run['run_id']);
        check($code === 200 && str_contains($screen, $documentId), "$kind visible document ID");
        if ($kind !== 'self') {
            $name = $kind === 'review' ? 'REDCap release' : 'REDCap version';
            $badge = $release === null ? 'Not Verified' : $label;
            $badgePattern = $kind === 'review' ? '<span class="lr-tag [^"]+">' : '<span data-s="[^"]+">';
            check(preg_match('~<summary>'.$name.'</summary>.*?</details>.*?'.$badgePattern.'([^<]+)</span>~s', $screen, $match)
                && $match[1] === $badge,
                "$kind visible release result");
        }
        // A later policy change must not relabel the original evidence.
        $host->settings = ['larissa-environment'=>'UAT', 'larissa-site-code'=>'Lab_2', 'larissa-target-release'=>'19.1.5'];
        $export = $kind === 'review'
            ? fn($format) => invoke($host, 'export', 'POST', exportPost($host, $run['id'], $format))[1]
            : fn($format) => P\report($run, $format);
        $map = checkFoundationReport($kind, $run, $export, $target, $release === null ? 'Not Verified' : $label);
        check(count($map) === $count && ($kind === 'self' || isset($map["$kind/ENV-01"])), "$kind coverage");
        check($host->logs === $logs && $host->writes === 1, "$kind export is passive");
        $keys += $map;
    }
    $firstKeys ??= $keys;
    check(count(array_unique($keys)) === 51 && $keys === $firstKeys, 'unique stable keys across scopes and policies');
}
