<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real reading of an order's lines and the real writing of a return
 * request (includes/fn/returns.php, return_sent.php, units_to_send.php) over
 * an SQLite database held in memory, and prints what each story leaves as
 * JSON after @@RESULT@@.
 *
 * Not a test file: tests/returns_only_sent_test.php runs it as a process of
 * its own. The modules are read into a namespace where the stand-ins below
 * take the place of the database helpers and of what a request sets off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgReturnsOnlySent;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Europe/Istanbul');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('DB_DATABASE', 'shop');
define('ECOMMERCE_SHIPPING', true);
define('PG_PICK_WAITING_DAYS', 90);
define('PG_PREORDER_ORDER_DAYS', 365);

class db
{
	public static $con = null;
	public static $asked = array();
	public static $meanwhile = null;
	public static $open = true;
	public static $keeps = false;
}

function e($value) { return str_replace("'", "''", (string) $value); }
function pg_tr_data_text($text) { return $text; }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }

function lang($text)
{
	foreach (is_array($text) ? array_values($text['vars']) : array() as $at => $value) {
		$text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']);
	}

	return is_array($text) ? $text['string'] : $text;
}

function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }
function pg_schema_has($table, $column = '') { return ($table !== 'order_withdrawals') && ($column !== 'gives_tickets') && (($column !== 'unsent_quantity') || db::$keeps); }
function pg_event_tickets_ready() { return false; }
function pg_order_item_preorder_ready() { return true; }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_shipment_rows_ready() { return true; }
function pg_preorder_line_moved_sql() { return '(1 = 0)'; }
// No address here asked for a day.
function pg_arrival_day_recent_sql() { return '(1 = 0)'; }
function pg_return_undelivered_line($row, $shipping_on) { return pg_return_counter_goods($row, $shipping_on); }
function pg_shipment_statuses() { return array('created', 'in_transit', 'delivered', 'returned'); }
function pg_return_pieces_lines($lines) { return $lines; }
function pg_return_staff_lines($order_id, $ship_to_id = null) { return pg_return_order_lines($order_id, (int) $ship_to_id, true); }
function pg_return_received_at_once($state) { return false; }
function pg_return_announce($event, $return, $extra = array()) {}
function pg_return_delivery_state($order_id, $ship_to_id, $today = '')
{
	return array('ship_to' => array('id' => $ship_to_id), 'parcels' => array(), 'goods_left' => true, 'window' => array('open' => db::$open, 'last_day' => '2026-12-01'));
}

function db_q($sql)
{
	if (preg_match('/^SELECT (GET|RELEASE)_LOCK/', $sql, $found)) {
		// What another person did while this one waited for the lock.
		if (($found[1] === 'GET') && db::$meanwhile) {
			$then = db::$meanwhile;
			db::$meanwhile = null;
			$then();
		}

		$sql = 'SELECT 1';
	}

	db::$asked[] = $sql;
	$statement = db::$con->prepare(str_replace(array('START TRANSACTION', 'UNIX_TIMESTAMP('), array('BEGIN', '('), $sql));
	$statement->execute();

	return $statement;
}

// PHP 7.1 gives every column as text.
function db_items($sql)
{
	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, db_q($sql)->fetchAll(\PDO::FETCH_ASSOC));
}
function db($sql) { return db_q($sql); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function db_values($sql) { return array_map('current', db_items($sql)); }

$modules = array('order_follow_counts', 'order_line_title', 'order_line_apart', 'withdrawals', 'returns', 'return_exempt', 'return_pieces', 'units_to_send', 'store_credit_points', 'returns_stock', 'returns_kept', 'returns_kept_later', 'return_sent', 'return_exchange', 'counter_handover', 'return_never_left');

foreach ($modules as $module) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));
	$source = preg_replace('/^function (pg_return_(pieces_lines|delivery_state|announce))\(/m', 'function shop_$1(', $source);
	// Read above already, into this namespace.
	$source = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*$/m', '', $source);
	eval('namespace PgReturnsOnlySent; ' . preg_replace('/^<\?php/', '', $source));
}

