<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Gives a contact another name and number and runs pg_contact_details_moved()
 * on an in-memory SQLite copy of the tables it reads, in a PHP of its own,
 * because the test runner has the real db(). Prints the bookings as JSON for
 * tests/contact_details_moved_test.php.
 * Usage: php contact_details_moved_run.php <the contact's columns after, JSON>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$writes = 0;

function db($sql) { global $pdo, $writes; $writes++; return $pdo->exec($sql); }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function e($text) { return str_replace("'", "''", (string) $text); }
function pg_schema_has($table, $column) { return ($table !== 'stock_notify'); }
function pg_stock_notify_ready() { return false; }

foreach (array('address_order', 'contacts', 'unspaced_text', 'pasted_address', 'sms', 'bookings', 'contact_details_moved') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

$before = array('id' => 7, 'first_name' => 'Ayse', 'last_name' => 'Walk', 'email_address' => 'ayse@firm.example');

foreach (pg_booking_phone_columns() as $column) {
	$before[$column] = '';
}

$before['mobile_phone'] = '0532 111 22 33';
$after = json_decode((string) $argv[1], true) + $before;

$pdo->exec('CREATE TABLE contacts (id INTEGER, first_name, last_name, email_address, ' . implode(', ', pg_booking_phone_columns()) . ')');
$pdo->exec('CREATE TABLE user (user_id INTEGER, user_contact INTEGER)');
$pdo->exec('CREATE TABLE orders (id INTEGER, user_id INTEGER, status, billing_first_name, billing_last_name, billing_email_address, billing_phone_number)');
$pdo->exec('CREATE TABLE bookings (id INTEGER, user_id INTEGER, name, phone, end_at INTEGER, status, manage_token)');
$pdo->exec('INSERT INTO user VALUES (5, 7), (6, 8)');
$pdo->prepare('INSERT INTO contacts (' . implode(', ', array_keys($after)) . ') VALUES (' . implode(', ', array_fill(0, count($after), '?')) . ')')->execute(array_values($after));

$add = $pdo->prepare('INSERT INTO bookings VALUES (?, ?, ?, ?, ?, ?, ?)');

foreach (array(
	array(1, 5, 'Ayse Walk', '0532 111 22 33', 2000, 'confirmed'),
	array(2, 5, 'Ayse Walk', '', 2000, 'requested'),
	array(3, 5, 'Ayse Walk', '', 2000, 'held'),
	array(4, 5, 'Can Walk', '+905321112233', 2000, 'confirmed'),
	array(5, 5, 'Ayse Walk', '0532 111 22 33', 900, 'confirmed'),
	array(6, 5, 'Ayse Walk', '0532 111 22 33', 2000, 'cancelled'),
	array(7, 6, 'Ayse Walk', '0532 111 22 33', 2000, 'confirmed'),
	array(8, 5, 'Ayse Walk', '0532 111 22 33', 2000, 'no_show'),
) as $row) {
	$add->execute(array_merge($row, array('link')));
}

pg_contact_details_moved(7, $before, 1000);

$bookings = array();

foreach (db_items('SELECT id, name, phone, manage_token FROM bookings ORDER BY id') as $row) {
	$bookings[(int) $row['id']] = $row['name'] . '|' . $row['phone'] . '|' . $row['manage_token'];
}

print json_encode(array('bookings' => $bookings, 'writes' => $writes));
