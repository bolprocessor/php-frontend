<?php
// 2026-12-19 Creates a new grammar or data file from its template, as index.php does, and opens its page. Called by CREATE A NEW PAGE (new_project_button()) of grammar.php and data.php
require_once("_basic_tasks.php");
$type = isset($_GET['type']) ? $_GET['type'] : '';
$mode = (isset($_GET['mode']) AND $_GET['mode'] == "extension") ? "extension" : "prefix";
$folder = isset($_GET['folder']) ? trim($_GET['folder']) : '';
$name = isset($_GET['name']) ? trim($_GET['name']) : '';
$error = '';
if($type <> "gr" AND $type <> "da") $error = "Unknown type of file";
else if($name == '') $error = "No name was given";
else if($folder == '' OR is_integer(strpos($folder,"..")) OR $folder[0] == '/' OR $folder[0] == '\\' OR is_integer(strpos($folder,":"))) $error = "Incorrect folder";
else {
	$dir = $bp_application_path.str_replace('/',SLASH,$folder);
	if(!is_dir($dir)) $error = "This folder doesn't exist: ".$folder;
	}
if($error == '') {
	$filename = good_name($type,$name,$mode);
	$path = $dir.SLASH.$filename;
	if(file_exists($path)) $error = "This file already exists: ".$filename;
	else {
		$template_content = @file_get_contents($type == "gr" ? "grammar_template" : "data_template");
		if(@file_put_contents($path,$template_content."\n") === FALSE) $error = "Unable to create ".$filename;
		else {
			@chmod($path,$permissions);
			// _basic_tasks.php has already written HTML, so the page is opened by a script rather than a Location header
			$page = ($type == "gr" ? "grammar" : "data").".php?file=".urlencode(str_replace('/',SLASH,$folder).SLASH.$filename);
			echo "<script>window.location.replace(".json_encode($page).");</script></body></html>";
			exit;
			}
		}
	}
$this_title = "New project";
require_once("_header.php");
echo "<p><span class=\"red-text\">".htmlspecialchars($error)."</span></p>";
echo "<p><button type=\"button\" class=\"edit\" onclick=\"window.close();\">CLOSE THIS TAB</button></p>";
echo "</body></html>";
