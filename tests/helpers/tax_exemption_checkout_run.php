<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Walks one open order through the tax-exempt box of the checkout over an
 * in-memory SQLite database: the box opened for a page, posted and settled
 * before the submit, and after each step the rate, price and tax of every
 * line. The shop, the contact's certificates, the order and the steps are the
 * first argument, as JSON; one JSON object is printed for
 * tests/tax_exemption_checkout_test.php. A process of its own, because a shop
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
$case += array('zone' => 'UTC', 'country' => 'US', 'currency' => 'USD', 'step' => 1, 'include' => 0, 'allow' => true, 'needs' => false, 'signed_in' => true, 'ghost' => false, 'charges' => '0');

date_default_timezone_set($case['zone']);
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require_once(__DIR__ . '/contact_since_none.php');
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', true);
define('ECOMMERCE_TAX', true);
define('ECOMMERCE_TAX_EXEMPT', $case['allow']);
define('BASE_CURRENCY_CODE', $case['currency']);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE config_text (name TEXT, value TEXT)");
$pdo->exec("CREATE TABLE contact_tax_exemptions (contact_id INTEGER, country TEXT, state TEXT, valid_until TEXT)");
$pdo->exec("CREATE TABLE contacts (id INTEGER, business_country TEXT, business_state TEXT)");
$pdo->exec("CREATE TABLE user (user_id INTEGER, user_contact INTEGER)");
$pdo->exec("CREATE TABLE countries (id INTEGER, code TEXT, name TEXT, default_selected INTEGER)");
$pdo->exec("CREATE TABLE states (country_id INTEGER, code TEXT, name TEXT)");
$pdo->exec("CREATE TABLE tax_zones (tax_rate TEXT)");
$pdo->exec("CREATE TABLE orders (id INTEGER, user_id INTEGER, status TEXT, type TEXT, order_date INTEGER, tax_exempt INTEGER, vat_id TEXT, billing_country TEXT, billing_state TEXT,
	prices_include_tax INTEGER, transaction_id TEXT, payment_method TEXT, order_number TEXT, follows_order_id INTEGER)");
$pdo->exec("CREATE TABLE ship_tos (id INTEGER, order_id INTEGER, country TEXT, state TEXT)");
$pdo->exec("CREATE TABLE products (id INTEGER, taxable INTEGER, tax_rate TEXT, tax_class TEXT, selection_type TEXT, recurring INTEGER, start INTEGER)");
$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, ship_to_id INTEGER, product_id INTEGER, price INTEGER, quantity INTEGER, tax_total INTEGER, recurring_start_date TEXT, saved_for_later INTEGER)");
$pdo->exec("INSERT INTO contacts VALUES (7, '" . ($case['contact'][0] ?? '') . "', '" . ($case['contact'][1] ?? '') . "')");
$pdo->exec("INSERT INTO user VALUES (3, 7)");
$pdo->exec("INSERT INTO countries VALUES (1, 'US', 'United States', " . (($case['country'] === 'US') ? 1 : 0) . "), (2, 'DE', 'Germany', " . (($case['country'] === 'DE') ? 1 : 0) . "), (3, 'JP', 'Japan', " . (($case['country'] === 'JP') ? 1 : 0) . "), (4, 'FR', 'France', 0)");
$pdo->exec("INSERT INTO states VALUES (1, 'TX', 'Texas'), (1, 'CA', 'California')");
$pdo->exec("INSERT INTO tax_zones VALUES ('10.000')");
$pdo->exec("INSERT INTO orders VALUES (50, 3, 'incomplete', 'online', 0, " . (int) ($case['flag'] ?? 0) . ", '', '" . ($case['billing'][0] ?? '') . "', '" . ($case['billing'][1] ?? '') . "', " . (int) $case['include'] . ", '', '', '', 0)");
foreach (array('billing_address_1', 'billing_city', 'billing_zip_code') as $column) { $pdo->exec("ALTER TABLE orders ADD COLUMN " . $column . " TEXT DEFAULT ''"); }
$pdo->exec("INSERT INTO products VALUES (1, 1, NULL, 'standard', 'checkbox', 0, 0)");

if ($case['needs']) {
	$pdo->exec("INSERT INTO config_text VALUES ('ecommerce_tax_exempt_needs_certificate', '1')");
}

foreach ($case['certificates'] as $row) {
	$pdo->prepare('INSERT INTO contact_tax_exemptions VALUES (7, ?, ?, ?)')->execute(array($row[0], $row[1], ($row[2] === 'today') ? date('Y-m-d') : $row[2]));
}

foreach ($case['ship_tos'] ?? array() as $id => $place) {
	$pdo->prepare('INSERT INTO ship_tos VALUES (?, 50, ?, ?)')->execute(array($id, $place[0], $place[1]));
}

