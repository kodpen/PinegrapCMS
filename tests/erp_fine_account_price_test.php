<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an account's own price finer than a hundredth, 0.085 a word
 * (includes/erp/price_lists.php, storefront.php, list_export.php and the line
 * editor's picker): what the box takes and shows, what the shop charges for
 * it, what an ERP line gets, and that a price written to a file reads back.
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
require_once(__DIR__ . '/erp_fine_price_test.php');
require_once(__DIR__ . '/erp_account_reprice_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_excel.php');

// The terms of a product as erp_account_price_terms() gives them.
function erp_fine_account_price_terms($price, $rate = 0.0)
{
	$pair = erp_price_pair($price);

	return array('price' => $pair['price'], 'price_fine' => $pair['fine'], 'discount_rate' => $rate, 'source' => 'product');
}

function test_erp_fine_account_price_box_takes_four_decimals()
{
	$typed = array('0,085', '0.085', '0.0085', '0.00851', '0,004', 'abc', '--', '-0.085', '12.50', '', '21474836.47', '21474836.48', '9999999999999.5');
	$code = 'require_once PG_FUNCTIONS_DIR . "/includes/erp/fx.php"; require_once PG_FUNCTIONS_DIR . "/includes/erp/price_lists.php"; foreach ($cases as $typed) { $out[] = erp_account_price_terms_read(array("price" => $typed, "discount" => ""), 0); }';

	foreach (array('1,234.56', '1.234,56') as $sample) {
		$out = erp_fine_price_site($sample, $typed, $code);
		$got = array_combine($typed, $out);

		foreach (array('0,085' => array(9, 85000), '0.085' => array(9, 85000), '0.0085' => array(1, 8500), '0,004' => array(0, 4000), '12.50' => array(1250, 0), '' => array(0, 0), '21474836.47' => array(2147483647, 0)) as $text => $pair) {
			pg_assert_same('', $got[$text]['error'], $sample . ': ' . $text);
			pg_assert_same($pair, array($got[$text]['price'], $got[$text]['price_fine'] ?? 0), $sample . ': ' . $text);
		}

		foreach (array('0.00851', 'abc', '--', '-0.085', '21474836.48', '9999999999999.5') as $text) {
			pg_assert_true($got[$text]['error'] !== '', $sample . ': refused ' . $text);
			pg_assert_same(0, $got[$text]['price'], $text);
		}
	}
}

// What the box shows, and the stored terms as text, are read back exactly:
// "1.085" itself is 1085 where a comma is written.
function test_erp_fine_account_price_reads_back_on_both_sites()
{
	$prices = array('0.085', '1.085', '0.0085', '0.004', '1234.567', '12.5', '5');
	$code = 'require_once PG_FUNCTIONS_DIR . "/includes/erp/fx.php"; require_once PG_FUNCTIONS_DIR . "/includes/erp/price_lists.php"; foreach ($cases as $price) { $pair = erp_price_pair($price);
		$box = erp_account_price_input($pair["price"], $pair["fine"]);
		$text = erp_account_price_terms_text($pair["price"], 0, $pair["fine"])["price"];
		$out[] = array($box, erp_price_typed($box), erp_price_typed($text)); }';

	foreach (array('1,234.56' => '0.085', '1.234,56' => '0,085') as $sample => $box) {
		$out = erp_fine_price_site($sample, $prices, $code);
		pg_assert_same($box, $out[0][0], 'the box is as typed');

		foreach ($prices as $key => $price) {
			pg_assert_same(array($price, $price), array_slice($out[$key], 1), $sample . ': ' . $price);
		}
	}
}

// The one rule of the shop, ERP_SHOP_FINE_PRICE.
function test_erp_fine_account_price_in_the_shop()
{
	pg_assert_same('nearest', ERP_SHOP_FINE_PRICE);
	pg_assert_same(array('price' => 9, 'source' => 'account'), erp_storefront_price(50, erp_fine_account_price_terms('0.085')));

	foreach (array('nearest' => array(9, 8), 'down' => array(8, 8), 'none' => array(null, null)) as $rule => $wanted) {
		pg_assert_same($wanted[0], erp_storefront_own_price(erp_fine_account_price_terms('0.085'), $rule), $rule);
		pg_assert_same($wanted[1], erp_storefront_own_price(erp_fine_account_price_terms('0.0849'), $rule), $rule);
		pg_assert_same(1250, erp_storefront_own_price(erp_fine_account_price_terms('12.5'), $rule), 'whole hundredths, ' . $rule);
		pg_assert_same(null, erp_storefront_own_price(erp_fine_account_price_terms('0'), $rule), 'no price, ' . $rule);
	}
}

