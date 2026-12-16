<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for task labels (includes/workspace/labels.php) that need no
 * database: the tones, a name as it is kept, the checks of a label's fields
 * and of a task's labels, the next tone a new label starts with, the routes
 * and the Team and working hours row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/labels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/team_fold.php');

function test_workspace_labels_tones_and_limits()
{
	pg_assert_same(array('gray', 'blue', 'teal', 'green', 'amber', 'orange', 'rose', 'violet'), ws_label_tones(), 'the look\'s eight tones in order');
	pg_assert_same(50, WS_LABELS_TEAM_MAX, 'the team keeps 50');
	pg_assert_same(30, WS_LABELS_CHANNEL_MAX, 'a channel keeps 30');
	pg_assert_same(10, WS_TASK_LABELS_MAX, 'a task carries 10');
	pg_assert_same(50, ws_label_limit(0), 'the team\'s limit');
	pg_assert_same(30, ws_label_limit(7), 'a channel\'s limit');

	foreach (ws_label_tones() as $tone) {
		pg_assert_true((bool) preg_match('/^#[0-9a-f]{6}$/', ws_label_tone_colour($tone)), $tone . ' has a colour');
	}

	pg_assert_same(ws_label_tone_colour('gray'), ws_label_tone_colour('pink'), 'an unknown tone is gray');
	pg_assert_same('blue', ws_label_next_tone(array('gray', 'teal')), 'the first unused tone');
	pg_assert_same('gray', ws_label_next_tone(ws_label_tones()), 'gray when all are used');
}

function test_workspace_labels_name_clean()
{
	pg_assert_same('Launch week', ws_label_name_clean("  Launch \t\n week "), 'spaces run together and trimmed');
	pg_assert_same('a b', ws_label_name_clean("a\x00b"), 'control characters become a space');
	pg_assert_same('', ws_label_name_clean(array('x')), 'not a scalar');
}

function test_workspace_labels_fields_check()
{
	$new = ws_label_fields_check(array('name' => ' Bug ', 'tone' => 'Rose'), null, array('Design'), 3, 50);
	pg_assert_true($new['ok'], 'a new label passes');
	pg_assert_same(array('name' => 'Bug', 'tone' => 'rose'), $new['sets'], 'name cleaned, tone in lower case');

	$gray = ws_label_fields_check(array('name' => 'Bug'), null, array(), 0, 50);
	pg_assert_same('gray', $gray['sets']['tone'], 'a new label without a tone is gray');

	pg_assert_same('name_empty', ws_label_fields_check(array('name' => '  '), null, array(), 0, 50)['error'], 'empty name');
	pg_assert_same('name_too_long', ws_label_fields_check(array('name' => str_repeat('ş', 41)), null, array(), 0, 50)['error'], 'over 40 characters');
	pg_assert_true(ws_label_fields_check(array('name' => str_repeat('ş', 40)), null, array(), 0, 50)['ok'], '40 multibyte characters pass');
	pg_assert_same('name_taken', ws_label_fields_check(array('name' => 'design'), null, array('Design'), 1, 50)['error'], 'a name of the same place, case not counted');
	pg_assert_same('tone_invalid', ws_label_fields_check(array('name' => 'Bug', 'tone' => 'pink'), null, array(), 0, 50)['error'], 'an unknown tone');
	pg_assert_same('limit_reached', ws_label_fields_check(array('name' => 'Bug'), null, array(), 50, 50)['error'], 'the place is full');

	$label = array('id' => 4, 'name' => 'Bug', 'tone' => 'rose');
	$change = ws_label_fields_check(array('tone' => 'blue'), $label, array('Design'), 50, 50);
	pg_assert_true($change['ok'], 'a change is not held by the limit');
	pg_assert_same(array('tone' => 'blue'), $change['sets'], 'only the fields sent');
	pg_assert_same('tone_invalid', ws_label_fields_check(array('tone' => ''), $label, array(), 0, 50)['error'], 'a change may not empty the tone');
}

function test_workspace_labels_fields_check_turkish_case()
{
	// The capital of i is İ and the capital of ı is I in Turkish: a name in
	// capitals is the name the place already has.
	pg_assert_same('name_taken', ws_label_fields_check(array('name' => 'İade'), null, array('iade'), 1, 50)['error'], 'İade is iade');
	pg_assert_same('name_taken', ws_label_fields_check(array('name' => 'İADE'), null, array('İade'), 1, 50)['error'], 'İADE is İade');
	pg_assert_same('name_taken', ws_label_fields_check(array('name' => 'IŞIK'), null, array('Işık'), 1, 50)['error'], 'IŞIK is Işık');
	pg_assert_same('name_taken', ws_label_fields_check(array('name' => 'IDEA'), null, array('idea'), 1, 50)['error'], 'IDEA is still idea');

	// Two words that differ by a letter stay two names.
	pg_assert_true(ws_label_fields_check(array('name' => 'kır'), null, array('kir'), 1, 50)['ok'], 'kır is not kir');
	pg_assert_true(ws_label_fields_check(array('name' => 'Kır'), null, array('Kir'), 1, 50)['ok'], 'Kır is not Kir');
}

