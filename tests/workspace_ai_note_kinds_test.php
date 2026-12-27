<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the notes writes an assistant proposes
 * (includes/workspace/ai_note_kinds.php): the permission each kind asks,
 * one move a note change, a group put in its place, a move into a channel
 * and a delete never applied under a leave, a post in a channel asked, and
 * a note behind the notes lock kept shut.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_ws_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_note_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The kinds as ws_ai_nk_kinds() makes them, without the notes tables.
function workspace_ai_note_kinds_test_types()
{
	$id = array(1, 2147483647);

	return array(
		'note_keep'  => array('actions' => array('update', 'delete'), 'tier3' => array('channel_id'),
			'fields' => array('group_id' => array('int', array(0, 2147483647), 'Group', ''), 'channel_id' => array('int', $id, 'Moved to channel', ''),
				'share_channel_id' => array('int', $id, 'Shared in channel', ''), 'can_edit' => array('bool', 0, 'Others may change it', ''))),
		'note_group' => array('actions' => array('create', 'update', 'delete'), 'create_reversible' => true,
			'fields' => array('name' => array('text', 60, 'Name', 'name'), 'color' => array('int', array(0, 255), 'Colour', 'color'), 'position' => array('int', array(1, 1000), 'Place in the list', ''))),
		'channel_note' => array('actions' => array('create'),
			'fields' => array('channel_id' => array('int', $id, 'Channel', ''), 'title' => array('text', 200, 'Title', 'title'), 'body' => array('long', 60000, 'Text', 'body'))),
	);
}

// Each kind asks the workspace permissions its Site API route asks.
function test_ws_ai_nk_scopes_asked()
{
	$workspace = array('workspace:read', 'workspace:write');

	foreach (array_keys(ws_ai_nk_scopes()) as $kind) {
		pg_assert_same('', ws_ai_wk_scope_refusal($kind, '', '', $workspace), $kind . ' with the workspace permissions');

		$refused = ws_ai_wk_scope_refusal($kind, '', '', array('workspace:read'));
		pg_assert_contains('workspace:write', $refused, $kind . ': the missing write is named');
		pg_assert_contains('Site Settings > Assistants and agents', $refused, $kind . ': where it is granted');
	}
}

// A note change makes one move: a group, a channel, or the edit switch,
// which needs its channel and its value together.
function test_ws_ai_nk_keep_move()
{
	pg_assert_same('group', ws_ai_nk_keep_move(array('group_id' => 0)), 'out of every group');
	pg_assert_same('group', ws_ai_nk_keep_move(array('group_id' => 4)), 'into a group');
	pg_assert_same('channel', ws_ai_nk_keep_move(array('channel_id' => 7)), 'into a channel');
	pg_assert_same('share', ws_ai_nk_keep_move(array('share_channel_id' => 7, 'can_edit' => true)), 'the edit switch');
	pg_assert_same('', ws_ai_nk_keep_move(array('share_channel_id' => 7)), 'a channel without the switch');
	pg_assert_same('', ws_ai_nk_keep_move(array('can_edit' => true)), 'the switch without its channel');
	pg_assert_same('', ws_ai_nk_keep_move(array('group_id' => 4, 'channel_id' => 7)), 'two moves at once');
	pg_assert_same('', ws_ai_nk_keep_move(array()), 'no move');
}

// A group goes to its place among the person's groups, 1 the first.
function test_ws_ai_nk_group_order()
{
	pg_assert_same(array(3, 1, 2), ws_ai_nk_group_order(array(1, 2, 3), 3, 1), 'to the top');
	pg_assert_same(array(2, 1, 3), ws_ai_nk_group_order(array(1, 2, 3), 1, 2), 'one down');
	pg_assert_same(array(2, 3, 1), ws_ai_nk_group_order(array(1, 2, 3), 1, 99), 'past the end, the last');
	pg_assert_same(array(1, 2, 3), ws_ai_nk_group_order(array(1, 2, 3), 1, 0), 'before the first, the first');
	pg_assert_same(array(1, 2, 9), ws_ai_nk_group_order(array(1, 2), 9, 3), 'a new group at the end');
}