// Order 5, placed $days ago: 60 boxes (11) and 4 lids (12) to address 9, 2
// ribbons (13) to address 10. $sent: line => the shipped quantity typed.
// $parcels: address => number, recorded at 2000; $refund: the notes of a
// refund by lines, made at $refunded_at.
function shop(array $sent = array(), array $parcels = array(), $days = 3, $refund = '', $refunded_at = 1000)
{
	db::$con = new \PDO('sqlite::memory:');
	db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	db::$meanwhile = null;
	db::$open = true;

	foreach (array(
		"CREATE TABLE orders (id INT, status TEXT, type TEXT, order_date INT)",
		"CREATE TABLE order_item_components (order_item_id INT, product_id INT, product_title TEXT)",
		"CREATE TABLE ship_tos (id INT, order_id INT, arrival_date TEXT)",
		"CREATE TABLE products (id INT, name TEXT, short_description TEXT, gift_card INT DEFAULT 0, shippable INT DEFAULT 1, selection_type TEXT DEFAULT '', membership_renewal INT DEFAULT 0, grant_private_access INT DEFAULT 0, recurring INT DEFAULT 0, withdrawal_exempt TEXT DEFAULT '')",
		"CREATE TABLE gift_cards (id INT, order_item_id INT)",
		"CREATE TABLE calendar_events (id INT, reservations INT)",
		"CREATE TABLE order_items (id INT, order_id INT, ship_to_id INT, product_id INT, product_name TEXT, product_title TEXT DEFAULT '', quantity INT, price INT DEFAULT 100, shipped_quantity INT DEFAULT 0, show_shipped_quantity INT DEFAULT 0, saved_for_later INT DEFAULT 0, calendar_event_id INT DEFAULT 0, preorder_date TEXT)",
		"CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, source TEXT, status TEXT, created_at INT DEFAULT 0, shipped_at INT DEFAULT 0, delivered_at INT DEFAULT 0)",
		"CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, refund_type TEXT, notes TEXT, created_at INT)",
		"CREATE TABLE order_return_items (id INTEGER PRIMARY KEY, return_id INT, order_item_id INT, quantity INT, unsent_quantity INT, fit_quantity INT, fit_location_id INT DEFAULT 0, pieces TEXT, exchange_product_id INT NOT NULL DEFAULT 0)",
		"CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, status TEXT, reason TEXT, customer_note TEXT, decision_note TEXT, source TEXT, requested_by INT, requested_at INT, updated_at INT, shipped_at INT DEFAULT 0, received_at INT DEFAULT 0, refunded_at INT DEFAULT 0, refund_amount INT DEFAULT 0, exchange_order_id INT DEFAULT 0, refund_unclear INT DEFAULT 0)",
		"CREATE TABLE order_return_item_parts (id INTEGER PRIMARY KEY, return_item_id INT, product_id INT, quantity INT, kept_quantity INT, fit_quantity INT, kept_amount INT DEFAULT 0, refunded_quantity INT)",
		"INSERT INTO orders VALUES (5, 'complete', 'online', " . (time() - $days * 86400) . ")",
		"INSERT INTO products (id, short_description) VALUES (1, 'Box'), (2, 'Lid'), (3, 'Ribbon'), (90, 'Knob'), (91, 'Screw')",
		"INSERT INTO order_items (id, order_id, ship_to_id, product_id, product_name, quantity) VALUES (11, 5, 9, 1, 'box', 60), (12, 5, 9, 2, 'lid', 4), (13, 5, 10, 3, 'ribbon', 2)",
	) as $sql) {
		db::$con->exec($sql);
	}

	foreach ($sent as $id => $quantity) {
		db::$con->exec('UPDATE order_items SET show_shipped_quantity = 1, shipped_quantity = ' . $quantity . ' WHERE id = ' . $id);
	}

	foreach ($parcels as $address => $number) {
		db::$con->exec("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, source, status, created_at) VALUES (5, " . $address . ", '" . $number . "', 'staff', 'in_transit', 2000)");
	}

	if ($refund !== '') {
		db::$con->exec("INSERT INTO order_refunds (order_id, refund_type, notes, created_at) VALUES (5, 'refund', '" . $refund . "', " . $refunded_at . ")");
	}
}

