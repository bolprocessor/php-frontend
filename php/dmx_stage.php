<?php
// 2026-12-29 Simulated stage showing the lights (osc_resources/stage.py), started and stopped by the buttons of dmx_line() (_dmx.php) - by Claude
// POST 'action': "start" (with 'lights', the path of the lights file from php/) or "stop".
// Returns JSON: 'ok', 'message' (HTML) and 'running' (name of the lights file shown by the stage, or '').
ob_start(); // _basic_tasks.php must not add anything to the JSON answer
require_once("_basic_tasks.php");
ob_end_clean();
session_write_close();
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
$action = (string)($_POST['action'] ?? '');
$ok = TRUE;
$message = '';
if($action == "start") $ok = dmx_stage_start((string)($_POST['lights'] ?? ''),$message);
else if($action == "stop") {
	dmx_stage_stop();
	$message = "Closed";
	}
else {
	$ok = FALSE;
	$message = "Unknown action";
	}
echo json_encode(["ok" => $ok,"message" => $message,"running" => dmx_stage_running()]);
?>
