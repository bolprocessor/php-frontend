<?php
// Lights (DMX512) controlled together with real-time MIDI, Csound, SuperCollider or OSC (2026-12-29) - by Claude
// A grammar or data names a lights file with a line "-li.NAME" on top: the lamps, and their cues, which are the time-objects having the same names (see DMX.c).
// The console gets it with option "-li", and sends the levels by Art-Net ("--dmx HOST:PORT") or sACN ("--dmx sacn:HOST:PORT", "--dmx sacn" = multicast): dmx_option(), called by produce.php.
// The address is set for each machine with the form of dmx_line(), shown below the MIDI ports of real-time formats (display_midi_ports()),
// saved by dmx_settings.php in _settings.php: $dmx_protocol ("artnet" or "sacn"), $dmx_host ("" = multicast, sACN only), $dmx_port, $dmx_delay (ms, added to the latency of the sound), $dmx_off ("1" = lights not sent).
// "osc_resources/stage.py" shows the lamps in a window without any equipment: START THE STAGE (dmx_stage.php) runs it as the robots are (_oscrt.php).
// PRODUCE and PLAY open it when the lights are sent to this computer (dmx_stage_autostart()).
// When the output is a MIDI file, a Csound score or an event list, the cues and levels are written to files (dmx_file_option(), dmx_file_links()).
// The cues of a lights file may also hold messages for a lighting desk (lines "0% osc ..." and "0% msc go 12", see DMX.c): OSC messages are sent to $cue_osc_host and $cue_osc_port
// ("--cue-osc HOST:PORT"), MIDI Show Control messages to the MIDI outputs. A file may describe messages only: lights_content() tells what it contains.
// The page of a lights file is lights.php.

if(!defined("DMX_DEFAULT_PORT")) {
	define("DMX_DEFAULT_PORT",6454); // Art-Net
	define("SACN_DEFAULT_PORT",5568);
	define("DMX_DEFAULT_HOST","127.0.0.1");
	define("DMX_MAX_DELAY",5000); // ms
	}

function dmx_settings() {
	global $dmx_protocol, $dmx_host, $dmx_port, $dmx_delay, $dmx_off;
	$protocol = (isset($dmx_protocol) AND $dmx_protocol == "sacn") ? "sacn" : "artnet";
	$host = isset($dmx_host) ? trim($dmx_host) : DMX_DEFAULT_HOST;
	if($host == '' AND $protocol == "artnet") $host = DMX_DEFAULT_HOST;
	$port = (isset($dmx_port) AND intval($dmx_port) > 0 AND intval($dmx_port) < 65536) ? intval($dmx_port) : dmx_default_port($protocol);
	if($host == '') $port = SACN_DEFAULT_PORT; // Multicast
	$delay = isset($dmx_delay) ? max(-DMX_MAX_DELAY,min(DMX_MAX_DELAY,intval($dmx_delay))) : 0;
	return array('protocol' => $protocol,'host' => $host,'port' => $port,'delay' => $delay,'on' => !(isset($dmx_off) AND $dmx_off == "1"));
	}

function lights_content($path) {
	// What a lights file describes: 'fixtures', 'osc' and 'msc' (messages for a lighting desk), TRUE or FALSE
	$text = ($path <> '' AND is_file($path)) ? (string)@file_get_contents($path) : '';
	$message = '/^[ \t]*(?:[0-9.]+[ \t]*(?:%|ms|s)|on[ \t]+[a-z]+)[ \t:=]+';
	return array('fixtures' => (preg_match('/^[ \t]*fixture[ \t]/mi',$text) == 1),'osc' => (preg_match($message.'osc[ \t]/mi',$text) == 1),'msc' => (preg_match($message.'msc[ \t]/mi',$text) == 1));
	}

function cue_osc_settings() {
	// Address of the desk receiving the OSC messages of the cues. 'host' is '' if it is not set
	global $cue_osc_host, $cue_osc_port;
	$host = isset($cue_osc_host) ? trim($cue_osc_host) : '';
	$port = (isset($cue_osc_port) AND intval($cue_osc_port) > 0 AND intval($cue_osc_port) < 65536) ? intval($cue_osc_port) : 0;
	return array('host' => ($port > 0) ? $host : '','port' => $port);
	}

