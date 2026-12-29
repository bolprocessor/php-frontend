<?php
// TouchOSC layouts (2026-12-20), sending the OSC messages of the OSC input of the Bol Processor (see source/BP3/OSCInput.c)
// with the faders and pads of the AKAI APC mini mk2:
//   faders  /bp/cc CONTROLLER VALUE CHANNEL      (VALUE 0..127)
//   pads    /bp/note KEY VELOCITY CHANNEL        (127 when pressed, 0 when released)
//   SPACE   /bp/space                            (ends _script(Wait for Space))
//   STOP    /bp/quit                             (same as the STOP button)
// and lighting its pads with the messages "/bp/light KEY STATE COLOUR" of the console (2026-12-20, see tosc_lights_script()).
// The layout of a project is made from its interaction file ('-in'), whose names of numbers (Fader1, Green...) are those of its glossary ('-gl'):
// its faders and pads get the names written in the comments of the interaction file, e.g. "// gait: stand, walk, trot..." after a group of pads.
// Without an interaction file, the layout has 9 faders (#48 to #56) and 24 pads (keys 0 to 23), named by their numbers only:
// this is osc_resources/BP_TouchOSC_controller.tosc, written by "php touchosc_layout.php --generic FILE".
// A .tosc file is a UTF-8 XML document <lexml version="3"> compressed with zlib, without XML declaration. Its structure follows the open-source
// library tosclib (github.com/AlbertoV5/tosclib), which writes nodes with only some of their properties (the others take their default values).
// The first layout (2026-12-19, made by a Python script) was checked in TouchOSC by the project owner: this code writes the same XML.

define("TOSC_FADER", array(0.55, 0.55, 0.60));
define("TOSC_GREY", array(0.35, 0.35, 0.35));
define("TOSC_RED", array(0.80, 0.20, 0.20));

function tosc_apc_colour($velocity) {
	// Approximate colour of the palette of the APC mini mk2 for the velocity lighting a pad (names of -gl.AKAI_APCmini)
	$palette = array(0 => TOSC_GREY, 3 => array(0.90, 0.90, 0.90), 5 => array(0.85, 0.15, 0.15), 9 => array(0.95, 0.55, 0.10), 13 => array(0.95, 0.85, 0.15),
		21 => array(0.20, 0.70, 0.30), 45 => array(0.20, 0.45, 0.90), 53 => array(0.80, 0.25, 0.75));
	if(isset($palette[$velocity])) return $palette[$velocity];
	// Other velocities: the colour of the closest one of the list
	$best = 21; $distance = 1000;
	foreach($palette as $v => $c) if($v > 0 AND abs($v - $velocity) < $distance) {$distance = abs($v - $velocity); $best = $v;}
	return $palette[$best];
	}

function tosc_text_colour($colour) {
	// Black text on light pads (white, yellow)
	return (($colour[0] + $colour[1] + $colour[2]) > 2.0) ? array(0, 0, 0) : array(1, 1, 1);
	}

function tosc_glossary_numbers($glossary_path) {
	// Names defined as a single integer by a glossary: "Name --> 21" or "Define Name 21" (as GlossaryNumber() of the console)
	$numbers = array();
	if($glossary_path == '' OR !is_file($glossary_path)) return $numbers;
	foreach(file($glossary_path,FILE_IGNORE_NEW_LINES) as $line) {
		$line = trim(preg_replace("~//.*$~","",$line));
		if(preg_match("~^(?:\[[^\]]*\]\s*)?([A-Z|][A-Za-z0-9_|]*)\s*-->\s*(-?[0-9]+)$~",$line,$m)) $numbers[$m[1]] = intval($m[2]);
		else if(preg_match("~^Define\s+([A-Z|][A-Za-z0-9_|]*)\s+(-?[0-9]+)$~",$line,$m)) $numbers[$m[1]] = intval($m[2]);
		}
	return $numbers;
	}

function tosc_comment_names($comment,$count) {
	// "gait: stand, walk, trot" gives (stand, walk, trot) if there are $count names, otherwise an empty list
	if(($i = strpos($comment,":")) !== FALSE) $comment = substr($comment,$i + 1);
	$names = array_map('trim',explode(",",$comment));
	if(count($names) <> $count) return array();
	return $names;
	}

function tosc_comment_group($comment) {
	// "hoofbeats: foreleftknee" gives "hoofbeats"
	if(($i = strpos($comment,":")) !== FALSE) $comment = substr($comment,0,$i);
	return trim($comment);
	}

