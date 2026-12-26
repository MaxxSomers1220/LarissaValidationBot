<?php
// Local-only test doubles. Never install this folder in REDCap.
declare(strict_types=1);
namespace ExternalModules {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    abstract class AbstractExternalModule
    {
        public $authenticated = true, $super = true, $pid = null, $enabled = true, $settings = [];
        public string $db = 'ok', $folder = 'larissa_v0.6.0', $token = 'fixture-only-form-token';
        public int $queries = 0, $reads = 0, $writes = 0;
        public bool $denyStorage = false, $throwAuth = false, $badUrl = false;
        public function isAuthenticated() { if ($this->throwAuth) { throw new \Exception('AUTH_DEBUG_VALUE'); } return $this->authenticated; }
        public function isSuperUser() { return $this->super; }
        public function getProjectId() { return $this->pid; }
        public function isModuleEnabled($prefix) { return $prefix === 'larissa' && $this->enabled; }
        public function getModuleDirectoryName() { return $this->folder; }
        public function getCSRFToken() { return $this->token; }
        public function getUrl($page) {
            if ($this->badUrl) { return 'file:unavailable'; }
            return 'https://test.invalid/redcap/redcap_v17.3.34/ExternalModules/?prefix=larissa&page=' . preg_replace('/[.]php$/', '', $page);
        }
        public function getSystemSetting($key) { ++$this->reads; return $this->settings[$key] ?? null; }
        public array $logs = [];
        public bool $failRead = false, $truncate = false, $noBridge = false, $missingId = false;
        public int $logReads = 0;
        public function initializeJavascriptModuleObject() {
            if ($this->noBridge) { throw new \Exception('BRIDGE_DEBUG_VALUE'); }
            return '';
        }
        public function getJavascriptModuleObjectName() { return 'ExternalModules.Larissa'; }
        public function log($message, $params) {
            if ($this->denyStorage) { throw new \Exception('STORAGE_DEBUG_VALUE'); }
            $id = count($this->logs)+1;
            if ($this->truncate) { $params['lr_evidence'] = substr($params['lr_evidence'],0,100); }
            $this->logs[] = ['log_id'=>(string)$id,'username'=>'mock.operator','message'=>$message] + $params;
            ++$this->writes;
            return $this->missingId ? null : $id;
        }
        public function queryLogs($sql,$params) {
            ++$this->logReads;
            if ($this->failRead) { throw new \Exception('LOG_DEBUG_VALUE'); }
            $archive=in_array($params[0],['Larissa requirements revision','Larissa validation packet'],true);
            if ($archive) {
                if (!str_starts_with($sql,'SELECT log_id, lr_run, lr_evidence') ||
                    !str_contains($sql,'WHERE message = ? AND lr_site = ?') ||
                    !preg_match('/^[a-f0-9]{64}$/D',$params[1]) ||
                    !str_ends_with($sql,isset($params[2])?'AND lr_run = ? ORDER BY log_id DESC LIMIT 2':'ORDER BY log_id DESC LIMIT 50')) {
                    throw new \LogicException('Unscoped validation request.');
                }
            } elseif (!str_starts_with($sql,'SELECT log_id, username, lr_run, lr_evidence WHERE message = ?')
                || !in_array($params[0],['Larissa verification run','Larissa profile verification'],true)) { throw new \LogicException('Unexpected log request.'); }
            $rows = array_filter(array_reverse($this->logs),static function($row) use ($params,$sql) {
                if ($row['message'] !== $params[0]) { return false; }
                if (str_contains($sql,'AND lr_site = ?')) {
                    return $row['lr_site']===$params[1] && (!isset($params[2]) || $row['lr_run']===$params[2]);
                }
                if (str_contains($sql,'AND log_id < ?')) { return (int)$row['log_id'] < $params[1]; }
                if (str_contains($sql,'AND lr_run = ?')) { return $row['lr_run'] === $params[1]; }
                return true;
            });
            return new class(array_slice($rows,0,(int)substr($sql,strrpos($sql,' ')+1))) {
                public function __construct(private array $rows) {}
                public function fetch_assoc(){ return array_shift($this->rows); }
            };
        }
        public function query($sql,$params) {
            ++$this->queries;
            if ($sql !== 'SELECT 1 AS probe' || $params !== []) { throw new \LogicException('Unexpected query.'); }
            if ($this->db === 'throw') { throw new \Exception('DATABASE_DEBUG_VALUE'); }
            return new class($this->db) {
                public function __construct(private string $mode) {}
                public function fetch_assoc() { return ['probe'=>$this->mode === 'ok' ? '1' : '0']; }
            };
        }
    }
}
namespace {
    use RigbysCloud\LarissaExternalModule\{LarissaExternalModule, History, Report, Checks, Review};
    $root = $argv[1] ?? __DIR__.'/../larissa_v0.6.0';
    if (!is_file($root.'/config.json')) { fwrite(STDERR, "Pass the path to the extracted module as the first argument.\n"); exit(2); }
    if (($argv[2] ?? '') !== 'unknown') {
        define('REDCAP_VERSION',match($argv[2]??''){'drift'=>'17.3.35','minimum'=>'17.3.5','other'=>'18.1.2',default=>'17.3.34'});
    }
    date_default_timezone_set('America/New_York');
    require_once $root.'/LarissaExternalModule.php';
    $n = 0;
    function check($expr,string $name): void {
        global $n;
        if (!$expr) { throw new \RuntimeException("Failed assertion $name"); }
        ++$n;
    }
    function invoke($module, string $page, string $method='GET', array $post=[], array $get=[], array $server=[]): array {
        global $root;
        $_SERVER = $server + ['REQUEST_METHOD'=>$method,'HTTPS'=>'on'];
        $_POST = $post; $_GET = $get;
        http_response_code(200);
        header_remove();
        ob_start();
        require $root.'/'.$page.'.php';
        $out = ob_get_clean();
        return [http_response_code(),$out];
    }
    function runPost($m,$which='all',$prev='empty'): array {
        return ['larissa_context'=>Review::signature(Review::context($m)),'redcap_csrf_token'=>$m->token,'larissa_check'=>$which,'larissa_previous'=>$prev];
    }
    function exportPost($m,$id,$format): array {
        return ['redcap_csrf_token'=>$m->token,'larissa_run'=>$id,'larissa_format'=>$format];
    }
    function capture($name,$value): void {
        if (getenv('LARISSA_FIXTURES') === '1') { file_put_contents(__DIR__.'/'.$name,$value); }
    }
    $m = new LarissaExternalModule();
    $config = json_decode(file_get_contents($root.'/config.json'),true,32,JSON_THROW_ON_ERROR);
    $displayName = 'REDCap Validation and Verification';
    check($config['name'] === $displayName && $config['links']['control-center'][0]['name'] === $displayName,
        'module listing and Control Center link');
    check(str_contains($config['description'], 'LARISSA') && str_contains($config['description'],
        'Lifecycle Assurance for REDCap Integrity, Security and System Assessment'), 'description preserves acronym and expansion');
    check(get_class($m) === $config['namespace'].'\\LarissaExternalModule','entry class');
    check($config['framework-version'] === 17 && array_keys($config['links']) === ['control-center'],'scope');
    foreach (['permissions','no-auth-pages','no-auth-ajax-actions','no-csrf-pages','api-actions','crons','project-settings'] as $key) {
        check(!isset($config[$key]),'no '.$key);
    }
    foreach (['dashboard','run','export','profiles','requirements','reports'] as $page) {
        $method = $page === 'dashboard' ? 'GET' : 'POST';
        check(invoke(null,$page,$method)[0] === 403,'direct '.$page);
        check(invoke($m,$page,'PUT')[0] === 405,'method '.$page);
        foreach (['super'=>false,'authenticated'=>false,'superString'=>'false','enabled'=>false,'throwAuth'=>true,'pid'=>71] as $field=>$v) {
            $bad = new LarissaExternalModule();
            $key = $field === 'superString' ? 'super' : $field;
            $bad->$key = $v;
            [$code,$out] = invoke($bad,$page,$method);
            check($code === 403 && $bad->reads === 0 && $bad->logReads === 0 && !str_contains($out,'DEBUG_VALUE'),'access '.$field.' '.$page);
        }
        foreach ([['NOAUTH'=>''],['pid'=>'103'],['pid'=>[]],['record'=>'1']] as $param) {
            check(invoke($m,$page,$method,[],$param)[0] === 403,'context '.$page);
        }
    }
    [$code,$empty] = invoke($m,'dashboard');
    check(str_contains($empty,'<h2 id="lr-heading">'.$displayName.'</h2>'), 'dashboard display name');
    check($code === 200 && str_contains($empty,'First run') && str_contains($empty,'value="ENV-01"'),'empty dashboard');
    check(str_contains($empty,'name="redcap_csrf_token"') && !str_contains($empty,'test.invalid') && str_contains($empty,'Quick guide'),'framework form and same-origin paths');
    check(!$m->queries && !$m->writes,'dashboard is passive');
    capture('empty.html',$empty);
    $profiles = new LarissaExternalModule();
    [$code,$view]=invoke($profiles,'profiles');
    check(str_contains($view,'<strong>'.$displayName.'</strong>') && str_contains($view,'>Verify module</button>')
        && str_contains(strip_tags($view), 'Lifecycle Assurance for REDCap Integrity, Security and System Assessment'),
        'profile heading, self-check action and About description');
    check($code===200 && str_contains($view,'name="redcap_csrf_token"') && str_contains($view,'page=profiles') && !$profiles->writes,'profile form');
    $params=['profile'=>'before','action'=>'start'];
    check(invoke($profiles,'profiles','POST',$params)[0]===403,'missing profile token');
    $params['redcap_csrf_token']=$profiles->token;
    check(invoke($profiles,'profiles','POST',$params,[],['HTTP_SEC_FETCH_SITE'=>'cross-site'])[0]===403,'cross site profile');
    [$code,$view]=invoke($profiles,'profiles','POST',$params);
    check($code===200 && $profiles->writes===1 && str_contains($view,'Pre-upgrade'),'save pre upgrade');
    $snapshot=json_decode($profiles->logs[0]['lr_evidence'],true);
    check(count($snapshot['results'])===44 && $snapshot['results'][2]['status']==='Pass' && !str_contains($profiles->logs[0]['lr_evidence'],$profiles->token),'profile payload');
    check(str_contains(invoke($profiles,'profiles','POST',$params)[1],'Wait ten') && $profiles->writes===1,'profile cooldown');
    check(str_contains(invoke($profiles,'dashboard')[1],'First run'),'independent review history');
    $snapshot['executed']=gmdate('c',time()-30);
    $snapshot['sha256']=\RigbysCloud\LarissaExternalModule\Profiles\digest($snapshot);
    $profiles->logs[0]['lr_evidence']=json_encode($snapshot);
    $params['profile']='after';
    $params['base']=$snapshot['run_id'];
    $profiles->db='fail';
    $view=invoke($profiles,'profiles','POST',$params)[1];
    check(str_contains($view,'Regression') && $profiles->writes===2,'post upgrade regression');
    $profiles->logs[0]['lr_evidence']='{}';
    [$code,$intact]=invoke($profiles,'profiles');
    check($code===200 && str_contains($intact,'Profile runs are paused') && str_contains($intact,'Post-upgrade'),'isolate corrupt evidence');
    invoke($profiles,'profiles','POST',$params);
    check($profiles->writes===2,'damaged archive pauses profile writes');
    foreach (['run','export'] as $page) {
        check(invoke($m,$page)[0] === 405,'no GET '.$page);
        check(invoke($m,$page,'POST',[])[0] === 403,'missing token '.$page);
        check(invoke($m,$page,'POST',['redcap_csrf_token'=>[]])[0] === 403,'malformed token '.$page);
        check(invoke($m,$page,'POST',runPost($m),[],['HTTP_SEC_FETCH_SITE'=>'cross-site'])[0] === 403,'cross-site '.$page);
    }
    foreach (['', 'custom', ['ENV-01'], null, 1] as $selection) {
        check(invoke($m,'run','POST',runPost($m,$selection))[0] === 400,'invalid selection');
    }
    check(!$m->queries && !$m->writes,'all rejections precede execution');
    check($config['auth-ajax-actions'] === ['larissa-run'] && count(array_filter($config['system-settings'],fn($s)=>($s['super-users-only']??false)===true)) === 8,'native action and settings');
    check($m->getModuleDirectoryName() === 'larissa_v'.LarissaExternalModule::VERSION,'version');
    $ctx = Review::context($m);
    check($ctx['target']==='Not set' && $ctx['site']==='Unspecified' && $ctx['days']===0,'defaults');
    $payload = runPost($m);
    unset($payload['redcap_csrf_token']);
    $_POST = $_GET = [];
    $_SERVER = ['REQUEST_METHOD'=>'GET'];
    check($m->redcap_module_ajax('larissa-run',$payload)['status']===403,'GET ajax');
    $_SERVER = ['REQUEST_METHOD'=>'POST','HTTPS'=>'on'];
    foreach ([['other',$payload],['larissa-run','all'],['larissa-run',$payload,34],['larissa-run',$payload,null,'R'],
        ['larissa-run',$payload,null,null,null,null,null,'survey']] as $args) {
        check($m->redcap_module_ajax(...$args)['status']===403, 'reject unexpected action or context');
    }
    $regular = new LarissaExternalModule();
    $regular->super = false;
    check($regular->redcap_module_ajax('larissa-run',$payload)['status']===403 && !$regular->logReads,'no regular AJAX');
    $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
    check($m->redcap_module_ajax('larissa-run',$payload)['status']===403,'cross-site AJAX');
    unset($_SERVER['HTTP_SEC_FETCH_SITE']);
    check($m->redcap_module_ajax('larissa-run',[])['status']===400,'invalid payload');
    check(!$m->queries && !$m->writes,'no action before explicit run');
    $fallback = clone $m;
    $fallback->noBridge = true;
    [$code,$html] = invoke($fallback,'dashboard');
    check($code===200 && str_contains($html,'larissa-run-form') && !str_contains($html,'larissa.js') && !str_contains($html,'DEBUG_VALUE'),'fallback form');
    $fallback->token = '';
    check(invoke($fallback,'dashboard')[0]===403,'no CSRF token supplied');
    $bad = clone $m;
    $bad->badUrl = true;
    check(invoke($bad,'run','POST',runPost($m))[0]===500 && !$bad->writes,'bad URL stops before work');
    check(invoke($m,'dashboard','GET',[],['lr_before'=>'-1'])[0]===400,'history cursor');
    check(invoke($m,'dashboard','GET',[],['larissa_run'=>[]])[0]===404,'invalid run');
    check(invoke($m,'export','POST',exportPost($m,str_repeat('0',24),'json'))[0]===404,'unknown export');
    check(invoke($m,'export','POST',exportPost($m,str_repeat('0',24),'raw'))[0]===400,'unknown format');
    $object = clone $m;
    check($object->redcap_module_ajax('larissa-run',(object)$payload)['ok'],'host passes object payload');
    $expected = match ($argv[2] ?? '') {'unknown'=>'Not Verified',default=>'Pass'};
    $initial = clone $m;
    [$code,$body] = invoke($initial,'run','POST',runPost($initial,'ENV-01'));
    check($code===303 && $body==='' && !$initial->queries && $initial->writes===1,'form with no history');
    $first = (new History($initial))->load()[0];
    check(count($first['results'])===1 && $first['results']['ENV-01']['status']===$expected,'version result');
    check(invoke($initial,'run','POST',runPost($initial))[0]===409,'stale form');
    check(invoke($initial,'run','POST',runPost($initial,'all',$first['id']))[0]===429,'cooldown');

