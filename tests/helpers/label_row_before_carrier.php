<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The functions that ask a carrier label service for a label, copied into
 * this namespace over an SQLite database and a service played by a stand-in.
 * Not a test file: tests/label_row_before_carrier_test.php requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace pg_label_row;

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_label_auto.php');

class db
{
	public static $con = null;
	public static $changed = 0;
	// A pattern of the writes the database refuses, '' for none.
	public static $refuse = '';
	// What the service answers, the labels it was asked for, and the rows
	// that stood while it answered.
	public static $answer = array();
	public static $asked = 0;
	public static $standing = array();
	public static $log = array();
	public static $recorded = array();
}

function e($value) { return str_replace("'", "''", (string) $value); }
function error_log($text) { db::$log[] = $text; }
function log_activity($text, $user = '') { db::$log[] = $text; }
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }
function pg_db_guard_wait_back($seconds) { }
function pg_command_line() { return true; }
function pg_shipment_labels_link_returns() { return true; }

function db_q($sql, array $params = array())
{
	if ((db::$refuse !== '') && preg_match(db::$refuse, $sql)) {
		return false;
	}

	// "INSERT … SET" and "INSERT IGNORE" as SQLite writes them.
	if (preg_match('/^INSERT (IGNORE )?INTO shipment_labels SET (.*)$/s', $sql, $match)) {
		preg_match_all("/`(\w+)` = ('(?:[^']|'')*')/", $match[2], $pairs);
		$sql = 'INSERT ' . ($match[1] ? 'OR IGNORE ' : '') . 'INTO shipment_labels (' . implode(', ', $pairs[1]) . ') VALUES (' . implode(', ', $pairs[2]) . ')';
	}

	$result = db::$con->prepare($sql);

	try {
		$result->execute(array_values($params));
	} catch (\PDOException $refused) {
		return false;
	}

	db::$changed = $result->rowCount();

	return $result;
}

function db($sql) { return db_q($sql) !== false; }
function db_item($sql) { $row = db_q($sql)->fetch(\PDO::FETCH_ASSOC); return $row ? $row : ''; }

function pg_label_fields($driver) { return array(); }
function pg_label_settings($driver) { return array(); }
function pg_label_account($fields, $settings) { return array(); }
function pg_label_driver($driver) { return array('label' => 'Carrier'); }
function pg_label_can($driver, $operation) { return false; }
function pg_shipment_label_driver_name($driver) { return 'Carrier'; }
function pg_shipment_label_store($name, $document) { return true; }
function pg_shipment_label_profit($order_id, $label_id, $price, $now) { db::$recorded[] = array('cost', $label_id); }
function pg_shipment_record($order_id, $ship_to_id, $number, $options) { db::$recorded[] = array('parcel', $number); return array('ok' => true, 'number' => $number); }

function pg_label_call($driver, $operation, $args)
{
	db::$asked++;
	db::$standing = rows();

	if (db::$answer instanceof \Exception) {
		throw db::$answer;
	}

	return pg_label_answer('create', db::$answer);
}

// The automatic run's way in: the real refusal for an asked row, no lock.
function pg_shipment_label_create_check($ship_to_id)
{
	$refusal = pg_shipment_label_asked_refusal(pg_shipment_label_asked_row($ship_to_id, false));

	return array('ok' => $refusal['code'] === '', 'code' => $refusal['code'], 'error' => $refusal['error'], 'driver' => 'geliver');
}

function pg_shipment_label_create($ship_to_id, $user_id) { return ask($user_id, false, 0, $ship_to_id); }

foreach (array('ask', 'fill', 'asked_row', 'asked_where', 'asked_settle', 'asked_refusal', 'open', 'auto_try') as $name) {
	eval('namespace ' . __NAMESPACE__ . '; ' . \pg_test_function_source('pg_shipment_label_' . $name));
}

function pg_label_answer($operation, $answer) { return \pg_label_answer($operation, $answer); }

function start(array $answer)
{
	db::$con = new \PDO('sqlite::memory:');
	db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	db::$con->exec("CREATE TABLE shipment_labels (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, ship_to_id INT, number TEXT, driver TEXT, reference TEXT, barcode TEXT,
		label_format TEXT, label_file TEXT, state TEXT, is_return INT, user_id INT, created_at INT, cancelled_at INT, label_removed_at INT, order_return_id INT DEFAULT 0, UNIQUE (driver, reference))");
	db::$refuse = '';
	db::$answer = $answer;
	db::$asked = 0;
	db::$standing = db::$log = db::$recorded = array();
}

function rows() { return db::$con->query('SELECT * FROM shipment_labels ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC); }

function ask($user_id = 3, $return = false, $order_return_id = 0, $ship_to_id = 7)
{
	return pg_shipment_label_open('geliver', array('id' => 5, 'order_number' => 1005), array('id' => $ship_to_id), array(), $user_id, $return, $order_return_id);
}

function automatic($ship_to_id = 7)
{
	$now = time();

	return pg_shipment_label_auto_try(array('ship_to_id' => $ship_to_id, 'order_id' => 5, 'order_number' => 1005, 'paid_at' => $now), array('geliver' => 1), $now);
}
