<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of includes/fn/merchant_center_push.php: the item
 * a product is pushed as, the product input with the account's switches, how
 * an answer is classified, the listing state read from a product, the account
 * credentials and the mapping difference against the feed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

function test_merchant_push_item()
{
	$product = array('id' => '7', 'price' => '12990', 'enabled' => '1', 'out_of_stock' => '0',
		'inventory' => '1', 'inventory_quantity' => '3', 'backorder' => '0');

	pg_assert_same(array('id' => '7', 'price' => 12990, 'sale_price' => 9990, 'sale_window' => null, 'unit_pricing' => null, 'currency' => 'TRY', 'availability' => 'in_stock'),
		pg_merchant_push_item($product, 9990, 'try'));

	pg_assert_same(null, pg_merchant_push_item($product, 12990, 'TRY')['sale_price'], 'an offer that does not undercut is no sale price');
	pg_assert_same(null, pg_merchant_push_item($product, null, 'TRY')['sale_price']);

	$product['inventory_quantity'] = '0';
	pg_assert_same('out_of_stock', pg_merchant_push_item($product, null, 'TRY')['availability']);

	$product['backorder'] = '1';
	pg_assert_same('backorder', pg_merchant_push_item($product, null, 'TRY')['availability'], 'back orders keep selling, as in the feed');

	$product['inventory'] = '0';
	pg_assert_same('in_stock', pg_merchant_push_item($product, null, 'TRY')['availability'], 'an untracked product is in stock');

	$product['out_of_stock'] = '1';
	$product['backorder'] = '0';
	pg_assert_same('out_of_stock', pg_merchant_push_item($product, null, 'TRY')['availability'], 'flagged out of stock');

	// The flag is set at zero stock whether or not back orders are taken; a
	// product that keeps selling (back order, pre-order) stays offered.
	$product['inventory'] = '1';
	$product['inventory_quantity'] = '0';
	$product['backorder'] = '1';
	pg_assert_same('backorder', pg_merchant_push_item($product, null, 'TRY')['availability'], 'flagged at zero stock but taking back orders');
	pg_assert_same('IN_STOCK', pg_merchant_push_input(pg_merchant_push_item($product, null, 'TRY'), 'tr', 'TR', false, true)['productAttributes']['availability']);

	$product['out_of_stock'] = '0';
	$product['enabled'] = '0';
	pg_assert_same('out_of_stock', pg_merchant_push_item($product, null, 'TRY')['availability'], 'switched off in the shop');
}

// A feed priced in a market (Product Feeds "Market") is pushed with the
// feed's market price and currency, not the base price in the base currency:
// Google refuses a price whose currency is not the feed's, and a pushed base
// figure would stand for the market price until the next push.
function test_merchant_push_item_in_feed_market()
{
	$product = array('id' => '7', 'price' => '10000', 'enabled' => '1', 'out_of_stock' => '0',
		'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0');
	$market = array('id' => 2, 'currency' => 'EUR', 'rate' => '0.5', 'rounding' => 'none');

	$end = date('Y-m-d', strtotime('+3 days'));
	$offers = array(array('amount' => '0', 'percentage' => '20', 'end_date' => $end));

	$item = pg_merchant_push_item($product, 8000, 'TRY', null, $market, '', $offers);
	pg_assert_same('EUR', $item['currency']);
	pg_assert_same(5000, $item['price']);
	pg_assert_same(4000, $item['sale_price'], 'the offer keeps its discount in the market');

	$fixed = pg_merchant_push_item($product, null, 'TRY', 5500, $market);
	pg_assert_same(5500, $fixed['price'], 'the product\'s fixed price in the market wins');
	pg_assert_same(null, $fixed['sale_price']);

	// 20% off the fixed price, not the converted 10.00 off it, and the day
	// that offer ends: what the feed writes for the same product.
	list($sale, $sale_window, $feed) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($product, $market, $offers, $end) {
		return array(pg_merchant_push_item($product, 8000, 'TRY', 5500, $market, '', $offers), pg_product_feed_sale_window($end, time()),
			pg_product_feed_priced(10000, 8000, '', 5500, $market, $offers, time()));
	});
	pg_assert_same(4400, $sale['sale_price']);
	pg_assert_same($sale_window, $sale['sale_window']);

	pg_assert_same($feed, array_intersect_key($sale, $feed), 'the same figures the feed writes');
}

// The offer's last day goes with its price, so Merchant Center ends the sale
// itself instead of showing it until the next daily push.
function test_merchant_push_sale_dates()
{
	$product = array('id' => 7, 'price' => 12990, 'enabled' => 1, 'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 0, 'out_of_stock' => 0);
	$end = date('Y-m-d', strtotime('+3 days'));
	list($today, $item) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($product, $end) {
		return array(strtotime('today'), pg_merchant_push_item($product, 9990, 'TRY', null, null, $end));
	});
	$dates = pg_merchant_push_input($item, 'tr', 'TR', true, true)['productAttributes']['salePriceEffectiveDate'];

	pg_assert_same($today, strtotime($dates['startTime']));
	pg_assert_same(strtotime($end . ' 23:59:59') + 1, strtotime($dates['endTime']), 'the last day counts whole');
	pg_assert_same(false, isset(pg_merchant_push_input($item, 'tr', 'TR', false, true)['productAttributes']['salePriceEffectiveDate']), 'no price, no dates');

	$open = pg_merchant_push_item($product, 9990, 'TRY', null, null, '2099-12-31');
	pg_assert_same(false, isset(pg_merchant_push_input($open, 'tr', 'TR', true, true)['productAttributes']['salePriceEffectiveDate']), 'an offer with no end');
	pg_assert_same(null, pg_merchant_push_item($product, 12990, 'TRY', null, null, $end)['sale_window'], 'no sale price, no dates');
}

