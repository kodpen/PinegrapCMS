<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The folder access of subscriptions changed to another product, over SQLite,
 * answered as JSON. Not a test file: tests/subscription_changed_access_test.php
 * runs it as a process of its own, where the stand-ins below take the place of
 * the database helpers and the logs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgSubscriptionChangedAccess;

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
	public static $told = array();
}

function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array($text['vars'][0], $text['vars'][1] ?? ''), $text['string']) : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) { db::$log[] = $text; }
function pg_schema_has($table, $column = '') { return true; }
// A module the product requires asks the global one.
eval('function pg_schema_has($table, $column = "") { return true; }');
require_once(__DIR__ . '/contact_merged_none.php');
function pg_order_log_number($order) { return $order['order_number']; }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_preorder_access_ready() { return true; }
function pg_preorder_access_open_sql() { return ''; }
function pg_preorder_access_day($line) { return date('Y-m-d', (int) $line['order_date']); }
function pg_credit_points_order_refunded($id) { return array('returned' => db::$returned[$id] ?? array()); }
function pg_folders_right_refused_ids($ids, $user) { return array(); }
function pg_product_store_name($title, $name) { return $title; }
function pg_subscriptions_ready() { return true; }
function pg_subscription_line_ready() { return true; }
function pg_subscription_mail_send() {}
function pg_subscription_renewal_ask_io() { return array(); }
function pg_subscription_card_move_io() { return array(); }
function h($text) { return htmlspecialchars((string) $text); }
function prepare_form_data_for_output($day) { return $day; }
function mysqli_affected_rows($con) { return db::$changed; }

function pg_subscription_event_write($id, $kind, $order_id = 0, $amount = 0, $remote = '', $detail = '')
{
	insert('subscription_events', array('subscription_id' => $id, 'kind' => $kind, 'order_id' => $order_id, 'detail' => $detail, 'created_at' => time()));

	return (int) db_value('SELECT MAX(id) FROM subscription_events');
}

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
	'includes/fn/subscription_renewal.php' => array('pg_subscription_renewal_plan', 'pg_subscription_renewal_save', 'pg_subscription_renewal_io'),
	'includes/fn/subscription_folder_access.php' => array('pg_subscription_folder_access_end'),
	'includes/fn/subscription_folder_access_change.php' => array('pg_subscription_folder_access_changed', 'pg_subscription_folder_access_closing'),
	'includes/fn/subscription_folder_access_skip.php' => array('pg_subscription_folder_access_skip_written', 'pg_subscription_folder_access_skip_until', 'pg_subscription_folder_access_skip_paid', 'pg_subscription_folder_access_skip_told'),
	'includes/fn/subscription_skip.php' => array('pg_subscription_skip_last_sql'),
	'includes/fn/subscriptions_account.php' => array('pg_subscription_customer_io'),
	'includes/fn/subscription_skip_ends.php' => array('pg_subscription_change_ends_text', 'pg_subscription_change_ends_all_text'),
	'includes/fn/order_access_account.php' => array('pg_order_access_folder_and_above', 'pg_order_access_folder_given'),
), __NAMESPACE__);

