<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the customer return model in includes/fn/returns.php: the
 * statuses and the moves between them, which returns still hold their goods,
 * the reasons, the withdrawal window and the refund deadline, and the check of
 * the lines and quantities a request names.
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

// The seven statuses, in the order a return goes through them.
function test_returns_statuses()
{
	pg_assert_same(array('requested', 'approved', 'rejected', 'shipped', 'received', 'refunded', 'closed', 'given_back'), pg_return_statuses());

	pg_assert_same('approved', pg_return_status(' Approved '), 'case and spaces');
	pg_assert_same('', pg_return_status('cancelled'), 'not a return status');
	pg_assert_same('', pg_return_status(array('requested')), 'not a string');
}

// The moves staff may make; everything else is refused.
function test_returns_staff_moves()
{
	$allowed = array(
		'requested' => array('approved', 'rejected', 'closed'),
		'approved'  => array('shipped', 'received', 'refunded', 'closed'),
		'shipped'   => array('received', 'closed'),
		'received'  => array('refunded', 'closed', 'given_back'),
		'refunded'  => array('closed'),
		'rejected'  => array(),
		'closed'    => array('received', 'given_back'),
		'given_back' => array(),
	);

	foreach ($allowed as $from => $targets) {
		pg_assert_same($targets, pg_return_next_statuses($from), 'next statuses of ' . $from);

		foreach (pg_return_statuses() as $to) {
			pg_assert_same(in_array($to, $targets, true), pg_return_can_move($from, $to), $from . ' -> ' . $to);
		}
	}

	pg_assert_same(array(), pg_return_next_statuses('unknown'), 'an unknown status goes nowhere');
	pg_assert_false(pg_return_can_move('requested', 'requested'), 'staying put is not a move');
}

// A customer may only withdraw a request and say the parcel is on its way.
function test_returns_customer_moves()
{
	pg_assert_true(pg_return_can_move('requested', 'closed', 'customer'), 'withdraw a request');
	pg_assert_true(pg_return_can_move('approved', 'shipped', 'customer'), 'sent back');

	pg_assert_false(pg_return_can_move('requested', 'approved', 'customer'), 'approve');
	pg_assert_false(pg_return_can_move('approved', 'closed', 'customer'), 'close an approved return');
	pg_assert_false(pg_return_can_move('shipped', 'received', 'customer'), 'receive');
	pg_assert_false(pg_return_can_move('received', 'refunded', 'customer'), 'refund');

	pg_assert_same(array('closed'), pg_return_next_statuses('requested', 'customer'));
	pg_assert_same(array('shipped'), pg_return_next_statuses('approved', 'customer'));
	pg_assert_same(array(), pg_return_next_statuses('shipped', 'customer'));
}

// Each status the return reaches is stamped in its own column.
function test_returns_stamp_columns()
{
	pg_assert_same('requested_at', pg_return_stamp_column('requested'));
	pg_assert_same('decided_at', pg_return_stamp_column('approved'));
	pg_assert_same('decided_at', pg_return_stamp_column('rejected'));
	pg_assert_same('shipped_at', pg_return_stamp_column('shipped'));
	pg_assert_same('received_at', pg_return_stamp_column('received'));
	pg_assert_same('refunded_at', pg_return_stamp_column('refunded'));
	pg_assert_same('closed_at', pg_return_stamp_column('closed'));
	pg_assert_same('', pg_return_stamp_column('lost'));
}

// The goods of a return count against the order line until it is rejected or
// closed before anything was sent back; a return closed after the parcel left
// keeps them.
function test_returns_holds_goods()
{
	foreach (array('requested', 'approved', 'shipped', 'received', 'refunded') as $status) {
		pg_assert_true(pg_return_holds_goods(array('status' => $status)), $status);
	}

	pg_assert_false(pg_return_holds_goods(array('status' => 'rejected', 'shipped_at' => 0)), 'rejected');
	pg_assert_false(pg_return_holds_goods(array('status' => 'closed', 'shipped_at' => 0, 'received_at' => 0, 'refunded_at' => 0)), 'withdrawn request');
	pg_assert_true(pg_return_holds_goods(array('status' => 'closed', 'shipped_at' => 1760000000)), 'closed after it was sent back');
	pg_assert_true(pg_return_holds_goods(array('status' => 'closed', 'received_at' => '1760000000')), 'closed after it arrived');
	pg_assert_true(pg_return_holds_goods(array('status' => 'closed', 'refunded_at' => 1760000000)), 'closed after the refund');
	pg_assert_false(pg_return_holds_goods(array('status' => '')), 'no status');
}

// Reasons come from a fixed list; anything else is no reason.
function test_returns_reasons()
{
	pg_assert_same(array('changed_mind', 'damaged', 'faulty', 'wrong_item', 'not_as_described', 'size', 'other'), array_keys(pg_return_reasons()));

	foreach (pg_return_reasons() as $code => $label) {
		pg_assert_true(is_string($label) && ($label !== ''), 'label of ' . $code);
	}

	pg_assert_same('damaged', pg_return_reason(' DAMAGED '));
	pg_assert_same('', pg_return_reason('broken'));
	pg_assert_same('', pg_return_reason(null));
}

// Dates are read as Y-m-d; an empty or impossible date is no date.
function test_returns_dates()
{
	pg_assert_same('2026-10-19', pg_return_date('2026-10-19'));
	pg_assert_same('', pg_return_date('0000-00-00'), 'MySQL empty date');
	pg_assert_same('', pg_return_date(''), 'empty');
	pg_assert_same('', pg_return_date('2026-02-30'), 'no such day');
	pg_assert_same('', pg_return_date('19.10.2026'), 'other format');
	pg_assert_same('', pg_return_date(null), 'null');

	pg_assert_same('2026-11-02', pg_return_add_days('2026-10-19', 14), 'two weeks');
	pg_assert_same('2026-03-01', pg_return_add_days('2026-02-26', 3), 'over the end of February');
	pg_assert_same('2024-03-01', pg_return_add_days('2024-02-27', 3), 'leap year');
	pg_assert_same('2027-01-04', pg_return_add_days('2026-12-21', 14), 'over the new year');
	pg_assert_same('', pg_return_add_days('', 14), 'no date');
}

// A known delivery date opens the 14 days by itself.
function test_returns_window_from_delivery()
{
	$window = pg_return_window(array('delivered' => '2026-10-01', 'ship_date' => '2026-09-20'), '2026-10-10');

	pg_assert_same('2026-10-01', $window['delivered']);
	pg_assert_false($window['estimated'], 'known');
	pg_assert_same('2026-10-15', $window['deadline']);
	pg_assert_true($window['open'], 'inside');
}

// Without one, the parcel is taken as delivered three days after it was
// sent, or on the recipient's own expected date when that is later.
function test_returns_window_from_ship_date()
{
	$window = pg_return_window(array('ship_date' => '2026-10-01'), '2026-10-04');

	pg_assert_same('2026-10-04', $window['delivered'], 'three days after it was sent');
	pg_assert_true($window['estimated'], 'estimated');
	pg_assert_same('2026-10-18', $window['deadline']);

	$later = pg_return_window(array('ship_date' => '2026-10-01', 'delivery_date' => '2026-10-08'), '2026-10-04');
	pg_assert_same('2026-10-08', $later['delivered'], 'the later expected date');
	pg_assert_same('2026-10-22', $later['deadline']);

	$earlier = pg_return_window(array('ship_date' => '2026-10-01', 'delivery_date' => '2026-10-02'), '2026-10-04');
	pg_assert_same('2026-10-04', $earlier['delivered'], 'never earlier than three days');

	$expected_only = pg_return_window(array('ship_date' => '0000-00-00', 'delivery_date' => '2026-10-08'), '2026-10-04');
	pg_assert_same('2026-10-08', $expected_only['delivered'], 'only an expected date');
	pg_assert_true($expected_only['estimated']);
}

// With no date at all the day the parcel was sent stands in for the ship
// date; any other date goes before it, and a reported arrival replaces it.
function test_returns_window_from_the_day_the_parcel_was_sent()
{
	$window = pg_return_window(array('ship_date' => '0000-00-00', 'delivery_date' => '0000-00-00', 'parcel_sent' => '2026-10-01'), '2026-10-04');

	pg_assert_same('2026-10-04', $window['delivered'], 'three days after it was sent');
	pg_assert_true($window['estimated'], 'estimated');
	pg_assert_same('2026-10-18', $window['deadline']);

	$dated = pg_return_window(array('ship_date' => '2026-09-20', 'parcel_sent' => '2026-10-01'), '2026-10-04');
	pg_assert_same('2026-09-23', $dated['delivered'], 'a ship date goes first');

	$arrived = pg_return_window(array('delivered' => '2026-10-20', 'parcel_sent' => '2026-10-01'), '2026-10-21');
	pg_assert_same('2026-11-03', $arrived['deadline'], 'counted again from the reported day');
	pg_assert_false($arrived['estimated'], 'known');
}

