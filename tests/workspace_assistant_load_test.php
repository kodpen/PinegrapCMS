<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The assistant's tools, the kinds of change it proposes and the canvas
 * files are not in the Workspace's general load (includes/workspace/ai.php,
 * bootstrap.php, api.php): each function that names one of their functions
 * or constants loads the file before that line. A missing line would be an
 * undefined function on a site, or, behind function_exists(), a silent other
 * answer.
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
function workspace_assistant_load_test_read($path)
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
			$blocks[] = preg_match('/if\(!function_exists\([^()]+\)\)$/', workspace_assistant_load_test_text($tokens, $at, 8)) ? 0 : $at;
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
			for ($next = $at + 1, $file = ''; isset($tokens[$next]) && ($tokens[$next] !== ';'); $next++) {
				$file .= (is_array($tokens[$next]) && ($tokens[$next][0] === T_CONSTANT_ENCAPSED_STRING)) ? substr($tokens[$next][1], 1, -1) : '';
			}

			// A loader that walks a list of files loads all of them.
			if (($file === '') && ($own !== '')) {
				$out['loads'][$own] = array_merge($out['loads'][$own] ?? array(), array_map(function ($path) use ($blocks) {
					return array(array_slice($blocks, 0, 1), ltrim($path, '/'));
				}, $lists[$own] ?? array()));
			}

			if (substr($file, -4) === '.php') {
				$root = dirname(__DIR__) . '/pinegrap';
				$beside = is_file(dirname($path) . $file) ? substr(dirname($path) . $file, strlen($root)) : $file;
				$out['loads'][$own][] = array($blocks, ltrim(is_file($root . $file) ? $file : $beside, '/'));
			}
		} elseif (($token[0] === T_STRING) && !$member && !(is_array($before) && in_array($before[0], array(T_FUNCTION, T_CLASS), true))) {
			$name = strtolower($token[1]);

			if (($name === 'define') && ($own === '') && is_array($tokens[$at + 2] ?? null)) {
				$out['declared'][strtolower(trim($tokens[$at + 2][1], '\'"'))] = true;
			}

			if (preg_match('/^(?:ws|pg)_/', $name)) {
				$out['names'][$own][] = array($name, $blocks, count($out['loads'][$own] ?? array()));
			}
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('~^.(/includes/[a-z0-9_/]+\.php).$~', $token[1], $string)) {
			$lists[$own][] = $string[1];
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && (($tokens[$at + 1] ?? null) === '.') && preg_match('/^[\'"]((?:ws|pg)_[a-z0-9_]*)[\'"]$/i', $token[1], $string)
			&& preg_match('/(?:call_user_func|call_user_func_array|function_exists|is_callable|defined|constant)\($/i', workspace_assistant_load_test_text($tokens, $at, 2))) {
			// A name put together: any that begins so may be the one called.
			$out['begins'][$own][] = array(strtolower($string[1]), $blocks, count($out['loads'][$own] ?? array()));
		} elseif (($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('/^[\'"]((?:ws|pg)_[a-z0-9_]+)[\'"]$/i', $token[1], $string)) {
			// "Load it unless it is there": the load may stand in the block that
			// follows, but it has to be there.
			$asks = (bool) preg_match('/if\(!function_exists\($/', workspace_assistant_load_test_text($tokens, $at, 5));

			$out['names'][$own][] = array(strtolower($string[1]), $blocks, count($out['loads'][$own] ?? array()), $asks);
		}
	}

	return $out;
}

function workspace_assistant_load_test_text($tokens, $at, $count)
{
	return implode('', array_map(function ($token) {
		return is_array($token) ? $token[1] : $token;
	}, array_slice($tokens, max(0, $at - $count), min($at, $count))));
}

// Does what stands in these blocks run before what stands in those?
function workspace_assistant_load_test_holds($blocks, $inner)
{
	while ($blocks && (end($blocks) === 0)) {
		array_pop($blocks);
	}

	return array_slice($inner, 0, count($blocks)) === $blocks;
}

// The files a file loads when it is included, itself among them.
function workspace_assistant_load_test_reach($file)
{
	static $reach = array();

	if (!isset($reach[$file])) {
		$reach[$file] = array($file => true);

		for ($queue = array($file); $queue;) {
			foreach (workspace_assistant_load_test_file(array_pop($queue))['loads'][''] ?? array() as $load) {
				if (!isset($reach[$file][$load[1]])) {
					$reach[$file][$load[1]] = true;
					$queue[] = $load[1];
				}
			}
		}
	}

	return $reach[$file];
}

function workspace_assistant_load_test_file($file)
{
	static $read = array();

	if (!isset($read[$file])) {
		$path = dirname(__DIR__) . '/pinegrap/' . $file;
		$read[$file] = is_file($path) ? workspace_assistant_load_test_read($path) : array('declared' => array(), 'loads' => array(), 'names' => array(), 'begins' => array());
	}

	return $read[$file];
}

// The files that left the general load: what the three group files reach and
// the Site API's own load, which holds the whole module, does not.
function workspace_assistant_load_test_apart()
{
	$group = array();

	foreach (array('ai_kind_files', 'ai_tool_files', 'canvas_files') as $name) {
		$group += workspace_assistant_load_test_reach('includes/workspace/' . $name . '.php');
	}

	return array_diff_key($group, workspace_assistant_load_test_reach('includes/workspace/api.php'), workspace_assistant_load_test_reach('functions.php'));
}

