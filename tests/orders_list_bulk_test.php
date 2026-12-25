<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the orders list's bulk actions and exports
 * (includes/fn/order_list.php, edit_orders.php, view_orders.php): the Paraşüt
 * export takes only completed orders and a VAT rate from 0 to 100, sends the
 * zip and stops, removing only its own folder; Cancel Selected skips open
 * carts; the CSV exports leave an empty date and a missing card number empty;
 * the Country filter matches the name the panel shows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function orders_list_bulk_case($action, $next)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_orders.php');
	$start = strpos($source, "case '" . $action . "':");
	pg_assert_true($start !== false, $action . ' case exists');
	$end = strpos($source, "case '" . $next . "':", $start);
	pg_assert_true($end !== false, 'next case found');
	return substr($source, $start, $end - $start);
}

function test_orders_list_parasut_exportable_status()
{
	pg_assert_true(pg_order_parasut_exportable('complete'), 'complete');
	pg_assert_true(pg_order_parasut_exportable('exported'), 'exported');
	pg_assert_true(!pg_order_parasut_exportable('cancelled'), 'cancelled refused');
	pg_assert_true(!pg_order_parasut_exportable('incomplete'), 'incomplete refused');
	pg_assert_true(!pg_order_parasut_exportable(null), 'no row refused');
}

function test_orders_list_parasut_tax_rate_bounds()
{
	pg_assert_same(0.0, pg_order_parasut_tax_rate(''), 'empty is 0');
	pg_assert_same(20.0, pg_order_parasut_tax_rate('20'), '20');
	pg_assert_same(0.0, pg_order_parasut_tax_rate('0'), '0');
	pg_assert_same(100.0, pg_order_parasut_tax_rate('100'), '100');
	pg_assert_same(8.5, pg_order_parasut_tax_rate('8,5'), 'decimal comma');
	pg_assert_same(null, pg_order_parasut_tax_rate('-20'), 'negative refused');
	pg_assert_same(null, pg_order_parasut_tax_rate('150'), 'over 100 refused');
	pg_assert_same(null, pg_order_parasut_tax_rate('abc'), 'text refused');
}

// A row the status filter did not read is skipped, the rate is checked
// before any file is written, and only written orders are marked.
function test_orders_list_parasut_export_skips_and_checks()
{
	$block = orders_list_bulk_case('export_orders_for_parasut', 'remove_card_data');
	pg_assert_contains('pg_order_parasut_tax_rate(', $block, 'the rate is checked');
	pg_assert_contains("pg_order_parasut_exportable(\$row['status'] ?? null)", $block, 'an unread order is skipped');
	pg_assert_contains('$parasut_skipped++', $block, 'skipped orders are counted');
	pg_assert_true(
		strpos($block, 'pg_order_parasut_tax_rate(') < strpos($block, 'pg_xlsx_write_layout('),
		'the rate is checked before the workbooks are built'
	);
}

// The zip is the whole answer: notice and log first, only this export's
// folder removed, then exit before the redirect.
function test_orders_list_parasut_export_ends_with_the_zip()
{
	$block = orders_list_bulk_case('export_orders_for_parasut', 'remove_card_data');
	pg_assert_true(strpos($block, '$dir = $temps_location;') === false, 'the whole temps folder is not removed');
	pg_assert_true(strpos($block, 'rmdir($temps_location . $temp_folder_name)') !== false, 'its own folder is removed');
	$stream = strpos($block, 'fread($handle');
	pg_assert_true(strpos($block, 'add_notice(') < $stream, 'the notice is written before the zip is sent');
	pg_assert_true(strpos($block, 'log_activity(') < $stream, 'the log is written before the zip is sent');
	pg_assert_true(strpos($block, 'exit;', $stream) !== false, 'the script stops after the zip');
}

function test_orders_list_bulk_cancel_skips_incomplete()
{
	$block = orders_list_bulk_case('cancel', 'mark_shipped');
	pg_assert_contains("=== 'incomplete'", $block, 'an open cart is not cancelled');
	pg_assert_contains('were never completed and skipped', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_bulk.php'), 'the skip is said');
	pg_assert_contains("pg_order_bulk_left_texts('cancel'", $block);
	pg_assert_true(
		strpos($block, "=== 'incomplete'") < strpos($block, 'process_order_cancellation('),
		'checked before the cancellation'
	);
}

function test_orders_list_export_cells()
{
	pg_assert_same('', pg_order_export_card_cell(''), 'no card number, empty cell');
	pg_assert_same('#************1111', pg_order_export_card_cell('************1111'), 'a number keeps the #');
	pg_assert_same('', pg_order_export_date_cell('0000-00-00'), 'empty date');
	pg_assert_same('', pg_order_export_date_cell(''), 'blank date');
	pg_assert_same(prepare_form_data_for_output('2026-11-02', 'date'), pg_order_export_date_cell('2026-11-02'), 'a date is formatted');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');
	pg_assert_true(strpos($source, '"#\' . $card_number') === false, 'no bare # before the card number');
	pg_assert_true(preg_match("/prepare_form_data_for_output\\(\\$\\w+\\['(arrival|ship|delivery)_date'\\], 'date'\\)/", $source) === 0, 'recipient dates go through the empty-date cell');
}

function test_orders_list_country_codes_by_label()
{
	$labels = array('TR' => 'Türkiye', 'DE' => 'Almanya', 'TM' => 'Türkmenistan', 'IT' => 'İtalya');
	pg_assert_same(array('TR'), pg_order_country_codes_by_label('Türkiye', $labels), 'shown name');
	pg_assert_same(array('TR'), pg_order_country_codes_by_label('TÜRKİYE', $labels), 'upper case with dotted I');
	pg_assert_same(array('TR', 'TM'), pg_order_country_codes_by_label('türk', $labels), 'part of a name');
	pg_assert_same(array('IT'), pg_order_country_codes_by_label('ital', $labels), 'dotted capital I folds');
	pg_assert_same(array(), pg_order_country_codes_by_label('  ', $labels), 'empty term');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
	pg_assert_contains("pg_order_country_filter_sql('orders.billing_country'", $source, 'billing filter');
	pg_assert_contains("pg_order_country_filter_sql('ship_tos.country'", $source, 'shipping filter');
}

// Stored country text => ISO code by the shipped names alone, as
// pg_sales_map_country_code() resolves a name with no countries table.
function pg_test_order_country_resolve($text)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

	$countries = pg_sales_map_iso_countries();
	$upper = strtoupper(trim((string) $text));

	if (isset($countries[$upper])) {
		return $upper;
	}

	foreach ($countries as $code => $name) {
		if (strtoupper($name) === $upper) {
			return $code;
		}
	}

	return '';
}

