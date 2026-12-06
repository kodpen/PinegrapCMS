<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a flow's condition on a channel's own task field
 * (flow_anchors.php, flow_conditions.php, steps.php) that need no database:
 * the fields a start narrowed to a channel gives, the values a task gives a
 * run, the comparison per type as a workflow table column's, the check of a
 * value on publish, a deleted field and a moved task.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_conditions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_where.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_query.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_fields.php');

// Channel 5's fields as ws_task_fields() reads them.
function ws_flow_task_fields_test_fields()
{
	return array(
		array('id' => 11, 'channel_id' => 5, 'name' => 'Note', 'type' => 'text', 'options' => array()),
		array('id' => 12, 'channel_id' => 5, 'name' => 'Budget', 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'TRY', 'card' => true)),
		array('id' => 13, 'channel_id' => 5, 'name' => 'Pages', 'type' => 'number', 'options' => array()),
		array('id' => 14, 'channel_id' => 5, 'name' => 'Ends', 'type' => 'date', 'options' => array()),
		array('id' => 15, 'channel_id' => 5, 'name' => 'Owner', 'type' => 'person', 'options' => array()),
		array('id' => 16, 'channel_id' => 5, 'name' => 'Stage', 'type' => 'status', 'options' => array('choices' => array(
			array('key' => 'review', 'label' => 'Review', 'color' => ''), array('key' => 'approved', 'label' => 'Approved', 'color' => '')))),
		array('id' => 17, 'channel_id' => 5, 'name' => 'Signed', 'type' => 'checkbox', 'options' => array()),
	);
}

function ws_flow_task_fields_test_field($id)
{
	foreach (ws_flow_task_fields_test_fields() as $field) {
		if ($field['id'] === $id) {
			return $field;
		}
	}

	return null;
}

function ws_flow_task_fields_test_holds($id, $current, $op, $value)
{
	$rule = array('type' => 'value', 'ref' => '{{trigger.task_field_' . $id . '}}', 'op' => $op, 'value' => $value);
	$values = array(WS_STEP_TRIGGER => ($current === null) ? array() : array('task_field_' . $id => $current));

	return ws_flow_condition_value_holds($rule, $values, array(), ws_flow_task_fields_test_field($id))['holds'];
}

function test_workspace_flow_task_fields_a_channel_start_gives_its_fields()
{
	pg_assert_same(5, ws_flow_task_field_channel('workspace.task.status_changed', 5), 'a task event narrowed to a channel');
	pg_assert_same(0, ws_flow_task_field_channel('workspace.task.status_changed', 0), 'any channel names none');
	pg_assert_same(0, ws_flow_task_field_channel('order.created', 5), 'not a task event');

	$outputs = ws_flow_task_field_outputs(ws_flow_task_fields_test_fields());

	pg_assert_same(array('task_field_11', 'task_field_12', 'task_field_13', 'task_field_14', 'task_field_15', 'task_field_16', 'task_field_17'), array_column($outputs, 'key'), 'in the window\'s order');
	pg_assert_same(array('text', 'number', 'number', 'text', 'text', 'text', 'text'), array_column($outputs, 'type'), 'money and number as numbers');
	pg_assert_same('Budget', $outputs[1]['label'], 'by the field\'s name');
	pg_assert_same('task_fields', $outputs[1]['group'], 'listed under "Task fields"');
	pg_assert_same(array(), ws_flow_task_field_outputs(array()), 'a channel without fields gives none');

	pg_assert_same(12, ws_flow_task_field_ref('{{trigger.task_field_12}}'), 'a task field reference');
	pg_assert_same(0, ws_flow_task_field_ref('{{trigger.title}}'), 'another value');
	pg_assert_same(0, ws_flow_task_field_ref('{{node.n1.task_field_12}}'), 'a box\'s value is none');

	$graph = array('nodes' => array(array('id' => 'n1', 'kind' => 'event', 'config' => array('event' => 'workspace.task.completed', 'channel_id' => 5)),
		array('id' => 'n2', 'kind' => 'condition', 'config' => array())));

	pg_assert_same(5, ws_flow_condition_task_channel($graph), 'the start\'s channel');
	pg_assert_same(0, ws_flow_condition_task_channel(array('nodes' => array(array('id' => 'n1', 'kind' => 'manual', 'config' => array())))), 'a start by hand names none');
}

function test_workspace_flow_task_fields_a_task_gives_its_values()
{
	$values = ws_step_task_field_values(array(11 => 'Rush', 12 => 1250000, 13 => 12.5, 16 => 'review', 17 => true, 15 => 3));

	pg_assert_same(array('task_field_11' => 'Rush', 'task_field_12' => '1250000', 'task_field_13' => '12.5', 'task_field_16' => 'review', 'task_field_17' => '1', 'task_field_15' => '3'), $values, 'as a table condition reads a cell');
}