function test_the_assistants_files_are_not_in_the_general_load()
{
	$apart = workspace_assistant_load_test_apart();

	foreach (array('ai_kind_files', 'ai_tool_files', 'canvas_files', 'ai_ws_kinds', 'ai_store_kinds', 'ai_board_kinds', 'search_ai', 'record_ai', 'ai_posts', 'ai_screen', 'digest_ai', 'ai_module_reads', 'canvas_ai', 'canvas_edit', 'canvas_draw', 'page_ai') as $name) {
		pg_assert_true(isset($apart['includes/workspace/' . $name . '.php']), $name . '.php is loaded by what uses it');
	}

	pg_assert_true(isset($apart['includes/fn/image_draw.php']), 'the drawing engine is loaded by what draws');
}

function test_what_names_the_assistants_files_loads_them_first()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$apart = workspace_assistant_load_test_apart();
	$home = array();

	foreach (array_keys($apart) as $file) {
		$home += array_fill_keys(array_keys(workspace_assistant_load_test_file($file)['declared']), $file);
	}

	// What each has loaded before it calls the other, or asks for itself.
	$loads_for = array(
		'pg_image_draw_film_frame'     => 'includes/fn/picture_motion.php',
		'pg_image_draw_film_clip'      => 'includes/fn/picture_motion.php',
		'pg_site_photos_find'          => 'includes/workspace/canvas_photos.php',
		'pg_site_photos_file'          => 'includes/workspace/canvas_photos.php',
		'pg_design_ai_photo_filled'    => 'includes/workspace/canvas_photos.php',
		'pg_design_ai_photo_ready'     => 'includes/workspace/canvas_photos.php',
		'ws_canvas_ai_photo_load'      => 'includes/workspace/canvas_photos.php',
		'ws_canvas_ai_photo_page_max'  => 'includes/workspace/canvas_photos.php',
		'ws_canvas_ai_photo_find_all'  => 'includes/workspace/canvas_photos.php',
		'ws_canvas_ai_photo_step'      => 'includes/workspace/canvas_photos.php',
		'ws_canvas_ai_photo_pictures'  => 'includes/workspace/canvas_photos.php',
		'ws_canvas_ai_photo_search'    => 'includes/workspace/canvas_photos.php',
	);
	$groups = array(
		'includes/workspace/ai_kind_files.php' => workspace_assistant_load_test_reach('includes/workspace/ai_kind_files.php'),
		'includes/workspace/ai_tool_files.php' => workspace_assistant_load_test_reach('includes/workspace/ai_tool_files.php'),
	);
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

		if (($item->getExtension() === 'php') && preg_match('/\b(?:ws|pg|WS|PG)_/', (string) file_get_contents($item->getPathname()))) {
			$files[] = $file;

			foreach (workspace_assistant_load_test_file($file)['loads'] as $function => $loads) {
				foreach ($loads as $load) {
					$loaded_by[$load[1]][$file] = true;

					if (($function !== '') && workspace_assistant_load_test_holds($load[0], array_slice($load[0], 0, 1))) {
						$loaders[$function][] = $load[1];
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
		$read = workspace_assistant_load_test_file($file);
		$beside = workspace_assistant_load_test_reach($file) + ($inside[$file] ?? array());

		// A file only others load stands beside what each of them has.
		if (!empty($loaded_by[$file])) {
			$with = array_map('workspace_assistant_load_test_reach', array_keys($loaded_by[$file]));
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
				$loaded = isset($loads_for[$function]) ? workspace_assistant_load_test_reach($loads_for[$function]) : array();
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
						$loaded += workspace_assistant_load_test_holds($blocks, $load[0]) ? workspace_assistant_load_test_reach($load[1]) : array();
					}
				}

				foreach ($loads as $load) {
					$loaded += workspace_assistant_load_test_holds($load[0], $blocks) ? workspace_assistant_load_test_reach($load[1]) : array();
				}

				if (!isset($loaded[$home[$name]])) {
					$missing[] = $file . ' ' . $function . '() names ' . $name . ' of ' . basename($home[$name]);
				}
			}
		}
	}

	$missing = array_values(array_unique($missing));

	pg_assert_true($seen > 200, 'the callers are found: ' . $seen);
	pg_assert_same(array(), $missing, 'every caller loads the file before it names it');
}

// ws_change_write() puts the writer's name together, so no search of names
// finds that call.
function test_every_kinds_writer_is_loaded_where_it_is_called()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$reach = workspace_assistant_load_test_reach('includes/workspace/api.php') + workspace_assistant_load_test_reach('includes/workspace/ai_kind_files.php');
	$loads = array();
	$out = array();
	$writers = 0;

	foreach (workspace_assistant_load_test_file('includes/workspace/changes.php')['loads']['ws_change_write'] ?? array() as $load) {
		$loads[] = $load[1];
	}

	pg_assert_true(in_array('includes/workspace/ai_kind_files.php', $loads, true), 'ws_change_write() loads the kinds itself');

	foreach (glob($root . 'includes/workspace/*.php') as $path) {
		$file = substr($path, strlen($root));

		foreach (array_keys(workspace_assistant_load_test_file($file)['declared']) as $name) {
			if (strpos($name, 'ws_change_write_') === 0) {
				$writers++;

				if (!isset($reach[$file])) {
					$out[] = $name . ' of ' . $file;
				}
			}
		}
	}

	pg_assert_true($writers > 80, 'the writers were found');
	pg_assert_same(array(), $out);
}
