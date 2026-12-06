<?php
require_once("_basic_tasks.php");

if(isset($_GET['file'])) $file = urldecode($_GET['file']);
else $file = '';
if($file == '') die();
$url_this_page = "glossary.php?file=".urlencode($file);
save_settings("last_page",$url_this_page);
$table = explode(SLASH,$file);
$filename = end($table);
$this_file = $bp_application_path.$file;
$dir = str_replace($filename,'',$this_file);
$current_directory = str_replace(SLASH.$filename,'',$file);
save_settings("last_directory",$current_directory);

require_once("_header.php");
display_darklight();

// 2026-12-06 Same buttons as interaction.php: workspace and REFRESH THIS PAGE, SEARCH & REPLACE, DOWNLOAD / UPLOAD - by Claude
echo "<p>";
echo "&nbsp;".workspace_button($current_directory,TRUE,TRUE);
echo link_to_help();

ai_ask_button($file); // 2026-12-06 AI agent; checksaved() since this page tracks unsaved changes (tellsave())
echo "<h2>Glossary “".$filename."”</h2>";
save_settings("last_name",$filename);

if(isset($_POST['savethisfile'])) {
	$content = $_POST['thistext'];
	if(trim($content) <> '') {
		echo saved_file_alert($this_file);
		$handle = fopen($this_file,"w");
		$file_header = $top_header."\n// Glossary file saved as \"".$filename."\". Date: ".gmdate('Y-m-d H:i:s')." GMT";
		fwrite($handle,$file_header."\n");
		fwrite($handle,$content);
		fclose($handle);
		chmod($this_file,$permissions);
		}
	}

// The uploaded file must be a glossary (-gl), the former one is kept as "_bak" for UNDO THIS REPLACEMENT
$upload_message = upload_project("glossary");
$undo_upload_project_message = undo_upload_project();

try_create_new_file($this_file,$filename);
$content = @file_get_contents($this_file);
if($content === FALSE) ask_create_new_file($url_this_page,$filename);
if(MB_CONVERT_OK) $content = mb_convert_encoding($content,'UTF-8','UTF-8');
$grammar_file = $time_structure = $objects_file = $csound_file = $tonality_file = $alphabet_file = $settings_file = $orchestra_file = $interaction_file = $midisetup_file = $timebase_file = $keyboard_file = $glossary_file = '';
$extract_data = extract_data(FALSE,TRUE,$content);
echo "<p class=\"green-text\">".$extract_data['headers']."</p>";
$content = $extract_data['content'];
echo "<form method=\"post\" action=\"".$url_this_page."\" enctype=\"multipart/form-data\">";
echo "<p id=\"downloadupload\"><button class=\"edit\" onclick=\"togglesearch(); return false;\">SEARCH & REPLACE</button>&nbsp;&nbsp;<button class=\"save\" onclick=\"toggledownload(); return false;\">DOWNLOAD / UPLOAD</button></p>";
download_upload_project_form($dir,$filename,"glossary",'');
find_replace_form("thistext");
echo $upload_message; echo $undo_upload_project_message;

echo "<p style=\"text-align:left;\"><input class=\"save\" type=\"submit\" onclick=\"clearsave();\" name=\"savethisfile\" value=\"SAVE ‘".$filename."’\"></p>";
echo "<textarea id=\"thistext\" name=\"thistext\" oninput=\"tellsave()\" onchange=\"tellsave()\" rows=\"40\" style=\"width:700px;\">".$content."</textarea>";
$data_file = $weights_file = '';

display_more_buttons(FALSE,$content,$url_this_page,$dir,$grammar_file,$objects_file,$csound_file,$tonality_file,$alphabet_file,$data_file,$weights_file,$settings_file,$orchestra_file,$interaction_file,$midisetup_file,$timebase_file,$keyboard_file,'');
echo "</form>";
echo "<script>\nwindow.onload = function() { settogglesearch(); settoggledownload(); };\n</script>\n";
?>
