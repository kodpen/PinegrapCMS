<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what staff do with a statement of withdrawal
 * (includes/fn/withdrawal_staff.php), the return it opens
 * (pg_return_create()) and the page of a shop that is switched off
 * (pg_withdrawal_online_on()) with the real modules over an SQLite database
 * held in memory. Prints what each story leaves as JSON after @@RESULT@@.
 *
 * Not a test file: tests/withdrawal_staff_test.php runs it as a process of
 * its own. The modules are read into a namespace where the stand-ins below
 * take the place of the database, the mail and the bell.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgWithdrawalStaff;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once(__DIR__ . '/sqlite.php');
require_once(dirname(__DIR__, 2) . '/pinegrap/functions.php');

foreach (array('order_line_title', 'return_tickets', 'return_sent', 'return_exchange', 'units_to_send', 'withdrawal_staff') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

date_default_timezone_set('Europe/Berlin');

foreach (array('PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap', 'URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'shop.example.test', 'ORGANIZATION_NAME' => 'Tassen & Co', 'EMAIL_ADDRESS' => 'site@example.test',
	'ECOMMERCE_EMAIL_ADDRESS' => 'orders@example.test', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours', 'ECOMMERCE_SHIPPING' => true, 'DB_DATABASE' => 'shop') as $name => $value) {
	define($name, $value);
}

class db
{
	public static $now = 0;
	public static $con = null;
	public static $changed = 0;
	public static $queries = 0;
	public static $off = false;
	public static $config = array();
	public static $left = array();
	public static $told = array();
	public static $meanwhile = null;
	public static $country = 'DE';
	public static $quicker = false;
	public static $at_bell = null;
	public static $address = 'Musterweg 1';
}

// The clock of the test.
function time() { return db::$now; }
function date($format, $time = null) { return \date($format, ($time === null) ? db::$now : $time); }

function pg_schema_has($table, $column = '') { return !in_array($column, array('gives_tickets', 'fit_quantity', 'legal_acceptance'), true); }
function pg_event_tickets_ready() { return false; }
function pg_audit_ready() { return false; }
function pg_order_charged_ready() { return false; }
function pg_shop_off() { return db::$off; }
function pg_config_text($name) { return (string) (db::$config[$name] ?? ''); }
function pg_config_text_save($name, $value) { db::$config[$name] = $value; return true; }
function pg_config_text_claim($name, $expected, $value) { if (db::$quicker || (pg_config_text($name) !== $expected)) { return false; } db::$config[$name] = $value; return true; }
function pg_return_shop_country() { return db::$country; }
function pg_return_reminder_job_switch_on() { return true; }
function pg_return_announce($event, $return, $extra = array()) { db::$told[] = $event; }
function pg_return_send_decision_mail($id, $changed = false) { db::$told[] = 'mail: return ' . $id; return true; }
function pg_return_send_address() { return db::$address; }
function pg_return_undelivered_waiting($order_id) { return false; }
function pg_return_tickets_lines($lines) { return $lines; }
function pg_return_pieces_lines($lines) { return $lines; }
function pg_order_mail_address($order_id) { return 'home@example.com'; }
function pg_audit($action, $type, $id, $before, $after, $label) { db::$told[] = 'audit: ' . $action . ' ' . $type . ' ' . $id; return true; }
function log_activity($line) { db::$told[] = 'log: ' . $line; }
function pg_shop_off_delivery_changed() { db::$config['withdrawal_order_open'] = ''; }
function create_notification($row)
{
	$then = db::$at_bell;
	db::$at_bell = null;

	if ($then) {
		$then();
	}

	db::$told[] = 'bell: ' . $row['action'] . ' ' . $row['form_id'] . ' ' . $row['order_total'];

	return 1;
}
function email($mail) { db::$told[] = 'mail: ' . $mail['to'] . ' ' . $mail['subject']; db::$config['body'] = $mail['body']; return true; }
function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }
function mysqli_affected_rows($con) { return db::$changed; }
function e($value) { return str_replace("'", "''", (string) $value); }

function pg_return_delivery_state($order_id, $ship_to_id, $today = '')
{
	if ($ship_to_id === 0) {
		return pg_return_undelivered_state();
	}

	$row = db_item('SELECT * FROM ship_tos WHERE id = ' . (int) $ship_to_id);
	$told = (int) $row['delivered_told_at'];

	return array('ship_to' => array('id' => $ship_to_id, 'name' => $row['name'], 'ship_to_name' => 'myself'), 'parcels' => array(), 'goods_left' => (bool) (db::$left[$ship_to_id] ?? ($told > 0)),
		'window' => ($told > 0) ? pg_return_window(array('delivered' => date('Y-m-d', $told)), ($today !== '') ? $today : date('Y-m-d')) : null);
}

function pg_legal_withdrawal_of_order($order_id, $today = '')
{
	return pg_legal_withdrawal_deadline(array_map(function ($id) use ($order_id, $today) { return pg_return_delivery_state($order_id, (int) $id, $today)['window']; }, db_values('SELECT id FROM ship_tos WHERE order_id = ' . (int) $order_id)));
}

function db_q($sql, array $params = array())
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

	db::$queries++;
	$statement = db::$con->prepare(str_replace(array('START TRANSACTION', 'UNIX_TIMESTAMP()'), array('BEGIN', (string) db::$now), $sql));

	foreach (array_values($params) as $index => $value) {
		$statement->bindValue($index + 1, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
	}

	$statement->execute();
	db::$changed = $statement->rowCount();

	return $statement;
}

function db($sql) { return db_q($sql); }

// PHP 7.1 gives every column as text.
function db_items($sql)
{
	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, db_q($sql)->fetchAll(\PDO::FETCH_ASSOC));
}

