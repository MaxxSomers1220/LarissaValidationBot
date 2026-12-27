<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

final class Dashboard
{
    private const DISPLAY_ORDER = [...Checks::STATUSES, 'Observed'];

    private static function chip(string $status, int $count = 0): string
    {
        $display = !$count ? $status : $count . ' ' . match ($status) {
            'Pass'=>'passed', 'Fail'=>'failed', 'Warning'=>$count === 1 ? 'warning' : 'warnings',
            'Error'=>$count === 1 ? 'error' : 'errors', default=>strtolower($status)
        };
        $tone = match ($status) {
            'Pass'=>'pass', 'Warning'=>'warn', 'Fail','Error'=>'fail', default=>'neutral'
        };
        return '<span class="lr-tag lr-' . $tone . '">' . Report::h($display) . '</span>';
    }

    private static function counter(array $run): string
    {
        $counts = [];
        foreach ($run['results'] as $id=>$result) {
            $status = Evidence::displayStatus($result['status'], Evidence::reviewAssessment($run, $id));
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }
        $text = '';
        foreach (self::DISPLAY_ORDER as $s) { if (isset($counts[$s])) { $text .= self::chip($s, $counts[$s]); } }
        return $text;
    }

    private static function runLabel(array $run): string
    {
        $count = count($run['results']);
        return $count === 1 ? $run['definitions'][array_key_first($run['results'])][1] : $count . ' checks';
    }

    private static function button(string $id, string $name, bool $offline, string $caption = 'Run'): string
    {
        return '<button class="lr-btn" type="submit" form="larissa-run-form" name="larissa_check" value="'
            . Report::h($id) . '" aria-label="' . Report::h($caption . ' ' . $name) . '"'
            . ($offline ? ' disabled' : '') . '>' . Report::h($caption) . '</button>';
    }

    private static function overview(array $ctx, array $state): string
    {
        $h = [Report::class,'h'];
        $style = $state['offline'] ? 'lr-stop' : (!$state['tasks'] ? 'lr-good' :
            ($state['title'] === 'First run' ? '' : 'lr-review'));
        $out = '<section class="lr-summary ' . $style . '" aria-label="Current environment">'
            . '<div class="lr-line"><h3>' . $h($state['title']) . '</h3><span class="lr-meta">Site · '
            . $h($ctx['site']) . ' · ' . ($ctx['target']===Facts::NO_TARGET ? 'Detection only · No release target' : 'Target '.$h($ctx['target'])) . ' · ' . ($ctx['days'] ? 'Review every ' . $ctx['days'] . ' days' : 'Review on version change')
            . '</span></div>';
        if ($state['offline']) {
            $out .= '<p role="alert">Review history is incomplete or unavailable. Runs are paused. Preserve the module log and investigate before retrying.</p>';
        }
        if ($state['reasons']) { $out .= '<p>' . $h(implode(' · ', $state['reasons'])) . '</p>'; }
        if ($state['full']) {
            $out .= '<p>Last full run · ' . $h(Report::stamp($state['full']['started'])) . '</p>';
        } elseif ($state['title'] === 'First run') {
            $out .= '<p>Start with REDCap release. Set a target in the module settings only if your site has one.</p>';
        }
        if ($state['tasks']) {
            $out .= '<details class="lr-tasks"' . (count($state['tasks']) < 4 ? ' open' : '') . '><summary>Outstanding tasks ('
                . count($state['tasks']) . ')</summary>';
            foreach ($state['tasks'] as $task) {
                $id = $task['check'];
                $out .= '<div class="lr-task"><span>' . $h($task['text']) . '</span>';
                if ($id && $id !== 'all') {
                    $out .= self::button($id, Checks::DEFINITIONS[$id][1], $state['offline'], 'Recheck');
                }
                $out .= '</div>';
            }
            $out .= '</details>';
        }
        return $out . '</section>';
    }

