<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order exports of the orders list
 * (view_orders.php). Its loops that double the quotation marks of an order's
 * and a recipient's values ran over the custom billing and shipping form
 * answers too, which csv_cell() doubles again when it prints them: an answer
 * `12" pizza` came out as `12"" pizza`. The answers are left to csv_cell(),
 * and an order or recipient without one of the exported fields prints an
 * empty cell instead of an "Undefined array key" warning inside the file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_export_custom_fields_escaped_once()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');

	pg_assert_contains("if (!in_array(\$key, array('order_items', 'ship_tos', 'custom_fields'), true)) {", $source, 'order loop leaves the custom billing answers to csv_cell()');
	pg_assert_contains("if (!in_array(\$key, array('order_items', 'shipping_tracking_numbers', 'custom_fields'), true)) {", $source, 'recipient loop leaves the custom shipping answers to csv_cell()');
	pg_assert_contains("csv_cell(\$order['custom_fields'][\$custom_billing_field_name] ?? '')", $source, 'a missing billing answer prints an empty cell');
	pg_assert_contains("csv_cell(\$ship_to['custom_fields'][\$custom_field_name] ?? '')", $source, 'a missing shipping answer prints an empty cell');

	// The export in several files collects its rows the same way.
	pg_assert_contains("csv_cell(\$custom_billing_form_data[\$order['id']][\$custom_billing_field_name] ?? '')", $source, 'several files: a missing billing answer');
	pg_assert_contains("csv_cell(\$ship_tos[\$row['id']][\$custom_field_name] ?? '')", $source, 'several files: a missing shipping answer');
}
