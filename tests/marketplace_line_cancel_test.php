<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a marketplace order line cancelled after import
 * (includes/fn/marketplace_line_cancel.php): which lines drop, what stops
 * a drop, and that a second pass over the same package drops nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');

function _mp_line_cancel_line($code, $quantity, $price = 1000, $discount = 0)
{
	return array(
		'remote_line_id' => 'r-' . $code,
		'code'           => $code,
		'sku'            => $code,
		'name'           => 'Product ' . $code,
		'quantity'       => $quantity,
		'price'          => $price,
		'tax'            => 0,
		'discount'       => $discount,
		'discount_total' => $discount * $quantity,
	);
}

function test_mp_line_cancel_a_cancelled_line_drops()
{
	$held = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 1, 2500));

	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('A', 1)), array(_mp_line_cancel_line('B', 1, 2500)));

	pg_assert_same(1, count($result['drops']));
	pg_assert_same(1, $result['drops'][0]['index']);
	pg_assert_same(1, $result['drops'][0]['quantity']);
	pg_assert_false($result['all']);
	pg_assert_same(0, $result['lines'][1]['quantity'], 'the held line keeps no unit');
	pg_assert_same(1, $result['lines'][1]['dropped'], 'and records the unit dropped');
	pg_assert_same(1, $result['lines'][0]['quantity']);
}

function test_mp_line_cancel_a_missing_line_never_drops()
{
	$held = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 1));

	// B is not in the answer at all, and nothing says it was cancelled: a
	// partly read response must not delete an order line.
	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('A', 1)), array());

	pg_assert_same(array(), $result['drops']);
	pg_assert_false($result['all']);
	pg_assert_same($held, $result['lines']);
}

function test_mp_line_cancel_a_reduced_quantity_drops_only_the_cancelled_units()
{
	$held = array(_mp_line_cancel_line('A', 3, 1000, 100));

	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('A', 2, 1000, 100)), array(_mp_line_cancel_line('A', 1, 1000, 100)));

	pg_assert_same(1, count($result['drops']));
	pg_assert_same(1, $result['drops'][0]['quantity']);
	pg_assert_same(2, $result['lines'][0]['quantity']);
	pg_assert_same(200, $result['lines'][0]['discount_total'], 'the discount of the dropped unit leaves with it');
	pg_assert_false($result['all']);

	// A cancelled count larger than what the order holds beyond the live
	// lines drops only that difference.
	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('A', 2, 1000, 100)), array(_mp_line_cancel_line('A', 5, 1000, 100)));
	pg_assert_same(1, $result['drops'][0]['quantity']);
}

function test_mp_line_cancel_every_line_cancelled_is_the_package_cancel()
{
	$held = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 2));

	$result = mp_line_cancel_compare($held, array(), array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 2)));

	pg_assert_true($result['all']);
}

function test_mp_line_cancel_a_second_pass_drops_nothing()
{
	$held = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 2));
	$live = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 1));
	$cancelled = array(_mp_line_cancel_line('B', 1));

	$first = mp_line_cancel_compare($held, $live, $cancelled);
	pg_assert_same(1, count($first['drops']));

	// The webhook and the scheduled pull both see the package: the second
	// compares with what the first wrote, so the stock comes back once.
	$second = mp_line_cancel_compare($first['lines'], $live, $cancelled);
	pg_assert_same(array(), $second['drops']);
	pg_assert_same($first['lines'], $second['lines']);
	pg_assert_same(1, $second['lines'][1]['dropped']);
}

function test_mp_line_cancel_lines_match_on_price_and_code()
{
	$held = array(_mp_line_cancel_line('A', 1, 1000), _mp_line_cancel_line('A', 1, 1500));

	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('A', 1, 1000)), array(_mp_line_cancel_line('A', 1, 1500)));

	pg_assert_same(1, count($result['drops']));
	pg_assert_same(1, $result['drops'][0]['index']);
}

function test_mp_line_cancel_block_conditions()
{
	pg_assert_same('', mp_line_cancel_block(false, false, false));
	pg_assert_same('shipped', mp_line_cancel_block(true, false, false), 'a ship date');
	pg_assert_same('shipped', mp_line_cancel_block(false, true, false), 'a tracking number');
	pg_assert_same('invoiced', mp_line_cancel_block(false, false, true), 'an invoice or e-document');
	pg_assert_same('shipped', mp_line_cancel_block(true, true, true));
}