function test_merchant_push_input_switches()
{
	$item = array('id' => '7', 'price' => 12990, 'sale_price' => 9990, 'currency' => 'TRY', 'availability' => 'in_stock');

	$both = pg_merchant_push_input($item, 'tr-TR', 'TR', true, true);
	pg_assert_same(array('price', 'salePrice', 'availability'), array_keys($both['productAttributes']));
	pg_assert_same('7', $both['offerId']);
	pg_assert_same('tr', $both['contentLanguage']);

	$price_only = pg_merchant_push_input($item, 'tr', 'TR', true, false);
	pg_assert_same(array('price', 'salePrice'), array_keys($price_only['productAttributes']));

	$stock_only = pg_merchant_push_input($item, 'tr', 'TR', false, true);
	pg_assert_same(array('availability'), array_keys($stock_only['productAttributes']));
	pg_assert_same('IN_STOCK', $stock_only['productAttributes']['availability']);

	pg_assert_same(null, pg_merchant_push_input($item, 'tr', 'TR', false, false), 'nothing to say');
}

function test_merchant_push_verdict()
{
	pg_assert_same('ok', pg_merchant_push_verdict(200));
	pg_assert_same('refused', pg_merchant_push_verdict(400));
	pg_assert_same('refused', pg_merchant_push_verdict(422));
	pg_assert_same('account', pg_merchant_push_verdict(403), 'no access to the account: every product would be refused alike');
	pg_assert_same('account', pg_merchant_push_verdict(404), 'the update source or the account is gone');
	pg_assert_same('later', pg_merchant_push_verdict(429));
	pg_assert_same('later', pg_merchant_push_verdict(408));
	pg_assert_same('later', pg_merchant_push_verdict(401), 'a token being renewed is tried again');
	pg_assert_same('later', pg_merchant_push_verdict(503));
	pg_assert_same('later', pg_merchant_push_verdict(0), 'no answer at all');
}

function test_merchant_listing_state()
{
	pg_assert_same(array('state' => 'unknown'), pg_merchant_listing_state(null, 'tr~TR~7'));

	pg_assert_same(array('state' => 'approved', 'content_id' => 'tr~TR~7'), pg_merchant_listing_state(array(
		'name'          => 'accounts/1/products/tr~TR~7',
		'productStatus' => array('itemLevelIssues' => array(
			array('code' => 'missing_gtin', 'severity' => 'DEMOTED', 'description' => 'Missing GTIN'),
		)),
	), 'tr~TR~7'), 'a demoted product still shows');

	pg_assert_same(array('state' => 'rejected', 'reasons' => array('Invalid image [image link]', 'Price mismatch')), pg_merchant_listing_state(array(
		'name'          => 'accounts/1/products/tr~TR~7',
		'productStatus' => array('itemLevelIssues' => array(
			array('code' => 'missing_gtin', 'severity' => 'DEMOTED', 'description' => 'Missing GTIN'),
			array('code' => 'image', 'severity' => 'DISAPPROVED', 'description' => 'Invalid image [image link]'),
			array('code' => 'price', 'severity' => 'DISAPPROVED', 'description' => 'Price mismatch'),
		)),
	), 'tr~TR~7'));
}

function test_merchant_account_credentials()
{
	$state = pg_merchant_state_parse(array('connection_id' => 4, 'account' => '123', 'country' => 'TR',
		'supplement' => 'accounts/123/dataSources/9'));

	pg_assert_same(array('connection_id' => 4, 'account' => '123', 'country' => 'TR'), pg_merchant_account_credentials($state));

	$state['supplement'] = '';
	pg_assert_same(null, pg_merchant_account_credentials($state), 'no update source, nothing to push to');

	pg_assert_same(null, pg_merchant_account_credentials(pg_merchant_state_parse(null)));

	$moved = pg_merchant_state_parse(array('connection_id' => 4, 'account' => '123', 'country' => 'DE', 'feed_label' => 'TR',
		'supplement' => 'accounts/123/dataSources/9'));
	pg_assert_same('TR', pg_merchant_account_credentials($moved)['country'], 'pushes name the registered source\'s label, not a later country');
}

function test_merchant_map_diff()
{
	pg_assert_same(array('add' => array(3, 9), 'remove' => array(5)),
		pg_merchant_map_diff(array(1, 5, 7), array(1, 3, 7, 9, 3)));

	pg_assert_same(array('add' => array(), 'remove' => array()), pg_merchant_map_diff(array(2), array('2')));
	pg_assert_same(array('add' => array(), 'remove' => array(1, 2)), pg_merchant_map_diff(array(1, 2), array()));
}
