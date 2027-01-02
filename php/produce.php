<?php
require_once("_basic_tasks.php");
require_once("_minimise.php");
$url_this_page = "produce.php";
$this_title = urldecode($_GET['title'] ?? '');

$learn = $anal = FALSE;
$failed_parsing = $failed_template = $success_parsing = 0;
$trace_link = $output = $dir = '';
$trace_production = $show_production = FALSE;
$file_format = '';
$trace_csound = '';
$csound_report = array(); // Errors reported by Csound, see csound_errors_report() (2026-11-16)
$csound_orchestra_used = '';
$osc_csound_orchestra = ''; // 2026-11-29 Real-time OSC: orchestra making sounds of the movements with real-time Csound, see oscrt_csound_orchestra()
$osc_csound_on = FALSE;

echo "<head>";
echo midi_player_script('');
echo "<script src=\"darkmode.js\"></script>";
echo "<link rel=\"stylesheet\" href=\"bp-light.css\" />\n";
if(($_SERVER["BOLPROCESSOR_STANDALONE"] ?? "") === "windows") echo "<script src=\"popup_size.js?v=".@filemtime("popup_size.js")."\"></script>"; // 2026-12-14 Windows opened maximized in BolProcessor.exe (date in the address: the browser kept an older copy)
echo phpdesktop_style(); // 2026-11-22
echo "</head>";

echo "<body>\n";
set_time_limit(0);
$time_begin = time();
if(windows_system() AND isset($_GET['keepalive'])) {
	echo " "; // Send a space to keep connection alive
	flush();
	}

$application_path = $bp_application_path;
if(!file_exists($bp_application_path.$console)) {
	echo "<p style=\"text-align:center; width:90%;\">The console application (file “bp”) is not working, or missing, or misplaced…</p>";
	if(file_exists($application_path."source")) {
		echo "<p style=\"text-align:center; width:90%;\">The source files of BP3 have been found. You can (re)compile the console.<br />";
		if(!check_gcc())
			if(windows_system()) echo "👉&nbsp;&nbsp;However, ‘gcc’ is not responding.<br />You first need to <a class=\"linkdotted\" target=\"_blank\" href=\"https://bolprocessor.org/install-mingw/\">install and set up MinGW</a>.";
			else echo "👉&nbsp;&nbsp;However, ‘gcc’ is not responding. You will get it with <a class=\"linkdotted\" target=\"_blanl\" href=\"https://apps.apple.com/us/app/xcode/id497799835\">Xcode</a>.";
		else echo "<br /><br /><big>👉&nbsp;&nbsp;<a href=\"".$application_path."php/compile.php?return=produce.php&keepalive=1\">Run the compiler</a></big>";
		echo "</p>";
		}
	else
		echo "<p style=\"text-align:center; width:90%;\">Source files (the “source” folder) have not been found.<br />Visit <a target=\"_blank\" class=\"linkdotted\"  href=\"https://bolprocessor.org/install/\">https://bolprocessor.org/install/</a> and follow instructions!</p>";
	die();
	}
$bad_image = FALSE;

if(isset($_POST['ignore'])) {
	if(isset($_POST['running_trace']) AND file_exists($_POST['running_trace'])) {
		@unlink($_POST['running_trace']);
		echo "<p>Now you can run this project.</p>";
		}
	echo "<p style=\"text-align:center; width:90%;\"><big>👉&nbsp;&nbsp;<a href=\"\" onclick=\"window.close();\">Close this page</a></big></p><p>You can also click PANIC to stop concurrent processes…</p>";
	echo "</div>";
	die();
	}

$startup = $_GET['startup'] ?? '';
$instruction = $_GET['instruction'] ?? '';
if($instruction == '') die_with_close_link("ERROR: No instruction has been sent");

$here = isset($_GET['here']) ? urldecode($_GET['here']) : '???';
$csound_file = $_GET['csound_file'] ?? '';
$sc_file = basename($_GET['sc_file'] ?? ''); // 2026-11-20 SuperCollider resource ('-sc' file)
$score_file = $_GET['score'] ?? '';
$midi_file = $_GET['midifile'] ?? '';
$eventlist_file = $_GET['eventlistfile'] ?? '';
$tonality_file = $_GET['tonality_file'] ?? '';
$item = $_GET['item'] ?? 0;

$trace_notes_file = $temp_dir."trace_notes_txt";
$check_command_line = FALSE;
$result_file = $tracefile = '';
$project_fullname = '';
if($instruction == "help") {
	$command = $application_path.$console." --help";
	}
