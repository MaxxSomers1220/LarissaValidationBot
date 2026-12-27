<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

use RigbysCloud\LarissaExternalModule\{Checks, Evidence, Facts, LarissaExternalModule};
use RuntimeException;

/** Append-only revisions. One bounded EM log event, including all parts, per save. */
final class Archive
{
    public const LIBRARY='Larissa requirements revision';
    public const PACKET='Larissa validation packet';
    private const PARTS=['lr_piece1','lr_piece2','lr_piece3','lr_piece4','lr_piece5','lr_piece6','lr_piece7','lr_piece8'];
    private const SIZE=48000;
    private const MAX_BYTES=8388608;
    private string $partition;

    public function __construct(private LarissaExternalModule $module, private string $site, private string $event)
    {
        if (!Library::labelled($site) || !in_array($event,[self::LIBRARY,self::PACKET],true)) {
            throw new InputError('Identify the environment and instance first.');
        }
        $this->partition=hash('sha256',$site);
    }

    private function header(array $row): array
    {
        $json=$row['lr_evidence']??null;
        $meta=is_string($json) && strlen($json)<=2048 ? json_decode($json,true,6) : null;
        if (($meta['schema']??0)!==1 || ($meta['site']??null)!==$this->site ||
            ($meta['event']??null)!==$this->event || !Evidence::validId($meta['id']??null) ||
            $meta['id']!==($row['lr_run']??null) || (int)($row['log_id']??0)<1 ||
            !is_int($meta['revision']??null) || $meta['revision']<1 ||
            ($meta['revision']===1 ? ($meta['parent']??null)!=='' : !Evidence::validId($meta['parent']??null)) ||
            !is_string($meta['scope']??null) || !is_string($meta['created']??null) ||
            !is_string($meta['document_id']??null) || !is_int($meta['library_revision']??null) ||
            !in_array($meta['codec']??null,['plain','deflate'],true) ||
            !is_string($meta['digest']??null) || !preg_match('/^[a-f0-9]{64}$/D',$meta['digest'])) {
            throw new RuntimeException('Damaged revision metadata.');
        }
        if (array_key_exists('system',$meta)) {
            $s=$meta['system'];
            $counts=$s['counts']??null;
            if ($this->event!==self::PACKET || ($s['id']??null)!==$meta['id'] ||
                !Evidence::validId($s['profile_id']??null) || !Evidence::validId($s['review_id']??null) ||
                !is_int($s['at']??null) || !Facts::version($s['redcap']??null) || ($s['linked']??null)!==true ||
                (($s['baseline']??null)!=='' && !Evidence::validId($s['baseline']??null)) ||
                !is_array($counts) || !$counts || array_diff(array_keys($counts),Checks::STATUSES,['Observed']) ||
                array_filter($counts,static fn($v)=>!is_int($v) || $v<0) || array_sum($counts)!==($s['total']??null)) {
                throw new RuntimeException('Damaged system packet summary.');
            }
        }
        return $meta;
    }

    /** List metadata only. A fork or gap in the recent history needs investigation. */
    public function recent(): array
    {
        $result=$this->module->queryLogs(
            'SELECT log_id, lr_run, lr_evidence WHERE message = ? AND lr_site = ? ORDER BY log_id DESC LIMIT 50',
            [$this->event,$this->partition]);
        $list=[];
        $child=null;
        while ($row=$result->fetch_assoc()) {
            $meta=$this->header($row);
            if ($child && ($child['parent']!==$meta['id'] || $child['revision']!==$meta['revision']+1)) {
                throw new RuntimeException('Unexpected revision sequence.');
            }
            $list[]=$child=$meta;
        }
        return $list;
    }