// Another return of the order. $row: status, refunded_at, refund_amount.
function held($line, $quantity, array $row = array())
{
	$row += array('status' => 'approved', 'refunded_at' => 0, 'refund_amount' => 0);
	db::$con->exec("INSERT INTO order_returns (order_id, ship_to_id, status, refunded_at, refund_amount) VALUES (5, 9, '" . $row['status'] . "', " . $row['refunded_at'] . ', ' . $row['refund_amount'] . ')');
	db::$con->exec('INSERT INTO order_return_items (return_id, order_item_id, quantity) VALUES (' . db::$con->lastInsertId() . ', ' . $line . ', ' . $quantity . ')');
}

function left($staff = false)
{
	return array_map('intval', array_column(pg_return_order_lines(5, 0, $staff), 'returnable', 'id'));
}

function ask($quantities, array $options = array('source' => 'customer', 'user_id' => 7), $reason = 'changed_mind')
{
	$done = pg_return_create(5, 9, $quantities, $reason, '', $options);

	return array($done['ok'], $done['error'], (int) db_value('SELECT COALESCE(SUM(quantity), 0) FROM order_return_items'));
}

$out = array();

shop(array(11 => 36));
$out['part'] = left();
$out['part_staff'] = left(true);
$out['told'] = array_map(__NAMESPACE__ . '\pg_return_sent_text', array_values(pg_return_order_lines(5, 0, true)));
$out['ask_40'] = ask(array(11 => 40));
$out['ask_unsent'] = ask(array(12 => 1));
$out['ask_36'] = ask(array(11 => 36));

shop(array(11 => 36));
$out['staff_40'] = ask(array(11 => 40), array('source' => 'panel', 'user_id' => 1));
shop(array(11 => 36));
$out['api_40'] = ask(array(11 => 40), array('source' => 'api', 'user_id' => 1));
$out['app_41'] = ask(array(11 => 41), array('source' => 'api', 'user_id' => 1, 'customer_rules' => true));

// The second parcel goes, or another request comes, before Send is pressed.
shop(array(11 => 36));
db::$con->exec('UPDATE order_items SET shipped_quantity = 60 WHERE id = 11');
$out['sent_meanwhile'] = ask(array(11 => 40));
shop(array(11 => 36));
db::$meanwhile = function () { held(11, 30); };
$out['held_meanwhile'] = ask(array(11 => 10));

$out['nothing_recorded'] = (function () { shop(); return left(); })();
$out['all_zero'] = (function () { shop(array(11 => 0, 12 => 0)); return left(); })();
$out['old'] = (function () { shop(array(11 => 36), array(), 200); return left(); })();
$out['tracked'] = (function () { shop(array(), array(9 => 'T1')); return left(); })();
$out['tracked_typed'] = (function () { shop(array(11 => 36), array(9 => 'T1')); return left(); })();
$out['other_address'] = (function () { shop(array(13 => 1)); return left(); })();

shop(array(11 => 36));
held(11, 10);
held(11, 5, array('status' => 'refunded', 'refunded_at' => 100, 'refund_amount' => 500));
held(11, 9, array('status' => 'rejected'));
$out['held'] = left();

// By lines: the 24 unsent first, then 6 that had been sent.
shop(array(11 => 36), array(), 3, 'lines:11=24');
$out['refunded_unsent'] = left();
shop(array(11 => 36), array(), 3, 'lines:11=30');
$out['refunded_sent_too'] = left();
held(11, 6, array('status' => 'refunded', 'refunded_at' => 100));
$out['recorded_same'] = left();
held(11, 4, array('status' => 'refunded', 'refunded_at' => 100, 'refund_amount' => 400));
$out['paid_beside'] = left();

// With a tracking number alone, refunded before the parcel left or after.
shop(array(), array(9 => 'T1'), 3, 'lines:11=24');
$out['tracked_refunded_before'] = left();
shop(array(), array(9 => 'T1'), 3, 'lines:11=24', 3000);
$out['tracked_refunded_after'] = left();

