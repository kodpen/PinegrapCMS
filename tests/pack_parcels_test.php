<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an address that leaves in several parcels, each with a pack of its
 * own (includes/fn/pack_parcels.php): 60 ordered, 36 in the shop, 24 later.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');

// A stored pack: what is in the box, what it left for later, what left outside.
function pack_parcels_test_pack($id, $status, array $scans, array $later = array(), array $more = array())
{
	$lines = array();

	foreach ($scans as $product => $units) {
		$lines[] = array('product_id' => $product, 'quantity' => $units, 'scanned' => $units) + (isset($more['apart'][$product]) ? array('apart' => $more['apart'][$product]) : array());
	}

	unset($more['apart']);

	return pg_pack_row($more + array('id' => $id, 'ship_to_id' => 2, 'wave_id' => 0, 'status' => $status, 'started_at' => 100, 'packed_at' => 200,
		'scan_lines' => json_encode($lines), 'missing' => $later ? json_encode($later) : null));
}

// The pack of an order line of 60 with $here of them in the shop and
// $scanned in the box.
function pack_parcels_test_lines($here, $scanned)
{
	$lines = array(array('product_id' => 7, 'quantity' => 60, 'scanned' => $scanned, 'items' => array(1)));
	$waits = 60 - $here;

	return pg_pack_lines_with_states($lines, array(array('item_id' => 1, 'product_id' => 7, 'gone' => false, 'units' => 60, 'waits' => $waits, 'preorder' => '', 'trial' => 0)));
}

function test_pack_parcels_only_units_not_in_the_shop_may_be_missing()
{
	pg_assert_true(pg_pack_only_waits(pack_parcels_test_lines(36, 36)), 'the 36 that are here are in the box');
	pg_assert_true(pg_pack_only_waits(pack_parcels_test_lines(36, 37)), 'one more had come in after all');
	pg_assert_false(pg_pack_only_waits(pack_parcels_test_lines(36, 35)), 'one that is in the shop was not scanned');
	pg_assert_false(pg_pack_only_waits(pack_parcels_test_lines(0, 0)), 'an empty box is no checked pack');
	pg_assert_false(pg_pack_only_waits(pack_parcels_test_lines(60, 36)), 'all of it is in the shop');
}

function test_pack_parcels_label_gate_and_alert()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');

	$closed = pg_pack_close_state(pack_parcels_test_lines(36, 36), true);
	pg_assert_same(PG_PACK_PACKED, $closed['status'], 'a checked pack');
	pg_assert_same(array(36, 36, array(7 => 24)), array($closed['units'], $closed['scanned'], $closed['missing']), 'with its own units and those that ship later');
	pg_assert_same('', pg_shipment_label_pack_refusal(true, $closed['status'])['code'], 'the switch lets its label through');

	$short = pg_pack_close_state(pack_parcels_test_lines(36, 35), true);
	pg_assert_same(PG_PACK_SHORT, $short['status'], 'a unit in the shop is missing: today\'s way');
	pg_assert_same(array(60, 35, array(7 => 25)), array($short['units'], $short['scanned'], $short['missing']));
	pg_assert_same('not_packed', pg_shipment_label_pack_refusal(true, $short['status'])['code']);

	pg_assert_same(PG_PACK_SHORT, pg_pack_close_state(pack_parcels_test_lines(36, 36), false)['status'], 'a marketplace\'s order and one paid at the door keep today\'s way');
}

function test_pack_parcels_the_next_pack_wants_the_rest()
{
	$items = array(array('item_id' => 1, 'sold_id' => 7, 'product_id' => 7, 'quantity' => 60, 'to_send' => 60, 'sent' => 0, 'refunded' => 0));
	$first = pack_parcels_test_pack(1, PG_PACK_PACKED, array(7 => 36), array(7 => 24));
	$ask = function ($items, $packs, $own = 0) {
		$left = pg_pack_items_without($items, pg_pack_rows_elsewhere($packs, $own));
		$item = $left['items'][0];

		return array($item['quantity'], $item['to_send'], $item['sent'], $item['refunded'], array_sum($left['over']));
	};

	pg_assert_same(array(24, 24, 0, 0, 0), $ask($items, array($first)), 'the first box is packed and still here');

	$items[0] = array('to_send' => 24, 'sent' => 36) + $items[0];
	pg_assert_same(array(24, 24, 0, 0, 0), $ask($items, array($first)), 'and once it left');
	pg_assert_same(array(60, 24, 36, 0, 0), $ask($items, array($first), 1), 'the first pack itself');

	$items[0] = array('to_send' => 0, 'sent' => 36, 'refunded' => 24) + $items[0];
	pg_assert_same(array(24, 0, 0, 24, 0), $ask($items, array($first)), 'the rest refunded');

	$items[0] = array('to_send' => 30, 'sent' => 0, 'refunded' => 30) + $items[0];
	pg_assert_same(array(24, 0, 0, 24, 6), $ask($items, array($first)), 'and six out of the first box');

	pg_assert_true(pg_pack_rows_rest(array($first)));
	pg_assert_false(pg_pack_rows_rest(array(pack_parcels_test_pack(1, PG_PACK_PACKED, array(7 => 60)))), 'one that held everything');
	pg_assert_false(pg_pack_rows_rest(array($first, pack_parcels_test_pack(2, PG_PACK_PACKED, array(7 => 24)))), 'the second held the rest');
	pg_assert_false(pg_pack_rows_rest(array(pack_parcels_test_pack(1, PG_PACK_SHORT, array(7 => 35), array(7 => 25)))), 'a short pack is finished, not followed');
}

