<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the offers of a placed order on its designed page (the Order
 * View widget): the order's offers named in the receipt's order and words,
 * the price an offer lowered beside the line's own, the Discount row only
 * where the order has a discount of its own. The shop sells in euro.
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

function _order_page_offers_designer()
{
	return pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// The order view's starter, from its case to the next one.
function _order_page_offers_starter()
{
	$source = _order_page_offers_designer();
	$start = strpos($source, "            case 'order_view': {\n                // Order view ");
	pg_assert_true($start !== false, 'the starter is found');
	$end = strpos($source, "\n            case '", $start + 10);
	return substr($source, $start, $end - $start);
}

// The receipt's order: the lines' offers recipient by recipient, a
// recipient's own (free shipping) after its lines, the order's last; each
// once, whichever way it was earned.
function test_order_page_offers_in_the_receipts_order()
{
	$line = function ($offer, $ship_to = 0) { return array('offer_id' => (string) $offer, 'ship_to_offer_id' => (string) $ship_to); };
	pg_assert_same(array(4, 7, 9, 2), pg_sw_list_order_applied_offer_ids(array($line(4, 7), $line(0, 7), $line(4, 7), $line(9)), 2));
	pg_assert_same(array(3), pg_sw_list_order_applied_offer_ids(array($line(0), $line(0)), 3), 'a discount on the order alone');
	pg_assert_same(array(5), pg_sw_list_order_applied_offer_ids(array($line(5)), 5), 'named once');
	pg_assert_same(array(6), pg_sw_list_order_applied_offer_ids(array($line(0, 6)), 0), 'free shipping alone');
	pg_assert_same(array(1, 8, 2, 9), pg_sw_list_order_applied_offer_ids(array($line(1, 8), $line(2, 9)), 0), 'two recipients');
	pg_assert_same(array(), pg_sw_list_order_applied_offer_ids(array($line(0), array('offer_id' => null, 'ship_to_offer_id' => null)), 0), 'none');
	pg_assert_same(array(), pg_sw_list_order_applied_offers(0), 'no order, no query');
}

// An offer that ended or was switched off after the purchase was applied to
// the order all the same: only the cart's reader asks for enabled ones.
function test_order_page_offers_name_an_ended_offer()
{
	$source = pg_test_function_source('pg_sw_list_order_applied_offers');
	pg_assert_contains('SELECT id, code, description FROM offers', $source);
	pg_assert_same(false, strpos($source, 'enabled'), 'no question about the offer\'s status');
	$cart = pg_test_function_source('pg_sw_list_checkout_applied_offers');
	pg_assert_contains("status = 'enabled'", $cart, 'a cart names what still applies');
}

// The price before the offer, as the receipt decides it: none without an
// offer, none in a currency the shop's price is not in.
function test_order_page_original_price_follows_the_receipt()
{
	$order = array('status' => 'complete', 'order_date' => 1790000000);
	$line = array('product_id' => 0, 'product_price' => 5000, 'price' => 4000, 'discounted_by_offer' => 0);
	pg_assert_same(null, pg_sw_order_item_was_minor($order, $line, '', 'EUR'), 'no offer on the line');
	$line['discounted_by_offer'] = 1;
	pg_assert_same(null, pg_sw_order_item_was_minor($order, $line, 'KWD', 'EUR'), 'an order of a market in dinar');
	// The base currency is a constant of the request: a process of its own.
	$code = "define('BASE_CURRENCY_CODE', 'EUR'); require '" . PG_FUNCTIONS_DIR . "/functions.php'; pg_widget_load('order_lists');"
		. ' $cart = array("status" => "incomplete", "order_date" => 0);'
		. ' $line = array("product_id" => 0, "product_price" => 5000, "price" => 4000, "discounted_by_offer" => 1);'
		. ' echo json_encode(array(pg_sw_order_item_was_minor($cart, $line, "", "EUR"), pg_sw_order_item_was_minor($cart, $line, "EUR", "EUR"),'
		. ' pg_sw_order_item_was_minor($cart, array("product_price" => 4000) + $line, "", "EUR")));';
	pg_assert_same('[5000,5000,null]', trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code))), 'struck through; the shop\'s own currency by name; never a price that is not higher');
}