function insert($table, array $row)
{
	db_q('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
}

// An order of customer 7 whose one line sells $product, completed.
function order($id, $product, $quantity = 1)
{
	insert('orders', array('id' => $id, 'order_number' => '10' . $id, 'status' => 'complete', 'type' => '', 'user_id' => 7, 'contact_id' => 0, 'order_date' => time(), 'follows_kind' => ''));
	insert('order_items', array('id' => $id * 10 + 1, 'order_id' => $id, 'product_id' => $product, 'quantity' => $quantity));

	foreach (pg_order_folder_access_lines($id) as $line) {
		pg_order_complete_line_folder_access($line, 7);
	}
}

function subscription($id, $order_id, $product)
{
	insert('subscriptions', array('id' => $id, 'order_id' => $order_id, 'order_item_id' => $order_id * 10 + 1, 'product_id' => $product, 'user_id' => 7, 'status' => 'active', 'period' => 'month',
		'next_charge_at' => time() - 60, 'retry_count' => 0, 'created_at' => time() - 40 * 86400, 'updated_at' => 0));
}

// Subscription 1 of customer 7, sold by order 5 with $product.
function shop($product = 1)
{
	db::$con = \pg_test_sqlite(array('IF' => function ($if, $then, $else) { return $if ? $then : $else; }));
	db::$log = db::$returned = array();

	foreach (array(
		"orders (id INT, order_number TEXT, status TEXT, type TEXT, user_id INT, contact_id INT, order_date INT, follows_kind TEXT)",
		"order_items (id INT, order_id INT, product_id INT, quantity INT, ship_to_id INT DEFAULT 0, saved_for_later INT DEFAULT 0, recurring_profile_id TEXT DEFAULT '', recurring_profile_enabled TEXT DEFAULT '0', access_from TEXT,
			preorder_date TEXT, recurring_number_of_payments INT DEFAULT 0, recurring_start_date TEXT DEFAULT '0000-00-00')",
		"products (id INT, name TEXT DEFAULT '', short_description TEXT DEFAULT '', grant_private_access INT, private_folder INT, private_days INT DEFAULT 0, send_to_page INT DEFAULT 0, recurring_profile_disabled_perform_actions INT DEFAULT 0,
			recurring_profile_disabled_revoke_private_access INT DEFAULT 0)",
		"folder (folder_id INT, folder_name TEXT, folder_parent INT DEFAULT 1, folder_access_control_type TEXT DEFAULT 'private')",
		"aclfolder (aclfolder_user INT, aclfolder_folder INT, aclfolder_rights INT, expiration_date TEXT)",
		"user (user_id INT, user_contact INT, user_home INT, user_role INT DEFAULT 3)",
		"subscriptions (id INT, order_id INT, order_item_id INT, product_id INT, quantity INT, user_id INT, status TEXT, period TEXT, next_charge_at INT, retry_count INT, created_at INT, updated_at INT, cancelled_at INT DEFAULT 0, ended_at INT DEFAULT 0)",
		"subscription_events (id INTEGER PRIMARY KEY, subscription_id INT, kind TEXT, order_id INT, detail TEXT, created_at INT)",
	) as $table) {
		db::$con->exec('CREATE TABLE ' . $table);
	}

	// An empty day as MySQL keeps it in a DATE column.
	db::$con->exec("CREATE TRIGGER no_end AFTER INSERT ON aclfolder WHEN NEW.expiration_date = '' BEGIN
		UPDATE aclfolder SET expiration_date = '0000-00-00' WHERE rowid = NEW.rowid; END");

	insert('user', array('user_id' => 7, 'user_contact' => 0, 'user_home' => 0));

	foreach (array(20 => 'Basic', 30 => 'Full', 40 => 'Third', 90 => 'Everybody') as $id => $name) {
		insert('folder', array('folder_id' => $id, 'folder_name' => $name));
	}

	// Basic (1) and Full (2) without days, Basic again (3) and by days (4),
	// Third (5), nothing (6), the folder every order opens (7), Full by days (8).
	foreach (array(1 => array(20, 0), 2 => array(30, 0), 3 => array(20, 0), 4 => array(20, 30), 5 => array(40, 0), 6 => array(0, 0), 7 => array(90, 0), 8 => array(30, 30)) as $id => $sells) {
		insert('products', array('id' => $id, 'short_description' => 'Product ' . $id, 'grant_private_access' => ($sells[0] > 0) ? 1 : 0, 'private_folder' => $sells[0], 'private_days' => $sells[1]));
	}

	order(5, $product);
	subscription(1, 5, $product);
}

// Each change is asked first; $told keeps what the question named.
function change($product, $id = 1, $quantity = 1)
{
	db::$told = pg_subscription_folder_access_closing(db_item('SELECT * FROM subscriptions WHERE id = ' . (int) $id), $product);
	db_q('UPDATE subscriptions SET product_id = ?, quantity = ? WHERE id = ?', array($product, $quantity, $id));
	pg_subscription_event_write($id, 'changed');
}

