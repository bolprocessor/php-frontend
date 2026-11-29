<?php
require_once("_basic_tasks.php");

$url_this_page = "csinstrument.php";
$test = FALSE;
$error_post = '';
if(isset($_POST['instrument_name'])) {
	$instrument_name = $_POST['instrument_name'];
	$temp_folder = $_POST['temp_folder'];
	$instrument_file = $_POST['instrument_file'];
	$instrument_index = $_POST['instrument_index'];
	}
else { // May happen with Chromium
	// 2026-11-29 Opened by its address (e.g. REFRESH THIS PAGE): parameters in the URL, which is normal, so no warning
	if(isset($_GET['instrument_name'])) {  // 2025-02-07
		$instrument_name = urldecode($_GET['instrument_name']);
		$temp_folder = urldecode($_GET['temp_folder']);
		$instrument_file = urldecode($_GET['instrument_file']);
		$instrument_index = urldecode($_GET['instrument_index']);
		}
	else {
		echo "<p>POST not received!</p>Csound instrument's name is not known. First open the ‘-cs’ file!"; die();
		}
	}

$this_title = $instrument_name;
$instrument_name = str_replace(' ','_',$instrument_name);
require_once("_header.php");
display_darklight();
echo $error_post;
stale_subpage($temp_folder); // 2026-11-10
// 2026-11-19 The instruments of a fixed '-cs' file of "csound_resources" can only be viewed - by Claude
$read_only = csound_temp_read_only($temp_folder);
// 2026-11-20 Instrument of a SuperCollider resource ('-sc' file, whose temporary folder starts with its name)
$sc_page = str_starts_with($temp_folder,"-sc.");
$what = $sc_page ? "SuperCollider" : "Csound";
if($read_only) {
	foreach(array('create_parameter','delete_parameter','rename_parameter','restore','saveinstrument') as $action) unset($_POST[$action]);
	echo "<p><span class=\"red-text\">➡ This instrument belongs to a fixed ".$what." resource of the distribution: it can be viewed but not changed.</span></p>";
	read_only_page_script();
	}

$instrument_folder_name = str_replace('-','_',$instrument_name);
$folder_this_instrument = $temp_dir.$temp_folder.SLASH.$instrument_folder_name;

if($test) echo "instrument_folder_name = ".$instrument_folder_name."<br />";
if($test) echo "temp_dir = ".$temp_dir."<br />";
if($test) echo "temp_folder = ".$temp_folder."<br />";

if($test) echo "folder_this_instrument = ".$folder_this_instrument."<br />";

// echo "&nbsp;Instrument file: <span class=\"green-text\">".$instrument_file."</span>";
echo link_to_help();
// 2026-11-29 Ask my AI agent about this instrument of its '-cs' or '-sc' file (named in "_source" by csound.php), and REFRESH, which reloads
// the page of that file first (it writes again the temporary copy of this instrument from the file), then this page with its parameters
$cs_source = @file($temp_dir.$temp_folder.SLASH."_source",FILE_IGNORE_NEW_LINES);
if($cs_source !== FALSE AND count($cs_source) >= 2) {
	$cs_relative = str_replace($bp_application_path,'',$cs_source[0]).$cs_source[1];
	ai_ask_button($cs_relative,FALSE,$this_title,"instrument");
	echo "<p>".refresh_button("csinstrument.php?instrument_name=".urlencode($this_title)."&instrument_index=".urlencode($instrument_index)."&instrument_file=".urlencode($instrument_file)."&temp_folder=".urlencode($temp_folder),($sc_page ? "supercollider.php" : "csound.php")."?file=".urlencode($cs_relative))."</p>";
	}
echo "<h2>".$what." instrument <big><span class=\"green-text\">_ins(".$instrument_index.")</span> <span class=\"red-text\">".$instrument_name."</span></big></h2>";
if($sc_page) {
	echo "<p>This instrument is played by SynthDef <b>".$instrument_name."</b>. Its fields are sent by name: ‘freq’ (pitch field, always in Hz), ‘vol’/‘vol2’ (volume start/end), ‘vel’ (attack velocity), ‘relvel’ (release velocity),<br />‘pan’/‘pan2’, ‘mod’/‘mod2’, ‘press’/‘press2’, ‘bend’/‘bend2’ (pitchbend in cents), and each additional parameter under its name (start) and its name followed by 2 (end).<br />";
	echo "Field numbers only need to be different from each other: a field left empty is not sent. ‘table’ and ‘GEN’ are not used. All fields are also sent as ‘p4’, ‘p5’…</p>";
	}

$argmax_file = $folder_this_instrument.SLASH."argmax.php";
$exists_name = list_of_parameter_names($temp_dir,$temp_folder);
$file_changed = $temp_dir.$temp_folder.SLASH."_changed";

