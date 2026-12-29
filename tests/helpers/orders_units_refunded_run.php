<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks pg_orders_units_refunded() and pg_credit_points_lines_counted() over a
 * made set of refunds and returns in an in-memory SQLite database, beside the
 * same answers put together an order at a time, for
 * tests/orders_units_refunded_test.php. Prints JSON.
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
ini_set('display_errors', '1');
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

// What the database of the run has, and whether its queries fail.
$shop = array('amount' => true, 'returns' => true, 'notes' => true, 'fails' => false, 'queries' => 0, 'longest' => 0);

// PHP 8.5 deprecates the functions the plain PDO class had for SQLite.
$sqlite = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pdo = new $sqlite('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INTEGER, refund_type TEXT, notes TEXT)");
$pdo->exec("CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INTEGER, refunded_at INTEGER, refund_amount INTEGER, exchange_order_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_return_items (id INTEGER PRIMARY KEY, return_id INTEGER, order_item_id INTEGER, quantity INTEGER, unsent_quantity INTEGER)");
$pdo->exec("CREATE INDEX refunds_order ON order_refunds (order_id)");
$pdo->exec("CREATE INDEX returns_order ON order_returns (order_id)");
$pdo->exec("CREATE INDEX items_return ON order_return_items (return_id)");

function db_items($sql)
{
	global $pdo, $shop;

	$shop['queries']++;

	if (preg_match('/ IN \(([\d,]*)\)/', $sql, $found)) {
		$shop['longest'] = max($shop['longest'], count(explode(',', $found[1])));
	}

	if ($shop['fails']) {
		return false;
	}

	// PHP 7.1 gives every column as text.
	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC));
}

function db_values($sql)
{
	$rows = db_items($sql);

	return is_array($rows) ? array_map('current', $rows) : $rows;
}

function pg_returns_ready()
{
	return $GLOBALS['shop']['returns'];
}

function pg_schema_has($table, $column = null)
{
	if ($column === 'unsent_quantity') {
		return !empty($GLOBALS['shop']['unsent']);
	}

	return ($column === 'refund_amount') ? $GLOBALS['shop']['amount'] : $GLOBALS['shop']['notes'];
}

require PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points.php';
require PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php';

function refund($order_id, $note, $type = 'refund')
{
	global $pdo;

	$pdo->prepare('INSERT INTO order_refunds (order_id, refund_type, notes) VALUES (?, ?, ?)')->execute(array($order_id, $type, $note));
}

function returned($order_id, array $units, $amount, $refunded_at = 1700000000)
{
	global $pdo;

	$pdo->prepare('INSERT INTO order_returns (order_id, refunded_at, refund_amount) VALUES (?, ?, ?)')->execute(array($order_id, $refunded_at, $amount));
	$id = (int) $pdo->lastInsertId();

	foreach ($units as $line_id => $quantity) {
		$pdo->prepare('INSERT INTO order_return_items (return_id, order_item_id, quantity) VALUES (?, ?, ?)')->execute(array($id, $line_id, $quantity));
	}

	return $id;
}