// Only the name and the colour reach the group's save; a channel note is
// written from Markdown, as the Site API's route writes it.
function test_ws_ai_nk_data()
{
	pg_assert_same(array('name' => 'Ideas'), ws_ai_nk_group_data(array('name' => 'Ideas', 'position' => 2)), 'the place is not saved with the name');
	pg_assert_same(array(), ws_ai_nk_group_data(array('position' => 2)), 'a move alone saves nothing');
	pg_assert_same(array('title' => 'T', 'body' => 'B', 'markdown' => true), ws_ai_nk_channel_note_data(array('title' => 'T', 'body' => 'B', 'channel_id' => 3)), 'a channel note');
}

// A move into a channel and a delete are asked every time; a group, the
// edit switch and a group's name go at once under a leave; a post in a
// channel is asked.
function test_ws_ai_nk_tiers_and_leave()
{
	$types = workspace_ai_note_kinds_test_types();

	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('note_keep', 'update', array('channel_id'), $types), 'a note moved into a channel stays there');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('note_keep', 'delete', array(), $types), 'a note deleted');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('note_group', 'delete', array(), $types), 'a group deleted');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('note_keep', 'update', array('group_id'), $types), 'a note kept in a group');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('note_keep', 'update', array('share_channel_id', 'can_edit'), $types), 'the edit switch');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('note_group', 'create', array('name', 'color'), $types), 'a new group');

	pg_assert_true(!ws_talk_leave_may('note_keep', 'update', array('channel_id'), $types), 'no leave moves a note into a channel');
	pg_assert_true(!ws_talk_leave_may('note_keep', 'delete', array(), $types), 'no leave deletes a note');
	pg_assert_true(ws_talk_leave_may('note_keep', 'update', array('group_id'), $types), 'a leave may keep a note in a group');
	pg_assert_true(!ws_talk_leave_may('channel_note', 'create', array('channel_id', 'title', 'body'), $types), 'a note posted in a channel is asked');

	foreach (array_keys(ws_ai_nk_scopes()) as $kind) {
		pg_assert_true(isset(ws_talk_leave_kinds()[$kind]), $kind . ' is classed for a leave');
	}
}

// A note behind the person's lock is refused whether the lock stands open
// or not, and every writer asks the check before it writes.
function test_ws_ai_nk_lock_and_checks()
{
	$note = pg_test_function_source('ws_ai_nk_note');
	pg_assert_contains('ws_note_behind_lock(', $note, 'the lock is asked of every note');
	pg_assert_true(strpos($note, 'ws_note_lock_is_open') === false, 'an open lock does not open it to the assistant');

	$group = pg_test_function_source('ws_ai_nk_group');
	pg_assert_contains("empty(\$group['locked'])", $group, 'a locked group is refused');

	foreach (array('note_keep', 'note_copy', 'channel_note', 'channel_message', 'note_word', 'note_group') as $kind) {
		$writer = pg_test_function_source('ws_change_write_' . $kind);
		pg_assert_contains("ws_ai_nk_check(\$viewer, '" . $kind . "'", $writer, $kind . ': checked before it is written');
	}

	// Only a note read out from behind the lock is marked as known.
	$read = pg_test_function_source('ws_record_ai_note_read');
	pg_assert_true(strpos($read, 'ws_ai_nk_seen(') > strpos($read, "if (\$out['locked'])"), 'marked after the locked note returned');
}

// A Word file is a note's text or a text of its own: with both, the note
// would be posted while the card shows the other text.
function test_ws_ai_nk_word_source()
{
	pg_assert_same('', ws_ai_nk_word_refusal(array('channel_id' => 3, 'note_id' => 5)), 'a note');
	pg_assert_same('', ws_ai_nk_word_refusal(array('channel_id' => 3, 'title' => 'Offer', 'body' => 'Text')), 'a text');
	pg_assert_true(ws_ai_nk_word_refusal(array('channel_id' => 3, 'note_id' => 5, 'body' => 'Text')) !== '', 'both');
	pg_assert_true(ws_ai_nk_word_refusal(array('channel_id' => 3, 'note_id' => 5, 'title' => 'Offer')) !== '', 'a title that would not be used');
	pg_assert_contains('ws_ai_nk_word_refusal(', pg_test_function_source('ws_ai_nk_check'), 'the check asks it');
}
