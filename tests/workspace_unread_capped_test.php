<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the capped unread counts of the main menu's Workspace list:
 * ws_unread_capped_sql() (includes/workspace/channels.php) builds one
 * derived table per channel that stops at the cap, walked from the reader's
 * last read message, and ws_side_payload() asks for WS_SIDE_UNREAD_CAP,
 * which the list shows as "99+".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_workspace_unread_capped_one_channel()
{
	$sql = ws_unread_capped_sql(array(7 => 120), "msg.deleted_at = 0", 100);

	pg_assert_same(array("SELECT 7 AS channel_id, COUNT(*) AS unread FROM (SELECT 1 FROM ws_messages msg WHERE msg.channel_id = 7 AND msg.id > 120 AND msg.deleted_at = 0 LIMIT 100) AS capped"), $sql, 'one channel, one statement with its cap');
}

function test_workspace_unread_capped_union_and_chunks()
{
	$last_read = array();

	for ($id = 1; $id <= WS_UNREAD_CAPPED_CHUNK + 3; $id++) {
		$last_read[$id] = 0;
	}

	$sql = ws_unread_capped_sql($last_read, '', 5);

	pg_assert_same(2, count($sql), 'channels past a chunk go to a second statement');
	pg_assert_same(WS_UNREAD_CAPPED_CHUNK, substr_count($sql[0], ' AS capped'), 'a full chunk in the first');
	pg_assert_same(WS_UNREAD_CAPPED_CHUNK - 1, substr_count($sql[0], 'UNION ALL'), 'joined with UNION ALL');
	pg_assert_same(3, substr_count($sql[1], ' AS capped'), 'the rest in the second');
	pg_assert_false(strpos($sql[0], ' AND  LIMIT') !== false || strpos($sql[0], 'AND LIMIT') !== false, 'no dangling AND without conditions');
	pg_assert_contains('msg.id > 0 LIMIT 5)', $sql[1], 'no conditions: the id bound then the cap');
}

function test_workspace_unread_capped_bounds()
{
	pg_assert_same(array(), ws_unread_capped_sql(array(), 'x = 1', 100), 'no channel, no statement');
	pg_assert_same(array(), ws_unread_capped_sql(array(0 => 5, -3 => 1), 'x = 1', 100), 'no channel id, no statement');

	$sql = ws_unread_capped_sql(array('9' => '-4'), 'x = 1', 0);

	pg_assert_contains('msg.channel_id = 9 AND msg.id > 0 AND x = 1 LIMIT 1)', $sql[0], 'ids cast, a negative read mark read as 0, the cap at least 1');
}

function test_workspace_unread_capped_side_list_asks_for_the_cap()
{
	pg_assert_true(WS_SIDE_UNREAD_CAP > 99, 'the cap is above the 99 the list shows in full');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/nav.php');

	pg_assert_contains('ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP)', $source, 'ws_side_payload() counts with the cap');

	// Every badge of the list stops at "99+".
	$side = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');

	pg_assert_true(substr_count($side, "> 99) ? '99+'") >= 4, 'the list draws counts over 99 as 99+');
}
