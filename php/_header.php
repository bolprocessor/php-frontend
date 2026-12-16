<?php
echo "<!DOCTYPE HTML>\n";
echo "<html lang=\"en\">";
echo "<head>";
echo "<meta content=\"text/html; charset=utf-8\" http-equiv=\"Content-Type\" />";
echo "<link rel=\"stylesheet\" href=\"bp.css\" />\n";
if(!isset($skin)) $skin = 0;
echo "<link rel=\"stylesheet\" href=\"skin".$skin.".css\" />\n";
echo phpdesktop_style(); // 2026-11-22
if(isset($filename)) echo "<title>".$filename."</title>\n";
else if(isset($this_title)) echo "<title>".$this_title."</title>\n";
echo "<link rel=\"icon\" href=\"pict/bp3_logo.ico\" type =\"image/x-icon\" />";
echo "<script>\n";
// The following might be used later
echo "function copyToClipboard(text) {
    var input = document.createElement('input');
    input.setAttribute('value', text);
    document.body.appendChild(input);
    input.select();
    var result = document.execCommand('copy');
    document.body.removeChild(input);
    alert('You copied: “'+text+'”');
    return result;
 }\n";
echo "</script>\n";

// echo "<script src=\"https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js\"></script>\n";

echo "<script>\n";
echo "setTimeout(function() {
    $('#timespan').fadeOut('fast');
	}, 3000);\n";
echo "</script>\n";

echo "<script>\n";
echo "setTimeout(function() {
    $('#timespan2').fadeOut('fast');
	}, 3000);\n";
echo "</script>\n";

echo "<script>\n";
echo "setTimeout(function() {
    $('#timespan3').fadeOut('fast');
	}, 3000);\n";
echo "</script>\n";

echo "<script>\n";
echo "setTimeout(function() {
    $('#timespan4').fadeOut('fast');
	}, 3000);\n";
echo "</script>\n";

echo "<script>\n";
// Command-S (MacOS) or Control-S (Windows, Linux) clicks the SAVE button of the page (grammar, data, alphabet, settings, tonality, etc.), as if the user had clicked it (2026-12-03)
echo "function find_save_button() {
	var names = ['savethisfile','savealldata','saveparameters','saveinstrument','saveparameter','savethisprototype'];
	var candidates = [];
	var first = document.getElementById('saveButton');
	if(first) candidates.push(first);
	document.querySelectorAll('input[type=submit]').forEach(function(b) {
		if(names.indexOf(b.name) >= 0) candidates.push(b);
		});
	candidates = candidates.filter(function(b) {
		var v = (b.value || '').trim();
		return !b.disabled && v.indexOf('SAVE') == 0 && v != 'SAVE format';
		});
	for(var i = 0; i < candidates.length; i++)
		if(candidates[i].offsetParent !== null) return candidates[i];
	return candidates.length ? candidates[0] : null;
	}
document.addEventListener('keydown', function(event) {
	if(!event.key || event.key.toLowerCase() !== 's' || event.altKey || event.shiftKey) return;
	var mac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
	if(mac ? !(event.metaKey && !event.ctrlKey) : !(event.ctrlKey && !event.metaKey)) return;
	var button = find_save_button();
	if(!button) return; // No file to save on this page: leave the key to the browser
	event.preventDefault(); // Don't open the browser's dialog to save the page
	if(event.repeat) return;
	remember_place();
	button.click();
	});
// Keep the place of the page after saving with the key: the scroll position, and the text area being edited with its scroll position and cursor
function remember_place() {
	var place = {path: location.pathname, time: Date.now(), x: window.scrollX, y: window.scrollY};
	var area = document.activeElement;
	if(area && area.tagName == 'TEXTAREA' && area.name) {
		place.area = area.name;
		place.index = Array.prototype.indexOf.call(document.getElementsByName(area.name),area);
		place.top = area.scrollTop;
		place.start = area.selectionStart;
		place.end = area.selectionEnd;
		}
	try { sessionStorage.setItem('bp_save_place',JSON.stringify(place)); } catch(e) {}
	}
function restore_place() {
	var place = null;
	try { place = JSON.parse(sessionStorage.getItem('bp_save_place')); sessionStorage.removeItem('bp_save_place'); } catch(e) { return; }
	if(!place || place.path != location.pathname || Date.now() - place.time > 60000) return;
	if(place.area) {
		var area = document.getElementsByName(place.area)[place.index];
		if(area) {
			area.focus({preventScroll: true});
			area.setSelectionRange(Math.min(place.start,area.value.length),Math.min(place.end,area.value.length));
			area.scrollTop = place.top;
			}
		}
	window.scrollTo(place.x,place.y);
	requestAnimationFrame(function() { window.scrollTo(place.x,place.y); }); // After the jump to the anchor of the form's address
	}
window.addEventListener('load',restore_place);\n";
echo "</script>\n";

echo "<script>\n";
echo "function checksaved() {\n";
echo "if(localStorage.getItem('data') == 'dirty') {\n";
echo "alert('This project needs to be saved');\n";
echo "return false; }\n";
echo "else return true;\n";
echo "}</script>\n";

echo "<script>\n";
echo "function clearsave() {\n";
echo "localStorage.removeItem('data');\n";
echo "}</script>\n";

echo "<script>\n";
// Button SHOW HELP ENTRIES displayed on the 'Grammar' page
  // https://masteringjs.io/tutorials/fundamentals/disable-button
echo "function disableButton() {
  document.querySelector('#thisone').addEventListener('submit',function(ev) {
  ev.preventDefault(); });
  document.querySelector('#thisone button').disabled = true;
}";
echo "</script>\n";

echo "<script>\n";  // Not used: delaying the display of an element
echo "$(document).ready(function() {\n
  $('#doucement').hide().delay(3000).fadeIn('slow');
});\n";
echo "</script>\n";

echo "<script>\n"; // Used in grammar.php
echo "function toggleReason() {
    var el = document.getElementById('reason');
    if (el.style.display === 'none') {
        el.style.display = 'block';
    } else {
        el.style.display = 'none';
    }
}\n";
echo "</script>";

echo "<script src=\"darkmode.js\"></script>"; 
if(($_SERVER["BOLPROCESSOR_STANDALONE"] ?? "") === "windows") echo "<script src=\"popup_size.js?v=".@filemtime("popup_size.js")."\"></script>"; // 2026-12-14 Windows opened maximized in BolProcessor.exe (date in the address: the browser kept an older copy)
if(in_array($_SERVER["BOLPROCESSOR_STANDALONE"] ?? "",array("windows","linux"))) echo "<script src=\"open_tabs.js?v=".@filemtime("open_tabs.js")."\"></script>"; // 2026-12-15 Tabs opened again at the next start of BolProcessor.exe


echo "</head>";
echo "<body>\n";
?>
