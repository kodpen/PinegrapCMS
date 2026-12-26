<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for erp_fx_rate_typed_ok(): an exchange rate typed in an ERP form is
 * one number with one decimal separator, never a run of separators or a
 * percent, and every ERP form that reads a typed rate asks it first.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');

function test_erp_fx_rate_typed_ok_takes_one_number()
{
	$taken = array('', '   ', '36', '36,5123', '36.5123', ' 1 036,50 ', "1\u{00A0}036,50", '1.036,50', '1,036.50', '0,00006130', '0');

	foreach ($taken as $value) {
		pg_assert_true(erp_fx_rate_typed_ok($value), 'a rate reads: ' . $value);
	}

	pg_assert_true(erp_fx_rate_typed_ok(36.5), 'a float rate reads');
	pg_assert_true(erp_fx_rate_typed_ok(36), 'an integer rate reads');
}

function test_erp_fx_rate_typed_ok_refuses_what_is_not_one_number()
{
	$refused = array('1,5,0', '1.2.3', '12%', '%12', '1e3', '-35', 'abc', '3O,5', '36,', ',5', '1.036.50', '1,036,50', '1.0,5', '12,3456.7');

	foreach ($refused as $value) {
		pg_assert_true(!erp_fx_rate_typed_ok($value), 'a rate is refused: ' . $value);
	}

	pg_assert_true(!erp_fx_rate_typed_ok(-1.5), 'a negative float is refused');
	pg_assert_true(!erp_fx_rate_typed_ok(array('36')), 'an array is refused');
	pg_assert_true(!erp_fx_rate_typed_ok(null), 'null is refused');
}

function test_erp_rate_forms_check_the_typed_rate_before_reading_it()
{
	$forms = array(
		'add_erp_expense.php' => "erp_fx_rate_in(\$liveform->get_field_value('exchange_rate'))",
		'add_erp_receipt.php' => "erp_fx_rate_in(\$liveform->get_field_value('exchange_rate'))",
		'includes/erp/invoice_form.php' => "erp_fx_rate_in(\$liveform->get_field_value('exchange_rate'))",
	);

	foreach ($forms as $file => $reader) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$check = strpos($source, "erp_fx_rate_typed_ok(\$liveform->get_field_value('exchange_rate'))");
		$read = strpos($source, $reader);

		pg_assert_true($check !== false, $file . ' checks the typed exchange rate');
		pg_assert_true(($check !== false) && ($read !== false) && ($check < $read), $file . ' checks the rate before reading it');
	}
}

function test_erp_recorded_rate_hints_follow_the_panel_language()
{
	// A hint is read, not typed back: erp_fx_rate_text() writes the decimal
	// separator of the panel language, erp_fx_rate_out() a form field's point.
	foreach (array('add_erp_receipt.php', 'includes/erp/invoice_form.php', 'includes/fn/erp_openings.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains("erp_fx_rate_text(\$known['rate'])", $source, $file);
		pg_assert_false(strpos($source, "erp_fx_rate_out(\$known['rate'])") !== false, $file . ': no recorded rate with a point');
	}
}
