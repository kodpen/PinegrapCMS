<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a value propose_change is given by name or in words: a task's
 * labels, column, department and estimate, a table row's cells, a plan and a
 * status. They go through the propose call itself, with the product's own
 * check of a field, its converters and its check of the whole; only what
 * reads the database is answered below (issue 23034).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/function_text.php');

foreach (array('ai', 'ai_change_fields', 'ai_kind_files', 'ai_new_records', 'ai_ws_kinds', 'ai_plan_kinds', 'change_currency', 'change_measures', 'change_moves', 'change_new', 'changes', 'labels', 'task_whole') as $_proposed_names_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $_proposed_names_file . '.php');
}

function _proposed_names_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;

	// Channels 1 and 2 both have a label "Acil" and a column "Bekliyor".
	// Person 2 may change nothing.
	$own = '
		function db($sql) { return true; }
		function db_items($sql) { return array(); }
		function db_item($sql) { return null; }
		// How many of the ids asked for are there.
		function db_value($sql) {
			if (!preg_match("/^SELECT COUNT\(\*\) FROM (\w+) WHERE \w+ IN \(([\d,]+)\)/", $sql, $of)) { return null; }
			$there = array("ws_labels" => array(1, 3, 4, 5, 6), "ws_channels" => array(1, 2), "ws_tasks" => array(101, 102), "user" => array(1), "ws_wtables" => array(1));
			return isset($there[$of[1]]) ? count(array_intersect(explode(",", $of[2]), $there[$of[1]])) : null;
		}
		function db_values($sql) { return array(); }
		function e($text) { return addslashes((string) $text); }
		function ws_changes_ready() { return true; }
		function ws_ai_propose_refusal() { return ""; }
		function ws_ai_viewer($id) { return ws_change_viewer_for_id($id); }
		function ws_change_viewer_for_id($id) { return array("id" => (int) $id, "role" => 0, "member" => true); }
		function ws_change_allowed($viewer, $type, $id = 0) { return $viewer["id"] === 1; }
		function ws_change_record($type, $id) {
			if ($type === "task") { return array("id" => $id, "channel_id" => $id - 100, "title" => "T", "description" => "", "status" => "waiting", "priority" => "normal", "department_id" => 0, "estimate_minutes" => 0); }
			return null;
		}
		// What a kind asks of its record, after its values are read.
		function ws_change_check($viewer, $type) { return ws_change_allowed($viewer, $type) ? "" : "No right."; }
		function pg_booking_resources_ready() { return true; }
		function ws_wtables_ready() { return true; }
		function ws_personal_plans_ready() { return true; }
		function ws_personal_plan_repeat_ready() { return true; }
		function ws_person_status_ready() { return true; }
		function ws_change_told_to_others() { return false; }
		function ws_change_card_told() { return array(); }
		function ws_change_twins_told() { return ""; }
		function ws_change_card_warns_answer() { return array(); }
		function ws_off_sale_told() { return array(); }
		function ws_channel($id) {
			if ((int) $id === 3) { return array("id" => 3, "kind" => "assistant", "assistant" => "ai", "created_by" => 1, "name" => "", "guest" => 0, "archived_at" => 0); }
			return in_array((int) $id, array(1, 2), true) ? array("id" => (int) $id, "kind" => "channel", "name" => "C" . $id, "guest" => 0, "archived_at" => 0) : null;
		}
		function ws_can_read_channel($viewer, $channel) { return (bool) $channel; }
		function ws_can_post_channel($viewer, $channel) { return (bool) $channel; }
		function ws_labels_ready() { return true; }
		function ws_label_can_read($viewer, $channel_id) { return true; }
		function ws_labels_rows($channel_id) {
			$all = array(0 => array(1 => "Ekip"), 1 => array(3 => "Acil", 4 => "İNDİRİM ışık"), 2 => array(5 => "Acil", 6 => "Yalnız depo"));
			$rows = array();
			foreach ($all[(int) $channel_id] ?? array() as $id => $name) { $rows[] = array("id" => $id, "channel_id" => (int) $channel_id, "name" => $name, "color" => "gray"); }
			return $rows;
		}
		function ws_departments() { return array(array("id" => 7, "name" => "Satış")); }
		function ws_channel_stages_ready() { return true; }
		function ws_channel_stages_view($channel) {
			$all = array(1 => array(array("id" => 13, "name" => "Sırada", "status" => "waiting"), array("id" => 11, "name" => "Bekliyor", "status" => "waiting")),
				2 => array(array("id" => 21, "name" => "Bekliyor", "status" => "doing"), array("id" => 22, "name" => "Raf", "status" => "waiting")));
			return $all[$channel["id"]];
		}
		function ws_wtable($id) { return ((int) $id === 1) ? array("id" => 1, "name" => "Stok") : null; }
		function ws_wtable_access($viewer, $table) { return "edit"; }
		function ws_wtable_may($access, $what) { return true; }
		function ws_wtable_columns($id) {
			return array(1 => array("id" => 1, "name" => "Ad", "type" => "text", "options" => array()), 2 => array("id" => 2, "name" => "Tutar", "type" => "money", "options" => array()));
		}
		function pg_shop_currency_code() { return "USD"; }
		function ws_change_currencies() { return array("USD" => array("code" => "USD", "rate" => "1"), "VND" => array("code" => "VND", "rate" => "25000")); }
		function ws_assist_job() { return array("id" => 1, "actor_id" => 1); }
		function ws_assist_making_names() { return array(); }
		function ws_assist_tr_propose_refusal() { return ""; }
		function ws_assist_change_refusal() { return ""; }
		function ws_assist_held() { return array(); }
		function ws_assist_log() {}
		function ws_assist_told_keep() {}
		function ws_assist_words_note() { return ""; }
		function ws_assist_gate() { return "propose"; }
	';
	eval('namespace pg_test_proposed_names; ' . $own);

	pg_test_functions_define(array(
		'includes/workspace/ai.php'               => array('ws_ai_propose_change'),
		'includes/workspace/ai_change_fields.php' => array(),
		'includes/workspace/changes.php'          => array('ws_changes_input'),
		'includes/workspace/task_whole.php'       => array('ws_ai_task_whole_propose', 'ws_ai_task_labels_beside'),
		'includes/workspace/labels.php'           => array(),
		'includes/workspace/ai_ws_kinds.php'      => array(),
		'includes/workspace/ai_plan_kinds.php'    => array(),
		'includes/workspace/ai_content_kinds.php' => array(),
		'includes/workspace/ai_agenda_kinds.php'  => array(),
		'includes/workspace/ai_booking_room_kinds.php' => array(),
		'includes/workspace/change_currency.php'  => array(),
		'includes/workspace/assist_jobs.php'      => array('ws_assist_tool_run'),
	), 'pg_test_proposed_names');
}

