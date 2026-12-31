<?php
// 2026-12-31 Sounds from SyntHub (https://synthub.org), loaded in a synthesizer before a performance in real-time MIDI - by Claude
// SyntHub gives settings of synthesizers (system exclusive messages), not sounds: they need the synthesizer, or a program such as Dexed (Yamaha DX7).
// The page is synthub.php. The sound chosen is saved as "-sy.NAME" in "synthub_resources_private", and the project names it on top; the console gets it with option
// "-sy" (SynthSound.c, which describes the file). Once saved, a sound doesn't need SyntHub any more.
// SyntHub is only asked when the user clicks: one search or one sound at a time, as its conditions require (https://synthub.org/database-rights/).
// The number of sounds read without identifier is limited; a user may type the identifier of their account ($synthub_id in _settings.php).

define("SYNTHUB_API","https://mcp.synthub.org");
define("SYNTHUB_PAGE",20); // Sounds shown at once

function synthub_synths() {
	// Only synthesizers whose messages are known to change the sound being played, not those in memory: see synthub_messages()
	$dexed = "Without a DX7, use <a class=\"linkdotted\" target=\"_blank\" href=\"https://asb2m10.github.io/dexed/\">Dexed</a>, a free program imitating it.";
	// The home page of Dexed has download buttons for Windows and MacOS only, but its releases contain a Linux version (x86-64) with a standalone program
	if(PHP_OS_FAMILY == "Linux") $dexed = "Without a DX7, use Dexed, a free program imitating it: <a class=\"linkdotted\" target=\"_blank\" href=\"https://github.com/asb2m10/dexed/releases\">download</a> the file whose name ends with <b>lnx.zip</b>, unzip it and start the program ‘Dexed’ (PC processors only, not ARM).";
	return array(
		'yamaha/dx7.knobkraft' => array('name' => "Yamaha DX7",'needs' => "a Yamaha DX7, or the free program Dexed",'advice' => $dexed),
		'roland/d_50' => array('name' => "Roland D-50",'needs' => "a Roland D-50 or D-550",'advice' => "⚠️ These sounds can only be played by a real D-50 or D-550 (its reception of system exclusive messages being on). SyntHub has few or no recordings of them. Without this instrument, choose Yamaha DX7.")
		);
	}

function synthub_api() {
	// Another address may be given for tests
	$test = getenv("SYNTHUB_API_TEST");
	return ($test !== FALSE AND $test <> '') ? $test : SYNTHUB_API;
	}

function synthub_get($path,&$error) {
	// Answer of SyntHub as an array, or FALSE with the reason in $error
	global $synthub_id;
	$error = '';
	$headers = array("Accept: application/json");
	if(isset($synthub_id) AND synthub_valid_id($synthub_id)) $headers[] = "X-Synthub-Id: ".$synthub_id;
	$status = 0;
	if(function_exists('curl_init')) {
		$ch = curl_init(synthub_api().$path);
		curl_setopt_array($ch,array(CURLOPT_RETURNTRANSFER => TRUE,CURLOPT_USERAGENT => "PHP",CURLOPT_CONNECTTIMEOUT => 10,CURLOPT_TIMEOUT => 20,CURLOPT_HTTPHEADER => $headers));
		$response = curl_exec($ch);
		$status = (int) curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
		unset($ch);
		}
	else {
		$context = stream_context_create(array('http' => array('timeout' => 20,'ignore_errors' => TRUE,'header' => "User-Agent: PHP\r\n".implode("\r\n",$headers)."\r\n")));
		$response = FALSE;
		if(($stream = @fopen(synthub_api().$path,"r",FALSE,$context)) !== FALSE) {
			$answer = stream_get_meta_data($stream)['wrapper_data'] ?? array();
			if(is_array($answer) AND isset($answer[0]) AND preg_match("/ (\d{3})/",$answer[0],$match)) $status = (int) $match[1];
			$response = stream_get_contents($stream);
			fclose($stream);
			}
		}
	if($response === FALSE OR $status == 0) $error = "SyntHub can't be reached. Check the Internet connection.";
	else if($status == 429) {
		// With an identifier, the reason is not the lack of an account: SyntHub's own words are shown
		if(count($headers) > 1) $error = "SyntHub refuses to give more sounds for now, although your identifier was sent. Try again later. Its answer: “".mb_substr(synthub_line_of_text($response),0,300)."”";
		else $error = "SyntHub limits the number of sounds read without an account. Try again later, or type your SyntHub identifier at the bottom of this page and click SAVE.";
		}
	else if($status == 404) $error = "SyntHub no longer has this sound.";
	else if($status <> 200) $error = "SyntHub answered with error ".$status.".";
	if($error <> '') return FALSE;
	$data = json_decode($response,TRUE);
	if(!is_array($data)) {
		$error = "The answer of SyntHub could not be read.";
		return FALSE;
		}
	return $data;
	}

