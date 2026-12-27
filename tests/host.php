<?php
// Local-only test doubles. Never install this folder in REDCap.
declare(strict_types=1);
namespace ExternalModules {
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    abstract class AbstractExternalModule
    {
        public $authenticated = true, $super = true, $pid = null, $enabled = true, $settings = [];
        public string $db = 'ok', $folder = 'larissa_v0.7.1', $token = 'fixture-only-form-token';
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
            } elseif ((!str_starts_with($sql,'SELECT log_id, username, lr_run, lr_evidence WHERE message = ?')
                && !($params[0]==='Larissa profile verification' && str_starts_with($sql,'SELECT log_id, lr_run, lr_evidence WHERE message = ?')))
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
    use RigbysCloud\LarissaExternalModule\Review;
    $root = $argv[1] ?? dirname(__DIR__);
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
}
