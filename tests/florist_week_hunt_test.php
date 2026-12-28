<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop that delivers to several people on chosen days: units
 * refunded before they were sent in the Shipping Report and the list its
 * "No date" heading opens, the day of a pick wave's address after staff moved
 * it, the day on the packing slip and in the legal documents, and the count
 * in Pack's list of addresses.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');
require_once(__DIR__ . '/helpers/shipped_units_columns.php');

function florist_week_line($name, $quantity, $shipped, $to_send)
{
	return array(
		'quantity' => (string) $quantity,
		'shipped_quantity' => (string) $shipped,
		'units_to_send' => (string) $to_send,
		'product_id' => '1',
		'product_name' => $name,
		'live_product_id' => '1',
		'name' => $name,
		'short_description' => '',
		'ship_date' => '2027-02-12',
	);
}

// One of two bouquets was refunded before it was made: one is to be made.
function test_florist_week_report_leaves_refunded_units_out()
{
	$dates = array('2027-02-12', '2027-02-13');
	$lines = array(florist_week_line('BQ', 2, 0, 1), florist_week_line('BQ', 3, 1, 2), florist_week_line('BQ', 1, 1, 0));

	list(, $totals) = pg_shipping_report_count($lines, $dates, 'unshipped');
	pg_assert_same(3, (int) $totals['2027-02-12'], 'to make and send');
	list(, $totals) = pg_shipping_report_count($lines, $dates, 'shipped');
	pg_assert_same(2, (int) $totals['total'], 'sent');
	list(, $totals) = pg_shipping_report_count($lines, $dates, 'any');
	pg_assert_same(5, (int) $totals['total'], 'both: the refunded one is neither');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipping_report.php');
	pg_assert_contains('pg_order_item_units_to_send_sql(', $source, 'the report reads the units still to send');
}

// The list the "No date" heading opens holds the orders the column counts.
function test_florist_week_no_date_list_leaves_refunded_orders_out()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	// SQLite has CONCAT() of its own only since 3.44.
	$concat = function () {
		return implode('', func_get_args());
	};
	$driver_class = 'Pdo\\Sqlite';

	if (class_exists($driver_class)) {
		$db = new $driver_class('sqlite::memory:');
		$db->createFunction('CONCAT', $concat);
		$db->createFunction('UNIX_TIMESTAMP', 'strtotime');
	} else {
		$db = new PDO('sqlite::memory:');
		$db->sqliteCreateFunction('CONCAT', $concat);
		$db->sqliteCreateFunction('UNIX_TIMESTAMP', 'strtotime');
	}

	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, quantity INT, shipped_quantity INT, show_shipped_quantity INT)');
	$db->exec('CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, ship_date TEXT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, status TEXT, source TEXT, delivered_at INT DEFAULT 0, status_at INT DEFAULT 0, shipped_at INT DEFAULT 0)');
	$db->exec('CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, refund_type TEXT, notes TEXT)');
	$db->exec('CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, refunded_at INT)');
	$db->exec('CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)');
	$db->exec('INSERT INTO orders VALUES (1), (2), (3)');
	$db->exec("INSERT INTO ship_tos VALUES (1, '0000-00-00'), (2, '0000-00-00'), (3, '0000-00-00')");
	$db->exec('INSERT INTO order_items VALUES (1, 1, 1, 1, 0, 0), (2, 2, 2, 2, 0, 0), (3, 3, 3, 1, 1, 1)');
	$db->exec("INSERT INTO order_refunds VALUES (1, 1, 'refund', 'lines:1=1'), (2, 2, 'refund', 'lines:2=1')");
	pg_test_shipped_units_columns($db);

	foreach (array('unshipped' => array(2), 'shipped' => array(3), 'any' => array(2, 3)) as $status => $ids) {
		$list = $db->query('SELECT orders.id FROM orders WHERE ' . pg_order_list_no_ship_date_sql($status, true, true) . ' ORDER BY orders.id');
		pg_assert_true($list !== false, $status . ': the filter runs');
		pg_assert_same($ids, $list ? array_map('intval', $list->fetchAll(PDO::FETCH_COLUMN)) : null, $status);
	}
}