function synthub_valid_id($id) {
	return (is_string($id) AND preg_match("/^[A-Za-z0-9_-]{4,128}$/",$id) === 1);
	}

function synthub_search($synth,$words,$offset,&$error) {
	return synthub_get("/v1/presets?device=".str_replace("%2F","/",rawurlencode($synth))."&query=".rawurlencode($words)."&limit=".SYNTHUB_PAGE."&offset=".intval($offset),$error);
	}

function synthub_sound($id,$max_age,&$error) {
	// Description of a sound with its messages. A copy is kept, so that listening to a sound then choosing it reads it only once
	global $temp_dir;
	$error = "This sound is not valid.";
	if(!is_string($id) OR !preg_match("/^p[0-9a-f]{6,40}$/",$id)) return FALSE;
	$copy = rtrim($temp_dir,"/\\")."/synthub_".$id.".json";
	if(is_file($copy) AND (time() - filemtime($copy)) < $max_age) {
		$data = json_decode((string)@file_get_contents($copy),TRUE);
		if(is_array($data)) {
			$error = '';
			return $data;
			}
		}
	$data = synthub_get("/v1/presets/".$id,$error);
	if($data !== FALSE) @file_put_contents($copy,json_encode($data));
	return $data;
	}

function synthub_messages($synth,$hexa,$channel,&$error) {
	// System exclusive messages (arrays of bytes) for this MIDI channel, or FALSE. Everything is checked, since such messages may change the memory of a synthesizer
	$error = "This sound can't be used: its data are not those of a single sound of this synthesizer.";
	$hexa = preg_replace("/\s+/",'',(string)$hexa);
	if($hexa == '' OR strlen($hexa) > 8000 OR strlen($hexa) % 2 <> 0 OR !ctype_xdigit($hexa)) return FALSE;
	$bytes = array_values(unpack("C*",hex2bin($hexa)));
	$messages = $message = array();
	foreach($bytes as $byte) {
		if(count($message) == 0 AND $byte <> 0xF0) return FALSE;
		if(count($message) > 0 AND $byte > 127 AND $byte <> 0xF7) return FALSE;
		$message[] = $byte;
		if($byte == 0xF7) {
			$messages[] = $message;
			$message = array();
			}
		}
	if(count($message) > 0 OR count($messages) == 0) return FALSE;
	foreach($messages as $i => $m) {
		$n = count($m);
		if($synth == "yamaha/dx7.knobkraft") {
			// F0 43 0c 00 01 1B, 155 bytes, checksum, F7: sound being edited. (Format 9 would replace the 32 sounds in memory.)
			if(count($messages) <> 1 OR $n <> 163 OR $m[1] <> 0x43 OR $m[2] > 15 OR $m[3] <> 0 OR $m[4] <> 1 OR $m[5] <> 0x1B) return FALSE;
			$sum = array_sum(array_slice($m,6,155));
			}
		else if($synth == "roland/d_50") {
			// F0 41 0c 14 12, address, data, checksum, F7. Addresses 00 00 00 to 00 03 3F are the sound being played, those from 02 00 00 the memory
			if($n < 11 OR $n > 300 OR $m[1] <> 0x41 OR $m[2] > 15 OR $m[3] <> 0x14 OR $m[4] <> 0x12 OR $m[5] <> 0) return FALSE;
			if($m[6] * 128 + $m[7] + $n - 10 > 448) return FALSE;
			$sum = array_sum(array_slice($m,5,$n - 7));
			}
		else return FALSE;
		if((($sum + $m[$n - 2]) & 127) <> 0) return FALSE;
		$messages[$i][2] = $channel - 1; // Not part of the checksum
		}
	$error = '';
	return $messages;
	}

