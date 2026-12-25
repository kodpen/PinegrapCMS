<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what was refunded before it was sent on the way to the parcel:
 * the pick waves, Pack, the packing slip, the "sent" marks and the label work
 * with the units still to send (includes/fn/pack_units.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');

// A reader's row of one line.
function pack_units_test_row($ordered, $refunded = 0, $sent = 0, $known = true)
{
	return array('ordered' => $ordered, 'refunded' => $refunded, 'sent' => $sent, 'to_send' => $known ? $ordered - $sent - $refunded : 0, 'known' => $known);
}

// One product's pack line, $in_box of it scanned.
function pack_units_test_line($quantity, $refunded, $sent, $in_box, $product_id = 7)
{
	return array('product_id' => $product_id, 'name' => 'Lamp', 'quantity' => $quantity, 'to_send' => $quantity - $refunded - $sent, 'sent' => $sent, 'refunded' => $refunded, 'in_box' => $in_box, 'scanned' => min($quantity, $in_box));
}

function pack_units_test_after($line, $status, $short_at = 0, $sent_off = false)
{
	$out = pg_pack_lines_after_refunds(array($line), $status, $short_at, $sent_off);

	return array($out['lines'] ? $out['lines'][0]['quantity'] : 0, array_sum($out['refunded']), array_sum($out['over']));
}

function test_pack_units_of_an_address()
{
	$units = pg_pack_address_units(array(1 => pack_units_test_row(2, 2), 2 => pack_units_test_row(3, 1), 3 => pack_units_test_row(1)));
	pg_assert_same(array(0, 2, 1), array_column($units['lines'], 'want'), 'refunded whole, in part, and not at all');
	pg_assert_same(array(3, 3), array($units['want'], $units['refunded']), 'over the address');
	pg_assert_same(false, $units['done'], 'something is still to send');

	$units = pg_pack_address_units(array(1 => pack_units_test_row(2, 0, 2), 2 => pack_units_test_row(3, 0, 1)));
	pg_assert_same(array(0, 2, false), array($units['lines'][1]['want'], $units['lines'][2]['want'], $units['done']), 'sent in part: the rest waits');

	$units = pg_pack_address_units(array(1 => pack_units_test_row(2, 0, 2), 2 => pack_units_test_row(3, 3)));
	pg_assert_same(array(true, true, false), array($units['done'], $units['sent_off'], $units['all_refunded']), 'the rest was refunded: the address is sent');
	pg_assert_same(2, $units['want'], 'its lists go on showing what was sent');

	$units = pg_pack_address_units(array(1 => pack_units_test_row(2, 2)));
	pg_assert_same(array(true, false, true, 0), array($units['done'], $units['sent_off'], $units['all_refunded'], $units['want']), 'all of it refunded');
}

function test_pack_units_of_an_old_order_change_nothing()
{
	$units = pg_pack_address_units(array(1 => pack_units_test_row(4, 2, 0, false)));
	pg_assert_same(array(4, 0, false), array($units['want'], $units['refunded'], $units['done']), 'nobody knows: the line stays as ordered');
}

function test_pack_units_of_a_bundle()
{
	$units = pg_pack_address_units(array(1 => pack_units_test_row(3, 1) + array('each' => 4)));
	pg_assert_same(array(8, 4, 2), array($units['want'], $units['refunded'], $units['lines'][1]['want']), 'its members are counted as they are picked');

	$items = pg_pack_items_with_units(array(array('item_id' => 1, 'product_id' => 9, 'quantity' => 3), array('item_id' => 2, 'product_id' => 5, 'quantity' => 2)), $units['lines']);
	pg_assert_same(array(2, 2), array_column($items, 'want'), 'a line the units do not name is wanted whole');
	$items = pg_pick_pack_expand_bundles($items, array(1 => array(array('product_id' => 11, 'quantity' => 4))));
	pg_assert_same(array(array(11, 12, 8, 4), array(5, 2, 2, 0)), array_map(function ($item) {
		return array($item['product_id'], $item['quantity'], $item['want'], $item['refunded']);
	}, $items), 'the refund reaches the members');
}

function test_pack_units_after_a_refund()
{
	pg_assert_same(array(2, 1, 0), pack_units_test_after(pack_units_test_line(3, 1, 0, 0), PG_PACK_OPEN), 'nothing scanned yet: one less is asked for');
	pg_assert_same(array(2, 0, 1), pack_units_test_after(pack_units_test_line(3, 1, 0, 3), PG_PACK_OPEN), 'all three in the box: one comes out');
	pg_assert_same(array(0, 0, 2), pack_units_test_after(pack_units_test_line(2, 2, 0, 2), PG_PACK_PACKED), 'packed, then refunded whole');
	pg_assert_same(array(2, 0, 1), pack_units_test_after(pack_units_test_line(3, 1, 0, 3), PG_PACK_PACKED, 5), 'packed, then refunded in part');
	pg_assert_same(array(3, 0, 0), pack_units_test_after(pack_units_test_line(3, 0, 0, 3), PG_PACK_PACKED), 'a refund taken back');
	pg_assert_same(array(2, 1, 0), pack_units_test_after(pack_units_test_line(3, 1, 0, 2), PG_PACK_SHORT, 5), 'short of the unit that was refunded');
	pg_assert_same(array(3, 0, 0), pack_units_test_after(pack_units_test_line(3, 0, 2, 2), PG_PACK_SHORT, 5), 'short, the first box sent: the third stays missing');
	pg_assert_same(array(2, 1, 0), pack_units_test_after(pack_units_test_line(3, 1, 2, 3), PG_PACK_PACKED, 0, true), 'sent: nothing is taken out any more');
}

function test_pack_units_missing_now()
{
	$line = function ($quantity, $scanned) {
		return array('product_id' => 7, 'quantity' => $quantity, 'scanned' => $scanned);
	};

	pg_assert_same(array(7 => 2), pg_pack_missing_now(array(7 => 2), array($line(3, 1))), 'nothing refunded');
	pg_assert_same(array(7 => 1), pg_pack_missing_now(array(7 => 2), array($line(2, 1))), 'one of the missing was refunded');
	pg_assert_same(array(), pg_pack_missing_now(array(7 => 2), array($line(1, 1))), 'both were');
	pg_assert_same(array(), pg_pack_missing_now(array(7 => 2), array()), 'the line left the pack');
}

function test_pack_units_left_reason()
{
	$sent = pg_pack_address_units(array(1 => pack_units_test_row(2, 0, 2)));
	$refunded = pg_pack_address_units(array(1 => pack_units_test_row(2, 2)));
	$waits = pg_pack_address_units(array(1 => pack_units_test_row(2)));

	pg_assert_same(array('cancelled', 'sent', 'refunded', '', ''), array(
		pg_pick_wave_left_reason('cancelled', $sent),
		pg_pick_wave_left_reason('complete', $sent),
		pg_pick_wave_left_reason('complete', $refunded),
		pg_pick_wave_left_reason('complete', $waits),
		pg_pick_wave_left_reason('complete', null),
	));
}

function test_pack_units_pick_list()
{
	$refunded = array();
	$totals = pg_pick_list_totals(array(
		array('product_id' => 7, 'quantity' => 2, 'refunded' => 1),
		array('product_id' => 8, 'quantity' => 0, 'refunded' => 2),
	), $refunded);

	pg_assert_same(1, count($totals), 'a product refunded whole is not picked');
	pg_assert_same(array(8 => 2), $refunded, 'and is named under the list');
	pg_assert_same(1, $totals[0]['refunded'], 'one refunded in part says how many');
	pg_assert_same('', pg_pick_refunded_text(array()), 'nothing to name');
	pg_assert_true(strpos(pg_pick_refunded_text(array(array('name' => 'Lamp', 'units' => 2))), 'Lamp × 2') !== false, 'with its units');
}

function test_pack_units_marked_sent()
{
	$items = array(array('id' => 1, 'quantity' => 3, 'shipped_quantity' => 0, 'refunded' => 1), array('id' => 2, 'quantity' => 2, 'shipped_quantity' => 0, 'refunded' => 2));

	pg_assert_same(array(array('id' => 1, 'shipped_quantity' => 2), array('id' => 2, 'shipped_quantity' => 0)), pg_shipping_full_items($items), 'refunded units are not sent');
	pg_assert_same(true, pg_shipping_bulk_mark_left($items));
	pg_assert_same(false, pg_shipping_bulk_mark_left(array($items[1])), 'a line refunded whole has nothing left');
	pg_assert_same(false, pg_shipping_bulk_mark_left(array(array('quantity' => 3, 'shipped_quantity' => 2, 'refunded' => 1))));
	pg_assert_same(array(array('id' => 1, 'shipped_quantity' => 3)), pg_shipping_full_items(array(array('id' => 1, 'quantity' => 3, 'shipped_quantity' => 3, 'refunded' => 1))), 'what was counted is not lowered');
	pg_assert_same(null, pg_order_sent_already(array(), array($items[1])), 'all refunded is not "already sent"');
}

function test_pack_units_reported_parcel()
{
	$items = array(
		array('id' => 1, 'quantity' => 2, 'shipped_quantity' => 0, 'product_id' => 7, 'components' => array(), 'refunded' => 0),
		array('id' => 2, 'quantity' => 2, 'shipped_quantity' => 0, 'product_id' => 7, 'components' => array(), 'refunded' => 2),
	);
	$sent = function ($pack) use ($items) {
		return array_column(pg_shipping_sent_items($items, array('1Z999AA10123456784'), array(), $pack), 'shipped_quantity');
	};

	pg_assert_same(array(2, 0), $sent(null), 'a file names the parcel: the refunded line stays unsent');
	pg_assert_same(array(1, 0), $sent(array('short' => true, 'short_at' => 5, 'scanned' => 1, 'missing' => array(7 => 1))), 'the unit a short pack misses is of the line that is left');
}

function test_pack_units_bulk_mark()
{
	$whole = array(4 => array(array('quantity' => 2, 'shipped_quantity' => 0, 'refunded' => 2)));
	$part = array(4 => array(array('quantity' => 2, 'shipped_quantity' => 0, 'refunded' => 1)));
	$sent = array(4 => array(array('quantity' => 2, 'shipped_quantity' => 1, 'refunded' => 1)));

	pg_assert_same('refunded', pg_order_bulk_ship_refunded('shipped_in_full', $whole, array(4 => 0)), 'nothing was ever sent');
	pg_assert_same('shipped_in_full', pg_order_bulk_ship_refunded('shipped_in_full', $sent, array(4 => 0)));
	pg_assert_same('refunded_in_box', pg_order_bulk_ship_refunded('', $part, array(4 => 1)), 'a person is asked on the order');
	pg_assert_same('', pg_order_bulk_ship_refunded('', $part, array(4 => 0)));
	pg_assert_same('cancelled', pg_order_bulk_ship_refunded('cancelled', $whole, array(4 => 2)), 'the first reason stays');

	foreach (array('refunded', 'refunded_in_box', 'changed') as $reason) {
		$texts = pg_order_bulk_left_texts('mark_shipped', array($reason => array('1042')));
		pg_assert_true((strpos($texts[0]['text'], '#1042') !== false) && (strpos($texts[0]['text'], 'could not') === false), $reason . ' is named');
	}
}

function test_pack_units_label_parcel()
{
	$items = array(array('id' => 1, 'quantity' => 3), array('id' => 2, 'quantity' => 2), array('id' => 3, 'quantity' => 1));
	$lines = array(1 => array('want' => 2), 2 => array('want' => 0));

	pg_assert_same(array(array('id' => 1, 'quantity' => 2), array('id' => 3, 'quantity' => 1)), pg_shipment_label_items_to_send($items, $lines), 'the parcel holds what is left');
	pg_assert_same(array($items[1]), pg_shipment_label_items_to_send(array($items[1]), $lines), 'a label somebody confirmed for nothing left');
}

function test_pack_units_questions()
{
	pg_assert_same('', pg_pack_box_refunded_text(array('over' => array(), 'units' => 0, 'all_refunded' => false)), 'nothing to ask');
	pg_assert_true(pg_pack_box_refunded_text(array('over' => array(), 'units' => 0, 'all_refunded' => true)) !== '', 'nothing left to send');
	pg_assert_same('', pg_order_ship_mark_ask_attribute(''));
	pg_assert_true(strpos(pg_order_ship_mark_ask_attribute('2 "Lamp"'), ' data-confirm-content="2 &quot;Lamp&quot; ') === 0, 'escaped');

	$both = pg_shipment_label_confirm_markup(array('request' => 'create-4', 'question' => 'q', 'confirm' => array('confirm_no_collection', 'confirm_refunded', 'other')), '', '');
	pg_assert_true((strpos($both, 'name="confirm_no_collection" value="1"') !== false) && (strpos($both, 'name="confirm_refunded" value="1"') !== false), 'the first yes is sent again with the second');
	pg_assert_true(strpos($both, 'name="other"') === false, 'only the known questions');
}

function test_pack_units_label_asks_last_and_only_outbound()
{
	$source = (string) pg_test_function_source('pg_shipment_label_create_check');
	$ask = strpos($source, "'refunded_before_sending'");

	pg_assert_true(($ask !== false) && ($ask > strpos($source, 'pg_shipment_label_collect_refusal(')), 'after every other refusal');
	pg_assert_true(strpos($source, '!$return && !$confirm_refunded') !== false, 'never for a return, never twice');
}
