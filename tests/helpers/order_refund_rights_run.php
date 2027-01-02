<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what a refund of units takes back from the buyer, by View Order's
 * refund by lines (pg_order_refund_send()) and by a return's refund
 * (pg_order_refund_rights_back(), as pg_return_refund() calls it), with the
 * real modules over an SQLite database held in memory, and prints what each
 * story leaves as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_refund_rights_test.php runs it as a process of
 * its own. The modules are read into a namespace where the stand-ins below
 * take the place of the database helpers, the payment service and the logs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgRefundRights;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Europe/Istanbul');

// The clock of the shop and of the product's functions run in this namespace:
// noon of one day, so a row made some minutes older stays on its day.
function time() { static $now = null; return ($now === null) ? ($now = \strtotime('2026-06-10 12:00:00')) : $now; }
function date($format, $at = null) { return \date($format, ($at === null) ? time() : (int) $at); }
function strtotime($text, $from = null) { return \strtotime($text, ($from === null) ? time() : (int) $from); }

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require_once(__DIR__ . '/contact_since_none.php');
require_once(__DIR__ . '/contact_merged_none.php');
define('BASE_CURRENCY_CODE', 'USD');
define('ERP_ENABLED', true);
define('ECOMMERCE_REWARD_PROGRAM', false);
define('ECOMMERCE_PRIVATE_FOLDER_ID', 90);
define('MEMBERSHIP_CONTACT_GROUP_ID', 0);

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $log = array();
	public static $locks = array();
	public static $busy = '';
	public static $meanwhile = null;
	public static $asked = array();
	public static $answer = array();
	public static $refused = array();
	public static $cannot = '';
	public static $mails = array();
	public static $cancels = array();
	public static $result = array();
	public static $during = null;
	public static $keys = array();
	public static $broken = '';
	public static $exchanges = false;
	public static $card_owed = 0;
	public static $cancel_lock = false;
	public static $cancelling = null;
	public static $restoring = null;
	public static $events = array();
}

function escape($value) { return e($value); }
function e($value) { return str_replace("'", "''", (string) $value); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values($text['vars'] ?? array()) as $at => $value) {
		$text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function pg_log_lang($text) { return lang($text); }
function pg_staff_lang(callable $build) { return $build(); }
function log_activity($text, $user = '')
{
	db::$log[] = $text;
	db_q('INSERT INTO log (log_timestamp, log_description) VALUES (?, ?)', array(time(), $text));
}

function pg_order_log_money($cents) { return number_format($cents / 100, 2); }
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }
function waf_table_has_column($table, $column) { return true; }
function pg_schema_has($table, $column = '') { return ($column !== 'email_campaign_id') && (($column !== 'return_paid') || db::$exchanges); }
function pg_returns_ready() { return true; }
function pg_credit_ready() { return true; }
function pg_audience_ready() { return false; }
function pg_audit_fetch_by($table, $column, $value) { return array(); }
function pg_audit_record_many($action, $table, $before) {}
function pg_order_log_number($order) { return $order['order_number']; }
function pg_gift_card_log_code($code) { return '****-****-****-' . substr($code, -4); }
function pg_order_item_active_sql($table = 'order_items') { return ' AND (' . $table . '.saved_for_later = 0)'; }
function pg_event_tickets_return_refunded($order_id, $units, $return = null) { return 0; }
function pg_referral_order_refunded($order_id) {}
function pg_shipment_rows_ready() { return false; }
function pg_review_order_refunded($order_id) {}
function pg_delivery_told_order($order_id) {}
function pg_announce($event, $payload, $options = array()) { db::$events[] = array('event' => $event) + $payload; }
function pg_return_load($id) { return array('id' => $id, 'items' => array(array('order_item_id' => 12, 'quantity' => 1), array('order_item_id' => 12, 'quantity' => 1))); }
// The folders whose rights no order gives or takes.
function pg_folders_right_refused_ids($ids, $user) { return array_values(array_intersect($ids, db::$refused)); }
function prepare_form_data_for_output($value, $type) { return $value; }

