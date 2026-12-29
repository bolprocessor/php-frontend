<?php
// Comments "// note N" (in this file, _musicxml.php and _basic_tasks.php) refer to the numbered notes of the technical description of this algorithm: https://bolprocessor.org/tech-analysis-of-musicxml-php

if(isset($_POST['download_capture_file'])) {
	$capture_file_name = $_POST['capture_file_name'];
	$capture_file = $_POST['capture_file'];
	if(headers_sent()) die("Headers already sent. Cannot start file download.");
	if(file_exists($capture_file)) {
		header('Content-Description: File Transfer');
		header('Content-Type: application/octet-stream');
		header('Content-Type: text/plain');
		header('Content-Disposition: attachment; filename="'.basename($capture_file_name).'"');
		header('Expires: 0');
		header('Cache-Control: must-revalidate');
		header('Pragma: public');
		header('Content-Length: '.filesize($capture_file));
		if(ob_get_level())
			ob_end_clean();  // This avoids downloading the header of this page.
		ob_clean();
    	flush();
		readfile($capture_file);
		exit;
		}
	}
require_once("_basic_tasks.php");
require_once("_musicxml.php");
require_once("_midi_import.php");
require_once("_tonal_analysis.php");
set_time_limit(0);

if(isset($_GET['file'])) $file = urldecode($_GET['file']);
else $file = '';
if($file == '') die();
$url_this_page = "data.php?file=".urlencode($file);
save_settings("last_data_page",$url_this_page);
$table = explode(SLASH,$file);
$filename = end($table);
$this_file = $bp_application_path.$file;
$dir = str_replace($filename,'',$this_file);

$dataWindow = 'gw_'.md5($dir.'/'.$filename);

// The following will be used for "MIDI enter notes"
echo "<script>
window.name = '".$dataWindow."'
</script>";

$thistype = "data";
$current_directory = str_replace(SLASH.$filename,'',$file);
$current_directory = str_replace(SLASH,'/',$current_directory);
save_settings("last_data_directory",$current_directory);
$the_warning = '';

if(isset($_POST['delete_capture_file'])) {
	$capture_file = $_POST['capture_file'];
	@unlink($capture_file);
	$trashed = TRUE;
	}
else $trashed = FALSE;
if($_SERVER['REQUEST_METHOD'] === 'POST') {
    if(isset($_FILES['uploaded_capture_file']) AND $_FILES['uploaded_capture_file']['error'] === UPLOAD_ERR_OK) {
		$capture_file = $_POST['capture_file'];
        $fileTmpPath = $_FILES['uploaded_capture_file']['tmp_name'];
        $fileName = $_FILES['uploaded_capture_file']['name'];
        $fileSize = $_FILES['uploaded_capture_file']['size'];
        $fileType = $_FILES['uploaded_capture_file']['type'];
    	if(move_uploaded_file($fileTmpPath,$capture_file)) {
			chmod($capture_file,$permissions);
            echo "<p>👉 File uploaded successfully: <span class=\"green-text\">".$fileName."</span></p>";
        	}
		else echo "<p class=\"red-text\">👉 Error moving the uploaded file</p>";
    	}
	else if(!$trashed AND isset($_POST['upload_capture_file'])) echo "<p class=\"red-text\">👉 No file of captured MIDI data has been chosen…</p>";
	}

/* if(isset($_POST['reload'])) {
    $refresh_file = $temp_dir."trace_".my_session_id()."_".$filename."_midiport_refresh";
	@unlink($refresh_file);
    header("Location: ".$url_this_page,TRUE,303);
    exit();	
	} */
require_once("_header.php");

if(isset($_POST['stop_analysis'])) unset($_POST['analyze_tonal']);

$file_format = $default_output_format;
if(isset($data_file_format[$filename])) $file_format = $data_file_format[$filename];
if(!isset($_POST['analyze_tonal'])) display_console_state();

echo "&nbsp;".workspace_button($current_directory,TRUE,TRUE);
echo "&nbsp;".new_project_button("da",$current_directory,$filename);

echo link_to_help();

$test_musicxml = FALSE;
$no_chunk_real_time_midi = FALSE;
$save_warning = '';
$new_convention = '';
$this_score = array();

ai_ask_button($file); // 2026-11-27 AI agent - by Claude
echo "<h2>Data project “".$filename."”</h2>";
save_settings("last_data_name",$filename);

$temp_folder = str_replace(' ','_',$filename)."_".my_session_id()."_temp";
if(!file_exists($temp_dir.$temp_folder)) {
	mkdir($temp_dir.$temp_folder);
	}
$music_xml_file = $temp_dir.$temp_folder.SLASH."temp.musicxml";
if(isset($_POST['cancel']) AND file_exists($music_xml_file)) unlink($music_xml_file); // Added 2025-12-15

$capture_file = $temp_dir."trace_".my_session_id()."_".$filename."_capture";
$more_data = ''; $dynamic_control = array();
$link_edit = "data.php";

$temp_midi_ressources = $temp_dir."trace_".my_session_id()."_".$filename."_";

$objects_file = $csound_file = $tonality_file = $alphabet_file = $data_file = $grammar_file = $settings_file = $orchestra_file = $interaction_file = $midisetup_file = $timebase_file = $keyboard_file = $glossary_file = $weights_file = $csound_default_orchestra = '';

if(isset($_POST['alphabet_file'])) $alphabet_file = $_POST['alphabet_file'];
if(isset($_POST['grammar_file'])) $grammar_file = $_POST['grammar_file'];
if(isset($_POST['timebase_file'])) $timebase_file = $_POST['timebase_file'];
if(isset($_POST['settings_file'])) $settings_file = $_POST['settings_file'];
if(isset($_POST['csound_file'])) $csound_file = $_POST['csound_file'];
if(isset($_POST['tonality_file'])) $tonality_file = $_POST['tonality_file'];
if(isset($_POST['objects_file'])) $objects_file = $_POST['objects_file'];

/* if(isset($_POST['new_convention']))
	$new_convention = $_POST['new_convention'];
else $new_convention = ''; */

if(isset($_POST['select_parts'])) {
	$upload_filename = $_POST['upload_filename'];
	$reload_musicxml = TRUE;
	}
else $reload_musicxml = FALSE;

$need_to_save = $error = FALSE;
$no_save_midiresources = FALSE;
$error_mssg = '';

echo "<form method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
if(isset($_FILES['import_file']) AND $_FILES['import_file']['tmp_name'] <> '') {
	// 2026-12-01 A single file input for MIDI and MusicXML: the type is given by the extension
	$import_extension = strtolower(pathinfo($_FILES['import_file']['name'],PATHINFO_EXTENSION));
	if($import_extension == "mid" OR $import_extension == "midi") $_FILES['midi_import'] = $_FILES['import_file'];
	else if($import_extension == "musicxml" OR $import_extension == "xml") $_FILES['music_xml_import'] = $_FILES['import_file'];
	else echo "<h4><span class=\"red-text\">Import failed:</span> <span class=\"green-text\">".htmlspecialchars($_FILES['import_file']['name'])."</span> <span class=\"red-text\">is neither a MIDI file (.mid, .midi) nor a MusicXML file (.musicxml, .xml)!</span></h4>";
	}
unset($_FILES['import_file']);
$midi_import_file = $midi_source = $midi_import_label = '';
$midi_from_capture = FALSE;
if(isset($_FILES['midi_import']) AND $_FILES['midi_import']['tmp_name'] <> '') {
	// 2026-11-30 Import of a MIDI file: its transcription (_midi_import.php) is added on top of the data, as for MusicXML
	$no_save_midiresources = TRUE;
	$midi_upload_name = $_FILES['midi_import']['name'];
	$table = explode('.',$midi_upload_name);
	$midi_extension = strtolower(end($table));
	echo "<h3><span class=\"red-text\">Importing MIDI file:</span> <span class=\"green-text\">".htmlspecialchars($midi_upload_name)."</span></h3>";
	if($_FILES['midi_import']['size'] > MAXFILESIZE)
		echo "<p><span class=\"red-text\">Uploading failed: this file is larger than ".MAXFILESIZE." bytes</span></p>";
	else if($midi_extension <> "mid" AND $midi_extension <> "midi")
		echo "<p><span class=\"red-text\">Uploading failed: this file does not have the extension of a MIDI file (.mid, .midi)</span></p>";
	else {
		$midi_import_file = $temp_dir.$temp_folder.SLASH."import.mid";
		move_uploaded_file($_FILES['midi_import']['tmp_name'],$midi_import_file) or die('Problem uploading this MIDI file');
		$midi_source = "MIDI file ‘".$midi_upload_name."’";
		$midi_import_label = midi_import_name($midi_upload_name);
		}
	}
unset($_FILES['midi_import']);
if(isset($_POST['transcribe_capture']) AND isset($_POST['capture_file'])) {
	// 2026-12-03 Captured MIDI data (_capture(), page https://bolprocessor.org/capture-midi-input/) converted to a MIDI file
	// (capture_to_midi(), _midi_import.php) and transcribed as an imported MIDI file
	$no_save_midiresources = TRUE;
	echo "<h3><span class=\"red-text\">Transcribing captured MIDI data</span></h3>";
	$capture_only_input = isset($_POST['capture_only_input']);
	$capture_message = '';
	$midi_import_file = $temp_dir.$temp_folder.SLASH."capture.mid";
	$capture_notes = capture_to_midi($capture_file,$midi_import_file,$capture_only_input,$capture_message);
	if($capture_notes == 0) {
		echo "<p><span class=\"red-text\">".$capture_message."</span></p>";
		@unlink($midi_import_file);
		$midi_import_file = '';
		}
	else {
		$midi_source = "Captured MIDI data".($capture_only_input ? " (input only)" : '');
		$midi_import_label = "capture_".midi_import_name($filename);
		$midi_from_capture = TRUE;
		}
	}
if($midi_import_file <> '') {
	$midi_content = str_replace(chr(13).chr(10),chr(10),$_POST['thistext']);
	$midi_content = str_replace(chr(13),chr(10),$midi_content);
	// The files named on top of the project stay on top, above the new data
	$midi_declarations = '';
	foreach(array($objects_file,$grammar_file,$settings_file,$tonality_file,$timebase_file) as $declared) {
		if($declared == '') continue;
		$midi_declarations .= $declared."\n";
		$midi_content = str_replace($declared,'',$midi_content);
		}
	$midi_performance = isset($_POST[$midi_from_capture ? 'capture_performance' : 'midi_performance']);
	$midi_report = '';
	$midi_score = midi_import_transcribe($midi_import_file,$midi_import_label,$midi_performance,$midi_report);
	@unlink($midi_import_file);
	// The report of the script, without the paths of its files
	$midi_lines = array();
	foreach(preg_split("/\R/",$midi_report) as $line) {
		if(preg_match("/^(Score written in|Files of the test)/",$line)) continue;
		$midi_lines[] = htmlspecialchars($line);
		}
	if($midi_score === FALSE) {
		echo "<p><span class=\"red-text\">The transcription failed.</span></p>";
		if($midi_report <> '') echo "<pre style=\"white-space:pre-wrap; background-color:white; padding:6px;\">".(preg_match("/^(Python 3 is needed|The transcription script)/",$midi_report) ? $midi_report : implode("<br />",$midi_lines))."</pre>";
		}
	else {
		// 2026-12-29 The score is always minimised: the console has checked that durations are unchanged, so the comparison below remains valid - by Claude
		$midi_minimise = minimise_score($midi_score);
		$midi_score = $midi_minimise['score'];
		$midi_method = preg_match("/\((exact|performance|nested|phrases|speeds) method/",$midi_report,$match) ? $match[1] : '';
		$more_data = "\n// ".$midi_source." transcribed".($midi_method <> '' ? " (".$midi_method." method)" : '')." on ".date('Y-m-d')."\n".$midi_declarations."\n".$midi_score;
		$_POST['thistext'] = $midi_content;
		$need_to_save = TRUE;
		echo "<div style=\"width:75%; padding:1em; box-shadow: -5px 5px 5px 0px gold;\">";
		echo "The score is added on top of the data. Its tempos follow the ".($midi_from_capture ? "captured events" : "MIDI file")." with a metronome of 60 beats per minute (_mm(60)).<br />";
		echo "The console played it back; compared with the ".($midi_from_capture ? "captured events" : "MIDI file").":<br /><pre style=\"white-space:pre-wrap;\">".implode("\n",$midi_lines)."</pre>";
		if($midi_minimise['nbre'] > 0) echo "The score was then minimised: ".$midi_minimise['nbre']." rest".($midi_minimise['nbre'] > 1 ? "s are" : " is")." now undetermined (<b>…</b>), with the same durations ".format_doc_link('minimising')."<br />";
		else echo "No rest of this score could be undetermined ".format_doc_link('minimising')."<br />";
		if($midi_minimise['error'] <> '') echo "<span class=\"red-text\">Part of the score is not minimised:</span> ".htmlspecialchars($midi_minimise['error'])."<br />";
		echo "</div>";
		}
	}