// A paid renewal as the job writes it: the order, then the event.
function charge($order_id, $id = 1)
{
	$row = db_item('SELECT * FROM subscriptions WHERE id = ' . (int) $id);
	order($order_id, (int) $row['product_id'], max(1, (int) $row['quantity']));
	call_user_func(pg_subscription_renewal_io()['event'], $id, 'renewed', $order_id, 1000, '');
}

function fail()
{
	$row = db_item('SELECT * FROM subscriptions WHERE id = 1');
	pg_subscription_renewal_save($row, pg_subscription_renewal_plan($row, 'failed', array('error' => 'declined'), time(), array(), false));
	call_user_func(pg_subscription_renewal_io()['event'], 1, 'renewal_failed', 0, 0, 'declined');
}

function order_row($id) { return db_item('SELECT * FROM orders WHERE id = ' . (int) $id); }

function cancel($id)
{
	db_q("UPDATE orders SET status = 'cancelled' WHERE id = " . (int) $id);
	pg_order_folder_access_cancelled(order_row($id));
}

function restore($id)
{
	db_q("UPDATE orders SET status = 'complete' WHERE id = " . (int) $id);

	return pg_order_folder_access_restored(order_row($id));
}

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

function closed_events() { return array_column(db_items("SELECT detail FROM subscription_events WHERE kind = 'folder_closed' ORDER BY id"), 'detail'); }

$out = array();

// To a higher and to a lower package: open until the charge.
foreach (array('higher' => array(1, 2), 'lower' => array(2, 1), 'nothing' => array(1, 6)) as $story => $products) {
	shop($products[0]);
	charge(6);
	change($products[1]);
	$out[$story]['changed'] = open();
	charge(7);
	$out[$story] += array('charged' => open(), 'events' => closed_events(), 'log' => db::$log);
}

// The new product gives the folder too: for good, or by days.
foreach (array('same_folder' => 3, 'same_folder_days' => 4) as $story => $product) {
	shop();
	change($product);
	charge(6);
	$out[$story] = array(open(), closed_events());
}

// Another purchase gives it.
shop();
order(8, 3);
change(2);
charge(6);
$out['bought_too'] = open();
cancel(8);
$out['bought_too_cancelled'] = open();
shop();
order(8, 4);
change(2);
charge(6);
$out['bought_days'] = open();

// What was sold by days ends on its day.
shop(4);
change(2);
charge(6);
$out['days'] = open();
// The folder every order opens.
shop(7);
change(2);
charge(6);
$out['everybody'] = open();
shop();
db_q('UPDATE aclfolder SET aclfolder_rights = 2');
change(2);
charge(6);
$out['edit_rights'] = open();

// The quantity alone.
shop();
change(1, 1, 3);
charge(6);
$out['quantity'] = array(open(), closed_events());

// A failed charge closes nothing, the one that is paid later does.
shop();
change(2);
fail();
$out['failed'] = open();
charge(6);
$out['failed_paid'] = open();

// Paid, but without an order: the new folder was not given either.
shop();
change(2);
call_user_func(pg_subscription_renewal_io()['event'], 1, 'renewed', 0, 1000, '');
$out['no_order'] = open();
charge(6);
$out['no_order_next'] = open();

// Changed twice before the charge, and back again.
shop();
change(2);
change(5);
charge(6);
$out['twice'] = open();
shop();
change(2);
change(1);
charge(6);
$out['back_before'] = array(open(), closed_events());
// Changed after each charge, back to the first one in the end.
shop();
change(2);
charge(6);
change(1);
charge(7);
$out['back_after'] = open();
change(5);
charge(8);
$out['back_after_on'] = array(open(), closed_events());

// Closed once: what the shop opens by hand later stays.
shop();
change(2);
charge(6);
db_q("UPDATE aclfolder SET aclfolder_rights = 1 WHERE aclfolder_folder = 20");
charge(7);
$out['by_hand'] = array(open(), closed_events());

// Left while another subscription gave the folder, which closed it at its own
// end: what the shop opens by hand then stays too.
shop();
order(8, 3);
subscription(2, 8, 3);
change(2);
charge(6);
$out['kept_by_hand'][] = open();
pg_subscription_set_status(2, 'ended');
$out['kept_by_hand'][] = open();
db_q("UPDATE aclfolder SET aclfolder_rights = 1 WHERE aclfolder_folder = 20");
charge(7);
$out['kept_by_hand'][] = open();

