<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads which files a product file loads and which names it uses, for the tests
 * of the files that are not in a general load: whoever names a function, a
 * constant or a class of such a file has to load it before that line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// How a name is used: called (a constant read, a class named), asked for by
// "load it unless it is there", given to what calls it at once, or kept in a
// string for whoever calls it later.
define('FILE_LOADS_CALLED', 0);
define('FILE_LOADS_ASKED', 1);
define('FILE_LOADS_GIVEN', 2);
define('FILE_LOADS_KEPT', 3);
define('FILE_LOADS_LOOKED', 4);

// What a PHP file declares, loads and names, by the function it stands in
// ('' outside functions, class::method for a method): 'declared' name => true,
// 'loads' function => list of array(blocks, path under pinegrap/, whether a
// return stands before it), 'names' function => list of array(name, blocks, how
// many loads stand before it, how it is used, line, whether a return does). A name is a call, a constant, a class or a string that
// could be a callback; PHP's own are left out. 'begins' the names put together
// of a string and something else: array(its beginning, blocks, loads before,
// how, line, its end). The blocks it stands in are kept, so that what one
// branch loads is not counted for another. A loader (..._load()) whose list is
// keyed by family (pg_widget_load()) is one loader a family, 'function:family',
// and a call that writes the family out names that one. A family in a variable
// loads nothing that can be read. 'asks' block => what the if of the block
// asks, for a branch that asks the same again further down; 'sets' function =>
// variable => list of array(blocks, whether it is set to nothing).
function file_loads_read($path, $declared = null)
{
	static $own_names = null;

	if ($own_names === null) {
		$constants = get_defined_constants(true);
		unset($constants['user']);
		$own_names = array_fill_keys(get_defined_functions()['internal'], true);

		foreach ($constants as $group) {
			$own_names += array_fill_keys(array_map('strtolower', array_keys($group)), true);
		}

		$own_names += array_fill_keys(array('self', 'static', 'parent', 'string', 'int', 'bool', 'float', 'void', 'iterable', 'object', 'mixed'), true);
	}

	$tokens = array();

	$named = false;
	$beside = false;

	foreach (token_get_all((string) file_get_contents($path)) as $token) {
		// PHP 8 gives a name with a backslash as one token; before it the parts
		// are put together, so a place has the same number on both.
		if ((PHP_VERSION_ID < 80000) && is_array($token) && (($token[0] === T_NS_SEPARATOR) || (($token[0] === T_STRING) && $named && (substr(end($tokens)[1], -1) === '\\')))) {
			if ($named || (($token[0] === T_NS_SEPARATOR) && $beside && ($tokens[count($tokens) - 1][0] === T_STRING))) {
				$last = count($tokens) - 1;
				$tokens[$last] = array(T_NS_SEPARATOR, $tokens[$last][1] . $token[1], $tokens[$last][2]);
			} else {
				$tokens[] = $token;
			}

			$named = true;

			continue;
		}

		$named = false;
		$beside = is_array($token) && ($token[0] === T_STRING);

		if (!is_array($token) || (($token[0] !== T_WHITESPACE) && ($token[0] !== T_COMMENT) && ($token[0] !== T_DOC_COMMENT))) {
			// PHP 8.1 gives an ampersand a kind of its own; before it, it is
			// given one here, so a file reads the same on every version.
			$tokens[] = ($token === '&') ? array(0, '&', 0) : $token;
		}
	}

	// The kinds of token that say something; every other is passed over.
	$telling = array_flip(array(T_CASE, T_DEFAULT, T_STATIC, T_RETURN, T_FUNCTION, T_VARIABLE, T_CLASS, T_INTERFACE, T_TRAIT, T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE, T_STRING, T_CONSTANT_ENCAPSED_STRING, T_CONST));
	$out = array('declared' => array(), 'loads' => array(), 'names' => array(), 'begins' => array(), 'defines' => array(), 'by_name' => array(), 'paths' => array(), 'folders' => array(), 'rooms' => array(), 'words' => array(), 'functions' => array(), 'leaves' => array(), 'elses' => array(), 'returns' => array(), 'statics' => array(), 'asks' => array(), 'sets' => array());
	$function = '';
	$pending = null;
	$blocks = array();
	$ends = -1;
	$lists = array();
	$families = array();
	$class = '';
	$class_ends = -1;
	// Whether the function may have ended before this line; what a function
	// inside it returns ends only that one.
	$ended = false;
	$told = false;
	$once = false;
	$inner = null;
	// The ifs that are open and what the last one of each depth denied.
	$opened = array();
	$denied = array();
	$closed = array();
	$looks = '(?:function_exists|is_callable|class_exists|defined)\\($';
	$at_once = '(?:call_user_func|call_user_func_array|function_exists|is_callable|class_exists|defined|constant|array_map|register_shutdown_function|set_error_handler|set_exception_handler|spl_autoload_register|ob_start)\\($';

	foreach ($tokens as $at => $token) {
		if (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
			if (($pending !== null) && ($token === '{')) {
				$function = $pending;
				$pending = null;
				$ends = count($blocks);
				$ended = false;
				$told = false;
				$once = false;
				$inner = null;
			} elseif ($inner === true) {
				$inner = count($blocks);
			}

			// "Load it unless it is there" leaves it loaded after the block, and
			// a file of the product is there.
			$blocks[] = preg_match('/if\((?:!function_exists\([^()]+\)(?:&&[^{};]+)?|(?:is_file|file_exists)\([^{};?|&]+\.php.\))\)$/', file_loads_text($tokens, $at, 24)) ? 0 : $at;
			$out['asks'][$at] = ($token === '{') ? file_loads_asked($tokens, $at) : array();

			// else { ... }: what the if before it denied.
			if (($token === '{') && is_array($tokens[$at - 1]) && ($tokens[$at - 1][0] === T_ELSE)) {
				$out['asks'][$at] = $denied[count($blocks)] ?? array();
				$out['elses'][$at] = $closed[count($blocks)] ?? null;
			}

			$opened[count($blocks)] = ($token === '{') ? array($at, file_loads_condition($tokens, $at)) : null;
			continue;
		}

		if ($token === '}') {
			$one = $opened[count($blocks)] ?? null;
			$closed[count($blocks)] = $one ? $one[0] : null;
			$denied[count($blocks)] = ($one && ($one[1] !== null)) ? file_loads_denied($one[1]) : array();
			array_pop($blocks);

			if ($one && ($one[1] !== null) && $denied[count($blocks) + 1] && file_loads_leaves($tokens, $one[0], $at)) {
				$out['leaves'][$function][] = array($blocks, $denied[count($blocks) + 1], $at);
			}

			$inner = ($inner === count($blocks)) ? null : $inner;

			if (count($blocks) === $ends) {
				$function = '';
				$ends = -1;
			}

			if (count($blocks) === $class_ends) {
				$class = '';
				$class_ends = -1;
			}

			continue;
		}

		if (!is_array($token)) {
			// A method without a body.
			$pending = (($token === ';') && ($ends === -1)) ? null : $pending;
			continue;
		}

		if (!isset($telling[$token[0]]) && (strncmp($token[1], '\\', 1) !== 0)) {
			continue;
		}

		// A text is no name, path or folder.
		if (($token[0] === T_CONSTANT_ENCAPSED_STRING) && (strcspn($token[1], " <>=:;,(){}#%&?!\n") < strlen($token[1]))) {
			continue;
		}

		// PHP 8 reads \name as one token.
		if (($token[1][0] === '\\') && (strlen($token[1]) > 1) && ($token[0] !== T_CONSTANT_ENCAPSED_STRING) && ($token[0] !== T_ENCAPSED_AND_WHITESPACE)) {
			$token = array(T_STRING, substr($token[1], 1), $token[2]);
		}

		// What one case loads is not there in the next.
		if (in_array($token[0], array(T_CASE, T_DEFAULT), true) && $blocks) {
			$blocks[count($blocks) - 1] = $at;
		}

		$own = ($pending !== null) ? $pending : $function;

		// A loader that keeps in a static that it ran may return at once.
		$once = $once || (($token[0] === T_STATIC) && ($function !== ''));
		$returns = ($token[0] === T_RETURN) && ($inner === null) && !$once;
		$ended = $ended || $returns;
		// A return that says no leaves the caller's if.
		$told = $told || ($returns && !preg_match('/^return(?:|false|null|0|\'\'|""|array\(\)|\[\]);$/i', file_loads_statement($tokens, $at)));

		if (($token[0] === T_RETURN) && ($inner === null) && ($function !== '') && !preg_match('/^return(?:|false|null|0|\'\'|""|array\(\)|\[\]);$/i', file_loads_statement($tokens, $at))) {
			$out['returns'][$function][] = array($blocks, file_loads_answer($tokens, $at + 1), count($out['loads'][$function] ?? array()), count($out['names'][$function] ?? array()), $at);
		}

		if (($token[0] === T_STATIC) && ($function !== '') && is_array($tokens[$at + 1]) && ($tokens[$at + 1][0] === T_VARIABLE)) {
			$out['statics'][$function][] = $tokens[$at + 1][1];
		}

		$inner = (($token[0] === T_FUNCTION) && ($function !== '') && ($inner === null)) ? true : $inner;
		$before = $tokens[$at - 1] ?? null;
		$before = (is_array($before) && ($before[1] === '&') && is_array($tokens[$at - 2]) && ($tokens[$at - 2][0] === T_FUNCTION)) ? $tokens[$at - 2] : $before;
		$member = is_array($before) && in_array($before[0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON), true);

		if (($token[0] === T_VARIABLE) && !$member && (($set = file_loads_set($tokens, $at)) !== null)) {
			$out['sets'][$own][$token[1]][] = array($blocks, $set, ($set || (($tokens[$at + 1] ?? null) !== '=')) ? array() : file_loads_answer($tokens, $at + 2));
		}

		if (($token[0] === T_FUNCTION) && ($own === '')) {
			// function &name() gives a reference; the sign is no part of the name.
			$name = (is_array($tokens[$at + 1]) && ($tokens[$at + 1][1] === '&')) ? $tokens[$at + 2] : $tokens[$at + 1];

			// A method is loaded with its class. "Declare it unless it is
			// there" declares it too.
			if (is_array($name) && ($name[0] !== T_VARIABLE)) {
				$pending = (($class !== '') ? $class . '::' : '') . strtolower($name[1]);
				$out['declared'] += ($class === '') ? array($pending => true) : array();
				$out['functions'] += ($class === '') ? array($pending => true) : array();
			}
		} elseif (in_array($token[0], array(T_CLASS, T_INTERFACE, T_TRAIT), true) && ($own === '') && !$member && is_array($tokens[$at + 1]) && ($tokens[$at + 1][0] === T_STRING)) {
			$class = strtolower($tokens[$at + 1][1]);
			$class_ends = count($blocks);
			$out['declared'][$class] = true;
		} elseif (in_array($token[0], array(T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE), true)) {
			$here = '';
			$up = '';

			for ($next = $at + 1, $file = ''; isset($tokens[$next]) && ($tokens[$next] !== ';') && ($tokens[$next][0] !== T_CLOSE_TAG); $next++) {
				$file .= (is_array($tokens[$next]) && ($tokens[$next][0] === T_CONSTANT_ENCAPSED_STRING)) ? substr($tokens[$next][1], 1, -1) : '';
				$up .= (is_array($tokens[$next]) && ($tokens[$next][1] === 'dirname')) ? 'x' : '';
				$here = (is_array($tokens[$next]) && in_array($tokens[$next][0], array(T_FILE, T_DIR), true)) ? $path . (($tokens[$next][0] === T_DIR) ? '/' : '') : $here;
			}

			// $directory . '/beside.php': a variable that holds its own folder.
			$held = array_filter(array_slice($tokens, $at + 1, $next - $at - 1), function ($one) {
				return is_array($one) && (($one[0] === T_VARIABLE) || (($one[0] === T_STRING) && ($one[1] !== 'dirname')));
			});

			if (($here === '') && (count($held) === 1) && (reset($held)[0] === T_VARIABLE) && file_loads_beside($tokens, $at, reset($held)[1]) && is_file((($up === '') ? dirname($path) : dirname($path, strlen($up) + 1)) . $file)) {
				$here = $path . '/';
			}

			// Named from its own place: dirname(__FILE__) . '/beside.php'.
			for ($here = ($here !== '') && (substr($here, -1) === '/') ? dirname($here) : $here; ($here !== '') && ($up !== ''); $up = substr($up, 1)) {
				$here = dirname($here);
			}

			// A loader that walks a list of files loads all of them, one with
			// a list a family those of the family.
			if (($file === '') && ($own !== '')) {
				foreach ($families[$own] ?? array() as $family => $paths) {
					$out['declared'][$own . ':' . $family] = true;

					foreach ($paths as $one) {
						$out['loads'][$own . ':' . $family][] = array(array(), ltrim($one, '/'), $ended);
					}
				}

				$out['loads'][$own] = array_merge($out['loads'][$own] ?? array(), array_map(function ($path) use ($blocks, $ended, $told, $at) {
					return array(array_slice($blocks, 0, 1), ltrim($path, '/'), $ended, $told, $at);
				}, $lists[$own] ?? array()));
			}

			// foreach (array('one', 'two') as $file): each of them is loaded.
			foreach (file_loads_each($tokens, $at, $next) as $one) {
				$one = is_file($path . '/../' . $one) ? substr(realpath(dirname($path) . '/' . $one), strlen(dirname(__DIR__, 2) . '/pinegrap/')) : ltrim($one, '/');
				$out['loads'][$own][] = array(array_slice($blocks, 0, -1), str_replace('\\', '/', $one), $ended, $told, $at);
			}

			// A driver: the file's name comes from a variable.
			$out['by_name'] += ((substr($file, -4) !== '.php') || (strpos($file, '/.php') !== false)) ? array($own => true) : array();

			// '/includes/settings/' . $key . '.php': any file of the folder that
			// ends so may be the one.
			if (preg_match('~^/?(includes/[a-z0-9_/]+/)((?:\.[a-z]+)?\.php)$~', $file, $folder)) {
				$out['folders'][$own][] = array($folder[1], $folder[2], $blocks, count($out['loads'][$own] ?? array()));
			}

			if (substr($file, -4) === '.php') {
				$root = dirname(__DIR__, 2) . '/pinegrap';
				$beside = is_file(dirname($path) . $file) ? substr(dirname($path) . $file, strlen($root)) : $file;
				$beside = (($here !== '') && is_file($here . $file)) ? substr($here . $file, strlen($root)) : $beside;
				$load = ltrim((($here === '') && is_file($root . $file)) ? $file : $beside, '/');

				while (preg_match('~[^/]+/\.\./~', $load)) {
					$load = preg_replace('~[^/]+/\.\./~', '', $load, 1);
				}

				$out['loads'][$own][] = array($blocks, $load, $ended, $told, $at);
			}
		} elseif (($token[0] === T_STRING) && !$member && !(is_array($before) && in_array($before[0], array(T_FUNCTION, T_CLASS, T_INTERFACE, T_TRAIT, T_CONST), true))) {
			$name = strtolower($token[1]);

			if (($name === 'define') && is_array($tokens[$at + 2] ?? null)) {
				$out['defines'][strtolower(trim($tokens[$at + 2][1], '\'"'))] = true;
				$out['declared'] += ($own === '') ? array(strtolower(trim($tokens[$at + 2][1], '\'"')) => true) : array();
			}

			if (!isset($own_names[$name]) && (($declared === null) || isset($declared[$name]))) {
				$out['names'][$own][] = array($name, $blocks, count($out['loads'][$own] ?? array()), FILE_LOADS_CALLED, $token[2], $ended, file_loads_here($tokens, $at), file_loads_given($tokens, $at), (($tokens[$at + 1] ?? null) === '(') && !(is_array($before) && ($before[0] === T_NEW)), $told, null, $at, file_loads_closes($tokens, $at));
			}

			if ((substr($name, -5) === '_load') && (file_loads_given($tokens, $at) !== '')) {
				$out['names'][$own][] = array($name . ':' . file_loads_given($tokens, $at), $blocks, count($out['loads'][$own] ?? array()), FILE_LOADS_CALLED, $token[2], $ended, array(), '', true, $told, null, $at, $at);
			}
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('~^.(/?includes/[a-z0-9_/]+\.php).$~', $token[1], $string)) {
			$family = (substr($own, -5) === '_load') ? file_loads_family($tokens, $at) : '';

			if ($family !== '') {
				$families[$own][$family][] = $string[1];
			} else {
				$lists[$own][] = $string[1];
				$out['paths'][$own][ltrim($string[1], '/')] = true;
			}
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('~^[\'"](/[a-z0-9_/.]+\.php)[\'"]$~', $token[1], $string) && preg_match('/dirname\(__FILE__\)\.$/', file_loads_text($tokens, $at, 5)) && ($real = realpath(dirname($path) . $string[1]))) {
			// A list that names a file from its own place.
			$out['paths'][$own][ltrim(str_replace('\\', '/', substr($real, strlen(dirname(__DIR__, 2) . '/pinegrap'))), '/')] = true;
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('~^[\'"]/?((?:[a-z0-9_]+/)+)([a-z0-9_]*)(?:\*\.php)?[\'"]$~', $token[1], $string) && is_dir($room = ((strpos($string[1], 'includes/') === 0) ? dirname(__DIR__, 2) . '/pinegrap' : dirname($path)) . '/' . $string[1])) {
			// The folder a driver may come from, and how its files begin.
			$out['rooms'][$own][] = array(str_replace('\\', '/', substr(realpath($room), strlen(dirname(__DIR__, 2) . '/pinegrap/'))) . '/', $string[2], $blocks, count($out['loads'][$own] ?? array()), file_loads_ending($tokens, $at));
		} elseif (($token[0] === T_CONST) && ($own === '') && ($class === '') && is_array($tokens[$at + 1])) {
			$out['declared'][strtolower($tokens[$at + 1][1])] = true;
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && (($tokens[$at + 1] ?? null) === '.') && preg_match('/^[\'"](_*[a-z][a-z0-9]*_[a-z0-9_]*)[\'"]$/i', $token[1], $string)) {
			// A name put together: any that begins and ends so may be the one.
			$given = (bool) preg_match('/' . $at_once . '/i', file_loads_text($tokens, $at, 2));
			$looked = (bool) preg_match('/' . $looks . '/i', file_loads_text($tokens, $at, 2));
			$end = '';

			for ($next = $at + 1; isset($tokens[$next]) && !in_array($tokens[$next], array(',', ')', ';', '=', '?', ':', '('), true); $next++) {
				$end = (is_array($tokens[$next]) && ($tokens[$next][0] === T_CONSTANT_ENCAPSED_STRING)) ? substr($tokens[$next][1], 1, -1) : (($tokens[$next] === '.') ? $end : '');
			}

			$out['begins'][$own][] = array(strtolower($string[1]), $blocks, count($out['loads'][$own] ?? array()), $looked ? FILE_LOADS_LOOKED : ($given ? FILE_LOADS_GIVEN : FILE_LOADS_KEPT), $token[2], strtolower($end));
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('/^[\'"]\\\\{0,2}(_*[a-z][a-z0-9_]*)[\'"]$/i', $token[1], $string)) {
			$text = file_loads_text($tokens, $at, 5);
			$given = preg_match('/' . $at_once . '/i', $text) || ((($tokens[$at + 1] ?? null) === ')') && preg_match('/\b(?:usort|uasort|uksort|array_filter|array_walk|array_reduce|preg_replace_callback)\(/i', file_loads_text($tokens, $at, 12)));

			// A word without an underscore is a name only where one is given.
			if ($given || (strpos($string[1], '_') !== false)) {
				// "Load it unless it is there": the load may stand in the
				// block that follows, but it has to be there.
				$how = preg_match('/if\(!function_exists\($/', $text) ? FILE_LOADS_ASKED : (preg_match('/' . $looks . '/i', $text) ? FILE_LOADS_LOOKED : ($given ? FILE_LOADS_GIVEN : FILE_LOADS_KEPT));

				if (($how === FILE_LOADS_KEPT) && file_loads_word($tokens, $at)) {
					$out['words'][strtolower($string[1])] = true;
				} elseif (!isset($own_names[strtolower($string[1])]) && (($declared === null) || isset($declared[strtolower($string[1])])) && !preg_match('/\bdefine\($/i', $text)) {
					$out['names'][$own][] = array(strtolower($string[1]), $blocks, count($out['loads'][$own] ?? array()), $how, $token[2], $ended, file_loads_here($tokens, $at), (is_array($before) && ($before[0] === T_DOUBLE_ARROW) && is_array($tokens[$at - 2])) ? trim($tokens[$at - 2][1], '\'"') : '', true, $told, null, $at, $at);
				}
			}
		}
	}

	return $out;
}

