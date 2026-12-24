<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a delivery date a person saves on an address with a parcel
 * makes the address read Delivered: the date alone proves nothing
 * (pg_order_view_address_shipping()), so it has to reach the parcel
 * (pg_shipment_delivery_entered(), pg_shipment_delivered()), and a date
 * taken back has to leave it (pg_shipment_correction_delivery()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/shipping.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php';

// Runs pg_shipment_delivered() in a PHP of its own over an address with two
// numbered parcels on their way, on an SQLite copy of the table, and returns
// the parcels' statuses after its write. Null when that cannot be run here.
function order_delivery_date_test_statuses($arrived)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')
		|| !class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdeldate');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
date_default_timezone_set('UTC');
define('PG_FUNCTIONS_DIR', $pg_dir);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, ship_to_id INT, number TEXT, status TEXT, status_at INT, shipped_at INT, delivered_at INT, created_at INT, source TEXT)");
$left = time() - 86400;
$pdo->exec("INSERT INTO shipping_tracking_numbers VALUES (1, 7, 'A1', 'in_transit', $left, $left, 0, $left, 'panel'), (2, 7, 'A2', 'created', $left, $left, 0, $left, 'panel')");

function pg_schema_has($table, $column = '') { return true; }
function pg_shipping_default_carrier() { return ''; }

function db_items($sql)
{
	return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function db_item($sql)
{
	if (strpos($sql, 'FROM ship_tos') !== false) {
		return array('id' => 7, 'order_id' => 3, 'order_number' => '1003', 'contact_id' => 0, 'billing_email_address' => '');
	}
	$rows = db_items($sql);
	return $rows ? $rows[0] : array();
}

function db_value($sql)
{
	$row = db_item($sql);
	return $row ? reset($row) : '';
}

// The parcels are read back as soon as they are written: what follows only
// announces the arrival.
function db($sql)
{
	$GLOBALS['pdo']->exec($sql);
	echo json_encode(array_column(db_items('SELECT status FROM shipping_tracking_numbers ORDER BY id'), 'status'));
	exit(0);
}

require $pg_dir . '/includes/fn/shipping.php';

pg_shipment_delivered(7, strtotime($arrived . ' 12:00:00'), array('notify' => false));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$arrived = ' . var_export((string) $arrived, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$statuses = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($statuses)) ? $statuses : array('error: ' . implode("\n", $lines));
}

function test_order_delivery_date_saved_on_a_parcel_reads_delivered()
{
	$today = date('Y-m-d');
	$yesterday = date('Y-m-d', strtotime('-1 day'));
	$tomorrow = date('Y-m-d', strtotime('+1 day'));
	$address = array('ship_date' => $yesterday, 'delivery_date' => $yesterday,
		'lines' => array(array('quantity' => 2, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0)),
		'parcels' => array('in_transit', 'created'));

	pg_assert_same('shipped', pg_order_view_address_shipping($address), 'before the save');
	pg_assert_true(pg_shipment_delivery_entered($tomorrow, $yesterday, $today), 'the estimate replaced by the day it arrived is an arrival');

	$statuses = order_delivery_date_test_statuses($yesterday);

	if ($statuses === null) {
		pg_assert_true(true, 'PHP or SQLite cannot be started here');
		return;
	}

	pg_assert_same(array('delivered', 'delivered'), $statuses, 'the save reaches both parcels');
	pg_assert_same('delivered', pg_order_view_address_shipping(array('parcels' => $statuses) + $address), 'after the save');
}

function test_order_delivery_date_taken_back_no_longer_reads_delivered()
{
	$now = strtotime('2026-12-23 15:00:00');
	$rows = array(array('id' => 5, 'number' => 'A1', 'status_at' => strtotime('2026-12-20 09:30:00'), 'delivered_at' => strtotime('2026-12-16 12:00:00')));

	foreach (array('', '2026-12-28') as $after) {
		$times = pg_shipment_correction_delivery($rows, '2026-12-16', $after, $now);
		pg_assert_same(array(5 => 0), $times, 'the parcel loses the delivery');
		$status = ($times[5] > 0) ? 'delivered' : 'created';
		pg_assert_same('shipped', pg_order_view_address_shipping(array('delivery_date' => $after, 'lines' => array(), 'parcels' => array($status))), 'and the address reads Shipped');
	}
}
