<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * functions.php loads three of the volunteer files; the others are loaded by
 * what needs them. Each of them therefore loads the functions it calls, and
 * each file that calls one of theirs loads it before the call: a missing
 * line is an undefined function on the entry that reaches the file alone,
 * while a screen that happens to load the other file works.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * What a PHP file declares, loads and calls: 'declared' name => true, 'loads'
 * function => list of array(blocks, path under pinegrap/), 'calls' list of
 * array(function, name, blocks, loads standing before it). The function is ''
 * outside functions; the blocks are kept so that what one branch loads is not
 * counted for another.
 *
 * @param string $file path under pinegrap/
 * @return array
 */
function volunteer_file_loads_test_read($file)
{
	static $read = array();

	if (isset($read[$file])) {
		return $read[$file];
	}

	$out = array('declared' => array(), 'loads' => array(), 'calls' => array());
	$path = PG_FUNCTIONS_DIR . '/' . $file;
	$tokens = array();

	foreach (is_file($path) ? token_get_all((string) file_get_contents($path)) : array() as $token) {
		if (!is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
			$tokens[] = $token;
		}
	}

	$function = '';
	$pending = null;
	$blocks = array();
	$ends = -1;

	foreach ($tokens as $at => $token) {
		if (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
			if (($pending !== null) && ($token === '{')) {
				$function = $pending;
				$pending = null;
				$ends = count($blocks);
			}

			$blocks[] = $at;
			continue;
		}

		if ($token === '}') {
			array_pop($blocks);

			if (count($blocks) === $ends) {
				$function = '';
				$ends = -1;
			}

			continue;
		}

		if (!is_array($token)) {
			continue;
		}

		// What one case loads is not there in the next.
		if (in_array($token[0], array(T_CASE, T_DEFAULT), true) && $blocks) {
			$blocks[count($blocks) - 1] = $at;
			continue;
		}

		$own = ($pending !== null) ? $pending : $function;
		$before = isset($tokens[$at - 1]) ? $tokens[$at - 1] : null;
		$after = isset($tokens[$at + 1]) ? $tokens[$at + 1] : null;

		if (($token[0] === T_FUNCTION) && ($own === '')) {
			$name = ($after === '(') ? null : $tokens[$at + (is_array($after) ? 1 : 2)];

			if (is_array($name) && ($name[0] === T_STRING)) {
				$pending = strtolower($name[1]);
				$out['declared'][$pending] = true;
			}
		} elseif (in_array($token[0], array(T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE), true)) {
			for ($next = $at + 1, $target = ''; isset($tokens[$next]) && ($tokens[$next] !== ';'); $next++) {
				$target .= (is_array($tokens[$next]) && ($tokens[$next][0] === T_CONSTANT_ENCAPSED_STRING)) ? substr($tokens[$next][1], 1, -1) : '';
			}

			$target = ltrim($target, '/');

			if (substr($target, -4) === '.php') {
				$beside = ltrim(dirname($file) . '/' . $target, './');
				$out['loads'][$own][] = array($blocks, is_file(PG_FUNCTIONS_DIR . '/' . $target) ? $target : $beside);
			}
		} elseif (($token[0] === T_STRING) && ($after === '(')) {
			$member = is_array($before) && in_array($before[0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW, T_FUNCTION), true);

			if (!$member) {
				$out['calls'][] = array($own, strtolower($token[1]), $blocks, count($out['loads'][$own] ?? array()));
			}
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('/^[\'"](_?pg_volunteer_[a-z0-9_]*[a-z0-9])[\'"]$/', $token[1], $callback)) {
			// A name handed on as a callback, not one asked for by function_exists().
			$asked = ($before === '(') && isset($tokens[$at - 2]) && is_array($tokens[$at - 2]) && (strtolower($tokens[$at - 2][1]) === 'function_exists');

			if (!$asked) {
				$out['calls'][] = array($own, $callback[1], $blocks, count($out['loads'][$own] ?? array()));
			}
		}
	}

	return $read[$file] = $out;
}

/**
 * The files a file loads when it is included, itself among them.
 *
 * @param string $file path under pinegrap/
 * @return array path => true
 */
function volunteer_file_loads_test_reach($file)
{
	static $reach = array();

	if (!isset($reach[$file])) {
		$reach[$file] = array($file => true);

		for ($queue = array($file); $queue;) {
			$read = volunteer_file_loads_test_read(array_pop($queue));

			foreach ($read['loads'][''] ?? array() as $load) {
				if (!isset($reach[$file][$load[1]])) {
					$reach[$file][$load[1]] = true;
					$queue[] = $load[1];
				}
			}
		}
	}

	return $reach[$file];
}

