<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

/** Shared readings and explicit, local site policy. Never export raw host settings. */
final class Facts
{
    private const ALIAS = '/^[A-Za-z][A-Za-z0-9_-]{0,23}$/D';
    public const NO_TARGET = 'Not set';
    public const UNLABELLED = 'Unspecified';
    public const STAGES = ['DEV', 'TEST', 'UAT', 'STAGING', 'PROD'];
    public const EXTENSIONS = ['mysqli','openssl','curl','mbstring','json','xml','zip','fileinfo','gd','sodium','intl'];

    // Keep original identifiers in snapshots. These names link equivalent facts between views.
    public const REVIEW_KEYS = [
        'ENV-01'=>'redcap.version', 'ENV-02'=>'php.version', 'ENV-03'=>'php.timezone',
        'EM-01'=>'larissa.folder', 'DB-01'=>'database.connectivity', 'WEB-01'=>'web.https',
        'WEB-02'=>'php.session.cookie_secure', 'WEB-03'=>'php.session.cookie_httponly',
        'WEB-04'=>'php.display_errors'
    ];
    public const PROFILE_KEYS = [
        'ENV-01'=>'redcap.version', 'ENV-02'=>'php.version', 'ENV-03'=>'database.connectivity',
        'ENV-04'=>'php.timezone', 'ENV-05'=>'web.https', 'CFG-01'=>'redcap.api_enabled',
        'CFG-02'=>'redcap.surveys_enabled', 'CFG-03'=>'framework.loaded',
        'SEC-01'=>'redcap.authentication', 'SEC-02'=>'php.session.cookie_secure',
        'SEC-03'=>'php.session.cookie_httponly'
    ];

    public static function version($value): bool
    {
        return is_string($value) && preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,4}$/D', $value) === 1;
    }

    public static function release(): string
    {
        $v = defined('REDCAP_VERSION') ? constant('REDCAP_VERSION') : null;
        return self::version($v) ? $v : 'Unavailable';
    }

    public static function phpRelease(): string
    {
        return PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;
    }

    private static function setting(LarissaExternalModule $module, string $key): string
    {
        $v=$module->getSystemSetting($key);
        if ($v===null || $v===false) return '';
        if (!is_string($v)) throw new \UnexpectedValueException('Invalid site setting');
        return trim($v);
    }

    public static function policy(LarissaExternalModule $module): array
    {
        $target=self::setting($module,'larissa-target-release');
        $stage=self::setting($module,'larissa-environment');
        $alias=self::setting($module,'larissa-site-code');
        if (($target!=='' && !self::version($target)) ||
            ($stage!=='' && !in_array($stage,self::STAGES,true)) ||
            ($alias!=='' && !preg_match(self::ALIAS,$alias))) {
            throw new \UnexpectedValueException('Invalid site policy');
        }
        return ['target'=>$target==='' ? self::NO_TARGET : $target,
            'site'=>($stage==='' ? self::UNLABELLED : $stage).($alias===''?'':' / '.$alias)];
    }

    public static function validSite($site): bool
    {
        if (!is_string($site)) return false;
        $parts=explode(' / ',$site,2);
        return ($parts[0]===self::UNLABELLED || in_array($parts[0],self::STAGES,true))
            && (!isset($parts[1]) || preg_match(self::ALIAS,$parts[1])===1);
    }

    public static function servicePolicy(LarissaExternalModule $module): array
    {
        $policy=[];
        foreach (['api','survey'] as $feature) {
            $setting=self::setting($module,'larissa-'.$feature.'-policy');
            if (!in_array($setting,['','Enabled','Disabled'],true)) {
                throw new \UnexpectedValueException('Invalid feature expectation');
            }
            if ($setting!=='') $policy[$feature]=$setting;
        }
        return $policy;
    }

    public static function requiredExtensions(LarissaExternalModule $module): array
    {
        $setting=strtolower(self::setting($module,'larissa-required-extensions'));
        if ($setting==='') return [];
        $names=array_map('trim',explode(',',$setting));
        if (array_diff($names,self::EXTENSIONS)) throw new \UnexpectedValueException('Unsupported extension');
        return array_values(array_intersect(self::EXTENSIONS,$names));
    }

    public static function versionExpectation(string $target): string
    {
        return $target===self::NO_TARGET ? 'Readable release (detection only, no site target)' : $target;
    }

    public static function releaseResult($value, string $target): array
    {
        if (!self::version($value)) return ['Not Verified','Unavailable'];
        return [$target===self::NO_TARGET || $target===$value ? 'Pass' : 'Warning',$value];
    }

    public static function https($signal): array
    {
        $flag=is_string($signal) ? strtolower(trim($signal)) : $signal;
        return in_array($flag,['on','1','true',1,true],true)
            ? ['Pass','PHP reports HTTPS']
            : ['Not Verified','No positive HTTPS signal at PHP'];
    }

    public static function iniFlag(string $key): ?bool
    {
        if (!function_exists('ini_get')) return null;
        $value=ini_get($key);
        if ($value===false) return null;
        $v=strtolower(trim($value));
        if ($key==='display_errors' && in_array($v,['stdout','stderr'],true)) return true;
        return match ($v) {
            '1','true','yes','on'=>true,
            '','0','false','no','off','none'=>false,
            default=>null
        };
    }

    public static function flag($v, bool $wanted=true): array
    {
        $enabled=match ($v) {
            true,1,'1'=>true, false,0,'0'=>false, default=>null
        };
        if ($enabled===null) return ['Not Verified','No supported observation'];
        return [$enabled===$wanted?'Pass':'Warning',$enabled?'Enabled':'Disabled'];
    }

    public static function probe(LarissaExternalModule $module): bool
    {
        $row=$module->query('SELECT 1 AS probe',[])->fetch_assoc();
        return is_array($row) && in_array($row['probe']??null,[1,'1'],true);
    }
}
