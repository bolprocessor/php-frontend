<?php
// MusicXML to Bol Processor converter, called by data.php
// Comments "// note N" (in this file, data.php and _basic_tasks.php) refer to the numbered notes of the technical description of this algorithm: https://bolprocessor.org/tech-analysis-of-musicxml-php
// Search for "// note N" to find the code that a note describes.

$notes_diesis = array("C","C#","D","D#","E","F","F#","G","G#","A","A#","B");
$notes_bemol = array("C","Db","D","Eb","E","F","Gb","G","Ab","A","Bb","B");
$standard_diatonic_scale = array(0,2,4,5,7,9,11); // These are pitch classes
$super_trace = TRUE;
$super_trace = FALSE;
$trace_breath = TRUE;
$trace_breath = FALSE;

function convert_musicxml($the_score,$repeat_section,$divisions,$fifths,$mode,$midi_channel,$dynamic_control,$select_part,$ignore_dynamics,$tempo_option,$create_channels,$include_breaths,$include_slurs,$include_measures,$ignore_fermata,$ignore_mordents,$chromatic_mordents,$ignore_turns,$chromatic_turns,$ignore_trills,$chromatic_trills,$ignore_arpeggios,$reload_musicxml,$test_musicxml,$change_metronome_average,$change_metronome_min,$change_metronome_max,$current_metronome_average,$current_metronome_min,$current_metronome_max,$list_corrections,$trace_tempo,$trace_ornamentations,$breath_length,$breath_tag,$trace_measures,$measures,$accept_signs,$include_parts,$number_parts,$apply_rndtime,$rndtime,$apply_rndvel,$rndvel,$extend_last_measure,$number_measures,$accept_pedal,$compress_overfull = FALSE,$factor_controls = FALSE) {
	global $super_trace,$trace_breath;
	global $max_term_in_fraction;
	global $notes_diesis,$notes_bemol,$standard_diatonic_scale;
	set_time_limit(1000);
	$grace_ratio = 2;
	// MakeMusic Finale dynamics https://en.wikipedia.org/wiki/Dynamics_(music)
	$dynamic_sign_to_volume = array("pppp" => 10, "ppp" => 23, "pp" => 36, "p" => 49, "mp" => 62, "mf" => 75, "sfp" => 80, "f" => 88, "sf" => 90, "ff" => 101, "sff" => 110, "fff" => 114, "sfff" => 120, "ffff" => 127);
	$dynamic_sign_to_tempo = array("Largo" => 50, "Lento" => 60, "Adagio" => 70, "Andante" => 88, "Moderato" => 100, "Allegretto" => 114, "Allegro" => 136, "Vivace" => 140, "Presto" => 170, "Prestissimo" => 190);
	$data = $report = $old_measure_label = '';
	$measure_label = array();
	$sum_metronome = $number_metronome = $metronome_max = $metronome_min = $number_metronome_markers = 0;
	$said_tempo = FALSE;
	$metronome_unit = "quarter"; $metronome_dots = 0; // Beat unit of the current metronome mark
	$list_this = $list_corrections;
	if($super_trace OR $trace_breath) $list_this = TRUE;
	// note 9
	if(($current_metronome_min * $current_metronome_average * $current_metronome_max * $change_metronome_min * $change_metronome_average * $change_metronome_max) > 0) {
		$change_metronome = $quad = TRUE;
		// Quadratic mapping:
		$quad = TRUE;
		$quadratic_mapping = quadratic_mapping($current_metronome_min,$current_metronome_average,$current_metronome_max,$change_metronome_min,$change_metronome_average,$change_metronome_max);
		$a = $quadratic_mapping['a'];
		$b = $quadratic_mapping['b'];
		$c = $quadratic_mapping['c'];
		$y_prime1 = $quadratic_mapping['y_prime1'];
		$y_prime3 = $quadratic_mapping['y_prime3'];
		if($y_prime1 < 0 OR $y_prime3 < 0) { // Quadratic regression is not monotonous
			$quad = FALSE;
			$a1 = ($change_metronome_average - $change_metronome_min) / ($current_metronome_average - $current_metronome_min);
			$b1 = $change_metronome_min;
			$a2 = ($change_metronome_max - $change_metronome_average) / ($current_metronome_max - $current_metronome_average);
			$b2 = $change_metronome_average;
			}
		}
	else $change_metronome = FALSE;
	$sum_tempo_measure = $number_tempo_measure = $sum_volume_part = $number_volume_part = $default_tempo = $default_volume = $old_volume = $implicit = array();
	$old_tempo = ''; $current_tempo = 1;
	$found_mordent = $found_turn = $found_trill = $found_turn = $chromatic = FALSE;
	$fermata_show = FALSE; // Only for test
	if($trace_breath AND $include_breaths AND $reload_musicxml)
		echo "Breath length = ".$breath_length['p']."/".$breath_length['q']."<br />";
	$breath_rest = $breath_trace_tag = '';
	if($trace_measures AND $reload_musicxml) echo "Tracing measures #".$measures['min']." to #".$measures['max']."<br />";
	if($include_breaths) {
		if($breath_tag <> '') $breath_trace_tag = "[".$breath_tag."] ";
		$breath_trace_tag .= "_breath "; // 2026-11-26 The console delays the beats and ticks of the time base by the duration of the breath
		$fraction = $breath_length['p']."/".$breath_length['q'];
		$simplify = simplify($fraction,$max_term_in_fraction);
		$p = $breath_length['p'] = $simplify['p'];
		$q = $breath_length['q'] = $simplify['q'];
		if($q == 1) $breath_rest = $p;
	//	if($breath_rest == 1) $breath_rest = "- ";
		else $breath_rest = $simplify['fraction']." ";
		if($trace_breath) echo "Breath rest = ".$breath_rest."<br />";
		}
	ksort($the_score);
	if($reload_musicxml AND $number_parts == 1 AND $apply_rndtime[0]) $data .= "_rndtime(".$rndtime[0].") ";
	if($reload_musicxml AND $number_parts == 1 AND $apply_rndvel[0]) $data .= "_rndvel(".$rndvel[0].") ";
	foreach($the_score as $section => $the_section) {
		if($list_this OR $trace_tempo) $report .= "<br /><b>== Section ".$section." ==</b><br />";
		$sum_tempo_measure[$section] = $number_tempo_measure[$section] = array();
		$sum_volume_part[$section] = $number_volume_part[$section] = array();
		$default_volume[$section] = array();
		$implicit[$section] = array();
	/*	if(!isset($default_tempo[$section - 1])) $default_tempo[$section] = $current_tempo;
		else {
			$default_tempo[$section] = $default_tempo[$section - 1];
			$report .= "Default tempo carried on from preceding section<br />";
			} */
		$default_tempo[$section] = $current_tempo; // Fixed by BB 2022-03-13
		if($list_this OR $trace_tempo) $report .= "Default tempo set to ".$default_tempo[$section]." in section #".$section."<br />";
		$beat_type = $beat_unit = $last_notes = array();
		if(!isset($time_beats)) $time_beats = $time_beat_type = array(); // Time signature of each part, kept across sections
		// note 10
		$old_volume_section = $old_volume; // Volume of each part at the start of the section, restored on each repetition
		for($i_repeat = 1; $i_repeat <= $repeat_section[$section]; $i_repeat++) {
			if($i_repeat > 1) $old_volume = $old_volume_section;
			$tie_type_start = $tie_type_stop = FALSE;
			if($test_musicxml) echo "• Repetition ".$i_repeat."/".$repeat_section[$section]." section ".$section."<br />";
			$p_fermata_date = $q_fermata_date = $p_fermata_duration = $q_fermata_duration = $p_fermata_total_duration = $q_fermata_total_duration = $p_date = $q_date = array();
			$first_measure = TRUE;
			$final_metronome = 0;
			$score_metronome = 0;
		//	ksort($the_section); Never do this because $i_measure may not be an integer
		//  Beware that there are empty sessions
			// note 11
			foreach($the_section as $i_measure => $the_measure) {
				if($i_measure < 0) continue;
				if($list_this) $report .= "<br />";
				$physical_time = $max_physical_time = 0.;
				$sum_durations = 0;
				$sum_tempo_measure[$section][$i_measure] = 0;
				$number_tempo_measure[$section][$i_measure] = 0;
				$measure_label[$i_measure] = $i_measure;
				$implicit[$section][$i_measure] = FALSE;
				if(!is_integer($i_measure)) {
					$implicit[$section][$i_measure] = TRUE;
					$measure_label[$i_measure] = $old_measure_label."-".$measure_label[$i_measure];
					if($list_this) $report .= "• Implicit measure #".$i_measure." is labelled <span class=\"turquoise-text\">“".$measure_label[$i_measure]."”</span><br />";
					}
				else $old_measure_label = $measure_label[$i_measure];
				if($test_musicxml)
					echo "<font color = red>• Measure ".$measure_label[$i_measure]."</font><br />";
				$curr_event = $convert_measure = $p_fermata_total_duration[$i_measure] = $q_fermata_total_duration[$i_measure] = $p_fermata_date[$i_measure] = $q_fermata_date[$i_measure] = $p_fermata_duration[$i_measure] = $q_fermata_duration[$i_measure] = array();
				if($include_measures /* AND !$first_measure */ AND $reload_musicxml) {
					$data .= " [—".$i_measure."—] ";
	//				echo "@@@<br />";
					}
				if(($i_measure == $number_measures) AND ($extend_last_measure > 0)) $data .= " _legato(".$extend_last_measure.") ";
				$first_measure = FALSE;
				$data .= "{";
				$i_part = 0;
				$i_field_of_measure = 0; // Index of field irrespective of parts
				$i_new_tempo = -1;
				$p_next_date_new_tempo = $q_next_date_new_tempo = -1;
				$value_new_tempo = $p_date_new_tempo = $q_date_new_tempo = $p_field_duration = $q_field_duration = $empty_field = array(); // Check location of these on multipart scores BB 2022-02-12
				$p_date[$i_measure] = $q_date[$i_measure] = array();
				ksort($the_measure);
				// note 12
				foreach($the_measure as $score_part => $the_part) {
					if(!$reload_musicxml OR !$select_part[$score_part]) {
						if($test_musicxml AND $reload_musicxml) echo "Score part ".$score_part." not selected in section ".$section."<br />";
						continue;
						}
					$i_part++;
					// 2026-11-13: position of this part in the part list, which data.php uses to choose the controller and channel
					// of pedal commands. Pedal commands of all parts were assigned to the last part ($i_part) - fixed by Claude
					$part_index = array_search($score_part,array_keys($select_part));
					$breath_location = array();
					$i_breath = $n_breath = 0;
					if(isset($fifths[$score_part])) $current_fifths = $fifths[$score_part];
					else $current_fifths = 0;
					$diatonic_scale = diatonic_scale($current_fifths);
					$altered_diatonic_scale = $diatonic_scale; // We'll store alterations in this measure
					$i_field_of_part = $i_field_of_part2 = 0;
					$i_fermata = 0;
					$p_date[$i_measure][$score_part] = 0; $q_date[$i_measure][$score_part] = 1;
					$p_fermata_total_duration[$i_measure][$score_part] = 0;
					$q_fermata_total_duration[$i_measure][$score_part] = 1;
					
					if($trace_measures AND is_numeric($i_measure)) {
						if($measures['min'] <= $i_measure AND $measures['max'] >= $i_measure) {
							$list_this = TRUE;
							}
						else $list_this = FALSE;
						}
					if($final_metronome > 0) $simplify = simplify($final_metronome."/60",$max_term_in_fraction);
					else $simplify = simplify($default_tempo[$section],$max_term_in_fraction);
					$n = $simplify['p'] / $simplify['q'];
					$current_period = 1 / $n;
					if($list_this OR $trace_tempo) $report .= "• Measure #".$i_measure." part [".$score_part."] starts with mm = <span class=\"green-text\">".($simplify['p'] * 60 / $simplify['q'])."</span>, current period = ".round($current_period,2)."s, current tempo = ".$current_tempo.", default tempo[".$section."] = ".$default_tempo[$section]." (metronome = ".(60 * $n).")<br />";
					$p_fermata_date[$i_measure][$score_part] = $q_fermata_date[$i_measure][$score_part] = $p_fermata_duration[$i_measure][$score_part] = $q_fermata_duration[$i_measure][$score_part] = array();
					$sum_volume_part[$section][$score_part] = $number_volume_part[$section][$score_part] = 0;
					if(!isset($old_volume[$score_part])) $old_volume[$score_part] = 64;
					if($test_musicxml) echo "• Measure ".$i_measure." part ".$score_part."<br />";
					ksort($the_part);
					$this_note = $some_words = '';
					$note_on = $is_chord = $rest = $pitch = $unpitched = $time_modification = $forward = $backup = $chord_in_process = $dynamics = $upper_mordent = $lower_mordent = $trill = $turn = $sustainstart = $sustainstop = $sostenutostart = $sostenutostop = $softstart = $softstop = FALSE;
					$long_ornamentation = $slur_type = '';
					$alter = $level = 0;
					$more_duration = 0;
					$this_octave = -1;
					$curr_event[$score_part] = $convert_measure = array();
					$j = 0;
					$curr_event[$score_part][$j]['type'] = "seq";
					$curr_event[$score_part][$j]['fermata'] = FALSE;
					$breath_in_stream = FALSE;
					
					// note 13
					foreach($the_part as $i_line => $line) {
						if($test_musicxml)
							echo "<small>".$j." ".recode_tags($line)."</small><br />";
						if(is_integer($pos=strpos($line,"<note ")) OR is_integer($pos=strpos($line,"<note>"))) {
							$note_on = TRUE;
							$rest = $fermata = FALSE;
							$is_chord = FALSE;
							$note_type = ''; $note_dots = $tuplet_actual = $tuplet_normal = 0;
							}
						if($note_on AND preg_match("/<type(\s[^>]*)?>/u",$line)) { // Also <type size="cue">
							$note_type = trim(preg_replace("/.*<type(\s[^>]*)?>([^<]+)<\/type>.*/u","$2",$line));
							}
						if($note_on AND is_integer($pos=strpos($line,"<dot/>"))) $note_dots++;
						if($note_on AND is_integer($pos=strpos($line,"</note>"))) {
							// 2026-11-12: in a tuplet, the duration is rounded to an integer number of divisions, e.g. a triplet eighth
							// with 1024 divisions per quarter note is 341 or 342 instead of 1024/3. These durations created
							// very long ratios in the polymetric structure (Beethoven's Grosse Fuge). If the exact duration
							// calculated from <type>, <dot/> and <time-modification> differs by less than one division,
							// it replaces <duration> - added by Claude
							// note 14
							if($tuplet_actual > 0 AND $tuplet_normal > 0 AND isset($divisions[$score_part]) AND $curr_event[$score_part][$j]['p_dur'] > 0 AND $curr_event[$score_part][$j]['q_dur'] == 1) {
								$exact = exact_tuplet_duration($divisions[$score_part],$note_type,$note_dots,$tuplet_actual,$tuplet_normal);
								if($exact <> NULL AND abs(($exact['p'] / $exact['q']) - $curr_event[$score_part][$j]['p_dur']) < 1) {
									$curr_event[$score_part][$j]['p_dur'] = $exact['p'];
									$curr_event[$score_part][$j]['q_dur'] = $exact['q'];
									}
								}
							// note 15
							if($is_chord) {
								// This is the first note tagged ‘chord’ which means the preceding one belongs to the same chord
								if($j > 0) $curr_event[$score_part][$j-1]['type'] = "chord";
								$chord_in_process = TRUE;
								}
							if(!$is_chord AND $chord_in_process) {
								$chord_in_process = FALSE;
								$p_this_dur = $curr_event[$score_part][$j]['p_dur'];
								$q_this_dur = $curr_event[$score_part][$j]['q_dur'];
								$sum_durations += ($p_this_dur / $q_this_dur);
						//		if($list_this) $report .= ">> chord p/q = ".($p_this_dur / $q_this_dur).", sum_durations = ".$sum_durations."<br />";
								$curr_event[$score_part][$j]['type'] = "seq"; // Create null event to mark end of chord;
								$curr_event[$score_part][$j]['note'] = '';
								$curr_event[$score_part][$j]['p_dur'] = 0;
								$curr_event[$score_part][$j]['q_dur'] = 1;
								$j++;
								$curr_event[$score_part][$j]['type'] = "seq";
								$curr_event[$score_part][$j]['note'] = $this_note;
								if($alter <> 0) {
									if($alter == 2) $curr_event[$score_part][$j]['note'] .= "##";
									if($alter == 1) $curr_event[$score_part][$j]['note'] .= "#";
									if($alter == -1) $curr_event[$score_part][$j]['note'] .= "b";
									if($alter == -2) $curr_event[$score_part][$j]['note'] .= "bb";
									}
								$curr_event[$score_part][$j]['p_dur'] = $p_this_dur;
								$curr_event[$score_part][$j]['q_dur'] = $q_this_dur;
								}
							// note 16
							if($fermata AND $i_field_of_part2 == 0 AND $curr_event[$score_part][$j]['p_dur'] > 0) {
								if($fermata_show) $this_note .= "fermata";
								$add = add($p_fermata_total_duration[$i_measure][$score_part],$q_fermata_total_duration[$i_measure][$score_part],$curr_event[$score_part][$j]['p_dur'],$curr_event[$score_part][$j]['q_dur']);
								$p_fermata_total_duration[$i_measure][$score_part] = $add['p'];
								$q_fermata_total_duration[$i_measure][$score_part] = $add['q'];
								$curr_event[$score_part][$j]['p_dur'] += $curr_event[$score_part][$j]['p_dur'];
								$curr_event[$score_part][$j]['fermata'] = TRUE;
								$sum_durations += ($curr_event[$score_part][$j]['p_dur'] / $curr_event[$score_part][$j]['q_dur']);
								$p_fermata_date[$i_measure][$score_part][$i_fermata] = $p_date[$i_measure][$score_part];
								$q_fermata_date[$i_measure][$score_part][$i_fermata] = $q_date[$i_measure][$score_part];
								$p_fermata_duration[$i_measure][$score_part][$i_fermata] = $curr_event[$score_part][$j]['p_dur'] / 2;
								$q_fermata_duration[$i_measure][$score_part][$i_fermata] = $curr_event[$score_part][$j]['q_dur'];
								//	echo "•• Measure #".$i_measure." part ".$score_part." a note is fermata #".$i_fermata." at date = ".$p_fermata_date[$i_measure][$score_part][$i_fermata]."/".$q_fermata_date[$i_measure][$score_part][$i_fermata]."<br />";
								$i_fermata++;
								}
							if($sustainstop AND $sustainstart) $curr_event[$score_part][$j]['sustain'] = "stopstart";
							else if($sustainstart) $curr_event[$score_part][$j]['sustain'] = "start";
							else if($sustainstop) $curr_event[$score_part][$j]['sustain'] = "stop";
							if($sostenutostop AND $sostenutostart) $curr_event[$score_part][$j]['sostenuto'] = "stopstart";
							else if($sostenutostart) $curr_event[$score_part][$j]['sostenuto'] = "start";
							else if($sostenutostop) $curr_event[$score_part][$j]['sostenuto'] = "stop";
							if($softstop AND $softstart) $curr_event[$score_part][$j]['soft'] = "stopstart";
							else if($softstart) $curr_event[$score_part][$j]['soft'] = "start";
							else if($softstop) $curr_event[$score_part][$j]['soft'] = "stop";

							$curr_event[$score_part][$j]['approach'] = '';
							if($rest) {
								$curr_event[$score_part][$j]['note'] = "-";
								if($fermata AND $fermata_show) $curr_event[$score_part][$j]['note'] .= "fermata";
								}
							else {
								if(!$is_chord AND !isset($curr_event[$score_part][$j]['type'])) $curr_event[$score_part][$j]['type'] = 'seq'; // Added by BB 2021-03-01
								$curr_event[$score_part][$j]['note'] = $this_note;
								if($alter <> 0) {
									if($alter == 2) $curr_event[$score_part][$j]['note'] .= "##";
									if($alter == 1) $curr_event[$score_part][$j]['note'] .= "#";
									if($alter == -1) $curr_event[$score_part][$j]['note'] .= "b";
									if($alter == -2) $curr_event[$score_part][$j]['note'] .= "bb";
									}
								if($this_octave >= 0) $curr_event[$score_part][$j]['note'] .= $this_octave;
								// note 17
								if($tie_type_start) $curr_event[$score_part][$j]['note'] .= "&";
								if($tie_type_stop) $curr_event[$score_part][$j]['note'] = "&".$curr_event[$score_part][$j]['note'];
								if($slur_type <> '') $curr_event[$score_part][$j]['slur'] = $slur_type;

								if($upper_mordent) $curr_event[$score_part][$j]['ornament'] = "upper_mordent";
								if($lower_mordent) $curr_event[$score_part][$j]['ornament'] = "lower_mordent";
								if($upper_mordent OR $lower_mordent) $curr_event[$score_part][$j]['long'] = $long_ornamentation;
								if($upper_mordent OR $lower_mordent) $curr_event[$score_part][$j]['approach'] = $approach_ornamentation;
								$curr_event[$score_part][$j]['chromatic'] = $chromatic;
								if($turn) {
									$curr_event[$score_part][$j]['turn'] = TRUE;
									$curr_event[$score_part][$j]['turn-beats'] = $turn_beats;
									$curr_event[$score_part][$j]['long'] =  "yes";
									}
								if($trill) {
									$curr_event[$score_part][$j]['ornament'] = "trill";
									$curr_event[$score_part][$j]['trill-beats'] = $trill_beats;
									}
								if($test_musicxml)
									echo $curr_event[$score_part][$j]['note']." ".$curr_event[$score_part][$j]['type']." j = ".$j."<br />";
								}
							if(!$is_chord) {
								$add = add($p_date[$i_measure][$score_part],$q_date[$i_measure][$score_part],$curr_event[$score_part][$j]['p_dur'],$curr_event[$score_part][$j]['q_dur']);
								$p_date[$i_measure][$score_part] = $add['p'];
								$q_date[$i_measure][$score_part] = $add['q'];
								$sum_durations += ($curr_event[$score_part][$j]['p_dur'] / $curr_event[$score_part][$j]['q_dur']);
						//		$time_this_field += $curr_event[$score_part][$j]['p_dur'] / $curr_event[$score_part][$j]['q_dur'];
								}
							$note_on = $rest = $fermata = $is_chord = $upper_mordent = $lower_mordent = $trill = $turn = $chromatic = $sustainstart = $sustainstop = $sostenutostart = $sostenutostop = $softstart = $softstop = FALSE;
							$long_ornamentation = $approach_ornamentation = $slur_type = '';
							$tie_type_start = $tie_type_stop = FALSE;
							$j++;
							$curr_event[$score_part][$j]['type'] = "seq";
							$curr_event[$score_part][$j]['note'] = '';
							$curr_event[$score_part][$j]['p_dur'] = 0;
							$curr_event[$score_part][$j]['q_dur'] = 1;
							$curr_event[$score_part][$j]['fermata'] = FALSE;
							}
						if($note_on AND is_integer($pos=strpos($line,"<unpitched>"))) {
							$unpitched = TRUE; // Drum stroke
							$alter = 0;
							}
						if($unpitched AND is_integer($pos=strpos($line,"<display-step>"))) {
							$this_note = trim(preg_replace("/<display-step>(.+)<\/display\-step>/u","$1",$line));
							}
						if($unpitched AND is_integer($pos=strpos($line,"<display-octave>"))) {
							$this_octave = trim(preg_replace("/<display-octave>(.+)<\/display\-octave>/u","$1",$line));
							}
						if($note_on AND is_integer($pos=strpos($line,"</unpitched>"))) {
							$unpitched = FALSE;
							$alter = 0;
							}
						// note 17
						if($note_on AND is_integer($pos=strpos($line,"<pitch>"))) {
							$pitch = TRUE;
							$alter = 0;
							}
						if($pitch AND is_integer($pos=strpos($line,"<step>"))) {
							$this_note = trim(preg_replace("/<step>(.+)<\/step>/u","$1",$line));
							}
						if($pitch AND is_integer($pos=strpos($line,"<octave>"))) {
							$this_octave = trim(preg_replace("/<octave>(.+)<\/octave>/u","$1",$line));
							}
						if($pitch AND is_integer($pos=strpos($line,"<alter>"))) {
							$alter = trim(preg_replace("/<alter>(.+)<\/alter>/u","$1",$line));
							}
						if($note_on AND is_integer($pos=strpos($line,"</pitch>"))) {
							$pitch = FALSE;
							}
						if($note_on AND (is_integer($pos=strpos($line,"<rest ")) OR is_integer($pos=strpos($line,"<rest/>")) OR is_integer($pos=strpos($line,"<rest>")))) {
							$rest = TRUE;
							$is_chord = FALSE;
							$curr_event[$score_part][$j]['type'] = "seq";
							$this_octave = -1;
							}
						if(!$ignore_fermata AND is_integer($pos=strpos($line,"<fermata"))) {
							$fermata = TRUE;
							}
						// note 18
						if($note_on AND is_integer($pos=strpos($line,"<duration>"))) {
							$duration = round(trim(preg_replace("/<duration>([^<]+)<\/duration>/u","$1",$line)));
							$curr_event[$score_part][$j]['p_dur'] = $duration;
							$curr_event[$score_part][$j]['q_dur'] = 1;
							}
						if($note_on AND (is_integer($pos=strpos($line,"grace/>")) OR is_integer($pos=strpos($line,"<grace ")))) {
							$curr_event[$score_part][$j]['p_dur'] = 0;
							$curr_event[$score_part][$j]['q_dur'] = 1;
							}
						// note 15
						if($note_on AND is_integer($pos=strpos($line,"<chord/>"))) {
							$is_chord = TRUE;
							$curr_event[$score_part][$j]['type'] = "chord";
							}
						if($note_on AND is_integer($pos=strpos($line,"<tie type"))) {
							$tie_type = trim(preg_replace("/.+type=\"([^\"]+)\"\/>/u","$1",$line));
							if($tie_type == "start") $tie_type_start = TRUE;
							if($tie_type == "stop") $tie_type_stop = TRUE;
							}
							
						// note 19
						if(($tempo_option <> "score" AND $tempo_option <> "ignore") AND is_integer($pos=strpos($line,"<sound tempo"))) {
							$tempo = $score_metronome = round(trim(preg_replace("/.+tempo=\"([^\"]+)\"\/>/u","$1",$line)));
							// This tempo is the number of quarternotes per minute
							if(!isset($beat_unit[$score_part])) $beat_unit[$score_part] = 4;
							if(!isset($beat_type[$score_part])) $beat_type[$score_part] = 4;
							$beat_divide = beat_divide($beat_type[$score_part]);
						//	$tempo = round(($tempo * $beat_divide['p']) / $beat_divide['q']); 
							if($list_this OR $trace_tempo) $report .= "••• Metronome will be set to ".$tempo." <i>descriptive</i> (".$score_metronome." in HTML score, time signature ".$beat_unit[$score_part]."/".($beat_divide['q'] * 4 / $beat_divide['p']).")<br />";
							if($change_metronome) {
								if(!$said_tempo) {
									if($quad AND $list_this) $report .= "<p><b>Tempo changed using quadratic mapping</b></p>";
									else if($list_this) $report .= "<p><b>Tempo changed using linear mapping (because quadratic is not monotonous):</b></p>";
									$said_tempo = TRUE;
									}
								if($quad) $tempo_changed = round($a * $tempo * $tempo + $b * $tempo + $c);
								else {
									if($tempo < $current_metronome_average) $tempo_changed = round(($a1 * ($tempo - $current_metronome_min)) + $b1);
									else $tempo_changed = round($a2 * ($tempo - $current_metronome_average) + $b2);
									}
								if($list_this) $report .= "Metronome changed from ".$tempo." (non-printed) to ".$tempo_changed."<br />";
								$tempo = $tempo_changed;
								}
							$sum_tempo_measure[$section][$i_measure] += $tempo;
							$number_tempo_measure[$section][$i_measure]++;
							$sum_metronome += $tempo;
							$number_metronome++;
							$number_metronome_markers++;
							if($tempo > $metronome_max) $metronome_max = $tempo;
							if($tempo < $metronome_min OR $metronome_min == 0) $metronome_min = $tempo;
							if($tempo_option <> "allbutmeasures") {
								$curr_event[$score_part][$j]['type'] = "mm";
								$curr_event[$score_part][$j]['value'] = $tempo;
								$curr_event[$score_part][$j]['p_dur'] = 0;
								$curr_event[$score_part][$j]['q_dur'] = 1;
								$is_chord = FALSE;
								$j++;
								}
							continue;
							}
						if($include_slurs AND is_integer($pos=strpos($line,"<slur"))) {
							$slur_type = trim(preg_replace("/.+type\s*=\s*\"([a-z]+)\".*/u","$1",$line));
					//		echo "slur = ".$slur_type."<br />";
							continue;
							}
						if(is_integer($pos=strpos($line,"<beat-unit>"))) {
							if(isset($beat_unit[$score_part])) $old_beat_unit = $beat_unit[$score_part];
							else $old_beat_unit = 0;
							$beat_unit[$score_part] = trim(preg_replace("/<beat-unit>(.+)<\/beat-unit>/u","$1",$line));
							if($trace_tempo OR $list_this) $report .= "••• Beat unit = ".$beat_unit[$score_part]." (tag “beat-unit”)<br />";
							$metronome_unit = $beat_unit[$score_part]; $metronome_dots = 0; // Unit of the next <per-minute>
							continue;
							}
						if(is_integer($pos=strpos($line,"<beat-unit-dot"))) {
							$metronome_dots++;
							continue;
							}
						// note 20
						if(is_integer($pos=strpos($line,"<beats>"))) {
							if(isset($beat_unit[$score_part])) $old_beat_unit = $beat_unit[$score_part];
							else $old_beat_unit = 0;
							$beat_unit[$score_part] = trim(preg_replace("/<beats>(.+)<\/beats>/u","$1",$line));
						$time_beats[$score_part] = array_sum(array_map('intval',explode('+',$beat_unit[$score_part]))); // e.g. "3+2" 
							if($trace_tempo OR $list_this) $report .= "••• Beat unit = ".$beat_unit[$score_part]." (tag “beats”)<br />";
							continue;
							}
						if(is_integer($pos=strpos($line,"<beat-type>"))) {
							if(isset($beat_type[$score_part])) $old_beat_type = $beat_type[$score_part];
							else $old_beat_type = 0;
							$new_beat_type = trim(preg_replace("/<beat-type>(.+)<\/beat-type>/u","$1",$line));
						$time_beat_type[$score_part] = intval($new_beat_type);
							if($trace_tempo OR $list_this) $report .= "••• Beat type = ".$new_beat_type." score_metronome = ".$score_metronome.", preceding time signature ".$old_beat_unit."/".$old_beat_type."<br />";
						/*	if(isset($beat_type[$score_part]) AND $new_beat_type <> $beat_type[$score_part] AND $score_metronome > 0) { 
								$beat_type[$score_part] = $new_beat_type;
								if(!isset($beat_unit[$score_part])) $beat_unit[$score_part] = 4;
								$beat_divide = beat_divide($new_beat_type);
								$tempo = round(($score_metronome * $beat_divide['p']) / $beat_divide['q']);
								$curr_event[$score_part][$j]['type'] = "mm";
								$curr_event[$score_part][$j]['value'] = $tempo;
								$curr_event[$score_part][$j]['p_dur'] = 0;
								$curr_event[$score_part][$j]['q_dur'] = 1;
								$is_chord = FALSE;
								$j++;
								if($trace_tempo OR $list_this) $report .= "••• New metronome = <span class=\"green-text\">".$tempo."</span> as beat-type changed to ".$new_beat_type." yielding time signature = ".$beat_unit[$score_part]."/".($beat_divide['q'] * 4 / $beat_divide['p'])." p/q = ".$beat_divide['p']."/".$beat_divide['q']."<br />";
								} */
							$beat_type[$score_part] = $new_beat_type;
							continue;
							}
						// note 19
						if(($tempo_option == "all" OR $tempo_option == "score" OR $tempo_option == "allbutmeasures") AND is_integer($pos=strpos($line,"<per-minute>"))) {
							$per_minute = $score_metronome = round(trim(preg_replace("/<per\-minute>([^<]+)<\/per\-minute>/u","$1",$line)));
							if(!isset($beat_unit[$score_part])) $beat_unit[$score_part] = 4;
							if(!isset($beat_type[$score_part])) $beat_type[$score_part] = 4;
							// 2026-11-13: the value is converted to quarter notes per minute using the <beat-unit> and <beat-unit-dot/>
							// of the metronome mark. The beat type of the time signature was used, which was wrong when it differed
							// from the beat unit, e.g. "dotted quarter = 60" in 6/8 gave 30 instead of 90 - fixed by Claude
							$beat_divide = beat_divide($metronome_unit);
							$dots_factor = (2 * pow(2,$metronome_dots) - 1) / pow(2,$metronome_dots);
							$tempo = round(($per_minute * $beat_divide['p'] * $dots_factor) / $beat_divide['q']);
							$metronome_unit = "quarter"; $metronome_dots = 0;
							if($list_this OR $trace_tempo) $report .= "••• Metronome will be set to ".$tempo." <i>prescriptive</i> (".$score_metronome." in printed score)<br />";
							if($change_metronome) {
								if(!$said_tempo) {
									if($quad AND $list_this) $report .= "<p><b>Tempo changed using quadratic mapping</b></p>";
									else if($list_this) $report .= "<p><b>Tempo changed using linear mapping (because quadratic is not monotonous):</b></p>";
									$said_tempo = TRUE;
									}
								if($quad) $tempo_changed = round($a * $tempo * $tempo + $b * $tempo + $c);
								else {
									if($tempo < $current_metronome_average) $tempo_changed = round(($a1 * ($tempo - $current_metronome_min)) + $b1);
									else $tempo_changed = round($a2 * ($tempo - $current_metronome_average) + $b2);
									}
								if($list_this) $report .= "Metronome changed from ".$tempo." (printed score) to ".$tempo_changed."<br />";
								$tempo = $tempo_changed;
								}
							$sum_tempo_measure[$section][$i_measure] += $tempo;
							$number_tempo_measure[$section][$i_measure]++;
							$sum_metronome += $tempo;
							$number_metronome++;
							$number_metronome_markers++; // Added by BB 2022-01-31
							if($tempo > $metronome_max) $metronome_max = $tempo;
							if($tempo < $metronome_min OR $metronome_min == 0) $metronome_min = $tempo;
							if($tempo_option <> "allbutmeasures") { // Added by BB 2022-01-31
								$curr_event[$score_part][$j]['type'] = "mm"; // Added by BB 2021-03-14
								$curr_event[$score_part][$j]['value'] = $tempo;
								$curr_event[$score_part][$j]['p_dur'] = 0;
								$curr_event[$score_part][$j]['q_dur'] = 1;
								$is_chord = FALSE;
								$j++;
								}
							continue;
							// Note that tempo values will be used in all subsequent parts
							// This may create a problem if they don't appear in the first selected part
							}
						
						// note 21
						if(!$ignore_dynamics AND is_integer($pos=strpos($line,"<sound dynamics"))) {
							$volume = trim(preg_replace("/.+dynamics=\"([^\"]+)\"\/>/u","$1",$line));
						//	echo $score_part." volume = ".$volume." at measure ".$i_measure."<br />";
							$sum_volume_part[$section][$score_part] += $volume;
							$number_volume_part[$section][$score_part]++;
							// This may cancel the value estimated from the graphic sign previously encountered
							}
						
						if(!$ignore_dynamics AND preg_match("/<dynamics[\s>]/u",$line)) { // 2026-11-13: also <dynamics> without attributes - fixed by Claude
							$dynamics = TRUE; continue;
							}
						if(is_integer($pos=strpos($line,"</dynamics>"))) $dynamics = FALSE;
						if($dynamics) {
							$sign = trim(preg_replace("/<([^\/]+)\/>/u","$1",$line));
							if(isset($dynamic_sign_to_volume[$sign])) {
								// This estimation replaces a missing value of volume
								$volume = $dynamic_sign_to_volume[$sign];
								$sum_volume_part[$section][$score_part] += $volume;
								$number_volume_part[$section][$score_part]++;
								}
							}
						
						// note 19
						if(($tempo_option == "all" OR $tempo_option == "score" OR $tempo_option == "allbutmeasures") AND $accept_signs AND is_integer($pos=strpos($line,"<words"))) {
							$some_words = trim(preg_replace("/.*<words[^>]*>([^<]+)\s*<\/.+/u","$1",$line));
							if(strlen($some_words) > 2) {
								foreach($dynamic_sign_to_tempo as $dynamic_sign => $tempo) {
									if(is_integer(stripos($some_words,$dynamic_sign))) {
										if($change_metronome) {
											if(!$said_tempo) {
												if($quad AND $list_this) $report .= "<p><b>Tempo changed using quadratic mapping</b></p>";
												else if($list_this) $report .= "<p><b>Tempo changed using linear mapping (because quadratic is not monotonous):</b></p>";
												$said_tempo = TRUE;
												}
											if($quad) $tempo_changed = round($a * $tempo * $tempo + $b * $tempo + $c);
											else {
												if($tempo < $current_metronome_average) $tempo_changed = round(($a1 * ($tempo - $current_metronome_min)) + $b1);
												else $tempo_changed = round($a2 * ($tempo - $current_metronome_average) + $b2);
												}
											if($list_this) $report .= "Metronome changed from ".$tempo." (".$some_words.") to ".$tempo_changed."<br />";
											$tempo = $tempo_changed;
											}
										$curr_event[$score_part][$j]['type'] = "mm"; // Added by BB 2021-03-14
										$curr_event[$score_part][$j]['value'] = round($tempo);
										$curr_event[$score_part][$j]['p_dur'] = 0;
										$curr_event[$score_part][$j]['q_dur'] = 1;
										$curr_event[$score_part][$j]['word'] = $dynamic_sign;
										$is_chord = FALSE;
										$j++;
										break;
										}
									}
								}
							$some_words = '';
							continue;
							}
						// note 22
						if(is_integer($pos=strpos($line,"<backup>"))) {
							$backup = TRUE;
							$is_chord = FALSE;
							$i_field_of_part2++;
							$last_date = $p_date[$i_measure][$score_part] / $q_date[$i_measure][$score_part];
							$p_date[$i_measure][$score_part] = 0;
							$q_date[$i_measure][$score_part] = 1;
							$n_breath = 0;
							$more_duration = 0;
							}
						if($backup AND is_integer($pos=strpos($line,"<duration>"))) {
							$duration = intval(trim(preg_replace("/<duration>([0-9]+)<\/duration>/u","$1",$line)));
							$curr_event[$score_part][$j]['type'] = "back";
							$curr_event[$score_part][$j]['note'] = '';
							$curr_event[$score_part][$j]['p_dur'] = $duration;
							$curr_event[$score_part][$j]['q_dur'] = 1;
							$sum_durations -= $duration;
							if($trace_breath) $report .= ">> sum_durations = ".$sum_durations.", last_date = ".$last_date.", duration =".$duration.", more_duration = ".$more_duration."<br />";
							$j++;
						//	$more_duration = $last_date - $duration; // $$$$
							$curr_event[$score_part][$j]['type'] = "seq";
							$curr_event[$score_part][$j]['note'] = '';
							$curr_event[$score_part][$j]['p_dur'] = 0;
							$curr_event[$score_part][$j]['q_dur'] = 1;
							}
						if(is_integer($pos=strpos($line,"</backup>"))) {
							$backup = FALSE;
							}
						// note 23
						if($include_breaths AND is_integer($pos=strpos($line,"<breath-mark"))) {
							$curr_event[$score_part][$j]['breath_mark'] = TRUE;
							if(!isset($breath_location[$n_breath])) {
						//		$time_this_field = ($p_date[$i_measure][$score_part] / $q_date[$i_measure][$score_part]) + $duration + $more_duration;
						//		$time = $sum_durations + ($p_date[$i_measure][$score_part] / $q_date[$i_measure][$score_part]) + ($curr_event[$score_part][$j]['p_dur'] / $curr_event[$score_part][$j]['q_dur']);
								$time = $sum_durations + ($curr_event[$score_part][$j]['p_dur'] / $curr_event[$score_part][$j]['q_dur']);
								if($fermata) $time += $duration;
								$breath_location[$n_breath] = $time;
								if($trace_breath) $report .= ">>> breath #".$n_breath.", breath_location = ".$time." sum_durations = ".$sum_durations."<br />";
						//		$more_duration = 0;
								$n_breath++;
								}
							else {
								if($trace_breath) $report .= ">>> breath #".$n_breath.", breath_location = ".$time.", duplicate, ignored<br />";
								if($time <> $breath_location[$n_breath]) {
									$message = "<span class=\"red-text\">Error in breath location:</span> ".$time." ≠ ".$breath_location[$n_breath]." measure #".$i_measure."<br />";
									if($list_this) $report .= $message;
									echo $message;
									}
								}
							}
						// note 22
						if(is_integer($pos=strpos($line,"<forward>"))) {
							$forward = TRUE;
							$is_chord = FALSE;
							}
						if(($forward) AND is_integer($pos=strpos($line,"<duration>"))) {
							$duration = trim(preg_replace("/<duration>([0-9]+)<\/duration>/u","$1",$line));
							$curr_event[$score_part][$j]['type'] = "seq"; // Fixed by BB 2022-01-30
							$curr_event[$score_part][$j]['note'] = '-';
							$curr_event[$score_part][$j]['p_dur'] = $duration;
							$curr_event[$score_part][$j]['q_dur'] = 1;
							$curr_event[$score_part][$j]['forward'] = TRUE;
							if($trace_breath) $report .= ">> forward duration = ".$duration."<br />";
					///		$more_duration += $duration;
							$j++;
							$curr_event[$score_part][$j]['type'] = "seq";
							$curr_event[$score_part][$j]['note'] = '';
							$curr_event[$score_part][$j]['p_dur'] = 0;
							$curr_event[$score_part][$j]['q_dur'] = 1;
							}
						if(is_integer($pos=strpos($line,"</forward>"))) {
							$forward = FALSE;
							}
						// note 24
						if($note_on AND !$ignore_arpeggios AND is_integer($pos=strpos($line,"<arpeggiate "))) {
							$curr_event[$score_part][$j]['arpeggio'] = TRUE;
							}
						if($note_on AND (is_integer($pos=strpos($line,"<staccato")) OR is_integer($pos=strpos($line,"<spiccato")))) {
							$curr_event[$score_part][$j]['staccato'] = 1;
							}
						if($note_on AND is_integer($pos=strpos($line,"<staccatissimo"))) {
							$curr_event[$score_part][$j]['staccato'] = 2;
							}
						if($note_on AND !$ignore_trills AND is_integer($pos=strpos($line,"<trill-mark"))) {
							$trill = $found_trill = TRUE;
							$chromatic = $chromatic_trills;
							if(is_integer($pos=strpos($line,"trill-beats")))
								$trill_beats = trim(preg_replace("/.*trill-beats\s*=\s*\"(.+)\".*>/u","$1",$line));
							else $trill_beats = 3;
							}
						// note 39
						if(is_integer($pos=strpos($line,"<pedal"))) {
							$this_xml = simplexml_load_string($line);
							$pedal_type = (string)$this_xml['type'];
							$pedal_sign = (string)$this_xml['sign'];
							if ($pedal_sign === '') $pedal_sign = 'sustain';
							if($pedal_sign == "sustain" AND ($pedal_type == "start" OR $pedal_type == "resume")) $sustainstart = TRUE;
							if($pedal_sign == "sustain" AND ($pedal_type == "stop" OR $pedal_type == "discontinue")) $sustainstop = TRUE;
							if($pedal_sign == "sostenuto" AND ($pedal_type == "start" OR $pedal_type == "resume")) $sostenutostart = TRUE;
							if($pedal_sign == "sostenuto" AND ($pedal_type == "stop" OR $pedal_type == "discontinue")) $sostenutostop = TRUE;

							if($pedal_sign == "soft" AND ($pedal_type == "start" OR $pedal_type == "resume")) $softstart = TRUE;
							if($pedal_sign == "soft" AND ($pedal_type == "stop" OR $pedal_type == "discontinue")) $softstop = TRUE;
							}
						if(!$ignore_mordents AND $note_on AND is_integer($pos=strpos($line,"<inverted-mordent"))) {
							$upper_mordent = $found_mordent = TRUE;
							$chromatic = $chromatic_mordents;
							if(is_integer($pos=strpos($line,"long")))
								$long_ornamentation = trim(preg_replace("/.*long\s*=\s*\"(.+)\".*>/u","$1",$line));
							else $long_ornamentation = "no";
							if(is_integer($pos=strpos($line,"approach")))
								$approach_ornamentation = trim(preg_replace("/.*approach\s*=\s*\"(.+)\".*>/u","$1",$line));
							else $approach_ornamentation = '';
							continue;
							}
						if(!$ignore_mordents AND $note_on AND is_integer($pos=strpos($line,"<mordent"))) {
							$lower_mordent = $found_mordent = TRUE;
							$chromatic = $chromatic_mordents;
							if(is_integer($pos=strpos($line,"long")))
								$long_ornamentation = trim(preg_replace("/.*long\s*=\s*\"(.+)\".*>/u","$1",$line));
							else $long_ornamentation = "no";
							if(is_integer($pos=strpos($line,"approach")))
								$approach_ornamentation = trim(preg_replace("/.*approach\s*=\s*\"(.+)\".*>/u","$1",$line));
							else $approach_ornamentation = '';
							continue;
							}
						if(!$ignore_turns AND $note_on AND is_integer($pos=strpos($line,"<turn"))) {
							$turn = $found_turn = TRUE;
							$chromatic = $chromatic_turns;
							if(is_integer($pos=strpos($line,"beats")))
								$turn_beats = trim(preg_replace("/.*beats\s*=\s*\"(.+)\".*>/u","$1",$line));
							else $turn_beats = 4;
							continue;
							}
						if($note_on AND is_integer($pos=strpos($line,"<time-modification>"))) {
							$time_modification = TRUE;
							}
						if($time_modification AND is_integer($pos=strpos($line,"<actual-notes>"))) {
							$actual_notes = trim(preg_replace("/<actual\-notes>([0-9]+)<\/actual\-notes>/u","$1",$line));
							$tuplet_actual = intval($actual_notes);
							}
						if($time_modification AND is_integer($pos=strpos($line,"<normal-notes>"))) {
							$normal_notes = trim(preg_replace("/<normal\-notes>([0-9]+)<\/normal\-notes>/u","$1",$line));
							$tuplet_normal = intval($normal_notes);
							}
						if($note_on AND is_integer($pos=strpos($line,"</time-modification>"))) {
							$time_modification = FALSE;
					// The following are not required
					//		$curr_event[$score_part][$j]['p_dur'] = $curr_event[$score_part][$j]['p_dur'] * $normal_notes;
					//		$curr_event[$score_part][$j]['q_dur'] = $curr_event[$score_part][$j]['q_dur'] * $actual_notes;
							}
						}
					unset($line);
					
					// note 25
					// Now let us transfer events of this measure to $data
					$convert_measure[$score_part] = '';
					if(count($the_measure) > 1) $convert_measure[$score_part] .= "{";
					$is_chord = FALSE;
					$stream = ''; $stream_units = 0;
					$p_time_measure = $p_time_field = $p_stream_duration = $new_tempo = $i_fermata = 0;
					$p_old_duration = -1; $q_old_duration = 1;
					$q_time_measure = $q_time_field = $q_old_duration = $q_stream_duration = 1;
					
					// Find date of next fermata
					$p_date_next_fermata = -1;
					if(count($p_fermata_date[$i_measure][$score_part]) > 0) {
						$i_fermata = 0;
						$p_date_next_fermata = $p_fermata_date[$i_measure][$score_part][$i_fermata];
						$q_date_next_fermata = $q_fermata_date[$i_measure][$score_part][$i_fermata];
						}
					$empty_field[0] = TRUE; $forward = FALSE;
					$breath = $found_breath = $next_is_arpeggio = FALSE;
					$last_i_new_tempo[0] = -1;
					$p_last_next_date_new_tempo[0] = 0; $q_last_next_date_new_tempo[0] = 1;

					ksort($curr_event[$score_part]);
					foreach($curr_event[$score_part] as $j => $the_event) {
						if(!isset($the_event['type'])) { // Added by BB 2022-01-28
							if($list_this) $report .= "<span class=\"red-text\">Potential error:</span> the_event['type'] is not set: measure #".$i_measure." j = ".$j."<br />";
							continue;
							}
						if(isset($the_event['turn'])) {
							if($list_this) $report .= "<span class=\"green-text\">turn ";
							$turn_beats = $the_event['turn-beats'];
							$long_ornamentation = $the_event['long'];
							if($list_this) $report .= "beats = ".$turn_beats."</span> ";
							if(isset($the_event['chromatic']) AND $the_event['chromatic'])
							if($list_this) $report .= "(chromatic) ";
							if($list_this) $report .= "long = \"".$long_ornamentation."\" ";
							if($list_this) $report .= "measure #".$i_measure." field #".($i_field_of_measure + 1)."<br />";
							}
						if(isset($the_event['ornament'])) {
							if($list_this) $report .= "<span class=\"green-text\">".$the_event['ornament']."</span> ";
							if(isset($the_event['chromatic']) AND $the_event['chromatic'])
							if($list_this) $report .= "(chromatic) ";
							if($the_event['ornament'] == "trill") {
								$trill_beats = $the_event['trill-beats'];
								if($trill_beats <> 3 AND $list_this) $report .= "trill beats=\"".$trill_beats."\" ";
								}
							else { // Mordent
								$long_ornamentation = $the_event['long'];
								if($list_this) $report .= "long = \"".$long_ornamentation."\" ";
								$approach_ornamentation = $the_event['approach'];
								if($list_this AND $approach_ornamentation <> '') $report .= "approach = \"".$approach_ornamentation."\" ";
								}
							if($list_this) $report .= "measure #".$i_measure." field #".($i_field_of_measure + 1)."<br />";
							}
						// note 26
						if($the_event['type'] == "mm" AND $i_field_of_measure == 0) { // Fixed by BB 2022-02-01
							$new_tempo = $the_event['value'];
							$fraction = $new_tempo."/60";
							$simplify = simplify($fraction,$max_term_in_fraction);
							$fraction = $simplify['fraction'];
							if(isset($the_event['word'])) {
								if($list_this OR $trace_tempo) $report .= "••• Dynamic sign “<span class=\"green-text\">".$the_event['word']."</span>” setting metronome to ".$new_tempo."<br />";
							//	$current_period = 60 / $new_tempo;
								}
							$current_period = 60 / $new_tempo; // Fixed by BB 2022-02-14
							// We store new tempo values appearing in the first field (upper line)
							$i_new_tempo++;
							$value_new_tempo[$i_new_tempo] = $new_tempo;
							$add = add($p_time_field,$q_time_field,$p_stream_duration,$q_stream_duration);
							$p_date_this_tempo = $add['p'];
							$q_date_this_tempo = $add['q'];
							$p_date_new_tempo[$i_new_tempo] = $p_date_this_tempo;
							$q_date_new_tempo[$i_new_tempo] = $q_date_this_tempo;
							if($super_trace) $report .= "•••• i_new_tempo = ".$i_new_tempo.", date_this_tempo = ".$p_date_this_tempo."/".$q_date_this_tempo.", time_field = ".$p_time_field."/".$q_time_field.", stream_duration = ".$p_stream_duration."/".$q_stream_duration." stream = “".$stream."”<br />";
							$final_metronome = $new_tempo;
							if($p_time_field == 0) {
								$convert_measure[$score_part] .= "||".$new_tempo."||"; // Added by BB 2022-02-01
								if($list_this OR $trace_tempo) $report .= "<span class=\"red-text\">mm</span> Measure #".$i_measure." part [".$score_part."] field #".($i_field_of_part + 1)." metronome set to <span class=\"green-text\">".$new_tempo."</span> at date ".$p_date_this_tempo/($q_date_this_tempo * $divisions[$score_part])." beat(s) [d]<br />";
								$current_period = 60 / $new_tempo;
								$new_tempo = 0;
								}
					//		$old_tempo = $current_tempo = $default_tempo[$section] = $fraction;
							$old_tempo = $current_tempo = $fraction; // Fixed by BB 2022-02-14
							continue; // Added by BB 2022-02-01
							}
						if($i_field_of_measure > 0) {
							// note 26
							// Find date of next new tempo 
							if($i_new_tempo == 0 AND isset($p_date_new_tempo[$i_new_tempo])) {
								$p_next_date_new_tempo = $p_date_new_tempo[$i_new_tempo];
								$q_next_date_new_tempo = $q_date_new_tempo[$i_new_tempo];
								if($super_trace) $report .= ">>> i_new_tempo = 0, field = ".($i_field_of_measure + 1).", next_date_new_tempo = ".$p_next_date_new_tempo."/".$q_next_date_new_tempo."<br />";
								}
							if($p_next_date_new_tempo >= 0) {
								$add = add($p_time_field,$q_time_field,-$p_next_date_new_tempo,$q_next_date_new_tempo);
								if($super_trace) $report .= "• i_new_tempo = ".$i_new_tempo.", last_i_new_tempo = ".$last_i_new_tempo[$i_field_of_part].", field #".($i_field_of_part + 1).", time_field = ".$p_time_field."/".$q_time_field.", next_date_new_tempo = ".$p_next_date_new_tempo."/".$q_next_date_new_tempo.", (time_field - next_date_new_tempo) = ".$add['p']."/".$add['q']."<br />";
								if(($add['p'] * $add['q']) >= 0 OR ($add['q'] <> 0 AND abs($add['p'] / $add['q'] / $divisions[$score_part]) < 0.05)) { // Here we eliminate rounding errors
									$new_tempo = $value_new_tempo[$i_new_tempo];
									if($list_this OR $trace_tempo) $report .= "• measure #".$i_measure." field #".($i_field_of_part + 1)." : new_tempo = ".$new_tempo.", i_new_tempo = ".$i_new_tempo.", time_field = ".$p_time_field."/".$q_time_field."<br />";
									while(isset($p_date_new_tempo[$i_new_tempo]) AND isset($p_date_new_tempo[$i_new_tempo + 1]) AND ($p_date_new_tempo[$i_new_tempo]/$q_date_new_tempo[$i_new_tempo] == $p_date_new_tempo[$i_new_tempo + 1]/$q_date_new_tempo[$i_new_tempo + 1]) AND $new_tempo == $value_new_tempo[$i_new_tempo + 1]) {
										// Discard duplicate values when importing both score and performance values
										if($list_this OR $trace_tempo) $report .= "=> Discarded duplicate tempo value ".$new_tempo." in field #".($i_field_of_part + 1)."<br />";
										$i_new_tempo++;
										}
									$i_new_tempo++;
									if(isset($p_date_new_tempo[$i_new_tempo])) {
										$p_next_date_new_tempo = $p_date_new_tempo[$i_new_tempo];
										$q_next_date_new_tempo = $q_date_new_tempo[$i_new_tempo];
										$last_i_new_tempo[$i_field_of_part] = $i_new_tempo;
										$p_last_next_date_new_tempo[$i_field_of_part] = $p_next_date_new_tempo;
										$q_last_next_date_new_tempo[$i_field_of_part] = $q_next_date_new_tempo;
										}
									else {
										$p_next_date_new_tempo = $q_next_date_new_tempo = $last_i_new_tempo[$i_field_of_part] = -1;
										}
									}
								}
							}
						$fraction_date = $p_time_field."/".($q_time_field * $divisions[$score_part]);
						$simplify_date = simplify($fraction_date,$max_term_in_fraction);
						$fraction_date = $simplify_date['fraction'];
								
						if($p_time_field == 0 AND $i_field_of_part == 0 AND $stream_units > 0 AND $p_stream_duration == 0 AND $new_tempo > 0) {
							// Grace notes starting measure (e.g. measure #1 of Beethoven-fugue-b-flat-major) 
							$convert_measure[$score_part] .= "||".$new_tempo."||";
							$current_period = 60 / $new_tempo;
							if($list_this OR $trace_tempo) $report .= "<span class=\"red-text\">mm</span> Measure #".$i_measure." part ".$score_part." field #".($i_field_of_part + 1)." metronome set to <span class=\"green-text\">".$new_tempo."</span> at date ".$fraction_date." beat(s) [a]<br />";
							$final_metronome = $new_tempo;
							$fraction = $new_tempo."/60";
							$simplify = simplify($fraction,$max_term_in_fraction);
							$fraction = $simplify['fraction'];
						//	$old_tempo = $current_tempo = $default_tempo[$section] = $fraction;
							$old_tempo = $current_tempo = $fraction; // Fixed by BB 2022-02-14
							$new_tempo = 0;
							}
						// note 27
						if($the_event['type'] == "back" OR ($p_stream_duration > 0 AND $new_tempo > 0)) {
							if($is_chord) {
								$convert_measure[$score_part] .= "}";
								$is_chord = FALSE;
								}
							if($i_field_of_part > 0 AND $new_tempo > 0) {
								$convert_measure[$score_part] .= "||".$new_tempo."||";
								$current_period = 60 / $new_tempo;
								if($list_this OR $trace_tempo) $report .= "<span class=\"red-text\">mm</span> Measure #".$i_measure." part ".$score_part." field #".($i_field_of_part + 1)." metronome set to <span class=\"green-text\">".$new_tempo."</span> at date ".$fraction_date." beat(s) [b]<br />";
								$final_metronome = $new_tempo;
								$new_tempo = 0;
								}
							if($test_musicxml)
								echo " time_field = ".$p_time_field."/".$q_time_field." stream_duration = ".$p_stream_duration."/".$q_stream_duration.", stream_units = ".$stream_units.", the_event[dur] = ".$the_event['p_dur']."/".$the_event['q_dur'].", j = ".$j.", divisions = ".$divisions[$score_part]." stream = “".$stream."”<br />";
							if($stream_units > 0) {
								if($super_trace) $report .= "Stream = “".$stream."” measure #".$i_measure." field #".($i_field_of_part + 1).", stream_duration = ".$p_stream_duration."/".$q_stream_duration.", time_field = ".$p_time_field."/".$q_time_field."<br />";
								$physical_time += $current_period * ($p_stream_duration / $q_stream_duration / $divisions[$score_part]);
								$add = add($p_time_field,$q_time_field,$p_stream_duration,$q_stream_duration);
								$p_time_field = $add['p']; $q_time_field = $add['q'];

								if($breath_in_stream) {
									$add_breath_to_stream_duration = add_breath_to_stream_duration($p_stream_duration,$q_stream_duration,$divisions[$score_part],$breath_length,$stream,$stream_units);
									$fraction = $add_breath_to_stream_duration['fraction'];
									$stream = $add_breath_to_stream_duration['stream'];
									}
								else $fraction = $p_stream_duration."/".($q_stream_duration * $divisions[$score_part]);
								$breath_in_stream = FALSE;
								
								$simplify = simplify($fraction,$max_term_in_fraction);
								$fraction = $simplify['fraction'];
								if($simplify['q'] > 0) $n = $simplify['p'] / $simplify['q'];
								else $n = 0;
								if($stream_units <> $n) {
									if((trim($stream) == "-" OR trim($stream) == "{-}") AND is_int($fraction) AND $fraction < 4) {
										// Short sequence of '-'
										$stream = '';
										for($i = 0; $i < $fraction; $i++) $stream .= "- ";
										$stream_units = $n = $fraction;
										}
									else {
										$convert_measure[$score_part] .= "{";
										$convert_measure[$score_part] .= $fraction.",";
										}
									}
								// The following needs to be revised because _tempo() should be placed before the next expression. 2022-01-31
								$convert_measure[$score_part] .= $stream;
								if($stream_units <> $n) $convert_measure[$score_part] .= "}";
								if($new_tempo > 0) {
									$convert_measure[$score_part] .= "||".$new_tempo."||";
									$current_period = 60 / $new_tempo;
									$fraction_date_new_tempo = $p_time_field."/".($q_time_field * $divisions[$score_part]);
									$simplify = simplify($fraction_date_new_tempo,$max_term_in_fraction);
									$fraction_date_new_tempo = $simplify['fraction'];
									if($list_this OR $trace_tempo) $report .= "<span class=\"red-text\">mm</span> Measure #".$i_measure." part [".$score_part."] field #".($i_field_of_part + 1)." metronome set to <span class=\"green-text\">".$new_tempo."</span> at date ".$fraction_date_new_tempo." beat(s) [c]<br />";
									$final_metronome = $new_tempo;
									if($p_time_field == 0 AND $i_field_of_part == 0) {
										$fraction = $new_tempo."/60";
										$simplify = simplify($fraction,$max_term_in_fraction);
										$fraction = $simplify['fraction'];
								//		$old_tempo = $current_tempo = $default_tempo[$section] = $fraction;
										$old_tempo = $current_tempo = $fraction; // Fixed by BB 2022-02-14
										}
									$new_tempo = 0;
									}
								$stream = ''; $stream_units = 0; $p_stream_duration = 0; $q_stream_duration = 1;
								}
							else {
								if($new_tempo > 0) {
									$stream .= "||".$new_tempo."||";
									$current_period = 60 / $new_tempo;
									if($list_this OR $trace_tempo) $report .= "<span class=\"red-text\">mm</span> Measure #".$i_measure." part ".$score_part." field #".($i_field_of_part + 1)." metronome set to <span class=\"green-text\">".$new_tempo."</span> at date ".$fraction_date." beat(s) [d]<br />";
									$final_metronome = $new_tempo;
									if($p_time_field == 0 AND $i_field_of_part == 0) {
										$fraction = $new_tempo."/60";
										$simplify = simplify($fraction,$max_term_in_fraction);
										$fraction = $simplify['fraction'];
								//		$old_tempo = $current_tempo = $default_tempo[$section] = $fraction;
										$old_tempo = $current_tempo = $fraction; // Fixed by BB 2022-02-14
										}
									$new_tempo = 0;
									}
								}
							if($the_event['type'] == "back") {
								if(isset($breath_location[$i_breath])) {
									if($trace_breath) $report .= "@@@ on backup, breath_location[".$i_breath."] = ".$breath_location[$i_breath]." field = ".($i_field_of_measure + 1).", time_field = ".$p_time_field."/".$q_time_field.", stream_duration = ".$p_stream_duration."/".$q_stream_duration.", note “".$the_event['note']."”<br />";
									$add = add($p_time_field,$q_time_field,$the_event['p_dur'],$the_event['q_dur']);
									$add = add($add['p'],$add['q'],-$breath_location[$i_breath],1);
									if(($add['p'] * $add['q']) >=  0)
									$convert_measure[$score_part] .= $breath_trace_tag.$breath_rest;
									if($trace_breath) $report .= "Breath end of field<br />";
									$i_breath = 0;
									}
								$convert_measure[$score_part] .= "§".$i_field_of_part."§,";
								$p_field_duration[$i_field_of_part] = $p_time_field;
								$q_field_duration[$i_field_of_part] = $q_time_field * $divisions[$score_part];
								if($list_this) $report .= "+ measure #".$i_measure." field #".($i_field_of_part + 1)." : physical time = ".round($physical_time,2)."s";
								if($empty_field[$i_field_of_part] AND $list_this) $report .= " (only silence)";
								if($list_this) $report .= "<br />";
								if(!$empty_field[$i_field_of_part] AND $physical_time > $max_physical_time)
									$max_physical_time = $physical_time;
								$physical_time = 0.;
								$i_field_of_part++; $i_field_of_measure++;
								$empty_field[$i_field_of_part] = TRUE;
								$new_tempo = 0;
								$i_new_tempo = 0;
								$i_breath = 0;
								$last_i_new_tempo[$i_field_of_part] = -1;
								if(count($p_fermata_date[$i_measure][$score_part]) > 0) {
									$i_fermata = 0;
									$p_date_next_fermata = $p_fermata_date[$i_measure][$score_part][$i_fermata];
									$q_date_next_fermata = $q_fermata_date[$i_measure][$score_part][$i_fermata];
									}
								// note 27
								// Find whether there is time for a rest
								// Fermata of previous field have not been counted in the backup value. We'll add them
								$p_duration = $the_event['p_dur']; $q_duration = $the_event['q_dur'];
								$add = add($p_duration,$q_duration,$p_fermata_total_duration[$i_measure][$score_part],$q_fermata_total_duration[$i_measure][$score_part]);
								$p_duration = $add['p'];
								$q_duration = $add['q'];
								$add = add($p_time_field,$q_time_field,(-$p_duration),$q_duration);
								$p_rest = $add['p'];
								$q_rest = $add['q'];
								$gcd = gcd($p_rest,$q_rest * $divisions[$score_part]);
								$p_rest_duration = $p_rest / $gcd;
								$q_rest_duration = $q_rest * $divisions[$score_part] / $gcd;
								if($test_musicxml)
									echo "back measure #".$i_measure." field #".($i_field_of_part + 1)." : duration = ".$p_time_field."/".$q_time_field." - ".$p_duration."/".$q_duration." = ".$p_rest."/".$q_rest.", fermata_duration (field #".($i_field_of_part - 1).") = ".$p_fermata_total_duration[$i_measure][$score_part]."/".$q_fermata_total_duration[$i_measure][$score_part].", divisions = ".$divisions[$score_part]."<br />";
								$add = add($p_time_measure,$q_time_measure,(-$p_time_field),$q_time_field);
								if(($add['p'] * $add['q']) < 0) {
									$p_time_measure = $p_time_field;
									$q_time_measure = $q_time_field;
									}
								$p_time_field = 0; $q_time_field = 1;
								$p_old_duration = -1; $q_old_duration = 1;
								if(($p_rest * $q_rest) > 0 AND ($p_rest/$q_rest) > ($divisions[$score_part]/100)) {
									// Here we could also use ‘_rest’ and let the algorithm figure out the duration
									$stream = "-"; $stream_units = 1;
									$p_stream_duration = $p_rest;
									$q_stream_duration = $q_rest;
									if($test_musicxml)
										echo "Inserting rest after backup duration ".$p_rest_duration."/".$q_rest_duration." measure #".$i_measure." field #".($i_field_of_part + 1)."<br />";
									}
								else {
									$fraction = abs($p_rest_duration)."/".abs($q_rest_duration);
									$simplify = simplify($fraction,$max_term_in_fraction);
									$fraction = $simplify['fraction'];
									if(($p_rest * $q_rest) < 0) {
										if($list_this) $report .= "<span class=\"red-text\">➡ </span> Error in measure ".$i_measure." part ".$score_part." field #".($i_field_of_part + 1).", ‘backup’ rest = -".$fraction." beat(s) <span class=\"turquoise-text\">(fixed)</span><br />";
										}
									else if($p_rest > 0 AND ($p_rest/$q_rest) <= ($divisions[$score_part]/100)) {
										if($list_this) $report .= "<span class=\"turquoise-text\">• </span> Rounding part ".$score_part." measure ".$i_measure." field #".($i_field_of_part + 1).", neglecting ‘backup’ rest = ".$fraction."<br />";
										}
									$p_rest = 0; $q_rest = 1;
									$stream = ''; $stream_units = 0;
									$p_time_field = $p_stream_duration = $p_rest;
									$q_time_field = $q_stream_duration = $q_rest;
									}
								}
							}
						if(!$is_chord AND $the_event['type'] == "chord")
							$starting_chord = TRUE;
							
						if(isset($the_event['fermata']) AND $the_event['fermata'] AND $the_event['note'] <> '') {
							$fraction = $p_fermata_duration[$i_measure][$score_part][$i_fermata]."/".($q_fermata_duration[$i_measure][$score_part][$i_fermata] * $divisions[$score_part]);
							$simplify = simplify($fraction,$max_term_in_fraction);
							$fraction = $simplify['fraction'];
							$physical_time += $current_period * ($p_fermata_duration[$i_measure][$score_part][$i_fermata] / $q_fermata_duration[$i_measure][$score_part][$i_fermata] / $divisions[$score_part]);
							// if($list_this) $report .= "physical_time1 = ".$physical_time." current_period = ".$current_period." fermata_duration = ".$p_fermata_duration[$i_measure][$score_part][$i_fermata]."/".$q_fermata_duration[$i_measure][$score_part][$i_fermata]."<br />";
							$add = add($p_time_field,$q_time_field,$p_stream_duration,$q_stream_duration);
					//		if($i_field_of_part == 0) $physical_time += $current_period * ($p_stream_duration / $q_stream_duration / $divisions[$score_part]);
							$fraction_date = $add['p']."/".($add['q'] * $divisions[$score_part]);
							$simplify_date = simplify($fraction_date,$max_term_in_fraction);
							$fraction_date = $simplify_date['fraction'];
							if($list_this) $report .= "<span class=\"turquoise-text\">f+ </span> Measure #".$i_measure." part ".$score_part." field #".($i_field_of_part + 1)." note ‘".$the_event['note']."’ at date ".$fraction_date." increased by ".$fraction ." beat(s) as per fermata #".($i_fermata + 1)."<br />";
							}
						// note 28
						if($i_field_of_part > 0 AND $p_date_next_fermata >= 0 AND ($starting_chord OR $the_event['type'] == "seq") AND $the_event['note'] <> '') {
							$add = add($p_time_field,$q_time_field,$p_stream_duration,$q_stream_duration);
							$add = add($add['p'],$add['q'],-$p_date_next_fermata,$q_date_next_fermata);
							if(($add['p'] * $add['q']) >= 0) {
								$the_event['fermata'] = TRUE;
								// Fermata applied to note or rest
								$physical_time += $current_period * ($p_fermata_duration[$i_measure][$score_part][$i_fermata] / $q_fermata_duration[$i_measure][$score_part][$i_fermata] / $divisions[$score_part]);
								// if($list_this) $report .= "physical_time2 = ".$physical_time." current_period = ".$current_period." fermata_duration = ".$p_fermata_duration[$i_measure][$score_part][$i_fermata]."/".$q_fermata_duration[$i_measure][$score_part][$i_fermata]."<br />";
								$add = add($the_event['p_dur'],$the_event['q_dur'],$p_fermata_duration[$i_measure][$score_part][$i_fermata],$q_fermata_duration[$i_measure][$score_part][$i_fermata]);
								$the_event['p_dur'] = $add['p'];
								$the_event['q_dur'] = $add['q'];
								$fraction = $p_fermata_duration[$i_measure][$score_part][$i_fermata]."/".($q_fermata_duration[$i_measure][$score_part][$i_fermata] * $divisions[$score_part]);
								$simplify = simplify($fraction,$max_term_in_fraction);
								$fraction = $simplify['fraction'];
								$fraction_date = $p_date_next_fermata."/".($q_date_next_fermata * $divisions[$score_part]);
								$simplify_date = simplify($fraction_date,$max_term_in_fraction);
								$fraction_date = $simplify_date['fraction'];
								if($list_this) $report .= "<span class=\"turquoise-text\">f+ </span> Measure #".$i_measure." part ".$score_part." field #".($i_field_of_part + 1)." note ‘".$the_event['note']."’ at date ".$fraction_date." increased by ".$fraction." beat(s) to insert fermata #".($i_fermata + 1)."<br />";
								}
							else if($the_event['note'] == "-") {
								$add = add($add['p'],$add['q'],$the_event['p_dur'],$the_event['q_dur']);
								if(($add['p'] * $add['q']) >= 0) {
									$the_event['fermata'] = TRUE;
									// Fermata occuring inside a rest
									$physical_time += $current_period * ($p_fermata_duration[$i_measure][$score_part][$i_fermata] / $q_fermata_duration[$i_measure][$score_part][$i_fermata] / $divisions[$score_part]);
									// if($list_this) $report .= "physical_time3 = ".$physical_time." current_period = ".$current_period." fermata_duration = ".$p_fermata_duration[$i_measure][$score_part][$i_fermata]."/".$q_fermata_duration[$i_measure][$score_part][$i_fermata]."<br />";
									$add = add($the_event['p_dur'],$the_event['q_dur'],$p_fermata_duration[$i_measure][$score_part][$i_fermata],$q_fermata_duration[$i_measure][$score_part][$i_fermata]);
									$fraction = $p_fermata_duration[$i_measure][$score_part][$i_fermata]."/".($q_fermata_duration[$i_measure][$score_part][$i_fermata] * $divisions[$score_part]);
									$simplify = simplify($fraction,$max_term_in_fraction);
									$fraction = $simplify['fraction'];
									$fraction_date = $p_date_next_fermata."/".($q_date_next_fermata * $divisions[$score_part]);
									$simplify_date = simplify($fraction_date,$max_term_in_fraction);
									$fraction_date = $simplify_date['fraction'];
									if($list_this) $report .= "<span class=\"turquoise-text\">f+ </span> Measure #".$i_measure." part ".$score_part." field #".($i_field_of_part + 1)." silence at date ".$fraction_date." increased by ".$fraction." to insert fermata #".($i_fermata + 1)."<br />";
									$the_event['p_dur'] = $add['p'];
									$the_event['q_dur'] = $add['q'];
									}
								}
							}
						if(isset($the_event['fermata']) AND $the_event['fermata']) {
							$add = add($p_time_field,$q_time_field,$p_stream_duration,$q_stream_duration);
							$i_fermata++;
							if(isset($p_fermata_date[$i_measure][$score_part][$i_fermata])) {
								$p_date_next_fermata = $p_fermata_date[$i_measure][$score_part][$i_fermata];
								$q_date_next_fermata = $q_fermata_date[$i_measure][$score_part][$i_fermata];
							//	if($list_this) $report .= "Next fermata date (#".$i_fermata.") = ".$p_date_next_fermata."/".$q_date_next_fermata."<br />";
								}
							else $p_date_next_fermata = -1;
							}	
						$starting_chord = FALSE;
						
						if(isset($the_event['arpeggio']) AND $the_event['type'] == "seq") {
							// This sometimes happens!
							if($list_this) $report .= "<span class=\"green-text\">Arpeggio</span> measure #".$i_measure." part ".$score_part." field #".($i_field_of_part + 1)."<br />";
							$next_is_arpeggio = TRUE;
							}

						// note 29
						if(!$is_chord AND $the_event['type'] == "chord") {
							$last_notes = array();
							if($next_is_arpeggio) $convert_measure[$score_part] .= "arpeggio(".$i_measure.")";
							if($new_tempo > 0) {
								$convert_measure[$score_part] .= "||".$new_tempo."||";
								$current_period = 60 / $new_tempo;
								if($list_this OR $trace_tempo) $report .= "• Measure #".$i_measure." part [".$score_part."] field #".($i_field_of_part + 1)." metronome set to <span class=\"green-text\">".$new_tempo."</span> at date ".$fraction_date." beat(s) [e]<br />";
								$final_metronome = $new_tempo;
								if($p_time_field == 0 AND $i_field_of_part == 0) {
									$fraction = $new_tempo."/60";
									$simplify = simplify($fraction,$max_term_in_fraction);
									$fraction = $simplify['fraction'];
									$old_tempo = $current_tempo = $fraction;
									}
								$new_tempo = 0;
								}
							$p_duration = $the_event['p_dur']; $q_duration = $the_event['q_dur'];
							if($stream_units > 0) {
							//	$report .= "*<br />";
								if($test_musicxml)
									echo $the_event['note']." time_field = ".$p_time_field."/".$q_time_field." stream_duration = ".$p_stream_duration."/".$q_stream_duration." stream_units = ".$stream_units." closing stream = “".$stream."”<br />";
								// note 30
								if($p_stream_duration == 0) { // Grace notes
									$this_grace_ratio = $grace_ratio;
									if($stream_units < 2) $this_grace_ratio = 4 * $grace_ratio;
									$p_grace = $stream_units * $divisions[$score_part];
									$q_grace = $this_grace_ratio;
									if(($p_duration/$q_duration) < (2 * $p_grace/$q_grace)) {
										$p_grace = $p_duration;
										$q_grace = $this_grace_ratio * $q_duration;
										}
									$add2 = add($p_duration,$q_duration,-$p_grace,$q_grace);
									$p_duration = $add2['p']; $q_duration = $add2['q'];
									$add = add($p_time_field,$q_time_field,$p_grace,$q_grace);
									$p_time_field = $add['p']; $q_time_field = $add['q'];
									$physical_time += $current_period * ($p_grace / $q_grace / $divisions[$score_part]);
									$fraction = $p_grace."/".($q_grace * $divisions[$score_part]);
									}
								else {
									if($breath_in_stream) {
										$add_breath_to_stream_duration = add_breath_to_stream_duration($p_stream_duration,$q_stream_duration,$divisions[$score_part],$breath_length,$stream,$stream_units);
										$fraction = $add_breath_to_stream_duration['fraction'];
										$stream = $add_breath_to_stream_duration['stream'];
										}
									else $fraction = $p_stream_duration."/".($q_stream_duration * $divisions[$score_part]);
									$breath_in_stream = FALSE;
									$add = add($p_time_field,$q_time_field,$p_stream_duration,$q_stream_duration);
									$p_time_field = $add['p']; $q_time_field = $add['q'];
									$physical_time += $current_period * ($p_stream_duration / $q_stream_duration / $divisions[$score_part]);
									}
								
								$simplify = simplify($fraction,$max_term_in_fraction);
								$fraction = $simplify['fraction'];
								$convert_measure[$score_part] .= "{".$fraction.",".$stream."}";
								$stream = ''; $stream_units = 0; $p_stream_duration = 0; $q_stream_duration = 1;
								}
							if($test_musicxml)
								echo "measure #".$i_measure." note ".$the_event['note']." (in chord) field #".($i_field_of_part + 1)." time_field = ".$p_time_field."/".$q_time_field." event_dur = ".$the_event['p_dur']."/".$the_event['q_dur']." divisions[score_part] = ".$divisions[$score_part]."<br />";
							if($the_event['p_dur'] > 0 AND is_integer($pos=strpos($convert_measure[$score_part],"FRACTION_0"))) {
								// Fixing duration of grace notes in preceding chord
								$grace_chords = grace_chords($convert_measure[$score_part],$p_duration,$q_duration,$divisions[$score_part],$grace_ratio);
								$convert_measure[$score_part] = $grace_chords['text'];
								$p_duration = $grace_chords['p']; $q_duration = $grace_chords['q'];
								$add = add($p_time_field,$q_time_field,$grace_chords['p_grace'],$grace_chords['q_grace']);
								$p_time_field = $add['p']; $q_time_field = $add['q'];
								}
							if(isset($the_event['arpeggio']) AND !$next_is_arpeggio) {
								$convert_measure[$score_part] .= "arpeggio(".$i_measure.")";
								if($list_this) $report .= "<span class=\"green-text\">Arpeggio</span> measure #".$i_measure." part ".$score_part." field #".($i_field_of_part + 1)."<br />";
								}
							$next_is_arpeggio = FALSE;
							$physical_time += $current_period * ($p_duration / $q_duration / $divisions[$score_part]);
							$add = add($p_time_field,$q_time_field,$p_duration,$q_duration);
							$p_time_field = $add['p']; $q_time_field = $add['q'];
							$fraction = $p_duration."/".($q_duration * $divisions[$score_part]);
							$simplify = simplify($fraction,$max_term_in_fraction);
							$fraction = $simplify['fraction'];
							$convert_measure[$score_part] .= "{";
							if($fraction <> "1") {
								if($fraction == 0) { // Grace notes in chord
									$fraction = "FRACTION_0";
									}
								$convert_measure[$score_part] .= $fraction.",";
								}
							// No risk because there is exactly 1 note in each field of a chord
							$is_chord = TRUE;
							}
						if($is_chord AND ($the_event['type'] == "seq" OR $the_event['type'] == "mm")) {
							$convert_measure[$score_part] .= "} ";
							$is_chord = FALSE;
							}
						if($the_event['type'] == "mm") continue;
						if(!isset($the_event['note']) OR $the_event['note'] == '') {
							$is_chord = FALSE;
							continue;
							}					
						$altered_diatonic_scale = adjust_scale($diatonic_scale,$altered_diatonic_scale,$the_event['note']);
						$diatonic_scale_string = '';
						if(count($altered_diatonic_scale) > 0) {
							for($i = 0; $i < count($altered_diatonic_scale); $i++) {
								if($i > 0) $diatonic_scale_string .= ",";
								$diatonic_scale_string .= $altered_diatonic_scale[$i];
								}
							}
						$p_duration = $the_event['p_dur']; $q_duration = $the_event['q_dur'];
						if(!$is_chord AND $p_duration > 0 AND is_integer($pos=strpos($convert_measure[$score_part],"FRACTION_0"))) {
							// 2026-11-13: grace notes in a chord followed by a single note - added by Claude
							$grace_chords = grace_chords($convert_measure[$score_part],$p_duration,$q_duration,$divisions[$score_part],$grace_ratio);
							$convert_measure[$score_part] = $grace_chords['text'];
							$p_duration = $the_event['p_dur'] = $grace_chords['p'];
							$q_duration = $the_event['q_dur'] = $grace_chords['q'];
							$add = add($p_time_field,$q_time_field,$grace_chords['p_grace'],$grace_chords['q_grace']);
							$p_time_field = $add['p']; $q_time_field = $add['q'];
							}
						if(isset($the_event['breath_mark']) AND !$found_breath) {
							$found_breath = TRUE;
							$add_breath = add($p_duration,$q_duration,$p_stream_duration,$q_stream_duration);
							$add_breath = add($add_breath['p'],$add_breath['q'],$p_time_field,$q_time_field);
							$p_breath = $add_breath['p']; $q_breath = $add_breath['q'];
							if($list_this) $report .= "<span class=\"red-text\">Breath</span> measure #".$i_measure." at ".($p_breath / ($q_breath * $divisions[$score_part]))." beat(s)<br />";
							}
						if(isset($breath_location[$i_breath])) {
							$add = add($p_time_field,$q_time_field,$p_stream_duration,$q_stream_duration);
							$add = add($add['p'],$add['q'],-$breath_location[$i_breath],1);
							if(($add['p'] * $add['q']) >=  0) $breath = TRUE;
							if($trace_breath) $report .= "@@@ breath_location[".$i_breath."] = ".$breath_location[$i_breath]." field = ".($i_field_of_measure + 1).", time_field = ".$p_time_field."/".$q_time_field.", stream_duration = ".$p_stream_duration."/".$q_stream_duration.", p * q = ".($add['p'] * $add['q'])." note “".$the_event['note']."”<br />";
							}
						if(!$is_chord) {
							if(isset($the_event['forward'])) $forward = TRUE;
							$fraction = $the_event['p_dur']."/".($divisions[$score_part] * $the_event['q_dur']);
							if($super_trace) $report .= "•• measure #".$i_measure." note “".$the_event['note']."”, duration = ".$p_duration."/".$q_duration.", field #".($i_field_of_part + 1)." time_field = ".$p_time_field."/".$q_time_field." stream_duration = ".$p_stream_duration."/".$q_stream_duration." stream_units = ".$stream_units." event_dur = ".$the_event['p_dur']."/".$the_event['q_dur'].", new_tempo = ".$new_tempo."<br />";
							// note 25
							if(($p_duration * $q_old_duration) == ($p_old_duration * $q_duration)) {
								if($breath) {
									if($trace_breath) $report .= "Breath in stream<br />";
								//	$stream .= $breath_trace_tag.$breath_rest;
									// note 31
									$stream .= $breath_trace_tag." _rest ";
									$breath = FALSE;
									$i_breath++;
									$breath_in_stream = TRUE;
									}
								$stream = add_note($stream,$i_measure,$the_event,$long_ornamentation,$approach_ornamentation,$diatonic_scale_string,$accept_pedal[$part_index],$last_notes);
								if($the_event['note'] <> "-" AND $the_event['note'] <> '') {
									$empty_field[$i_field_of_part] = FALSE;
									$last_notes = array(); $last_notes[] = $the_event['note'];
									}
								$stream_units++;
								$add = add($p_stream_duration,$q_stream_duration,$p_duration,$q_duration);
								$p_stream_duration = $add['p']; $q_stream_duration = $add['q'];
								}
							else {
								if($stream_units > 0) {
									// note 30
									if($p_stream_duration == 0 AND !$forward) { // Grace notes
										if($super_trace) $report .= "Grace stream = “".$stream."” measure #".$i_measure." field #".($i_field_of_part + 1)."<br />";
										$this_grace_ratio = $grace_ratio;
										if($stream_units < 2) $this_grace_ratio = 4 * $grace_ratio;
										$p_grace = $stream_units * $divisions[$score_part];
										$q_grace = $this_grace_ratio;
										if(($p_duration/$q_duration) < (2 * $p_grace/$q_grace)) {
											$p_grace = $p_duration;
											$q_grace = $this_grace_ratio * $q_duration;
											}
										$add2 = add($p_duration,$q_duration,-$p_grace,$q_grace);
										$p_duration = $add2['p']; $q_duration = $add2['q'];
										$add = add($p_time_field,$q_time_field,$p_grace,$q_grace);
										$physical_time += $current_period * ($p_grace/$q_grace / $divisions[$score_part]);
										$fraction = $p_grace."/".($q_grace * $divisions[$score_part]);
										}
									else {
										if($super_trace) $report .= "Stream = “".$stream."” measure #".$i_measure." field #".($i_field_of_part + 1)."<br />";

										if($breath_in_stream) {
											$add_breath_to_stream_duration = add_breath_to_stream_duration($p_stream_duration,$q_stream_duration,$divisions[$score_part],$breath_length,$stream,$stream_units);
											$fraction = $add_breath_to_stream_duration['fraction'];
											$stream = $add_breath_to_stream_duration['stream'];
											}
										else $fraction = $p_stream_duration."/".($q_stream_duration * $divisions[$score_part]);
										$breath_in_stream = FALSE;
										
										$add = add($p_time_field,$q_time_field,$p_stream_duration,$q_stream_duration);
										$physical_time += $current_period * ($p_stream_duration/$q_stream_duration / $divisions[$score_part]);
										}
									$p_time_field = $add['p']; $q_time_field = $add['q'];
							//		if($list_this) $report .= "p_time_field/q_time_field = ".$p_time_field."/".$q_time_field."<br />";
									$simplify = simplify($fraction,$max_term_in_fraction);
									$fraction = $simplify['fraction'];
									if($simplify['q'] > 0) $n = $simplify['p'] / $simplify['q'];
									else $n = 0;
									if($stream_units <> $n) {
										if((trim($stream) == "-" OR trim($stream) == "{-}") AND is_int($fraction) AND $fraction < 4) {
											// Short sequence of '-'
											$stream = '';
											for($i = 0; $i < $fraction; $i++) $stream .= "- ";
											$stream_units = $n = $fraction;
											}
										else {
											$convert_measure[$score_part] .= "{";
											$convert_measure[$score_part] .= $fraction.",";
											}
										}
									$convert_measure[$score_part] .= $stream;
									$forward = FALSE;
									if($stream_units <> $n) $convert_measure[$score_part] .= "}";
									if($new_tempo > 0) { // maybe useless
										$convert_measure[$score_part] .= "||".$new_tempo."||";
										$current_period = 60 / $new_tempo;
										if($list_this OR $trace_tempo) $report .= "<span class=\"red-text\">mm</span> Measure #".$i_measure." part ".$score_part." field #".($i_field_of_part + 1)." metronome set to <span class=\"green-text\">".$new_tempo."</span> at date ".$fraction_date." beat(s) [f]<br />";
										$final_metronome = $new_tempo;
										if($p_time_field == 0 AND $i_field_of_part == 0) {
											$fraction = $new_tempo."/60";
											$simplify = simplify($fraction,$max_term_in_fraction);
											$fraction = $simplify['fraction'];
									//		$old_tempo = $current_tempo = $default_tempo[$section] = $fraction;
											$old_tempo = $current_tempo = $fraction; // Fixed by BB 2022-02-14
											}
										$new_tempo = 0;
										}
									}
								if($breath) {
									if($trace_breath) $report .= "Breath outside of stream<br />";
									$convert_measure[$score_part] .= $breath_trace_tag.$breath_rest;
									$breath = FALSE;
									$i_breath++;
									}
								
								$fraction_date = $p_time_field."/".($q_time_field * $divisions[$score_part]);
								$simplify_date = simplify($fraction_date,$max_term_in_fraction);
								$fraction_date = $simplify_date['fraction'];
								
								// note 26
								// Check whether changes of tempo occur during a rest
								while(TRUE) {
									if($i_field_of_part > 0 AND $new_tempo == 0 AND $p_next_date_new_tempo > 0 AND $the_event['note'] == "-") {
										$add = add($p_time_field,$q_time_field,$the_event['p_dur'],$the_event['q_dur']);
										$add = add($add['p'],$add['q'],-$p_next_date_new_tempo,$q_next_date_new_tempo);
									//	if($list_this) $report .= "time_field = ".$p_time_field."/".$q_time_field." event_dur = ".$the_event['p_dur']."/".$the_event['q_dur']." next_date_new_tempo = ".$p_next_date_new_tempo."/".$q_next_date_new_tempo."<br />";
										if(($add['p'] * $add['q']) >= 0 AND isset($value_new_tempo[$i_new_tempo]) AND $value_new_tempo[$i_new_tempo] > 0) {
											$add = add($p_next_date_new_tempo,$q_next_date_new_tempo,-$p_time_field,$q_time_field);
											$p_initial_part = $add['p'];
											$q_initial_part = $add['q'];
										//	if($list_this) $report .= " initial_part = ".$p_initial_part."/".$q_initial_part."<br />";
										//	if(($p_initial_part / $q_initial_part) > 0.05) {
											if(($p_initial_part / $q_initial_part / $divisions[$score_part]) >= 0) {
												// Create initial part of rest still at the old tempo
												$fraction = $p_initial_part."/".($q_initial_part * $divisions[$score_part]);
												$simplify = simplify($fraction,$max_term_in_fraction);
												$fraction = $simplify['fraction'];
												if($fraction <> "0")
													$convert_measure[$score_part] .= " ".$fraction." ";
												// Reduce duration of rest by the initial part
											//	if($list_this) $report .= "event_dur = ".$the_event['p_dur']."/".$the_event['q_dur']." initial_part = ".$p_initial_part."/".$q_initial_part."<br />";
												$add = add($the_event['p_dur'],$the_event['q_dur'],-$p_initial_part,$q_initial_part);
												$p_duration = $the_event['p_dur'] = $add['p'];
												$q_duration = $the_event['q_dur'] = $add['q'];
												// Update time of field
												$add = add($p_time_field,$q_time_field,$p_initial_part,$q_initial_part);
												$p_time_field = $add['p'];
												$q_time_field = $add['q'];
												$physical_time += $current_period * ($p_initial_part/$q_initial_part / $divisions[$score_part]);
												// Update new_tempo
												$new_tempo = $value_new_tempo[$i_new_tempo];
												// if($list_this) $report .= " new_tempo = ".$new_tempo." for i_new_tempo = ".$i_new_tempo." [a]<br />";
												$fraction = $p_next_date_new_tempo."/".($q_next_date_new_tempo * $divisions[$score_part]);
												$simplify = simplify($fraction,$max_term_in_fraction);
												$fraction_date_new_tempo = $simplify['fraction'];
												$i_new_tempo++;
												if(isset($p_date_new_tempo[$i_new_tempo])) {
													$p_next_date_new_tempo = $p_date_new_tempo[$i_new_tempo];
													$q_next_date_new_tempo = $q_date_new_tempo[$i_new_tempo];
													$last_i_new_tempo[$i_field_of_part] = $i_new_tempo;
													$p_last_next_date_new_tempo[$i_field_of_part] = $p_next_date_new_tempo;
													$q_last_next_date_new_tempo[$i_field_of_part] = $q_next_date_new_tempo;
													// if($list_this) $report .= "i_field_of_part = ".$i_field_of_part." next_date_new_tempo = ".$p_next_date_new_tempo."/".$q_next_date_new_tempo." last_next_date_new_tempo[i_field_of_part] = ".$p_last_next_date_new_tempo[$i_field_of_part]."/".$q_last_next_date_new_tempo[$i_field_of_part]."<br />";
													}
												else {
													$p_next_date_new_tempo = $q_next_date_new_tempo = $last_i_new_tempo[$i_field_of_part] = -1;
													}
												// if($list_this) $report .= "new_tempo = ".$new_tempo." next tempo[".($i_new_tempo - 1)."] = ".$value_new_tempo[$i_new_tempo - 1]."<br />";
												if($new_tempo <> round(60 / $current_period)) { // Added by BB 2021-03-16
													$convert_measure[$score_part] .= " ||".$new_tempo."|| ";
													$current_period = 60 / $new_tempo; // Added by BB 2021-03-16
													if($list_this OR $trace_tempo) $report .= "<span class=\"red-text\">mm</span> Measure #".$i_measure." part ".$score_part." field #".($i_field_of_part + 1)." metronome set to <span class=\"green-text\">".$new_tempo."</span> (".($i_new_tempo - 1)."th value) during rest at date ".$fraction_date_new_tempo."  beat(s)<br />";
													$final_metronome = $new_tempo;
													}
												$new_tempo = 0;
												}
											else break;
											}
										else break;
										}
									else break;
									}
								$stream = '';
								$stream = add_note($stream,$i_measure,$the_event,$long_ornamentation,$approach_ornamentation,$diatonic_scale_string,$accept_pedal[$part_index],$last_notes);
								$stream_units = 1;
								if($the_event['note'] <> "-" AND $the_event['note'] <> '') {
									$empty_field[$i_field_of_part] = FALSE;
									$last_notes = array(); $last_notes[] = $the_event['note'];
									}
								$p_old_duration = $p_stream_duration = $p_duration;
								$q_old_duration = $q_stream_duration = $q_duration;
								}
							}
						else {
							if(isset($the_event['slur'])) {
								if($the_event['slur'] == "start") $convert_measure[$score_part] .= " _legato_ ";
								else if($the_event['slur'] == "stop") $convert_measure[$score_part] .= " _nolegato_ ";
								}
							if(isset($the_event['sustain']) AND $accept_pedal[$part_index]) {
								// This is unlikely to happen: pedal command in upper notes of a chord
								if($the_event['sustain'] == "start") $convert_measure[$score_part] .= " _sustainstart_ ";
								else if($the_event['sustain'] == "stop") $convert_measure[$score_part] .= " _sustainstop_ ";
								else if($the_event['sustain'] == "stopstart") $convert_measure[$score_part] .= " _sustainstopstart_ ";
								}
							if(isset($the_event['sostenuto']) AND $accept_pedal[$part_index]) {
								// This is unlikely to happen: pedal command in upper notes of a chord
								if($the_event['sostenuto'] == "start") $convert_measure[$score_part] .= " _sostenutostart_ ";
								else if($the_event['sostenuto'] == "stop") $convert_measure[$score_part] .= " _sostenutostop_ ";
								else if($the_event['sostenuto'] == "stopstart") $convert_measure[$score_part] .= " _sostenutostopstart_ ";
								}
							if(isset($the_event['soft']) AND $accept_pedal[$part_index]) {
								// This is unlikely to happen: pedal command in upper notes of a chord
								if($the_event['soft'] == "start") $convert_measure[$score_part] .= " _softstart_ ";
								else if($the_event['soft'] == "stop") $convert_measure[$score_part] .= " _softstop_ ";
								else if($the_event['soft'] == "stopstart") $convert_measure[$score_part] .= " _softstopstart_ ";
								}
							$convert_measure[$score_part] .= $the_event['note'];
							if($the_event['note'] <> "-" AND $the_event['note'] <> '') {
								$empty_field[$i_field_of_part] = FALSE;
								$last_notes[] = $the_event['note']; // We collect all note names in this chord
								if(isset($breath_location[$i_breath])) {
									if($trace_breath) $report .= "@@@ in chord, breath_location[".$i_breath."] = ".$breath_location[$i_breath]." field = ".($i_field_of_measure + 1).", time_field = ".$p_time_field."/".$q_time_field.", stream_duration = ".$p_stream_duration."/".$q_stream_duration.", note “".$the_event['note']."”<br />";
									$add = add($p_time_field,$q_time_field,$the_event['p_dur'],$the_event['q_dur']);
									$add = add($add['p'],$add['q'],-$breath_location[$i_breath],1);
									if(($add['p'] * $add['q']) >=  0) {
										$convert_measure[$score_part] .= $breath_trace_tag.$breath_rest;
										if($trace_breath) $report .= "Breath in chord<br />";
										}
									}
								}
							$convert_measure[$score_part] .= ",";
							}
						}
					unset($the_event);
					
					// note 32
					$convert_measure[$score_part] = process_arpeggios($convert_measure[$score_part],$divisions[$score_part],$trace_ornamentations);
					if($stream_units > 0) {
						if($list_this) $report .= "Before last field of measure ".$i_measure.", time_field = ".$p_time_field."/".$q_time_field." stream_duration = ".$p_stream_duration."/".$q_stream_duration." stream = “".$stream."”<br />";
						if($test_musicxml)
							echo "Before last field of measure ".$i_measure.", time_field = ".$p_time_field."/".$q_time_field." stream_duration = ".$p_stream_duration."/".$q_stream_duration." stream = “".$stream."”<br />";
						if($breath_in_stream) {
							$add_breath_to_stream_duration = add_breath_to_stream_duration($p_stream_duration,$q_stream_duration,$divisions[$score_part],$breath_length,$stream,$stream_units);
							$fraction = $add_breath_to_stream_duration['fraction'];
							$stream = $add_breath_to_stream_duration['stream'];
							}
						else $fraction = $p_stream_duration."/".($q_stream_duration * $divisions[$score_part]);
						$breath_in_stream = FALSE;
						$simplify = simplify($fraction,$max_term_in_fraction);
						$fraction = $simplify['fraction'];
						if($simplify['q'] > 0) $n = $simplify['p'] / $simplify['q'];
						else $n = 0;
						if($stream_units <> $n) {
					//		if($list_this) $report .= "Grace stream = ".$stream." measure #".$i_measure." field #".($i_field_of_part + 1)."<br />";
							if((trim($stream) == "-" OR trim($stream) == "{-}") AND is_int($fraction) AND $fraction < 4) {
								// Short sequence of '-'
								$stream = '';
								for($i = 0; $i < $fraction; $i++) $stream .= "- ";
								$stream_units = $n = $fraction;
								}
							else {
								$convert_measure[$score_part] .= "{";
								$convert_measure[$score_part] .= $fraction.",";
								}
							}
						if($new_tempo > 0) {
							$stream = "||".$new_tempo."||".$stream;
							$new_tempo = 0;
							}
						$convert_measure[$score_part] .= $stream;
						if($stream_units <> $n) $convert_measure[$score_part] .= "}";
						$add = add($p_time_field,$q_time_field,$p_stream_duration,$q_stream_duration);
						$p_time_field = $add['p']; $q_time_field = $add['q'];
						$physical_time += $current_period * ($p_stream_duration/$q_stream_duration / $divisions[$score_part]);
						$stream = ''; $stream_units = 0; $p_stream_duration = 0; $q_stream_duration = 1;
						}
					
					if($breath) {
						if($trace_breath) $report .= "breath at end of field<br />";
						$convert_measure[$score_part] .= $breath_trace_tag.$breath_rest;
						$breath = FALSE;
						$i_breath = 0;
						}
					$convert_measure[$score_part] .= "§".$i_field_of_part."§,";
					$p_field_duration[$i_field_of_part] = $p_time_field;
					$q_field_duration[$i_field_of_part] = $q_time_field * $divisions[$score_part];
					$i_field_of_part++;
					$i_field_of_measure++;
					$empty_field[$i_field_of_part] = TRUE;
					$i_new_tempo = 0;
					$last_i_new_tempo[$i_field_of_part] = -1;
					if(count($the_measure) > 1) $convert_measure[$score_part] .= "}";
					$add = add($p_time_measure,$q_time_measure,(-$p_time_field),$q_time_field);
					if(($add['p'] * $add['q']) < 0) {
						$p_time_measure = $p_time_field;
						$q_time_measure = $q_time_field;
						}
					if($number_tempo_measure[$section][$i_measure] > 0) {
						$metronome_this_measure = round($sum_tempo_measure[$section][$i_measure] / $number_tempo_measure[$section][$i_measure]);
						$fraction = $metronome_this_measure."/60";
						$simplify = simplify($fraction,$max_term_in_fraction);
						$fraction = $simplify['fraction'];
						if($old_tempo == '') $old_tempo = $fraction;
						$current_tempo = $fraction;
						// if($list_this) $report .= "number_tempo_measure = ".$number_tempo_measure[$section][$i_measure]." metronome_this_measure = ".$metronome_this_measure." current_tempo = ".$current_tempo."<br />";
						}
					else if(isset($default_tempo[$section])) {
						// We must repeat tempo on each measure to play it separately
							if($super_trace) $report .= "Default_tempo[".$section."] = ".$default_tempo[$section]."<br />";
							$simplify = simplify($default_tempo[$section],$max_term_in_fraction);
							$metronome_this_measure = round($simplify['p'] * 60 / $simplify['q']);
							if($default_tempo[$section] <> "1") {
								$current_tempo = $default_tempo[$section];
								}
							}
						else {
							if($old_tempo == '') $old_tempo = 1;
							$simplify = simplify($old_tempo,$max_term_in_fraction);
							$metronome_this_measure = round($simplify['p'] * 60 / $simplify['q']);
							$current_tempo = $old_tempo;
							}
					// note 33
					$data .= "_tempo(TEMPO_THIS_MEASURE)";
					// note 34
					if(!$ignore_dynamics) { // Added by BB 2022-03-13
						if($number_volume_part[$section][$score_part] > 0) {
							$volume = round($sum_volume_part[$section][$score_part] / $number_volume_part[$section][$score_part]);
							if($volume > 127) $volume = 127;
							$mark = $factor_controls ? "VV" : ''; // See factor_controls()
							if($dynamic_control[$score_part] == "volume") $data .= " _volume(".$mark.$volume.")";
							else $data .= " _vel(".$mark.$volume.")"; 
							if(!isset($default_volume[$section][$score_part]))
								$default_volume[$section][$score_part] = $volume;
						//	if(!isset($old_volume[$score_part])) $old_volume[$score_part] = $volume;
							$old_volume[$score_part] = $volume; // Fixed by BB 2022-02-15
							}
						// 2026-11-13: a measure without dynamics took the first value of the section ($default_volume) instead of
						// the last value heard, e.g. 'p' again after a crescendo to 'ff'. It now takes the last value ($old_volume),
						// which is reset at the start of each repetition of the section - fixed by Claude
						else {
							// We must repeat volume on each measure to play it separately
							if(!isset($old_volume[$score_part])) $old_volume[$score_part] = 64;
							$mark = $factor_controls ? "VV" : '';
							if($dynamic_control[$score_part] == "volume") $data .= " _volume(".$mark.$old_volume[$score_part].")";
							else $data .= " _vel(".$mark.$old_volume[$score_part].")";
							}
						}
					if($test_musicxml)
						echo "End measure ".$i_measure." time_measure = ".$p_time_field."/".$q_time_field." tempo_this_measure = ".$sum_tempo_measure[$section][$i_measure]."/".$number_tempo_measure[$section][$i_measure]." default_tempo[section] = ".$default_tempo[$section]." implicit = ".(1 * $implicit[$section][$i_measure])." old_tempo = ".$old_tempo."<br /><br />";
					if($create_channels AND isset($midi_channel[$score_part])) $data .= " _chan(".$midi_channel[$score_part].")";
					if($reload_musicxml AND $number_parts > 1 ) {
						if($include_parts) $data .= " _part(".$i_part.") ";
						if($apply_rndtime[$i_part - 1]) $data .= " _rndtime(".$rndtime[$i_part - 1].") ";
						if($apply_rndvel[$i_part - 1]) $data .= " _rndvel(".$rndvel[$i_part - 1].") ";
						}
					$convert_measure[$score_part] = fix_alterations($convert_measure[$score_part]);
					// note 36
					// 2026-11-13: ornaments are realised for each part with its own key signature, before pedal commands are renamed.
					// They were realised for the whole score with the key of the last part - changed by Claude
					$convert_measure[$score_part] = process_ornamentation($convert_measure[$score_part],$current_fifths,$trace_ornamentations);
					// note 39
					$convert_measure[$score_part] = rename_pedals($convert_measure[$score_part],$part_index + 1);
					if($found_breath) { // Adjust the total duration of this measure
						$add = add($p_time_measure,$q_time_measure,$breath_length['p'] * $divisions[$score_part],$breath_length['q']);
						$p_time_measure = $add['p']; $q_time_measure = $add['q'];
						}
					$fraction = $p_time_measure."/".($q_time_measure * $divisions[$score_part]);
					$simplify = simplify($fraction,$max_term_in_fraction);
					$fraction = $simplify['fraction'];
					// 2026-11-13: option to keep the length of overfull measures. If this part is longer than its time signature
					// (plus fermata and breath extensions), its duration is set to the length of the measure, so that the fields
					// that are too long are played faster. The 2024 converter did this with a _tempo() (Watch What Happens) - added by Claude
					// note 32
					$compressed = FALSE;
					if($compress_overfull AND isset($time_beats[$score_part]) AND isset($time_beat_type[$score_part]) AND $time_beats[$score_part] > 0 AND $time_beat_type[$score_part] > 0) {
						$p_length = $time_beats[$score_part] * 4 * $divisions[$score_part]; // Divisions are per quarter note
						$q_length = $time_beat_type[$score_part];
						$add = add($p_length,$q_length,$p_fermata_total_duration[$i_measure][$score_part],$q_fermata_total_duration[$i_measure][$score_part]);
						$p_length = $add['p']; $q_length = $add['q'];
						if($found_breath) {
							$add = add($p_length,$q_length,$breath_length['p'] * $divisions[$score_part],$breath_length['q']);
							$p_length = $add['p']; $q_length = $add['q'];
							}
						$add = add($p_time_measure,$q_time_measure,-$p_length,$q_length);
						if(($add['p'] * $add['q']) > 0) {
							$compressed = TRUE;
							$simplify = simplify($p_length."/".($q_length * $divisions[$score_part]),$max_term_in_fraction);
							if($list_this OR $trace_tempo) $report .= "<span class=\"red-text\">Overfull</span> measure #".$i_measure." part ".$score_part.": ".$fraction." beats played in ".$simplify['fraction']." beats<br />";
							$fraction = $simplify['fraction'];
							$p_length_quarters = $p_length; $q_length_quarters = $q_length * $divisions[$score_part];
							}
						}
					$data .= "{".$fraction;
					$data .= ",".$convert_measure[$score_part];
					$data .= "}";
					$data .= ","; // This may be erased later if not followed with new field
					
					// note 32
					// Now we will normalize durations of fields
					$p_duration_this_measure = 0;
					$q_duration_this_measure = 1;
					for($j = 0; $j < $i_field_of_part; $j++) {
						// Calculate duration of the structure = max duration of one of its fields
						// (It includes fermata duration)
						if($empty_field[$j]) continue; // Only silence doesn't count
						$add = add($p_duration_this_measure,$q_duration_this_measure,-$p_field_duration[$j],$q_field_duration[$j]);
						if(($add['p'] * $add['q']) < 0) {
							$p_duration_this_measure = $p_field_duration[$j];
							$q_duration_this_measure = $q_field_duration[$j];
							}
						}
					if($compressed) { // Shorter fields are only filled up to the length of the measure
						$p_duration_this_measure = $p_length_quarters;
						$q_duration_this_measure = $q_length_quarters;
						}
					// Add missing rests to fill up gaps
					for($j = 0; $j < $i_field_of_part; $j++) {
						$add = add($p_duration_this_measure,$q_duration_this_measure,-$p_field_duration[$j],$q_field_duration[$j]);
						$p_gap = $add['p'];
						$q_gap = $add['q'];
						$p_duration = $p_gap * $divisions[$score_part];
						$q_duration = $q_gap;
						// if($list_this) $report .= "field #".($j + 1)." duration_this_measure = ".$p_duration_this_measure."/".$q_duration_this_measure." field_duration = ".$p_field_duration[$j]."/".$q_field_duration[$j]." duration of gap = ".$p_duration."/".$q_duration."<br />";
						$stream = '';
						if(($p_gap * $q_gap) > 0) {
							// Check whether changes of tempo occur during this additional rest
							$p_time_field = $p_field_duration[$j] * $divisions[$score_part];
							$q_time_field = $q_field_duration[$j];
							$i_new_tempo = $last_i_new_tempo[$j];
							while($i_new_tempo > 0) {
								$p_next_date_new_tempo = $p_last_next_date_new_tempo[$j];
								$q_next_date_new_tempo = $q_last_next_date_new_tempo[$j];
								$new_tempo = $value_new_tempo[$i_new_tempo];
								$fraction_date = $p_time_field."/".($q_time_field * $divisions[$score_part]);
								$simplify_date = simplify($fraction_date,$max_term_in_fraction);
								$fraction_date = $simplify_date['fraction'];
								// if($list_this) $report .= "i_new_tempo = ".$i_new_tempo." field #".($j + 1)." new_tempo = ".$new_tempo." next_date_new_tempo = ".$p_next_date_new_tempo."/".$q_next_date_new_tempo." date = ".$fraction_date." time_field = ".($p_time_field/$q_time_field)." duration = ".$p_duration."/".$q_duration.", gap = ".$p_gap."/".$q_gap." = ".$p_gap/$q_gap.", divisions = ".$divisions[$score_part]."<br />";
								if($j > 0 AND $p_next_date_new_tempo > 0) {
									$add = add($p_time_field,$q_time_field,$p_duration,$q_duration);
									$add = add($add['p'],$add['q'],-$p_next_date_new_tempo,$q_next_date_new_tempo);
									if(($add['p'] * $add['q']) >= 0) {
										// if($list_this) $report .= "remaining ".$add['p']."/".$add['q']."<br />";
										// if($list_this) $report .= "next_date_new_tempo = ".$p_next_date_new_tempo."/".$q_next_date_new_tempo." time_field = ".$p_time_field."/".$q_time_field." = ".$p_time_field/$q_time_field."<br />";
										$add = add($p_next_date_new_tempo,$q_next_date_new_tempo,-$p_time_field,$q_time_field);
										$p_initial_part = $add['p'];
										$q_initial_part = $add['q'];
										// if($list_this) $report .= "initial_part ".$p_initial_part."/".$q_initial_part."<br />";
										if($p_initial_part >= 0 OR (abs($p_initial_part / $q_initial_part / $divisions[$score_part]) < 0.05)) {
											// Create initial part of additional rest still at the old tempo
											$fraction = $p_initial_part."/".($q_initial_part * $divisions[$score_part]);
											$simplify = simplify($fraction,$max_term_in_fraction);
											$fraction = $simplify['fraction'];
											if($fraction <> 0) $stream .= " ".$fraction." ";
											// Reduce duration of rest by the initial part
											// if($list_this) $report .= " initial_part = ".$p_initial_part."/".$q_initial_part." gap = ".$p_gap."/".$q_gap."<br />";
											$add = add($p_gap * $divisions[$score_part],$q_gap,-$p_initial_part,$q_initial_part); // Fixed by BB 2022-01-29
											$p_duration = $p_gap = $add['p'];
											$q_duration = $add['q'];
											$q_gap = $q_duration * $divisions[$score_part]; // Fixed by BB 2022-01-29
											// Update time of field
											$add = add($p_time_field,$q_time_field,$p_initial_part,$q_initial_part);
											$p_time_field = $add['p'];
											$q_time_field = $add['q'];
											$physical_time += $current_period * ($p_initial_part/$q_initial_part / $divisions[$score_part]);
											// Update new_tempo
											$new_tempo = $value_new_tempo[$i_new_tempo];
											$i_new_tempo_mem = $i_new_tempo;
											$fraction = $p_next_date_new_tempo."/".($q_next_date_new_tempo * $divisions[$score_part]);
											$simplify = simplify($fraction,$max_term_in_fraction);
											$fraction_date_new_tempo = $simplify['fraction'];
											$i_new_tempo++;
											if(isset($p_date_new_tempo[$i_new_tempo])) {
												$p_next_date_new_tempo = $p_date_new_tempo[$i_new_tempo];
												$q_next_date_new_tempo = $q_date_new_tempo[$i_new_tempo];
												$last_i_new_tempo[$j] = $i_new_tempo;
												}
											else $i_new_tempo = -1;
											$stream .= " ||".$new_tempo."|| ";
											if($list_this OR $trace_tempo) $report .= "<span class=\"red-text\">mm</span> Measure #".$i_measure." part [".$score_part."] field #".($j + 1)." metronome set to <span class=\"green-text\">".$new_tempo."</span> (".$i_new_tempo_mem."th value) during additional rest at date ".$fraction_date_new_tempo." beat(s)<br />";
											$final_metronome = $new_tempo;
											$new_tempo = 0;
											}
										else break;
										}
									else break;
									}
								else break;
								}
							$fraction = $fraction_mem = $p_gap."/".$q_gap;
							$simplify = simplify($fraction,$max_term_in_fraction);
							$fraction = $simplify['fraction'];
							$data = str_replace("§".$j."§","§".$j."§ ".$stream.$fraction,$data);
							$p_field_duration[$j] = $p_duration_this_measure;
							$q_field_duration[$j] = $q_duration_this_measure;
							if($list_this OR $trace_tempo) $report .= "<span class=\"turquoise-text\">+rest </span> Measure #".$i_measure." part ".$score_part." field #".($j + 1)." added rest = ".$fraction." beat(s) (".$fraction_mem.")<br />";
							}
						}
					
					if($list_this) $report .= "+ measure #".$i_measure." field #".$i_field_of_part." : physical time = ".round($physical_time,2)."s";
					if($empty_field[$i_field_of_part - 1] AND $list_this) $report .= " (only silence)";
					if($list_this) $report .= "<br />";
					if(!$empty_field[$i_field_of_part - 1] AND $physical_time > $max_physical_time)
						$max_physical_time = $physical_time;
					
					if($metronome_this_measure == 0 OR abs(($metronome_this_measure - $final_metronome) / $metronome_this_measure) > 0.4) $warning = TRUE;
					else $warning = FALSE;
					$warning = FALSE; // Fixed by BB 2022-02-14
					if($warning AND $list_this) $report .= "<font color=\"red\">";
			//		if($list_this) $report .= "➡ Measure #".$i_measure." part [".$score_part."] physical time = ".round($max_physical_time,2)."s, average metronome of this measure = ".$metronome_this_measure.", final metronome = <span class=\"green-text\">".$final_metronome."</span><br />";
					if($list_this OR $trace_tempo) $report .= "➡ Measure #".$i_measure." part [".$score_part."] physical time = ".round($max_physical_time,2)."s, final metronome = <span class=\"green-text\">".$final_metronome."</span><br />";
					if($warning AND $list_this) $report .= "</font>";
					if($final_metronome > 0) $metronome_this_measure = $final_metronome;
					$physical_time = $max_physical_time = 0.;
					$fraction = $metronome_this_measure."/60";
					$simplify = simplify($fraction,$max_term_in_fraction);
					$fraction = $simplify['fraction'];
					$current_tempo = $fraction;
					if($factor_controls) $data = str_replace("TEMPO_THIS_MEASURE","MM".$metronome_this_measure,$data); // See factor_controls()
					else if($fraction <> "1") $data = str_replace("TEMPO_THIS_MEASURE",$fraction,$data);
					else $data = str_replace("_tempo(TEMPO_THIS_MEASURE)",'',$data);
					
					// note 33
					// Calculate relative tempo() values inside this measure
					$start_search = 0;
					$p_metronome_this_measure = $metronome_this_measure;
					$q_metronome_this_measure = 1;
					while(is_integer($pos1=strpos($data,"||",$start_search))) {
						if(!is_integer($pos2=strpos($data,"||",$pos1 + 3))) break;
						// Metronome value found on the non-printable score
						$this_metronome = substr($data,$pos1 + 2,$pos2 - $pos1 - 2);
						$p_this_tempo = $this_metronome * $q_metronome_this_measure;
						$q_this_tempo = $p_metronome_this_measure;
						$fraction = $p_this_tempo."/".$q_this_tempo;
						$simplify = simplify($fraction,$max_term_in_fraction);
						$fraction = $simplify['fraction'];
						$d1 = substr($data,0,$pos1);
						$d2 = substr($data,$pos1,strlen($data) - $pos1);
						$this_tempo = "_tempo(".$fraction.") ";
						if($fraction <> "1") $this_tempo = "_tempo(".$fraction.") ";
						else $this_tempo = '';
						$data = $d1.$this_tempo.$d2;
						$start_search = $pos2 + strlen($this_tempo) + 2;
				//		$default_tempo[$section] = $fraction; // Fixed by BB 2022-02-14
						if($super_trace) $report .= ">> metronome_this_measure = ".$metronome_this_measure.", this_metronome = ".$this_metronome.", measure #".$i_measure.", default_tempo[".$section."] = ".$default_tempo[$section]."<br />"; 
						}
					$data = preg_replace("/\|\|[0-9]+\|\|/u",'',$data); // Tempo markers
					}
				$data = preg_replace("/§[0-9]+§/u",'',$data); // Field markers
				$data .= "} ";
				unset($the_part);
				$new_tempo = 0;
				}
			unset($the_measure);
			}
		}
	unset($the_section);
	if(isset($score_part) AND isset($fifths[$score_part])) $current_fifths = $fifths[$score_part];
	else $current_fifths = 0;
	// if(MB_CONVERT_OK) $data = mb_convert_encoding($data,'UTF-8','UTF-8');
	$convert_score['data'] = $data;
	$convert_score['metronome_min'] = $metronome_min;
	$convert_score['metronome_max'] = $metronome_max;
	if($number_metronome > 0)
		$metronome_average = round($sum_metronome / $number_metronome);
	else $metronome_average = 0;
	$convert_score['metronome_average'] = $metronome_average;
	if($list_corrections OR $trace_measures OR $trace_tempo) $convert_score['report'] = $report;
	else $convert_score['report'] = '';
	if($number_metronome_markers > 0)
		echo "<p><span class=\"red-text\">➡</span> ".$number_metronome_markers." metronome markers have been found inside measures of this score</p>";
	else
		echo "<p><span class=\"red-text\">➡</span> No metronome marker has been found inside measures of this score</p>";
	return $convert_score;
	}

