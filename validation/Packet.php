<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

use RigbysCloud\LarissaExternalModule\Evidence;
require_once __DIR__.'/Review.php';

/** One immutable assessment for all views. No framework, configuration or execution calls. */
final class Packet
{
    private const VERSION='0.7.0';
    private const FINDING_STATUSES=['Warning','Fail','Error','Not Verified'];
    public const CODES=['VMP','IQ','OQ','PQ','RTM','RISK','VSR','CHG','EVID'];

    /** Scoped results include repeated readings. Requirement coverage is assessed separately. */
    public static function displayCounts(array $runs): array
    {
        $counts=[];
        foreach ($runs as $run) {
            foreach ($run['rows'] as $row) {
                $label=$row['display_status'];
                $counts[$label]=($counts[$label]??0)+1;
            }
        }
        return $counts;
    }

    /** Group executed tests only, including the unmapped ones. Never count these as requirements. */
    public static function testGroups(array $runs): array
    {
        $groups=[];
        foreach ($runs as $run) {
            if ($run['kind']!=='profile') continue;
            foreach ($run['rows'] as $id=>$row) {
                if (isset($row['test_group'])) $groups[$row['test_group']][$id]=$row;
            }
        }
        return $groups;
    }

    public static function build(array $library,array $runs=[],?array $baseline=null,string $scope='',
        string $category='All',?array $previousLibrary=null,int $revision=1,array $selection=[]): array
    {
        Library::validate($library);
        $site=$library['site'];
        $example=$library['example'];
        if (!in_array($category,array_merge(['All'],Library::CATEGORIES),true)) throw new InputError('Unknown qualification scope.');
        if ($previousLibrary!==null) {
            Library::validate($previousLibrary);
            if ($previousLibrary['site']!==$site || $previousLibrary['example']!==$example ||
                $previousLibrary['revision']>=$library['revision']) throw new InputError('Select an earlier revision for the same site.');
        }
        $kinds=[];
        foreach ($runs as $run) {
            self::assertRun($run,$site);
            if (isset($kinds[$run['kind']])) throw new InputError('Choose one current run per evidence source.');
            if ($run['redcap_version']!==$runs[0]['redcap_version']) throw new InputError('Current runs must share a REDCap version. Use a baseline for another release.');
            $kinds[$run['kind']]=true;
        }
        if ($baseline!==null) {
            self::assertRun($baseline,$site);
            $current=$runs[0]??null;
            if (!$current || $baseline['kind']!==$current['kind'] || $baseline['id']===$current['id']
                || self::time($baseline['started_utc'])>self::time($current['started_utc'])
                || ($current['baseline']!=='' && $current['baseline']!==$baseline['id'])) {
                throw new InputError('Select an earlier, distinct baseline from the primary scope. A recorded comparison must use its original baseline.');
            }
        }

        $context=LocalEvidence::context($library,$scope,$runs,$baseline);
        $scope=$context['scope'];
        $requirements=$category==='All' ? $library['requirements'] :
            array_filter($library['requirements'],static fn($row)=>$row['category']===$category);
        [$mapping,$links,$technical]=self::index($requirements,$runs);
        $rows=$used=$facts=$unresolved=$conflicts=[];
        foreach ($technical as $position=>$item) $conflicts[$item['fact']][$position]=$item['scoped_id'];
        $summary=array_fill_keys(['applicable','verified','unresolved','deferred','not_run','excluded','observed','facts','historical'],0);
        foreach ($requirements as $id=>$req) {
            $linked=$links[$id]??[];
            $local=LocalEvidence::describe($library,$req,$context);
            $owner=$library['cycle']['owners'][$id]??'';
            [$status,$actual,$gaps]=self::assess($req,$linked,$local);
            $unique=array_fill_keys(array_column($linked,'fact'),true);
            if ($req['applicability']!=='Not Applicable') $facts+=$unique;
            if ($status==='Pass' && $req['method']===Evidence::VERIFICATION) {
                // Include conflicting readings from unmapped scopes, in original evidence order.
                $matches=[];
                foreach ($unique as $fact=>$_) $matches+=$conflicts[$fact]??[];
                if ($matches) {
                    ksort($matches);
                    foreach ($matches as $check) $gaps[]='Reconcile the conflicting current finding for '.$check.' before relying on this fact.';
                    $status='Not Verified';
                } elseif (!array_diff_key($unique,$used)) {
                    $status='Observed';
                    $gaps[]='The same technical facts already support another criterion. Obtain independent evidence or consolidate mappings.';
                } else {
                    $used+=$unique;
                }
            }
            $verified=$status==='Pass';
            $rows[$id]=$req+['status'=>$status,'actual'=>$actual,'evidence'=>$linked,'gaps'=>$gaps,'verified'=>$verified,
                'local'=>$local,'owner'=>$owner];
            if (($local['state']??'')==='Historical') ++$summary['historical'];
            if ($req['applicability']==='Not Applicable') { ++$summary['excluded']; continue; }
            ++$summary['applicable'];
            if ($verified) ++$summary['verified'];
            else $unresolved[]=$id;
            if ($req['applicability']==='Deferred') ++$summary['deferred'];
            if ($status==='Not Run') ++$summary['not_run'];
            if ($status==='Observed') ++$summary['observed'];
        }
        $summary['facts']=count($facts);
        $summary['unresolved']=count($unresolved);
        $summary['incomplete']=!$summary['applicable'] || $summary['unresolved']>0;
        [$changes,$analysis]=self::changes($runs[0]??null,$baseline,$mapping);
        $findings=['requirements'=>$unresolved,'technical'=>$technical,
            'comparison_gaps'=>self::comparisonGaps($runs[0]??null,$baseline,$changes)];
        $review=Review::build($library,$rows,$findings,$previousLibrary);
        $criteria_changes=self::criteriaChanges($previousLibrary,$library,$category);
        $previous_library=$previousLibrary['id']??'';
        // Stable identities across formats and previews of the same selections.
        $identity=[self::VERSION,$library,$runs,$baseline,$scope,$category,$previous_library,$revision];
        if ($selection) $identity[]=$selection;
        $id=substr(hash('sha256',json_encode($identity,JSON_THROW_ON_ERROR)),0,24);
        $documents=[];
        foreach (self::CODES as $code) $documents[$code]='LAR-'.($example?'SAMPLE-':'').$code.'-'.$id;
        $created=gmdate('c');
        return ['schema'=>1,'document_status'=>'For review','approval'=>'No approval or release authorization',
            'renderer_version'=>self::VERSION]+compact('id','revision','created','scope','category','site','example',
            'library','context','runs','baseline','rows','summary','findings','review','changes','analysis','documents',
            'previous_library','criteria_changes')+($selection ? compact('selection') : []);
    }

