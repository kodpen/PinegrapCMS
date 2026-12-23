<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the carrier of an order sent to several addresses: which
 * recipient's shipping method it is read from, and that the invoice screen's
 * hint names that same method.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');

function _erp_carrier_hint_row($ship_date, $method_id, $name)
{
	return array('ship_date' => $ship_date, 'shipping_method_id' => $method_id, 'name' => $name, 'carrier_title' => '', 'carrier_vkn' => '');
}

// The carrier is read from the address that left first, whichever recipient
// it is; before anything has left, from the first one with a method.
function test_erp_order_shipment_pick()
{
	$rows = array(
		_erp_carrier_hint_row('2026-12-24', 1, 'Ground'),
		_erp_carrier_hint_row('2026-12-20', 2, 'Overnight'),
		_erp_carrier_hint_row('2026-12-21', 3, 'Post'),
	);

	$pick = erp_order_shipment_pick($rows, '2026-12-23');
	pg_assert_same('2026-12-20', $pick['shipped']['ship_date']);
	pg_assert_same(2, $pick['carrier']['shipping_method_id']);

	$pick = erp_order_shipment_pick($rows, '2026-12-01');
	pg_assert_same(null, $pick['shipped'], 'a day still to come is no shipment');
	pg_assert_same(1, $pick['carrier']['shipping_method_id']);

	pg_assert_same(array('shipped' => null, 'carrier' => null), erp_order_shipment_pick(array(), '2026-12-23'));
}

// The invoice screen's hint names the method the carrier is read from, not
// the first recipient's.
function test_erp_invoice_carrier_hint_reads_the_carriers_method()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');
	$from = strpos($source, '$edoc_fix_method = ');
	$body = substr($source, $from, strpos($source, '$edoc_fix_method_note', $from) - $from);

	pg_assert_contains('erp_order_shipment_recipients(', $body);
	pg_assert_contains('erp_order_shipment_pick(', $body);
}
