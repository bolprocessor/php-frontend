<?php
// 2026-11-27 AI agent: Claude Code working in the folder "AI_Claude" with the knowledge package (docs-developer/BP3-assistant-project.md) - by Claude
// The user needs Claude Code and a Claude subscription. The interface only finds Claude Code, checks that it is signed in, and opens a terminal
// running it: the dialogue takes place in that terminal (MacOS: Terminal, Windows: PowerShell), never in the interface. On Linux, the web server
// (user 'daemon' of XAMPP) can't open windows on the user's desktop, so the command is given to be typed in a terminal.
// Page: ai_agent.php (INSTALL AI AGENT on the home page; Ask my AI agent on grammar and data pages).

define("AI_AGENT_FOLDER","AI_Claude");
define("AI_AGENT_PAGE","https://bolprocessor.org/ai-agent/");
define("AI_AGENT_CHECK_DELAY",86400); // Claude Code is looked for again after a day
define("AI_AGENT_MAX_REQUEST",4000);
// Terminal window opened by Ask my AI agent: font size (MacOS; Terminal's default is 11) and size in characters
define("AI_TERMINAL_FONT_SIZE",15);
define("AI_TERMINAL_COLUMNS",120);
define("AI_TERMINAL_ROWS",40);

function ai_root() {
	// Root of the installation (folder containing "php"), absolute
	return dirname(__DIR__);
	}

function ai_temp_dir() {
	$dir = ai_root().DIRECTORY_SEPARATOR."temp_bolprocessor".DIRECTORY_SEPARATOR."ai_agent";
	if(!is_dir($dir)) @mkdir($dir,0775,TRUE);
	return $dir;
	}

function ai_status_file() {
	return ai_root().DIRECTORY_SEPARATOR."temp_bolprocessor".DIRECTORY_SEPARATOR."ai_agent.json";
	}

function ai_agent_folder() {
	return ai_root().DIRECTORY_SEPARATOR.AI_AGENT_FOLDER;
	}

function ai_home() {
	// Home folder of the user running the web server (MAMP, XAMPP on Windows and BolProcessor.app run as the user)
	if(osc_server_windows()) {
		$home = getenv("USERPROFILE");
		if($home === FALSE OR $home == '') {
			$user = getenv("USERNAME");
			$home = ($user !== FALSE AND $user <> '') ? "C:\\Users\\".$user : '';
			}
		return $home;
		}
	$home = getenv("HOME");
	if(($home === FALSE OR $home == '') AND function_exists("posix_getpwuid") AND function_exists("posix_geteuid")) {
		$info = @posix_getpwuid(posix_geteuid());
		if(is_array($info) AND isset($info['dir'])) $home = $info['dir'];
		}
	return ($home === FALSE) ? '' : $home;
	}

function ai_environment($claude = '') {
	// Environment of Claude Code: the web server's may lack HOME (where Claude Code keeps its sign-in) and the folders of the PATH
	$environment = array();
	$home = ai_home();
	if(osc_server_windows()) {
		if($home <> '') $environment['USERPROFILE'] = $home;
		}
	else {
		if($home <> '') $environment['HOME'] = $home;
		$path = getenv("PATH");
		$folders = array("/usr/local/bin","/opt/homebrew/bin","/usr/bin","/bin","/usr/sbin","/sbin");
		if($home <> '') array_unshift($folders,$home."/.local/bin");
		if($claude <> '' AND strpbrk($claude,"/") !== FALSE) array_unshift($folders,dirname($claude));
		$environment['PATH'] = implode(":",array_unique(array_merge($folders,($path === FALSE OR $path == '') ? array() : explode(":",$path))));
		if(osc_server_linux()) $environment['LD_LIBRARY_PATH'] = ''; // XAMPP's libraries must not replace those of the system (see oscrt_robot_start())
		}
	return $environment;
	}

function ai_claude_candidates() {
	// Places where the installers of Claude Code put it, then the commands of the PATH. A path typed by the user comes first.
	global $ai_claude_path;
	$list = array();
	if(isset($ai_claude_path) AND $ai_claude_path <> '') {
		// The binary of the VS Code extension is in a folder named after its version, replaced at each update of the extension:
		// a path typed there is followed to the latest version installed (2026-12-01)
		if(preg_match("#^(.*[/\\\\]\.vscode[/\\\\]extensions[/\\\\])anthropic\.claude-code-[^/\\\\]+([/\\\\].+)$#",$ai_claude_path,$match)) {
			$found = glob(str_replace("\\","/",$match[1])."anthropic.claude-code-*".str_replace("\\","/",$match[2])) ?: array();
			usort($found,function($a,$b) { return version_compare(preg_replace("#.*claude-code-([0-9.]+).*#","$1",$b),preg_replace("#.*claude-code-([0-9.]+).*#","$1",$a)); });
			foreach($found as $p) $list[] = osc_server_windows() ? str_replace("/","\\",$p) : $p;
			}
		$list[] = $ai_claude_path;
		}
	$home = ai_home();
	if(osc_server_windows()) {
		if($home <> '') {
			$list[] = $home."\\.local\\bin\\claude.exe";
			$list[] = $home."\\AppData\\Roaming\\npm\\claude.cmd";
			}
		foreach(glob("C:/Users/*/.local/bin/claude.exe") ?: array() as $p) $list[] = str_replace("/","\\",$p);
		foreach(glob("C:/Users/*/AppData/Roaming/npm/claude.cmd") ?: array() as $p) $list[] = str_replace("/","\\",$p);
		$list[] = "claude";
		}
	else {
		if($home <> '') {
			$list[] = $home."/.local/bin/claude";
			$list[] = $home."/.claude/local/claude";
			$list[] = $home."/.npm-global/bin/claude";
			}
		foreach(array("/usr/local/bin/claude","/opt/homebrew/bin/claude") as $p) $list[] = $p;
		if(osc_server_linux()) foreach(glob("/home/*/.local/bin/claude") ?: array() as $p) $list[] = $p;
		$list[] = "claude";
		}
	return array_values(array_unique($list));
	}

