<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Writes the recipient of a subscription's renewal order over an in-memory
 * SQLite database. The shipping methods, the first order's recipient, the
 * customer's address book entry and what happens to that entry between the
 * charge and the order are the first argument, as JSON; the ship_tos row
 * written is printed as JSON for tests/subscription_address_test.php. A
 * process of its own, because the database functions are stand-ins.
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

$case = json_decode((string) $argv[1], true) + array('first' => 'Main St 1', 'entry' => 'Rue Neuve 4', 'methods' => array(), 'meanwhile' => '');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

class db { public static $con = null; }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE subscriptions (id INTEGER, order_id INTEGER, order_item_id INTEGER, product_id INTEGER, user_id INTEGER, status TEXT, address_book_id INTEGER)");
$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, ship_to_id INTEGER)");
$pdo->exec("CREATE TABLE products_zones_xref (product_id INTEGER, zone_id INTEGER)");
$pdo->exec("CREATE TABLE shipping_methods_zones_xref (shipping_method_id INTEGER, zone_id INTEGER)");
$pdo->exec("CREATE TABLE shipping_methods (id INTEGER, code TEXT, status TEXT, start_time TEXT, end_time TEXT, protected INTEGER, po_box INTEGER, street_address INTEGER, stock_location_id INTEGER)");

$address = 'ship_to_name TEXT, salutation TEXT, first_name TEXT, last_name TEXT, company TEXT, address_1 TEXT, address_2 TEXT, city TEXT, state TEXT, zip_code TEXT, country TEXT, phone_number TEXT, address_type TEXT';
$pdo->exec("CREATE TABLE address_book (id INTEGER, user INTEGER, $address)");
$pdo->exec("CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INTEGER, complete INTEGER, shipping_method_id INTEGER, shipping_method_code TEXT, $address)");

$pdo->exec("INSERT INTO subscriptions VALUES (7, 50, 11, 44, 17, 'active', 31)");
$pdo->exec("INSERT INTO order_items VALUES (11, 50, 60)");
$pdo->exec("INSERT INTO products_zones_xref VALUES (44, 1)");
$pdo->prepare("INSERT INTO ship_tos (id, order_id, complete, shipping_method_id, shipping_method_code, address_1, city, country) VALUES (60, 50, 1, 2, 'COURIER', ?, 'Austin', 'US')")->execute(array($case['first']));
$pdo->prepare("INSERT INTO address_book (id, user, address_1, city, country) VALUES (31, 17, ?, 'Dallas', 'US')")->execute(array($case['entry']));

foreach ($case['methods'] as $method) {
	$method += array('status' => 'enabled', 'po_box' => 1, 'street_address' => 1);
	$pdo->prepare("INSERT INTO shipping_methods VALUES (?, ?, ?, '2020-01-01', '2099-01-01', 0, ?, ?, 0)")
		->execute(array($method['id'], $method['code'], $method['status'], $method['po_box'], $method['street_address']));
	$pdo->exec('INSERT INTO shipping_methods_zones_xref VALUES (' . (int) $method['id'] . ', 1)');
}

function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = '') { return true; }
function pg_subscriptions_ready() { return true; }
function pg_ship_to_district_ready() { return false; }
function get_valid_zones_for_destination($country, $state) { return array(1); }
function pg_list_search_fold($text) { return mb_strtolower((string) $text, 'UTF-8'); }
function db_q($sql, $values = array())
{
	global $pdo;
	$statement = $pdo->prepare(str_replace('NOW()', "'2027-01-01'", $sql));
	$statement->execute($values);

	return $statement;
}
function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return db_q($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db_values($sql)[0] ?? null; }
function renewal_insert_id() { global $pdo; return (int) $pdo->lastInsertId(); }

// The rule of a post office box is the checkout's own.
preg_match('/^function get_address_type\(.*?^}/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php')), $found);
eval($found[0]);
eval('?>' . str_replace('mysqli_insert_id(db::$con)', 'renewal_insert_id()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscription_address.php')));

$delivery = pg_subscription_address(7);

if ($case['meanwhile'] === 'removed') {
	$pdo->exec('DELETE FROM address_book');
} elseif ($case['meanwhile'] !== '') {
	$pdo->prepare('UPDATE address_book SET address_1 = ?')->execute(array($case['meanwhile']));
}

$written = pg_subscription_address_write_recipient(7, 90, 44, $delivery);

echo json_encode(($written === null) ? array('none') : array_values(db_item('SELECT address_1, shipping_method_id, shipping_method_code FROM ship_tos WHERE id = ' . $written['ship_to_id'])));