// A closed pack shows its own units, whatever came of the rest.
function test_pack_parcels_a_closed_pack_keeps_its_count()
{
	$line = array('product_id' => 7, 'quantity' => 60, 'scanned' => 36, 'in_box' => 36, 'to_send' => 60, 'sent' => 0, 'refunded' => 0);
	$after = function ($line) {
		$line = pg_pack_lines_after_refunds(array($line), PG_PACK_PACKED, 0, false, array(7 => 24))['lines'][0];

		return array($line['quantity'], $line['scanned'], $line['over'], $line['later']);
	};

	pg_assert_same(array(36, 36, 0, 24), $after($line), 'packed');
	pg_assert_same(array(36, 36, 0, 24), $after(array('to_send' => 24, 'sent' => 36) + $line), 'and gone');
	pg_assert_same(array(36, 36, 0, 0), $after(array('to_send' => 36, 'refunded' => 24) + $line), 'the rest was refunded');
	pg_assert_same(array(30, 30, 6, 0), $after(array('to_send' => 30, 'refunded' => 30) + $line), 'six are to be taken out');
}

function test_pack_parcels_each_pack_and_its_lines()
{
	$first = pack_parcels_test_pack(1, PG_PACK_PACKED, array(7 => 36, 8 => 3, 5 => 2), array(7 => 24, 6 => 2));
	$second = pack_parcels_test_pack(2, PG_PACK_PACKED, array(7 => 24, 6 => 2));
	$parts = array(1 => array(7 => 1), 2 => array(8 => 1), 3 => array(5 => 1, 6 => 1), 4 => array(7 => 1));
	$split = pg_pack_parcels_split(array(1 => 40, 2 => 3, 3 => 2, 4 => 20), $parts, array($first, $second));

	pg_assert_same(array(1 => 36, 2 => 3, 3 => 0, 4 => 0), $split['packs'][1], 'a set waits for all of its parts');
	pg_assert_same(array(1 => 4, 2 => 0, 3 => 2, 4 => 20), $split['packs'][2]);
	pg_assert_same(array(), pg_pack_parcels_gone($split, array(1 => 0, 2 => 0, 3 => 0, 4 => 0)));
	pg_assert_same(array(1), pg_pack_parcels_gone($split, array(1 => 36, 2 => 3, 3 => 0, 4 => 0)), 'the units of the first were sent');
	pg_assert_same(array(2), pg_pack_parcels_gone($split, array(1 => 4, 2 => 0, 3 => 2, 4 => 20), array(2)), 'the second left first');
	pg_assert_same(array(2, 1), pg_pack_parcels_gone($split, array(1 => 40, 2 => 3, 3 => 2, 4 => 20), array(2)));

	$outside = pg_pack_parcels_split(array(1 => 60), array(1 => array(7 => 1)), array(pack_parcels_test_pack(1, PG_PACK_PACKED, array(7 => 16), array(7 => 24), array('apart' => array(7 => 20)))));
	pg_assert_same(array(array(1 => 20), array(1 => array(1 => 16))), array($outside['apart'], $outside['packs']), 'twenty left before the first pack');
	pg_assert_same(array(), pg_pack_parcels_gone($outside, array(1 => 20)));
	pg_assert_same(array(1), pg_pack_parcels_gone($outside, array(1 => 36)));
}