// The family a path stands under: 'menu' => array('/includes/fn/one.php', ...).
function file_loads_family($tokens, $at)
{
	for ($back = $at - 1; ($back > 3) && (($tokens[$back] === ',') || (is_array($tokens[$back]) && ($tokens[$back][0] === T_CONSTANT_ENCAPSED_STRING))); $back--);

	$back -= (($tokens[$back] === '(') && is_array($tokens[$back - 1]) && ($tokens[$back - 1][0] === T_ARRAY)) ? 1 : (($tokens[$back] === '[') ? 0 : $at);

	return (($back > 1) && is_array($tokens[$back - 1]) && ($tokens[$back - 1][0] === T_DOUBLE_ARROW) && is_array($tokens[$back - 2]) && ($tokens[$back - 2][0] === T_CONSTANT_ENCAPSED_STRING))
		? substr($tokens[$back - 2][1], 1, -1) : '';
}

// The only thing a call is given, when it is a word written out; else ''.
function file_loads_given($tokens, $at)
{
	$word = $tokens[$at + 2] ?? null;

	return ((($tokens[$at + 1] ?? null) === '(') && is_array($word) && ($word[0] === T_CONSTANT_ENCAPSED_STRING) && (($tokens[$at + 3] ?? null) === ')'))
		? substr($word[1], 1, -1) : '';
}

