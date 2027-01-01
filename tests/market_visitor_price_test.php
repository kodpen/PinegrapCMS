<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the pages print for a product in the visitor's market
 * (includes/fn/market_prices.php): the pair of prices shown, a group's
 * range, the quantity prices and the reference price.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once dirname(__DIR__) . '/pinegrap/includes/erp/storefront.php';

// Outside a market every figure goes through as it came.
function test_market_visitor_price_no_market()
{
	pg_assert_same(null, pg_market_visitor_state());
	pg_assert_same(null, pg_market_visitor_price(5, 10010));
	pg_assert_same(array('list' => 10010, 'price' => 8008, 'market' => false), pg_product_price_shown(5, 10010, 8008));
	pg_assert_same(array('list' => 10010, 'price' => 10010, 'market' => false), pg_product_price_shown(5, 10010, null));

	$range = array('smallest_price' => 1, 'largest_price' => 2, 'original_price' => 3, 'market' => null);
	pg_assert_same($range, pg_price_range_shown($range));
}

// A pair to print: the list price is struck through only above the price,
// so an agreed price above the fixed one stands alone, as in the cart.
function test_market_visitor_price_pair()
{
	pg_assert_same(array('list' => 12000, 'price' => 9600), pg_market_price_pair(array('list' => 12000, 'price' => 9600, 'source' => 'offer')));
	pg_assert_same(array('list' => 12000, 'price' => 12000), pg_market_price_pair(array('list' => 12000, 'price' => 12000, 'source' => 'list')));
	pg_assert_same(array('list' => 13000, 'price' => 13000), pg_market_price_pair(array('list' => 12000, 'price' => 13000, 'source' => 'account')));
}

// The range compares the market's prices: the cheapest product in base can
// be the dearest one there.
function test_market_visitor_price_range()
{
	$range = array(
		'smallest_price' => 5000, 'largest_price' => 10010, 'original_price' => 10010,
		'market' => array('smallest_price' => 4500, 'largest_price' => 12000, 'original_price' => 0, 'discounted' => false),
		'discounted_products_exist' => true, 'number_of_products' => 2,
	);
	$shown = pg_price_range_shown($range);

	pg_assert_same(array(4500, 12000, 0, false, 2), array($shown['smallest_price'], $shown['largest_price'], $shown['original_price'], $shown['discounted_products_exist'], $shown['number_of_products']));
	pg_assert_same(array('smallest_price' => 4500, 'largest_price' => 12000, 'original_price' => 12000, 'discounted' => true),
		pg_market_range_with(pg_market_range_with(null, array('list' => 4500, 'price' => 4500)), array('list' => 12000, 'price' => 12000), 12000, true));
	pg_assert_same(array('smallest_price' => 9600, 'largest_price' => 9600, 'original_price' => 12000, 'discounted' => true),
		pg_market_range_with(null, array('list' => 12000, 'price' => 9600)));
}

// Quantity prices: the amounts at the rate, the percentages off the list
// price of the market, in the currency's unit.
function test_market_visitor_quantity_offers()
{
	$eur = pg_market_cart_state_for(2, 'EUR', 0.9, 'end99', 'USD');
	$offers = array(array('quantity' => 5, 'amount' => '1000', 'percentage' => '0'), array('quantity' => 10, 'amount' => '0', 'percentage' => '20'));

	pg_assert_same($offers, pg_market_offers_for(null, $offers, 12000));
	pg_assert_same(array(array('quantity' => 5, 'price' => 11100), array('quantity' => 10, 'price' => 9600)),
		pg_offer_quantity_break_rows(pg_market_offers_for($eur, $offers, 12000), 12000, 12000));

	$yen = pg_market_cart_state_for(4, 'JPY', 150, 'none', 'USD');
	pg_assert_same(array(array('quantity' => 10, 'price' => 1330000)),
		pg_offer_quantity_break_rows(pg_market_offers_for($yen, array(array('quantity' => 10, 'percentage' => '33.333')), 1995000), 1995000, 1995000), 'whole yen');
}

// A product sold at its converted price keeps the base figures of its lowest
// and its compare-at price; its current price is the one the page shows. A
// fixed price has a history of its own (tests/market_price_history_test.php).
function test_market_visitor_reference()
{
	$lowest = array('price' => 8000, 'kind' => 'lowest', 'days' => 30);
	$current = array('price' => 8008, 'kind' => 'current', 'days' => 30);
	$manual = array('price' => 13000, 'kind' => 'manual', 'days' => 0);

	pg_assert_same($lowest, pg_market_reference_for($lowest, 7279));
	pg_assert_same(array('price' => 7279, 'kind' => 'current', 'days' => 30, 'market' => true), pg_market_reference_for($current, 7279));
	pg_assert_same($manual, pg_market_reference_for($manual, 7279));
}

// The rows a page's script reads are the visitor's: base figures outside a
// market, where the script converts them, and at rate 1 in one.
function test_market_visitor_js_products()
{
	$products = array(array('id' => 5, 'price' => 10010, 'name' => 'A'));

	pg_assert_same(array('products' => $products, 'discounted' => array(5 => 8008)), pg_market_js_products($products, array(5 => 8008)));

	$run = pg_test_market_page('$r = pg_market_js_products(array(array("id" => 5, "price" => 10010, "name" => "A"), array("id" => 6, "price" => 5000)), array(5 => 8008)); echo json_encode(array($r, pg_market_js_rate()));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(
		'products' => array(array('id' => 5, 'price' => 12000, 'name' => 'A'), array('id' => 6, 'price' => 4500)),
		'discounted' => array(5 => 9600),
	), '1'), $run);
}

