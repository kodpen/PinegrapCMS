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
function file_loads_read($path)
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

	$tokens = array_values(array_filter(token_get_all((string) file_get_contents($path)), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$out = array('declared' => array(), 'loads' => array(), 'names' => array(), 'begins' => array(), 'defines' => array(), 'by_name' => array(), 'paths' => array(), 'folders' => array(), 'asks' => array(), 'sets' => array());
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
	$once = false;
	$inner = null;
	$looks = '(?:function_exists|is_callable|class_exists|defined)\\($';
	$at_once = '(?:call_user_func|call_user_func_array|function_exists|is_callable|class_exists|defined|constant|array_map|register_shutdown_function|set_error_handler|set_exception_handler|spl_autoload_register|ob_start)\\($';

	foreach ($tokens as $at => $token) {
		if (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
			if (($pending !== null) && ($token === '{')) {
				$function = $pending;
				$pending = null;
				$ends = count($blocks);
				$ended = false;
				$once = false;
				$inner = null;
			} elseif ($inner === true) {
				$inner = count($blocks);
			}

			// "Load it unless it is there" leaves it loaded after the block.
			$blocks[] = preg_match('/if\(!function_exists\([^()]+\)(?:&&[^{};]+)?\)$/', file_loads_text($tokens, $at, 24)) ? 0 : $at;
			$out['asks'][$at] = ($token === '{') ? file_loads_asked($tokens, $at) : array();
			continue;
		}

		if ($token === '}') {
			array_pop($blocks);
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
		$ended = $ended || (($token[0] === T_RETURN) && ($inner === null) && !$once);
		$inner = (($token[0] === T_FUNCTION) && ($function !== '') && ($inner === null)) ? true : $inner;
		$before = $tokens[$at - 1] ?? null;
		$member = is_array($before) && in_array($before[0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON), true);

		if (($token[0] === T_VARIABLE) && !$member && (($set = file_loads_set($tokens, $at)) !== null)) {
			$out['sets'][$own][$token[1]][] = array($blocks, $set);
		}

		if (($token[0] === T_FUNCTION) && ($own === '')) {
			$name = ($tokens[$at + 1] === '&') ? $tokens[$at + 2] : $tokens[$at + 1];

			// A method is loaded with its class. "Declare it unless it is
			// there" declares it too.
			if (is_array($name) && ($name[0] !== T_VARIABLE)) {
				$pending = (($class !== '') ? $class . '::' : '') . strtolower($name[1]);
				$out['declared'] += ($class === '') ? array($pending => true) : array();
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

				$out['loads'][$own] = array_merge($out['loads'][$own] ?? array(), array_map(function ($path) use ($blocks, $ended) {
					return array(array_slice($blocks, 0, 1), ltrim($path, '/'), $ended);
				}, $lists[$own] ?? array()));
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

				$out['loads'][$own][] = array($blocks, $load, $ended);
			}
		} elseif (($token[0] === T_STRING) && !$member && !(is_array($before) && in_array($before[0], array(T_FUNCTION, T_CLASS, T_INTERFACE, T_TRAIT, T_CONST), true))) {
			$name = strtolower($token[1]);

			if (($name === 'define') && is_array($tokens[$at + 2] ?? null)) {
				$out['defines'][strtolower(trim($tokens[$at + 2][1], '\'"'))] = true;
				$out['declared'] += ($own === '') ? array(strtolower(trim($tokens[$at + 2][1], '\'"')) => true) : array();
			}

			if (!isset($own_names[$name])) {
				$out['names'][$own][] = array($name, $blocks, count($out['loads'][$own] ?? array()), FILE_LOADS_CALLED, $token[2], $ended, file_loads_here($tokens, $at));
			}

			if ((substr($name, -5) === '_load') && (file_loads_given($tokens, $at) !== '')) {
				$out['names'][$own][] = array($name . ':' . file_loads_given($tokens, $at), $blocks, count($out['loads'][$own] ?? array()), FILE_LOADS_CALLED, $token[2], $ended);
			}
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('~^.(/?includes/[a-z0-9_/]+\.php).$~', $token[1], $string)) {
			$family = (substr($own, -5) === '_load') ? file_loads_family($tokens, $at) : '';

			if ($family !== '') {
				$families[$own][$family][] = $string[1];
			} else {
				$lists[$own][] = $string[1];
				$out['paths'][$own][ltrim($string[1], '/')] = true;
			}
		} elseif (($token[0] === T_CONST) && ($own === '') && ($class === '') && is_array($tokens[$at + 1])) {
			$out['declared'][strtolower($tokens[$at + 1][1])] = true;
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && (($tokens[$at + 1] ?? null) === '.') && preg_match('/^[\'"]([a-z][a-z0-9]*_[a-z0-9_]*)[\'"]$/i', $token[1], $string)) {
			// A name put together: any that begins and ends so may be the one.
			$given = (bool) preg_match('/' . $at_once . '/i', file_loads_text($tokens, $at, 2));
			$looked = (bool) preg_match('/' . $looks . '/i', file_loads_text($tokens, $at, 2));
			$end = '';

			for ($next = $at + 1; isset($tokens[$next]) && !in_array($tokens[$next], array(',', ')', ';', '=', '?', ':', '('), true); $next++) {
				$end = (is_array($tokens[$next]) && ($tokens[$next][0] === T_CONSTANT_ENCAPSED_STRING)) ? substr($tokens[$next][1], 1, -1) : (($tokens[$next] === '.') ? $end : '');
			}

			$out['begins'][$own][] = array(strtolower($string[1]), $blocks, count($out['loads'][$own] ?? array()), $looked ? FILE_LOADS_LOOKED : ($given ? FILE_LOADS_GIVEN : FILE_LOADS_KEPT), $token[2], strtolower($end));
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('/^[\'"]\\\\{0,2}([a-z][a-z0-9_]*)[\'"]$/i', $token[1], $string)) {
			$text = file_loads_text($tokens, $at, 5);
			$given = preg_match('/' . $at_once . '/i', $text) || ((($tokens[$at + 1] ?? null) === ')') && preg_match('/\b(?:usort|uasort|uksort|array_filter|array_walk|array_reduce|preg_replace_callback)\(/i', file_loads_text($tokens, $at, 12)));

			// A word without an underscore is a name only where one is given.
			if ($given || strpos($string[1], '_')) {
				// "Load it unless it is there": the load may stand in the
				// block that follows, but it has to be there.
				$how = preg_match('/if\(!function_exists\($/', $text) ? FILE_LOADS_ASKED : (preg_match('/' . $looks . '/i', $text) ? FILE_LOADS_LOOKED : ($given ? FILE_LOADS_GIVEN : FILE_LOADS_KEPT));

				if (!isset($own_names[strtolower($string[1])])) {
					$out['names'][$own][] = array(strtolower($string[1]), $blocks, count($out['loads'][$own] ?? array()), $how, $token[2], $ended);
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

	if (($open < 1) || ($open === $at - 1) || !is_array($tokens[$open - 1]) || !in_array($tokens[$open - 1][0], array(T_IF, T_ELSEIF), true)) {
		return array();
	}

	return file_loads_parts(array_slice($tokens, $open + 1, $at - $open - 2));
}

function file_loads_parts($tokens)
{
	// The brackets around the whole of it.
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
	for ($start = $at; ($start > 0) && !in_array($tokens[$start - 1], array(';', '{', '}'), true) && ($at - $start < 400); $start--) {
	}

	$asks = array();
	$part = array();
	$depth = 0;
	$if = null;
	$alone = array();
	// What was asked deeper than this is over.
	$end = function ($depth) use (&$asks) {
		$asks = array_filter($asks, function ($ask) use ($depth) {
			return $ask[0] < $depth;
		});
	};

	for (; $start < $at; $start++) {
		$token = $tokens[$start];
		$kind = is_array($token) ? $token[0] : $token;

		if (in_array($kind, array('(', '['), true)) {
			$depth++;
			$part[] = $token;
		} elseif (in_array($kind, array(')', ']'), true)) {
			$end($depth--);
			$part[] = $token;

			// if ($a) name(); without a block: the whole of it is asked.
			if (($if !== null) && ($depth === 0)) {
				$alone = array_merge($alone, file_loads_parts(array_slice($tokens, $if, $start - $if)));
				$if = null;
				$part = array();
			}
		} elseif (in_array($kind, array(':', ',', T_BOOLEAN_OR, T_LOGICAL_OR, T_COALESCE), true)) {
			// What stands after a colon or an "or" is there when the rest is not.
			$end($depth);
			$part = array();
		} elseif (in_array($kind, array('?', T_BOOLEAN_AND, T_LOGICAL_AND), true)) {
			$asks[] = array($depth, $part);
			$part = array();
		} elseif (in_array($kind, array('=', '.', T_RETURN, T_IF, T_ELSEIF, T_FOREACH, T_DOUBLE_ARROW), true)) {
			$if = (in_array($kind, array(T_IF, T_ELSEIF), true) && ($depth === 0)) ? $start + 2 : $if;
			$part = array();
		} else {
			$part[] = $token;
		}
	}

	return array_merge($alone, array_map(function ($part) {
		$text = file_loads_text($part, count($part), count($part));

		// The brackets that close further on.
		while (preg_match('/^!?\(/', $text, $open) && (substr_count($text, '(') > substr_count($text, ')'))) {
			$text = substr($text, strlen($open[0]));
		}

		return (($text !== '') && ($text[0] === '(') && (substr($text, -1) === ')') && (strpos($text, ')') === strlen($text) - 1)) ? substr($text, 1, -1) : $text;
	}, array_column($asks, 1)));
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

function file_loads_file($file)
{
	$read = &$GLOBALS['file_loads']['read'];

	if (!isset($read[$file])) {
		$path = dirname(__DIR__, 2) . '/pinegrap/' . $file;
		$read[$file] = is_file($path) ? file_loads_read($path) : array('declared' => array(), 'loads' => array(), 'names' => array(), 'begins' => array(), 'defines' => array(), 'by_name' => array(), 'paths' => array(), 'folders' => array(), 'asks' => array(), 'sets' => array());
	}

	return $read[$file];
}

// Reads on as if a file did not load another at its top; null puts back what
// was taken out. A test tries what taking a line out would do.
function file_loads_take_out($file, $load = null)
{
	$kept = &$GLOBALS['file_loads']['kept'][$file];
	$kept = ($kept === null) ? file_loads_file($file) : $kept;
	$read = $kept;

	if ($load !== null) {
		$read['loads'][''] = array_values(array_filter($read['loads'][''], function ($one) use ($load) {
			return $one[1] !== $load;
		}));
	}

	$GLOBALS['file_loads']['read'][$file] = $read;
	unset($GLOBALS['file_loads']['reach'], $GLOBALS['file_loads']['index']);
}

// Read strictly: a function that may return before its load leaves nothing
// loaded for the lines after its call. Off, it counts as loading.
function file_loads_strict($on)
{
	file_loads_index();
	$GLOBALS['file_loads']['strict'] = $on;
	unset($GLOBALS['file_loads']['index'], $GLOBALS['file_loads']['calls']);
}

// Every PHP file of the product but data/, vendor/ and the language files.
function file_loads_files()
{
	$files = &$GLOBALS['file_loads']['files'];

	if ($files === null) {
		$root = dirname(__DIR__, 2) . '/pinegrap/';
		$files = array();
		$walk = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), function ($item) use ($root) {
			return !in_array(str_replace('\\', '/', substr($item->getPathname(), strlen($root))), array('data', 'vendor', 'includes/local'), true);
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

	$strict = !empty($GLOBALS['file_loads']['strict']);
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
				$index['loaded_by'][$load[1]][] = array($file, (string) $function, $load[0], $at, PHP_INT_MAX);

				if (($function !== '') && !($strict && $load[2]) && file_loads_holds($load[0], array_slice($load[0], 0, 1))) {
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
					$index['sites'][$named[0]][] = array($file, (string) $function, $named[1], $named[2], $at, $named[3], $named[5], $named[6] ?? array());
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
	$door = file_loads_file('includes/fn/designer.php')['names']['_pg_tpl_include'][0][1] ?? array();

	foreach (file_loads_files() as $file) {
		if (strpos($file, 'includes/design_templates/') === 0) {
			$index['loaded_by'][$file][] = array('includes/fn/designer.php', '_pg_tpl_include', $door, 0, PHP_INT_MAX);
		}
	}

	// A loader that calls another loads what that one does.
	for ($round = 0; $round < 2; $round++) {
		foreach ($index['loaders'] as $loader => $paths) {
			foreach ($index['sites'][$loader] ?? array() as $site) {
				if (($site[1] !== '') && ($site[1] !== $loader) && ($site[5] === FILE_LOADS_CALLED) && !($strict && $site[6]) && file_loads_holds($site[2], array_slice($site[2], 0, 1))) {
					$index['loaders'][$site[1]] = ($index['loaders'][$site[1]] ?? array()) + $paths;
				}
			}
		}
	}

	return $index;
}

// Is one of the files loaded by the lines of this function that stand before
// the place? A place is array(file, function, blocks, loads before it, which of
// the function's names it is, how it is used).
function file_loads_before($place, $homes, $any = false)
{
	list($file, $function, $blocks, $before, $at) = $place;
	$read = file_loads_file($file);
	// A screen loads under the condition it asks again further down.
	$any = $any || ($function === '');

	foreach ($read['loads'][$function] ?? array() as $number => $load) {
		$counts = ($number < $before) ? ($any || file_loads_covers($read, $function, $load[0], $blocks, $place[7] ?? array())) : ((($place[5] ?? 0) === FILE_LOADS_ASKED) && file_loads_holds($blocks, $load[0]));

		if ($counts && array_intersect_key($homes, file_loads_reach($load[1]))) {
			return true;
		}
	}

	// A function that loads for the others.
	$calls = &$GLOBALS['file_loads']['calls'][$file][$function];

	if ($calls === null) {
		$loaders = file_loads_index()['loaders'];
		$calls = array();

		foreach ($read['names'][$function] ?? array() as $number => $named) {
			if (($named[0] !== $function) && isset($loaders[$named[0]]) && ($named[3] === FILE_LOADS_CALLED)) {
				$calls[] = array($number, $named[0], $named[1], $named[2]);
			}
		}
	}

	foreach ($calls as $call) {
		if ((($at === PHP_INT_MAX) ? ($call[3] <= $before) : ($call[0] < $at)) && ($any || file_loads_covers($read, $function, $call[2], $blocks, $place[7] ?? array()))) {
			foreach (file_loads_index()['loaders'][$call[1]] as $path) {
				if (array_intersect_key($homes, file_loads_reach($path))) {
					return true;
				}
			}
		}
	}

	return false;
}

// Is one of the files there whenever this file has been loaded ($function '')
// or this function runs? For a file: it loads one, or stands beside one at
// every place it is loaded from. For a function: one is there at every place
// that names it. $state: 'no' what was found not to be, 'open' what is being
// asked, 'again' whether an answer rested on a question that ended in a no.
function file_loads_there($file, $function, $homes, &$state)
{
	$key = ($function === '') ? $file : $function . '()';

	if (isset($state['no'][$key])) {
		return false;
	}

	if (isset($state['open'][$key])) {
		return true;
	}

	if ($function === '') {
		if (array_intersect_key($homes, file_loads_reach($file, empty($state['any'])) + ($state['inside'][$file] ?? array()))) {
			return true;
		}

		// A file with an address of its own has nobody before it.
		$places = (isset($state['alone'][$file]) || isset(file_loads_reach($file)['init.php'])) ? array() : (file_loads_index()['loaded_by'][$file] ?? array());
	} else {
		$places = file_loads_places($function);
	}

	$state['open'][$key] = true;
	$there = (bool) $places;

	foreach ($places as $place) {
		if (!file_loads_at($place, $homes, $state)) {
			$there = false;
			$state['from'][$key] = $place;
			break;
		}
	}

	if (!$there) {
		$state['no'][$key] = true;
		$state['again'] = true;
	}

	return $there;
}

// How a place is reached without the file: the callers up to the one that has
// nobody before it.
function file_loads_way($place, $state)
{
	$way = array();

	for ($step = 0; $step < 12; $step++) {
		$next = ($place[1] !== '') ? ($state['from'][$place[1] . '()'] ?? null) : null;
		$next = $next ?? ($state['from'][$place[0]] ?? null);

		if (($next === null) || in_array($next[0] . ' ' . $next[1] . '()', $way, true)) {
			break;
		}

		$way[] = $next[0] . ' ' . $next[1] . '()';
		$place = $next;
	}

	return $way ? ' (reached from ' . implode(' < ', $way) . ')' : '';
}

// Where a function is called from, or its name given on.
function file_loads_places($function)
{
	$index = file_loads_index();
	$places = array_filter($index['sites'][$function] ?? array(), function ($site) use ($function) {
		return !in_array($site[5], array(FILE_LOADS_ASKED, FILE_LOADS_LOOKED), true) && ($site[1] !== $function);
	});

	foreach ($index['begins'] as $begin) {
		list($name, $blocks, $before, $how, , $end) = $begin[2];

		if (($how !== FILE_LOADS_LOOKED) && (strpos($function, $name) === 0) && (($end === '') || (substr($function, -strlen($end)) === $end)) && (($how === FILE_LOADS_GIVEN) || ($end !== '') || (substr_count($name, '_') > 1))) {
			$places[] = array($begin[0], $begin[1], $blocks, $before, -1, $how);
		}
	}

	return $places;
}

function file_loads_at($place, $homes, &$state)
{
	if (isset($state['loads_for'][$place[1]]) && array_intersect_key($homes, file_loads_reach($state['loads_for'][$place[1]]))) {
		return true;
	}

	return isset($homes[$place[0]]) || file_loads_before($place, $homes, !empty($state['any'])) || file_loads_there($place[0], '', $homes, $state)
		|| (($place[1] !== '') && !strpos($place[1], '::') && file_loads_there($place[0], $place[1], $homes, $state));
}

// The callers of the $apart files' functions, constants and classes that do not
// have the file loaded: array(how many names were looked at, what is missing).
// $loads_for: a function => the file it has loaded before; $groups: a file that
// loads a group => what it reaches; $alone: the files somebody loads by a name
// put together, so nothing of what their other loaders have is there.
function file_loads_missing($apart, $loads_for = array(), $groups = array(), $alone = array(), $any = false)
{
	$index = file_loads_index();
	$GLOBALS['file_loads']['calls'] = array();
	$inside = array();
	$concern = array();
	$missing = array();
	$seen = 0;

	foreach (array_keys($apart) as $file) {
		$concern += array_fill_keys(array_keys(file_loads_file($file)['declared']), $file);
	}

	// A file only a group and its members load stands beside the whole group.
	foreach ($groups as $group => $members) {
		foreach (array_intersect_key($members, $apart) as $member => $true) {
			if (!isset($inside[$member]) && !array_diff_key(array_flip(array_column($index['loaded_by'][$member] ?? array(), 0)), $members, array($group => true))) {
				$inside[$member] = $members;
			}
		}
	}

	$states = array();
	$uses = array();

	foreach ($concern as $name => $home) {
		// A constant several files define is a gate, not a file's own.
		if (($index['defines'][$name] ?? 0) > 1) {
			continue;
		}

		foreach ($index['sites'][$name] ?? array() as $site) {
			$uses[] = array($name, $site);
		}
	}

	foreach ($index['begins'] as $begin) {
		// The names a driver has, in the function that loads the driver.
		if (isset(file_loads_file($begin[0])['by_name'][$begin[1]])) {
			continue;
		}

		foreach (($begin[2][3] !== FILE_LOADS_KEPT) ? array_keys($concern) : array() as $name) {
			if ((strpos((string) $name, $begin[2][0]) === 0) && (($begin[2][5] === '') || (substr($name, -strlen($begin[2][5])) === $begin[2][5]))) {
				$uses[] = array($name, array($begin[0], $begin[1], $begin[2][1], $begin[2][2], -1, $begin[2][3]));
			}
		}
	}

	foreach ($uses as $use) {
		list($name, $site) = $use;
		$homes = $index['homes'][$name];

		if (isset($homes[$site[0]])) {
			continue;
		}

		// A list that names the file beside the function.
		if (($site[5] === FILE_LOADS_KEPT) && array_intersect_key($homes, file_loads_file($site[0])['paths'][$site[1]] ?? array())) {
			continue;
		}

		$seen++;
		$key = implode(' ', array_keys($homes));
		$state = $states[$key] ?? array('no' => array(), 'loads_for' => $loads_for, 'inside' => $inside, 'alone' => $alone, 'any' => $any);

		do {
			$state['open'] = array();
			$state['again'] = false;
			$there = file_loads_at($site, $homes, $state);
		} while ($there && $state['again']);

		$states[$key] = $state;

		if (!$there) {
			$missing[] = $site[0] . ' ' . $site[1] . '() names ' . $name . ' of ' . basename($concern[$name]);
			$GLOBALS['file_loads']['way'][end($missing)] = file_loads_way($site, $state);
		}
	}

	$missing = array_values(array_unique($missing));
	sort($missing);

	return array($seen, $missing);
}
