<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

final class Controller
{
    private History $history;
    public function __construct(private LarissaExternalModule $module)
    {
        $this->history = new History($module);
    }

    private function url(string $page): string
    {
        $generated = str_replace('&amp;', '&', $this->module->getUrl($page));
        if (preg_match('/[\x00-\x20\x7f]/', $generated) || str_contains($generated, '\\')) {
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
    public function run(array $params): array
    {
        $selection = $params['larissa_check'] ?? null;
        if (!is_string($selection) || ($selection !== 'all' && !isset(Checks::DEFINITIONS[$selection]))) {
            return ['ok'=>false, 'status'=>400];
        }
        $ctx = Review::context($this->module);
        $runs = $this->history->load();
        if ($this->history->offline || $this->history->incomplete) { return ['ok'=>false, 'status'=>503]; }
        if (($params['larissa_previous'] ?? null) !== ($runs[0]['id'] ?? 'empty')
            || ($params['larissa_context'] ?? null) !== Review::signature($ctx)) {
            return ['ok'=>false, 'status'=>409];
        }
        $age = $runs ? time() - $runs[0]['started'] : null;
        if ($age !== null && $age >= 0 && $age < History::COOLDOWN) {
            return ['ok'=>false, 'status'=>429];
        }
        $run = Checks::execute($this->module, $selection, $ctx);
        try { $this->history->save($run, $runs); }
        catch (\Throwable $e) { return ['ok'=>false, 'status'=>503]; }
        return ['ok'=>true, 'status'=>200, 'run'=>$run['id']];
    }

    private function dashboard(array $context): void
    {
        $runs = $this->history->load();
        $selected = $runs[0] ?? null;
        $list = $runs;
        $older = isset($_GET['lr_before']);
        if ($older) {
            $cursor = $_GET['lr_before'];
            if (!is_string($cursor) || !preg_match('/^[1-9][0-9]{0,17}$/D', $cursor)) {
                self::problem(400, 'Invalid history page.'); return;
            }
            $list = $this->history->load((int)$cursor);
        }
        if (isset($_GET['larissa_run'])) {
            $id = $_GET['larissa_run'];
            if (!History::validId($id) || !($selected = $this->history->find($runs, $id))) {
                self::problem(404, 'Run unavailable. Return to the module and check the local log retention policy.'); return;
            }
        }
        $token = $this->module->getCSRFToken();
        if (!is_string($token) || $token === '') {
            self::problem(403, 'REDCap did not supply a form token. Reopen the module after signing in.'); return;
        }
        $urls = ['requirements'=>$this->url('requirements.php'), 'reports'=>$this->url('reports.php'),
            'profiles'=>$this->url('profiles.php'), 'dashboard'=>$this->url('dashboard.php'), 'run'=>$this->url('run.php'),
            'export'=>$this->url('export.php'), 'css'=>$this->url('assets/larissa.css')];
        $name = '';
        $script = '';
        // Native initialization may return JavaScript or print it, depending on the host.
        $level = ob_get_level();
        try {
            $src = $this->url('assets/larissa.js');
            ob_start();
            $initialization = $this->module->initializeJavascriptModuleObject();
            $printed = ob_get_clean();
            $candidate = $this->module->getJavascriptModuleObjectName();
            if (is_string($candidate) && $candidate !== '') {
                $name = $candidate;
                $script = $printed ?: (is_string($initialization) ? $initialization : '');
                $script .= '<script defer src="' . Report::h($src) . '"></script>';
            }
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) { ob_end_clean(); }
            $name = $script = '';
        }
        $now = time();
        $state = Review::assess($runs, $context, $now, $this->history->incomplete);
        $state['older'] = $older;
        $state['more'] = $this->history->more ? $this->history->cursor : null;
        $state['offline'] = $this->history->offline || $this->history->incomplete;
        $state['previous'] = $runs[0]['id'] ?? 'empty';
        $state['now'] = $now;
        echo Dashboard::render($urls, $token, $name, $context, $list, $selected, $state);
        echo $script;
    }

    public function handle(string $page): void
    {
        if (in_array($page, ['profiles','requirements','reports'], true)) {
            $method = $_SERVER['REQUEST_METHOD'] ?? '';
            if (!in_array($method, ['GET','POST'], true)) {
                self::problem(405, 'Use GET or POST.'); return;
            }
            // The External Module Framework validates the submitted token before dispatch.
            if ($method === 'POST' && (!is_string($_POST['redcap_csrf_token'] ?? null)
                || trim($_POST['redcap_csrf_token']) === ''
                || in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site','same-site'], true))) {
                self::problem(403, 'Reopen the module from Control Center.'); return;
            }
            $token = $this->module->getCSRFToken();
            if (!is_string($token) || $token === '' || headers_sent()) {
                self::problem(403, 'Unable to initialize the protected form.'); return;
            }
            if ($page !== 'profiles') {
                if (!empty($_FILES)) { self::problem(400, 'File uploads are unavailable.'); return; }
                require_once __DIR__.'/../validation/Portal.php';
                $urls = ['css'=>$this->url('validation/workspace.css')];
                foreach (['requirements','reports','dashboard','profiles'] as $link) $urls[$link]=$this->url($link.'.php');
                try {
                    (new Validation\Portal($this->module))->handle($page,$urls,$token,$method==='POST'?$_POST:[],$method==='POST');
                } catch (Validation\InputError $failure) {
                    self::problem(422,$failure->getMessage());
                } catch (\UnexpectedValueException) {
                    self::problem(422,'Check the module labels, version, service and extension settings.');
                } catch (\Throwable) {
                    self::problem(503,'Unable to confirm validation history. Check the External Modules log and retention policy before retrying.');
                }
                return;
            }
            require_once __DIR__.'/../profiles/Console.php';
            try { $environment = Profiles\environment($this->module); }
            catch (\UnexpectedValueException) {
                self::problem(422, 'Check the module labels, version, service and extension settings in Control Center.'); return;
            }
            Profiles\dashboard($environment, false, new Profiles\LogRepository($this->module),
                $token, $this->url('profiles.php'), $this->url('dashboard.php'));
            return;
        }
        if (!in_array($page, ['dashboard','run','export'], true)) {
            self::problem(404, 'Unknown module page.'); return;
        }
        $method = $page === 'dashboard' ? 'GET' : 'POST';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
            if (!headers_sent()) { header('Allow: ' . $method); }
            self::problem(405, 'Unsupported method. Return to the module in Control Center.'); return;
        }
        try { $context = Review::context($this->module); }
        catch (\UnexpectedValueException $e) {
            self::problem(422, 'Check the site labels, release target and review interval in the module settings.'); return;
        }
        if ($page === 'dashboard') { $this->dashboard($context); return; }

        // Native EM Framework validates form tokens. This check also rejects absent or malformed fields.
        $token = $_POST['redcap_csrf_token'] ?? null;
        if (!is_string($token) || trim($token) === '' ||
            in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site','same-site'], true)) {
            self::problem(403, 'Please reopen the module in Control Center and retry.'); return;
        }
        if (headers_sent()) { self::problem(500, 'Unexpected page output. No operation was started.'); return; }
        if ($page === 'run') {
            $base = $this->url('dashboard.php');
            $reply = $this->run($_POST);
            if (!$reply['ok']) {
                if ($reply['status'] === 429) { header('Retry-After: ' . History::COOLDOWN); }
                self::problem($reply['status'], match ($reply['status']) {
                    409 => 'The environment, settings or history changed. Reopen the module before starting a run.',
                    429 => 'Wait five seconds between runs, then return to the module.',
                    503 => 'The module could not confirm the saved evidence. Review the module log before retrying.',
                    default => 'Select an available check.'
                });
                return;
            }
            header('Location: ' . self::selectedUrl($base, $reply['run']), true, 303);
            return;
        }

        $id = $_POST['larissa_run'] ?? null;
        $format = $_POST['larissa_format'] ?? null;
        if (!History::validId($id) || !in_array($format, ['csv','json','html'], true)) {
            self::problem(400, 'Invalid report request.'); return;
        }
        $recent = $this->history->load();
        $run = $this->history->find($recent, $id);
        if (!$run) { self::problem(404, 'This run is no longer available.'); return; }
        $report = Report::generate($run, $format, $context, ($recent[0]['id'] ?? null) !== $id);
        $types = ['json'=>'application/json','csv'=>'text/csv','html'=>'text/html'];
        $disposition = $format === 'html' ? 'inline' : 'attachment';
        header('Content-Type: ' . $types[$format] . '; charset=utf-8');
        header('Content-Disposition: ' . $disposition . '; filename="larissa-' . $id . '.' . $format . '"');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        echo $report;
    }
}
