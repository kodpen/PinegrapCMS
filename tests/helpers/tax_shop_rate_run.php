<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One shop's own tax rate, through the shipped readers: what its checkout,
 * its cart before an address, a marketplace and the counter sale take for a
 * list of products, printed as JSON. The shop (country, its state, its zone's
 * rate, the Tax switch, "Rates by the buyer's country") is the first argument, as JSON.
 * A process of its own, because a shop is made of constants and of the real
 * database functions the test runner has loaded.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$shop = json_decode((string) $argv[1], true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', true);
define('ECOMMERCE_TAX', (bool) $shop['tax']);
define('BASE_CURRENCY_CODE', $shop['currency']);
define('ORGANIZATION_STATE', $shop['state'] ?? '');

function e($value) { return (string) $value; }
function h($value) { return (string) $value; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = '') { return true; }
function pg_config_text($name) { global $shop; return ($name === 'ecommerce_tax_by_country') ? ($shop['by_country'] ? '1' : '') : ''; }
function db_value($sql) { global $shop; return (strpos($sql, 'default_selected = 1') !== false) ? $shop['country'] : ''; }
function db_values($sql) { return array(); }
function db_items($sql)
{
	global $shop;

	// The states of the shop's country.
	return (strpos($sql, 'FROM states') !== false) ? array_map(function ($code) {
		return array('code' => $code, 'name' => ($code === 'NY') ? 'New York' : $code);
	}, array_keys($shop['states'])) : array();
}
function db_item($sql) { return array(); }

// The zones as get_tax_rate_for_address() answers them: the country's rate,
// or a state's where the shop draws its zones by state.
function get_tax_rate_for_address($country, $state)
{
	global $shop;

	if ($country !== $shop['country']) {
		return false;
	}

	return $shop['states'][$state] ?? $shop['zone'];
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/country_states.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/tax_inside.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/cart_tax_inside.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/tax_eu_rates.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php';
require_once PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php';
require_once PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/n11.php';
require_once PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/trendyol.php';

$date = date('Y-m-d');
$result = array('products' => array());

foreach ($shop['products'] as $name => $product) {
	$product += array('price' => 10000, 'taxable' => 1, 'tax_rate' => null, 'tax_class' => 'standard');

	$zone_rate = pg_tax_rate_for_buyer_address($shop['country'], $shop['state'] ?? '', $date, $list_country);
	$rate = pg_tax_class_line_rate(pg_tax_switched_on(), $product['taxable'], $product['tax_rate'], $zone_rate, $list_country, $product['tax_class'], $date);

	$line = array('price' => $product['price'], 'quantity' => 1, 'tax_total' => 0) + $product;
	$cart_rate = pg_tax_switched_on() ? (function_exists('pg_shop_own_rate') ? pg_shop_own_rate() : get_default_tax_rate()) : false;
	$cart_lines = function_exists('pg_shop_own_rate_lines') ? pg_shop_own_rate_lines(array($line)) : array($line);

	$item = array('taxable' => (bool) $product['taxable'], 'tax_rate' => $product['tax_rate'], 'tax_class' => $product['tax_class'], 'vat_rate' => mp_product_vat_rate($product));

	$result['products'][$name] = array(
		'checkout'     => $product['price'] + pg_tax_apply_rate($product['price'], $rate),
		'cart'         => $product['price'] + pg_cart_estimate_tax($cart_lines, $cart_rate),
		'marketplace'  => mp_product_price($product),
		'vat_rate'     => mp_product_vat_rate($product),
		'tax_off_rate' => mp_pricing_tax_off_rate($product),
		'n11'          => mp_n11_vat_rate($item),
		'trendyol'     => mp_trendyol_vat_rate($item),
	);
}

$result['key'] = mp_pricing_tax_key(mp_shop_tax_state());
$result['store_zone'] = get_default_tax_rate();

echo json_encode($result);
