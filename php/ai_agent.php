<?php
// 2026-11-27 AI agent (see _ai_agent.php) - by Claude
// Without 'ask': installation page (INSTALL AI AGENT on the home page): Claude Code found?, signed in?, first start in a terminal.
// With 'ask=PROJECT' (path from the root, e.g. ctests/-gr.Mozart): request box of the Ask my AI agent button of grammar and data pages.
// POST 'action': "check" (look for Claude Code again), "path" (with 'path' typed by the user), "start" (open Claude Code in a terminal, to sign in
// and accept the folder), "manual" (Linux: Claude Code works in a terminal), "ask" (with 'request': open Claude Code with the request),
// 2026-12-01 "deactivate" (asks for confirmation), "deactivate_yes", "reactivate_yes" (the Reactivate button of the pages opens this page with 'reactivate=1').
require_once("_basic_tasks.php");
$this_title = "AI agent";
require_once("_header.php");

$project = ai_project_path((string)($_GET['ask'] ?? ''));
$no_project = ((string)($_GET['ask'] ?? '') === "none");
$scale = ($project <> '') ? trim(preg_replace("/[\[\]\r\n]/",'',(string)($_GET['scale'] ?? ''))) : ''; // 2026-11-29 A scale of the tonality file (page scale.php)
$object = ($project <> '' AND $scale == '') ? trim(preg_replace("/[\[\]\r\n]/",'',(string)($_GET['object'] ?? ''))) : ''; // 2026-11-29 A sound-object prototype of the '-so' file (page prototype.php)
$instrument = ($project <> '' AND $scale == '' AND $object == '') ? trim(preg_replace("/[\[\]\r\n]/",'',(string)($_GET['instrument'] ?? ''))) : ''; // 2026-11-29 An instrument of the '-cs' or '-sc' file (page csinstrument.php) // 2026-11-29 Ask my AI agent of the home page: a request about no project in particular
$parameter = ($instrument <> '') ? trim(preg_replace("/[\[\]\r\n]/",'',(string)($_GET['parameter'] ?? ''))) : ''; // 2026-12-22 A parameter of that instrument (page csparameter.php)
$action = (string)($_POST['action'] ?? '');
$message = '';
$url_this_page = "ai_agent.php".($project <> '' ? "?ask=".urlencode($project).($scale <> '' ? "&scale=".urlencode($scale) : '').($object <> '' ? "&object=".urlencode($object) : '').($instrument <> '' ? "&instrument=".urlencode($instrument) : '').($parameter <> '' ? "&parameter=".urlencode($parameter) : '') : ($no_project ? "?ask=none" : ''));

if($action == "check") ai_agent_status(TRUE);
else if($action == "path") {
	$path = trim(str_replace('"','',(string)($_POST['path'] ?? '')));
	if($path <> '' AND ai_claude_probe($path) !== FALSE) {
		save_settings("ai_claude_path",$path);
		$ai_claude_path = $path;
		ai_agent_status(TRUE);
		}
	else $message = "<span class=\"red-text\">‘".htmlspecialchars($path)."’ did not answer as Claude Code</span>";
	}
else if($action == "manual") {
	$status = ai_agent_status();
	$status['manual'] = TRUE;
	@file_put_contents(ai_status_file(),json_encode($status));
	}
else if($action == "no_invitation") { // 2026-12-26 "Don't show this again" of grammar and data pages, see ai_invitation_html()
	save_settings("ai_agent_no_invitation","1");
	die();
	}
else if($action == "start") ai_open_terminal('',$message);
else if($action == "deactivate_yes") ai_agent_set_active(FALSE); // 2026-12-01
else if($action == "reactivate_yes") ai_agent_set_active(TRUE);
else if($action == "ask" AND ($project <> '' OR $no_project) AND ai_agent_active()) ai_open_terminal(ai_prompt((string)($_POST['request'] ?? ''),$project,$scale,$object,$instrument,$parameter),$message);

$status = ai_agent_status();

echo "<h2>🤖 AI agent for the Bol Processor</h2>";
if($message <> '') echo "<p class=\"thinborder\" style=\"padding:0.5em;\">".$message."</p>";