function ai_claude_probe($path) {
	// Version of Claude Code at $path (a file, or a command of the PATH), or FALSE
	if(strpbrk($path,"/\\") !== FALSE AND !is_file($path)) return FALSE;
	$output = scrt_run(array($path,"--version"),20,ai_environment($path));
	if(preg_match("/([0-9]+\.[0-9]+\.[0-9]+)\s*\(Claude Code\)/",$output,$match)) return $match[1];
	return FALSE;
	}

function ai_claude_auth($path) {
	// Sign-in of Claude Code: 'yes', 'no' or 'unknown' (e.g. the web server can't read the user's credentials), with the plan if known
	$output = scrt_run(array($path,"auth","status"),20,ai_environment($path));
	$json = @json_decode(trim(substr($output,(int)strpos($output,"{"))),TRUE);
	if(!is_array($json) OR !isset($json['loggedIn'])) return array('state' => 'unknown','plan' => '','method' => '');
	// On MacOS the sign-in is kept in the Keychain, which the web server can't read: Claude Code then answers that it is not signed in
	// even when it is (checked with MAMP 2026-11-27). Its credentials file is used on Windows and Linux.
	if(!$json['loggedIn'] AND osc_server_mac()) return array('state' => 'unknown','plan' => '','method' => '');
	// On Linux, XAMPP's Apache runs as 'daemon': a Claude Code found in /home/USER is then asked with the home of 'daemon', whose answer says
	// nothing about the user's sign-in
	if(!$json['loggedIn'] AND ai_user_home($path) <> ai_home()) return array('state' => 'unknown','plan' => '','method' => '');
	return array('state' => $json['loggedIn'] ? 'yes' : 'no','plan' => (string)($json['subscriptionType'] ?? ''),'method' => (string)($json['authMethod'] ?? ''));
	}

function ai_agent_status($refresh = FALSE) {
	// State of the AI agent, remembered in temp_bolprocessor/ai_agent.json: 'found' (Claude Code), 'path', 'version', 'auth', 'plan',
	// 'method' (sign-in: "claude.ai" for a subscription, otherwise an API account billed per token; 2026-11-28), 'date',
	// 'manual' (Linux: the user says Claude Code works in a terminal). Looked for again when $refresh or after AI_AGENT_CHECK_DELAY.
	$file = ai_status_file();
	$saved = @json_decode((string)@file_get_contents($file),TRUE);
	// A path that no longer exists (e.g. the binary of a VS Code extension replaced by its update, 2026-12-01) is looked for again at once
	$gone = (is_array($saved) AND !empty($saved['found']) AND strpbrk((string)($saved['path'] ?? ''),"/\\") !== FALSE AND !is_file($saved['path']));
	if(!$refresh AND !$gone AND is_array($saved) AND isset($saved['date']) AND (time() - intval($saved['date'])) < AI_AGENT_CHECK_DELAY) return $saved;
	$status = array('found' => FALSE,'path' => '','version' => '','auth' => 'unknown','plan' => '','date' => time(),'manual' => FALSE);
	foreach(ai_claude_candidates() as $path) {
		$version = ai_claude_probe($path);
		if($version === FALSE) continue;
		$auth = ai_claude_auth($path);
		$status = array('found' => TRUE,'path' => $path,'version' => $version,'auth' => $auth['state'],'plan' => $auth['plan'],'method' => $auth['method'],'date' => time(),'manual' => FALSE);
		break;
		}
	if(!$status['found'] AND is_array($saved) AND !empty($saved['manual'])) $status['manual'] = TRUE; // Linux: kept until Claude Code is found
	@file_put_contents($file,json_encode($status));
	return $status;
	}

function ai_agent_ready() {
	// TRUE if Ask my AI agent can be offered: Claude Code was found (or declared working on Linux) and the package is installed. Reads only the saved state.
	if(!is_file(ai_agent_folder().DIRECTORY_SEPARATOR."CLAUDE.md")) return FALSE;
	$saved = @json_decode((string)@file_get_contents(ai_status_file()),TRUE);
	return (is_array($saved) AND (!empty($saved['found']) OR !empty($saved['manual'])));
	}

function ai_user_home($claude = '') {
	// Home folder of the user of Claude Code: that of the web server, except on Linux for a Claude Code found in /home/USER (XAMPP's Apache
	// runs as 'daemon'). $claude: its path, by default the one found.
	if(!osc_server_linux()) return ai_home();
	if($claude == '') {
		$saved = @json_decode((string)@file_get_contents(ai_status_file()),TRUE);
		$claude = is_array($saved) ? (string)($saved['path'] ?? '') : '';
		}
	if(preg_match("#^(/home/[^/]+)/#",$claude,$match)) return $match[1];
	return ai_home();
	}

function ai_model_name($model) {
	// "claude-opus-5-6" ➡ "Claude Opus 5.6" (a date at the end is dropped); an unknown form is returned unchanged
	$name = preg_replace("/(-20[0-9]{6}|\[[^\]]*\])+$/",'',$model);
	if(!preg_match("/^claude(-[a-z0-9]+)+$/",$name)) return $model;
	$name = preg_replace("/(?<=[0-9])-(?=[0-9])/",'.',$name);
	return ucwords(str_replace("-",' ',$name));
	}

