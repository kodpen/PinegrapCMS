<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads one subscription sold tax-exempt over an in-memory SQLite database:
 * the amount a price notice would tell today and the amount, the exemption
 * and the tax of a charge today. The shop, the certificates and the row are
 * the first argument, as JSON; one JSON object is printed for
 * tests/subscription_exemption_test.php. A process of its own, because a shop
 * is made of constants.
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

$case = json_decode((string) $argv[1], true);
$case += array('zone' => 'UTC', 'allow' => true, 'needs' => false, 'certificates' => array(), 'line_tax' => 0, 'amount' => 10000, 'vat_id' => '', 'told' => '');

date_default_timezone_set($case['zone']);
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require_once(__DIR__ . '/contact_since_none.php');
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', true);
define('ECOMMERCE_TAX', true);
define('ECOMMERCE_TAX_EXEMPT', $case['allow']);
define('BASE_CURRENCY_CODE', 'USD');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE contact_tax_exemptions (contact_id INTEGER, country TEXT, state TEXT, valid_until TEXT)");
$pdo->exec("CREATE TABLE user (user_id INTEGER, user_contact INTEGER)");
$pdo->exec("CREATE TABLE orders (id INTEGER, contact_id INTEGER, tax_exempt INTEGER, vat_id TEXT, vat_checked_at INTEGER, vat_request_id TEXT, billing_country TEXT, billing_state TEXT, prices_include_tax INTEGER)");
$pdo->exec("CREATE TABLE ship_tos (id INTEGER, country TEXT, state TEXT)");
$pdo->exec("CREATE TABLE products (id INTEGER, price INTEGER, taxable INTEGER, tax_rate TEXT, tax_class TEXT, selection_type TEXT)");
$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, ship_to_id INTEGER, product_id INTEGER, price INTEGER, quantity INTEGER, tax_total INTEGER, tax_rate TEXT, recurring_start_date TEXT)");
$pdo->exec("CREATE TABLE subscriptions (id INTEGER, order_id INTEGER, order_item_id INTEGER, product_id INTEGER, user_id INTEGER, quantity INTEGER, line_answers TEXT)");
$pdo->exec("CREATE TABLE subscription_events (id INTEGER, subscription_id INTEGER, kind TEXT, amount INTEGER, detail TEXT)");
$pdo->exec("CREATE TABLE countries (id INTEGER, code TEXT, name TEXT, default_selected INTEGER)");
$pdo->exec("INSERT INTO countries VALUES (1, 'US', 'United States', 1)");
$pdo->exec("INSERT INTO user VALUES (3, 7)");
$pdo->exec("INSERT INTO orders VALUES (50, 9, 1, '" . $case['vat_id'] . "', 1, '', 'US', 'CA', 0)");
$pdo->exec("INSERT INTO ship_tos VALUES (1, 'US', 'TX')");
$pdo->exec("INSERT INTO products VALUES (44, 10000, 1, NULL, 'standard', 'checkbox')");
$pdo->exec("INSERT INTO order_items VALUES (11, 50, 1, 44, 10000, 1, " . (int) $case['line_tax'] . ", '" . ($case['line_tax'] ? '20.000' : '0.000') . "', '')");
$pdo->exec("INSERT INTO subscriptions VALUES (5, 50, 11, 44, 3, NULL, NULL)");

if ($case['told'] !== '') {
	$pdo->exec("INSERT INTO subscription_events VALUES (1, 5, 'price_notice', 12000, '" . date('Y-m-d') . ' ' . $case['told'] . "')");
}

foreach ($case['certificates'] as $row) {
	$pdo->prepare('INSERT INTO contact_tax_exemptions VALUES (7, ?, ?, ?)')->execute(array($row[0], $row[1], ($row[2] === null) ? null : date('Y-m-d', strtotime($row[2]))));
}

function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = '') { return $column !== 'address_book_id'; }
function pg_config_text($name) { global $case; return (($name === 'ecommerce_tax_exempt_needs_certificate') && $case['needs']) ? '1' : ''; }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function pg_subscription_customer_price($order_id, $contact_id, $product_id, $price) { return $price; }
function pg_subscription_contact_id($id) { return 7; }
function pg_subscription_address_sale($sale, $id) { return $sale; }
function pg_subscription_address_line_elsewhere($line, $today) { return false; }
function pg_calendar_days_later($days, $now = null) { return strtotime(sprintf('%+d days', $days), ($now === null) ? time() : $now); }
function get_tax_rate_for_address($country, $state) { return 20.0; }

foreach (array('tax_inside', 'cart_tax_inside', 'ecommerce', 'tax_eu_rates', 'tax_shop_rate', 'widgets_cart', 'vat_check', 'vat_checkout', 'tax_exemption',
	'order_currency', 'subscriptions', 'subscription_line', 'subscription_renewal', 'subscription_vat', 'subscription_own_currency') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

$row = array('id' => 5, 'order_id' => 50, 'order_item_id' => 11, 'product_id' => 44, 'status' => 'active', 'period' => 'monthly', 'amount' => $case['amount'], 'currency' => 'USD',
	'next_charge_at' => time(), 'created_at' => strtotime('-1 month'));
$item = db_item('SELECT * FROM order_items');
$order = pg_tax_exempt_line_order(db_item('SELECT * FROM orders'), $item['tax_total']);
$say = function ($today) use ($item) {
	return pg_subscription_price_amount(array('today' => $today) + $item, 10000) . ' ' . ($today['exemption']['status'] ?? 'none');
};
$notice = pg_subscription_price_today($row);
$charge = pg_subscription_price_today($row, date('Y-m-d'));
$notices = pg_subscription_price_notices(5);

if (isset($charge['free_rate'])) {
	$charge['charged_rate'] = $charge[pg_subscription_vat_charged_ended($row['amount'], $notices, date('Y-m-d')) ? 'taxed_rate' : 'free_rate'];
}

$figures = pg_subscription_renewal_figures($row, array('today' => $charge) + $item);
$written = pg_subscription_renewal_tax_order($order, $charge['vat'] ?? ($charge['exemption'] ?? null), $charge['rate'], $figures['rate']);

echo json_encode(array('notice' => $say($notice), 'charge' => $say($charge), 'order' => (int) $written['tax_exempt'], 'tax' => (int) $figures['tax']));
