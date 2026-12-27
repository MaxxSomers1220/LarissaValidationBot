<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

use RigbysCloud\LarissaExternalModule\Profiles as P;
use RigbysCloud\LarissaExternalModule\Validation\{Archive, EvidenceReader, Library, Packet};

require_once __DIR__.'/../validation/EvidenceReader.php';
require_once __DIR__.'/../validation/Archive.php';
require_once __DIR__.'/../validation/Packet.php';

/** One explicit administrator action. No scheduler, project context or live probes during report replay. */
final class SystemVerification
{
    private P\LogRepository $profiles;
    private string $site;

    public function __construct(private LarissaExternalModule $module, private array $context)
    {
        $this->profiles=new P\LogRepository($module);
        $this->site=$context['site'];
    }

    private function eligible(array $run,array $packets): bool
    {
        // A combined run whose final packet write failed is never a new baseline.
        return (!isset($run['system_review']) ||
                ($packets[$run['run_id']]['review_id']??null)===$run['system_review']) &&
            Facts::version($run['redcap']) && strtotime($run['executed'])<=time() &&
            P\compatible($run,false,true,$this->site);
    }

    /** Prefer the latest compatible full run. Keep a pre-change reference through a release retest. */
    private function baseline(?array $latest,array $packets): array
    {
        if (!$latest) return [null,'No earlier compatible full profile was available at this site.'];
        if ($latest['redcap']===$this->context['redcap'] && $latest['baseline']!=='None'
            && $latest['profile']!==P\PROFILES['before']) {
            $original=$this->profiles->find($latest['baseline']);
            if (!$original || !$this->eligible($original,$packets) ||
                strtotime($original['executed'])>strtotime($latest['executed'])) {
                return [null,'The recorded baseline was unavailable or incompatible. No substitute was selected.'];
            }
            if ($original['redcap']!==$latest['redcap']) {
                return [$original,'Retained the original pre-change profile for a repeat check of this REDCap release.'];
            }
        }
        return [$latest,'Selected the most recent compatible full profile for this environment and instance.'];
    }

    private function plan(bool $execute,array $packets): array
    {
        $index=array_column(array_column($packets,'system'),null,'profile_id');
        $latest=null;
        $raw=[];
        $head='';
        $last=0;
        $this->profiles->recent(function(array $run) use ($execute,$index,&$latest,&$head,&$last,&$raw): bool {
            if ($head==='') {
                $head=$run['run_id'];
                $last=strtotime($run['executed']);
            }
            if (!$latest && $this->eligible($run,$index)) $latest=$run;
            if ($execute && ($run['site']??null)===$this->site) $raw[$run['run_id']]=$run;
            return true;
        });
        [$baseline,$rule]=$this->baseline($latest,$index);
        $store=new Archive($this->module,$this->site,Archive::LIBRARY);
        $revision=$store->recent()[0]['id']??'';
        $policy=['services'=>Facts::servicePolicy($this->module),'required'=>Facts::requiredExtensions($this->module)];
        $stamp=hash('sha256',json_encode([Review::signature($this->context),$policy,$head,
            $packets[0]['id']??'',$revision,$baseline['sha256']??'',$rule],JSON_THROW_ON_ERROR));
        return compact('stamp','store','revision','baseline','rule','last','raw','policy','index');
    }

    /** Verify the current packet before showing totals. Older history uses headers until opened. */
    public function overview(bool $blocked): array
    {
        $state=['ready'=>false,'reason'=>'','stamp'=>'','candidate'=>'','history'=>[],'current'=>null,'saved'=>false];
        try {
            if (!Library::labelled($this->site)) {
                $state['reason']='Set the environment and instance alias in module settings to enable system packets.';
                return $state;
            }
            $archive=new Archive($this->module,$this->site,Archive::PACKET);
            $packets=$archive->recent();
            $state['history']=array_column($packets,'system');
            if ($state['history']) {
                $archive->load($state['history'][0]['id']);
                $state['current']=$state['history'][0];
            }
            if ($blocked) throw new \RuntimeException();
            if (!Facts::version($this->context['redcap'])) {
                $state['reason']='A known REDCap release is required to group system evidence.';
                return $state;
            }
            $plan=$this->plan(false,$packets);
            $state['stamp']=$plan['stamp'];
            $state['candidate']=$plan['baseline']['run_id']??'';
            $state['ready']=true;
        } catch (\UnexpectedValueException) {
            $state['reason']='Review the service and PHP extension settings in Control Center.';
        } catch (\Throwable) {
            $state['reason']='System verification paused. Check the retained history and module log.';
        }
        return $state;
    }

    public function execute(History $history,array $previous,$stamp): array
    {
        if (!Library::labelled($this->site) || !Facts::version($this->context['redcap'])) return ['ok'=>false,'status'=>422];
        if (!is_string($stamp) || !preg_match('/^[a-f0-9]{64}$/D',$stamp)) return ['ok'=>false,'status'=>400];
        $archive=new Archive($this->module,$this->site,Archive::PACKET);
        $packets=$archive->recent();
        $plan=$this->plan(true,$packets);
        if ($stamp!==$plan['stamp']) return ['ok'=>false,'status'=>409];
        if (time()-max($plan['last'],$previous[0]['started']??0)<P\COOLDOWN) return ['ok'=>false,'status'=>429];

        $store=$plan['store'];
        $library=$plan['revision']===''?Library::initial($this->site):$store->load($plan['revision']);
        $baseline=$plan['baseline'];
        $prior=null;
        $linked=$plan['index'][$baseline['run_id']??'']??null;
        if ($linked) {
            $original=$archive->load($linked['id']);
            if ($original['runs'][0]['id']!==$baseline['run_id']) throw new \RuntimeException();
            $old=$original['library'];
            if ($old['revision']>0 && $old['revision']<$library['revision']) $prior=$old;
        }

        $env=P\environment($this->module);
        foreach ($plan['policy']+array_intersect_key($this->context,array_flip(['redcap','site','target'])) as $key=>$value) {
            if ($env[$key]!==$value) return ['ok'=>false,'status'=>409];
        }
        $review=Checks::execute($this->module,'all',$this->context);
        // Both scopes describe the same scalar query. Preserve failures as well as successes.
        $db=$review['results']['DB-01']['status'];
        $env['database']=static fn()=>match($db) {
            'Pass'=>true, 'Fail'=>false, default=>throw new \RuntimeException()
        };
        $self=P\snapshot($env+['history'=>$plan['raw']],'self',false,null);
        $full=P\snapshot($env,'all',false,$baseline);
        $full['system_review']=$review['id'];
        $full['sha256']=P\digest($full);

        // Native log events are individually confirmed. Never delete or automatically retry a partial save.
        $history->save($review,$previous);
        $this->profiles->append($self);
        $this->profiles->append($full);
        [, $runs,$retained]=(new EvidenceReader($this->module,$this->site))->select([
            'profile/'.$full['run_id'],'review/'.$review['id'],'self/'.$self['run_id']
        ]);
        if (($retained['id']??'')!==($baseline['run_id']??'') || ($store->recent()[0]['id']??'')!==$plan['revision']) {
            throw new \RuntimeException();
        }
        $packet=Packet::build($library,$runs,$retained,$library['plan']['scope']?:'Automated system verification',
            'All',$prior,($packets[0]['revision']??0)+1,[
                'source'=>'Verify System','baseline_rule'=>$plan['rule'],'captured_utc'=>$runs[0]['started_utc']
            ]);
        $archive->append($packet,$packets[0]['id']??'');
        return ['ok'=>true,'status'=>200,'run'=>$review['id'],'packet'=>$packet['id']];
    }
}
