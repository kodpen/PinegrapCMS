<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a flow's variables reach the boxes that read them: a
 * variable that names a row, a record or a cell's value, a variable with
 * decimals in a derived value, numbers typed the site's way, a webhook's
 * address and Try on a Set a variable box without a run.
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

// Runs $check with the site's decimal mark a comma or a dot.
function flow_variables_hunt_test_marks($comma, $check)
{
	$own = ws_calc_decimal_comma();
	ws_calc_decimal_comma($comma);

	try {
		$check();
	} finally {
		ws_calc_decimal_comma($own);
	}
}

// "Add value" offers the variables in the fields that name a row, a record
// or a contact, in a table's cells and in its conditions: one alone is taken
// there as a value of the run is, and one beside other text is not.
function test_workspace_flow_variables_hunt_name_a_row_and_a_cell()
{
	pg_assert_true(ws_step_row_names_row('{{var.row}}'), 'a variable names a row');
	pg_assert_true(ws_step_row_names_row(' {{var.row|3}} '), 'also with a fallback, as a value of the run');
	pg_assert_false(ws_step_row_names_row('{{var.row}}1'), 'beside a digit it names none');
	pg_assert_false(ws_step_row_names_row('{{var.a}}{{var.b}}'), 'two name none');
	pg_assert_false(ws_step_row_names_row('{{var.Bad}}'), 'no variable name');

	$columns = array('3' => array('id' => 3, 'name' => 'Count', 'type' => 'number', 'options' => array()));

	pg_assert_same('', ws_step_row_cells_refusal($columns, array('3' => '{{var.sent}}')), 'a number cell takes a variable');
	pg_assert_true(ws_step_row_cells_refusal($columns, array('3' => 'many')) !== '', 'a typed word is still refused');

	pg_assert_same('', ws_step_where_column_refusal($columns, array('column' => 3, 'op' => 'gt', 'value' => '{{var.sent}}')), 'a condition compares with a variable');
	pg_assert_same('mixed', ws_step_where_fault(array('column' => 3, 'op' => 'gt', 'value' => '1{{var.sent}}')), 'one beside other text is mixed');
	pg_assert_same('mixed', ws_step_where_fault(array('column' => 3, 'op' => 'gt', 'value' => '{{var.sent}} {{node.a.b}}')));
	pg_assert_same('', ws_step_where_fault(array('column' => 3, 'op' => 'gt', 'value' => '{{node.a.b}}')));
}

// The value a derived value box works out of one input, with the variables
// given.
function flow_variables_hunt_test_derived($config, $variables)
{
	$graph = array('nodes' => array(array('id' => 'sum', 'kind' => 'value', 'config' => $config + array('places' => 3))));

	return ws_flow_pure_values($graph, array(WS_FLOW_VARIABLES_KEY => $variables))['sum']['value'];
}

// A variable holds a machine number: where the site writes 1.125,5 a derived
// value reads 1.125 as one and an eighth, not as eleven hundred.
function test_workspace_flow_variables_hunt_decimals_in_a_derived_value()
{
	foreach (array(true, false) as $comma) {
		flow_variables_hunt_test_marks($comma, function () use ($comma) {
			$mark = $comma ? 'comma' : 'dot';
			$values = array('rate' => '1.125', 'whole' => '5', 'less' => '-0.5');

			pg_assert_same('2.125', flow_variables_hunt_test_derived(array('rule' => 'add', 'a' => '{{var.rate}}', 'b' => '1'), $values), 'add, ' . $mark);
			pg_assert_same('1.125', flow_variables_hunt_test_derived(array('rule' => 'round', 'a' => '{{var.rate}}'), $values), 'round, ' . $mark);
			pg_assert_same('1', flow_variables_hunt_test_derived(array('rule' => 'compare', 'op' => 'lt', 'a' => '{{var.rate}}', 'b' => '2'), $values), 'compare, ' . $mark);
			pg_assert_same('2.25', flow_variables_hunt_test_derived(array('rule' => 'calculate', 'a' => '{{var.rate}} * 2'), $values), 'calculate, ' . $mark);
			pg_assert_same('1.5', flow_variables_hunt_test_derived(array('rule' => 'calculate', 'a' => '2 + {{var.less}}'), $values), 'calculate with a negative, ' . $mark);
			pg_assert_same('5', flow_variables_hunt_test_derived(array('rule' => 'calculate', 'a' => 'MAX({{var.whole}},2)'), $values), 'a comma after a variable separates arguments, ' . $mark);
		});
	}
}

// A Calculate formula that reads a variable is one the calculator reads, so
// the flow can be published; a formula that is broken is still named.
function test_workspace_flow_variables_hunt_formula_with_a_variable_is_read()
{
	$problems = function ($formula) {
		return ws_flow_derived_problems(ws_flow_derived_normalize(array('rule' => 'calculate', 'a' => $formula)), 'Sum');
	};

	pg_assert_same(array(), $problems('{{var.sent}} * 2'));
	pg_assert_same(array(), $problems('({{node.a.count}} + {{var.sent}}) / {{var.rate|1}}'));
	pg_assert_same(1, count($problems('{{var.sent}} * * 2')), 'a broken formula');
	pg_assert_same(1, count($problems('{{var.sent}} * total')), 'a word nobody gave');
}

