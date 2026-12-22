<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;
require_once __DIR__.'/Runs.php';

interface Repository
{
    public function transaction(callable $action): array;
}

function record(array $state,array $env,string $profile,bool $mock,string $reference,int $limit=50): array
{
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

    private function load(): array
    {
        $result=$this->module->queryLogs(
            'SELECT log_id, username, lr_run, lr_evidence WHERE message = ? ORDER BY log_id DESC LIMIT 25',
            [self::EVENT]
        );
        $runs=[];
        while ($row=$result->fetch_assoc()) {
            $item=json_decode($row['lr_evidence'],true,512,JSON_THROW_ON_ERROR);
            $id=$row['lr_run'];
            if (!preg_match('/^[a-f0-9]{24}$/D',$id) || ($item['run_id']??null)!==$id ||
                $item['environment']!=='REDCap' || digest($item)!==$item['sha256']) {
                throw new \RuntimeException('Invalid profile snapshot');
            }
            $runs[$id]=$item;
        }
        return ['runs'=>$runs,'last'=>$runs ? strtotime(reset($runs)['executed']) : 0];
    }

    public function transaction(callable $action): array
    {
        $state=$this->load();
        $next=$action($state);
        if ($next===$state) return $state;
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
