<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the groups of Workspace channels (includes/workspace/groups.php)
 * that need no database: the order of a level once a group on it is taken
 * away, and how the line in a channel names the groups that brought people
 * in.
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

/**
 * Group rows as ws_groups_all() reads them: by parent, sort, name, id.
 */
function workspace_channel_groups_test_rows()
{
	$rows = array(
		array('id' => 1, 'parent_id' => 0, 'name' => 'Alpha', 'sort' => 1),
		array('id' => 2, 'parent_id' => 0, 'name' => 'Bravo', 'sort' => 2),
		array('id' => 3, 'parent_id' => 0, 'name' => 'Xray', 'sort' => 3),
		array('id' => 4, 'parent_id' => 0, 'name' => 'Zulu', 'sort' => 4),
		array('id' => 5, 'parent_id' => 3, 'name' => 'Delta', 'sort' => 1),
		array('id' => 6, 'parent_id' => 3, 'name' => 'Charlie', 'sort' => 2),
		array('id' => 7, 'parent_id' => 5, 'name' => 'Echo', 'sort' => 1),
	);
	$out = array();

	foreach ($rows as $row) {
		$out[$row['id']] = $row;
	}

	return $out;
}

function test_workspace_channel_groups_remove_order_children_take_its_place()
{
	// Delta and Charlie kept sorts 1 and 2 on the top level, so they were
	// read between Alpha and Bravo, and by name: Alpha, Charlie, Bravo, Delta.
	pg_assert_same(array(1, 2, 5, 6, 4), ws_group_remove_order(workspace_channel_groups_test_rows(), 3), 'its groups where it was, in their order');
}

function test_workspace_channel_groups_remove_order_inside_a_group()
{
	pg_assert_same(array(7, 6), ws_group_remove_order(workspace_channel_groups_test_rows(), 5), 'one level down');
	pg_assert_same(array(5), ws_group_remove_order(workspace_channel_groups_test_rows(), 6), 'nothing inside it');
	pg_assert_same(array(), ws_group_remove_order(workspace_channel_groups_test_rows(), 99), 'a group not there');
}

function test_workspace_channel_groups_added_by_each_group()
{
	// Access on "Istanbul" (5) brought 11; access on "Customers" above it (3)
	// brought 12 and 13. The line named Istanbul for all three.
	pg_assert_same(array(5 => array(11), 3 => array(12, 13)), ws_group_added_by(array(11, 12, 13), array(12 => 3, 11 => 5, 13 => 3)), 'one line a group');
	pg_assert_same(array(3 => array(12)), ws_group_added_by(array(12, 14), array(12 => 3)), 'nobody without a group');
	pg_assert_same(array(), ws_group_added_by(array(), array(12 => 3)), 'nobody added');
}

// A disabled account, or one taken out of the team, stays a member of its
// channels: a group that still holds access for it does not count as ended.
function test_workspace_channel_groups_sync_keeps_who_is_out_of_the_team()
{
	$rows = array(
		array('group_id' => 3, 'user_id' => 10),
		array('group_id' => 1, 'user_id' => 11),
		array('group_id' => 9, 'user_id' => 12),
	);
	$members = array(
		10 => array('role' => 'member', 'via_group' => 3),
		11 => array('role' => 'member', 'via_group' => 1),
		12 => array('role' => 'member', 'via_group' => 9),
	);
	$chain = array(3, 1);
	$wanted = ws_group_wanted_from($chain, $rows, array(10, 12));

	pg_assert_same(array(10 => 3), $wanted, '11 is out of the team and is not brought in');

	$split = ws_group_sync_split($members, $wanted, ws_group_holders_from($chain, $rows));

	pg_assert_same(array(), $split['in']);
	pg_assert_same(array(12), $split['out'], '11 keeps the membership for the return; 12 has access on no group of the channel');

	$revoked = array($rows[0], $rows[2]);
	$split = ws_group_sync_split($members, $wanted, ws_group_holders_from($chain, $revoked));

	pg_assert_same(array(11, 12), $split['out'], 'access taken back ends the membership, in the team or not');
}

// Every place that works the split out hands it the holders.
function test_workspace_channel_groups_split_is_given_the_holders()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/groups.php');

	pg_assert_same(3, preg_match_all('~= ws_group_sync_split\(.*ws_group_holders_from\(~', $source));
	pg_assert_same(3, preg_match_all('~= ws_group_sync_split\(~', $source));
}

// An archived channel gets no line but its own archiving: its people change
// in step with the groups without one.
function test_workspace_channel_groups_sync_writes_no_line_when_archived()
{
	$source = pg_test_function_source('ws_group_sync_channel');
	$asked = strpos($source, '!ws_channel_state_line_due($channel)');

	pg_assert_true($asked !== false, 'asks whether the channel takes lines');
	pg_assert_true($asked < strpos($source, 'ws_message_system('), 'before the first line');
	pg_assert_true($asked > strpos($source, 'DELETE FROM ws_channel_members'), 'after the people were brought in step');
}