function ai_model_used() {
	// 2026-12-30 Model of the latest answer of the agent: array('model','date'). It is read in the records that Claude Code keeps of the sessions
	// of the folder AI_Claude (~/.claude/projects/FOLDER/*.jsonl), since 'claude' has no command telling its model, which the user may change with /model.
	// Only the name of the model is taken. FALSE if there is no answer yet, NULL if the records can't be read (e.g. by 'daemon' on Linux).
	$home = ai_user_home();
	if($home == '') return NULL;
	$projects = $home.DIRECTORY_SEPARATOR.".claude".DIRECTORY_SEPARATOR."projects";
	if(!@is_readable($projects)) return (@is_dir($home) AND @is_readable($home) AND !@file_exists(dirname($projects))) ? FALSE : NULL;
	$files = array();
	foreach(array_unique(array(realpath(ai_agent_folder()) ?: ai_agent_folder(),ai_agent_folder())) as $folder) {
		// Claude Code names the folder of a project after its path, other characters than letters and digits being replaced with '-'
		$dir = $projects.DIRECTORY_SEPARATOR.preg_replace("/[^A-Za-z0-9]/u",'-',$folder);
		foreach((array)@scandir($dir) as $file) {
			if(is_string($file) AND str_ends_with($file,".jsonl")) $files[$dir.DIRECTORY_SEPARATOR.$file] = (int)@filemtime($dir.DIRECTORY_SEPARATOR.$file);
			}
		}
	arsort($files);
	foreach(array_slice($files,0,10,TRUE) as $file => $date) {
		$handle = @fopen($file,"rb");
		if($handle === FALSE) continue;
		$size = (int)@filesize($file);
		if($size > 2000000) fseek($handle,$size - 2000000); // the end is enough
		$lines = explode("\n",(string)stream_get_contents($handle));
		fclose($handle);
		for($i = count($lines) - 1; $i >= 0; $i--) {
			if(strpos($lines[$i],'"model"') === FALSE) continue;
			$record = @json_decode($lines[$i],TRUE);
			if(!is_array($record) OR ($record['type'] ?? '') <> "assistant" OR !empty($record['isSidechain'])) continue;
			$model = $record['message']['model'] ?? '';
			if(!is_string($model) OR $model == '' OR $model[0] == '<') continue; // "<synthetic>": message of Claude Code itself
			$time = strtotime((string)($record['timestamp'] ?? ''));
			return array('model' => $model,'date' => ($time === FALSE) ? $date : $time);
			}
		}
	return FALSE;
	}

function ai_model_html() {
	$used = ai_model_used();
	$change = "To see or change it, type <b>/model</b> in Claude Code.";
	if(is_array($used)) return "Model: <span class=\"green-text\" title=\"".htmlspecialchars($used['model'])."\"><b>".htmlspecialchars(ai_model_name($used['model']))."</b></span> (in its latest answer, ".date('Y-m-d',$used['date'])."). ".$change;
	if($used === FALSE) return "The model of Claude will be shown here after its first answer. ".$change;
	return "The Bol Processor can't read which model of Claude is used. ".$change;
	}

function ai_folder_trusted() {
	// TRUE if Claude Code trusts the folder AI_Claude (answer "Yes, I trust this folder" at its first start, recorded in ~/.claude.json for this
	// folder or a folder above it), FALSE if not, NULL if its configuration can't be read (e.g. by 'daemon' on Linux). Read only.
	$home = ai_user_home();
	if($home == '') return NULL;
	$config = @json_decode((string)@file_get_contents($home.DIRECTORY_SEPARATOR.".claude.json"),TRUE);
	if(!is_array($config)) return NULL;
	$normal = function($path) {
		$path = rtrim(str_replace("\\","/",$path),"/");
		return osc_server_windows() ? strtolower($path) : $path;
		};
	$folder = $normal(realpath(ai_agent_folder()) ?: ai_agent_folder());
	foreach((array)($config['projects'] ?? array()) as $path => $settings) {
		if(empty($settings['hasTrustDialogAccepted'])) continue;
		$path = $normal($path);
		if($path <> '' AND ($folder == $path OR strpos($folder,$path."/") === 0)) return TRUE;
		}
	return FALSE;
	}

function ai_install_command() {
	// Official installation command of Claude Code for the system of the browser (https://code.claude.com/docs/en/setup)
	if(windows_system()) return "irm https://claude.ai/install.ps1 | iex";
	return "curl -fsSL https://claude.ai/install.sh | bash";
	}

function ai_project_path($project) {
	// Path of a grammar or data project relative to the root ("ctests/-gr.Mozart"), checked, or ''
	// 2026-11-29 Also a time base, Csound or SuperCollider resource, sound-object prototype or tonality file (pages timebase.php, csound.php, supercollider.php, objects.php, tonality.php)
	// 2026-12-06 and a glossary (glossary.php)
	// 2026-12-07 and a script (script.php: +sc., .bpsc) or an interaction file (interaction.php: -in., .bpin)
	// 2026-12-22 and a Csound orchestra (csorchestra.php: .orc) or a file of SuperCollider SynthDefs (scsynthdef.php: .scd)
	// 2026-12-29 and a lights file (lights.php: -li.)
	$project = str_replace("\\","/",trim((string)$project));
	if($project == '' OR strpos($project,"..") !== FALSE OR $project[0] == "/") return '';
	if(!preg_match("/(^|\/)(-gr\.|-da\.|-tb\.|-cs\.|-sc\.|-so\.|-to\.|-gl\.|\+sc\.|-in\.|-li\.)[^\/]+$|\.(bpgr|bpda|bpso|bpcs|bptb|bpto|bpgl|bpsc|bpin|orc|scd)$/",$project)) return '';
	if(!is_file(ai_root().DIRECTORY_SEPARATOR.str_replace("/",DIRECTORY_SEPARATOR,$project))) return '';
	return $project;
	}

function ai_prompt($request,$project,$scale = '',$object = '',$instrument = '',$parameter = '') {
	// First message given to Claude Code, as typed by the user, followed by the project of the page (relative to AI_Claude)
	// and (2026-11-29, page scale.php) the scale of that tonality file
	$request = trim(preg_replace("/\s*\R\s*/"," ",(string)$request));
	if(mb_strlen($request) > AI_AGENT_MAX_REQUEST) $request = mb_substr($request,0,AI_AGENT_MAX_REQUEST);
	if($project <> '') {
		if($request == '') $request = "Read this project and wait for my request.";
		$request .= "  [Project: ../".$project."]";
		if($scale <> '') $request .= " [Scale: ".$scale."]";
		if($object <> '') $request .= " [Object: ".$object."]";
		if($instrument <> '') $request .= " [Instrument: ".$instrument."]";
		if($instrument <> '' AND $parameter <> '') $request .= " [Parameter: ".$parameter."]"; // 2026-12-22 csparameter.php
		}
	return $request;
	}

function ai_shell_quote($text) {
	// Single quotes for bash and zsh
	return "'".str_replace("'","'\\''",$text)."'";
	}