if(isset($_POST['create_parameter'])) {
	$new_parameter = trim($_POST['new_parameter']);
	$new_parameter = str_replace(' ','_',$new_parameter);
	$new_parameter = str_replace('-','_',$new_parameter);
	$new_parameter = str_replace('"','',$new_parameter);
	if(isset($exists_name[$new_parameter])) {
		echo "<p><span class=\"red-text\">A parameter with the same name “<span class=\"green-text\">".$new_parameter."</span>” already exists (perhaps in another instrument)</span></p>";
		}
	else {
		if($new_parameter <> '') {
			$new_parameter_file = $folder_this_instrument.SLASH.$new_parameter.".txt";
			// 2026-11-12 A new parameter gets the values of cs_new_parameter()
			$handle = fopen($new_parameter_file,"w");
			foreach(cs_values_to_lines(cs_parameter_fields(0),cs_new_parameter(0,$new_parameter)) as $line) fwrite($handle,$line."\n");
			fclose($handle);
			chmod($new_parameter_file,$permissions);
			csound_temp_changed($temp_folder); // 2026-11-18 Saves the '-cs' file at once - by Claude
			}
		}
	}

if(isset($_POST['delete_parameter'])) {
	$parameter_name = $_POST['parameter_name'];
	echo "<p><span class=\"red-text\">Deleted </span><span class=\"green-text\"><big>“".$parameter_name."”</big></span>…</p>";
	$this_parameter_file = $folder_this_instrument.SLASH.$parameter_name.".txt";
	rename($this_parameter_file,$this_parameter_file.".old");
	$lines = file($argmax_file);
	if($lines !== false) {
		$key = '$last_argument["'. $parameter_name.'"]';
		$lines = array_filter($lines, function ($line) use ($key) {
			return strpos($line, $key) === false;
		});
		file_put_contents($argmax_file,implode('',$lines),LOCK_EX);
		}
	$exists_name = list_of_parameter_names($temp_dir,$temp_folder);
	csound_temp_changed($temp_folder); // 2026-11-18 Saves the '-cs' file at once - by Claude
	}

if(isset($_POST['rename_parameter'])) {
	// 2026-11-18 The name is also changed in the first line of the parameter file, which is the one saved in the '-cs' file. It was left unchanged, so that saving the '-cs' file kept the old name, and the page then recreated the old parameter next to the renamed one, giving two parameters with the same name. The new name is cleaned like that of a new parameter, and may not be that of an existing parameter - fixed by Claude
	$parameter_name = trim($_POST['parameter_name']);
	$new_parameter_name = trim(basename($_POST['new_parameter_name']));
	$new_parameter_name = str_replace(' ','_',$new_parameter_name);
	$new_parameter_name = str_replace('-','_',$new_parameter_name);
	$new_parameter_name = str_replace('"','',$new_parameter_name);
	$this_parameter_file = $folder_this_instrument.SLASH.$parameter_name.".txt";
	$new_parameter_file = $folder_this_instrument.SLASH.$new_parameter_name.".txt";
	if($parameter_name == '' OR $new_parameter_name == '' OR $parameter_name == $new_parameter_name) {
		// Nothing to do
		}
	else if(strcasecmp($parameter_name,$new_parameter_name) <> 0 AND (isset($exists_name[$new_parameter_name]) OR file_exists($new_parameter_file))) { // A change of case only is accepted, although macOS file names ignore case
		echo "<p><span class=\"red-text\">A parameter with the same name “<span class=\"green-text\">".$new_parameter_name."</span>” already exists (perhaps in another instrument, or deleted)</span></p>";
		}
	else if(!file_exists($this_parameter_file)) {
		echo "<p><span class=\"red-text\">Parameter “<span class=\"green-text\">".$parameter_name."</span>” was not found</span></p>";
		}
	else if(rename($this_parameter_file,$new_parameter_file)) {
		$lines = file($new_parameter_file);
		if($lines !== false AND count($lines) > 0) {
			$lines[0] = $new_parameter_name."\n";
			file_put_contents($new_parameter_file,implode('',$lines),LOCK_EX);
			}
		$contents = @file_get_contents($argmax_file);
		if($contents !== false) {
			$contents = str_replace('$last_argument["'.$parameter_name.'"]','$last_argument["'.$new_parameter_name.'"]',$contents);
			file_put_contents($argmax_file,$contents,LOCK_EX);
			}
		echo "<p><span class=\"red-text\">Renamed </span><span class=\"green-text\"><big>“".$parameter_name."”</big></span> <span class=\"red-text\">as</span> <span class=\"green-text\"><big>“".$new_parameter_name."”</big></span></p>";
		$exists_name = list_of_parameter_names($temp_dir,$temp_folder);
		csound_temp_changed($temp_folder); // 2026-11-18 Saves the '-cs' file at once - by Claude
		}
	}

if(isset($_POST['restore'])) {
	echo "<p><span class=\"red-text\">Restoring: </span>";
	$dircontent = scandir($folder_this_instrument);
	foreach($dircontent as $oldfile) {
		if($oldfile == '.' OR $oldfile == ".." OR $oldfile == ".DS_Store") continue;
		$table = explode(".",$oldfile);
		$extension = end($table);
		if($extension <> "old") continue;
		$thisfile = str_replace(".old",'',$oldfile);
		echo "“<span class=\"green-text\">".str_replace(".txt",'',$thisfile)."</span>” ";
		$this_parameter_file = $folder_this_instrument.SLASH.$oldfile;
		rename($this_parameter_file,str_replace(".old",'',$this_parameter_file));
		}
	echo "</p>";
	$exists_name = list_of_parameter_names($temp_dir,$temp_folder);
	csound_temp_changed($temp_folder); // 2026-11-18 Restored parameters were not saved, even by the autosave, because '_changed' was not created - fixed by Claude
	}

