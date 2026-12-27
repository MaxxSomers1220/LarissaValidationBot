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
    private array $categories;
    private array $mappings = [];
    private array $groups;
    private string $followUp;
    private bool $systemOnly;

    private function __construct(private array $packet)
    {
        $this->rows = $packet['rows'];
        $this->plan = $packet['library']['plan'];
        $this->summary = $packet['summary'];
        $this->systemOnly = isset($packet['selection']) && !$packet['library']['revision'];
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
        $labels = [];
        foreach ($columns as $title=>$width) {
            $labels[] = $title = self::e($title);
            $head .= '<th scope="col" style="width:'.$width.'%">'.$title.'</th>';
        }
        $head .= '</tr></thead><tbody>';
        $end = '</tbody></table>';
        $html = '';
        $open = false;
        foreach ($rows as $row) {
            // A tall table row cannot reliably fragment in every print engine. Keep the same
            // headings and cells but let long procedures or many check IDs flow over pages.
            foreach ($row as $cell) {
                $lines = substr_count($cell, "\n") + substr_count($cell, '<br>') + substr_count($cell, '<div>');
                if ($lines < 16 && (strlen($cell) <= 460 || strlen(strip_tags($cell)) <= 460)) continue;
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

    private function capture(): string
    {
        $selection=$this->packet['selection']??null;
        if (!$selection) return '';
        return '<p class="note"><b>'.self::e($selection['source']).'</b> · '.self::date($selection['captured_utc'])
            .' · '.self::e($selection['baseline_rule']).'</p>';
    }

    /** The comparison covers only the primary scope, even when other snapshots supply findings. */
    private function changeSummary(): string
    {
        $analysis=$this->packet['analysis']??null;
        if (!$analysis) return '';
        if (!$analysis['available']) {
            return '<p class="unverified"><b>Technical comparison pending.</b> Two retained runs with comparable evidence are required.</p>';
        }
        $counts=$analysis['counts'];
        $compared=array_sum($counts)-$counts['scope']-$counts['policy'];
        $parts=$compared ? [] : ['No regression trend was assessed'];
        foreach (['regression'=>'Potential regressions','unavailable'=>'Evidence lost','policy'=>'Target changes',
            'scope'=>'Scope or method changes','changed'=>'Other changes','improved'=>'Improvements or restored evidence',
            'persistent'=>'Persistent findings','unchanged'=>'Unchanged'] as $group=>$label) {
            if ($counts[$group] || ($compared && $group==='regression')) $parts[]=$label.' <b>'.(int)$counts[$group].'</b>';
        }
        return '<p class="note"><b>Primary comparison</b> &nbsp;'.implode(' · ',$parts).'</p>'
            .($analysis['affected'] ? '<p class="note"><b>Requirements mapped to changes</b> '.self::e(implode(', ',$analysis['affected'])).'</p>' : '');
    }

    private function cover(): string
    {
        $p = $this->packet;
        $html = '<h1>Validation documentation</h1><p class="subtitle">REDCap Validation and Verification &nbsp; / &nbsp; '
            .self::e($p['site']).'</p>';
        $html .= $p['example']
            ? '<aside><b>Illustrative sample only.</b> All requirements, runs, results and changes are fictional. No live REDCap DEV instance was accessed. These examples carry no institutional or regulatory approval.</aside>'
            : '<aside><b>For review.</b> This packet consolidates selected evidence for institutional review. Only authorized personnel can decide whether to accept risks, approve validation or release a system.</aside>';
        $metrics = $p['example'] && !isset($p['review'])
            ? ['Verified'=>$this->summary['verified'],'Not Verified'=>array_count_values(array_column($this->rows, 'status'))['Not Verified'] ?? 0,'Not Run'=>$this->summary['not_run']]
            : ['Requirements verified'=>$this->summary['verified'], 'Unresolved'=>$this->summary['unresolved'],
                'Of these, Not Run'=>$this->summary['not_run']];
        if ($this->systemOnly) {
            $counts=Packet::displayCounts($p['runs']);
            $metrics=['Checks passed'=>$counts['Pass']??0,'Observed'=>$counts['Observed']??0,
                'Technical findings'=>count($p['findings']['technical'])];
        }
        $html .= '<p><b>Scope</b> &nbsp;'.$this->scope().'</p><p class="note"><b>Packet</b> '.self::e($p['id'])
            .' · Revision '.(int)$p['revision'].' · '.self::date($p['created']).'<br>'
            .($this->systemOnly ? '<b>Scope basis</b> System evidence only · '.array_sum($counts).' check results' : '<b>Requirements</b> Revision '
            .(int)$p['library']['revision'].' · '.self::e($p['library']['id'] ?: 'No saved library')).'</p>'
            .$this->capture().self::stats($metrics);
        if (isset($p['review'])) {
            $html.='<aside>'.$this->headline().($this->systemOnly ? $this->changeSummary() : $this->priorities(true)).'</aside>';
        }
        $register = [];
        foreach (self::TITLES as $code=>$title) {
            $register[] = ['<a href="#'.$code.'">'.$title.'</a>', self::e($p['documents'][$code]), $code];
        }
        $html.='<h2>Document register</h2>'.self::table(['Report'=>46,'Document ID'=>43,'Section'=>11], $register);
        if ($this->systemOnly) {
            return $html.'<h2>How to read this packet</h2><p>Start with the summary and check the source readings in the appendix. Counts include repeated readings across the three runs. Observed identifies a technical fact.</p>';
        }
        return $html.'<h2>How to read this packet</h2><p>Start with the summary and trace unresolved criteria through the matrix to the qualification records. '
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
            .'<div><small>Requirements revision</small>'.($this->systemOnly ? 'System evidence only' :
                (int)$p['library']['revision'].' · '.self::e($p['library']['id'] ?: 'Unsaved')).'</div>'
            .'<div><small>'.($run ? 'Primary evidence date' : 'Document date').'</small>'.self::date($run['started_utc'] ?? $p['created']).'</div>'
            .'<div><small>'.(isset($p['review'])?'Run · REDCap / Larissa':'REDCap / Larissa').'</small>'.($run ? self::e($run['redcap_version'].' / '.$run['module_version']) : 'No run selected').'</div></div>';
        $sources = [];
        foreach ($p['runs'] as $i=>$source) {
            $reference = $source['document_id'] === 'Not recorded' ? $source['kind'].'/'.$source['id'] : $source['document_id'];
            $sources[] = 'E'.($i+1).' · '.self::e($reference.' · library '.$source['library_version']);
        }
        $generated=isset($p['review']) ? '<b>Generated</b> '.self::date($p['created']).' · Larissa '.self::e($p['renderer_version'])
            .' · <b>Packet</b> '.self::e($p['id']).'<br>' : '';
        return $html.'<p class="note">'.$generated.'<b>Scope</b> &nbsp;'.$this->scope()
            .($p['example'] ? ' &nbsp; <b class="unverified">Fictional offline example</b>' : '')
            .'<br><b>Evidence</b> &nbsp;'.($sources ? implode('<br>', $sources) : 'No automated evidence selected').'</p>';
    }

    private function review(bool $approval=false): string
    {
        $heading=isset($this->packet['review']) ? '<h2 style="margin-top:.5em">Review and disposition</h2>'
            : '<h2>Review and disposition</h2>';
        return '<section class="review">'.$heading
            .self::fields(['Local review'=>$this->plan['review'], 'Proposed disposition'=>$this->plan['disposition']])
            .(!$this->plan['review'] && !$this->plan['disposition'] ? '<p>Institutional review and disposition pending.</p>' : '')
            .($approval ? '<p><b>Human approval</b> &nbsp; Reviewer / decision / date / controlled reference</p><div class="lines"></div>' : '')
            .'</section>';
    }

    private function masterPlan(): string
    {
        if ($this->systemOnly) {
            return '<h2>Automated verification scope</h2>'.$this->capture()
                .'<p>Larissa captures the installation and configuration readings, runs synthetic logic and function tests and checks the module itself. The packet retains the three source runs together.</p>'
                .'<h2>Assessment strategy</h2><p>Each automated test uses its recorded target. Observations describe the environment. Where a baseline is available, the primary profile supplies the technical comparison.</p>'
                .'<h2>Evidence retention</h2><p>The evidence appendix identifies the source runs, readings and limits. The saved packet preserves these results and their expectations for review.</p>'
                .'<aside>The institution controls intended use, acceptance criteria, responsibilities, maintenance, retention and change approval.</aside>'.$this->review();
        }
        $plan = $this->plan;
        $controls = [];
        foreach (['responsibilities'=>'Responsibilities','acceptance'=>'Acceptance criteria','maintenance'=>'Maintenance',
            'retention'=>'Evidence retention','change_control'=>'Change control'] as $key=>$label) {
            $controls[] = [$label, self::input($plan[$key])];
        }
        return '<h2>Purpose and intended use</h2><p>'.self::input($plan['intended_use']).'</p>'
            .'<h2>Validation scope and strategy</h2><p>'.self::input($plan['strategy']).'</p>'
            .$this->qualificationIndex(true)
            .'<h2>Institutional controls</h2>'.self::table(['Control'=>25,'Local plan'=>75], $controls, 'compact')
            .$this->review();
    }

    /** The plan, qualifications and summary share the same ordered requirement groups. */
    private function categories(): array
    {
        if (!isset($this->categories)) {
            $this->categories = array_fill_keys(Library::CATEGORIES, []);
            foreach ($this->rows as $row) $this->categories[$row['category']][] = $row;
            if (!$this->categories['Other']) unset($this->categories['Other']);
        }
        return $this->categories;
    }

    private function qualificationIndex(bool $plan): string
    {
        $rows = [];
        $docs = $this->packet['documents'];
        foreach ($this->categories() as $category=>$area) {
            if ($plan) {
                $label = self::TITLES[$category] ?? 'Other requirements';
                $methods = array_unique(array_column($area, 'method'));
                $detail = $methods ? self::e(implode(', ', $methods)) : 'No requirements selected';
            } else {
                $label = self::e($category);
                $detail = $area ? self::counts($area) : 'No requirements in scope';
            }
            $rows[] = [$label, $detail, self::e($docs[$category] ?? $docs['RTM'])];
        }
        return $plan
            ? self::table(['Area'=>27,'Verification methods'=>32,'Reference'=>41], $rows, 'compact')
            : self::table(['Area'=>11,'Requirement results'=>45,'Report reference'=>44], $rows, 'compact trace');
    }

    /** Index the linked evidence once per requirement, retaining missing checks and original order. */
    private function mapping(array $row): string
    {
        $id = $row['id'];
        if (isset($this->mappings[$id])) return $this->mappings[$id];
        $sources = [];
        foreach ($row['evidence'] as $e) {
            $check = $e['scoped_id'];
            foreach ($this->packet['runs'] as $i=>$run) {
                if ($e['run_id'] === $run['id'] && isset($run['rows'][$check])) $sources[$check][] = 'E'.($i+1);
            }
        }
        $ids = [];
        foreach ($row['checks'] as $check) {
            $ids[] = self::e($check).' · '.(isset($sources[$check]) ? implode(', ', $sources[$check]) : 'Missing');
        }
        foreach ($row['procedures'] as $procedure) $ids[] = self::e($procedure);
        if ($row['references']) $ids[] = '<b>Ref.</b> '.self::e(implode(', ', $row['references']));
        $ids[] = '<span class="muted">'.self::e($row['method']).'</span>';
        return $this->mappings[$id] = implode('<br>', $ids);
    }

    private static function actual(array $row): string
    {
        return ($row['local']['state'] ?? '') === 'Historical' ? 'Historical result · '.$row['actual'] : $row['actual'];
    }

    /** Read the frozen procedures even if the site's library has no local OQ mappings. */
    private function functionalTests(string $view): string
    {
        $p=$this->packet;
        $groups=$this->groups ??= Packet::testGroups($p['runs']);
        if (!$groups) return '';
        $first=reset($groups);
        $source=reset($first)['document_id'];
        $html='<h2>Logic and functional tests</h2><p class="note"><b>Source</b> '.self::e($source)
            .'<br>Each check exercises the named function or rule with fixed synthetic inputs. Institutional requirements are counted separately.</p>';
        $summary=[];
        $baseline=$view==='CHG' && $p['baseline'] && ($p['runs'][0]['kind']??'')==='profile'
            ? Packet::testGroups([$p['baseline']]) : [];
        foreach ($groups as $name=>$tests) {
            if ($view!=='OQ') {
                $row=[self::e($name),self::e(implode(', ',array_keys($tests)))];
                if ($baseline) {
                    $prior=array_intersect_key($baseline[$name]??[], $tests);
                    $row[]=self::counts($prior,'display_status');
                }
                $row[]=self::counts($tests,'display_status');
                $summary[]=$row;
                continue;
            }
            $rows=[];
            foreach ($tests as $id=>$test) {
                $expected=self::e($test['expected']);
                $actual=self::e($test['actual']);
                if ($name==='Branching logic') {
                    $expected=str_replace(', QA-', '<br>QA-', $expected);
                    $actual=str_replace([', QA-', ' · QA-'], '<br>QA-', $actual);
                }
                $rows[]=[
                    '<b>'.self::e($test['test_name']).'</b><br>'.self::e($id).' · r'.self::e($test['check_revision'])
                        .'<br>'.self::e($test['test_procedure']),
                    $expected,
                    self::status($test['display_status']).'<br>'.$actual,
                ];
            }
            $html.='<section class="test-group"><h3>'.self::e($name).'</h3>'
                .($name==='Branching logic'?'<p class="note">Larissa evaluates the synthetic dictionary rules in PHP. Show and hide are the calculated visibility decisions.</p>':'')
                .self::table(['Test and method'=>34,'Expected'=>34,'Result'=>32],$rows,'compact trace').'</section>';
        }
        if (!$summary) return $html;
        $columns=$baseline ? ['Test group'=>23,'Current checks'=>37,'Baseline¹'=>20,'Current'=>20]
            : ['Test group'=>27,'Check IDs'=>49,'Current'=>24];
        return $html.self::table($columns,$summary,'compact trace')
            .($baseline?'<p class="note">¹ Baseline counts include matching check IDs. See the technical comparison for changes in scope, library or expectations.</p>':'');
    }

    private function qualification(string $code): string
    {
        $area = $this->categories()[$code];
        $tests = $code==='OQ' ? $this->functionalTests('OQ') : '';
        if ($this->systemOnly && $code==='IQ') {
            $readings=[];
            foreach ($this->packet['runs'] as $run) {
                if ($run['kind']!=='profile') continue;
                foreach ($run['rows'] as $id=>$e) {
                    if (empty($e['installation'])) continue;
                    $readings[]=['<b>'.self::e($e['check_name']??$id).'</b><br>'.self::e($id).'<br>'.self::e($e['verification_method']),
                        self::e($e['expected']),self::status($e['display_status']).'<br>'.self::e($e['actual']),self::e($e['limitations'])];
                }
            }
            return '<h2>Installation and runtime evidence</h2><p>These readings describe the primary profile. Local installation acceptance remains with the institution.</p>'
                .self::table(['Check / method'=>24,'Target'=>23,'Result / reading'=>25,'Limitations'=>28],$readings,'compact trace').$this->review();
        }
        $html = match ($code) {
            'IQ'=>'',
            'OQ'=>$tests ?: '<aside><b>Operational evidence required.</b> Configuration observations cannot establish authentication, roles, audit, signature, survey, API or service behavior. Review the local execution record.</aside>',
            'PQ'=>'<aside><b>Local workflow evidence required.</b> The workflow owner defines the representative scenario and acceptance criteria. Larissa executes no project procedures and accesses no research records.</aside>'
                .'<h2>Intended use</h2><p>'.self::input($this->plan['intended_use']).'</p>',
        };
        if (!$area && $tests) return $html.$this->review();
        if (!$area) return $html.'<p>No '.$code.' requirements in this scope. Qualification cannot be established.</p>'.$this->review();
        if ($code !== 'IQ') $html .= '<h2>Procedures and acceptance criteria</h2>';
        $html .= '<p>'.self::counts($area).'</p>';
        $rows = [];
        foreach ($area as $r) {
            $expected = self::e($r['criteria']);
            if ($r['expected'] !== $r['criteria']) $expected .= self::fields(['Expected'=>$r['expected']]);
            $result = self::status($r['status']).'<br>'.self::e(self::actual($r)).self::fields(['Date'=>$r['manual_date']]);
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
        return $html.$this->localEvidence($area).$this->deviations($area).$this->review();
    }

    /** Scope and high-risk work belong on the first page, even for a passing subset. */
    private function priorities(bool $cover=false): string
    {
        $review=$this->packet['review']??null;
        if (!$review) return '';
        $parts=[];
        foreach (['high'=>'High risk unresolved','owners'=>'Unassigned','outside'=>'Outside selection'] as $key=>$label) {
            $ids=$review[$key];
            if (!$ids) continue;
            $list=implode(', ',array_slice($ids,0,3));
            if (count($ids)>3) $list.=' and '.(count($ids)-3).' more';
            $parts[]='<b>'.$label.'</b> '.self::e($list);
        }
        $parts[]=($cover ? '<b>Technical findings</b> '.count($this->packet['findings']['technical']).' &nbsp; · &nbsp; ' : '')
            .($this->packet['previous_library']==='' ? 'Earlier findings not assessed. No prior revision selected.'
                : '<b>Earlier findings</b> '.count($review['prior_issues']));
        return '<p class="note">'.implode('<br>',$parts).'</p>';
    }

    private function reviewItems(): string
    {
        if (!isset($this->packet['review'])) return '';
        $rows=[];
        foreach ($this->packet['review']['items'] as $item) {
            $rows[]=['<b>'.self::e($item['item']).'</b>',
                self::e(implode(', ', $item['requirements']) ?: $item['area']),self::e($item['action'])];
        }
        if (!$rows) return '';
        return '<h2>Review priorities</h2>'.self::table(['Review point'=>30,'Scope'=>27,'Follow-up'=>43],$rows,'compact trace');
    }

    /** A comparison of two revisions cannot establish intervening history or approval. */
    private function history(): string
    {
        $p=$this->packet;
        if (empty($p['review']['prior_issues'])) return '';
        $rows=[];
        foreach ($p['review']['prior_issues'] as $id=>$prior) {
            $current=$p['rows'][$id];
            $state=$current['local']['state']??'';
            $rows[]=[
                '<b>'.self::e($id).'</b>'.self::fields(['Deviation'=>$prior['deviation'],'Exception'=>$prior['exception'],
                    'Owner'=>$prior['owner'],'Action'=>$prior['remediation'],'Retest'=>$prior['retest']]),
                self::status($prior['manual_status']).' '.self::e($prior['manual_date']).self::fields([
                    'Outcome'=>$prior['manual_actual'],'Tester'=>$prior['tester'],'Procedure'=>implode(', ',$prior['procedures']),
                    'Evidence'=>implode(', ',$prior['references'])]),
                self::status($current['status']).' '.self::e($current['manual_date']).self::fields([
                    'Basis'=>$state,'Outcome'=>self::actual($current),'Tester'=>$current['local']['tester']??'',
                    'Action'=>$current['remediation'],'Retest'=>$current['retest'],'Evidence'=>implode(', ',$current['references'])]),
                self::e($prior['assessment'])
            ];
        }
        return '<h2>Earlier findings and follow-up</h2><p class="note">Requirements revision '
            .self::e($p['previous_library']).' → '.self::e($p['library']['id'])
            .'. Only these two revisions are compared. Check intervening records and the external disposition.</p>'
            .self::table(['Earlier issue'=>21,'Earlier local result'=>26,'Current assessment'=>30,'Review needed'=>23],$rows,'compact trace');
    }

    private function recordChanges(): string
    {
        $review=$this->packet['review']??null;
        if (!$review) return '';
        $out='';
        foreach (['plan_changes'=>'Plan changes','reference_changes'=>'Evidence reference changes'] as $key=>$title) {
            $rows=[];
            foreach ($review[$key] as $id=>$change) {
                $from=$change['from']; $to=$change['to'];
                $rows[]=[self::e(isset($change['label']) ? ucfirst($change['label']) : $id),
                    self::e((is_array($from)?implode(', ',$from):$from) ?: 'None recorded'),
                    self::e((is_array($to)?implode(', ',$to):$to) ?: 'None recorded')];
            }
            if ($rows) $out.='<h3>'.$title.'</h3>'.self::table([
                ($key==='plan_changes'?'Plan field':'Requirement')=>24,'Earlier revision'=>38,'Current revision'=>38
            ],$rows,'compact trace');
        }
        return $out;
    }

    private function coverage(): string
    {
        if ($this->systemOnly) return '<p class="note">System evidence only. This packet has no local requirements against which to assess coverage.</p>';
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

    private function openRequirements(): array
    {
        $open = $this->packet['findings']['requirements'] ?? null;
        return $open === null ? $this->rows : array_intersect_key($this->rows, array_flip($open));
    }

    private function matrix(): string
    {
        $html = $this->coverage();
        if ($this->systemOnly) {
            $facts=[];
            foreach ($this->packet['runs'] as $run) {
                foreach ($run['rows'] as $e) $facts[$e['fact']][] = self::e($e['scoped_id']).' · '.self::status($e['display_status']);
            }
            $shared=[];
            foreach ($facts as $fact=>$readings) {
                if (count($readings)>1) $shared[]=[self::e($fact),implode('<br>',$readings)];
            }
            return $html.'<h2>Repeated technical facts</h2><p>Each row links the different checks that refer to the same fact. The evidence appendix contains the individual results.</p>'
                .self::table(['Fact'=>42,'Source checks and results'=>58],$shared,'compact trace').$this->review();
        }
        if (!$this->rows) return $html.'<p>No requirements selected. Define the scope before evaluating coverage.</p>'.$this->review();
        $rows = [];
        $compactSample=$this->packet['example'] && (!isset($this->packet['review']) || $this->packet['library']['example']);
        foreach ($this->rows as $r) {
            $identity=self::e($r['id'].' / '.$r['category']).($r['applicability'] === 'Applicable' ? '' : '<br>'.self::e($r['applicability']));
            $criterion = self::e($r['criteria']);
            $result = self::status($r['status']);
            if (!$compactSample) {
                $criterion = '<b>'.self::e($r['title']).'</b><br>'.$criterion
                    .self::fields(['Description'=>$r['description'],'Source'=>$r['source'],'Reference'=>$r['reference']]);
                if (isset($this->packet['review'])) {
                    $identity.='<br>'.self::e($r['review']);
                    if ($r['local']) $identity.='<br><b>'.self::e($r['local']['state']).'</b>';
                    $result.=self::fields(['Actual'=>self::actual($r),'Date'=>$r['manual_date']]);
                } else {
                    $result .= self::fields(['Actual'=>self::actual($r),'Date'=>$r['manual_date'],'Review'=>$r['review']]);
                }
                if ($r['category']==='Other') {
                    $criterion .= self::fields(['Expected'=>$r['expected'],'Procedure'=>$r['procedure'],'Limits'=>$r['limitations']]);
                }
            }
            $rows[] = [$identity, $criterion, $this->mapping($r), $result];
        }
        $columns=isset($this->packet['review']) && !$compactSample
            ? ['Req. / area'=>15,'Acceptance criterion'=>35,'Evidence ID / method'=>24,'Result'=>26]
            : ['Req. / area'=>14,'Acceptance criterion'=>41,'Evidence ID / method'=>29,'Result'=>16];
        return $html.self::table($columns, $rows, 'compact trace')
            .'<h2>Outstanding evidence</h2>'.$this->gaps($this->rows)
            .(isset($this->packet['review']) ? '<p class="note">Procedure IDs alone cannot verify a workflow. Coverage cannot establish compliance.</p>'
                : '<p class="note">Procedure IDs indicate planned activities. Only retained results support verification. Coverage does not establish compliance.</p>')
            .($compactSample ? '' : $this->review());
    }

    /** Equal risk descriptions share a line while keeping each requirement and result visible. */
    private function riskGroups(): array
    {
        $groups = [];
        foreach ($this->rows as $row) {
            if ($row['applicability'] === 'Not Applicable') continue;
            $key = json_encode([$row['risk'], $row['rationale'], $row['impact'], $row['mitigation'], $row['remaining'], $row['owner'] ?? ''], JSON_THROW_ON_ERROR);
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
                implode('<br>', $results), self::input($r['mitigation']).self::fields(['Owner'=>$r['owner'] ?? ''])
                    .'<div><b>Next</b> '.self::input($r['remaining']).'</div>'];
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
            if ($issue || $response) $actions[] = [
                self::e($r['id']), $issue ?: (isset($this->packet['review'])?'No current deviation or exception recorded':'No issue entered'),
                self::fields(['Owner'=>isset($this->packet['review']) ? ($r['owner'] ?: 'Unassigned') : ($r['owner'] ?? '')]).($response ?: 'Follow-up needed'),
            ];
        }
        return $actions ? '<h2>Deviations and exceptions</h2>'.self::table(['Req.'=>14,'Finding'=>43,'Follow-up'=>43], $actions) : '';
    }

    /** Show the retained outcome separately from the assessment for the selected change. */
    private function localEvidence(array $rows): string
    {
        $records = [];
        foreach ($rows as $r) {
            $local = $r['local'] ?? [];
            if (!$local) continue;
            $source = $local['original_cycle'] === '' ? 'Original context unavailable' : self::fields([
                'Change'=>$local['original_change'] ?: 'Unrecorded', 'Scope'=>$local['original_scope'],
                'REDCap'=>$local['original_release'] ?: 'Unrecorded', 'Cycle'=>$local['original_cycle'],
                'Baseline'=>($local['original_baseline'] ?? '') ?: 'None selected',
                'Baseline date'=>$local['original_baseline_date'] ?? '',
            ]);
            $source .= self::fields(['Source revision'=>$local['source_revision']]);
            $decision = '<b>'.self::e($local['state']).'</b>';
            if ($local['state'] === 'Historical') {
                $decision .= $r['manual_status'] === 'Pass' ? ' · Prior evidence only. Retest or document eligible reuse.'
                    : ' · Prior finding. Review impact and retest.';
            } elseif ($local['state'] === 'Reused') {
                $decision .= self::fields([
                    'Reviewer'=>$local['reviewer'], 'Reviewed'=>$local['reviewed_on'],
                    'Decision reference'=>$local['decision_ref'], 'Decision revision'=>$local['decision_revision'],
                    'Rationale'=>$local['reason'],
                ]);
            } elseif ($local['state'] === 'Retested') {
                $decision .= self::fields(['Retest'=>$r['retest']]);
            }
            $records[] = [
                '<b>'.self::e($r['id']).'</b><br>'.self::status($r['status']).'<br>'.self::e($r['method']),
                self::e($r['manual_date'].' · '.$r['manual_status']).self::fields([
                    'Expected'=>$r['expected'], 'Result'=>$r['manual_actual'], 'Tester'=>$local['tester'] ?: 'Unrecorded',
                    'Procedure'=>implode(', ', $r['procedures']), 'Evidence'=>implode(', ', $r['references']),
                ]),
                $source,
                $decision,
            ];
        }
        if (!$records) return '';
        $context = $this->packet['context'];
        return '<h2>Manual and documentary evidence</h2><p class="note" style="break-after:avoid"><b>Current change</b> '
            .self::input($context['change_reference']).' · <b>Cycle</b> '.self::e($context['cycle_id'] ?: 'Unrecorded')
            .($context['baseline'] === '' ? '' : ' · <b>Baseline</b> '.self::e($context['baseline'].' · '.($context['baseline_date'] ?: 'Unavailable')))
            .'<br>Only the current assessment counts toward coverage. Evidence reuse requires local review.</p>'
            .self::table(['Current assessment'=>19,'Recorded outcome'=>28,'Original context'=>26,'Evidence decision'=>27], $records, 'compact trace');
    }

    /** Selected run findings include unmapped checks and scopes outside the primary comparison. */
    private function technicalFindings(bool $details): string
    {
        $findings = $this->packet['findings'] ?? null;
        if (!$findings) return '';
        $html = '';
        foreach ($findings['comparison_gaps'] as $gap) {
            $html .= '<p class="gap unverified"><b>Comparison limit</b> '.self::e($gap).'</p>';
        }
        foreach ($findings['technical'] as $e) {
            $mapped = $e['requirements'] ? implode(', ', $e['requirements']) : 'Unmapped';
            $html .= '<p class="gap" style="break-inside:avoid"><b>'.($e['primary'] ? 'Primary' : 'Secondary').' finding</b> · '
                .self::e($e['scoped_id']).(isset($e['check_name']) ? ' · '.self::e($e['check_name']) : '')
                .' · '.self::status($e['display_status']).($this->systemOnly ? '' : ' · '.self::e($mapped));
            if ($details) {
                $html .= '<br>Run '.self::e($e['run_id']).' · '.self::e($e['document_id'])
                    .'<br><b>Expected</b> '.self::e($e['expected']).' · <b>Actual</b> '.self::e($e['actual'])
                    .($e['limitations'] === '' ? '' : '<br><b>Limit</b> '.self::e($e['limitations']));
            }
            $html .= '</p>';
        }
        return $html;
    }

    private function headline(bool $explain=false): string
    {
        [$title, $detail] = match (true) {
            $this->summary['incomplete'] => ['Validation evidence remains incomplete.',
                'Confirm the applicable scope and obtain the outstanding evidence before drawing a validation conclusion.'],
            !empty($this->packet['review']['items']) => ['Selected criteria supported. Review items remain.',
                'Confirm the scope and check the evidence below before drawing a conclusion.'],
            default => ['Institutional review required.',
                'All applicable criteria in this scope have supporting results. Review completeness, risks and limitations before making a decision.'],
        };
        return '<b>'.$title.'</b>'.($explain ? ' '.$detail : '');
    }

    /** The summary and change report use exactly the same recorded follow-up. */
    private function followUp(): string
    {
        return $this->followUp ??= $this->localEvidence($this->rows).$this->history()
            .($this->deviations($this->rows) ?: '<p class="note">No deviations or exceptions recorded in this scope.</p>');
    }

    private function summaryReport(): string
    {
        $s = $this->summary;
        $html = '<aside>'.$this->headline(true).'</aside>'.$this->capture().$this->coverage().$this->changeSummary()
            .($this->systemOnly ? '' : $this->reviewItems())
            .'<h2>Activities and verification results</h2>';
        foreach ($this->packet['runs'] as $i=>$run) {
            $html .= '<p><b>E'.($i+1).' · '.self::e($run['profile']).'</b> &nbsp;'.self::counts($run['rows'], 'display_status').'</p>';
        }
        if ($this->systemOnly) {
            return $html.$this->functionalTests('VSR').'<h2>Technical findings</h2>'.$this->technicalFindings(false)
                .'<p class="note">Review the installation and functional evidence in '.self::e($this->packet['documents']['IQ'])
                .' and '.self::e($this->packet['documents']['OQ']).'. Local requirements, risk decisions and validation approval remain with the institution.</p>'
                .$this->review(true);
        }
        $html .= '<p class="note">'.(int)$s['facts'].(isset($this->packet['review']) && $s['facts']===1 ? ' distinct technical fact' : ' distinct technical facts')
            .' linked. Repeated observations do not increase coverage.</p>'
            .$this->functionalTests('VSR').$this->technicalFindings(false);
        $html .= $this->qualificationIndex(false)
            .'<h2>Outstanding evidence</h2>'.($s['applicable'] ? $this->gaps($this->openRequirements()) : '<p>No applicable criteria. Confirm requirements and scope.</p>')
            .$this->followUp().'<h2>Remaining risks</h2>';
        $risks = [];
        foreach ($this->riskGroups() as $group) {
            $r = $group[0];
            $risks[] = '<b>'.self::e(implode(', ',array_column($group,'id'))).' · '.self::e($r['risk']).'</b> '
                .self::input($r['remaining'] ?: $r['impact'])
                .(empty($r['owner']) ? '' : ' · <b>Owner</b> '.self::e($r['owner']));
        }
        return $html.'<p class="note">'.($risks ? implode('<br>', $risks) : 'Institutional assessment needed.')
            .'</p><p class="note">Review ratings and actions in '.self::e($this->packet['documents']['RISK']).'.'
            .(isset($this->packet['findings']) ? ' See mappings in '.self::e($this->packet['documents']['RTM']).'.' : '').'</p>'
            .$this->review(true);
    }

    private static function snapshot(array $run): string
    {
        return self::e($run['profile'].' · '.$run['document_id']).'<br>Run '.self::e($run['id']).' · '.self::date($run['started_utc'])
            .'<br>'.self::e('REDCap '.$run['redcap_version'].' · Larissa '.$run['module_version'].' · library '.$run['library_version']);
    }

    private function changeControls(): string
    {
        $rows = [];
        $missing = [];
        foreach (['justification'=>'Justification','implementation'=>'Implementation','rollback'=>'Rollback',
            'authorization_ref'=>'Authorization reference','closure_ref'=>'Closure reference'] as $key=>$label) {
            $value = $this->plan[$key] ?? '';
            if ($value === '') $missing[] = $label;
            else $rows[] = [$label, self::e($value)];
        }
        if ($missing) $rows[] = ['Institutional input needed', '<em>'.implode(' · ', $missing).'</em>'];
        return self::table(['Control'=>27,'Local plan and external records'=>73], $rows, 'compact trace');
    }

    /** Scope includes local procedures and missing evidence even when no technical change was found. */
    private function changeFollowUp(): string
    {
        $p = $this->packet;
        if ($this->systemOnly) {
            return '<h2>Impact and follow-up verification</h2>'.$this->coverage()
                .'<p>Review the changed readings and the open findings. Repeat affected checks after remediation and compare them with the retained baseline. Record impact, approval and closure in the institutional change record.</p>'
                .$this->review();
        }
        $html = '<section class="review"><h2>Impact and follow-up verification</h2><p><b>Change</b> '
            .self::input($this->plan['change_reference']).' · '.self::e($p['documents']['CHG']).'</p>'.$this->coverage().'</section>'.$this->reviewItems();
        $requirements = $this->openRequirements();
        $open = [];
        foreach ($requirements as $id=>$r) {
            $open[] = [
                '<b>'.self::e($id.' · '.$r['category']).'</b><br>'.self::status($r['status']).'<br>'.self::e($r['criteria']),
                $this->mapping($r).self::fields(['Actual'=>self::actual($r)]),
                '<b>'.self::e($r['risk']).'</b><br>'.self::input($r['impact']),
                '<b>Owner</b> '.($r['owner'] === '' ? '<em>Unassigned</em>' : self::e($r['owner']))
                    .'<div><b>Next</b> '.self::input($r['remaining']).'</div>',
            ];
        }
        if ($open) {
            $html .= '<h3>Unresolved requirements</h3>'
                .self::table(['Requirement / criterion'=>25,'Evidence / result'=>26,'Risk / impact'=>22,'Responsible role / action'=>27], $open, 'compact trace')
                .$this->gaps($requirements);
        } elseif (!$this->summary['applicable']) {
            $html .= '<p>No applicable criteria. Confirm requirements and scope.</p>';
        }
        return $html.$this->followUp()
            .'<p class="note">Review the criteria in '.self::e($p['documents']['RTM']).'. Record impact, authorization and closure in the institutional change record.</p>'
            .$this->review();
    }

    private function changes(): string
    {
        $p = $this->packet;
        $original = $p['runs'][0]['baseline'] ?? '';
        $missing = $original === '' ? 'No baseline selected' : 'Original baseline unavailable · '.self::e($original);
        $html = '';
        if ($this->systemOnly) {
            $html.='<aside>'.$this->headline().'<br>Current technical findings across all scopes <b>'.count($p['findings']['technical']).'</b></aside>';
        } elseif (isset($p['findings'])) {
            $html .= '<aside>'.$this->headline().'<br>Unresolved requirements <b>'.(int)$this->summary['unresolved']
                .'</b> · Current technical findings <b>'.count($p['findings']['technical']).'</b> · Counts can overlap.'.$this->priorities().'</aside>';
        }
        $definition=[];
        if (!$this->systemOnly) $definition[]=['Local reference', self::input($this->plan['change_reference'])];
        $definition[]=['Baseline', $p['baseline'] ? self::snapshot($p['baseline']) : $missing];
        $definition[]=['Comparison', $p['runs'] ? self::snapshot($p['runs'][0]) : 'No comparison run selected'];
        if (!$this->systemOnly) $definition[]=['Scope', self::input($this->plan['change_scope'])];
        $html .= $this->capture().$this->changeSummary().'<h2>Change definition</h2>'
            .self::table(['Field'=>23,'Change record'=>77],$definition,'compact');
        if (isset($p['findings']) && !$this->systemOnly) $html .= $this->changeControls();
        $html .= $this->functionalTests('CHG');
        $rows = [];
        $unchanged = [];
        $persistent = [];
        $changes=$p['changes'];
        if (isset($p['analysis'])) {
            $order=array_flip(array_keys($p['analysis']['counts']));
            usort($changes,static fn($a,$b)=>$order[$a['group']] <=> $order[$b['group']]);
        }
        foreach ($changes as $change) {
            $ids = $change['requirements'];
            if (($change['group']??'')==='persistent') {
                $persistent[]=$change['scoped_id'];
                continue;
            }
            if (($change['group']??'')==='unchanged' || ($change['comparison'] === 'Unchanged' && $change['previous'] === $change['actual']
                && $change['previous_status'] === $change['status'] && $change['previous_expected'] === $change['expected']
                && in_array($change['status'], ['Pass','Observed','Not Applicable'], true))) {
                $unchanged[] = $change['scoped_id'];
                continue;
            }
            $rows[] = [self::e($change['scoped_id']).(isset($change['check_name'])?'<br>'.self::e($change['check_name']):'')
                .($this->systemOnly ? '' : '<br>'.($ids ? self::e(implode(', ', $ids)) : 'Unmapped')),
                self::e($change['previous_expected'].' / '.$change['previous']).'<br>'.self::status($change['previous_status']),
                self::e($change['expected'].' / '.$change['actual']).'<br>'.self::status($change['status']),
                self::e($change['comparison']).(empty($change['follow_up']) ? '' : '<br>'.self::e($change['follow_up']))];
        }
        $html .= '<h2>Technical observations and potential regressions</h2>'
            .($rows ? self::table(['Check / req.'=>22,'Prior target / actual'=>27,'Current target / actual'=>27,'Interpretation'=>24], $rows, 'compact')
                : ($unchanged || $persistent || isset($p['analysis']) ? '' : '<p>No technical comparison available. A matching baseline and comparison run are required.</p>'))
            .($persistent ? '<p class="note"><b>Unresolved in both</b> '.self::e(implode(', ',$persistent)).'. Review the outstanding findings below and retest.</p>' : '')
            .($unchanged ? '<p class="note"><b>Unchanged</b> '.self::e(implode(', ', $unchanged)).'</p>' : '')
            .$this->technicalFindings(true);
        if ($this->systemOnly) return $html.$this->changeFollowUp();
        $html.='<h2>Institutional criteria and mappings</h2>';
        if ($p['previous_library'] === '') {
            $html .= '<p>No previous requirements revision selected. Changes to local criteria have not been evaluated.</p>';
        } else {
            $html .= '<p>Compared with '.self::e($p['previous_library']).'.</p>';
            foreach ($p['criteria_changes'] as $change) $html .= '<p class="note">'.self::e($change).'</p>';
            if (!$p['criteria_changes']) $html .= '<p>No changes in the compared fields.</p>';
            $html.=$this->recordChanges();
        }
        if (isset($p['findings'])) {
            return $html.'<p class="note">Only the primary run is compared with the baseline. An expectation change can alter a result without a regression. Investigate unresolved readings, including unmapped findings. Recheck affected workflows and rollback readiness.</p>'
                .$this->changeFollowUp();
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
                $rows[] = ['<b>'.self::e($e['scoped_id']).'</b>'.(isset($e['check_name']) ? '<br>'.self::e($e['check_name']) : '')
                    .'<br>'.self::e($e['requirement_key']).'<br>'.self::date($e['executed_utc']),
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
