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
$command = $bp_application_path.$console." --list-midi";
$lines = NULL;
if(mamp_session_console()) {
	// MacOS: Apache outside the user's session can't reach the MIDI server, see mac_session_run()
	$lines = mac_session_run($command,$session_ok);
	if(!$session_ok) $lines = NULL;
	}
if($lines === NULL) $lines = send_to_console($command);
$understood = FALSE;
$errors = [];
foreach($lines as $line) {
	$line = trim($line);
	if(preg_match('/^MIDI (output|input) = ([0-9]+(?::[0-9]+)?):? « (.*) »$/u',$line,$m)) {
		$answer[$m[1]."s"][] = ["number" => $m[2],"name" => $m[3]];
		$understood = TRUE;
		}
	else if(preg_match('/^No MIDI (output|input) available$/',$line)) $understood = TRUE;
	else if(str_starts_with($line,"=>")) $errors[] = htmlspecialchars($line);
	}
if($understood) $answer['ok'] = TRUE;
else if(count($errors) > 0) $answer['message'] = implode("<br />",$errors);
else $answer['message'] = "This console doesn’t list MIDI ports: it may be older than this interface. Update it or compile it again.";
echo json_encode($answer);
