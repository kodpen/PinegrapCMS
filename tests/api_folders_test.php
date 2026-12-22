<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's folder rules in
 * includes/api/resources/folders.php: the access a folder is served under,
 * what counts as opening it up, and the walk that keeps a folder from being
 * moved into its own branch.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/folders.php');

// Top folder 1 (public); 10 private below it, 11 inheriting below 10, 12
// inheriting below 11; 20 inheriting straight below the top.
function api_folders_test_tree()
{
	return array(
		1  => array('parent' => 0,  'access' => 'public'),
		10 => array('parent' => 1,  'access' => 'private'),
		11 => array('parent' => 10, 'access' => ''),
		12 => array('parent' => 11, 'access' => ''),
		20 => array('parent' => 1,  'access' => ''),
	);
}

function test_api_folders_access_is_inherited_from_the_nearest_folder_that_sets_one()
{
	$tree = api_folders_test_tree();

	pg_assert_same('private', api_folder_access_walk($tree, 12), 'two levels below a private folder');
	pg_assert_same('public', api_folder_access_walk($tree, 20), 'below the public top folder');
	pg_assert_same('public', api_folder_access_walk($tree, 999), 'an unknown folder reads as the root does');
}

function test_api_folders_access_walk_answers_for_the_tree_after_a_change()
{
	$tree = api_folders_test_tree();

	// 11 moved under 20: it now inherits public.
	pg_assert_same('public', api_folder_access_walk($tree, 11, array(11 => array('parent' => 20, 'access' => ''))), 'moved out from under the private folder');

	// 20 given its own type.
	pg_assert_same('membership', api_folder_access_walk($tree, 20, array(20 => array('parent' => 1, 'access' => 'membership'))), 'own type wins');
}

function test_api_folders_access_walk_survives_a_broken_chain()
{
	$tree = array(
		5 => array('parent' => 6, 'access' => ''),
		6 => array('parent' => 5, 'access' => ''),
	);

	pg_assert_same('public', api_folder_access_walk($tree, 5), 'a parent loop ends instead of spinning');
}

function test_api_folders_only_a_more_open_type_widens()
{
	pg_assert_same(true, api_folder_access_widens('private', 'public'), 'private to public');
	pg_assert_same(true, api_folder_access_widens('membership', 'registration'), 'membership to registration');
	pg_assert_same(false, api_folder_access_widens('public', 'guest'), 'public to guest narrows');
	pg_assert_same(false, api_folder_access_widens('registration', 'registration'), 'unchanged');
	pg_assert_same(true, api_folder_access_widens('', 'membership'), 'an unknown type before counts as the most closed');
	pg_assert_same(true, api_folder_access_widens('guest', 'nonsense'), 'an unknown type after is never taken for safe');
}

function test_api_folders_within_finds_the_folder_and_its_branch()
{
	$tree = api_folders_test_tree();

	pg_assert_same(true, api_folder_within($tree, 10, 10), 'the folder itself');
	pg_assert_same(true, api_folder_within($tree, 12, 10), 'two levels down');
	pg_assert_same(false, api_folder_within($tree, 20, 10), 'a sibling branch');
	pg_assert_same(false, api_folder_within($tree, 1, 10), 'its parent');
}

// aclfolder rows by folder and user, as api_folder_acl() loads them: user 7
// reads 10, user 8 edits 10, user 9 reads 20 until 2026-12-31 and holds an
// ended row on 12.
function api_folders_test_acl()
{
	return array(
		10 => array(
			7 => array('rights' => 1, 'expires' => '0000-00-00'),
			8 => array('rights' => 2, 'expires' => '0000-00-00'),
		),
		12 => array(
			9 => array('rights' => 1, 'expires' => '2026-01-01'),
		),
		20 => array(
			9 => array('rights' => 1, 'expires' => '2026-12-31'),
		),
	);
}

