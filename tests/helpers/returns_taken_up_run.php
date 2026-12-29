<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real moves of a closed return whose parcel never came
 * (includes/fn/returns.php, with includes/fn/return_pieces.php) over an
 * SQLite database held in memory, and prints what each story leaves as JSON
 * after @@RESULT@@.
 *
 * Not a test file: tests/returns_taken_up_test.php runs it as a process of
 * its own. The modules are read into a namespace where the stand-ins below
 * take the place of the database helpers, the mails and the logs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgReturnsTakenUp;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Europe/Istanbul');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('DB_DATABASE', 'shop');

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $log = array();
	public static $mails = array();
	public static $events = array();
	public static $audit = array();
	public static $locks = array();
	public static $busy = false;
	public static $meanwhile = null;
}

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values($text['vars']) as $at => $value) {
		$text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function log_activity($text, $user = '') { db::$log[] = array($text, $user); }
function pg_mail_last_error($set = null) { return ''; }
function email($mail) { db::$mails[] = $mail; return true; }
function pg_announce($event, $payload) { db::$events[] = array($event, $payload['status']); }
function pg_audit($action, $type, $id, $before, $after, $label = '') { db::$audit[] = array($type, $id, array_diff_assoc($before, $after), array_diff_assoc($after, $before)); }
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }
function pg_cron_job_ran($job) { return false; }
function pg_cron_job_join($job, $was_on) { return false; }
function pg_schema_has($table, $column = '') { return ($table !== 'order_withdrawals') && ($column !== 'fit_quantity'); }
function pg_product_form_pieces($type, $quantity, $highest) { return ($type === 'One Form per Quantity') ? (int) $quantity : 1; }

function db_q($sql, array $params = array())
{
	if (preg_match('/^SELECT (GET|RELEASE)_LOCK\(\'([^\']+)\'/', $sql, $found)) {
		db::$locks[] = $found[1];

		// What another person did while this one waited for the lock.
		if (($found[1] === 'GET') && db::$meanwhile) {
			$then = db::$meanwhile;
			db::$meanwhile = null;
			$then();
		}

		$sql = 'SELECT ' . (((($found[1] === 'GET')) && db::$busy) ? 0 : 1);
	}

	$statement = db::$con->prepare(str_replace(array('START TRANSACTION', 'UNIX_TIMESTAMP()'), array('BEGIN', (string) time()), $sql));
	$statement->execute($params);
	db::$changed = $statement->rowCount();

	return $statement;
}

// PHP 7.1 gives every column as text.
function rows($statement)
{
	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $statement->fetchAll(\PDO::FETCH_ASSOC));
}

function db($sql) { return db_q($sql); }
function db_items($sql) { return rows(db_q($sql)); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }

// The modules ask function_exists(), which names the global one.
eval('function pg_announce() {}');
// returns_kept.php is loaded as it is and asks before it reads the parts of a set.
eval('function pg_returns_ready() { return true; }');
eval('function pg_schema_has($table, $column = "") { return PgReturnsTakenUp\\pg_schema_has($table, $column); }');

foreach (array('order_line_apart', 'returns', 'return_pieces', 'return_exchange') as $module) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));
	eval('namespace PgReturnsTakenUp; ' . preg_replace('/^<\?php/', '', $source));
}

// An order with two mugs, three plates and a gift set, and one return:
// $return changes its row, $items its lines.
function shop(array $return = array(), array $items = array(11 => 1), $status = 'complete')
{
	db::$con = new \PDO('sqlite::memory:');
	db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	db::$log = db::$mails = db::$events = db::$audit = db::$locks = array();
	db::$busy = false;
	db::$meanwhile = null;

	db::$con->exec("CREATE TABLE orders (id INT, order_number TEXT, status TEXT)");
	db::$con->exec("CREATE TABLE order_items (id INT, order_id INT, product_id INT, product_name TEXT, product_title TEXT DEFAULT '', quantity INT)");
	db::$con->exec("CREATE TABLE products (id INT, short_description TEXT)");
	db::$con->exec("CREATE TABLE order_return_items (id INTEGER PRIMARY KEY, return_id INT, order_item_id INT, quantity INT, unsent_quantity INT, pieces TEXT, exchange_product_id INT NOT NULL DEFAULT 0)");
	db::$con->exec("CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, status TEXT, reason TEXT DEFAULT 'changed_mind', customer_note TEXT DEFAULT '',
		decision_note TEXT DEFAULT '', carrier TEXT DEFAULT '', carrier_code TEXT DEFAULT '', tracking_number TEXT DEFAULT '', source TEXT DEFAULT 'customer',
		requested_by INT DEFAULT 7, decided_by INT DEFAULT 1, requested_at INT DEFAULT 0, decided_at INT DEFAULT 0, shipped_at INT DEFAULT 0, received_at INT DEFAULT 0,
		refunded_at INT DEFAULT 0, closed_at INT DEFAULT 0, updated_at INT DEFAULT 0)");
	db::$con->exec("INSERT INTO orders VALUES (5, '1042', '" . $status . "')");
	db::$con->exec("INSERT INTO products VALUES (1, 'Mug'), (2, 'Plate'), (3, 'Gift set')");
	db::$con->exec("INSERT INTO order_items (id, order_id, product_id, product_name, quantity) VALUES (11, 5, 1, 'mug', 2), (12, 5, 2, 'plate', 3), (13, 5, 3, 'set', 1)");

	add($return + array('id' => 1), $items);
}

