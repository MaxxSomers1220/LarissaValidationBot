<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

use RigbysCloud\LarissaExternalModule\Evidence;
require_once __DIR__.'/Review.php';

/** One immutable assessment for all views. No framework, configuration or execution calls. */
final class Packet
{
    private const VERSION='0.6.1';
    private const FINDING_STATUSES=['Warning','Fail','Error','Not Verified'];
    public const CODES=['VMP','IQ','OQ','PQ','RTM','RISK','VSR','CHG','EVID'];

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
        string $category='All',?array $previousLibrary=null,int $revision=1): array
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
                || strtotime($baseline['started_utc'])>strtotime($current['started_utc'])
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
        $changes=self::changes($runs[0]??null,$baseline,$mapping);
        $findings=['requirements'=>$unresolved,'technical'=>$technical,
            'comparison_gaps'=>self::comparisonGaps($runs[0]??null,$baseline,$changes)];
        $review=Review::build($library,$rows,$findings,$previousLibrary);
        $criteria_changes=self::criteriaChanges($previousLibrary,$library,$category);
        $previous_library=$previousLibrary['id']??'';
        // Stable identities across formats and previews of the same selections.
        $id=substr(hash('sha256',json_encode([self::VERSION,$library,$runs,$baseline,$scope,$category,$previous_library,$revision],JSON_THROW_ON_ERROR)),0,24);
        $documents=[];
        foreach (self::CODES as $code) $documents[$code]='LAR-'.($example?'SAMPLE-':'').$code.'-'.$id;
        $created=gmdate('c');
        return ['schema'=>1,'document_status'=>'For review','approval'=>'No approval or release authorization',
            'renderer_version'=>self::VERSION]+compact('id','revision','created','scope','category','site','example',
            'library','context','runs','baseline','rows','summary','findings','review','changes','documents','previous_library','criteria_changes');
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
        $gaps=[];
        foreach ($changes as $change) {
            if (in_array($change['comparison'],['Outside current scope','New in scope','Library changed · review comparability'],true)) {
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

    private static function changes(?array $run,?array $base,array $mapping): array
    {
        if (!$run || !$base) return [];
        $changes=[];
        foreach ($run['rows']+$base['rows'] as $scoped_id=>$row) {
            $new=$run['rows'][$scoped_id]??null; $old=$base['rows'][$scoped_id]??null;
            $actual=$new['actual']??'—'; $previous=$old['actual']??'—';
            $expected=$new['expected']??'—'; $previous_expected=$old['expected']??'—';
            $status=$new['display_status']??'Not Run'; $previous_status=$old['display_status']??'Not Run';
            $native=$run['baseline']===$base['id'] && !empty($new['comparison']);
            $unresolved=!in_array($status,['Observed','Pass','Not Applicable'],true);
            $rank=['Pass'=>0,'Warning'=>1,'Fail'=>2];
            $comparison=match (true) {
                !$old=>'New in scope', !$new=>'Outside current scope',
                $previous_expected!==$expected=>'Policy changed',
                !$native && ($run['library_version']!==$base['library_version'] ||
                    ($run['fingerprint']??'')!==($base['fingerprint']??'') ||
                    ($old['check_revision']??null)!==($new['check_revision']??null))=>'Library changed · review comparability',
                $native && $new['comparison']!=='Unchanged'=>$new['comparison'],
                $unresolved && $previous_status===$status && $previous===$actual=>'Unresolved in both',
                in_array($status,['Error','Not Verified'],true)=>'Unavailable',
                isset($rank[$status],$rank[$previous_status]) && $rank[$status]>$rank[$previous_status]=>'Regression',
                $native=>'Unchanged',
                $previous!==$actual || $status!==$previous_status=>'Changed',
                default=>'Unchanged'
            };
            $changes[]=compact('scoped_id','previous','actual','previous_expected','expected','status','previous_status','comparison')
                +['requirements'=>$mapping[$scoped_id]??[]];
        }
        return $changes;
    }
}
