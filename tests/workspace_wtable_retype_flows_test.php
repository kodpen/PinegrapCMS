<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what flows typed for a workflow table column, carried to its
 * new type (includes/workspace/wtable_retype_flows.php): a condition, a
 * written value, a value of the run, a draft and versions that differ, and
 * what a person who does not reach a flow is told.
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

function ws_wtable_retype_flows_test_column($type, $options = array())
{
	return array('id' => 12, 'name' => 'Rate', 'type' => $type, 'options' => ws_wtable_column_options_check($type, $options)['value']);
}

// A condition converted: "op value", "run", or the error.
function ws_wtable_retype_flows_test_where($from, $to, $op, $value)
{
	$got = ws_wtable_retype_condition($from, $to, array('column' => 12, 'op' => $op, 'value' => $value));

	return ($got['error'] !== '') ? 'error:' . $got['error'] : ($got['run'] ? 'run' : trim($got['op'] . ' ' . $got['value']));
}

function ws_wtable_retype_flows_test_cell($from, $to, $value, $kind = 'row_set')
{
	$got = ws_wtable_retype_typed_cell($from, $to, $value, $kind);

	return ($got['error'] !== '') ? 'error:' . $got['error'] : ($got['run'] ? 'run' : $got['value']);
}

// A graph as the store keeps it.
function ws_wtable_retype_flows_test_graph($where, $cells, $table_id = 7)
{
	return json_encode(ws_flow_graph_normalize(array('v' => 1, 'nodes' => array(
		array('id' => 'start', 'kind' => 'manual', 'label' => 'Start', 'config' => array()),
		array('id' => 'read', 'kind' => 'rows_get', 'label' => 'High rates', 'config' => array('table_id' => $table_id, 'where' => $where)),
		array('id' => 'add', 'kind' => 'row_add', 'label' => 'New rate', 'config' => array('table_id' => $table_id, 'cells' => $cells)),
	), 'edges' => array(array('from' => 'start', 'to' => 'read', 'on' => 'next'), array('from' => 'read', 'to' => 'add', 'on' => 'done')))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function ws_wtable_retype_flows_test_config($json, $box, $key)
{
	foreach (json_decode($json, true)['nodes'] as $node) {
		if ($node['id'] === $box) {
			return json_decode($node['config'][$key], true);
		}
	}
}

function test_workspace_wtable_retype_flows_condition()
{
	$number = ws_wtable_retype_flows_test_column('number', array('decimals' => 2));
	$money = ws_wtable_retype_flows_test_column('money');
	$text = ws_wtable_retype_flows_test_column('text');
	$box = ws_wtable_retype_flows_test_column('checkbox');

	pg_assert_same('gte 50000', ws_wtable_retype_flows_test_where($number, $money, 'gte', '500'), '500 stays 500.00');
	pg_assert_same('gte 500', ws_wtable_retype_flows_test_where($money, $number, 'gte', '50000'), 'and back');
	pg_assert_same('lt 12.5', ws_wtable_retype_flows_test_where($money, $number, 'lt', '1250'));
	pg_assert_same('eq 12500', ws_wtable_retype_flows_test_where($money, ws_wtable_retype_flows_test_column('money', array('decimals' => 3)), 'eq', '1250'), 'other decimals');
	pg_assert_same('error:decimals_lost', ws_wtable_retype_flows_test_where($money, ws_wtable_retype_flows_test_column('money', array('decimals' => 0)), 'eq', '1250'));
	pg_assert_same('error:decimals_lost', ws_wtable_retype_flows_test_where($number, $money, 'gte', '12.345'));
	pg_assert_same('empty', ws_wtable_retype_flows_test_where($number, $money, 'empty', ''));
	pg_assert_same('run', ws_wtable_retype_flows_test_where($number, $money, 'gte', '{{var.floor}}'));
	pg_assert_same('run', ws_wtable_retype_flows_test_where($number, $money, 'gte', '{{trigger.cell_3|5}}'));
	pg_assert_same('gte', ws_wtable_retype_flows_test_where($number, $money, 'gte', ''), 'half written, left as it is');
	pg_assert_same('gte 12.345', ws_wtable_retype_flows_test_where($number, ws_wtable_retype_flows_test_column('number'), 'gte', '12.345'), 'a condition is finer than the column');
	pg_assert_same('error:operator', ws_wtable_retype_flows_test_where($number, $text, 'gte', '500'));
	pg_assert_same('eq 500', ws_wtable_retype_flows_test_where($number, $text, 'eq', '500'));
	pg_assert_same('error:operator', ws_wtable_retype_flows_test_where($text, ws_wtable_retype_flows_test_column('list'), 'contains', 'a'), 'a part of a text is no item of a list');
	pg_assert_same('error:not_number', ws_wtable_retype_flows_test_where($number, $money, 'eq', 'abc'));
	pg_assert_same('empty', ws_wtable_retype_flows_test_where($box, $number, 'eq', '0'), 'an unticked box becomes an empty cell');
	pg_assert_same('eq 1', ws_wtable_retype_flows_test_where($box, $number, 'eq', '1'));
	pg_assert_same('contains 5', ws_wtable_retype_flows_test_where(ws_wtable_retype_flows_test_column('list', array('of' => 'number')), ws_wtable_retype_flows_test_column('list', array('of' => 'text')), 'contains', '5'));
	pg_assert_same('error:no_conversion', ws_wtable_retype_flows_test_where(ws_wtable_retype_flows_test_column('date', array('time' => true)), $text, 'eq', '2026-11-09'), 'a day of dates with a time');
}

function test_workspace_wtable_retype_flows_cell()
{
	$number = ws_wtable_retype_flows_test_column('number', array('decimals' => 2));
	$money = ws_wtable_retype_flows_test_column('money');

	pg_assert_same('125000', ws_wtable_retype_flows_test_cell($number, $money, '1250'), 'a text stays a text');
	pg_assert_same(125000, ws_wtable_retype_flows_test_cell($number, $money, 1250), 'a figure a figure');
	pg_assert_same('12.5', ws_wtable_retype_flows_test_cell($money, $number, '1250'));
	pg_assert_same('+300', ws_wtable_retype_flows_test_cell($number, $money, '+3'), 'it goes on adding 3');
	pg_assert_same('+-250', ws_wtable_retype_flows_test_cell($number, $money, '+-2.5'));
	pg_assert_same('error:no_conversion', ws_wtable_retype_flows_test_cell($number, ws_wtable_retype_flows_test_column('text'), '+3'), 'a text cannot be added to');
	pg_assert_same('run', ws_wtable_retype_flows_test_cell($number, $money, '+{{var.step}}'));
	pg_assert_same('', ws_wtable_retype_flows_test_cell($number, $money, ''));
	pg_assert_same('error:not_number', ws_wtable_retype_flows_test_cell($number, $money, 'abc'));
	pg_assert_same(array('1250'), ws_wtable_retype_flows_test_cell(ws_wtable_retype_flows_test_column('text'), ws_wtable_retype_flows_test_column('list'), '1250'));
}

// The draft and each version by its own values, there and back.
function test_workspace_wtable_retype_flows_draft_and_versions()
{
	$number = ws_wtable_retype_flows_test_column('number', array('decimals' => 2));
	$money = ws_wtable_retype_flows_test_column('money');
	$draft = ws_wtable_retype_flows_test_graph('[{"column":12,"op":"gte","value":"700"},{"column":13,"op":"eq","value":"700"}]', '{"12":"1250","13":"1250","14":"{{trigger.x}} ş/ü"}');
	$live = ws_wtable_retype_flows_test_graph('[{"column":12,"op":"gte","value":"500"}]', '{"13":"9"}');
	$old = ws_wtable_retype_flows_test_graph('[{"column":12,"op":"gte","value":"1.234"}]', '{"12":"4"}');

	$got = ws_wtable_retype_flow($number, $money, 7, $draft, array(array('id' => 31, 'graph' => $live, 'counts' => true), array('id' => 30, 'graph' => $old, 'counts' => false)));

	pg_assert_same(array(), $got['faults'], 'an older version refuses nothing');
	pg_assert_same(array(), $got['run']);
	pg_assert_same(array(array('column' => 12, 'op' => 'gte', 'value' => '70000'), array('column' => 13, 'op' => 'eq', 'value' => '700')), ws_wtable_retype_flows_test_config($got['draft'], 'read', 'where'), 'the other column stays');
	pg_assert_same(array(12 => '125000', 13 => '1250', 14 => '{{trigger.x}} ş/ü'), ws_wtable_retype_flows_test_config($got['draft'], 'add', 'cells'));
	pg_assert_same('50000', ws_wtable_retype_flows_test_config($got['versions'][31], 'read', 'where')[0]['value']);
	pg_assert_same('400', ws_wtable_retype_flows_test_config($got['versions'][30], 'add', 'cells')[12], 'converted as far as it goes');
	pg_assert_same('1.234', ws_wtable_retype_flows_test_config($got['versions'][30], 'read', 'where')[0]['value']);

	$back = ws_wtable_retype_flow($money, $number, 7, $got['draft'], array(array('id' => 31, 'graph' => $got['versions'][31], 'counts' => true)));
	pg_assert_same($draft, $back['draft'], 'Money into Number gives the flow back');
	pg_assert_same($live, $back['versions'][31]);

	$other = ws_wtable_retype_flow($number, $money, 8, $draft, array());
	pg_assert_same(null, $other['draft'], 'another table\'s boxes are not touched');
}

function test_workspace_wtable_retype_flows_refused_and_run()
{
	$number = ws_wtable_retype_flows_test_column('number', array('decimals' => 3));
	$money = ws_wtable_retype_flows_test_column('money');
	$draft = ws_wtable_retype_flows_test_graph('[{"column":12,"op":"gte","value":"1.234"},{"column":12,"op":"lt","value":"{{var.top}}"}]', '{"12":"4"}');

	$got = ws_wtable_retype_flow($number, $money, 7, $draft, array(array('id' => 31, 'graph' => $draft, 'counts' => true)));
	pg_assert_same(1, count($got['faults']), 'the draft and the version hold it once');
	pg_assert_same('decimals_lost', $got['faults'][0]['error']);
	pg_assert_same('High rates', $got['faults'][0]['box']);
	pg_assert_same(1, count($got['run']));

	// A box that reads the column's value, by the field that names it alone.
	pg_assert_true(ws_wtable_retype_reads('{"ref":"{{node.read.cell_12}}"}', 12));
	pg_assert_true(ws_wtable_retype_reads('{{trigger.cell_12|0}} and {{node.a.sum_12}}', 12));
	pg_assert_false(ws_wtable_retype_reads('{{node.read.cell_121}} cell_12', 12));
	$condition = array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{node.read.cell_12}}', 'op' => 'gt', 'value' => '500')));
	pg_assert_same(array(''), ws_wtable_retype_node($number, $money, 7, $condition)['run']);
	pg_assert_same(array(), ws_wtable_retype_node($number, ws_wtable_retype_flows_test_column('number'), 7, $condition)['run'], 'fewer decimals mean the same figure');

	// What stops the change, and what the person's yes lets through.
	pg_assert_same('flows_not_converted', ws_wtable_retype_flows_stop(array('faults' => array(1), 'run' => array(), 'flows' => array()), array('run_values' => true)), 'a yes converts nothing');
	$run = array('faults' => array(), 'run' => array(1), 'flows' => array(1));
	pg_assert_same('run_values_left', ws_wtable_retype_flows_stop($run, array('run_values' => 'false')));
	pg_assert_same('', ws_wtable_retype_flows_stop($run, array('run_values' => true)));
	pg_assert_same('flows_carried', ws_wtable_retype_flows_stop($run, array('ask_flows' => true)), 'the panel names them first');
	pg_assert_same('', ws_wtable_retype_flows_stop(array('faults' => array(), 'run' => array(), 'flows' => array(1)), array()), 'a carried flow needs no yes over the API');
	pg_assert_same('', ws_wtable_retype_flows_stop(array('faults' => array(), 'run' => array(), 'flows' => array()), array('ask_flows' => true)));
}

function test_workspace_wtable_retype_flows_shown()
{
	$flow = array('id' => 9, 'name' => 'Private plan');
	$entry = array('box' => 'High rates', 'value' => 'is at least 500', 'error' => 'decimals_lost');

	$flow += array('owner' => 'Ayşe', 'owner_left' => false);
	$closed = ws_wtable_retype_flow_shown($flow, '', $entry);
	pg_assert_same(array('flow_id' => 0, 'flow' => '', 'box' => '', 'value' => '', 'error' => '', 'owner' => 'Ayşe', 'owner_left' => false), $closed, 'a flow not reached is named by its owner alone');
	$carried = ws_wtable_retype_flow_shown($flow, '');
	pg_assert_same('', $carried['owner'], 'one that is carried is not named at all');
	pg_assert_same('', ws_wtable_retype_flow_shown($flow, 'view', $entry)['owner']);
	pg_assert_same(2, ws_wtable_retype_flows_closed(array($carried, $carried, $closed, ws_wtable_retype_flow_shown($flow, 'view'))));
	$lines = ws_wtable_retype_flow_lines(array($carried, ws_wtable_retype_flow_shown($flow, 'view'), $carried, $closed));
	pg_assert_same(3, count($lines), 'those not reached are one line, the last');
	pg_assert_contains('2', $lines[2]);
	pg_assert_contains('Ayşe', $lines[1]);
	pg_assert_true(ws_wtable_retype_flow_text($closed) !== ws_wtable_retype_flow_text(array('owner_left' => true) + $closed), 'an owner who has left is said');
	pg_assert_same('Private plan', ws_wtable_retype_flow_shown($flow, 'view', $entry)['flow']);
	pg_assert_same('', ws_wtable_retype_flow_shown($flow, 'run', $entry)['value'], 'what was typed only to who may change it');
	pg_assert_same('is at least 500', ws_wtable_retype_flow_shown($flow, 'edit', $entry)['value']);
	pg_assert_false(strpos(ws_wtable_retype_flow_text(ws_wtable_retype_flow_shown($flow, '', $entry)), 'Private') !== false);
}

// The flows are read, checked and written inside the change's transaction.
function test_workspace_wtable_retype_flows_in_the_transaction()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype.php');
	$store = substr($source, strpos($source, 'function ws_wtable_column_retype('));

	pg_assert_true(strpos($store, 'ws_wtable_retype_flows_write(') < strpos($store, 'db("COMMIT")'));
	pg_assert_true(strpos($store, 'ws_wtable_retype_flows_logged(') > strpos($store, 'db("COMMIT")'), 'no line for a change rolled back');
	pg_assert_contains('ws_wtable_retype_flows_plan(', $source);
	pg_assert_contains("'run_values' => true, 'ask_flows' => true", file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php'), 'the column form\'s decimals go the same way');
}
