<?php
// Route, archive and integration checks against the isolated framework double in verify.php.
use RigbysCloud\LarissaExternalModule\LarissaExternalModule;
use RigbysCloud\LarissaExternalModule\Validation\{Archive, EvidenceReader, Library, Packet};
use RigbysCloud\LarissaExternalModule\Profiles as P;

if (PHP_SAPI!=='cli' || !function_exists('invoke')) exit;

$host=new LarissaExternalModule();
$site='DEV / Lab';
$token=['redcap_csrf_token'=>$host->token];
$submit=static function(string $action,array $fields=[],?string $page=null) use ($host,$site,$token):array {
    $page??=in_array($action,['save','edit','plan'],true)?'requirements':'reports';
    return invoke($host,$page,'POST',$fields+['action'=>$action,'site'=>$site,'library_id'=>'']+$token);
};
foreach (['requirements'=>'Validation Requirements','reports'=>'Validation Reports'] as $route=>$title) {
    check(in_array($title,array_column($config['links']['control-center'],'name'),true),'native link '.$title);
    [$code,$html]=invoke($host,$route);
    check($code===200 && str_contains($html,$title) && str_contains($html,'Identify this installation') &&
        !str_contains($html,'>Save as new library revision'), 'unlabelled planning guard '.$route);
    check(invoke($host,$route,'POST',[])[0]===403,'no form token '.$route);
    check(invoke($host,$route,'POST',$token,[],['HTTP_SEC_FETCH_SITE'=>'cross-site'])[0]===403,'cross-origin guard '.$route);
    $_FILES=['upload'=>[]];
    check(invoke($host,$route,'POST',$token)[0]===400,'upload denied '.$route);
    $_FILES=[];
}
check($submit('plan',['site'=>'Unspecified','plan'=>['scope'=>'Test']])[0]===422,'no unlabelled save');
$host->settings=['larissa-environment'=>'DEV','larissa-site-code'=>'Lab'];
[$code,$html]=$submit('edit');
check($code===200 && substr_count($html,'name="req[checks][]"')===65 && str_contains($html,'name="req[criteria]"'),'complete scoped catalogue');
[$code,$json]=$submit('json',['library_id'=>'example']);
$demo=json_decode($json,true,24,JSON_THROW_ON_ERROR);
check($code===200 && $demo['example'] && $demo['site']==='DEV / DemoLab' && $demo['summary']['not_run']===15 && !$demo['runs'],'read-only empty demonstration');
check($submit('record',['library_id'=>'example','report_head'=>''])[0]===422 &&
    $submit('save',['library_id'=>'example'])[0]===422 && !$host->writes && !$host->queries,'no activation or execution');
$req=['id'=>'IQ-DB','category'=>'IQ','title'=>'=DB readiness','method'=>'Automated verification',
    'criteria'=>'Read the constant without using tables.','expected'=>'One row with the value 1',
    'checks'=>['review/DB-01'],'mode'=>'Exact technical criterion','review'=>'Reviewed'];
[$code,$form]=$submit('save',['req'=>['criteria'=>'token=PRIVATE_VALUE']+$req]);
check($code===422 && !$host->writes && !str_contains($form,'PRIVATE_VALUE') &&
    str_contains($form,'=DB readiness') && str_contains($form,'name="original" value=""'),'reject unsafe text and preserve safe fields');
[$code,$form]=$submit('plan',['plan'=>['scope'=>'Local laboratory','review'=>'token=PRIVATE_VALUE']]);
check($code===422 && !$host->writes && !str_contains($form,'PRIVATE_VALUE') &&
    str_contains($form,'Local laboratory'),'unsaved plan fields sanitized');
