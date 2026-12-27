<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;

use RigbysCloud\LarissaExternalModule\Evidence;

function escape($s): string
{
    return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}

function displayStatus(array $row): string
{
    return $row['display_status'] ?? Evidence::displayStatus($row['status'],$row['assessment']??'Verification');
}

/** Keep JSON and CSV field names stable while making printed evidence easy to read. */
function reportFields(array $fields): string
{
    $labels=['requirement_key'=>'Mapping key','started_utc'=>'Started (UTC)','sha256'=>'Snapshot SHA-256',
        'target'=>'Target REDCap','library_version'=>'Library version','module_version'=>'Module version',
        'redcap_version'=>'REDCap version','duration_ms'=>'Duration (ms)','run_id'=>'Run ID'];
    $html='';
    foreach ($fields as $key=>$value) {
        $label=$labels[$key]??ucfirst(str_replace('_',' ',$key));
        $html.='<div><b>'.escape($label).'</b> '.escape($value).'</div>';
    }
    return $html;
}

function report(array $run,string $format): string
{
    if ($format==='json') return json_encode($run,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    $rows=$run['results'];
    unset($run['results']);
    if ($format==='csv') {
        $stream=fopen('php://temp','w+');
        fputcsv($stream,array_keys($run+$rows[0]),',','"','');
        foreach ($rows as $row) {
            $cells=array_map(static function($v) {
                return preg_match('/^(?:[\t\r\n]|\s*[=+@-])/',(string)$v) ? "'".$v : $v;
            },$run+$row);
            fputcsv($stream,$cells,',','"','');
        }
        rewind($stream);
        return stream_get_contents($stream);
    }
    if ($format!=='html') throw new \InvalidArgumentException('Unsupported format.');
    $html='<!doctype html><html lang="en"><head><meta charset=utf-8><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.escape(Evidence::DISPLAY_NAME).' · Report</title>
    <style>body{font:15px/1.5 system-ui;color:#16354b;max-width:960px;margin:4% auto;padding:2%;overflow-wrap:anywhere}
    header{border-top:6px solid #08786f;padding:18px;background:#eef6f7}section,tr{break-inside:avoid}
    h2{color:#08786f}table{border-collapse:collapse;width:100%}td,th{text-align:left;padding:6px;border-bottom:1px solid #ccd9df}
    section{border-top:2px solid #08786f;padding-bottom:14px}b{display:inline-block;min-width:145px}div{overflow-wrap:anywhere}
    @page{size:Letter portrait;margin:0.6in}@media print{body{font-size:10pt;margin:0}article{break-before:page}}</style></head><body>
    <header>RIGBY’S CLOUD &nbsp; / &nbsp; Verification report<h1>'.escape(Evidence::DISPLAY_NAME).'</h1>'.
    escape($run['environment'].' · '.$run['scenario'].' · '.$run['profile'].' · '.$run['executed']);
    if (isset($run['document_id'])) {
        $html.='<p>'.escape($run['document_id'].' · Revision '.$run['document_revision'].' · '.$run['document_status']).'</p>';
        // The header and normalized fields above cover these legacy aliases.
        unset($run['document_id'],$run['document_revision'],$run['document_status'],$run['environment'],
            $run['scenario'],$run['profile'],$run['executed'],$run['library'],$run['redcap']);
    }
    $html.='</header>';
    $html.='<h2>Summary</h2>';
    foreach (array_count_values(array_map(fn($r)=>displayStatus($r),$rows)) as $status=>$n) $html.=escape("$status ($n)").' &nbsp; ';
    $html.='<p>Read-only observations at execution time. Observed means no site requirement was set. Review warnings against local policy. Deferred services are outside automated coverage.</p>';
    $html.=reportFields($run).'<h2>Findings and changes</h2>';
    $findings='';
    foreach ($rows as $r) {
        if (in_array(displayStatus($r),['Pass','Observed'],true) && in_array($r['comparison'],['No baseline','Unchanged'])) continue;
        $findings.='<tr>';
        foreach ([$r['name'],$r['previous'],displayStatus($r).' · '.$r['actual'],$r['comparison']] as $cell) $findings.='<td>'.escape($cell).'</td>';
        $findings.='</tr>';
    }
    $html.=$findings==='' ? '<p>No exceptions or changes in this scope.</p>' :
        '<table><thead><tr><th>Check</th><th>Previous</th><th>Current</th><th>Comparison</th></tr></thead><tbody>'.$findings.'</tbody></table>';
    $html.='<h2>Manual review</h2><p>Record exceptions, independent service checks and follow-up actions.</p><hr><br><hr><article><h2>Evidence by check</h2>';
    foreach ($rows as $row) {
        $html.='<section><h3>'.escape(($row['scoped_id']??$row['id']).' · '.$row['name'].' · '.displayStatus($row)).'</h3>';
        unset($row['status'],$row['display_status'],$row['name'],$row['scoped_id'],$row['id']);
        $html.=reportFields($row).'</section>';
    }
    return $html.'</article></body></html>';
}
