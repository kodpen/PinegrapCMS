<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor and a Workspace conversation's files: a file of
 * a channel's or note's folder opens, saves and sends only for the people
 * get_file.php serves it to (pg_image_editor_workspace_closed()), not for
 * every member of staff, whom the folder's edit check lets through.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_file_gate.php');

function test_image_editor_workspace_verdict_channel_folder()
{
	pg_assert_true(function_exists('pg_image_editor_workspace_verdict'), 'pg_image_editor_workspace_verdict() exists');

	if (!function_exists('pg_image_editor_workspace_verdict')) {
		return;
	}

	pg_assert_same('refuse', pg_image_editor_workspace_verdict(false, 'private', 1, true, false, false, false), 'a designer outside a private channel');
	pg_assert_same('refuse', pg_image_editor_workspace_verdict(false, 'mailbox', 0, true, false, true, false), 'an administrator never inspects a mailbox room');
	pg_assert_same('open', pg_image_editor_workspace_verdict(false, 'private', 2, true, true, false, false), 'a manager in the channel');
	pg_assert_same('open', pg_image_editor_workspace_verdict(false, 'public', 2, true, false, false, false), 'the team, a public channel');
	pg_assert_same('open', pg_image_editor_workspace_verdict(false, 'private', 1, true, false, true, false), 'staff who opened it for inspection');
	pg_assert_same('folder', pg_image_editor_workspace_verdict(false, 'private', 3, true, false, false, false), 'a user is left to the folder');
}

function test_image_editor_workspace_verdict_legacy_attachment()
{
	if (!function_exists('pg_image_editor_workspace_verdict')) {
		pg_assert_true(false, 'pg_image_editor_workspace_verdict() is missing');
		return;
	}

	pg_assert_same('refuse', pg_image_editor_workspace_verdict(true, 'private', 1, true, false, false, false), 'staff outside the channel');
	pg_assert_same('open', pg_image_editor_workspace_verdict(true, 'private', 3, true, true, false, false), 'a member');
	pg_assert_same('refuse', pg_image_editor_workspace_verdict(true, 'public', 1, true, false, false, true), 'its message deleted');
	pg_assert_same('refuse', pg_image_editor_workspace_verdict(true, '', 0, true, false, false, false), 'no message carries it');
	pg_assert_same('refuse', pg_image_editor_workspace_verdict(true, 'public', 3, false, false, false, false), 'out of the team');
}

function test_image_editor_file_gates_ask_workspace()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

	foreach (array('pg_image_editor_file', 'pg_image_editor_canvas_file', 'pg_image_editor_svg_file', 'pg_image_editor_animation_open', 'pg_image_editor_action_animation') as $name) {
		$start = strpos($source, "\nfunction " . $name . '(');
		$end = ($start === false) ? false : strpos($source, "\nfunction ", $start + 10);
		$body = ($start === false) ? '' : substr($source, $start, ($end === false) ? strlen($source) : $end - $start);

		pg_assert_contains('pg_image_editor_workspace_closed(', $body, $name . '() asks whether a conversation\'s file is closed');
	}
}

function test_image_editor_closed_folders_of()
{
	pg_assert_true(function_exists('pg_image_editor_closed_folders_of'), 'pg_image_editor_closed_folders_of() exists');

	if (!function_exists('pg_image_editor_closed_folders_of')) {
		return;
	}

	$rows = array(
		array('folder_id' => '1', 'folder_parent' => '0'),
		array('folder_id' => '5', 'folder_parent' => '0'),
		array('folder_id' => '6', 'folder_parent' => '5'),
		array('folder_id' => '7', 'folder_parent' => '6'),
		array('folder_id' => '8', 'folder_parent' => '1'),
		array('folder_id' => '9', 'folder_parent' => '0'));

	pg_assert_same(array(9), pg_image_editor_closed_folders_of(array(9), 0, $rows), 'no Workspace folder: the bin alone');
	pg_assert_same(array(9, 5, 6, 7), pg_image_editor_closed_folders_of(array('9'), 5, $rows), 'the Workspace folder and every folder below it');
	pg_assert_same(array(5, 6, 7), pg_image_editor_closed_folders_of(array(), 5, $rows), 'without a bin');
}

function test_image_editor_lists_leave_out_the_workspace()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

	foreach (array('pg_image_editor_action_sticker_files', 'pg_image_editor_action_sound_files', 'pg_image_editor_action_video_files') as $name) {
		$start = strpos($source, "\nfunction " . $name . '(');
		$end = ($start === false) ? false : strpos($source, "\nfunction ", $start + 10);
		$body = ($start === false) ? '' : substr($source, $start, ($end === false) ? strlen($source) : $end - $start);

		pg_assert_contains('pg_image_editor_closed_folder_ids()', $body, $name . '() leaves the closed folders out');
	}
}
