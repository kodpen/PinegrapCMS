<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the price a bulk product edit gives a product
 * (includes/fn/ecommerce.php pg_bulk_price_change(), used by
 * edit_products.php): a change never leaves a product it lowers at or below
 * zero, whichever of the four methods is used, and a percentage is the exact
 * product, pg_percent_off(), on every PHP version.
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

// The two decrease methods keep refusing a price at or below zero.
function test_bulk_price_change_decrease_keeps_the_price_above_zero()
{
	pg_assert_same(array('price' => 700, 'refused' => false, 'too_large' => false), pg_bulk_price_change(1000, '1', 300));
	pg_assert_same(array('price' => 1000, 'refused' => true, 'too_large' => false), pg_bulk_price_change(1000, '1', 1000), 'down to zero');
	pg_assert_same(array('price' => 1000, 'refused' => true, 'too_large' => false), pg_bulk_price_change(1000, '1', 1500), 'below zero');
	pg_assert_same(array('price' => 750, 'refused' => false, 'too_large' => false), pg_bulk_price_change(1000, '3', '25'));
	pg_assert_same(array('price' => 1000, 'refused' => true, 'too_large' => false), pg_bulk_price_change(1000, '3', '100'), 'all of it');

	// Any result at or below zero, a free or negative price included.
	pg_assert_same(array('price' => 0, 'refused' => true, 'too_large' => false), pg_bulk_price_change(0, '3', '10'), 'a free product');
	pg_assert_same(array('price' => 0, 'refused' => true, 'too_large' => false), pg_bulk_price_change(0, '1', 0), 'a free product, nothing off');
	pg_assert_same(array('price' => -1000, 'refused' => true, 'too_large' => false), pg_bulk_price_change(-1000, '3', '25'), 'a negative price');
	pg_assert_same(array('price' => -1000, 'refused' => true, 'too_large' => false), pg_bulk_price_change(-1000, '1', -500), 'a negative price raised');
}

// An increase by a negative amount or percentage is a decrease: it may lower
// a price, never to zero or below (increase by -150% wrote -5.00 for 10.00).
function test_bulk_price_change_increase_by_a_negative_value_stays_above_zero()
{
	pg_assert_same(array('price' => 500, 'refused' => false, 'too_large' => false), pg_bulk_price_change(1000, '2', -500));
	pg_assert_same(array('price' => 1000, 'refused' => true, 'too_large' => false), pg_bulk_price_change(1000, '2', -1000), 'down to zero');
	pg_assert_same(array('price' => 1000, 'refused' => true, 'too_large' => false), pg_bulk_price_change(1000, '2', -1500), 'below zero');
	pg_assert_same(array('price' => 500, 'refused' => false, 'too_large' => false), pg_bulk_price_change(1000, '4', '-50'));
	pg_assert_same(array('price' => 1000, 'refused' => true, 'too_large' => false), pg_bulk_price_change(1000, '4', '-100'), 'down to zero');
	pg_assert_same(array('price' => 1000, 'refused' => true, 'too_large' => false), pg_bulk_price_change(1000, '4', '-150'), 'below zero');
}

// Increases come out as before; a free product stays free.
function test_bulk_price_change_increase_as_before()
{
	pg_assert_same(array('price' => 1500, 'refused' => false, 'too_large' => false), pg_bulk_price_change(1000, '2', 500));
	pg_assert_same(array('price' => 1099, 'refused' => false, 'too_large' => false), pg_bulk_price_change(999, '4', '10'), 'round(1098.9)');
	pg_assert_same(array('price' => 500, 'refused' => false, 'too_large' => false), pg_bulk_price_change(0, '2', 500));
	pg_assert_same(array('price' => 0, 'refused' => false, 'too_large' => false), pg_bulk_price_change(0, '4', '10'), 'nothing to raise');
	pg_assert_same(array('price' => 0, 'refused' => false, 'too_large' => false), pg_bulk_price_change(0, '2', 0));
}

