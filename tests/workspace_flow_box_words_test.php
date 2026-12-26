<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a flow's boxes say and offer (includes/workspace/flows.php,
 * flow_runs.php, scheduled.php, includes/fn/audiences.php): a written date a
 * run cannot wait for yet, a redirect a webhook answers with, the kinds of
 * record a change box offers, an arrow's outcome and the membership number
 * in words.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/audiences.php');

function workspace_flow_box_words_test_graph($at)
{
	return array(
		'nodes' => array(
			array('id' => 'start', 'kind' => 'manual', 'label' => 'Start', 'config' => array()),
			array('id' => 'rest', 'kind' => 'delay', 'label' => 'Rest', 'config' => array('mode' => 'until', 'at' => $at)),
			array('id' => 'end', 'kind' => 'end', 'label' => 'End', 'config' => array()),
		),
		'edges' => array(array('from' => 'start', 'to' => 'rest', 'on' => 'next'), array('from' => 'rest', 'to' => 'end', 'on' => 'done')),
	);
}

function test_workspace_flow_far_date_is_told_before_it_runs()
{
	$now = mktime(12, 0, 0, 6, 1, 2030);
	$day = function ($days) use ($now) {
		return date('Y-m-d H:i', strtotime('+' . $days . ' days', $now));
	};
	$told = function ($config) use ($now) {
		return ws_flow_delay_warnings($config + array('mode' => 'until'), 'Rest', $now);
	};

	pg_assert_same(1, count($told(array('at' => $day(120)))), 'more than 90 days ahead');
	pg_assert_contains('90 days ahead', $told(array('at' => $day(120)))[0]);
	pg_assert_same(array(), $told(array('at' => $day(80))), 'within the 90 days');
	pg_assert_same(array(), $told(array('at' => $day(-10))), 'a date that has passed');
	pg_assert_same(array(), $told(array('at' => $day(95), 'side' => 'before', 'amount' => 10, 'unit' => 'days')), 'ten days before it');
	pg_assert_same(1, count($told(array('at' => $day(85), 'side' => 'after', 'amount' => 10, 'unit' => 'days'))), 'ten days after it');
	pg_assert_same(array(), $told(array('at' => '{{trigger.start_at}}')), 'a value is read by the run');
	pg_assert_same(array(), $told(array('at' => 'soon')), 'no date has its own problem');
	pg_assert_same(array(), $told(array('at' => $day(120), 'mode' => 'for')), 'a time to wait');

	// It stops nothing from being published: a flow may start later.
	$graph = workspace_flow_box_words_test_graph(date('Y-m-d', strtotime('+200 days')));
	pg_assert_same(array('far_date'), array_column(ws_flow_warnings($graph), 'code'));
	pg_assert_same(array(), array_column(ws_flow_problems($graph), 'code'));
}

function test_workspace_flow_redirect_says_what_to_do()
{
	foreach (array(301, 302, 303, 307, 308) as $status) {
		pg_assert_true(ws_scheduled_redirect($status), (string) $status);
	}

	foreach (array(0, 200, 304, 400, 500) as $status) {
		pg_assert_true(!ws_scheduled_redirect($status), (string) $status);
	}
}

function test_workspace_flow_change_offers_what_a_box_can_change()
{
	$kind = function ($actions) {
		return array('label' => 'x', 'actions' => $actions, 'fields' => array());
	};
	$kinds = ws_flow_change_offers(array(
		'page' => $kind(array('update', 'delete')), 'booking' => $kind(array('update')), 'gift_card' => $kind(array('delete')),
		'page_new' => $kind(array('delete')), 'note_copy' => $kind(array()),
	));
	$left_out = array_keys(array_filter($kinds, function ($info) { return ($info['offered'] ?? true) === false; }));

	pg_assert_same(array('page_new', 'note_copy'), $left_out);
	pg_assert_same(5, count($kinds), 'a box that holds one still names it');
}

function test_workspace_flow_outcomes_are_said_in_words()
{
	$split = array('kind' => 'split', 'config' => array('arms' => array(array('name' => 'Old text', 'share' => 50), array('name' => '', 'share' => 50))));

	pg_assert_same(lang('Not done in time'), ws_flow_outcome_said(array('kind' => 'task', 'config' => array()), 'timeout'));
	pg_assert_same('Urgent', ws_flow_outcome_said(array('kind' => 'ai', 'config' => array('classes' => array('Urgent'))), 'class_1'));
	pg_assert_same('Old text', ws_flow_outcome_said($split, 'arm_1'));
	pg_assert_same('B', ws_flow_outcome_said($split, 'arm_2'));
	pg_assert_same('-', ws_flow_outcome_said($split, ''));

	// Every outcome a box may leave on has its words, next aside: the one
	// arrow of a start box, never named.
	foreach (ws_flow_kinds() as $name => $kind) {
		foreach (array_diff(ws_flow_arrow_outcomes($kind), array('next')) as $on) {
			pg_assert_true(ws_flow_outcome_said(array('kind' => $name, 'config' => array()), $on) !== $on, $name . ': ' . $on);
		}
	}
}

function test_workspace_flow_member_id_label_is_the_panels()
{
	pg_assert_same(lang('Member ID'), pg_member_id_label('Member ID'));
	pg_assert_same(lang('Member ID'), pg_member_id_label(''));
	pg_assert_same('Club number', pg_member_id_label(' Club number '));
}

function test_workspace_flow_page_in_words()
{
	pg_assert_same('https://example.com/about', ws_scheduled_page('https://example.com/about?a=b#c'));
	pg_assert_same('https://example.com', ws_scheduled_page('https://example.com'));
	pg_assert_same('', ws_scheduled_page(''));
}
