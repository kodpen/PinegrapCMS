<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an account leaves behind in the Workspace: an owner who
 * leaves a channel hands it to a member of the team before anybody else, a
 * deleted account keeps no access on a channel group, and the bar of a
 * discussion it was in is drawn again on open screens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The body of one function of a file under pinegrap/.
function workspace_channel_gone_accounts_test_body($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	pg_assert_true($start !== false, $name . '() is in ' . $file);

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// A disabled account stays a member, so the longest member may be one: the
// team is asked first, and any member only when nobody of the team is left.
function test_workspace_channel_leave_next_owner_is_in_the_team_first()
{
	$leave = workspace_channel_gone_accounts_test_body('includes/workspace/channels.php', 'ws_channel_leave');
	$team = strpos($leave, 'ws_channel_gone_successor($channel[\'id\'], $user_id)');
	$none = strpos($leave, 'if ($next <= 0) {');
	$any = strpos($leave, 'SELECT user_id FROM ws_channel_members');
	$outcome = strpos($leave, 'ws_channel_leave_outcome(');

	pg_assert_true($team !== false, 'the member of the team in it longest is asked for');
	pg_assert_true(($none !== false) && ($team < $none) && ($none < $any), 'any member only with nobody of the team');
	pg_assert_true($any < $outcome, 'before it is decided whether the channel is archived');

	pg_assert_contains('ws_team_condition()', workspace_channel_gone_accounts_test_body('includes/workspace/channel_gone.php', 'ws_channel_gone_successor'));
}

// The access goes with the account, also when it was in no channel; the
// upgrade pass takes away what accounts deleted before left.
function test_workspace_channel_gone_group_access_goes()
{
	$deleted = workspace_channel_gone_accounts_test_body('includes/workspace/channel_gone.php', 'ws_channels_user_deleted');
	$access = strpos($deleted, "DELETE FROM ws_channel_group_access WHERE user_id = '\" . \$user_id . \"'");

	pg_assert_true($access !== false, 'the access rows of the account go');
	pg_assert_true($access < strpos($deleted, 'foreach ($channels as $channel)'), 'whatever channels it was in');
	pg_assert_contains("pg_schema_has('ws_channel_group_access')", $deleted);

	$pass = workspace_channel_gone_accounts_test_body('includes/workspace/channel_gone.php', 'ws_channels_owner_gone_pass');

	pg_assert_contains('DELETE a FROM ws_channel_group_access a LEFT JOIN user u ON u.user_id = a.user_id WHERE u.user_id IS NULL', $pass);
	pg_assert_contains("pg_schema_has('ws_channel_group_access')", $pass);
}

// Both ways an account goes, a deletion and an erasure of personal data,
// take it out through the same function.
function test_workspace_channel_gone_both_doors()
{
	pg_assert_contains('ws_channels_user_deleted(', workspace_channel_gone_accounts_test_body('includes/fn/user_write.php', 'pg_user_delete'));
	pg_assert_contains('ws_channels_user_deleted(', workspace_channel_gone_accounts_test_body('includes/fn/privacy.php', '_pg_privacy_erase_apply_user'));
}

// The discussed message is touched once the account is out of the
// discussion, so an open screen counts its people again.
function test_workspace_channel_gone_discussion_bar_is_drawn_again()
{
	$deleted = workspace_channel_gone_accounts_test_body('includes/workspace/channel_gone.php', 'ws_channels_user_deleted');
	$touch = strpos($deleted, 'ws_message_touch((int) $thread[\'message_id\'])');

	pg_assert_true($touch !== false, 'the discussed message is touched');
	pg_assert_true(strpos($deleted, 'DELETE FROM ws_channel_members') < $touch, 'after the membership went');
}
