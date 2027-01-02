<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One person's press on an order's money (ws_order_documents_write()) as a
 * process of its own, for tests/workspace_change_order_money_test.php: the
 * order screen's own functions over an SQLite file two such processes share,
 * with the locks of MySQL as locked files. Each waits for the other at the
 * start, and slowly reads the order, so that both are in it at once.
 *
 * Arguments: the folder, the action, the amounts as JSON, the person.
 * Prints the writer's answer as JSON.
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
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('BASE_CURRENCY_CODE', 'USD');
require_once(__DIR__ . '/sqlite.php');
require_once(__DIR__ . '/function_text.php');

list(, $folder, $action, $values, $person) = $argv;

class db { public static $con = null; }

$affected = 0;
$held = array();
$pdo = new PDO('sqlite:' . $folder . '/shop.db');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA busy_timeout = 10000');

foreach (array('NOW' => function () { return date('Y-m-d H:i:s'); }) as $name => $does) {
	$kind = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';

	if ($kind !== 'PDO') {
		$pdo = new $kind('sqlite:' . $folder . '/shop.db');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->exec('PRAGMA busy_timeout = 10000');
	}

	pg_test_sqlite_function($pdo, $name, $does);
}

// A lock of MySQL: the session that holds it takes it again, another waits,
// or is turned away where it does not wait.
function test_lock($name, $waits = true)
{
	global $held, $folder;

	if (!isset($held[$name])) {
		$file = fopen($folder . '/' . md5($name) . '.lock', 'c');

		if (!flock($file, $waits ? LOCK_EX : (LOCK_EX | LOCK_NB))) {
			return false;
		}

		$held[$name] = array($file, 0);
	}

	$held[$name][1]++;

	return true;
}

function test_unlock($name)
{
	global $held;

	if (isset($held[$name]) && (--$held[$name][1] === 0)) {
		fclose($held[$name][0]);
		unset($held[$name]);
	}
}

function pg_order_cancel_lock($id) { return test_lock('cancel ' . $id); }
function pg_order_cancel_unlock($id) { test_unlock('cancel ' . $id); }
function pg_payment_refund_lock_name($id) { return 'refund ' . $id; }
function pg_payment_refund_lock_wait() { return 10; }
function pg_payment_refund_locks_take($names, $wait) { return test_lock($names[0], $wait > 0); }
function pg_payment_refund_locks_release($names) { test_unlock($names[0]); }

function e($text) { return str_replace("'", "''", (string) $text); }
function db($sql) { $GLOBALS['affected'] = $GLOBALS['pdo']->exec($sql); return true; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }

function db_item($sql)
{
	$row = db_items($sql)[0] ?? null;
	usleep(60000);

	return $row;
}

function db_value($sql) { $row = db_items($sql)[0] ?? null; return $row ? reset($row) : null; }

