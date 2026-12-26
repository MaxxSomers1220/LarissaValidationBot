<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

/**
 * Reconcile the selected snapshots. Review questions do not change verification
 * results, determine acceptable risk or imply that an issue has been closed.
 */
final class Review
{
    private const PLAN=[
        'scope'=>'scope','intended_use'=>'intended use','responsibilities'=>'responsibilities',
        'strategy'=>'strategy','acceptance'=>'acceptance rules','maintenance'=>'maintenance',
        'retention'=>'retention','change_control'=>'change control'
    ];
    private const CHANGE=[
        'change_reference'=>'change reference','change_scope'=>'impact and scope','justification'=>'justification',
        'authorization_ref'=>'authorization reference','implementation'=>'implementation','rollback'=>'rollback',
        'closure_ref'=>'closure reference','review'=>'review notes','disposition'=>'proposed disposition'
    ];

    private static function missing(array $plan,array $fields): array
    {
        return array_values(array_filter($fields,static fn($key)=>($plan[$key]??'')==='',ARRAY_FILTER_USE_KEY));
    }

    public static function build(array $library,array $rows,array $findings,?array $previous): array
    {
        $outside=array_keys(array_diff_key($library['requirements'],$rows));
        $unresolved=array_intersect_key($rows,array_flip($findings['requirements']));
        $high=$owners=$actions=$risks=$attribution=$issues=[];
        foreach ($rows as $id=>$row) {
            if ($row['deviation']!=='' || $row['exception']!=='') $issues[]=$id;
            if ($row['applicability']==='Not Applicable') continue;
            if ($row['risk']==='Unrated' || $row['rationale']==='') $risks[]=$id;
            if ($row['local'] && $row['local']['tester']==='') $attribution[]=$id;
            if (!isset($unresolved[$id])) continue;
            if ($row['risk']==='High') $high[]=$id;
            if ($row['owner']==='') $owners[]=$id;
            if ($row['remaining']==='') $actions[]=$id;
        }
        $items=[];
        $add=static function(string $area,string $item,string $action,array $requirements=[]) use (&$items): void {
            $items[]=compact('area','item','action','requirements');
        };
        if (!array_filter($rows,static fn($r)=>$r['applicability']!=='Not Applicable')) {
            $add('Scope','No applicable requirements','Define a reviewable scope.');
        }
        if ($outside) $add('Scope','Outside this selection','Check the omitted requirements before using this subset.',$outside);
        if ($high) $add('Risk','High risk and unresolved','Prioritize the affected workflows.',$high);
        if ($issues) $add('Issues','Deviation or exception recorded','Check impact and documented disposition.',$issues);
        if ($owners) $add('Ownership','Unassigned follow-up','Assign a responsible role.',$owners);
        if ($actions) $add('Action','Next step missing','Record the remaining work.',$actions);
        if ($risks) $add('Risk','Rating or rationale missing','Document the site risk assessment.',$risks);
        if ($attribution) $add('Evidence','Tester role or code missing','Verify attribution in the source record.',$attribution);
        $technical=count($findings['technical']);
        if ($technical) {
            $unmapped=count(array_filter($findings['technical'],static fn($v)=>!$v['requirements']));
            $add('Technical',$technical.($technical===1?' finding':' findings')." · $unmapped unmapped",'Investigate the selected readings and their impact.');
        }
        if ($findings['comparison_gaps']) $add('Comparison','Technical comparison limited','Check the comparison limits.');
        if (!$previous) $add('Comparison','No earlier requirements revision','Use a prior revision, if available, to trace changes and earlier issues.');
        $plan=self::missing($library['plan'],self::PLAN);
        if ($plan) $add('Plan','Missing plan details','Review '.implode(', ',$plan).'.');
        $change=self::missing($library['plan'],self::CHANGE);
        if ($change) $add('Change','Change record incomplete','Check applicability and supply '.implode(', ',$change).'.');

        $prior_issues=$plan_changes=$reference_changes=[];
        if ($previous) {
            foreach (['scope','intended_use','strategy','acceptance','change_reference','change_scope'] as $key) {
                $from=$previous['plan'][$key];
                $to=$library['plan'][$key];
                if ($from!==$to) $plan_changes[$key]=['label'=>self::PLAN[$key]??self::CHANGE[$key]]+compact('from','to');
            }
            foreach ($rows as $id=>$row) {
                $old=$previous['requirements'][$id]??null;
                if (!$old) continue;
                if ($old['references']!==$row['references']) {
                    $reference_changes[$id]=['from'=>$old['references'],'to'=>$row['references']];
                }
                if ($old['deviation']==='' && $old['exception']==='' &&
                    !in_array($old['manual_status'],['Fail','Error','Warning','Not Verified'],true)) continue;
                // Compare only the two supplied revisions. A passed retest alone never closes a deviation.
                $newRetest=($row['local']['state']??'')==='Retested' && $row['retest']!==$old['retest'] &&
                    $row['manual_date']>=$old['manual_date'] && !array_intersect($row['references'],$old['references']);
                $changed=array_filter(Library::DEFINITION,static fn($field)=>$old[$field]!==$row[$field]);
                $assessment=match (true) {
                    $row['applicability']!=='Applicable'=>'Deferred or excluded. Review the rationale.',
                    $row['deviation']!=='' || $row['exception']!==''=>'Current issue recorded. Check both entries.',
                    (bool)$changed=>'Requirement definition changed. Review comparability.',
                    $newRetest && $row['verified']=>'Passing retest recorded. Confirm disposition externally.',
                    $newRetest=>'Retest recorded. Follow-up remains.',
                    default=>'No distinct current retest shown. Reconcile the earlier finding.'
                };
                $prior_issues[$id]=array_intersect_key($old,array_flip(['manual_status','manual_actual','manual_date',
                    'references','deviation','exception','remediation','retest','procedures']))+[
                        'tester'=>$previous['cycle']['records'][$id]['tester']??'',
                        'owner'=>$previous['cycle']['owners'][$id]??'','assessment'=>$assessment
                    ];
            }
        }
        if ($prior_issues) $add('History','Earlier findings','Trace the response and confirm disposition independently.',array_keys($prior_issues));
        return compact('items','outside','high','owners','actions','issues','plan','change','prior_issues','plan_changes','reference_changes');
    }
}
