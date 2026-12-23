<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Deleting an account closes the doors that name it by its id and are
 * opened without signing in: its application keys, its calendar address and
 * its browsers' notifications. MySQL 5.7 hands the highest id out again after
 * a restart, and they would open the new account.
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

	pg_assert_true(strpos($delete, 'pg_user_doors_close_queries($user_id)') !== false, 'asked by the deletion');
}

// A key without an owner is the same as one whose owner is gone: refused, and
// shown as "Owner unavailable".
function test_a_key_without_an_owner_is_refused()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');

	pg_assert_same(null, api_load_owner(0));
}
