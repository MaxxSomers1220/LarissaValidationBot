<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

use RigbysCloud\LarissaExternalModule\{Evidence, Facts};

if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../lib/Evidence.php';
require_once __DIR__.'/../validation/Library.php';

/** Fictional packet inputs only. Never feed these into the REDCap log or library store. */
function sampleInputs(): array
{
    $site = 'DEV / DemoLab';
    $snapshot = static function (string $id, string $date, string $version) use ($site): array {
        $started = $date.'T18:30:00Z';
        $doc = 'LAR-REVIEW-'.$id;
        $run = [
            'id'=>$id, 'kind'=>'review', 'site'=>$site, 'document_id'=>$doc, 'started_utc'=>$started,
            'redcap_version'=>$version, 'module_version'=>'0.3.6', 'library_version'=>'1.2.1',
            'profile'=>'Simulated dashboard review', 'baseline'=>'', 'fingerprint'=>'', 'rows'=>[]
        ];
        // Keep the simulated evidence independent of the requirements and current host settings.
        $checks = [
            'ENV-01'=>[$version, $version, 'Pass', 'Release match alone does not establish patch status.'],
            'ENV-02'=>['PHP 8.0 or later', '8.2.28', 'Pass', 'Check supported runtimes independently.'],
            // The zone itself is an observation. Only readability is verified.
            'ENV-03'=>['A resolvable time zone and offset', 'America/New_York (UTC-05:00)', 'Pass', 'No assessment of clock accuracy or policy alignment.'],
            'EM-01'=>['larissa_v0.3.6', 'larissa_v0.3.6', 'Pass', 'Folder identity alone cannot establish package integrity.'],
            'DB-01'=>['One row with the value 1', 'Returned 1', 'Pass', 'No writes or recovery tested.'],
            'WEB-01'=>['HTTPS reported by PHP', 'No positive HTTPS signal at PHP', 'Not Verified', 'Browser and proxy review required.'],
            'WEB-02'=>['Enabled', 'Enabled', 'Pass', 'PHP Secure default only.'],
            'WEB-03'=>['Enabled', 'Enabled', 'Pass', 'PHP HttpOnly default only.'],
            'WEB-04'=>['Disabled', 'Disabled', 'Pass', 'Does not inspect custom error handlers.']
        ];
        foreach ($checks as $key=>[$expected,$actual,$status,$limitations]) {
            $scoped = 'review/'.$key;
            $run['rows'][$scoped] = [
                'run_id'=>$id, 'scoped_id'=>$scoped, 'document_id'=>$doc, 'environment_label'=>'DEV',
                'instance_alias'=>'DemoLab', 'executed_utc'=>$started, 'redcap_version'=>$version,
                'module_version'=>$run['module_version'], 'library_version'=>$run['library_version'],
                'expected'=>$expected, 'actual'=>$actual, 'status'=>$status, 'display_status'=>$status,
                'limitations'=>$limitations, 'fact'=>Facts::REVIEW_KEYS[$key],
                'comparison'=>'', 'previous'=>'', 'previous_expected'=>''
            ] + Evidence::classification($scoped, 'Verification');
        }
        return $run;
    };
    $example=Library::example($site);
    // In this offline scenario the nine narrow technical mappings have been reviewed.
    foreach ($example['requirements'] as $key=>$row) {
        if ($row['mode']==='Exact technical criterion') $example['requirements'][$key]['review']='Reviewed';
    }
    return [
        $example,
        [$snapshot('23dec268f91c40a6b7120042', '2026-12-23', '17.3.34')],
        $snapshot('22dec268f91c40a6b7120041', '2026-12-22', '17.3.33')
    ];
}
