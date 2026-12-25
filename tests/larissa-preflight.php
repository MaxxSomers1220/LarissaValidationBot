<?php
/**
 * Offline package check for the administrator-only validation module.
 * Run OUTSIDE the web root, with the same PHP version as the test web server.
 * php larissa-preflight.php /staging/larissa_v0.4.1 [REDCAP_VERSION]
 * Supply the installed x.y.z release only when known. This does not set policy.
 *
 * Reads local files only. Never includes, executes or modifies the module.
 * 0 = no automated findings, 1 = manual review, 2 = stop or incomplete check.
 * Passing this check cannot demonstrate authorization, read-only behavior or
 * REDCap integration. Run the REDCap scanner and functional tests separately.
 * Reference: https://github.com/vanderbilt-redcap/external-module-framework-docs
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (PHP_VERSION_ID < 80000 || !function_exists('token_get_all')) {
    fwrite(STDERR, "Requires PHP CLI 8+ with tokenizer.\n"); exit(2);
}
const MAX_SIZE = 4194304;
$stops = $reviews = $parsed = $visited = 0;
function flagIssue(string $message, bool $stop = true): void {
    global $stops, $reviews;
    if ($stop) { ++$stops; } else { ++$reviews; }
    echo ($stop ? '[HOLD] ' : '[REVIEW] '), $message, PHP_EOL;
}
function label(string $value): string {
    return substr((string)preg_replace('/[^a-zA-Z0-9_ .\\/-]/', '?', $value), 0, 200);
}
function stringField($field): bool { return is_string($field) && trim($field) !== ''; }
function finishCheck(): void {
    global $stops, $reviews, $parsed;
    echo "\n$parsed PHP files parsed, $stops holds, $reviews review items.\n";
    echo "Manual checks remain. Run REDCap Module Security Scanning. Verify server-side\n",
         "admin checks on the dashboard, execution, history and each export. Confirm\n",
         "CSRF protection, no research access, and redaction in stored and exported results.\n";
    exit($stops ? 2 : ($reviews ? 1 : 0));
}
function sourceText(string $file, string $relative): ?string {
    $size = @filesize($file);
    if (!is_file($file) || is_link($file) || $size === false || $size > MAX_SIZE ||
        ($data = @file_get_contents($file, false, null, 0, MAX_SIZE + 1)) === false ||
        strlen($data) > MAX_SIZE) {
        flagIssue("Unreadable, linked, missing or over 4 MiB. Check " . label($relative));
        return null;
    }
    return $data;
}
$arg = $argv[1] ?? '';
$redcapVersion = $argv[2] ?? null;
if ($argc < 2 || $argc > 3 || $arg === '' || str_contains($arg, '://') ||
    ($redcapVersion !== null && !preg_match('/^[0-9]{1,3}[.][0-9]{1,3}[.][0-9]{1,4}$/D', $redcapVersion)) ||
    is_link(rtrim($arg, '/\\')) || !($root = realpath($arg)) || !is_dir($root) ||
    $root === dirname($root)) {
    fwrite(STDERR, "Run php larissa-preflight.php /staging/larissa_v0.4.1 [REDCAP_VERSION]\nSupply one local extracted module folder and optionally the installed x.y.z version.\n");
    exit(2);
}
$folder = basename($root);
echo "REDCap Validation and Verification preflight | REDCap ", $redcapVersion ?? 'unknown', " | PHP CLI ", PHP_VERSION, "\nFolder ", label($folder), "\n";
if ($redcapVersion === null) {
    echo "[SKIPPED] REDCap version comparison. Check the installed version against config.json before activation.\n";
}
if (!preg_match('/^.+_v[0-9]+\\.[0-9]+(?:\\.[0-9]+)?$/D', $folder)) {
    flagIssue('Use a versioned folder such as larissa_v0.4.1 immediately under modules/.');
}
if (str_starts_with(__FILE__, $root.DIRECTORY_SEPARATOR)) {
    flagIssue('Move this checker outside the module and the web root.');
}
$raw = sourceText($root.'/config.json', 'config.json at the module root');
if ($raw === null) { echo "Check for a nested ZIP wrapper directory.\n"; finishCheck(); }
try { $cfg = json_decode($raw, false, 64, JSON_THROW_ON_ERROR); }
catch (JsonException $e) { flagIssue('Invalid config.json. Check JSON syntax and UTF-8 encoding.'); finishCheck(); }
if (!is_object($cfg)) { flagIssue('config.json must contain a JSON object.'); finishCheck(); }
foreach (['name','description'] as $key) {
    if (!stringField($cfg->$key ?? null) && !stringField($cfg->{'tt_'.$key} ?? null)) {
        flagIssue("Missing $key.");
    }
}
if (!is_array($cfg->authors ?? null) || !$cfg->authors) { flagIssue('Provide an authors array with a contact.'); }
else foreach ($cfg->authors as $author) {
    foreach (['name','email','institution'] as $key) {
        if (!stringField($author->$key ?? null)) { flagIssue("Check author $key.", false); break; }
    }
}
$fw = $cfg->{'framework-version'} ?? null;
if (!is_int($fw) || $fw < 1 || $fw > 17) { flagIssue('Expected an integer framework-version from 1 through 17.'); }
else {
    echo "Framework $fw\n";
    if ($fw >= 12 && property_exists($cfg, 'permissions')) { flagIssue('Remove permissions for framework 12+. Review automatic redcap_ hooks.'); }
    if ($fw < 12) { flagIssue('Review legacy hook permissions and CSRF support before enabling.', false); }
    if ($fw >= 16 && is_dir($root.'/vendor/twig/twig')) { flagIssue('Remove the bundled Twig dependency for framework 16+.'); }
}
$compat = $cfg->compatibility ?? new stdClass();
if (!is_object($compat)) { flagIssue('Expected a compatibility object.'); }
else foreach (['redcap'=>$redcapVersion,'php'=>PHP_VERSION] as $what=>$version) {
    foreach (['min'=>'<','max'=>'>'] as $side=>$op) {
        $key = "$what-version-$side";
        $bound = $compat->$key ?? '';
        if ($bound === '') { continue; }
        if (!is_string($bound) || !preg_match('/^\\d+([.]\\d+){1,2}$/D',$bound)) { flagIssue("Review compatibility.$key.",false); }
        elseif ($version !== null && version_compare($version,$bound,$op)) { flagIssue("$what $version falls outside compatibility.$key ($bound)."); }
    }
}
// These are local pilot restrictions. REDCap itself permits broader use cases.
foreach (['no-auth-pages','no-auth-ajax-actions','no-csrf-pages','enable-user-queries'] as $key) {
    if (!empty($cfg->$key)) { flagIssue("Unexpected for this admin-only pilot: $key."); }
}
foreach (['api-actions','crons','project-settings','enable-email-hook-in-system-contexts'] as $key) {
    if (!empty($cfg->$key)) { flagIssue("Review scope for $key before enabling.",false); }
}
$links = $cfg->links ?? null;
$cc = $links->{'control-center'} ?? null;
if (!empty($links->project)) { flagIssue('Review project links for this Control Center pilot.',false); }
if (!is_array($cc) || !$cc) { flagIssue('No links.control-center array with a dashboard link.',false); }
else foreach ($cc as $link) {
    $url = $link->url ?? '';
    if (!stringField($url)) { flagIssue('A Control Center link needs a URL.'); continue; }
    if (preg_match('/[?&]NOAUTH(?:[=&]|$)/i',$url)) { flagIssue('Remove NOAUTH from administrator links.'); }
    $page = preg_split('/[?#]/',$url,2)[0];
    if (!preg_match('~^[a-zA-Z0-9_./-]+[.]php$~D',$page) || $page[0] === '/' || in_array('..', explode('/',$page),true)) {
        flagIssue('Verify that the Control Center link is a local module page.',false); continue;
    }
    $dest = realpath($root.'/'.$page);
    if (!$dest || !str_starts_with($dest,$root.DIRECTORY_SEPARATOR) || !is_file($dest)) {
        flagIssue('Missing or out-of-folder Control Center page '.label($page));
    }
}
$ns = $cfg->namespace ?? null;
$valid = is_string($ns) && str_contains($ns,'\\');
if ($valid) { foreach (explode('\\',$ns) as $part) { if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$part)) { $valid = false; break; } } }
if (!$valid) { flagIssue('Expected a PHP namespace with at least two components.'); finishCheck(); }
$class = substr($ns, strrpos($ns,'\\')+1);
$main = $class.'.php';
if (!is_file($root.'/'.$main)) { flagIssue("Expected $main next to config.json, including matching case."); }
$foundMain = false;
try {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($files as $item) {
        if (++$visited > 5000 || $files->getDepth() > 32) { flagIssue('Package exceeds the local file count or depth limit. Review separately.'); break; }
        $path = $item->getPathname();
        $rel = str_replace(DIRECTORY_SEPARATOR,'/',substr($path,strlen($root)+1));
        $safe = label($rel);
        if ($item->isLink()) { flagIssue("Exclude symlink $safe"); continue; }
        if (preg_match('~(^|/)(?:[.]git|[.]env(?:[.].+)?|node_modules|[.]svn|[.]DS_Store|__MACOSX)$|[.](?:pem|key|sql|bak|log|zip)$~iD',$rel)) {
            flagIssue("Remove or review deployment artifact $safe"); continue;
        }
        if ($item->isDir()) { continue; }
        if (!$item->isFile()) { flagIssue("Exclude non-regular file $safe"); continue; }
        if (!preg_match('/[.](?:php[0-9]?|phtml|inc)$/iD',$rel)) { continue; }
        $src = sourceText($path,$rel);
        if ($src === null) { continue; }
        try { $tokens = token_get_all($src, TOKEN_PARSE); }
        catch (Throwable $e) { flagIssue("PHP parse error in $safe at line ".$e->getLine()); continue; }
        ++$parsed;
        if ($rel !== $main) { continue; }
        $foundMain = true;
        $words = [];
        foreach ($tokens as $token) {
            if (is_string($token)) { $words[] = $token; }
            elseif (!in_array($token[0],[T_COMMENT,T_DOC_COMMENT,T_WHITESPACE,T_INLINE_HTML,T_ENCAPSED_AND_WHITESPACE,T_CONSTANT_ENCAPSED_STRING],true)) { $words[] = $token[1]; }
        }
        $code = implode(' ',$words);
        if (!preg_match('~\\bnamespace '.preg_quote($ns,'~').' [;{]~',$code)) { flagIssue("PHP namespace in $main must match config.json."); }
        if (!preg_match('~\\bclass '.preg_quote($class,'~').' extends ([^ ]+)~',$code,$match)) { flagIssue("Expected class $class with a base class in $main."); }
        elseif (!in_array(ltrim($match[1],'\\'),['ExternalModules\\AbstractExternalModule','AbstractExternalModule'],true)) {
            flagIssue('Confirm the parent resolves to ExternalModules\\AbstractExternalModule.',false);
        } elseif ($match[1] === 'AbstractExternalModule' && !str_contains($code,'use ExternalModules\\AbstractExternalModule ') && !str_contains($code,'use \\ExternalModules\\AbstractExternalModule ')) {
            flagIssue('Check the import for AbstractExternalModule.',false);
        }
        preg_match_all('/\\bfunction (?:& )?(redcap_[A-Za-z0-9_]+) \\(/i',$code,$matches);
        $hooks = array_unique(array_map('strtolower',$matches[1]));
        if ($hooks) { echo "Declared hooks: ",implode(', ',$hooks),"\n"; }
        if (in_array('redcap_module_ajax',$hooks,true) && empty($cfg->{'auth-ajax-actions'})) { flagIssue('Declare the allowed authenticated AJAX actions in config.json.'); }
        if (array_diff($hooks,['redcap_module_ajax','redcap_module_link_check_display'])) { flagIssue('Review automatic hooks. Opening a project or loading a page should never start a run.',false); }
    }
} catch (Throwable $e) { flagIssue('Could not finish reading the module tree. Check permissions.'); }
if (!$foundMain && is_file($root.'/'.$main)) { flagIssue("Could not inspect $main. Check the exact filename case and syntax."); }
finishCheck();
