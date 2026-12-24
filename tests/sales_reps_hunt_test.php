<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what sales reps on the road meet: a counter sale whose answer was
 * lost on a weak line is shown as the completed sale it is
 * (includes/local_sale.php, add_order.php, assets/js/add_order.js).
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
require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');
require_once(__DIR__ . '/add_order_cash_test.php');

// The sale was written, its answer never arrived. The screen asked for the
// cart again, drew an empty one and said "check it and try again": the order
// was then written a second time.
function test_sales_reps_a_completed_sale_is_told_again()
{
	$session = $_SESSION ?? null;
	$result = array('order_id' => 12, 'order_number' => 1002);

	$_SESSION = array('ecommerce' => array('local_sale_finished' => array('cart_id' => 12, 'result' => $result)));
	pg_assert_same($result, local_sale_finished(12), 'the screen that still shows the completed cart hears of the sale');
	pg_assert_same(null, local_sale_finished(11), 'another cart does not');
	pg_assert_same(null, local_sale_finished(0), 'nor does a screen without a cart');

	$answer = local_sale_complete(array('id' => 7), array('cart_id' => 12, 'pay_method' => 'later'));
	pg_assert_same(true, $answer['ok'], 'pressed again, the sale is not refused as an empty cart');
	pg_assert_same($result, $answer['result'], 'it answers the sale already written');

	pg_assert_contains('(local_sale_order_id() > 0)', pg_test_function_source('local_sale_finished'), 'a cart begun since goes first');

	$_SESSION = array();
	pg_assert_same(null, local_sale_finished(12), 'a session that completed nothing');

	$_SESSION = $session;

	$source = pg_test_function_source('local_sale_complete');
	pg_assert_contains("['local_sale_finished'] = array('cart_id' =>", $source, 'each completed sale is kept');

	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_order.php');
	pg_assert_contains("local_sale_finished(is_scalar(\$_GET['cart_id'] ?? null) ? (int) \$_GET['cart_id'] : 0)", $page, 'the reloaded screen is told');
	pg_assert_contains("'cart_id' => (int) (\$_POST['cart_id'] ?? 0),", $page, 'and so is a second press');
}

// The script names the cart it shows, and takes back "try again" where the
// sale is shown.
function test_sales_reps_the_screen_asks_with_its_cart()
{
	$run = add_order_cash_test_run(array('refresh'), '(function () {
		var log = [];
		global.state = { cartId: 12 };
		global.getJson = function (params) { log.push(params); return { then: function (f) { f({}); return { catch: function () {} }; } }; };
		global.apply = function () { log.push("apply"); state.cartId = 0; };
		refresh();
		return log;
	})()');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		array('request' => 'state', 'cart_id' => 12), 'apply',
	), $run, 'the cart asked about is the one on the screen');
	pg_assert_contains("productError('');", add_order_cash_test_function('showDone'), 'a sale shown leaves no "try again" above it');
}