function tosc_read_interaction($interaction_path,$glossary_path) {
	// Faders (controller => channel, labels) and pads (key => channel, colour, name) of an interaction file
	$layout = array('faders' => array(), 'pads' => array());
	if($interaction_path == '' OR !is_file($interaction_path)) return $layout;
	$numbers = tosc_glossary_numbers($glossary_path);
	foreach(file($interaction_path,FILE_IGNORE_NEW_LINES) as $line) {
		$comment = '';
		if(($i = strpos($line,"//")) !== FALSE) {
			$comment = trim(substr($line,$i + 2));
			$line = substr($line,0,$i);
			}
		$line = trim($line);
		if($line == '') continue;
		// Names of numbers, as GlossaryNumbersInLine() of the console: words starting with an uppercase letter or '|', also after '#'
		$line = preg_replace_callback("~(?<![A-Za-z0-9_|])([A-Z|][A-Za-z0-9_|]*)~",function($m) use ($numbers) {
			return isset($numbers[$m[1]]) ? strval($numbers[$m[1]]) : $m[1];
			},$line);
		if(preg_match("~^(?:IN\s+)?Choose\s+(.+?)=\s*pads?\s+(.+?)\s+channel\s+([0-9]+)(?:\s+colou?r\s+([0-9]+))?\s*$~i",$line,$m)) {
			// Group of pads: keys listed or as ranges ("0 to 7", "8 9 10", "0,1")
			$keys = array();
			$list = preg_replace("~\s*(to|-)\s*~i"," to ",trim(str_replace(","," ",$m[2])));
			$words = preg_split("~\s+~",$list);
			for($j = 0; $j < count($words); $j++) {
				if(!ctype_digit($words[$j])) continue;
				if(isset($words[$j + 2]) AND strtolower($words[$j + 1]) == "to" AND ctype_digit($words[$j + 2])) {
					for($k = intval($words[$j]); $k <= intval($words[$j + 2]); $k++) $keys[] = $k;
					$j += 2;
					}
				else $keys[] = intval($words[$j]);
				}
			$names = tosc_comment_names($comment,count($keys));
			$group = (count($names) > 0) ? tosc_comment_group($comment) : '';
			$colour = isset($m[4]) && $m[4] <> '' ? intval($m[4]) : 21;
			foreach($keys as $j => $key) {
				if($key < 0 OR $key > 127) continue;
				$layout['pads'][$key] = array('channel' => intval($m[3]), 'colour' => $colour, 'name' => isset($names[$j]) ? $names[$j] : '', 'group' => $group);
				}
			continue;
			}
		// 2026-12-29 Pads acting on the lights of the stage (source/BP3/DMX.c): "IN Blackout = pad 7 channel 1 colour 5", "IN Cue flash = pad 0 channel 1 colour 3 duration 250 ms"
		if(preg_match("~^(?:IN\s+)?(Blackout|Cue)\b(.*?)\b(?:pad|key)\s+([0-9]+)\s+channel\s+([0-9]+)(.*)$~i",$line,$m)) {
			$blackout = (strtolower($m[1]) == "blackout");
			$name = trim($m[2]," \t=");
			if($blackout) $name = trim("blackout ".$name);
			$colour = preg_match("~\bcolou?r\s+([0-9]+)~i",$m[5],$c) ? intval($c[1]) : ($blackout ? 5 : 3);
			if(intval($m[3]) <= 127) $layout['pads'][intval($m[3])] = array('channel' => intval($m[4]), 'colour' => $colour, 'name' => $name, 'group' => 'light');
			continue;
			}
		$controller = $channel = -1; $label = '';
		if(preg_match("~^(?:IN\s+)?(Volume|Pan|Reverb)\s+instrument\s+[0-9]+\s*=\s*controller\s*#\s*([0-9]+)\s+channel\s+([0-9]+)~i",$line,$m)) {
			$controller = intval($m[2]); $channel = intval($m[3]);
			$label = strtolower($m[1]);
			if(($group = tosc_comment_group($comment)) <> '') $label .= "\n".$group;
			}
		else if(preg_match("~^(?:IN\s+)?Lights?\b(.*?)\bcontroller\s*#?\s*([0-9]+)\s+channel\s+([0-9]+)~i",$line,$m)) {
			// 2026-12-29 Level of lamps: "IN Light sides = controller #49 channel 1"
			$controller = intval($m[2]); $channel = intval($m[3]);
			$name = trim($m[1]," \t=");
			$label = "light\n".($name == '' ? "all" : $name);
			}
		else if(preg_match("~(K[0-9]+)\s*=\s*controller\s*#\s*([0-9]+)\s+channel\s+([0-9]+)~i",$line,$m)) {
			$controller = intval($m[2]); $channel = intval($m[3]);
			$label = strtoupper($m[1]);
			if(($group = tosc_comment_group($comment)) <> '') $label .= "\n".$group;
			}
		else if(preg_match("~tempo.*controller\s*#\s*([0-9]+)\s+channel\s+([0-9]+)~i",$line,$m)) {
			$controller = intval($m[1]); $channel = intval($m[2]);
			$label = "tempo";
			}
		if($controller < 0 OR $controller > 127) continue;
		if(!isset($layout['faders'][$controller])) $layout['faders'][$controller] = array('channel' => $channel, 'labels' => array());
		if($label <> '' AND !in_array($label,$layout['faders'][$controller]['labels'])) $layout['faders'][$controller]['labels'][] = $label;
		}
	// A name used in several groups ("still" for the head and the tail) gets the name of its group: "head still"
	$count = array();
	foreach($layout['pads'] as $pad) if($pad['name'] <> '') $count[$pad['name']] = ($count[$pad['name']] ?? 0) + 1;
	foreach($layout['pads'] as $key => $pad)
		if($pad['name'] <> '' AND $count[$pad['name']] > 1 AND $pad['group'] <> '') $layout['pads'][$key]['name'] = $pad['group']." ".$pad['name'];
	return $layout;
	}

