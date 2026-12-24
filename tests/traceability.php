<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

use InvalidArgumentException;
use RuntimeException;
use RigbysCloud\LarissaExternalModule\Evidence;

// Offline model and document tests. No REDCap bootstrap, module object, database or probe.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/packet-fixture.php';
require_once __DIR__.'/../validation/EvidenceReader.php';
require_once __DIR__.'/../validation/Packet.php';
require_once __DIR__.'/../validation/Printer.php';

$count = 0;
function expect(bool $ok, string $label): void
{
    global $count;
    if (!$ok) throw new RuntimeException('Failed validation test for '.$label);
    ++$count;
}

function rejects(callable $test, string $label): void
{
    try {
        $test();
    } catch (InvalidArgumentException $e) {
        expect(!str_contains($e->getMessage(), 'PRIVATE_VALUE'), $label.' and no disclosure');
        return;
    }
    throw new RuntimeException('Expected rejection of '.$label);
}

[$example, $runs, $baseline] = sampleInputs();
$current = $runs[0];
$site = 'DEV / DemoLab';
$initial = Library::initial($site);
expect($initial['requirements']===[] && !$initial['example'], 'no automatic example requirements');
expect(Packet::build($initial)['summary']['incomplete'], 'empty scope cannot establish validation');
expect(Packet::build($example)['summary']['not_run']===15, 'example template contains no execution evidence');
rejects(fn()=>Library::plan($example,['review'=>'Reviewed']), 'writing to sample plan');
rejects(fn()=>Library::save($example,[], '', []), 'writing to sample requirements');
rejects(fn()=>Library::plan(Library::initial('DEV'),['scope'=>'Demo']), 'unlabelled site');
expect(EvidenceReader::reference('review/'.$current['id'])===['review',$current['id']], 'scoped lookup');
rejects(fn()=>EvidenceReader::reference('review/ENV-01'), 'check ID used as run ID');

$sample = Packet::build($example,$runs,$baseline);
$summary = $sample['summary'];
expect($sample['example'] && $summary['applicable']===15 && $summary['verified']===8 &&
    $summary['unresolved']===7 && $summary['not_run']===6 && $summary['facts']===9 &&
    $summary['incomplete'], 'sample packet reconciles');
expect(array_count_values(array_column($current['rows'],'status'))===['Pass'=>8,'Not Verified'=>1] &&
    $sample['rows']['R-06']['status']==='Not Verified', 'simulated dashboard results');
expect($sample['document_status']==='For review' && count(array_unique($sample['documents']))===9,
    'draft documents and appendix have unique IDs');
$all = Printer::html($sample);
expect(str_contains($all,'Letter') && str_contains($all,'@media print') &&
    str_contains($all,'overflow-wrap') && str_contains($all,'break-before'), 'print layout and wrapping');
foreach (Packet::CODES as $code) {
    $view = Printer::html($sample,$code);
    foreach ([$sample['documents'][$code], Printer::TITLES[$code], 'For review', $site,
        $current['document_id'], $current['library_version'], '17.3.34', '0.3.6', 'Sample only'] as $value) {
        expect(str_contains($view,$value) && str_contains($all,$value), $code.' shared document control');
    }
    $views[$code] = $view;
}
rejects(fn()=>Printer::html($sample,'UNKNOWN'), 'unknown document');
expect(str_contains($views['VSR'],'Validation evidence remains incomplete') &&
    str_contains($views['VSR'],'<b>8</b> verified') && str_contains($views['VSR'],'<b>7</b> unresolved'),
    'summary explicitly incomplete');
foreach ($sample['rows'] as $id=>$r) {
    $qualification = $views[$r['category']];
    $identifier = $r['checks'][0] ?? $r['procedures'][0];
    foreach ([$id,$identifier,$r['criteria'],$r['status']] as $value) {
        expect(str_contains($qualification,$value) && str_contains($views['RTM'],$value), $id.' qualification and matrix agree');
    }
    if ($r['checks']) {
        expect($r['evidence']===[$current['rows'][$identifier]] && $r['expected']===$r['evidence'][0]['expected'],
            $id.' complete evidence provenance and exact expected result');
    } else {
        expect($r['evidence']===[] && $r['status']==='Not Run' && str_contains($qualification,$r['procedure']),
            $id.' procedure without external outcome');
    }
}
expect(str_contains($views['CHG'],$baseline['document_id']) && str_contains($views['CHG'],'17.3.33') &&
    str_contains($views['CHG'],$example['plan']['change_reference']), 'baseline and local change reference');
