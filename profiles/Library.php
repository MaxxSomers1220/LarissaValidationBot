<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;

use RigbysCloud\LarissaExternalModule\{Evidence, Facts};
require_once __DIR__.'/../lib/Evidence.php';

require_once __DIR__.'/Branching.php';
require_once __DIR__.'/Framework.php';
require_once __DIR__.'/Functions.php';

const VERSION = '0.6.1';

function environment(\RigbysCloud\LarissaExternalModule\LarissaExternalModule $module): array
{
    $auth = $GLOBALS['auth_meth_global'] ?? null;
    $auth = is_string($auth) ? strtolower($auth) : '';
    return Facts::policy($module)+runtimeFacts()+[
        'required'=>Facts::requiredExtensions($module),
        'services'=>Facts::servicePolicy($module),
        'host'=>$module,
        'redcap'=>Facts::release(),
        'php'=>Facts::phpRelease(),
        'database'=>fn()=>Facts::probe($module),
        'timezone'=>date_default_timezone_get(),
        'https'=>$_SERVER['HTTPS'] ?? null,
        'api'=>$GLOBALS['api_enabled'] ?? null,
        'survey'=>$GLOBALS['surveys_enabled'] ?? null,
        'auth'=>in_array($auth,['ldap','table','shibboleth','cas','saml','oauth2','ldap_table'],true) ? $auth : null,
        'cookie'=>Facts::iniFlag('session.cookie_secure'),
        'httpOnly'=>Facts::iniFlag('session.cookie_httponly'),
        'framework'=>$module instanceof \ExternalModules\AbstractExternalModule
    ];
}

function library(array $env=[]): array
{
    // Only policy-free definitions are safe to reuse. Never retain a host or its settings.
    static $defaults;
    return $env ? definitions($env) : ($defaults ??= definitions([]));
}

function serviceResult($value,string $expected): array
{
    [$status,$actual]=Facts::flag($value,$expected==='Enabled');
    if ($expected==='No site requirement' && $status!=='Not Verified') $status='Not Applicable';
    return [$status,$actual];
}

function definitions(array $env): array
{
    // Input, name, category, objective, method, expectation, limitation, evaluator
    $system='Environment';
    $service='Services';
    $security='Security';
    $detect=fn($v)=>$v===null ? null : ['Pass',$v];
    $target=$env['target']??Facts::NO_TARGET;
    $api=$env['services']['api']??'No site requirement';
    $survey=$env['services']['survey']??'No site requirement';
    $flag=fn($v)=>Facts::flag($v);
    $checks=[
        'ENV-01'=>['redcap','REDCap version',$system,'Identify the installed release','REDCAP_VERSION',Facts::versionExpectation($target),'Does not assess support lifecycle',fn($v)=>Facts::releaseResult($v,$target)],
        'ENV-02'=>['php','PHP version',$system,'Identify the runtime','PHP_VERSION','Numeric release','Compatibility untested',$detect],
        'ENV-03'=>['database','Database connectivity',$system,'Verify a constant query','Module query SELECT 1 AS probe','Returns 1','No tables or writes tested',fn($v)=>$v() ? ['Pass','Returned 1'] : ['Fail','Unexpected query result']],
        'ENV-04'=>['timezone','Server clock',$system,'Identify effective local time','PHP default timezone and clock','Valid timezone and timestamp','No comparison with trusted time',fn($v)=>['Pass',$v.' '.(new \DateTimeImmutable('now',new \DateTimeZone($v)))->format('c')]],
        'ENV-05'=>['https','HTTPS',$system,'Check request transport','Server HTTPS indicator','HTTPS enabled','Proxy termination may hide TLS. Certificates and redirects untested',fn($v)=>Facts::https($v)],
        'CFG-01'=>['api','API configuration',$service,'Identify API enablement','api_enabled flag',$api,'No authenticated request',fn($v)=>serviceResult($v,$api)],
        'CFG-02'=>['survey','Survey configuration',$service,'Identify survey enablement','surveys_enabled flag',$survey,'No project or survey inspected',fn($v)=>serviceResult($v,$survey)],
        'CFG-03'=>['framework','External module framework',$service,'Confirm framework loaded','Module inheritance','Framework class active','No other modules examined',$flag],
        'SEC-01'=>['auth','Authentication method',$security,'Identify configured authentication','Allowlisted auth_meth_global label','Recognized method','Login and enforcement untested',$detect],
        'SEC-02'=>['cookie','Secure session cookie',$security,'Check HTTPS cookie restriction','PHP session.cookie_secure','Enabled','Effective browser cookies untested',$flag],
        'SEC-03'=>['httpOnly','HttpOnly session cookie',$security,'Check script access restriction','PHP session.cookie_httponly','Enabled','Effective browser cookies untested',$flag]
    ];
    foreach (EXTENSIONS as $index=>$ext) {
        $required=in_array($ext,$env['required']??[],true);
        $checks['EXT-'.($index+1)]=[$ext,"PHP · $ext",'Runtime',"Identify $ext availability",'extension_loaded',
            $required?'Loaded':'No site requirement','Availability in this PHP process only',
            static function($v) use ($required) {
                if (!is_bool($v)) return null;
                return [$required ? ($v?'Pass':'Warning') : 'Not Applicable', $v?'Loaded':'Not loaded'];
            }];
    }
    foreach (DIRECTIVES as $key=>$wanted) {
        $checks['INI-'.$key]=[$key,$key,$security,'Review effective PHP setting','ini_get',$wanted?'Enabled':'Disabled','Review against local policy',
            fn($v)=>Facts::flag($v,$wanted)];
    }
    $number=0;
    foreach (['API availability'=>'Requires an endpoint probe','File repository'=>'No project files accessed','Background jobs'=>'No reliable scheduler signal mapped','Email configuration'=>'No safe provider indicator mapped'] as $name=>$reason) {
        $checks['SVC-'.(++$number)]=[null,$name,$service,'Verify '.$name,'Deferred','Service available',$reason,null];
    }
    return $checks + Branching::definitions() + Framework::definitions() + QualificationFunctions::definitions();
}

