<?php
// Notes entered from the MIDI input ("MIDI enter notes"), written to "trace_notes_txt" by note_push.php
// 2026-12-30 They are given only to the page whose button was clicked, named with its run in "trace_notes_run" (written by produce.php).
// "run" and "pos" are the run and the position known by the page: a new run is read from its beginning - by Claude
session_write_close();

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

$temp_dir = "../temp_bolprocessor/";
$page = $_GET['page'] ?? '';
$run = $_GET['run'] ?? '';
$pos = max(0,(int)($_GET['pos'] ?? 0));

$current = json_decode((string)@file_get_contents($temp_dir."trace_notes_run"),TRUE);
if($page === '' OR !is_array($current) OR ($current['run'] ?? '') === '' OR ($current['page'] ?? '') !== $page) {
	echo json_encode(["run" => "","pos" => 0,"notes" => []]);
	exit;
	}
if($current['run'] !== $run) $pos = 0;

$notes = [];
$content = (string)@file_get_contents($temp_dir."trace_notes_txt");
if($pos > strlen($content)) $pos = 0;
$end = strrpos($content,"\n"); // Only complete lines
if($end !== FALSE AND $end >= $pos) {
	foreach(explode("\n",substr($content,$pos,$end - $pos)) as $line)
		if(($note = trim($line)) !== '') $notes[] = $note;
	$pos = $end + 1;
	}
echo json_encode(["run" => $current['run'],"pos" => $pos,"notes" => $notes]);
