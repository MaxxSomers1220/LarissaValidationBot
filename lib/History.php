<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

require_once __DIR__.'/Checks.php';

/** Append one snapshot per run. The old setting is read through a read-only adapter. */
final class History
{
    private const LEGACY_KEY = 'larissa-pilot-history-010';
    private const EVENT = 'Larissa verification run';
    public const COOLDOWN = 5;
    public const LIMIT = 25;
    public bool $incomplete = false;
    public bool $offline = false;
    public bool $more = false;
    public ?int $cursor = null;

    public function __construct(private LarissaExternalModule $module) {}

    private static function validRun($run, ?array $verifiedDefinitions = null): bool
    {
        if (!is_array($run) || !Evidence::validId($run['id'] ?? null)
            || !is_int($run['started'] ?? null) || $run['started'] < 0
            || !Facts::version($run['module'] ?? null) || !Facts::version($run['library'] ?? null)
            || (!Facts::version($run['redcap'] ?? null) && ($run['redcap'] ?? '') !== 'Unavailable')
            || !Facts::version($run['php'] ?? null) || !Facts::validSite($run['site'] ?? null)
            || (!Facts::version($run['target'] ?? null) && !(($run['schema']??null)===3 && ($run['target']??null)===Facts::NO_TARGET))
            || !is_int($run['days'] ?? null) || $run['days'] < 0 || $run['days'] > 3650
            || !is_array($run['definitions'] ?? null) || !is_array($run['results'] ?? null)
            || array_keys($run['definitions']) !== array_keys($run['results'])
            || !$run['results'] || count($run['results']) > 100 || !is_array($run['changed'] ?? null)) { return false; }
        foreach ($run['changed'] as $id) {
            if (!is_string($id) || !isset($run['results'][$id])) { return false; }
        }
        foreach ($run['results'] as $r) {
            if (!is_array($r) || count($r) !== 4 || !in_array($r['status'] ?? null, Checks::STATUSES, true)
                || !is_string($r['actual'] ?? null)
                || !preg_match('~^[a-zA-Z0-9][a-zA-Z0-9 ./_():+-]{0,95}$~D', $r['actual'])
                || !is_int($r['at'] ?? null) || $r['at'] < 0 || !is_int($r['us'] ?? null) || $r['us'] < 0) { return false; }
        }
        // The ID lists must match above. Only identical dictionaries can reuse validation.
        if ($run['definitions'] === $verifiedDefinitions) { return true; }
        foreach ($run['definitions'] as $id=>$def) {
            if (!is_string($id) || !preg_match('/^[A-Z]{2,8}-[0-9]{2,4}$/D', $id)
                || !is_array($def) || array_keys($def) !== [0,1,2,3,4,5]) { return false; }
            foreach ($def as $item) {
                if (!is_string($item) || strlen($item) > 600 || preg_match('/[\x00-\x1f]/', $item)) { return false; }
            }
        }
        return true;
    }

    private function legacy(): array
    {
        $runs = [];
        try {
            $raw = $this->module->getSystemSetting(self::LEGACY_KEY);
            if ($raw === null || $raw === false || $raw === '') { return []; }
            if (!is_string($raw) || strlen($raw) > 40000) { throw new \UnexpectedValueException(); }
            require_once __DIR__.'/Legacy.php';
            $rows = json_decode($raw, true, 12, JSON_THROW_ON_ERROR);
            if (!is_array($rows) || count($rows) > 8 || array_values($rows) !== $rows) { throw new \UnexpectedValueException(); }
            foreach ($rows as $row) {
                if (!is_array($row) || count($row) !== 7 || !is_array($row['results'] ?? null)) {
                    $this->incomplete = true; continue;
                }
                $row['schema'] = 1;
                $row['site'] = Facts::UNLABELLED;
                $row['definitions'] = array_intersect_key(Legacy::DEFINITIONS, $row['results']);
                $row['target'] = '17.3.34';
                $row['days'] = 0;
                $row['changed'] = [];
                $row['actor'] = '';
                $row['log_id'] = 0;
                if (($row['module'] ?? null) !== '0.1.0' || ($row['library'] ?? null) !== '1.0.0'
                    || !self::validRun($row)) { $this->incomplete = true; continue; }
                $runs[] = $row;
            }
        } catch (\Throwable $e) { $this->incomplete = true; }
        return $runs;
    }

    private function decode(array $row, ?array $verifiedDefinitions = null): ?array
    {
        try {
            $json = $row['lr_evidence'] ?? null;
            if (!is_string($json) || strlen($json) > 60000) { throw new \UnexpectedValueException(); }
            $run = json_decode($json, true, 14, JSON_THROW_ON_ERROR);
            if (($run['schema'] ?? 0) === 2) { $run['site'] = Facts::UNLABELLED; }
            // Reuse the previous snapshot's dictionary only on a strict match, including its expectation.
            if ($verifiedDefinitions !== null && ($run['definitions'] ?? null) === $verifiedDefinitions) {
                $run['definitions'] = $verifiedDefinitions;
            }
            if (!in_array($run['schema'] ?? 0,[2,3],true) || !self::validRun($run, $verifiedDefinitions)
                || $run['id'] !== ($row['lr_run'] ?? '') || (int)($row['log_id'] ?? 0) < 1) {
                throw new \UnexpectedValueException();
            }
            $run['log_id'] = (int)$row['log_id'];
            // Framework identity is displayed only to super users. Reports omit names and IPs.
            $run['actor'] = is_string($row['username'] ?? null) ? substr($row['username'], 0, 160) : '';
            return $run;
        } catch (\Throwable $e) {
            $this->incomplete = true;
            return null;
        }
    }