// note 25
function add_note($stream,$i_measure,$the_event,$long_ornamentation,$approach_ornamentation,$diatonic_scale_string,$ok_pedal,$last_notes) {
	if(isset($the_event['ornament']) OR isset($the_event['turn'])) {
		if($the_event['chromatic']) $mode = "chromatic";
		else $mode = '';
		if(isset($the_event['turn'])) {
			$turn_beats = $the_event['turn-beats'];
			$turn = "turn"."=".$turn_beats;
			if(!isset($the_event['ornament'])) $the_event['ornament'] = "upper_mordent";
			}
		else $turn = '';
		// $approach_ornamentation is not taken into account because it should be "above" for upper mordent and "below" for lower mordent
		if($the_event['ornament'] == "upper_mordent")
			$stream .= " ornament(".$diatonic_scale_string."_".$i_measure."_upper,".$mode.",".$turn.",".$long_ornamentation."|";
		if($the_event['ornament'] == "lower_mordent")
			$stream .= " ornament(".$diatonic_scale_string."_".$i_measure."_lower,".$mode.",".$turn.",".$long_ornamentation."|";
		if($the_event['ornament'] == "trill") {
			$direction = "upper";
			$this_note = str_replace("&",'',$the_event['note']);
		//	echo "measure #".$i_measure." this_note = ".$this_note."<br />";
			for($i = 0; $i < count($last_notes); $i++) {
				$this_last_note = str_replace("&",'',$last_notes[$i]);
		//		echo "• ".$this_last_note."<br />";
				if($this_last_note == $this_note) $direction = "lower";
				// Trill will start on lower movement if preceding note is identical
				}
		//	$stream .= " ornament(".$diatonic_scale_string."_".$i_measure."_".$direction."trill,".$mode.",,".$the_event['trill-beats']."|";
			$stream .= " ornament(".$diatonic_scale_string."_".$i_measure."_".$direction."trill,".$mode.",".$the_event['trill-beats']."|";
			// 2026-09-10
			}
		}
	if(isset($the_event['slur'])) {
		if($the_event['slur'] == "start") $stream .= " _legato_ ";
		else if($the_event['slur'] == "stop") $stream .= " _nolegato_ ";
		}
	if(isset($the_event['sustain']) AND $ok_pedal) {
		if($the_event['sustain'] == "start") $stream .= " _sustainstart_ ";
		else if($the_event['sustain'] == "stop") $stream .= " _sustainstop_ ";
		else if($the_event['sustain'] == "stopstart") $stream .= " _sustainstopstart_ ";
		}
	if(isset($the_event['sostenuto']) AND $ok_pedal) {
		if($the_event['sostenuto'] == "start") $stream .= " _sostenutostart_ ";
		else if($the_event['sostenuto'] == "stop") $stream .= " _sostenutostop_ ";
		else if($the_event['sostenuto'] == "stopstart") $stream .= " _sostenutostopstart_ ";
		}
	if(isset($the_event['soft']) AND $ok_pedal) {
		if($the_event['soft'] == "start") $stream .= " _softstart_ ";
		else if($the_event['soft'] == "stop") $stream .= " _softstop_ ";
		else if($the_event['soft'] == "stopstart") $stream .= " _softstopstart_ ";
		}

	if(isset($the_event['staccato'])) {
		if($the_event['staccato'] == 1) $stream .= "{1,".$the_event['note']." -}";
		else if($the_event['staccato'] == 2) $stream .= "{1,".$the_event['note']." - - -}"; // staccatissimo
		else $stream .= $the_event['note'];
		}
	else $stream .= $the_event['note'];
	if(isset($the_event['ornament'])) $stream .= ") ";
	else $stream .= " ";
	return $stream;
	}

