<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real completion step of a one-use key code and the real
 * includes/fn/order_key_code.php over an SQLite database held in memory, and
 * prints what each story leaves as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_cancel_key_code_test.php runs it as a process
 * of its own. The functions are read into a namespace where the stand-ins
 * below take the place of the database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOrderCancelKeyCode;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('ECOMMERCE_SHIPPING', false);

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $column = true;
}

function lang($value) { return is_array($value) ? str_replace(array('{var:1}', '{var:2}'), array_pad((array) $value['vars'], 2, ''), $value['string']) : $value; }
function output_error($text) { throw new \Exception($text); }
function e($value) { return str_replace("'", "''", (string) $value); }
function pg_offer_conditions($offer_id) { return array(); }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_schema_has($table, $column) { return db::$column; }

// The time of every write by a person: later than any order's date.
function db_q($sql, array $params = array())
{
	$sql = str_replace(array('UNIX_TIMESTAMP()', 'CURRENT_DATE()'), array('9000', "date('now')"), $sql);
	$statement = db::$con->prepare($sql);

	// SQLite compares by type, MySQL does not.
	foreach (array_values($params) as $index => $value) {
		$statement->bindValue($index + 1, $value, (is_int($value) || ctype_digit((string) $value)) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
	}

	$statement->execute();
	db::$changed = $statement->rowCount();

	return $statement;
}

function plain($sql) { return preg_replace("/'(\d+)'/", '$1', $sql); }
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_fetch_assoc($result) { return $result->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db($sql) { return db_q(plain($sql)); }
function db_items($sql) { return db_q(plain($sql))->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_q(plain($sql))->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_value($sql) { $value = db_q(plain($sql))->fetchColumn(); return ($value === false) ? '' : $value; }

$take = function ($file, array $names = array()) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file));
	$code = $names ? '' : preg_replace('/^<\?php/', '', $source);

	foreach ($names as $name) {
		$start = strpos($source, "\nfunction " . $name . '(');
		$code .= substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);
	}

	eval('namespace PgOrderCancelKeyCode; ' . preg_replace('/^\s*require_once.*$/m', '', $code));
};

$take('order_offer_code.php');
$take('order_key_code.php');
$take('ecommerce.php', array('pg_offer_code_key', 'pg_offer_codes_same', 'pg_order_used_offers'));
$take('order_completion.php', array('pg_order_key_code', 'pg_order_complete_key_code'));

db::$con = new \PDO('sqlite::memory:');
db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

foreach (array(
	"CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number INT, status TEXT, order_date INT, key_code TEXT COLLATE NOCASE DEFAULT '', discount_offer_id INT DEFAULT 0)",
	"CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, offer_id INT DEFAULT 0, saved_for_later INT DEFAULT 0)",
	"CREATE TABLE offers (id INTEGER PRIMARY KEY, code TEXT, status TEXT, start_date TEXT, end_date TEXT, require_code INT)",
	"CREATE TABLE key_codes (id INTEGER PRIMARY KEY, code TEXT COLLATE NOCASE, offer_code TEXT, enabled INT, expiration_date TEXT, single_use INT, report TEXT, user INT DEFAULT 0, timestamp INT DEFAULT 0)",
	"INSERT INTO offers VALUES (1, 'DRAW', 'enabled', '2020-01-01', '2999-12-31', 1), (2, 'BIG', 'enabled', '2020-01-01', '2999-12-31', 0)",
) as $sql) {
	db::$con->exec($sql);
}

// A shop with one key code, nothing sold yet.
function shop($single_use = 1, $enabled = 1, $expires = '0000-00-00')
{
	db::$column = true;
	db('DELETE FROM orders');
	db('DELETE FROM key_codes');
	db_q("INSERT INTO key_codes VALUES (1, 'Win-1', 'draw', ?, ?, ?, 'offer_code', 0, 10)", array($enabled, $expires, $single_use));
}

// An order placed with the code, as the completion writes it.
function place($id, $date, $typed = 'WIN-1', $offer_id = 1)
{
	$key_code = pg_order_key_code($typed);
	db_q("INSERT INTO orders VALUES (?, ?, 'complete', ?, ?, ?)", array($id, 100 + $id, $date, $key_code ? $key_code['code'] : '', $offer_id));
	pg_order_complete_key_code($id, $key_code, 0, $date);
}

