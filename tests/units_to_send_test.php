<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one reader of what has left the shop and what is still to
 * send (includes/fn/units_to_send.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

// The answers of an order placed $days ago, as array(refunded, sent,
// to_send, known) a line.
function units_to_send_test_read(array $lines, $type = 'online', $days = 1)
{
	$now = 1800000000;

	foreach ($lines as $index => $line) {
		$lines[$index] = $line + array('id' => $index + 1, 'quantity' => 3, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0, 'tracked' => false);
	}

	$out = array();

	foreach (pg_units_to_send(array('type' => $type, 'order_date' => $now - $days * 86400), $lines, $now, 90) as $line) {
		pg_assert_true(!$line['known'] || ($line['ordered'] === $line['refunded'] + $line['sent'] + $line['to_send']), 'the parts make the ordered quantity');
		$out[] = array($line['refunded'], $line['sent'], $line['to_send'], $line['known']);
	}

	return $out;
}

function test_units_to_send_nothing_recorded()
{
	pg_assert_same(array(array(0, 0, 3, true)), units_to_send_test_read(array(array())), 'a new order waits');
	pg_assert_same(array(array(0, 0, 3, true)), units_to_send_test_read(array(array()), 'online', 90), 'up to the last waiting day');
	pg_assert_same(array(array(0, 0, 0, false)), units_to_send_test_read(array(array()), 'online', 91), 'an old one: nobody knows');
	pg_assert_same(array(), units_to_send_test_read(array()), 'no line');
}

function test_units_to_send_sent()
{
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array()), 'local', 400), 'a counter sale was handed over');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('preorder_date' => '2030-01-01')), 'local'), 'a counter pre-order sold before its hand-over was kept: as it was');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('show_shipped_quantity' => '1')), 'local'), 'a counter line that is no pre-order');
	pg_assert_same(array(array(0, 0, 3, true)), units_to_send_test_read(array(array('preorder_date' => '2030-01-01', 'show_shipped_quantity' => '1')), 'local', 400), 'a counter pre-order waits for its hand-over');
	pg_assert_same(array(array(1, 1, 1, true)), units_to_send_test_read(array(array('preorder_date' => '2030-01-01', 'show_shipped_quantity' => '1', 'shipped_quantity' => '1', 'refunded' => 1)), 'local'), 'one handed over, one given back, one waits');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('tracked' => true))), 'a tracking number alone: the address left');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('shipped_quantity' => '3', 'show_shipped_quantity' => '1'))), 'marked shipped without a number');
	pg_assert_same(array(array(0, 1, 2, true)), units_to_send_test_read(array(array('shipped_quantity' => '1', 'show_shipped_quantity' => '1')), 'online', 400), 'in part, also on an old order');
	pg_assert_same(array(array(0, 1, 2, true)), units_to_send_test_read(array(array('shipped_quantity' => '1', 'show_shipped_quantity' => '1', 'tracked' => true))), 'the count goes before the number');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('shipped_quantity' => '9', 'show_shipped_quantity' => '1'))), 'never more than ordered');
}

function test_units_to_send_lines_of_one_address()
{
	pg_assert_same(array(array(0, 3, 0, true), array(0, 0, 3, true), array(0, 3, 0, true)), units_to_send_test_read(array(
		array('shipped_quantity' => 3, 'show_shipped_quantity' => 1, 'tracked' => true),
		array('show_shipped_quantity' => 1, 'tracked' => true),
		array('tracked' => true),
	), 'online', 400), 'a typed 0 stays, a line with none typed went with the parcel');

	pg_assert_same(array(array(0, 1, 2, true), array(0, 0, 3, true)), units_to_send_test_read(array(
		array('shipped_quantity' => 1, 'show_shipped_quantity' => 1),
		array(),
	)), 'no parcel: the line with none typed is still here');

	pg_assert_same(array(array(0, 3, 0, true), array(0, 0, 3, true)), units_to_send_test_read(array(
		array('tracked' => true),
		array(),
	)), 'a line of an address without one waits');
}

function test_units_to_send_refunded()
{
	pg_assert_same(array(array(1, 0, 2, true)), units_to_send_test_read(array(array('refunded' => 1, 'returned' => 0))), 'given back before it was sent');
	pg_assert_same(array(array(1, 2, 0, true)), units_to_send_test_read(array(array('shipped_quantity' => 2, 'show_shipped_quantity' => 1, 'refunded' => 1))), 'the unsent one');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('tracked' => true, 'refunded' => 1))), 'all sent: none was before');
	pg_assert_same(array(array(0, 2, 1, true)), units_to_send_test_read(array(array('shipped_quantity' => 2, 'show_shipped_quantity' => 1, 'refunded' => 1, 'returned' => 1))), 'one that came back in a return had been sent');
}

