<?php
// 2026-12-20 Open Stage Control sessions (https://openstagecontrol.ammd.net/, free and open source): the same faders and pads as the
// TouchOSC layouts (_touchosc.php), made from the same data (tosc_read_interaction(), tosc_generic_layout()), sending the OSC messages
// of the OSC input of the Bol Processor (source/BP3/OSCInput.c) and lighting the pads with "/bp/light KEY STATE COLOUR".
// Open Stage Control is a server running on the computer, whose controls are shown in any browser (computer, phone, tablet):
// its option "send" must be 127.0.0.1:7401 (the OSC input), and it sends and receives on a single UDP port ("osc-port", by default
// its HTTP port 8080), so the lights, sent by the console to the port each message came from, reach it without further setting.
// Session format of Open Stage Control 1.31.2, checked in its client code (client/index.js of the application):
//   {"createdWith":"Open Stage Control","version":"1.31.2","type":"session","content":{"type":"root","widgets":[...]}}
//   - a property left out takes its default value when the session is loaded (unknown properties are removed);
//   - a widget's message is its "address", its "preArgs" then its value, typed by "typeTags" (numbers are otherwise floats);
//   - a message whose arguments are more than the "preArgs" of a widget gives it the rest, as an array if there are several:
//     the variable "light_in" (address /bp/light, no preArgs) gets [KEY, STATE, COLOUR];
//   - "colorFill" and "alphaFillOff" are dynamic properties: their JS{} code, reading the variables "lights" and "blink" with @{},
//     is evaluated again when these variables change, without re-creating the pad;
//   - scripts: get(), set(), send(address, ...) to the default targets of the server, setInterval() (allowed in onCreate).
// Not run here: the application can't be started in this environment (to be checked in Open Stage Control).

require_once("_touchosc.php");

define("OSTC_VERSION","1.31.2");

function ostc_rgb($colour,$alpha = NULL) {
	$r = intval(round(255 * $colour[0])); $g = intval(round(255 * $colour[1])); $b = intval(round(255 * $colour[2]));
	if($alpha === NULL) return "rgb(".$r.",".$g.",".$b.")";
	return "rgba(".$r.",".$g.",".$b.",".$alpha.")";
	}

function ostc_percent($value,$total) {
	return rtrim(rtrim(sprintf("%.3F",100 * $value / $total),"0"),".")."%";
	}

function ostc_geometry($frame,$width,$height) {
	// Positions of the TouchOSC layout (pixels of a 1280-wide frame) as percentages of the window
	return array('left' => ostc_percent($frame[0],$width), 'top' => ostc_percent($frame[1],$height),
		'width' => ostc_percent($frame[2],$width), 'height' => ostc_percent($frame[3],$height));
	}

function ostc_lights_script() {
	// onValue of "light_in": /bp/light KEY STATE COLOUR stored in the variable "lights" as {KEY: [STATE, "rgb(...)"]}
	$palette = array();
	for($v = 0; $v < 128; $v++) $palette[] = "\"".ostc_rgb(tosc_apc_colour($v))."\"";
	return "// Lights of the pads sent by the Bol Processor: /bp/light KEY STATE COLOUR (STATE 0 off, 1 dim, 2 lit, 3 blinking)
var PALETTE = [".implode(",",$palette)."];
if(!Array.isArray(value) || value.length < 3) return;
var key = Math.round(value[0]), state = Math.round(value[1]), colour = Math.round(value[2]);
var lights = Object.assign({}, get('lights') || {});
lights[key] = [state, PALETTE[colour] || PALETTE[21]];
set('lights', lights, {send: false});";
	}

function ostc_timer_script() {
	// onCreate of "timer": /bp/ping every 2 seconds, so that the Bol Processor knows where to send the lights,
	// and the phase of blinking pads every 250 ms
	return "// /bp/ping every 2 seconds tells the Bol Processor where to send the lights; blinking pads change every 250 ms
var ticks = 0;
setInterval(function() {
  if(ticks % 8 == 0) send('/bp/ping');
  ticks++;
  var lights = get('lights') || {}, blinking = false;
  for(var key in lights) if(lights[key][0] == 3) blinking = true;
  set('blink', blinking ? (ticks % 2) : 1, {send: false});
}, 250);";
	}

function ostc_send_script($address,$first,$channel) {
	// Channel other than 1: the channel comes after the value, so the message is sent by the script (the widget is bypassed)
	return "send('".$address."', ".$first.", value, ".$channel.");";
	}