function cue_osc_valid($host,$port) {
	// '' if this address is acceptable (or empty), otherwise the reason
	if($host == '' AND $port == '') return '';
	if(!preg_match('/^[A-Za-z0-9._-]{1,200}$/',$host) OR $host[0] == '-') return "The address of the lighting desk must be a name or an IP address, e.g. 192.168.1.60";
	if(!ctype_digit($port) OR intval($port) < 1 OR intval($port) > 65535) return "The port of the lighting desk must be a number from 1 to 65535. It is found in the settings of the desk, often 8000";
	if(dmx_local_host($host) AND in_array(intval($port),[CSOUND_RT_PORT,SC_RT_PORT])) return "The port of the lighting desk is used by real-time Csound or SuperCollider";
	return '';
	}

function dmx_default_port($protocol) {
	return ($protocol == "sacn") ? SACN_DEFAULT_PORT : DMX_DEFAULT_PORT;
	}

function dmx_valid($protocol,$host,$port,$delay) {
	// '' if these settings are acceptable, otherwise the reason
	if($host == '' AND $protocol == "sacn") { // Multicast
		if($port <> (string)SACN_DEFAULT_PORT) return "Without an address, sACN is sent to all receivers, on port ".SACN_DEFAULT_PORT." only";
		}
	else if(!preg_match('/^[A-Za-z0-9._-]{1,200}$/',$host) OR $host[0] == '-') return "The address must be a name or an IP address, e.g. 127.0.0.1 for this computer";
	if(!ctype_digit($port) OR intval($port) < 1024 OR intval($port) > 65535) return "The port must be a number from 1024 to 65535 (".DMX_DEFAULT_PORT." for Art-Net, ".SACN_DEFAULT_PORT." for sACN)";
	if(!preg_match('/^-?[0-9]{1,5}$/',$delay) OR abs(intval($delay)) > DMX_MAX_DELAY) return "The delay must be a number of milliseconds from -".DMX_MAX_DELAY." to ".DMX_MAX_DELAY;
	if(dmx_local_host($host)) {
		if(in_array(intval($port),[CSOUND_RT_PORT,SC_RT_PORT])) return "This port is used by real-time Csound or SuperCollider";
		if(intval($port) == oscrt_destination()['port'] AND oscrt_local_destination()) return "This port is the destination of real-time OSC: choose another one";
		if(intval($port) == oscin_settings()['port']) return "This port is that of OSC input: choose another one";
		}
	return '';
	}

function dmx_local_host($host) {
	return in_array(strtolower($host),array("127.0.0.1","localhost"));
	}

function lights_need_python($lights_file,$file_format) {
	// TRUE if the box of Python (check_osc()) should be shown because the simulated stage can't be started
	return (isset($lights_file) AND $lights_file <> '' AND in_array($file_format,["rtmidi","csoundrt","scrt","osc"]) AND !python_status()['ok']);
	}

function dmx_sound_latency($file_format) {
	// Time (ms) between the date of a score line and its sound, as given to option --csoundrt-delay (produce.php): the lights come with the sound
	if($file_format == "csoundrt") return csoundrt_midi_delay(csoundrt_buffers());
	if($file_format == "scrt") return 12;
	return 0;
	}

function dmx_address($d) {
	// Argument of option --dmx
	if($d['protocol'] == "sacn" AND $d['host'] == '') return "sacn";
	return ($d['protocol'] == "sacn" ? "sacn:" : '').$d['host'].($d['port'] <> dmx_default_port($d['protocol']) ? ":".$d['port'] : '');
	}

function dmx_file_names($output_file) {
	// Files of the lights, next to the MIDI file, Csound score or event list, e.g. "NAME_lights.tsv" (list of the cues) and "NAME_lights.show" (levels)
	$base = preg_replace('/\.[A-Za-z0-9]+$/','',$output_file)."_lights";
	return array('cues' => $base.".tsv",'show' => $base.".show");
	}

