<?php
namespace ExternalModules {
    if (PHP_SAPI!=='cli') exit;
    abstract class AbstractExternalModule {
        function query($sql,$args) {
            if ($sql!=='SELECT 1'||$args!==[]) throw new \Exception();
            return 1;
        }
    }
}
namespace {
    function db_result($value,$index){return $value;}
    require __DIR__.'/larissa_v0.3.1/Larissa.php';
    $module=new RigbysCloud\Larissa\Larissa();
    define('SUPER_USER',$argv[1]==='admin'?1:0);
    define('REDCAP_VERSION','15.0.12');
    $_SERVER['REQUEST_METHOD']='GET';
    session_save_path(sys_get_temp_dir());
    session_start();
    putenv('LARISSA_EVIDENCE_DIR');
    http_response_code(200);
    ob_start();
    register_shutdown_function(function(){
        global $argv;
        $body=ob_get_clean();
        if ($argv[1]==='admin' ? http_response_code()!==200 || !str_contains($body,'Administrator check passed')
            : http_response_code()!==403 || $body!=='') exit(1);
        echo "Host stub passed ($argv[1])\n";
    });
    require __DIR__.'/larissa_v0.3.1/admin.php';
}
