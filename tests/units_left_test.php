<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a parcel carries of a line the shop holds only a part of
 * (includes/fn/units_left.php): the units its label declares, those recorded
 * as shipped when it leaves, and who calls it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_left.php');

function test_units_left_what_a_parcel_carries()
{
	$part = function ($taken, $each = 1, $tracked = 1) {
		return array('each' => $each, 'taken' => $taken, 'tracked' => $tracked);
	};

	pg_assert_same(36, pg_units_parcel_carries(60, 0, array($part('36'))), 'what the shop holds');
	pg_assert_same(0, pg_units_parcel_carries(60, 0, array($part('0'))), 'nothing is in yet');
	pg_assert_same(null, pg_units_parcel_carries(60, 0, array($part('60'))), 'all of it is here');
	pg_assert_same(null, pg_units_parcel_carries(36, 0, array($part('36'))), 'the rest was refunded');
	pg_assert_same(null, pg_units_parcel_carries(24, 36, array($part('60'))), 'the rest came in after a first parcel');
	pg_assert_same(4, pg_units_parcel_carries(24, 36, array($part('40'))), 'a part of the rest');
	pg_assert_same(0, pg_units_parcel_carries(24, 36, array($part('36'))), 'the first parcel took what was here');
	pg_assert_same(null, pg_units_parcel_carries(60, 0, array($part(null))), 'no stock record');
	pg_assert_same(null, pg_units_parcel_carries(60, 0, array($part('0', 1, '0'))), 'a product that tracks no stock');
	pg_assert_same(null, pg_units_parcel_carries(60, 0, array()), 'nothing to ask');
	pg_assert_same(3, pg_units_parcel_carries(5, 0, array($part('7', '2'), $part('5'), $part('0', 1, '0'))), 'a bundle goes as far as its scarcest component');
	pg_assert_same(30, pg_units_parcel_carries(60, 0, array($part('36')), 30), 'the pack counted fewer');
	pg_assert_same(37, pg_units_parcel_carries(60, 0, array($part('36')), 37), 'the pack counted more');
	pg_assert_same(null, pg_units_parcel_carries(60, 0, array($part('36')), 60), 'the pack holds all of it');
}

// A box with the shirts of a set alone: the set waits for its trousers, and
// goes whole once they are in the shop, packed or not.
function test_units_left_beside_a_box_of_loose_parts()
{
	$asked = array(7 => array(1, 0), 8 => array(2, 0));

	pg_assert_same(array(7 => 0, 8 => 0), pg_units_parcel_box_short(array(7 => 0, 8 => 0), $asked, array()), 'nothing more came in');
	pg_assert_same(array(8 => 0), pg_units_parcel_box_short(array(7 => 0, 8 => 0), $asked, array(7 => array())), 'the trousers came in');
	pg_assert_same(array(7 => 0), pg_units_parcel_box_short(array(7 => 0, 8 => 2), $asked, array(7 => array(), 8 => array())), 'a box with a whole line carries what was counted');
}

function test_units_left_label_lines()
{
	$lines = array(7 => array('want' => 60, 'to_send' => 60), 8 => array('want' => 3, 'to_send' => 3));
	$want = function ($short) use ($lines) {
		return array_column(pg_units_parcel_label_lines($lines, $short), 'want');
	};

	pg_assert_same(array(60, 3), $want(array()), 'nothing is short');
	pg_assert_same(array(36, 3), $want(array(7 => 36)), 'the short line');
	pg_assert_same(array(0, 3), $want(array(7 => 0)), 'a line with nothing here is left out');
	pg_assert_same(array(60, 3), $want(array(7 => 0, 8 => 0)), 'a label made ahead of all the goods');
}