check($submit('save',['req'=>['checks'=>['profile/UNKNOWN']]+$req])[0]===422 && !$host->writes,'invented mapping denied');
check($submit('save',['req'=>$req,'site'=>'DEV / Other'])[0]===422 && !$host->writes,'stale site rejected');
[$code,$view]=$submit('save',['req'=>$req]);
check($code===200 && str_contains($view,'Saved library revision 1') && $host->writes===1,'local requirement revision');
$first=$host->logs[0]['lr_run'];
check($submit('plan',['plan'=>['scope'=>'Outdated']])[0]===422 && $host->writes===1,'stale form rejected');
foreach (['previous_library'=>$first,'scope'=>str_repeat('A',121),'category'=>'BAD'] as $field=>$value) {
    check($submit('plan',['library_id'=>$first,'plan'=>['scope'=>'No change'],$field=>$value])[0]===422
        && $host->writes===1,'invalid selection rejected before saving plan '.$field);
}
check($submit('plan',['library_id'=>$first,'plan'=>['scope'=>'Control Center IQ','change_reference'=>'CHG-14']])[0]===200,'institutional plan');
$lib=$host->logs[1]['lr_run'];
check($submit('save',['req'=>$req,'library_id'=>$first,'original'=>'IQ-DB'])[0]===422,'retained revision read only');
[$code,$json]=$submit('json',['library_id'=>$lib]);
$data=json_decode($json,true,24,JSON_THROW_ON_ERROR);
check($data['rows']['IQ-DB']['status']==='Not Run' && $data['summary']['incomplete'] && $data['scope']==='Control Center IQ','scope before run');
check($host->queries===0,'administration never probes');

check(invoke($host,'run','POST',runPost($host))[0]===303,'real dashboard path on fake host');
$review=$host->logs[2]['lr_run'];
check(invoke($host,'profiles','POST',$token+['action'=>'start','profile'=>'before'])[0]===200,'profile baseline recorded');
$before=$host->logs[3]['lr_run'];
// Age synthetic fixtures to exercise normal cooldowns without sleeping.
$age=static function(int $index) use ($host):void {
    $run=json_decode($host->logs[$index]['lr_evidence'],true,24,JSON_THROW_ON_ERROR);
    $run['executed']=gmdate('c',time()-50);
    $run['started_utc']=gmdate('Y-m-d\TH:i:s\Z',time()-50);
    $run['sha256']=P\digest($run);
    $host->logs[$index]['lr_evidence']=json_encode($run,JSON_THROW_ON_ERROR);
};
$age(3);
$host->db='fail';
check(invoke($host,'profiles','POST',$token+['action'=>'start','profile'=>'after','base'=>$before])[0]===200,'post profile');
$after=$host->logs[4]['lr_run'];
$age(4);
check(invoke($host,'profiles','POST',$token+['action'=>'self'])[0]===200,'module self profile');
$self=$host->logs[5]['lr_run'];
$selection=['library_id'=>$lib,'runs'=>['review/'.$review,'profile/'.$after,'self/'.$self],'primary'=>'profile','category'=>'All'];
// No full rows for unselected menu entries. Each history is read once, including an in-window baseline.
$reader=new EvidenceReader($host,$site);
$reads=$host->logReads;
[$menu,$runs,$base]=$reader->select(['profile/'.$after]);
check($host->logReads-$reads===2 && count($menu)===4 && count(array_filter(array_column($menu,'rows')))===2 &&
    $runs[0]['id']===$after && $base['id']===$before && count($base['rows'])===46,'only requested evidence expanded');
$probe=clone $host;
$profile=json_decode($probe->logs[4]['lr_evidence'],true,16,JSON_THROW_ON_ERROR);
$profile['results'][1]['check_id']=$profile['results'][0]['id'];
$profile['results'][1]['scoped_id']=$profile['results'][0]['scoped_id'];
$profile['sha256']=P\digest($profile);
$probe->logs[4]['lr_evidence']=json_encode($profile,JSON_THROW_ON_ERROR);
check(invoke($probe,'requirements')[0]===503,'reject conflicting check aliases even in an unselected run');
// Push the original baseline out of the window without adding queries or altering the source logs.
$probe=clone $host;
$reader=new EvidenceReader($probe,$site);
$env=P\environment($probe);
for ($i=0;$i<23;++$i) {
    $extra=P\snapshot($env,'ENV-01',false,null);
    $probe->log('Larissa profile verification',['lr_run'=>$extra['run_id'],'lr_evidence'=>json_encode($extra,JSON_THROW_ON_ERROR)]);
}
$reads=$probe->logReads;
[,$runs,$base]=$reader->select(['profile/'.$after]);
check($probe->logReads-$reads===3 && $base['id']===$before && count($base['rows'])===46,
    'aged baseline retrieved by one ID lookup');
$foreign=json_decode($probe->logs[3]['lr_evidence'],true,16,JSON_THROW_ON_ERROR);
$foreign['site']='TEST / Lab';
$foreign['environment_label']='TEST';
$foreign['sha256']=P\digest($foreign);
$probe->logs[3]['lr_evidence']=json_encode($foreign,JSON_THROW_ON_ERROR);
[,$runs,$base]=$reader->select(['profile/'.$after]);
check($base===null && $runs[0]['baseline']===$before,'foreign original excluded from comparison');
check(invoke($probe,'reports','POST',$token+['site'=>$site,'action'=>'json','baseline'=>'profile/'.$before]+$selection)[0]===422,
    'explicit foreign older baseline rejected');
