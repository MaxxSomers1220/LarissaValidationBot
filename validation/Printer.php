<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

/** Read-only views of one frozen packet. No access to settings, checks or the current clock. */
final class Printer
{
    public const TITLES = [
        'VMP'=>'Validation Master Plan',
        'IQ'=>'Installation Qualification',
        'OQ'=>'Operational Qualification',
        'PQ'=>'Performance Qualification',
        'RTM'=>'Requirements Traceability Matrix',
        'RISK'=>'Risk Assessment',
        'VSR'=>'Validation Summary Report',
        'CHG'=>'Change Control and Revalidation Report',
        'EVID'=>'Evidence Appendix',
    ];

    private const SUBTITLES = [
        'VMP'=>'Intended use, system boundaries, responsibilities and acceptance criteria',
        'IQ'=>'Installation checks and outstanding documentary evidence',
        'OQ'=>'Required system behavior and local verification procedures',
        'PQ'=>'Representative research workflows in the intended-use context',
        'RTM'=>'Acceptance criteria, verification methods and supporting evidence',
        'RISK'=>'Potential impact, mitigation and outstanding actions',
        'VSR'=>'Consolidated evidence and outstanding validation activities',
        'CHG'=>'Technical changes, local criteria and follow-up verification',
        'EVID'=>'Source snapshots and interpretation of the evidence',
    ];

    private array $rows;
    private array $plan;
    private array $summary;

    private function __construct(private array $packet)
    {
        $this->rows = $packet['rows'];
        $this->plan = $packet['library']['plan'];
        $this->summary = $packet['summary'];
    }