// A number typed alone speaks for what was still in the shop when it was
// typed: a unit refunded before it stayed there (#20747).
function test_units_to_send_refunded_before_the_number_was_typed()
{
	pg_assert_same(array(array(1, 2, 0, true)), units_to_send_test_read(array(array('tracked' => true, 'refunded' => 1, 'refunded_before' => 1))), 'before the parcel');
	pg_assert_same(array(array(1, 2, 0, true)), units_to_send_test_read(array(array('tracked' => true, 'refunded' => 2, 'refunded_before' => 1))), 'one before, one for goodwill after');
	pg_assert_same(array(array(3, 0, 0, true)), units_to_send_test_read(array(array('tracked' => true, 'refunded' => 3, 'refunded_before' => 3))), 'the whole line');
	pg_assert_same(array(array(1, 2, 0, true)), units_to_send_test_read(array(array('tracked' => true, 'refunded' => 1, 'refunded_before' => 1, 'returned' => 1))), 'another unit came back later');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('tracked' => true, 'refunded' => 1, 'refunded_before' => 1, 'returned' => 3))), 'all came back: all had been sent');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('tracked' => true, 'refunded' => 1, 'refunded_before' => 1, 'returned' => 1, 'recorded' => 1))), 'a return without money names the refunded unit');
	pg_assert_same(array(array(1, 2, 0, true)), units_to_send_test_read(array(array('shipped_quantity' => 2, 'show_shipped_quantity' => 1, 'tracked' => true, 'refunded' => 1, 'refunded_before' => 1))), 'a typed count is read as before');
}

// A refunded return keeps how many of its units had never left (#23110).
function test_units_to_send_a_return_refunded_before_it_left()
{
	$typed = array('quantity' => 6, 'shipped_quantity' => 5, 'show_shipped_quantity' => 1);
	$paid = function ($units, $unsent) {
		return array('returned' => $units, 'unsent' => $unsent, 'apart' => $units);
	};

	pg_assert_same(array(array(1, 5, 0, true), array(2, 2, 0, true)), units_to_send_test_read(array($typed + $paid(1, 1), array('quantity' => 4, 'shipped_quantity' => 2, 'show_shipped_quantity' => 1) + $paid(2, 2))), 'the rest marked as shipped after the refund');
	pg_assert_same(array(array(0, 5, 1, true)), units_to_send_test_read(array($typed + $paid(1, 0))), 'one of the five sent came back: one is still to go');
	pg_assert_same(array(array(0, 5, 1, true)), units_to_send_test_read(array($typed + array('returned' => 1))), 'a return from before the figure was kept is read as it was');
	pg_assert_same(array(array(1, 0, 5, true)), units_to_send_test_read(array(array('quantity' => 6) + $paid(1, 1))), 'nothing sent yet');
	pg_assert_same(array(array(2, 4, 0, true)), units_to_send_test_read(array(array('quantity' => 6, 'shipped_quantity' => 4, 'show_shipped_quantity' => 1) + $paid(3, 2))), 'one of three had been sent, the rest went later');
	pg_assert_same(array(array(1, 5, 0, true)), units_to_send_test_read(array($typed + $paid(2, 1))), 'two returns, one of a unit sent and one of a unit that was not');
	pg_assert_same(array(array(2, 0, 4, true)), units_to_send_test_read(array(array('quantity' => 6, 'refunded' => 1) + $paid(1, 1))), 'a refund by lines and a return with money name two units');
	pg_assert_same(array(array(1, 5, 0, true)), units_to_send_test_read(array($typed + array('refunded' => 1) + $paid(1, 0))), 'the unsent one was refunded by lines, a sent one came back');
	pg_assert_same(array(array(1, 0, 5, true)), units_to_send_test_read(array(array('quantity' => 6, 'refunded' => 1, 'returned' => 1, 'recorded' => 1, 'unsent' => 1, 'apart' => 0))), 'a return without money names the unit refunded by lines');
	pg_assert_same(array(array(6, 0, 0, true)), units_to_send_test_read(array(array('quantity' => 6) + $paid(6, 6))), 'the whole line');
}

// One address has its parcel, the other still waits for its own.
function test_units_to_send_a_return_from_two_addresses()
{
	$back = array('returned' => 1, 'unsent' => 1, 'apart' => 1);

	pg_assert_same(array(array(1, 2, 0, true), array(1, 0, 2, true)), units_to_send_test_read(array(
		array('tracked' => true) + $back,
		$back,
	)), 'each line by the parcel of its own address');
}

