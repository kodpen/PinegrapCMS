<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for files sent together in a Workspace channel
 * (includes/fn/ws_file_groups.php): a head deleted for one reader, one file
 * taken out twice, the files after the first asking no assistant, an
 * earlier version's pages and the pinned line.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ws_file_groups.php');

function ws_file_groups_fixes_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// A head deleted for one reader takes its files out of their view too:
// drawn alone once the head is gone, they stood in the conversation.
function test_ws_file_group_hide_ids_take_the_heads_files()
{
	pg_assert_same(array(40, 41, 42), ws_file_group_hide_ids(array('id' => 40, 'file_group' => 40), array(40, 41, 42)), 'a head');
	pg_assert_same(array(40, 41), ws_file_group_hide_ids(array('id' => 40, 'file_group' => 40), array(41)), 'the head first, each once');
	pg_assert_same(array(41), ws_file_group_hide_ids(array('id' => 41, 'file_group' => 40), array(40, 41, 42)), 'a member alone');
	pg_assert_same(array(39), ws_file_group_hide_ids(array('id' => 39, 'file_group' => 0), array()), 'a message alone');

	$messages = ws_file_groups_fixes_test_source('includes/workspace/messages.php');
	pg_assert_true(strpos($messages, 'ws_file_group_hide_ids($message, ws_file_group_ids(') !== false, 'ws_message_hide() hides the group');
}

// "Delete this file" on a head whose file is already gone (a second click,
// another screen) takes nothing: it used to delete the whole message, its
// words and every other file of the group.
function test_ws_file_group_take_out_plan()
{
	pg_assert_same('file', ws_file_group_take_out_plan(array('id' => 40, 'file_group' => 40, 'file_id' => 9, 'body' => 'Look', 'deleted_at' => 0), 1), 'a head with words gives up its file');
	pg_assert_same('file', ws_file_group_take_out_plan(array('id' => 40, 'file_group' => 40, 'file_id' => 9, 'body' => '', 'deleted_at' => 0), 3), 'a head with other files gives up its file');
	pg_assert_same('delete', ws_file_group_take_out_plan(array('id' => 40, 'file_group' => 40, 'file_id' => 9, 'body' => ' ', 'deleted_at' => 0), 1), 'nothing left of the head');
	pg_assert_same('delete', ws_file_group_take_out_plan(array('id' => 41, 'file_group' => 40, 'file_id' => 9, 'body' => '', 'deleted_at' => 0), 3), 'a member');
	pg_assert_same('delete', ws_file_group_take_out_plan(array('id' => 39, 'file_group' => 0, 'file_id' => 9, 'body' => '', 'deleted_at' => 0), 0), 'a message alone');
	pg_assert_same('none', ws_file_group_take_out_plan(array('id' => 40, 'file_group' => 40, 'file_id' => 0, 'body' => 'Look', 'deleted_at' => 0), 3), 'the head gave up its file already');
	pg_assert_same('none', ws_file_group_take_out_plan(array('id' => 41, 'file_group' => 40, 'file_id' => 0, 'body' => '', 'deleted_at' => 5), 3), 'a member deleted already');

	pg_assert_true(strpos(ws_file_groups_fixes_test_source('includes/fn/ws_file_groups.php'), '$plan = ws_file_group_take_out_plan($message, ') !== false, 'ws_file_group_take_out() follows the plan');
}

// A file joining a group without words asks no assistant: in a discussion following an
// agent each later file used to queue a new request and drop the head's,
// so the agent answered the last file, without the words or the others.
function test_ws_file_group_member_asks_no_assistant()
{
	$files = ws_file_groups_fixes_test_source('includes/workspace/files.php');
	$api = ws_file_groups_fixes_test_source('includes/workspace/api_resources.php');

	pg_assert_true(strpos($files, "empty(\$options['via_client_id']) && ((\$result['file_group'] === 0) || (trim((string) \$body) !== ''))) ? ws_voice_posted(") !== false, 'the panel asks for the head only');
	pg_assert_true(strpos($api, "if ((\$joined > 0) && (trim((string) (\$params['text'] ?? '')) === '')) {\n            // A file joining a group without words of its own asks nobody") !== false, 'the API asks for the head only');
}

// An earlier version of the conversation draws a group the page's edge cut
// whole, as the current one does: its files stood alone and the head drew
// part of them.
function test_ws_file_group_earlier_version_reads_groups_whole()
{
	pg_assert_same(3, substr_count(ws_file_groups_fixes_test_source('includes/workspace/eras.php'), 'return ws_file_group_whole('), 'the page, around and after');
}

// A group the page's edge cut brings the messages written between its
// files too: the next page is read before the oldest row, so a message
// between the head and the page went missing for good.
function test_ws_file_group_gaps_span_the_cut_group()
{
	$page = array(array('id' => 47, 'file_group' => 45), array('id' => 50, 'file_group' => 0), array('id' => 52, 'file_group' => 0));
	$extra = array(array('id' => 45, 'file_group' => 45), array('id' => 47, 'file_group' => 45));

	pg_assert_same(array(array(45, 47)), ws_file_group_gaps($page, $extra), 'older: the rows between the head and the page');
	pg_assert_same(array(array(52, 56)), ws_file_group_gaps($page, array(array('id' => 56, 'file_group' => 50))), 'newer: the rows between the page and a later file');
	pg_assert_same(array(), ws_file_group_gaps($page, array(array('id' => 47, 'file_group' => 47), array('id' => 50, 'file_group' => 47))), 'a group inside the page');
	pg_assert_same(array(), ws_file_group_gaps(array(), $extra), 'no page');
	pg_assert_same(array(), ws_file_group_gaps($page, $extra, 46), 'a sync after 46 reads nothing older again');
	pg_assert_same(array(array(45, 47)), ws_file_group_gaps($page, $extra, 30), 'a floor below the head');
	pg_assert_same(array(), ws_file_group_gaps(array(array('id' => 46)), array(array('id' => 45), array('id' => 47))), 'no row between');

	pg_assert_true(strpos(ws_file_groups_fixes_test_source('includes/fn/ws_file_groups.php'), 'foreach (ws_file_group_gaps($rows, $extra, $after) as $gap) {') !== false, 'ws_file_group_whole() reads the gaps');
}

// A pinned head that gave up its file, with no words and one file left,
// read as an empty line in the pin bar: it names that file.
function test_ws_file_group_face_names_the_first_file()
{
	$face = ws_file_group_face(array(
		array('file_id' => 0, 'file_name' => ''),
		array('file_id' => 11, 'file_name' => 'offer.pdf'),
	), function ($name) {
		return false;
	});

	pg_assert_same(1, $face['files'], 'one file left');
	pg_assert_same('offer.pdf', $face['name'] ?? null, 'its name');
	pg_assert_true(strpos(ws_file_groups_fixes_test_source('includes/workspace/pins.php'), "\$text = (string) \$face['name'];") !== false, 'the pin bar reads it');
}
