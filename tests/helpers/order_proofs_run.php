<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real readers and writers of includes/fn/order_proofs.php over an
 * SQLite database held in memory. Prints what each story leaves as JSON after
 * @@RESULT@@.
 *
 * Not a test file: tests/order_proofs_test.php runs it as a process of its
 * own. The module is read into a namespace where the stand-ins below take the
 * place of the database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOrderProofs;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

class db
{
	public static $told = array();
	public static $con = null;
	public static $changed = 0;
	public static $ready = true;
	public static $before_insert = null;
	public static $bell = array();
}

function lang($value) { return is_array($value) ? $value['string'] : $value; }
function pg_schema_has($table, $column = '') { return db::$ready; }
function pg_return_unsent_ready() { return true; }
function pg_returns_ready() { return true; }
function pg_shipment_rows_ready() { return true; }
function pg_shipment_statuses() { return array('created', 'in_transit', 'delivered', 'returned'); }
function pg_announce($event, $data) { db::$told[] = array($event, $data); }
function pg_order_touch_sql() { return 'last_modified_timestamp = last_modified_timestamp + 1'; }
function create_notification($properties) { db::$bell[] = $properties['action'] . ' ' . $properties['title']; return count(db::$bell); }
function pg_order_item_active_sql($table = 'order_items') { return ' AND (' . $table . '.saved_for_later = 0)'; }
function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }
function mysqli_affected_rows($con) { return db::$changed; }

