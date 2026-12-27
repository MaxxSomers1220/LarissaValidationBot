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
        $out = '<details class="lr-more" id="lr-history"' . ($state['older'] ? ' open' : '') . '><summary>Run history ('
            . count($runs) . ' on this page)</summary>';
        foreach ($runs as $run) {
            $url = Controller::selectedUrl($base, $run['id']);
            $diff = Review::differences($run, $ctx, $state['now']);
            $out .= '<div class="lr-line lr-history"><div><a' . (($selected['id'] ?? '') === $run['id'] ? ' aria-current="page"' : '')
                . ' href="' . $h($url) . '">' . $h(Report::stamp($run['started']) . ' · ' . self::runLabel($run)) . '</a>'
                . '<p class="lr-meta">' . $h($run['site']) . ' · REDCap ' . $h($run['redcap']) . ' · Module ' . $h($run['module'])
                . ($diff ? ' · Historical evidence' : '') . '</p></div><div class="lr-tags">' . self::counter($run) . '</div></div>';
        }
        $out .= '<div class="lr-line">';
        if ($state['older']) { $out .= '<a href="' . $h($base) . '#lr-history">Recent history</a>'; }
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

    /** Both report actions open the same frozen packet. Verify System collects new evidence. */
    private static function actions(array $urls, array $ctx, array $system, string $token, string $runFields): string
    {
        $h = [Report::class,'h'];
        $out = '<div class="lr-tools" role="group" aria-label="System verification and reports">';
        $verify = self::icon('M12 2 3 6v6q0 6 9 10 9-4 9-10V6z M8 12l3 3 5-6') . 'Verify System';
        if ($system['ready']) {
            $out .= '<form id="lr-system-form" method="post" action="' . $h($urls['run']) . '">'
                . $runFields . '<input type="hidden" name="larissa_system" value="' . $h($system['stamp']) . '">'
                . '<button type="submit" class="lr-tool lr-verify" name="larissa_check" value="system">' . $verify . '</button></form>';
        } else {
            $out .= '<button class="lr-tool lr-verify" type="button" disabled>' . $verify . '</button>';
        }
        if ($system['current']) {
            $out .= self::reportForm($urls, $ctx, $token, 'lr-reports')
                . '<input type="hidden" name="system_id" value="' . $h($system['current']['id']) . '"></form>';
        }
        $submit = $system['current'] ? ' type="submit" form="lr-reports"' : ' type="button" disabled';
        return $out . '<button class="lr-tool" name="code" value="ALL"' . $submit . '>'
            . self::icon('M6 3h8l5 5v13H6z M14 3v5h5 M9 12h7 M9 16h7') . 'Generate Validation Packet</button>'
            . '<button class="lr-tool" name="code" value="CHG"' . $submit . '>'
            . self::icon('M3 7h17l-4-4 M21 17H4l4 4 M8 11l-5-4 M16 13l5 4') . 'Generate Change Control Report</button>'
            . '<a class="lr-tool" href="#lr-evidence-history">'
            . self::icon('M3 11a9 9 0 1 1 2 7 M3 5v6h6 M12 7v5l3 2') . 'Evidence History</a></div>';
    }

    private static function reportForm(array $urls, array $ctx, string $token, string $id, bool $print = true): string
    {
        return '<form hidden id="' . $id . '" method="post" action="' . Report::h($urls['reports']) . '"'
            . ($print ? ' target="_blank" rel="noopener"' : '') . '>' . $token
            . '<input type="hidden" name="action" value="automatic">'
            . '<input type="hidden" name="site" value="' . Report::h($ctx['site']) . '">';
    }

    private static function latest(array $system, array $ctx): string
    {
        $h = [Report::class,'h'];
        $run = $system['current'];
        $out = '<section class="lr-latest" aria-label="Latest system verification">';
        if ($system['reason'] !== '') {
            $out .= '<p class="lr-notice" role="alert">' . $h($system['reason']) . '</p>';
        }
        if (!$run) {
            $out .= '<h3>No system packet available</h3><p>Verify System runs the full profile, dashboard checks and module checks. '
                . 'It saves the results together for both reports.</p>';
        } else {
            if ($system['saved']) $out .= '<p role="status" class="lr-confirm">System verification saved. Both reports are ready for review.</p>';
            $out .= '<div class="lr-line"><h3>Latest system verification</h3><span class="lr-meta">'
                . $h(Report::stamp($run['at'])) . ' · REDCap ' . $h($run['redcap']) . '</span></div>';
            if ($run['redcap'] !== $ctx['redcap']) {
                $out .= '<p class="lr-notice">The current REDCap release differs from this saved packet. '
                    . 'Verify System to collect evidence for the current release.</p>';
            }
            $out .= '<div class="lr-tags"><strong>' . (int)$run['total'] . ' check results</strong>';
            foreach (self::DISPLAY_ORDER as $status) {
                if (!empty($run['counts'][$status])) $out .= self::chip($status, (int)$run['counts'][$status]);
            }
            $out .= '</div><p class="lr-meta">Both reports open this saved packet in a new tab. '
                . 'Counts include shared observations across checks.</p>';
            if ($run['baseline'] === '') {
                $out .= '<p class="lr-notice">Change control shows this run only. Comparison requires an earlier compatible baseline.</p>';
            }
            $out .= '<details><summary>Evidence references</summary><p>Packet ID <code>' . $h($run['id'])
                . '</code> · Full profile <code>' . $h($run['profile_id']) . '</code>'
                . ($run['baseline'] !== '' ? ' · Baseline <code>' . $h($run['baseline']) . '</code>' : '') . '</p></details>';
        }
        if ($system['ready']) {
            $out .= '<p class="lr-meta">' . ($system['candidate'] !== ''
                ? 'Next verification baseline · <code>' . $h($system['candidate']) . '</code>'
                : 'The next verification establishes a baseline.') . '</p>';
        }
        return $out . '</section>';
    }

    private static function archive(array $urls, array $ctx, array $system, string $token): string
    {
        $h = [Report::class,'h'];
        $out = '<section id="lr-evidence-history" tabindex="-1" aria-labelledby="lr-archive-heading">'
            . '<div class="lr-line"><h3 id="lr-archive-heading">Evidence History</h3><a href="#lr-panel">Back to top ↑</a></div>';
        if (!$system['history']) {
            $out .= '<p class="lr-meta">No system packets available for this installation.</p>';
        } else {
            // Share one form per format across the history. Only the clicked packet ID is submitted.
            $actions = ['ALL'=>'Validation packet', 'CHG'=>'Change control', 'json'=>'JSON', 'csv'=>'CSV'];
            foreach ($actions as $key=>$label) {
                $print = $key === 'ALL' || $key === 'CHG';
                $out .= self::reportForm($urls, $ctx, $token, 'lr-open-'.$key, $print)
                    . '<input type="hidden" name="code" value="' . ($print ? $key : 'ALL') . '">'
                    . ($print ? '' : '<input type="hidden" name="format" value="' . $key . '">') . '</form>';
            }
            $out .= '<p class="lr-meta">Open a report or download the complete packet as structured data.</p>';
            $visible = 5;
            $index = 0;
            foreach ($system['history'] as $item) {
                if ($index++ === $visible) {
                    $out .= '<details><summary>Earlier system packets (' . (count($system['history']) - $visible) . ')</summary>';
                }
                $id = $h($item['id']);
                $out .= '<div class="lr-line lr-history"><div><b>' . $h(Report::stamp($item['at'])) . '</b> · REDCap '
                    . $h($item['redcap']) . '<p class="lr-meta">Packet <code>' . $id . '</code>'
                    . ($item['baseline'] === '' ? ' · No baseline' : ' · With baseline') . '</p></div><div class="lr-exports">';
                foreach ($actions as $key=>$label) {
                    $out .= '<button class="lr-btn" type="submit" name="system_id" form="lr-open-' . $key
                        . '" value="' . $id . '" aria-label="' . $label . ' for packet ' . $id . '">' . $label . '</button>';
                }
                $out .= '</div></div>';
            }
            if ($index > $visible) $out .= '</details>';
        }
        return $out . '<nav aria-label="Other retained evidence"><a href="' . $h($urls['profiles']) . '">Profile and module history</a>'
            . '<a href="' . $h($urls['reports']) . '">Validation Reports and packet history</a></nav></section>';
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
            . '<header><div class="lr-line lr-brand"><span><b>LARISSA</b> &nbsp; Rigby’s Cloud</span>'
            . '<span>Control Center · ' . $h($ctx['site']) . '</span></div>'
            . '<div class="lr-line lr-head"><h2 id="lr-heading">' . $h(Evidence::DISPLAY_NAME) . '</h2>'
            . '<span class="lr-meta">REDCap ' . $h($ctx['redcap']) . ' · PHP ' . $h($ctx['php']) . ' · Larissa ' . $h($ctx['module']) . '</span></div></header>'
            . self::actions($urls, $ctx, $system, $hidden, $runFields)
            . '<div id="lr-feedback" role="status" tabindex="-1" hidden></div>'
            . self::latest($system, $ctx)
            . '<nav aria-label="Verification tools"><a href="' . $h($urls['profiles']) . '">Verification profiles and baselines</a>'
            . '<a href="' . $h($urls['requirements']) . '">Validation Requirements</a>'
            . '<a href="' . $h($urls['reports']) . '">Validation Reports</a></nav>'
            . '<div class="lr-help"><details><summary>Quick guide</summary><div class="lr-guide">'
            . '<div><strong>1. Verify System</strong><p>Run the read-only checks once for this installation. Wait ten seconds between full verifications.</p></div>'
            . '<div><strong>2. Generate reports</strong><p>Open the latest packet or change report and print on US Letter or save as PDF.</p></div>'
            . '<div><strong>3. Review evidence</strong><p>Use Evidence History for earlier packets. Opening reports never starts a new check.</p></div>'
            . '</div><p>Individual dashboard runs below have a five-second cooldown and leave system packets unchanged.</p></details></div>'
            . '<div class="lr-line lr-checks"><h3>Dashboard checks</h3>'
            . '<form method="post" action="' . $h($urls['run']) . '" id="larissa-run-form">' . $runFields
            . '<button type="submit" class="lr-btn lr-primary" name="larissa_check" value="all"'
            . ($state['offline'] ? ' disabled' : '') . '>Run all ' . count(Checks::DEFINITIONS) . ' checks</button></form></div>'
            . self::overview($ctx, $state);
        if ($selected) $out .= self::snapshot($selected, $ctx, $state, $urls, $hidden);
        $out .= self::rows($selected, $ctx, $state)
            . self::archive($urls, $ctx, $system, $hidden)
            . self::history($urls['dashboard'], $runs, $ctx, $state, $selected)
            . '<details class="lr-more"><summary>Services requiring separate verification</summary>';
        foreach ([Evidence::MANUAL=>Checks::MANUAL, Evidence::DOCUMENTARY=>Checks::DOCUMENTARY] as $method=>$items) {
            $out .= '<h4>' . $h($method) . '</h4><dl>';
            foreach ($items as $title=>$action) { $out .= '<dt>' . $h($title) . '</dt><dd>' . $h($action) . '</dd>'; }
            $out .= '</dl>';
        }
        return $out . '</details><p class="lr-footer">No project records are accessed. New runs are stored in the REDCap module log. '
            . Report::NOTICE . '</p></section>';
    }
}
