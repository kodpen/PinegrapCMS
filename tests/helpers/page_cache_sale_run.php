<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sells the last piece, the last place, the last use of an offer and the last
 * piece of a pre-order over an SQLite database held in memory, with the real
 * writers of the stock and of a date's places and the real module of the
 * page cache's marks, and prints after @@RESULT@@ which step marked the
 * cache. The modules are read into a namespace where the stand-ins below take
 * the place of the database helpers.
 *
 * Not a test file: tests/page_cache_customer_posts_test.php runs it as a
 * process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPageCacheSale;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Europe/Istanbul');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

require __DIR__ . '/sqlite.php';
require __DIR__ . '/function_text.php';

class db { public static $con = null; public static $changed = 0; public static $before = 0; }
class Calls { public static $marks = 0; }

$pdo = \pg_test_sqlite(array(
	'GREATEST' => 'max',
	'LEAST' => 'min',
	'LAST_INSERT_ID' => function ($value) { return db::$before = (int) $value; },
	'UNIX_TIMESTAMP' => function () { return 1; },
	'IF' => function ($test, $yes, $no) { return $test ? $yes : $no; },
	'GET_LOCK' => function () { return 1; },
	'RELEASE_LOCK' => function () { return 1; },
));

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return lang($text); }
function e($text) { return str_replace("'", "''", (string) $text); }

function db_q($sql, $values = array())
{
	global $pdo;

	$statement = $pdo->prepare($sql);
	$statement->execute(array_values($values));
	db::$changed = $statement->rowCount();

	return $statement;
}

function db($sql) { return (bool) db_q($sql); }
function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function mysqli_fetch_assoc($result) { return $result->fetch(\PDO::FETCH_ASSOC) ?: null; }
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_insert_id($con) { return db::$before; }
function output_error($text) { throw new \RuntimeException($text); }
function log_activity($text) {}
function create_notification($row) {}

function pg_page_cache_mark_dirty() { Calls::$marks++; }
eval('function pg_page_cache_mark_dirty() {}');

function pg_schema_has($table, $column = '') { return $table === 'calendar_event_products'; }
function pg_product_pair_name($name, $short) { return $name; }
function pg_product_stock_changed() {}
function pg_marketplace_product_changed() {}
function pg_order_item_active_sql() { return ''; }
function pg_bundles_ready() { return true; }
function pg_bundle_ids_among(array $ids) { return array(); }
function pg_bundle_sale_takes_components() { return false; }
function pg_stock_has_locations() { return false; }
function pg_stock_total_write() { return null; }
function pg_calendar_event_returned_sql($of = '') { return '0'; }

// The offers and the pre-orders an order uses, as their own modules answer.
$GLOBALS['offers'] = array();
$GLOBALS['conditions'] = array();
$GLOBALS['left'] = array();
function pg_order_used_offers($order_id) { return $GLOBALS['offers']; }
function pg_offer_current_customer_orders_sql() { return ''; }
function pg_offer_conditions($offer_id) { return $GLOBALS['conditions']; }
function pg_preorder_draws($product_ids) { return array_fill_keys($product_ids, $GLOBALS['left']); }
function pg_preorder_draws_left(array $draws, $order_id) { return $GLOBALS['left']; }

/**
 * A piece of the product read into this namespace, its loads left out.
 */
function take_in($code)
{
	eval('namespace PgPageCacheSale; ' . preg_replace('/^\s*require_once\(.*\);\s*$/m', '', $code));
}

foreach (array('page_cache_sale', 'event_ticket_kinds') as $module) {
	take_in('?>' . file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));
}

define('PG_RESERVATION_SPOTS_LOCK_WAIT', 10);

foreach (array(
	'includes/fn/reservation_spots.php' => array('pg_reservation_spots_lock_name', 'pg_reservation_spots_merged', 'pg_reservation_spots_plan', 'pg_reservation_spots_had',
		'pg_reservation_spots_taken', 'pg_order_places_taken_recorded', 'pg_order_places_taken_record', 'pg_reservation_cover_plan',
		'pg_reservation_cover_lines', 'pg_reservation_cover_write', 'pg_reservation_spots_rows', 'pg_reservation_spots_write'),
	'includes/fn/stock_sales.php' => array('pg_stock_taken_ready', 'pg_stock_taken_record', 'pg_stock_returned_ready', 'pg_stock_put_back_record', 'pg_stock_sale_amount',
		'pg_stock_order_take_sql', 'pg_stock_order_take', 'pg_stock_put_back_units'),
	'includes/fn/order_completion.php' => array('pg_order_complete_line_stock'),
	'includes/fn/order_follow_counts.php' => array('pg_order_own_sale_sql'),
	'includes/fn/ecommerce.php' => array('pg_offer_usage_counts'),
) as $file => $functions) {
	foreach ($functions as $function) {
		take_in(\pg_test_function_text($file, $function));
	}
}

