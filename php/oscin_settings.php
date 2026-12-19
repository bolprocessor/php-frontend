<?php
// OSC input for this machine (2026-12-19), set with the form of oscin_line() (_oscrt.php), below the MIDI ports of real-time formats.
// Stored in _settings.php ($osc_input_port, '' = off; $osc_input_network, "1" = also from other computers). POST 'port' and 'network'. Returns JSON.
ob_start(); // _basic_tasks.php must not add anything to the JSON answer
require_once("_basic_tasks.php");
ob_end_clean();
session_write_close();
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
$port = trim((string)($_POST['port'] ?? ''));
$network = (($_POST['network'] ?? '') == "1") ? "1" : "0";
$error = '';
if($port <> '' AND (!ctype_digit($port) OR intval($port) < 1024 OR intval($port) > 65535)) $error = "The port must be a number from 1024 to 65535, or empty to turn OSC input off";
else if($port <> '' AND in_array(intval($port),[CSOUND_RT_PORT,SC_RT_PORT])) $error = "This port is used by real-time Csound or SuperCollider";
else if($port <> '' AND intval($port) == oscrt_destination()['port']) $error = "This port is the destination of real-time OSC: choose another one";
if($error == '') {
	save_settings("osc_input_port",($port == '') ? '' : intval($port));
	save_settings("osc_input_network",$network);
	$osc_input_port = ($port == '') ? '' : intval($port);
	$osc_input_network = $network;
	}
echo json_encode(["error" => $error,"state" => oscin_state_html()]);
?>