function synthub_line_of_text($text) {
	return trim(preg_replace("/[\s\x00-\x1F\x7F]+/u",' ',(string)$text));
	}

function synthub_licence($sound) {
	$licence = synthub_line_of_text($sound['license'] ?? '');
	if($licence == '' OR $licence == "NOASSERTION") return "no licence declared";
	return $licence;
	}

function synthub_path($synth_file,$dir) {
	// Path of the "-sy" file named by a project of folder $dir, or ''. A file found next to the project (as they were first saved) is moved to "synthub_resources_private"
	global $dir_synthub_resources_private;
	if($synth_file == '' OR basename($synth_file) <> $synth_file) return '';
	$path = $dir_synthub_resources_private.$synth_file;
	if(is_file($path)) return $path;
	if(!is_file($dir.$synth_file)) return '';
	return @rename($dir.$synth_file,$path) ? $path : $dir.$synth_file;
	}

function synthub_saved_sounds() {
	// Names of the "-sy" files of "synthub_resources_private"
	global $dir_synthub_resources_private;
	$files = array();
	foreach(@scandir($dir_synthub_resources_private) ?: array() as $file) if(preg_match("/^-sy\.[A-Za-z0-9_]+$/",$file) AND is_file($dir_synthub_resources_private.$file)) $files[] = $file;
	return $files;
	}

function synthub_save($sound,$channel,&$error) {
	// Saves the sound as "-sy.NAME" in "synthub_resources_private" and returns this name, or ''. A file with other content is never replaced
	global $permissions,$dir_synthub_resources_private;
	$dir = $dir_synthub_resources_private;
	$synth = $sound['device'] ?? '';
	$synths = synthub_synths();
	if(!isset($synths[$synth])) {
		$error = "This synthesizer is not supported.";
		return '';
		}
	$messages = synthub_messages($synth,$sound['sysex'] ?? '',$channel,$error);
	if($messages === FALSE) return '';
	$name = synthub_line_of_text($sound['name'] ?? '');
	$content = "// Bol Processor: sound of a synthesizer, loaded before a performance in real-time MIDI\n";
	$content .= "// Sound: ".$name."\n// Synthesizer: ".$synths[$synth]['name']."\n";
	$content .= "// Author: ".synthub_line_of_text($sound['author']['name'] ?? 'unknown')."\n// Licence: ".synthub_licence($sound)."\n";
	$content .= "// Credit: ".synthub_line_of_text($sound['attribution'] ?? '')."\n// SyntHub: https://synthub.org/presets/".$sound['id']."/\n";
	$content .= "Channel = ".$channel."\n";
	foreach($messages as $message) $content .= implode(' ',array_map(function($byte) {return sprintf("%02X",$byte);},$message))."\n";
	$base = trim(preg_replace("/[^A-Za-z0-9]+/",'_',$name),"_");
	if($base == '') $base = "sound";
	$base = "-sy.".$base."_".($synth == "roland/d_50" ? "D50" : "DX7");
	for($i = 1; $i < 1000; $i++) {
		$file = $base.($i > 1 ? "_".$i : '');
		if(is_file($dir.$file) AND (string)@file_get_contents($dir.$file) === $content) return $file;
		if(file_exists($dir.$file)) continue;
		if(@file_put_contents($dir.$file,$content) === FALSE) break;
		@chmod($dir.$file,$permissions);
		return $file;
		}
	$error = "The sound could not be saved in folder ‘synthub_resources_private’.";
	return '';
	}

