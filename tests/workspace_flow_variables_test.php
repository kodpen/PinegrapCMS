<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a flow's variables (includes/workspace/flow_variables.php): the
 * declarations the graph keeps and checks, a value as each kind keeps it,
 * what publishing writes, keeps and drops, the rows as they are answered,
 * the reference check of {{var.<name>}}, and, read from the source, that Add
 * is one UPDATE, the table is created by its step and listed for a
 * reinstall, and publishing declares the live version's variables.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// A small flow: a start, a post box whose text is given, an end.
function flow_variables_test_graph($text, $variables)
{
	return array(
		'nodes' => array(
			array('id' => 'start', 'kind' => 'manual', 'config' => array()),
			array('id' => 'say', 'kind' => 'post', 'config' => array('channel_id' => 1, 'body' => $text)),
			array('id' => 'stop', 'kind' => 'end', 'config' => array()),
		),
		'edges' => array(
			array('from' => 'start', 'to' => 'say', 'on' => 'next'),
			array('from' => 'say', 'to' => 'stop', 'on' => 'done'),
		),
		'variables' => $variables,
	);
}

// The codes of a graph's problems about variables.
function flow_variables_test_codes($graph)
{
	$out = array();

	foreach (ws_flow_graph_check($graph) as $problem) {
		if (in_array($problem['code'], array('bad_variable', 'bad_reference', 'too_many'), true)) {
			$out[] = $problem['code'];
		}
	}

	return $out;
}

// A number is kept as a plain decimal of up to six places; anything that is
// not one, or is too large, is no number.
function test_workspace_flow_variable_numbers()
{
	pg_assert_same('0', ws_flow_variable_number(0));
	pg_assert_same('12', ws_flow_variable_number('12'));
	pg_assert_same('12', ws_flow_variable_number(' 12.000 '));
	pg_assert_same('-3.5', ws_flow_variable_number(-3.5));
	pg_assert_same('0.125', ws_flow_variable_number('0.125'));
	pg_assert_same('1.333333', ws_flow_variable_number(4 / 3));
	pg_assert_same('0', ws_flow_variable_number('-0'));
	pg_assert_same(null, ws_flow_variable_number('12a'));
	pg_assert_same(null, ws_flow_variable_number(''));
	pg_assert_same(null, ws_flow_variable_number(array(1)));
	pg_assert_same(null, ws_flow_variable_number(true));
	pg_assert_same(null, ws_flow_variable_number('1e30'));
	pg_assert_same(null, ws_flow_variable_number(INF));
	pg_assert_same('-7', ws_flow_variable_negated('7'));
	pg_assert_same('7', ws_flow_variable_negated('-7'));
	pg_assert_same('0', ws_flow_variable_negated('0'));
}

// A value as its kind keeps it: a number as above, a text on one line of up
// to 255 characters; a kind the flow does not know keeps nothing.
function test_workspace_flow_variable_values()
{
	pg_assert_same('5', ws_flow_variable_value('number', '5'));
	pg_assert_same(null, ws_flow_variable_value('number', 'five'));
	pg_assert_same('five', ws_flow_variable_value('text', 'five'));
	pg_assert_same('5', ws_flow_variable_value('text', 5));
	pg_assert_same('a b', ws_flow_variable_value('text', "a\nb"));
	pg_assert_same(255, mb_strlen(ws_flow_variable_value('text', str_repeat('ğ', 300))));
	pg_assert_same(null, ws_flow_variable_value('text', array('x')));
	pg_assert_same(null, ws_flow_variable_value('date', '2026-12-15'));
}

