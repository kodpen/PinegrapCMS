<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Moves the day of pre-orders with pg_preorder_day_save() over an in-memory
 * SQLite database and prints the days the order lines carry after each save
 * as JSON. A process of its own, because the SQL asks the schema what it
 * holds and the test runner has none.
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

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_LINES_REFUSED', 'refused');
require __DIR__ . '/sqlite.php';

$refuse = false;
$affected = 0;

/** A statement with SQLite's words in place of MySQL's. */
function run_query($sql)
{
	global $pdo, $affected;

	$sql = trim(str_replace(array(' FOR UPDATE', 'START TRANSACTION'), array('', 'BEGIN'), $sql));

	// An UPDATE with a join: each line's day is read, then written.
	if (preg_match('/^UPDATE order_items\s+LEFT JOIN products ON (.+?)\s+SET order_items\.preorder_date = (.+?)\s+WHERE (order_items\.id IN .+)$/s', $sql, $match)) {
		$rows = $pdo->query('SELECT order_items.id, ' . $match[2] . ' AS day FROM order_items LEFT JOIN products ON ' . $match[1] . ' WHERE ' . $match[3])->fetchAll(PDO::FETCH_ASSOC);

		foreach ($rows as $row) {
			$pdo->prepare('UPDATE order_items SET preorder_date = ? WHERE id = ?')->execute(array($row['day'], $row['id']));
		}

		$affected = count($rows);

		return true;
	}

	return $pdo->query($sql);
}

function e($value) { return str_replace("'", "''", (string) $value); }
function db($sql) { return run_query($sql); }
function db_item($sql) { return run_query($sql)->fetch(PDO::FETCH_ASSOC); }
function db_items($sql) { return run_query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return run_query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $value = run_query($sql)->fetchColumn(); return ($value === false) ? null : $value; }
function db_q($sql) { global $refuse; return ($refuse && (strpos($sql, 'UPDATE order_items') === 0)) ? false : (bool) run_query($sql); }
function pg_schema_has($table, $column = null) { return !in_array($table, array('order_refunds', 'order_returns'), true); }
function pg_order_item_active_sql() { return ''; }
function pg_returns_ready() { return false; }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }
function pg_format_number($number) { return (string) $number; }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }

// mysqli_affected_rows() is PHP's own: the file is read with this in its place.
function lines_affected() { global $affected; return $affected; }

require PG_FUNCTIONS_DIR . '/includes/fn/order_list.php';
require PG_FUNCTIONS_DIR . '/includes/fn/preorder.php';
eval('?>' . str_replace('mysqli_affected_rows(db::$con)', 'lines_affected()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/preorder_day_move.php')));

$pdo = pg_test_sqlite(array(
	'CONCAT' => function () { return implode('', func_get_args()); },
	'GREATEST' => 'max',
	'LEAST' => 'min',
));

foreach (array(
	'CREATE TABLE products (id INT, bundle INT, inventory INT, inventory_quantity INT, preorder INT, preorder_date TEXT, grant_private_access INT DEFAULT 0, private_folder INT DEFAULT 0, send_to_page INT DEFAULT 0)',
	'CREATE TABLE orders (id INT, type TEXT, status TEXT, order_date INT)',
	'CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, quantity INT, shipped_quantity INT, show_shipped_quantity INT, stock_taken INT, stock_returned INT, preorder_date TEXT, access_from TEXT)',
	'CREATE TABLE order_item_components (order_item_id INT, product_id INT, quantity INT, stock_taken INT, stock_returned INT)',
) as $sql) {
	$pdo->exec($sql);
}

$day = function ($days) { return date('Y-m-d', strtotime($days . ' days')); };
$in = array();

foreach (array(-20, 10, 20, 30, 50, 70, 90) as $days) {
	$in[$day($days)] = $days;
}

$names = array();