function synthub_describe($path) {
	// Comments of a "-sy" file: array('Sound' => ..., 'Synthesizer' => ..., 'Author' => ..., 'Licence' => ..., 'Channel' => ...)
	$result = array();
	foreach(preg_split("/\r\n|\r|\n/",(string)@file_get_contents($path)) as $line) {
		if(preg_match("/^\/\/ (Sound|Synthesizer|Author|Licence|Credit|SyntHub): (.*)$/",$line,$match)) $result[$match[1]] = $match[2];
		if(preg_match("/^Channel = (\d+)/",$line,$match)) $result['Channel'] = $match[1];
		}
	return $result;
	}

function add_synth_to_content($content,$synth_file) {
	// Puts the line "-sy.NAME" after the resource files on top of a grammar or data, replacing the former one. With $synth_file = '', the line is removed
	$content = str_replace(chr(13).chr(10),chr(10),$content);
	$out = array();
	$insert_at = 0;
	$top = TRUE;
	foreach(explode(chr(10),$content) as $line) {
		$trimmed = trim($line);
		if(str_starts_with($trimmed,"-sy.")) continue; // Wherever it is, e.g. after an "INIT:" section
		if($top) {
			if(preg_match("/^-[a-zA-Z]{2}\.\S/u",$trimmed) OR preg_match("/^\S+\.bp[a-z]{2}$/u",$trimmed)) {
				$out[] = $line;
				$insert_at = count($out);
				continue;
				}
			if($trimmed <> '' AND !str_starts_with($trimmed,"//") AND !preg_match("/^INIT:/",$trimmed)) $top = FALSE;
			}
		$out[] = $line;
		}
	if($synth_file <> '') array_splice($out,$insert_at,0,array($synth_file));
	return implode(chr(10),$out);
	}

function synthub_project_line($synth_file,$dir,$project,$url_this_page) {
	// Below the MIDI ports of a project in real-time MIDI: sound of the synthesizer, button opening synthub.php
	echo "<p style=\"clear:both;\">🎹 ";
	if($synth_file <> '') {
		$path = synthub_path($synth_file,$dir);
		if($path == '') echo "Sound of the synthesizer: <span class=\"green-text\">‘".htmlspecialchars($synth_file)."’</span> <span class=\"red-text\">is not on this computer</span>: choose it again on SyntHub<br />";
		else {
			$d = synthub_describe($path);
			echo "<b>".htmlspecialchars($d['Sound'] ?? $synth_file)."</b> (".htmlspecialchars($d['Synthesizer'] ?? '').", channel ".htmlspecialchars($d['Channel'] ?? '?').") will be sent to the MIDI output<br />";
			foreach(synthub_synths() as $s) if($s['name'] == ($d['Synthesizer'] ?? '')) echo "<small>⚠️ It is only heard if this output is connected to ".$s['needs'].". Other instruments (Pianoteq, General MIDI…) ignore it and keep their own sound.</small><br />";
			}
		}
	$url = "synthub.php?project=".urlencode($project);
	echo "<button type=\"button\" class=\"edit\" onclick=\"if(checksaved()) window.open('".$url."','synthub','width=900,height=800,left=100'); return false;\">Sounds from SyntHub</button>";
	if($synth_file <> '') echo " <button type=\"button\" class=\"edit\" onclick=\"if(checksaved()) window.location.replace(".htmlspecialchars(json_encode($url_this_page."&newsynth=-"),ENT_QUOTES)."); return false;\">Don’t load a sound</button>";
	echo "</p>";
	}

function synthub_new_choice($content,$url_this_page) {
	// A sound was chosen in synthub.php, which reloads the page of the project with "&newsynth=FILE" ("-" for none). Returns the new text of the project
	$file = basename((string)$_GET['newsynth']);
	echo "<script>history.replaceState(null,'',".json_encode($url_this_page).");</script>";
	if($file <> "-" AND !preg_match("/^-sy\.[A-Za-z0-9_]+$/",$file)) return $content;
	return add_synth_to_content($content,($file == "-") ? '' : $file);
	}
?>