// The end closes the new product's folder; before the charge both.
shop();
change(2);
charge(6);
pg_subscription_set_status(1, 'ended');
$out['ended'] = open();
shop();
change(2);
pg_subscription_set_status(1, 'ended');
$out['ended_uncharged'] = open();

// The first order cancelled and given back after the closing.
shop();
change(2);
charge(6);
cancel(5);
$out['cancelled'] = open();
$out['restored'] = array(restore(5), open());
// And before it: its period is not over.
shop();
change(2);
cancel(5);
$out['restored_before'] = array(restore(5), open());
// The new product's order refunded: the old folder stays closed.
shop();
change(2);
charge(6);
cancel(6);
$out['new_cancelled'] = open();

// Two subscriptions on one folder: with the second one.
shop();
order(8, 1);
subscription(2, 8, 1);
change(2);
change(2, 2);
charge(6);
$out['two'][] = open();
charge(7, 2);
$out['two'][] = open();

// What the question before a change names, for the stories above.
$asked = function ($product, $from = 1, $before = null) {
	shop($from);
	$before and $before();
	change($product);

	return db::$told;
};
$out['asked'] = array(
	'higher'      => $asked(2),
	'lower'       => $asked(1, 2),
	'nothing'     => $asked(6),
	'same_folder' => $asked(3),
	'same_days'   => $asked(4),
	'same'        => $asked(1),
	'days'        => $asked(2, 4),
	'everybody'   => $asked(2, 7),
	'no_folder'   => $asked(2, 6),
	'bought_too'  => $asked(2, 1, function () { order(8, 3); }),
	'bought_days' => $asked(2, 1, function () { db_q('UPDATE subscriptions SET next_charge_at = ' . (time() + 20 * 86400)); order(8, 4); }),
	'bought_days_over' => $asked(2, 1, function () { db_q('UPDATE subscriptions SET next_charge_at = ' . (time() + 40 * 86400)); order(8, 4); }),
	'edit_rights' => $asked(2, 1, function () { db_q('UPDATE aclfolder SET aclfolder_rights = 2'); }),
	'closed'      => $asked(2, 1, function () { db_q('UPDATE aclfolder SET aclfolder_rights = 0'); }),
	'above'       => $asked(2, 1, function () { insert('aclfolder', array('aclfolder_user' => 7, 'aclfolder_folder' => 1, 'aclfolder_rights' => 1, 'expiration_date' => '')); }),
	'public'      => $asked(2, 1, function () { db_q("UPDATE folder SET folder_access_control_type = 'public'"); }),
	'staff'       => $asked(2, 1, function () { db_q('UPDATE user SET user_role = 2'); }),
	'cancelled'   => $asked(2, 1, function () { cancel(5); }),
	'renewed'     => $asked(2, 1, function () { charge(6); charge(7); }),
	'twice'       => $asked(5, 1, function () { change(2); }),
	'back'        => $asked(1, 1, function () { change(2); }),
	'after_charge' => $asked(5, 1, function () { change(2); charge(6); }),
	// Given by another purchase at the charge that left it, opened by hand since.
	'kept_then'   => $asked(5, 1, function () { order(8, 3); change(2); charge(6); cancel(8); insert('aclfolder', array('aclfolder_user' => 7, 'aclfolder_folder' => 20, 'aclfolder_rights' => 1, 'expiration_date' => '')); }),
	// Its charge day went by while it was paused: days bought beside it that
	// reach past that day, not to the charge a resume brings.
	'paused_past' => $asked(2, 1, function () {
		order(8, 4);
		db_q("UPDATE orders SET order_date = " . (time() - 28 * 86400) . " WHERE id = 8");
		db_q("UPDATE subscriptions SET status = 'paused', period = 'monthly', created_at = " . (time() - 40 * 86400) . ", next_charge_at = " . (time() - 9 * 86400));
	}),
);

// The sentence, for one subscription and for all of a product.
shop();
$row = array('change_product_id' => '1') + db_item('SELECT * FROM subscriptions');
$out['sentence'] = array(pg_subscription_change_ends_text($row, 2), pg_subscription_change_ends_text($row, 1), pg_subscription_change_ends_text($row, 3));
$out['sentence_all'] = array();