// The lids carry no right of withdrawal: a fault alone brings them back, for
// the customer and for an app held to the customer's rules.
$customer = array('source' => 'customer', 'user_id' => 7);
$lids = function ($kind = '') {
	shop();
	db::$con->exec("UPDATE products SET withdrawal_exempt = 'made_to_order' WHERE id = 2");
	db::$con->exec("UPDATE products SET selection_type = '" . $kind . "' WHERE id = 1");
};
$lids();
$out['exempt_left'] = left();
$out['exempt_read'] = array(array_column(pg_return_order_lines(5), 'exempt', 'id'), array_column(pg_return_order_lines(5, 0, true), 'exempt', 'id'));
$out['exempt_mind'] = ask(array(12 => 1));
$out['exempt_mind_beside'] = ask(array(11 => 1, 12 => 1));
$out['exempt_mind_other_line'] = ask(array(11 => 1, 12 => 0));
$out['exempt_fault'] = ask(array(12 => 1), $customer, 'faulty');
$lids();
$out['exempt_app'] = array(ask(array(12 => 1), array('source' => 'api', 'user_id' => 1, 'customer_rules' => true))[0], ask(array(12 => 1), array('source' => 'api', 'user_id' => 1))[0]);
$lids();
$out['exempt_staff'] = ask(array(12 => 1), array('source' => 'panel', 'user_id' => 1));
$lids();
db::$con->exec('DELETE FROM products WHERE id = 2');
$out['exempt_gone'] = ask(array(12 => 1))[0];
$lids('donation');
$out['exempt_donation'] = ask(array(11 => 1))[1];
db::$con->exec("UPDATE products SET withdrawal_exempt = 'purchase' WHERE id = 1");
$out['exempt_purchase'] = ask(array(11 => 1));

// Sold at the counter: a pre-order of 60 of which 36 were handed over, and 4
// lids taken along.
$counter = function ($handed) {
	shop();
	db::$con->exec("UPDATE orders SET type = 'local'");
	db::$con->exec('UPDATE order_items SET ship_to_id = 0');
	db::$con->exec("UPDATE order_items SET preorder_date = '2027-01-10', show_shipped_quantity = 1, shipped_quantity = " . $handed . ' WHERE id = 11');
};
$counter(36);
$out['counter'] = array(left(), left(true));
$counter(0);
$out['counter_none'] = array(left(), left(true));
$counter(60);
$out['counter_all'] = array(left(), left(true));

shop(array(), array(9 => 'T1'), 3, 'lines:11=24', 3000);
db::$asked = array();
left();
$out['queries'] = count(db::$asked);

// The four lids are sets that came back, and the buyer kept $units of the
// knobs; $row: the return's own columns.
$kept = function ($units, array $row = array(), $line = 12, $quantity = 4) {
	held($line, $quantity, $row + array('status' => 'received'));
	db::$con->exec('INSERT INTO order_return_item_parts (return_item_id, product_id, quantity, kept_quantity, kept_amount) VALUES (' . db::$con->lastInsertId() . ', 90, 4, ' . $units . ', ' . $units * 100 . '), (' . db::$con->lastInsertId() . ', 91, 4, 0, 0)');
};
$later = function ($parts, array $quantities = array(), array $options = array('source' => 'customer', 'user_id' => 7)) {
	$done = pg_return_create(5, 9, $quantities, 'changed_mind', '', array('parts' => $parts) + $options);

	return array($done['ok'], $done['error'], $done['code'], array_map(function ($row) { return array_map('intval', $row); }, db_items(
		'SELECT i.order_item_id AS line, i.quantity AS sets, p.product_id AS part, p.quantity AS units FROM order_return_items i INNER JOIN order_return_item_parts p ON p.return_item_id = i.id WHERE i.quantity = 0 ORDER BY p.id')));
};
$open = function () { return array_map(function ($line) { return array_column($line['kept_parts'], 'open', 'product_id'); }, pg_return_order_lines(5)); };

foreach (array('customer' => $customer, 'staff' => array('source' => 'panel', 'user_id' => 1), 'app' => array('source' => 'api', 'user_id' => 1, 'customer_rules' => true)) as $who => $options) {
	shop();
	$kept(3);
	$out['later_' . $who] = array($open(), $later(array(12 => array(90 => 2)), array(), $options), $open(), $later(array(12 => array(90 => '1')), array(), $options), $open());
}

