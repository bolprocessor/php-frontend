<?php
header("Content-type: image/png");
ini_set('serialize_precision','-1'); ini_set('precision','14'); // 2026-11-19 Numbers in their shortest form, see _basic_tasks.php
$save_codes_dir = urldecode($_GET['save_codes_dir']);
$image_file = $save_codes_dir."/image.php";
require_once($image_file);
error_reporting(0);

if($pivbeg == 1) $pivot_pos = 0;
if(isset($first_note_on) AND $pivbegon == 1) $pivot_pos = $first_note_on;
if(isset($last_note_off) AND $pivendoff == 1) $pivot_pos = $last_note_off;
if(isset($last_note_off) AND isset($last_note_off) AND $pivmiddleonoff == 1) $pivot_pos = ($first_note_on + $last_note_off) / 2;

$margin_left = 50;
$width = 600;
$height = 20;
$alpha = 0;
$max_duration = 0;
if($time_max_midi > 0) {
	$alpha = $width/$time_max_midi;
	$max_duration = $time_max_midi;
	$image_range = "midi";
	}
if(isset($time_max_csound) AND $time_max_csound > $time_max_midi) {
	$alpha = $width/$time_max_csound;
	$max_duration = $time_max_csound;
	$image_range = "csound";
	}
$more = 0;

if($pivmiddle == 1) $pivot_pos = $max_duration / 2;
if($pivend == 1) $pivot_pos = $max_duration;

// Revise left and right margins to display gaps correctly if any
if($ContBeg) $beg_mssg = "ContBeg";
else $beg_mssg = "#ContBeg";
if($ContEnd) $end_mssg = "ContEnd";
else $end_mssg = "#ContEnd";

$gapbeg = 0;
if($ContBeg AND $ContBegMode == -1) {
	$gapbeg = $MaxBegGap;
	if($gapbeg > 0) $beg_mssg .= " with gap ".$MaxBegGap." ms";
	}
if($ContBeg AND $ContBegMode == 0) {
	$gapbeg = $MaxBegGap * $max_duration / 100;
	if($gapbeg > 0) $beg_mssg .= " with gap ".$MaxBegGap." %";
	}

if(($alpha * $gapbeg) > ($margin_left - 50))
	$more += ($alpha * $gapbeg);

$margin_left += $more;

$gapend = 0;
if($ContEnd AND $ContEndMode == -1) {
	$gapend = $MaxEndGap;
	if($gapend > 0) $end_mssg .= " with gap ".$MaxEndGap." ms";
	}
if($ContEnd AND $ContEndMode == 0) {
	$gapend = $MaxEndGap * $max_duration / 100;
	if($gapend > 0) $end_mssg .= " with gap ".$MaxEndGap." %";
	}
	
if(($alpha * $gapend) > 50) $more += ($alpha * $gapend);

$preroll = $PreRoll;
$postroll = $PostRoll;
$preroll_mssg = $postroll_mssg = '';

if($PreRollMode == 0) {
	$preroll = $PreRoll * $max_duration / 100;
	if($preroll > 0) $preroll_mssg = "Preroll ".$PreRoll." %";
	}
if($PreRollMode == -1) {
	if($preroll > 0) $preroll_mssg = "Preroll ".$PreRoll." ms";
	}

if($PostRollMode == 0) {
	$postroll = $PostRoll * $max_duration / 100;
	if($postroll > 0) $postroll_mssg = "Postroll ".$PostRoll." %";
	}
if($PostRollMode == -1) {
	if($postroll > 0) $postroll_mssg = "Postroll ".$PostRoll." ms";
	}
if($postroll > 0) $more += 200;

// Revise left and right margins to display pivot if position is outside object
if($pivspec == 1) {
	if($PivMode == -1) $pivot_pos = $PivPos;
	else if($PivMode == 0) {
		if($max_duration > 0)
			$pivot_pos = $PivPos * $max_duration / 100;
		else {
			if(isset($time_max_csound)) $pivot_pos = $PivPos * $time_max_csound / 100;
			else $pivot_pos = 0;
			}
		}
	if($pivot_pos < 0) {
		$more = -($alpha * $pivot_pos);
		$margin_left += $more;
		}
	if(($alpha * $pivot_pos) > $width) {
		$more += (($alpha * $pivot_pos) - $width);
		}
	}
if($preroll < 0) $more -= $alpha * $preroll;

$image_width = $width + 100 + $more;
if($image_width < 800) $image_width = 800;
$im = @imagecreatetruecolor($image_width,625)
      or die('Cannot Initialize new GD image stream');
