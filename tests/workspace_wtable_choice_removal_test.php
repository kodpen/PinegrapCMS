<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a status choice taken away from a Data table's column
 * (includes/workspace/wtable_choices.php): which choice its rows take, what
 * refuses, and that conditions, written values and Filters naming it follow
 * its rows.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_widgets.php');

// Choices by key: 'open done' => Open, Done.
function ws_wtable_choice_removal_test_choices($keys)
{
	return array_map(function ($key) {
		return array('key' => $key, 'label' => ucfirst($key), 'color' => '');
	}, explode(' ', $keys));
}

function ws_wtable_choice_removal_test_moves($now, $held, $bin, $targets)
{
	return ws_wtable_choice_moves(ws_wtable_choice_removal_test_choices('open done finished waiting'), ws_wtable_choice_removal_test_choices($now), $held, $bin, $targets);
}

function test_workspace_wtable_choice_removal_moves()
{
	$held = array('finished' => 12, 'waiting' => 3, 'open' => 5);

	$asked = ws_wtable_choice_removal_test_moves('open done', $held, array('finished' => 2), null);
	pg_assert_same('choices_held', $asked['error']);
	pg_assert_same(array(array('key' => 'finished', 'label' => 'Finished', 'rows' => 12, 'bin' => 2), array('key' => 'waiting', 'label' => 'Waiting', 'rows' => 3, 'bin' => 0)), $asked['choices']);

	$half = ws_wtable_choice_removal_test_moves('open done', $held, array(), array('finished' => 'done'));
	pg_assert_same(array('waiting'), array_column($half['choices'], 'key'), 'the one without a target alone is asked about');

	$got = ws_wtable_choice_removal_test_moves('open done', $held, array(), array('finished' => 'done', 'waiting' => null));
	pg_assert_same('', $got['error']);
	pg_assert_same(array('finished' => 'done', 'waiting' => ''), $got['moves'], 'each its own target, null for empty');
	pg_assert_same(array('finished' => 'done', 'waiting' => ''), ws_wtable_choice_removal_test_moves('open done', $held, array(), array('finished' => 'done', 'waiting' => ''))['moves']);

	pg_assert_same('choice_target_unknown', ws_wtable_choice_removal_test_moves('open done', $held, array(), array('finished' => 'waiting', 'waiting' => 'done'))['error'], 'a target removed in the same save');
	pg_assert_same('choice_target_unknown', ws_wtable_choice_removal_test_moves('open done', $held, array(), array('finished' => 'nowhere', 'waiting' => 'done'))['error']);
	pg_assert_same('choice_target_unknown', ws_wtable_choice_removal_test_moves('open done', $held, array(), array('finished' => array('done'), 'waiting' => 'done'))['error']);
	pg_assert_same('choice_targets_invalid', ws_wtable_choice_removal_test_moves('open done', $held, array(), 'done')['error']);

	pg_assert_same(array('finished' => null, 'waiting' => null), ws_wtable_choice_removal_test_moves('open done', array('open' => 1), array(), null)['moves'], 'nobody holds them: no question');
	pg_assert_same('choices_held', ws_wtable_choice_removal_test_moves('open done waiting', array(), array('finished' => 1), null)['error'], 'a deleted row would come back with it');
	pg_assert_same(array(), ws_wtable_choice_removal_test_moves('waiting finished done open new', $held, array(), array('done' => 'open'))['moves'], 'another order, a new choice: nothing removed');
}

