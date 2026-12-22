<?php
// Offline fixture. Never place this test under the REDCap module directory.
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule {
    if (PHP_SAPI!=='cli') exit;
    final class LarissaExternalModule
    {
        public $pin=null;
        public function getSystemSetting(string $key)
        {
            if ($key!=='larissa-manifest-sha256' || $this->pin==='unavailable') {
                throw new \RuntimeException('SIMULATED_PRIVATE_DETAIL');
            }
            return $this->pin;
        }
    }
}

namespace RigbysCloud\LarissaExternalModule\Profiles {
    use RigbysCloud\LarissaExternalModule\LarissaExternalModule as Module;
    const VERSION='fixture';

    function expect(bool $ok,string $label): void
    {
        if (!$ok) throw new \RuntimeException('Failed integrity test for '.$label);
    }

    function checkOutcome(Module $host,string $status,string $reason): void
    {
        $tests=selfChecks(['host'=>$host],false);
        foreach (['LAR-004','LAR-006'] as $id) {
            [$actual,$evidence]=$tests[$id][7]();
            expect($actual===$status && str_contains($evidence,$reason),$id.' '.$reason);
            expect(!preg_match('/[a-f0-9]{64}|PRIVATE_DETAIL/i',$evidence),'evidence redaction');
        }
    }

    $tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'larissa-integrity-'.bin2hex(random_bytes(12));
    mkdir($tmp,0700);
    $env='LARISSA_MANIFEST_SHA256';
    $old=getenv($env);
    $host=new Module();
    try {
        mkdir($tmp.'/profiles',0700);
        copy(__DIR__.'/../profiles/SelfCheck.php',$tmp.'/profiles/SelfCheck.php');
        require $tmp.'/profiles/SelfCheck.php';
        $files=[];
        foreach (RELEASE_FILES as $name) {
            $path=$tmp.'/'.$name;
            if (!is_dir(dirname($path))) mkdir(dirname($path),0700);
            if (!is_file($path)) file_put_contents($path,'Synthetic payload '.$name);
            $files[$name]=hash_file('sha256',$path);
        }
        $manifest=json_encode(['version'=>VERSION,'files'=>$files],JSON_THROW_ON_ERROR);
        file_put_contents($tmp.'/manifest.json',$manifest);
        $pin=hash('sha256',$manifest);
        $other=hash('sha256','another release');
        putenv($env);
        checkOutcome($host,'Not Verified','Independent digest absent');
        $host->pin=' '.strtoupper($pin).' ';
        checkOutcome($host,'Pass','pinned by module setting');
        $host->pin=$other;
        checkOutcome($host,'Fail','differs from module setting');
        $host->pin=$pin;
        putenv($env.'='.$other);
        checkOutcome($host,'Fail','conflict');
        putenv($env.'=0');
        checkOutcome($host,'Fail','Malformed server');
        putenv($env.'='.$pin);
        checkOutcome($host,'Pass','pinned by server and module setting');
        $host->pin=null;
        checkOutcome($host,'Pass','pinned by server');
        expect(integrity(RELEASE_FILES,true)[0]==='Pass','existing signature');
        $host->pin=$other;
        checkOutcome($host,'Fail','conflict');
        foreach (['0','   ','SIMULATED_PRIVATE_DETAIL',[$pin]] as $bad) {
            $host->pin=$bad;
            checkOutcome($host,'Fail','Malformed module setting');
        }
        $host->pin='unavailable';
        checkOutcome($host,'Not Verified','configuration unavailable');
        $host->pin=null;
        expect(localFile('../README.md')===null && localFile('lib\\Facts.php')===null,'allowlist');
        expect(integrity([],true)[0]==='Fail','empty scope');
        file_put_contents($tmp.'/lib/Facts.php','altered');
        checkOutcome($host,'Fail','Mismatch in lib/Facts.php');
        file_put_contents($tmp.'/lib/Facts.php','Synthetic payload lib/Facts.php');
        if (DIRECTORY_SEPARATOR==='/' && function_exists('symlink')) {
            rename($tmp.'/lib',$tmp.'/original');
            symlink($tmp.'/original',$tmp.'/lib');
            expect(localFile('lib/Facts.php')===null,'nested symlink');
            unlink($tmp.'/lib');
            rename($tmp.'/original',$tmp.'/lib');
            rename($tmp.'/lib/Facts.php',$tmp.'/copy');
            symlink($tmp.'/copy',$tmp.'/lib/Facts.php');
            checkOutcome($host,'Fail','Mismatch in lib/Facts.php');
            unlink($tmp.'/lib/Facts.php');
            rename($tmp.'/copy',$tmp.'/lib/Facts.php');
        }
        checkOutcome($host,'Pass','pinned by server');
        putenv($env);
        file_put_contents($tmp.'/manifest.json',str_replace($files['README.md'],'broken',$manifest));
        checkOutcome($host,'Fail','Invalid release file digest');
        file_put_contents($tmp.'/manifest.json','{}');
        checkOutcome($host,'Fail','Invalid release manifest');
        unlink($tmp.'/manifest.json');
        checkOutcome($host,'Not Verified','Manifest missing');
        $host->pin=$pin;
        checkOutcome($host,'Fail','Manifest missing');
        echo "Integrity source, scope, disclosure, corruption and path checks passed.\n";
    } finally {
        putenv($old===false?$env:$env.'='.$old);
        $paths=new \RecursiveDirectoryIterator($tmp,\FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($paths,\RecursiveIteratorIterator::CHILD_FIRST) as $path) {
            if ($path->isLink() || $path->isFile()) unlink($path->getPathname());
            else rmdir($path->getPathname());
        }
        rmdir($tmp);
    }
}
