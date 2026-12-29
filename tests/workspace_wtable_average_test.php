<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how short an average over a workflow table's rows reads on a
 * screen (ws_wtable_average_short(), includes/workspace/wtable_query.php):
 * the column's decimals and two more, a small one never 0, in the totals
 * lines and in a rollup's cell, while the download and the totals
 * themselves keep the full figure.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen_grid.php');

// A column as the store reads it.
function ws_wtable_average_test_column($type, $options = array())
{
	return array('id' => 1, 'name' => 'Load', 'type' => $type, 'options' => $options);
}

// The average line's text over the values of one column.
function ws_wtable_average_test_line($column, $values)
{
	$rows = array();

	foreach ($values as $place => $value) {
		$rows[] = array('id' => $place + 1, 'cells' => array('1' => $value));
	}

	$html = ws_wtable_grid_totals_html(array('1' => $column), $rows, false);

	return preg_match('~' . preg_quote(h(lang('Average')), '~') . '.*?<td class="text-end text-nowrap">([^<]*)</td>~s', $html, $found) ? html_entity_decode($found[1]) : null;
}

// The column's decimals and two more; a small average keeps two figures.
function test_ws_wtable_average_short()
{
	$whole = ws_wtable_average_test_column('number', array('decimals' => 0));
	$one = ws_wtable_average_test_column('number', array('decimals' => 1));
	$six = ws_wtable_average_test_column('number', array('decimals' => 6));

	pg_assert_same(595.69, ws_wtable_average_short($whole, 595.6896551724));
	pg_assert_same(-595.69, ws_wtable_average_short($whole, -595.6896551724), 'below 0');
	pg_assert_same(33.333, ws_wtable_average_short($one, 33.3333333333), 'one decimal of its own');
	pg_assert_same(0.33333333, ws_wtable_average_short($six, 0.3333333333), 'six of its own');
	pg_assert_same(5.33, ws_wtable_average_short(ws_wtable_average_test_column('formula', array('expression' => '1')), 5.3333333333), 'a formula has none of its own');
	pg_assert_same(12.0, ws_wtable_average_short($whole, 12.0));
	pg_assert_same(0.69, ws_wtable_average_short($whole, 0.6896551724), 'below 1, still two decimals');

	pg_assert_same(0.051, ws_wtable_average_short($whole, 0.0512345678), 'two figures');
	pg_assert_same(0.00012, ws_wtable_average_short($whole, 0.0001234567), 'never 0');
	pg_assert_same(-0.00012, ws_wtable_average_short($whole, -0.0001234567));
	pg_assert_same(0.0000000003, ws_wtable_average_short($whole, 0.0000000003), 'the smallest the totals keep');

	pg_assert_same(0.0, ws_wtable_average_short($whole, 0.0));
	pg_assert_same(7, ws_wtable_average_short($whole, 7), 'a whole one stays whole');
	pg_assert_same(10211, ws_wtable_average_short(ws_wtable_average_test_column('money', array('decimals' => 2)), 10211), 'money is in minor units');
	pg_assert_same(null, ws_wtable_average_short($whole, null), 'no value');
}

// The totals lines: the average short, the other three whole.
function test_ws_wtable_average_line()
{
	$whole = ws_wtable_average_test_column('number', array('decimals' => 0));
	$fine = ws_wtable_average_test_column('number', array('decimals' => 5));
	$comma = ws_calc_decimal_comma() ? ',' : '.';

	pg_assert_same('5' . $comma . '33', ws_wtable_average_test_line($whole, array(4, 0, 12)));
	pg_assert_same('-5' . $comma . '33', ws_wtable_average_test_line($whole, array(-4, 0, -12)));
	pg_assert_same('4', ws_wtable_average_test_line($whole, array(4)), 'one row');
	pg_assert_same(null, ws_wtable_average_test_line($whole, array(null)), 'no value, no line');
	pg_assert_same(null, ws_wtable_average_test_line($whole, array()), 'no row');
	pg_assert_same('102' . $comma . '11 GBP', ws_wtable_average_test_line(ws_wtable_average_test_column('money', array('decimals' => 2, 'currency' => 'GBP')), array(10211, 10210, 10211)));

	$html = ws_wtable_grid_totals_html(array('1' => $fine), array(array('id' => 1, 'cells' => array('1' => 0.00012)), array('id' => 2, 'cells' => array('1' => 1.5))), false);
	pg_assert_contains('>0' . $comma . '00012<', $html, 'the smallest value is whole');

	$totals = ws_wtable_rows_totals(array('1' => $whole), array(array('cells' => array('1' => 4)), array('cells' => array('1' => 0)), array('cells' => array('1' => 12))));
	pg_assert_same(5.3333333333, $totals['1']['avg'], 'flows, the API and the page bridge read the full figure');
}

// A rollup's average reads as the totals line does; its sum and the
// download's figure are whole.
function test_ws_wtable_average_rollup()
{
	$target = ws_wtable_average_test_column('number', array('decimals' => 1));
	$column = array('id' => 9, 'name' => 'Average load', 'type' => 'rollup', 'options' => array());
	$people = function ($op) use ($target) {
		return ws_wtable_people_with_lookups(array(), array('9' => ws_wtable_rollup_display(array('op' => $op), $target)));
	};
	$comma = ws_calc_decimal_comma() ? ',' : '.';

	pg_assert_same('33' . $comma . '333', ws_wtable_screen_cell_text($column, 33.3333333333, $people('avg')));
	pg_assert_same('0' . $comma . '00012', ws_wtable_screen_cell_text($column, 0.00012, $people('avg')));
	pg_assert_same('33' . $comma . '3333333333', ws_wtable_screen_cell_text($column, 33.3333333333, $people('sum')));
	pg_assert_same(33.3333333333, ws_wtable_export_cell($column, 33.3333333333, $people('avg')), 'the download keeps it');
}
