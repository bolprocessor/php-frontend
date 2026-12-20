<?php
// 2026-12-20 TouchOSC layout of a project (see _touchosc.php), made from its interaction file and glossary, downloaded as NAME.tosc,
// or (GET 'format' = 'ostc') Open Stage Control session (see _openstagecontrol.php), downloaded as NAME_OpenStageControl.json
// GET 'in' (path of the '-in' file), 'gl' (path of the '-gl' file, optional), 'name' (name of the grammar or data).
// From a terminal, the layouts without interaction file:
//   "php touchosc_layout.php --generic FILE" (osc_resources/BP_TouchOSC_controller.tosc)
//   "php touchosc_layout.php --generic-ostc FILE" (osc_resources/BP_OpenStageControl_controller.json)
if(PHP_SAPI == "cli") {
	require_once("_openstagecontrol.php");
	$option = $argv[1] ?? '';
	if(($option <> "--generic" AND $option <> "--generic-ostc") OR ($argv[2] ?? '') == '') {
		fwrite(STDERR,"Usage: php touchosc_layout.php --generic|--generic-ostc FILE\n");
		exit(1);
		}
	$title = "Bol Processor — OSC input (send to port 7401 of the computer)";
	if($option == "--generic") file_put_contents($argv[2],tosc_layout_file(tosc_generic_layout(),$title));
	else file_put_contents($argv[2],ostc_session_file(tosc_generic_layout(),$title));
	echo "Written: ".$argv[2]."\n";
	exit(0);
	}
ob_start(); // _basic_tasks.php must not add anything to the file
require_once("_basic_tasks.php");
require_once("_openstagecontrol.php");
ob_end_clean();
session_write_close();

function touchosc_path($path,$prefix,$extension) {
	// A file of the Bol Processor folder ("../FOLDER/.../NAME" from php/), whose name has the prefix or extension expected, otherwise ''
	// The path is checked as written, not with realpath(): workspaces may be links to other disks
	$path = str_replace("\\","/",$path);
	if(strpos($path,"../") !== 0 OR strpos($path,"\0") !== FALSE) return '';
	foreach(explode("/",substr($path,3)) as $part) if($part == '' OR $part == '.' OR $part == '..') return '';
	if(!is_file($path)) return '';
	$name = basename($path);
	if(strpos($name,$prefix) !== 0 AND substr($name,-strlen($extension)) <> $extension) return '';
	return $path;
	}

$interaction = touchosc_path((string)($_GET['in'] ?? ''),"-in.",".bpin");
$glossary = touchosc_path((string)($_GET['gl'] ?? ''),"-gl.",".bpgl");
$name = tosc_project_name((string)($_GET['name'] ?? ''));
$name = preg_replace("~[^A-Za-z0-9_.\-]~","_",$name);
if($interaction == '' OR $name == '') {
	http_response_code(404);
	header("Content-Type: text/plain; charset=utf-8");
	echo "This interaction file was not found.";
	exit;
	}
$o = oscin_settings();
$port = ($o['port'] > 0) ? $o['port'] : OSC_IN_DEFAULT_PORT;
$title = "Bol Processor — ".$name." — OSC input (send to port ".$port." of the computer)";
if(($_GET['format'] ?? '') == "ostc") {
	$data = ostc_session_file(tosc_read_interaction($interaction,$glossary),$title);
	header("Content-Type: application/json; charset=utf-8");
	header("Content-Disposition: attachment; filename=\"".ostc_file_name($name)."\"");
	}
else {
	$data = tosc_layout_file(tosc_read_interaction($interaction,$glossary),$title);
	header("Content-Type: application/octet-stream");
	header("Content-Disposition: attachment; filename=\"".$name.".tosc\"");
	}
header("Content-Length: ".strlen($data));
header("Cache-Control: no-store");
echo $data;
?>