    private function metadata(array $value,string $parent,string $codec,string $json): array
    {
        $packet=$this->event===self::PACKET;
        $library=$packet?$value['library']:$value;
        Library::validate($library);
        $automatic=$packet && ($value['selection']['source']??'')==='Verify System';
        if ($library['example'] || (!$library['revision'] && !$automatic) || $library['site']!==$this->site ||
            $value['site']!==$this->site || $value['example'] || !Evidence::validId($value['id']) ||
            (!$packet && $value['parent']!==$parent) ||
            ($packet && ($value['schema']!==1 || $value['document_status']!=='For review'))) {
            throw new RuntimeException('Invalid snapshot.');
        }
        $meta=[
            'schema'=>1,'event'=>$this->event,'id'=>$value['id'],'site'=>$this->site,'revision'=>$value['revision'],
            'parent'=>$parent,'created'=>$value['created'],'scope'=>$packet?$value['scope']:$library['plan']['scope'],
            'document_id'=>$packet?$value['documents']['VSR']:'','library_revision'=>$library['revision'],
            'codec'=>$codec,'digest'=>hash('sha256',$json)
        ];
        if ($automatic) {
            $runs=$value['runs'];
            $primary=$runs[0]??[];
            if (array_column($runs,'kind')!==['profile','review','self'] || count($runs)!==3 ||
                $primary['profile']!=='Full verification' || $primary['baseline']!==($value['baseline']['id']??'') ||
                $primary['started_utc']!==$value['selection']['captured_utc']) {
                throw new RuntimeException('Incomplete system packet.');
            }
            foreach ($runs as $run) {
                if (!$run['rows'] || !Evidence::validId($run['id']) || $run['site']!==$this->site ||
                    $run['redcap_version']!==$primary['redcap_version']) throw new RuntimeException('Inconsistent system runs.');
            }
            $counts=Packet::displayCounts($runs);
            $meta['system']=['id'=>$value['id'],'profile_id'=>$primary['id'],'review_id'=>$runs[1]['id'],
                'at'=>strtotime($primary['started_utc']),'redcap'=>$primary['redcap_version'],
                'baseline'=>$primary['baseline'],'counts'=>$counts,'total'=>array_sum($counts),'linked'=>true];
        }
        return $meta;
    }

    public function load(string $id,?int $receipt=null): array
    {
        if (!Evidence::validId($id)) throw new InputError('Enter the complete 24-character revision ID.');
        $result=$this->module->queryLogs(
            'SELECT log_id, lr_run, lr_evidence, lr_piece1, lr_piece2, lr_piece3, lr_piece4, lr_piece5, lr_piece6, lr_piece7, lr_piece8 WHERE message = ? AND lr_site = ? AND lr_run = ? ORDER BY log_id DESC LIMIT 2',
            [$this->event,$this->partition,$id]);
        $row=$result->fetch_assoc();
        if (!$row) throw new InputError('Revision unavailable for this site. Check the ID and retention policy.');
        $meta=$this->header($row);
        if ($result->fetch_assoc() || $meta['id']!==$id || ($receipt!==null && (int)$row['log_id']!==$receipt)) {
            throw new RuntimeException('Ambiguous revision.');
        }
        $encoded='';
        foreach (self::PARTS as $field) {
            $piece=$row[$field]??null;
            if (!is_string($piece) || $piece==='' || strlen($piece)>self::SIZE) throw new RuntimeException('Invalid log part.');
            if ($piece!=='-') $encoded.=$piece;
        }
        $json=base64_decode($encoded,true);
        if (is_string($json) && $meta['codec']==='deflate') $json=@gzinflate($json,self::MAX_BYTES);
        if (!is_string($json) || !hash_equals($meta['digest'],hash('sha256',$json))) throw new RuntimeException('Damaged snapshot.');
        $value=json_decode($json,true,24,JSON_THROW_ON_ERROR);
        if ($this->metadata($value,$meta['parent'],$meta['codec'],$json)!==$meta) throw new RuntimeException('Snapshot metadata mismatch.');
        return $value;
    }

    public function append(array $value,string $parent): void
    {
        $json=json_encode($value,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if (strlen($json)>self::MAX_BYTES) throw new InputError('The snapshot is too large. Reduce the validation scope.');
        $compressed=function_exists('gzdeflate') && function_exists('gzinflate') ? gzdeflate($json) : false;
        $pieces=str_split(base64_encode($compressed===false?$json:$compressed),self::SIZE);
        if (count($pieces)>count(self::PARTS)) throw new InputError('The revision exceeds local log capacity. Reduce the scope or text.');
        $meta=$this->metadata($value,$parent,$compressed===false?'plain':'deflate',$json);
        $fields=['lr_site'=>$this->partition,'lr_run'=>$meta['id'],'lr_evidence'=>json_encode($meta,JSON_THROW_ON_ERROR)];
        foreach (self::PARTS as $i=>$field) $fields[$field]=$pieces[$i]??'-';
        $head=$this->recent()[0]??null;
        if (($head['id']??'')!==$parent || ($head['revision']??0)+1!==$meta['revision']) {
            throw new InputError('This revision is stale. Reopen the latest version before saving.');
        }
        $receipt=$this->module->log($this->event,$fields);
        if (!is_numeric($receipt) || (int)$receipt<1 || $this->load($meta['id'],(int)$receipt)!==$value) {
            throw new RuntimeException('Save not confirmed.');
        }
    }
}
