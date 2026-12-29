<?php
// Import of MIDI files on data pages (2026-11-30): "Import MIDI file" above "Import MusicXML" (data.php).
// The transcription is made by a Python script in the AI_Claude folder (installed with the interface, even without the AI agent), AI_Claude/.claude/skills/bp-transcribe/scripts/bptranscribe.py
// (Python 3, numpy not needed): exact method for MIDI files made from scores (tempos, bars, voices), performance method for
// MIDI files played by a person (tempo following the performer every 2 beats). It plays its result with the console and keeps
// the most faithful version. The score starts with _mm(60), since its tempos assume a metronome of 60 beats per minute.
// 2026-12-29 data.php then minimises the score: minimise_score(), at the end of that file - by Claude

function midi_import_script() {
	return dirname(__DIR__).DIRECTORY_SEPARATOR."AI_Claude".DIRECTORY_SEPARATOR.".claude".DIRECTORY_SEPARATOR."skills".DIRECTORY_SEPARATOR."bp-transcribe".DIRECTORY_SEPARATOR."scripts".DIRECTORY_SEPARATOR."bptranscribe.py";
	}

function midi_import_python() {
	// A Python 3: the one found for the robots (python_status(), _oscrt.php) if any, otherwise the first candidate that answers
	// (tkinter is not needed here). Returns array(path, arguments) or FALSE.
	$status = python_status();
	if($status['ok']) return array($status['path'],$status['arguments']);
	foreach(python_candidates() as $candidate) {
		list($path,$arguments) = $candidate;
		if(!python_is_command($path) AND !is_file($path)) continue;
		$command = array($path);
		if($arguments <> '') $command[] = $arguments;
		$command[] = "-c";
		$command[] = "import sys; print(sys.version_info[0])";
		if(trim(scrt_run($command,15)) == "3") return array($path,$arguments);
		}
	return FALSE;
	}

function midi_import_transcribe($midi_file,$name,$performance,&$report) {
	// Transcribe $midi_file; returns the score (text) or FALSE, with the report of the script (or the reason of the failure) in $report
	$report = '';
	$script = midi_import_script();
	if(!is_file($script)) {
		$report = "The transcription script (in the AI_Claude folder) is missing: ".htmlspecialchars($script).". Update the Bol Processor.";
		return FALSE;
		}
	$python = midi_import_python();
	if($python === FALSE) {
		// 2026-12-01 On Linux, python.org offers only the source code: the commands installing it, as on the robot pages (check_osc())
		if(osc_server_linux()) $report = "Python 3 is needed to transcribe MIDI files. Install it in a terminal: ".oscrt_command_html("sudo apt install python3")."<br />(Fedora: ".oscrt_command_html("sudo dnf install python3").")";
		else $report = "Python 3 is needed to transcribe MIDI files. Install it from <a target=\"_blank\" class=\"linkdotted\" href=\"".python_download_url()."\">www.python.org</a>.";
		return FALSE;
		}
	$score_file = dirname(__DIR__).DIRECTORY_SEPARATOR."temp_bolprocessor".DIRECTORY_SEPARATOR."midi_import_".my_session_id().".txt";
	@unlink($score_file);
	$command = array($python[0]);
	if(osc_server_linux()) $command = array("env","-u","LD_LIBRARY_PATH",$python[0]); // XAMPP's libraries may break Python, as for the robots
	if($python[1] <> '') $command[] = $python[1];
	$command = array_merge($command,array($script,$midi_file,"--name",$name,"--score",$score_file));
	if($performance) $command[] = "--performance";
	@set_time_limit(1800);
	$output = scrt_run($command,1500);
	$report = trim($output);
	if(!is_file($score_file) OR filesize($score_file) == 0) return FALSE;
	$score = file_get_contents($score_file);
	@unlink($score_file);
	return trim($score);
	}

