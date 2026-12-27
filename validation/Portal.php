<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule\Validation;

use RigbysCloud\LarissaExternalModule\{Facts,LarissaExternalModule};

require_once __DIR__.'/Library.php';
require_once __DIR__.'/EvidenceReader.php';
require_once __DIR__.'/Packet.php';
require_once __DIR__.'/Archive.php';
require_once __DIR__.'/Export.php';

/** Receives requests only after the system-level EM and protected form guards. */
final class Portal
{
    public function __construct(private LarissaExternalModule $module) {}

    private function selection(string $site,array $input,bool $example): array
    {
        $refs=$input['runs']??[];
        if (!is_array($refs) || count($refs)>3) throw new InputError('Select up to three current runs.');
        $selected=[];
        foreach ($refs as $ref) {
            if (!is_string($ref)) throw new InputError('Invalid run reference.');
            if ($ref==='') continue;
            [$kind]=EvidenceReader::reference($ref);
            if (isset($selected[$kind])) throw new InputError('Select only one run for each source.');
            $selected[$kind]=$ref;
        }
        $lookup=trim($input['lookup']??'');
        if ($lookup!=='') {
            [$kind]=EvidenceReader::reference($lookup);
            $selected[$kind]=$lookup;
        }
        $primary=$input['primary']??'';
        if ($primary!=='') {
            if (!isset($selected[$primary])) throw new InputError('Choose a run for the primary source or select First selected.');
            $selected=[$primary=>$selected[$primary]]+$selected;
        }
        $baseline=$input['baseline']??'';
        if ($baseline!=='') EvidenceReader::reference($baseline);
        if ($example) {
            if ($selected || $baseline!=='') throw new InputError('The illustrative template cannot use retained evidence.');
            return [[],[],null];
        }
        return (new EvidenceReader($this->module,$site))->select(array_values($selected),$baseline);
    }

