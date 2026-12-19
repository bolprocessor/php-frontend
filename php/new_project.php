<?php
// 2026-12-19 Creates a new grammar, data, tonality, Csound or SuperCollider resource file from its template, as index.php does, and opens its page. Called by the buttons of new_project_button() on grammar.php, data.php, tonality.php, csound.php and supercollider.php
require_once("_basic_tasks.php");
$type = isset($_GET['type']) ? $_GET['type'] : '';
$mode = (isset($_GET['mode']) AND $_GET['mode'] == "extension") ? "extension" : "prefix";
$folder = isset($_GET['folder']) ? trim($_GET['folder']) : '';
$name = isset($_GET['name']) ? trim($_GET['name']) : '';
$error = '';
$resource_kinds = array("to" => "tonality","cs" => "csound","sc" => "supercollider");
if($type == "sc") $mode = "prefix"; // No ".bpsc" form
$resource_kind = isset($resource_kinds[$type]) ? $resource_kinds[$type] : '';
if($type <> "gr" AND $type <> "da" AND $resource_kind == '') $error = "Unknown type of file";
else if($name == '') $error = "No name was given";
else if($resource_kind <> '') $dir = rtrim(resource_dirs($resource_kind)['my'],"/\\"); // 2026-12-19 Tonality and Csound resources: always in the user's folder ("..._private"), as from index.php
else if($folder == '' OR is_integer(strpos($folder,"..")) OR $folder[0] == '/' OR $folder[0] == '\\' OR is_integer(strpos($folder,":"))) $error = "Incorrect folder";
else {
	$dir = $bp_application_path.str_replace('/',SLASH,$folder);
	if(!is_dir($dir)) $error = "This folder doesn't exist: ".$folder;
	}
if($error == '') {
	$filename = good_name($type,$name,$mode);
	$path = $dir.SLASH.$filename;
	if(file_exists($path) OR ($resource_kind <> '' AND file_exists(resource_dirs($resource_kind)['fixed'].$filename))) $error = "This file already exists: ".$filename;
	else {
		if($type == "cs") // JSON with default values, as index.php
			$content = csound_data_to_json($top_header."\n// Csound resource file saved as \"".$filename."\". Date: ".gmdate('Y-m-d H:i:s')." GMT",cs_new_data());
		else if($type == "sc") { // As index.php: format of a '-cs' file, naming the file of SynthDefs with the same name (not created), no Csound tables
			$data = cs_new_data();
			$data["orchestra"] = preg_replace('/^-sc\./','',$filename).".scd";
			$data["tables"] = array();
			$content = csound_data_to_json($top_header."\n// SuperCollider resource file saved as \"".$filename."\". Date: ".gmdate('Y-m-d H:i:s')." GMT",$data);
			}
		else {
			$templates = array("gr" => "grammar_template","da" => "data_template","to" => "tonality_template");
			$content = @file_get_contents($templates[$type])."\n";
			}
		if(@file_put_contents($path,$content) === FALSE) $error = "Unable to create ".$filename;
		else {
			@chmod($path,$permissions);
			// _basic_tasks.php has already written HTML, so the page is opened by a script rather than a Location header
			$pages = array("gr" => "grammar","da" => "data","to" => "tonality","cs" => "csound","sc" => "supercollider");
			$page_folder = ($resource_kind <> '') ? resource_dirs($resource_kind)['my_name'] : str_replace('/',SLASH,$folder);
			$page = $pages[$type].".php?file=".urlencode($page_folder.SLASH.$filename);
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
