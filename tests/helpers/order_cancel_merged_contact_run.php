<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Merges contacts with the real merge over an in-memory SQLite database, then
 * cancels, refunds and restores the orders that came with them, and prints as
 * JSON what each story leaves with the customer. A process of its own, because
 * the test runner has the real db() family.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	exit(json_encode(array('skipped' => true)));
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Europe/Istanbul');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ECOMMERCE_REWARD_PROGRAM', true);
define('ECOMMERCE_PRIVATE_FOLDER_ID', 0);
define('MEMBERSHIP_CONTACT_GROUP_ID', 0);

require(__DIR__ . '/sqlite.php');

class db
{
	public static $con;
	public static $changed = 0;
	public static $request = 1;
}

function db_q($sql, $values = array())
{
	$run = db::$con->prepare(str_replace(array('<=>', 'NOW()'), array('IS', "'now'"), $sql));
	$run->execute($values);
	db::$changed = $run->rowCount();

	return $run;
}

// PHP 7.1 gives every column as text.
function db_items($sql)
{
	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, db_q($sql)->fetchAll(PDO::FETCH_ASSOC));
}

function db($sql) { return db_q($sql); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function run_changed() { return db::$changed; }
function run_fetch($result) { return $result->fetch(PDO::FETCH_ASSOC) ?: null; }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? ($text['string'] ?? '') : $text; }
function pg_log_lang($text) { return lang($text); }
function pg_staff_lang(callable $build) { return $build(); }
function output_error($text) { throw new Exception($text); }
function log_activity($text, $user = '') {}
function pg_order_log_number($order) { return $order['order_number']; }
function pg_order_touch_placed_sql() { return 'status = status'; }
function pg_order_log_money($cents) { return (string) $cents; }
function prepare_form_data_for_output($value, $type) { return $value; }
function pg_privacy_normalize_email($email) { return strtolower(trim((string) $email)); }
function pg_schema_has($table, $column = null)
{
	$columns = array_column(db::$con->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC), 'name');

	return ($column === null) ? (bool) $columns : in_array($column, $columns, true);
}
function waf_table_has_column($table, $column) { return pg_schema_has($table, $column); }
function pg_order_item_active_sql($table = 'order_items') { return ''; }
function pg_returns_ready() { return true; }
function pg_return_kept_shares($order_id, $return_id) { return array(); }
function pg_return_later_steps($order_id, $return_id) { return array(); }
function pg_credit_ready() { return false; }
function pg_refund_attempt_open($order_id) { return null; }
function pg_config_text($name) { return ''; }
function pg_config_text_save($name, $value) { return true; }
function pg_credit_points_settings() { return array('points' => 0, 'rate' => 0); }
function pg_audience_ready() { return false; }
function pg_consent_log_ready() { return false; }
function pg_folders_right_refused_ids($ids, $user) { return array(); }
function pg_sms_number($number, $country) { return ''; }
function pg_sms_contact_countries($contact) { return array(); }
function pg_subscription_folder_access_running_lines(array $lines, $order_id = 0) { return $lines; }
function pg_folder_right_write($user_id, $folder, $rights, $end = '')
{
	db_q('DELETE FROM aclfolder WHERE aclfolder_user = ? AND aclfolder_folder = ?', array($user_id, $folder));

	return db_q('INSERT INTO aclfolder VALUES (?, ?, ?, ?)', array($user_id, $folder, $rights, $end));
}

function pg_product_preorder_ready() { return true; }
function pg_order_item_preorder_ready() { return true; }

// The modules, gathered and read once. What counts changed rows through
// mysqli asks the stand-in; the modules are all here, so none is loaded again.
$code = '';

