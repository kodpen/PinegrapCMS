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

// ---- "Mark as shipped" and "Mark Shipped Selected" (#20741) ----

// The shipped quantity by line id of one press of the mark.
function sent_items_mark($items, $pack)
{
	$request = pg_shipping_bulk_mark_recipient(array('id' => 5, 'delivery_date' => '0000-00-00', 'pack' => $pack), $items, '2026-12-25');

	return array_column($request['items'], 'shipped_quantity', 'id');
}

// 60 sold, 36 sent, one more in a box closed short: the press counts the one
// in the box, the next press the 23 that come later.
function test_sent_items_mark_counts_the_box_and_then_the_rest()
{
	$short = sent_items_short(array(7 => 23));

	pg_assert_same(array(41 => 37), sent_items_mark(array(sent_items_line(41, 60, 36, 7)), $short), 'the box');
	pg_assert_false(pg_shipping_mark_rest(array(sent_items_line(41, 60, 36, 7)), $short));
	pg_assert_same(array(41 => 60), sent_items_mark(array(sent_items_line(41, 60, 37, 7)), $short), 'the rest');
	pg_assert_true(pg_shipping_mark_rest(array(sent_items_line(41, 60, 37, 7)), $short));
	pg_assert_false(pg_shipping_mark_rest(array(sent_items_line(41, 60, 60, 7)), $short), 'nothing is left');
}

// Parts sent already, partly refunded and packed short at once.
function test_sent_items_mark_of_an_order_sent_refunded_and_short_at_once()
{
	$short = sent_items_short(array(7 => 19));
	$line = array('refunded' => 4) + sent_items_line(41, 60, 36, 7);

	pg_assert_same(array(41 => 37), sent_items_mark(array($line), $short));
	pg_assert_same(array(41 => 56), sent_items_mark(array(array('shipped_quantity' => '37') + $line), $short), 'the refunded ones never left');
}

function test_sent_items_mark_by_line_and_by_bundle()
{
	$components = array(array('product_id' => 7, 'quantity' => 1), array('product_id' => 8, 'quantity' => 2));
	$items = array(sent_items_line(41, 2, 0, 70, $components), sent_items_line(42, 1, 0, 9), sent_items_line(43, 2, 0, 9));

	pg_assert_same(array(41 => 1, 42 => 1, 43 => 1), sent_items_mark($items, sent_items_short(array(8 => 1, 9 => 1), 5)));
	$items[1]['shipped_quantity'] = '1';
	pg_assert_same(array(41 => 1, 42 => 1, 43 => 1), sent_items_mark($items, sent_items_short(array(8 => 1, 9 => 1), 5)), 'one line counted by hand: the box is not yet');
}

function test_sent_items_mark_without_a_short_box_counts_in_full()
{
	$items = array(sent_items_line(41, 3, 1, 7));

	pg_assert_same(array(41 => 3), sent_items_mark($items, null), 'never packed');
	pg_assert_same(array(41 => 3), sent_items_mark($items, array('short' => false) + sent_items_short(array(7 => 1))), 'finished');
	pg_assert_same(array(41 => 3), sent_items_mark($items, sent_items_short(array(7 => 2), 0)), 'an empty box is none');
	pg_assert_false(pg_shipping_mark_rest($items, null));
}

// What was refunded since the pack was closed was among the missing units.
function test_sent_items_missing_less_what_was_refunded_since()
{
	pg_assert_same(array(7 => 19), pg_shipping_missing_after(array(7 => 23), array(41 => 4), array(41 => array(7 => 1))));
	pg_assert_same(array(8 => 1), pg_shipping_missing_after(array(7 => 1, 8 => 3), array(41 => 1), array(41 => array(7 => 1, 8 => 2))), 'a bundle takes its parts');
	pg_assert_same(array(7 => 2), pg_shipping_missing_after(array(7 => 2), array(), array(41 => array(7 => 1))));
}

function test_sent_items_mark_told_again_without_a_number_never_counts_the_rest()
{
	$short = sent_items_short(array(7 => 23));

	pg_assert_same(array(41 => 37), array_column(pg_shipping_mark_items(array(sent_items_line(41, 60, 37, 7)), $short, false), 'shipped_quantity', 'id'));
}

// A screen opened before the box was marked does not show it as sent.
function test_sent_items_mark_of_the_rest_needs_a_screen_that_showed_the_box()
{
	$items = array(sent_items_line(41, 60, 37, 7), sent_items_line(42, 1, 0, 8));

	pg_assert_true(pg_order_ship_mark_seen($items, array('order_item_id_41_shipped_quantity_was' => '37', 'order_item_id_42_shipped_quantity_was' => '')));
	pg_assert_false(pg_order_ship_mark_seen($items, array('order_item_id_41_shipped_quantity_was' => '36', 'order_item_id_42_shipped_quantity_was' => '')));
	pg_assert_false(pg_order_ship_mark_seen($items, array('order_item_id_41_shipped_quantity_was' => '37')), 'a line the screen did not have');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_contains("\$ship_mark['rest'] && !pg_order_ship_mark_seen(", $screen);
	pg_assert_contains('name="list_read_at"', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php'));
	pg_assert_contains("> \$list_read_at)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_orders.php'));
	pg_assert_contains('!ws_order_ship_takes($mark, $values)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_ship.php'));
}
