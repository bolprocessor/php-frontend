<?php
// Real-time Csound (2026-11-16)
// The console, with option "--csoundrt port", sends the lines of the Csound score to a Csound server listening to this UDP port.
// These functions start, check and stop that server. They are used by produce.php, the project pages and csoundrt_quit.php.
// The server runs: csound -odac -b 512 -B 2048 -d -m0 --port=CSOUND_RT_PORT --orc <orchestra>
// 2026-11-19 Buffers of 512 and 2048 frames (46 ms at 44100 Hz) instead of the defaults (128 and 256 frames on MacOS):
// after a long time without Csound, the system takes some time to bring back its code and memory, which stalled the audio
// thread for a few milliseconds and made gaps in the first seconds of the performance. The console delays the silent MIDI
// notes by the same time (option --csoundrt-delay, see csoundrt_midi_delay()).
// 2026-11-20 The buffers are set for each machine with the "settings" button of the project pages (csoundrt_settings.php),
// stored in _settings.php ($csoundrt_software_buffer, $csoundrt_hardware_buffer). Until then, those of csoundrt_default_buffers() are used.
// It keeps running between performances, so that they start at once. It is restarted when the orchestra changes,
// and it quits after CSOUND_RT_IDLE seconds without a performance.

if(!defined("CSOUND_RT_PORT")) {
	define("CSOUND_RT_PORT",10789);
	define("CSOUND_RT_IDLE",900); // seconds
	}

function csoundrt_system() {
	// Name of the system, for the default buffers
	if(stripos(PHP_OS,"WIN") === 0) return "Windows";
	if(stripos(PHP_OS,"Linux") === 0) return "Linux";
	return "MacOS";
	}

function csoundrt_default_buffers() {
	// Default buffers (frames) of the server on this system: 'software' is option -b of Csound, 'hardware' option -B
	switch(csoundrt_system()) {
		case "Windows": return array('software' => 512,'hardware' => 2048); // to be confirmed
		case "Linux": return array('software' => 512,'hardware' => 2048); // to be confirmed
		default: return array('software' => 512,'hardware' => 2048); // MacOS
		}
	}

function csoundrt_buffer_choices($which) {
	// Sizes offered for the software buffer (-b) and the hardware buffer (-B): powers of 2, which audio drivers handle on all systems.
	// Csound itself accepts other sizes on MacOS, but drivers of Windows and Linux may round or refuse them.
	$choices = array();
	for($size = ($which == "software" ? 64 : 128); $size <= ($which == "software" ? 8192 : 32768); $size *= 2) $choices[] = $size;
	return $choices;
	}

function csoundrt_valid_buffers($software,$hardware) {
	// '' if these buffers are acceptable, otherwise the reason
	if(!ctype_digit((string)$software) OR !in_array(intval($software),csoundrt_buffer_choices("software"))
			OR !ctype_digit((string)$hardware) OR !in_array(intval($hardware),csoundrt_buffer_choices("hardware")))
		return "Buffers must be powers of 2: 64 to 8192 frames (software), 128 to 32768 frames (hardware)";
	// Csound reduces -b if -B is smaller than twice its value (e.g. -b 1000 -B 1000 gives 500 frames)
	if($hardware < 2 * $software) return "The hardware buffer (-B) must be at least twice the software buffer (-b)";
	return '';
	}

function csoundrt_buffers() {
	// Buffers used by the server: those set by the user in _settings.php, otherwise the defaults of this system
	global $csoundrt_software_buffer, $csoundrt_hardware_buffer;
	$buffers = csoundrt_default_buffers();
	$buffers['user'] = FALSE;
	if(isset($csoundrt_software_buffer,$csoundrt_hardware_buffer) AND $csoundrt_software_buffer <> '' AND $csoundrt_hardware_buffer <> ''
			AND csoundrt_valid_buffers($csoundrt_software_buffer,$csoundrt_hardware_buffer) == '') {
		$buffers['software'] = intval($csoundrt_software_buffer);
		$buffers['hardware'] = intval($csoundrt_hardware_buffer);
		$buffers['user'] = TRUE;
		}
	return $buffers;
	}

function csoundrt_midi_delay($buffers) {
	// Delay (milliseconds) of the silent MIDI notes, so that they come with the sound: the time of the hardware buffer at 44100 Hz
	return (int) round(1000. * $buffers['hardware'] / 44100.);
	}

