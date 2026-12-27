<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

use RigbysCloud\LarissaExternalModule\Validation\Library;

/** Initial labels belong only to this module. Never infer identity from a request or a project. */
final class SiteSetup
{
    private function __construct(private array $before, private string $stage, private string $alias) {}

    private static function labels(string $site): array
    {
        [$stage,$alias]=array_pad(explode(' / ',$site,2),2,'');
        return [$stage===Facts::UNLABELLED?'':$stage,$alias];
    }

    /** A suggestion has no effect until a protected form is submitted. */
    public static function suggestion(string $site): array
    {
        [$stage,$alias]=self::labels($site);
        return ['stage'=>$stage,'alias'=>$alias!==''?$alias:'Site-'.bin2hex(random_bytes(5)),
            'fixed_alias'=>$alias!==''];
    }

    public static function requested(array $context,array $input): self
    {
        [$stage,$alias]=self::labels($context['site']);
        $chosen=$input['larissa_stage']??null;
        $code=$input['larissa_alias']??null;
        if (Library::labelled($context['site']) || !is_string($chosen) || !is_string($code)
            || ($stage!=='' && $stage!==$chosen) || ($alias!=='' && $alias!==$code)
            || !in_array($chosen,Facts::STAGES,true) || !Library::labelled($chosen.' / '.$code)) {
            throw new \UnexpectedValueException();
        }
        return new self($context,$chosen,$code);
    }

    public function context(): array
    {
        return array_replace($this->before,['site'=>$this->stage.' / '.$this->alias]);
    }

    /** Only fill blanks. A partial save is left visible for safe recovery on the next visit. */
    public function save(LarissaExternalModule $module): void
    {
        if (Review::context($module)!==$this->before) throw new \RuntimeException();
        [$stage,$alias]=self::labels($this->before['site']);
        if ($stage==='') {
            $module->setSystemSetting('larissa-environment',$this->stage);
            if (self::labels(Facts::policy($module)['site'])!==[$this->stage,$alias]) throw new \RuntimeException();
        }
        if ($alias==='') $module->setSystemSetting('larissa-site-code',$this->alias);
        if (Review::context($module)!==$this->context()) throw new \RuntimeException();
    }
}
