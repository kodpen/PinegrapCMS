<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Workspace canvas saved into Files
 * (includes/workspace/canvas_save.php): the name and the change it is, the
 * refusals, its tier as a change of the file kind, and the route row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_save.php');
require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');

function test_workspace_canvas_save_name()
{
	pg_assert_same('Poster.png', ws_canvas_save_name('Poster', 'Canvas.png', 'png'), 'the given name with the format\'s extension');
	pg_assert_same('Poster.jpg', ws_canvas_save_name('Poster.png', 'Canvas.png', 'jpeg'), 'jpeg is .jpg, the old extension goes');
	pg_assert_same('Canvas.webp', ws_canvas_save_name('', 'Canvas.png', 'webp'), 'the canvas\'s name when none is given');
	pg_assert_same('Canvas.avif', ws_canvas_save_name(null, '', 'avif'), 'Canvas when neither has one');
	pg_assert_same('a b.png', ws_canvas_save_name('a/b', 'x.png', 'png'), 'no folder part');
	pg_assert_same('.env.png', ws_canvas_save_name('.env', 'x.png', 'png'), 'a leading dot is no extension');
	pg_assert_same('Sales 2026.12 summary.png', ws_canvas_save_name('Sales 2026.12 summary', 'x.png', 'png'), 'a dot inside the name is no extension');
	pg_assert_same('Report v1.2.pptx', ws_canvas_save_name('Report v1.2', 'x.png', 'pptx'), 'a version number is kept');
	pg_assert_same('Poster.pptx', ws_canvas_save_name('Poster.JPEG', 'x.png', 'pptx'), 'a picture extension in any case goes');
	pg_assert_same(120, mb_strlen(ws_canvas_save_name(str_repeat('é', 300), 'x.png', 'webp')), 'at most 120 letters with the extension');
}

function test_workspace_canvas_save_change()
{
	pg_assert_same(array(
		'type'   => 'file',
		'action' => 'create',
		'fields' => array('canvas' => 12, 'folder_id' => 3, 'name' => 'A.png', 'format' => 'png'),
		'reason' => '',
	), ws_canvas_save_change('12', '3', 'A.png', 'png'));
}

function test_workspace_canvas_save_refusals()
{
	$all = array('canvas' => true, 'pending' => false, 'folder' => true, 'binned' => false, 'edit' => true, 'format' => true);

	pg_assert_same('', ws_canvas_save_refusal($all), 'a drawn canvas into a folder the person may fill');

	foreach (array('canvas' => false, 'pending' => true, 'folder' => false, 'binned' => true, 'edit' => false, 'format' => false) as $key => $value) {
		pg_assert_true(ws_canvas_save_refusal(array_merge($all, array($key => $value))) !== '', 'refused when ' . $key . ' is ' . var_export($value, true));
	}

	pg_assert_same(lang('There is no folder with that id.'), ws_canvas_save_refusal(array_merge($all, array('folder' => false, 'edit' => false))), 'a missing folder before the right to it');
}

function test_workspace_canvas_save_is_a_file_create_that_waits_for_its_folder()
{
	$types = pg_test_ws_change_types();
	$file = $types['file'];

	pg_assert_true(in_array('create', $file['actions'], true), 'the file kind creates');
	pg_assert_same(array('canvas', 'name', 'format'), array_keys($file['create']), 'its create-only fields');
	pg_assert_same(array('jpeg', 'png', 'webp', 'avif', 'pptx'), $file['create']['format'][1], 'the export formats and a presentation');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_changes_tier(array(ws_canvas_save_change(1, 2, 'A.png', 'png')), $types), 'the folder says who may open the file');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('file', 'create', array('canvas', 'name', 'format'), $types), 'the create-only fields are reversible');

	$plain = $types;
	unset($plain['file']['create_reversible']);

	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('file', 'create', array('canvas', 'name', 'format'), $plain), 'create-only fields are tier 3 without the mark');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('file', 'create', array('size'), $types), 'a field of no list stays tier 3');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('file', 'delete', array(), $types), 'a delete stays tier 3');
	pg_assert_same(null, ws_agent_undo_reverse(array('record_type' => 'file', 'action' => 'create', 'record_id' => 5, 'fields' => json_encode(array(array('name' => 'canvas', 'from' => null, 'to' => 1)))), $types), 'a saved file is not undone from the card');
}

function test_workspace_canvas_save_route()
{
	$routes = array_column(ws_canvas_api_routes(), null, 'id');
	$route = $routes['workspace.messages.canvas.save'] ?? null;

	pg_assert_true(is_array($route), 'the route is declared');
	pg_assert_same(array('POST', '/workspace/messages/{id}/canvas/save', 'workspace:write', true, 201), array($route['method'], $route['path'], $route['scope'], $route['dry_run'], $route['status']));
	pg_assert_same(array('id', 'folder_id', 'name', 'format', 'description', 'text'), array_column($route['params'], 'name'));
	pg_assert_same('WorkspaceProposal', $route['returns']['proposal']);
}

function workspace_canvas_save_run($format)
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/workspace_canvas_save_run.php') . ' ' . escapeshellarg($format) . ' 2>&1');
	$ran = json_decode($out, true);

	pg_assert_true(is_array($ran), 'the save ran as ' . $format . ': ' . substr($out, 0, 300));

	return (array) $ran;
}

function test_workspace_canvas_save_png_keeps_layers_and_words()
{
	$ran = workspace_canvas_save_run('png');

	pg_assert_true($ran['refused'], 'a person who may not read the channel saves and keeps nothing');
	pg_assert_same(true, $ran['saved']['ok']);
	pg_assert_same(1, count($ran['kept']), 'the document is kept once');

	$kept = $ran['kept'][0];

	pg_assert_same(array(9, 7, 'new', true), array($kept['file'], $kept['user'], $kept['source'], $kept['words']), 'the new file\'s version, in the person\'s name, its words translated');
	pg_assert_same('Summer sale', $kept['doc']['layers'][0]['text'], 'with its text layer');
	pg_assert_true(!isset($kept['doc']['picture']) && !isset($kept['doc']['by']), 'the marks of the agent\'s version stay in the channel');
	pg_assert_same(true, $ran['canvas_marks'], 'the canvas in the channel is unchanged');
	pg_assert_same(true, $ran['layers_kept']);
}

function test_workspace_canvas_save_other_pictures_stay_flat()
{
	foreach (array('jpeg', 'webp', 'avif') as $format) {
		$ran = workspace_canvas_save_run($format);

		pg_assert_same(true, $ran['saved']['ok'], $format);
		pg_assert_same(array(), $ran['kept'], $format . ' keeps no document');
		pg_assert_same(false, $ran['layers_kept'], $format . ' is a flat copy');
	}
}

function test_workspace_canvas_save_route_says_layers_kept()
{
	$routes = array_column(ws_canvas_api_routes(), null, 'id');
	$route = $routes['workspace.messages.canvas.save'];
	$handler = pg_test_function_source('ws_api_canvas_save');

	pg_assert_same('boolean?', $route['returns']['layers_kept'] ?? null, 'null while the save waits on its card');
	pg_assert_true(strpos($route['description'], 'layers_kept') !== false, 'the text names it');
	pg_assert_true(strpos($route['details'], 'translated page') !== false, 'and says which format a translated page needs');
	pg_assert_true(strpos($handler, 'ws_canvas_save_layers_kept($file_id)') !== false, 'read from the saved file');
}