function cancel($id)
{
	db("UPDATE orders SET status = 'cancelled' WHERE id = " . (int) $id);

	return pg_order_key_code_move($id, 'free', 7);
}

function restore($id)
{
	db("UPDATE orders SET status = 'complete' WHERE id = " . (int) $id);
	pg_order_key_code_move($id, 'take', 7);

	return pg_order_key_code_elsewhere_text($id);
}

// Staff save the code: their own time.
function staff($enabled) { db("UPDATE key_codes SET enabled = " . (int) $enabled . ", timestamp = 9500"); }
function on() { return (int) db_value('SELECT enabled FROM key_codes'); }

$result = array();

shop();
place(1, 1000, 'win-1');
$story = array('named' => db_value('SELECT key_code FROM orders'), 'spent' => on(), 'freed' => cancel(1), 'after the cancel' => on(),
	'by' => (int) db_value('SELECT user FROM key_codes'));
$story += array('told' => restore(1), 'restored' => on(), 'again' => cancel(1), 'after the second cancel' => on());
$result['one order'] = $story;

shop();
place(1, 1000);
cancel(1);
place(2, 2000);
$story = array('used by the next' => on(), 'told' => restore(1), 'restored' => on());
cancel(2);
$story['the first still has it'] = on();
cancel(1);
$story['neither'] = on();
$result['used meanwhile'] = $story;

// Two checkouts used it at once.
foreach (array('first, second' => array(1, 2), 'second, first' => array(2, 1)) as $name => $order) {
	shop();
	place(1, 1000);
	$key_code = array('id' => 1, 'code' => 'Win-1', 'offer_code' => 'draw', 'single_use' => 1);
	db("INSERT INTO orders VALUES (2, 102, 'exported', 1001, 'Win-1', 1)");
	pg_order_complete_key_code(2, $key_code, 0, 1001);
	cancel($order[0]);
	$story = array('one left' => on());
	cancel($order[1]);
	$result['at once: ' . $name] = $story + array('none left' => on());
}

shop();
place(1, 1000);
staff(0);
cancel(1);
$result['saved by staff after the order'] = on();

shop(1, 0);
db("INSERT INTO orders VALUES (1, 101, 'complete', 1000, 'Win-1', 1)");
pg_order_complete_key_code(1, pg_order_key_code('Win-1'), 0, 1000);
$result['off before the order'] = array('time' => (int) db_value('SELECT timestamp FROM key_codes'), 'freed' => cancel(1), 'on' => on());

shop();
place(1, 1000);
cancel(1);
staff(0);
$result['off between the cancel and the restore'] = array('told' => restore(1), 'freed' => cancel(1), 'on' => on());

foreach (array('last day passed' => '-1 day', 'last day today' => '+0 day') as $name => $day) {
	shop(1, 1, gmdate('Y-m-d', strtotime($day)));
	place(1, 1000);
	cancel(1);
	$result[$name] = on();
}

shop(0);
place(1, 1000);
$result['for many uses'] = array('named' => db_value('SELECT key_code FROM orders'), 'on' => on(), 'freed' => cancel(1), 'told' => restore(1), 'still on' => on());

shop();
place(1, 1000);
db('DELETE FROM key_codes');
$result['deleted'] = array(cancel(1), restore(1));

// An order the code gave nothing neither spends, frees nor holds it.
shop();
place(1, 1000, 'WIN-1', 2);
$story = array('not spent' => on());
place(2, 2000);
cancel(1);
$story['not freed'] = on();
restore(1);
cancel(2);
$result['gave nothing'] = $story + array('not held' => on());

shop();
place(1, 1000);
db("UPDATE orders SET key_code = ''");
$result['an older order'] = array('freed' => cancel(1), 'on' => on());

shop();
place(1, 1000);
db::$column = false;
$result['before the upgrade'] = array('freed' => cancel(1), 'told' => restore(1), 'on' => on());

echo '@@RESULT@@' . json_encode($result);