// What a variable set here says when it is not nothing: $on = $a && one();
function file_loads_answer($tokens, $at)
{
	for ($end = $at, $depth = 0; isset($tokens[$end]) && ($tokens[$end] !== ';') && ($end < $at + 60); $end++) {
		$depth += in_array($tokens[$end], array('(', '['), true) ? 1 : (in_array($tokens[$end], array(')', ']'), true) ? -1 : 0);

		// $a ? one() : null says $a and what one() did.
		if (($tokens[$end] === '?') && ($depth === 0)) {
			for ($colon = $end + 1, $depth = 0; isset($tokens[$colon]) && (($tokens[$colon] !== ':') || ($depth > 0)) && ($tokens[$colon] !== ';'); $colon++) {
				$depth += in_array($tokens[$colon], array('(', '['), true) ? 1 : (in_array($tokens[$colon], array(')', ']'), true) ? -1 : 0);
			}

			return preg_match('/^:(?:null|false|0|\'\'|array\(\)|\[\]);/i', file_loads_text($tokens, $colon + 5, 5))
				? array_merge(file_loads_parts(array_slice($tokens, $at, $end - $at)), file_loads_parts(array_slice($tokens, $end + 1, $colon - $end - 1))) : array();
		}
	}

	return (($tokens[$end] ?? null) === ';') ? file_loads_parts(array_slice($tokens, $at, $end - $at)) : array();
}

