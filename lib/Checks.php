<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

require_once __DIR__.'/Evidence.php';

/**
 * Each definition is [category, title, objective, method, expectation, limitation].
 * Keep semantics stable within a library version. Never load definitions from a request.
 */
final class Checks
{
    public const LIBRARY = '1.2.1';
    public const STATUSES = ['Pass', 'Warning', 'Fail', 'Not Verified', 'Error', 'Not Applicable'];
    public const DEFINITIONS = [
        'ENV-01' => ['Environment', 'REDCap release', 'Read the release and compare only when a local target is set.',
            'Read the REDCAP_VERSION constant.', 'Readable release or configured target', 'A version match does not establish patch status or approval.'],
        'ENV-02' => ['Environment', 'PHP runtime', 'Identify the PHP version serving this request.',
            'Compare PHP_VERSION_ID with the module minimum.', 'PHP 8.0 or later', 'This is only the module minimum. Check the REDCap and vendor support policies separately.'],
        'ENV-03' => ['Environment', 'Time zone', 'Identify the time zone used by PHP.',
            'Resolve the active PHP time zone and read the current UTC offset.', 'A resolvable time zone and offset', 'Confirm the zone against local policy. This does not test clock synchronization.'],
        'EM-01' => ['Framework', 'Module identity', 'Confirm the loaded module matches its deployment folder.',
            'Read the directory name through the External Module Framework.', 'larissa_v' . LarissaExternalModule::VERSION, 'Identifies the running folder only. It does not verify file integrity.'],
        'DB-01' => ['Database', 'Database connectivity', 'Confirm that the REDCap connection can execute a scalar query.',
            'Run SELECT 1 AS probe through the framework.', 'One row with the value 1', 'No database tables are read. Replication, writes and failover are outside this check.'],
        'WEB-01' => ['Web server', 'HTTPS signal', 'Check whether PHP sees HTTPS on this request.',
            'Inspect only the HTTPS server flag.', 'HTTPS reported by PHP', 'A load balancer may terminate TLS upstream. Confirm browser TLS and the trusted proxy configuration separately.'],
        'WEB-02' => ['Web server', 'Secure cookie setting', 'Check the PHP session cookie default for HTTPS.',
            'Read session.cookie_secure for this request.', 'Enabled', 'REDCap or an upstream service may override the cookie. Inspect the delivered cookie separately.'],
        'WEB-03' => ['Web server', 'HttpOnly cookie setting', 'Check the PHP session default for script access.',
            'Read session.cookie_httponly for this request.', 'Enabled', 'This check does not inspect cookie contents or prove the effective browser attributes.'],
        'WEB-04' => ['Web server', 'Error display', 'Check the current PHP error display setting.',
            'Read display_errors for this request.', 'Disabled', 'Development configurations can differ. This does not test custom error handlers or log access.']
    ];
    public const MANUAL = [
        'API access' => 'Verify separately with approved credentials and a synthetic project.',
        'Email delivery' => 'Confirm delivery to an approved test mailbox using the local test procedure.',
        'File storage' => 'Use an approved synthetic file to verify upload and retrieval separately.',
        'Survey workflow' => 'Use a dedicated test project to confirm survey behavior.',
        'Authentication and SSO' => 'Confirm the configured method, login and logout with designated test accounts.'
    ];
    public const DOCUMENTARY = [
        'Scheduled jobs' => 'Review recent execution and failures in the REDCap administrative tools.',
        'Recovery testing' => 'Review the latest authorized recovery exercise record under local procedures. The module does not access backups.'
    ];

    public static function release(): string { return Facts::release(); }
    public static function phpRelease(): string { return Facts::phpRelease(); }

    private static function observe(LarissaExternalModule $module, string $id, string $target): array
    {
        switch ($id) {
            case 'ENV-01':
                return Facts::releaseResult(self::release(),$target);
            case 'ENV-02':
                return [PHP_VERSION_ID >= 80000 ? 'Pass' : 'Fail', self::phpRelease()];
            case 'ENV-03':
                $zone = date_default_timezone_get();
                if (!is_string($zone) || !preg_match('~^[A-Za-z0-9_+./-]{1,64}$~D', $zone)) {
                    return ['Not Verified', 'Time zone unavailable'];
                }
                $time = new \DateTimeImmutable('now', new \DateTimeZone($zone));
                return ['Pass', $zone . ' (UTC' . $time->format('P') . ')'];
            case 'EM-01':
                return $module->getModuleDirectoryName() === 'larissa_v' . LarissaExternalModule::VERSION
                    ? ['Pass', 'larissa_v' . LarissaExternalModule::VERSION] : ['Warning', 'Unexpected folder name'];
            case 'DB-01':
                return Facts::probe($module) ? ['Pass','Returned 1'] : ['Fail','Unexpected query result'];
            case 'WEB-01': return Facts::https($_SERVER['HTTPS'] ?? null);
            case 'WEB-02': return Facts::flag(Facts::iniFlag('session.cookie_secure'));
            case 'WEB-03': return Facts::flag(Facts::iniFlag('session.cookie_httponly'));
            case 'WEB-04': return Facts::flag(Facts::iniFlag('display_errors'), false);
        }
        throw new \LogicException('Unknown check.');
    }

    public static function execute(LarissaExternalModule $module, string $selection, array $context): array
    {
        if ($selection !== 'all' && !isset(self::DEFINITIONS[$selection])) {
            throw new \InvalidArgumentException('Unknown selection.');
        }
        $run = [
            'schema' => 3, 'id' => bin2hex(random_bytes(12)), 'started' => time(),
            'results' => [], 'definitions'=>[], 'changed'=>[]
        ] + $context;
        $ids = $selection === 'all' ? array_keys(self::DEFINITIONS) : [$selection];
        foreach ($ids as $id) {
            $run['definitions'][$id] = self::DEFINITIONS[$id];
            if ($id === 'ENV-01') { $run['definitions'][$id][4] = Facts::versionExpectation($context['target']); }
            $stamp = time();
            $start = hrtime(true);
            try { [$status, $actual] = self::observe($module, $id, $context['target']); }
            catch (\Throwable $failure) {
                // Never store exception messages, traces, configuration blobs or query errors.
                $status = 'Error';
                $actual = 'Check could not complete';
            }
            $duration = max(0, (int)round((hrtime(true) - $start) / 1000));
            $run['results'][$id] = ['status'=>$status, 'actual'=>$actual, 'at'=>$stamp, 'us'=>$duration];
        }
        return $run;
    }
}