/** What the call is told; $state holds what was proposed before it. */
function _proposed_names_call($args, &$state, $row = array())
{
	_proposed_names_load();

	return \pg_test_proposed_names\ws_ai_propose_change($row + array('id' => 0, 'requested_by' => 1, 'channel_id' => 1, 'task_id' => 0, 'assist_job_id' => 0), $state, $args);
}

/** The values of the change that stands after one call, as its card keeps them, by field. */
function _proposed_names_kept($args, $why = '', $row = array())
{
	$state = array();
	$told = _proposed_names_call($args, $state, $row);
	pg_assert_true(!empty($told['ok']), $why . ' ' . json_encode($told, JSON_UNESCAPED_UNICODE));

	return _proposed_names_whole(reset($state['proposals']['changes']), $why, $row['channel_id'] ?? 1);
}

/** The same by the check of the whole alone, the door of the MCP server and the Site API. */
function _proposed_names_whole($change, $why = '', $channel_id = 1)
{
	_proposed_names_load();
	$checked = \pg_test_proposed_names\ws_changes_input(array($change), 1, $channel_id, 0, true);
	pg_assert_same('', $checked['error'], $why);

	return array_column($checked['rows'][0]['fields'] ?? array(), 'to', 'name');
}

function _proposed_names_task($fields, $id = 0)
{
	return array('type' => 'task', 'action' => ($id > 0) ? 'update' : 'create', 'id' => $id, 'fields' => $fields);
}