foreach (array('audit', 'contact_number_since', 'contacts', 'contact_merge_member_id', 'contact_merge_move', 'order_rights_given', 'contact_merged_orders', 'contact_account', 'privacy_old_numbers', 'privacy_people', 'order_follow_counts', 'order_completion', 'store_credit_points', 'preorder', 'preorder_access', 'order_access_paid', 'order_membership_back', 'order_refund_rights', 'event_tickets', 'courses', 'courses_admin') as $module) {
	$path = PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
	$code .= is_file($path) ? preg_replace('/^<\?php/', '', str_replace("\r", '', (string) file_get_contents($path))) . "\n" : '';
}

$code .= preg_replace('/^<\?php/', '', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_waiting.php')));
$code = preg_replace('/^\s*require_once.*$/m', '', $code);
// The stand-ins above, and what the merge does for personal data requests.
foreach (array('pg_folder_right_write', 'pg_contact_left_behind', 'pg_audit_request_id', 'pg_credit_points_settings', 'pg_product_preorder_ready', 'pg_order_item_preorder_ready') as $name) {
	$code = str_replace('function ' . $name . '(', 'function unused_' . $name . '(', $code);
}
$code = str_replace(array('mysqli_affected_rows(db::$con)', 'mysqli_fetch_assoc('), array('run_changed()', 'run_fetch('), $code);
function pg_contact_left_behind(array $before, $kept_id = 0) {}
function pg_audit_request_id() { return 'request' . db::$request; }
eval($code);

function day($days) { return date('Y-m-d', strtotime((($days < 0) ? '' : '+') . $days . ' day')); }
function days_left($date) { return in_array((string) $date, array('', '0000-00-00'), true) ? '' : (int) round((strtotime($date . ' 12:00') - strtotime(date('Y-m-d') . ' 12:00')) / 86400); }

// Contact 30 has the account 7: 500 points, folder 20 for 100 more days, a
// membership for 90. Contact 2 has no account and bought at the counter 40
// days ago (order 5): 100 points, 30 days of folder 20, 30 of membership.
function shop(array $set = array())
{
	db::$con = pg_test_sqlite(array('GREATEST' => 'max', 'LEAST' => 'min', 'CONCAT' => function () { return implode('', func_get_args()); }));
	pg_test_sqlite_function(db::$con, 'IF', function ($if, $then, $else) { return $if ? $then : $else; }, 3);
	pg_test_sqlite_function(db::$con, 'GET_LOCK', function ($name, $wait) { return 1; }, 2);
	pg_test_sqlite_function(db::$con, 'RELEASE_LOCK', function ($name) { return 1; }, 1);
	pg_test_sqlite_function(db::$con, 'UNIX_TIMESTAMP', function ($date) { return strtotime($date); }, 1);
	$set += array('joins' => 20, 'stays' => 90, 'type' => 'local', 'user_id' => 1, 'access_from' => null);

	foreach (array(
		'audit_log (id INTEGER PRIMARY KEY, created_at INT, request_id TEXT, source TEXT, user_id INT, username TEXT, ip TEXT, action TEXT, entity_type TEXT, entity_id INT, label TEXT, before_json TEXT, after_json TEXT)',
		'contacts (id INT, email_address TEXT, first_name TEXT, last_name TEXT, company TEXT, member_id TEXT, expiration_date TEXT)',
		'user (user_id INT, user_contact INT, user_reward_points INT)',
		'contacts_contact_groups_xref (contact_id INT, contact_group_id INT)',
		'opt_in (contact_id INT, contact_group_id INT, opt_in INT)',
		'contact_groups (id INT)',
		'orders (id INT, order_number TEXT, status TEXT, type TEXT, user_id INT, contact_id INT, order_date INT, reference_code TEXT, follows_order_id INT DEFAULT 0, follows_kind TEXT DEFAULT \'\')',
		'order_items (id INT, order_id INT, product_id INT, quantity INT, recurring_profile_id TEXT DEFAULT \'\', recurring_profile_enabled TEXT DEFAULT \'0\', access_from TEXT, preorder_date TEXT)',
		'products (id INT, grant_private_access INT, private_folder INT, private_days INT, send_to_page INT DEFAULT 0, membership_renewal INT, reward_points INT, access_when_paid INT DEFAULT 1,
			recurring_profile_disabled_perform_actions INT DEFAULT 0, recurring_profile_disabled_revoke_private_access INT DEFAULT 0, recurring_profile_disabled_expire_membership INT DEFAULT 0)',
		'order_refunds (id INTEGER PRIMARY KEY, order_id INT, amount_cents INT, refund_type TEXT, notes TEXT, created_at TEXT)',
		'order_returns (id INT, order_id INT, refunded_at INT, refund_amount INT, exchange_order_id INT DEFAULT 0)',
		'order_return_items (return_id INT, order_item_id INT, quantity INT)',
		'aclfolder (aclfolder_user INT, aclfolder_folder INT, aclfolder_rights INT, expiration_date TEXT)',
		'gift_cards (id INT, order_id INT, expiration_date TEXT)',
	) as $table) {
		db::$con->exec('CREATE TABLE ' . $table);
	}

	db::$con->exec("INSERT INTO products (id, grant_private_access, private_folder, private_days, membership_renewal, reward_points) VALUES (1, 1, 20, 30, 30, 100)");
	db_q("INSERT INTO contacts VALUES (30, 'ada@example.test', 'Ada', 'Holder', '', 'M-30', ?), (2, 'ada@example.test', 'Ada', 'Holder', '', 'M-2', ?)", array(day($set['stays']), day($set['joins'])));
	db::$con->exec("INSERT INTO user VALUES (1, 0, 0), (7, 30, 500)");
	db_q("INSERT INTO aclfolder VALUES (7, 20, 1, ?)", array(day(100)));
	order(5, 2, $set);
}

