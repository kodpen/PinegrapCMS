<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the counter sale screen (add_order.php) on a phone: one
 * "Complete the sale" at a time, no key hints on a device with no keyboard,
 * a product box placeholder that fits 375 px.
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
require_once(__DIR__ . '/add_order_cash_test.php');

// The floating bar shows while the cart holds a line and the sale is open;
// the screen marks itself with .has-savebar then.
function test_add_order_phone_savebar_shows_for_an_open_cart()
{
	$states = add_order_cash_test_run(array('savebarHidden'),
		'[savebarHidden({done: false, count: 0}), savebarHidden({done: false, count: 2}), savebarHidden({done: true, count: 2})]');

	if ($states === null) {
		return;
	}

	pg_assert_same(array(true, false, true), $states);

	$script = pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/add_order.js');
	pg_assert_contains("root.classList.toggle('has-savebar', !el.savebar.hidden)", $script, 'the screen is marked while the bar shows');
}

// Below lg the payment card's button is left out while the bar shows; key
// hints are left out where there is no hover; the narrow box drops its icon.
function test_add_order_phone_stylesheet_rules()
{
	$css = pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/css/backend.src.css');
	pg_assert_true((bool) preg_match('/@media \(max-width: 1023\.98px\) \{\s*\.pg-sale\.has-savebar #pg_sale_complete \{ display: none; \}/', $css), 'one Complete the sale below lg');
	pg_assert_true((bool) preg_match('/@media \(hover: none\) \{\s*\.pg-sale kbd \{ display: none; \}/', $css), 'no key hints without hover');
	pg_assert_true((bool) preg_match('/@container \(max-width: 419\.98px\) \{\s*#pg_sale_product_group \.pg-sale-ig-icon \{ display: none; \}/', $css), 'the narrow box leaves out its icon');

	$screen = pg_test_read_source(dirname(__DIR__) . '/pinegrap/add_order.php');
	pg_assert_contains("placeholder=\"' . h(lang('Barcode or product')) . '\"", $screen, 'the short placeholder');
}