    public static function html(array $packet, string $code='ALL'): string
    {
        if ($code !== 'ALL' && !isset(self::TITLES[$code])) {
            throw new \InvalidArgumentException('Unknown validation document.');
        }
        $css = file_get_contents(__DIR__.'/print.css');
        if ($css === false) throw new \RuntimeException('Validation print stylesheet unavailable.');
        $view = new self($packet);
        $title = self::TITLES[$code] ?? 'Validation documentation';
        $sample = $packet['example'];
        $banner = '<header><strong>LARISSA</strong><span>REDCap Validation and Verification &nbsp; / &nbsp; Rigby’s Cloud</span>'
            .'<b>'.($sample ? 'Sample only' : 'For review').'</b></header>';
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8">'
            .'<meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>'.self::e($title.' · '.$packet['site']).' · Larissa</title><style>'.$css.'</style></head>'
            .'<body class="'.($sample ? 'example' : 'draft').'"><div class="running">'.$banner.'</div><main>';
        foreach ($code === 'ALL' ? ['ALL', ...array_keys(self::TITLES)] : [$code] as $part) {
            $html .= '<article id="'.$part.'">'.$banner;
            if ($part === 'ALL') {
                $html .= $view->cover();
            } else {
                $html .= $view->heading($part).match ($part) {
                    'VMP'=>$view->masterPlan(),
                    'IQ','OQ','PQ'=>$view->qualification($part),
                    'RTM'=>$view->matrix(),
                    'RISK'=>$view->risks(),
                    'VSR'=>$view->summaryReport(),
                    'CHG'=>$view->changes(),
                    'EVID'=>$view->appendix(),
                };
            }
            $html .= '<footer>'.($sample ? 'Illustrative draft · Fictional evidence only' : 'For review · No approval or release decision')
                .($part !== 'ALL' && $code === 'ALL' ? '<a href="#ALL">Document register ↑</a>' : 'Use your browser’s Print command to save a PDF')
                .'</footer></article>';
        }
        return $html.'</main></body></html>';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function date(string $utc): string
    {
        return self::e(preg_replace('/(\d{4}-\d{2}-\d{2})T([0-9:]+)(?:Z|\+00:00)$/D', '$1 $2 UTC', $utc));
    }

    private static function status(string $status): string
    {
        $color = match ($status) {
            'Pass'=>'pass', 'Observed'=>'observed', 'Warning'=>'warning', 'Fail'=>'fail',
            'Error'=>'error', 'Not Verified'=>'unverified', 'Not Applicable'=>'na', default=>'pending',
        };
        return '<strong class="result '.$color.'">'.self::e($status).'</strong>';
    }

    /** Cells are already escaped HTML fragments. Column keys and widths are fixed by each view. */
    private static function table(array $columns, array $rows, string $style=''): string
    {
        $head = '<table class="'.$style.'"><thead><tr>';
        foreach ($columns as $title=>$width) {
            $head .= '<th scope="col" style="width:'.$width.'%">'.self::e($title).'</th>';
        }
        $head .= '</tr></thead><tbody>';
        $end = '</tbody></table>';
        $labels = array_map([self::class,'e'], array_keys($columns));
        $html = '';
        $open = false;
        foreach ($rows as $row) {
            // A tall table row cannot reliably fragment in every print engine. Keep the same
            // headings and cells but let long procedures or many check IDs flow over pages.
            foreach ($row as $cell) {
                $lines = substr_count($cell, "\n") + substr_count($cell, '<br>') + substr_count($cell, '<div>');
                if ($lines < 16 && strlen(strip_tags($cell)) <= 460) continue;
                if ($open) $html .= $end;
                $open = false;
                $html .= '<section class="expanded">';
                foreach ($row as $i=>$value) {
                    $html .= '<h3>'.$labels[$i].'</h3><div>'.$value.'</div>';
                }
                $html .= '</section>';
                continue 2;
            }
            if (!$open) $html .= $head;
            $open = true;
            $html .= '<tr>';
            foreach ($row as $i=>$cell) {
                $html .= '<td data-label="'.$labels[$i].'">'.$cell.'</td>';
            }
            $html .= '</tr>';
        }
        return $html.($open ? $end : '');
    }

    /** Render nonempty plain-text values, retaining newlines in local procedures. */
    private static function fields(array $pairs): string
    {
        $html = '';
        foreach ($pairs as $label=>$value) {
            if ($value !== '') $html .= '<div><b>'.self::e($label).'</b> '.self::e($value).'</div>';
        }
        return $html;
    }

    private static function input(string $value): string
    {
        return $value === '' ? '<em>Institutional input needed</em>' : self::e($value);
    }

    private static function stats(array $metrics): string
    {
        $html = '<div class="stats">';
        foreach ($metrics as $label=>$value) {
            $html .= '<div><strong>'.(int)$value.'</strong>'.self::e($label).'</div>';
        }
        return $html.'</div>';
    }

    private static function counts(array $rows, string $key='status'): string
    {
        $items = [];
        foreach (array_count_values(array_column($rows, $key)) as $status=>$count) {
            $items[] = $count.' '.self::status($status);
        }
        return $items ? implode(' · ', $items) : 'No results supplied';
    }

    private function scope(): string
    {
        return self::e($this->packet['scope'].' · '.($this->packet['category'] ?: 'All categories'));
    }

    private function cover(): string
    {
        $p = $this->packet;
        $html = '<h1>Validation documentation</h1><p class="subtitle">REDCap Validation and Verification &nbsp; / &nbsp; '
            .self::e($p['site']).'</p>';
        $html .= $p['example']
            ? '<aside><b>Illustrative sample only.</b> All requirements, runs, results and changes are fictional. No live REDCap DEV instance was accessed. These examples carry no institutional or regulatory approval.</aside>'
            : '<aside><b>For review.</b> This packet consolidates selected evidence for institutional review. Only authorized personnel can decide whether to accept risks, approve validation or release a system.</aside>';
        $results = array_count_values(array_column($this->rows, 'status'));
        $metrics = $p['example']
            ? ['Verified'=>$this->summary['verified'],'Not Verified'=>$results['Not Verified'] ?? 0,'Not Run'=>$this->summary['not_run']]
            : ['Requirements verified'=>$this->summary['verified'], 'Unresolved'=>$this->summary['unresolved'],
                'Of these, Not Run'=>$this->summary['not_run']];
        $html .= '<p><b>Scope</b> &nbsp;'.$this->scope().'</p><p class="note"><b>Packet</b> '.self::e($p['id'])
            .' · Revision '.(int)$p['revision'].' · '.self::date($p['created']).'<br><b>Requirements</b> Revision '
            .(int)$p['library']['revision'].' · '.self::e($p['library']['id'] ?: 'No saved library').'</p>'
            .self::stats($metrics);
        $register = [];
        foreach (self::TITLES as $code=>$title) {
            $register[] = ['<a href="#'.$code.'">'.$title.'</a>', self::e($p['documents'][$code]), $code];
        }
        return $html.'<h2>Document register</h2>'.self::table(['Report'=>46,'Document ID'=>43,'Section'=>11], $register)
            .'<h2>How to read this packet</h2><p>Start with the summary and trace unresolved criteria through the matrix to the qualification records. '
            .'The appendix identifies each source run. The same evidence can appear in several documents. Each requirement counts once.</p>'
            .'<p class="note">Observed identifies a technical fact. Verification of an operational workflow requires separate evidence. Coverage describes the selected scope and cannot establish regulatory compliance.</p>';
    }

    private function heading(string $code): string
    {
        $p = $this->packet;
        $run = $p['runs'][0] ?? null;
        $html = '<h1>'.self::TITLES[$code].'</h1><p class="subtitle">'.self::SUBTITLES[$code].'</p>'
            .'<div class="control"><div><small>Document ID</small>'.self::e($p['documents'][$code]).'</div>'
            .'<div><small>Revision / status</small>'.(int)$p['revision'].' / For review</div>'
            .'<div><small>Environment / instance</small>'.self::e($p['site']).'</div>'
            .'<div><small>Requirements revision</small>'.(int)$p['library']['revision'].' · '.self::e($p['library']['id'] ?: 'Unsaved').'</div>'
            .'<div><small>'.($run ? 'Primary evidence date' : 'Document date').'</small>'.self::date($run['started_utc'] ?? $p['created']).'</div>'
            .'<div><small>REDCap / Larissa</small>'.($run ? self::e($run['redcap_version'].' / '.$run['module_version']) : 'No run selected').'</div></div>';
        $sources = [];
        foreach ($p['runs'] as $i=>$source) {
            $reference = $source['document_id'] === 'Not recorded' ? $source['kind'].'/'.$source['id'] : $source['document_id'];
            $sources[] = 'E'.($i+1).' · '.self::e($reference.' · library '.$source['library_version']);
        }
        return $html.'<p class="note"><b>Scope</b> &nbsp;'.$this->scope()
            .($p['example'] ? ' &nbsp; <b class="unverified">Fictional offline example</b>' : '')
            .'<br><b>Evidence</b> &nbsp;'.($sources ? implode('<br>', $sources) : 'No automated evidence selected').'</p>';
    }

    private function review(bool $approval=false): string
    {
        return '<section class="review"><h2>Review and disposition</h2>'
            .self::fields(['Local review'=>$this->plan['review'], 'Proposed disposition'=>$this->plan['disposition']])
            .(!$this->plan['review'] && !$this->plan['disposition'] ? '<p>Institutional review and disposition pending.</p>' : '')
            .($approval ? '<p><b>Human approval</b> &nbsp; Reviewer / decision / date / controlled reference</p><div class="lines"></div>' : '')
            .'</section>';
    }

    private function masterPlan(): string
    {
        $plan = $this->plan;
        $strategy = [];
        foreach (['IQ','OQ','PQ','Other'] as $category) {
            $selected = $this->category($category);
            if (!$selected && $category === 'Other') continue;
            $methods = array_unique(array_column($selected, 'method'));
            $strategy[] = [self::TITLES[$category] ?? 'Other requirements',
                $methods ? self::e(implode(', ', $methods)) : 'No requirements selected',
                self::e($this->packet['documents'][$category] ?? $this->packet['documents']['RTM'])];
        }
        $controls = [];
        foreach (['responsibilities'=>'Responsibilities','acceptance'=>'Acceptance criteria','maintenance'=>'Maintenance',
            'retention'=>'Evidence retention','change_control'=>'Change control'] as $key=>$label) {
            $controls[] = [$label, self::input($plan[$key])];
        }
        return '<h2>Purpose and intended use</h2><p>'.self::input($plan['intended_use']).'</p>'
            .'<h2>Validation scope and strategy</h2><p>'.self::input($plan['strategy']).'</p>'
            .self::table(['Area'=>27,'Verification methods'=>32,'Reference'=>41], $strategy, 'compact')
            .'<h2>Institutional controls</h2>'.self::table(['Control'=>25,'Local plan'=>75], $controls, 'compact')
            .$this->review();
    }

    private function category(string $category): array
    {
        return array_filter($this->rows, static fn($r)=>$r['category'] === $category);
    }

    private function mapping(array $row): string
    {
        $ids = [];
        foreach ($row['checks'] as $check) {
            $sources = [];
            foreach ($row['evidence'] as $e) {
                if ($e['scoped_id'] !== $check) continue;
                foreach ($this->packet['runs'] as $i=>$run) {
                    if ($e['run_id'] === $run['id'] && isset($run['rows'][$check])) $sources[] = 'E'.($i+1);
                }
            }
            $ids[] = self::e($check).' · '.($sources ? implode(', ', $sources) : 'Missing');
        }
        foreach ($row['procedures'] as $procedure) $ids[] = self::e($procedure);
        if ($row['references']) $ids[] = '<b>Ref.</b> '.self::e(implode(', ', $row['references']));
        $ids[] = '<span class="muted">'.self::e($row['method']).'</span>';
        return implode('<br>', $ids);
    }

    private function qualification(string $code): string
    {
        $area = $this->category($code);
        $html = match ($code) {
            'IQ'=>'',
            'OQ'=>'<aside><b>Operational evidence required.</b> Configuration observations cannot establish authentication, roles, audit, signature, survey, API or service behavior. Review the local execution record.</aside>',
            'PQ'=>'<aside><b>Local workflow evidence required.</b> The workflow owner defines the representative scenario and acceptance criteria. Larissa executes no project procedures and accesses no research records.</aside>'
                .'<h2>Intended use</h2><p>'.self::input($this->plan['intended_use']).'</p>',
        };
        if (!$area) return $html.'<p>No '.$code.' requirements in this scope. Qualification cannot be established.</p>'.$this->review();
        if ($code !== 'IQ') $html .= '<h2>Procedures and acceptance criteria</h2>';
        $html .= '<p>'.self::counts($area).'</p>';
        $rows = [];
        foreach ($area as $r) {
            $expected = self::e($r['criteria']);
            if ($r['expected'] !== $r['criteria']) $expected .= self::fields(['Expected'=>$r['expected']]);
            $result = self::status($r['status']).'<br>'.self::e($r['actual']).self::fields(['Date'=>$r['manual_date']]);
            foreach ($r['evidence'] as $e) {
                if ($e['display_status'] !== $r['status'] || count($r['evidence']) > 1 || $e['expected'] !== $r['expected']) {
                    $result .= '<div>'.self::e($e['scoped_id']).' · '.self::status($e['display_status']).' · '.self::e($e['actual']).'</div>';
                    if ($e['expected'] !== $r['expected']) $result .= self::fields(['At execution'=>$e['expected']]);
                }
            }
            $limitations = $r['limitations'] ?: implode(' ', array_unique(array_column($r['evidence'],'limitations')));
            $mapping = '<b>'.self::e($r['id']).'</b> · '.self::e($r['review']).'<br>'.$this->mapping($r);
            if ($code === 'IQ') {
                $rows[] = $r['procedure'] !== ''
                    ? [$mapping, $expected, $result.self::fields(['Limit'=>$limitations]), self::fields(['Procedure'=>$r['procedure']])]
                    : [$mapping, $expected, $result, self::e($limitations ?: 'No limit recorded')];
            } else {
                $rows[] = [$mapping, self::input($r['procedure']).self::fields(['Limit'=>$limitations]), $expected, $result];
            }
        }
        $columns = $code === 'IQ'
            ? ['Req. / method'=>22,'Acceptance / expected'=>33,'Status / actual'=>20,'Limits / procedure'=>25]
            : ['Req. / method'=>22,'Procedure / limits'=>32,'Acceptance / expected'=>28,'Status / actual'=>18];
        $html .= self::table($columns, $rows, 'compact trace').'<h2>Outstanding evidence</h2>'.$this->gaps($area);
        return $html.$this->deviations($area).$this->review();
    }

    private function coverage(): string
    {
        $s = $this->summary;
        return '<p><b>'.(int)$s['applicable'].'</b> applicable · <b>'.(int)$s['verified'].'</b> verified · <b>'.(int)$s['unresolved']
            .'</b> unresolved · '.(int)$s['excluded'].' excluded</p><p class="note">Unresolved includes '.(int)$s['deferred']
            .' deferred, '.(int)$s['not_run'].' Not Run and '.(int)$s['observed'].' Observed. Counts can overlap.</p>';
    }

    private function gaps(array $rows): string
    {
        $issues = [];
        foreach ($rows as $r) {
            if ($r['applicability'] === 'Not Applicable') continue;
            foreach ($r['gaps'] as $gap) $issues[$gap][] = $r['id'];
            if (!$r['verified'] && !$r['gaps']) $issues[$r['status']][] = $r['id'];
        }
        if (!$issues) return '<p>No outstanding evidence gaps listed for these requirements.</p>';
        $html = '';
        $groups = [];
        foreach ($issues as $issue=>$ids) $groups[implode(', ', $ids)][] = $issue;
        foreach ($groups as $ids=>$messages) {
            $html .= '<p class="gap"><b>'.self::e((string)$ids).'</b> &nbsp;'.self::e(implode(' ', $messages)).'</p>';
        }
        return $html;
    }

    private function matrix(): string
    {
        $html = $this->coverage();
        if (!$this->rows) return $html.'<p>No requirements selected. Define the scope before evaluating coverage.</p>'.$this->review();
        $rows = [];
        foreach ($this->rows as $r) {
            $criterion = self::e($r['criteria']);
            $result = self::status($r['status']);
            if (!$this->packet['example']) {
                $criterion = '<b>'.self::e($r['title']).'</b><br>'.$criterion
                    .self::fields(['Description'=>$r['description'],'Source'=>$r['source'],'Reference'=>$r['reference']]);
                $result .= self::fields(['Actual'=>$r['actual'],'Date'=>$r['manual_date'],'Review'=>$r['review']]);
                if ($r['category']==='Other') {
                    $criterion .= self::fields(['Expected'=>$r['expected'],'Procedure'=>$r['procedure'],'Limits'=>$r['limitations']]);
                }
            }
            $rows[] = [self::e($r['id'].' / '.$r['category']).($r['applicability'] === 'Applicable' ? '' : '<br>'.self::e($r['applicability'])),
                $criterion, $this->mapping($r), $result];
        }
        return $html.self::table(['Req. / area'=>14,'Acceptance criterion'=>41,'Evidence ID / method'=>29,'Result'=>16], $rows, 'compact trace')
            .'<h2>Outstanding evidence</h2>'.$this->gaps($this->rows)
            .'<p class="note">Procedure IDs indicate planned activities. Only retained results support verification. Coverage does not establish compliance.</p>'
            .($this->packet['example'] ? '' : $this->review());
    }

    /** Equal risk descriptions share a line while keeping each requirement and result visible. */
    private function riskGroups(): array
    {
        $groups = [];
        foreach ($this->rows as $row) {
            if ($row['applicability'] === 'Not Applicable') continue;
            $key = json_encode([$row['risk'], $row['rationale'], $row['impact'], $row['mitigation'], $row['remaining']], JSON_THROW_ON_ERROR);
            $groups[$key][] = $row;
        }
        return array_values($groups);
    }

    private function risks(): string
    {
        $html = '<aside><b>Institutional assessment required.</b> The institution defines risk ratings, mitigation owners and acceptance decisions. A verified criterion alone cannot settle residual risk.</aside>';
        $risks = [];
        foreach ($this->riskGroups() as $group) {
            $r = $group[0];
            $results = [];
            foreach ($group as $entry) $results[] = self::e($entry['id']).' · '.self::status($entry['status']);
            $risks[] = ['<b>'.self::e($r['risk']).'</b><br>'.self::input($r['rationale']), self::input($r['impact']),
                implode('<br>', $results), self::input($r['mitigation']).'<div><b>Next</b> '.self::input($r['remaining']).'</div>'];
        }
        $html .= '<h2>Risk register</h2>'.($risks
            ? self::table(['Rating / rationale'=>25,'Potential impact'=>20,'Verification'=>21,'Mitigation and follow-up'=>34], $risks, 'compact')
            : '<p>No applicable requirements in this scope. Supply an institutional risk assessment.</p>');
        return $html.'<p class="note">Use '.self::e($this->packet['documents']['RTM']).' for supporting evidence. Record residual risk, action owners, due dates and decisions locally.</p>'.$this->review();
    }

    private function deviations(array $rows): string
    {
        $actions = [];
        foreach ($rows as $r) {
            $issue = self::fields(['Deviation'=>$r['deviation'],'Exception'=>$r['exception']]);
            $response = self::fields(['Remediation'=>$r['remediation'],'Retest'=>$r['retest']]);
            if ($issue || $response) $actions[] = [self::e($r['id']), $issue ?: 'No issue entered', $response ?: 'Follow-up needed'];
        }
        return $actions ? '<h2>Deviations and exceptions</h2>'.self::table(['Req.'=>14,'Finding'=>43,'Follow-up'=>43], $actions) : '';
    }

    private function summaryReport(): string
    {
        $s = $this->summary;
        $html = $s['incomplete']
            ? '<aside><b>Validation evidence remains incomplete.</b> Confirm the applicable scope and obtain the outstanding evidence before drawing a validation conclusion.</aside>'
            : '<aside><b>Institutional review required.</b> All applicable criteria in this scope have supporting results. Review completeness, risks and limitations before making a decision.</aside>';
        $html .= $this->coverage()
            .'<h2>Activities and verification results</h2>';
        foreach ($this->packet['runs'] as $i=>$run) {
            $html .= '<p><b>E'.($i+1).' · '.self::e($run['profile']).'</b> &nbsp;'.self::counts($run['rows'], 'display_status').'</p>';
        }
        $html .= '<p class="note">'.(int)$s['facts'].' distinct technical facts linked. Repeated observations do not increase coverage.</p>';
        $qualifications = [];
        foreach (['IQ','OQ','PQ','Other'] as $category) {
            $area = $this->category($category);
            if ($category === 'Other' && !$area) continue;
            $qualifications[] = [$category, $area ? self::counts($area) : 'No requirements in scope',
                self::e($this->packet['documents'][$category] ?? $this->packet['documents']['RTM'])];
        }
        $html .= self::table(['Area'=>11,'Requirement results'=>45,'Report reference'=>44], $qualifications, 'compact trace')
            .'<h2>Outstanding evidence</h2>'.($s['applicable'] ? $this->gaps($this->rows) : '<p>No applicable criteria. Confirm requirements and scope.</p>')
            .($this->deviations($this->rows) ?: '<p class="note">No deviations or exceptions recorded in this scope.</p>')
            .'<h2>Remaining risks</h2>';
        $risks = [];
        foreach ($this->riskGroups() as $group) {
            $r = $group[0];
            $risks[] = '<b>'.self::e(implode(', ',array_column($group,'id'))).' · '.self::e($r['risk']).'</b> '
                .self::input($r['remaining'] ?: $r['impact']);
        }
        return $html.'<p class="note">'.($risks ? implode('<br>', $risks) : 'Institutional assessment needed.')
            .'</p><p class="note">Review ratings and actions in '.self::e($this->packet['documents']['RISK']).'.</p>'
            .$this->review(true);
    }

    private static function snapshot(array $run): string
    {
        return self::e($run['profile'].' · '.$run['document_id']).'<br>Run '.self::e($run['id']).' · '.self::date($run['started_utc'])
            .'<br>'.self::e('REDCap '.$run['redcap_version'].' · Larissa '.$run['module_version'].' · library '.$run['library_version']);
    }

    private function changes(): string
    {
        $p = $this->packet;
        $original = $p['runs'][0]['baseline'] ?? '';
        $missing = $original === '' ? 'No baseline selected' : 'Original baseline unavailable · '.self::e($original);
        $html = '<h2>Change definition</h2>'.self::table(['Field'=>23,'Change record'=>77], [
            ['Local reference', self::input($this->plan['change_reference'])],
            ['Baseline', $p['baseline'] ? self::snapshot($p['baseline']) : $missing],
            ['Comparison', $p['runs'] ? self::snapshot($p['runs'][0]) : 'No comparison run selected'],
            ['Scope', self::input($this->plan['change_scope'])],
        ], 'compact');
        $rows = [];
        $unchanged = [];
        foreach ($p['changes'] as $change) {
            $ids = $change['requirements'];
            if ($change['comparison'] === 'Unchanged' && $change['previous'] === $change['actual']
                && $change['previous_status'] === $change['status'] && $change['previous_expected'] === $change['expected']
                && in_array($change['status'], ['Pass','Observed','Not Applicable'], true)) {
                $unchanged[] = $change['scoped_id'];
                continue;
            }
            $rows[] = [self::e($change['scoped_id']).'<br>'.($ids ? self::e(implode(', ', $ids)) : 'Unmapped'),
                self::e($change['previous_expected'].' / '.$change['previous']).'<br>'.self::status($change['previous_status']),
                self::e($change['expected'].' / '.$change['actual']).'<br>'.self::status($change['status']),
                self::e($change['comparison'])];
        }
        $html .= '<h2>Technical observations and potential regressions</h2>'
            .($rows ? self::table(['Check / req.'=>22,'Prior target / actual'=>27,'Current target / actual'=>27,'Interpretation'=>24], $rows, 'compact')
                : ($unchanged ? '' : '<p>No technical comparison available. A matching baseline and comparison run are required.</p>'))
            .($unchanged ? '<p class="note"><b>Unchanged</b> '.self::e(implode(', ', $unchanged)).'</p>' : '')
            .'<h2>Institutional criteria and mappings</h2>';
        if ($p['previous_library'] === '') {
            $html .= '<p>No previous requirements revision selected. Changes to local criteria have not been evaluated.</p>';
        } else {
            $html .= '<p>Compared with '.self::e($p['previous_library']).'.</p>';
            foreach ($p['criteria_changes'] as $change) $html .= '<p class="note">'.self::e($change).'</p>';
            if (!$p['criteria_changes']) $html .= '<p>No changes in the compared fields.</p>';
        }
        return $html.'<h2>Impact and follow-up verification</h2><p>A changed technical expectation can alter a result without a regression. Investigate unresolved readings and changed behavior. Recheck affected requirements, local procedures, risk controls and rollback readiness.</p>'
            .'<p class="note">For outstanding requirement evidence, review '.self::e($p['documents']['RTM']).'.</p>'.$this->review();
    }

    private function appendix(): string
    {
        $html = '<h2>Evidence methods</h2>'.self::table(['Method'=>32,'Interpretation'=>68], [
            ['Automated observation','A technical reading. It cannot establish intended behavior.'],
            ['Automated verification','A test against its recorded expectation at execution.'],
            ['Manual verification','A locally executed procedure with a retained outcome and supporting references.'],
            ['Documentary evidence review','A review of externally controlled records. Documents remain with the institution.'],
        ], 'compact');
        foreach ($this->packet['runs'] as $i=>$run) {
            $html .= '<h2>E'.($i+1).' &nbsp; '.self::e($run['kind'].' / '.$run['profile']).'</h2>'
                .'<p class="note">'.self::snapshot($run).'</p>';
            $rows = [];
            foreach ($run['rows'] as $e) {
                $rows[] = ['<b>'.self::e($e['scoped_id']).'</b><br>'.self::e($e['requirement_key']).'<br>'.self::date($e['executed_utc']),
                    self::e($e['expected']).'<br><b>'.self::e($e['actual']).'</b>',
                    self::status($e['display_status']).'<br>Raw · '.self::e($e['status']),
                    self::e($e['verification_method']).'<br>'.self::e($e['limitations'] ?: 'No limitation recorded')];
            }
            $html .= $rows ? self::table(['Check / key / time'=>27,'Expected / actual'=>29,'Display / raw'=>16,'Method and limits'=>28], $rows, 'compact trace')
                : '<p>No retained check rows.</p>';
        }
        if (!$this->packet['runs']) $html .= '<p>No automated run selected. Review evidence references in the matrix.</p>';
        return $html;
    }
}