function test_erp_fine_account_price_that_rounds_to_zero_is_a_price()
{
	$terms = erp_fine_account_price_terms('0.004', 10.0);
	pg_assert_same(0, $terms['price']);
	pg_assert_same($terms, erp_account_price_terms_pick(array('entries' => array(7 => $terms), 'discount_rate' => 25.0), 7), 'not the discount on everything else');
	pg_assert_same(1, erp_storefront_own_price($terms, 'nearest'), 'never free');
	pg_assert_same(1, erp_storefront_own_price($terms, 'down'), 'never free');

	$figures = erp_storefront_line_figures(erp_storefront_line_product(array('price' => 50, 'account_terms' => $terms, 'offer' => null)));
	pg_assert_same(array(0, 4000, 0.0), array($figures['unit_price'], $figures['unit_price_fine'], $figures['discount_rate']));
}

// A line gets the exact price, weighed as it is against the list and the campaign.
function test_erp_fine_account_price_fills_a_line()
{
	$line = function ($list, $price, $offer = null) {
		return erp_storefront_line_product(array('price' => $list, 'account_terms' => erp_fine_account_price_terms($price), 'offer' => $offer));
	};

	pg_assert_same('0.085', $line(9, '0.085')['account_terms']['price_exact'], 'lower than a list price of 0.09');
	pg_assert_same(null, $line(8, '0.085')['account_terms'], 'above the list price');
	pg_assert_same(false, isset($line(50, '0.08')['account_terms']['price_exact']), 'whole hundredths as before');

	$offer = array('id' => 4, 'rate' => 50.0);
	pg_assert_same(null, $line(18, '0.085', $offer)['offer'], '0.085 is below a campaign of 0.09');
	pg_assert_same($offer, $line(16, '0.085', $offer)['offer'], 'the campaign of 0.08 is lower');

	$figures = erp_storefront_line_figures($line(50, '0.085'));
	pg_assert_same(array('unit_price' => 9, 'discount_rate' => 0.0, 'offer_id' => 0, 'offer_discount_rate' => 0.0, 'unit_price_fine' => 85000), $figures);
	pg_assert_same(71655, erp_price_line_total(erp_price_exact($figures, 'unit_price'), 8430));
}

function test_erp_fine_account_price_net_and_its_shop_note()
{
	$row = array('list_price' => '50', 'price' => '9', 'price_fine' => '85000', 'discount_rate' => '0.000');
	pg_assert_same(9, erp_account_price_net($row, 0), 'the shop\'s');
	pg_assert_same('0.085', erp_account_price_net_exact($row, 0), 'an ERP line\'s');
	pg_assert_same('0.08', erp_account_price_net_exact(array('list_price' => '8') + $row, 0), 'above the list price');
	pg_assert_same('0.45', erp_account_price_net_exact(array('price' => '0', 'price_fine' => '0') + $row, 10));
}

function test_erp_fine_account_price_shop_note()
{
	$cases = array(array('0.085', 9, true), array('0.085', 9, false), array('0.09', 9, true));
	$out = erp_fine_price_site('1.234,56', $cases, 'require_once PG_FUNCTIONS_DIR . "/includes/erp/fx.php"; require_once PG_FUNCTIONS_DIR . "/includes/erp/price_lists.php";
		foreach ($cases as $case) { $out[] = erp_account_price_shop_note($case[0], $case[1], $case[2]); }');
	pg_assert_contains('shop: €0,09', $out[0]);
	pg_assert_contains('counter: €0,09', $out[1], 'the shop does not use account prices, an order made by staff does');
	pg_assert_same('', $out[2], 'one figure');
}

// The figure in the file is a machine's: a point, on a comma site too.
function test_erp_fine_account_price_file_reads_back()
{
	foreach (array('0.085', '0.0085', '0.004', '12.5', '1234.567') as $price) {
		$pair = erp_price_pair($price);
		$cells = erp_list_export_account_price(
			array('price' => pg_list_cell('x'), 'net' => pg_list_cell('x')),
			array('list_price' => '999999', 'price' => (string) $pair['price'], 'price_fine' => (string) $pair['fine'], 'discount_rate' => '0', 'net' => $price)
		);

		foreach (array('price', 'net') as $key) {
			$written = pg_list_view_export_cell($cells[$key], array());
			pg_assert_same($price, erp_price_decimal($written['v']), $key . ' ' . $price);
		}
	}
}

// The picker fills the box with the exact text and compares it as text.
function test_erp_fine_account_price_in_the_picker()
{
	$out = erp_account_reprice_test_run('[pickFigures({price: 50, account_terms: {price: 9, price_exact: "0.085", discount_rate: 0}, offer: null}, true),'
		. 'pickFigures({price: 50, account_terms: {price: 0, price_exact: "0.004", discount_rate: 5}, offer: null}, true)]');

	if ($out !== null) {
		pg_assert_same(array(array('price' => '0.085', 'discount' => 0, 'offer' => 0), array('price' => '0.004', 'discount' => 0, 'offer' => 0)), $out);
	}

	$source = erp_account_reprice_test_source();
	pg_assert_contains('terms.price_exact ? priceInput(terms.price_exact)', $source);
	pg_assert_contains('comparedPrice(priceText)', $source);
}
