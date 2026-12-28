<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real pg_bundle_refresh_all() (includes/fn/bundles.php) and
 * pg_price_history_record() (includes/fn/price_history.php) over an SQLite
 * database held in memory, in a request that began in dollars, on a shop that
 * has moved to yen at 151.35 since: a set of two pens and a chair less 10%.
 * Prints what each story leaves as JSON after @@RESULT@@. The first argument
 * names the story.
 *
 * Not a test file: tests/base_move_bundle_price_test.php runs it as a process
 * of its own. The functions are read into a namespace where the stand-ins
 * below take the place of the database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgBaseMoveBundlePrice;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('DB_CONNECTED', true);

require __DIR__ . '/sqlite.php';
require __DIR__ . '/function_text.php';

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $text = '';
}

// The price history looks whether the class is there, by its name alone.
class_alias(__NAMESPACE__ . '\\db', 'db');

function lang($value) { return is_array($value) ? $value['string'] : $value; }
function pg_schema_has($table, $column = '') { return $table !== 'marketplace_accounts' && $table !== 'cron_runs'; }
function pg_price_history_ready() { return true; }
function pg_bundles_ready() { return true; }
function pg_bundle_backorder_ready() { return false; }
function pg_bundle_stock_now(array $contents) { return array_map(function () { return array('inventory' => 0, 'inventory_quantity' => 0, 'backorder_allowed' => false); }, $contents); }
function pg_bundle_items_of($ids) { $rows = array(); foreach (db_items('SELECT i.bundle_id, i.product_id, i.quantity, p.price FROM product_bundle_items i INNER JOIN products p ON p.id = i.product_id') as $row) { $rows[(int) $row['bundle_id']][] = $row; } return $rows; }
function pg_product_out_of_stock_sql($inventory, $quantity, $was) { return "out_of_stock = '" . $was . "'"; }
function pg_audit($action, $kind, $id, $before, $after, $label = '') {}
function pg_audit_label_of($table, $row) { return ''; }
function pg_marketplace_product_changed($id, $priority = 5) {}
function pg_supplier_feed_rates_note_all($code) {}
function pg_page_cache_bump() {}
function pg_search_index_refresh_soon() {}
function pg_store_currency_rate_storable($rate) { return (string) $rate; }
function pg_store_currency_rate_text($rate) { return (string) $rate; }
function pg_config_text($name) { return db::$text; }
function pg_base_move_read() { return db::$text; }
function mysqli_affected_rows($con) { return db::$changed; }

function db_q($sql, array $params = array())
{
	$statement = db::$con->prepare(preg_replace('/\sLIMIT 1$/', strpos(ltrim($sql), 'UPDATE') === 0 ? '' : ' LIMIT 1', rtrim($sql)));
	$statement->execute($params);
	db::$changed = $statement->rowCount();

	return $statement;
}
function db($sql) { return db_q($sql); }
function db_item($sql) { return db_q($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_items($sql, $key = '') { $rows = db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); return ($key === '') ? $rows : array_column($rows, null, $key); }
function db_value($sql) { $value = db_q($sql)->fetchColumn(); return ($value === false) ? '' : $value; }
function db_values($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function mysqli_query($con, $sql) { return db_q($sql); }
function mysqli_fetch_assoc($result) { return $result->fetch(\PDO::FETCH_ASSOC) ?: null; }

\pg_test_functions_define(array(
	'includes/fn/bundles.php' => array('pg_bundle_refresh_all'),
	'includes/fn/price_history.php' => array('pg_price_history_record'),
	'includes/fn/base_move.php' => array('pg_base_move_record', 'pg_base_move_encode'),
	'includes/fn/base_move_catalogue.php' => array('pg_base_move_catalogue_renew'),
	'includes/fn/order_currency.php' => array(),
), __NAMESPACE__, function ($code) {
	// A function is asked for by its name outside the namespace.
	$code = preg_replace('/^\s*require_once.*$/m', '', $code);
	$code = str_replace("'pg_bundle_row_is_old'", "__NAMESPACE__ . '\\\\pg_bundle_row_is_old'", $code);

	return str_replace("function_exists('", "function_exists(__NAMESPACE__ . '\\\\", $code);
});

$story = (string) ($argv[1] ?? 'move');
define('BASE_CURRENCY_CODE', ($story === 'fraction') ? 'JPY' : 'USD');

db::$con = \pg_test_sqlite();
db::$con->exec('CREATE TABLE products (id INT, name TEXT, short_description TEXT, price INT, inventory INT, inventory_quantity INT, out_of_stock INT, backorder INT,
	bundle INT, bundle_pricing TEXT, bundle_discount_bp INT)');
db::$con->exec('CREATE TABLE product_bundle_items (bundle_id INT, product_id INT, quantity INT)');
db::$con->exec('CREATE TABLE currencies (id INT, code TEXT, base INT)');
db::$con->exec("CREATE TABLE product_price_history (id INTEGER PRIMARY KEY, product_id INT, channel TEXT, price INT, currency TEXT, changed_at INT, source TEXT)");
db::$con->exec("INSERT INTO currencies VALUES (1, 'JPY', 1)");
db::$con->exec('INSERT INTO product_bundle_items VALUES (3, 1, 2), (3, 2, 1)');
db::$con->exec("INSERT INTO product_price_history (product_id, channel, price, currency, changed_at, source) VALUES (3, 'web', 34187, 'USD', 500, 'initial'), (1, 'web', 3995, 'USD', 500, 'initial')");
// The prices as the move wrote them; the set's own is 34187 at the rate.
db::$con->exec("INSERT INTO products VALUES (1, 'Pen', '', 604600, 0, 0, 0, 0, 0, 'fixed', 0), (2, 'Chair', '', 4539700, 0, 0, 0, 0, 0, 'fixed', 0),
	(3, 'Basket', '', 5174200, 0, 0, 0, 0, 1, 'sum', 1000)");

$move = pg_base_move_record('USD', 'JPY', '151.35', 1000, array());

if ($story === 'move') {
	// The end of the catalogue's part, in the request that made the move.
	db::$text = pg_base_move_encode($move);
	pg_base_move_catalogue_renew($move);
} elseif ($story === 'import') {
	// An import that began before the move saves a pen at $50.00 after it.
	db::$text = pg_base_move_encode(array('done' => array('catalogue' => array())) + $move);
	db('UPDATE products SET price = 5000 WHERE id = 1');
	pg_price_history_record(1, 'import');
	pg_bundle_refresh_all();
	pg_price_history_record(3, 'panel');
} else {
	db::$text = '';
	pg_bundle_refresh_all();
}

echo '@@RESULT@@' . json_encode(array(
	'prices'  => array_map('intval', db_values('SELECT price FROM products ORDER BY id')),
	'history' => array_map(function ($row) { return $row['price'] . ' ' . $row['currency']; }, db_items("SELECT price, currency FROM product_price_history WHERE product_id = 3 AND source <> 'initial' ORDER BY id")),
));
