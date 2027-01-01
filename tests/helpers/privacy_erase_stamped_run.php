<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the writes of an erasure's sections through the product's
 * pg_privacy_erase_stamped() over an SQLite database held in memory, and
 * prints the rows after them as JSON.
 *
 * Not a test file: tests/outside_system_follows_test.php runs it as a process
 * of its own, since the stand-ins below take the product's own names.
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
ini_set('display_errors', 'stderr');

$fn = dirname(__DIR__, 2) . '/pinegrap/includes/fn/';
$code = '';

foreach (array(
	'order_status.php'        => array('pg_order_touch_placed_sql'),
	'privacy_erase_state.php' => array('pg_privacy_erase_stamp_sql', 'pg_privacy_erase_stamped'),
) as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($fn . $file));

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match) !== 1) {
			exit('no function ' . $name);
		}

		$code .= $match[0] . "\n\n";
	}
}

eval($code);

require_once __DIR__ . '/sqlite.php';
$pdo = pg_test_sqlite(array('UNIX_TIMESTAMP' => function () { return 900; }));

function db($sql) { return $GLOBALS['pdo']->exec($sql) !== false; }
function db_values($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_schema_has($table, $column = '') { return true; }

$pdo->exec("CREATE TABLE orders (id INTEGER, status TEXT, mail TEXT, last_modified_timestamp INTEGER)");
$pdo->exec("INSERT INTO orders VALUES (1, 'complete', 'a@example.test', 100), (2, 'incomplete', 'a@example.test', 100), (3, 'exported', 'b@example.test', 100)");
$out = array();

foreach (array('order_returns', 'order_withdrawals', 'subscriptions', 'ship_tos') as $table) {
	$pdo->exec('CREATE TABLE ' . $table . ' (id INTEGER, mail TEXT, updated_at INTEGER)');
	$pdo->exec("INSERT INTO " . $table . " VALUES (1, 'a@example.test', 100), (2, 'b@example.test', 100)");
}

foreach (array('orders', 'order_returns', 'order_withdrawals', 'subscriptions', 'ship_tos') as $table) {
	$column = ($table === 'orders') ? 'last_modified_timestamp' : 'updated_at';

	pg_privacy_erase_stamped($table, "mail = 'a@example.test'", function () use ($table) {
		db('UPDATE ' . $table . " SET mail = '' WHERE mail = 'a@example.test'");
	});

	foreach ($pdo->query('SELECT id, mail, ' . $column . ' AS at FROM ' . $table . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
		$out[$table][(int) $row['id']] = array($row['mail'], (int) $row['at']);
	}
}

echo json_encode($out);
