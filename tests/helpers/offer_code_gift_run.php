<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real functions that say what an order's code gave it, how many
 * pieces of a gift the stock leaves, which key code a form makes and what a
 * cart tells of a code used meanwhile, over an SQLite database held in
 * memory. Prints what each story leaves as JSON after @@RESULT@@.
 *
 * Not a test file: tests/offer_code_gift_test.php runs it as a process of its
 * own. The functions are read into a namespace where the stand-ins below take
 * the place of the database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOfferCodeGift;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('ECOMMERCE_SHIPPING', false);
define('USER_ID', 0);

class db
{
	public static $con = null;
	public static $waits = false;
	public static $log = array();
}

function lang($value) { return is_array($value) ? str_replace(array('{var:1}', '{var:2}'), array_pad((array) $value['vars'], 2, ''), $value['string']) : $value; }
function pg_log_lang($value) { return lang($value); }
function log_activity($text, $user = '') { db::$log[] = $text; }
function output_error($text) { throw new \Exception($text); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
function e($value) { return str_replace("'", "''", (string) $value); }
function pg_tr_data_text($text) { return $text; }
function pg_offer_public_label($offer) { return $offer ? $offer['description'] : ''; }
function pg_offer_conditions($offer_id) { return array(); }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_payment_is_return_mode($mode) { return false; }
function pg_cart_payment_waits($ecommerce, $method, $returned) { return db::$waits; }
function pg_cart_list_prices_look($order_id) { }
function pg_cart_checks_wait() { return db::$waits; }

// Product 5 is a bundle of one product 2.
function pg_bundles_ready() { return true; }
function pg_bundle_ids_among($ids) { return array_intersect_key(array(5 => true), array_flip(array_map('intval', $ids))); }
function pg_bundle_items_of($ids) { return array(5 => db_items("SELECT id AS product_id, 1 AS quantity, inventory, inventory_quantity, backorder FROM products WHERE id = 2")); }

function pg_stock_quantity_at($product_id, $location_id, $total) { return null; }
function pg_stock_hold_held_for($ids, $location_id, $order_id) { return array(3 => 1); }
function pg_stock_hold_less_held($quantity, $held) { return max(0, $quantity - $held); }
function pg_stock_pickup_cart_covers($order_id) { return function ($location_id) { return true; }; }
function pg_stock_pickup_cart_location($order_id, $covers) { $covers(0); return 0; }

function db_q($sql, array $params = array())
{
	$statement = db::$con->prepare(str_replace('UNIX_TIMESTAMP()', '0', $sql));
	// Integers stay integers: SQLite compares by type, MySQL does not.
	foreach (array_values($params) as $index => $value) {
		$statement->bindValue($index + 1, $value, (is_int($value) || ctype_digit((string) $value)) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
	}
	$statement->execute();

	return $statement;
}

// The stand-ins compare '5' with 5 as MySQL does: a quoted number is a number.
function pg_numbers($sql) { return preg_replace("/'(\d+)'/", '$1', $sql); }
function mysqli_fetch_assoc($result) { return $result->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db($sql) { return db_q(pg_numbers($sql)); }
function db_items($sql) { return db_q(pg_numbers($sql))->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_q(pg_numbers($sql))->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_value($sql) { $value = db_q(pg_numbers($sql))->fetchColumn(); return ($value === false) ? '' : $value; }

// The named functions of a file, or the whole file without its includes.
$take = function ($file, array $names = array()) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file));
	$code = '';

	foreach ($names as $name) {
		$start = strpos($source, "\nfunction " . $name . '(');

		if ($start !== false) {
			$code .= substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);
		}
	}

	eval('namespace PgOfferCodeGift; ' . ($names ? $code : preg_replace(array('/^<\?php/', '/^\s*require_once.*$/m'), '', $source)));
};