unset($probe->logs[3]);
[,$runs,$base]=$reader->select(['profile/'.$after]);
check($base===null && Packet::build(Library::initial($site),$runs)['findings']['comparison_gaps'],
    'expired original reported as a comparison gap');
unset($probe,$reader,$env);
$observations=$host->logs;
$queries=$host->queries;
[$code,$json]=$submit('json',$selection);
check($code===200 && !str_contains($json,'mock.operator') && !str_contains($json,$host->token),'redacted JSON selection');
$data=json_decode($json,true,24,JSON_THROW_ON_ERROR);
$row=$data['rows']['IQ-DB'];
check($data['baseline']['id']===$before && $data['runs'][0]['id']===$after && count($data['runs'])===3 &&
    count($data['runs'][2]['rows'])===10 && count($data['changes'])===46,'original profile comparison and self scope');
check(array_column($data['changes'],'comparison','scoped_id')['profile/ENV-03']==='Regression','retained regression');
check($row['evidence'][0]['run_id']===$review && $row['evidence'][0]['requirement_key']==='LAR-REVIEW-DB-01' &&
    $row['evidence'][0]['status']==='Pass' && $row['evidence'][0]['instance_alias']==='Lab','dashboard evidence association');
check($row['status']==='Not Verified' && $data['summary']['incomplete'] &&
    str_contains(implode(' ',$row['gaps']),'profile/ENV-03'),'conflicting current observations block automatic credit');
check($submit('json',['baseline'=>'review/'.$review]+$selection)[0]===422,'conflicting baseline denied');
check($submit('preview',['library_id'=>'example']+$selection)[0]===422,'no runs in example');
check($submit('preview',['code'=>'../bad']+$selection)[0]===422,'unregistered document denied');
check($submit('record',['report_head'=>'','library_id'=>'']+$selection)[0]===422,'explicit pinned revision on save');
$single=['library_id'=>$lib,'runs'=>['review/'.$review]];
[$code,$screen]=$submit('view',$single);
check($code===200 && str_contains($screen,'All applicable requirements in this scope passed.') &&
    str_contains($screen,'Review priorities') && str_contains($screen,'No earlier requirements revision selected.') &&
    str_contains($screen,'href="#lv-selection"') && str_contains($screen,'v0.4.0 and v0.4.1'),
    'all selected passes still show documentation and comparison needs');
foreach (array_merge(['ALL'],Packet::CODES) as $code) {
    [$status,$html]=$submit('preview',['code'=>$code]+$single);
    check($status===200 && str_contains($html,'For review') && !str_contains($html,'<script') &&
        !str_contains($html,'mock.operator') && str_contains($html,'LAR-REVIEW-'.$review),'passive HTML '.$code);
}
[$code,$csv]=$submit('csv',$single);
check($code===200 && str_contains($csv,"\"'=DB readiness\"") && str_contains($csv,'LAR-REVIEW-DB-01') &&
    !str_contains($csv,$host->token),'CSV mapping and spreadsheet safety');
check($host->queries===$queries && $host->logs===$observations,'passive previews, rejected requests and exports');
check($submit('record',['report_head'=>'']+$single)[0]===200,'retain packet');
$packetId=$host->logs[6]['lr_run'];
$saved=['packet_id'=>$packetId,'format'=>'json'];
[$code,$frozen]=$submit('saved',$saved);
$archive=json_decode($frozen,true,24,JSON_THROW_ON_ERROR);
check($code===200 && $archive['revision']===1 && $archive['rows']['IQ-DB']['verified'] && $archive['library']['id']===$lib,'frozen verification');
check($submit('record',['report_head'=>'']+$single)[0]===422 && $host->writes===7,'replay prevention');
$edit=['criteria'=>'Revised acceptance criterion.']+$req;
check($submit('save',['req'=>$edit,'original'=>'IQ-DB','library_id'=>$lib])[0]===200,'edit saves new revision');
$newId=$host->logs[7]['lr_run'];
$revised=['library_id'=>$newId,'previous_library'=>$lib]+$single;
[$code,$json]=$submit('json',$revised);
$updated=json_decode($json,true,24,JSON_THROW_ON_ERROR);
check($updated['summary']['incomplete'] && !$updated['rows']['IQ-DB']['verified'] && $updated['criteria_changes'] &&
    $updated['rows']['IQ-DB']['review']==='Pending','changed criteria pending review');
