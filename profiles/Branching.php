<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Profiles;

/** Fixed Larissa Test v1 dictionary predicates. Only the profile runner executes them. */
final class Branching
{
    // Title, target field and literal expression from Larissa_dictionary.csv.
    private const RULES = [
        'OQ-04'=>['Hold reason','hold_reason',"[case_ready] = '0'"],
        'OQ-05'=>['Other checkbox','other_path',"[test_paths(3)] = '1'"],
        'OQ-09'=>['Calculated threshold','high_value','[total_cost] >= 100'],
        'OQ-13'=>['Survey route','survey_detail',"[survey_route] = '2'"],
        'OQ-17'=>['Visit outcome','visit_issue',"[visit_ok] = '0'"],
        'OQ-18'=>['Issue reference','issue_ref',"[test_outcome] = '2' or [test_outcome] = '3' or [test_outcome] = '6'"]
    ];

    // Independent expectations from Test_plan.csv. Preserve order for the QA case IDs.
    private const CASES = [
        'OQ-04'=>[
            ['Yes',['case_ready'=>1],'hide'],
            ['No',['case_ready'=>0],'show']
        ],
        'OQ-05'=>[
            ['None',['test_paths'=>[]],'hide'],
            ['Other',['test_paths'=>[3]],'show'],
            ['Survey only',['test_paths'=>[1]],'hide']
        ],
        'OQ-09'=>[
            ['4 x 24.99',['unit_count'=>4,'unit_cost'=>24.99],'99.96 hide'],
            ['4 x 25.00',['unit_count'=>4,'unit_cost'=>25.00],'100.00 show'],
            ['4 x 25.01',['unit_count'=>4,'unit_cost'=>25.01],'100.04 show']
        ],
        'OQ-13'=>[
            ['Short',['survey_route'=>1],'hide'],
            ['Extended',['survey_route'=>2],'show']
        ],
        'OQ-17'=>[
            ['Success',['visit_ok'=>1],'hide'],
            ['Failure',['visit_ok'=>0],'show']
        ],
        'OQ-18'=>[
            ['Pass',['test_outcome'=>1],'hide'],
            ['Fail',['test_outcome'=>2],'show'],
            ['Warning',['test_outcome'=>3],'show'],
            ['Not Applicable',['test_outcome'=>4],'hide'],
            ['Not Verified',['test_outcome'=>5],'hide'],
            ['Error',['test_outcome'=>6],'show']
        ]
    ];

    public static function definitions(): array
    {
        $checks=[];
        foreach (self::RULES as $id=>[$title,$target,$rule]) {
            $expected=[];
            foreach (self::CASES[$id] as $i=>[$label,,$wanted]) {
                $expected[]=self::caseId($id,$i)." $label → $wanted";
            }
            $formula=$id==='OQ-09'?'round([unit_count]*[unit_cost],2) then ':'';
            $checks[$id]=[null,'Synthetic · '.$title,'Branching logic',
                'Check the visibility rule for '.$target,'Larissa · '.$formula.$rule,
                implode(', ',$expected),'Synthetic dictionary v1 predicates evaluated in PHP',
                static fn($unused)=>self::run($id,$rule)];
        }
        return $checks;
    }

    private static function caseId(string $id,int $i): string
    {
        return 'QA-'.substr($id,3).'-'.($i+1);
    }

    private static function run(string $id,string $rule): array
    {
        $matched=0;
        $actual=[];
        foreach (self::CASES[$id] as $i=>[, $values, $wanted]) {
            $outcome='';
            if ($id==='OQ-05') {
                $values['test_paths(3)']=(int)in_array(3,$values['test_paths'],true);
            } elseif ($id==='OQ-09') {
                $values['total_cost']=round($values['unit_count']*$values['unit_cost'],2);
                $outcome=number_format($values['total_cost'],2,'.','').' ';
            }
            $outcome.=self::visible($rule,$values)?'show':'hide';
            $ok=$outcome===$wanted;
            if ($ok) ++$matched;
            $actual[]=self::caseId($id,$i).' '.$outcome.($ok?'':' mismatch');
        }
        $count=count($actual);
        return [$count>0 && $matched===$count?'Pass':'Fail',"$matched/$count matched · ".implode(', ',$actual)];
    }

    /** Numeric comparisons joined by OR. Reject an unrecognized term even after a match. */
    private static function visible(string $rule,array $values): bool
    {
        $visible=false;
        foreach (explode(' or ',$rule) as $term) {
            if (!preg_match("~^\\[([a-z_]+(?:\\([0-9]+\\))?)\\] (=|>=|>) ('[0-9]+'|[0-9]+)$~D",$term,$m)
                || !is_numeric($values[$m[1]]??null)) {
                throw new \UnexpectedValueException('Invalid synthetic predicate');
            }
            $value=$values[$m[1]];
            $limit=(int)trim($m[3],"'");
            $match=match ($m[2]) {
                '='=>$value===$limit,
                '>='=>$value>=$limit,
                '>'=>$value>$limit
            };
            $visible=$visible || $match;
        }
        return $visible;
    }
}
