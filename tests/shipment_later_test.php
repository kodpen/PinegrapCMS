<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a parcel sent on an order long after its goods left
 * (includes/fn/shipment_later.php): what tells it from the shipment of the
 * sale, and what does not start again for it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/shipping.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/shipment_later.php';

function shipment_later_test_now()
{
	return strtotime('2026-12-23 15:00:00');
}

// A parcel that left on a day; more fields as given.
function shipment_later_test_parcel($id, $day, $more = array())
{
	return $more + array(
		'id' => $id,
		'shipped_at' => ($day !== '') ? strtotime($day . ' 12:00:00') : 0,
		'created_at' => 0,
		'delivered_at' => 0,
		'source' => 'panel',
		'status' => 'created',
	);
}

function shipment_later_test_line($quantity, $shipped, $shown = 1)
{
	return array('quantity' => $quantity, 'shipped_quantity' => $shipped, 'show_shipped_quantity' => $shown);
}

function test_shipment_later_a_repaired_piece_two_years_on()
{
	$now = shipment_later_test_now();
	$parcels = array(shipment_later_test_parcel(1, '2024-12-25'));

	pg_assert_true(pg_shipment_later_send($parcels, array(shipment_later_test_line(1, 1)), '2024-12-25', $now), 'shipped in full');
	pg_assert_true(pg_shipment_later_send($parcels, array(shipment_later_test_line(1, 0, 0)), '2024-12-25', $now), 'no quantities kept');
	pg_assert_true(pg_shipment_later_send(array(shipment_later_test_parcel(1, '')), array(shipment_later_test_line(1, 0, 0)), '2024-12-25', $now), 'a row from before the times');
	pg_assert_true(pg_shipment_later_send(array(), array(shipment_later_test_line(1, 1)), '2024-12-25', $now), 'sent without a number');
}

function test_shipment_later_the_sales_own_shipment_is_none()
{
	$now = shipment_later_test_now();
	$unsent = array(shipment_later_test_line(2, 0, 0));

	pg_assert_true(!pg_shipment_later_send(array(), $unsent, '2024-12-25', $now), 'checkout\'s estimate, nothing sent yet');
	pg_assert_true(!pg_shipment_later_send(array(), array(), '', $now), 'nothing known');
	pg_assert_true(!pg_shipment_later_send(array(shipment_later_test_parcel(1, '2026-12-01')), $unsent, '2026-12-01', $now), 'the second box three weeks on');
	pg_assert_true(!pg_shipment_later_send(array(shipment_later_test_parcel(1, '2026-06-01')), array(shipment_later_test_line(2, 1)), '2026-06-01', $now), 'the rest of a line still to leave');
	pg_assert_true(!pg_shipment_later_send(array(), array(shipment_later_test_line(1, 1), shipment_later_test_line(1, 0, 0)), '2026-06-01', $now), 'one line of two marked');
}

// A label bought months ago whose parcel nobody has seen is no shipment.
function test_shipment_later_an_unused_label_is_no_shipment()
{
	$label = shipment_later_test_parcel(1, '', array('source' => 'carrier', 'created_at' => strtotime('2026-08-01')));
	$lines = array(shipment_later_test_line(1, 0, 0));

	pg_assert_true(!pg_shipment_later_send(array($label), $lines, '2026-08-01', shipment_later_test_now()));
	pg_assert_true(pg_shipment_later_send(array(array('status' => 'in_transit') + $label), $lines, '2026-08-01', shipment_later_test_now()), 'a label the carrier reported on');
}

// The invoice of an order invoiced on shipment: only for the sale's goods.
function test_shipment_later_starts_no_invoice()
{
	$update = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php');
	$read = strpos($update, "\$recipient['sent_later'] = pg_shipment_later_read(\$recipient['id']);");
	$write = strpos($update, 'UPDATE ship_tos SET');

	pg_assert_true(($read !== false) && ($read < $write), 'read before the save writes the address');
	pg_assert_contains("if (empty(\$shipped_recipient['sent_later']) && (!empty(\$shipped_recipient['shipped']) || !empty(\$shipped_recipient['new_tracking_number']))) {\n            \$just_shipped = true;", $update);
	pg_assert_true(strpos($update, '$just_shipped = !empty($order[\'shipped\']);') === false, 'the order\'s own flag counts a later parcel too');
}