// The request comes after "--" (2026-11-27: "--add-dir" took it for a folder). No "--add-dir ..": it asked at every start whether to trust the root folder
// (2026-11-28); the folder ".." of "additionalDirectories" in AI_Claude/.claude/settings.json applies without asking once AI_Claude is trusted.
function ai_terminal_command($prompt) {
	// The command typed in a terminal (Linux, or when no terminal could be opened)
	$folder = ai_agent_folder();
	if(osc_server_windows()) {
		$status = ai_agent_status();
		$claude = ($status['found'] AND strpbrk($status['path'],"\\/") !== FALSE) ? "& '".str_replace("'","''",$status['path'])."'" : "claude";
		$command = "cd \"".$folder."\"; ".$claude." --settings '".str_replace("\"","\\\"",ai_locked_settings())."'";
		if($prompt <> '') $command .= " -- '".str_replace("'","''",str_replace("\"","\\\"",$prompt))."'";
		return $command;
		}
	// The installer puts Claude Code in ~/.local/bin, often not in the PATH (it says so): its full path, when found, or else the command of the PATH
	// or ~/.local/bin/claude (2026-11-28, Linux: "claude: command not found")
	$status = ai_agent_status();
	if($status['found'] AND strpbrk($status['path'],"/") !== FALSE) $claude = ai_shell_quote($status['path']);
	else $claude = "\"\$(command -v claude || echo \"\$HOME/.local/bin/claude\")\"";
	$command = "cd ".ai_shell_quote($folder)." && ".$claude." --settings ".ai_shell_quote(ai_locked_settings());
	if($prompt <> '') $command .= " -- ".ai_shell_quote($prompt);
	return $command;
	}

function ai_git_bash_candidates() {
	// 2026-12-30 Windows: places where Git for Windows puts bash.exe: its variable in Claude Code, the usual folders, the registry, then the PATH
	$list = array();
	$path = getenv("CLAUDE_CODE_GIT_BASH_PATH");
	if($path !== FALSE AND $path <> '') $list[] = $path;
	$folders = array();
	foreach(array("ProgramFiles","ProgramW6432","ProgramFiles(x86)") as $variable) {
		$folder = getenv($variable);
		if($folder !== FALSE AND $folder <> '') $folders[] = $folder."\\Git";
		}
	$folders[] = "C:\\Program Files\\Git";
	$home = ai_home();
	if($home <> '') $folders[] = $home."\\AppData\\Local\\Programs\\Git"; // Installed for one user
	foreach(array("HKLM\\Software\\GitForWindows","HKCU\\Software\\GitForWindows") as $key) {
		if(preg_match("/InstallPath\s+REG_SZ\s+(.+)/",scrt_run(array("reg","query",$key,"/v","InstallPath"),5),$match)) $folders[] = rtrim(trim($match[1]),"\\");
		}
	foreach(explode(";",(string)getenv("PATH")) as $folder) {
		$folder = rtrim(trim($folder," \""),"\\");
		if(preg_match("/^(.+)\\\\(cmd|bin)$/i",$folder,$match) AND is_file($folder."\\git.exe")) $folders[] = $match[1];
		}
	foreach(array_unique($folders) as $folder) $list[] = $folder."\\bin\\bash.exe";
	return $list;
	}

function ai_git_bash_missing() {
	// 2026-12-30 TRUE on Windows if the Bash of Git for Windows was not found. Claude Code then has only PowerShell, and the agent's scripts (bptest.sh, bpsettings.sh) can't run
	if(!osc_server_windows()) return FALSE;
	foreach(ai_git_bash_candidates() as $path) if(@is_file($path)) return FALSE;
	return TRUE;
	}

function ai_git_bash_html() {
	// 2026-12-30 Advice of ai_agent.php on Windows, '' if Git for Windows is installed or on other systems
	if(!ai_git_bash_missing()) return '';
	$html = "<p class=\"red-text\">⚠️ <b>Git for Windows</b> was not found. It is free, and recommended: the scripts with which the agent tests your projects need its <b>Bash</b>.</p>";
	$html .= "<p>Without it, the agent works with PowerShell only: its tests are limited, and it may ask for your permission more often.</p>";
	$html .= "<p>To install it, download it from <a class=\"linkdotted\" target=\"_blank\" href=\"https://git-scm.com/downloads/win\">git-scm.com</a> and keep the choices suggested by its installer. Then close the windows of Claude Code, and reload this page.</p>";
	return $html;
	}

function ai_sandbox_missing() {
	// 2026-12-01 Programs that Claude Code's sandbox needs on Linux (bubblewrap and socat) and that are not installed; none on MacOS (Seatbelt is part of the system)
	if(!osc_server_linux()) return array();
	$missing = array();
	foreach(array("bwrap" => "bubblewrap","socat" => "socat") as $program => $package) {
		$found = FALSE;
		foreach(array("/usr/bin","/usr/local/bin","/bin") as $folder) if(is_file($folder."/".$program)) $found = TRUE;
		if(!$found) $missing[] = $package;
		}
	return $missing;
	}

function ai_sandbox_error() {
	// 2026-12-30 Linux: bubblewrap and socat may be installed and the sandbox still not work: Ubuntu 23.10 or later (and systems based on it) forbids
	// unprivileged user namespaces to programs without an AppArmor profile ("bwrap: loopback: Failed RTM_NEWADDR: Operation not permitted", Linux Lite 7).
	// Runs bubblewrap as the sandbox does, with a network of its own. Returns its error message, '' if it works, if it is not installed or on other systems.
	static $error = NULL;
	if($error !== NULL) return $error;
	$error = '';
	if(!osc_server_linux() OR count(ai_sandbox_missing()) > 0) return $error;
	// Without the libraries of XAMPP (LD_LIBRARY_PATH)
	$output = trim(scrt_run(array(ai_bwrap_path(),"--unshare-net","--ro-bind","/","/","echo","BP_SANDBOX_OK"),5,array("LD_LIBRARY_PATH" => NULL)));
	if(strpos($output,"BP_SANDBOX_OK") === FALSE) $error = ($output <> '') ? $output : "bwrap: no answer";
	return $error;
	}