// The structured data names the market's price and currency, with the end of
// the offer that gives it.
function test_market_visitor_jsonld_price()
{
	$call = 'echo json_encode(pg_product_jsonld_price(5, 10010, 8008, "2099-12-31", "2026-12-23"));';
	$run = pg_test_market_page($call);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('cents' => 9600, 'currency' => 'EUR', 'valid_until' => '2030-01-31'), $run);
	pg_assert_same(array('cents' => 8008, 'currency' => 'USD', 'valid_until' => '2099-12-31'), pg_test_market_page($call, 0), 'outside a market as before');
}

// The Product block of a designed product page: the figures of the visitor's
// market, the end of the offer that gives the price, the base price outside a
// market, and no offer at all for a donation with an open amount.
function test_market_visitor_designed_product_jsonld()
{
	$call = str_replace('pg_page_offer_prices', 'test_offer_prices', pg_test_function_source('_pg_build_product_jsonld')) . '
function _pg_product_rss_title($product) { return "Chair"; }
function _pg_product_rss_description($product) { return ""; }
function pg_catalog_product_open_amount($product) { return $product["selection_type"] === "donation"; }
function pg_product_feed_gtin($value) { return ""; }
function test_offer_prices($member, &$ends) { $ends = array(5 => "2099-12-31"); return array(5 => 8008); }
$row = array("name" => "CHR", "price" => 10010, "selection_type" => "quantity", "image_name" => "");
$shown = array();
foreach (array("offer" => array("id" => 5), "plain" => array("id" => 6), "open" => array("id" => 5, "selection_type" => "donation")) as $key => $own) {
	$block = _pg_build_product_jsonld($own + $row, "https://shop.example/chair");
	$offer = isset($block["offers"]) ? $block["offers"] : array();
	$shown[$key] = array($offer["priceCurrency"] ?? "", $offer["price"] ?? "", $offer["priceValidUntil"] ?? "");
}
echo json_encode($shown);';
	$run = pg_test_market_page($call);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'offer' => array('EUR', '96.00', '2030-01-31'),
		'plain' => array('EUR', '90.09', ''),
		'open' => array('', '', ''),
	), $run, 'in the euro market');
	pg_assert_same(array(
		'offer' => array('USD', '80.08', '2099-12-31'),
		'plain' => array('USD', '100.10', ''),
		'open' => array('', '', ''),
	), pg_test_market_page($call, 0), 'in no market');
}

// Both site searches print the figures of the visitor's market: a printer
// that converts would name the base price of a product with a fixed one.
function test_market_visitor_site_search_prints_market_figures()
{
	$widgets = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$start = strpos($widgets, 'function _pg_sw_search_catalog_details(');
	$codes = array(
		'classic' => file_get_contents(PG_FUNCTIONS_DIR . '/get_search_results.php'),
		'designed' => substr($widgets, $start, strpos($widgets, "\nfunction _pg_sw_search_collect_one(", $start) - $start),
	);

	foreach ($codes as $name => $code) {
		pg_assert_true(strpos($code, 'prepare_price_for_output(') === false, $name);
		pg_assert_contains('pg_product_price_output(', $code, $name);
		pg_assert_contains('pg_price_range_shown(', $code, $name);
	}
}

// Runs $body in a fresh PHP as a visitor of market $market (EUR at 0.90, 0
// for none): product 5 is fixed at 120.00 there and has 20% off. Returns
// what it printed as JSON, or null when PHP cannot be started again.
function pg_test_market_page($body, $market = 2)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgmarket');
	$base = PG_FUNCTIONS_DIR . '/includes/';
	$script = '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
define("PG_ERP_ENTRY", true);
define("VISITOR_MARKET_ID", ' . (int) $market . ');
define("VISITOR_MARKET_ROUNDING", "none");
define("VISITOR_CURRENCY_CODE", "EUR");
define("VISITOR_CURRENCY_EXCHANGE_RATE", 0.9);
define("BASE_CURRENCY_CODE", "USD");
function db_items($sql) { return (strpos($sql, "FROM market_prices") !== false) ? array(array("product_id" => 5, "price" => 12000)) : array(); }
function db_value($sql) { return ""; }
function db_page_items($sql) { return db_items($sql); }
function pg_schema_has($table, $column = null) { return true; }
function e($value) { return $value; }
';

	foreach (array('fn/config_text.php', 'fn/order_currency.php', 'fn/markets.php', 'fn/ecommerce.php', 'fn/market_cart.php', 'fn/market_prices.php', 'fn/markets_site.php', 'fn/preorder.php', 'fn/seo.php', 'fn/shop_country.php', 'fn/tax_inside.php', 'fn/tax_note.php', 'fn/unit_price.php', 'erp/storefront.php') as $name) {
		$script .= 'require_once ' . var_export($base . $name, true) . ";\n";
	}

	$script .= 'foreach (array(true, false) as $member) { pg_market_visitor_offers($member, array(5 => array(array("amount" => 0, "percentage" => 20, "end_date" => "2030-01-31")))); }' . "\n" . $body;
	file_put_contents($file, $script);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);
	$answer = json_decode((string) end($lines), true);

	pg_assert_true(($code === 0) && is_array($answer), implode("\n", $lines));

	return $answer;
}