    private static function snapshot(array $run, array $ctx, array $state, array $urls, string $hidden): string
    {
        $h = [Report::class,'h'];
        $older = $run['id'] !== $state['previous'];
        $doc = Report::metadata($run);
        $diff = Review::differences($run, $ctx, $state['now']);
        $title = $diff ? 'Historical evidence' : ($older ? 'Earlier run' : 'Latest run');
        $out = '<section class="lr-snapshot"><div class="lr-line"><h3>' . $title . ' · ' . $h(self::runLabel($run))
            . '</h3><div class="lr-tags">' . self::counter($run) . '</div></div>'
            . '<p class="lr-meta">' . $h(Report::stamp($run['started'])) . ' · REDCap ' . $h($run['redcap'])
            . ' · PHP ' . $h($run['php']) . ' · Module ' . $h($run['module']) . ' · Library ' . $h($run['library']) . '</p>'
            . '<p class="lr-meta">' . ($run['log_id'] ? 'Module log #' . $run['log_id']
                . ($run['actor'] !== '' ? ' · Run by ' . $h($run['actor']) : ' · Operator unavailable') : 'Legacy run · No operator recorded')
            . ' · Site ' . $h($run['site']) . ' · Run ID ' . $h($run['id']) . '</p>'
            . '<p class="lr-meta">' . $h($doc['document_id']) . ' · Revision ' . $doc['document_revision']
            . ' · ' . $h($doc['document_status']) . '</p>';
        if ($diff) { $out .= '<p class="lr-diff">These results belong to an earlier or unconfirmed environment. ' . $h(implode(' · ', $diff)) . '</p>'; }
        if ($older || $diff) { $out .= '<p class="lr-meta">Run buttons use the current server. Exports preserve the selected evidence.</p>'; }
        if ($run['changed']) { $out .= '<p class="lr-meta">Changed since previous checks · ' . $h(implode(', ', $run['changed'])) . '</p>'; }
        return $out . '<div class="lr-line lr-actions"><form class="lr-exports" action="' . $h($urls['export']) . '" method="post">'
            . $hidden . '<input type="hidden" name="larissa_run" value="' . $h($run['id']) . '">'
            . '<button type="submit" class="lr-btn" name="larissa_format" value="csv">CSV</button>'
            . '<button type="submit" class="lr-btn" name="larissa_format" value="json">JSON</button>'
            . '<button type="submit" class="lr-btn" name="larissa_format" value="html" formtarget="_blank">Print view</button>'
            . '</form>' . ($older ? '<a href="' . $h($urls['dashboard']) . '">Back to latest run</a>' : '') . '</div></section>';
    }

    private static function rows(?array $run, array $ctx, array $state): string
    {
        $h = [Report::class, 'h'];
        $defs = Checks::DEFINITIONS;
        $defs['ENV-01'][4] = Facts::versionExpectation($ctx['target']);
        if ($run) { $defs = $run['definitions'] + $defs; }
        $out = '<div class="lr-table"><div class="lr-row lr-labels" aria-hidden="true">'
            . '<span>Check</span><span>Observed in this run</span><span>Result</span><span></span></div>';
        foreach ($defs as $id=>$def) {
            [$category, $name, $objective, $method, $expected, $limit] = $def;
            $r = $run['results'][$id] ?? null;
            $scoped = 'review/'.$id;
            $assessment = Evidence::assessment($scoped, $r ? $run['target'] : $ctx['target'], $expected);
            $class = Evidence::classification($scoped, $assessment);
            $status = $r ? Evidence::displayStatus($r['status'], $assessment) : 'Not run';
            $out .= '<div class="lr-row"><details><summary>' . $h($name) . '</summary><div class="lr-detail">'
                . '<p class="lr-meta">' . $h($scoped . ' · ' . $category) . '</p><p>' . $h($objective) . '</p>'
                . '<p>' . $h($class['verification_method']) . ' · Mapping key ' . $h($class['requirement_key']) . '</p>'
                . '<p><b>Method</b> ' . $h($method) . '</p><p><b>Expected</b> ' . $h($expected) . '</p>'
                . ($r ? '<p><b>Observed</b> ' . $h($r['actual']) . '</p><p class="lr-meta">' . $h(Report::stamp($r['at'])) . ' · ' . $r['us'] . ' µs</p>' : '')
                . '<p><b>Limit</b> ' . $h($limit) . '</p></div></details>'
                . '<span class="lr-value">' . $h($r['actual'] ?? '—') . '</span>'
                . '<div>' . self::chip($status) . '</div>'
                . (isset(Checks::DEFINITIONS[$id]) ? self::button($id, Checks::DEFINITIONS[$id][1], $state['offline']) : '<span>Retired</span>') . '</div>';
        }
        return $out . '</div>';
    }