function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function db_values($sql) { return array_map('current', db_items($sql)); }

$stand_ins = 'return_shop_country|return_reminder_job_switch_on|return_announce|return_send_decision_mail|return_send_address|return_undelivered_waiting|return_tickets_lines|return_pieces_lines|return_delivery_state';

foreach (array('order_line_title', 'return_period', 'return_pieces', 'return_sent', 'return_exchange', 'units_to_send', 'order_follow_counts', 'store_credit_points', 'returns', 'return_tickets', 'withdrawals', 'withdrawal_online', 'withdrawal_receipt', 'withdrawal_staff') as $module) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));
	$source = preg_replace('/^function pg_(' . $stand_ins . ')\(/m', 'function real_$1(', $source);
	$source = preg_replace('/^(define\(|\s*require_once\().*$/m', '', $source);
	eval('namespace PgWithdrawalStaff; ' . preg_replace('/^<\?php/', '', $source));
}

$day = 86400;
$now = db::$now = strtotime('2026-12-10 12:00:00');

// Order 5: 3 mugs (11) and a ring (12) to address 9, 2 lids (13) to address
// 10. $told: address => when it was announced as delivered; $left: addresses
// goods left for with no such time.
function shop(array $told = array(), array $left = array())
{
	db::$con = \pg_test_sqlite();
	db::$left = array_fill_keys($left, true);
	db::$told = array();
	db::$meanwhile = null;
	db::$off = false;
	db::$config = array('withdrawal_online' => '1');
	db::$address = 'Musterweg 1';

	foreach (array(
		"CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, reference_code TEXT, status TEXT, type TEXT, user_id INT DEFAULT 0, contact_id INT DEFAULT 0, order_date INT, billing_email_address TEXT, billing_first_name TEXT, billing_last_name TEXT, billing_country TEXT)",
		"CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INT, name TEXT, delivered_told_at INT DEFAULT 0)",
		"CREATE TABLE products (id INT, short_description TEXT, withdrawal_exempt TEXT DEFAULT '', gift_card INT DEFAULT 0, shippable INT DEFAULT 1, selection_type TEXT DEFAULT '', membership_renewal INT DEFAULT 0, grant_private_access INT DEFAULT 0, recurring INT DEFAULT 0, gives_tickets INT DEFAULT 0)",
		"CREATE TABLE gift_cards (id INT, order_item_id INT)",
		"CREATE TABLE calendar_events (id INT, reservations INT)",
		"CREATE TABLE order_items (id INT, order_id INT, ship_to_id INT, product_id INT, product_name TEXT, product_title TEXT DEFAULT '', quantity INT, price INT DEFAULT 100, shipped_quantity INT DEFAULT 0, show_shipped_quantity INT DEFAULT 0, saved_for_later INT DEFAULT 0, calendar_event_id INT DEFAULT 0, preorder_date INT DEFAULT 0)",
		"CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, source TEXT, status TEXT, created_at INT DEFAULT 0, shipped_at INT DEFAULT 0, delivered_at INT DEFAULT 0)",
		"CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, refund_type TEXT, notes TEXT, created_at INT)",
		"CREATE TABLE order_return_items (id INTEGER PRIMARY KEY, return_id INT, order_item_id INT, quantity INT, pieces TEXT, exchange_product_id INT DEFAULT 0)",
		"CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, exchange_order_id INT DEFAULT 0, ship_to_id INT, status TEXT, reason TEXT, customer_note TEXT, decision_note TEXT, source TEXT, carrier TEXT DEFAULT '', carrier_code TEXT DEFAULT '', tracking_number TEXT DEFAULT '', requested_by INT, requested_at INT, decided_by INT DEFAULT 0, decided_at INT DEFAULT 0, updated_at INT, shipped_at INT DEFAULT 0, received_at INT DEFAULT 0, refunded_at INT DEFAULT 0, closed_at INT DEFAULT 0, refund_amount INT DEFAULT 0, withdrawal_id INT DEFAULT 0)",
		"CREATE TABLE order_withdrawals (id INTEGER PRIMARY KEY, order_id INT, user_id INT, name TEXT, email TEXT, whole INT, note TEXT, source TEXT, language TEXT, status TEXT, submitted_at INT, receipt_sent_at INT DEFAULT 0, handled_at INT DEFAULT 0, handled_by INT DEFAULT 0, staff_note TEXT, updated_at INT)",
		"CREATE TABLE order_withdrawal_items (id INTEGER PRIMARY KEY, withdrawal_id INT, order_item_id INT, quantity INT)",
		"INSERT INTO orders VALUES (5, '1005', 'REF5', 'complete', 'online', 0, 0, " . (time() - 3 * 86400) . ", 'zoe@example.com', 'Zoe', 'Weiss', 'DE')",
		"INSERT INTO products (id, short_description) VALUES (1, 'Mug'), (2, 'Ring'), (3, 'Lid')",
		"INSERT INTO ship_tos (id, order_id, name) VALUES (9, 5, 'Zoe'), (10, 5, 'Erna')",
		"INSERT INTO order_items (id, order_id, ship_to_id, product_id, product_name, quantity) VALUES (11, 5, 9, 1, 'mug', 3), (12, 5, 9, 2, 'ring', 1), (13, 5, 10, 3, 'lid', 2)",
	) as $sql) {
		db::$con->exec($sql);
	}

	foreach ($told as $id => $time) {
		db::$con->exec('UPDATE ship_tos SET delivered_told_at = ' . (int) $time . ' WHERE id = ' . (int) $id);
	}
}

