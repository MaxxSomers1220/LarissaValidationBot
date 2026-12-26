<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

use RigbysCloud\LarissaExternalModule\{Checks, Evidence, Facts, History, LarissaExternalModule, Report};
use RigbysCloud\LarissaExternalModule\Profiles as P;

require_once __DIR__.'/../profiles/Store.php';
require_once __DIR__.'/Library.php';

/** Reads retained evidence through existing log adapters. Never calls a probe or evaluator. */
final class EvidenceReader
{
    public function __construct(private LarissaExternalModule $module, private string $site) {}

    public static function labelled(string $site): bool
    {
        return Facts::validSite($site) && str_contains($site,' / ') &&
            in_array(explode(' / ', $site)[0], Facts::STAGES, true);
    }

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

    /** Only return labeled native runs for the current site. Pin selection by kind and ID. */
    public function list(array $requested): array
    {
        if (!self::labelled($this->site)) {
            if ($requested) throw new InputError('Choose both an environment and an instance alias first.');
            return [];
        }
        $history=new History($this->module);
        $dashboard=$history->load();
        $repo=new P\LogRepository($this->module);
        $read=static fn(array $state):array=>$state;
        $state=$repo->transaction($read);
        if ($history->offline || $history->incomplete || $state['damaged']) {
            throw new \RuntimeException('Incomplete native archive');
        }
        foreach (array_unique($requested) as $ref) {
            [$kind,$id]=self::reference($ref);
            if ($kind==='review') {
                $old=$history->find($dashboard,$id);
                if ($old && !in_array($id,array_column($dashboard,'id'),true)) $dashboard[]=$old;
            } elseif (!isset($state['runs'][$id])) {
                $old=$repo->transaction($read,$id);
                if (!$old['damaged'] && isset($old['runs'][$id])) $state['runs'][$id]=$old['runs'][$id];
            }
        }
        $available=[];
        foreach ($dashboard as $snapshot) {
            if ($snapshot['site']!==$this->site) continue;
            // Reuse the historical definitions. Exclude live review reminders, actors and log metadata.
            $run=self::normalize(Report::document($snapshot,$snapshot),'review');
            $key='review/'.$run['id'];
            if (isset($available[$key])) throw new \RuntimeException('Duplicate dashboard ID');
            $available[$key]=$run;
        }
        foreach ($state['runs'] as $snapshot) {
            if (($snapshot['site']??'')!==$this->site) continue;
            $kind=$snapshot['profile']==='Self-verification'?'self':'profile';
            $run=self::normalize($snapshot,$kind);
            $available[$kind.'/'.$run['id']]=$run;
        }
        if (array_diff($requested,array_keys($available))) {
            throw new InputError('A selected run is unavailable at this site. Verify the scope, labels and retention.');
        }
        uasort($available,static fn($a,$b)=>strcmp($b['started_utc'],$a['started_utc']));
        return $available;
    }

    private static function normalize(array $doc,string $kind): array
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
        foreach ($doc['results'] as $row) {
            $scoped=$kind.'/'.($row['check_id']??$row['id']);
            if ($scoped!==($row['scoped_id']??$scoped) || isset($run['rows'][$scoped])) {
                throw new \RuntimeException('Inconsistent check scope');
            }
            $class=Evidence::classification($scoped,$row['assessment']??'Verification');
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
                'requirement_key'=>$row['requirement_key']??$class['requirement_key'],
                'comparison'=>$row['comparison']??'','previous'=>$row['previous']??'',
                'previous_expected'=>$row['previous_expected']??''
            ];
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
