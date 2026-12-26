<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks pg_preorder_out_lately() over an in-memory SQLite database of many
 * shapes, beside the question as it was asked before the latest day sold was
 * kept, and prints what differed and which statements ran as JSON. A process
 * of its own, because the test runner has the real db_*().
 *
 * Not a test file.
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
date_default_timezone_set('Europe/Amsterdam');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require __DIR__ . '/sqlite.php';

$pdo = pg_test_sqlite(array('GREATEST' => function () { return max(func_get_args()); }));
$asked = array();
$missing = array();

function run_query($sql)
{
	global $pdo, $asked;

	$asked[] = preg_replace('/\s+/', ' ', trim($sql));
	$sql = strtr($sql, array(
		'STRAIGHT_JOIN' => 'INNER JOIN',
		'INSERT IGNORE' => 'INSERT OR IGNORE',
	));

	// An older SQLite has no upsert: the row that is there is updated, or a
	// new one goes in.
	if (preg_match("/^(INSERT INTO config_text .*VALUES \\('(\w+)', ('[^']*')\\)) ON DUPLICATE KEY UPDATE (.+)$/", $sql, $found)) {
		$there = $pdo->query("SELECT COUNT(*) FROM config_text WHERE name = '" . $found[2] . "'")->fetchColumn();
		$sql = ((int) $there > 0)
			? 'UPDATE config_text SET ' . str_replace('VALUES(value)', $found[3], $found[4]) . " WHERE name = '" . $found[2] . "'"
			: $found[1];
	}

	return $pdo->query($sql);
}

function e($value) { return str_replace("'", "''", (string) $value); }
function db_value($sql) { $value = run_query($sql)->fetchColumn(); return ($value === false) ? null : $value; }
function db_item($sql) { return run_query($sql)->fetch(PDO::FETCH_ASSOC); }
function db_items($sql) { return run_query($sql)->fetchAll(PDO::FETCH_ASSOC); }

function db_q($sql, $params = array())
{
	foreach ($params as $value) {
		$sql = substr_replace($sql, ($value === null) ? 'NULL' : "'" . e($value) . "'", strpos($sql, '?'), 1);
	}

	return (bool) run_query($sql);
}

function pg_schema_has($table, $column = null)
{
	global $missing;

	return !in_array($table, $missing, true) && !in_array($table . '.' . $column, $missing, true)
		&& !in_array($table, array('product_bundles', 'bundle_items', 'product_stock', 'stock_locations'), true);
}

function pg_bundles_ready() { return false; }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }

require PG_FUNCTIONS_DIR . '/includes/fn/preorder.php';

/** The question as it was: the products, then a year of orders. */
function former_out($days, $ready_days, $now)
{
	$since = date('Y-m-d', $now - $ready_days * 86400);

	return db_value("SELECT 1 FROM products WHERE preorder_date >= '" . $since . "' LIMIT 1")
		|| db_value("SELECT 1 FROM orders INNER JOIN order_items ON order_items.order_id = orders.id
			WHERE CAST(orders.order_date AS INTEGER) >= " . ($now - 365 * 86400) . " AND CAST(orders.order_date AS INTEGER) < " . ($now - $days * 86400) . "
				AND orders.status IN ('complete', 'exported') AND order_items.preorder_date >= '" . $since . "' LIMIT 1");
}

$pdo->exec('CREATE TABLE products (id INT, inventory INT, inventory_quantity INT, preorder INT, preorder_date TEXT, preorder_limit INT)');
$pdo->exec('CREATE TABLE orders (id INT, status TEXT, order_date INT)');
$pdo->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, preorder_date TEXT)');
$pdo->exec('CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)');

function shop_empty()
{
	global $pdo;

	foreach (array('products', 'orders', 'order_items', 'config_text') as $table) {
		$pdo->exec('DELETE FROM ' . $table);
	}

	pg_preorder_out_forget();
}

function shop_order($id, $status, $date, $day)
{
	global $pdo;

	$pdo->exec('INSERT INTO orders VALUES (' . (int) $id . ", '" . $status . "', " . (int) $date . ')');
	$pdo->exec('INSERT INTO order_items (order_id, product_id, preorder_date) VALUES (' . (int) $id . ', 1, ' . (($day === null) ? 'NULL' : "'" . $day . "'") . ')');

	return (int) $pdo->lastInsertId();
}

/** How many statements since the last call read this. */
function asked_of($part)
{
	global $asked;

	return count(array_filter($asked, function ($sql) use ($part) { return strpos($sql, $part) !== false; }));
}

$now = mktime(12, 0, 0, 4, 20, 2027);
$at = function ($days) use ($now) { return date('Y-m-d', $now - $days * 86400); };
$result = array('shapes' => 0, 'yes' => 0, 'wrong' => array());

// One order and one product, every edge of every bound.
foreach (array(array(30, 30), array(60, 3), array(90, 90)) as $asks) {
	list($days, $ready_days) = $asks;
	$days_of_line = array(null, $at(700), $at($ready_days + 1), $at($ready_days), $at($ready_days - 1), $at(0), $at(-40));

	foreach ($days_of_line as $line_day) {
		foreach (array(null, $at($ready_days + 1), $at($ready_days), $at(-40)) as $product_day) {
			foreach (array('incomplete', 'complete', 'exported', 'cancelled') as $status) {
				foreach (array(365, $days) as $edge) {
					foreach (array(-1, 0, 1) as $off) {
						foreach (array(array(), array('config_text')) as $missing) {
							shop_empty();
							$pdo->exec('INSERT INTO products VALUES (1, 0, 0, 0, ' . (($product_day === null) ? 'NULL' : "'" . $product_day . "'") . ', NULL)');
							shop_order(1, $status, $now - $edge * 86400 + $off, $line_day);

							$former = former_out($days, $ready_days, $now);

							// The first question of a site, one that finds the
							// day kept, and one inside the same request.
							$answers = array(pg_preorder_out_lately($days, $ready_days, $now), pg_preorder_out_lately($days, $ready_days, $now));
							pg_preorder_out_forget();
							$answers[] = pg_preorder_out_lately($days, $ready_days, $now);
							$result['shapes']++;
							$result['yes'] += $former ? 1 : 0;

							if ($answers !== array($former, $former, $former)) {
								$result['wrong'][] = array($asks, $line_day, $product_day, $status, $edge, $off, $missing);
							}
						}
					}
				}
			}
		}
	}
}

