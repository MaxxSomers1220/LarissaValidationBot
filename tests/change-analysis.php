<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

// Synthetic snapshots only. Compare retained values without an EM host or probe.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/packet-fixture.php';
require_once __DIR__.'/../validation/Packet.php';
require_once __DIR__.'/../validation/Export.php';

$count=0;
function confirmChange(bool $ok,string $label): void
{
    global $count;
    if (!$ok) throw new \RuntimeException('Failed change analysis test for '.$label);
    ++$count;
}

[$library,[$run],$base]=sampleInputs();
$run['baseline']=$base['id'];
$run['rows']['review/ENV-02']=['status'=>'Error','display_status'=>'Error','actual'=>'Unavailable']+$run['rows']['review/ENV-02'];
$run['rows']['review/ENV-03']['actual']='UTC';
$run['rows']['review/EM-01']['check_revision']='2';
$run['rows']['review/DB-01']=['status'=>'Fail','display_status'=>'Fail','actual'=>'Unexpected response']+$run['rows']['review/DB-01'];
$base['rows']['review/WEB-02']=['status'=>'Warning','display_status'=>'Warning','actual'=>'Disabled']+$base['rows']['review/WEB-02'];
$raw=[$run,$base];
$packet=Packet::build($library,[$run],$base);
$analysis=$packet['analysis'];
$groups=['policy','unavailable','changed','scope','regression','persistent','improved','unchanged','unchanged'];
confirmChange($analysis['available'] && array_column($packet['changes'],'group')===$groups,'all comparison groups');
confirmChange(array_sum($analysis['counts'])===9 && $analysis['counts']['unchanged']===2,'one group per primary result');
confirmChange($analysis['affected']===['R-01','R-02','R-03','R-04','R-05','R-07'],'trace changed checks only');
confirmChange(count($packet['findings']['comparison_gaps'])===1 && count($packet['findings']['technical'])===3,
    'scope and findings stay separate');
confirmChange($raw===[$packet['runs'][0],$packet['baseline']],'source snapshots unchanged');
confirmChange(Packet::displayCounts([$run])===['Pass'=>6,'Error'=>1,'Fail'=>1,'Not Verified'=>1],'display counts');
foreach (['CHG','VSR','ALL'] as $view) {
    $html=Export::render($packet,$view,'html');
    foreach (['Potential regressions <b>1','Persistent findings <b>1','Evidence lost <b>1','Target changes <b>1',
        'Requirements mapped to changes','R-05','Validation evidence remains incomplete'] as $value) {
        confirmChange(str_contains($html,$value),$view.' summary '.$value);
    }
    $json=json_decode(Export::render($packet,$view,'json'),true,24,JSON_THROW_ON_ERROR);
    confirmChange($json['analysis']===$analysis && $json['changes']===$packet['changes'],$view.' JSON');
    $csv=explode("\r\n",trim(Export::render($packet,$view,'csv')));
    $keys=str_getcsv(array_shift($csv),',','"','');
    $rows=[];
    foreach ($csv as $line) {
        $row=array_combine($keys,str_getcsv($line,',','"',''));
        if ($row['row_type']==='comparison') $rows[]=$row;
    }
    confirmChange(array_column($rows,'change_group')===$groups &&
        array_column($rows,'follow_up')===array_column($packet['changes'],'follow_up'),$view.' CSV');
}

$noBase=Packet::build($library,[$run]);
confirmChange(!$noBase['analysis']['available'] && !$noBase['changes'] &&
    str_contains(Printer::html($noBase,'CHG'),'Original baseline unavailable') &&
    !str_contains(Printer::html($noBase,'CHG'),'Potential regressions <b>0'),'expired baseline is unassessed');
$partial=$run;
unset($partial['rows']['review/WEB-04'],$base['rows']['review/WEB-03']);
$partial['rows']['review/DB-01']['expected']='New target';
$partial['rows']['review/ENV-02']['verification_method']='Automated observation';
$comparison=Packet::build($library,[$partial],$base);
$byCheck=array_column($comparison['changes'],'comparison','scoped_id');
confirmChange(!$comparison['analysis']['counts']['regression'] && $byCheck['review/DB-01']==='Policy changed'
    && $byCheck['review/ENV-02']==='Verification method changed','changed target and method are separate from a regression');
confirmChange($byCheck['review/WEB-04']==='Outside current scope' && $byCheck['review/WEB-03']==='New in scope',
    'union of both scopes');
foreach (['not a date','2025-02-31T17:00:00Z','2027-01-23T00:00:00Z'] as $time) {
    try {
        Packet::build($library,[$run],['started_utc'=>$time]+$base);
        throw new \RuntimeException('Invalid chronology accepted');
    } catch (InputError) {
        confirmChange(true,'invalid chronology rejected');
    }
}

// The retained profile captures a new wall clock reading on each request.
$clock=static function(array $source,string $actual): array {
    $doc='LAR-PROFILE-'.$source['id'];
    $row=['document_id'=>$doc,'scoped_id'=>'profile/ENV-04','check_revision'=>'1','actual'=>$actual,
        'expected'=>'Valid timezone and timestamp']+$source['rows']['review/ENV-03'];
    return ['document_id'=>$doc,'kind'=>'profile','profile'=>'Full verification','fingerprint'=>'fake',
        'rows'=>['profile/ENV-04'=>$row]]+$source;
};
$before=$clock($base,'UTC 2026-12-22T18:30:00+00:00');
$after=$clock($run,'UTC 2026-12-23T18:30:00+00:00');
$site=Library::initial($run['site']);
$trend=static fn(array $current)=>Packet::build($site,[$current],$before)['changes'][0]['group'];
confirmChange($trend($after)==='unchanged','clock progression ignored');
$after['rows']['profile/ENV-04']['actual']='Europe/London 2026-12-23T18:30:00+00:00';
confirmChange($trend($after)==='changed','zone change retained');
$unknown=['fingerprint'=>'different']+$after;
$report=Printer::html(Packet::build($site,[$unknown],$before),'CHG');
confirmChange($trend($unknown)==='scope' && str_contains($report,'No regression trend was assessed')
    && str_contains($report,'Scope or method changes <b>1'),'incompatible catalogues');
echo $count." offline change analysis checks passed.\n";
