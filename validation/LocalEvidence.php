<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

use RigbysCloud\LarissaExternalModule\Facts;

/**
 * An execution and a later applicability decision are distinct records.
 * The binding is built from the saved plan and resolved evidence, never posted by the user.
 */
final class LocalEvidence
{
    public const INPUT=['owner','tester','evidence_action','reviewer','reviewed_on','decision_ref','reason'];
    public const OUTPUT=['state','original_change','original_scope','original_release','original_baseline','original_baseline_date','original_cycle',
        'source_revision','tester','reviewer','reviewed_on','decision_ref','reason','decision_revision'];
    private const BOUNDARY=['scope','change_reference','change_scope','intended_use','acceptance'];
    private const RESULT=['manual_status','manual_date','manual_actual','references'];
    private const DECISION=['reviewer','reviewed_on','decision_ref','reason'];

    public static function cycle(array $library,array $next): array
    {
        $cycle=$library['cycle']??['id'=>$next['id'],'owners'=>[],'records'=>[],'cleared'=>[]];
        foreach (self::BOUNDARY as $key) {
            if ($library['plan'][$key]!==$next['plan'][$key]) {
                // Even reverting the title of an earlier change starts a fresh cycle.
                $cycle['id']=$next['id'];
                break;
            }
        }
        return $cycle;
    }

    public static function context(array $library,string $scope='',array $runs=[],?array $base=null): array
    {
        $scope=Library::plain($scope,120);
        if ($scope==='') $scope=$library['plan']['scope'];
        $recorded=$runs[0]['baseline']??'';
        return [
            'cycle_id'=>$library['cycle']['id']??'',
            'change_reference'=>$library['plan']['change_reference'],
            'scope'=>$scope!==''?$scope:'Scope requires institutional input',
            'release'=>$runs[0]['redcap_version']??'',
            'baseline'=>$base ? $base['kind'].'/'.$base['id'] : ($recorded!==''?$runs[0]['kind'].'/'.$recorded:''),
            'baseline_date'=>$base ? substr($base['started_utc'],0,10) : ''
        ];
    }

    private static function known(array $context): bool
    {
        // A local-only plan has no release. A selected run with an unknown release
        // or an expired recorded baseline cannot establish the target environment.
        return $context['release']!=='Unavailable' &&
            ($context['baseline']==='' || $context['baseline_date']!=='');
    }

    /** Only safe fields are carried back to the editor after a validation failure. */
    public static function fields(array $input,bool $draft=false): array
    {
        $out=[];
        foreach (self::INPUT as $key) {
            $value=$input[$key]??($key==='evidence_action'?'keep':'');
            try {
                if (!is_string($value)) throw new InputError('Use plain text for local evidence fields.');
                $value=Library::plain($value,match($key){'reason'=>600,'owner'=>120,default=>48});
                if ($key==='evidence_action' && !in_array($value,['keep','reuse','retest'],true)) {
                    throw new InputError('Choose how to handle the local result.');
                }
                if ($key==='decision_ref' && $value!=='' && !preg_match('/^[A-Za-z][A-Za-z0-9._-]{0,47}$/D',$value)) {
                    throw new InputError('Use a short controlled reference beginning with a letter for the decision.');
                }
                if ($key==='reviewed_on' && $value!=='' && !self::date($value)) {
                    throw new InputError('Enter the actual decision date as YYYY-MM-DD.');
                }
                $out[$key]=$value;
            } catch (InputError $e) {
                if (!$draft) throw $e;
                $out[$key]='';
            }
        }
        return $out;
    }

    private static function date(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D',$value,$d) && checkdate((int)$d[2],(int)$d[3],(int)$d[1]);
    }

    private static function resultKey(array $row,bool $retest=false): string
    {
        $fields=$retest?['retest'=>$row['retest']]:[];
        foreach (array_merge(self::RESULT,['id',...Library::DEFINITION]) as $field) {
            $fields[$field]=$row[$field];
        }
        return hash('sha256',json_encode($fields,JSON_THROW_ON_ERROR));
    }

    private static function sameResult(array $prior,array $row): bool
    {
        foreach (self::RESULT as $key) if ($prior[$key]!==$row[$key]) return false;
        return true;
    }

