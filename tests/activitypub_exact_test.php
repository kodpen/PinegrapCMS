<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a Fediverse account's address and a note's are compared exactly
 * in the columns that hold one (ap_followers.actor_id, ap_reactions.actor_id,
 * ap_blocks.value, ap_outbox.inbox, comments.remote_actor and remote_id): the
 * host in lower case, the path as it
 * is. The tables are SQLite's, with the collation the baseline gives them
 * (helpers/activitypub_exact_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_moderation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_comments.php');

/** What the helper found, run once. */
function activitypub_exact_test_run()
{
	static $found = null;

	if ($found === null) {
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/activitypub_exact_run.php') . ' 2>&1', $lines);
		$found = json_decode(implode("\n", $lines), true);

		if (!is_array($found)) {
			pg_test_record(false, 'the helper prints JSON', implode("\n", array_slice($lines, 0, 5)));
			$found = array();
		}
	}

	return $found;
}

function activitypub_exact_test_same($expected, $key, $message)
{
	$found = activitypub_exact_test_run();
	pg_assert_same($expected, isset($found[$key]) ? $found[$key] : null, $message);
}

function test_activitypub_exact_followers()
{
	activitypub_exact_test_same(array('bob', 'Bob', 'jose', 'josé'), 'followers', 'a row for each account, one for a host in capitals');
	activitypub_exact_test_same(array('bob', 'josé'), 'followers_left', 'an Undo removes its own follow');
	activitypub_exact_test_same(array('josé'), 'followers_unblocked', 'a block removes its own follower');
}

function test_activitypub_exact_reactions()
{
	activitypub_exact_test_same(array('bob', 'Bob', 'jose', 'josé'), 'reactions', 'a like of each account');
	activitypub_exact_test_same(array('bob', 'josé'), 'reactions_left', 'an Undo removes its own like');
	activitypub_exact_test_same(array('josé'), 'reactions_unblocked', 'a block removes its own likes');
}

function test_activitypub_exact_blocks()
{
	activitypub_exact_test_same(array('bob', 'Bob', 'jose'), 'blocks', 'each is blocked by itself');
	activitypub_exact_test_same(array(array(true, true), array(true, true), array(true, false), array(true, true)), 'blocked', 'the answer says whether a row was written');
	activitypub_exact_test_same(array(true, false), 'refused', 'a host in capitals is the blocked account, an accent another one');
}

function test_activitypub_exact_outbox()
{
	activitypub_exact_test_same(array('bob/inbox', 'Bob/inbox', 'jose/inbox', 'josé/inbox'), 'outbox', 'one answer waits for each inbox');
	activitypub_exact_test_same(array('josé/inbox'), 'outbox_unblocked', 'a block drops the deliveries of its own inbox');
}

function test_activitypub_exact_comment_edit()
{
	activitypub_exact_test_same(array('bob first', 'Bob first', 'jose first', 'josé first'), 'edit_of_another', 'an edit changes no other account\'s comment');
	activitypub_exact_test_same(array('bob first', 'Bob changed', 'jose changed', 'josé first'), 'edit', 'an edit changes its own, the host in capitals or not');
}

function test_activitypub_exact_comment_delete()
{
	activitypub_exact_test_same(4, 'delete_of_another', 'a Delete removes no other account\'s comment');
	activitypub_exact_test_same(array('bob first', 'josé first'), 'delete', 'a Delete removes its own');
}

function test_activitypub_exact_comment_block()
{
	activitypub_exact_test_same(array('bob first', 'josé first'), 'block', 'a block removes the comments of its own account');
}

function test_activitypub_exact_comment_export_and_erasure()
{
	activitypub_exact_test_same(array('https://a.test/u/josé'), 'export', 'the export names the account\'s own comments');
	activitypub_exact_test_same(array('Bob first', 'jose first'), 'erasure', 'the erasure removes the same ones');
	activitypub_exact_test_same(array('Bob first'), 'actor_gone', 'a Delete of the account removes its own');
}

function test_activitypub_exact_address()
{
	pg_assert_same('https://a.test:8443/U/José?Q=A#K', pg_ap_address('HTTPS://A.Test:8443/U/José?Q=A#K'));
	pg_assert_same('https://a.test?Q=A', pg_ap_address('https://A.Test?Q=A'));
	pg_assert_same('Bob@A.Test', pg_ap_address('Bob@A.Test'), 'no web address');
	pg_assert_same('', pg_ap_address(null));
	pg_assert_same(array('https://a.test/Inbox', 'https://a.test/inbox'), pg_ap_delivery_inboxes(array(array('inbox' => 'https://A.test/Inbox'), array('inbox' => 'https://a.test/Inbox'), array('inbox' => 'https://a.test/inbox'))));
	pg_assert_same('https://a.test/U/Bob', pg_ap_block_normalize('actor', 'https://A.TEST/U/Bob#key'));
	pg_assert_same('https://a.test/U/Bob', pg_privacy_normalize_actor('https://A.TEST/U/Bob'));
}

function test_activitypub_exact_every_column_is_exact()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/exact_columns.php');

	$list = pg_exact_columns();
	$step = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	foreach (array('ap_followers' => 'actor_id', 'ap_reactions' => 'actor_id', 'ap_blocks' => 'value', 'ap_outbox' => 'inbox') as $table => $column) {
		pg_assert_same('utf8mb4_bin', isset($list[$table][$column]) ? $list[$table][$column] : '', $table);
		pg_assert_same(1, preg_match('/CREATE TABLE ' . $table . ' \([^;]*?\n\s*' . $column . '\s+VARCHAR\(255\) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL/', $step), $table . ' is created so');
	}

	pg_assert_same(array('remote_actor' => 'utf8mb4_bin', 'remote_id' => 'utf8mb4_bin'), isset($list['comments']) ? $list['comments'] : null);
	pg_assert_same(1, preg_match("/'remote_actor' => \"VARCHAR\(255\) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin [^\n]*\n\s*'remote_id'    => \"VARCHAR\(255\) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin /", $step), 'comments gets them so');
}

// Only the comment leads to its bell rows and its likes, so it goes last.
function test_comment_goes_after_what_hangs_on_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_moderation.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_delete.php');

	foreach (array('pg_ap_remove_comments', 'pg_comment_delete') as $function) {
		$source = pg_test_function_source($function);
		$delete = strpos($source, 'DELETE FROM comments');
		pg_assert_true(($delete !== false) && (strpos($source, 'pg_notification_delete_for_record(') < $delete) && (strpos($source, 'pg_comment_likes_forget_ids(') < $delete), $function);
	}
}