    private static function time(string $utc): int
    {
        $time=strtotime($utc);
        if ($time===false || !in_array($utc,[gmdate('Y-m-d\TH:i:s\Z',$time),gmdate('c',$time)],true)) {
            throw new InputError('A comparison needs two valid UTC run timestamps.');
        }
        return $time;
    }

    private static function assertRun(array $run,string $site): void
    {
        if (!Library::labelled($site) || $run['site']!==$site ||
            !in_array($run['kind'],['review','profile','self'],true) || !Evidence::validId($run['id'])) {
            throw new InputError('Evidence must have the same explicit environment and instance alias.');
        }
        foreach ($run['rows'] as $key=>$item) {
            if ($key!==$item['scoped_id'] || !str_starts_with($key,$run['kind'].'/') ||
                $item['run_id']!==$run['id'] || $item['document_id']!==$run['document_id'] ||
                $item['environment_label'].' / '.$item['instance_alias']!==$site ||
                $item['redcap_version']!==$run['redcap_version'] || $item['library_version']!==$run['library_version'] ||
                $item['module_version']!==$run['module_version']) throw new InputError('Evidence provenance is inconsistent.');
        }
    }

    private static function assess(array $req,array $linked,array $local): array
    {
        if ($req['applicability']==='Not Applicable') return ['Not Applicable','Excluded by site',[]];
        if ($req['applicability']==='Deferred') return ['Not Verified','Deferred',['Deferred by site. Record a follow-up decision.']];
        $gaps=[];
        if ($req['deviation']!=='' || $req['exception']!=='') $gaps[]='Deviation or exception needs disposition and retest.';
        if ($req['review']==='Needs action') $gaps[]='Local review requires action.';
        $manual=in_array($req['method'],[Evidence::MANUAL,'Documentary evidence review'],true);
        if ($manual) {
            $status=$req['manual_status'];
            if (($local['state']??'')==='Historical') {
                $gaps[]=$status==='Pass'
                    ? 'Prior evidence only. Retest or document why the original result applies to this change and scope.'
                    : 'Historical finding. Review the impact and document a retest in this cycle.';
            }
            if ($status==='Not Run') $gaps[]='Local procedure or document review has not been performed.';
            if (!$req['procedures'] || $req['procedure']==='') $gaps[]='Document the local procedure and its identifier.';
            if (!$req['references']) $gaps[]='Retain an external evidence reference.';
            if ($req['manual_actual']==='' || $req['manual_date']==='') $gaps[]='Outcome or execution date missing.';
            if ($req['review']!=='Reviewed' && $status==='Pass') $gaps[]='Local review pending.';
            if ($status==='Pass' && $gaps) $status='Not Verified';
            if (in_array($status,self::FINDING_STATUSES,true)) $gaps[]='Resolve the local finding and document follow-up.';
            return [$status,$req['manual_actual']!==''?$req['manual_actual']:'No local outcome recorded',$gaps];
        }
        if (!$linked) return ['Not Run','No matched observation',array_merge($gaps,[
            $req['checks'] ? 'Select retained evidence for the mapped checks.' : 'No checks mapped.'])];
        $missing=array_diff($req['checks'],array_column($linked,'scoped_id'));
        if ($missing) $gaps[]='Missing selected evidence for '.implode(', ',$missing).'.';
        $actual=implode(' / ',array_unique(array_column($linked,'actual')));
        $labels=array_column($linked,'display_status');
        foreach (['Error','Fail','Warning','Not Verified','Not Applicable'] as $bad) {
            if (in_array($bad,$labels,true)) {
                $gaps[]='Mapped result is '.$bad.'. Review the underlying evidence.';
                return [$bad==='Not Applicable'?'Not Verified':$bad,$actual,$gaps];
            }
        }
        if ($req['category']!=='IQ' || $req['mode']!=='Exact technical criterion' || $req['method']!==Evidence::VERIFICATION) {
            $gaps[]='Technical readings support review only. Provide verification of the local criterion.';
            return [$missing?'Not Verified':'Observed',$actual,$gaps];
        }
        foreach ($linked as $e) {
            if ($e['display_status']!=='Pass' || $e['status']!=='Pass' || $e['verification_method']!==Evidence::VERIFICATION) {
                $gaps[]='Observation alone cannot establish this requirement.';
                return [$missing?'Not Verified':'Observed',$actual,$gaps];
            }
            if (trim($e['actual'])==='' || in_array('Not recorded',[$e['document_id'],$e['module_version']],true)
                || trim($e['executed_utc'])==='') $gaps[]='Insufficient recorded evidence for '.$e['scoped_id'].'.';
            if ($req['expected']!==$e['expected']) $gaps[]='The recorded expectation differs from the mapped criterion for '.$e['scoped_id'].'.';
        }
        if ($req['review']!=='Reviewed') $gaps[]='Review the exact technical mapping for this revision.';
        return [$gaps?'Not Verified':'Pass',$actual,$gaps];
    }

