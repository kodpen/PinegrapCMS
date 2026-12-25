<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real opening of what an order kept back until its payment
 * (includes/fn/order_access_paid.php, with the completion's own steps for the
 * folder and the membership) over an SQLite database held in memory, for a
 * shop in New York. Prints what each story leaves as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_access_paid_test.php runs it as a process of
 * its own. The modules are read into a namespace where the stand-ins below
 * take the place of the database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOrderAccessPaid;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('America/New_York');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('ECOMMERCE_PRIVATE_FOLDER_ID', 90);
define('MEMBERSHIP_CONTACT_GROUP_ID', 5);

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $erp_depth = 0;
	public static $transactions = array();
	public static $missing = array();
	public static $notified = array();
	public static $groups = array();
}

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($value) { return is_array($value) ? $value['string'] : $value; }
function pg_log_lang($value) { return lang($value); }
function pg_tr_data_text($text) { return $text; }
function log_activity($text) {}
function output_error($text) { throw new \Exception($text); }
function pg_audit_fetch() { return array(); }
function pg_audit_fetch_by() { return array(); }
function pg_audit_site_record() {}
function pg_audit_site_record_many() {}
function pg_audience_door_join($contact_id, $group_id) { db::$groups[] = array((int) $contact_id, (int) $group_id); }
function pg_order_log_number($order) { return (string) $order['order_number']; }
function pg_order_access_notify($order_id, $number) { db::$notified[] = (int) $order_id; }
function pg_order_receipt_audience() { return 'screen'; }
function erp_tx_depth() { return db::$erp_depth; }
function mysqli_begin_transaction($con) { db::$transactions[] = 'begin'; }
function mysqli_commit($con) { db::$transactions[] = 'commit'; }
function mysqli_rollback($con) { db::$transactions[] = 'rollback'; }
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_fetch_assoc($statement) { return $statement->fetch(\PDO::FETCH_ASSOC) ?: null; }

function pg_schema_has($table, $column = '')
{
	return !in_array($table . '.' . $column, db::$missing, true) && !in_array($table, array('order_item_components'), true);
}

function pg_credit_points_order_refunded($order_id)
{
	$returned = array();

	foreach (db_items("SELECT * FROM returned WHERE order_id = '" . (int) $order_id . "'") as $row) {
		$returned[(int) $row['order_item_id']] = (int) $row['quantity'];
	}

	return array('returned' => $returned, 'notes' => array());
}

function db_q($sql, array $params = array())
{
	// The claim joins its order, which SQLite writes as a subquery, and <=>
	// is its IS.
	$sql = preg_replace(
		'/UPDATE order_items\s+INNER JOIN orders ON orders\.id = order_items\.order_id\s+SET order_items\.(.*?)WHERE (.*)AND (\(orders\.status IN \(.*?\)\))/s',
		'UPDATE order_items SET $1WHERE $2AND EXISTS (SELECT 1 FROM orders WHERE orders.id = order_items.order_id AND $3)', $sql);
	$statement = db::$con->prepare(str_replace('<=>', 'IS', $sql));
	$statement->execute(array_map('strval', $params));
	db::$changed = $statement->rowCount();

	return $statement;
}