foreach (array(array(1, 2), array(2, 6), array(1, 3), array(1, 4), array(4, 2), array(7, 2), array(6, 2)) as $products) {
	$out['sentence_all'][] = pg_subscription_change_ends_all_text($products[0], $products[1]);
}

db_q("UPDATE folder SET folder_access_control_type = 'public'");
$out['sentence_all'][] = pg_subscription_change_ends_all_text(1, 2);

// Skipped deliveries. The day left out is $days ahead.
function skip($days, $id = 1, $kind = 'skipped')
{
	call_user_func(pg_subscription_customer_io()['event'], $id, $kind, date('Y-m-d', strtotime($days . ' days 12:00')) . ' customer');
}

// So many days go by: all that is written moves back.
function pass($days)
{
	$back = function ($day) use ($days) { return in_array($day, array('', '0000-00-00'), true) ? $day : date('Y-m-d', strtotime('-' . $days . ' days', strtotime($day . ' 12:00'))); };

	foreach (db_items('SELECT rowid AS id, expiration_date FROM aclfolder') as $row) {
		db_q('UPDATE aclfolder SET expiration_date = ? WHERE rowid = ?', array($back($row['expiration_date']), $row['id']));
	}

	foreach (db_items("SELECT id, detail FROM subscription_events WHERE kind IN ('skipped', 'skip_taken_back')") as $row) {
		db_q('UPDATE subscription_events SET detail = ? WHERE id = ?', array($back(substr($row['detail'], 0, 10)) . substr($row['detail'], 10), $row['id']));
	}

	db_q('UPDATE orders SET order_date = order_date - ' . (int) ($days * 86400));
}

// What a skip in $days would write, as the question asks it.
function skip_asked($days, array $ids = array(1))
{
	$asked = array();

	foreach ($ids as $id) {
		$asked[$id] = array('user' => 7, 'folder' => 20, 'day' => date('Y-m-d', strtotime($days . ' days 12:00')));
	}

	return array_map(function ($day) {
		return (int) round((strtotime($day . ' 12:00') - strtotime(date('Y-m-d') . ' 12:00')) / 86400);
	}, pg_subscription_folder_access_skip_until($asked, count($ids) > 1));
}

$skips = array();
shop();
$skips['plain'][] = skip_asked(10);
skip(10);
$skips['plain'][] = open();
pass(11);
$skips['plain'][] = open();
charge(6);
$skips['plain'][] = open();
skip(10);
$skips['plain'][] = open();
$skips['plain_events'] = closed_events();

// Taken back before the day; the shop's own hand before it stays.
shop();
skip(10);
skip(10, 1, 'skip_taken_back');
$skips['back'] = open();
shop();
skip(10);
db_q("UPDATE aclfolder SET expiration_date = '" . date('Y-m-d', strtotime('3 days 12:00')) . "'");
skip(10, 1, 'skip_taken_back');
$skips['back_shortened'] = open();
shop();
skip(10);
db_q('UPDATE aclfolder SET aclfolder_rights = 0');
skip(10, 1, 'skip_taken_back');
$skips['back_closed'] = open();

// Another purchase gives the folder: for good, and by days that reach further
// or not as far.
shop();
order(8, 3);
$skips['bought_too'][] = skip_asked(10);
skip(10);
$skips['bought_too'][] = open();
cancel(8);
$skips['bought_too'][] = open();
shop();
order(8, 3);
skip(10);
pass(11);
$skips['bought_too_late'][] = open();
cancel(8);
$skips['bought_too_late'][] = open();
shop();
order(8, 4);
$skips['bought_days'][] = skip_asked(10);
skip(10);
$skips['bought_days'][] = open();
shop();
order(8, 4);
$skips['bought_days_less'][] = skip_asked(40);
skip(40);
$skips['bought_days_less'][] = open();

// Bought without an end during the skipped period.
shop();
skip(10);
pass(11);
order(8, 3);
$skips['bought_then'][] = open();
cancel(8);
$skips['bought_then'][] = open();

