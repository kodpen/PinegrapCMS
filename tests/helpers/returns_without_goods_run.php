<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real moves and the refund of a return whose goods are not wanted
 * back (includes/fn/returns.php, with includes/fn/return_pieces.php) over an
 * SQLite database held in memory, and prints what each story leaves as JSON
 * after @@RESULT@@.
 *
 * Not a test file: tests/returns_without_goods_test.php runs it as a process of
 * its own. The modules are read into a namespace where the stand-ins below
 * take the place of the database helpers, the mails, the payment service and
 * the logs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgReturnsWithoutGoods;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Europe/Istanbul');

define('ECOMMERCE_REWARD_PROGRAM', false);
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require_once(__DIR__ . '/contact_since_none.php');
define('DB_DATABASE', 'shop');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('EMAIL_ADDRESS', 'shop@example.test');
define('HOSTNAME_SETTING', 'shop.example.test');

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $log = array();
	public static $mails = array();
	public static $events = array();
	public static $keeps = true;
	public static $followed = array();
	public static $answer = array();
	public static $locks = array();
	public static $busy = false;
	public static $meanwhile = null;
	public static $sent_to = null;
	public static $unsent = array();
	public static $refund_locks = false;
	public static $worth = null;
	public static $paid_back = 0;
	public static $follows = false;
	public static $told = array();
}

// Of an order cancelled meanwhile: tests/helpers/order_refund_attempts_run.php.
function pg_order_cancelled_paid_back($order_id, $reference) {}
function pg_order_refund_announce($order_id, $amount, $units = array(), $return_id = 0) { db::$told[] = array($order_id, $amount, $units, $return_id); }
function pg_order_refund_return_units($return) { return \pg_order_refund_return_units($return); }
function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values($text['vars']) as $at => $value) {
		$text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function log_activity($text, $user = '') { db::$log[] = array($text, $user); }
function pg_mail_last_error($set = null) { return ''; }
function email($mail) { db::$mails[] = $mail; return true; }
function pg_announce($event, $payload) { db::$events[] = array($event, $payload['status'], $payload['without_goods']); }

function pg_audit($action, $type, $id, $before, $after, $label = '')
{
	if (!db::$keeps) {
		return false;
	}

	return (bool) db_q('INSERT INTO audit_log (created_at, user_id, username, entity_type, entity_id, before_json, after_json) VALUES (?, 1, ?, ?, ?, ?, ?)',
		array(time(), 'ann', $type, $id, json_encode(array_diff_assoc($before, $after)), json_encode(array_diff_assoc($after, $before))));
}

function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }
function pg_cron_job_ran($job) { return false; }
function pg_cron_job_join($job, $was_on) { return false; }
function pg_schema_has($table, $column = '') { return ($table !== 'order_withdrawals') && !in_array($column, array('fit_quantity', 'refunded_quantity'), true); }
function pg_audit_ready() { return true; }
function pg_order_charged_ready() { return false; }
function pg_order_in_move($order) { return $order; }
function pg_order_mail_address($order_id) { return 'ann@example.test'; }
function pg_order_mail_lang($language, $write) { return $write(); }
function pg_person_name($first, $last, $country = '') { return trim($first . ' ' . $last); }
function pg_customer_returns_on() { return true; }
function pg_stock_locations() { return array(); }
function pg_stock_pick_default($locations) { return 0; }
function pg_mail_organization() { return array('name' => 'Bulbs', 'address_1' => 'Tulip Street 5', 'address_2' => '', 'city' => 'Bursa'); }
function pg_address_lines($address, $format) { return array($address['address_1'], $address['city']); }
function pg_stock_pickup_place($place) { return $place['name'] . ', ' . str_replace("\n", ', ', $place['address']); }
function pg_return_shipping_of($return, $window) { return array('payer' => 'customer', 'carrier' => ''); }
function pg_return_shipping_text($payer, $carrier) { return 'You pay for sending the goods back.'; }
function pg_shipping_carriers() { return array('aras' => array('name' => 'Aras Kargo')); }
function pg_return_pieces_lines($lines) { return $lines; }
function pg_return_tickets_lines($lines, $except = 0, $states = true) { return $lines; }
function pg_return_order_lines($order_id, $ship_to_id = 0) { return array(); }
function pg_return_came_back($return) { return false; }
function pg_return_delivery_state($order_id, $ship_to_id, $today = '') { return db::$sent_to; }
function pg_shipment_label_labelled_returns($order_id) { return array(1); }
function pg_shipment_label_customer_offered($status, $has) { return $has && in_array($status, array('approved', 'shipped'), true); }
function pg_shipment_label_create_for_return($return, $user_id) { throw new \Exception('a label was asked for'); }
function pg_tr_data_text($text) { return $text; }