expect(str_contains($views['RISK'],'RK-07') && str_contains($views['RISK'],'RK-01'), 'example risks');
expect(Printer::html($sample)===$all, 'stable re-render of frozen packet');

// Exact technical criteria, applicable scope and immutable revisions.
$catalogue = array_fill_keys(array_keys($current['rows']), 'Dashboard') +
    ['profile/ENV-01'=>'Release', 'self/LAR-001'=>'Module'];
$req = ['id'=>'IQ-01','title'=>'Release target','criteria'=>'Release matches agreed target.',
    'category'=>'IQ','mode'=>'Exact technical criterion','method'=>'Automated verification',
    'checks'=>['review/ENV-01'],'expected'=>'17.3.34','review'=>'Reviewed'];
$rev1 = Library::save($initial,$req,'',$catalogue);
$frozen = Packet::build($rev1,$runs);
$rev2 = Library::save($rev1,['criteria'=>'Release meets revised target.','expected'=>'17.3.35']+$req,'IQ-01',$catalogue);
$rev3 = Library::plan($rev2,['scope'=>'DEV & TEST review','responsibilities'=>'Technical owner']);
Library::validate(json_decode(json_encode($rev3,JSON_THROW_ON_ERROR),true,16,JSON_THROW_ON_ERROR));
expect($rev3['revision']===3 && $rev3['parent']===$rev2['id'] && $rev2['parent']===$rev1['id'] &&
    $rev1['plan']['scope']==='' && $rev2['requirements']['IQ-01']['review']==='Pending', 'revision lineage and review reset');
expect($frozen['rows']['IQ-01']['verified'] && !$frozen['summary']['incomplete'] &&
    $frozen['rows']['IQ-01']['criteria']===$req['criteria'] &&
    Packet::build($rev1,$runs)['documents']===$frozen['documents'], 'original assessment preserved');
$updated = Packet::build($rev3,$runs,$baseline,'','All',$rev1,2);
expect($updated['rows']['IQ-01']['status']==='Not Verified' && $updated['revision']===2 &&
    $updated['documents']!==$frozen['documents'], 'revised acceptance cannot reuse differing expectation');
expect(str_contains(Printer::html($updated,'VMP'),'DEV &amp; TEST review') &&
    str_contains(Printer::html($updated,'VMP'),'Institutional input needed'), 'escaped plan and incomplete sections');
expect(str_contains(implode(' ',$updated['criteria_changes']), 'Release meets revised target.') &&
    $updated['previous_library']===$rev1['id'], 'institutional changes separately identified');
$changes = array_column($updated['changes'],null,'scoped_id');
expect($changes['review/ENV-01']['comparison']==='Policy changed' &&
    $changes['review/ENV-01']['requirements']===['IQ-01'] &&
    $changes['review/WEB-01']['comparison']==='Unresolved in both', 'expected change and continuing gap');
expect(Packet::build($rev1)['rows']['IQ-01']['status']==='Not Run', 'no run selected');
expect(Packet::build($rev1,$runs,null,'','OQ')['summary']['incomplete'], 'empty filtered scope');
$remapped = Library::save($rev1,['criteria'=>'Updated release criterion.']+$req,'IQ-01',$catalogue);
expect(Packet::build($remapped,$runs)['summary']['verified']===0, 'changed criterion requires another review');
$confirmed = Library::save($rev2,['review'=>'Reviewed']+$rev2['requirements']['IQ-01'],'IQ-01',$catalogue);
expect(Packet::build($confirmed,$runs)['summary']['verified']===0, 'review cannot override mismatched expectation');
foreach (['actual','executed_utc'] as $field) {
    $incomplete = $current;
    $incomplete['rows']['review/ENV-01'][$field] = '';
    expect(Packet::build($rev1,[$incomplete])['summary']['verified']===0, 'missing '.$field.' cannot pass');
}
rejects(fn()=>Library::save($rev1,$req,'',$catalogue), 'duplicate requirement');
rejects(fn()=>Library::save($rev1,['id'=>'IQ-02']+$req,'IQ-01',$catalogue), 'renamed requirement');
foreach ([['checks'=>['review/MISSING']], ['checks'=>['review/ENV-01','review/ENV-01']],
    ['category'=>'OQ'], ['method'=>'Automated observation'], ['applicability'=>'Deferred'],
    ['review'=>'Approved'], ['expected'=>''], ['status'=>'Pass'], ['title'=>str_repeat('x',121)],
    ['references'=>'../PRIVATE_VALUE'], ['procedure'=>'SECRET=PRIVATE_VALUE'], ['source'=>'PRIVATE_VALUE@example.org'],
    ['description'=>'<b>PRIVATE_VALUE</b>'], ['reference'=>'https://example.org/PRIVATE_VALUE'],
    ['criteria'=>"\u{00a0}"], ['source'=>'docs/PRIVATE_VALUE.pdf']] as $bad) {
    rejects(fn()=>Library::save($initial,$bad+$req,'',$catalogue), 'invalid or sensitive requirement');
}
$badLibrary = $rev1;
$badLibrary['requirements']['IQ-01']['checks'] = ['ENV-01'];
rejects(fn()=>Library::validate($badLibrary), 'unscoped mapping at rest');

