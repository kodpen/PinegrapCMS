<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks pg_preorder_address_waits_sql() and pg_preorder_sold_sql() of
 * addresses whose lines were sent or refunded, over an in-memory SQLite
 * database, and prints the answers as JSON. A process of its own, because
 * the SQL asks the schema what it holds and the test runner has none.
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

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require __DIR__ . '/sqlite.php';

function e($value) { return str_replace("'", "''", (string) $value); }
function pg_schema_has($table, $column = null) { return true; }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function pg_returns_ready() { return true; }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }

require PG_FUNCTIONS_DIR . '/includes/fn/order_list.php';
require PG_FUNCTIONS_DIR . '/includes/fn/preorder.php';

$pdo = pg_test_sqlite(array(
	'CONCAT' => function () { return implode('', func_get_args()); },
	'GREATEST' => 'max',
	'LEAST' => 'min',
));

foreach (array(
	'CREATE TABLE products (id INT, bundle INT, inventory INT, inventory_quantity INT, preorder INT, preorder_date TEXT)',
	'CREATE TABLE orders (id INT, status TEXT)',
	'CREATE TABLE ship_tos (id INT)',
	'CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, quantity INT, shipped_quantity INT, stock_taken INT, stock_returned INT, preorder_date TEXT)',
	'CREATE TABLE order_item_components (order_item_id INT, product_id INT, quantity INT, stock_taken INT, stock_returned INT)',
	'CREATE TABLE order_refunds (order_id INT, refund_type TEXT, notes TEXT)',
	'CREATE TABLE order_returns (id INTEGER PRIMARY KEY, refunded_at INT, received_at INT, status TEXT, refund_amount INT DEFAULT 300, exchange_order_id INT DEFAULT 0)',
	'CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT, unsent_quantity INT NULL)',
	// 1 the game, not out yet; 2 the extra, in stock; 3 a set of two games; 4 another, out in autumn.
	"INSERT INTO products VALUES (1, 0, 1, 0, 1, '2027-05-15'), (2, 0, 1, 50, 0, NULL), (3, 1, 0, 0, 0, NULL), (4, 0, 1, 0, 1, '2027-09-01')",
) as $sql) {
	$pdo->exec($sql);
}

/** An order of lines: product, quantity, sent, refunded, returned units, units taken from the stock (a set's: of its part). */
function left_order(array $lines)
{
	global $pdo;
	static $id = 0;

	$id++;
	$pdo->exec("INSERT INTO orders VALUES ($id, 'complete')");
	$pdo->exec("INSERT INTO ship_tos VALUES ($id)");

	foreach ($lines as $line) {
		list($product, $quantity, $sent, $refunded, $returned, $taken) = $line + array(0, 0, 0, 0, 0, ($line[0] === 2) ? $line[1] : 0);
		$pdo->exec("INSERT INTO order_items (order_id, ship_to_id, product_id, quantity, shipped_quantity, stock_taken, preorder_date)
			VALUES ($id, $id, $product, $quantity, $sent, " . (($product === 3) ? 0 : $taken) . ", " . (($product === 2) ? 'NULL' : "'2027-05-15'") . ")");
		$item = (int) $pdo->lastInsertId();

		if ($product === 3) {
			$pdo->exec("INSERT INTO order_item_components VALUES ($item, 1, 2, $taken, NULL)");
		}

		if ($refunded) {
			$pdo->exec("INSERT INTO order_refunds VALUES ($id, 'refund', 'lines:$item=$refunded')");
		}

		if ($returned) {
			$pdo->exec("INSERT INTO order_returns (refunded_at, received_at, status) VALUES (1, 1, 'refunded')");
			$pdo->exec("INSERT INTO order_return_items (return_id, order_item_id, quantity) VALUES (" . (int) $pdo->lastInsertId() . ", $item, $returned)");
		}
	}

	return $id;
}

$game = array(1, 1);
$answer = array('waits' => array(), 'sold' => array());

foreach (array(
	'game alone' => array($game),
	'game and extra' => array($game, array(2, 1)),
	'extra sent' => array($game, array(2, 1, 1)),
	'extra refunded' => array($game, array(2, 1, 0, 1)),
	'extra sent in part' => array($game, array(2, 3, 1)),
	'extra part sent, rest refunded' => array($game, array(2, 3, 1, 2)),
	'a sent extra came back, one is left' => array($game, array(2, 2, 1, 0, 1)),
	'extra alone' => array(array(2, 1)),
	'both sent' => array(array(1, 1, 1), array(2, 1, 1)),
	'one of three refunded, two came' => array(array(1, 3, 0, 1, 0, 2)),
	'one of three refunded, one came' => array(array(1, 3, 0, 1, 0, 1)),
	'one sent, one refunded, the last is here' => array(array(1, 3, 1, 1, 0, 2)),
	'one sent and returned, two to come' => array(array(1, 3, 1, 0, 1, 1)),
	'refunded and returned unsent, two came' => array(array(1, 3, 0, 1, 1, 2)),
	'one of two sets refunded, the other is here' => array(array(3, 2, 0, 1, 0, 2)),
	'one of two sets refunded, half of the other came' => array(array(3, 2, 0, 1, 0, 1)),
) as $name => $lines) {
	$answer['waits'][$name] = (bool) $pdo->query('SELECT ' . pg_preorder_address_waits_sql('2027-01-10', '') . ' FROM ship_tos WHERE id = ' . left_order($lines))->fetchColumn();
}

foreach (array(
	'both wait' => array($game, array(4, 1)),
	'the later one refunded' => array($game, array(4, 1, 0, 1)),
	'the extra refunded, never sent' => array($game, array(2, 1, 0, 1)),
	'the extra is to be sent' => array($game, array(2, 1)),
	'one of two extras refunded' => array($game, array(2, 2, 0, 1)),
) as $name => $lines) {
	$wait = pg_preorder_address_wait(left_order($lines), '2027-01-10');
	$answer['wait'][$name] = array($wait['day'], $wait['all']);
}

foreach (array(
	'two games' => array(array(1, 2)),
	'one of two refunded' => array(array(1, 2, 0, 1)),
	'both refunded' => array(array(1, 2, 0, 2)),
	'both sent, one refunded' => array(array(1, 2, 2, 1)),
	'refunded and returned' => array(array(1, 2, 0, 1, 1)),
	'a set of two, refunded' => array(array(3, 1, 0, 1)),
) as $name => $lines) {
	$pdo->exec("UPDATE orders SET status = 'cancelled'");
	left_order($lines);
	$answer['sold'][$name] = 0;

	foreach (pg_preorder_sold_sql(1, '2027-01-10', array('returns' => true, 'refunds' => true, 'parts' => true)) as $query) {
		$answer['sold'][$name] += (int) $pdo->query($query)->fetchColumn();
	}
}

echo json_encode($answer);
