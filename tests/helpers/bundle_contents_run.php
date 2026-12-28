<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the contents of a set with pg_bundle_contents_of() and with
 * pg_bundle_items_of(), what a sale takes, over an in-memory SQLite copy of
 * their tables, and prints both as JSON with the number of queries. A
 * process of its own, because the stand-ins take names the test runner has.
 * Usage: php bundle_contents_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

class S { public static $pdo; public static $queries = 0; }

function db_items($sql)
{
	S::$queries++;

	return S::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function pg_schema_has($table, $column = '') { return true; }

require PG_FUNCTIONS_DIR . '/includes/fn/bundles.php';

S::$pdo = new PDO('sqlite::memory:');
S::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
S::$pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT, address_name TEXT, image_name TEXT, price INTEGER,
	enabled INTEGER, recycled INTEGER, inventory INTEGER DEFAULT 1, inventory_quantity INTEGER DEFAULT 9, backorder INTEGER DEFAULT 0,
	bundle INTEGER DEFAULT 0, selection_type TEXT DEFAULT '', gift_card INTEGER DEFAULT 0, recurring INTEGER DEFAULT 0)");
foreach (pg_product_gift_kinds() as $rule) {
	foreach ($rule['columns'] as $column) {
		if (!in_array($column, array('gift_card', 'recurring'), true)) S::$pdo->exec('ALTER TABLE products ADD COLUMN ' . $column . " TEXT DEFAULT ''");
	}
}

S::$pdo->exec("CREATE TABLE product_bundle_items (id INTEGER PRIMARY KEY, bundle_id INTEGER, product_id INTEGER, quantity INTEGER, sort_order INTEGER)");
S::$pdo->exec("INSERT INTO products (id, name, short_description, address_name, image_name, price, enabled, recycled) VALUES
	(1, 'ON', 'On', 'on', 'on.jpg', 100, 1, 0), (2, 'OFF', 'Off', 'off', 'off.jpg', 200, 0, 0), (3, 'BIN', 'Bin', 'bin', 'bin.jpg', 300, 0, 1)");
// Product 4 is a part whose own row is gone.
S::$pdo->exec("INSERT INTO product_bundle_items (bundle_id, product_id, quantity, sort_order) VALUES (9, 3, 6, 3), (9, 2, 4, 2), (9, 1, 2, 1), (9, 4, 1, 4)");

$contents = pg_bundle_contents_of(array(9));
$queries = S::$queries;

echo json_encode(array('contents' => $contents, 'queries' => $queries, 'sold' => pg_bundle_items_of(array(9))));