function test_pack_parcels_which_pack_a_number_is_of()
{
	$packs = array(pack_parcels_test_pack(1, PG_PACK_PACKED, array(7 => 36), array(7 => 24)), pack_parcels_test_pack(2, PG_PACK_PACKED, array(7 => 24)));
	$split = pg_pack_parcels_split(array(1 => 60), array(1 => array(7 => 1)), $packs) + array('labels' => array(), 'left' => array());

	pg_assert_same(array('packs' => array(1), 'gone' => array()), pg_pack_parcels_leaving($split, array(1 => 0), array(), array(11)), 'a typed number is the first pack\'s');
	pg_assert_same(array('packs' => array(2), 'gone' => array(1)), pg_pack_parcels_leaving($split, array(1 => 36), array(11), array(12)), 'the next one the second\'s');
	pg_assert_same(array('packs' => array(1, 2), 'gone' => array()), pg_pack_parcels_leaving($split, array(1 => 0), array(), array(11, 12)), 'both at once');
	pg_assert_same(array(), pg_pack_parcels_leaving($split, array(1 => 36), array(), array(11))['packs'], 'the units were typed beside the number');

	$labelled = array('labels' => array(11 => 1, 12 => 2)) + $split;
	pg_assert_same(array('packs' => array(2), 'gone' => array()), pg_pack_parcels_leaving($labelled, array(1 => 0), array(), array(12)), 'the second parcel moved first');
	pg_assert_same(array('packs' => array(1), 'gone' => array(2)), pg_pack_parcels_leaving($labelled, array(1 => 24), array(12), array(11)));

	$one = pg_pack_parcels_split(array(1 => 60), array(1 => array(7 => 1)), array($packs[0])) + array('labels' => array(), 'left' => array());
	pg_assert_same(null, pg_pack_parcels_leaving($one, array(1 => 36), array(11), array(12)), 'the rest left without a pack');
	pg_assert_same(1, pg_pack_parcels_next($split, array(1 => 0)));
	pg_assert_same(2, pg_pack_parcels_next($split, array(1 => 36)));
	pg_assert_same(0, pg_pack_parcels_next($split, array(1 => 60)));
}

// A set of two shirts and a pair of trousers packed in two boxes: the first
// holds shirts alone, so no unit sent could ever tell that it left, and
// "Mark as shipped" of a pickup, which has no number, waited for it for ever.
function test_pack_parcels_a_box_of_loose_parts_is_not_waited_for()
{
	$parts = array(1 => array(7 => 2, 8 => 1));
	$shirts = pack_parcels_test_pack(1, PG_PACK_PACKED, array(7 => 2), array(8 => 1));
	$parcels = function (array $packs) use ($parts) {
		return pg_pack_parcels_split(array(1 => 1), $parts, $packs) + array('labels' => array(), 'left' => array());
	};
	$both = $parcels(array($shirts, pack_parcels_test_pack(2, PG_PACK_PACKED, array(8 => 1))));

	pg_assert_same(2, pg_pack_parcels_next($both, array(1 => 0)), 'the box that makes the set whole');
	pg_assert_same(1, pg_pack_parcels_next($parcels(array($shirts)), array(1 => 0)), 'alone it still waits for the trousers');
}

// What is in the closed boxes and not told as sent: a set of two shirts (7) and
// trousers (8), a cap (9) beside it.
function test_pack_parcels_what_waits_in_closed_boxes()
{
	$items = function ($sets, $caps, $sets_left = null, $caps_left = null) {
		$item = function ($id, $ordered, $sent, $left) {
			return array('sold_id' => $id, 'sent' => $sent, 'to_send' => ($left === null) ? $ordered - $sent : $left);
		};

		return array($item(7, 2, 2 * $sets, ($sets_left === null) ? null : 2 * $sets_left), $item(8, 1, $sets, $sets_left), $item(9, 1, $caps, $caps_left));
	};
	$shirts = pack_parcels_test_pack(1, PG_PACK_PACKED, array(7 => 2), array(8 => 1, 9 => 1));
	$rest = pack_parcels_test_pack(2, PG_PACK_PACKED, array(8 => 1, 9 => 1));

	pg_assert_same(array(), pg_pack_rows_closed($items(0, 0), array()), 'no pack');
	pg_assert_same(array(7 => 2), pg_pack_rows_closed($items(0, 0), array($shirts)), 'parts of a set');
	pg_assert_same(array(7 => 2, 8 => 1, 9 => 1), pg_pack_rows_closed($items(0, 0), array($shirts, $rest)));
	pg_assert_same(array(), pg_pack_rows_closed($items(1, 1), array($shirts, $rest)), 'all told as fetched');
	pg_assert_same(array(9 => 1), pg_pack_rows_closed($items(1, 0), array($shirts, $rest)), 'the set is, the cap is not');
	pg_assert_same(array(), pg_pack_rows_closed($items(0, 0, 0, 0), array($shirts, $rest)), 'refunded before it was fetched: nothing is left to send');

	foreach (array(PG_PACK_OPEN => 'being packed', PG_PACK_SHORT => 'short') as $status => $why) {
		pg_assert_same(array(), pg_pack_rows_closed($items(0, 0), array(pack_parcels_test_pack(1, $status, array(7 => 2)))), $why . ': not closed');
	}

	pg_assert_same(array(9 => 1), pg_pack_rows_closed(
		array(array('sold_id' => 9, 'sent' => 2, 'to_send' => 1)),
		array(pack_parcels_test_pack(1, PG_PACK_PACKED, array(9 => 1), array(), array('apart' => array(9 => 2))))), 'what left before the first pack is no box\'s');
}

