<?php
declare(strict_types=1);
namespace RigbysCloud\LarissaExternalModule;

require_once __DIR__.'/lib/Controller.php';
Controller::dispatch($module ?? null, 'requirements');