function csoundrt_files() {
	// Files of the server in the temp_bolprocessor folder (absolute paths, since Csound needs them)
	$dir = realpath(dirname(__DIR__).DIRECTORY_SEPARATOR."temp_bolprocessor");
	if($dir === FALSE) $dir = dirname(__DIR__).DIRECTORY_SEPARATOR."temp_bolprocessor";
	$dir .= DIRECTORY_SEPARATOR;
	return array('state' => $dir."csoundrt_server.json", 'log' => $dir."csoundrt_log.txt", 'ping' => $dir."csoundrt_ping.txt");
	}

function csoundrt_send($message,$port = CSOUND_RT_PORT) {
	// Send a message to the server: orchestra code, or score lines starting with '$'
	$socket = @stream_socket_client("udp://127.0.0.1:".$port,$errno,$errstr);
	if($socket === FALSE) return FALSE;
	$result = @fwrite($socket,$message);
	fclose($socket);
	return ($result !== FALSE);
	}

function csoundrt_port_in_use($port = CSOUND_RT_PORT) {
	// TRUE if a program, normally Csound, listens to this UDP port
	$context = stream_context_create(['socket' => ['so_reuseaddr' => FALSE]]);
	$socket = @stream_socket_server("udp://0.0.0.0:".$port,$errno,$errstr,STREAM_SERVER_BIND,$context);
	if($socket === FALSE) return TRUE;
	fclose($socket);
	return FALSE;
	}

function csoundrt_ping($timeout = 1.0,$port = CSOUND_RT_PORT) {
	// TRUE if Csound responds: it is asked to append a random token to the "ping" file.
	// The same file is used every time because Csound keeps it open, which prevents deleting it on Windows.
	$files = csoundrt_files();
	$token = "BP_ALIVE_".mt_rand(100000,999999);
	// Csound strings accept '/' on all systems, and "\n" is a Csound escape sequence
	if(!csoundrt_send('fprints "'.str_replace('\\','/',$files['ping']).'", "'.$token.'\n"',$port)) return FALSE;
	$end = microtime(TRUE) + $timeout;
	do {
		usleep(50000);
		clearstatcache();
		$content = @file_get_contents($files['ping']);
		if($content !== FALSE AND strpos($content,$token) !== FALSE) return TRUE;
		}
	while(microtime(TRUE) < $end);
	return FALSE;
	}

function csoundrt_state() {
	// Orchestra, Csound and port of the running server, as saved by csoundrt_start()
	$files = csoundrt_files();
	$state = @json_decode((string)@file_get_contents($files['state']),TRUE);
	return is_array($state) ? $state : array();
	}

function csoundrt_running() {
	// Quick check (no ping): the port is in use and the server was started by the Bol Processor
	return (csoundrt_state() <> array() AND csoundrt_port_in_use());
	}

function csoundrt_quit($port = CSOUND_RT_PORT) {
	// Ask the server to quit, and wait until the port is free. Return TRUE if it is.
	$files = csoundrt_files();
	csoundrt_send("exitnow",$port);
	for($i = 0; $i < 30 AND csoundrt_port_in_use($port); $i++) usleep(100000);
	@unlink($files['state']);
	return !csoundrt_port_in_use($port);
	}

function csoundrt_log_tail($lines = 12) {
	// Last lines of the server's messages, to explain a failure
	$files = csoundrt_files();
	$content = @file_get_contents($files['log']);
	if($content === FALSE OR trim($content) == '') return '';
	$content = preg_replace('/\x1b\[[0-9;]*m/','',$content); // Colour codes
	$table = explode("\n",str_replace("\r",'',trim($content)));
	return implode("\n",array_slice($table,-$lines));
	}