else {
	$grammar_path = urldecode($_GET['grammar'] ?? '');
	if(isset($_GET['grammar'])) $project_fullname = $grammar_path;
	if(isset($_GET['startstring'])) {
		$data_path = urldecode($_GET['startstring']);
		$instruction = "produce";
		}
	else {
		$data_path = urldecode($_GET['data'] ?? '');
		if(isset($_GET['data'])) $project_fullname = $data_path;
		}
	if($instruction <> "enter_notes" AND $grammar_path == '' AND $data_path == '')
		die_with_close_link("Link to data and/or grammar is missing");
	if($instruction == "create_grammar") {
		echo create_grammar($data_path);
		die();
		}
	$settings_path = urldecode($_GET['settings'] ?? '');
	$objects_path = $_GET['objects'] ?? '';
	$timebase_path = urldecode($_GET['timebase'] ?? ''); // 2026-11-25 Time base: ticks superposed to the performance in MIDI files and real-time MIDI
	if($timebase_path <> '' AND file_exists($timebase_path)) convert_timebase_to_json($timebase_path,$dir_trash_folder); // A file in the former line format is converted, as when it is opened (timebase.php)
	$weights_path = $_GET['weights'] ?? '';
	$glossary_path = urldecode($_GET['glossary'] ?? ''); // 2026-12-06 Glossary ("-gl"): definitions of variables replaced when items are played (Glossary.c)
	if($glossary_path <> '' AND !file_exists($glossary_path)) $glossary_path = '';
	$interaction_path = urldecode($_GET['interaction'] ?? ''); // 2026-12-04 Interaction file ("-in"): tasks assigned to MIDI messages received in real time
	$synth_path = urldecode($_GET['synth'] ?? ''); // 2026-12-31 Sound loaded in the synthesizer ("-sy"), in real-time MIDI (_synthub.php)
	$lights_path = urldecode($_GET['lights'] ?? ''); // 2026-12-29 Lights file ("-li"): lamps (DMX512) and their cues, in real time (_dmx.php)
	$note_convention = $_GET['note_convention'] ?? '';
	$alphabet_path = urldecode($_GET['alphabet'] ?? '');
	if($instruction == "enter_notes") $file_format = "rtmidi";
	else $file_format = $_GET['format'] ?? '';
	$mode = $_GET['mode'] ?? '';
	$output = urldecode($_GET['output'] ?? '');
	if($instruction == "analyze" AND $grammar_path <> '') {
		$learn = ($mode == "LEARN");
		$anal = ($mode == "ANAL");
		}
	$show_production = isset($_GET['show_production']);
	$trace_production = isset($_GET['trace_production']);
	$check_command_line = isset($_GET['test']);

	$training_set_folder = '';
	if($instruction == "create_set") {
		$training_set_folder = $midi_file;
		if(!file_exists($training_set_folder)) mkdir($training_set_folder,0777,true);
		copy($data_path,$training_set_folder.SLASH."all_units.txt");
		}

	if(in_array($instruction,["produce","produce-all","play","play-all","create_set","expand"])) {
		echo "<script>";
		echo "var sometext = \"<span id=warning><i>Process might take more than ".$max_sleep_time_after_bp_command." seconds.<br />To reduce computation time, you can increase </i>‘<b>Quantization</b>’<i> in the settings</span>\";";
		echo "document.body.innerHTML = sometext";
		echo "</script>";
		}
	$grammar_name = $data_name = '';
	if($grammar_path <> '') {
		$table = explode(SLASH,$grammar_path);
		$grammar_name = end($table);
		$dir = str_replace($grammar_name,'',$grammar_path);
		}
	if($data_path <> '') {
		$table = explode(SLASH,$data_path);
		$data_name = end($table);
		$dir = str_replace($data_name,'',$here);
		}

	$csound_orchestra = $_GET['csound_orchestra'] ?? '';
	if($csound_orchestra <> '' AND file_exists($dir.$csound_orchestra)) {
		move_to_csound_resources($dir,$csound_orchestra);
		sleep(1);
		}
	// 2026-11-18 Without a '-cs' file, Csound output uses the default orchestra "0-default.orc", whose instruments
	// are described by CSOUND_DEFAULT_RESOURCE: it supplies the parameters of the piano and flute (velocity, modulation, panoramic)
	if($csound_file == '' AND ($file_format == "csound" OR $file_format == "csoundrt")
			AND ($csound_orchestra == '' OR $csound_orchestra == "0-default.orc")
			AND file_exists(csound_resource_path(CSOUND_DEFAULT_RESOURCE)))
		$csound_file = CSOUND_DEFAULT_RESOURCE;
	// 2026-11-20 Real-time SuperCollider uses the '-sc' file of the project, otherwise SC_DEFAULT_RESOURCE ("-sc.0-default"), whose instruments
	// are those of "0-default.orc" with the same numbers and parameters, played by the SynthDefs of the same names (0-default.scd).
	// The '-cs' file is not used: its instruments are played by Csound.
	if($file_format == "scrt") {
		$csound_file = '';
		if($sc_file == '' OR !file_exists(resource_path("supercollider",$sc_file))) $sc_file = SC_DEFAULT_RESOURCE;
		if(!file_exists(resource_path("supercollider",$sc_file))) $sc_file = '';
		}
	// 2026-11-21 Real-time OSC sends the names and parameters of the instruments of the '-sc' file of the project, otherwise of its '-cs' file
	else if($file_format == "osc") {
		if($sc_file <> '' AND file_exists(resource_path("supercollider",$sc_file))) $csound_file = '';
		else $sc_file = '';
		// 2026-11-29 The orchestra named by the '-cs' file (not "0-default.orc"), e.g. "robot_horse.orc", makes sounds of the movements
		// with real-time Csound, unless "Sounds with real-time Csound" was unchecked on the project page
		if(($_GET['osc_csound'] ?? '1') <> "0") $osc_csound_orchestra = oscrt_csound_orchestra($csound_file);
		}
	else $sc_file = '';

	$grammar_name = str_replace(" ","_",$grammar_name);
	$data_name = str_replace(" ","_",$data_name);
	$project_name = preg_replace("/\.[a-z]+$/u",'',$output);
	if(in_array($instruction,["play","play-all","analyze","create_set","templates"]))
		$result_file = $project_name."_".$instruction."-result.html";
	else $result_file = $project_name."-result.html";
	$result_file = str_replace(SLASH,'/',$result_file);

	// Reduce the project path to the name of the project, e.g. "-gr.Mozart"
	if($instruction == "create_set" OR $instruction == "enter_notes") $project_fullname = $this_title;
	$project_fullname = str_replace($temp_dir,'',$project_fullname);
	$project_fullname = str_replace(SLASH,'/',$project_fullname);
	$project_fullname = preg_replace("/\/[0-9]+(-chunk)?\.bpda/u",'',$project_fullname);
	$project_fullname = str_replace("_".my_session_id()."_temp",'',$project_fullname);
	$table = explode('/',$project_fullname);
	$project_fullname = end($table);

	$tracefile = $trace_link = str_replace(SLASH,'/',$temp_dir."trace_".my_session_id()."_".$project_fullname.".txt");
	$midiport = str_replace(".txt","_midiport",$tracefile);
	// 2027-01-02 Real-time Csound, SuperCollider and OSC have their own MIDI ports: the right ones are put in the file read by the console
	if(in_array($file_format,["rtmidi","csoundrt","scrt","osc"])) {
		$midiport_set = ($instruction == "enter_notes" AND ($_GET['midiport_set'] ?? '') == "interaction") ? "interaction" : midiport_set($file_format);
		midiport_prepare($midiport,$project_fullname,$midiport_set,$synth_path <> '');
		if($file_format == "rtmidi" AND !file_exists($midiport))
			die_with_close_link("<p style=\"text-align:center;\"><big>You first need to SAVE MIDI ports</big></p>");
		}
	// Real-time Csound uses the MIDI ports for interaction if they have been saved (2026-11-17)
	$csoundrt_midi = FALSE;
	if($file_format == "csoundrt" OR $file_format == "scrt" OR $file_format == "osc") {
		$csoundrt_midi = file_exists($midiport);
		// 2026-11-25 The ticks of a time base are sent to the MIDI output (default destination if no MIDI ports were saved)
		if($timebase_path <> '') $csoundrt_midi = TRUE;
		if($lights_path <> '' AND dmx_settings()['on'] AND lights_content($lights_path)['msc']) $csoundrt_midi = TRUE; // 2026-12-29 MIDI Show Control messages of the cues (_dmx.php)
		}
	@unlink($project_name.".mid");
	@unlink($project_name.".html");
	foreach(["_saved_grammar","_saved_alphabet","_saved_settings","_sync_grammar"] as $saved_file)
		@unlink($temp_dir.$tracelive_folder.SLASH.$saved_file);
	if($output <> '') @unlink($output);

	$command = $application_path.$console." ".$instruction;
	$input_files = ["-se" => $settings_path, "-da" => $data_path, "-gr" => $grammar_path, "-al" => $alphabet_path, "-wg" => $weights_path, "-so" => $objects_path, "-tb" => $timebase_path, "-gl" => $glossary_path];
	foreach($input_files as $option => $path)
		if($path <> '') $command .= " ".$option." ".quote_if_spaces($path);
	if($note_convention <> '') $command .= " --".$note_convention;
	if($timebase_path <> '' AND isset($_GET['mute_ticks'])) $command .= " --mute-ticks"; // 2026-11-25 "Play ticks" unchecked on the project page
	if($csound_file <> '') $command .= " -cs ".csound_resource_path($csound_file);
	if($sc_file <> '') $command .= " -sc ".quote_if_spaces(resource_path("supercollider",$sc_file));
	if($tonality_file <> '') $command .= " -to ".tonality_resource_path($tonality_file);
	if($startup <> '') $command .= " --start ".$startup;
	$plays_or_produces = in_array($instruction,["produce","produce-all","play","play-all","expand","create_set","enter_notes"]);
	if($plays_or_produces) {
		switch($file_format) {
			case "data": // "-o" is added below
				break;
			case "midi":
				$command .= " --midiout ".$midi_file;
				break;
			case "csound":
				$command .= " --csoundout ".$score_file;
				break;
			case "csoundrt": // Real-time Csound, see _csoundrt.php
				$command .= " --csoundrt ".CSOUND_RT_PORT;
				if($csoundrt_midi) {
					$command .= " --rtmidi"; // MIDI ports for interaction, e.g. _script(wait for C3 channel 1)
					$command .= " --csoundrt-delay ".csoundrt_midi_delay(csoundrt_buffers()); // Silent MIDI notes come with the sound
					}
				break;
			case "scrt": // Real-time SuperCollider, see _scrt.php
				$command .= " --scrt ".SC_RT_PORT;
				if($csoundrt_midi) {
					$command .= " --rtmidi"; // MIDI ports for interaction
					$command .= " --csoundrt-delay 12"; // Silent MIDI notes come with the sound: about the hardware buffer of scsynth (512 frames)
					}
				break;
			case "osc": // Real-time OSC (Max, Pd...), see _oscrt.php
				$command .= oscrt_option();
				$osc_project_path = ($here <> '' AND basename($grammar_path) == basename($here)) ? $grammar_path : $here;
				oscrt_record_program($osc_project_path); // 2026-11-24 Python program of the project to _settings.php
				if($csoundrt_midi) {
					$command .= " --rtmidi"; // MIDI ports for interaction
					$command .= " --csoundrt-delay 0"; // Messages are sent at their dates, as are silent MIDI notes
					}
				break;
			case "eventlist":
				$command .= " --eventlistout ".$eventlist_file;
				break;
			default:
				$command .= " --rtmidi"; // We use the default destination
				break;
			}
		}
	// 2026-12-19 OSC input (set for this machine below the MIDI ports, see oscin_line() in _oscrt.php): messages /bp/... act as a MIDI input
	if($plays_or_produces AND $instruction <> "enter_notes" AND in_array($file_format,["rtmidi","csoundrt","scrt","osc"])) $command .= oscin_option();
	// 2026-12-04 The interaction file only acts on the MIDI input, so it is given with real-time MIDI (also real-time Csound, SuperCollider and OSC with MIDI ports), 2026-12-19 or with OSC input
	if($interaction_path <> '' AND file_exists($interaction_path) AND (strpos($command," --rtmidi") !== FALSE OR strpos($command," --osc-in ") !== FALSE))
		$command .= " -in ".quote_if_spaces($interaction_path);
	if($file_format == "rtmidi" AND $synth_path <> '' AND file_exists($synth_path) AND in_array($instruction,["produce","produce-all","play","play-all"])) $command .= " -sy ".quote_if_spaces($synth_path); // 2026-12-31
	// 2026-12-29 Lights (DMX512), sent by Art-Net to the address set for this machine (dmx_line() in _dmx.php)
	if(in_array($instruction,["produce","produce-all","play","play-all"]) AND in_array($file_format,["rtmidi","csoundrt","scrt","osc"])) $command .= dmx_option($lights_path,$file_format);
	// 2026-12-29 Files: dates of the cues and levels of the lights, next to the output file
	$lights_output = ($file_format == "midi") ? $midi_file : (($file_format == "csound") ? $score_file : (($file_format == "eventlist") ? $eventlist_file : ''));
	if(in_array($instruction,["produce","produce-all","play","play-all"])) $command .= dmx_file_option($lights_path,$lights_output);
	else $lights_output = '';
	// 2026-12-17 Start in pause when the interaction file assigns MIDI controllers (volume, pan, reverb of instruments, K values, tempo) and a MIDI input is declared, so that they can be set before the performance: the "Continue" button is then named "Play"
	// Only in real-time Csound, SuperCollider and OSC, where the console waits before sending the first line and moves its clock (CsRTFlush())
	$start_paused = FALSE;
	if(strpos($command," -in ") !== FALSE AND in_array($instruction,["produce","play","play-all"]) AND in_array($file_format,["csoundrt","scrt","osc"]))
		// 2026-12-19 "&&": with "AND", whose priority is below that of "=", the condition on the input was ignored - fixed by Claude
		$start_paused = (interaction_has_controller($interaction_path) && (midiport_has_input($midiport) || strpos($command," --osc-in ") !== FALSE));
	if($instruction == "produce-all" OR $instruction == "templates" OR ($plays_or_produces AND $file_format == "data"))
		$command .= " -o ".quote_if_spaces($output);
	$command .= " --traceout ".$tracefile;
	if($show_production) $command .= " --show-production";
	if($trace_production) $command .= " --trace-production";
	if($instruction == "enter_notes") $command .= " --note-url ".note_push_url(); // 2026-12-30 No longer read in the settings file
	if(isset($_GET['random_seed'])) $command .= " --seed ".$_GET['random_seed'];
	}

