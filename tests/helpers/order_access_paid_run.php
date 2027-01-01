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
require_once(__DIR__ . '/sqlite.php');
require_once(__DIR__ . '/contact_since_none.php');
define('ECOMMERCE_PRIVATE_FOLDER_ID', 90);
define('MEMBERSHIP_CONTACT_GROUP_ID', 5);
define('ECOMMERCE_GIFT_CARD_VALIDITY_DAYS', 100);
define('ORGANIZATION_NAME', 'Hudson Goods');
define('EMAIL_ADDRESS', 'shop@example.com');
define('BASE_CURRENCY_SYMBOL', '$');

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $erp_depth = 0;
	public static $transactions = array();
	public static $missing = array();
	public static $notified = array();
	public static $groups = array();
	public static $audience = 'screen';
	public static $log = array();
	public static $spoken = array();
	public static $bell = array();
	public static $sign_in = false;
	public static $ended = array();
}

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($value) { return is_array($value) ? $value['string'] : $value; }
function pg_log_lang($value) { return lang($value); }
function pg_tr_data_text($text) { return $text; }
function log_activity($text, $user = '') { db::$log[] = $text; }
function output_error($text) { throw new \Exception($text); }
function pg_audit_fetch() { return array(); }
function pg_audit_fetch_by() { return array(); }
function pg_audit_site_record() {}
function pg_audit_site_record_many() {}
function pg_audience_door_join($contact_id, $group_id)
{
	$row = array((int) $contact_id, (int) $group_id);

	if (($row[0] > 0) && ($row[1] > 0) && !in_array($row, db::$groups, true)) {
		db::$groups[] = $row;
	}
}
function pg_order_log_number($order) { return (string) $order['order_number']; }
function pg_order_access_notify($order_id, $number) { db::$notified[] = (int) $order_id; }
function create_notification($row) { db::$bell[] = array($row['action'], $row['title'], $row['order_id']); return 1; }
// No folder here was a deleted note's or conversation's.
function pg_folders_right_refused_ids() { return array(); }
function pg_order_receipt_audience() { return db::$audience; }
function escape($value) { return e($value); }
function generate_gift_card_code() { static $next = 0; return 'CARD' . (++$next); }
function output_gift_card_code($code) { return $code; }
function pg_gift_card_log_code($code) { return $code; }
function pg_order_card_rate_for($order_id) { return null; }
function pg_order_card_to_base($price, $rate, $step) { return null; }
function pg_shop_money_step() { return 1; }
function pg_number_separators() { return array('decimal' => '.'); }
function pg_format_number($value, $decimals) { return number_format($value, $decimals, '.', ''); }
function pg_format_money($value, $symbol) { return h($symbol) . number_format($value, 2); }
function pg_return_date($day) { return (((string) $day === '') || ($day === '0000-00-00')) ? '' : $day; }
function pg_return_add_days($day, $days) { return date('Y-m-d', strtotime($day . ' +' . $days . ' day')); }
function pg_order_mail_lang(array $order, callable $build) { db::$spoken[] = $order['legal_acceptance']; return $build(); }
function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }

function replace_variables(array $properties)
{
	foreach ($properties['fields'] as $field) {
		$properties['content'] = str_replace('^^' . $field['name'] . '^^', (string) $field['data'], $properties['content']);
	}

	return $properties['content'];
}
function erp_tx_depth() { return db::$erp_depth; }
function mysqli_begin_transaction($con) { db::$transactions[] = 'begin'; }
function mysqli_commit($con) { db::$transactions[] = 'commit'; }
function mysqli_rollback($con) { db::$transactions[] = 'rollback'; }
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_fetch_assoc($statement) { return $statement->fetch(\PDO::FETCH_ASSOC) ?: null; }

// No line here had a unit refunded before it came (tests/preorder_address_left_test.php).
function pg_order_line_has_rest_sql() { return ''; }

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
	$statement = db::$con->prepare(str_replace(array('<=>', 'FOR UPDATE', 'UNIX_TIMESTAMP()'), array('IS', '', (string) time()), $sql));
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