// The parcels of a delivery: delivered when every one of them arrived, on the
// day the last one did; until then the latest arrival is only a lower bound.
function test_returns_parcel_delivery()
{
	pg_assert_same(array('delivered' => '2026-10-06', 'latest' => '2026-10-06'), pg_return_parcel_delivery(array('2026-10-04', '2026-10-06')), 'every parcel arrived');
	pg_assert_same(array('delivered' => '', 'latest' => '2026-10-04'), pg_return_parcel_delivery(array('2026-10-04', '')), 'one still on its way');
	pg_assert_same(array('delivered' => '', 'latest' => ''), pg_return_parcel_delivery(array('', '')), 'none known');
	pg_assert_same(array('delivered' => '', 'latest' => ''), pg_return_parcel_delivery(array()), 'no parcels');
	pg_assert_same(array('delivered' => '', 'latest' => '2026-10-04'), pg_return_parcel_delivery(array('2026-10-04', '0000-00-00')), 'a zero date is unknown');
}

// A parcel known to have arrived while another has not moves the estimate
// later, never earlier.
function test_returns_window_from_one_parcel()
{
	$window = pg_return_window(array('parcel_delivered' => '2026-10-09', 'ship_date' => '2026-10-01'), '2026-10-10');

	pg_assert_same('2026-10-09', $window['delivered'], 'the parcel that arrived');
	pg_assert_true($window['estimated'], 'still an estimate');
	pg_assert_same('2026-10-23', $window['deadline']);

	$early = pg_return_window(array('parcel_delivered' => '2026-10-02', 'ship_date' => '2026-10-01', 'delivery_date' => '2026-10-07'), '2026-10-10');
	pg_assert_same('2026-10-07', $early['delivered'], 'the later planned date stays');

	$known = pg_return_window(array('delivered' => '2026-10-05', 'parcel_delivered' => '2026-10-09'), '2026-10-10');
	pg_assert_same('2026-10-05', $known['delivered'], 'a known delivery wins');
	pg_assert_false($known['estimated']);
}

// The last day is still inside; the day after is not. No date, no window.
function test_returns_window_edges()
{
	pg_assert_true(pg_return_window(array('delivered' => '2026-10-01'), '2026-10-15')['open'], 'last day');
	pg_assert_false(pg_return_window(array('delivered' => '2026-10-01'), '2026-10-16')['open'], 'the day after');
	pg_assert_true(pg_return_window(array('delivered' => '2026-10-01'), '2026-09-28')['open'], 'before the delivery');

	pg_assert_same(null, pg_return_window(array('ship_date' => '0000-00-00', 'delivery_date' => '0000-00-00'), '2026-10-04'), 'nothing known');
	pg_assert_same(null, pg_return_window(array(), '2026-10-04'), 'empty');
	pg_assert_same(null, pg_return_window(array('delivered' => '2026-10-01'), 'today'), 'no valid today');
}

// The refund is due 14 days after the parcel reached the carrier, or after it
// arrived when nobody said when it was sent.
function test_returns_refund_deadline()
{
	pg_assert_same('2026-10-24', pg_return_refund_deadline('2026-10-10', '2026-10-13'), 'from the carrier');
	pg_assert_same('2026-10-27', pg_return_refund_deadline('', '2026-10-13'), 'from the arrival');
	pg_assert_same('', pg_return_refund_deadline('', ''), 'neither');
	pg_assert_same('', pg_return_refund_deadline('0000-00-00', 'never'), 'neither, written badly');
}

// The goods have left when a tracking number is written, a quantity is
// marked shipped or the ship date has come.
function test_returns_goods_left()
{
	pg_assert_true(pg_return_goods_left(true, 0, '', '2026-10-04'), 'tracking number');
	pg_assert_true(pg_return_goods_left(false, 1, '', '2026-10-04'), 'shipped quantity');
	pg_assert_true(pg_return_goods_left(false, 0, '2026-10-04', '2026-10-04'), 'ship date today');
	pg_assert_true(pg_return_goods_left(false, 0, '2026-10-01', '2026-10-04'), 'ship date past');
	pg_assert_false(pg_return_goods_left(false, 0, '2026-10-05', '2026-10-04'), 'planned for tomorrow');
	pg_assert_false(pg_return_goods_left(false, 0, '0000-00-00', '2026-10-04'), 'nothing');
}

// Within the return window the reader of sent units says "known, nothing
// sent" of a shop that records nothing, and its buyer holds the goods: the
// ship date that has passed lets them ask.
function test_returns_goods_left_where_nothing_was_recorded()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

	$now = strtotime('2026-10-14 12:00:00');
	$units = pg_units_to_send(array('type' => 'online', 'order_date' => $now - 10 * 86400), array(array('id' => 1, 'quantity' => 2)), $now, 90);

	pg_assert_same(array(0, true), array($units[1]['sent'], $units[1]['known']), 'the reader does not say that it does not know');
	pg_assert_true(pg_return_goods_left(false, $units[1]['sent'], '2026-10-06', '2026-10-14'), 'the estimate has passed: they may ask');
	pg_assert_false(pg_return_goods_left(false, $units[1]['sent'], '2026-10-15', '2026-10-14'), 'the estimate is ahead: not yet');
}

// What is left to return on a line.
function test_returns_returnable()
{
	pg_assert_same(3, pg_return_returnable(3, 0));
	pg_assert_same(1, pg_return_returnable('3', '2'));
	pg_assert_same(0, pg_return_returnable(2, 2));
	pg_assert_same(0, pg_return_returnable(1, 5), 'never below zero');
}

// The lines of a request: positive whole quantities of the delivery's lines,
// at most what is left on each.
function test_returns_check_lines()
{
	$lines = array(
		11 => array('name' => 'Mug', 'returnable' => 2),
		12 => array('name' => 'Plate', 'returnable' => 1),
		13 => array('name' => 'Bowl', 'returnable' => 0),
	);

	$result = pg_return_check_lines(array('11' => '2', '12' => '0'), $lines);
	pg_assert_true($result['ok'], 'valid');
	pg_assert_same(array(11 => 2), $result['lines'], 'zero lines are left out');

	$result = pg_return_check_lines(array(11 => 1, 12 => 1), $lines);
	pg_assert_same(array(11 => 1, 12 => 1), $result['lines'], 'two lines');

	pg_assert_false(pg_return_check_lines(array(), $lines)['ok'], 'nothing chosen');
	pg_assert_false(pg_return_check_lines(array(11 => 0), $lines)['ok'], 'only zeros');
	pg_assert_false(pg_return_check_lines(array(11 => 3), $lines)['ok'], 'more than is left');
	pg_assert_false(pg_return_check_lines(array(13 => 1), $lines)['ok'], 'already returned');
	pg_assert_false(pg_return_check_lines(array(99 => 1), $lines)['ok'], 'not a line of the delivery');
	pg_assert_false(pg_return_check_lines(array(11 => -1), $lines)['ok'], 'negative');
	pg_assert_false(pg_return_check_lines(array(11 => '1.5'), $lines)['ok'], 'a fraction');
	pg_assert_false(pg_return_check_lines(array(11 => array(1)), $lines)['ok'], 'not a number');
	pg_assert_false(pg_return_check_lines(array(11 => '', 12 => ' '), $lines)['ok'], 'only empty boxes');

	// A cleared number box arrives as an empty string and asks for nothing,
	// like 0; the other lines still go through.
	$result = pg_return_check_lines(array('11' => '', '12' => '1'), $lines);
	pg_assert_true($result['ok'], 'an empty box beside a filled one');
	pg_assert_same(array(12 => 1), $result['lines'], 'the empty box is left out');
	pg_assert_false(pg_return_check_lines('11', $lines)['ok'], 'not a list');

	$result = pg_return_check_lines(array(11 => 3), $lines);
	pg_assert_contains('Mug', $result['error'], 'the error names the line');
}