$trace_prefix = $temp_dir_abs."trace_".my_session_id()."_".$project_fullname;
// Example: trace_dnh20dhdkjj9nd1ehr9kj360ec_-gr.Mozart.txt
$stopfile = str_replace(SLASH,'/',$trace_prefix."_stop");
$donefile = $trace_prefix."_done"; // Created by the console to tell its job is over
$runfile = $trace_prefix."_run"; // Contains the identifier of the latest run of this project
$this_run = '';
$pausefile = str_replace(SLASH,'/',$pausefile);
$continuefile = str_replace(SLASH,'/',$continuefile);
@unlink($pausefile); @unlink($continuefile);

if($instruction <> "help") {
	// Check that the same project is not already running in the same sesssion
	$running_trace = $trace_prefix.".txt";
	if(!windows_system() AND file_exists($running_trace)) {
		echo "<form  id=\"topchanges\" method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
		echo "<p style=\"color:red;\">Project “".$project_fullname."” is already running in the same session.</p>";
		echo "<input type=\"hidden\" name=\"running_trace\" value=\"".$running_trace."\">";
		echo "<input style=\"color:DarkBlue; background-color:yellow;\" onclick=\"window.close();\" type=\"submit\" value=\"WAIT UNTIL IT IS OVER\">";
		echo "&nbsp;&nbsp;<input class=\"produce\" type=\"submit\" name=\"ignore\" value=\"IGNORE\">";
		echo "</form>";
		die();
		}
	// 2026-12-15 Mark this run: when the window is closed and PLAY clicked again at once, the former run is still ending (see replaced_by_newer_run())
	$this_run = uniqid('',TRUE);
	@file_put_contents($runfile,$this_run);
	if($instruction == "enter_notes") {
		// 2026-12-30 Notes go only to the page whose button was clicked: this file names the page and the run (note_poll.php)
		@unlink($trace_notes_file);
		@file_put_contents($temp_dir."trace_notes_run",json_encode(array("run" => $this_run,"page" => $_GET['page'] ?? '')),LOCK_EX);
		}
	// Delete old images, to be replaced with the current ones, and make sure deletion is complete before launching the command
	foreach(scandir($temp_dir_abs) as $thisfile) {
		if(trace_image_suffix($thisfile,$project_fullname) === FALSE) continue;
		if(@unlink($temp_dir_abs.$thisfile)) wait_while_exists($temp_dir_abs.$thisfile,5);
		}
	echo "<script>
	window.addEventListener('pagehide', function () {
		navigator.sendBeacon(
			'_createfile.php?path_to_file=' +
			encodeURIComponent(".json_encode($stopfile).")
			);
		navigator.sendBeacon(
			'_deletefile.php?path_to_file=' +
			encodeURIComponent(".json_encode($running_trace).")
			);
		});
	</script>";
	}

if($check_command_line) {
	echo "<p><i>Run this command in the “php” folder:</i></p>";
	echo "<p><span class=\"red-text\">➡</span> ".$command."</p>";
	die();
	}
// send_to_console() converts the command for Windows, so it is only converted here for display
if(windows_system()) $command_show = str_replace('^','',windows_command($command));
else $command_show = $command;
$command_show = str_replace(["[","]"],["\[","\]"],$command_show);
echo "<p><small><b><span class=\"red-text\">BP3 (for geeks) ➡</span></b> ".$command_show."</small></p>\n";

