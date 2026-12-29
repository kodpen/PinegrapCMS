<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what the deletion of a deposit's order keeps for its booking and the
 * reader of it (includes/fn/booking_deposit_back.php) over an SQLite database
 * held in memory. Prints the state each booking shows before and after its
 * order is deleted as JSON after @@RESULT@@.
 *
 * Not a test file: tests/booking_deposit_back_test.php runs it as a process
 * of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgBookingDepositGone;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

class db
{
	public static $con = null;
	public static $texts = array();
	public static $statements = 0;
}

function pg_schema_has($table, $column = '') { return true; }
function pg_booking_deposit_ready() { return true; }
function pg_order_gift_card_redeemed_sql() { return '0'; }
function pg_order_gift_card_owed_sql($order, $typed) { return '0'; }
function pg_order_money($order, $amount) { return '$' . number_format($amount / 100, 2); }
function pg_order_refunded_in_full($order) { return ((int) $order['total'] > 0) && ((int) $order['refunded_amount'] >= (int) $order['total']); }
function pg_config_text($name) { return db::$texts[$name] ?? ''; }
function pg_config_text_ahead($names) { }
function pg_config_text_save($name, $value) { db::$texts[$name] = $value; return true; }
function db_items($sql) { db::$statements++; return db::$con->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_value($sql) { db::$statements++; $value = db::$con->query($sql)->fetchColumn(); return ($value === false) ? '' : (string) $value; }

require_once(__DIR__ . '/function_text.php');
\pg_test_functions_define(array(
	'includes/fn/booking_deposit_back.php' => array('pg_booking_deposit_back', 'pg_booking_deposit_orders', 'pg_booking_deposit_end_keep'),
	'includes/fn/booking_deposit_pay.php' => array('pg_booking_deposit_view', 'pg_booking_deposit_rows'),
), 'PgBookingDepositGone');

db::$con = new \PDO('sqlite::memory:');
db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
db::$con->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number INT, status TEXT, total INT, payment_method TEXT DEFAULT '', transaction_id TEXT DEFAULT '', order_date INT DEFAULT 0, type TEXT DEFAULT 'online', paid_at INT, refund_status TEXT DEFAULT '', refunded_amount INT DEFAULT 0, charged_currency TEXT DEFAULT '')");
db::$con->exec("CREATE TABLE bookings (id INTEGER PRIMARY KEY, order_id INT, paid_at INT, status TEXT)");

// id, order status, total, orders.paid_at, refunded, bookings.paid_at.
foreach (array(
	array(1, 'complete', 50000, 900, 50000, 900),
	array(2, 'cancelled', 50000, 900, 0, 900),
	array(3, 'complete', 50000, 900, 20000, 900),
	array(4, 'complete', 50000, 0, 0, 900),
	array(5, 'complete', 50000, 900, 0, 900),
	array(6, 'incomplete', 50000, 0, 0, 0),
) as $row) {
	db::$con->exec("INSERT INTO orders (id, order_number, status, total, paid_at, refunded_amount) VALUES (" . $row[0] . ", 100" . $row[0] . ", '" . $row[1] . "', " . $row[2] . ", " . $row[3] . ", " . $row[4] . ")");
	db::$con->exec("INSERT INTO bookings VALUES (" . $row[0] . ", " . $row[0] . ", " . $row[5] . ", 'cancelled')");
}

// An order no booking points at.
db::$con->exec("INSERT INTO orders (id, order_number, status, total, paid_at, refunded_amount) VALUES (7, 1007, 'complete', 50000, 900, 50000)");

$shown = function () {
	$states = array();

	foreach (pg_booking_deposit_rows(db_items('SELECT * FROM bookings ORDER BY id')) as $row) {
		$view = pg_booking_deposit_view($row);
		$states[$row['id']] = trim($view['state'] . ' ' . ($view['back']['back_text'] ?? ''));
	}

	return $states;
};

$result = array('before' => $shown());

foreach (range(1, 7) as $id) {
	pg_booking_deposit_end_keep($id);
	db::$con->exec('DELETE FROM orders WHERE id = ' . $id);
}

$result['after'] = $shown();
$result['kept'] = array_keys(db::$texts);

echo '@@RESULT@@' . json_encode($result);