// The rule for one order, put together in PHP from its rows, a row at a time.
function one_by_one($order_id)
{
	global $pdo, $shop;

	$counts = array();

	if ($shop['returns']) {
		foreach ($pdo->query("SELECT i.order_item_id, i.quantity, r.refund_amount FROM order_returns r JOIN order_return_items i ON i.return_id = r.id
			WHERE r.order_id = " . (int) $order_id . " AND r.refunded_at > 0 ORDER BY i.order_item_id") as $row) {
			$kind = ($shop['amount'] && ((int) $row['refund_amount'] === 0)) ? 'recorded' : 'returned';
			$counts[(int) $row['order_item_id']][$kind] = ($counts[(int) $row['order_item_id']][$kind] ?? 0) + (int) $row['quantity'];
		}
	}

	if ($shop['notes']) {
		foreach ($pdo->query("SELECT notes FROM order_refunds WHERE order_id = " . (int) $order_id . " AND refund_type = 'refund' ORDER BY id") as $row) {
			foreach (pg_credit_points_screen_noted(array($row['notes'])) as $line_id => $quantity) {
				$counts[$line_id]['refunded'] = ($counts[$line_id]['refunded'] ?? 0) + $quantity;
			}
		}
	}

	return array_map(function ($count) {
		$recorded = $count['recorded'] ?? 0;

		return array('refunded' => $count['refunded'] ?? 0, 'returned' => ($count['returned'] ?? 0) + $recorded, 'recorded' => $recorded);
	}, $counts);
}

// By line, in the lines' own order: [order, [line, refunded, returned, recorded], …].
function listed(array $orders)
{
	ksort($orders);
	$out = array();

	foreach ($orders as $order_id => $lines) {
		$row = array($order_id);

		foreach ($lines as $line_id => $units) {
			$row[] = array_merge(array($line_id), array($units['refunded'], $units['returned'], $units['recorded']));
		}

		$out[] = $row;
	}

	return $out;
}

function asked(callable $work)
{
	global $shop;

	$shop['queries'] = 0;
	$answer = $work();

	return array($answer, $shop['queries']);
}

// 1: several returns, one line in two of them. 2: a refund by lines, then a
// return recorded with 0 of the same line. 3: a cancel's row. 4: a return not
// refunded. 5: an invoiced order noted before the points-lines marker. 6: an
// invoiced order with it. 7: nothing. 8: the shipping alone. 9: a refund with
// no note, a note without lines. 10: two refunds by lines, the later line first.
returned(1, array(12 => 1, 11 => 2), 500);
returned(1, array(11 => 1), 300);
returned(1, array(11 => 1, 13 => 1), 0);
refund(2, 'Reward points taken back: 40 lines:21=2');
$recorded = returned(2, array(21 => 2), 0);
refund(3, 'lines:31=1', 'cancel');
returned(4, array(41 => 1), 0, 0);
refund(5, 'lines@77:1=2');
refund(6, 'lines@77:1=2 points-lines:61=2');
refund(8, 'lines:-1=1');
refund(9, null);
refund(9, 'By phone');
refund(10, 'lines:102=1');
refund(10, 'lines:101=1,102=2');

$few = range(1, 10);
$out = array();
list($answer, $out['few_queries']) = asked(function () use ($few) { return pg_orders_units_refunded($few); });
$out['few'] = listed($answer);
$out['twice'] = (listed(pg_orders_units_refunded(array_merge($few, $few, array('1', '2')))) === $out['few']);
$out['empty'] = asked(function () { return pg_orders_units_refunded(array()); });
$out['one'] = asked(function () { return pg_credit_points_lines_counted('2'); });
$out['one_except'] = asked(function () use ($recorded) { return pg_credit_points_lines_counted(2, $recorded); });
$out['one_none'] = asked(function () { return pg_credit_points_lines_counted(7); });

$shop['fails'] = true;
$out['failed'] = array(pg_orders_units_refunded($few), pg_credit_points_lines_counted(1));
$shop['fails'] = false;

// 1,200 orders: every third with a return, every fourth with a refund by lines.
$pdo->beginTransaction();

for ($order_id = 1001; $order_id <= 2200; $order_id++) {
	$line = $order_id * 10;

	if ($order_id % 3 === 0) {
		returned($order_id, array($line + 1 => 1, $line => 2), ($order_id % 2) * 100, ($order_id % 15) ? 1700000000 : 0);
		returned($order_id, array($line => 1), ($order_id % 5) * 100);
	}

	if ($order_id % 4 === 0) {
		refund($order_id, 'lines:' . ($line + 2) . '=1,' . $line . '=' . (1 + $order_id % 3), ($order_id % 7) ? 'refund' : 'cancel');
	}
}

$pdo->commit();

$many = range(1, 2200);
shuffle($many);

foreach (array('all', 'amount', 'returns', 'notes') as $missing) {
	if ($missing !== 'all') {
		$shop[$missing] = false;
	}

	$shop['longest'] = 0;
	list($answer, $queries) = asked(function () use ($many) { return pg_orders_units_refunded($many); });
	$expected = array_filter(array_combine($many, array_map('one_by_one', $many)));
	$out['many'][$missing] = array('orders' => count($answer), 'same' => (listed($answer) === listed($expected)), 'queries' => $queries, 'longest' => $shop['longest']);

	if ($missing !== 'all') {
		$shop[$missing] = true;
	}
}

// The returns keep their units that never left: one with money and one
// without; the order beside it kept nothing.
$shop['unsent'] = true;
$pdo->exec("UPDATE order_return_items SET unsent_quantity = 1 WHERE order_item_id = 11 AND return_id IN (SELECT id FROM order_returns WHERE order_id = 1 AND refund_amount != 500)");
$out['unsent'] = pg_orders_units_refunded(array(1, 2));

echo json_encode($out);