function test_proposed_names_new_task()
{
	$sent = array('title' => 'x', 'channel_id' => 1, 'labels' => array('Acil', 'Ekip'), 'column' => 'Bekliyor', 'department_id' => 'Satış', 'estimate_minutes' => '1,5 saat', 'blocked_by' => '<#task:101>');
	$kept = _proposed_names_kept(_proposed_names_task($sent));

	pg_assert_same(array(array(1, 3), 11, 7, 90, array(101)), array($kept['labels'], $kept['column'], $kept['department_id'], $kept['estimate_minutes'], $kept['blocked_by']));
	pg_assert_same($kept, _proposed_names_whole(_proposed_names_task($sent)), 'the MCP server and the Site API keep the same');

	// The field that says which channel stands last, or comes first in a call of its own.
	pg_assert_same(array(5), _proposed_names_kept(_proposed_names_task(array('labels' => 'Acil', 'title' => 'x', 'channel_id' => 2)))['labels']);

	$state = array();
	_proposed_names_call(_proposed_names_task(array('title' => 'x', 'channel_id' => 2)), $state);
	$told = _proposed_names_call(_proposed_names_task(array('labels' => array('Acil'), 'column' => 'Raf')), $state);
	pg_assert_true(!empty($told['ok']), json_encode($told));
	pg_assert_same(array('Acil'), reset($state['proposals']['changes'])['fields']['labels'], 'what is proposed stays as it was sent');
}

// Each channel's own, where two have one of the same name.
function test_proposed_names_change_with_several_fields()
{
	$sent = array('labels' => array('Acil'), 'column' => 'Bekliyor', 'estimate_minutes' => '2 h', 'department_id' => 'Satış');

	foreach (array(101 => array(array(3), 11), 102 => array(array(5), 21)) as $id => $own) {
		$kept = _proposed_names_kept(_proposed_names_task($sent, $id));
		pg_assert_same($own, array($kept['labels'], $kept['column']), 'task ' . $id);
		pg_assert_same(array(120, 7), array($kept['estimate_minutes'], $kept['department_id']));
		pg_assert_same($kept, _proposed_names_whole(_proposed_names_task($sent, $id)));
	}
}

function test_proposed_names_in_any_case()
{
	foreach (array('İNDİRİM IŞIK', 'indirim ışık', 'İndirim Işık') as $name) {
		pg_assert_same(array(4), _proposed_names_kept(_proposed_names_task(array('title' => 'x', 'channel_id' => 1, 'labels' => array($name))), $name)['labels'], $name);
	}

	$kept = _proposed_names_kept(_proposed_names_task(array('column' => 'BEKLİYOR', 'department_id' => 'SATIŞ'), 101));
	pg_assert_same(array(11, 7), array($kept['column'], $kept['department_id']));
}

// Refused in the first call, every one of them, each with the names there are.
function test_proposed_names_that_are_not_there()
{
	foreach (array(0, 101) as $id) {
		$state = array();
		$told = _proposed_names_call(_proposed_names_task(array('title' => 'x', 'labels' => array('Yalnız depo'), 'column' => 'Raf', 'department_id' => 'Yok', 'estimate_minutes' => 'soon', 'priority' => 'maybe')
			+ (($id > 0) ? array() : array('channel_id' => 1)), $id), $state);

		foreach (array('Nothing of this call is kept', 'Ekip, Acil, İNDİRİM ışık', 'Sırada, Bekliyor', 'Satış', 'estimate_minutes - ', 'priority - ') as $words) {
			pg_assert_contains($words, $told['error']);
		}

		pg_assert_true(empty($state['proposals']), 'nothing is kept');
	}

	// No channel is known: the check of the whole says it.
	$state = array();
	$told = _proposed_names_call(_proposed_names_task(array('title' => 'x', 'labels' => array('Acil'))), $state);
	pg_assert_contains('Ekip', json_encode($told, JSON_UNESCAPED_UNICODE));
}

// Who may not make the change is told no names.
function test_proposed_names_not_told_without_the_right()
{
	foreach (array(0, 101) as $id) {
		$state = array();
		$told = json_encode(_proposed_names_call(_proposed_names_task(array('title' => 'x', 'labels' => array('Yok'), 'department_id' => 'Yok') + (($id > 0) ? array() : array('channel_id' => 1)), $id), $state, array('requested_by' => 2)), JSON_UNESCAPED_UNICODE);
		pg_assert_false((strpos($told, 'Ekip') !== false) || (strpos($told, 'Satış') !== false), $told);
	}
}

function test_proposed_names_propose_task_and_a_flows_job()
{
	_proposed_names_load();
	$row = array('id' => 0, 'requested_by' => 1, 'channel_id' => 1, 'task_id' => 0, 'assist_job_id' => 0);
	$state = array();
	$told = \pg_test_proposed_names\ws_ai_task_whole_propose($row, $state, array('title' => 'x', 'labels' => array('Acil'), 'column' => 'Bekliyor', 'estimate' => '45 dk'));
	pg_assert_true(!empty($told['ok']), json_encode($told, JSON_UNESCAPED_UNICODE));
	$kept = _proposed_names_whole(reset($state['proposals']['changes']));
	pg_assert_same(array(array(3), 11, 45), array($kept['labels'], $kept['column'], $kept['estimate_minutes']));

	$state = array();
	$told = \pg_test_proposed_names\ws_assist_tool_run(array('assist_job_id' => 1) + $row, $state, 'propose_change', _proposed_names_task(array('title' => 'x', 'channel_id' => 1, 'labels' => array('Acil'), 'department_id' => 'Satış')));
	pg_assert_true(!empty($told['ok']), json_encode($told, JSON_UNESCAPED_UNICODE));
}