function test_api_folders_readers_come_from_the_rows_on_the_way_up()
{
	$tree = api_folders_test_tree();
	$acl = api_folders_test_acl();

	pg_assert_same(array(7 => '9999-12-31', 8 => '9999-12-31'), api_folder_readers_walk($tree, $acl, 11, '2026-10-26'), 'inherited from 10');
	pg_assert_same(array(7 => '9999-12-31', 8 => '9999-12-31'), api_folder_readers_walk($tree, $acl, 12, '2026-10-26'), 'an ended row lets nobody in');
	pg_assert_same(array(9 => '2026-12-31'), api_folder_readers_walk($tree, $acl, 20, '2026-10-26'), 'a row with an end date');
	pg_assert_same(array(), api_folder_readers_walk($tree, $acl, 20, '2027-01-01'), 'that row once it has ended');
	pg_assert_same(array(9 => '2026-12-31'), api_folder_readers_walk($tree, $acl, 11, '2026-10-26', array(11 => array('parent' => 20, 'access' => ''))), 'after 11 is moved under 20');
}

// As pg_folder_private_access(): an ended row counts as no row, so a folder
// above still opens the one below.
function test_api_folders_readers_an_ended_row_leaves_the_folder_above_open()
{
	$tree = api_folders_test_tree();
	$ended = array('rights' => 1, 'expires' => '2026-01-01');

	foreach (array('9999-12-31' => array('rights' => 1, 'expires' => '0000-00-00'), '2026-12-31' => array('rights' => 1, 'expires' => '2026-12-31'), '2026-10-26' => array('rights' => 1, 'expires' => '2026-10-26')) as $until => $row) {
		pg_assert_same(array(7 => $until), api_folder_readers_walk($tree, array(12 => array(7 => $ended), 10 => array(7 => $row)), 12, '2026-10-26'), 'the folder above opens it until ' . $until);
	}

	pg_assert_same(array(7 => '9999-12-31'), api_folder_readers_walk($tree, array(12 => array(7 => $ended), 10 => array(7 => array('rights' => 2, 'expires' => '0000-00-00'))), 12, '2026-10-26'), 'edit rights above');
	pg_assert_same(array(), api_folder_readers_walk($tree, array(12 => array(7 => $ended), 10 => array(7 => $ended)), 12, '2026-10-26'), 'ended on both');
	pg_assert_same(array(8 => '9999-12-31'), api_folder_readers_walk($tree, array(12 => array(7 => $ended), 10 => array(8 => array('rights' => 1, 'expires' => '0000-00-00'))), 12, '2026-10-26'), 'somebody else\'s row above opens it to them only');
}

// The nearer row ends first and the one above takes over: the last day of
// access is the latest of the valid rows.
function test_api_folders_readers_keep_the_latest_end_on_the_way_up()
{
	$tree = api_folders_test_tree();
	$short = array('rights' => 1, 'expires' => '2026-11-30');
	$long = array('rights' => 1, 'expires' => '2026-12-31');
	$forever = array('rights' => 1, 'expires' => '0000-00-00');

	pg_assert_same(array(7 => '2026-12-31'), api_folder_readers_walk($tree, array(12 => array(7 => $short), 10 => array(7 => $long)), 12, '2026-10-26'), 'the later end above');
	pg_assert_same(array(7 => '2026-12-31'), api_folder_readers_walk($tree, array(12 => array(7 => $long), 10 => array(7 => $short)), 12, '2026-10-26'), 'the later end below');
	pg_assert_same(array(7 => '9999-12-31'), api_folder_readers_walk($tree, array(12 => array(7 => $short), 10 => array(7 => $forever)), 12, '2026-10-26'), 'no end above');
}

// A page moved from a folder its reader's access has ended on, into a private
// folder that reader still opens through the folder above, is widened.
function test_api_folders_a_move_that_reaches_a_reader_with_an_ended_row_widens()
{
	$tree = api_folders_test_tree();
	$acl = array(12 => array(7 => array('rights' => 1, 'expires' => '2026-01-01')), 10 => array(7 => array('rights' => 1, 'expires' => '0000-00-00')));

	$held = api_folder_readers_walk($tree, $acl, 12, '2026-10-26');

	pg_assert_same(true, api_folder_viewers_widen(array(), $held), 'into it from a folder closed to that reader');
	pg_assert_same(false, api_folder_viewers_widen($held, api_folder_readers_walk($tree, $acl, 11, '2026-10-26')), 'out of it to a folder the same reader opens');
}

