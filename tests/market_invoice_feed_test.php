<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order charged in a market's currency reaching the ERP and the
 * product feed: the invoice's currency and rate (erp_order_invoice_currency()
 * and the writer that uses it), and a feed priced in a market
 * (pg_product_feed_market_for(), pg_product_feed_market_prices(), the setup's
 * market_id and the item it gives).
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
require_once(__DIR__ . '/helpers/source_reader.php');

// The body of the order invoice writer, up to its closing brace.
function market_invoice_feed_test_writer($name = 'erp_invoice_from_order_locked')
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php'));
	$from = strpos($source, 'function ' . $name . '(');

	if ($from === false) {
		return '';
	}

	$to = strpos($source, "\n}\n", $from);

	return substr($source, $from, (($to === false) ? strlen($source) : $to) - $from);
}

// An order in the home currency, or stored before the columns, is home at 1;
// another is in its charged currency at its own rate, dated its day.
function test_market_invoice_currency_of_an_order()
{
	$home = erp_order_invoice_currency(array('charged_currency' => '', 'charged_rate' => '0'), 'TRY');
	pg_assert_same('TRY', $home['currency'], 'no charged currency is home');
	pg_assert_same(1.0, $home['rate'], 'at 1');
	pg_assert_same('base', $home['source'], 'source base');
	pg_assert_same('', $home['rate_date'], 'dated the issue day');
	pg_assert_same('', $home['error']);

	$old = erp_order_invoice_currency(array('total' => 100), 'TRY');
	pg_assert_same('TRY', $old['currency'], 'an order read before the columns is home');

	$same = erp_order_invoice_currency(array('charged_currency' => 'try', 'charged_rate' => '0'), 'TRY');
	pg_assert_same('TRY', $same['currency'], 'the home code is home');
	pg_assert_same('', $same['error']);

	$placed = mktime(12, 0, 0, 11, 20, 2026);
	$usd = erp_order_invoice_currency(array('charged_currency' => 'USD', 'charged_rate' => '34.12345678', 'order_date' => (string) $placed), 'TRY');
	pg_assert_same('USD', $usd['currency'], 'the charged currency');
	pg_assert_same(34.12345678, $usd['rate'], 'the order\'s rate, rounded to the eight places the ERP keeps');
	pg_assert_same('2026-11-20', $usd['rate_date'], 'dated the order\'s day');
	pg_assert_same('order', $usd['source']);
	pg_assert_same('', $usd['error']);

	$unknown = erp_order_invoice_currency(array('charged_currency' => 'EUR', 'charged_rate' => '0.00000000', 'order_date' => (string) $placed), 'TRY');
	pg_assert_same('EUR', $unknown['currency']);
	pg_assert_same('no_rate', $unknown['error'], 'a charged currency without a rate is refused, never priced at today\'s rate');

	$weak = erp_order_invoice_currency(array('charged_currency' => 'IDR', 'charged_rate' => '0.00006130'), 'USD');
	pg_assert_same(0.0000613, $weak['rate'], 'a weak currency keeps every digit of its rate');

	$tiny = erp_order_invoice_currency(array('charged_currency' => 'IDR', 'charged_rate' => '0.000000004'), 'TRY');
	pg_assert_same('no_rate', $tiny['error'], 'a rate the eight places cannot hold is no rate');
}

// The writer stores the order's currency and rate on the invoice, its base
// total at that rate, and posts the ledger and the gift card alike.
function test_market_invoice_writer_uses_the_order_currency()
{
	$body = market_invoice_feed_test_writer();
	pg_assert_true($body !== '', 'the writer is there');

	pg_assert_contains("erp_order_invoice_currency(\$order, erp_base_currency())", $body, 'the order\'s currency is read');
	pg_assert_contains("'money' => \$money,", $body, 'and handed to the row\'s writer');
	pg_assert_contains("'exchange_rate' => \$money['rate']", $body, 'the gift card credit converts at it');

	$row = market_invoice_feed_test_writer('erp_order_invoice_write');
	pg_assert_contains("currency = '\" . escape(\$head['money']['currency']) . \"'", $row, 'the invoice row\'s currency');
	pg_assert_contains("escape(erp_rate_text(\$head['money']['rate']))", $row, 'its rate');
	pg_assert_contains("exchange_rate_source = '\" . escape(\$head['money']['source']) . \"'", $row, 'its rate source');
	pg_assert_contains("erp_home_value((int) \$head['totals']['grand_total'], \$head['money']['rate'])", $row, 'the base total at the order\'s rate');
	pg_assert_contains("'exchange_rate' => \$head['money']['rate']", $row, 'the ledger debit converts alike');
	pg_assert_true(strpos($row, "currency = '\" . escape(erp_base_currency()) . \"'") === false, 'no longer always the home currency');

	$refusal = strpos($body, "\$money['error'] === 'no_rate'");
	$begin = strpos($body, 'erp_tx_begin(');
	pg_assert_true(($refusal !== false) && ($begin !== false) && ($refusal < $begin), 'an unknown rate is refused before the transaction');
}