function test_workspace_labels_task_pick()
{
	$labels = array(
		1 => array('id' => 1, 'channel_id' => 0, 'archived_at' => 0),
		2 => array('id' => 2, 'channel_id' => 7, 'archived_at' => 0),
		3 => array('id' => 3, 'channel_id' => 8, 'archived_at' => 0),
		4 => array('id' => 4, 'channel_id' => 0, 'archived_at' => 1700000000),
	);

	$ok = ws_task_labels_pick(array('2', 1, 2), $labels, array(), 7);
	pg_assert_true($ok['ok'], 'the team\'s and the channel\'s');
	pg_assert_same(array(2, 1), $ok['ids'], 'unique, in the order asked');

	pg_assert_same(array(), ws_task_labels_pick(array(), $labels, array(1), 7)['ids'], 'an empty list takes them all off');
	pg_assert_same('label_elsewhere', ws_task_labels_pick(array(3), $labels, array(), 7)['error'], 'another channel\'s label');
	pg_assert_same('label_elsewhere', ws_task_labels_pick(array(2), $labels, array(), 0)['error'], 'a channel\'s label on a task without a channel');
	pg_assert_same('label_unknown', ws_task_labels_pick(array(9), $labels, array(), 7)['error'], 'a label that does not exist');
	pg_assert_same('label_archived', ws_task_labels_pick(array(4), $labels, array(), 7)['error'], 'an archived label is not put on anew');
	pg_assert_true(ws_task_labels_pick(array(4, 1), $labels, array(4), 7)['ok'], 'an archived label may stay');
	pg_assert_same('labels_invalid', ws_task_labels_pick('1,2', $labels, array(), 7)['error'], 'not a list');
	pg_assert_same('labels_invalid', ws_task_labels_pick(array('x'), $labels, array(), 7)['error'], 'not an id');

	$many = array();
	$ids = array();

	for ($i = 1; $i <= 11; $i++) {
		$many[$i] = array('id' => $i, 'channel_id' => 0, 'archived_at' => 0);
		$ids[] = $i;
	}

	pg_assert_same('labels_too_many', ws_task_labels_pick($ids, $many, array(), 0)['error'], 'the eleventh label');
	pg_assert_true(ws_task_labels_pick(array_slice($ids, 0, 10), $many, array(), 0)['ok'], 'ten labels pass');
}

function test_workspace_labels_settings_row()
{
	pg_assert_same(array('ws-departments', 'ws-people', 'ws-labels', 'ws-defaults', 'ws-calendar'), ws_team_fold_order(true, true), 'Labels after the team members');
	pg_assert_same(lang('Labels'), ws_team_fold_face('ws-labels')['name'], 'the row is named Labels');
	pg_assert_same(lang('No label yet'), ws_team_fold_labels(array('active' => 0, 'archived' => 0))['line'], 'no label');
	pg_assert_same(lang('1 label'), ws_team_fold_labels(array('active' => 1, 'archived' => 0))['line'], 'one label');
	pg_assert_same(lang(array('string' => '{var:1} labels', 'vars' => 8)) . ' · ' . lang(array('string' => '{var:1} in the archive', 'vars' => 2)), ws_team_fold_labels(array('active' => 8, 'archived' => 2))['line'], 'eight and two archived');
	pg_assert_same(lang('Blue') . ' · ' . lang('On 1 task'), ws_settings_label_line('blue', 1), 'a row\'s line');
}

function test_workspace_labels_routes()
{
	if (!function_exists('ws_label_api_routes')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_labels.php');
	}

	$routes = array();

	foreach (ws_label_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	pg_assert_same(array('workspace.labels.list', 'workspace.labels.create', 'workspace.labels.update', 'workspace.labels.archive', 'workspace.tasks.labels.set'), array_keys($routes), 'the label routes');

	foreach ($routes as $id => $route) {
		if ($route['method'] !== 'GET') {
			pg_assert_true(!empty($route['dry_run']), $id . ' has a dry run');
		}

		pg_assert_true(!isset($route['mcp']) || $route['mcp'] !== false, $id . ' is an MCP tool');
	}

	pg_assert_same('tasks:write', $routes['workspace.tasks.labels.set']['scope'], 'a task\'s labels are a task write');
}

function test_workspace_labels_kept_on_a_move()
{
	$labels = array(
		array('id' => 3, 'channel_id' => 0),
		array('id' => 8, 'channel_id' => 5),
		array('id' => 9, 'channel_id' => 7),
		array('id' => 4, 'channel_id' => null),
	);

	pg_assert_same(array(3, 9, 4), ws_task_labels_kept_in($labels, 7), 'the team\'s and the new channel\'s stay, the old channel\'s go');
	pg_assert_same(array(3, 4), ws_task_labels_kept_in($labels, 0), 'a task taken out of every channel keeps the team\'s');
	pg_assert_same(array(), ws_task_labels_kept_in(array(), 5), 'no label');
}

function test_workspace_labels_known_to_a_reader_outside_the_channel()
{
	$rows = array(
		array('id' => 3, 'channel_id' => 0, 'archived_at' => 0),
		array('id' => 8, 'channel_id' => 5, 'archived_at' => 0),
		array('id' => 9, 'channel_id' => 5, 'archived_at' => 0),
	);
	$reads = function ($channel_id) { return (int) $channel_id !== 5; };

	pg_assert_same(array(3, 8), array_keys(ws_task_labels_known($rows, array(8), $reads)), 'a label the task carries stays known to who may change the task without reading its channel');
	pg_assert_same(array(3), array_keys(ws_task_labels_known($rows, array(), $reads)), 'one it does not carry counts as missing');
	pg_assert_same(array(3, 8, 9), array_keys(ws_task_labels_known($rows, array(), function () { return true; })), 'a reader of the channel knows them all');

	// The whole set sent back with a team label added is let through.
	$pick = ws_task_labels_pick(array(8, 3), ws_task_labels_known($rows, array(8), $reads), array(8), 5);
	pg_assert_true($pick['ok'], 'a team label added beside the channel\'s');
}
