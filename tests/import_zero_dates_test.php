<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A date cell of zeros only in an imported file (0, 0000-00-00 00:00:00,
 * 00/00/0000) means no date, as an empty cell does (pg_date_input_zero()),
 * in every import whose date may be left empty; anything else that is no
 * date is still refused, and 0 in another column stays a number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/collection.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/woocommerce.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

function import_zero_dates_test_zeros()
{
	return array('0', '00000000', '0000-00-00', '0000-00-00 00:00:00', '0000-00-00T00:00:00Z', '0000-00-00 00:00:00.000', '0000/00/00',
		'00/00/0000', '00.00.0000', '0.0.0000', '00-00-0000', '00/00/0000 00:00', '00.00.00', '00:00:00', ' 0 ',
		'00.00.0000 00.00', '00.00.0000 00.00.00', '00/00/0000 0.00', '0000-00-00 00.00.00');
}

function import_zero_dates_test_others()
{
	return array('soon', '-', '0.00', '0,00', '-0', '0 TL', '1', '10', '46387', '00/01/0000', '0000-00-00 12:00:00', '0000-00-00 00:00:01',
		'0000-00-00 soon', '00/00.0000', '31/12/26', '2000-00-00', '0000-00-00-00', "0\n1", '12:00',
		'00.00', '0000-00-00 0', '00.00.0000 12.00', '00.00.0000 00.00.01', '00.00.0000 00.00.00.00', '00/00/0000 000000', '31.12.2026 00.00');
}

function test_import_zero_dates_function()
{
	foreach (import_zero_dates_test_zeros() as $cell) {
		pg_assert_same(true, pg_date_input_zero($cell), '"' . $cell . '" is zeros only');
	}

	foreach (array_merge(import_zero_dates_test_others(), array('', ' ', '2026-12-31', '10.10.2000', null, array('0'))) as $cell) {
		pg_assert_same(false, pg_date_input_zero($cell), json_encode($cell) . ' is not');
	}
}

function test_import_zero_dates_key_code()
{
	foreach (array('day_month', 'month_day') as $order) {
		foreach (import_zero_dates_test_zeros() as $cell) {
			pg_assert_same('0000-00-00', pg_key_code_import_date($cell, $order), $cell . ' never expires');
		}

		foreach (array_merge(import_zero_dates_test_others(), array('31.12.2026 00:00')) as $cell) {
			pg_assert_same(false, pg_key_code_import_date($cell, $order), json_encode($cell) . ' is refused');
		}
	}

	$read = pg_key_code_import_row(array('ABC', '0', '0'), array(0 => 'code', 1 => 'expiration_date', 2 => 'notes'), 'day_month');
	pg_assert_same(array('values' => array('code' => 'ABC', 'expiration_date' => '0000-00-00', 'notes' => '0'), 'error' => ''), $read, 'the row is kept');
}

function test_import_zero_dates_submitted_form()
{
	foreach (array('date', 'date and time') as $type) {
		foreach (import_zero_dates_test_zeros() as $cell) {
			pg_assert_same('', pg_submitted_form_import_value($cell, $type), $type . ': ' . $cell);
		}

		foreach (import_zero_dates_test_others() as $cell) {
			pg_assert_same(null, pg_submitted_form_import_value($cell, $type), $type . ': ' . json_encode($cell));
		}
	}

	pg_assert_same('0', pg_submitted_form_import_value('0', 'text box'), 'a text keeps its 0');
	pg_assert_same('00:00', pg_submitted_form_import_value('00:00:00', 'time'), 'midnight is a time');
}

// A second file clears a stored date with zeros only where an empty cell does.
function test_import_zero_dates_record()
{
	$field = array('id' => 1, 'name' => 'f', 'label' => 'F', 'type' => 'date', 'wysiwyg' => 0, 'multiple' => 0, 'kind' => '', 'options' => array());

	foreach (array('0', '0000-00-00 00:00:00') as $cell) {
		pg_assert_same('same', pg_record_import_cell($cell, $field, array('2026-12-31'), false)['state'], $cell . ' leaves the date alone');
		pg_assert_same(array('state' => 'new', 'values' => array(''), 'reason' => ''), pg_record_import_cell($cell, $field, array('2026-12-31'), true), $cell . ' clears it');
		pg_assert_same('same', pg_record_import_cell($cell, $field, array(), true)['state'], $cell . ' and no date are the same');
	}

	pg_assert_same('refused', pg_record_import_cell('soon', $field, array('2026-12-31'), true)['state'], 'a text is refused');
	pg_assert_same(array('0'), pg_record_import_cell('0', array('type' => 'text box') + $field, array('5'), false)['values'], 'a text field takes 0');
}

function test_import_zero_dates_collection()
{
	foreach (array('date', 'date and time') as $type) {
		$field = array('id' => 1, 'name' => 'f', 'type' => $type, 'wysiwyg' => 0, 'multiple' => 0, 'kind' => '', 'options' => null);

		foreach (import_zero_dates_test_zeros() as $cell) {
			pg_assert_same(array('rows' => array(), 'notes' => array()), pg_import_record_column_rows($cell, $field, array()), $type . ': ' . $cell);
		}

		pg_assert_same(1, count(pg_import_record_column_rows('soon', $field, array())['notes']), $type . ': a text is named');
	}

	pg_assert_same(0, pg_import_collection_time('0000-00-00 00:00:00'), 'no time');
	pg_assert_same('', pg_import_collection_date('0000-00-00'), 'no day');
}

function test_import_zero_dates_woocommerce_sale()
{
	$row = array('regular price' => '20.00', 'sale price' => '15.00', 'date sale price starts' => '0000-00-00', 'date sale price ends' => '0000-00-00 00:00:00');

	pg_assert_same(1500, pg_import_woocommerce_money($row, '2026-12-04')['price'], 'a sale without an end');
}

function test_import_zero_dates_data_table()
{
	foreach (array(array(), array('time' => true)) as $options) {
		foreach (import_zero_dates_test_zeros() as $cell) {
			pg_assert_same(null, ws_wtable_import_cell(array('type' => 'date', 'options' => $options), $cell), $cell);
		}

		pg_assert_same('soon', ws_wtable_import_cell(array('type' => 'date', 'options' => $options), 'soon'), 'a text is handed over for the store to refuse');
	}

	pg_assert_same('0', ws_wtable_import_cell(array('type' => 'number', 'options' => array()), '0'), 'a number stays 0');
	pg_assert_same('number', ws_wtable_import_guess(array('0', '0'))['type'], 'a column of zeros is numbers');
}