/** A line: its product, the day it has, and what is unlike one that waits. */
function line($name, $product, $sold, $other = array(), $parts = array(), $age = 40)
{
	global $pdo, $names;

	$id = count($names) + 1;
	$names[$id] = $name;
	$pdo->exec("INSERT INTO orders VALUES ($id, 'online', 'complete', " . (time() - $age * 86400) . ")");
	$row = $other + array('quantity' => 2, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0, 'stock_taken' => 0, 'access_from' => null);
	$pdo->prepare('INSERT INTO order_items (id, order_id, ship_to_id, product_id, quantity, shipped_quantity, show_shipped_quantity, stock_taken, preorder_date, access_from) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
		->execute(array($id, $id, $id, $product, $row['quantity'], $row['shipped_quantity'], $row['show_shipped_quantity'], $row['stock_taken'], $sold, $row['access_from']));

	foreach ($parts as $part) {
		$pdo->exec("INSERT INTO order_item_components VALUES ($id, $part, 1, 0, NULL)");
	}
}

// 1 and 2 are on pre-order in 20 and 30 days, 3 is a set of both, 4 is in
// stock, 9 is a file.
foreach (array(array(1, 0, 0, 1, $day(20)), array(2, 0, 0, 1, $day(30)), array(3, 1, 0, 0, null), array(4, 0, 9, 0, null), array(9, 0, 0, 1, $day(20))) as $product) {
	$pdo->prepare('INSERT INTO products (id, bundle, inventory, inventory_quantity, preorder, preorder_date) VALUES (?, ?, 1, ?, ?, ?)')->execute($product);
}

$pdo->exec('UPDATE products SET inventory = 0, grant_private_access = 1, private_folder = 5 WHERE id = 9');

line('waits', 1, $day(20));
line('a part was given', 1, $day(20), array('stock_taken' => 1));
line('has its goods', 1, $day(20), array('stock_taken' => 2));
line('sent', 1, $day(20), array('shipped_quantity' => 2, 'show_shipped_quantity' => 1));
line('from stock', 4, null, array('stock_taken' => 2));
line('of an earlier pre-order', 1, $day(-20));
line('older than a year', 1, $day(20), array(), array(), 400);
line('a set', 3, $day(30), array(), array(1, 2));
line('another product', 2, $day(30));
line('a file', 9, $day(20));
line('a file that opened', 9, $day(20), array('access_from' => $day(-20)));

$days = function () use ($in, $names) {
	$out = array();

	foreach (db_items('SELECT id, preorder_date FROM order_items ORDER BY id') as $row) {
		$out[$names[$row['id']]] = ($row['preorder_date'] === null) ? null : $in[$row['preorder_date']];
	}

	return $out;
};
$move = function ($product, $to, $preorder = 1) use ($day) {
	$date = ($to === null) ? null : $day($to);

	return pg_preorder_day_save($product, array('preorder' => $preorder, 'preorder_date' => $date), function () use ($product, $date, $preorder) {
		db("UPDATE products SET preorder = " . $preorder . ", preorder_date = " . (($date === null) ? 'NULL' : "'" . $date . "'") . " WHERE id = " . (int) $product);
	});
};
$answer = array('sold' => $days());

$answer['later'] = array($move(1, 70), $days());
$answer['again'] = array($move(1, 70), $days());
$answer['said'] = pg_preorder_day_written();
$answer['earlier'] = array($move(1, 10), $days());
$answer['file'] = array($move(9, 50), $days());

$refuse = true;
$answer['refused'] = array($move(1, 90), $days(), $in[db_value('SELECT preorder_date FROM products WHERE id = 1')]);
$refuse = false;

$answer['taken off'] = array($move(1, null, 0), $days());
$answer['second run'] = array($move(1, 50), $days());
$answer['second run moved'] = array($move(1, 90), $days());
$thrown = false;

try {
	pg_preorder_day_save(1, array('preorder' => 1, 'preorder_date' => $day(20)), function () { throw new RuntimeException('no'); });
} catch (RuntimeException $error) {
	$thrown = !$pdo->inTransaction();
}

$answer['thrown'] = $thrown;

echo json_encode($answer);
