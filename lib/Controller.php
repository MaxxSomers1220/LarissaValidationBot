<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

final class Controller
{
    private const METHODS = [
        'dashboard'=>['GET'], 'run'=>['POST'], 'export'=>['POST'],
        'profiles'=>['GET','POST'], 'requirements'=>['GET','POST'], 'reports'=>['GET','POST']
    ];

    public function __construct(private LarissaExternalModule $module) {}

    /** Common entry point for the six framework pages, including direct request denials. */
    public static function dispatch(mixed $module, string $page): void
    {
        if (!headers_sent()) {
            header('Cache-Control: private, no-store, max-age=0');
            header('X-Content-Type-Options: nosniff');
            header('Content-Type: text/html; charset=utf-8');
            // Keep same-origin form requests identifiable to the host.
            header('Referrer-Policy: same-origin');
        }
        if (!$module instanceof LarissaExternalModule) {
            self::problem(403, 'Larissa could not find the REDCap module context. Reopen the module from Control Center.');
            return;
        }
        if (!$module->larissaHasAccess()) {
            self::problem(403, 'This module requires an authenticated REDCap super user in Control Center.');
            return;
        }
        try {
            (new self($module))->handle($page);
        } catch (\Throwable) {
            self::problem(500, 'Larissa could not open this page. Reopen the module from Control Center. If this continues, check the External Modules log.');
        }
    }

    private function url(string $page): string
    {
        // Decode before parsing. Otherwise the # in a numeric ampersand entity
        // turns the remaining query (including the page name) into a fragment.
        $generated = html_entity_decode($this->module->getUrl($page), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/[\x00-\x20\x7f]/', $generated) || str_contains($generated, '\\')
            || str_contains($generated, '#') || str_contains($generated, '&amp;')) {
            throw new \RuntimeException('Invalid framework URL.');
        }
        $parts = parse_url($generated);
        $path = $parts['path'] ?? '';
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
            throw new \RuntimeException('A root-relative or absolute framework URL is required.');
        }
        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    public static function selectedUrl(string $base, string $id): string
    {
        return $base . (str_contains($base, '?') ? '&' : '?') . 'larissa_run=' . rawurlencode($id);
    }

    private static function problem(int $status, string $message): void
    {
        if (!headers_sent()) { http_response_code($status); header('Content-Type: text/plain; charset=utf-8'); }
        echo $message;
    }

    /** Shared request validation for the native form and the single authenticated AJAX action. */
    public function run(array $params, bool $nativeForm=false): array
    {
        require_once __DIR__.'/History.php';
        require_once __DIR__.'/Review.php';
        $selection = $params['larissa_check'] ?? null;
        $setup=$nativeForm && $selection==='setup';
        if (!is_string($selection) || (!$setup && !in_array($selection,['all','system'],true) && !isset(Checks::DEFINITIONS[$selection]))) {
            return ['ok'=>false, 'status'=>400];
        }
        try { $ctx = Review::context($this->module); }
        catch (\UnexpectedValueException) { return ['ok'=>false, 'status'=>422]; }
        $history = new History($this->module);
        $runs = $history->load();
        if ($history->offline || $history->incomplete) { return ['ok'=>false, 'status'=>503]; }
        if (($params['larissa_previous'] ?? null) !== ($runs[0]['id'] ?? 'empty')
            || ($params['larissa_context'] ?? null) !== Review::signature($ctx)) {
            return ['ok'=>false, 'status'=>409];
        }
        $age = $runs ? time() - $runs[0]['started'] : null;
        if ($age !== null && $age >= 0 && $age < History::COOLDOWN) {
            return ['ok'=>false, 'status'=>429];
        }
        if ($selection==='system' || $setup) {
            require_once __DIR__.'/SystemVerification.php';
            try {
                $labels=$setup?SiteSetup::requested($ctx,$params):null;
                $service=new SystemVerification($this->module,$labels?->context()??$ctx);
                return $service->execute($history,$runs,$params['larissa_system']??null,$labels);
            } catch (\UnexpectedValueException) { return ['ok'=>false,'status'=>422]; }
            catch (\Throwable) { return ['ok'=>false,'status'=>503]; }
        }
        $run = Checks::execute($this->module, $selection, $ctx);
        try { $history->save($run, $runs); }
        catch (\Throwable $e) { return ['ok'=>false, 'status'=>503]; }
        return ['ok'=>true, 'status'=>200, 'run'=>$run['id']];
    }

