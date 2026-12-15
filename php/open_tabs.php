<?php
// 2026-12-15 Receives from open_tabs.js the pages opened and closed in the tabs of the standalone application on Windows,
// and adds a line to "tmp\open_tabs.txt" next to the "www" folder:
//     O <id> <tab> <address>      page opened (the ids begin with its date in ms)
//     C <id> <date in ms>         page closed
// BolProcessor.exe creates this file at each start, after reading the previous one to open the tabs again
// (windows-standalone/launcher/open_tabs.h). Nothing is written if the file doesn't exist (older BolProcessor.exe).
http_response_code(204);
if(!isset($_SERVER["BOLPROCESSOR_STANDALONE"]) OR $_SERVER['REQUEST_METHOD'] !== 'POST') die();
if(($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') die();
$file = dirname(rtrim($_SERVER['DOCUMENT_ROOT'],"/\\"))."/tmp/open_tabs.txt";
$id = $_POST['id'] ?? ''; $tab = $_POST['tab'] ?? ''; $url = $_POST['url'] ?? '';
$number = '~^[0-9]{10,16}-[a-z0-9]{1,12}$~D';
if(!is_string($id) OR !preg_match($number,$id) OR !is_file($file)) die();
if(($_POST['what'] ?? '') === 'close') $line = "C ".$id." ".sprintf("%.0f",microtime(TRUE) * 1000);
else {
	if(!is_string($tab) OR !preg_match($number,$tab) OR !is_string($url) OR strlen($url) > 1000) die();
	if(!preg_match('~^/php/[a-z]+\.php(\?(file|path)=[A-Za-z0-9%._!*()\'\~-]+)?$~D',$url)) die();
	$line = "O ".$id." ".$tab." ".$url;
	}
@file_put_contents($file,$line."\n",FILE_APPEND | LOCK_EX);