foreach (['Warning','Fail','Error','Not Verified','Not Applicable','Observed'] as $label) {
    $changed = $current;
    $changed['rows']['review/ENV-01']['display_status'] = $label;
    $changed['rows']['review/ENV-01']['status'] = $label==='Observed' ? 'Pass' : $label;
    $row = Packet::build($rev1,[$changed])['rows']['IQ-01'];
    expect(!$row['verified'] && $row['status']===($label==='Not Applicable'?'Not Verified':$label),
        $label.' cannot establish an applicable criterion');
}
$changed = $current;
$changed['rows']['review/WEB-02']['status'] = $changed['rows']['review/WEB-02']['display_status'] = 'Fail';
$changed['rows']['review/WEB-02']['actual'] = 'Disabled';
$delta = Packet::build($rev1,[$changed],$baseline);
expect(array_column($delta['changes'],'comparison','scoped_id')['review/WEB-02']==='Regression',
    'regression under unchanged expectation');
$observed = $current;
$observed['rows']['review/ENV-01']['verification_method'] = Evidence::OBSERVATION;
expect(Packet::build($rev1,[$observed])['rows']['IQ-01']['status']==='Observed', 'native observation cannot pass');
foreach (['OQ','PQ','Other'] as $area) {
    $support = Library::save($initial,['category'=>$area,'mode'=>'Supporting only']+$req,'',$catalogue);
    expect(Packet::build($support,$runs)['rows']['IQ-01']['status']==='Observed', $area.' needs separate verification');
}
$partial = Library::save($initial,['checks'=>['review/WEB-02','review/WEB-03'],'expected'=>'Enabled']+$req,'',$catalogue);
$missing = $current;
unset($missing['rows']['review/WEB-03']);
expect(Packet::build($partial,$runs)['summary']['verified']===1 &&
    Packet::build($partial,[$missing])['summary']['verified']===0, 'all mapped checks required');

// A second scope can report the same technical fact. Preserve both records but count it once.
$profile = $current;
$profile['id'] = '23dec268f91c40a6b7120043';
$profile['kind'] = 'profile';
$profile['profile'] = 'Installation qualification';
$profile['document_id'] = 'LAR-PROFILE-'.$profile['id'];
$profile['rows'] = ['profile/ENV-01'=>[
    'run_id'=>$profile['id'],'scoped_id'=>'profile/ENV-01','document_id'=>$profile['document_id'],
    'requirement_key'=>'LAR-PROFILE-ENV-01'
] + $current['rows']['review/ENV-01']];
$both = Library::save($rev1,['id'=>'IQ-02','checks'=>['profile/ENV-01']]+$req,'',$catalogue);
$linked = Packet::build($both,[$current,$profile]);
expect($linked['summary']['facts']===1 && $linked['summary']['verified']===1 &&
    count($linked['rows']['IQ-02']['evidence'])===1, 'duplicate facts across scopes');
