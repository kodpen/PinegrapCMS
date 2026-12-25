<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop that closes: what goes on after Commerce is switched off
 * and where the switch says so (pg_shop_switch_goes_on_sentence()), the card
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

function test_shop_switch_says_what_goes_on_before_it_is_switched_off()
{
	$text = shop_closes_down_test_text(array('subscriptions' => 2, 'returns' => 1, 'marketplaces' => 3), true);

	pg_assert_contains('2 subscriptions go on being charged.', $text);
	pg_assert_contains('1 return is still open.', $text);
	pg_assert_contains('3 marketplaces go on selling.', $text);
	pg_assert_contains('Subscriptions and Returns do not open then: finish it first.', $text);
	pg_assert_same('1 marketplace goes on selling. This does not stop when Commerce is switched off.', shop_closes_down_test_text(array('marketplaces' => 1), true));

	$html = pg_shop_switch_goes_on_sentence(array('subscriptions' => 2, 'returns' => 1, 'marketplaces' => 3), true);

	foreach (array('view_subscriptions.php', 'view_returns.php', 'marketplace_settings.php') as $screen) {
		pg_assert_contains($screen . '">', $html, $screen . ' is one click away while it opens');
	}
}

function test_shop_switch_says_what_goes_on_while_it_is_off()
{
	$facts = array('subscriptions' => 1, 'returns' => 4, 'marketplaces' => 1);
	$text = shop_closes_down_test_text($facts, false);

	pg_assert_contains('1 subscription goes on being charged.', $text);
	pg_assert_contains('4 returns are still open.', $text);
	pg_assert_contains('1 marketplace goes on selling.', $text);
	pg_assert_contains('Subscriptions and Returns open again once Commerce is on.', $text);

	// The two screens refuse while the shop is off: no link leads to them.
	$html = pg_shop_switch_goes_on_sentence($facts, false);
	pg_assert_same(false, strpos($html, 'view_subscriptions.php'));
	pg_assert_same(false, strpos($html, 'view_returns.php'));
	pg_assert_contains('marketplace_settings.php">', $html, 'this one opens');

	// With a marketplace alone nothing waits behind a closed screen.
	$text = shop_closes_down_test_text(array('marketplaces' => 1), false);
	pg_assert_same('1 marketplace goes on selling.', $text);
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
