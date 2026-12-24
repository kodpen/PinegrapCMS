<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rows of the tracking number file that name a bought label
 * (includes/fn/shipping_import.php): which row reports a label, which numbers
 * have left when the lines are counted, that the second upload is no news,
 * and the rows refused because their label was cancelled or is another
 * customer's. The writes go through update_order() and are checked on a
 * sandbox.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

function shipping_import_label_test_row($line, $number, $carrier = '')
{
	return array('line' => $line, 'order_number' => '10045', 'number' => $number, 'carrier' => $carrier);
}

function shipping_import_label_test_parcel($number, $source, $created_at = 100)
{
	return array('number' => $number, 'source' => $source, 'created_at' => $created_at, 'carrier' => 'UPS');
}

// The lines one report leaves, as pg_shipping_import_order_write() counts them.
function shipping_import_label_test_count($items, $stored, $named, $pack)
{
	$numbers = pg_shipping_import_left_numbers(array_column($stored, 'number'), $named, $stored, $pack ? $pack['short_at'] : 0);

	return array_column(pg_shipping_sent_items($items, $numbers, $stored, $pack), 'shipped_quantity', 'id');
}

// A US order: the label's UPS number is on the address, the file names it.
function test_shipping_import_label_row_reports_the_label()
{
	$out = pg_shipping_import_entries(
		array('1Z999AA10123456784', '9400100000000000000000'),
		array(
			shipping_import_label_test_row(2, '1z999aa1 0123 4567 84', 'FedEx'),
			shipping_import_label_test_row(3, '1Z999AA10123456784'),
			shipping_import_label_test_row(4, '9400100000000000000000'),
			shipping_import_label_test_row(5, '9400100000000000000017'),
		),
		array('1Z999AA10123456784'));

	pg_assert_same(array(2 => 'label', 3 => 'present', 4 => 'present', 5 => 'add'), $out['status']);
	pg_assert_same(array('1Z999AA10123456784', '9400100000000000000000', '9400100000000000000017'), $out['entries'],
		'the label keeps its own spelling and carrier');
}

function test_shipping_import_label_counts_once()
{
	$items = array(array('id' => 41, 'quantity' => 3, 'shipped_quantity' => 0, 'product_id' => 7));
	$stored = array(shipping_import_label_test_parcel('L1', 'carrier'));

	pg_assert_same(array(41 => 3), shipping_import_label_test_count($items, $stored, array('L1'), null));
	pg_assert_true(pg_order_ship_report_new(array('L1'), $stored, true, false));

	// Reported by the file, or marked as sent by hand: nothing more to count.
	$items[0]['shipped_quantity'] = 3;
	pg_assert_same(array(41 => 3), shipping_import_label_test_count($items, $stored, array('L1'), null));
	pg_assert_false(pg_order_ship_report_new(array('L1'), $stored, false, false));
}

// Two labels bought after a pack closed short: the one in the shop is no box.
function test_shipping_import_label_short_pack_two_labels()
{
	$pack = array('short' => true, 'short_at' => 1000, 'scanned' => 1, 'missing' => array(7 => 1));
	$items = array(array('id' => 41, 'quantity' => 3, 'shipped_quantity' => 0, 'product_id' => 7));
	$stored = array(shipping_import_label_test_parcel('L1', 'carrier', 1100), shipping_import_label_test_parcel('L2', 'carrier', 1200));

	pg_assert_same(array(41 => 2), shipping_import_label_test_count($items, $stored, array('L1'), $pack));
	pg_assert_same(array(41 => 3), shipping_import_label_test_count($items, $stored, array('L1', 'L2'), $pack));

	// The first is reported now, and its row is loaded again: still one box.
	$items[0]['shipped_quantity'] = 2;
	$stored[0] = shipping_import_label_test_parcel('L1', 'csv', 1300);
	pg_assert_same(array(41 => 2), shipping_import_label_test_count($items, $stored, array('L1'), $pack));
	pg_assert_same(array(41 => 3), shipping_import_label_test_count($items, $stored, array('L2'), $pack));
}

function test_shipping_import_left_numbers()
{
	$stored = array(
		shipping_import_label_test_parcel('OLD', 'carrier', 900),
		shipping_import_label_test_parcel('NEW 1', 'carrier', 1100),
		shipping_import_label_test_parcel('TOLD', 'panel', 1100),
	);

	pg_assert_same(array('OLD', 'TOLD', 'ADDED'), pg_shipping_import_left_numbers(array('OLD', 'NEW 1', 'TOLD', 'ADDED'), array('ADDED'), $stored, 1000),
		'a label bought before the close is the pack\'s own box');
	pg_assert_same(array('NEW 1', 'TOLD'), pg_shipping_import_left_numbers(array('OLD', 'NEW 1', 'TOLD'), array('new1'), $stored, 0));
}

function test_shipping_import_label_error()
{
	$order = array('id' => 5, 'contact_id' => 9, 'billing_email_address' => 'Jane@example.com');
	$label = function ($order_id, $state, $contact_id = 0, $email = '') {
		return array('order_id' => $order_id, 'state' => $state, 'contact_id' => $contact_id, 'billing_email_address' => $email);
	};

	pg_assert_same('', pg_shipping_import_label_error($order, array()));
	pg_assert_same('cancelled', pg_shipping_import_label_error($order, array($label(5, 'cancelled', 9))));
	pg_assert_same('', pg_shipping_import_label_error($order, array($label(5, 'cancelled', 9), $label(5, 'active', 9))));

	pg_assert_same('other', pg_shipping_import_label_error($order, array($label(6, 'active', 10, 'bob@example.com'))));
	pg_assert_same('', pg_shipping_import_label_error($order, array($label(6, 'cancelled', 10))), 'a carrier uses a number again');
	pg_assert_same('', pg_shipping_import_label_error($order, array($label(6, 'active', 9))), 'one box for two orders of a contact');
	pg_assert_same('', pg_shipping_import_label_error($order, array($label(6, 'active', 0, 'jane@example.com '))));

	$guest = array('id' => 5, 'contact_id' => 0, 'billing_email_address' => '');
	pg_assert_same('other', pg_shipping_import_label_error($guest, array($label(6, 'active'))), 'two unknown customers are not one');
}

// 5,000 rows, each naming a label of its own address, stay cheap.
function test_shipping_import_label_many_rows()
{
	$existing = array();
	$rows = array();

	for ($i = 0; $i < 5000; $i++) {
		$existing[] = 'DE' . $i;
		$rows[] = shipping_import_label_test_row($i + 1, 'de ' . $i);
	}

	$out = pg_shipping_import_entries($existing, $rows, $existing);

	pg_assert_same(array('label' => 5000), array_count_values($out['status']));
	pg_assert_same(5000, count($out['entries']));
}