// A "cheapest" result, whichever of its kinds, frees some pieces and spreads
// them over the line: the list price is struck before the spread one, and the
// offer is found by the line's offer_id, its kind never asked.
function test_order_page_original_price_of_a_cheapest_result()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php');
	$recorded = array('price' => 1000, 'currency' => 'EUR');
	foreach (array('cheapest' => 1, 'cheapest_each' => 2, 'cheapest_group' => 1, 'cheapest_group_each' => 2) as $target => $pieces) {
		$action = array('discount_product_target' => $target);
		$price = pg_offer_spread_unit_price(1000, 6, 0, pg_offer_action_discounted_units($action, 6, $pieces));
		pg_assert_same($pieces === 2 ? 666 : 833, $price, $target);
		$was = pg_order_line_original_from('complete', 1000, $price, $recorded, 'EUR');
		pg_assert_same(1000, pg_order_line_was_minor_for((int) $was, $price, (int) $was > $price, false), $target . ': the list price is struck');
	}
	pg_assert_same(1000, pg_order_line_original_from('complete', 1000, 0, $recorded, 'EUR'), 'every piece free');
	pg_assert_same(false, strpos(pg_test_function_source('pg_sw_order_item_was_minor') . pg_test_function_source('pg_sw_list_order_applied_offers'), 'discount_product_target'), 'the kind is not asked');
}

// The list, its row value and the flag, in the editor and on the page.
function test_order_page_offers_list_and_tokens()
{
	$sources = pg_sw_kind_lists('order_view');
	pg_assert_true(isset($sources['order.offers']), 'the order page lists its offers');
	pg_assert_same(array('__offer_code', '__offer_text'), array_column($sources['order.offers']['tokens'], 0));
	pg_assert_contains('__item_original_price', array_column($sources['order.items']['tokens'], 0));
	$row = pg_sw_list_order_item_row(array('id' => 1, 'unit_price' => '€40.00', 'original_price' => '€50.00'));
	pg_assert_same('€50.00', $row['__item_original_price']);
	$row = pg_sw_list_order_item_row(array('id' => 1, 'unit_price' => '€40.00'));
	pg_assert_same('', $row['__item_original_price'], 'a line no offer lowered');
	pg_assert_same(array(array('__offer_code' => 'SPRING', '__offer_text' => 'Spring sale'), array('__offer_code' => 'GIFT', '__offer_text' => 'GIFT')),
		pg_sw_list_offer_rows(array(array('code' => 'SPRING', 'description' => 'Spring sale'), array('code' => 'GIFT', 'description' => ''), array('code' => '', 'description' => ''))));
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("'has_applied_offers'       => \$_ov_offer_rows !== array(),", $source);
	pg_assert_contains("'__item_original_price'    => h(\$item['original_price']),", $source);
	$designer = _order_page_offers_designer();
	pg_assert_contains("['has_applied_offers',      _sdT('Offers were applied to the order')],", $designer);
	pg_assert_contains("listSource: 'order.offers'", $designer);
}

// The starter: the discount row, the struck price and the offers stand only
// where there is one.
function test_order_page_starter_shows_the_offers()
{
	$starter = _order_page_offers_starter();
	pg_assert_contains("totalRow(_sdT('Discount'),     '__order_discount',  'text-success', 'has_discount')", $starter);
	pg_assert_contains("_bindings: { eo_visible_if: 'has_applied_offers' }", $starter);
	pg_assert_contains("createNode('loop_area', { source: 'order.offers' }", $starter);
	pg_assert_contains("_bindings: { show_if: '__item_original_price' }", $starter);
	pg_assert_true(strpos($starter, "'__item_original_price'") < strpos($starter, "text: '__item_price'"), 'the old price before the new one');
}

// A category's button opens it: it says so, and not that something unfolds.
function test_catalog_open_caption_is_view()
{
	$source = _order_page_offers_designer();
	pg_assert_same(false, strpos($source, "_labelExpand: _sdT('Expand')"), 'the starter');
	pg_assert_same(0, preg_match('/_labelExpand[^\n]*_sdT\(\'Expand\'\)/', $source), 'the binding panel');
	pg_assert_contains("_labelExpand: _sdT('View')", $source);
}
