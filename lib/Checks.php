<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

/**
 * Each definition is [category, title, objective, method, expectation, limitation].
 * Keep semantics stable within a library version. Never load definitions from a request.
 */
final class Checks
{
    public const LIBRARY = '1.1.0';
    public const STATUSES = ['Pass', 'Warning', 'Fail', 'Not Verified', 'Error', 'Not Applicable'];
    public const DEFINITIONS = [
        'ENV-01' => ['Environment', 'REDCap release', 'Confirm the intended test build.',
            'Read the REDCAP_VERSION constant.', '17.3.34', 'A version match does not establish patch status or approval.'],
        'ENV-02' => ['Environment', 'PHP runtime', 'Identify the PHP version serving this request.',
            'Compare PHP_VERSION_ID with the module minimum.', 'PHP 8.0 or later', 'This is only the Larissa minimum. Check the REDCap and vendor support policies separately.'],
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
        'Scheduled jobs' => 'Review recent execution and failures in the REDCap administrative tools.',
        'File storage' => 'Use an approved synthetic file to verify upload and retrieval separately.',
        'Survey workflow' => 'Use a dedicated test project to confirm survey behavior.',
        'Authentication and SSO' => 'Confirm the configured method, login and logout with designated test accounts.'
    ];

    public static function release(): string
    {
        $v = defined('REDCAP_VERSION') ? constant('REDCAP_VERSION') : null;
        return is_string($v) && preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,4}$/D', $v) ? $v : 'Unavailable';
    }

    public static function phpRelease(): string
    {
        return PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;
    }

    private static function setting(string $key, bool $wanted): array
    {
        $value = ini_get($key);
        if ($value === false) { return ['Not Verified', 'Setting unavailable']; }
        $v = strtolower(trim($value));
        if (in_array($v, ['1', 'true', 'yes', 'on', 'stdout', 'stderr'], true)) { $on = true; }
        elseif (in_array($v, ['', '0', 'false', 'no', 'off', 'none'], true)) { $on = false; }
        else { return ['Not Verified', 'Unrecognized setting']; }
        return [$on === $wanted ? 'Pass' : 'Warning', $on ? 'Enabled' : 'Disabled'];
    }

    private static function observe(LarissaExternalModule $module, string $id, string $target): array
    {
        switch ($id) {
            case 'ENV-01':
                $v = self::release();
                if ($v === 'Unavailable') { return ['Not Verified', $v]; }
                return [$v === $target ? 'Pass' : 'Warning', $v];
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
                $result = $module->query('SELECT 1 AS probe', []);
                $row = $result->fetch_assoc();
                if (!is_array($row) || !in_array($row['probe'] ?? null, [1, '1'], true)) {
                    return ['Fail', 'Unexpected query result'];
                }
                return ['Pass', 'Returned 1'];
            case 'WEB-01':
                $flag = $_SERVER['HTTPS'] ?? null;
                return is_string($flag) && in_array(strtolower($flag), ['on', '1', 'true'], true)
                    ? ['Pass', 'PHP reports HTTPS'] : ['Not Verified', 'No positive HTTPS signal at PHP'];
            case 'WEB-02': return self::setting('session.cookie_secure', true);
            case 'WEB-03': return self::setting('session.cookie_httponly', true);
            case 'WEB-04': return self::setting('display_errors', false);
        }
        throw new \LogicException('Unknown check.');
    }

    public static function execute(LarissaExternalModule $module, string $selection, array $context): array
    {
        if ($selection !== 'all' && !isset(self::DEFINITIONS[$selection])) {
            throw new \InvalidArgumentException('Unknown selection.');
        }
        $run = [
            'schema' => 2, 'id' => bin2hex(random_bytes(12)), 'started' => time(),
            'results' => [], 'definitions'=>[], 'changed'=>[]
        ] + $context;
        $ids = $selection === 'all' ? array_keys(self::DEFINITIONS) : [$selection];
        foreach ($ids as $id) {
            $run['definitions'][$id] = self::DEFINITIONS[$id];
            if ($id === 'ENV-01') { $run['definitions'][$id][4] = $context['target']; }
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
