<?php
// 2026-12-31 Search of sounds on SyntHub, saved as instruments in "synthub_resources_private", see _synthub.php - by Claude
// 2027-01-01 Instruments are only downloaded here. They are given to the parts of a project by its setup ("-sy" file, synth.php). ?project= is the project from which the page was opened, if any
if(isset($_POST['listen'])) ob_start(); // _basic_tasks.php must not add anything to the JSON answer
require_once("_basic_tasks.php");

if(isset($_POST['listen'])) {
	// Called by the LISTEN buttons: address of the recording, which SyntHub signs for a short time
	ob_end_clean();
	header("Content-Type: application/json; charset=utf-8");
	header("Cache-Control: no-store");
	$sound = synthub_sound($_POST['listen'],300,$error);
	$audio = ($sound !== FALSE) ? ($sound['links']['audio'] ?? '') : '';
	if(str_starts_with($audio,synthub_api()."/")) $audio = substr($audio,strlen(synthub_api()));
	if($sound !== FALSE AND !str_starts_with($audio,"/")) $error = "This sound has no recording.";
	echo json_encode(($error <> '') ? array('error' => $error) : array('url' => synthub_api().$audio));
	die();
	}

function synthub_checked_path($path,$pattern) {
	global $bp_application_path;
	$path = str_replace("\\","/",(string)$path);
	if($path == '' OR $path[0] == "/" OR strpos($path,"..") !== FALSE OR strpos($path,":") !== FALSE OR !preg_match($pattern,$path)) return '';
	return is_file($bp_application_path.$path) ? $path : '';
	}

$this_title = "Sounds from SyntHub";
$project = synthub_checked_path($_GET['project'] ?? '',"/(^|\/)(-gr\.|-da\.)[^\/]+$|\.(bpgr|bpda)$/");
foreach(synthub_setups() as $setup) synthub_convert_old($dir_synthub_resources_private.$setup);
$url_this_page = "synthub.php?project=".urlencode($project);
$synths = synthub_synths();
$synth = $_REQUEST['synth'] ?? '';
if(!is_string($synth) OR !isset($synths[$synth])) $synth = array_key_first($synths);
$words = trim(substr((string)($_REQUEST['words'] ?? ''),0,80));
$offset = max(0,intval($_REQUEST['offset'] ?? 0));
$message = $chosen = $done = '';

if(isset($_POST['save_id'])) {
	$new_id = trim((string)($_POST['synthub_id'] ?? ''));
	if(preg_match("/\/u\/([^\/\s]+)/",$new_id,$match)) $new_id = $match[1]; // 2027-01-02 The whole personal address was pasted: https://mcp.synthub.org/u/IDENTIFIER/mcp
	if($new_id <> '' AND !synthub_valid_id($new_id)) $message = "This identifier is not valid.";
	else {
		save_settings("synthub_id",$new_id);
		$synthub_id = $new_id;
		$done = "The identifier has been ".($new_id == '' ? "deleted" : "saved").".";
		}
	}
if(isset($_POST['save_dexed'])) { // 2027-01-01
	$new_path = trim((string)($_POST['dexed_path'] ?? ''),"\"' \t\r\n");
	// The checkbox is saved even if the place is incorrect
	$dexed_off = isset($_POST['dexed_on']) ? '' : "1";
	save_settings("dexed_off",$dexed_off);
	if($new_path <> '' AND !dexed_valid($new_path)) $message = "Dexed was not found at this place.";
	else {
		$dexed_path = str_replace("\\","/",$new_path);
		save_settings("dexed_path",$dexed_path);
		$done = "Saved: Dexed will ".(dexed_wanted() ? '' : "not ")."be started when a project needs it.";
		}
	// 2027-01-02 The line about Dexed is changed in the page of the project, without reloading it
	$lines = array();
	for($i = 1; $i <= MAXPARTS; $i++) $lines[$i] = dexed_line_html($project,$i);
	echo "<script>
try {
	var line = window.opener.document.getElementById('dexed_line'), lines = ".json_encode($lines,JSON_HEX_TAG).";
	if(line) line.innerHTML = lines[line.getAttribute('data-copies')];
	}
catch(e) { }
</script>";
	}
if(isset($_POST['use'])) {
	$sound = synthub_sound($_POST['use'],86400,$message);
	if($sound !== FALSE) $chosen = synthub_save($sound,$message);
	}
// Instruments already downloaded, moved to the trash
$deleted = $_POST['delete_instrument'] ?? '';
if($deleted <> '' AND in_array($deleted,synthub_instruments(),TRUE)) {
	if(@rename($dir_synthub_resources_private.$deleted.".txt",$dir_trash_folder.$deleted.".txt")) $done = "‘".$deleted."’ has been moved to the trash.";
	else $message = "‘".$deleted."’ could not be deleted.";
	}
if($chosen <> '') $done = "Instrument ‘".$chosen."’ has been downloaded. It can now be chosen in a setup.";