$white = imagecolorallocate($im,255,255,255);
$black = imagecolorallocate($im,0,0,0);
$grey = imagecolorallocate($im, 128, 128, 128);
$red = imagecolorallocate($im,233,14,91);
$orange = imagecolorallocate($im,220,210,60);
$yellow = imagecolorallocate($im,255,255,5);
$blue = imagecolorallocate($im,0,255,255);
$green = imagecolorallocate($im,174,240,217);

imagefilledrectangle($im,0,0,$image_width,625,$white);

// Write title
$text = "Sound-object prototype \"".$object_name."\"";
imagestring($im,10,$margin_left,30,$text,$black);
$text = "Duration (MIDI) ".$time_max_midi." ms";
if($Tref > 0) $text .= " = ".round(($time_max_midi / $Tref),2)." beat(s)";
imagestring($im,10,$margin_left,50,$text,$black);
if(isset($time_max_csound) AND $time_max_csound > 0) {
	$text = "Duration (Csound) ".$time_max_csound." ms";
	if($Tref > 0) $text .= " = ".round(($time_max_csound / $Tref),2)." beat(s)";
	imagestring($im,10,$margin_left,70,$text,$black);
	}

if($preroll < 0) $margin_left -= $alpha * $preroll;
$x1 = $margin_left;

// Draw Csound rectangle and events
if(isset($event_csound[0])) {
	$y1 = 190;
	$y2 = $y1 + $height;
	$x2 = $x1 + ($alpha * $time_max_csound);
	$x2max = $x2;
	imagefilledrectangle($im,$x1+($alpha*$preroll),$y1,$x2+($alpha*$postroll),$y2,$yellow);
	for($i = 0; $i < count($event_csound); $i++) {
		$time = $event_csound[$i];
		$x = $margin_left + ($alpha * $time);
		imageline($im,$x,$y1,$x,$y2+5,$blue);
		}
	imagerectangle($im,$x1+($alpha*$preroll),$y1,$x2+($alpha*$postroll),$y2,$black);
	$text = "Csound";
	$center = ($x1+($alpha*$preroll) + $x2+($alpha*$postroll)) / 2;
	$length = imagefontwidth(10) * strlen($text);
	$text_start = $center - ($length / 2);
	imagestring($im,10,$text_start,$y1 + 3,$text,$black);
	if($Tref > 0 AND isset($pivot_pos))
		arrow($im,$margin_left+($alpha*$pivot_pos),$y1 - 30,$margin_left+($alpha*$pivot_pos),$y1,17,5,$OkRelocate,$red);
	}
	
// MIDI rectangle
// 2026-11-23 Its position is the reference of the drawings below (cyclic part, gaps, truncation, cover) only if the object contains MIDI codes.
// Otherwise the rectangle of the Csound score is the reference: the arrow of a cyclic Csound object was drawn below its rectangle - fixed by Claude
if($time_max_midi > 0 OR !isset($event_csound[0])) {
	$x2 = $x1 + ($alpha * $time_max_midi);
	$y1 = 270;
	$y2 = $y1 + $height;
	}
if($time_max_midi > 0) {
	imagefilledrectangle($im,$x1+($alpha*$preroll),$y1,$x2+($alpha*$postroll),$y2,$yellow);
	imagerectangle($im,$x1+($alpha*$preroll),$y1,$x2+($alpha*$postroll),$y2,$black);
	// Draw pivot if object is striated
	if($Tref > 0 AND isset($pivot_pos)) {
		arrow($im,$margin_left+($alpha*$pivot_pos),$y1 - 30,$margin_left+($alpha*$pivot_pos),$y1,17,5,$OkRelocate,$red);
		}
	}

// Draw MIDI events
if($time_max_midi > 0) {
	if(isset($event_midi[0])) {
		for($i = 0; $i < count($event_midi); $i++) {
			$time = $event_midi[$i];
			$x = $margin_left + ($alpha * $time);
			imageline($im,$x,$y1,$x,$y2+5,$red);
			}
		}
	$text = "MIDI";
	$center = ($x1+($alpha*$preroll) + $x2+($alpha*$postroll)) / 2;
	$length = imagefontwidth(10) * strlen($text);
	$text_start = $center - ($length / 2);
	imagestring($im,10,$text_start,$y1 + 3,$text,$black);
	
	if($image_range == "midi") $x2max = $x2;
	}

// Draw time line and time units
imageline($im,$x1,110,$x2max+($alpha*$postroll),110,$black);
$t = $n = 0;
$i = 10;
while(TRUE) {
	if($i > 9) {
		$y = 5;
		$i = 0;
		}
	else $y = 0;
	imagefilledrectangle($im,$margin_left+($alpha*$t),110,$margin_left+($alpha*$t)+1,120+$y,$black);
	$t += 1000;
	$i++; $n++;
	if($t > $max_duration) break;
	}