// The lines whose subscription ended, by the story.
function pg_subscription_folder_access_ended_lines(array $lines, $order_id = 0) { return array_intersect_key(db::$ended, array_flip(array_column($lines, 'order_item_id'))); }
function pg_subscription_folder_access_line_ends(array $lines, $order_id = 0) { return array_fill_keys(array_keys(pg_subscription_folder_access_ended_lines($lines, $order_id)), ''); }
function pg_subscription_folder_access_running_lines(array $lines, $order_id = 0) { return $lines; }

// The line of the trail has stories of its own (order_cancel_merged_contact_run.php).
function pg_order_rights_given_record(array $order, $user_id, $items = null) { return false; }

// The modules ask function_exists(), which names the global ones.
eval('function pg_schema_has($table, $column = "") { return PgOrderAccessPaid\\pg_schema_has($table, $column); }
	function erp_tx_depth() { return PgOrderAccessPaid\\erp_tx_depth(); }
	function pg_mcp_caller_money_closed() { return PgOrderAccessPaid\\db::$sign_in; }');

function source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

foreach (array('order_line_title', 'preorder', 'preorder_access', 'order_gift_cards_paid', 'order_access_paid', 'order_membership_back', 'folder_right_write', 'order_completion') as $module) {
	eval('namespace PgOrderAccessPaid; ' . preg_replace(array('/^<\?php/', '/^\s*require_once.*$/m'), '', source('includes/fn/' . $module . '.php')));
}

require_once(__DIR__ . '/function_text.php');
\pg_test_functions_define(array(
	'includes/fn/ecommerce.php' => array('pg_order_item_active_sql', 'pg_order_payment_settled_sql', 'pg_order_gift_card_short_ready', 'pg_order_gift_card_short_none_sql'),
	'includes/fn/order_access_account.php' => array('pg_order_access_folder_and_above'),
), 'PgOrderAccessPaid');

// Buyer 7 (contact 70), a shop with one folder product, one membership and
// one that sells both; $products and $order change them for a story.
function shop(array $order = array(), array $lines = array(1), array $products = array(), $unpaid = true)
{
	db::$con = \pg_test_sqlite();
	db::$erp_depth = 0;
	db::$transactions = db::$missing = db::$notified = db::$groups = db::$log = db::$spoken = db::$bell = array();
	db::$audience = 'screen';

	$insert = function ($table, array $row) {
		db_q('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
	};

	foreach (array(
		'orders (id INT, user_id INT, contact_id INT, type TEXT, status TEXT, total INT, paid_at INT, gift_card_short INT, erp_invoice_id INT, order_number TEXT, reference_code TEXT, order_date INT, legal_acceptance TEXT, refund_status TEXT DEFAULT \'\')',
		'order_items (id INT, order_id INT, product_id INT, quantity INT, price INT DEFAULT 0, access_from TEXT, preorder_date TEXT, stock_taken INT, stock_returned INT, saved_for_later INT DEFAULT 0, product_title TEXT DEFAULT \'\', recurring_profile_id TEXT DEFAULT \'\', recurring_profile_enabled INT DEFAULT 0)',
		'products (id INT, short_description TEXT, access_when_paid INT DEFAULT 1, gift_card INT DEFAULT 0, gift_card_email_subject TEXT, gift_card_email_format TEXT, gift_card_email_body TEXT, gift_card_email_page_id INT DEFAULT 0, membership_renewal INT DEFAULT 0, grant_private_access INT DEFAULT 0, private_folder INT DEFAULT 0, private_days INT DEFAULT 0, send_to_page INT DEFAULT 0, preorder INT DEFAULT 0, preorder_date TEXT, inventory INT DEFAULT 0, inventory_quantity INT DEFAULT 0, recurring_profile_disabled_perform_actions INT DEFAULT 0, recurring_profile_disabled_expire_membership INT DEFAULT 0, recurring_profile_disabled_revoke_private_access INT DEFAULT 0)',
		'erp_invoices (id INT, doc_type TEXT, status TEXT)',
		'returned (order_id INT, order_item_id INT, quantity INT)',
		'order_item_gift_cards (id INT, order_item_id INT, quantity_number INT, from_name TEXT, recipient_email_address TEXT, message TEXT, delivery_date TEXT)',
		'gift_cards (code TEXT, amount INT, balance INT, expiration_date TEXT, order_id INT, order_item_id INT, quantity_number INT, from_name TEXT, recipient_email_address TEXT, message TEXT, delivery_date TEXT, created_user_id INT, created_timestamp INT, last_modified_user_id INT, last_modified_timestamp INT, email_campaign_id INT)',
		'email_campaigns (id INTEGER PRIMARY KEY, type TEXT, action TEXT, from_name TEXT, from_email_address TEXT, subject TEXT, format TEXT, body TEXT, page_id INT, start_time TEXT, status TEXT, purpose TEXT, created_timestamp INT, last_modified_timestamp INT)',
		'email_recipients (email_campaign_id INT, type TEXT, email_address TEXT)',
		'aclfolder (aclfolder_user INT, aclfolder_folder INT, aclfolder_rights INT, expiration_date TEXT)',
		'folder (folder_id INT, folder_parent INT)',
		'user (user_id INT, user_contact INT, user_home INT DEFAULT 0)',
		'contacts (id INT, member_id TEXT, expiration_date TEXT)',
	) as $table) {
		db::$con->exec('CREATE TABLE ' . $table);
	}

	db::$con->exec('ALTER TABLE products ADD COLUMN contact_group_id INT DEFAULT 0');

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
		5 => array('short_description' => 'Gift card', 'gift_card' => 1, 'gift_card_email_subject' => 'A gift: ^^amount^^', 'gift_card_email_format' => 'plain_text', 'gift_card_email_body' => 'Code ^^code^^'),
		6 => array('short_description' => 'Card and course', 'access_when_paid' => 0, 'grant_private_access' => 1, 'private_folder' => 3, 'private_days' => 30, 'gift_card' => 1, 'gift_card_email_subject' => 'A gift', 'gift_card_email_format' => 'plain_text', 'gift_card_email_body' => 'Code ^^code^^'),
	) as $id => $product) {
		$insert('products', array('id' => $id) + (array) ($products[$id] ?? array()) + $product);
	}

	$insert('orders', $order + array('id' => 1, 'user_id' => 7, 'contact_id' => 70, 'type' => '', 'status' => 'complete', 'total' => 5000,
		'paid_at' => 0, 'gift_card_short' => 0, 'erp_invoice_id' => 0, 'order_number' => '1042', 'reference_code' => 'REF1042', 'order_date' => time() - 9 * 86400));

	foreach ($lines as $index => $line) {
		$line = is_array($line) ? $line : array('product_id' => $line);
		$line += array('id' => $index + 1, 'order_id' => 1, 'quantity' => 1);
		$days = (array) ($line['days'] ?? array());
		unset($line['days']);
		$insert('order_items', $line);
		$product = db_item("SELECT * FROM products WHERE id = '" . $line['product_id'] . "'");

		for ($unit = 1; $product['gift_card'] && ($unit <= $line['quantity']); $unit++) {
			$insert('order_item_gift_cards', array('id' => $line['id'] * 10 + $unit, 'order_item_id' => $line['id'], 'quantity_number' => $unit,
				'from_name' => 'Ann', 'recipient_email_address' => 'friend' . $unit . '@example.com', 'message' => '', 'delivery_date' => $days[$unit - 1] ?? '0000-00-00'));
		}

		// As pg_order_complete_lines() does.
		$product = array('order_item_id' => $line['id'], 'quantity' => $line['quantity'], 'price' => $line['price'] ?? 0) + $product;
		$product['gift_card_waits'] = pg_order_paid_access_line_hold($product, $unpaid);
		pg_order_complete_line_gift_cards($product, 1, 7, 'UNKNOWN');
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

// The cards made and the e-mails that carry them.
function cards()
{
	return db_items(
		"SELECT gift_cards.quantity_number AS unit, gift_cards.balance, gift_cards.delivery_date AS day, gift_cards.expiration_date AS until,
			email_campaigns.subject, email_campaigns.start_time AS start, email_recipients.email_address AS mail_to, gift_cards.order_item_id AS line
		FROM gift_cards
		LEFT JOIN email_campaigns ON email_campaigns.id = gift_cards.email_campaign_id
		LEFT JOIN email_recipients ON email_recipients.email_campaign_id = email_campaigns.id
		ORDER BY gift_cards.order_item_id, gift_cards.quantity_number");
}

// The contacts put into a group, over the order's completion and its payment;
// the group's own door writes a member once.
function group_sale(array $order, array $lines, array $products, $unpaid = true)
{
	shop($order, $lines, $products, $unpaid);
	db_q('UPDATE order_items SET access_from = NULL');
	$sold = db_items('SELECT order_items.id AS order_item_id, order_items.quantity, order_items.price, products.* FROM order_items INNER JOIN products ON products.id = order_items.product_id ORDER BY order_items.id');
	$groups = array();

	// As pg_order_complete_lines() does.
	foreach ($sold as $line) {
		if (!pg_order_paid_access_line_hold($line, $unpaid) || !pg_order_paid_access_group_waits($line)) {
			$groups[] = (int) $line['contact_group_id'];
		}
	}

	pg_order_complete_contact_groups(70, array_unique($groups));

	return db::$groups;
}

function mails() { return (int) db_value('SELECT COUNT(*) FROM email_recipients'); }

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

// A subscription that ended before the payment, or before the pre-order's day.
shop();
db::$ended = array(1 => true);
$result['subscription ended'] = array(pay(), left());
shop(array(), array(array('product_id' => 1, 'preorder_date' => date('Y-m-d', strtotime('-1 day')))), array(1 => array('access_when_paid' => 0)), false);
$result['subscription ended before the day'] = array(pg_preorder_order_open(1, date('Y-m-d')), left());
db::$ended = array();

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

// A product's contact group (12), alone or beside what else it sells.
$group = array(1 => array('grant_private_access' => 0, 'contact_group_id' => 12), 2 => array('contact_group_id' => 12), 6 => array('contact_group_id' => 12));
$off = array(1 => array('access_when_paid' => 0) + $group[1]);
$result['group'] = array('placed' => group_sale(array(), array(array('product_id' => 1, 'quantity' => 2), 1), $group), 'asked early' => pg_order_paid_access_open(1),
	'unsaid' => array(pg_order_paid_access_receipt_messages(1), pg_order_paid_access_bought_rows(7), pg_order_paid_access_waiting_lines(1)),
	'paid' => array(pay(), db::$groups));
$result['group']['twice'] = array(pay(), db::$groups);
$result['group']['paid at once'] = array(group_sale(array('paid_at' => 5), array(1), $group, false), pg_order_paid_access_open(1), db::$groups);
$result['group']['nothing to pay'] = array(group_sale(array('total' => 0), array(1), $group, false), pg_order_paid_access_open(1), db::$groups);
$result['group']['off'] = array(group_sale(array(), array(1), $off), left()['from'], pay(), db::$groups);
$result['group']['with membership'] = array(group_sale(array(), array(2), $group), pay(), db::$groups);
$result['group']['card, off'] = array(group_sale(array(), array(6), $group), left()['from']);
$result['group']['turned off meanwhile'] = array(group_sale(array(), array(1), $group));
db_q('UPDATE products SET access_when_paid = 0');
array_push($result['group']['turned off meanwhile'], pay(), db::$groups);
$result['group']['counter sale'] = array(group_sale(array('type' => 'local', 'user_id' => 99, 'erp_invoice_id' => 12), array(1), $group));
db_q("INSERT INTO erp_invoices VALUES (12, 'invoice', 'open')");
array_push($result['group']['counter sale'], pg_order_paid_access_open(1), db::$groups);
db_q("UPDATE erp_invoices SET status = 'paid'");
array_push($result['group']['counter sale'], pg_order_paid_access_open(1), db::$groups);
$result['group']['walk-in'] = array(group_sale(array('contact_id' => 0, 'user_id' => 0), array(1), $group), pay(), db::$groups);
$result['group']['gift card short'] = array(group_sale(array('gift_card_short' => 700), array(1), $group), pay(), db::$groups);
db_q('UPDATE orders SET gift_card_short = 0');
array_push($result['group']['gift card short'], pg_order_paid_access_open(1), db::$groups);
$result['group']['restored'] = array(group_sale(array('status' => 'cancelled'), array(1), $group), pay(), db::$groups);
db_q("UPDATE orders SET status = 'complete'");
array_push($result['group']['restored'], pg_order_paid_access_open(1), db::$groups, pg_order_paid_access_open(1), db::$groups);
$result['group']['returned'] = array(group_sale(array(), array(1), $group));
db_q('INSERT INTO returned VALUES (1, 1, 1)');
array_push($result['group']['returned'], pay(), db::$groups);
// The store sends the cards first: the group goes on waiting.
$on = array(6 => array('access_when_paid' => 1, 'grant_private_access' => 0) + $group[6]);
$result['group']['cards sent first'] = array(group_sale(array(), array(6), $on), pg_order_gift_cards_send(1, 3, 'manager'), db::$groups, pay(), db::$groups);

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

// Gift cards (tests/order_gift_cards_paid_test.php): line 1, 50.00 a card.
$card = function (array $changes = array()) { return $changes + array('product_id' => 5, 'price' => 5000); };
$gift = array();

shop(array('legal_acceptance' => 'de'), array($card()));
$gift['transfer'] = array('before' => array(cards(), mails()), 'asked early' => array(pg_order_paid_access_open(1), cards()),
	'waiting' => pg_order_gift_cards_waiting(1), 'label' => pg_order_gift_card_waiting_labels(1), 'access rows' => array(pg_order_paid_access_bought_rows(7), pg_order_paid_access_receipt_messages(1)));
$gift['transfer'] += array('paid' => pay(), 'cards' => cards(), 'mails' => mails(), 'spoken' => db::$spoken, 'waiting after' => pg_order_gift_cards_waiting(1),
	'label after' => pg_order_gift_card_waiting_labels(1), 'again' => pay(), 'cards again' => count(cards()));
db_q('UPDATE orders SET paid_at = 0');
$gift['transfer'] += array('taken back' => array(pg_order_paid_access_open(1), count(cards()), pg_order_gift_cards_waiting(1), pg_order_gift_cards_stay_text(array('id' => 1))),
	'paid again' => array(pay(), count(cards()), mails()));

shop(array(), array($card(array('quantity' => 2))));
$gift['released'] = array('sent' => pg_order_gift_cards_send(1, 3, 'manager'), 'cards' => cards(), 'by' => db_values('SELECT DISTINCT created_user_id FROM gift_cards'),
	'log' => end(db::$log), 'transactions' => db::$transactions, 'twice' => pg_order_gift_cards_send(1, 3, 'manager'), 'waiting' => pg_order_gift_cards_waiting(1),
	'label' => pg_order_gift_card_waiting_labels(1), 'paid' => pay(), 'after' => count(cards()), 'mails' => mails());

shop(array('paid_at' => 5), array($card()), array(), false);
$gift['paid at once'] = array(cards(), mails(), pg_order_paid_access_open(1), count(cards()), pg_order_gift_card_waiting_labels(1));
shop(array('total' => 0), array($card()), array(), false);
$gift['nothing to pay'] = array(count(cards()), mails(), pg_order_gift_cards_send(1, 3, 'manager'));

// A gift card or store credit paid a part and could not be drawn whole.
shop(array('gift_card_short' => 700), array($card()));
$gift['short'] = array(count(cards()), pay(), count(cards()), count(pg_order_gift_cards_waiting(1)));
db_q('UPDATE orders SET gift_card_short = 0');
$gift['short made up'] = array(pg_order_paid_access_open(1), count(cards()));

// A part payment: the invoice is still open.
shop(array('type' => 'local', 'user_id' => 99, 'erp_invoice_id' => 12), array($card()));
db_q("INSERT INTO erp_invoices VALUES (12, 'invoice', 'open')");
$gift['part'] = array(pg_order_paid_access_open(1), count(cards()));
db_q("UPDATE erp_invoices SET status = 'paid'");
$gift['part'] = array_merge($gift['part'], array(pg_order_paid_access_open(1), count(cards())));

shop(array('status' => 'cancelled'), array($card()));
$gift['cancelled'] = array(pay(), count(cards()), pg_order_gift_cards_waiting(1), pg_order_gift_cards_send(1, 3, 'manager'), pg_order_gift_card_waiting_labels(1));
db_q("UPDATE orders SET status = 'complete', paid_at = 0");
$gift['restored'] = array(count(pg_order_gift_cards_waiting(1)), pay(), count(cards()));

$ahead = date('Y-m-d', strtotime('+21 day'));
shop(array(), array($card(array('quantity' => 3, 'days' => array($ahead, date('Y-m-d', strtotime('-4 day')), '0000-00-00')))));
pay();
$gift['days'] = array($ahead, date('Y-m-d', strtotime($ahead . ' +100 day')), date('Y-m-d', strtotime('+100 day')), cards());

shop(array(), array($card(array('quantity' => 3))));
db_q('INSERT INTO returned VALUES (1, 1, 1)');
$gift['one returned'] = array(pg_order_gift_cards_waiting(1), pay(), count(cards()));

// A card that also sells access: the store sends the card, the access waits.
shop(array(), array(array('product_id' => 6, 'price' => 2500)));
$gift['mixed'] = array('held' => array(count(cards()), left()['folders'], pg_order_paid_access_receipt_messages(1)),
	'sent' => array(pg_order_gift_cards_send(1, 3, 'manager'), count(cards()), left()['folders'], left()['from'][0], pg_order_gift_cards_send(1, 3, 'manager')),
	'paid' => array(pay(), count(cards()), array_keys(left()['folders'])));

// A card sent by hand and deleted since does not come back at the payment.
foreach (array('card' => 5, 'card and course' => 6) as $kind => $product_id) {
	shop(array(), array(array('product_id' => $product_id, 'price' => 2500)));
	pg_order_gift_cards_send(1, 3, 'manager');
	db_q('DELETE FROM gift_cards');
	$gift['deleted since'][$kind] = array(pg_order_gift_cards_waiting(1), pg_order_gift_cards_send(1, 3, 'manager'), pg_order_gift_card_waiting_labels(1),
		pay(), count(cards()), array_keys(left()['folders']));
}

// The receipt e-mail is drawn before the lines carry their mark.
shop(array(), array(array('product_id' => 5, 'price' => 5000)));
db_q('UPDATE order_items SET access_from = NULL');
$gift['mail'] = array(pg_order_gift_card_waiting_labels(1));
db::$audience = 'customer';
$gift['mail'][] = pg_order_gift_card_waiting_labels(1);
db_q('UPDATE orders SET paid_at = 5');
$gift['mail'][] = pg_order_gift_card_waiting_labels(1);

// Completed before the update: its card is there and no line has the mark.
shop(array(), array($card()), array(), false);
$gift['before the update'] = array(count(cards()), pay(), count(cards()), pg_order_gift_cards_waiting(1), pg_order_gift_card_waiting_labels(1));

// The delivery date the pages print: a day ahead stands, one gone by goes
// with the payment, until the card is sent, the order paid or cancelled.
$words = function () {
	return array(pg_order_gift_card_delivery_word(1, '0000-00-00'), pg_order_gift_card_delivery_word(1, date('Y-m-d', strtotime('+9 day'))), pg_order_gift_card_delivery_word(1, date('Y-m-d', strtotime('-9 day'))));
};
foreach (array('card' => 5, 'card and course' => 6) as $kind => $product_id) {
	shop(array(), array(array('product_id' => $product_id, 'price' => 5000)));
	$gift['word'][$kind] = array('waits' => $words());
	pg_order_gift_cards_send(1, 3, 'manager');
	$gift['word'][$kind]['sent'] = $words();
}
foreach (array('paid' => 'paid_at = 5', 'cancelled' => "status = 'cancelled'", 'refunded' => "refund_status = 'refunded'") as $kind => $change) {
	shop(array(), array($card()));
	db_q('UPDATE orders SET ' . $change);
	$gift['word'][$kind] = $words();
}

// The product is deleted while the order waits.
shop(array(), array($card()));
db_q('DELETE FROM products WHERE id = 5');
$gift['product deleted'] = array(pay(), count(cards()), mails(), cards()[0]['subject'] ?? '', db_value('SELECT body FROM email_campaigns'));

shop(array(), array());
db::$missing = array('products.access_when_paid');
$gift['no mark to write'] = array(pg_order_paid_access_line_hold(array('order_item_id' => 1, 'gift_card' => 1), true), pg_order_gift_cards_waiting(1), pg_order_gift_card_waiting_labels(1));

// An app connected by sign-in: what the order sold opens, its cards wait for
// a person of the store, and a visit or the app's next call makes none.
$held = function () { return array(count(cards()), left()['from'], array_keys(left()['folders']), db::$bell); };
shop(array(), array($card(array('quantity' => 2)), 1));
db::$sign_in = true;
$gift['sign-in'] = array('paid' => array(pay(), $held()), 'waiting' => pg_order_gift_cards_waiting(1), 'again' => array(pay(), $held()),
	'send' => array(pg_order_gift_cards_send(1, 3, 'manager'), count(cards())));
pg_order_paid_access_visit_open('(orders.id = 1)');
db::$sign_in = false;
pg_order_paid_access_visit_open('(orders.id = 1)');
$gift['sign-in'] += array('visit' => count(cards()), 'person' => array(pg_order_gift_cards_send(1, 3, 'manager'), count(cards()), mails(), end(db::$log)),
	'twice' => array(pg_order_gift_cards_send(1, 3, 'manager'), pay(), count(cards()), pg_order_gift_cards_waiting(1)));

// The app's visit opens nothing of an order a person had paid.
shop(array('paid_at' => 5), array($card(), 1));
db::$sign_in = true;
pg_order_paid_access_visit_open('(orders.id = 1)');
$gift['sign-in reads'] = $held();
db::$sign_in = false;
pg_order_paid_access_visit_open('(orders.id = 1)');
$gift['buyer visits'] = $held();

// Paid by the app, taken back and paid by a person; inside the ERP's own
// transaction; and an order the app completed already paid.
shop(array(), array($card()));
db::$sign_in = true;
pay();
db::$sign_in = false;
db_q('UPDATE orders SET paid_at = 0');
$gift['a person pays'] = array(array_column(pg_order_gift_cards_waiting(1), 'paid'), pay(), count(cards()));
shop(array(), array($card()));
db::$erp_depth = 1;
db::$sign_in = true;
$gift['sign-in in the ERP'] = array(pay(), $held(), db::$transactions);
shop(array('paid_at' => 5), array($card()), array(), false);
$gift['sign-in completes'] = array(count(cards()), pg_order_paid_access_open(1), $held());

// A card that also sells access waits whole, and is opened whole.
shop(array(), array(array('product_id' => 6, 'price' => 2500)));
$gift['sign-in mixed'] = array(pay(), $held());
db::$sign_in = false;
array_push($gift['sign-in mixed'], pg_order_gift_cards_send(1, 3, 'manager'), count(cards()), array_keys(left()['folders']), left()['from']);

$result['gift'] = $gift;

echo '@@RESULT@@' . json_encode($result);
