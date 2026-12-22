<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the currency an affiliate's commission is written in: a market
 * order's lines are priced in the currency it is charged in, while the
 * commissions and recurring commission profiles are listed, summed and paid
 * in the base currency (includes/fn/order_completion.php).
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

// A commission worked out on the order's lines, in base minor units: as it
// is for an order in the base currency, at the order's rate for another.
function test_order_commission_base_amount()
{
	pg_assert_same(350, pg_order_commission_base(350.0, array(), 'TRY'), 'an order from before the columns');
	pg_assert_same(350, pg_order_commission_base(350.0, array('charged_currency' => '', 'charged_rate' => '0'), 'TRY'), 'a base order');
	pg_assert_same(14000, pg_order_commission_base(350.0, array('charged_currency' => 'EUR', 'charged_rate' => '40.00000000'), 'TRY'), 'a EUR order: 3.50 EUR is 140.00 TRY');
	pg_assert_same(658, pg_order_commission_base(262.5, array('charged_currency' => 'USD', 'charged_rate' => '2.5'), 'TRY'), 'the commission rounded first, then converted');
	pg_assert_same(0, pg_order_commission_base(0, array('charged_currency' => 'EUR', 'charged_rate' => '40'), 'TRY'), 'no commission');
}

// Both rows the completion writes take the base figure: the pending
// commission and each recurring commission profile.
function test_order_commission_base_written()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$start = strpos($source, 'function pg_order_complete_commission(');
	pg_assert_true($start !== false, 'the writer is there');

	$end = strpos($source, "\n}\n", $start);
	$body = substr($source, $start, $end - $start);

	pg_assert_same(2, substr_count($body, 'pg_order_commission_base('), 'the commission and the profile amount are converted');
	pg_assert_true(strpos($body, 'pg_order_commission_base(') < strpos($body, 'INSERT INTO commissions'), 'converted before the commission is written');
	pg_assert_contains('charged_currency', $body, 'the order\'s charged currency is read');
}