// The refund's money.
function pg_payment_refund_driver($order) { return 'bank'; }
function pg_payment_provider_refund_refusal($order) { return ''; }
function pg_payment_refund_lock_name($order_id) { return 'refund'; }
function pg_order_refund_moved_error($was, $order) { return ''; }
function pg_order_refunded_add_expr($cents) { return 'refunded_amount + ' . (int) $cents; }
function pg_order_touch_sql() { return 'id = id'; }
function pg_return_touch_sql() { return ''; }
function pg_order_amount_currency($order, $base) { return ((string) ($order['charged_currency'] ?? '') !== '') ? $order['charged_currency'] : $base; }
function pg_order_money($order, $cents) { return number_format($cents / 100, 2); }
function pg_payment_log_name($driver) { return 'Bank'; }
function pg_payment_provider_label($driver) { return 'Bank'; }
function pg_payment_can($driver, $operation) { return $operation !== db::$cannot; }
function pg_payment_refund_key($order) { return (string) ($order['refund_key'] ?? ''); }
function pg_order_auto_receipt_back($order_id) {}
function pg_audit_fetch($table, $id) { return array(); }
function pg_audit_record($action, $table, $id, $before) {}
function get_absolute_time($time) { return date('H:i', $time['timestamp']); }
function pg_order_cancel_refund_owed($order)
{
	$payment = max(0, $order['total'] - $order['refunded_amount']);

	return array('payment' => $payment, 'gift_card' => db::$card_owed, 'total' => $payment + db::$card_owed);
}
function pg_refund_elsewhere_log($number, $elsewhere, $user = '') {}
function pg_format_number($number, $decimals) { return number_format($number, $decimals); }
function pg_money_decimals($number, $currency) { return 2; }
function pg_order_refund_mail_refusal($order, $to) { return ''; }
function pg_order_mail_address($order_id) { return 'buyer@example.test'; }
function pg_order_refund_cancel_mails() { return true; }
function pg_order_refund_mail_due($asked, $cancel, $mails) { return $asked && ($cancel === null); }
function pg_order_refund_mail_lines($lines, $quantities) { return array_keys($quantities); }
function pg_order_refund_mail_send($order, $cents, $lines, $message) { db::$mails[] = array($cents, $lines, $message); return array('mailed' => true, 'error' => ''); }
function process_order_cancellation($order_id, $reason, $admin, $user, $void, $a, $b, $c, $booking)
{
	$already = (db_value("SELECT status FROM orders WHERE id = " . (int) $order_id) === 'cancelled');
	db("UPDATE orders SET status = 'cancelled'");
	db::$cancels[] = array($user, $booking);

	return array('status' => $already ? 'already' : 'success');
}
function pg_order_money_step($order_id) { return 1; }
function pg_order_gift_card_owed($order_id) { return db::$card_owed; }
function pg_order_refund_lines_part_refusal($source, $quantities) { return ''; }
function pg_order_refund_erp_on() { return true; }
function pg_order_refund_lines_load() {}
function pg_order_refund_lines($order_id) { return pg_order_refund_source($order_id, array()); }
function pg_order_refund_lines_read($order_id) { return array('charged' => db_items("SELECT id, quantity, 100 AS price FROM order_items WHERE order_id = " . (int) $order_id)); }
function pg_refund_elsewhere($order_id, $cents) { return array('amount' => 0); }
function pg_refund_elsewhere_asks($elsewhere, $said) { return false; }

function pg_payment_call($driver, $call, $with)
{
	// What the cards hold while the service is asked.
	if ($call === 'refund_result') {
		db::$asked[] = array('asked', $with[1]['key'], $with[1]['amount']);

		return db::$result + array('success' => true, 'unclear' => false, 'status' => 'refunded', 'error' => '', 'refund_reference' => 're_later', 'raw' => array());
	}

	db::$asked[] = array($with[1], cards());
	db::$keys[] = $with[0]['refund_key'] ?? '';

	// What another request does while the service thinks, or how this one ends.
	if (db::$during) {
		$then = db::$during;
		db::$during = null;
		$then();
	}

	return db::$answer + array('success' => true, 'unclear' => false, 'error' => '', 'refund_reference' => 're', 'log' => array());
}

// The order's own lines, a unit at its price; -1 is the shipping.
function pg_order_refund_source($order_id, $user)
{
	$lines = db_items("SELECT id, product_id, 1 AS remaining_qty, 100 AS line_total FROM order_items WHERE order_id = " . (int) $order_id . " ORDER BY id");

	return array('source' => 'order', 'invoice_id' => 0, 'left_out' => array(), 'lines' => array_merge($lines, array(array('id' => -1, 'product_id' => 0, 'remaining_qty' => 1, 'line_total' => 0))));
}

function erp_order_refund_amount($source, $quantities)
{
	return array('error' => '', 'amount' => 100 * array_sum($quantities), 'quantities' => $quantities, 'lines' => array());
}