function tosc_generic_layout() {
	// 9 faders #48 to #56 and 24 pads (keys 0 to 23), channel 1, named by their numbers
	$layout = array('faders' => array(), 'pads' => array());
	for($c = 48; $c <= 56; $c++) $layout['faders'][$c] = array('channel' => 1, 'labels' => array());
	for($k = 0; $k <= 23; $k++) $layout['pads'][$k] = array('channel' => 1, 'colour' => 0, 'name' => '');
	return $layout;
	}

function tosc_uuid() {
	$b = random_bytes(16);
	$b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
	$b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
	return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($b),4));
	}

function tosc_float($x) {
	// As Python's repr(): 1.0, 0.35
	$s = rtrim(rtrim(sprintf("%.6F",$x),"0"),".");
	return (strpos($s,".") === FALSE) ? $s.".0" : $s;
	}

function tosc_x($text) {
	return htmlspecialchars($text,ENT_XML1 | ENT_QUOTES,'UTF-8');
	}

function tosc_property($type,$key,$value) {
	if($type == "r") $v = "<x>".intval($value[0])."</x><y>".intval($value[1])."</y><w>".intval($value[2])."</w><h>".intval($value[3])."</h>";
	else if($type == "c") $v = "<r>".tosc_float($value[0])."</r><g>".tosc_float($value[1])."</g><b>".tosc_float($value[2])."</b><a>1.0</a>";
	else if($type == "b") $v = $value ? "1" : "0";
	else $v = tosc_x(strval($value));
	return "<property type=\"".$type."\"><key>".$key."</key><value>".$v."</value></property>";
	}

function tosc_partial($type,$conversion,$value,$min = 0,$max = 1) {
	return "<partial><type>".$type."</type><conversion>".$conversion."</conversion><value>".tosc_x(strval($value))."</value><scaleMin>".$min."</scaleMin><scaleMax>".$max."</scaleMax></partial>";
	}

function tosc_osc($path,$arguments,$condition = "ANY") {
	$x = "<osc><enabled>1</enabled><send>1</send><receive>0</receive><feedback>0</feedback><connections>1111111111</connections>";
	$x .= "<triggers><trigger><var>x</var><condition>".$condition."</condition></trigger></triggers>";
	$x .= "<path>".tosc_partial("CONSTANT","STRING",$path)."</path>";
	$x .= ($arguments == '') ? "<arguments />" : "<arguments>".$arguments."</arguments>";
	return $x."</osc>";
	}

function tosc_node($type,$name,$frame,$colour,$more_properties,$values,$messages,$children = NULL) {
	$x = "<node ID=\"".tosc_uuid()."\" type=\"".$type."\"><properties>".tosc_property("s","name",$name).tosc_property("r","frame",$frame);
	if($colour !== NULL) $x .= tosc_property("c","color",$colour);
	$x .= $more_properties."</properties>";
	$x .= ($values == '') ? "<values />" : "<values>".$values."</values>";
	$x .= ($messages == '') ? "<messages />" : "<messages>".$messages."</messages>";
	if($children !== NULL) $x .= "<children>".$children."</children>";
	return $x."</node>";
	}

