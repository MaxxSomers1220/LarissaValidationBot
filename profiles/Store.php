<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;
require_once __DIR__.'/Runs.php';

interface Repository
{
    public function transaction(callable $action,string $lookup=''): array;
}

function validProfileId($id): bool
{
    return is_string($id) && preg_match('/^[a-f0-9]{24}$/D',$id)===1;
}

// Check evidence shape independently of the current library so earlier revisions remain exportable.
function validProfileRun($run,string $id,bool $mock): bool
{
    if (!validProfileId($id) || !is_array($run) || ($run['run_id']??null)!==$id ||
        ($run['environment']??null)!==($mock?'Mock':'REDCap') ||
        !is_array($run['results']??null) || !$run['results'] || !isset($run['results'][0])) return false;
    foreach (['redcap','executed','library','notice','profile','scenario','baseline','outside_scope','sha256'] as $field) {
        if (!is_string($run[$field]??null)) return false;
    }
    if ((!$mock && $run['scenario']!=='Live') ||
        ($run['baseline']!=='None' && !validProfileId($run['baseline'])) ||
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
    if (time()-($state['last']??0)<10) throw new \OverflowException();
    if ($profile==='self') {
        $reference='';
        $env['history']=$runs;
    }
    $run=snapshot($env,$profile,$mock,$runs[$reference]??null);
    return ['last'=>time(),'runs'=>array_slice([$run['run_id']=>$run]+$runs,0,$limit,true)];
}

final class LogRepository implements Repository
{
    private const EVENT='Larissa profile verification';
    public function __construct(private \RigbysCloud\LarissaExternalModule\LarissaExternalModule $module) {}

    private function read(array &$runs,array &$invalid,string $lookup=''): void
    {
        $result=$lookup===''
            ? $this->module->queryLogs(
                'SELECT log_id, username, lr_run, lr_evidence WHERE message = ? ORDER BY log_id DESC LIMIT 25',
                [self::EVENT])
            : $this->module->queryLogs(
                'SELECT log_id, username, lr_run, lr_evidence WHERE message = ? AND lr_run = ? ORDER BY log_id DESC LIMIT 2',
                [self::EVENT,$lookup]);
        while ($row=$result->fetch_assoc()) {
            $id=$row['lr_run']??null;
            $raw=$row['lr_evidence']??null;
            if (!validProfileId($id) || ($lookup!=='' && $lookup!==$id)) {
                $invalid['unknown']=true;
                continue;
            }
            $item=is_string($raw) && strlen($raw)<=60000 ? json_decode($raw,true,16) : null;
            try {
                $valid=validProfileRun($item,$id,false);
            } catch (\JsonException $badJson) {
                $valid=false;
            }
            if (!$valid || isset($invalid[$id]) || isset($runs[$id])) {
                unset($runs[$id]);
                $invalid[$id]=true;
                continue;
            }
            $runs[$id]=$item;
        }
    }

    private function load(string $lookup=''): array
    {
        if ($lookup!=='' && !validProfileId($lookup)) throw new \InvalidArgumentException();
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
        $run=reset($next['runs']);
        $payload=json_encode($run,JSON_THROW_ON_ERROR);
        if (strlen($payload)>60000) throw new \RuntimeException('Profile too large');
        $receipt=$this->module->log(self::EVENT,['lr_run'=>$run['run_id'],'lr_evidence'=>$payload]);
        if (!is_numeric($receipt) || (int)$receipt<1 ||
            ($this->load()['runs'][$run['run_id']]['sha256']??null)!==$run['sha256']) {
            throw new \RuntimeException('Unconfirmed profile');
        }
        return $next;
    }
}
