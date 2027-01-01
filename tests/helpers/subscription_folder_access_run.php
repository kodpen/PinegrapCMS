<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The folder access of subscriptions that end, over SQLite, answered as JSON.
 * Not a test file: tests/subscription_folder_access_test.php runs it as a
 * process of its own, where the stand-ins below take the place of the
 * database helpers, the mails and the logs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgSubscriptionFolderAccess;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Europe/Istanbul');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('ECOMMERCE_PRIVATE_FOLDER_ID', 90);

require_once(__DIR__ . '/sqlite.php');
require_once(__DIR__ . '/function_text.php');

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $log = array();
	public static $returned = array();
}

function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) { db::$log[] = $text; }
function pg_schema_has($table, $column = '') { return true; }
// A module the product requires asks the global one.
eval('function pg_schema_has($table, $column = "") { return true; }');
require_once(__DIR__ . '/contact_merged_none.php');
function pg_order_log_number($order) { return $order['order_number']; }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_preorder_access_ready() { return true; }
function pg_preorder_access_open_sql() { return " AND ((order_items.preorder_date IS NULL) OR (order_items.access_from IS NOT NULL))"; }
function pg_preorder_access_day($line) { return date('Y-m-d', (int) $line['order_date']); }
function pg_credit_points_order_refunded($id) { return array('returned' => db::$returned); }
function pg_folders_right_refused_ids($ids, $user) { return array(); }
function pg_subscriptions_ready() { return true; }
function pg_subscription_mail_send() {}
function pg_subscription_event_write($id, $kind, $order_id = 0) { event($id, $kind, $order_id); return 1; }
function mysqli_affected_rows($con) { return db::$changed; }

function db_q($sql, array $params = array())
{
	$statement = db::$con->prepare(str_replace('<=>', 'IS', $sql));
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
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }

\pg_test_functions_define(array(
	'includes/fn/folder_right_write.php' => array('pg_folder_right_write'),
	'includes/fn/order_completion.php' => array('pg_order_complete_line_folder_access', 'pg_order_folder_access_lines', 'pg_order_folder_access_cancelled', 'pg_order_folder_access_restored'),
	'includes/fn/subscriptions.php' => array('pg_subscription_set_status'),
	'includes/fn/subscriptions_account.php' => array('pg_subscription_cancelled_ends_run'),
	'includes/fn/subscription_skip.php' => array('pg_subscription_skip_facts_sql', 'pg_subscription_skip_day_come_sql'),
	'includes/fn/subscription_renewal.php' => array('pg_subscription_renewal_plan', 'pg_subscription_renewal_save', 'pg_subscription_renewal_hold_end_plan'),
	'includes/fn/subscription_folder_access.php' => array('pg_subscription_folder_access_end'),
	'includes/fn/subscription_folder_access_change.php' => array('pg_subscription_folder_access_charged', 'pg_subscription_folder_access_left'),
	'includes/fn/subscription_folder_access_skip.php' => array('pg_subscription_folder_access_skip_written'),
	'includes/fn/order_access_account.php' => array('pg_order_access_over_folders'),
), __NAMESPACE__);

