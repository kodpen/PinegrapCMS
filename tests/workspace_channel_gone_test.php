<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the channels of a person who is gone: a deleted account leaves
 * its channels with a line naming it in words, a disabled account or one
 * taken out of the team stays a member and only the channels it owns pass
 * on with their line, the new owner is told, and the upgrade pass does it
 * once for the channels whose owner was already gone.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// The body of one function of a file under pinegrap/.
function workspace_channel_gone_test_body($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	pg_assert_true($start !== false, $name . '() is in ' . $file);

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// A deleted person is named in words, never as a mention; a direct
// conversation, a talk with an assistant, a mailbox's room and an archived
// channel get no line.
function test_workspace_channel_gone_deleted_line()
{
	$private = array('kind' => 'private', 'archived_at' => 0);

	pg_assert_same('Ada Lovelace left the channel: the account was deleted.', ws_channel_gone_deleted_line($private, 'Ada Lovelace'));
	pg_assert_same('Ada left the channel: the account was deleted.', ws_channel_gone_deleted_line(array('kind' => 'public', 'archived_at' => 0), 'Ada'));
	pg_assert_same('Ada left the discussion: the account was deleted.', ws_channel_gone_deleted_line(array('kind' => 'thread', 'archived_at' => 0), 'Ada'));
	pg_assert_same('@user:3 left the channel: the account was deleted.', ws_channel_gone_deleted_line($private, '<@user:3>'), 'a name is never read as a mention');

	foreach (array('direct', 'assistant', 'mailbox') as $kind) {
		pg_assert_same('', ws_channel_gone_deleted_line(array('kind' => $kind, 'archived_at' => 0), 'Ada'), $kind);
	}

	pg_assert_same('', ws_channel_gone_deleted_line(array('kind' => 'private', 'archived_at' => 1700000000), 'Ada'));
}

// A disabled account or one taken out of the team writes no leave line;
// where it owned the channel, one line says it and who owns it now.
function test_workspace_channel_gone_owner_line()
{
	pg_assert_same('Ada is no longer on the team. <@user:7> is now the owner of this channel.', ws_channel_gone_owner_line(array('kind' => 'private', 'archived_at' => 0), 'Ada', 7));
	pg_assert_same('Ada is no longer on the team. <@user:7> is now the owner of this discussion.', ws_channel_gone_owner_line(array('kind' => 'thread', 'archived_at' => 0), 'Ada', 7));
	pg_assert_same('', ws_channel_gone_owner_line(array('kind' => 'direct', 'archived_at' => 0), 'Ada', 7));
	pg_assert_same('', ws_channel_gone_owner_line(array('kind' => 'private', 'archived_at' => 1700000000), 'Ada', 7));
	pg_assert_same('', ws_channel_gone_owner_line(array('kind' => 'private', 'archived_at' => 0), 'Ada', 0));
}

// What follows a gone owner: the channel passes to the longest member of the
// team; a deleted owner leaving nobody archives a channel other than a
// public one or a discussion; anyone else changes nothing.
function test_workspace_channel_gone_outcome()
{
	$private = array('kind' => 'private', 'owner_user_id' => 4);

	pg_assert_same('owner', ws_channel_gone_outcome($private, 4, 7, 2, true));
	pg_assert_same('owner', ws_channel_gone_outcome($private, 4, 7, 2, false));
	pg_assert_same('archive', ws_channel_gone_outcome($private, 4, 0, 0, true));
	pg_assert_same('', ws_channel_gone_outcome($private, 4, 0, 0, false), 'a disabled owner keeps the channel for their return');
	pg_assert_same('', ws_channel_gone_outcome($private, 4, 0, 1, true), 'members outside the team are left; nothing is archived over them');
	pg_assert_same('', ws_channel_gone_outcome(array('kind' => 'public', 'owner_user_id' => 4), 4, 0, 0, true), 'a public channel keeps its owner as written');
	pg_assert_same('', ws_channel_gone_outcome(array('kind' => 'thread', 'owner_user_id' => 4), 4, 0, 0, true), 'a discussion is concluded instead');
	pg_assert_same('', ws_channel_gone_outcome($private, 9, 7, 2, true), 'not the owner');
}

// A discussion its deleted last person leaves is concluded with a line that
// names nobody.
function test_workspace_channel_gone_discussion_conclude_line()
{
	pg_assert_same('Nobody is left in this discussion, so it was concluded. It is kept until ' . pg_short_time_text(1767225600, 'date') . ', then deleted; its decisions and tasks stay in the channel.', ws_channel_gone_conclude_line(1767225600));
}

// The lines are written with ws_message_system(), ring nobody but the new
// owner, and the new owner is never told what they did themselves.
function test_workspace_channel_gone_writes_lines_and_tells_the_new_owner()
{
	foreach (array('ws_channels_user_deleted', 'ws_channels_user_left_team') as $name) {
		$body = workspace_channel_gone_test_body('includes/workspace/channel_gone.php', $name);

		pg_assert_contains('ws_message_system(', $body, $name);
		pg_assert_contains('ws_channel_gone_tell_owner(', $body, $name);
	}

	$tell = workspace_channel_gone_test_body('includes/workspace/channel_gone.php', 'ws_channel_gone_tell_owner');

	pg_assert_contains("ws_notify(\$next, 'owner'", $tell);
	pg_assert_true(strpos($tell, '$next === (int) $actor_id') < strpos($tell, 'ws_notify('), 'never the actor');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/channel_gone.php');

	pg_assert_same(1, substr_count($source, 'ws_notify('), 'the owner notification is the only one');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_gone.php');", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php'));
}