if(isset($_POST['saveinstrument'])) {
	$csfilename = $_POST['csfilename'];
	echo "<p id=\"timespan\"><span class=\"red-text\">Saving this instrument…</span>";
	echo $instrument_file."<br />";
	$handle = fopen($instrument_file,"w");
	$file_header = $top_header."\n// Csound instrument saved as \"".$instrument_name."\". Date: ".gmdate('Y-m-d H:i:s');
	fwrite($handle,$file_header."\n");
	fwrite($handle,$csfilename."\n");
	$comment = trim(recode_tags($_POST['comment']));
	if($comment == '') $comment = "no comment";
	fwrite($handle,$comment."\n");
	$argmax = $_POST['argmax'];
	$instrument_argmax = max_argument($argmax_file);
	if($instrument_argmax > $argmax) $argmax = $instrument_argmax;
	
	fwrite($handle,$argmax."\n");
	$argmax = 0;
	$instrument_index = $_POST['instrument_index'];
	fwrite($handle,$instrument_index."\n");
	$InstrumentDilationRatioIndex = convert_empty($_POST['InstrumentDilationRatioIndex']);
	fwrite($handle,$InstrumentDilationRatioIndex."\n");
	$InstrumentAttackVelocityIndex = convert_empty($_POST['InstrumentAttackVelocityIndex']);
	fwrite($handle,$InstrumentAttackVelocityIndex."\n");
	$InstrumentReleaseVelocityIndex = convert_empty($_POST['InstrumentReleaseVelocityIndex']);
	fwrite($handle,$InstrumentReleaseVelocityIndex."\n");
	$InstrumentPitchIndex = convert_empty($_POST['InstrumentPitchIndex']);
	if($InstrumentPitchIndex > $argmax) $argmax = $InstrumentPitchIndex;
	fwrite($handle,$InstrumentPitchIndex."\n");
	$InstrumentPitchFormat = $_POST['InstrumentPitchFormat'];
	fwrite($handle,$InstrumentPitchFormat."\n");
	$InstrumentPitchBendRange = trim($_POST['InstrumentPitchBendRange']); 
	if($InstrumentPitchBendRange == '') $InstrumentPitchBendRange = 200; // Fixed by BB 2021-02-14
	fwrite($handle,$InstrumentPitchBendRange."\n");
	
	if(isset($_POST['IsLogX_0'])) $InstrumentPitchBendIsLogX = 1;
	else $InstrumentPitchBendIsLogX = 0;
	fwrite($handle,$InstrumentPitchBendIsLogX."\n");
	if(isset($_POST['IsLogY_0'])) $InstrumentPitchBendIsLogY = 1;
	else $InstrumentPitchBendIsLogY = 0;
	fwrite($handle,$InstrumentPitchBendIsLogY."\n");
	
	if(isset($_POST['IsLogX_1'])) $InstrumentVolumeIsLogX = 1;
	else $InstrumentVolumeIsLogX = 0;
	fwrite($handle,$InstrumentVolumeIsLogX."\n");
	if(isset($_POST['IsLogY_1'])) $InstrumentVolumeIsLogY = 1;
	else $InstrumentVolumeIsLogY = 0;
	fwrite($handle,$InstrumentVolumeIsLogY."\n");
	
	if(isset($_POST['IsLogX_2'])) $InstrumentPressureIsLogX = 1;
	else $InstrumentPressureIsLogX = 0;
	fwrite($handle,$InstrumentPressureIsLogX."\n");
	if(isset($_POST['IsLogY_2'])) $InstrumentPressureIsLogY = 1;
	else $InstrumentPressureIsLogY = 0;
	fwrite($handle,$InstrumentPressureIsLogY."\n");
	
	if(isset($_POST['IsLogX_3'])) $InstrumentModulationIsLogX = 1;
	else $InstrumentModulationIsLogX = 0;
	fwrite($handle,$InstrumentModulationIsLogX."\n");
	if(isset($_POST['IsLogY_3'])) $InstrumentModulationIsLogY = 1;
	else $InstrumentModulationIsLogY = 0;
	fwrite($handle,$InstrumentModulationIsLogY."\n");
	
	if(isset($_POST['IsLogX_4'])) $InstrumentPanoramicIsLogX = 1;
	else $InstrumentPanoramicIsLogX = 0;
	fwrite($handle,$InstrumentPanoramicIsLogX."\n");
	if(isset($_POST['IsLogY_4'])) $InstrumentPanoramicIsLogY = 1;
	else $InstrumentPanoramicIsLogY = 0;
	fwrite($handle,$InstrumentPanoramicIsLogY."\n");
	
	$InstrumentPitchbendStartIndex = convert_empty($_POST['StartIndex_0']);
	if($InstrumentPitchbendStartIndex > $argmax) $argmax = $InstrumentPitchbendStartIndex;
	fwrite($handle,$InstrumentPitchbendStartIndex."\n");
	$InstrumentVolumeStartIndex = convert_empty($_POST['StartIndex_1']);
	if($InstrumentVolumeStartIndex > $argmax) $argmax = $InstrumentVolumeStartIndex;
	fwrite($handle,$InstrumentVolumeStartIndex."\n");
	$InstrumentPressureStartIndex = convert_empty($_POST['StartIndex_2']);
	if($InstrumentPressureStartIndex > $argmax) $argmax = $InstrumentPressureStartIndex;
	fwrite($handle,$InstrumentPressureStartIndex."\n");
	$InstrumentModulationStartIndex = convert_empty($_POST['StartIndex_3']);
	if($InstrumentModulationStartIndex > $argmax) $argmax = $InstrumentModulationStartIndex;
	fwrite($handle,$InstrumentModulationStartIndex."\n");
	$InstrumentPanoramicStartIndex = convert_empty($_POST['StartIndex_4']);
	if($InstrumentPanoramicStartIndex > $argmax) $argmax = $InstrumentPanoramicStartIndex;
	fwrite($handle,$InstrumentPanoramicStartIndex."\n");
	
	$InstrumentPitchbendEndIndex = convert_empty($_POST['EndIndex_0']);
	if($InstrumentPitchbendEndIndex > $argmax) $argmax = $InstrumentPitchbendEndIndex;
	fwrite($handle,$InstrumentPitchbendEndIndex."\n");
	$InstrumentVolumeEndIndex = convert_empty($_POST['EndIndex_1']);
	if($InstrumentVolumeEndIndex > $argmax) $argmax = $InstrumentVolumeEndIndex;
	fwrite($handle,$InstrumentVolumeEndIndex."\n");
	$InstrumentPressureEndIndex = convert_empty($_POST['EndIndex_2']);
	if($InstrumentPressureEndIndex > $argmax) $argmax = $InstrumentPressureEndIndex;
	fwrite($handle,$InstrumentPressureEndIndex."\n");
	$InstrumentModulationEndIndex = convert_empty($_POST['EndIndex_3']);
	if($InstrumentModulationEndIndex > $argmax) $argmax = $InstrumentModulationEndIndex;
	fwrite($handle,$InstrumentModulationEndIndex."\n");
	$InstrumentPanoramicEndIndex = convert_empty($_POST['EndIndex_4']);
	if($InstrumentPanoramicEndIndex > $argmax) $argmax = $InstrumentPanoramicEndIndex;
	fwrite($handle,$InstrumentPanoramicEndIndex."\n");
	
	$InstrumentPitchbendTableIndex = convert_empty($_POST['TableIndex_0']);
	if($InstrumentPitchbendTableIndex > $argmax) $argmax = $InstrumentPitchbendTableIndex;
	fwrite($handle,$InstrumentPitchbendTableIndex."\n");
	$InstrumentVolumeTableIndex = convert_empty($_POST['TableIndex_1']);
	if($InstrumentVolumeTableIndex > $argmax) $argmax = $InstrumentVolumeTableIndex;
	fwrite($handle,$InstrumentVolumeTableIndex."\n");
	$InstrumentPressureTableIndex = convert_empty($_POST['TableIndex_2']);
	if($InstrumentPressureTableIndex > $argmax) $argmax = $InstrumentPressureTableIndex;
	fwrite($handle,$InstrumentPressureTableIndex."\n");
	$InstrumentModulationTableIndex = convert_empty($_POST['TableIndex_3']);
	if($InstrumentModulationTableIndex > $argmax) $argmax = $InstrumentModulationTableIndex;
	fwrite($handle,$InstrumentModulationTableIndex."\n");
	$InstrumentPanoramicTableIndex = convert_empty($_POST['TableIndex_4']);
	if($InstrumentPanoramicTableIndex > $argmax) $argmax = $InstrumentPanoramicTableIndex;
	fwrite($handle,$InstrumentPanoramicTableIndex."\n");
	
	$InstrumentPitchbendGEN = convert_empty($_POST['GEN_0']);
	fwrite($handle,$InstrumentPitchbendGEN."\n");
	$InstrumentVolumeGEN = convert_empty($_POST['GEN_1']);
	fwrite($handle,$InstrumentVolumeGEN."\n");
	$InstrumentPressureGEN = convert_empty($_POST['GEN_2']);
	fwrite($handle,$InstrumentPressureGEN."\n");
	$InstrumentModulationGEN = convert_empty($_POST['GEN_3']);
	fwrite($handle,$InstrumentModulationGEN."\n");
	$InstrumentPanoramicGEN = convert_empty($_POST['GEN_4']);
	fwrite($handle,$InstrumentPanoramicGEN."\n");
	for($i = 0; $i < 6; $i++) {
		$param = convert2_empty($_POST['paramvalue_'.$i.'_0']);
		fwrite($handle,$param."\n");
		$param = convert2_empty($_POST['paramvalue_'.$i.'_1']);
		fwrite($handle,$param."\n");
		$param = convert2_empty($_POST['paramvalue_'.$i.'_2']);
		fwrite($handle,$param."\n");
		$param = convert2_empty($_POST['paramvalue_'.$i.'_3']);
		fwrite($handle,$param."\n");
		$param = convert2_empty($_POST['paramvalue_'.$i.'_4']);
		fwrite($handle,$param."\n");
		}
	fclose($handle);
	chmod($instrument_file,$permissions);
	set_argmax_argument($argmax_file,$instrument_name,$argmax);
	csound_temp_changed($temp_folder); // 2026-11-18 Saves the '-cs' file at once - by Claude
	}