// Is this string a mere word: a key, an index, what is compared, one of a list?
// A function's name is kept under a key or given to a call.
function file_loads_word($tokens, $at)
{
	$before = is_array($tokens[$at - 1]) ? $tokens[$at - 1][0] : $tokens[$at - 1];
	$after = $tokens[$at + 1] ?? null;
	$after = is_array($after) ? $after[0] : $after;
	$compare = array(T_IS_EQUAL, T_IS_NOT_EQUAL, T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_CASE);

	if (($after === T_DOUBLE_ARROW) || (($before === '[') && ($after === ']') && !in_array($tokens[$at - 2], array('=', '('), true)) || in_array($before, $compare, true) || in_array($after, $compare, true) || ($before === '.') || ($after === '.')) {
		return true;
	}

	if (!in_array($before, array('(', ',', '['), true)) {
		return false;
	}

	// Of a list, or given to a call?
	for ($open = $at - 1, $depth = 0; $open > 0; $open--) {
		$depth += in_array($tokens[$open], array(')', ']'), true) ? 1 : 0;

		if (in_array($tokens[$open], array('(', '['), true)) {
			if ($depth === 0) {
				return ($tokens[$open] === '[') || (is_array($tokens[$open - 1]) && in_array($tokens[$open - 1][0], array(T_ARRAY, T_ISSET), true)) || (is_array($tokens[$open - 1]) && in_array(strtolower($tokens[$open - 1][1]), array('in_array', 'strpos', 'substr', 'array_key_exists', 'lang'), true));
			}

			$depth--;
		}
	}

	return false;
}