expect(Packet::build($both,$runs)['rows']['IQ-02']['status']==='Not Run', 'no implicit cross-scope mappings');
$self = Library::save($initial,['checks'=>['self/LAR-001']]+$req,'',$catalogue);
expect(Packet::build($self,$runs)['summary']['verified']===0, 'self checks require own evidence');
foreach (['PROD / DemoLab','DEV / OtherLab'] as $foreign) {
    $other = Library::plan(Library::initial($foreign),['scope'=>'Different site']);
    rejects(fn()=>Packet::build($other,$runs), 'foreign current run');
    rejects(fn()=>Packet::build($rev1,$runs,['site'=>$foreign]+$baseline), 'foreign baseline');
    rejects(fn()=>Packet::build($rev3,$runs,null,'','All',$other), 'foreign requirement history');
}
$foreign = $current;
$foreign['rows']['review/ENV-01']['instance_alias'] = 'OtherLab';
rejects(fn()=>Packet::build($rev1,[$foreign]), 'mismatched row provenance');
rejects(fn()=>Packet::build($rev1,[$current,$current]), 'duplicate source selection');
rejects(fn()=>Packet::build($rev1,[$current,['redcap_version'=>'17.3.33']+$profile]), 'mixed current versions');
rejects(fn()=>Packet::build($rev1,$runs,$current), 'same baseline and current evidence');
rejects(fn()=>Packet::build($rev1,[$baseline],$current), 'later baseline');
rejects(fn()=>Packet::build($rev1,$runs,$profile), 'different baseline source');

// Manual tests and documentary reviews require a retained reference and a deliberate human review.
foreach (['Manual verification','Documentary evidence review'] as $method) {
    $manual = ['id'=>'LOCAL-01','title'=>'Recovery review','criteria'=>'Recovery record is current.',
        'category'=>'OQ','expected'=>'Current record','method'=>$method,'procedure'=>'Compare with approved schedule.',
        'procedures'=>'PROC-1, PROC-2','references'=>'EV-1, EV-2','manual_actual'=>'Current record reviewed.',
        'manual_date'=>'2025-06-01','manual_status'=>'Pass','confirm_manual'=>'1'];
    foreach (['confirm_manual','manual_actual','procedure','references','procedures','manual_date'] as $key) {
        rejects(fn()=>Library::save($initial,[$key=>'']+$manual,'',$catalogue), 'manual pass without '.$key);
    }
    rejects(fn()=>Library::save($initial,['manual_date'=>'2025-02-30']+$manual,'',$catalogue), 'impossible date');
    rejects(fn()=>Library::save($initial,['manual_date'=>'2999-01-01']+$manual,'',$catalogue), 'future date');
    $pending = Library::save($initial,$manual,'',$catalogue);
    expect(Packet::build($pending)['summary']['verified']===0, 'pending manual review');
    $reviewed = ['review'=>'Reviewed']+$manual;
    $review = Library::save($pending,$reviewed,'LOCAL-01',$catalogue);
    expect(Packet::build($review)['summary']['verified']===1 &&
        $review['requirements']['LOCAL-01']['references']===['EV-1','EV-2'], 'reviewed '.$method);
    $zero = Library::save($initial,['manual_actual'=>'0']+$reviewed,'',$catalogue);
    expect(Packet::build($zero)['rows']['LOCAL-01']['actual']==='0', 'numeric zero is a real outcome');
    foreach (['criteria'=>'New criterion','procedures'=>'NEW-1','checks'=>['review/DB-01'],'references'=>'EV-3'] as $key=>$new) {
        rejects(fn()=>Library::save($review,[$key=>$new]+$reviewed,'LOCAL-01',$catalogue), 'carried outcome after changing '.$key);
    }
    $issue = ['deviation'=>'DEV-07','exception'=>'EX-01','remediation'=>'FIX-43','retest'=>'RT-12'];
    $open = Library::save($review,$issue+$reviewed,'LOCAL-01',$catalogue);
    $gap = Packet::build($open);
    expect($gap['summary']['incomplete'] && str_contains(Printer::html($gap,'VSR'),'RT-12') &&
        str_contains(Printer::html($gap,'OQ'),'DEV-07'), 'deviation and retest history');
    $new = ['criteria'=>'New criterion','manual_status'=>'Not Run','manual_actual'=>'','manual_date'=>''] + $reviewed;
    $cleared = Library::save($open,$new,'LOCAL-01',$catalogue);
    expect(Packet::build($cleared)['summary']['not_run']===1 && Packet::build($open)['summary']['incomplete'],
        'revised criterion requires new evidence');
}
foreach (['Deferred'=>'deferred','Not Applicable'=>'excluded'] as $state=>$metric) {
    $library = Library::save($initial,['applicability'=>$state,'rationale'=>'Local scope decision']+$req,'',$catalogue);
    $s = Packet::build($library,$runs)['summary'];
    expect($s[$metric]===1 && $s['verified']===0 && $s['incomplete'], $state.' never passes');
}
echo $count." offline traceability and document checks passed. No live DEV verification.\n";
