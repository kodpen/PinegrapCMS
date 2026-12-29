<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the typed figures and dates of a Data table's Site access
 * (includes/fn/data_site_tab.php, data_site.php): Lowest, Highest and the
 * fixed values read as a cell of the table is, shown back the same way, and
 * a limit named to the visitor as the column's cell is shown.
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

function data_site_figures_test_columns()
{
	return array(
		'1' => array('id' => 1, 'name' => 'Name', 'type' => 'text', 'options' => array()),
		'2' => array('id' => 2, 'name' => 'Lead', 'type' => 'number', 'options' => array('decimals' => 5)),
		'3' => array('id' => 3, 'name' => 'Fee', 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'EUR')),
		'4' => array('id' => 4, 'name' => 'Taken', 'type' => 'date', 'options' => array('time' => true)),
		'5' => array('id' => 5, 'name' => 'Due', 'type' => 'date', 'options' => array()),
		'6' => array('id' => 6, 'name' => 'Marks', 'type' => 'list', 'options' => array('of' => 'number')),
	);
}

// Runs a check with the decimal mark of a Turkish or an English site.
function data_site_figures_test_in($comma, $check)
{
	ws_calc_decimal_comma($comma);

	try {
		$check();
	} finally {
		ws_calc_comma_held(null);
	}
}

// The checks the tab's save stores for column 2.
function data_site_figures_test_limits($min, $max = '')
{
	return pg_data_site_form_read(array(
		'site_level' => array('view' => '0', 'add' => '3', 'update' => '0', 'delete' => '0'),
		'site_write' => array('2'),
		'site_check' => array('2' => array('min' => $min, 'max' => $max)),
	), pg_data_site_rules_read(null))['rules']['checks'][2];
}

function test_data_site_a_limit_is_read_as_a_cell_is()
{
	$typed = array('0,05', '0.05', '1.500', '1,500', '1,5', '1.5', '1.250,50', '1,250.50', '-0,5', '12', '1.500.000');

	foreach (array(true, false) as $comma) {
		data_site_figures_test_in($comma, function () use ($typed, $comma) {
			foreach ($typed as $text) {
				$cell = ws_wtable_screen_cell_from_form(data_site_figures_test_columns()['2'], $text);
				$limit = data_site_figures_test_limits($text)['min'];

				pg_assert_true(is_numeric($limit) && !is_string($limit), $text . ' is a number' . ($comma ? ' with a comma' : ' with a point'));
				pg_assert_same((float) $cell, (float) $limit, $text . ' reads as the cell reads it' . ($comma ? ' with a comma' : ' with a point'));
			}
		});
	}

	data_site_figures_test_in(true, function () {
		pg_assert_same(array('min' => 0.05, 'max' => 6.5), data_site_figures_test_limits('0,05', '6,5'), 'the issue\'s limits');
		pg_assert_same(array('min' => 1.5, 'max' => 1500), data_site_figures_test_limits('1,5', '1.500'), 'a whole figure stays an integer');
	});
	data_site_figures_test_in(false, function () {
		pg_assert_same(array('min' => 1.5, 'max' => 1500), data_site_figures_test_limits('1.500', '1,500'), 'an English site reads them the other way round');
	});
}

function test_data_site_a_limit_that_is_no_figure_is_still_refused()
{
	data_site_figures_test_in(true, function () {
		foreach (array('ten', '5%', '1,2,3', '-') as $text) {
			pg_assert_same($text, data_site_figures_test_limits($text)['min'], $text);
			pg_assert_false(pg_data_site_checks_valid(array('min' => data_site_figures_test_limits($text)['min'])), $text . ' is refused');
		}
	});
}

function test_data_site_the_box_gives_the_stored_limit_back()
{
	foreach (array(true, false) as $comma) {
		data_site_figures_test_in($comma, function () {
			foreach (array(0.05, 6.5, 0.00001, 1500, 1234.567, -0.5, 1.234, 0) as $limit) {
				$box = pg_data_site_figure_field($limit);
				pg_assert_same((float) $limit, (float) pg_data_site_figure_read($box), 'round trip of ' . $box);
			}
		});
	}

	$table = array('id' => '4', 'revision' => '2', 'site_view' => '0', 'site_add' => '2', 'site_update' => '0', 'site_delete' => '0',
		'site_rules' => json_encode(array('write' => array(2), 'fixed' => array('3' => '1250', '4' => '2027-01-05 09:30', '6' => '0.5'),
			'checks' => array('2' => array('min' => 0.00001, 'max' => 6.5)))));
	$named = array('view' => array(), 'add' => array(), 'update' => array(), 'delete' => array());

	data_site_figures_test_in(true, function () use ($table, $named) {
		$html = pg_data_site_access_pane($table, data_site_figures_test_columns(), $named, 'workspace_wtables.php?id=4', '');
		pg_assert_contains('id="ws_wt_site_check_2_min" value="0,00001"', $html, 'Lowest in full, with a comma');
		pg_assert_contains('id="ws_wt_site_check_2_max" value="6,5"', $html, 'Highest with a comma');
		pg_assert_contains('name="site_fixed_value[3]" value="12,50"', $html, 'an amount as its cell is typed');
		pg_assert_contains('name="site_fixed_value[6]" value="0,5"', $html, 'the number of a list');
		pg_assert_contains('type="datetime-local" class="pg-input pg-input-sm flex-grow-1" name="site_fixed_value[4]" value="2027-01-05T09:30"', $html, 'a date with its time');
		pg_assert_contains('type="date" class="pg-input pg-input-sm flex-grow-1" name="site_fixed_value[5]" value=""', $html, 'a date without one');
	});
	data_site_figures_test_in(false, function () use ($table, $named) {
		$html = pg_data_site_access_pane($table, data_site_figures_test_columns(), $named, 'workspace_wtables.php?id=4', '');
		pg_assert_contains('id="ws_wt_site_check_2_max" value="6.5"', $html, 'a point on an English site');
	});
}