function db_q($sql, array $params = array())
{
	if ((strpos($sql, 'INSERT INTO order_item_proofs') === 0) && db::$before_insert) {
		$before = db::$before_insert;
		db::$before_insert = null;

		if ($before() === false) {
			return false;
		}
	}

	$statement = db::$con->prepare(str_replace('START TRANSACTION', 'BEGIN', $sql));
	// Integers stay integers: SQLite compares by type, MySQL does not.
	foreach (array_values($params) as $index => $value) {
		$statement->bindValue($index + 1, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
	}
	$statement->execute();
	db::$changed = $statement->rowCount();

	return $statement;
}

function db($sql) { return db_q($sql); }
function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_q($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_values($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { $value = db_q($sql)->fetchColumn(); return ($value === false) ? '' : $value; }

// The two readers of the units, loaded by the module itself, and its own.
require_once(__DIR__ . '/function_text.php');
\pg_test_functions_define(array(
	'includes/fn/order_list.php' => array('pg_order_line_refunded_sql', 'pg_order_line_returned_sql'),
	'includes/fn/units_to_send.php' => array('pg_shipment_left_shop_sql'),
	'includes/fn/order_follow_counts.php' => array('pg_order_gave_sql'),
	'includes/fn/privacy_export.php' => array('_pg_privacy_export_in'),
), 'PgOrderProofs');

function e($value) { return str_replace("'", "''", (string) $value); }
function pg_order_item_preorder_ready() { return true; }

// Asked for with function_exists(), which reads the global name.
eval('function pg_booking_deposit_ready() { return true; }');

eval('namespace PgOrderProofs; ' . preg_replace('/^<\?php/', '', str_replace("\r\n", "\n", preg_replace('/^\s*require_once\(.*(order_list|units_to_send|order_follow_counts)\.php.*$/m', '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php')))));

// The erase screen's reader, without its own loading of the module above.
eval('namespace PgOrderProofs; ' . preg_replace('/^\s*require_once\(.*$/m', '', \pg_test_function_text('includes/fn/privacy_public_addresses.php', 'pg_privacy_coming_proofs')));

// Product 1 is marked, 2 is not, 3 is an unmarked set of which 1 is a part.
// Order 10 holds one of each of 1 and 2, 11 only the unmarked one, 12 is
// cancelled, 13 is a cart, 14 has its marked line saved for later, 15 a line
// whose product is deleted, 16 the set, 17 is from before the mark.
db::$con = new \PDO('sqlite::memory:');
db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

foreach (array(
	"CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, order_number INT, reference_code TEXT, billing_email_address TEXT DEFAULT 'ada@example.test', billing_first_name TEXT DEFAULT 'Ada', type TEXT DEFAULT 'online', follows_kind TEXT DEFAULT '', last_modified_timestamp INT DEFAULT 0)",
	"CREATE TABLE products (id INTEGER PRIMARY KEY, proof_required INT)",
	"CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT DEFAULT 0, product_id INT, saved_for_later INT DEFAULT 0, proof_required INT DEFAULT 0, quantity INT DEFAULT 1, shipped_quantity INT DEFAULT 0, show_shipped_quantity INT DEFAULT 0, preorder_date TEXT)",
	"CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INT, ship_date TEXT DEFAULT '0000-00-00')",
	"CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, status TEXT DEFAULT 'created', delivered_at INT DEFAULT 0, source TEXT DEFAULT 'panel')",
	"CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, refund_type TEXT DEFAULT 'refund', notes TEXT)",
	"CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, refunded_at INT DEFAULT 0, refund_amount INT DEFAULT 1, exchange_order_id INT DEFAULT 0)",
	"CREATE TABLE order_return_items (id INTEGER PRIMARY KEY, return_id INT, order_item_id INT, quantity INT, unsent_quantity INT)",
	"CREATE TABLE files (id INTEGER PRIMARY KEY, name TEXT)",
	"CREATE TABLE bookings (id INTEGER PRIMARY KEY, order_id INT, status TEXT, end_at INT)",
	"CREATE TABLE order_item_proofs (id INTEGER PRIMARY KEY, order_id INT, order_item_id INT, version INT, file_id INT, note TEXT, status TEXT, sent_by INT DEFAULT 0, sent_at INT DEFAULT 0, answered_by INT DEFAULT 0, answer_name TEXT DEFAULT '', answer_note TEXT, answered_at INT DEFAULT 0, reminded_at INT DEFAULT 0, reminders INT DEFAULT 0, updated_at INT DEFAULT 0, UNIQUE (order_item_id, version))",
	"INSERT INTO products VALUES (1, 1), (2, 0), (3, 0)",
	"INSERT INTO orders (id, status, order_number, reference_code) VALUES (10, 'complete', 1010, 'R10'), (11, 'exported', 1011, 'R11'), (12, 'cancelled', 1012, 'R12'), (13, 'incomplete', 0, 'R13'), (14, 'complete', 1014, 'R14'), (15, 'complete', 1015, 'R15'), (16, 'complete', 1016, 'R16'), (17, 'complete', 1017, 'R17')",
	"INSERT INTO order_items (id, order_id, product_id, saved_for_later) VALUES (101, 10, 1, 0), (102, 10, 2, 0), (111, 11, 2, 0), (121, 12, 1, 0), (131, 13, 1, 0), (141, 14, 1, 1), (151, 15, 99, 0), (161, 16, 3, 0), (171, 17, 1, 0)",
	"INSERT INTO files VALUES (1, 'a.pdf'), (2, 'b.pdf'), (3, 'c.pdf')",
) as $sql) {
	db::$con->exec($sql);
}

$all = array(10, 11, 12, 13, 14, 15, 16, 17, 18);

// The orders that wait, as the reader says it and as the condition does.
$waiting = function () use ($all) {
	$read = array();

	foreach (pg_order_proofs_of_orders($all) as $id => $order) {
		if ($order['waits']) {
			$read[] = $id;
		}
	}

	sort($read);

	return array($read, array_map('intval', db_values("SELECT o.id FROM orders AS o WHERE " . pg_order_proof_waits_sql('o') . " ORDER BY o.id")));
};
$line = function ($order_id, $line_id) {
	$orders = pg_order_proofs_of_orders($order_id);

	return $orders[$order_id]['lines'][$line_id]['state'] ?? null;
};
$versions = function ($line_id) { return array_map(function ($row) { return $row['version'] . ' ' . $row['status']; }, db_items("SELECT version, status FROM order_item_proofs WHERE order_item_id = " . $line_id . " ORDER BY version")); };
$code = function ($answer) { return $answer['ok'] ? 'ok' : $answer['code']; };
$now = 1800000000;
$result = array();

$marks = function () { return array_map('intval', db_values("SELECT id FROM order_items WHERE proof_required = 1 ORDER BY id")); };

$result['before the completion'] = array($marks(), $waiting());

// What the completion does for each order but the old one.
foreach (array(10, 11, 12, 14, 15, 16) as $id) {
	pg_order_proof_mark_lines($id);
}

$result['marked'] = array($marks(), $line(17, 171), $line(16, 161));

// A line that is inserted with its mark. SQLite has no INSERT ... SET, so the
// expression alone is read.
$own = array();

foreach (array(1, 2, 99) as $id) {
	$own[] = (int) db_value('SELECT ' . str_replace(', proof_required = ', '', pg_order_proof_line_mark_sql($id)));
}

db::$ready = false;
$own[] = pg_order_proof_line_mark_sql(1);
db::$ready = true;
$result['own statement'] = $own;

$result['nothing sent'] = array($waiting(), $line(10, 101), $line(10, 102));

$first = pg_order_proof_send(101, 1, ' Front ', 7, $now);
$result['sent'] = array($first['ok'], (int) $first['proof']['version'], $first['proof']['note'], (int) $first['proof']['order_id'], (int) $first['proof']['sent_by'], $line(10, 101), $waiting());

$id = $first['proof']['id'];
$result['refused answers'] = array(
	$code(pg_order_proof_answer($id, 'approved', ' ', '', 0, $now)),
	$code(pg_order_proof_answer($id, 'changes', 'Ada', '', 0, $now)),
	$code(pg_order_proof_answer($id, 'replaced', 'Ada', 'x', 0, $now)),
	$code(pg_order_proof_answer($id, 'changes', 'Shop', 'x', 7, $now)),
	$code(pg_order_proof_answer($id, 'approved', 'Shop', '', 7, $now)),
	$code(pg_order_proof_answer(999, 'approved', 'Ada', '', 0, $now)),
	$versions(101));

$back = pg_order_proof_answer($id, 'changes', 'Ada', 'Bigger', 0, $now + 5);
$result['changes'] = array($code($back), $back['proof']['answer_name'], $back['proof']['answer_note'], (int) $back['proof']['answered_at'], (int) $back['proof']['updated_at'], $line(10, 101), $waiting()[0]);
$result['answered once'] = $code(pg_order_proof_answer($id, 'approved', 'Ada', '', 0, $now + 6));

$second = pg_order_proof_send(101, 2, '', 7, $now + 10);
$result['second'] = array($versions(101), $code(pg_order_proof_answer($id, 'approved', 'Ada', '', 0, $now + 11)));

$staff = pg_order_proof_answer($second['proof']['id'], 'approved', 'Shop', 'By phone', 7, $now + 12);
$result['staff'] = array($code($staff), (int) $staff['proof']['answered_by'], $line(10, 101), $waiting());

$third = pg_order_proof_send(101, 3, '', 7, $now + 20);
$result['after the approval'] = array($versions(101), $line(10, 101), $waiting());

// The number is taken by somebody else between the two statements.
db::$before_insert = function () { return false; };
$again = pg_order_proof_send(101, 1, '', 7, $now + 30);
// Refused sends and answers, and a version replaced, tell nobody.
$result['told'] = array_map(function ($event) { return implode(' ', array($event[0], $event[1]['order_number'], $event[1]['version'], $event[1]['answered_by'] ?? '-')); }, db::$told);
$result['number taken'] = array($code($again), $versions(101));

$result['refused sends'] = array(
	$code(pg_order_proof_send(101, 0, '', 7, $now)),
	$code(pg_order_proof_send(101, 44, '', 7, $now)),
	$code(pg_order_proof_send(121, 1, '', 7, $now)),
	$code(pg_order_proof_send(131, 1, '', 7, $now)),
	$code(pg_order_proof_send(141, 1, '', 7, $now)),
	$code(pg_order_proof_send(999, 1, '', 7, $now)),
	$code(pg_order_proof_send(101, 1, str_repeat('ş', PG_ORDER_PROOF_TEXT_MAX + 1), 7, $now)));

// A line with no mark, and one whose product is gone, wait once one is sent.
pg_order_proof_send(111, 1, '', 7, $now);
pg_order_proof_send(151, 1, '', 7, $now);
$result['without a mark'] = array($line(11, 111), $line(15, 151), $waiting());

// Ten answers of the last hour stop the eleventh.
for ($i = 0; $i < 10; $i++) {
	pg_order_proof_answer(pg_order_proof_send(111, 1, '', 7, $now + 100)['proof']['id'], 'changes', 'Ada', 'x', 0, $now + 100);
}

$last = pg_order_proof_send(111, 1, '', 7, $now + 101)['proof']['id'];
$result['often'] = array($code(pg_order_proof_answer($last, 'approved', 'Ada', '', 0, $now + 102)), $code(pg_order_proof_answer($last, 'approved', 'Ada', '', 0, $now + 3700)));

db::$con->exec("UPDATE orders SET status = 'cancelled' WHERE id = 10");
$result['cancelled'] = array(in_array(10, $waiting()[0], true), in_array(10, $waiting()[1], true), $code(pg_order_proof_answer($again['proof']['id'], 'approved', 'Ada', '', 0, $now + 9000)));

// The product's switch, turned after the orders.
db::$con->exec("INSERT INTO orders (id, status, order_number, reference_code) VALUES (18, 'complete', 1018, 'R18')");
db::$con->exec("INSERT INTO order_items (id, order_id, product_id) VALUES (181, 18, 1)");
pg_order_proof_mark_lines(18);
$before = $waiting();
db::$con->exec("UPDATE products SET proof_required = 1 - proof_required");
$result['switch turned'] = array($before === $waiting(), $line(18, 181), $line(17, 171));

// A copy of order 18, bought after the switch: its lines are lines of their
// own, marked by the product as it is now.
db::$con->exec("INSERT INTO orders (id, status, order_number, reference_code) VALUES (19, 'complete', 1019, 'R19')");
db::$con->exec("INSERT INTO order_items (id, order_id, product_id) VALUES (191, 19, 1), (192, 19, 2)");
pg_order_proof_mark_lines(19);
$result['copy'] = array($line(19, 191), $line(19, 192));

// Orders that follow another: an exchange is new goods, one sent again is
// goods that had left, so their proof was answered.
foreach (array(20 => 'exchange', 21 => 'resend_wrong', 22 => 'resend_lost') as $id => $kind) {
	db::$con->exec("INSERT INTO orders (id, status, order_number, reference_code, follows_kind) VALUES (" . $id . ", 'complete', " . (1000 + $id) . ", 'R" . $id . "', '" . $kind . "')");
	db::$con->exec("INSERT INTO order_items (id, order_id, product_id) VALUES (" . $id . "1, " . $id . ", 2)");
	pg_order_proof_mark_lines($id);
	$result['follows'][$kind] = array($line($id, $id . '1'), pg_order_proof_notify_staff($id));
}

// Staff may still ask the buyer about goods sent again.
pg_order_proof_send(211, 1, '', 7, $now);
$result['follows']['asked'] = $line(21, 211);
db::$bell = array();

// What has been sent or given back waits for nobody. Every line is marked;
// the word is what the shop knows of it.
$story = function ($id, $type, $line, $more) use ($marks) {
	db::$con->exec("INSERT INTO orders (id, status, order_number, reference_code, type) VALUES (" . $id . ", 'complete', " . (1000 + $id) . ", 'R', '" . $type . "')");
	db::$con->exec("INSERT INTO ship_tos (id, order_id) VALUES (" . $id . ", " . $id . ")");
	db::$con->exec("INSERT INTO order_items (id, order_id, ship_to_id, product_id, proof_required, quantity, shipped_quantity, show_shipped_quantity) VALUES (" . $id . "1, " . $id . ", " . $id . ", 2, 1, " . $line . ")");

	foreach ($more as $sql) {
		db::$con->exec($sql);
	}
};
$parcel = function ($id, $source, $status) {
	return "INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, source, status) VALUES (" . $id . ", " . $id . ", 'T" . $id . "', '" . $source . "', '" . $status . "')";
};
$dated = function ($id) { return "UPDATE ship_tos SET ship_date = '2026-12-20' WHERE id = " . $id; };
$stories = array(
	'nothing yet' => array('online', '2, 0, 0', array()),
	'an estimate of the ship date' => array('online', '2, 0, 0', array('dated')),
	'all typed as shipped' => array('online', '2, 2, 1', array()),
	'a part typed as shipped' => array('online', '2, 1, 1', array()),
	'a parcel that left' => array('online', '2, 0, 0', array('panel created')),
	'a label nobody sent' => array('online', '2, 0, 0', array('carrier created')),
	'a label on its way' => array('online', '2, 0, 0', array('carrier in_transit')),
	'a parcel without it' => array('online', '2, 0, 1', array('panel created')),
	'a marketplace number' => array('marketplace', '2, 0, 0', array('marketplace created')),
	'a marketplace says shipped' => array('marketplace', '2, 0, 0', array('marketplace created', 'dated')),
	'a marketplace order the shop sent' => array('marketplace', '2, 0, 0', array('panel created')),
	'a counter sale' => array('local', '2, 0, 0', array()),
	'refunded whole' => array('online', '2, 0, 0', array('refund 2')),
	'refunded in part' => array('online', '2, 0, 0', array('refund 1')),
	'one sent, one refunded' => array('online', '2, 1, 1', array('refund 1')),
	'a counter sale returned' => array('local', '2, 0, 0', array('return 2')),
	'a counter pre-order that waits' => array('local', '2, 0, 1', array('preorder')),
	'a counter pre-order handed over in part' => array('local', '2, 1, 1', array('preorder')),
	'a counter pre-order handed over' => array('local', '2, 2, 1', array('preorder')),
	'a counter pre-order, one handed over, one refunded' => array('local', '2, 1, 1', array('preorder', 'refund 1')),
	'a deposit of a booking ahead' => array('online', '1, 0, 0', array('booking confirmed ahead')),
	'a deposit of a request ahead' => array('online', '1, 0, 0', array('booking requested ahead')),
	'a deposit of a booking that is over' => array('online', '1, 0, 0', array('booking confirmed over')),
	'a deposit kept of a cancelled booking' => array('online', '1, 0, 0', array('booking cancelled ahead')),
	'a deposit kept of a no-show' => array('online', '1, 0, 0', array('booking no_show over')),
	'a deposit of a booking marked done' => array('online', '1, 0, 0', array('booking done ahead')),
);
$story_id = 30;

foreach ($stories as $word => $told) {
	$story_id++;
	$more = array();

	foreach ($told[2] as $what) {
		$part = explode(' ', $what);

		if ($part[0] === 'dated') {
			$more[] = $dated($story_id);
		} elseif ($part[0] === 'preorder') {
			$more[] = "UPDATE order_items SET preorder_date = '2026-12-01' WHERE id = " . $story_id . "1";
		} elseif ($part[0] === 'refund') {
			$more[] = "INSERT INTO order_refunds (order_id, notes) VALUES (" . $story_id . ", 'lines:" . $story_id . "1=" . $part[1] . "')";
		} elseif ($part[0] === 'booking') {
			$more[] = "INSERT INTO bookings (order_id, status, end_at) VALUES (" . $story_id . ", '" . $part[1] . "', " . (time() + (($part[2] === 'over') ? -60 : 86400)) . ")";
		} elseif ($part[0] === 'return') {
			$more[] = "INSERT INTO order_returns (id, order_id, refunded_at) VALUES (" . $story_id . ", " . $story_id . ", 5)";
			$more[] = "INSERT INTO order_return_items (return_id, order_item_id, quantity) VALUES (" . $story_id . ", " . $story_id . "1, " . $part[1] . ")";
		} else {
			$more[] = $parcel($story_id, $part[0], $part[1]);
		}
	}

	$story($story_id, $told[0], $told[1], $more);
	$one = pg_order_proofs_of_orders($story_id)[$story_id];
	$address = (int) db_value("SELECT COUNT(*) FROM ship_tos INNER JOIN orders ON orders.id = ship_tos.order_id WHERE ship_tos.id = " . $story_id . " AND " . pg_order_proof_address_waits_sql());
	$order = (int) db_value("SELECT COUNT(*) FROM orders WHERE id = " . $story_id . " AND " . pg_order_proof_waits_sql());
	$result['given back'][$word] = $one['lines'][$story_id . '1']['given_back'];
	$result['stories'][$word] = ($one['state'] ?? '') . (($one['waits'] && ($address === 1) && ($order === 1)) ? 'waits' : ((!$one['waits'] && ($address === 0) && ($order === 0)) ? 'done' : 'the readers differ'));
}

$result['waiting list'] = array_keys(pg_order_proofs_waiting(array(31, 33, 34)));
$result['bell'] = array(pg_order_proof_notify_staff(31), pg_order_proof_notify_staff(33), pg_order_proof_notify_staff(11), db::$bell);
$stamp = function () { return (int) db_value("SELECT last_modified_timestamp FROM orders WHERE id = 31"); };
$before = $stamp();
$told = pg_order_proof_send(311, 1, '', 7, $now);
$sent_stamp = $stamp();
pg_order_proof_answer($told['proof']['id'], 'approved', 'Ada', '', 0, $now);
$result['stamp'] = array($before, $sent_stamp, $stamp());

// The same stories, each with a proof the buyer has not answered: whether the
// erase screen names it, beside whether the proof's page takes an answer.
$story_id = 30;

foreach (array_keys($stories) as $word) {
	$story_id++;
	db::$con->exec("UPDATE order_item_proofs SET status = 'replaced' WHERE order_id = " . $story_id);
	db::$con->exec("INSERT INTO order_item_proofs (order_id, order_item_id, version, file_id, status) VALUES (" . $story_id . ", " . $story_id . "1, 9, 1, 'sent')");
	$told = pg_privacy_coming_proofs(array((int) ($story_id . '1')));
	$result['erase screen'][$word] = array($told ? $told[0]['text'] . ' ' . $told[0]['count'] : '', pg_order_proof_line_closed(pg_order_proof_line($story_id . '1')) === '');
}

db::$con->exec("UPDATE orders SET status = 'cancelled' WHERE id = 31");
$result['erase screen of others'] = array(pg_privacy_coming_proofs(array(311)), pg_privacy_coming_proofs(array()), pg_privacy_coming_proofs(array(321, 331)));

db::$ready = false;
pg_order_proof_mark_lines(17);
$result['before the upgrade'] = array(pg_order_proofs_of_orders($all), pg_order_proof_waits_sql(), pg_order_proof_line(101), $code(pg_order_proof_send(101, 1, '', 7)), $code(pg_order_proof_answer($id, 'approved', 'Ada', '')));

echo '@@RESULT@@' . json_encode($result);