$out['later_again'] = $later(array(12 => array(90 => 1)));
db::$con->exec("UPDATE order_returns SET status = 'rejected' WHERE id = 3");
$out['later_rejected'] = array($open(), $later(array(12 => array(90 => 1)))[0]);

shop();
$kept(3);
$out['later_more'] = $later(array(12 => array(90 => 4)));
$out['later_text'] = array_slice($later(array(12 => array(90 => 'a few'))), 0, 3);
$out['later_not_kept'] = $later(array(12 => array(91 => 1)));
$out['later_other_line'] = $later(array(11 => array(90 => 1)));
$out['later_other_address'] = $later(array(13 => array(90 => 1)));
$out['later_nothing'] = $later(array(12 => array(90 => '0')));
$out['later_beside'] = $later(array(12 => array(90 => 1)), array(11 => 2));
db::$open = false;
$out['later_late'] = $later(array(12 => array(90 => 1)));

// Sent twice: the second press finds the first one's return.
shop();
$kept(3);
$out['later_twice'] = array($later(array(12 => array(90 => 1))), $later(array(12 => array(90 => 1))), $open()[12]);

// Another request comes before Send is pressed.
shop();
$kept(3);
db::$meanwhile = function () use ($later) { $later(array(12 => array(90 => 2)), array(), array('source' => 'panel', 'user_id' => 1)); };
$out['later_meanwhile'] = array_slice($later(array(12 => array(90 => 2))), 0, 3);

// Staff say that units never left the shop: of 60 boxes 36 were sent.
db::$keeps = true;
$staff = array('source' => 'panel', 'user_id' => 1);
$never = function ($quantity, array $options = array()) use ($staff) {
	$done = ask(array(11 => $quantity), $options + array('never_left' => true) + $staff);

	return array($done[0], $done[1], array_map(function ($row) { return array((int) $row['quantity'], $row['unsent_quantity']); }, db_items('SELECT quantity, unsent_quantity FROM order_return_items ORDER BY id')));
};
$room = function () { return pg_return_never_left_rooms(5, pg_return_order_lines(5, 0, true)); };
shop(array(11 => 36));
$out['never_rooms'] = $room();
$out['never_24'] = $never(24);
$out['never_customer_after'] = left();
$out['never_again'] = $never(24);
$out['never_rooms_after'] = $room();
$out['never_loaded'] = array_map(function ($item) { return array($item['unsent_quantity'], $item['never_left']); }, pg_return_items_of(array(1))[1]);
$out['never_beside'] = ask(array(11 => 24), $staff);
db::$con->exec("UPDATE order_returns SET status = 'rejected'");
$out['never_rejected'] = array($room()[11], left());
shop(array(11 => 36));
$out['never_25'] = $never(25);
$out['never_by_customer'] = $never(5, array('source' => 'api', 'customer_rules' => true));
shop(array(11 => 36));
db::$meanwhile = function () { db::$con->exec('UPDATE order_items SET shipped_quantity = 40 WHERE id = 11'); };
$out['never_sent_meanwhile'] = $never(24);
shop(array(11 => 36));
$never(24);
db::$con->exec('UPDATE order_returns SET refunded_at = 100');
$out['never_refunded'] = array(left(), $room()[11], array_map(function ($item) { return array($item['unsent_quantity'], $item['never_left']); }, pg_return_items_of(array(1))[1]));
db::$keeps = false;

// Two sets came back, two are still with the buyer.
shop();
$kept(1, array(), 12, 2);
$out['later_with_the_set'] = $later(array(12 => array(90 => 1)), array(12 => 1));

shop();
$kept(1, array('status' => 'rejected'));
$out['later_given_back'] = $open()[12];

$reads = function () {
	db::$asked = array();
	left(true);

	return count(preg_grep('/order_return_item_parts/', db::$asked));
};
$out['later_reads'] = array((function () use ($reads) { shop(); return $reads(); })());
$kept(1);
held(11, 60);
$out['later_reads'][] = $reads();

echo '@@RESULT@@' . json_encode($out);