// note 37
function diatonic_scale($fifths) {
	// Construct diatonic scale with its alterations according to fifths
	global $notes_diesis,$notes_bemol,$standard_diatonic_scale;
	$diatonic_scale = array(0,2,4,5,7,9,11);
	if($fifths <> 0) {
		if($fifths > 0) $scale_pos = 3; // Start with F
		else $scale_pos = 6; // Start with B
		for($i = 0; $i < abs($fifths); $i++) {
			if($fifths > 0) { // diesis
				$diatonic_scale[$scale_pos]++;
				$scale_pos += 4;
				}
			else { // bemol
				$diatonic_scale[$scale_pos]--;
				$scale_pos += 3;
				}
			if($scale_pos > 6) $scale_pos -= 7;
			}
		}
	else $diatonic_scale = $standard_diatonic_scale;
	return $diatonic_scale;
	}

// note 37
function adjust_scale($diatonic_scale,$altered_diatonic_scale,$note) {
	global $notes_diesis,$notes_bemol,$standard_diatonic_scale;
	$note_class = preg_replace("/(.+)[0-9]+/u","$1",$note);
	for($pitch_class = 0; $pitch_class < 12; $pitch_class++) {
		if($notes_diesis[$pitch_class] == $note_class) {
			$alteration = "diesis";
			$unaltered_pitch_class = $pitch_class - 1;
			break;
			}
		if($notes_bemol[$pitch_class] == $note_class) {
			$alteration = "bemol";
			$unaltered_pitch_class = $pitch_class + 1;
			break;
			}
		}
	if($pitch_class < 12) {
		for($i = 0; $i < count($altered_diatonic_scale); $i++) {
			if($altered_diatonic_scale[$i] == $pitch_class) return $altered_diatonic_scale;
			}
		for($i = 0; $i < count($diatonic_scale); $i++) {
			if($diatonic_scale[$i] == $pitch_class) {
				$altered_diatonic_scale[$i] = $diatonic_scale[$i];
				return $altered_diatonic_scale;
				}
			}
		for($i = 0; $i < count($standard_diatonic_scale); $i++) {
			if($standard_diatonic_scale[$i] == $pitch_class) {
				$altered_diatonic_scale[$i] = $standard_diatonic_scale[$i];
				return $altered_diatonic_scale;
				}
			}
		}
	return $altered_diatonic_scale;
	}

