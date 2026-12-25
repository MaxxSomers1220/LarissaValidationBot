<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

// Fictional change exercise. This script never loads a REDCap instance or writes logs.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/packet-fixture.php';
require_once __DIR__.'/../validation/EvidenceReader.php';
require_once __DIR__.'/../validation/Packet.php';
require_once __DIR__.'/../validation/Export.php';

$count=0;
function verify(bool $ok,string $name): void
{
    global $count;
    if (!$ok) throw new \RuntimeException('Failed assessment check for '.$name);
    ++$count;
}
function denied(callable $test,string $name): void
{
    try { $test(); }
    catch (InputError $error) { verify(!str_contains($error->getMessage(),'PRIVATE_VALUE'),$name); return; }
    throw new \RuntimeException('Expected rejection for '.$name);
}
function csvRows(array $packet): array
{
    $lines=explode("\r\n",trim(Export::render($packet,'CHG','csv')));
    $keys=str_getcsv(array_shift($lines),',','"','');
    $data=[];
    foreach ($lines as $line) $data[]=array_combine($keys,str_getcsv($line,',','"',''));
    return $data;
}
[$example,$runs,$baseline]=sampleInputs();
// Keep test decisions in the past, independent of the dates in the printable demo.
$baseline['started_utc']='2025-08-01T12:00:00Z';
foreach ($baseline['rows'] as $key=>$item) $baseline['rows'][$key]['executed_utc']=$baseline['started_utc'];
$selection=compact('runs','baseline');
$plan=Library::plan(Library::initial($example['site']),[
    'scope'=>'Access review','change_reference'=>'TEST-001','authorization_ref'=>'AUTH-OLD',
    'implementation'=>'IMPL-OLD','closure_ref'=>'CLOSE-OLD','review'=>'REV-OLD','disposition'=>'DISP-OLD'
]);
$case=['id'=>'OQ-LOGOUT','title'=>'End an authenticated session','category'=>'OQ',
    'criteria'=>'The test user must sign in again after signing out.','expected'=>'Sign-in required',
    'procedures'=>'TEST-LOGOUT','procedure'=>'Sign out and revisit the restricted area.',
    'manual_date'=>'2025-06-01','manual_status'=>'Pass','manual_actual'=>'Sign-in required.',
    'references'=>'EVID-001','review'=>'Reviewed','confirm_manual'=>'1','tester'=>'TESTER-01'];
$decision=['evidence_action'=>'reuse','reviewer'=>'QA-01','reviewed_on'=>'2025-08-02',
    'decision_ref'=>'REVIEW-22','reason'=>'Session handling and access controls were unchanged.'];
$retest=['evidence_action'=>'retest','tester'=>'TESTER-02','manual_date'=>'2025-08-03',
    'retest'=>'RT-02','references'=>'EVID-003','manual_actual'=>'Sign-in required on repeat.'];