if($reload_musicxml OR (isset($_FILES['music_xml_import']) AND $_FILES['music_xml_import']['tmp_name'] <> '')) {
	$no_save_midiresources = TRUE;
	if(!$reload_musicxml) $upload_filename = $_FILES['music_xml_import']['name'];
	if(!$reload_musicxml AND $_FILES["music_xml_import"]["size"] > MAXFILESIZE) {
		echo "<h3><span class=\"red-text\">Uploading failed:</span> <span class=\"green-text\">".$upload_filename."</span> <span class=\"red-text\">is larger than ".MAXFILESIZE." bytes</span></h3>";
		}
	else {
		// First we save current content of window
		$save_content = $content = $_POST['thistext'];
		if(isset($_POST['first_scale'])) $first_scale = $_POST['first_scale'];
		else {
			$first_scale = '';
			if(is_integer($pos1=strpos($save_content,"_scale("))) {
				$pos2 = strpos($save_content,")",$pos1);
				$first_scale = substr($save_content,$pos1,$pos2 - $pos1 + 1);
				}
			}
		if($more_data <> '') $save_content = $more_data."\n\n".$save_content;
		$save_content = preg_replace("/ +/u",' ',$save_content);
		$the_warning = save($this_file,$filename,$top_header,$save_content);
		$content = str_replace(chr(13).chr(10),chr(10),$content);
		$content = str_replace(chr(13),chr(10),$content);
		$declarations = '';
		if($objects_file <> '') {
			$declarations .= $objects_file."\n";
			$content = str_replace($objects_file,'',$content);
			}
		if($grammar_file <> '') {
			$declarations .= $grammar_file."\n";
			$content = str_replace($grammar_file,'',$content);
			}
		if($settings_file <> '') {
			$declarations .= $settings_file."\n";
			$content = str_replace($settings_file,'',$content);
			}
		if($tonality_file <> '') {
			$declarations .= $tonality_file."\n";
			$content = str_replace($tonality_file,'',$content);
			}
		if($timebase_file <> '') {
			$declarations .= $timebase_file."\n";
			$content = str_replace($timebase_file,'',$content);
			}
		$_POST['thistext'] = $content;
		if(!$reload_musicxml) {
			$tmpFile = $_FILES['music_xml_import']['tmp_name'];
			move_uploaded_file($tmpFile,$music_xml_file) or die('Problem uploading this MusicXML file');
			chmod($music_xml_file,0666);
			$table = explode('.',$upload_filename);
			$extension = end($table);
			}
		if(!$reload_musicxml AND $extension <> "musicxml" AND $extension <> "xml") {
			echo "<h4><span class=\"red-text\">Uploading failed:</span> <span class=\"green-text\">".$upload_filename."</span> <span class=\"red-text\">does not have the extension of a MusicXML file!</span></h4>";
			}
		else {
			$score_part = '';
			$data = '';
			$subtitle_part = '';
			$max_measure = $extend_last_measure = $number_measures = 0;
			$partwise = $timewise = $attributes = $attributes_key = $changed_attributes = $found_trill = $found_mordent = $found_turn = $found_fermata = $found_arpeggio = $found_breath = $found_slur = FALSE;
			$add_section = $include_breaths = $include_measures = $include_slurs = $include_parts = TRUE;
			$accept_signs = FALSE;
			$instrument_name = $midi_channel = $select_part = $duration_part = $divisions = $repeat_section = $rndtime = $rndvel = $part_label = $apply_rndtime = $apply_rndvel = $found_pedal = $accept_pedal = $sustain_controler = $sustain_channel = $sostenuto_controler = $sostenuto_channel = $soft_controler = $soft_channel = array();
			$ignore_dynamics = isset($_POST['ignore_dynamics']);
			if(isset($_POST['tempo_option'])) $tempo_option = $_POST['tempo_option'];
			else $tempo_option = "all";
			$list_corrections = isset($_POST['list_corrections']);
			$trace_tempo = isset($_POST['trace_tempo']);
			$trace_ornamentations = isset($_POST['trace_ornamentations']);
			echo "<input type=\"hidden\" name=\"tempo_option\" value=\"".$tempo_option."\">";
			$create_channels = isset($_POST['create_channels']);
			if($reload_musicxml) $include_breaths = isset($_POST['include_breaths']);
			if($reload_musicxml) $include_measures = isset($_POST['include_measures']);
			if($reload_musicxml) $include_parts = isset($_POST['include_parts']);
			if($reload_musicxml) $accept_signs = isset($_POST['accept_signs']);
			if($reload_musicxml) $include_slurs = isset($_POST['include_slurs']);
			if(isset($_POST['number_parts'])) $number_parts = $_POST['number_parts'];
			else $number_parts = 0;
			if($reload_musicxml) {
				for($i = 0;  $i < $number_parts; $i++) {
					$index = "apply_rndtime_".$i;
					$apply_rndtime[$i] = isset($_POST[$index]);
					$index = "rndtime_".$i;
					$rndtime[$i] = round(abs(intval($_POST[$index])));
					}
				}
			if($reload_musicxml) {
				for($i = 0;  $i < $number_parts; $i++) {
					$index = "apply_rndvel_".$i;
					$apply_rndvel[$i] = isset($_POST[$index]);
					$index = "rndvel_".$i;
					$rndvel[$i] = round(abs(intval($_POST[$index])));
					if($rndvel[$i] > 127) $rndvel[$i] = 127;
					}
				}
			$ignore_trills = isset($_POST['ignore_trills']);
			// 2026-11-12: hidden notes (print-object="no"), see remove_hidden_notes(). On the first import, they are ignored by default
			// only if some are the playback notes of the editor, also marked print-spacing="no" (e.g. Finale's realisation of trills).
			// Other hidden notes (e.g. in MuseScore) are heard in the editor, so they are included by default - added by Claude
			if($reload_musicxml) $ignore_hidden_notes = isset($_POST['ignore_hidden_notes']);
			else $ignore_hidden_notes = FALSE; // Set after reading the file
			$found_hidden_notes = $found_playback_notes = FALSE;
			// 2026-11-13: keep the length of overfull measures (notes that exceed the time signature are played faster) - added by Claude
			$compress_overfull = isset($_POST['compress_overfull']);
			$ignore_fermata = isset($_POST['ignore_fermata']);
			$ignore_mordents = isset($_POST['ignore_mordents']);
			$chromatic_trills = isset($_POST['chromatic_trills']);
			$chromatic_mordents = isset($_POST['chromatic_mordents']);
			$chromatic_turns = isset($_POST['chromatic_turns']);
			$ignore_turns = isset($_POST['ignore_turns']);
			$ignore_arpeggios = isset($_POST['ignore_arpeggios']);
			$p_breath_length = 1; $q_breath_length = 6;
			$breath_tag = "🌱";
			$list_settings = '';
			$slur_length = 20; // Percentage in _legato()
			if(isset($_POST['p_breath_length'])) $p_breath_length = round(abs(intval($_POST['p_breath_length'])));
			if(isset($_POST['q_breath_length'])) $q_breath_length = round(abs(intval($_POST['q_breath_length'])));
			if(isset($_POST['breath_tag'])) $breath_tag = trim($_POST['breath_tag']);
			if(isset($_POST['slur_length'])) $slur_length = round(abs(intval($_POST['slur_length'])));
			if(isset($_POST['extend_last_measure'])) $extend_last_measure = round(abs(intval($_POST['extend_last_measure'])));
			if($p_breath_length == 0) $p_breath_length = 1;
			if($q_breath_length == 0) $q_breath_length = 1;
			$breath_length['p'] = $p_breath_length;
			$breath_length['q'] = $q_breath_length;
			$section = 0; // This variable is used for repetitions, see forward/backward
			$repeat_section[$section] = 1; // By default, don't repeat
			$part = ''; $i_part = 0;
			$i_measure = -1;
			$repeat_start_measure[1] = 1; // Added by BB 2022-03-13
			$reading_measure = FALSE;
			$trace_measures = isset($_POST['trace_measures']);
			$measures['min'] = $measures['max'] = 0;
			if($trace_measures) {
				$measures['min'] = round(abs(intval($_POST['measure_min'])));
				$measures['max'] = round(abs(intval($_POST['measure_max'])));
				if($measures['max'] >= $measures['min']) $list_corrections = $trace_tempo = FALSE;
				else $trace_measures = FALSE;
				}
			$message_top = "<input type=\"checkbox\" id=\"parent1\" style=\"box-shadow: -2px -2px Gold\"> <b>Check all</b><br />";
			$message_options = ''; $first = TRUE;
			$sum_metronome = $number_metronome = $metronome_max = $metronome_min = 0;
			$metronome = 60;
			$change_metronome_average = $change_metronome_min = $change_metronome_max = 0;
			$current_metronome_average = $current_metronome_min = $current_metronome_max = 0;
			$error_change_metronome = '';
			if(isset($_POST['change_metronome_min']))
				$change_metronome_min = intval($_POST['change_metronome_min']);
			if(isset($_POST['change_metronome_max']))
				$change_metronome_max = intval($_POST['change_metronome_max']);
			if(isset($_POST['change_metronome_average']))
				$change_metronome_average = intval($_POST['change_metronome_average']);
			if(isset($_POST['current_metronome_min']))
				$current_metronome_min = intval($_POST['current_metronome_min']);
			if(isset($_POST['current_metronome_max']))
				$current_metronome_max = intval($_POST['current_metronome_max']);
			if(isset($_POST['current_metronome_average']))
				$current_metronome_average = intval($_POST['current_metronome_average']);
			if(($change_metronome_average + $change_metronome_min + $change_metronome_max) > 0) {
				if($change_metronome_average == 0) $change_metronome_average = $current_metronome_average;
				if($change_metronome_min == 0) $change_metronome_min = $current_metronome_min;
				if($change_metronome_max == 0) $change_metronome_max = $current_metronome_max;
				$list_settings .= "// Changed metronome to min ".$change_metronome_min.", average ".$change_metronome_average.", max ".$change_metronome_max."\n";
				}
			if($change_metronome_min < 1 AND ($change_metronome_max > 0 OR $change_metronome_average > 0))
				$error_change_metronome .= "<span class=\"red-text\">ERROR changing metronome = minimum value should be positive</span><br />";
			if(($change_metronome_min >= $change_metronome_max OR $change_metronome_average <= $change_metronome_min OR $change_metronome_average >= $change_metronome_max) AND ($change_metronome_max > 0 OR $change_metronome_average > 0))
				$error_change_metronome .= "<span class=\"red-text\">ERROR changing metronome: values are not compatible</span><br />";
			if($error_change_metronome <> '') $change_metronome_average = $change_metronome_min = $change_metronome_max = 0;
			$xml_content = @file_get_contents($music_xml_file);
    		$xml_content = str_replace("\r","\n",$xml_content);
    	//	$xml_content = str_replace("\n\n","\n",$xml_content);
			if(MB_CONVERT_OK) $xml_content = mb_convert_encoding($xml_content,'UTF-8','UTF-8');
			// note 1
			$xml_table = explode(chr(10),$xml_content);
			$print_info = FALSE;
			$new_section = FALSE;
			$beat_unit = "quarter"; $beat_unit_dots = 0;
			$part_position = FALSE;
			$fifths = $mode = array();
			$jmax = count($xml_table);
			if($jmax == 0) {
				echo "<p>👉 <span class=\"red-text\">ERROR: this MusicXML file is unreadable or empty</span></p>";
				goto ENDLOADXML;
				}
			for($j = 0; $j < $jmax; $j++) {
				$line = $xml_table[$j];
				if(trim($line) == '') continue;
				if(is_integer($pos=strpos($line,"<score-partwise")) AND $pos == 0) {
					$partwise = TRUE;
					continue;
					}
				if(is_integer($pos=strpos($line,"<score-timewise")) AND $pos == 0) {
					$timewise = TRUE;
					continue;
					}
				// note 2
				if(is_integer($pos=strpos($line,"<score-part "))) {
					if (preg_match('/\bid\s*=\s*(["\'])(.*?)\1/', $line, $m))
        				$score_part = $m[2];
					continue;
					}
				if(is_integer($pos=strpos($line,"</score-part>"))) {
					$i_part++;
					$part_label[$i_part - 1] = $score_part;
					$part_selection = "select_part_".$score_part;
					if($reload_musicxml)
						$select_part[$score_part] = isset($_POST[$part_selection]);
					else
						$select_part[$score_part] = FALSE;
					$message_options .= "<input type=\"checkbox\" class=\"child1\" name=\"".$part_selection."\"";
					if($select_part[$score_part] OR (!$reload_musicxml AND $first)) {
						$message_options .= " checked";
						$first = FALSE;
						}
					$message_options .= "> Score part ‘".$score_part."’ instrument = <i>".$instrument_name[$score_part]."</i>";
					if(isset($midi_channel[$score_part]) AND $midi_channel[$score_part] <> '') {
						$message_options .= " — MIDI channel ".$midi_channel[$score_part];
						}
					$message_options .= "<br />";
					if(isset($_POST['dynamic_control_'.$score_part]))
						$dynamic_control[$score_part] = $_POST['dynamic_control_'.$score_part];
					$message_options .= "&nbsp;&nbsp;<input type=\"radio\" name=\"dynamic_control_".$score_part."\" value=\"velocity\"";
					if(!isset($dynamic_control[$score_part]) OR $dynamic_control[$score_part] == "velocity")
						$message_options .= " checked";
					$message_options .= ">&nbsp;Interpret dynamics as velocity<br />";
					$message_options .= "&nbsp;&nbsp;<input type=\"radio\" name=\"dynamic_control_".$score_part."\" value=\"volume\"";
					if(isset($dynamic_control[$score_part]) AND $dynamic_control[$score_part] == "volume")
						$message_options .= " checked";
					$message_options .= ">&nbsp;Interpret dynamics as volume<br />";
					if($select_part[$score_part] OR !$reload_musicxml) {
					//	echo "Converting score part = ‘".$score_part."’<br />";
						$subtitle_part .= "// Score part ‘".$score_part."’: instrument = ".$instrument_name[$score_part];
						if($create_channels AND isset($midi_channel[$score_part]) AND $midi_channel[$score_part] <> '') {
							$subtitle_part .= " — MIDI channel ".$midi_channel[$score_part];
							}
						$subtitle_part .= "\n";
						}
					$score_part = '';
					continue;
					}
				if($score_part <> '' AND is_integer($pos=strpos($line,"<instrument-name>"))) {
			//		$instrument_name[$score_part] = trim(preg_replace("/<instrument\-name>(.+)<\/instrument\-name>/u","$1",$line));
					$this_xml = simplexml_load_string($line);
					$instrument_name[$score_part] = trim((string)$this_xml);
					continue;
					}
				if($score_part <> '' AND is_integer($pos=strpos($line,"<midi-channel>"))) {
					$midi_channel[$score_part] = trim(preg_replace("/<midi\-channel>([0-9]+)<\/midi\-channel>/u","$1",$line));
					continue;
					}
				if($partwise AND is_integer($pos=strpos($line,"<part "))) {
					$i_measure = -1;
					$part = trim(preg_replace("/.*id=\"([^\"]+)\".*/u","$1",$line));
					$part_position = array_search($part,$part_label); // 2026-11-13: position in the part list - added by Claude
					$fifths[$part] = 0;
					continue;
					}
				// note 3
				if(is_integer($pos=strpos($line,"<attributes>"))) {
					$attributes = TRUE;
					$changed_attributes = FALSE;
					continue;
					}
				if($attributes AND is_integer($pos=strpos($line,"<divisions>"))) {
					$divisions[$part] = trim(preg_replace("/<divisions>([0-9]+)<\/divisions>/u","$1",$line));
					$changed_attributes = TRUE;
			//		echo "@ divisions = ".$divisions[$part]."<br />";
					continue;
					}
				if($attributes AND is_integer($pos=strpos($line,"<key>"))) {
					$attributes_key =  TRUE;
					continue;
					}
				if($attributes_key AND is_integer($pos=strpos($line,"<fifths>"))) {
					$fifths[$part] = trim(preg_replace("/<fifths>(.+)<\/fifths>/u","$1",$line));
					$changed_attributes = TRUE;
					continue;
					}
				if($attributes_key AND is_integer($pos=strpos($line,"<mode>"))) {
					$mode[$part] = trim(preg_replace("/<mode>(.+)<\/mode>/u","$1",$line));
					$changed_attributes = TRUE;
					continue;
					}
				if($attributes AND is_integer($pos=strpos($line,"</key>"))) {
					$attributes_key =  FALSE;
					continue;
					}
				if(is_integer($pos=strpos($line,"<beat-unit>"))) {
					$beat_unit = trim(preg_replace("/<beat-unit>(.+)<\/beat-unit>/u","$1",$line));
					$beat_unit_dots = 0;
					}
				if(is_integer($pos=strpos($line,"<beat-unit-dot"))) $beat_unit_dots++; // 2026-11-13: dotted beat units - added by Claude
				if(is_integer($pos=strpos($line,"<pedal"))) {
					if($part_position !== FALSE) $found_pedal[$part_position] = TRUE; // 2026-11-13: was always the last part - fixed by Claude
					}
				// note 4
				$metronome = 0;
				if(is_integer($pos=strpos($line,"<sound tempo"))) {
					$metronome = round(trim(preg_replace("/.+tempo=\"([^\"]+)\"\/>/u","$1",$line)));
					}
				if(($tempo_option == "all" OR $tempo_option == "score" OR $tempo_option == "allbutmeasures") AND is_integer($pos=strpos($line,"<per-minute>"))) {
					$per_minute = trim(preg_replace("/<per\-minute>([^<]+)<\/per\-minute>/u","$1",$line));
					$beat_divide = beat_divide($beat_unit);
					$dots_factor = (2 * pow(2,$beat_unit_dots) - 1) / pow(2,$beat_unit_dots);
					$metronome = round(($per_minute * $beat_divide['p'] * $dots_factor) / $beat_divide['q']);
					}
				if($metronome > 0) {
					$sum_metronome += $metronome;
					$number_metronome++;
					if($metronome > $metronome_max) $metronome_max = $metronome;
					if($metronome < $metronome_min OR $metronome_min == 0) $metronome_min = $metronome;
					}
					
				if(is_integer($pos=strpos($line,"</attributes>"))) {
					$attributes = FALSE;
					continue;
					}
				// note 5
				if(is_integer($pos=strpos($line,"<trill-mark"))) $found_trill = TRUE;
				if(is_integer(strpos($line,"<note ")) AND is_integer(strpos($line,"print-object=\"no\""))) {
					$found_hidden_notes = TRUE;
					if(is_integer(strpos($line,"print-spacing=\"no\""))) $found_playback_notes = TRUE;
					}
				if(is_integer($pos=strpos($line,"<inverted-mordent"))) $found_mordent = TRUE;
				if(is_integer($pos=strpos($line,"<mordent"))) $found_mordent = TRUE;
				if(is_integer($pos=strpos($line,"<turn"))) $found_turn = TRUE;
				if(is_integer($pos=strpos($line,"<fermata"))) $found_fermata = TRUE;
				if(is_integer($pos=strpos($line,"<arpeggiate"))) $found_arpeggio = TRUE;
				if(is_integer($pos=strpos($line,"<breath-mark")))$found_breath = TRUE;
				if(is_integer($pos=strpos($line,"<slur")))$found_slur = TRUE;
				// note 6
				if(is_integer($pos=strpos($line,"<measure "))) {
					$reading_measure = TRUE;
					$i_measure = trim(preg_replace("/.*number=\"([^\"]+)\".*/u","$1",$line));
					if($test_musicxml)
						echo "• Part ".$part." measure #".$i_measure."<br />";
					if($add_section) {
						$section++;
						$this_score[$section][$i_measure] = array();
						$this_score[$section][$i_measure][$part] = array();
						$repeat_section[$section] = 1;
						$new_section = TRUE; // Added by BB 2022-03-13
						}
					$add_section = FALSE;
					}
				if($reading_measure AND is_integer($pos=strpos($line,"</measure>"))) {
					$reading_measure = FALSE;
					$new_section = FALSE;
					$number_measures++;
					}
				// note 6
				if($reading_measure AND is_integer($pos=strpos($line,"<repeat "))) {
					$repeat_direction = trim(preg_replace("/.+direction=\"([^\"]+)\"\/>/u","$1",$line));
					if($test_musicxml) echo "repeat direction = “".$repeat_direction."” section ".$section."<br />";
					if($repeat_direction == "forward") {
						if(!$new_section) $section++;
						$new_section = FALSE;
						$this_score[$section][$i_measure] = array();
						$this_score[$section][$i_measure][$part] = array();
						$repeat_section[$section] = 1;
						$repeat_start_measure[$section] = $i_measure;
						$add_section = FALSE;
						}
					if($repeat_direction == "backward") {
						$repeat_section[$section] = 2;
						$add_section = TRUE;
						$repeat_end_measure[$section] = $i_measure;
						if($test_musicxml) echo "• Section ".$section." repeat ".$repeat_section[$section]." time(s)<br />";
						}
					continue;
					}
				if($reading_measure) {
					$this_score[$section][$i_measure][$part][] = $line;
					}
				}
			// note 7
			$number_hidden_notes = 0;
			if(!$reload_musicxml) $ignore_hidden_notes = $found_playback_notes;
			if($found_hidden_notes AND $ignore_hidden_notes) {
				// Hidden notes are only removed in measures with an ornament that the converter realises
				$realised_ornaments = array();
				if(!$ignore_trills) array_push($realised_ornaments,"<trill-mark","<wavy-line");
				if(!$ignore_mordents) array_push($realised_ornaments,"<mordent","<inverted-mordent");
				if(!$ignore_turns) array_push($realised_ornaments,"<turn","<inverted-turn","<delayed-turn");
				foreach($this_score as $section => $the_section)
					foreach($the_section as $i_measure => $the_measure)
						foreach($the_measure as $part => $the_lines) {
							$result_hidden = remove_hidden_notes($the_lines,$realised_ornaments);
							$this_score[$section][$i_measure][$part] = $result_hidden['lines'];
							$number_hidden_notes += $result_hidden['removed'];
							}
				unset($the_section,$the_measure,$the_lines);
				}
			$i_section =  0;
			foreach($this_score as $section => $the_section) {
			//	echo "section = ".$section."<br />";
				if(count($the_section) > 0) $i_section++;
				if(isset($repeat_start_measure[$section]) AND isset($repeat_end_measure[$section])) {
					echo "• Section #".$i_section." is repeated from measure ".$repeat_start_measure[$section]." to ".$repeat_end_measure[$section]."<br />";
					}
				}
			unset($the_section);
			if($number_metronome > 0)
				$metronome_average = round($sum_metronome / $number_metronome);
			else $metronome_average = 0;
		//	$list_settings = '';
			$number_parts = $i_part;
			if($reload_musicxml) {
				switch($tempo_option) {
					case "ignore":
						$list_settings .= "// Discarding all metronome markers\n"; break;
					case "score":
						$list_settings .= "// Reading only metronome markers of printed score\n"; break;
					case "allbutscore":
						$list_settings .= "// Reading metronome markers except on the printed score\n"; break;
					case "allbutmeasures":
						$list_settings .= "// Reading metronome markers except inside measures\n"; break;
					case "all":
						$list_settings .= "// Reading all metronome markers\n"; break;
					}
				if($accept_signs) $list_settings .= "// Reading tempo signs: “allegro” etc.\n";
				if($extend_last_measure > 0) $list_settings .= "// Extended duration of last measure by ".$extend_last_measure." %\n";
				if($compress_overfull) $list_settings .= "// Keeping the length of overfull measures\n";
				for($i = 0; $i < $number_parts; $i++) {
					if($apply_rndtime[$i])
						$list_settings .= "// Time randomisation = ".$rndtime[$i]." ms in part ‘".$part_label[$i]."’\n";
					if($apply_rndvel[$i])
						$list_settings .= "// Velocity randomisation = ".$rndvel[$i]." in part ‘".$part_label[$i]."’\n";
					}
				if($create_channels) $list_settings .= "// Created MIDI channels\n";
				if($ignore_dynamics) $list_settings .= "// Ignoring dynamics\n";
				if($found_breath AND !$include_breaths) $list_settings .= "// Ignoring breaths\n";
				if($found_trill)
					if($ignore_trills) $list_settings .= "// Ignoring trills\n";
					else {
						$list_settings .= "// Including trills";
						if($chromatic_trills) $list_settings .= " (chromatic)";
						$list_settings .= "\n";
						}
				if($found_hidden_notes)
					if($ignore_hidden_notes AND $number_hidden_notes > 0) $list_settings .= "// Ignoring ".$number_hidden_notes." hidden notes\n";
					else $list_settings .= "// Including hidden notes\n";
				if($found_fermata)
					if($ignore_fermata) $list_settings .= "// Ignoring fermata\n";
					else $list_settings .= "// Including fermata\n";
				if($found_mordent)
					if($ignore_mordents) $list_settings .= "// Ignoring mordents\n";
					else {
						$list_settings .= "// Including mordents";
						if($chromatic_mordents) $list_settings .= " (chromatic)";
						$list_settings .= "\n";
						}
				if($found_turn)
					if($ignore_turns) $list_settings .= "// Ignoring turns\n";
					else {
						$list_settings .= "// Including turns";
						if($chromatic_turns) $list_settings .= " (chromatic)";
						$list_settings .= "\n";
						}
				if($found_slur)
					if($include_slurs) {
						$list_settings .= "// Interpreting slurs as _legato(".$slur_length.")\n";
						}
					else $list_settings .= "// Ignoring slurs\n";
				if($found_arpeggio)
					if($ignore_arpeggios) $list_settings .= "// Ignoring arpeggios\n";
					else $list_settings .= "// Interpreting arpeggios\n";
				if($found_breath)
					if($include_breaths) {
						$list_settings .= "// Interpreting breaths as ".$p_breath_length."/".$q_breath_length." beat";
						if($breath_tag <> '') $list_settings .= " with tag [".$breath_tag."]";
						$list_settings .= "\n";
						}
					else $list_settings .= "// Ignoring breaths\n";
				if($list_settings <> '') $list_settings .= "\n";
				}
			for($i = 0; $i < $number_parts; $i++) {
				$index = "accept_pedal_".$i;
				if(isset($_POST[$index])) $accept_pedal[$i] = $_POST[$index];
				else $accept_pedal[$i] = FALSE;
				}
			$convert_score = convert_musicxml($this_score,$repeat_section,$divisions,$fifths,$mode,$midi_channel,$dynamic_control,$select_part,$ignore_dynamics,$tempo_option,$create_channels,$include_breaths,$include_slurs,$include_measures,$ignore_fermata,$ignore_mordents,$chromatic_mordents,$ignore_turns,$chromatic_turns,$ignore_trills,$chromatic_trills,$ignore_arpeggios,$reload_musicxml,$test_musicxml,$change_metronome_average,$change_metronome_min,$change_metronome_max,$current_metronome_average,$current_metronome_min,$current_metronome_max,$list_corrections,$trace_tempo,$trace_ornamentations,$breath_length,$breath_tag,$trace_measures,$measures,$accept_signs,$include_parts,$number_parts,$apply_rndtime,$rndtime,$apply_rndvel,$rndvel,$extend_last_measure,$number_measures,$accept_pedal,$compress_overfull);
			$data .= $convert_score['data'];
			$report = $convert_score['report'];
	//		$data = normalize_ampersand($data); // Added 2025-12-15, was used in La Campanella
			// note 8
			$data = cleanup_score($data);
			$data = str_replace(" 0 "," ",$data); // Added by BB 2022-02-12
			$data = str_replace(",1 ",", - ",$data); // Added by BB 2022-02-12
			$data = str_replace("- -","--",$data); // Simplify - - --> -- (repeated for unknown reason)
			$data = str_replace("_legato_"," _legato(".$slur_length.") ",$data);
			$data = str_replace("_nolegato_"," _legato(0) ",$data);
			$data = normalize_rests($data); // Added 2025-31-26
			$data = adjust_spaces_in_score($data,FALSE);

			if($reload_musicxml) {
				$more_data = "\n// MusicXML file ‘".$upload_filename."’ converted\n";
				// The first "\n" is necessary to create an empty line separating headers. See extract_data(FALSE,)
				if($subtitle_part <> '') $more_data .= $subtitle_part."\n";
				}
			if($reload_musicxml) $more_data .= $list_settings;
			$more_data .= $declarations;
			if(isset($_POST['delete_current'])) $_POST['thistext'] = '';
			$data = $first_scale.$data;
			$more_data .= "\n".$data;

			echo "<h3><span class=\"red-text\">Importing MusicXML file:</span> <span class=\"green-text\">".$upload_filename."</span></h3>";
			echo "<div style=\"width:75%; padding:1em; box-shadow: -5px 5px 5px 0px gold;\">";
			$window_name = $upload_filename;
			$link_preview = "preview_musicxml.php?music_xml_file=".urlencode($music_xml_file)."&title=".urlencode($upload_filename);
			echo "<input class=\"produce\" onclick=\"window.open('".$link_preview."','".$window_name."','width=600,height=800,left=200'); return false;\" type=\"submit\" name=\"preview\" value=\"PREVIEW MusicXML file\" title=\"\"> <b>(simplified)</b><br /><br />";
			if($report <> '') {
				echo $report;
				echo "<hr>";
				}
			if($number_parts > 1) echo $message_top;
			else if(!$reload_musicxml) $create_channels = FALSE;
			echo $message_options;
			echo "<input type=\"checkbox\" name=\"create_channels\"";
			if($create_channels) echo " checked";
			echo ">&nbsp;Interpret parts as MIDI channels<br />";
			if($number_parts > 1) {
				echo "<input type=\"checkbox\" name=\"include_parts\"";
				if($include_parts) echo " checked";
				echo ">&nbsp;Include “_part()” instructions<br />";
				}
			else $include_parts = FALSE;
			if($reload_musicxml) {
				$current_metronome_min = $convert_score['metronome_min'];
				$current_metronome_max = $convert_score['metronome_max'];
				$current_metronome_average = $convert_score['metronome_average'];
				}
			else {
				$current_metronome_min = $metronome_min;
				$current_metronome_max = $metronome_max;
				$current_metronome_average = $metronome_average;
				}
			echo "<input type=\"hidden\" name=\"first_scale\" value=\"".$first_scale."\">";
			echo "<input type=\"hidden\" name=\"current_metronome_min\" value=\"".$current_metronome_min."\">";
			echo "<input type=\"hidden\" name=\"current_metronome_max\" value=\"".$current_metronome_max."\">";
			echo "<input type=\"hidden\" name=\"current_metronome_average\" value=\"".$current_metronome_average."\">";
			if($error_change_metronome <> '') echo $error_change_metronome;
			if($metronome_average > 0 AND $tempo_option <> "ignore") {
				echo "<br /><table cellpadding=\"8px;\">";
				echo "<tr><td><b>Metronome</b></td><td>current:</td><td>set it to…</td></tr>";
				echo "<tr><td><i>Average</i></td><td>".$current_metronome_average." bpm</td><td><input type=\"text\" style=\"border:none; text-align:center;\" name=\"change_metronome_average\" size=\"6\" value=\"";
				if($change_metronome_average > 0) echo $change_metronome_average;
				echo "\"> bpm (approx)</td></tr>";
				echo "<tr><td><i>Minimum</i></td><td>".$current_metronome_min." bpm</td><td><input type=\"text\" style=\"border:none; text-align:center;\" name=\"change_metronome_min\" size=\"6\" value=\"";
				if($change_metronome_min > 0) echo $change_metronome_min;
				echo "\"> bpm</td></tr>";
				echo "<tr><td><i>Maximum</i></td><td>".$current_metronome_max." bpm</td><td><input type=\"text\" style=\"border:none; text-align:center;\" name=\"change_metronome_max\" size=\"6\" value=\"";
				if($change_metronome_max > 0) echo $change_metronome_max;
				echo "\"> bpm</td></tr>";
				echo "</table><br />";
				}
			else echo "<hr>";
			echo "<input type=\"radio\" name=\"tempo_option\" value=\"ignore\"";
			if($tempo_option == "ignore") echo " checked";
			echo ">&nbsp;Discard all metronome markers<br />";
			echo "<input type=\"radio\" name=\"tempo_option\" value=\"score\"";
			if($tempo_option == "score") echo " checked";
			echo ">&nbsp;Interpret only <i>prescriptive</i> metronome markers (printed score)<br />";
			echo "<input type=\"radio\" name=\"tempo_option\" value=\"allbutmeasures\"";
			if($tempo_option == "allbutmeasures") echo " checked";
			echo ">&nbsp;Interpret metronome markers except inside measures<br />";
			echo "<input type=\"radio\" name=\"tempo_option\" value=\"allbutscore\"";
			if($tempo_option == "allbutscore") echo " checked";
			echo ">&nbsp;Interpret metronome markers except the <i>prescriptive</i> ones of printed score<br />";
			echo "<input type=\"radio\" name=\"tempo_option\" value=\"all\"";
			if($tempo_option == "all") echo " checked";
			echo ">&nbsp;Interpret all metronome markers<br />";
			echo "<input type=\"checkbox\" name=\"accept_signs\"";
			if($accept_signs) echo " checked";
			echo ">&nbsp;Interpret tempo signs such as “allegro”<br />";
			echo "<hr>";
			$found_pedal_command = FALSE;
			for($i = 0;  $i < $number_parts; $i++) {
				if(isset($found_pedal[$i])) {
					$index1 = "accept_pedal_".$i;
					$index2 = "sustain_controler_".$i;
					$index3 = "sustain_channel_".$i;
					if(!$reload_musicxml) {
						$accept_pedal[$i] = TRUE;
						$sustain_controler[$i] = 64;
						$sustain_channel[$i] = $midi_channel[$part_label[$i]];
						}
					else {
						$accept_pedal[$i] = isset($_POST[$index1]);
						$sustain_controler[$i] = intval($_POST[$index2]);
						if($sustain_controler[$i] < 64 OR $sustain_controler[$i] > 95) $sustain_controler[$i] .= "???";
						$sustain_channel[$i] = intval($_POST[$index3]);
						if($sustain_channel[$i] < 1 OR $sustain_channel[$i] > 16) $sustain_channel[$i] .= "???";
						}
					$sostenuto_controler[$i] = 66;
					$sostenuto_channel[$i] = $sustain_channel[$i];
					$soft_controler[$i] = 67;
					$soft_channel[$i] = $sustain_channel[$i];
					echo "<input type=\"checkbox\" name=\"".$index1."\"";
					if($accept_pedal[$i]) echo " checked";
					echo ">&nbsp;<span class=\"red-text\">➡</span> Interpret ‘sustain pedal’ commands in part ‘".$part_label[$i]."’:";
					echo "&nbsp;controler #<input type=\"text\" style=\"border:none; text-align:center;\" name=\"".$index2."\" size=\"5\" value=\"".$sustain_controler[$i]."\"> (64 to 95) on MIDI channel <input type=\"text\" style=\"border:none; text-align:center;\" name=\"".$index3."\" size=\"5\" value=\"".$sustain_channel[$i]."\"> (1 to 16)";
					$this_link_preview = $link_preview."&filter=pedal";
					$window_name = $upload_filename."_trill";
					if(!$found_pedal_command) echo "&nbsp;<input class=\"produce\" onclick=\"window.open('".$this_link_preview."','".$window_name."','width=600,height=400,left=0'); return false;\" type=\"submit\" name=\"preview\" value=\"preview in file\" title=\"\">";
					echo "<br />";
					$found_pedal_command = TRUE;
					}
				else $accept_pedal[$i] = FALSE;
				}
			if($found_trill) {
				echo "<input type=\"checkbox\" name=\"ignore_trills\"";
				if($ignore_trills) echo " checked";
				echo ">&nbsp;<span class=\"red-text\">➡</span> Ignore trills (some have been found in this score)";
				$this_link_preview = $link_preview."&filter=trill";
				$window_name = $upload_filename."_trill";
				echo "<input class=\"produce\" onclick=\"window.open('".$this_link_preview."','".$window_name."','width=600,height=400,left=200'); return false;\" type=\"submit\" name=\"preview\" value=\"preview in file\" title=\"\">&nbsp;";
				echo "<input type=\"checkbox\" name=\"chromatic_trills\"";
				if($chromatic_trills) echo " checked";
				echo ">&nbsp;➡&nbsp;make them chromatic<br />";
				}
			else $ignore_trills = FALSE;
			if($found_hidden_notes) {
				echo "<input type=\"checkbox\" name=\"ignore_hidden_notes\"";
				if($ignore_hidden_notes) echo " checked";
				echo ">&nbsp;<span class=\"red-text\">➡</span> Ignore hidden notes (some have been found in this score: they may be the editor's playback of trills, tremolos, etc.)<br />";
				}
			if($found_mordent) {
				echo "<input type=\"checkbox\" name=\"ignore_mordents\"";
				if($ignore_mordents) echo " checked";
				echo ">&nbsp;<span class=\"red-text\">➡</span> Ignore mordents (some have been found in this score)";
				$this_link_preview = $link_preview."&filter=mordent";
				$window_name = $upload_filename."_mordent";
				echo "<input class=\"produce\" onclick=\"window.open('".$this_link_preview."','".$window_name."','width=600,height=400,left=150'); return false;\" type=\"submit\" name=\"preview\" value=\"preview in file\" title=\"\">&nbsp;";
				echo "<input type=\"checkbox\" name=\"chromatic_mordents\"";
				if($chromatic_mordents) echo " checked";
				echo ">&nbsp;➡&nbsp;make them chromatic<br />";
				}
			else $ignore_mordents = FALSE;
			if($found_turn) {
				echo "<input type=\"checkbox\" name=\"ignore_turns\"";
				if($ignore_turns) echo " checked";
				echo ">&nbsp;<span class=\"red-text\">➡</span> Ignore turns (some have been found in this score)";
				$link_preview .= "&filter=turn";
				$window_name = $upload_filename."_turn";
				echo "<input class=\"produce\" onclick=\"window.open('".$link_preview."','".$window_name."','width=600,height=400,left=100'); return false;\" type=\"submit\" name=\"preview\" value=\"preview in file\" title=\"\">&nbsp;";
				echo "<input type=\"checkbox\" name=\"chromatic_turns\"";
				if($chromatic_turns) echo " checked";
				echo ">&nbsp;➡&nbsp;make them chromatic<br />";
				}
			else $ignore_turns = FALSE;
			if($found_fermata) {
				echo "<input type=\"checkbox\" name=\"ignore_fermata\"";
				if($ignore_fermata) echo " checked";
				echo ">&nbsp;<span class=\"red-text\">➡</span> Ignore fermata (some have been found in this score)";
				$this_link_preview = $link_preview."&filter=fermata";
				$window_name = $upload_filename."_fermata";
				echo "&nbsp;<input class=\"produce\" onclick=\"window.open('".$this_link_preview."','".$window_name."','width=600,height=400,left=50'); return false;\" type=\"submit\" name=\"preview\" value=\"preview in file\" title=\"\"><br />";
				}
			else $ignore_fermata = FALSE;
			if($found_arpeggio) {
				echo "<input type=\"checkbox\" name=\"ignore_arpeggios\"";
				if($ignore_arpeggios) echo " checked";
				echo ">&nbsp;<span class=\"red-text\">➡</span> Ignore arpeggios (some have been found in this score)";
				$this_link_preview = $link_preview."&filter=arpeggio";
				$window_name = $upload_filename."_arpeggio";
				echo "&nbsp;<input class=\"produce\" onclick=\"window.open('".$this_link_preview."','".$window_name."','width=600,height=400,left=0'); return false;\" type=\"submit\" name=\"preview\" value=\"preview in file\" title=\"\"><br />";
				}
			else $ignore_arpeggios = FALSE;
			if($found_slur) {
				echo "<input type=\"checkbox\" name=\"include_slurs\"";
				if($include_slurs) echo " checked";
				echo ">&nbsp;<span class=\"red-text\">➡</span> Interpret slurs (some have been found in this score)";
				$this_link_preview = $link_preview."&filter=slur";
				$window_name = $upload_filename."_slur";
				echo "&nbsp;<input class=\"produce\" onclick=\"window.open('".$this_link_preview."','".$window_name."','width=600,height=400,left=0'); return false;\" type=\"submit\" name=\"preview\" value=\"preview in file\" title=\"\"><br />";
				echo "&nbsp;&nbsp;&nbsp;… as extra duration (legato) = <input type=\"text\" style=\"border:none; text-align:center;\" name=\"slur_length\" size=\"2\" value=\"".$slur_length."\">&nbsp;%<br />";
				}
			else $include_slurs = FALSE;

			if($found_pedal_command OR $found_trill OR $found_arpeggio OR $found_mordent OR $found_turn OR $found_fermata OR $found_slur) echo "<hr>";
			echo "<input type=\"checkbox\" name=\"compress_overfull\"";
			if($compress_overfull) echo " checked";
			echo ">&nbsp;Keep the length of measures containing more notes than their time signature (these notes are played faster)<br />";
			echo "Extend duration of last measure by <input type=\"text\" style=\"border:none; text-align:center;\" name=\"extend_last_measure\" size=\"3\" value=\"".$extend_last_measure."\">% (100 % recommended)<br />";
			echo "<hr>";
			echo "Apply time randomization:<br />";
			for($i = 0;  $i < $number_parts; $i++) {
				$index = "apply_rndtime_".$i;
				if(!isset($apply_rndtime[$i])) $apply_rndtime[$i] = FALSE;
				echo "<input type=\"checkbox\" name=\"apply_rndtime_".$i."\"";
				if($apply_rndtime[$i]) echo " checked";
				$index = "rndtime_".$i;
				if(!isset($rndtime[$i])) $rndtime[$i] = 20;
				echo ">&nbsp;<input type=\"text\" style=\"border:none; text-align:center;\" name=\"rndtime_".$i."\" size=\"3\" value=\"".$rndtime[$i]."\"> millisecond(s)";
				if($number_parts > 1) echo " in part ‘".$part_label[$i]."’";
				echo "<br />";
				}
			echo "Apply velocity randomization:<br />";
			for($i = 0;  $i < $number_parts; $i++) {
				$index = "apply_rndvel_".$i;
				if(!isset($apply_rndvel[$i])) $apply_rndvel[$i] = FALSE;
				echo "<input type=\"checkbox\" name=\"apply_rndvel_".$i."\"";
				if($apply_rndvel[$i]) echo " checked";
				$index = "rndvel_".$i;
				if(!isset($rndvel[$i])) $rndvel[$i] = 10;
				echo ">&nbsp;<input type=\"text\" style=\"border:none; text-align:center;\" name=\"rndvel_".$i."\" size=\"3\" value=\"".$rndvel[$i]."\"> (in range 0 to 127)";
				if($number_parts > 1) echo " in part ‘".$part_label[$i]."’";
				echo "<br />";
				}
			echo "<hr>";
			echo "<input type=\"checkbox\" name=\"ignore_dynamics\"";
			if($ignore_dynamics) echo " checked";
			echo ">&nbsp;Ignore dynamics (volume/velocity)<br />";
			if($found_breath) {
				echo "<input type=\"checkbox\" name=\"include_breaths\"";
				if($include_breaths) echo " checked";
				echo ">&nbsp;Include breaths (some have been found in this score)";
				$this_link_preview = $link_preview."&filter=breath";
				$window_name = $upload_filename."_breath";
				echo "&nbsp;<input class=\"produce\" onclick=\"window.open('".$this_link_preview."','".$window_name."','width=600,height=400,left=0'); return false;\" type=\"submit\" name=\"preview\" value=\"preview in file\" title=\"\"><br />";
				echo "&nbsp;&nbsp;&nbsp;… with breath length = <input type=\"text\" style=\"border:none; text-align:center;\" name=\"p_breath_length\" size=\"2\" value=\"".$p_breath_length."\">/<input type=\"text\" style=\"border:none; text-align:center;\" name=\"q_breath_length\" size=\"2\" value=\"".$q_breath_length."\"> beat(s)<br />";
				echo "&nbsp;&nbsp;&nbsp;… and breath tag = <input type=\"text\" style=\"border:none; text-align:center;\" name=\"breath_tag\" size=\"4\" value=\"".$breath_tag."\"><br />";
				}
			else $include_breaths = FALSE;
			echo "<input type=\"checkbox\" name=\"include_measures\"";
			if($include_measures) echo " checked";
			echo ">&nbsp;Insert measure numbers [—n—]<br />";
			echo "<hr>";
			echo "<input type=\"checkbox\" name=\"trace_ornamentations\"";
			if($trace_ornamentations) echo " checked";
			echo ">&nbsp;Trace ornamentations and arpeggios<br />";
			echo "<input type=\"checkbox\" name=\"list_corrections\"";
			if($list_corrections) echo " checked";
			echo ">&nbsp;Trace all corrections of this score<br />";
			echo "<input type=\"checkbox\" name=\"trace_tempo\"";
			if($trace_tempo) echo " checked";
			echo ">&nbsp;Trace tempo variations of this score<br />";
			if($measures['min'] == 0) $min = '';
			else $min = $measures['min'];
			if($measures['max'] == 0) $max = '';
			else $max = $measures['max'];
			echo "<input type=\"checkbox\" name=\"trace_measures\"";
			if($trace_measures) echo " checked";
			echo ">&nbsp;Trace measures <input type=\"text\" style=\"border:none; text-align:center;\" name=\"measure_min\" size=\"4\" value=\"".$min."\"> to <input type=\"text\" style=\"border:none; text-align:center;\" name=\"measure_max\" size=\"4\" value=\"".$max."\"><br />";
			echo "<hr>";
			echo "<input type=\"checkbox\" name=\"delete_current\">&nbsp;Delete current data<br />";
			echo "<input type=\"hidden\" name=\"upload_filename\" value=\"".$upload_filename."\">";
			echo "<input type=\"hidden\" name=\"number_parts\" value=\"".$number_parts."\">";
			echo "<span class=\"red-text\">➡</span> Now, select parts and <input class=\"produce\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"select_parts\" value=\"CONVERT\">&nbsp;or&nbsp;<input class=\"edit\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"cancel\" value=\"QUIT IMPORTING\">";
			echo "</div>";
			// note 39
			if($found_pedal_command AND $reload_musicxml) {
				for($i = 0; $i < $number_parts; $i++) {
					if(!isset($sustain_controler[$i]) OR !isset($sustain_channel[$i])) {
					//	echo "<p>Switch error ".$i."</p>";
						continue;
						}
					$more_data = str_replace("_switch_on_sustain_part(".($i + 1).")"," _switchon(".$sustain_controler[$i].",".$sustain_channel[$i].") ",$more_data);
					$more_data = str_replace("_switch_off_sustain_part(".($i + 1).")"," _switchoff(".$sustain_controler[$i].",".$sustain_channel[$i].") ",$more_data);
					$more_data = str_replace("_switch_on_sostenuto_part(".($i + 1).")"," _switchon(".$sostenuto_controler[$i].",".$sostenuto_channel[$i].") ",$more_data);
					$more_data = str_replace("_switch_off_sostenuto_part(".($i + 1).")"," _switchoff(".$sostenuto_controler[$i].",".$sostenuto_channel[$i].") ",$more_data);
					$more_data = str_replace("_switch_on_soft_part(".($i + 1).")"," _switchon(".$soft_controler[$i].",".$soft_channel[$i].") ",$more_data);
					$more_data = str_replace("_switch_off_soft_part(".($i + 1).")"," _switchoff(".$soft_controler[$i].",".$soft_channel[$i].") ",$more_data);
					}
				}
			$new_convention = 0; // English note convention
			$need_to_save = TRUE;
			}
		}
	}