// Two subscriptions of one folder, asked alone and together.
shop();
order(8, 1);
subscription(2, 8, 1);
$skips['two'] = array(skip_asked(10), skip_asked(10, array(1, 2)));
skip(10);
$skips['two'][] = open();
skip(12, 2);
$skips['two'][] = open();
pass(13);
charge(6);
$skips['two'][] = open();

shop();
db_q('UPDATE aclfolder SET aclfolder_rights = 2');
skip(10);
$skips['edit_rights'] = open();
shop(4);
$skips['days'][] = skip_asked(10);
skip(10);
$skips['days'][] = open();
shop(7);
skip(10);
$skips['everybody'] = open();

// The end: on the day left out, at once before it, after it.
foreach (array('ended_before' => 0, 'ended_on_the_day' => 10, 'ended_after' => 11) as $story => $days) {
	shop();
	skip(10);
	pass($days);
	pg_subscription_set_status(1, 'ended');
	$skips[$story] = open();
}

// Opened by hand in the skipped period: neither the end nor a charge for
// another product closes it again.
foreach (array('hand_ended', 'hand_changed') as $story) {
	shop();
	skip(10);
	pass(11);
	db_q("UPDATE aclfolder SET expiration_date = ''");

	if ($story === 'hand_ended') {
		pg_subscription_set_status(1, 'ended');
	} else {
		change(2);
		$skips['hand_told'] = db::$told;
		charge(6);
	}

	$skips[$story] = open();
}

// Changed while the skip stands: the old folder ends with the skip.
shop();
skip(10);
$row = array('change_product_id' => '1') + db_item('SELECT * FROM subscriptions');
$skips['changed_sentence'] = str_replace(date('Y-m-d', strtotime('10 days 12:00')), 'DAY', pg_subscription_change_ends_text($row, 2));
$skips['changed_same_sentence'] = pg_subscription_change_ends_text($row, 3);
change(2);
$skips['changed'][] = open();
pass(11);
charge(6);
$skips['changed'][] = open();
$skips['changed'][] = closed_events();
// Changed and charged before the skip: the left folder is the shop's.
shop();
change(2);
charge(6);
db_q("UPDATE aclfolder SET aclfolder_rights = 1, expiration_date = '' WHERE aclfolder_folder = 20");
skip(10);
$skips['left_before'] = open();

// The order cancelled and given back before the day and after it.
foreach (array('restored_before' => 0, 'restored_after' => 11) as $story => $days) {
	shop();
	skip(10);
	pass($days);
	cancel(5);
	$skips[$story] = array(open(), restore(5), open());
}

// A failed charge after the skipped period opens nothing.
shop();
skip(10);
pass(11);
fail();
$skips['failed'][] = open();
charge(6);
$skips['failed'][] = open();
// Paid, but its order could not be written.
foreach (array('no_order' => 1, 'no_order_changed' => 2) as $story => $product) {
	shop();
	skip(10);
	pass(11);
	change($product);
	call_user_func(pg_subscription_renewal_io()['event'], 1, 'renewed', 0, 1000, '');
	$skips[$story] = open();
}

// What the customer reads on the closed folder, and nobody else.
$told = function ($user = 7, array $folders = array(20, 1)) {
	$until = (string) db_value('SELECT MAX(expiration_date) FROM aclfolder WHERE aclfolder_rights = 1');

	return str_replace(array(date('Y-m-d', strtotime('-1 day 12:00')), date('Y-m-d', strtotime('20 days 12:00'))), array('YESTERDAY', 'NEXT'),
		pg_subscription_folder_access_skip_told($folders, $user, $until));
};
shop();
skip(10);
$skips['told'][] = $told();
pass(11);
db_q('UPDATE subscriptions SET next_charge_at = ?', array(strtotime('20 days 12:00')));
$skips['told'][] = $told();
$skips['told'][] = $told(8);
$skips['told'][] = $told(7, array(30));
db_q("UPDATE subscriptions SET status = 'paused'");
$skips['told'][] = $told();
change(2);
$skips['told'][] = $told();
$out['skips'] = $skips;

echo '@@RESULT@@' . json_encode($out);