// Deleting an account takes it out of its channels while its name can still
// be read; saving an account that leaves the team (disabled, or a role
// without the Workspace) and taking somebody out on Team and working hours
// pass on the channels it owns.
function test_workspace_channel_gone_doors()
{
	$delete = workspace_channel_gone_test_body('includes/fn/user_write.php', 'pg_user_delete');
	$out = strpos($delete, 'ws_channels_user_deleted(');

	pg_assert_true($out !== false, 'a deleted account leaves its channels');
	pg_assert_true($out < strpos($delete, 'DELETE FROM user WHERE'), 'before the account row goes');

	$update = workspace_channel_gone_test_body('includes/fn/user_write.php', 'pg_user_update');
	$before = strpos($update, 'pg_user_ws_in_team($user_id)');
	$write = strpos($update, 'mysqli_query(db::$con, $query)');
	$left = strpos($update, 'ws_channels_user_left_team(');

	pg_assert_true(($before !== false) && ($before < $write), 'the team is asked before the save');
	pg_assert_true(($left !== false) && ($left > $write), 'and the channels pass on after it');

	$people = workspace_channel_gone_test_body('includes/workspace/team_settings.php', 'ws_settings_people_write');

	pg_assert_contains('ws_channels_user_left_team(', $people);
	pg_assert_contains('ws_user_in_team_now(', $people);

	foreach (array('edit_user.php', 'delete_users.php', 'includes/api/resources/users.php') as $file) {
		pg_assert_true((bool) preg_match('/pg_user_delete\(\$[a-z_]+, \(int\) \$[a-z]+\[\'id\'\]\)/', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file)), $file . ' names who deletes');
	}
}

// The upgrade pass: a step of the open version that changes no schema and
// may run twice.
function test_workspace_channel_gone_upgrade_step()
{
	$file = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_true((bool) preg_match('/\tupgrade_2026_11_0_ws_channel_owner_gone\(\); +\/\/ 11\.0\.\d+/', $file), 'called from upgrade_to_2026_11_0() with its label');

	$step = workspace_channel_gone_test_body('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_ws_channel_owner_gone');

	pg_assert_contains('ws_channels_owner_gone_pass(', $step);
	pg_assert_false((bool) preg_match('/install_(add|create|drop|modify|change)_/', $step), 'no schema change');

	$pass = workspace_channel_gone_test_body('includes/workspace/channel_gone.php', 'ws_channels_owner_gone_pass');

	pg_assert_contains('DELETE m FROM ws_channel_members m LEFT JOIN user u', $pass, 'memberships of accounts deleted before it go, without a line');
	pg_assert_contains('ws_channel_gone_successor(', $pass);
}