function test_units_to_send_a_return_refunded_before_the_number_was_typed()
{
	$line = array('quantity' => 6, 'tracked' => true);

	pg_assert_same(array(array(1, 5, 0, true)), units_to_send_test_read(array($line + array('returned' => 1, 'unsent' => 1, 'apart' => 1))), 'five went with the parcel');
	pg_assert_same(array(array(0, 6, 0, true)), units_to_send_test_read(array($line + array('returned' => 1, 'unsent' => 0, 'apart' => 1))), 'all six went, one came back');
	pg_assert_same(array(array(2, 4, 0, true)), units_to_send_test_read(array($line + array('refunded' => 1, 'refunded_before' => 1, 'returned' => 1, 'unsent' => 1, 'apart' => 1))), 'one more refunded by lines before the parcel');
	pg_assert_same(array(array(1, 5, 0, true)), units_to_send_test_read(array($line + array('refunded' => 1, 'refunded_before' => 1, 'returned' => 1, 'recorded' => 1, 'unsent' => 1, 'apart' => 0))), 'the same unit recorded as a return');
	pg_assert_same(array(array(6, 0, 0, true)), units_to_send_test_read(array($line + array('returned' => 6, 'unsent' => 6, 'apart' => 6))), 'none was left to go');
}

function test_units_to_send_refunds_before_a_time()
{
	$notes = array(array('at' => 100, 'lines' => array(5 => 1, 6 => 2)), array('at' => 200, 'lines' => array(5 => 1)), array('at' => 0, 'lines' => array(5 => 9)));

	pg_assert_same(1, pg_units_refunded_before($notes, 5, 200), 'the same second is not before');
	pg_assert_same(2, pg_units_refunded_before($notes, 5, 201));
	pg_assert_same(0, pg_units_refunded_before($notes, 5, 0), 'the parcel has no time');
	pg_assert_same(0, pg_units_refunded_before($notes, 7, 300));
}

// A bed whose frame stayed in the shop, refunded by a return of the whole
// bed: what never left is not sent out after its money went back.
function test_units_to_send_a_return_of_more_than_was_sent()
{
	pg_assert_same(array(array(3, 0, 0, true)), units_to_send_test_read(array(array('show_shipped_quantity' => 1, 'returned' => 3))), 'none had left: none is to send');
	pg_assert_same(array(array(1, 1, 1, true)), units_to_send_test_read(array(array('shipped_quantity' => 1, 'show_shipped_quantity' => 1, 'returned' => 2))), 'the one that left, and one that had not');
	pg_assert_same(array(array(2, 1, 0, true)), units_to_send_test_read(array(array('shipped_quantity' => 1, 'show_shipped_quantity' => 1, 'refunded' => 3, 'returned' => 2))), 'beside a refund by lines');
	pg_assert_same(array(array(1, 1, 1, true)), units_to_send_test_read(array(array('shipped_quantity' => 1, 'show_shipped_quantity' => 1, 'refunded' => 1, 'returned' => 2))), 'a unit both name counts once');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('tracked' => true, 'returned' => 3))), 'all sent, all back');
}

// A return asked for before the parcel left, and one of a part of the line:
// the units are read as they stand when the money has gone back.
function test_units_to_send_a_return_beside_a_parcel_that_leaves()
{
	$line = array('show_shipped_quantity' => 1);

	pg_assert_same(array(array(0, 0, 3, true)), units_to_send_test_read(array($line)), 'asked for, not refunded: all wait');
	pg_assert_same(array(array(0, 2, 1, true)), units_to_send_test_read(array(array('shipped_quantity' => 2, 'returned' => 2) + $line)), 'the two left before the refund: they came back');
	pg_assert_same(array(array(1, 0, 2, true)), units_to_send_test_read(array(array('returned' => 1) + $line)), 'one of three refunded unsent: two wait');
}

// The shelf, the lines that wait for stock, the order's deletion and the
// delivery note count a unit given back unsent once.
function test_units_to_send_given_back_unsent_counts_once()
{
	foreach (array('stock_count_held', 'stock_waiting', 'order_delete_stock') as $module) {
		require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
	}

	require_once PG_FUNCTIONS_DIR . '/includes/erp/waybill_units.php';

	$lines = array(array('id' => 1, 'quantity' => 3, 'shipped_quantity' => 1, 'show_shipped_quantity' => 1, 'returned' => 2));
	$units = pg_units_to_send(array('type' => 'online', 'order_date' => 1000), $lines, 1000, 90);

	pg_assert_same(1, pg_stock_count_held_units(3, 1, $units[1]), 'the shelf holds the one still to send');
	pg_assert_same(0, pg_stock_waiting_owed(3, 2, 1, $units[1]), 'the one here covers it, none is owed');
	$state = erp_waybill_units_state(array(array('id' => 1, 'product_id' => 7, 'product_name' => 'Frame', 'short_description' => 'Frame', 'quantity' => 3)), $units, array());
	pg_assert_same(2.0, (float) $state['total'], 'a note may list two of the three');

	$row = array('item' => 1, 'each' => 1, 'inventory' => 1, 'stock_taken' => 3, 'asked' => 3);
	pg_assert_same(2, pg_order_delete_stock_offer(array(array('settled' => 0) + $row), $units)['here'], 'nothing put back yet: the two that never left');
	pg_assert_same(1, pg_order_delete_stock_offer(array(array('settled' => 2) + $row), $units)['here'], 'the return put two back: one is left to give');
}