$content = file_get_contents($instrument_file);
$extract_data = extract_data(FALSE,TRUE,$content);
$content = $extract_data['content'];

echo "<form method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
echo "<input type=\"hidden\" name=\"instrument_name\" value=\"".$instrument_name."\">";
echo "<input type=\"hidden\" name=\"temp_folder\" value=\"".$temp_folder."\">";
echo "<input type=\"hidden\" name=\"instrument_file\" value=\"".$instrument_file."\">";
$table = explode(chr(10),$content);
$csfilename = $table[0];
echo "<input type=\"hidden\" name=\"csfilename\" value=\"".$csfilename."\">";
echo "<h3>Part of file “<span class=\"green-text\">".$csfilename."</span>”</h3>";
$verbose = TRUE;
$verbose = FALSE;
$i = 1;
$argmax = $table[++$i];
$instrument_argmax = max_argument($argmax_file);
if($instrument_argmax > $argmax) $argmax = $instrument_argmax;
if($verbose) echo "argmax = ".$argmax."<br />";
echo "<input type=\"hidden\" name=\"argmax\" value=\"".$argmax."\">";
$instrument_index = $table[++$i];
if(isset($_POST['instrument_index'])) $instrument_index = $_POST['instrument_index'];
// echo "<input type=\"hidden\" name=\"instrument_index\" value=\"".$instrument_index."\">";
if($verbose) echo "Instrument index = ".$instrument_index."<br />";
$InstrumentDilationRatioIndex = $table[++$i];
if($verbose) echo "Instrument dilation ratio field = ".$InstrumentDilationRatioIndex."<br />";
$InstrumentAttackVelocityIndex = $table[++$i];
if($verbose) echo "Instrument attack velocity field = ".$InstrumentAttackVelocityIndex."<br />";
$InstrumentReleaseVelocityIndex = $table[++$i];
if($verbose) echo "Instrument release velocity field = ".$InstrumentReleaseVelocityIndex."<br />";
$InstrumentPitchIndex = $table[++$i];
if($verbose) echo "Instrument pitch field = ".$InstrumentPitchIndex."<br />";
$InstrumentPitchFormat = $table[++$i];
if($verbose) echo "Instrument pitch format = ".$InstrumentPitchFormat."<br />";
$InstrumentPitchBendRange = $table[++$i];
if($verbose) echo "Instrument pichbend range = ".$InstrumentPitchBendRange."<br />";
$InstrumentPitchBendIsLogX = $table[++$i];
if($verbose) echo "Instrument pichbend islogx = ".$InstrumentPitchBendIsLogX."<br />";
$InstrumentPitchBendIsLogY = $table[++$i];
if($verbose) echo "Instrument pichbend islogy = ".$InstrumentPitchBendIsLogY."<br />";
$InstrumentVolumeIsLogX = $table[++$i];
if($verbose) echo "Instrument volume islogx = ".$InstrumentVolumeIsLogX."<br />";
$InstrumentVolumeIsLogY = $table[++$i];
if($verbose) echo "Instrument volume islogy = ".$InstrumentVolumeIsLogY."<br />";
$InstrumentPressureIsLogX = $table[++$i];
if($verbose) echo "Instrument pressure islogx = ".$InstrumentPressureIsLogX."<br />";
$InstrumentPressureIsLogY = $table[++$i];
if($verbose) echo "Instrument pressure islogy = ".$InstrumentPressureIsLogY."<br />";
$InstrumentModulationIsLogX = $table[++$i];
if($verbose) echo "Instrument modulation islogx = ".$InstrumentModulationIsLogX."<br />";
$InstrumentModulationIsLogY = $table[++$i];
if($verbose) echo "Instrument modulation islogy = ".$InstrumentModulationIsLogY."<br />";
$InstrumentPanoramicIsLogX = $table[++$i];
if($verbose) echo "Instrument panoramic islogx = ".$InstrumentPanoramicIsLogX."<br />";
$InstrumentPanoramicIsLogY = $table[++$i];
if($verbose) echo "Instrument panoramic islogy = ".$InstrumentPanoramicIsLogY."<br />";
$InstrumentPitchbendStartIndex = $table[++$i];
if($verbose) echo "Instrument pitchbend start field = ".$InstrumentPitchbendStartIndex."<br />";
$InstrumentVolumeStartIndex = $table[++$i];
if($verbose) echo "Instrument volume start field = ".$InstrumentVolumeStartIndex."<br />";
$InstrumentPressureStartIndex = $table[++$i];
if($verbose) echo "Instrument pressure start field = ".$InstrumentPressureStartIndex."<br />";
$InstrumentModulationStartIndex = $table[++$i];
if($verbose) echo "Instrument modulation start field = ".$InstrumentModulationStartIndex."<br />";
$InstrumentPanoramicStartIndex = $table[++$i];
if($verbose) echo "Instrument panoramic start field = ".$InstrumentPanoramicStartIndex."<br />";
$InstrumentPitchbendEndIndex = $table[++$i];
if($verbose) echo "Instrument pitchbend end field = ".$InstrumentPitchbendEndIndex."<br />";
$InstrumentVolumeEndIndex = $table[++$i];
if($verbose) echo "Instrument volume end field = ".$InstrumentVolumeEndIndex."<br />";
$InstrumentPressureEndIndex = $table[++$i];
if($verbose) echo "Instrument pressure end field = ".$InstrumentPressureEndIndex."<br />";
$InstrumentModulationEndIndex = $table[++$i];
if($verbose) echo "Instrument modulation end field = ".$InstrumentModulationEndIndex."<br />";
$InstrumentPanoramicEndIndex = $table[++$i];
if($verbose) echo "Instrument panoramic end field = ".$InstrumentPanoramicEndIndex."<br />";
$InstrumentPitchbendTableIndex = $table[++$i];
if($verbose) echo "Instrument pitchbend table field = ".$InstrumentPitchbendTableIndex."<br />";
$InstrumentVolumeTableIndex = $table[++$i];
if($verbose) echo "Instrument volume table field = ".$InstrumentVolumeTableIndex."<br />";
$InstrumentPressureTableIndex = $table[++$i];
if($verbose) echo "Instrument pressure table field = ".$InstrumentPressureTableIndex."<br />";
$InstrumentModulationTableIndex = $table[++$i];
if($verbose) echo "Instrument modulation table field = ".$InstrumentModulationTableIndex."<br />";
$InstrumentPanoramicTableIndex = $table[++$i];
if($verbose) echo "Instrument panoramic table field = ".$InstrumentPanoramicTableIndex."<br />";
$InstrumentPitchbendGEN = $table[++$i];
if($verbose) echo "Instrument pitchbendGEN = ".$InstrumentPitchbendGEN."<br />";
$InstrumentVolumeGEN = $table[++$i];
if($verbose) echo "Instrument volumeGEN = ".$InstrumentVolumeGEN."<br />";
$InstrumentPressureGEN = $table[++$i];
if($verbose) echo "Instrument pressureGEN = ".$InstrumentPressureGEN."<br />";
$InstrumentModulationGEN = $table[++$i];
if($verbose) echo "Instrument modulationGEN = ".$InstrumentModulationGEN."<br />";
$InstrumentPanoramicGEN = $table[++$i];
if($verbose) echo "Instrument panoramicGEN = ".$InstrumentPanoramicGEN."<br />";
for($ii = 0; $ii < 6; $ii++) {
	$InstrumentPitchbend[$ii] = $table[++$i];
	if($verbose) echo "Instrument Pitchbend[".$ii."] = ".$InstrumentPitchbend[$ii]."<br />";
	$InstrumentVolume[$ii] = $table[++$i];
	if($verbose) echo "Instrument Volume[".$ii."] = ".$InstrumentVolume[$ii]."<br />";
	$InstrumentPressure[$ii] = $table[++$i];
	if($verbose) echo "Instrument Pressure[".$ii."] = ".$InstrumentPressure[$ii]."<br />";
	$InstrumentModulation[$ii] = $table[++$i];
	if($verbose) echo "Instrument Modulation[".$ii."] = ".$InstrumentModulation[$ii]."<br />";
	$InstrumentPanoramic[$ii] = $table[++$i];
	if($verbose) echo "Instrument Panoramic[".$ii."] = ".$InstrumentPanoramic[$ii]."<br />";
	}