function ai_bwrap_path() {
	foreach(array("/usr/bin","/usr/local/bin","/bin") as $folder) if(is_file($folder."/bwrap")) return $folder."/bwrap";
	return "/usr/bin/bwrap";
	}

function ai_sandbox_error_html() {
	// 2026-12-30 Warning and remedy when bubblewrap is installed and can't work, '' otherwise (sections "Privacy" and request box of ai_agent.php)
	$error = ai_sandbox_error();
	if($error == '') return '';
	$html = "<p class=\"red-text\">⚠️ The sandbox can't work on this computer, although ‘bubblewrap’ and ‘socat’ are installed. Claude Code may refuse to start, or fail to run its commands.</p>";
	if(trim((string)@file_get_contents("/proc/sys/kernel/apparmor_restrict_unprivileged_userns")) === "1") {
		// One line, so that it can be pasted in any terminal. The profile changes nothing but the permission to create namespaces, for bubblewrap only
		$command = "printf '%s\\n' 'abi <abi/4.0>,' 'include <tunables/global>' 'profile bwrap ".ai_bwrap_path()." flags=(unconfined) {' '  userns,' '  include if exists <local/bwrap>' '}' | sudo tee /etc/apparmor.d/bwrap > /dev/null && sudo apparmor_parser -r /etc/apparmor.d/bwrap";
		$html .= "<p>Your system (Ubuntu, or based on it) blocks it as a precaution. To allow it for ‘bubblewrap’ only, paste this command in a terminal, then reload this page:<br />".oscrt_command_html($command)."</p>";
		$html .= "<p><small>Any program of this computer can then use ‘bubblewrap’ to create isolated environments; other programs stay blocked. See <a class=\"linkdotted\" target=\"_blank\" href=\"".AI_AGENT_PAGE."#sandbox-on-ubuntu\">The sandbox on Ubuntu</a>.</small></p>";
		}
	$html .= "<p><small>Message of ‘bubblewrap’: <span style=\"font-family:monospace;\">".htmlspecialchars($error)."</span></small></p>";
	return $html;
	}

function ai_locked_settings() {
	// 2026-12-01 Privacy settings given on the command line (--settings), which take precedence over the files of AI_Claude/.claude, which the agent may ask to change:
	// no reading outside the working folders (AI_Claude and the bolprocessor folder), no connectors of the claude.ai account (mail, calendar, drive...),
	// and on MacOS and Linux the sandbox of shell commands, without retry outside it. failIfUnavailable makes Claude Code quit rather than run without
	// the sandbox, when the sandbox can work: always on MacOS, on Linux if bubblewrap and socat are installed. Native Windows has no sandbox:
	// 2026-12-30 there, it must be turned off explicitly, because the package's settings.json turns it on with allowUnsandboxedCommands = false, and Claude Code
	// then refuses every command of its PowerShell tool (its only shell without Git for Windows): "Strict sandbox mode is on..."
	// The bolprocessor folder is given by its absolute path: with the read block, the ".." of additionalDirectories in the package's settings.json
	// is not counted as a working folder (the agent could read only AI_Claude; checked 2026-12-01)
	$settings = array('disableClaudeAiConnectors' => TRUE,'permissions' => array('additionalDirectories' => array(ai_root()),'blockReadsOutsideWorkingDirectories' => TRUE));
	if(!osc_server_windows()) {
		$settings['sandbox'] = array('enabled' => TRUE,'allowUnsandboxedCommands' => FALSE);
		if(count(ai_sandbox_missing()) == 0) $settings['sandbox']['failIfUnavailable'] = TRUE;
		}
	else $settings['sandbox'] = array('enabled' => FALSE,'allowUnsandboxedCommands' => TRUE);
	return json_encode($settings,JSON_UNESCAPED_SLASHES);
	}

function ai_privacy_html() {
	// 2026-12-01 What the agent can read, and how to protect private data (section of ai_agent.php)
	$folder = htmlspecialchars(basename(ai_root())); // "www" in the standalone applications, "bolprocessor" with MAMP or XAMPP
	$html = "<p>The agent works in the folder ‘".$folder."’. The Bol Processor starts it with settings that keep it there:</p><ul>";
	$html .= "<li>it may not read files outside this folder: your mail, documents, contacts and the data of other programs stay out of its reach;</li>";
	$html .= "<li>the connectors of your claude.ai account (Gmail, Google Calendar, Google Drive...) are not loaded;</li>";
	if(osc_server_windows()) {
		$html .= "</ul><p class=\"red-text\">⚠️ On Windows, Claude Code has no <b>sandbox</b>: these rules are checked by Claude Code itself, and a program run by the agent (Python, the console...) could still open other files of your account. If your computer holds data that must stay private, run the agent in a <b>separate Windows account</b> that has no access to your files, or in WSL2, where the sandbox works.</p>";
		}
	else {
		$html .= "<li>the commands it runs (the console, Python, shell tools) are enclosed in a <b>sandbox</b> of the operating system: they can't read your private folders or send data to other sites than bolprocessor.org (and those of Python packages when you install the audio tools), even if the agent tried.</li></ul>";
		$missing = ai_sandbox_missing();
		if(count($missing) > 0) $html .= "<p class=\"red-text\">⚠️ The sandbox needs ".implode(" and ",$missing).", which ".(count($missing) > 1 ? "are" : "is")." not installed. Without ".(count($missing) > 1 ? "them" : "it").", commands run without the sandbox. Install ".(count($missing) > 1 ? "them" : "it")." with:<br />".oscrt_command_html("sudo apt install ".implode(" ",$missing))."<small>(Fedora: <span style=\"font-family:monospace;\">sudo dnf install ".implode(" ",$missing)."</span>)</small></p>";
		else $html .= ai_sandbox_error_html(); // 2026-12-30
		}
	$html .= "<p>If the agent asks for your permission to read a file outside the folder, <b>answer No</b> unless you want it to read that file. Don't type <b>/add-dir</b> for your home folder or a folder holding private data, even if Claude Code suggests it: that folder would be open to the agent until the end of the session. To give it a document, copy the document into the folder ‘".$folder."’ (e.g. in ‘ctests’).</p>";
	$html .= "<p><small>For complete isolation, run the Bol Processor and Claude Code in a separate user account of your computer, or in a virtual machine. See <a class=\"linkdotted\" target=\"_blank\" href=\"".AI_AGENT_PAGE."#privacy\">Privacy</a>.</small></p>";
	return $html;
	}

