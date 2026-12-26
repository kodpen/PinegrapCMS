<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The parts of the Workspace a screen outside it loads for one question
 * (includes/workspace/parts.php): every function and constant a part's doors
 * reach inside the module is in a file the part loads, the part loads on its
 * own, and its callers ask for nothing but its doors.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The names a PHP file declares and what each function of it names: calls,
// constants and strings that could be a callback. '' holds the code outside
// functions, methods count to the code around their class. array(declared name
// => true, function => array(name => whether it is called)).
function workspace_parts_test_read($path)
{
	$tokens = array_values(array_filter(token_get_all((string) file_get_contents($path)), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$declared = array();
	$named = array();
	$function = '';
	$pending = null;
	$depth = 0;
	$ends = -1;
	$class = -1;

	foreach ($tokens as $at => $token) {
		if (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
			if (($pending !== null) && ($token === '{')) {
				$function = $pending;
				$pending = null;
				$ends = $depth;
			}

			$depth++;
			continue;
		}

		if ($token === '}') {
			$depth--;
			$function = ($depth === $ends) ? '' : $function;
			$ends = ($depth === $ends) ? -1 : $ends;
			$class = ($depth === $class) ? -1 : $class;
			continue;
		}

		if (!is_array($token)) {
			continue;
		}

		$own = ($pending !== null) ? $pending : $function;

		$before = $tokens[$at - 1] ?? null;
		$member = is_array($before) && in_array($before[0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW), true);

		if (($token[0] === T_CLASS) && !$member && ($own === '')) {
			$class = $depth;
		} elseif (($token[0] === T_FUNCTION) && ($own === '') && ($class === -1)) {
			$name = $tokens[$at + 1] === '&' ? $tokens[$at + 2] : $tokens[$at + 1];

			if (is_array($name) && ($name[0] === T_STRING)) {
				$pending = strtolower($name[1]);
				$declared[$pending] = true;
			}
		} elseif (($token[0] === T_STRING) && !$member && !(is_array($before) && ($before[0] === T_FUNCTION))) {
			$name = strtolower($token[1]);

			if (($name === 'define') && ($own === '') && is_array($tokens[$at + 2] ?? null)) {
				$declared[strtolower(trim($tokens[$at + 2][1], '\'"'))] = true;
			}

			$named[$own][$name] = (($tokens[$at + 1] ?? null) === '(') || !empty($named[$own][$name]);
		} elseif ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
			$before = $tokens[$at - 2] ?? null;

			// pg_schema_has('ws_messages', ...) names a table, not a function.
			if (!is_array($before) || (strtolower($before[1]) !== 'pg_schema_has')) {
				$named[$own] = ($named[$own] ?? array()) + array(strtolower(substr($token[1], 1, -1)) => false);
			}
		}
	}

	return array($declared, $named);
}

// In a process of its own: the module's files after functions.php, those a
// part loads, and the doors that are not there.
function workspace_parts_test_loaded($part)
{
	$code = 'error_reporting(-1); ini_set("display_errors", "1"); define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("ECOMMERCE", true); require PG_FUNCTIONS_DIR . "/functions.php"; $before = get_included_files(); require PG_FUNCTIONS_DIR . "/includes/workspace/parts.php"; '
		. (($part === '') ? 'require PG_FUNCTIONS_DIR . "/includes/workspace/bootstrap.php"; $missing = array();'
			: 'ws_part(' . var_export($part, true) . '); $missing = array_values(array_filter(ws_parts()[' . var_export($part, true) . ']["doors"], function ($door) { return !function_exists($door); }));')
		. ' echo json_encode(array("files" => array_values(array_diff(get_included_files(), $before)), "missing" => $missing));';
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=1G -r ' . escapeshellarg($code) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);

	pg_assert_true(is_array($answer), (($part === '') ? 'the module' : $part) . ' loads on its own: ' . substr(implode(' ', $lines), 0, 300));

	return is_array($answer) ? $answer : array('files' => array(), 'missing' => array());
}

function test_workspace_parts_hold_everything_their_doors_reach()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/parts.php');

	$home = array();
	$named = array();

	// Some files only a part loads (job_looks.php).
	$own = array();

	foreach (ws_parts() as $lists) {
		foreach ($lists['files'] as $file) {
			$own[] = PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php';
		}
	}

	foreach (array_unique(array_merge(workspace_parts_test_loaded('')['files'], $own)) as $path) {
		list($declared, $names) = workspace_parts_test_read($path);
		unset($names['']);
		$home += array_fill_keys(array_keys($declared), $path);
		$named += $names;
	}

	pg_assert_true(count($named) > 4000, 'the module\'s functions are read');

	foreach (ws_parts() as $part => $lists) {
		$loaded = workspace_parts_test_loaded($part);
		$have = array_flip($loaded['files']);
		$missing = array();
		$from = array_fill_keys($lists['doors'], '');
		$next = $lists['doors'];

		pg_assert_same(array(), $loaded['missing'], $part . ': its doors are there');

		while ($next) {
			$function = array_pop($next);

			foreach (array_keys($named[$function] ?? array()) as $name) {
				if (!isset($home[$name]) || isset($from[$name])) {
					continue;
				}

				$from[$name] = $function;
				$next[] = $name;

				if (!isset($have[$home[$name]])) {
					$missing[basename($home[$name], '.php')] = $name . '() from ' . $function . '()';
				}
			}
		}

		pg_assert_same(array(), $missing, $part . ': add these files to its list in includes/workspace/parts.php');
	}
}