// The refund: its plan, the payment service and what follows a refund.
// With a worth set, a refunded return can give the rest of it.
function pg_return_refund_plan($return)
{
	$given = ((int) $return['refunded_at'] > 0) ? (int) $return['refund_amount'] : 0;
	$second = ($given > 0) && !pg_return_exchange_freed($return);
	$left = 5000 - (int) db_value("SELECT refunded_amount FROM orders WHERE id = 5");

	return ($second ? array('second' => true, 'paid_back' => db::$paid_back, 'given' => $given, 'rest' => max(0, (int) db::$worth - $given), 'remaining' => $left, 'credit_remaining' => $left, 'service_left' => $left) : array()) + array('order' => array('id' => 5, 'order_number' => '1042', 'status' => db_value("SELECT status FROM orders WHERE id = 5"), 'payment_method' => 'Card', 'charged_currency' => ''),
		'refunded' => 0, 'remaining' => 5000, 'payment_waiting' => false, 'gift_card_owed' => 0, 'credit_remaining' => 5000, 'driver' => 'bank', 'driver_label' => 'Bank', 'erp' => array(),
		'given' => 0, 'exchanged' => 0, 'rest' => 5000, 'service_left' => 5000 - db::$paid_back, 'paid_by_hand' => db::$paid_back,
		'credit_left' => 5000 - db::$paid_back, 'credit_by_hand' => db::$paid_back);
}
// So none settled its return, and the buyer is told of none.
function pg_return_exchange_settled($return)
{
	return false;
}

function pg_return_exchange_reopened($return)
{
	return $return;
}

function pg_return_exchange_rows($returns)
{
	return $returns;
}

function pg_return_exchange_shown($shown, $return, $order)
{
	return $shown;
}

function pg_return_exchange_order($return)
{
	return null;
}

// The exchange order it paid was cancelled: every one there is.
function pg_order_return_paid_freed($order_id, $refunded_at) { return (int) $order_id > 0; }
function pg_order_erp_paid_back_text($amount, $money) { return $money . ' was paid back from the ERP.'; }
function pg_return_money_text($cents, $order = null) { return number_format($cents / 100, 2); }
function pg_payment_refund_locks_take($names, $wait) { return db::$refund_locks = true; }
function pg_payment_refund_locks_release($names) { db::$refund_locks = false; }
function pg_payment_refund_lock_wait() { return 0; }
function pg_return_refund_lock_names($order_id, $database = null) { return array('return', 'payment'); }
function pg_return_customer_id($order_id) { return 7; }
function pg_order_card_rate_for($order_id) { return 1; }
function pg_order_money_step($order_id) { return 1; }
function pg_order_refund_moved_error($was, $order) { return ''; }
function pg_return_refund_fraction_refusal($plan, $amount) { return ''; }
function pg_refund_elsewhere($order_id, $amount) { return array(); }
function pg_refund_elsewhere_asks($elsewhere, $said) { return false; }
function pg_refund_elsewhere_log($number, $elsewhere, $user) {}
function pg_payment_call($driver, $call, $with) { return db::$answer; }
function pg_order_refunded_add_expr($amount) { return 'refunded_amount + ' . (int) $amount; }
function pg_order_touch_sql() { return 'id = id'; }
function pg_credit_refund_possible($user_id) { return true; }
function pg_credit_refund_reason($order_number, $return_id = 0) { return $return_id . '/' . $order_number; }
function pg_credit_refund_issue() { return array('card_id' => 31, 'credit' => 2259); }
function pg_credit_points_lines_refunded($order_id, $lines, $return) { db::$followed['points'] = $lines; }
function pg_referral_order_refunded($order_id) { db::$followed['referral'] = (int) $order_id; }
function pg_order_refund_rights_back($order_id, $lines, $return) { db::$followed['rights'] = $lines; }
function pg_event_tickets_return_refunded($order_id, $lines, $return) { db::$followed['tickets'] = $lines; }
function pg_review_refresh_products($ids) {}
function pg_return_order_fully_refunded($order_id) { return false; }
function pg_review_order_refunded($order_id) {}
function pg_order_auto_receipt_follows($order) { return db::$follows; }
function pg_order_auto_receipt_back($order_id) { db::$followed['receipt'] = $order_id; }
function pg_order_cancel_commissions($order_id, $user_id) { db::$followed['commissions'] = (int) $order_id; return array('voided' => 1, 'stopped' => 0); }
function pg_booking_deposit_order_refunded($order_id) { return false; }
function pg_log_lang($text) { return lang($text); }
function pg_staff_lang(callable $build) { return $build(); }
function pg_order_log_number($order) { return $order['order_number']; }
function pg_order_money($order, $cents) { return number_format($cents / 100, 2); }
function pg_payment_log_name($driver) { return 'Bank'; }
function pg_payment_provider_label($driver) { return 'Bank'; }
function pg_audit_fetch($table, $id) { return array(); }
function pg_audit_record($action, $table, $id, $before) {}

