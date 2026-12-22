<?php
namespace RigbysCloud\LarissaExternalModule\Profiles;
if (PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR'],['127.0.0.1','::1'],true)) exit;
session_save_path(sys_get_temp_dir());
session_start();
require_once __DIR__.'/../profiles/Console.php';
require_once __DIR__.'/fixtures.php';
require_once __DIR__.'/Storage.php';
$dir=dirname(__DIR__).'/mock-data';
if (!is_dir($dir)) mkdir($dir,0700);
$name=$_POST['scenario']??'Healthy';
dashboard(fixture(in_array($name,SCENARIOS,true)?$name:'Healthy'),true,new FileRepository($dir));