// A price already below zero may be raised towards zero, not lowered.
function test_bulk_price_change_a_negative_price_only_goes_up()
{
	pg_assert_same(array('price' => -400, 'refused' => false, 'too_large' => false), pg_bulk_price_change(-500, '2', 100));
	pg_assert_same(array('price' => -500, 'refused' => true, 'too_large' => false), pg_bulk_price_change(-500, '2', -100));
}

// Stored prices come as strings; an amount rounds to whole minor units; an
// unknown method changes nothing, a near miss of a method's name included.
function test_bulk_price_change_reads_stored_values()
{
	pg_assert_same(array('price' => 1250, 'refused' => false, 'too_large' => false), pg_bulk_price_change('1000', 2, '250'));
	pg_assert_same(array('price' => 1251, 'refused' => false, 'too_large' => false), pg_bulk_price_change(1000, '2', 250.7), 'rounded, not cut');
	pg_assert_same(array('price' => 1000, 'refused' => false, 'too_large' => false), pg_bulk_price_change('1000', '5', 300));
	pg_assert_same(array('price' => 1000, 'refused' => false, 'too_large' => false), pg_bulk_price_change(1000, '01', 300));
	pg_assert_same(array('price' => 0, 'refused' => false, 'too_large' => false), pg_bulk_price_change(0, ' 3', '10'));
}

// The screen refuses an empty, non-numeric or non-positive value before any
// product is touched, as the Catalog Manager's bulk price change does.
function test_bulk_price_change_screen_refuses_a_value_that_is_no_amount()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_products.php');

	// The shared reader refuses a value that is empty, no number, zero or below.
	pg_assert_contains("\$price_value = pg_products_mass_price_value(\$edit_change_price_method", $source);
	pg_assert_contains("if(\$price_refusal !== ''){", $source);
	pg_assert_contains('$liveform->add_error(h($price_refusal));', $source);
	pg_assert_same('Enter an amount for the price change.', pg_products_mass_price_refusal('1', null));
	pg_assert_contains("(\$_POST['edit_change_price_method'] != '') && !\$price_value_refused", $source);
}

// A percentage is the exact product, what is left rounded half away from zero:
// 65% off 13.10 leaves 4.585, so 4.59, and 15% on 0.50 is 0.575, so 0.58. The
// float ((100 - 65) / 100) * 1310 is 458.4999..., which PHP 8.4 and later
// round down to 4.58, so the source must not take that route.
function test_bulk_price_change_percentage_is_the_exact_product()
{
	pg_assert_same(array('price' => 459, 'refused' => false, 'too_large' => false), pg_bulk_price_change(1310, '3', '65'), 'decrease at half a kuruş');
	pg_assert_same(array('price' => 58, 'refused' => false, 'too_large' => false), pg_bulk_price_change(50, '4', '15'), 'increase at half a kuruş');

	$source = pg_test_function_source('pg_bulk_price_change');
	pg_assert_false(strpos($source, '/ 100) * $price') !== false, 'no float percentage formula');
	pg_assert_true(strpos($source, 'pg_percent_off(') !== false, 'the percentage goes through pg_percent_off()');
}

// A currency without a smaller unit (step 100) keeps whole amounts: the exact
// figure is rounded once to the unit, up or down.
function test_bulk_price_change_rounds_to_the_currency_unit()
{
	$price = function ($price, $method, $value, $step = 100) {
		$change = pg_bulk_price_change($price, $method, $value, $step);

		return $change['refused'] ? 'refused' : $change['price'];
	};

	pg_assert_same(219900, $price(199900, '4', 10), '1,999 raised by 10% is 2,198.90');
	pg_assert_same(219890, $price(199900, '4', 10, 1), 'a currency with cents is as before');
	pg_assert_same(179900, $price(199900, '3', 10), '1,799.10');
	pg_assert_same(10000, $price(10100, '3', 0.5), '100.495 is rounded once');
	pg_assert_same(200, $price(300, '3', 50), 'a half goes up');
	pg_assert_same(2500, $price(1999, '2', 500), 'an old fraction is made whole');
	pg_assert_same(1500, $price(1999, '1', 500));
	pg_assert_same('refused', $price(100, '3', 60), 'a price that would round to nothing stays');
	pg_assert_same('refused', $price(500, '1', 500), 'down to zero');
	pg_assert_same('refused', $price(PG_PRODUCT_PRICE_MAX, '4', 10), 'too large');
	pg_assert_same(0, $price(0, '4', 10), 'a free product raised stays free');
}