function test_workspace_parts_are_asked_for_their_doors_only()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/parts.php');

	// Every caller, with the functions that run on the part; '' is the file's
	// own code, null all of the file.
	$callers = array(
		array('library', 'view_folders.php', array('')),
		array('dashboard', 'includes/dashboard/brief.php', null),
		array('dashboard', 'includes/dashboard/v2/figures.php', null),
		array('dashboard', 'includes/dashboard/v2/page_greeting.php', null),
		array('dashboard', 'includes/dashboard/v2/cards.php', null),
		array('dashboard', 'includes/dashboard/widgets.php', array('pg_dashboard_workspace_rights')),
		array('dashboard', 'welcome.php', array('')),
		array('flows_card', 'includes/dashboard/v2/cards/flows.php', null),
		array('connections', 'includes/fn/connections_screen.php', null),
		array('connections', 'includes/fn/connections_registry.php', null),
		array('assistant', 'includes/translate/engine_ai.php', array('pg_ai_state_read')),
		array('assistant', 'includes/translate/claude.php', array('pg_tr_claude_state_read')),
		array('assistant', 'includes/fn/ai_write.php', array('pg_ai_write_boot', 'pg_ai_write_pinegrap_problem')),
		array('member', 'includes/fn/ai_write.php', array('pg_ai_write_ws_member')),
	);
	$parts = ws_parts();

	foreach ($callers as $caller) {
		list(, $named) = workspace_parts_test_read(PG_FUNCTIONS_DIR . '/' . $caller[1]);
		$others = array();

		foreach ($named as $function => $names) {
			if (($caller[2] !== null) && !in_array($function, $caller[2], true)) {
				continue;
			}

			foreach (array_keys(array_filter($names)) as $name) {
				if ((strpos($name, 'ws_') === 0) && function_exists($name) && !in_array($name, $parts[$caller[0]]['doors'], true)
					&& (strpos((string) (new ReflectionFunction($name))->getFileName(), DIRECTORY_SEPARATOR . 'workspace' . DIRECTORY_SEPARATOR) !== false)
					&& !in_array($name, array('ws_part', 'ws_parts'), true)) {
					$others[] = $name;
				}
			}
		}

		pg_assert_same(array(), array_values(array_unique($others)), $caller[1] . ' calls only the doors of "' . $caller[0] . '"');
	}
}