// What the refund does with the units that never left: one of line 11 did not.
require_once __DIR__ . '/function_text.php';
\pg_test_functions_define(array('includes/fn/return_refund_unsent.php' => array('pg_return_unsent_keep', 'pg_return_unsent_clear'), 'includes/fn/return_never_left.php' => array('pg_return_never_left', 'pg_return_never_left_lines', 'pg_return_never_left_gone_text', 'pg_return_never_left_approval_refusal')), 'PgReturnsWithoutGoods');
function pg_return_unsent_ready() { return true; }
function pg_return_unsent_count($return)
{
	db::$unsent[] = 'counted while ' . db_value("SELECT status FROM order_returns WHERE id = 1");

	return array(11 => 1, 12 => null);
}
function pg_return_unsent_stock_back($return_id, $order, $log_user = '')
{
	db::$unsent[] = 'put back while ' . db_value("SELECT status FROM order_returns WHERE id = 1") . ', kept ' . json_encode(array_column(db_items("SELECT unsent_quantity FROM order_return_items ORDER BY id"), 'unsent_quantity'))
		. ', the refund\'s locks ' . (db::$refund_locks ? 'held' : 'free');

	return 1;
}

function pg_product_form_pieces($type, $quantity, $highest) { return ($type === 'One Form per Quantity') ? (int) $quantity : 1; }

function db_q($sql, array $params = array())
{
	if (preg_match('/^SELECT (GET|RELEASE)_LOCK\(\'([^\']+)\'/', $sql, $found)) {
		db::$locks[] = $found[1];

		// What another person did while this one waited for the lock.
		if (($found[1] === 'GET') && db::$meanwhile) {
			$then = db::$meanwhile;
			db::$meanwhile = null;
			$then();
		}

		$sql = 'SELECT ' . (((($found[1] === 'GET')) && db::$busy) ? 0 : 1);
	}

	$statement = db::$con->prepare(str_replace(array('START TRANSACTION', 'UNIX_TIMESTAMP()'), array('BEGIN', (string) time()), str_replace(array(' FOR UPDATE', 'NOW()'), array('', "'now'"), $sql)));
	$statement->execute($params);
	db::$changed = $statement->rowCount();

	return $statement;
}

// PHP 7.1 gives every column as text.
function rows($statement)
{
	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $statement->fetchAll(\PDO::FETCH_ASSOC));
}

function db($sql) { return db_q($sql); }
function db_items($sql) { return rows(db_q($sql)); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }

// The modules ask function_exists(), which names the global one.
eval('function pg_announce() {}');
eval('function pg_transliterate_to_ascii($text) { return $text; }');
eval('function pg_schema_has($table, $column = "") { return PgReturnsWithoutGoods\\pg_schema_has($table, $column); }');
eval('function pg_shipment_rows_ready() { return false; }');
// returns_kept.php is loaded as it is and asks before it reads the parts of a set.
eval('function pg_returns_ready() { return true; }');
// return_payment.php is loaded as it is: with no order read, the payment
// counts as recorded.
eval('function pg_order_list_ids($ids) { return array(); }');

foreach (array('order_line_apart', 'returns', 'return_pieces', 'return_exchange', 'order_refund_attempts', 'order_rights_waiting', 'return_mail_tick', 'return_refund_less') as $module) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));
	// The parts that read the whole shop have a stand-in above.
	$source = preg_replace('/^function (pg_return_(pieces_lines|order_lines|delivery_state|refund_plan|money_text|refund_lock_names|customer_id|order_fully_refunded|came_back))\(/m', 'function shop_$1(', $source);
	eval('namespace PgReturnsWithoutGoods; ' . preg_replace('/^<\?php/', '', $source));
}

