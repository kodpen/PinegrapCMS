<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real pg_commission_status_save() (includes/fn/commission_list.php)
 * and includes/fn/base_move_past.php over an SQLite database held in memory,
 * on a shop that moved from dollars to euros at 0.5 on second 1000 and to
 * liras at 40 on second 2000, and prints what each story leaves as JSON after
 * @@RESULT@@.
 *
 * Not a test file: tests/commission_set_back_test.php runs it as a process of
 * its own. The functions are read into a namespace where the stand-ins below
 * take the place of the database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgCommissionSetBack;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $now = 3000;
	public static $text = '';
	public static $base = 'TRY';
	public static $said = array();
	public static $dropped = 0;
}

function lang($value)
{
	$text = is_array($value) ? $value['string'] : $value;

	foreach (is_array($value) ? (array) $value['vars'] : array() as $index => $var) {
		$text = str_replace('{var:' . ($index + 1) . '}', (string) $var, $text);
	}

	return $text;
}
function pg_log_lang($value) { return lang($value); }
function log_activity($text, $user = '') { db::$said['log'][] = $user . ': ' . $text; }
function pg_announce($event, array $data) { db::$said['event'][] = $data['previous_status'] . ' > ' . $data['status'] . ' ' . $data['amount']; }
function pg_schema_has($table, $column = '') { return true; }
function pg_event_number($number) { return ((string) $number === '') ? null : (string) $number; }
function pg_referral_code_shaped($code) { return strpos($code, 'ref') === 0; }
function pg_referral_commission_kind($code) { return pg_referral_code_shaped($code) ? 'referral' : 'affiliate'; }
function pg_referral_row_sql($column, $referral = true) { return '(' . $column . ($referral ? '' : ' NOT') . " LIKE 'ref%')"; }
function pg_currency_minor_step($code) { return ($code === 'JPY') ? 100 : 1; }
function pg_money_decimals($minor, $code) { return ($code === 'JPY') ? 0 : 2; }
function pg_round_to_step($minor, $step) { return (int) (round($minor / $step) * $step); }
function pg_order_currency_code($code) { return strtoupper(trim((string) $code)); }
function pg_order_money($order, $amount) { return ($order['charged_currency'] ?? BASE_CURRENCY_CODE) . ' ' . number_format($amount / 100, 2, '.', ''); }
function pg_store_currency_rate_text($rate) { return (string) $rate; }
function pg_store_currency_rate_storable($rate) { return (string) $rate; }
function pg_base_move_settle($table, $ids = null, $fresh = false) { return true; }
function pg_base_move_read() { return db::$text; }
function pg_base_move_orphan_drop() { db::$dropped++; return false; }
function mysqli_affected_rows($con) { return db::$changed; }
function time() { return db::$now; }

