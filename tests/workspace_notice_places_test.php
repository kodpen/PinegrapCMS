<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where a Workspace notification is counted in the list of the main
 * menu (includes/workspace/notice_places.php): a channel's lines on its row,
 * a discussion's on its row or its parent's, the rest left out, and the sum.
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

// The list's rows as ws_channels_for() and ws_threads_for() give them.
function workspace_notice_places_test_rows($ids)
{
	return array_map(function ($id) {
		return array('id' => $id, 'name' => 'row ' . $id);
	}, $ids);
}

function test_workspace_notice_places_counts_a_channel_on_its_row()
{
	// Channel 3 is public and not joined: ws_channels_for() still lists it.
	$places = ws_notice_places(array(3 => 2, 4 => 1), workspace_notice_places_test_rows(array(3, 4, 5)), array(), array());

	pg_assert_same(array(3 => 2, 4 => 1), $places['channels']);
	pg_assert_same(array(), $places['threads']);
	pg_assert_same(3, $places['sum']);
}

function test_workspace_notice_places_counts_a_listed_discussion_on_its_row()
{
	$places = ws_notice_places(array(20 => 4), workspace_notice_places_test_rows(array(3)), workspace_notice_places_test_rows(array(20)), array(20 => 3));

	pg_assert_same(array(20 => 4), $places['threads'], 'the discussion of "My discussions" holds its own count');
	pg_assert_same(array(), $places['channels'], 'not its parent as well');
	pg_assert_same(4, $places['sum']);
}

function test_workspace_notice_places_counts_an_unlisted_discussion_on_its_parent()
{
	// A mention inside a discussion the reader is no member of.
	$places = ws_notice_places(array(3 => 1, 21 => 2), workspace_notice_places_test_rows(array(3)), array(), array(21 => 3));

	pg_assert_same(array(3 => 3), $places['channels'], 'the parent row adds it to its own');
	pg_assert_same(3, $places['sum']);
}

function test_workspace_notice_places_leaves_out_a_line_without_a_place()
{
	// 22: a discussion whose parent is archived or a mailbox room (not a row);
	// 9: a channel the list does not draw; 23: no parent known.
	$places = ws_notice_places(array(22 => 1, 9 => 5, 23 => 1, 3 => 1), workspace_notice_places_test_rows(array(3)), array(), array(22 => 8));

	pg_assert_same(array(3 => 1), $places['channels']);
	pg_assert_same(array(), $places['threads']);
	pg_assert_same(1, $places['sum'], 'the sum is only what was placed');
}

function test_workspace_notice_places_sum_is_the_total_of_both_maps()
{
	$places = ws_notice_places(
		array(3 => 2, 4 => 1, 20 => 3, 21 => 4, 22 => 7),
		workspace_notice_places_test_rows(array(3, 4)),
		workspace_notice_places_test_rows(array(20)),
		array(21 => 4, 22 => 99)
	);

	pg_assert_same(array_sum($places['channels']) + array_sum($places['threads']), $places['sum']);
	pg_assert_same(10, $places['sum']);
}

function test_workspace_notice_places_takes_an_empty_input()
{
	pg_assert_same(array('channels' => array(), 'threads' => array(), 'sum' => 0), ws_notice_places(array(), array(), array(), array()));
	pg_assert_same(array('channels' => array(), 'threads' => array(), 'sum' => 0), ws_notice_places(array(3 => 1), array(), array(), array()), 'no rows, no place');
}

function test_workspace_notice_places_reads_ids_given_as_strings()
{
	$places = ws_notice_places(
		array('3' => '2', '21' => '1'),
		array(array('id' => '3')),
		array(),
		array('21' => '3')
	);

	pg_assert_same(array(3 => 3), $places['channels']);
	pg_assert_same(3, $places['sum']);
}

// No viewer in the team: every row carries 0 and nothing is read.
function test_workspace_notice_apply_gives_every_row_its_count()
{
	$applied = ws_notice_apply(array('id' => 5, 'member' => false), workspace_notice_places_test_rows(array(3)), workspace_notice_places_test_rows(array(20)));

	pg_assert_same(0, $applied['channels'][0]['notices']);
	pg_assert_same(0, $applied['threads'][0]['notices']);
	pg_assert_same('row 3', $applied['channels'][0]['name'], 'the row keeps its fields');
	pg_assert_same(0, $applied['sum']);
}

// The parents are read in one query, only for the ids in neither list; the
// menu's count is one bounded COUNT(*) on the same rule ws_channels_for()
// draws with.
function test_workspace_notice_queries_are_bounded()
{
	$apply = pg_test_function_source('ws_notice_apply');

	pg_assert_same(1, substr_count($apply, 'db_items('), 'one read of the parents');
	pg_assert_contains('if (!empty($missing) && ws_threads_ready())', $apply, 'only when a line has no row');
	pg_assert_same(1, substr_count(pg_test_function_source('ws_notice_lines'), 'db_items('), 'one grouped read of the lines');
	pg_assert_contains('GROUP BY channel_id', pg_test_function_source('ws_notice_lines'));

	$count = pg_test_function_source('ws_notice_count');

	pg_assert_same(1, substr_count($count, 'db_value('), 'one count');
	pg_assert_contains('static $cache', $count);
	pg_assert_contains("p.archived_at = 0 AND p.kind NOT IN ('thread', 'mailbox', 'direct')", $count, 'no archived channel, mailbox room or direct message');
	pg_assert_contains("(p.kind = 'public' OR m.user_id IS NOT NULL)", $count, 'public, or the reader is a member');
	pg_assert_contains('i.read_at = 0 AND i.channel_id > 0', $count, 'unread lines of a channel only');
}
