<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a flow whose box writes the answer of an assistant where people
 * outside the team may read it (includes/workspace/flow_unread_answers.php):
 * the check before a flow is turned on names it for every kind of the one
 * list, only a person turns such a flow on, and a duty of the Site keeper
 * holds none.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_texts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A flow of one start, one giver and the boxes given.
function workspace_flow_unread_test_graph($boxes, $giver = 'ai')
{
	return ws_flow_graph_normalize(array('nodes' => array_merge(array(
		array('id' => 'start', 'kind' => 'manual', 'config' => array()),
		array('id' => 'mind', 'kind' => $giver, 'label' => 'Mind', 'config' => array('prompt' => 'Say it', 'instruction' => 'Say it')),
	), $boxes), 'edges' => array()));
}

function workspace_flow_unread_test_box($kind, $config, $id = 'out')
{
	return array('id' => $id, 'kind' => $kind, 'label' => ucfirst($id), 'config' => $config);
}

function workspace_flow_unread_test_found($boxes, $giver = 'ai')
{
	return array_map(function ($one) {
		return $one['node'] . '<' . implode(',', $one['givers']);
	}, ws_flow_unread_answers(workspace_flow_unread_test_graph($boxes, $giver)));
}

function test_workspace_flow_unread_every_box_that_writes()
{
	$writers = array(
		array('post', array('body' => 'New: {{node.mind.answer}}')),
		array('checkin', array('question' => '{{node.mind.answer}}')),
		array('report', array('title' => '{{node.mind.answer}}')),
		array('task', array('title' => '{{node.mind.answer|none}}')),
		array('task_open', array('title' => '{{node.mind.answer}}')),
		array('approval', array('title' => 'May it?', 'text' => '{{node.mind.answer}}')),
		array('row_add', array('table_id' => 3, 'cells' => '{"4":"{{node.mind.answer}}"}')),
		array('row_set', array('table_id' => 3, 'row' => '9', 'cells' => '{"4":"{{node.mind.answer}}"}')),
		array('agent', array('prompt' => 'Look: {{node.mind.answer}}')),
		array('write_post', array('prompt' => 'About {{node.mind.answer}}', 'publish' => true)),
	);

	foreach ($writers as $writer) {
		foreach (array('ai', 'agent', 'assist') as $giver) {
			pg_assert_same(array('out<mind'), workspace_flow_unread_test_found(array(workspace_flow_unread_test_box($writer[0], $writer[1])), $giver), $writer[0] . ' of ' . $giver);
		}
	}
}

function test_workspace_flow_unread_what_is_not_named()
{
	$quiet = array(
		'words of its own'          => array('post', array('body' => 'Good morning')),
		'the start\'s value'        => array('post', array('body' => '{{trigger.text}}')),
		'how the box ended'         => array('post', array('body' => '{{node.mind.outcome}} {{node.mind.status}}')),
		'a task\'s description'     => array('task', array('title' => 'Look', 'description' => '{{node.mind.answer}}')),
		'which row, no text'        => array('row_set', array('table_id' => 3, 'row' => '{{node.mind.answer}}', 'cells' => '{"4":"x"}')),
		'a post kept as a draft'    => array('write_post', array('prompt' => 'About {{node.mind.answer}}', 'publish' => false)),
		'a notice of the team'      => array('notify', array('text' => '{{node.mind.answer}}')),
		'a record deleted'          => array('change', array('record' => 'product', 'action' => 'delete', 'id' => 7, 'fields' => array('title' => '{{node.mind.answer}}'))),
	);

	foreach ($quiet as $why => $box) {
		pg_assert_same(array(), workspace_flow_unread_test_found(array(workspace_flow_unread_test_box($box[0], $box[1]))), $why);
	}

	pg_assert_same(array(), workspace_flow_unread_test_found(array(workspace_flow_unread_test_box('post', array('body' => '{{node.mind.count}} changes'))), 'assist'), 'a count is no text');
	pg_assert_same(array('out<mind'), workspace_flow_unread_test_found(array(workspace_flow_unread_test_box('post', array('body' => '{{node.mind.count}} changes: {{node.mind.summary}}'))), 'assist'));
}