    // Synthetic data saved by the v0.1.0 module using a mock host.
    $key = 'larissa-pilot-history-010';
    $legacy = json_decode(file_get_contents(__DIR__.'/legacy.json'),true,20,JSON_THROW_ON_ERROR);
    $legacy[0]['started'] = time()-120;
    foreach ($legacy[0]['results'] as $id=>$r) { $legacy[0]['results'][$id]['at'] = $legacy[0]['started']; }
    $m->settings[$key] = $original = json_encode($legacy);
    $old = $legacy[0]['id'];
    [$code,$historical] = invoke($m,'dashboard');
    check($code===200 && str_contains($historical,'Historical evidence') && str_contains($historical,'Revalidation required'),'legacy never silently current');
    [$code,$body] = invoke($m,'export','POST',exportPost($m,$old,'json'));
    $doc = json_decode($body,true,20,JSON_THROW_ON_ERROR);
    check($code===200 && $doc['module_version']==='0.1.0' && $doc['native_log_id']==='Legacy' &&
        $doc['results'][3]['expected']==='larissa_v0.1.0' && $doc['results'][3]['status']==='Pass','preserve original expectations');
    check(!$m->writes && !$m->queries,'old run read only');
    $payload['larissa_previous'] = $old;
    $reply = $m->redcap_module_ajax('larissa-run',$payload);
    check($reply['ok'] && History::validId($reply['run']) && $m->writes===1 && $m->queries===1,'AJAX full set');
    check($m->settings===[$key=>$original],'legacy unchanged');
    $history = new History($m);
    $runs = $history->load();
    $full = $runs[0];
    $id = $reply['run'];
    check(count($runs)===2 && $full['id']===$id && count($full['results'])===9 && $full['log_id']===1,'read back native run');
    check($full['actor']==='mock.operator' && in_array('EM-01',$full['changed'],true),'metadata and changes');
    check($full['results']['EM-01']['status']==='Pass' && $full['results']['DB-01']['status']==='Pass','identity and database');
    check(!str_contains($m->logs[0]['lr_evidence'],$m->token) && str_contains($m->logs[0]['lr_checks'],'DB-01=Pass'),'minimal summary');
    check($m->redcap_module_ajax('larissa-run',$payload)['status']===409,'stale AJAX');
    [$code,$html] = invoke($m,'dashboard');
    check($code===200 && str_contains($html,'mock.operator') && str_contains($html,'Changed since previous checks') && str_contains($html,'9 checks'),'dashboard with evidence');
    capture('dashboard.html',$html);
    [$code,$earlier] = invoke($m,'dashboard','GET',[],['larissa_run'=>$old]);
    check($code===200 && str_contains($earlier,'Back to latest run') && str_contains($earlier,'Historical evidence'),'older selection');
    capture('earlier.html',$earlier);
    foreach (['csv','json','html'] as $format) {
        [$code,$out] = invoke($m,'export','POST',exportPost($m,$id,$format));
        check($code===200 && str_contains($out,$id) && str_contains($out,'EM-01') && !str_contains($out,$m->token)
            && !str_contains($out,'mock.operator') && !str_contains($out,'DEBUG_VALUE'),'export '.$format);
        if ($format==='json') {
            $doc = json_decode($out,true,20,JSON_THROW_ON_ERROR);
            check(count($doc['results'])===9 && $doc['native_log_id']===1 && $doc['results'][0]['status']===$expected,'structured report');
        }
        if ($format==='csv') { check(substr_count($out,"\r\n")===10,'CSV row count'); }
        if ($format==='html') { check(substr_count($out,'<article>')===9,'print row count'); }
        capture('report.'.$format,$out);
    }
    check($m->queries===1 && $m->writes===1,'review and export are passive');
    $newer = clone $m;
    $newer->logs[0]['username'] = '<abc> & "operator"';
    check(str_contains(invoke($newer,'dashboard')[1],'&lt;abc&gt; &amp; &quot;operator&quot;'),'account escaped');
    $unsafe = $full;
    $unsafe['definitions']['ENV-01'][1] = '=test';
    check(str_contains(Report::generate($unsafe,'csv',$ctx),"'=test"),'spreadsheet formula neutralized');
    foreach (['module'=>'0.1.9','library'=>'0.9.9','php'=>'7.4.0','redcap'=>'17.3.33','target'=>'17.3.21','days'=>30] as $field=>$prev) {
        $up = clone $m;
        $row = json_decode($up->logs[0]['lr_evidence'],true);
        $row[$field] = $prev;
        $up->logs[0]['lr_evidence'] = json_encode($row);
        [$code,$out] = invoke($up,'dashboard');
        check($code===200 && str_contains($out,'Revalidation required') && str_contains($out,'Historical evidence'),'upgrade '.$field);
        [$code,$out] = invoke($up,'export','POST',exportPost($up,$id,'json'));
        check($code===200 && json_decode($out,true)['evidence_scope']==='Historical evidence','upgrade report '.$field);
    }
    $basis = $full;
    $basis['redcap'] = '17.3.34';
    $known = array_replace($ctx,['redcap'=>'17.3.34']);
    foreach ($basis['results'] as $k=>$r) { $basis['results'][$k]['status']='Pass'; }
    $now = time();
    check(Review::assess([$basis],$known,$now)['title']==='Full check set current','all clear');
    $partial = $basis;
    $partial['results'] = ['DB-01'=>$basis['results']['DB-01']];
    $partial['results']['DB-01']['status']='Error';
    $state = Review::assess([$partial,$basis],$known,$now);
    check($state['title']==='Review required' && $state['tasks'][0]['check']==='DB-01','latest failed recheck');
    $pass = $partial;
    $pass['results']['DB-01']['status']='Pass';
    check(!Review::assess([$pass,$partial,$basis],$known,$now)['tasks'],'recheck clears task');
    $drift = $basis;
    $drift['module']='0.1.8';
    check(Review::assess([$pass,$drift,$basis],$known,$now)['title']==='Revalidation required','partial cannot reuse older baseline');
    check(Review::assess([$basis,$drift],$known,$now)['title']==='Full check set current','full run restores baseline');
    $known['days'] = $basis['days'] = 7;
    check(!Review::differences($basis,$known,$basis['started']+604799),'within interval');
    check(in_array('Review interval elapsed',Review::differences($basis,$known,$basis['started']+604800),true),'expiry at boundary');
    check((bool)Review::differences($basis,$known,$basis['started']-120),'future clock');
    $custom = new LarissaExternalModule();
    $stale = runPost($custom);
    $custom->settings = ['larissa-target-release'=>'17.3.35','larissa-review-days'=>'30'];
    check(invoke($custom,'run','POST',$stale)[0]===409,'setting changed in open tab');
    check(invoke($custom,'run','POST',runPost($custom))[0]===303,'custom target');
    $saved=(new History($custom))->load()[0];
    check($saved['target']==='17.3.35' && $saved['days']===30 && $saved['definitions']['ENV-01'][4]==='17.3.35'
        && $saved['results']['ENV-01']['status']===match($argv[2]??''){'drift'=>'Pass','unknown'=>'Not Verified',default=>'Warning'},'custom settings applied');
    $custom->settings['larissa-review-days']='14';
    check(invoke($custom,'dashboard')[0]===422,'invalid policy');
    $custom->settings = ['larissa-target-release'=>'bad'];
    check(invoke($custom,'dashboard')[0]===422,'invalid release');

