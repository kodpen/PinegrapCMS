<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a guest's room (includes/workspace/guests.php): the message a
 * line answers is quoted to the guest only from the room's current
 * conversation.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Function definitions only: nothing in this file runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');

/**
 * A quoted message row in room 7 after floor 100.
 */
function ws_guest_rooms_test_quote($fields = array())
{
	return $fields + array('id' => 150, 'channel_id' => 7, 'deleted_at' => 0, 'sender_kind' => 'user', 'sender_id' => 3, 'kind' => 'message');
}

function test_ws_guest_quote_reached_reads_a_line_of_the_current_conversation()
{
	pg_assert_same(true, ws_guest_quote_reached(ws_guest_rooms_test_quote(), 7, 100, array()));
	pg_assert_same(true, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('sender_kind' => 'guest', 'sender_id' => 2)), 7, 100, array()));
	pg_assert_same(true, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('sender_kind' => 'app', 'sender_id' => 9, 'kind' => 'note')), 7, 100, array(9)));
}

function test_ws_guest_quote_reached_refuses_a_message_before_the_clear()
{
	// A guest answers an id of the earlier conversation: its words are the team's.
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('id' => 100)), 7, 100, array()));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('id' => 40)), 7, 100, array()));
}

function test_ws_guest_quote_reached_refuses_what_the_page_does_not_list()
{
	pg_assert_same(false, ws_guest_quote_reached(null, 7, 100, array()));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('channel_id' => 8)), 7, 100, array()));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('deleted_at' => 5)), 7, 100, array()));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('kind' => 'task')), 7, 100, array()));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('sender_kind' => 'app', 'sender_id' => 4)), 7, 100, array(9)));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('sender_kind' => 'system', 'kind' => 'system')), 7, 100, array()));
}
