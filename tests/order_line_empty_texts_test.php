<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an order prints for a line with an empty text: a recurring
 * product without a Payment Period wrote "Undefined array key" warnings in
 * the Order Preview and the receipts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function order_line_empty_texts_source($file)
{
	return file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// Every layout adds a recurring line through the one function that starts a
// period the list does not hold.
function test_order_screens_add_a_payment_period_through_one_function()
{
	foreach (array('get_order_preview.php' => 2, 'get_order_receipt.php' => 2, 'get_order_receipt_in_plain_text.php' => 1) as $file => $count) {
		$source = order_line_empty_texts_source($file);

		pg_assert_same($count, substr_count($source, '$payment_periods = pg_order_view_period_add($payment_periods, '), $file);
		pg_assert_same(0, preg_match('/\$payment_periods\[.+\]\[\'(subtotal|tax)\'\] \+=/', $source), $file . ' adds to no missing sum');
	}
}

function test_order_view_period_add_starts_an_empty_period()
{
	$periods = array('Monthly' => array('exists' => false, 'subtotal' => 0, 'tax' => 0));
	$periods = pg_order_view_period_add($periods, '', 25, 5);
	$periods = pg_order_view_period_add($periods, null, 10, 2);

	pg_assert_same(true, $periods['']['exists']);
	pg_assert_same(35, $periods['']['subtotal']);
	pg_assert_same(7, $periods['']['tax']);
	pg_assert_same(false, $periods['Monthly']['exists']);
}