/**
 * The calls of a file whose function is not loaded there.
 *
 * @param string $file path under pinegrap/
 * @param array  $home function => the files declaring it, path => true
 * @return string[]
 */
function volunteer_file_loads_test_missing($file, array $home)
{
	$read = volunteer_file_loads_test_read($file);
	$there = volunteer_file_loads_test_reach($file) + volunteer_file_loads_test_reach('functions.php') + volunteer_file_loads_test_reach('init.php');
	$own_to_php = array_flip(get_defined_functions()['internal']);
	$missing = array();

	foreach ($read['calls'] as $call) {
		list($function, $name, $blocks, $before) = $call;

		// A method of some class may carry the name of a function of PHP's own.
		if (!isset($home[$name]) || isset($own_to_php[$name]) || array_intersect_key($home[$name], $there)) {
			continue;
		}

		$loaded = array();

		foreach (array_slice($read['loads'][$function] ?? array(), 0, $before) as $load) {
			// Only what stands in the call's own blocks ran before it.
			if (array_slice($blocks, 0, count($load[0])) === $load[0]) {
				$loaded += volunteer_file_loads_test_reach($load[1]);
			}
		}

		if (!array_intersect_key($home[$name], $loaded)) {
			$missing[] = $file . ' ' . $function . '() calls ' . $name . '() of ' . key($home[$name]);
		}
	}

	return array_values(array_unique($missing));
}

/**
 * Every PHP file that names a function of the volunteers or could declare one
 * a volunteer file calls.
 *
 * @return string[] paths under pinegrap/
 */
function volunteer_file_loads_test_files()
{
	static $files = null;

	if ($files === null) {
		$files = array();
		$walk = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS), function ($item) {
			return !in_array(substr($item->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1), array('data', 'vendor', 'includes/local', 'includes/migrations'), true);
		}));

		foreach ($walk as $item) {
			if ($item->getExtension() === 'php') {
				$files[] = str_replace('\\', '/', substr($item->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
			}
		}

		sort($files);
	}

	return $files;
}

/** The volunteer modules, the site's widgets of them among them. */
function volunteer_file_loads_test_modules()
{
	return array_values(array_filter(volunteer_file_loads_test_files(), function ($file) {
		return (bool) preg_match('~^includes/fn/(?:widgets_)?volunteer[a-z_]*\.php$~', $file);
	}));
}

function test_a_volunteer_file_loads_the_functions_it_calls()
{
	$modules = volunteer_file_loads_test_modules();
	$home = array();
	$missing = array();

	pg_assert_true(count($modules) >= 15, 'the volunteer files are found');

	foreach (volunteer_file_loads_test_files() as $file) {
		if (preg_match_all('/^[ \t]*function\s+&?([a-z0-9_]+)\s*\(/mi', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $match)) {
			foreach ($match[1] as $name) {
				$home[strtolower($name)][$file] = true;
			}
		}
	}

	foreach ($modules as $file) {
		$missing = array_merge($missing, volunteer_file_loads_test_missing($file, $home));

		// A name no file declares and PHP does not know is a typing fault.
		foreach (volunteer_file_loads_test_read($file)['calls'] as $call) {
			if (!isset($home[$call[1]]) && preg_match('/^_?pg_/', $call[1])) {
				$missing[] = $file . ' ' . $call[0] . '() calls ' . $call[1] . '(), declared nowhere';
			}
		}
	}

	pg_assert_same(array(), $missing, 'each file loads what it calls');
}

function test_a_caller_of_a_volunteer_file_loads_it_first()
{
	$home = array();
	$missing = array();
	$callers = 0;

	foreach (volunteer_file_loads_test_modules() as $module) {
		$home += array_fill_keys(array_keys(volunteer_file_loads_test_read($module)['declared']), array($module => true));
	}

	$names = '/(?<![a-z0-9_])(?:' . implode('|', array_map('preg_quote', array_keys($home))) . ')(?![a-z0-9_])/i';

	foreach (array_diff(volunteer_file_loads_test_files(), volunteer_file_loads_test_modules()) as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		if ((stripos($source, 'volunteer') !== false) && preg_match($names, $source)) {
			$callers++;
			$missing = array_merge($missing, volunteer_file_loads_test_missing($file, $home));
		}
	}

	pg_assert_true($callers > 10, 'the callers are found: ' . $callers);
	pg_assert_same(array(), $missing, 'each caller loads the file before it calls');
}
