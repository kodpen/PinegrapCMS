<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the whole product at once: which files are there for certain at every
 * place that names a function, a constant or a class. tests/helpers/file_loads.php
 * asks that of a few files; here the answer is worked out once for each
 * function and shared by all that call it, so every file can be asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/file_loads.php';
require_once dirname(__DIR__, 2) . '/pinegrap/includes/workspace/parts.php';

// A file with an address of its own.
function file_loads_all_door($file)
{
	// router.php alone runs get_file.php: called by its address it ends at once.
	if ((strpos($file, 'includes/') === 0) || ($file === 'get_file.php')) {
		return false;
	}

	// A file beside the screens that only declares stands with who loads it.
	$doors = &$GLOBALS['file_loads']['doors'];

	if ($doors === null) {
		$doors = array('init.php' => true, 'router.php' => true);

		// Whatever includes init.php, itself or through another.
		for ($queue = array('init.php'); $queue;) {
			foreach (file_loads_index()['loaded_by'][array_pop($queue)] ?? array() as $place) {
				if (($place[1] === '') && !isset($doors[$place[0]])) {
					$doors[$place[0]] = true;
					$queue[] = $place[0];
				}
			}
		}
	}

	return isset($doors[$file]) || empty(file_loads_index()['loaded_by'][$file]);
}

// A set of files is a string with a bit for each file.
function file_loads_all_bits($files)
{
	$all = &$GLOBALS['file_loads']['bit'];
	$copies = &$GLOBALS['file_loads']['copies'];

	// A function several files declare has a bit of its own, which each of them
	// brings: one way may have it of get_file.php, another of core.php.
	if ($all === null) {
		$all = array_flip(file_loads_files());
		$copies = array();

		foreach (file_loads_index()['homes'] as $name => $homes) {
			if (count($homes) > 1) {
				$all['=' . $name] = count($all);

				foreach ($homes as $home => $true) {
					$copies[$home][] = $all['=' . $name];
				}
			}
		}
	}

	$bits = str_repeat("\0", (count($all) >> 3) + 1);

	foreach ($files as $file => $true) {
		foreach (isset($all[$file]) ? array_merge(array($all[$file]), $copies[$file] ?? array()) : array() as $at) {
			$bits[$at >> 3] = chr(ord($bits[$at >> 3]) | (1 << ($at & 7)));
		}
	}

	return $bits;
}

// What a file leaves loaded for certain, itself among it.
function file_loads_all_reach($file)
{
	$reach = &$GLOBALS['file_loads']['reach_bits'];

	if ($reach === null) {
		$reach = array();
		$loads = array();

		foreach (file_loads_files() as $one) {
			$reach[$one] = file_loads_all_bits(array($one => true));

			foreach (file_loads_file($one)['loads'][''] ?? array() as $load) {
				if (file_loads_holds($load[0], array())) {
					$loads[$one][$load[1]] = true;
				}
			}
		}

		do {
			$again = false;

			foreach ($loads as $one => $files) {
				$bits = $reach[$one];

				foreach ($files as $load => $true) {
					$bits |= $reach[$load] ?? $GLOBALS['file_loads']['none'];
				}

				$again = $again || ($bits !== $reach[$one]);
				$reach[$one] = $bits;
			}
		} while ($again);
	}

	return $reach[$file] ?? $GLOBALS['file_loads']['none'];
}

// Who calls the names a function keeps in a table, when that is not the one
// that asks for the table: the function's name, '' for the others.
function file_loads_all_caller($function)
{
	if (preg_match('/^(?:api_schema|(?:api|ws|erp|translate)_(?:.*_)?routes)$/', $function)) {
		return 'api_run';
	}

	if ($function === 'api_openapi_objects') {
		return 'api_openapi_components';
	}

	return ($function === 'pg_panel_actions') ? 'pg_panel_dispatch' : '';
}