function ai_cleanup() {
	// Scripts and requests of former sessions (more than a day old)
	foreach(glob(ai_temp_dir().DIRECTORY_SEPARATOR."ask_*") ?: array() as $file)
		if(time() - (int)@filemtime($file) > 86400) @unlink($file);
	}

function ai_open_terminal($prompt,&$message) {
	// Open a terminal running Claude Code in AI_Claude with the first message $prompt ('' for none, e.g. to sign in). Returns TRUE if done.
	// The message is read from a UTF-8 file by the script, so that it needs no quoting.
	$status = ai_agent_status();
	$folder = ai_agent_folder();
	if(!is_dir($folder)) {
		$message = "The folder ‘".AI_AGENT_FOLDER."’ was not found: install the latest version of the interface";
		return FALSE;
		}
	if(osc_server_linux() OR !$status['found']) {
		$message = "Open a terminal, paste this command (button Copy) and press Return:<br />".oscrt_command_html(ai_terminal_command($prompt))."<br />The agent answers in the terminal.";
		return FALSE;
		}
	ai_cleanup();
	$script = ai_write_script($status['path'],$prompt,$message);
	if($script === FALSE) return FALSE;
	$output = array();
	$result = 1;
	if(osc_server_windows()) {
		// The command starting the window is given encoded (UTF-16LE, base64), so that no quoting of paths is needed on the command line
		$q = function($text) { return "'".str_replace("'","''",$text)."'"; };
		$start = "Start-Process powershell -ArgumentList ('-NoExit -NoProfile -ExecutionPolicy Bypass -File \"' + ".$q($script)." + '\"') -WorkingDirectory ".$q($folder);
		$encoded = base64_encode(mb_convert_encoding($start,"UTF-16LE","UTF-8"));
		exec("powershell -NoProfile -EncodedCommand ".$encoded." 2>&1",$output,$result);
		}
	// MacOS: a ".command" script opened in Terminal by LaunchServices ('open'), which needs no permission to control Terminal (osascript would)
	else exec("open -a Terminal ".escapeshellarg($script)." 2>&1",$output,$result);
	if($result <> 0) {
		$message = "The terminal window could not be opened. Open a terminal yourself, paste this command (button Copy) and press Return:<br />".oscrt_command_html(ai_terminal_command($prompt));
		$message .= "<details style=\"font-size:small; color:gray;\"><summary style=\"cursor:pointer;\">Technical details</summary>".htmlspecialchars(trim(implode(" ",$output)))."</details>";
		return FALSE;
		}
	$window = osc_server_windows() ? "PowerShell" : "Terminal";
	if($prompt == '') $message = "<b>Claude Code has opened in a new ".$window." window</b> (it may be behind this one). Follow the steps listed below in that window, then come back here and click CHECK AGAIN.";
	else $message = ai_terminal_help($window);
	$message .= "<details style=\"font-size:small;\"><summary style=\"cursor:pointer;\">No window appeared?</summary>Open a terminal yourself, paste this command (button Copy) and press Return:<br />".oscrt_command_html(ai_terminal_command($prompt))."</details>";
	return TRUE;
	}

