<?php
// 2026-12-29 Page of a lights file ("-li.NAME"): description of the lamps (DMX512) and of their cues, see _dmx.php and DMX.c - by Claude
require_once("_basic_tasks.php");

if(isset($_GET['file'])) $file = urldecode($_GET['file']);
else $file = '';
if($file == '') die();
$url_this_page = "lights.php?file=".urlencode($file);
save_settings("last_page",$url_this_page);
$table = explode(SLASH,$file);
$filename = end($table);
$this_file = $bp_application_path.$file;
$dir = str_replace($filename,'',$this_file);
$current_directory = str_replace(SLASH.$filename,'',$file);
save_settings("last_directory",$current_directory);

require_once("_header.php");
display_darklight();

echo "<p>";
echo "&nbsp;".workspace_button($current_directory,TRUE,TRUE);
echo link_to_help();

ai_ask_button($file);
echo "<h2>Lights file “".$filename."”</h2>";
save_settings("last_name",$filename);

if(isset($_POST['savethisfile'])) {
	$content = $_POST['thistext'];
	if(trim($content) <> '') {
		echo saved_file_alert($this_file);
		$handle = fopen($this_file,"w");
		$file_header = $top_header."\n// Lights file saved as \"".$filename."\". Date: ".gmdate('Y-m-d H:i:s')." GMT";
		fwrite($handle,$file_header."\n");
		fwrite($handle,$content);
		fclose($handle);
		chmod($this_file,$permissions);
		}
	}

$upload_message = upload_project("lights");
$undo_upload_project_message = undo_upload_project();

try_create_new_file($this_file,$filename);
$content = @file_get_contents($this_file);
if($content === FALSE) ask_create_new_file($url_this_page,$filename);
if(isset($_POST['createfile']) AND trim($content) == '') {
	// A new file starts with an example
	$content = (string)@file_get_contents("lights_template");
	@file_put_contents($this_file,$content);
	}
if(MB_CONVERT_OK) $content = mb_convert_encoding($content,'UTF-8','UTF-8');
$grammar_file = $objects_file = $csound_file = $tonality_file = $alphabet_file = $settings_file = $orchestra_file = $interaction_file = $midisetup_file = $timebase_file = $keyboard_file = $glossary_file = '';
// The header (the first two lines when they are comments written by the interface) is shown above the text, as on other pages
$headers = array();
$lines = preg_split("/\r\n|\r|\n/u",$content);
if(preg_match("/^\/\/ Bol Processor/u",$lines[0])) {
	$headers[] = array_shift($lines);
	if(isset($lines[0]) AND preg_match("/^\/\/ Lights file saved as/u",$lines[0])) $headers[] = array_shift($lines);
	}
$content = implode("\n",$lines);
if(count($headers) > 0) echo "<p class=\"green-text\">".implode("<br />",array_map('htmlspecialchars',$headers))."</p>";

// Lines that the console would ignore
$errors = dmx_check_lights($this_file,$summary);
if(count($errors) > 0) {
	echo "<p><span class=\"red-text\">➡ These lines are incorrect and will be ignored:</span></p><ul>";
	foreach($errors as $error) {
		list($number,$reason,$text) = $error;
		if($number > 0) echo "<li>Line ".($number - count($headers)).": <span class=\"green-text\">".htmlspecialchars($text)."</span><br />".htmlspecialchars($reason)."</li>";
		else echo "<li>".htmlspecialchars($reason)."</li>";
		}
	echo "</ul>";
	}
else if($summary <> '') echo "<p>✅ This description is correct: ".htmlspecialchars($summary)."</p>";

echo "<form method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
echo "<p id=\"downloadupload\"><button class=\"edit\" onclick=\"togglesearch(); return false;\">SEARCH & REPLACE</button>&nbsp;&nbsp;<button class=\"save\" onclick=\"toggledownload(); return false;\">DOWNLOAD / UPLOAD</button></p>";
download_upload_project_form($dir,$filename,"lights",'');
find_replace_form("thistext");
echo $upload_message; echo $undo_upload_project_message;