if($project <> '' OR $no_project) {
	// Request box of Ask my AI agent
	if($parameter <> '') echo "<p>Parameter <span class=\"green-text\"><b>".htmlspecialchars($parameter)."</b></span> of instrument <span class=\"green-text\"><b>".htmlspecialchars($instrument)."</b></span> of <b>".htmlspecialchars(basename($project))."</b> (folder ‘".htmlspecialchars(dirname($project))."’)</p>";
	else if($instrument <> '') echo "<p>Instrument <span class=\"green-text\"><b>".htmlspecialchars($instrument)."</b></span> of <b>".htmlspecialchars(basename($project))."</b> (folder ‘".htmlspecialchars(dirname($project))."’)</p>";
	else if($object <> '') echo "<p>Sound-object <span class=\"green-text\"><b>".htmlspecialchars($object)."</b></span> of <b>".htmlspecialchars(basename($project))."</b> (folder ‘".htmlspecialchars(dirname($project))."’)</p>";
	else if($scale <> '') echo "<p>Scale <span class=\"green-text\"><b>".htmlspecialchars($scale)."</b></span> of <b>".htmlspecialchars(basename($project))."</b> (folder ‘".htmlspecialchars(dirname($project))."’)</p>";
	else if($project <> '') echo "<p>Project <span class=\"green-text\"><b>".htmlspecialchars(basename($project))."</b></span> (folder ‘".htmlspecialchars(dirname($project))."’)</p>";
	if(!$status['found'] AND !$status['manual']) {
		echo "<p class=\"red-text\">Claude Code was not found: <a href=\"ai_agent.php\">install the AI agent</a> first.</p>";
		}
	else if($action == "deactivate") {
		// 2026-12-01 Confirmation of DEACTIVATE
		echo "<p>Deactivating the AI agent makes the buttons <b>🤖 Ask my AI agent</b> grey and inactive on every page. Nothing is uninstalled: to use the agent again, click the button <b>Reactivate</b> next to any of them, without installing it again.</p><p>While it is deactivated, a request sent to this page doesn't start Claude Code.</p>";
		echo "<form method=\"post\" action=\"".$url_this_page."\" style=\"display:inline;\"><input type=\"hidden\" name=\"action\" value=\"deactivate_yes\"><input class=\"edit big\" type=\"submit\" value=\"Yes, deactivate\"></form> ";
		echo "<button class=\"cancel big\" style=\"border-radius:0.5em;\" onclick=\"window.location.href='".$url_this_page."'; return false;\">CANCEL</button>";
		}
	else if(!ai_agent_active()) {
		// 2026-12-01 Deactivated: just done, or Reactivate clicked (confirmation)
		if($action == "deactivate_yes") {
			ai_update_opener(FALSE);
			echo "<p>✅ The AI agent is deactivated. The buttons <b>🤖 Ask my AI agent</b> are now grey; click <b>Reactivate</b> next to any of them to use the agent again.</p>";
			echo "<p><button class=\"edit big\" onclick=\"window.close(); return false;\">CLOSE</button></p>";
			}
		else {
			echo "<p>The AI agent is deactivated. Reactivating it makes the buttons <b>🤖 Ask my AI agent</b> active again on every page; nothing needs to be installed.</p>";
			echo "<form method=\"post\" action=\"".$url_this_page."\" style=\"display:inline;\"><input type=\"hidden\" name=\"action\" value=\"reactivate_yes\"><input class=\"edit big\" type=\"submit\" value=\"Yes, reactivate\"></form> ";
			echo "<button class=\"cancel big\" style=\"border-radius:0.5em;\" onclick=\"window.close(); return false;\">CANCEL</button>";
			}
		}
	else if($action <> "ask") {
		if($action == "reactivate_yes") ai_update_opener(TRUE); // 2026-12-01
		if($status['auth'] == "no" AND ai_is_grammar_or_data($project)) {
			// 2026-12-26 Checked again, since the saved state may be older than the sign-in
			$status = ai_agent_status(TRUE);
			if($status['auth'] == "no") echo "<p class=\"red-text\">⚠️ Claude Code is not signed in: it will ask you to sign in with your Claude account first. See <a class=\"linkdotted\" href=\"ai_agent.php\" onclick=\"window.open('ai_agent.php','ai_setup','width=700,height=650,left=250'); return false;\">SET UP</a>.</p>";
			}
		echo ai_sandbox_error_html(); // 2026-12-30 Linux: installed, but blocked by the system
		if(ai_git_bash_missing()) echo "<p><small>⚠️ Git for Windows was not found: the agent needs it to test your projects properly. See <a class=\"linkdotted\" href=\"ai_agent.php\" onclick=\"window.open('ai_agent.php','ai_setup','width=700,height=650,left=250'); return false;\">SET UP</a>.</small></p>"; // 2026-12-30
		echo "<form method=\"post\" action=\"".$url_this_page."\">";
		echo "<input type=\"hidden\" name=\"action\" value=\"ask\">";
		$name = basename($project);
		if($parameter <> '') $examples = "“Explain this parameter”<br />“How do I change it in a grammar?”<br />“Which projects use this parameter?”"; // 2026-12-22
		else if($instrument <> '') $examples = "“Explain the parameters of this instrument”<br />“Which projects use this instrument?”<br />“Add a parameter for the brightness of the sound”";
		else if($object <> '') $examples = "“Explain this sound-object”<br />“Make it twice as long”<br />“Which projects use this object?”";
		else if($scale <> '') $examples = "“Explain this scale”<br />“Make a version of this scale with a pure major third”<br />“Compose a short melody in this scale”";
		else if(preg_match("/^-tb\.|\.bptb$/",$name)) $examples = "“Explain this time base”<br />“Make the second track play every third beat”<br />“Use a softer sound for the ticks”";
		else if(preg_match("/^-(cs|sc)\.|\.bpcs$/",$name)) $examples = "“Explain the instruments of this file”<br />“Which projects use these instruments?”<br />“Add a parameter for the brightness of the sound”";
		else if(preg_match("/\.orc$/",$name)) $examples = "“Explain the instruments of this orchestra”<br />“Which ‘-cs’ files and projects use this orchestra?”<br />“Make a copy of this orchestra with a softer attack for instrument 1”"; // 2026-12-22 csorchestra.php
		else if(preg_match("/\.scd$/",$name)) $examples = "“Explain the SynthDefs of this file”<br />“Which ‘-sc’ files and projects use these SynthDefs?”<br />“Make a copy of this file with a softer attack for the piano”"; // 2026-12-22 scsynthdef.php
		else if(preg_match("/^-so\.|\.bpso$/",$name)) $examples = "“Explain these sound-object prototypes”<br />“Make this object shorter”<br />“Which projects use these objects?”";
		else if(preg_match("/^-to\.|\.bpto$/",$name)) $examples = "“Explain the scales of this file”<br />“Add a scale of just intonation in D”<br />“Which projects use these scales?”";
		else if(preg_match("/^-gl\.|\.bpgl$/",$name)) $examples = "“Explain this glossary”<br />“Add names for the sounds of my drum machine”<br />“Which projects use this glossary?”"; // 2026-12-06
		else if(preg_match("/^-in\.|\.bpin$/",$name)) $examples = "“Explain this interaction file”<br />“Let the sustain pedal start the performance”<br />“Use controller #1 to change K9”"; // 2026-12-07
		else if(preg_match("/^-li\./",$name)) $examples = "“Explain these lights”<br />“Add a cue fading all lamps to blue”<br />“Write a short grammar playing these cues with a melody”"; // 2026-12-29
		else if(preg_match("/^\+sc\.|\.bpsc$/",$name)) $examples = "“Explain this script”<br />“Make it play -gr.Mozart and then -gr.Ames”<br />“Which instructions of this script have no effect?”"; // 2026-12-07
		else if(preg_match("/^-da\.|\.bpda$/",$name)) $examples = "“Explain how this data works”";
		else $examples = "“Explain how this grammar works”<br />“Make the ending fade out”<br />“Add a flute part”<br />“Why does it play nothing?”";
		if($project <> '') echo "<p>Type your request in your own words, then click START. For example:<br />".$examples."</p>";
		else echo "<p>Type your request in your own words, then click START. For example:<br />“Compose a short piece for piano in the style of a minuet”<br />“Which examples show polymetric structures?”<br />“How do I import a MusicXML score?”<br />To change or explain a particular project, use the button 🤖 Ask my AI agent of its page instead.</p>";
		echo "<textarea name=\"request\" rows=\"6\" style=\"width:95%;\" maxlength=\"".AI_AGENT_MAX_REQUEST."\" autofocus></textarea>";
		// 2026-12-01 DEACTIVATE at the right of START, in a form of its own (attribute 'form' of the button)
		echo "<p><input class=\"save big\" type=\"submit\" value=\"START\"> <button class=\"edit big\" type=\"submit\" form=\"ai_deactivate\">DEACTIVATE this AI agent</button></p>";
		echo "</form>";
		echo "<form id=\"ai_deactivate\" method=\"post\" action=\"".$url_this_page."\"><input type=\"hidden\" name=\"action\" value=\"deactivate\"></form>";
		echo "<p><small>The agent answers in a new window of the terminal, where you can go on talking with it. Before changing a file, it keeps its former version as ‘_bak’.</small></p>";
		echo "<p><small>".($status['found'] ? "Claude Code ".htmlspecialchars($status['version']).". " : '').ai_model_html()."</small></p>"; // 2026-12-30
		}
	echo "</body></html>";
	die();
	}