function erp_order_refund_lines_note($quantities, $invoice_id = 0)
{
	return 'lines:' . implode(',', array_map(function ($id, $count) { return $id . '=' . $count; }, array_keys($quantities), $quantities));
}

function db_q($sql, array $params = array())
{
	if (preg_match('/^SELECT (GET|RELEASE)_LOCK\(\'([^\']+)\'/', $sql, $found)) {
		db::$locks[] = $found[1] . ' ' . $found[2];

		// What another person did while this one waited for a card.
		if (($found[1] === 'GET') && db::$meanwhile && ($found[2] !== 'refund')) {
			$then = db::$meanwhile;
			db::$meanwhile = null;
			$then();
		}

		$sql = 'SELECT ' . ((db::$busy === $found[2]) ? 0 : 1);
	}

	// A statement the database would not take.
	if (db::$broken && preg_match(db::$broken, $sql)) {
		db::$changed = 0;

		return false;
	}

	$sql = preg_replace('/ ON DUPLICATE KEY UPDATE .*$/', '', str_replace('INSERT INTO config_text', 'REPLACE INTO config_text', $sql));
	$statement = db::$con->prepare(str_replace(array('<=>', 'NOW()', 'START TRANSACTION', 'GREATEST(0,', 'AS SIGNED'), array('IS', "'now'", 'BEGIN', 'MAX(0,', 'AS INTEGER'), $sql));
	$statement->execute($params);
	db::$changed = $statement->rowCount();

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

// The functions of the real modules a refund's rights go through; the rest of
// each module reads the whole shop.
function real_functions($module, array $names)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));
	$code = '';

	foreach ($names as $name) {
		if (!preg_match('/^function &?' . $name . '\(.*?^}$/ms', $source, $found)) {
			throw new \Exception('no function ' . $name . ' in ' . $module);
		}

		$code .= $found[0] . "\n";
	}

	eval('namespace PgRefundRights; ' . $code);
}

real_functions('store_credit', array('pg_credit_owner_select_sql', 'pg_gift_card_use_lock_names'));
real_functions('payments', array('pg_payment_refund_locks_take', 'pg_payment_refund_locks_release'));
real_functions('returns', array('pg_return_erp_line_map'));
real_functions('event_tickets', array('pg_event_tickets_refund_units', 'pg_event_tickets_units_counted'));
real_functions('store_credit_points', array('pg_credit_points_order_lines', 'pg_credit_points_units_back', 'pg_credit_points_units_asked', 'pg_credit_points_order_refunded',
	'pg_credit_points_units_taken', 'pg_credit_points_units_to_take', 'pg_credit_points_lines_marker', 'pg_credit_points_screen_noted', 'pg_credit_points_lines_counted', 'pg_credit_points_orders_counted',
	'pg_credit_points_lines_refunded', 'pg_credit_points_erp_quantities', 'pg_credit_points_marker'));
real_functions('order_completion', array('pg_order_extended_until', 'pg_order_folder_access_closed', 'pg_order_folder_access_revoked', 'pg_order_folder_access_lines', 'pg_order_folder_access_held',
	'pg_order_folder_access_bought_until', 'pg_order_folder_access_left', 'pg_order_folder_access_bought_lines', 'pg_order_folder_access_by_day', 'pg_order_folder_access_back', 'pg_order_folder_access_back_from',
	'pg_order_folder_access_take_back', 'pg_order_folder_access_take_back_in_turn', 'pg_order_folder_access_cancelled', 'pg_order_folder_access_return_lines', 'pg_order_folder_access_lines_refunded',
	'pg_order_rights_contact_account_sql', 'pg_order_rights_user_id', 'pg_order_rights_contact_id', 'pg_order_account_orders_sql', 'pg_order_given_orders_sql', 'pg_order_membership_lifetime'));

// Nothing here is sold on pre-order, waits for its payment or repeats.
function pg_subscription_folder_access_running_lines(array $lines, $order_id = 0) { return $lines; }
function pg_preorder_access_open_sql() { return ''; }
function pg_order_paid_access_open_sql() { return ''; }
function pg_preorder_access_ready() { return false; }
function pg_order_paid_access_ready() { return false; }
function pg_preorder_access_day($line) { return date('Y-m-d', (int) $line['order_date']); }

