<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Set a variable box and the flow's variables as a box's
 * values (includes/workspace/flow_set_variable.php): the box's settings and
 * problems, what it does to a value, {{var.<name>}} filled into a box's
 * texts, a derived formula and a condition, the values a trial carries on,
 * and, read from the sources, the run's case, the began mark and the
 * editor's parts.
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

// A flow: a start, a Set a variable box with the settings given, a post
// box whose text is given, an end.
function flow_set_variable_test_graph($config, $text = 'Hello')
{
	return array(
		'nodes' => array(
			array('id' => 'start', 'kind' => 'manual', 'config' => array()),
			array('id' => 'count', 'kind' => 'set_variable', 'config' => $config),
			array('id' => 'say', 'kind' => 'post', 'config' => array('channel_id' => 1, 'body' => $text)),
			array('id' => 'stop', 'kind' => 'end', 'config' => array()),
		),
		'edges' => array(
			array('from' => 'start', 'to' => 'count', 'on' => 'next'),
			array('from' => 'count', 'to' => 'say', 'on' => 'done'),
			array('from' => 'say', 'to' => 'stop', 'on' => 'done'),
		),
		'variables' => array(
			array('name' => 'sent', 'kind' => 'number', 'start' => '0'),
			array('name' => 'city', 'kind' => 'text', 'start' => 'Ankara'),
		),
	);
}

// The problems the graph check names on the Set a variable box.
function flow_set_variable_test_problems($graph)
{
	$out = array();

	foreach (ws_flow_graph_check($graph) as $problem) {
		if (($problem['node'] === 'count') || ($problem['code'] === 'bad_reference')) {
			$out[] = $problem['code'];
		}
	}

	return $out;
}

// The box is a kind of its own, never a step, with its value as a text a
// run fills and the value after it as its output.
function test_workspace_flow_set_variable_is_a_kind()
{
	$kinds = ws_flow_kinds();

	pg_assert_true(isset($kinds['set_variable']), 'set_variable is a kind');
	pg_assert_same(array('done', 'failed'), $kinds['set_variable']['outcomes']);
	pg_assert_false($kinds['set_variable']['step']);
	pg_assert_same('value', $kinds['set_variable']['outputs'][0]['key']);
	pg_assert_same(WS_TIER_REVERSIBLE, ws_flow_box_tiers()['set_variable']);
	pg_assert_same(array('{{var.sent}}'), ws_flow_node_texts(array('kind' => 'set_variable', 'config' => array('name' => 'sent', 'op' => 'add', 'value' => '{{var.sent}}'))));
}

// Settings: an unknown op is Set to, the value one line.
function test_workspace_flow_set_variable_normalize()
{
	pg_assert_same(array('name' => 'sent', 'op' => 'set', 'value' => ''), ws_flow_set_variable_normalize(array('name' => 'sent', 'op' => 'multiply')));
	pg_assert_same('subtract', ws_flow_set_variable_normalize(array('op' => 'subtract'))['op']);
	pg_assert_same('a b', ws_flow_set_variable_normalize(array('value' => "a\nb"))['value']);
	pg_assert_same('5', ws_flow_set_variable_normalize(array('value' => 5))['value']);
}

// The graph check names a missing variable, one not declared, a sum on a
// text, a missing amount and a typed value that is no number.
function test_workspace_flow_set_variable_problems()
{
	pg_assert_same(array(), flow_set_variable_test_problems(flow_set_variable_test_graph(array('name' => 'sent', 'op' => 'add', 'value' => '1'))));
	pg_assert_same(array(), flow_set_variable_test_problems(flow_set_variable_test_graph(array('name' => 'city', 'op' => 'set', 'value' => 'İzmir'))));
	pg_assert_same(array('bad_config'), flow_set_variable_test_problems(flow_set_variable_test_graph(array('name' => '', 'op' => 'set'))));
	pg_assert_same(array('bad_config'), flow_set_variable_test_problems(flow_set_variable_test_graph(array('name' => 'nope', 'op' => 'set'))));
	pg_assert_same(array('bad_config'), flow_set_variable_test_problems(flow_set_variable_test_graph(array('name' => 'city', 'op' => 'add', 'value' => '1'))));
	pg_assert_same(array('bad_config'), flow_set_variable_test_problems(flow_set_variable_test_graph(array('name' => 'sent', 'op' => 'subtract', 'value' => ''))));
	pg_assert_same(array('bad_config'), flow_set_variable_test_problems(flow_set_variable_test_graph(array('name' => 'sent', 'op' => 'set', 'value' => 'many'))));

	// Its value is read for the reference check as any box's text is.
	pg_assert_same(array('bad_reference'), flow_set_variable_test_problems(flow_set_variable_test_graph(array('name' => 'sent', 'op' => 'add', 'value' => '{{var.other}}'))));
}

