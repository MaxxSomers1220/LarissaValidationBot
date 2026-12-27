<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;
use RigbysCloud\LarissaExternalModule\Evidence;
require_once __DIR__.'/Runs.php';

const COOLDOWN=10;

interface Repository
{
    public function transaction(callable $action,string $lookup=''): array;
}

// Check evidence shape independently of the current library so earlier revisions remain exportable.
function validProfileRun($run,string $id,bool $mock): bool
{
    if (!Evidence::validId($id) || !is_array($run) || ($run['run_id']??null)!==$id ||
        ($run['environment']??null)!==($mock?'Mock':'REDCap') ||
        !is_array($run['results']??null) || !$run['results'] || !isset($run['results'][0])) return false;
    foreach (['redcap','executed','library','notice','profile','scenario','baseline','outside_scope','sha256'] as $field) {
        if (!is_string($run[$field]??null)) return false;
    }
    if ((!$mock && $run['scenario']!=='Live') ||
        ($run['baseline']!=='None' && !Evidence::validId($run['baseline'])) ||
        !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/D',$run['executed']) ||
        gmdate('c',(int)strtotime($run['executed']))!==$run['executed']) return false;
    foreach ($run as $key=>$value) if ($key!=='results' && !is_scalar($value)) return false;
    $seen=[];
    foreach ($run['results'] as $index=>$row) {
        if ($index!==count($seen) || !is_array($row)) return false;
        foreach (['id','name','category','description','objective','method','expected','actual','status',
                  'timestamp','evidence','limitations','previous','comparison'] as $key) {
            if (!is_string($row[$key]??null)) return false;
        }
        foreach ($row as $value) if (!is_scalar($value)) return false;
        if ($row['id']==='' || isset($seen[$row['id']]) ||
            !is_numeric($row['duration_ms']??null) || $row['duration_ms']<0 ||
            !in_array($row['status'],['Pass','Warning','Fail','Not Applicable','Not Verified','Error'],true)) return false;
        $seen[$row['id']]=true;
    }
    return hash_equals(digest($run),$run['sha256']);
}

function record(array $state,array $env,string $profile,bool $mock,string $reference,int $limit=50): array
{
    if (!empty($state['damaged'])) throw new \RuntimeException('Profile history needs review.');
    $runs=$state['runs']??[];
    if ($reference!=='' && !isset($runs[$reference])) throw new \InvalidArgumentException();
    if (time()-($state['last']??0)<COOLDOWN) throw new \OverflowException();
    if ($profile==='self') {
        $reference='';
        $env['history']=array_filter($runs,static fn($run)=>($run['site']??null)===($env['site']??null));
    }
    $run=snapshot($env,$profile,$mock,$runs[$reference]??null);
    return ['last'=>time(),'runs'=>array_slice([$run['run_id']=>$run]+$runs,0,$limit,true)];
}

final class LogRepository implements Repository
{
    private const EVENT='Larissa profile verification';
    public function __construct(private \RigbysCloud\LarissaExternalModule\LarissaExternalModule $module) {}

    private function read(array &$runs,array &$invalid,string $lookup='',?int $receipt=null,?callable $project=null): void
    {
        $result=$lookup===''
            ? $this->module->queryLogs(
                'SELECT log_id, lr_run, lr_evidence WHERE message = ? ORDER BY log_id DESC LIMIT 25',
                [self::EVENT])
            : $this->module->queryLogs(
                'SELECT log_id, lr_run, lr_evidence WHERE message = ? AND lr_run = ? ORDER BY log_id DESC LIMIT 2',
                [self::EVENT,$lookup]);
        while ($row=$result->fetch_assoc()) {
            $id=$row['lr_run']??null;
            $raw=$row['lr_evidence']??null;
            if (!Evidence::validId($id) || ($lookup!=='' && $lookup!==$id)
                || ($receipt!==null && (int)($row['log_id']??0)!==$receipt)) {
                $invalid['unknown']=true;
                continue;
            }
            $item=is_string($raw) && strlen($raw)<=60000 ? json_decode($raw,true,16) : null;
            try {
                $valid=validProfileRun($item,$id,false);
            } catch (\JsonException $badJson) {
                $valid=false;
            }
            if (!$valid || isset($invalid[$id]) || array_key_exists($id,$runs)) {
                unset($runs[$id]);
                $invalid[$id]=true;
                continue;
            }
            $runs[$id]=$project ? $project($item) : $item;
        }
    }

    /** Reduce each verified snapshot before reading the next. No transaction or write path. */
    public function recent(callable $project): array
    {
        $runs=$invalid=[];
        $this->read($runs,$invalid,project:$project);
        if ($invalid) throw new \RuntimeException('Profile history needs review.');
        return $runs;
    }

    /** Read one retained ID without rescanning the recent window. A second match is ambiguous. */
    public function find(string $id,?int $receipt=null): ?array
    {
        if (!Evidence::validId($id)) throw new \InvalidArgumentException();
        $runs=$invalid=[];
        $this->read($runs,$invalid,$id,$receipt);
        if ($invalid) throw new \RuntimeException('Profile history needs review.');
        return $runs[$id]??null;
    }

    private function load(string $lookup=''): array
    {
        if ($lookup!=='' && !Evidence::validId($lookup)) throw new \InvalidArgumentException();
        $runs=$invalid=[];
        $this->read($runs,$invalid);
        // Only the latest window determines cooldown. The extra lookup is a read-only reference.
        $last=$runs ? strtotime(reset($runs)['executed']) : 0;
        if ($lookup!=='' && !isset($runs[$lookup]) && !isset($invalid[$lookup])) {
            $this->read($runs,$invalid,$lookup);
        }
        return ['runs'=>$runs,'last'=>$last,'damaged'=>(bool)$invalid];
    }

    public function transaction(callable $action,string $lookup=''): array
    {
        $state=$this->load($lookup);
        $next=$action($state);
        if ($next===$state) return $state;
        if ($state['damaged']) throw new \RuntimeException('Profile history needs review.');
        $this->append(reset($next['runs']));
        return $next;
    }

    /** Persist one prepared snapshot and confirm the exact EM receipt. */
    public function append(array $run): void
    {
        if (!validProfileRun($run,$run['run_id'],false)) throw new \RuntimeException('Invalid profile');
        $payload=json_encode($run,JSON_THROW_ON_ERROR);
        if (strlen($payload)>60000) throw new \RuntimeException('Profile too large');
        $receipt=$this->module->log(self::EVENT,['lr_run'=>$run['run_id'],'lr_evidence'=>$payload]);
        if (!is_numeric($receipt) || (int)$receipt<1 ||
            ($this->find($run['run_id'],(int)$receipt)['sha256']??null)!==$run['sha256']) {
            throw new \RuntimeException('Unconfirmed profile');
        }
    }
}
