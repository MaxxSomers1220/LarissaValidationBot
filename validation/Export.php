<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;
use RigbysCloud\LarissaExternalModule\Download;

require_once __DIR__.'/../lib/Download.php';
require_once __DIR__.'/Printer.php';

final class Export
{
    /** Structured exports keep the entire reconciliation context, even for a selected view. */
    public static function render(array $packet,string $code,string $format): string
    {
        if ($code!=='ALL' && !isset(Printer::TITLES[$code])) throw new InputError('Unknown document.');
        return match ($format) {
            'html'=>Printer::html($packet,$code),
            'json'=>json_encode(['selected_view'=>$code]+$packet,
                JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n",
            'csv'=>self::csv($packet,$code),
            default=>throw new InputError('Choose HTML, JSON or CSV.')
        };
    }

    public static function send(array $packet,string $code,string $format,string $home): void
    {
        $body=self::render($packet,$code,$format);
        Download::send($code.'-'.$packet['id'],$format,$body,$home);
    }

    private static function cells(array $values): string
    {
        $fields=[];
        foreach ($values as $value) {
            if ($value==='' || $value===[] || $value===null) {
                $fields[]='""';
                continue;
            }
            $text=is_array($value)?implode(' | ',$value):(string)$value;
            $text=str_replace(["\r","\n","\t"],' ',$text);
            if (preg_match('/^[\s\p{Z}]*[=+@\-]/u',$text)) $text="'".$text;
            $fields[]='"'.str_replace('"','""',$text).'"';
        }
        return implode(',',$fields);
    }

    private static function csv(array $p,string $code): string
    {
        $context=[
            'packet_id'=>$p['id'],'selected_view'=>$code,'document_id'=>$p['documents'][$code]??$p['id'],
            'revision'=>$p['revision'],'created'=>$p['created'],'document_status'=>$p['document_status'],
            'approval'=>$p['approval'],'site'=>$p['site'],'example'=>$p['example']?'Yes':'No','scope'=>$p['scope'],
            'category_scope'=>$p['category'],'requirements_id'=>$p['library']['id'],
            'requirements_revision'=>$p['library']['revision'],'previous_library'=>$p['previous_library'],
            'primary_run'=>$p['runs'][0]['id']??'','baseline_run'=>$p['baseline']['id']??$p['runs'][0]['baseline']??'',
            'evidence_state'=>$p['summary']['incomplete']?'Incomplete':'For review',
            'applicable'=>$p['summary']['applicable'],'verified_count'=>$p['summary']['verified'],
            'unresolved'=>$p['summary']['unresolved'],'observed'=>$p['summary']['observed'],
            'excluded'=>$p['summary']['excluded'],'facts'=>$p['summary']['facts'],'not_run'=>$p['summary']['not_run'],'deferred'=>$p['summary']['deferred']
        ];
        $columns=['row_type','section','detail'];
        $fields=array_keys(Library::blank());
        foreach ($fields as $field) $columns[]='requirement_'.$field;
        $columns=array_merge($columns,['status','actual','gaps','run_id','scoped_id','check_revision','evidence_document','environment_label',
            'instance_alias','executed_utc','redcap_version','module_version','library_version','expected_at_execution',
            'actual_at_execution','raw_status','display_status','verification_method','limitations','fact','requirement_key',
            'comparison','previous','previous_expected','previous_status','affected_requirements']);
        // Preserve the original columns, order and bytes when replaying older snapshots.
        $current=isset($p['findings']);
        $technical=[];
        if ($current) {
            $technical=array_column($p['findings']['technical'],null,'scoped_id');
            $context+=[
                'cycle_id'=>$p['context']['cycle_id'],'change_reference'=>$p['context']['change_reference'],
                'context_release'=>$p['context']['release'],'context_baseline'=>$p['context']['baseline'],
                'baseline_date'=>$p['context']['baseline_date'],'historical_count'=>$p['summary']['historical'],
                'technical_findings'=>count($technical),'comparison_gaps_count'=>count($p['findings']['comparison_gaps'])
            ];
            $columns=array_merge($columns,['owner','open_requirement','open_technical','primary']);
            foreach (LocalEvidence::OUTPUT as $key) $columns[]='local_'.$key;
        }
        if (isset($p['review'])) {
            $context+=[
                'renderer_version'=>$p['renderer_version'],'outside_scope_count'=>count($p['review']['outside']),
                'high_risk_unresolved'=>count($p['review']['high']),'unassigned_count'=>count($p['review']['owners']),
                'prior_issue_count'=>$p['previous_library']===''?'':count($p['review']['prior_issues'])
            ];
            $columns=array_merge($columns,['review_item','prior_deviation','prior_exception','prior_remediation',
                'prior_retest','prior_date','prior_tester','prior_owner','prior_procedures','prior_references']);
        }
        if (Packet::testGroups($p['runs']) || Packet::testGroups($p['baseline'] ? [$p['baseline']] : [])) {
            $columns=array_merge($columns,['test_group','test_name','test_procedure']);
        }
        if (isset($p['analysis'])) {
            $context['comparison_available']=$p['analysis']['available']?'Yes':'No';
            $columns=array_merge($columns,['change_group','follow_up','check_name','installation']);
        }
        if (isset($p['selection'])) {
            $context+=['selection_source'=>$p['selection']['source'],'baseline_rule'=>$p['selection']['baseline_rule'],
                'captured_utc'=>$p['selection']['captured_utc']];
        }
        // Every row has the same packet context and fixed column order.
        $csv=self::cells(array_merge(array_keys($context),$columns))."\r\n";
        $prefix=self::cells($context).',';
        $template=array_fill_keys($columns,'');
        $emit=static function (string $type,array $row) use (&$csv,$prefix,$template):void {
            $row['row_type']=$type;
            $values=array_replace($template,array_intersect_key($row,$template));
            $csv.=$prefix.self::cells($values)."\r\n";
        };
        $observation=static function (array $e):array {
            return ['evidence_document'=>$e['document_id'],'expected_at_execution'=>$e['expected'],
                'actual_at_execution'=>$e['actual'],'raw_status'=>$e['status']]+array_diff_key($e,['status'=>1,'actual'=>1]);
        };
        $open=array_fill_keys($p['findings']['requirements']??[],true);
        foreach ($p['rows'] as $row) {
            $data=array_intersect_key($row,['status'=>1,'actual'=>1,'gaps'=>1]);
            foreach ($fields as $key) $data['requirement_'.$key]=$row[$key];
            if ($current) {
                $data['owner']=$row['owner'];
                $data['open_requirement']=isset($open[$row['id']])?'Yes':'No';
                foreach ($row['local'] as $key=>$value) $data['local_'.$key]=$value;
            }
            if (!$row['evidence']) $emit('requirement',$data);
            foreach ($row['evidence'] as $e) $emit('association',$data+$observation($e));
        }
        foreach ($p['runs'] as $i=>$run) foreach ($run['rows'] as $e) {
            $data=$observation($e);
            if ($current) {
                $finding=$technical[$e['scoped_id']]??null;
                $data['open_technical']=$finding?'Yes':'No';
                $data['primary']=$i===0?'Yes':'No';
                $data['affected_requirements']=$finding['requirements']??[];
            }
            $emit('evidence',$data);
        }
        foreach ($p['baseline']['rows']??[] as $e) $emit('baseline',$observation($e));
        foreach ($p['changes'] as $change) {
            $emit('comparison',['affected_requirements'=>$change['requirements'],
                'expected_at_execution'=>$change['expected'],'change_group'=>$change['group']??'']+$change);
        }
        foreach ($p['findings']['comparison_gaps']??[] as $detail) $emit('comparison gap',compact('detail'));
        foreach ($p['criteria_changes'] as $detail) $emit('criterion change',compact('detail'));
        if (isset($p['review'])) {
            foreach ($p['review']['items'] as $item) {
                $emit('review item',['section'=>$item['area'],'review_item'=>$item['item'],
                    'detail'=>$item['action'],'affected_requirements'=>$item['requirements']]);
            }
            foreach ($p['review']['plan_changes'] as $section=>$change) {
                $emit('plan change',['section'=>$section,'previous'=>$change['from'],'actual'=>$change['to']]);
            }
            foreach ($p['review']['reference_changes'] as $id=>$change) {
                $emit('reference change',['requirement_id'=>$id,'prior_references'=>$change['from'],
                    'requirement_references'=>$change['to']]);
            }
            foreach ($p['review']['prior_issues'] as $id=>$old) {
                $row=$p['rows'][$id];
                $emit('prior issue',['requirement_id'=>$id,'previous_status'=>$old['manual_status'],
                    'previous'=>$old['manual_actual'],'prior_date'=>$old['manual_date'],
                    'prior_procedures'=>$old['procedures'],'prior_references'=>$old['references'],
                    'prior_deviation'=>$old['deviation'],'prior_exception'=>$old['exception'],
                    'prior_remediation'=>$old['remediation'],'prior_retest'=>$old['retest'],
                    'prior_tester'=>$old['tester'],'prior_owner'=>$old['owner'],
                    'status'=>$row['status'],'actual'=>$row['actual'],'requirement_manual_date'=>$row['manual_date'],
                    'requirement_references'=>$row['references'],'requirement_remediation'=>$row['remediation'],
                    'requirement_retest'=>$row['retest'],'owner'=>$row['owner'],'local_tester'=>$row['local']['tester']??'',
                    'local_state'=>$row['local']['state']??'','detail'=>$old['assessment']]);
            }
        }
        foreach ($p['library']['plan'] as $section=>$detail) $emit('plan',compact('section','detail'));
        return $csv;
    }
}