// Every kind of the list is read, whichever box writes it: a kind the check
// passes over is red here, by its name.
function test_workspace_flow_unread_every_kind_of_the_list()
{
	$kinds = ws_outside_texts_kinds();

	foreach ($kinds['waits'] as $kind => $fields) {
		$box = workspace_flow_unread_test_box('change', array('record' => $kind, 'action' => 'update', 'id' => 7, 'fields' => array(($fields === null) ? 'title' : $fields[0] => '{{node.mind.answer}}')));
		$named = !in_array($kind, ws_flow_unread_team_kinds($kinds), true);

		pg_assert_same($named ? array('out<mind') : array(), workspace_flow_unread_test_found(array($box)), $kind);
	}

	foreach (array_keys($kinds['goes']) as $kind) {
		pg_assert_same(array(), workspace_flow_unread_test_found(array(workspace_flow_unread_test_box('change', array('record' => $kind, 'action' => 'update', 'id' => 7, 'fields' => array('title' => '{{node.mind.answer}}'))))), $kind . ' is on the other side');
	}

	pg_assert_same(array(), workspace_flow_unread_test_found(array(workspace_flow_unread_test_box('change', array('record' => 'offer', 'action' => 'update', 'id' => 7, 'fields' => array('status' => '{{node.mind.answer}}'))))), 'a field the list does not name');
	pg_assert_same(array('out<mind'), workspace_flow_unread_test_found(array(workspace_flow_unread_test_box('change', array('record' => 'form', 'action' => 'update', 'id' => 7, 'fields' => array('answers' => array('3' => '{{node.mind.answer}}')))))), 'a set of values');
}

// Each step box is placed: by the kind it writes, which the list holds, or
// with the reason it writes none.
function test_workspace_flow_unread_every_box_is_placed()
{
	$kinds = ws_outside_texts_kinds();
	$writes = ws_flow_unread_writers();
	$others = ws_flow_unread_others();

	foreach (array_keys(array_filter(ws_step_kinds(), function ($info) { return !empty($info['texts']); })) as $kind) {
		pg_assert_true(isset($writes[$kind]) xor isset($others[$kind]), 'the box ' . $kind . ' stands in one of the two');
	}

	foreach ($writes as $kind => $write) {
		pg_assert_true(array_key_exists($write['record'], $kinds['waits']), $kind . ' writes ' . $write['record'] . ', a kind of the list');
		$known = ($kind === 'task') ? array('title', 'description') : ws_step_kinds()[$kind]['texts'];
		pg_assert_same(array(), array_diff($write['keys'], $known), $kind);
	}
}

// Kinds the list marks as read by the team alone are not named.
function test_workspace_flow_unread_the_teams_kinds()
{
	$graph = workspace_flow_unread_test_graph(array(
		workspace_flow_unread_test_box('post', array('body' => '{{node.mind.answer}}'), 'one'),
		workspace_flow_unread_test_box('row_add', array('table_id' => 3, 'cells' => '{"4":"{{node.mind.answer}}"}'), 'two'),
	));
	$kinds = ws_outside_texts_kinds();
	$named = function ($team) use ($graph, $kinds) {
		return array_column(ws_flow_unread_answers($graph, $team + $kinds), 'node');
	};

	pg_assert_same(array('one', 'two'), $named(array('team' => array())));
	pg_assert_same(array('two'), $named(array('team' => array('channel_message'))));
	pg_assert_same(array('two'), $named(array('team' => array('channel_message' => 'only the team reads it'))), 'with its reason');
	pg_assert_same(array(), $named(array('team' => array('channel_message' => null, 'table_row' => null))));
}

