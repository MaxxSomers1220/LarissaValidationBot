<?php
declare(strict_types=1);

namespace RigbysCloud\LarissaExternalModule\Validation;

/** Control Center views. All evidence comes from the supplied state. No execution or persistence. */
final class Workspace
{
    private const DOCUMENTS = ['ALL'=>'Complete validation packet'] + Printer::TITLES;
    private const KINDS = ['review'=>'Dashboard', 'profile'=>'Verification profile', 'self'=>'Module self-verification'];
    private const PLAN_LABELS = [
        'scope'=>'Scope title', 'intended_use'=>'Purpose and intended use', 'responsibilities'=>'Responsibilities by role',
        'strategy'=>'Qualification strategy', 'acceptance'=>'Acceptance criteria', 'maintenance'=>'Maintenance and revalidation',
        'retention'=>'Evidence retention', 'change_control'=>'Change control',
        'change_reference'=>'Local change reference', 'justification'=>'Reason for the change',
        'change_scope'=>'Change scope and impact', 'implementation'=>'Implementation plan and evidence',
        'rollback'=>'Rollback plan and recovery evidence', 'review'=>'Review and follow-up',
        'disposition'=>'Proposed disposition', 'authorization_ref'=>'External authorization record ID',
        'closure_ref'=>'External closure record ID',
    ];
    private const RESULTS = ['Observed','Pass','Warning','Fail','Error','Not Verified','Not Applicable','Not Run'];

    private array $library;
    private array $packet;
    private bool $example;
    private bool $editable;
    private bool $reports;
    private array $selection;
    private array $evidenceDetails = [];

    private function __construct(private array $state)
    {
        $this->library = $state['library'];
        $this->packet = $state['packet'];
        $this->reports = $state['page'] === 'reports';
        $this->example = $this->library['example'];
        $this->editable = $state['configured'] && !$this->example && $this->library['id'] === $state['latest'];
        $this->selection = [
            'site'=>$state['site'],
            'library_id'=>$this->example ? 'example' : $this->library['id'],
            'scope'=>$this->packet['scope'],
            'category'=>$this->packet['category'],
            'previous_library'=>$this->packet['previous_library'],
            'baseline'=>$this->packet['baseline'] ? self::runKey($this->packet['baseline']) : '',
            'primary'=>$this->packet['runs'][0]['kind'] ?? '',
            'runs[]'=>array_map([self::class,'runKey'], $this->packet['runs']),
        ];
    }

    public static function render(array $state): string
    {
        return (new self($state))->page();
    }

