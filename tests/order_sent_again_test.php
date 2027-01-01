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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_sent_again.php');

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

// PayTR's message, or Stripe's, completes the order while its buyer is away.
function test_order_sent_again_paid_while_away_is_the_visits_order()
{
	$session = $_SESSION ?? null;
	$ask = function ($status, $mine) {
		$_SESSION = array('ecommerce' => array());
		$forgotten = array();
		$kept = pg_order_paid_while_away(array('id' => '42', 'status' => $status), array(
			'mine'   => function ($order_id) use ($mine) { return $mine && ($order_id === 42); },
			'forget' => function ($form) use (&$forgotten) { $forgotten[] = $form; },
		));

		return array($kept, $_SESSION['ecommerce']['completed_order_id'] ?? null, $forgotten);
	};

	pg_assert_same(array(true, 42, array('order_preview', 'express_order')), $ask('complete', true));
	pg_assert_same(array(true, 42, array('order_preview', 'express_order')), $ask('exported', true));
	pg_assert_same(array(false, null, array()), $ask('complete', false), 'an order somebody else paid');
	pg_assert_same(array(false, null, array()), $ask('cancelled', true));
	$_SESSION = $session;

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/init.php');
	$let_go = (int) strpos($source, "if (!\$order or \$order['status'] != 'incomplete') {");
	$kept = strpos($source, 'pg_order_paid_while_away($order);', $let_go);
	pg_assert_true(($let_go > 0) && ($kept !== false) && ($kept < strpos($source, "unset(\$_SESSION['ecommerce']['order_id']);", $let_go)), 'where init.php lets go of it');
}