foreach ($case['lines'] as $id => $line) {
	$pdo->prepare("INSERT INTO order_items VALUES (?, 50, ?, 1, ?, 1, 0, '', 0)")->execute(array($id, $line[0], $line[1]));
}

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array($text['vars'][0] ?? '', $text['vars'][1] ?? ''), $text['string']) : $text; }
function pg_schema_has($table, $column = '') { return true; }
function pg_config_text($name) { return ($name === 'ecommerce_tax_by_country') ? '' : (string) db_value("SELECT value FROM config_text WHERE name = '" . $name . "'"); }
function pg_config_text_claim($name, $expected, $value) { return true; }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { if (strpos($sql, 'RELEASE_LOCK(') !== false) { return null; } return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function pg_db_not_keeping($work) { return $work(); }
function db_q($sql, $params = array()) { global $pdo; return $pdo->prepare($sql)->execute($params); }
function db($sql) { return db_item($sql); }
function _eo_default_country() { return ''; }
// The answer above stands in for the express order's file.
function pg_widget_load($family) {}
function pg_geo_country_label_site($code) { return (string) db_value("SELECT name FROM countries WHERE code = '" . $code . "'"); }
function pg_preorder_date_text($date) { return $date; }
function pg_payment_is_return_mode($mode) { return $mode === 'paid'; }
function pg_market_cart_step($order_id) { global $case; return $case['step']; }

function db_value($sql)
{
	global $case;

	if (strpos($sql, 'erp_shipping_tax') !== false) {
		return $case['charges'];
	}

	// An order paid by another visit: its payment holds the lock.
	if (strpos($sql, 'GET_LOCK(') !== false) {
		return empty($case['paid_elsewhere']) ? '1' : '0';
	}

	$row = db_item($sql);

	return $row ? reset($row) : null;
}

function pg_preview_as_viewer()
{
	global $case;

	return array('signed_in' => $case['signed_in'], 'preview' => false, 'contact_id' => $case['signed_in'] ? 7 : 0);
}

function get_tax_rate_for_address($country, $state)
{
	global $case;

	return $case['zones'][$country . '/' . $state] ?? ($case['zones'][$country] ?? false);
}

foreach (array('tax_inside', 'cart_tax_inside', 'ecommerce', 'tax_eu_rates', 'tax_shop_rate', 'widgets_cart', 'vat_check', 'vat_checkout', 'tax_exemption', 'tax_exemption_box', 'charges_untaxed') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

$_SESSION = array('ecommerce' => array('order_id' => 50), 'software' => array('ghost' => $case['ghost']));

if (isset($case['mark'])) {
	$_SESSION['ecommerce']['tax_exempt_box'] = $case['mark'] + array('order_id' => 50, 'contact_id' => 7, 'day' => '2020-01-01', 'box' => true);
}

// Every line with the rate its address gives now, the price it is charged at
// and its tax, as the checkout takes them.
function run_lines()
{
	global $case;

	$rows = array_column(db_items("SELECT order_items.id, order_items.ship_to_id, order_items.price, products.taxable, products.tax_rate, products.tax_class, products.selection_type
		FROM order_items INNER JOIN products ON products.id = order_items.product_id ORDER BY order_items.id"), null, 'id');
	$lines = array();

	foreach (pg_cart_tax_lines_today($rows, 50) as $id => $row) {
		$price = (int) $row['price'];

		if ($case['include']) {
			$price = (int) pg_price_without_tax($price, pg_cart_line_untaxed_rate($row, pg_shop_own_tax_state()), $case['step']);
		}

		$lines[$id] = array('amount' => $price, 'rate' => (float) $row['today_rate'], 'alone' => false);
	}

	$taxes = pg_order_line_taxes($lines, $case['step'], $case['include']);
	$out = array();

	foreach ($lines as $id => $line) {
		$out[$id] = array($line['amount'], $line['rate'], (int) $taxes[$id]);
		db_q('UPDATE order_items SET tax_total = ? WHERE id = ?', array((int) $taxes[$id], $id));
	}

	return $out;
}

$steps = array();

foreach ($case['steps'] as $step) {
	$answer = null;
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_GET = array();

	switch ($step[0]) {
		case 'open':
			$open = pg_checkout_exempt_open(50, $step[1] ?? null);
			$answer = ($open === null) ? null : array($open['shown'], $open['ticked'], $open['changed']);
			$said = pg_tax_exempt_box_lines($open);
			break;

		case 'drawn':
			pg_checkout_exempt_drawn(50, $step[1]);
			break;

		case 'preview':
			// The Order Preview that asks the billing details, drawn.
			require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
			$answer = pg_checkout_exempt_settle(50);
			pg_order_preview_billing_exempt(50);
			break;

		case 'post':
			$answer = pg_checkout_exempt_posted($step[1], 50);
			db_q('UPDATE orders SET tax_exempt = ? WHERE id = 50', array($answer));
			break;

		case 'goes':
			db_q('UPDATE ship_tos SET country = ?, state = ? WHERE id = ?', array($step[2], $step[3], $step[1]));
			break;

		case 'bill':
			db_q('UPDATE orders SET billing_country = ?, billing_state = ? WHERE id = 50', array($step[1], $step[2]));
			break;

		case 'settle':
			$answer = pg_checkout_exempt_settle(50);
			break;

		case 'returned':
			$_GET = array('mode' => 'paid');
			$answer = pg_checkout_exempt_settle(50);
			break;
	}

	$steps[] = array(
		'answer' => $answer,
		'flag' => (int) db_value('SELECT tax_exempt FROM orders WHERE id = 50'),
		'lines' => run_lines(),
		'said' => $said ?? array(),
		'untaxed' => array_keys(pg_order_untaxed_recipients(50)),
		'in_part' => pg_order_exempt_in_part(50),
	);
	$said = null;
}

echo json_encode(array('steps' => $steps));