// What the box does to a value: Set to in the variable's kind, Add and
// Subtract on a number with the amount signed, the site's own number
// shape read, a value of the wrong kind refused.
function test_workspace_flow_set_variable_outcome()
{
	$set = ws_flow_set_variable_outcome(array('name' => 'city', 'op' => 'set', 'value' => ''), 'text', 'Ankara', 'İzmir');
	pg_assert_true($set['ok']);
	pg_assert_same('İzmir', $set['value']);

	$add = ws_flow_set_variable_outcome(array('name' => 'sent', 'op' => 'add', 'value' => ''), 'number', '6.5', '2');
	pg_assert_same(array('8.5', '2'), array($add['value'], $add['amount']));

	$take = ws_flow_set_variable_outcome(array('name' => 'sent', 'op' => 'subtract', 'value' => ''), 'number', '6.5', '10');
	pg_assert_same(array('-3.5', '-10'), array($take['value'], $take['amount']));

	pg_assert_same('0', ws_flow_set_variable_outcome(array('name' => 'sent', 'op' => 'set', 'value' => ''), 'number', '4', '')['value']);
	pg_assert_false(ws_flow_set_variable_outcome(array('name' => 'sent', 'op' => 'set', 'value' => ''), 'number', '4', 'many')['ok']);
	pg_assert_false(ws_flow_set_variable_outcome(array('name' => 'city', 'op' => 'add', 'value' => ''), 'text', 'x', '1')['ok']);
	pg_assert_false(ws_flow_set_variable_outcome(array('name' => 'sent', 'op' => 'add', 'value' => ''), 'number', '999999999999999999', '1')['ok']);
	pg_assert_same('12', ws_flow_set_variable_number('12'));
	pg_assert_same(null, ws_flow_set_variable_number('twelve'));
}

// The values a box reads: the stored one of a variable of the same kind,
// else its start value.
function test_workspace_flow_variables_now()
{
	$declared = ws_flow_variables_normalize(array(
		array('name' => 'sent', 'kind' => 'number', 'start' => '0'),
		array('name' => 'city', 'kind' => 'text', 'start' => 'Ankara'),
		array('name' => 'fresh', 'kind' => 'number', 'start' => '3'),
	));
	$rows = array(
		'sent' => array('name' => 'sent', 'kind' => 'number', 'num_value' => '6.500000', 'text_value' => '', 'changed_at' => 1, 'changed_by' => 0, 'changed_run' => 4),
		'city' => array('name' => 'city', 'kind' => 'number', 'num_value' => '2.000000', 'text_value' => '', 'changed_at' => 1, 'changed_by' => 0, 'changed_run' => 0),
	);

	pg_assert_same(array('sent' => '6.5', 'city' => 'Ankara', 'fresh' => '3'), ws_flow_variables_now($declared, $rows));
}

// {{var.<name>}} is filled into a box's texts, made safe where it lands,
// with its fallback when empty; a formula takes a number only.
function test_workspace_flow_variables_filled()
{
	$values = array(WS_FLOW_VARIABLES_KEY => array('sent' => '7', 'city' => '<b>', 'empty' => ''), 'say' => array('text' => 'ok'));

	pg_assert_same('7 sent, ok', ws_step_fill_nodes('{{var.sent}} sent, {{node.say.text}}', $values));
	pg_assert_same('none', ws_step_fill_nodes('{{var.empty|none}}', $values));
	pg_assert_same('', ws_step_fill_nodes('{{var.gone}}', $values));
	pg_assert_same('<b>', ws_flow_variables_fill('{{var.city}}', $values, ''));
	pg_assert_same('7', ws_flow_derived_fill('{{var.sent}}', $values));
	pg_assert_same('(7) * 2', ws_flow_variables_fill_numbers('{{var.sent}} * 2', $values));
	pg_assert_same('{{var.city}} * 2', ws_flow_variables_fill_numbers('{{var.city}} * 2', $values));
	pg_assert_same('(-1) + 1', ws_flow_variables_fill_numbers('{{var.n}} + 1', array(WS_FLOW_VARIABLES_KEY => array('n' => '-1'))));
}

// A variable's value is placed as it is, never read again as a value of
// the run, where the value is not made safe with a word joiner after each
// brace: a derived value box's text and a tool's JSON arguments. A visitor's
// words kept in a variable cannot pull another box's values in.
function test_workspace_flow_variables_filled_once()
{
	$values = array(
		WS_FLOW_VARIABLES_KEY => array('note' => '{{node.say.text}} {{trigger.email}}', 'sent' => '7'),
		'say'                 => array('text' => '{{var.sent}}'),
		WS_STEP_TRIGGER       => array('email' => 'a@example.com'),
	);

	pg_assert_same('{{node.say.text}} {{trigger.email}} / {{var.sent}}', ws_flow_derived_fill('{{var.note}} / {{node.say.text}}', $values));
	pg_assert_same('{{node.say.text}} {{trigger.email}} / {{var.sent}}', ws_step_fill_nodes('{{var.note}} / {{node.say.text}}', $values, 'json'));
	pg_assert_same('a@example.com 7 {{var.Bad}}', ws_step_fill_nodes('{{trigger.email}} {{var.sent}} {{var.Bad}}', $values, 'json'));
	pg_assert_same('7, a@example.com', ws_flow_derived_fill('{{var.sent}}, {{trigger.email}}', $values));
}

