<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop that closes: what switching Commerce off does to what is
 * running, what it closes and where the switch says so (pg_shop_switch_goes_on_sentence()), the card
 * data sweep, and the dialogs for visitors with a cart.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_switch.php');

function shop_closes_down_test_text($facts, $on)
{
	return html_entity_decode(strip_tags(pg_shop_switch_goes_on_sentence($facts, $on)), ENT_QUOTES, 'UTF-8');
}

function test_shop_switch_says_nothing_when_nothing_goes_on()
{
	pg_assert_same('', pg_shop_switch_goes_on_sentence(array(), true));
	pg_assert_same('', pg_shop_switch_goes_on_sentence(array('subscriptions' => 0, 'returns' => 0, 'marketplaces' => 0), false));
}

function test_shop_switch_says_what_going_off_does()
{
	$facts = array('subscriptions' => 2, 'profiles' => 1, 'returns' => 1, 'marketplaces' => 3);

	pg_assert_same('When Commerce is switched off: 2 subscriptions wait, and a payment that falls due meanwhile is not charged later; '
		. '1 recurring payment is still charged by PayPal until it is ended there; 1 return stays open; '
		. '3 marketplaces get no new stock from here but go on selling what they were last told until the listings are closed there.', shop_closes_down_test_text($facts, true));
	pg_assert_same('While Commerce is off: 1 subscription waits, and a payment that falls due meanwhile is not charged later.',
		shop_closes_down_test_text(array('subscriptions' => 1), false));

	foreach (array(true, false) as $on) {
		$html = pg_shop_switch_goes_on_sentence($facts, $on);

		foreach (array('view_subscriptions.php', 'view_returns.php?status=open', 'marketplace_settings.php') as $screen) {
			pg_assert_contains($screen . '">', $html, $screen . ' is one click away');
		}
	}
}

function test_subscriptions_screen_counts_the_waiting_ones_only_while_the_shop_is_off()
{
	pg_assert_same('', pg_shop_off_subscriptions_line(3, true));
	pg_assert_same('', pg_shop_off_subscriptions_line(0, false));
	pg_assert_contains('the renewal of 1 subscription waits', pg_shop_off_subscriptions_line(1, false));
	pg_assert_contains('the renewals of 3 subscriptions wait', pg_shop_off_subscriptions_line(3, false));
	pg_assert_contains('pg_shop_off_subscriptions_line()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_subscriptions.php'));
}

// Without the ERP nothing is sold at the counter, and nothing is offered on a
// marketplace.
function test_shop_off_closes_the_counter_and_the_marketplace_stock()
{
	$counter = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_order.php');
	$closed = strpos($counter, "!pg_shop_part_open('counter') && ($" . "request !== 'search_products')");
	pg_assert_true($closed !== false);
	pg_assert_true($closed < strpos($counter, "$" . "action !== ''"), 'before any action');

	$sync = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');
	$push = substr($sync, strpos($sync, 'function mp_sync_push('), 1500);
	pg_assert_true(strpos($push, 'pg_shop_off()') < strpos($push, 'while (microtime(true)'), 'before anything is sent');
}

// The order is written as on any other day; the bell's order rows are not
// shown while the shop is off, so an alert names it, once an order.
function test_marketplace_order_is_named_while_the_shop_is_off()
{
	$orders = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');
	$claimed = substr($orders, strpos($orders, 'function mp_import_claimed('), 3500);
	pg_assert_true(strpos($claimed, 'mp_order_write(') < strpos($claimed, 'mp_order_shop_off_tell('));
	pg_assert_true(pg_ops_alert_visible('marketplace_shop_off', 1, false), 'shown with the shop off');
	pg_assert_same('view_order.php?id=55', pg_ops_alert_bell_url('marketplace_shop_off', 1, 55, false));
}

function test_shop_switch_is_told_in_the_pane()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/commerce.php');
	pg_assert_contains('pg_shop_switch_goes_on_sentence(pg_shop_switch_goes_on(), $commerce_on)', $pane);
}

// An order shipped after the shop is switched off loses its card data too.
function test_card_data_sweep_does_not_ask_for_the_shop()
{
	pg_assert_same(false, strpos(pg_test_function_source('pg_order_card_data_sweep'), 'ECOMMERCE'));
}

// The cart page draws nothing then, so no dialog leads a visitor to it.
function test_no_visitor_has_a_cart_while_the_shop_is_off()
{
	pg_assert_contains('pg_shop_off()', pg_test_function_source('pg_auto_dialog_session_has_cart'));
}
