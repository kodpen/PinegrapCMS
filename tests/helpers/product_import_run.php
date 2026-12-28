<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Imports a small file with the rows of includes/fn/product_import_run.php
 * over an in-memory SQLite copy of its tables, cut off at every statement and
 * every line of the log in turn, continues it or gives it up, and prints as
 * JSON how each ended. A process of its own, because the stand-ins take names
 * the test runner has. Usage: php product_import_run.php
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
class S { public static $pdo; public static $calls = 0; public static $cut_at = 0; public static $queue = array(); public static $bundles = 0; }

// One step of the server; the one it is cut at does not happen.
function step()
{
	if (++S::$calls === S::$cut_at) {
		throw new Cut();
	}
}

function run_sql($sql)
{
	step();
	$sql = str_replace(array(' FOR UPDATE', 'START TRANSACTION'), array('', 'BEGIN'), $sql);

	return S::$pdo->query($sql);
}

function e($text) { return str_replace("'", "''", (string) $text); }
function db($sql) { run_sql($sql); }
function db_values($sql) { return run_sql($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : false; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return (string) $text; }
function output_error($text) { throw new Exception($text); }
function pg_audit_request_id() { return 'request'; }
function pg_schema_has($table) { return true; }
function pg_config_text_save($name, $value) { db(($value === '') ? "DELETE FROM config_text WHERE name = '" . e($name) . "'" : "REPLACE INTO config_text VALUES ('" . e($name) . "', '" . e($value) . "')"); }
function pg_stock_has_locations() { return false; }
function pg_price_history_flush() { db("INSERT INTO history SELECT id, price FROM products WHERE price <> COALESCE((SELECT h.price FROM history h WHERE h.product_id = products.id ORDER BY h.rowid DESC LIMIT 1), -1)"); }
function pg_bundles_ready() { return true; }

// The bundle's price is written first and its history after it.
function pg_bundle_refresh_all()
{
	S::$bundles++;

	if (db_value("SELECT price FROM products WHERE id = 1") !== db_value("SELECT price FROM products WHERE id = 2")) {
		db("UPDATE products SET price = (SELECT p.price FROM products p WHERE p.id = 1) WHERE id = 2");
		pg_price_history_record(array(2), 'panel');
		S::$queue[2] = true;
	}
}

function pg_price_history_record($ids, $source)
{
	foreach ($ids as $id) {
		db("INSERT INTO history SELECT id, price FROM products WHERE id = " . (int) $id . " AND price <> COALESCE((SELECT h.price FROM history h WHERE h.product_id = products.id ORDER BY h.rowid DESC LIMIT 1), -1)");
	}
}

function pg_marketplace_products_changed($ids) { foreach ($ids as $id) { step(); S::$queue[$id] = true; } }
function pg_ignore_user_abort($on) {}
function pg_csv_open_message($kind) { return 'full'; }
function pg_stream_write_all($handle, $text) { step(); return fwrite($handle, $text) === strlen($text); }
function pg_file_write_whole($path, $text) { return file_put_contents($path, $text) !== false; }

// Goods for the orders that wait, as the real one gives them: a line takes
// only what it still lacks.
function pg_stock_give_waiting($product_id, $before)
{
	$stock = (int) db_value("SELECT stock FROM products WHERE id = '" . (int) $product_id . "'");

	if ($stock <= $before) {
		return;
	}

	$units = min($stock, (int) db_value("SELECT asked - taken FROM waiting WHERE product_id = '" . (int) $product_id . "'"));
	db('BEGIN');
	db("UPDATE products SET stock = stock - " . $units . " WHERE id = '" . (int) $product_id . "'");
	db("UPDATE waiting SET taken = taken + " . $units . " WHERE product_id = '" . (int) $product_id . "'");
	db('COMMIT');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_import_run.php');

function fresh()
{
	S::$pdo = new PDO('sqlite::memory:');
	S::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	S::$queue = array();
	S::$bundles = 0;
	S::$calls = 0;

	foreach (array(
		'CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)',
		'CREATE TABLE products (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, price INT, stock INT, bundle INT DEFAULT 0)',
		'CREATE TABLE product_bundle_items (bundle_id INT, product_id INT)',
		'CREATE TABLE history (product_id INT, price INT)',
		'CREATE TABLE moves (product_id INT, stock INT)',
		'CREATE TABLE waiting (product_id INT, asked INT, taken INT)',
		"INSERT INTO products VALUES (1, 'OLD', 100, 0, 0), (2, 'SET', 100, 0, 1)",
		'INSERT INTO product_bundle_items VALUES (2, 1)',
		'INSERT INTO history VALUES (1, 100), (2, 100)',
		'INSERT INTO waiting VALUES (1, 2, 0)',
	) as $sql) {
		S::$pdo->exec($sql);
	}
}

// One request of the import, as import_products.php does it.
function request($token, $answer, $run_id = 'first')
{
	$run = array('answer' => $answer, 'refusal' => '', 'token' => $token, 'lock' => pg_list_run_lock($token), 'head' => ($answer === 'go')
		? pg_list_run_head($token)
		: array('kind' => 'products', 'user_id' => 74, 'name' => 'p.csv', 'columns' => array(), 'total' => 0, 'date_format' => '', 'post' => array(), 'run' => $run_id));
	$rows = array(2 => array('NEW', 5, 3), 3 => array('OLD', 250, 7), 4 => array('NEW', 6, 3), 5 => array('BAD', 'x', 1), 6 => array('LAST', 9, 0));

	try {
		$refusal = pg_list_run_begin($run, $rows, array(0, 1, 2), array('problems' => array()));

		if ($refusal !== '') {
			throw new Exception($refusal);
		}

		$rows_bad = array();
		$product_rows = array();
		$marketplace_product_ids = array();
		$added = 0;
		$updated = 0;
		$kept = array('rows_bad' => &$rows_bad, 'product_rows' => &$product_rows, 'marketplace_product_ids' => &$marketplace_product_ids, 'added' => &$added, 'updated' => &$updated);
		pg_product_run_begin($run, $kept);

		while ($entry = pg_product_run_next($run, $kept)) {
			list($name, $price, $stock) = $entry['cells'];

			if (!is_numeric($price)) {
				$rows_bad[] = $entry['line'] . ' (' . $name . ')';
				continue;
			}

			$id = (int) db_value("SELECT id FROM products WHERE name = '" . $name . "'");
			$before = null;
			pg_product_run_write($run, $id);

			if ($id) {
				$before = (int) db_value("SELECT stock FROM products WHERE id = '" . $id . "'");
				db("UPDATE products SET price = '" . $price . "', stock = '" . $stock . "' WHERE id = '" . $id . "'");
				$marketplace_product_ids[] = $id;
				$updated++;
			} else {
				db("INSERT INTO products (name, price, stock) VALUES ('" . $name . "', '" . $price . "', '" . $stock . "')");
				$id = (int) S::$pdo->lastInsertId();
				$added++;
			}

			// The stock's own line, which a row done over would write again.
			db("INSERT INTO moves VALUES ('" . $id . "', '" . $stock . "')");
			$product_rows += array($id => $entry['line']);
			pg_product_run_commit($run, $kept, $id, $before);
		}

		pg_product_run_pay($marketplace_product_ids, $run['resumed']);
		$result = array($rows_bad, $product_rows, $marketplace_product_ids, $added, $updated, $run['totals']['problems']);
		pg_list_run_delete($token);

		return $result;
	} finally {
		foreach (array('log', 'rows', 'lock') as $handle) {
			if (!empty($run[$handle]) && is_resource($run[$handle])) {
				fclose($run[$handle]);
			}
		}
	}
}

// The connection goes with the request and takes an open row along. SQLite
// tells whether there is one only by trying.
function dropped()
{
	try {
		S::$pdo->exec('ROLLBACK');
	} catch (PDOException $none) {
		// No row was open.
	}
}

function stands()
{
	$tables = array();

	foreach (array('products', 'history', 'moves', 'waiting', 'config_text') as $table) {
		$tables[$table] = array_map(function ($row) {
			return implode('|', $row);
		}, S::$pdo->query('SELECT * FROM ' . $table)->fetchAll(PDO::FETCH_NUM));
	}

	ksort(S::$queue);

	return array($tables, array_keys(S::$queue), S::$bundles > 0);
}

$token = substr(hash('sha256', 'product_import_run ' . getmypid()), 0, 32);
pg_list_run_directory();
fresh();
S::$cut_at = 0;
$whole = array(request($token, 'new'), stands());
$calls = S::$calls;
$out = array('whole' => $whole, 'calls' => $calls, 'gone on' => array(), 'cut twice' => array(), 'sold meanwhile' => array(), 'given up' => array(), 'begun again' => array());

for ($at = 1; $at <= $calls; $at++) {
	foreach (array('gone on', 'cut twice', 'sold meanwhile', 'given up', 'begun again') as $kind) {
		fresh();
		S::$cut_at = $at;

		try {
			request($token, 'new');
			$out[$kind][] = 'not cut at ' . $at;
			continue;
		} catch (Cut $cut) {
			dropped();
		}

		S::$cut_at = 0;
		$left = pg_list_run_unfinished($token);

		// Cut off before its first row, the file is sent as a new one.
		$answer = $left ? 'go' : 'new';

		if (($kind === 'gone on') || ($kind === 'cut twice')) {
			if ($kind === 'cut twice') {
				S::$calls = 0;
				S::$cut_at = 2;

				try {
					request($token, $answer);
				} catch (Cut $cut) {
					dropped();
				}

				S::$cut_at = 0;
				$answer = pg_list_run_unfinished($token) ? 'go' : 'new';
			}

			$ended = array(request($token, $answer), stands());

			if ($ended !== $whole) {
				$out[$kind][] = array($at, $ended);
			}
		} elseif ($kind === 'sold meanwhile') {
			// One piece of the product goes while the import stands still.
			$stock = (int) S::$pdo->query("SELECT stock FROM products WHERE name = 'OLD'")->fetchColumn();
			$written = (int) S::$pdo->query("SELECT COUNT(*) FROM moves WHERE product_id = 1")->fetchColumn();

			if ($written && ($stock > 0)) {
				S::$pdo->exec("UPDATE products SET stock = stock - 1 WHERE name = 'OLD'");
				request($token, $answer);
				$now = (int) S::$pdo->query("SELECT stock + (SELECT taken FROM waiting) FROM products WHERE name = 'OLD'")->fetchColumn();

				// Seven came in and one was sold.
				if ($now !== 6) {
					$out[$kind][] = array($at, $now);
				}
			}

			pg_list_run_delete($token);
		} elseif ($left) {
			if ($kind === 'begun again') {
				$again = request($token, 'again', 'second');

				if ((int) S::$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn() !== 4) {
					$out[$kind][] = array($at, $again);
				}
			} else {
				pg_list_run_leave(array('token' => $token, 'lock' => null, 'head' => $left));
				pg_list_run_delete($token);
				$updated = (int) S::$pdo->query("SELECT COUNT(*) FROM moves WHERE product_id = 1")->fetchColumn();

				// What was updated is queued and the bundles follow.
				if (($updated && (!isset(S::$queue[1], S::$queue[2]) || !S::$bundles)) || (S::$pdo->query('SELECT COUNT(*) FROM config_text')->fetchColumn() != 0)) {
					$out[$kind][] = $at;
				}
			}
		}
	}
}

S::$cut_at = 0;
pg_list_run_delete($token);
echo json_encode($out);