function add(array $return, array $items)
{
	$row = $return + array('order_id' => 5, 'ship_to_id' => 9, 'status' => 'closed', 'requested_at' => 100, 'decided_at' => 200, 'shipped_at' => 300, 'closed_at' => 400);

	db_q('INSERT INTO order_returns (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));

	foreach ($items as $id => $quantity) {
		db_q('INSERT INTO order_return_items (return_id, order_item_id, quantity) VALUES (?, ?, ?)', array($row['id'], $id, $quantity));
	}
}

function told($answer)
{
	$row = db_item("SELECT status, shipped_at, received_at, refunded_at, closed_at, updated_at FROM order_returns WHERE id = 1");

	return array(
		'ok' => $answer['ok'], 'error' => $answer['error'], 'code' => $answer['code'],
		'status' => $row['status'], 'shipped' => (int) $row['shipped_at'], 'arrived' => (int) $row['received_at'] > 0,
		'closed' => (int) $row['closed_at'], 'touched' => (int) $row['updated_at'] > 0,
		'held' => pg_return_held(5), 'audit' => db::$audit, 'events' => db::$events, 'mails' => count(db::$mails), 'log' => db::$log, 'locks' => db::$locks,
	);
}

$closed = array('status_was' => 'closed');
$out = array();

shop();
$out['received'] = told(pg_return_staff_move(1, 'received', $closed, 1));

shop();
$out['not_sent'] = told(pg_return_not_sent(1, $closed + array('log_user' => 'Ann')));

// Whatever else a closed return went through, neither move is made.
foreach (array(
	'never_sent' => array('shipped_at' => 0),
	'arrived'    => array('received_at' => 350),
	'refunded'   => array('received_at' => 350, 'refunded_at' => 360),
	'given_back' => array('received_at' => 350, 'status' => 'given_back'),
	'counter'    => array('ship_to_id' => 0, 'shipped_at' => 0, 'received_at' => 200),
	'on_its_way' => array('status' => 'shipped', 'closed_at' => 0),
) as $name => $row) {
	shop($row);
	$was = array('status_was' => isset($row['status']) ? $row['status'] : 'closed');

	if ($name !== 'on_its_way') {
		$out['refused'][$name . ' received'] = told(pg_return_staff_move(1, 'received', $was, 1));
	}

	$out['refused'][$name . ' not_sent'] = told(pg_return_not_sent(1, $was));
}

shop();
$out['customer'] = pg_return_move(1, 'received', array('by' => 'customer'))['ok'];

// Two people at once: the second one waited for the lock.
shop();
db::$meanwhile = function () { pg_return_not_sent(1, array('status_was' => 'closed')); };
$out['second_received'] = told(pg_return_staff_move(1, 'received', $closed, 2));

shop();
db::$meanwhile = function () { pg_return_staff_move(1, 'received', array('status_was' => 'closed'), 1); };
$out['second_not_sent'] = told(pg_return_not_sent(1, $closed));

shop();
db::$meanwhile = function () { pg_return_not_sent(1, array('status_was' => 'closed')); };
$out['twice_not_sent'] = told(pg_return_not_sent(1, $closed));

shop();
db::$busy = true;
$out['busy'] = told(pg_return_not_sent(1, $closed));

shop();
$out['missing'] = pg_return_not_sent(99);

// Nothing was sent, the same piece is asked for again, then the parcel comes.
shop();
pg_return_not_sent(1, $closed);
add(array('id' => 2, 'status' => 'approved', 'shipped_at' => 0, 'closed_at' => 0), array(11 => 1));
$out['late_after_new'] = told(pg_return_staff_move(1, 'received', $closed, 1));
$new = pg_return_staff_move(2, 'received', array('status_was' => 'approved'), 1);
$out['new_received'] = array('ok' => $new['ok'], 'held' => pg_return_held(5));

// Several lines and part of one; a cancelled order.
shop(array(), array(11 => 1, 12 => 2, 13 => 1));
$out['lines'] = told(pg_return_not_sent(1, $closed));

foreach (array('received', 'not_sent') as $move) {
	shop(array(), array(11 => 1), 'cancelled');
	$out['cancelled'][$move] = told(($move === 'received') ? pg_return_staff_move(1, 'received', $closed, 1) : pg_return_not_sent(1, $closed));
}

// Taken up, then closed again as any received return.
shop();
pg_return_staff_move(1, 'received', $closed, 1);
$out['closed_again'] = told(pg_return_staff_move(1, 'closed', array('status_was' => 'received'), 1));

echo '@@RESULT@@' . json_encode($out);
