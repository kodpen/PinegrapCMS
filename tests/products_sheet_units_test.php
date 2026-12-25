<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The units of a products sheet: the export names the unit of weight,
 * length, width and height in the heading, the import reads the figure in
 * the unit its heading names, and a heading without one means the pounds
 * and inches it always meant. Includes the same headings in the Workspace's
 * bulk product drafts.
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
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');
require_once(PG_FUNCTIONS_DIR . '/export_products_f.php');

// A stored figure through the sheet of a site and back, as its column keeps it.
function products_sheet_units_round_trip($stored, $field, $metric)
{
	$unit = pg_measure_heading(pg_products_export_measure_heading($field, $metric))['unit'];

	return pg_products_import_decimal_cell($field, pg_measure_for_sheet($stored, $field, $metric), $unit);
}

// The heading row read as import_products.php reads it.
function products_sheet_units_read($headings, $labels = array())
{
	$read = pg_products_import_headings($headings, function ($heading) use ($labels) {
		$column = pg_products_import_fixed_column($heading);
		$slot = array_search(mb_strtolower($heading), array_map('mb_strtolower', $labels), true);

		return ($column !== false) ? $column : (($slot !== false) ? 'custom_field_' . $slot : false);
	});

	return pg_products_import_measures($headings, $read['column_names'], $labels);
}

function test_products_sheet_units_every_stored_figure_comes_back()
{
	$figures = array('0.0000', '0.0001', '0.0002', '0.0007', '1.0000', '2.7558', '13.1102', '999.9999', '12345.6789', '45359237.1234', '99999999.9998', '99999999.9999');

	// Every ten-thousandth at the small end, then a spread to a million.
	for ($step = 1; $step <= 3000; $step++) {
		$figures[] = number_format($step / 10000, 4, '.', '');
		$figures[] = number_format((($step * 7919) % 100000) + (($step * 104729) % 10000) / 10000, 4, '.', '');
	}

	foreach (array('weight', 'length') as $field) {
		foreach (array(true, false) as $metric) {
			$moved = array();

			foreach ($figures as $stored) {
				if (products_sheet_units_round_trip($stored, $field, $metric) !== $stored) {
					$moved[] = $stored;
				}
			}

			pg_assert_same(array(), $moved, $field . ($metric ? ' in metric' : ' in imperial'));
		}
	}
}

// The figure is the product screen's wherever that one comes back whole.
function test_products_sheet_units_writes_the_figure_the_screen_shows()
{
	pg_assert_same('1.25', pg_measure_for_sheet('2.7558', 'weight', true));
	pg_assert_same('33.3', pg_measure_for_sheet('13.1102', 'length', true));
	pg_assert_same('0', pg_measure_for_sheet('0.0000', 'weight', true));
	pg_assert_same('0.00005', pg_measure_for_sheet('0.0001', 'weight', true), 'a fifth place where four would move it');
	pg_assert_same('2.7558', pg_measure_for_sheet('2.7558', 'weight', false), 'imperial as stored');
	pg_assert_same('', pg_measure_for_sheet('', 'weight', true), 'none stays empty');
}

function test_products_sheet_units_heading_forms()
{
	foreach (array('Weight (kg)', 'weight(KG)', ' WEIGHT  ( kg ) ', 'Weight [kg]', 'weight_kg', 'Weight kg', 'weight-kg', 'Weight (kg.)') as $heading) {
		pg_assert_same(array('field' => 'weight', 'unit' => 'kg'), pg_measure_heading($heading), $heading);
		pg_assert_same('weight', pg_products_import_fixed_column($heading), $heading);
	}

	foreach (array('weight' => array('kg', 'g', 'lb', 'oz'), 'length' => array('cm', 'mm', 'in'), 'width' => array('cm', 'mm', 'in'), 'height' => array('cm', 'mm', 'in')) as $field => $units) {
		pg_assert_same(array('field' => $field, 'unit' => ''), pg_measure_heading(ucfirst($field)), $field . ' alone');

		foreach ($units as $unit) {
			pg_assert_same(array('field' => $field, 'unit' => $unit), pg_measure_heading(ucfirst($field) . ' (' . strtoupper($unit) . ')'), $field . ' ' . $unit);
		}
	}

	pg_assert_same(array('field' => 'weight', 'unit' => null), pg_measure_heading('Weight (stone)'), 'an unknown unit');
	pg_assert_same(array('field' => 'length', 'unit' => null), pg_measure_heading('Length (kg)'), 'a unit of the other kind');
	pg_assert_same(false, pg_products_import_fixed_column('Weight (stone)'));

	foreach (array('weight_class', 'primary_weight_points', 'Net Weight (kg)', 'price', '') as $heading) {
		pg_assert_same(null, pg_measure_heading($heading), $heading);
	}
}

