<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order view widget's grand total read in another currency
 * than the one charged (includes/fn/order_currency.php,
 * includes/fn/widgets.php): the amount charged stands beside the converted
 * one, as on the classic order page and its receipts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_view_total_names_the_amount_charged()
{
	pg_assert_same('£125.80 GBP (€142.96)', pg_order_total_with_charged('£125.80 GBP', '€142.96', true), 'converted');
	pg_assert_same('€142.96', pg_order_total_with_charged('€142.96', '€142.96', false), 'read in the currency charged');
}

function test_order_view_widget_prints_its_total_with_the_amount_charged()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/widgets.php');
	$start = strpos($source, 'function _render_system_widget_order_view(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_same(1, preg_match('/\'__order_total\'\s*=> pg_order_total_with_charged\(/', $body), 'the token');
	pg_assert_true(strpos($body, '!$order_own_currency && pg_order_display_converts()') !== false, 'only where the amounts are converted');
}