function db($sql) { return db_q($sql); }
function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return mysqli_fetch_assoc(db_q($sql)); }
function db_values($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function pg_stock_web_sql($table = 'products', $asker = 'visitor') { return $table . '.inventory_quantity'; }
function db_value($sql) { $value = db_q($sql)->fetchColumn(); return ($value === false) ? '' : $value; }

// The modules ask function_exists(), which names the global ones.
eval('function pg_schema_has($table, $column = "") { return PgOrderAccessPaid\\pg_schema_has($table, $column); }
	function erp_tx_depth() { return PgOrderAccessPaid\\erp_tx_depth(); }');

function source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

foreach (array('preorder', 'preorder_access', 'order_access_paid', 'order_membership_back', 'order_completion') as $module) {
	eval('namespace PgOrderAccessPaid; ' . preg_replace(array('/^<\?php/', '/^\s*require_once.*$/m'), '', source('includes/fn/' . $module . '.php')));
}

foreach (array('pg_order_item_active_sql', 'pg_order_payment_settled_sql', 'pg_order_gift_card_short_ready', 'pg_order_gift_card_short_none_sql') as $name) {
	if (!preg_match('/^function ' . $name . '\(.*?^\}/ms', source('includes/fn/ecommerce.php'), $found)) {
		throw new \Exception('Not found: ' . $name);
	}

	eval('namespace PgOrderAccessPaid; ' . $found[0]);
}

preg_match('/^function pg_order_access_folder_and_above\(.*?^\}/ms', source('includes/fn/order_access_account.php'), $found);
eval('namespace PgOrderAccessPaid; ' . $found[0]);

// Buyer 7 (contact 70), a shop with one folder product, one membership and
// one that sells both; $products and $order change them for a story.
function shop(array $order = array(), array $lines = array(1), array $products = array())
{
	db::$con = new \PDO('sqlite::memory:');
	db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	db::$erp_depth = 0;
	db::$transactions = db::$missing = db::$notified = db::$groups = array();

	$insert = function ($table, array $row) {
		db_q('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
	};

	foreach (array(
		'orders (id INT, user_id INT, contact_id INT, type TEXT, status TEXT, total INT, paid_at INT, gift_card_short INT, erp_invoice_id INT, order_number TEXT, reference_code TEXT, order_date INT)',
		'order_items (id INT, order_id INT, product_id INT, quantity INT, access_from TEXT, preorder_date TEXT, saved_for_later INT DEFAULT 0, recurring_profile_id TEXT DEFAULT \'\', recurring_profile_enabled INT DEFAULT 0)',
		'products (id INT, short_description TEXT, access_when_paid INT DEFAULT 1, membership_renewal INT DEFAULT 0, grant_private_access INT DEFAULT 0, private_folder INT DEFAULT 0, private_days INT DEFAULT 0, send_to_page INT DEFAULT 0, preorder INT DEFAULT 0, preorder_date TEXT, inventory INT DEFAULT 0, inventory_quantity INT DEFAULT 0, recurring_profile_disabled_perform_actions INT DEFAULT 0, recurring_profile_disabled_expire_membership INT DEFAULT 0, recurring_profile_disabled_revoke_private_access INT DEFAULT 0)',
		'erp_invoices (id INT, doc_type TEXT, status TEXT)',
		'returned (order_id INT, order_item_id INT, quantity INT)',
		'aclfolder (aclfolder_user INT, aclfolder_folder INT, aclfolder_rights INT, expiration_date TEXT)',
		'folder (folder_id INT, folder_parent INT)',
		'user (user_id INT, user_contact INT, user_home INT DEFAULT 0)',
		'contacts (id INT, member_id TEXT, expiration_date TEXT)',
	) as $table) {
		db::$con->exec('CREATE TABLE ' . $table);
	}

	// The store's own private folder (90) holds the folder of product 3.
	foreach (array(1 => 0, 90 => 1, 3 => 1, 4 => 90) as $id => $parent) {
		$insert('folder', array('folder_id' => $id, 'folder_parent' => $parent));
	}

	$insert('user', array('user_id' => 7, 'user_contact' => 70));
	$insert('contacts', array('id' => 70, 'member_id' => '', 'expiration_date' => '0000-00-00'));

	foreach (array(
		1 => array('short_description' => 'Course', 'grant_private_access' => 1, 'private_folder' => 3, 'private_days' => 30, 'send_to_page' => 44),
		2 => array('short_description' => 'Club', 'membership_renewal' => 365),
		3 => array('short_description' => 'Both', 'membership_renewal' => 365, 'grant_private_access' => 1, 'private_folder' => 4),
	) as $id => $product) {
		$insert('products', array('id' => $id) + (array) ($products[$id] ?? array()) + $product);
	}

	$insert('orders', $order + array('id' => 1, 'user_id' => 7, 'contact_id' => 70, 'type' => '', 'status' => 'complete', 'total' => 5000,
		'paid_at' => 0, 'gift_card_short' => 0, 'erp_invoice_id' => 0, 'order_number' => '1042', 'reference_code' => 'REF1042', 'order_date' => time() - 9 * 86400));

	foreach ($lines as $index => $line) {
		$line = is_array($line) ? $line : array('product_id' => $line);
		$line += array('id' => $index + 1, 'order_id' => 1, 'quantity' => 1);
		$insert('order_items', $line);
		$product = db_item("SELECT * FROM products WHERE id = '" . $line['product_id'] . "'");
		pg_order_paid_access_line_hold(array('order_item_id' => $line['id']) + $product, true);
	}
}

function pay($paid_at = null)
{
	db_q("UPDATE orders SET paid_at = ?", array($paid_at ?? time()));

	return pg_order_paid_access_open(1);
}

function left()
{
	$folders = array();

	foreach (db_items('SELECT * FROM aclfolder') as $row) {
		$folders[(int) $row['aclfolder_folder']] = $row['expiration_date'];
	}

	ksort($folders);
	$contact = db_item('SELECT * FROM contacts WHERE id = 70');

	return array(
		'folders' => $folders,
		'home'    => (int) db_value('SELECT user_home FROM user WHERE user_id = 7'),
		'member'  => (string) $contact['member_id'],
		'until'   => (string) $contact['expiration_date'],
		'from'    => db_values('SELECT access_from FROM order_items ORDER BY id'),
	);
}

$result = array('today' => date('Y-m-d'), 'plus30' => date('Y-m-d', strtotime('+30 day')), 'plus60' => date('Y-m-d', strtotime('+60 day')),
	'plus365' => date('Y-m-d', strtotime('+365 day')));

// A bank transfer: waits, then opens once however often it is paid.
shop(array(), array(1, 2));
$result['transfer'] = array('asked early' => pg_order_paid_access_open(1), 'waiting' => left(), 'rows' => pg_order_paid_access_bought_rows(7),
	'receipt' => pg_order_paid_access_receipt_messages(1));
$result['transfer'] += array('paid' => pay(), 'open' => left(), 'transactions' => db::$transactions, 'groups' => db::$groups,
	'again' => pay(), 'still' => left(), 'receipt after' => pg_order_paid_access_receipt_messages(1), 'rows after' => pg_order_paid_access_bought_rows(7));

// Taken back and paid again: not the opening's business.
db_q('UPDATE orders SET paid_at = 0');
$result['transfer'] += array('taken back' => pg_order_paid_access_open(1), 'paid again' => pay(), 'after both' => left());

shop(array('status' => 'cancelled'));
$result['cancelled'] = array(pay(), left(), pg_order_paid_access_receipt_messages(1));

shop(array('gift_card_short' => 700));
$result['gift card short'] = array(pay(), left());
db_q('UPDATE orders SET gift_card_short = 0');
$result['gift card made up'] = array(pg_order_paid_access_open(1), left());

// A pre-order: paid first it goes on waiting for its day, without a mark.
$day = date('Y-m-d', strtotime('+21 day'));
$coming = array('preorder' => 1, 'preorder_date' => $day);
shop(array(), array(array('product_id' => 3, 'preorder_date' => $day)), array(3 => $coming));
$result['pre-order paid first'] = array(pay(), left());
// Its day comes first, the payment later.
shop(array(), array(array('product_id' => 1, 'preorder_date' => date('Y-m-d', strtotime('-2 day')))),
	array(1 => array('preorder' => 1, 'preorder_date' => date('Y-m-d', strtotime('-2 day')))));
$result['pre-order day first'] = array(left(), pay(), left());

shop(array(), array(array('product_id' => 1, 'quantity' => 3)));
db_q('INSERT INTO returned VALUES (1, 1, 1)');
$result['one returned'] = array(pay(), left());
shop(array(), array(1));
db_q('INSERT INTO returned VALUES (1, 1, 1)');
$result['all returned'] = array(pg_order_paid_access_receipt_messages(1), pay(), left());

// A counter sale left to collect: the invoice says it, and the days go to the
// buyer's account, not the operator's.
shop(array('type' => 'local', 'user_id' => 99, 'erp_invoice_id' => 12), array(1));
db_q("INSERT INTO erp_invoices VALUES (12, 'invoice', 'open')");
$result['counter sale owed'] = array(pg_order_paid_access_open(1), left());
db_q("UPDATE erp_invoices SET status = 'paid'");
db::$erp_depth = 1;
$result['counter sale collected'] = array(pg_order_paid_access_open(1), left(), db::$transactions);

shop(array('user_id' => 0), array(1));
$result['guest'] = array(pay(), left(), db::$notified);

shop(array('total' => 0), array(1));
$result['nothing to pay'] = array(pg_order_paid_access_open(1), left());

// Which lines are held at all.
$hold = function (array $changes, $unpaid = true) {
	shop(array(), array());
	db_q("INSERT INTO order_items (id, order_id, product_id, quantity) VALUES (1, 1, 1, 1)");
	$product = db_item('SELECT * FROM products WHERE id = 1');

	return array(pg_order_paid_access_line_hold($changes + array('order_item_id' => 1) + $product, $unpaid), left()['from'][0]);
};
$result['held'] = array(
	'unpaid'   => $hold(array()),
	'paid'     => $hold(array(), false),
	'off'      => $hold(array('access_when_paid' => '0')),
	'no access' => $hold(array('grant_private_access' => '0')),
);

// The store's own private folder.
shop(array(), array(3));
$result['store folder'] = array(
	'holds the folder sold' => pg_order_paid_access_store_folder_waits(db_items('SELECT * FROM products WHERE id = 3')),
	'stands beside it'      => pg_order_paid_access_store_folder_waits(db_items('SELECT * FROM products WHERE id = 1')),
	'days only'             => pg_order_paid_access_store_folder_waits(db_items('SELECT * FROM products WHERE id = 2')),
	'nothing waits'         => pg_order_paid_access_store_folder_waits(array()),
	'itself sold'           => pg_order_paid_access_store_folder_waits(array(array('grant_private_access' => 1, 'private_folder' => 90))),
	'given at the payment'  => array(pay(), array_keys(left()['folders'])),
);

// The readers of the day: one line that waits for the payment, one sold on
// pre-order that waits for its day, one that is open.
shop(array(), array(1, array('product_id' => 3, 'preorder_date' => '2026-01-01'), 1));
db_q('UPDATE order_items SET access_from = NULL WHERE id = 3');
$result['readers'] = array(
	'open'       => db_values('SELECT id FROM order_items WHERE (1 = 1)' . pg_preorder_access_open_sql() . ' ORDER BY id'),
	'fields'     => array_map(function ($line) {
		return array((int) $line['access_waits'], pg_preorder_access_from($line, array('status' => 'complete', 'order_date' => time())));
	}, db_items('SELECT order_items.id' . pg_preorder_access_select_sql() . ' FROM order_items INNER JOIN products ON products.id = order_items.product_id ORDER BY order_items.id')),
	'visit'      => array(pg_preorder_visit_open('(orders.id = 1)', pg_preorder_today()), left()['from']),
	'day'        => pg_preorder_access_at_sql(),
);

shop(array(), array());
db::$missing = array('products.access_when_paid');
db_q("INSERT INTO order_items (id, order_id, product_id, quantity) VALUES (1, 1, 1, 1)");
$result['before the upgrade'] = array(pg_order_paid_access_line_hold(array('order_item_id' => 1, 'access_when_paid' => 1, 'membership_renewal' => 5), true), pg_order_paid_access_open(1), pg_order_paid_access_open_sql());

echo '@@RESULT@@' . json_encode($result);
