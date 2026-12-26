<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

use RigbysCloud\LarissaExternalModule\Evidence;
require_once __DIR__.'/Review.php';

/** One immutable assessment for all views. No framework, configuration or execution calls. */
final class Packet
{
    private const VERSION='0.6.0';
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
        $evidence=$kinds=[];
        foreach ($runs as $run) {
            self::assertRun($run,$site);
            if (isset($kinds[$run['kind']])) throw new InputError('Choose one current run per evidence source.');
            if ($run['redcap_version']!==$runs[0]['redcap_version']) throw new InputError('Current runs must share a REDCap version. Use a baseline for another release.');
            $kinds[$run['kind']]=true;
            $evidence+=$run['rows'];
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
        $rows=$used=$facts=[];
        $summary=array_fill_keys(['applicable','verified','unresolved','deferred','not_run','excluded','observed','facts','historical'],0);
        foreach ($library['requirements'] as $id=>$req) {
            if ($category!=='All' && $req['category']!==$category) continue;
            $linked=array_values(array_intersect_key($evidence,array_flip($req['checks'])));
            $local=LocalEvidence::describe($library,$req,$context);
            $owner=$library['cycle']['owners'][$id]??'';
            [$status,$actual,$gaps]=self::assess($req,$linked,$local);
            $unique=array_unique(array_column($linked,'fact'));
            if ($req['applicability']!=='Not Applicable') foreach ($unique as $key) $facts[$key]=true;
            // A contradictory reading from another selected scope needs investigation.
            if ($status==='Pass' && $req['method']===Evidence::VERIFICATION) {
                foreach ($evidence as $other) {
                    if (in_array($other['fact'],$unique,true) &&
                        in_array($other['display_status'],['Warning','Fail','Error','Not Verified'],true)) {
                        $status='Not Verified';
                        $gaps[]='Reconcile the conflicting current finding for '.$other['scoped_id'].' before relying on this fact.';
                    }
                }
            }
            // Multiple scopes can describe a single observation. Do not award another
            // technical pass when the same facts have already supplied all the proof.
            if ($status==='Pass' && $req['method']===Evidence::VERIFICATION) {
                if (!array_diff($unique,array_keys($used))) {
                    $status='Observed';
                    $gaps[]='The same technical facts already support another criterion. Obtain independent evidence or consolidate mappings.';
                } else {
                    foreach ($unique as $key) $used[$key]=true;
                }
            }
            $verified=$status==='Pass';
            $rows[$id]=$req+['status'=>$status,'actual'=>$actual,'evidence'=>$linked,'gaps'=>$gaps,'verified'=>$verified,
                'local'=>$local,'owner'=>$owner];
            if (($local['state']??'')==='Historical') ++$summary['historical'];
            if ($req['applicability']==='Not Applicable') { ++$summary['excluded']; continue; }
            ++$summary['applicable'];
            if ($verified) ++$summary['verified'];
            if ($req['applicability']==='Deferred') ++$summary['deferred'];
            if ($status==='Not Run') ++$summary['not_run'];
            if ($status==='Observed') ++$summary['observed'];
        }
        $summary['facts']=count($facts);
        $summary['unresolved']=$summary['applicable']-$summary['verified'];
        $summary['incomplete']=!$summary['applicable'] || $summary['unresolved']>0;
        $changes=self::changes($runs[0]??null,$baseline,$rows);
        $findings=self::findings($rows,$runs,$baseline,$changes);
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
        if (!EvidenceReader::labelled($site) || $run['site']!==$site ||
            !in_array($run['kind'],['review','profile','self'],true) || !preg_match('/^[a-f0-9]{24}$/D',$run['id'])) {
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
            if (in_array($status,['Warning','Fail','Error','Not Verified'],true)) $gaps[]='Resolve the local finding and document follow-up.';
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

    /** One register for the summary, standalone change report and exports. Keep technical
     * observations separate from the count of qualified requirements. */
    private static function findings(array $rows,array $runs,?array $baseline,array $changes): array
    {
        $requirements=$technical=$comparison_gaps=$mapping=[];
        foreach ($rows as $id=>$row) {
            if (!$row['verified'] && $row['applicability']!=='Not Applicable') $requirements[]=$id;
            foreach ($row['checks'] as $check) $mapping[$check][]=$id;
        }
        foreach ($runs as $i=>$run) {
            foreach ($run['rows'] as $check=>$item) {
                if (in_array($item['display_status'],['Warning','Fail','Error','Not Verified'],true)) {
                    $technical[]=$item+['requirements'=>$mapping[$check]??[],'primary'=>$i===0];
                }
            }
        }
        if (!$runs) $comparison_gaps[]='No comparison run selected. Technical impact has not been evaluated.';
        elseif (!$baseline) $comparison_gaps[]=($runs[0]['baseline']!==''
            ? 'Original baseline unavailable · '.$runs[0]['baseline'] : 'No baseline selected').'. Changes cannot be assessed.';
        else {
            foreach ($changes as $change) {
                if (in_array($change['comparison'],['Outside current scope','New in scope','Library changed · review comparability'],true)) {
                    $comparison_gaps[]=$change['scoped_id'].' · '.$change['comparison'].'. Assess the impact separately.';
                }
            }
        }
        return compact('requirements','technical','comparison_gaps');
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

    private static function changes(?array $run,?array $base,array $requirements): array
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
            $mapped=[];
            foreach ($requirements as $id=>$req) if (in_array($scoped_id,$req['checks'],true)) $mapped[]=$id;
            $changes[]=compact('scoped_id','previous','actual','previous_expected','expected','status','previous_status','comparison')+['requirements'=>$mapped];
        }
        return $changes;
    }
}