// The gift card credit takes the invoice's currency and its reversal the
// credit's own.
function test_market_invoice_gift_card_currency()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

	pg_assert_contains("\$amount_base = \$foreign ? erp_home_allocation_read(\$invoice_id, \$amount, \$exchange_rate)['base'] : \$amount;", $source, 'the credit converts at the given rate');
	pg_assert_contains("'amount_base' => (int) \$credit['left_base'],", $source, 'the reversal takes back what is left of the base value');
	pg_assert_contains("\$credits[\$key]['left_base'] = (int) \$credit['amount_base'] - \$taken_base;", $source, 'all of it when no return gave any back');
	pg_assert_contains("'currency' => (string) \$credit['currency'],", $source, 'in the same currency');
}

// The market a feed is priced in: none, one that cannot price, one that can.
function test_market_feed_market_for()
{
	$markets = array(
		3 => array('id' => 3, 'currency_code' => 'EUR', 'rounding' => 'end99'),
		4 => array('id' => 4, 'currency_code' => 'TRY', 'rounding' => 'whole'),
		5 => array('id' => 5, 'currency_code' => 'GBP', 'rounding' => 'none'),
	);
	$rates = array('EUR' => '0.02700000', 'GBP' => '0');

	pg_assert_same(null, pg_product_feed_market_for(0, $markets, $rates, 'TRY'), '0 is the base currency');
	pg_assert_same(false, pg_product_feed_market_for(9, $markets, $rates, 'TRY'), 'a market that is not enabled fails the build');
	pg_assert_same(false, pg_product_feed_market_for(5, $markets, $rates, 'TRY'), 'a currency without a rate fails the build');

	pg_assert_same(array('id' => 3, 'currency' => 'EUR', 'rate' => 0.027, 'rounding' => 'end99', 'step' => 1), pg_product_feed_market_for(3, $markets, $rates, 'TRY'));
	pg_assert_same(array('id' => 4, 'currency' => 'TRY', 'rate' => 1.0, 'rounding' => 'whole', 'step' => 1), pg_product_feed_market_for('4', $markets, $rates, 'try'), 'a market in the base currency still rounds');
}

// A price and a sale price as the market charges them.
function test_market_feed_prices()
{
	$eur = array('id' => 3, 'currency' => 'EUR', 'rate' => 0.027, 'rounding' => 'end99');

	pg_assert_same(array('price' => 149900, 'sale_price' => 119900), pg_product_feed_market_prices(149900, 119900, null, null), 'no market: as they are');
	pg_assert_same(array('price' => 149900, 'sale_price' => null), pg_product_feed_market_prices('149900', null, null, null));

	// 1,499.00 TRY at 0.027 is 40.47 EUR, rounded up to 40.99.
	pg_assert_same(array('price' => 4099, 'sale_price' => null), pg_product_feed_market_prices(149900, null, null, $eur), 'converted and rounded by the rule');
	pg_assert_same(array('price' => 3500, 'sale_price' => null), pg_product_feed_market_prices(149900, null, 3500, $eur), 'the fixed price, never rounded');

	// An offer of 300.00 TRY off is 8.10 EUR.
	$amount = array(array('amount' => '30000', 'percentage' => '0', 'end_date' => '2030-01-31'));
	pg_assert_same(array('price' => 4099, 'sale_price' => 3289), pg_product_feed_market_prices(149900, 119900, null, $eur, $amount), 'an amount at the rate off the market price');
	pg_assert_same(array('price' => 3500, 'sale_price' => 2690), pg_product_feed_market_prices(149900, 119900, 3500, $eur, $amount), 'off the fixed price too');
	pg_assert_same(array('price' => 500, 'sale_price' => null), pg_product_feed_market_prices(149900, 119900, 500, $eur, $amount), 'an offer that leaves nothing is no sale price');
	pg_assert_same(array('price' => 3500, 'sale_price' => null), pg_product_feed_market_prices(149900, 119900, 3500, $eur, array()), 'no offer on the product, no sale price');
}