require_once("_header.php");
display_darklight();
// The page of a setup (synth.php), if it opened this one, adds the instrument to its menus
if($chosen <> '') echo "<script>try { if(window.opener && window.opener.synthAddInstrument) window.opener.synthAddInstrument(".json_encode($chosen,JSON_HEX_TAG).",".json_encode((synthub_describe($chosen)["Sound"] ?? $chosen),JSON_HEX_TAG).", true); } catch(e) {}</script>";
echo "<h2>Sounds from SyntHub</h2>";
echo "<p><a class=\"linkdotted\" target=\"_blank\" href=\"https://synthub.org/\">SyntHub</a> shares settings of synthesizers: you need the synthesizer, or a program imitating it, connected to a MIDI output. Other instruments (Pianoteq, General MIDI…) ignore them.</p><p>The sounds you download are instruments for the <b>setup</b> of a project (a file ‘-sy.’), which gives one to each part. Create it below the MIDI ports of the project, in real-time MIDI.</p>";
if($done <> '') echo "<p><big><span class=\"green-text\">✅ ".$done."</span></big></p>";
if($message <> '') {
	if(isset($_POST['use'])) {
		$message = "The sound was not downloaded. ".$message;
		echo "<script>window.addEventListener('load',function() {alert(".json_encode($message,JSON_HEX_TAG).");});</script>";
		}
	echo "<p><big><span class=\"red-text\">➡ ".htmlspecialchars($message)."</span></big></p>";
	}
echo "<form method=\"get\" action=\"synthub.php\"><input type=\"hidden\" name=\"project\" value=\"".htmlspecialchars($project)."\">";
echo "<p>Synthesizer: <select name=\"synth\">";
foreach($synths as $id => $s) echo "<option value=\"".$id."\"".($id == $synth ? " selected" : '').">".$s['name']."</option>";
echo "</select> Name of the sound: <input type=\"text\" name=\"words\" size=\"20\" value=\"".htmlspecialchars($words)."\" placeholder=\"e.g. koto\">";
echo " <input type=\"submit\" class=\"save\" value=\"SEARCH\"></p></form>";
echo "<p>".$synths[$synth]['advice']."</p>";

if($words <> '') {
	$result = synthub_search($synth,$words,$offset,$error);
	if($result === FALSE) echo "<p><span class=\"red-text\">➡</span> ".htmlspecialchars($error)."</p>";
	else {
		$sounds = is_array($result['presets'] ?? NULL) ? $result['presets'] : array();
		$total = intval($result['total'] ?? count($sounds));
		echo "<p><b>".$total."</b> sound".($total == 1 ? '' : "s")." found".($total > count($sounds) ? ", ".($offset + 1)." to ".($offset + count($sounds))." shown" : '')."</p>";
		echo "<form method=\"post\" action=\"".$url_this_page."\"><input type=\"hidden\" name=\"synth\" value=\"".$synth."\"><input type=\"hidden\" name=\"words\" value=\"".htmlspecialchars($words)."\"><input type=\"hidden\" name=\"offset\" value=\"".$offset."\">";
		echo "<table class=\"thinborder\">";
		foreach($sounds as $sound) {
			$id = $sound['id'] ?? '';
			if(!is_string($id) OR !preg_match("/^p[0-9a-f]{6,40}$/",$id) OR empty($sound['has_sysex'])) continue;
			echo "<tr><td style=\"padding:4px;\"><b>".htmlspecialchars(synthub_line_of_text($sound['name'] ?? ''))."</b></td><td style=\"padding:4px;\">".htmlspecialchars(synthub_line_of_text($sound['author']['name'] ?? ''))."<br /><small>".htmlspecialchars(synthub_licence($sound))."</small></td>";
			echo "<td style=\"padding:4px;\">".(!empty($sound['has_audio']) ? "<button type=\"button\" class=\"produce\" onclick=\"synthubListen(this,'".$id."');\">LISTEN</button>" : "<small>no recording</small>")."</td>";
			echo "<td style=\"padding:4px;\"><button type=\"submit\" class=\"save\" name=\"use\" value=\"".$id."\" >DOWNLOAD</button> <a class=\"linkdotted\" target=\"_blank\" href=\"https://synthub.org/presets/".$id."/\"><small>page</small></a></td></tr>";
			}
		echo "</table></form>";
		$link = $url_this_page."&synth=".urlencode($synth)."&words=".urlencode($words)."&offset=";
		echo "<p>";
		if($offset > 0) echo "<a class=\"linkdotted\" href=\"".$link.max(0,$offset - SYNTHUB_PAGE)."\">Previous</a>&nbsp;&nbsp;";
		if($offset + count($sounds) < $total AND count($sounds) > 0) echo "<a class=\"linkdotted\" href=\"".$link.($offset + count($sounds))."\">Next</a>";
		echo "</p><p><audio id=\"synthub_audio\" controls style=\"display:none;\"></audio> <span id=\"synthub_message\" class=\"red-text\"></span></p>";
		echo "<p><small>“No licence declared” means that you may not have the right to distribute the sound with your project.</small></p>";
		echo "<script>
function synthubListen(button,id) {
	var data = new FormData(), message = document.getElementById('synthub_message'), audio = document.getElementById('synthub_audio');
	data.append('listen',id);
	message.textContent = '';
	button.disabled = true;
	fetch('synthub.php',{method:'POST',body:data}).then(function(r) {return r.json();}).then(function(r) {
		if(r.error) message.textContent = r.error;
		else {
			audio.style.display = '';
			audio.src = r.url;
			return audio.play();
			}
		}).catch(function() {message.textContent = 'This recording could not be played.';}).finally(function() {button.disabled = false;});
	}
</script>";
		}
	}