// Installation page
echo "<p>The AI agent is <b>Claude Code</b>, the program of Anthropic, working in the folder ‘".AI_AGENT_FOLDER."’ with a knowledge package about the Bol Processor. It creates, improves, explains and fixes projects, and tests them with the console. It needs a <b>Claude subscription</b> (Pro or Max), paid to Anthropic. Read <a class=\"linkdotted\" target=\"_blank\" href=\"".AI_AGENT_PAGE."\">An AI agent for the Bol Processor</a>.</p>";

// 1. Claude Code
echo "<h3>1. Claude Code</h3>";
if($status['found']) {
	echo "<p>✅ Claude Code ".htmlspecialchars($status['version'])." was found: <span style=\"font-family:monospace;\">".htmlspecialchars($status['path'])."</span></p>";
	echo "<p>".ai_model_html()."</p>"; // 2026-12-30
	}
else {
	if($status['manual']) echo "<p>✅ You said that Claude Code works in a terminal.</p><p>".ai_model_html()."</p>";
	else echo "<p>❌ Claude Code was not found.</p>";
	echo "<p>To install it, type in a terminal".(windows_system() ? " (<b>PowerShell</b>)" : '').":<br />".oscrt_command_html(ai_install_command())."</p>";
	if(windows_system()) echo "<p><small>The installer may say that a folder ‘.local\\bin’ is not in your PATH, and that a temporary file could not be removed: ignore both, the Bol Processor finds Claude Code without them.</small></p>";
	echo "<p><small>See also <a class=\"linkdotted\" target=\"_blank\" href=\"https://code.claude.com/docs/en/setup\">Anthropic's instructions</a>.</small></p>";
	echo "<form method=\"post\" action=\"".$url_this_page."\" style=\"display:inline;\"><input type=\"hidden\" name=\"action\" value=\"check\"><input class=\"edit\" type=\"submit\" value=\"CHECK AGAIN\"></form>";
	echo "<form method=\"post\" action=\"".$url_this_page."\" style=\"margin-top:0.5em;\"><input type=\"hidden\" name=\"action\" value=\"path\"><small>Installed elsewhere? Its path:</small> <input type=\"text\" name=\"path\" size=\"40\"> <input class=\"edit\" type=\"submit\" value=\"TRY\"></form>";
	if(osc_server_linux() AND !$status['manual']) {
		echo "<p><small>On Linux, the web server may not see the programs of your account. If <span style=\"font-family:monospace;\">claude --version</span> works in your terminal, click:</small> ";
		echo "<form method=\"post\" action=\"".$url_this_page."\" style=\"display:inline;\"><input type=\"hidden\" name=\"action\" value=\"manual\"><input class=\"edit\" type=\"submit\" value=\"CLAUDE CODE WORKS IN MY TERMINAL\"></form></p>";
		}
	}
