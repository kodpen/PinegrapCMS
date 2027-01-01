<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Completes an order in a shop, changes the shop's return period and prints
 * the order's return window, over an SQLite database held in memory.
 *
 * Not a test file: tests/order_return_period_kept_test.php runs it as a
 * process of its own, with the case as JSON in the first argument: country,
 * sold (config_text rows of the day of the sale), now (the rows later),
 * column (whether orders.return_period_days is there), told (whether the
 * address was announced as delivered) and today.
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
date_default_timezone_set('UTC');

$case = json_decode((string) $argv[1], true);
$settings = (array) $case['sold'];
$writes = array();
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('ORGANIZATION_COUNTRY', $case['country']);

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return str_replace("'", "''", (string) $text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function db($sql) { global $pdo, $writes; $writes[] = $sql; return $pdo->exec($sql) !== false; }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map('reset', db_items($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function pg_config_text($name) { global $settings; return (string) ($settings[$name] ?? ''); }
function pg_transliterate_to_ascii($text) { return (string) $text; }
function pg_address_country_code($country) { return $country; }
function pg_shop_country_code($country) { return trim((string) $country); }
function pg_person_name($first, $last, $country = '') { return trim($first . ' ' . $last); }

function pg_schema_has($table, $column = '')
{
	if (($table === 'orders') && ($column === 'return_period_days')) {
		return $GLOBALS['case']['column'];
	}

	return in_array($table, array('shipping_tracking_numbers', 'shipping_methods', 'ship_tos'), true);
}

require PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php';
require PG_FUNCTIONS_DIR . '/includes/fn/shipping.php';
require PG_FUNCTIONS_DIR . '/includes/fn/shipment_lookup.php';
require PG_FUNCTIONS_DIR . '/includes/fn/return_period.php';
require PG_FUNCTIONS_DIR . '/includes/fn/returns.php';
require PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points.php';

$pdo->exec("CREATE TABLE orders (id INTEGER, type TEXT, order_date INTEGER" . ($case['column'] ? ", return_period_days INTEGER DEFAULT NULL" : "") . ")");
$pdo->exec("CREATE TABLE shipping_methods (id INTEGER, carrier TEXT)");
$pdo->exec("CREATE TABLE ship_tos (id INTEGER, order_id INTEGER, ship_to_name TEXT DEFAULT '', first_name TEXT DEFAULT 'Ann', last_name TEXT DEFAULT 'Lee',
	arrival_date TEXT DEFAULT '0000-00-00', ship_date TEXT, delivery_date TEXT, shipping_method_code TEXT DEFAULT '', shipping_method_id INTEGER DEFAULT 0, delivered_told_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, ship_to_id INTEGER, quantity INTEGER, shipped_quantity INTEGER, show_shipped_quantity INTEGER)");
$pdo->exec("CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INTEGER, ship_to_id INTEGER, number TEXT, carrier TEXT DEFAULT 'ups', tracking_url TEXT DEFAULT '',
	status TEXT, status_at INTEGER DEFAULT 0, shipped_at INTEGER, delivered_at INTEGER, created_at INTEGER, source TEXT, format_warning INTEGER DEFAULT 0)");

// Sold on 28 September, delivered on 1 October 2026.
$delivered = strtotime('2026-10-01 12:00');
$pdo->exec("INSERT INTO orders (id, type, order_date) VALUES (1, 'online', " . strtotime('2026-09-28 12:00') . "), (2, 'online', 0)");
$pdo->exec("INSERT INTO ship_tos (id, order_id, ship_date, delivery_date, delivered_told_at) VALUES (7, 1, '2026-09-29', '2026-10-01', " . ($case['told'] ? $delivered : 0) . ")");
$pdo->exec("INSERT INTO order_items VALUES (1, 1, 7, 1, 1, 1)");
$pdo->exec("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, status, shipped_at, delivered_at, created_at, source)
	VALUES (1, 7, '1Z1', 'delivered', " . ($delivered - 172800) . ", " . $delivered . ", " . ($delivered - 172800) . ", 'panel')");

pg_return_period_keep(1);
pg_return_period_keep(0);

$settings = (array) $case['now'];

echo json_encode(array(
	'window' => pg_return_delivery_state(1, 7, $case['today'])['window'],
	'kept'   => pg_return_period_kept(1),
	'other'  => pg_return_period_kept(2),
	'writes' => $writes,
	'text'   => pg_return_period_shorter_text(),
));