// The declared names that begin so.
function file_loads_all_beginning($start)
{
	$names = &$GLOBALS['file_loads']['sorted'];

	if ($names === null) {
		$names = array_map('strval', array_keys(file_loads_index()['homes']));
		sort($names, SORT_STRING);
	}

	for ($low = 0, $high = count($names); $low < $high;) {
		$middle = ($low + $high) >> 1;

		if (strcmp($names[$middle], $start) < 0) {
			$low = $middle + 1;
		} else {
			$high = $middle;
		}
	}

	for ($found = array(); isset($names[$low]) && (strpos($names[$low], $start) === 0); $low++) {
		$found[] = $names[$low];
	}

	return $found;
}

// What a loader that is given a written-out word loads: ws_part('job'),
// pg_api_panel_require('scopes'); null for any other call.
function file_loads_all_word($function, $word)
{
	// A part of the Workspace stands for the module: what its doors reach is
	// read by tests/workspace_parts_test.php.
	if ($function === 'ws_part') {
		$bits = file_loads_all_reach('includes/workspace/bootstrap.php');

		foreach (ws_parts()[$word]['files'] ?? array() as $file) {
			$bits |= file_loads_all_reach('includes/workspace/' . $file . '.php');
		}

		return $bits;
	}

	if ($word === '') {
		return null;
	} else {
		$files = array();

		foreach ($GLOBALS['file_loads']['words'][$function] ?? array() as $folder) {
			$files[] = $folder[0] . $word . $folder[1];
		}
	}

	$bits = $files ? $GLOBALS['file_loads']['none'] : null;

	foreach ($files as $file) {
		$bits |= in_array($file, file_loads_files(), true) ? file_loads_all_reach($file) : $GLOBALS['file_loads']['none'];
	}

	return $bits;
}

// The one file that declares it; '' when it is not one.
function file_loads_all_home($name)
{
	$homes = file_loads_index()['homes'][$name] ?? array();

	return (count($homes) === 1) ? (string) key($homes) : '';
}