// The answer handed on through other boxes and a variable.
function test_workspace_flow_unread_through_other_boxes()
{
	$post = function ($text) {
		return workspace_flow_unread_test_box('post', array('body' => $text));
	};

	pg_assert_same(array('out<mind'), workspace_flow_unread_test_found(array(
		workspace_flow_unread_test_box('value', array('rule' => 'join', 'a' => 'Now: ', 'b' => '{{node.mind.answer}}'), 'made'), $post('{{node.made.value}}'))));
	pg_assert_same(array('out<mind'), workspace_flow_unread_test_found(array(
		workspace_flow_unread_test_box('set_variable', array('name' => 'said', 'op' => 'set', 'value' => '{{node.mind.answer}}'), 'keep'), $post('{{var.said|none}}'))));
	pg_assert_same(array(), workspace_flow_unread_test_found(array(
		workspace_flow_unread_test_box('set_variable', array('name' => 'said', 'op' => 'set', 'value' => '{{node.mind.answer}}'), 'keep'), $post('{{var.other}}'))), 'another variable');
	pg_assert_same(array('out<mind'), workspace_flow_unread_test_found(array(
		workspace_flow_unread_test_box('for_each', array('list' => '{{node.mind.items}}', 'fields' => array('title')), 'each'), $post('{{node.each.title}}')), 'assist'));
	pg_assert_same(array(), workspace_flow_unread_test_found(array(
		workspace_flow_unread_test_box('for_each', array('list' => '{{node.mind.items}}'), 'each'), $post('Item {{node.each.index}}')), 'assist'), 'the number of the item');
	pg_assert_same(array('out<mind'), workspace_flow_unread_test_found(array(
		workspace_flow_unread_test_box('for_each', array('list' => '{{node.mind.items}}'), 'each'),
		workspace_flow_unread_test_box('for_each_end', array('for_each' => 'each', 'collect' => '{{node.each.item}}'), 'end'), $post('{{node.end.list}}')), 'assist'));
	pg_assert_same(array(), workspace_flow_unread_test_found(array(
		workspace_flow_unread_test_box('value', array('a' => '{{node.two.value}}'), 'one'), workspace_flow_unread_test_box('value', array('a' => '{{node.one.value}}'), 'two'), $post('{{node.one.value}}'))), 'a circle ends');
}

function test_workspace_flow_unread_the_line()
{
	$graph = workspace_flow_unread_test_graph(array(workspace_flow_unread_test_box('post', array('body' => '{{node.mind.answer}}'))));
	$told = array_values(array_filter(ws_flow_warnings($graph), function ($one) {
		return $one['code'] === 'unread_answer';
	}));

	pg_assert_same(1, count($told));
	pg_assert_same('out', $told[0]['node']);
	pg_assert_true($told[0]['warning'], 'it stops no person');

	foreach (array('Out', 'Mind', 'nobody reads the text', 'a visitor\'s comment') as $words) {
		pg_assert_contains($words, $told[0]['text']);
	}

	pg_assert_same($told[0]['text'], ws_flow_unread_line($graph));
	pg_assert_same('', ws_flow_unread_line(workspace_flow_unread_test_graph(array(workspace_flow_unread_test_box('post', array('body' => 'Hi'))))));
	pg_assert_contains('ws_flow_warnings(', pg_test_function_source('ws_flow_draft_checks'), 'the check before a flow is turned on');
	pg_assert_same(array($told[0]['text']), ws_step_post_box_draft_notes($graph, array('mind')), 'the card of a change an assistant drew');
}