function tosc_label($name,$text,$frame,$size = 14,$colour = array(1,1,1)) {
	$properties = tosc_property("b","background",FALSE).tosc_property("b","outline",FALSE);
	$properties .= tosc_property("b","interactive",FALSE); // Touches go to the control below
	$properties .= tosc_property("i","textSize",$size).tosc_property("c","textColor",$colour);
	$values = "<value><key>text</key><locked>0</locked><lockedDefaultCurrent>0</lockedDefaultCurrent><default>".tosc_x($text)."</default><defaultPull>0</defaultPull></value>";
	return tosc_node("LABEL",$name,$frame,NULL,$properties,$values,'');
	}

function tosc_lights_script($positions,$pads) {
	// 2026-12-20 Lua script of the root of the layout: lights of the pads sent by the console (PadLightToOSC(), source/BP3/PadGroups.c)
	// as "/bp/light KEY STATE COLOUR": STATE 0 off (the pad gets its colour of the layout back), 1 dim, 2 lit, 3 blinking;
	// COLOUR is the velocity lighting a pad of the APC mini mk2, shown with the colours of tosc_apc_colour().
	// The console sends them to the programs that sent OSC input, at the port of the OSC input + 1 (Receive Port of the connection),
	// so the script sends /bp/ping every 2 seconds: the console then knows where to send them, even if TouchOSC started after it.
	$base = array();
	foreach($positions as $key => $p) {
		$c = tosc_apc_colour(isset($pads[$key]) ? $pads[$key]['colour'] : 0);
		$base[] = "[".$key."]={".tosc_float($c[0]).",".tosc_float($c[1]).",".tosc_float($c[2])."}";
		}
	$palette = array();
	for($v = 1; $v < 128; $v++) {
		$c = tosc_apc_colour($v);
		$palette[] = "{".tosc_float($c[0]).",".tosc_float($c[1]).",".tosc_float($c[2])."}";
		}
	return "-- Lights of the pads sent by the Bol Processor: /bp/light KEY STATE COLOUR
-- STATE 0 off, 1 dim, 2 lit, 3 blinking. /bp/ping tells the Bol Processor where to send them.
local BASE = {".implode(",",$base)."}
local PALETTE = {".implode(",",$palette)."}
local ALPHA = {[1] = 0.3, [2] = 1.0}
local DARK = 0.12
local state, colour = {}, {}
local lastPing, blinkOn = -10000, true

local function paint(key, alpha)
  local pad = self.children['pad' .. key]
  if pad == nil or BASE[key] == nil then return end
  local c = BASE[key]
  if state[key] ~= 0 then
    if colour[key] ~= nil and PALETTE[colour[key]] ~= nil then c = PALETTE[colour[key]] end
  end
  pad.color = Color(c[1], c[2], c[3], alpha)
end

local function show(key)
  local st = state[key]
  if st == 3 then paint(key, blinkOn and 1.0 or DARK)
  elseif st == 0 then paint(key, 1.0)
  else paint(key, ALPHA[st] or 1.0) end
end

function onReceiveOSC(message, connections)
  if message[1] ~= '/bp/light' then return end
  local args = message[2]
  if args == nil or #args < 3 then return end
  local key = math.floor(args[1].value)
  state[key] = math.floor(args[2].value)
  colour[key] = math.floor(args[3].value)
  show(key)
end

function update()
  local now = getMillis()
  if now - lastPing >= 2000 then
    lastPing = now
    sendOSC('/bp/ping')
  end
  local on = (math.floor(now / 250) % 2) == 0
  if on ~= blinkOn then
    blinkOn = on
    for key, st in pairs(state) do
      if st == 3 then show(key) end
    end
  end
end
";
	}

