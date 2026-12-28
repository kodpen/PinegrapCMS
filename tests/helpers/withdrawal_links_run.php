<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the links to the online withdrawal (includes/fn/withdrawal_links.php)
 * with the real model over an SQLite database held in memory. Prints what each
 * order gets as JSON after @@RESULT@@.
 *
 * Not a test file: tests/withdrawal_links_test.php runs it as a process of its
 * own, with "off" for a shop that has the function off and "closed" for one
 * whose Commerce is switched off. The modules are read into a namespace where the stand-ins below take the place of the database
 * helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgWithdrawalLinks;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once(__DIR__ . '/sqlite.php');
require_once(dirname(__DIR__, 2) . '/pinegrap/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

date_default_timezone_set('Europe/Berlin');

foreach (array('PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap', 'URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'shop.example.test', 'ECOMMERCE' => true, 'ECOMMERCE_SHIPPING' => true) as $name => $value) {
	define($name, $value);
}

class db
{
	public static $con = null;
	public static $queries = 0;
	public static $switch = '1';
	public static $key = 'a key of the test';
	public static $audience = 'screen';
	public static $closed = false;
	public static $kept = array();
}

function pg_schema_has($table, $column = '') { return true; }
function pg_returns_ready() { return true; }
function pg_config_text($name) { return ($name === 'withdrawal_online') ? db::$switch : (db::$kept[$name] ?? ''); }
function pg_config_text_save($name, $value) { db::$kept[$name] = $value; }
function pg_shop_off() { return db::$closed; }
function pg_return_period() { return array('legal' => 14); }
function pg_config_text_ahead($names) {}
function pg_return_shop_country() { return 'DE'; }
function pg_legal_withdrawal_of_order($order_id, $today) { return ((int) $order_id === 21) ? array('deadline' => '2026-01-20', 'open' => false, 'estimated' => false) : null; }
function pg_credit_points_lines_counted($order_id) { return array(); }
function pg_order_item_active_sql($table) { return ' AND (' . $table . '.saved_for_later = 0)'; }
function pg_order_mail_address($order_id) { return 'now@example.com'; }
function pg_encryption_key_own() { return db::$key; }
function pg_order_receipt_audience() { return db::$audience; }

function pg_return_period_days_of($day)
{
	return \pg_return_period_days_of($day, array('saved' => true, 'legal' => 14, 'own' => -1, 'days' => 14));
}

function db_items($sql) { db::$queries++; return db::$con->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map(function ($row) { return array_values($row)[0]; }, db_items($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }

foreach (array('withdrawals.php', 'withdrawal_online.php', 'withdrawal_links.php') as $path) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $path));
	eval('namespace PgWithdrawalLinks; ' . preg_replace(array('/^<\?php/', '/^require_once\(.*$/m'), '', $source));
}

db::$con = \pg_test_sqlite();
db::$switch = (($argv[1] ?? '') === 'off') ? '' : '1';
db::$closed = ($argv[1] ?? '') === 'closed';

foreach (array(
	"CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, reference_code TEXT, status TEXT, type TEXT, user_id INT, contact_id INT, order_date INT, billing_email_address TEXT, billing_first_name TEXT, billing_last_name TEXT, billing_country TEXT, billing_company TEXT)",
	"CREATE TABLE products (id INTEGER PRIMARY KEY, short_description TEXT, withdrawal_exempt TEXT, shippable INT, selection_type TEXT, membership_renewal INT DEFAULT 0, grant_private_access INT DEFAULT 0, recurring INT DEFAULT 0, gives_tickets INT DEFAULT 0)",
	"CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, product_name TEXT, product_title TEXT DEFAULT '', quantity INT, saved_for_later INT DEFAULT 0)",
	"CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INT, delivered_told_at INT DEFAULT 0)",
	"CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, status TEXT, shipped_at INT DEFAULT 0, received_at INT DEFAULT 0, refunded_at INT DEFAULT 0, withdrawal_id INT DEFAULT 0)",
	"CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)",
	"CREATE TABLE order_withdrawals (id INTEGER PRIMARY KEY, order_id INT, status TEXT, staff_note TEXT)",
	"CREATE TABLE order_withdrawal_items (id INTEGER PRIMARY KEY, withdrawal_id INT, order_item_id INT, quantity INT)",
	"INSERT INTO products (id, short_description, withdrawal_exempt, shippable, selection_type) VALUES (1, 'Mug', '', 1, 'quantity'), (2, 'Ring', 'made_to_order', 1, 'quantity'), (3, 'Gift', '', 0, 'donation')",
	"INSERT INTO order_withdrawals VALUES (1, 28, 'received', '')",
	"INSERT INTO order_withdrawal_items VALUES (1, 1, 280, 1)",
) as $sql) {
	db::$con->exec($sql);
}

$day = strtotime('2026-01-02 10:00:00');
$orders = array(20 => 'open', 21 => 'ended', 22 => 'cancelled', 23 => 'exempt', 24 => 'mixed', 25 => 'business', 26 => 'marketplace', 27 => 'counter', 28 => 'withdrawn', 29 => 'cart', 30 => 'two addresses');
$status = array(22 => 'cancelled', 29 => 'incomplete');
$type = array(26 => 'marketplace', 27 => 'local');

foreach ($orders as $id => $name) {
	db::$con->exec("INSERT INTO orders VALUES (" . $id . ", '10" . $id . "', 'REF" . $id . "', '" . ($status[$id] ?? 'complete') . "', '" . ($type[$id] ?? 'online') . "', 7, 0, " . $day . ", 'zoe@example.com', 'Zoë', 'Weiß', 'DE', '" . (($id === 25) ? 'Tassen GmbH' : '') . "')");
	db::$con->exec("INSERT INTO order_items (id, order_id, ship_to_id, product_id, product_name, quantity) VALUES (" . $id . "0, " . $id . ", 5, " . (($id === 23) ? 2 : 1) . ", 'LINE', 1)");
	db::$con->exec("INSERT INTO ship_tos (order_id) VALUES (" . $id . ")");
}

db::$con->exec("INSERT INTO order_items (id, order_id, ship_to_id, product_id, product_name, quantity) VALUES (2401, 24, 5, 2, 'RING', 1), (3001, 30, 6, 1, 'MUG', 1)");

$result = array('pages' => array(), 'mails' => array());

// The order's page.
db::$queries = 0;

foreach ($orders as $id => $name) {
	$result['pages'][$name] = pg_withdrawal_order_url($id);
}

$first = db::$queries;
pg_withdrawal_order_url(20);
$result['page queries'] = array('first' => $first > 0, 'again' => db::$queries - $first);
$result['classic'] = array(pg_withdrawal_classic_block(20), pg_withdrawal_classic_block(21));

// A mail: who it goes to decides which address it carries.
$plain = 'https://shop.example.test/pinegrap/withdraw.php';
$kind = function ($url, $id) use ($plain) { return ($url === '') ? '' : (($url === $plain) ? 'plain' : (($url === pg_withdrawal_signed_url($id)) ? 'signed' : $url)); };

foreach (array('billing' => array('Zoe@Example.com ', false), 'the address now' => array('now@example.com', false), 'somebody else' => array('gift@example.com', false), 'nobody' => array('', false), 'copied' => array('zoe@example.com', true)) as $name => $to) {
	$result['mails'][$name] = $kind(pg_withdrawal_mail_url(20, $to[0], $to[1]), 20);
}

$result['mails']['ended'] = pg_withdrawal_mail_url(21, 'zoe@example.com', false);
$key = db::$key;
db::$key = '';
$result['mails']['no key'] = $kind(pg_withdrawal_mail_url(20, 'zoe@example.com', false), 20);
db::$key = $key;

foreach (array('screen', 'store', 'customer') as $audience) {
	db::$audience = $audience;
	$result['receipt'][$audience] = $kind(pg_withdrawal_receipt_url(20), 20);
}

// A flow's mail.
$run = array('started_at' => 1000000);
$flow = function ($event, $id, $address, $copied, $now) use ($run, $kind) { return $kind(pg_withdrawal_flow_url($run, array('event' => $event, 'event_payload' => array('id' => $id)), $address, $copied, $now), 20); };
$result['flow'] = array(
	'shipped'       => $flow('order.shipped', 20, 'zoe@example.com', false, 1000100),
	'delivered'     => $flow('order.delivered', 20, 'zoe@example.com', false, 1000100),
	'copied'        => $flow('order.shipped', 20, 'zoe@example.com', true, 1000100),
	'days later'    => $flow('order.shipped', 20, 'zoe@example.com', false, 1000000 + 3 * 86400),
	'typed address' => $flow('order.shipped', 20, '', false, 1000100),
	'another event' => $flow('order.completed', 20, 'zoe@example.com', false, 1000100),
	'a try'         => $kind(pg_withdrawal_flow_url(array(), array(), 'zoe@example.com', false, 1000100), 20),
);

// The profile's ending, in both formats.
$ending = pg_withdrawal_shipping_mail_ending(20);
$result['ending'] = array(
	'plain' => $ending(array('format' => 'plain_text', 'bcc_email_address' => 'office@example.test'), 'zoe@example.com'),
	'html'  => $ending(array('format' => 'html', 'bcc_email_address' => ''), 'zoe@example.com') === '<a href="' . h(pg_withdrawal_signed_url(20)) . '">Withdraw from contract here</a>',
);

// The products without the right: a cart of a hundred lines, one query more.
$values = array();

for ($i = 0; $i < 100; $i++) {
	db::$con->exec("INSERT INTO products (id, short_description, withdrawal_exempt, shippable, selection_type) VALUES (" . (1000 + $i) . ", 'P', '" . (($i % 2) ? 'perishable' : '') . "', 1, 'quantity')");
	db::$con->exec("INSERT INTO order_items (order_id, ship_to_id, product_id, product_name, quantity) VALUES (29, 5, " . (1000 + $i) . ", 'P', 1)");
}

db::$queries = 0;
$noted = 0;

for ($i = 0; $i < 100; $i++) {
	$noted += (pg_withdrawal_exempt_cart_note_html(29, 1000 + $i) !== '') ? 1 : 0;
}

$result['cart'] = array('noted' => $noted, 'queries' => db::$queries);
db::$queries = 0;
$result['products'] = array('marked' => pg_withdrawal_exempt_note_html(2), 'not marked' => pg_withdrawal_exempt_note_html(1), 'of a group, one with the right' => pg_withdrawal_exempt_note_html(array(1, 2)), 'none' => pg_withdrawal_exempt_note_html(array()), 'unknown' => pg_withdrawal_exempt_note_html(999), 'donation' => pg_withdrawal_exempt_note_html(3));
$result['queries'] = db::$queries;

// Nothing left that a buyer may withdraw from.
db::$con->exec("DELETE FROM orders WHERE id NOT IN (21, 22, 23)");
db::$kept = array();
$result['nothing open'] = array(pg_withdrawal_online_on(), pg_withdrawal_mail_url(21, 'zoe@example.com', false));

echo '@@RESULT@@' . json_encode($result);