function dmx_file_option($lights_path,$output_file) {
	// Options of the console when the output is a file. They don't depend on the destination of the lights
	if($output_file == '') return '';
	$files = dmx_file_names($output_file);
	foreach($files as $file) @unlink($file); // Files of a former production
	if($lights_path == '' OR !file_exists($lights_path)) return '';
	return " -li ".quote_if_spaces($lights_path)." --cuesout ".quote_if_spaces($files['cues'])." --dmxout ".quote_if_spaces($files['show']);
	}

function dmx_file_links($output_file) {
	// Links shown by produce.php once these files have been written
	$files = dmx_file_names($output_file);
	$html = '';
	if(file_exists($files['cues'])) $html .= "💡 <a class=\"linkdotted\" href=\"".nice_url($files['cues'])."\" download>Download the list of the cues of the lights</a> with their dates (for a spreadsheet)<br />";
	if(file_exists($files['show'])) $html .= "💡 <a class=\"linkdotted\" href=\"".nice_url($files['show'])."\" download>Download the levels of the lights</a> (a show for <a class=\"linkdotted\" target=\"_blank\" href=\"https://bolprocessor.org/lights-dmx/#lights-in-files\">Open Lighting Architecture</a>)<br />";
	return ($html <> '') ? "<p>".$html."</p>" : '';
	}

function dmx_option($lights_path,$file_format) {
	// Options of the console, '' if the project has no lights file or the lights are off
	$d = dmx_settings();
	if($lights_path == '' OR !file_exists($lights_path) OR !$d['on']) return '';
	$content = lights_content($lights_path);
	$option = " -li ".quote_if_spaces($lights_path);
	if($content['fixtures'] OR !($content['osc'] OR $content['msc'])) $option .= " --dmx ".dmx_address($d);
	$desk = cue_osc_settings();
	if($content['osc'] AND $desk['host'] <> '') $option .= " --cue-osc ".$desk['host'].":".$desk['port'];
	$delay = $d['delay'] + dmx_sound_latency($file_format);
	if($delay <> 0) $option .= " --dmx-delay ".$delay;
	return $option;
	}

function dmx_state_html($content) {
	// $content as returned by lights_content()
	$d = dmx_settings();
	if(!$d['on']) return "off";
	$parts = array();
	if($content['fixtures'] OR !($content['osc'] OR $content['msc'])) $parts[] = dmx_levels_html($d);
	if($content['osc']) {
		$desk = cue_osc_settings();
		if($desk['host'] == '') $parts[] = "<span class=\"red-text\">OSC messages of the cues are not sent</span>: type the address of the lighting desk";
		else $parts[] = "OSC messages of the cues sent to <b>".(dmx_local_host($desk['host']) ? "this computer" : htmlspecialchars($desk['host']))."</b>, UDP port <b>".$desk['port']."</b>";
		}
	if($content['msc']) $parts[] = "MIDI Show Control messages sent to the MIDI outputs";
	return implode(" ➡ ",$parts);
	}

function dmx_levels_html($d) {
	return "levels sent by ".($d['protocol'] == "sacn" ? "sACN" : "Art-Net")." to <b>".(dmx_local_host($d['host']) ? "this computer" : ($d['host'] == '' ? "all receivers" : htmlspecialchars($d['host'])))."</b>, UDP port <b>".$d['port']."</b>".($d['delay'] <> 0 ? ", ".($d['delay'] > 0 ? "+" : "").$d['delay']." ms" : '');
	}

function dmx_check_lights($path,&$summary) {
	// Incorrect lines of a lights file as reported by the console (option --check-lights): list of [line number, reason, text of the line].
	// $summary is its last message, e.g. "4 fixture(s) and 6 cue(s)", or '' if the console is missing or older than this option.
	global $bp_application_path,$console;
	$summary = '';
	$errors = array();
	if(!file_exists($bp_application_path.$console) OR !file_exists($path)) return $errors;
	$lines = send_to_console($bp_application_path.$console." --check-lights ".quote_if_spaces($path));
	foreach($lines as $i => $line) {
		if(preg_match('/^=> Lights file, line ([0-9]+) ignored: (.*)$/u',$line,$m)) $errors[] = array(intval($m[1]),$m[2],trim($lines[$i + 1] ?? ''));
		else if(preg_match('/^=> Lights file: (.*)$/u',$line,$m)) $errors[] = array(0,$m[1],'');
		else if(preg_match('/Lights: (.*)$/u',$line,$m)) $summary = $m[1];
		}
	return $errors;
	}