// The stock has stories of its own (order_refund_stock_run.php).
function pg_order_cancel_lock($order_id)
{
	// A restore that held it while this one waited.
	if (db::$restoring) {
		$then = db::$restoring;
		db::$restoring = null;
		$then();
	}

	return db::$cancel_lock;
}
function pg_order_cancel_unlock($order_id) {}
function pg_order_cancel_busy_message() { return 'busy'; }
// What the order's ERP card paid back: tests/order_refund_paid_back_test.php.
function pg_order_refund_left($order, $left) { return array('left' => max(0, (int) $left), 'paid_back' => 0); }
function pg_order_refund_paid_back_text($order, $open, $most = true) { return ''; }

// Nobody else moves the buyer's access in these stories.
function pg_order_access_in_turn($what, $whose, $work) { return $work(); }

// The lock a cancellation and a refund take their steps under.
function pg_order_rights_lock($order_id)
{
	// A cancellation that held it while this one waited.
	if (db::$cancelling) {
		$then = db::$cancelling;
		db::$cancelling = null;
		$then();
	}

	return function () {};
}

foreach (array('order_membership_back', 'order_refund_rights', 'order_rights_waiting', 'order_refund_attempts', 'order_return_paid', 'order_refund_stock', 'order_cancel_settled', 'order_refund_processed', 'order_refund_event', 'order_refund') as $module) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));
	$source = preg_replace(array('/^<\?php/', '/^require_once\(.*$/m', '/^function pg_order_refund_source\(/m', '/^function pg_order_rights_lock\(/m'), array('', '', 'function shop_refund_source(', 'function shop_rights_lock('), $source);
	eval('namespace PgRefundRights; ' . $source);
}

// The conditions as they are, and on a site whose update has not run yet.
$follow_counts = preg_replace('/^<\?php/', '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php'));
eval('namespace PgRefundRights; ' . $follow_counts);
eval('namespace PgRefundRightsBefore; function pg_schema_has() { return false; } ' . $follow_counts);

function day($days) { return date('Y-m-d', strtotime(($days < 0 ? '' : '+') . $days . ' day')); }

