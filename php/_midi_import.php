<?php
// Import of MIDI files on data pages (2026-11-30): "Import MIDI file" above "Import MusicXML" (data.php).
// The transcription is made by a Python script in the AI_Claude folder (installed with the interface, even without the AI agent), AI_Claude/.claude/skills/bp-transcribe/scripts/bptranscribe.py
// (Python 3, numpy not needed): exact method for MIDI files made from scores (tempos, bars, voices), performance method for
// MIDI files played by a person (tempo following the performer every 2 beats). It plays its result with the console and keeps
// the most faithful version. The score starts with _mm(60), since its tempos assume a metronome of 60 beats per minute.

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

function midi_import_name($filename) {
	// A name for the temporary folder of the transcription, made from the name of the uploaded file
	$name = preg_replace("/\.(mid|midi)$/i",'',$filename);
	$name = preg_replace("/[^A-Za-z0-9_-]+/",'_',$name);
	$name = trim($name,"_-");
	if($name == '') $name = "midi";
	return substr($name,0,40);
	}
?>