// The bracket that ends what a call is given: that runs before the call does.
function file_loads_closes($tokens, $at)
{
	if (($tokens[$at + 1] ?? null) !== '(') {
		return $at;
	}

	for ($close = $at + 1, $depth = 0; isset($tokens[$close]) && ($close < $at + 600); $close++) {
		$depth += ($tokens[$close] === '(') ? 1 : (($tokens[$close] === ')') ? -1 : 0);

		if ($depth === 0) {
			return $close;
		}
	}

	return $at;
}

// A short statement written out, up to its end.
function file_loads_statement($tokens, $at)
{
	for ($text = '', $next = $at; isset($tokens[$next]) && ($next < $at + 6); $next++) {
		$text .= is_array($tokens[$next]) ? $tokens[$next][1] : $tokens[$next];

		if ($tokens[$next] === ';') {
			return $text;
		}
	}

	return $text;
}

// What holds once an if has not let its block run: of !$a || !one() || $b,
// $a and one().
function file_loads_denied($tokens)
{
	$parts = array(array());
	$tokens = file_loads_unwrapped($tokens);

	for ($at = 0, $depth = 0; $at < count($tokens); $at++) {
		$token = $tokens[$at];
		$depth += in_array($token, array('(', '['), true) ? 1 : (in_array($token, array(')', ']'), true) ? -1 : 0);

		if (($depth === 0) && is_array($token) && in_array($token[0], array(T_BOOLEAN_OR, T_LOGICAL_OR), true)) {
			$parts[] = array();
			continue;
		}

		// Both of two were not so: which of them is not said.
		if (($depth === 0) && is_array($token) && in_array($token[0], array(T_BOOLEAN_AND, T_LOGICAL_AND, T_LOGICAL_XOR), true)) {
			return array();
		}

		$parts[count($parts) - 1][] = $token;
	}

	$out = array();

	foreach ($parts as $part) {
		$part = file_loads_unwrapped($part);
		$text = file_loads_text($part, count($part), count($part));

		if (preg_match('/^\$\w+$/', $text)) {
			$out[] = '!' . $text;
		} elseif ($part && ($part[0] === '!')) {
			$out = array_merge($out, file_loads_parts(array_slice($part, 1)));
		} elseif (preg_match('/^([^=]+)===?(?:null|false|\'\'|""|0|array\(\)|\[\])$/i', $text, $whole)) {
			$out[] = $whole[1];
		} elseif (preg_match('/^empty\((.+)\)$/', $text, $whole)) {
			$out[] = '!' . $text;
			$out[] = $whole[1];
		}
	}

	return $out;
}

// The condition of the if whose block opens here, as tokens; null for any other.
function file_loads_condition($tokens, $at)
{
	if (($tokens[$at - 1] ?? null) !== ')') {
		return null;
	}

	for ($open = $at - 1, $depth = 0; $open > 0; $open--) {
		$depth += ($tokens[$open] === ')') ? 1 : (($tokens[$open] === '(') ? -1 : 0);

		if ($depth === 0) {
			break;
		}
	}

	return (is_array($tokens[$open - 1]) && in_array($tokens[$open - 1][0], array(T_IF, T_ELSEIF), true)) ? array_slice($tokens, $open + 1, $at - $open - 2) : null;
}

// Does the block that ends here leave: is its last statement a return, an exit?
function file_loads_leaves($tokens, $open, $end)
{
	for ($at = $end - 1, $depth = 0, $last = $open + 1; $at > $open; $at--) {
		$token = $tokens[$at];
		$opens = ($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true));

		if (($depth === 0) && ($at < $end - 1) && (($token === ';') || ($token === '}'))) {
			$last = $at + 1;
			break;
		}

		$depth += in_array($token, array(')', ']', '}'), true) ? 1 : ((in_array($token, array('(', '['), true) || $opens) ? -1 : 0);
	}

	return is_array($tokens[$last]) && (in_array($tokens[$last][0], array(T_RETURN, T_EXIT, T_CONTINUE, T_BREAK, T_THROW), true) || (bool) preg_match('/^(?:api_fail\w*|api_ok\w*|output_error|respond|go)$/', $tokens[$last][1]));
}

// Was this variable last set to the file's own folder: $directory = dirname(__FILE__)?
function file_loads_beside($tokens, $at, $name)
{
	for (; $at > 0; $at--) {
		if (is_array($tokens[$at]) && ($tokens[$at][1] === $name) && ($tokens[$at + 1] === '=')) {
			return (bool) preg_match('/^=(?:dirname\(__FILE__\)|__DIR__);/', file_loads_text($tokens, $at + 7, 6));
		}
	}

	return false;
}

// How the name after a folder ends: '/templates/' . $name, where $name was last
// set to $type . '_system.php'.
function file_loads_ending($tokens, $at)
{
	$name = (($tokens[$at + 1] ?? null) === '.') && is_array($tokens[$at + 2] ?? null) && ($tokens[$at + 2][0] === T_VARIABLE) ? $tokens[$at + 2][1] : '';

	for (; ($name !== '') && ($at > 0); $at--) {
		if (is_array($tokens[$at]) && ($tokens[$at][1] === $name) && ($tokens[$at + 1] === '=')) {
			while (isset($tokens[$at + 1]) && ($tokens[$at + 1] !== ';')) {
				$at++;
			}

			return is_array($tokens[$at]) && ($tokens[$at][0] === T_CONSTANT_ENCAPSED_STRING) && ($tokens[$at - 1] === '.') ? substr($tokens[$at][1], 1, -1) : '';
		}
	}

	return '';
}

