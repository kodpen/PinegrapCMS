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
