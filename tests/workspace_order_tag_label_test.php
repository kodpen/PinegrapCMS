<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests - what an order's tag is called: its number; for an order nobody
 * placed View Order's own title, or "Open cart" while it holds no line
 * (ws_order_ref_label() in includes/workspace/refs.php), and the other places
 * that name such an order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');

function test_workspace_order_tag_label()
{
	pg_assert_same(lang('Order') . ' #1729', ws_order_ref_label(array('id' => '16', 'order_number' => '1729', 'status' => 'cancelled')));

	foreach (array(null, '', '0') as $none) {
		$cart = array('id' => '969', 'order_number' => $none, 'status' => 'incomplete');

		pg_assert_same('Incomplete #969', ws_order_ref_label($cart + array('cart_kept' => '1')), 'a cart with a line, told apart from the next one');
		pg_assert_same(pg_order_view_head_title('', 969), ws_order_ref_label($cart + array('cart_kept' => '1')), 'as View Order names it');
		pg_assert_same(lang('Open cart'), ws_order_ref_label($cart + array('cart_kept' => '0')), 'nobody put anything in it');
	}

	pg_assert_same(lang('Order'), ws_order_ref_label(array('id' => '16', 'order_number' => null, 'status' => 'complete', 'cart_kept' => '1')), 'an old order kept without one');
}

// A card, the quick edit and a scheduled action name the record by its
// columns: an order without a number had no name there.
function test_workspace_order_without_a_number_named_on_a_card()
{
	pg_assert_same('1729', ws_change_record_name('order', array('id' => '16', 'order_number' => '1729', 'status' => 'complete')));
	pg_assert_same('Incomplete #969', ws_change_record_name('order', array('id' => '969', 'order_number' => '', 'status' => 'incomplete', 'cart_kept' => '1')));
	pg_assert_same('', ws_change_record_name('order', array('status' => 'incomplete')), 'the values of a change alone name nothing');
	pg_assert_same('', ws_change_record_name('contact', array('id' => '969', 'status' => 'incomplete')), 'orders alone');
}

function test_panel_search_order_without_a_number()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');

	pg_assert_same('#1729', pg_panel_search_order_title('1729', 16));
	pg_assert_same('Incomplete #969', pg_panel_search_order_title('', 969));
	pg_assert_same('Incomplete #969', pg_panel_search_order_title(null, '969'));
}