    /** Fixed EM pseudo-queries, always scoped to the current module. */
    public function load(?int $before = null): array
    {
        $runs = [];
        $this->more = false;
        $this->cursor = null;
        try {
            $result = $before === null
                ? $this->module->queryLogs('SELECT log_id, username, lr_run, lr_evidence WHERE message = ? ORDER BY log_id DESC LIMIT 26', [self::EVENT])
                : $this->module->queryLogs('SELECT log_id, username, lr_run, lr_evidence WHERE message = ? AND log_id < ? ORDER BY log_id DESC LIMIT 26', [self::EVENT, $before]);
            $n = 0;
            $verifiedDefinitions = null;
            while ($row = $result->fetch_assoc()) {
                if (++$n > self::LIMIT) { $this->more = true; break; }
                $this->cursor = (int)$row['log_id'];
                $run = $this->decode($row, $verifiedDefinitions);
                if ($run !== null) {
                    $verifiedDefinitions = $run['definitions'];
                    $runs[] = $run;
                }
            }
        } catch (\Throwable $e) {
            $this->offline = true;
            $this->incomplete = true;
        }
        if ($before === null) {
            $runs = array_merge($runs, $this->legacy());
            usort($runs, static fn($a,$b) => ($b['started'] <=> $a['started']) ?: ($b['log_id'] <=> $a['log_id']));
        }
        // Keep intact runs available for export, but never choose between duplicate IDs.
        $counts = array_count_values(array_column($runs, 'id'));
        if (count($counts) !== count($runs)) {
            $this->incomplete = true;
            $runs = array_values(array_filter($runs, static fn($run) => $counts[$run['id']] === 1));
        }
        return $runs;
    }

    public function find(array $runs, string $id): ?array
    {
        if (!Evidence::validId($id)) { return null; }
        foreach ($runs as $run) { if ($run['id'] === $id) { return $run; } }
        try {
            $q = $this->module->queryLogs('SELECT log_id, username, lr_run, lr_evidence WHERE message = ? AND lr_run = ? ORDER BY log_id DESC LIMIT 2',
                [self::EVENT, $id]);
            $row = $q->fetch_assoc();
            if (!$row) { return null; }
            if (($row['lr_run'] ?? '') !== $id || $q->fetch_assoc()) {
                $this->incomplete = true;
                return null;
            }
            return $this->decode($row);
        } catch (\Throwable $e) { $this->offline = true; return null; }
    }

    public function save(array $run, array $previous): void
    {
        if ($this->offline) { throw new \RuntimeException('Log unavailable.'); }
        foreach ($run['results'] as $id=>$r) {
            foreach ($previous as $prev) {
                if ($run['site']!==$prev['site']) continue;
                $old = $prev['results'][$id] ?? null;
                if (!$old) { continue; }
                if ($old['status'] !== $r['status'] || $old['actual'] !== $r['actual']
                    || $run['definitions'][$id][4] !== $prev['definitions'][$id][4]) {
                    $run['changed'][] = $id;
                }
                break;
            }
        }
        if (!self::validRun($run)) { throw new \RuntimeException('Invalid result.'); }
        $summary = [];
        foreach ($run['results'] as $id=>$r) {
            $summary[] = $id . '=' . Evidence::displayStatus($r['status'], Evidence::reviewAssessment($run, $id));
        }
        $payload = json_encode($run, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (strlen($payload) > 60000) { throw new \RuntimeException('Evidence is too large.'); }
        $log = $this->module->log(self::EVENT, [
            'lr_run'=>$run['id'], 'lr_module'=>$run['module'], 'lr_library'=>$run['library'],
            'lr_redcap'=>$run['redcap'], 'lr_php'=>$run['php'], 'lr_target'=>$run['target'],
            'lr_checks'=>implode(', ', $summary), 'lr_changed'=>implode(', ', $run['changed']) ?: 'None recorded',
            'lr_evidence'=>$payload
        ]);
        if (!is_numeric($log) || (int)$log < 1) { throw new \RuntimeException('Missing log receipt.'); }
        $saved = $this->find([], $run['id']);
        if (!$saved || $saved['log_id'] !== (int)$log) { throw new \RuntimeException('Evidence not confirmed.'); }
        unset($saved['log_id'], $saved['actor']);
        if ($saved !== $run) { throw new \RuntimeException('Evidence did not round trip.'); }
    }
}
