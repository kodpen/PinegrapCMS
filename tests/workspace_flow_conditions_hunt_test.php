<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the condition box of the workspace's flows
 * (includes/workspace/flow_conditions.php): "is" between two numbers
 * written differently, a count's number typed the site's way, a task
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
