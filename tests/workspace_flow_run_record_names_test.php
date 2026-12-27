<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a change box of a flow's run as an application reads it
 * (ws_flow_steps_as_read(), includes/workspace/change_scopes.php): the record
 * by its name and its values only with the scope that reads them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');

// A person who sees every record, and an application of theirs with these scopes.
function ws_flow_run_record_names_reader($scopes)
{
	$whole = array_values(array_unique(array_merge(array('erp:read', 'erp_cash:read'), array_map('ws_change_own_scope', ws_change_types()), array_column(ws_change_named_kinds(), 'scope'))));

	return array_merge(array(array('scopes' => $whole, 'open' => array(), 'channels' => array('names' => array(), 'ids' => array()))), ($scopes === null) ? array() : array(array('scopes' => $scopes, 'open' => array())));
}

function ws_flow_run_record_names_read($steps, $graph, $scopes, $run = null)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');

	return ws_flow_steps_as_read(array(), $steps, $graph, $scopes, $run, ws_flow_run_record_names_reader($scopes));
}

function ws_flow_run_record_names_tried($tried, $graph, $scopes)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');

	return ws_flow_tried_as_read(array(), array($tried), $graph, $scopes, null, ws_flow_run_record_names_reader($scopes))[0];
}

function ws_flow_run_record_names_graph($config = array())
{
	return array('nodes' => array(
		array('id' => 'c', 'kind' => 'change', 'config' => $config + array('record' => 'contact_group', 'action' => 'update', 'id' => 5, 'fields' => array('description' => 'Newer'))),
		array('id' => 'm', 'kind' => 'email', 'config' => array()),
		array('id' => 'e', 'kind' => 'for_each_end', 'config' => array('collect' => '{{node.c.text}}')),
	), 'edges' => array());
}

function ws_flow_run_record_names_step($node, $text, $status = 'done', $outcome = 'done', $data = array('record_id' => 5))
{
	return array('id' => 1, 'node_id' => $node, 'pass' => 0, 'status' => $status, 'outcome' => $outcome, 'effect' => '', 'attempt' => 1,
		'ready_at' => 0, 'claimed_at' => 0, 'finished_at' => 9, 'result' => json_encode(array('text' => $text, 'data' => $data), JSON_UNESCAPED_UNICODE));
}

function test_workspace_flow_run_change_box_names_its_record_with_the_scope()
{
	$graph = ws_flow_run_record_names_graph();
	$line = '“Zelda Quux” changed (Description: “Old” → “Newer”)';
	$steps = array(ws_flow_run_record_names_step('c', $line), ws_flow_run_record_names_step('m', 'Sent to 2 people'));

	// A person, and an application with the scope, read what is stored.
	pg_assert_same($steps, ws_flow_run_record_names_read($steps, $graph, null));
	pg_assert_same($steps, ws_flow_run_record_names_read($steps, $graph, array('workspace:read', 'contact_groups:read')));

	$read = ws_flow_run_record_names_read($steps, $graph, array('workspace:read'));
	pg_assert_same(lang('A change box ran.'), ws_flow_result_text($read[0]['result']));
	pg_assert_same($steps[1], $read[1]);
	pg_assert_same($read, ws_flow_run_record_names_read($read, $graph, array('workspace:read')));

	// The number of the record stays, as it does for a kind and number.
	$shown = ws_api_flow_run_step_present($read[0], $graph, true);
	pg_assert_same(array('record_id' => 5), (array) $shown['outputs']);
	pg_assert_same(false, strpos(json_encode($shown, JSON_UNESCAPED_UNICODE), 'Zelda'));
}