    public function handle(string $page,array $urls,string $csrf,array $input,bool $post): void
    {
        foreach ($input as $key=>$value) {
            if (in_array($key,['req','plan','runs','filters'],true)?!is_array($value):!is_string($value)) {
                throw new InputError('Unexpected form value.');
            }
        }
        $action=$post?($input['action']??''):'view';
        $allowed=$page==='requirements'?['view','edit','save','plan']:['view','preview','json','csv','record','saved','automatic'];
        if (!in_array($action,$allowed,true)) throw new InputError('Unknown validation action.');
        $policy=Facts::policy($this->module);
        $site=$policy['site'];
        $configured=Library::labelled($site);
        if ($post && ($input['site']??null)!==$site) throw new InputError('The site label changed. Reopen the validation workspace.');
        $id=$input['library_id']??'';
        $previous=$input['previous_library']??'';
        $code=$input['code']??'ALL';
        if (!$configured && ($previous!=='' || !in_array($id,['','example'],true) ||
            ($action!=='view' && $id!=='example'))) throw new InputError('Set the environment and instance alias first.');
        $records=$configured?new Archive($this->module,$site,Archive::PACKET):null;
        if ($action==='saved' || $action==='automatic') {
            if (!$records) throw new InputError('Identify the site first.');
            // No access to current check definitions, run logs or library required for replay.
            $automatic=$action==='automatic';
            $packet=$records->load($input[$automatic?'system_id':'packet_id']??'');
            if ($automatic && (($packet['selection']['source']??'')!=='Verify System' || !in_array($code,['ALL','CHG'],true))) {
                throw new InputError('Choose a retained system packet and a supported report.');
            }
            Export::send($packet,$code,$input['format']??'html',$urls['dashboard']);
            return;
        }
        $store=$configured?new Archive($this->module,$site,Archive::LIBRARY):null;
        $packets=[];
        try {
            $packets=$records?->recent()??[];
            $libraries=$store?->recent()??[];
            $latest=$libraries[0]['id']??'';
            if (in_array($action,['edit','save','plan'],true) &&
                (!$store || ($input['library_id']??null)!==$latest)) throw new InputError('Edit the latest local revision only.');
            if ($id==='') $id=$latest;
            $library=match($id) {
                'example'=>Library::example('DEV / DemoLab'),
                ''=>Library::initial($site),
                default=>$store->load($id)
            };
            $prior=$previous!==''?$store->load($previous):null;
            [$available,$runs,$baseline]=$this->selection($site,$input,$library['example']);
        } catch (\Throwable $failure) {
            if ($post || $page!=='reports' || !$configured) throw $failure;
            // A damaged run or library must not hide otherwise intact packet exports.
            $library=Library::initial($site);
            $packet=Packet::build($library);
            $message='History is incomplete. New selections are paused. Check the module log and open intact packets by ID.';
            self::show(compact('page','urls','csrf','site','configured','message','library','packet','packets')
                +['latest'=>'','archive_only'=>true,'error'=>true]);
            return;
        }
        $editing=$planDraft=null;
        $evidenceDraft=[];
        $message='';
        $error=false;
        if (!$baseline && ($runs[0]['baseline']??'')!=='') {
            $message='Original baseline unavailable. The report will omit the technical comparison.';
            $error=true;
        }
        $scope=$input['scope']??'';
        $category=$input['category']??'All';
        $revision=$library['example']?1:($packets[0]['revision']??0)+1;
        $save=false;
        $catalogue=in_array($action,['edit','save'],true)
            ? EvidenceReader::catalogue($policy['target'],Facts::servicePolicy($this->module),Facts::requiredExtensions($this->module))
            : [];
        $original=$input['original']??'';
        if ($action==='edit') {
            $editing=$original===''?Library::blank():($library['requirements'][$original]??null);
            if (!$editing) throw new InputError('Choose an available requirement.');
        } elseif ($action==='save' || $action==='plan') {
            if (empty($input[$action==='save'?'req':'plan'])) throw new InputError('The submitted form was empty.');
            if ($original!=='' && !isset($library['requirements'][$original])) throw new InputError('Choose an available requirement.');
            // Validate the submitted context before a new plan replaces the selected scope.
            if ($prior && $prior['revision'] >= $library['revision']) throw new InputError('Select an earlier revision for the same site.');
            if ($action==='plan') Library::plain($scope,120);
            try {
                $library=$action==='save' ? Library::save($library,$input['req'],$original,$catalogue,compact('scope','runs','baseline'))
                    : Library::plan($library,$input['plan']);
                if ($action==='plan') $scope='';
                $save=true;
            } catch (InputError $failure) {
                http_response_code(422);
                $error=true;
                $message=$failure->getMessage().' Nothing was saved. Review all fields before resubmitting.';
                if ($action==='save') {
                    $editing=Library::draft($input['req'],false);
                    $evidenceDraft=LocalEvidence::fields($input['req'],true);
                    if ($original!=='') $editing['id']=$original;
                } else {
                    $planDraft=Library::draft($input['plan'],true);
                }
            }
        }
        // Assess once. All runs, scope and mappings must be valid before either archive can be written.
        $packet=Packet::build($library,$runs,$baseline,$scope,$category,$prior,$revision);
        if (in_array($action,['preview','json','csv'],true)) {
            Export::send($packet,$code,$action==='preview'?'html':$action,$urls['dashboard']);
            return;
        }
        if ($save) {
            $store->append($library,$latest);
            $latest=$library['id'];
            $libraries=$store->recent();
            $message='Saved library revision '.$library['revision'].'. Earlier revisions are unchanged.';
        } elseif ($action==='record') {
            if (!$records || $library['example'] || !$library['revision'] || ($input['library_id']??null)!==$library['id']
                || ($input['report_head']??null)!==($packets[0]['id']??'')) {
                throw new InputError('Reopen the local report selection before saving.');
            }
            $records->append($packet,$input['report_head']);
            $packets=$records->recent();
            $message='Saved packet revision '.$revision.' for review. Open the frozen documents from Packet history.';
        }
        foreach ([$library,$prior] as $item) {
            if ($item && !$item['example'] && $item['id']!=='' && !in_array($item['id'],array_column($libraries,'id'),true)) {
                $libraries[]=['id'=>$item['id'],'revision'=>$item['revision'],'created'=>$item['created'],'scope'=>$item['plan']['scope']];
            }
        }
        $local=isset($library['requirements'][$original]) ?
            LocalEvidence::describe($library,$library['requirements'][$original],$packet['context']) : [];
        $owner=$library['cycle']['owners'][$original]??'';
        $state=compact('page','urls','csrf','site','configured','message','error','library','libraries','latest',
            'catalogue','packets','packet','input','editing','original','planDraft','evidenceDraft','local','owner')+['runs'=>$available];
        self::show($state);
    }

    private static function show(array $state): void
    {
        require_once __DIR__.'/Workspace.php';
        $page=$state['page'];
        $body=Workspace::render($state);
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'");
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>'.($page==='reports'?'Validation Reports':'Validation Requirements').' · Larissa</title></head><body>'.$body.'</body></html>';
    }
}