function capture_to_midi($capture_file,$midi_file,$only_input,&$message) {
	// 2026-12-03 Captured MIDI events (the "capture" file written by the console with _capture(), see https://bolprocessor.org/capture-midi-input/)
	// converted to a standard MIDI file, which midi_import_transcribe() transcribes as an imported MIDI file.
	// Columns: time, note, event, size, source, part, status, data1, data2, channel, cents correction, method.
	// Source 0 = events played by the Bol Processor (skipped if $only_input), source > 0 = events received from the input.
	// NoteOn/NoteOff are paired by channel and key in the order of the file (see below for a NoteOff at the date of its NoteOn),
	// notes without NoteOff end with the last event; ControlChange, pitchbend and pressure events are kept (2026-12-03: the transcription
	// writes them as _switchon(), _volume(), _pitchbend(), _press()... see controls.py). Dates start at the first note.
	// 1 tick = 1 ms (500 ticks per quarter note at 120 bpm).
	// Returns the number of notes, 0 if none (with the reason in $message).
	$message = '';
	$lines = @file($capture_file,FILE_IGNORE_NEW_LINES);
	if($lines === FALSE OR count($lines) < 2) {
		$message = "The file of captured MIDI data is empty.";
		return 0;
		}
	$header = explode("\t",trim($lines[0]));
	$col = array_flip($header);
	foreach(array("time","event","source","data1","data2","channel") as $name) {
		if(!isset($col[$name])) {
			$message = "The file of captured MIDI data is badly formed (no column ‘".$name."’).";
			return 0;
			}
		}
	$notes = $controls = $active = array();
	$last_time = 0;
	for($i = 1; $i < count($lines); $i++) {
		$table = explode("\t",$lines[$i]);
		if(count($table) < count($header) - 2) continue;
		$time = intval($table[$col['time']]);
		$event = $table[$col['event']];
		$source = intval($table[$col['source']]);
		$channel = intval($table[$col['channel']]);
		if($channel < 1 OR $channel > 16) continue;
		if($only_input AND $source == 0) continue;
		$data1 = intval($table[$col['data1']]) & 127;
		$data2 = intval($table[$col['data2']]) & 127;
		if($time > $last_time) $last_time = $time;
		if($event == "NoteOn" AND $data2 > 0) {
			$k = $channel."_".$data1;
			if(isset($active[$k])) { // repeated NoteOn: the former note ends here, or at its own date if its NoteOff came at once
				$notes[] = array($active[$k][0],$active[$k][2] ? $active[$k][0] : $time,$channel,$data1,$active[$k][1]);
				}
			$active[$k] = array($time,$data2,FALSE);
			}
		else if($event == "NoteOff" OR $event == "NoteOn") {
			$k = $channel."_".$data1;
			if(isset($active[$k])) {
				if($time <= $active[$k][0]) {
					// A NoteOff at the date of its NoteOn: with quantization, it often belongs to the note before
					// (e.g. "C5 NoteOff, C5 NoteOn, C5 NoteOff" at the same date, then "C5 NoteOff" later), so a later NoteOff replaces it
					$active[$k][2] = TRUE;
					continue;
					}
				$notes[] = array($active[$k][0],$time,$channel,$data1,$active[$k][1]);
				unset($active[$k]);
				}
			}
		else if($event == "Control") $controls[] = array($time,0xB0 + $channel - 1,$data1,$data2);
		else if($event == "pitchbend") $controls[] = array($time,0xE0 + $channel - 1,$data1,$data2); // LSB, MSB
		else if($event == "pressure") $controls[] = array($time,0xD0 + $channel - 1,$data1,-1); // channel pressure: value in data1, one data byte
		}
	foreach($active as $k => $on) {
		$table = explode("_",$k);
		$notes[] = array($on[0],$on[2] ? $on[0] : max($last_time,$on[0]),intval($table[0]),intval($table[1]),$on[1]);
		}
	if(count($notes) == 0) {
		$message = $only_input ? "No note was received from the input in this capture." : "No note in this capture.";
		return 0;
		}
	$origin = min(array_column($notes,0));
	// Events: (date, order, status, data1, data2); at the same date, NoteOffs before controls before NoteOns
	$events = array();
	foreach($notes as $note) {
		list($on,$off,$channel,$key,$velocity) = $note;
		if($off <= $on) $off = $on + 10; // a note of duration 0 (NoteOff dated before the NoteOn by the quantization)
		$events[] = array($on - $origin,2,0x90 + $channel - 1,$key,$velocity);
		$events[] = array($off - $origin,0,0x80 + $channel - 1,$key,0);
		}
	foreach($controls as $control) $events[] = array(max(0,$control[0] - $origin),1,$control[1],$control[2],$control[3]);
	usort($events,function($a,$b) { return ($a[0] <=> $b[0]) ?: ($a[1] <=> $b[1]); });
	$track = "\x00\xFF\x51\x03\x07\xA1\x20"; // tempo 500000 µs per quarter note
	$date = 0;
	foreach($events as $event) {
		$track .= midi_vlq($event[0] - $date).chr($event[2]).chr($event[3]).($event[4] >= 0 ? chr($event[4]) : '');
		$date = $event[0];
		}
	$track .= "\x00\xFF\x2F\x00";
	$content = "MThd".pack("N",6).pack("nnn",0,1,500)."MTrk".pack("N",strlen($track)).$track;
	if(file_put_contents($midi_file,$content) === FALSE) {
		$message = "Could not write the MIDI file ".htmlspecialchars($midi_file);
		return 0;
		}
	return count($notes);
	}

function midi_vlq($value) {
	// Variable-length quantity of a standard MIDI file
	$bytes = chr($value & 0x7F);
	$value >>= 7;
	while($value > 0) {
		$bytes = chr(($value & 0x7F) | 0x80).$bytes;
		$value >>= 7;
		}
	return $bytes;
	}

function midi_import_name($filename) {
	// A name for the temporary folder of the transcription, made from the name of the uploaded file
	$name = preg_replace("/\.(mid|midi)$/i",'',$filename);
	$name = preg_replace("/[^A-Za-z0-9_-]+/",'_',$name);
	$name = trim($name,"_-");
	if($name == '') $name = "midi";
	return substr($name,0,40);
	}
?>