function execute(array $env,string $id,bool $mock): array
{
    $checks=$id==='self'?selfChecks($env,$mock):library($env);
    $scope=$id==='self'?array_keys($checks):scope($id);
    foreach (['redcap','php'] as $key) {
        if (!preg_match('/^\d+(?:\.\d+){1,3}$/D',$env[$key]??'')) $env[$key]=null;
    }
    $run=['environment'=>$mock?'Mock':'REDCap','redcap'=>$env['redcap']??'Unavailable','executed'=>gmdate('c'),'library'=>VERSION,
        'site'=>$env['site']??Facts::UNLABELLED,'target'=>$env['target']??Facts::NO_TARGET,
        'required_extensions'=>implode(', ',$env['required']??[])?:'None',
        'notice'=>'Automated findings only. No formal validation approval.','results'=>[]];
    foreach ($scope as $key) {
        [$input,$name,$category,$objective,$method,$expected,$limitations,$evaluate]=$checks[$key];
        $timestamp=gmdate('c');
        $start=hrtime(true);
        try {
            $value=$input===null ? null : ($env[$input]??null);
            [$status,$actual]=($evaluate ? $evaluate($value) : null) ?? ['Not Verified','No supported observation'];
        } catch (\Throwable) {
            [$status,$actual]=['Error',str_starts_with($key,'OQ-')?'Test execution failed':'Observation failed'];
        }
        $duration_ms=round((hrtime(true)-$start)/1e6,4);
        $description=$objective.' using '.$method;
        $evidence=$method.' — '.$actual;
        $scoped_id=($id==='self'?'self/':'profile/').$key;
        $fact=Facts::PROFILE_KEYS[$key]??match(true) {
            str_starts_with($key,'EXT-')=>'php.extension.'.$input,
            str_starts_with($key,'INI-')=>'php.'.$input,
            default=>$scoped_id
        };
        $assessment=Evidence::assessment($scoped_id,$run['target'],$expected,$evaluate===null);
        $display_status=Evidence::displayStatus($status,$assessment);
        $run['results'][]=['id'=>$key]+compact('scoped_id','fact','assessment','display_status')
            +Evidence::classification($scoped_id,$assessment)
            +compact('name','category','description','objective','method','expected','actual','status','timestamp','duration_ms','evidence','limitations');
    }
    return $run;
}

const EXTENSIONS=Facts::EXTENSIONS;
const DIRECTIVES=['session.use_strict_mode'=>true,'session.use_only_cookies'=>true,'display_errors'=>false,'expose_php'=>false,'allow_url_include'=>false,'log_errors'=>true];

function runtimeFacts(): array
{
    $facts=[];
    foreach (EXTENSIONS as $ext) $facts[$ext]=function_exists('extension_loaded')?extension_loaded($ext):null;
    foreach (DIRECTIVES as $name=>$_) {
        $facts[$name]=Facts::iniFlag($name);
    }
    return $facts;
}