function db_q($sql, array $params = array())
{
	$statement = db::$con->prepare(str_replace(array(' FOR UPDATE', 'START TRANSACTION', 'UNIX_TIMESTAMP()', 'GREATEST('), array('', 'BEGIN', (string) db::$now, 'MAX('), $sql));
	$statement->execute($params);
	db::$changed = $statement->rowCount();

	return $statement;
}
function db($sql) { return db_q($sql); }
function db_item($sql) { return db_q($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_value($sql) { $value = db_q($sql)->fetchColumn(); return ($value === false) ? '' : $value; }

function source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

define('PG_BASE_MOVE_UNWRITTEN', 600);
define('BASE_CURRENCY_CODE', 'TRY');

foreach (array('base_move' => array('pg_base_move_amount', 'pg_base_move_decode', 'pg_base_move_encode', 'pg_base_move_is_open', 'pg_base_move_record', 'pg_base_move_ready'),
	'commission_list' => array('pg_commission_list_statuses', 'pg_commission_posted_status', 'pg_commission_status_event', 'pg_commission_status_save')) as $module => $names) {
	foreach ($names as $name) {
		if (!preg_match('/^function ' . $name . '\(.*?^\}/ms', source('includes/fn/' . $module . '.php'), $found)) {
			throw new \Exception('Not found: ' . $name);
		}

		eval('namespace PgCommissionSetBack; ' . $found[0]);
	}
}

eval('namespace PgCommissionSetBack; ' . preg_replace(array('/^<\?php/', '/^\s*require_once.*$/m'), '', source('includes/fn/base_move_past.php')));

// The record two moves leave: the first one is kept in the second's.
function moves()
{
	$first = array('finished' => 1010) + pg_base_move_record('USD', 'EUR', '0.5', 1000, array());

	return array('finished' => 2010, 'earlier' => pg_base_move_past_kept($first, 'EUR')) + pg_base_move_record('EUR', 'TRY', '40', 2000, array());
}

// One commission of 9.99, last saved at the second given.
function shop($saved, $status = 'paid', array $row = array())
{
	db::$con = new \PDO('sqlite::memory:');
	db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	db::$now = 3000;
	db::$base = 'TRY';
	db::$text = pg_base_move_encode(moves());
	db::$said = array();
	db::$dropped = 0;

	db::$con->exec('CREATE TABLE commissions (id INT, reference_code TEXT, affiliate_code TEXT, order_id INT, amount INT, status TEXT,
		created_timestamp INT, last_modified_timestamp INT, last_modified_user_id INT, status_before_cancel TEXT)');
	db::$con->exec('CREATE TABLE orders (id INT, order_number INT)');
	db::$con->exec('CREATE TABLE currencies (id INT, code TEXT, base INT)');
	db::$con->exec("INSERT INTO currencies VALUES (1, 'TRY', 1)");
	db::$con->exec('CREATE TABLE user (user_id INT, user_username TEXT)');
	db::$con->exec("INSERT INTO user VALUES (7, 'ann')");

	$row += array('id' => 1, 'reference_code' => 'C1', 'affiliate_code' => 'AFF', 'order_id' => 5, 'amount' => 999, 'status' => $status,
		'created_timestamp' => 500, 'last_modified_timestamp' => $saved);
	db_q('INSERT INTO commissions (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
}

function save($status)
{
	$error = null;
	$before = pg_commission_status_save(1, $status, 7, $error);
	$row = db_item('SELECT * FROM commissions');

	return array('before' => $before, 'error' => $error, 'status' => $row['status'], 'amount' => (int) $row['amount'], 'time' => (int) $row['last_modified_timestamp']);
}

function sum()
{
	return (int) db_value('SELECT SUM(' . pg_base_move_past_commission_sql(pg_base_move_past_of(db::$text, db::$base)) . ') FROM commissions');
}

$result = array();

shop(900);
$result['sum before'] = sum();
$result['before both'] = save('payable') + array('said' => db::$said);
$result['sum after'] = sum();
db::$now = 3100;
save('paid');
$result['paid again'] = array(sum(), save('payable'));

shop(1500);
$result['between'] = save('payable') + array('said' => db::$said);
shop(2500);
$result['after both'] = save('payable') + array('said' => db::$said);

shop(1000);
$result['on the second of the first'] = save('payable');
shop(1001);
$result['a second after the first'] = save('payable');

foreach (array('pending', 'ineligible') as $status) {
	shop(900);
	$result[$status] = array(save($status), save('payable'));
}

shop(900);
$result['paid as it was'] = save('paid') + array('said' => db::$said);
shop(900, 'payable');
$result['not paid'] = save('ineligible');
shop(900, 'paid', array('affiliate_code' => 'ref7'));
$result['referral'] = save('payable');

// Paid in the very second of the move, once the move has converted it.
shop(900, 'payable');
db::$now = 2000;
$result['paid on the second'] = array(save('paid'), save('payable'));

// The next move is opened and its base not written yet, then at work.
shop(900);
$next = array('earlier' => pg_base_move_past_kept(moves(), 'TRY')) + pg_base_move_record('TRY', 'USD', '0.025', 2990, array());
db::$text = pg_base_move_encode($next);
$result['next opened'] = save('payable') + array('dropped' => db::$dropped, 'sum' => sum());
db_q("UPDATE currencies SET code = 'USD'");
db::$base = 'USD';
$result['next at work'] = array('sum' => sum()) + save('payable');

shop(900);
db::$text = '';
$result['never moved'] = save('payable') + array('said' => db::$said);

echo '@@RESULT@@' . json_encode($result);