// A line of 3 units with 2 refunded, its address having the given parcels.
function units_to_send_test_parcels(array $parcels, array $line = array(), $days = 1)
{
	$left = array_filter($parcels, 'pg_shipment_left_shop');

	return units_to_send_test_read(array($line + array('refunded' => 2, 'tracked' => $left !== array())), 'online', $days);
}

function test_units_to_send_a_bought_label_has_not_left()
{
	// shipped_at is the moment the label was bought: it proves nothing.
	$label = array('number' => '1Z999', 'source' => 'carrier', 'status' => 'created', 'shipped_at' => 1799999000, 'delivered_at' => 0);

	pg_assert_same(array(array(2, 0, 1, true)), units_to_send_test_parcels(array($label)), 'a label nothing moved on: one unit is still to send');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_parcels(array(array('status' => 'in_transit') + $label)), 'the carrier\'s first scan: the address left');
	pg_assert_same(array(array(2, 0, 1, true)), units_to_send_test_parcels(array()), 'a voided label takes its number with it');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_parcels(array(array('delivered_at' => 1799999500) + $label)), 'a delivery date: it arrived');
	pg_assert_same(array(array(0, 0, 0, false)), units_to_send_test_parcels(array($label), array('refunded' => 0), 400), 'on an old order nobody knows, as with nothing recorded');
	pg_assert_same(array(array(2, 1, 0, true)), units_to_send_test_parcels(array($label), array('shipped_quantity' => 1, 'show_shipped_quantity' => 1)), 'marked as shipped with the parcel still created');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_parcels(array($label, array('source' => 'panel') + $label)), 'a number staff typed beside the label');
}

function test_units_to_send_which_parcel_has_left()
{
	$row = array('number' => 'T1', 'source' => 'carrier', 'status' => 'created', 'delivered_at' => 0);

	foreach (array('panel', 'api', 'csv', 'marketplace', 'shipworks', '') as $source) {
		pg_assert_true(pg_shipment_left_shop(array('source' => $source) + $row), 'a number from "' . $source . '" counts at once');
	}

	foreach (array('in_transit', 'out_for_delivery', 'delivered', 'returned', 'exception') as $status) {
		pg_assert_true(pg_shipment_left_shop(array('status' => $status) + $row), 'a label past created: ' . $status);
	}

	pg_assert_false(pg_shipment_left_shop(array('status' => 'mystery') + $row), 'an unknown status reads as created');
	pg_assert_false(pg_shipment_left_shop(array('number' => ' ', 'source' => 'panel') + $row), 'no number, no parcel');
	pg_assert_true(pg_shipment_left_shop(array('number' => 'T1')), 'before the source column a number counts');
}

function test_units_to_send_which_parcel_has_left_in_sql()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE parcels (id INTEGER PRIMARY KEY, number TEXT, source TEXT, status TEXT, delivered_at INT)');
	$rows = array();

	foreach (array('T1', ' ') as $number) {
		foreach (array('carrier', 'panel', '') as $source) {
			foreach (array_merge(pg_shipment_statuses(), array('', 'mystery')) as $status) {
				foreach (array(0, 1799999500) as $delivered_at) {
					$rows[] = array('number' => $number, 'source' => $source, 'status' => $status, 'delivered_at' => $delivered_at);
					$db->prepare('INSERT INTO parcels (number, source, status, delivered_at) VALUES (?, ?, ?, ?)')->execute(array($number, $source, $status, $delivered_at));
				}
			}
		}
	}

	$ids = function (array $kept) {
		return array_map(function ($index) {
			return $index + 1;
		}, array_keys($kept));
	};
	$asked = function ($ready) use ($db) {
		return array_map('intval', $db->query('SELECT p.id FROM parcels AS p WHERE ' . pg_shipment_left_shop_sql('p', $ready) . ' ORDER BY p.id')->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same($ids(array_filter($rows, 'pg_shipment_left_shop')), $asked(true), 'the SQL keeps what the function keeps');
	pg_assert_same($ids(array_filter($rows, function ($row) {
		return trim($row['number']) !== '';
	})), $asked(false), 'before the parcel columns every number counts');
}
