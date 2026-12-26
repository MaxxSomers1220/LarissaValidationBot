<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;
use RigbysCloud\LarissaExternalModule\{Evidence, Facts};
require_once __DIR__.'/Store.php';
require_once __DIR__.'/Report.php';

function dashboard(array $env,bool $mock,Repository $repo,string $csrf='',string $actionUrl='',string $home=''): void
{
    header('Cache-Control: private, no-store');
    $token=$mock ? ($_SESSION['larissaNonce']??=bin2hex(random_bytes(32))) : $csrf;
    $post=$_SERVER['REQUEST_METHOD']==='POST'?$_POST:[];
    if ($mock && $_SERVER['REQUEST_METHOD']==='POST' && (!is_string($post['nonce']??null)||!hash_equals($token,$post['nonce']))) {
        http_response_code(403); return;
    }
    foreach (['action','base','history','profile','filter','lookup'] as $field) {
        if (isset($post[$field]) && !is_string($post[$field])) {http_response_code(400); return;}
    }

    $site=$env['site']??'Unspecified';
    $message='';
    $reference=(string)($post['base']??'');
    $selected=(string)($post['history']??'');
    $profile=(string)($post['profile']??'quick');
    $action=$post['action']??'';
    $formats=['json'=>'application/json','csv'=>'text/csv','html'=>'text/html'];
    $write=$action==='self'||$action==='start'||isset(library()[$action]);
    if ($action==='lookup') { $selected=trim($post['lookup']??''); $reference=''; }
    if ($write) $selected='';
    if ($action==='self') $reference='';
    if ($action==='start' && !isset(PROFILES[$profile])) { http_response_code(400); return; }
    if (($selected!=='' && !validProfileId($selected)) || ($reference!=='' && !validProfileId($reference)) ||
        (($action==='lookup'||isset($formats[$action])) && $selected==='')) {
        http_response_code(400);
        echo 'Enter the 24 lowercase hexadecimal characters of a profile run ID.';
        return;
    }
    try {
        $state=$repo->transaction(function($state) use ($env,$mock,$action,$profile,$reference,$write,&$message) {
            foreach ($state['runs']??[] as $saved) {
                if ($saved['environment']!==($mock?'Mock':'REDCap')) throw new \RuntimeException();
            }
            if ($write && empty($state['damaged'])) {
                try {
                    $state=record($state,$env,$action==='start'?$profile:$action,$mock,$reference,$mock?50:25);
                } catch (\OverflowException) { $message='Wait ten seconds between runs.'; }
                catch (\InvalidArgumentException) { $message='Choose a retained, compatible baseline. Post-upgrade requires a complete baseline.'; }
            }
            return $state;
        },$write?$reference:$selected);
    } catch (\Throwable) {
        http_response_code(503);
        echo 'Evidence unavailable. Check module log access and evidence integrity before retrying.';
        return;
    }
    $paused=!empty($state['damaged']);
    $history=$state['runs']??[];
    $run=$selected!=='' ? ($history[$selected]??null) : reset($history);
    if ($selected!=='' && !$run) {
        $message='Run unavailable. Verify the ID and check local log retention.';
        if (isset($formats[$action])) {
            http_response_code(404);
            echo $message;
            return;
        }
    }
    if ($run && $action==='lookup') {
        $reference=compatible($run,$mock,false,$site)?$selected:'';
        $message=$reference!==''?'Run found and selected for comparison.':'Run found. View or export this evidence. It cannot be a comparison baseline.';
    }
    if ($run && isset($formats[$action])) {
        header('Content-Type: '.$formats[$action].'; charset=utf-8');
        header('Content-Disposition: attachment; filename="larissa-'.$run['run_id'].'.'.$action.'"');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        echo report($run,$action);
        exit;
    }
    $results=array_column($run['results']??[],null,'id');
    $counts=array_count_values(array_map(fn($r)=>displayStatus($r),$results));
    $changes=array_count_values(array_column($results,'comparison'));
    $label=fn($r)=>escape($r['executed'].' · '.$r['profile'].' · '.$r['scenario'].' · '.($r['site']??'Unlabelled'));
    ?>
<style>
#lar{max-width:1080px;margin:32px auto;font:15px/1.55 system-ui;color:#19334a;background:#f2f6f9;padding:3%;border-radius:16px}
#lar header,#lar article,#lar nav{display:flex;gap:14px;align-items:center;flex-wrap:wrap}
#lar header{background:#12334d;color:white;padding:28px;border-radius:12px}
#lar strong{font-size:clamp(22px,3vw,30px);display:block;color:inherit}
#lar small{letter-spacing:1.5px;font-weight:bold}
#lar button,#lar select{background:white;border:1px solid #bcceda;padding:8px 14px;border-radius:7px;color:#174765;cursor:pointer;font:inherit}
#lar button:hover,#lar header button{background:#08786f;color:white}
#lar article,#lar nav{padding:16px;background:white;border-bottom:1px solid #dde6ed}
#lar nav{margin:18px 0;border-radius:10px}
#lar details,#lar header div{flex:1;min-width:190px}#lar header div:first-child{flex:3 1 400px}
#lar summary{cursor:pointer;font-weight:600}
#lar span{background:#edf2f6;padding:4px 10px;border-radius:15px;font-size:13px}
#lar [data-s=Pass]{background:#cff4e7;color:#086351}
#lar [data-s=Warning]{background:#fff0ca;color:#855200}
#lar [data-s=Fail],#lar [data-s=Error]{background:#ffe2dc;color:#942919}
#lar h2{font:600 21px system-ui;margin:24px 0 14px}
</style>
<style>
#lar nav{gap:10px}#lar select{max-width:100%}#lar [data-s=Regression]{background:#fee1dc;color:#912b27}
#lar .metric{flex:1;border-left:3px solid #149184;padding-left:12px}
#lar summary{line-height:1.9}#lar label{max-width:100%}#lar input{max-width:100%;box-sizing:border-box;padding:8px;border:1px solid #bcceda;border-radius:6px}#lar{overflow-wrap:anywhere}
#lar article>span:first-of-type:not([data-s]){max-width:min(100%,32em);border-radius:6px}
#lar button[value=start]{background:#08786f;color:white}
</style>
<form id="lar" method="post" action="<?=escape($actionUrl)?>">
<?php if (!$mock): ?><a href="<?=escape($home)?>">← Review dashboard and earlier evidence</a><?php endif ?>
<input type="hidden" name="<?=$mock?'nonce':'redcap_csrf_token'?>" value="<?=escape($token)?>">
<header><div><small>RIGBY’S CLOUD &nbsp; / &nbsp; <?=$mock?'SIMULATION':'SYSTEM ADMINISTRATION'?></small>
<strong><?=escape(Evidence::DISPLAY_NAME)?></strong><?=escape($site)?> · REDCap <?=escape($env['redcap']??'Unknown')?> · PHP <?=escape($env['php'])?> · Library <?=VERSION?></div>
<div><?=$mock?'Simulation · 50 runs':'Module log · latest 25 profiles'?> <br>Read-only verification</div></header>
<details><summary>About this module</summary><p>Meet <b>LARISSA</b>, your slightly obsessive REDCap companion, dedicated to <b>L</b>ifecycle <b>A</b>ssurance for <b>R</b>EDCap <b>I</b>ntegrity, <b>S</b>ecurity and <b>S</b>ystem <b>A</b>ssessment. She checks the things you meant to check, questions the things you assumed were working, and provides evidence for those awkward moments when someone asks, “Did we actually test that?” Because while “it worked last time” is a comforting sentiment, it’s a terrible validation strategy. Or, as we like to say around Rigby’s Cloud… <b>L</b>et’s <b>A</b>ctually <b>R</b>eview <b>I</b>t before <b>S</b>omething <b>S</b>erious <b>A</b>rises. 😉</p></details>
<p role="status"><?=escape($message)?></p>
<?php if ($paused): ?>
<p role="alert"><b>Profile runs are paused.</b> Some evidence failed verification and was excluded. View or export intact runs below. Preserve the module log and ask your administrator to investigate before resuming.</p>
<?php endif ?>
<nav>
<label>Retained profile run ID<br><input name="lookup" size="26" maxlength="24" autocomplete="off" placeholder="24 hexadecimal characters"></label>
<button name="action" value="lookup">Find run</button>
<small>Use an ID from an earlier report. Matching baselines are selected for comparison. The host must still retain the log entry.</small>
</nav>
<details><summary>Installation details</summary>
<p>Module <?=VERSION?> · PHP <?=escape(PHP_VERSION)?> · Protected form · <?=$mock?'Simulation':'Administrator check passed'?></p>
<p>Release target · <?=escape($env['target']??'Not set')?>. Required PHP extensions · <?=escape(implode(', ',$env['required']??[])?:'None')?>.</p>
<p>API policy · <?=escape($env['services']['api']??'Observe only')?>. Survey policy · <?=escape($env['services']['survey']??'Observe only')?>.</p>
<p>Framework target 17. Confirm the installed version in Control Center. Database access is checked only when selected.</p>
</details>
<nav><button name="action" value="self" <?=$paused?'disabled':''?>>Verify module</button>10 local checks · independent of the selected baseline</nav>
<h2>Run verification</h2>
<p><b>Logic and functional tests</b> · 18 cases across six synthetic branching rules, three REDCap framework checks and three Larissa evidence checks. Operational qualification, full verification and both upgrade profiles include these tests.</p>
<p>Post-upgrade requires a full baseline with matching library and site labels. Earlier evidence with different labels or library definitions remains available for export.</p>
<nav>
<?php if ($mock): ?><label>Scenario<br><select name="scenario"><?php foreach (SCENARIOS as $s): ?><option <?=$s===$env['scenario']?'selected':''?>><?=$s?></option><?php endforeach ?></select></label><?php endif ?>
<label>Profile<br><select name="profile"><?php foreach (PROFILES as $key=>$title): ?><option value="<?=$key?>" <?=$profile===$key?'selected':''?>><?=$title?> · <?=count(scope($key))?></option><?php endforeach ?></select></label>
<label>Compare with<br><select name="base"><option value="">No baseline</option>
<?php foreach ($history as $key=>$item): if (!compatible($item,$mock,false,$site)) continue; ?><option value="<?=$key?>" <?=$reference===$key?'selected':''?>><?=$label($item)?></option><?php endforeach ?></select></label>
<button name="action" value="start" <?=$paused?'disabled':''?>>Run profile</button></nav>
<?php if ($history): ?>
<h2>Evidence archive</h2>
<nav><select name="history" aria-label="Saved runs"><?php foreach ($history as $key=>$item): ?>
<option value="<?=$key?>" <?=$item===$run?'selected':''?>><?=$label($item)?></option>
<?php endforeach ?></select><button name="action" value="view">View</button>
<?php foreach ($formats as $type=>$_): ?><button name="action" value="<?=$type?>"><?=$type==='html'?'Printable HTML':strtoupper($type)?></button><?php endforeach ?></nav>
<?php endif ?>
<?php if ($run): ?>
<h2><?=$label($run)?></h2>
<?php if (isset($run['document_id'])): ?>
<p><?=escape($run['document_id'])?> · Revision <?=escape($run['document_revision'])?> · <?=escape($run['document_status'])?></p>
<?php endif ?>
<p>Release target · <?=escape($run['target']??'Not recorded')?> · Required extensions · <?=escape($run['required_extensions']??'Not recorded')?></p>
Library <?=escape($run['library'])?> · REDCap <?=escape($run['redcap'])?> · Run <?=escape($run['run_id'])?> · Baseline <?=escape($run['baseline'])?>
<nav><?php foreach (['In scope'=>count($results),'Passed'=>$counts['Pass']??0,'Observed'=>$counts['Observed']??0,'Review'=>array_sum(array_intersect_key($counts,array_flip(['Warning','Fail','Error']))),'Unverified'=>$counts['Not Verified']??0,'Regressions'=>$changes['Regression']??0] as $title=>$n): ?>
<div class="metric"><strong><?=$n?></strong><?=$title?></div><?php endforeach ?></nav>
<p><?=escape($run['notice'])?> Observed means no local requirement was set. Baseline checks outside scope · <?=escape($run['outside_scope'])?></p>
<?php endif ?>
<?php if ($run && $run['profile']==='Self-verification'): ?>
<h2>Self-verification evidence</h2>
<?php foreach ($results as $r): ?>
<article><details><summary><?=escape(($r['scoped_id']??$r['id']).' · '.$r['name'])?></summary>
<?php foreach ($r as $field=>$value): ?><div><b><?=escape($field)?></b> <?=escape($value)?></div><?php endforeach ?>
</details><span data-s="<?=escape($r['status'])?>"><?=escape($r['status'])?></span></article>
<?php endforeach ?>
</form><?php return; endif ?>
<?php if ($run && !compatible($run,$mock,false,$site)): ?>
<p>Historical snapshot. Download the report above for its original check definitions.</p>
</form><?php return; endif ?>
<h2>Verification library</h2>
<label>Show <select name="filter"><option>Everything</option><?php foreach (array_unique(array_merge(array_keys($counts),array_keys($changes),array_column(library(),2))) as $v): ?><option <?=($post['filter']??'')===$v && $action==='filter'?'selected':''?>><?=escape($v)?></option><?php endforeach ?></select></label>
<button name="action" value="filter">Filter</button>
<?php foreach (library($env) as $key=>[$input,$name,$category,$objective,$method,$expected,$limit,$evaluate]):
$row=$results[$key]??null;
$status=$row ? displayStatus($row) : ($evaluate?'Ready':'Unsupported');
$diff=$row['comparison']??'';
if ($action==='filter'&&!in_array($post['filter']??'',['Everything',$category,$status,$diff],true)) continue; ?>
<article><details><summary><?=escape($name)?></summary>
<?=escape("profile/$key · $category")?>
<?php $details=$row??(compact('objective','method','expected','limit')
    + Evidence::classification('profile/'.$key,Evidence::assessment('profile/'.$key,$env['target']??Facts::NO_TARGET,$expected,$evaluate===null)));
foreach ($details as $field=>$value): if (in_array($field,['display_status','status'],true)) continue; ?>
<div><b><?=escape(ucfirst(str_replace('_',' ',$field)))?></b> &nbsp; <?=escape($value)?></div>
<?php endforeach ?></details>
<?php if ($diff && $diff!=='No baseline'): ?><span data-s="<?=escape($diff)?>"><?=escape($diff)?></span><?php endif ?>
<?php if ($row): ?><span><?=escape($row['actual'])?></span><?php endif ?>
<span data-s="<?=escape($status)?>"><?=escape($status)?></span>
<button name="action" value="<?=$key?>" <?=($evaluate && !$paused)?'':'disabled'?>>Run</button></article>
<?php endforeach ?>
</form>
<?php
}
