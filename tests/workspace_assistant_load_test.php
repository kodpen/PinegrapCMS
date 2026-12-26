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

require_once __DIR__ . '/helpers/file_loads.php';

// The files that left the general load: what the three group files reach and
// the Site API's own load, which holds the whole module, does not.
function workspace_assistant_load_test_apart()
{
	$group = array();

	foreach (array('ai_kind_files', 'ai_tool_files', 'canvas_files') as $name) {
		$group += file_loads_reach('includes/workspace/' . $name . '.php');
	}

	return array_diff_key($group, file_loads_reach('includes/workspace/api.php'), file_loads_reach('functions.php'));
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
	$apart = workspace_assistant_load_test_apart();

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
		'ws_assist_picture_choose'     => 'includes/workspace/canvas_photos.php',
		'ws_assist_picture_credit'     => 'includes/workspace/canvas_photos.php',
		'ws_assist_picture_photo'      => 'includes/workspace/canvas_photos.php',
		'ws_assist_picture_bytes_of'   => 'includes/workspace/canvas_photos.php',
	);
	$groups = array(
		'includes/workspace/ai_kind_files.php' => file_loads_reach('includes/workspace/ai_kind_files.php'),
		'includes/workspace/ai_tool_files.php' => file_loads_reach('includes/workspace/ai_tool_files.php'),
	);
	list($seen, $missing) = file_loads_missing($apart, $loads_for, $groups);

	pg_assert_true($seen > 200, 'the callers are found: ' . $seen);
	pg_assert_same(array(), $missing, 'every caller loads the file before it names it');
}

// ws_change_write() puts the writer's name together, so no search of names
// finds that call.
function test_every_kinds_writer_is_loaded_where_it_is_called()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$reach = file_loads_reach('includes/workspace/api.php') + file_loads_reach('includes/workspace/ai_kind_files.php');
	$loads = array();
	$out = array();
	$writers = 0;

	foreach (file_loads_file('includes/workspace/changes.php')['loads']['ws_change_write'] ?? array() as $load) {
		$loads[] = $load[1];
	}

	pg_assert_true(in_array('includes/workspace/ai_kind_files.php', $loads, true), 'ws_change_write() loads the kinds itself');

	foreach (glob($root . 'includes/workspace/*.php') as $path) {
		$file = substr($path, strlen($root));

		foreach (array_keys(file_loads_file($file)['declared']) as $name) {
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