// The value a Set a variable box keeps is the run's value as it was given:
// no word joiner after a brace, which a text people read gets.
function test_workspace_flow_set_variable_keeps_the_value_given()
{
	$values = array(WS_STEP_TRIGGER => array('message' => 'Order {A-12}'), WS_FLOW_VARIABLES_KEY => array('city' => 'Ankara'));
	$graph = ws_flow_graph_normalize(flow_set_variable_test_graph(array('name' => 'city', 'op' => 'set', 'value' => '{{trigger.message}}')));
	$tried = ws_flow_set_variable_try(ws_flow_graph_node($graph, 'count'), $graph, $values);

	pg_assert_same('Order {A-12}', $tried['data']['value']);
	pg_assert_same('Order {A-12} / Ankara', ws_flow_set_variable_filled(' {{trigger.message}} / {{var.city}} ', $values));
}

// A condition compares a variable as it compares a value of the run, and
// names it under Variables.
function test_workspace_flow_condition_on_a_variable()
{
	pg_assert_same('{{var.sent}}', ws_flow_condition_ref('{{var.sent}}'));
	pg_assert_same('', ws_flow_condition_ref('{{var.sent|x}}'));
	pg_assert_same('7', ws_flow_variable_ref_value('{{var.sent}}', array(WS_FLOW_VARIABLES_KEY => array('sent' => '7'))));
	pg_assert_same(null, ws_flow_variable_ref_value('{{trigger.x}}', array()));

	$rule = array('type' => 'value', 'ref' => '{{var.sent}}', 'op' => 'gt', 'value' => '5');
	pg_assert_true(ws_flow_condition_value_holds($rule, array(WS_FLOW_VARIABLES_KEY => array('sent' => '7')))['holds']);
	pg_assert_false(ws_flow_condition_value_holds($rule, array(WS_FLOW_VARIABLES_KEY => array('sent' => '3')))['holds']);
	pg_assert_contains('sent', ws_flow_condition_value_name('{{var.sent}}', array()));
}

// Try sets nothing and says what it would set; a trial's boxes after it
// read the value it would have set.
function test_workspace_flow_set_variable_try_and_trial()
{
	$graph = ws_flow_graph_normalize(flow_set_variable_test_graph(array('name' => 'sent', 'op' => 'add', 'value' => '2'), '{{var.sent}} sent'));
	$node = ws_flow_graph_node($graph, 'count');
	$tried = ws_flow_set_variable_try($node, $graph, array(WS_FLOW_VARIABLES_KEY => array('sent' => '5')));

	pg_assert_same('done', $tried['outcome']);
	pg_assert_same('7', $tried['data']['value']);

	$seen = array();
	$walk = ws_flow_trial_walk($graph, ws_flow_graph_node($graph, 'start'), array(WS_FLOW_VARIABLES_KEY => array('sent' => '5')), array(), function ($box, $values) use ($graph, &$seen) {
		if ($box['kind'] === 'set_variable') {
			return array('ok' => true, 'refusal' => '') + ws_flow_set_variable_try($box, $graph, $values);
		}

		$seen[$box['id']] = ws_step_fill_nodes((string) ($box['config']['body'] ?? ''), $values);

		return array('ok' => true, 'refusal' => '', 'outcome' => ($box['kind'] === 'end') ? '' : (($box['kind'] === 'manual') ? 'next' : 'done'));
	});

	pg_assert_same('done', $walk['state']);
	pg_assert_same('7 sent', $seen['say']);
}

// Read from the sources: the run's case begins with the began mark, Add is
// the store's one UPDATE, and the editor has the box, its form and the
// Variables group.
function test_workspace_flow_set_variable_sources()
{
	$runs = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
	$box = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_set_variable.php');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_contains("case 'set_variable':", $runs);
	pg_assert_contains("WS_STEP_BEGAN . 'set_variable'", $box);
	pg_assert_contains('ws_flow_variable_add($flow_id', $box);
	pg_assert_contains("set_variable: { name: 'fl_kind_set_variable'", $js);
	pg_assert_contains('function setVariableFields(box, node)', $js);
	pg_assert_contains('variablesField(box);', $js);
	pg_assert_contains("K.api('ws_flow_variable_set'", $js);
	pg_assert_contains("case 'ws_flow_variable_set':", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));
}
