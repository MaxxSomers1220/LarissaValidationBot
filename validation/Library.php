<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

use RigbysCloud\LarissaExternalModule\{Evidence, Facts};

require_once __DIR__.'/../lib/Evidence.php';
require_once __DIR__.'/LocalEvidence.php';

/** Only local, fixed form guidance can be shown to users. Never display host exceptions. */
final class InputError extends \InvalidArgumentException {}

/** Complete immutable definitions. Execution evidence is joined only when a packet is assembled. */
final class Library
{
    public const MAX_REQUIREMENTS = 100;
    public const TEXT_LIMIT = 600;
    public const PLAN_LIMIT = 1200;
    public const CATEGORIES = ['IQ','OQ','PQ','Other'];
    public const APPLICABILITY = ['Applicable','Deferred','Not Applicable'];
    public const RISKS = ['Unrated','High','Moderate','Low'];
    public const METHODS = ['Automated observation','Automated verification','Manual verification','Documentary evidence review'];
    public const REVIEWS = ['Pending','Reviewed','Needs action'];
    public const STATUSES = ['Not Run','Pass','Fail','Warning','Not Verified','Error'];
    public const MODES = ['Supporting only','Exact technical criterion'];
    private const PRIOR_PLAN_FIELDS = [
        'scope','intended_use','responsibilities','strategy','acceptance','maintenance',
        'retention','change_control','change_reference','change_scope','disposition','review'
    ];

    public const PLAN_FIELDS = [...self::PRIOR_PLAN_FIELDS,
        'justification','implementation','rollback','authorization_ref','closure_ref'];

    private const FIELDS = [
        'id','title','description','source','reference','criteria','rationale','impact','mitigation',
        'remaining','procedure','expected','limitations','deviation','exception','remediation','retest',
        'manual_actual','manual_date'
    ];
    private const CHOICES = [
        'category'=>self::CATEGORIES, 'applicability'=>self::APPLICABILITY, 'risk'=>self::RISKS,
        'method'=>self::METHODS, 'review'=>self::REVIEWS, 'manual_status'=>self::STATUSES, 'mode'=>self::MODES
    ];
    public const DEFINITION = ['title','description','source','reference','category','applicability',
        'criteria','method','procedure','procedures','checks','expected','mode'];
    private const MAPPINGS = ['checks','procedures','references'];

    public static function initial(string $site): array
    {
        if (!Facts::validSite($site)) throw new InputError('Invalid environment or instance alias.');
        return [
            'id'=>'', 'revision'=>0, 'site'=>$site, 'created'=>'', 'parent'=>'', 'example'=>false,
            'requirements'=>[], 'plan'=>array_fill_keys(self::PLAN_FIELDS, '')
        ];
    }

    public static function blank(): array
    {
        static $row;
        if (isset($row)) return $row;
        $row = array_fill_keys(self::FIELDS, '');
        foreach (self::CHOICES as $key=>$values) $row[$key] = $values[0];
        $row += array_fill_keys(self::MAPPINGS, []);
        return $row;
    }

    /** Read-only, versioned example template. There are no example execution records in the module. */
    public static function example(string $site): array
    {
        $library = self::initial($site);
        $bytes = @file_get_contents(__DIR__.'/examples.json', false, null, 0, 65537);
        $data = is_string($bytes) && strlen($bytes)<=65536 ? json_decode($bytes, true, 8) : null;
        if (!is_array($data) || ($data['example']??null)!==true || !is_array($data['plan']??null)
            || !is_array($data['requirements']??null) || count($data['requirements'])!==15) {
            throw new InputError('The example template is unavailable.');
        }
        $library['example'] = true;
        $library['revision'] = $data['revision']??null;
        $library['created'] = $data['created']??null;
        $library['id'] = substr(hash('sha256', $site."\n".$bytes), 0, 24);
        $library['plan'] = $data['plan'] + $library['plan'];
        foreach ($data['requirements'] as $row) {
            if (!is_array($row) || !is_string($row['id']??null) || isset($library['requirements'][$row['id']])) {
                throw new InputError('The example requirements are invalid.');
            }
            $library['requirements'][$row['id']] = $row + self::blank();
        }
        self::validate($library);
        return $library;
    }

