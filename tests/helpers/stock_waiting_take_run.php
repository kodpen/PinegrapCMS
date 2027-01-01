<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Gives a waiting order line its units (pg_stock_waiting_take()) over an
 * in-memory SQLite copy of its tables, cut off at every statement in turn and
 * asked again, and prints as JSON where the units are. A process of its own,
 * because the stand-ins take names the test runner has.
 * Usage: php stock_waiting_take_run.php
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

class Cut extends Exception {}
class S { public static $pdo; public static $calls = 0; public static $cut_at = 0; }

function run_sql($sql)
{
	if (++S::$calls === S::$cut_at) {
		throw new Cut();
	}

	return S::$pdo->query(preg_replace(array('/\s+FOR UPDATE/', '/START TRANSACTION/'), array('', 'BEGIN'), $sql));
}

function db($sql) { run_sql($sql); }
function db_value($sql) { $value = run_sql($sql)->fetchColumn(); return $value; }
function pg_log_lang($text) { return ''; }
// The line gave its units back before (pg_stock_put_back_record()).
function pg_stock_returned_ready($table) { return true; }
function pg_stock_returned_taken_sql($units) { return 'stock_returned = stock_returned - ' . $units; }
function pg_stock_sale_amount($units, $at_location) { return min($units, $at_location); }

// The writer, which leaves the transaction to its caller.
function pg_stock_change_from_row($product_id, $location_id, $delta_for, $reason, $ref, array $options = array())
{
	if (($options['transaction'] ?? true) !== false) {
		throw new Exception('a transaction of its own');
	}

	$delta = $delta_for((int) db_value('SELECT inventory_quantity FROM products WHERE id = 4'));
	db('UPDATE products SET inventory_quantity = inventory_quantity + (' . $delta . ') WHERE id = 4');

	return array('ok' => true, 'delta' => $delta);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

function fresh($status = 'complete', $stock = 5)
{
	S::$pdo = new PDO('sqlite::memory:');
	S::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	S::$calls = 0;

	foreach (array(
		'CREATE TABLE products (id INT, inventory_quantity INT)',
		'CREATE TABLE orders (id INT, status TEXT)',
		'CREATE TABLE order_items (id INT, order_id INT, stock_taken INT, stock_returned INT)',
		'INSERT INTO products VALUES (4, ' . $stock . ')',
		"INSERT INTO orders VALUES (1, '" . $status . "')",
		'INSERT INTO order_items VALUES (7, 1, 0, 5)',
	) as $sql) {
		S::$pdo->exec($sql);
	}
}

// Units given, in the stock and on the line.
function take($taken = 0)
{
	$given = pg_stock_waiting_take(4, array('row_table' => 'order_items', 'row_id' => 7, 'taken' => $taken, 'location_id' => 0, 'order_number' => '100'), 2);

	return array_merge(array($given), units());
}

function units()
{
	return array_map('intval', S::$pdo->query('SELECT (SELECT inventory_quantity FROM products), (SELECT stock_taken FROM order_items)')->fetch(PDO::FETCH_NUM));
}

fresh();
$out = array('whole' => take());
$calls = S::$calls;
$out['still back'] = (int) S::$pdo->query('SELECT stock_returned FROM order_items')->fetchColumn();
fresh('cancelled');
$out['cancelled'] = take();
fresh();
$out['taken meanwhile'] = take(1);
fresh('complete', 0);
$out['none there'] = take();
$out['cut'] = array();

for ($at = 1; $at <= $calls; $at++) {
	fresh();
	S::$cut_at = $at;

	try {
		take();
	} catch (Cut $cut) {
		// The connection goes with the process and takes its transaction along.
		if ($at > 1) {
			S::$pdo->exec('ROLLBACK');
		}
	}

	S::$cut_at = 0;
	$out['cut'][] = implode(' ', units());
}

echo json_encode($out);
