<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;
if (!in_array(PHP_SAPI,['cli','cli-server'],true)) exit;

class SessionRepository implements Repository
{
    public function transaction(callable $action,string $lookup=''): array
    {
        return $_SESSION['larissa02']=$action($_SESSION['larissa02']??[]);
    }
}

class FileRepository implements Repository
{
    public function __construct(private string $directory) {}

    public function transaction(callable $action,string $lookup=''): array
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
                if (!validProfileRun($run,(string)$id,true)) {
                    unset($state['runs'][$id]);
                    $state['damaged']=true;
                }
            }
            if (!empty($state['damaged']) && !$state['runs']) throw new \RuntimeException();
            $next=$action($state);
            if ($next!==$state) {
                if (!empty($state['damaged'])) throw new \RuntimeException();
                $bytes=json_encode($next,JSON_THROW_ON_ERROR);
                if (file_put_contents($file.'.tmp',$bytes)!==strlen($bytes) || !rename($file.'.tmp',$file)) throw new \RuntimeException();
            }
            return $next;
        } finally { fclose($lock); }
    }
}