function test_data_site_a_fixed_value_is_read_by_its_column()
{
	$columns = data_site_figures_test_columns();

	data_site_figures_test_in(true, function () use ($columns) {
		$typed = array(1 => '0,05', 2 => '0,05', 3 => '1.250,50', 4 => '2027-01-05T09:30', 5 => 'now', 6 => '1,5');
		$read = pg_data_site_fixed_read($typed, $columns);

		pg_assert_same(array(1 => '0,05', 2 => '0.05', 3 => '125050', 4 => '2027-01-05 09:30', 5 => 'now', 6 => '1.5'), $read, 'machine form, a text as it is');
		pg_assert_same(array(), pg_data_site_fixed_cells_check($read, $columns), 'every column takes its value');
		pg_assert_same(array(2 => 'elapsed', 3 => 'abc', 5 => ''), pg_data_site_fixed_read(array(2 => 'elapsed', 3 => 'abc', 5 => ''), $columns), 'the seconds, a word and an empty value stay');
		pg_assert_same(array(99 => '0,05'), pg_data_site_fixed_read(array(99 => '0,05'), $columns), 'a column the table lacks');

		foreach (array(2 => '0.05', 3 => '125050', 4 => '2027-01-05 09:30', 6 => '1.5') as $id => $stored) {
			$box = pg_data_site_fixed_field($columns[(string) $id], $stored);
			pg_assert_same(array($id => $stored), pg_data_site_fixed_read(array($id => $box), $columns), 'round trip of ' . $box);
		}
	});
	data_site_figures_test_in(false, function () use ($columns) {
		pg_assert_same(array(2 => '1.5', 3 => '125050'), pg_data_site_fixed_read(array(2 => '1.500', 3 => '1,250.50'), $columns), 'an English site');
	});
}

// The tab posts figures as typed; the API gives them as they are stored.
function test_data_site_only_the_tabs_fixed_values_are_read_as_typed()
{
	$stored = pg_data_site_rules_read(null);

	pg_assert_true(!empty(pg_data_site_form_read(array(), $stored)['typed']), 'the tab');
	pg_assert_true(empty(pg_data_site_api_input(array('fixed' => array('3' => 1250)), $stored)['typed']), 'the API');
}

function test_data_rows_a_refusal_names_the_limit_as_the_cell_is_shown()
{
	$columns = data_site_figures_test_columns();
	$message = function ($id, $checks, $value) use ($columns) {
		$rules = pg_data_site_rules_read(json_encode(array('write' => array($id), 'checks' => array((string) $id => $checks))));

		return pg_data_rows_checks_refusal($rules, $columns, array((string) $id => $value))['message'] ?? '';
	};
	$above = function ($text) {
		return lang(array('string' => 'The value is above {var:1}.', 'vars' => array($text)));
	};
	$below = function ($text) {
		return lang(array('string' => 'The value is below {var:1}.', 'vars' => array($text)));
	};

	data_site_figures_test_in(true, function () use ($message, $above, $below) {
		pg_assert_same($above('6,5'), $message(2, array('max' => 6.5), 7), 'a decimal comma');
		pg_assert_same($above('0,00001'), $message(2, array('max' => 0.00001), 1), 'a very small limit in full');
		pg_assert_same($below('1.500'), $message(2, array('min' => 1500), 2), 'thousands');
		pg_assert_same($below('12,50 EUR'), $message(3, array('min' => 1250), 100), 'an amount, not its minor units');
	});
	data_site_figures_test_in(false, function () use ($message, $above, $below) {
		pg_assert_same($above('6.5'), $message(2, array('max' => 6.5), 7), 'a decimal point');
		pg_assert_same($below('1,500'), $message(2, array('min' => 1500), 2), 'thousands with a comma');
	});
}
