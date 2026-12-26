<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one address whose goods go in two parts, a wardrobe today and
 * the table two weeks later: nobody is told that the order was delivered or
 * loses the right to return while a part is still in the shop, and a
 * carrier's word about one parcel is not kept on another.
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
require_once PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/returns.php';

// The units of an address's lines, each given as quantity, shipped quantity
// (null for none typed) and refunded units; $tracked: a parcel left.
function order_sent_in_parts_units($lines, $tracked = false)
{
	$rows = array();

	foreach ($lines as $key => $line) {
		$rows[] = array(
			'id' => $key + 1,
			'quantity' => $line[0],
			'shipped_quantity' => (int) $line[1],
			'show_shipped_quantity' => ($line[1] === null) ? 0 : 1,
			'tracked' => $tracked,
			'refunded' => $line[2] ?? 0,
			'returned' => 0,
		);
	}

	return pg_units_to_send(array('type' => '', 'order_date' => 1000000), $rows, 1000000, 90);
}

function test_order_sent_in_parts_is_told_from_the_units()
{
	pg_assert_true(pg_units_part_sent(order_sent_in_parts_units(array(array(1, 1), array(1, 0)))), 'the wardrobe went, the table did not');
	pg_assert_true(pg_units_part_sent(order_sent_in_parts_units(array(array(1, 1), array(1, null)))), 'nothing typed for the table');
	pg_assert_true(pg_units_part_sent(order_sent_in_parts_units(array(array(1, null), array(1, 0)), true)), 'a parcel, and a typed 0');
	pg_assert_true(pg_units_part_sent(order_sent_in_parts_units(array(array(4, 3)))), 'three chairs of four');

	pg_assert_false(pg_units_part_sent(order_sent_in_parts_units(array(array(1, 1), array(1, 1)))), 'all sent');
	pg_assert_false(pg_units_part_sent(order_sent_in_parts_units(array(array(1, 1), array(1, 0, 1)))), 'the rest was refunded before it was sent');
	pg_assert_false(pg_units_part_sent(order_sent_in_parts_units(array(array(1, null), array(1, null)), true)), 'a shop that types tracking numbers alone');
	pg_assert_false(pg_units_part_sent(order_sent_in_parts_units(array(array(1, null), array(1, null)))), 'a shop that types a delivery date alone');
	pg_assert_false(pg_units_part_sent(array()));
}

// "Your order has been delivered" and the survey after it wait for the save
// that records the last part's own delivery.
function test_order_sent_in_parts_is_not_announced_as_delivered()
{
	$update = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php');

	pg_assert_contains("'first' => !pg_ship_to_part_sent(\$order['id'], \$delivered_recipient['id'])", $update);
	pg_assert_true(strpos($update, 'shipped_quantity = \'" . e($shipped_quantity)') < strpos($update, 'pg_ship_to_part_sent('), 'asked once the quantities of the save are written');
}

// The 14 days run from the last part. Here the wardrobe's parcel arrived on
// 1 December and the table is still in the workshop on the 20th.
function test_order_sent_in_parts_keeps_the_return_window_open()
{
	$today = '2026-12-20';
	$dates = array('delivered' => '2026-12-01', 'parcel_delivered' => '2026-12-01', 'ship_date' => '2026-11-30', 'delivery_date' => '2026-12-01', 'parcel_sent' => '2026-11-30');

	pg_assert_false(pg_return_window($dates, $today)['open'], 'all of it delivered: the period has ended');

	$window = pg_return_window(pg_return_dates_part_sent($dates, $today), $today);
	pg_assert_true($window['open']);
	pg_assert_true($window['estimated'], 'nobody knows yet when the rest arrives');
	pg_assert_same('2026-12-20', $window['delivered'], 'not before today');
	pg_assert_same('2027-01-03', $window['deadline']);

	$window = pg_return_window(pg_return_dates_part_sent(array('delivery_date' => '2027-01-08') + $dates, $today), $today);
	pg_assert_same('2027-01-22', $window['deadline'], 'the day the shop promised for the rest');

	$window = pg_return_window(pg_return_dates_part_sent(array(), $today), $today);
	pg_assert_same('2027-01-03', $window['deadline'], 'no date at all');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	pg_assert_contains('pg_ship_to_part_sent($order_id, $ship_to_id)', $source);
}

// Runs pg_shipment_delivered() in a PHP of its own over an address with two
// parcels on their way and returns their statuses after its write. Null when
// that cannot be run here.
function order_sent_in_parts_statuses($options)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')
		|| !class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgparts');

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
$pdo->exec("INSERT INTO shipping_tracking_numbers VALUES (1, 7, 'WARDROBE', 'in_transit', $left, $left, 0, $left, 'carrier'), (2, 7, 'TABLE', 'in_transit', $left, $left, 0, $left, 'carrier')");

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

// The order's id; the address was not announced yet.
function db_value($sql) { return (strpos($sql, 'delivered_told_at') !== false) ? 0 : 3; }

// Read back as soon as they are written: what follows only announces.
function db($sql)
{
	$GLOBALS['pdo']->exec($sql);
	echo json_encode(array_column(db_items('SELECT status FROM shipping_tracking_numbers ORDER BY id'), 'status'));
	exit(0);
}

require $pg_dir . '/includes/fn/shipping.php';

pg_shipment_delivered(7, time(), $options);
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$options = ' . var_export($options, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$statuses = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($statuses)) ? $statuses : array('error: ' . implode("\n", $lines));
}

// The carrier says that the wardrobe's parcel arrived; the table's is on its
// way, and goes on being asked about.
function test_order_sent_in_parts_a_carrier_speaks_for_one_parcel()
{
	$statuses = order_sent_in_parts_statuses(array('notify' => false, 'parcel' => 1));

	if ($statuses === null) {
		pg_assert_true(true, 'no second PHP or no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array('delivered', 'in_transit'), $statuses);
	pg_assert_same(array('delivered', 'delivered'), order_sent_in_parts_statuses(array('notify' => false)), 'a date staff type is the address\'s');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipment_tracking.php');
	pg_assert_contains("'parcel' => \$recorded['id']", $source);
}
