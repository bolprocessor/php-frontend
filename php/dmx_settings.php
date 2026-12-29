<?php
// Destination of the lights for this machine (2026-12-29), set with the form of dmx_line() (_dmx.php), below the MIDI ports of real-time formats.
// Stored in _settings.php. POST 'on' ("1" or "0"), 'protocol' ("artnet" or "sacn"), 'host' (empty = multicast, sACN only), 'port' and 'delay'. 'deskhost' and 'deskport': lighting desk receiving the OSC messages of the cues (both may be empty). 'lights': path of the lights file, for the state displayed. Returns JSON. - by Claude
ob_start(); // _basic_tasks.php must not add anything to the JSON answer
require_once("_basic_tasks.php");
ob_end_clean();
session_write_close();
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
$on = (($_POST['on'] ?? '1') <> "0");
$protocol = (($_POST['protocol'] ?? '') == "sacn") ? "sacn" : "artnet";
$host = trim((string)($_POST['host'] ?? ''));
$port = trim((string)($_POST['port'] ?? ''));
$delay = trim((string)($_POST['delay'] ?? ''));
if($host == '' AND $protocol == "artnet") $host = DMX_DEFAULT_HOST;
if($port == '') $port = (string)dmx_default_port($protocol);
if($delay == '') $delay = "0";
$error = dmx_valid($protocol,$host,$port,$delay);
$deskhost = trim((string)($_POST['deskhost'] ?? ''));
$deskport = trim((string)($_POST['deskport'] ?? ''));
if($error == '') $error = cue_osc_valid($deskhost,$deskport);
if($error == '') {
	$dmx_protocol = $protocol;
	$dmx_host = $host;
	$dmx_port = intval($port);
	$dmx_delay = intval($delay);
	$dmx_off = $on ? "0" : "1";
	save_settings("dmx_protocol",$dmx_protocol);
	save_settings("dmx_host",$dmx_host);
	save_settings("dmx_port",$dmx_port);
	save_settings("dmx_delay",$dmx_delay);
	save_settings("dmx_off",$dmx_off);
	$cue_osc_host = $deskhost;
	$cue_osc_port = intval($deskport);
	save_settings("cue_osc_host",$cue_osc_host);
	save_settings("cue_osc_port",$cue_osc_port);
	}
$d = dmx_settings();
$desk = cue_osc_settings();
echo json_encode(["error" => $error,"state" => dmx_state_html(lights_content(dmx_lights_path((string)($_POST['lights'] ?? '')))),"protocol" => $d['protocol'],"host" => $d['host'],"port" => $d['port'],"delay" => $d['delay'],"stage" => dmx_stage_possible($d),"deskhost" => $desk['host'],"deskport" => ($desk['port'] > 0) ? $desk['port'] : ""]);
?>
