<?php
// 2026-12-19 MIDI outputs and inputs available on this computer, for the button "Show/hide MIDI ports" of grammar and data pages (display_midi_ports(), _basic_tasks.php) - by Claude
// Runs the console with option --list-midi, which opens no port, and returns JSON: 'ok', 'outputs' and 'inputs' (lists of 'number' and 'name'), 'message' (HTML, if something went wrong).
ob_start(); // _basic_tasks.php must not add anything to the JSON answer
require_once("_basic_tasks.php");
ob_end_clean();
session_write_close();
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

$answer = ["ok" => FALSE, "outputs" => [], "inputs" => [], "message" => ''];
if(!file_exists($bp_application_path.$console)) {
	$answer['message'] = "The console (‘".$console."’) is missing: compile it first.";
	echo json_encode($answer);
	exit;
	}
$answer = midi_ports_available() + $answer;
echo json_encode($answer);
