<?php
// One fictional framework request per process, driven by navigation.py over stdin.
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/host.php';

// PHP CLI does not retain response headers in headers_list().
function header(string $line, bool $replace=true, int $status=0): void
{
    [$name,$value]=explode(':',$line,2);
    $GLOBALS['responseHeaders'][strtolower($name)]=trim($value);
    \header($line,$replace,$status);
}

$responseHeaders=[];
[$url,$fields,$logs,$missing]=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
parse_str(parse_url($url,PHP_URL_QUERY)??'', $query);
$page=$query['page']??'';
check(($query['prefix']??'')==='larissa' &&
    in_array($page,['dashboard','run','profiles','requirements','reports','export'],true),'module URL');
$host=new LarissaExternalModule();
$host->settings=['larissa-environment'=>'DEV','larissa-site-code'=>'TestSite'];
$host->logs=$logs;
[$status,$body]=invoke($missing?null:$host,$page,$fields===null?'GET':'POST',$fields??[],$query,
    ['HTTP_SEC_FETCH_SITE'=>'same-origin']);
if ($page!=='run' || $missing) check(!$host->queries && !$host->writes,'passive navigation');
echo json_encode([$status,$responseHeaders,$body,$host->writes?$host->logs:[]],JSON_THROW_ON_ERROR);
