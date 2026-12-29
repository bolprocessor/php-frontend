<?php
// Used by data.php (MINIMISE, imports of MIDI files, AI training sets) and produce.php (setting "Write notes as played")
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

function minimise_output_file($file,$options) {
	// 2026-12-29 Setting "Write notes as played" of a grammar (produce.php): minimises each item of the score written by the console.
	// Items that can't be read (sound-objects...) or minimised in time are left as they are.
	$result = array('nbre' => 0, 'error' => '');
	$content = @file_get_contents($file);
	if($content === FALSE OR trim($content) == '') return $result;
	$items = $errors = array();
	$time_end = time() + 60;
	foreach(preg_split("/\n[ \t]*\n\s*/u",trim(str_replace("\r",'',$content))) as $item) {
		if(time() > $time_end) {
			$errors["it would take too long"] = TRUE;
			$items[] = $item;
			continue;
			}
		$minimise_item = minimise_item($item,FALSE,$options);
		if($minimise_item['error'] <> '') $errors[$minimise_item['error']] = TRUE;
		$result['nbre'] += $minimise_item['nbre'];
		$items[] = $minimise_item['skip'] ? $item : $minimise_item['line'];
		}
	if($result['nbre'] > 0) file_put_contents($file,implode("\n\n",$items)."\n");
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
				$expression = minimise_group_beats(array_pop($stack));
				$stack[$depth - 1]['fields'][count($stack[$depth - 1]['fields']) - 1][] = array("expression",$i,$end,$expression);
				}
			else {
				$separator = ($match[0] == ',') ? ',' : '.';
				$stack[$depth]['separators'][] = $separator;
				if($stack[$depth]['separator'] <> ',') $stack[$depth]['separator'] = $separator;
				$stack[$depth]['fields'][] = array();
				}
			}
		unset($tokens);
		}
	if(count($stack) > 1) throw new Exception("‘{’ without ‘}’");
	return minimise_group_beats($stack[0]);
	}

function minimise_group_beats($expression) {
	// 2026-12-29 ',' and '.' in the same expression, e.g. {A . B, C D}: beats belong to their field, as in {{A . B}, C D}
	$separators = $expression['separators'] ?? array();
	unset($expression['separators']);
	if($expression['separator'] <> ',' OR !in_array('.',$separators)) return $expression;
	$fields = array(); $beats = array($expression['fields'][0]);
	$separators[] = ','; // End of the last field
	foreach($separators as $i => $separator) {
		if($separator == ',') {
			$fields[] = count($beats) == 1 ? $beats[0] : array(array("expression",0,0,array('fields' => $beats, 'separator' => '.')));
			$beats = array();
			}
		if(isset($expression['fields'][$i + 1])) $beats[] = $expression['fields'][$i + 1];
		}
	$expression['fields'] = $fields;
	return $expression;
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