    /** Reject obvious sensitive input. Only non-sensitive local notes and opaque references belong here. */
    public static function plain(string $value, int $limit=self::TEXT_LIMIT): string
    {
        if ($value==='') return '';
        $value = str_replace("\r\n", "\n", $value);
        if (strlen($value)>$limit) throw new InputError('A text field exceeds its byte limit.');
        if (preg_match('/[\x00-\x09\x0b-\x1f\x7f\p{Cf}]/u', $value)!==0
            || preg_match('~[<@\\\\]|://|www\.|(?:^|\s)(?:/|\.\.?/)\S|/\S+\.[a-z]{2,5}\b|\b(?:javascript|data|file|mailto):\S~iu', $value)
            || preg_match('~\b(?:[a-z0-9-]+\.)+(?:com|org|edu|gov|net|io|local)\b|\b(?:\d{1,3}\.){3}\d{1,3}\b~i', $value)
            || preg_match('/\b\d{3}-\d{2}-\d{4}\b|\b\d{9,}\b|(?:\(\d{3}\)|\b\d{3})[ .-]?\d{3}[ .-]\d{4}\b/', $value)
            || preg_match('/(?:secret|pass(?:word|wd)|token|api[_ -]?key|cookie|mrn|dob|subject[_ -]?id|patient[_ -]?id)\s*[:=]/i', $value)
            || preg_match('~\bbearer\s+\S+|-----BEGIN |[A-Za-z0-9+_/=-]{49,}|\b[A-Fa-f0-9]{32,}\b~i', $value)) {
            throw new InputError('Use plain text without credentials, personal identifiers, contact details, markup, paths or links.');
        }
        return preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', $value);
    }

    private static function identifiers($value, bool $checks): array
    {
        if (!$checks && is_string($value)) {
            if (strlen($value)>1024) throw new InputError('The reference list is too long.');
            $value = trim($value)==='' ? [] : explode(',', $value);
        }
        if (!is_array($value) || array_values($value)!==$value || count($value)>($checks ? 65 : 16)) {
            throw new InputError('Use a bounded list of scoped checks or up to 16 local reference IDs.');
        }
        $pattern = $checks
            ? '~^(review|profile|self)/[A-Z][a-zA-Z0-9._-]{0,63}$~D'
            : '~^[A-Za-z][A-Za-z0-9._-]{0,47}$~D';
        $ids = [];
        foreach ($value as $item) {
            if (!is_string($item) || strlen($item)>80 || !preg_match($pattern, trim($item, ' '))) {
                throw new InputError('Use only check IDs or local reference codes beginning with a letter and containing letters, digits, dots, underscores or dashes.');
            }
            $id = trim($item, ' ');
            if (!$checks) self::plain($id, 48);
            if (isset($ids[$id])) throw new InputError('Enter each mapping only once.');
            $ids[$id] = true;
        }
        return array_keys($ids);
    }

    /** Keep valid fields in the form after rejection, without echoing rejected text or saving a draft. */
    public static function draft(array $input,bool $plan): array
    {
        $out=$plan?array_fill_keys(self::PLAN_FIELDS,''):self::blank();
        foreach ($out as $key=>$default) {
            $value=$input[$key]??$default;
            try {
                if (in_array($key,self::MAPPINGS,true)) {
                    $out[$key]=self::identifiers($value,$key==='checks');
                } elseif (isset(self::CHOICES[$key])) {
                    if (in_array($value,self::CHOICES[$key],true)) $out[$key]=$value;
                } elseif (is_string($value)) {
                    $out[$key]=self::plain($value,$plan?self::PLAN_LIMIT:self::TEXT_LIMIT);
                }
            } catch (InputError) {
                // Leave unsafe values blank. Input validation is repeated on the next save.
            }
        }
        return $out;
    }

