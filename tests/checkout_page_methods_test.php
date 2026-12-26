<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which payment methods the order preview and express order pages can offer
 * (includes/fn/checkout_page_methods.php): Pay with iyzico on every page the
 * software ships and on a page's own layout file only when the file draws
 * it, no purchase button where no method is left, and the panel's lists.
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
require_once(__DIR__ . '/helpers/starter_dump.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_page_methods.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');

// Pay with iyzico and PayPal Express Checkout, switched on, with their keys
// but for those named.
function checkout_page_methods_test_config($without = array())
{
	return array_diff_key(array(
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT' => true,
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_USERNAME' => 'made-up-user',
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_PASSWORD' => 'made-up-password',
		'ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_SIGNATURE' => 'made-up-signature',
		'ECOMMERCE_PAY_WITH_IYZICO' => true,
		'ECOMMERCE_IYZIPAY_API_KEY' => 'made-up-key',
		'ECOMMERCE_IYZIPAY_SECRET_KEY' => 'made-up-secret',
	), array_flip($without));
}

function test_checkout_page_iyzico_alone_opens_a_page_that_draws_it()
{
	$no_paypal = array('ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT');
	$no_keys = array('ECOMMERCE_IYZIPAY_API_KEY');

	pg_assert_true(pg_checkout_preview_redirect_open(false, true, checkout_page_methods_test_config($no_paypal)), 'iyzico alone');
	pg_assert_false(pg_checkout_preview_redirect_open(true, true, checkout_page_methods_test_config($no_paypal)), 'it cannot charge a subscription again');
	pg_assert_false(pg_checkout_preview_redirect_open(false, true, checkout_page_methods_test_config(array_merge($no_paypal, $no_keys))), 'without its keys');
	pg_assert_true(pg_checkout_preview_redirect_open(false, true, checkout_page_methods_test_config($no_keys)), 'PayPal alone');
}

// A site's own file that has no place for it opens as it always did.
function test_checkout_page_a_layout_without_iyzico_opens_as_before()
{
	$paypal_keys = pg_payment_builtin_key_constants('PayPal Express Checkout');
	$iyzico_keys = pg_payment_builtin_key_constants('Pay With Iyzico');

	pg_assert_true(pg_checkout_preview_redirect_open(false, false, checkout_page_methods_test_config()));
	pg_assert_false(pg_checkout_preview_redirect_open(true, false, checkout_page_methods_test_config()), 'a recurring order');
	pg_assert_true(pg_checkout_preview_redirect_open(false, false, checkout_page_methods_test_config($paypal_keys)), 'iyzico can pay, PayPal cannot');
	pg_assert_false(pg_checkout_preview_redirect_open(false, false, checkout_page_methods_test_config(array_merge($paypal_keys, $iyzico_keys))), 'neither can pay');
	pg_assert_false(pg_checkout_preview_redirect_open(false, false, checkout_page_methods_test_config(array('ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT'))), 'iyzico alone');
}

function test_checkout_page_which_layouts_draw_iyzico()
{
	pg_assert_true(pg_checkout_layout_draws_iyzico(null), 'the generated layout');
	pg_assert_true(pg_checkout_layout_draws_iyzico('<?php if ($pay_with_iyzico): ?>x<?php endif ?>'));
	pg_assert_true(pg_checkout_layout_draws_iyzico('<input type="radio" name="payment_method" value="Pay With Iyzico">'), 'its radio written by hand');
	pg_assert_false(pg_checkout_layout_draws_iyzico('<?php if ($paypal_express_checkout): ?>x<?php endif ?>'));
	pg_assert_false(pg_checkout_layout_draws_iyzico('<?php // $pay_with_iyzico ?>'), 'a comment draws nothing');

	foreach (array('includes/templates/express_order.php', 'includes/templates/order_preview.php') as $file) {
		pg_assert_true(pg_checkout_layout_draws_iyzico(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file)), $file);
	}

	foreach (array(101, 256, 476, 497, 1077) as $id) {
		$code = (string) file_get_contents(pg_test_starter_path('english_default', 'layouts/' . $id . '.php'));
		pg_assert_true(pg_checkout_layout_draws_iyzico($code), 'the starter site, ' . $id);
		// The button names the service, beside each of its PayPal labels.
		pg_assert_same(substr_count($code, 'data-paypal-label='), substr_count($code, 'data-iyzico-label='), $id . ': the button');
	}

	// The old Turkish starter stands for the files of running sites.
	foreach (array(101, 256, 1077) as $id) {
		pg_assert_false(pg_checkout_layout_draws_iyzico((string) file_get_contents(pg_test_starter_path('turkish_default', 'layouts/' . $id . '.php'))), 'an older file, ' . $id);
	}
}

function test_checkout_page_no_method_left()
{
	pg_assert_true(pg_checkout_no_method_left(true, array(false, array(), null)));
	pg_assert_false(pg_checkout_no_method_left(true, array(false, array('PayTR' => 'PayTR'), null)), 'a driver');
	pg_assert_false(pg_checkout_no_method_left(true, array(true, array(), null)));
	pg_assert_false(pg_checkout_no_method_left(false, array(false, array(), null)), 'nothing to pay asks for no method');
}

// Gift cards are no method: neither page weighs their switch when it asks
// whether one is left, in either of its two drawings.
function test_checkout_page_both_pages_ask_it_of_what_they_offer()
{
	foreach (array('get_express_order.php', 'get_order_preview.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		preg_match_all('/if \(pg_checkout_no_method_left\((.*?)\)\) \{/s', $source, $found);

		pg_assert_same(2, count($found[1]), $file);
		pg_assert_contains('$show_pay_with_iyzico_payment_method', $found[1][0] ?? '', $file . ', the system layout');
		pg_assert_contains('$pay_with_iyzico', $found[1][1] ?? '', $file . ', a custom layout');

		foreach ($found[1] as $asked) {
			pg_assert_contains('$recurring_transaction', $asked, $file);
			pg_assert_false(strpos($asked, 'GIFT_CARD'), $file);
		}
	}
}

function test_checkout_page_the_express_converter_loses_nothing()
{
	$result = pg_layout_convert('express order', '<?php if ($pay_with_iyzico): ?><p>x</p><?php endif ?>', array());

	pg_assert_same(array(), $result['dropped'], 'the widget offers it itself');
}

// The Orders list's filter and the order report list what a checkout stores.
function test_checkout_page_the_panel_lists_every_method()
{
	pg_assert_true(in_array('Pay With Iyzico', pg_payment_method_values(), true));

	foreach (array('view_orders.php', 'view_order_report.php') as $file) {
		pg_assert_contains('foreach (pg_payment_method_values() as $payment_method_value)', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	pg_assert_contains("array_merge(array(''), pg_payment_method_values())", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php'), 'the filter takes it');
}
