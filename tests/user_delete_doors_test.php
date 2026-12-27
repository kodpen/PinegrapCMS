<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Deleting an account closes the doors that name it by its id and are
 * opened without signing in: its application keys, its calendar address and
 * its browsers' notifications.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

function test_a_deleted_account_leaves_no_door_open()
{
	$queries = implode("\n", pg_user_doors_close_queries(7));

	pg_assert_contains("UPDATE api_apps SET owner_user_id = 0 WHERE owner_user_id = '7'", $queries, 'its keys have no owner');
	pg_assert_contains("DELETE FROM ws_calendar_feeds WHERE user_id = '7'", $queries, 'its calendar address');
	pg_assert_contains("DELETE FROM push_subscriptions WHERE user_id = '7'", $queries, 'its browsers');
	pg_assert_contains("DELETE FROM push_queue WHERE user_id = '7'", $queries, 'what waits for them');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
	$delete = substr($source, strpos($source, 'function pg_user_delete('));

	pg_assert_true(strpos($delete, 'pg_user_doors_close($user_id)') !== false, 'asked by the deletion');
}

// What only the account had in the Workspace goes with it: by its own number,
// a share given to it by its target. What names it as the maker of something
// others use stays.
function test_a_deleted_account_takes_its_own_workspace_rows()
{
	$queries = pg_user_doors_close_queries('7 OR 1=1');

	foreach (array('ws_profiles', 'ws_inbox', 'ws_mail_reads', 'ws_mail_reminders', 'ws_message_hides', 'ws_assistant_memory_choices', 'ws_canvas_consents', 'ws_channel_memory', 'ws_department_members', 'ws_holiday_feeds', 'ws_time_rates') as $table) {
		pg_assert_same("DELETE FROM " . $table . " WHERE user_id = '7'", $queries[$table] ?? '', $table);
	}

	// A channel's record has no user_id; a site whose memory has no such
	// column yet runs no query.
	pg_assert_contains("array('ws_holiday_feeds', 'ws_channel_memory'), true) || pg_schema_has(\$table, 'user_id')", pg_test_function_source('pg_user_doors_close'));

	foreach (array('ws_flow_shares', 'ws_wtable_shares') as $table) {
		pg_assert_same("DELETE FROM " . $table . " WHERE target_type = 'user' AND target_id = '7'", $queries[$table] ?? '', $table . ': never a channel with the same number');
	}

	pg_assert_false(isset($queries['ws_roadmap_templates']), 'the team starts roadmaps from it');

	// Leaving reads the profile and can write an inbox line, so they go after.
	foreach (array('pg_user_delete', '_pg_privacy_erase_apply_user') as $function) {
		$code = pg_test_function_source($function);
		pg_assert_true(strpos($code, 'ws_channels_user_deleted(') < strpos($code, 'pg_user_doors_close('), $function);
	}

	pg_assert_contains('(int) $user_id <= 0', pg_test_function_source('pg_user_doors_close'), 'a row with 0 is the site\'s');
}

// The question before the deletion counts the notes the deletion takes.
function test_a_deleted_account_takes_its_own_notes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');

	pg_assert_contains('pg_privacy_own_notes_erase(array($user_id), true)', pg_test_function_source('pg_user_delete'), 'for good');
	pg_assert_contains('pg_privacy_own_notes_where(array($id)', pg_test_function_source('pg_user_left_behind_queries'), 'one condition');
	pg_assert_same('Notes nobody else can open are deleted for good: 2.', pg_user_left_behind_text(array('notes' => 2)));
	pg_assert_same('What is left behind: open tasks given to the account: 1. Notes nobody else can open are deleted for good: 2.', pg_user_left_behind_text(array('notes' => 2, 'tasks' => 1)));
	pg_assert_contains('pg_user_own_notes_count($ids)', pg_test_function_source('pg_user_delete_selected_question'), 'Delete Selected says it before the delete too');
}

// A key without an owner is the same as one whose owner is gone: refused, and
// shown as "Owner unavailable".
function test_a_key_without_an_owner_is_refused()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');

	pg_assert_same(null, api_load_owner(0));
}