if($instruction <> "help") {
	@unlink($tracefile);
	if(file_exists($dir_midi_resources."midiport_".$project_fullname))
		// We need to use midisetup of this project
		copy($dir_midi_resources."midiport_".$project_fullname, $dir_midi_resources."last_midiport");
	if($csound_file <> '' AND !wait_while_exists(csound_resource_path($csound_file)."_lock",5))
		echo "<p id=\"cswait\"><span class=\"red-text\">Maximum time (5 seconds) spent waiting for the Csound resource file to be unlocked:</span> <span class=\"green-text\">".csound_resource_path($csound_file)."</span></p>";
	if($objects_path <> '' AND !wait_while_exists($objects_path."_lock",5))
		echo "<p id=\"miwait\"><span class=\"red-text\">Maximum time (5 seconds) spent waiting for the sound-object prototypes file to be unlocked:</span> <span class=\"green-text\">".$objects_path."</span></p>";

	echo "<script>
	function setButtonState(button, disabled) {
		button.disabled = disabled;
		if(disabled) {
			button.classList.add('disabled');
			}
		else {
			button.classList.remove('disabled');
			}
		}
	function stopProcess() {
		createFile(".json_encode($stopfile).");
		setButtonState(document.getElementById('stopBtn'), true);
		}
	function pauseProcess() {
		createFile(".json_encode($pausefile).");
		setButtonState(document.getElementById('pauseBtn'), true);
		setButtonState(document.getElementById('continueBtn'), false);
		}
	function continueProcess() {
		createFile(".json_encode($continuefile).");
		setButtonState(document.getElementById('pauseBtn'), false);
		setButtonState(document.getElementById('continueBtn'), true);
		}
	</script>";

	// 2026-12-15 Ticks are played by default when the project names a time base: say it, and how to silence them
	if($timebase_path <> '' AND !isset($_GET['mute_ticks']) AND !isset($_GET['smooth_time']) AND in_array($instruction,["produce","play","play-all"]) AND (strpos($command," --rtmidi") !== FALSE OR strpos($command," --midiout") !== FALSE) AND timebase_has_ticks($timebase_path)) {
		echo "<p>🥁 <b>Ticks of the time base</b> <span class=\"green-text\">‘".basename($timebase_path)."’</span> <b>".($file_format == "midi" ? "are included in the MIDI file" : "are played with the music")."</b><br />";
		echo "<small>To silence them, uncheck “Play ticks of the time base” on the page of the project</small></p>\n";
		}

	// 2026-12-17 Problems of the interaction file (lines ignored): the console writes them to the "_interaction" file instead of the trace (InteractionProblem() in Interaction.c).
	// They are shown here by the polling of time_poll.php, and again after the run in case it ended before a poll
	if(strpos($command," -in ") !== FALSE) {
		echo "<div id=\"interactionProblems\" style=\"display:none;\"></div>";
		echo "<script>
		function showInteractionProblems(text) {
			// Colours given here: the stylesheet bp.css, which defines red-text, is only loaded at the end of the run
			const box = document.getElementById('interactionProblems');
			if(!box || text === '' || box.dataset.text === text) return;
			box.dataset.text = text;
			const esc = function(t) { return t.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); };
			let html = '<p><span style=\"color:red;\">➡ Interaction file</span> <span style=\"color:seagreen;\">‘' + esc(".json_encode(basename($interaction_path)).") + '’</span>: lines ignored<br />';
			text.split('\\n').forEach(function(line) { if(line !== '') html += '<span style=\"color:red;\">=> ' + esc(line) + '</span><br />'; });
			box.innerHTML = html + '</p>';
			box.style.display = 'block';
			}
		</script>";
		}
	echo "<p id=\"wait\" style=\"text-align:center; background-color:yellow; color:black;\"><br /><big><b><span class=\"blinking\" style=\"animation-duration:2.4s;\">… Bol Processor console is working …</span></b></big><br />(Don't close this window!)<br /><br />";

	if($instruction == "templates") echo "👉 Creating/updating templates<br /><br />";
	if($instruction == "enter_notes") echo "👉 Entering notes from the MIDI input device.<br /><br />Notes are displayed at the insertion point of your grammar or data.<br />The note convention is chosen in the settings file.<br /><br />👉 You can close this window when done.<br /><br />If it doesn't work, click STOP, then SHOW process, and check connected devices<br />&nbsp;&nbsp;to update the MIDI input.<br /><br />Read <a target=\"_blank\" href=\"https://bolprocessor.org/enter-notes/\">https://bolprocessor.org/enter-notes/</a> for details.<br /><br />";
	echo "<button id=\"stopBtn\" type=\"button\" class=\"produce\" onclick=\"stopProcess();\">Click to STOP</button>";
	if(($file_format == "rtmidi" OR $file_format == "csoundrt" OR $file_format == "scrt" OR $file_format == "osc") AND $instruction <> "enter_notes") {
		if(!empty($start_paused)) {
			// 2026-12-17 The console starts in pause (see $start_paused): "Continue" is a bigger "PLAY" button until it is clicked
			echo "&nbsp;<button id=\"pauseBtn\" type=\"button\" class=\"produce disabled\" disabled onclick=\"pauseProcess();\">Pause</button>";
			echo "&nbsp;<button id=\"continueBtn\" type=\"button\" class=\"produce\" style=\"font-size:115%; font-weight:bold;\" onclick=\"this.textContent = 'Continue'; this.removeAttribute('style'); document.getElementById('startPaused').style.display = 'none'; continueProcess();\">PLAY</button>";
			echo "<span id=\"startPaused\"><br /><br /><b>👉 Set the MIDI controllers, then click <span style=\"color:red;\">PLAY</span></b></span>";
			}
		else {
			echo "&nbsp;<button id=\"pauseBtn\" type=\"button\" class=\"produce\" onclick=\"pauseProcess();\">Pause</button>";
			echo "&nbsp;<button id=\"continueBtn\" type=\"button\" class=\"produce disabled\" disabled onclick=\"continueProcess();\">Continue</button>";
			}
		// Display the date of the performance, written by the console to the "_time" file every 200 ms
		// The console removes from the trace path the characters not accepted by remove_spaces()
		$timefile = preg_replace('/[^A-Za-z0-9():_.,-]/','',"trace_".my_session_id()."_".$project_fullname."_time");
		@unlink($temp_dir.$timefile);
		// _script(Wait for Space): the console creates the "_waitspace" file while it waits, and reads the "_space" file created here (see CheckSpaceBar() in ConsoleMain.c) (2026-11-26)
		$spacefile = str_replace(SLASH,'/',$temp_dir_abs.preg_replace('/_time$/','_space',$timefile));
		@unlink($spacefile);
		echo "<br /><br /><big><b>⏱ <span id=\"perfTime\" style=\"font-family:monospace;\">0:00.0</span><span id=\"perfEnd\" style=\"font-family:monospace;\"></span></b></big>";
		echo "<span id=\"spaceWait\" style=\"display:none;\"><br /><br /><big><b>👉 Waiting for the space bar</b></big>&nbsp;<button id=\"spaceBtn\" type=\"button\" class=\"produce\" onclick=\"pressSpace();\">SPACE</button></span>";
		// Other waits (a note, MIDI Start, Continue or Stop, forever): the console writes their description to the "_wait" file (see ShowWait() in ConsoleMain.c) (2026-11-28)
		echo "<span id=\"otherWait\" style=\"display:none;\"><br /><br /><big><b>👉 Waiting for <span id=\"otherWaitText\"></span></b></big></span>";
		// Messages received from the MIDI input and performed (interaction files): the console writes the latest one to the "_received" file at most once every 2 seconds (see ShowInteractionReceived() in ConsoleMain.c) (2026-12-04)
		echo "<span id=\"received\" style=\"display:none;\"><br /><br /><small>📩 Received: <b><span id=\"receivedText\"></span></b></small></span>";
		// 2026-12-22 Instruments played (real-time Csound, SuperCollider, OSC): the console writes the first note of each one to the "_instrument" file (see ShowInstrumentsSelected() in CsoundRealTime.c), so that one can check the instrument chosen by _ins()
		// Arguments of _ins() not found in the instrument file, whose notes are played by instrument 1: kept until the end, in red
		echo "<span id=\"instrumentWarn\" style=\"display:none;\"><br /><br /><span id=\"instrumentWarnText\"></span></span>";
		echo "<span id=\"instrument\" style=\"display:none;\"><br /><br />🎼 <span id=\"instrumentText\"></span></span>";
		echo "<script>
		function pressSpace() {
			createFile(".json_encode($spacefile).");
			document.getElementById('spaceWait').style.display = 'none';
			}
		document.addEventListener('keydown', function(event) {
			if(event.key !== ' ' || event.repeat) return;
			const target = event.target;
			if(target && (target.tagName == 'INPUT' || target.tagName == 'TEXTAREA' || target.isContentEditable)) return;
			const box = document.getElementById('wait');
			if(box && box.style.display == 'none') return; // The console has finished
			event.preventDefault(); // Don't click the focused button or scroll the page
			pressSpace();
			});
		</script>";
		echo "<script>
		(function() {
			const url = 'time_poll.php?file=' + encodeURIComponent(".json_encode($timefile).");
			const display = document.getElementById('perfTime');
			const displayEnd = document.getElementById('perfEnd');
			let lastReceived = 0;
			let lastInstrument = 0;
			const instrumentWarnings = [];
			function colourInstrument(text) {
				// 2026-12-22 Names (between « ») in blue
				const esc = function(t) { return t.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); };
				return esc(text).replace(/« ([^«»]*) »/g,'« <b><span style=\"color:blue;\">\$1</span></b> »');
				}
			function showInstruments(text) {
				// Instruments starting together are separated by ' · '. Arguments of _ins() not found ('_ins(...) not found...') go to a line kept until the end
				const played = [];
				text.split(' · ').forEach(function(part) {
					if(part.indexOf('_ins(') === 0) { if(instrumentWarnings.indexOf(part) < 0) instrumentWarnings.push(part); }
					else played.push(part);
					});
				if(instrumentWarnings.length > 0) {
					document.getElementById('instrumentWarnText').innerHTML = instrumentWarnings.map(function(w) { return '<b><span style=\"color:red;\">👉 ' + colourInstrument(w) + '</span></b>'; }).join('<br />');
					document.getElementById('instrumentWarn').style.display = 'inline';
					}
				if(played.length > 0) {
					document.getElementById('instrumentText').innerHTML = played.map(colourInstrument).join('<br />🎼 ');
					document.getElementById('instrument').style.display = 'inline';
					}
				}
			function colourReceived(text) {
				// 2026-12-17 What was done in red, its source (controller, key, MIDI message: the last parentheses) in black, the names of instruments in blue
				const esc = function(t) { return t.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); };
				const red = function(t) { return '<span style=\"color:red;\">' + esc(t) + '</span>'; };
				let m = text.match(/^(Volume|Reverb|Pan) of instrument ([0-9]+)( \\((.*?)\\))? = ([0-9]+), (.*) (\\(controller [^()]*\\))\$/);
				if(m) return red(m[1]) + ' of instrument ' + m[2] + (m[3] ? ' (<span style=\"color:blue;\">' + esc(m[4]) + '</span>)' : '') + ' = ' + m[5] + ', ' + red(m[6]) + ' ' + esc(m[7]);
				m = text.match(/^(.*?) (\\([^()]*\\))\$/);
				if(m) return red(m[1]) + ' ' + esc(m[2]);
				return red(text); // e.g. Executing “...”
				}
			function format(ms) {
				const tenths = Math.floor(ms / 100);
				const minutes = Math.floor(tenths / 600);
				const seconds = Math.floor((tenths % 600) / 10);
				return minutes + ':' + (seconds < 10 ? '0' : '') + seconds + '.' + (tenths % 10);
				}
			async function pollTime() {
				const box = document.getElementById('wait');
				if(box && box.style.display == 'none') return; // The console has finished
				try {
					const response = await fetch(url, {cache: 'no-store', credentials: 'same-origin'});
					if(response.ok) {
						const result = await response.json();
						if(typeof result.ms === 'number') display.textContent = format(result.ms);
						// Expected end of the performance (of the current item if there are several)
						if(typeof result.end === 'number' && result.end > 0) displayEnd.textContent = ' / ' + format(result.end);
						const spaceWait = document.getElementById('spaceWait');
						if(spaceWait) spaceWait.style.display = result.space ? 'inline' : 'none';
						const otherWait = document.getElementById('otherWait');
						if(otherWait) {
							const text = (typeof result.wait === 'string') ? result.wait : '';
							document.getElementById('otherWaitText').textContent = text;
							otherWait.style.display = (text !== '') ? 'inline' : 'none';
							}
						if(typeof result.interaction === 'string' && typeof showInteractionProblems === 'function') showInteractionProblems(result.interaction);
						const received = document.getElementById('received');
						if(received && typeof result.received_n === 'number' && result.received_n !== lastReceived && result.received !== '') {
							// A new message: displayed until the next one (2026-12-17 no longer highlighted)
							lastReceived = result.received_n;
							document.getElementById('receivedText').innerHTML = colourReceived(result.received);
							received.style.display = 'inline';
							}
						const instrument = document.getElementById('instrument');
						if(instrument && typeof result.instrument_n === 'number' && result.instrument_n !== lastInstrument && result.instrument !== '') {
							// Instruments whose first note was just sent: displayed until the next ones
							lastInstrument = result.instrument_n;
							showInstruments(result.instrument);
							}
						}
					}
				catch(error) {}
				window.setTimeout(pollTime, 200);
				}
			pollTime();
			})();
		</script>";
		}
	echo "<br /><br /></p>\n";
	}
echo str_repeat(' ', 10240);  // send extra spaces to fill browser buffer, useful for standalone application
if(ob_get_level() > 0) ob_flush();
flush();

// Display the data being played
if(isset($data_path) AND $data_path <> '' AND ($content = @file_get_contents($data_path)) <> FALSE) {
	if($instruction == "play" OR $instruction == "produce") echo "<p><b>Playing";
	if($instruction == "play-all") echo "<p><b>Playing chunks";
	if($instruction == "expand") echo "<p><b>Expanding";
	if($instruction == "analyze" AND $learn) echo "<p><b>Analysing and learning weights from all items in <span class=\"green-text\">‘".$data_name."’</span>";
	else if($instruction == "analyze" AND $anal) echo "<p><b>Analysing all items in <span class=\"green-text\">‘".$data_name."’</span>";
	else if($instruction == "analyze") echo "<p><b>Analysing";
	if($instruction == "create_set") echo "<p><b>Creating AI training set</b>";
	else if(!$learn AND !$anal) {
		echo ($item <> 0) ? " #".$item : ":";
		echo "</b></p>";
		echo "<p style=\"overflow-wrap:break-word;\"><b>";
		$k = 0;
		foreach(explode(chr(10),$content) as $line) {
			if($k > 800) {
				echo "… … …<br />";
				break;
				}
			$line = recode_tags(trim($line));
			if($line == '') continue;
			if(strlen($line) > 200) $line = substr($line,0,50)."<br />&nbsp;&nbsp;... ... ...<br />".substr($line,-100,100);
			if($line[0] == '[') $line = "<span class=\"turquoise-text\">".$line;
			$line = preg_replace("/\] /","]</span><br /><br />",$line,1);
			echo "<span class=\"green-text\">".$line."</span><br />";
			$k += strlen($line);
			}
		echo "</b></p>";
		}
	}
@unlink($stopfile);
@unlink($panicfile); @unlink($pausefile); @unlink($continuefile);
if(!empty($start_paused)) @file_put_contents($pausefile,"pause"); // 2026-12-17 Read by the console from its start (stop(), ConsoleMain.c)
session_abort();
while(file_exists($stopfile)) { // Probably useless because the file will be deleted when starting the console, see remove(StopfileName) in ConsoleMain.c
	usleep(200000); // 0.2 sec
	}
