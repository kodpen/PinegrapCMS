<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines a reported parcel counts as sent
 * (pg_shipping_sent_items() in includes/fn/shipping_import.php): every line
 * of the address in full, less the pieces a pack closed "Short" left out,
 * until a later parcel of the address counts the rest.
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

// An order line as pg_shipping_sent_items_read() hands it over.
function sent_items_line($id, $quantity, $shipped, $product_id, $components = array())
{
	return array('id' => (string) $id, 'quantity' => (string) $quantity, 'shipped_quantity' => (string) $shipped,
		'product_id' => $product_id, 'components' => $components);
}

// A parcel row of the address.
function sent_items_parcel($number, $created_at, $source = 'api')
{
	return array('number' => $number, 'source' => $source, 'created_at' => (string) $created_at);
}

// A pack closed short at 1000 with these pieces missing.
function sent_items_short($missing, $scanned = 1)
{
	return array('short' => true, 'short_at' => 1000, 'scanned' => $scanned, 'missing' => $missing);
}

// The shipped quantity by line id.
function sent_items_counts($items, $numbers, $stored = array(), $pack = null)
{
	return array_column(pg_shipping_sent_items($items, $numbers, $stored, $pack), 'shipped_quantity', 'id');
}

function test_sent_items_no_pack_counts_every_line()
{
	$items = array(sent_items_line(41, 2, 0, 7), sent_items_line(42, 5, 3, 0));

	pg_assert_same(array(41 => 2, 42 => 5), sent_items_counts($items, array('A1')));
	pg_assert_same(array(), sent_items_counts($items, array()), 'no parcel is reported, so nothing is counted');
}

function test_sent_items_short_pack_leaves_the_missing_pieces_unsent()
{
	$items = array(sent_items_line(41, 2, 0, 7), sent_items_line(42, 5, 0, 8), sent_items_line(43, 1, 0, 9));

	pg_assert_same(array(41 => 2, 42 => 3, 43 => 0),
		sent_items_counts($items, array('A1'), array(), sent_items_short(array(8 => 2, 9 => 1), 5)));
}

function test_sent_items_same_product_on_two_lines_leaves_the_last_short()
{
	$items = array(sent_items_line(41, 2, 0, 7), sent_items_line(42, 2, 0, 7));

	pg_assert_same(array(41 => 1, 42 => 0),
		sent_items_counts($items, array('A1'), array(), sent_items_short(array(7 => 3))));
}

// A bundle is sent only with all of its components: two bundles of a cap and
// two socks, one sock missing, send one bundle.
function test_sent_items_bundle_missing_a_component_is_not_sent()
{
	$components = array(array('product_id' => 7, 'quantity' => 1), array('product_id' => 8, 'quantity' => 2));
	$items = array(sent_items_line(41, 2, 0, 70, $components), sent_items_line(42, 1, 0, 9));

	pg_assert_same(array(41 => 1, 42 => 1),
		sent_items_counts($items, array('A1'), array(), sent_items_short(array(8 => 1), 6)));
	pg_assert_same(array(41 => 1, 42 => 1),
		sent_items_counts($items, array('A1'), array(), sent_items_short(array(7 => 1, 8 => 2), 4)),
		'the cap and the socks of one bundle are one bundle short');
	pg_assert_same(array(41 => 0, 42 => 1),
		sent_items_counts($items, array('A1'), array(), sent_items_short(array(8 => 3), 4)));
}

function test_sent_items_counted_quantity_is_never_lowered()
{
	$items = array(sent_items_line(41, 2, 2, 7), sent_items_line(42, 2, 0, 8));

	pg_assert_same(array(41 => 2, 42 => 2),
		sent_items_counts($items, array('A1'), array(), sent_items_short(array(7 => 1), 3)));
}