function test_pack_parcels_which_pack_a_label_is_for()
{
	$first = pack_parcels_test_pack(1, PG_PACK_PACKED, array(7 => 36), array(7 => 24));
	$open = pack_parcels_test_pack(2, PG_PACK_OPEN, array());
	$second = pack_parcels_test_pack(2, PG_PACK_PACKED, array(7 => 24));
	$id = function ($packs, $labels) {
		$pack = pg_pack_label_pack($packs, $labels);

		return $pack ? (int) $pack['id'] : 0;
	};
	$label = function ($pack_id, $created_at = 300) {
		return array('pack_id' => (string) $pack_id, 'created_at' => (string) $created_at);
	};

	pg_assert_same(1, $id(array($first), array()));
	pg_assert_same(0, $id(array($first), array($label(1))), 'it has its label');
	pg_assert_same(2, $id(array($first, $second), array($label(1))), 'the first label does not refuse the second');
	pg_assert_same(1, $id(array($first, $open), array()), 'the packed one first');
	pg_assert_same(2, $id(array($first, $open), array($label(1))));
	pg_assert_same(0, $id(array($first, $second), array($label(1), $label(2))));
	pg_assert_same(0, $id(array($first), array($label(0, 50))), 'a label made before the pack is this pack\'s');
	pg_assert_same(2, $id(array($first, $second), array($label(0, 50))));

	$after = pack_parcels_test_pack(1, PG_PACK_PACKED, array(7 => 24), array(), array('apart' => array(7 => 36)));
	pg_assert_same(1, $id(array($after), array($label(0, 50))), 'its label was on goods that left before');
}

function test_pack_parcels_the_pack_of_a_wave()
{
	$first = pack_parcels_test_pack(1, PG_PACK_PACKED, array(7 => 36), array(7 => 24), array('wave_id' => 4));
	$second = pack_parcels_test_pack(2, PG_PACK_OPEN, array(), array(), array('wave_id' => 9));
	$id = function ($pack) {
		return $pack ? (int) $pack['id'] : 0;
	};

	pg_assert_same(1, $id(pg_pack_of_wave(array($first, $second), 4, 50)));
	pg_assert_same(2, $id(pg_pack_of_wave(array($first, $second), 9, 500)));
	pg_assert_same(0, $id(pg_pack_of_wave(array($first), 9, 500)), 'the second parcel waits in the new wave');

	$items = array(array('sold_id' => 7, 'quantity' => 60, 'want' => 60, 'to_send' => 60, 'sent' => 0, 'refunded' => 0));
	pg_assert_same(36, pg_pack_wave_items($items, array($first), $first)[0]['want'], 'the first wave keeps its 36');
	pg_assert_same(24, pg_pack_wave_items($items, array($first), null)[0]['want'], 'the next one fetches the rest');
}

