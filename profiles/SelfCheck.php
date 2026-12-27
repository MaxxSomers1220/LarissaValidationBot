<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;

use RigbysCloud\LarissaExternalModule\LarissaExternalModule as Module;

// Never take a path from a request or manifest.
const RELEASE_FILES = [
    'requirements.php', 'reports.php', 'docs/validation-model.md',
    'validation/Archive.php', 'validation/EvidenceReader.php', 'validation/Export.php',
    'validation/Library.php', 'validation/LocalEvidence.php', 'validation/Packet.php', 'validation/Portal.php',
    'validation/Review.php','validation/Printer.php', 'validation/Workspace.php', 'validation/examples.json',
    'validation/print.css', 'validation/workspace.css',
    'docs/methodology.md','lib/Evidence.php','lib/Download.php',
    'config.json','LarissaExternalModule.php','README.md','dashboard.php','run.php','export.php',
    'assets/larissa.css','assets/larissa.js','lib/Checks.php','lib/Facts.php','lib/Controller.php','lib/SiteSetup.php','lib/SystemVerification.php','lib/Dashboard.php',
    'lib/History.php','lib/Legacy.php','lib/Report.php','lib/Review.php','profiles.php',
    'profiles/Console.php','profiles/Library.php','profiles/Report.php','profiles/Runs.php',
    'profiles/Store.php','profiles/SelfCheck.php',
    'profiles/Branching.php','profiles/Framework.php','profiles/Functions.php'
];

const LIBRARY_FILES = ['lib/Checks.php','lib/Evidence.php','lib/Facts.php','profiles/Library.php','profiles/Runs.php','profiles/SelfCheck.php',
    'profiles/Branching.php','profiles/Framework.php','profiles/Functions.php','profiles/Report.php','profiles/Store.php'];

function localFile(string $name): ?string
{
    if (!in_array($name,RELEASE_FILES,true) && $name!=='manifest.json') return null;
    // The manifest always uses slashes. Resolve each component using the host's separator.
    $path=realpath(dirname(__DIR__));
    if ($path===false) return null;
    foreach (explode('/',$name) as $part) {
        $path.=DIRECTORY_SEPARATOR.$part;
        clearstatcache(true,$path);
        if (@is_link($path) || @realpath($path)!==$path) return null;
    }
    if (!is_file($path)) return null;
    $bytes=@file_get_contents($path,false,null,0,524289);
    return is_string($bytes) && strlen($bytes)<=524288 ? $bytes : null;
}

/** Missing values are optional. A supplied malformed value must never silently select another source. */
function readPin($value): ?string
{
    if ($value===null || $value===false || $value==='') return null;
    if (!is_string($value) || !preg_match('/\A[a-fA-F0-9]{64}\z/',trim($value," \t\r\n"))) {
        throw new \UnexpectedValueException();
    }
    return strtolower(trim($value," \t\r\n"));
}

function integrity(array $names,bool $complete,?Module $host=null): array
{
    $scope=$complete?RELEASE_FILES:LIBRARY_FILES;
    if (count($names)!==count($scope) || array_diff($scope,$names)) return ['Fail','Unexpected verification scope'];
    try {
        $server=readPin(getenv('LARISSA_MANIFEST_SHA256'));
    } catch (\UnexpectedValueException) {
        return ['Fail','Malformed server digest'];
    } catch (\Throwable) {
        return ['Not Verified','Server digest configuration unavailable'];
    }
    try {
        $value=$host?->getSystemSetting('larissa-manifest-sha256');
    } catch (\Throwable) {
        return ['Not Verified','Module digest configuration unavailable'];
    }
    try {
        $local=readPin($value);
    } catch (\UnexpectedValueException) {
        return ['Fail','Malformed module setting digest'];
    }
    if ($server!==null && $local!==null && !hash_equals($server,$local)) {
        return ['Fail','Server and module setting digests conflict'];
    }
    $pin=$server??$local;
    $source=$server!==null ? ($local!==null?'server and module setting':'server') : 'module setting';
    $raw=localFile('manifest.json');
    if ($raw===null) return [$pin===null?'Not Verified':'Fail','Manifest missing or unreadable'];
    $manifest=json_decode($raw,true);
    if (($manifest['version']??null)!==VERSION || !is_array($manifest['files']??null) ||
        count($manifest['files'])!==count(RELEASE_FILES) || array_diff(RELEASE_FILES,array_keys($manifest['files']))) {
        return ['Fail','Invalid release manifest'];
    }
    foreach ($manifest['files'] as $hash) {
        if (!is_string($hash) || !preg_match('/\A[a-f0-9]{64}\z/',$hash)) return ['Fail','Invalid release file digest'];
    }
    if ($pin!==null && !hash_equals($pin,hash('sha256',$raw))) return ['Fail','Manifest differs from '.$source.' digest'];
    foreach ($scope as $name) {
        $bytes=localFile($name);
        if ($bytes===null || hash('sha256',$bytes)!==$manifest['files'][$name]) return ['Fail','Mismatch in '.$name];
    }
    if ($pin===null) return ['Not Verified','Bundled hashes agree. Independent digest absent'];
    return ['Pass',count($scope).' files match manifest pinned by '.$source];
}