// The shop of the report: base USD, a market in EUR at 0.90 and one in JPY
// at 150, 100.10 with a fixed price. The feed took the converted saving off
// it (101.98); the cart takes the percentage of it (96.00).
function test_market_feed_sale_price_is_the_carts()
{
	$eur = array('id' => 2, 'currency' => 'EUR', 'rate' => 0.9, 'rounding' => 'none', 'step' => 1);
	$jpy = array('id' => 4, 'currency' => 'JPY', 'rate' => 150.37, 'rounding' => 'none', 'step' => 100);
	$percent = array(array('amount' => '0', 'percentage' => '20', 'end_date' => '2030-01-31'));
	$amount = array(array('amount' => '500', 'percentage' => '0', 'end_date' => '2030-01-31'));
	$both = array(array('amount' => '500', 'percentage' => '20', 'end_date' => '2030-01-31'));

	// One run, two markets, the same offer rows: neither leaves its currency
	// or its unit on them.
	foreach (array(1, 2) as $round) {
		pg_assert_same(array('price' => 12000, 'sale_price' => 9600), pg_product_feed_market_prices(10010, 8008, 12000, $eur, $percent), 'a percentage of the fixed price');
		pg_assert_same(array('price' => 9009, 'sale_price' => 7207), pg_product_feed_market_prices(10010, 8008, null, $eur, $percent));
		pg_assert_same(array('price' => 12000, 'sale_price' => 11550), pg_product_feed_market_prices(10010, 9510, 12000, $eur, $amount), '5.00 USD is 4.50 EUR');
		pg_assert_same(array('price' => 12000, 'sale_price' => 11550), pg_product_feed_market_prices(10010, 9510, 12000, $eur, $both), 'an offer with both takes the amount');

		// 100.10 is 15,052.04 yen; 20% off 15,052 is 12,041.6; 5.00 is 751.85.
		pg_assert_same(array('price' => 1505200, 'sale_price' => 1204200), pg_product_feed_market_prices(10010, 8008, null, $jpy, $percent), 'whole yen');
		pg_assert_same(array('price' => 1505200, 'sale_price' => 1430000), pg_product_feed_market_prices(10010, 9510, null, $jpy, $amount));
		pg_assert_same(array('price' => 1200100, 'sale_price' => 960100), pg_product_feed_market_prices(10010, 8008, 1200100, $jpy, $percent), '9,600.8 of the fixed price');
		pg_assert_same(array('price' => 1200100, 'sale_price' => 1124900), pg_product_feed_market_prices(10010, 9510, 1200100, $jpy, $amount), 'an amount off the fixed price');
	}
}

// Every rule and currency: the feed's figure is the one the pages and the
// cart work out from the same offers.
function test_market_feed_prices_follow_the_market_rule()
{
	$different = array();

	foreach (array(array('EUR', 0.9), array('JPY', 150.37), array('USD', 1)) as $currency) {
		foreach (array('none', 'whole', 'end99') as $rule) {
			$market = array('id' => 2, 'currency' => $currency[0], 'rate' => $currency[1], 'rounding' => $rule, 'step' => pg_currency_minor_step($currency[0]));
			$state = pg_market_cart_state_for(2, $currency[0], $currency[1], $rule, 'USD');

			foreach (array(99, 10010, 599950) as $base) {
				foreach (array(null, 12000, 2000000) as $fixed) {
					foreach (array(array(array(0, 20)), array(array(500, 0)), array(array(2100, 0), array(0, 20))) as $rows) {
						$offers = array();

						foreach ($rows as $row) {
							$offers[] = array('amount' => $row[0], 'percentage' => $row[1], 'end_date' => '');
						}

						$cart = pg_market_product_price_for($state, $base, $fixed, $offers);
						$feed = pg_product_feed_market_prices($base, null, $fixed, $market, $offers);
						$sale = (($cart['price'] > 0) && ($cart['price'] < $cart['list'])) ? $cart['price'] : null;

						if ($feed !== array('price' => $cart['list'], 'sale_price' => $sale)) {
							$different[] = json_encode(array($currency, $rule, $base, $fixed, $rows, $feed, $cart));
						}
					}
				}
			}
		}
	}

	pg_assert_same(array(), $different);
}

// The best offer in base (21.00 off 100.10) is not the best on a fixed
// 120.00 (20% off): the dates are those of the offer that gives the price.
function test_market_feed_sale_end_of_the_winning_offer()
{
	$eur = array('id' => 2, 'currency' => 'EUR', 'rate' => 0.9, 'rounding' => 'none', 'step' => 1);
	$near = date('Y-m-d', strtotime('+3 days'));
	$far = date('Y-m-d', strtotime('+10 days'));
	$offers = array(
		array('amount' => '2100', 'percentage' => '0', 'end_date' => $near),
		array('amount' => '0', 'percentage' => '20', 'end_date' => $far),
	);
	$now = time();

	pg_assert_same(array('price' => 12000, 'sale_price' => 9600, 'sale_window' => pg_product_feed_sale_window($far, $now)),
		pg_product_feed_priced(10010, 7910, $near, 12000, $eur, $offers, $now));
	pg_assert_same(array('price' => 9009, 'sale_price' => 7119, 'sale_window' => pg_product_feed_sale_window($near, $now)),
		pg_product_feed_priced(10010, 7910, $near, null, $eur, $offers, $now), 'converted, the amount stays best');
	pg_assert_same(array('price' => 10010, 'sale_price' => 7910, 'sale_window' => pg_product_feed_sale_window($near, $now)),
		pg_product_feed_priced(10010, 7910, $near, 12000, null, $offers, $now), 'no market: the base figures as they came');
	pg_assert_same(array('price' => 12000, 'sale_price' => null, 'sale_window' => null),
		pg_product_feed_priced(10010, null, '', 12000, $eur, array(), $now), 'no sale price, no dates');
	// An amount above the base price leaves nothing there, yet something of
	// a higher fixed price.
	pg_assert_same(3900, pg_product_feed_priced(10010, 0, $near, 12000, $eur, array(array('amount' => '9000', 'percentage' => '0', 'end_date' => $near)), $now)['sale_price']);
}

