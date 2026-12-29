<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the prices the designed catalog pages show in a market
 * (includes/fn/widgets_catalog.php): a product's fixed price on the detail
 * page, a cross-sell card, a group's card and a bundle's saving, the price
 * the listing sorts and filters by, and the same output as before for a
 * visitor in no market.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Product 5 costs 100.10 USD, is fixed at 120.00 EUR and has 20% off: 96.00
// everywhere, the figures a script reads among them.
function test_market_designed_price_shown_on_the_detail_page()
{
	$run = pg_test_designed_market('$s = pg_product_price_shown(5, 10010, 8008); echo json_encode(array(
		html_entity_decode(strip_tags(_civ_price_shown($s["list"], $s["price"], "E")), ENT_QUOTES, "UTF-8"),
		_civ_layout_values(array("id" => 5, "price" => 10010, "name" => "A", "short_description" => "Mug", "inventory" => 0), array(), array(), "", "E")["__product_line"],
	));');

	if ($run === null) {
		return;
	}

	pg_assert_contains('120', $run[0]);
	pg_assert_contains('96', $run[0]);
	pg_assert_contains('120', $run[1]);
	pg_assert_contains('96', $run[1]);
	pg_assert_true(strpos($run[1], '72') === false, 'not 80.08 converted: ' . $run[1]);
}

// A cross-sell card, and the price before its discount worked out from the
// base figures it keeps.
function test_market_designed_cross_sell_card()
{
	$call = '$i = _civ_normalize_xsell_item(array("id" => 5, "price_cents" => 10010, "address_name" => "mug"), "/shop/", array(5 => 8008.0));
		$g = _civ_normalize_xsell_item(array("id" => 9, "type" => "product group", "address_name" => "chair", "price_range" => array("smallest_price" => 50, "largest_price" => 100.1,
			"original_price" => 0, "discounted_products_exist" => false, "number_of_products" => 2,
			"market" => VISITOR_MARKET_ID ? array("smallest_price" => 4500, "largest_price" => 9600, "original_price" => 12000, "discounted" => true) : null)), "/shop/", array());
		echo json_encode(array($i["price"], $i["price_cents"], $i["original_price_cents"], $i["discount_percent"], _civ_xsell_reference_items(array($i)), $g["price_cents"], $g["has_discount"]));';
	$run = pg_test_designed_market($call);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('96.00', 9600, 12000, '20', array(5 => array('price' => 8008, 'reduced' => true, 'list' => 10010)), 4500, '0'), $run);
	pg_assert_same(array('80.08', 8008, 10010, '20', array(5 => array('price' => 8008, 'reduced' => true)), 5000, '0'), pg_test_designed_market($call, 0), 'no market: as before');
}

// The range of a group's card and a bundle's saving compare what the
// products cost there.
function test_market_designed_group_card_and_bundle()
{
	$call = '$s = pg_market_products_shown(array(5 => 10010, 6 => 20000), array(5 => 8008));
		$g = pg_catalog_group_card_price(array_column($s, "list", "id"), array_column($s, "price", "id"));
		$b = _pg_catalog_bundle_values(true, array(array("product_id" => 5, "price" => 10010, "quantity" => 1), array("product_id" => 6, "price" => 20000, "quantity" => 1)), 20000, "E", array(5 => 8008));
		echo json_encode(array($g["min"], $g["max"], $g["discounted"], html_entity_decode($b["__bundle_saving_formatted"], ENT_QUOTES, "UTF-8")));';
	$run = pg_test_designed_market($call);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(9600, 18000, true), array_slice($run, 0, 3));
	pg_assert_contains('76', $run[3], '96.00 + 180.00 - 200.00');
	$none = pg_test_designed_market($call, 0);
	pg_assert_same(array(8008, 20000, true), array_slice($none, 0, 3), 'no market');
}

// The listing sorts and filters by the price its cards show; a visitor in no
// market gets the expression of before.
function test_market_designed_listing_price_sql()
{
	$run = pg_test_designed_market('echo json_encode(array(_pg_catalog_visitor_price_sql(), _pg_catalog_visitor_price_rate(), count(array_filter($GLOBALS["pg_queries"], function ($sql) { return strpos($sql, "FROM market_prices") !== false; }))));');

	if ($run === null) {
		return;
	}

	pg_assert_contains('WHEN 5 THEN 9600', $run[0]);
	pg_assert_contains('market_prices.market_id = 2', $run[0]);
	pg_assert_contains('ROUND(products.price * 0.9)', $run[0]);
	pg_assert_same(1, $run[1], 'the typed amount is in the market\'s currency');
	pg_assert_same(1, $run[2], 'one read of the fixed prices');

	$none = pg_test_designed_market('echo json_encode(array(_pg_catalog_visitor_price_sql() === pg_catalog_listing_price_sql(array(5 => 8008)), _pg_catalog_visitor_price_rate(), $GLOBALS["pg_queries"]));', 0);
	pg_assert_same(array(true, 0.9, array()), $none, 'no market: as before, no query');
}