check($submit('record',['report_head'=>$packetId]+$revised)[0]===200,'second retained packet');
check($submit('saved',$saved)[1]===$frozen && $host->queries===$queries &&
    array_slice($host->logs,0,6)===$observations,'immutable original logs and byte-identical historical JSON');

// Reassess a recorded local pass through the protected Control Center routes with all three sources selected.
$cycle=['library_id'=>$newId,'baseline'=>'profile/'.$before]+$selection;
$manual=['id'=>'OQ-SESSION','title'=>'Session ends','category'=>'OQ','criteria'=>'Sign in after logout.',
    'expected'=>'Sign-in required','method'=>'Manual verification','review'=>'Reviewed','procedures'=>'TEST-01',
    'procedure'=>'Sign out and revisit the restricted page.','manual_actual'=>'Sign-in required.',
    'manual_status'=>'Pass','manual_date'=>gmdate('Y-m-d'),'references'=>'EVID-001','confirm_manual'=>'1',
    'tester'=>'QA team','owner'=>'Validation lead'];
$unknownRelease=$data['context']['release']==='Unavailable';
$priorLogs=$host->logs;
[$code,$view]=$submit('save',['req'=>$manual]+$cycle);
if ($unknownRelease) {
    check($code===422 && $host->logs===$priorLogs,'unknown release cannot bind local evidence');
    // A local-only plan can still be reviewed without substituting a release version.
    $cycle=['library_id'=>$newId,'baseline'=>''];
    [$code,$view]=$submit('save',['req'=>$manual]+$cycle);
} else {
    check(str_contains($view,$cycle['baseline']),'manual save retains original comparison');
}
check($code===200 && str_contains($view,'Current local evidence'),'manual result saved in known scope');
$cycle['library_id']=end($host->logs)['lr_run'];
$change=['change_reference'=>'CHG-15','scope'=>'Session review','justification'=>'Review the updated release.'];
[$code,$view]=$submit('plan',['plan'=>$change]+$cycle);
check($code===200 && str_contains($view,'Historical local evidence') &&
    str_contains($view,'name="baseline" value="'.$cycle['baseline'].'"'),
    'changed plan keeps selected comparison and flags old evidence');
$cycle['library_id']=end($host->logs)['lr_run'];
$editLocal=['original'=>$manual['id']]+$cycle;
[$code,$view]=$submit('edit',$editLocal);
check($code===200 && str_contains($view,'name="req[evidence_action]"') &&
    str_contains($view,'value="keep" selected') && str_contains($view,'value="reuse"') &&
    str_contains($view,'value="retest"') && str_contains($view,'CHG-14') && str_contains($view,'CHG-15'),
    'editor distinguishes original context and requires an explicit decision');
$decision=['evidence_action'=>'reuse','reviewer'=>'QA lead','reviewed_on'=>gmdate('Y-m-d'),
    'decision_ref'=>'REV-01','reason'=>'The procedure and session behavior are unchanged.','tester'=>'']+$manual;
$priorLogs=$host->logs;
foreach (['','token=PRIVATE_VALUE'] as $reason) {
    [$code,$view]=$submit('save',['req'=>['reason'=>$reason]+$decision]+$editLocal);
    check($code===422 && $host->logs===$priorLogs && !str_contains($view,'PRIVATE_VALUE') &&
        str_contains($view,'REV-01') && str_contains($view,'value="reuse" selected'),
        'rejected reuse retains safe draft fields only');
}
[$code,$json]=$submit('json',$cycle);
$oldResult=json_decode($json,true,24,JSON_THROW_ON_ERROR)['rows']['OQ-SESSION'];
check($code===200 && $oldResult['manual_status']==='Pass' && $oldResult['status']==='Not Verified' &&
    !$oldResult['verified'] && $oldResult['local']['state']==='Historical','old local pass receives no current credit');
[$code,$view]=$submit('save',['req'=>$decision]+$editLocal);
check($code===200 && str_contains($view,'Reused local evidence') && str_contains($view,'REV-01'),
    'documented reuse accepted');
$cycle['library_id']=end($host->logs)['lr_run'];
$failed=['id'=>'OQ-AUDIT','title'=>'Review audit history','criteria'=>'Expected edit appears in history.',
    'procedure'=>'Review the history for a synthetic edit.','procedures'=>'TEST-02','references'=>'EVID-002',
    'expected'=>'Edit visible','manual_actual'=>'Expected edit missing.','manual_status'=>'Fail',
    'deviation'=>'DEV-123','review'=>'Needs action']+$manual;