    private static function requirement(array $input): array
    {
        $r = self::blank();
        if (array_diff_key($input, $r)) throw new InputError('Unknown requirement field.');
        $input += $r;
        foreach (self::FIELDS as $key) {
            if (!is_string($input[$key])) throw new InputError('A requirement field must contain text.');
            $r[$key] = self::plain($input[$key], $key==='title' ? 120 : self::TEXT_LIMIT);
        }
        foreach (self::CHOICES as $key=>$allowed) {
            if (!in_array($input[$key], $allowed, true)) throw new InputError('Select a supported requirement option.');
            $r[$key] = $input[$key];
        }
        foreach (self::MAPPINGS as $key) $r[$key] = self::identifiers($input[$key], $key==='checks');
        if (!preg_match('/^[A-Z][A-Z0-9._-]{0,39}$/D', $r['id'])) {
            throw new InputError('Use a requirement ID of up to 40 characters starting with an uppercase letter. Use uppercase letters, digits, dots, underscores or dashes.');
        }
        if ($r['title']==='' || $r['criteria']==='' || $r['expected']==='') {
            throw new InputError('Provide the requirement title, acceptance criteria and expected result.');
        }
        if ($r['applicability']!=='Applicable' && $r['rationale']==='') {
            throw new InputError('Give a rationale for deferring or excluding a requirement.');
        }
        if ($r['mode']==='Exact technical criterion' &&
            ($r['category']!=='IQ' || $r['method']!=='Automated verification' || !$r['checks'])) {
            throw new InputError('An exact technical criterion requires an IQ requirement with automated verification and at least one mapped check.');
        }
        if ($r['mode']==='Exact technical criterion') {
            foreach ($r['checks'] as $check) {
                if (str_starts_with($check,'profile/OQ-')) {
                    throw new InputError('Choose Supporting only for logic and functional tests. Each test reports its own result in Operational Qualification.');
                }
            }
        }
        if ($r['manual_status']==='Not Run') {
            if ($r['manual_date']!=='' || $r['manual_actual']!=='') {
                throw new InputError('Clear the result date and outcome for a procedure that has not run.');
            }
        } else {
            $date = $r['manual_date'];
            if (!in_array($r['method'], ['Manual verification','Documentary evidence review'],true)
                || $r['applicability']!=='Applicable' || !$r['procedures'] || $r['procedure']===''
                || !$r['references'] || $r['manual_actual']==='') {
                throw new InputError('Manual and documentary results require an applicable procedure, procedure IDs, evidence IDs and a sanitized outcome.');
            }
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $d)
                || !checkdate((int)$d[2], (int)$d[3], (int)$d[1])) {
                throw new InputError('Enter the actual test date as YYYY-MM-DD.');
            }
        }
        return $r;
    }

    private static function sections(array $input): array
    {
        $plan = array_fill_keys(self::PLAN_FIELDS, '');
        if (array_diff_key($input,$plan)) throw new InputError('Unknown plan field.');
        foreach ($input as $key=>$value) {
            if (!is_string($value)) throw new InputError('A plan section must contain text.');
            $plan[$key] = self::plain($value, $key==='scope' ? 120 : self::PLAN_LIMIT);
        }
        return $plan;
    }

    private static function next(array $library): array
    {
        self::validate($library);
        if ($library['example']) throw new InputError('The demonstration library is read-only.');
        if (!self::labelled($library['site'])) {
            throw new InputError('Set both the environment and a non-sensitive instance alias first.');
        }
        $library['parent'] = $library['id'];
        $library['id'] = bin2hex(random_bytes(12));
        $library['created'] = gmdate('Y-m-d\TH:i:s\Z');
        ++$library['revision'];
        return $library;
    }

    public static function plan(array $library, array $input): array
    {
        $next = self::next($library);
        $next['plan'] = self::sections($input + $library['plan']);
        $next['cycle'] = LocalEvidence::cycle($library,$next);
        // Do not carry implementation or approval references into a different change by default.
        if ($next['plan']['change_reference']!==$library['plan']['change_reference']) {
            foreach (['authorization_ref','closure_ref','implementation','disposition','review'] as $field) {
                if (($library['plan'][$field]??'')===$next['plan'][$field]) $next['plan'][$field]='';
            }
        }
        return $next;
    }

    /** A complete submitted form replaces one row. Omitted checkbox lists are empty. */
    public static function save(array $library, array $input, string $originalId, array $catalogue, array $selection=[]): array
    {
        $next = self::next($library);
        $confirm = ($input['confirm_manual']??'')==='1';
        unset($input['confirm_manual']);
        $hasOwner=array_key_exists('owner',$input);
        $extra=LocalEvidence::fields($input);
        $input=array_diff_key($input,array_flip(LocalEvidence::INPUT));
        $req = self::requirement($input);
        $id = $req['id'];
        $old = $library['requirements'][$id]??null;
        if ($originalId==='' ? $old!==null : ($id!==$originalId || !$old)) {
            throw new InputError('Create a unique requirement ID or edit an existing requirement without changing its ID.');
        }
        if (!$old && count($library['requirements'])>=self::MAX_REQUIREMENTS) {
            throw new InputError('This library has reached its requirement limit.');
        }
        foreach ($req['checks'] as $check) {
            if (!isset($catalogue[$check])) throw new InputError('Select a registered scoped verification check.');
        }
        if ($req['manual_status']!=='Not Run' && (!$confirm || $req['manual_date']>gmdate('Y-m-d'))) {
            throw new InputError('Confirm the manual evidence for this revision and use a date no later than today in UTC.');
        }
        if ($old) {
            foreach ([...self::DEFINITION,'references'] as $key) {
                if ($old[$key]===$req[$key]) continue;
                if ($key==='references' && $extra['evidence_action']==='retest') continue;
                if ($old['manual_status']!=='Not Run' && $req['manual_status']!=='Not Run') {
                    throw new InputError('Clear the previous manual status, outcome and date before changing a criterion or procedure. Record new evidence on the resulting revision.');
                }
                $req['review'] = 'Pending';
                break;
            }
        }
        $next['requirements'][$id] = $req;
        $next['plan']=self::sections($library['plan']);
        $next['cycle']=LocalEvidence::cycle($library,$next);
        if (!$hasOwner) $extra['owner']=$next['cycle']['owners'][$id]??'';
        $next['cycle']=LocalEvidence::record($next,$req,$old,$extra,$selection);
        return $next;
    }

    public static function labelled(string $site): bool
    {
        return Facts::validSite($site) && str_contains($site,' / ') && !str_starts_with($site, Facts::UNLABELLED.' / ');
    }

    /** Read earlier plan shapes without filling in fields on archived libraries. */
    private static function validPlan(array $library): bool
    {
        $plan=$library['plan'];
        $expected=self::sections($plan);
        if (!array_key_exists('cycle',$library) && array_keys($plan)===self::PRIOR_PLAN_FIELDS) {
            $expected=array_intersect_key($expected,$plan);
        }
        return $expected===$plan;
    }

    /** Validate the retained revision in isolation from today's catalogue and policy. */
    public static function validate(array $library): void
    {
        $site = $library['site']??null;
        if (!Facts::validSite($site)) throw new InputError('Unknown requirement site.');
        $initial = self::initial($site);
        if ($library===$initial) return;
        if (array_diff_key($library,$initial,['cycle'=>true]) || array_diff_key($initial,$library)
            || !is_int($library['revision']) || $library['revision']<1 || !is_bool($library['example'])
            || (!$library['example'] && !self::labelled($site))
            || !Evidence::validId($library['id'])
            || ($library['revision']===1 ? $library['parent']!=='' :
                (!Evidence::validId($library['parent']) || $library['parent']===$library['id']))
            || !is_string($library['created']) || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D',$library['created'])
            || gmdate('Y-m-d\TH:i:s\Z',(int)strtotime($library['created']))!==$library['created']
            || !is_array($library['requirements']) || count($library['requirements'])>self::MAX_REQUIREMENTS
            || !is_array($library['plan']) || !self::validPlan($library)) {
            throw new InputError('The requirement revision is malformed.');
        }
        foreach ($library['requirements'] as $id=>$r) {
            if (!is_array($r) || $id!==($r['id']??null) || array_diff_key(self::blank(),$r)
                || ($library['example'] && $r['manual_status']!=='Not Run')) {
                throw new InputError('An archived requirement is malformed.');
            }
            $values = self::requirement($r);
            foreach ($values as $key=>$value) {
                if ($r[$key]!==$value) throw new InputError('An archived requirement field is malformed.');
            }
        }
        if (array_key_exists('cycle',$library)) LocalEvidence::validate($library);
    }
}
