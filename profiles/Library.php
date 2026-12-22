<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;

const VERSION = '0.3.3';

function environment(\RigbysCloud\LarissaExternalModule\LarissaExternalModule $module): array
{
    $auth = strtolower((string)($GLOBALS['auth_meth_global'] ?? ''));
    return runtimeFacts()+[
        'host'=>$module,
        'redcap'=>defined('REDCAP_VERSION') ? REDCAP_VERSION : null,
        'php'=>PHP_VERSION,
        'database'=>fn()=>(string)($module->query('SELECT 1 AS probe', [])->fetch_assoc()['probe'] ?? '') === '1',
        'timezone'=>date_default_timezone_get(),
        'https'=>strtolower($_SERVER['HTTPS'] ?? ''),
        'api'=>$GLOBALS['api_enabled'] ?? null,
        'survey'=>$GLOBALS['surveys_enabled'] ?? null,
        'auth'=>in_array($auth,['ldap','table','shibboleth','cas','saml','oauth2','ldap_table'],true) ? $auth : null,
        'cookie'=>ini_get('session.cookie_secure')===false?null:ini_get('session.cookie_secure'),
        'httpOnly'=>ini_get('session.cookie_httponly')===false?null:ini_get('session.cookie_httponly'),
        'framework'=>$module instanceof \ExternalModules\AbstractExternalModule
    ];
}

function library(): array
{
    // Name, category, objective, method, expectation, limitation, evaluator
    $system='Environment';
    $service='Services';
    $security='Security';
    $detect=fn($v)=>$v===null ? null : ['Pass',$v];
    $flag=fn($v)=>match($v){
        true,1,'1'=>['Pass','Enabled'],
        false,0,'0',''=>['Warning','Disabled'],
        default=>null
    };
    $checks=[
        'ENV-01'=>['redcap','REDCap version',$system,'Identify the installed release','REDCAP_VERSION','Numeric release','Does not assess support lifecycle',$detect],
        'ENV-02'=>['php','PHP version',$system,'Identify the runtime','PHP_VERSION','Numeric release','Compatibility untested',$detect],
        'ENV-03'=>['database','Database connectivity',$system,'Verify a constant query','Module query SELECT 1','Returns 1','No tables or writes tested',fn($v)=>$v() ? ['Pass','Returned 1'] : ['Fail','Unexpected response']],
        'ENV-04'=>['timezone','Server clock',$system,'Identify effective local time','PHP default timezone and clock','Valid timezone and timestamp','No comparison with trusted time',fn($v)=>['Pass',$v.' '.(new \DateTimeImmutable('now',new \DateTimeZone($v)))->format('c')]],
        'ENV-05'=>['https','HTTPS',$system,'Check request transport','Server HTTPS indicator','HTTPS enabled','Proxy termination may hide TLS. Certificates and redirects untested',fn($v)=>match($v){'on','1'=>['Pass','HTTPS indicated'],'off','0'=>['Warning','HTTPS off at server'],default=>null}],
        'CFG-01'=>['api','API configuration',$service,'Identify API enablement','api_enabled flag','Enabled','No authenticated request',$flag],
        'CFG-02'=>['survey','Survey configuration',$service,'Identify survey enablement','surveys_enabled flag','Enabled','No project or survey inspected',$flag],
        'CFG-03'=>['framework','External module framework',$service,'Confirm framework loaded','Module inheritance','Framework class active','No other modules examined',$flag],
        'SEC-01'=>['auth','Authentication method',$security,'Identify configured authentication','Allowlisted auth_meth_global label','Recognized method','Login and enforcement untested',$detect],
        'SEC-02'=>['cookie','Secure session cookie',$security,'Check HTTPS cookie restriction','PHP session.cookie_secure','Enabled','Effective browser cookies untested',$flag],
        'SEC-03'=>['httpOnly','HttpOnly session cookie',$security,'Check script access restriction','PHP session.cookie_httponly','Enabled','Effective browser cookies untested',$flag]
    ];
    $number=0;
    foreach (EXTENSIONS as $index=>$ext) {
        $checks['EXT-'.($index+1)]=[$ext,"PHP · $ext",'Runtime',"Inventory $ext",'extension_loaded','Loaded','Optional components depend on deployment', $flag];
    }
    foreach (DIRECTIVES as $key=>$target) {
        $checks['INI-'.$key]=[$key,$key,$security,'Review effective PHP setting','ini_get',$target?'On':'Off','Review against local policy',
            fn($v)=>is_bool($v)?[$target===$v?'Pass':'Warning',$v?'On':'Off']:null];
    }
    foreach (['API availability'=>'Requires an endpoint probe','File repository'=>'No project files accessed','Background jobs'=>'No reliable scheduler signal mapped','Email configuration'=>'No safe provider indicator mapped'] as $name=>$reason) {
        $checks['SVC-'.(++$number)]=[null,$name,$service,'Verify '.$name,'Deferred','Service available',$reason,null];
    }
    return $checks;
}

function execute(array $env,string $id,bool $mock): array
{
    $checks=$id==='self'?selfChecks($env,$mock):library();
    $scope=$id==='self'?array_keys($checks):scope($id);
    foreach (['redcap','php'] as $key) {
        if (!preg_match('/^\d+(?:\.\d+){1,3}$/D',$env[$key]??'')) $env[$key]=null;
    }
    $run=['environment'=>$mock?'Mock':'REDCap','redcap'=>$env['redcap']??'Unknown','executed'=>gmdate('c'),'library'=>VERSION,
        'notice'=>'Automated findings only. No formal validation approval.','results'=>[]];
    foreach ($checks as $key=>[$input,$name,$category,$objective,$method,$expected,$limitations,$evaluate]) {
        if (!in_array($key,$scope,true)) continue;
        $timestamp=gmdate('c');
        $start=hrtime(true);
        try {
            [$status,$actual]=($evaluate ? $evaluate($env[$input]??null) : null) ?? ['Not Verified','No supported observation'];
        } catch (\Throwable) {
            [$status,$actual]=['Error','Observation failed'];
        }
        $duration_ms=round((hrtime(true)-$start)/1e6,4);
        $description=$objective.' using '.$method;
        $evidence=$method.' — '.$actual;
        $run['results'][]=['id'=>$key]+compact('name','category','description','objective','method','expected','actual','status','timestamp','duration_ms','evidence','limitations');
    }
    return $run;
}

const EXTENSIONS=['mysqli','openssl','curl','mbstring','json','xml','zip','fileinfo','gd','sodium','intl'];
const DIRECTIVES=['session.use_strict_mode'=>true,'session.use_only_cookies'=>true,'display_errors'=>false,'expose_php'=>false,'allow_url_include'=>false,'log_errors'=>true];

function runtimeFacts(): array
{
    $facts=[];
    foreach (EXTENSIONS as $ext) $facts[$ext]=extension_loaded($ext);
    foreach (DIRECTIVES as $name=>$_) {
        $value=ini_get($name);
        $facts[$name]=$value===false?null:filter_var($value,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
    }
    return $facts;
}
