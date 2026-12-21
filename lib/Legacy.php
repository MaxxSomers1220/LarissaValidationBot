<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

/** Original test descriptions for v0.1.0 data, which did not store its own definitions. */
final class Legacy
{
    public const DEFINITIONS = [
        'ENV-01' => ['Environment', 'REDCap release', 'Confirm the intended test build.',
            'Read the REDCAP_VERSION constant.', '17.3.34', 'A version match does not establish patch status or approval.'],
        'ENV-02' => ['Environment', 'PHP runtime', 'Identify the PHP version serving this request.',
            'Compare PHP_VERSION_ID with the module minimum.', 'PHP 8.0 or later', 'This is only the Larissa minimum. Check the REDCap and vendor support policies separately.'],
        'ENV-03' => ['Environment', 'Time zone', 'Identify the time zone used by PHP.',
            'Resolve the active PHP time zone and read the current UTC offset.', 'A resolvable time zone and offset', 'Confirm the zone against local policy. This does not test clock synchronization.'],
        'EM-01' => ['Framework', 'Module identity', 'Confirm the loaded module matches its deployment folder.',
            'Read the directory name through the External Module Framework.', 'larissa_v0.1.0', 'Identifies the running folder only. It does not verify file integrity.'],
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
}