function selfChecks(array $env,bool $mock): array
{
    $host=$env['host']??null;
    $runs=$env['history']??[];
    $test=fn($ok,$yes,$no)=>[$ok?'Pass':'Fail',$ok?$yes:$no];
    $unknown=['Not Verified','Requires live host'];
    $specs=[
        ['Installed version','Compare entry class, library and folder','Matching release','One web node only',
            fn()=>$mock?$unknown:$test(Module::VERSION===VERSION && $host->getModuleDirectoryName()==='larissa_v'.VERSION,VERSION,'Release mismatch')],
        ['Host compatibility','Compare minimum versions and framework methods','REDCap 17.3.5+, PHP 8+, required interface','Confirm framework 17 in Control Center',
            function() use ($mock,$unknown,$host,$env,$test) {
                if ($mock || !preg_match('/^\d+\.\d+\.\d+$/D',$env['redcap']??'')) return $unknown;
                $ok=version_compare($env['redcap'],'17.3.5','>=') && PHP_VERSION_ID>=80000;
                foreach (['getUrl','getCSRFToken','isSuperUser','queryLogs','log','isAuthenticated'] as $method) {
                    $ok=$ok && is_callable([$host,$method]);
                }
                return $test($ok,'Declared minimums and callability met','Host prerequisite missing');
            }],
        ['Required files','Check fixed package inventory','All payload files readable','Extra files are checked offline',
            function() use ($test) {
                foreach (RELEASE_FILES as $name) if (!localFile($name)) return ['Fail','Missing or unreadable '.$name];
                return ['Pass',count(RELEASE_FILES).' payload files readable'];
            }],
        ['Release integrity','Compare SHA-256 with pinned manifest','All listed files match','Trust depends on an independently supplied digest and authorized settings access',fn()=>integrity(RELEASE_FILES,true,$host)],
        ['Configuration','Read module metadata','Expected namespace, framework, dashboard and protected routes','Static checks only',
            function() use ($test) {
                $cfg=json_decode(localFile('config.json')??'',true);
                $valid=($cfg['namespace']??null)==='RigbysCloud\\LarissaExternalModule' &&
                    ($cfg['framework-version']??null)===17 && ($cfg['links']['control-center'][0]['url']??null)==='dashboard.php'
                    && !array_intersect(['no-auth-pages','no-auth-ajax-actions','no-csrf-pages'],array_keys($cfg));
                return $test($valid,'Expected metadata present','Review config.json');
            }],
        ['Check library integrity','Verify definition, observation and comparison sources','All library sources match pinned manifest','Does not prove check correctness',
            fn()=>integrity(LIBRARY_FILES,false,$host)],
        ['Evidence access','Read recent profiles for this site','Successful history query','If storage fails the page returns 503 before execution',
            fn()=>['Pass',count($runs).' previous snapshots loaded']],
        ['Historical checksums','Recompute profile digests for this site','All loaded digests agree','Recent window only. No deletion detection',
            function() use ($runs) {
                if (!$runs) return ['Not Verified','No prior snapshots'];
                foreach ($runs as $run) if (digest($run)!==$run['sha256']) return ['Fail','Digest mismatch'];
                return ['Pass',count($runs).' digests verified'];
            }],
        ['Administrator context','Recheck framework access guard','Authenticated system administrator','Test negative paths separately',
            fn()=>$mock?$unknown:$test($host->larissaHasAccess(),'Current context accepted','Access denied')],
        ['Report rendering','Render synthetic evidence in memory','Marker in JSON, CSV and HTML','Download and print require manual checks',
            function() {
                $sample=['environment'=>'Mock','scenario'=>'Synthetic','profile'=>'Test','executed'=>gmdate('c'),
                    'results'=>[['id'=>'LAR-PROBE','name'=>'Probe','status'=>'Warning','actual'=>'Synthetic','comparison'=>'No baseline','previous'=>'None']]];
                foreach (['json','html','csv'] as $format) if (!str_contains(report($sample,$format),'LAR-PROBE')) return ['Fail','Missing marker'];
                return ['Pass','Three formats rendered'];
            }]
    ];
    $out=[];
    foreach ($specs as $i=>[$name,$method,$expected,$limit,$check]) {
        $out[sprintf('LAR-%03d',$i+1)]=[null,$name,'Self-verification','Verify '.$name,$method,$expected,$limit,$check];
    }
    return $out;
}