$instruments = synthub_instruments();
if(count($instruments) > 0) {
	$used = array();
	foreach(synthub_setups() as $setup) foreach(synthub_read_setup($dir_synthub_resources_private.$setup) as $p) $used[$p['instrument']][$setup] = TRUE;
	echo "<h3>Your instruments</h3><form method=\"post\" action=\"".$url_this_page."&synth=".urlencode($synth)."&words=".urlencode($words)."&offset=".$offset."\"><table class=\"thinborder\">";
	foreach($instruments as $instrument) {
		$d = synthub_describe($instrument);
		$setups = array_keys($used[$instrument] ?? array());
		echo "<tr><td style=\"padding:4px;\"><b>".htmlspecialchars($d['Sound'] ?? $instrument)."</b><br /><small>".$instrument."</small></td>";
		echo "<td style=\"padding:4px;\">".htmlspecialchars($d['Synthesizer'] ?? '')."<br /><small>".htmlspecialchars($d['Author'] ?? '').", ".htmlspecialchars($d['Licence'] ?? '')."</small></td>";
		echo "<td style=\"padding:4px;\"><small>".(count($setups) > 0 ? "used by ".htmlspecialchars(implode(", ",$setups)) : "not used")."</small></td>";
		echo "<td style=\"padding:4px;\"><button type=\"submit\" class=\"edit\" name=\"delete_instrument\" value=\"".$instrument."\" onclick=\"return confirm('Move this instrument to the trash?".(count($setups) > 0 ? " Setups using it will no longer load it." : '')."');\">delete</button></td></tr>";
		}
	echo "</table></form>";
	}
// 2027-01-01 Dexed started by PLAY and PRODUCE
if(dexed_can_start()) {
	$dexed_found = dexed_program();
	$dexed_example = (PHP_OS_FAMILY == "Darwin") ? "/Applications/Dexed.app" : ((PHP_OS_FAMILY == "Windows") ? "C:\\Program Files\\Dexed\\Dexed.exe" : "/home/me/Dexed/Dexed");
	echo "<h3 id=\"dexed\">Dexed</h3><form method=\"post\" action=\"".$url_this_page."&synth=".urlencode($synth)."\"><input type=\"hidden\" name=\"words\" value=\"".htmlspecialchars($words)."\"><input type=\"hidden\" name=\"offset\" value=\"".$offset."\">";
	echo "<p><label><input type=\"checkbox\" name=\"dexed_on\"".(dexed_wanted() ? " checked" : '')."> Start Dexed when a project plays sounds of the DX7, if it is not running</label> <input type=\"submit\" class=\"save\" name=\"save_dexed\" value=\"SAVE\"><br /><small>Uncheck it if you have a real DX7, or use Dexed as a plug-in of another program.</small></p>";
	echo "<p><small>".($dexed_found <> '' ? "Found: <span class=\"green-text\">".htmlspecialchars($dexed_found)."</span>" : "<span class=\"red-text\">Dexed was not found.</span> If it is installed, type its place, e.g. ".htmlspecialchars($dexed_example))."<br />Place of Dexed (only if it is not found): <input type=\"text\" name=\"dexed_path\" size=\"50\" value=\"".htmlspecialchars($dexed_path ?? '')."\"> <input type=\"submit\" class=\"edit\" name=\"save_dexed\" value=\"SAVE THIS PLACE\"></small></p></form>";
	}
echo "<form method=\"post\" action=\"".$url_this_page."&synth=".urlencode($synth)."\"><input type=\"hidden\" name=\"words\" value=\"".htmlspecialchars($words)."\"><input type=\"hidden\" name=\"offset\" value=\"".$offset."\"><h3 id=\"synthub_id\">SyntHub account</h3><p><small>SyntHub needs the identifier of your account to give sounds:<br />1) <a class=\"linkdotted\" target=\"_blank\" href=\"https://synthub.org/account/\">sign in or create an account</a> (free);<br />2) copy your personal address in the <a class=\"linkdotted\" target=\"_blank\" href=\"https://synthub.org/build/#install\">install box</a> (https://mcp.synthub.org/u/…/mcp);<br />3) paste it here: <input type=\"text\" name=\"synthub_id\" size=\"50\" value=\"".htmlspecialchars($synthub_id ?? '')."\"> <input type=\"submit\" class=\"save\" name=\"save_id\" value=\"SAVE\"></small></p></form>";
?>