function dmx_lights_path($path) {
	// A lights file of the Bol Processor folder ("../FOLDER/.../-li.NAME" from php/), otherwise ''. The path is checked as written, as in
	// touchosc_layout.php, not with realpath(): workspaces may be links to other disks
	$path = str_replace("\\","/",(string)$path);
	if(strpos($path,"../") !== 0 OR strpos($path,"\0") !== FALSE) return '';
	foreach(explode("/",substr($path,3)) as $part) if($part == '' OR $part == '.' OR $part == '..') return '';
	if(!is_file($path) OR type_of_file(basename($path))['type'] <> "lights") return '';
	return $path;
	}

function dmx_not_real_time($lights_file) {
	// When the project names a lights file and its output format is not in real time
	if(isset($lights_file) AND $lights_file <> '') echo "<p><small>💡 The lights of <span class=\"green-text\">‘".htmlspecialchars($lights_file)."’</span> are only controlled in real time (MIDI, Csound, SuperCollider or OSC).<br />With a MIDI file, a Csound score or an event list, the dates of the cues and the levels are written to files</small></p>";
	return;
	}

function dmx_line($lights_file,$lights_path) {
	// Below the MIDI ports of real-time formats, when the project names a lights file: destination, form to change it (no reload), simulated stage
	$d = dmx_settings();
	$content = lights_content($lights_path);
	$desk = cue_osc_settings();
	$levels = ($content['fixtures'] OR !($content['osc'] OR $content['msc'])); // FALSE if the file only holds messages for a desk
	echo "<p style=\"clear:both;\">💡 Lights <span class=\"green-text\">‘".htmlspecialchars($lights_file)."’</span>: ";
	if(!file_exists($lights_path)) {
		echo "<span class=\"red-text\">this file was not found</span>, so no light will be controlled.<br />Click its EDIT button, below the text of the project, to create it.</p>";
		return;
		}
	echo "<span id=\"dmx_state\">".dmx_state_html($content)."</span>&nbsp;";
	echo "<button type=\"button\" class=\"edit\" style=\"font-size:small;\" title=\"Where the levels of the lights are sent\" onclick=\"dmxToggle(); return false;\">Settings</button>";
	// The fields have no 'name', so that they are not sent with the form of the page
	echo "<span id=\"dmx_box\" style=\"display:none;\"><span".($levels ? "" : " style=\"display:none;\"")."><br /><small>The levels are sent to an Art-Net or sACN interface (which drives the DMX512 line), or to a program such as QLC+.<br />127.0.0.1 is this computer. With sACN, an empty address means all receivers of the network (multicast).<br />The port is ".DMX_DEFAULT_PORT." for Art-Net, ".SACN_DEFAULT_PORT." for sACN.<br />With a positive delay the lights come later. The latency of Csound or SuperCollider is already taken into account.</small></span><br />";
	echo "<input type=\"checkbox\" id=\"dmx_on\"".($d['on'] ? " checked" : "")."> ".($levels ? "" : "Send the messages of the cues")."<span".($levels ? "" : " style=\"display:none;\"").">Send by <select id=\"dmx_protocol\" onchange=\"dmxProtocol();\"><option value=\"artnet\"".($d['protocol'] == "artnet" ? " selected" : "").">Art-Net</option><option value=\"sacn\"".($d['protocol'] == "sacn" ? " selected" : "").">sACN</option></select> to <input type=\"text\" id=\"dmx_host\" size=\"14\" value=\"".htmlspecialchars($d['host'])."\"> port <input type=\"text\" id=\"dmx_port\" size=\"5\" value=\"".$d['port']."\"></span> delay <input type=\"text\" id=\"dmx_delay\" size=\"5\" value=\"".$d['delay']."\"> ms&nbsp;";
	echo "<span".($content['osc'] ? "" : " style=\"display:none;\"")."><br />Lighting desk receiving the OSC messages of the cues: <input type=\"text\" id=\"dmx_deskhost\" size=\"14\" value=\"".htmlspecialchars($desk['host'])."\"> port <input type=\"text\" id=\"dmx_deskport\" size=\"5\" value=\"".($desk['port'] > 0 ? $desk['port'] : '')."\">&nbsp;</span>";
	echo "<button type=\"button\" class=\"edit\" style=\"font-size:small;\" onclick=\"dmxSave(); return false;\">SAVE</button>";
	echo "<br /><span id=\"dmx_message\" class=\"red-text\"></span></span>";
	// Simulated stage
	$running = dmx_stage_running();
	echo "<span id=\"dmx_stage\"".(($levels AND dmx_stage_possible($d)) ? '' : " style=\"display:none;\"")."><br />";
	if(!python_status()['ok']) echo "<small><span class=\"red-text\">➡</span> The simulated stage needs Python (see the box on the right)</small>";
	else {
		echo "<button type=\"button\" class=\"produce\" title=\"Shows the lamps in a window\" onclick=\"return dmxStage('start');\">START THE STAGE</button>";
		echo " <button type=\"button\" class=\"edit\" id=\"dmx_stage_stop\" style=\"font-size:small;".($running == '' ? " display:none;" : '')."\" onclick=\"return dmxStage('stop');\">STOP</button>";
		echo " <span id=\"dmx_stage_message\" style=\"font-size:small;\">".($running <> '' ? "The stage is open, with ‘".htmlspecialchars($running)."’" : "a window showing the lamps, without any equipment")."</span>";
		}
	echo "</span></p>";
	echo "<script>
	function dmxToggle() {
		var box = document.getElementById('dmx_box');
		box.style.display = (box.style.display == 'none') ? '' : 'none';
		}
	function dmxProtocol() {
		var port = document.getElementById('dmx_port'), host = document.getElementById('dmx_host');
		var sacn = (document.getElementById('dmx_protocol').value == 'sacn');
		if(port.value == '' || port.value == '".DMX_DEFAULT_PORT."' || port.value == '".SACN_DEFAULT_PORT."') port.value = sacn ? '".SACN_DEFAULT_PORT."' : '".DMX_DEFAULT_PORT."';
		if(!sacn && host.value == '') host.value = '".DMX_DEFAULT_HOST."';
		}
	function dmxSave() {
		var data = new FormData();
		data.append('on',document.getElementById('dmx_on').checked ? '1' : '0');
		data.append('lights',".json_encode($lights_path).");
		['protocol','host','port','delay','deskhost','deskport'].forEach(function(field) {data.append(field,document.getElementById('dmx_' + field).value);});
		var message = document.getElementById('dmx_message');
		fetch('dmx_settings.php',{method:'POST',body:data,cache:'no-store',credentials:'same-origin'}).then(function(r) {return r.json();}).then(function(d) {
			message.textContent = d.error ? d.error : 'Saved for this computer.';
			if(!d.error) {
				document.getElementById('dmx_state').innerHTML = d.state;
				document.getElementById('dmx_stage').style.display = (d.stage && ".($levels ? "true" : "false").") ? '' : 'none';
				['protocol','host','port','delay','deskhost','deskport'].forEach(function(field) {document.getElementById('dmx_' + field).value = d[field];});
				}
			}).catch(function() {message.textContent = 'These values could not be saved.';});
		}
	function dmxStage(action) {
		var data = new FormData();
		data.append('action',action);
		data.append('lights',".json_encode($lights_path).");
		var message = document.getElementById('dmx_stage_message');
		message.textContent = (action == 'start') ? 'Starting…' : 'Stopping…';
		fetch('dmx_stage.php',{method:'POST',body:data,cache:'no-store',credentials:'same-origin'}).then(function(r) {return r.json();}).then(function(d) {
			message.innerHTML = d.message;
			document.getElementById('dmx_stage_stop').style.display = d.running ? '' : 'none';
			}).catch(function() {message.textContent = 'No answer from the interface.';});
		return false;
		}
	</script>";
	return;
	}

