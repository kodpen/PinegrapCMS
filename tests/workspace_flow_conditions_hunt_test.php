<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the condition box of the workspace's flows
 * (includes/workspace/flow_conditions.php): "is" between two numbers
 * written differently or with an exponent, a count's number typed the
 * site's way or past an integer, a task
 * field changed after the flow was published, and a number past what a
 * float holds.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');

// Runs $check with the site writing 1.234,5 ($comma) or 1,234.5.
function ws_flow_conditions_hunt_test_as($comma, $check)
{
	$was = ws_calc_decimal_comma();

	ws_calc_decimal_comma($comma);

	try {
		$check();
	} finally {
		ws_calc_decimal_comma($was);
	}
}

// A function's source without its comments.
function ws_flow_conditions_hunt_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());
	$source = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

	return (string) preg_replace('~^\s*(//|\*|/\*).*$~m', '', $source);
}

// "Is" on a number compares the number: the canvas keeps a number as typed
// the site's way (1.500 in Turkish), the run gives a machine number (1500,
// 1500.00). A text that only looks like a number with a leading zero (a
// code, 007) is still compared as a text.
function test_workspace_flow_condition_hunt_is_compares_numbers()
{
	$holds = function ($current, $op, $value) {
		return ws_flow_condition_value_holds(array('type' => 'value', 'ref' => '{{trigger.total}}', 'op' => $op, 'value' => $value), array(WS_STEP_TRIGGER => array('total' => $current)))['holds'];
	};

	ws_flow_conditions_hunt_test_as(true, function () use ($holds) {
		pg_assert_true($holds('1500', 'eq', '1.500'), 'Turkish 1.500 is fifteen hundred');
		pg_assert_false($holds('1500', 'neq', '1.500'));
		pg_assert_true($holds('10.5', 'eq', '10,5'), 'Turkish 10,5');
		pg_assert_true($holds('1500', 'neq', '1.501'));
		pg_assert_false($holds('007', 'eq', '7'), 'a code with a leading zero stays a text');
		pg_assert_true($holds('ABC', 'eq', 'abc'), 'a text as before');
	});

	ws_flow_conditions_hunt_test_as(false, function () use ($holds) {
		pg_assert_true($holds('1500.00', 'eq', '1500'), 'a machine number with its decimals');
		pg_assert_true($holds('1500', 'eq', '1,500'), 'English 1,500');
		pg_assert_false($holds('', 'eq', '0'), 'nothing is no zero');
		pg_assert_true($holds('', 'neq', '0'));
	});
}

// A count's number is read the way the site writes it: in Turkish 1.500 is
// fifteen hundred, not 1.5 (whose money was 150 minor units).
function test_workspace_flow_condition_hunt_count_number_is_read_the_site_way()
{
	ws_flow_conditions_hunt_test_as(true, function () {
		pg_assert_same('1500', ws_flow_condition_count_number('1.500'));
		pg_assert_same('1500.5', ws_flow_condition_count_number('1.500,5'));
		pg_assert_same('2.5', ws_flow_condition_count_number('2,5'));
		pg_assert_same('12', ws_flow_condition_count_number('12'));
		pg_assert_same('abc', ws_flow_condition_count_number('abc'), 'no number is left for the check to refuse');
	});

	ws_flow_conditions_hunt_test_as(false, function () {
		pg_assert_same('1500', ws_flow_condition_count_number('1,500'));
		pg_assert_same('1.5', ws_flow_condition_count_number('1.5'));
	});

	pg_assert_contains('ws_flow_condition_count_number(', ws_flow_conditions_hunt_test_source('ws_flow_condition_check'));
}

// A task field whose type or options changed after the flow was published
// fails the box with the reason, as the publish check would word it,
// instead of leaving on no without a word.
function test_workspace_flow_condition_hunt_changed_task_field_fails_the_box()
{
	$run = ws_flow_conditions_hunt_test_source('ws_flow_condition_run');

	pg_assert_contains('ws_flow_condition_task_field_fault(', $run);
	pg_assert_true(strpos($run, 'ws_flow_condition_task_field_fault(') < strpos($run, 'ws_flow_condition_value_holds('), 'checked before the value is compared');

	$try = ws_flow_conditions_hunt_test_source('ws_flow_box_try');

	pg_assert_contains("'refusal' => \$fault", $try, 'a trial of the box says it too');
}