// The other kinds whose value is another one by the time it is kept.
function test_proposed_names_of_the_other_kinds()
{
	$cells = array('Ad' => 'Vida', 'Tutar' => array('amount' => 100, 'currency' => 'TRY'));
	$kept = _proposed_names_kept(array('type' => 'table_row', 'action' => 'create', 'fields' => array('cells' => $cells, 'table_id' => 1)));
	pg_assert_same('Vida', $kept['cells']['Ad']);

	$state = array();
	$told = _proposed_names_call(array('type' => 'table_row', 'action' => 'create', 'fields' => array('table_id' => 1, 'cells' => array('Yok' => 'a'))), $state);
	pg_assert_contains('Ad, Tutar', $told['error'], 'the columns there are');

	$kept = _proposed_names_kept(array('type' => 'booking_room', 'action' => 'create', 'fields' => array('name' => 'Oda', 'days_out_of_use' => array('2027-01-05 open 09:00-12:00'))));
	pg_assert_true(!empty($kept['days_out_of_use']));

	$kept = _proposed_names_kept(array('type' => 'plan_item', 'action' => 'create', 'fields' => array('title' => 'p', 'kind' => 'meeting', 'start_date' => '2027-01-05')));
	pg_assert_same('2027-01-05', $kept['start_date']);

	// A price told in another currency is held against its field in the shop's.
	$kept = _proposed_names_kept(array('type' => 'product', 'action' => 'create', 'currency' => 'VND', 'fields' => array('name' => 'P-1', 'price' => 5000000000)));
	pg_assert_same(200000, $kept['price']);

	$state = array();
	$told = _proposed_names_call(array('type' => 'product', 'action' => 'create', 'fields' => array('name' => 'P-1', 'price' => 5000000000)), $state);
	pg_assert_contains('price', $told['error'], 'in the shop\'s own it is too much');
}

function test_proposed_names_own_plan_and_status()
{
	$talk = array('channel_id' => 3);
	$kept = _proposed_names_kept(array('type' => 'own_plan', 'action' => 'create', 'fields' => array('title' => 'Trip', 'start_date' => '2027-01-05', 'steps' => array(array('title' => 'Buy tickets'), array('title' => 'Pack', 'day' => '2027-01-04')))), 'plan', $talk);
	pg_assert_same(2, count($kept['steps']), json_encode($kept));

	// A step that is no step is refused, not left out.
	$state = array();
	$told = _proposed_names_call(array('type' => 'own_plan', 'action' => 'create', 'fields' => array('title' => 'Trip', 'start_date' => '2027-01-05', 'steps' => array('Buy tickets'))), $state, $talk);
	pg_assert_contains('steps - ', $told['error'] ?? '');

	// An hour takes the place of "end"; a status that is cleared keeps its kind alone.
	$kept = _proposed_names_kept(array('type' => 'own_status', 'action' => 'create', 'fields' => array('kind' => 'busy', 'until' => '2027-01-05 18:00', 'end' => 'at')), 'until', $talk);
	pg_assert_same(array('kind', 'until'), array_keys($kept));
	$kept = _proposed_names_kept(array('type' => 'own_status', 'action' => 'create', 'fields' => array('kind' => 'clear', 'note' => array('x'))), 'clear', $talk);
	pg_assert_same(array('kind'), array_keys($kept));
}

// "The labels here" are a task's as often as an order's shipping label.
function test_proposed_names_task_labels_beside_a_search()
{
	_proposed_names_load();
	$told = \pg_test_proposed_names\ws_ai_task_labels_beside(array('id' => 1), array('id' => 2));
	pg_assert_same(array('Ekip', 'Acil', 'Yalnız depo'), $told['task_labels']);
	pg_assert_same(array('Ekip'), \pg_test_proposed_names\ws_ai_task_labels_beside(array('id' => 1), null)['task_labels'], 'with no channel, the team\'s');
}