check($submit('save',['req'=>$failed]+$cycle)[0]===200,'separate failed local procedure');
$cycle['library_id']=end($host->logs)['lr_run'];
$priorLogs=$host->logs;
[$code,$view]=$submit('view',$cycle);
check($code===200 && str_contains($view,'Preview full validation packet') && str_contains($view,'Preview change control report') &&
    str_contains($view,'DEV-123') && ($unknownRelease ? str_contains($view,'No comparison run') :
        str_contains($view,'profile/ENV-03') && str_contains($view,$cycle['baseline'])),
    'report actions and open local and technical findings');
[$code,$json]=$submit('json',$cycle);
$assessment=json_decode($json,true,24,JSON_THROW_ON_ERROR);
$result=$assessment['rows']['OQ-SESSION'];
check($code===200 && $result['verified'] && $result['local']['state']==='Reused' &&
    $result['local']['tester']==='QA team' && $result['local']['decision_ref']==='REV-01' &&
    in_array('OQ-AUDIT',$assessment['findings']['requirements'],true),'reuse preserves attribution alongside open findings');
foreach (['CHG','ALL'] as $document) {
    [$code,$html]=$submit('preview',['code'=>$document]+$cycle);
    check($code===200 && str_contains($html,'REV-01') && str_contains($html,'OQ-AUDIT') &&
        str_contains($html,'DEV-123') && str_contains($html,'Expected edit missing.') &&
        str_contains($html,'CHG-15') && ($unknownRelease ? !str_contains($html,$after) :
            str_contains($html,$before) && str_contains($html,$after)),
        'comparison and local findings in '.$document);
}
check($submit('saved',$saved)[1]===$frozen && $host->queries===$queries && $host->logs===$priorLogs,
    'passive review leaves both original and current evidence untouched');

// Choose the earlier failed revision after a controlled retest. The current fields no longer contain DEV-123.
$retest=['evidence_action'=>'retest','manual_status'=>'Pass','manual_actual'=>'Expected edit appears.',
    'references'=>'EVID-003','retest'=>'RT-003','review'=>'Reviewed','deviation'=>'','remediation'=>'FIX-003']+$failed;
check($submit('save',['req'=>$retest,'original'=>'OQ-AUDIT']+$cycle)[0]===200,'repeat audit procedure');
$comparison=['previous_library'=>$cycle['library_id'],'library_id'=>end($host->logs)['lr_run']]+$cycle;
$priorLogs=$host->logs;
[$code,$screen]=$submit('view',$comparison);
check($code===200 && str_contains($screen,'Issues in the selected earlier revision') &&
    str_contains($screen,'DEV-123') && str_contains($screen,'EVID-002') && str_contains($screen,'EVID-003') &&
    str_contains($screen,'RT-003') && !str_contains($screen,'No earlier requirements revision selected.') &&
    !str_contains($screen,'All applicable requirements in this scope passed.'),'earlier issue and current retest coexist');
[$code,$json]=$submit('json',$comparison);
$reviewData=json_decode($json,true,24,JSON_THROW_ON_ERROR)['review'];
check($code===200 && $reviewData['items'] && $reviewData['prior_issues']['OQ-AUDIT']['deviation']==='DEV-123' &&
    str_contains($screen,htmlspecialchars($reviewData['prior_issues']['OQ-AUDIT']['assessment'],ENT_QUOTES,'UTF-8')) &&
    $host->queries===$queries && $host->logs===$priorLogs,'review priorities and retained issue comparison are passive');

$host->settings['larissa-site-code']='Different';
check($submit('json',['site'=>'DEV / Different','runs'=>$single['runs']])[0]===422 &&
    $submit('saved',['site'=>'DEV / Different']+$saved)[0]===422 &&
    $submit('view',['site'=>'DEV / Different','library_id'=>$lib])[0]===422,'other instance cannot see revisions or runs');
$host->settings['larissa-site-code']='Lab';
$host->settings['larissa-environment']='TEST';
check($submit('json',['site'=>'TEST / Lab','runs'=>$single['runs']])[0]===422 &&
    $submit('saved',['site'=>'TEST / Lab']+$saved)[0]===422,'other environment rejected');
