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
        'retention'=>'Evidence retention', 'change_control'=>'Change control', 'change_reference'=>'Local change reference',
        'change_scope'=>'Change scope and impact', 'disposition'=>'Proposed disposition', 'review'=>'Review and follow-up',
    ];
    private const RESULTS = ['Observed','Pass','Warning','Fail','Error','Not Verified','Not Applicable','Not Run'];

    private array $library;
    private array $packet;
    private bool $example;
    private bool $editable;
    private bool $reports;
    private array $selection;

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
        $out = '<details class="lv-card"'.($this->reports ? ' open' : '').'><summary>Scope and retained evidence · '
            .count($selected).' runs selected</summary>'.$this->form('view', ['library_id'=>$this->selection['library_id']]
                + array_fill_keys(array_keys($this->selection), null)).'<p>The site label comes from module settings. Select runs for the same installation and release. '
            .'Leave a source empty for planning or when evidence is missing.</p><div class="lv-grid">'
            .self::choice('site','Environment and instance',[$this->state['site']=>$this->state['site']],$this->state['site'])
            .self::field('scope','Validation scope', $this->packet['scope'],120,'text')
            .self::choice('category','Qualification scope',self::choices(array_merge(['All'],Library::CATEGORIES)), $this->packet['category'])
            .self::choice('primary','Primary evidence source', [''=>'First selected'] + self::KINDS, $this->selection['primary']);
        foreach (self::KINDS as $kind=>$title) {
            $out .= self::choice('runs[]', $title, [''=>'No run selected'] + ($options[$kind] ?? []), $selected[$kind] ?? '');
        }
        $out .= self::choice('baseline','Earlier run for change control', [''=>'No comparison'] + $baseline, $this->selection['baseline'])
            .self::choice('previous_library','Earlier revision for criteria comparison',
                [''=>'No comparison'] + $this->revisionList(true), $this->selection['previous_library'])
            .self::field('lookup','Older run lookup (optional)', '', 32, 'text', 'placeholder="review/ followed by the run ID"')
            .'</div><p class="lv-muted">Use review/, profile/ or self/ followed by the retained 24-character ID. '
            .'Lookup replaces the selected run for that source. The earlier run must match the primary source. '
            .'Recorded comparisons use their original baseline.</p>'
            .'<button class="lv-primary">Apply scope and evidence</button></form></details>';
        return $out;
    }

    private function summary(): string
    {
        $s = $this->packet['summary'];
        $out = '<section class="lv-summary" aria-label="Evidence coverage"><div class="lv-row"><h3>'
            .self::h($this->packet['scope'] ?: 'Validation scope').'</h3><span>'.self::h($this->packet['category'])
            .' · '.($this->example ? 'Example' : 'Library revision '.$this->library['revision']).'</span></div><dl class="lv-metrics">';
        foreach (['applicable'=>'Applicable','verified'=>'Verified','unresolved'=>'Unresolved','deferred'=>'Deferred','not_run'=>'Not run','excluded'=>'Excluded'] as $key=>$label) {
            $out .= '<div><dt>'.$label.'</dt><dd>'.(int)$s[$key].'</dd></div>';
        }
        $out .= '</dl><p class="lv-muted">Deferred and untested requirements count toward unresolved coverage. '
            .'Repeated technical observations count once per fact.</p>';
        if ($s['incomplete']) $out .= '<p class="lv-caution"><b>Validation evidence incomplete.</b> Review gaps and retain follow-up evidence under local procedures.</p>';
        return $out.'</section>';
    }

    private function plan(): string
    {
        $draft=$this->state['planDraft']??null;
        $out = '<details class="lv-card"'.($draft?' open':'').'><summary>Validation plan, change control and review</summary>'
            .$this->form('plan', ['scope'=>''])
            .'<p>Enter non-sensitive institutional guidance and references by role. Leave a section blank to flag it for input. '
            .'Each section allows up to '.Library::PLAN_LIMIT.' bytes. The scope title allows 120 bytes.</p><div class="lv-grid">';
        foreach (Library::PLAN_FIELDS as $key) {
            $out .= self::field("plan[$key]", self::PLAN_LABELS[$key], $draft[$key] ?? $this->library['plan'][$key],
                $key === 'scope' ? 120 : Library::PLAN_LIMIT, $key === 'scope' ? 'text' : 'textarea');
        }
        return $out.'</div><button class="lv-primary">Save plan as new revision</button></form></details>';
    }

    private function mappings(array $checks): string
    {
        $catalogue = $this->state['catalogue'];
        $retained = [];
        foreach ($this->packet['runs'] as $run) $retained += $run['rows'];
        $out = '<p>Expand a source to map checks. Each entry shows the check ID, name and current expected result. '
            .'For an exact technical criterion, use IQ and Automated verification. The expected result must match every '
            .'mapped verification at execution. An exact criterion can only pass after you mark the mapping Reviewed. '
            .'A configuration observation cannot verify a workflow.</p>';
        foreach (self::KINDS as $kind=>$title) {
            $list = '';
            $count = 0;
            foreach ($catalogue as $id=>$label) {
                if (!str_starts_with($id, $kind.'/')) continue;
                $checked = in_array($id, $checks, true);
                if ($checked) ++$count;
                $list .= '<label class="lv-check"><input type="checkbox" name="req[checks][]" value="'.self::h($id).'"'
                    .($checked?' checked':'').'><span><code>'.self::h($id).'</code> '.self::h($label);
                if (isset($retained[$id])) {
                    $row = $retained[$id];
                    $list .= '<span class="lv-muted">At execution · '.self::h($row['verification_method']).' · '
                        .self::h($row['expected']).'</span>';
                }
                $list .= '</span></label>';
            }
            $out .= '<details class="lv-checks"><summary>'.$title.' · '.$count.' mapped</summary>'.$list.'</details>';
        }
        $removed = array_diff($checks, array_keys($catalogue));
        if ($removed) {
            $out .= '<p class="lv-caution">Saving this revision will remove unavailable mappings for '
                .self::h(implode(', ', $removed)).'. Review the replacement checks first.</p>';
        }
        return $out;
    }

    private function editor(array $row): string
    {
        $original = $this->state['original'] ?? $row['id'];
        $text = static fn(string $key, string $label, bool $required=false): string =>
            self::field("req[$key]", $label, $row[$key], Library::TEXT_LIMIT, 'textarea', $required?'required':'');
        $select = static fn(string $key, string $label, array $values): string =>
            self::choice("req[$key]", $label, self::choices($values), $row[$key]);
        return '<section class="lv-card"><div class="lv-row"><h3>'
            .($original === '' ? 'New requirement' : 'Edit '.self::h($original)).'</h3>'
            .$this->form('view').'<button>Cancel</button></form></div>'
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
            .'<p>Enter up to 16 comma-separated IDs per list, each starting with a letter and up to 48 characters long. '
            .'Keep supporting documents in the institution’s evidence repository.</p><div class="lv-grid">'
            .self::field('req[procedures]','Procedure IDs',implode(', ', $row['procedures']),1024,'text','placeholder="SOP-12, TEST-01"')
            .self::field('req[references]','External evidence IDs',implode(', ', $row['references']),1024,'text','placeholder="EV-2026-01"')
            .$text('procedure','Test or review procedure').$text('manual_actual','Observed outcome')
            .$select('manual_status','Manual or documentary result', Library::STATUSES)
            .self::field('req[manual_date]','Execution date', $row['manual_date'],10,'date','max="'.gmdate('Y-m-d').'"')
            .'</div><p>For local results, supply both ID lists, procedure, outcome and date. A pass requires local review. '
            .'Before changing a tested criterion or mapping, choose Not Run and clear the outcome and date.</p>'
            .'<label class="lv-check"><input type="checkbox" name="req[confirm_manual]" value="1">'
            .'<span>I confirm the manual or documentary result and its references apply to this revision. '
            .'Required when recording or retaining a local result.</span></label></fieldset>'
            .'<fieldset><legend>Review and follow-up</legend><div class="lv-grid">'
            .$text('deviation','Deviation').$text('exception','Exception').$text('remediation','Remediation reference')
            .$text('retest','Retest reference').$select('review','Local review status', Library::REVIEWS)
            .'</div><p>Changes to existing criteria and mappings reset review to Pending.</p></fieldset>'
            .'<button class="lv-primary">Save as new library revision</button></form></section>';
    }

    private function requirementDetails(array $row): string
    {
        $out = '<details><summary>Criteria, mappings and evidence</summary><dl class="lv-facts">';
        foreach ([
            'description'=>'Description','source'=>'Source','reference'=>'Reference','criteria'=>'Acceptance criteria',
            'expected'=>'Expected','actual'=>'Actual','impact'=>'Impact','rationale'=>'Rationale','mitigation'=>'Mitigation',
            'remaining'=>'Residual risk and actions','mode'=>'Role of checks','checks'=>'Mapped checks','procedures'=>'Procedure IDs',
            'procedure'=>'Procedure','references'=>'External evidence IDs','manual_date'=>'Manual execution date',
            'manual_actual'=>'Manual outcome','limitations'=>'Limitations','deviation'=>'Deviation','exception'=>'Exception',
            'remediation'=>'Remediation','retest'=>'Retest',
        ] as $key=>$label) {
            $value = is_array($row[$key]) ? implode(', ', $row[$key]) : $row[$key];
            if ($value !== '') $out .= '<dt>'.$label.'</dt><dd>'.self::h($value).'</dd>';
        }
        foreach ($row['evidence'] as $e) {
            $out .= '<dt>'.self::h($e['scoped_id']).'</dt><dd>'.self::h($e['display_status'].' · '.$e['verification_method'])
                .'<br>'.self::h($e['document_id'].' · '.$e['executed_utc']).'<br>Expected · '.self::h($e['expected'])
                .'<br>Actual · '.self::h($e['actual']).'<br>Limitations · '.self::h($e['limitations']).'</dd>';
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
        ] as $key=>[$label,$options]) {
            $value = $input[$key] ?? '';
            if (!in_array($value,$options,true)) $value = '';
            $out .= self::choice("filters[$key]", $label, [''=>'All'] + self::choices($options), $value);
            if ($value !== '') $rows = array_filter($rows, static fn(array $r) => $r[$key] === $value);
        }
        if ($search !== '') {
            $rows = array_filter($rows, static function(array $r) use ($search): bool {
                unset($r['evidence']);
                foreach ($r as $field) {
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
        foreach ($rows as $id=>$row) {
            $status = self::h($row['status']);
            $out .= '<article class="lv-result"><div class="lv-row"><h4><code>'.self::h($id).'</code> '.self::h($row['title'])
                .'</h4><span class="lv-status" data-status="'.$status.'">'.$status.'</span></div>'
                .'<p class="lv-muted">'.self::h(implode(' · ', [$row['category'],$row['applicability'],'Risk '.$row['risk'],
                    $row['method'],'Review '.$row['review']])).'</p>';
            if ($row['gaps']) $out .= '<p class="lv-caution">'.self::h(implode(' ', $row['gaps'])).'</p>';
            $out .= $this->requirementDetails($row);
            if ($this->editable) {
                $out .= $this->form('edit', ['original'=>$id]).'<button>Edit '.self::h($id).'</button></form>';
            }
            $out .= '</article>';
        }
        return $out;
    }

    private function reportsView(): string
    {
        $out = '<section class="lv-card"><div class="lv-row"><h3>Document preview</h3><span class="lv-status">For review</span></div>'
            .'<p>Previews use the applied scope and evidence. In the new tab, print on US Letter or choose Save as PDF. '
            .'JSON and CSV include the full traceability context. Previewing and downloading leave the archive unchanged.</p>';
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
        $out .= $this->form('').'<div class="lv-pick">'
            .self::choice('code','Document or packet',self::DOCUMENTS,'ALL')
            .'<button class="lv-primary" name="action" value="preview" formtarget="_blank">Preview and print</button>'
            .'<button name="action" value="json">JSON</button><button name="action" value="csv">CSV</button></div></form></section>';
        if ($this->example) return $out;
        if ($this->library['id'] !== '') {
            $out .= '<section class="lv-card"><h3>Retain the complete packet</h3>'
                .'<p>Save all documents, the library revision and the selected evidence together for later review. '
                .'Earlier packets remain unchanged. The institution retains responsibility for review and disposition.</p>'
                .$this->form('record', ['report_head'=>$this->state['packets'][0]['id']??''])
                .'<button>Save packet revision</button></form></section>';
        } else {
            $out .= '<p class="lv-notice">Save a local requirements library revision before retaining a packet.</p>';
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
            $rows .= '<li><b>'.self::h($label).'</b> · '.self::h($info['scope']).' · Library rev. '.(int)$info['library_revision']
                .'<br>Packet ID <code>'.self::h($info['id']).'</code> · Summary <code>'.self::h($info['document_id']).'</code></li>';
        }
        return '<section class="lv-card"><h3>Packet history</h3><p>Open a saved revision using its original scope and evidence.</p>'
            .($options ? $this->savedForm($options).'<details><summary>Recent packet identifiers</summary><ul>'.$rows.'</ul></details>'
                : '<p class="lv-muted">No recent packets available.</p>')
            .'<details><summary>Find an earlier packet by ID</summary>'.$this->savedForm([]).'</details></section>';
    }
}