function insert($table, array $row)
{
	db_q('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
}

function event($id, $kind, $order_id = 0, $detail = '') { insert('subscription_events', array('subscription_id' => $id, 'kind' => $kind, 'order_id' => $order_id, 'detail' => $detail, 'created_at' => time())); }

// An order of customer 7, its lines (id => product) completed as they sell.
function order($id, array $lines, array $row = array(), array $item = array())
{
	insert('orders', $row + array('id' => $id, 'order_number' => '10' . $id, 'status' => 'complete', 'type' => '', 'user_id' => 7, 'contact_id' => 0,
		'order_date' => time() - 40 * 86400, 'follows_kind' => ''));

	foreach ($lines as $line => $product) {
		insert('order_items', $item + array('id' => $line, 'order_id' => $id, 'product_id' => $product, 'quantity' => 1));
	}

	foreach (pg_order_folder_access_lines($id) as $line) {
		pg_order_complete_line_folder_access($line, 7);
	}
}

// Subscription 1 of customer 7: order 5's line 51 sells folder 20 with every
// month, a renewal order 6 was paid. $payments are the number on the receipt.
function shop(array $row = array(), $payments = 0, $product = 1)
{
	db::$con = \pg_test_sqlite(array('IF' => function ($if, $then, $else) { return $if ? $then : $else; }));
	db::$log = db::$returned = array();

	foreach (array(
		"orders (id INT, order_number TEXT, status TEXT, type TEXT, user_id INT, contact_id INT, order_date INT, follows_kind TEXT)",
		"order_items (id INT, order_id INT, product_id INT, quantity INT, ship_to_id INT DEFAULT 0, saved_for_later INT DEFAULT 0, recurring_profile_id TEXT DEFAULT '', recurring_profile_enabled TEXT DEFAULT '0', access_from TEXT,
			preorder_date TEXT, recurring_number_of_payments INT DEFAULT 0, recurring_start_date TEXT DEFAULT '0000-00-00')",
		"products (id INT, grant_private_access INT, private_folder INT, private_days INT DEFAULT 0, send_to_page INT DEFAULT 0, recurring_profile_disabled_perform_actions INT DEFAULT 0,
			recurring_profile_disabled_revoke_private_access INT DEFAULT 0)",
		"aclfolder (aclfolder_user INT, aclfolder_folder INT, aclfolder_rights INT, expiration_date TEXT)",
		"user (user_id INT, user_contact INT, user_home INT)",
		"subscriptions (id INT, order_id INT, order_item_id INT, user_id INT, status TEXT, period TEXT, next_charge_at INT, retry_count INT, created_at INT, updated_at INT, cancelled_at INT DEFAULT 0, ended_at INT DEFAULT 0)",
		"subscription_events (id INTEGER PRIMARY KEY, subscription_id INT, kind TEXT, order_id INT, detail TEXT, created_at INT)",
	) as $table) {
		db::$con->exec('CREATE TABLE ' . $table);
	}

	insert('user', array('user_id' => 7, 'user_contact' => 0, 'user_home' => 0));

	// The magazine's folder without days (1, 4), another one (2), with 30
	// days (3), and the folder every order of the store opens (5).
	foreach (array(1 => array(20, 0), 2 => array(30, 0), 3 => array(20, 30), 4 => array(20, 0), 5 => array(90, 0)) as $id => $sells) {
		insert('products', array('id' => $id, 'grant_private_access' => 1, 'private_folder' => $sells[0], 'private_days' => $sells[1]));
	}

	order(5, array(51 => $product), array(), array('recurring_number_of_payments' => $payments));
	insert('subscriptions', $row + array('id' => 1, 'order_id' => 5, 'order_item_id' => 51, 'user_id' => 7, 'status' => 'active', 'period' => 'month',
		'next_charge_at' => time() - 60, 'retry_count' => 0, 'created_at' => time() - 40 * 86400, 'updated_at' => 0));
	order(6, array(61 => $product), array('order_date' => time() - 9 * 86400));
	event(1, 'renewed', 6);
}

function row() { return db_item('SELECT * FROM subscriptions WHERE id = 1'); }

// folder => its end in days from today, '' for none; false when closed.
function open()
{
	$open = array();

	foreach (db_items('SELECT * FROM aclfolder ORDER BY aclfolder_folder') as $row) {
		$end = in_array($row['expiration_date'], array('', '0000-00-00'), true) ? '' : (int) round((strtotime($row['expiration_date'] . ' 12:00') - strtotime(date('Y-m-d') . ' 12:00')) / 86400);
		$open[$row['aclfolder_folder']] = ($row['aclfolder_rights'] === '0') ? false : $end;
	}

	return $open;
}

function told() { return array('status' => row()['status'], 'open' => open(), 'log' => db::$log); }

function charge($outcome, $last = false)
{
	return pg_subscription_renewal_save(row(), pg_subscription_renewal_plan(row(), $outcome, array('error' => 'declined'), time(), array(), $last));
}

$out = array();

// The roads to the end.
shop(array('status' => 'cancelled'));
$out['cancelled'] = array('ended' => pg_subscription_cancelled_ends_run(time()), 'again' => pg_subscription_cancelled_ends_run(time())) + told();
shop(array('status' => 'past_due', 'retry_count' => 3));
charge('failed');
$out['ladder'] = told();
shop(array('status' => 'past_due', 'next_charge_at' => 0));
pg_subscription_renewal_save(row(), pg_subscription_renewal_hold_end_plan(row(), time()));
$out['hold'] = told();
shop();
pg_subscription_set_status(1, 'ended', 'operator');
$out['at_once'] = told();
shop(array(), 12);
pg_subscription_set_status(1, 'ended');
$out['payments_left'] = told();

