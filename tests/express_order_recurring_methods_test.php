<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the payment methods the Express Order widget offers an order
 * with a recurring line (_eo_payment_methods_offered(),
 * includes/fn/widgets_express_order.php): only what submit_order.php
 * accepts for it.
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

function test_eo_recurring_order_is_not_offered_the_account()
{
	$option = array('value' => 'On Account', 'label' => 'Put it on my account', 'note' => '');

	pg_assert_true(in_array('On Account', _eo_payment_methods_offered(false, $option), true), 'an order paid once');
	pg_assert_false(in_array('On Account', _eo_payment_methods_offered(true, $option), true), 'a recurring order');
	pg_assert_false(in_array('On Account', _eo_payment_methods_offered(false, null), true), 'no account to put it on');
}

// The rest is the checkout's own list for such an order.
function test_eo_recurring_order_gets_the_submits_list()
{
	foreach (array(false, true) as $recurring) {
		pg_assert_same(
			pg_payment_checkout_methods(array('card_brands' => true, 'recurring' => $recurring)),
			_eo_payment_methods_offered($recurring, null)
		);
	}
}

function test_eo_no_method_left_is_said()
{
	pg_assert_contains('there is not an available payment method', _eo_no_payment_method_html(true));
	pg_assert_contains('No payment methods are configured.', _eo_no_payment_method_html(false));
}

function test_eo_offline_payment_follows_the_offer()
{
	pg_assert_same(
		pg_payment_checkout_methods(array('card_brands' => true, 'recurring' => false, 'offline_allowed' => false)),
		_eo_payment_methods_offered(false, null, false)
	);
	pg_assert_false(in_array('Offline Payment', _eo_payment_methods_offered(false, null, false), true));
}

// Both drawings of the payment part ask for the order's own list.
function test_eo_both_payment_parts_ask_for_the_order()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');

	foreach (array('function _eo_render_payment_methods_only(', 'function _eo_render_payment_methods(') as $name) {
		$body = substr($source, (int) strpos($source, $name), 900);
		pg_assert_contains('pg_payment_order_recurring(', $body, $name);
		pg_assert_contains('_eo_payment_methods_offered($recurring, pg_erp_open_account_option(), $offline_offered)', $body, $name);
	}
}
