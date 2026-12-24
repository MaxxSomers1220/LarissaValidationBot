<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;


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

    public static function send(array $packet,string $code,string $format): void
    {
        $body=self::render($packet,$code,$format);
        $mime=['html'=>'text/html','json'=>'application/json','csv'=>'text/csv'][$format];
        $mode=$format==='html'?'inline':'attachment';
        header("Content-Type: $mime; charset=utf-8");
        header('Content-Disposition: '.$mode.'; filename="larissa-'.$code.'-'.$packet['id'].'.'.$format.'"');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        echo $body;
    }

    private static function line(array $values): string
    {
        $fields=[];
        foreach ($values as $value) {
            $text=is_array($value)?implode(' | ',$value):(string)$value;
            $text=str_replace(["\r","\n","\t"],' ',$text);
            if (preg_match('/^[\s\p{Z}]*[=+@\-]/u',$text)) $text="'".$text;
            $fields[]='"'.str_replace('"','""',$text).'"';
        }
        return implode(',',$fields)."\r\n";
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
        foreach (array_keys(Library::blank()) as $field) $columns[]='requirement_'.$field;
        $columns=array_merge($columns,['status','actual','gaps','run_id','scoped_id','check_revision','evidence_document','environment_label',
            'instance_alias','executed_utc','redcap_version','module_version','library_version','expected_at_execution',
            'actual_at_execution','raw_status','display_status','verification_method','limitations','fact','requirement_key',
            'comparison','previous','previous_expected','previous_status','affected_requirements']);
        $csv=self::line(array_merge(array_keys($context),$columns));
        $emit=static function (string $type,array $row) use (&$csv,$context,$columns):void {
            $row['row_type']=$type;
            $csv.=self::line(array_merge($context,array_map(static fn($key)=>$row[$key]??'',$columns)));
        };
        $observation=static function (array $e):array {
            return ['evidence_document'=>$e['document_id'],'expected_at_execution'=>$e['expected'],
                'actual_at_execution'=>$e['actual'],'raw_status'=>$e['status']]+array_diff_key($e,['status'=>1,'actual'=>1]);
        };
        foreach ($p['rows'] as $row) {
            $data=array_intersect_key($row,array_flip(['status','actual','gaps']));
            foreach (Library::blank() as $key=>$_) $data['requirement_'.$key]=$row[$key];
            if (!$row['evidence']) $emit('requirement',$data);
            foreach ($row['evidence'] as $e) $emit('association',$data+$observation($e));
        }
        foreach ($p['runs'] as $run) foreach ($run['rows'] as $e) $emit('evidence',$observation($e));
        foreach ($p['baseline']['rows']??[] as $e) $emit('baseline',$observation($e));
        foreach ($p['changes'] as $change) {
            $emit('comparison',['affected_requirements'=>$change['requirements'],
                'expected_at_execution'=>$change['expected']]+$change);
        }
        foreach ($p['criteria_changes'] as $detail) $emit('criterion change',compact('detail'));
        foreach ($p['library']['plan'] as $section=>$detail) $emit('plan',compact('section','detail'));
        return $csv;
    }
}