    private static function history(string $base, array $runs, array $ctx, array $state, ?array $selected): string
    {
        if (!$runs && !$state['older'] && !$state['more']) { return ''; }
        $h = [Report::class, 'h'];
        $out = '<details class="lr-more" id="lr-history"' . ($state['show_history'] ? ' open' : '') . '><summary>Run history ('
            . count($runs) . ' on this page)</summary>';
        foreach ($runs as $run) {
            $url = Controller::selectedUrl($base, $run['id']);
            $diff = Review::differences($run, $ctx, $state['now']);
            $out .= '<div class="lr-line lr-history"><div><a' . (($selected['id'] ?? '') === $run['id'] ? ' aria-current="page"' : '')
                . ' href="' . $h($url) . '#lr-individual">' . $h(Report::stamp($run['started']) . ' · ' . self::runLabel($run)) . '</a>'
                . '<p class="lr-meta">' . $h($run['site']) . ' · REDCap ' . $h($run['redcap']) . ' · Module ' . $h($run['module'])
                . ($diff ? ' · Historical evidence' : '') . '</p></div><div class="lr-tags">' . self::counter($run) . '</div></div>';
        }
        $out .= '<div class="lr-line">';
        if ($state['older']) { $out .= '<a href="' . $h($base) . (str_contains($base,'?')?'&amp;':'?') . 'lr_recent=1#lr-history">Recent history</a>'; }
        if ($state['more']) {
            $url = $base . (str_contains($base,'?') ? '&' : '?') . 'lr_before=' . $state['more'] . '#lr-history';
            $out .= '<a href="' . $h($url) . '">Older runs</a>';
        }
        return $out . '</div></details>';
    }

    private static function icon(string $path): string
    {
        return '<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="22" height="22"'
            . ' fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round">'
            . '<path d="' . $path . '"/></svg>';
    }

    private static function header(array $ctx): string
    {
        $out='<header><div class="lr-line lr-brand"><span><b>LARISSA</b> &nbsp; Rigby’s Cloud</span>'
            .'<span>Control Center</span></div><h2 id="lr-heading">'.Report::h(Evidence::DISPLAY_NAME).'</h2>'
            .'<dl class="lr-facts" aria-label="System overview">';
        $site=$ctx['site']===Facts::UNLABELLED?'Setup needed':$ctx['site'];
        foreach (['Environment'=>$site,'REDCap'=>$ctx['redcap'],'PHP'=>$ctx['php'],'Larissa'=>$ctx['module']] as $label=>$value) {
            $out.='<div><dt>'.$label.'</dt><dd>'.Report::h($value).'</dd></div>';
        }
        return $out.'</dl></header>';
    }

    private static function setup(array $setup,string $action,string $fields): string
    {
        $h=[Report::class,'h'];
        $out='<section class="lr-card lr-intro"><div class="lr-eyebrow">First run</div>'
            .'<h3>Set up system verification</h3><p>'.($setup['stage']===''
                ?'Choose the environment where this installation runs.':'Confirm the alias for this installation.')
                .' Larissa will save these labels and run the read-only checks.</p>'
            .'<form id="lr-system-form" method="post" action="'.$h($action).'">'.$fields
            .'<div class="lr-fields"><label>Environment';
        if ($setup['stage']!=='') {
            $out.='<input name="larissa_stage" value="'.$h($setup['stage']).'" readonly>';
        } else {
            $out.='<select name="larissa_stage" required><option value="" disabled selected>Choose environment</option>';
            foreach (Facts::STAGES as $stage) $out.='<option value="'.$stage.'">'.$stage.'</option>';
            $out.='</select>';
        }
        return $out.'</label><label>Instance alias<input name="larissa_alias" value="'.$h($setup['alias']).'"'
            .' maxlength="24" pattern="[A-Za-z][A-Za-z0-9_\-]{0,23}" autocomplete="off" spellcheck="false"'
            .' title="Start with a letter. Use up to 24 letters, numbers, underscores or hyphens."'
            .' aria-describedby="lr-alias-tip" required'.($setup['fixed_alias']?' readonly':'').'></label></div>'
            .'<p class="lr-meta" id="lr-alias-tip">'.($setup['fixed_alias']?'Your existing alias is preserved.'
                :'Use the suggested alias or enter a unique, non-sensitive code.').' Give each cloned installation its own labels.</p>'
            .'<button type="submit" class="lr-tool lr-verify" name="larissa_check" value="setup">'
            .self::icon(self::SHIELD).'Save and verify system</button></form></section>';
    }

