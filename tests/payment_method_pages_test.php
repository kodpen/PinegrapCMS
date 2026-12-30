<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a payment service's page of Connections says of checkout
 * (includes/fn/payment_method_pages.php): a method switched on is called
 * offered only when a checkout page draws it. A page's own layout draws the
 * payment drivers' methods only when its code asks for them; the starter
 * site's checkout layouts do not, and PayTR's page said it was offered.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_method_pages.php');

function test_payment_method_pages_layout_draws_a_driver()
{
	pg_assert_true(pg_layout_draws_payment_method('<?php foreach ($payment_driver_methods as $method => $label): ?><?php endforeach ?>', 'PayTR'));
	pg_assert_true(pg_layout_draws_payment_method('<input type="radio" name="payment_method" value="PayTR">', 'PayTR'), 'its radio written by hand');
	pg_assert_true(pg_layout_draws_payment_method('<?php print \'<input type="radio" value="PayTR">\'; ?>', 'PayTR'), 'printed by PHP');

	pg_assert_false(pg_layout_draws_payment_method('<input type="radio" value="Offline Payment">', 'PayTR'));
	pg_assert_false(pg_layout_draws_payment_method('<?php // $payment_driver_methods, value="PayTR" ?>', 'PayTR'), 'a comment draws nothing');
	pg_assert_false(pg_layout_draws_payment_method('<?php if ($paypal_express_checkout): ?><?php endif ?>', 'PayPal Checkout'), 'the other PayPal');
	pg_assert_true(pg_layout_draws_payment_method('<?php if ($paypal_express_checkout): ?><?php endif ?>', 'PayPal Express Checkout'));
	pg_assert_true(pg_layout_draws_payment_method('<?php if ($pay_with_iyzico): ?><?php endif ?>', 'Pay With Iyzico'));
	pg_assert_false(pg_layout_draws_payment_method('<?php foreach ($payment_driver_methods as $method => $label): ?><?php endforeach ?>', 'Pay With Iyzico'), 'no driver of the list');
}

// The templates a generated layout is made of draw all of them.
function test_payment_method_pages_generated_layouts_draw_all()
{
	foreach (array('express_order', 'order_preview') as $template) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . $template . '.php');

		foreach (array('PayTR', 'PayPal Checkout', 'PayPal Express Checkout', 'Pay With Iyzico', 'Givex') as $method) {
			pg_assert_true(pg_layout_draws_payment_method($code, $method), $template . ': ' . $method);
		}
	}
}

function test_payment_method_pages_use_line()
{
	$none = array('drawn' => array(), 'left_out' => array());

	pg_assert_contains('switched off', pg_payment_method_use_line(false, true, $none, 'PayTR'));
	pg_assert_contains('keys are not complete', pg_payment_method_use_line(true, false, $none, 'PayTR'));
	pg_assert_contains('no checkout page', pg_payment_method_use_line(true, true, $none, 'PayTR'));
	pg_assert_same('It is offered at checkout.', pg_payment_method_use_line(true, true, array('drawn' => array('checkout'), 'left_out' => array()), 'PayTR'));

	$some = pg_payment_method_use_line(true, true, array('drawn' => array('checkout'), 'left_out' => array('quote', 'donation')), 'PayTR');
	pg_assert_contains('but not on these pages', $some);
	pg_assert_contains('quote, donation', $some);

	$hidden = pg_payment_method_use_line(true, true, array('drawn' => array(), 'left_out' => array('checkout')), 'PayTR');
	pg_assert_contains('buyers do not see it', $hidden);
	pg_assert_contains('Draw $payment_driver_methods in their layout', $hidden, 'what to do');
}

// The switch alone no longer says a method is offered.
function test_payment_method_pages_connections_asks_the_pages()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/connections.php');
	pg_assert_true(strpos($source, "lang('It is offered at checkout.')") === false);
	pg_assert_same(4, substr_count($source, 'connections_method_use_line('), 'the drivers\' pages, the config services\' and Pay with iyzico\'s row');
}
