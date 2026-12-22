<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the express order widget's "Amount charged" row and its
 * exchange-rate note (includes/fn/widgets_cart.php,
 * includes/fn/widgets_express_order.php): shown only while the page's
 * amounts are converted from the base currency, never in a market cart kept
 * in its own currency, which is charged as printed.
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

// The row's flag and the note ask pg_order_display_converts(), as the
// classic express order page does, not the visitor's currency alone.
function test_express_order_market_note_asks_whether_it_converts()
{
	$cart = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/widgets_cart.php');
	$eo = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/widgets_express_order.php');

	pg_assert_true(strpos($cart, "'has_foreign_currency' => pg_order_display_converts(),") !== false, 'the Amount charged row');
	pg_assert_same(0, substr_count($cart, "'has_foreign_currency' => (defined('VISITOR_CURRENCY_CODE')"), 'not from the visitor currency alone');

	$start = strpos($eo, 'function _eo_currency_disclaimer()');
	$body = substr($eo, $start, strpos($eo, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, 'if (!pg_order_display_converts()) {') !== false, 'the note');
	pg_assert_same(false, strpos($body, 'VISITOR_CURRENCY_CODE'), 'the note reads no visitor currency');
}

// While a market cart's display is drawn, no note.
function test_express_order_market_note_none_in_a_market_cart()
{
	pg_order_display(pg_order_display_for(array('charged_currency' => 'EUR'), 'TRY', array('EUR' => '€')));
	pg_assert_same('', _eo_currency_disclaimer(), 'no note');
	pg_order_display_end(null);
}
