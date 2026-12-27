<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

use RigbysCloud\LarissaExternalModule\{Checks, Evidence, Facts, History, LarissaExternalModule, Report};
use RigbysCloud\LarissaExternalModule\Profiles as P;

require_once __DIR__.'/../lib/History.php';
require_once __DIR__.'/../lib/Report.php';
require_once __DIR__.'/../profiles/Store.php';
require_once __DIR__.'/Library.php';

/** Reads retained evidence through existing log adapters. Never calls a probe or evaluator. */
final class EvidenceReader
{
    public function __construct(private LarissaExternalModule $module, private string $site) {}

    /** The expected text is supplied for authoring narrow IQ criteria only. */
    public static function catalogue(string $target,array $services=[],array $required=[]): array
    {
        $out=[];
        foreach (Checks::DEFINITIONS as $id=>$d) {
            $out['review/'.$id]=$d[1].' · '.($id==='ENV-01' ? Facts::versionExpectation($target) : $d[4]);
        }
        foreach (['profile'=>P\library(compact('target','services','required')),'self'=>P\selfChecks([],true)] as $kind=>$defs) {
            foreach ($defs as $id=>$d) $out[$kind.'/'.$id]=$d[1].' · '.$d[5];
        }
        return $out;
    }

    public static function reference(string $ref): array
    {
        if (!preg_match('~^(review|profile|self)/([a-f0-9]{24})$~D',$ref,$matches)) {
            throw new InputError('Select a retained run using the scope and the complete run ID.');
        }
        return [$matches[1],$matches[2]];
    }

    /**
     * Keep recent runs available by label. Only expand the selected evidence and baseline.
     * The history adapters validate every entry in the recent window before selection.
     */
    public function select(array $selected,string $baseline=''): array
    {
        if (!Library::labelled($this->site)) {
            if ($selected || $baseline!=='') throw new InputError('Choose both an environment and an instance alias first.');
            return [[],[],null];
        }
        $requested=array_fill_keys($selected,true);
        if ($baseline!=='') $requested[$baseline]=true;
        $reviews=$profiles=[];
        foreach ($requested as $ref=>$_) {
            [$kind,$id]=self::reference($ref);
            if ($kind==='review') $reviews[$id]=true;
            else $profiles[$id]=true;
        }
        $available=$this->reviews($reviews);
        $primary=$selected[0]??'';
        $repo=new P\LogRepository($this->module);
        $project=function(array $doc) use ($requested,$primary,&$baseline): ?array {
            if (($doc['site']??'')!==$this->site) return null;
            $kind=$doc['profile']==='Self-verification'?'self':'profile';
            $ref=$kind.'/'.$doc['run_id'];
            // The log is newest first. The primary usually identifies its baseline before we reach it.
            if ($baseline==='' && $ref===$primary && $kind==='profile' && $doc['baseline']!=='None') {
                $baseline='profile/'.$doc['baseline'];
            }
            return self::normalize($doc,$kind,isset($requested[$ref]) || $ref===$baseline);
        };
        $recent=$repo->recent($project);
        foreach ($profiles as $id=>$_) {
            if (!array_key_exists($id,$recent) && ($old=$repo->find($id))) $recent[$id]=$project($old);
        }
        // An implicitly linked baseline can be outside the window, expired or out of order.
        if (str_starts_with($baseline,'profile/') && !isset($requested[$baseline])) {
            [, $id]=self::reference($baseline);
            if (empty($recent[$id]['rows'])) {
                $old=$repo->find($id);
                $recent[$id]=$old ? $project($old) : null;
            }
        }
        foreach ($recent as $id=>$run) {
            if ($run) $available[$run['kind'].'/'.$id]=$run;
        }
        if (array_diff_key($requested,$available)) {
            throw new InputError('A selected run is unavailable at this site. Verify the scope, labels and retention.');
        }
        uasort($available,static fn($a,$b)=>strcmp($b['started_utc'],$a['started_utc']));
        $runs=array_map(static fn($ref)=>$available[$ref],$selected);
        return [array_values($available),$runs,$available[$baseline]??null];
    }