// Real-time Csound: start the Csound server, or check that it is running with the orchestra of this project (2026-11-16)
// 2026-11-29 Also in real-time OSC with an orchestra making sounds of the movements ($osc_csound_orchestra)
if(($file_format == "csoundrt" OR ($file_format == "osc" AND $osc_csound_orchestra <> '')) AND $instruction <> "help") {
	if($file_format == "osc") $this_orchestra = $osc_csound_orchestra;
	else $this_orchestra = ($csound_orchestra <> '') ? $csound_orchestra : "0-default.orc";
	$csoundrt_message = '';
	if(!csound_ready())
		$csoundrt_message = "Csound ".CSOUND_MIN_VERSION." or later was not found. Reload the project page to check the installation of Csound.";
	else if(!file_exists(csound_resource_path($this_orchestra)))
		$csoundrt_message = "The orchestra file was not found: ".csound_resource_path($this_orchestra);
	else {
		// Linux: the library path is set for Csound, then restored for the console
		$saved_library_path = getenv("LD_LIBRARY_PATH");
		if(!windows_system()) csound_environment($csound_path);
		$csoundrt_ok = csoundrt_start($csound_path.SLASH.$csound_name,csound_resource_path($this_orchestra),$csoundrt_status);
		if(!windows_system()) {
			if($saved_library_path === FALSE) putenv("LD_LIBRARY_PATH");
			else putenv("LD_LIBRARY_PATH=".$saved_library_path);
			}
		if($csoundrt_ok) {
			$csound_orchestra_used = $this_orchestra;
			$csoundrt_log_offset = csoundrt_log_size(); // Csound's messages during this performance will be checked
			if($csoundrt_status <> "running") echo "<p><small><b><span class=\"red-text\">Csound ➡</span></b> The real-time Csound server has been ".$csoundrt_status." with orchestra <span class=\"green-text\">".$this_orchestra."</span> on UDP port ".CSOUND_RT_PORT."</small></p>\n";
			csoundrt_begin_performance();
			if($file_format == "osc") {
				// The console sends to Csound the lines of the instruments of the orchestra, started earlier by the time of its output buffer
				$instruments = oscrt_csound_instruments(csound_resource_path($this_orchestra));
				if($instruments <> '') {
					$osc_csound_options = " --osc-csound ".CSOUND_RT_PORT." --osc-csound-instr ".$instruments." --osc-csound-advance ".min(140,csoundrt_midi_delay(csoundrt_buffers()));
					$command .= $osc_csound_options;
					$osc_csound_on = TRUE;
					echo "<p><small><b><span class=\"red-text\">Csound ➡</span></b> Sounds of the movements with orchestra <span class=\"green-text\">".$this_orchestra."</span>, options added to the command:".$osc_csound_options."</small></p>\n";
					}
				else $csoundrt_message = "Orchestra ".$this_orchestra." defines no numbered instrument";
				}
			}
		else {
			$csoundrt_message = $csoundrt_status;
			$tail = csoundrt_log_tail();
			if($tail <> '') $csoundrt_message .= "<br />Csound said:<br /><small><span class=\"green-text\">".nl2br(htmlspecialchars($tail))."</span></small>";
			}
		}
	if($csoundrt_message <> '' AND $file_format == "osc") {
		// The robot is played without the sounds
		echo "<p><span class=\"red-text\">➡ No sounds with real-time Csound:</span> ".$csoundrt_message."</p>";
		}
	else if($csoundrt_message <> '') {
		echo "<script>[\"warning\",\"wait\"].forEach(function(id) { var el = document.getElementById(id); if(el) el.style.display = \"none\"; });</script>";
		echo "<p><span class=\"red-text\">➡ Real-time Csound could not start:</span> ".$csoundrt_message."</p>";
		die();
		}
	if(ob_get_level() > 0) ob_flush();
	flush();
	}
// 2026-12-18 Real-time OSC: the Python program of the project ("-py.NAME", e.g. the robot horse) is started if it is not running, as START THE ROBOT does.
// A failure is shown and the performance goes on (the messages may also be received by another program). The project page is told, so that its STOP button appears.
if($file_format == "osc" AND in_array($instruction,["produce","produce-all","play","play-all"]) AND !empty($osc_project_path)) {
	$robot_program = oscrt_project_program($osc_project_path);
	if(is_string($robot_program) AND $robot_program <> '' AND oscrt_robot_running() <> $robot_program AND file_exists(resource_path("osc",$robot_program)) AND oscrt_local_destination()) {
		$robot_message = '';
		echo "<p id=\"robot_starting\"><small><b><span class=\"red-text\">Robot ➡</span></b> Starting ‘".htmlspecialchars($robot_program)."’…</small></p>\n";
		if(ob_get_level() > 0) ob_flush();
		flush();
		$robot_ok = oscrt_robot_start($robot_program,$robot_message);
		echo "<script>var rs = document.getElementById('robot_starting'); if(rs) rs.style.display = 'none';</script>";
		if($robot_ok) echo "<p><small><b><span class=\"red-text\">Robot ➡</span></b> ".$robot_message."</small></p>\n";
		else echo "<p><span class=\"red-text\">➡ The robot could not start:</span> ".$robot_message."</p>\n";
		echo "<script>try { if(window.opener && !window.opener.closed) { var om = window.opener.document.getElementById('oscrt_robot_message'); var os = window.opener.document.getElementById('oscrt_robot_stop'); if(om) om.innerHTML = ".json_encode($robot_message)."; if(os) os.style.display = ".($robot_ok ? "''" : "'none'")."; } } catch(e) {}</script>\n";
		if(ob_get_level() > 0) ob_flush();
		flush();
		}
	}
// 2026-12-29 Lights: the simulated stage is opened if it is not (and the lights are sent to this computer), and opened again when it shows the lamps of another
// file or of a former version of this one. The project page is told, so that its STOP button appears.
if($instruction <> "help" AND isset($lights_path) AND strpos($command," --dmx ") !== FALSE AND dmx_stage_autostart($lights_path)) {
	$stage_message = '';
	echo "<p id=\"stage_starting\"><small><b><span class=\"red-text\">Lights ➡</span></b> Opening the stage…</small></p>\n";
	if(ob_get_level() > 0) ob_flush();
	flush();
	$stage_ok = dmx_stage_start($lights_path,$stage_message);
	echo "<script>var ss = document.getElementById('stage_starting'); if(ss) ss.style.display = 'none';</script>";
	if(!$stage_ok AND dmx_stage_busy($stage_message)) $stage_message = "Another program receives the lights on this computer, so the simulated stage is not opened.";
	else if(!$stage_ok) $stage_message = "The simulated stage could not start: ".$stage_message;
	if($stage_ok OR strpos($stage_message,"Another program") === 0) echo "<p><small><b><span class=\"red-text\">Lights ➡</span></b> ".$stage_message."</small></p>\n";
	else echo "<p><span class=\"red-text\">➡</span> ".$stage_message."</p>\n";
	echo "<script>try { if(window.opener && !window.opener.closed) { var om = window.opener.document.getElementById('dmx_stage_message'); var os = window.opener.document.getElementById('dmx_stage_stop'); if(om) om.innerHTML = ".json_encode($stage_message)."; if(os) os.style.display = ".($stage_ok ? "''" : "'none'")."; } } catch(e) {}</script>\n";
	if(ob_get_level() > 0) ob_flush();
	flush();
	}
// 2027-01-01 Sounds of a Yamaha DX7 ("-sy") in real-time MIDI: Dexed is started if it isn't running, one copy per instrument (_synthub.php). If it can't be, the performance goes on, since a real DX7 may be used
if($instruction <> "help" AND strpos($command," -sy ") !== FALSE AND count(dexed_parts($synth_path)) > 0 AND dexed_wanted()) {
	$dexed_message = '';
	echo "<p id=\"dexed_starting\"><small><b><span class=\"red-text\">Dexed ➡</span></b> Checking Dexed…</small></p>\n";
	if(ob_get_level() > 0) ob_flush();
	flush();
	$dexed_result = dexed_prepare($synth_path,$midiport,$dexed_message);
	echo "<script>var ds = document.getElementById('dexed_starting'); if(ds) ds.style.display = 'none';</script>";
	if($dexed_message <> '') echo ($dexed_result === FALSE) ? "<p><span class=\"red-text\">➡ ".$dexed_message."</span></p>\n" : "<p><small><b><span class=\"red-text\">Dexed ➡</span></b> ".$dexed_message."</small></p>\n";
	if(ob_get_level() > 0) ob_flush();
	flush();
	}
// Real-time SuperCollider: start the server if none is running, and load the SynthDefs (2026-11-20)
if($file_format == "scrt" AND $instruction <> "help") {
	$scrt_status = '';
	if(!scrt_start($scrt_status,$sc_file)) {
		echo "<script>[\"warning\",\"wait\"].forEach(function(id) { var el = document.getElementById(id); if(el) el.style.display = \"none\"; });</script>";
		echo "<p><span class=\"red-text\">➡ Real-time SuperCollider could not start:</span> ".$scrt_status."</p>";
		die();
		}
	$table = explode("|",$scrt_status,2);
	// 2026-12-22 Both lines in the same paragraph, without an empty line between them
	$scrt_lines = array();
	if($table[0] == "started") $scrt_lines[] = "The SuperCollider server has been started on UDP port ".SC_RT_PORT;
	if(isset($table[1])) $scrt_lines[] = $table[1];
	if(count($scrt_lines) > 0) echo "<p><small><b><span class=\"red-text\">SuperCollider ➡</span></b> ".implode("<br /><b><span class=\"red-text\">SuperCollider ➡</span></b> ",$scrt_lines)."</small></p>\n";
	$scrt_log_offset = scrt_log_size();
	scrt_begin_performance();
	if(ob_get_level() > 0) ob_flush();
	flush();
	}