    private const SHIELD='M12 2 3 6v6q0 6 9 10 9-4 9-10V6z M8 12l3 3 5-6';

    private static function actions(array $urls,array $ctx,array $system,string $token,string $fields): string
    {
        if ($system['setup']) return self::setup($system['setup'],$urls['run'],$fields);
        $out='';
        if ($system['reason']!=='') $out.='<p class="lr-notice" role="alert">'.Report::h($system['reason']).'</p>';
        $verify='';
        if ($system['ready']) {
            $verify='<form id="lr-system-form" method="post" action="'.Report::h($urls['run']).'">'.$fields
                .'<input type="hidden" name="larissa_system" value="'.Report::h($system['stamp']).'">'
                .'<button type="submit" class="lr-tool lr-verify" name="larissa_check" value="system">'
                .self::icon(self::SHIELD).'Verify System</button></form>';
        }
        if (!$system['current']) {
            if (!$verify) return $out;
            return $out.'<section class="lr-card lr-intro"><h3>Ready for system verification</h3>'
                .'<p>One run saves the evidence for your validation packet and change control report. '
                .($system['candidate']?'A compatible baseline is available.':'This run will establish a baseline for future comparisons.')
                .'</p>'.$verify.'</section>';
        }
        return $out.self::reportForm($urls,$ctx,$token,'lr-reports')
            .'<input type="hidden" name="system_id" value="'.Report::h($system['current']['id']).'"></form>'
            .'<div class="lr-tools" role="group" aria-label="System verification and reports">'.$verify
            .'<button class="lr-tool" type="submit" name="code" value="ALL" form="lr-reports">'
            .self::icon('M6 3h8l5 5v13H6z M14 3v5h5 M9 12h7 M9 16h7').'Validation Packet</button>'
            .'<button class="lr-tool" type="submit" name="code" value="CHG" form="lr-reports">'
            .self::icon('M3 7h17l-4-4 M21 17H4l4 4 M8 11l-5-4 M16 13l5 4').'Change Control</button>'
            .'<a class="lr-tool" href="#lr-evidence-history">'
            .self::icon('M3 11a9 9 0 1 1 2 7 M3 5v6h6 M12 7v5l3 2').'History</a></div>';
    }

    private static function reportForm(array $urls, array $ctx, string $token, string $id, bool $print = true): string
    {
        return '<form hidden id="' . $id . '" method="post" action="' . Report::h($urls['reports']) . '"'
            . ($print ? ' target="_blank" rel="noopener"' : '') . '>' . $token
            . '<input type="hidden" name="action" value="automatic">'
            . '<input type="hidden" name="site" value="' . Report::h($ctx['site']) . '">';
    }