function order($id, $contact_id, array $set)
{
	db_q("INSERT INTO orders (id, order_number, status, type, user_id, contact_id, order_date, reference_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
		array($id, '10' . $id, $set['status'] ?? 'complete', $set['type'], $set['user_id'], $contact_id, strtotime(day($set['at'] ?? -40)), 'R' . $id));
	db_q("INSERT INTO order_items (id, order_id, product_id, quantity, access_from) VALUES (?, ?, 1, ?, ?)", array($id * 10, $id, $set['quantity'] ?? 1, $set['access_from'] ?? null));
}

function row($id) { return db_item("SELECT * FROM contacts WHERE id = " . (int) $id) + array('image' => '', 'opt_in' => '1'); }

// The merge itself, some days ago.
function merge($keep_id, array $merged_ids, $days = -10)
{
	db::$request++;
	$keep = row($keep_id);
	$merged = array_map('row', $merged_ids);
	pg_contact_merge_write($keep_id, $merged_ids, pg_contact_merge_columns($keep, $merged, array('id', 'opt_in')) + array('last_name' => 'Holder'));
	db_q("UPDATE audit_log SET created_at = ? WHERE request_id = ?", array(strtotime(day($days)), pg_audit_request_id()));
}

function cancel($id)
{
	$order = db_item("SELECT id, user_id, status, order_number FROM orders WHERE id = " . (int) $id);
	db("UPDATE orders SET status = 'cancelled' WHERE id = " . (int) $id);
	pg_credit_points_order_cancelled($order);
	pg_order_folder_access_cancelled($order);
	pg_order_membership_take_back($id);

	return held();
}

function restore($id)
{
	$order = db_item("SELECT id, user_id, order_number FROM orders WHERE id = " . (int) $id);
	db("UPDATE orders SET status = 'complete' WHERE id = " . (int) $id);
	pg_credit_points_order_restored($order);
	pg_order_folder_access_restored($order);
	pg_order_membership_give_again($id);

	return held();
}

// A return of the line, refunded with money.
function refund($id)
{
	db("INSERT INTO order_returns (id, order_id, refunded_at, refund_amount) VALUES (1, $id, 1, 100)");
	db("INSERT INTO order_return_items VALUES (1, " . ($id * 10) . ", 1)");
	pg_credit_points_lines_refunded($id, array($id * 10 => 1), array('id' => 1, 'amount' => 100));
	pg_order_refund_rights_back($id, array($id * 10 => 1), array('id' => 1, 'amount' => 100));

	return held();
}