// A number typed in a Set a variable box, as a start value or as a
// correction is read the way the site writes numbers, as a condition's typed
// number is; a run's machine number keeps its value.
function test_workspace_flow_variables_hunt_typed_numbers()
{
	flow_variables_hunt_test_marks(true, function () {
		$after = function ($op, $value, $filled) {
			return ws_flow_set_variable_outcome(array('name' => 'total', 'op' => $op, 'value' => $value), 'number', '1', $filled)['value'];
		};

		pg_assert_same('1500', $after('set', '1.500', '1.500'), 'typed, a dot groups thousands');
		pg_assert_same('1501', $after('add', '1.500', '1.500'));
		pg_assert_same('1500.5', $after('set', '1.500,50', '1.500,50'));
		pg_assert_same('0.125', $after('set', '0.125', '0.125'));
		pg_assert_same('123456789012345678', ws_flow_set_variable_number('123.456.789.012.345.678', true), 'no digit is lost');
		pg_assert_same('1.5', $after('set', '{{trigger.amount}}', '1.500'), 'a value of the run is a machine number');
		pg_assert_same('1.125', $after('set', '{{var.rate}}', '1.125'), 'and so is a variable');

		pg_assert_same('12.5', ws_flow_variables_normalize(array(array('name' => 'rate', 'kind' => 'number', 'start' => '12,5')))[0]['start'], 'a start value');
		pg_assert_same('1500.5', ws_flow_variable_value('number', '1.500,5'), 'a correction');
		pg_assert_same('1.125', ws_flow_variable_value('number', '1.125'), 'a machine number sent by an application');
		pg_assert_same(null, ws_flow_variable_value('number', 'many'));
	});

	flow_variables_hunt_test_marks(false, function () {
		pg_assert_same('1.5', ws_flow_set_variable_number('1.500', true), 'where a dot marks decimals');
		pg_assert_same('1500', ws_flow_variable_value('number', '1,500'));
	});
}

// A webhook's address takes a variable in its path or query as it takes a
// value of the run: digits only, never as the braces it is written with.
function test_workspace_flow_variables_hunt_webhook_address()
{
	$values = array(WS_FLOW_VARIABLES_KEY => array('page' => '12', 'rate' => '1.5', 'city' => 'Ankara'), 'post_1' => array('message_id' => '7'));

	pg_assert_same(array('url' => 'https://example.com/12?m=7', 'error' => ''), ws_step_url_fill('https://example.com/{{var.page}}?m={{node.post_1.message_id}}', $values));
	pg_assert_same(array('url' => 'https://example.com/3', 'error' => ''), ws_step_url_fill('https://example.com/{{var.gone|3}}', $values), 'its fallback');

	foreach (array('rate', 'city', 'gone') as $name) {
		pg_assert_true(ws_step_url_refusal('webhook', array('url' => 'https://example.com/{{var.' . $name . '}}'), $values) !== '', $name . ' is no whole number');
	}

	pg_assert_true(ws_step_url_fill('https://{{var.page}}.example.com/', $values)['error'] !== '', 'never in the host');

	$codes = function ($name) {
		$graph = ws_flow_graph_normalize(array(
			'nodes'     => array(array('id' => 'call', 'kind' => 'webhook', 'config' => array('url' => 'https://example.com/{{var.' . $name . '}}', 'format' => 'generic'))),
			'variables' => array(array('name' => 'page', 'kind' => 'number'), array('name' => 'city', 'kind' => 'text')),
		));

		return array_column(ws_flow_variable_reference_problems(array('call' => $graph['nodes'][0]), $graph['variables'], array()), 'code');
	};

	pg_assert_same(array(), $codes('page'));
	pg_assert_same(array('bad_reference'), $codes('city'), 'a text variable is named before the flow is published');
}

// Try without a run knows no value of the run: a box that adds one says a
// run is to be chosen, not that it would fail for an empty number, nor that
// it would set 0; with a run, or a typed value, it answers as the run does.
function test_workspace_flow_variables_hunt_try_without_a_run()
{
	$try = function ($op, $value, $values, $known) {
		$graph = ws_flow_graph_normalize(array(
			'nodes'     => array(array('id' => 'count', 'kind' => 'set_variable', 'config' => array('name' => 'total', 'op' => $op, 'value' => $value))),
			'variables' => array(array('name' => 'total', 'kind' => 'number', 'start' => '5')),
		));

		return ws_flow_set_variable_try($graph['nodes'][0], $graph, $values + array(WS_FLOW_VARIABLES_KEY => array('total' => '5')), $known);
	};

	foreach (array('add', 'set') as $op) {
		$tried = $try($op, '{{trigger.amount}}', array(), false);

		pg_assert_same(array('done', '', array('{{trigger.amount}}'), array()), array($tried['outcome'], $tried['refusal'], $tried['empty'], $tried['data']), $op);
	}

	pg_assert_same('done', $try('add', '{{node.worked.value}}', array('worked' => array('value' => '')), false)['outcome'], 'a value box that reads the run');
	pg_assert_same('7', $try('add', '2', array(), false)['data']['value'], 'a typed value needs no run');
	pg_assert_same('10', $try('add', '{{var.total}}', array(), false)['data']['value'], 'nor does a variable');
	pg_assert_true($try('add', '{{trigger.amount}}', array(WS_STEP_TRIGGER => array('amount' => '')), true)['refusal'] !== '', 'a run that gave none fails');
}
