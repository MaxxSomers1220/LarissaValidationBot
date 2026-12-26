<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Profiles;

/** Exercise documented External Module Framework methods only on fixed in-memory inputs.
 * Keep returned strings, exception details and host objects out of the evidence. */
final class Framework
{
    public static function definitions(): array
    {
        $group='REDCap framework functions';
        return [
            'OQ-EM1'=>['host','Checkbox selection',$group,
                'Extract selected codes for one field across three synthetic rows',
                'getSelectedCheckboxes on test_paths with codes 1+3, 1 only and none',
                'Selected codes 1+3, then 1, then none. Ignore the second field.',
                'Framework extraction from synthetic JSON-array rows',
                static fn($host)=>self::checkboxes($host)],
            'OQ-EM2'=>['host','Integer validation',$group,
                'Accept whole values and reject fractional and mixed input',
                'requireInteger on 7, "42", "4.2", "42x" and 0',
                'Return integers 7 and 42, reject both invalid strings by exception, then return integer 0.',
                'Framework input validation on five fixed values',
                static fn($host)=>self::integers($host)],
            'OQ-EM3'=>['host','Display encoding',$group,
                'Encode reserved characters and preserve numeric and Boolean values',
                'escape on nested synthetic labels containing ampersand, angle brackets and quotes',
                'Both labels HTML-encoded. Preserve nested integer 3 and Boolean true.',
                'Framework HTML encoding of a synthetic array',
                static fn($host)=>self::encoding($host)],
        ];
    }

    private const UNAVAILABLE=['Not Verified','Framework method unavailable'];

    private static function checkboxes(?object $host): array
    {
        if (!$host || !is_callable([$host,'getSelectedCheckboxes'])) return self::UNAVAILABLE;
        $outcomes=[];
        $pass=true;
        foreach ([['1','1',['1','3']],['1','0',['1']],['0','0',[]]] as [$first,$third,$expected]) {
            $row=['test_paths___1'=>$first,'test_paths___2'=>'0','test_paths___3'=>$third,'other___2'=>'1'];
            $selected=$host->getSelectedCheckboxes($row,'test_paths');
            if ($selected===null) return self::UNAVAILABLE;
            if (!is_array($selected) || count($selected)>3) return ['Fail','Unexpected selection format'];
            $codes=[];
            foreach ($selected as $code) {
                if (!in_array($code,[1,2,3,'1','2','3'],true)) return ['Fail','Unexpected selection code'];
                $codes[]=(string)$code;
            }
            sort($codes,SORT_STRING);
            if ($codes!==$expected) $pass=false;
            $outcomes[]=implode('+',$codes) ?: 'none';
        }
        return [$pass?'Pass':'Fail','Selected codes '.implode(', then ',$outcomes)];
    }

    private static function integers(?object $host): array
    {
        if (!$host || !is_callable([$host,'requireInteger'])) return self::UNAVAILABLE;
        // Exercise valid controls on both sides of the rejection cases.
        $a=$host->requireInteger(7);
        $b=$host->requireInteger('42');
        if ($a===null || $b===null) return self::UNAVAILABLE;
        if ($a!==7 || $b!==42) return ['Fail','Integer conversion differed for 7 or "42"'];
        $rejected=[];
        foreach (['4.2','42x'] as $case) {
            try {
                $host->requireInteger($case);
                $rejected[]=$case.' returned';
            } catch (\ErrorException | \BadMethodCallException $failure) {
                throw $failure;
            } catch (\Exception) {
                $rejected[]=$case.' rejected';
            }
        }
        $zero=$host->requireInteger(0);
        $ok=$zero===0 && $rejected===['4.2 rejected','42x rejected'];
        return [$ok?'Pass':'Fail','Integers 7 and 42, '.implode(', ',$rejected).($zero===0?', integer 0':', zero mismatch')];
    }

    private static function encoding(?object $host): array
    {
        if (!$host || !is_callable([$host,'escape'])) return self::UNAVAILABLE;
        $values=['label'=>'A&B <X>','nested'=>['"ok"',3,true]];
        $encoded=$host->escape($values);
        if ($encoded===null) return self::UNAVAILABLE;
        return $encoded===['label'=>'A&amp;B &lt;X&gt;','nested'=>['&quot;ok&quot;',3,true]]
            ? ['Pass','Both labels encoded, integer 3 and Boolean true preserved']
            : ['Fail','Encoded values or structure differed'];
    }
}