    /** This view is always derived from the saved packet. Never mix in later individual checks. */
    private static function latest(array $system,array $ctx): string
    {
        $run=$system['current'];
        if (!$run) return '';
        $h=[Report::class,'h'];
        $out=$system['saved']?'<p role="status" class="lr-confirm">System verification saved. Both reports are ready for review.</p>':'';
        $out.='<section class="lr-card"><div class="lr-line"><h3>Latest verification</h3>'
            .'<span class="lr-meta">'.$h(Report::stamp($run['at'])).'</span></div>';
        if ($run['redcap']!==$ctx['redcap'] || $run['module']!==$ctx['module']) {
            $out.='<p class="lr-notice">These reports use REDCap '.$h($run['redcap']).' and Larissa '.$h($run['module'])
                .'. Verify System to capture the current versions.</p>';
        }
        $out.='<p class="lr-meta">'.$run['total'].' results across the full profile, dashboard and module checks. Some checks share a reading.</p>'
            .'<div class="lr-metrics">';
        foreach (['Pass'=>['Passed','pass'],'Observed'=>['Observed','info'],'Warning'=>['Warnings','warn'],
            'Fail'=>['Failed','fail'],'Error'=>['Errors','fail'],'Not Verified'=>['Not verified','neutral'],
            'Not Applicable'=>['Not applicable','neutral']] as $status=>[$label,$tone]) {
            $count=$run['counts'][$status]??0;
            if ($status==='Not Applicable' && !$count) continue;
            $out.='<div class="lr-metric lr-'.($count?$tone:'zero').'"><strong>'.$count.'</strong>'.$label.'</div>';
        }
        $out.='</div><details class="lr-refs"><summary>Evidence references</summary>'
            .'<p>Packet <code>'.$h($run['id']).'</code> · Profile library '.$h($run['library']).'</p>'
            .'<p>Full profile <code>'.$h($run['profile_id']).'</code></p>';
        if ($run['baseline']) $out.='<p>Comparison baseline <code>'.$h($run['baseline']).'</code></p>';
        if ($system['candidate']) $out.='<p>Next baseline <code>'.$h($system['candidate']).'</code></p>';
        return $out.'</details>'.self::comparison($system['comparison']).'</section>';
    }

    private static function comparison(array $comparison): string
    {
        $h=[Report::class,'h'];
        $out='<section class="lr-comparison"><h3>Changes since baseline</h3>';
        if (!$comparison['available']) {
            return $out.'<p class="lr-meta">'.$h($comparison['rule']).' No comparison is available for this capture.</p></section>';
        }
        $out.='<p class="lr-meta">Full profile compared with REDCap '.$h($comparison['previous']).' · '
            .$h(Report::stamp($comparison['at'])).'</p>';
        $labels=['regression'=>'Potential regression','unavailable'=>'Evidence unavailable','policy'=>'Expectation changed',
            'scope'=>'Scope or method changed','changed'=>'Reading changed','improved'=>'Improved'];
        $items=$comparison['items'];
        $counts=$comparison['counts'];
        if (!$items) $out.='<p>No changes in comparable checks.</p>';
        foreach ($items as $index=>$item) {
            if ($index===3) $out.='<details><summary>More changes ('.(count($items)-3).')</summary>';
            $tone=match($item['group']) {
                'regression'=>'fail','unavailable','policy'=>'warn','improved'=>'pass',default=>'neutral'
            };
            $out.='<details class="lr-change"><summary><span class="lr-tag lr-'.$tone.'">'
                .$h($labels[$item['group']]??'Changed').'</span> '.$h($item['name']).'</summary>'
                .'<p><b>Baseline</b> '.$h($item['before']).'</p><p><b>Current</b> '.$h($item['after']).'</p>'
                .'<code>'.$h($item['id']).'</code></details>';
        }
        if (count($items)>3) $out.='</details>';
        return $out.'<p class="lr-meta">Changed results <b>'.count($items).'</b> · Persistent findings <b>'
            .$counts['persistent'].'</b> · Unchanged <b>'.$counts['unchanged'].'</b></p></section>';
    }