    /** Index the selected scope once. Keep evidence in run order and include unmapped findings. */
    private static function index(array $requirements,array $runs): array
    {
        $mapping=$links=$technical=[];
        foreach ($requirements as $id=>$row) {
            foreach ($row['checks'] as $check) $mapping[$check][]=$id;
        }
        foreach ($runs as $i=>$run) {
            foreach ($run['rows'] as $check=>$item) {
                $ids=$mapping[$check]??[];
                foreach ($ids as $id) $links[$id][]=$item;
                if (in_array($item['display_status'],self::FINDING_STATUSES,true)) {
                    $technical[]=$item+['requirements'=>$ids,'primary'=>$i===0];
                }
            }
        }
        return [$mapping,$links,$technical];
    }

    private static function comparisonGaps(?array $run,?array $baseline,array $changes): array
    {
        if (!$run) return ['No comparison run selected. Technical impact has not been evaluated.'];
        if (!$baseline) return [($run['baseline']!==''
            ? 'Original baseline unavailable · '.$run['baseline'] : 'No baseline selected').'. Changes cannot be assessed.'];
        if (!$changes) return ['Insufficient retained rows for a technical comparison.'];
        $gaps=[];
        foreach ($changes as $change) {
            if ($change['group']==='scope') {
                $gaps[]=$change['scoped_id'].' · '.$change['comparison'].'. Assess the impact separately.';
            }
        }
        return $gaps;
    }

    private static function criteriaChanges(?array $prior,array $current,string $category): array
    {
        if (!$prior) return [];
        $out=[];
        $before=$prior['requirements'];
        $after=$current['requirements'];
        foreach ($before+$after as $id=>$row) {
            if ($category!=='All' && ($before[$id]['category']??'')!==$category && ($after[$id]['category']??'')!==$category) continue;
            if (!isset($before[$id])) { $out[]=$id.' added to the library'; continue; }
            if (!isset($after[$id])) { $out[]=$id.' removed from scope'; continue; }
            foreach ([...Library::DEFINITION,'risk'] as $key) {
                $old=$before[$id][$key]; $new=$after[$id][$key];
                if ($old!==$new) $out[]=$id.' · '.$key.' · '.(is_array($old)?implode(', ',$old):$old).' → '.(is_array($new)?implode(', ',$new):$new);
            }
        }
        return $out;
    }

