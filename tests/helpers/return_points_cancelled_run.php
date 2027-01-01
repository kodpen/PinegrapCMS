<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the reward points of an order that is cancelled while the refund of
 * one of its returns has no answer yet: the real functions of
 * includes/fn/store_credit_points.php and store_credit_points_undone.php over
 * an SQLite database held in memory. Prints the stories as JSON after
 * @@RESULT@@.
 *
 * Not a test file: tests/store_credit_points_undone_test.php runs it as a
 * process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgReturnPoints;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('ECOMMERCE_REWARD_PROGRAM', true);

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $merged = false;
}

function db_q($sql, array $params = array())
{
	if (strpos($sql, '_LOCK(') !== false) {
		$sql = 'SELECT 1';
	}

	$statement = db::$con->prepare(str_replace('NOW()', "'now'", $sql));
	$statement->execute($params);
	db::$changed = $statement->rowCount();

	return $statement;
}

function db($sql) { return db_q($sql); }
function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function mysqli_affected_rows($con) { return db::$changed; }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) {}
function pg_schema_has($table, $column = '') { return true; }
function pg_returns_ready() { return true; }
function pg_refund_attempt_open($order_id) { return null; }
function pg_credit_ready() { return false; }
function pg_credit_points_settings() { return array('rate' => 0, 'smallest' => 0); }
function pg_order_log_number($order) { return $order['order_number']; }
function pg_order_log_money($cents) { return (string) $cents; }
function pg_order_rights_user_id($order) { return (int) $order['user_id']; }
function pg_order_item_active_sql() { return ''; }
function pg_order_gave_sql() { return ''; }
function pg_return_only_recorded_sql() { return '(order_returns.refund_amount = 0)'; }
function pg_return_refund_kind($return) { return ($return === null) ? 'screen' : (($return['amount'] > 0) ? 'paid' : 'recorded'); }
function pg_order_came_with_merge($order_id) { return array('local' => db::$merged); }
function pg_order_rights_given($order_id) { return array('user_id' => null, 'lines' => array()); }
function pg_return_kept_shares($order_id, $return_id) { return array(); }
function pg_return_later_steps($order_id, $return_id) { return array(); }
function pg_order_line_reward_points(array $line, $on) { return $on ? (int) $line['reward_points'] * (int) $line['quantity'] : 0; }
function pg_currency_minor_step($code) { return 1; }
function pg_shop_money_step() { return 1; }

$code = '';

// The shop's rate is given above.
foreach (array('store_credit_points', 'store_credit_points_undone', 'order_rights_waiting') as $module) {
	$code .= preg_replace(array('/^<\?php/', '/^\s*require_once\(.*$/m'), '', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php')));
}

$code = str_replace('function pg_credit_points_settings(', 'function shop_points_settings(', $code);
eval('namespace PgReturnPoints; ' . $code);

// Order 5 of customer 7: three units that gave 40 points each, one of them on
// return 1, whose refund was sent and has no answer; then the cancellation.
function shop($asked = true, $balance = 120)
{
	db::$con = new \PDO('sqlite::memory:');
	db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

	foreach (array(
		"CREATE TABLE orders (id INT, order_number TEXT, user_id INT, status TEXT)",
		"CREATE TABLE order_items (id INT, order_id INT, product_id INT, quantity INT)",
		"CREATE TABLE products (id INT, reward_points INT)",
		"CREATE TABLE user (user_id INT, user_reward_points INT)",
		"CREATE TABLE order_returns (id INT, order_id INT, refunded_at INT, refund_amount INT)",
		"CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)",
		"CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, amount_cents INT, refund_type TEXT, notes TEXT, created_at TEXT)",
		"INSERT INTO orders VALUES (5, '105', 7, 'complete')",
		"INSERT INTO order_items VALUES (11, 5, 1, 3)",
		"INSERT INTO products VALUES (1, 40)",
		"INSERT INTO user VALUES (7, " . (int) $balance . ")",
		"INSERT INTO order_returns VALUES (1, 5, " . ($asked ? 100 : 0) . ", " . ($asked ? 4000 : 0) . ")",
		"INSERT INTO order_return_items VALUES (1, 11, 1)",
	) as $sql) {
		db::$con->exec($sql);
	}
}

function order() { return db_item('SELECT * FROM orders'); }

function cancelled()
{
	$before = order();
	db("UPDATE orders SET status = 'cancelled'");
	pg_credit_points_order_cancelled($before);
}

function restored()
{
	db("UPDATE orders SET status = 'complete'");
	pg_credit_points_order_restored(order());

	return points();
}

function points() { return (int) db_value('SELECT user_reward_points FROM user'); }
function records() { return db_values("SELECT notes FROM order_refunds WHERE refund_type = 'points'"); }
function paid() { pg_credit_points_lines_refunded(5, array(11 => 1), array('id' => 1, 'amount' => 4000)); }
function not_paid() { db('UPDATE order_returns SET refunded_at = 0, refund_amount = 0'); pg_credit_points_return_undone(order(), 1); }

$out = array();

shop();
cancelled();
$out['cancelled'] = points();
paid();
$out['paid'] = array(points(), records(), restored());

shop();
cancelled();
not_paid();
$out['not_paid'] = array(points(), records(), restored());
cancelled();
$out['not_paid'][] = points();

// The return held every unit, so the cancellation recorded nothing.
shop();
db('UPDATE order_return_items SET quantity = 3');
cancelled();
$out['whole'] = array(points(), records());
not_paid();
$out['whole_not_paid'] = array(points(), records(), restored());

// An order that stands: the return keeps its points until it is refunded.
shop();
not_paid();
$out['stands'] = array(points(), records());

// The order screen's refund by lines of a cancelled order takes nothing.
shop(false);
cancelled();
pg_credit_points_lines_refunded(5, array(11 => 1));
$out['screen'] = points();

// Points the customer spent are not recorded as given.
shop(true, 90);
cancelled();
not_paid();
$out['short'] = array(points(), records(), restored());

// A counter sale that came with a contact merge gave no points.
foreach (array('paid', 'not_paid') as $how) {
	shop();
	db::$merged = true;
	cancelled();
	($how === 'paid') ? paid() : not_paid();
	$out['merged'][$how] = array(points(), records());
}

echo '@@RESULT@@' . json_encode($out);