$host->settings['larissa-environment']='DEV';
$savedLogs=$host->logs;
unset($host->logs[3]);
[$code,$out]=$submit('json',$selection);
$partial=json_decode($out,true,24,JSON_THROW_ON_ERROR);
check($partial['baseline']===null && !$partial['changes'] && $partial['runs'][0]['baseline']===$before,'expired baseline cannot produce a comparison');
$host->logs=$savedLogs;
$host->logs[2]['lr_evidence']='{}';
[$code,$out]=invoke($host,'reports');
check($code===200 && str_contains($out,'Packet history') && str_contains($out,$packetId) &&
    !str_contains($out,'Save packet revision') && $submit('saved',$saved)[1]===$frozen,'independent history despite damaged native run');
$host->logs=[$host->logs[6]];
foreach (['json','csv','html'] as $format) {
    [$code,$result]=$submit('saved',['format'=>$format]+$saved);
    check($code===200 && str_contains($result,$review) && ($format!=='json' || $result===$frozen),'replay without native history '.$format);
}
$host->logs[0]['lr_piece1'][3]='!';
check($submit('saved',$saved)[0]===503,'corrupt snapshot fails closed');
$host->logs=[];
$host->truncate=true;
check($submit('save',['req'=>$req])[0]===503,'no success for truncated receipt');
check($host->queries===$queries,'no reporting probe');

// Verify bounded multi-part readback and lookup outside the header window.
$largeHost=new LarissaExternalModule();
$libraries=new Archive($largeHost,$site,Archive::LIBRARY);
$library=Library::plan(Library::initial($site),['scope'=>'Synthetic sizing']);
for ($i=0;$i<90;++$i) {
    $id='SIZE-'.$i;
    $item=['id'=>$id,'title'=>'Archive sizing','criteria'=>'Keep original text','expected'=>'Exact match']+Library::blank();
    foreach (['description','procedure'] as $field) {
        $words=[];
        for ($j=0;$j<28;++$j) {
            $words[]=strtr(substr(hash('sha256',"$i/$field/$j"),0,20),'0123456789','ghijklmnop');
        }
        $item[$field]=implode(' ',$words);
    }
    $library['requirements'][$id]=$item;
}
$libraries->append($library,'');
check($largeHost->logs[0]['lr_piece2']!=='-' && $libraries->load($library['id'])===$library,
    'multi-part snapshot is one verified log entry');
// Both lists use one shared selection and submit only the clicked requirement ID.
$largeHost->settings=['larissa-environment'=>'DEV','larissa-site-code'=>'Lab'];
foreach (['requirements','reports'] as $route) {
    [$code,$list]=invoke($largeHost,$route);
    $forms=explode('</form>',$list);
    $editForms=array_filter($forms,static fn($form)=>str_contains($form,'<button name="original"'));
    check($code===200 && count($editForms)===1,'shared edit form '.$route);
    $editForm=reset($editForms);
    check(substr_count($editForm,'name="redcap_csrf_token"')===1 && str_contains($editForm,'page=requirements')
        && str_contains($editForm,'name="library_id" value="'.$library['id'].'"')
        && str_contains($editForm,'name="action" value="edit"')
        && substr_count($editForm,'<button name="original"')===90
        && str_contains($editForm,'name="original" value="SIZE-89"'),'one protected action for 90 requirements '.$route);
}
[$code,$editor]=invoke($largeHost,'requirements','POST',$token+['action'=>'edit','site'=>$site,
    'library_id'=>$library['id'],'original'=>'SIZE-89','scope'=>'Synthetic sizing']);
check($code===200 && str_contains($editor,'Edit SIZE-89') && str_contains($editor,'name="original" value="SIZE-89"')
    && $largeHost->writes===1,'selected edit ID opens without writing');
$hostIndex=new LarissaExternalModule();
$historyIndex=new Archive($hostIndex,$site,Archive::LIBRARY);
$revision=Library::initial($site);
for ($i=0;$i<52;++$i) {
    $revision=Library::plan($revision,['scope'=>'Test revision '.$i]);
    $historyIndex->append($revision,$revision['parent']);
    if (!$i) $oldest=$revision;
}
check(count($historyIndex->recent())===50 && $historyIndex->load($oldest['id'])===$oldest,'older library lookup');
$hostIndex->logs[]=$hostIndex->logs[51];
try {
    $historyIndex->recent();
    check(false,'forked history not rejected');
} catch (RuntimeException $failure) {
    check($failure->getMessage()==='Unexpected revision sequence.','forked history rejected');
}
