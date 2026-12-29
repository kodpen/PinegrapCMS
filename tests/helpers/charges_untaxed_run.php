<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One open order's shipping through the shipped readers
 * (includes/fn/charges_untaxed.php), printed as JSON: what each recipient is
 * charged, the line that says so and the lines marked for the invoice. The
 * shop, the order, its recipients and its lines are the first argument, as
 * JSON. A process of its own, because a shop is made of constants and of the
 * real database functions the test runner has loaded.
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
$kept_texts = array();

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', true);
define('ECOMMERCE_TAX', (bool) $shop['tax']);
define('BASE_CURRENCY_CODE', $shop['currency']);

if (!empty($shop['certificates'])) {
	// The tax-exempt box is for customers with a certificate, and the buyer has none.
	define('ECOMMERCE_TAX_EXEMPT', true);
	$kept_texts['ecommerce_tax_exempt_needs_certificate'] = '1';
}

function e($value) { return (string) $value; }
function h($value) { return (string) $value; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = '') { return true; }
function pg_config_text($name) { global $kept_texts, $shop; return ($name === 'ecommerce_tax_by_country') ? ($shop['by_country'] ? '1' : '') : (string) ($kept_texts[$name] ?? ''); }
function pg_config_text_claim($name, $expected, $value) { global $kept_texts; $kept_texts[$name] = $value; return true; }
function pg_market_cart_step($order_id) { global $shop; return $shop['step']; }
function get_tax_rate_for_address($country, $state) { global $shop; return $shop['zones'][$country] ?? false; }

function db_value($sql)
{
	global $shop;

	return (strpos($sql, 'erp_shipping_tax') !== false) ? $shop['charges'] : ((strpos($sql, 'default_selected = 1') !== false) ? $shop['country'] : '');
}

function db_item($sql)
{
	global $shop;

	return (strpos($sql, 'FROM orders') !== false) ? $shop['order'] : array();
}

function db_values($sql) { return array(); }
function db_items($sql)
{
	global $shop;

	if (strpos($sql, 'FROM orders') !== false) {
		return array($shop['order'] + array('id' => 1, 'type' => 'online'));
	}

	if (strpos($sql, 'FROM ship_tos') !== false) {
		return $shop['ship_tos'];
	}

	$countries = array_column($shop['ship_tos'], 'country', 'id');

	return array_map(function ($line) use ($countries) {
		return $line + array('country' => $countries[$line['ship_to_id']] ?? null);
	}, $shop['lines']);
}

foreach (array('ecommerce', 'tax_eu_rates', 'order_currency', 'order_discount_donation', 'vat_check', 'vat_checkout', 'tax_exemption', 'charges_untaxed') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

$_SESSION = array('ecommerce' => array('order_id' => empty($shop['certificates']) ? 1 : 0, 'order_discount' => $shop['discount']));

if ($shop['form']) {
	pg_order_tax_addresses($shop['form']);
}

$costs = pg_order_shipping_costs(1);
$lines = array();

foreach ($shop['lines'] as $line) {
	$lines[$line['id']] = array('id' => $line['id'], 'rate' => $line['charged_rate']);
}

$kept_texts += $shop['kept'] ?? array();
$marked = pg_order_shipping_apart(1, $lines);

echo json_encode(array(
	'costs' => array_map(function ($cost) { return $cost['cost']; }, $costs),
	'original' => array_map(function ($cost) { return $cost['original']; }, $costs),
	'text' => pg_order_shipping_untaxed_text($costs),
	'apart' => array_map(function ($line) { return $line['apart'] ?? null; }, $marked),
	'unsent' => array_keys(array_filter(array_column($marked, 'unsent', 'id'))),
	'sent_since' => (int) ($kept_texts['shipping_sent_since'] ?? 0),
));