// $command = "ASAN_OPTIONS=detect_leaks=0 ".$command; // This is for debugging
$o = NULL;
if(strpos($command," --rtmidi") !== FALSE AND mamp_session_console()) {
	// 2026-12-05 MacOS: Apache outside the user's session (e.g. started by MAMP's helper): the console runs as a launchd job of the session,
	// where it reaches the MIDI server (mac_session_run(), _basic_tasks.php)
	$o = mac_session_run($command,$session_ok);
	// 2026-12-07 If the job could not be started, the console runs as usual and reports the missing MIDI server itself
	if(!$session_ok) $o = NULL;
	}
if($o === NULL) $o = send_to_console($command);
if($file_format == "scrt") {
	scrt_end_performance(); // A server started by the Bol Processor will quit if it is not used for a while
	usleep(300000);
	$csound_report = scrt_errors_report($scrt_log_offset);
	}
if($file_format == "csoundrt" OR $osc_csound_on) {
	csoundrt_end_performance(); // The server will quit if it is not used for a while
	usleep(300000); // Let Csound write its last messages
	$csound_report = csound_errors_report(csound_errors_summary(csoundrt_log_since($csoundrt_log_offset)),$csound_file,$csound_orchestra_used);
	}
echo "<hr style=\"border: 1px solid black;\">";
session_reset();

echo "<link rel=\"stylesheet\" href=\"bp.css?v=".time()."\" />\n";
// The "v=" forces this stylesheet to replace the previous one
echo "<link rel=\"stylesheet\" href=\"skin".$skin.".css\" />\n";
echo phpdesktop_style(); // 2026-11-22

$n_messages = count($o);
$no_error = FALSE;
foreach($o as $mssg) {
	if(str_starts_with($mssg,"Errors: 0")) {
		$no_error = TRUE;
		break;
		}
	}

if($instruction == "help") {
	foreach($o as $mssg) echo clean_up_encoding(FALSE,TRUE,$mssg)."<br />";
	die();
	}

if(replaced_by_newer_run()) die();
$time_end = time() + $max_sleep_time_after_bp_command;
while(!file_exists($donefile)) {
	if(replaced_by_newer_run()) die();
	if(time() > $time_end) {
		echo "<p><span class=\"red-text\">Maximum time (".$max_sleep_time_after_bp_command." seconds) spent waiting for the 'done.txt' file… The process is incomplete!</span></p>";
		break;
		}
	sleep(1);
	}
sleep(1);
if(replaced_by_newer_run()) die();
@unlink($donefile);
$content_trace = '';
if(file_exists($tracefile)) {
	$content_trace = file_get_contents($tracefile,TRUE);
	clean_up_file_to_html($tracefile); // Creates the HTML file of $trace_link
	}
$trace_link = str_replace(".txt",".html",$trace_link);
$output = str_replace(SLASH,'/',$output);
if($file_format == "data" AND ($instruction == "produce" OR $instruction == "produce-all") AND $output <> '' AND file_exists($output) AND $settings_path <> '' AND file_exists($settings_path)) {
	// 2026-12-29 Setting "Write notes as played": the console has applied serial tools, transpositions and key expansions; rests are now made undetermined - by Claude
	$this_settings = json_decode(file_get_contents($settings_path),TRUE);
	if(intval($this_settings['WritePlayedNotes']['value'] ?? 0) > 0) {
		$this_options = " -se ".minimise_quote_path($settings_path);
		if($tonality_file <> '' AND file_exists(tonality_resource_path($tonality_file))) $this_options .= " -to ".minimise_quote_path(tonality_resource_path($tonality_file));
		$minimise_output = minimise_output_file($output,$this_options);
		if($minimise_output['nbre'] > 0) echo "<p>👉 ".$minimise_output['nbre']." rest".($minimise_output['nbre'] > 1 ? "s are" : " is")." now undetermined (<b>_rest</b>) in the score, with the same durations</p>";
		if($minimise_output['error'] <> '') echo "<p>👉 Some rests are left as they are: ".htmlspecialchars($minimise_output['error'])."</p>";
		}
	}

echo '<script>
["warning","wait","miwait","cswait"].forEach(function(id) {
  var el = document.getElementById(id);
  if (el) el.style.display = "none";
});
</script>';

if(!$no_error AND strlen($content_trace) > 4) {
	echo "<p class=\"attention\"><big><span class=\"red-text\"><b>Errors found… </b></span> ";
	echo "Check the <a class=\"linkdotted\" onclick=\"window.open('".nice_url($trace_link)."','errors','width=800,height=500,left=400'); return false;\" href=\"".$trace_link."\">error trace</a> file!</big></p>";
	}
echo "<p>";

if($output <> '') {
	if($file_format == "csound") $output_link = $download_link = nice_url($score_file);
	else if($file_format == "midi") $output_link = $download_link = '';
	else if($file_format == "eventlist") {
		$output_link = "view_csv.php?file=".urlencode($eventlist_file);
		$download_link = $eventlist_file;
		$output_dir = dirname($eventlist_file);
		}
	else $output_link = $download_link = str_replace(SLASH,'/',clean_up_file_to_html($output));
	if($output_link <> '') echo "<span class=\"red-text\">➡</span> Read the <a class=\"linkdotted\" onclick=\"window.open('".$output_link."','".rand(10000,99999)."','width=800,height=400,left=300'); return false;\" href=\"".$output_link."\">output file</a> (or <a class=\"linkdotted\" href=\"".$download_link."\" download>download it</a>)<br />";
	if($file_format == "eventlist") {
		if($objects_path <> '') {
			$objects_json = "proto-".basename(str_replace("-so.",'',$objects_path)).".json";
			echo "<span class=\"red-text\">➡</span> Download the <a class=\"linkdotted\" href=\"".$output_dir."/".$objects_json."\" download>".$objects_json."</a> sound-object protoypes file<br />";
			}
		foreach(files_created_since($output_dir.SLASH."instr-*.json",$time_begin) as $ins_file) {
			$ins_name = basename($ins_file);
			echo "<span class=\"red-text\">➡</span> Download the <a class=\"linkdotted\" href=\"".$output_dir."/".$ins_name."\" download>".$ins_name."</a> Csound instrument file<br />";
			}
		foreach(files_created_since($output_dir.SLASH."*.scl",$time_begin) as $scl_file) {
			$scl_name = basename($scl_file);
			$kbm_name = str_replace(".scl",".kbm",$scl_name);
			echo "<span class=\"red-text\">➡</span> Download the <a class=\"linkdotted\" href=\"".$output_dir."/".$scl_name."\" download>".$scl_name."</a> and <a class=\"linkdotted\" href=\"".$output_dir."/".$kbm_name."\" download>".$kbm_name."</a> scale files<br />";
			}
		}
	}
if(file_exists($trace_link) AND strlen($content_trace) > 20)
	echo "<span class=\"red-text\">➡</span> Read the <a class=\"linkdotted\" onclick=\"window.open('".nice_url($trace_link)."','trace','width=800,height=600,left=400'); return false;\" href=\"".$trace_link."\">trace file</a> (or <a class=\"linkdotted\" href=\"".nice_url($trace_link)."\" download>download it</a>)";
echo "</p>";

if(!empty($lights_output)) echo dmx_file_links($lights_output); // 2026-12-29
if($file_format == "midi" AND $instruction <> "create_set" AND file_exists($midi_file) AND filesize($midi_file) > 59) {
	if($midi_player <> "SpessaSynth" AND !is_connected()) {
		echo "<p style=\"color:red;\">➡ Cannot find the MIDI file player “cdn.jsdelivr.net”… Are you connected to the Internet?</p>";
		echo "<p><a href=\"".nice_url($midi_file)."\" download>Download the MIDI file</a></p>";
		}
	else echo midifile_player(nice_url($midi_file),'',25,0);
	}

if($instruction == "create_set" AND $training_set_folder <> '') {
	check_training_folder($training_set_folder);
	$number_zip = zip_this_folder($training_set_folder);
	if($number_zip > 0)
		echo "<hr><p><big>👉 Download <a href=\"".$training_set_folder.".zip\">zipped AI training set</a> (".(($number_zip - 1) / 4)." samples)</big></p><hr>";
	}

// Display links to images if any
if($instruction <> "templates") {
	echo "<table style=\"background-color:snow; color:black; padding:0px;\"><tr>";
	$images_per_row = 6;
	$column = 0;
	foreach(scandir($temp_dir_abs) as $thisfile) {
		$suffix = trace_image_suffix($thisfile,$project_fullname);
		if($suffix === FALSE) continue;
		echo "<td style=\"border-radius: 6px; border: 4px solid Gold; background-color:azure; color:black;vertical-align:middle; text-align: center; padding:8px; margin:0px;\">";
		// $suffix is "<number>-<time>.html" or "<number>.html"
		$table_number = explode('-',str_replace(".html",'',$suffix));
		$number = $table_number[0];
		$image_time = isset($table_number[1]) ? $table_number[1]."s" : '';
		$WidthMax = $HeightMax = 0;
		$image_content = (string)@file_get_contents($temp_dir_abs.$thisfile);
		if(isset($_SERVER['PHPDESKTOP_VERSION']) AND str_contains($image_content,"px arial\";")) {
			// 2026-11-22 In the standalone application (PHP Desktop), Arial is shown as empty boxes on MacOS, so the canvas gets the font of the buttons, see phpdesktop_style() - by Claude
			$image_content = preg_replace('/(ctx\.font = "[0-9]+px) arial";/','$1 \'Helvetica Neue\', Helvetica, Arial, sans-serif";',$image_content);
			@file_put_contents($temp_dir_abs.$thisfile,$image_content);
			}
		foreach(explode(chr(10),$image_content) as $line) {
			if(str_contains($line,"canvas.width")) $WidthMax = intval(explode("=",$line)[2]) + 10;
			if(str_contains($line,"canvas.height")) $HeightMax = intval(explode("=",$line)[2]);
			}
		$link = $temp_dir.$thisfile;
		$left = 10 + (100 * $column); // Windows of successive images are shifted to the right
		$window_height = ($HeightMax < 600) ? $HeightMax + 60 : 600;
		$window_width = ($WidthMax < 1200) ? $WidthMax + 20 : 1200;
		echo "<a class=\"darkblue-text\" onclick=\"window.open('".nice_url($link)."','".rand(10000,99999)."','width=".$window_width.",height=".$window_height.",left=".$left."'); return false;\" href=\"".nice_url($link)."\">Image ".$number."</a><br />".$image_time;
		if(check_image($link) <> '') {
			$bad_image = TRUE;
			echo " <span class=\"red-text\"><b>*</b></span>";
			}
		echo "&nbsp;";
		echo "</td>";
		if(++$column == $images_per_row) {
			$column = 0;
			echo "</tr><tr>";
			}
		}
	echo "</tr></table>";
	echo "<br />";
	}

