<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Profiles;

if (PHP_SAPI!=='cli') exit;
require_once ($argv[1]??dirname(__DIR__)).'/profiles/Store.php';

function expectFramework(bool $ok,string $message): void
{
    if (!$ok) throw new \RuntimeException($message);
}

/** Simulate the framework's method forwarding. No REDCap installation is loaded. */
final class SyntheticFramework
{
    public const VERSION=VERSION;
    public array $calls=[];
    public string $marker='PRIVATE_FIXTURE';

    public function __construct(private \Closure $reply) {}

    public function __call(string $method,array $args): mixed
    {
        $this->calls[]=[$method,$args];
        return ($this->reply)(...$args);
    }
}

function frameworkResult(string $id,?object $host,string $expected): array
{
    $run=execute(['host'=>$host],$id,false);
    $row=$run['results'][0];
    expectFramework(count($run['results'])===1 && $row['scoped_id']==='profile/'.$id,$id.' isolated execution');
    expectFramework($row['status']===$expected && $row['display_status']===$expected,$id.' expected '.$expected.' got '.$row['status']);
    expectFramework(!str_contains(report($run,'json'),'PRIVATE_FIXTURE'),$id.' leaked host data');
    return $row;
}

$boxes=['test_paths___1'=>'1','test_paths___2'=>'0','test_paths___3'=>'1','other___2'=>'1'];
$firstOnly=array_replace($boxes,['test_paths___3'=>'0']);
$none=array_replace($firstOnly,['test_paths___1'=>'0']);
$values=['label'=>'A&B <X>','nested'=>['"ok"',3,true]];
$numbers=['positive'=>7,'zero'=>0,'negative'=>-12,'text'=>'007','missing'=>null];
$strings=['positive'=>'7','zero'=>'0','negative'=>'-12','text'=>'007','missing'=>null];
$valid=[
    'OQ-EM1'=>['getSelectedCheckboxes',[[$boxes,'test_paths'],[$firstOnly,'test_paths'],[$none,'test_paths']],
        static fn($row)=>match ($row) {$boxes=>[3,'1'],$firstOnly=>[1],$none=>[]}],
    'OQ-EM2'=>['requireInteger',[[7],['42'],['4.2'],['42x'],[0]],
        static fn($value)=>match ($value) {7=>7,'42'=>42,0=>0,default=>throw new \InvalidArgumentException('PRIVATE_FIXTURE')}],
    'OQ-EM3'=>['escape',[[$values]],
        static fn()=>['label'=>'A&amp;B &lt;X&gt;','nested'=>['&quot;ok&quot;',3,true]]],
    'OQ-EM4'=>['sanitizeFieldName',[['QA_path_12'],['Qa- step.2!'],['!.-']],
        static fn($input)=>preg_replace('/[^A-Za-z0-9_]/','',$input)],
    'OQ-EM5'=>['convertIntsToStrings',[[$numbers]],
        static fn($input)=>array_map(static fn($v)=>is_int($v)?(string)$v:$v,$input)],
];
foreach ($valid as $id=>[$method,$inputs,$reply]) {
    $host=new SyntheticFramework($reply);
    $definitions=library(['host'=>$host]);
    expectFramework($definitions[$id][0]==='host' && !$host->calls,$id.' catalogue should be passive');
    $run=snapshot(['host'=>$host,'scenario'=>'Synthetic'],$id,true,null);
    $row=$run['results'][0];
    expectFramework($row['status']==='Pass' && $row['verification_method']==='Automated verification',$id.' simulated contract');
    foreach (['json','html','csv'] as $format) {
        expectFramework(!str_contains(report($run,$format),'PRIVATE_FIXTURE'),$id.' redaction in '.$format);
    }
    expectFramework($host->calls===array_map(static fn($args)=>[$method,$args],$inputs),$id.' fixed inputs and no replay on export');
    foreach ([null,new \stdClass(),new SyntheticFramework(static fn()=>null)] as $missing) {
        frameworkResult($id,$missing,'Not Verified');
    }
    frameworkResult($id,new SyntheticFramework(static fn()=>throw new \RuntimeException('PRIVATE_FIXTURE')),'Error');
    frameworkResult($id,new SyntheticFramework(static fn()=>'PRIVATE_FIXTURE'),'Fail');
}

foreach ([[1,1,3],[1,2,3],['PRIVATE_FIXTURE'],[true,3],[],[1,2,3,4]] as $wrong) {
    frameworkResult('OQ-EM1',new SyntheticFramework(static fn()=>$wrong),'Fail');
}
// A rejected fractional input must not mask acceptance of the mixed input, or vice versa.
$integer=$valid['OQ-EM2'][2];
foreach (['4.2','42x',0,'42'] as $case) {
    $bad=new SyntheticFramework(static fn($value)=>$value===$case ? (string)$value : $integer($value));
    frameworkResult('OQ-EM2',$bad,'Fail');
}
$broken=new SyntheticFramework(static fn($value)=>$value==='4.2' ? throw new \Error('PRIVATE_FIXTURE') : $integer($value));
frameworkResult('OQ-EM2',$broken,'Error');
$warning=new SyntheticFramework(static fn($value)=>$value==='4.2' ? throw new \ErrorException('PRIVATE_FIXTURE') : $integer($value));
frameworkResult('OQ-EM2',$warning,'Error');
foreach ([$values,['label'=>'A&amp;B &lt;X&gt;','nested'=>['&quot;ok&quot;','3',1]]] as $wrong) {
    frameworkResult('OQ-EM3',new SyntheticFramework(static fn()=>$wrong),'Fail');
}
foreach (['OQ-EM4','OQ-EM5'] as $id) {
    $proxy=new SyntheticFramework(static fn()=>throw new \BadMethodCallException('PRIVATE_FIXTURE'));
    frameworkResult($id,$proxy,'Not Verified');
}
$sanitize=$valid['OQ-EM4'][2];
foreach (['QA_path_12','Qa- step.2!','!.-'] as $case) {
    $bad=new SyntheticFramework(static fn($input)=>$input===$case?'PRIVATE_FIXTURE':$sanitize($input));
    frameworkResult('OQ-EM4',$bad,'Fail');
}
foreach ([$numbers,['zero'=>0]+$strings,['negative'=>'12']+$strings,['text'=>'7']+$strings,
    ['missing'=>'']+$strings,array_values($strings),$strings+['extra'=>'PRIVATE_FIXTURE']] as $wrong) {
    frameworkResult('OQ-EM5',new SyntheticFramework(static fn()=>$wrong),'Fail');
}
echo "Five framework fixtures passed including field name sanitization, integer conversion and redaction.\n";