echo "<p style=\"text-align:left;\"><input class=\"save big\" type=\"submit\" name=\"saveinstrument\" value=\"SAVE THIS INSTRUMENT\"></p>";
$comment = recode_tags($table[1]);
echo "<p>Comment: <input type=\"text\" name=\"comment\" size=\"90\" value=\"".$comment."\"></p>";
echo "<table>";
echo "<tr>";
echo "<td>";
echo "<p style=\"text-align:right;\">Index of this instrument: <input type=\"text\" name=\"instrument_index\" size=\"4\" value=\"".$instrument_index."\"><br/>";
// echo "<p style=\"text-align:right;\">Index of this instrument: <input type=\"text\" name=\"InstrumentIndex\" size=\"4\" value=\"".$instrument_index."\"><br/>";
$x = $InstrumentDilationRatioIndex;
if($x == -1) $x = '';
echo "Dilation ratio field: <input type=\"text\" name=\"InstrumentDilationRatioIndex\" size=\"4\" value=\"".$x."\"><br/>";
$x = $InstrumentAttackVelocityIndex;
if($x == -1) $x = '';
echo "Attack velocity field: <input type=\"text\" name=\"InstrumentAttackVelocityIndex\" size=\"4\" value=\"".$x."\"><br />";
$x = $InstrumentReleaseVelocityIndex;
if($x == -1) $x = '';
echo "Release velocity field: <input type=\"text\" name=\"InstrumentReleaseVelocityIndex\" size=\"4\" value=\"".$x."\"></p>";
echo "</td>";
echo "<td>";
echo "<table>";
echo "<tr>";
echo "<td>Instrument pitch field:</td>";
echo "<td style=\"padding: 5px;\"><input type=\"text\" name=\"InstrumentPitchIndex\" size=\"4\" value=\"".$InstrumentPitchIndex."\"></td>";
echo "</tr><tr>";
if($sc_page) {
	// The pitch is always sent in Hz to SuperCollider: the format is kept for the file, not shown
	echo "<td style=\"text-align:right;\">Pitch format:</td><td style=\"padding: 5px;\">Hz (argument ‘freq’)<input type=\"hidden\" name=\"InstrumentPitchFormat\" value=\"".$InstrumentPitchFormat."\"></td>";
	echo "</tr>";
	echo "</table>";
	echo "</td>";
	echo "</tr>";
	echo "</table>";
	}