// Points, days left of the folder (null for none) and of the membership.
function held()
{
	$folder = db_item('SELECT expiration_date FROM aclfolder WHERE aclfolder_user = 7');

	return array((int) db_value('SELECT user_reward_points FROM user WHERE user_id = 7'), $folder ? days_left($folder['expiration_date']) : null, days_left(db_value('SELECT expiration_date FROM contacts WHERE id = 30')));
}

// What the cancel box reads: folders that change, the membership's action.
function box($id)
{
	$order = db_item("SELECT * FROM orders WHERE id = " . (int) $id);

	return array(count(pg_order_folder_access_back(pg_order_folder_access_lines($id), pg_order_rights_user_id($order), $id)), pg_order_membership_back($id)['action'], pg_order_refund_gave($id));
}

$out = array();

// The staying contact's own membership stays.
shop();
merge(30, array(2));
$out['line'] = json_decode(db_value("SELECT after_json FROM audit_log WHERE action = 'merge'"), true);
$out['box'] = box(5);
$out['cancel'] = cancel(5);
$out['restore'] = restore(5);

shop();
merge(30, array(2));
$out['refund'] = refund(5);

// The joining contact's membership stays: its days are in it.
shop(array('joins' => 120));
merge(30, array(2));
$out['joins_box'] = box(5);
$out['joins_cancel'] = cancel(5);
$out['joins_restore'] = restore(5);

shop(array('joins' => 120));
merge(30, array(2));
$out['joins_refund'] = refund(5);

// A guest's order on the site, and one of the account whose contact was
// another one: its points and folder were given at the sale.
shop(array('type' => 'site', 'user_id' => 0));
merge(30, array(2));
$out['guest'] = array(cancel(5), restore(5));
shop(array('type' => 'site', 'user_id' => 7));
merge(30, array(2));
$out['account'] = cancel(5);

// The account's own sale of today, 30 days of each, cancelled beside one that
// came with the merge and reaches further on paper.
foreach (array('beside' => 20, 'joins_beside' => 120) as $name => $joins) {
	shop(array('joins' => $joins, 'quantity' => 10));
	merge(30, array(2));
	order(6, 30, array('type' => 'local', 'user_id' => 1, 'at' => -1));
	$out[$name] = cancel(6);
}

// A merge of before: its line names no orders. And none in the trail.
shop();
merge(30, array(2));
$line = json_decode(db_value("SELECT after_json FROM audit_log WHERE action = 'merge'"), true);
unset($line['merged_orders']);
db_q("UPDATE audit_log SET after_json = ? WHERE action = 'merge'", array(json_encode($line)));
$out['older'] = cancel(5);
shop();
merge(30, array(2));
db("DELETE FROM audit_log");
$out['no_trail'] = cancel(5);

// A cart at the merge, sold after it: given to the account.
shop(array('status' => 'incomplete'));
merge(30, array(2));
db("UPDATE orders SET status = 'complete'");
$out['cart'] = cancel(5);

// A line that waited for its payment and opened after the merge.
shop(array('access_from' => PG_ACCESS_WAITS_PAYMENT));
merge(30, array(2));
db_q("UPDATE order_items SET access_from = ?", array(day(-5)));
$out['opened_later'] = cancel(5);
shop(array('access_from' => day(-10)));
merge(30, array(2));
$out['opened_that_day'] = cancel(5);

// Through a contact without an account: the days fell away at the first merge,
// though the membership of the second came along.
foreach (array('chain_lost' => 200, 'chain_kept' => 60) as $name => $middle) {
	shop(array('joins' => 120));
	db_q("INSERT INTO contacts VALUES (3, 'ada@example.test', 'Ada', 'Holder', '', 'M-3', ?)", array(day($middle)));
	merge(3, array(2), -20);
	merge(30, array(3));
	$out[$name] = cancel(5);
}