function test_products_sheet_units_cells_are_read_in_the_named_unit()
{
	pg_assert_same('2.7558', pg_products_import_decimal_cell('weight', '1.25', 'kg'));
	pg_assert_same('2.7558', pg_products_import_decimal_cell('weight', '1,25', 'kg'), 'a decimal comma');
	pg_assert_same('2.7558', pg_products_import_decimal_cell('weight', '1.250,0', 'g'), 'grouped, as the bare figure is read');
	pg_assert_same('0.0022', pg_products_import_decimal_cell('weight', '1E-3', 'kg'), 'a spreadsheet exponent');
	pg_assert_same('0.5000', pg_products_import_decimal_cell('weight', '8', 'oz'));
	pg_assert_same('1.2500', pg_products_import_decimal_cell('weight', '1.25', 'lb'));
	pg_assert_same('13.1102', pg_products_import_decimal_cell('height', '333', 'mm'));
	pg_assert_same('1.2500', pg_products_import_decimal_cell('weight', '1.25'), 'a bare heading, as before');
	pg_assert_same('1.25', pg_pb_measure_for_screen(pg_products_import_decimal_cell('weight', '1.25', 'kg'), 'weight', true), 'the product screen');

	// The column's top is asked of the converted figure.
	$positions = array('weight' => 0);
	pg_assert_same('too_large', pg_products_import_row_decimals_problem(array('50000000'), $positions, array('weight' => 'kg')));
	pg_assert_same('', pg_products_import_row_decimals_problem(array('50000000'), $positions));
	pg_assert_same('', pg_products_import_row_decimals_problem(array('200000000'), $positions, array('weight' => 'g')));
	pg_assert_same('', pg_products_import_row_decimals_problem(array(''), $positions, array('weight' => 'kg')), 'an empty cell');
}

function test_products_sheet_units_heading_row()
{
	$read = products_sheet_units_read(array('name', 'Weight (kg)', 'length', 'sfc_weight (stone)'));
	pg_assert_same(array('weight' => 'kg', 'length' => ''), $read['units']);
	pg_assert_same('', $read['problem']);

	pg_assert_contains('Weight (stone)', products_sheet_units_read(array('name', 'Weight (stone)'))['problem'], 'an unknown unit is refused');

	$twice = products_sheet_units_read(array('name', 'Weight', 'Weight (kg)'))['problem'];
	pg_assert_contains('Weight, Weight (kg)', $twice, 'two columns of one measure are refused');
	pg_assert_same(array(), products_sheet_units_read(array('name', 'price'))['units'], 'no measure');
}

// A custom field labelled like a heading with a unit: an older export holds
// it beside the bare column, and both are read as they were.
function test_products_sheet_units_custom_field_label()
{
	$labels = array(1 => 'Fabric', 2 => 'Length (cm)', 3 => 'Weight (stone)');

	$read = products_sheet_units_read(array('name', 'length', 'Length (cm)', 'Weight (stone)'), $labels);
	pg_assert_same('', $read['problem']);
	pg_assert_same(array('name', 'length', 'custom_field_2', 'custom_field_3'), $read['column_names']);
	pg_assert_same(array('length' => ''), $read['units']);

	pg_assert_same('custom_field_2', pg_products_export_custom_heading('Length (cm)', 2), 'a new export moves the label aside');
	pg_assert_same('Weight (stone)', pg_products_export_custom_heading('Weight (stone)', 3));
}