// Order 5 of customer 7: three gift cards (11), two times 30 days of folder
// 20 (12), two times 30 days of membership (13), folder 30 for good (14), a
// mug (15). Bought today, so the access ends in 60 days.
function shop(array $order = array())
{
	// PHP 8.4 gives SQLite a class of its own; 8.5 warns of the older names.
	$sqlite = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
	$function = ($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
	db::$con = new $sqlite('sqlite::memory:');
	db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	db::$con->$function('IF', function ($if, $then, $else) { return $if ? $then : $else; }, 3);
	db::$con->$function('CONCAT', function () { return implode('', func_get_args()); });
	db::$con->$function('GREATEST', 'max');
	db::$con->$function('LEAST', 'min');
	db::$con->$function('UNIX_TIMESTAMP', function ($date) { return strtotime($date); }, 1);
	db::$log = db::$locks = db::$asked = db::$answer = db::$refused = db::$mails = db::$cancels = db::$result = db::$keys = db::$events = array();
	db::$cannot = db::$broken = '';
	db::$during = null;
	db::$busy = '';
	db::$meanwhile = null;
	db::$card_owed = 0;
	db::$cancel_lock = false;
	db::$restoring = null;

	foreach (array(
		"CREATE TABLE orders (id INT, order_number TEXT, status TEXT, type TEXT, user_id INT, contact_id INT, total INT, refunded_amount INT, transaction_id TEXT, order_date INT, reference_code TEXT, charged_currency TEXT DEFAULT '', refund_status TEXT DEFAULT '', refunded_at INT, refund_reference TEXT DEFAULT '', erp_invoice_id INT DEFAULT 0,
			follows_order_id INT DEFAULT 0, follows_kind TEXT DEFAULT '', return_paid INT DEFAULT 0, gift_card_short INT DEFAULT 0)",
		"CREATE TABLE log (log_id INTEGER PRIMARY KEY, log_timestamp INT, log_description TEXT)",
		"CREATE TABLE order_items (id INT, order_id INT, product_id INT, quantity INT, saved_for_later INT DEFAULT 0, recurring_profile_id TEXT DEFAULT '', recurring_profile_enabled TEXT DEFAULT '0', access_from TEXT, preorder_date TEXT)",
		"CREATE TABLE products (id INT, grant_private_access INT DEFAULT 0, private_folder INT DEFAULT 0, private_days INT DEFAULT 0, send_to_page INT DEFAULT 0, membership_renewal INT DEFAULT 0, reward_points INT DEFAULT 0,
			recurring_profile_disabled_perform_actions INT DEFAULT 0, recurring_profile_disabled_revoke_private_access INT DEFAULT 0, recurring_profile_disabled_expire_membership INT DEFAULT 0)",
		"CREATE TABLE order_refund_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT DEFAULT 0, return_id INT DEFAULT 0, order_refund_id INT DEFAULT 0, user_id INT DEFAULT 0, checked_user_id INT DEFAULT 0,
			created_at INT DEFAULT 0, settled_at INT DEFAULT 0, amount INT DEFAULT 0, payment_service TEXT DEFAULT '', status TEXT DEFAULT 'asked', reference TEXT DEFAULT '', message TEXT DEFAULT '', source TEXT DEFAULT '',
			attempt_key TEXT NOT NULL UNIQUE, details TEXT)",
		"CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)",
		"CREATE TABLE order_refunds (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, amount_cents INT, refund_type TEXT, transaction_id TEXT, notes TEXT, created_at TEXT)",
		"CREATE TABLE order_returns (id INT, order_id INT, refunded_at INT, refund_amount INT, exchange_order_id INT DEFAULT 0, refund_method TEXT DEFAULT '', refund_reference TEXT DEFAULT '')",
		"CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)",
		"CREATE TABLE gift_cards (id INT, code TEXT, order_id INT, order_item_id INT, quantity_number INT, amount INT, balance INT, expiration_date TEXT, recipient_email_address TEXT, user_id INT DEFAULT 0, notes TEXT DEFAULT '')",
		"CREATE TABLE aclfolder (aclfolder_user INT, aclfolder_folder INT, aclfolder_rights INT, expiration_date TEXT)",
		"CREATE TABLE folder (folder_id INT, folder_name TEXT)",
		"CREATE TABLE user (user_id INT, user_contact INT)",
		"CREATE TABLE contacts (id INT, member_id TEXT, expiration_date TEXT)",
		"INSERT INTO products (id, grant_private_access, private_folder, private_days, membership_renewal) VALUES (1, 0, 0, 0, 0), (2, 1, 20, 30, 0), (3, 0, 0, 0, 30), (4, 1, 30, 0, 0), (5, 0, 0, 0, 0)",
		"UPDATE products SET reward_points = 10 * id",
		"INSERT INTO order_items (id, order_id, product_id, quantity) VALUES (11, 5, 1, 3), (12, 5, 2, 2), (13, 5, 3, 2), (14, 5, 4, 1), (15, 5, 5, 2)",
		"INSERT INTO gift_cards (id, code, order_id, order_item_id, quantity_number, amount, balance, expiration_date, recipient_email_address) VALUES
			(1, 'AAAABBBBCCCC0001', 5, 11, 1, 5000, 5000, '0000-00-00', 'one@example.test'), (2, 'AAAABBBBCCCC0002', 5, 11, 2, 5000, 5000, '" . day(300) . "', ''), (3, 'AAAABBBBCCCC0003', 5, 11, 3, 5000, 5000, '0000-00-00', 'three@example.test')",
		"INSERT INTO folder VALUES (20, 'Lessons'), (30, 'Patterns')",
		"INSERT INTO aclfolder VALUES (7, 20, 1, '" . day(60) . "'), (7, 30, 1, '0000-00-00')",
		"INSERT INTO user VALUES (7, 3)",
		"INSERT INTO contacts VALUES (3, 'M-3', '" . day(60) . "')",
	) as $sql) {
		db::$con->exec($sql);
	}

	order(5, $order);
}