// Three contacts: the membership that stayed is of the one or of the other.
foreach (array('three_own' => 60, 'three_other' => 200) as $name => $other) {
	shop(array('joins' => 120));
	db_q("INSERT INTO contacts VALUES (3, 'ada@example.test', 'Ada', 'Holder', '', 'M-3', ?)", array(day($other)));
	merge(30, array(3, 2));
	$out[$name] = cancel(5);
}

// The sale is the account's own (contact 30) and the membership of the
// contact merged into it runs longer: the days it sold fell away. So did
// those of a sale an earlier merge brought.
foreach (array('own' => 30, 'own_site' => 30, 'brought' => 2) as $name => $contact) {
	shop(array('status' => 'incomplete', 'joins' => 95));
	order(6, $contact, array('type' => ($name === 'own_site') ? 'site' : 'local', 'user_id' => ($name === 'own_site') ? 7 : 1));

	if ($contact !== 30) {
		merge(30, array($contact), -20);
	}

	db_q("INSERT INTO contacts VALUES (4, 'ada@example.test', 'Ada', 'Holder', '', 'M-4', ?)", array(day(200)));
	merge(30, array(4));
	$out['dropped'][$name] = array(box(6)[1], cancel(6)[2], restore(6)[2]);
}

// It counts for nothing beside a later one either, which goes back whole.
shop(array('status' => 'incomplete'));
order(6, 30, array('type' => 'local', 'user_id' => 1, 'quantity' => 20));
db_q("INSERT INTO contacts VALUES (4, 'ada@example.test', 'Ada', 'Holder', '', 'M-4', ?)", array(day(200)));
merge(30, array(4));
order(7, 30, array('type' => 'local', 'user_id' => 1, 'at' => -1));
$out['dropped']['beside'] = cancel(7)[2];

// A sale made after the merge, and a line that opened after it.
shop(array('status' => 'incomplete'));
order(6, 30, array('type' => 'local', 'user_id' => 1, 'at' => -5));
order(7, 30, array('type' => 'local', 'user_id' => 1, 'access_from' => day(-5)));
db_q("INSERT INTO contacts VALUES (4, 'ada@example.test', 'Ada', 'Holder', '', 'M-4', ?)", array(day(200)));
merge(30, array(4));
$out['dropped']['after'] = array(cancel(6)[2], cancel(7)[2]);

// The order stands cancelled at the merge: its restore gives its days to the
// contact that stayed, and a later cancel takes them from it.
foreach (array('moved' => 2, 'own' => 30) as $name => $contact) {
	shop(array('status' => 'incomplete'));
	order(6, $contact, array('type' => 'local', 'user_id' => 1));
	db("UPDATE orders SET status = 'cancelled' WHERE id = 6");

	if ($contact === 30) {
		db_q("UPDATE contacts SET expiration_date = ? WHERE id = 2", array(day(120)));
	}

	merge(30, array(2));
	$out['cancelled_then'][$name] = array(days_left(db_value('SELECT expiration_date FROM contacts WHERE id = 30')), restore(6)[2], cancel(6)[2]);
}

$out['cancelled_then']['line'] = json_decode(db_value("SELECT after_json FROM audit_log WHERE action = 'merge'"), true);

// Whose sales date a course.
shop();
merge(30, array(2));
$sources = pg_course_first_orders_sources('7', true, pg_order_merged_out_sql(array(30), 'user.user_id'));
$out['courses'] = array(
	db_values('SELECT id FROM orders WHERE ' . pg_order_given_orders_sql(7)),
	db_values('SELECT orders.id FROM orders ' . $sources[1]['join'] . ' WHERE ' . $sources[1]['where']),
	db_values('SELECT id FROM orders WHERE ' . pg_order_rights_orders_sql(7)),
);

// A counter sale by what its own line of the trail says: to contact 30, whose
// account 7 was linked to it after the sale, unless the story says else.
function sale($given, array $set = array())
{
	shop(array('status' => 'incomplete'));
	order(6, 30, $set + array('type' => 'local', 'user_id' => 1, 'at' => -10));
	pg_order_rights_given_record(db_item('SELECT * FROM orders WHERE id = 6'), $given);
}

