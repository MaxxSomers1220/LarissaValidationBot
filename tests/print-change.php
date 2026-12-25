<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

// Small fictional change rehearsal. No REDCap bootstrap, log access or template import.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/packet-fixture.php';
require_once __DIR__.'/../validation/EvidenceReader.php';
require_once __DIR__.'/../validation/Packet.php';
require_once __DIR__.'/../validation/Printer.php';

[$demo,$runs,$baseline]=sampleInputs();
// Consistent synthetic dates for the prior test, baseline, new release and review.
$baseline['started_utc']='2025-08-01T12:00:00Z';
$runs[0]['started_utc']='2025-08-03T12:00:00Z';
foreach ($baseline['rows'] as $key=>$row) $baseline['rows'][$key]['executed_utc']=$baseline['started_utc'];
foreach ($runs[0]['rows'] as $key=>$row) $runs[0]['rows'][$key]['executed_utc']=$runs[0]['started_utc'];
$plan=Library::plan(Library::initial($demo['site']),[
    'scope'=>'DemoLab DEV access and recovery','change_reference'=>'TEST-001',
    'intended_use'=>'Exercise access controls and recovery for a fictional DEV installation.'
]);
$local=['manual_date'=>'2025-06-01','manual_status'=>'Pass','review'=>'Reviewed','confirm_manual'=>'1'];
$login=['id'=>'OQ-LOGOUT','manual_actual'=>'Sign-in required after logout.','references'=>'EVID-001',
    'tester'=>'Access tester','owner'=>'Access team','remaining'=>'Repeat the access procedure after the change.']
    +$local+$demo['requirements']['R-10'];
$docs=['id'=>'IQ-RECOVERY','manual_actual'=>'Recovery exercise and procedure records reviewed.',
    'references'=>'EVID-003','tester'=>'Continuity team','owner'=>'Infrastructure',
    'remaining'=>'Review again if the storage or recovery process changes.']+$local+$demo['requirements']['R-14'];
$prior=Library::save($plan,$login,'',[],['runs'=>[$baseline]]);
$prior=Library::save($prior,$docs,'',[],['runs'=>[$baseline]]);
$updated=Library::plan($prior,['scope'=>'DemoLab DEV release change','change_reference'=>'TEST-002',
    'change_scope'=>'Reassess access, audit history and recovery following the release update.',
    'justification'=>'Review the maintenance release before wider use.',
    'implementation'=>'DEV installation record DEMO-IMP-002.','rollback'=>'Restore the prior release under DEMO-RB-002.',
    'authorization_ref'=>'DEMO-AUTH-002','disposition'=>'Investigate DEV-123 and repeat the access and audit procedures.',
    'review'=>'Open for institutional review.']);
$reuse=['evidence_action'=>'reuse','reviewer'=>'Continuity reviewer','decision_ref'=>'REVIEW-22',
    'reviewed_on'=>'2025-08-04','reason'=>'The recovery infrastructure and procedure are unchanged. The controlled exercise covers the affected storage.'];
$updated=Library::save($updated,$reuse+$docs,'IQ-RECOVERY',[],compact('runs','baseline'));
$failed=['id'=>'OQ-AUDIT','manual_date'=>'2025-08-04','manual_status'=>'Fail','review'=>'Needs action',
    'confirm_manual'=>'1','manual_actual'=>'Expected audit entry missing in the synthetic exercise.',
    'references'=>'EVID-002','tester'=>'Workflow tester','deviation'=>'DEV-123','remediation'=>'INV-07',
    'owner'=>'Quality lead','remaining'=>'Investigate the missing entry and document a repeat test.']
    +$demo['requirements']['R-11'];
$updated=Library::save($updated,$failed,'',[],compact('runs','baseline'));
$packet=Packet::build($updated,$runs,$baseline,'','All',$prior);
// The demonstration library itself may never contain outcomes. Mark this transient
// print fixture as fictional only after exercising the ordinary local assessment.
$packet['example']=true;
foreach ($packet['documents'] as $code=>$id) $packet['documents'][$code]='LAR-SAMPLE-'.$code.'-'.$packet['id'];
echo Printer::html($packet,'CHG');