foreach (array(
	"CREATE TABLE products (id INTEGER, name TEXT, enabled INTEGER DEFAULT 1, inventory INTEGER, inventory_quantity INTEGER, out_of_stock INTEGER DEFAULT 0, out_of_stock_timestamp INTEGER DEFAULT 0)",
	"CREATE TABLE product_bundle_items (bundle_id INTEGER, product_id INTEGER, quantity INTEGER)",
	"CREATE TABLE orders (id INTEGER, status TEXT, discount_offer_id INTEGER DEFAULT 0)",
	"CREATE TABLE order_items (id INTEGER, order_id INTEGER, product_id INTEGER, quantity INTEGER, offer_id INTEGER DEFAULT 0, calendar_event_id INTEGER DEFAULT 0, recurrence_number INTEGER DEFAULT 0)",
	"CREATE TABLE ship_tos (id INTEGER, order_id INTEGER, offer_id INTEGER DEFAULT 0)",
	"CREATE TABLE calendar_events (id INTEGER, product_id INTEGER, number_of_initial_spots INTEGER)",
	"CREATE TABLE calendar_event_products (id INTEGER, calendar_event_id INTEGER, product_id INTEGER, places INTEGER, max_per_date INTEGER, sort_order INTEGER)",
	"CREATE TABLE remaining_reservation_spots (calendar_event_id INTEGER, recurrence_number INTEGER, number_of_remaining_spots INTEGER)",
	"INSERT INTO products (id, name, inventory, inventory_quantity) VALUES (1, 'Lamp', 1, 3), (2, 'Lesson', 0, 0), (3, 'Seat', 0, 0), (4, 'Table', 0, 0), (5, 'Box seat', 0, 0)",
	"INSERT INTO calendar_events VALUES (7, 3, 10), (8, 5, 0)",
	"INSERT INTO calendar_event_products VALUES (1, 7, 3, 1, 0, 1), (2, 7, 4, 4, 0, 2), (3, 8, 5, 1, 2, 1)",
) as $sql) {
	db($sql);
}

/**
 * Whether a step marked the cache.
 */
function marks(callable $step)
{
	Calls::$marks = 0;
	$step();

	return Calls::$marks > 0;
}

$sell = function ($product_id, $quantity) {
	return function () use ($product_id, $quantity) {
		pg_order_complete_line_stock(array('order_item_id' => 0, 'product_id' => $product_id, 'product_name' => 'P', 'short_description' => '', 'quantity' => $quantity), 'buyer');
	};
};
$put_back = function () { pg_stock_put_back_units('order_items', 0, 1, 1, 0, 'cancel', '1'); };
$places = function ($mode, $quantity) {
	return function () use ($mode, $quantity) { pg_reservation_spots_write(7, 0, $mode, $quantity, 10); };
};
$sold = function ($order_id, array $lines) {
	return function () use ($order_id, $lines) { pg_page_cache_order_sold($order_id, $lines); };
};

$result = array();
$result['stock'] = array(
	'one of three' => marks($sell(1, 1)),
	'the last piece' => marks($sell(1, 2)),
	'put back' => marks($put_back),
	'one more put back' => marks($put_back),
	'not tracked' => marks($sell(2, 1)),
);
$result['places'] = array(
	'two of ten' => marks($places('take', 2)),
	'a table of four no longer fits' => marks($places('take', 5)),
	'the last ones' => marks($places('take', 3)),
	'given back' => marks($places('give', 1)),
);

// A kind sold twice a date: the order is placed when it is asked.
$seat = array('product_id' => 5, 'calendar_event_id' => 8, 'recurrence_number' => 0, 'quantity' => 1);
db("INSERT INTO orders (id, status) VALUES (1, 'complete')");
db("INSERT INTO order_items (id, order_id, product_id, quantity, calendar_event_id) VALUES (1, 1, 5, 1, 8)");
$result['kind']['one of two'] = marks($sold(1, array($seat)));
db("INSERT INTO orders (id, status) VALUES (2, 'complete')");
db("INSERT INTO order_items (id, order_id, product_id, quantity, calendar_event_id) VALUES (2, 2, 5, 1, 8)");
$result['kind']['the second of two'] = marks($sold(2, array($seat)));

// An offer the shop gives twice, used by a line and then by an order.
$GLOBALS['offers'] = array(array('id' => 9, 'usage_limit' => true));
$GLOBALS['conditions'] = array(array('type' => 'usage limit', 'int_value' => '2', 'text_value' => ''));
db("INSERT INTO orders (id, status) VALUES (3, 'complete')");
db("INSERT INTO order_items (id, order_id, product_id, quantity, offer_id) VALUES (3, 3, 2, 1, 9)");
$result['offer']['first of two uses'] = marks($sold(3, array(array('product_id' => 2, 'quantity' => 1))));
db("INSERT INTO orders (id, status, discount_offer_id) VALUES (4, 'complete', 9)");
$result['offer']['second of two uses'] = marks($sold(4, array(array('product_id' => 2, 'quantity' => 1))));
$GLOBALS['conditions'] = array(array('type' => 'usage limit', 'int_value' => '0', 'text_value' => '1'));
$result['offer']['a limit for each customer alone'] = marks($sold(4, array(array('product_id' => 2, 'quantity' => 1))));
$GLOBALS['offers'] = array();

$GLOBALS['left'] = array(2 => 3);
$result['preorder']['some left'] = marks($sold(5, array(array('product_id' => 2, 'quantity' => 1))));
$GLOBALS['left'] = array(2 => 0);
$result['preorder']['none left'] = marks($sold(5, array(array('product_id' => 2, 'quantity' => 1))));
db("INSERT INTO product_bundle_items VALUES (6, 2, 4)");
$GLOBALS['left'] = array(2 => 3);
$result['preorder']['fewer than its set takes'] = marks($sold(5, array(array('product_id' => 2, 'quantity' => 1))));

echo '@@RESULT@@' . json_encode($result);