// An order with three bags of bulbs, two mugs and a gift set, and one return
// approved the usual way: $return changes its row, $items its lines.
function shop(array $return = array(), array $items = array(11 => 2), $status = 'complete')
{
	db::$con = new \PDO('sqlite::memory:');
	db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	db::$log = db::$mails = db::$events = db::$locks = db::$told = array();
	db::$busy = false;
	db::$keeps = true;
	db::$meanwhile = null;

	db::$con->exec("CREATE TABLE orders (id INT, order_number TEXT, status TEXT, user_id INT, billing_first_name TEXT, billing_last_name TEXT, billing_country TEXT, billing_company TEXT, total INT, gift_card_discount INT, refunded_amount INT, legal_acceptance TEXT, order_date INT DEFAULT 0)");
	db::$con->exec("CREATE TABLE order_items (id INT, order_id INT, product_id INT, product_name TEXT, product_title TEXT DEFAULT '', quantity INT, saved_for_later INT DEFAULT 0)");
	db::$con->exec("CREATE TABLE products (id INT, short_description TEXT)");
	db::$con->exec("CREATE TABLE order_refund_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT DEFAULT 0, return_id INT DEFAULT 0, order_refund_id INT DEFAULT 0, user_id INT DEFAULT 0, checked_user_id INT DEFAULT 0,
		created_at INT DEFAULT 0, settled_at INT DEFAULT 0, amount INT DEFAULT 0, payment_service TEXT DEFAULT '', status TEXT DEFAULT 'asked', reference TEXT DEFAULT '', message TEXT DEFAULT '', source TEXT DEFAULT '',
		attempt_key TEXT NOT NULL UNIQUE, details TEXT)");
	db::$con->exec("CREATE TABLE order_refunds (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, amount_cents INT, refund_type TEXT, transaction_id TEXT, notes TEXT, created_at TEXT)");
	db::$con->exec("CREATE TABLE audit_log (id INTEGER PRIMARY KEY, created_at INT, user_id INT, username TEXT, entity_type TEXT, entity_id INT, before_json TEXT, after_json TEXT)");
	db::$con->exec("CREATE TABLE order_return_items (id INTEGER PRIMARY KEY, return_id INT, order_item_id INT, quantity INT, unsent_quantity INT, pieces TEXT, exchange_product_id INT NOT NULL DEFAULT 0)");
	db::$con->exec("CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, status TEXT, reason TEXT DEFAULT 'faulty', customer_note TEXT DEFAULT '',
		decision_note TEXT DEFAULT '', carrier TEXT DEFAULT '', carrier_code TEXT DEFAULT '', tracking_number TEXT DEFAULT '', source TEXT DEFAULT 'customer',
		requested_by INT DEFAULT 7, decided_by INT DEFAULT 0, requested_at INT DEFAULT 0, decided_at INT DEFAULT 0, shipped_at INT DEFAULT 0, received_at INT DEFAULT 0,
		refunded_at INT DEFAULT 0, closed_at INT DEFAULT 0, updated_at INT DEFAULT 0, refund_amount INT DEFAULT 0, refund_method TEXT DEFAULT '',
		refund_reference TEXT DEFAULT '', refund_unclear INT DEFAULT 0, exchange_order_id INT DEFAULT 0, refund_due_notified_at INT DEFAULT 0, refund_overdue_notified_at INT DEFAULT 0)");
	db::$con->exec("INSERT INTO orders VALUES (5, '1042', '" . $status . "', 7, 'Ann', 'Fox', '', 'Acme', 5000, 0, 0, '', 0)");
	db::$con->exec("INSERT INTO products VALUES (1, 'Tulip bulbs'), (2, 'Mug'), (3, 'Gift set')");
	db::$con->exec("INSERT INTO order_items (id, order_id, product_id, product_name, quantity) VALUES (11, 5, 1, 'bulbs', 3), (12, 5, 2, 'mug', 2), (13, 5, 3, 'set', 1)");

	$row = $return + array('id' => 1, 'order_id' => 5, 'ship_to_id' => 9, 'status' => 'approved', 'requested_at' => 100, 'decided_at' => 200,
		'decision_note' => 'Leave it at the door.', 'carrier' => 'aras', 'carrier_code' => 'RC-1');
	db_q('INSERT INTO order_returns (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));

	foreach ($items as $id => $quantity) {
		db_q('INSERT INTO order_return_items (return_id, order_item_id, quantity) VALUES (?, ?, ?)', array(1, $id, $quantity));
	}
}

function told($answer)
{
	$row = db_item("SELECT * FROM order_returns WHERE id = 1");
	$loaded = pg_return_load(1);
	$view = pg_return_customer_view(5)['returns'][0];

	return array(
		'ok' => $answer['ok'], 'error' => $answer['error'], 'code' => $answer['code'] ?? '',
		'status' => $row['status'], 'note' => $row['decision_note'], 'carrier' => $row['carrier'],
		'stamps' => array((int) $row['shipped_at'] > 0, (int) $row['received_at'] > 0, (int) $row['refunded_at'] > 0),
		'without' => pg_return_without_goods($loaded), 'refundable' => pg_return_can_refund($loaded), 'actions' => pg_return_staff_actions($row['status'], $loaded),
		'due' => pg_return_refund_due($loaded, 'complete', 5000), 'held' => pg_return_held(5), 'touched' => (int) $row['updated_at'] > 0,
		'audit' => array_map(function ($line) { return json_decode($line['after_json'], true); }, db_items("SELECT after_json FROM audit_log ORDER BY id")),
		'events' => db::$events, 'refunds_told' => db::$told, 'log' => array_column(db::$log, 0), 'mails' => array_map(function ($mail) { return array($mail['subject'], $mail['body']); }, db::$mails),
		'refunds' => array_map(function ($line) { return array((int) $line['amount_cents'], $line['refund_type']); }, db_items("SELECT * FROM order_refunds")),
		'customer' => array_intersect_key($view, array_flip(array('status', 'without_goods', 'carrier_code', 'can_mark_sent', 'refund_deadline', 'label_url', 'shipping', 'send_to'))) + array('how' => pg_return_how($view)),
	);
}

$requested = array('status' => 'requested', 'decided_at' => 0, 'decision_note' => '', 'carrier' => '', 'carrier_code' => '');
$out = array();

shop($requested);
$out['approved'] = told(pg_return_waive_goods(1, array('status_was' => 'requested', 'note' => 'Sorry for that.'), 3));

shop();
$out['usual'] = told(array('ok' => true, 'error' => ''));
$out['changed'] = told(pg_return_waive_goods(1, array('status_was' => 'approved'), 3));
$out['second'] = told(pg_return_waive_goods(1, array('status_was' => 'approved'), 4));
$out['customer_sends'] = told(pg_return_move(1, 'shipped', array('by' => 'customer')));
$out['label'] = pg_return_create_label(1, 3)['error'];
$out['timeline'] = pg_return_timeline(1);

shop();
$out['note'] = told(pg_return_waive_goods(1, array('note' => ''), 3))['note'];

// Every other return is left as it is.
foreach (array(
	'shipped'    => array('shipped_at' => 300),
	'received'   => array('received_at' => 350),
	'refunded'   => array('received_at' => 350, 'refunded_at' => 360),
	'rejected'   => array(),
	'closed'     => array('closed_at' => 400),
	'given_back' => array('received_at' => 350, 'closed_at' => 400),
) as $name => $row) {
	shop($row + array('status' => $name));
	$out['refused'][$name] = told(pg_return_waive_goods(1, array(), 3));
}

// Two people at once, the customer first, a busy order, a trail that cannot
// be written.
shop();
db::$meanwhile = function () { pg_return_staff_move(1, 'received', array('status_was' => 'approved'), 1); };
$out['received_first'] = told(pg_return_waive_goods(1, array('status_was' => 'approved'), 3));

shop();
db::$meanwhile = function () { pg_return_move(1, 'shipped', array('by' => 'customer')); };
$out['sent_first'] = told(pg_return_waive_goods(1, array('status_was' => 'approved'), 3));

shop();
db::$busy = true;
$out['busy'] = told(pg_return_waive_goods(1, array(), 3));

shop($requested);
db::$keeps = false;
$out['not_kept'] = told(pg_return_waive_goods(1, array('note' => 'x'), 3));

// The refund: not before the goods are waived, then each way it can be made.
$money = array('amount' => 2259, 'method' => 'manual');

shop();
$out['too_soon'] = told(pg_return_refund(1, $money, 3));

foreach (array('manual', 'credit', 'driver') as $method) {
	shop();
	pg_return_waive_goods(1, array(), 3);
	db::$mails = db::$events = db::$followed = array();
	db::$answer = array('success' => true, 'unclear' => false, 'log' => array(), 'refund_reference' => 'R-9', 'error' => '', 'raw' => array());
	$out['refund'][$method] = told(pg_return_refund(1, array('method' => $method) + $money, 3)) + array('followed' => db::$followed);
}

// The payment service gives back less than it was asked for, as much, more
// than is known of, and names no sum. All of the order's money is asked for.
foreach (array('less' => 2000, 'same' => 5000, 'more' => 6000, 'unnamed' => null) as $said => $sum) {
	shop(array('status' => 'received', 'received_at' => 350));
	db::$followed = array();
	db::$answer = array('success' => true, 'unclear' => false, 'log' => array(), 'refund_reference' => 'R-9', 'error' => '', 'raw' => array()) + (($sum === null) ? array() : array('amount' => $sum));
	$answer = pg_return_refund(1, array('amount' => 5000, 'method' => 'driver'), 3);
	$out['given'][$said] = told($answer) + array('amount' => $answer['amount'], 'amount_text' => $answer['amount_text'], 'short' => $answer['short'], 'followed' => array_keys(db::$followed),
		'refunded' => (int) db_value("SELECT refunded_amount FROM orders"), 'on_return' => (int) db_value("SELECT refund_amount FROM order_returns"), 'attempt' => db_item("SELECT amount, status FROM order_refund_attempts"));
}

// The rest of a return that paid an exchange order: what went back before
// stays beside what the service gave now.
shop(array('status' => 'refunded', 'received_at' => 350, 'refunded_at' => 400, 'refund_amount' => 1000, 'refund_method' => 'manual', 'refund_reference' => 'By hand', 'exchange_order_id' => 77));
db::$answer = array('success' => true, 'unclear' => false, 'log' => array(), 'refund_reference' => 'R-9', 'error' => '', 'raw' => array(), 'amount' => 1500);
pg_return_refund(1, array('amount' => 2259, 'method' => 'driver'), 3);
$out['given']['freed'] = (int) db_value("SELECT refund_amount FROM order_returns");

// 15.00 of 50.00 paid back by hand before the first refund: the service is
// asked for 35.00 at most, a recorded refund is not held to it.
db::$paid_back = 1500;
db::$answer = array('success' => true, 'unclear' => false, 'log' => array(), 'refund_reference' => 'R-9', 'error' => '', 'raw' => array());

foreach (array('driver 3501', 'driver 3500', 'manual 5000', 'credit 3501', 'credit 3500') as $said) {
	list($method, $sum) = explode(' ', $said);
	shop(array('status' => 'received', 'received_at' => 350));
	db::$followed = array();
	$out['paid_by_hand'][$said] = told(pg_return_refund(1, array('amount' => (int) $sum, 'method' => $method), 3)) + array('followed' => array_keys(db::$followed), 'attempts' => (int) db_value("SELECT COUNT(*) FROM order_refund_attempts"));
}

db::$paid_back = 0;

// A return the service gave less for gives the rest: 20.00 of 50.00, then
// more than the rest, nothing, and the rest.
$gives = function ($sum) { db::$answer = array('success' => true, 'unclear' => false, 'log' => array(), 'refund_reference' => 'R-' . $sum, 'error' => '', 'raw' => array(), 'amount' => $sum); };
$row = function () { return array_values(db_item("SELECT status, refunded_at, refund_amount, refund_method, refund_reference, refund_unclear FROM order_returns WHERE id = 1")); };
$short = function () { $return = pg_return_load(1); return pg_return_fell_short($return, pg_return_refund_plan($return)); };
$first = function ($sum, $asked = 5000) use ($gives) {
	shop(array('status' => 'received', 'received_at' => 350));
	$gives($sum);
	$answer = pg_return_refund(1, array('amount' => $asked, 'method' => 'driver'), 3);
	db_q("UPDATE order_returns SET refunded_at = 400 WHERE id = 1");
	db::$followed = db::$mails = db::$events = db::$log = array();

	return $answer;
};
db::$worth = 5000;
$answer = $first(2000);
$out['rest']['first'] = told($answer) + array('short' => $answer['short'], 'fell_short' => $short(), 'details' => db_value("SELECT details FROM order_refund_attempts"));
$out['rest']['more'] = told(pg_return_refund(1, array('amount' => 3001, 'method' => 'manual'), 3)) + array('row' => $row());
$out['rest']['nothing'] = told(pg_return_refund(1, array('amount' => 0, 'method' => 'manual'), 3));
$gives(3000);
$out['rest']['second'] = told(pg_return_refund(1, array('amount' => 3000, 'method' => 'driver'), 3)) + array('row' => $row(), 'fell_short' => $short(), 'followed' => db::$followed,
	'refunded' => (int) db_value("SELECT refunded_amount FROM orders"));
$out['rest']['third'] = told(pg_return_refund(1, array('amount' => 1, 'method' => 'manual'), 3));
// Money paid back by hand from the order's ERP card closes it, until that
// payment is cancelled.
$first(2000);
db::$paid_back = 1500;
$out['rest']['by_hand'] = told(pg_return_refund(1, array('amount' => 100, 'method' => 'manual'), 3)) + array('row' => $row(), 'text' => pg_return_not_refundable_text(pg_return_load(1)));
// Where the order's refunds leave the till by themselves it stays open.
db::$follows = true;
$out['rest']['beside_by_hand'] = array(pg_return_can_refund(pg_return_load(1)), pg_return_rest_by_hand_text(pg_return_load(1)));
db::$follows = false;
db::$paid_back = 0;
$out['rest']['by_hand_cancelled'] = pg_return_can_refund(pg_return_load(1));
// Staff asked for less themselves; refunded by an amount on the order's screen.
$first(2000, 2000);
$out['rest']['typed'] = array($short(), pg_return_can_refund(pg_return_load(1)));
$first(2000);
db_q("INSERT INTO order_refunds (order_id, amount_cents, refund_type, notes) VALUES (5, 1000, 'refund', ''), (5, 700, 'refund', 'lines:11=1')");
$out['rest']['on_the_order'] = $short()['owed'];
// Closed since: no clear answer, and the money did not go out.
$first(2000);
pg_return_staff_move(1, 'closed', array('status_was' => 'refunded'), 3);
db::$answer = array('success' => false, 'unclear' => true, 'log' => array(), 'refund_reference' => '', 'error' => 'No answer', 'raw' => array());
$out['rest']['closed_open'] = told(pg_return_refund(1, array('amount' => 3000, 'method' => 'driver'), 3)) + array('row' => $row());
db_q("UPDATE order_refund_attempts SET created_at = created_at - 4000");
pg_refund_attempt_settle((int) db_value("SELECT MAX(id) FROM order_refund_attempts"), false, array('by' => 'person', 'user_id' => 2));
$out['rest']['closed_not_paid'] = told(array('ok' => true, 'error' => '')) + array('row' => $row());
db::$worth = null;

// All of the order's money.
shop();
pg_return_waive_goods(1, array(), 3);
db::$followed = array();
pg_return_refund(1, array('amount' => 5000, 'method' => 'manual'), 3);
$out['whole'] = db::$followed;

$out['closed_after'] = told(pg_return_staff_move(1, 'closed', array('status_was' => 'refunded'), 3));

shop();
pg_return_waive_goods(1, array(), 3);
db::$answer = array('success' => false, 'unclear' => false, 'log' => array(), 'refund_reference' => '', 'error' => 'No money', 'raw' => array());
$out['service_refused'] = told(pg_return_refund(1, array('method' => 'driver') + $money, 3));

// The parcel comes all the same: a return like any other from there.
shop();
pg_return_waive_goods(1, array(), 3);
$out['came'] = told(pg_return_staff_move(1, 'received', array('status_was' => 'approved'), 3));
db::$mails = array();
$out['came_refund'] = told(pg_return_refund(1, $money, 3));

// Closed before the refund: nothing was sent, the pieces are free.
shop(array(), array(11 => 2, 12 => 1, 13 => 1));
pg_return_waive_goods(1, array(), 3);
$out['closed'] = told(pg_return_staff_move(1, 'closed', array('status_was' => 'approved'), 3));

shop(array(), array(11 => 2), 'cancelled');
$out['cancelled'] = told(pg_return_waive_goods(1, array(), 3));

shop();
pg_return_waive_goods(1, array(), 3);
db_q("UPDATE orders SET status = 'cancelled'");
$out['cancelled_after'] = told(pg_return_refund(1, $money, 3));

// The tick "Tell the customer by e-mail": each press left as it is, with the
// tick on and with it off (tests/return_mail_tick_test.php). Which of them
// mailed, and what the answer says of it.
$press = function (array $row, $act) {
	$seen = array();

	foreach (array('left_out' => array(), 'on' => array('notify' => true), 'off' => array('notify' => false)) as $name => $tick) {
		shop($row);

		$answer = $act($tick);
		$told = told($answer);
		$seen[$name] = array('ok' => $answer['ok'], 'mailed' => $answer['mailed'], 'status' => $told['status'], 'log' => $told['log'], 'events' => $told['events'], 'mails' => $told['mails']);
	}

	return $seen;
};

$out['tick'] = array(
	'approve' => $press($requested, function ($tick) { return pg_return_staff_move(1, 'approved', $tick + array('note' => 'Fine.'), 3); }),
	'reject' => $press($requested, function ($tick) { return pg_return_staff_move(1, 'rejected', $tick + array('note' => 'Worn.'), 3); }),
	'approve_without_goods' => $press($requested, function ($tick) { return pg_return_waive_goods(1, $tick, 3); }),
	'refund_without_goods' => $press(array(), function ($tick) { return pg_return_waive_goods(1, $tick, 3); }),
);

$back = array('status' => 'received', 'received_at' => 350);
db::$answer = array('success' => true, 'unclear' => false, 'log' => array(), 'refund_reference' => 'R-9', 'error' => '', 'raw' => array());

foreach (array(
	'payment' => array('amount' => 2259, 'method' => 'driver'),
	'credit' => array('amount' => 2259, 'method' => 'credit'),
	'reference' => array('amount' => 2259, 'method' => 'manual', 'reference' => 'Gift card 77'),
	'by_hand' => array('amount' => 2259, 'method' => 'manual'),
	'nothing' => array('amount' => 0, 'method' => 'manual'),
) as $name => $money_back) {
	$out['tick']['refund_' . $name] = $press($back, function ($tick) use ($money_back) { return pg_return_refund(1, $tick + $money_back, 3); });
}

// A refund by hand, by whom the goods went to and what the press said of the
// money: the mail of each.
$money_back = array('amount' => 2259, 'method' => 'manual', 'reference' => 'TR-551');

foreach (array('buyer' => 'Ann Fox', 'other' => 'Ella Stone') as $who => $name) {
	db::$sent_to = array('ship_to' => array('name' => $name, 'ship_to_name' => ''));

	foreach (array('left_out' => array(), 'to_buyer' => array('money_to_buyer' => true), 'elsewhere' => array('money_to_buyer' => false)) as $said => $option) {
		foreach (array('manual', 'driver', 'credit') as $method) {
			shop($back);
			$out['whose_money'][$who][$said][$method] = told(pg_return_refund(1, $option + array('method' => $method) + $money_back, 3))['mails'][0];
		}
	}
}

db::$sent_to = null;

// A refund without a clear answer waits: nothing of it is booked, mailed or
// announced before its attempt is settled.
function waiting(array $row, array $money)
{
	shop($row);
	db::$followed = array();
	db::$answer = array('success' => false, 'unclear' => true, 'log' => array(), 'refund_reference' => '', 'error' => 'Timed out', 'raw' => array());

	return pg_return_refund(1, $money + array('amount' => 2259, 'method' => 'driver'), 3);
}

function settled($answer)
{
	return told($answer) + array('followed' => db::$followed, 'attempts' => db_items("SELECT status, order_refund_id, return_id, source FROM order_refund_attempts ORDER BY id"),
		'unclear' => (int) db_value("SELECT refund_unclear FROM order_returns WHERE id = 1"), 'refunded' => (int) db_value("SELECT refunded_amount FROM orders"));
}

$settle = function ($paid) { return pg_refund_attempt_settle(1, $paid, array('by' => 'person', 'user_id' => 2)); };
$out['waits']['asked'] = settled(waiting($back, array()));

foreach (array('manual', 'credit', 'driver') as $method) {
	$out['waits']['held'][$method] = settled(pg_return_refund(1, array('method' => $method) + $money, 3));
}

waiting($back, array());
$out['waits']['paid'] = settled($settle(true));
$out['waits']['paid_twice'] = settled($settle(true));
waiting($back, array('notify' => false));
$out['waits']['paid_quietly'] = settled($settle(true));
waiting($back, array());
$out['waits']['not_paid'] = settled($settle(false));
waiting(array(), array());
$out['waits']['too_soon'] = settled(array('ok' => true, 'error' => ''));
shop();
pg_return_waive_goods(1, array(), 3);
db::$mails = db::$events = db::$log = array();
pg_return_refund(1, array('method' => 'driver') + $money, 3);
$out['waits']['not_paid_without_goods'] = settled($settle(false));
waiting($back, array());
db_q("UPDATE orders SET status = 'cancelled'");
db::$followed = array();
$out['waits']['paid_after_cancel'] = settled($settle(true));

// 10.00 of it went back by hand when it was exchanged; the exchange order was
// cancelled since, and the rest goes to the card.
$freed = $back + array('refunded_at' => 400, 'refund_amount' => 1000, 'refund_method' => 'manual', 'refund_reference' => 'By hand', 'exchange_order_id' => 77);
$freed['status'] = 'refunded';
$wrote = function () {
	return array_values(db_item("SELECT status, refund_amount, refund_method, refund_reference, refund_unclear, exchange_order_id FROM order_returns WHERE id = 1"));
};
waiting($freed, array());
$out['freed']['asked'] = $wrote();
$out['freed']['paid'] = settled($settle(true)) + array('wrote' => $wrote());
// The exchange order left a part to give back, so the return was never
// refunded before that order was cancelled.
shop();
db_q("UPDATE order_returns SET status = 'received', exchange_order_id = 77 WHERE id = 1");
pg_return_refund(1, array('method' => 'manual', 'reference' => 'By hand') + $money, 3);
$out['freed']['first_refund'] = $wrote();
waiting($freed, array());
$out['freed']['not_paid'] = settled($settle(false)) + array('wrote' => $wrote());
waiting($freed, array());
pg_return_staff_move(1, 'closed', array('status_was' => 'refunded'), 3);
$out['freed']['closed_not_paid'] = settled($settle(false)) + array('wrote' => $wrote());

// What each course does with the units that never left the shop.
$unsent = function () {
	return array(db::$unsent, array_column(db_items("SELECT unsent_quantity FROM order_return_items ORDER BY id"), 'unsent_quantity'));
};
$rows = array(11 => 2, 12 => 1);

foreach (array('left_out' => array(), 'on' => array('put_stock_back' => true), 'off' => array('put_stock_back' => false)) as $said => $option) {
	shop($back, $rows);
	db::$unsent = array();
	$answer = pg_return_refund(1, $option + array('method' => 'manual') + $money, 3);
	$out['unsent'][$said] = array($answer['stock_put_back'], $unsent());

	foreach (array('paid' => true, 'not_paid' => false) as $name => $paid) {
		waiting($back, $option);
		db_q("INSERT INTO order_return_items (return_id, order_item_id, quantity) VALUES (1, 12, 1)");
		$out['unsent']['waits'] = $unsent()[1];
		db::$unsent = array();
		$settle($paid);
		$out['unsent'][$said . '_' . $name] = $unsent();
	}
}

shop($back, $rows);
db::$unsent = array();
db::$answer = array('success' => false, 'unclear' => false, 'log' => array(), 'refund_reference' => '', 'error' => 'No money', 'raw' => array());
pg_return_refund(1, array('method' => 'driver') + $money, 3);
$out['unsent']['refused'] = $unsent();

// Staff said before that the two bulbs never left the shop.
$said = function () { db_q("UPDATE order_return_items SET unsent_quantity = quantity WHERE order_item_id = 11"); };
shop($back, $rows);
$said();
pg_return_refund(1, array('method' => 'driver') + $money, 3);
$out['unsent']['said_refused'] = $unsent()[1];

foreach (array('paid' => true, 'not_paid' => false) as $name => $paid) {
	shop($back, $rows);
	$said();
	db::$answer = array('success' => false, 'unclear' => true, 'log' => array(), 'refund_reference' => '', 'error' => 'No answer', 'raw' => array());
	pg_return_refund(1, array('method' => 'driver') + $money, 3);
	$settle($paid);
	$out['unsent']['said_' . $name] = $unsent()[1];
}

// And what the approval, and goods that come all the same, make of it.
shop(array('status' => 'requested'));
$said();
$asked = pg_return_staff_move(1, 'approved', array('note' => 'Send it'), 3);
$waived = pg_return_waive_goods(1, array(), 3);
$told = end(db::$mails)['body'];
$out['unsent']['said_moves'] = array($asked['code'], db_value("SELECT status FROM order_returns WHERE id = 1"), $waived['ok'], $unsent()[1], strpos($told, 'Never sent: nothing to send back') !== false);
pg_return_staff_move(1, 'received', array(), 3);
$out['unsent']['said_received'] = $unsent()[1];

// Refunded again after its exchange order was cancelled: the figure stands.
foreach (array('paid' => true, 'not_paid' => false) as $name => $paid) {
	waiting($freed, array());
	db_q("UPDATE order_return_items SET unsent_quantity = 2");
	db::$unsent = array();
	$settle($paid);
	$out['unsent']['freed_' . $name] = $unsent();
}

echo '@@RESULT@@' . json_encode($out);
