<?php
$c=file_get_contents(__DIR__.'/sb/pinegrap/data/config.php');preg_match_all("/define\('(DB_\w+)', '([^']*)'/",$c,$m);$d=array_combine($m[1],$m[2]);
$q=new mysqli($d['DB_HOST'],$d['DB_USERNAME'],$d['DB_PASSWORD'],$d['DB_DATABASE']);if($q->connect_error)die($q->connect_error);
$r=$q->query($argv[1]);if($r===false)die($q->error);if($r===true)die("ok\n");while($x=$r->fetch_row())echo implode(' | ',$x),"\n";