// The daily build and the push read the offers the same way and price
// through one function, and the rows are kept for a job, which is a visitor
// in no market.
function test_market_feed_offers_reach_the_build_and_the_push()
{
	foreach (array('fn/product_feeds.php', 'api/outbound/connectors/merchant_center.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/' . $file);
		pg_assert_contains('pg_market_visitor_offers(false)', $source, $file);
	}

	pg_assert_contains('pg_product_feed_priced(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/merchant_center_push.php'));

	$ecommerce = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_contains("    }\n    pg_market_visitor_offers(\$for_member, \$product_offers);", $ecommerce, 'kept on every site');
}

// The item a product becomes in a market's feed.
function test_market_feed_item()
{
	$product = array(
		'id' => '12', 'name' => 'CHR-01', 'title' => '', 'short_description' => 'Chair',
		'full_description' => '', 'meta_description' => '', 'price' => '149900',
		'image_name' => 'chair.jpg', 'address_name' => 'chair', 'selection_type' => 'quantity',
		'recurring' => '0', 'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0',
		'gtin' => '', 'brand' => 'Kodpen', 'mpn' => '', 'google_product_category' => '',
	);
	$site = array('base_url' => 'https://shop.example/', 'detail_page' => 'product', 'currency' => 'EUR', 'default_brand' => '',
		'market' => array('id' => 3, 'currency' => 'EUR', 'rate' => 0.027, 'rounding' => 'end99'));

	list($sale_window, $item) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($product, $site) {
		$end = date('Y-m-d', strtotime('+5 days'));

		return array(pg_product_feed_sale_window($end, time()), pg_product_feed_item($product, array('sale_price' => 119900, 'fixed_price' => 3500,
			'offers' => array(array('amount' => '0', 'percentage' => '20', 'end_date' => $end))), $site));
	});
	pg_assert_same(3500, $item['price'], 'the fixed price');
	pg_assert_same(2800, $item['sale_price'], '20% off the fixed price');
	pg_assert_same($sale_window, $item['sale_window'], 'the last day of that offer');
	pg_assert_same('EUR', $item['currency']);
	pg_assert_same('35.00 EUR', pg_product_feed_money($item['price'], $item['currency']));

	unset($site['market']);
	$site['currency'] = 'TRY';
	$base = pg_product_feed_item($product, array('sale_price' => 119900), $site);
	pg_assert_same(149900, $base['price'], 'no market: the base price, as before');
	pg_assert_same(119900, $base['sale_price']);
}

// The setup keeps market_id, a save takes only a market the card offered,
// and a build with a market that cannot price says why.
function test_market_feed_setup()
{
	pg_assert_same(0, pg_product_feed_settings_parse('')['market_id'], 'none stored is the base currency');
	pg_assert_same(3, pg_product_feed_settings_parse('{"market_id":"3"}')['market_id']);
	pg_assert_same(0, pg_product_feed_settings_parse('{"market_id":-2}')['market_id'], 'never below 0');
	pg_assert_same(3, pg_product_feed_settings_options(pg_product_feed_settings_parse('{"market_id":3}'))['market_id'], 'passed to the build');

	$choices = array(3 => 'Europe (EUR)');
	pg_assert_same(3, pg_product_feed_posted_market('3', $choices));
	pg_assert_same(0, pg_product_feed_posted_market('7', $choices), 'a market not offered');
	pg_assert_same(0, pg_product_feed_posted_market('0', $choices));
	pg_assert_same(0, pg_product_feed_posted_market(array('3'), $choices), 'not a scalar');
	pg_assert_same(0, pg_product_feed_posted_market('3x', $choices));

	pg_assert_true(pg_product_feed_error_text('no_market') !== pg_product_feed_error_text('unknown_code'), 'no_market has its own text');

	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.save.php');
	pg_assert_contains("pg_product_feed_posted_market(post_value('product_feed_market_id'), pg_product_feed_market_choices())", $save, 'the save checks the posted market');
}
