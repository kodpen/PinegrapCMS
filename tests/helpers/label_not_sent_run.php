<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the return rules, a cancel's stock default, the API's parcels and the guest's parcel lookup say
 * of an address with a bought shipping label, over an SQLite database held in
 * memory. Prints the answers as JSON.
 *
 * Not a test file: tests/label_not_sent_customer_test.php runs it as a
 * process of its own, with the case as JSON in the first argument: parcels
 * (shipping_tracking_numbers rows), ship_date, delivery_date, shipped (units
 * marked as shipped) and today.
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
ini_set('display_errors', '1');
date_default_timezone_set('Europe/Istanbul');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

$case = json_decode((string) $argv[1], true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return str_replace("'", "''", (string) $text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map('reset', db_items($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function pg_schema_has($table, $column = '') { return in_array($table, array('shipping_tracking_numbers', 'shipping_methods'), true); }
function pg_transliterate_to_ascii($text) { return (string) $text; }
function pg_config_text($name) { return ''; }
function pg_address_country_code($country) { return $country; }
function pg_shop_country_code($country) { return trim((string) $country); }
function pg_person_name($first, $last, $country = '') { return trim($first . ' ' . $last); }

require PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php';
require PG_FUNCTIONS_DIR . '/includes/fn/shipping.php';
require PG_FUNCTIONS_DIR . '/includes/fn/shipment_lookup.php';
require PG_FUNCTIONS_DIR . '/includes/fn/return_period.php';
require PG_FUNCTIONS_DIR . '/includes/fn/returns.php';
require PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points.php';

$pdo->exec("CREATE TABLE orders (id INTEGER, type TEXT, order_date INTEGER)");
$pdo->exec("CREATE TABLE shipping_methods (id INTEGER, carrier TEXT)");
$pdo->exec("CREATE TABLE ship_tos (id INTEGER, order_id INTEGER, ship_to_name TEXT DEFAULT '', first_name TEXT DEFAULT 'Ann', last_name TEXT DEFAULT 'Lee',
	ship_date TEXT, delivery_date TEXT, shipping_method_code TEXT DEFAULT '', shipping_method_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, ship_to_id INTEGER, quantity INTEGER, shipped_quantity INTEGER, show_shipped_quantity INTEGER)");
$pdo->exec("CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INTEGER, ship_to_id INTEGER, number TEXT, carrier TEXT DEFAULT 'ups', tracking_url TEXT DEFAULT '',
	status TEXT, status_at INTEGER DEFAULT 0, shipped_at INTEGER, delivered_at INTEGER, created_at INTEGER, source TEXT, format_warning INTEGER DEFAULT 0)");

$pdo->exec("INSERT INTO orders VALUES (1, 'online', " . (strtotime($case['today']) - 3 * 86400) . ")");
$pdo->prepare("INSERT INTO ship_tos (id, order_id, ship_date, delivery_date) VALUES (7, 1, ?, ?)")->execute(array($case['ship_date'], $case['delivery_date']));
$pdo->prepare("INSERT INTO order_items VALUES (1, 1, 7, 2, ?, ?)")->execute(array((int) $case['shipped'], $case['shipped'] ? 1 : 0));

foreach ($case['parcels'] as $parcel) {
	$pdo->prepare("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, status, shipped_at, delivered_at, created_at, source) VALUES (1, 7, ?, ?, ?, ?, ?, ?)")
		->execute(array($parcel['number'], $parcel['status'], $parcel['shipped_at'], $parcel['delivered_at'], $parcel['created_at'], $parcel['source']));
}

$state = pg_return_delivery_state(1, 7, $case['today']);

echo json_encode(array(
	'left'    => $state['goods_left'],
	'breach'  => pg_return_rule_breach($state),
	'gone'    => pg_order_parcels_left(1)['left'] !== array(),
	'labels'  => array_column(pg_order_parcels_left(1)['label'], 'number'),
	'numbers' => array_column($state['parcels'], 'number'),
	'window'  => $state['window'],
	'api'     => array_column(pg_shipment_api_parcels(7), 'shipped_at'),
	'guest'   => pg_shipment_lookup_result_html(pg_shipment_lookup_parcels(array(7 => ''), array(7 => pg_shipment_rows_told(7)), '')),
));
