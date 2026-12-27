<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

require_once __DIR__.'/Review.php';

final class Report
{
    public const NOTICE = 'Technical observations only. Formal validation and approval require separate review.';

    public static function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function stamp(int $at): string { return gmdate('Y-m-d H:i:s', $at) . ' UTC'; }

    public static function metadata(array $run): array
    {
        return Evidence::document('review', $run['id'], $run['site'], gmdate('Y-m-d\TH:i:s\Z', $run['started']),
            $run['redcap'], $run['module'], $run['library'], 'Control Center environment checks only');
    }

    public static function document(array $run, array $context, bool $older = false): array
    {
        $diff = Review::differences($run, $context, time());
        $label = $diff ? 'Historical evidence' : ($older ? 'Earlier run' : 'Latest recorded run');
        $document = self::metadata($run) + [
            'evidence_scope'=>$label,
            'review_at_export'=>$diff ? 'Revalidation required for this snapshot. ' . implode(' / ', $diff) : 'Refer to the dashboard for the latest full run and tasks.',
            'expected_redcap'=>$run['target'], 'review_days'=>$run['days'],
            'native_log_id'=>$run['log_id'] ?: 'Legacy', 'changed_checks'=>implode(', ', $run['changed']) ?: 'None recorded',
            'php_version'=>$run['php'], 'notice'=>self::NOTICE,
            'results'=>[]
        ];
        foreach ($run['results'] as $id => $result) {
            [$category, $name, $objective, $method, $expected, $limitation] = $run['definitions'][$id];
            $assessment = Evidence::reviewAssessment($run, $id);
            $document['results'][] = Evidence::classification('review/'.$id, $assessment) + [
                'check_id'=>$id, 'scoped_id'=>'review/'.$id, 'fact'=>Facts::REVIEW_KEYS[$id]??'',
                'assessment'=>$assessment, 'display_status'=>Evidence::displayStatus($result['status'], $assessment),
                'name'=>$name, 'category'=>$category, 'objective'=>$objective,
                'method'=>$method, 'expected'=>$expected, 'actual'=>$result['actual'], 'status'=>$result['status'],
                'executed_utc'=>gmdate('Y-m-d\TH:i:s\Z', $result['at']), 'duration_us'=>$result['us'],
                'evidence'=>$method . ' Observed ' . $result['actual'] . '.', 'limitation'=>$limitation
            ];
        }
        return $document;
    }

    private static function csvLine(array $values): string
    {
        $cells = [];
        foreach ($values as $v) {
            $v = (string)$v;
            if (preg_match('/^(?:[\t\r\n]|\s*[=+@-])/', $v)) { $v = "'" . $v; }
            $cells[] = '"' . str_replace('"', '""', $v) . '"';
        }
        return implode(',', $cells) . "\r\n";
    }

    public static function generate(array $run, string $format, array $context, bool $older = false): string
    {
        $doc = self::document($run, $context, $older);
        if ($format === 'json') {
            return json_encode($doc, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
        }
        $rows = $doc['results'];
        unset($doc['results']);
        if ($format === 'csv') {
            $csv = self::csvLine(array_keys($doc + $rows[0]));
            foreach ($rows as $row) { $csv .= self::csvLine($doc + $row); }
            return $csv;
        }
        if ($format !== 'html') { throw new \InvalidArgumentException('Unsupported format.'); }
        $h = [self::class, 'h'];
        $out = '<!doctype html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $h(Evidence::DISPLAY_NAME) . ' · Report</title>'
            . '<style>body{max-width:850px;margin:30px auto;padding:0 18px;color:#19243b;font:15px/1.5 system-ui,sans-serif;overflow-wrap:anywhere}'
            . 'article{break-inside:avoid;border-top:1px solid #a8b0c6;padding:13px 0}h1,h2,p{margin:0 0 6px}h2{font-size:17px}'
            . 'header{margin:0 0 22px}small{color:#414c61}@page{size:Letter portrait;margin:0.6in}@media print{body{font-size:10pt;margin:0}h2{font-size:12pt}article{padding:8px 0}}</style>'
            . '</head><body><header><h1>' . $h(Evidence::DISPLAY_NAME) . '</h1><p>Control Center verification report</p><p>'
            . $h($doc['document_id']) . ' · Revision ' . $doc['document_revision'] . ' · ' . $h($doc['document_status'])
            . '</p><p>Evidence reference · ' . $h($doc['evidence_reference']) . ' · ' . $h($doc['scope']) . '</p><p>'
            . 'Environment · ' . $h($doc['environment_label']) . ' · Instance alias · ' . $h($doc['instance_alias']) . '</p><p>'
            . $h(self::stamp($run['started'])) . ' · Site ' . $h($run['site']) . ' · Run ' . $h($run['id']) . '</p><p>REDCap '
            . $h($run['redcap']) . ' · PHP ' . $h($run['php']) . ' · Module ' . $h($run['module'])
            . ' · Library ' . $h($run['library']) . '</p><p>Target REDCap ' . $h($run['target']) . ' · Module log ' . $h((string)$doc['native_log_id'])
            . ' · Review interval ' . ($run['days'] ? $run['days'] . ' days' : 'on change')
            . '</p><p><strong>' . $h($doc['evidence_scope']) . '</strong> · ' . $h($doc['review_at_export']) . '</p>'
            . '<p>Changed checks · ' . $h($doc['changed_checks']) . '</p><p>' . count($rows)
            . (count($rows) === 1 ? ' check recorded.' : ' checks recorded.') . ' Scope limited to these observations.</p><b>' . self::NOTICE . '</b></header>';
        foreach ($rows as $r) {
            $out .= '<article><small>' . $h($r['category']) . ' · ' . $h($r['scoped_id']) . '</small>'
                . '<h2>' . $h($r['name']) . ' · ' . $h($r['display_status']) . '</h2>'
                . '<small>' . $h($r['verification_method']) . ' · Mapping key ' . $h($r['requirement_key']) . '</small>'
                . ($r['display_status'] === 'Observed' ? '<p>Detection only. No local target was evaluated.</p>' : '')
                . '<p>' . $h($r['objective']) . '</p><p><b>Expected</b> ' . $h($r['expected'])
                . '</p><p><b>Evidence</b> ' . $h($r['evidence']) . '</p><p><b>Limit</b> '
                . $h($r['limitation']) . '</p><small>' . $h($r['executed_utc']) . ' · '
                . $h((string)$r['duration_us']) . ' µs</small></article>';
        }
        return $out . '</body></html>';
    }
}
