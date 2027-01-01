<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real folder access step of an order's completion
 * (pg_order_complete_line_folder_access()) over access rows held in an
 * array, for a shop in New York. Prints the rows each order leaves as JSON
 * after @@RESULT@@.
 *
 * Not a test file: tests/preorder_file_access_test.php runs it as a process
 * of its own, because it declares its own database helpers.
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
date_default_timezone_set('America/New_York');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

// folder id => expiration date of user 7.
$GLOBALS['preorder_run_acl'] = array();

function e($value)
{
	return addslashes((string) $value);
}

function db_item($sql)
{
	if (!preg_match("/aclfolder_folder = '(\d+)'/", $sql, $match)) {
		throw new Exception('Unexpected query: ' . $sql);
	}

	$folder = (int) $match[1];

	return isset($GLOBALS['preorder_run_acl'][$folder])
		? array('rights' => '1', 'expiration_date' => $GLOBALS['preorder_run_acl'][$folder]) : null;
}

function db($sql)
{
	throw new Exception('Unexpected query: ' . $sql);
}

function db_value($sql)
{
	// The lock of the buyer's access is free.
	if (preg_match('/^SELECT (GET|RELEASE)_LOCK\(/', $sql)) {
		return 1;
	}

	return (strpos($sql, 'SELECT COUNT(*) FROM aclfolder') === 0) ? (int) (bool) db_item($sql) : db($sql);
}

function db_q($sql, $values)
{
	if (strpos($sql, 'INSERT INTO aclfolder ') === 0) {
		list(, $folder, , $end) = $values;
	} elseif (preg_match("/^UPDATE aclfolder .*aclfolder_folder = '(\d+)'/s", $sql, $match)) {
		list($folder, $end) = array($match[1], $values[1]);
	} else {
		return db($sql);
	}

	$GLOBALS['preorder_run_acl'][(int) $folder] = $end;

	return true;
}

// Whether the upgrade has added order_items.access_from.
$GLOBALS['preorder_run_upgraded'] = true;

// No folder here was a deleted note's or conversation's.
function pg_folders_right_refused_ids()
{
	return array();
}

function pg_schema_has($table, $column)
{
	return ($column !== 'access_from') || $GLOBALS['preorder_run_upgraded'];
}

require PG_FUNCTIONS_DIR . '/includes/fn/preorder.php';
require PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php';

function preorder_run_line($folder, array $changes = array())
{
	return $changes + array('grant_private_access' => '1', 'private_folder' => (string) $folder, 'private_days' => '30',
		'quantity' => '1', 'send_to_page' => '0', 'price' => '1000', 'inventory' => '0', 'inventory_quantity' => '0',
		'preorder' => '0', 'preorder_date' => null);
}

// The gate and the step as pg_order_complete_lines() calls them.
function preorder_run_complete(array $lines)
{
	foreach ($lines as $line) {
		if (!pg_preorder_line_access_waits(pg_preorder_line_date($line, date('Y-m-d')))) {
			pg_order_complete_line_folder_access($line, 7);
		}
	}
}

$day = date('Y-m-d', strtotime('+21 day'));
$waits = array('preorder' => '1', 'preorder_date' => $day);

$orders = array(
	'out now' => array(preorder_run_line(3)),
	'pre-order' => array(preorder_run_line(4, $waits)),
	'one of each' => array(preorder_run_line(3), preorder_run_line(4, $waits)),
	'free pre-order' => array(preorder_run_line(4, array('price' => '0') + $waits)),
	'no end date' => array(preorder_run_line(4, array('private_days' => '0') + $waits)),
	'stock is in' => array(preorder_run_line(4, array('inventory' => '1', 'inventory_quantity' => '5') + $waits)),
	'day has come' => array(preorder_run_line(4, array('preorder' => '1', 'preorder_date' => date('Y-m-d')))),
);

$result = array('from_today' => date('Y-m-d', strtotime('+30 day')), 'orders' => array());

foreach ($orders as $name => $lines) {
	$GLOBALS['preorder_run_acl'] = array();

	preorder_run_complete($lines);
	$result['orders'][$name] = $GLOBALS['preorder_run_acl'];
}

// Files land before the upgrade: a line that could not keep its day opens
// with its order.
$GLOBALS['preorder_run_acl'] = array();
$GLOBALS['preorder_run_upgraded'] = false;
preorder_run_complete($orders['pre-order']);
$result['orders']['before the upgrade'] = $GLOBALS['preorder_run_acl'];

echo '@@RESULT@@' . json_encode($result);