    foreach (['denyStorage','failRead','truncate','missingId'] as $field) {
        $blocked = new LarissaExternalModule();
        $blocked->$field = true;
        [$code,$out] = invoke($blocked,'run','POST',runPost($blocked));
        check($code===503 && !str_contains($out,'DEBUG_VALUE'),'no success without a receipt and readback '.$field);
        if ($field==='failRead') {
            check(!$blocked->queries && !$blocked->writes && str_contains(invoke($blocked,'dashboard')[1],'Runs are paused'),'pause if log unavailable');
        }
    }
    $fault = new LarissaExternalModule();
    $fault->db='throw';
    $fault->folder='invalid';
    check(invoke($fault,'run','POST',runPost($fault),[],['HTTPS'=>'off'])[0]===303,'capture errors');
    $row=(new History($fault))->load()[0];
    check($row['results']['DB-01']['status']==='Error' && $row['results']['EM-01']['status']==='Warning'
        && $row['results']['WEB-01']['status']==='Not Verified' && !str_contains(json_encode($row),'DEBUG_VALUE'),'sanitized failures and proxy');
    $fault = clone $m;
    $fault->settings[$key] = 'bad';
    $h=new History($fault);
    check(count($h->load())===1 && $h->incomplete,'isolate corrupt legacy');
    $fault=clone $m;
    $fault->logs[0]['lr_evidence']='bad';
    $h=new History($fault);
    check(count($h->load())===1 && $h->incomplete && str_contains(invoke($fault,'dashboard')[1],'could not be read'),'isolate corrupt native log');

