<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order exports of the orders list (order_export.php): the
 * quotation marks of a custom billing or shipping answer are doubled once,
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_export.php');

function test_order_export_custom_fields_escaped_once()
{
	pg_assert_same(array('12"" pizza', "'=1+1", ''), pg_order_export_custom_cells(array('Size', 'Note', 'Colour'), array('Size' => '12" pizza', 'Note' => '=1+1')));
}

// The cells of a recipient the file has no address of are empty too.
function test_order_export_recipient_without_a_row()
{
	pg_assert_same(array_fill(0, 17, ''), pg_order_export_ship_to_cells(array()));
}