function csoundrt_start($csound,$orchestra,&$message) {
	// Make sure that a server is running with this orchestra, and that it responds. $csound is the path to the Csound program.
	// On Linux, csound_environment() must have been called to set the library paths.
	// $message tells what was done: "running", "restarted", "started", or why it failed.
	$port = CSOUND_RT_PORT;
	$files = csoundrt_files();
	$orchestra_path = realpath($orchestra);
	if($orchestra_path === FALSE) {
		$message = "The orchestra file was not found: ".$orchestra;
		return FALSE;
		}
	$buffers = csoundrt_buffers();
	$buffer_options = " -b ".$buffers['software']." -B ".$buffers['hardware'];
	// A change of the buffers also restarts the server
	$signature = array('orchestra' => $orchestra_path,'mtime' => filemtime($orchestra_path),'csound' => $csound,'port' => $port,'buffers' => trim($buffer_options));
	$state = csoundrt_state();
	$restart = FALSE;
	if(csoundrt_ping(0.5)) {
		if(array_intersect_key($state,$signature) == $signature) {
			$message = "running";
			return TRUE;
			}
		// Another orchestra, or the orchestra has been modified
		$restart = TRUE;
		if(!csoundrt_quit($port)) {
			$message = "The Csound server running on UDP port ".$port." did not quit";
			return FALSE;
			}
		}
	else if(csoundrt_port_in_use($port)) {
		// Csound is not responding, or another program uses the port
		csoundrt_quit($port);
		if(csoundrt_port_in_use($port)) {
			$message = "UDP port ".$port." is used by another program";
			return FALSE;
			}
		}
	// Audio outputs tried in turn:
	// - the default output, with the sample rate of the orchestra
	// - if the device does not accept this sample rate (e.g. 44100 Hz on a Windows device working at 48000 Hz),
	//   the default output with the sample rate of the device. Csound then adjusts kr so that ksmps remains the same.
	// - on Linux, if the default output cannot be opened, the ALSA devices of the sound cards. The default output
	//   goes through PulseAudio or PipeWire, which do not accept user 'daemon' of XAMPP, while this user belongs to group 'audio'.
	$attempts = array(array('option' => "-odac",'label' => "default output"));
	$tried = array();
	$added_alsa = $added_sr = FALSE;
	$log = '';
	for($i = 0; $i < count($attempts); $i++) {
		$attempt = $attempts[$i];
		$tried[] = $attempt['label'];
		@unlink($files['ping']);
		@unlink($files['state']);
		$command = "\"".$csound."\"".csound_sample_option()." ".$attempt['option'].$buffer_options." -d -m0 -+msg_color=0 --port=".$port." --orc \"".$orchestra_path."\"";
		if(stripos(PHP_OS,"WIN") === 0) {
			// "start /B" returns at once, leaving Csound running in the background
			pclose(popen("start \"BP3 Csound\" /B ".$command." > \"".$files['log']."\" 2>&1","r"));
			}
		else {
			// 2026-11-29 On MacOS, nohup may fail with "can't detach from console: No such process" (Apache started by MAMP after a stop):
			// Csound is started in its own session, as the robots of real-time OSC and the watchdog are
			$detach = (PHP_OS_FAMILY == "Darwin") ? "/usr/bin/perl -MPOSIX -e 'POSIX::setsid(); exec @ARGV' " : "nohup ";
			exec($detach.$command." > \"".$files['log']."\" 2>&1 < /dev/null &");
			}
		// Csound compiles the orchestra and opens the audio output before responding
		$end = microtime(TRUE) + 10.;
		$stopped = FALSE;
		while(microtime(TRUE) < $end) {
			if(csoundrt_ping(0.5)) {
				$signature['audio'] = $attempt['label'];
				file_put_contents($files['state'],json_encode($signature));
				$message = $restart ? "restarted" : "started";
				if($i > 0) $message .= " (audio: ".$attempt['label'].")";
				return TRUE;
				}
			// No need to wait if Csound has given up
			$log = (string)@file_get_contents($files['log']);
			if(preg_match('/UDP server on port [0-9]+ stopped|Failed to initialise real time audio output/i',$log)) {
				$stopped = TRUE;
				break;
				}
			}
		csoundrt_quit($port);
		if(!$stopped) {
			$message = "Csound did not respond after 10 seconds";
			return FALSE;
			}
		if(!preg_match('/Failed to initialise real time audio output|Invalid sample rate|Cannot open device/i',$log)) break; // Not a problem of audio output
		if(!$added_sr AND $i == 0 AND preg_match('/Invalid sample rate/i',$log)) {
			$attempts[] = array('option' => "-odac --use-system-sr",'label' => "default output at the sample rate of the device");
			$added_sr = TRUE;
			}
		else if(!$added_alsa AND stripos(PHP_OS,"Linux") === 0) {
			foreach(csoundrt_alsa_devices() as $device => $name)
				$attempts[] = array('option' => "-+rtaudio=alsa -odac:plughw:".$device,'label' => "ALSA device plughw:".$device." (".$name.")");
			$added_alsa = TRUE;
			}
		}
	$message = "Csound could not open an audio output. Tried: ".implode(", ",$tried);
	if(preg_match('/busy/i',$log)) $message .= "<br />The sound card is used by another program, perhaps PipeWire or PulseAudio playing the sound of another application. Stop it and try again.";
	return FALSE;
	}