// Process Csound score if possible
if($no_error AND $file_format == "csound") {
	if($csound_orchestra == '') {
		$csound_orchestra = "0-default.orc";
		echo "<p><span class=\"red-text\">➡</span> Csound orchestra file was not specified. I tried the default orchestra: <span class=\"green-text\">".csound_resource_path($csound_orchestra)."</span>.</p>";
		}
	if(!file_exists(csound_resource_path($csound_orchestra))) {
		echo "<p><span class=\"red-text\">➡</span> No orchestra file has been found here: <span class=\"green-text\">".csound_resource_path($csound_orchestra)."</span>. Csound will not create a sound file.</p>";
		}
	else {
		// We change the name of the sound file every time to force the browser to refresh the audio tag
		$sound_file_link = str_replace(".sco",'',$score_file)."@".rand(10000,99999).".wav";
		$table = explode(SLASH,$score_file);
		$csound_file_name = end($table);
		$project_name = str_replace(".sco",'',$csound_file_name);
		$dir = str_replace($csound_file_name,'',$score_file);
		// Delete the sound files of previous runs
		foreach(scandir($dir) as $thisfile) {
			$table = explode('.',$thisfile);
			if(end($table) == "wav" AND explode('@',$table[0])[0] == $project_name) @unlink($dir.$thisfile);
			}
		if(!file_exists($score_file))
			echo "<p><span class=\"red-text\">➡</span> The score file (".$score_file.") was not found by Csound.</p>";
		else if(!csound_ready())
			echo "<p><span class=\"red-text\">➡</span> Csound ".CSOUND_MIN_VERSION." or later was not found. Reload the project page to check the installation of Csound.</p>";
		else {
			sleep(1);
			$time_start = time();
			// Linux: remove XAMPP's /opt/lampp/lib so Csound uses the system libraries, or use those next to Csound
			if(!windows_system()) csound_environment($csound_path);
			$trace_csound = $temp_dir_abs."trace_csound.txt";
			// $csound_path is absolute on all systems (2026-11-14)
			$command = "\"".$csound_path.SLASH.$csound_name."\"".csound_sample_option()." --wave -o ".$sound_file_link." ".csound_resource_path($csound_orchestra)." ".$score_file." 2>".$trace_csound;
			$command_show = $command;
			if(windows_system()) {
				// 2026-12-24 windows_command() adds "cmd /c", which removes the first and last quotes of a line holding more than two:
				// since the quoted "--env:SSDIR+=..." (2026-11-19) the line began with C:\Program Files\... unquoted ("'C:\Program' is not recognized").
				// Every path is quoted, and exec() runs it as cmd.exe /s /c "COMMAND", which keeps the inner quotes - by Claude
				$win_path = function($path) {
					global $absolute_application_path;
					$path = str_replace(array("..".SLASH,"../"),$absolute_application_path,$path);
					return "\"".str_replace('/',"\\",$path)."\"";
					};
				$command = $win_path($csound_path.SLASH.$csound_name).csound_sample_option()." --wave -o ".$win_path($sound_file_link)." ".$win_path(csound_resource_path($csound_orchestra))." ".$win_path($score_file)." 2>".$win_path($trace_csound);
				$command_show = $command;
				}
			echo "<p><small><b><span class=\"red-text\">Csound ➡</span></b> ".$command_show."</small></p>";
			exec($command,$result_csound,$return_var);
			$csound_orchestra_used = $csound_orchestra;
			$csound_report = csound_errors_report(csound_errors_summary(@file_get_contents($trace_csound)),$csound_file,$csound_orchestra);
			if($return_var <> 0) {
				echo "<p><span class=\"red-text\">➡</span> Csound returned error code <span class=\"red-text\">‘".$return_var."’</span>.<br /><i>Maybe you are trying to use instruments that do not match</i> <span class=\"green-text\">‘".$csound_orchestra."’</span></p>";
				}
			else {
				$time_spent = time() - $time_start;
				if($time_spent > 10)
					echo "<p><span class=\"red-text\">➡</span> Sorry for the long time (".$time_spent." seconds) waiting for Csound to complete the conversion…</p>";
				echo "<audio controls class=\"shadow\"><source src=\"".$sound_file_link."\" type=\"audio/wav\">Your browser does not support the audio tag.</audio>";
				echo "<p><a target=\"_blank\" href=\"".nice_url($sound_file_link)."\" download>Download this sound file</a> (<span class=\"green-text\">".nice_url($sound_file_link)."</span>)</p>";
				echo "<p><span class=\"red-text\">➡</span> If you hear garbage sound or silence it may be due to a mismatch between Csound score and orchestra<br />&nbsp;&nbsp;&nbsp;or some overflow in Csound…</p>";
				}
			}
		}
	}

if(replaced_by_newer_run()) die();
$terminated = (file_exists($stopfile) OR file_exists($panicfile));
@unlink($pausefile); @unlink($continuefile);
@unlink($stopfile);
$time_stopped = '';
if(isset($timefile)) {
	// 2026-12-17 Problems of the interaction file, in case the performance ended before they were polled
	$interactionfile = $temp_dir.preg_replace('/_time$/','_interaction',$timefile);
	$interaction_problems = trim((string)@file_get_contents($interactionfile));
	if($interaction_problems <> '') echo "<script>if(typeof showInteractionProblems === 'function') showInteractionProblems(".json_encode($interaction_problems).");</script>";
	@unlink($interactionfile);
	}
if(isset($timefile)) {
	// When the performance is stopped, the console keeps the "_time" file with the date at which it stopped
	// It contains the date and the expected end (milliseconds)
	$content = trim((string)@file_get_contents($temp_dir.$timefile));
	if($terminated AND preg_match('/^([0-9]+)(?:\s+(-?[0-9]+))?$/',$content,$match)) {
		$time_stopped = format_performance_time((int)$match[1]);
		if(isset($match[2]) AND (int)$match[2] > 0) $time_stopped .= " of ".format_performance_time((int)$match[2]);
		}
	@unlink($temp_dir.$timefile);
	}
if($terminated AND $instruction <> "enter_notes") {
	echo "<p class=\"attention\"><big>👉 <span style=\"color:red;\">The process has been interrupted";
	if($time_stopped <> '') echo " at</span> ⏱ ".$time_stopped;
	else echo "</span>";
	echo "</big></p>";
	}

if(file_exists($trace_prefix."_capture")) {
	echo "<p>👉 Reload the <span class=\"green-text\">".$project_fullname."</span> project to see <span class=\"red-text\">captured MIDI events</span> at the end of the data…</p>";
	}

// Write the "Show process" page
$handle = FALSE;
if($n_messages > 30000) echo "<p><span class=\"red-text\">➡</span> Too many messages produced! (".$n_messages.")</p>";
else if($result_file <> '' AND ($handle = fopen($result_file,"w"))) {
	$header = "<!DOCTYPE HTML>";
	$header .= "<html lang=\"en\">";
	$header .= "<head>\n";
	$header .= "<meta content=\"text/html; charset=utf-8\" http-equiv=\"Content-Type\" />\n";
	$header .= "<link rel=\"stylesheet\" href=\"".$bp_application_path."php/bp-light.css\" />\n";
	$header .= "<title>".$result_file."</title>\n";
	$header .= midi_player_script($bp_application_path."php/")."\n";
	$header .= "<script src=\"https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js\"></script>\n";
	$header .= "<style>
		body, p {
			overflow-wrap: anywhere;
			word-break: break-word;
			}
		</style>\n";
	$header .= "</head><body>\n";
	fwrite($handle,$header."\n");
	fwrite($handle,"<h2 id=\"midi\">".$grammar_name."</h2>\n");
	fwrite($handle,"<small>Results as per ".date('Y-m-d H:i:s')."</small><br />\n");
	if(file_exists($project_name.".wav")) {
		fwrite($handle,"<p><b>Csound:</b></p><audio controls class=\"shadow\"><source src=\"".$project_name.".wav\" type=\"audio/wav\">Your browser does not support the audio tag.</audio><p>\n");
		if(file_exists($project_name.".sco"))
			fwrite($handle,"<br /><a target=\"_blank\" href=\"".$project_name.".sco\" download>Download Csound score</a> (<span class=\"green-text\">".$project_name.".sco</span>)<br />");
		fwrite($handle,"<a target=\"_blank\" href=\"".$project_name.".wav\" download>Download this sound file</a> (<span class=\"green-text\">".$project_name.".wav</span>)</p>");
		}
	if(file_exists($project_name.".mid") AND filesize($project_name.".mid") > 59)
		fwrite($handle,midifile_player(str_replace(SLASH,'/',$project_name.".mid"),'',25,0)."\n");
	if(file_exists($project_name.".html"))
		fwrite($handle,"<p><span class=\"red-text\">➡</span> Read the <a class=\"linkdotted\" onclick=\"window.open('".$project_name.".html','".$file_format."','width=800,height=700,left=300'); return false;\" href=\"".$project_name.".html\">data file</a> (or <a class=\"linkdotted\" href=\"".nice_url($project_name).".bpda\" download>download it</a>)</p>\n");
	fwrite($handle,"<p><b>Messages:</b></p>\n");
	}

