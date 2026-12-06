<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for shared note groups (includes/workspace/note_group_shares.php):
 * which ws_note_shares rows a shared group wants, how they are laid over the
 * rows there are, who reaches a group and who may put a note in, move it or
 * take it out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_group_shares.php');

function test_workspace_note_group_share_wanted_rows()
{
	$group = array('id' => 7, 'user_id' => 1, 'locked' => 0);
	$notes = array(
		array('note_id' => 10, 'placed_by' => 1, 'owner' => 1, 'locked' => 0),
		array('note_id' => 11, 'placed_by' => 2, 'owner' => 2, 'locked' => 0),
	);
	$shares = array(
		array('user_id' => 2, 'channel_id' => 0, 'can_edit' => 1),
		array('user_id' => 3, 'channel_id' => 0, 'can_edit' => 0),
		array('user_id' => 0, 'channel_id' => 40, 'can_edit' => 0),
	);

	$wanted = ws_note_group_share_wanted($group, $notes, $shares);

	pg_assert_same(array('10:u2', '10:u3', '10:c40', '11:u1', '11:u3', '11:c40'), array_keys($wanted), 'each note to each person and channel but its owner');
	pg_assert_same(1, $wanted['10:u2']['can_edit'], 'a person with edit changes the notes');
	pg_assert_same(0, $wanted['10:u3']['can_edit'], 'a reader reads');
	pg_assert_same(1, $wanted['11:u1']['can_edit'], 'the owner of the group changes a member\'s note');
	pg_assert_same(0, $wanted['10:c40']['can_edit'], 'a channel reads');
	pg_assert_same(array('note_id' => 10, 'user_id' => 0, 'channel_id' => 40, 'can_edit' => 0), $wanted['10:c40'], 'row shape');
}

function test_workspace_note_group_share_wanted_leaves_out()
{
	$group = array('id' => 7, 'user_id' => 1, 'locked' => 0);
	$shares = array(array('user_id' => 2, 'channel_id' => 0, 'can_edit' => 0));

	pg_assert_same(array(), ws_note_group_share_wanted($group, array(array('note_id' => 10, 'placed_by' => 1, 'owner' => 1, 'locked' => 1)), $shares), 'a locked note is never shared');
	pg_assert_same(array(), ws_note_group_share_wanted($group, array(array('note_id' => 10, 'placed_by' => 1, 'owner' => 5, 'locked' => 0)), $shares), 'a note put in by somebody who does not own it is not shared');
	pg_assert_same(array(), ws_note_group_share_wanted(array('id' => 7, 'user_id' => 1, 'locked' => 1), array(array('note_id' => 10, 'placed_by' => 1, 'owner' => 1, 'locked' => 0)), $shares), 'a locked group shares nothing');
	pg_assert_same(array(), ws_note_group_share_wanted($group, array(array('note_id' => 10, 'placed_by' => 1, 'owner' => 1, 'locked' => 0)), array()), 'a group shared with nobody');

	$twice = ws_note_group_share_wanted($group, array(array('note_id' => 10, 'placed_by' => 1, 'owner' => 1, 'locked' => 0)), array(
		array('user_id' => 2, 'channel_id' => 0, 'can_edit' => 0),
		array('user_id' => 2, 'channel_id' => 0, 'can_edit' => 1),
	));

	pg_assert_same(array('10:u2'), array_keys($twice), 'a person shared twice is one row');
	pg_assert_same(1, $twice['10:u2']['can_edit'], 'with the higher right');
}

function test_workspace_note_group_share_diff()
{
	$wanted = array(
		'10:u2'  => array('note_id' => 10, 'user_id' => 2, 'channel_id' => 0, 'can_edit' => 1),
		'10:c40' => array('note_id' => 10, 'user_id' => 0, 'channel_id' => 40, 'can_edit' => 0),
		'11:u2'  => array('note_id' => 11, 'user_id' => 2, 'channel_id' => 0, 'can_edit' => 0),
	);
	$existing = array(
		array('id' => 100, 'note_id' => '10', 'user_id' => '2', 'channel_id' => '0', 'can_edit' => '0'),
		array('id' => 101, 'note_id' => '11', 'user_id' => '2', 'channel_id' => '0', 'can_edit' => '0'),
		array('id' => 102, 'note_id' => '12', 'user_id' => '2', 'channel_id' => '0', 'can_edit' => '1'),
		array('id' => 103, 'note_id' => '11', 'user_id' => '2', 'channel_id' => '0', 'can_edit' => '0'),
	);

	$diff = ws_note_group_share_diff($wanted, $existing);

	pg_assert_same(array('10:c40'), array_keys($diff['insert']), 'missing rows are written');
	pg_assert_same(array(100 => 1), $diff['update'], 'a changed right is changed in place');
	pg_assert_same(array(102, 103), array_map('intval', array_column($diff['delete'], 'id')), 'rows not wanted and repeats go');
	pg_assert_same(array('insert' => array(), 'update' => array(), 'delete' => array()), ws_note_group_share_diff(array(), array()), 'nothing to do');
}