function test_units_left_recorded_when_the_parcel_leaves()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/units_left_run.php')), true);
	pg_assert_true(is_array($out), 'the run answers');

	pg_assert_same(array(
		'number'              => array(array(7 => 24), '1/60', array(), 2),
		'not in yet'          => array(array(), '1/36', array(), 1),
		'a part'              => array(array(7 => 10), '1/46', array(), 2),
		'in its place'        => array(array(), '1/36', array(), 1),
		'typed'               => array(array(), '1/30', array(), 2),
		'label'               => array(array(7 => 24), '1/60', array(), 2),
		'label bought before' => array(array(), '1/36', array(), 1),
		'label not moved'     => array(array(), '1/36', array(), 1),
	), $out['second'], 'a further parcel counts what is here and was not sent, once');

	$line = function ($id, $units, $waits = 0) {
		return array('id' => $id, 'shipped_quantity' => $units) + ($waits ? array('waits' => $waits) : array());
	};
	pg_assert_same(array(
		array(true, array($line(7, 36, 24), $line(8, 3), $line(9, 3, 2))),
		array(false, array($line(7, 36, 24), $line(8, 3), $line(9, 3, 2))),
		array(true, array($line(7, 46, 14), $line(8, 3), $line(9, 3, 2))),
		array(true, array($line(7, 60), $line(8, 3), $line(9, 5))),
	), $out['doors'], 'a door counts what is here, nothing twice, and what came in since');
	pg_assert_same(array(array(7 => 36, 9 => 3), array(), 1), $out['doors written'], 'written once');
	pg_assert_same(array(array(7 => 46), '36', '46'), $out['doors raised'], 'the next door raises it');

	pg_assert_same(array(7 => 36, 9 => 3), $out['label'], 'the label declares what is here');
	pg_assert_same(array(false, true, true), array($out['not left'], $out['arrival of a label'], $out['left']), 'a bought label leaves once it moves or arrives');
	pg_assert_same(array(7 => array(60, 0), 8 => array(3, 0), 9 => array(5, 0)), $out['before the record'], 'a number alone speaks for the whole line');
	pg_assert_same(array(7 => 36, 9 => 3), $out['written'], 'the short lines are written');
	pg_assert_same(array(7 => '1/36', 8 => '0/0', 9 => '1/3'), $out['lines'], 'the line that is all here is not');
	pg_assert_same(array(7 => array(36, 24), 8 => array(3, 0), 9 => array(3, 2)), $out['after the record'], 'the rest is still to send');
	pg_assert_same(array('shipped_quantity.7 Jar', 'shipped_quantity.9 Set', 'note'), array_keys($out['audit'][0][1]), 'one audit line names the lines and why');
	pg_assert_true(strpos($out['audit'][0][1]['note'], 'the software recorded') !== false, 'and who wrote it');
	pg_assert_same(array(9 => 0), $out['next label'], 'what came in goes with the next label');
	pg_assert_same(array(array(), '1/36', 1), $out['again'], 'it is written once');
	pg_assert_same('1/60', $out['typed'], 'a typed quantity stands');

	// Four lines: 36 of 60 in, a pre-order with nothing in, a back order with
	// nothing in, all in.
	pg_assert_same(array(7 => 36, 10 => 0), $out['mixed label'], 'the label: the pre-order is not in the box, the back order may be');
	pg_assert_same(array(7 => 36, 10 => 0), $out['mixed written'], 'the pre-order has not left, of the back order the stock says nothing');
	pg_assert_same(array(7 => '1/36', 8 => '0/0', 9 => '0/0', 10 => '1/0', 11 => '0/0'), $out['mixed lines'], 'nothing is written on the back order');
	pg_assert_same(array(array(36, 24), array(0, 10), array(4, 0)), array($out['mixed units'][7], $out['mixed units'][10], $out['mixed units'][11]), 'the pre-order still waits for its goods, the back order went with the parcel');
	pg_assert_same(array(10 => 0), $out['mixed next label'], 'the 24 that came in go with the next label, a typed 0 stands');
	pg_assert_same(array(7 => 36), $out['mixed after the day'], 'a pre-order whose day has come is a back order');

	pg_assert_same(false, $out['alone']['pre-order'][0], 'nothing of the address can have left: no mark');
	pg_assert_same(array(true, array(array('id' => 11, 'shipped_quantity' => 4))), $out['alone']['back order'], 'goes whole');
	pg_assert_same(array(true, array(array('id' => 10, 'shipped_quantity' => 10))), $out['alone']['after the day'], 'goes whole');

	foreach ($out['none'] as $name => $answers) {
		pg_assert_same(array(array(), array()), $answers, $name . ': as the order says');
	}
}

function test_units_left_who_records_it()
{
	$order = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/update_order.php');
	$before = strpos($order, "['left_before'] = pg_units_parcels_left(");
	$record = strpos($order, 'pg_units_left_new(');
	pg_assert_true(($before !== false) && ($before < strpos($order, 'pg_shipment_record(')), 'asked before the numbers are written');
	pg_assert_true($record > strpos($order, 'SET
                        show_shipped_quantity'), 'after the typed quantities');
	pg_assert_true($record > strpos($order, "pg_audit('update', 'order'"), 'not on the line of who saved');
	pg_assert_true($record < strpos($order, "pg_announce('order.shipped'"), 'before anybody is told');
	pg_assert_true(strpos($order, "foreach ((\$source === 'panel') ? ") !== false, 'the file, the API and ShipWorks count for themselves');

	$tracking = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/shipment_tracking.php');
	$tracking = substr($tracking, (int) strpos($tracking, 'function pg_shipment_tracking_apply('));
	$record = strpos($tracking, 'pg_units_left_new(');
	pg_assert_true(($record !== false) && ($record < strpos($tracking, 'pg_shipment_delivered(')), 'the carrier: before the arrival is announced');

	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php'), 'pg_units_parcel_short(') !== false, 'the label asks it');
}