function test_products_sheet_units_screen_says_the_units()
{
	$convert = 'pg_products_import_fixed_column';
	$named = pg_products_import_units_html(array('' => array('name', 'Weight (kg)', 'Length (cm)')), $convert, array(), true);
	pg_assert_contains('kg', $named);
	pg_assert_true(strpos($named, 'Read as') === false, 'nothing to change');

	$bare = pg_products_import_units_html(array('' => array('name', 'weight', 'width')), $convert, array(), true);
	pg_assert_contains(h(lang(array('string' => 'Read as pounds. Name the unit in the heading, as in {var:1}, to change it.', 'vars' => array('Weight (kg)')))), $bare);
	pg_assert_contains('Width (cm)', $bare);

	$imperial = pg_products_import_units_html(array('' => array('name', 'weight')), $convert, array(), false);
	pg_assert_contains('lb', $imperial);
	pg_assert_true(strpos($imperial, 'Weight (kg)') === false, 'an imperial site is told no more');

	$refused = pg_products_import_units_html(array('' => array('name', 'Weight (<b>)')), $convert, array(), true);
	pg_assert_contains('theme-danger', $refused);
	pg_assert_contains('Weight (&lt;b&gt;)', $refused, 'escaped');

	pg_assert_same('', pg_products_import_units_html(array('' => array('name', 'price')), $convert, array(), true), 'no measure, no line');

	$sheets = pg_products_import_units_html(array('Old' => array('name', 'weight'), 'New' => array('name', 'Weight (kg)')), $convert, array(), true);
	pg_assert_contains('Old', $sheets, 'each sheet by its name');
	pg_assert_contains('New', $sheets);
}

// functions.php does not load the module that reads the heading rows.
function test_products_sheet_units_answer_loads_its_reader()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_products_f.php');
	$load = strpos($source, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');");
	$call = strpos($source, 'foreach (pg_contact_import_headings(');

	pg_assert_true(($load !== false) && ($call !== false) && ($load < $call));
}

// The import asks before it writes and gives every reader of a cell its unit.
function test_products_sheet_units_import_uses_them()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_products.php');
	$refused = strpos($source, "if (\$measures['problem'] !== '') {");
	$loop = strpos($source, 'while ($row = pg_products_import_read_row(');

	pg_assert_true(($refused !== false) && ($refused < $loop), 'refused before the first row');
	pg_assert_same(2, substr_count($source, "pg_products_import_decimal_cell(\$column_name, \$column_value, \$measure_units[\$column_name] ?? '')"), 'update and insert');
	pg_assert_contains('pg_products_import_row_decimals_problem($row, $decimal_positions, $measure_units)', $source);
}

function test_products_sheet_units_bulk_drafts_read_the_heading()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_sources.php');

	foreach (array('Weight (kg)' => '1.25 kg', 'weight_g' => '1.25 g', 'Ağırlık (kg)' => '1.25 kg', 'Weight (lb)' => '1.25 lb') as $heading => $expected) {
		$laid = ws_bulk_table_rows(array(array('name', $heading), array('K-1', '1.25')));
		pg_assert_same($expected, $laid['rows'][0]['weight'] ?? null, $heading);
	}

	$laid = ws_bulk_table_rows(array(array('name', 'Weight (stone)'), array('K-1', '1.25')));
	pg_assert_false($laid['ok'], 'an unknown unit is refused');
	pg_assert_contains('Weight (stone)', $laid['error']);

	$laid = ws_bulk_table_rows(array(array('Weight (10 kg)', '99'), array('Bench', '250')));
	pg_assert_same(2, count($laid['rows']), 'a list without a header may start with such a name');
}