function tosc_layout_xml($layout,$title) {
	// Faders on top, pads below as on the APC mini mk2 (keys 0 to 7 on the bottom row), SPACE and STOP on the right
	$faders = $layout['faders'];
	ksort($faders);
	$controllers = array_keys($faders);
	// The 9 faders of the APC mini mk2 (#48 to #56) in their places, then the other controllers
	$apc = array_filter($controllers,function($c) {return $c >= 48 AND $c <= 56;});
	if(count($apc) > 0) $controllers = array_merge(range(48,56),array_values(array_diff($controllers,range(48,56))));
	if(count($controllers) > 16) $controllers = array_slice($controllers,0,16);
	$pads = $layout['pads'];
	ksort($pads);
	$keys = array_keys($pads);
	if(count($keys) == 0) $positions = array();
	else if(max($keys) <= 63) { // Grid of the APC mini mk2: 8 pads per row
		$rows = max(1,intdiv(max($keys),8) + 1);
		$positions = array();
		for($k = 0; $k < 8 * $rows; $k++) $positions[$k] = array(intdiv($k,8),$k % 8);
		}
	else { // Other keys: in their order, 8 per row
		$rows = intdiv(count($keys) - 1,8) + 1;
		$positions = array();
		foreach($keys as $j => $k) $positions[$k] = array($rows - 1 - intdiv($j,8),$j % 8);
		}
	if(count($positions) == 0) $rows = 0;
	$pads_top = 525;
	$height = ($rows > 0) ? $pads_top + ($rows - 1) * 95 + 85 : $pads_top + 85;
	$children = tosc_label("title",$title,array(20,5,1080,40),18);
	$n = count($controllers);
	$step = ($n > 9) ? intdiv(1080,$n) : 120;
	foreach($controllers as $i => $c) {
		$x = 20 + $i * $step;
		$channel = isset($faders[$c]) ? $faders[$c]['channel'] : 1;
		$properties = tosc_property("i","orientation",0); // North: the value increases upwards
		$messages = tosc_osc("/bp/cc",tosc_partial("CONSTANT","INTEGER",$c).tosc_partial("VALUE","INTEGER","x",0,127).tosc_partial("CONSTANT","INTEGER",$channel));
		$children .= tosc_node("FADER","fader".($i + 1),array($x,55,$step - 20,380),TOSC_FADER,$properties,'',$messages);
		$text = "#".$c.($channel <> 1 ? " ch".$channel : "");
		if(isset($faders[$c]) AND count($faders[$c]['labels']) > 0) $text .= "\n".implode("\n",$faders[$c]['labels']);
		$children .= tosc_label("fader".($i + 1)."_label",$text,array($x - 5,440,$step - 10,70),($step < 120) ? 11 : 13);
		}
	foreach($positions as $key => $p) {
		$x = 20 + $p[1] * 135;
		$y = $pads_top + ($rows - 1 - $p[0]) * 95;
		$pad = isset($pads[$key]) ? $pads[$key] : array('channel' => 1, 'colour' => 0, 'name' => '');
		$colour = tosc_apc_colour($pad['colour']);
		$properties = tosc_property("i","buttonType",0); // Momentary: 1 when pressed, 0 when released
		$messages = tosc_osc("/bp/note",tosc_partial("CONSTANT","INTEGER",$key).tosc_partial("VALUE","INTEGER","x",0,127).tosc_partial("CONSTANT","INTEGER",$pad['channel']));
		$children .= tosc_node("BUTTON","pad".$key,array($x,$y,120,80),$colour,$properties,'',$messages);
		$text = $key.($pad['channel'] <> 1 ? " ch".$pad['channel'] : "").($pad['name'] <> '' ? "\n".$pad['name'] : "");
		$children .= tosc_label("pad".$key."_label",$text,array($x,$y,120,80),(mb_strlen($pad['name']) > 12) ? 12 : 14,tosc_text_colour($colour));
		}
	// SPACE and STOP, sent when pressed
	$stop_y = $height - 85;
	$space_y = ($rows >= 3) ? $pads_top : 345;
	foreach(array(array("space","/bp/space",$space_y,TOSC_GREY),array("stop","/bp/quit",$stop_y,TOSC_RED)) as $b) {
		$children .= tosc_node("BUTTON",$b[0],array(1110,$b[2],150,80),$b[3],tosc_property("i","buttonType",0),'',tosc_osc($b[1],'',"RISE"));
		$children .= tosc_label($b[0]."_label",strtoupper($b[0]),array(1110,$b[2],150,80),18);
		}
	$script = (count($positions) > 0) ? tosc_property("s","script",tosc_lights_script($positions,$pads)) : '';
	$top = tosc_node("GROUP","BolProcessor",array(0,0,1280,$height),array(0.08,0.08,0.10),$script,'','',$children);
	return "<lexml version=\"3\">".$top."</lexml>";
	}

function tosc_layout_file($layout,$title) {
	return zlib_encode(tosc_layout_xml($layout,$title),ZLIB_ENCODING_DEFLATE);
	}

function tosc_project_name($project) {
	// "-gr.robot_horse_pads" or "robot_horse_pads.bpgr" gives "robot_horse_pads"
	$name = basename($project);
	$name = preg_replace("~^-(gr|da)\.~","",$name);
	$name = preg_replace("~\.(bpgr|bpda|txt)$~","",$name);
	return $name;
	}

function tosc_uses_apc_glossary($glossary_file) {
	// A project whose glossary names the numbers of the AKAI APC mini mk2
	return ($glossary_file <> '' AND preg_match("~AKAI_APCmini~i",$glossary_file));
	}
?>
