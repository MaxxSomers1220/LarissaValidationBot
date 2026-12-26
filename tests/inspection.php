<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/upgrade-rehearsal.php';

$checks=0;
function inspect(bool $ok,string $label): void
{
    global $checks;
    if (!$ok) throw new \RuntimeException('Inspection check failed for '.$label);
    ++$checks;
}
function csvByType(string $csv): array
{
    $lines=explode("\r\n",trim($csv));
    $columns=str_getcsv(array_shift($lines),',','"','');
    inspect(count(array_unique($columns))===count($columns),'unique column names');
    $rows=[];
    foreach ($lines as $line) {
        $row=array_combine($columns,str_getcsv($line,',','"',''));
        $rows[$row['row_type']][]=$row;
    }
    return $rows;
}
[$library,$runs,$base,,,$earlier]=rehearsalInputs();
$p=upgradeRehearsal();
$review=$p['review'];
inspect($p===upgradeRehearsal() && $p['example'] && !$p['library']['example'],'reproducible fictional scenario');
inspect($p['summary']['verified']===3 && $p['summary']['unresolved']===3 && $p['summary']['incomplete'],'six criteria');
inspect($review['high']===['OQ-SSO','OQ-AUDIT','PQ-ECONSENT'] && $review['owners']===['OQ-AUDIT'],'risk and ownership');
inspect($review['issues']===['OQ-AUDIT'] && $review['change']===['closure reference'],'current issues distinct from history');
inspect($p['rows']['OQ-SSO']['local']['state']==='Historical' && !$p['rows']['OQ-SSO']['verified'] &&
    $p['rows']['IQ-RECOVERY']['local']['state']==='Reused' && $p['rows']['OQ-API']['local']['state']==='Retested','local evidence bases');
inspect($review['plan_changes']['change_reference']===['label'=>'change reference','from'=>'DEMO-041','to'=>'DEMO-042'],'plan delta');
inspect($review['reference_changes']['OQ-API']===['from'=>['EV-API-01'],'to'=>['EV-API-02']],'changed evidence references');
inspect(!str_contains(implode(' ',$p['criteria_changes']),'EV-API-') &&
    str_contains(implode(' ',$p['criteria_changes']),'PQ-ECONSENT'),'criteria and evidence separate');
$prior=$review['prior_issues']['OQ-API'];
inspect($prior['manual_status']==='Fail' && $prior['tester']==='Integration tester' && $prior['deviation']==='DEV-107'
    && str_contains($prior['assessment'],'Confirm disposition externally'),'original issue and external disposition');
foreach (['ALL','CHG','VSR'] as $code) {
    $json=json_decode(Export::render($p,$code,'json'),true,24,JSON_THROW_ON_ERROR);
    inspect($json['review']===$review && $json['document_status']==='For review','shared review '.$code);
    $html=Export::render($p,$code,'html');
    foreach (['Fictional offline example','Review priorities','Validation evidence remains incomplete','Unassigned follow-up',
        'OQ-SSO','PQ-ECONSENT','DEV-123','DEV-107','EV-API-01','EV-API-02','FIX-107','RT-107',
        'One permitted field was missing.','Integration tester','Independent tester','Confirm disposition externally.',
        'closure reference','REUSE-02',$p['previous_library'],$p['renderer_version'],$p['id']] as $value) {
        inspect(str_contains($html,$value),$code.' contains '.$value);
    }
    $csv=csvByType(Export::render($p,$code,'csv'));
    $entry=$csv['prior issue'][0];
    inspect($entry['prior_deviation']==='DEV-107' && $entry['prior_references']==='EV-API-01' &&
        $entry['requirement_references']==='EV-API-02' && $entry['previous_status']==='Fail' &&
        $entry['status']==='Pass' && $entry['requirement_retest']==='RT-107' &&
        $entry['prior_tester']==='Integration tester' && $entry['local_tester']==='Independent tester','CSV issue '.$code);
    inspect(count($csv['review item'])===count($review['items']) && count($csv['reference change'])===2 &&
        count($csv['plan change'])===3 && $entry['high_risk_unresolved']==='3' && $entry['unassigned_count']==='1',
        'CSV matches review '.$code);
}
$without=Packet::build($library,$runs,$base);
inspect(!$without['review']['prior_issues'] && !$without['review']['plan_changes'] && !$without['criteria_changes'],'missing prior revision');
inspect($without['summary']===$p['summary'] && $without['id']!==$p['id'],'prior selection changes identity without changing credit');
foreach (['CHG','VSR'] as $code) {
    $view=Printer::html($without,$code);
    inspect(!str_contains($view,'DEV-107') && str_contains($view,'No earlier requirements revision'),'no invented history '.$code);
}
// Passing both IQ criteria leaves the open audit and consent work outside this selection.
$iq=Packet::build($library,$runs,$base,'','IQ',$earlier);
inspect($iq['summary']['verified']===2 && !$iq['summary']['incomplete'] && count($iq['review']['outside'])===4 &&
    !$iq['review']['prior_issues'] && count($iq['findings']['technical'])===1,'partial scope with technical concerns');
foreach (['CHG','VSR','ALL'] as $code) {
    $view=Printer::html($iq,$code);
    inspect(str_contains($view,'Outside this selection') && str_contains($view,'PQ-ECONSENT') &&
        str_contains($view,'Selected criteria supported. Review items remain.') && str_contains($view,'review/WEB-01')
        && !str_contains($view,'DEV-107') && !str_contains($view,'DEV-123'),'scope caveat without out-of-scope findings '.$code);
}
$miss=Packet::build(Library::initial('DEV / DemoLab'));
inspect(count($miss['review']['plan'])===8 && count($miss['review']['change'])===9 && $miss['summary']['incomplete'],'empty plan and no inference');
$before=json_encode($p,JSON_THROW_ON_ERROR);
$adjusted=Library::plan($library,['acceptance'=>'Revised rules','change_scope'=>'=FORMULA()']);
$adjusted=Library::save($adjusted,['review'=>'Reviewed','owner'=>'Quality team','confirm_manual'=>'1']+
    $adjusted['requirements']['OQ-AUDIT'],'OQ-AUDIT',[]);
$after=Packet::build($adjusted,$runs,$base,'','All',$earlier);
inspect(!$after['review']['owners'] && $after['review']['plan_changes']['acceptance']['to']==='Revised rules','missing owner resolved and acceptance updated');
inspect(!str_contains($after['review']['prior_issues']['OQ-API']['assessment'],'Passing retest'),'historical retest has no current claim');
inspect(str_contains(Export::render($after,'CHG','csv'),'"\'=FORMULA()"'),'formula-safe plan change');
inspect($before===json_encode($p,JSON_THROW_ON_ERROR),'frozen report unchanged');
echo "$checks offline review and inspection checks passed.\n";
