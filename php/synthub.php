<?php
// 2026-12-31 Search of a sound on SyntHub for a project (?project=ctests/-gr.NAME), or content of a sound saved (?file=synthub_resources_private/-sy.NAME), see _synthub.php - by Claude
if(isset($_POST['listen'])) ob_start(); // _basic_tasks.php must not add anything to the JSON answer
require_once("_basic_tasks.php");

if(isset($_POST['listen'])) {
	// Called by the LISTEN buttons: address of the recording, which SyntHub signs for a short time
	ob_end_clean();
	header("Content-Type: application/json; charset=utf-8");
	header("Cache-Control: no-store");
	$sound = synthub_sound($_POST['listen'],300,$error);
	$audio = ($sound !== FALSE) ? ($sound['links']['audio'] ?? '') : '';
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
if(isset($_GET['file'])) {
	$file = synthub_checked_path($_GET['file'],"/(^|\/)-sy\.[^\/]+$/");
	if($file == '') die("File not found");
	require_once("_header.php");
	display_darklight();
	echo "<h2>Sound of a synthesizer “".htmlspecialchars(basename($file))."”</h2>";
	foreach(synthub_describe($bp_application_path.$file) as $key => $value) echo "<p>".$key.": <span class=\"green-text\">".htmlspecialchars($value)."</span></p>";
	echo "<p>Write its name on top of a grammar or data to load it before a performance in real-time MIDI.</p>";
	die();
	}

$project = synthub_checked_path($_GET['project'] ?? '',"/(^|\/)(-gr\.|-da\.)[^\/]+$|\.(bpgr|bpda)$/");
if($project == '') die("Project not found");
$is_grammar = (type_of_file(basename($project))['type'] == "grammar");
$url_this_page = "synthub.php?project=".urlencode($project);
$synths = synthub_synths();
$synth = $_REQUEST['synth'] ?? '';
if(!is_string($synth) OR !isset($synths[$synth])) $synth = array_key_first($synths);
$words = trim(substr((string)($_REQUEST['words'] ?? ''),0,80));
$offset = max(0,intval($_REQUEST['offset'] ?? 0));
$channel = intval($_REQUEST['channel'] ?? 1);
if($channel < 1 OR $channel > 16) $channel = 1;
$message = $chosen = $done = '';

if(isset($_POST['save_id'])) {
	$new_id = trim((string)($_POST['synthub_id'] ?? ''));
	if($new_id <> '' AND !synthub_valid_id($new_id)) $message = "This identifier is not valid.";
	else {
		save_settings("synthub_id",$new_id);
		$synthub_id = $new_id;
		$done = "The identifier has been ".($new_id == '' ? "deleted" : "saved").".";
		}
	}
if(isset($_POST['save_dexed'])) { // 2027-01-01
	$new_path = trim((string)($_POST['dexed_path'] ?? ''),"\"' \t\r\n");
	if($new_path <> '' AND !dexed_valid($new_path)) $message = "Dexed was not found at this place.";
	else {
		$dexed_path = str_replace("\\","/",$new_path);
		$dexed_off = isset($_POST['dexed_on']) ? '' : "1";
		save_settings("dexed_path",$dexed_path);
		save_settings("dexed_off",$dexed_off);
		$done = "The settings of Dexed have been saved.";
		}
	}
if(isset($_POST['use'])) {
	$sound = synthub_sound($_POST['use'],86400,$message);
	if($sound !== FALSE) $chosen = synthub_save($sound,$channel,$message);
	}
// Sounds already saved: used again without asking SyntHub, or moved to the trash
$saved_file = $_POST['use_saved'] ?? ($_POST['delete_saved'] ?? '');
if($saved_file <> '' AND in_array($saved_file,synthub_saved_sounds(),TRUE)) {
	if(isset($_POST['use_saved'])) $chosen = $saved_file;
	else if(@rename($dir_synthub_resources_private.$saved_file,$dir_trash_folder.$saved_file)) $done = "‘".$saved_file."’ has been moved to the trash.";
	else $message = "‘".$saved_file."’ could not be deleted.";
	}

require_once("_header.php");
display_darklight();
if($chosen <> '') {
	// The page of the project adds the line and saves itself, as with settings_list.php
	$url_project = ($is_grammar ? "grammar.php" : "data.php")."?file=".urlencode(str_replace('/',SLASH,$project))."&newsynth=".urlencode($chosen);
	echo "<h2>Sounds from SyntHub</h2><p>✅ Saved as <span class=\"green-text\">‘".htmlspecialchars($chosen)."’</span>.</p>";
	echo "<p><a class=\"linkdotted\" href=\"".$url_project."\">Add it to the project</a> (if its page has been closed)</p>";
	echo "<script>if(window.opener && !window.opener.closed) { window.opener.location.replace(".json_encode($url_project)."); window.close(); }</script>";
	die();
	}

echo "<h2>Sounds from SyntHub</h2>";
echo "<p>For project <span class=\"green-text\">‘".htmlspecialchars(basename($project))."’</span> in real-time MIDI. <a class=\"linkdotted\" target=\"_blank\" href=\"https://synthub.org/\">SyntHub</a> shares settings of synthesizers: you need the synthesizer, or a program imitating it, connected to the MIDI output. Other instruments (Pianoteq, General MIDI…) ignore them.</p>";
if($done <> '') echo "<p><big><span class=\"green-text\">✅ ".$done."</span></big></p>";
if($message <> '') {
	if(isset($_POST['use'])) {
		$message = "The sound was not added to the project. ".$message;
		echo "<script>window.addEventListener('load',function() {alert(".json_encode($message,JSON_HEX_TAG).");});</script>";
		}
	echo "<p><big><span class=\"red-text\">➡ ".htmlspecialchars($message)."</span></big></p>";
	}
echo "<form method=\"get\" action=\"synthub.php\"><input type=\"hidden\" name=\"project\" value=\"".htmlspecialchars($project)."\">";
echo "<p>Synthesizer: <select name=\"synth\">";
foreach($synths as $id => $s) echo "<option value=\"".$id."\"".($id == $synth ? " selected" : '').">".$s['name']."</option>";
echo "</select> Name of the sound: <input type=\"text\" name=\"words\" size=\"20\" value=\"".htmlspecialchars($words)."\" placeholder=\"e.g. koto\">";
echo " MIDI channel: <select name=\"channel\">";
for($i = 1; $i <= 16; $i++) echo "<option".($i == $channel ? " selected" : '').">".$i."</option>";
echo "</select> <input type=\"submit\" class=\"save\" value=\"SEARCH\"></p></form>";
echo "<p>".$synths[$synth]['advice']."</p>";

if($words <> '') {
	$result = synthub_search($synth,$words,$offset,$error);
	if($result === FALSE) echo "<p><span class=\"red-text\">➡</span> ".htmlspecialchars($error)."</p>";
	else {
		$sounds = is_array($result['presets'] ?? NULL) ? $result['presets'] : array();
		$total = intval($result['total'] ?? count($sounds));
		echo "<p><b>".$total."</b> sound".($total == 1 ? '' : "s")." found".($total > count($sounds) ? ", ".($offset + 1)." to ".($offset + count($sounds))." shown" : '')."</p>";
		echo "<form method=\"post\" action=\"".$url_this_page."\"><input type=\"hidden\" name=\"synth\" value=\"".$synth."\"><input type=\"hidden\" name=\"words\" value=\"".htmlspecialchars($words)."\"><input type=\"hidden\" name=\"offset\" value=\"".$offset."\"><input type=\"hidden\" name=\"channel\" value=\"".$channel."\">";
		echo "<table class=\"thinborder\">";
		foreach($sounds as $sound) {
			$id = $sound['id'] ?? '';
			if(!is_string($id) OR !preg_match("/^p[0-9a-f]{6,40}$/",$id) OR empty($sound['has_sysex'])) continue;
			echo "<tr><td style=\"padding:4px;\"><b>".htmlspecialchars(synthub_line_of_text($sound['name'] ?? ''))."</b></td><td style=\"padding:4px;\">".htmlspecialchars(synthub_line_of_text($sound['author']['name'] ?? ''))."<br /><small>".htmlspecialchars(synthub_licence($sound))."</small></td>";
			echo "<td style=\"padding:4px;\">".(!empty($sound['has_audio']) ? "<button type=\"button\" class=\"produce\" onclick=\"synthubListen(this,'".$id."');\">LISTEN</button>" : "<small>no recording</small>")."</td>";
			echo "<td style=\"padding:4px;\"><button type=\"submit\" class=\"save\" name=\"use\" value=\"".$id."\" onclick=\"return confirm('This sound needs ".$synths[$synth]['needs'].", connected to the MIDI output. Do you have it?');\">USE THIS SOUND</button> <a class=\"linkdotted\" target=\"_blank\" href=\"https://synthub.org/presets/".$id."/\"><small>page</small></a></td></tr>";
			}
		echo "</table></form>";
		$link = $url_this_page."&synth=".urlencode($synth)."&words=".urlencode($words)."&channel=".$channel."&offset=";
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
$saved_sounds = synthub_saved_sounds();
if(count($saved_sounds) > 0) {
	echo "<h3>Your sounds</h3><form method=\"post\" action=\"".$url_this_page."&synth=".urlencode($synth)."&channel=".$channel."&words=".urlencode($words)."&offset=".$offset."\"><table class=\"thinborder\">";
	foreach($saved_sounds as $saved_file) {
		$d = synthub_describe($dir_synthub_resources_private.$saved_file);
		echo "<tr><td style=\"padding:4px;\"><b>".htmlspecialchars($d['Sound'] ?? $saved_file)."</b><br /><small>".$saved_file."</small></td>";
		echo "<td style=\"padding:4px;\">".htmlspecialchars($d['Synthesizer'] ?? '')."<br /><small>channel ".htmlspecialchars($d['Channel'] ?? '?').", ".htmlspecialchars($d['Licence'] ?? '')."</small></td>";
		echo "<td style=\"padding:4px;\"><button type=\"submit\" class=\"save\" name=\"use_saved\" value=\"".$saved_file."\">USE THIS SOUND</button> <button type=\"submit\" class=\"edit\" name=\"delete_saved\" value=\"".$saved_file."\" onclick=\"return confirm('Move this sound to the trash? Projects using it will no longer load it.');\">delete</button></td></tr>";
		}
	echo "</table></form>";
	}
// 2027-01-01 Dexed started by PLAY and PRODUCE
if(dexed_can_start()) {
	$dexed_found = dexed_program();
	$dexed_example = (PHP_OS_FAMILY == "Darwin") ? "/Applications/Dexed.app" : ((PHP_OS_FAMILY == "Windows") ? "C:\\Program Files\\Dexed\\Dexed.exe" : "/home/me/Dexed/Dexed");
	echo "<h3 id=\"dexed\">Dexed</h3><form method=\"post\" action=\"".$url_this_page."&synth=".urlencode($synth)."&channel=".$channel."\"><input type=\"hidden\" name=\"words\" value=\"".htmlspecialchars($words)."\"><input type=\"hidden\" name=\"offset\" value=\"".$offset."\">";
	echo "<p><label><input type=\"checkbox\" name=\"dexed_on\"".(dexed_wanted() ? " checked" : '')."> Start Dexed when a project plays a sound of the DX7, if it is not running</label><br /><small>Uncheck it if you have a real DX7, or use Dexed as a plug-in of another program.</small></p>";
	echo "<p><small>".($dexed_found <> '' ? "Found: <span class=\"green-text\">".htmlspecialchars($dexed_found)."</span>" : "<span class=\"red-text\">Dexed was not found.</span> If it is installed, type its place, e.g. ".htmlspecialchars($dexed_example))."<br />Place of Dexed (only if it is not found): <input type=\"text\" name=\"dexed_path\" size=\"50\" value=\"".htmlspecialchars($dexed_path ?? '')."\"> <input type=\"submit\" class=\"edit\" name=\"save_dexed\" value=\"SAVE\"></small></p></form>";
	}
echo "<form method=\"post\" action=\"".$url_this_page."&synth=".urlencode($synth)."&channel=".$channel."\"><input type=\"hidden\" name=\"words\" value=\"".htmlspecialchars($words)."\"><input type=\"hidden\" name=\"offset\" value=\"".$offset."\"><p><small>SyntHub identifier (optional, allows more sounds to be read; see <a class=\"linkdotted\" target=\"_blank\" href=\"https://synthub.org/account/\">your account</a>): <input type=\"text\" name=\"synthub_id\" size=\"30\" value=\"".htmlspecialchars($synthub_id ?? '')."\"> <input type=\"submit\" class=\"edit\" name=\"save_id\" value=\"SAVE\"></small></p></form>";
?>
