<?php
// Isolated profile-log tests. The simulated host contains synthetic data only.
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule {
    if (PHP_SAPI!=='cli') exit;
    final class LarissaExternalModule
    {
        public array $rows=[];
        public int $lookups=0;
        public int $writes=0;
        public int $fetched=0;
        public bool $wrongReceipt=false;
        public function queryLogs(string $query,array $params): object
        {
            if ($params[0]!=='Larissa profile verification' || str_contains($query,'username')) throw new \LogicException();
            $rows=$this->rows;
            $limit=25;
            if (isset($params[1])) {
                if (!str_contains($query,'AND lr_run = ?') || !Evidence::validId($params[1])) throw new \LogicException();
                $this->lookups++;
                $rows=array_filter($rows,fn($row)=>$row['lr_run']===$params[1]);
                $limit=2;
            }
            if (!str_ends_with($query,'LIMIT '.$limit)) throw new \LogicException();
            $this->fetched+=min($limit,count($rows));
            return new class(array_slice($rows,0,$limit)) {
                public function __construct(private array $rows) {}
                public function fetch_assoc() {return array_shift($this->rows);}
            };
        }
        public function log(string $event,array $fields): int
        {
            if ($event!=='Larissa profile verification') throw new \LogicException();
            $receipt=++$this->writes;
            array_unshift($this->rows,['log_id'=>$receipt]+$fields);
            return $this->wrongReceipt?$receipt+1:$receipt;
        }
    }
}
namespace RigbysCloud\LarissaExternalModule\Profiles {
    require_once ($argv[1]??dirname(__DIR__)).'/profiles/Console.php';
    require_once __DIR__.'/../mock/fixtures.php';
    function expect(bool $ok,string $name): void
    {
        if (!$ok) throw new \RuntimeException($name);
    }
    function evidence(array $run): array
    {
        $run['sha256']=digest($run);
        return ['lr_run'=>$run['run_id'],'lr_evidence'=>json_encode($run,JSON_THROW_ON_ERROR)];
    }
    $host=new \RigbysCloud\LarissaExternalModule\LarissaExternalModule();
    $repo=new LogRepository($host);
    $env=fixture('Healthy');
    $page=function(array $params) use ($repo,$env): string {
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=$params;
        http_response_code(200);
        ob_start();
        dashboard($env,false,$repo,'test-only');
        return ob_get_clean();
    };
    $quick=snapshot($env,'quick',false,null);
    $quick['executed']=gmdate('c',time()-60);
    for ($i=0;$i<25;$i++) {
        $quick['run_id']=bin2hex(random_bytes(12));
        $host->rows[]=evidence($quick);
    }
    $saved=snapshot($env,'before',false,null);
    $id=$saved['run_id'];
    $host->rows[]=evidence($saved);
    $old=$saved;
    $old['run_id']=bin2hex(random_bytes(12));
    $old['library_fingerprint']='previous';
    $host->rows[]=evidence($old);
    $lookup=['action'=>'lookup','lookup'=>$id];
    $start=['action'=>'start','profile'=>'after','base'=>$id];
    expect(!str_contains($page([]),$id) && !$host->lookups,'bounded recent list');
    $page(['action'=>'lookup','lookup'=>'invalid']);
    expect(http_response_code()===400 && !$host->lookups,'reject malformed ID before lookup');
    $found=$page($lookup);
    expect(str_contains($found,'Run '.$id) && str_contains($found,'value="'.$id.'" selected') && $host->lookups===1,'retained ID');
    $legacy=$page(['action'=>'view','history'=>$old['run_id']]);
    expect(str_contains($legacy,'Run '.$old['run_id']) && str_contains($legacy,'Historical snapshot'),'incompatible retained evidence');
    $page(['base'=>$old['run_id']]+$start);
    $page(['base'=>$quick['run_id']]+$start);
    $page(['base'=>str_repeat('0',24)]+$start);
    expect(!$host->writes,'old, partial and missing references rejected');
    $host->fetched=0;
    expect(str_contains($page($start),'Baseline '.$id) && $host->writes===1,'older reference used');
    expect($host->fetched===27,'25 recent rows, one older reference and one write confirmation');
    expect(str_contains($page($start),'Wait ten') && $host->writes===1,'older reference cannot bypass cooldown');
    $missing=$page(['action'=>'json','history'=>str_repeat('0',24)]);
    expect(http_response_code()===404 && !str_contains($missing,'sha256'),'missing selection never exports latest');
    $valid=$host->rows;
    $host->fetched=0;
    expect($repo->find($id)['sha256']===$saved['sha256'] && $host->fetched===1,'direct ID lookup reads one intact snapshot');
    expect($repo->find(str_repeat('0',24))===null,'unavailable ID');
    foreach (['duplicate','corrupt'] as $issue) {
        $host->rows=$issue==='duplicate'?[evidence($saved),evidence($saved)]:[['lr_run'=>$id,'lr_evidence'=>'{}']];
        try {
            $repo->find($id);
            throw new \LogicException('Accepted '.$issue.' lookup');
        } catch (\RuntimeException) {}
    }
    $unconfirmed=new \RigbysCloud\LarissaExternalModule\LarissaExternalModule();
    $unconfirmed->wrongReceipt=true;
    try {
        (new LogRepository($unconfirmed))->transaction(fn($state)=>record($state,$env,'quick',false,''));
        throw new \LogicException('Accepted write to the wrong log ID');
    } catch (\RuntimeException) {
        expect($unconfirmed->writes===1 && $unconfirmed->fetched===1,'mismatched receipt rejected at readback');
    }
    foreach (['bad-json','checksum','shape','wrong-environment','duplicate'] as $issue) {
        $host->rows=$valid;
        $bad=json_decode($host->rows[1]['lr_evidence'],true);
        if ($issue==='shape') unset($bad['results'][0]['status']);
        if ($issue==='wrong-environment') $bad['environment']='Mock';
        $row=evidence($bad);
        if ($issue==='bad-json') $row['lr_evidence']='{';
        if ($issue==='checksum') $row['lr_evidence']=str_replace('REDCap','REDCAP',$row['lr_evidence']);
        if ($issue==='duplicate') $host->rows[2]=$row;
        $host->rows[1]=$row;
        $view=$page($lookup);
        expect(str_contains($view,'Profile runs are paused') && str_contains($view,'Run '.$id)
            && !str_contains($view,$bad['run_id']),'preserve intact history on '.$issue);
        $page($start);
        expect($host->writes===1,'pause writes on '.$issue);
    }
    // The successful download intentionally terminates the HTTP handler.
    $_POST=['action'=>'json','history'=>$old['run_id']];
    ob_start();
    register_shutdown_function(function() use ($old) {
        $export=json_decode(ob_get_clean(),true,16,JSON_THROW_ON_ERROR);
        expect($export['run_id']===$old['run_id'] && $export['sha256']===digest($export),'exact retained export');
        echo "Profile archive, cooldown, corruption and baseline checks passed\n";
    });
    dashboard($env,false,$repo,'test-only');
}