// No end yet.
shop();
pg_subscription_set_status(1, 'paused');
$out['paused'] = told();
shop();
charge('failed');
$out['first_failure'] = told();
shop(array('next_charge_at' => time() + 86400));
pg_subscription_set_status(1, 'cancelled');
pg_subscription_cancelled_ends_run(time());
$out['cancelled_runs'] = told();
// A skip left a day out and the charge stands a month later: the day left out
// ends it, unless the skip was taken back or a charge came after it.
foreach (array(
	'skip_day_gone'  => array(-2, array()),
	'skip_day_ahead' => array(2, array()),
	'skip_back'      => array(-2, array('skip_taken_back')),
	'skip_renewed'   => array(-2, array('renewed')),
) as $story => $skip) {
	shop(array('status' => 'cancelled', 'next_charge_at' => time() + 30 * 86400));
	$day = date('Y-m-d', strtotime($skip[0] . ' days')) . ' customer';
	event(1, 'skipped', 0, $day);
	pg_subscription_folder_access_skip_written(1);

	foreach ($skip[1] as $kind) {
		if ($kind === 'renewed') {
			order(9, array(91 => 1));
		}

		event(1, $kind, ($kind === 'renewed') ? 9 : 0, ($kind === 'skip_taken_back') ? $day : '');
		pg_subscription_folder_access_skip_written(1);
	}

	$out[$story] = array('ended' => pg_subscription_cancelled_ends_run(time())) + told();
}

// A stale move: the row was charged meanwhile.
shop(array('status' => 'past_due', 'retry_count' => 3));
$stale = row();
db_q('UPDATE subscriptions SET next_charge_at = next_charge_at + 5');
$out['stale'] = array('saved' => pg_subscription_renewal_save($stale, pg_subscription_renewal_plan($stale, 'failed', array(), time()))) + told();

// Paid in full: the last charge, whose order is written after the save, and
// a row found with every payment made.
shop(array(), 3);
charge('paid', true);
$out['last_payment'] = told();
shop(array(), 2);
pg_subscription_renewal_save(row(), array('fields' => array('next_charge_at' => 0), 'status' => 'ended', 'event' => 'status_ended', 'detail' => ''));
$out['paid_in_full'] = told();
order(8, array(81 => 1));
insert('subscriptions', array('id' => 2, 'order_id' => 8, 'order_item_id' => 81, 'user_id' => 7, 'status' => 'active', 'period' => 'month', 'next_charge_at' => 0, 'retry_count' => 0, 'created_at' => time()));
pg_subscription_set_status(2, 'ended');
$out['beside_paid_in_full'] = told();

// Order 8 is cancelled and refunded beside subscription 1, which had ended
// before: every payment made, or payments left.
foreach (array('refund_beside_paid_in_full' => 2, 'refund_beside_ended' => 12) as $story => $payments) {
	shop(array('status' => 'ended', 'ended_at' => 1), $payments);
	order(8, array(81 => 4));
	db_q("UPDATE orders SET status = 'cancelled' WHERE id = 8");
	pg_order_folder_access_cancelled(db_item('SELECT * FROM orders WHERE id = 8'));
	$out[$story] = told();
}

// Another subscription ends beside one paid in full before.
shop(array('status' => 'ended', 'ended_at' => 1), 2);
order(8, array(81 => 1));
insert('subscriptions', array('id' => 2, 'order_id' => 8, 'order_item_id' => 81, 'user_id' => 7, 'status' => 'active', 'period' => 'month', 'next_charge_at' => 0, 'retry_count' => 0, 'created_at' => time()));
pg_subscription_set_status(2, 'ended');
$out['end_beside_paid_before'] = told();

