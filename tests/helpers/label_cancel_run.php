<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cancelling of a carrier label and its Site API handler, copied into
 * this namespace over an SQLite database and a service played by a
 * stand-in. Not a test file: tests/shipment_label_cancel_api_test.php
 * requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace pg_label_cancel;

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

class run
{
	public static $con = null;
	// What the service answers; a string is a statement run while it is asked.
	public static $answer = array();
	public static $during = '';
	public static $can = true;
	public static $dry = false;
	public static $asked = array();
	public static $log = array();
	public static $cost = array();
	public static $kept = null;
	public static $taken = false;
	public static $locks = array();
}

class said extends \Exception
{
	public $out;

	public function __construct($out)
	{
		parent::__construct('answered');
		$this->out = $out;
	}
}

function e($value) { return str_replace("'", "''", (string) $value); }
function db($sql) { run::$con->exec($sql); return true; }
function db_item($sql) { $row = run::$con->query($sql)->fetch(\PDO::FETCH_ASSOC); return $row ? $row : ''; }

function db_value($sql)
{
	if (preg_match('/^SELECT (GET|RELEASE)_LOCK/', $sql, $match)) {
		run::$locks[] = $match[1];

		return run::$taken ? '0' : '1';
	}

	return (string) run::$con->query($sql)->fetchColumn();
}

function api_row($sql) { $row = db_item($sql); return $row ? $row : null; }
function log_activity($text, $user = '') { run::$log[] = $text; }

function api_current_app() { return array('name' => 'Depo', 'api_key' => 'pg_live_x', 'owner' => array('username' => 'admin')); }

function pg_shipment_labels_ready() { return true; }
function pg_shipment_label_lock_name($ship_to_id) { return 'address_' . (int) $ship_to_id; }
function pg_label_can($driver, $operation) { return run::$can && ($operation === 'cancel'); }
function pg_label_ready($driver) { return run::$can; }
function pg_label_fields($driver) { return array(); }
function pg_label_settings($driver) { return array(); }
function pg_label_account($fields, $settings) { return array(); }
function pg_shipment_rows($ship_to_id) { return array(array('number' => 'TRK1'), array('number' => 'TRK2')); }
function pg_shipment_prune($ship_to_id, $numbers) { run::$kept = array_values($numbers); }
function pg_shipment_label_profit($order_id, $label_id, $price, $now) { run::$cost[] = $label_id; }

function pg_label_call($driver, $operation, $args)
{
	run::$asked[] = array($driver, $operation, $args[0]);

	if (run::$during !== '') {
		db(run::$during);
	}

	return \pg_label_answer($operation, run::$answer);
}

function api_fail($status, $code, $message, $details = null) { throw new said(array($status, $code, $message)); }
function api_fail_not_found($what) { api_fail(404, 'not_found', $what); }
function api_fail_server() { api_fail(500, 'server_error', ''); }
function api_ok($data) { throw new said(array(200, $data['state'], $data)); }
function api_order_label_base_url() { return 'https://shop.test/pinegrap/integration.php'; }

function api_dry_run_stop($would, $object, $detail)
{
	if (run::$dry) {
		throw new said(array('dry', $would, $detail));
	}
}

foreach (array('pg_shipment_label_cancel', 'pg_shipment_label_cancel_locked', 'api_orders_label_cancel') as $name) {
	eval('namespace ' . __NAMESPACE__ . '; ' . \pg_test_function_source($name));
}

// The check asks the stand-in for the driver, so it is a copy as well.
eval('namespace ' . __NAMESPACE__ . '; ' . \pg_test_function_source('pg_shipment_label_cancel_check'));

function start(array $answer, array $row = array())
{
	run::$con = new \PDO('sqlite::memory:');
	run::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	run::$con->exec("CREATE TABLE orders (id INTEGER, order_number INTEGER)");
	run::$con->exec("INSERT INTO orders VALUES (7, 1007)");

	$row += array(
		'id' => 42, 'order_id' => 7, 'ship_to_id' => 9, 'number' => 'TRK1', 'driver' => 'geliver', 'reference' => 'shp-77', 'barcode' => '',
		'label_format' => 'pdf', 'label_file' => 'a.pdf', 'state' => 'active', 'is_return' => 0, 'user_id' => 3, 'created_at' => 1790000000,
		'cancelled_at' => 0, 'label_removed_at' => 0, 'order_return_id' => 0, 'pickup_ref' => '', 'pickup_at' => 0,
	);

	run::$con->exec('CREATE TABLE shipment_labels (' . implode(', ', array_keys($row)) . ')');
	run::$con->prepare('INSERT INTO shipment_labels VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));

	run::$answer = $answer;
	run::$during = '';
	run::$can = true;
	run::$dry = false;
	run::$taken = false;
	run::$locks = array();
	run::$asked = run::$log = run::$cost = array();
	run::$kept = null;
}

function state() { return db_value('SELECT state FROM shipment_labels'); }

function call($label_id = 42, $order_id = 7)
{
	try {
		api_orders_label_cancel(array('id' => $order_id, 'label_id' => $label_id));
	} catch (said $said) {
		return $said->out;
	}

	return array();
}