function test_workspace_wtable_choice_removal_cells_and_conditions()
{
	$from = array('id' => 12, 'name' => 'State', 'type' => 'status', 'options' => array('choices' => ws_wtable_choice_removal_test_choices('open done finished waiting old')));
	$to = array('id' => 12, 'type' => 'status', 'options' => array('choices' => ws_wtable_choice_removal_test_choices('open done')), 'moves' => array('finished' => 'done', 'waiting' => '', 'old' => null));

	$rows = ws_wtable_retype_rows($from, $to, array(
		array('id' => 1, 'cells' => array('12' => 'finished')), array('id' => 2, 'cells' => array('12' => 'waiting')), array('id' => 3, 'cells' => array('12' => 'open')),
		array('id' => 4, 'cells' => array()), array('id' => 5, 'bin' => true, 'cells' => array('12' => 'finished')), array('id' => 6, 'cells' => array('12' => 'gone_before')),
	));
	pg_assert_same(array('row:1' => 'done', 'row:2' => null, 'bin:5' => 'done'), $rows['changed'], 'the bin too, nothing else');
	pg_assert_same(array(), $rows['faults'], 'a cell broken before refuses nothing');

	$where = function ($op, $value) use ($from, $to) {
		$got = ws_wtable_retype_condition($from, $to, array('column' => 12, 'op' => $op, 'value' => $value));

		return trim($got['op'] . ' ' . $got['value']) . ($got['error'] . (empty($got['left']) ? '' : ' left'));
	};
	pg_assert_same('eq done', $where('eq', 'finished'));
	pg_assert_same('neq done', $where('neq', 'finished'));
	pg_assert_same('empty', $where('eq', 'waiting'), 'rows left empty are found as empty ones');
	pg_assert_same('not_empty', $where('neq', 'waiting'));
	pg_assert_same('eq open', $where('eq', 'open'));
	pg_assert_same('empty', $where('empty', ''));
	pg_assert_same('eq old left', $where('eq', 'old'), 'no row held it: the condition is told, not changed');
	pg_assert_same('eq gone_before', $where('eq', 'gone_before'), 'one broken before stays');

	pg_assert_same('done', ws_wtable_retype_typed_cell($from, $to, 'finished', 'row_add')['value']);
	pg_assert_same('', ws_wtable_retype_typed_cell($from, $to, 'waiting', 'row_set')['value']);
	pg_assert_same('open', ws_wtable_retype_typed_cell($from, $to, 'open', 'row_set')['value']);

	$widget = ws_wtable_retype_widget($from, $to, 7, '{"regionType":"data_view","table":7,"where":[{"column":12,"op":"eq","value":"finished"}]}', true);
	pg_assert_contains('"value":"done"', $widget['json']);
	$left = ws_wtable_retype_widget($from, $to, 7, '{"regionType":"data_view","table":7,"where":[{"column":12,"op":"eq","value":"old"}]}', true);
	pg_assert_contains('Old', $left['left'][0]['value'], 'said by its label');
	pg_assert_same(array(null, 1, 0), array($left['json'], count($left['left']), count($left['faults'])));
}

// The question carries what was typed, and each choice asks for an answer.
function test_workspace_wtable_choice_removal_question()
{
	$entry = array('flow_id' => 3, 'flow' => 'Mail <b>', 'box' => '', 'value' => '', 'error' => '', 'owner' => '', 'owner_left' => false);
	$state = ws_wtable_retype_flows_state(array('error' => 'choices_held', 'flows' => array($entry), 'choices' => array(array('key' => 'finished', 'label' => 'A & B', 'rows' => 12, 'bin' => 2)), 'choices_kept' => ws_wtable_choice_removal_test_choices('open done')),
		array('wt_action' => 'column_update', 'wt_column' => '12', 'name' => 'State', 'options' => array('choices' => "Open\nDone")));
	$html = ws_wtable_choice_question_html($state, '/x');

	foreach (array('name="choice_targets[finished]"', 'required', '<option value="done">Done</option>', '<option value="(empty)">', 'A &amp; B', 'Mail &lt;b&gt;', 'name="flows_seen" value="1"', "name=\"options[choices]\" value=\"Open\nDone\"") as $part) {
		pg_assert_contains($part, $html);
	}

	pg_assert_same('', ws_wtable_choice_question_html(ws_wtable_retype_flows_state(array('error' => 'flows_carried', 'flows' => array($entry)), array('to' => 'money')), '/x'));
	pg_assert_contains('data-ws-wt-ask-again', ws_wtable_retype_flows_html($state, array('type' => 'status'), '/x'), 'closed, the question is asked again from the column');
	pg_assert_same(array('finished' => 'done', 'old' => ''), ws_wtable_choice_targets_input(array('finished' => 'done', 'old' => '(empty)', 'waiting' => '', 'x' => array('y'))), 'one left unanswered is asked again');
	pg_assert_same(array(), ws_wtable_choice_targets_input('done'));
}
