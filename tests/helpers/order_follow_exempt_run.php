<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Writes exchange orders of a first order sold partly without tax with
 * pg_order_follow_write() and prints the rows it would insert, as JSON for
 * tests/order_follow_exempt_test.php. A process of its own, because a shop is
 * made of constants.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

date_default_timezone_set('UTC');
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', true);
define('ECOMMERCE_TAX', true);
define('ECOMMERCE_TAX_EXEMPT', true);
define('BASE_CURRENCY_CODE', 'EUR');

class Written
{
	public static $rows = array();
}

function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = '') { return true; }
function pg_config_text($name) { return ''; }
function generate_order_reference_code() { return 'NEW'; }
function pg_order_rights_user_id($order) { return 0; }
function get_tax_rate_for_address($country, $state) { return ($country === 'FR') ? 20.0 : 19.0; }
function pg_order_line_tax_parts_save($order_id, $rates, $taxes, $step) {}
function pg_order_no_document_shown_json($now, $language) { return ''; }
function db($sql) { return true; }
function db_items($sql) { return array(); }
function db_value($sql) { return (strpos($sql, 'default_selected') !== false) ? 'DE' : null; }
function pg_ship_to_district_ready() { return true; }
function db_values($sql) { return array(); }
function db_item($sql) { return (strpos($sql, 'FROM products') !== false) ? array('taxable' => '1', 'tax_rate' => null, 'tax_class' => 'standard') : null; }

function db_q($sql, $params = array())
{
	if (preg_match('/^INSERT INTO (orders|order_items) \(([^)]*)\)/', $sql, $match) === 1) {
		Written::$rows[$match[1]][] = array_combine(explode(', ', $match[2]), $params);
	}

	return true;
}

// The id of the row written last.
function written_id($con) { return 60; }

foreach (array('tax_inside', 'cart_tax_inside', 'ecommerce', 'tax_eu_rates', 'tax_shop_rate', 'widgets_cart', 'vat_check', 'vat_checkout', 'tax_exemption',
	'order_currency', 'subscriptions', 'subscription_renewal') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_follow.php');
eval(preg_replace('/^<\?php/', '', str_replace('mysqli_insert_id(db::$con)', 'written_id(null)', $source)));

// The certificate holds in Germany: the first line went there without tax,
// the second to France with it.
$first = array(
	'order'      => array('id' => 50, 'contact_id' => 7, 'currency_code' => 'EUR', 'tax_exempt' => '1', 'vat_id' => '', 'billing_country' => 'DE', 'billing_state' => '')
		+ array_fill_keys(pg_order_follow_billing_columns(), ''),
	'lines'      => array(
		11 => array('id' => 11, 'ship_to_id' => 1, 'tax_total' => '0', 'form_quantity_type' => ''),
		12 => array('id' => 12, 'ship_to_id' => 2, 'tax_total' => '2000', 'form_quantity_type' => ''),
	),
	'recipients' => array(1 => array('id' => 1, 'country' => 'DE', 'state' => ''), 2 => array('id' => 2, 'country' => 'FR', 'state' => '')),
	'language'   => '',
	'step'       => 1,
);
$line = array('product_id' => 44, 'product_name' => 'CUP', 'quantity' => 1, 'price' => 10000);
$exempt = array('item' => 11, 'tax_total' => 0, 'rate' => 0.0) + $line;
$taxed = array('item' => 12, 'tax_total' => 2000, 'rate' => 20.0) + $line;
$out = array();

foreach (array('both' => array($exempt, $taxed), 'taxed' => array($taxed), 'exempt' => array($exempt)) as $name => $lines) {
	Written::$rows = array();
	pg_order_follow_write($first, 'exchange', $lines, strtotime('2026-12-28'));
	$out[$name] = array('order' => (int) Written::$rows['orders'][0]['tax_exempt'], 'lines' => array());

	foreach (Written::$rows['order_items'] as $row) {
		$out[$name]['lines'][] = array($row['tax_country'], $row['tax_reason']);
	}
}

// The first order was billed to the account of whoever paid it.
foreach (array('named' => array('erp_account_id' => '31'), 'unnamed' => array('erp_account_id' => '0'), 'no column' => array()) as $name => $account) {
	Written::$rows = array();
	pg_order_follow_write(array('order' => $account + $first['order']) + $first, 'exchange', array($taxed), strtotime('2026-12-28'));
	$out['account'][$name] = Written::$rows['orders'][0]['erp_account_id'] ?? null;
}

echo '@@RESULT@@' . json_encode($out);