// Whichever way the box stands, no word of the record is in it.
function test_workspace_flow_run_change_box_unread_in_every_state()
{
	$graph = ws_flow_run_record_names_graph();

	foreach (array(array('done', 'done'), array('done', 'failed'), array('failed', ''), array('waiting', ''), array('skipped', '')) as $state) {
		$read = ws_flow_run_record_names_read(array(ws_flow_run_record_names_step('c', '“Zelda Quux” already held these values', $state[0], $state[1])), $graph, array('workspace:read'));
		pg_assert_same(false, strpos($read[0]['result'], 'Zelda'), implode(' ', $state));
		pg_assert_true(ws_flow_result_text($read[0]['result']) !== '', implode(' ', $state));
	}
}

// A field that points at a record of another kind asks that kind's scope as
// well, also where it is emptied; a kind nobody knows is not read.
function test_workspace_flow_run_change_box_asks_the_fields_kinds()
{
	$steps = array(ws_flow_run_record_names_step('c', '“Mug” changed (Folder: “Zelda” → “”)'));
	$found = 0;

	foreach (ws_change_types() as $type => $kind) {
		foreach ($kind['fields'] as $name => $field) {
			$points = ws_change_names_kind($type, $name, $field);
			$own = ws_change_own_scope($kind);

			if (($points === '') || ws_change_kind_read($points, array($own))) {
				continue;
			}

			$found++;
			$graph = ws_flow_run_record_names_graph(array('record' => $type, 'fields' => array($name => '')));
			$read = ws_flow_run_record_names_read($steps, $graph, array($own));
			pg_assert_same(false, strpos($read[0]['result'], 'Zelda'), $type . '.' . $name);
		}
	}

	pg_assert_true($found > 5);

	$read = ws_flow_run_record_names_read($steps, ws_flow_run_record_names_graph(array('record' => 'nosuch')), array('workspace:read'));
	pg_assert_same(false, strpos($read[0]['result'], 'Zelda'));
}

// The list a loop gathers from the box's sentence follows the box.
function test_workspace_flow_run_loop_list_follows_the_change_box()
{
	$graph = ws_flow_run_record_names_graph();
	$steps = array(ws_flow_run_record_names_step('e', 'Went through 1 item', 'done', 'done', array('count' => 1, 'list' => '["“Zelda Quux” changed"]')));
	$read = ws_flow_run_record_names_read($steps, $graph, array('workspace:read'));

	pg_assert_same(array('count' => 1, 'list' => '[]'), json_decode($read[0]['result'], true)['data']);
	pg_assert_same($steps, ws_flow_run_record_names_read($steps, $graph, array('contact_groups:read')));
}

// What trying the box says follows the same scopes.
function test_workspace_flow_run_tried_change_box_names_its_record_with_the_scope()
{
	$graph = ws_flow_run_record_names_graph();
	$tried = array('node_id' => 'c', 'said' => 'Changes “Zelda Quux”', 'outcome' => 'done');

	pg_assert_same($tried, ws_flow_run_record_names_tried($tried, $graph, null));
	pg_assert_same($tried, ws_flow_run_record_names_tried($tried, $graph, array('contact_groups:read')));
	pg_assert_same(lang('Change a record'), ws_flow_run_record_names_tried($tried, $graph, array('workspace:read'))['said']);
	pg_assert_same('Sends', ws_flow_run_record_names_tried(array('node_id' => 'm', 'said' => 'Sends'), $graph, array('workspace:read'))['said']);
}

// Every way a run's boxes are handed out goes through it.
function test_workspace_flow_run_every_reader_goes_through_it()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php') . file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php')
		. file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft.php') . file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/runs_ai.php');

	foreach (array('ws_api_flow_run_present' => 'ws_flow_steps_as_read(', 'ws_flow_runs_results' => 'ws_flow_steps_as_read(',
		'ws_api_flows_box_try' => 'ws_flow_tried_as_read(', 'ws_api_flows_trial' => 'ws_flow_tried_as_read(', 'ws_flow_card_tries' => 'ws_flow_tried_as_read(',
		'ws_runs_ai_boxes_as_read' => 'ws_flow_steps_as_read(') as $name => $call) {
		pg_assert_same(1, preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $body), $name);
		pg_assert_true(strpos($body[0], $call) !== false, $name);
	}
}