// note 36
// note 30
function grace_chords($text,$p_duration,$q_duration,$divisions,$grace_ratio) {
	// 2026-11-13: grace notes in a chord get the duration "FRACTION_0" until the next note or chord of duration $p/$q
	// is known. Each grace chord takes 1/(2 * $grace_ratio) of that duration, and no more than half of it in total.
	// This duration is now deducted from the next note or chord. Before, it was added to the field, which became
	// longer than the measure - fixed by Claude
	global $max_term_in_fraction;
	$n = substr_count($text,"FRACTION_0");
	$p_grace = $p_duration;
	$q_grace = $q_duration * 2 * $grace_ratio;
	if(($n * $p_grace / $q_grace) > ($p_duration / $q_duration / 2)) {
		$p_grace = $p_duration;
		$q_grace = $q_duration * 2 * $n;
		}
	$simplify = simplify($p_grace."/".($q_grace * $divisions),$max_term_in_fraction);
	$result['text'] = str_replace("FRACTION_0",$simplify['fraction'],$text);
	$add = add($p_duration,$q_duration,- $n * $p_grace,$q_grace);
	$result['p'] = $add['p']; $result['q'] = $add['q'];
	$add = add(0,1,$n * $p_grace,$q_grace); // Total duration of the grace chords, to be added to the date of the field
	$result['p_grace'] = $add['p']; $result['q_grace'] = $add['q'];
	return $result;
	}