// The graph keeps the declarations in their order: a name, a kind and a
// start value of that kind (0 or '' when the one written is not).
function test_workspace_flow_variables_in_the_graph()
{
	pg_assert_same(array(), ws_flow_graph_empty()['variables']);
	pg_assert_same(array(), ws_flow_graph_normalize(array())['variables']);
	pg_assert_same(
		array(
			array('name' => 'sent', 'kind' => 'number', 'start' => '0'),
			array('name' => 'last_city', 'kind' => 'text', 'start' => 'Ankara'),
			array('name' => 'limit', 'kind' => 'number', 'start' => '0'),
			array('name' => 'Bad Name', 'kind' => 'text', 'start' => ''),
		),
		ws_flow_graph_normalize(array('variables' => array(
			array('name' => ' sent ', 'kind' => 'number', 'start' => 0),
			'junk',
			array('name' => 'last_city', 'kind' => 'text', 'start' => 'Ankara', 'other' => 1),
			array('name' => 'limit', 'kind' => 'number', 'start' => 'many'),
			array('name' => 'Bad Name', 'kind' => 'text'),
		)))['variables']
	);
	pg_assert_same(array(), ws_flow_graph_normalize(array('variables' => 'sent'))['variables']);
	pg_assert_same(array(array('name' => 'n', 'kind' => 'number', 'start' => '2')), ws_flow_graph_present(ws_flow_graph_normalize(array('variables' => array(array('name' => 'n', 'kind' => 'number', 'start' => 2)))))['variables']);
}

// A name of small letters, digits and _ that starts with a letter, once; a
// kind number or text; twenty at most.
function test_workspace_flow_variables_checked()
{
	pg_assert_same(array(), flow_variables_test_codes(flow_variables_test_graph('Hello', array(array('name' => 'sent', 'kind' => 'number', 'start' => 0)))));
	pg_assert_same(array('bad_variable'), flow_variables_test_codes(flow_variables_test_graph('Hello', array(array('name' => '9lives', 'kind' => 'number')))));
	pg_assert_same(array('bad_variable'), flow_variables_test_codes(flow_variables_test_graph('Hello', array(array('name' => 'sent', 'kind' => 'date')))));
	pg_assert_same(array('bad_variable'), flow_variables_test_codes(flow_variables_test_graph('Hello', array(array('name' => 'sent', 'kind' => 'number'), array('name' => 'sent', 'kind' => 'text')))));

	$many = array();

	for ($i = 1; $i <= WS_FLOW_MAX_VARIABLES + 1; $i++) {
		$many[] = array('name' => 'v' . $i, 'kind' => 'number');
	}

	pg_assert_same(array('too_many'), flow_variables_test_codes(flow_variables_test_graph('Hello', $many)));
	pg_assert_same(array(), flow_variables_test_codes(flow_variables_test_graph('Hello', array_slice($many, 0, WS_FLOW_MAX_VARIABLES))));
}

// A box reading a variable the flow does not declare is a bad reference;
// one it declares, with or without a fallback, is not.
function test_workspace_flow_variables_references()
{
	$declared = array(array('name' => 'sent', 'kind' => 'number', 'start' => 0));

	pg_assert_same(array(), flow_variables_test_codes(flow_variables_test_graph('Sent {{var.sent}} so far.', $declared)));
	pg_assert_same(array(), flow_variables_test_codes(flow_variables_test_graph('Sent {{var.sent|none}} so far.', $declared)));
	pg_assert_same(array('bad_reference'), flow_variables_test_codes(flow_variables_test_graph('Sent {{var.sent}} of {{var.limit}}.', $declared)));
	pg_assert_same(array('bad_reference'), flow_variables_test_codes(flow_variables_test_graph('Sent {{var.limit}} and {{var.limit|0}}.', $declared)));
	pg_assert_same(array('bad_reference'), flow_variables_test_codes(flow_variables_test_graph('Sent {{var.sent}}.', array())));

	pg_assert_same(array('limit'), ws_flow_variable_names_read('{{var.limit}} {{var.limit|x}} {{node.say.text}} {{var.Bad}}'));
}

// Publishing writes a row for each new variable at its start value, keeps
// the value of one with the same name and kind, starts again one whose kind
// changed, and drops the rows of those the version no longer declares.
function test_workspace_flow_variables_plan()
{
	$declared = ws_flow_variables_normalize(array(
		array('name' => 'sent', 'kind' => 'number', 'start' => 0),
		array('name' => 'city', 'kind' => 'number', 'start' => 3),
		array('name' => 'fresh', 'kind' => 'text', 'start' => 'hi'),
		array('name' => 'Bad Name', 'kind' => 'text', 'start' => 'x'),
		array('name' => 'sent', 'kind' => 'text', 'start' => 'twice'),
	));
	$rows = array(
		'sent' => array('name' => 'sent', 'kind' => 'number', 'num_value' => '41.000000', 'text_value' => ''),
		'city' => array('name' => 'city', 'kind' => 'text', 'num_value' => '0.000000', 'text_value' => 'Izmir'),
		'gone' => array('name' => 'gone', 'kind' => 'number', 'num_value' => '1.000000', 'text_value' => ''),
	);
	$plan = ws_flow_variables_plan($declared, $rows);

	pg_assert_same(array('sent'), $plan['keep']);
	pg_assert_same(array(array('name' => 'city', 'kind' => 'number', 'start' => '3')), $plan['reset']);
	pg_assert_same(array(array('name' => 'fresh', 'kind' => 'text', 'start' => 'hi')), $plan['insert']);
	pg_assert_same(array('gone'), $plan['delete']);

	$empty = ws_flow_variables_plan(array(), $rows);
	pg_assert_same(array('sent', 'city', 'gone'), $empty['delete']);
	pg_assert_same(array(), $empty['insert']);
}