function ai_write_script($claude,$prompt,&$message) {
	// Script run in the terminal: Claude Code ($claude) in AI_Claude with the first message $prompt, read from a UTF-8 file so that it needs no quoting.
	// Returns its path (".command" on MacOS, ".ps1" on Windows), or FALSE.
	$folder = ai_agent_folder();
	$id = "ask_".date("Ymd_His")."_".mt_rand(1000,9999);
	$temp = ai_temp_dir();
	$request_file = $temp.DIRECTORY_SEPARATOR.$id.".txt";
	if(@file_put_contents($request_file,$prompt) === FALSE) {
		$message = "Could not write in ‘temp_bolprocessor’";
		return FALSE;
		}
	if(osc_server_windows()) {
		// PowerShell window (-NoExit: it stays open when Claude Code ends). Windows PowerShell 5.1 and PowerShell 7.0-7.2 pass arguments to programs
		// the legacy way, which removes the double quotes inside an argument unless they are escaped with a backslash.
		$script = $temp.DIRECTORY_SEPARATOR.$id.".ps1";
		$q = function($text) { return "'".str_replace("'","''",$text)."'"; };
		$template = <<<'PS1'
$host.UI.RawUI.WindowTitle = 'Bol Processor - AI agent (Claude Code)'
try {
	$ui = $host.UI.RawUI
	$max = $ui.MaxPhysicalWindowSize
	$buffer = $ui.BufferSize
	if($buffer.Width -lt COLUMNS) { $buffer.Width = COLUMNS; $ui.BufferSize = $buffer }
	$size = $ui.WindowSize
	$size.Width = [Math]::Min(COLUMNS,$max.Width)
	$size.Height = [Math]::Min(ROWS,$max.Height)
	$ui.WindowSize = $size
	} catch {}
Set-Location -LiteralPath FOLDER
Write-Host ''
Write-Host ' Bol Processor - AI agent (Claude Code)' -ForegroundColor Cyan
Write-Host ' - Click in this window before typing.' -ForegroundColor Cyan
Write-Host ' - To answer a question of Claude Code: choose with the arrow keys (up, down), then press Enter.' -ForegroundColor Cyan
Write-Host ' - The first time, it asks whether you trust this folder: press the down arrow to choose "Yes, I trust this folder", then Enter.' -ForegroundColor Cyan
Write-Host ' - When you have finished, type /exit and press Enter, then reload the page of the project in the browser.' -ForegroundColor Cyan
Write-Host ''
$prompt = [System.IO.File]::ReadAllText(REQUEST,[System.Text.Encoding]::UTF8)
$claude = CLAUDE
$settings = SETTINGS
if(($PSNativeCommandArgumentPassing -eq $null) -or ($PSNativeCommandArgumentPassing -eq 'Legacy') -or ($claude -like '*.cmd')) {
	$prompt = $prompt -replace '(\\*)"','$1$1\"'
	$settings = $settings -replace '(\\*)"','$1$1\"'
	}
if($prompt -ne '') { & $claude --settings $settings -- $prompt } else { & $claude --settings $settings }
PS1;
		$text = str_replace(array("FOLDER","REQUEST","CLAUDE","SETTINGS","COLUMNS","ROWS"),array($q($folder),$q($request_file),$q($claude),$q(ai_locked_settings()),AI_TERMINAL_COLUMNS,AI_TERMINAL_ROWS),$template);
		// UTF-8 with a byte order mark, so that Windows PowerShell 5.1 reads paths with accents correctly
		if(@file_put_contents($script,"\xEF\xBB\xBF".str_replace("\n","\r\n",$text)."\r\n") === FALSE) {
			$message = "Could not write in ‘temp_bolprocessor’";
			return FALSE;
			}
		return $script;
		}
	else {
		$script = $temp.DIRECTORY_SEPARATOR.$id.".command";
		$lines = array("#!/bin/bash");
		// No environment is set: Terminal gives that of the user, which the commands run by Claude Code need (the web server's PATH is minimal)
		$lines[] = "cd ".ai_shell_quote($folder)." || exit 1";
		// Larger text (font size of this window only, found by its tty; nothing happens if MacOS refuses) and a larger window (escape sequence)
		$lines[] = "osascript -e 'set myTTY to \"'\"$(tty)\"'\"' -e 'tell application \"Terminal\"' -e 'repeat with w in windows' -e 'repeat with t in tabs of w' -e 'if tty of t is myTTY then set font size of t to ".AI_TERMINAL_FONT_SIZE."' -e 'end repeat' -e 'end repeat' -e 'end tell' > /dev/null 2>&1";
		$lines[] = "printf '\\033[8;".AI_TERMINAL_ROWS.";".AI_TERMINAL_COLUMNS."t'";
		$lines[] = "clear";
		$lines[] = "printf '\\033]0;Bol Processor - AI agent (Claude Code)\\007'";
		$lines[] = "printf '\\n\\033[36m Bol Processor - AI agent (Claude Code)\\n - To answer a question of Claude Code: choose with the arrow keys (up, down), then press Return.\\n - The first time, it may ask whether you trust this folder: press the down arrow to choose \"Yes, I trust this folder\", then Return.\\n - When you have finished, type /exit and press Return, then reload the page of the project in the browser.\\033[0m\\n\\n'";
		$lines[] = "prompt=$(cat ".ai_shell_quote($request_file).")";
		$claude_command = ai_shell_quote($claude)." --settings ".ai_shell_quote(ai_locked_settings());
		$lines[] = "if [ -n \"\$prompt\" ]; then ".$claude_command." -- \"\$prompt\"; else ".$claude_command."; fi";
		if(@file_put_contents($script,implode("\n",$lines)."\n") === FALSE) {
			$message = "Could not write in ‘temp_bolprocessor’";
			return FALSE;
			}
		@chmod($script,0755);
		return $script;
		}
	}

function ai_terminal_help($window) {
	// What to do in the terminal window, for musicians
	$help = "<b>The agent is working in a new ".$window." window.</b> Look at that window (it may be behind this one):<ul>";
	if(osc_server_windows()) $help .= "<li><b>click in that window</b> before typing: Windows may open it without the keyboard;</li>";
	$help .= "<li>the agent writes its answers and what it is doing there; when it has finished, <b>scroll up</b> in that window to read its whole answer;</li>";
	$help .= "<li>to enlarge or reduce the text: ".(osc_server_windows() ? "<b>Ctrl</b> and the mouse wheel" : "<b>⌘ +</b> and <b>⌘ −</b>").";</li>";
	$help .= "<li>when it asks a question or for your permission, choose the answer with the <b>arrow keys</b> (↑ ↓) and press ".(osc_server_windows() ? "Enter" : "Return")."; to a question in words, type your answer;</li>";
	$help .= "<li>you can go on asking there, in your own words;</li>";
	$help .= "<li>when you have finished, type <b>/exit</b> and press Return, then close the window.</li></ul>";
	$help .= "Then <b>reload the page</b> in the browser by clicking REFRESH THIS PAGE to see and play the changes. Reload it <i>before</i> clicking its SAVE button, otherwise SAVE would put back the former version.";
	$help .= "<br /><small>Lines such as offers of Anthropic or messages about settings at the top of the window come from Claude Code itself: ignore them.</small>";
	return $help;
	}

function ai_folder_has_projects() {
	// TRUE if the folder AI_Claude holds projects (files of the Bol Processor, or folders), not only the knowledge package of the agent
	foreach(scandir(ai_agent_folder()) ?: array() as $name) {
		if($name[0] == "." OR $name == "CLAUDE.md" OR $name == "CLAUDE.local.md" OR $name == "my_changes") continue;
		return TRUE;
		}
	return FALSE;
	}

function ai_agent_active() {
	// 2026-12-01 FALSE if the user deactivated the agent (DEACTIVATE on ai_agent.php). Kept in _settings.php, which updates don't replace
	global $ai_agent_inactive;
	return !(isset($ai_agent_inactive) AND $ai_agent_inactive == "1");
	}

function ai_agent_set_active($active) {
	// 2026-12-01 Deactivate or reactivate the agent: only the buttons Ask my AI agent change, nothing is uninstalled
	global $ai_agent_inactive;
	$ai_agent_inactive = $active ? "0" : "1";
	save_settings("ai_agent_inactive",$ai_agent_inactive);
	return;
	}