// A sales map link opens one country exactly: Niger's values never take
// Nigeria's, for every country whose name is part of another's.
function test_orders_list_country_exact_match()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

	$resolve = 'pg_test_order_country_resolve';
	$stored = array('NE', 'Niger', 'NG', 'Nigeria', 'niger', '');

	pg_assert_same(array('NE', 'Niger', 'niger'), pg_order_country_spellings('NE', $stored, $resolve), 'Niger without Nigeria');
	pg_assert_same(array('NG', 'Nigeria'), pg_order_country_spellings('ng', $stored, $resolve), 'Nigeria alone');

	pg_assert_same('NE', pg_order_country_exact_code('NE', 'Niger', $resolve), 'the link keeps its country');
	pg_assert_same('NE', pg_order_country_exact_code('ne', ' niger ', $resolve), 'the same name in other case');
	pg_assert_same('', pg_order_country_exact_code('NE', 'Nige', $resolve), 'an edited field is free text again');
	pg_assert_same('', pg_order_country_exact_code('NE', '', $resolve), 'a cleared field drops it');
	pg_assert_same('', pg_order_country_exact_code('', 'Niger', $resolve), 'no code, no exact country');

	$countries = pg_sales_map_iso_countries();
	$pairs = 0;

	foreach ($countries as $code => $name) {
		foreach ($countries as $other_code => $other_name) {
			if (($code === $other_code) || (stripos($other_name, $name) === false)) {
				continue;
			}

			$pairs++;
			$spellings = pg_order_country_spellings($code, array($name, $other_name, $other_code), $resolve);

			pg_assert_same(array($code, $name), $spellings, $name . ' without ' . $other_name);
			pg_assert_same($code, pg_order_country_exact_code($code, $name, $resolve), $name . ' stays exact');
		}
	}

	pg_assert_true($pairs >= 8, 'the names inside others are checked (Niger, Guinea, Dominica, Oman, Mali, Sudan, Congo)');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
	pg_assert_contains("pg_order_billing_country_exact_sql(", $source, 'the list uses the exact filter');
}

// An order with no country whose state is a province of a country with a
// region map is that country's on the Sales map (pg_sales_map_country_code()),
// so the country's exact link lists it too: by its state, never every order
// without a country.
function test_orders_list_country_exact_takes_orders_without_a_country()
{
	$resolve = function ($country, $state = '') {
		if (trim((string) $country) === '') {
			return in_array((string) $state, array('Istanbul', 'Ankara'), true) ? 'TR' : '';
		}

		return pg_test_order_country_resolve($country);
	};

	pg_assert_same(array('Istanbul', 'Ankara'), pg_order_country_empty_states('tr', array('Istanbul', 'Berlin', '', 'Ankara'), $resolve), 'the provinces of that country');
	pg_assert_same(array(), pg_order_country_empty_states('DE', array('Istanbul', 'Berlin'), $resolve), 'none for a country without them');

	pg_assert_same(" AND (orders.billing_country IN ('TR', 'Turkey'))", pg_order_billing_country_exact_where(array('TR', 'Turkey'), array()));
	pg_assert_same(" AND ((orders.billing_country IN ('TR')) OR ((orders.billing_country = '') AND (orders.billing_state IN ('Istanbul', 'O\\'Hare'))))", pg_order_billing_country_exact_where(array('TR'), array('Istanbul', "O'Hare")));
}

// A full disk while the files are written: every order was marked as exported
// before there was a file, and the answer was a 200 with a cut or missing zip.
function test_orders_list_parasut_export_needs_its_file()
{
	$block = orders_list_bulk_case('export_orders_for_parasut', 'remove_card_data');
	$failed = strpos($block, 'if (!$parasut_written) {');
	pg_assert_true($failed !== false, 'the written files are checked');
	pg_assert_true($failed > strpos($block, '@$zip->close()'), 'once the archive is closed');
	pg_assert_true($failed < strpos($block, 'SET parasut_exported = 1'), 'and before an order is marked');
	pg_assert_true($failed < strpos($block, "header('Content-Description"), 'and before anything is sent');
}