function test_sent_items_later_parcel_counts_the_rest()
{
	$items = array(sent_items_line(41, 2, 2, 7), sent_items_line(42, 2, 1, 8));
	$short = sent_items_short(array(8 => 1), 3);

	pg_assert_same(array(41 => 2, 42 => 1),
		sent_items_counts($items, array('a 1'), array(sent_items_parcel('A1', 1100)), $short),
		'the same parcel told again is no later parcel');
	pg_assert_same(array(41 => 2, 42 => 2),
		sent_items_counts($items, array('A1', 'B2'), array(sent_items_parcel('A1', 1100)), $short));
	pg_assert_same(array(41 => 2, 42 => 1),
		sent_items_counts($items, array('B2'), array(sent_items_parcel('A1', 1100)), $short),
		'a number put in the place of another is the same parcel');
	pg_assert_same(array(41 => 2, 42 => 1),
		sent_items_counts($items, array('A0', 'B2'), array(sent_items_parcel('A0', 900)), $short),
		'a parcel sent before the pack was closed is not the pack\'s box');
}

// A label is bought before its box leaves, often before the pack is closed:
// it is the pack's own box, not a later parcel.
function test_sent_items_label_bought_before_the_close_is_the_first_box()
{
	$items = array(sent_items_line(41, 2, 0, 7), sent_items_line(42, 2, 0, 8));
	$short = sent_items_short(array(8 => 1), 3);
	$label = array(sent_items_parcel('L1', 900, 'carrier'));

	pg_assert_same(array(41 => 2, 42 => 1), sent_items_counts($items, array('L1'), $label, $short));

	$items[0]['shipped_quantity'] = '2';
	$items[1]['shipped_quantity'] = '1';

	pg_assert_same(array(41 => 2, 42 => 1), sent_items_counts($items, array('L1'), $label, $short));
	pg_assert_same(array(41 => 2, 42 => 2), sent_items_counts($items, array('L1', 'B2'), $label, $short));
}

// Nothing went into the box, so a parcel that leaves is not that pack's.
function test_sent_items_short_pack_with_nothing_scanned_counts_everything()
{
	pg_assert_same(array(41 => 2),
		sent_items_counts(array(sent_items_line(41, 2, 0, 7)), array('A1'), array(), sent_items_short(array(7 => 2), 0)));
}

// "Finish the pack" empties the missing pieces. The first box told again must
// not count what the finished pack still holds.
function test_sent_items_finished_pack_waits_for_its_own_parcel()
{
	$items = array(sent_items_line(41, 2, 2, 7), sent_items_line(42, 2, 1, 8));
	$finished = array('short' => false, 'short_at' => 1000, 'scanned' => 4, 'missing' => array());
	$stored = array(sent_items_parcel('A1', 1100));

	pg_assert_same(array(41 => 2, 42 => 1), sent_items_counts($items, array('A1'), $stored, $finished));
	pg_assert_same(array(41 => 2, 42 => 2), sent_items_counts($items, array('A1', 'B2'), $stored, $finished));
	pg_assert_same(array(41 => 2, 42 => 2),
		sent_items_counts($items, array('A1', 'L2'), array($stored[0], sent_items_parcel('L2', 1200, 'carrier')), $finished),
		'the second box went out with a bought label');
}

// Staff counted a part by hand: telling the same number again changes nothing.
function test_sent_items_repeat_keeps_a_part_counted_by_hand()
{
	$items = array(sent_items_line(41, 2, 1, 7));
	$stored = array(sent_items_parcel('A1', 1100));

	pg_assert_same(array(41 => 1), sent_items_counts($items, array('A1'), $stored));
	pg_assert_same(array(41 => 2), sent_items_counts($items, array('A1', 'B2'), $stored));
	pg_assert_same(array(41 => 2),
		sent_items_counts($items, array('A1', 'L2'), array($stored[0], sent_items_parcel('L2', 1200, 'carrier'))));

	$items[0]['shipped_quantity'] = '0';
	pg_assert_same(array(41 => 2), sent_items_counts($items, array('A1'), $stored),
		'a parcel stored with no line counted is counted when it is told again');
}
