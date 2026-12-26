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

// What a PHP file declares, loads and names, by the function it stands in
// ('' outside functions): 'declared' name => true, 'loads' function => list of
// array(blocks, path under pinegrap/), 'names' function => list of array(name,
// blocks, how many loads stand before it). A name is a call, a constant or a
// string that could be a callback; 'begins' the names put together of a string
// and something else, where they are called or asked for. The blocks it stands
// in are kept, so that what one branch loads is not counted for another.
function file_loads_read($path)
{
	$tokens = array_values(array_filter(token_get_all((string) file_get_contents($path)), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$out = array('declared' => array(), 'loads' => array(), 'names' => array(), 'begins' => array());
	$function = '';
	$pending = null;
	$blocks = array();
	$ends = -1;
	$lists = array();

	foreach ($tokens as $at => $token) {
		if (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
			if (($pending !== null) && ($token === '{')) {
				$function = $pending;
				$pending = null;
				$ends = count($blocks);
			}

			// "Load it unless it is there" leaves it loaded after the block.
			$blocks[] = preg_match('/if\(!function_exists\([^()]+\)(?:&&[^{};]+)?\)$/', file_loads_text($tokens, $at, 24)) ? 0 : $at;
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
		}

		$own = ($pending !== null) ? $pending : $function;
		$before = $tokens[$at - 1] ?? null;
		$member = is_array($before) && in_array($before[0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON), true);

		if (($token[0] === T_FUNCTION) && ($own === '')) {
			$name = ($tokens[$at + 1] === '&') ? $tokens[$at + 2] : $tokens[$at + 1];

			// A method is loaded with its class.
			if (is_array($name) && ($name[0] === T_STRING)) {
				$pending = strtolower($name[1]);
				$out['declared'] += !$blocks ? array($pending => true) : array();
			}
		} elseif (($token[0] === T_CLASS) && ($own === '') && is_array($tokens[$at + 1]) && ($tokens[$at + 1][0] === T_STRING)) {
			$out['declared'][strtolower($tokens[$at + 1][1])] = true;
		} elseif (in_array($token[0], array(T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE), true)) {
			$here = '';
			$up = '';

			for ($next = $at + 1, $file = ''; isset($tokens[$next]) && ($tokens[$next] !== ';'); $next++) {
				$file .= (is_array($tokens[$next]) && ($tokens[$next][0] === T_CONSTANT_ENCAPSED_STRING)) ? substr($tokens[$next][1], 1, -1) : '';
				$up .= (is_array($tokens[$next]) && ($tokens[$next][1] === 'dirname')) ? 'x' : '';
				$here = (is_array($tokens[$next]) && in_array($tokens[$next][0], array(T_FILE, T_DIR), true)) ? $path . (($tokens[$next][0] === T_DIR) ? '/' : '') : $here;
			}

			// Named from its own place: dirname(__FILE__) . '/beside.php'.
			for ($here = ($here !== '') && (substr($here, -1) === '/') ? dirname($here) : $here; ($here !== '') && ($up !== ''); $up = substr($up, 1)) {
				$here = dirname($here);
			}

			// A loader that walks a list of files loads all of them.
			if (($file === '') && ($own !== '')) {
				$out['loads'][$own] = array_merge($out['loads'][$own] ?? array(), array_map(function ($path) use ($blocks) {
					return array(array_slice($blocks, 0, 1), ltrim($path, '/'));
				}, $lists[$own] ?? array()));
			}

			if (substr($file, -4) === '.php') {
				$root = dirname(__DIR__, 2) . '/pinegrap';
				$beside = is_file(dirname($path) . $file) ? substr(dirname($path) . $file, strlen($root)) : $file;
				$beside = (($here !== '') && is_file($here . $file)) ? substr($here . $file, strlen($root)) : $beside;
				$load = ltrim((($here === '') && is_file($root . $file)) ? $file : $beside, '/');

				while (preg_match('~[^/]+/\.\./~', $load)) {
					$load = preg_replace('~[^/]+/\.\./~', '', $load, 1);
				}

				$out['loads'][$own][] = array($blocks, $load);
			}
		} elseif (($token[0] === T_STRING) && !$member && !(is_array($before) && in_array($before[0], array(T_FUNCTION, T_CLASS), true))) {
			$name = strtolower($token[1]);

			if (($name === 'define') && ($own === '') && is_array($tokens[$at + 2] ?? null)) {
				$out['declared'][strtolower(trim($tokens[$at + 2][1], '\'"'))] = true;
			}

			if (preg_match('/^[a-z][a-z0-9]*_/', $name)) {
				$out['names'][$own][] = array($name, $blocks, count($out['loads'][$own] ?? array()));
			}
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('~^.(/includes/[a-z0-9_/]+\.php).$~', $token[1], $string)) {
			$lists[$own][] = $string[1];
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && (($tokens[$at + 1] ?? null) === '.') && preg_match('/^[\'"]([a-z][a-z0-9]*_[a-z0-9_]*)[\'"]$/i', $token[1], $string)
			&& preg_match('/(?:call_user_func|call_user_func_array|function_exists|is_callable|defined|constant)\($/i', file_loads_text($tokens, $at, 2))) {
			// A name put together: any that begins so may be the one called.
			$out['begins'][$own][] = array(strtolower($string[1]), $blocks, count($out['loads'][$own] ?? array()));
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('/^[\'"]([a-z][a-z0-9]*_[a-z0-9_]+)[\'"]$/i', $token[1], $string)) {
			// "Load it unless it is there": the load may stand in the block that
			// follows, but it has to be there.
			$asks = (bool) preg_match('/if\(!function_exists\($/', file_loads_text($tokens, $at, 5));

			$out['names'][$own][] = array(strtolower($string[1]), $blocks, count($out['loads'][$own] ?? array()), $asks);
		}
	}

	return $out;
}

function file_loads_text($tokens, $at, $count)
{
	return implode('', array_map(function ($token) {
		return is_array($token) ? $token[1] : $token;
	}, array_slice($tokens, max(0, $at - $count), min($at, $count))));
}

// Does what stands in these blocks run before what stands in those?
function file_loads_holds($blocks, $inner)
{
	while ($blocks && (end($blocks) === 0)) {
		array_pop($blocks);
	}

	return array_slice($inner, 0, count($blocks)) === $blocks;
}

// The files a file loads when it is included, itself among them.
function file_loads_reach($file)
{
	static $reach = array();

	if (!isset($reach[$file])) {
		$reach[$file] = array($file => true);

		for ($queue = array($file); $queue;) {
			foreach (file_loads_file(array_pop($queue))['loads'][''] ?? array() as $load) {
				if (!isset($reach[$file][$load[1]])) {
					$reach[$file][$load[1]] = true;
					$queue[] = $load[1];
				}
			}
		}
	}

	return $reach[$file];
}

function file_loads_file($file)
{
	static $read = array();

	if (!isset($read[$file])) {
		$path = dirname(__DIR__, 2) . '/pinegrap/' . $file;
		$read[$file] = is_file($path) ? file_loads_read($path) : array('declared' => array(), 'loads' => array(), 'names' => array(), 'begins' => array());
	}

	return $read[$file];
}

// The callers of the $apart files' functions, constants and classes that do not
// load the file first: array(how many names were looked at, what is missing).
// $loads_for: a function => the file it has loaded before; $groups: a file that
// loads a group => what it reaches; $alone: the files somebody loads by a name
// put together, so nothing of what their other loaders have is there.
function file_loads_missing($apart, $loads_for = array(), $groups = array(), $alone = array())
{
	$root = dirname(__DIR__, 2) . '/pinegrap/';
	$home = array();

	foreach (array_keys($apart) as $file) {
		$home += array_fill_keys(array_keys(file_loads_file($file)['declared']), $file);
	}

	$inside = array();
	$loaded_by = array();
	$loaders = array();
	$missing = array();
	$seen = 0;
	$files = array();
	$walk = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), function ($item) use ($root) {
		return !in_array(substr($item->getPathname(), strlen($root)), array('data', 'vendor', 'includes/local'), true);
	}));

	foreach ($walk as $item) {
		$file = substr($item->getPathname(), strlen($root));

		if (($item->getExtension() === 'php') && preg_match('/\b[a-zA-Z][a-zA-Z0-9]*_/', (string) file_get_contents($item->getPathname()))) {
			$files[] = $file;

			foreach (file_loads_file($file)['loads'] as $function => $loads) {
				foreach ($loads as $load) {
					$loaded_by[$load[1]][$file] = true;

					if (($function !== '') && file_loads_holds($load[0], array_slice($load[0], 0, 1))) {
						$loaders[$function][] = $load[1];
					}
				}
			}
		}
	}

	// A loader that calls another loads what that one does.
	for ($round = 0; $round < 2; $round++) {
		foreach ($files as $file) {
			foreach (file_loads_file($file)['names'] as $function => $names) {
				foreach (($function !== '') ? $names : array() as $call) {
					if ((count($call) === 3) && ($call[0] !== $function) && isset($loaders[$call[0]]) && file_loads_holds($call[1], array_slice($call[1], 0, 1))) {
						$loaders[$function] = array_values(array_unique(array_merge($loaders[$function] ?? array(), $loaders[$call[0]])));
					}
				}
			}
		}
	}

	// A file only a group and its members load stands beside the whole group.
	foreach ($groups as $group => $members) {
		foreach (array_intersect_key($members, $apart) as $member => $true) {
			if (!array_diff_key($loaded_by[$member] ?? array(), $members, array($group => true))) {
				$inside[$member] = ($inside[$member] ?? array()) ? $inside[$member] : $members;
			}
		}
	}

	foreach ($files as $file) {
		$read = file_loads_file($file);
		$beside = file_loads_reach($file) + ($inside[$file] ?? array());

		// A file only others load stands beside what each of them has.
		if (!empty($loaded_by[$file]) && !isset($alone[$file])) {
			$with = array_map('file_loads_reach', array_keys($loaded_by[$file]));
			$beside += (count($with) > 1) ? call_user_func_array('array_intersect_key', $with) : $with[0];
		}

		$all = $read['names'];

		foreach ($read['begins'] as $function => $begins) {
			foreach ($begins as $begin) {
				foreach (array_keys($home) as $name) {
					if (strpos((string) $name, $begin[0]) === 0) {
						$all[$function][] = array($name, $begin[1], $begin[2]);
					}
				}
			}
		}

		foreach ($all as $function => $names) {
			foreach ($names as $named) {
				list($name, $blocks, $before) = $named;

				if (!isset($home[$name]) || isset($beside[$home[$name]]) || isset($read['declared'][$name])) {
					continue;
				}

				$seen++;
				$loaded = isset($loads_for[$function]) ? file_loads_reach($loads_for[$function]) : array();
				$loads = array_slice($read['loads'][$function] ?? array(), 0, $before);

				// A function that loads for the others.
				foreach ($names as $call) {
					if ($call === $named) {
						break;
					}

					foreach (($call[0] !== $function) ? ($loaders[$call[0]] ?? array()) : array() as $path) {
						$loads[] = array($call[1], $path);
					}
				}

				if (!empty($named[3])) {
					foreach (array_slice($read['loads'][$function] ?? array(), $before) as $load) {
						$loaded += file_loads_holds($blocks, $load[0]) ? file_loads_reach($load[1]) : array();
					}
				}

				foreach ($loads as $load) {
					$loaded += file_loads_holds($load[0], $blocks) ? file_loads_reach($load[1]) : array();
				}

				if (!isset($loaded[$home[$name]])) {
					$missing[] = $file . ' ' . $function . '() names ' . $name . ' of ' . basename($home[$name]);
				}
			}
		}
	}

	return array($seen, array_values(array_unique($missing)));
}
