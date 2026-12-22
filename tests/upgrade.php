<?php
// Run outside the web root. Pipe synthetic log rows between two isolated PHP processes.
// php tests/upgrade.php capture /path/to/larissa_v0.3.4 | php tests/upgrade.php verify dist/larissa_v0.3.5
declare(strict_types=1);
namespace ExternalModules {
    if (PHP_SAPI !== 'cli') exit;
    abstract class AbstractExternalModule
    {
        public array $logs = [];
        public array $settings = ['larissa-environment'=>'DEV', 'larissa-site-code'=>'Trial'];
        public function getSystemSetting(string $key) { return $this->settings[$key] ?? null; }
        public function log(string $event, array $fields): int
        {
            $id = count($this->logs) + 1;
            $this->logs[$event] = ['log_id'=>$id, 'username'=>'synthetic.operator'] + $fields;
            return $id;
        }
        public function queryLogs(string $sql, array $params): object
        {
            $row = $this->logs[$params[0]] ?? null;
            if (isset($params[1]) && ($row['lr_run'] ?? '') !== $params[1]) $row = null;
            return new class($row) {
                public function __construct(private ?array $row) {}
                public function fetch_assoc(): ?array
                {
                    $row = $this->row;
                    $this->row = null;
                    return $row;
                }
            };
        }
    }
}
namespace RigbysCloud\LarissaExternalModule {
    function expect(bool $condition, string $message): void
    {
        if (!$condition) throw new \RuntimeException($message);
    }
    expect($argc === 3 && in_array($argv[1], ['capture','verify'], true), 'Use capture or verify and a trusted extracted module directory.');
    $capture = $argv[1] === 'capture';
    $root = realpath($argv[2]);
    expect($root !== false && is_dir($root), 'Missing module directory');
    define('REDCAP_VERSION', $capture ? '17.3.33' : '17.3.35');
    foreach (['LarissaExternalModule','lib/Checks','lib/Review','lib/History','lib/Report','profiles/Store'] as $file) {
        require_once $root.'/'.$file.'.php';
    }
    $host = new LarissaExternalModule();
    $host->settings['larissa-target-release'] = $capture ? '17.3.34' : '17.3.35';
    $context = Review::context($host);
    $history = new History($host);
    $profiles = new Profiles\LogRepository($host);
    if ($capture) {
        expect(LarissaExternalModule::VERSION === '0.3.4', 'Use the original 0.3.4 package for capture');
        $history->save(Checks::execute($host, 'ENV-01', $context), []);
        $profiles->transaction(fn($state) => Profiles\record($state, Profiles\environment($host), 'ENV-01', false, ''));
        echo json_encode($host->logs, JSON_THROW_ON_ERROR);
        exit;
    }
    expect(version_compare(LarissaExternalModule::VERSION, '0.3.4', '>'), 'Verify using a newer package');
    $original = $host->logs = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
    $review = $history->load()[0] ?? null;
    $state = $profiles->transaction(fn($state) => $state);
    expect($review && !$history->incomplete && !$state['damaged'] && count($state['runs']) === 1, 'Historical logs unavailable');
    $profile = reset($state['runs']);
    $snapshot = json_decode($original['Larissa profile verification']['lr_evidence'], true, 16, JSON_THROW_ON_ERROR);
    expect($profile === $snapshot && Profiles\digest($profile) === $snapshot['sha256'], 'Profile evidence changed');
    $dashboard = json_decode(Report::generate($review, 'json', $context), true, 16, JSON_THROW_ON_ERROR);
    expect($dashboard['module_version'] === '0.3.4' && $dashboard['library_version'] === '1.2.0'
        && $dashboard['evidence_scope'] === 'Historical evidence' && $dashboard['expected_redcap'] === '17.3.34',
        'Dashboard attribution or original policy lost');
    $export = json_decode(Profiles\report($profile, 'json'), true, 16, JSON_THROW_ON_ERROR);
    expect($export['sha256'] === $snapshot['sha256'] && Profiles\digest($export) === $snapshot['sha256'], 'Profile export digest changed');
    foreach (['csv','html'] as $format) {
        foreach ([Report::generate($review, $format, $context), Profiles\report($profile, $format)] as $text) {
            foreach (['0.3.4','17.3.33','17.3.34','Warning','Trial'] as $needle) {
                expect(str_contains($text, $needle), "$format missing original value $needle");
            }
            expect(!str_contains($text, 'synthetic.operator'), 'Log operator in export');
        }
    }
    expect($original === $host->logs, 'Reading or exporting modified the log');
    echo "0.3.4 dashboard and profile exports preserved on ".LarissaExternalModule::VERSION."\n";
}