    private function dashboard(array $context, string $token): void
    {
        require_once __DIR__.'/Dashboard.php';
        $history = new History($this->module);
        $runs = $history->load();
        $selected = $runs[0] ?? null;
        $list = $runs;
        $older = isset($_GET['lr_before']);
        if ($older) {
            $cursor = $_GET['lr_before'];
            if (!is_string($cursor) || !preg_match('/^[1-9][0-9]{0,17}$/D', $cursor)) {
                self::problem(400, 'Invalid history page.'); return;
            }
            $list = $history->load((int)$cursor);
        }
        if (isset($_GET['larissa_run'])) {
            $id = $_GET['larissa_run'];
            if (!Evidence::validId($id) || !($selected = $history->find($runs, $id))) {
                self::problem(404, 'Run unavailable. Return to the module and check the local log retention policy.'); return;
            }
        }
        $urls = ['requirements'=>$this->url('requirements.php'), 'reports'=>$this->url('reports.php'),
            'profiles'=>$this->url('profiles.php'), 'dashboard'=>$this->url('dashboard.php'), 'run'=>$this->url('run.php'),
            'export'=>$this->url('export.php'), 'css'=>$this->url('assets/larissa.css')];
        [$name, $script] = $this->javascript();
        $now = time();
        $state = Review::assess($runs, $context, $now, $history->incomplete) + [
            'older'=>$older, 'more'=>$history->more ? $history->cursor : null,
            'offline'=>$history->offline || $history->incomplete, 'previous'=>$runs[0]['id'] ?? 'empty', 'now'=>$now
        ];
        require_once __DIR__.'/SystemVerification.php';
        $system=(new SystemVerification($this->module,$context))->overview($state['offline']);
        $system['saved']=$system['current'] && ($_GET['lr_saved']??null)===$system['current']['id']
            && ($_GET['larissa_run']??null)===$system['current']['review_id'];
        $state['show_history']=$older || ($_GET['lr_recent']??'')==='1';
        $state['inspect']=$state['show_history'] || (isset($_GET['larissa_run']) && !$system['saved']);
        $state['system']=$system;
        echo Dashboard::render($urls, $token, $name, $context, $list, $selected, $state);
        echo $script;
    }

