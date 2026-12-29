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

/**
 * The statements publishing a version sends for the variables it declares.
 */
function workspace_flow_variables_test_declared($declared, $rows)
{
	static $made = false;

	if (!$made) {
		$made = true;
		$own = 'class S { public static $rows = array(); public static $sent = array(); }
			function ws_flow_variables_ready() { return true; }
			function ws_flow_variable_rows($flow_id) { return S::$rows; }
			function db_q($sql, $values = array()) { S::$sent[] = array($sql, $values); return true; }';

		foreach (array('ws_flow_variable_kinds', 'ws_flow_variable_name_valid', 'ws_flow_variables_plan', 'ws_flow_variables_declare') as $name) {
			$own .= "\n" . pg_test_function_source($name);
		}

		eval('namespace PgTestFlowVariablesDeclared; ' . $own);
	}

	\PgTestFlowVariablesDeclared\S::$rows = $rows;
	\PgTestFlowVariablesDeclared\S::$sent = array();
	\PgTestFlowVariablesDeclared\ws_flow_variables_declare(5, array('variables' => $declared));

	return \PgTestFlowVariablesDeclared\S::$sent;
}

// A text's private mark stands in the row's num_value, which a text does not
// use: it never becomes a number's value, no answer shows it, and nothing
// beside the store's functions names the field.
function test_workspace_flow_variables_the_mark_stays_a_text_s_own()
{
	$row = function ($kind, $number, $text) {
		return array('id' => 1, 'flow_id' => 5, 'name' => 'said', 'kind' => $kind, 'num_value' => $number, 'text_value' => $text, 'changed_at' => 9, 'changed_by' => 0, 'changed_run' => 3);
	};
	$marked = $row('text', '1.000000', 'word');

	pg_assert_true(ws_flow_variable_private($marked));
	pg_assert_false(ws_flow_variable_private($row('text', '0.000000', 'word')));
	pg_assert_false(ws_flow_variable_private($row('number', '1.000000', '')), 'a number is never marked');
	pg_assert_false(ws_flow_variable_private(null));

	// Answered as a text without it is.
	pg_assert_same(ws_flow_variable_present($row('text', '0.000000', 'word')), ws_flow_variable_present($marked));

	// A changed kind starts again: the mark goes, and is no number's value.
	$sent = workspace_flow_variables_test_declared(array(array('name' => 'said', 'kind' => 'number', 'start' => '7')), array('said' => $marked));
	pg_assert_same(1, count($sent));
	pg_assert_same(array('number', '7', ''), array_slice($sent[0][1], 0, 3), 'a marked text made a number');

	$sent = workspace_flow_variables_test_declared(array(array('name' => 'said', 'kind' => 'text', 'start' => 'new')), array('said' => $row('number', '1.000000', '')));
	pg_assert_same(array('text', '0', 'new'), array_slice($sent[0][1], 0, 3), 'a number made a text');

	// A new row, as a copy of a flow or an imported one gets, is unmarked;
	// the same name and kind keeps its value and its mark.
	$sent = workspace_flow_variables_test_declared(array(array('name' => 'said', 'kind' => 'text', 'start' => 'new')), array());
	pg_assert_same(array(5, 'said', 'text', '0', 'new'), array_slice($sent[0][1], 0, 5));
	pg_assert_same(array(), workspace_flow_variables_test_declared(array(array('name' => 'said', 'kind' => 'text', 'start' => 'new')), array('said' => $marked)));

	// A copy, an export and an import hold the graph alone: no other file
	// reads or writes the stored rows or the field.
	$store = PG_FUNCTIONS_DIR . '/includes/workspace/flow_variables.php';

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/api/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php')) as $file) {
		if ($file !== $store) {
			$source = (string) file_get_contents($file);
			pg_assert_false((strpos($source, 'num_value') !== false) && (strpos($source, 'flow_variable') !== false), basename($file) . ' names the field');
			pg_assert_false((bool) preg_match('/(FROM|INTO|UPDATE)\s+`?ws_flow_variables\b/i', $source), basename($file) . ' reads or writes the rows');
		}
	}
}

/**
 * A correction over a made-up store: what is left in the row and the line
 * the Site Log got.
 *
 * @param array $row       the row before
 * @param mixed $value
 * @param bool  $by_person
 * @param bool  $meanwhile a run writes a marked text between the read and the write
 * @return array row, log
 */
