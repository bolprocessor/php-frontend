<?php
require_once("_basic_tasks.php");
require_once("_header.php");

$dir = urldecode($_GET['dir']);
$url_this_page = urldecode($_GET['thispage']);

$dircontent = scandir($dir);
foreach($dircontent as $file) {
	$table = explode('.',$file);
	$prefix = $table[0];
	$extension = end($table);
	if($extension == "bpse" OR $prefix == "-se")
		// 2026-12-19 The choice reloads the page of the project in its own tab (window.opener), then closes this list; a new tab only if that page was closed
		echo "<a target=\"_blank\" href=\"".$url_this_page."&newsettings=".urlencode($file)."&newtab=1\" onclick=\"if(window.opener && !window.opener.closed) { window.opener.location.replace(".htmlspecialchars(json_encode($url_this_page."&newsettings=".urlencode($file)),ENT_QUOTES)."); window.close(); return false; }\">".$file."</a><br />";
	}
?>