function lang($text)
{
	foreach ((array) (is_array($text) ? $text['vars'] : array()) as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return is_array($text) ? $text['string'] : $text;
}

function log_activity($text) { db("INSERT INTO log (text) VALUES ('" . e($text) . "')"); }
function pg_order_refund_announce($order_id, $amount, $units = array()) {}
function ws_change_log($text) { log_activity($text); }
// The sale's books are not in this database: no payment out of a till.
function pg_schema_has($table, $column = '') { return $table !== 'erp_cash_transactions'; }
function pg_order_gift_card_short_ready() { return true; }
function pg_order_gift_card_short_waits($order) { return ($order['gift_card_short'] ?? 0) > 0; }
function pg_order_gift_card_short_paid($id, $user) { db("UPDATE orders SET gift_card_short = 0 WHERE id = " . (int) $id . " AND gift_card_short > 0"); log_activity('part paid'); return $GLOBALS['affected']; }
function pg_order_payment_not_arrived($order) { return ((int) $order['paid_at'] === 0) && ($order['status'] === 'complete'); }
function pg_order_erp_received($id) { return 0; }
function pg_order_shared_invoice_refusal($id, $numbered) { return ''; }
function pg_order_erp_returned($id) { return 0; }
function pg_order_touch_sql() { return 'touched = touched + 1'; }
function pg_order_paid_log_text($number, $user) { return 'paid'; }
function pg_order_paid_steps($id) { }
function pg_order_paid_mail($id) { log_activity('mail'); }
function pg_order_cancel_refund_owed($order) { $left = $order['total'] - $order['refunded_amount']; return array('payment' => $left, 'gift_card' => 0, 'total' => $left); }
function pg_refund_attempt_open($id) { return null; }
function pg_refund_elsewhere($id, $amount) { return array('amount' => 0); }
function pg_refund_elsewhere_asks($found, $confirmed) { return false; }
function pg_refund_elsewhere_log($number, $found) { }
function pg_credit_refund_card_base($amount) { return $amount; }
function pg_credit_refund_bonus() { return 0; }
function pg_order_card_rate_for($id) { return 1.0; }
function pg_order_card_rate($order) { return 1.0; }
function pg_order_money_step($id) { return 1; }
function pg_payment_refund_driver($order) { return 'stand_in'; }
function pg_payment_provider_label($driver) { return 'Stand-in'; }
function pg_refund_attempts_ready() { return true; }
function pg_refund_attempt_start($order, $driver, $cents) { return array('id' => 1, 'amount' => $cents); }
function pg_order_refund_given($asked, $said, $step) { return $asked; }
function pg_refund_attempt_given($attempt, $cents) { return $attempt; }
function pg_order_refund_short_text($done) { return ""; }
function pg_refund_attempt_order($order, $attempt) { return $order; }
function pg_order_money_asked($order) { return (int) $order['total']; }
function pg_order_short_asked($order) { return (int) ($order['gift_card_short'] ?? 0); }
function pg_order_exchanged_away($order) { return 0; }
function pg_order_refund_open($order) { return array('left' => $order['total'] - $order['refunded_amount'], 'paid_back' => 0); }
function pg_order_refund_source($id, $user) { return null; }
function pg_order_refund_lines_needed($user) { return false; }
function pg_order_refund_erp_on() { return false; }
function pg_order_gift_card_owed($id) { return 0; }
function pg_order_refund_mail_asked($send, $message) { return array('send' => true, 'message' => ''); }
function pg_order_amount_currency($order, $currency) { return $currency; }
function pg_money_fraction_refusal() { return ''; }
function pg_audit_fetch($table, $id) { return array(); }
function waf_table_has_column($table, $column) { return false; }
function pg_payment_call($driver, $what, $args) { log_activity('sent ' . $args[1]); usleep(300000); return array('success' => true, 'unclear' => false, 'error' => '', 'log' => array(), 'refund_reference' => 'r1'); }
function pg_order_refund_book($plan) { db("UPDATE orders SET refunded_amount = refunded_amount + " . (int) $plan['cents'] . " WHERE id = 7"); return array('ok' => true, 'refunded_total' => 0) + $plan; }
function pg_order_refund_follow($done) { log_activity('followed'); return array('cancelled' => null, 'told' => null); }
function pg_credit_refund_possible($user) { return true; }
function pg_order_rights_user_id($order) { return 5; }
function pg_credit_refund_issue($account, $amount) { db("INSERT INTO cards (amount) VALUES (" . (int) $amount . ")"); return array('card_id' => (int) $GLOBALS['pdo']->lastInsertId(), 'credit' => $amount); }
function pg_credit_refund_reason($number) { return ''; }
function pg_credit_refund_order_money($order, $amount) { return (string) $amount; }
function pg_credit_refund_cancel_mail($order, $amount, $credit) { log_activity('mail'); return true; }
function pg_order_log_number($order) { return (string) $order['order_number']; }
function pg_order_log_money($amount) { return (string) $amount; }
function pg_order_money($order, $amount) { return (string) $amount; }
function pg_return_money_text($amount, $order = null) { return (string) $amount; }
function ws_order_money_out($order, $amount) { return (string) $amount; }
function ws_money_out($amount) { return (string) $amount; }

pg_test_functions_define(array(
	'includes/workspace/change_order_documents.php' => array('ws_order_documents_write'),
	'includes/workspace/change_order_money.php'     => array('ws_order_money_write'),
	'includes/workspace/change_order_part_paid.php' => array('ws_order_part_paid_asked'),
	'includes/workspace/change_order_refund.php'    => array('ws_order_refund_write'),
	'includes/fn/order_refund.php'                  => array('pg_order_refund_send', 'pg_order_refund_plan'),
	'includes/fn/order_refund_stock.php'            => array('pg_order_refund_cancels', 'pg_order_refund_all_back'),
	'includes/fn/payments.php'                      => array('pg_order_refund_moved_error'),
	'includes/fn/ecommerce.php'                     => array('pg_order_record_payment', 'pg_order_mark_paid'),
	'includes/fn/cash_on_delivery.php'              => array('pg_order_cod_remainder'),
	'includes/fn/order_status.php'                  => array('pg_order_payment_shown_text'),
	'includes/fn/order_refund_processed.php'        => array('pg_order_refund_shown_refusal'),
	'includes/fn/store_credit_refunds.php'          => array('pg_credit_refund_cancelled_order', 'pg_credit_refund_card_id'),
), '', function ($code) {
	return preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', str_replace('mysqli_affected_rows(db::$con)', '$GLOBALS[\'affected\']', $code));
});

// Both are here before either starts.
touch($folder . '/here-' . $person);

for ($i = 0; ($i < 500) && (count(glob($folder . '/here-*')) < 2); $i++) {
	usleep(10000);
}

echo json_encode(ws_order_documents_write(array('id' => (int) $person, 'ecommerce' => true), $action, array('id' => 7, 'order_number' => '1007'), json_decode($values, true)));
