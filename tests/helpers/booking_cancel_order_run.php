<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the end of a cancelled booking's deposit order
 * (includes/fn/booking_cancel_order.php) over an SQLite database held in
 * memory, with the shop's own cancel written as a double that keeps its
 * guards. Prints what became of each order as JSON after @@RESULT@@.
 *
 * Not a test file: tests/booking_cancel_order_test.php runs it as a process
 * of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgBookingCancelOrder;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

class db
{
	public static $con = null;
	public static $calls = array();
	public static $audited = array();
	public static $log = array();
	public static $locked = array();
	public static $refuse = 0;
	public static $throw = 0;
}

function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_pad($text['vars'], 2, ''), $text['string']) : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) { db::$log[] = $text; }
function pg_schema_has($table, $column = '') { return true; }
function pg_booking_deposit_ready() { return true; }
function pg_booking_message_ways_now($event, $row) { return ((int) $row['id'] === 11) ? array('text') : array('mail'); }
function pg_booking_deposit_of_order($order_id, $now = null, $booking_id = null) { return array('service' => 'Haircut', 'when' => '04/01/2027 10:00'); }
function pg_booking_deposit_name($facts) { return $facts['service'] . ' · ' . $facts['when']; }
function pg_audit_fetch($table, $id) { return array(); }
function pg_audit_record($action, $table, $id, array $before = array()) { db::$audited[] = $id; }
function pg_order_cancel_lock($id) { if ($id === db::$refuse) { return false; } db::$locked[$id] = true; return true; }
function pg_order_cancel_unlock($id) { unset(db::$locked[$id]); }
function db_items($sql) { return db::$con->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db::$con->query($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_value($sql) { $value = db::$con->query($sql)->fetchColumn(); return ($value === false) ? '' : (string) $value; }

// What the payment records of an order say, by the made-up column "pays".
function pg_form_fee_delete_orders(array $ids)
{
	$orders = array();

	foreach (db_items('SELECT * FROM orders WHERE id IN (' . implode(',', $ids) . ')') as $row) {
		$kind = array('cancelled' => 'none', 'incomplete' => 'open')[$row['status']] ?? $row['pays'];
		$orders[(int) $row['id']] = array('kind' => $kind, 'order_number' => $row['order_number'], 'offline' => true, 'mails' => false);
	}

	return $orders;
}

function process_order_cancellation($id, $reason, $admin, $user, $refund, $stock, $subscriptions, $elsewhere, $booking, $ask)
{
	db::$calls[$id] = array('reason' => $reason(), 'admin' => $admin, 'user' => $user, 'refund' => $refund, 'ask' => $ask);

	if ($id === db::$throw) {
		throw new \RuntimeException('the server went away');
	}

	// Paid between the read and the write.
	if ($id === 14) {
		return array('status' => 'paid');
	}

	db::$con->exec("UPDATE orders SET status = 'cancelled' WHERE id = " . (int) $id);

	return array('status' => 'success');
}

require_once(__DIR__ . '/function_text.php');
\pg_test_functions_define(array(
	'includes/fn/booking_cancel_order.php' => array('pg_booking_cancel_order_kind', 'pg_booking_cancel_order_read', 'pg_booking_cancel_order_end',
		'pg_booking_cancel_order_one', 'pg_booking_cancel_order_result', 'pg_booking_cancel_order_marks'),
), 'PgBookingCancelOrder');

db::$con = new \PDO('sqlite::memory:');
db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
db::$con->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, status TEXT, pays TEXT, erp_invoice_id INT, erp_invoiced_outside INT)");
db::$con->exec("CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT)");
db::$con->exec("CREATE TABLE bookings (id INTEGER PRIMARY KEY, order_id INT, status TEXT, hold_until INT)");

// id, status, what its payment records say, invoice, invoiced outside, lines.
foreach (array(
	array(1, 'complete', 'cancel', 0, 0, 1),
	array(2, 'complete', 'paid', 0, 0, 1),
	array(3, 'complete', 'cancel', 55, 0, 1),
	array(4, 'complete', 'cancel', 0, 1, 1),
	array(5, 'complete', 'cancel', 0, 0, 2),
	array(6, 'complete', 'cancel', 0, 0, 1),
	array(7, 'cancelled', 'cancel', 0, 0, 1),
	array(8, 'incomplete', 'cancel', 0, 0, 1),
	array(9, 'complete', 'cancel', 0, 0, 1),
	array(10, 'complete', 'cancel', 0, 0, 1),
	array(11, 'complete', 'cancel', 0, 0, 1),
	array(12, 'complete', 'paying', 0, 0, 1),
	array(14, 'complete', 'cancel', 0, 0, 1),
	array(15, 'complete', 'cancel', 0, 0, 1),
	array(16, 'complete', 'cancel', 0, 0, 1),
) as $row) {
	db::$con->exec("INSERT INTO orders VALUES (" . $row[0] . ", '" . (1000 + $row[0]) . "', '" . $row[1] . "', '" . $row[2] . "', " . $row[3] . ", " . $row[4] . ")");

	for ($line = 0; $line < $row[5]; $line++) {
		db::$con->exec('INSERT INTO order_items (order_id) VALUES (' . $row[0] . ')');
	}

	// Booking 9 is a hold whose time was given back, not a cancelled booking.
	db::$con->exec("INSERT INTO bookings VALUES (" . $row[0] . ", " . $row[0] . ", 'cancelled', " . (($row[0] === 9) ? 900 : 0) . ")");
}

db::$con->exec("INSERT INTO bookings VALUES (13, 0, 'cancelled', 0)");
db::$con->exec("INSERT INTO bookings VALUES (60, 6, 'confirmed', 0)");

db::$refuse = 15;
db::$throw = 16;

$end = function ($id, $ask) {
	pg_booking_cancel_order_end(db_item('SELECT * FROM bookings WHERE id = ' . $id), $ask);
	$result = pg_booking_cancel_order_result($id);

	return ($result['outcome'] ?? 'nothing') . ' ' . (db_value('SELECT status FROM orders WHERE id = ' . $id) ?: 'none');
};
$asks = array(10 => array('keep' => true), 11 => array('by_customer' => true));
$result = array('outcomes' => array());

foreach (range(1, 16) as $id) {
	$result['outcomes'][$id] = $end($id, ($asks[$id] ?? array()) + array('user_id' => 5, 'tell' => true));
}

$result['again'] = pg_booking_cancel_order_end(db_item('SELECT * FROM bookings WHERE id = 1'));
$result['calls'] = db::$calls;
$result['audited'] = db::$audited;
$result['log'] = db::$log;
$result['locked'] = db::$locked;
$result['marks'] = array_keys(pg_booking_cancel_order_marks(range(1, 16)));

echo '@@RESULT@@' . json_encode($result);