// A statement: pieces by line, or the whole order.
function state($lines, $ago = 0)
{
	return pg_withdrawal_create(5, array('name' => 'Zoe Weiss', 'email' => 'zoe@example.com', 'whole' => ($lines === 'whole'), 'lines' => is_array($lines) ? $lines : array(), 'note' => ''), array('source' => 'lookup', 'language' => 'en', 'time' => time() - $ago))['id'];
}

function open($id, $ship_to_id, array $options = array())
{
	$done = pg_withdrawal_open_return($id, $ship_to_id, $options, 7);

	return array($done['ok'], $done['code'], $done['id'], $done['approved'] ? $done['approved']['ok'] : null, $done['handled']);
}

function returns() { return array_map('array_values', db_items('SELECT order_returns.id, status, source, withdrawal_id, order_item_id, quantity FROM order_returns INNER JOIN order_return_items ON return_id = order_returns.id ORDER BY order_returns.id, order_item_id')); }
function status($id) { return (string) pg_withdrawal_load($id)['status']; }

function moves($id)
{
	$standing = pg_withdrawal_standing(pg_withdrawal_load($id));

	return array('cancel' => $standing['cancel'], 'refuse' => $standing['refuse'], 'returns' => $standing['returns'],
		'deliveries' => array_map(function ($delivery) { return array($delivery['sent'], array_column($delivery['lines'], 'quantity')); }, $standing['deliveries']));
}

$out = array();

// Who is told of a new one, and what the mail says.
shop();
pg_withdrawal_tell_staff(state(array(11 => 2)));
$out['told'] = db::$told;
$out['body'] = db::$config['body'];

