<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

final class Dashboard
{
    private const TONES = [
        'Pass'=>'pass', 'Warning'=>'warn', 'Fail'=>'fail', 'Not Verified'=>'neutral',
        'Not Applicable'=>'neutral', 'Error'=>'fail', 'Not run'=>'neutral', 'Observed'=>'neutral'
    ];

    private static function chip(string $status, int $count = 0): string
    {
        $display = !$count ? $status : $count . ' ' . match ($status) {
            'Pass'=>'passed', 'Fail'=>'failed', 'Warning'=>$count === 1 ? 'warning' : 'warnings',
            'Error'=>$count === 1 ? 'error' : 'errors', default=>strtolower($status)
        };
        return '<span class="lr-tag lr-' . self::TONES[$status] . '">' . Report::h($display) . '</span>';
    }

    private static function displayStatus(array $run, string $id): string
    {
        return Evidence::displayStatus($run['results'][$id]['status'], Evidence::reviewAssessment($run, $id));
    }

    private static function counter(array $run): string
    {
        $counts = array_count_values(array_map(fn($id)=>self::displayStatus($run,$id),array_keys($run['results'])));
        $text = '';
        foreach (array_merge(Checks::STATUSES,['Observed']) as $s) { if (isset($counts[$s])) { $text .= self::chip($s, $counts[$s]); } }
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
            $class = Evidence::classification('review/'.$id, Evidence::assessment('review/'.$id, $r ? $run['target'] : $ctx['target'], $expected));
            $out .= '<div class="lr-row"><details><summary>' . $h($name) . '</summary><div class="lr-detail">'
                . '<p class="lr-meta">' . $h('review/'.$id . ' · ' . $category) . '</p><p>' . $h($objective) . '</p>'
                . '<p>' . $h($class['verification_method']) . ' · Mapping key ' . $h($class['requirement_key']) . '</p>'
                . '<p><b>Method</b> ' . $h($method) . '</p><p><b>Expected</b> ' . $h($expected) . '</p>'
                . ($r ? '<p><b>Observed</b> ' . $h($r['actual']) . '</p><p class="lr-meta">' . $h(Report::stamp($r['at'])) . ' · ' . $r['us'] . ' µs</p>' : '')
                . '<p><b>Limit</b> ' . $h($limit) . '</p></div></details>'
                . '<span class="lr-value">' . $h($r['actual'] ?? '—') . '</span>'
                . '<div>' . self::chip($r ? self::displayStatus($run,$id) : 'Not run') . '</div>'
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

    public static function render(array $urls, string $token, string $name, array $ctx, array $runs, ?array $selected, array $state): string
    {
        $h = [Report::class,'h'];
        $hidden = '<input type="hidden" name="redcap_csrf_token" value="' . $h($token) . '">';
        $out = '<link rel="stylesheet" href="' . $h($urls['css']) . '">'
            . '<section class="larissa-panel" id="lr-panel" aria-labelledby="lr-heading" data-bridge="' . $h($name)
            . '" data-home="' . $h($urls['dashboard']) . '">'
            . '<div class="lr-head"><div><h2 id="lr-heading">' . $h(Evidence::DISPLAY_NAME) . '</h2><a href="' . $h($urls['profiles']) . '">Verification profiles and baselines →</a>'
            . ' · <a href="' . $h($urls['requirements']) . '">Validation Requirements</a>'
            . ' · <a href="' . $h($urls['reports']) . '">Validation Reports</a><p>REDCap ' . $h($ctx['redcap']) . ' · PHP '
            . $h($ctx['php']) . ' · Pilot ' . $h($ctx['module']) . '</p></div>'
            . '<form method="post" action="' . $h($urls['run']) . '" id="larissa-run-form">' . $hidden
            . '<input type="hidden" name="larissa_previous" value="' . $h($state['previous']) . '">'
            . '<input type="hidden" name="larissa_context" value="' . $h(Review::signature($ctx)) . '">'
            . '<button type="submit" class="lr-btn lr-primary" name="larissa_check" value="all"'
            . ($state['offline'] ? ' disabled' : '') . '>Run all ' . count(Checks::DEFINITIONS) . ' checks</button></form></div>'
            . '<div id="lr-feedback" role="status" tabindex="-1" hidden></div>'
            . '<div class="lr-help"><details><summary>Quick guide</summary><div class="lr-guide">'
            . '<div><strong>1. Confirm the build</strong><p>Run REDCap release. Compare the result with your local change record.</p></div>'
            . '<div><strong>2. Run the full set</strong><p>Choose Run all. Expand a check to see its method, expectation and limits.</p></div>'
            . '<div><strong>3. Review and export</strong><p>Follow open tasks. Open Run history to export an earlier snapshot. Repeat the full set after a version change.</p></div>'
            . '</div><p>All run buttons check the current server. Wait five seconds between runs. Exports use only the selected snapshot.</p></details></div>'
            . self::overview($ctx, $state);
        if ($selected) { $out .= self::snapshot($selected, $ctx, $state, $urls, $hidden); }
        $out .= self::rows($selected, $ctx, $state) . self::history($urls['dashboard'], $runs, $ctx, $state, $selected);
        $out .= '<details class="lr-more"><summary>Services requiring separate verification</summary>';
        foreach ([Evidence::MANUAL=>Checks::MANUAL, Evidence::DOCUMENTARY=>Checks::DOCUMENTARY] as $method=>$items) {
            $out .= '<h4>' . $h($method) . '</h4><dl>';
            foreach ($items as $title=>$action) { $out .= '<dt>' . $h($title) . '</dt><dd>' . $h($action) . '</dd>'; }
            $out .= '</dl>';
        }
        return $out . '</details><p class="lr-footer">No project records are accessed. New runs are stored in the REDCap module log. '
            . Report::NOTICE . '</p></section>';
    }
}
