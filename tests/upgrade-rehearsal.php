<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

// CLI-only, fictional process rehearsal. No host, run execution, log operations or study records.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/packet-fixture.php';
require_once __DIR__.'/../validation/EvidenceReader.php';
require_once __DIR__.'/../validation/Packet.php';
require_once __DIR__.'/../validation/Export.php';

/** Freeze only the generated ID and clock in this in-memory fixture, including cycle references. */
function rehearsalRevision(array $revision, string $day): array
{
    $original=$revision['id'];
    $stable=substr(hash('sha256','fictional-upgrade-revision-'.$revision['revision']),0,24);
    array_walk_recursive($revision,static function (&$value) use ($original,$stable): void {
        if ($value===$original) $value=$stable;
    });
    $revision['created']=sprintf('%sT18:%02d:00Z',$day,$revision['revision']);
    Library::validate($revision);
    return $revision;
}

/** Build local requirements through the same save and decision paths as the system administrator. */
function rehearsalInputs(): array
{
    [, $runs, $baseline]=sampleInputs();
    $snapshot=static function (array $run, string $date): array {
        $run['id']=substr(hash('sha256','fictional-dashboard-'.$date),0,24);
        $run['document_id']='LAR-REVIEW-'.$run['id'];
        $run['started_utc']=$date.'T15:00:00Z';
        $run['module_version']='0.4.1';
        foreach ($run['rows'] as $id=>$row) {
            $run['rows'][$id]=['run_id'=>$run['id'],'document_id'=>$run['document_id'],
                'executed_utc'=>$run['started_utc'],'module_version'=>$run['module_version'],
                'check_revision'=>'Not recorded']+$row;
        }
        $run['rows']['review/EM-01']['expected']=$run['rows']['review/EM-01']['actual']='larissa_v0.4.1';
        return $run;
    };
    $baseline=$snapshot($baseline,'2025-01-06');
    $runs=[$snapshot($runs[0],'2025-01-10')];
    $initial=Library::plan(Library::initial($baseline['site']),[
        'scope'=>'Fictional DEV study workflows before upgrade','change_reference'=>'DEMO-041',
        'intended_use'=>'Collect electronic consent, control staff access, retain audit history and export permitted data for a fictional study.',
        'responsibilities'=>'The system owner defines the scope. Testers retain originals. The quality team reviews discrepancies and disposition.',
        'strategy'=>'Check connectivity and recovery records. Test access, audit history and API exports. Rehearse the consent workflow.',
        'acceptance'=>'Obtain evidence for every applicable requirement. Investigate adverse readings and document all exceptions.',
        'maintenance'=>'Reassess after upgrades and changes to integrations or procedures.',
        'retention'=>'Retain controlled copies, original results and decisions under DEMO-RET-01.',
        'change_control'=>'Compare release snapshots and procedure outcomes. Document a human decision in the external change record.'
    ]);
    $prior=rehearsalRevision($initial,'2025-01-05');
    $local=['method'=>'Manual verification','category'=>'OQ','risk'=>'High','source'=>'Fictional study protocol'];
    $passed=['manual_status'=>'Pass','manual_date'=>'2025-01-07','review'=>'Reviewed','confirm_manual'=>'1'];
    $recovery=['id'=>'IQ-RECOVERY','category'=>'IQ','title'=>'Recovery records','reference'=>'PLAN-02',
        'method'=>'Documentary evidence review','criteria'=>'The controlled exercise covers all in-scope storage.',
        'expected'=>'The latest exercise includes both data and files.',
        'procedures'=>'DOC-02','procedure'=>'Compare the recovery record against the current storage register.',
        'rationale'=>'Recovery protects the availability of essential records.','impact'=>'Loss of study files',
        'mitigation'=>'Review both restore paths.','owner'=>'Continuity lead','remaining'=>'Recheck after storage changes.',
        'tester'=>'Continuity reviewer','manual_actual'=>'Both restore paths were exercised.','references'=>'EV-REC-01']+$passed+$local;
    $api=['id'=>'OQ-API','title'=>'Restricted API export','reference'=>'PLAN-03',
        'criteria'=>'The permitted fields match the approved field list exactly.','expected'=>'All three permitted fields and no others.',
        'procedures'=>'PROC-03','procedure'=>'Compare the headers in a synthetic export with the agreed list.',
        'rationale'=>'Incomplete transfers can bias analysis.','impact'=>'Incomplete analysis data',
        'mitigation'=>'Reconcile the export after every mapping change.','owner'=>'Integration lead',
        'manual_date'=>'2025-01-08','manual_status'=>'Fail','manual_actual'=>'One permitted field was missing.',
        'tester'=>'Integration tester','references'=>'EV-API-01','confirm_manual'=>'1','review'=>'Needs action',
        'deviation'=>'DEV-107','remediation'=>'FIX-107','remaining'=>'Correct the export map and repeat the comparison.']+$local;
    $consent=['id'=>'PQ-ECONSENT','category'=>'PQ','title'=>'Electronic consent','reference'=>'PLAN-06',
        'criteria'=>'A completed consent yields a readable copy.','expected'=>'A readable copy is retained.',
        'procedures'=>'PROC-06','procedure'=>'Complete the synthetic consent workflow and inspect the retained copy.',
        'rationale'=>'The consent version must be traceable.','impact'=>'Uncertain consent provenance',
        'mitigation'=>'Compare the copy against the controlled version.','owner'=>'Study lead',
        'remaining'=>'Execute the consent procedure and retain a copy reference.']+$local;
    $requirements=[
        ['id'=>'IQ-DB','category'=>'IQ','title'=>'Database connection','reference'=>'PLAN-01',
            'method'=>'Automated verification','mode'=>'Exact technical criterion','checks'=>['review/DB-01'],
            'criteria'=>'The scalar connectivity probe returns one row containing 1.','expected'=>'One row with the value 1',
            'review'=>'Reviewed','risk'=>'Moderate','owner'=>'System owner','rationale'=>'Database access is essential.',
            'impact'=>'Unavailable service','mitigation'=>'Check connectivity on each node.','remaining'=>'Review other nodes separately.']+$local,
        $recovery,$api,
        ['id'=>'OQ-SSO','title'=>'External sign-in','reference'=>'PLAN-04',
            'criteria'=>'A signed-out user cannot resume the prior session.','expected'=>'Fresh sign-in required.',
            'procedures'=>'PROC-04','procedure'=>'End the test session and revisit the restricted page.',
            'rationale'=>'Stale sessions can permit unauthorized access.','impact'=>'Inappropriate access',
            'mitigation'=>'Verify logout with the external identity provider.','owner'=>'Identity lead',
            'remaining'=>'Repeat sign-out against the new release.','tester'=>'Access tester',
            'manual_actual'=>'Fresh sign-in was required.','references'=>'EV-SSO-01']+$passed+$local,
        ['id'=>'OQ-AUDIT','title'=>'Audit history','reference'=>'PLAN-05',
            'criteria'=>'The audit history shows the synthetic correction.','expected'=>'One corresponding correction event.',
            'procedures'=>'PROC-05','procedure'=>'Compare the synthetic correction with its audit history.',
            'rationale'=>'Corrections must be reconstructable.','impact'=>'An unexplained change may escape review.',
            'mitigation'=>'Investigate missing events before relying on the history.',
            'remaining'=>'Assign an investigator and repeat the audit check.']+$local,
        $consent
    ];
    foreach ($requirements as $row) {
        $prior=rehearsalRevision(Library::save($prior,$row,'',$baseline['rows'],['runs'=>[$baseline]]),'2025-01-08');
    }
    $next=rehearsalRevision(Library::plan($prior,[
        'scope'=>'Fictional DEV study workflows after upgrade','change_reference'=>'DEMO-042',
        'change_scope'=>'Upgrade REDCap from 17.3.33 to 17.3.34 and correct the API export mapping.',
        'justification'=>'Evaluate a maintenance release and restore all permitted export fields.',
        'implementation'=>'DEV installation under IMP-042 and mapping correction FIX-107.',
        'authorization_ref'=>'AUTH-042','rollback'=>'Restore the previous release and export map under RB-042.',
        'disposition'=>'Hold for audit investigation and outstanding workflow tests.',
        'review'=>'Quality review pending.'
    ]),'2025-01-10');
    $edits=[
        ['evidence_action'=>'reuse','reviewer'=>'Quality reviewer','reviewed_on'=>'2025-01-11',
            'decision_ref'=>'REUSE-02','reason'=>'The storage register and recovery procedures are unchanged. The exercise covers both paths.']+$recovery,
        ['evidence_action'=>'retest','manual_status'=>'Pass','manual_date'=>'2025-01-11','review'=>'Reviewed',
            'manual_actual'=>'All three permitted fields matched. No additional fields were present.',
            'references'=>'EV-API-02','tester'=>'Independent tester','deviation'=>'','retest'=>'RT-107',
            'remaining'=>'Reconcile again after any export map change.']+$api,
        ['manual_status'=>'Fail','manual_date'=>'2025-01-11','confirm_manual'=>'1','review'=>'Needs action',
            'manual_actual'=>'The correction event was missing.','references'=>'EV-AUDIT-01',
            'tester'=>'Audit tester','deviation'=>'DEV-123']+$prior['requirements']['OQ-AUDIT'],
        ['criteria'=>'The retained copy is readable and identifies the agreed consent version.',
            'expected'=>'A readable copy shows the current version identifier.']+$consent
    ];
    foreach ($edits as $row) {
        $next=rehearsalRevision(Library::save($next,$row,$row['id'],$runs[0]['rows'],compact('runs','baseline')),'2025-01-11');
    }
    return [$next,$runs,$baseline,'','All',$prior];
}

/** For offline export only. The example template in REDCap contains no simulated outcomes. */
function upgradeRehearsal(): array
{
    $packet=Packet::build(...rehearsalInputs());
    $packet['created']='2025-01-12T16:00:00+00:00';
    $packet['example']=true;
    foreach ($packet['documents'] as $code=>$id) $packet['documents'][$code]='LAR-SAMPLE-'.$code.'-'.$packet['id'];
    return $packet;
}