// The files a require in foreach (array('one', 'two') as $file) loads, with
// what stands before and after the variable.
function file_loads_each($tokens, $at, $end)
{
	$name = null;
	$parts = array('', '');

	for ($next = $at + 1; $next < $end; $next++) {
		if (is_array($tokens[$next]) && ($tokens[$next][0] === T_VARIABLE)) {
			if ($name !== null) {
				return array();
			}

			$name = $tokens[$next][1];
		} elseif (is_array($tokens[$next]) && ($tokens[$next][0] === T_CONSTANT_ENCAPSED_STRING)) {
			$parts[($name === null) ? 0 : 1] .= substr($tokens[$next][1], 1, -1);
		}
	}

	for ($back = $at; ($name !== null) && ($back > max(3, $at - 200)); $back--) {
		if (is_array($tokens[$back]) && ($tokens[$back][0] === T_AS) && ($tokens[$back + 1][1] ?? '') === $name) {
			$words = array();

			for ($back--; ($back > 0) && !(is_array($tokens[$back]) && ($tokens[$back][0] === T_FOREACH)); $back--) {
				if (is_array($tokens[$back]) && ($tokens[$back][0] === T_CONSTANT_ENCAPSED_STRING)) {
					$words[] = $parts[0] . substr($tokens[$back][1], 1, -1) . $parts[1];
				} elseif (is_array($tokens[$back]) && ($tokens[$back][0] !== T_ARRAY)) {
					return array();
				}
			}

			return $words;
		}
	}

	return array();
}

function file_loads_text($tokens, $at, $count)
{
	return implode('', array_map(function ($token) {
		return is_array($token) ? $token[1] : $token;
	}, array_slice($tokens, max(0, $at - $count), min($at, $count))));
}

// What the if whose block opens here asks: its parts between &&, without the
// spaces and the brackets around them; none for any other block.
function file_loads_asked($tokens, $at)
{
	$open = $at - 1;

	for ($depth = 0; $open >= 0; $open--) {
		$depth += ($tokens[$open] === ')') ? 1 : (($tokens[$open] === '(') ? -1 : 0);

		if ($depth <= 0) {
			break;
		}
	}

	// foreach ($rows as ...) runs for rows alone.
	if (($open > 0) && is_array($tokens[$open - 1]) && ($tokens[$open - 1][0] === T_FOREACH)) {
		return preg_match('/^(?:\(array\))?(\$\w+)as/', file_loads_text($tokens, $open + 4, 3), $list) ? array($list[1]) : array();
	}

	if (($open < 1) || ($open === $at - 1) || !is_array($tokens[$open - 1]) || !in_array($tokens[$open - 1][0], array(T_IF, T_ELSEIF), true)) {
		return array();
	}

	return file_loads_parts(array_slice($tokens, $open + 1, $at - $open - 2));
}

// Without the brackets around the whole of it.
function file_loads_unwrapped($tokens)
{
	while ((count($tokens) > 2) && ($tokens[0] === '(') && (end($tokens) === ')')) {
		for ($depth = 0, $close = 0; $close < count($tokens); $close++) {
			$depth += ($tokens[$close] === '(') ? 1 : (($tokens[$close] === ')') ? -1 : 0);

			if ($depth === 0) {
				break;
			}
		}

		if ($close < count($tokens) - 1) {
			break;
		}

		$tokens = array_slice($tokens, 1, -1);
	}

	return $tokens;
}

function file_loads_parts($tokens)
{
	$tokens = file_loads_unwrapped($tokens);
	$parts = array(array());
	$depth = 0;

	foreach ($tokens as $token) {
		$depth += in_array($token, array('(', '['), true) ? 1 : (in_array($token, array(')', ']'), true) ? -1 : 0);

		// Either of two says nothing of each.
		if (($depth === 0) && is_array($token) && in_array($token[0], array(T_BOOLEAN_OR, T_LOGICAL_OR, T_LOGICAL_XOR), true)) {
			return array(file_loads_text($tokens, count($tokens), count($tokens)));
		}

		if (($depth === 0) && is_array($token) && in_array($token[0], array(T_BOOLEAN_AND, T_LOGICAL_AND), true)) {
			$parts[] = array();
			continue;
		}

		$parts[count($parts) - 1][] = $token;
	}

	if (count($parts) === 1) {
		return array(file_loads_text($tokens, count($tokens), count($tokens)));
	}

	return array_merge(...array_map('file_loads_parts', $parts));
}

// Is this variable given a value here: false for a value, true for nothing
// (null, '', 0, false, an empty array), null for a mere use.
function file_loads_set($tokens, $at)
{
	$next = $at + 1;

	for ($depth = 0; isset($tokens[$next]) && (($tokens[$next] === '[') || ($depth > 0)); $next++) {
		$depth += ($tokens[$next] === '[') ? 1 : (($tokens[$next] === ']') ? -1 : 0);
	}

	$before = $tokens[$at - 1] ?? null;

	// foreach (... as $key => $value)
	$before = (is_array($before) && ($before[0] === T_DOUBLE_ARROW)) ? ($tokens[$at - 3] ?? null) : $before;

	if (is_array($before) && ($before[0] === T_AS)) {
		return false;
	}

	if (is_array($tokens[$next] ?? null) && (substr($tokens[$next][1], -1) === '=') && !preg_match('/^[=!<>]/', $tokens[$next][1])) {
		return false;
	}

	if (($tokens[$next] ?? null) !== '=') {
		return null;
	}

	return ($next === $at + 1) && (bool) preg_match('/^=(?:null|false|0|\'\'|""|array\(\)|\[\]);/i', file_loads_text($tokens, $next + 6, 6));
}

