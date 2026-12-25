<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the panel's service worker is handed when a push wakes it
 * (pg_panel_push_pending() in includes/panel/notifications.php): the bell's
 * rows and the chat's conversations in one list, the newest first, so what
 * woke the device is among the banners however many older rows wait.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');

function _push_pending_order_ids($items)
{
	return array_column($items, 'id');
}

function test_push_pending_chat_message_before_older_bell_rows()
{
	$bell = array(
		array('id' => 3, 'timestamp' => 300),
		array('id' => 2, 'timestamp' => 200),
		array('id' => 1, 'timestamp' => 100),
	);
	$chat = array(array('id' => 'chat-5', 'timestamp' => 400));

	pg_assert_same(array('chat-5', 3, 2, 1), _push_pending_order_ids(pg_panel_push_newest_first($bell, $chat)));
}

function test_push_pending_older_chat_keeps_its_place()
{
	$bell = array(array('id' => 9, 'timestamp' => 900), array('id' => 1, 'timestamp' => 100));
	$chat = array(array('id' => 'chat-5', 'timestamp' => 400));

	pg_assert_same(array(9, 'chat-5', 1), _push_pending_order_ids(pg_panel_push_newest_first($bell, $chat)));
}

function test_push_pending_same_second_keeps_the_order_given()
{
	$bell = array(array('id' => 2, 'timestamp' => 100), array('id' => 1, 'timestamp' => 100));

	pg_assert_same(array(2, 1, 'chat-5'), _push_pending_order_ids(pg_panel_push_newest_first($bell, array(array('id' => 'chat-5', 'timestamp' => 100)))));
	pg_assert_same(array(), pg_panel_push_newest_first(array(), array()));
}

// The conversations are read whatever the bell holds.
function test_push_pending_reads_the_chat_beside_a_full_bell()
{
	$source = pg_test_function_source('pg_panel_push_pending');

	pg_assert_contains('pg_chat_unread_for_push($user[\'id\'], 3)', $source);
	pg_assert_contains('pg_panel_push_newest_first($array, $chat)', $source);
	pg_assert_false(strpos($source, 'pg_chat_unread_for_push($user[\'id\'], 3 - '), 'the chat does not wait for room the bell leaves');
}

// A kind whose device notice is switched off in Site Settings is not drawn
// by the wake-up of something else either; the bell keeps it.
function test_push_pending_leaves_out_what_is_switched_off()
{
	$ops = array('action' => 'ops');
	$overdue = array('action' => 'erp_overdue');

	pg_assert_true(pg_panel_push_switched_off($ops, false, true), 'operations alert, its device notice off');
	pg_assert_false(pg_panel_push_switched_off($ops, true, false));
	pg_assert_true(pg_panel_push_switched_off($overdue, true, false), 'overdue receivables, Device notification off');
	pg_assert_false(pg_panel_push_switched_off($overdue, false, true));

	foreach (array('new_order', 'form_submited', 'workspace', '') as $action) {
		pg_assert_false(pg_panel_push_switched_off(array('action' => $action), false, false), $action);
	}

	pg_assert_contains('pg_panel_push_switched_off($notification, $ops_push, $overdue_push)', pg_test_function_source('pg_panel_push_pending'));
}
