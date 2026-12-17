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
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

	foreach (array('pg_image_editor_file', 'pg_image_editor_canvas_file', 'pg_image_editor_svg_file', 'pg_image_editor_animation_open', 'pg_image_editor_action_animation') as $name) {
		$start = strpos($source, "\nfunction " . $name . '(');
		$end = ($start === false) ? false : strpos($source, "\nfunction ", $start + 10);
		$body = ($start === false) ? '' : substr($source, $start, ($end === false) ? null : $end - $start);

		pg_assert_contains('pg_image_editor_workspace_closed(', $body, $name . '() asks whether a conversation\'s file is closed');
	}
}
