<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the job of a "Complete with an assistant" flow box makes
 * (includes/workspace/assist_making.php): the gate and the folder's right
 * at the save, the run's limits, a repeated step, and what a reader of the
 * card may see of a made file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');

/**
 * The making run and what decides on it, copied under the prefix wamt_ with
 * the person, the box, the folder and the job's row played. Defined once.
 */
function workspace_assist_making_load()
{
	if (function_exists('wamt_ws_assist_making_run')) {
		return;
	}

	$answers = array(
		'ws_ai_viewer'             => 'return $GLOBALS["wamt"]["person"];',
		'ws_person_ask_again'      => '$GLOBALS["wamt"]["asked"]++;',
		'ws_ai_readable_types'     => 'return array();',
		'ws_assist_job_settings'   => 'return array("areas" => $GLOBALS["wamt"]["areas"], "never" => array(), "scope" => array(), "hours" => array(), "made_max" => $GLOBALS["wamt"]["max"], "made_folder_id" => $GLOBALS["wamt"]["folder"]);',
		'ws_assist_site_settings'  => 'return array("never" => array(), "ceiling" => $GLOBALS["wamt"]["ceiling"], "outside" => "all", "outside_areas" => array(), "tier3" => false);',
		'ws_assist_site_outside_allows' => 'return true;',
		'ws_assist_log'            => '$GLOBALS["wamt"]["log"][] = array(func_get_arg(1), func_get_arg(2));',
		'ws_assist_second_is'      => 'return !empty(func_get_arg(0)["second"]);',
		'ws_assist_making_load'    => '',
		'ws_assist_trial_held'     => 'return array("held" => true);',
		'ws_canvas_ai_photo_search' => 'return array("photos" => array(), "code" => 200);',
		'ws_assist_made_day_spent' => 'return $GLOBALS["wamt"]["day_spent"];',
		'ws_assist_config_change'  => '$GLOBALS["wamt"]["config"] = call_user_func(func_get_arg(1), $GLOBALS["wamt"]["config"]); return true;',
		'ws_assist_making_picture' => '$GLOBALS["wamt"]["drawn"]++; $GLOBALS["wamt"]["while"] && $GLOBALS["wamt"]["while"](); return array("name" => "a.png", "doc" => array(), "png" => "x", "width" => 10, "height" => 20);',
		'ws_assist_making_design'  => 'return wamt_ws_assist_making_picture();',
		'ws_upload_inspect'        => 'return array("ok" => true, "name" => "a.png", "extension" => "png");',
		'ws_store_file_in'         => '$GLOBALS["wamt"]["saved"][] = func_get_arg(0); return array("ok" => true, "file_id" => 100 + count($GLOBALS["wamt"]["saved"]));',
		'ws_store_file_bytes'      => '$GLOBALS["wamt"]["saved"][] = "channel"; return array("ok" => true, "file_id" => 100 + count($GLOBALS["wamt"]["saved"]));',
		'ws_assist_made_discard'   => '$GLOBALS["wamt"]["thrown"][] = func_get_arg(0);',
		'pg_image_editor_canvas_keep' => 'return $GLOBALS["wamt"]["keeps"];',
		'ws_assist_making_target'  => 'return array("one" => array("id" => "m2", "kind" => "design"), "file_id" => 102, "version" => 1, "doc" => new stdClass());',
		'ws_assist_making_files'   => 'return array("by_href" => array(), "by_op" => array(), "open" => false, "path" => function () { return null; });',
		'ws_assist_making_sources' => 'return array();',
		'ws_assist_making_undrawn' => 'return "This server cannot draw it.";',
		'ws_assist_making_closed'  => 'return $GLOBALS["wamt"]["closed"];',
		'ws_canvas_ai_photo_had'   => 'return array();',
		'ws_canvas_ai_photo_edit_ops' => 'return array("error" => "", "operations" => func_get_arg(0), "found" => array(array("source" => "openverse")));',
		'ws_canvas_ai_photo_pictures' => 'return array(func_get_arg(1) ? array("id" => 201, "url" => "/p.jpg") : array("url" => "/p.jpg"));',
		'ws_canvas_ai_photo_resolver' => 'return null;',
		'ws_canvas_ai_photo_added' => '',
		'ws_canvas_ai_drawing_near' => 'return false;',
		'ws_canvas_chart_channel_tone' => 'return "";',
		'ws_canvas_data_table_resolver' => 'return null;',
		'ws_canvas_edit_apply'     => '$GLOBALS["wamt"]["applied"]++; return array("error" => ($GLOBALS["wamt"]["applied"] === $GLOBALS["wamt"]["apply_fails"]) ? "picture" : "", "index" => 0, "doc" => new stdClass());',
		'ws_canvas_edit_doc_object' => 'return $GLOBALS["wamt"]["doc"] ? new stdClass() : null;',
		'ws_canvas_doc_json'       => 'return "{}";',
		'ws_canvas_ai_by'          => 'return array();',
		'ws_model_running'         => 'return "";',
		'pg_image_editor_canvas_unkept_why' => 'return "";',
		'pg_image_editor_canvas_layers_why_text' => 'return "Not kept.";',
		'pg_picture_drawing_render' => 'return $GLOBALS["wamt"]["png"];',
		'pg_file_versions_newest'  => 'return null;',
		'pg_file_versions_prune'   => '',
		'ws_canvas_draw_now'       => '',
		'ws_canvas_empty_frames'   => 'return array();',
		'ws_canvas_empty_frames_told' => 'return array();',
		'ws_channel'               => 'return array("id" => 5);',
		'ws_can_post_channel'      => 'return $GLOBALS["wamt"]["posts"];',
		'ws_folder_place'          => 'return $GLOBALS["wamt"]["place"];',
		'pg_folder_edit_access'    => 'return $GLOBALS["wamt"]["edits"];',
		'pg_workspace_folder_id'   => 'return 9;',
		'pg_folder_rights_parent'  => 'return $GLOBALS["wamt"]["parent"];',
		'get_access_control_type'  => 'return $GLOBALS["wamt"]["access"];',
		'pg_files_refusals'        => '$GLOBALS["wamt"]["asked"]++; return $GLOBALS["wamt"]["refused"];',
		'db_items'                 => '$GLOBALS["wamt"]["asked"]++; $GLOBALS["wamt"]["sql"] = func_get_arg(0); return $GLOBALS["wamt"]["files"];',
		'db_value'                 => 'return (strpos(func_get_arg(0), "status FROM ws_assist_jobs") !== false) ? $GLOBALS["wamt"]["status"] : ((strpos(func_get_arg(0), "SELECT name") !== false) ? "a.png" : ((strpos(func_get_arg(0), "SELECT folder") !== false) ? 40 : 0));',
	);
	$copied = pg_test_functions_followed(array('ws_assist_gate', 'ws_assist_making_run', 'ws_assist_making_keep', 'ws_assist_made_place', 'ws_assist_made_write', 'ws_assist_made_folder_refusal',
		'ws_assist_made_rows', 'ws_assist_making_tools', 'ws_assist_making_edit'), array_keys($answers));
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function wamt_' . $name . '() { ' . $body . " }\n";
	}

	$code .= implode("\n", $copied);

	$names = array_merge(array_keys($copied), array_keys($answers));
	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', $names) . ')\(/', 'wamt_$1(', $code));
}

// A job whose box makes pictures in folder 40, with these differences.
function workspace_assist_making_site($with = array())
{
	workspace_assist_making_load();
	$GLOBALS['wamt'] = $with + array('person' => array('id' => 3, 'role' => 3, 'member' => 1), 'areas' => array('makes' => 'propose'), 'ceiling' => 'apply', 'max' => 5, 'folder' => 40,
		'day_spent' => false, 'config' => array(), 'status' => 'running', 'posts' => true, 'place' => 'live', 'edits' => true, 'parent' => 0, 'access' => 'private', 'while' => null,
		'refused' => array(), 'files' => array(), 'log' => array(), 'saved' => array(), 'thrown' => array(), 'drawn' => 0, 'asked' => 0, 'sql' => '',
		'keeps' => true, 'doc' => true, 'png' => 'x', 'applied' => 0, 'apply_fails' => 0, 'closed' => '');
}

// One call of a worker that stands at the $n-th thing of request $row.
function workspace_assist_making_call($name, $args = array(), $job = array(), $row = array(), $n = 0)
{
	$state = array('made_n' => $n);

	return wamt_ws_assist_making_run($row + array('id' => 1), $state, $job + array('id' => 7, 'actor_id' => 3, 'assistant' => 'ai', 'channel_id' => 5, 'config' => json_encode($GLOBALS['wamt']['config']),
		'tokens_in' => 0, 'tokens_out' => 0, 'trial' => 0), $name, $args);
}

// Off gives nothing: no tool, no call, no file; and one refused line.
function test_workspace_assist_making_off()
{
	foreach (array(array('areas' => array('makes' => 'off')), array('areas' => array()), array('ceiling' => 'read'), array('person' => null)) as $site) {
		workspace_assist_making_site($site);
		pg_assert_same(array(), wamt_ws_assist_making_tools(array('id' => 7, 'actor_id' => 3, 'assistant' => 'ai')));

		foreach (ws_assist_making_names() as $name) {
			$answer = workspace_assist_making_call($name, array('made' => 'm1'));
			pg_assert_contains('permission', (string) ($answer['error'] ?? ''), $name);
		}

		pg_assert_same(array(0, array()), array($GLOBALS['wamt']['drawn'], $GLOBALS['wamt']['saved']));
		pg_assert_same(count(ws_assist_making_names()), count(array_filter($GLOBALS['wamt']['log'], function ($line) {
			return $line[0] === 'refused';
		})));
	}

	workspace_assist_making_site();
	pg_assert_contains('There is no tool', (string) workspace_assist_making_call('draw_picture', array(), array(), array('second' => 1))['error'], 'the second pair of eyes makes nothing');
}

function test_workspace_assist_making_saves_and_names()
{
	workspace_assist_making_site();
	pg_assert_same('m1', workspace_assist_making_call('draw_picture', array('name' => 'A'))['made']);
	pg_assert_same('m2', workspace_assist_making_call('draw_canvas', array('svg' => 'B'), array(), array(), 1)['made']);
	pg_assert_same(array(40, 40), $GLOBALS['wamt']['saved'], 'the box\'s folder');
	pg_assert_same(array('m1', 'm2'), array_column(ws_assist_made_done($GLOBALS['wamt']['config']), 'id'));
	pg_assert_same(array('picture', 'design'), array_column($GLOBALS['wamt']['config']['made'], 'kind'));

	workspace_assist_making_site(array('folder' => 0));
	workspace_assist_making_call('draw_picture');
	pg_assert_same(array('channel'), $GLOBALS['wamt']['saved'], 'no folder chosen: the report channel\'s');
}

// The right is asked as the file is written, not as the box was saved.
function test_workspace_assist_making_folder_closed_in_between()
{
	foreach (array(array('edits' => false), array('place' => 'gone'), array('place' => 'bin'), array('access' => 'public'), array('access' => 'guest'), array('parent' => 9)) as $closed) {
		workspace_assist_making_site(array('while' => function () use ($closed) {
			$GLOBALS['wamt'] = $closed + $GLOBALS['wamt'];
		}));
		$answer = workspace_assist_making_call('draw_picture');
		pg_assert_contains('can no longer be saved', (string) ($answer['error'] ?? ''), json_encode($closed));
		pg_assert_same(array(array(), array()), array($GLOBALS['wamt']['saved'], $GLOBALS['wamt']['config']['made']), 'nothing saved, its place given back');
		pg_assert_same('refused', $GLOBALS['wamt']['log'][0][0]);
		$public = isset($closed['access']);
		pg_assert_same($public ? 'public' : 'right', $GLOBALS['wamt']['log'][0][1]['why'] ?? null, 'what the card says');
		pg_assert_same($public, strpos((string) $answer['error'], 'any visitor may open') !== false);
	}

	// The person left while it was drawn; the channel closed to them.
	workspace_assist_making_site(array('while' => function () {
		$GLOBALS['wamt']['person'] = null;
	}));
	pg_assert_contains('no longer a member', (string) workspace_assist_making_call('draw_picture')['error']);
	pg_assert_same(array(), $GLOBALS['wamt']['saved']);

	workspace_assist_making_site(array('folder' => 0, 'posts' => false));
	pg_assert_contains('can no longer be saved', (string) workspace_assist_making_call('draw_picture')['error']);
	pg_assert_same(array(), $GLOBALS['wamt']['saved']);

	// Stop pressed while it was drawn.
	workspace_assist_making_site(array('status' => 'stopped'));
	pg_assert_contains('no longer open', (string) workspace_assist_making_call('draw_picture')['error']);
	pg_assert_same(array(), $GLOBALS['wamt']['saved']);
}

// A right that cannot be asked is no right.
function test_workspace_assist_making_missing_function_refuses()
{
	$source = pg_test_function_source('ws_assist_made_folder_refusal');
	pg_assert_true(strpos($source, 'function_exists($needed)') < strpos($source, 'pg_folder_edit_access($folder_id'), 'asked before the right');

	foreach (array('ws_folder_place', 'pg_workspace_folder_id', 'pg_folder_rights_parent', 'get_access_control_type', 'pg_folder_edit_access') as $needed) {
		pg_assert_contains("'" . $needed . "'", $source);
	}

	$rows = pg_test_function_source('ws_assist_made_rows');
	pg_assert_contains("array_fill_keys(\$ids, 'unknown')", $rows, 'the card opens no file it cannot ask for');
}

function test_workspace_assist_making_limits()
{
	workspace_assist_making_site(array('max' => 2));

	foreach (array('A', 'B') as $n => $name) {
		pg_assert_true(empty(workspace_assist_making_call('draw_picture', array('name' => $name), array(), array(), $n)['error']));
	}

	$state = array('made_n' => 2);
	$job = array('id' => 7, 'actor_id' => 3, 'assistant' => 'ai', 'channel_id' => 5, 'config' => json_encode($GLOBALS['wamt']['config']), 'tokens_in' => 0, 'tokens_out' => 0, 'trial' => 0);
	$GLOBALS['wamt']['log'] = array();
	pg_assert_contains('limit of 2', (string) wamt_ws_assist_making_run(array('id' => 1), $state, $job, 'draw_picture', array('name' => 'C'))['error']);
	wamt_ws_assist_making_run(array('id' => 1), $state, $job, 'draw_canvas', array('svg' => 'D'));
	pg_assert_same(array(array('stopped', array('why' => 'made'))), $GLOBALS['wamt']['log'], 'one line a request');
	pg_assert_same(2, count($GLOBALS['wamt']['saved']));
	pg_assert_same(array('photos' => array()), workspace_assist_making_call('find_photos'), 'a photo of the free library does not count');

	// The site's day, then the job's budget.
	workspace_assist_making_site(array('day_spent' => true));
	pg_assert_contains('allowance', (string) workspace_assist_making_call('draw_picture')['error']);
	pg_assert_contains('allowance', (string) workspace_assist_making_call('edit_canvas')['error'], 'a change costs too');
	pg_assert_same(array('stopped', array('why' => 'tokens')), $GLOBALS['wamt']['log'][0]);

	workspace_assist_making_site(array('config' => array('token_budget' => 1000)));
	pg_assert_contains('budget', (string) workspace_assist_making_call('draw_picture', array(), array('tokens_in' => 900, 'tokens_out' => 100))['error']);
	pg_assert_same(array('stopped', array('why' => 'budget')), $GLOBALS['wamt']['log'][0]);
	pg_assert_same(0, $GLOBALS['wamt']['drawn']);

	pg_assert_true(empty(workspace_assist_making_call('draw_picture', array(), array('tokens_in' => 900, 'tokens_out' => 99))['error']));
}

// A step a second worker repeats, and a run tried again, make nothing twice.
function test_workspace_assist_making_nothing_twice()
{
	workspace_assist_making_site();
	workspace_assist_making_call('draw_picture', array('name' => 'A'));
	$again = workspace_assist_making_call('draw_picture', array('name' => 'other words'));
	pg_assert_same(array('m1', 1), array($again['made'], $GLOBALS['wamt']['drawn']), 'the same place of the same request');
	$again = workspace_assist_making_call('draw_picture', array('name' => 'A'), array('id' => 8), array('id' => 2), 3);
	pg_assert_same(array('m1', 1), array($again['made'], $GLOBALS['wamt']['drawn']), 'the same call in the job of a run tried again');

	// Taken over while the first worker draws: the first throws its file away.
	workspace_assist_making_site(array('while' => function () {
		$GLOBALS['wamt']['while'] = null;
		workspace_assist_making_call('draw_picture', array('name' => 'A'));
	}));
	pg_assert_contains('took this step over', (string) workspace_assist_making_call('draw_picture', array('name' => 'A'))['error']);
	pg_assert_same(array(array(101), array(102)), array(array_column(ws_assist_made_done($GLOBALS['wamt']['config']), 'file_id'), $GLOBALS['wamt']['thrown']));

	pg_assert_contains('ws_assist_made_done($earlier)', pg_test_function_source('ws_assist_job_start'), 'the run\'s next job takes the list along');
	pg_assert_contains('m2: a picture', ws_assist_made_brief($GLOBALS['wamt']['config']));
	pg_assert_same('', ws_assist_made_brief(array()));
}

// A photo downloaded for an edit goes again when the edit does not go through.
function test_workspace_assist_making_edit_leaves_no_photo()
{
	$args = array('made' => 'm2', 'version' => 1, 'operations' => '[{"op":"add"}]');
	$broken = array(
		'the change with the kept photo' => array('apply_fails' => 2),
		'a document that cannot be kept' => array('doc' => false),
		'a canvas nothing here draws'    => array('png' => ''),
		'a version that is not written'  => array('keeps' => false),
	);

	foreach ($broken as $what => $site) {
		workspace_assist_making_site($site);
		pg_assert_true((string) (workspace_assist_making_call('edit_canvas', $args)['error'] ?? '') !== '', $what);
		pg_assert_same(array(201), $GLOBALS['wamt']['thrown'], $what);
	}

	workspace_assist_making_site(array('apply_fails' => 1));
	workspace_assist_making_call('edit_canvas', $args);
	pg_assert_same(array(), $GLOBALS['wamt']['thrown'], 'refused before the download: nothing to throw away');

	workspace_assist_making_site();
	$answer = workspace_assist_making_call('edit_canvas', $args);
	pg_assert_same(array(true, 'm2', 2), array($answer['ok'] ?? null, $answer['made'] ?? null, $answer['version'] ?? null));
	pg_assert_same(array(), $GLOBALS['wamt']['thrown'], 'the photo stays with the design');
}

function test_workspace_assist_making_places()
{
	$one = array('id' => 'm3', 'key' => '1:0', 'sum' => 'a', 'token' => 't', 'kind' => 'picture', 'file_id' => 77, 'time' => 100);
	$want = array('key' => '2:0', 'sum' => 'b', 'token' => 'u', 'kind' => 'design');

	pg_assert_true(ws_assist_made_reserve(array($one), $want, 1, 100 + WS_ASSIST_MADE_WAIT)['full'], 'one being made holds its place');
	$out = ws_assist_made_reserve(array($one), $want, 1, 101 + WS_ASSIST_MADE_WAIT);
	pg_assert_same(array('m4'), array_column($out['made'], 'id'), 'one left behind gives it back; no id is used again');
	pg_assert_same(77, ws_assist_made_reserve(array($one), array('key' => '1:0') + $want, 1, 101)['left'], 'the file its first worker left');
	pg_assert_same(null, ws_assist_made_change(array($one), 'other', array('file_id' => 1))['held']);
	pg_assert_same(null, ws_assist_made_change(array(array('token' => '') + $one), '', null)['held'], 'a finished thing is held by nobody');
}

function test_workspace_assist_making_trial_holds()
{
	workspace_assist_making_site();

	foreach (array('draw_picture', 'draw_canvas', 'edit_canvas') as $name) {
		pg_assert_same(array('held' => true), workspace_assist_making_call($name, array(), array('trial' => 1)), $name);
	}

	pg_assert_same(array(), $GLOBALS['wamt']['saved']);
}

// The card shows a thing by its reader's own right on the file.
function test_workspace_assist_making_card_by_reader()
{
	$config = array('made' => array(
		array('id' => 'm1', 'token' => '', 'kind' => 'picture', 'file_id' => 101, 'name' => 'secret-plan.png', 'width' => 10, 'height' => 20),
		array('id' => 'm2', 'token' => '', 'kind' => 'design', 'file_id' => 102, 'name' => 'cover.png', 'width' => 30, 'height' => 40),
		array('id' => 'm3', 'token' => 'x', 'kind' => 'design', 'file_id' => 103, 'name' => 'half.png'),
	));

	workspace_assist_making_site(array('refused' => array(101 => 'folder'), 'files' => array(array('id' => 102, 'name' => 'cover.png', 'folder' => 40))));
	$rows = wamt_ws_assist_made_rows(array('id' => 8, 'role' => 3), array(7 => $config, 8 => $config));
	$html = ws_assist_made_html($rows[7], '/admin/');
	pg_assert_same(array(2, 2), array(count($rows[7]), $GLOBALS['wamt']['asked']), 'one being made is not shown; two cards, one read');
	pg_assert_false(strpos($html, 'secret-plan') !== false, 'neither name nor thumbnail');
	pg_assert_false(strpos($GLOBALS['wamt']['sql'], '101') !== false, 'its row is not read');
	pg_assert_same(1, substr_count($html, '<img'));
	pg_assert_contains('cover.png', $html);
	pg_assert_contains('view_folders.php?file=102&amp;canvas=1', $html);

	workspace_assist_making_site(array('edits' => false, 'files' => array(array('id' => 102, 'name' => 'cover.png', 'folder' => 40)), 'refused' => array(101 => 'missing')));
	$html = ws_assist_made_html(wamt_ws_assist_made_rows(array('id' => 8, 'role' => 3), array(7 => $config))[7], '/admin/');
	pg_assert_false(strpos($html, 'canvas=1') !== false, 'one they may not edit is opened, not edited');
	pg_assert_contains('Its file was deleted.', $html);
	pg_assert_same('', ws_assist_made_html(array(), ''));
}

// The words of the windows' tools fit a job: no channel, no message.
function test_workspace_assist_making_tool_words()
{
	workspace_assist_making_site();
	ws_assist_making_load();
	$tools = wamt_ws_assist_making_tools(array('id' => 7, 'actor_id' => 3, 'assistant' => 'ai'));
	$names = array();

	foreach ($tools as $tool) {
		$names[] = $tool['function']['name'];
		$text = json_encode($tool);
		pg_assert_false((bool) preg_match('/message_id|Post a picture|this channel|your answer/', $text), $tool['function']['name'] . ': ' . $text);
	}

	pg_assert_true(in_array('draw_canvas', $names, true) && in_array('find_photos', $names, true) && in_array('edit_canvas', $names, true), implode(',', $names));
}

// A server that draws nothing: free photos and documents, and a call for a drawing
// that comes all the same is answered with the reason and draws nothing.
function test_workspace_assist_making_closed_server()
{
	workspace_assist_making_site(array('closed' => 'No picture can be made here.'));
	ws_assist_making_load();
	$tools = wamt_ws_assist_making_tools(array('id' => 7, 'actor_id' => 3, 'assistant' => 'ai'));
	pg_assert_same(array('find_photos', 'write_document'), array_map(function ($tool) {
		return $tool['function']['name'];
	}, $tools));
	pg_assert_contains('No picture can be made here.', $tools[0]['function']['description'], 'whatever language the instruction is in');

	foreach (array_diff(ws_assist_making_names(), array('find_photos', 'write_document')) as $name) {
		pg_assert_contains('No picture can be made here.', (string) (workspace_assist_making_call($name)['error'] ?? ''), $name);
	}

	pg_assert_same(0, $GLOBALS['wamt']['drawn']);
	pg_assert_same(array(), $GLOBALS['wamt']['config'], 'nothing is counted');
	pg_assert_same(array(), workspace_assist_making_call('find_photos')['photos'], 'free photos stay');

	// A document draws nothing, so the server that draws nothing makes it.
	pg_assert_false(strpos((string) json_encode(workspace_assist_making_call('write_document', array('title' => 'Week', 'text' => 'All well.'))), 'No picture can be made here.') !== false);
}

// A trial makes nothing, and stops at "Made things a run" where a run does.
function test_workspace_assist_making_trial_limit()
{
	$job = array('id' => 0, 'trial' => 1, 'config' => json_encode(array('assistant' => array('made_max' => 2))));
	$max = (int) ws_assist_job_settings($job)['made_max'];
	$state = array('made_logged' => 1);

	for ($n = 1; $n <= $max; $n++) {
		pg_assert_same(null, ws_assist_trial_made($state, $job, 'write_document', array('title' => 'Week ' . $n)));
	}

	pg_assert_same(null, ws_assist_trial_made($state, $job, 'write_document', array('title' => 'Week 1')), 'the same one again');
	pg_assert_same(null, ws_assist_trial_made($state, $job, 'edit_canvas', array('made' => 'x')), 'a change of one');
	pg_assert_same(null, ws_assist_trial_made($state, $job, 'draw_3d', array('made' => 'x')), 'a drawing changed');
	pg_assert_contains('its limit of ' . $max . ' made things', ws_assist_trial_made($state, $job, 'draft_post', array('title' => 'News'))['error']);

	foreach (array('ws_assist_making_run', 'ws_assist_live_run', 'ws_assist_work_post') as $function) {
		pg_assert_contains('ws_assist_trial_made($state, $job,', pg_test_function_source($function), $function);
	}
}