// What else gives the folder.
shop();
order(7, array(71 => 4));
pg_subscription_set_status(1, 'ended');
$out['other_order'] = told();
shop();
order(7, array(71 => 3), array('order_date' => time() - 86400));
pg_subscription_set_status(1, 'ended');
$out['other_days'] = told();
shop();
order(7, array(71 => 4), array('status' => 'cancelled'));
pg_subscription_set_status(1, 'ended');
$out['other_cancelled'] = told();
// The same order sold the folder once more, and another folder.
shop();
insert('order_items', array('id' => 52, 'order_id' => 5, 'product_id' => 4, 'quantity' => 1));
pg_subscription_set_status(1, 'ended');
$out['same_order'] = told();
shop();
order(7, array(71 => 2));
db_q('UPDATE order_items SET order_id = 5 WHERE id = 71');
pg_subscription_set_status(1, 'ended');
$out['same_order_other_folder'] = told();
// Two subscriptions on one folder: it closes with the second.
shop();
order(8, array(81 => 1));
insert('subscriptions', array('id' => 2, 'order_id' => 8, 'order_item_id' => 81, 'user_id' => 7, 'status' => 'active', 'period' => 'month', 'next_charge_at' => 0, 'retry_count' => 0, 'created_at' => time()));
pg_subscription_set_status(1, 'ended');
$out['two'][] = open();
pg_subscription_set_status(2, 'ended');
$out['two'][] = open();

// Not an order's to take.
shop();
db_q('UPDATE aclfolder SET aclfolder_rights = 2');
pg_subscription_set_status(1, 'ended');
$out['edit_rights'] = told();
shop(array(), 0, 5);
pg_subscription_set_status(1, 'ended');
$out['store_folder'] = told();
shop(array(), 0, 3);
pg_subscription_set_status(1, 'ended');
$out['with_days'] = told();
shop();
db_q("UPDATE orders SET status = 'cancelled'");
pg_subscription_set_status(1, 'ended');
$out['orders_cancelled'] = told();

// The move to the end closes it, no job that finds an ended row.
shop(array('status' => 'ended', 'ended_at' => 1));
pg_subscription_cancelled_ends_run(time());
$out['ended_row'] = told() + array('moved' => pg_subscription_set_status(1, 'ended'));

// Bought again, and a payment of the ended one that comes after all.
shop();
pg_subscription_set_status(1, 'ended');
order(9, array(91 => 1), array('order_date' => time()));
$out['again'] = open();
insert('subscriptions', array('id' => 3, 'order_id' => 9, 'order_item_id' => 91, 'user_id' => 7, 'status' => 'active', 'period' => 'month', 'next_charge_at' => 0, 'retry_count' => 0, 'created_at' => time()));
pg_subscription_set_status(3, 'ended');
$out['again_ended'] = open();
shop(array('status' => 'past_due', 'retry_count' => 3));
charge('failed');
order(9, array(91 => 1), array('order_date' => time()));
event(1, 'renewed', 9);
$out['paid_after'] = open();

// A cancelled order given back does not open what ended.
shop();
pg_subscription_set_status(1, 'ended');
$out['restored'] = array(pg_order_folder_access_restored(db_item('SELECT * FROM orders WHERE id = 5')), open());
shop();
db_q('DELETE FROM aclfolder');
$out['restored_running'] = array(pg_order_folder_access_restored(db_item('SELECT * FROM orders WHERE id = 5')), open());

// What the order's page asks: the folders its lines gave up.
shop();
insert('order_items', array('id' => 52, 'order_id' => 5, 'product_id' => 2, 'quantity' => 1));
$out['over_running'] = pg_order_access_over_folders(5);
pg_subscription_set_status(1, 'ended');
$out['over'] = pg_order_access_over_folders(5);
insert('order_items', array('id' => 53, 'order_id' => 5, 'product_id' => 4, 'quantity' => 1));
$out['over_beside_another'] = pg_order_access_over_folders(5);
shop(array('id' => 4, 'order_id' => 99, 'order_item_id' => 99));
db_q("UPDATE order_items SET recurring_profile_id = 'I-1'");
db_q('UPDATE products SET recurring_profile_disabled_perform_actions = 1, recurring_profile_disabled_revoke_private_access = 1');
$out['over_profile'] = pg_order_access_over_folders(5);

// The same of an order whose recurring profile ended and took the folder back.
foreach (array('restored_profile_ended' => '0', 'restored_profile_running' => '1') as $story => $enabled) {
	shop(array('id' => 4, 'order_id' => 99, 'order_item_id' => 99));
	db_q('DELETE FROM aclfolder');
	db_q("UPDATE order_items SET recurring_profile_id = 'I-1', recurring_profile_enabled = '" . $enabled . "'");
	db_q('UPDATE products SET recurring_profile_disabled_perform_actions = 1, recurring_profile_disabled_revoke_private_access = 1');
	$out[$story] = array(pg_order_folder_access_restored(db_item('SELECT * FROM orders WHERE id = 5')), open());
}

echo '@@RESULT@@' . json_encode($out);
