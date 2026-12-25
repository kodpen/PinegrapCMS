<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a Fediverse account's address is compared exactly in the four
 * columns that hold one (ap_followers.actor_id, ap_reactions.actor_id,
 * ap_blocks.value, ap_outbox.inbox): the host in lower case, the path as it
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
}

// The comment column keeps the address as the sender wrote it, so what is
// read from it is folded before a follower is looked up.
function test_activitypub_exact_comments_look_a_follower_up_folded()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_comments.php');

	pg_assert_same(2, substr_count($source, 'FROM ap_followers WHERE actor_id = ?", array(pg_ap_address('));
	pg_assert_same(2, substr_count($source, 'FROM ap_followers WHERE actor_id = ?'));
}