$t = 0;
if($n < 10) {
	while(TRUE) {
		imageline($im,$margin_left+intval($alpha*$t),110,$margin_left+intval($alpha*$t),115,$black);
		$t += 100;
		if($t > $max_duration) break;
		}
	}
imagestring($im,10,$margin_left-2,92,"0",$black);

// Write time unit
if($max_duration > 100000)
	imagestring($im,10,$margin_left-2+intval($alpha*10000),92,"100 s",$black);
if($max_duration > 10000)
	imagestring($im,10,$margin_left-2+intval($alpha*10000),92,"10 s",$black);
else if($max_duration > 1000)
	imagestring($im,10,$margin_left-2+intval($alpha*1000),92,"1.00 s",$black);
else if($max_duration > 100)
	imagestring($im,10,$margin_left-2+intval($alpha*100),92,"100 ms",$black);

// Display beats
if($Tref > 0 AND $Tref <= $max_duration) {
	$mssg = "(beats) ";
	$length_mssg = imagefontwidth(10) * strlen($mssg);
	$t = 0;
	$i = 10;
	while(TRUE) {
		$x = $x1 + ($alpha * $t);
		if($i > 9) {
			$y = 5;
			$i = 0;
			}
		else $y = 0;
		imagefilledrectangle($im,$x-1,125,$x+1,140+$y,$green);
		$t += $Tref;
		$i++;
		if($t > ($max_duration + $postroll)) break;
		}
	imagestring($im,10,$x - $length_mssg,125,$mssg,$green);
	}

// Draw period if object is cyclic
if(isset($CyclicMode) AND $max_duration > 0) {
	$cyclic_after = -1;
	if($CyclicMode == -1) $cyclic_after = $CyclicAfter;
	if($CyclicMode == 0) $cyclic_after = $CyclicAfter * $max_duration / 100;
	if($cyclic_after >= 0) {
		imageline($im,$margin_left + ($alpha * $max_duration),$y2-58,$margin_left + ($alpha * $max_duration),$y2-20,$blue);
		imageline($im,$margin_left + ($alpha * $cyclic_after),$y2-58,$margin_left + ($alpha * $max_duration),$y2-58,$blue);
		imageline($im,$margin_left + ($alpha * $cyclic_after),$y2-58,$margin_left + ($alpha * $cyclic_after),$y2-20,$blue);
		arrow($im,$margin_left + ($alpha * $cyclic_after),$y1 - 38,$margin_left + ($alpha * $cyclic_after),$y1,17,5,0,$blue);
		$mssg = "(cyclic)";
		$length_mssg = imagefontwidth(10) * strlen($mssg);
		imagestring($im,10,$x2 - $length_mssg,$y2-50,$mssg,$blue);
		}
	}

$vshift = 30;

// Draw trailing rectangle if continuous beginning
if(isset($ContBeg) AND $ContBeg)
	imagefilledrectangle($im,0,$y1,$x1+($alpha*$preroll)-($alpha*$gapbeg)-1,$y2,$yellow);

// Indicate measure of gap at beginning if any
if($gapbeg > 0) {
	imagefilledrectangle($im,$x1+($alpha*$preroll)-($alpha*$gapbeg)-1,$y2 + $vshift,$x1,$y2 + $vshift + 1,$blue);
	imageline($im,$x1,$y2 + $vshift,$x1,$y2 + $vshift - 20,$blue);
	imageline($im,$x1+($alpha*$preroll)-($alpha*$gapbeg)-1,$y2 + $vshift,$x1+($alpha*$preroll)-($alpha*$gapbeg)-1,$y2 + $vshift - 20,$blue);
	}

// Draw trailing rectangle if continuous end
if(isset($ContEnd) AND $ContEnd)
	imagefilledrectangle($im,$x2+($alpha*$gapend)+1,$y1,$width+100+$more,$y2,$yellow);

// Indicate measure of gap at beginning if any
if($gapend > 0) {
	imagefilledrectangle($im,$x2,$y2 + $vshift,$x2+($alpha*$gapend)+1,$y2 + $vshift + 1,$blue);
	imageline($im,$x2,$y2 + $vshift,$x2,$y2 + $vshift - 20,$blue);
	imageline($im,$x2+($alpha*$gapend)+1,$y2 + $vshift,$x2+($alpha*$gapend)+1,$y2 + $vshift - 20,$blue);
	$vshift += 10;
	}