function csoundrt_alsa_devices($pcm_file = "/proc/asound/pcm") {
	// Linux: ALSA playback devices, e.g. "0,0" => "ALC257 Analog", analog outputs before HDMI and DisplayPort ones
	$first = $last = array();
	foreach(@file($pcm_file,FILE_IGNORE_NEW_LINES) ?: array() as $line) {
		// "00-00: ALC257 Analog : ALC257 Analog : playback 1 : capture 1"
		if(!preg_match('/^([0-9]+)-([0-9]+): *([^:]*):.*playback/',$line,$match)) continue;
		$device = intval($match[1]).",".intval($match[2]);
		$name = trim($match[3]);
		if(preg_match('/HDMI|DisplayPort|\bDP\b/i',$name)) $last[$device] = $name;
		else $first[$device] = $name;
		}
	return $first + $last;
	}

function csound_errors_summary($text) {
	// Errors in Csound's messages showing that notes were not played as expected (2026-11-16)
	// Return an array: 'notes' is the number of notes deleted, 'messages' the distinct errors (numbers ignored) with their count
	$summary = array('notes' => 0,'messages' => array());
	foreach(preg_split('/\R/',(string)$text) as $line) {
		$line = trim(preg_replace('/\x1b\[[0-9;]*m/','',$line));
		if($line == '') continue;
		if(preg_match('/note deleted/i',$line)) {
			$summary['notes']++;
			continue;
			}
		if(!preg_match('/(INIT|PERF) ERROR|error:|not defined|undefined|Invalid ftable|not found/i',$line)) continue;
		$key = preg_replace('/-?[0-9]+(\.[0-9]+)?/','#',$line);
		if(!isset($summary['messages'][$key])) $summary['messages'][$key] = array('example' => $line,'count' => 0);
		$summary['messages'][$key]['count']++;
		}
	return $summary;
	}

function csound_errors_report($summary,$csound_file,$orchestra) {
	// Lines (HTML) explaining the errors found by csound_errors_summary(), or an empty array
	$report = array();
	if($summary['notes'] == 0 AND count($summary['messages']) == 0) return $report;
	if($summary['notes'] > 0) $report[] = "Csound did not play ".$summary['notes']." note".($summary['notes'] > 1 ? "s" : "")." because of errors:";
	else $report[] = "Csound reported errors:";
	$k = 0;
	foreach($summary['messages'] as $message) {
		if(++$k > 5) {
			$report[] = "… and more";
			break;
			}
		$report[] = htmlspecialchars($message['example']).($message['count'] > 1 ? " (".$message['count']." times)" : "");
		}
	$which = ($csound_file <> '') ? "the instruments of ‘".htmlspecialchars($csound_file)."’" : "the default instrument";
	$report[] = "Maybe ".$which." do not match orchestra ‘".htmlspecialchars($orchestra)."’: check that the fields (p4, p5…) of each instrument are the ones expected by the orchestra.";
	return $report;
	}

function csoundrt_log_size() {
	// Size of the server's log, to read the messages of the next performance
	$files = csoundrt_files();
	clearstatcache();
	$size = @filesize($files['log']);
	return ($size === FALSE) ? 0 : $size;
	}

function csoundrt_log_since($offset) {
	// Messages of the server written after $offset
	$files = csoundrt_files();
	$content = @file_get_contents($files['log'],FALSE,NULL,$offset);
	return ($content === FALSE) ? '' : $content;
	}

function csoundrt_begin_performance() {
	// Cancel the scheduled quitting of the server (see csoundrt_end_performance)
	return csoundrt_send("instr BP_idle_quit\n exitnow\nendin\ninstr BP_cancel_idle\n turnoff3 nstrnum(\"BP_idle_quit\")\n turnoff\nendin\nschedule \"BP_cancel_idle\", 0, 0.1");
	}

function csoundrt_end_performance() {
	// The server will quit after CSOUND_RT_IDLE seconds unless another performance begins
	return csoundrt_send("schedule \"BP_idle_quit\", ".CSOUND_RT_IDLE.", 0.1");
	}
?>