// Two of three mugs, delivered: the return takes those two and no more.
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 2));
$out['before'] = moves($id);
db::$told = array();
$out['opened'] = open($id, 9, array('carrier_code' => 'R1'));
$out['said'] = db::$told;
$out['row'] = returns();
$out['approval'] = array_values(db_item('SELECT carrier_code, requested_by, decided_by, reason FROM order_returns'));
$out['again'] = array(open($id, 9), status($id), count(returns()));
$out['refused after'] = pg_withdrawal_refuse($id, 'no', 7)['code'];

// The same press by somebody else while this one waited for the lock.
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 2));
db::$meanwhile = function () use ($id) { open($id, 9); };
$out['at once'] = array(open($id, 9), count(returns()), status($id));
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 2));
db::$meanwhile = function () use ($id) { pg_withdrawal_refuse($id, 'Too late', 8); };
$out['refused meanwhile'] = array(open($id, 9), count(returns()), status($id));

// The whole order, one address delivered and one not sent.
shop(array(9 => $now - 2 * $day));
$id = state('whole');
$out['two addresses'] = moves($id);
$out['two opened'] = array(open($id, 9), open($id, 10), status($id), moves($id));
$out['handled'] = array(pg_withdrawal_mark_handled($id, ' ', 7)['code'], pg_withdrawal_mark_handled($id, 'Rest refunded', 7)['ok'], pg_withdrawal_mark_handled($id, 'Once more', 8)['code'], pg_withdrawal_load($id)['staff_note']);

// Another statement of the same line, and a return of its own, keep theirs.
shop(array(9 => $now - 2 * $day));
$first = state(array(11 => 1));
$second = state(array(11 => 2), 120);
$out['two statements'] = array(open($first, 9), open($second, 9), array_column(returns(), 5));
$out['without a statement'] = array(pg_return_create(5, 9, array(12 => 1), 'changed_mind', '', array('source' => 'withdrawal'))['code'], pg_return_create(5, 9, array(12 => 1), 'changed_mind', '', array('source' => 'withdrawal', 'withdrawal_id' => 99))['code']);

// Nothing sent: the cancellation, from whatever door, answers it.
shop();
$id = state('whole');
$out['not sent'] = moves($id);
db::$con->exec("UPDATE orders SET status = 'cancelled'");
$out['cancelled'] = array(open($id, 9)[1], pg_withdrawals_order_cancelled(5, 7), status($id), pg_withdrawals_order_cancelled(5, 7));
shop();
$out['some of it not sent'] = moves(state(array(11 => 3)))['cancel'];

// What was sent to no address, and an approval that would name no address.
shop();
db::$con->exec("UPDATE order_items SET ship_to_id = 0, calendar_event_id = 1 WHERE id = 13");
db::$con->exec("INSERT INTO calendar_events VALUES (1, 1)");
$id = state(array(13 => 2));
$out['no address'] = array(moves($id), open($id, 0), array_slice(returns()[0], 1, 1), status($id));
shop(array(9 => $now - 2 * $day));
db::$address = '';
$id = state(array(11 => 1));
$out['needs a note'] = array(open($id, 9), count(returns()), open($id, 9, array('note' => 'Send it to us'))[0]);

// Refused: the reason is asked for, mailed to both addresses, and the pieces
// can be named again; an erased address gets none.
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 3));
$out['no reason'] = pg_withdrawal_refuse($id, "\n", 7)['code'];
db::$told = array();
$done = pg_withdrawal_refuse($id, 'Late <b>', 7);
$out['refused'] = array($done['ok'], $done['mailed'], db::$told, strpos(db::$config['body'], 'Late &lt;b&gt;') !== false, pg_withdrawal_order_state(5)['lines'][11]['can']);
$out['erased'] = array_column(pg_withdrawal_buyer_messages(array('email' => str_repeat('a', 64)) + pg_withdrawal_load($id), function () { return array('subject' => '', 'body' => ''); }), 'to');

// The reminders: once at 3 days, once at 10, none once it is answered.
shop();
$id = state(array(11 => 1), 0);
$other = state(array(11 => 2), 60);
$rung = function ($days) use ($now, $day) { db::$told = array(); pg_withdrawals_remind($now + $days * $day); return db::$told; };
$out['reminded'] = array($rung(1), $rung(4), $rung(4), pg_withdrawal_mark_handled($other, 'done', 7)['ok'], $rung(11), $rung(12));
shop();
state(array(11 => 1), 0);
$out['reminded late'] = $rung(30);

