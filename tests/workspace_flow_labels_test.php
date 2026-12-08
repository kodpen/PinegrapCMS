<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for task labels in flows that need no database: the condition box's
 * "The task's label is" rule (includes/workspace/flow_conditions.php) and the
 * labels a Task or "Open a task without waiting" box puts on its task
 * (steps.php, flow_runs.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/labels.php');

function test_workspace_flow_labels_condition_normalize()
{
	pg_assert_true(in_array('task_label', ws_flow_condition_types(), true), 'a condition type');

	pg_assert_same(array('rule' => array('type' => 'task_label', 'task' => '{{trigger.task_id}}', 'label' => 7)),
		ws_flow_condition_normalize(array('rule' => array('type' => 'task_label', 'task' => ' {{trigger.task_id}} ', 'label' => '7', 'x' => 1))), 'kept');
	pg_assert_same(array('type' => 'task_label', 'task' => '{{node.make.task_id}}', 'label' => 0),
		ws_flow_condition_normalize(array('rule' => array('type' => 'task_label', 'task' => '{{node.make.task_id}}', 'label' => -3)))['rule'], 'a bad label is 0');
	pg_assert_same('', ws_flow_condition_normalize(array('rule' => array('type' => 'task_label', 'task' => 'see {{trigger.task_id}}', 'label' => 2)))['rule']['task'], 'a text around the value is no reference');
	pg_assert_same('', ws_flow_condition_normalize(array('rule' => array('type' => 'value', 'ref' => '{{x}}')))['rule']['ref'], 'the value rule still checks its reference');
}

function test_workspace_flow_labels_condition_problems_and_mask()
{
	$none = ws_flow_condition_normalize(array('rule' => array('type' => 'task_label')));
	pg_assert_same(array('The box Check needs the task it looks at.', 'The box Check needs the label it looks for.'), ws_flow_condition_problems($none, 'Check'), 'both missing');

	$full = ws_flow_condition_normalize(array('rule' => array('type' => 'task_label', 'task' => '{{trigger.task_id}}', 'label' => 4)));
	pg_assert_same(array(), ws_flow_condition_problems($full, 'Check'), 'nothing missing');
	pg_assert_same($full, ws_flow_condition_masked($full), 'non-editors read it whole');

	$node = array('id' => 'c', 'kind' => 'condition', 'label' => '', 'config' => $full);
	pg_assert_same(array('{{trigger.task_id}}'), ws_flow_node_texts($node), 'the task value goes to the reference check');
}

function test_workspace_flow_labels_condition_holds()
{
	pg_assert_true(ws_flow_condition_label_holds(array(3, 9), 9), 'carried');
	pg_assert_true(ws_flow_condition_label_holds(array('3', '9'), '3'), 'as the database gives them');
	pg_assert_false(ws_flow_condition_label_holds(array(3, 9), 4), 'not carried');
	pg_assert_false(ws_flow_condition_label_holds(array(), 0), 'no label');

	$values = array(WS_STEP_TRIGGER => array('task_id' => '42'), 'make' => array('task_id' => 7, 'text' => 'x'), 'skipped' => array());
	pg_assert_same(42, ws_flow_condition_task_id('{{trigger.task_id}}', $values), 'from what started the run');
	pg_assert_same(7, ws_flow_condition_task_id('{{node.make.task_id}}', $values), 'from a box');
	pg_assert_same(0, ws_flow_condition_task_id('{{node.make.text}}', $values), 'a text is no task');
	pg_assert_same(0, ws_flow_condition_task_id('{{node.skipped.task_id}}', $values), 'a skipped box names none');

	pg_assert_same('The condition held: task T-5 carries the label “Bug”.', ws_flow_condition_label_text(true, 'T-5', 'Bug'), 'held');
	pg_assert_same('The condition did not hold: task T-5 does not carry the label “Bug”.', ws_flow_condition_label_text(false, 'T-5', 'Bug'), 'not held');
	pg_assert_same('The condition did not hold: the run named no task.', ws_flow_condition_label_text(false, '', 'Bug'), 'no task');
}

function test_workspace_flow_labels_task_boxes()
{
	pg_assert_same(array(4, 2, 9), ws_flow_task_labels_normalize(array('4', 2, 4, 0, -1, 'x', true, 1.5, '9')), 'ids, each once, in order');
	pg_assert_same(array(), ws_flow_task_labels_normalize('3'), 'not a list');
	pg_assert_same(range(1, 10), ws_flow_task_labels_normalize(range(1, 14)), 'ten at most');

	pg_assert_same(array(5, 1), ws_flow_config_normalize('task', array('title' => 'A', 'labels' => array(5, '1', 5)))['labels'], 'the task box keeps them');
	pg_assert_same(array(), ws_flow_config_normalize('task', array('title' => 'A'))['labels'], 'none by default');
	pg_assert_same(array(8), ws_flow_config_normalize('task_open', array('title' => 'A', 'labels' => array(8)))['labels'], 'so does the task_open box');

	pg_assert_same(array(9, 2), ws_flow_task_labels_kept(array(9, 3, 2), array('2', '9')), 'a label no longer offered is left out');
	pg_assert_same(array(), ws_flow_task_labels_kept(array(3), array()), 'none offered');
}