$take('offer_gift_stock.php');
$take('order_offer_code.php');
$take('ecommerce.php', array('pg_offer_code_key', 'pg_offer_codes_same', 'pg_offer_is_running', 'pg_order_used_offers'));
$take('order_completion.php', array('pg_order_key_code'));
$take('bundles.php', array('pg_bundle_cart_allowance', 'pg_bundle_stock_at_location', 'pg_bundle_stock_less_held'));
$take('whatsapp_offer.php', array('pg_whatsapp_offer_usable', 'pg_whatsapp_offer_enabled'));
$take('cart_ended_notices.php', array('pg_cart_ended_offer_ids', 'pg_cart_ended_keep', 'pg_cart_ended_notices', 'pg_cart_ended_offers_keep'));

// These two load a module by themselves; it is here already.
foreach (array('order_completion.php' => 'pg_order_complete_key_code', 'form_gives.php' => 'pg_form_give_key_code') as $file => $name) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file));
	$start = strpos($source, "\nfunction " . $name . '(');
	eval('namespace PgOfferCodeGift; ' . preg_replace('/^\s*require_once.*$/m', '', substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start)));
}

db::$con = new \PDO('sqlite::memory:');
db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));
$tomorrow = date('Y-m-d', strtotime('+1 day'));

foreach (array(
	"CREATE TABLE orders (id INTEGER PRIMARY KEY, special_offer_code TEXT, discount_offer_id INT DEFAULT 0)",
	"CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, quantity INT DEFAULT 1, offer_id INT DEFAULT 0, saved_for_later INT DEFAULT 0)",
	"CREATE TABLE products (id INTEGER PRIMARY KEY, inventory INT, inventory_quantity INT, backorder INT DEFAULT 0, minimum_quantity INT DEFAULT 0)",
	"CREATE TABLE offers (id INTEGER PRIMARY KEY, code TEXT, description TEXT DEFAULT '', status TEXT DEFAULT 'enabled', start_date TEXT, end_date TEXT, require_code INT DEFAULT 1)",
	"CREATE TABLE key_codes (id INTEGER PRIMARY KEY, code TEXT, offer_code TEXT, enabled INT, expiration_date TEXT, single_use INT, report TEXT, notes TEXT, user INT DEFAULT 0, timestamp INT DEFAULT 0)",
	"INSERT INTO offers (id, code, description, start_date, end_date, require_code) VALUES (1, 'BIRTHDAY', 'Birthday code', '2020-01-01', '2999-12-31', 1), (2, 'BIG', 'Twenty percent', '2020-01-01', '2999-12-31', 0),"
		. " (3, 'OVER', 'Over', '2020-01-01', '" . $yesterday . "', 1), (4, 'LASTDAY', 'Last day', '2020-01-01', '" . $today . "', 1), (5, 'SOON', 'Soon', '" . $tomorrow . "', '2999-12-31', 1)",
	"INSERT INTO offers (id, code, status, start_date, end_date) VALUES (6, 'OFF', 'disabled', '2020-01-01', '2999-12-31')",
	"INSERT INTO key_codes (id, code, offer_code, enabled, expiration_date, single_use, report) VALUES (1, 'MINE1', 'birthday', 1, '0000-00-00', 1, 'offer_code'), (2, 'MINE2', 'BIRTHDAY', 1, '0000-00-00', 1, 'key_code'),"
		. " (3, 'MINE3', 'BIRTHDAY', 0, '0000-00-00', 1, 'offer_code'), (4, 'MINE4', 'BIRTHDAY', 1, '" . $yesterday . "', 1, 'offer_code')",
	// 1: another offer won. 2: its own offer. 3: its offer stands on a line. 4: no offer. 5 and 6: carts whose code ended.
	"INSERT INTO orders (id, special_offer_code, discount_offer_id) VALUES (1, 'MINE2', 2), (2, 'MINE2', 1), (3, 'MINE2', 0), (4, 'MINE2', 0), (5, 'MINE3', 1), (6, 'MINE4', 1), (7, 'MINE3', 2)",
	"INSERT INTO order_items (id, order_id, product_id, quantity, offer_id) VALUES (31, 3, 1, 1, 1), (41, 4, 1, 1, 0)",
	// The gifts: 1 tracks nothing, 2 has two left, 3 has one that another checkout holds, 4 takes back orders, 5 is a set of one 2, 6 has two and a minimum of three.
	"INSERT INTO products VALUES (1, 0, 0, 0, 0), (2, 1, 2, 0, 0), (3, 1, 1, 0, 0), (4, 1, 0, 1, 0), (5, 0, 0, 0, 0), (6, 1, 2, 0, 3)",
	// Cart 20 is empty but for a line that tracks nothing, 21 buys one 2, 22 holds a set, 23 holds the gift already, 24 keeps two for later.
	"INSERT INTO order_items (id, order_id, product_id, quantity, saved_for_later) VALUES (201, 20, 1, 1, 0), (211, 21, 2, 1, 0), (221, 22, 5, 2, 0), (231, 23, 2, 2, 0), (241, 24, 2, 2, 1)",
) as $sql) {
	db::$con->exec($sql);
}