function ostc_session($layout,$title) {
	// Same places as tosc_layout_xml(): faders on top, pads below (keys 0 to 7 on the bottom row), SPACE and STOP on the right
	$faders = $layout['faders'];
	ksort($faders);
	$controllers = array_keys($faders);
	$apc = array_filter($controllers,function($c) {return $c >= 48 AND $c <= 56;});
	if(count($apc) > 0) $controllers = array_merge(range(48,56),array_values(array_diff($controllers,range(48,56))));
	if(count($controllers) > 16) $controllers = array_slice($controllers,0,16);
	$pads = $layout['pads'];
	ksort($pads);
	$keys = array_keys($pads);
	$positions = array();
	if(count($keys) == 0) $rows = 0;
	else if(max($keys) <= 63) {
		$rows = max(1,intdiv(max($keys),8) + 1);
		for($k = 0; $k < 8 * $rows; $k++) $positions[$k] = array(intdiv($k,8),$k % 8);
		}
	else {
		$rows = intdiv(count($keys) - 1,8) + 1;
		foreach($keys as $j => $k) $positions[$k] = array($rows - 1 - intdiv($j,8),$j % 8);
		}
	$W = 1280;
	$pads_top = 525;
	$H = ($rows > 0) ? $pads_top + ($rows - 1) * 95 + 85 : $pads_top + 85;
	$widgets = array();
	$widgets[] = array('type' => "text", 'id' => "title") + ostc_geometry(array(20,5,1080,40),$W,$H)
		+ array('default' => $title, 'colorText' => "rgb(255,255,255)", 'align' => "left");
	$n = count($controllers);
	$step = ($n > 9) ? intdiv(1080,$n) : 120;
	foreach($controllers as $i => $c) {
		$x = 20 + $i * $step;
		$channel = isset($faders[$c]) ? $faders[$c]['channel'] : 1;
		$fader = array('type' => "fader", 'id' => "fader".($i + 1)) + ostc_geometry(array($x,55,$step - 20,380),$W,$H)
			+ array('colorWidget' => ostc_rgb(TOSC_FADER), 'range' => array('min' => 0, 'max' => 127), 'decimals' => 0,
			'address' => "/bp/cc", 'preArgs' => array($c), 'typeTags' => "ii");
		if($channel <> 1) $fader = array_merge($fader,array('typeTags' => "iii", 'bypass' => TRUE, 'onValue' => ostc_send_script("/bp/cc",$c,$channel)));
		$widgets[] = $fader;
		$text = "#".$c.($channel <> 1 ? " ch".$channel : "");
		if(isset($faders[$c]) AND count($faders[$c]['labels']) > 0) $text .= "\n".implode("\n",$faders[$c]['labels']);
		$widgets[] = array('type' => "text", 'id' => "fader".($i + 1)."_label") + ostc_geometry(array($x - 5,440,$step - 10,70),$W,$H)
			+ array('default' => $text, 'colorText' => "rgb(255,255,255)");
		}
	foreach($positions as $key => $p) {
		$x = 20 + $p[1] * 135;
		$y = $pads_top + ($rows - 1 - $p[0]) * 95;
		$pad = isset($pads[$key]) ? $pads[$key] : array('channel' => 1, 'colour' => 0, 'name' => '');
		$colour = tosc_apc_colour($pad['colour']);
		$text = $key.($pad['channel'] <> 1 ? " ch".$pad['channel'] : "").($pad['name'] <> '' ? "\n".$pad['name'] : "");
		$text = str_replace(array("&","<"),array("&amp;","&lt;"),$text); // The label is HTML; a leading '^' would be an icon
		if(substr($text,0,1) == "^") $text = " ".$text;
		$base = ostc_rgb($colour);
		$light = "var lights = @{lights}; var light = lights ? lights[".$key."] : null; ";
		$button = array('type' => "button", 'id' => "pad".$key) + ostc_geometry(array($x,$y,120,80),$W,$H)
			+ array('label' => $text, 'wrap' => "soft", 'colorWidget' => $base, 'colorText' => ostc_rgb(tosc_text_colour($colour)),
			'colorTextOn' => ostc_rgb(tosc_text_colour($colour)),
			// Colour of the light, or of the layout when the pad is off
			'colorFill' => "JS{ ".$light."return (light && light[0] > 0) ? light[1] : '".$base."'; }",
			// Off 0.6, dim 0.25, lit 1, blinking 1 or 0.1
			'alphaFillOff' => "JS{ ".$light."if(!light || light[0] == 0) return 0.6; if(light[0] == 1) return 0.25; if(light[0] == 2) return 1; return @{blink} ? 1 : 0.1; }",
			'alphaFillOn' => 1,
			'mode' => "push", 'on' => 127, 'off' => 0,
			'address' => "/bp/note", 'preArgs' => array($key), 'typeTags' => "ii");
		if($pad['channel'] <> 1) $button = array_merge($button,array('typeTags' => "iii", 'bypass' => TRUE, 'onValue' => ostc_send_script("/bp/note",$key,$pad['channel'])));
		$widgets[] = $button;
		}
	$stop_y = $H - 85;
	$space_y = ($rows >= 3) ? $pads_top : 345;
	foreach(array(array("space","/bp/space",$space_y,TOSC_GREY),array("stop","/bp/quit",$stop_y,TOSC_RED)) as $b) {
		$widgets[] = array('type' => "button", 'id' => $b[0]) + ostc_geometry(array(1110,$b[2],150,80),$W,$H)
			+ array('label' => strtoupper($b[0]), 'colorWidget' => ostc_rgb($b[3]), 'colorText' => "rgb(255,255,255)",
			'alphaFillOff' => 0.6, 'alphaFillOn' => 1, 'mode' => "tap", 'on' => 1, 'address' => $b[1], 'typeTags' => "i");
		}
	if(count($positions) > 0) {
		$widgets[] = array('type' => "variable", 'id' => "lights", 'comments' => "Lights of the pads: {KEY: [STATE, colour]}");
		$widgets[] = array('type' => "variable", 'id' => "blink", 'comments' => "Phase of the blinking pads");
		$widgets[] = array('type' => "variable", 'id' => "light_in", 'address' => "/bp/light", 'onValue' => ostc_lights_script(),
			'comments' => "Receives /bp/light KEY STATE COLOUR from the Bol Processor");
		$widgets[] = array('type' => "script", 'id' => "timer", 'onCreate' => ostc_timer_script());
		}
	$root = array('type' => "root", 'colorBg' => ostc_rgb(array(0.08,0.08,0.10)), 'widgets' => $widgets);
	return array('createdWith' => "Open Stage Control", 'version' => OSTC_VERSION, 'type' => "session", 'content' => $root);
	}

function ostc_session_file($layout,$title) {
	return json_encode(ostc_session($layout,$title),JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
	}

function ostc_file_name($name) {
	// "robot_horse_pads" gives "robot_horse_pads_OpenStageControl.json": type_of_file() recognises sessions by "OpenStageControl"
	return $name."_OpenStageControl.json";
	}
?>
