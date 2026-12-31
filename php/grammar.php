<?php
require_once("_basic_tasks.php");
set_time_limit(0);

if(isset($_GET['file'])) $file = urldecode($_GET['file']);
else $file = '';
$file = str_replace('/',SLASH,$file); // 2026-12-31 On Windows, an address written with '/' (e.g. by synthub.php) made "ctests/-gr.NAME" the name of the file, so that its resources and MIDI ports were not found - by Claude
$url_this_page = "grammar.php?file=".urlencode($file);
save_settings("last_grammar_page",$url_this_page);
$table = explode(SLASH,$file);
$here = $filename = end($table);
$this_file = $bp_application_path.$file;
$dir = str_replace($filename,'',$this_file);
$current_directory = str_replace(SLASH.$filename,'',$file);
$current_directory = str_replace(SLASH,'/',$current_directory);
save_settings("last_grammar_directory",$current_directory);
$textarea_rows = 20;
$save_warning = $the_warning = '';
$thistype = "grammar";

$grammarWindow = 'gw_'.md5($current_directory.'/'.$filename);
// echo "grammarWindow = ".$grammarWindow."<br />";

// The following will be used for "MIDI enter notes", or passed by display_more_buttons() and used in "weights.php" to return to the current window 
echo "<script>
window.name = '".$grammarWindow."';
</script>";

// if($test) echo "grammar_file = ".$this_file."<br />";
// echo "skin = ".$skin."<br />";

$temp_folder = str_replace(' ','_',$filename)."_".my_session_id()."_temp";
$current_file = $filename; // THis will be passed to display_more_buttons()
if(!file_exists($temp_dir.$temp_folder)) mkdir($temp_dir.$temp_folder,0777,TRUE);
$default_output_name = str_replace("-gr.",'',$filename);
$default_output_name = str_replace(".bpgr",'',$default_output_name);
$output_file = $default_output_name;
$file_format = $default_output_format;
if(isset($grammar_file_format[$filename])) $file_format = $grammar_file_format[$filename]; // From _settings.php
if(isset($_POST['output_file'])) {
	$output_file = $_POST['output_file'];
	$output_file = fix_new_name($output_file,TRUE);
	}
$output_file = add_proper_extension($file_format,$output_file);
$temp_weights_file = $temp_dir."trace_".my_session_id()."_".$filename."_weights.json";

$project_name = preg_replace("/\.[a-z]+$/u",'',$output_file);
$result_file = $bp_application_path.$output_folder.SLASH.$project_name."-result.html";

$expression = '';
if(isset($_POST['expression'])) $expression = trim($_POST['expression']);
if(isset($_POST['new_convention']))
	$new_convention = $_POST['new_convention'];
else $new_convention = '';

if(isset($_POST['reload'])) {
	@unlink($refresh_file);
    header("Location: ".$url_this_page,TRUE,303);
    exit();	
	}
require_once("_header.php");
display_console_state();

$temp_midi_ressources = $temp_dir."trace_".my_session_id()."_".$filename."_";

echo "<p>";
echo "&nbsp;".workspace_button($current_directory,TRUE,TRUE);
echo "&nbsp;".new_project_button("gr",$current_directory,$filename);

$hide = $need_to_save = FALSE;
$no_save_midiresources = FALSE;
$true_bp_grammar = FALSE;
$grammar_has_structures = FALSE;
$reason_not_true = '';

if(isset($_POST['use_convention'])) {
	$new_convention = use_convention($this_file);
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	echo "<div class=\"warning\">👉 Current note convention for this grammar will now be <span class=\"red-text\">‘".ucfirst(note_convention(intval($new_convention)))."’</span>. If necessary, change it in the settings file.</div>";
	}