else {
echo "<td style=\"text-align:right;\">Pitch format:</td>";
echo "<td style=\"padding: 5px;\">";
echo "<input type=\"radio\" name=\"InstrumentPitchFormat\" value=\"0\"";
if($InstrumentPitchFormat == 0) echo " checked";
echo ">octave point pitch-class<br />";
echo "<input type=\"radio\" name=\"InstrumentPitchFormat\" value=\"1\"";
if($InstrumentPitchFormat == 1) echo " checked";
echo ">octave point decimal<br />";
echo "<input type=\"radio\" name=\"InstrumentPitchFormat\" value=\"2\"";
if($InstrumentPitchFormat == 2) echo " checked";
echo ">cps (Hz)";
echo "</td>";
echo "</tr>";
echo "</table>";
echo "</td>";
echo "</tr>";
echo "</table>";
}

echo "<table class=\"thicktable\">";
echo "<tr>";
echo "<td style=\"padding-left:1em; padding-top:1em;\">";
echo "<h3>Parameters associated with MIDI controllers</h3>";
$x = intval($InstrumentPitchBendRange);
if($x == -1) $x = '';
echo "Pichbender range: +/- <input type=\"text\" name=\"InstrumentPitchBendRange\" size=\"8\" value=\"".$x."\"> cents";
echo "</td>";
echo "<td>";
echo MIDIparameter_argument(0,"Pitchbend",$InstrumentPitchbendStartIndex,$InstrumentPitchbendEndIndex,$InstrumentPitchbendTableIndex,$InstrumentPitchbend,$InstrumentPitchBendIsLogX,$InstrumentPitchBendIsLogY,$InstrumentPitchbendGEN);
echo "</td>";
echo "</tr>";
echo "<tr>";
echo "<td>";
echo MIDIparameter_argument(1,"Volume",$InstrumentVolumeStartIndex,$InstrumentVolumeEndIndex,$InstrumentVolumeTableIndex,$InstrumentVolume,$InstrumentVolumeIsLogX,$InstrumentVolumeIsLogY,$InstrumentVolumeGEN);
echo "</td>";
echo "<td>";
echo MIDIparameter_argument(2,"Pressure",$InstrumentPressureStartIndex,$InstrumentPressureEndIndex,$InstrumentPressureTableIndex,$InstrumentPressure,$InstrumentPressureIsLogX,$InstrumentPressureIsLogY,$InstrumentPressureGEN);
echo "</td>";
echo "</tr>";
echo "<tr>";
echo "<td>";
echo MIDIparameter_argument(3,"Modulation",$InstrumentModulationStartIndex,$InstrumentModulationEndIndex,$InstrumentModulationTableIndex,$InstrumentModulation,$InstrumentModulationIsLogX,$InstrumentModulationIsLogY,$InstrumentModulationGEN);
echo "</td>";
echo "<td>";
echo MIDIparameter_argument(4,"Panoramic",$InstrumentPanoramicStartIndex,$InstrumentPanoramicEndIndex,$InstrumentPanoramicTableIndex,$InstrumentPanoramic,$InstrumentPanoramicIsLogX,$InstrumentPanoramicIsLogY,$InstrumentPanoramicGEN);
echo "</td>";
echo "</tr>";
echo "<table>";

