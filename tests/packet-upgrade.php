<?php
// Offline only. Use two PHP processes and trusted extracted releases, never institutional logs.
// php tests/packet-upgrade.php capture dist/larissa_v0.4.0 | php tests/packet-upgrade.php verify .
// php tests/packet-upgrade.php capture dist/larissa_v0.4.1 | php tests/packet-upgrade.php verify .
declare(strict_types=1);
namespace ExternalModules {
    if (PHP_SAPI !== 'cli') exit;

    abstract class AbstractExternalModule
    {
        public array $logs = [];

        public function log(string $event, array $fields): int
        {
            $id = count($this->logs) + 1;
            $this->logs[] = ['log_id'=>$id, 'message'=>$event, 'username'=>'synthetic.operator'] + $fields;
            return $id;
        }

        public function queryLogs(string $sql, array $params): object
        {
            if (!str_contains($sql, 'WHERE message = ? AND lr_site = ?')
                || !str_ends_with($sql, isset($params[2]) ? 'AND lr_run = ? ORDER BY log_id DESC LIMIT 2'
                    : 'ORDER BY log_id DESC LIMIT 50')) {
                throw new \LogicException('Expected a site-scoped, bounded archive lookup');
            }
            $rows = array_filter(array_reverse($this->logs), static fn($row) =>
                $row['message']===$params[0] && $row['lr_site']===$params[1]
                && (!isset($params[2]) || $row['lr_run']===$params[2]));
            return new class(array_slice($rows, 0, isset($params[2]) ? 2 : 50)) {
                public function __construct(private array $rows) {}
                public function fetch_assoc(): ?array { return array_shift($this->rows); }
            };
        }
    }
}

namespace RigbysCloud\LarissaExternalModule\Validation {
    use RigbysCloud\LarissaExternalModule\LarissaExternalModule;

    function expect(bool $ok, string $message): void
    {
        if (!$ok) throw new \RuntimeException($message);
    }

    // Compare historical content even if an installed renderer changes the stylesheet.
    function exports(array $packet): array
    {
        $outputs = [];
        foreach (['ALL', ...Packet::CODES] as $view) {
            foreach (['json','csv','html'] as $format) {
                $text = Export::render($packet, $view, $format);
                if ($format==='html') {
                    $text = strip_tags(preg_replace('~<style>.*?</style>~s', '', $text));
                }
                expect($text!=='' && !str_contains($text, 'synthetic.operator'), 'Bad historical export');
                $outputs[$view.'.'.$format] = $text;
            }
        }
        return $outputs;
    }

