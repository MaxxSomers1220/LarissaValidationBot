<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

require_once __DIR__.'/Facts.php';

/** Shared, deterministic report fields. Only use the selected snapshot, never current site settings. */
final class Evidence
{
    public const DISPLAY_NAME = 'REDCap Validation and Verification';
    public const OBSERVATION = 'Automated observation';
    public const VERIFICATION = 'Automated verification';
    public const MANUAL = 'Manual verification';
    public const DOCUMENTARY = 'Documentary evidence';

    public static function validId($id): bool
    {
        return is_string($id) && preg_match('/^[a-f0-9]{24}$/D', $id) === 1;
    }

    public static function document(string $kind, string $id, string $site, string $startedUtc,
        string $redcap, string $module, string $library, string $scope): array
    {
        [$environment, $alias] = array_pad(explode(' / ', $site, 2), 2, Facts::UNLABELLED);
        return [
            'document_id'=>'LAR-'.strtoupper($kind).'-'.$id,
            'document_revision'=>1, 'document_status'=>'For review',
            'evidence_reference'=>$kind.'/'.$id, 'run_id'=>$id,
            'site'=>$site, 'environment_label'=>$environment, 'instance_alias'=>$alias,
            'started_utc'=>$startedUtc, 'redcap_version'=>$redcap,
            'module_version'=>$module, 'library_version'=>$library, 'scope'=>$scope,
        ];
    }

    public static function assessment(string $scopedId, string $target, string $expected, bool $deferred=false): string
    {
        if ($deferred) return 'Deferred';
        if (in_array($scopedId, ['profile/ENV-02','profile/SEC-01'], true)) return 'Detection only';
        if (in_array($scopedId, ['review/ENV-01','profile/ENV-01'], true) && $target === Facts::NO_TARGET) return 'Detection only';
        if ($expected === 'No site requirement') return 'Observation';
        return 'Verification';
    }

    public static function reviewAssessment(array $run, string $id): string
    {
        return self::assessment('review/'.$id, $run['target'], $run['definitions'][$id][4]);
    }

    public static function displayStatus(string $status, string $assessment): string
    {
        if (($assessment === 'Detection only' && $status === 'Pass') ||
            ($assessment === 'Observation' && $status === 'Not Applicable')) return 'Observed';
        return $status;
    }

    /** The key is a stable local mapping point. It never implies an approved requirement. */
    public static function classification(string $scopedId, string $assessment): array
    {
        $method = match ($assessment) {
            'Detection only', 'Observation' => self::OBSERVATION,
            'Deferred' => $scopedId === 'profile/SVC-3' ? self::DOCUMENTARY : self::MANUAL,
            default => self::VERIFICATION
        };
        return [
            'verification_method'=>$method,
            'requirement_key'=>'LAR-'.strtoupper(str_replace('/', '-', $scopedId))
        ];
    }
}