    private function reviews(array $requested): array
    {
        $history=new History($this->module);
        $runs=$history->load();
        foreach (array_diff_key($requested,array_column($runs,'id','id')) as $id=>$_) {
            if ($old=$history->find([],$id)) $runs[]=$old;
        }
        if ($history->offline || $history->incomplete) throw new \RuntimeException('Incomplete dashboard history');
        $available=[];
        foreach ($runs as $run) {
            if ($run['site']!==$this->site) continue;
            $key='review/'.$run['id'];
            $selected=isset($requested[$run['id']]);
            $doc=$selected ? Report::document($run,$run) : Report::metadata($run);
            $available[$key]=self::normalize($doc,'review',$selected);
        }
        return $available;
    }

    private static function normalize(array $doc,string $kind,bool $selected): array
    {
        $id=$doc['run_id'];
        [$environment,$alias]=explode(' / ',$doc['site'],2);
        $expectedId='LAR-'.strtoupper($kind).'-'.$id;
        if (($doc['document_id']??$expectedId)!==$expectedId ||
            ($doc['environment_label']??$environment)!==$environment || ($doc['instance_alias']??$alias)!==$alias) {
            throw new \RuntimeException('Inconsistent evidence metadata');
        }
        $run=[
            'id'=>$id,'kind'=>$kind,'site'=>$doc['site'],'document_id'=>$doc['document_id']??'Not recorded',
            'started_utc'=>$doc['started_utc']??gmdate('Y-m-d\TH:i:s\Z',strtotime($doc['executed'])),
            'redcap_version'=>$doc['redcap_version']??$doc['redcap'],
            'module_version'=>$doc['module_version']??'Not recorded',
            'library_version'=>$doc['library_version']??$doc['library'],
            'profile'=>$doc['profile']??'Dashboard review',
            'baseline'=>($doc['baseline']??'None')==='None'?'':$doc['baseline'],
            'fingerprint'=>$doc['library_fingerprint']??'', 'rows'=>[]
        ];
        // Freeze IQ membership only for a known catalogue. Saved packets never consult live definitions.
        $installation=$selected && $kind==='profile' && $run['fingerprint']===P\libraryFingerprint()
            ? array_fill_keys(P\scope('install'),true) : [];
        foreach ($doc['results']??[] as $row) {
            // The adapters already enforce unique source IDs. Don't let an alias override one.
            $check=$kind==='review'?$row['check_id']:$row['id'];
            $scoped=$kind.'/'.$check;
            if (($row['check_id']??$check)!==$check || ($row['scoped_id']??$scoped)!==$scoped) {
                throw new \RuntimeException('Inconsistent check scope');
            }
            if (!$selected) continue;
            $run['rows'][$scoped]=[
                'run_id'=>$id,'scoped_id'=>$scoped,'document_id'=>$run['document_id'],
                'check_revision'=>(string)($row['revision']??'Not recorded'),
                'environment_label'=>$environment,'instance_alias'=>$alias,
                'executed_utc'=>$row['executed_utc']??$row['timestamp'],
                'redcap_version'=>$run['redcap_version'],'module_version'=>$run['module_version'],
                'library_version'=>$run['library_version'],'expected'=>$row['expected'],'actual'=>$row['actual'],
                'status'=>$row['status'],'display_status'=>$row['display_status']??P\displayStatus($row),
                'verification_method'=>$row['verification_method']??'Not recorded',
                'limitations'=>$row['limitation']??$row['limitations'],'fact'=>($row['fact']??'')?:$scoped,
                'requirement_key'=>$row['requirement_key']??Evidence::classification($scoped,$row['assessment']??'Verification')['requirement_key'],
                'comparison'=>$row['comparison']??'','previous'=>$row['previous']??'',
                'previous_expected'=>$row['previous_expected']??''
            ];
            if (isset($row['name'])) $run['rows'][$scoped]['check_name']=$row['name'];
            if (isset($installation[$check])) $run['rows'][$scoped]['installation']=true;
            // Freeze the procedure with its results. A later release can change the library.
            if (str_starts_with($scoped,'profile/OQ-')) {
                $run['rows'][$scoped]+=[
                    'test_group'=>$row['category'], 'test_name'=>$row['name'], 'test_procedure'=>$row['method']
                ];
            }
        }
        return $run;
    }
}