// What the line asks before it comes to a name: $a && $b ? name() : ''.
function file_loads_here($tokens, $at)
{
	$asks = false;

	for ($start = $at; ($start > 0) && ($at - $start < 400); $start--) {
		$token = $tokens[$start - 1];

		if (($token === ';') || ($token === '{') || ($token === '}')) {
			break;
		}

		$asks = $asks || ($token === '?') || (is_array($token) && (($token[0] === T_BOOLEAN_AND) || ($token[0] === T_BOOLEAN_OR) || ($token[0] === T_IF) || ($token[0] === T_ELSEIF) || ($token[0] === T_LOGICAL_AND) || ($token[0] === T_LOGICAL_OR)));
	}

	if (!$asks) {
		return array();
	}

	// array(how deep in brackets, what is asked there, whether it is kept after a colon)
	$asks = array();
	$alone = array();
	$depth = 0;
	$if = null;
	// Where the part that is being read begins, at each depth.
	$from = array($start);

	for (; $start < $at; $start++) {
		$token = $tokens[$start];
		$kind = is_array($token) ? $token[0] : $token;
		$part = array_slice($tokens, $from[$depth], $start - $from[$depth]);

		if (in_array($kind, array('(', '['), true)) {
			$from[++$depth] = $start + 1;
			continue;
		}

		if (in_array($kind, array(')', ']'), true)) {
			$asks = array_filter($asks, function ($ask) use ($depth) {
				return $ask[0] < $depth;
			});
			$depth = max(0, $depth - 1);

			// if ($a) name(); without a block: the whole of it is asked.
			if (($if !== null) && ($depth === 0)) {
				$alone = array_merge($alone, file_loads_parts(array_slice($tokens, $if, $start - $if)));
				$if = null;
				$from[0] = $start + 1;
			}

			continue;
		}

		if (in_array($kind, array('?', T_BOOLEAN_AND, T_LOGICAL_AND), true)) {
			$asks[] = array($depth, file_loads_parts($part), $kind, $part);
		} elseif (in_array($kind, array(':', ',', T_BOOLEAN_OR, T_LOGICAL_OR, T_COALESCE), true)) {
			// What stands after a colon or an "or" is there when the rest is not:
			// !function_exists('one') || one().
			$last = null;

			foreach ($asks as $ask) {
				$last = (($ask[0] === $depth) && ($ask[2] === '?')) ? $ask : $last;
			}

			$denied = ($kind === ':') ? ($last ? file_loads_denied($last[3]) : array()) : (in_array($kind, array(T_BOOLEAN_OR, T_LOGICAL_OR), true) ? file_loads_denied($part) : array());
			$asks = array_filter($asks, function ($ask) use ($depth, $kind) {
				return ($ask[0] < $depth) || (($kind !== ',') && ($ask[2] === 'no'));
			});

			if ($denied) {
				$asks[] = array($depth, $denied, 'no', array());
			}
		} elseif (in_array($kind, array('=', '.', T_RETURN, T_IF, T_ELSEIF, T_FOREACH, T_DOUBLE_ARROW), true)) {
			$if = (in_array($kind, array(T_IF, T_ELSEIF), true) && ($depth === 0)) ? $start + 2 : $if;
		} else {
			continue;
		}

		$from[$depth] = $start + 1;
	}

	return $asks ? array_merge($alone, ...array_values(array_column($asks, 1))) : $alone;
}

// Is a load there where a name stands: in its block or one around it, under
// ifs whose every part is asked again on the way to the name, or in the only
// block that gives a variable the name's way asks for something?
function file_loads_covers($read, $function, $blocks, $inner, $here = array())
{
	if (file_loads_holds($blocks, $inner)) {
		return true;
	}

	$asked = $here;

	foreach ($inner as $block) {
		$asked = array_merge($asked, $read['asks'][$block] ?? array());
	}

	$same = true;

	foreach (array_diff($blocks, $inner, array(0)) as $block) {
		$same = $same && !empty($read['asks'][$block]) && !array_diff($read['asks'][$block], $asked);
	}

	if ($same) {
		return true;
	}

	foreach ($asked as $part) {
		if (!preg_match('/^(?:\(?(?:int|bool|array)\)?)?(?:!empty\(|count\()?(\$\w+)(?:\[[^\]]+\])*\)?(?:>0|!==?(?:null|\'\'|0|false|array\(\)))?$/i', $part, $variable)) {
			continue;
		}

		$filled = false;

		foreach ($read['sets'][$function][$variable[1]] ?? array() as $set) {
			$within = array_slice($set[0], 0, count($blocks)) === $blocks;

			if (!$within && !$set[1]) {
				continue 2;
			}

			$filled = $filled || ($within && !$set[1]);
		}

		if ($filled) {
			return true;
		}
	}

	return false;
}

// Does what stands in these blocks run before what stands in those?
function file_loads_holds($blocks, $inner)
{
	while ($blocks && (end($blocks) === 0)) {
		array_pop($blocks);
	}

	return array_slice($inner, 0, count($blocks)) === $blocks;
}

// The files a file loads when it is included, itself among them. $sure leaves
// out what it loads under a condition.
function file_loads_reach($file, $sure = false)
{
	$reach = &$GLOBALS['file_loads']['reach'][$sure ? 1 : 0];

	if (!isset($reach[$file])) {
		$found = array($file => true);

		for ($queue = array($file); $queue;) {
			foreach (file_loads_file(array_pop($queue))['loads'][''] ?? array() as $load) {
				if (!isset($found[$load[1]]) && (!$sure || file_loads_holds($load[0], array()))) {
					$found[$load[1]] = true;
					$queue[] = $load[1];
				}
			}
		}

		$reach[$file] = $found;
	}

	return $reach[$file];
}

// Every name the product declares: a file's other names are not kept.
function file_loads_declared()
{
	$declared = &$GLOBALS['file_loads']['declared'];

	if ($declared === null) {
		$declared = array();

		foreach (file_loads_files() as $file) {
			preg_match_all('/\b(?:function\s+&?|class\s+|interface\s+|trait\s+|const\s+|define\s*\(\s*[\'"])(\w+)/i', (string) @file_get_contents(dirname(__DIR__, 2) . '/pinegrap/' . $file), $names);
			$declared += array_fill_keys(array_map('strtolower', $names[1]), true);
		}
	}

	return $declared;
}