function test_mp_line_cancel_amount_and_kept_lines()
{
	$line = _mp_line_cancel_line('A', 3, 1000, 100);
	$line['tax'] = 180;

	pg_assert_same(2 * (1000 - 100 + 180), mp_line_cancel_amount($line, 2));

	$held = array(array('quantity' => 0, 'dropped' => 1) + _mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 2));
	$held[0]['quantity'] = 0;

	pg_assert_same(array('B'), array_column(mp_line_cancel_kept($held), 'code'));
	pg_assert_same(array('A'), array_column(mp_line_cancel_dropped($held), 'code'));
}

function test_mp_line_cancel_dropped_reads_a_stored_text()
{
	pg_assert_same(array(), mp_line_cancel_dropped_json(''));
	pg_assert_same(array(), mp_line_cancel_dropped_json('not json'));

	$held = array(_mp_line_cancel_line('A', 0), _mp_line_cancel_line('B', 1));
	$held[0]['dropped'] = 2;

	$dropped = mp_line_cancel_dropped_json(json_encode($held));
	pg_assert_same(1, count($dropped));
	pg_assert_same(2, $dropped[0]['dropped']);
}

function test_mp_line_cancel_a_warning_is_recorded_once_on_the_line()
{
	$held = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 2));
	$live = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 1));
	$cancelled = array(_mp_line_cancel_line('B', 1));

	$result = mp_line_cancel_compare($held, $live, $cancelled);
	$warned = mp_line_cancel_warn_lines($held, $result['drops'], 'invoiced');

	pg_assert_same(1, count($warned['added']));
	pg_assert_same(2, $warned['lines'][1]['quantity'], 'a warned line stays on the order');
	pg_assert_same(1, $warned['lines'][1]['warned']);
	pg_assert_same('invoiced', $warned['lines'][1]['warned_as']);
	pg_assert_false(isset($warned['lines'][1]['dropped']));
	pg_assert_same(array('B'), array_column(mp_line_cancel_warned($warned['lines']), 'code'));

	// The next pass compares with what the first wrote: the same drop, but
	// already warned about, so nothing is written or logged again.
	$again = mp_line_cancel_compare($warned['lines'], $live, $cancelled);
	pg_assert_same(1, count($again['drops']));
	pg_assert_same(array(), mp_line_cancel_warn_lines($warned['lines'], $again['drops'], 'invoiced')['added']);

	// A second unit cancelled later is warned about on its own.
	$more = mp_line_cancel_compare($warned['lines'], array(_mp_line_cancel_line('A', 1)), array(_mp_line_cancel_line('B', 2)));
	$more_warned = mp_line_cancel_warn_lines($warned['lines'], $more['drops'], 'invoiced');
	pg_assert_same(1, $more_warned['added'][0]['quantity']);
	pg_assert_same(2, $more_warned['lines'][1]['warned']);
}

// The record is written with lines_json alone. last_error is what takes a
// package out of auto-accept and the shipment report (mp_sync_ship_pending()
// selects last_error = ''), so a warned package whose number is recorded
// later is still reported shipped.
function test_mp_line_cancel_the_record_never_writes_the_package_note()
{
	$sql = mp_line_cancel_record_sql(7, '[{"code":"B","warned":1}]', '[{"code":"B"}]');

	pg_assert_false(stripos($sql, 'last_error') !== false, 'no note written');
	pg_assert_true(strpos($sql, "lines_json = '[{") !== false);
	pg_assert_true(strpos($sql, "(id = '7')") !== false);
	pg_assert_true(strpos($sql, "AND (lines_json = '[{") !== false, 'guarded by the text the pass compared with');
}

