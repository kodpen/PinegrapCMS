<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an earlier version of a Workspace note put back
 * (includes/workspace/notes.php, assets/js/workspace.js,
 * assets/js/workspace_channel_notes.js): the state it replaces is kept, the
 * version it came from outlives the limit, its title comes with it, and a
 * save that writes over what the person did not see keeps that too.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes.php');

// A note as person 7 saved it a moment ago, and its last version.
function workspace_note_put_back_test_note($changes = array())
{
	return array_merge(array('id' => 3, 'title' => 'Plan', 'body' => 'The third text of the note, long enough.', 'updated_by' => 7, 'updated_app_id' => 0), $changes);
}

function workspace_note_put_back_test_worth($sets, $whole, $note = array(), $app_id = 0, $age = 60)
{
	$now = 1800000000;
	$last = ($age === null) ? null : array('id' => 1, 'title' => 'Plan', 'body' => 'The first text of the note, long enough.', 'created_at' => $now - $age);

	return ws_note_version_worth(workspace_note_put_back_test_note($note), $sets, $last, 7, $app_id, $whole, $now);
}

function test_workspace_note_put_back_state_is_worth_a_version()
{
	$back = array('title' => 'Plan', 'body' => 'The first text of the note, long enough.');

	pg_assert_false(workspace_note_put_back_test_worth($back, false), 'the same person typing on within ten minutes: no version');
	pg_assert_true(workspace_note_put_back_test_worth($back, true), 'the note replaced as a whole: what it held is kept');
	pg_assert_true(workspace_note_put_back_test_worth(array('title' => 'Another'), true), 'a version that differs in its title alone as well');
	pg_assert_true(workspace_note_put_back_test_worth($back, false, array(), 0, null), 'the first version');
	pg_assert_true(workspace_note_put_back_test_worth($back, false, array(), 0, 600), 'after a pause');
	pg_assert_true(workspace_note_put_back_test_worth($back, false, array('updated_by' => 8)), 'over somebody else\'s words');
	pg_assert_true(workspace_note_put_back_test_worth($back, false, array(), 5), 'an application over the person\'s words');
	pg_assert_true(workspace_note_put_back_test_worth(array('body' => 'Short.'), false), 'much of it taken away');
}

// The limit drops the oldest, and never the version just put back.
function test_workspace_note_put_back_keeps_the_version_it_came_from()
{
	pg_assert_same(array(), ws_note_versions_over(array(5, 4, 3), 3, 0), 'within the limit nothing goes');
	pg_assert_same(array(2), ws_note_versions_over(array(5, 4, 3, 2), 3, 0), 'the oldest goes');
	pg_assert_same(array(3), ws_note_versions_over(array(5, 4, 3, 2), 3, 2), 'the oldest was put back: the next one goes');
	pg_assert_same(array(2), ws_note_versions_over(array(5, 4, 3, 2), 3, 4), 'one put back from the middle stays anyway');
	pg_assert_same(array(3, 1), ws_note_versions_over(array('5', '4', '3', '2', '1'), 3, 2), 'more than one over the limit');
	pg_assert_same(array(2), ws_note_versions_over(array(5, 4, 3, 2), 3, 99), 'an id that is no version of the note holds nothing');
}

// The screens name the version they put back and send its title.
function test_workspace_note_put_back_screens_send_the_title()
{
	$drawer = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_channel_notes.js'));
	$start = strpos($drawer, "putBack.addEventListener('click'");
	$click = substr($drawer, $start, strpos($drawer, 'kit.api(\'ws_note_get\', { note_id: card.id, versions: 1 })', $start) - $start);

	pg_assert_contains("title: chosen.title || '',", $click, 'the card\'s drawer sends the title');
	pg_assert_contains('version: chosen.id,', $click, 'and the version');

	$screen = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$start = strpos($screen, "restore.addEventListener('click'");
	$click = substr($screen, $start, strpos($screen, "api('ws_note_get', { note_id: note.id, versions: 1 })", $start) - $start);

	pg_assert_contains('savedToLeave()', $click, 'the notes screen saves what is typed first, so it can be kept');
	pg_assert_contains("current.titleInput.value = chosen.title || '';", $click, 'writes the title');
	pg_assert_contains('current.putBack = chosen.id;', $click, 'and names the version in the save');
	pg_assert_false(strpos($click, 'current !== note') !== false, 'a note drawn again meanwhile is still the same note');

	$action = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_contains("array('title', 'body', 'pinned', 'base', 'revision', 'version', 'keep_before')", $action, 'the action passes both on');
}

// "Keep mine" writes over a text the person did not see, and an assistant
// writes the whole note: both keep what was there.
function test_workspace_note_put_back_other_whole_writes_keep_the_state()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$drawer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_channel_notes.js');

	pg_assert_contains('keep_before: force ? 1 : 0', $screen, 'Keep mine on the notes screen');
	pg_assert_contains('keep_before: force ? 1 : 0', $drawer, 'and in the card\'s window');

	$changes = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');

	pg_assert_contains("array('keep_before' => 1)", $changes, 'a change an assistant proposed');
}