foreach (['Manual verification','Documentary evidence review'] as $method) {
    $input=['method'=>$method]+$case;
    $original=Library::save($plan,$input,'',[]);
    $frozen=Packet::build($original);
    $snapshot=Export::render($frozen,'ALL','json');
    verify($frozen['summary']['verified']===1 && $frozen['rows']['OQ-LOGOUT']['local']['state']==='Current','initial outcome');
    foreach (['scope','change_reference','change_scope','acceptance','intended_use'] as $key) {
        $new=Library::plan($original,[$key=>'Changed']);
        verify(Packet::build($new)['summary']['verified']===0,'new cycle for '.$key);
        $back=Library::plan($new,[$key=>$original['plan'][$key]]);
        verify(Packet::build($back)['summary']['verified']===0,'reverting plan cannot restore credit for '.$key);
    }
    $edited=Library::plan($original,['maintenance'=>'Annual review']);
    verify(Packet::build($edited)['summary']['verified']===1,'unrelated edit keeps context');
    $change=Library::plan($original,['scope'=>'Access after upgrade','change_reference'=>'TEST-002']);
    foreach (['authorization_ref','implementation','closure_ref','review','disposition'] as $key) {
        verify($change['plan'][$key]==='','old control cleared '.$key);
    }
    $stale=Packet::build($change,$runs,$baseline,'','All',$original);
    $row=$stale['rows']['OQ-LOGOUT'];
    verify($row['status']==='Not Verified' && $row['manual_status']==='Pass' &&
        $row['local']['state']==='Historical' && $row['local']['original_change']==='TEST-001' &&
        $stale['summary']['verified']===0 && $stale['summary']['historical']===1 &&
        $stale['summary']['incomplete'],'historical pass has no credit');
    verify(str_contains(Printer::html($stale,'VSR'),'Validation evidence remains incomplete'),'explicit VSR warning');
    $save=static fn(array $params,?array $lib=null)=>Library::save($lib??$change,$params+$input,'OQ-LOGOUT',[],$selection);
    $keep=$save(['owner'=>'Access team']);
    verify(Packet::build($keep,$runs,$baseline)['summary']['verified']===0,'checkbox and owner cannot move evidence');
    foreach (['reviewer','reviewed_on','decision_ref','reason'] as $field) {
        denied(fn()=>$save([$field=>'']+$decision),'missing '.$field);
    }
    foreach (['2025-05-31','2025-07-31','2025-02-30','9999-12-31'] as $value) {
        denied(fn()=>$save(['reviewed_on'=>$value]+$decision),'invalid review date');
    }
    foreach (['title','description','source','reference','manual_date','procedure','criteria','manual_actual','references',
        'expected','deviation','exception','tester'] as $key) {
        denied(fn()=>$save([$key=>$key==='manual_date'?'2025-06-02':'Changed']+$decision),'reuse with altered '.$key);
    }
    denied(fn()=>$save(['reason'=>'https://PRIVATE_VALUE']+$decision),'sensitive decision');
    denied(fn()=>$save(['cycle'=>['id'=>'forged']]),'posted binding');
    denied(fn()=>$save(['review'=>'Pending']+$decision),'unreviewed reuse');
    denied(fn()=>$save(['confirm_manual'=>'0']+$decision),'missing confirmation');
    $reused=$save($decision,$keep);
    $accepted=Packet::build($reused,$runs,$baseline);
    $local=$accepted['rows']['OQ-LOGOUT']['local'];
    verify($local['state']==='Reused' && $local['decision_revision']===$reused['id'] &&
        $local['source_revision']===$original['id'] && $local['tester']==='TESTER-01' &&
        $accepted['summary']['verified']===1 && $accepted['rows']['OQ-LOGOUT']['owner']==='Access team','documented reuse');
    foreach (['CHG','VSR','OQ','ALL'] as $code) {
        $html=Printer::html($accepted,$code);
        foreach (['QA-01','REVIEW-22','EVID-001','TEST-001','TESTER-01','2025-06-01','2025-08-02',$decision['reason']] as $needle) {
            verify(str_contains($html,$needle),$code.' has reuse trace '.$needle);
        }
    }
    $csv=csvRows($accepted)[0];
    verify($csv['local_state']==='Reused' && $csv['local_reason']===$decision['reason'] &&
        $csv['local_decision_ref']==='REVIEW-22' && $csv['open_requirement']==='No','CSV reuse trace');
    denied(fn()=>$save($decision,$reused),'duplicate decision ID');
    verify(!Packet::build($reused,$runs,null)['summary']['verified'],'baseline removed');
    $otherBase=['id'=>str_repeat('b',24),'rows'=>[]]+$baseline;
    verify(!Packet::build($reused,$runs,$otherBase)['summary']['verified'],'different baseline');
    verify(!Packet::build($reused,$runs,$baseline,'Other scope')['summary']['verified'],'scope override');
    $release=[['redcap_version'=>'18.1.2','rows'=>[]]+$runs[0]];
    verify(!Packet::build($reused,$release,$baseline)['summary']['verified'],'changed release');
    verify(!Packet::build(Library::plan($reused,['change_reference'=>'TEST-003']),$runs,$baseline)['summary']['verified'],'later change');
    foreach (['tester'=>'','retest'=>'','references'=>'EVID-001,EVID-003','manual_date'=>'2025-07-31'] as $key=>$value) {
        denied(fn()=>$save([$key=>$value]+$retest),'invalid retest '.$key);
    }
    $repeat=$save($retest);
    $newRow=Packet::build($repeat,$runs,$baseline)['rows']['OQ-LOGOUT'];
    verify($newRow['verified'] && $newRow['local']['state']==='Retested' && $newRow['local']['tester']==='TESTER-02' &&
        $newRow['local']['original_baseline']==='review/'.$baseline['id'] && $newRow['references']===['EVID-003'],'new execution');
    $stored=$repeat['requirements']['OQ-LOGOUT'];
    denied(fn()=>$save(['retest'=>'','tester'=>'']+$stored,$repeat),'cannot remove retest on keep');
    denied(fn()=>$save(['retest'=>'Changed','tester'=>'']+$decision+$stored,$repeat),'cannot replace retest on reuse');
    $broken=$repeat;
    $broken['requirements']['OQ-LOGOUT']['retest']='';
    denied(fn()=>Library::validate($broken),'damaged retest record');
    $cleared=$save(['manual_status'=>'Not Run','manual_date'=>'','manual_actual'=>'']);
    denied(fn()=>$save([],$cleared),'clear and restore old proof');
    $plain=Library::save($plan,$input,'',[],['runs'=>$runs]);
    foreach ([['baseline'=>$baseline['id']]+$runs[0],['redcap_version'=>'Unavailable','rows'=>[]]+$runs[0]] as $invalid) {
        $missing=Packet::build($plain,[$invalid]);
        verify(!$missing['summary']['verified'] && $missing['findings']['comparison_gaps'],'ambiguous context held');
        denied(fn()=>Library::save($plain,$decision+$input,'OQ-LOGOUT',[],['runs'=>[$invalid]]),'ambiguous reuse');
    }
    verify($snapshot===Export::render($frozen,'ALL','json') && $original['plan']['change_reference']==='TEST-001','unchanged original');
}