// note 39
function rename_pedals($text,$n) {
	// Pedal placeholders written by add_note() become commands of part $n, which data.php converts to _switchon() and _switchoff()
	$text = str_replace("_sustainstart_","_switch_on_sustain_part(".$n.") ",$text);
	$text = str_replace("_sustainstop_","_switch_off_sustain_part(".$n.") ",$text);
	$text = str_replace("_sustainstopstart_","_switch_off_sustain_part(".$n.") _switch_on_sustain_part(".$n.") ",$text);
	$text = str_replace("_sostenutostart_","_switch_on_sostenuto_part(".$n.") ",$text);
	$text = str_replace("_sostenutostop_","_switch_off_sostenuto_part(".$n.") ",$text);
	$text = str_replace("_sostenutostopstart_","_switch_off_sostenuto_part(".$n.") _switch_on_sostenuto_part(".$n.") ",$text);
	$text = str_replace("_softstart_","_switch_on_soft_part(".$n.") ",$text);
	$text = str_replace("_softstop_","_switch_off_soft_part(".$n.") ",$text);
	$text = str_replace("_softstopstart_","_switch_off_soft_part(".$n.") _switch_on_soft_part(".$n.") ",$text);
	return $text;
	}

function process_ornamentation($data,$fifths,$trace_ornamentations) {
	global $notes_diesis,$notes_bemol;
//	return $data;
	$start_search = 0;
	$tag = "ornament(";
	$tag_length = strlen($tag);
	while(is_integer($pos1=strpos($data,$tag,$start_search))) {
		if(!is_integer($pos2=strpos($data,")",$pos1 + $tag_length))) break;
		$old_expression = substr($data,$pos1 + $tag_length,$pos2 - $pos1 - $tag_length);
		$table = explode("_",$old_expression);
		$altered_diatonic_scale_string = $table[0];
		$i_measure = $table[1];
	//	$altered_diatonic_scale_string = trim(preg_replace("/(.+)\s.+/u","$1",$old_expression));
		if($trace_ornamentations) echo "Altered diatonic scale = (".$altered_diatonic_scale_string.") measure #".$i_measure."<br />";
		$diatonic_scale = explode(',',$altered_diatonic_scale_string);
	//	if($trace_ornamentations) echo $fifths." fifths, expression = “".$old_expression."”<br />";
		$note = trim(preg_replace("/.+\|(.+)/u","$1",$old_expression));
		if(is_integer(strpos($old_expression,"&"))) $link = "&";
		else $link = '';
		if(is_integer(strpos($old_expression,"upper"))) $direction = "up";
		else $direction = "down";
		$turn = is_integer(strpos($old_expression,"turn"));
		$chromatic = is_integer(strpos($old_expression,"chromatic"));
		$name_ornament = "Mordent ".$direction;
		$turn_beats = 0;
		if($turn) {
			$turn_beats = preg_replace("/.+turn=([0-9]+).+/u","$1",$old_expression);
			$name_ornament = "Turn ".$turn_beats." beats";
			}
		$trill = is_integer(strpos($old_expression,"trill"));
		if($trill) {
			$trill_beats = round(preg_replace("/.+([0-9]+)\|.+/u","$1",$old_expression));
		//	$direction = "up";
			$name_ornament = "Trill";
			}
		else $trill_beats = 3;
		$long = is_integer(strpos($old_expression,"yes"));
		if($long) $name_ornament .= " long";
		else $name_ornament .= " short";
		$new_expression = ornament($note,$long,$link,$diatonic_scale,$direction,$fifths,$trill,$trill_beats,$turn,$turn_beats,$chromatic,$trace_ornamentations);
		if($trace_ornamentations) {
			echo "<span class=\"green-text\">".$name_ornament."</span>";
			if($chromatic) echo " (chromatic)";
			echo " = ".$new_expression."<br /><br />";
			}
		$d1 = substr($data,0,$pos1);
		$d2 = substr($data,$pos2 + 1,strlen($data) - $pos2 - 1);
		$data = $d1.$new_expression.$d2;
		$start_search = $pos1 + strlen($new_expression);
		}
	return $data;
	}