function file_loads_file($file)
{
	$read = &$GLOBALS['file_loads']['read'];

	if (!isset($read[$file])) {
		$path = dirname(__DIR__, 2) . '/pinegrap/' . $file;
		$read[$file] = is_file($path) ? file_loads_read($path, file_loads_declared()) : array('declared' => array(), 'loads' => array(), 'names' => array(), 'begins' => array(), 'defines' => array(), 'by_name' => array(), 'paths' => array(), 'folders' => array(), 'rooms' => array(), 'words' => array(), 'functions' => array(), 'leaves' => array(), 'elses' => array(), 'returns' => array(), 'statics' => array(), 'asks' => array(), 'sets' => array());
	}

	return $read[$file];
}

// Every PHP file of the product but data/, vendor/, the language files and the
// libraries that load themselves.
function file_loads_files()
{
	$files = &$GLOBALS['file_loads']['files'];

	if ($files === null) {
		$root = dirname(__DIR__, 2) . '/pinegrap/';
		$files = array();
		$walk = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), function ($item) use ($root) {
			return !in_array(str_replace('\\', '/', substr($item->getPathname(), strlen($root))), array('data', 'vendor', 'includes/local', 'includes/dompdf', 'includes/iyzipay-php', 'includes/phpmailer', 'includes/stripe', 'includes/boxpacker', 'includes/qrcode'), true);
		}));

		foreach ($walk as $item) {
			if ($item->getExtension() === 'php') {
				$files[] = str_replace('\\', '/', substr($item->getPathname(), strlen($root)));
			}
		}

		sort($files);
	}

	return $files;
}

// The product by name: 'homes' name => the files that declare it, 'sites'
// function => where it is named, 'loaded_by' file => where it is loaded,
// 'loaders' function => what it leaves loaded, 'begins' the names put together,
// 'defines' constant => how many files define it.
function file_loads_index()
{
	$index = &$GLOBALS['file_loads']['index'];

	if ($index !== null) {
		return $index;
	}

	$index = array('homes' => array(), 'sites' => array(), 'loaded_by' => array(), 'loaders' => array(), 'begins' => array(), 'defines' => array());

	foreach (file_loads_files() as $file) {
		$read = file_loads_file($file);

		foreach ($read['defines'] as $name => $true) {
			$index['defines'][$name] = ($index['defines'][$name] ?? 0) + 1;
		}

		foreach ($read['declared'] as $name => $true) {
			$index['homes'][$name][$file] = true;
		}

		foreach ($read['loads'] as $function => $loads) {
			foreach ($loads as $at => $load) {
				$index['loaded_by'][$load[1]][] = array($file, (string) $function, $load[0], $at, PHP_INT_MAX, FILE_LOADS_CALLED, false, array(), true, '', -1, $load[4] ?? -1);

				if (($function !== '') && !$load[2] && file_loads_holds($load[0], array_slice($load[0], 0, 1))) {
					$index['loaders'][$function][$load[1]] = $load[1];
				}
			}
		}
	}

	foreach (file_loads_files() as $file) {
		$read = file_loads_file($file);

		foreach ($read['names'] as $function => $names) {
			foreach ($names as $at => $named) {
				if (isset($index['homes'][$named[0]])) {
					$index['sites'][$named[0]][] = array($file, (string) $function, $named[1], $named[2], $at, $named[3], $named[5], $named[6] ?? array(), $named[8] ?? true, $named[7] ?? '', $named[12] ?? -1, $named[11] ?? -1, $named[4]);
				}
			}
		}

		foreach ($read['begins'] as $function => $begins) {
			foreach ($begins as $named) {
				$index['begins'][] = array($file, (string) $function, $named);
			}
		}
	}

	// Files loaded by a name put together, or named in a list: what loads them
	// has nothing but its own. Two folders are left out: the loaders of
	// includes/fn/ and includes/workspace/ take a few of its files, not any
	// (tests/workspace_parts_test.php reads the Workspace's).
	foreach (file_loads_files() as $file) {
		$read = file_loads_file($file);

		foreach ($read['folders'] as $function => $folders) {
			foreach ($folders as $folder) {
				foreach (!in_array($folder[0], array('includes/fn/', 'includes/workspace/'), true) ? file_loads_files() : array() as $one) {
					if ((dirname($one) . '/' === $folder[0]) && (strpos(basename($one), '.') === strlen(basename($one)) - strlen($folder[1]))) {
						$index['loaded_by'][$one][] = array($file, (string) $function, $folder[2], $folder[3], PHP_INT_MAX);
					}
				}
			}
		}

		foreach ($read['paths'] as $function => $paths) {
			foreach (array_diff_key($paths, array_flip(array_column($read['loads'][$function] ?? array(), 1))) as $one => $true) {
				if (strpos($one, 'includes/fn/') !== 0) {
					$index['loaded_by'][$one][] = array($file, (string) $function, array(), 0, PHP_INT_MAX);
				}
			}
		}
	}

	// The shipped design templates are read in one place, by a path in a
	// variable (_pg_tpl_include()): what that place loads is there for them.
	$door = null;

	foreach (file_loads_files() as $file) {
		if (strpos($file, 'includes/design_templates/') === 0) {
			$door = $door ?? (file_loads_file('includes/fn/designer.php')['names']['_pg_tpl_include'][0][1] ?? array());
			$index['loaded_by'][$file][] = array('includes/fn/designer.php', '_pg_tpl_include', $door, 0, PHP_INT_MAX);
		}
	}

	// A loader that calls another loads what that one does.
	for ($round = 0; $round < 2; $round++) {
		foreach ($index['loaders'] as $loader => $paths) {
			foreach ($index['sites'][$loader] ?? array() as $site) {
				if (($site[1] !== '') && ($site[1] !== $loader) && ($site[5] === FILE_LOADS_CALLED) && !$site[6] && file_loads_holds($site[2], array_slice($site[2], 0, 1))) {
					$index['loaders'][$site[1]] = ($index['loaders'][$site[1]] ?? array()) + $paths;
				}
			}
		}
	}

	return $index;
}
