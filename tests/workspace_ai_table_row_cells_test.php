<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A data table's row an assistant proposes to change: an empty cell can be
 * filled and a full one cleared, a row that holds a record can be changed,
 * only the cells named are written, two columns of one name are told apart,
 * a value goes back as it was read, a refusal says which column and why, and
 * the card shows each cell in people's words
 * (tests/helpers/table_row_change_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What a scene returns (out), the cells the store was given (sent, null when
// none were) and those the row holds after (cells).
function workspace_ai_table_row_cells_test_run($scene)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/table_row_change_run.php') . ' ' . escapeshellarg('global $world; ' . $scene) . ' 2>&1', $lines);
	$text = implode("\n", $lines);

	return json_decode($text, true) ?: array('out' => $text, 'sent' => $text, 'cells' => $text);
}

function test_an_assistants_table_row_change_fills_an_empty_cell()
{
	$run = workspace_ai_table_row_cells_test_run('return apply(propose(array("Note" => "Call back")));');
	pg_assert_same('ok', $run['out'], 'the row has no note yet');
	pg_assert_same('Call back', $run['cells']['19'] ?? null, 'it has one now');

	$run = workspace_ai_table_row_cells_test_run('return apply(propose(array("customer" => "")));');
	pg_assert_same('ok', $run['out'], 'the name in another letter case, an empty text');
	pg_assert_false(isset($run['cells']['11']), 'the cell is cleared');
}

function test_an_assistants_table_row_change_writes_only_the_cells_named()
{
	$run = workspace_ai_table_row_cells_test_run('return apply(propose(array("Customer" => "Beta", "Stage" => "New")));');
	pg_assert_same('ok', $run['out'], 'the row holds a record in another column');
	pg_assert_same(array('11' => 'Beta'), $run['sent'], 'what the flows are told changed: not the stage, which stays');
	pg_assert_same(array('kind' => 'order', 'id' => 5), $run['cells']['13'] ?? null, 'the record stays');
}

function test_an_assistants_table_row_change_is_stale_only_by_its_own_cells()
{
	$run = workspace_ai_table_row_cells_test_run('$f = propose(array("Customer" => "Beta")); $world["cells"]["15"] = 1; $a = apply($f); $f = propose(array("Customer" => "Gamma")); $world["cells"]["11"] = "Delta"; return array($a, apply($f));');
	pg_assert_same('ok', $run['out'][0] ?? null, 'somebody changed another cell');
	pg_assert_contains('The record changed', $run['out'][1] ?? '', 'somebody changed this one');
	pg_assert_same('Delta', $run['cells']['11'] ?? null, 'and theirs is not written over');
}

function test_an_assistants_table_row_change_sets_a_record()
{
	foreach (array('<#order:6>', 'order:6') as $as) {
		$run = workspace_ai_table_row_cells_test_run('return apply(propose(array("Order" => "' . $as . '")));');
		pg_assert_same(array('13' => array('kind' => 'order', 'id' => 6)), $run['sent'], $as);
	}
}

function test_an_assistants_table_row_change_tells_two_columns_of_one_name_apart()
{
	$two = '$world["columns"]["20"] = array("name" => "note", "type" => "text", "options" => array()); $world["cells"]["19"] = "first"; $world["cells"]["20"] = "second"; ';

	$run = workspace_ai_table_row_cells_test_run($two . 'return propose(array("Note" => "x"));');
	pg_assert_contains('column 19, column 20', is_string($run['out']) ? $run['out'] : '', 'which of them is asked, not guessed');
	pg_assert_same(null, $run['sent'], 'and nothing is written');

	$run = workspace_ai_table_row_cells_test_run($two . 'return apply(propose(array("column 19" => "x")));');
	pg_assert_same(array('19' => 'x'), $run['sent'], 'the one named by its id');

	$run = workspace_ai_table_row_cells_test_run($two . 'return array_intersect_key(ws_record_ai_cells($world["columns"], $world["cells"], false, array()), array("column 19" => 1, "column 20" => 1));');
	pg_assert_same(array('column 19' => 'first', 'column 20' => 'second'), $run['out'], 'both are read, by the names a change takes');
}

function test_an_assistants_table_row_change_takes_a_value_as_people_write_it()
{
	$run = workspace_ai_table_row_cells_test_run('return apply(propose(array("Weight" => "1.234,56", "Price" => array("minor_units" => 9900, "amount" => "99.00"), "Stage" => "won")));');
	pg_assert_same(array('12' => 's2', '14' => 1234.56, '15' => 9900), $run['sent'], 'a decimal comma, an amount as it was read, a label in another case');
}

function test_an_assistants_table_row_refusal_says_which_column_and_why()
{
	$run = workspace_ai_table_row_cells_test_run('return array(propose(array("Price" => "12,50")), propose(array("Stage" => "Lost")), propose(array("Total" => "5")), propose(array("Colour" => "red")));');
	pg_assert_contains('Price: An amount is a whole number of minor units', $run['out'][0] ?? '', 'the amount');
	pg_assert_contains('Choices: New, Won.', $run['out'][1] ?? '', 'the choices there are');
	pg_assert_contains('Total: ', $run['out'][2] ?? '', 'a cell that is worked out');
	pg_assert_contains('The table has no column Colour. Its columns are: Customer, Stage', $run['out'][3] ?? '', 'the columns there are');

	$run = workspace_ai_table_row_cells_test_run('$world["write"] = false; return propose(array("Colour" => "red"));');
	pg_assert_same('changes[0]: There is no such table, or you may not change it.', $run['out'], 'a person who may not change the table');
}

function test_an_assistants_table_row_card_shows_each_cell_in_words()
{
	$run = workspace_ai_table_row_cells_test_run('$f = propose(array("Owner" => "", "Price" => 9900, "Paid" => "1", "Order" => ""));
		return array(array_map(function ($row) { return array($row["label"], $row["from"], $row["to"]); }, ws_ai_wk_cell_rows("update", $f[0], 0, 7, array("id" => 1), 300)),
			ws_change_decision_text(ws_change_types(), "table_row", "update", $f, array(), array("id" => 7, "table_id" => 4), 7, array("ok" => true))["lines"]);');
	pg_assert_same(array(
		array('Order', 'Order 5005', '(empty)'),
		array('Price', '1,250.00 TRY', '99.00 TRY'),
		array('Paid', 'No', 'Yes'),
		array('Owner', 'Ada Example', '(empty)'),
	), $run['out'][0] ?? $run['out'], 'the card: a row a cell, in the order of the columns');
	pg_assert_same(array('Order: “<#order:5>” → “(empty)”', 'Price: “1,250.00 TRY” → “99.00 TRY”', 'Paid: “No” → “Yes”', 'Owner: “Ada Example” → “(empty)”'), $run['out'][1] ?? '', 'the line posted');
}

function test_a_proposed_table_row_names_its_table_to_who_may_open_it()
{
	$run = workspace_ai_table_row_cells_test_run('return array(ws_ai_wk_table_words(array("id" => 1), 4), ws_ai_wk_table_words(array("id" => 1), 5));');
	pg_assert_same(array('Customers', '#5'), $run['out'], 'the name, and the number of one that cannot be opened');
}

// The import's file is loaded by the screens that import alone: the reading
// of a number loads it itself, as the bench above lays every function out.
function test_a_proposed_number_loads_the_reading_it_borrows()
{
	$code = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/workspace/ai_ws_kinds.php');
	pg_assert_same(1, preg_match('/wtable_import\.php\'\);\s+return ws_wtable_import_number\(/', $code), 'loaded where it is called');
}
