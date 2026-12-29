<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The orders pass of one marketplace account and what settles an import that
 * stopped, copied into this namespace over an SQLite database, with an
 * importer that fails where a test tells it to. Not a test file:
 * tests/marketplace_import_stopped_test.php requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace pg_import_stopped;

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/sqlite.php');

class db
{
	public static $con = null;
	public static $changed = 0;
}

class run
{
	public static $packages = array();
	// package id => 'before' or 'after' the order is written
	public static $fail = array();
	public static $throws = false;
	public static $throws_seen = array();
	public static $log = array();
	public static $bell = array();
	public static $statements = array();
	public static $outcome = null;
	public static $read_to = 0;
}

function e($value) { return str_replace("'", "''", (string) $value); }
function db($sql) { db::$changed = (int) db::$con->exec($sql); return true; }
function db_items($sql) { return db::$con->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_value($sql) { return (string) db::$con->query($sql)->fetchColumn(); }
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_query($con, $sql) { run::$statements[] = $sql; return true; }
function pg_db_guard_stop_if_lost() {}
function error_log($text) { return true; }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_pad((array) $text['vars'], 2, ''), $text['string']) : $text; }
function log_activity($text, $user = '') { run::$log[] = $text; }
function create_notification($values) { run::$bell[] = $values; }

function pg_error_throws($set = null)
{
	if ($set !== null) {
		run::$throws = (bool) $set;
	}

	return run::$throws;
}

function mp_call($provider, $operation, $args)
{
	return array('ok' => true, 'error' => '', 'data' => array('packages' => run::$packages, 'complete' => true, 'read_to' => run::$read_to));
}

function mp_account($id) { return null; }
function mp_sync_approve_account($account) { return null; }
function mp_sync_approve_pending($account) {}
function mp_sync_ship_pending($account) {}
function mp_order_cancellations_first($account, $packages) { return $packages; }
function mp_account_outcome($id, $ok, $error = '') { run::$outcome = $ok; }

// The writes of an import in their order: the map row, the order, its lines,
// the map row again.
function mp_import_order($account, $package)
{
	run::$throws_seen[] = run::$throws;

	$id = $package['remote_package_id'];
	$fail = run::$fail[$id] ?? '';
	$known = db_item("SELECT id, status, order_id FROM marketplace_order_map WHERE remote_package_id = '" . e($id) . "'");

	if ($known && ($known['status'] !== 'failed')) {
		if ($fail === 'known') {
			throw new \RuntimeException('Lock wait timeout exceeded');
		}

		return array('ok' => true, 'order_id' => (int) $known['order_id'], 'skipped' => true, 'error' => '');
	}

	if ($known) {
		db("UPDATE marketplace_order_map SET status = 'importing' WHERE id = " . (int) $known['id']);
		$map_id = (int) $known['id'];
	} else {
		db("INSERT INTO marketplace_order_map (order_id, status, remote_order_id, remote_package_id, last_error, imported_timestamp, updated_timestamp)
			VALUES (0, 'importing', '" . e($package['remote_order_id']) . "', '" . e($id) . "', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP())");
		$map_id = (int) db::$con->lastInsertId();
	}

	mp_import_claim_held($map_id);

	if ($fail === 'before') {
		throw new \RuntimeException('Lock wait timeout exceeded');
	}

	db("INSERT INTO orders (type, transaction_id, last_modified_timestamp) VALUES ('marketplace', '" . e($package['remote_order_id']) . "', UNIX_TIMESTAMP())");
	$order_id = (int) db::$con->lastInsertId();

	if ($fail === 'after') {
		throw new \RuntimeException('Lock wait timeout exceeded');
	}

	db("UPDATE marketplace_order_map SET order_id = " . $order_id . ", status = 'imported' WHERE id = " . $map_id);

	return array('ok' => true, 'order_id' => $order_id, 'skipped' => false, 'error' => '');
}

foreach (array('mp_import_claim_held', 'mp_import_order_caught', 'mp_import_left_state', 'mp_import_settle', 'mp_import_settle_left',
	'mp_order_failed', 'mp_sync_orders_held', 'mp_sync_orders_account') as $name) {
	if (function_exists($name)) {
		eval('namespace ' . __NAMESPACE__ . '; use Throwable; ' . str_replace("= 'mp_import_order'", "= '" . __NAMESPACE__ . "\\mp_import_order'", \pg_test_function_source($name)));
	}
}

// Packages 1, 2 and 3 of the orders R1, R2 and R3; the cursor is five
// minutes old.
function start(array $fail = array(), $cursor_age = 300)
{
	db::$con = \pg_test_sqlite(array('UNIX_TIMESTAMP' => 'time'));

	db("CREATE TABLE marketplace_order_map (id INTEGER PRIMARY KEY, order_id INTEGER, status TEXT, remote_order_id TEXT, remote_package_id TEXT,
		last_error TEXT, imported_timestamp INTEGER, updated_timestamp INTEGER)");
	db("CREATE TABLE orders (id INTEGER PRIMARY KEY, type TEXT, transaction_id TEXT, last_modified_timestamp INTEGER)");
	db("CREATE TABLE marketplace_accounts (id INTEGER PRIMARY KEY, last_order_pull INTEGER, updated_timestamp INTEGER)");
	db("INSERT INTO marketplace_accounts VALUES (4, " . (time() - $cursor_age) . ", 0)");

	run::$packages = array();

	foreach (array(1, 2, 3) as $n) {
		run::$packages[] = array('remote_package_id' => 'P' . $n, 'remote_order_id' => 'R' . $n);
	}

	run::$fail = $fail;
	run::$throws = false;
	run::$throws_seen = run::$log = run::$bell = run::$statements = array();
	run::$outcome = null;
	run::$read_to = time();
}

function pass()
{
	$summary = array('orders' => 0, 'order_errors' => 0);
	mp_sync_orders_account(array('id' => 4, 'provider' => 'n11', 'last_order_pull' => cursor()), $summary);

	return $summary;
}

function cursor() { return (int) db_value('SELECT last_order_pull FROM marketplace_accounts'); }

function map($package_id)
{
	$row = db_item("SELECT status, order_id, last_error FROM marketplace_order_map WHERE remote_package_id = '" . e($package_id) . "'");

	return $row ? array($row['status'], (int) $row['order_id'], $row['last_error']) : array();
}
