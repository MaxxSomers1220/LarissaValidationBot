<?php
namespace RigbysCloud\Larissa;

if (!isset($module) || !$module instanceof Larissa || !defined('SUPER_USER') || (string)SUPER_USER !== '1') {
    http_response_code(403);
    exit;
}
require_once __DIR__.'/Console.php';
dashboard(environment($module),false,getenv('LARISSA_EVIDENCE_DIR')?:'');