sale(0);
$out['given_line'] = db_item("SELECT action, entity_type, entity_id, label, after_json FROM audit_log");
$out['given_nobody'] = array(box(6), cancel(6), restore(6));
sale(0);
$out['given_nobody_refund'] = refund(6);
sale(7);
$out['given_account'] = array(box(6), cancel(6), restore(6));
sale(7);
$out['given_account_refund'] = refund(6);

// The account of the sale is another one than the contact has now, 7.
function other() { return array((int) db_value('SELECT user_reward_points FROM user WHERE user_id = 8'), days_left(db_value('SELECT expiration_date FROM aclfolder WHERE aclfolder_user = 8'))); }

sale(8);
db('INSERT INTO user VALUES (8, 31, 150)');
db_q('INSERT INTO aclfolder VALUES (8, 20, 1, ?)', array(day(50)));
$out['given_other'] = array(cancel(6), other(), restore(6), other());

// A refund takes them from the account of the sale too.
sale(8);
db('INSERT INTO user VALUES (8, 31, 150)');
db_q('INSERT INTO aclfolder VALUES (8, 20, 1, ?)', array(day(50)));
$out['given_other_refund'] = array(refund(6), other());

// That account is deleted before the restore.
sale(8);
db('INSERT INTO user VALUES (8, 31, 150)');
db_q('INSERT INTO aclfolder VALUES (8, 20, 1, ?)', array(day(50)));
cancel(6);
db('DELETE FROM user WHERE user_id = 8');
db('DELETE FROM aclfolder WHERE aclfolder_user = 8');
restore(6);
$out['given_deleted'] = (int) db_value('SELECT COUNT(*) FROM aclfolder WHERE aclfolder_user = 8');

// The line waited and opened once the contact had its account: the points
// were of the sale, the folder is of that day. Without that line, as before.
foreach (array('given_opened' => true, 'given_opened_unsaid' => false) as $name => $said) {
	sale(0, array('access_from' => day(-5)));

	if ($said) {
		pg_order_rights_given_record(db_item('SELECT * FROM orders WHERE id = 6'), 7, array(60));
	}

	$out[$name] = cancel(6);
}

// Opened by the payment itself.
sale(0, array('access_from' => PG_ACCESS_WAITS_PAYMENT));
$out['given_paid'] = pg_order_paid_access_folder_lines(array(
	array('order_item_id' => '60', 'grant_private_access' => '1', 'preorder_waits' => '0'),
	array('order_item_id' => '61', 'grant_private_access' => '1', 'preorder_waits' => '1'),
	array('order_item_id' => '62', 'grant_private_access' => '0', 'preorder_waits' => '0')));

// The sale gave nobody anything and holds nothing open for another order.
sale(0, array('quantity' => 10));
order(9, 0, array('type' => 'site', 'user_id' => 7, 'at' => -1));
$sources = pg_course_first_orders_sources('7', true, pg_order_merged_out_sql(array(30), 'user.user_id'));
$out['given_courses'] = array(
	db_values('SELECT id FROM orders WHERE ' . pg_order_given_orders_sql(7)),
	db_values('SELECT orders.id FROM orders ' . $sources[1]['join'] . ' WHERE ' . $sources[1]['where'] . " AND status = 'complete'"),
);
$out['given_beside'] = cancel(9);

// A merge after the sale: whom the sale names comes first.
foreach (array('given_merged' => 0, 'given_merged_account' => 7) as $name => $account) {
	shop();
	pg_order_rights_given_record(db_item('SELECT * FROM orders WHERE id = 5'), $account);
	merge(30, array(2));
	$out[$name] = array(cancel(5), restore(5));
}

