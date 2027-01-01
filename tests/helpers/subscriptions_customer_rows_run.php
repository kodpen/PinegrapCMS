<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The subscriptions My Account lists for a customer, read over an in-memory
 * SQLite database: the first argument names how many rows of each status the
 * customer has, oldest first, as JSON (list of status, count); one JSON object
 * is printed for tests/subscriptions_customer_rows_test.php: the rows, what
 * is said of the ones left out, and how many queries each part asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', true);
define('BASE_CURRENCY_CODE', 'USD');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$address = 'ship_to_name TEXT, salutation TEXT, first_name TEXT, last_name TEXT, company TEXT, address_1 TEXT, address_2 TEXT, city TEXT, state TEXT, zip_code TEXT, country TEXT, phone_number TEXT';
$pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT, selection_type TEXT, grant_private_access INTEGER, private_folder INTEGER, private_days INTEGER, membership_renewal INTEGER)");
$pdo->exec("CREATE TABLE folder (folder_id INTEGER PRIMARY KEY, folder_parent INTEGER, folder_access_control_type TEXT)");
$pdo->exec("CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, ship_to_id INTEGER, product_name TEXT, recurring_start_date TEXT, recurring_number_of_payments INTEGER, product_title TEXT NOT NULL DEFAULT '', product_id INTEGER, quantity INTEGER)");
$pdo->exec("CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, shipping_method_id INTEGER, district TEXT, " . $address . ")");
$pdo->exec("CREATE TABLE address_book (id INTEGER PRIMARY KEY, user INTEGER, " . $address . ")");
$pdo->exec("CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, user_id INTEGER, product_id INTEGER, order_id INTEGER, order_item_id INTEGER, driver TEXT, status TEXT, period TEXT,
	amount INTEGER, currency TEXT, next_charge_at INTEGER, retry_count INTEGER, card_last4 TEXT, created_at INTEGER, cancelled_at INTEGER, ended_at INTEGER, address_book_id INTEGER, quantity INTEGER, line_answers TEXT)");
$pdo->exec("CREATE TABLE subscription_events (id INTEGER PRIMARY KEY, subscription_id INTEGER, kind TEXT, amount INTEGER, detail TEXT, created_at INTEGER)");
$pdo->exec("CREATE INDEX idx_subscription ON subscription_events (subscription_id, id)");
$pdo->exec("INSERT INTO products VALUES (44, 'BOX', 'Coffee box', 'checkbox', 0, 0, 0, 0)");
$pdo->exec("INSERT INTO address_book (id, user, first_name, address_1, city) VALUES (5, 3, 'Ada', 'Chosen Street 1', 'Izmir'), (6, 4, 'Eve', 'Foreign Street 1', 'Izmir')");

$queries = 0;

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), $text['vars'], $text['string']) : $text; }
function pg_schema_has($table, $column = '') { return true; }
function db_items($sql) { $GLOBALS['queries']++; return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return array_map('reset', db_items($sql)); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function pg_stock_pickup_method_locations(array $ids) { return in_array(9, array_map('intval', $ids), true) ? array(9 => 1) : array(); }
function pg_order_view_address_lines(array $address) { return array_filter(array($address['address_1'], $address['district'] ?? '')); }

foreach (array('order_currency', 'subscriptions', 'subscription_renewal', 'subscription_vat', 'subscription_own_currency', 'subscription_line', 'subscription_skip', 'subscriptions_account', 'subscriptions_operator',
	'subscription_address', 'subscription_address_account', 'subscription_address_shop', 'subscription_change', 'subscription_change_account') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/my_account_newest.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_account.php';

$pdo->beginTransaction();
$id = 0;
$event = $pdo->prepare('INSERT INTO subscription_events (subscription_id, kind, amount, detail, created_at) VALUES (?, ?, ?, ?, ?)');

foreach (json_decode((string) $argv[1], true) as $part) {
	for ($i = 0; $i < (int) $part[1]; $i++) {
		$id++;
		// Every third one goes to the chosen entry, every third to an entry
		// that is another customer's, the rest where the first order went.
		$pdo->exec("INSERT INTO ship_tos (id, shipping_method_id, district, first_name, address_1, city) VALUES (" . $id . ", 2, 'Alsancak', 'Ada', 'First Street " . $id . "', 'Izmir')");
		$pdo->exec("INSERT INTO order_items (id, order_id, ship_to_id, product_name, recurring_start_date, recurring_number_of_payments) VALUES (" . $id . ", " . $id . ", " . $id . ", 'BOX', '', 0)");
		$pdo->exec("INSERT INTO subscriptions VALUES (" . $id . ", 3, 44, " . $id . ", " . $id . ", 'stripe', '" . $part[0] . "', 'monthly', 1000, 'USD', "
			. (($part[0] === 'held') ? 0 : strtotime('+10 days')) . ", 0, '4242', " . strtotime('-20 days') . ", 0, 0, " . array(0, 5, 6)[$id % 3] . ", NULL, NULL)");

		if ($part[0] === 'held') {
			$pdo->exec("UPDATE subscriptions SET status = 'active' WHERE id = " . $id);
		}

		$event->execute(array($id, 'created', 0, '', 100));
		$event->execute(array($id, 'renewed', 0, 'paid ' . $id, 200));
		$event->execute(array($id, 'status_paused', 0, '', 300));
		$event->execute(array($id, 'price_notice', 1200, date('Y-m-d', strtotime('+10 days')), 400));
		$event->execute(array($id, 'vat_check', 0, 'valid', 500));
	}
}

// Another customer's rows are never read.
$pdo->exec("INSERT INTO subscriptions (id, user_id, status) VALUES (90001, 4, 'active'), (90002, 4, 'ended')");
$pdo->commit();

$queries = 0;
$rows = pg_subscription_customer_rows(3);
$asked = array('rows' => $queries);
$queries = 0;
$rows = pg_subscription_change_account_rows(pg_subscription_address_account_rows($rows, '/account', '/book', 0), array());
$asked['addresses'] = $queries;
$queries = 0;
list($listed, $total) = pg_subscription_customer_over_count(3, $rows);
$asked['count'] = $queries;

echo json_encode(array('rows' => array_map(function ($row) {
	return array('id' => (int) $row['id'], 'status' => $row['status'], 'product' => $row['product_name'], 'last' => $row['last_kind'] . ' ' . $row['last_at'],
		'renewal' => $row['renewal_kind'] . ' ' . $row['renewal_detail'], 'price' => (int) ($row['price_pending']['amount'] ?? 0),
		'address' => $row['delivery']['address'] ?? '', 'note' => $row['delivery']['address_note'] ?? '');
}, $rows), 'listed' => $listed, 'total' => $total, 'note' => pg_acct_newest_note('subscriptions', $listed, $total), 'asked' => $asked));