function test_workspace_flow_task_fields_compared_per_type()
{
	pg_assert_true(ws_flow_task_fields_test_holds(12, '1250000', 'gt', '1000000'), 'money in minor units, more than 10.000');
	pg_assert_true(!ws_flow_task_fields_test_holds(12, '900000', 'gt', '1000000'), 'money below');
	pg_assert_true(ws_flow_task_fields_test_holds(13, '12.5', 'gte', '12.5'), 'a number by size');
	pg_assert_true(ws_flow_task_fields_test_holds(14, '2026-12-10', 'lt', '2026-12-31'), 'a date by day');
	pg_assert_true(ws_flow_task_fields_test_holds(16, 'approved', 'eq', 'approved'), 'a status by its key');
	pg_assert_true(!ws_flow_task_fields_test_holds(16, 'review', 'eq', 'approved'), 'another status');
	pg_assert_true(ws_flow_task_fields_test_holds(17, '1', 'eq', '1'), 'a ticked checkbox');
	pg_assert_true(ws_flow_task_fields_test_holds(17, null, 'eq', '0'), 'an unticked checkbox is 0');
	pg_assert_true(ws_flow_task_fields_test_holds(11, 'İstanbul rush', 'contains', 'istanbul'), 'a text without case');
	pg_assert_true(ws_flow_task_fields_test_holds(15, '3', 'eq', '3'), 'a person by number');
	pg_assert_true(!ws_flow_task_fields_test_holds(12, '', 'lt', '100'), 'a size never holds for an empty value');
	pg_assert_true(!ws_flow_task_fields_test_holds(17, '1', 'contains', '1'), 'a comparison its type does not take');

	$rule = array('type' => 'value', 'ref' => '{{trigger.task_field_16}}', 'op' => 'eq', 'value' => 'approved');
	$held = ws_flow_condition_value_holds($rule, array(WS_STEP_TRIGGER => array('task_field_16' => 'approved')), array(), ws_flow_task_fields_test_field(16));

	pg_assert_true(strpos($held['text'], 'Approved') !== false, 'the sentence names the status by its label');
}

function test_workspace_flow_task_fields_a_deleted_field_and_a_moved_task_read_empty()
{
	// Moved from channel 5 to channel 6: only channel 6's fields count.
	$stored = json_encode(array('12' => 1250000, '16' => 'approved'));
	$channel_six = array(array('id' => 21, 'channel_id' => 6, 'name' => 'Cost', 'type' => 'money', 'options' => array()));
	$values = ws_step_task_field_values(ws_task_field_values_kept($channel_six, $stored));

	pg_assert_same(array(), $values, 'a moved task gives none of its old channel\'s values');
	pg_assert_true(ws_flow_task_fields_test_holds(12, null, 'empty', ''), 'its old field reads as empty');
	pg_assert_true(!ws_flow_task_fields_test_holds(12, null, 'gt', '0'), 'never more than nought');

	// A deleted field: no field to compare as, an empty text.
	$rule = array('type' => 'value', 'ref' => '{{trigger.task_field_99}}', 'op' => 'empty', 'value' => '');

	pg_assert_true(ws_flow_condition_value_holds($rule, array(WS_STEP_TRIGGER => array()), array(), null)['holds'], 'a deleted field is empty');
	pg_assert_true(!ws_flow_condition_value_holds(array('op' => 'eq', 'value' => 'approved') + $rule, array(WS_STEP_TRIGGER => array()), array(), null)['holds'], 'and equals nothing');
}

function test_workspace_flow_task_fields_checked_on_publish()
{
	$rule = function ($id, $op, $value) {
		return array('type' => 'value', 'ref' => '{{trigger.task_field_' . $id . '}}', 'op' => $op, 'value' => $value);
	};

	pg_assert_same('', ws_flow_condition_field_fault(ws_flow_task_fields_test_field(12), $rule(12, 'gt', '1000000')), 'money in minor units fits');
	pg_assert_true(ws_flow_condition_field_fault(ws_flow_task_fields_test_field(12), $rule(12, 'gt', '12.5')) !== '', 'money is whole minor units');
	pg_assert_true(ws_flow_condition_field_fault(ws_flow_task_fields_test_field(16), $rule(16, 'eq', 'done')) !== '', 'a status the field lacks');
	pg_assert_true(ws_flow_condition_field_fault(ws_flow_task_fields_test_field(17), $rule(17, 'gt', '1')) !== '', 'a checkbox is not compared by size');
	pg_assert_same('', ws_flow_condition_field_fault(ws_flow_task_fields_test_field(14), $rule(14, 'lt', '2026-12-31')), 'a date fits');
	pg_assert_true(!ws_flow_condition_number_missing($rule(14, 'lt', '2026-12-31')), 'a date field is no typed number to read');
	pg_assert_same(array(), ws_flow_condition_problems(ws_flow_condition_normalize(array('rule' => $rule(14, 'lt', '2026-12-31'))), 'Box'), 'so the box lacks nothing');

	$publish = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
	$values = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');

	pg_assert_true(strpos($publish, 'ws_flow_condition_task_field_fault($node[\'config\'], $graph)') !== false, 'publish checks a task field\'s value');
	pg_assert_true(strpos($values, '$names[\'task_fields\'] = is_array($task) ? ws_task_field_values($task)') !== false, 'a run reads the values that count now');
}