// The other readers of lines_json read the package through
// mp_sync_package_from_row() (auto-accept, the shipment report, the invoice
// push, labels, the pack screen): the extra members pass through, and a
// line the order no longer holds is not named to the marketplace.
function test_mp_line_cancel_other_readers_take_the_record()
{
	$warned = _mp_line_cancel_line('A', 2) + array('warned' => 1, 'warned_as' => 'shipped');
	$dropped = _mp_line_cancel_line('B', 0) + array('dropped' => 1);
	$partly = _mp_line_cancel_line('C', 1) + array('dropped' => 1);

	$package = mp_sync_package_from_row(array(
		'remote_order_id' => 'O1', 'remote_package_id' => 'P1', 'remote_status' => 'AWAITING_SHIPMENT',
		'lines_json' => json_encode(array($warned, $dropped, $partly))
	));

	pg_assert_same(array('A', 'C'), array_column($package['lines'], 'code'));
	pg_assert_same(2, $package['lines'][0]['quantity']);
	pg_assert_same(1, $package['lines'][0]['warned']);
	pg_assert_same('r-A', $package['lines'][0]['remote_line_id']);

	// A record from before, with no members, reads as it did.
	$plain = mp_sync_package_from_row(array('lines_json' => json_encode(array(array('remote_line_id' => 'x', 'code' => 'Z')))));
	pg_assert_same(array(array('remote_line_id' => 'x', 'code' => 'Z')), $plain['lines']);
	pg_assert_same(array(), mp_sync_package_from_row(array('lines_json' => ''))['lines']);
}

// The sentences the order screen and the Imported orders card both show of
// a package's lines cancelled on the marketplace after the import, from one
// pure function: a warned line, a dropped line, both, and none.
function test_mp_line_cancel_notes_a_warned_line()
{
	$warned = _mp_line_cancel_line('A', 2) + array('warned' => 1, 'warned_as' => 'invoiced');
	$notes = mp_line_cancel_notes(array($warned, _mp_line_cancel_line('B', 1)), 'TRY');

	pg_assert_same(1, count($notes));
	pg_assert_same('warned', $notes[0]['kind']);
	pg_assert_same('warning', $notes[0]['tone']);
	pg_assert_same('Cancelled on the marketplace, still on this order', $notes[0]['title']);
	pg_assert_true(strpos($notes[0]['text'], 'Settle them on the marketplace') !== false);
	pg_assert_same(array('1 × Product A (' . mp_line_cancel_money(1000, 'TRY') . '), after it was invoiced'), $notes[0]['lines']);

	$shipped = mp_line_cancel_notes(array(array('warned_as' => 'shipped') + $warned), 'TRY');
	pg_assert_true(substr($shipped[0]['lines'][0], -strlen('after it was shipped')) === 'after it was shipped');
}

function test_mp_line_cancel_notes_a_dropped_line()
{
	$dropped = _mp_line_cancel_line('B', 0) + array('dropped' => 2);
	$notes = mp_line_cancel_notes(json_encode(array($dropped)), 'TRY');

	pg_assert_same(1, count($notes));
	pg_assert_same('dropped', $notes[0]['kind']);
	pg_assert_same('info', $notes[0]['tone']);
	pg_assert_same('Cancelled on the marketplace after the import', $notes[0]['title']);
	pg_assert_true(strpos($notes[0]['text'], 'the marketplace pays the buyer back') !== false);
	pg_assert_same(array('2 × Product B (' . mp_line_cancel_money(2000, 'TRY') . ')'), $notes[0]['lines']);
}

function test_mp_line_cancel_notes_both_warned_first()
{
	$warned = _mp_line_cancel_line('A', 2) + array('warned' => 1, 'warned_as' => 'shipped');
	$dropped = _mp_line_cancel_line('B', 0) + array('dropped' => 1);

	$notes = mp_line_cancel_notes(array($dropped, $warned), 'TRY');

	pg_assert_same(array('warned', 'dropped'), array_column($notes, 'kind'));
	pg_assert_same(1, count($notes[0]['lines']));
	pg_assert_same(1, count($notes[1]['lines']));
}

function test_mp_line_cancel_notes_none()
{
	pg_assert_same(array(), mp_line_cancel_notes(array(_mp_line_cancel_line('A', 1)), 'TRY'));
	pg_assert_same(array(), mp_line_cancel_notes('', 'TRY'));
	pg_assert_same(array(), mp_line_cancel_notes('not json', 'TRY'));
	pg_assert_same(array(), mp_line_cancel_notes(null, 'TRY'));
}