// Write continuity settings and values of gaps if any
imagestring($im,10,$margin_left-($alpha*$gapbeg),$y2 + $vshift,$beg_mssg,$black);
imagestring($im,10,$x2max - (imagefontwidth(10) * strlen($end_mssg))+($alpha*$gapend),$y2 + $vshift,$end_mssg,$black);

$vshift += 30;

// Truncate beginning, truncate end
if($TruncBeg) $beg_mssg = "TruncBeg at will";
else $beg_mssg = "#TruncBeg";
if($TruncEnd) $end_mssg = "TruncEnd at will";
else $end_mssg = "#TruncEnd";

$max_truncbeg = -1;
if(!$TruncBeg AND $TruncBegMode == 0) {
	$max_truncbeg = $MaxTruncBeg * $max_duration / 100;
	if($max_truncbeg > 0) $beg_mssg = "TruncBeg ".$MaxTruncBeg." %";
	}
if(!$TruncBeg AND $TruncBegMode == -1) {
	$max_truncbeg = $MaxTruncBeg;
	if($max_truncbeg > 0) $beg_mssg = "TruncBeg ".$MaxTruncBeg." ms";
	}

if($max_truncbeg > 0) {
	$vshift += 30;
	imagefilledrectangle($im,$x1,$y2 + $vshift,$x1 + ($alpha * $max_truncbeg),$y2 + $vshift + 1,$blue);
	imageline($im,$x1,$y2 + $vshift,$x1,$y2 + $vshift - 20,$blue);
	imageline($im,$x1 + ($alpha * $max_truncbeg),$y2 + $vshift,$x1 + ($alpha * $max_truncbeg),$y2 + $vshift - 20,$blue);
	$vshift += 10;
	}
imagestring($im,10,$margin_left,$y2 + $vshift,$beg_mssg,$black);

$max_truncend = -1;
if(!$TruncEnd AND $TruncEndMode == 0) {
	$max_truncend = $MaxTruncEnd * $max_duration / 100;
	if($max_truncend > 0) $end_mssg = "TruncEnd ".$MaxTruncEnd." %";
	}
if(!$TruncEnd AND $TruncEndMode == -1) {
	$max_truncend = $MaxTruncEnd;
	if($max_truncend > 0) $end_mssg = "TruncEnd ".$MaxTruncEnd." ms";
	}

if($max_truncend > 0) {
	$vshift += 40;
	imagefilledrectangle($im,$x2max - ($alpha * $max_truncend),$y2 + $vshift,$x2max,$y2 + $vshift + 1,$blue);
	imageline($im,$x2max - ($alpha * $max_truncend),$y2 + $vshift,$x2max - ($alpha * $max_truncend),$y2 + $vshift - 20,$blue);
	imageline($im,$x2max,$y2 + $vshift,$x2max,$y2 + $vshift - 20,$blue);
	$vshift += 10;
	}
imagestring($im,10,$x2max - (imagefontwidth(10) * strlen($end_mssg)),$y2 + $vshift,$end_mssg,$black);

$vshift += 20;

// Cover beginning, cover end
if($CoverBeg) $beg_mssg = "CoverBeg at will";
else $beg_mssg = "#CoverBeg";
if($CoverEnd) $end_mssg = "CoverEnd at will";
else $end_mssg = "#CoverEnd";

$max_coverbeg = -1;
 if(!$CoverBeg AND $CoverBegMode == 0) {
	$max_coverbeg = $MaxCoverBeg * $max_duration / 100;
	if($max_coverbeg > 0) $beg_mssg = "CoverBeg ".$MaxCoverBeg." %";
	}
 if(!$CoverBeg AND $CoverBegMode == -1) {
	$max_coverbeg = $MaxCoverBeg;
	if($max_coverbeg > 0) $beg_mssg = "CoverBeg ".$MaxCoverBeg." ms";
	}

if($max_coverbeg > 0) {
	$vshift += 30;
	imagefilledrectangle($im,$x1,$y2 + $vshift,$x1 + ($alpha * $max_coverbeg),$y2 + $vshift + 1,$blue);
	imageline($im,$x1,$y2 + $vshift,$x1,$y2 + $vshift - 20,$blue);
	imageline($im,$x1 + ($alpha * $max_coverbeg),$y2 + $vshift,$x1 + ($alpha * $max_coverbeg),$y2 + $vshift - 20,$blue);
	$vshift += 10;
	}
imagestring($im,10,$margin_left,$y2 + $vshift,$beg_mssg,$black);

// $vshift += 30;