function test_workspace_note_group_reach()
{
	$group = array('id' => 7, 'user_id' => 1);
	$shares = array(
		array('user_id' => 2, 'channel_id' => 0, 'can_edit' => 1),
		array('user_id' => 3, 'channel_id' => 0, 'can_edit' => 0),
		array('user_id' => 0, 'channel_id' => 40, 'can_edit' => 0),
	);

	pg_assert_same('owner', ws_note_group_reach_of(1, $group, $shares, array()), 'the owner');
	pg_assert_same('edit', ws_note_group_reach_of(2, $group, $shares, array(40)), 'edit by name wins over a channel');
	pg_assert_same('view', ws_note_group_reach_of(3, $group, $shares, array()), 'read by name');
	pg_assert_same('view', ws_note_group_reach_of(4, $group, $shares, array(40)), 'through a channel one may read');
	pg_assert_same('', ws_note_group_reach_of(4, $group, $shares, array(41)), 'not through a channel one may not read');
	pg_assert_same('', ws_note_group_reach_of(0, $group, $shares, array(40)), 'nobody');
}

function test_workspace_note_group_place_refusal()
{
	// reach, shared, own note, who put it in the group (0 not in it), viewer
	pg_assert_same('', ws_note_group_place_refusal('owner', false, false, 0, 1), 'a note shared with the owner into their group that nobody else has');
	pg_assert_same('own_only', ws_note_group_place_refusal('owner', true, false, 0, 1), 'only own notes into a shared group');
	pg_assert_same('', ws_note_group_place_refusal('owner', true, true, 0, 1), 'the owner\'s own note into their shared group');
	pg_assert_same('', ws_note_group_place_refusal('owner', true, false, 2, 1), 'the owner moves or takes out a member\'s note');
	pg_assert_same('', ws_note_group_place_refusal('edit', true, true, 0, 2), 'a member with edit puts their own note in');
	pg_assert_same('own_only', ws_note_group_place_refusal('edit', true, false, 0, 2), 'not somebody else\'s');
	pg_assert_same('', ws_note_group_place_refusal('edit', true, true, 2, 2), 'a member moves their own note');
	pg_assert_same('not_yours', ws_note_group_place_refusal('edit', true, false, 1, 2), 'a member never moves the owner\'s note');
	pg_assert_same('no_group', ws_note_group_place_refusal('view', true, true, 0, 3), 'a reader puts nothing in');
	pg_assert_same('no_group', ws_note_group_place_refusal('', false, true, 0, 3), 'nor does a stranger');
	// last: the own group a member keeps the note in for the owner (0 none)
	pg_assert_same('member_kept', ws_note_group_place_refusal('owner', false, false, 0, 1, 7), 'a member\'s note stays in the owner\'s shared group');
	pg_assert_same('', ws_note_group_place_refusal('owner', true, false, 2, 1, 7), 'moved along inside that group');
	pg_assert_same('', ws_note_group_place_refusal('owner', false, false, 0, 1, 0), 'a note shared with the owner alone still goes in');
}

function test_workspace_note_group_owner_sees_members_notes_in_the_folder()
{
	// A member's note in the viewer's own group 10: the viewer keeps no place
	// of it, the group's place row is the member's.
	$notes = array(array('id' => 8, 'group_id' => 0, 'group_sort' => 0));
	$places = array(array('note_id' => 8, 'group_id' => 10, 'sort' => 3));

	$out = ws_note_groups_shared_assign($notes, array(10), $places);

	pg_assert_same(array(10, 3), array($out[0]['group_id'], $out[0]['group_sort']), 'drawn in the owner\'s own folder, in the group\'s order');
	pg_assert_same(0, $out[0]['shared_group'], 'an own folder is not a shared one');
}

// The source of a function of note_group_shares.php, for the order of the
// steps a database-bound function takes.
function workspace_note_group_shares_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

function test_workspace_note_group_move_shares_the_new_group_first()
{
	// A note moved between two groups shared with the same person: the group
	// it goes into writes its rows before the one it left deletes its own, so
	// the person never stands without a share of it, and keeps the place they
	// gave it and its bell lines.
	$source = workspace_note_group_shares_test_source('ws_note_group_shares_after_place');
	$to = strpos($source, 'ws_note_group_share_sync((int) $to');
	$from = strpos($source, 'ws_note_group_share_sync((int) $from');

	pg_assert_true(($to !== false) && ($from !== false), 'both groups are synced');
	pg_assert_true(($to !== false) && ($from !== false) && ($to < $from), 'the new group first');
}

function test_workspace_note_group_shares_shown()
{
	$shares = array(
		array('id' => 1, 'user_id' => 2, 'channel_id' => 0),
		array('id' => 2, 'user_id' => 0, 'channel_id' => 40),
		array('id' => 3, 'user_id' => 0, 'channel_id' => 41),
	);

	pg_assert_same(array(1, 2, 3), array_column(ws_note_group_shares_shown($shares, true, array()), 'id'), 'the owner sees every share, to stop any of them');
	pg_assert_same(array(1, 2), array_column(ws_note_group_shares_shown($shares, false, array(40)), 'id'), 'another person never learns of a channel they do not read');
	pg_assert_same(array(1), array_column(ws_note_group_shares_shown($shares, false, array()), 'id'), 'nor its name');
}

function test_workspace_note_group_owner_drops_a_members_note_out()
{
	// The owner keeps no place of a member's note in their group: dropped in
	// no group, the note is taken out of the group, not left where it was.
	$source = workspace_note_group_shares_test_source('ws_note_place');

	pg_assert_contains('ws_note_group_kept_by_member(', $source);
	pg_assert_contains('ws_note_group_take_out(', $source);
	pg_assert_true(function_exists('ws_note_group_kept_by_member'), 'the helper is in note_group_shares.php');
}
