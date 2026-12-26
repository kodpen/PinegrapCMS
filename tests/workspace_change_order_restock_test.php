<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stock of an order an assistant proposes to cancel
 * (includes/workspace/change_order_restock.php): it starts as the Cancel
 * window's two switches do, and says the same.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');

function test_workspace_change_order_restock_starts_as_the_cancel_window()
{
	$status = array('name' => 'status', 'from' => 'complete', 'to' => 'cancelled');
	$here = array('name' => 'restock', 'from' => null, 'to' => true);
	$sent = array('name' => 'restock_sent', 'from' => null, 'to' => false);
	$offer = array('here' => 2, 'sent' => 1);
	$off = array('name' => 'restock', 'from' => null, 'to' => false);

	pg_assert_same(array($status, $here, $sent), ws_order_restock_filled(array($status), $offer), 'on for what is here, off for what was sent');
	pg_assert_same(array($status, $off, $sent), ws_order_restock_filled(array($status, $off), $offer), 'the answer given stands');
	pg_assert_same(array($status), ws_order_restock_filled(array($status, $here, $sent), array('here' => 0, 'sent' => 0)), 'nothing to put back, nothing to choose');
	pg_assert_same(array($status, $here), ws_order_restock_filled(array($status), array('here' => 2, 'sent' => 0)));

	foreach (pg_order_cancel_stock_switches($offer, false) as $index => $switch) {
		pg_assert_same($switch['on'], array($here, $sent)[$index]['to'], $switch['name']);
	}

	pg_assert_same(array($status), ws_order_restock_unasked(array($status, $here, $sent), array('status' => 'cancelled')), 'a flow that names neither keeps the default of the cancel');
	pg_assert_same(array($status, $off), ws_order_restock_unasked(array($status, $off), array('status' => 'cancelled', 'restock' => false)));
	pg_assert_same(array($off), ws_order_restock_fill(40, array($off)), 'without a cancel it stays for the check to refuse');
}

function test_workspace_change_order_restock_is_handed_to_the_cancel()
{
	pg_assert_same(array('here' => null, 'sent' => false), ws_order_restock_asked(array('status' => 'cancelled')), 'the defaults of the cancel');
	pg_assert_same(array('here' => false, 'sent' => true), ws_order_restock_asked(array('restock' => false, 'restock_sent' => true)));
	pg_assert_contains("\$stock = ws_order_restock_asked(\$values);", pg_test_function_source('ws_change_write_order'));
	pg_assert_contains('ws_order_restock_unasked(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php'));

	// Stock is put back by the cancel's own rule: a cancelled order offers none.
	pg_assert_same(array('here' => 0, 'sent' => 0), ws_order_restock_offer(40, 'cancelled'));
}

function test_workspace_change_order_restock_says_what_happens()
{
	$offer = array('here' => 2, 'sent' => 3);
	$plain = ws_order_restock_words($offer, false, array());

	pg_assert_contains('2 units have not left and go back to the stock.', $plain, 'the words of the window');
	pg_assert_contains('Not put back to the stock, units that were sent: 3.', $plain);
	$turned = ws_order_restock_words($offer, false, array('restock' => false, 'restock_sent' => true));
	pg_assert_contains('Not put back to the stock, units that have not left: 2.', $turned);
	pg_assert_contains('Put back to the stock, units that were sent: 3.', $turned);
	pg_assert_contains('back at the counter', ws_order_restock_words(array('here' => 1, 'sent' => 0), true, array()));
	pg_assert_same('', ws_order_restock_words(array('here' => 0, 'sent' => 0), false, array()));
}