function test_mp_line_cancel_notes_a_dropped_line_at_its_discounted_amount()
{
	$held = array(_mp_line_cancel_line('A', 3, 1000, 100), _mp_line_cancel_line('B', 1));

	// Two of three discounted units cancelled: the note names what those two
	// came to, 2 × (10.00 - 1.00), not one unit's discount taken off.
	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('A', 1, 1000, 100), _mp_line_cancel_line('B', 1)), array(_mp_line_cancel_line('A', 2, 1000, 100)));
	pg_assert_same(200, $result['lines'][0]['dropped_discount'], 'the discount the dropped units carried is kept with them');
	$notes = mp_line_cancel_notes($result['lines'], 'TRY');
	pg_assert_same(array('2 × Product A (' . mp_line_cancel_money(1800, 'TRY') . ')'), $notes[0]['lines']);

	// The whole line cancelled while another stays: its discount left the
	// line's discount_total, and the note still takes it off.
	$result = mp_line_cancel_compare($held, array(_mp_line_cancel_line('B', 1)), array(_mp_line_cancel_line('A', 3, 1000, 100)));
	$notes = mp_line_cancel_notes(json_encode($result['lines']), 'TRY');
	pg_assert_same(array('3 × Product A (' . mp_line_cancel_money(2700, 'TRY') . ')'), $notes[0]['lines']);

	// A line discount that does not divide by the quantity, dropped in two
	// passes: the note's discount is the shares the two drops took.
	$line = _mp_line_cancel_line('C', 3, 1000);
	$line['discount_total'] = 100;
	$held = array($line, _mp_line_cancel_line('B', 1));
	$first = mp_line_cancel_compare($held, array(array('quantity' => 2) + $line, _mp_line_cancel_line('B', 1)), array(array('quantity' => 1) + $line));
	$second = mp_line_cancel_compare($first['lines'], array(_mp_line_cancel_line('B', 1)), array(array('quantity' => 3) + $line));
	pg_assert_same(0, $second['lines'][0]['quantity']);
	pg_assert_same(100, $second['lines'][0]['dropped_discount']);
	$notes = mp_line_cancel_notes($second['lines'], 'TRY');
	pg_assert_same(array('3 × Product C (' . mp_line_cancel_money(2900, 'TRY') . ')'), $notes[0]['lines']);

	// A line recorded before the dropped discount was kept takes its unit
	// discount for each dropped unit.
	$stored = array('quantity' => 0, 'discount_total' => 0, 'dropped' => 2) + _mp_line_cancel_line('D', 2, 1000, 100);
	$notes = mp_line_cancel_notes(array($stored), 'TRY');
	pg_assert_same(array('2 × Product D (' . mp_line_cancel_money(1800, 'TRY') . ')'), $notes[0]['lines']);
}

// Two package lines of one product at one price are two order rows. A drop
// takes its units off the row written for its own line: the one at its place
// among the lines still held, or the one holding its quantity. Before, the
// first row of the product always lost them, so a 1-unit row was deleted for
// a cancel on the 3-unit line and the second unit was never taken off.
function test_mp_line_cancel_a_drop_finds_its_own_row_when_two_lines_share_a_product()
{
	$held = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('A', 3, 1000, 100));
	$live = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('A', 1, 1000, 100));
	$cancelled = array(_mp_line_cancel_line('A', 2, 1000, 100));

	$result = mp_line_cancel_compare($held, $live, $cancelled);

	pg_assert_same(1, count($result['drops']));
	pg_assert_same(1, $result['drops'][0]['index']);

	$rank = mp_line_cancel_rank($result['lines'], 1);
	pg_assert_same(1, $rank, 'the first line still holds its row');

	$items = array(array('id' => 10, 'quantity' => 1), array('id' => 11, 'quantity' => 3));
	pg_assert_same(1, mp_line_cancel_pick_item($items, $rank, 3));

	// The first line dropped to nothing earlier: its row is gone, so the
	// second line's row is the first one left.
	$gone = $held;
	$gone[0]['quantity'] = 0;
	pg_assert_same(0, mp_line_cancel_rank($gone, 1));
	pg_assert_same(0, mp_line_cancel_pick_item(array(array('id' => 11, 'quantity' => 3)), 0, 3));

	// A row edited on the order screen since: the one holding the line's
	// quantity, else the row at the line's place, else the last one.
	pg_assert_same(0, mp_line_cancel_pick_item($items, 1, 1));
	pg_assert_same(1, mp_line_cancel_pick_item($items, 5, 7));
	pg_assert_same(-1, mp_line_cancel_pick_item(array(), 0, 1));

	// A line of another product or price does not count towards the place.
	$mixed = array(_mp_line_cancel_line('B', 2), _mp_line_cancel_line('A', 1, 900), _mp_line_cancel_line('A', 3));
	pg_assert_same(0, mp_line_cancel_rank($mixed, 2));
}