// The proposal's card, and who may apply it.
function test_workspace_flow_unread_a_proposal_to_turn_on()
{
	$graph = workspace_flow_unread_test_graph(array(workspace_flow_unread_test_box('post', array('body' => '{{node.mind.answer}}'))));
	$code = 'namespace PgTestUnread; class world { public static $graphs = array(); }'
		. 'function ws_flow($id) { return isset(world::$graphs[$id]) ? array("id" => $id, "version_id" => $id) : null; }'
		. 'function ws_flow_version($id) { return array("id" => $id); }'
		. 'function ws_flow_graph_of($version) { return world::$graphs[$version["id"]]; }'
		. 'function ws_flow_asks($id, $types) { return false; }';

	foreach (array('ws_flow_unread_turned_on', 'ws_change_row_asks_always') as $function) {
		$code .= "\n" . pg_test_function_source($function);
	}

	eval($code);
	\PgTestUnread\world::$graphs = array(1 => $graph, 2 => workspace_flow_unread_test_graph(array()));
	$row = function ($flow, $name, $to) {
		return array('record_type' => 'flow_state', 'action' => 'update', 'record_id' => $flow, 'fields' => json_encode(array(array('name' => $name, 'from' => '', 'to' => $to))));
	};
	$types = array('flow_state' => array('fields' => array(), 'actions' => array('update')));

	pg_assert_contains('nobody reads the text', \PgTestUnread\ws_flow_unread_turned_on($row(1, 'live', '1')));
	pg_assert_same('', \PgTestUnread\ws_flow_unread_turned_on($row(1, 'live', '0')), 'turned off');
	pg_assert_same('', \PgTestUnread\ws_flow_unread_turned_on($row(2, 'live', '1')), 'a flow without one');
	pg_assert_same('', \PgTestUnread\ws_flow_unread_turned_on($row(9, 'live', '1')), 'a flow that is gone');
	pg_assert_same('', \PgTestUnread\ws_flow_unread_turned_on(array('record_type' => 'product') + $row(1, 'live', '1')), 'another kind');

	pg_assert_true(\PgTestUnread\ws_change_row_asks_always($row(1, 'live', '1'), $types), 'a person alone');
	pg_assert_false(\PgTestUnread\ws_change_row_asks_always($row(1, 'live', '0'), $types));
	pg_assert_false(\PgTestUnread\ws_change_row_asks_always($row(2, 'live', '1'), $types));

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
	pg_assert_contains('ws_flow_unread_turned_on($row)', pg_test_function_source('ws_change_card_warning'), 'the card says it');
}

// A key and a connection meet the code of its own before the general refusal.
function test_workspace_flow_unread_the_api_code()
{
	foreach (array('ws_api_flows_publish', 'ws_api_flows_resume') as $handler) {
		$source = pg_test_function_source($handler);
		$gate = strpos($source, 'ws_api_flow_unread_gate(');
		pg_assert_true(($gate !== false) && ($gate < strpos($source, 'ws_api_own_words_only(')), $handler);
	}

	$apply = pg_test_function_source('ws_api_changes_apply');
	$gate = strpos($apply, 'ws_api_change_unread_gate(');
	pg_assert_true(($gate !== false) && ($gate < strpos($apply, 'ws_api_person_only(')), 'a proposal applied');

	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	pg_assert_same(403, api_error_catalogue()['flow_needs_person'][0]);

	foreach (ws_api_routes() as $route) {
		if (in_array($route['id'], array('workspace.flows.publish', 'workspace.flows.resume', 'workspace.changes.apply'), true)) {
			pg_assert_contains('flow_needs_person', $route['description'], $route['id']);
		}
	}
}

function test_workspace_flow_unread_a_duty_of_the_keeper()
{
	$source = pg_test_function_source('ws_site_keeper_duty_write');
	$check = strpos($source, 'ws_flow_unread_duty_refusal($graph)');
	pg_assert_true(($check !== false) && ($check < strpos($source, 'ws_flow_resume(')) && ($check < strpos($source, 'ws_flow_save(')), 'before anything is written');

	$graph = workspace_flow_unread_test_graph(array(workspace_flow_unread_test_box('post', array('body' => '{{node.mind.answer}}'))), 'assist');
	pg_assert_true(ws_flow_unread_duty_refusal($graph) !== '');
	pg_assert_same('', ws_flow_unread_duty_refusal(workspace_flow_unread_test_graph(array(), 'assist')));
}