if(isset($_POST['delete_chan'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(TRUE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_chan\([^\)]+\)/u",' ',$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

if(isset($_POST['delete_ins'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(TRUE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_ins\([^\)]+\)/u",' ',$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

if(isset($_POST['delete_part'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(TRUE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_part\([^\)]+\)/u",' ',$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

if(isset($_POST['delete_tempo'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(TRUE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_tempo\([^\)]+\)/u",' ',$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}
	
if(isset($_POST['delete_volume'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(TRUE,TRUE,$content);
	$newcontent = $extract_data['content'];
	$newcontent = preg_replace("/_volume\([^\)]+\)/u",' ',$newcontent);
	$_POST['thistext'] = $newcontent;
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}
	
if(isset($_POST['apply_changes_instructions'])) {
	$content = @file_get_contents($this_file,TRUE);
	$newcontent = apply_changes_instructions($content);
	$_POST['thistext'] = str_replace("@&",'',$newcontent);
	$need_to_save = TRUE;
	$no_save_midiresources = TRUE;
	}

if(isset($_POST['set_csound_file']) AND isset($_POST['new_csound_file']) AND $_POST['new_csound_file'] <> '') {
	// "Change instruments": the selected "-cs" file is added on top of the grammar (2026-11-18)
	// or the selected "-sc" file in real-time SuperCollider (2026-11-21), replacing the line of another file of the same kind
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(TRUE,TRUE,$content);
	$_POST['thistext'] = add_csound_resource_to_content($extract_data['content'],basename($_POST['new_csound_file']),isset($_POST['change_for_osc']));
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

// 2026-11-24 Python program receiving real-time OSC ("-py.NAME" line), chosen on the panel of real-time OSC (oscrt_program_line())
if(isset($_POST['set_python_file']) AND isset($_POST['new_python_file'])) {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(TRUE,TRUE,$content);
	$_POST['thistext'] = add_python_to_content($extract_data['content'],($_POST['new_python_file'] == "-") ? '' : basename($_POST['new_python_file']));
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

// 2026-11-23 A grammar declaring no settings file gets the CHOOSE/CREATE buttons of data pages (settings_choose_create_form())
if(isset($_POST['create_settings_file']) AND isset($_POST['new_settings_file']) AND trim($_POST['new_settings_file']) <> '') {
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(TRUE,TRUE,$content);
	$new_settings = good_name("se",trim($_POST['new_settings_file']),'');
	create_settings_file_from_template($dir,$new_settings);
	$_POST['thistext'] = add_settings_to_content($extract_data['content'],$new_settings);
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

if(isset($_GET['newsynth']) AND $_GET['newsynth'] <> '') { // 2026-12-31 Sound chosen in synthub.php
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(TRUE,TRUE,$content);
	$_POST['thistext'] = synthub_new_choice($extract_data['content'],$url_this_page);
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	}

if(isset($_GET['newsettings']) AND $_GET['newsettings'] <> '') {
	// Chosen in settings_list.php, which reloads this page in its own tab (since 2026-12-19; in a new tab, with "newtab", only if that tab had been closed)
	$content = @file_get_contents($this_file,TRUE);
	$extract_data = extract_data(TRUE,TRUE,$content);
	$_POST['thistext'] = add_settings_to_content($extract_data['content'],basename(urldecode($_GET['newsettings'])));
	$no_save_midiresources = TRUE;
	$need_to_save = TRUE;
	if(isset($_GET['newtab'])) echo "<div class=\"warning\"><span class=\"red-text\">WARNING: this is a new tab/window. Close the previous one to avoid mixing versions!</span></div>";
	// The address no longer carries the choice, so that REFRESH THIS PAGE doesn't apply it again
	echo "<script>history.replaceState(null,'',".json_encode($url_this_page).");</script>";
	}

$refresh_file = $temp_dir."trace_".my_session_id()."_".$filename."_midiport_refresh";
if(isset($_POST['savemidiport'])) {
	save_midiressources($filename,TRUE);
	$save_warning = saved_file_alert($filename."_midiport");
	@unlink($refresh_file);
	}

if(isset($_POST['new_file_format'])) {
	$file_format = $_POST['new_file_format'];
	if($file_format == "rtmidi" OR $file_format == "csoundrt" OR $file_format == "scrt" OR $file_format == "osc") read_midiressources($filename);
	$no_save_midiresources = TRUE;
	}
save_settings2("grammar_file_format",$filename,$file_format); // To _settings.php
if($need_to_save OR isset($_POST['savethisfile']) OR isset($_POST['compilegrammar'])) {
	if(isset($_POST['savethisfile'])) $save_warning = saved_file_alert($filename);
	$content = $_POST['thistext'];
	if(isset($_POST['alphabet_file'])) $alphabet_file = $_POST['alphabet_file'];
	else $alphabet_file = '';
	if(isset($_POST['sync_change'])) $sync_change = $_POST['sync_change'];
	else $sync_change = 0;
	if(isset($_POST['note_convention'])) $note_convention = $_POST['note_convention'];
//	if(isset($_POST['random_seed'])) $random_seed = $_POST['random_seed'];
//	else $random_seed = 0;
	$file_path = $temp_dir.$tracelive_folder.SLASH."_saved_settings";
	if(isset($_POST['settings_file']) OR isset($settings_file)) {
		if(isset($_POST['settings_file'])) $settings_file = $_POST['settings_file'];
		file_put_contents($file_path,$dir.$settings_file);
		@chmod($file_path,$permissions);
		}
	else @unlink($file_path);
	$content = recode_entities($content);
	$content = preg_replace("/ +/u",' ',$content);
	$the_warning = save($this_file,$filename,$top_header,$content);
	if(isset($_POST['savethisfile'])) $the_warning .= timebase_declarations_warning($content); // 2026-11-26
	// 2026-12-03 '_sync_grammar' is written before '_saved_grammar', otherwise the console could load a synchronised change at once
	$file_path = $temp_dir.$tracelive_folder.SLASH."_sync_grammar";
	if($sync_change) {
		file_put_contents($file_path,$dir.$filename);
		@chmod($file_path,$permissions);
		}
	else @unlink($file_path);
	$file_path = $temp_dir.$tracelive_folder.SLASH."_saved_grammar";
	file_put_contents($file_path,$dir.$filename);
	@chmod($file_path,$permissions);
	$file_path = $temp_dir.$tracelive_folder.SLASH."_saved_alphabet";
	if(isset($_POST['alphabet_file']) AND $_POST['alphabet_file'] <> '') {
		$alphabet_file = $_POST['alphabet_file'];
		file_put_contents($file_path,$dir.$alphabet_file);
		@chmod($file_path,$permissions);
		}
	else @unlink($file_path);
	// Real-time Csound uses the MIDI ports for interaction, e.g. _script(wait for C3 channel 1)
	if(($file_format == "rtmidi" OR $file_format == "csoundrt" OR $file_format == "scrt" OR $file_format == "osc") AND !$no_save_midiresources) {
		if(file_exists($refresh_file)) {
			read_midiressources($filename);
			store_midiressources($filename);
			@unlink($refresh_file);
			}
		else save_midiressources($filename,FALSE);
		}
	echo "<script>clearsave();</script>";
	}
else read_midiressources($filename);

$output_file = trim(str_replace(".bpda",'',$output_file));
$output_file = trim(str_replace(".sco",'',$output_file));
$output_file = trim(str_replace(".mid",'',$output_file));
$output_file = trim(str_replace(".csv",'',$output_file));
if($file_format == "data") {
	if($output_file == '') $output_file = $default_output_name;
	$output_file .= ".bpda";
	}
if($file_format == "csound") {
	if($output_file == '') $output_file = $default_output_name;
	$output_file .= ".sco";
	}
if($file_format == "midi") {
	if($output_file == '') $output_file = $default_output_name;
	$output_file .= ".mid";
	}
if($file_format == "eventlist") {
	if($output_file == '') $output_file = $default_output_name;
	$output_file .= ".csv";
	}
if($file_format == '') $output_file = $default_output_name;

if(isset($_POST['show_production']))
	$show_production = $_POST['show_production'];
if(isset($_POST['trace_production']))
	$trace_production = $_POST['trace_production'];
if(isset($_POST['produce_all_items']))
	$produce_all_items = $_POST['produce_all_items'];

$output_folder = set_output_folder($output_folder);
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
echo link_to_help();

ai_ask_button($file); // 2026-11-27 AI agent - by Claude
echo "<h2>Grammar project “".$filename."”</h2>";
save_settings("last_grammar_name",$filename);

/*
$link = "test-image.html";
echo "<div style=\"float:right;\"><p style=\"border:2px solid gray; background-color:azure; width:17em; padding:2px; text-align:center; border-radius: 6px;\">
<a onmouseover=\"popupWindow = window.open('".$link."','CANVAS_test','width=500,height=500,left=200'); return false;\"
   onmouseout=\"popupWindow.close();\"
   href=\"".$link."\">Test image to verify that your<br />environment supports CANVAS</a><br />(You may need to authorize pop-ups)</p></div>";
*/

if(isset($_POST['compilegrammar'])) {
	$error_mssg = '';
	if(isset($_POST['alphabet_file'])) $alphabet_file = $_POST['alphabet_file'];
	else $alphabet_file = '';
	if(isset($_POST['weights_file'])) $weights_file = $_POST['weights_file'];
	else $weights_file = '';
	if(isset($_POST['settings_file'])) $settings_file = $_POST['settings_file'];
	else $settings_file = '';
	if(isset($_POST['csound_file'])) $csound_file = $_POST['csound_file'];
	else $csound_file = '';
	if(isset($_POST['tonality_file'])) $tonality_file = $_POST['tonality_file'];
	else $tonality_file = '';
	$application_path = $bp_application_path;
	$command = $application_path."bp compile";
	$thistext = $dir.$filename;
	if(is_integer(strpos($thistext,' ')))
		$thistext = '"'.$thistext.'"';
	$command .= " -gr ".$thistext;
	if($settings_file <> '') {
		if(!file_exists($dir.$settings_file)) {
			echo "<p style=\"color:red;\">WARNING: ".$dir.$settings_file." not found</p>";
			}
		else $command .= " -se ".$dir.$settings_file;
		}
	$thisalphabet = $alphabet_file;
	if(is_integer(strpos($thisalphabet,' ')))
		$thisalphabet = '"'.$thisalphabet.'"';
	if($alphabet_file <> '') {
		if(!file_exists($dir.$alphabet_file)) {
			echo "<p style=\"color:red;\">WARNING: ".$dir.$alphabet_file." not found</p>";
			}
		else $command .= " -al ".$dir.$alphabet_file; // "-al" replaced "-ho" 2024-06-12
		}
	if($csound_file <> '') {
		if(!file_exists(csound_resource_path($csound_file))) {
			echo "<p style=\"color:red;\">WARNING: ".csound_resource_path($csound_file)." not found</p>";
			}
		else $command .= " -cs ".csound_resource_path($csound_file);
		}
	if($tonality_file <> '') {
		if(!file_exists(tonality_resource_path($tonality_file))) {
			$error_mssg .= "<br /><span class=\"red-text\">WARNING: ".tonality_resource_path($tonality_file)." not found</span><br />";
			$error = TRUE;
			}
		else $command .= " -to ".tonality_resource_path($tonality_file);
		}
	$tracefile = $temp_dir."trace_".my_session_id()."_".$filename.".txt";
	$command .= " --traceout ".$tracefile;
	echo "<span id=\"timespan\" style=\"color:red; background-color:white; padding:6px; border-radius:6px;\">".$command."</span>";
	$o = send_to_console($command);
	$trace_link = '';
	if(file_exists($tracefile)) {
		$trace_content = file_get_contents($tracefile);
		if($trace_content !== false && strlen($trace_content) > 5)
			$trace_link = clean_up_file_to_html($tracefile);
		}
	if($trace_link <> '') echo "<p><big>👉 <span class=\"red-text\">Errors found! Open the </span> <a onclick=\"window.open('".nice_url($trace_link)."','trace','width=800,height=800'); return false;\" href=\"".nice_url($trace_link)."\">trace file</a>!</big></p>";
	//	}
	else echo "<p><span class=\"red-text\">➡</span> <span class=\"green-text\">No error.</span></p>";
	@unlink($tracefile);
	reformat_grammar(FALSE,$this_file);
	}
else {
/*	if(isset($_POST['random_seed'])) $random_seed = $_POST['random_seed'];
	else $random_seed = 0; */
	echo "<form method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
	echo "<input type=\"hidden\" name=\"output_file\" value=\"".$output_file."\">";
	// echo "<input type=\"hidden\" name=\"file_format\" value=\"".$file_format."\">";
//	echo "<input type=\"hidden\" name=\"random_seed\" value=\"".$random_seed."\">";
	echo "Location of output files: <span class=\"green-text\">".$bp_application_path."</span>";
	echo "<input type=\"text\" name=\"output_folder\" size=\"15\" value=\"".$output_folder."\">";
	echo "&nbsp;<input class=\"save\" type=\"submit\" onclick=\"clearsave();\" name=\"change_output_folder\" value=\"SAVE THIS LOCATION\"><br />➡ This is a global setting for all projects in this session<br /><i>Folder will be created if necessary…</i>";
	echo "</form>";
	}

if($test) echo "grammar_file = ".$this_file."<br />";

$upload_message = upload_project("grammar");
if($upload_message <> '') $need_to_save = FALSE;
$undo_upload_project_message = undo_upload_project();

try_create_new_file($this_file,$filename);
$content = @file_get_contents($this_file);
if($content === FALSE) ask_create_new_file($url_this_page,$filename);
if(MB_CONVERT_OK) $content = mb_convert_encoding($content,'UTF-8','UTF-8');
$metronome = 0;
$nature_of_time = $objects_file = $csound_file = $tonality_file = $alphabet_file = $data_file = $settings_file = $orchestra_file = $interaction_file = $midisetup_file = $timebase_file = $keyboard_file = $glossary_file = $weights_file = '';
$nature_of_time_settings = STRIATED;
$grammar_has_structures = FALSE;
$extract_data = extract_data(TRUE,TRUE,$content);
echo "<p class=\"green-text\">".$extract_data['headers']."</p>";
$content = $extract_data['content'];
$alphabet_file = $extract_data['alphabet'];
$data_file = $extract_data['data'];
$objects_file = $extract_data['objects'];
$csound_file = $extract_data['csound'];
$sc_file = $extract_data['supercollider']; // 2026-11-20 SuperCollider resource ('-sc' file)
$python_file = $extract_data['python']; // 2026-11-24 Python program receiving real-time OSC ('-py.NAME' line)
$synth_file = $extract_data['synth']; // 2026-12-31 Sound of the synthesizer ('-sy' file)
$lights_file = $extract_data['lights']; // 2026-12-29 Lights ('-li' file)
$tonality_file = $extract_data['tonality'];
$settings_file = $extract_data['settings'];
$orchestra_file = $extract_data['orchestra'];
$interaction_file = $extract_data['interaction'];
$midisetup_file = $extract_data['midisetup'];
$timebase_file = $extract_data['timebase'];
$keyboard_file = $extract_data['keyboard'];
$glossary_file = $extract_data['glossary'];
$weights_file = $extract_data['weights'];
$metronome = $metronome_in_grammar = $extract_data['metronome'];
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
$show_production = $trace_production = $note_convention = $non_stop_improvize = $p_clock = $q_clock = $striated_time = $max_time_computing = $produce_all_items = $random_seed = $quantization = $time_resolution = $live_grammar = $live_settings = $sync_change = 0;
$csound_default_orchestra = '';
$parse_mode = "ANAL";
$diapason = 440; $C4key = 60;
$dir_base = str_replace($bp_application_path,'',$dir);
$found_orchestra_in_settings = $quantize = $play_each_sub = FALSE;
if($settings_file <> '' AND file_exists($dir.$settings_file)) {
	convert_to_json($dir,$settings_file);
	if(!$bad_settings) {
		$content_json = @file_get_contents($dir.$settings_file,TRUE);
		$settings = json_decode($content_json,TRUE);
		if(isset($settings['DisplayProduce'])) $show_production = $settings['DisplayProduce']['value'];
		if(isset($settings['TraceProduce'])) $trace_production = $settings['TraceProduce']['value'];
		$play_each_sub = $settings['UseEachSub']['value'];
		$max_items = $settings['MaxItemsProduce']['value'];
		$p_clock = $settings['Pclock']['value'];
		$q_clock = $settings['Qclock']['value'];
		$max_time_computing = $settings['MaxConsoleTime']['value'];
		$produce_all_items = $settings['AllItems']['value'];
		$diapason = $settings['A4freq']['value'];
		$C4key = $settings['C4key']['value'];
		$time_resolution = $settings['Time_res']['value'];
		$quantization = $settings['Quantization']['value'];
		$quantize = $settings['Quantize']['value'];
		$nature_of_time_settings = $settings['Nature_of_time']['value'];
		$note_convention = $settings['NoteConvention']['value'];
		$non_stop_improvize = $settings['Improvize']['value'];
		if(isset($settings['ParseMode'])) $parse_mode = $settings['ParseMode']['value'];
		if(isset($settings['LiveGrammar'])) $live_grammar = $settings['LiveGrammar']['value'];
		if(isset($settings['LiveSettings'])) $live_settings = $settings['LiveSettings']['value'];
		if(isset($settings['SyncChange'])) $sync_change = $settings['SyncChange']['value'];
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

if($test) echo "url_this_page = ".$url_this_page."<br />";

if($live_grammar) {
	echo "<form method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
echo "<p style=\"text-align:left;\">";
	echo "<input class=\"edit\" type=\"submit\" name=\"\" value=\"REFRESH THIS PAGE\"> <i>if grammar changed elsewhere</i>";
	echo "</form>";
	}

$csound_is_responsive = FALSE;
echo "<div style=\"float:right; padding:6px; background-color:transparent;\">";
$csound_is_responsive = check_csound();
check_supercollider(); // 2026-11-21
if($file_format == "osc" OR lights_need_python($lights_file,$file_format)) check_osc($python_file <> '' OR lights_need_python($lights_file,$file_format)); // 2026-11-24 Python and the OSC resource folder
watchdog_notice(); // 2026-11-22
link_to_tonality();
echo "</div>";
echo "<form method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
echo "<table cellpadding=\"8px;\" id=\"topmidiports\" class=\"thinborder\" style=\"width:1%;\"><tr>";
echo "<td style=\"width:1%;\">"; // 2026-11-21 Both columns are as narrow as their content allows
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
	echo "<input type=\"text\" name=\"output_file\" size=\"25\" value=\"".$output_file."\"></p>";
	if($file_format == "csound") {
		echo "<p>";
		csound_orchestra_line(($csound_orchestra <> '') ? $csound_orchestra : $csound_default_orchestra,$csound_file);
		echo "</p>";
		}
	midi_ports_width_placeholder(); // 2026-11-22 Same width as with MIDI ports
	dmx_not_real_time($lights_file); // 2026-12-29 Lights
	}
else if($file_format == "csoundrt") {
	// Real-time Csound: notes are played by Csound, MIDI ports are used for interaction
	echo "<input type=\"hidden\" name=\"output_file\" value=\"".$output_file."\">";
	$this_orchestra = ($csound_orchestra <> '') ? $csound_orchestra : $csound_default_orchestra;
	csoundrt_panel($this_orchestra,$csound_file);
	display_midi_ports($filename,$interaction_file);
	}
else if($file_format == "osc") {
	// Real-time OSC: notes are sent to a program such as Max or Pd, MIDI ports are used for interaction
	echo "<input type=\"hidden\" name=\"output_file\" value=\"".$output_file."\">";
	oscrt_panel($sc_file,$csound_file,$python_file,"grammar",$filename,$url_this_page);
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
	if($file_format == "rtmidi") synthub_project_line($synth_file,$dir,$file,$url_this_page); // 2026-12-31 Sound loaded in the synthesizer (_synthub.php)
	}
read_midiressources($filename);
// if($file_format == "rtmidi") echo " 👉 Delete the name if you change a number!";
echo "</td>";
echo "<td id=\"topmidiports\" style=\"vertical-align:middle; width:1%;\">";
if($file_format == '') {
	$file_format = "rtmidi";
	save_settings2("grammar_file_format",$filename,$file_format);
	}
show_file_format_choice("grammar",$file_format,$url_this_page,$filename);
echo "</td>";
echo "<input type=\"hidden\" name=\"settings_file\" value=\"".$settings_file."\">";
echo "<input type=\"hidden\" name=\"csound_file\" value=\"".$csound_file."\">";
echo "<input type=\"hidden\" name=\"tonality_file\" value=\"".$tonality_file."\">";
echo "<input type=\"hidden\" name=\"sync_change\" value=\"".$sync_change."\">";
$error = $error2 = FALSE;
if($produce_all_items > 0) $action = "produce-all";
else $action = "produce";
// $link_produce = "produce.php?instruction=".$action."&grammar=".urlencode($this_file);
$link_produce = "produce.php?instruction=".$action."&grammar=".urlencode($this_file)."&keepalive=1";
$upload_mssg = '';
$result_upload = upload_related($dir);

// Only one warning generated by calls to upload_related_form() is displayed, because the 'fileInput' identifier must be unique

if($alphabet_file <> '') {
	if(!file_exists($dir.$alphabet_file)) {
		$upload_mssg .= upload_related_form($dir,$alphabet_file,"alphabet");
		$error = TRUE;
		}
	else $link_produce .= "&alphabet=".urlencode($dir.$alphabet_file);
	}
if($data_file <> '') {
	if(!file_exists($dir.$data_file)) {
		$upload_mssg .= upload_related_form($dir,$data_file,"data");
		$error = TRUE;
		}
	}
if($weights_file <> '') {
	if(!file_exists($dir.$weights_file)) {
	//	$upload_mssg = upload_related_form($dir,$weights_file,"weights");
		echo "<p>⚠️  <span class=\"red-text\">WARNING:</span> <span class=\"green-text\">‘".$weights_file."’</span> not yet saved</p>";
		$error2 = TRUE;
		}
	}
if($settings_file <> '') {
	if(!file_exists($dir.$settings_file)) {
		$upload_mssg .= upload_related_form($dir,$settings_file,"settings");
		$error = TRUE;
		}
	else $link_produce .= "&settings=".urlencode($dir.$settings_file);
	}
if($objects_file <> '') {
	if(!file_exists($dir.$objects_file)) {
		$upload_mssg .= upload_related_form($dir,$objects_file,"objects");
		$error = TRUE;
		}
	else $link_produce .= "&objects=".urlencode($dir.$objects_file);
	}
if($timebase_file <> '') {
	if(!file_exists(timebase_dir($dir).$timebase_file)) {
		$upload_mssg .= upload_related_form(timebase_dir($dir),$timebase_file,"timebase");
		$error = TRUE;
		}
	else {
		$link_produce .= "&timebase=".urlencode(timebase_dir($dir).$timebase_file);
		if(!play_ticks("grammar",$filename)) $link_produce .= "&mute_ticks=1"; // 2026-11-25 "Play ticks" unchecked
		}
	}
if($glossary_file <> '') { // 2026-12-06 Glossary: definitions of variables, replaced when items are played (produce.php)
	if(!file_exists($dir.$glossary_file)) echo "<p>⚠️ <span class=\"red-text\">WARNING:</span> <span class=\"green-text\">‘".$glossary_file."’</span> was not found: the variables it defines will not be played</p>";
	else $link_produce .= "&glossary=".urlencode($dir.$glossary_file);
	}
if($interaction_file <> '') { // 2026-12-04 Interaction file, used in real time with a MIDI input (produce.php)
	if(!file_exists($dir.$interaction_file)) echo "<p>⚠️ <span class=\"red-text\">WARNING:</span> <span class=\"green-text\">‘".$interaction_file."’</span> was not found: MIDI interactions will be ignored</p>";
	else $link_produce .= "&interaction=".urlencode($dir.$interaction_file);
	}
if($synth_file <> '' AND ($synth_path = synthub_path($synth_file,$dir)) <> '') $link_produce .= "&synth=".urlencode($synth_path); // 2026-12-31 Sound loaded in the synthesizer, in real-time MIDI
if($lights_file <> '' AND file_exists($dir.$lights_file)) $link_produce .= "&lights=".urlencode($dir.$lights_file); // 2026-12-29 Lights (DMX512), in real time; a missing file is reported by dmx_line()
if($keyboard_file <> '') {
	if(!file_exists($dir.$keyboard_file)) {
		$upload_mssg .= upload_related_form($dir,$keyboard_file,"keyboard");
		$error = TRUE;
		}
	}
if($csound_file <> '') {
	if(!file_exists(csound_resource_path($csound_file))) {
		$upload_mssg .= "<br /><span class=\"red-text\">WARNING: </span><span class=\"green-text\">".csound_resource_path($csound_file)."</span> not found<br />";
		$error = TRUE;
		}
	else {
		$link_produce .= "&csound_file=".urlencode($csound_file);
		if($file_format == "osc" AND !oscrt_csound_wanted("grammar",$filename)) $link_produce .= "&osc_csound=0"; // 2026-11-29 "Sounds with real-time Csound" unchecked
		}
	}
if($sc_file <> '') {
	// 2026-11-21 The '-sc' file is only used in real-time SuperCollider and OSC: other formats use the '-cs' file
	if(!file_exists(resource_path("supercollider",$sc_file))) {
		if($file_format == "scrt" OR $file_format == "osc") $upload_mssg .= "<br /><span class=\"red-text\">WARNING: </span><span class=\"green-text\">".$sc_file."</span> not found in ‘supercollider_resources’<br />";
		}
	else $link_produce .= "&sc_file=".urlencode($sc_file);
	}
if($tonality_file <> '') {
	if(!file_exists(tonality_resource_path($tonality_file))) {
		$upload_mssg .= "<br /><span class=\"red-text\">WARNING: </span><span class=\"green-text\">".tonality_resource_path($tonality_file)."</span> not found<br />";
		$error = TRUE;
		}
	else $link_produce .= "&tonality_file=".urlencode($tonality_file);
	}
if($csound_orchestra == '') $csound_orchestra = $csound_default_orchestra;
if($csound_orchestra <> '') {
	if(file_exists($dir.$csound_orchestra)) {
		move_to_csound_resources($dir,$csound_orchestra);
		sleep(1);
		}
	check_function_tables($dir,$csound_file);
	if(file_exists(csound_resource_path($csound_orchestra))) $link_produce .= "&csound_orchestra=".urlencode($csound_orchestra);
	}
$url_settings = "settings.php?file=".urlencode($dir_base.$settings_file)."&source=".urlencode(str_replace(' ','_',$filename));
if($file_format == "csound") {
	$cs = $output_file;
	$output_file = str_replace(".sco",'',$output_file);
	$link_produce .= "&score=".urlencode($output.SLASH.$cs);
	}
if($file_format == "midi") {
	$midi_file = $output_file;
	$output_file = str_replace(".mid",'',$output_file);
	$link_produce .= "&midifile=".urlencode($output.SLASH.$midi_file);
	}
if($file_format == "eventlist") {
	$eventlist_file = $output_file;
	$link_produce .= "&eventlistfile=".urlencode($output.SLASH.$eventlist_file);
	}
if(($file_format == "rtmidi" OR $file_format == "csoundrt" OR $file_format == "scrt" OR $file_format == "osc" OR $file_format == "csound" OR $file_format == "midi") AND $action == "produce-all") $output_file .= ".bpda";
/* if($file_format == "rtmidi" AND file_exists($refresh_file)) $refresh_instruction = "document.getElementById('refresh').style.display = 'inline';";
else $refresh_instruction = ''; */
$window_name = window_name($filename);
$link_produce .= "&output=".urlencode($output.SLASH.$output_file)."&format=".$file_format;
if($show_production > 0)
	$link_produce .= "&show_production=1";
if($trace_production > 0)
	$link_produce .= "&trace_production=1";
$link_produce .= "&here=".urlencode($here);

echo "</tr>";
echo "</table>";
echo "<br />";
// if($grammar_has_templates) {
if($true_bp_grammar) {
	$action = "templates";
	$link_produce_templates = "produce.php?instruction=".$action."&grammar=".urlencode($this_file)."&keepalive=1";
	//"&output=".urlencode($output.SLASH).".txt";
	$link_produce_templates .= "&output=".urlencode($output.SLASH."templates.txt")."&format=data";
	$link_produce_templates .= "&here=".urlencode($here);
	if($alphabet_file <> '') {
		if(!file_exists($dir.$alphabet_file)) {
		/*	$upload_mssg .= upload_related_form($dir,$alphabet_file,"alphabet");
			$error = TRUE; */
			}
		else $link_produce_templates .= "&alphabet=".urlencode($dir.$alphabet_file);
		}
//	if($settings_file <> '')
//		$link_produce_templates .= "&settings=".urlencode($dir.$settings_file);
	}
echo "<div style=\"padding:1em; width:680px; background-color:transparent;\" class=\"thinborder2\">";
if($settings_file <> '' AND file_exists($dir.$settings_file)) {
	echo "<input class=\"edit\"  style=\"float:right;\" type=\"submit\" name=\"editsettings\" onclick=\"event.preventDefault(); if(checksaved()) {window.open('".nice_url($url_settings)."','".$settings_file."','width=800,height=800,left=100'); return false;}\" value=\"⚙️ EDIT ‘".$settings_file."’\">";
//	echo "<input class=\"edit\" style=\"float:right;\" type=\"submit\" name=\"editsettings\" onclick=\"window.open('".nice_url($url_settings)."','".$settings_file."','width=800,height=800,left=100'); \" value=\"EDIT ‘".$settings_file."’\">";
	}
if($settings_file == '' OR !file_exists($dir.$settings_file)) {
	$time_resolution = 10; //  10 milliseconds by default
	if(isset($metronome) AND is_numeric($metronome) AND $metronome > 0) {
		$p_clock = intval($metronome * 10000);
		$q_clock = 600000;
		$gcd = gcd($p_clock,$q_clock);
		$p_clock = $p_clock / $gcd;
		$q_clock = $q_clock / $gcd;
		if(intval($metronome) == $metronome) $metronome = intval($metronome);
		else $metronome = sprintf("%.3f",$metronome);
		echo "<p>⏱ Time base: <span class=\"red-text\">".$p_clock."</span> ticks in <span class=\"red-text\">".$q_clock."</span> seconds (metronome = <span class=\"red-text\">".$metronome."</span> beats/mn)<br />";
		if(!is_numeric($nature_of_time)) $nature_of_time = STRIATED;
		}
	else {
		$metronome =  60;
		$p_clock = $q_clock = 1;
		if($time_structure <> '')
			echo "<p>⏱ Metronome (time base) is not properly specified. It will be set to <span class=\"red-text\">60</span> beats per minute. Time structure is <span class=\"red-text\">".$time_structure."</span> as indicated in data.</p>";
		else {
			$nature_of_time = STRIATED;
			echo "<p>⏱ Metronome (time base) and structure of time are neither specified in grammar nor set up by a ‘-se’ file.<br />Therefore metronome will be set to <span class=\"red-text\">60</span> beats per minute and time structure to <span class=\"red-text\">STRIATED</span>.</p>";
			}
		}
	echo "•&nbsp;Time resolution = <span class=\"red-text\">".$time_resolution."</span> millisecond(s) (by default)<br />";
	echo "•&nbsp;No quantization<br />";
	if($settings_file == '') settings_choose_create_form($dir,$filename,$url_this_page);
	}
else {
	if($p_clock > 0 AND $q_clock > 0) {
		$metronome_settings = 60 * $q_clock / $p_clock;
		}
	else $metronome_settings = 0;
	if($metronome > 0 AND $metronome <> $metronome_settings) {
		echo "⚠️&nbsp;Conflict: metronome is ".$metronome_settings." beats/mn as per <span class=\"green-text\">‘".$settings_file."’</span><br />&nbsp;&nbsp;and ".$metronome." beats/mn in grammar. We'll use <span class=\"red-text\">".$metronome."</span> beats/mn<br />";
		}
	if(!is_numeric($metronome)) $metronome = $metronome_settings;
	if($metronome <> intval($metronome)) $metronome = sprintf("%.3f",$metronome);
	if(($nature_of_time_settings <> $nature_of_time) AND (is_numeric($nature_of_time))) {
		echo "⚠️&nbsp;Conflict: time structure is ".nature_of_time($nature_of_time_settings)." as per <span class=\"green-text\">‘".$settings_file."’</span><br />&nbsp;&nbsp;and ".nature_of_time($nature_of_time)." in grammar. We'll use <span class=\"red-text\">".nature_of_time($nature_of_time)."</span><br />";
		}
	if(!is_numeric($nature_of_time)) $nature_of_time = $nature_of_time_settings;
	if($metronome > 0. AND $nature_of_time == STRIATED) {
		echo "⏱ Metronome = <span class=\"red-text\">".$metronome."</span> beats/mn<br />";
		}
	if($time_resolution > 0) echo "•&nbsp;Time resolution = <span class=\"red-text\">".$time_resolution."</span> millisecond(s) as per <span class=\"green-text\">‘".$settings_file."’</span><br />";
	if($quantize) {
		echo "•&nbsp;Quantization = <span class=\"red-text\">".$quantization."</span> millisecond(s) as per <span class=\"green-text\">‘".$settings_file."’</span>";
		if($time_resolution > $quantization) echo "&nbsp;<span class=\"red-text\">➡</span>&nbsp;may be raised to <span class=\"red-text\">".$time_resolution."</span>&nbsp;ms…";
		echo "<br />";
		}
	else echo "•&nbsp;No quantization<br />";
	}
if($nature_of_time == STRIATED) echo "•&nbsp;Time is <span class=\"red-text\">".nature_of_time($nature_of_time)."</span><br />";
else echo "•&nbsp;Time is <span class=\"red-text\">".nature_of_time($nature_of_time)."</span> (no fixed tempo)<br />";
if($non_stop_improvize > 0) {
	if($max_items == 0) $max_items = 20;
	echo "• <span class=\"red-text\">Non-stop improvize</span> as per <span class=\"green-text\">‘".$settings_file."’</span>";
	if($file_format <> "rtmidi" AND $file_format <> "csoundrt" AND $file_format <> "scrt" AND $file_format <> "osc") echo ": <i>only ".$max_items." variations will be produced</i>";
	echo "<br />";
	}
if($play_each_sub > 0) {
	echo "• <span class=\"red-text\">Play each substitution</span> (SUB grammar) as per <span class=\"green-text\">‘".$settings_file."’</span>";
	echo "<br />";
	}
if($diapason <> 440) echo "• <span class=\"red-text\">Diapason</span> (A4 frequency) = <span class=\"red-text\">".$diapason."</span> Hz as per <span class=\"green-text\">‘".$settings_file."’</span><br />";
if($C4key <> 60) {
	echo "• <span class=\"red-text\">C4 key number</span> = <span class=\"red-text\">".$C4key."</span> as per <span class=\"green-text\">‘".$settings_file."’</span>";
	if($file_format == "csound") echo " ➡ this has no incidence on Csound scores";
	echo "<br />";
	}
if($found_elsewhere AND $objects_file <> '') echo "• <span class=\"red-text\">Sound-object prototype</span> file = <span class=\"green-text\">‘".$objects_file."’</span> found in <span class=\"green-text\">‘".$alphabet_file."’</span><br />";
if($produce_all_items == 1) {
	echo "• <span class=\"red-text\">Produce all items</span> is set ON by <span class=\"green-text\">‘".$settings_file."’</span>";
	if($file_format <> "rtmidi" AND $file_format <> "csoundrt" AND $file_format <> "scrt" AND $file_format <> "osc") echo ": <i>only ".$max_items." variations will be produced</i>";
	echo "<br />";
	}
else if($show_production == 1) echo "• <span class=\"red-text\">Show production</span> is set ON by <span class=\"green-text\">‘".$settings_file."’</span><br />";
if($trace_production == 1) echo "• <span class=\"red-text\">Trace production</span> is set ON by <span class=\"green-text\">‘".$settings_file."’</span><br />";
/* if($max_time_computing > 0) {
	echo "• Max console computation time is set to <span class=\"red-text\">".$max_time_computing."</span> seconds by <span class=\"green-text\">‘".$settings_file."’</span>";
	if($max_time_computing < 10) echo "&nbsp;<span class=\"red-text\">➡</span>&nbsp;probably too small!";
	if($max_time_computing > 3600) {
		echo "<br /><span class=\"red-text\">➡</span>&nbsp;reduced to <span class=\"red-text\">3600</span> seconds";
		$max_time_computing = 3600;
		}
	echo "<br />";
	} */
if($settings_file <> '' AND file_exists($dir.$settings_file) AND $note_convention <> '') echo "• Note convention is <span class=\"red-text\">".strtoupper(note_convention(intval($note_convention)))."</span> as per <span class=\"green-text\">‘".$settings_file."’</span><br />";
else echo "• Note convention is <span class=\"red-text\">ENGLISH</span> by default<br />";
if($timebase_file <> '' AND $nature_of_time <> SMOOTH) echo play_ticks_checkbox("grammar",$filename,$url_this_page)."<br />"; // 2026-11-25 No ticks in smooth time
if($timebase_file <> '' AND $nature_of_time == SMOOTH) $link_produce .= "&smooth_time=1"; // 2026-12-15 produce.php doesn't announce ticks
if($live_grammar) echo "• <span class=\"red-text\">Live grammar</span> is set by <span class=\"green-text\">‘".$settings_file."’</span><br />";
if($live_settings) echo "• <span class=\"red-text\">Live settings</span> is set by <span class=\"green-text\">‘".$settings_file."’</span><br />";
if($sync_change) echo "• <span class=\"red-text\">Synchronised change</span> is set by <span class=\"green-text\">‘".$settings_file."’</span><br />";
if($file_format == "csound") {
	if($csound_orchestra <> '' AND file_exists($dir.$csound_orchestra)) {
		move_to_csound_resources($dir,$csound_orchestra);
		sleep(1);
		}
	if($csound_default_orchestra <> '' AND file_exists($dir.$csound_default_orchestra)) {
		move_to_csound_resources($dir,$csound_default_orchestra);
		sleep(1);
		}
	check_function_tables($dir,$csound_file);
	if($csound_is_responsive) {
		if($found_orchestra_in_instruments AND file_exists(csound_resource_path($csound_orchestra))) {
			echo "• <span class=\"red-text\">Csound scores</span> will be produced and converted to sound files (including scales) using orchestra ‘<span class=\"green-text\">".$csound_orchestra."</span>’ as specified in <span class=\"green-text\">‘".$csound_file."’</span>";
			if($found_orchestra_in_settings AND file_exists(csound_resource_path($csound_default_orchestra)) AND $csound_orchestra <> $csound_default_orchestra) echo "<br />&nbsp;&nbsp;<span class=\"red-text\">➡</span> Orchestra ‘<span class=\"green-text\">".$csound_default_orchestra."</span>’ specified in <span class=\"green-text\">‘".$settings_file."’</span> will be ignored</font>";
			}
		else if($found_orchestra_in_instruments AND !$found_orchestra_in_settings AND $csound_orchestra <> '') {
			echo "<span class=\"red-text\">➡</span> Csound scores will be produced, yet conversion to sound files will not be possible because orchestra ‘<span class=\"green-text\">".$csound_orchestra."</span>’ specified in ‘<span class=\"green-text\">".$csound_file."</span>’ was not found in the Csound resources folder";
			$csound_orchestra = '';
			}
		else if($csound_default_orchestra <> '' AND file_exists(csound_resource_path($csound_default_orchestra))) {
			$csound_orchestra = $csound_default_orchestra;
			echo "• <span class=\"red-text\">Csound scores</span> will be produced and converted to sound files (including scales) using orchestra ‘<span class=\"green-text\">".$csound_default_orchestra."</span>’</font>";
			}
		else if($csound_default_orchestra <> '') {
			echo "<span class=\"red-text\">➡</span> Csound scores will be produced yet not converted to sound files by orchestra ‘<span class=\"green-text\">".$csound_default_orchestra."</span>’ as specified in ‘<span class=\"green-text\">".$settings_file."</span>’ because this file was not found in the Csound resources folder";
			$csound_orchestra = '';
			}
		else if(file_exists(csound_resource_path("0-default.orc"))) {
			$csound_orchestra = "0-default.orc";
			echo "• <span class=\"red-text\">Csound scores</span> will be produced and converted to sound files using default orchestra file ‘<span class=\"green-text\">".$csound_orchestra."</span>’";
			}
		else {
			echo "<span class=\"red-text\">➡</span> Csound scores will be produced yet not converted to sound files</font> because default orchestra file ‘<span class=\"green-text\">0-default.orc</span>’ was not found in the Csound resources folder";
			$csound_orchestra = '';
			}
		if(file_exists(csound_resource_path($csound_orchestra))) $link_produce .= "&csound_orchestra=".urlencode($csound_orchestra);
		}
	else echo "<span class=\"red-text\">➡</span> Csound scores will be produced yet not converted to sound files because Csound is not installed or not responding";
	echo "<br />";
	}
echo "</div>";

$content = show_instruments_and_scales($dir,$objects_file,$content,$url_this_page,$filename,$file_format,($csound_orchestra <> '') ? $csound_orchestra : $csound_default_orchestra);
	
echo "<input type=\"hidden\" name=\"produce_all_items\" value=\"".$produce_all_items."\">";
echo "<input type=\"hidden\" name=\"show_production\" value=\"".$show_production."\">";
echo "<input type=\"hidden\" name=\"trace_production\" value=\"".$trace_production."\">";
echo "<input type=\"hidden\" name=\"metronome\" value=\"".$metronome."\">";
echo "<input type=\"hidden\" name=\"time_structure\" value=\"".$time_structure."\">";
echo "<input type=\"hidden\" name=\"alphabet_file\" value=\"".$alphabet_file."\">";
echo "<input type=\"hidden\" name=\"weights_file\" value=\"".$weights_file."\">";

echo "<span  id=\"topedit\">&nbsp;</span>";
echo $save_warning;

echo "<br /><button class=\"edit\" onclick=\"togglesearch(); return false;\">SEARCH & REPLACE</button>&nbsp;&nbsp;<button id=\"downloadupload\" class=\"save\" onclick=\"toggledownload(); return false;\">DOWNLOAD / UPLOAD</button>";
enter_notes_button($filename,$NumberMIDIinputs,$dir,$settings_file);
echo "</p>";

download_upload_project_form($dir,$filename,"grammar",$settings_file); find_replace_form();
	echo $upload_message; echo $undo_upload_project_message;

if($upload_mssg <> '') echo "<blockquote class=\"attention\" style=\"width:50%;\">".$upload_mssg."</blockquote>";
echo $result_upload;

// $error = FALSE;

$attention = '';
if($need_to_save) $attention = "attention";

// echo "URL of this page = ".$url_this_page."<br />";

echo "<p><input class=\"save big ".$attention."\" type=\"submit\" id=\"saveButton\" name=\"savethisfile\" formaction=\"".$url_this_page."\" value=\"SAVE ‘".begin_with(20,$filename)."’\">";
if((file_exists($output.SLASH.$default_output_name.".wav") OR file_exists($output.SLASH.$default_output_name.".mid") OR file_exists($output.SLASH.$default_output_name.".html") OR file_exists($output.SLASH.$default_output_name.".sco")) AND file_exists($result_file)) {
	echo "&nbsp;&nbsp;&nbsp;<input class=\"edit\" style=\"font-size:large;\" onclick=\"window.open('".nice_url($result_file)."','result','width=800,height=600,left=100'); return false;\" type=\"submit\" name=\"produce\" value=\"Show latests results\">";
	}
echo "&nbsp;<input class=\"edit big\" type=\"submit\" onclick=\"clearsave();\" name=\"compilegrammar\" value=\"COMPILE GRAMMAR\">";
// $grammar_has_structures = TRUE;
if($true_bp_grammar AND $grammar_has_structures) {
	if($grammar_has_templates) {
		$this_value = "Update templates";
		$extra_class = "";
		}
	else {
		$this_value = "Create templates";
        $extra_class = "attention";
		}
	echo "&nbsp;<input class=\"edit big $extra_class\" onclick=\"if(checksaved()) {window.open('".$link_produce_templates."','".$window_name."','width=800,height=800,left=200'); return false;}\" type=\"submit\" name=\"create_templates\" value=\"".$this_value."\">";
	}
echo "&nbsp;<input onclick=\"if(checksaved()) {window.open('".$link_produce."','".$window_name."','width=800,height=800,left=200'); return false;}\" type=\"button\" name=\"produce\" value=\"PRODUCE ITEM(s)";
if($error) {
	echo " - disabled because of missing files\"";
	echo " class=\"edit big disabled\" style=\"box-shadow: none;\" disabled ";
	}
else echo "\" class=\"produce big\"";
echo ">";
echo "</p>";
if($true_bp_grammar) {
// if($true_bp_grammar AND !$error) {
	if($weights_file == '') {
		if(str_starts_with($filename,"-gr.")) $weights_file = str_replace("-gr.","-wg.",$filename);
		else if(str_ends_with($filename,".bpgr")) $weights_file = "-wg.".str_replace(".bpgr",'',$filename);
		$mssg_weights = "</p><p>👉 You should declare a weights file (e.g. \"<span class=\"red-text\">".$weights_file."</span>\") on top of the grammar, and save it.";
		}
	else $mssg_weights = '';
	$link_learn = $link_anal = "produce.php?data=".urlencode($dir.$data_file)."&instruction=analyze&grammar=".urlencode($this_file)."&settings=".urlencode($dir.$settings_file)."&output=".urlencode($output.SLASH.$output_file);
	$link_learn .= "&weights=".urlencode($dir.$weights_file)."&mode=LEARN";
	$link_anal .= "&mode=ANAL";
	if($alphabet_file <> '') {
		$link_learn .= "&alphabet=".urlencode($dir.$alphabet_file);
		$link_anal .= "&alphabet=".urlencode($dir.$alphabet_file);
		}
	if($trace_production) {
		$link_learn .= "&trace_production=1";
		$link_anal .= "&trace_production=1";
		}
	// echo $link_learn."<br />";
	echo "<p>👉 This is a <span class=\"red-text\">TRUE</span> BP grammar&nbsp;";
	if($data_file <> '' AND file_exists($dir.$data_file)) {
		if(!$grammar_has_structures OR $grammar_has_templates) {
			if($weights_file == '') {
				echo "➡&nbsp;You can learn weights from <span class=\"green-text\">‘".$data_file."’</span>, but first you need to create a ‘-wg’ weights file";
				}
			else {
				if($parse_mode == "ANAL") {
					echo "➡&nbsp;<input class=\"produce big\" onclick=\"if(checksaved()) {window.open('".$link_anal."','Learning','width=800,height=800,left=200'); return false;}\" type=\"submit\" name=\"learn\" value=\"ANALYSE\">";
					}
				else {
					echo "➡&nbsp;<input class=\"produce big\" onclick=\"if(checksaved()) {window.open('".$link_learn."','Learning','width=800,height=800,left=200'); return false;}\" type=\"submit\" name=\"learn\" value=\"LEARN weights\">&nbsp;from";
					}
				echo "&nbsp;all items in <span class=\"green-text\">‘".$data_file."’</span> ".format_doc_link('parsing-items');
				if($parse_mode == "LEARN") echo " ".$mssg_weights;
				}
			}
		else {
			echo "➡&nbsp;create templates if it is used for parsing!";
			}
		}
	echo "</p>";
	}
else {
	echo '<p>👉 This is <span class="red-text">NOT a TRUE</span> BP grammar&nbsp;[<a href="#" onclick="toggleReason(); return false;">why?</a>] ➡&nbsp;<a target="_true" href="https://bolprocessor.org/parsing-items/#a-simple-true-bol-processor-grammar">more info</a>';
	echo '<span id="reason" style="display:none;">'.$reason_not_true.'</span>';
	echo "</p>";
	}

$table = explode(chr(10),$content);
$imax = count($table);
if(isset($_POST['apply_these_weights'])) {
	echo "<p>👉 Applying new weights&nbsp;";
	echo "➡&nbsp;If these are  correct &nbsp;<input class=\"save  attention\" type=\"submit\" id=\"saveButton\" onclick=\"clearsave();\" name=\"savethisfile\" formaction=\"".$url_this_page."\" value=\"SAVE ‘".begin_with(20,$filename)."’\">&nbsp;&nbsp;otherwise &nbsp;<input class=\"edit attention\" type=\"submit\" name=\"\" value=\"REFRESH THIS PAGE\">";
	echo "</p>";
	$json = $_POST['apply_these_weights'];
	$weight_table = json_decode($json,true);
	$content = apply_new_weights($table,$imax,$weight_table,FALSE);
	}
if($imax > $textarea_rows) $textarea_rows = $imax + 5;
echo $the_warning; // If saving was impossible due to write permissions
echo "<textarea id=\"textArea\" name=\"thistext\" onchange=\"tellsave()\" rows=\"".$textarea_rows."\" style=\"width:90%;\">".$content."</textarea>";

echo "<p style=\"float:right; margin-right:100px;\"><input class=\"save big\" type=\"submit\" formaction=\"".$url_this_page."#topedit\" name=\"savethisfile\" value=\"SAVE ‘".begin_with(20,$filename)."’\"></p>";
echo "<div style=\"background-color:transparent;\">";
echo "<input onclick=\"event.preventDefault(); if(checksaved()) {window.open('".$link_produce."','".$window_name."','width=800,height=800,left=200'); return false;}\" type=\"button\" name=\"produce\" value=\"PRODUCE ITEM(s)";
if($error) {
	echo " - disabled because of missing files\"";
	echo " class=\"edit big disabled\" style=\"box-shadow: none;\" disabled ";
	}
else echo "\" class=\"produce big\"";
echo ">";
$link_test = $link_produce."&test";
$display_command_title = "DisplayCommand".$filename;
echo "&nbsp;<input class=\"edit\" onclick=\"window.open('".nice_url($link_test)."','".$display_command_title."','width=1000,height=200,left=100'); return false;\" type=\"submit\" name=\"produce\" value=\"Display latest command line\">";
echo "</div>";
display_more_buttons($error OR $error2,$content,$url_this_page,$dir,'',$objects_file,$csound_file,$tonality_file,$alphabet_file,$data_file,$weights_file,$settings_file,$orchestra_file,$interaction_file,$midisetup_file,$timebase_file,$keyboard_file,$glossary_file);

$variable = array();
for($i = 0; $i < $imax; $i++) {
	$line = trim($table[$i]);
	$line = preg_replace("/\[.*\]/u",'',$line);
	$line = preg_replace("/,/u",' ',$line);
	$line = preg_replace("/{/u",' ',$line);
	$line = preg_replace("/}/u",' ',$line);
	$line = preg_replace("/:/u",' ',$line);
	if(trim($line) == '') continue;
	if($line == "COMMENT:") break;
	if(is_integer($pos=strpos($line,"//")) AND $pos == 0) continue;
	if(is_integer($pos=strpos($line,"-")) AND $pos == 0) continue;
//	echo $line."<br />";
	$table2 = explode(' ',$line);
	for($j = 0; $j < count($table2); $j++) {
		$word = trim($table2[$j]);
		if($word == '') continue;
		$word = str_replace('"',"§",$word);
		$word = is_variable($note_convention,$word);
		if($word == '') continue;
		if(isset($variable[$word])) continue;
		$variable[$word] = TRUE;
		}
	}
$action = "play";
$link_produce = "produce.php?instruction=".$action."&grammar=".urlencode($this_file)."&keepalive=1";
if($file_format == "csound") {
	$cs = $output_file;
	$output_file = str_replace(".sco",'',$output_file);
	$link_produce .= "&score=".urlencode($output.SLASH.$cs);
	}
if($file_format == "midi") {
	$midi_file = $output_file;
	$output_file = str_replace(".mid",'',$output_file);
	$link_produce .= "&midifile=".urlencode($output.SLASH.$midi_file);
	}
if($file_format == "eventlist") {
	$eventlist_file = $output_file;
	$link_produce .= "&eventlistfile=".urlencode($output.SLASH.$eventlist_file);
	}
if($alphabet_file <> '') $link_produce .= "&alphabet=".urlencode($dir.$alphabet_file);
if($settings_file <> '' AND file_exists($dir.$settings_file)) $link_produce .= "&settings=".urlencode($dir.$settings_file);
if($objects_file <> '') $link_produce .= "&objects=".urlencode($dir.$objects_file);
if($timebase_file <> '' AND file_exists(timebase_dir($dir).$timebase_file)) {
	$link_produce .= "&timebase=".urlencode(timebase_dir($dir).$timebase_file); // 2026-11-25 Ticks superposed to the performance
	if(!play_ticks("grammar",$filename)) $link_produce .= "&mute_ticks=1"; // "Play ticks" unchecked
	if($nature_of_time == SMOOTH) $link_produce .= "&smooth_time=1";
	}
if($interaction_file <> '' AND file_exists($dir.$interaction_file)) $link_produce .= "&interaction=".urlencode($dir.$interaction_file); // 2026-12-04 Interaction file
if($synth_file <> '' AND ($synth_path = synthub_path($synth_file,$dir)) <> '') $link_produce .= "&synth=".urlencode($synth_path); // 2026-12-31 Sound loaded in the synthesizer, in real-time MIDI
if($lights_file <> '' AND file_exists($dir.$lights_file)) $link_produce .= "&lights=".urlencode($dir.$lights_file); // 2026-12-29 Lights (DMX512), in real time; a missing file is reported by dmx_line()
if($glossary_file <> '' AND file_exists($dir.$glossary_file)) $link_produce .= "&glossary=".urlencode($dir.$glossary_file); // 2026-12-06 Glossary
if($csound_file <> '') $link_produce .= "&csound_file=".urlencode($csound_file);
if($csound_file <> '' AND $file_format == "osc" AND !oscrt_csound_wanted("grammar",$filename)) $link_produce .= "&osc_csound=0"; // 2026-11-29 "Sounds with real-time Csound" unchecked
if($sc_file <> '' AND file_exists(resource_path("supercollider",$sc_file))) $link_produce .= "&sc_file=".urlencode($sc_file);
if($tonality_file <> '') $link_produce .= "&tonality_file=".urlencode($tonality_file);
if(file_exists(csound_resource_path($csound_orchestra))) $link_produce .= "&csound_orchestra=".urlencode($csound_orchestra);
$link_produce .= "&output=".urlencode($output.SLASH.$output_file)."&format=".$file_format;
if($show_production > 0)
	$link_produce .= "&show_production=1";
if($trace_production > 0)
	$link_produce .= "&trace_production=1";
$link_produce .= "&here=".urlencode($here);
$window_name = window_name($filename);
if(count($variable) > 0) {
	echo "<p>Variables (click to use as startup string):</p>";
	ksort($variable);
	$j = 0;
	foreach($variable as $var => $val) {
		$data = $temp_dir.$temp_folder.SLASH.$j.".bpda";
		$j++;
		$handle = fopen($data,"w");
		fwrite($handle,$var."\n");
		fclose($handle);
		chmod($data,$permissions);
		$link_play_variable = $link_produce;
		$link_play_variable .= "&startstring=".urlencode($data);
		echo "<input class=\"produce\"  onclick=\"if(checksaved()) window.open('".$link_play_variable."','".$window_name."','width=800,height=800,left=200'); return false;\" type=\"submit\" value=\"".$var."\"> ";
		}
	}

$data_expression = $temp_dir.$temp_folder.SLASH."startup.bpda";
$recoded_expression = '';
if(isset($_POST['saveexpression'])) {
	$expression = recode_entities($expression);
	$recoded_expression = recode_tags($expression);
	if($expression <> '') echo saved_alert("Saving: <span class=\"green-text\"><big>".$recoded_expression."</big></span>");
	$handle = fopen($data_expression,"w");
	fwrite($handle,$recoded_expression."\n");
	fclose($handle);
	chmod($data_expression,$permissions);
	}
if($expression == '') {
	$expression = @file_get_contents($data_expression,TRUE);
	}
$recoded_expression = recode_tags($expression);
$link_play_expression = $link_produce;
$link_play_expression .= "&startstring=".urlencode($data_expression);
$window_name .= "_startup";
echo "<p id=\"expression\">Use the following (polymetric) expression as startup:</p>";
echo "<textarea name=\"expression\" rows=\"5\" style=\"width:700px;\">".$recoded_expression."</textarea>";
echo "<br />";
$error_mssg = '';
$n1 = substr_count($expression,'{');
$n2 = substr_count($expression,'}');
if($n1 > $n2) $error_mssg .= "<span class=\"red-text\">This expression contains ".($n1-$n2)." extra ‘{'</span>";
if($n2 > $n1) $error_mssg .= "<span class=\"red-text\">This expression contains ".($n2-$n1)." extra ‘}'</span>";
if($error_mssg <> '') echo "<p>".$error_mssg."</p>";
echo "<input type=\"submit\" onclick=\"clearsave();\" name=\"saveexpression\" formaction=\"".$url_this_page."#expression\" class=\"save\" value=\"SAVE EXPRESSION\">&nbsp;then&nbsp;<input onclick=\"window.open('".nice_url($link_play_expression)."','".$window_name."','width=800,height=800,left=200'); return false;\" type=\"submit\" value=\"PRODUCE ITEM\"";
if(!file_exists($data_expression) OR trim($recoded_expression) == '') echo " disabled class=\"edit disabled\" style=\"box-shadow: none;\"";
else echo " class=\"produce\"";
echo "><br /><br />";
echo "<span id=\"topchanges\"></span>";

$hide = display_note_conventions($note_convention);
	
if(isset($_POST['manage_instructions'])) {
	show_changes_instructions($content);
	$hide = TRUE;
	}
if(!$hide) {
	echo "<table class=\"thinborder\">";
	echo "<tr>";
	echo "<td style=\"vertical-align:middle; white-space:nowrap;\">";
	echo "<input class=\"edit\" type=\"submit\" onclick=\"if(checksaved()) {this.form.target='_self';return true;} else return false;\" name=\"change_convention\" formaction=\"".$url_this_page."#topchanges\" value=\"APPLY NOTE CONVENTION to this data\"> ➡</td>";
	echo "<td style=\"vertical-align:middle; white-space:nowrap;\">";
	echo "<input type=\"radio\" name=\"new_convention\" value=\"0\">English<br />";
	echo "<input type=\"radio\" name=\"new_convention\" value=\"1\">Italian/Spanish/French<br />";
	echo "<input type=\"radio\" name=\"new_convention\" value=\"2\">Indian<br />";
	echo "</td>";
	echo "</tr><tr><td colspan=2>";
	show_note_convention_form("grammar",$note_convention,$settings_file);
	echo "</td></tr></table>";
	$found_chan = substr_count($content,"_chan(");
	$found_ins = substr_count($content,"_ins(");
	$found_part = substr_count($content,"_part(");
	$found_tempo = substr_count($content,"_tempo(");
	$found_volume = substr_count($content,"_volume(");
	echo "<br />";
	if($found_chan > 0 OR $found_ins > 0 OR $found_part > 0) echo "<input class=\"edit\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"manage_instructions\" formaction=\"".$url_this_page."#topchanges\" value=\"MANAGE _chan(), _ins(), _part()\">&nbsp;";
	if($found_chan > 0) echo "<input class=\"edit\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"delete_chan\" formaction=\"".$url_this_page."#topedit\" value=\"DELETE _chan()\">&nbsp;";
	if($found_ins > 0) echo "<input class=\"edit\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"delete_ins\" formaction=\"".$url_this_page."#topedit\" value=\"DELETE _ins()\">&nbsp;";
	if($found_part > 0) echo "<input class=\"edit\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"delete_part\" formaction=\"".$url_this_page."#topedit\" value=\"DELETE _part()\">&nbsp;";
	if($found_tempo > 0) echo "<input class=\"edit\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"delete_tempo\" formaction=\"".$url_this_page."#topedit\" value=\"DELETE _tempo()\">&nbsp;";
	if($found_volume > 0) echo "<input class=\"edit\" type=\"submit\" onclick=\"this.form.target='_self';return true;\" name=\"delete_volume\" formaction=\"".$url_this_page."#topedit\" value=\"DELETE _volume()\">&nbsp;";
	}
echo "</form>";
echo "<script>\n";
echo "window.onload = function() {
    toggleAllDisplays($NumberMIDIinputs); toggleAllDisplays($NumberMIDIoutputs); settogglesearch(); settoggledownload(); settogglescales();
	};\n";
echo "</script>\n";

footer();
footer_keyboard_mapping($dir,$keyboard_file);
if($NumberMIDIinputs > 0) footer_enter_notes();
echo "</body>";
echo "</html>";

/*
function save($this_file,$filename,$top_header,$save_content) {
	global $permissions;
	if(trim($save_content) == '') return;
    if(file_exists($this_file)) {
        $backup_file = $this_file."_bak";
        if(!copy($this_file, $backup_file))
            echo "<p>👉 <span class=\"red-text\">Failed to create backup of the file.</span></p>";
		else @chmod($backup_file,$permissions);
		$handle = @fopen($this_file, "w");
		if($handle) {
			$file_header = $top_header."\n// Grammar saved as \"" .$filename."\". Date: ".gmdate('Y-m-d H:i:s');
			fwrite($handle, $file_header."\n");
			fwrite($handle, $save_content);
			fclose($handle);
			@chmod($this_file,$permissions);
			}
		else {
			echo "<div style=\"background-color:white; color:black; padding: 6px; border-radius: 6px;\"><p>👉 <span class=\"red-text\"><b>WARNING</b>: This file has been imported and cannot be modified.</span></p>";
			if(linux_system()) echo "<p><b>Linux user:</b> Open your terminal and type: <span class=\"green-text\">".linux_permissions_command()."</span><br />(Your password will be required...)</p>";
			if(mac_system()) echo "<p><b>Mac user:</b> In the finder, set to read-write the whole content of the current data folder</p>";
			echo "</div>";
			if(file_exists($backup_file)) copy($backup_file,$this_file);
			}
		}
	return $the_warning;
	} */

function apply_new_weights($table,$imax,$weight_table,$verbose) {
	global $section_headers;
	$verbose = FALSE;
	$index = [];
	foreach($weight_table as $row)
		$index[$row['igram']][$row['irul']] = $row['weight'];
	$table2 = array();
	$igram = $irul = 1;
	$ignore_all =  FALSE;
	for($i = 0; $i < $imax; $i++) {
		$line = trim($table[$i]);
		$line_no_brackets = preg_replace("/\s*?\[.*\]/u",'',$line);
		$ignore = $found_rule = FALSE;
		if($line_no_brackets == '') $ignore = TRUE;
		if(!is_integer(strpos($line,"-->")) AND !is_integer(strpos($line,"<->")) AND !is_integer(strpos($line,"<--"))) $ignore = TRUE;
		if(is_integer($pos=strpos($line,"//")) AND $pos == 0) $ignore = TRUE;
		if(is_integer($pos=strpos($line,"--")) AND $pos == 0) {
			$igram++; $irul = 1;
			$ignore = TRUE;
			}
		if(is_integer($pos=strpos($line,"-")) AND $pos == 0) $ignore = TRUE;
		if(is_integer($pos=strpos($line,"_")) AND $pos == 0) $ignore = TRUE;
		if(is_integer($pos=strpos($line,"[")) AND $pos == 0) $ignore = TRUE;
		if(!$ignore AND is_integer($pos=stripos($line,"gram#")) AND $pos == 0) {	
			$line = preg_replace("/^GRAM#/u","gram#",$line);
			if($verbose) echo "line = ".$line."<br />";
			if (preg_match('/^gram#\s*(\d+)\s*\[\s*(\d+)\s*\]\s*(?:<([^>]*)>\s*)?(.*)$/', trim($line), $matches)) {
				$igram    = $matches[1];
				$irul     = $matches[2];
				$the_rule = $matches[4];
				if ($verbose) echo "FOUND: igram = ‘".$igram."’, irul = ‘".$irul."’, rule = ‘".$the_rule."’<br />";
				$found_rule = TRUE;
				}
			else $irul++;
			}
		if(in_array($line_no_brackets,$section_headers)) $ignore = TRUE;
		if($line_no_brackets == "TIMEPATTERNS:") {
			$i_line++;
			do {
				$line = trim($table[$i_line]);
				$table2[$i_line] = $line;
				if($verbose) echo $line."<br  />";
				$i_line++;
				}
			while(!is_integer($pos=strpos($line,"--")) AND $i_line < $i_line_max);
			continue;
			}
		if($line_no_brackets == "DATA:" OR $line_no_brackets == "COMMENTS:") $ignore_all = TRUE;
		if(!$ignore AND !$ignore_all AND !$found_rule) {
			$the_rule = $line;
			$found_rule = TRUE;
			$irul++;
			}
		if($found_rule) {
			$weight = $index[$igram][$irul] ?? null;
			if($verbose) echo "weight = ".$weight."<br /><br />";
			if($weight == 127) $line = "gram#".$igram."[".$irul."] ".$the_rule;
			else $line = "gram#".$igram."[".$irul."] <".$weight."> ".$the_rule;
			}
		$table2[] = $line;
		if($verbose) echo $line."<br  />";
		}
	$content = implode(chr(10),$table2);
	return $content;
	}
?>