function workspace_flow_variables_test_corrected($row, $value, $by_person, $meanwhile = false)
{
	static $made = false;

	if (!$made) {
		$made = true;
		$own = 'class S { public static $row = array(); public static $log = array(); public static $meanwhile = false; }
			function lang($text) { return is_array($text) ? strtr($text["string"], array("{var:1}" => $text["vars"][0], "{var:2}" => $text["vars"][1], "{var:3}" => $text["vars"][2] ?? "", "{var:4}" => $text["vars"][3] ?? "")) : $text; }
			function log_activity($line, $user) { S::$log[] = $line; }
			function ws_flow_variables_ready() { return true; }
			function ws_flow_variable_row($flow_id, $name) { return S::$row; }
			function db_q($sql, $values = array()) {
				if (S::$meanwhile) { S::$row = array("num_value" => "1.000000", "text_value" => "from a run") + S::$row; }
				$number = (S::$row["kind"] === "number");
				S::$row = array($number ? "num_value" : "text_value" => $values[0]) + S::$row;
				if (!$number && preg_match("/num_value = ([01])/", $sql, $mark)) { S::$row = array("num_value" => $mark[1] . ".000000") + S::$row; }
				return true;
			}';

		foreach (array('ws_flow_variable_set', 'ws_flow_variable_correct_check', 'ws_flow_variable_correct') as $name) {
			$own .= "\n" . pg_test_function_source($name);
		}

		eval('namespace PgTestFlowVariablesCorrected; ' . $own);
	}

	\PgTestFlowVariablesCorrected\S::$row = $row;
	\PgTestFlowVariablesCorrected\S::$log = array();
	\PgTestFlowVariablesCorrected\S::$meanwhile = $meanwhile;
	$result = \PgTestFlowVariablesCorrected\ws_flow_variable_correct(array('id' => 4), array('id' => 5, 'name' => 'Daily', 'access' => 'edit'), 'said', $value, $by_person);
	pg_assert_true($result['ok']);
	pg_assert_same(1, count(\PgTestFlowVariablesCorrected\S::$log), 'one line');

	return array('row' => \PgTestFlowVariablesCorrected\S::$row, 'log' => \PgTestFlowVariablesCorrected\S::$log[0]);
}

// The person's own correction clears a text's private mark; one by an
// application or a connection writes the value and leaves the mark as it
// stood. The Site Log names no words where the text was marked.
function test_workspace_flow_variables_a_correction_and_the_mark()
{
	$text = array('id' => 1, 'flow_id' => 5, 'name' => 'said', 'kind' => 'text', 'num_value' => '0.000000', 'text_value' => 'old words', 'changed_at' => 9, 'changed_by' => 0, 'changed_run' => 3);
	$marked = array('num_value' => '1.000000') + $text;
	$named = 'workspace flow (Daily): the variable said was changed';
	$words = $named . ' from "old words" to "new words"';

	foreach (array(
		'marked, a person'          => array($marked, true, false, $named),
		'marked, an application'    => array($marked, false, true, $named),
		'unmarked, a person'        => array($text, true, false, $words),
		'unmarked, an application'  => array($text, false, false, $words),
	) as $case => $given) {
		$done = workspace_flow_variables_test_corrected($given[0], 'new words', $given[1]);
		pg_assert_same('new words', $done['row']['text_value'], $case);
		pg_assert_same($given[2], ws_flow_variable_private($done['row']), $case . ': the mark');
		pg_assert_same($given[3], $done['log'], $case . ': the line');
	}

	// The mark a run set in between is kept too, and its line names no words.
	$done = workspace_flow_variables_test_corrected($text, 'new words', false, true);
	pg_assert_true(ws_flow_variable_private($done['row']));
	pg_assert_same($named, $done['log']);

	// A number is corrected alike by both and has no mark.
	foreach (array(true, false) as $by_person) {
		$done = workspace_flow_variables_test_corrected(array('kind' => 'number', 'num_value' => '1.000000', 'text_value' => '') + $text, '7', $by_person);
		pg_assert_same('7', $done['row']['num_value']);
		pg_assert_same($named . ' from "1" to "7"', $done['log']);
	}

	// Who corrects is told by both doors: the canvas is the person, the API
	// asks what the person's switches ask.
	pg_assert_contains("(string) (\$request['value'] ?? ''), true)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));
	pg_assert_contains("\$params['value'] ?? null, ws_api_flow_by_person())", pg_test_function_source('ws_api_flow_variables_update'));
}
