<?php
declare(strict_types=1);
use RigbysCloud\LarissaExternalModule\{LarissaExternalModule,Review,SystemVerification,History};
use RigbysCloud\LarissaExternalModule\Profiles as P;
if (PHP_SAPI!=='cli' || !in_array($argv[2]??'', ['capture','verify'],true)) exit(2);
require __DIR__.'/host.php';
require $root.'/lib/SystemVerification.php';
$host=new LarissaExternalModule();
$host->folder='larissa_v'.$host::VERSION;
$host->settings=['larissa-environment'=>'DEV','larissa-site-code'=>'TestSite'];
$system=new SystemVerification($host,Review::context($host));
if ($argv[2]==='capture') {
    check(in_array($host::VERSION,['0.7.0','0.7.1'],true),'capture with v0.7.0 or v0.7.1');
    foreach (['ok','throw'] as $i=>$db) {
        $host->db=$db;
        $history=new History($host);
        $result=$system->execute($history,$history->load(),$system->overview(false)['stamp']);
        check($result['ok'],'save');
        if ($i===0) {
            foreach ($host->logs as &$event) {
                $run=json_decode($event['lr_evidence'],true,16,JSON_THROW_ON_ERROR);
                if ($event['message']==='Larissa verification run') $run['started']-=30;
                elseif ($event['message']==='Larissa profile verification') {
                    $time=strtotime($run['executed'])-30;
                    $run['executed']=gmdate('c',$time);
                    $run['started_utc']=gmdate('Y-m-d\TH:i:s\Z',$time);
                    $run['sha256']=P\digest($run);
                } else continue;
                $event['lr_evidence']=json_encode($run,JSON_THROW_ON_ERROR);
            }
            unset($event);
        }
    }
    echo json_encode([$host::VERSION,$host->logs],JSON_THROW_ON_ERROR);
    exit;
}
[$source,$host->logs]=json_decode(stream_get_contents(STDIN),true,24,JSON_THROW_ON_ERROR);
$state=$system->overview(false);
check($state['ready'] && $state['candidate']===$state['current']['profile_id'],'compatible earlier profile');
check(count($state['history'])===2,'history');
check($state['current']['module']===$source&&$state['current']['library']===$source,'old metadata');
check($state['comparison']['available'] && $state['comparison']['counts']['unavailable']===1,'lost evidence');
check($state['comparison']['items'][0]['name']==='Database connectivity','DB');
check($state['comparison']['items'][0]['before']==='Pass · Returned 1','before');
check($state['comparison']['items'][0]['after']==='Error · Observation failed','after');
check(!$host->queries && !$host->writes,'passive');
echo 'v'.$source.' → '.$host::VERSION.' source, verified '.$n.' automatic comparison assertions.'.PHP_EOL;
