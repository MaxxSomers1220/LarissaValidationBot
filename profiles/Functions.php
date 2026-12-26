<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Profiles;

use RigbysCloud\LarissaExternalModule\{Evidence, Facts};

/** Exercise the installed Larissa functions on fixed inputs, entirely in memory. */
final class QualificationFunctions
{
    private const EXPORT = ['JSON preserved', 'Edit rejected', 'CSV preserved', 'Formula guarded'];
    private const RELEASE = ['Observed', 'Pass', 'Warning', 'Not Verified'];
    private const CHANGE = ['Regression', 'Policy changed', 'Improvement', 'Unavailable'];

    public static function definitions(): array
    {
        return [
            'OQ-F01'=>[null,'Larissa export fidelity','Evidence functions',
                'Preserve a result across export and detect a changed value',
                'Read back JSON, edit a copy and parse CSV with quotes, a comma and a formula prefix',
                implode(', ',self::EXPORT),'One synthetic profile in memory',
                static fn()=>self::compare(self::EXPORT,self::exports())],
            'OQ-F02'=>[null,'Larissa release status','Evidence functions',
                'Distinguish release detection from comparison with a target',
                'Classify an untargeted release, a match, a mismatch and a missing release',
                implode(', ',self::RELEASE),'Synthetic release values and targets',
                static fn()=>self::compare(self::RELEASE,self::releases())],
            'OQ-F03'=>[null,'Larissa change classification','Evidence functions',
                'Separate changes in performance from changes in expectations',
                'Compare a failure, a failure under new criteria, recovery and loss of evidence',
                implode(', ',self::CHANGE),'Paired synthetic profile results',
                static fn()=>self::compare(self::CHANGE,self::changes())],
        ];
    }

    private static function compare(array $expected,array $actual): array
    {
        return [$expected===$actual?'Pass':'Fail',implode(', ',$actual)];
    }

    private static function exports(): array
    {
        require_once __DIR__.'/Store.php';
        $time='2025-01-01T00:00:00+00:00';
        $row=['id'=>'SAMPLE','name'=>'Sample','category'=>'Synthetic','description'=>'Export',
            'objective'=>'Read back','method'=>'Synthetic','expected'=>'Text','actual'=>'Café, "A"',
            'status'=>'Pass','timestamp'=>$time,'duration_ms'=>1,'evidence'=>'=1+1',
            'limitations'=>'Synthetic','previous'=>'None','comparison'=>'No baseline'];
        $id='0123456789abcdef01234567';
        $run=['run_id'=>$id,'environment'=>'Mock','redcap'=>'17.3.5','executed'=>$time,
            'library'=>'1.0.0','notice'=>'Synthetic','profile'=>'Sample','scenario'=>'Synthetic',
            'baseline'=>'None','outside_scope'=>'None','results'=>[$row]];
        $run['sha256']=digest($run);
        $copy=json_decode(report($run,'json'),true,16,JSON_THROW_ON_ERROR);
        $intact=$copy===$run && validProfileRun($copy,$id,true);
        $edited=$run;
        $edited['results'][0]['actual']='Café, "B"';
        $rejected=!validProfileRun($edited,$id,true);

        // This fixed input contains no line breaks. Require exactly a header and one row.
        $lines=explode("\n",rtrim(report($run,'csv'),"\r\n"));
        $header=str_getcsv($lines[0],',','"','');
        $cells=str_getcsv($lines[1]??'',',','"','');
        $data=count($lines)===2 && count($header)===count($cells)?array_combine($header,$cells):[];
        $preserved=($data['actual']??null)===$row['actual'] && ($data['run_id']??null)===$id
            && ($data['status']??null)===$row['status'] && ($data['sha256']??null)===$run['sha256'];
        return [
            $intact?'JSON preserved':'JSON mismatch',
            $rejected?'Edit rejected':'Edit accepted',
            $preserved?'CSV preserved':'CSV mismatch',
            ($data['evidence']??null)==="'=1+1"?'Formula guarded':'Formula unguarded',
        ];
    }

    private static function releases(): array
    {
        $actual=[];
        foreach ([['17.3.5',Facts::NO_TARGET],['17.3.5','17.3.5'],['17.3.6','17.3.5'],[null,'17.3.5']] as [$value,$target]) {
            [$raw]=Facts::releaseResult($value,$target);
            $assessment=Evidence::assessment('profile/ENV-01',$target,Facts::versionExpectation($target));
            $actual[]=Evidence::displayStatus($raw,$assessment);
        }
        return $actual;
    }

    private static function changes(): array
    {
        $pass=['id'=>'SAMPLE','status'=>'Pass','expected'=>'Enabled','actual'=>'Enabled'];
        $fail=['id'=>'SAMPLE','status'=>'Fail','expected'=>'Enabled','actual'=>'Disabled'];
        return [
            change($fail,$pass),
            change(['expected'=>'Always enabled']+$fail,$pass),
            change($pass,$fail),
            change(['status'=>'Not Verified','actual'=>'Unknown']+$pass,$pass),
        ];
    }
}
