<?php
// CLI only. Exercise the installed routes from outside the module, using a fictional in-memory host.
declare(strict_types=1);

use RigbysCloud\LarissaExternalModule\LarissaExternalModule;

if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/host.php';
set_error_handler(static function (int $level,string $message,string $file,int $line): bool {
    if (!(error_reporting() & $level)) return false;
    throw new ErrorException($message,0,$level,$file,$line);
});

// The expected answers come from the documented contracts. Inject faults only in this double.
final class ChallengeHost extends LarissaExternalModule
{
    public bool $fault=false;
    public array $names=[], $numbers=[];

    public function sanitizeFieldName(string $value): string
    {
        $this->names[]=$value;
        return match ($value) {
            'QA_path_12'=>'QA_path_12','Qa- step.2!'=>$this->fault?'PRIVATE_OUTPUT':'Qastep2','!.-'=>''
        };
    }

    public function convertIntsToStrings(array $values): array
    {
        $this->numbers[]=$values;
        return ['positive'=>'7','zero'=>'0','negative'=>$this->fault?'12':'-12','text'=>'007','missing'=>null];
    }
}

// Submit the form values emitted by the dashboard. Do not manufacture a stamp or use run internals.
function fields(ChallengeHost $host,string $id): array
{
    [$status,$html]=invoke($host,'dashboard');
    check($status===200 && preg_match('~<form [^>]*id="'.$id.'"[^>]*>(.*?)</form>~s',$html,$form),'dashboard form '.$id);
    preg_match_all('~<input [^>]*name="([^"]+)"[^>]*value="([^"]*)"~',$form[1],$matches,PREG_SET_ORDER);
    $fields=[];
    foreach ($matches as [, $name, $value]) $fields[$name]=html_entity_decode($value,ENT_QUOTES,'UTF-8');
    return $fields;
}

function download(ChallengeHost $host,array $fields,string $code,string $format): string
{
    [$status,$body]=invoke($host,'reports','POST',$fields+compact('code','format'));
    check($status===200 && $body!=='' && !str_contains($body,'PRIVATE_OUTPUT') && !str_contains($body,$host->token),
        'clean '.$code.' '.$format);
    return $body;
}

$host=new ChallengeHost();
$host->settings=['larissa-environment'=>'DEV','larissa-site-code'=>'OfflineQA'];
$first=fields($host,'lr-system-form')+['larissa_check'=>'system'];
$host->super=false;
check(invoke($host,'run','POST',$first)[0]===403 && !$host->writes && !$host->queries && !$host->names && !$host->numbers,
    'role change blocks execution');
$host->super=true;
check(invoke($host,'run','POST',$first)[0]===303,'capture reference');
$reference=fields($host,'lr-reports');
$original=download($host,$reference,'ALL','json');
$base=json_decode($original,true,32,JSON_THROW_ON_ERROR);
check($base['baseline']===null && !$base['analysis']['available'] && !$base['changes'],'first run has no invented comparison');
check($host->writes===4 && $host->queries===1 && count($host->numbers)===1,'single capture');
check(invoke($host,'run','POST',fields($host,'lr-system-form')+['larissa_check'=>'system'])[0]===429,
    'immediate repeat refused');
sleep(11); // Observe the real cooldown. Do not rewrite timestamps, digests or saved reports.
$host->fault=true;
check(invoke($host,'run','POST',fields($host,'lr-system-form')+['larissa_check'=>'system'])[0]===303,'capture challenge');
$current=fields($host,'lr-reports');
check($current['system_id']!==$reference['system_id'],'new packet ID');
$host->super=false;
check(invoke($host,'reports','POST',$current+['code'=>'CHG'])[0]===403,'role change blocks export');
$host->super=true;
$expected=['profile/OQ-EM4','profile/OQ-EM5'];
foreach (['ALL','CHG'] as $code) {
    $packet=json_decode(download($host,$current,$code,'json'),true,32,JSON_THROW_ON_ERROR);
    check($packet['id']===$current['system_id'] && $packet['selected_view']===$code &&
        $packet['site']==='DEV / OfflineQA' && $packet['document_status']==='For review' &&
        !$packet['summary']['verified'] && $packet['summary']['incomplete'],'document scope '.$code);
    check($packet['baseline']===$base['runs'][0] && $packet['analysis']['available'] &&
        $packet['analysis']['counts']['regression']===2,'preserved baseline and regression count '.$code);
    $rows=[];
    foreach ($packet['runs'] as $run) $rows+=$run['rows'];
    check(count($rows)===65 && $rows['profile/ENV-01']['display_status']==='Observed' &&
        $rows['profile/OQ-EM1']['status']==='Not Verified' && $rows['profile/OQ-09']['status']==='Pass','scope and labels '.$code);
    $changes=array_column($packet['changes'],null,'scoped_id');
    $html=download($host,$current,$code,'html');
    check(str_contains($html,$packet['id']) && str_contains($html,'Regression'),'print identity and result '.$code);
    $csv=explode("\r\n",trim(download($host,$current,$code,'csv')));
    $header=str_getcsv(array_shift($csv),',','"','');
    $regressions=[];
    foreach ($csv as $line) {
        $row=array_combine($header,str_getcsv($line,',','"',''));
        if ($row['row_type']==='comparison' && $row['comparison']==='Regression') $regressions[$row['scoped_id']]=$row;
    }
    check(array_keys($regressions)===$expected,'exact CSV regression set '.$code);
    foreach ($expected as $id) {
        $previous=$base['runs'][0]['rows'][$id];
        $now=$rows[$id];
        $change=$changes[$id];
        $csvRow=$regressions[$id];
        check($previous['status']==='Pass' && $now['status']==='Fail' && $change['comparison']==='Regression' &&
            $change['previous']===$previous['actual'] && $change['actual']===$now['actual'] &&
            $csvRow['packet_id']===$packet['id'] && $csvRow['selected_view']===$code &&
            $csvRow['status']==='Fail' && $csvRow['previous_status']==='Pass' && str_contains($html,$id),
            'challenge in all formats '.$id.' '.$code);
    }
}
check(download($host,$reference,'ALL','json')===$original,'original packet unchanged');
$inputs=['QA_path_12','Qa- step.2!','!.-'];
$numbers=['positive'=>7,'zero'=>0,'negative'=>-12,'text'=>'007','missing'=>null];
check($host->queries===2 && $host->writes===8 && $host->names===array_merge($inputs,$inputs) &&
    $host->numbers===[$numbers,$numbers],'fixed helper inputs and no probes on report generation');
echo "$n independent offline assertions passed with two simulated regressions. No live REDCap host tested.\n";