ENDLOADXML:
unset($_FILES['music_xml_import']);

if(isset($_POST['explode'])) {
	$content = decode_tags($_POST['thistext']);
	$content = str_replace("\r",chr(10),$content);
	do $content = str_replace(chr(10).chr(10).chr(10),chr(10).chr(10),$content,$count);
	while($count > 0);
	$table = explode(chr(10),$content);
	$newtable = array();
	$imax = count($table);
	$item = 1;
	$initial_controls = ''; $tie = 0;
	for($i = $start_line = 0; $i < $imax; $i++) {
		$line = trim($table[$i]);
		// if($line == '') continue;
		if(is_integer($pos1=strpos($line,"{"))) {
			if(is_integer($pos2=strpos($line,"[")) AND $pos2 < $pos1) $pos = $pos2;
			else $pos = $pos1;
			if($initial_controls == '') $initial_controls = trim(substr($line,0,$pos));
			$start_line = $i;
			}
		$line = str_replace($initial_controls,'',$line);
		$newline = $line;
		if(substr_count($line,'{') > 0) {
			$newline = '';
			$level_bracket = 0; $first = TRUE;
			for($j = 0; $j < strlen($line); $j++) {
				$c = $line[$j];
				if($j < (strlen($line) - 1) AND ctype_alnum($c) AND $line[$j+1] == '&') $tie++;
				if($j < (strlen($line) - 1) AND $c == '&' AND ctype_alnum($line[$j+1])) $tie--;
				if($c == '{') {
					if($item == 1 AND $level_bracket == 0) $newline .= "[item ".($item++)."] ".$initial_controls." ";
				//	if($level_bracket == 0 AND !$first) $newline .= $initial_controls." ";
					$first = FALSE;
					$level_bracket++;
					}
				$newline .= $c;
				if($c == '}') {
					$level_bracket--;
					if($level_bracket == 0 /* AND $tie >= 0 */) {
						$outside_expression = ' ';
						for($k = ($j + 1); $k < strlen($line); $k++) {
							$d = $line[$k];
							if($d == '{') break;
							$outside_expression .= $d;
							}
						$j = $k - 1;
						$newline .= "\n\n[item ".($item++)."] ".$initial_controls.$outside_expression;
						}
					}
				}
			}
	//	if($i <> $start_line) $newline = $initial_controls." ".$newline;
		$newtable[] = $newline;
		}
	$newcontent = implode("\n",$newtable);
	$newcontent = str_replace("[item ".($item-1)."] ".$initial_controls,'',$newcontent);
	$newcontent = str_replace("] \n","] ",$newcontent);
	$newcontent = str_replace("\n//","//",$newcontent);
	$no_save_midiresources = TRUE;
	$_POST['thistext'] = $newcontent;
	$_POST['savethisfile'] = TRUE;
	}