// ------------ Simulated stage (osc_resources/stage.py) ------------

function dmx_stage_possible($d) {
	// The stage can receive the lights sent to this computer, or to all receivers
	return ($d['on'] AND (dmx_local_host($d['host']) OR $d['host'] == ''));
	}

function dmx_stage_file() {
	return dirname(python_status_file()).DIRECTORY_SEPARATOR."osc_stage.json";
	}

function dmx_stage_state() {
	// State of the stage if it is running, otherwise an empty array
	$state = @json_decode((string)@file_get_contents(dmx_stage_file()),TRUE);
	return (is_array($state) AND isset($state['pid']) AND oscrt_pid_alive($state['pid'])) ? $state : array();
	}

function dmx_stage_running() {
	// Name of the lights file shown by the stage started by the Bol Processor, or '' if it is not running
	$state = dmx_stage_state();
	return isset($state['lights']) ? basename($state['lights']) : '';
	}

function dmx_stage_stop() {
	$state = dmx_stage_state();
	if(isset($state['pid'])) {
		if(osc_server_windows()) exec("taskkill /PID ".intval($state['pid'])." /F");
		else exec("kill ".intval($state['pid']));
		for($i = 0; $i < 20 AND oscrt_pid_alive($state['pid']); $i++) usleep(100000);
		}
	if(osc_server_mac()) oscrt_mac_bootout("stage");
	@unlink(dmx_stage_file());
	return;
	}