// note 36
function ornament($note,$long,$link,$diatonic_scale,$direction,$fifths,$trill,$trill_beats,$turn,$turn_beats,$chromatic,$trace_ornamentations) {
	// Read https://bolprocessor.org/importing-musicxml/#ornaments
	global $notes_diesis,$notes_bemol;
	$legato = $nolegato = $sustainstart = $sustainstop = $sustainstopstart = $sostenutostart = $sostenutostop = $sostenutostopstart = $softstart = $softstop = $softstopstart = FALSE;
	if(is_integer(strpos($note,"_legato_"))) {
		$legato = TRUE;
		$note = trim(str_replace("_legato_",'',$note));
		}
	if(is_integer(strpos($note,"_nolegato_"))) {
		$nolegato = TRUE;
		$note = trim(str_replace("_nolegato_",'',$note));
		}
	if(is_integer(strpos($note,"_sustainstart_"))) {
		$sustainstart = TRUE;
		$note = trim(str_replace("_sustainstart_",'',$note));
		}
	if(is_integer(strpos($note,"_sustainstop_"))) {
		$sustainstop = TRUE;
		$note = trim(str_replace("_sustainstop_",'',$note));
		}
	if(is_integer(strpos($note,"_sustainstopstart_"))) {
		$sustainstop = TRUE;
		$note = trim(str_replace("_sustainstopstart_",'',$note));
		}
	if(is_integer(strpos($note,"_sostenutostart_"))) {
		$sostenutostart = TRUE;
		$note = trim(str_replace("_sostenutostart_",'',$note));
		}
	if(is_integer(strpos($note,"_sostenutostop_"))) {
		$sostenutostop = TRUE;
		$note = trim(str_replace("_sostenutostop_",'',$note));
		}
	if(is_integer(strpos($note,"_sostenutostopstart_"))) {
		$sostenutostop = TRUE;
		$note = trim(str_replace("_sostenutostopstart_",'',$note));
		}
	if(is_integer(strpos($note,"_softstart_"))) {
		$softstart = TRUE;
		$note = trim(str_replace("_softstart_",'',$note));
		}
	if(is_integer(strpos($note,"_softstop_"))) {
		$softstop = TRUE;
		$note = trim(str_replace("_softstop_",'',$note));
		}
	if(is_integer(strpos($note,"_softstopstart_"))) {
		$softstop = TRUE;
		$note = trim(str_replace("_softstopstart_",'',$note));
		}

	// 2026-11-13: $link was "&" whenever the note was tied, and was appended to the end of the expression. A note ending
	// a tie (&D5) then became the start of a tie (D5&). Both sides of the tie are now kept in their place:
	// $tie_stop puts '&' before the first note of the expression if it is the main note, $tie_start puts it after the
	// last one, which is always the main note - fixed by Claude
	$tie_stop = (substr($note,0,1) == '&');
	$tie_start = (substr($note,-1) == '&');
	$stop = $tie_stop ? '&' : '';
	$start = $tie_start ? '&' : '';
	$note = str_replace('&','',$note);
	$alt_note = $note2 = '';
	$note_class = preg_replace("/(.+)[0-9]+/u","$1",$note);
	for($pitch_class = 0; $pitch_class < 12; $pitch_class++) {
		if($notes_diesis[$pitch_class] == $note_class OR $notes_bemol[$pitch_class] == $note_class) break;
		}
	if($pitch_class > 12) {
		echo "<span class=\"red-text\">➡</span> Incorrect pitch class for ".$note." in mordent ".$direction."<br />";
		$note2 = "???";
		}
	$octave = preg_replace("/.+([0-9]+)/u","$1",$note);
	if($trace_ornamentations) {
		echo "Note = ".$note;
		if($link) echo "&";
		echo " pitch_class = ".$pitch_class."<br />";
		}
	if($chromatic) {
		$lower_pitch_class = $pitch_class - 1;
		if($lower_pitch_class < 0) {
			$lower_pitch_class += 12; $octave--;
			}
		$alt_note = $notes_bemol[$lower_pitch_class];
		$note_down = $alt_note.$octave;
		if($alt_note <> '' AND $pitch_class == $lower_pitch_class) echo "<span class=\"red-text\">➡</span> Error pitch class ".$pitch_class." not changed in ".$expression."<br />";
		$octave = preg_replace("/.+([0-9]+)/u","$1",$note);
		$higher_pitch_class = $pitch_class + 1;
		if($higher_pitch_class > 11) {
			$higher_pitch_class -= 12; $octave++;
			}
		$alt_note = $notes_diesis[$higher_pitch_class];
		$note_up = $alt_note.$octave;
		if($alt_note <> '' AND $pitch_class == $higher_pitch_class) echo "<span class=\"red-text\">➡</span> Error pitch class ".$pitch_class." not changed in ".$expression."<br />";
		if($note2 <> "???") $note2 = $alt_note.$octave;
		}
	else {
		if($direction == "down" OR $turn) {
			$lower_pitch_class = $pitch_class - 1;
			if($lower_pitch_class < $diatonic_scale[0]) {
				$lower_pitch_class = $diatonic_scale[6]; $octave--;
				}
			if($trace_ornamentations) echo "lower_pitch_class = ".$lower_pitch_class."<br />";
			for($i = count($diatonic_scale) - 1; $i >= 0; $i--) {
				if($diatonic_scale[$i] <= $lower_pitch_class) {
					if($fifths >= 0) $alt_note = $notes_diesis[$diatonic_scale[$i]];
					else $alt_note = $notes_bemol[$diatonic_scale[$i]];
					if($turn) $note_down = $alt_note.$octave;
					break;
					}
				}
			if($note2 <> "???") $note2 = $alt_note.$octave;
			}
		if($alt_note <> '' AND $pitch_class == $diatonic_scale[$i]) echo "<span class=\"red-text\">➡</span> Error pitch class ".$pitch_class." not changed in ".$expression."<br />";

		if (preg_match('/(\d+)(?!.*\d)/u', $note, $matches))
			$octave = (int)$matches[1]; // 2026-09-01
		else $octave = null;  // no octave found
		if(!is_integer($octave)) {
			echo "@note = ".$note."<br />";
			echo "@octave = “".$octave."”<br />";
			}
		if($direction == "up" OR $turn OR $trill) {
			$higher_pitch_class = $pitch_class + 1;
			if($higher_pitch_class > $diatonic_scale[6]) {
				$higher_pitch_class = 0; $octave++;
				}
			if($trace_ornamentations) echo "higher_pitch_class = ".$higher_pitch_class."<br />";
			for($i = 0; $i < count($diatonic_scale); $i++) {
				if($diatonic_scale[$i] >= $higher_pitch_class) {
					if($fifths >= 0) $alt_note = $notes_diesis[$diatonic_scale[$i]];
					else $alt_note = $notes_bemol[$diatonic_scale[$i]];
					if($turn) $note_up = $alt_note.$octave;
					break;
					}
				}
			if($note2 <> "???") $note2 = $alt_note.$octave;
			}
		if($alt_note <> '' AND $pitch_class == $diatonic_scale[$i]) echo "<span class=\"red-text\">➡</span> Error pitch class ".$pitch_class." not changed in ".$expression."<br />";
		}
	if($turn) {
		// https://en.wikipedia.org/wiki/Ornament_(music)#Turn
		// https://www.w3.org/2021/06/musicxml40/musicxml-reference/elements/turn/
		// turn beats = the number of distinct notes during playback, counting the starting note but not the two-note turn. It is 4 if not specified.
		if($long) $dur = 2 + ($turn_beats - 4);
		else $dur = 1 + ($turn_beats - 4);
		if($direction == "up") {
			$expression = "{1,".$stop.$note."{".$dur.",".$note_up." ".$note." ".$note_down;
			$next_step = +1;
			}
		else {
			$expression = "{1,".$stop.$note."{".$dur.",".$note_down." ".$note." ".$note_up;
			$next_step = -1;
			}
		for($i = 4; $i < $turn_beats; $i++) {
			if($next_step > 0)
				$expression .= " ".$note." ".$note_up;
			else $expression .= " ".$note." ".$note_down;
			$next_step = - $next_step;
			}
		if($long) {
			$expression .= "} ".$note.$start;
			}
		else $expression .= "} ".$note.$start."_";
		$expression .= "}";
		}
	else if($trill) {
		// https://en.wikipedia.org/wiki/Trill_(music)
		// https://www.w3.org/2021/06/musicxml40/musicxml-reference/elements/trill-mark/
		// trill beats = the number of distinct notes during playback, counting the starting note but not the two-note turn. It is 3 if not specified.
		// A trill on a note ending a tie starts on the main note, which is joined to the tied note, so it is not repeated
		if($tie_stop OR (!$tie_start AND $direction == "up")) $trill_step = $note." ".$note2;
		else {
			$trill_step = $note2." ".$note;
	//		if($direction <> "up") echo "=> trill down on ".$note."<br /><br />";
			}
		$expression = "{1,".$stop.$trill_step;
		for($i = 0; $i < ($trill_beats - 1); $i++) $expression .= " ".$trill_step;
		if($tie_stop AND $tie_start) $expression .= " ".$note; // The tie must start on the main note
		$expression .= $start."}";
		}
	else { // Mordent
		// https://en.wikipedia.org/wiki/Mordent
		// https://www.w3.org/2021/06/musicxml40/musicxml-reference/elements/inverted-mordent/
		// https://www.w3.org/2021/06/musicxml40/musicxml-reference/elements/mordent/
		// https://bolprocessor.org/importing-musicxml/#mordents
		// A long mordent starts on the auxiliary note, so the end of a tie cannot be kept
		if($long)
			$expression = "{1/4,".$note2." ".$note." ".$note2."}{3/4,".$note.$start."}";
		else
			$expression = "{1/8,".$stop.$note." ".$note2."}{7/8,".$note.$start."}";
		}
	if($legato) $expression = " _legato_ ".$expression;
	if($nolegato) $expression = " _nolegato_ ".$expression;
	if($sustainstart) $expression = " _sustainstart_ ".$expression;
	if($sustainstop) $expression = " _sustainstop_ ".$expression;
	if($sustainstopstart) $expression = " _sustainstopstart_ ".$expression;
	if($sostenutostart) $expression = " _sostenutostart_ ".$expression;
	if($sostenutostop) $expression = " _sostenutostop_ ".$expression;
	if($sostenutostopstart) $expression = " _sostenutostopstart_ ".$expression;
	if($softstart) $expression = " _softstart_ ".$expression;
	if($softstop) $expression = " _softstop_ ".$expression;
	if($softstopstart) $expression = " _softstopstart_ ".$expression;
	return $expression;
	}