if(!is_dir($folder_this_instrument)) mkdir($folder_this_instrument);
echo "<h3>Other (MIDI unrelated) parameters</h3>";
$dir_instrument = scandir($folder_this_instrument);
$deleted_parameters = '';
foreach($dir_instrument as $thisparameter) {
	if($thisparameter == '.' OR $thisparameter == ".." OR $thisparameter == ".DS_Store" OR $thisparameter == '') continue;
	$table = explode(".",$thisparameter);
	$extension = end($table);
	if($extension <> "old") continue;
	$parameter_name = str_replace(".txt.old",'',$thisparameter);
	$deleted_parameters .= "“".$parameter_name."” ";
	}
if($deleted_parameters <> '' AND !$read_only) echo "<p><input class=\"save\" type=\"submit\" name=\"restore\" value=\"RESTORE ALL DELETED PARAMETERS\"> = <span class=\"green-text\"><big>".$deleted_parameters."</big></span></p>";
if(!$read_only) echo "<p><input class=\"save\" type=\"submit\" name=\"create_parameter\" value=\"CREATE A NEW PARAMETER\"> named <input type=\"text\" name=\"new_parameter\" size=\"20\" value=\"\">";
if(count($exists_name) > 0 AND !$read_only) {
	echo "&nbsp;👉&nbsp;<span class=\"red-text\">Don't use: </span><span class=\"green-text\"><b>";
	foreach($exists_name AS $thisname => $value) {
		echo "&nbsp;&nbsp;".$thisname;
		}
	echo "</b></span>&nbsp;&nbsp;<span class=\"red-text\">as they already exist!</span></p>";
	}

