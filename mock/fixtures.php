<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;
const SCENARIOS=['Healthy','Misconfigured','Failed upgrade'];
function fixture(string $name): array
{
    if (!in_array($name,SCENARIOS,true)) throw new \InvalidArgumentException();
    $failed=$name==='Failed upgrade';
    $bad=$name==='Misconfigured';
    return ['services'=>['api'=>'Enabled','survey'=>'Enabled'],'required'=>['curl'],'scenario'=>$name,'redcap'=>$failed?'15.1.3':'15.0.12','php'=>'8.3.8','database'=>fn()=>!$failed,
        'timezone'=>'UTC','https'=>$bad?'off':'on','api'=>!$failed,'survey'=>true,'auth'=>'ldap',
        'cookie'=>!$bad,'httpOnly'=>!$bad,'framework'=>true,'display_errors'=>$bad,'curl'=>!$failed]
        +DIRECTIVES+array_fill_keys(EXTENSIONS,true);
}
