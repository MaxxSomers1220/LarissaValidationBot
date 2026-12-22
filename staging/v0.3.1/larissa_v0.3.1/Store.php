<?php
namespace RigbysCloud\Larissa;
require_once __DIR__.'/Runs.php';

interface Repository
{
    public function transaction(callable $action): array;
}

class SessionRepository implements Repository
{
    public function transaction(callable $action): array
    {
        return $_SESSION['larissa02']=$action($_SESSION['larissa02']??[]);
    }
}

class FileRepository implements Repository
{
    public function __construct(private string $directory) {}

    public function transaction(callable $action): array
    {
        $dir=realpath($this->directory);
        $root=realpath($_SERVER['DOCUMENT_ROOT']??'');
        if (!$dir || !is_dir($dir) || (fileperms($dir)&0077) ||
            ($root && str_starts_with($dir.'/',$root.'/'))) throw new \RuntimeException();
        $lock=fopen($dir.'/lock','c');
        if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) throw new \RuntimeException();
        try {
            $file=$dir.'/runs.json';
            $state=file_exists($file)?json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR):[];
            if (file_exists($file) && (!is_array($state['runs']??null) || !$state['runs'])) {
                throw new \RuntimeException();
            }
            foreach ($state['runs']??[] as $id=>$run) {
                if (!preg_match('/^[a-f0-9]{24}$/D',(string)$id) || $id!==$run['run_id'] || digest($run)!==$run['sha256']) throw new \RuntimeException();
            }
            $next=$action($state);
            if ($next!==$state) {
                $bytes=json_encode($next,JSON_THROW_ON_ERROR);
                if (file_put_contents($file.'.tmp',$bytes)!==strlen($bytes) || !rename($file.'.tmp',$file)) throw new \RuntimeException();
            }
            return $next;
        } finally { fclose($lock); }
    }
}

function record(array $state,array $env,string $profile,bool $mock,string $reference,int $limit=50): array
{
    $runs=$state['runs']??[];
    if ($reference!=='' && !isset($runs[$reference])) throw new \InvalidArgumentException();
    if (time()-($state['last']??0)<10) throw new \OverflowException();
    $run=snapshot($env,$profile,$mock,$runs[$reference]??null);
    return ['last'=>time(),'runs'=>array_slice([$run['run_id']=>$run]+$runs,0,$limit,true)];
}