    /** Return a new snapshot. No edit ever changes an earlier library or packet. */
    public static function record(array $next,array $row,?array $old,array $form,array $selection): array
    {
        $id=$row['id'];
        $cycle=$next['cycle'];
        $action=$form['evidence_action'];
        $cycle['owners'][$id]=$form['owner'];
        $prior=$old && $old['manual_status']!=='Not Run';
        $previous=$cycle['records'][$id]??null;
        $decision=array_intersect_key($form,array_flip(self::DECISION));
        if ($action!=='reuse' && implode('',$decision)!=='') throw new InputError('Choose reuse to record a decision or clear the reuse fields.');
        if ($row['manual_status']==='Not Run') {
            if ($action!=='keep') throw new InputError('A reuse decision or retest needs an existing result.');
            if ($prior) $cycle['cleared'][$id]=['date'=>$old['manual_date'],'references'=>$old['references']];
            unset($cycle['records'][$id]);
            return $cycle;
        }

        $context=self::context($next,$selection['scope']??'', $selection['runs']??[], $selection['baseline']??null);
        if (($action!=='keep' || !$prior) && !self::known($context)) {
            throw new InputError('The release or original baseline is unavailable. Select an identifiable context before recording evidence.');
        }
        if ($prior && $action!=='retest') {
            if (($previous['retest']??false) && $old['retest']!==$row['retest']) {
                throw new InputError('Keep the original retest reference. A new retest requires fresh evidence.');
            }
            if ($form['tester']!=='' && $form['tester']!==($previous['tester']??'')) {
                throw new InputError('Keep the original tester attribution. Enter a new tester only for a retest.');
            }
        }
        $same=$prior && self::sameResult($old,$row);
        if ($action==='reuse') {
            if (!$same || $old['manual_status']!=='Pass' || $old['review']!=='Reviewed' ||
                $row['review']!=='Reviewed' || $row['deviation']!=='' || $row['exception']!=='' ||
                $old['deviation']!=='' || $old['exception']!=='') {
                throw new InputError('Reuse requires an unchanged, reviewed Pass with its original evidence and no open issues.');
            }
            if (in_array('',$decision,true) || $form['reviewed_on']<$row['manual_date'] ||
                $form['reviewed_on']<$context['baseline_date'] || $form['reviewed_on']>gmdate('Y-m-d')) {
                throw new InputError('Supply the reviewer role or code, decision reference, rationale and a valid date on or after the evidence and baseline, no later than today UTC.');
            }
            if ($previous && ($previous['decision']['decision_ref']??'')===$form['decision_ref']) {
                throw new InputError('Use a new controlled reference for this reuse decision.');
            }
            // Legacy passes have no verifiable original cycle or release. Keep them unknown.
            $record=$previous??['origin'=>null,'revision'=>$next['parent'],'tester'=>'','retest'=>false,
                'result'=>self::resultKey($row)];
            $record['decision']=$decision+['context'=>$context,'revision'=>$next['id']];
            $cycle['records'][$id]=$record;
        } elseif ($action==='keep' && $prior) {
            if (!$same) throw new InputError('Record a retest with new evidence, or clear the earlier outcome first.');
            // A normal save, including a confirmation checkbox, cannot rebind evidence.
        } else {
            $retest=$action==='retest';
            if ($retest && (!$prior || $form['tester']==='' || $row['retest']==='' || $row['retest']===$old['retest'])) {
                throw new InputError('A retest needs an existing result, a tester role or code and a new retest reference.');
            }
            $last=$prior?['date'=>$old['manual_date'],'references'=>$old['references']]:($cycle['cleared'][$id]??null);
            if ($last && ($row['manual_date']<$last['date'] || array_intersect($last['references'],$row['references']))) {
                throw new InputError('Record a new outcome with fresh evidence IDs and a date no earlier than the prior execution.');
            }
            if ($retest && $row['manual_date']<$context['baseline_date']) throw new InputError('The retest predates this baseline.');
            $cycle['records'][$id]=['origin'=>$context,'revision'=>$next['id'],'tester'=>$form['tester'],
                'retest'=>$retest,'result'=>self::resultKey($row,$retest),'decision'=>null];
            unset($cycle['cleared'][$id]);
        }
        return $cycle;
    }