// The page of a shop that is switched off.
$on = function ($time) { $asked = db::$queries; $answer = pg_withdrawal_online_on(); return array($answer, db::$queries > $asked, db::$config['withdrawal_order_open'] ?? ''); };
shop(array(9 => $now - 40 * $day, 10 => $now - 40 * $day));
db::$con->exec('UPDATE orders SET order_date = ' . ($now - 50 * $day));
$out['shop on'] = $on($now);
db::$off = true;
$out['off, none'] = array(array_slice($on($now), 0, 2), array_slice($on($now), 0, 2));
$at = function ($time) { return pg_withdrawal_order_still_open($time); };
db::$con->exec('UPDATE ship_tos SET delivered_told_at = ' . ($now - 14 * $day) . ' WHERE id = 10');
$out['off, the last day'] = array($at($now + 60), $at($now + 3700), $at($now + 3700 + $day), $at($now + 3700 + 3 * $day));
db::$config['withdrawal_order_open'] = '';
db::$con->exec("UPDATE products SET withdrawal_exempt = 'perishable'");
$out['off, no right'] = $at($now);
// The kept "no" ends with the period, a new order and a changed delivery.
$look = function () { $asked = db::$queries; pg_withdrawal_order_still_open(db::$now); return db::$queries - $asked > 1; };
$out['off, kept no'] = array($look());
db::$config['return_period_days'] = '-1';
db::$config['return_legal_days'] = '30';
$country = db::$country;
db::$country = '';
$out['off, kept no'][] = $look();
$out['off, kept no'][] = $look();
db::$country = $country;
$look();
db::$con->exec("INSERT INTO orders (id, status, type) VALUES (6, 'incomplete', 'online')");
$out['off, kept no'][] = $look();
$out['off, kept no'][] = $look();
pg_shop_off_delivery_changed();
$out['off, kept no'][] = $look();
db::$config['withdrawal_order_open'] = '';
db::$con->exec("UPDATE products SET withdrawal_exempt = ''");
db::$con->exec("UPDATE orders SET type = 'marketplace'");
$out['off, a marketplace'] = $at($now);
db::$config = array('withdrawal_online' => '');
$out['off, switch off'] = $on($now);

// More orders than are asked one by one, none of which has anything left.
shop();
db::$off = true;
db::$con->exec("UPDATE order_items SET quantity = 0");
$many = function ($to) { for ($id = (int) db_value('SELECT MAX(id) FROM orders') + 1; $id < $to; $id++) {
	db::$con->exec("INSERT INTO orders (id, status, type, order_date) VALUES (" . $id . ", 'complete', 'online', " . db::$now . ")");
	db::$con->exec("INSERT INTO order_items (id, order_id, ship_to_id, product_id, quantity) VALUES (" . (100 + $id) . ', ' . $id . ', 0, 1, 0)');
} };
$many(105);
$out['a hundred with nothing left'] = array((int) db_value('SELECT COUNT(*) FROM orders'), pg_withdrawal_open_order_id($now));
$many(106);
$out['one more than asked'] = pg_withdrawal_open_order_id($now) > 0;

// Another run of the job was quicker; one made while the bell rings waits
// for its own day.
shop();
$id = state(array(11 => 1), 3 * $day);
db::$quicker = true;
$out['two runs'] = array($rung(0));
db::$quicker = false;
$out['two runs'][] = $rung(0);
$out['two runs'][] = $rung(0);
shop();
state(array(11 => 1), 3 * $day);
db::$at_bell = function () { state(array(11 => 1)); };
$out['made at the bell'] = array($rung(0), $rung(3));

// A part refunded or a return from another door is no answer to it.
shop(array(9 => $now - 2 * $day));
$id = state(array(11 => 1));
$before = pg_return_create(5, 9, array(12 => 1), 'changed_mind', '', array('source' => 'panel', 'user_id' => 7));
pg_return_staff_move($before['id'], 'approved', array(), 7);
db::$con->exec("INSERT INTO order_refunds (order_id, refund_type, notes, created_at) VALUES (5, 'refund', 'part', " . $now . ")");
$out['a part elsewhere'] = array($before['ok'], status($id), pg_withdrawals_order_cancelled(5, 7), status($id));

echo '@@RESULT@@' . json_encode($out);