// The review request asks about a purchase just made, not a repaired piece.
function test_shipment_later_asks_for_no_review()
{
	$update = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php');

	pg_assert_contains("if (!empty(\$shipped_recipient['shipped']) && (empty(\$shipped_recipient['sent_later']) || pg_review_preorder_after_parcel((int) \$shipped_recipient['id']))) {\n                pg_review_request_start((int) \$order['id']);\n                break;", $update);
	pg_assert_same(1, substr_count($update, 'pg_review_request_start('));
}

function test_shipment_later_names_the_parcels_behind_the_gap()
{
	$first = shipment_later_test_parcel(1, '2024-12-25');
	$second = shipment_later_test_parcel(2, '2025-01-10');
	$repair = shipment_later_test_parcel(7, '2026-12-23');
	$again = shipment_later_test_parcel(8, '2026-12-28');

	pg_assert_same(array(7), pg_shipment_later_ids(array($first, $repair)));
	pg_assert_same(array(7), pg_shipment_later_ids(array($repair, $second, $first)), 'whatever the order of the rows');
	pg_assert_same(array(7, 8), pg_shipment_later_ids(array($first, $second, $repair, $again)), 'a repair in two boxes');
	pg_assert_same(array(), pg_shipment_later_ids(array($first, $second)), 'an order sent in two parts');
	pg_assert_same(array(), pg_shipment_later_ids(array($repair)), 'one parcel');
	pg_assert_same(array(), pg_shipment_later_ids(array(shipment_later_test_parcel(1, ''), $repair)), 'when the first left is not known');
	pg_assert_same(array(), pg_shipment_later_ids(array()));
}

// Its arrival is not the order's: no message, and the old parcels are not
// said to have arrived with it.
function test_shipment_later_arrives_alone()
{
	$shipping = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipping.php');
	$at = strpos($shipping, 'function pg_shipment_delivered(');
	$body = substr($shipping, $at, strpos($shipping, "\nfunction ", $at + 10) - $at);

	pg_assert_contains('$later = (pg_delivery_told($ship_to_id) > 0) ? array() : pg_shipment_later_ids($parcels);', $body);
	pg_assert_contains("(\$later ? \" AND (id IN (\" . implode(',', \$later) . \"))\" : '')", $body);
	pg_assert_contains('$announce = !$later && (', $body);
}

// The old invoice keeps the day its own goods left.
function test_shipment_later_leaves_the_invoices_ship_date()
{
	$update = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php');

	pg_assert_contains("if (!empty(\$recipient['sent_later']) && (!empty(\$recipient['shipped']) || \$parcel_added)) {\n            \$invoice_ship_date = null;", $update);
	pg_assert_true(strpos($update, '$invoice_ship_date = null;') < strpos($update, 'pg_shipment_correction_invoice_follow('), 'before the invoice follows');
}

// The dates a return counts from: those of the sale's own parcels.
function test_shipment_later_sale_keeps_its_dates()
{
	$sold = shipment_later_test_parcel(1, '2024-12-25');
	$repair = shipment_later_test_parcel(2, '2026-12-20');
	$again = shipment_later_test_parcel(3, '2027-06-01');

	pg_assert_same(null, pg_shipment_later_sale(array($sold), '2024-12-28'), 'one parcel');
	pg_assert_same(null, pg_shipment_later_sale(array($sold, shipment_later_test_parcel(2, '2025-01-20')), ''), 'an order sent in two parts');
	pg_assert_same(null, pg_shipment_later_sale(array(), ''));

	pg_assert_same(array('later' => array(2), 'ship_date' => '2024-12-25', 'delivery_date' => '2024-12-28'),
		pg_shipment_later_sale(array($sold, $repair), '2024-12-28'), 'the delivery date is still the sale\'s');
	pg_assert_same(array('later' => array(2), 'ship_date' => '2024-12-25', 'delivery_date' => ''),
		pg_shipment_later_sale(array($sold, $repair), '2026-12-22'), 'saved with the repaired piece');

	// pg_shipment_later_ids() names the newest shipment alone.
	pg_assert_same(array(3), pg_shipment_later_ids(array($sold, $repair, $again)));
	pg_assert_same(array(2, 3), pg_shipment_later_sale(array($sold, $repair, $again), '')['later'], 'repaired twice');
}

// Two boxes of the sale, then the repair: the period runs from the second box.
function test_shipment_later_sale_of_two_boxes()
{
	$sale = pg_shipment_later_sale(array(
		shipment_later_test_parcel(1, '2024-12-01'),
		shipment_later_test_parcel(2, '2024-12-21'),
		shipment_later_test_parcel(3, '2026-12-20'),
	), '0000-00-00');

	pg_assert_same(array('later' => array(3), 'ship_date' => '2024-12-21', 'delivery_date' => ''), $sale);
}
