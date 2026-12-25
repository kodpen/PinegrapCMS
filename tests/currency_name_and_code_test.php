<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Currency row of the order and visitor screens and the currency group
 * of the order and visitor reports: "Euro (EUR)" in the panel language, and
 * the bare code for a currency the store does not list (a marketplace
 * order charged in USD on a store without USD, or a currency deleted after
 * the order). Before, the missing row was read as an array: a PHP warning
 * and the row read " (USD)"; a listed name was printed untranslated.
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

function test_currency_name_and_code_names_a_listed_currency()
{
	pg_assert_same(pg_currency_label('Euro') . ' (EUR)', pg_currency_name_and_code('Euro', 'EUR'), 'the name in the panel language');
	pg_assert_same('Bitcoin (XBT)', pg_currency_name_and_code('Bitcoin', 'XBT'), 'an owner-written name as written');
}

function test_currency_name_and_code_gives_the_code_of_an_unlisted_currency()
{
	pg_assert_same('USD', pg_currency_name_and_code(null, 'USD'), 'no currency row');
	pg_assert_same('USD', pg_currency_name_and_code('', 'USD'));
	pg_assert_same('USD', pg_currency_name_and_code('  ', 'USD'));
}

function test_currency_name_and_code_is_empty_without_a_code()
{
	pg_assert_same('', pg_currency_name_and_code('Euro', ''));
	pg_assert_same('', pg_currency_name_and_code(null, null));
}

// The lookup never reads a missing row as an array.
function test_currency_name_from_code_reads_one_value()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	$start = strpos($source, 'function get_currency_name_from_code(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_contains("is_array(\$row) ? (string) \$row['name'] : ''", $body, 'no array read of a row that may be missing');
	pg_assert_true(strpos($body, 'output_error(') === false, 'a missing row is no error');
}

// Every screen that names an order's or a visitor's currency goes through
// the helper.
function test_currency_rows_use_name_and_code()
{
	foreach (array('view_order.php', 'print_order.php', 'view_visitor.php', 'view_order_report.php', 'view_visitor_report.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		// The Order Report names its groups in the module it shares with the API.
		$names = ($file === 'view_order_report.php') ? (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_report.php') : $source;

		pg_assert_contains('pg_currency_name_and_code(get_currency_name_from_code(', $names, $file);
		pg_assert_true(strpos($source, "get_currency_name_from_code(\$currency_code) . ' ('") === false, $file . ' builds no row of its own');
		pg_assert_true(strpos($source, "get_currency_name_from_code(\$summarize_by_name) . ' ('") === false, $file . ' builds no group of its own');
	}

	pg_assert_contains('pg_order_report_level_name(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order_report.php'));
}
