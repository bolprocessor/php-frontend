<?php
// 2026-12-31 Sounds from SyntHub (https://synthub.org), loaded in a synthesizer before a performance in real-time MIDI - by Claude
// SyntHub gives settings of synthesizers (system exclusive messages), not sounds: they need the synthesizer, or a program such as Dexed (Yamaha DX7).
// synthub.php downloads them: each is saved as an instrument "NAME.txt" in "synthub_resources_private". Once saved, a sound doesn't need SyntHub any more.
// 2027-01-01 A setup "-sy.NAME" in the same folder, edited by synth.php, gives instruments to the parts of a project, which names it on top. The console gets it with
// option "-sy" (SynthSound.c, which describes both files). Until then a "-sy" file was a single sound: see synthub_convert_old().
// SyntHub is only asked when the user clicks: one search or one sound at a time, as its conditions require (https://synthub.org/database-rights/).
// Since 2027-01-02 SyntHub only answers programs giving the identifier of an account ($synthub_id in _settings.php), in the address: /u/IDENTIFIER/v1/... (https://synthub.org/api/).

define("SYNTHUB_API","https://mcp.synthub.org");
define("SYNTHUB_PAGE",20); // Sounds shown at once

function synthub_synths() {
	// Only synthesizers whose messages are known to change the sound being played, not those in memory: see synthub_messages()
	$dexed = "Without a DX7, use <a class=\"linkdotted\" target=\"_blank\" href=\"https://asb2m10.github.io/dexed/\">Dexed</a>, a free program imitating it.";
	// The home page of Dexed has download buttons for Windows and MacOS only, but its releases contain a Linux version (x86-64) with a standalone program
	if(PHP_OS_FAMILY == "Linux") $dexed = "Without a DX7, use Dexed, a free program imitating it: <a class=\"linkdotted\" target=\"_blank\" href=\"https://github.com/asb2m10/dexed/releases\">download</a> the file whose name ends with <b>lnx.zip</b>, then follow <a class=\"linkdotted\" target=\"_blank\" href=\"https://bolprocessor.org/synthub/#dexed-on-linux\">these steps</a> (PC processors only, not ARM).";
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

function synthub_get($path,&$error,$raw = FALSE) {
	// Answer of SyntHub as an array (or as it is if $raw), or FALSE with the reason in $error
	global $synthub_id;
	$error = '';
	if(!isset($synthub_id) OR !synthub_valid_id($synthub_id)) {
		$error = "SyntHub needs the identifier of your account, which is free. Type it at the bottom of this page and click SAVE.";
		return FALSE;
		}
	$headers = array("Accept: application/json");
	$path = "/u/".$synthub_id.$path;
	$status = 0;
	$reason = '';
	if(function_exists('curl_init')) {
		$ch = curl_init(synthub_api().$path);
		curl_setopt_array($ch,array(CURLOPT_RETURNTRANSFER => TRUE,CURLOPT_USERAGENT => "PHP",CURLOPT_CONNECTTIMEOUT => 10,CURLOPT_TIMEOUT => 20,CURLOPT_HTTPHEADER => $headers));
		curl_certificates($ch); // 2027-01-02
		$response = curl_exec($ch);
		if($response === FALSE) $reason = curl_error($ch);
		$status = (int) curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
		unset($ch);
		}
	else {
		$context = stream_certificates(array('http' => array('timeout' => 20,'ignore_errors' => TRUE,'header' => "User-Agent: PHP\r\n".implode("\r\n",$headers)."\r\n")));
		$response = FALSE;
		error_clear_last();
		if(($stream = @fopen(synthub_api().$path,"r",FALSE,$context)) !== FALSE) {
			$answer = stream_get_meta_data($stream)['wrapper_data'] ?? array();
			if(is_array($answer) AND isset($answer[0]) AND preg_match("/ (\d{3})/",$answer[0],$match)) $status = (int) $match[1];
			$response = stream_get_contents($stream);
			fclose($stream);
			}
		else $reason = preg_replace("/^fopen\([^)]*\): /",'',error_get_last()['message'] ?? '');
		}
	$reason = str_replace($synthub_id,"…",$reason); // It may be copied in a request for help
	if($response === FALSE OR $status == 0) $error = "SyntHub can't be reached.".($reason <> '' ? " The reason given by PHP is: “".mb_substr(synthub_line_of_text($reason),0,300)."”" : " Check the Internet connection.");
	else if($status == 401 OR $status == 403) $error = "SyntHub does not accept your identifier. ".(preg_match("/^u[0-9a-f]{8}$/",$synthub_id) ? "It looks like the public one, which names the author of a sound. Copy your personal address as explained at the bottom of this page, paste it there and click SAVE." : "If it is that of your personal address (see the bottom of this page), the problem is at SyntHub: try again later. Its answer: “".mb_substr(synthub_line_of_text(json_decode((string)$response,TRUE)['error'] ?? ''),0,200)."”");
	else if($status == 429) $error = "SyntHub refuses to give more sounds for now, although your identifier was sent. Try again later. Its answer: “".mb_substr(synthub_line_of_text($response),0,300)."”";
	else if($status == 404) $error = "SyntHub no longer has this sound.";
	else if($status <> 200) $error = "SyntHub answered with error ".$status.".";
	if($error <> '') return FALSE;
	if($raw) return $response;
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
	// 2027-01-02 The answer is kept 30 minutes: the page shows the list again after each DOWNLOAD, SAVE or delete, without asking SyntHub, which may refuse too many requests
	global $temp_dir;
	$path = "/v1/presets?device=".str_replace("%2F","/",rawurlencode($synth))."&query=".rawurlencode($words)."&limit=".SYNTHUB_PAGE."&offset=".intval($offset);
	$copy = rtrim($temp_dir,"/\\")."/synthub_search_".md5($path).".json";
	if(is_file($copy) AND (time() - filemtime($copy)) < 1800) {
		$data = json_decode((string)@file_get_contents($copy),TRUE);
		if(is_array($data)) {
			$error = '';
			return $data;
			}
		}
	$data = synthub_get($path,$error);
	if($data !== FALSE) @file_put_contents($copy,json_encode($data));
	return $data;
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

function synthub_recording($id,&$error) {
	// 2027-01-02 Recording of a sound: array of its type and content, or FALSE. SyntHub refuses its signed address (error 401) without the identifier, so the browser can't read it directly
	$sound = synthub_sound($id,240,$error); // The address is signed for 300 seconds
	if($sound === FALSE) return FALSE;
	$audio = (string)($sound['links']['audio'] ?? '');
	if(str_starts_with($audio,synthub_api()."/")) $audio = substr($audio,strlen(synthub_api()));
	$audio = preg_replace("/^\/u\/[^\/]+/",'',$audio);
	if(!str_starts_with($audio,"/")) {
		$error = "This sound has no recording.";
		return FALSE;
		}
	$content = synthub_get($audio,$error,TRUE);
	if($content === FALSE) return FALSE;
	$start = substr($content,0,4);
	if(substr($content,4,4) == "ftyp") $type = "audio/mp4";
	else if($start == "OggS") $type = "audio/ogg";
	else if($start == "RIFF") $type = "audio/wav";
	else if($start == "fLaC") $type = "audio/flac";
	else if(substr($start,0,3) == "ID3" OR (strlen($start) > 1 AND $start[0] == "\xFF" AND (ord($start[1]) & 0xE0) == 0xE0)) $type = "audio/mpeg";
	else {
		$error = "The recording sent by SyntHub could not be read.";
		return FALSE;
		}
	return array('type' => $type,'content' => $content);
	}

function synthub_sysex($sound,&$error) {
	// 2027-01-02 Messages of a sound in hexadecimal, which SyntHub gives separately from its description (formerly in 'sysex'), or FALSE
	$error = '';
	if(is_string($sound['sysex'] ?? NULL) AND $sound['sysex'] <> '') return $sound['sysex'];
	$data = synthub_get("/v1/presets/".$sound['id']."/messages",$error);
	if($data === FALSE) return FALSE;
	$hexa = '';
	if(is_array($data['messages'] ?? NULL)) foreach($data['messages'] as $message) if(is_string($message)) $hexa .= $message;
	// "vitrine": what SyntHub shows to a program without identifier. "stored": the memory of the synthesizer would be changed
	if(!empty($data['vitrine'])) $error = "SyntHub did not give the messages of this sound: check your identifier at the bottom of this page.";
	else if(($data['effect'] ?? '') === "stored") $error = "This sound can't be used: it would replace a sound in the memory of the synthesizer.";
	else if($hexa == '') $error = "SyntHub gives no message for this sound.";
	return ($error == '') ? $hexa : FALSE;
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
	if(!is_file($path)) {
		if(!is_file($dir.$synth_file)) return '';
		if(!@rename($dir.$synth_file,$path)) return $dir.$synth_file;
		}
	synthub_convert_old($path);
	return $path;
	}

function synthub_convert_old($path) {
	// 2027-01-01 A "-sy" file containing the messages of a sound becomes an instrument of its own, played by part 1. Nothing is changed if it can't be written
	global $permissions,$dir_synthub_resources_private;
	$content = (string)@file_get_contents($path);
	if(preg_match("/^\s*F0\s/mi",$content) !== 1) return;
	$channel = preg_match("/^Channel = (\d+)/m",$content,$match) ? max(1,min(16,intval($match[1]))) : 1;
	$instrument = preg_replace("/^Channel = .*\R/m",'',$content);
	$base = trim(preg_replace("/[^A-Za-z0-9_-]+/",'_',substr(basename($path),4)),"_");
	if($base == '') $base = "sound";
	$error = '';
	$name = synthub_write_instrument($base,$instrument,$error);
	if($name <> '') synthub_write_setup($path,array(array('part' => 1,'instrument' => $name,'channel' => $channel)),array());
	}

function synthub_write_instrument($base,$content,&$error) {
	// Saves an instrument as "BASE.txt" and returns its name without extension, or ''. A file with other content is never replaced
	global $permissions,$dir_synthub_resources_private;
	$dir = $dir_synthub_resources_private;
	for($i = 1; $i < 1000; $i++) {
		$name = $base.($i > 1 ? "_".$i : '');
		if(is_file($dir.$name.".txt") AND (string)@file_get_contents($dir.$name.".txt") === $content) return $name;
		if(file_exists($dir.$name.".txt")) continue;
		if(@file_put_contents($dir.$name.".txt",$content) === FALSE) break;
		@chmod($dir.$name.".txt",$permissions);
		return $name;
		}
	$error = "The instrument could not be saved in folder ‘synthub_resources_private’.";
	return '';
	}

function synthub_instruments() {
	// Names of the instruments of "synthub_resources_private", without ".txt"
	global $dir_synthub_resources_private;
	$names = array();
	foreach(@scandir($dir_synthub_resources_private) ?: array() as $file)
		if(preg_match("/^([A-Za-z0-9_-]+)\.txt$/",$file,$match) AND preg_match("/^\s*F0\s/mi",(string)@file_get_contents($dir_synthub_resources_private.$file)) === 1) $names[] = $match[1];
	return $names;
	}

function synthub_setups() {
	// Names of the "-sy" files of "synthub_resources_private"
	global $dir_synthub_resources_private;
	$files = array();
	foreach(@scandir($dir_synthub_resources_private) ?: array() as $file) if(preg_match("/^-sy\.[A-Za-z0-9_-]+$/",$file) AND is_file($dir_synthub_resources_private.$file)) $files[] = $file;
	return $files;
	}

function synthub_read_setup($path) {
	// Lines "Part N = INSTRUMENT [channel C]" of a "-sy" file, in the order of parts, as understood by the console
	$parts = array();
	foreach(preg_split("/\r\n|\r|\n/",(string)@file_get_contents($path)) as $line) {
		if(!preg_match("/^\s*part\s+(\d+)\s*=\s*([A-Za-z0-9_-]+)(?:\s+channel\s+(\d+))?\s*(?:\/\/.*)?$/i",$line,$match)) continue;
		$part = intval($match[1]);
		$channel = (($match[3] ?? '') <> '') ? intval($match[3]) : 1;
		if($part < 1 OR $part > MAXPARTS OR $channel < 1 OR $channel > 16 OR isset($parts[$part])) continue;
		$parts[$part] = array('part' => $part,'instrument' => $match[2],'channel' => $channel);
		}
	ksort($parts);
	return array_values($parts);
	}

function synthub_setup_comments($path) {
	// Comments typed by the user in the "-sy" file (the first two lines are written by the interface)
	$comments = array();
	foreach(preg_split("/\r\n|\r|\n/",(string)@file_get_contents($path)) as $line)
		if(preg_match("/^\s*\/\/\s?(.*)$/",$line,$match) AND !str_starts_with($match[1],"Bol Processor: setup") AND !str_starts_with($match[1],"Instruments are files")) $comments[] = rtrim($match[1]);
	return $comments;
	}

function synthub_write_setup($path,$parts,$comments) {
	global $permissions;
	$content = "// Bol Processor: setup of synthesizers, loaded before a performance in real-time MIDI\n// Instruments are files “NAME.txt” of the same folder\n";
	foreach($comments as $comment) $content .= rtrim("// ".$comment)."\n";
	foreach($parts as $p) $content .= "Part ".$p['part']." = ".$p['instrument'].($p['channel'] <> 1 ? " channel ".$p['channel'] : '')."\n";
	if(@file_put_contents($path,$content) === FALSE) return FALSE;
	@chmod($path,$permissions);
	return TRUE;
	}

function synthub_save($sound,&$error) {
	// Saves the sound as an instrument and returns its name, or ''
	$synth = $sound['device'] ?? '';
	$synths = synthub_synths();
	if(!isset($synths[$synth])) {
		$error = "This synthesizer is not supported.";
		return '';
		}
	if(($hexa = synthub_sysex($sound,$error)) === FALSE) return '';
	$messages = synthub_messages($synth,$hexa,1,$error);
	if($messages === FALSE) return '';
	$name = synthub_line_of_text($sound['name'] ?? '');
	$content = "// Bol Processor: instrument of a synthesizer, used by setups “-sy.NAME”\n";
	$content .= "// Sound: ".$name."\n// Synthesizer: ".$synths[$synth]['name']."\n";
	$content .= "// Author: ".synthub_line_of_text($sound['author']['name'] ?? 'unknown')."\n// Licence: ".synthub_licence($sound)."\n";
	$content .= "// Credit: ".synthub_line_of_text($sound['attribution'] ?? '')."\n// SyntHub: https://synthub.org/presets/".$sound['id']."/\n";
	foreach($messages as $message) $content .= implode(' ',array_map(function($byte) {return sprintf("%02X",$byte);},$message))."\n";
	$base = trim(preg_replace("/[^A-Za-z0-9]+/",'_',$name),"_");
	if($base == '') $base = "sound";
	return synthub_write_instrument($base."_".($synth == "roland/d_50" ? "D50" : "DX7"),$content,$error);
	}

function synthub_describe($instrument) {
	// Comments of an instrument: array('Sound' => ..., 'Synthesizer' => ..., 'Author' => ..., 'Licence' => ...). Empty if it is not on this computer
	global $dir_synthub_resources_private;
	$result = array();
	foreach(preg_split("/\r\n|\r|\n/",(string)@file_get_contents($dir_synthub_resources_private.$instrument.".txt")) as $line) {
		if(preg_match("/^\/\/ (Sound|Synthesizer|Author|Licence|Credit|SyntHub): (.*)$/",$line,$match)) $result[$match[1]] = $match[2];
		if(preg_match("/^\s*F0\s*([0-9A-F]{2})\s/i",$line,$match)) $result['maker'] = strtoupper($match[1]); // 43 = Yamaha, 41 = Roland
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

// 2027-01-01 Dexed, which imitates the Yamaha DX7, is started by PLAY or PRODUCE (produce.php) if the project loads sounds of this synthesizer and Dexed isn't running - by Claude
// It can't be known whether the user has a real DX7: a checkbox of synthub.php turns this off for the machine ($dexed_off in _settings.php). $dexed_path is its place if not a usual one.
// Dexed plays a single sound and ignores MIDI channels, for notes as well as for sounds, so each instrument needs a copy of Dexed listening to its own virtual MIDI port (dexed_prepare()):
//   - one instrument: the user's Dexed is started, and the port is added to its MIDI inputs if it is not there
//   - several: copies with their own settings ("temp_bolprocessor/dexed_copies/ID"), made from those of the user with a single MIDI input. On Windows the folder of the settings
//     can't be changed: they are changed while each copy starts, then restored.
// Dexed is never stopped by the interface.

function dexed_parts($synth_path) {
	// Parts of a setup playing a sound of the DX7: array(part => instrument)
	$parts = array();
	foreach(synthub_read_setup($synth_path) as $p) if((synthub_describe($p['instrument'])['maker'] ?? '') == "43") $parts[$p['part']] = $p['instrument'];
	return $parts;
	}

function dexed_wanted() {
	global $dexed_off;
	return (($dexed_off ?? '') <> "1");
	}

function dexed_can_start() {
	// On Linux with XAMPP, the web server belongs to user 'daemon': Dexed would have neither the user's settings (MIDI input, sound card) nor access to the sound
	return (PHP_OS_FAMILY <> "Linux" OR linux_standalone());
	}

function dexed_valid($path) {
	// On MacOS the application is a folder. An alias named "Dexed.app" is a file
	if(!is_string($path) OR strlen($path) > 500 OR preg_match("/[\"$`<>\\x00-\\x1F]/",$path) OR (PHP_OS_FAMILY <> "Windows" AND strpos($path,"\\") !== FALSE) OR !preg_match("/^dexed[^\/]*$/i",basename(str_replace("\\","/",$path)))) return FALSE;
	if(PHP_OS_FAMILY == "Darwin") return (str_starts_with($path,"/") AND str_ends_with($path,".app") AND @is_file($path."/Contents/MacOS/Dexed"));
	if(PHP_OS_FAMILY == "Windows") return (preg_match("/^([A-Za-z]:|\\\\\\\\|\/\/).*\.exe$/i",$path) === 1 AND @is_file($path));
	return (str_starts_with($path,"/") AND @is_file($path) AND @is_executable($path));
	}

function dexed_home() {
	$info = (function_exists("posix_geteuid") AND function_exists("posix_getpwuid")) ? @posix_getpwuid(posix_geteuid()) : FALSE;
	return (is_array($info) AND ($info['dir'] ?? '') <> '') ? $info['dir'] : (string)getenv("HOME");
	}

function dexed_program() {
	// Path of Dexed, or '' if it was not found
	global $dexed_path;
	static $found = NULL;
	if(isset($dexed_path) AND $dexed_path <> '' AND dexed_valid($dexed_path)) return $dexed_path;
	if($found !== NULL) return $found;
	$candidates = array();
	if(PHP_OS_FAMILY == "Darwin") {
		$candidates = array("/Applications/Dexed.app",dexed_home()."/Applications/Dexed.app");
		foreach($candidates as $path) if(dexed_valid($path)) return $found = $path;
		exec("/usr/bin/mdfind \"kMDItemCFBundleIdentifier == 'com.digitalsuburban.Dexed'c\" 2>/dev/null",$candidates);
		$candidates = array_filter($candidates,function($path) {return strpos($path,"/.Trash") === FALSE;});
		}
	else if(PHP_OS_FAMILY == "Windows") {
		// The installer of Dexed suggests "Program Files\Dexed"; there is also a zip file
		foreach(array("ProgramW6432","ProgramFiles","ProgramFiles(x86)") as $name) if((string)getenv($name) <> '') $candidates[] = getenv($name)."\\Dexed\\Dexed.exe";
		$candidates[] = "C:\\Program Files\\Dexed\\Dexed.exe";
		foreach(array("Dexed*","Downloads\\Dexed*","Desktop\\Dexed*","Documents\\Dexed*") as $folder) $candidates = array_merge($candidates,@glob("C:\\Users\\*\\".$folder."\\Dexed.exe",GLOB_NOESCAPE) ?: array());
		}
	else $candidates = array(dexed_home()."/Dexed/Dexed",dexed_home()."/Applications/Dexed/Dexed",dexed_home()."/.local/bin/Dexed","/opt/Dexed/Dexed","/usr/local/bin/Dexed","/usr/bin/Dexed","/usr/bin/dexed");
	foreach($candidates as $path) if(dexed_valid($path)) return $found = $path;
	return $found = '';
	}

function dexed_pids() {
	$output = $pids = array();
	if(PHP_OS_FAMILY == "Windows") {
		exec("tasklist /FI \"IMAGENAME eq Dexed.exe\" /NH /FO CSV 2>NUL",$output);
		foreach($output as $line) if(preg_match("/^\"dexed\.exe\",\"(\d+)\"/i",trim($line),$match)) $pids[] = intval($match[1]);
		return $pids;
		}
	exec((PHP_OS_FAMILY == "Darwin" ? "/usr/bin/" : '')."pgrep -i -x dexed 2>/dev/null",$output);
	foreach($output as $line) if(intval($line) > 0) $pids[] = intval($line);
	return $pids;
	}

function dexed_running() {
	return (count(dexed_pids()) > 0);
	}

function dexed_copy_id($port) {
	return substr(md5($port),0,12);
	}

function dexed_copies($pids) {
	// Copies started by dexed_start() for a port, among these processes: array(identifier of the port => process)
	global $temp_dir;
	$copies = array();
	if(count($pids) == 0) return $copies;
	if(PHP_OS_FAMILY == "Windows") {
		$saved = json_decode((string)@file_get_contents($temp_dir."dexed_copies.json"),TRUE);
		if(is_array($saved)) foreach($saved as $id => $pid) if(in_array($pid,$pids,TRUE)) $copies[$id] = $pid;
		return $copies;
		}
	foreach($pids as $pid) {
		// The variable is in the environment of the process
		if(PHP_OS_FAMILY == "Darwin") {
			$output = array();
			exec("/bin/ps eww -o command= -p ".$pid." 2>/dev/null",$output);
			$environment = implode(' ',$output);
			}
		else $environment = (string)@file_get_contents("/proc/".$pid."/environ");
		if(preg_match("/BP_DEXED_COPY=([0-9a-f]{12})/",$environment,$match)) $copies[$match[1]] = $pid;
		}
	return $copies;
	}

function dexed_settings_file() {
	// Settings that Dexed reads when it starts and saves when it quits, or '' if their folder is unknown
	if(PHP_OS_FAMILY == "Windows") {
		$folder = (string)getenv("APPDATA");
		if($folder == '' AND (string)getenv("USERPROFILE") <> '') $folder = getenv("USERPROFILE")."\\AppData\\Roaming";
		return ($folder == '' OR !@is_dir($folder)) ? '' : $folder."\\Dexed\\Dexed.settings";
		}
	$home = dexed_home();
	if($home == '' OR !@is_dir($home)) return '';
	return $home.dexed_settings_place();
	}

function dexed_settings_place() {
	return (PHP_OS_FAMILY == "Darwin") ? "/Library/Application Support/Dexed.settings" : "/.config/Dexed.settings";
	}

function dexed_inputs($content) {
	// Names of the MIDI inputs ticked in these settings
	preg_match_all("/<MIDIINPUT\b[^>]*?\bname=\"([^\"]*)\"/",$content,$match);
	return array_map(function($name) {return html_entity_decode($name,ENT_QUOTES | ENT_XML1,"UTF-8");},$match[1]);
	}

function dexed_with_input($content,$name,$only) {
	// These settings with this MIDI input ticked, and no other one if $only. An input without identifier is found by its name.
	// Without saved sound card, the name given doesn't exist, which makes Dexed take the default one (an empty name would mean no sound)
	if(strpos($content,"<PROPERTIES") === FALSE OR strpos($content,"</PROPERTIES>") === FALSE) $content = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n\n<PROPERTIES>\n</PROPERTIES>\n";
	if($only) $content = preg_replace("/\s*<MIDIINPUT\b[^>]*?\/>/",'',$content);
	else if(in_array($name,dexed_inputs($content),TRUE)) return $content;
	$input = "\n      <MIDIINPUT name=\"".htmlspecialchars($name,ENT_QUOTES | ENT_XML1,"UTF-8")."\" identifier=\"\"/>";
	if(preg_match("/<DEVICESETUP\b[^>]*>/",$content,$match,PREG_OFFSET_CAPTURE)) {
		$tag = $match[0][0];
		$new = str_ends_with($tag,"/>") ? rtrim(substr($tag,0,-2)).">".$input."\n    </DEVICESETUP>" : $tag.$input;
		return substr_replace($content,$new,$match[0][1],strlen($tag));
		}
	$content = preg_replace("/\s*<VALUE name=\"audioSetup\"[^>]*?(\/>|>\s*<\/VALUE>)/",'',$content);
	return str_replace("</PROPERTIES>","  <VALUE name=\"audioSetup\">\n    <DEVICESETUP deviceType=\"\" audioOutputDeviceName=\"default device\" audioInputDeviceName=\"\">".$input."\n    </DEVICESETUP>\n  </VALUE>\n</PROPERTIES>",$content);
	}

function dexed_input_name($port) {
	// Name given by Dexed to the MIDI input receiving what is sent to output $port, i.e. the input of the same name (virtual port), or ''
	// Linux: only the ports "Midi Through" pass on what they receive. Those of VirMIDI have an input of the same name, but it only gives what is written to their device /dev/snd/midi...
	static $inputs = NULL;
	if(PHP_OS_FAMILY == "Linux" AND !dexed_through($port)) return '';
	if($inputs === NULL) $inputs = midi_ports_available()['inputs'];
	foreach($inputs as $input) if($input['name'] === $port) return $input['full'];
	return '';
	}

function dexed_through($port) {
	// Linux: TRUE for "Midi Through Port-0"...
	return (stripos($port,"Midi Through") === 0);
	}

function dexed_through_command($needed) {
	// Linux: HTML telling how to get several ports "Midi Through", since there is only one by default
	$file = "/etc/modprobe.d/midi-through.conf";
	$ports = max(8,$needed);
	if(preg_match("/^\s*options\s+snd[-_]seq[-_]dummy\s+.*ports=(\d+)/m",(string)@file_get_contents($file),$match) AND intval($match[1]) >= $needed) return "Restart this computer to get the new ports “Midi Through”.";
	$command = "echo \"options snd-seq-dummy ports=".$ports."\" | sudo tee ".$file;
	// copyMidiPortName() is on the page, written by midi_ports_list_button()
	return "To get ".$ports." of them, type this line in a terminal, then restart this computer:<br /><code>".htmlspecialchars($command)."</code> <button type=\"button\" class=\"edit\" data-name=\"".htmlspecialchars($command)."\" onclick=\"copyMidiPortName(this); return false;\">copy</button>";
	}

function loopmidi_steps_html($names) {
	// Windows: how to create virtual ports. $names: those to create, between quotes
	return "<ol><li>Click the <b>Start</b> button of Windows, type <b>loopMIDI</b> and press <b>Enter</b>. Its window opens, with the list of your virtual ports.<br /><small>Not found? <a class=\"linkdotted\" target=\"_blank\" href=\"https://www.tobias-erichsen.de/software/loopmidi.html\">Download loopMIDI</a> and install it.</small></li>"
		."<li>At the bottom of this window, in <b>New port-name</b>, type ".implode(", click <b>+</b>, then type ",$names)." and click <b>+</b>.</li>"
		."<li>Come back to this page and reload it.</li></ol>"
		."<p><small>👉 Create several ports at once, for example up to “loopMIDI Port 8”: you will not need to do it again when you add instruments.<br />👉 You can close the window of loopMIDI, but don’t quit the program: its ports exist only while it is running. Right-click its icon near the clock to start it automatically with Windows.</small></p>";
	}

function virtual_ports_help_html() {
	// Below the list of MIDI ports (midi_ports_list_button()): what virtual ports are and how to create them, closed until it is clicked
	if(PHP_OS_FAMILY <> "Windows") return '';
	return "<details style=\"margin-bottom:6px;\"><summary style=\"cursor:pointer;\">How to create virtual ports with loopMIDI</summary><p>A virtual port connects the Bol Processor to another program of this computer, for example Dexed. Typing its name on this page doesn’t create it. On Windows, virtual ports are created by <b>loopMIDI</b>, a separate program:</p>".loopmidi_steps_html(array("a name such as “loopMIDI Port 2”"))."</details>";
	}

function dexed_more_ports($needed,$missing) {
	// HTML telling how to get enough virtual ports
	if(PHP_OS_FAMILY == "Linux") return "Each copy of Dexed needs its own port “Midi Through” (it can’t listen to the ports “VirMIDI”). This computer doesn’t have enough of them. ".dexed_through_command($needed);
	$html = "Each copy of Dexed needs its own virtual port: ".($missing > 1 ? $missing." more ports are needed" : "one more port is needed").". ";
	$paste = " If you already have a free virtual port with another name, paste its name in the output instead.";
	if(PHP_OS_FAMILY == "Windows") {
		// Names not yet used
		$existing = array_column(midi_ports_available()['outputs'],'name');
		$names = array();
		for($n = 2; count($names) < $missing; $n++) if(!in_array("loopMIDI Port ".$n,$existing,TRUE)) $names[] = "“loopMIDI Port ".$n."”";
		return $html."Virtual ports are created in <b>loopMIDI</b>, a separate program of this computer:</p>".loopmidi_steps_html($names)."<p>".ltrim($paste);
		}
	return $html."Open <b>Audio MIDI Setup</b>, show the MIDI Studio, double-click <b>IAC Driver</b> and add ".($missing > 1 ? $missing." buses" : "a bus").". Then reload this page.".$paste;
	}

function dexed_ports_html($dx7) {
	// Page of a project: HTML shown when the outputs of the DX7 sounds are not different virtual ports, or ''. Its button assigns free ports, named in the page, and saves the MIDI ports.
	// $dx7: parts playing a sound of the DX7 (part => index of its output, or -1). Other outputs are not changed, nor those connected to a device (a real DX7)
	global $MIDIoutputname,$NumberMIDIoutputs,$MIDIinputname,$NumberMIDIinputs;
	if(!dexed_wanted() OR count($dx7) == 0) return '';
	$linux = (PHP_OS_FAMILY == "Linux");
	$taken = $change = $missing = $existing = array();
	// With several instruments, the page also checks that the ports named in the project exist (the list takes a moment)
	if(count($dx7) > 1 AND midi_ports_available()['ok']) $existing = array_column(midi_ports_available()['outputs'],'name');
	foreach($dx7 as $part => $i) {
		if($i < 0) return ''; // More outputs are needed first
		$name = trim($MIDIoutputname[$i] ?? '');
		// Dexed can't listen to the synthesizer of Windows, nor to VirMIDI
		$none = ($name == '' OR $name == "new output" OR ($linux AND stripos($name,"VirMIDI") === 0) OR (PHP_OS_FAMILY == "Windows" AND stripos($name,"Microsoft ") === 0));
		if(!$none AND count($existing) > 0 AND !in_array($name,$existing,TRUE)) {
			$missing[] = "‘".htmlspecialchars($name)."’";
			$none = TRUE;
			}
		if($none OR in_array($name,$taken,TRUE)) $change[$i] = $part;
		else $taken[$i] = $name;
		}
	if(count($change) == 0) return '';
	$available = midi_ports_available();
	if(!$available['ok']) return '';
	// Ports used by other outputs, and by the inputs of the project, are left to them
	$used = $taken;
	for($i = 0; $i < intval($NumberMIDIoutputs); $i++) if(!isset($change[$i]) AND !in_array($i,$dx7,TRUE)) $used[] = trim($MIDIoutputname[$i] ?? '');
	for($i = 0; $i < intval($NumberMIDIinputs); $i++) $used[] = trim($MIDIinputname[$i] ?? '');
	$free = array();
	foreach($available['outputs'] as $port) {
		// Devices such as an APC mini are also both an output and an input: only ports known as virtual are suggested
		$input = dexed_input_name($port['name']);
		if($input == '' OR in_array($port['name'],$used,TRUE)) continue;
		if(PHP_OS_FAMILY == "Windows" AND stripos($port['name'],"loopMIDI") !== 0) continue;
		if(PHP_OS_FAMILY == "Darwin" AND !preg_match("/\bIAC\b/i",$input)) continue;
		$free[] = $port;
		}
	$html = "<p><span class=\"red-text\">➡</span> ";
	if(count($missing) > 0) $html .= "<span class=\"red-text\">No MIDI output is named ".implode(" nor ",$missing)." on this computer.</span> ";
	if(count($free) < count($change)) return $html.dexed_more_ports(count($linux ? array_filter(array_unique($used),"dexed_through") : $used) + count($change),count($change) - count($free))."</p>";
	$set = $names = array();
	foreach(array_keys($change) as $n => $i) {
		$set[] = array($i,$free[$n]['number'],$free[$n]['name']);
		$names[] = "part ".$change[$i]." ➡ <span class=\"green-text\">".htmlspecialchars($free[$n]['name'])."</span>";
		}
	return $html."Each copy of Dexed needs its own virtual port. Free: ".implode(", ",$names)." <button type=\"button\" class=\"save\" onclick=\"synthVirtualPorts(".htmlspecialchars(json_encode($set),ENT_QUOTES)."); return false;\">USE ".(count($set) > 1 ? "THESE PORTS" : "THIS PORT")."</button></p>
<script>
function synthVirtualPorts(ports) {
	var number, name, save = document.getElementsByName('savemidiport');
	ports.forEach(function(p) {
		number = document.getElementsByName('MIDIoutput_' + p[0]);
		name = document.getElementsByName('MIDIoutputname_' + p[0]);
		if(number.length > 0) number[0].value = p[1];
		if(name.length > 0) name[0].value = p[2];
		});
	if(save.length > 0) save[0].click();
	}
</script>";
	}

function dexed_ports($synth_path,$midiport,&$problems) {
	// Virtual ports to which the DX7 sounds of the setup are sent, according to the MIDI settings of the performance: array(name of the output => list of parts)
	// One of them is enough if an instrument is sent to several outputs
	$problems = $ports = $outputs = array();
	foreach((array)@file($midiport,FILE_IGNORE_NEW_LINES) as $line) {
		$table = explode("\t",$line);
		if(count($table) < 3) continue;
		if($table[0] == "MIDIoutput") $outputs[$table[1]] = array('number' => trim($table[2]),'name' => trim($table[3] ?? ''),'filter' => '');
		else if($table[0] == "MIDIpartFilter" AND isset($outputs[$table[1]])) $outputs[$table[1]]['filter'] = trim($table[2]);
		}
	foreach($outputs as $i => $output) if($output['name'] == '' OR $output['name'] == "new output") {
		$outputs[$i]['name'] = '';
		foreach(midi_ports_available()['outputs'] as $available) if($available['number'] === $output['number']) $outputs[$i]['name'] = $available['name'];
		}
	$saved = (dexed_settings_file() <> '') ? dexed_inputs((string)@file_get_contents(dexed_settings_file())) : array();
	foreach(dexed_parts($synth_path) as $part => $instrument) {
		$found = $other = '';
		$unnamed = FALSE;
		$best = -1;
		foreach($outputs as $output) {
			if(($output['filter'][$part - 1] ?? '1') == '0') continue;
			if($output['name'] == '') $unnamed = TRUE;
			else if(dexed_input_name($output['name']) == '') $other = $output['name'];
			else {
				// An output not yet used by another instrument is preferred, then one to which the user's Dexed already listens
				$score = (isset($ports[$output['name']]) ? 0 : 2) + (in_array(dexed_input_name($output['name']),$saved,TRUE) ? 1 : 0);
				if($score > $best) $found = $output['name'];
				$best = max($best,$score);
				}
			}
		if($found <> '') $ports[$found][] = $part;
		else if($other <> '') $problems[] = "Part ".$part." is sent to MIDI output ‘".$other."’, to which Dexed can’t listen: use ".(PHP_OS_FAMILY == "Linux" ? "a port “Midi Through”" : "a virtual port")." (see the page of the project).";
		else if($unnamed) $problems[] = "Part ".$part." is sent to a MIDI output whose port is not chosen: type its name on the page of the project, and save it.";
		else $problems[] = "Part ".$part." is sent to no MIDI output: see their FILTER on the page of the project.";
		}
	foreach($ports as $port => $parts) if(count($parts) > 1) $problems[] = "Parts ".implode(", ",$parts)." are sent to the same MIDI output ‘".$port."’, but Dexed plays a single instrument: give each part its own output.";
	return $ports;
	}

function dexed_prepare($synth_path,$midiport,&$message) {
	// Before a performance: starts the copies of Dexed needed by the setup that are not running. TRUE if something was started, FALSE if it failed, NULL if there was nothing to do.
	// $message is HTML, or ''
	$message = '';
	$parts = dexed_parts($synth_path);
	if(count($parts) == 0 OR !dexed_wanted()) return NULL;
	$pids = dexed_pids();
	if(!dexed_can_start()) {
		if(count($pids) < count($parts)) $message = (count($parts) > 1) ? count($parts)." copies of Dexed are needed, each with its own MIDI input. Start them, then play again (unless you use a real DX7)." : "Dexed is not running. Start it, then play again (unless you use a real DX7).";
		return ($message == '') ? NULL : FALSE;
		}
	if(dexed_program() == '') return NULL; // The page of the project says it
	$copies = dexed_copies($pids);
	$others = count($pids) - count($copies); // Started by the user, or for a single instrument
	$ports = dexed_ports($synth_path,$midiport,$problems);
	$start = $listening = array();
	$saved = ($others > 0 AND dexed_settings_file() <> '') ? dexed_inputs((string)@file_get_contents(dexed_settings_file())) : array();
	foreach($ports as $port => $list) {
		if(in_array(dexed_input_name($port),$saved,TRUE)) $listening[] = $port;
		else if(!isset($copies[dexed_copy_id($port)])) $start[] = $port;
		}
	if(count($parts) == 1 AND $others > 0 AND count($copies) == 0) {
		// Its settings may be older than the choice made in its window
		if(count($saved) > 0 AND count($start) > 0) $problems[] = "If you hear nothing, tick ‘".$start[0]."’ in Dexed: Options, Audio/MIDI Settings.";
		$start = array();
		}
	else if(count($listening) > 1) {
		// The Dexed started by the user, or for a single instrument, would play all these parts with the same sound
		$problems[] = "The Dexed already running listens to ".implode(" and ",$listening).", so it would play several parts with the same sound. Close it, then play again: a copy of Dexed will be started for each part.";
		$start = array();
		}
	$result = NULL;
	if(count($parts) == 1 AND count($pids) == 0) $result = dexed_start(array(array_key_first($ports) ?? ''),FALSE,$message);
	else if(count($start) > 0) $result = dexed_start($start,TRUE,$message);
	foreach($problems as $problem) $message .= ($message == '') ? htmlspecialchars($problem) : "<br /><span class=\"red-text\">➡</span> ".htmlspecialchars($problem);
	return $result;
	}

function dexed_start($ports,$copies,&$message) {
	// Starts Dexed and waits until it can receive a sound. $copies: a copy with its own settings for each port, otherwise the user's Dexed ($ports[0] may be '').
	// FALSE with the reason in $message if it did not start
	global $temp_dir;
	$program = dexed_program();
	$message = "Dexed did not start. Start it yourself, then play again.";
	if($program == '') return FALSE;
	$settings = dexed_settings_file();
	$user_settings = ($settings <> '') ? (string)@file_get_contents($settings) : '';
	$no_input = '';
	if(!$copies) {
		// The first time, Dexed has no MIDI input, hence no sound: it is ticked here. Dexed is not running, so it can't replace these settings
		$name = ($ports[0] <> '') ? dexed_input_name($ports[0]) : '';
		if($name <> '' AND $settings <> '' AND !in_array($name,dexed_inputs($user_settings),TRUE)) {
			if(!@is_dir(dirname($settings))) @mkdir(dirname($settings),0755,TRUE);
			if(@file_put_contents($settings,dexed_with_input($user_settings,$name,FALSE)) === FALSE) $name = '';
			}
		if($name == '' AND count(dexed_inputs($user_settings)) == 0)
			$no_input = "</small><br /><big><span class=\"red-text\">➡ You will hear nothing: Dexed has no MIDI input yet.</span></big><br />In the window of Dexed, click <b>Options ➡ Audio/MIDI Settings</b> and tick the port used as MIDI output by this project. Then STOP and play again. Dexed will remember it.<small>";
		}
	$homes = array();
	if($copies AND PHP_OS_FAMILY <> "Windows") {
		$folder = rtrim((string)realpath($temp_dir),"/")."/dexed_copies";
		foreach($ports as $port) {
			$home = $folder."/".dexed_copy_id($port);
			if(!is_dir(dirname($home.dexed_settings_place()))) @mkdir(dirname($home.dexed_settings_place()),0775,TRUE);
			if(@file_put_contents($home.dexed_settings_place(),dexed_with_input($user_settings,dexed_input_name($port),TRUE)) === FALSE) {
				$message = "The settings of a copy of Dexed could not be written in folder ‘temp_bolprocessor’.";
				return FALSE;
				}
			$homes[$port] = $home;
			}
		}
	$before = dexed_pids();
	$wanted = count($before) + count($ports);
	$start = microtime(TRUE);
	if(PHP_OS_FAMILY == "Darwin") {
		// -g: its window doesn't hide that of the performance. "env -i": "open" gives its environment to the application, and the standalone application ends the programs in which
		// it finds BOLPROCESSOR_FOLDER. Dexed may still put itself in front when it starts: dexed_give_front_back(). -n: another copy. CFFIXED_USER_HOME: home folder of this copy, where it reads its settings
		$front = dexed_front_application();
		foreach($ports as $port) {
			$command = "env -i HOME=".escapeshellarg(dexed_home())." PATH=/usr/bin:/bin /usr/bin/open -g ".($copies ? "-n " : '')."-a ".escapeshellarg($program);
			if($copies) $command .= " --env ".escapeshellarg("CFFIXED_USER_HOME=".$homes[$port])." --env BP_DEXED_COPY=".dexed_copy_id($port);
			$command .= " 2>&1";
			if(mamp_session_console()) mac_session_run($command,$ok);
			else {
				$output = array();
				exec($command,$output,$status);
				$ok = ($status == 0);
				}
			if(!$ok) return FALSE;
			}
		// Measured with Dexed 1.1.1: it is registered as an application ("checkin") 0.4 s after its launch and receives a sound at 0.6 s. The first launch of the day took 5 s
		while(microtime(TRUE) - $start < 20) {
			$output = array();
			exec("/usr/bin/lsappinfo list 2>/dev/null",$output);
			$ready = 0;
			$pids = dexed_pids();
			foreach(preg_split("/^(?= *\d+\) \")/m",implode("\n",$output)) as $application) if(preg_match("/^ *pid = (\d+)/m",$application,$match) AND in_array(intval($match[1]),$pids) AND strpos($application,"checkin time =") !== FALSE) $ready++;
			dexed_give_front_back($front,$pids);
			if($ready >= $wanted) break;
			usleep(200000);
			}
		$pids = dexed_pids();
		if(count($pids) < $wanted) return FALSE;
		$end = microtime(TRUE) + max(1.5,min(5,(microtime(TRUE) - $start) / 2));
		while(microtime(TRUE) < $end) {
			usleep(100000);
			dexed_give_front_back($front,$pids);
			}
		}
	else if(PHP_OS_FAMILY == "Windows") {
		$ok = TRUE;
		$started = $copies ? dexed_copies($before) : array();
		if($copies AND $settings <> '' AND !@is_dir(dirname($settings))) @mkdir(dirname($settings),0755,TRUE);
		foreach($ports as $port) {
			if($copies AND ($settings == '' OR @file_put_contents($settings,dexed_with_input($user_settings,dexed_input_name($port),TRUE)) === FALSE)) {
				$message = "The settings of Dexed could not be written.";
				$ok = FALSE;
				break;
				}
			if(($pid = dexed_start_windows($program)) == 0) $ok = FALSE;
			else if($copies) $started[dexed_copy_id($port)] = $pid;
			if(!$ok) break;
			}
		if($copies) {
			if($user_settings <> '') @file_put_contents($settings,$user_settings);
			@file_put_contents($temp_dir."dexed_copies.json",json_encode($started));
			}
		if(!$ok) return FALSE;
		}
	else {
		$connected = dexed_alsa_connected((string)@file_get_contents("/proc/asound/seq/clients"));
		foreach($ports as $port) {
			$environment = "env -u LD_LIBRARY_PATH -u BOLPROCESSOR_FOLDER ".(getenv("DISPLAY") === FALSE ? "DISPLAY=".oscrt_linux_display()." " : '');
			if($copies) {
				// The settings are in the home folder, whose files used by the display and the sound are still needed
				$user_home = dexed_home();
				if(getenv("XAUTHORITY") === FALSE) $environment .= "XAUTHORITY=".escapeshellarg($user_home."/.Xauthority")." ";
				foreach(array(".asoundrc",".config/pulse",".config/pipewire") as $file) if(@file_exists($user_home."/".$file) AND !@file_exists($homes[$port]."/".$file)) @symlink($user_home."/".$file,$homes[$port]."/".$file);
				$environment .= "HOME=".escapeshellarg($homes[$port])." BP_DEXED_COPY=".dexed_copy_id($port)." ";
				}
			exec("cd ".escapeshellarg(dirname($program))."; ".$environment."nohup ".escapeshellarg($program)." > /dev/null 2>&1 < /dev/null &");
			}
		// ALSA lists the programs using MIDI, with their connections: Dexed is ready when its input is connected. Without any (no input ticked), no need to wait for long
		while(microtime(TRUE) - $start < 15) {
			usleep(200000);
			if(dexed_alsa_connected((string)@file_get_contents("/proc/asound/seq/clients")) >= $connected + count($ports)) break;
			if($no_input <> '' AND microtime(TRUE) - $start > 4) break;
			if(microtime(TRUE) - $start > 3 AND count(dexed_pids()) < $wanted) return FALSE;
			}
		if(count(dexed_pids()) < $wanted) return FALSE;
		usleep(500000);
		}
	if(!$copies) $message = "Dexed has been started.".$no_input;
	else $message = (count($ports) > 1 ? count($ports)." copies" : "A copy")." of Dexed ".(count($ports) > 1 ? "have" : "has")." been started, listening to ".htmlspecialchars(implode(", ",$ports)).".";
	return TRUE;
	}

function dexed_front_application() {
	// MacOS: application in front, as array('pid' => ..., 'path' => ...), or NULL
	$output = array();
	exec("/usr/bin/lsappinfo info \"$(/usr/bin/lsappinfo front)\" 2>/dev/null",$output);
	$output = implode("\n",$output);
	if(!preg_match("/^ *pid = (\d+)/m",$output,$pid) OR !preg_match("/^ *bundle path=\"(.+\.app)\"/m",$output,$path)) return NULL;
	return array('pid' => intval($pid[1]),'path' => $path[1]);
	}

function dexed_give_front_back($front,$pids) {
	// MacOS: if Dexed is now in front, the application that was there before its launch (a browser, or the standalone application) comes back. Only "open" is allowed to do it
	if($front === NULL OR in_array($front['pid'],$pids)) return;
	$now = dexed_front_application();
	if($now === NULL OR !in_array($now['pid'],$pids)) return;
	exec("env -i HOME=".escapeshellarg(dexed_home())." PATH=/usr/bin:/bin /usr/bin/open -a ".escapeshellarg($front['path'])." 2>/dev/null");
	}

function dexed_start_windows($program) {
	// PowerShell ends 2 s after the window of Dexed is open (waiting 20 s at most). Its output goes to a file, as in windows_start_program(). Returns the process number, or 0
	global $temp_dir;
	$program = str_replace("/","\\",$program);
	$q = function($text) {return "'".str_replace("'","''",$text)."'";};
	$answer = rtrim(realpath($temp_dir),"/\\")."\\dexed_start.txt";
	@unlink($answer);
	// Windows gives the front to the window of Dexed, which hid that of the performance: for 2 s after its opening it is put behind the others, and the window that was in front gets back the keyboard.
	// Moving it must not prevent Dexed from starting, hence "try"
	$script = <<<'PS'
$ProgressPreference = 'SilentlyContinue'
$w = $null
try { $w = Add-Type -PassThru -Name Win -Namespace BP -MemberDefinition '[DllImport("user32.dll")] public static extern IntPtr GetForegroundWindow(); [DllImport("user32.dll")] public static extern bool SetForegroundWindow(IntPtr h); [DllImport("user32.dll")] public static extern bool SetWindowPos(IntPtr h, IntPtr after, int x, int y, int cx, int cy, uint flags);' } catch {}
$front = [IntPtr]::Zero
try { $front = $w::GetForegroundWindow() } catch {}
$p = Start-Process -FilePath PROGRAM -WorkingDirectory FOLDER -PassThru
for($i = 0; $i -lt 400; $i++) { Start-Sleep -Milliseconds 50; $p.Refresh(); if($p.HasExited -or $p.MainWindowHandle -ne 0) { break } }
for($i = 0; $i -lt 20; $i++) {
	try {
		$p.Refresh()
		$h = $p.MainWindowHandle
		if($i -lt 3 -or $w::GetForegroundWindow() -eq $h) {
			[void]$w::SetWindowPos($h, [IntPtr]1, 0, 0, 0, 0, 0x13)
			if($front -ne [IntPtr]::Zero) { [void]$w::SetForegroundWindow($front) }
			}
		} catch {}
	Start-Sleep -Milliseconds 100
	}
if(-not $p.HasExited) { "started $($p.Id)" }
PS;
	$script = strtr($script,array("PROGRAM" => $q($program),"FOLDER" => $q(dirname($program))));
	$process = @popen("powershell -NoProfile -EncodedCommand ".base64_encode(mb_convert_encoding($script,"UTF-16LE","UTF-8"))." > \"".$answer."\" 2>NUL","r");
	if($process === FALSE) return 0;
	pclose($process);
	return preg_match("/started (\d+)/",(string)@file_get_contents($answer),$match) ? intval($match[1]) : 0;
	}

function dexed_alsa_connected($clients) {
	// Content of /proc/asound/seq/clients: number of ports of Dexed receiving from another one
	$n = 0;
	foreach(preg_split("/^(?=Client +\d+ :)/m",$clients) as $client) if(preg_match("/^Client +\d+ : \"[^\"]*dexed/i",$client) AND strpos($client,"Connected From:") !== FALSE) $n++;
	return $n;
	}

function dexed_line_html($project,$copies) {
	// On the page of a project loading sounds of the DX7: what PLAY and PRODUCE will do about Dexed
	$link = function($text) use($project) {return "<a class=\"linkdotted\" href=\"#\" onclick=\"window.open('synthub.php?project=".urlencode($project)."#dexed','synthub','width=900,height=800,left=100'); return false;\">".$text."</a>";};
	if(!dexed_can_start()) return ($copies > 1) ? "Start ".$copies." copies of Dexed before playing, each with its own MIDI input." : "Start Dexed before playing.";
	if(!dexed_wanted()) return "Dexed is not started automatically (".$link("change").").";
	if(dexed_program() == '') return "Dexed was not found on this computer. If it is installed, ".$link("tell where it is").".";
	if($copies > 1) return $copies." copies of Dexed will be started when you play, if they are not running (".$link("change").").";
	return "Dexed will be started when you play, if it is not running (".$link("change").").";
	}

function synthub_outputs_of_part($part) {
	// MIDI outputs of the project (read by display_midi_ports()) whose filter accepts this part: array(index => name or number)
	global $MIDIoutput,$MIDIoutputname,$MIDIpartFilter,$NumberMIDIoutputs;
	$outputs = array();
	for($i = 0; $i < max(1,intval($NumberMIDIoutputs)); $i++) {
		if(($MIDIpartFilter[$i][$part - 1] ?? '1') == '0') continue;
		$outputs[$i] = (($MIDIoutputname[$i] ?? '') <> '') ? $MIDIoutputname[$i] : "#".($MIDIoutput[$i] ?? '');
		}
	return $outputs;
	}

function synthub_project_line($synth_file,$dir,$project,$url_this_page) {
	// Below the MIDI ports of a project in real-time MIDI: setup of synthesizers ("-sy" file), or buttons to choose or create one
	global $NumberMIDIoutputs,$synthub_resources_private;
	$escape = function($text) {return htmlspecialchars((string)$text,ENT_QUOTES);};
	$sounds_button = "<button type=\"button\" class=\"edit\" onclick=\"window.open('synthub.php?project=".urlencode($project)."','synthub','width=900,height=800,left=100'); return false;\">Sounds from SyntHub</button>";
	$reload = "if(checksaved()) window.location.replace(".json_encode($url_this_page."&newsynth=")." + encodeURIComponent(NAME));";
	$path = synthub_path($synth_file,$dir);
	echo "<div style=\"clear:both; background-color:transparent;\"><p>🎹 ";
	if($synth_file == '' OR $path == '') {
		if($synth_file <> '') echo "Synthesizer setup <span class=\"green-text\">‘".$escape($synth_file)."’</span> <span class=\"red-text\">is not on this computer</span><br />";
		$base = preg_replace("/^-[a-z]{2}\.|\.bp[a-z]{2}$/",'',basename(str_replace("\\","/",$project)));
		$name = ($synth_file <> '') ? substr($synth_file,4) : trim(preg_replace("/[^A-Za-z0-9_-]+/",'_',$base),"_");
		$setups = synthub_setups();
		echo "Instruments of synthesizers: <button type=\"button\" class=\"edit\" onclick=\"".$escape("var n = prompt('Name of the new setup (a file “-sy.”):',".json_encode($name)."); if(n) { n = '-sy.' + n.replace(/^-sy\\./,'').replace(/[^A-Za-z0-9_-]+/g,'_'); ".str_replace("NAME","n",$reload)." } return false;")."\">CREATE A SETUP</button>";
		if(count($setups) > 0) {
			echo " <select onchange=\"".$escape("if(this.value) { ".str_replace("NAME","this.value",$reload)." }")."\"><option value=\"\">or use…</option>";
			foreach($setups as $setup) echo "<option>".$escape($setup)."</option>";
			echo "</select>";
			}
		echo "&nbsp;".format_doc_link("synthub");
		echo "<br />".$sounds_button."</p></div>";
		return;
		}
	$parts = synthub_read_setup($path);
	echo "Synthesizer setup <span class=\"green-text\">‘".$escape($synth_file)."’</span>";
	echo " <a class=\"edit\" target=\"_blank\" href=\"synth.php?file=".urlencode($synthub_resources_private."/".$synth_file)."\"><button type=\"button\" class=\"edit\" onclick=\"window.open(this.parentNode.href,'synth_".preg_replace("/[^A-Za-z0-9]/",'_',$synth_file)."','width=900,height=800,left=150'); return false;\">EDIT</button></a>&nbsp;".format_doc_link("synthub");
	if(count($parts) > 0) echo "<br /><button type=\"button\" class=\"edit\" onclick=\"var d = document.getElementById('synth_instruments'); d.style.display = (d.style.display == 'none') ? 'block' : 'none'; return false;\">Show/hide synth instruments</button>";
	echo "</p>";
	if(count($parts) == 0) echo "<p>👉 This setup is empty: click EDIT to choose its instruments</p>";
	$dx7 = 0;
	$needs = $shared = $dx7_outputs = array();
	if(count($parts) > 0) {
		// 2027-01-02 The list is hidden until the button is clicked, unless an instrument is missing or has no output. Messages asking for an action are shown below it in all cases
		$list = "<table>";
		$problem = FALSE;
		foreach($parts as $p) {
			$d = synthub_describe($p['instrument']);
			$outputs = synthub_outputs_of_part($p['part']);
			foreach($outputs as $i => $output) $shared[$i][] = $p['part'];
			if(($d['maker'] ?? '') == "43") {
				$dx7++;
				$dx7_outputs[$p['part']] = array_key_first($outputs) ?? -1;
				foreach($outputs as $i => $output) if(PHP_OS_FAMILY == "Linux" AND dexed_through($output)) {
					$dx7_outputs[$p['part']] = $i;
					break;
					}
				}
			foreach(synthub_synths() as $s) if($s['name'] == ($d['Synthesizer'] ?? '')) $needs[$s['needs']] = TRUE;
			if(!isset($d['maker']) OR count($outputs) == 0) $problem = TRUE;
			$list .= "<tr><td>_part(".$p['part'].")</td><td>".(isset($d['maker']) ? "<b>".$escape($d['Sound'] ?? $p['instrument'])."</b> <small>(".$escape($d['Synthesizer'] ?? '').($p['channel'] <> 1 ? ", channel ".$p['channel'] : '').")</small>" : "<span class=\"red-text\">‘".$escape($p['instrument'])."’ is missing</span>")."</td>";
			$list .= "<td>➡ ".(count($outputs) > 0 ? $escape(implode(", ",$outputs)) : "<span class=\"red-text\">no MIDI output accepts it</span>")."</td></tr>";
			}
		echo "<div id=\"synth_instruments\" style=\"background-color:white; color:black; padding:6px; display:".($problem ? "block" : "none").";\">".$list."</table>";
		if(count($parts) > 1) echo "<small>Notes without _part() are played by all outputs.</small><br />";
		if(count($needs) > 0) echo "<small>Each output must be connected to ".$escape(implode(", or ",array_keys($needs))).". Other instruments (Pianoteq, General MIDI…) keep their own sound.</small>";
		echo "</div>";
		}
	$needed = count($parts);
	$conflict = FALSE;
	foreach($shared as $list) if(count($list) > 1) $conflict = TRUE;
	$numbers = array_column($parts,'part');
	if($needed > 1) {
		if(intval($NumberMIDIoutputs) < $needed) echo "<p><span class=\"red-text\">➡</span> Use ‘Add an output’ to get ".$needed." MIDI outputs, one for each part. <small>(Not needed if a synthesizer plays several parts on different channels: Dexed can’t.)</small></p>";
		else if($conflict OR count($shared) < $needed) {
			echo "<p><span class=\"red-text\">➡</span> ".($conflict ? "A MIDI output receives several parts." : "A part has no MIDI output.")." <button type=\"button\" class=\"save\" onclick=\"synthPartsToOutputs(".$escape(json_encode($numbers))."); return false;\">GIVE EACH PART ITS OWN OUTPUT</button></p>";
			echo "<script>
function synthPartsToOutputs(parts) {
	// Ticks the parts in the FILTER of each MIDI output: one part for each of the first outputs, the parts without instrument for the others. Then saves the MIDI ports
	var box, save = document.getElementsByName('savemidiport');
	for(var i = 0; i < ".intval($NumberMIDIoutputs)."; i++) for(var p = 1; p <= ".MAXPARTS."; p++) {
		box = document.getElementsByName('part_out_' + i + '_' + p);
		if(box.length > 0) box[0].checked = (i < parts.length) ? (p == parts[i]) : (parts.indexOf(p) < 0);
		}
	if(save.length > 0) save[0].click();
	}
</script>";
			}
		}
	if($needed < 2 OR (!$conflict AND count($shared) >= $needed)) echo dexed_ports_html($dx7_outputs);
	if($dx7 > 0) echo "<p><small id=\"dexed_line\" data-copies=\"".$dx7."\">".dexed_line_html($project,$dx7)."</small></p>";
	echo "<p>".$sounds_button." <button type=\"button\" class=\"edit\" onclick=\"".$escape(str_replace("NAME","'-'",$reload)." return false;")."\">Don’t use this setup</button></p></div>";
	}

function synthub_new_choice($content,$url_this_page) {
	// A setup was chosen or created: the page of the project is reloaded with "&newsynth=FILE" ("-" for none). Returns the new text of the project
	global $dir_synthub_resources_private;
	$file = basename((string)$_GET['newsynth']);
	echo "<script>history.replaceState(null,'',".json_encode($url_this_page).");</script>";
	if($file <> "-" AND !preg_match("/^-sy\.[A-Za-z0-9_-]+$/",$file)) return $content;
	if($file <> "-" AND !file_exists($dir_synthub_resources_private.$file)) synthub_write_setup($dir_synthub_resources_private.$file,array(),array());
	return add_synth_to_content($content,($file == "-") ? '' : $file);
	}
?>
