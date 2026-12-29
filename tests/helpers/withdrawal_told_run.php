<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads what the order page tells of an order's withdrawals
 * (includes/fn/withdrawal_told.php) with the real model over an SQLite
 * database held in memory. Prints it as JSON after @@RESULT@@.
 *
 * Not a test file: tests/withdrawal_order_page_test.php runs it as a process
 * of its own. The modules are read into a namespace where the stand-ins below
 * take the place of the database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgWithdrawalTold;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once(__DIR__ . '/sqlite.php');
require_once(dirname(__DIR__, 2) . '/pinegrap/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

date_default_timezone_set('Europe/Berlin');

class db
{
	public static $con = null;
	public static $queries = 0;
}

function pg_schema_has($table, $column = '') { return true; }
function pg_withdrawal_line_names($ids) { return array_intersect_key(array(11 => 'Mug <XL>', 12 => 'Tea'), array_flip($ids)); }
function get_absolute_time($about) { return date('j F Y', $about['timestamp']); }
function db_items($sql) { db::$queries++; return db::$con->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map(function ($row) { return array_values($row)[0]; }, db_items($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }

foreach (array('withdrawals.php', 'withdrawal_told.php') as $path) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $path));
	eval('namespace PgWithdrawalTold; ' . preg_replace(array('/^<\?php/', '/^require_once\(.*$/m'), '', $source));
}

db::$con = \pg_test_sqlite();
$day = strtotime('2026-10-20 10:00:00');

foreach (array(
	"CREATE TABLE order_withdrawals (id INTEGER PRIMARY KEY, order_id INT, status TEXT, whole INT, submitted_at INT, handled_at INT, staff_note TEXT)",
	"CREATE TABLE order_withdrawal_items (id INTEGER PRIMARY KEY, withdrawal_id INT, order_item_id INT, quantity INT)",
	"INSERT INTO order_withdrawals VALUES (1, 5, 'refused', 1, " . $day . ", " . ($day + 86400) . ", 'Made for you <b>\nSorry')",
	"INSERT INTO order_withdrawals VALUES (2, 5, 'handled', 0, " . ($day + 2 * 86400) . ", " . ($day + 3 * 86400) . ", 'called the depot')",
	"INSERT INTO order_withdrawals VALUES (3, 5, 'received', 0, " . ($day + 4 * 86400) . ", 0, '')",
	"INSERT INTO order_withdrawals VALUES (4, 6, 'received', 0, " . $day . ", 0, '')",
	"INSERT INTO order_withdrawal_items VALUES (1, 1, 11, 2), (2, 1, 12, 1), (3, 2, 12, 1), (4, 3, 11, 1), (5, 3, 99, 1), (6, 4, 11, 1)",
) as $sql) {
	db::$con->exec($sql);
}

db::$queries = 0;
$told = pg_withdrawals_told(5);
$queries = db::$queries;

echo '@@RESULT@@' . json_encode(array('told' => $told, 'queries' => $queries, 'none' => pg_withdrawals_told(7)));
