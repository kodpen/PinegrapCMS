<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what opening a channel reads (includes/workspace/channels.php):
 * every unread notification line of the reader in that channel up to the
 * message read, whatever its kind, for a member or not.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The reader's unread lines of the channel, the message bound as a bare
// integer, every kind but a call's.
function test_workspace_channel_notices_condition_binds_reader_channel_and_message()
{
	$where = ws_channel_notices_condition(7, 12, 157);

	pg_assert_same("user_id = 12 AND channel_id = 7 AND read_at = 0 AND kind <> 'call' AND (message_id = 0 OR message_id <= 157)", $where);
	pg_assert_same(1, substr_count($where, 'kind'), 'every kind of line is read but a call\'s');
	pg_assert_false(strpos(str_replace("'call'", '', $where), "'") !== false, 'ids are bare integers: MySQL 8 compares a quoted id as text');
}

function test_workspace_channel_notices_condition_casts_to_integers()
{
	pg_assert_same("user_id = 3 AND channel_id = 9 AND read_at = 0 AND kind <> 'call' AND (message_id = 0 OR message_id <= 1)", ws_channel_notices_condition('9x', '3', "1' OR 1=1"));
	pg_assert_same("user_id = 3 AND channel_id = 9 AND read_at = 0 AND kind <> 'call' AND (message_id = 0 OR message_id <= 0)", ws_channel_notices_condition(9, 3, -5), 'a negative bound reads only the lines with no message');
}

// No channel or no reader writes nothing.
function test_workspace_channel_notices_condition_refuses_no_channel()
{
	pg_assert_same('', ws_channel_notices_condition(0, 12, 157));
	pg_assert_same('', ws_channel_notices_condition(7, 0, 157));
}

// The channel's read mark reads its lines through the one condition, before
// it gives up on an empty channel.
function test_workspace_channel_mark_read_reads_the_notices()
{
	$source = pg_test_function_source('ws_channel_mark_read');

	pg_assert_contains('ws_channel_notices_read($channel_id, $user_id, $message_id)', $source);
	pg_assert_false(strpos($source, "kind IN (") !== false, 'no kind list of its own');
	pg_assert_true(strpos($source, 'ws_channel_notices_read(') < strpos($source, 'return;'), 'an empty channel still reads its lines');

	$notices = pg_test_function_source('ws_channel_notices_read');

	pg_assert_contains('ws_channel_notices_condition($channel_id, $user_id, $message_id, $group)', $notices);
	pg_assert_contains('ws_bell_sync_read($user_id)', $notices);
}

// A reader who is no member reads the lines alone: the channel's page and
// the sync that reads.
function test_workspace_channel_opening_reads_for_a_non_member()
{
	$actions = pg_test_function_source('ws_handle_action');

	pg_assert_same(3, substr_count($actions, 'ws_channel_notices_read('), 'the page, the sync with read and the page after');
}