    private function javascript(): array
    {
        // Native initialization may return JavaScript or print it, depending on the host.
        $level = ob_get_level();
        try {
            $src = $this->url('assets/larissa.js');
            ob_start();
            $initialization = $this->module->initializeJavascriptModuleObject();
            $printed = ob_get_clean();
            $candidate = $this->module->getJavascriptModuleObjectName();
            if (is_string($candidate) && $candidate !== '') {
                $script = $printed ?: (is_string($initialization) ? $initialization : '');
                return [$candidate, $script . '<script defer src="' . Report::h($src) . '"></script>'];
            }
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) { ob_end_clean(); }
        }
        return ['', ''];
    }

    private function handle(string $page): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        $allowed = self::METHODS[$page] ?? null;
        if (!$allowed) { self::problem(404, 'Unknown module page.'); return; }
        if (!in_array($method, $allowed, true)) {
            if (!headers_sent()) { header('Allow: ' . implode(', ', $allowed)); }
            self::problem(405, 'Unsupported method. Return to the module in Control Center.'); return;
        }
        // REDCap validates the token. Reject malformed forms and cross-origin POSTs before reading settings.
        if ($method === 'POST') {
            $submitted = $_POST['redcap_csrf_token'] ?? null;
            if (!is_string($submitted) || trim($submitted) === '' ||
                in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site','same-site'], true)) {
                self::problem(403, 'Reopen the module from Control Center.'); return;
            }
            if (!empty($_FILES)) { self::problem(400, 'File uploads are unavailable.'); return; }
            if (headers_sent()) { self::problem(500, 'Unexpected page output. No operation was started.'); return; }
        }
        if ($page === 'run') { $this->submit(); return; }
        $token = '';
        if ($page !== 'export') {
            $token = $this->module->getCSRFToken();
            if (!is_string($token) || $token === '') {
                self::problem(403, 'Unable to initialize the protected form. Reopen the module from Control Center.'); return;
            }
            if ($page !== 'dashboard' && headers_sent()) {
                self::problem(500, 'REDCap started sending output before Larissa could open the page. Check the page configuration and PHP log.'); return;
            }
            if ($page !== 'dashboard') {
                $this->workspace($page, $token, $method === 'POST');
                return;
            }
        }
        require_once __DIR__.'/History.php';
        require_once __DIR__.'/Report.php';
        try { $context = Review::context($this->module); }
        catch (\UnexpectedValueException) {
            self::problem(422, 'Check the site labels, release target and review interval in the module settings.'); return;
        }
        if ($page === 'dashboard') $this->dashboard($context, $token);
        else $this->export($context);
    }

    private function workspace(string $page, string $token, bool $post): void
    {
        if ($page === 'profiles') {
            require_once __DIR__.'/../profiles/Console.php';
            try { $environment = Profiles\environment($this->module); }
            catch (\UnexpectedValueException) {
                self::problem(422, 'Check the module labels, version, service and extension settings in Control Center.'); return;
            }
            Profiles\dashboard($environment, false, new Profiles\LogRepository($this->module),
                $token, $this->url('profiles.php'), $this->url('dashboard.php'));
            return;
        }
        require_once __DIR__.'/../validation/Portal.php';
        $urls = ['css'=>$this->url('validation/workspace.css')];
        foreach (['requirements','reports','dashboard','profiles'] as $link) $urls[$link] = $this->url($link.'.php');
        try {
            (new Validation\Portal($this->module))->handle($page, $urls, $token, $post ? $_POST : [], $post);
        } catch (Validation\InputError $failure) {
            self::problem(422, $failure->getMessage());
        } catch (\UnexpectedValueException) {
            self::problem(422, 'Check the module labels, version, service and extension settings.');
        } catch (\Throwable) {
            self::problem(503, 'Unable to confirm validation history. Check the External Modules log and retention policy before retrying.');
        }
    }

    private function submit(): void
    {
        $base = $this->url('dashboard.php');
        $reply = $this->run($_POST,true);
        if (!$reply['ok']) {
            $setup=($_POST['larissa_check']??null)==='setup';
            $system=$setup || ($_POST['larissa_check']??null)==='system';
            if ($reply['status'] === 429) { header('Retry-After: ' . ($system?10:History::COOLDOWN)); }
            $message=match ($reply['status']) {
                409 => 'The environment, settings or history changed. Reopen the module before starting a run.',
                422 => $setup?'Choose an environment and a valid, non-sensitive alias. Keep any existing label unchanged.'
                    :'Check the site labels, release target and review interval in the module settings.',
                429 => $system?'Wait ten seconds after the last dashboard or profile run, then reopen the module.'
                    :'Wait five seconds between runs, then return to the module.',
                503 => $system?'Unable to confirm a complete packet. Labels or individual runs may have been saved. Review the module settings and log before retrying.'
                    :'The module could not confirm the saved evidence. Review the module log before retrying.',
                default => 'Select an available check.'
            };
            if (!empty($reply['collision'])) {
                $message='This label already has evidence. Choose another alias or restore the original labels in module settings.';
            }
            self::problem($reply['status'],$message);
            return;
        }
        $url=self::selectedUrl($base,$reply['run']);
        if (isset($reply['packet'])) $url.='&lr_saved='.rawurlencode($reply['packet']);
        else $url.='#lr-individual';
        header('Location: ' . $url, true, 303);
        echo '<p>Verification saved. <a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">View the saved results</a></p>';
    }

    private function export(array $context): void
    {
        require_once __DIR__.'/Download.php';
        $id = $_POST['larissa_run'] ?? null;
        $format = $_POST['larissa_format'] ?? null;
        if (!Evidence::validId($id) || !is_string($format) || !isset(Download::TYPES[$format])) {
            self::problem(400, 'Invalid report request.'); return;
        }
        $history = new History($this->module);
        $recent = $history->load();
        $run = $history->find($recent, $id);
        if (!$run) { self::problem(404, 'This run is no longer available.'); return; }
        $report = Report::generate($run, $format, $context, ($recent[0]['id'] ?? null) !== $id);
        Download::send($id, $format, $report, $format === 'html' ? self::selectedUrl($this->url('dashboard.php'), $id) . '#lr-individual' : '');
    }
}