$max_coverend = -1;
if(!$CoverEnd AND $CoverEndMode == 0) {
	$max_coverend = $MaxCoverEnd * $max_duration / 100;
	if($max_coverend > 0) $end_mssg = "CoverEnd ".$MaxCoverEnd." %";
	}
if(!$CoverEnd AND $CoverEndMode == -1) {
	$max_coverend = $MaxCoverEnd;
	if($max_coverend > 0) $end_mssg = "CoverEnd ".$MaxCoverEnd." ms";
	}

if($max_coverend > 0) {
	$vshift += 30;
	imagefilledrectangle($im,$x2max - ($alpha * $max_coverend),$y2 + $vshift,$x2max,$y2 + $vshift + 1,$blue);
	imageline($im,$x2max,$y2 + $vshift,$x2max,$y2 + $vshift - 20,$blue);
	imageline($im,$x2max - ($alpha * $max_coverend),$y2 + $vshift,$x2max - ($alpha * $max_coverend),$y2 + $vshift - 20,$blue);
	$vshift += 10;
	}
imagestring($im,10,$x2max - (imagefontwidth(10) * strlen($end_mssg)),$y2 + $vshift,$end_mssg,$black);

$vshift += 30;

// Write Break tempo (organum)
if($BreakTempo) $mssg = "BreakTempo (organum)";
else $mssg = "#BreakTempo";
imagestring($im,10,$x2max - (imagefontwidth(10) * strlen($mssg)),$y2 + $vshift,$mssg,$black);

if($preroll <> 0) {
	$mssg = "Pre-roll = ".$preroll." ms";
	$vshift += 30;
	imagestring($im,10,$margin_left,$y2 + $vshift,$mssg,$black);
	}
if($postroll <> 0) {
	$mssg = "Post-roll = ".$postroll." ms";
	imagestring($im,10,$x2max - (imagefontwidth(10) * strlen($mssg)),$y2 + $vshift,$mssg,$black);
	}

$vshift += 40;

// Write dilation status
if(isset($dilation_mssg))
	imagestring($im,10,$margin_left,$y2 + $vshift,$dilation_mssg,$black);
else {
	if($FixScale)
		imagestring($im,10,$margin_left,$y2 + $vshift,"Fixed scale",$black);
	else {
		if($OkCompress) {
			imagestring($im,10,$margin_left,$y2 + $vshift,"Compress at will",$black);
			$vshift += 20;
			}
		if($OkExpand)
			imagestring($im,10,$margin_left,$y2 + $vshift,"Expand at will",$black);
		}
	}
if($preroll_mssg <> '') {
	imagestring($im,10,$x2max - (imagefontwidth(10) * strlen($preroll_mssg)),$y2 + $vshift - 20,$preroll_mssg,$black);
	}
if($postroll_mssg <> '') {
	imagestring($im,10,$x2max - (imagefontwidth(10) * strlen($postroll_mssg)),$y2 + $vshift,$postroll_mssg,$black);
	}

$vshift += 20;

// Write MIDI channel status
if(isset($event_midi[0])) {
	if($MIDIchannel > 0) $mssg = "Force to MIDI channel #".$MIDIchannel;
	else if($MIDIchannel < 0) $mssg = "Do not change MIDI channels";
	else if($MIDIchannel == 0) $mssg = "Force to current MIDI channel";
	imagestring($im,10,$margin_left,$y2 + $vshift,$mssg,$black);
	}

imagepng($im);
unset($im); // 2026-12-15 imagedestroy() is deprecated in PHP 8.5 (no effect since PHP 8.0)

// ------- functions ---------

function arrow($im,$x1,$y1,$x2,$y2,$alength,$awidth,$relocate,$color) {
    $distance = sqrt(pow($x1 - $x2, 2) + pow($y1 - $y2, 2));
    $dx = $x2 + ($x1 - $x2) * $alength / $distance;
    $dy = $y2 + ($y1 - $y2) * $alength / $distance;
    $k = $awidth / $alength;
    $x2o = $x2 - $dx;
    $y2o = $dy - $y2;
    $x3 = $y2o * $k + $dx;
    $y3 = $x2o * $k + $dy;
    $x4 = $dx - $y2o * $k;
    $y4 = $dy - $x2o * $k;
    if(!$relocate) imagefilledrectangle($im,$x1-1,$y1,$x1+1,$y2-2,$color);

	if (version_compare(PHP_VERSION, '8.1.0', '>='))
		// For PHP 8.1 and newer
		imagefilledpolygon($im, array($x2, $y2, $x3, $y3, $x4, $y4),$color);
	else
    	imagefilledpolygon($im, array($x2, $y2, $x3, $y3, $x4, $y4),3,$color);
	}
?>