// note 38
function process_arpeggios($data,$score_divisions,$trace_ornamentations) {
	global $max_term_in_fraction;
//	return $data;
	$start_search = 0;
	$min_divisions = round($score_divisions / 20);
	if($min_divisions == 0) $min_divisions = 1;
	while(is_integer($pos1=strpos($data,"arpeggio",$start_search))) {
		if(!is_integer($pos2=strpos($data,"}",$pos1 + 8))) break;
		$old_expression = substr($data,$pos1 + 8,$pos2 - $pos1 - 7);
		$old_expression = str_replace(",}","}",$old_expression); // Not necessary but looks nicer when tracing
		$i_measure = preg_replace("/\(([^\)]+)\).+/u","$1",$old_expression); // Beware that i_measure might not be a number!
	//	echo "old_expression = ".$old_expression." i_measure = ".$i_measure."<br />";
		$old_expression = str_replace("(".$i_measure.")",'',$old_expression);
		$old_length = strlen($old_expression);
		$old_expression = str_replace(' ','',$old_expression);
		$no_digit = FALSE;
		$table = explode(',',$old_expression);
		if(!ctype_digit($table[0][1])) {
			$p_duration = $q_duration = 1;
			$no_digit = TRUE;
			}
		else {
			$duration = str_replace('{','',$table[0]);
			$table2 = explode('/',$duration);
			$p_duration = $table2[0];
			if(isset($table2[1])) $q_duration = $table2[1];
			else $q_duration = 1;
			}
		$divisions = $score_divisions * $p_duration / $q_duration;
		$divisions1 = $min_divisions * (count($table) - 1);
		$max_divisions = round($divisions / 2);
		if($max_divisions == 0) $max_divisions = 1;
		if($divisions1 > $max_divisions) $divisions1 = $max_divisions;
		$divisions2 = $divisions - $divisions1;
	//	echo $p_duration."/".$q_duration." divisions = ".$divisions." divisions1 = ".$divisions1." divisions2 = ".$divisions2." ".$old_expression."<br />";
		$new_expression1 = $new_expression2 = "{";
		$fraction = $divisions1."/".$score_divisions;
		$simplify = simplify($fraction,$max_term_in_fraction);
		$fraction = $simplify['fraction'];
		$new_expression1 .= $fraction.',';
		$fraction = $divisions2."/".$score_divisions;
		$simplify = simplify($fraction,$max_term_in_fraction);
		$fraction = $simplify['fraction'];
		$new_expression2 .= $fraction.',';
		for($i = 0; $i < count($table); $i++) { // Fixed by BB 2022-02-10
			if(!$no_digit AND $i == 0) continue;
			$note = str_replace('{','',$table[$i]);
			$note = str_replace('}','',$note);
			// echo $note."<br />"; 
			$tied = "no";
			if(is_integer($pos=strpos($note,'&'))) {
				if($pos == 0) $tied = "before";
				else $tied = "after";
				if(substr_count($note,'&') > 1) $tied = "both";
				}
			$legato = is_integer(strpos($note,"_legato_"));
			$nolegato = is_integer(strpos($note,"_nolegato_"));
			$sustainstart = is_integer(strpos($note,"_sustainstart_"));
			$sustainstop = is_integer(strpos($note,"_sustainstop_"));
			$sustainstopstart = is_integer(strpos($note,"_sustainstopstart_"));
			$sostenutostart = is_integer(strpos($note,"_sostenutostart_"));
			$sostenutostop = is_integer(strpos($note,"_sostenutostop_"));
			$sostenutostopstart = is_integer(strpos($note,"_sostenutostopstart_"));
			$softstart = is_integer(strpos($note,"_softstart_"));
			$softstop = is_integer(strpos($note,"_softstop_"));
			$softstopstart = is_integer(strpos($note,"_softstopstart_"));
			$note = trim(str_replace("_legato_",'',$note));
			$note = trim(str_replace("_nolegato_",'',$note));
			$note = trim(str_replace("_sustainstart_",'',$note));
			$note = trim(str_replace("_sustainstop_",'',$note));
			$note = trim(str_replace("_sustainstopstart_",'',$note));
			$note = trim(str_replace("_sostenutostart_",'',$note));
			$note = trim(str_replace("_sostenutostop_",'',$note));
			$note = trim(str_replace("_sostenutostopstart_",'',$note));
			$note = trim(str_replace("_softstart_",'',$note));
			$note = trim(str_replace("_softstop_",'',$note));
			$note = trim(str_replace("_softstopstart_",'',$note));
			if($tied == "no") {
				$note1 =  $note."&";
				$note2 =  "&".$note;
				}
			else if($tied == "after") { 
				$note1 =  $note;
				$note2 =  "&".$note;
				}
			else if($tied == "before") { 
				$note1 =  $note."&";
				$note2 =  $note;
				}
			else if($tied == "both") { 
				$note1 =  $note;
				$note2 =  $note;
				}
			if($legato) $new_expression1 .= "_legato_ ";
			if($nolegato) $new_expression1 .= "_nolegato_ ";
			if($sustainstart) $new_expression1 .= "_sustainstart_ ";
			if($sustainstop) $new_expression1 .= "_sustainstop_ ";
			if($sustainstopstart) $new_expression1 .= "_sustainstopstart_ ";
			if($sostenutostart) $new_expression1 .= "_sostenutostart_ ";
			if($sostenutostop) $new_expression1 .= "_sostenutostop_ ";
			if($sostenutostopstart) $new_expression1 .= "_sostenutostopstart_ ";
			if($softstart) $new_expression1 .= "_softstart_ ";
			if($softstop) $new_expression1 .= "_softstop_ ";
			if($softstopstart) $new_expression1 .= "_softstopstart_ ";
			$new_expression1 .= $note1." ";
			$new_expression2 .= $note2.",";
			}
		$new_expression1 .= "}";
		$new_expression2 .= "}";
		$new_expression = str_replace(" }","}",$new_expression1.$new_expression2);
		$new_expression = str_replace(",}","}",$new_expression);
		if($trace_ornamentations) echo "<span class=\"green-text\">Arpeggio</span> = ".$new_expression." in measure #".$i_measure."<br /><br />";
		$d1 = substr($data,0,$pos1);
		$d2 = substr($data,$pos2 + 1,strlen($data) - $pos2 - 1);
		$data = $d1.$new_expression.$d2;
		$start_search = $pos1 + strlen($new_expression);
		}
	return $data;
	}
	