// Shops that go on selling, cancelling, deleting and ending pre-orders by
// hand; every question is a request of its own, days apart.
$missing = array();
mt_srand(7);

for ($shop = 0; $shop < 40; $shop++) {
	shop_empty();
	$pdo->exec('INSERT INTO products VALUES (1, 0, 0, 0, NULL, NULL)');
	$clock = $now;

	for ($step = 1; $step <= 25; $step++) {
		$clock += mt_rand(0, 20) * 86400 + mt_rand(0, 9000);
		$does = mt_rand(0, 5);

		if ($does <= 1) {
			$pdo->exec("UPDATE products SET preorder = 1, preorder_date = '" . date('Y-m-d', $clock + mt_rand(1, 120) * 86400) . "'");
		} elseif ($does === 2) {
			$pdo->exec('UPDATE products SET preorder = 0, preorder_date = NULL');
		} elseif ($does === 3) {
			$pdo->exec("UPDATE orders SET status = 'cancelled' WHERE id = " . mt_rand(1, $step));
		} elseif (($does === 4) && (mt_rand(0, 3) === 0)) {
			$pdo->exec('DELETE FROM order_items WHERE order_id = ' . mt_rand(1, $step));
		}

		pg_preorder_line_store(shop_order($step, 'complete', $clock, null), 1, date('Y-m-d', $clock));

		foreach (array(array(30, 30), array(60, 3), array(90, 90)) as $asks) {
			$former = former_out($asks[0], $asks[1], $clock);
			pg_preorder_out_forget();
			$result['shapes']++;
			$result['yes'] += $former ? 1 : 0;

			if (pg_preorder_out_lately($asks[0], $asks[1], $clock) !== $former) {
				$result['wrong'][] = array('shop', $shop, $step, $asks);
			}
		}
	}
}

// What a shop that never sold one is asked: its lines once and never again.
shop_empty();
shop_order(1, 'complete', $now - 100 * 86400, null);
$asked = array();
pg_preorder_out_lately(90, 90, $now);
$result['first'] = array(asked_of('MAX(preorder_date)'), asked_of('JOIN orders'));
pg_preorder_out_forget();
$asked = array();
pg_preorder_out_lately(90, 90, $now);
$result['later'] = array(asked_of('order_items'), count($asked));
$asked = array();
pg_preorder_out_lately(90, 90, $now + 40);
$result['same request'] = count($asked);
pg_preorder_out_lately(90, 90, $now + 61);
$result['a minute on'] = count($asked);
$asked = array();
pg_preorder_out_lately(30, 90, $now + 61);
$result['other days'] = count($asked);

// A sale made while another request reads the lines: that one keeps what it
// found, the sale's own day stands beside it.
shop_empty();
$pdo->exec("INSERT INTO products VALUES (1, 0, 0, 1, '" . $at(-10) . "', NULL)");
$line = shop_order(1, 'complete', $now - 100 * 86400, null);
$before = pg_preorder_line_store($line, 1, $at(100));
$pdo->exec("INSERT INTO config_text VALUES ('preorder_day_found', '1970-01-01')");
$pdo->exec('UPDATE products SET preorder = 0, preorder_date = NULL');
$result['sold meanwhile'] = array($before, pg_preorder_out_lately(90, 90, $now));

// The next line of the day writes no row that others wait for; an answer
// of the same request is forgotten; an earlier day lowers nothing.
$pdo->exec("UPDATE products SET preorder = 1, preorder_date = '" . $at(-10) . "'");
$asked = array();
pg_preorder_line_store(shop_order(2, 'complete', $now, null), 1, $at(0));
$result['notes again'] = asked_of('INSERT INTO config_text');
$result['kept after a sale'] = count(pg_preorder_out_kept());
$asked = array();
pg_preorder_day_sold_note($at(5));
$result['earlier day'] = array(asked_of('INSERT'), pg_preorder_day_sold_last());
$asked = array();
$pdo->exec("UPDATE products SET preorder_date = '" . $at(-30) . "'");
pg_preorder_line_store(shop_order(3, 'complete', $now, null), 1, $at(0));
$noted = array_keys(array_filter($asked, function ($sql) { return strpos($sql, 'INSERT INTO config_text') === 0; }));
$stored = array_keys(array_filter($asked, function ($sql) { return strpos($sql, 'UPDATE order_items') === 0; }));
$result['later day'] = array(pg_preorder_day_sold_last(), $noted && $stored && ($noted[0] < $stored[0]));

// Before the upgrade the days are the reader's own and nothing is asked.
$missing = array('order_items.preorder_date');
pg_preorder_out_forget();
$asked = array();
$result['before the upgrade'] = array(pg_preorder_order_days(90, 90, $now), pg_preorder_order_waiting_since_sql(30, $now), count($asked));

echo json_encode($result);