// What the function's own lines before a place have loaded, and the files that
// were there already: array(set, files).
function file_loads_all_before($place, $loaders)
{
	list($file, $function, $blocks, $before, $at) = $place;
	$how = $place[5] ?? FILE_LOADS_CALLED;
	$here = $place[7] ?? array();
	$read = file_loads_file($file);
	$own = &$GLOBALS['file_loads']['all_calls'][$file][$function];

	// The loads and the calls of loaders in the order they stand, and whether
	// the function asks something that says a file is there.
	if ($own === null) {
		$own = array(array(), array(), array(), array(), false);

		foreach ($read['loads'][$function] ?? array() as $load) {
			$own[0][] = array($load[0], file_loads_all_reach($load[1]));
		}

		foreach ($read['names'][$function] ?? array() as $number => $named) {
			$own[4] = $own[4] || ($named[3] === FILE_LOADS_LOOKED) || ($named[3] === FILE_LOADS_ASKED) || isset($GLOBALS['file_loads']['yes'][$named[0]]) || isset($GLOBALS['file_loads']['drivers'][$named[0]]);

			if (($named[0] === $function) || ($named[3] !== FILE_LOADS_CALLED)) {
				continue;
			}

			$word = file_loads_all_word($named[0], $named[7] ?? '');

			if (isset($loaders[$named[0]]) || ($word !== null)) {
				$own[1][] = array($named[1], ($loaders[$named[0]] ?? $GLOBALS['file_loads']['none']) | (string) $word, $number, $named[2], $named[11]);
			}
		}

		// if (...) { one load } else { another }: what both bring is there.
		foreach ($read['elses'] as $else => $if) {
			$both = array($if => null, $else => null);

			foreach (array_merge($own[0], $own[1]) as $one) {
				$block = end($one[0]);

				if ($one[0] && array_key_exists($block, $both)) {
					$both[$block] = ($both[$block] === null) ? $one[1] : ($both[$block] | $one[1]);
					$around = array_slice($one[0], 0, -1);
				}
			}

			if (($both[$if] !== null) && ($both[$else] !== null)) {
				$own[3][] = array($around, $both[$if] & $both[$else], $else);
			}
		}
	}

	$bits = $GLOBALS['file_loads']['none'];

	if (!$own[0] && !$own[1] && !$own[4]) {
		return array($bits, array());
	}

	$asked = $here;

	foreach ($blocks as $block) {
		$asked = array_merge($asked, $read['asks'][$block] ?? array());
	}

	foreach ($read['leaves'][$function] ?? array() as $leave) {
		if (($leave[2] < ($place[11] ?? -1)) && file_loads_holds($leave[0], $blocks)) {
			$asked = array_merge($asked, $leave[1]);
		}
	}

	// A variable that holds an answer says what the answer said.
	foreach ($asked as $part) {
		$sets = preg_match('/^(?:\(?(?:int|bool|array)\)?)?(?:!empty\(|count\(|is_array\()?(\$\w+)\)?(?:>0|!==?(?:null|false|\'\'|0|array\(\)))?$/i', $part, $name) ? array_values(array_filter($read['sets'][$function][$name[1]] ?? array(), function ($set) {
			return !$set[1];
		})) : array();

		if (count($sets) === 1) {
			$asked = array_merge($asked, $sets[0][2]);
		}
	}

	$calls = 0;
	$self = -1;
	$beside = array();

	foreach ($own[1] as $call) {
		// What a call is given runs before it.
		if (($at === PHP_INT_MAX) ? ($call[3] > $before) : (($call[2] >= $at) && ($call[4] >= ($place[10] ?? -1)))) {
			break;
		}

		$self = ($call[2] === $at) ? $calls : $self;

		$calls++;
	}

	// Places of one block between the same loads have the same.
	$key = ($own[3] ? ($place[11] ?? -1) : '') . ' ' . $before . ' ' . $calls . ' ' . $self . ' ' . implode(',', $blocks) . ' ' . implode("\n", $asked) . (($how === FILE_LOADS_ASKED) ? '?' : '');

	if (isset($own[2][$key])) {
		return $own[2][$key];
	}

	$ahead = array_slice($own[1], 0, $calls);
	unset($ahead[$self]);

	foreach (array_merge(array_slice($own[0], 0, $before), $ahead) as $one) {
		if ((($bits | $one[1]) !== $bits) && (file_loads_covers($read, $function, $one[0], $blocks, $asked))) {
			$bits |= $one[1];
		}
	}

	foreach ($own[3] as $one) {
		if (($one[2] < ($place[11] ?? -1)) && !in_array($one[2], $blocks, true) && file_loads_holds($one[0], $blocks)) {
			$bits |= $one[1];
		}
	}

	// What the way here has asked: function_exists('one'), or a question that
	// loads before it says yes.
	foreach ($asked as $part) {
		if (preg_match('/^(?:function_exists|is_callable|class_exists|defined)\(.(\w+).(?:,(?:true|false))?\)$/i', $part, $name)) {
			if ($home = file_loads_all_home(strtolower($name[1]))) {
				$bits |= file_loads_all_reach($home);
				$beside[$home] = $home;
			} elseif (count(file_loads_index()['homes'][strtolower($name[1])] ?? array()) > 1) {
				$bits |= file_loads_all_bits(array('=' . strtolower($name[1]) => true));
			}
		} elseif (preg_match('/^(\w+)\(/', $part, $name) && !preg_match('/[^!]==?=?(?:null|false|\'\'|0|array\(\))$/i', $part)) {
			$bits |= $GLOBALS['file_loads']['yes'][strtolower($name[1])] ?? $GLOBALS['file_loads']['none'];

			// pg_payment_load('stripe'): the driver of that name.
			if (preg_match('/^\w+\(.(\w+).\)/', $part, $word)) {
				foreach ($GLOBALS['file_loads']['drivers'][strtolower($name[1])] ?? array() as $folder) {
					$bits |= is_file(dirname(__DIR__, 2) . '/pinegrap/' . $folder . $word[1] . '.php') ? file_loads_all_reach($folder . $word[1] . '.php') : $GLOBALS['file_loads']['none'];
				}
			}
		}
	}

	foreach (($how === FILE_LOADS_ASKED) ? array_slice($own[0], $before) : array() as $one) {
		$bits |= file_loads_holds($blocks, $one[0]) ? $one[1] : $GLOBALS['file_loads']['none'];
	}

	$own[2][$key] = array($bits, $beside);

	return $own[2][$key];
}