$result = array();

// The key code after the completion of orders 1 to 4.
foreach (array(1, 2, 3, 4) as $order_id) {
	db("UPDATE key_codes SET enabled = 1 WHERE id = 2");
	pg_order_complete_key_code($order_id, pg_order_key_code('MINE2'), 0, 1000);
	$result['key after order'][$order_id] = (int) db_value("SELECT enabled FROM key_codes WHERE id = 2");
}

$beside = function ($code, $offer_id) {
	return pg_order_discount_code(array('special_offer_code' => $code, 'discount_offer_id' => $offer_id));
};
$result['beside the discount'] = array(
	'another offer won'      => $beside('BIRTHDAY', 2),
	'its own offer'          => $beside('birthday', 1),
	'a key code'             => $beside('MINE2', 1),
	'a key code, another'    => $beside('MINE2', 2),
	'the offer is deleted'   => $beside('BIRTHDAY', 99),
	'no code'                => $beside('', 2),
);

$result['gift'] = array(
	'tracks no stock'                 => pg_offer_gift_units(20, 1, 3),
	'enough'                          => pg_offer_gift_units(20, 2, 2),
	'one of two pieces is left'       => pg_offer_gift_units(21, 2, 2),
	'a set takes the last ones'       => pg_offer_gift_units(22, 2, 1),
	'its own line is not counted'     => pg_offer_gift_units(23, 2, 2, 231),
	'saved for later is not counted'  => pg_offer_gift_units(24, 2, 2),
	'held by another checkout'        => pg_offer_gift_units(20, 3, 1),
	'back orders'                     => pg_offer_gift_units(20, 4, 1),
	'a set as the gift'               => pg_offer_gift_units(21, 5, 2),
	'under its own minimum'           => pg_offer_gift_units(20, 6, 3),
);
db::$waits = true;
$result['gift']['while the order is paid'] = pg_offer_gift_units(20, 3, 1);
db::$waits = false;

// What a form makes for its sender, offer by offer.
foreach (array(1 => 'runs', 3 => 'over', 4 => 'last day', 5 => 'starts later', 6 => 'switched off', 99 => 'deleted') as $offer_id => $name) {
	$code = pg_form_give_key_code(array('reference_code' => 'FORM' . $offer_id, 'offer' => 1, 'offer_id' => $offer_id, 'offer_days' => 30, 'offer_eligibility' => 'everyone', 'quiz_need' => 0, 'page_id' => 1), 'a@example.test');
	$result['form'][$name] = array($code, (int) db_value("SELECT COUNT(*) FROM key_codes WHERE code = 'FORM" . $offer_id . "'"));
}
$result['log'] = count(array_filter(db::$log, function ($line) { return strpos($line, 'no key code was created') === 0; }));

// What the next page of a cart says.
foreach (array(5, 6, 7) as $order_id) {
	$_SESSION = array();
	pg_cart_ended_offers_keep($order_id);
	$result['cart'][$order_id] = pg_cart_ended_notices($order_id);
}

echo '@@RESULT@@' . json_encode($result);