    /** Each primary check belongs to one group. Ordering sets the review order in the change report. */
    private const FOLLOW_UP=[
        'regression'=>'Investigate the changed result and repeat the check.',
        'unavailable'=>'Restore the evidence source and repeat the check.',
        'policy'=>'Confirm the target and reassess against the intended criterion.',
        'scope'=>'Establish a comparable baseline before inferring a trend.',
        'changed'=>'Review the impact of the changed reading.',
        'improved'=>'Confirm recovery and disposition of any earlier finding.',
        'persistent'=>'Review the outstanding finding and retest.',
        'unchanged'=>''
    ];

    /** Clock capture is expected to advance. Only ignore that suffix on successful zone readings. */
    private static function reading(array $row): string
    {
        if ($row['scoped_id']!=='profile/ENV-04' || $row['display_status']!=='Pass') return $row['actual'];
        return preg_replace('/ \d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:Z|[+-]\d\d:\d\d)$/D','',$row['actual']);
    }

    /** Reconcile the two frozen snapshots. Source comparison labels stay intact on the source rows. */
    private static function changes(?array $run,?array $base,array $mapping): array
    {
        $counts=array_fill_keys(array_keys(self::FOLLOW_UP),0);
        $available=!empty($run['rows']) && !empty($base['rows']);
        $changes=$affected=[];
        if (!$available) return [[],compact('available','counts','affected')];
        $fingerprint=$run['fingerprint']??'';
        $sameLibrary=$run['library_version']===$base['library_version'];
        $comparable=$run['kind']==='review' ? $sameLibrary
            : ($sameLibrary || $run['baseline']===$base['id']) && $fingerprint!=='' && $fingerprint===($base['fingerprint']??'');
        $rank=['Pass'=>0,'Warning'=>1,'Fail'=>2];
        foreach ($run['rows']+$base['rows'] as $scoped_id=>$row) {
            $new=$run['rows'][$scoped_id]??null; $old=$base['rows'][$scoped_id]??null;
            $actual=$new['actual']??'—'; $previous=$old['actual']??'—';
            $expected=$new['expected']??'—'; $previous_expected=$old['expected']??'—';
            $status=$new['display_status']??'Not Run'; $previous_status=$old['display_status']??'Not Run';
            $same=$old && $new && $status===$previous_status && self::reading($old)===self::reading($new);
            $ranked=isset($rank[$status],$rank[$previous_status]);
            [$group,$comparison]=match (true) {
                !$old=>['scope','New in scope'],
                !$new=>['scope','Outside current scope'],
                !$comparable || ($old['check_revision']??null)!==($new['check_revision']??null)
                    || $old['fact']!==$new['fact']=>['scope','Library changed · review comparability'],
                $previous_expected!==$expected=>['policy','Policy changed'],
                $old['verification_method']!==$new['verification_method']=>['scope','Verification method changed'],
                $new['verification_method']==='Not recorded'=>['scope','Verification method unavailable'],
                $same && in_array($status,self::FINDING_STATUSES,true)=>['persistent','Unresolved in both'],
                $same=>['unchanged','Unchanged'],
                in_array($status,['Error','Not Verified'],true)
                    && in_array($previous_status,['Observed','Pass','Warning','Fail'],true)=>['unavailable','Evidence lost'],
                $ranked && $rank[$status]>$rank[$previous_status]=>['regression','Regression'],
                $ranked && $rank[$status]<$rank[$previous_status]=>['improved','Improvement'],
                in_array($status,['Observed','Pass'],true)
                    && in_array($previous_status,['Error','Not Verified'],true)=>['improved','Evidence restored'],
                default=>['changed','Changed']
            };
            ++$counts[$group];
            $requirements=$mapping[$scoped_id]??[];
            if ($group!=='unchanged' && $group!=='persistent') $affected+=array_fill_keys($requirements,true);
            $changes[]=compact('scoped_id','previous','actual','previous_expected','expected','status','previous_status',
                'comparison','requirements','group')+['follow_up'=>self::FOLLOW_UP[$group]]+array_intersect_key($row,['check_name'=>true]);
        }
        $affected=array_keys($affected);
        return [$changes,compact('available','counts','affected')];
    }
}