// A row as it is answered: the value in its kind, who changed it.
function test_workspace_flow_variable_row_present()
{
	pg_assert_same(
		array('name' => 'sent', 'kind' => 'number', 'value' => '41.5', 'changed_at' => 1700000000, 'changed_by' => null, 'changed_run' => 12),
		ws_flow_variable_present(array('name' => 'sent', 'kind' => 'number', 'num_value' => '41.500000', 'text_value' => '', 'changed_at' => '1700000000', 'changed_by' => '0', 'changed_run' => '12'))
	);
	pg_assert_same(
		array('name' => 'city', 'kind' => 'text', 'value' => 'Izmir', 'changed_at' => 5, 'changed_by' => 3, 'changed_run' => null),
		ws_flow_variable_present(array('name' => 'city', 'kind' => 'text', 'num_value' => '0', 'text_value' => 'Izmir', 'changed_at' => 5, 'changed_by' => 3, 'changed_run' => 0))
	);
}

// An Add whose UPDATE changed no row still took when the variable is a
// number: adding 0 in the same second as the run's last write leaves the
// row as it was, and MySQL counts no row changed.
function test_workspace_flow_variable_add_took()
{
	pg_assert_true(ws_flow_variable_add_took(true, 1, null));
	pg_assert_true(ws_flow_variable_add_took(true, 0, array('kind' => 'number')), 'adding 0 changes no row');
	pg_assert_false(ws_flow_variable_add_took(true, 0, null), 'a variable not declared');
	pg_assert_false(ws_flow_variable_add_took(true, 0, array('kind' => 'text')), 'a text');
	pg_assert_false(ws_flow_variable_add_took(false, 0, array('kind' => 'number')), 'the UPDATE failed');

	$engine = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flow_variables.php');
	$add = substr($engine, strpos($engine, 'function ws_flow_variable_add('));
	$add = substr($add, 0, strpos($add, "\n}\n"));

	pg_assert_true(strpos($add, 'ws_flow_variable_add_took(') !== false, 'Add answers by ws_flow_variable_add_took()');
}

// The writes, read from the source: Add is one UPDATE of the stored number
// (two runs at once both count), Set and Add touch only a variable of their
// kind, the table comes from its own step and is listed for a reinstall,
// and publishing declares the live version's variables.
function test_workspace_flow_variables_source()
{
	$engine = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flow_variables.php');

	pg_assert_true(strpos($engine, 'SET num_value = num_value + ?') !== false, 'Add is one UPDATE');
	pg_assert_true(strpos($engine, "AND kind = 'number'") !== false, 'Add touches numbers only');
	pg_assert_true(strpos($engine, 'SELECT num_value') === false, 'Add never reads the value before writing it');

	$migration = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_true(strpos($migration, "upgrade_2026_11_0_ws_flow_variables();       // 11.0.328") !== false, 'the step is called');
	pg_assert_true(strpos($migration, "install_create_table('ws_flow_variables'") !== false, 'the step creates the table');
	pg_assert_true(strpos($migration, 'UNIQUE KEY uq_flow_name (flow_id, name)') !== false, 'one row a variable');

	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php'), "'ws_flow_variables',") !== false, 'listed in get_tables()');

	$flows = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
	$publish = substr($flows, strpos($flows, 'function ws_flow_publish('));
	$publish = substr($publish, 0, strpos($publish, "\n}\n"));

	pg_assert_true(strpos($publish, 'ws_flow_variables_declare(') !== false, 'publishing declares the variables');
}