echo ai_git_bash_html(); // 2026-12-30 Windows

// 2. Sign-in and first start
if($status['found'] OR $status['manual']) {
	echo "<h3>2. Sign in and first start</h3>";
	if($status['auth'] == "yes") echo "<p>✅ Claude Code is signed in".($status['plan'] <> '' ? " (".htmlspecialchars(ucfirst($status['plan'])).")" : '').".</p>";
	else if($status['auth'] == "no") echo "<p>❌ Claude Code is not signed in.</p>";
	// 2026-11-28 Sign-in with an API key or a Claude Console account: everything is billed per token, not counted in the subscription
	$method = (string)($status['method'] ?? '');
	// "oauth_token" is the token of a Claude subscription (seen from MAMP's Apache on MacOS 2026-12-01, while a terminal gives "claude.ai"): no warning
	if($status['auth'] == "yes" AND $method <> '' AND $method <> "claude.ai" AND $method <> "oauth_token") {
		echo "<p class=\"red-text\">⚠️ Claude Code is signed in with an <b>API account</b> (".htmlspecialchars($method)."), not with your Claude subscription: everything the agent does is <b>charged in money</b>, per token, instead of being counted in the limits of your plan.</p>";
		echo "<p>To use your subscription: in Claude Code, type <b>/login</b> and choose your Claude account (Pro, Max...). If a variable <span style=\"font-family:monospace;\">ANTHROPIC_API_KEY</span> is set on this computer, remove it: Claude Code uses it before your subscription. Then click CHECK AGAIN.</p>";
		}
	echo "<p><small>💰 If Claude Code shows a cost in dollars at the end of a session, or if you are charged while your plan's limit isn't reached, type <b>/status</b> in Claude Code: the line ‘Login method’ should name your Claude subscription, not an API key. Also avoid the models marked “Requires usage credits” in <b>/model</b>: they are charged beyond your subscription. See <a class=\"linkdotted\" target=\"_blank\" href=\"".AI_AGENT_PAGE."#cost\">Cost and limits</a>.</small></p>";
	$trusted = ai_folder_trusted();
	if($trusted === TRUE) echo "<p>✅ Claude Code trusts the folder ‘".AI_AGENT_FOLDER."’: the first start is done.</p>";
	else if($trusted === FALSE) echo "<p>❌ The first start is not done yet: Claude Code doesn't trust the folder ‘".AI_AGENT_FOLDER."’.</p>";
	$enter = osc_server_windows() ? "Enter" : "Return";
	if($trusted === TRUE) echo "<details><summary style=\"cursor:pointer;\">Start Claude Code again (e.g. to sign in again)</summary>";
	echo "<p>Click the button below: Claude Code opens in a new ".(osc_server_windows() ? "PowerShell" : "Terminal")." window. Then, in that window:</p><ol>";
	if(osc_server_windows()) echo "<li><b>click in the window</b> before typing: Windows may open it without the keyboard;</li>";
	echo "<li>the first time, it asks you to choose a <b>text style</b>: press <b>".$enter."</b>;</li>";
	if($status['auth'] <> "yes") echo "<li>it asks you to <b>sign in</b>: choose your Claude account (subscription) with the arrow keys and press <b>".$enter."</b>; your browser opens Anthropic's page, where you sign in and accept; then come back to the window. The Bol Processor never sees your account or password;</li>";
	echo "<li>it asks whether you <b>trust this folder</b>: press the <b>↓</b> key to choose <b>Yes, I trust this folder</b>, then <b>".$enter."</b>. (".$enter." alone would choose “No, exit”, and Claude Code would quit: then click the button again.) This lets the agent use the tools prepared for it without asking you each time;</li>";
	echo "<li>when Claude Code waits for a request, type <b>/exit</b> and press <b>".$enter."</b>, then click CHECK AGAIN below.</li></ol>";
	echo "<form method=\"post\" action=\"".$url_this_page."\" style=\"display:inline;\"><input type=\"hidden\" name=\"action\" value=\"start\"><input class=\"save big\" type=\"submit\" value=\"OPEN CLAUDE CODE IN A TERMINAL\"></form> ";
	echo "<form method=\"post\" action=\"".$url_this_page."\" style=\"display:inline;\"><input type=\"hidden\" name=\"action\" value=\"check\"><input class=\"edit\" type=\"submit\" value=\"CHECK AGAIN\"></form>";
	if($trusted === TRUE) echo "</details>";
	echo "<h3>3. Use</h3>";
	if($action == "reactivate_yes") echo "<p>✅ The AI agent is reactivated.</p>"; // 2026-12-01
	else if(!ai_agent_active()) {
		echo "<p>The AI agent is <b>deactivated</b>: the buttons 🤖 Ask my AI agent are grey. <form method=\"post\" action=\"".$url_this_page."\" style=\"display:inline;\"><input type=\"hidden\" name=\"action\" value=\"reactivate_yes\"><input class=\"edit big\" type=\"submit\" value=\"Reactivate\"></form></p>";
		}
	echo "<p>Click the button <b>🤖 Ask my AI agent</b> and type your request. To ask for a new piece, or a question about no project in particular, click the same button on the home page: the agent saves the projects it creates in the folder ‘ctests’, with names that don't replace existing files.</p>";
	echo "<p><small>Changes of the program (PHP or C) asked of the agent are erased by the updates of the Bol Processor. The agent records them in ‘".AI_AGENT_FOLDER."/my_changes’: send your ideas to the author if they could be useful to everyone.</small></p>";
	echo "<h3 id=\"privacy\">4. Privacy</h3>"; // 2026-12-01
	echo ai_privacy_html();
	}
echo "</body></html>";
?>
