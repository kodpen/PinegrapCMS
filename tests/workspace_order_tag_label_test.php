<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests - what an order's tag is called: its number, or "Open cart" for an
 * order nobody placed, which has none (ws_order_ref_label() in
 * includes/workspace/refs.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

function test_workspace_order_tag_label()
{
	pg_assert_same(lang('Order') . ' #1729', ws_order_ref_label(array('id' => '16', 'order_number' => '1729', 'status' => 'cancelled')));

	foreach (array(null, '', '0') as $none) {
		pg_assert_same(lang('Open cart'), ws_order_ref_label(array('id' => '16', 'order_number' => $none, 'status' => 'incomplete')));
	}

	pg_assert_same(lang('Order'), ws_order_ref_label(array('id' => '16', 'order_number' => null, 'status' => 'complete')), 'an old order kept without one');
	pg_assert_same(false, strpos(ws_order_ref_label(array('id' => '16', 'order_number' => null, 'status' => 'incomplete')), '#'), 'the id is never shown as a number');
}