if(isset($_POST['implode'])) {
	$content = decode_tags($_POST['thistext']);
	$content = str_replace("\r",chr(10),$content);
	do $content = str_replace(chr(10).chr(10).chr(10),chr(10).chr(10),$content,$count);
	while($count > 0);
//	$content = preg_replace("/_scale\([^\)]+\)\s*/u",'',$content);
	do $content = str_replace("} ","}",$content,$count);
	while($count > 0);
	do $content = str_replace(" {","{",$content,$count);
	while($count > 0);
	do $content = str_replace("}\n\n","}\n",$content,$count);
	while($count > 0);
	$content = preg_replace("/\[item\s[^\]]+\]\s*/u",'',$content);
	// $content = preg_replace("/}\s{/u","} {",$content);
	$table = explode(chr(10),$content);
	$newtable = array();
	$imax = count($table);
	$initial_controls = '';
	for($i = $start_line = 0; $i < $imax; $i++) {
		$line = trim($table[$i]);
		$these_controls = '';
		if(is_integer($pos=strpos($line,"{"))) {
			$these_controls = trim(substr($line,0,$pos));
			if($initial_controls == '' AND $these_controls <> '') {
				$initial_controls = $these_controls;
				$start_line = $i;
				}
			}
		$line = str_replace($these_controls,'',$line);
		$these_controls = str_replace($initial_controls,'',$these_controls);
		$newtable[] = trim($these_controls." ".$line);
		}
	if($initial_controls <> '') $newtable[$start_line] = $initial_controls." ".$newtable[$start_line];
	$newcontent = implode("\n",$newtable);
	$newcontent = preg_replace("/}\s([^{]*){/u","} $1 {",$newcontent);
	$newcontent = str_replace("\n//","//",$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

if(isset($_POST['create_settings_file']) AND isset($_POST['new_settings_file']) AND $_POST['new_settings_file'] <> '') {
	$new_settings_file = trim($_POST['new_settings_file']);
	if($new_settings_file <> '') {
		$settings_file = good_name("se",$new_settings_file,'');
		$content = @file_get_contents($this_file,TRUE);
		$extract_data = extract_data(FALSE,TRUE,$content);
		create_settings_file_from_template($dir,$settings_file);
		$_POST['thistext'] = add_settings_to_content($extract_data['content'],$settings_file);
		$no_save_midiresources = TRUE;
		$need_to_save = TRUE;
		}
	}
	
if(isset($_GET['newsettings'])) {
	$settings_file = urldecode($_GET['newsettings']);
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	// 2026-12-19 add_settings_to_content() also removes a former "-se" line whose name contains '-' (the regular expressions used before didn't)
	$_POST['thistext'] = add_settings_to_content($extract_data['content'],basename($settings_file));
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	// Since 2026-12-19 settings_list.php reloads the page in its own tab; "newtab" only if that tab had been closed
	if(isset($_GET['newtab'])) {
		$error_mssg .= "<br /><span class=\"red-text\">WARNING: this is a new tab/window. Close the previous one to avoid mixing versions!</span><br />";
		$error = TRUE;
		}
	echo "<script>history.replaceState(null,'',".json_encode($url_this_page).");</script>";
	}

if(isset($_POST['use_convention'])) {
	$new_convention = use_convention($this_file);
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	echo "<div class=\"warning\">👉 Current note convention for this data will now be <span class=\"red-text\">‘".ucfirst(note_convention(intval($new_convention)))."’</span>. If necessary, change it in the settings file.</div>";
	}

if(isset($_POST['delete_chan'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_chan\([^\)]+\)/u",' ',$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

if(isset($_POST['delete_ins'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_ins\([^\)]+\)/u",' ',$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

if(isset($_POST['delete_part'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_part\([^\)]+\)/u",' ',$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

if(isset($_POST['delete_tempo'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_tempo\([^\)]+\)/u",' ',$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}
	
if(isset($_POST['delete_volume'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_volume\([^\)]+\)/u",' ',$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}
	
if(isset($_POST['volume_velocity'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_volume\(([^\)]+)\)/u","_vel($1)",$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}
	
if(isset($_POST['velocity_volume'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_vel\(([^\)]+)\)/u","_volume($1)",$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}
	
if(isset($_POST['delete_velocity'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_vel\([^\)]+\)/u",' ',$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

if(isset($_POST['minimise_data'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$newcontent = str_replace("\r",'',$extract_data['content']);
	$xml = FALSE;
	$i_item = 0;
	$minimise_options = minimise_console_options($dir,$extract_data['settings'],$extract_data['tonality']);
	if(isset($_POST['trace_minimise'])) $trace_minimise = $_POST['trace_minimise'];
	else $trace_minimise = 0;
	// 2026-12-28 New algorithm, see minimise_item() at the end of this file. An item is a paragraph, possibly on several lines (see JoinItemLines() in "PlayThings.c").
	// Its minimised version is a new paragraph after it: on the next line, it would belong to the same item - by Claude
	$table = preg_split("/(\n[ \t]*(?=\n))/u",$newcontent,-1,PREG_SPLIT_DELIM_CAPTURE);
	foreach($table AS $i_paragraph => $paragraph) {
		if($i_paragraph % 2 == 1) continue; // Separator
		if(is_integer(strpos($paragraph,"<?xml"))) $xml = TRUE; // MusicXML score at the end of the file
		if($xml) continue;
		$item = '';
		foreach(explode("\n",$paragraph) AS $line) {
			$line = trim($line);
			if($line == '' OR strpos($line,"//") === 0 OR preg_match('/^(-[a-z][a-z]\.|[if]\s*\d|t\s+\d|[se]$)/u',$line)) continue; // Remarks, names of files and Csound scores
			$item .= $line." ";
			}
		if(!is_integer(strpos($item,"{")) OR is_integer(strpos($item,"…")) OR is_integer(strpos($item,"_rest"))) continue;
		$i_item++;
		$trace = ($i_item == $trace_minimise);
		if($i_item % 20 == 0) set_time_limit(300);
		if($trace) echo "<p><span class=\"green-text\">// The following is a trace of the minimisation of item #".$i_item."<br />// Read code in \"data.php\" minimise_item() for details<br />--------------------------</span></p><blockquote>";
		$minimise_item = minimise_item($item,$trace,$minimise_options);
		if($minimise_item['error'] <> '') echo "<p><span class=\"red-text\">Item #".$i_item." is not minimised:</span> ".htmlspecialchars($minimise_item['error'])."</p>";
		else if(!$minimise_item['skip']) $table[$i_paragraph] = rtrim($paragraph)."\n\n[".$minimised_token."] ".$minimise_item['line'];
		if($trace) echo "</blockquote><span class=\"green-text\">--------------------------<br />// End of trace </span></p>";
		}
	$newcontent = implode('',$table);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

if(isset($_POST['undo_minimise_data'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$newtable = array();
	foreach(explode("\n",$extract_data['content']) AS $line) {
		if(is_integer(strpos($line,"[".$minimised_token."]"))) {
			if(count($newtable) > 0 AND trim(end($newtable)) == '') array_pop($newtable); // Blank line inserted before the minimised version
			continue;
			}
		$newtable[] = $line;
		}
	$newcontent = implode("\n",$newtable);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

$change_velocity_average = $change_volume_average = 64;
$change_velocity_max = $change_volume_max = 127;
if(isset($_POST['change_velocity_average'])) $change_velocity_average = abs(intval($_POST['change_velocity_average']));
if(isset($_POST['change_velocity_max'])) $change_velocity_max = abs(intval($_POST['change_velocity_max']));
if(isset($_POST['change_volume_average'])) $change_volume_average = abs(intval($_POST['change_volume_average']));
if(isset($_POST['change_volume_max'])) $change_volume_max = abs(intval($_POST['change_volume_max']));

if(isset($_POST['apply_velocity_change'])) {
	if(isset($_POST['change_velocity_average']) AND $change_velocity_average > 0 AND isset($_POST['change_velocity_max']) AND $change_velocity_max > 0 AND $change_velocity_average < 128 AND $change_velocity_max < 128 AND $change_velocity_average <= $change_velocity_max) {
		$velocity_average = $_POST['velocity_average'];
		$velocity_max = $_POST['max_velocity'];
		$velocity_min = $change_velocity_min = 0;
		$quad = TRUE;
		$quadratic_mapping = quadratic_mapping($velocity_min,$velocity_average,$velocity_max,$change_velocity_min,$change_velocity_average,$change_velocity_max);
		$a = $quadratic_mapping['a'];
		$b = $quadratic_mapping['b'];
		$c = $quadratic_mapping['c'];
		$y_prime1 = $quadratic_mapping['y_prime1'];
		$y_prime3 = $quadratic_mapping['y_prime3'];
		if($y_prime1 < 0 OR $y_prime3 < 0) { // Quadratic regression is not monotonous
			$quad = FALSE;
			$a1 = $change_velocity_average / $velocity_average;
			if($velocity_max > $velocity_average) $a2 = ($change_velocity_max - $change_velocity_average) / ($velocity_max - $velocity_average);
			else $a2 = 0;
			$b2 = $change_velocity_average;
			}
		$content = @file_get_contents($this_file,TRUE);
		$extract_data = extract_data(FALSE,TRUE,$content);
		$data = $extract_data['content'];
		$pos1 = 0; $done = array(); $said = FALSE;
		while(is_integer($pos1=strpos($data,"_vel(",$pos1))) {
			if(!is_integer($pos2=strpos($data,")",$pos1 + 4))) break;
			$this_value = substr($data,$pos1 + 5,$pos2 - $pos1 - 5);
			if($quad) $new_value = round($a * $this_value * $this_value + $b * $this_value + $c);
			else {
				if($this_value <= $velocity_average) $new_value = round($a1 * $this_value);
				else $new_value = round($a2 * ($this_value - $velocity_average) + $b2);
				}
			$new_control = "_vel(".$new_value.")";
			if(!$said) {
				if($quad) echo "<p><b>Velocity changed using quadratic mapping:</b></p>";
				else echo "<p><b>Velocity changed using linear mapping (because quadratic is not monotonous):</b></p>";
				}
			$said = TRUE;
			if(!isset($done[$new_value])) echo "_vel(".$this_value.") --> _vel(".$new_value.")<br />";
			$done[$new_value] = TRUE;
			$d1 = substr($data,0,$pos1);
			$d2 = substr($data,$pos2 +  1,strlen($data) - $pos2 - 1);
			$data = $d1.$new_control.$d2;
			$pos1 = $pos2 + strlen($new_control) + 2;
			}
		$_POST['thistext'] = $data;
		$need_to_save = TRUE;
		}
	else echo "<p><span class=\"red-text\">➡ Modified values of velocity “".$_POST['change_velocity_average']."” and “".$_POST['change_velocity_max']."” are missing or out of range!</span></p>";
	}

if(isset($_POST['apply_volume_change'])) {
	if(isset($_POST['change_volume_average']) AND $change_volume_average > 0 AND isset($_POST['change_volume_max']) AND $change_volume_max > 0 AND $change_volume_average < 128 AND $change_volume_max < 128 AND $change_volume_average <= $change_volume_max) {
		$volume_average = $_POST['volume_average'];
		$volume_max = $_POST['volume_max'];
		$volume_min = $change_volume_min = 0;
		$quad = TRUE;
		$quadratic_mapping = quadratic_mapping($volume_min,$volume_average,$volume_max,$change_volume_min,$change_volume_average,$change_volume_max);
		$a = $quadratic_mapping['a'];
		$b = $quadratic_mapping['b'];
		$c = $quadratic_mapping['c'];
		$y_prime1 = $quadratic_mapping['y_prime1'];
		$y_prime3 = $quadratic_mapping['y_prime3'];
		if($y_prime1 < 0 OR $y_prime3 < 0) { // Quadratic regression is not monotonous
			$quad = FALSE;
			$a1 = $change_volume_average / $volume_average;
			if($volume_max > $volume_average) $a2 = ($change_volume_max - $change_volume_average) / ($volume_max - $volume_average);
			else $a2 = 0;
			$b2 = $change_volume_average;
			}
		$content = @file_get_contents($this_file,TRUE);
		$extract_data = extract_data(FALSE,TRUE,$content);
		$data = $extract_data['content'];
		$pos1 = 0; $done = array(); $said = FALSE;
		while(is_integer($pos1=strpos($data,"_volume(",$pos1))) {
			if(!is_integer($pos2=strpos($data,")",$pos1 + 7))) break;
			$this_value = substr($data,$pos1 + 8,$pos2 - $pos1 - 8);
			if($quad) $new_value= round($a * $this_value * $this_value + $b * $this_value + $c);
			else {
				if($this_value <= $volume_average) $new_value = round($a1 * $this_value);
				else $new_value = round($a2 * ($this_value - $volume_average) + $b2);
				}
			$new_control = "_volume(".$new_value.")";
			if(!$said) {
				if($quad) echo "<p><b>Volume changed using quadratic mapping:</b></p>";
				else echo "<p><b>Volume changed using linear mapping (because quadratic is not monotonous):</b></p>";
				}
			$said = TRUE;
			if(!isset($done[$new_value])) echo "_volume(".$this_value.") --> _volume(".$new_value.")<br />";
			$done[$new_value] = TRUE;
			$d1 = substr($data,0,$pos1);
			$d2 = substr($data,$pos2 +  1,strlen($data) - $pos2 - 1);
			$data = $d1.$new_control.$d2;
			$pos1 = $pos2 + strlen($new_control) + 2;
			}
		$_POST['thistext'] = $data;
		$need_to_save = TRUE;
		}
	else echo "<p><span class=\"red-text\">➡ Modified values of volume “".$_POST['change_volume_average']."” and “".$_POST['change_volume_max']."” are missing or out of range!</span></p>";
	}
	
if(isset($_POST['apply_changes_instructions'])) {
	$content = @file_get_contents($this_file,TRUE);
	$newcontent = apply_changes_instructions($content);
	$_POST['thistext'] = str_replace("@&",'',$newcontent);
	$need_to_save = TRUE;
	}

if(isset($_POST['set_csound_file']) AND isset($_POST['new_csound_file']) AND $_POST['new_csound_file'] <> '') {
	// "Change instruments": the selected "-cs" file is added on top of the data (2026-11-18)
	// or the selected "-sc" file in real-time SuperCollider (2026-11-21), replacing the line of another file of the same kind
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$_POST['thistext'] = add_csound_resource_to_content($extract_data['content'],basename($_POST['new_csound_file']),isset($_POST['change_for_osc']));
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

// 2026-11-24 Python program receiving real-time OSC ("-py.NAME" line), chosen on the panel of real-time OSC (oscrt_program_line())
if(isset($_POST['set_python_file']) AND isset($_POST['new_python_file'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$_POST['thistext'] = add_python_to_content($extract_data['content'],($_POST['new_python_file'] == "-") ? '' : basename($_POST['new_python_file']));
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

$refresh_file = $temp_dir."trace_".my_session_id()."_".$filename."_midiport_refresh";
if(isset($_POST['savemidiport'])) {
	save_midiressources($filename,TRUE);
	$save_warning = saved_file_alert($filename."_midiport");
	@unlink($refresh_file);
	}

if($need_to_save OR isset($_POST['savethisfile'])) {
	$save_warning = saved_file_alert($filename);
	if(isset($_POST['thistext'])) $content = $_POST['thistext'];
	$file_format = $default_output_format;
	if(isset($data_file_format[$filename])) $file_format = $data_file_format[$filename];
//	else $content = '';
	if($more_data <> '') $content = $more_data."\n\n".$content;
	$content = preg_replace("/ +/u",' ',$content);
	save($this_file,$filename,$top_header,$content);
	if(isset($_POST['savethisfile'])) $the_warning .= timebase_declarations_warning($content); // 2026-11-26
	// Real-time Csound uses the MIDI ports for interaction, e.g. _script(wait for C3 channel 1)
	if(($file_format == "rtmidi" OR $file_format == "csoundrt" OR $file_format == "scrt" OR $file_format == "osc") AND !$no_save_midiresources) {
		if(file_exists($refresh_file)) {
			read_midiressources($filename);
			store_midiressources($filename);
			@unlink($refresh_file);
			}
		else save_midiressources($filename,FALSE);
		}
	unset($_POST['minimise_set']);
	if(isset($_POST['savethisfile']) AND file_exists($music_xml_file)) unlink($music_xml_file); // Added 2025-12-15
	echo "<script>clearsave();</script>";
	}
else read_midiressources($filename);

$upload_message = upload_project("data");
if($upload_message <> '') $need_to_save = FALSE;
$undo_upload_project_message = undo_upload_project();

try_create_new_file($this_file,$filename);
/* echo "this_file = ".$this_file." permissions = ".$permissions."<br >";
chmod($this_file,"0775"); 
exec("chmod 755 ".$this_file); */
$content = @file_get_contents($this_file);
if($content === FALSE) ask_create_new_file($url_this_page,$filename);
if(MB_CONVERT_OK) $content = mb_convert_encoding($content,'UTF-8','UTF-8');

$metronome = 0;
$nature_of_time = $time_structure = $objects_file = $csound_file = $tonality_file = $tonality_file = $alphabet_file = $data_file = $settings_file = $orchestra_file = $interaction_file = $midisetup_file = $timebase_file = $keyboard_file = $glossary_file = '';
$extract_data = extract_data(FALSE,TRUE,$content);
echo "<p class=\"green-text\">".$extract_data['headers']."</p>";
$content = $extract_data['content'];
$alphabet_file = $extract_data['alphabet'];
$grammar_file = $extract_data['grammar'];
$objects_file = $extract_data['objects'];
$csound_file = $extract_data['csound'];
$sc_file = $extract_data['supercollider']; // 2026-11-20 SuperCollider resource ('-sc' file)
$python_file = $extract_data['python']; // 2026-11-24 Python program receiving real-time OSC ('-py.NAME' line)
$tonality_file = $extract_data['tonality'];
$settings_file = $extract_data['settings'];
$orchestra_file = $extract_data['orchestra'];
$interaction_file = $extract_data['interaction'];
$midisetup_file = $extract_data['midisetup'];
$timebase_file = $extract_data['timebase'];
$keyboard_file = $extract_data['keyboard'];
$glossary_file = $extract_data['glossary'];
$metronome = $extract_data['metronome'];
$time_structure = $extract_data['time_structure'];
if($time_structure == "striated") $nature_of_time = STRIATED;
if($time_structure == "smooth") $nature_of_time = SMOOTH;
$grammar_has_templates = $extract_data['templates'];
$found_elsewhere = FALSE;
if($alphabet_file <> '' AND $objects_file == '') {
	$objects_file = get_name_so_file($dir.$alphabet_file);
	if($objects_file <> '') $found_elsewhere = TRUE;
	}
$found_orchestra_in_instruments = FALSE;
if($csound_file <> '') {
	if(file_exists($dir.$csound_file))
		move_to_csound_resources($dir,$csound_file);
	$csound_orchestra = get_orchestra_filename(csound_resource_path($csound_file));
	if($csound_orchestra <> '') $found_orchestra_in_instruments = TRUE;
	}
else $csound_orchestra = '';
echo "<input type=\"hidden\" name=\"settings_file\" value=\"".$settings_file."\">";
echo "<input type=\"hidden\" name=\"csound_file\" value=\"".$csound_file."\">";
echo "<input type=\"hidden\" name=\"tonality_file\" value=\"".$tonality_file."\">";
echo "<input type=\"hidden\" name=\"alphabet_file\" value=\"".$alphabet_file."\">";
echo "<input type=\"hidden\" name=\"grammar_file\" value=\"".$grammar_file."\">";
echo "<input type=\"hidden\" name=\"objects_file\" value=\"".$objects_file."\">";
echo "<input type=\"hidden\" name=\"new_convention\" value=\"".$new_convention."\">";
$show_production = $trace_production = $non_stop_improvize = $p_clock = $q_clock = $striated_time = $max_time_computing = $produce_all_items = $random_seed = $quantization = $time_resolution = 0;
$compute_while_playing = TRUE;
$trace_production = FALSE;
$note_convention = '';
$csound_default_orchestra = '';
$diapason = 440; $C4key = 60;
$found_orchestra_in_settings = $quantize = FALSE;
$trace_capture_analysis = TRUE;
$minimum_period = 200; // milliseconds
$advance_time = 10; // seconds
$trace_minimise = FALSE;
$dir_base = str_replace($bp_application_path,'',$dir);
$url_settings = "settings.php?file=".urlencode($dir_base.$settings_file);
if($settings_file <> '' AND file_exists($dir.$settings_file)) {
	convert_to_json($dir,$settings_file);
	if(!$bad_settings) {
		$content_json = @file_get_contents($dir.$settings_file,TRUE);
		$settings = json_decode($content_json,TRUE);
		$show_production = $settings['DisplayProduce']['value'];
		if(isset($settings['TraceProduce']['value']))
			$trace_production = $settings['TraceProduce']['value'];
		$note_convention = $settings['NoteConvention']['value'];
		$non_stop_improvize = $settings['Improvize']['value'];
		$max_items = $settings['MaxItemsProduce']['value'];
		$p_clock = $settings['Pclock']['value'];
		$q_clock = $settings['Qclock']['value'];
		$max_time_computing = $settings['MaxConsoleTime']['value'];
		$produce_all_items = $settings['AllItems']['value'];
		if(isset($settings['ComputeWhilePlay']['value'])) $compute_while_playing = $settings['ComputeWhilePlay']['value'];
		else $compute_while_playing = TRUE;
		if(trim($compute_while_playing) == '') $compute_while_playing = FALSE;
		if(isset($settings['AdvanceTime']['value'])) $advance_time = $settings['AdvanceTime']['value'];
		else $compute_while_playing = TRUE;
		$diapason = $settings['A4freq']['value'];
		$C4key = $settings['C4key']['value'];
		$time_resolution = $settings['Time_res']['value'];
		$quantization = $settings['Quantization']['value'];
		$quantize = $settings['Quantize']['value'];
		$nature_of_time_settings = $settings['Nature_of_time']['value'];
		if(isset($settings['TraceMinimise']['value'])) $trace_minimise = $settings['TraceMinimise']['value'];
		if(isset($settings['MinPeriod']['value'])) $minimum_period = intval($settings['MinPeriod']['value']);
		if(isset($settings['TraceCaptureAnalysis']['value'])) $trace_capture_analysis = intval($settings['TraceCaptureAnalysis']['value']);
		}
	else {
		$time_resolution = 10;
		$quantization = 10;
		$quantize = TRUE;
		$nature_of_time_settings = STRIATED;
		$p_clock = $q_clock = 1;
		$non_stop_improvize = FALSE;
		}
	}
// if($quantization == 0) $quantize = FALSE;

if(!isset($_POST['analyze_tonal'])) {
	echo "<div style=\"padding:1em; width:680px;\" class=\"thinborder2\">";
	if($settings_file == '' OR !file_exists($dir.$settings_file)) {
		$time_resolution = 10; //  10 milliseconds by default
		$metronome =  60;
		$p_clock = $q_clock = 1;
		$nature_of_time = STRIATED;
		if($time_structure <> '')
			echo "⏱ Metronome (time base) is not specified by a ‘-se’ file. It will be set to <span class=\"red-text\">60</span> beats per minute. Time structure may be changed in data.<br />";
		else
			echo "⏱ Metronome (time base) is not specified by a ‘-se’ file. It will be set to <span class=\"red-text\">60</span> beats per minute.<br />";
		echo "•&nbsp;Time resolution = <span class=\"red-text\">".$time_resolution."</span> millisecond(s) (by default)<br />";
		echo "•&nbsp;No quantization<br />";
		}
	else {
		echo "<input class=\"edit\"  style=\"float:right;\" type=\"submit\" name=\"editsettings\" onclick=\"event.preventDefault(); if(checksaved()) {window.open('".nice_url($url_settings)."','".$settings_file."','width=800,height=800,left=100'); return false;}\" value=\"⚙️ EDIT ‘".begin_with(20,$settings_file)."’\">";
		if($p_clock > 0 AND $q_clock > 0) {
			$metronome_settings = 60 * $q_clock / $p_clock;
			}
		else $metronome_settings = 0;
		if($metronome > 0 AND $metronome <> $metronome_settings) {
			echo "➡&nbsp;Metronome = <span class=\"red-text\">".$metronome_settings."</span> beats/mn";
			if(!$bad_settings) echo " as per<br /><span class=\"green-text\">‘".$settings_file."’</span> but it may be changed in data.";
			echo "<br />";
			}
		if($metronome_settings > 0) $metronome = $metronome_settings;
		if($metronome <> intval($metronome)) $metronome = sprintf("%.3f",$metronome);
		$nature_of_time = $nature_of_time_settings;
		if($metronome > 0.) {
			echo "⏱ Metronome = <span class=\"red-text\">".$metronome."</span> beats/mn";
			if(!$bad_settings) echo " as per <span class=\"green-text\">‘".$settings_file."’</span>";
			echo "<br />";
			}
		if($time_resolution > 0) {
			echo "•&nbsp;Time resolution = <span class=\"red-text\">".$time_resolution."</span> millisecond(s)";
			if(!$bad_settings) echo " as per <span class=\"green-text\">‘".$settings_file."’</span>";
			echo "<br />";
			}
		if($quantize) {
			echo "•&nbsp;Quantization = <span class=\"red-text\">".$quantization."</span> millisecond(s)";
			if(!$bad_settings) echo " as per <span class=\"green-text\">‘".$settings_file."’</span>";
			if($time_resolution > $quantization) echo "&nbsp;<span class=\"red-text\">➡</span>&nbsp;may be raised to <span class=\"red-text\">".$time_resolution."</span>&nbsp;ms…";
			echo "<br />";
			}
		else echo "•&nbsp;No quantization<br />";
		}
	echo "•&nbsp;Time structure is <span class=\"red-text\">".nature_of_time($nature_of_time)."</span> by default but it may be changed in data<br />";
	/* if($max_time_computing > 0) {
		echo "• Max console computation time is set to <span class=\"red-text\">".$max_time_computing."</span> seconds by <span class=\"green-text\">‘".$settings_file."’</span>";
		if($max_time_computing < 10) echo "&nbsp;<span class=\"red-text\">➡</span>&nbsp;probably too small!";
		if($max_time_computing > 3600) {
			echo "<br /><span class=\"red-text\">➡</span>&nbsp;reduced to <span class=\"red-text\">3600</span> seconds";
			$max_time_computing = 3600;
			}
		echo "<br />";
		} */
	if(!$compute_while_playing) {
		echo "• <span class=\"red-text\">Warning:</span> Compute while playing is <span class=\"red-text\">OFF</span> and Advance time = <span class=\"red-text\">".$advance_time."</span> seconds";
		if($advance_time < 1) echo " (<span class=\"red-text\">maybe too small</span>)";
		echo "<br />";
		}
	if($found_elsewhere AND $objects_file <> '') echo "• <span class=\"red-text\">Sound-object prototype</span> file = <span class=\"green-text\">‘".$objects_file."’</span> found in <span class=\"green-text\">‘".$alphabet_file."’</span><br />";
	if($note_convention <> '') echo "• Note convention is <span class=\"red-text\">".strtoupper(note_convention(intval($note_convention)))."’</span> as per <span class=\"green-text\">".$settings_file."’</span>";
	else {
		echo "• Note convention is <span class=\"red-text\">ENGLISH</span> by default";
		}
	// 2026-11-25 No ticks in smooth time: _smooth or _striated in data, otherwise the settings
	$smooth_time = ($time_structure == "smooth" OR ($time_structure <> "striated" AND $nature_of_time == SMOOTH));
	if($timebase_file <> '' AND !$smooth_time) echo "<br />".play_ticks_checkbox("data",$filename,$url_this_page);
	echo "</div><br />";
	}

if(!isset($output_folder) OR $output_folder == '')
    $output_folder = "my_output";
$output = $bp_application_path.SLASH.$output_folder;
do $output = str_replace(SLASH.SLASH,SLASH,$output,$count);
while($count > 0);
if(!file_exists($output)) {
    echo "<p><span class=\"red-text\">Created folder:</span><span class=\"green-text\"> ".$output."</span><br />";
   	if(!mkdir($output,0775, true))
        error_log("Failed to create directory '{$temp_dir}' with error: " . error_get_last()['message']);
	else
        chmod($output,0775); // Double-check permissions
    }
$default_output_name = str_replace("-da.",'',$filename);
$default_output_name = str_replace(".bpda",'',$default_output_name);
$file_format = $default_output_format;
if(isset($data_file_format[$filename])) $file_format = $data_file_format[$filename];
if(isset($_POST['new_file_format'])) {
	$file_format = $_POST['new_file_format'];
	if($file_format == "rtmidi" OR $file_format == "csoundrt" OR $file_format == "scrt" OR $file_format == "osc") read_midiressources($filename);
	$no_save_midiresources = TRUE;
	}
save_settings2("data_file_format",$filename,$file_format); // To _settings.php
$output_file = $default_output_name;
if(isset($_POST['output_file'])) {
	$output_file = $_POST['output_file'];
	$output_file = fix_new_name($output_file,TRUE);
	}
$output_file = add_proper_extension($file_format,$output_file);
// echo "<p>output_file = ".$output_file."</p>";

if($midi_player <> "SpessaSynth" AND !is_connected() AND $file_format == "midi") {
	echo "<p style=\"color:red;\">➡ Cannot find the MIDI file player “midijs.net”… Are you connected to Internet?</p>";
	}

$project_name = preg_replace("/\.[a-z]+$/u",'',$output_file);
$result_file = $bp_application_path.$output_folder.SLASH.$project_name."-result.html";

$content = show_instruments_and_scales($dir,$objects_file,$content,$url_this_page,$filename,$file_format,$csound_orchestra);

if(!isset($_POST['analyze_tonal'])) {
	echo "<div style=\"float:right; padding-right:6px; padding-left:6px; background-color:transparent;\">";
	$csound_is_responsive = check_csound(TRUE); // Inside the form opened at the top of the page
	check_supercollider(); // 2026-11-21
	if($file_format == "osc") check_osc($python_file <> ''); // 2026-11-24 Python and the OSC resource folder
	watchdog_notice(); // 2026-11-22
	link_to_tonality();
	echo "</div>";
	}

if(!isset($_POST['analyze_tonal'])) {
	echo "<table id=\"topedit\" cellpadding=\"8px;\" class=\"thinborder\" style=\"width:1%;\"><tr >";
	echo "<td id=\"topmidiports\" style=\"width:1%;\">"; // 2026-11-21 Both columns are as narrow as their content allows
	if($file_format <> "rtmidi" AND $file_format <> "csoundrt" AND $file_format <> "scrt" AND $file_format <> "osc") {
		for($i = 0; $i < $NumberMIDIoutputs; $i++) {
			echo "<input type=\"hidden\" name=\"MIDIoutput_".$i."\" value=\"".$MIDIoutput[$i]."\">";
			echo "<input type=\"hidden\" name=\"MIDIoutputname_".$i."\" value=\"".$MIDIoutputname[$i]."\">";
			}
		for($i = 0; $i < $NumberMIDIinputs; $i++) {
			echo "<input type=\"hidden\" name=\"MIDIinput_".$i."\" value=\"".$MIDIinput[$i]."\">";
			echo "<input type=\"hidden\" name=\"MIDIinputname_".$i."\" value=\"".$MIDIinputname[$i]."\">";
			}
		echo "<p>Name of output file (with proper extension):<br />";
		echo "<input type=\"text\" name=\"output_file\" size=\"25\" value=\"".$output_file."\">&nbsp;";
		echo "</p>";
		if($file_format == "csound") {
			echo "<p>";
			csound_orchestra_line($csound_orchestra,$csound_file);
			echo "</p>";
			}
		midi_ports_width_placeholder(); // 2026-11-22 Same width as with MIDI ports
		}
	else if($file_format == "csoundrt") {
		// Real-time Csound: notes are played by Csound, MIDI ports are used for interaction
		echo "<input type=\"hidden\" name=\"output_file\" value=\"".$output_file."\">";
		csoundrt_panel($csound_orchestra,$csound_file);
		display_midi_ports($filename,$interaction_file);
		}
	else if($file_format == "osc") {
		// Real-time OSC: notes are sent to a program such as Max or Pd, MIDI ports are used for interaction
		echo "<input type=\"hidden\" name=\"output_file\" value=\"".$output_file."\">";
		oscrt_panel($sc_file,$csound_file,$python_file,"data",$filename,$url_this_page);
		display_midi_ports($filename,$interaction_file);
		}
	else if($file_format == "scrt") {
		// Real-time SuperCollider: notes are played by the SynthDefs, MIDI ports are used for interaction
		echo "<input type=\"hidden\" name=\"output_file\" value=\"".$output_file."\">";
		scrt_panel($sc_file,$csound_file);
		display_midi_ports($filename,$interaction_file);
		}
	else {
		echo "<input type=\"hidden\" name=\"output_file\" value=\"".$output_file."\">";
		display_midi_ports($filename,$interaction_file);
		}
	read_midiressources($filename);
	echo "</td>";
	echo "<td id=\"topmidiports\" style=\"vertical-align:middle; width:1%;\"><p style=\"text-align:left;\">";
	show_file_format_choice("data",$file_format,$url_this_page,$filename);
	echo "</p>";
	echo "</td>";
	// if($file_format == "rtmidi") filter_form();
	echo "</tr>";
	echo "</table>";
	}

$result_upload = upload_related($dir);
if($result_upload <> '') echo "<p>".$result_upload."</p>";

$link_options = ''; $upload_mssg = '';

// Only one warning generated by calls to upload_related_form() is displayed, because the 'fileInput' identifier must be unique

if($grammar_file <> '') {
	if(!file_exists($dir.$grammar_file)) {
		$upload_mssg .= upload_related_form($dir,$grammar_file,"grammar");
		$error = TRUE;
		}
	else $link_options .= "&grammar=".urlencode($dir.$grammar_file);
	}
if($alphabet_file <> '') {
	if(!file_exists($dir.$alphabet_file)) {
		$upload_mssg .= upload_related_form($dir,$alphabet_file,"alphabet");
		$error = TRUE;
		}
	else $link_options .= "&alphabet=".urlencode($dir.$alphabet_file);
	}
if($settings_file <> '') {
	if(!file_exists($dir.$settings_file)) {
		$upload_mssg .= upload_related_form($dir,$settings_file,"settings");
		$error = TRUE;
		}
	else $link_options .= "&settings=".urlencode($dir.$settings_file);
	}
if($objects_file <> '') {
	if(!file_exists($dir.$objects_file)) {
		$upload_mssg .= upload_related_form($dir,$objects_file,"objects");
		$error = TRUE;
		}
	else $link_options .= "&objects=".urlencode($dir.$objects_file);
	}
if($timebase_file <> '') {
	if(!file_exists(timebase_dir($dir).$timebase_file)) {
		$upload_mssg .= upload_related_form(timebase_dir($dir),$timebase_file,"timebase");
		$error = TRUE;
		}
	else {
		$link_options .= "&timebase=".urlencode(timebase_dir($dir).$timebase_file);
		if(!play_ticks("data",$filename)) $link_options .= "&mute_ticks=1"; // 2026-11-25 "Play ticks" unchecked
		if(!empty($smooth_time)) $link_options .= "&smooth_time=1"; // 2026-12-15 produce.php doesn't announce ticks
		}
	}
if($glossary_file <> '') { // 2026-12-06 Glossary: definitions of variables, replaced when items are played (produce.php)
	if(!file_exists($dir.$glossary_file)) echo "<p>⚠️ <span class=\"red-text\">WARNING:</span> <span class=\"green-text\">‘".$glossary_file."’</span> was not found: the variables it defines will not be played</p>";
	else $link_options .= "&glossary=".urlencode($dir.$glossary_file);
	}
if($interaction_file <> '') { // 2026-12-04 Interaction file, used in real time with a MIDI input (produce.php)
	if(!file_exists($dir.$interaction_file)) echo "<p>⚠️ <span class=\"red-text\">WARNING:</span> <span class=\"green-text\">‘".$interaction_file."’</span> was not found: MIDI interactions will be ignored</p>";
	else $link_options .= "&interaction=".urlencode($dir.$interaction_file);
	}
if($keyboard_file <> '') {
	if(!file_exists($dir.$keyboard_file)) {
		$upload_mssg .= upload_related_form($dir,$keyboard_file,"keyboard");
		$error = TRUE;
		}
	}
if($sc_file <> '') {
	// 2026-11-21 The '-sc' file is only used in real-time SuperCollider and OSC: other formats use the '-cs' file
	if(!file_exists(resource_path("supercollider",$sc_file))) {
		if($file_format == "scrt" OR $file_format == "osc") $upload_mssg .= "<br /><span class=\"red-text\">WARNING:</span> <span class=\"green-text\">".$sc_file."</span> not found in ‘supercollider_resources’<br />";
		}
	else $link_options .= "&sc_file=".urlencode($sc_file);
	}
if($csound_file <> '') {
	if(!file_exists(csound_resource_path($csound_file))) {
		$upload_mssg .= "<br /><span class=\"red-text\">WARNING:</span> <span class=\"green-text\">".$csound_file."</span> not found<br />";
		$error = TRUE;
		}
	else {
		$link_options .= "&csound_file=".urlencode($csound_file);
		if(($file_format == "csound" OR $file_format == "csoundrt") AND file_exists(csound_resource_path($csound_orchestra))) $link_options .= "&csound_orchestra=".urlencode($csound_orchestra);
		if($file_format == "osc" AND !oscrt_csound_wanted("data",$filename)) $link_options .= "&osc_csound=0"; // 2026-11-29 "Sounds with real-time Csound" unchecked
		}
	}
if($tonality_file <> '') {
	if(!file_exists(tonality_resource_path($tonality_file))) {
		$upload_mssg .= "<br /><span class=\"red-text\">WARNING: </span><span class=\"green-text\">".tonality_resource_path($tonality_file)."</span> not found<br />";
		$error = TRUE;
		}
	else {
		$link_options .= "&tonality_file=".urlencode($tonality_file);
		}
	}

$link_options .= "&here=".urlencode($dir.$filename);

if($error_mssg <> '') {
	echo "<p>".$error_mssg."</p>";
	}
if($upload_mssg <> '') echo "<blockquote class=\"attention\" style=\"width:50%;\">".$upload_mssg."</blockquote>";

if(intval($note_convention) <> intval($new_convention) AND $new_convention <> '')
	echo "<p><span class=\"red-text\">➡</span> WARNING: Note convention should be set to <span class=\"red-text\">‘".ucfirst(note_convention(intval($new_convention)))."’</span> in the <span class=\"green-text\">‘".$settings_file."’</span> settings file</p>";

if(!isset($_POST['analyze_tonal'])) {
	echo $save_warning;
	if($file_format == "csound") echo "<p>&nbsp;</p>";
	else {
		// 2026-11-21 As wide as its content, and at least as wide as the table of output formats above it (script below)
		echo "<br /><div id=\"capture_box\" class=\"thinborder\" style=\"display:inline-block; box-sizing:border-box; padding-left:0.5em; padding-right:0.5em;\">";
		echo "<input type=\"hidden\" name=\"capture_file\" value=\"".$capture_file."\">";
		if(file_exists($capture_file) AND is_capture_file($capture_file)) {
			$link_analyse_capture = "capture_analysis.php?data=".urlencode($capture_file)."&quantization=".$quantization."&minimum_period=".$minimum_period."&trace_capture_analysis=".$trace_capture_analysis;
			$window_name = "capture_analysis";
			$capture_file_name = "capture_".$today_date.".txt";
			echo "<p>👉 A well-formed captured MIDI data file is in place: <span class=\"green-text\">".$capture_file_name."</span><br />";
			echo "<input class=\"produce\" type=\"submit\" name=\"analyse_capture\" onclick=\"event.preventDefault(); window.open('".$link_analyse_capture."','".$window_name."','width=800,height=800,left=200'); return false;\" value=\"ANALYSE CAPTURED MIDI DATA\">";
			echo "<input type=\"hidden\" name=\"capture_file_name\" value=\"".$capture_file_name."\">";
			echo "&nbsp;<—&nbsp;<input type=\"submit\" name=\"download_capture_file\" value=\"DOWNLOAD\" class=\"save\">";
			echo "&nbsp;<—&nbsp;<input type=\"submit\" name=\"delete_capture_file\" value=\"DELETE\" class=\"trash\">";
			// 2026-12-03 The captured events transcribed as an imported MIDI file (capture_to_midi(), _midi_import.php) and added on top of the data
			echo "<br /><input class=\"produce\" type=\"submit\" name=\"transcribe_capture\" onclick=\"if(!checksaved()) return false;\" value=\"TRANSCRIBE TO POLYMETRIC NOTATION\">";
			echo "<span style=\"font-size:small;\">&nbsp;➡ added on top of the data";
			echo "<br /><input type=\"checkbox\" name=\"capture_only_input\"> only the events received from the input (not those played by the Bol Processor)";
			echo "<br /><input type=\"checkbox\" name=\"capture_performance\"> played by a person (tempo following the performer)</span>";
			echo "<br />";
			}
		else {
			echo "<p><input type=\"file\" name=\"uploaded_capture_file\" id=\"uploaded_capture_file\">";
			echo "<input class=\"save\" name=\"upload_capture_file\" type=\"submit\" value=\"<-- IMPORT CAPTURED MIDI DATA\">";
			if(file_exists($capture_file)) {
				echo "&nbsp;<—&nbsp;<input type=\"submit\" name=\"delete_capture_file\" value=\"DELETE\" class=\"trash\">";
				echo "<br /><span class=\"red-text\">👉 The current file of captured MIDI data is badly formed</span>";
				}
			echo "</p>";
			}
		echo "</div>";
		echo "<script>(function() { var t = document.getElementById('topedit'), d = document.getElementById('capture_box'); if(t && d) d.style.minWidth = t.offsetWidth + 'px'; })();</script>";
		}
	echo "<p id=\"downloadupload\"><button class=\"edit\" onclick=\"togglesearch(); return false;\">SEARCH & REPLACE</button>&nbsp;&nbsp;<button class=\"save\" onclick=\"toggledownload(); return false;\">DOWNLOAD / UPLOAD</button>";
	enter_notes_button($filename,$NumberMIDIinputs,$dir,$settings_file);
	echo "</p>";

	download_upload_project_form($dir,$filename,"data",$settings_file); find_replace_form();
	echo $upload_message; echo $undo_upload_project_message;

	echo "<br /><table border=\"0\" style=\"background-color:transparent;\"><tr style=\"background-color:transparent;\">";
	// echo "URL of this page = ".$url_this_page."<br />";
	echo "<td style=\"background-color:transparent;\">";

	echo "<div style=\"float:right; vertical-align:middle; background-color:transparent; text-align:right;\">";
	// 2026-12-01 Import a MIDI file (_midi_import.php) or a MusicXML file: a single file input, the type given by the extension
	echo "<div style=\"background-color:transparent; text-align:left;\">";
	echo "<button type=\"button\" class=\"save\" onclick=\"if(checksaved()) document.getElementById('import_file').click();\">Import MIDI or MusicXML file</button>";
	echo "<input id=\"import_file\" style=\"display:none;\" onchange=\"import_file_chosen(this);\" type=\"file\" name=\"import_file\" accept=\".mid,.midi,.musicxml,.xml\">";
	echo "&nbsp;<span id=\"import_file_name\" class=\"green-text\"></span>";
	echo "<span id=\"import_file_button\" style=\"display:none;\">&nbsp;<input type=\"submit\" onclick=\"if(!checksaved()) return false;\" class=\"save\" value=\"← IMPORT\"></span>";
	echo "<div id=\"import_file_warning\" class=\"red-text\" style=\"display:none;\">This is neither a MIDI file (.mid, .midi) nor a MusicXML file (.musicxml, .xml)!</div>";
	echo "<div id=\"import_midi_options\" style=\"display:none; font-size:small;\"><input type=\"checkbox\" name=\"midi_performance\"> played by a person (tempo following the performer)<br /><i>Transcribing may take a few minutes for a long piece</i></div>";
	echo "</div>";
	echo "<script>function import_file_chosen(input) { var name = input.files.length ? input.files[0].name : ''; var ext = name.split('.').pop().toLowerCase(); var midi = name != '' && (ext == 'mid' || ext == 'midi'); var xml = name != '' && (ext == 'musicxml' || ext == 'xml'); document.getElementById('import_file_name').textContent = name; document.getElementById('import_midi_options').style.display = midi ? 'block' : 'none'; document.getElementById('import_file_button').style.display = (midi || xml) ? 'inline' : 'none'; document.getElementById('import_file_warning').style.display = (name != '' && !midi && !xml) ? 'block' : 'none'; }</script>";
	echo "</div>";
	echo "<div style=\"text-align:left; background-color:transparent;\"><input id=\"saveButton\" class=\"save\" type=\"submit\" formaction=\"".$url_this_page."#topedit\" name=\"savethisfile\" value=\"SAVE ‘".begin_with(15,$filename)."’\"></div>";

	echo $the_warning; // If saving was impossible due to write permissions
	if($settings_file == '') {
		$new_settings_file = str_replace("-da.",'',$filename);
		$new_settings_file = str_replace(".bpda",'',$new_settings_file);
		$new_settings_file = "-se.".$new_settings_file;
		echo "<p>&nbsp;</p><p style=\"width:90%\" class=\"warning\"><span class=\"red-text\">➡</span> <input class=\"save\" onclick=\"if(checksaved()) window.open('settings_list.php?dir=".urlencode($dir)."&thispage=".urlencode($url_this_page)."','settingsfiles','width=400,height=400,left=100'); return false;\" type=\"submit\" title=\"Display settings file\" value=\"CHOOSE\"> a settings file or <input class=\"edit\" type=\"submit\" onclick=\"if(!checksaved()) return false; this.form.target='_self'; return true;\" name=\"create_settings_file\" formaction=\"".$url_this_page."\" value=\"CREATE\"> a new file named <input type=\"text\" name=\"new_settings_file\" size=\"25\" value=\"".$new_settings_file."\"></p>";
		}
	echo "<br /><textarea id=\"textArea\" name=\"thistext\" onchange=\"tellsave()\" rows=\"40\" style=\"width:690px;\">".$content."</textarea><br /><br />";
	// 2026-12-22 The buttons below the text are kept within the width of the textarea, on several lines: side by side they widened the column, pushing the right one (MINIMISE...) away
	echo "<div style=\"width:690px; display:flow-root; background-color:transparent;\">";
	echo "<div style=\"float:right; background-color:transparent;\"><input class=\"save big\" type=\"submit\" formaction=\"".$url_this_page."#textArea\" name=\"savethisfile\" value=\"SAVE ‘".begin_with(20,$filename)."’\"></div>";
	display_more_buttons($error,$content,$url_this_page,$dir,$grammar_file,$objects_file,$csound_file,$tonality_file,$alphabet_file,$data_file,$weights_file,$settings_file,$orchestra_file,$interaction_file,$midisetup_file,$timebase_file,$keyboard_file,$glossary_file);
	echo "</div>";
	}

$hide = FALSE;

if(isset($_POST['modify_velocity'])) {
	echo "<hr>";
	echo "<h3>Modify velocities:</h3>";
	echo "<i>Values will be quadratically interpolated</i><br />";
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$data = $extract_data['content'];
	$velocity_average = search_value("average",$data,"_vel");
	$max_velocity = search_value("max",$data,"_vel");
	echo "<input type=\"hidden\" name=\"velocity_average\" value=\"".$velocity_average."\">";
	echo "<input type=\"hidden\" name=\"max_velocity\" value=\"".$max_velocity."\">";
	echo "<table class=\"thinborder\">";
	echo "<tr><td></td><td style=\"text-align:center;\"><b>Current value</b></td><td style=\"text-align:center;\"><b>Replace with<br />(0 … 127)</b></td></tr>";
	echo "<tr><td>Average</td>";
	echo "<td style=\"text-align:center;\">".$velocity_average."</td>";
	echo "<td style=\"text-align:center;\"><input type=\"text\" style=\"border:none; text-align:center;\" name=\"change_velocity_average\" size=\"6\" value=\"".$change_velocity_average."\"></td>";
	echo "</tr>";
	echo "<tr><td>Max</td>";
	echo "<td style=\"text-align:center;\">".$max_velocity."</td>";
	echo "<td style=\"text-align:center;\"><input type=\"text\" style=\"border:none; text-align:center;\" name=\"change_velocity_max\" size=\"6\" value=\"".$change_velocity_max."\"></td>";
	echo "</tr>";
	echo "<tr><td style=\"text-align:center;\"><input class=\"cancel\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"\" value=\"CANCEL\"></td><td></td>";
	echo "<td style=\"text-align:center;\">";
	if($velocity_average >= 1)
		echo "<input class=\"produce\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"apply_velocity_change\" value=\"APPLY\">";
	else echo "<p>Not applicable</p>";
	echo "</td></tr>";
	echo "</table>";
	echo "<hr>";
	$hide = TRUE;
	}

if(isset($_POST['modify_volume'])) {
	echo "<hr>";
	echo "<h3>Modify volumes:</h3>";
	echo "<i>Values will be quadratically interpolated</i><br />";
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$data = $extract_data['content'];
	$volume_average = search_value("average",$data,"_volume");
	$volume_max = search_value("max",$data,"_volume");
	echo "<input type=\"hidden\" name=\"volume_average\" value=\"".$volume_average."\">";
	echo "<input type=\"hidden\" name=\"volume_max\" value=\"".$volume_max."\">";
	echo "<table class=\"thinborder\">";
	echo "<tr><td></td><td style=\"text-align:center;\"><b>Current value</b></td><td style=\"text-align:center;\"><b>Replace with<br />(0 … 127)</b></td></tr>";
	echo "<tr><td>Average</td>";
	echo "<td style=\"text-align:center;\">".$volume_average."</td>";
	echo "<td style=\"text-align:center;\"><input type=\"text\" style=\"border:none; text-align:center;\" name=\"change_volume_average\" size=\"6\" value=\"".$change_volume_average."\"></td>";
	echo "</tr>";
	echo "<tr><td>Max</td>";
	echo "<td style=\"text-align:center;\">".$volume_max."</td>";
	echo "<td style=\"text-align:center;\"><input type=\"text\" style=\"border:none; text-align:center;\" name=\"change_volume_max\" size=\"6\" value=\"".$change_volume_max."\"></td>";
	echo "</tr>";
	echo "<tr><td style=\"text-align:center;\"><input class=\"cancel\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"\" value=\"CANCEL\"></td><td></td>";
	
	// <td style=\"text-align:center;\"><input class=\"produce\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"apply_volume_change\" value=\"APPLY\"></td></tr>";


	echo "<td style=\"text-align:center;\">";
	if($volume_average >= 1)
		echo "<input class=\"produce\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"apply_volume_change\" value=\"APPLY\">";
	else echo "<p>Not applicable</p>";
	echo "</td></tr>";

	echo "</table>";
	echo "<hr>";
	$hide = TRUE;
	}

echo "<span id=\"topchanges\"></span>";
if(isset($_POST['manage_instructions'])) {
	show_changes_instructions($content);
	$hide = TRUE;
	}
$hide = display_note_conventions($note_convention);

if(!$hide AND !isset($_POST['analyze_tonal'])) {
	if($settings_file <> '')
		echo "<p>&nbsp;&nbsp;<input class=\"edit\" onclick=\"window.open('settings_list.php?dir=".urlencode($dir)."&thispage=".urlencode($url_this_page)."','settingsfiles','width=400,height=400,left=100'); return false;\" type=\"submit\" title=\"Display settings file\" value=\"CHOOSE\"> a different settings file</p>";
	echo "<table class=\"thinborder\">";
	echo "<tr>";
	echo "<td style=\"vertical-align:middle; white-space:nowrap;\"><input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" name=\"change_convention\" formaction=\"".$url_this_page."#topchanges\" value=\"APPLY NOTE CONVENTION to this data\"> ➡</td>";
	echo "<td style=\"vertical-align:middle; white-space:nowrap;\">";
	echo "<input type=\"hidden\" name=\"old_convention\" value=\"".$note_convention."\">";
	echo "<input type=\"radio\" name=\"new_convention\" value=\"0\">English<br />";
	echo "<input type=\"radio\" name=\"new_convention\" value=\"1\">Italian/Spanish/French<br />";
	echo "<input type=\"radio\" name=\"new_convention\" value=\"2\">Indian<br />";
	echo "</td>";
	echo "</tr>";
	echo "<tr><td colspan=2>";
	show_note_convention_form("data",$note_convention,$settings_file);
	echo "</td></tr></table><br />";
	$found_chan = substr_count($content,"_chan(");
	$found_ins = substr_count($content,"_ins(");
	$found_part = substr_count($content,"_part(");
	$found_tempo = substr_count($content,"_tempo(");
	$found_volume = substr_count($content,"_volume(");
	$found_velocity = substr_count($content,"_vel(");
	$found = FALSE;
	if($found_chan > 0 OR $found_ins > 0 OR $found_part > 0) {
		echo "<input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" onclick=\"this.form.target='_self';return true;\" name=\"manage_instructions\" formaction=\"".$url_this_page."#topchanges\" value=\"MANAGE _chan(), _ins(), _part()\">&nbsp;";
		$found = TRUE;
		}
	if($found_chan > 0) {
		echo "<input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" name=\"delete_chan\" formaction=\"".$url_this_page."#topedit\" value=\"DELETE _chan()\">&nbsp;";
		$found = TRUE;
		}
	if($found_ins > 0) {
		echo "<input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" onclick=\"this.form.target='_self';return true;\" name=\"delete_ins\" formaction=\"".$url_this_page."#topedit\" value=\"DELETE _ins()\">&nbsp;";
		$found = TRUE;
		}
	if($found_part > 0) {
		echo "<input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" onclick=\"this.form.target='_self';return true;\" name=\"delete_part\" formaction=\"".$url_this_page."#topedit\" value=\"DELETE _part()\">&nbsp;";
		$found = TRUE;
		}
	if($found_tempo > 0) {
		echo "<input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" onclick=\"this.form.target='_self';return true;\" name=\"delete_tempo\" formaction=\"".$url_this_page."#topedit\" value=\"DELETE _tempo()\"><br />";
		$found = TRUE;
		}
	if($found_volume > 0) {
		echo "<input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" onclick=\"this.form.target='_self';return true;\" name=\"delete_volume\" formaction=\"".$url_this_page."#topedit\" value=\"DELETE _volume()\">&nbsp;";
		echo "<input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" onclick=\"this.form.target='_self';return true;\" name=\"volume_velocity\" formaction=\"".$url_this_page."#topedit\" value=\"volume -> velocity\">&nbsp;";
		$found = TRUE;
		}
	if($found_velocity > 0) {
		echo "<input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" onclick=\"this.form.target='_self';return true;\" name=\"delete_velocity\" formaction=\"".$url_this_page."#topedit\" value=\"DELETE _vel()\"> ";
		echo "<input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" onclick=\"this.form.target='_self';return true;\" name=\"velocity_volume\" formaction=\"".$url_this_page."#topedit\" value=\"velocity -> volume\">&nbsp;";
		$found = TRUE;
		}
	if($found_volume > 0) {
		echo "<input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" onclick=\"this.form.target='_self';return true;\" name=\"modify_volume\" formaction=\"".$url_this_page."#topchanges\" value=\"Modify _volume()\">&nbsp;";
		$found = TRUE;
		}
	if($found_velocity > 0) {
		echo "<input class=\"edit\" type=\"submit\" onmouseover=\"checksaved();\" onclick=\"this.form.target='_self';return true;\" name=\"modify_velocity\" formaction=\"".$url_this_page."#topchanges\" value=\"Modify _vel()\">&nbsp;";
		$found = TRUE;
		}
	echo "<input type=\"hidden\" name=\"change_velocity_average\" value=\"".$change_velocity_average."\">";
	echo "<input type=\"hidden\" name=\"change_velocity_max\" value=\"".$change_velocity_max."\">";
	echo "<input type=\"hidden\" name=\"change_volume_average\" value=\"".$change_volume_average."\">";
	echo "<input type=\"hidden\" name=\"change_volume_max\" value=\"".$change_volume_max."\">";
//	if($found) echo "<hr>";
	}
echo "</form>";
$table = explode(chr(10).chr(10),$content); // 2026-04-09 Now using double linefeeds
$imax = count($table);
$data_breath_tag = breath_tag_of($content); // 2026-11-26 Breaths of data imported from MusicXML before '_breath' existed (see create_parts())
if($imax > 0 AND (substr_count($content,'{') > 0 OR substr_count($content,"-da.") > 0  OR substr_count($content,".bpda") > 0) AND !$hide) {
	echo "<span id=\"tonalanalysis\"></span>";
	if(isset($_POST['analyze_tonal']))
		echo "<h3 style=\"text-align:center;\">Tonal analysis: “".$filename."”</h3>";
	else echo "<h3>Tonal analysis: “".$filename."”</h3>";
	$tonal_analysis_possible = !($note_convention > 2);
	if(!$tonal_analysis_possible) echo "<p><span class=\"red-text\">➡ Tonal analysis is only possible with names of notes in English, Italian/Spanish/French or Indian conventions.</span></p>";
	if(isset($_POST['analyze_tonal']) OR isset($_POST['save_tonal_settings']) OR isset($_POST['reset_tonal_settings'])) {
		tonal_analysis($content,$url_this_page,$tonality_file,$temp_dir,$temp_folder,$note_convention);
		}
	else {
		echo "<form method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
		echo "<p><input class=\"edit big\" style=\"margin-right:1em;\" type=\"submit\" onmouseover=\"checksaved();\" formaction=\"".$url_this_page."#tonalanalysis\" title=\"Analyze tonal intervals\" name=\"analyze_tonal\" value=\"ANALYZE INTERVALS\"";
		if(!$tonal_analysis_possible) echo " disabled";
		echo ">";
		echo "Melodic and harmonic tonal intervals of (all) item(s) ".format_doc_link('tonal-analysis')."<br /><i>ignoring channels, instruments, periods, sound-objects and random performance controls.</i></p>";
		if($tonality_file <> '') echo "<div style=\"padding:6px;\"><span class=\"red-text\">➡</span> It may be necessary to <a class=\"linkdotted\" target=\"_blank\" href=\"tonality.php?file=".urlencode(tonality_resource_folder($tonality_file).SLASH.$tonality_file)."\">open</a> the ‘<span class=\"green-text\">".$tonality_file."</span>’ tonality resource file, allowing access to its tonal scale definitions.</div>";
		echo "</form>";
	//	echo "<hr>";
		}
	}
echo "</td>";

$window_name = window_name($filename);
$data_is_minimised = FALSE;
if(!$hide AND !isset($_POST['analyze_tonal'])) {
	echo "<td style=\"background-color:transparent;\">";
	if(!isset($_POST['minimise'])) {
		$data_is_minimised = data_is_minimised($this_file);
		if(!isset($trace_minimise)) $trace_minimise = 0;
		if(!$data_is_minimised) {
			echo "<form method=\"post\" action=\"".$url_this_page."\" onsubmit=\"alert('This process may take some time. Please be patient and do not refresh the page until it reloads automatically.'); var hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = 'minimise_data'; hidden.value = '1'; this.appendChild(hidden); var btn = this.querySelector('input[name=minimise_data]'); btn.disabled = true; btn.value = 'Processing... Be patient!';\" enctype=\"multipart/form-data\">";
			if(substr_count($content,"}") > 0 AND !file_exists($music_xml_file)) {
				echo "<input type=\"hidden\" name=\"trace_minimise\" value=\"".$trace_minimise."\">";
				echo "<p>Try to <input type=\"submit\" onmouseover=\"checksaved();\"  class=\"produce\" name=\"minimise_data\" value=\"MINIMISE\">&nbsp;polymetric structures on this page ".format_doc_link('minimising');
				echo "<br /><span class=\"red-text\">➡&nbsp;</span><i>Items won't be deleted or modified. Minimised versions will be inserted.</i></p>";
				}
			}
		else {
			echo "<form method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
			echo "<span class=\"red-text\">➡&nbsp;</span><input type=\"submit\" onmouseover=\"checksaved();\" class=\"produce\" formaction=\"".$url_this_page."\" name=\"undo_minimise_data\" value=\"Undo MINIMISE\"> polymetric structures on this page";
			}
		echo "</form>";
		}
	echo "<table class=\"thicktable\" style=\"table-layout:fixed; width:100%;\">";
	echo '<colgroup>';
	echo '<col style="width:40px;">';
	echo '<col style="width:auto;">';
	echo '</colgroup>';
	$is_exploded = (substr_count($content,"[item 1]") > 0);
	$can_be_exploded = !$data_is_minimised AND !(substr_count($content,"}\n{") > 0);
	if($imax > 0 AND substr_count($content,'{') > 0) {
		$window_name_grammar = $window_name."_grammar";
		$link_grammar = "produce.php?data=".urlencode($this_file);
		$link_grammar = $link_grammar."&instruction=create_grammar&keepalive=1";
		echo "<form method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
		echo "<input type=\"hidden\" name=\"thistext\" value=\"".recode_tags($content)."\">";
		echo "<input type=\"hidden\" name=\"file_format\" value=\"".$file_format."\">";
		echo "<input type=\"hidden\" name=\"output_file\" value=\"".$output_file."\">";
		if($can_be_exploded AND !$is_exploded  AND !file_exists($music_xml_file)) {
			echo "<tr><td colspan=\"2\" style=\"vertical-align:middle; padding:6px;\">";
			echo "<input type=\"submit\" onclick=\"clearsave();\" class=\"produce\" formaction=\"".$url_this_page."#topedit\" name=\"explode\" value=\"EXPLODE\">&nbsp;<span class=\"red-text\">➡ </span>split {…}&nbsp;expressions (measures)";
			echo "</td></tr>";
			}
		if($is_exploded) {
			echo "<tr><td colspan=\"2\" style=\"vertical-align:middle; padding:6px;\">";
			echo "<input class=\"produce\" onmouseover=\"checksaved();\" onclick=\"if(checksaved()) window.open('".$link_grammar."','".$window_name_grammar."','width=800,height=800,left=200'); return false;\" type=\"submit\" name=\"create_grammar\" title=\"Create grammar using items on this page\" value=\"CREATE GRAMMAR\"> producing this data";
			echo "</td></tr>";
			if($imax > 0) {
				echo "<tr><td colspan=\"2\" style=\"vertical-align:middle; padding:6px;\">";
				echo "<input type=\"submit\" onclick=\"clearsave();\" class=\"produce\" formaction=\"".$url_this_page."#topedit\" name=\"implode\" value=\"IMPLODE\">&nbsp;<span class=\"red-text\">➡ </span>merge {…}&nbsp;expressions (measures)";
				echo "</td></tr>";
				}
			}
		echo "</form>";
		}
	if(!isset($_POST['minimise']) AND !isset($_POST['minimise_set']) AND !file_exists($music_xml_file) AND file_exists($temp_dir.$temp_folder)) {
		delete_folder($temp_dir.$temp_folder,FALSE);
		}
	$is_minimised = array();
	$ok_remarks = FALSE;
	for($i = $i_item = 0; $i < $imax; $i++) {
		$error_mssg = '';
		if(file_exists($music_xml_file)) continue;
		$line = trim($table[$i]);
	//	$line = str_replace(chr(10),"<br />",$line);
	//	echo "i = ".$i."<br />";
		if(is_integer($pos=strpos($line,"<?xml")) AND $pos == 0) break;
		if(!$ok_remarks AND is_integer($pos=strpos($line,"//")) AND $pos == 0) continue;
		if(is_integer($pos=strpos($line,"-")) AND $pos == 0) {
			$ok_remarks = TRUE;
			continue;
			}
		if($ok_remarks AND (is_integer($pos=strpos($line,"[")) AND $pos == 0 AND preg_match('/^\[[^\]]*\]$/', $line)) OR (is_integer($pos=strpos($line,"//")) AND $pos == 0)) {
			$line = str_replace("[",'',$line);
			$line = str_replace("]",'',$line);
			$line = trim(str_replace("//",'',$line));
			$line = str_replace(chr(10),"<br />",$line);
			echo "<tr><td colspan=2 style=\"background-color:Cornsilk; color:black;\">".$line."</td></tr>";
			continue;
			}
	//	echo "imax = ".$imax."<br />";
		$units_path = $temp_dir.$temp_folder.SLASH;
		if($imax > 1) {
			$training_set_folder = $bp_application_path.$output_folder.SLASH."set_".$filename."[".($i_item + 1)."]";
			}
		else {
			$training_set_folder = $bp_application_path.$output_folder.SLASH."set_".$filename;
			}
		delete_folder($training_set_folder,TRUE);

		$data_units = $units_path.$i_item."_units.txt";
		$data_min_units = array();
		if(!isset($_POST['minimise_units_'.$i_item])) {
			// Create 'units' = shortest sequences of polymetric structures for AI training sets
		//	echo "<p>@ Creating units: ".$i_item."</p>";
			$segment = create_parts($line,$i_item,$temp_dir,$temp_folder,0,0,0,0,"units");
			if($segment['error'] == "continue") continue;
			$data_units = $segment['data_chunked'];
			$data_min_units[$i_item] = $units_path.$i_item."_min_units.txt";
		//	if(isset($data_min_units[$i_item])) echo "<p>§ ".$data_min_units[$i_item]."<br />";
			@unlink($data_min_units[$i_item]);
			}
		else {
			$this_item = $i_item;
			$data_min_units[$this_item] = $units_path.$this_item."_min_units.txt";
			if(!file_exists($data_min_units[$this_item])) {
				if(file_exists($data_units)) {
					echo "<p>👉 Minimising polymetric structures for AI samples (item #".($this_item + 1).")<br />";
				//	echo "<p>training_set_folder = ".$training_set_folder."</p>";
					delete_folder($training_set_folder."_mini",FALSE); // Added 2025-12-21
					$min_units_handle = fopen($data_min_units[$this_item],"w");
					$result_minimise = minimise_whole_set($min_units_handle,$data_units);
					fclose($min_units_handle);
					$n_processed = $result_minimise['processed'];
					$n_skipped = $result_minimise['skipped'];
					if($n_processed > 0) {
						echo "Minimising ".$n_processed." samples (".$n_skipped." skipped, ".$result_minimise['nbre']." undefined rests)";
						if(!copy($data_min_units[$this_item],$data_units)) echo "<p>⚠️ Failed to copy <span class=\"green-text\">".$this_item."_min_units.txt</span> to <span class=\"green-text\">".$this_item."_units.txt</span> (probably permission issue)</p>";

						}
					else {
				//		@unlink($data_min_units[$this_item]);
						if($n_processed > -1) echo "😢 No structure was minimised in this set of samples";
						}
					echo "</p>";
					}
				else echo "<p>⚠️ File not found:<br />".$data_units."</p>";
				}
		//	else echo "<p>👉 Set for AI is already minimised in item #".($this_item + 1)."</p>";
			}
		
		// Create 'chunks' = longest sequences of polymetric structures for real-time MIDI performance
		$segment = create_parts($line,$i_item,$temp_dir,$temp_folder,$minchunk_size,$maxchunk_size,0,0,"chunk");
		if($segment['error'] == "break") break;
		if($segment['error'] == "continue") continue;
		$is_minimised = array();
		$is_minimised[$i_item] = file_exists($units_path.$i_item."_min_units.txt");
		if($is_minimised[$i_item]) $training_set_folder .= "_mini";

		$i_item++;
		echo "<input type=\"hidden\" name=\"this_item\" value=\"".$i_item."\">";
		$tie_mssg = $segment['tie_mssg'];
		$data = $segment['data'];
		$data_chunked = $segment['data_chunked'];
		$chunked = $segment['chunked'];
		if($file_format == "rtmidi" AND $no_chunk_real_time_midi) {
			$data_chunked = $chunked = FALSE;
			$tie_mssg = '';
			}
		$link_options_create_set = $link_options;
		$out[$i] = $output_file;
//		echo "output_file = ".$output_file."<br />";
		if($file_format == "csound") {
			$cs = $output_file;
			$out[$i] = str_replace(".sco",'',$output_file);
			$link_options .= "&score=".urlencode($output.SLASH.$cs);
			}
		if($file_format == "midi") {
			$midi_file = $output_file;
			$out[$i]  = '';
			$link_options .= "&midifile=".urlencode($output.SLASH.$midi_file);
			}
		if($file_format == "eventlist") {
			$eventlist_file = $output_file;
			$out[$i]  = str_replace(".csv",'',$output_file);
			$link_options .= "&eventlistfile=".urlencode($output.SLASH.$eventlist_file);
			}
		$chunk_number = $segment['chunk_number'];
		$line_recoded = $segment['line_recoded'];
		$title_this = $segment['title_this'];
		echo "<tr><td style=\"white-space:nowrap;\">".$i_item."</td><td style=\"overflow-wrap:anywhere;\">";
		$link_options_play = $link_options."&output=".urlencode($bp_application_path.$output_folder.SLASH.$out[$i])."&format=".$file_format."&item=".$i_item."&title=".urlencode($filename);
		$link_options_chunked = $link_options_play;
		$output_file_expand = str_replace(".sco",'',$out[$i]);
		$output_file_expand = str_replace(".mid",'',$output_file_expand);
		$output_file_expand .= ".bpda";
		$link_options_expand = $link_options."&output=".urlencode($bp_application_path.$output_folder.SLASH.$output_file_expand)."&format=data"."&title=".urlencode($filename);
		$link_options_create_set .= "&midifile=".urlencode($training_set_folder)."&format=midi&title=".urlencode($filename);
		$link_produce = "produce.php?data=".urlencode($data)."&keepalive=1";
		$link_produce_chunked = "produce.php?data=".urlencode($data_chunked)."&keepalive=1";
		$link_produce_create_set = "produce.php?data=".urlencode($data_units)."&keepalive=1";
		$link_play = $link_produce."&instruction=play";
		$link_play_chunked = $link_produce_chunked."&instruction=play-all";
		$link_play .= $link_options_play;
		$link_play_chunked .= $link_options_play;
		$link_expand = $link_produce."&instruction=expand";
		$link_expand .= $link_options_expand;
		$link_create_set = $link_produce_create_set."&instruction=create_set";
		$link_create_set .= $link_options_create_set;
		$link_analyze_item = "produce.php?data=".urlencode($data)."&instruction=analyze".$link_options."&output=".urlencode($bp_application_path.$output_folder.SLASH.$output_file);
		if($alphabet_file <> '') $link_analyze_item .= "&alphabet=".urlencode($dir.$alphabet_file);
		if($trace_production > 0) $link_analyze_item .= "&trace_production=1";
		$window_name_ = $window_name."_";
		$window_name_expand = $window_name."_expand";
		$window_name_analyze = $window_name."_analyze";
		$window_name_create_set = $window_name."_create_set";
		$window_name_chunked = $window_name."_chunked";
		// echo "<small>link_play_chunked = ".urldecode($link_play_chunked)."</small><br /><br />";
		// echo "<small>link_create_set = ".urldecode($link_create_set)."</small><br />";
		// echo "<small>link_play = ".urldecode($link_play)."</small><br />";
		$n1 = substr_count($line_recoded,'{');
		$n2 = substr_count($line_recoded,'}');
		if($n1 > $n2) $error_mssg .= "• <span class=\"red-text\">This score contains ".($n1-$n2)." extra ‘{'</span><br />";
		if($n2 > $n1) $error_mssg .= "• <span class=\"red-text\">This score contains ".($n2-$n1)." extra ‘}'</span><br />";
		if($error_mssg == '') {
			echo "<input id=\"Button\" class=\"produce\" onmouseover=\"checksaved();\" onclick=\"event.preventDefault(); if(checksaved()) {window.open('".$link_play."','".$window_name_."','width=800,height=800,left=200'); return false;}\" type=\"submit\" name=\"produce\" title=\"Play polymetric expression\" value=\"PLAY\">&nbsp;";
			if($chunked) echo "<input class=\"produce\" onmouseover=\"checksaved();\" onclick=\"event.preventDefault(); if(checksaved()) {window.open('".$link_play_chunked."','".$window_name_chunked."','width=800,height=800,left=150,toolbar=yes'); return false;}\" type=\"submit\" name=\"produce\" title=\"Play polymetric expression in chunks to save RAM\" value=\"PLAY safe (".$chunk_number." chunks)\">&nbsp;";
			echo "&nbsp;<input class=\"edit\" style=\"font-size:11px;\" onmouseover=\"checksaved();\" onclick=\"if(checksaved()) window.open('".$link_expand."','".$window_name_expand."','width=800,height=800,left=100'); return false;\" type=\"submit\" name=\"produce\" title=\"Expand polymetric expression\" value=\"EXPAND\">";
			if($grammar_file <> '' AND file_exists($dir.$grammar_file))
			//	echo $link_analyze_item."<br />";
				echo "&nbsp;<input id=\"Button\" class=\"produce\" onmouseover=\"checksaved();\" onclick=\"if(checksaved()) window.open('".$link_analyze_item."','".$window_name_analyze."','width=800,height=800,left=100'); return false;\" type=\"submit\" name=\"produce\" title=\"Analyse this item versus the grammar\" value=\"Analyse\"> ";
			if($chunked) {
				echo "<br  /><input id=\"saveButton\" class=\"save\" style=\"font-size:11px;\" type=\"submit\" onclick=\"clearsave();\" formaction=\"".$url_this_page."#topedit\" name=\"savethisfile\" title=\"Create a new sample set\" value=\"refresh\">&nbsp;<span class=\"red-text\">➡&nbsp;</span>";
				$empty_minimised_set = !(isset($data_min_units[$i_item-1]) AND file_exists($data_min_units[$i_item-1]) AND number_of_lines_in_file($data_min_units[$i_item-1]) > 0);
				$window_name_samples = "samples".$i_item;
				if(isset($is_minimised[$i_item-1]) AND $is_minimised[$i_item-1]) {
					$create_button = "CREATE minimised DATASET FOR AI";
					$link_create_set .= "&minimised";
					$window_name_samples .= "mini";
					}
				else {
					$create_button = "CREATE DATASET FOR AI";
					$name_minimise_units = "minimise_units_".($i_item - 1);
					if($empty_minimised_set) echo "<input id=\"saveButton\" class=\"save\" style=\"font-size:11px;\" type=\"submit\" formaction=\"".$url_this_page."#topedit\" name=\"".$name_minimise_units."\" title=\"Minimise polymetric expressions\" value=\"mini\">&nbsp;<span class=\"red-text\">➡&nbsp;</span>";
					}
				$number_samples = number_of_lines_in_file($units_path.($i_item-1)."_units.txt");
				$link_sample = "preview_samples.php?file=".urlencode($data_units);
				echo "<input type=\"hidden\" name=\"minimise_set\" value=\"1\">";
				echo "<input class=\"edit\" style=\"font-size:11px;\" onmouseover=\"checksaved();\" onclick=\"if(checksaved()) window.open('".$link_create_set."','".$window_name_create_set."','width=800,height=800,left=100'); return false;\" type=\"submit\" name=\"create_set\" title=\"Create MIDI file sample set for AI training\" value=\"".$create_button."\">";
				echo "(".$number_samples."&nbsp;<a href=\"\" onclick=\"window.open('".$link_sample."','".$window_name_samples."','width=1200,height=800,left=200'); return false;\">samples</a>) ".format_doc_link('ai-recognition-of-polymetric-notation');
				}
			}
		if($tie_mssg <> '' AND $error_mssg == '') echo "<br />";
		if($tie_mssg <> '') echo $tie_mssg;
		if($error_mssg <> '') echo $error_mssg;
		$line_recoded = preg_replace("/\[[^\]]*\]/u",'',$line_recoded);
		$line_recoded = recode_tags($line_recoded);
		$length = strlen($line_recoded);
		if($length > 400)
			$line_show = substr($line_recoded,0,90)."<br />&nbsp;... ... ...<br />".substr($line_recoded,-90,90);
		else $line_show = $line_recoded;
		echo "<small>";
		$line_show = "<span class=\"green-text\">".$line_show."</span>";
		if($title_this <> '') $line_show = "<br /><span class=\"red-text\">[".$title_this."]</span><br />".$line_show;
		echo $line_show;
	//	echo "<span class=\"green-text\">".$line_show."</span>";
		echo "</small></td></tr>";
		}
	echo "</table>";
	echo "</td>";
	}
echo "</tr>";
echo "</table>";
echo "<script>\n";
echo "window.onload = function() {
    toggleAllDisplays($NumberMIDIinputs); toggleAllDisplays($NumberMIDIoutputs); settogglesearch(); settoggledownload(); settogglescales();
	};\n";
echo "</script>\n";
footer();
footer_keyboard_mapping($dir,$keyboard_file);
if($NumberMIDIinputs > 0) footer_enter_notes();
echo "</body></html>";

function create_parts($line,$i_item,$temp_dir,$temp_folder,$minchunk_size,$maxchunk_size,$measure_min,$measure_max,$label) {
	global $data_breath_tag;
	global $permissions,$p_clock, $q_clock;
//	$minchunk_size = 0;
	$test_legato = FALSE;
	$current_legato = array();
	$i_layer = array();
	$switches = array();
	$current_legato[0] = $i_layer[0] = $layer = $level_bracket = 0;
	// $layer is the index of the line setting events on the phase diagram
	// $level_bracket is the level of polymetric expression (or "measure")
	// $label = chunk when chunking data for PLAY safe, $label = unit when chunking data for AI training set, $label = slice when slicing (in harmonic analysis)
	// In chunking, we trace whether legato() instructions have been reset before the end of each "measure",
	// i.e. polymetric expression at the lowest $level_bracket
	// We also trace note ties which have not been completely bound at the end of the measure
	// Both conditions prohibit chunking the item at the end of the measure
	$tie_mssg = '';
	$segment['error'] = $tonal_scale = $initial_tempo = '';
	if($label == "units" AND $p_clock <> $q_clock)
		$initial_tempo = " _tempo(".$q_clock."/".$p_clock.") ";
	if(is_integer($pos=strpos($line,"[")) AND $pos == 0)
		$title_this = preg_replace('/^\[([^\]]+)\].*/us', '$1', $line);
	else $title_this = '';
	$initial_controls = '';
	if(is_integer($pos=strpos($line,"{"))) {
		$initial_controls = trim(substr($line,0,$pos));
		$initial_controls = preg_replace("/\[[^\]]*\]/u",'',$initial_controls);
		// Pick up initial tempo if any
		$tempo = preg_replace("/.*_tempo\(([^\)]+)\).*/u","$1",$initial_controls);
		if($tempo <> $initial_controls) $initial_tempo .= "_tempo(".$tempo.") ";
		if($label <> "chunk" AND $label <> "units") {
			// Pick up specified tonal scale if any
			$scale = preg_replace("/.*_scale\(([^\,]+)[^\)]+\).+/u","$1",$line);
			if($scale <> $line) $tonal_scale = $scale;
			$initial_controls = '';
			}
		}
	// 2026-11-08 An item is now a paragraph, so Csound lines are removed from every line ('m' flag), not only from the first one - fixed by Claude
	$line = preg_replace("/^i[0-9].*$/mu",'',$line); // Csound note statement
	$line = preg_replace("/^f[0-9].*$/mu",'',$line); // Csound table statement
	$line = preg_replace("/^t[ ].*$/mu",'',$line); // Csound tempo statement
	$line = preg_replace("/^s[ \t]*$/mu",'',$line); // Csound "s" statement
	$line = preg_replace("/^e[ \t]*$/mu",'',$line); // Csound "e" statement
	$line = trim(preg_replace("/\n\s*\n/u","\n",$line)); // Remove the empty lines left
	$restrict_analysis = FALSE;
	// note 5 (tonality)
	// Beware that measure_min and measure_max may not be integers
	if(!($measure_min === 0) AND strlen($measure_min) > 0) {
		if(is_integer($pos=strpos($line,"[—".$measure_min."—]"))) {
			echo "<b>From measure [—".$measure_min."—]";
			$restrict_analysis = TRUE;
			$line = substr($line,$pos,strlen($line) - $pos);
			if($measure_max === 0 OR strlen($measure_max) == 0)
				echo " to the end";
			}
		}
	else $measure_min = 0;
	if(!($measure_max === 0) AND strlen($measure_max) > 0) {
		if(is_integer($pos=strpos($line,"[—".$measure_max."—]"))) {
			if(is_integer($pos2=strpos($line,"[—",$pos + 4))) {
				if($measure_min === 0) echo "<b>From start";
				echo " to measure [—".$measure_max."—]";
				$restrict_analysis = TRUE;
				$line = substr($line,0,$pos2);
				}
			}
		}
	if($restrict_analysis) echo ":</b><br /><small>".$line."</small><br /><br />";
	$line = convert_breath_tags($line,$data_breath_tag); // 2026-11-26
	$line = preg_replace('/(?<!^)\[[^\]]*\]/u','',trim($line)); // 2026-04-09, keep [] in the beginning
	if($label <> "chunk") $line = determine_rests($line); // 2026-12-29 Imported MIDI files are minimised
	if($label == "units") {
		$line = normalize_rests($line); // Normally not necessary if recently imported musicxml
		$line = adjust_spaces_in_score($line,TRUE);
		}
	if($line == '') $segment['error'] = "continue";
	if(is_integer($pos=strpos($line,"<?xml")) AND $pos == 0) $segment['error'] = "break";
	if(is_integer($pos=strpos($line,"//")) AND $pos == 0) $segment['error'] = "continue";
	if(is_integer($pos=strpos($line,"-")) AND $pos == 0) $segment['error'] = "continue";
	if($segment['error'] <> '') return $segment;
	$line_recoded = recode_entities($line);
//	$line_recoded = $line;
	$data = $temp_dir.$temp_folder.SLASH.$i_item.".bpda"; 
	if($label == "chunk") {
		$hdl = fopen($data,"w");
		if(fwrite($hdl,$line_recoded."\n") === FALSE) echo "<p>⚠️ Cannot write ".$data."<br />Probably permission issue…</p>";
		fclose($hdl);
		chmod($data,$permissions);
		}
	$chunked = FALSE;
	$tie = $n = $brackets = $total_ties = 0;
	$bound = bound_ties($line_recoded); // 2026-12-13 Ties without continuation in the item are not counted as open: after the first one, $tie stayed positive and the item could only be cut at $maxchunk_size (the last chunk of -da.Beethoven-fugue-b-flat-major took 161 KB of 207) - fixed by Claude
	$line_chunked = ''; $first = TRUE; $chunk_number = 1;
	if($label == "units") $start_chunk = "[";
	else $start_chunk = "[".$label." ";
	if($label == "chunk" OR $label == "units") $start_chunk .= "1";
	$start_chunk .= "] ";
	if($label == "slice") $start_chunk = '';
	$test_legato = FALSE;
	$level_bracket = $n = 0;
	$kmax = strlen($line_recoded);
//	echo "line_recoded = ".$line_recoded."<br />";
	if($label == "units") {
		for($k = 0; $k < $kmax; $k++) {
			$c = $line_recoded[$k];
			if($c == '{') $level_bracket++;
			if($c == '}') {
				$level_bracket--;
				if($level_bracket == 0) $n++;
				}
			}
		if($n < 3) {
			$segment['data_chunked'] = '';
			$segment['chunked'] = FALSE;
			$segment['error'] = '';
			return $segment;
			}
		}
	$level_bracket = $n = 0;
	$all_lines_chunked = '';
	if($label == "units") {
		$number_expressions = rand(1,5);
		$start_chunk .= " [".$number_expressions." structures]";
		}
	else $number_expressions = 1;
//	$switches[67][0] = 127;
	if($label == "units") $start_chunk .= active_controllers($switches);
	for($k = 0; $k < $kmax; $k++) {
		$line_chunked .= $start_chunk;
		if($label == "units" AND $start_chunk <> '') {
			$line_chunked .= $initial_tempo;
			}
		$start_chunk = '';
		$c = $line_recoded[$k];
		if($k < ($kmax - 1) AND ctype_alnum($c) AND $line_recoded[$k+1] == '&' AND isset($bound[$k+1])) {
			$tie++; $total_ties++;
			}
		if($k < ($kmax - 1) AND $c == '&' AND ctype_alnum($line_recoded[$k+1]) AND isset($bound[$k])) $tie--;
		if($c == '.' AND $k > 0 AND $line_recoded[$k-1]) $brackets++;
		if($c == '_') {
			$get_legato = get_legato($line_recoded,$k);
			if($get_legato >= 0) {
				$current_legato[$layer] = $get_legato;
				if($test_legato) echo "_legato(".$current_legato[$layer].") layer ".$layer." level ".$level_bracket."<br />";
				}
			if($label == "units") {
				$this_switch = get_switch($line_recoded,$k);
				if($this_switch['value'] >= 0) {
					$this_control = $this_switch['control'];
					$this_channel = $this_switch['channel'] - 1;
					$switches[$this_control][$this_channel] = $this_switch['value'];
					// We store this for the beginning of the next unit
					}
				}
			}
		if($c == '{') {
			if($level_bracket == 0 AND !$first AND $label <> "units") $line_chunked .= $initial_controls;
			$first = FALSE;
			$line_chunked .= $c;
			$brackets++;
			$i_layer[$level_bracket] = $layer;
			$level_bracket++;
			continue;
			}
		if($c == ',') {
			$layer++;
			if(!isset($current_legato[$layer])) $current_legato[$layer] = 0;
			}
		if(!$first OR $label <> "units") $line_chunked .= $c;
		$linebreak = "\n";
		if($label == "units") $linebreak = "\n\n"; // 2026-12-03 A blank line after each sample, otherwise the console joins consecutive lines into a single item (JoinItemLines())
		if($c == '}') {
			$level_bracket--;
			if($level_bracket < 0) {
				$l = strlen($line);
				if($l > 400)
					$line_show = substr($line,0,90)."<br />&nbsp;... ... ...<br />".substr($line,-90,90);
				else $line_show = $line;
				echo "<p><span class=\"red-text\">ERROR level = ".$level_bracket.": </span><span class=\"green-text\">".$line_show."</span></p>";
				$level_bracket = 0;
				}
			$layer = $i_layer[$level_bracket];
			if($level_bracket == 0) {
				$n++;
				if($n >= $number_expressions) {
					$ok_legato = TRUE;
					foreach($current_legato as $thisfield => $the_legato) {
						if($test_legato) echo "(".$thisfield." -> ".$the_legato.")";
						if($the_legato > 0) $ok_legato = FALSE;
						}
					if(($label == "units") OR (($label == "slice" OR $ok_legato) AND (($tie <= 0 AND $n >= $minchunk_size) OR ($maxchunk_size > 0 AND $n > $maxchunk_size))) OR $k >= ($kmax -1)) { // Fixed 2026-01-11
						$current_legato = $i_layer = array();
						$current_legato[0] = $i_layer[0] = $layer = 0;
						if($label == "chunk" AND abs($tie) > 0)
							$tie_mssg .=  "• <span class=\"red-text\">".$tie." unbound tie(s) in chunk #".$chunk_number."</span><br />";
						if($label == "chunk" AND !$ok_legato AND $chunk_number > 1 AND strpos($line_recoded,'{',$k) !== FALSE) // 2026-12-13 Not after the last chunk - fixed by Claude
							$tie_mssg .=  "• <span class=\"red-text\">legato(s) may be truncated after chunk #".$chunk_number."</span><br />"; 
						$line_chunked .= $linebreak;
						$line_chunked = delete_orphan_ties($line_chunked);
						$all_lines_chunked .= $line_chunked;
						$line_chunked = '';
						$tie = $n = 0;
						if($test_legato) echo " => ".$label." #".$chunk_number;
						if($label == "units") {
							$number_expressions = rand(1,5);
							$start_chunk = "[";
							}
						else $start_chunk = "[".$label." ";
						if($label == "chunk" OR $label == "units") $start_chunk .= (++$chunk_number);
						$start_chunk .= "] ";
						if($label == "units") $start_chunk .= " [".$number_expressions." structures]";
						if($label == "slice") $start_chunk = '';
						if($k < ($kmax - 1) OR $label == "slice") $chunked = TRUE;
						if($label == "units") $start_chunk .= active_controllers($switches);
						}
					if($test_legato) echo "<br />";
					}
				}
			}
		}
//	echo "k = ".$k.", kmax = ".$kmax."<br />";
	if($chunked) {
		$all_lines_chunked = preg_replace("/ +/u",' ',$all_lines_chunked);
		$all_lines_chunked = str_replace("{ ","{",$all_lines_chunked);
		if($total_ties > 0) $tie_mssg .=  " <i>total ".$total_ties." tied notes</i><br />";
		if($label == "units")
			$data_chunked = $temp_dir.$temp_folder.SLASH.$i_item."_".$label.".txt";
		else
			$data_chunked = $temp_dir.$temp_folder.SLASH.$i_item."-".$label.".bpda";
		$handle = fopen($data_chunked,"w");
		fwrite($handle,$all_lines_chunked.$linebreak);
		fclose($handle);
		@chmod($data_chunked,$permissions);
		}
	else $data_chunked = '';
	$segment['data'] = $data;
	$segment['line_recoded'] = $line_recoded;
	$segment['tie_mssg'] = $tie_mssg;
	$segment['chunked'] = $chunked;
	$segment['chunk_number'] = $chunk_number - 1;
	$segment['data_chunked'] = $data_chunked;
	$segment['title_this'] = $title_this;
	$segment['tonal_scale'] = $tonal_scale;
	$segment['initial_tempo'] = $initial_tempo;
	return $segment;
	}

function active_controllers($switches) {
	$result = '';
	for($control = 64; $control < 70; $control++) {
		// Insert current active controllers
		for($i = 0; $i < 16; $i++) {
			if(isset($switches[$control][$i]) AND $switches[$control][$i] > 0)
				$result .= " _switchon(".$control.",".($i + 1).") ";
			}
		}
	return $result;
	}

function is_capture_file($capture_file) {
	$file = fopen($capture_file,'r');
    if($file) {
        $line = fgets($file); // names of parameters
        $table = explode("\t",$line);
        $max_args = count($table);
        if($max_args < 5) return FALSE;
		if($table[0] <> "time") return FALSE;
		if($table[1] <> "note") return FALSE;
		 return TRUE;
		}
	else return FALSE;
	}

function bound_ties($data) {
	// Positions of the '&' of ties bound inside $data: in text order, each "&NOTE" closes the earliest open "NOTE&" of the same name (measures are written in time order)
	// A note is a name of letters or '#' followed by digits (octave)
	// 2026-12-13 Used by delete_orphan_ties() and by create_parts(), whose count of open ties ignores the ties bound nowhere - fixed by Claude
	// A tie is bound only to a continuation in the same measure (top-level expression) or the next one: chained ties ("&G4&") close and reopen in each measure. Otherwise a tie without continuation was bound to the same note many measures later, and create_parts() counted it as open all along.
	$len = strlen($data);
	$bound = array();
	$open = array(); // For each note name, the trailing '&' not yet bound: array(position, measure)
	$level = $measure = 0;
	$i = 0;
	while($i < $len) {
		if(!preg_match('/[a-zA-Z#]/',$data[$i])) {
			if($data[$i] == '{') $level++;
			else if($data[$i] == '}' AND $level > 0) {
				$level--;
				if($level == 0) $measure++;
				}
			$i++; continue;
			}
		$start = $i;
		while($i < $len AND preg_match('/[a-zA-Z#]/',$data[$i])) $i++;
		$digits = $i;
		while($i < $len AND ctype_digit($data[$i])) $i++;
		if($i == $digits) continue; // No octave: not a note
		$note = substr($data,$start,$i - $start);
		if($start > 0 AND $data[$start - 1] == '&' AND isset($open[$note])) {
			while(count($open[$note]) > 0 AND $open[$note][0][1] < $measure - 1) array_shift($open[$note]); // Too old: no continuation
			if(count($open[$note]) > 0) {
				$first = array_shift($open[$note]);
				$bound[$first[0]] = TRUE;
				$bound[$start - 1] = TRUE;
				}
			}
		if($i < $len AND $data[$i] == '&') $open[$note][] = array($i,$measure);
		}
	return $bound;
	}

function delete_orphan_ties($data) {
	// Delete the ties of a chunk (PLAY safe) that are not bound inside it: "G3&" whose continuation "&G3" is in another chunk, and "&G3" whose start is in another chunk. Other '&' are deleted as well.
	// 2026-12-13 Rewritten with bound_ties(). Formerly each "NOTE&" was bound to the first "&NOTE" after it, so two tied notes of the same name (e.g. "{3,G3&,G4&},{3,G3&,G4&}" in parts 2 and 3 of -da.Beethoven-fugue-b-flat-major) were bound to the same continuation and the other one was deleted, and the search gave up at the first occurrence not tied, deleting ties that were bound - fixed by Claude
	if(trim($data) == '') return $data;
	$bound = bound_ties($data);
	$len = strlen($data);
	$result = '';
	for($i = 0; $i < $len; $i++) {
		if($data[$i] == '&' AND !isset($bound[$i])) continue;
		$result .= $data[$i];
		}
	return $result;
	}

function data_is_minimised($file) {
	global $minimised_token;
	$content = @file_get_contents($file,TRUE);
	$extract_data = extract_data(FALSE,TRUE,$content);
	$table = explode("\n",$content);
	foreach($table AS $line) {
		if(!is_integer(strpos($line,"{"))) continue;
		if(!is_integer(strpos($line,"[".$minimised_token."]"))) continue;
		return TRUE;
		}
	return FALSE;
	}

// ---------------------------------------------------------------------------------------------------------
// 2026-12-28 Minimisation of polymetric structures, rewritten by Claude
// Read https://bolprocessor.org/minimising-a-polymetric-structure/
// In each expression between braces, rests of equal durations are replaced with "_rest" if the console will give them the same duration.
// There is a single rule, that of PolyExpand() in "Polymetric.c", reproduced by undetermined_rest(): change both together.
// Then the console expands the item and its minimised version, and rests changing its durations are left as they were (minimise_valid_groups()).
// Durations are exact fractions: arrays (p,q) of integers. An overflow stops the minimisation of the item.
// ---------------------------------------------------------------------------------------------------------

function minimise_whole_set($min_units_handle,$units_file) {
	global $dir,$settings_file,$tonality_file;
	$errors = '';
	$options = minimise_console_options($dir,$settings_file,$tonality_file);
	$lines = file($units_file,FILE_IGNORE_NEW_LINES);
	$i = $j = $nbre = 0;
	foreach($lines as $line) {
		if(trim($line) == '') continue; // 2026-12-03 Samples are separated by blank lines, which are not counted
		if($j % 50 == 0) set_time_limit(300); // The console is called twice for each sample minimised
		$minimise_item = minimise_item($line,FALSE,$options);
		$j++;
		if($minimise_item['error'] <> '') $errors .= $minimise_item['error']." ";
		if($minimise_item['skip']) continue;
		$i++;
		$nbre += $minimise_item['nbre'];
		if($min_units_handle) fwrite($min_units_handle,"[".$j."] ".$minimise_item['line']."\n\n"); // 2026-12-03 Blank line separating samples
		}
	$result['done'] = $nbre > 0;
	$result['nbre'] = $nbre;
	$result['processed'] = $i;
	$result['skipped'] = $j - $i;
	$result['error'] = $errors;
	return $result;
	}

function minimise_score($score) {
	// 2026-12-29 Minimises a score transcribed from a MIDI file. Its items (paragraphs) are replaced with their minimised versions.
	// Such scores are written with English notes, whatever the settings of the project.
	$result = array('score' => '', 'nbre' => 0, 'error' => '');
	$items = $errors = array();
	foreach(preg_split("/\n[ \t]*\n\s*/u",trim(str_replace("\r",'',$score))) as $item) {
		$minimise_item = minimise_item($item,FALSE," --english");
		if($minimise_item['error'] <> '') $errors[$minimise_item['error']] = TRUE;
		$result['nbre'] += $minimise_item['nbre'];
		$items[] = $minimise_item['skip'] ? $item : $minimise_item['line'];
		}
	$result['score'] = implode("\n\n",$items);
	$result['error'] = implode(", ",array_keys($errors));
	return $result;
	}

function minimise_console_options($dir,$settings_file,$tonality_file) {
	// Files needed by the console to read notes: the convention is in the settings, names of notes in scales in the tonality file
	$options = '';
	if($settings_file <> '' AND file_exists($dir.$settings_file)) $options .= " -se ".minimise_quote_path($dir.$settings_file);
	if($tonality_file <> '' AND file_exists(tonality_resource_path($tonality_file))) $options .= " -to ".minimise_quote_path(tonality_resource_path($tonality_file));
	return $options;
	}

function minimise_quote_path($path) {
	return is_integer(strpos($path,' ')) ? '"'.$path.'"' : $path;
	}

function minimise_item($line,$trace,$options) {
	// 'skip' is TRUE if there is no minimised version, 'nbre' is the number of undetermined rests, 'error' is not empty if the item could not be read
	$result = array('skip' => TRUE, 'nbre' => 0, 'error' => '', 'line' => $line);
	$line = trim(preg_replace('/\[[^\]]*\]/u',' ',$line)); // Comments
	if($trace) echo "<p>👉 ".htmlspecialchars($line)."</p>";
	if(is_integer(strpos($line,"…")) OR is_integer(strpos($line,"_rest"))) return $result; // Already minimised
	try {
		$expression = minimise_parse($line);
		$groups = minimise_top_level($expression,$line,$trace);
		}
	catch(Exception $e) {
		$result['error'] = $e->getMessage();
		if($trace) echo "<p>FAILED: ".htmlspecialchars($result['error'])."</p>";
		return $result;
		}
	if(count($groups) == 0) {
		if($trace) echo "<p>➡ No rest can be undetermined</p>";
		return $result;
		}
	$expansion = minimise_expansion($line,$options);
	if($expansion !== FALSE) $groups = minimise_valid_groups($line,$groups,$expansion,$options,$trace);
	else {
		$groups = array();
		if($trace) echo "<p>⚠️ The console could not expand this item: it is not minimised</p>";
		}
	if(count($groups) == 0) return $result;
	$result['skip'] = FALSE;
	$result['nbre'] = array_sum(array_map('count',$groups));
	$result['line'] = minimise_apply($line,$groups);
	if($trace) echo "<p><span class=\"red-text\">Result = ".htmlspecialchars($result['line'])."</span></p>";
	return $result;
	}

function minimise_apply($line,$groups) {
	// Replaces with "_rest" the rests (start => end) of all groups
	$edits = array();
	foreach($groups as $group) $edits += $group;
	krsort($edits); // Replacing from the end keeps the positions valid
	foreach($edits as $start => $end) $line = substr($line,0,$start)." _rest ".substr($line,$end);
	$line = trim(preg_replace('/ +/',' ',$line));
	return preg_replace('/_rest ([,}])/','_rest$1',$line);
	}

function minimise_valid_groups($line,$groups,$expansion,$options,$trace) {
	// The console must give the same durations to the item and to its minimised version: returns the groups of rests for which it does.
	// 2026-12-29 If it doesn't, each half of the groups (one per expression) is tried, so that a rounding in one expression of a long score doesn't discard the others.
	if(count($groups) == 0) return $groups;
	set_time_limit(300);
	$same = (minimise_expansion(minimise_apply($line,$groups),$options) === $expansion);
	if($trace) echo "<p>".count($groups)." expression(s): ".($same ? "✓ the console gives the same durations to both versions" : "⚠️ the console gives different durations (probably roundings)")."</p>";
	if($same) return $groups;
	if(count($groups) == 1) return array();
	$half = intdiv(count($groups),2);
	$first = minimise_valid_groups($line,array_slice($groups,0,$half),$expansion,$options,$trace);
	$second = minimise_valid_groups($line,array_slice($groups,$half),$expansion,$options,$trace);
	if(count($first) == 0) return $second;
	if(count($second) == 0) return $first;
	$both = array_merge($first,$second);
	if(minimise_expansion(minimise_apply($line,$both),$options) === $expansion) return $both;
	return count($first) >= count($second) ? $first : $second;
	}

function minimise_top_level($expression,$line,$trace) {
	// Groups of rests (start => end) that can be undetermined in the item, one group per expression.
	// 2026-12-29 In an item without separators outside braces, e.g. an imported score with one expression in each line, expressions are independent.
	// The duration of the item is not calculated: with a new tempo in each line, it was a fraction too large for the arithmetic, and nothing was minimised.
	// An expression that is too complex is left as it is.
	$groups = $edits = array();
	if(count($expression['fields']) > 1) {
		minimise_expression($expression,array(1,1),$edits,$line,$trace);
		if(count($edits) > 0) $groups[] = $edits;
		return $groups;
		}
	$tempo = array(1,1); $error = NULL;
	foreach($expression['fields'][0] as $token) {
		if($token[0] == "tempo") $tempo = $token[3];
		if($token[0] <> "expression") continue;
		$edits = array();
		try {
			minimise_expression($token[3],$tempo,$edits,$line,$trace);
			if(count($edits) > 0) $groups[] = $edits;
			}
		catch(Exception $e) {
			$error = $e;
			if($trace) echo "<p>Expression ignored: ".htmlspecialchars($e->getMessage())."</p>";
			}
		}
	if(count($groups) == 0 AND $error !== NULL) throw $error;
	return $groups;
	}

function minimise_parse($line) {
	// Expression = array of fields, separator ',' or '.', each field an array of tokens (type, start, end, value).
	// The whole line is an expression with a single field unless it contains separators outside braces.
	// Types: "note" and "rest" (value = duration at the current tempo), "fraction" (rest written with '/', see minimise_field()), "undetermined" ("_rest"), "tempo", "control", "expression"
	$pattern = '~\s+|(?P<tempo>_tempo\((\d+(?:\.\d+)?)(?:/(\d+(?:\.\d+)?))?\))|(?P<control>_[a-z]+(?:-?[a-z]+)*(?:\((?:[^()]|\([^()]*\))*\))?|<<[^<>]*>>)'
		.'|(?P<number>\d+(?:/\d+)?)|(?P<dash>-)|(?P<prolong>_)|(?P<sign>[{},.]|•)|(?P<word>&?[^\s{},.•&_\-/()\[\]<>]+-?\d+&?)~Au';
	$stack = array(array('fields' => array(array()), 'separator' => ''));
	$max = strlen($line);
	for($i = 0; $i < $max; $i = $end) {
		if(!preg_match($pattern,$line,$match,PREG_UNMATCHED_AS_NULL,$i)) {
			$unknown = preg_split('/[\s{},]/',substr($line,$i),2);
			throw new Exception("Unknown token ‘".($unknown[0] <> '' ? $unknown[0] : substr($line,$i,1))."’");
			}
		$end = $i + strlen($match[0]);
		$depth = count($stack) - 1;
		$field = count($stack[$depth]['fields']) - 1;
		$tokens = &$stack[$depth]['fields'][$field];
		$last = count($tokens) - 1;
		if($match['tempo'] !== NULL) $tokens[] = array("tempo",$i,$end,minimise_divide(minimise_number($match[2]),minimise_number($match[3] ?? "1")));
		else if($match[0] == "_rest") $tokens[] = array("undetermined",$i,$end,NULL);
		else if($match['control'] !== NULL) {
			$name = preg_replace('/\(.*$/','',$match[0]);
			if($match[0][0] <> '<' AND !is_performance_control($match[0]) AND !in_array($name,array("_mm","_striated","_smooth"))) throw new Exception("Unknown token ‘".$match[0]."’");
			$tokens[] = array("control",$i,$end,NULL);
			}
		else if($match['number'] !== NULL OR $match['dash'] !== NULL) {
			$table = explode('/',$match['dash'] !== NULL ? "1" : $match[0]);
			$value = minimise_fraction(intval($table[0]),isset($table[1]) ? intval($table[1]) : 1);
			$type = isset($table[1]) ? "fraction" : "rest";
			if($value[0] > 0) {
				if($last >= 0 AND ($tokens[$last][0] == "rest" OR $tokens[$last][0] == "fraction")) { // Consecutive rests such as "3 3/4" or "--" are a single one
					$tokens[$last][2] = $end;
					$tokens[$last][3] = minimise_add($tokens[$last][3],$value);
					if($type == "fraction") $tokens[$last][0] = $type;
					}
				else $tokens[] = array($type,$i,$end,$value);
				}
			}
		else if($match['prolong'] !== NULL) {
			if($last >= 0 AND $tokens[$last][0] == "undetermined") throw new Exception("‘_’ after an undetermined rest");
			if($last >= 0 AND in_array($tokens[$last][0],array("note","rest","fraction"))) {
				$tokens[$last][2] = $end;
				$tokens[$last][3] = minimise_add($tokens[$last][3],array(1,1));
				}
			else $tokens[] = array("note",$i,$end,array(1,1));
			}
		else if($match['word'] !== NULL) {
			if(!minimise_is_note($match[0])) throw new Exception("Unknown token ‘".$match[0]."’"); // Its duration is not known here, e.g. "dhati" may be several bols
			$tokens[] = array("note",$i,$end,array(1,1));
			}
		else if($match['sign'] !== NULL) {
			unset($tokens);
			if($match[0] == '{') $stack[] = array('fields' => array(array()), 'separator' => '');
			else if($match[0] == '}') {
				if($depth == 0) throw new Exception("‘}’ without ‘{’");
				$expression = array_pop($stack);
				$stack[$depth - 1]['fields'][count($stack[$depth - 1]['fields']) - 1][] = array("expression",$i,$end,$expression);
				}
			else {
				$separator = ($match[0] == ',') ? ',' : '.';
				if($stack[$depth]['separator'] <> '' AND $stack[$depth]['separator'] <> $separator) throw new Exception("‘,’ and ‘.’ in the same expression");
				$stack[$depth]['separator'] = $separator;
				$stack[$depth]['fields'][] = array();
				}
			}
		unset($tokens);
		}
	if(count($stack) > 1) throw new Exception("‘{’ without ‘}’");
	return $stack[0];
	}

function minimise_is_note($word) {
	global $Englishnote,$Frenchnote,$Indiannote,$AltEnglishnote,$AltFrenchnote,$AltIndiannote;
	if(!preg_match('/^&?(.+?)-?\d+&?$/u',$word,$match)) return FALSE;
	if($match[1] == "key#") return TRUE;
	foreach(array($Englishnote,$AltEnglishnote,$Frenchnote,$AltFrenchnote,$Indiannote,$AltIndiannote) as $names) {
		if(in_array($match[1],$names,TRUE)) return TRUE;
		}
	return FALSE;
	}

function minimise_expression($expression,$tempo,&$edits,$line,$trace) {
	// Returns the duration of the expression and adds to $edits the rests (start => end) that can be undetermined. Inner expressions are done first:
	// making their rests undetermined doesn't change their durations.
	$fields = array();
	$count = 0;
	foreach($expression['fields'] as $tokens) {
		$fields[] = minimise_field($tokens,$tempo,$edits,$line,$trace);
		if(count($tokens) > 0) $count++;
		}
	$ref_field = minimise_reference_field($fields);
	$determined = FALSE;
	foreach($fields as $i => $field) {
		// "_rest" already in the item, see determine_rests(). An expression in which every field contains undetermined rests lasts 1 beat
		$n = count($field['undetermined']);
		if($n == 0) continue;
		$found = undetermined_rest($ref_field == -1 ? array(1,1) : $fields[$ref_field]['duration'],$field['duration'],$n,$tempo);
		foreach($field['undetermined'] as $rest) $edits[$rest['start']] = array('end' => $rest['end'], 'text' => minimise_show(minimise_multiply($found,$rest['tempo'])));
		$fields[$i]['duration'] = minimise_add($field['duration'],minimise_fraction($n * $found[0],$found[1]));
		$fields[$i]['undetermined'] = array();
		$determined = TRUE;
		}
	if($determined) $ref_field = minimise_reference_field($fields); // PolyExpand() starts again with the durations found
	if($ref_field == -1) return array(0,1);
	$duration = $fields[$ref_field]['duration'];
	if($trace AND count($fields) > 1) echo "<p>Expression of ".count($fields)." fields, field #".$ref_field." gives its duration = ".minimise_show($duration)."</p>";
	foreach($fields as $i => $field) {
		if($i == $ref_field OR count($field['rests']) == 0) continue;
		// Rests of equal real durations, whatever their notation, e.g. "1" and "_tempo(2) 2"
		$groups = array(); $sum = array(0,1);
		foreach($field['rests'] as $rest) {
			$groups[minimise_show($rest['duration'])][] = $rest;
			$sum = minimise_add($sum,$rest['duration']);
			}
		if($sum == $field['duration']) continue; // Only rests
		uasort($groups,function($a,$b) { return count($b) - count($a); }); // The largest group first
		foreach($groups as $value => $rests) {
			$n = count($rests);
			$sounds = minimise_add($field['duration'],array(-$n * $rests[0]['duration'][0],$rests[0]['duration'][1]));
			$found = undetermined_rest($duration,$sounds,$n,$tempo);
			if($trace) echo "<p>&nbsp;&nbsp;field #".$i.", ".$n." rest(s) of ".$value.", remaining duration = ".minimise_show($sounds)." ➡ undetermined rest = ".minimise_show($found).($found == $rests[0]['duration'] ? " <span class=\"green-text\">GOT IT</span>" : " (different)")."</p>";
			if($found == $rests[0]['duration']) {
				foreach($rests as $rest) $edits[$rest['start']] = $rest['end'];
				break; // All undetermined rests of a field have the same duration
				}
			}
		}
	if($expression['separator'] == '.') $duration = minimise_multiply($duration,array($count,1)); // Beats of equal durations
	return $duration;
	}

function minimise_reference_field($fields) {
	// The duration is that of the leftmost field starting with _tempo(), otherwise of the leftmost field, as in PolyExpand(). Fields containing undetermined rests are ignored.
	$ref_field = -1;
	foreach($fields as $i => $field) {
		if($field['duration'][0] == 0 OR count($field['undetermined']) > 0) continue;
		if($ref_field == -1) $ref_field = $i;
		if($field['starts_with_tempo']) return $i;
		}
	return $ref_field;
	}

function determine_rests($line) {
	// 2026-12-29 The reverse of the minimisation: undetermined rests ("_rest" or "…") are replaced with the durations that the console would give them.
	// Used by create_parts() for the tonal analysis, which can't calculate them, and for the standard AI training sets, whose rests are explicit.
	// A line that can't be read (e.g. sound-objects) is returned unchanged, and an expression that is too complex is left as it is.
	if(!is_integer(strpos($line,"…")) AND !is_integer(strpos($line,"_rest"))) return $line;
	$new_line = preg_replace('/ *… */u',' _rest ',$line);
	$text = preg_replace_callback('/\[[^\]]*\]/u',function($match) { return str_repeat(' ',strlen($match[0])); },$new_line); // Comments, positions being kept
	try {
		$groups = minimise_top_level(minimise_parse($text),$text,FALSE);
		}
	catch(Exception $e) {
		return $line;
		}
	$edits = array();
	foreach($groups as $group) $edits += $group;
	krsort($edits);
	foreach($edits as $start => $edit) {
		if(is_array($edit)) $new_line = substr($new_line,0,$start).$edit['text'].substr($new_line,$edit['end']); // Otherwise a rest that could be undetermined
		}
	return $new_line;
	}

function minimise_field($tokens,$tempo,&$edits,$line,$trace) {
	// Real durations, i.e. divided by the current tempo
	$field = array('duration' => array(0,1), 'rests' => array(), 'undetermined' => array(), 'starts_with_tempo' => FALSE);
	$this_tempo = $tempo;
	$first = TRUE; $fraction = FALSE;
	foreach($tokens as $token) {
		if($token[0] == "control") continue;
		if($token[0] == "tempo") {
			$this_tempo = minimise_multiply($tempo,$token[3]); // It replaces the preceding _tempo() of the same field
			if($first) $field['starts_with_tempo'] = TRUE;
			$first = FALSE;
			continue;
			}
		$first = FALSE;
		if($token[0] == "undetermined") {
			$field['undetermined'][] = array('start' => $token[1], 'end' => $token[2], 'tempo' => $this_tempo);
			continue;
			}
		if($token[0] == "expression") $duration = minimise_expression($token[3],$this_tempo,$edits,$line,$trace);
		else $duration = minimise_divide($token[3],$this_tempo);
		$field['duration'] = minimise_add($field['duration'],$duration);
		if($token[0] == "fraction") $fraction = TRUE;
		if($token[0] == "rest" OR $token[0] == "fraction") $field['rests'][] = array('duration' => $duration, 'start' => $token[1], 'end' => $token[2]);
		}
	if($fraction) $field['starts_with_tempo'] = FALSE; // PolyExpand() ignores the initial _tempo() if the field contains '/'
	return $field;
	}

function undetermined_rest($duration,$sounds,$n,$tempo) {
	// Duration of each of the $n undetermined rests of a field whose other elements last $sounds, in an expression lasting $duration.
	// This is the rule of PolyExpand() ("Calculate undetermined rests") in "Polymetric.c": CHANGE BOTH TOGETHER
	$gap = minimise_add($duration,array(-$sounds[0],$sounds[1]));
	if($gap[0] > 0) return minimise_fraction($gap[0],$gap[1] * $n); // Case 2: the time left is shared
	// Case 1: the field is too long, the rests extend it. Durations are relative to the tempo of the expression
	$ref = minimise_multiply($duration,$tempo);
	$field = minimise_divide(minimise_multiply($sounds,$tempo),array($n,1));
	$lcm = minimise_check(intdiv($ref[1],minimise_gcd($ref[1],$field[1])) * $field[1]);
	$pref = minimise_check($ref[0] * intdiv($lcm,$ref[1]));
	$pfield = minimise_check($field[0] * intdiv($lcm,$field[1]));
	$mgap = intdiv($pfield,$pref);
	$rest = max(1,intdiv(minimise_check(($mgap + 1) * $pref) - $pfield,$n));
	return minimise_divide(minimise_fraction($rest,$lcm),$tempo);
	}

function minimise_expansion($line,$options) {
	// Expansion by the console, as a string in which each note or silence is followed by its duration. FALSE if it failed
	global $temp_dir,$bp_application_path,$console;
	$file = $temp_dir.SLASH."minimise_".uniqid('',TRUE).".bpda";
	if(@file_put_contents($file,$line."\n") === FALSE) return FALSE;
	$output = send_to_console($bp_application_path.$console." expand -da ".minimise_quote_path($file).$options." --seed 1");
	@unlink($file);
	$text = ''; $found = FALSE;
	foreach($output as $this_line) {
		if(strpos($this_line,"Ratio = ") === 0) $found = TRUE;
		else if($found AND is_integer(strpos($this_line,"{"))) {
			$text = $this_line;
			break;
			}
		}
	if($text == '') return FALSE;
	// Tempo markers: "*3/8" (a beat lasts 3/8), "/2" (a beat lasts 1/2). The same silence may be written "-", "- _" at a faster tempo, etc.
	preg_match_all('~\*+(\d+)(?:/(\d+))?|/(\d+)|_[a-z]+(?:-?[a-z]+)*(?:\((?:[^()]|\([^()]*\))*\))?|<<.*?>>|[{},]|[^\s{},*/]+~u',$text,$matches,PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
	$result = array(); $name = ''; $duration = array(0,1); $beat = array(1,1);
	try {
		foreach($matches as $match) {
			$token = $match[0];
			if(($match[1] ?? NULL) !== NULL) $beat = minimise_fraction(intval($match[1]),intval($match[2] ?? 1));
			else if(($match[3] ?? NULL) !== NULL) $beat = minimise_fraction(1,intval($match[3]));
			else if($name <> '' AND ($token == '_' OR ($token == '-' AND $name == '-'))) $duration = minimise_add($duration,$beat);
			else {
				if($name <> '') $result[] = $name." ".minimise_show($duration);
				$name = '';
				if(in_array($token,array('{','}',',')) OR ($token[0] == '_' AND $token <> '_') OR $token[0] == '<') $result[] = $token;
				else {
					$name = $token;
					$duration = $beat;
					}
				}
			}
		}
	catch(Exception $e) {
		return FALSE;
		}
	if($name <> '') $result[] = $name." ".minimise_show($duration);
	return implode(' ',$result);
	}

// Exact arithmetic on fractions. add() and simplify() are not used because they round large terms

function minimise_check($x) {
	if(!is_int($x)) throw new Exception("Durations are too complex"); // PHP turns an integer into a float when it exceeds 64 bits
	return $x;
	}

function minimise_gcd($a,$b) {
	$a = abs($a); $b = abs($b);
	while($b > 0) {
		$c = $a % $b;
		$a = $b;
		$b = $c;
		}
	return $a;
	}

function minimise_fraction($p,$q) {
	minimise_check($p); minimise_check($q);
	if($q == 0) throw new Exception("Division by zero");
	$gcd = minimise_gcd($p,$q);
	return array(intdiv($p,$gcd),intdiv($q,$gcd));
	}

function minimise_add($a,$b) {
	return minimise_fraction($a[0] * $b[1] + $b[0] * $a[1],$a[1] * $b[1]);
	}

function minimise_multiply($a,$b) {
	return minimise_fraction($a[0] * $b[0],$a[1] * $b[1]);
	}

function minimise_divide($a,$b) {
	return minimise_fraction($a[0] * $b[1],$a[1] * $b[0]);
	}

function minimise_number($text) {
	// "3" or "1.414"
	$table = explode('.',$text);
	if(!isset($table[1])) return array(intval($text),1);
	return minimise_fraction(intval($table[0].$table[1]),10 ** strlen($table[1]));
	}

function minimise_show($a) {
	return $a[1] == 1 ? (string) $a[0] : $a[0]."/".$a[1];
	}

?>