    // A missing field in an older shape should never produce a notice in an export.
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) return false;
        throw new \ErrorException($message, 0, $severity, $file, $line);
    });
    expect($argc===3 && in_array($argv[1], ['capture','verify'], true),
        'Use capture or verify and a trusted module directory.');
    $root = realpath($argv[2]);
    expect($root!==false && is_dir($root), 'Missing module directory');
    foreach (['LarissaExternalModule','lib/History','validation/Portal'] as $file) {
        require_once $root.'/'.$file.'.php';
    }
    $host = new LarissaExternalModule();
    $site = 'DEV / ArchiveLab';
    $libraries = new Archive($host, $site, Archive::LIBRARY);
    $packets = new Archive($host, $site, Archive::PACKET);

    if ($argv[1]==='capture') {
        expect(in_array(LarissaExternalModule::VERSION, ['0.4.0','0.4.1','0.5.0','0.6.0','0.6.1','0.7.0','0.7.1'], true), 'Capture using a v0.4.0, v0.4.1, v0.5.0, v0.6.0, v0.6.1, v0.7.0 or v0.7.1 package');
        $plan = Library::plan(Library::initial($site), ['scope'=>'Synthetic qualification', 'change_reference'=>'CHG-01']);
        $libraries->append($plan, '');
        $library = $plan;
        foreach (['OQ-01'=>'Manual verification', 'IQ-02'=>'Documentary evidence review'] as $id=>$method) {
            $library = Library::save($library, [
                'id'=>$id, 'title'=>'Recovery procedure', 'category'=>substr($id, 0, 2),
                'criteria'=>'Recovery criterion met', 'expected'=>'Within target', 'method'=>$method,
                'procedures'=>'PROC-'.$id, 'procedure'=>'Compare recovery time to planned target.',
                'manual_actual'=>'Within target', 'manual_date'=>'2025-06-01', 'manual_status'=>'Pass',
                'references'=>'EVID-'.$id, 'review'=>'Reviewed', 'confirm_manual'=>'1'
            ], '', []);
            $libraries->append($library, $library['parent']);
        }
        $packet = Packet::build($library);
        expect($packet['renderer_version']===LarissaExternalModule::VERSION && $packet['summary']['verified']===2
            && !$packet['summary']['incomplete'], 'Invalid historical fixture');
        $packets->append($packet, '');
        echo json_encode(['logs'=>$host->logs, 'exports'=>exports($packet)], JSON_THROW_ON_ERROR);
        exit;
    }

    $fixture = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
    $original = $host->logs = $fixture['logs'];
    $library = $libraries->load($libraries->recent()[0]['id']);
    $packet = $packets->load($packets->recent()[0]['id']);
    $version = $packet['renderer_version'];
    expect(version_compare(LarissaExternalModule::VERSION, $version, '>'), 'Verify using a newer release');
    $bound = version_compare($version,'0.4.1','>=');
    expect(isset($library['cycle'])===$bound && array_key_exists('review', $packet)===version_compare($version,'0.5.0','>='),
        'Replay retroactively added context or review findings');
    expect($packet['library']===$library && $packet['summary']['verified']===2 && !$packet['summary']['incomplete'],
        'Saved assessment changed for v'.$version);
    foreach (exports($packet) as $key=>$output) {
        expect($output===$fixture['exports'][$key], 'Archived export changed in '.$key);
    }
    expect($host->logs===$original, 'Replay modified historical logs');

    // A routine owner edit leaves the evidence cycle alone. A change reference starts a new cycle.
    $edited = Library::save($library, $library['requirements']['OQ-01'] + [
        'owner'=>'Operations', 'confirm_manual'=>'1', 'evidence_action'=>'keep'
    ], 'OQ-01', []);
    $libraries->append($edited, $library['id']);
    $changed = Library::plan($edited, ['change_reference'=>'CHG-02', 'scope'=>'Second qualification']);
    $libraries->append($changed, $edited['id']);
    foreach ([$library, $libraries->load($edited['id']), $libraries->load($changed['id'])] as $source) {
        // Even an identical selection and revision gets fresh document IDs on a new assessment.
        $revision = $source['id']===$library['id'] ? 1 : 2;
        $assessment = Packet::build($source, [], null, '', 'All', null, $revision);
        expect($assessment['id']!==$packet['id'] && !array_intersect($assessment['documents'], $packet['documents']),
            'Reassessment reused a historic document ID');
        if (version_compare(LarissaExternalModule::VERSION, '0.5.0', '>=')) {
            expect(isset($assessment['review']) && is_array($assessment['review']), 'Missing new review model');
        }
        if ($bound && $source['id']!==$changed['id']) {
            expect($assessment['summary']['verified']===2 && !$assessment['summary']['incomplete']
                && !$assessment['findings']['requirements'], 'Lost valid same-cycle evidence after upgrade');
            foreach (['OQ-01','IQ-02'] as $id) {
                $row = $assessment['rows'][$id];
                expect($row['verified'] && $row['status']==='Pass' && $row['local']['state']==='Current'
                    && $row['local']['original_cycle']===$library['cycle']['id']
                    && $row['local']['source_revision']===$packet['rows'][$id]['local']['source_revision'],
                    'Incorrect original execution context for '.$id);
            }
            continue;
        }
        // Unbound v0.4.0 passes and v0.4.1 passes in a new change require reassessment.
        foreach (['OQ-01','IQ-02'] as $id) {
            $row = $assessment['rows'][$id];
            expect($row['status']==='Not Verified' && $row['manual_status']==='Pass' && $row['gaps'] && !$row['verified'],
                'Old outcome must remain visible without current credit for '.$id);
            expect($row['local']['state']==='Historical' && $row['references']===['EVID-'.$id]
                && in_array($id, $assessment['findings']['requirements'], true), 'Lost prior evidence or finding for '.$id);
        }
        expect($assessment['summary']['incomplete'] && $assessment['summary']['unresolved']===2,
            'Missing reassessment omitted from coverage');
        foreach (['CHG','VSR'] as $view) {
            $html = Export::render($assessment, $view, 'html');
            expect(str_contains($html, 'OQ-01') && str_contains($html, 'IQ-02'),
                'Current '.$view.' missing reassessment findings');
        }
    }
    $packets->append($assessment, $packet['id']);
    // A documented decision can cover one record without changing its original context.
    $reused = Library::save($changed, $changed['requirements']['OQ-01'] + [
        'confirm_manual'=>'1', 'evidence_action'=>'reuse', 'reviewer'=>'QA',
        'reviewed_on'=>'2025-06-02', 'decision_ref'=>'REVIEW-09',
        'reason'=>'Recovery procedure and target unchanged under CHG-02.'
    ], 'OQ-01', []);
    $libraries->append($reused, $changed['id']);
    $reassessed = Packet::build($libraries->load($reused['id']));
    $local = $reassessed['rows']['OQ-01']['local'];
    expect($reassessed['summary']['verified']===1 && $reassessed['summary']['incomplete']
        && $reassessed['rows']['OQ-01']['owner']==='Operations'
        && $local['state']==='Reused' && $local['decision_ref']==='REVIEW-09'
        && $local['original_cycle']===($bound ? $library['cycle']['id'] : '')
        && $local['original_change']===($bound ? 'CHG-01' : '') && $local['original_release']===''
        && $reassessed['rows']['IQ-02']['status']==='Not Verified', 'Legacy decision attributed incorrectly');
    expect($packets->load($assessment['id'])===$assessment && $packets->load($packet['id'])===$packet
        && $libraries->load($library['id'])===$library, 'Old and new records cannot coexist');
    expect(count($host->logs)===count($original)+4 && array_slice($host->logs, 0, count($original))===$original,
        'Upgrade overwrote legacy records');
    echo 'v'.$version.' packet exports, evidence context and reassessment verified on '.LarissaExternalModule::VERSION."\n";
}