// note 35
function fix_alterations($text) {
	// 2026-11-13: B## and Cbb change octave: B##4 = C#5 and Cbb4 = Bb3. The octave was kept unchanged - fixed by Claude
	$text = preg_replace_callback("/B##([0-9]+)/u",function($m) { return "C#".($m[1] + 1); },$text);
	$text = preg_replace_callback("/Cbb([0-9]+)/u",function($m) { return "Bb".($m[1] - 1); },$text);
	$search = array("C##","D##","E##","F##","G##","A##","B##");
	$replace = array("D","E","F#","G","A","B","C#");
	$text = str_ireplace($search,$replace,$text);
	$search = array("Cbb","Dbb","Ebb","Fbb","Gbb","Abb","Bbb");
	$replace = array("Bb","C","D","Eb","F","G","A");
	$text = str_ireplace($search,$replace,$text);
	return $text;
	}

// note 19
function beat_divide($beat_unit) {
	$beat_divide['p'] = $beat_divide['q'] = 1;
	if(is_numeric($beat_unit)) {
		$beat_divide['p'] = 4;
		$beat_divide['q'] = $beat_unit;
		return $beat_divide;
		}
	$beat_unit_table = array("maxima","long","breve","whole","half","quarter","eighth","16th","32nd","64th","128th","256th","512th","1024th");
	for($i = 0; $i < 14; $i++) {
		if($beat_unit == $beat_unit_table[$i]) break;
		}
	if($i > 13) return $beat_divide;
	if($i > 4) {
		$beat_divide['q'] = pow(2,($i - 5)); // eighth -> 1/2
		$beat_divide['p'] = 1;
		}
	else {
		$beat_divide['p'] = pow(2,(5 - $i)); // half -> 2/1
		$beat_divide['q'] = 1;
		}
	return $beat_divide;
	}

// note 31
function add_breath_to_stream_duration($p,$q,$div,$breath_length,$stream,$stream_units) {
	global $trace_breath,$max_term_in_fraction;
	$add = add($p,$q,($breath_length['p'] * $div),$breath_length['q']);
	$p_new = $add['p']; $q_new = $add['q'];
	$result['fraction'] = $p_new."/".($q_new * $div);
	$p_ratio = $stream_units * $q; // This is the necessary increase of breath rest
	$q_ratio = $p;
	$p_new_breath = $breath_length['p'] * $div * $p_ratio;
	$q_new_breath = $breath_length['q'] * $q_ratio;
	$fraction = $p_new_breath."/".$q_new_breath;
//	echo $stream."<br />";
//	echo $stream_units." ".$p_ratio."/".$q_ratio." ".$fraction."<br /><br />";
	$simplify = simplify($fraction,$max_term_in_fraction);
	$new_rest = $simplify['fraction'];
	$result['stream'] = str_replace("_rest",$new_rest,$stream);
	return $result;
	}

// note 14
function exact_tuplet_duration($divisions,$type,$dots,$actual,$normal) {
	// 2026-11-12: exact duration (in divisions) of a note of graphic $type with $dots in a tuplet $actual:$normal
	// Returns ['p' => , 'q' => ] or NULL if the type is unknown - added by Claude
	$value_in_quarters = array("maxima" => array(32,1),"long" => array(16,1),"breve" => array(8,1),"whole" => array(4,1),"half" => array(2,1),"quarter" => array(1,1),"eighth" => array(1,2),"16th" => array(1,4),"32nd" => array(1,8),"64th" => array(1,16),"128th" => array(1,32),"256th" => array(1,64),"512th" => array(1,128),"1024th" => array(1,256));
	if(!isset($value_in_quarters[$type])) return NULL;
	$power = pow(2,$dots); // A note with n dots lasts (2^(n+1) - 1) / 2^n times its value
	$p = intval($divisions) * $value_in_quarters[$type][0] * $normal * (2 * $power - 1);
	$q = $value_in_quarters[$type][1] * $actual * $power;
	$g = intval(gcd($p,$q));
	if($g > 1) {
		$p = intdiv($p,$g); $q = intdiv($q,$g);
		}
	return array('p' => $p,'q' => $q);
	}

// note 7
function remove_hidden_notes($lines,$realised_ornaments) {
	// 2026-11-12: Removes hidden notes (print-object="no") from the lines of a measure in a part. Some editors (e.g. Finale)
	// export their playback realisation of trills, tremolos, etc. as hidden notes in an extra voice. Importing them
	// doubled the ornaments realised by the converter, and their durations (e.g. 115/512) created very long ratios in
	// the polymetric structure, which disturbed the timing of other parts (Beethoven's Grosse Fuge) - fixed by Claude
	// A voice containing only hidden notes is deleted with its <backup> and <forward>, and the next <backup> is adjusted.
	// In a voice with visible notes, a hidden note is replaced with a <forward> of the same duration, and consecutive
	// <forward> are merged. Returns ['lines' => ..., 'removed' => number of hidden notes].
	// 2026-11-13: the hidden notes are only removed if a visible note of the measure carries an ornament that the converter
	// realises itself ($realised_ornaments, e.g. "<trill-mark"). Otherwise they are the only realisation of something
	// the converter ignores, e.g. a tremolo or repeated notes written as an abbreviation (Beethoven's Grosse Fuge m.177,
	// Prelude to a Tragedy), and they are kept - fixed by Claude
	// Split the lines into segments: 'note', 'hidden', 'backup', 'forward', 'other'
	$segments = array();
	$jmax = count($lines);
	for($j = 0; $j < $jmax; $j++) {
		$line = $lines[$j];
		$type = '';
		if(is_integer(strpos($line,"<note ")) OR is_integer(strpos($line,"<note>"))) {
			$type = "note"; $end_tag = "</note>";
			if(is_integer(strpos($line,"print-object=\"no\""))) $type = "hidden";
			}
		else if(is_integer(strpos($line,"<backup>"))) {
			$type = "backup"; $end_tag = "</backup>";
			}
		else if(is_integer(strpos($line,"<forward>"))) {
			$type = "forward"; $end_tag = "</forward>";
			}
		if($type == '') {
			$segments[] = array('type' => "other",'lines' => array($line),'duration' => 0);
			continue;
			}
		$these_lines = array($line);
		while(!is_integer(strpos($line,$end_tag)) AND $j < ($jmax - 1)) {
			$j++; $line = $lines[$j];
			$these_lines[] = $line;
			}
		$text = implode("\n",$these_lines);
		$duration = 0;
		if(preg_match("/<duration>\s*([0-9.]+)\s*<\/duration>/u",$text,$m)) $duration = $m[1];
		if($type == "hidden" AND (is_integer(strpos($text,"<chord/>")) OR is_integer(strpos($text,"<grace")))) $duration = 0;
		$segments[] = array('type' => $type,'lines' => $these_lines,'duration' => $duration,'chord' => is_integer(strpos($text,"<chord/>")));
		}
	// Group the segments in voices: a new voice starts at each <backup>
	$voices = array(); $iv = 0; $removed = 0;
	$voices[$iv] = array();
	foreach($segments as $segment) {
		if($segment['type'] == "backup") $iv++;
		$voices[$iv][] = $segment;
		if($segment['type'] == "hidden") $removed++;
		}
	if($removed == 0) return array('lines' => $lines,'removed' => 0);
	$realised = FALSE;
	foreach($segments as $segment) {
		if($segment['type'] <> "note") continue;
		$text = implode("\n",$segment['lines']);
		foreach($realised_ornaments as $tag)
			if(is_integer(strpos($text,$tag))) {
				$realised = TRUE; break 2;
				}
		}
	if(!$realised) return array('lines' => $lines,'removed' => 0);
	$new_lines = array();
	$shift = 0; // Date in the original minus date in the new lines, caused by deleted voices, to be compensated by the next <backup>
	foreach($voices as $iv => $voice) {
		$visible = FALSE; $voice_advance = 0;
		foreach($voice as $segment) {
			if($segment['type'] == "note") $visible = TRUE;
			if($segment['type'] == "backup") $voice_advance -= $segment['duration'];
			if(($segment['type'] == "note" AND !$segment['chord']) OR $segment['type'] == "hidden" OR $segment['type'] == "forward")
				$voice_advance += $segment['duration'];
			}
		if(!$visible AND $iv > 0) {
			// Delete this voice, keeping only its other lines (directions, etc.)
			foreach($voice as $segment)
				if($segment['type'] == "other") foreach($segment['lines'] as $line) $new_lines[] = $line;
			$shift += $voice_advance;
			continue;
			}
		$forward = 0; // Pending duration of merged <forward>
		foreach($voice as $segment) {
			if($segment['type'] == "hidden" OR $segment['type'] == "forward") {
				$forward += $segment['duration'];
				continue;
				}
			if($segment['type'] == "other") {
				foreach($segment['lines'] as $line) $new_lines[] = $line;
				continue;
				}
			if($forward > 0) {
				$new_lines[] = "<forward>"; $new_lines[] = "<duration>".$forward."</duration>"; $new_lines[] = "</forward>";
				$forward = 0;
				}
			if($segment['type'] == "backup") {
				$new_backup = $segment['duration'] - $shift;
				$shift = 0;
				if($new_backup > 0) {
					$new_lines[] = "<backup>"; $new_lines[] = "<duration>".$new_backup."</duration>"; $new_lines[] = "</backup>";
					}
				else if($new_backup < 0) {
					$new_lines[] = "<forward>"; $new_lines[] = "<duration>".(- $new_backup)."</duration>"; $new_lines[] = "</forward>";
					}
				continue;
				}
			foreach($segment['lines'] as $line) $new_lines[] = $line;
			}
		if($forward > 0) { // Keep the trailing rest, otherwise the field of this voice would be stretched
			$new_lines[] = "<forward>"; $new_lines[] = "<duration>".$forward."</duration>"; $new_lines[] = "</forward>";
			}
		}
	return array('lines' => $new_lines,'removed' => $removed);
	}

function factor_controls($data,$found_metronome) {
	// 2027-01-02 The tempo and the velocity (or volume) repeated in every measure are written only once, on top of the score:
	// '_mm(100) _vel(64)' instead of '_tempo(5/3) _vel(64)' everywhere. The most frequent values are taken, and only the measures
	// (or parts) with other values keep theirs, the tempo being then relative to the new metronome.
	// convert_musicxml() has marked these values: '_tempo(MM100)', '_vel(VV64)', '_volume(VV64)'. Called after cleanup_score(),
	// which would otherwise delete the fields left without any control.
	// Returns 'data' and 'top', the controls to write on top of the score.
	global $max_term_in_fraction;
	$top = '';
	$main_metronome = 60;
	if(preg_match_all('/_tempo\(MM([0-9]+)\)/',$data,$m)) {
		$count = array_count_values($m[1]);
		arsort($count);
		$main_metronome = intval(array_key_first($count));
		if($main_metronome < 1) $main_metronome = 60;
		// A score without any tempo is played with the metronome of the project
		if($found_metronome OR count($count) > 1 OR $main_metronome <> 60) $top .= "_mm(".$main_metronome.") ";
		}
	$data = preg_replace_callback('/_tempo\(MM([0-9]+)\) ?/',function($m) use ($main_metronome,$max_term_in_fraction) {
		if($m[1] == $main_metronome) return '';
		$simplify = simplify($m[1]."/".$main_metronome,$max_term_in_fraction);
		return "_tempo(".$simplify['fraction'].") ";
		},$data);
	// A score using both velocity and volume (in different parts) keeps them in its measures, otherwise each would change the other parts
	$control = '';
	$found_velocity = is_integer(strpos($data,"_vel(VV"));
	$found_volume = is_integer(strpos($data,"_volume(VV"));
	if($found_velocity AND !$found_volume) $control = "_vel";
	if($found_volume AND !$found_velocity) $control = "_volume";
	if($control <> '') {
		preg_match_all('/'.$control.'\(VV([0-9]+)\)/',$data,$m);
		$count = array_count_values($m[1]);
		arsort($count);
		$main_value = array_key_first($count);
		$top .= $control."(".$main_value.") ";
		$data = preg_replace('/'.$control.'\(VV'.$main_value.'\) ?/','',$data);
		}
	$data = preg_replace('/(_vel|_volume)\(VV([0-9]+)\)/',"$1($2)",$data);
	$data = preg_replace('/\[—[^\]]*—\] *{ *} */u','',$data); // Empty measure at the beginning of a repetition
	$data = preg_replace('/{ *} */u','',$data);
	return array('data' => remove_double_braces($data),'top' => $top);
	}

function remove_double_braces($data) {
	// '{{9/2,A,B}}' --> '{9/2,A,B}', the outer braces having lost their controls
	$stack = $close = $remove = array();
	$length = strlen($data);
	for($i = 0; $i < $length; $i++) {
		if($data[$i] == '{') $stack[] = $i;
		else if($data[$i] == '}' AND count($stack) > 0) $close[array_pop($stack)] = $i;
		}
	foreach($close as $start => $end) {
		$next = $start + 1 + strspn($data,' ',$start + 1);
		if(!isset($close[$next])) continue;
		$after = $close[$next] + 1;
		if($after + strspn($data,' ',$after) == $end) $remove[$start] = $remove[$end] = TRUE;
		}
	$result = '';
	for($i = 0; $i < $length; $i++) if(!isset($remove[$i])) $result .= $data[$i];
	return $result;
	}

function mxl_score($file) {
	// 2027-01-02 Score of a compressed MusicXML file (.mxl): a zip file whose META-INF/container.xml names the score
	// (its first 'rootfile'). Returns 'score' (text) and 'error' ('' if none).
	$result = array('score' => '','error' => '');
	$names = @filesize($file) > 0 ? mxl_entry($file,'') : FALSE;
	if($names === FALSE) {
		$result['error'] = "is not a valid compressed MusicXML file (.mxl)!";
		return $result;
		}
	$root = '';
	$container = mxl_entry($file,"META-INF/container.xml");
	if(is_string($container) AND preg_match('/<rootfile\s[^>]*?full-path\s*=\s*(["\'])(.*?)\1/su',$container,$m))
		$root = html_entity_decode($m[2],ENT_QUOTES | ENT_XML1,'UTF-8');
	if($root == '' OR !in_array($root,$names)) {
		$root = '';
		foreach($names as $name) { // No usable container: take the first score
			if(strpos($name,"META-INF/") === 0 OR strpos($name,"__MACOSX/") === 0) continue;
			if(preg_match('/\.(xml|musicxml)$/i',$name)) {
				$root = $name;
				break;
				}
			}
		}
	if($root == '') {
		$result['error'] = "does not contain a MusicXML score!";
		return $result;
		}
	$score = mxl_entry($file,$root);
	if(is_string($score) AND MB_CONVERT_OK AND (substr($score,0,2) == "\xFE\xFF" OR substr($score,0,2) == "\xFF\xFE"))
		$score = mb_convert_encoding(substr($score,2),'UTF-8',(substr($score,0,2) == "\xFE\xFF") ? 'UTF-16BE' : 'UTF-16LE');
	if(!is_string($score)) $result['error'] = "cannot be decompressed, or its score is larger than ".MAXFILESIZE." bytes!";
	else if(!is_integer(strpos($score,"<score-"))) $result['error'] = "does not contain a MusicXML score!";
	else $result['score'] = $score;
	return $result;
	}

function mxl_entry($file,$entry) {
	// Content of an entry of a zip file, or the list of its entries if $entry is ''. FALSE if it can't be read.
	if(class_exists("ZipArchive")) {
		$zip = new ZipArchive();
		if($zip->open($file) !== TRUE) return FALSE;
		$result = FALSE;
		if($entry == '') {
			$result = array();
			for($i = 0; $i < $zip->numFiles; $i++) $result[] = $zip->getNameIndex($i);
			}
		else {
			$stat = $zip->statName($entry);
			if($stat !== FALSE AND $stat['size'] <= MAXFILESIZE) $result = $zip->getFromName($entry);
			}
		$zip->close();
		return $result;
		}
	// PHP without its zip extension (e.g. not enabled in XAMPP): read the central directory of the file
	$data = @file_get_contents($file);
	if($data === FALSE) return FALSE;
	$end = strrpos($data,"PK\x05\x06");
	if($end === FALSE OR strlen($data) < $end + 22) return FALSE;
	$directory = unpack("vcount/Vsize/Voffset",substr($data,$end + 10,10));
	$pos = $directory['offset'];
	$names = array();
	for($i = 0; $i < $directory['count']; $i++) {
		if(substr($data,$pos,4) <> "PK\x01\x02" OR strlen($data) < $pos + 46) return FALSE;
		$head = unpack("vmethod/x8/Vcompressed/Vsize/vname/vextra/vcomment/x8/Voffset",substr($data,$pos + 10,36));
		$name = substr($data,$pos + 46,$head['name']);
		if($entry == '') $names[] = $name;
		else if($name == $entry) {
			if($head['size'] > MAXFILESIZE OR strlen($data) < $head['offset'] + 30) return FALSE;
			$local = unpack("vname/vextra",substr($data,$head['offset'] + 26,4));
			$content = substr($data,$head['offset'] + 30 + $local['name'] + $local['extra'],$head['compressed']);
			if($head['method'] == 8) $content = function_exists("gzinflate") ? @gzinflate($content,MAXFILESIZE) : FALSE;
			else if($head['method'] <> 0) return FALSE;
			return (is_string($content) AND strlen($content) == $head['size']) ? $content : FALSE;
			}
		$pos += 46 + $head['name'] + $head['extra'] + $head['comment'];
		}
	return $entry == '' ? $names : FALSE;
	}
?>