echo "<div style=\"display:flex; flex-wrap:wrap; gap:20px; align-items:flex-start; background-color:transparent;\"><div style=\"background-color:transparent;\">";
echo "<p style=\"text-align:left;\"><input class=\"save\" type=\"submit\" onclick=\"clearsave();\" name=\"savethisfile\" value=\"SAVE ‘".$filename."’\">&nbsp;&nbsp;<a class=\"linkdotted\" href=\"#lights_syntax\">Syntax of this file</a></p>";
echo "<textarea id=\"thistext\" name=\"thistext\" oninput=\"tellsave()\" onchange=\"tellsave()\" rows=\"40\" style=\"width:700px;\">".htmlspecialchars($content)."</textarea>";
echo "</div>";

echo "<div id=\"lights_syntax\" class=\"thinborder\" style=\"max-width:460px; font-size:small; padding:0px 10px;\">";
echo "<p><b>Lamps</b></p>";
echo "<p><span class=\"green-text\">Fixture front = universe 0 channel 1: dimmer red green blue</span><br />A lamp using channels 1 to 4 of universe 0. Its parameters may have any name; write “-” for a channel that is not used.</p>";
echo "<p><span class=\"green-text\">Group sides = left right</span><br />“all” is the group of all lamps.</p>";
echo "<p><span class=\"green-text\">Start front pan 50</span><br />Level before the first cue (otherwise 0).</p>";
echo "<p><span class=\"green-text\">Stop fade = 1 s</span><br />Fade to black at the end and on STOP.</p>";
echo "<p><b>Cues</b></p>";
echo "<p><span class=\"green-text\">Cue sunrise<br />0% back dimmer 0 red 100, front dimmer 20<br />100% back dimmer 100</span><br />Levels (0 to 100) at a percentage of the duration of the object, or at a time after its start: <span class=\"green-text\">250 ms</span>, <span class=\"green-text\">1.5 s</span>.</p>";
echo "<p><span class=\"green-text\">Cue pulse repeat 500 ms</span><br />Played again and again until the end of the object.</p>";
echo "<p><b>Lighting desk</b></p>";
echo "<p><span class=\"green-text\">Cue verse<br />0% osc /eos/cue/1/12/fire<br />0% msc go 12 list 1</span><br />A cue may send messages to a desk or a program having its own cues, by OSC or MIDI Show Control.</p>";
echo "<p><span class=\"green-text\">On end osc /lights/cue 0</span><br />Also on <span class=\"green-text\">start</span>, <span class=\"green-text\">pause</span>, <span class=\"green-text\">continue</span> and <span class=\"green-text\">panic</span>. Example: -li.desk</p>";
echo "<p><b>Faders and pads</b> (in the interaction file)</p>";
echo "<p><span class=\"green-text\">IN Light sides = controller #49 channel 1<br />IN Blackout = pad 7 channel 1<br />IN Cue flash = pad 0 channel 1 duration 250 ms</span><br />Level of a lamp, a group or “all”; lights off, then on again; cue played at once. Example: ‘-in.lights_pads’.</p>";
echo "<p><b>In the project</b></p>";
echo "<p>Write <span class=\"green-text\">".htmlspecialchars($filename)."</span> on top of the grammar or data, and the names of the cues in its alphabet. Then give the lights a field of their own:<br /><span class=\"green-text\">{4, C4 D4 E4 F4, sunrise _ flash -}</span></p>";
echo "<p>➡ <a class=\"linkdotted\" target=\"_blank\" href=\"https://bolprocessor.org/lights-dmx/\">Lights (DMX512)</a></p>";
echo "<p>⚠️ Flashing lights may cause seizures in some people. Never use DMX512 to control anything dangerous.</p>";
echo "</div></div>";
$data_file = $weights_file = '';
echo "</form>";
echo "<script>\nwindow.onload = function() { settogglesearch(); settoggledownload(); };\n</script>\n";
?>
