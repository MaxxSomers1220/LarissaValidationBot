<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

if (!class_exists(\ExternalModules\AbstractExternalModule::class)) {
    http_response_code(403);
    return;
}

class LarissaExternalModule extends \ExternalModules\AbstractExternalModule
{
    public const VERSION = '0.2.0';
    public const TARGET = '17.3.34';

    public function larissaHasAccess(): bool
    {
        try {
            $absent = [null, '', false, 0, '0'];
            $yes = [true, 1, '1'];
            return !isset($_GET['NOAUTH']) && !isset($_POST['NOAUTH'])
                && !isset($_GET['record']) && !isset($_POST['record'])
                && in_array($_GET['pid'] ?? null, $absent, true)
                && in_array($_POST['pid'] ?? null, $absent, true)
                && in_array($this->getProjectId(), $absent, true)
                && in_array($this->isAuthenticated(), $yes, true)
                && in_array($this->isSuperUser(), $yes, true)
                && in_array($this->isModuleEnabled('larissa'), $yes, true);
        } catch (\Throwable $failure) { return false; }
    }

    private function larissaController(): Controller
    {
        require_once __DIR__ . '/lib/Checks.php';
        require_once __DIR__ . '/lib/Legacy.php';
        require_once __DIR__ . '/lib/Review.php';
        require_once __DIR__ . '/lib/History.php';
        require_once __DIR__ . '/lib/Report.php';
        require_once __DIR__ . '/lib/Dashboard.php';
        require_once __DIR__ . '/lib/Controller.php';
        return new Controller($this);
    }

    public function larissaPage(string $page): void
    {
        if (!headers_sent()) {
            header('Cache-Control: private, no-store, max-age=0');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: no-referrer');
        }
        if (!$this->larissaHasAccess()) {
            if (!headers_sent()) { http_response_code(403); }
            echo 'Larissa requires an authenticated REDCap super user in Control Center.';
            return;
        }
        try {
            $this->larissaController()->handle($page);
        } catch (\Throwable $failure) {
            if (!headers_sent()) { http_response_code(500); }
            echo 'Larissa could not complete the request. Review module settings and the External Modules log before retrying.';
        }
    }

    /** REDCap validates the authenticated JavaScript Module Object request. No survey or public actions. */
    public function redcap_module_ajax($action, $payload, $project_id = null, $record = null, $instrument = null,
        $event_id = null, $repeat_instance = null, $survey_hash = null, $response_id = null,
        $survey_queue_hash = null, $page = null, $page_full = null, $user_id = null, $group_id = null)
    {
        if ($payload instanceof \stdClass) { $payload = get_object_vars($payload); }
        if ($action !== 'larissa-run' || !is_array($payload)
            || !in_array($project_id, [null, '', false, 0, '0'], true)
            || !in_array($record, [null, '', false], true) || !empty($survey_hash) || !empty($survey_queue_hash)
            || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site','same-site'], true)
            || !$this->larissaHasAccess()) {
            return ['ok'=>false, 'status'=>403];
        }
        try {
            return $this->larissaController()->run($payload);
        } catch (\UnexpectedValueException $failure) {
            return ['ok'=>false, 'status'=>422];
        } catch (\Throwable $failure) {
            return ['ok'=>false, 'status'=>500];
        }
    }
}