echo "</form>";
$n = 0;
foreach($dir_instrument as $thisparameter) {
	if($thisparameter == '.' OR $thisparameter == ".." OR $thisparameter == ".DS_Store" OR $thisparameter == '') continue;
	$table = explode(".",$thisparameter);
	$extension = end($table);
	if($extension <> "txt") continue;
	$n++;
	}
if($n > 0) {
	echo "<table class=\"thicktable\">";
	echo "<tr>";
	echo "<td colspan=\"4\"><span class=\"red-text\">➡</span> Click the blue button to ".($read_only ? "view" : "edit")."…</td>"; // 2026-11-22 "view" for a fixed file - by Claude
	echo "</tr>";
	foreach($dir_instrument as $thisparameter) {
		if($thisparameter == '.' OR $thisparameter == ".." OR $thisparameter == ".DS_Store" OR $thisparameter == '') continue;
		$table = explode(".",$thisparameter);
		$extension = end($table);
		if($extension <> "txt") continue;
		$parameter_name = str_replace(".txt",'',$thisparameter);
		$content = file_get_contents($folder_this_instrument.SLASH.$thisparameter);
		$table = explode(chr(10),$content);
		$comment = $table[1];
		echo "<tr>";
		echo "<form method=\"post\" action=\"csparameter.php?parameter_name=".urlencode($parameter_name)."&temp_folder=".urlencode($temp_folder)."&folder_this_instrument=".urlencode($folder_this_instrument)."&instrument_name=".urlencode($instrument_name)."&instrument_index=".urlencode($instrument_index)."&csfilename=".urlencode($csfilename)."\" enctype=\"multipart/form-data\">";
		echo "<td class=\"middle\" style=\"padding:5px;\">";
		echo "<input type=\"hidden\" name=\"instrument_name\" value=\"".$instrument_name."\">";
		echo "<input type=\"hidden\" name=\"instrument_index\" value=\"".$instrument_index."\">";
		echo "<input type=\"hidden\" name=\"csfilename\" value=\"".$csfilename."\">";
		echo "<input type=\"hidden\" name=\"temp_folder\" value=\"".$temp_folder."\">";
		echo "<input type=\"hidden\" name=\"folder_this_instrument\" value=\"".$folder_this_instrument."\">";
		echo "<input class=\"edit big\" type=\"submit\" onclick=\"this.form.target='_blank';return true;\" name=\"parameter_name\" value=\"".$parameter_name."\">";
		echo "</td>";
		echo "</form>";
		echo "<td class=\"middle\" style=\"padding:5px;\">";
		echo $comment."<br />";
		echo "</td>";
		echo "<form method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
		echo "<td class=\"middle\" style=\"padding:5px;\">";
		echo "<input type=\"hidden\" name=\"instrument_name\" value=\"".$instrument_name."\">";
		echo "<input type=\"hidden\" name=\"instrument_index\" value=\"".$instrument_index."\">";
		echo "<input type=\"hidden\" name=\"parameter_name\" value=\"".$parameter_name."\">";
		echo "<input type=\"hidden\" name=\"temp_folder\" value=\"".$temp_folder."\">";
		echo "<input type=\"hidden\" name=\"instrument_file\" value=\"".$instrument_file."\">";
		echo "<input class=\"save\" type=\"submit\" name=\"delete_parameter\"  onclick=\"return confirm('Are you sure?');\" value=\"DELETE\">";
		echo "</td>";
		echo "<td>";
		if(!$read_only) {
			echo "<input class=\"save\" type=\"submit\" name=\"rename_parameter\" value=\"RENAME\">&nbsp;=&nbsp;";
			echo "<input type=\"text\" name=\"new_parameter_name\" size=\"20\" value=\"\">";
			}
		echo "</td>";
		echo "</form>";
		echo "</tr>";
		}
	echo "</table>";
	}
// echo str_replace("\n","<br />",$content);
?>