// A line warned about while the order was invoiced drops once the invoice is
// cancelled. Its warning goes with the units that drop: before, the line kept
// 'warned' and the order screen said the units were both still on the order
// and taken off it.
function test_mp_line_cancel_a_warned_line_that_drops_later_loses_its_warning()
{
	$held = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 2));
	$live = array(_mp_line_cancel_line('A', 1), _mp_line_cancel_line('B', 1));
	$cancelled = array(_mp_line_cancel_line('B', 1));

	$first = mp_line_cancel_compare($held, $live, $cancelled);
	$warned = mp_line_cancel_warn_lines($held, $first['drops'], 'invoiced')['lines'];

	$later = mp_line_cancel_compare($warned, $live, $cancelled);

	pg_assert_same(1, $later['lines'][1]['quantity']);
	pg_assert_same(1, $later['lines'][1]['dropped']);
	pg_assert_same(array(), mp_line_cancel_warned($later['lines']), 'no warning is left');
	pg_assert_false(isset($later['lines'][1]['warned_as']));
	pg_assert_same(array('dropped'), array_column(mp_line_cancel_notes($later['lines'], 'TRY'), 'kind'));
}

// The Site Log line of a cancel the order could not follow names the order,
// as the line of a drop does: before, it named the product alone, and the
// operator could not tell which order to settle on the marketplace.
function test_mp_line_cancel_the_warning_log_line_names_the_order()
{
	$invoiced = mp_line_cancel_warn_log_text('TikTok Shop', 2, 'Mug', '20.00 TRY', '10042', 'invoiced');
	$shipped = mp_line_cancel_warn_log_text('TikTok Shop', 1, 'Mug', '10.00 TRY', '10043', 'shipped');

	pg_assert_true(strpos($invoiced, '10042') !== false, $invoiced);
	pg_assert_true(strpos($invoiced, 'invoiced') !== false, $invoiced);
	pg_assert_true(strpos($shipped, '10043') !== false, $shipped);
	pg_assert_true(strpos($shipped, 'shipped') !== false, $shipped);
	pg_assert_true(strpos($shipped, '1 × Mug (10.00 TRY)') !== false, $shipped);
}

// The import keeps each line's order row id in the record, so a drop takes
// the row written for the line even when the product mapping changed since:
// before, today's mapping and the price picked the row, and another
// product's row at the same price lost the units.
function test_mp_line_cancel_a_drop_takes_the_row_the_record_names()
{
	$lines = array(_mp_line_cancel_line('A', 2), _mp_line_cancel_line('B', 1));
	$held = mp_line_cancel_with_rows($lines, array(21, 22));

	pg_assert_same(21, $held[0]['order_item_id']);
	pg_assert_same(22, $held[1]['order_item_id']);
	pg_assert_same(mp_line_cancel_key($lines[0]), mp_line_cancel_key($held[0]), 'the id is no part of the key');

	// The code A now maps to product 7, which row 22 (line B) also sells at
	// the same price. Line A's own row 21 is product 5.
	$rows = array(
		array('id' => 21, 'product_id' => 5, 'price' => 1000, 'quantity' => 2),
		array('id' => 22, 'product_id' => 7, 'price' => 1000, 'quantity' => 1),
	);

	pg_assert_same(0, mp_line_cancel_choose_row($held[0], $rows, 7, 0), 'the row the record names');
	pg_assert_same(1, mp_line_cancel_choose_row($lines[0], $rows, 7, 0), 'a record without ids keeps today\'s match');

	// The named row was removed on the order screen: no row, never another one.
	pg_assert_same(-1, mp_line_cancel_choose_row($held[0], array($rows[1]), 7, 0));

	// No id and no product matching: no row.
	pg_assert_same(-1, mp_line_cancel_choose_row($lines[0], $rows, 0, 0));
	pg_assert_same(-1, mp_line_cancel_choose_row($lines[0], $rows, 9, 0));
}