function test_api_folders_readers_widen_when_a_user_gains_or_keeps_access_longer()
{
	$both = array(7 => '9999-12-31', 8 => '9999-12-31');

	pg_assert_same(false, api_folder_readers_widen($both, $both), 'the same list');
	pg_assert_same(false, api_folder_readers_widen($both, array(7 => '9999-12-31')), 'fewer readers');
	pg_assert_same(false, api_folder_readers_widen($both, array()), 'nobody but managers');
	pg_assert_same(true, api_folder_readers_widen($both, array(7 => '9999-12-31', 9 => '9999-12-31')), 'a reader the source does not have');
	pg_assert_same(true, api_folder_readers_widen(array(9 => '2026-12-31'), array(9 => '9999-12-31')), 'the same reader for longer');
	pg_assert_same(false, api_folder_readers_widen(array(9 => '9999-12-31'), array(9 => '2026-12-31')), 'the same reader for less long');
}

// Folder 40 is a membership folder inside the private folder 10, 41 inherits
// from it. User 5 is a member; user 7 only holds a view row on 10, user 8
// edits 10.
function api_folders_test_member_tree()
{
	$tree = api_folders_test_tree();
	$tree[40] = array('parent' => 10, 'access' => 'membership');
	$tree[41] = array('parent' => 40, 'access' => '');

	return $tree;
}

function test_api_folders_viewers_of_a_membership_folder_are_members_and_editors()
{
	$tree = api_folders_test_member_tree();
	$acl = api_folders_test_acl();
	$members = array(5 => '9999-12-31', 6 => '2026-01-31');

	pg_assert_same(array(5 => '9999-12-31', 8 => '9999-12-31'), api_folder_viewers_walk($tree, $acl, $members, 41, '2026-10-26'), 'members whose membership runs, and the editors of the branch');
	pg_assert_same(array(7 => '9999-12-31', 8 => '9999-12-31'), api_folder_viewers_walk($tree, $acl, $members, 11, '2026-10-26'), 'a private folder is read by its list');
	pg_assert_same(null, api_folder_viewers_walk($tree, $acl, $members, 20, '2026-10-26'), 'a public folder has no list');
}

function test_api_folders_a_membership_folder_turned_private_lets_view_rows_in()
{
	$tree = api_folders_test_member_tree();
	$acl = api_folders_test_acl();
	$members = array(5 => '9999-12-31');

	$before = api_folder_viewers_walk($tree, $acl, $members, 41, '2026-10-26');
	$after = api_folder_viewers_walk($tree, $acl, $members, 41, '2026-10-26', array(40 => array('parent' => 10, 'access' => '')));

	pg_assert_same(true, api_folder_viewers_widen($before, $after), 'user 7, no member, reads the folder once it inherits private');
	pg_assert_same(false, api_folder_viewers_widen(null, $after), 'a public folder turned private narrows');
	pg_assert_same(true, api_folder_viewers_widen($before, null), 'a list turned open widens');
	pg_assert_same(false, api_folder_viewers_widen(null, null), 'two open types are left to the type rank');
}

function test_api_folders_a_folder_in_the_recycle_bin_is_served_as_private()
{
	$tree = api_folders_test_tree();
	$tree[90] = array('parent' => 1, 'access' => 'private');
	$tree[91] = array('parent' => 90, 'access' => 'public');

	pg_assert_same('private', api_folder_access_walk($tree, 91, array(), array(90, 91)), 'a public folder carried into the bin keeps its type but serves nothing');
	pg_assert_same('public', api_folder_access_walk($tree, 20, array(), array(90, 91)), 'a folder outside the bin');
}

function test_api_folders_a_folder_a_draft_returns_to_is_not_empty()
{
	$nothing = array('folders' => 0, 'pages' => 0, 'files' => 0);

	pg_assert_same(true, api_folder_is_empty($nothing, 0), 'nothing in it and no draft to come back');
	pg_assert_same(false, api_folder_is_empty($nothing, 1), 'a draft is published back into it');
	pg_assert_same(false, api_folder_is_empty(array('folders' => 0, 'pages' => 1, 'files' => 0), 0), 'a page in it');
}