function test_pack_parcels_the_slip_lists_the_parcel()
{
	$item = array('item_id' => 1, 'sold_id' => 7, 'product_id' => 7, 'quantity' => 60, 'to_send' => 60, 'sent' => 0, 'refunded' => 0, 'want' => 60);
	$states = array(array('item_id' => 1, 'product_id' => 7, 'gone' => false, 'units' => 60, 'waits' => 24, 'preorder' => '', 'trial' => 0));
	$slip = function ($status, $lines, $more, $packs, $states) use ($item) {
		return pg_pack_slip_parcel(array($item), $states, $more + array('id' => 1, 'status' => $status, 'lines' => $lines, 'elsewhere' => array(), 'later' => array(), 'wave_id' => 0, 'scans' => array()), $packs, array(1));
	};
	$first = pack_parcels_test_pack(1, PG_PACK_PACKED, array(7 => 36), array(7 => 24));

	pg_assert_same(array(1 => array('quantity' => 36, 'parts' => array(36))), $slip(PG_PACK_OPEN, pack_parcels_test_lines(36, 0), array(), array(), $states), 'before it is packed');
	pg_assert_same(array(1 => array('quantity' => 36, 'parts' => array(36))), $slip(PG_PACK_PACKED, array(), array('later' => array(7 => 24), 'scans' => array(7 => 36)), array($first), $states), 'and after');

	$rest = pg_pack_lines_with_states(array(array('product_id' => 7, 'quantity' => 24, 'scanned' => 0, 'items' => array(1))), array());
	pg_assert_same(array(1 => array('quantity' => 24, 'parts' => array(24))), $slip(PG_PACK_OPEN, $rest, array('id' => 0, 'elsewhere' => array(7 => 36)), array($first), array(array('waits' => 0) + $states[0])), 'the next parcel');

	pg_assert_same(array(), $slip(PG_PACK_OPEN, pack_parcels_test_lines(60, 0), array(), array(), array(array('waits' => 0) + $states[0])), 'one parcel lists the whole address');
	pg_assert_same(array(), $slip(PG_PACK_OPEN, pack_parcels_test_lines(0, 0), array(), array(), array(array('waits' => 60) + $states[0])), 'nothing is here yet');
}

function test_pack_parcels_the_slip_of_a_sets_missing_part()
{
	$contents = array(
		array('code' => 'PRALINE', 'name' => 'Praline', 'units' => 0),
		array('code' => 'BAR', 'name' => 'Milk bar', 'units' => 0),
	);

	$rest = pg_pack_slip_contents($contents, array(0, 1), array('', ''));
	pg_assert_same(array(1 => array('code' => 'BAR', 'name' => 'Milk bar', 'units' => 1)), $rest, 'the pralines went with the first parcel');
	pg_assert_same('–', pg_pack_slip_quantity(0, $rest), 'one part, and no whole set');

	$first = pg_pack_slip_contents($contents, array(2, 0), array('', 'Not in this parcel: 1'));
	pg_assert_same(array(2, 0), array_column($first, 'units'), 'a part still to come stands with none, and is named');
	pg_assert_same('2', pg_pack_slip_quantity(2, $first));
	pg_assert_same('0', pg_pack_slip_quantity(0, array()), 'a line that waits');

	$paper = file_get_contents(PG_FUNCTIONS_DIR . '/print_packing_slip.php');
	pg_assert_same(true, strpos($paper, 'pg_pack_slip_contents(') !== false, 'the paper asks for the contents of its parcel');
	pg_assert_same(true, strpos($paper, 'pg_pack_slip_quantity(') !== false, 'and for its quantity');
}

// Three sets of 2 pralines, a bar and a nougat bar, two bars in the shop: the
// first box takes two sets and the rest of the third.
function test_pack_parcels_loose_parts_that_left()
{
	$lines = array(1 => 3);
	$parts = array(1 => array(82 => 2, 80 => 1, 85 => 1));
	$first = pack_parcels_test_pack(1, 1, array(82 => 6, 80 => 2, 85 => 3), array(80 => 1));
	$second = pack_parcels_test_pack(2, 1, array(80 => 1));
	$loose = function (array $packs, $sent, $gone, $all = array(1 => 3)) use ($lines, $parts) {
		$split = pg_pack_parcels_split($lines, $parts, $packs);

		return pg_pack_parcels_loose($split['packs'], $parts, array_column($packs, 'scans', 'id'), $gone, array(1 => $all[1] - $sent));
	};

	pg_assert_same(array(1 => array(82 => 2, 85 => 1)), $loose(array($first), 2, array(1)), 'the first box left');
	pg_assert_same(array(), $loose(array($first), 0, array()), 'nothing left');
	pg_assert_same(array(1 => array(82 => 2, 85 => 1)), $loose(array($first, $second), 2, array(1)), 'the second box waits');
	pg_assert_same(array(), $loose(array($first, $second), 3, array(1, 2)), 'the set is whole with the second');
	pg_assert_same(array(), $loose(array($first), 3, array(1)), 'no set is left to send');
	$only = pack_parcels_test_pack(1, 1, array(82 => 6, 85 => 3), array(80 => 3));
	pg_assert_same(array(1 => array(82 => 6, 85 => 3)), $loose(array($only), 0, array(1)), 'no whole set in the box');
}