function order($id, array $row = array())
{
	$row += array('id' => $id, 'order_number' => '10' . $id, 'status' => 'complete', 'type' => 'site', 'user_id' => 7, 'contact_id' => 3, 'total' => 9000, 'refunded_amount' => 0, 'transaction_id' => 'pi', 'order_date' => time(), 'reference_code' => 'R' . $id);
	db_q('INSERT INTO orders (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
}

// A return of the order, refunded with an amount.
function returned($id, array $units, $amount)
{
	db("INSERT INTO order_returns (id, order_id, refunded_at, refund_amount) VALUES ($id, 5, 1, $amount)");

	foreach ($units as $item => $count) {
		db("INSERT INTO order_return_items VALUES ($id, $item, $count)");
	}

	pg_order_refund_rights_back(5, $units, array('id' => $id, 'amount' => $amount));
}

// The last day of each card in days from today, '' for none.
function cards()
{
	return array_map(function ($card) { return left_days($card['expiration_date']); }, db_items("SELECT expiration_date FROM gift_cards ORDER BY id"));
}

function left_days($date)
{
	return in_array($date, array('', '0000-00-00'), true) ? '' : (int) round((strtotime($date . ' 12:00') - strtotime(date('Y-m-d') . ' 12:00')) / 86400);
}

// Days left of folder 20 and 30, '' for no end, null for no access; of the
// membership; the cards.
function held()
{
	$folder = function ($id) {
		$row = db_item("SELECT expiration_date FROM aclfolder WHERE (aclfolder_user = 7) AND (aclfolder_folder = $id)");

		return $row ? left_days($row['expiration_date']) : null;
	};

	return array('lessons' => $folder(20), 'patterns' => $folder(30), 'member' => left_days(db_value("SELECT expiration_date FROM contacts WHERE id = 3")), 'cards' => cards());
}

function refund(array $quantities)
{
	$done = pg_order_refund_send(5, array('quantities' => $quantities, 'user' => array(), 'refunded_was' => null));

	return array('ok' => $done['ok'], 'code' => $done['code'], 'field' => $done['field'], 'error' => $done['error'], 'calls' => count(db::$asked), 'locks' => db::$locks,
		'notes' => db_values("SELECT notes FROM order_refunds"), 'log' => db::$log) + held();
}

function texts(array $quantities) { return pg_order_refund_back_texts(5, pg_order_refund_source(5, array()), $quantities); }

$out = array();

// Each kind of line on its own, with what the box said before.
foreach (array('goods' => array(15 => 1), 'folder_part' => array(12 => 1), 'folder_all' => array(12 => 2), 'folder_endless' => array(14 => 1), 'member_part' => array(13 => 1),
	'member_all' => array(13 => 2), 'card' => array(11 => 1), 'cards' => array(11 => 3), 'shipping' => array(-1 => 1)) as $name => $units) {
	shop();
	$before = texts($units);
	$untouched = held();
	$out['lines'][$name] = array('box' => $before, 'untouched' => $untouched === held()) + refund($units);
}

// A part, then the rest.
shop();
refund(array(12 => 1, 13 => 1, 11 => 1));
$out['rest'] = refund(array(12 => 1, 13 => 1, 11 => 2));

// The same unit both ways: recorded on a return with 0 it is one unit.
shop();
refund(array(12 => 1, 13 => 1));
returned(1, array(12 => 1, 13 => 1), 0);
$out['lines_then_recorded'] = held();
returned(2, array(12 => 1), 100);
$out['then_paid'] = held();

shop();
returned(1, array(12 => 1, 13 => 1), 0);
$out['recorded'] = held();
$out['recorded_then_lines'] = refund(array(12 => 1, 13 => 1));

// The same units by a return that paid them: what is left is the same.
foreach (array(array(12 => 1), array(12 => 2, 13 => 1), array(14 => 1, 15 => 1), array(12 => 2, 13 => 2, 14 => 1)) as $units) {
	shop();
	refund($units);
	$by_lines = held();
	shop();
	returned(1, $units, 100);
	$out['both'][] = array($by_lines, held());
}

// Another order gave the same folder and days; its share stays.
shop();
order(6);
db("INSERT INTO order_items (id, order_id, product_id, quantity) VALUES (21, 6, 2, 1), (22, 6, 3, 1), (23, 6, 4, 1)");
db("UPDATE aclfolder SET expiration_date = '" . day(90) . "' WHERE aclfolder_folder = 20");
db("UPDATE contacts SET expiration_date = '" . day(90) . "'");
$out['two_orders'] = refund(array(12 => 2, 13 => 2, 14 => 1));

// The other order is a counter sale of the account's contact, whose rights
// another account of the contact holds: its days stay all the same.
shop();
db("INSERT INTO user VALUES (6, 3)");
order(6, array('type' => 'local', 'user_id' => 1));
db("INSERT INTO order_items (id, order_id, product_id, quantity) VALUES (21, 6, 2, 1)");
db("UPDATE aclfolder SET expiration_date = '" . day(90) . "' WHERE aclfolder_folder = 20");
$out['sale_of_the_contact'] = refund(array(12 => 2));

// A cancel after the refund takes the rest alone.
shop();
refund(array(12 => 1, 13 => 1));
db("UPDATE orders SET status = 'cancelled'");
$out['cancel_takes'] = array(array_column(pg_order_folder_access_lines(5), 'quantity'), array_column(pg_order_membership_sold(5)['lines'], 'quantity'));

// The membership ended with the line's recurring profile: the order holds none.
shop();
db("UPDATE order_items SET recurring_profile_id = 'I-1', recurring_profile_enabled = '1' WHERE id = 13");
db("UPDATE products SET recurring_profile_disabled_perform_actions = 1, recurring_profile_disabled_expire_membership = 1 WHERE id = 3");
$out['profile_running'] = is_array(pg_order_membership_sold(5));
db("UPDATE order_items SET recurring_profile_enabled = '0' WHERE id = 13");
$out['profile_ended'] = is_array(pg_order_membership_sold(5));

// One of two units refunded after the first one ran out: the row keeps the
// last day of the unit that stays.
shop();
db("UPDATE orders SET order_date = " . strtotime('-40 days'));
db("UPDATE aclfolder SET expiration_date = '" . day(20) . "' WHERE aclfolder_folder = 20");
$out['ran_out'] = array('box' => texts(array(12 => 1))) + refund(array(12 => 1));

// No account: the contact's days alone.
shop(array('user_id' => 0));
$out['guest'] = refund(array(12 => 1, 13 => 1));

// Access staff widened to editing, and a membership without an end.
shop();
db("UPDATE aclfolder SET aclfolder_rights = 2");
db("UPDATE contacts SET expiration_date = '0000-00-00'");
$out['by_staff'] = array('box' => texts(array(12 => 1, 13 => 1))) + refund(array(12 => 1, 13 => 1));

// A folder whose rights are not an order's to take.
shop();
db::$refused = array(30);
$out['closed_folder'] = array('box' => texts(array(12 => 1, 14 => 1))) + refund(array(12 => 1, 14 => 1));

// Two lines on one folder.
shop();
db("INSERT INTO order_items (id, order_id, product_id, quantity) VALUES (16, 5, 2, 1)");
db("UPDATE aclfolder SET expiration_date = '" . day(90) . "' WHERE aclfolder_folder = 20");
$out['one_folder'] = array('box' => texts(array(12 => 1, 16 => 1))) + refund(array(12 => 1, 16 => 1));

// A used card.
shop();
db("UPDATE gift_cards SET balance = 4000 WHERE id = 3");
$out['used_all'] = array('box' => texts(array(11 => 3))) + refund(array(11 => 3));
$out['used_rest'] = refund(array(11 => 2));
$out['used_last'] = refund(array(11 => 1));

// The service refuses, or nobody knows.
foreach (array('refused' => false, 'unclear' => true) as $name => $unclear) {
	shop();
	db::$answer = array('success' => false, 'unclear' => $unclear, 'error' => 'No.');
	$out[$name] = refund(array(11 => 3, 12 => 1)) + array('asked' => db::$asked);
}

shop();
$out['asked'] = array(refund(array(11 => 1)), db::$asked);

// A checkout holds a card, or spent it while the refund waited for it.
shop();
db::$busy = 'pg_gift_card_use_3';
$out['busy'] = refund(array(11 => 1));

shop();
db::$meanwhile = function () { db("UPDATE gift_cards SET balance = 100 WHERE id = 3"); };
$out['meanwhile_other'] = refund(array(11 => 1));

shop();
db::$meanwhile = function () { db("UPDATE gift_cards SET balance = 100 WHERE id = 3"); };
$out['meanwhile_spent'] = refund(array(11 => 3));

// Cards that are not made yet, and one that had expired.
shop();
db("DELETE FROM gift_cards");
$out['not_made'] = refund(array(11 => 2));

shop();
db("UPDATE gift_cards SET expiration_date = '" . day(-40) . "' WHERE id = 3");
$out['expired'] = array(refund(array(11 => 1)), refund(array(11 => 2)));

$out['stopped_ids'] = pg_order_refund_cards_stopped_ids(5);
$out['card_note'] = db_values("SELECT notes FROM gift_cards ORDER BY id");

// A refund by lines from before cards were noted keeps what it kept.
shop();
db("INSERT INTO order_refunds (order_id, amount_cents, refund_type, transaction_id, notes, created_at) VALUES (5, 100, 'refund', 're', 'lines:11=1,12=1', 'now')");
$out['earlier'] = refund(array(11 => 1));

// Lines that name none of the order's.
shop();
$out['unmatched'] = pg_order_refund_back_texts(5, array('source' => 'invoice', 'lines' => array(array('id' => 1, 'product_id' => 99))), array(1 => 1));
$out['amount_text'] = pg_order_refund_amount_text(5);
db("DELETE FROM order_items WHERE id <> 15");
db("DELETE FROM gift_cards");
$out['amount_text_none'] = pg_order_refund_amount_text(5);

// Order 6 follows order 5 with its lessons, its membership days and its
// patterns, a unit of each. What a cancel of either, and a refund of the
// second one's lines, leaves; the points its lines gave.
function follows($kind)
{
	shop();
	order(6, array('follows_order_id' => 5, 'follows_kind' => $kind));
	db("INSERT INTO order_items (id, order_id, product_id, quantity) VALUES (62, 6, 2, 1), (63, 6, 3, 1), (64, 6, 4, 1)");
}

function cancel($id)
{
	$order = db_item("SELECT * FROM orders WHERE id = $id");
	db("UPDATE orders SET status = 'cancelled' WHERE id = $id");
	pg_order_folder_access_cancelled($order);
	pg_order_membership_take_back($id);

	return held();
}

foreach (array('exchange', 'resend_lost', '') as $kind) {
	follows($kind);
	$left = array('points' => array_map('intval', array_column(pg_credit_points_order_lines(6), 'reward_points')), 'first_points' => array_map('intval', array_column(pg_credit_points_order_lines(5), 'reward_points')));
	db("DELETE FROM gift_cards");
	$left['gave'] = pg_order_refund_gave(6);
	$left['second'] = cancel(6);
	$left['then_first'] = cancel(5);
	follows($kind);
	$left['first'] = cancel(5);
	follows($kind);
	pg_order_refund_rights_back(6, array(62 => 1, 63 => 1, 64 => 1));
	$left['lines'] = held();
	$out['follows'][$kind] = $left;
}

$out['conditions'] = array(pg_order_own_sale_sql(), pg_order_gave_sql(), array(\PgRefundRightsBefore\pg_order_own_sale_sql(), \PgRefundRightsBefore\pg_order_gave_sql()));

// A lesson and a membership unit refunded by lines on the order screen, then
// the other one of each in a return of 0: exchanged for another order, it
// takes its own units back; recorded only, it names the same ones.
foreach (array('exchanged' => 6, 'recorded' => 0) as $kind => $exchange_order_id) {
	shop();
	db("INSERT INTO order_refunds (order_id, amount_cents, refund_type, transaction_id, notes, created_at) VALUES (5, 100, 'refund', 're', 'lines:12=1,13=1', 'now')");
	pg_order_refund_rights_back(5, array(12 => 1, 13 => 1));
	db("INSERT INTO order_returns (id, order_id, refunded_at, refund_amount, exchange_order_id) VALUES (9, 5, 1, 0, $exchange_order_id)");
	db("INSERT INTO order_return_items VALUES (9, 12, 1), (9, 13, 1)");
	pg_order_refund_rights_back(5, array(12 => 1, 13 => 1), array('id' => 9, 'amount' => 0));
	$out['returned'][$kind] = held() + array('counted' => pg_credit_points_lines_counted(5));
}

// A return of a unit of each, marked refunded, whose refund has no answer
// yet: what the order still holds, and what its cancel and the close of the
// refund leave. The same for a refund that was booked before.
foreach (array('none' => null, 'first' => array(), 'booked' => array('order_refund_id' => 3), 'rest' => array('details' => '{"freed":{"given":100}}')) as $kind => $attempt) {
	shop();
	db("INSERT INTO order_returns (id, order_id, refunded_at, refund_amount) VALUES (9, 5, 1, 100)");
	db("INSERT INTO order_return_items VALUES (9, 12, 1), (9, 13, 1), (9, 14, 1)");

	if ($attempt !== null) {
		$attempt += array('order_id' => 5, 'return_id' => 9, 'status' => 'unclear', 'attempt_key' => 'k');
		db_q('INSERT INTO order_refund_attempts (' . implode(', ', array_keys($attempt)) . ') VALUES (' . implode(', ', array_fill(0, count($attempt), '?')) . ')', array_values($attempt));
	}

	$out['waiting'][$kind] = array('units' => array_map('intval', array_column(pg_order_folder_access_lines(5), 'quantity')), 'points' => pg_credit_points_lines_counted(5), 'cancelled' => cancel(5));
	db("UPDATE order_refund_attempts SET status = 'done'");
	pg_order_refund_rights_back(5, array(12 => 1, 13 => 1, 14 => 1), array('id' => 9, 'amount' => 100));
	$out['waiting'][$kind]['closed'] = held();
}

shop();
$out['waiting']['plain_cancel'] = cancel(5);

// The order is cancelled at the moment its refund by lines is booked.
shop();
db::$cancelling = function () { cancel(5); };
$out['waiting']['cancel_beside_lines'] = array_intersect_key(refund(array(12 => 1, 13 => 1)), held()) + array('noted' => pg_credit_points_lines_counted(5));

echo '@@RESULT@@' . json_encode($out);
