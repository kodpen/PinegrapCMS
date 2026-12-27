<?php
define('PG_TEST_RUNNER',1); require __DIR__.'/shop1/tools/sandbox_router.php';
$root=realpath(__DIR__.'/shop1');$path=(string)parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(strpos($path,'/shop1/')!==0){http_response_code(404);exit('outside');}
$r=sandbox_router_route($root,substr($path,6));
if($r==='static')return false; if($r==='forbidden'){http_response_code(403);exit('Forbidden');}
$_SERVER['SCRIPT_NAME']=$_SERVER['PHP_SELF']='/shop1/pinegrap/router.php';$_SERVER['SCRIPT_FILENAME']=$root.'/pinegrap/router.php';chdir($root.'/pinegrap');require $root.'/pinegrap/router.php';
