<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

if (!isset($module) || !($module instanceof LarissaExternalModule)) {
    if (!headers_sent()) { http_response_code(403); }
    return;
}
$module->larissaPage('requirements');