// All that is there at a place.
function file_loads_all_at($place, $there, $alone = false)
{
	$bits = $place[2] | ($there[$place[1]] ?? $GLOBALS['file_loads']['none']);

	if (($place[0] !== '') && !$alone && isset($there[$place[0]])) {
		$bits |= $there[$place[0]];
	}

	foreach ($place[3] as $file) {
		$bits |= $there[$file] ?? $GLOBALS['file_loads']['none'];
	}

	return $bits;
}

// The function as it stands in this file: each copy of one has its own ways.
function file_loads_all_node($function, $file)
{
	$homes = file_loads_index()['homes'][$function] ?? array();

	return $function . '()' . (((count($homes) > 1) && isset($homes[$file])) ? $file : '');
}

// Every place that names something whose file may not be there:
// array(how many places were read, 'file function() -> module' => names).
function file_loads_all_missing()
{
	// Millions of small arrays and no cycle among them.
	$collects = gc_enabled();
	gc_disable();
	$index = file_loads_index();
	$none = $GLOBALS['file_loads']['none'] = file_loads_all_bits(array());
	$every = str_repeat("\xff", strlen($none));
	$loaders = array();

	$GLOBALS['file_loads']['words'] = array();
	$GLOBALS['file_loads']['sorted'] = null;
	$in_folder = array();

	foreach (file_loads_files() as $file) {
		$in_folder[dirname($file) . '/'][] = $file;
		$in_folder[dirname($file, 2) . '/'][] = $file;
	}

	// render() draws the template each call names first.
	$drawn = array();

	foreach (array_unique(array_column($index['sites']['render'] ?? array(), 0)) as $file) {
		preg_match_all('/\brender\(\s*array\(\s*\'template\'\s*=>\s*\'(\w+\.php)\'/', file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $named);

		foreach ($named[1] as $one) {
			$drawn['includes/templates/' . $one] = true;
		}
	}

	foreach (file_loads_files() as $file) {
		$read = file_loads_file($file);

		foreach ($read['folders'] as $function => $folders) {
			$GLOBALS['file_loads']['words'][$function] = $folders;

			// The words it is given say which files those are.
			$given = array();

			foreach ($index['sites'][$function] ?? array() as $site) {
				if (($site[9] ?? '') !== '') {
					foreach ($folders as $folder) {
						$given[$folder[0] . $site[9] . $folder[1]][] = $site;
					}
				}
			}

			if ($given) {
				foreach ($index['loaded_by'] as $one => $places) {
					$index['loaded_by'][$one] = array_values(array_filter($places, function ($place) use ($file, $function) {
						return ($place[0] !== $file) || ($place[1] !== (string) $function) || !isset($place[5]) && ($place[4] !== PHP_INT_MAX);
					}));
				}

				foreach ($given as $one => $sites) {
					$index['loaded_by'][$one] = array_merge($index['loaded_by'][$one] ?? array(), $sites);
				}
			}
		}

		// A driver may be any file of the folder its loader names. Two name it
		// in their list of drivers.
		$rooms_of = array_diff_key(array_intersect_key($read['rooms'], $read['by_name']), $read['folders']);

		foreach (array('pg_payment_load' => 'includes/payments/', 'pg_import_reader_load' => 'includes/import/') as $function => $folder) {
			if (isset($read['by_name'][$function])) {
				$rooms_of[$function][] = array($folder, '', array(), PHP_INT_MAX);
			}
		}

		foreach ($rooms_of as $function => $rooms) {
			foreach ($rooms as $room) {
				$GLOBALS['file_loads']['drivers'][$function][] = $room[0] . $room[1];

				foreach (($room[0] !== 'includes/') ? ($in_folder[$room[0]] ?? array()) : array() as $one) {
					if ((strpos($one, $room[0] . $room[1]) === 0) && ((($room[4] ?? '') === '') || (substr($one, -strlen($room[4])) === $room[4])) && !(($room[1] === '') && in_array($room[0], array('includes/fn/', 'includes/workspace/'), true)) && (($function !== 'render') || isset($drawn[$one]))) {
						$index['loaded_by'][$one][] = array($file, (string) $function, $room[2], $room[3], PHP_INT_MAX);
					}
				}
			}
		}
	}

	foreach ($index['loaders'] as $function => $paths) {
		$loaders[$function] = $none;

		foreach ($paths as $path) {
			$loaders[$function] |= file_loads_all_reach($path);
		}
	}

	// A loader that gives another a word: pg_api_panel_require('scopes').
	foreach (array_keys($GLOBALS['file_loads']['words'] + array('ws_part' => true)) as $given) {
		foreach ($index['sites'][$given] ?? array() as $site) {
			if (($site[1] !== '') && ($site[5] === FILE_LOADS_CALLED) && !$site[6] && file_loads_holds($site[2], array_slice($site[2], 0, 1))) {
				$loaders[$site[1]] = ($loaders[$site[1]] ?? $none) | (file_loads_all_word($given, $site[9]) ?? $none);
			}
		}
	}

	// What a function has loaded when its answer is not a no: what stands before
	// every return that says something.
	$GLOBALS['file_loads']['yes'] = array();

	$ask = array();

	foreach (file_loads_files() as $file) {
		foreach (file_loads_file($file)['returns'] as $function => $true) {
			$ask[$file][$function] = true;
		}
	}

	// Again for those that call one that was found.
	for ($round = 0; $ask && ($round < 3); $round++) {
		$found = array();

		foreach ($ask as $file => $functions) {
			$read = file_loads_file($file);

			foreach ($functions as $function => $true) {
				$statics = $read['statics'][$function] ?? array();
				$returns = $read['returns'][$function];
				$bits = null;
				$first = array();
				unset($GLOBALS['file_loads']['all_calls'][$file][$function]);

				// The first time, as a static keeps the answer.
				foreach ($statics as $static) {
					array_push($first, $static . '===null', '!isset(' . $static . ')', '!' . $static);
				}

				foreach ($returns as $return) {
					if ($statics && array_intersect($return[1], $statics) && ($return !== end($returns))) {
						continue;
					}

					$there = file_loads_all_before(array($file, (string) $function, $return[0], $return[2], $return[3], FILE_LOADS_CALLED, false, $first ? array_merge($return[1], $first) : $return[1], true, '', -1, $return[4]), $loaders)[0];
					$bits = ($bits === null) ? $there : ($bits & $there);

					if ($bits === $none) {
						break;
					}
				}

				if (($bits !== null) && ($bits !== $none) && ($bits !== ($GLOBALS['file_loads']['yes'][$function] ?? null))) {
					$GLOBALS['file_loads']['yes'][$function] = $bits;
					$found[] = $function;
				}
			}
		}

		$ask = array();

		foreach ($found as $function) {
			foreach ($index['sites'][$function] ?? array() as $site) {
				if (isset(file_loads_file($site[0])['returns'][$site[1]])) {
					$ask[$site[0]][$site[1]] = true;
				}
			}
		}
	}

	$GLOBALS['file_loads']['all_calls'] = array();

	// The places as array(node of the function, node of the file, what stands
	// loaded there by the function's own lines).
	$place_of = function ($place) use ($loaders) {
		list($bits, $beside) = file_loads_all_before($place, $loaders);

		return array((($place[1] === '') || strpos($place[1], '::')) ? '' : file_loads_all_node($place[1], $place[0]), $place[0], $bits | (($place[1] === '') ? file_loads_all_bits(array($place[0] => true)) : file_loads_all_reach($place[0])), $beside);
	};
	// The routes of a module are there once its file is.
	$module_of = array();

	foreach (file_loads_file('includes/api/modules.php')['paths']['api_modules'] ?? array() as $file => $true) {
		$module_of[dirname($file)][] = $file;
	}

	// What stands as a key, is compared or listed somewhere is a word: a table,
	// a kind of record, an action called as a function is.
	$words = array();

	foreach (file_loads_files() as $file) {
		$words += file_loads_file($file)['words'];
	}

	$into = array();
	$uses = array();

	foreach ($index['sites'] as $name => $sites) {
		$homes = $index['homes'][$name];

		foreach ($sites as $site) {
			if (($site[5] === FILE_LOADS_KEPT) && isset($words[$name]) && !in_array($site[9], array('handler', 'function', 'source'), true)) {
				continue;
			}

			$place = $place_of($site);

			$caller = ($site[5] === FILE_LOADS_KEPT) ? file_loads_all_caller($site[1]) : '';

			if ($caller !== '') {
				if (in_array($site[9], array('handler', 'idempotency_restore', 'mcp_look'), true) || ($caller === 'api_openapi_components')) {
					$beside = array_merge(array($site[0]), $module_of[dirname($site[0])] ?? array());
					$bits = $none;

					foreach ($beside as $file) {
						$bits |= file_loads_all_reach($file);
					}

					$into[$name . '()'][] = array($caller . '()', key($index['homes'][$caller]), $bits, $beside);
				}
			} elseif (!in_array($site[5], array(FILE_LOADS_ASKED, FILE_LOADS_LOOKED), true) && ($site[1] !== (string) $name) && $site[8]) {
				// A file's own copy, or that of whichever file is there.
				foreach (isset($homes[$site[0]]) ? array($site[0]) : array_keys($homes) as $home) {
					$into[file_loads_all_node((string) $name, $home)][] = $place;
				}
			}

			// A name kept in a table is loaded by who calls it: a module of
			// includes/fn/ stands beside its name, the others' tables hold words too.
			if (($site[5] === FILE_LOADS_KEPT) && ((strpos((string) key($homes), 'includes/fn/') !== 0) || array_intersect_key($homes, file_loads_file($site[0])['paths'][$site[1]] ?? array()))) {
				continue;
			}

			// Whether the ERP, the Workspace or the API is there is a question a
			// guard may ask; a module of includes/fn/ and a function of the file
			// manager, the settings or the translation is loaded instead.
			if (in_array($site[5], array(FILE_LOADS_LOOKED, FILE_LOADS_ASKED), true) && (strpos((string) key($homes), 'includes/fn/') !== 0)
				&& !(preg_match('~^includes/(?:explorer|settings|translate)/~', (string) key($homes)) && isset(file_loads_file((string) key($homes))['functions'][$name]))) {
				continue;
			}

			// functions.php loads the module itself: the guard is of a line that
			// also runs before it (the firewall's own page).
			if (in_array($site[5], array(FILE_LOADS_LOOKED, FILE_LOADS_ASKED), true) && ((file_loads_all_reach('functions.php') & file_loads_all_bits($homes)) !== $none)) {
				continue;
			}

			// A constant or a class called as a function is.
			if (($site[5] === FILE_LOADS_CALLED) && !$site[8] && isset(file_loads_file((string) key($homes))['functions'][$name])) {
				continue;
			}

			// Only a table of handlers names a function of a module outside.
			if (($site[5] === FILE_LOADS_KEPT) && !in_array($site[9], array('function', 'source'), true) && (strpos((string) key($homes), 'includes/fn/') !== 0)) {
				continue;
			}

			// A setting an entry file defines is not a file's own.
			if (!isset($homes[$site[0]]) && (($index['defines'][$name] ?? 0) < 2) && !(isset($index['defines'][$name]) && file_loads_all_door(key($homes))) && ($caller === '')) {
				$uses[] = array((string) $name, $site, $place);
			}
		}
	}

	$begun = array();

	foreach ($index['begins'] as $begin) {
		list($start, $blocks, $before, $how, , $end) = $begin[2];

		if (($how === FILE_LOADS_LOOKED)) {
			continue;
		}

		$place = null;

		foreach (file_loads_all_beginning($start) as $name) {
			$homes = $index['homes'][$name];

			if  (!isset($into[$name . '()']) && (($end === '') || (substr($name, -strlen($end)) === $end)) && (($how === FILE_LOADS_GIVEN) || ($end !== '') || (substr_count($start, '_') > 1))) {
				$place = $place ?? $place_of(array($begin[0], $begin[1], $blocks, $before, -1, $how));
				$begun[$name . '()'][] = $place;
			}
		}
	}

	$into += $begun;
	foreach ($index['loaded_by'] as $file => $places) {
		// A file with an address of its own has nobody before it.
		if (file_loads_all_door($file)) {
			continue;
		}

		foreach ($places as $place) {
			$one = $place_of($place);

			// functions.php or a bootstrap: what it loads runs once it is through.
			if (($place[1] === '') && (($place[0] === 'functions.php') || !file_loads_all_door($place[0]))) {
				$one[2] |= file_loads_all_reach($place[0]);
			}

			$into[$file][] = $one;
		}
	}

	// What is there at every place a function is called from or a file loaded
	// from: all at first, less what one of the places lacks, until it stands.
	// A module of the API is asked by its prefix and a word (translate_api_routes()).
	// A function nobody names runs on no way that is read: it takes nothing from
	// what it calls, and has what its file has.
	$modules = file_loads_file('includes/api/modules.php')['paths']['api_modules'] ?? array();
	$nobody = array();

	foreach (file_loads_files() as $file) {
		foreach (array_keys(file_loads_file($file)['names'] + file_loads_file($file)['loads']) as $function) {
			if (($function !== '') && !strpos($function, '::') && !isset($into[$node = file_loads_all_node((string) $function, $file)])) {
				if (isset($modules[$file])) {
					$into[$node][] = array('api_module_contributions()', 'includes/api/modules.php', $none, array());
				} else {
					$nobody[$node] = true;
				}
			}
		}
	}

	$there = array_fill_keys(array_keys($into), $every);

	foreach ($nobody as $node => $true) {
		$there[$node] = $every;
	}
	$asks = array();

	foreach ($into as $node => $places) {
		$one = array();

		foreach ($places as $place) {
			$one[$place[0] . '|' . $place[1] . '|' . $place[2] . implode('|', $place[3])] = $place;
		}

		$into[$node] = array_values($one);

		foreach ($one as $place) {
			foreach (array_merge(array($place[1]), $place[3]) as $file) {
				$asks[$file][$node] = true;
			}

			if ($place[0] !== '') {
				$asks[$place[0]][$node] = true;
			}
		}
	}

	for ($queue = array_fill_keys(array_keys($into), true); $queue;) {
		$next = array();

		foreach ($queue as $node => $true) {
			$bits = $there[$node];

			foreach ($into[$node] as $place) {
				$bits &= file_loads_all_at($place, $there);
			}

			if ($bits !== $there[$node]) {
				$there[$node] = $bits;
				$next += $asks[$node] ?? array();
			}
		}

		$queue = $next;
	}

	$missing = array();
	// The class loader of init.php brings it.
	$by_class = array('liveform' => true);

	foreach ($uses as $use) {
		list($name, $site, $place) = $use;

		// A file nothing loads runs on no way.
		if (!isset($into[$site[0]]) && !file_loads_all_door($site[0])) {
			continue;
		}

		$homes = &$home_bits[$name];
		$homes = $homes ?? file_loads_all_bits(((count($index['homes'][$name]) > 1) ? array('=' . $name => true) : $index['homes'][$name]) + (isset($by_class[$name]) ? array('includes/fn/core.php' => true) : array()));
		$at = file_loads_all_at($place, $there, isset($nobody[$place[0]]));

		if (trim($at & $homes, "\0") === '') {
			$missing[$site[0] . ' ' . $site[1] . '() -> ' . key($index['homes'][$name])][$name] = $site[5];
			$GLOBALS['file_loads']['lines'][$site[0] . ' ' . $site[1] . '() -> ' . key($index['homes'][$name])][$site[12] ?? 0] = $name;
		}

		unset($homes);
	}

	ksort($missing);
	$GLOBALS['file_loads']['all'] = array($into, $there, $nobody);
	$collects && gc_enable();

	return array(count($uses), $missing);
}