// Staff moved the day after the wave was made.
function test_florist_week_wave_follows_a_moved_day()
{
	$day = function ($number) {
		return mktime(0, 0, 0, 2, $number, 2027);
	};
	$row = function ($ship_to_id, $ship_by, $removed_at = 0, $wave_status = PG_WAVE_OPEN) {
		return array('ship_to_id' => $ship_to_id, 'order_id' => 100 + $ship_to_id, 'ship_by' => $ship_by, 'removed_at' => $removed_at, 'wave_status' => $wave_status);
	};

	$rows = pg_pick_wave_days_now(
		array($row(1, $day(12)), $row(2, $day(13)), $row(3, 0), $row(4, $day(10)), $row(5, $day(9), 1)),
		array(1 => $day(14), 2 => $day(12), 5 => $day(1))
	);
	pg_assert_same(array(4, 2, 1, 3, 5), array_column($rows, 'ship_to_id'), 'by the day of now, those that left last');
	pg_assert_same(array($day(10), $day(12), $day(14), 0, $day(9)), array_column($rows, 'ship_by'), 'one not read now, or gone, keeps its day');

	$closed = pg_pick_wave_days_now(array($row(1, $day(12), 0, PG_WAVE_CLOSED)), array(1 => $day(14)));
	pg_assert_same($day(12), $closed[0]['ship_by'], 'a closed wave tells what it was');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
	pg_assert_contains('pg_pick_wave_days_now($rows, ', $source, 'the wave\'s addresses read it');
}

function test_florist_week_slip_day()
{
	pg_assert_same(array(), pg_pick_slip_days('0000-00-00', '2027-02-12'), 'no day asked for: an estimate is not promised');
	pg_assert_same(array(), pg_pick_slip_days(null, null), 'nothing known');
	pg_assert_same(array('requested' => '2027-02-14'), pg_pick_slip_days('2027-02-14', '2027-02-14'), 'the same day once');
	pg_assert_same(array('requested' => '2027-02-14'), pg_pick_slip_days('2027-02-14', '0000-00-00'), 'no delivery date');
	pg_assert_same(array('requested' => '2027-02-14', 'delivery' => '2027-02-15'), pg_pick_slip_days('2027-02-14', '2027-02-15'), 'moved by staff');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/print_packing_slip.php');
	pg_assert_contains('pg_pick_slip_days($ship_to[\'arrival_date\'], $ship_to[\'delivery_date\'])', $source, 'the slip prints them');
}

// Two addresses, two days: each address says its own.
function test_florist_week_documents_say_whose_day()
{
	$values = function (array $days) {
		$ship_tos = array();

		foreach ($days as $index => $day) {
			$ship_tos[] = array('name' => 'Person ' . $index, 'address' => 'Street ' . $index, 'method' => 'Van', 'arrival_date' => $day);
		}

		return pg_legal_document_values(array(), array(), $ship_tos, array(), array(), 'strval')['text'];
	};

	$two = $values(array('30/12/2026', '31/12/2026'));
	pg_assert_same("Person 0\nStreet 0 (30/12/2026)\n\nPerson 1\nStreet 1 (31/12/2026)", $two['delivery_address']);
	pg_assert_same('30/12/2026, 31/12/2026', $two['arrival_date']);

	$one = $values(array('30/12/2026', ''));
	pg_assert_same("Person 0\nStreet 0 (30/12/2026)\n\nPerson 1\nStreet 1", $one['delivery_address'], 'a day of one address only');
	pg_assert_same("Person 0\nStreet 0\n\nPerson 1\nStreet 1", $values(array('30/12/2026', '30/12/2026'))['delivery_address'], 'one day for all is said once');
	pg_assert_same("Person 0\nStreet 0", $values(array('30/12/2026'))['delivery_address']);
}

function test_florist_week_pack_list_counts_one_unit()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/pack.php');
	pg_assert_contains("(\$choice['units'] === 1) ? '{var:1} unit' : '{var:1} units'", $source, 'one unit, two units');
}
