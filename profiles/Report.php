<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;

function escape($s): string
{
    return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}

function displayStatus(array $row): string
{
    $label=$row['assessment']??'Verification';
    if (($label==='Observation' && $row['status']==='Not Applicable') ||
        ($label==='Detection only' && $row['status']==='Pass')) return 'Observed';
    return $row['status'];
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
    $html='<!doctype html><meta charset=utf-8><title>Larissa · Verification report</title>
    <style>body{font:15px/1.5 system-ui;color:#16354b;max-width:960px;margin:4% auto;padding:2%}
    header{border-top:6px solid #08786f;padding:18px;background:#eef6f7}section,tr{break-inside:avoid}
    h2{color:#08786f}table{border-collapse:collapse;width:100%}td,th{text-align:left;padding:6px;border-bottom:1px solid #ccd9df}
    section{border-top:2px solid #08786f;padding-bottom:14px}b{display:inline-block;min-width:145px}div{overflow-wrap:anywhere}
    @media print{body{font-size:10pt}article{break-before:page}}</style>
    <header>RIGBY’S CLOUD &nbsp; / &nbsp; LARISSA<h1>Verification report</h1>'.
    escape($run['environment'].' · '.$run['scenario'].' · '.$run['profile'].' · '.$run['executed']).'</header>';
    $html.='<h2>Summary</h2>';
    foreach (array_count_values(array_map(fn($r)=>displayStatus($r),$rows)) as $status=>$n) $html.=escape("$status ($n)").' &nbsp; ';
    $html.='<p>Read-only observations at execution time. Observed means no site requirement was set. Review warnings against local policy. Deferred services are outside automated coverage.</p>';
    foreach ($run as $key=>$value) $html.='<div><b>'.escape(ucfirst(str_replace('_',' ',$key))).'</b>'.escape($value).'</div>';
    $html.='<h2>Findings and changes</h2><table><tr><th>Check</th><th>Previous</th><th>Current</th><th>Comparison</th></tr>';
    foreach ($rows as $r) {
        if (in_array(displayStatus($r),['Pass','Observed'],true) && in_array($r['comparison'],['No baseline','Unchanged'])) continue;
        $html.='<tr>';
        foreach ([$r['name'],$r['previous'],displayStatus($r).' · '.$r['actual'],$r['comparison']] as $cell) $html.='<td>'.escape($cell).'</td>';
        $html.='</tr>';
    }
    $html.='</table><h2>Manual review</h2><p>Record exceptions, independent service checks and follow-up actions.</p><hr><br><hr><article><h2>Evidence by check</h2>';
    foreach ($rows as $row) {
        $html.='<section><h3>'.escape(($row['scoped_id']??$row['id']).' · '.$row['name'].' · '.displayStatus($row)).'</h3>';
        foreach ($row as $key=>$value) $html.='<div><b>'.escape(ucfirst($key)).'</b>'.escape($value).'</div>';
        $html.='</section>';
    }
    return $html.'</article>';
}
