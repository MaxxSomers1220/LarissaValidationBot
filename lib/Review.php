<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

/** Environment and policy decisions are separate from the original observed evidence. */
final class Review
{
    public const FIELDS = [
        'redcap'=>'REDCap', 'php'=>'PHP', 'module'=>'Larissa', 'library'=>'Check library',
        'target'=>'Expected release', 'days'=>'Review interval (days)'
    ];

    public static function version($v): bool
    {
        return is_string($v) && preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,4}$/D', $v) === 1;
    }

    public static function context(LarissaExternalModule $m): array
    {
        $target = $m->getSystemSetting('larissa-target-release');
        $days = $m->getSystemSetting('larissa-review-days');
        if (is_string($target)) { $target = trim($target); }
        if ($target === null || $target === '' || $target === false) { $target = LarissaExternalModule::TARGET; }
        if ($days === null || $days === '' || $days === false) { $days = '0'; }
        if (!self::version($target) || !in_array($days, ['0','7','30','90',0,7,30,90], true)) {
            throw new \UnexpectedValueException('Invalid Larissa configuration.');
        }
        return ['redcap'=>Checks::release(), 'php'=>Checks::phpRelease(), 'module'=>LarissaExternalModule::VERSION,
            'library'=>Checks::LIBRARY, 'target'=>$target, 'days'=>(int)$days];
    }

    public static function signature(array $current): string
    {
        return implode('|', array_map(static fn($k) => $current[$k], array_keys(self::FIELDS)));
    }

    public static function differences(array $run, array $current, int $now): array
    {
        $issues = [];
        foreach (self::FIELDS as $field=>$label) {
            if ($run[$field] !== $current[$field]) {
                $issues[] = $label . ' ' . $run[$field] . ' → ' . $current[$field];
            }
        }
        if ($current['redcap'] === 'Unavailable') { $issues[] = 'Current REDCap version unavailable'; }
        if ($run['started'] > $now + 60) { $issues[] = 'Run timestamp ahead of server clock'; }
        if ($current['days'] && $now - $run['started'] >= $current['days'] * 86400) {
            $issues[] = 'Review interval elapsed';
        }
        return $issues;
    }

    public static function full(array $run): bool
    {
        return count($run['results']) === count(Checks::DEFINITIONS)
            && !array_diff_key(Checks::DEFINITIONS, $run['results']);
    }

    /** Keep the latest observation for each ID, stopping at the first context change. */
    public static function assess(array $runs, array $current, int $now, bool $uncertain = false): array
    {
        $latest = [];
        $reasons = [];
        $full = null;
        foreach ($runs as $run) {
            $reasons = self::differences($run, $current, $now);
            if ($reasons) { break; }
            foreach ($run['results'] as $id=>$result) {
                if (isset(Checks::DEFINITIONS[$id]) && !isset($latest[$id])) {
                    $latest[$id] = $result + ['run'=>$run['id']];
                }
            }
            if (self::full($run)) { $full = $run; break; }
        }
        $tasks = [];
        $add = static function (string $text, ?string $id = null) use (&$tasks): void {
            $tasks[] = ['text'=>$text, 'check'=>$id];
        };
        if ($uncertain) {
            $add('Some saved evidence could not be read. Review the module log before relying on the history.');
        }
        if ($current['redcap'] === 'Unavailable') {
            $add('Confirm the running REDCap release. The version is unavailable.');
        } elseif ($current['target'] !== $current['redcap']) {
            $add('Confirm the installed release and the expected version in Larissa settings before relying on the results.');
        }
        if (!$full) {
            $add($runs ? 'Run all nine checks together for the current environment.' : 'Run the full set of checks to establish the first baseline.', 'all');
        }
        $tips = [
            'ENV-01'=>'Confirm the intended build with the change record.',
            'ENV-02'=>'Check PHP requirements for this installation.',
            'ENV-03'=>'Confirm the server time zone and UTC offset.',
            'EM-01'=>'Check the selected Larissa version and the directory on each node.',
            'DB-01'=>'Review the test database connection and service health.',
            'WEB-01'=>'Verify browser TLS and the trusted proxy configuration.',
            'WEB-02'=>'Check the Secure flag on the delivered session cookie.',
            'WEB-03'=>'Check the HttpOnly flag on the delivered session cookie.',
            'WEB-04'=>'Review the error display policy for this environment.'
        ];
        foreach (['Fail','Error','Warning','Not Verified'] as $status) {
            foreach ($latest as $id=>$result) {
                if ($result['status'] === $status) {
                    $add(Checks::DEFINITIONS[$id][1] . ' · ' . $status . '. ' . ($tips[$id] ?? 'Review the observation.'), $id);
                }
            }
        }
        $title = !$runs ? 'First run' : (!$full ? 'Revalidation required' : ($tasks ? 'Review required' : 'Full check set current'));
        if ($uncertain) { $title = $full ? 'History needs review' : 'Revalidation required'; }
        return ['title'=>$title, 'tasks'=>$tasks, 'latest'=>$latest, 'full'=>$full,
            'reasons'=>$reasons, 'uncertain'=>$uncertain];
    }
}
