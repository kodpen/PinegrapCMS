<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the guest's parcel lookup says of an order that was shipped
 * without a tracking number, or in part (pg_shipment_lookup_words()): it
 * follows the words of the Shipping pill, and an order nothing of which went
 * keeps its sentence.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php';

// The lookup's words for an order's addresses, ship_to id => array(units
// ordered, units marked as shipped, tracking numbers), through the pill.
function shipment_lookup_untracked_words(array $addresses, $status = 'complete')
{
	$lines = array();
	$parcels = array();
	$numbered = array();

	foreach ($addresses as $ship_to_id => $address) {
		list($ordered, $shipped, $numbers) = $address;
		$lines[$ship_to_id] = array('lines' => array(array('quantity' => $ordered, 'shipped_quantity' => $shipped, 'show_shipped_quantity' => $shipped ? 1 : 0)),
			'parcels' => array_fill(0, count($numbers), 'shipped'));

		foreach ($numbers as $number) {
			$numbered[$ship_to_id] = $ship_to_id;
			$parcels[] = array('number' => $number, 'carrier_name' => 'UPS', 'url' => '', 'status' => 'created', 'shipped_at' => 1798000000, 'delivered_at' => 0);
		}
	}

	$states = pg_order_view_states(array('status' => $status), $lines, '')['states'];

	return array('words' => pg_shipment_lookup_words($states, array_values($numbered), $status), 'parcels' => $parcels);
}

function test_shipment_lookup_shipped_without_a_number()
{
	$sent = shipment_lookup_untracked_words(array(7 => array(1, 1, array())));

	pg_assert_same(array(lang('This order has been shipped without a tracking number.')), $sent['words']);

	$html = pg_shipment_lookup_result_html($sent['parcels'], $sent['words']);

	pg_assert_true(strpos($html, h(lang('This order has been shipped without a tracking number.'))) !== false);
	pg_assert_true(strpos($html, h(lang('No parcel has been shipped for this order yet.'))) === false, 'it does not deny what the shop has sent');
}

function test_shipment_lookup_partly_sent()
{
	$part = lang('Part of this order has been shipped without a tracking number.');
	$rest = lang('The rest of this order has not been shipped yet.');

	pg_assert_same(array($part, $rest), shipment_lookup_untracked_words(array(7 => array(3, 1, array())))['words'], 'one of three units went');
	pg_assert_same(array($part, $rest), shipment_lookup_untracked_words(array(7 => array(1, 1, array()), 8 => array(1, 0, array())))['words'], 'one of two addresses went');
	pg_assert_same(array($rest), shipment_lookup_untracked_words(array(7 => array(3, 1, array('T1'))))['words'], 'the parcel in the list is the part that went');
	pg_assert_same(array($part), shipment_lookup_untracked_words(array(7 => array(3, 1, array())), 'cancelled')['words'], 'nothing more is promised of a cancelled order');
}

// One address with a numbered parcel, the other sent without a number.
function test_shipment_lookup_numbered_beside_unnumbered()
{
	$both = shipment_lookup_untracked_words(array(7 => array(1, 1, array('T1')), 8 => array(1, 1, array())));
	$part = lang('Part of this order has been shipped without a tracking number.');

	pg_assert_same(array($part), $both['words']);

	$html = pg_shipment_lookup_result_html($both['parcels'], $both['words']);

	pg_assert_true(strpos($html, 'T1') !== false, 'the numbered parcel is listed');
	pg_assert_true(strpos($html, h($part)) !== false, 'and the other one is told');
}

function test_shipment_lookup_nothing_to_add()
{
	pg_assert_same(array(), shipment_lookup_untracked_words(array(7 => array(2, 2, array('T1'))))['words'], 'the list says it all');
	pg_assert_same(array(), pg_shipment_lookup_words(array('shipping' => 'none', 'addresses' => array(7 => 'none')), array(7), 'complete'), 'a label bought, still in the shop');

	$none = array(lang('No parcel has been shipped for this order yet.'));

	pg_assert_same($none, shipment_lookup_untracked_words(array(7 => array(2, 0, array())))['words']);
	pg_assert_same($none, shipment_lookup_untracked_words(array(7 => array(2, 0, array())), 'cancelled')['words']);
	pg_assert_same($none, pg_shipment_lookup_words(array(), array(), 'complete'), 'nothing for an address: a download');
}