    private static function archive(array $urls,array $ctx,array $system,string $token): string
    {
        if (!$system['history']) return '';
        $out='<section id="lr-evidence-history" tabindex="-1" aria-labelledby="lr-archive-heading">'
            .'<div class="lr-line"><h3 id="lr-archive-heading">Recent activity</h3><span class="lr-meta">System verifications</span></div>';
        $actions=['ALL'=>'Packet','CHG'=>'Change control','json'=>'JSON','csv'=>'CSV'];
        foreach ($actions as $key=>$label) {
            $print=$key==='ALL' || $key==='CHG';
            $out.=self::reportForm($urls,$ctx,$token,'lr-open-'.$key,$print)
                .'<input type="hidden" name="code" value="'.($print?$key:'ALL').'">'
                .($print?'':'<input type="hidden" name="format" value="'.$key.'">').'</form>';
        }
        foreach ($system['history'] as $index=>$item) {
            if ($index===5) $out.='<details><summary>Earlier system packets ('.(count($system['history'])-5).')</summary>';
            $id=Report::h($item['id']);
            $time=Report::h(Report::stamp($item['at']));
            $out.='<div class="lr-line lr-history"><div><strong>'.$time.'</strong>'
                .'<p class="lr-meta">REDCap '.Report::h($item['redcap']).' · '.($item['baseline']?'With baseline':'No baseline')
                .'</p></div><div class="lr-exports">';
            foreach ($actions as $key=>$label) {
                $out.='<button class="lr-btn" type="submit" name="system_id" form="lr-open-'.$key
                    .'" value="'.$id.'" aria-label="'.$label.' for '.$time.'">'.$label.'</button>';
            }
            $out.='</div></div>';
        }
        if (count($system['history'])>5) $out.='</details>';
        return $out.'</section>';
    }

    public static function render(array $urls, string $token, string $name, array $ctx, array $runs, ?array $selected, array $state): string
    {
        $h = [Report::class,'h'];
        $system = $state['system'];
        $hidden = '<input type="hidden" name="redcap_csrf_token" value="' . $h($token) . '">';
        $runFields = $hidden . '<input type="hidden" name="larissa_previous" value="' . $h($state['previous']) . '">'
            . '<input type="hidden" name="larissa_context" value="' . $h(Review::signature($ctx)) . '">';
        $out = '<link rel="stylesheet" href="' . $h($urls['css']) . '">'
            . '<section class="larissa-panel" id="lr-panel" aria-labelledby="lr-heading" data-bridge="' . $h($name)
            . '" data-home="' . $h($urls['dashboard']) . '">'
            . self::header($ctx)
            . self::actions($urls, $ctx, $system, $hidden, $runFields)
            . '<div id="lr-feedback" role="status" tabindex="-1" hidden></div>'
            . self::latest($system, $ctx)
            . self::archive($urls, $ctx, $system, $hidden)
            . '<details class="lr-advanced" id="lr-advanced"' . ($state['inspect']?' open':'') . '><summary>Advanced tools</summary>'
            . '<nav aria-label="Verification tools"><a href="' . $h($urls['profiles']) . '">Verification profiles and baselines</a>'
            . '<a href="' . $h($urls['requirements']) . '">Validation Requirements</a>'
            . '<a href="' . $h($urls['reports']) . '">Validation Reports</a></nav>'
            . '<div class="lr-help"><details><summary>Quick guide</summary><div class="lr-guide">'
            . '<div><strong>1. Verify System</strong><p>Run the read-only checks once for this installation. Wait ten seconds between full verifications.</p></div>'
            . '<div><strong>2. Generate reports</strong><p>Open the latest packet or change report and print on US Letter or save as PDF.</p></div>'
            . '<div><strong>3. Review evidence</strong><p>Use History for earlier packets. Opening reports never starts a new check.</p></div>'
            . '</div><p>Individual dashboard runs below have a five-second cooldown and leave system packets unchanged.</p></details></div>'
            . '<details id="lr-individual"' . ($state['inspect']?' open':'') . '><summary>Individual checks and dashboard history</summary><div class="lr-line lr-checks"><h3>Dashboard checks</h3>'
            . '<form method="post" action="' . $h($urls['run']) . '" id="larissa-run-form">' . $runFields
            . '<button type="submit" class="lr-btn lr-primary" name="larissa_check" value="all"'
            . ($state['offline'] ? ' disabled' : '') . '>Run all ' . count(Checks::DEFINITIONS) . ' checks</button></form></div>'
            . self::overview($ctx, $state);
        if ($selected) $out .= self::snapshot($selected, $ctx, $state, $urls, $hidden);
        $out .= self::rows($selected, $ctx, $state)
            . self::history($urls['dashboard'], $runs, $ctx, $state, $selected);
        return $out . '</details></details><p class="lr-footer">Read-only checks · Evidence saved in the REDCap module log · For institutional review</p></section>';
    }
}
