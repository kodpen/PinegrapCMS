<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the unread counts of the Workspace and the messages a person
 * deleted for themselves ("Delete for me", ws_message_hides): every count of
 * a person's unread messages leaves those out, as every view of the
 * conversation does (ws_message_payloads()). Before, a message marked unread
 * and then deleted for oneself kept a channel's, a discussion's or a direct
 * message's count, and the Workspace row's, that opening it never cleared.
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
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_unread_hidden_condition_names_the_person_and_the_message()
{
	pg_assert_same(" AND NOT EXISTS (SELECT 1 FROM ws_message_hides hd WHERE hd.message_id = msg.id AND hd.user_id = '7')",
		ws_unread_hidden_condition(true, 7, 'msg'), 'with an alias');
	pg_assert_same(" AND NOT EXISTS (SELECT 1 FROM ws_message_hides hd WHERE hd.message_id = ws_messages.id AND hd.user_id = '12')",
		ws_unread_hidden_condition(true, '12', ''), 'without an alias the table is named');
}

function test_workspace_unread_hidden_condition_is_empty_without_the_table_or_a_person()
{
	pg_assert_same('', ws_unread_hidden_condition(false, 7, 'msg'), 'before the table exists');
	pg_assert_same('', ws_unread_hidden_condition(true, 0, 'msg'), 'without a person');
}

// Each count of unread messages, read from its source: the condition sits
// beside the file group's, in the query that counts.
function test_workspace_unread_counts_leave_out_hidden_messages()
{
	$counts = array(
		'ws_channels_for'        => "ws_unread_hidden_sql(\$me, 'msg')",
		'ws_directs_for'         => "ws_unread_hidden_sql(\$me, 'msg')",
		'ws_direct_unread_count' => "ws_unread_hidden_sql(\$user_id, 'msg')",
		'ws_threads_unread'      => 'ws_unread_hidden_sql($user_id)',
		'ws_thread_present'      => "ws_unread_hidden_sql(\$viewer['id'])",
		'ws_channel_new_since'   => 'ws_unread_hidden_sql((int) $user_id)',
	);

	foreach ($counts as $function => $call) {
		// A discussion's counts are read with those of the others in its list.
		$source = pg_test_function_source(($function === 'ws_thread_present') ? 'ws_threads_counts' : $function);

		pg_assert_contains($call, $source, $function);
	}
}

// A direct message whose other person's account was deleted leaves the list
// (ws_directs_for() reads the other member and their account); the Workspace
// row's count left it in, so the row promised lines no list held.
function test_workspace_direct_unread_count_only_counts_listed_talks()
{
	pg_assert_same(" AND EXISTS (SELECT 1 FROM ws_channel_members o INNER JOIN user ou ON ou.user_id = o.user_id
            WHERE o.channel_id = c.id AND o.user_id <> '7')", ws_direct_listed_sql('c', 7), 'the condition');
	pg_assert_contains("ws_direct_listed_sql('c', \$user_id)", pg_test_function_source('ws_direct_unread_count'), 'the Workspace row\'s count');

	$directs = pg_test_function_source('ws_directs_for');
	pg_assert_contains("INNER JOIN ws_channel_members o ON o.channel_id = c.id AND o.user_id <> '\" . \$me . \"'", $directs, 'the list reads the other member');
	pg_assert_contains('if (!isset($people[$other]))', $directs, 'the list leaves out a person whose account is gone');
}