    private static function h(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function runKey(array $run): string
    {
        return $run['kind'].'/'.$run['id'];
    }

    private static function date(string $utc): string
    {
        return str_replace('T', ' ', substr($utc, 0, 16)).' UTC';
    }

    /** Null suppresses a carried field when a visible input takes its place. */
    private function form(string $action, array $fields = [], string $page = ''): string
    {
        $url = $this->state['urls'][$page ?: $this->state['page']];
        $data = ['redcap_csrf_token'=>$this->state['csrf']] + $fields + $this->selection;
        if ($action !== '') $data['action'] = $action;
        $out = '<form method="post" autocomplete="off" action="'.self::h($url).'">';
        foreach ($data as $key=>$value) {
            foreach ((array)$value as $item) {
                $out .= '<input type="hidden" name="'.self::h($key).'" value="'.self::h((string)$item).'">';
            }
        }
        return $out;
    }

    private static function choice(string $name, string $label, array $options, string $value): string
    {
        $out = '<label>'.self::h($label).'<select name="'.self::h($name).'">';
        foreach ($options as $id=>$text) {
            $out .= '<option value="'.self::h((string)$id).'"'.((string)$id === $value ? ' selected' : '').'>'
                .self::h((string)$text).'</option>';
        }
        return $out.'</select></label>';
    }

    private static function choices(array $list): array
    {
        return array_combine($list, $list);
    }

    private static function field(string $name, string $label, string $value, int $max = Library::TEXT_LIMIT,
        string $type = 'textarea', string $attrs = ''): string
    {
        $props = ' name="'.self::h($name).'" maxlength="'.$max.'" '.$attrs;
        $control = $type === 'textarea'
            ? '<textarea rows="3"'.$props.'>'.self::h($value).'</textarea>'
            : '<input type="'.$type.'"'.$props.' value="'.self::h($value).'">';
        return '<label>'.self::h($label).$control.'</label>';
    }

    private function page(): string
    {
        $urls = $this->state['urls'];
        $title = $this->reports ? 'Validation Reports' : 'Validation Requirements';
        $out = '<link rel="stylesheet" href="'.self::h($urls['css']).'">'
            .'<section id="larissa-v" aria-labelledby="lv-heading"><header>'
            .'<div class="lv-bar"><span><b>LARISSA</b> &nbsp; Rigby’s Cloud</span><span>Control Center</span></div>'
            .'<div class="lv-row"><h1 id="lv-heading">'.$title.'</h1><strong>'.self::h($this->state['site']).'</strong></div>'
            .'<nav aria-label="Validation workspace"><a href="'.self::h($urls['dashboard']).'">Dashboard</a>'
            .'<a href="'.self::h($urls['profiles']).'">Verification profiles</a>';
        foreach (['requirements'=>'Requirements','reports'=>'Reports'] as $page=>$label) {
            $out .= $this->state['page'] === $page
                ? '<span aria-current="page">'.$label.'</span>'
                : $this->form('view', [], $page).'<button class="lv-link">'.$label.'</button></form>';
        }
        $out .= '</nav></header>';
        if ($this->state['message'] !== '') {
            $out .= '<p class="lv-notice" role="'.($this->state['error']?'alert':'status').'">'
                .self::h($this->state['message']).'</p>';
        }
        if (!empty($this->state['archive_only'])) return $out.$this->archive().'</section>';
        if ($this->reports && !$this->example && $this->state['configured']) {
            $out .= '<p class="lv-notice">For the latest system packet or change report, open the '
                .'<a href="'.self::h($urls['dashboard']).'">verification dashboard</a>. '
                .'Use the options below for custom scopes, individual documents and older revisions.</p>';
        }
        if ($this->example) {
            $out .= '<p class="lv-caution"><b>Illustrative template only.</b> These 15 examples are unapproved and read-only. '
                .'Reports use the fictional DEV / DemoLab scenario without host evidence. Return to the local library to create requirements.</p>';
        } elseif (!$this->state['configured']) {
            $out .= '<p class="lv-caution"><b>Identify this installation.</b> Set an environment and a non-sensitive instance alias '
                .'in the module’s system settings, then reopen this page. Until then, only the example template is available.</p>';
        } elseif (!$this->editable) {
            $out .= '<p class="lv-caution">You are viewing a retained revision. Switch to the latest local library to edit.</p>';
        }
        if ($this->state['editing'] !== null && $this->editable) {
            $out .= $this->editor($this->state['editing']);
        } else {
            $out .= $this->revisions();
            if ($this->state['configured'] || $this->example) {
                if (!$this->reports && $this->editable) {
                    $out .= $this->plan();
                }
                if (!$this->example) $out .= $this->selectionForm();
                $out .= $this->summary();
                $out .= $this->reports ? $this->reportsView() : $this->requirements();
            }
        }
        return $out.'<footer>Technical evidence for institutional review. This workspace does not run verification checks, '
            .'grant approvals or authorize release.</footer></section>';
    }

    private function revisionList(bool $earlier=false): array
    {
        $list = [];
        foreach ($this->state['libraries'] as $info) {
            if ($earlier && $info['revision'] >= $this->library['revision']) continue;
            $list[$info['id']] = 'Rev. '.$info['revision'].($info['id'] === $this->state['latest'] ? ' · latest' : '')
                .' · '.self::date($info['created']).($info['scope'] !== '' ? ' · '.$info['scope'] : '');
        }
        return $list;
    }

    private function revisions(): string
    {
        $options = $this->revisionList();
        if (!$options) $options[''] = 'Local library · no saved revision';
        $options['example'] = 'Example template · 15 illustrative requirements';
        $switch = [
            'library_id'=>null, 'scope'=>'', 'category'=>'All', 'runs[]'=>[], 'baseline'=>'', 'primary'=>'', 'previous_library'=>''
        ];
        $out = '<section class="lv-card">'.$this->form('view', $switch).'<div class="lv-pick">'
            .self::choice('library_id', 'Requirements library', $options, $this->selection['library_id'])
            .'<button>Open library</button></div></form>';
        if ($this->state['configured'] && $this->state['libraries']) {
            $out .= '<details><summary>Find an earlier library revision by ID</summary>'
                .$this->form('view', $switch).'<div class="lv-pick">'
                .self::field('library_id','Revision ID (24 characters)', '', 24, 'text','required minlength="24" pattern="[a-f0-9]{24}"')
                .'<button>Open revision</button></div></form></details>';
        }
        if (!$this->example && $this->library['id'] !== '') {
            $out .= '<p class="lv-muted">Revision ID <code>'.self::h($this->library['id']).'</code> · '
                .count($this->library['requirements']).' local requirements</p>';
        }
        if ($this->editable && !$this->reports) {
            $out .= '<div class="lv-row"><p>Each save creates a new library revision. Earlier revisions keep their original criteria.</p>';
            if (count($this->library['requirements']) < Library::MAX_REQUIREMENTS) {
                $out .= $this->form('edit', ['original'=>'']).'<button class="lv-primary">Add requirement</button></form>';
            }
            $out .= '</div>';
        }
        return $out.'</section>';
    }

    private function selectionForm(): string
    {
        $selected = [];
        $options = $baseline = [];
        foreach ($this->packet['runs'] as $run) $selected[$run['kind']] = self::runKey($run);
        foreach ($this->state['runs'] as $run) {
            $key = self::runKey($run);
            $label = self::date($run['started_utc']).' · '.$run['profile'].' · REDCap '.$run['redcap_version'].' · '.$run['id'];
            $options[$run['kind']][$key] = $label;
            $baseline[$key] = self::KINDS[$run['kind']].' · '.$label;
        }
        $out = '<details class="lv-card"'.($this->reports && !$selected ? ' open' : '').'><summary id="lv-selection">Scope and retained evidence · '
            .count($selected).' runs selected</summary>'.$this->form('view', ['library_id'=>$this->selection['library_id']]
                + array_fill_keys(array_keys($this->selection), null)).'<p>The site label comes from module settings. Select runs for the same installation and release. '
            .'Leave the validation scope blank to use the plan title. Changing the scope, release or baseline can make '
            .'local results historical. The qualification filter only narrows the list of requirements.</p><div class="lv-grid">'
            .self::choice('site','Environment and instance',[$this->state['site']=>$this->state['site']],$this->state['site'])
            .self::field('scope','Validation scope', $this->packet['scope'],120,'text')
            .self::choice('category','Qualification scope',self::choices(array_merge(['All'],Library::CATEGORIES)), $this->packet['category'])
            .self::choice('primary','Primary evidence source', [''=>'First selected'] + self::KINDS, $this->selection['primary']);
        foreach (self::KINDS as $kind=>$title) {
            $out .= self::choice('runs[]', $title, [''=>'No run selected'] + ($options[$kind] ?? []), $selected[$kind] ?? '');
        }
        $out .= self::choice('baseline','Earlier run for change control', [''=>'No comparison'] + $baseline, $this->selection['baseline'])
            .self::choice('previous_library','Earlier revision for criteria and issue comparison',
                [''=>'No comparison'] + $this->revisionList(true), $this->selection['previous_library'])
            .self::field('lookup','Older run lookup (optional)', '', 32, 'text', 'placeholder="review/ followed by the run ID"')
            .'</div><p class="lv-muted">Use review/, profile/ or self/ followed by the retained 24-character ID. '
            .'Lookup replaces the selected run for that source. The earlier run must match the primary source. '
            .'Recorded comparisons use their original baseline.</p>'
            .'<button class="lv-primary">Apply scope and evidence</button></form></details>';
        return $out;
    }

    private function context(): string
    {
        $context = $this->packet['context'];
        $baseline = $context['baseline'] === '' ? 'none selected'
            : $context['baseline'].' · '.($context['baseline_date'] ?: 'unavailable');
        $out = '<p class="lv-muted">Change <b>'.self::h($context['change_reference'] ?: 'unspecified').'</b>'
            .' · REDCap '.self::h($context['release'] ?: 'unspecified').' · Baseline '.self::h($baseline)
            .' · Evidence cycle '.self::h($context['cycle_id'] ?: 'unassigned').'</p>';
        if ($context['release'] === 'Unavailable' || ($context['baseline'] !== '' && $context['baseline_date'] === '')) {
            $out .= '<p class="lv-caution">The release or original baseline is unavailable. Choose identifiable evidence '
                .'before recording a local result, retest or reuse decision.</p>';
        }
        return $out;
    }

    private function summary(): string
    {
        $s = $this->packet['summary'];
        $out = '<section class="lv-summary" aria-label="Evidence coverage"><div class="lv-row"><h3>'
            .self::h($this->packet['scope'] ?: 'Validation scope').'</h3><span>'.self::h($this->packet['category'])
            .' · '.($this->example ? 'Example' : 'Library revision '.$this->library['revision']).'</span></div>'
            .$this->context().'<dl class="lv-metrics">';
        foreach (['applicable'=>'Applicable','verified'=>'Verified','unresolved'=>'Unresolved','deferred'=>'Deferred','not_run'=>'Not run','excluded'=>'Excluded'] as $key=>$label) {
            $out .= '<div><dt>'.$label.'</dt><dd>'.(int)$s[$key].'</dd></div>';
        }
        $out .= '</dl><p class="lv-muted">Deferred and untested requirements count toward unresolved coverage. '
            .'Repeated technical observations count once per fact.</p>';
        $groups=Packet::testGroups($this->packet['runs']);
        if ($groups) {
            $out.='<h4>Logic and functional tests</h4><p>Operational Qualification includes these results from the selected profile.</p>';
            foreach ($groups as $name=>$tests) {
                $counts=[];
                foreach (array_count_values(array_column($tests,'display_status')) as $label=>$count) {
                    $counts[]=$count.' '.$label;
                }
                $out.='<p><b>'.self::h($name).'</b> · '.self::h(implode(' · ',$counts)).'</p>';
            }
        }
        if ($s['incomplete']) $out .= '<p class="lv-caution"><b>Validation evidence incomplete.</b> Review gaps and retain follow-up evidence under local procedures.</p>';
        if ($s['historical']) {
            $out .= '<div class="lv-caution lv-row"><div><b>Historical local results · '.(int)$s['historical'].'</b>'
                .'<p>Check the original scope, release and baseline. For the same work, reselect the matching evidence above. '
                .'For a new cycle, retest or document reuse of an eligible pass.</p></div>'
                .$this->form('view', ['filters[local]'=>'Historical'], 'requirements')
                .'<button>Review historical results</button></form></div>';
        }
        return $out.'</section>';
    }

    private function plan(): string
    {
        $draft=$this->state['planDraft']??null;
        $out = '<details class="lv-card"'.($draft?' open':'').'><summary>Validation plan, change control and review</summary>'
            .$this->form('plan', ['scope'=>''])
            .'<p>Enter non-sensitive institutional guidance and references by role. Leave a section blank to flag it for input. '
            .'Each section allows up to '.Library::PLAN_LIMIT.' bytes. The scope title allows 120 bytes. '
            .'Reference authorization and closure records held by your institution.</p>'
            .'<p class="lv-caution">Changing the scope title, intended use, acceptance criteria, change reference or change scope '
            .'starts a new evidence cycle. Review previous manual and documentary results before relying on them again. '
            .'A new change reference clears unchanged implementation, authorization, closure, disposition and review entries.</p>'
            .'<div class="lv-grid">';
        foreach (self::PLAN_LABELS as $key=>$label) {
            if ($key === 'change_reference') $out .= '</div><h4>Local change record</h4><div class="lv-grid">';
            $out .= self::field("plan[$key]", $label, $draft[$key] ?? $this->library['plan'][$key] ?? '',
                $key === 'scope' ? 120 : Library::PLAN_LIMIT, $key === 'scope' ? 'text' : 'textarea');
        }
        return $out.'</div><button class="lv-primary">Save plan as new revision</button></form></details>';
    }

    private function mappings(array $checks): string
    {
        $catalogue = $this->state['catalogue'];
        $groups = [];
        foreach ($catalogue as $id=>$label) $groups[explode('/', $id, 2)[0]][$id] = $label;
        $selected = array_fill_keys($checks, true);
        $retained = [];
        foreach ($this->packet['runs'] as $run) $retained += $run['rows'];
        $out = '<p>Expand a source to map checks. Each entry shows the check ID, name and current expected result. '
            .'For an exact technical criterion, use IQ and Automated verification. The expected result must match every '
            .'mapped verification at execution. An exact criterion can only pass after you mark the mapping Reviewed. '
            .'Use Supporting only for profile/OQ- checks. See Operational Qualification for the results of each test.</p>';
        foreach (self::KINDS as $kind=>$title) {
            $list = '';
            $count = 0;
            foreach ($groups[$kind] ?? [] as $id=>$label) {
                $checked = isset($selected[$id]);
                if ($checked) ++$count;
                $escapedId = self::h($id);
                $list .= '<label class="lv-check"><input type="checkbox" name="req[checks][]" value="'.$escapedId.'"'
                    .($checked?' checked':'').'><span><code>'.$escapedId.'</code> '.self::h($label);
                if (isset($retained[$id])) {
                    $row = $retained[$id];
                    $list .= '<span class="lv-muted">At execution · '.self::h($row['verification_method']).' · '
                        .self::h($row['expected']).'</span>';
                }
                $list .= '</span></label>';
            }
            $out .= '<details class="lv-checks"><summary>'.$title.' · '.$count.' mapped</summary>'.$list.'</details>';
        }
        $removed = array_keys(array_diff_key($selected, $catalogue));
        if ($removed) {
            $out .= '<p class="lv-caution">Saving this revision will remove unavailable mappings for '
                .self::h(implode(', ', $removed)).'. Review the replacement checks first.</p>';
        }
        return $out;
    }

    private static function facts(array $values, array $labels): string
    {
        $out = '';
        foreach ($labels as $key=>$label) {
            $value = $values[$key] ?? '';
            if (is_array($value)) $value = implode(', ', $value);
            if ($value !== '') $out .= '<dt>'.$label.'</dt><dd>'.self::h($value).'</dd>';
        }
        return $out;
    }

    private static function localFacts(array $local): string
    {
        $out = self::facts($local, [
            'state'=>'Local evidence','original_change'=>'Original change','original_scope'=>'Original scope',
            'original_release'=>'Original REDCap release','original_baseline'=>'Original baseline',
            'original_baseline_date'=>'Original baseline date','original_cycle'=>'Original cycle','source_revision'=>'Source revision',
            'tester'=>'Tester or role','reviewer'=>'Reuse reviewer','reviewed_on'=>'Reuse review date',
            'decision_ref'=>'Reuse record','reason'=>'Reuse rationale','decision_revision'=>'Decision revision',
        ]);
        if ($local['original_cycle'] === '') $out .= '<dt>Original context</dt><dd>Unavailable</dd>';
        return $out;
    }

    private function reassessment(string $original, array $draft): string
    {
        $source = $this->library['requirements'][$original] ?? null;
        if (!$source || $source['manual_status'] === 'Not Run') {
            return '<input type="hidden" name="req[evidence_action]" value="keep">';
        }
        $local = $this->state['local'];
        $options = ['keep'=>'Keep existing evidence or clear result', 'retest'=>'Record a new retest'];
        if ($source['manual_status'] === 'Pass' && $source['review'] === 'Reviewed' &&
            $source['deviation'] === '' && $source['exception'] === '') {
            $options['reuse'] = 'Document reuse of the previous pass';
        }
        $historical = $local['state'] === 'Historical';
        $out = '<div class="lv-notice"><b>'.self::h($local['state']).' result · '
            .self::h($source['manual_status'].' · '.$source['manual_date']).'</b> · '.self::h(implode(', ', $source['references']))
            .'<details'.($historical?' open':'').'><summary>Source and prior review</summary><dl class="lv-facts">'
            .self::localFacts($local).'</dl></details></div>';
        if ($historical) {
            $out .= '<p class="lv-caution">Keeping this result preserves its history without verifying this cycle. '
                .'Only a reviewed pass with no deviations or exceptions is eligible for reuse.</p>';
        }
        $out .= self::choice('req[evidence_action]', 'Evidence decision for this scope', $options, $draft['evidence_action'] ?? 'keep')
            .'<p>For a retest, replace the evidence IDs with fresh references. Record the new result, outcome, date, tester '
            .'and a new retest reference. The test date must be on or after the prior test and selected baseline. '
            .'Keep the original procedure and criterion unchanged.</p>';
        if (!isset($options['reuse'])) return $out;
        $open = ($draft['evidence_action'] ?? '') === 'reuse'
            || !empty($draft['reviewer']) || !empty($draft['reviewed_on']) || !empty($draft['reason']) || !empty($draft['decision_ref']);
        return $out.'<details'.($open?' open':'').'><summary>Reuse only · external review and rationale</summary>'
            .'<p>To rely on the previous pass, choose reuse above. Keep the original outcome, date and evidence IDs, '
            .'complete all four fields here, set local review to Reviewed and confirm below. '
            .'Use a new review ID and a date on or after both the original test and selected baseline. '
            .'Explain why the original evidence still applies after this change.</p><div class="lv-grid">'
            .self::field('req[reviewer]', 'Reviewer role or code', $draft['reviewer'] ?? '', 48, 'text')
            .self::field('req[reviewed_on]', 'Review date (UTC)', $draft['reviewed_on'] ?? '', 10, 'date', 'max="'.gmdate('Y-m-d').'"')
            .self::field('req[decision_ref]', 'External review record ID', $draft['decision_ref'] ?? '', 48, 'text', 'placeholder="REV-001"')
            .self::field('req[reason]', 'Reuse rationale (600 bytes)', $draft['reason'] ?? '', 600)
            .'</div></details>';
    }

    private function editor(array $row): string
    {
        $original = $this->state['original'] ?? $row['id'];
        $draft = $this->state['evidenceDraft'] ?? [];
        $text = static fn(string $key, string $label, bool $required=false): string =>
            self::field("req[$key]", $label, $row[$key], Library::TEXT_LIMIT, 'textarea', $required?'required':'');
        $select = static fn(string $key, string $label, array $values): string =>
            self::choice("req[$key]", $label, self::choices($values), $row[$key]);
        return '<section class="lv-card"><div class="lv-row"><h3>'
            .($original === '' ? 'New requirement' : 'Edit '.self::h($original)).'</h3>'
            .$this->form('view').'<button>Cancel</button></form></div>'
            .'<p><b>Applied scope</b> · '.self::h($this->packet['scope']).'</p>'.$this->context()
            .'<p class="lv-caution">Use non-sensitive text and local reference codes only. Omit personal details, research data, '
            .'credentials, URLs and file paths. Each note allows up to '.Library::TEXT_LIMIT.' bytes.</p>'
            .$this->form('save', ['original'=>$original])
            .'<fieldset><legend>Requirement and acceptance criteria</legend>'
            .'<p>Start the ID with an uppercase letter. Use uppercase letters, digits, dots, underscores or dashes. '
            .'The ID cannot change after saving.</p><div class="lv-grid">'
            .self::field('req[id]', 'Requirement ID (required)', $row['id'], 40, 'text', $original === '' ? 'required placeholder="IQ-01"' : 'readonly')
            .self::field('req[title]', 'Title (required)', $row['title'], 120, 'text', 'required')
            .$select('category','Qualification',Library::CATEGORIES)
            .$select('applicability','Applicability',Library::APPLICABILITY)
            .$text('description','Description').$text('source','Requirement source').$text('reference','Source reference')
            .$text('criteria','Acceptance criteria (required)',true).$text('expected','Expected result (required)',true)
            .$text('limitations','Known limitations').'</div></fieldset>'
            .'<fieldset><legend>Risk assessment</legend><div class="lv-grid">'
            .$select('risk','Risk classification',Library::RISKS).$text('rationale','Rationale for risk and any deferral or exclusion')
            .$text('impact','Potential impact').$text('mitigation','Mitigation').$text('remaining','Residual risk and remaining actions')
            .'</div></fieldset><fieldset><legend>Verification method and mappings</legend><div class="lv-grid">'
            .$select('method','Verification method',Library::METHODS).$select('mode','Role of mapped checks',Library::MODES)
            .'</div>'.$this->mappings($row['checks']).'</fieldset>'
            .'<fieldset><legend>Manual procedures and documentary evidence</legend>'
            .$this->reassessment($original, $draft)
            .'<p>Enter up to 16 comma-separated IDs per list, each starting with a letter and up to 48 characters long. '
            .'Keep supporting documents in the institution’s evidence repository.</p><div class="lv-grid">'
            .self::field('req[procedures]','Procedure IDs',implode(', ', $row['procedures']),1024,'text','placeholder="SOP-12, TEST-01"')
            .self::field('req[references]','External evidence IDs',implode(', ', $row['references']),1024,'text','placeholder="EV-2026-01"')
            .$text('procedure','Test or review procedure').$text('manual_actual','Observed outcome')
            .$select('manual_status','Manual or documentary result', Library::STATUSES)
            .self::field('req[manual_date]','Execution date', $row['manual_date'],10,'date','max="'.gmdate('Y-m-d').'"')
            .self::field('req[tester]','Tester role or code (required for retests)', $draft['tester'] ?? '', 48, 'text')
            .$text('retest','Retest reference')
            .'</div><p>For local results, supply both ID lists, procedure, outcome and date. A pass requires local review. '
            .'Before changing a tested criterion or mapping, choose Not Run and clear the outcome and date.</p>'
            .'<label class="lv-check"><input type="checkbox" name="req[confirm_manual]" value="1">'
            .'<span>I confirm the recorded result, references and selected evidence decision. '
            .'Required when recording or retaining a local result.</span></label></fieldset>'
            .'<fieldset><legend>Review and follow-up</legend><div class="lv-grid">'
            .$text('deviation','Deviation').$text('exception','Exception').$text('remediation','Remediation reference')
            .self::field('req[owner]','Responsible role', $draft['owner'] ?? $this->state['owner'] ?? '', 120, 'text')
            .$select('review','Local review status', Library::REVIEWS)
            .'</div><p>Changes to existing criteria and mappings reset review to Pending.</p></fieldset>'
            .'<button class="lv-primary">Save as new library revision</button></form></section>';
    }

    private function requirementDetails(array $row): string
    {
        $out = '<details><summary>Criteria, mappings and evidence</summary><dl class="lv-facts">';
        $out .= self::facts($row, [
            'description'=>'Description','source'=>'Source','reference'=>'Reference','criteria'=>'Acceptance criteria',
            'expected'=>'Expected','actual'=>'Actual','impact'=>'Impact','rationale'=>'Rationale','mitigation'=>'Mitigation',
            'remaining'=>'Residual risk and actions','mode'=>'Role of checks','checks'=>'Mapped checks','procedures'=>'Procedure IDs',
            'procedure'=>'Procedure','references'=>'External evidence IDs','manual_date'=>'Manual execution date',
            'manual_actual'=>'Manual outcome','limitations'=>'Limitations','deviation'=>'Deviation','exception'=>'Exception',
            'remediation'=>'Remediation','retest'=>'Retest','owner'=>'Responsible role',
        ]);
        if ($row['local']) {
            $out .= '<dt>Recorded local result</dt><dd>'.self::h($row['manual_status']).'</dd>'.self::localFacts($row['local']);
        }
        // A selection has one row per scoped check. Reuse it across mapped requirements.
        foreach ($row['evidence'] as $e) {
            $id = $e['scoped_id'];
            $this->evidenceDetails[$id] ??= '<dt>'.self::h($id).'</dt><dd>'.self::h($e['display_status'].' · '.$e['verification_method'])
                .'<br>'.self::h($e['document_id'].' · '.$e['executed_utc']).'<br>Expected · '.self::h($e['expected'])
                .'<br>Actual · '.self::h($e['actual']).'<br>Limitations · '.self::h($e['limitations']).'</dd>';
            $out .= $this->evidenceDetails[$id];
        }
        return $out.'</dl></details>';
    }

    private function requirements(): string
    {
        $input = $this->state['input']['filters'] ?? [];
        $search = is_string($input['search'] ?? null) ? trim(substr($input['search'],0,120)) : '';
        $rows = $this->packet['rows'];
        $out = '<section class="lv-card"><div class="lv-row"><h3>Requirements in scope</h3>'
            .$this->form('preview', ['code'=>'RTM'],'reports').'<button formtarget="_blank">Preview traceability matrix</button></form></div>'
            .'<p>Filters apply to this list. The matrix includes the full applied scope.</p>'
            .$this->form('view').'<div class="lv-grid lv-filters">'
            .self::field('filters[search]','Search requirements', $search,120,'search','placeholder="ID, text or reference"');
        foreach ([
            'category'=>['Qualification',Library::CATEGORIES], 'applicability'=>['Applicability',Library::APPLICABILITY],
            'risk'=>['Risk',Library::RISKS], 'method'=>['Verification method',Library::METHODS], 'status'=>['Result',self::RESULTS],
            'local'=>['Local evidence',['Current','Historical','Retested','Reused']],
        ] as $key=>[$label,$options]) {
            $value = $input[$key] ?? '';
            if (!in_array($value,$options,true)) $value = '';
            $out .= self::choice("filters[$key]", $label, [''=>'All'] + self::choices($options), $value);
            if ($value !== '') $rows = array_filter($rows, static fn(array $r) =>
                ($key === 'local' ? ($r['local']['state'] ?? '') : $r[$key]) === $value);
        }
        if ($search !== '') {
            $rows = array_filter($rows, static function(array $r) use ($search): bool {
                foreach ($r as $key=>$field) {
                    if ($key === 'evidence') continue;
                    $value = is_array($field) ? implode(' ', $field) : (string)$field;
                    if (stripos($value, $search) !== false) return true;
                }
                return false;
            });
        }
        $out .= '</div><div class="lv-row"><button class="lv-primary">Filter list</button><span>'
            .count($rows).' of '.count($this->packet['rows']).' requirements</span></div></form>'
            .$this->form('view').'<button class="lv-link">Clear filters</button></form></section>';
        if (!$rows) {
            $empty = !$this->library['requirements'] ? 'No local requirements yet. Add one or explore the example template.'
                : 'No matching requirements. Check your scope and filters.';
            return $out.'<p class="lv-notice">'.$empty.'</p>';
        }
        return $out.$this->requirementCards($rows);
    }

    /** A single form carries the applied selection. Only the clicked button submits its ID. */
    private function requirementCards(array $rows): string
    {
        if (!$rows) return '';
        $out = $this->editable ? $this->form('edit', [], 'requirements') : '';
        foreach ($rows as $row) $out .= $this->requirementCard($row);
        return $out.($this->editable ? '</form>' : '');
    }

    private function requirementCard(array $row): string
    {
        $id = self::h($row['id']);
        $status = self::h($row['status']);
        $meta = [$row['category'],$row['applicability'],'Risk '.$row['risk'],$row['method'],'Review '.$row['review']];
        if ($this->reports || $row['owner'] !== '') $meta[] = 'Owner '.($row['owner'] ?: 'unassigned');
        $out = '<article class="lv-result"><div class="lv-row"><h4><code>'.$id.'</code> '.self::h($row['title'])
            .'</h4><span class="lv-status" data-status="'.$status.'">'.$status.'</span></div>'
            .'<p class="lv-muted">'.self::h(implode(' · ', $meta)).'</p>';
        if ($this->reports) $out .= '<p>'.self::h($row['actual']).'</p>';
        if ($row['gaps']) $out .= '<p class="lv-caution">'.self::h(implode(' ', $row['gaps'])).'</p>';
        if ($row['local']) {
            $out .= '<p><b>'.self::h($row['local']['state']).' local evidence</b> · '
                .self::h($row['manual_status'].' recorded '.$row['manual_date']).'</p>';
        }
        $out .= $this->requirementDetails($row);
        if ($this->editable) {
            $out .= '<button name="original" value="'.$id.'">Edit '.$id.'</button>';
        }
        return $out.'</article>';
    }

    private function previewButtons(): string
    {
        $comparison = $this->packet['baseline']
            ? 'Compare the primary run with its baseline and review open findings across all selected evidence.'
            : 'Review open findings. Select a primary run and a matching baseline for a technical comparison.';
        return '<div class="lv-previews">'
            .$this->form('preview', ['code'=>'ALL'])
            .'<button class="lv-primary" formtarget="_blank">Preview full validation packet</button>'
            .'<p>Open all eight documents, the register and the supporting evidence appendix.</p></form>'
            .$this->form('preview', ['code'=>'CHG'])
            .'<button class="lv-primary" formtarget="_blank">Preview change control report</button>'
            .'<p>'.$comparison.'</p></form></div>';
    }

    private function reviewPriorities(): string
    {
        $review = $this->packet['review'] ?? [];
        $items = $review['items'] ?? [];
        $prior = $review['prior_issues'] ?? [];
        $out = '';
        if ($items) {
            $label = count($items).(count($items) === 1 ? ' item' : ' items');
            if (!empty($review['high'])) $label .= ' · High risk and unresolved · '.count($review['high']);
            if (!empty($review['owners'])) $label .= ' · Unassigned · '.count($review['owners']);
            if (!$this->packet['summary']['incomplete']) {
                $out .= '<p class="lv-caution"><b>All applicable requirements in this scope passed.</b> '
                    .'The following items still need institutional review.</p>';
            }
            $out .= '<details'.(count($items)<=3 ? ' open' : '').'><summary>Review priorities · '.$label.'</summary><dl class="lv-facts">';
            foreach ($items as $item) {
                $out .= '<dt>'.self::h($item['area']).'</dt><dd><b>'.self::h($item['item']).'</b> '
                    .self::h($item['action']).($item['requirements']
                        ? '<br><code>'.self::h(implode(', ', $item['requirements'])).'</code>' : '').'</dd>';
            }
            $out .= '</dl></details>';
        }
        if ($this->packet['previous_library'] === '') {
            $out .= '<p class="lv-muted">No earlier requirements revision selected. ';
            if ($this->example) $out .= 'The example has no local revision history.';
            elseif ($this->library['revision'] < 2) $out .= 'Comparison requires two saved revisions.';
            else $out .= 'To compare prior issues, open <a href="#lv-selection">Scope and retained evidence</a>, '
                .'choose an earlier revision and apply the selection.';
            $out .= '</p>';
        } elseif ($prior) {
            $out .= '<details><summary>Issues in the selected earlier revision · '.count($prior).'</summary>'
                .'<p class="lv-muted">Compare the two revisions with the controlled originals. '
                .'Check intervening revisions and confirm any closure separately.</p>';
            foreach ($prior as $id=>$issue) {
                $row = $this->packet['rows'][$id] ?? null;
                $out .= '<article class="lv-result"><h4>'.self::h($id).'</h4><dl class="lv-facts">'
                    .'<dt>Earlier local result</dt><dd>'.self::issueSummary($issue, $issue['manual_status']).'</dd>'
                    .'<dt>Current assessment</dt><dd>'.($row ? self::issueSummary($row, $row['status']) : 'Outside this selection').'</dd>'
                    .'<dt>Follow-up</dt><dd>'.self::h($issue['assessment']).'</dd></dl></article>';
            }
            $out .= '</details>';
        }
        return $out;
    }

    private static function issueSummary(array $row, string $status): string
    {
        $parts = [$status];
        if ($row['manual_date'] !== '') $parts[] = $row['manual_date'];
        if ($row['references']) $parts[] = 'Evidence '.implode(', ', $row['references']);
        foreach (['deviation'=>'Deviation', 'exception'=>'Exception', 'remediation'=>'Remediation', 'retest'=>'Retest'] as $key=>$label) {
            if (($row[$key] ?? '') !== '') $parts[] = $label.' '.$row[$key];
        }
        return self::h(implode(' · ', $parts));
    }

    private function findings(): string
    {
        $findings = $this->packet['findings'];
        $unresolved = array_intersect_key($this->packet['rows'], array_flip($findings['requirements']));
        $out = '<section class="lv-card"><h3>Change control review</h3>'
            .'<p class="lv-muted">Review local results and all selected technical sources, including checks without a requirement mapping. '
            .'A single finding can affect multiple requirements.</p>';
        foreach ($findings['comparison_gaps'] as $gap) {
            $out .= '<p class="lv-caution">'.self::h($gap).'</p>';
        }
        $followUp = array_filter($this->packet['rows'], static fn(array $r) =>
            $r['deviation'] !== '' || $r['exception'] !== '' || $r['remediation'] !== '' || $r['retest'] !== '');
        $out .= '<details><summary>Unresolved requirements · '.count($unresolved)
            .' &nbsp; | &nbsp; Requirements with follow-up history · '.count($followUp).'</summary>';
        $out .= $this->requirementCards($unresolved + $followUp);
        $out .= '</details><details><summary>Technical findings · '.count($findings['technical']).'</summary>';
        foreach ($findings['technical'] as $item) {
            $status = self::h($item['display_status']);
            $out .= '<article class="lv-result"><div class="lv-row"><h4><code>'.self::h($item['scoped_id']).'</code> '
                .($item['primary'] ? 'Primary' : 'Supporting').' source</h4>'
                .'<span class="lv-status" data-status="'.$status.'">'.$status.'</span></div>'
                .'<p class="lv-muted">'.self::h($item['document_id']).' · '
                .self::h(implode(', ', $item['requirements']) ?: 'No mapping in scope').'</p>'
                .'<p>Expected · '.self::h($item['expected']).'<br>Actual · '.self::h($item['actual']).'</p></article>';
        }
        return $out.'</details></section>';
    }

    private function reportsView(): string
    {
        $out = '<section class="lv-card"><div class="lv-row"><h3>Document preview</h3><span class="lv-status">For review</span></div>'
            .$this->previewButtons()
            .$this->reviewPriorities()
            .'<p class="lv-muted">Previews use the applied scope and evidence. In the new tab, print on US Letter or choose Save as PDF. '
            .'Previewing and downloading leave the archive unchanged.</p>';
        if (!$this->example) {
            $out .= '<dl class="lv-facts">';
            foreach ($this->packet['runs'] as $index=>$run) {
                $out .= '<dt>'.self::KINDS[$run['kind']].($index===0?' (primary)':'').'</dt><dd>'
                    .self::h($run['document_id'].' · REDCap '.$run['redcap_version'].' · '.self::date($run['started_utc'])).'</dd>';
            }
            if (!$this->packet['runs']) $out .= '<dt>Retained runs</dt><dd>None selected</dd>';
            if ($this->packet['baseline']) $out .= '<dt>Baseline</dt><dd>'.self::h($this->packet['baseline']['document_id']).'</dd>';
            if ($this->packet['previous_library'] !== '') $out .= '<dt>Previous library</dt><dd>'.self::h($this->packet['previous_library']).'</dd>';
            $out .= '</dl>';
        }
        $out .= '<details><summary>Individual documents and structured exports</summary>'
            .'<p>JSON and CSV include the full traceability context for the selected view.</p>'
            .$this->form('').'<div class="lv-pick">'
            .self::choice('code','Document or packet',self::DOCUMENTS,'ALL')
            .'<button class="lv-primary" name="action" value="preview" formtarget="_blank">Preview and print</button>'
            .'<button name="action" value="json">JSON</button><button name="action" value="csv">CSV</button></div></form></details></section>';
        $out .= $this->findings();
        if ($this->example) return $out;
        if ($this->library['id'] !== '') {
            $out .= '<section class="lv-card"><h3>Retain the complete packet</h3>'
                .'<p>Save all documents, the library revision and the selected evidence together for later review. '
                .'Earlier packets remain unchanged. The institution retains responsibility for review and disposition.</p>'
                .$this->form('record', ['report_head'=>$this->state['packets'][0]['id']??''])
                .'<button>Save packet revision</button></form></section>';
        } else {
            $out .= '<p class="lv-notice">Save a local requirements library revision to retain a custom packet. '
                .'Verify System can retain a technical packet without a library.</p>';
        }
        return $out.$this->archive();
    }

    private function savedForm(array $options): string
    {
        $selector = $options
            ? self::choice('packet_id','Retained packet', $options, '')
            : self::field('packet_id','Packet ID (24 characters)', '', 24, 'text','required minlength="24" pattern="[a-f0-9]{24}"');
        return $this->form('saved').'<div class="lv-grid">'.$selector
            .self::choice('code','Saved document or packet',self::DOCUMENTS,'ALL')
            .'</div><div class="lv-actions"><button name="format" value="html" formtarget="_blank">Open and print</button>'
            .'<button name="format" value="json">JSON</button><button name="format" value="csv">CSV</button></div></form>';
    }

    private function archive(): string
    {
        $options = [];
        $rows = '';
        foreach ($this->state['packets'] as $info) {
            $label = 'Rev. '.$info['revision'].' · '.self::date($info['created']);
            $options[$info['id']] = $label.' · '.$info['scope'];
            $library=$info['library_revision']?'Library rev. '.(int)$info['library_revision']:'System evidence only';
            $rows .= '<li><b>'.self::h($label).'</b> · '.self::h($info['scope']).' · '.$library
                .'<br>Packet ID <code>'.self::h($info['id']).'</code> · Summary <code>'.self::h($info['document_id']).'</code></li>';
        }
        return '<section class="lv-card"><h3>Packet history</h3><p>Open a saved revision using its original scope and evidence.</p>'
            .'<p class="lv-caution">Saved packets retain their original findings. For v0.4.0 and v0.4.1, '
            .'generate a new preview with an earlier requirements revision to compare prior issues. '
            .'For v0.4.0, also reassess prior local passes and reconcile the findings.</p>'
            .($options ? $this->savedForm($options).'<details><summary>Recent packet identifiers</summary><ul>'.$rows.'</ul></details>'
                : '<p class="lv-muted">No recent packets available.</p>')
            .'<details><summary>Find an earlier packet by ID</summary>'.$this->savedForm([]).'</details></section>';
    }
}
