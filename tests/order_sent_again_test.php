<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a checkout sent once more after its order was placed: the receipt
 * is shown, not "There are no items" (pg_order_sent_again()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

function test_order_sent_again_the_placed_order_is_known_by_its_total()
{
	$order = array('status' => 'complete', 'total' => '1618');

	pg_assert_true(pg_order_sent_again($order, array('16.18', '')));
	pg_assert_true(pg_order_sent_again(array('status' => 'exported', 'total' => '1618'), array('16.18')));
	pg_assert_true(pg_order_sent_again($order, array('16.00', '16.18')), 'the total with the surcharge');
	pg_assert_true(pg_order_sent_again(array('status' => 'complete', 'total' => '0'), array('0')), 'a free order');
}

function test_order_sent_again_another_cart_or_no_order_is_not()
{
	$order = array('status' => 'complete', 'total' => '1618');

	pg_assert_same(false, pg_order_sent_again($order, array('20.00', '')));
	pg_assert_same(false, pg_order_sent_again($order, array('', null, array('16.18'))));
	pg_assert_same(false, pg_order_sent_again(array('status' => 'incomplete', 'total' => '1618'), array('16.18')));
	pg_assert_same(false, pg_order_sent_again(false, array('16.18')));
	pg_assert_same(false, pg_order_sent_again(null, array('16.18')));
}

function test_order_sent_again_is_asked_before_the_checkout()
{
	foreach (array('express_order', 'order_preview') as $screen) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen . '.php');
		$asked = strpos($source, "pg_order_sent_again_receipt('" . $screen . "')");

		pg_assert_true($asked !== false, $screen . ' asks');
		pg_assert_true($asked < strpos($source, 'submit_order(\'' . str_replace('_', ' ', $screen) . '\')'), $screen . ' asks first');
	}
}