// Free text is trimmed, cut and stripped of control characters; line breaks stay.
function test_returns_text()
{
	pg_assert_same("Box was torn.\nSecond line", pg_return_text("  Box was torn.\r\nSecond line\x07  ", 2000));
	pg_assert_same('abc', pg_return_text('abcdef', 3), 'cut');
	pg_assert_same('çğış', pg_return_text('çğışöü', 4), 'cut by characters, not bytes');
	pg_assert_same('', pg_return_text(array('x'), 10), 'not text');
	pg_assert_same('', pg_return_text(null, 10), 'null');
}

// The form settings the HTML builders below are given.
function returns_test_form()
{
	return array(
		'action'   => '/pinegrap/order_return.php',
		'send_to'  => '/e?order_id=7&x="1"',
		'token'    => '<input type="hidden" name="token" value="abc">',
		'order_id' => 7,
	);
}

// One delivery: the lines with their boxes, the reasons, the deadline and the
// hidden fields that name the order and the delivery.
function test_returns_form_html_one_delivery()
{
	$html = pg_return_form_html(array(array(
		'ship_to_id' => 31,
		'label'      => 'Jane Cooper',
		'deadline'   => '2 November 2026',
		'lines'      => array(
			array('id' => 11, 'name' => 'Mug <XL>', 'quantity' => 3, 'returnable' => 2),
			array('id' => 12, 'name' => 'Plate', 'quantity' => 1, 'returnable' => 0),
		),
	)), returns_test_form());

	pg_assert_contains('action="/pinegrap/order_return.php"', $html, 'posts to the endpoint');
	pg_assert_contains('<input type="hidden" name="token" value="abc">', $html, 'CSRF field');
	pg_assert_contains('name="action" value="request"', $html, 'action');
	pg_assert_contains('name="order_id" value="7"', $html, 'order');
	pg_assert_contains('name="ship_to_id" value="31"', $html, 'delivery');
	pg_assert_contains('value="/e?order_id=7&amp;x=&quot;1&quot;"', $html, 'send_to is escaped');
	pg_assert_contains('Mug &lt;XL&gt;', $html, 'names are escaped');
	pg_assert_contains('name="qty[11]"', $html, 'a box for a line with something left');
	pg_assert_contains('name="qty[11]" value="0"', $html, 'a line that may go back has its box');
	pg_assert_false(strpos($html, 'name="qty[12]"') !== false, 'no box for a line already asked for');
	pg_assert_contains('2 November 2026', $html, 'deadline');
	pg_assert_contains('value="damaged"', $html, 'reasons');
	pg_assert_contains('name="note"', $html, 'note');
	pg_assert_false(strpos($html, 'Jane Cooper') !== false, 'one delivery needs no heading');
	pg_assert_same(1, substr_count($html, '<form '), 'one form');
}

// Several deliveries: one form each, headed by the recipient.
function test_returns_form_html_several_deliveries()
{
	$line = array(array('id' => 11, 'name' => 'Mug', 'quantity' => 1, 'returnable' => 1));
	$html = pg_return_form_html(array(
		array('ship_to_id' => 31, 'label' => 'Jane <Cooper>', 'deadline' => '', 'lines' => $line),
		array('ship_to_id' => 32, 'label' => 'John Doe', 'deadline' => '', 'lines' => array(array('id' => 13, 'name' => 'Cup', 'quantity' => 2, 'returnable' => 2))),
	), returns_test_form());

	pg_assert_same(2, substr_count($html, '<form '), 'one form per delivery');
	pg_assert_contains('Jane &lt;Cooper&gt;', $html, 'recipient, escaped');
	pg_assert_contains('John Doe', $html, 'second recipient');
	pg_assert_contains('name="ship_to_id" value="32"', $html, 'second delivery');
	pg_assert_contains('id="pg-ov-return-reason-31"', $html, 'ids per delivery');
	pg_assert_contains('id="pg-ov-return-reason-32"', $html, 'ids per delivery');
}

// Nothing to ask for, no form.
function test_returns_form_html_empty()
{
	pg_assert_same('', pg_return_form_html(array(), returns_test_form()));
	pg_assert_same('', pg_return_form_html('nothing', returns_test_form()));
}

// The list says where each request stands and offers only the customer's
// own moves.
function test_returns_list_html()
{
	$base = array(
		'id' => 5, 'status' => 'requested', 'status_label' => 'Return requested',
		'requested' => '19 October 2026', 'lines' => array(array('name' => 'Mug <XL>', 'quantity' => 2)),
		'reason_label' => 'It arrived damaged', 'customer_note' => 'Box <torn>', 'decision_note' => '',
		'carrier' => '', 'carrier_code' => '', 'tracking_number' => '', 'refund_deadline' => '',
		'can_withdraw' => true, 'can_mark_sent' => false,
	);

	$html = pg_returns_list_html(array($base), returns_test_form());
	pg_assert_contains('Return requested', $html, 'status');
	pg_assert_contains('Mug &lt;XL&gt;', $html, 'line, escaped');
	pg_assert_contains('Box &lt;torn&gt;', $html, 'note, escaped');
	pg_assert_contains('name="action" value="withdraw"', $html, 'withdraw');
	pg_assert_contains('name="return_id" value="5"', $html, 'which return');
	pg_assert_false(strpos($html, 'value="shipped"') !== false, 'not yet approved: no "sent" form');

	$approved = array_merge($base, array('status' => 'approved', 'status_label' => 'Return approved',
		'carrier' => 'Yurtiçi Kargo', 'carrier_code' => 'IADE<77>', 'decision_note' => 'Use the code.',
		'can_withdraw' => false, 'can_mark_sent' => true));
	$html = pg_returns_list_html(array($approved), returns_test_form());
	pg_assert_contains('name="action" value="shipped"', $html, 'sent form');
	pg_assert_contains('name="tracking_number"', $html, 'tracking number box');
	pg_assert_contains('Yurtiçi Kargo', $html, 'carrier');
	pg_assert_contains('IADE&lt;77&gt;', $html, 'code, escaped');
	pg_assert_contains('Use the code.', $html, 'note from the shop');
	pg_assert_false(strpos($html, 'value="withdraw"') !== false, 'approved: no withdraw');

	$closed = array_merge($base, array('status' => 'refunded', 'status_label' => 'Money refunded',
		'tracking_number' => 'TR123', 'can_withdraw' => false, 'can_mark_sent' => false));
	$html = pg_returns_list_html(array($closed), returns_test_form());
	pg_assert_same(0, substr_count($html, '<form '), 'nothing left to do');
	pg_assert_contains('TR123', $html, 'tracking number');

	pg_assert_same('', pg_returns_list_html(array(), returns_test_form()), 'no returns');
}

// Each status has its own badge colour.
function test_returns_badge_class()
{
	pg_assert_contains('text-bg-warning', pg_return_badge_class('requested'));
	pg_assert_contains('text-bg-success', pg_return_badge_class('refunded'));
	pg_assert_contains('text-bg-danger', pg_return_badge_class('rejected'));
	pg_assert_contains('text-bg-secondary', pg_return_badge_class('closed'));
	pg_assert_contains('text-bg-secondary', pg_return_badge_class('unknown'));
}

// The panel twin: the same tone per status as a Bootstrap 6 theme, never
// text-bg-* (the panel has no such class).
function test_returns_panel_badge_class()
{
	foreach (pg_return_statuses() as $status) {
		$site = pg_return_badge_class($status);
		$panel = pg_return_panel_badge_class($status);
		pg_assert_same(str_replace('text-bg-', 'theme-', $site), $panel, $status);
		pg_assert_true(strpos($panel, 'text-bg-') === false, $status . ': no text-bg-*');
	}

	pg_assert_same('badge theme-warning', pg_return_panel_badge_class('requested'));
	pg_assert_same('badge theme-secondary', pg_return_panel_badge_class('unknown'));
	pg_assert_same('badge theme-secondary', pg_return_panel_badge_class(null));

	foreach (array('view_returns.php', 'view_return.php') as $path) {
		$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
		pg_assert_contains('pg_return_panel_badge_class($status)', $source, $path);
		pg_assert_true(strpos($source, 'pg_return_badge_class(') === false, $path . ': site badge in the panel');
	}

	$html = pg_returns_panel_card_html(array(array('id' => 7, 'status' => 'refunded', 'requested_at' => 0, 'items' => array())));
	pg_assert_contains('badge theme-success', $html, 'panel card');
}