// The office's card (contact 2, M103) and the member's renewal under a second
// contact (40), which sold the 30 days that are taken back. Which of them is
// kept changes nothing of the end date and the number.
function card($story)
{
	$site = ($story === 'renewal_kept_site');
	shop(array('status' => 'incomplete'));
	db("DELETE FROM contacts");
	db_q("INSERT INTO contacts VALUES (2, 'ada@example.test', 'Ada', 'Holder', '', 'M103', ?), (40, 'ada@example.test', 'Ada', 'Holder', '', 'R6', ?)", array(day(-20), day(365)));
	$site && db("INSERT INTO user VALUES (8, 40, 0)");
	order(6, ($story === 'old_order') ? 2 : 40, array('type' => $site ? 'site' : 'local', 'user_id' => $site ? 8 : 1));

	if ($story === 'three') {
		db_q("INSERT INTO contacts VALUES (35, 'ada@example.test', 'Ada', 'Holder', '', 'M-35', ?)", array(day(100)));
	}

	$keep = in_array($story, array('renewal_kept', 'renewal_kept_site', 'old_order'), true) ? 40 : (($story === 'three') ? 35 : 2);
	merge($keep, array_values(array_diff(($story === 'three') ? array(40, 2, 35) : array(2, 40), array($keep))));

	return $keep;
}

function member($id)
{
	$row = db_item("SELECT member_id, expiration_date FROM contacts WHERE id = " . (int) $id);

	return array(days_left($row['expiration_date']), $row['member_id']);
}

foreach (array('card_kept', 'renewal_kept', 'renewal_kept_site', 'three', 'old_order') as $story) {
	$keep = card($story);
	$told = array(box(6)[1], member($keep));
	cancel(6);
	$told[] = member($keep);
	restore(6);
	$told[] = member($keep);
	$keep = card($story);
	refund(6);
	$told[] = member($keep);
	$out['card'][$story] = $told;
}

// Contact 7 took M103 from contact 3 in an earlier merge.
function numbered(array $numbers)
{
	shop();
	db("DELETE FROM contacts");

	foreach ($numbers as $id => $number) {
		db_q("INSERT INTO contacts VALUES (?, 'ada@example.test', 'Ada', 'Holder', '', ?, ?)", array($id, $number, day(100 - $id)));
	}
}

numbered(array(3 => 'M103', 7 => 'NEW'));
merge(7, array(3), -20);
$out['number_from'] = array('brought' => pg_contact_merge_number_from(7, 'm103'));
db_q("INSERT INTO contacts VALUES (9, 'ada@example.test', 'Ada', 'Holder', '', 'LATER', ?), (5, 'ada@example.test', 'Ada', 'Holder', '', 'FIVE', ?)", array(day(5), day(300)));
$told = pg_contact_merge_numbers_from(array(array('keep' => row(7), 'merged' => array(row(5)))));
$groups = array($told[0]['keep']['number_from'] ?? null, $told[0]['merged'][0]['number_from'] ?? null);
merge(9, array(7), -10);
$out['number_from']['twice'] = pg_contact_merge_number_from(9, 'm103');
// The contact's own number stayed at its merge.
numbered(array(8 => 'M8', 7 => 'NEW'));
merge(7, array(8), -20);
$out['number_from']['own'] = pg_contact_merge_number_from(7, 'new');
$out['number_from']['typed_since'] = pg_contact_merge_number_from(7, 'typed');
// It had none: the number is as old as the newer contact it came from.
numbered(array(9 => 'M9', 7 => ''));
merge(7, array(9), -20);
$out['number_from']['newer'] = pg_contact_merge_number_from(7, 'm9');
db('DELETE FROM audit_log');
$out['number_from']['no_trail'] = pg_contact_merge_number_from(7, 'm9');
$out['number_from']['groups'] = $groups;
$told = pg_contact_merge_numbers_from(array(array('keep' => row(7), 'merged' => array(array('id' => '5', 'member_id' => '')))));
$out['number_from']['one_number'] = $told[0]['keep']['number_from'] ?? null;

echo '@@RESULT@@' . json_encode($out);
