<?php
// 2027-01-01 Page of a setup of synthesizers ("-sy.NAME" in "synthub_resources_private"): instruments given to the parts of a project in real-time MIDI, see _synthub.php and SynthSound.c - by Claude
require_once("_basic_tasks.php");

$file = str_replace("\\","/",(string)($_GET['file'] ?? ''));
$filename = basename($file);
if($file == '' OR $file[0] == "/" OR strpos($file,"..") !== FALSE OR strpos($file,":") !== FALSE OR !preg_match("/^-sy\.[A-Za-z0-9_-]+$/",$filename) OR !is_file($bp_application_path.$file)) die("File not found");
$url_this_page = "synth.php?file=".urlencode($file);
$this_file = $bp_application_path.$file;
synthub_convert_old($this_file);
$message = '';
$parts = synthub_read_setup($this_file);
$comments = synthub_setup_comments($this_file);
$instruments = synthub_instruments();
$saved = FALSE;

if(isset($_POST['save_setup'])) {
	$new = array();
	foreach((array)($_POST['instrument'] ?? array()) as $i => $instrument) {
		if(!is_string($instrument) OR $instrument == '' OR !preg_match("/^[A-Za-z0-9_-]+$/",$instrument)) continue;
		$part = intval($_POST['part'][$i] ?? 0);
		$channel = intval($_POST['channel'][$i] ?? 1);
		if($part < 1 OR $part > MAXPARTS OR $channel < 1 OR $channel > 16) continue;
		if(isset($new[$part])) $message = "Part ".$part." has two instruments: choose another part for one of them. The setup was not saved.";
		$new[$part.($message == '' ? '' : "_".$i)] = array('part' => $part,'instrument' => $instrument,'channel' => $channel);
		}
	usort($new,function($a,$b) {return $a['part'] - $b['part'];});
	$parts = $new;
	$comments = preg_split("/\r\n|\r|\n/",trim((string)($_POST['comments'] ?? '')));
	if($comments === array('')) $comments = array();
	if($message == '') {
		if(synthub_write_setup($this_file,$parts,$comments)) $saved = TRUE;
		else $message = "The setup could not be saved.";
		}
	}

$this_title = $filename;
require_once("_header.php");
display_darklight();
$sounds_button = "<button type=\"button\" class=\"edit\" onclick=\"window.open('synthub.php','synthub','width=900,height=800,left=100'); return false;\">Sounds from SyntHub</button>";
echo "<h2>Synthesizer setup “".htmlspecialchars($filename)."”</h2>";
echo "<p>This setup gives an instrument to each part of a project in real-time MIDI. The instruments are loaded in the synthesizers before the music starts.</p>";
if($saved) echo saved_file_alert($this_file);
if($message <> '') echo "<p><big><span class=\"red-text\">➡ ".htmlspecialchars($message)."</span></big></p>";
if(count($instruments) == 0) echo "<p>👉 You have no instrument yet. Click ".$sounds_button." to download some.</p>";

function synth_row($i,$p,$instruments) {
	$escape = function($text) {return htmlspecialchars((string)$text,ENT_QUOTES);};
	echo "<tr><td style=\"padding:4px;\">_part(<select name=\"part[".$i."]\" onchange=\"tellsave()\">";
	for($part = 1; $part <= MAXPARTS; $part++) echo "<option".($part == $p['part'] ? " selected" : '').">".$part."</option>";
	echo "</select>)</td><td style=\"padding:4px;\"><select class=\"synth_instrument\" name=\"instrument[".$i."]\" onchange=\"tellsave()\"><option value=\"\">no instrument</option>";
	if($p['instrument'] <> '' AND !in_array($p['instrument'],$instruments,TRUE)) echo "<option value=\"".$escape($p['instrument'])."\" selected>⚠️ ".$escape($p['instrument'])." (missing)</option>";
	foreach($instruments as $instrument) echo "<option value=\"".$escape($instrument)."\"".($instrument == $p['instrument'] ? " selected" : '').">".$escape(synthub_describe($instrument)['Sound'] ?? $instrument)." — ".$escape($instrument)."</option>";
	echo "</select></td><td style=\"padding:4px;\"><select name=\"channel[".$i."]\" onchange=\"tellsave()\">";
	for($channel = 1; $channel <= 16; $channel++) echo "<option".($channel == $p['channel'] ? " selected" : '').">".$channel."</option>";
	echo "</select></td></tr>";
	}

echo "<form method=\"post\" action=\"".$url_this_page."\">";
echo "<table class=\"thinborder\"><tr><th style=\"padding:4px;\">Part</th><th style=\"padding:4px;\">Instrument</th><th style=\"padding:4px;\">MIDI channel</th></tr>";
$rows = $parts;
$numbers = array_column($parts,'part');
// Two empty lines are proposed below the instruments of the setup
for($part = 1, $empty = 0; $part <= MAXPARTS AND $empty < 2; $part++) {
	if(in_array($part,$numbers)) continue;
	$rows[] = array('part' => $part,'instrument' => '','channel' => 1);
	$empty++;
	}
foreach($rows as $i => $p) synth_row($i,$p,$instruments);
echo "</table>";
echo "<p><small>Two more lines appear after saving. To remove a part, choose “no instrument”.</small></p>";
echo "<p>Comments:<br /><textarea name=\"comments\" rows=\"3\" style=\"width:500px;\" oninput=\"tellsave()\">".htmlspecialchars(implode("\n",$comments))."</textarea></p>";
echo "<p><input type=\"submit\" class=\"save\" name=\"save_setup\" onclick=\"clearsave();\" value=\"SAVE ‘".htmlspecialchars($filename)."’\"> ".$sounds_button."</p>";
echo "</form>";

echo "<h3>In the project</h3>";
echo "<p>Write <span class=\"green-text\">_part()</span> before the notes of each instrument, for example:<br /><span class=\"green-text\">{_part(1) C4 D4 E4 F4, _part(2) C3 - G3 -}</span></p>";
echo "<p>Each part needs its own MIDI output. When the setup has several parts, the page of the project shows a button doing this, below its MIDI ports. Notes without _part() are played by all outputs.</p>";
echo "<p><b>Dexed</b> plays a single instrument and ignores MIDI channels: keep channel 1, and use a virtual MIDI port for each instrument. PLAY and PRODUCE start one copy of Dexed for each.</p>";
echo "<p>With real synthesizers connected to the same MIDI output, give each one its own channel, and write <span class=\"green-text\">_chan()</span> in the score as well.</p>";
echo "<p>➡ <a class=\"linkdotted\" target=\"_blank\" href=\"https://bolprocessor.org/synthub/\">Sounds from SyntHub</a></p>";
echo "<script>
function synthAddInstrument(name,sound,chosen) {
	// Called by synthub.php when an instrument has been downloaded: added to all menus, and chosen in the first line without instrument
	document.querySelectorAll('select.synth_instrument').forEach(function(menu) {
		for(var i = 0; i < menu.options.length; i++) if(menu.options[i].value == name) return;
		menu.add(new Option(sound + ' — ' + name,name));
		});
	if(!chosen) return;
	var menus = document.querySelectorAll('select.synth_instrument');
	for(var i = 0; i < menus.length; i++) if(menus[i].value == '') { menus[i].value = name; tellsave(); return; }
	}
</script>";
?>