$failed=['id'=>'OQ-AUDIT','title'=>'Review audit history','criteria'=>'Test edit appears in history.',
    'expected'=>'Edit visible','procedures'=>'TEST-AUDIT','procedure'=>'Review synthetic history.',
    'manual_status'=>'Fail','manual_actual'=>'Expected edit missing.','manual_date'=>'2025-08-03',
    'method'=>'Manual verification','references'=>'EVID-002','deviation'=>'DEV-123','exception'=>'EX-07',
    'review'=>'Needs action','owner'=>'QA team','remaining'=>'Investigate omission','retest'=>'RT-07',
    'remediation'=>'FIX-07','impact'=>'Incomplete history']+$case;
$failedLib=Library::save($change,$failed,'',[],$selection);
denied(fn()=>Library::save($failedLib,$decision+$failed,'OQ-AUDIT',[],$selection),'reuse of failed outcome');
$profile=['kind'=>'profile','id'=>str_repeat('a',24),'document_id'=>'PROFILE-07']+$runs[0];
$profile['rows']=['profile/ENV-01'=>['run_id'=>$profile['id'],'scoped_id'=>'profile/ENV-01',
    'document_id'=>'PROFILE-07','status'=>'Warning','display_status'=>'Warning']+$runs[0]['rows']['review/ENV-01']];
$both=[$runs[0],$profile];
$packet=Packet::build($failedLib,$both,$baseline);
verify($packet['findings']['requirements']===['OQ-LOGOUT','OQ-AUDIT'] &&
    $packet['summary']['unresolved']===2 && count($packet['findings']['technical'])===2,'shared register');
foreach (['VSR','CHG','ALL'] as $code) {
    $html=Printer::html($packet,$code);
    foreach (['OQ-LOGOUT','OQ-AUDIT','DEV-123','EX-07','QA team','FIX-07','RT-07','Investigate omission',
        'review/WEB-01','profile/ENV-01','Fail','Unmapped',$packet['documents']['RTM']] as $needle) {
        verify(str_contains($html,$needle),$code.' contains '.$needle);
    }
}
$noBase=Packet::build($failedLib,$both);
verify(str_contains(Printer::html($noBase,'CHG'),'No baseline selected'),'missing baseline visible');
$filtered=Packet::build($failedLib,$both,null,'','IQ');
verify(!$filtered['findings']['requirements'] && count($filtered['findings']['technical'])===2,'scope filter keeps technical cautions');
$csv=csvRows($noBase);
verify(array_column($csv,'open_requirement','requirement_id')['OQ-AUDIT']==='Yes' &&
    array_column($csv,'open_technical','scoped_id')['profile/ENV-01']==='Yes' &&
    in_array('comparison gap',array_column($csv,'row_type'),true),'CSV register');
$json=json_decode(Export::render($packet,'CHG','json'),true,32,JSON_THROW_ON_ERROR);
verify($json['findings']===$packet['findings'] && $json['rows']['OQ-AUDIT']['owner']==='QA team','JSON register');
$next=Library::plan($failedLib,['change_reference'=>'TEST-004']);
verify(Packet::build($next,$both,$baseline)['rows']['OQ-AUDIT']['status']==='Fail','old failures visible');
echo "$count change reassessment and reconciliation checks passed offline.\n";