    check(invoke($fault,'run','POST',runPost($fault))[0]===503,'stop new runs when current review evidence is damaged');
    $paged = new LarissaExternalModule();
    for ($i=1; $i<=29; ++$i) {
        $row = $m->logs[0];
        $row['log_id']=(string)$i;
        $copy=json_decode($row['lr_evidence'],true);
        $copy['id']=$row['lr_run']=sprintf('%024x',$i);
        $copy['started'] += $i-100;
        $row['lr_evidence']=json_encode($copy);
        $paged->logs[]=$row;
    }
    $h = new History($paged);
    $recent = $h->load();
    check(count($recent)===25 && $h->more && $h->cursor===5,'history first page');
    $previous=$h->load($h->cursor);
    check(count($previous)===4 && !$h->more && $previous[3]['log_id']===1,'older page');
    $firstId=sprintf('%024x',1);
    check($h->find($recent,$firstId)['log_id']===1,'find older run');
    check(invoke($paged,'export','POST',exportPost($paged,$firstId,'json'))[0]===200,'export older run');
    check(str_contains(invoke($paged,'dashboard','GET',[],['lr_before'=>'5'])[1],'4 on this page'),'render older page');
    $earlierExport = json_decode(invoke($paged,'export','POST',exportPost($paged,$firstId,'json'))[1],true);
    check($earlierExport['evidence_scope']===($ctx['redcap']==='Unavailable' ? 'Historical evidence' : 'Earlier run'),'older export label');
    $fault=clone $m;
    $bad=json_decode($fault->logs[0]['lr_evidence'],true);
    $bad['definitions']['UNUSED']=null;
    $fault->logs[0]['lr_evidence']=json_encode($bad);
    check(invoke($fault,'dashboard')[0]===200 && str_contains(invoke($fault,'dashboard')[1],'could not be read'),'isolate extra definitions');
    // Self-verification uses the same authenticated profile route.
    $self = new LarissaExternalModule();
    $selfPost=['action'=>'self','redcap_csrf_token'=>$self->token];
    [$code,$view]=invoke($self,'profiles','POST',$selfPost);
    check($code===200 && str_contains($view,'LAR-010') && !$self->queries,'self-check scope');
    $selfRun=json_decode($self->logs[0]['lr_evidence'],true);
    $statuses=array_column($selfRun['results'],'status','id');
    check(count($statuses)===10 && $statuses['LAR-008']==='Not Verified','no initial history');
    foreach (['001','003','005','007','009','010'] as $id) check($statuses['LAR-'.$id]==='Pass','self '.$id);
    check($statuses['LAR-002']===($ctx['redcap']==='Unavailable'?'Not Verified':'Pass'),'host requirements');
    check(!\RigbysCloud\LarissaExternalModule\Profiles\compatible($selfRun,false),'self excluded from baselines');
    if (is_file($root.'/manifest.json')) {
        $files=\RigbysCloud\LarissaExternalModule\Profiles\RELEASE_FILES;
        $pin=hash_file('sha256',$root.'/manifest.json');
        foreach ([''=>'Not Verified','wrong'=>'Fail',$pin=>'Pass'] as $value=>$expected) {
            putenv('LARISSA_MANIFEST_SHA256='.$value);
            check(\RigbysCloud\LarissaExternalModule\Profiles\integrity($files,true)[0]===$expected,'pin '.$expected);
        }
        putenv('LARISSA_MANIFEST_SHA256');
    }
    require __DIR__.'/portability.php';
    require __DIR__.'/foundation.php';
    require __DIR__.'/validation.php';
    require __DIR__.'/qualification.php';
    echo "$n assertions passed\n";
}