// A run's value past what a float holds (1e999) is no number: never "less
// than 5".
function test_workspace_flow_condition_hunt_overflow_is_no_number()
{
	$held = ws_flow_condition_value_holds(array('type' => 'value', 'ref' => '{{trigger.total}}', 'op' => 'lt', 'value' => '5'), array(WS_STEP_TRIGGER => array('total' => '1e999')));

	pg_assert_false($held['holds']);
}

// A count's number past what an integer count can hold (1e999, 1e30, a
// money count of 1e17 in minor units) is refused, never cast to a wrong
// or a version-dependent count. The publish check and the run check of a
// flow's condition box both go through the scheduled rule's reader.
function test_workspace_flow_condition_hunt_huge_count_is_refused()
{
	pg_assert_same(1500, ws_scheduled_count_number('1500', false));
	pg_assert_same(150050, ws_scheduled_count_number('1500.50', true), 'money in minor units');
	pg_assert_same(29, ws_scheduled_count_number('0.29', true), 'money is rounded, not truncated');
	pg_assert_same(3, ws_scheduled_count_number('2,5', false), 'one figure after a comma is a decimal');
	pg_assert_same(1000, ws_scheduled_count_number('1e3', false));
	pg_assert_same(9007199254740991, ws_scheduled_count_number('9007199254740991', false), 'the largest count a float keeps whole');
	pg_assert_same(-5, ws_scheduled_count_number('-5', false));
	pg_assert_same(null, ws_scheduled_count_number('1e999', false), 'past a float');
	pg_assert_same(null, ws_scheduled_count_number('-1e999', false));
	pg_assert_same(null, ws_scheduled_count_number('1e30', false), 'past an integer');
	pg_assert_same(null, ws_scheduled_count_number('9007199254740993', false));
	pg_assert_same(null, ws_scheduled_count_number('1e17', true), 'past an integer in minor units');
	pg_assert_same(null, ws_scheduled_count_number('abc', false));
	pg_assert_same(null, ws_scheduled_count_number('', false));

	ws_flow_conditions_hunt_test_as(true, function () {
		pg_assert_same('1e999', ws_flow_condition_count_number('1e999'), 'left as typed for the check to refuse');
	});

	$metric = ws_flow_conditions_hunt_test_source('ws_scheduled_rule_input');

	pg_assert_contains('ws_scheduled_count_number(', $metric, 'the save and the run read the count the same way');
	pg_assert_contains("lang('The number the count is compared with is too large.')", $metric);
}

// Normalizing a rule never casts a huge or endless number to an id, a day or
// a label.
function test_workspace_flow_condition_hunt_normalize_refuses_huge_ids()
{
	$rule = ws_flow_condition_normalize(array('rule' => array('type' => 'record', 'record' => 'order', 'id' => '1e999', 'field' => 'status')))['rule'];

	pg_assert_same(0, $rule['id']);
	pg_assert_same(0, ws_flow_condition_normalize(array('rule' => array('type' => 'record', 'id' => '1e30')))['rule']['id']);
	pg_assert_same(0, ws_flow_condition_normalize(array('rule' => array('type' => 'task_label', 'label' => 'NAN')))['rule']['label']);
	pg_assert_same(42, ws_flow_condition_normalize(array('rule' => array('type' => 'task_label', 'label' => '42')))['rule']['label']);
}