    /** Resolve local results against this report selection, retaining the raw result on the row. */
    public static function describe(array $library,array $row,array $context): array
    {
        if ($row['manual_status']==='Not Run') return [];
        $record=$library['cycle']['records'][$row['id']]??null;
        $origin=$record['origin']??null;
        $decision=$record['decision']??null;
        $state='Historical';
        if (self::known($context) && $decision && $decision['context']===$context) {
            $state='Reused';
        } elseif (self::known($context) && $origin===$context && $row['manual_date']>=$context['baseline_date']) {
            $state=$record['retest']?'Retested':'Current';
        }
        return [
            'state'=>$state,'original_change'=>$origin['change_reference']??'','original_scope'=>$origin['scope']??'',
            'original_release'=>$origin['release']??'','original_baseline'=>$origin['baseline']??'',
            'original_baseline_date'=>$origin['baseline_date']??'','original_cycle'=>$origin['cycle_id']??'',
            'source_revision'=>$record['revision']??'','tester'=>$record['tester']??'',
            'reviewer'=>$state==='Reused'?$decision['reviewer']:'',
            'reviewed_on'=>$state==='Reused'?$decision['reviewed_on']:'',
            'decision_ref'=>$state==='Reused'?$decision['decision_ref']:'',
            'reason'=>$state==='Reused'?$decision['reason']:'',
            'decision_revision'=>$state==='Reused'?$decision['revision']:''
        ];
    }

    private static function id($id): bool
    {
        return is_string($id) && preg_match('/^[a-f0-9]{24}$/D',$id)===1;
    }

    private static function validContext($context): bool
    {
        if (!is_array($context) || array_keys($context)!==['cycle_id','change_reference','scope','release','baseline','baseline_date']
            || !self::id($context['cycle_id'])) return false;
        foreach ($context as $value) if (!is_string($value)) return false;
        return Library::plain($context['change_reference'],1200)===$context['change_reference']
            && $context['scope']!=='' && Library::plain($context['scope'],120)===$context['scope']
            && (in_array($context['release'],['','Unavailable'],true) || Facts::version($context['release']))
            && ($context['baseline']==='' ? $context['baseline_date']==='' :
                preg_match('~^(review|profile|self)/[a-f0-9]{24}$~D',$context['baseline']) && self::date($context['baseline_date']));
    }

    /** Validate the stored binding independently of the current host, clock and active catalogue. */
    public static function validate(array $library): void
    {
        $cycle=$library['cycle'];
        $rows=$library['requirements'];
        $error=new InputError('Malformed local evidence history.');
        if (!is_array($cycle) || array_keys($cycle)!==['id','owners','records','cleared'] || !self::id($cycle['id'])) throw $error;
        foreach (['owners','records','cleared'] as $key) {
            if (!is_array($cycle[$key]) || array_diff_key($cycle[$key],$rows)) throw $error;
        }
        foreach ($cycle['owners'] as $role) if (!is_string($role) || Library::plain($role,120)!==$role) throw $error;
        foreach ($cycle['cleared'] as $id=>$record) {
            if (!is_array($record) || array_keys($record)!==['date','references'] || !is_string($record['date']) ||
                !self::date($record['date']) || !is_array($record['references']) || !$record['references'] ||
                count($record['references'])>16 || $rows[$id]['manual_status']!=='Not Run') throw $error;
            foreach ($record['references'] as $ref) if (!is_string($ref) || !preg_match('/^[A-Za-z][A-Za-z0-9._-]{0,47}$/D',$ref)) throw $error;
        }
        foreach ($cycle['records'] as $id=>$record) {
            $row=$rows[$id];
            if (!is_array($record) || array_diff_key($record,array_flip(['origin','revision','tester','retest','result','decision'])) ||
                count($record)!==6 || !self::id($record['revision']) || !is_string($record['tester']) ||
                Library::plain($record['tester'],48)!==$record['tester'] || !is_bool($record['retest']) ||
                ($record['retest'] && ($record['tester']==='' || $row['retest']==='' || $record['origin']===null)) ||
                $row['manual_status']==='Not Run' || $record['result']!==self::resultKey($row,$record['retest']) ||
                ($record['origin']===null ? $record['decision']===null : !self::validContext($record['origin']))) throw $error;
            $d=$record['decision'];
            if ($d===null) continue;
            if (!is_array($d) || array_keys($d)!==array_merge(self::DECISION,['context','revision']) ||
                !self::id($d['revision']) || !self::validContext($d['context']) || $row['manual_status']!=='Pass') throw $error;
            $fields=self::fields($d);
            foreach (self::DECISION as $key) if ($fields[$key]==='' || $fields[$key]!==$d[$key]) throw $error;
            if ($d['reviewed_on']<$row['manual_date'] || $d['reviewed_on']<$d['context']['baseline_date']) throw $error;
        }
    }
}