// The classic order view prints a long date as plain text: the builders
// escape the dates, so a <time> element would show as text.
function test_returns_classic_date()
{
	if (!defined('DATE_FORMAT')) {
		define('DATE_FORMAT', 'day_month');
	}

	if (!defined('TIME_FORMAT')) {
		define('TIME_FORMAT', 'twenty_four_hours');
	}

	$text = pg_return_classic_date('2026-11-08');
	pg_assert_same(get_absolute_time(array('timestamp' => strtotime('2026-11-08'), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text')), $text, 'the long date');
	pg_assert_contains('2026', $text, 'year');
	pg_assert_false(strpos($text, '<') !== false, 'no markup');
	pg_assert_same('', pg_return_classic_date(''), 'empty');
	pg_assert_same('', pg_return_classic_date('x'), 'not a date');
	pg_assert_same('', pg_return_classic_date('0000-00-00'), 'no date');
	pg_assert_same('', pg_return_classic_date(null), 'null');
}

// The classic block uses the page's own heading and data markup, without the
// widget's card or a nested container.
function test_returns_classic_block_html()
{
	pg_assert_same('', pg_return_classic_block_html('', ''), 'nothing to show');

	$html = pg_return_classic_block_html('<p>L</p>', '<p>F</p>');
	pg_assert_same(0, strpos($html, '<div class="returns heading" style="margin-top: 15px">' . h(lang('Returns')) . '</div>'), 'heading first');
	pg_assert_contains('<div class="returns data pg-ov-returns-classic"', $html, 'data area');
	pg_assert_contains('<style>.pg-ov-returns-classic .pg-ov-return {', $html, 'the requests kept apart, inside the block only');
	pg_assert_contains('<p>L</p><p>F</p></div>', $html, 'list, then form');
	pg_assert_false(strpos($html, 'card') !== false, 'no card');
	pg_assert_false(strpos($html, 'container') !== false, 'no container');

	pg_assert_contains('<p>F</p>', pg_return_classic_block_html('', '<p>F</p>'), 'form alone');
	pg_assert_contains('<p>L</p>', pg_return_classic_block_html('<p>L</p>', ''), 'list alone');
}

// Only the signed-in account that owns the order sees returns there, and
// never in a page drawn as an e-mail.
function test_returns_classic_visible()
{
	pg_assert_true(pg_return_classic_visible(9001, '9001', false), 'owner');
	pg_assert_true(pg_return_classic_visible('9001', 9001, false), 'owner, id as text');
	pg_assert_false(pg_return_classic_visible(9001, '9002', false), 'another account');
	pg_assert_false(pg_return_classic_visible(9001, '9001', true), 'e-mail');
	pg_assert_false(pg_return_classic_visible('', '0', false), 'signed out, guest order');
	pg_assert_false(pg_return_classic_visible(0, 0, false), 'no account at all');
	pg_assert_false(pg_return_classic_visible(9001, null, false), 'order without owner');
}

// The classic block from pg_return_customer_view()'s answer: the list
// whenever there are returns, the form and the moves only while the setting
// is on.
function test_returns_classic_view_html()
{
	$requested = array(
		'id' => 5, 'status' => 'requested', 'status_label' => 'Return requested',
		'requested' => '19 October 2026', 'lines' => array(array('name' => 'Mug <XL>', 'quantity' => 2)),
		'reason_label' => 'It arrived damaged', 'customer_note' => '', 'decision_note' => '',
		'carrier' => '', 'carrier_code' => '', 'tracking_number' => '', 'refund_deadline' => '',
		'can_withdraw' => true, 'can_mark_sent' => false,
	);
	$approved = array_merge($requested, array('id' => 6, 'status' => 'approved', 'status_label' => 'Return approved',
		'carrier' => 'Yurtiçi Kargo', 'carrier_code' => 'IADE77', 'can_withdraw' => false, 'can_mark_sent' => true));
	$delivery = array(
		'ship_to_id' => 31, 'label' => 'Jane Cooper', 'deadline' => '2 November 2026',
		'lines' => array(array('id' => 11, 'name' => 'Mug', 'quantity' => 3, 'returnable' => 2)),
	);

	// Switched on: the list with the customer's moves, and the form.
	$html = pg_return_classic_view_html(array('enabled' => true, 'returns' => array($requested, $approved),
		'deliveries' => array($delivery), 'can_request' => true, 'has_returns' => true), returns_test_form());
	pg_assert_same(0, strpos($html, '<div class="returns heading"'), 'classic block');
	pg_assert_contains('Mug &lt;XL&gt;', $html, 'line, escaped');
	pg_assert_contains('name="action" value="withdraw"', $html, 'withdraw');
	pg_assert_contains('name="action" value="shipped"', $html, 'sent');
	pg_assert_contains('name="action" value="request"', $html, 'request form');
	pg_assert_contains('value="/e?order_id=7&amp;x=&quot;1&quot;"', $html, 'send_to is escaped');
	pg_assert_same(3, substr_count($html, '<input type="hidden" name="token" value="abc">'), 'a CSRF field in each form');

	// Switched off: the list stays, read-only.
	$html = pg_return_classic_view_html(array('enabled' => false, 'returns' => array($requested, $approved),
		'deliveries' => array($delivery), 'can_request' => true, 'has_returns' => true), returns_test_form());
	pg_assert_contains('Mug &lt;XL&gt;', $html, 'list while off');
	pg_assert_contains('IADE77', $html, 'return code while off');
	pg_assert_same(0, substr_count($html, '<form '), 'no form and no moves while off');

	// Switched on, nothing returned yet: only the form.
	$html = pg_return_classic_view_html(array('enabled' => true, 'returns' => array(),
		'deliveries' => array($delivery), 'can_request' => true, 'has_returns' => false), returns_test_form());
	pg_assert_same(1, substr_count($html, '<form '), 'the form alone');
	pg_assert_false(strpos($html, 'pg-ov-returns"') !== false, 'no list');

	// Switched on, but the customer may not ask (window closed): no form.
	$html = pg_return_classic_view_html(array('enabled' => true, 'returns' => array($requested),
		'deliveries' => array($delivery), 'can_request' => false, 'has_returns' => true), returns_test_form());
	pg_assert_false(strpos($html, 'value="request"') !== false, 'no form when the customer may not ask');

	pg_assert_same('', pg_return_classic_view_html(array('enabled' => true, 'returns' => array(),
		'deliveries' => array(), 'can_request' => false, 'has_returns' => false), returns_test_form()), 'nothing to show');
	pg_assert_same('', pg_return_classic_view_html(null, returns_test_form()), 'no view');
}

// The classic block reads the database, so its wiring is checked in the
// source: plain-text dates, the raw endpoint path (the builders escape it),
// the page's own path to come back to, and nothing without e-commerce.
function test_returns_classic_block_source()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	$start = strpos($source, "\nfunction pg_return_classic_block(");
	$end = ($start === false) ? false : strpos($source, "\n}\n", $start);
	pg_assert_true(($start !== false) && ($end !== false), 'the function is there');
	$body = substr($source, (int) $start, (int) $end - (int) $start);

	pg_assert_contains("if (!pg_shop_part_open('orders')) {\n        return '';\n    }", $body, 'e-commerce gate');
	pg_assert_contains("pg_return_customer_view(\$order_id, 'pg_return_classic_date')", $body, 'plain-text dates');
	pg_assert_contains("'action'   => PATH . SOFTWARE_DIRECTORY . '/order_return.php',", $body, 'raw endpoint path');
	pg_assert_false(strpos($body, 'OUTPUT_') !== false, 'no escaped path constant, escaped twice by the builders');
	pg_assert_contains("'send_to'  => (string) \$send_to,", $body, 'back to the page');
	pg_assert_contains("'token'    => get_token_field(),", $body, 'CSRF field');
}

// The customer's mail repeats what they asked for, escaped.
function test_returns_request_mail_body()
{
	$html = pg_return_request_mail_body(array(
		'customer'      => 'Jane <Cooper>',
		'order_number'  => '1172',
		'lines'         => array(array('name' => 'Mug <XL>', 'quantity' => 2)),
		'reason_label'  => 'It arrived damaged',
		'customer_note' => "Box torn\nsecond line",
		'from_name'     => 'ACME',
	));

	pg_assert_contains('Jane &lt;Cooper&gt;', $html, 'name, escaped');
	pg_assert_contains('1172', $html, 'order number');
	pg_assert_contains('Mug &lt;XL&gt;', $html, 'line, escaped');
	pg_assert_contains('It arrived damaged', $html, 'reason');
	pg_assert_contains('Box torn<br', $html, 'note line breaks');
	pg_assert_contains('ACME', $html, 'sender');
}

// The list filter: open by default (also for anything unknown), one status,
// or all.
function test_returns_filter_statuses()
{
	pg_assert_same(array('requested', 'approved', 'shipped', 'received'), pg_return_filter_statuses('open'));
	pg_assert_same(array('requested', 'approved', 'shipped', 'received'), pg_return_filter_statuses('nonsense'), 'unknown');
	pg_assert_same(array('requested', 'approved', 'shipped', 'received'), pg_return_filter_statuses(array('all')), 'not a string');
	pg_assert_same(array('rejected'), pg_return_filter_statuses('rejected'));
	pg_assert_same(pg_return_statuses(), pg_return_filter_statuses('all'));
}

// Each filter choice carries how many returns it holds.
function test_returns_filter_options()
{
	$options = pg_return_filter_options(array('requested' => 2, 'shipped' => 1, 'closed' => 4));

	pg_assert_same(array_merge(array('open'), pg_return_statuses(), array('all')), array_keys($options), 'open, each status, all');
	pg_assert_contains('3', $options['open'], 'requested and shipped are open');
	pg_assert_contains('2', $options['requested']);
	pg_assert_contains('0', $options['approved'], 'none');
	pg_assert_contains('7', $options['all']);

	pg_assert_contains('0', pg_return_filter_options(array())['all'], 'no returns at all');
}

// The approval form starts with the delivery's carrier, else the site's,
// else the last one used, and the code last given with that carrier.
function test_returns_approval_defaults()
{
	$previous = array(
		array('carrier' => 'aras', 'carrier_code' => 'AR-77'),
		array('carrier' => 'yurtici', 'carrier_code' => 'YK-123'),
		array('carrier' => 'yurtici', 'carrier_code' => 'YK-OLD'),
	);

	pg_assert_same(array('carrier' => 'yurtici', 'carrier_code' => 'YK-123'), pg_return_approval_defaults('yurtici', 'aras', $previous), 'the delivery\'s carrier, its latest code');
	pg_assert_same(array('carrier' => 'aras', 'carrier_code' => 'AR-77'), pg_return_approval_defaults('', 'aras', $previous), 'the site default');
	pg_assert_same(array('carrier' => 'aras', 'carrier_code' => 'AR-77'), pg_return_approval_defaults('', '', $previous), 'the last one used');
	pg_assert_same(array('carrier' => 'mng', 'carrier_code' => ''), pg_return_approval_defaults('mng', '', $previous), 'no code yet for that carrier');
	pg_assert_same(array('carrier' => '', 'carrier_code' => ''), pg_return_approval_defaults('', '', array()), 'nothing to go on');
	pg_assert_same(array('carrier' => 'yurtici', 'carrier_code' => 'YK-123'), pg_return_approval_defaults('YURTICI', '', $previous), 'a key in capitals');

	$typed = array(array('carrier' => 'Kendi Kargomuz', 'carrier_code' => 'KK-1'));
	pg_assert_same(array('carrier' => 'Kendi Kargomuz', 'carrier_code' => 'KK-1'), pg_return_approval_defaults('', '', $typed), 'a carrier typed by hand');
}

// A code that came from a return label is that one parcel's barcode: it is
// never offered to another request, while the carrier it went with still is.
function test_returns_approval_defaults_skip_label_codes()
{
	$previous = array(
		array('carrier' => 'yurtici', 'carrier_code' => 'BARCODE-1', 'labelled' => '1'),
		array('carrier' => 'yurtici', 'carrier_code' => 'YK-123', 'labelled' => '0'),
		array('carrier' => 'aras', 'carrier_code' => 'AR-LABEL', 'labelled' => 1),
	);

	pg_assert_same(array('carrier' => 'yurtici', 'carrier_code' => 'YK-123'), pg_return_approval_defaults('yurtici', '', $previous), 'the contracted code, not the label\'s');
	pg_assert_same(array('carrier' => 'yurtici', 'carrier_code' => 'YK-123'), pg_return_approval_defaults('', '', $previous), 'the labelled row still names the carrier');
	pg_assert_same(array('carrier' => 'aras', 'carrier_code' => ''), pg_return_approval_defaults('aras', '', $previous), 'only a label code for that carrier');
}

// Each carrier's contracted code, for the form to switch to when staff
// change the carrier.
function test_returns_approval_codes()
{
	$previous = array(
		array('carrier' => 'aras', 'carrier_code' => 'AR-77'),
		array('carrier' => 'yurtici', 'carrier_code' => 'BARCODE-1', 'labelled' => '1'),
		array('carrier' => 'yurtici', 'carrier_code' => 'YK-123'),
		array('carrier' => 'aras', 'carrier_code' => 'AR-OLD'),
		array('carrier' => 'mng', 'carrier_code' => ''),
		array('carrier' => 'Kendi Kargomuz', 'carrier_code' => 'KK-1'),
	);

	pg_assert_same(array('aras' => 'AR-77', 'yurtici' => 'YK-123', 'Kendi Kargomuz' => 'KK-1'), pg_return_approval_codes($previous));
	pg_assert_same(array(), pg_return_approval_codes(array()));
	pg_assert_same(array(), pg_return_approval_codes(null));
}

// A return's carrier is read by its key or a whole name of it, in any letter
// case; words inside a longer text name no carrier.
function test_returns_carrier_is_read_by_its_name()
{
	foreach (pg_shipping_carriers() as $key => $entry) {
		pg_assert_same($key, pg_return_carrier($entry['name']), $entry['name']);
		pg_assert_same($key, pg_return_carrier(strtoupper($key)), $key . ' in capitals');
	}

	pg_assert_same('yurtici', pg_return_carrier('YURTİÇİ KARGO'));
	pg_assert_same('Aras Ekspres', pg_return_carrier('Aras Ekspres'), 'a carrier the site does not know stays as typed');
	pg_assert_same('', pg_return_carrier(''));
	pg_assert_same('', pg_return_carrier(null));
}

// A carrier with its latest return code, for a return approved outside its
// screen. An earlier approval kept with the carrier's name counts as that
// carrier's.
function test_returns_carrier_with_code()
{
	$codes = array('yurtici' => 'YK-123', 'City Couriers' => 'C-7');

	pg_assert_same(array('carrier' => 'yurtici', 'carrier_code' => 'YK-123'), pg_return_carrier_with_code('Yurtiçi Kargo', $codes));
	pg_assert_same(array('carrier' => 'CITY couriers', 'carrier_code' => 'C-7'), pg_return_carrier_with_code('CITY couriers', $codes), 'the text as sent, the code in any letter case');
	pg_assert_same(array('carrier' => 'ÖZEL İŞ KARGO', 'carrier_code' => 'OZ-1'), pg_return_carrier_with_code('ÖZEL İŞ KARGO', array('Özel iş Kargo' => 'OZ-1')), 'Turkish capitals');
	pg_assert_same(array('carrier' => 'Öz Kargo', 'carrier_code' => 'OZ-OWN'), pg_return_carrier_with_code('Öz Kargo', array('Oz Kargo' => 'OZ-NEW', 'Öz Kargo' => 'OZ-OWN')), 'its own spelling before one that only reads the same');
	pg_assert_same(array('carrier' => 'aras', 'carrier_code' => ''), pg_return_carrier_with_code('aras', $codes), 'never another carrier\'s code');
	pg_assert_same(array('carrier' => '', 'carrier_code' => ''), pg_return_carrier_with_code('', array('' => 'X')), 'no carrier, no code');
	pg_assert_same(array('carrier' => 'aras', 'carrier_code' => ''), pg_return_carrier_with_code('aras', null));

	pg_assert_same(array('yurtici' => 'YK-9'), pg_return_approval_codes(array(array('carrier' => 'Yurtiçi Kargo', 'carrier_code' => 'YK-9'))), 'a name kept by an earlier approval');
}

// From its screen staff may make every move but the refund.
function test_returns_staff_actions()
{
	pg_assert_same(array('approved', 'rejected', 'closed'), pg_return_staff_actions('requested'));
	pg_assert_same(array('shipped', 'received', 'closed'), pg_return_staff_actions('approved'));
	pg_assert_same(array('received', 'closed'), pg_return_staff_actions('shipped'));
	pg_assert_same(array('closed'), pg_return_staff_actions('received'), 'no refund here');
	pg_assert_same(array('closed'), pg_return_staff_actions('refunded'));
	pg_assert_same(array(), pg_return_staff_actions('rejected'));
	pg_assert_same(array(), pg_return_staff_actions('closed'));
}

// The audit trail compares what a move changes, not its time stamps.
function test_returns_audit_fields()
{
	$row = array('id' => 4, 'status' => 'approved', 'decision_note' => 'OK', 'carrier' => 'aras', 'carrier_code' => 'A1', 'tracking_number' => '', 'decided_at' => 1760000000);

	pg_assert_same(array('status' => 'approved', 'decision_note' => 'OK', 'carrier' => 'aras', 'carrier_code' => 'A1', 'tracking_number' => ''), pg_return_audit_fields($row));
	pg_assert_same(array('status' => '', 'decision_note' => '', 'carrier' => '', 'carrier_code' => '', 'tracking_number' => ''), pg_return_audit_fields(null), 'no row');
}

// The refund is due while the goods are on their way back or arrived.
function test_returns_refund_due()
{
	$shipped = gmmktime(12, 0, 0, 10, 10, 2026);
	$received = gmmktime(12, 0, 0, 10, 13, 2026);

	pg_assert_same('2026-10-24', pg_return_refund_due(array('status' => 'shipped', 'shipped_at' => $shipped, 'received_at' => 0)), 'sent back');
	pg_assert_same('2026-10-24', pg_return_refund_due(array('status' => 'received', 'shipped_at' => $shipped, 'received_at' => $received)), 'arrived, counted from the carrier');
	pg_assert_same('2026-10-27', pg_return_refund_due(array('status' => 'received', 'shipped_at' => 0, 'received_at' => $received)), 'arrived unannounced');
	pg_assert_same('', pg_return_refund_due(array('status' => 'refunded', 'shipped_at' => $shipped, 'received_at' => $received)), 'paid');
	pg_assert_same('', pg_return_refund_due(array('status' => 'approved', 'shipped_at' => 0, 'received_at' => 0)), 'not yet');
}

function test_returns_refund_due_of_an_order_that_took_no_money()
{
	$return = array('status' => 'shipped', 'shipped_at' => mktime(12, 0, 0, 10, 10, 2026), 'received_at' => 0);

	pg_assert_same('', pg_return_refund_due($return, 'complete', 0), 'goods given at no price: no money goes back, so nothing falls due and no reminder rings');
	pg_assert_same('2026-10-24', pg_return_refund_due($return, 'complete', 1250), 'money or gift cards were taken');
	pg_assert_same('2026-10-24', pg_return_refund_due($return, 'complete'), 'the caller does not know the money');
}

// Dates as the panel prints them, day first unless the site says otherwise.
function test_returns_day_text()
{
	if (!defined('DATE_FORMAT')) {
		pg_assert_same('9/10/2026', pg_return_day_text('2026-10-09'));
	}

	pg_assert_same('', pg_return_day_text('0000-00-00'), 'no date');
	pg_assert_same('', pg_return_time_text(0), 'no time');
}

// The answer tells the customer how to send the goods, or why not, escaped.
function test_returns_decision_mail_body()
{
	$approved = pg_return_decision_mail_body(array(
		'status'        => 'approved',
		'customer'      => 'Jane <Cooper>',
		'order_number'  => '1172',
		'lines'         => array(array('name' => 'Mug <XL>', 'quantity' => 1)),
		'carrier'       => 'Yurtiçi Kargo',
		'carrier_code'  => 'YK<1>',
		'decision_note' => "Pack it well\nthanks",
		'can_mark_sent' => true,
		'from_name'     => 'ACME',
	));

	pg_assert_contains('Jane &lt;Cooper&gt;', $approved, 'name, escaped');
	pg_assert_contains('1172', $approved, 'order number');
	pg_assert_contains('Mug &lt;XL&gt;', $approved, 'line, escaped');
	pg_assert_contains('Yurtiçi Kargo', $approved, 'carrier');
	pg_assert_contains('<strong>YK&lt;1&gt;</strong>', $approved, 'code, escaped');
	pg_assert_contains('Pack it well<br', $approved, 'note line breaks');
	pg_assert_contains('order page', $approved, 'may say it is on its way');

	$quiet = pg_return_decision_mail_body(array('status' => 'approved', 'order_number' => '9', 'can_mark_sent' => false));
	pg_assert_contains('You can send the goods back now.', $quiet, 'no carrier, no code');
	pg_assert_false(strpos($quiet, 'order page') !== false, 'the customer cannot say so there');

	$rejected = pg_return_decision_mail_body(array(
		'status'        => 'rejected',
		'order_number'  => '1172',
		'carrier'       => 'Yurtiçi Kargo',
		'carrier_code'  => 'YK-1',
		'decision_note' => 'Used <goods>',
	));

	pg_assert_contains('could not accept', $rejected, 'refused');
	pg_assert_contains('Used &lt;goods&gt;', $rejected, 'the reason, escaped');
	pg_assert_false(strpos($rejected, 'YK-1') !== false, 'no return code on a refusal');
}

// The order screen lists the order's returns, linked to their screens.
function test_returns_panel_card_html()
{
	pg_assert_same('', pg_returns_panel_card_html(array()), 'no returns, no card');

	$html = pg_returns_panel_card_html(array(
		array('id' => 7, 'status' => 'approved', 'requested_at' => gmmktime(12, 0, 0, 10, 9, 2026), 'items' => array(array('quantity' => 2), array('quantity' => 1))),
		array('id' => 3, 'status' => 'closed', 'requested_at' => 0, 'items' => array()),
	));

	pg_assert_contains('href="view_return.php?id=7"', $html, 'linked');
	pg_assert_contains('href="view_return.php?id=3"', $html, 'every return');
	pg_assert_contains('3 item(s)', $html, 'quantities added up');
	pg_assert_contains('badge theme-info', $html, 'status badge');
	pg_assert_contains('view_returns.php', $html, 'to the list');
	pg_assert_false(strpos($html, 'add_return.php') !== false, 'no form offered when nothing is left');

	// An order that can take a return gets the card, with the staff form,
	// before it has any return.
	$offer = pg_returns_panel_card_html(array(), 'add_return.php?order_id=12');
	pg_assert_contains('href="add_return.php?order_id=12"', $offer, 'the staff form');
	pg_assert_contains('Record a Return', $offer);
	pg_assert_false(strpos($offer, '<form') !== false, 'links only: the card sits inside the order form');
	pg_assert_contains('href="add_return.php?order_id=12"', pg_returns_panel_card_html(array(array('id' => 7, 'status' => 'approved', 'requested_at' => 0, 'items' => array())), 'add_return.php?order_id=12'), 'beside the returns');
}

// Amounts typed as money become minor units; anything else is refused.
function test_returns_amount_cents()
{
	pg_assert_same(12000, pg_return_amount_cents('120'));
	pg_assert_same(12050, pg_return_amount_cents('120.5'), 'one decimal');
	pg_assert_same(12050, pg_return_amount_cents(' 120,50 '), 'comma and spaces');
	pg_assert_same(7, pg_return_amount_cents('0.07'));
	pg_assert_same(0, pg_return_amount_cents('0'), 'zero is an amount');
	pg_assert_same(500, pg_return_amount_cents(5), 'an integer');
	pg_assert_same(-1, pg_return_amount_cents('-5'), 'negative');
	pg_assert_same(-1, pg_return_amount_cents('1.234,56'), 'thousands separator');
	pg_assert_same(-1, pg_return_amount_cents('12.345'), 'three decimals');
	pg_assert_same(-1, pg_return_amount_cents(''), 'empty');
	pg_assert_same(-1, pg_return_amount_cents(array('5')), 'not a string');
}

// The goods' share of what the customer paid: price, tax, less the order
// discount spread over the lines.
function test_returns_refund_estimate()
{
	$lines = array(
		11 => array('price' => 10000, 'quantity' => 2, 'tax_total' => 4000),
		12 => array('price' => 5000, 'quantity' => 1, 'tax_total' => 500),
	);

	pg_assert_same(12000, pg_return_refund_estimate($lines, array(11 => 1), 0), 'one unit with its tax');
	pg_assert_same(29500, pg_return_refund_estimate($lines, array(11 => 2, 12 => 1), 0), 'everything');
	pg_assert_same(24000, pg_return_refund_estimate($lines, array(11 => 5), 0), 'never more than was sold');
	pg_assert_same(0, pg_return_refund_estimate($lines, array(99 => 1), 0), 'not a line of the order');
	pg_assert_same(0, pg_return_refund_estimate($lines, array(), 0), 'nothing');

	// 2500 off 25000 of goods: the first unit carries 1000 of it, and its
	// tax is taken on the 9000 left.
	pg_assert_same(10800, pg_return_refund_estimate($lines, array(11 => 1), 2500), 'with the order discount');

	// A credit line, from a product priced below zero: 2 x 50.00 and 2 x
	// -15.00 at 20% with 7.00 off. The credit takes its share of the
	// discount below zero too (-3.00) and its tax on what is left: 75.60,
	// what was paid, not the 102.00 that took the whole credit line off as
	// its discount.
	$credit = array(
		21 => array('price' => 5000, 'quantity' => 2, 'tax_total' => 2000),
		22 => array('price' => -1500, 'quantity' => 2, 'tax_total' => -600),
	);

	pg_assert_same(8400, pg_return_refund_estimate($credit, array(21 => 2, 22 => 2), 0), 'a credit line');
	pg_assert_same(7560, pg_return_refund_estimate($credit, array(21 => 2, 22 => 2), 700), 'a credit line with the order discount');
	pg_assert_same(3780, pg_return_refund_estimate($credit, array(21 => 1, 22 => 1), 700), 'half of it');

	// The goods without it bring their share of it, as a discount comes back.
	pg_assert_same(8400, pg_return_refund_estimate($credit, array(21 => 2), 0), 'the goods alone');
	pg_assert_same(3780, pg_return_refund_estimate($credit, array(21 => 1), 700), 'a unit of the goods alone');

	// The credit line alone gives nothing back: a refund is never below
	// zero (it was -36.00, put in the form's amount field).
	pg_assert_same(0, pg_return_refund_estimate($credit, array(22 => 2), 0), 'the credit line alone');
	pg_assert_same(0, pg_return_refund_estimate($credit, array(22 => 1), 700), 'a unit of the credit line alone');
}

// Order lines against the ERP's refund lines: the same ids on the order's
// own lines, position and product on an invoice.
function test_returns_erp_line_map()
{
	$items = array(11 => 70, 12 => 71);

	$order = array('source' => 'order', 'lines' => array(array('id' => 11, 'product_id' => 70), array('id' => 12, 'product_id' => 71), array('id' => -1, 'product_id' => 0)));
	pg_assert_same(array(11 => 11, 12 => 12), pg_return_erp_line_map($items, $order), 'the order\'s own lines');

	$invoice = array('source' => 'invoice', 'lines' => array(array('id' => 501, 'product_id' => 70), array('id' => 502, 'product_id' => 71), array('id' => 503, 'product_id' => 0)));
	pg_assert_same(array(11 => 501, 12 => 502), pg_return_erp_line_map($items, $invoice), 'an invoice made from the order');

	$swapped = array('source' => 'invoice', 'lines' => array(array('id' => 501, 'product_id' => 71), array('id' => 502, 'product_id' => 70)));
	pg_assert_same(null, pg_return_erp_line_map($items, $swapped), 'products do not line up');

	$short = array('source' => 'invoice', 'lines' => array(array('id' => 501, 'product_id' => 70)));
	pg_assert_same(null, pg_return_erp_line_map($items, $short), 'a line missing');

	pg_assert_same(null, pg_return_erp_line_map(array(13 => 72), $order), 'not on the order\'s lines');
	pg_assert_same(null, pg_return_erp_line_map($items, null), 'no source');
}

// A recurring line that starts after the order day was not charged with it,
// so the ERP's refund lines leave it out (left_out): the other lines still
// map, and the left-out line has no entry.
function test_returns_erp_line_map_skips_left_out_lines()
{
	$items = array(11 => 7, 12 => 8, 13 => 9);

	$order = array('source' => 'order', 'left_out' => array(12), 'lines' => array(array('id' => 11, 'product_id' => 7), array('id' => 13, 'product_id' => 9), array('id' => -1, 'product_id' => 0)));
	pg_assert_same(array(11 => 11, 13 => 13), pg_return_erp_line_map($items, $order), 'the lines of the order without the deferred one');

	$invoice = array('source' => 'invoice', 'left_out' => array(12), 'lines' => array(array('id' => 501, 'product_id' => 7), array('id' => 503, 'product_id' => 9), array('id' => 504, 'product_id' => 0)));
	pg_assert_same(array(11 => 501, 13 => 503), pg_return_erp_line_map($items, $invoice), 'an invoice without the deferred line');

	// An invoice issued while every line was still put on it.
	$older = array('source' => 'invoice', 'left_out' => array(12), 'lines' => array(array('id' => 501, 'product_id' => 7), array('id' => 502, 'product_id' => 8), array('id' => 503, 'product_id' => 9)));
	pg_assert_same(array(11 => 501, 12 => 502, 13 => 503), pg_return_erp_line_map($items, $older), 'an invoice that still carries the deferred line');

	$last = array('source' => 'invoice', 'left_out' => array(13), 'lines' => array(array('id' => 501, 'product_id' => 7), array('id' => 502, 'product_id' => 8)));
	pg_assert_same(array(11 => 501, 12 => 502), pg_return_erp_line_map($items, $last), 'the deferred line last, past the lines of the invoice');

	$swapped = array('source' => 'invoice', 'left_out' => array(12), 'lines' => array(array('id' => 501, 'product_id' => 9), array('id' => 503, 'product_id' => 7)));
	pg_assert_same(null, pg_return_erp_line_map($items, $swapped), 'the charged lines still have to line up');

	$missing = array('source' => 'order', 'left_out' => array(12), 'lines' => array(array('id' => 11, 'product_id' => 7)));
	pg_assert_same(null, pg_return_erp_line_map($items, $missing), 'a charged line not on the lines of the order');
}

// Reminded from three days before the deadline, again after it.
function test_returns_reminder_stage()
{
	pg_assert_same('', pg_return_reminder_stage('2026-10-24', '2026-10-20'), 'four days left');
	pg_assert_same('due', pg_return_reminder_stage('2026-10-23', '2026-10-20'), 'three days left');
	pg_assert_same('due', pg_return_reminder_stage('2026-10-20', '2026-10-20'), 'the last day');
	pg_assert_same('overdue', pg_return_reminder_stage('2026-10-19', '2026-10-20'), 'late');
	pg_assert_same('', pg_return_reminder_stage('', '2026-10-20'), 'not due yet');
	pg_assert_same('', pg_return_reminder_stage('2026-10-19', 'today'), 'no valid today');
}

// The refund mail names the amount and the lines, escaped, and says how the
// money travels only when it went back the way it was paid.
function test_returns_refund_mail_body()
{
	$html = pg_return_refund_mail_body(array(
		'customer'     => 'Jane <Cooper>',
		'order_number' => '1172',
		'lines'        => array(array('name' => 'Mug <XL>', 'quantity' => 1)),
		'amount'       => '₺120,00',
		'by_payment'   => true,
		'from_name'    => 'ACME',
	));

	pg_assert_contains('Jane &lt;Cooper&gt;', $html, 'name, escaped');
	pg_assert_contains('1172', $html, 'order number');
	pg_assert_contains('₺120,00', $html, 'amount');
	pg_assert_contains('Mug &lt;XL&gt;', $html, 'line, escaped');
	pg_assert_contains('the way you paid', $html, 'back to the payment');

	$by_hand = pg_return_refund_mail_body(array('order_number' => '9', 'amount' => '₺5,00', 'by_payment' => false));
	pg_assert_false(strpos($by_hand, 'the way you paid') !== false, 'a refund made another way');
}

// The same form sent twice within the window answers with the first request:
// same reason, note and lines, still waiting for an answer.
function test_returns_repeat_of_the_same_form()
{
	$recent = array(
		array('id' => 7, 'reason' => 'damaged', 'customer_note' => 'double', 'requested_at' => 1000,
			'items' => array(array('order_item_id' => 464, 'quantity' => 1))),
	);

	pg_assert_same(7, pg_return_repeat_of($recent, 'damaged', 'double', array('464' => '1'), 1001), 'a double click');
	pg_assert_same(7, pg_return_repeat_of($recent, 'damaged', 'double', array(464 => 1, 465 => '0'), 1000 + PG_RETURN_REPEAT_SECONDS), 'zeros left out, last second of the window');
	pg_assert_same(7, pg_return_repeat_of($recent, 'damaged', 'double', array(464 => ' 1 ', 465 => ''), 1001), 'an empty box is not a line');
}

// Anything that differs is a request of its own.
function test_returns_repeat_of_differs()
{
	$recent = array(
		array('id' => 7, 'reason' => 'damaged', 'customer_note' => 'double', 'requested_at' => 1000,
			'items' => array(array('order_item_id' => 464, 'quantity' => 1), array('order_item_id' => 465, 'quantity' => 2))),
	);

	$lines = array(464 => 1, 465 => 2);

	pg_assert_same(7, pg_return_repeat_of($recent, 'damaged', 'double', array(465 => 2, 464 => 1), 1010), 'line order does not matter');
	pg_assert_same(0, pg_return_repeat_of($recent, 'damaged', 'double', $lines, 1001 + PG_RETURN_REPEAT_SECONDS), 'after the window');
	pg_assert_same(0, pg_return_repeat_of($recent, 'damaged', 'double', $lines, 999), 'before the first one');
	pg_assert_same(0, pg_return_repeat_of($recent, 'wrong_item', 'double', $lines, 1010), 'another reason');
	pg_assert_same(0, pg_return_repeat_of($recent, 'damaged', 'other words', $lines, 1010), 'another note');
	pg_assert_same(0, pg_return_repeat_of($recent, 'damaged', 'double', array(464 => 1), 1010), 'fewer lines');
	pg_assert_same(0, pg_return_repeat_of($recent, 'damaged', 'double', array(464 => 1, 465 => 1), 1010), 'another quantity');
	pg_assert_same(0, pg_return_repeat_of($recent, 'damaged', 'double', array(464 => 0), 1010), 'nothing asked for');
	pg_assert_same(0, pg_return_repeat_of(array(), 'damaged', 'double', $lines, 1010), 'no recent request');
	pg_assert_same(0, pg_return_repeat_of($recent, 'damaged', 'double', 'x', 1010), 'not a list');
}

// Each reminder stage is stamped on the return in its own column, so a bell
// row that staff delete cannot bring the same reminder back.
function test_returns_reminder_stamp_column()
{
	pg_assert_same('refund_due_notified_at', pg_return_reminder_stamp_column('due'));
	pg_assert_same('refund_overdue_notified_at', pg_return_reminder_stamp_column('overdue'));
	pg_assert_same('', pg_return_reminder_stamp_column(''), 'no stage');
	pg_assert_same('', pg_return_reminder_stamp_column('refund_due'), 'the event name is not a stage');
	pg_assert_same('', pg_return_reminder_stamp_column(array('due')), 'not a string');
}

// Who goes on to the ERP return invoice after a refund: the ERP must be on
// and the person must be allowed to write in it (role below 3, or manage_erp
// without the accountant's read-only right).
function test_returns_erp_hand_off()
{
	$manager = array('role' => 2, 'manage_erp' => 0);
	$staff = array('role' => 3, 'manage_erp' => 0);
	$erp_staff = array('role' => 3, 'manage_erp' => 1);

	pg_assert_true(pg_return_erp_hand_off($manager, true), 'a manager with the ERP on');
	pg_assert_true(pg_return_erp_hand_off($erp_staff, true), 'staff with the ERP right');
	pg_assert_true(pg_return_erp_hand_off(array('role' => '1'), true), 'role as a string, no right column');
	pg_assert_false(pg_return_erp_hand_off($staff, true), 'staff without the ERP right');
	pg_assert_false(pg_return_erp_hand_off($erp_staff + array('manage_erp_readonly' => true), true), 'the accountant reads the ERP and saves nothing');
	pg_assert_true(pg_return_erp_hand_off($manager + array('manage_erp_readonly' => true), true), 'a manager is never read-only');
	pg_assert_false(pg_return_erp_hand_off($manager, false), 'the ERP is off');
	pg_assert_false(pg_return_erp_hand_off('x', true), 'not a user row');
}

// A label's code goes into carrier_code; the carrier only when the approval
// named none and the service named a known one.
function test_returns_label_code_change()
{
	pg_assert_same(array('carrier_code' => 'RC-77'), pg_return_label_code_change(array('carrier' => 'aras', 'carrier_code' => 'OLD'), ' RC-77 ', 'yurtici'), 'code written, carrier kept');
	pg_assert_same(array('carrier_code' => 'RC-77', 'carrier' => 'aras'), pg_return_label_code_change(array('carrier' => '', 'carrier_code' => ''), 'RC-77', 'aras'), 'carrier filled');
	pg_assert_same(array('carrier_code' => 'RC-77'), pg_return_label_code_change(array('carrier' => '', 'carrier_code' => ''), 'RC-77', 'nowhere'), 'an unknown carrier is not written');
	pg_assert_same(64, mb_strlen(pg_return_label_code_change(array('carrier' => 'aras'), str_repeat('9', 80), '')['carrier_code']), 'cut to its column');

	$after = array_merge(array('status' => 'approved', 'carrier' => 'aras', 'carrier_code' => 'OLD'), pg_return_label_code_change(array('carrier' => 'aras', 'carrier_code' => 'OLD'), 'RC-77', ''));
	pg_assert_same('RC-77', pg_return_audit_fields($after)['carrier_code'], 'in the audit trail');
}

// The short mail after the approval carries the code only.
function test_returns_label_mail_body()
{
	$body = pg_return_label_mail_body(array(
		'customer'     => 'Jane <Cooper>',
		'order_number' => '1172',
		'carrier'      => 'Aras Kargo',
		'carrier_code' => 'RC<1>',
		'from_name'    => 'ACME',
	));

	pg_assert_contains('Jane &lt;Cooper&gt;', $body, 'name, escaped');
	pg_assert_contains('1172', $body, 'order number');
	pg_assert_contains('Aras Kargo', $body, 'carrier');
	pg_assert_contains('<strong>RC&lt;1&gt;</strong>', $body, 'code, escaped');
	pg_assert_contains('ACME', $body, 'shop');

	$bare = pg_return_label_mail_body(array('order_number' => '9', 'carrier_code' => 'RC-2'));
	pg_assert_contains('Give the carrier this return code:', $bare, 'no carrier named');
}

// A request with a carrier return label offers its download; one without
// offers none.
function test_returns_list_html_return_label()
{
	$return = array(
		'id' => 6, 'status' => 'approved', 'status_label' => 'Return approved',
		'requested' => '', 'lines' => array(), 'reason_label' => '', 'customer_note' => '', 'decision_note' => '',
		'carrier' => 'UPS', 'carrier_code' => '1Z999', 'tracking_number' => '', 'refund_deadline' => '',
		'can_withdraw' => false, 'can_mark_sent' => true,
		'label_url' => '/software/order_return.php?action=label&order_id=9&return_id=6',
	);

	$html = pg_returns_list_html(array($return), returns_test_form());
	pg_assert_contains('href="/software/order_return.php?action=label&amp;order_id=9&amp;return_id=6"', $html, 'the link, escaped');
	pg_assert_contains(h(lang('Download return label')), $html, 'its words');

	$html = pg_returns_list_html(array(array_merge($return, array('label_url' => ''))), returns_test_form());
	pg_assert_false(strpos($html, 'action=label') !== false, 'no label: no link');
}

function test_returns_unconfirmed_refund_is_not_told_as_made()
{
	$return = array('status' => 'refunded', 'refund_unclear' => 1, 'refunded_at' => 200, 'received_at' => 100, 'goods_waived_at' => 0);
	$shown = pg_return_refund_unconfirmed($return);
	pg_assert_same(array('received', 0), array($shown['status'], $shown['refunded_at']), 'the goods are here, the money is not known to have left');

	$shown = pg_return_refund_unconfirmed(array('received_at' => 0, 'goods_waived_at' => 50) + $return);
	pg_assert_same('approved', $shown['status'], 'a refund without the goods');
	pg_assert_true(pg_return_without_goods($shown), 'and they are still not asked for');

	$confirmed = array('refund_unclear' => 0) + $return;
	pg_assert_same($confirmed, pg_return_refund_unconfirmed($confirmed));
	pg_assert_same('received', pg_return_refund_unconfirmed($confirmed, true)['status'], 'the service reported later that it failed');
	$closed = array('status' => 'closed') + $return;
	pg_assert_same($closed, pg_return_refund_unconfirmed($closed));
}