// "Is" reads both sides the same way: a run's 1e3 is the typed 1000 as a
// run's 1000 is the typed 1e3; "is not" and the sizes follow.
function test_workspace_flow_condition_hunt_exponent_is_symmetric()
{
	$holds = function ($current, $op, $value) {
		return ws_flow_condition_value_holds(array('type' => 'value', 'ref' => '{{trigger.total}}', 'op' => $op, 'value' => $value), array(WS_STEP_TRIGGER => array('total' => $current)))['holds'];
	};

	foreach (array(true, false) as $comma) {
		ws_flow_conditions_hunt_test_as($comma, function () use ($holds, $comma) {
			$pairs = array(array('1000', '1e3'), array('1e3', '1000'), array('1E3', '1000'), array('2.5e1', '25'), array('25', '2.5e1'));

			foreach ($pairs as $pair) {
				$said = $pair[0] . ' / ' . $pair[1] . ($comma ? ' (Turkish)' : '');

				pg_assert_true($holds($pair[0], 'eq', $pair[1]), 'is: ' . $said);
				pg_assert_false($holds($pair[0], 'neq', $pair[1]), 'is not: ' . $said);
				pg_assert_true($holds($pair[0], 'gte', $pair[1]), 'at least: ' . $said);
				pg_assert_true($holds($pair[0], 'lte', $pair[1]), 'at most: ' . $said);
				pg_assert_false($holds($pair[0], 'gt', $pair[1]), 'greater: ' . $said);
				pg_assert_false($holds($pair[0], 'lt', $pair[1]), 'less: ' . $said);
			}

			pg_assert_true($holds('1e3', 'neq', '1001'));
			pg_assert_false($holds('1e999', 'eq', '1000'), 'past a float is a text');
			pg_assert_true($holds('1e999', 'eq', '1E999'), 'two such texts compare as texts');
			pg_assert_false($holds('007', 'eq', '7'), 'a code stays a text');
			pg_assert_false($holds('7', 'eq', '007'));
			pg_assert_false($holds('abc', 'eq', '0'));
		});
	}

	ws_flow_conditions_hunt_test_as(true, function () use ($holds) {
		pg_assert_true($holds('1500', 'eq', '1.500'), 'Turkish 1.500 is still fifteen hundred');
		pg_assert_true($holds('1.5e3', 'eq', '1.500'));
	});
}

// A value carrying "%" is no number beside a bare one: "12%" is neither 12
// nor 0.12. "Is" / "is not" compare it as a text; the sizes compare two
// shares (12% against 10%) and never a share with a bare number. A unit
// such as TL still reads as a number.
function test_workspace_flow_condition_hunt_percent_stays_text()
{
	$holds = function ($current, $op, $value) {
		return ws_flow_condition_value_holds(array('type' => 'value', 'ref' => '{{trigger.total}}', 'op' => $op, 'value' => $value), array(WS_STEP_TRIGGER => array('total' => $current)))['holds'];
	};

	foreach (array(true, false) as $comma) {
		ws_flow_conditions_hunt_test_as($comma, function () use ($holds) {
			pg_assert_false($holds('12%', 'eq', '12'), 'a share is not the bare number');
			pg_assert_false($holds('12%', 'eq', '0.12'), 'nor its fraction');
			pg_assert_false($holds('12', 'eq', '12%'));
			pg_assert_false($holds('0.12', 'eq', '12%'));
			pg_assert_true($holds('12%', 'neq', '12'));
			pg_assert_true($holds('12%', 'eq', '12%'), 'the same text');
			pg_assert_true($holds('%12', 'eq', '%12'));
			pg_assert_false($holds('12%', 'eq', '12.0%'), 'two shares compare as texts');
			pg_assert_true($holds('12%', 'neq', '%12'));
			pg_assert_true($holds('12 TL', 'eq', '12'), 'a unit still reads as a number');
			pg_assert_false($holds('12 TL', 'neq', '12'));

			pg_assert_false($holds('12%', 'gt', '10'), 'a share beside a bare number has no size');
			pg_assert_false($holds('12%', 'lt', '50'));
			pg_assert_false($holds('5', 'lt', '10%'));
			pg_assert_false($holds('50', 'gt', '10%'));
			pg_assert_true($holds('12%', 'gt', '10%'), 'two shares compare by size');
			pg_assert_true($holds('%12', 'gte', '12%'));
			pg_assert_false($holds('9%', 'gte', '10%'));
			pg_assert_true($holds('12 TL', 'gt', '10'));
		});
	}
}