// The SQL of each rounding rule and of a currency without decimals.
function test_market_designed_price_sql_rules()
{
	$run = pg_test_designed_market('$sql = function ($rate, $rule, $step, $named = array()) {
		return pg_market_price_sql(array("market_id" => 3, "rate" => $rate, "rounding" => $rule, "step" => $step), $named);
	};
	echo json_encode(array($sql(1.0, "none", 1), $sql(150.25, "whole", 100), $sql(0.9, "end99", 1), $sql(0.00001234, "none", 1), $sql(1.0, "none", 1, array(7 => 1200, 0 => 5, 8 => "x"))));');

	if ($run === null) {
		return;
	}

	pg_assert_contains(', products.price)', $run[0], 'the base currency: no rate');
	pg_assert_contains('CEIL(ABS(ROUND(products.price * 150.25)) / 100) * 100', $run[1]);
	pg_assert_contains('ROUND(market_prices.price / 100) * 100', $run[1], 'a fixed price in whole units');
	pg_assert_contains('/ 100) * 100 - 1', $run[2]);
	pg_assert_contains('products.price * 0.00001234', $run[3], 'a small rate is written out');
	pg_assert_contains('(CASE products.id WHEN 7 THEN 1200 ELSE ', $run[4]);
}

// The renderers print no price by converting a base amount: each goes
// through the figures of the visitor's market.
function test_market_designed_renderers_print_shown_figures()
{
	$code = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

	foreach (array('_render_system_widget_catalog_listing', '_render_system_widget_catalog_item_view') as $name) {
		$start = strpos($code, "\nfunction " . $name . '(');
		$body = substr($code, $start, strpos($code, "\n}\n", $start) - $start);
		pg_assert_same(0, preg_match('/pg_visitor_money(_text)?\(|_pg_format_price_with_discount\(/', $body), $name);
		pg_assert_contains('pg_product_price_shown(', $body, $name);
	}
}

// After a pick the script keeps the page's bare amounts: the server's answer
// has them in the base currency.
function test_market_designed_variant_script_keeps_the_amounts()
{
	$code = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_civ_variants.js');

	pg_assert_contains('if (pg_market_pricing()) $variant_data[\'market_prices\'] = 1;', $code);
	pg_assert_true(strpos($script, 'if (data.market_prices)') < strpos($script, "if ('price_block_html' in p)"), 'before the answer is drawn');
	pg_assert_contains('if (data.market_prices)', $script);
}

// Runs $body in a fresh PHP as a visitor of market $market (EUR at 0.90, 0
// for none): product 5 costs 100.10 USD, is fixed at 120.00 there and has
// 20% off. $GLOBALS['pg_queries'] lists the statements asked for. Returns
// what it printed as JSON, or null when PHP cannot be started again.
function pg_test_designed_market($body, $market = 2)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgmarket');
	$script = '<?php
define("VISITOR_MARKET_ID", ' . (int) $market . ');
define("VISITOR_MARKET_ROUNDING", "none");
define("VISITOR_CURRENCY_CODE", "EUR");
define("VISITOR_CURRENCY_SYMBOL", "E");
define("VISITOR_CURRENCY_EXCHANGE_RATE", 0.9);
define("BASE_CURRENCY_CODE", "USD");
$GLOBALS["pg_queries"] = array();
function db_items($sql) {
	$GLOBALS["pg_queries"][] = $sql;
	if (strpos($sql, "FROM market_prices") !== false) return array(array("product_id" => 5, "price" => 12000));
	if (strpos($sql, "FROM products") !== false) return array(array("id" => 5, "price" => 10010));
	return array();
}
function db_value($sql) { $GLOBALS["pg_queries"][] = $sql; return ""; }
function db_item($sql) { $GLOBALS["pg_queries"][] = $sql; return array(); }
function pg_schema_has($table, $column = null) { return true; }
function e($value) { return $value; }
function h($content) { return htmlspecialchars((string) $content, ENT_QUOTES, "UTF-8"); }
function get_discounted_product_prices($for_member = true) { return array(5 => 8008.0); }
function pg_page_offer_prices($for_member = true) { return get_discounted_product_prices($for_member); }
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function encode_url_path($path) { return $path; }
function pg_erp_member_prices() { return array(); }
';
	$functions = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	// The readers above stand in for the ones of the module.
	foreach (array('get_discounted_product_prices', 'pg_page_offer_prices', 'pg_erp_member_prices') as $name) {
		$functions = str_replace('function ' . $name . '(', 'function pg_test_real_' . $name . '(', $functions);
	}

	$script .= '
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
define("PG_ERP_ENTRY", true);
eval(' . var_export('?>' . $functions, true) . ');
';

	foreach (array('asset_version', 'config_text', 'order_currency', 'markets', 'market_cart', 'market_prices', 'bundles', 'price_history', 'preorder', 'tax_inside', 'tax_note', 'unit_price', 'widget_helpers', 'widgets_catalog') as $name) {
		if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/' . $name . '.php')) {
			$script .= 'require_once ' . var_export(PG_FUNCTIONS_DIR . '/includes/fn/' . $name . '.php', true) . ";\n";
		}
	}

	$script .= 'pg_market_visitor_offers(true, array(5 => array(array("amount" => 0, "percentage" => 20, "end_date" => "2030-01-31"))));' . "\n" . $body;
	file_put_contents($file, $script);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);
	$answer = json_decode((string) end($lines), true);

	pg_assert_true(($code === 0) && is_array($answer), implode("\n", $lines));

	return is_array($answer) ? $answer : null;
}