// Csound: orchestra used, and errors showing that the instruments may not match the orchestra (2026-11-16)
if($csound_orchestra_used <> '') {
	$o[] = "Csound orchestra used: ".$csound_orchestra_used;
	$n_messages = count($o);
	}
if(count($csound_report) > 0) {
	// Only the first line pulses, the details are stable
	echo "<p class=\"attention\"><span class=\"red-text\">⚠️ ".$csound_report[0]."</span></p>";
	echo "<p><small>";
	for($i = 1; $i < count($csound_report); $i++) echo ($i > 1 ? "<br />" : '').$csound_report[$i];
	echo "</small></p><hr>";
	}

// Display the first and last messages, and collect the results of analysis
$weights_file_path = '';
$created_templates = FALSE;
$warnings = 0;
if($n_messages > 0) {
	$analyzing_success = $analyzing_failure = FALSE;
	for($i = 0; $i < $n_messages; $i++) {
		$mssg = trim($o[$i]);
		if($mssg == '') continue;
		$mssg = clean_up_encoding(FALSE,TRUE,$mssg);
		$mssg = str_replace(['<','>'],["&lt;","&gt;"],$mssg);
		if(str_starts_with($mssg,"=&gt; ")) {
			$warnings++;
			$mssg = "<font color=\"red\">".str_replace("=&gt; ",'',$mssg)."</font>";
			}
		// Show URLs and paths in small blue characters
		if(preg_match("/https?:\/\//u",$mssg))
			$mssg = preg_replace("/(https?:\/\/.+)$/u","<font color=#007BFF><small>$1</small></font>",$mssg);
		else if(preg_match("/^(Csound orchestra named in this file|Csound orchestra used): /u",$mssg))
			// Orchestra names are displayed like paths (2026-11-16)
			$mssg = preg_replace("/^(Csound orchestra named in this file|Csound orchestra used): (.+)$/u","$1: <font color=#007BFF><small>$2</small></font>",$mssg);
		else
			$mssg = preg_replace(["/(C:.+)$/u","/(\.\.\/.+)$/u"],"<font color=#007BFF><small>$1</small></font>",$mssg);
		if($mssg == null OR $mssg == "(null)") continue;
		if(str_contains($mssg,"Creating new weights file:"))
			$weights_file_path = trim(str_replace("Creating new weights file:",'',$mssg));
		if(str_contains($mssg,"templates have been produced")) $created_templates = TRUE;
		if(str_contains($mssg,"Analyzing item") OR str_contains($mssg,"Analyzing new"))
			$analyzing_failure = $analyzing_success = TRUE;
		if($analyzing_failure AND str_contains($mssg,"rejected by")) {
			$failed_parsing++;
			$analyzing_failure = FALSE;
			}
		if($analyzing_success AND ($this_count = substr_count($mssg,"accepted by")) > 0) {
			$success_parsing += $this_count;
			$analyzing_success = FALSE;
			}
		$failed_template += substr_count($mssg,"matched no template");
		if($handle) fwrite($handle,$mssg."<br />\n");
		if($i == 7) echo "… … …<br />";
		if($i < 7 OR $i > ($n_messages - 4)) echo $mssg."<br />";
		}
	if($handle) {
		if($bad_image) echo "<p>(<span class=\"red-text\"><b>*</b></span>) Syntax error in image: negative argument</p>";
		echo "<p style=\"font-size:larger;\"><input class=\"save big\" onclick=\"window.open('".nice_url($result_file)."','".$grammar_name."_".rand(0,99)."_result','width=600,height=600,left=100'); return false;\" type=\"submit\" value=\"Show process (".$n_messages." lines)\">";
		if($warnings > 0) echo " <span class=\"blinking\">=> ".$warnings." warning".($warnings > 1 ? "s" : "")."</span>";
		fwrite($handle,"</body>\n");
		fclose($handle);
		chmod($result_file,$permissions);
		}
	}
else echo "<p>No message produced…";
if($trace_csound <> '' AND file_exists($trace_csound)) {
	$trace_csound_link = str_replace(SLASH,'/',$temp_dir."trace_csound.txt");
	echo "&nbsp;<input class=\"save big\" onclick=\"window.open('".nice_url($trace_csound_link)."','".$grammar_name."_".rand(0,99)."_result','width=800,height=600,left=100'); return false;\" type=\"submit\" value=\"Show Csound trace\">";
	}
echo "</p>";

if($success_parsing > 0) echo "<p><big>✅&nbsp;&nbsp;".$success_parsing." item(s) successfully parsed</big></p>";
if($failed_parsing > 0) echo "<p><big>❌&nbsp;&nbsp;".$failed_parsing." item(s) failed in the parsing after matching a template</big></p>";
if($failed_template > 0) echo "<p><big>❌&nbsp;&nbsp;".$failed_template." item(s) matched no template</big></p>";
if($weights_file_path <> '' AND $learn) echo "<p><big>👉  New weights are saved in ".$weights_file_path."</big><br />&nbsp;&nbsp;&nbsp;&nbsp;(Click the button below the grammar)</p>";
if($created_templates) echo "<p><big>👉  Templates have been created. Click the “<span class=\"green-text\">output file</span>” link!</big></p>";

if($instruction == "enter_notes" AND $warnings == 0 AND file_exists($trace_notes_file) AND filesize($trace_notes_file) > 2) {
	// 2026-12-30 The file is kept, as the project page may not have read the last notes yet
	echo "<script>window.close();</script>";
	}
if(replaced_by_newer_run()) die(); // Otherwise this "_stop" file would stop the console of the newer run
$handle = fopen($stopfile,"w");
if($handle) fclose($handle);

function replaced_by_newer_run() {
	// 2026-12-15 TRUE if the same project has been started again in this session: its files ("_stop", "_done"...) now belong to the newer run
	global $runfile,$this_run;
	if($this_run == '' OR !file_exists($runfile)) return FALSE;
	$latest_run = @file_get_contents($runfile);
	return ($latest_run <> '' AND $latest_run !== FALSE AND $latest_run <> $this_run);
	}

function die_with_close_link($message) {
	echo $message;
	echo "<p style=\"text-align:center; width:90%;\"><big>👉&nbsp;&nbsp;<a href=\"\" onclick=\"window.close();\">Close this page</a></big></p>";
	echo "</div>";
	die();
	}

function wait_while_exists($file,$seconds) {
	// Waits until $file no longer exists, at most $seconds. Returns FALSE on timeout
	$time_end = time() + $seconds;
	while(file_exists($file)) {
		if(time() > $time_end) return FALSE;
		usleep(100000); // 0.1 sec
		}
	return TRUE;
	}

function trace_image_suffix($thisfile,$project_fullname) {
	// If $thisfile is an image of this project in this session, e.g. "trace_<session>_<project>_image_<number>-<time>.html",
	// returns the part following "image", otherwise FALSE
	$table = explode('_',$thisfile);
	if($table[0] <> "trace" OR !isset($table[2]) OR $table[1] <> my_session_id()) return FALSE;
	if(!str_contains($thisfile,$project_fullname)) return FALSE;
	for($i = 2; $i < (count($table) - 1); $i++)
		if($table[$i] == "image") return $table[$i + 1];
	return FALSE;
	}

function files_created_since($pattern,$time) {
	// Files matching $pattern modified since $time, newest first
	$files = array_filter(glob($pattern) ?: [],fn($file) => filemtime($file) >= $time);
	usort($files,fn($a,$b) => filemtime($b) <=> filemtime($a));
	return $files;
	}

function format_performance_time($ms) {
	// Same format as the clock displayed during the performance, e.g. "1:05.4"
	$tenths = intdiv($ms,100);
	return intdiv($tenths,600).":".sprintf("%02d",intdiv($tenths % 600,10)).".".($tenths % 10);
	}

function check_image($link) {
	$result = '';
	$content = @file_get_contents($link);
	if(MB_CONVERT_OK) $content = mb_convert_encoding($content,'UTF-8','UTF-8');
	if($content) {
		$content = str_replace(chr(13).chr(10),chr(10),$content);
		$content = str_replace(chr(13),chr(10),$content);
		$pos1 = $pos2 = 0;
		if((is_integer($pos1 = strrpos($content,",-")) OR is_integer($pos2 = strrpos($content,"(-"))) AND is_integer($pos3 = strpos($content,"//"))) {
			if($pos1 > $pos3 OR $pos2 > $pos3) $result = "negative argument";
			}
		}
	return $result;
	}

function check_training_folder($folder) {
	$rootPath = realpath($folder);
	foreach(scandir($folder) as $thisfile) {
		$ext = pathinfo($thisfile,PATHINFO_EXTENSION);
		if($ext == "txt" OR $ext == "tab" OR $ext == "tsv") {
			$table = explode('.',$thisfile);
			$midifile = $rootPath.SLASH.$table[0].".mid";
			if(!file_exists($midifile) AND !str_contains($thisfile,"_units.txt")) {
				echo "<span class=\"red-text\">➡</span> Deleting invalid sample ‘<span class=\"green-text\">".$thisfile."</span>’<br />";
				unlink($rootPath.SLASH.$thisfile);
				}
			}
		}
	}

?>