// The result and the Site Log said "price changed" whatever was typed: with
// no amount and no direction, a wrong percentage could not be worked back.
function test_bulk_price_change_note_names_the_way_and_the_amount()
{
	pg_assert_same('price lowered by 12.5%', pg_products_mass_price_note('decrease_percent', 12.5));
	pg_assert_same('price raised by 20%', pg_products_mass_price_note('increase_percent', 20.0));
	pg_assert_contains('price raised by ', pg_products_mass_price_note('increase', 150000.0));
	pg_assert_contains('1,500.00', pg_products_mass_price_note('increase', 150000.0));
	pg_assert_contains('price lowered by ', pg_products_mass_price_note('decrease', 250.0));

	// The products list's own numbers: 1 and 3 lower, 2 and 4 raise.
	pg_assert_same('price lowered by 20%', pg_products_mass_price_note('3', 20.0));
	pg_assert_same('price raised by 20%', pg_products_mass_price_note('4', 20.0));
	pg_assert_contains('price lowered by ', pg_products_mass_price_note('1', 250.0));
	pg_assert_contains('price raised by ', pg_products_mass_price_note('2', 250.0));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php');
	pg_assert_contains('[] = pg_products_mass_price_note(', $source);
	pg_assert_false(strpos($source, "[] = lang('price changed')") !== false, 'the bare note');
}

// A price fixed in a market does not follow the product's price: the shop is
// told how many of the products it changed still sell there at the old one.
function test_bulk_price_change_names_the_fixed_market_prices()
{
	pg_assert_same('', pg_products_mass_market_price_text(0));
	pg_assert_contains('3', pg_products_mass_market_price_text(3));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php');
	pg_assert_contains('pg_products_mass_market_price_text(pg_market_prices_count_products($price_changed_ids))', $source);
}

// Products, Modify Selected: the notice and the Site Log say by how much, and
// a warning counts the changed products whose market price stayed.
function test_bulk_price_change_modify_selected_says_how_much()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_products.php');

	pg_assert_contains('$changes[] = pg_products_mass_price_note($edit_change_price_method, $price_value);', $source, 'the amount');
	pg_assert_false(strpos($source, "lang('price changed')") !== false, 'no bare "price changed"');
	pg_assert_contains('$price_changed_ids[] = (int) $product_id;', $source, 'the products whose price moved');
	pg_assert_contains('pg_products_mass_market_price_text(pg_market_prices_count_products($price_changed_ids))', $source, 'the market prices');
	pg_assert_contains('$liveform->add_warning(h($market_price_text));', $source, 'said as a warning');
}

// What the dialogs say under the price: the offer is named always, the
// missing old price only under a lowest-price rule, the link only with an
// address.
function test_bulk_price_change_hint_follows_the_rule_and_the_right()
{
	$alone = h(lang('A price lowered here shows no old price beside it; only an offer does.'));
	$offer = h(lang('Prices change at once and stay changed. For a sale of a few days, make an offer on a product group instead: it starts and ends by itself and shows the old price.'));

	foreach (array('lowest_30d' => true, 'lowest_10d' => true, 'manual' => false) as $rule => $said) {
		$hint = pg_bulk_price_change_hint($rule, 'view_offers.php');
		pg_assert_contains($offer, $hint, $rule);
		pg_assert_contains('href="view_offers.php"', $hint, $rule);
		pg_assert_same($said, strpos($hint, $alone) !== false, $rule . ': no old price beside it');
	}

	$hint = pg_bulk_price_change_hint('manual', '');
	pg_assert_contains($offer, $hint, 'words without the link');
	pg_assert_false(strpos($hint, '<a ') !== false, 'no link for whoever may not open the offers');
}