// A drop that finds no row changes nothing on the order. The record still
// takes the units as cancelled, under their own mark, so the next pass does
// not try again and no marketplace call names them; one warning note says
// the order is to be checked by hand.
function test_mp_line_cancel_a_drop_with_no_row_is_marked_apart()
{
	$held = array(_mp_line_cancel_line('A', 3, 1000, 100), _mp_line_cancel_line('B', 1));
	$live = array(_mp_line_cancel_line('A', 1, 1000, 100), _mp_line_cancel_line('B', 1));
	$result = mp_line_cancel_compare($held, $live, array(_mp_line_cancel_line('A', 2, 1000, 100)));

	$record = mp_line_cancel_unmatched($result['lines'], $result['drops'][0], 0);

	pg_assert_same(1, $record[0]['quantity'], 'the units are out of the record');
	pg_assert_same(2, $record[0]['unmatched']);
	pg_assert_same(200, $record[0]['unmatched_discount']);
	pg_assert_false(isset($record[0]['dropped']), 'not counted as dropped');
	pg_assert_false(isset($record[0]['dropped_discount']));
	pg_assert_same(array(), mp_line_cancel_dropped($record));
	pg_assert_same(1, count(mp_line_cancel_unmatched_lines($record)));
	pg_assert_same(1800, mp_line_cancel_unmatched_amount($record[0]));

	// The next pass finds nothing left to drop.
	pg_assert_same(array(), mp_line_cancel_compare($record, $live, array(_mp_line_cancel_line('A', 2, 1000, 100)))['drops']);

	// Order figures unchanged: no units were taken off a row.
	$order = array('subtotal' => 4000, 'discount' => 300, 'tax' => 0, 'total' => 4200);
	pg_assert_same($order, array_intersect_key(mp_order_totals_after_taken($order, array()), $order));

	// One note, a warning.
	$notes = mp_line_cancel_notes($record, 'TRY');
	pg_assert_same(array('unmatched'), array_column($notes, 'kind'));
	pg_assert_same('warning', $notes[0]['tone']);
	pg_assert_same('Cancelled on the marketplace, no row of this order matched it', $notes[0]['title']);
	pg_assert_true(strpos($notes[0]['text'], 'Check the order\'s rows and total by hand') !== false, $notes[0]['text']);
	pg_assert_same(array('2 × Product A (' . mp_line_cancel_money(1800, 'TRY') . ')'), $notes[0]['lines']);

	// Part of a drop found its row (1 of 2 units): the other unit is marked apart.
	$part = mp_line_cancel_unmatched($result['lines'], $result['drops'][0], 1);
	pg_assert_same(1, $part[0]['dropped']);
	pg_assert_same(100, $part[0]['dropped_discount']);
	pg_assert_same(1, $part[0]['unmatched']);
	pg_assert_same(100, $part[0]['unmatched_discount']);
	pg_assert_same(array('unmatched', 'dropped'), array_column(mp_line_cancel_notes($part, 'TRY'), 'kind'));

	// Every unit found its row: the record is as the compare wrote it.
	pg_assert_same($result['lines'], mp_line_cancel_unmatched($result['lines'], $result['drops'][0], 2));
}

// A pass with one matched and one unmatched drop lowers the order's total by
// the matched units alone, from the order's own figures: a total corrected
// on the order screen is not worked out again from the record.
function test_mp_line_cancel_the_total_drops_by_the_matched_units_alone()
{
	$a = _mp_line_cancel_line('A', 3, 1000, 100);
	$a['tax'] = 180;
	$b = _mp_line_cancel_line('B', 1, 500);

	// A corrected total: 50.00 off by hand.
	$order = array('subtotal' => 3500, 'discount' => 300, 'tax' => 540, 'total' => 3690);
	$after = mp_order_totals_after_taken($order, array(array('line' => $a, 'units' => 2)));

	pg_assert_same(1500, $after['subtotal']);
	pg_assert_same(100, $after['discount']);
	pg_assert_same(180, $after['tax']);
	pg_assert_same(3690 - (2000 - 200 + 360), $after['total']);
}

// The Site Log line of a drop that found no row names the order.
function test_mp_line_cancel_the_unmatched_log_line_names_the_order()
{
	$text = mp_line_cancel_unmatched_log_text('TikTok Shop', 2, 'Mug', '20.00 TRY', '10044');

	pg_assert_true(strpos($text, '10044') !== false, $text);
	pg_assert_true(strpos($text, '2 × Mug (20.00 TRY)') !== false, $text);
	pg_assert_true(strpos($text, 'no row of the order matched it') !== false, $text);
}