function ai_button_html($link,$onclick_check,$title) {
	// 2026-12-01 Ask my AI agent (active), or the same button in grey with Reactivate at its right (inactive). Both are written, one of them hidden,
	// so that ai_update_opener() can switch them in the page that opened ai_agent.php
	$active = ai_agent_active();
	$html = "<div style=\"float:right; clear:right; padding:6px; background-color:transparent;\">";
	$html .= "<span class=\"ai-agent-active\"".($active ? '' : " style=\"display:none;\"")."><button class=\"edit big\" title=\"".$title."\" onclick=\"".$onclick_check."window.open('".$link."','ai_agent','width=700,height=600,left=150'); return false;\">🤖 Ask my AI agent</button></span>";
	$html .= "<span class=\"ai-agent-inactive\"".($active ? " style=\"display:none;\"" : '')."><button class=\"big\" disabled title=\"The AI agent is deactivated\" style=\"color:#888; background-color:#ccc; border-radius:0.5em; cursor:not-allowed;\">🤖 Ask my AI agent</button> ";
	$html .= "<button class=\"edit big\" title=\"Reactivate the AI agent\" onclick=\"window.open('".$link."&reactivate=1','ai_agent','width=700,height=600,left=150'); return false;\">Reactivate</button></span>";
	$html .= "</div>";
	return $html;
	}

function ai_update_opener($active) {
	// 2026-12-01 After a deactivation or reactivation, switch the buttons of the page that opened this window (no reload, which could lose unsaved changes)
	echo "<script>try { if(window.opener && !window.opener.closed) { var d = window.opener.document; d.querySelectorAll('.ai-agent-active').forEach(function(e) { e.style.display = '".($active ? '' : "none")."'; }); d.querySelectorAll('.ai-agent-inactive').forEach(function(e) { e.style.display = '".($active ? "none" : '')."'; }); } } catch(e) {}</script>";
	return;
	}

function ai_ask_button($file,$check_saved = TRUE,$item = '',$item_kind = "scale",$parameter = '') {
	// 2026-12-22 $parameter: a parameter of the instrument $item (page csparameter.php)
	// Ask my AI agent button of a grammar, data, time base, Csound or SuperCollider resource, sound-object prototype, glossary, script or interaction page ($file relative to the root, as in the URL of the page), shown once the agent is ready
	$project = ai_project_path(str_replace(SLASH,"/",$file));
	if($project == '') return;
	if(!ai_agent_ready()) {
		if(!ai_is_grammar_or_data($project) OR !ai_invitation_wanted()) return;
		ai_agent_status(); // 2026-12-26 Looks for Claude Code if this was not done in the last day (e.g. home page not visited yet)
		if(!ai_agent_ready()) {
			echo ai_invitation_html();
			return;
			}
		}
	$link = "ai_agent.php?ask=".urlencode($project).($item <> '' ? "&".(in_array($item_kind,array("object","instrument")) ? $item_kind : "scale")."=".urlencode($item) : '').(($item <> '' && $item_kind == "instrument" && $parameter <> '') ? "&parameter=".urlencode($parameter) : ''); // 2026-11-29 $item: the scale of page scale.php, or the object of prototype.php
	// Called just before the title: floats at the right, below the box of the logo and PANIC! (clear), aligned with the box of Csound below
	echo ai_button_html($link,($check_saved ? "if(checksaved()) " : ''),"Ask the AI agent (Claude Code) to change or explain this file");
	return;
	}

function ai_is_grammar_or_data($project) {
	// 2026-12-26 TRUE if $project (path from the root) is a grammar or data project
	return (preg_match("/^-(gr|da)\.|\.(bpgr|bpda)$/",basename($project)) == 1);
	}

function ai_invitation_wanted() {
	// 2026-12-26 FALSE if the package is missing, the agent was deactivated, or the user clicked "Don't show this again" ($ai_agent_no_invitation in _settings.php)
	global $ai_agent_no_invitation;
	if(!is_file(ai_agent_folder().DIRECTORY_SEPARATOR."CLAUDE.md") OR !ai_agent_active()) return FALSE;
	return !(isset($ai_agent_no_invitation) AND $ai_agent_no_invitation == "1");
	}

function ai_invitation_html() {
	// 2026-12-26 Grammar and data pages, at the place of Ask my AI agent when Claude Code was not found: opens the installation page
	$html = "<div id=\"ai_invitation\" style=\"float:right; clear:right; padding:6px; background-color:transparent; text-align:right;\">";
	$html .= "<button class=\"edit\" title=\"An AI agent can create, explain and improve your projects\" onclick=\"window.open('ai_agent.php','ai_agent','width=700,height=650,left=150'); return false;\">🤖 Install an AI agent</button><br />";
	$html .= "<small><a class=\"linkdotted\" href=\"#\" title=\"INSTALL AI AGENT remains on the home page\" onclick=\"fetch('ai_agent.php',{method:'POST',body:new URLSearchParams({action:'no_invitation'})}); document.getElementById('ai_invitation').style.display = 'none'; return false;\">Don't show this again</a></small>";
	$html .= "</div>";
	return $html;
	}

function ai_home_button() {
	// 2026-11-29 Ask my AI agent of the home page, for a request about no project in particular (e.g. a new piece), shown once the agent is ready.
	// Called just after display_console_state(): floats at the right, below its box, as on grammar and data pages
	if(!is_dir(ai_agent_folder()) OR !ai_agent_ready()) return;
	echo ai_button_html("ai_agent.php?ask=none",'',"Ask the AI agent (Claude Code), e.g. to compose a new piece. To change or explain a project, use the same button on its page");
	return;
	}

function ai_home_box() {
	// Home page: link to the page of the website and INSTALL AI AGENT (or the state of the agent once it is installed)
	echo "<p>🤖 <a class=\"linkdotted\" target=\"_blank\" href=\"".AI_AGENT_PAGE."\">An AI agent for the Bol Processor</a>";
	if(!is_dir(ai_agent_folder())) {
		echo " (the folder ‘".AI_AGENT_FOLDER."’ is missing: install the latest version of the interface)</p>";
		return;
		}
	$status = ai_agent_status();
	if($status['found'] OR $status['manual']) {
		echo "&nbsp;<button class=\"edit\" title=\"Claude Code ".htmlspecialchars($status['version'])."\" onclick=\"window.open('ai_agent.php','ai_agent','width=700,height=650,left=150'); return false;\">SET UP</button> ".format_doc_link('ai-agent');
		}
	else echo "&nbsp;<button class=\"save big\" onclick=\"window.open('ai_agent.php','ai_agent','width=700,height=650,left=150'); return false;\">INSTALL AI AGENT</button>";
	echo "</p>";
	return;
	}
?>