function dmx_stage_start($lights_path,&$message) {
	// Open the stage with the lamps of this lights file. A stage started before is closed.
	$lights_path = dmx_lights_path($lights_path);
	if($lights_path == '') {
		$message = "The lights file was not found";
		return FALSE;
		}
	if(!file_exists(resource_path("osc",DMX_STAGE_PROGRAM))) {
		$message = "‘".DMX_STAGE_PROGRAM."’ was not found in the OSC resource folder";
		return FALSE;
		}
	if(!python_status()['ok']) {
		$message = "Python was not found";
		return FALSE;
		}
	$d = dmx_settings();
	if(!dmx_local_host($d['host']) AND $d['host'] <> '') {
		$message = "The lights are sent to another address";
		return FALSE;
		}
	dmx_stage_stop();
	$arguments = array(realpath($lights_path),"--port",$d['port']);
	if($d['protocol'] == "sacn") array_push($arguments,"--protocol","sacn");
	if($d['host'] == '') $arguments[] = "--multicast";
	$pid = oscrt_python_launch(DMX_STAGE_PROGRAM,$arguments,"stage","START THE STAGE",$message);
	if($pid == 0) return FALSE;
	@file_put_contents(dmx_stage_file(),json_encode(array('pid' => $pid,'lights' => $lights_path,'time' => @filemtime($lights_path),'address' => dmx_address($d))));
	$message = "The stage is open, with ‘".htmlspecialchars(basename($lights_path))."’. Close its window to stop it.";
	return TRUE;
	}

function dmx_stage_outdated($lights_path) {
	// TRUE if the stage is running with the lamps of another file, of a former version of this file, or on another port
	$state = dmx_stage_state();
	if(count($state) == 0) return FALSE;
	return ($state['lights'] <> $lights_path OR $state['time'] <> @filemtime($lights_path) OR ($state['address'] ?? '') <> dmx_address(dmx_settings()));
	}

function dmx_stage_autostart($lights_path) {
	// 2026-12-29 Called by produce.php before a performance in real time: TRUE if the stage should be opened, because it isn't, or because it is outdated.
	// Not if the lights are sent to another address, nor by multicast, which means that the network has real receivers: the button remains
	if(dmx_stage_outdated($lights_path)) return TRUE;
	$d = dmx_settings();
	return ($d['on'] AND dmx_local_host($d['host']) AND count(dmx_stage_state()) == 0 AND python_status()['ok']);
	}

function dmx_stage_busy($message) {
	// TRUE if the stage didn't start because another program, e.g. QLC+, receives the lights on this port
	return (strpos($message,"is already used") !== FALSE);
	}
?>
