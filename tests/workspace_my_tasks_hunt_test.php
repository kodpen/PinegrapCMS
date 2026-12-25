<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found on My Tasks (assets/js/workspace_my_tasks.js,
 * startTasks() in assets/js/workspace.js and the ws_tasks action of
 * includes/workspace/actions.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');

// The body of a top-level function of a Workspace script, or ''.
function workspace_my_tasks_hunt_test_function($file, $signature)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);

	if (!preg_match('/\n    function ' . preg_quote($signature, '/') . ' \{\n(.*?)\n    \}\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

// The ws_tasks case of the panel's Workspace actions, or ''.
function workspace_my_tasks_hunt_test_ws_tasks()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	return preg_match("/case 'ws_tasks':(.*?)case 'ws_board':/s", $source, $match) ? $match[1] : '';
}

// A space typed in the search box dropped the date groups and the add line
// and searched for titles holding a space; a trailing space missed titles.
function test_workspace_my_tasks_hunt_search_is_trimmed()
{
	$body = workspace_my_tasks_hunt_test_function('workspace.js', 'startTasks(root)');

	pg_assert_true($body !== '', 'startTasks() is found');
	pg_assert_contains('state.search = value.trim();', $body, 'the screen reads a blank search as none');

	$case = workspace_my_tasks_hunt_test_ws_tasks();

	pg_assert_true($case !== '', 'the ws_tasks case is found');
	pg_assert_contains("'search'        => trim((string) (\$request['search'] ?? '')),", $case, 'the server trims it as ws_channel_tasks does');
}

// "Urgent, due within a week" counted its week from the site's day while
// the groups, the due texts and Overdue read the reader's own day.
function test_workspace_my_tasks_hunt_soon_counts_from_the_readers_day()
{
	pg_assert_same('2026-12-06', ws_tasks_soon_last_day(7, '2026-11-29'));
	pg_assert_same('2027-01-01', ws_tasks_soon_last_day(3, '2026-12-29'), 'across a year');
	pg_assert_same('2026-03-30', ws_tasks_soon_last_day(1, '2026-03-29'), 'across a clock change');
	pg_assert_same(date('Y-m-d', strtotime('+7 days')), ws_tasks_soon_last_day(7, ''), 'no day handed in: the site\'s');
	pg_assert_same(date('Y-m-d', strtotime('+7 days')), ws_tasks_soon_last_day(7, '29.11.2026'), 'not a Y-m-d: the site\'s');
}

// Mark done by keyboard: the list drawn after the save lost the focus to
// the page's start; it now goes to the row that took the done one's place.
function test_workspace_my_tasks_hunt_mark_done_keeps_the_focus_in_the_list()
{
	$done = workspace_my_tasks_hunt_test_function('workspace_my_tasks.js', 'doneButton(task, h, onChange, tick)');

	pg_assert_true($done !== '', 'doneButton() is found');
	pg_assert_contains('var focused = (document.activeElement === node);', $done, 'read before the circle is disabled');
	pg_assert_contains('refocus = { at: rowPlace(node), until: Date.now() + 10000, list: listKind(node) }', $done);

	$list = workspace_my_tasks_hunt_test_function('workspace_my_tasks.js', 'list(container, tasks, grouped, h, onChange, fresh, counts)');

	pg_assert_same(2, substr_count($list, 'restoreFocus(box, \'list\');'), 'both the grouped and the plain list give it back');

	$restore = workspace_my_tasks_hunt_test_function('workspace_my_tasks.js', 'restoreFocus(box, kind)');

	pg_assert_contains('(active !== document.body) && document.body.contains(active)', $restore, 'never taken from where the reader went meanwhile');
	pg_assert_contains('var next = rows[Math.min(wanted.at, rows.length - 1)];', $restore);
	pg_assert_contains("(next.querySelector('.ws-today-task-open') || next).focus();", $restore, 'the row itself, but on Today the button in it');
}

// Enter, then Tab before the save answered, opened New task with the same
// title: saving it made the task twice.
function test_workspace_my_tasks_hunt_tab_waits_for_the_enter_save()
{
	$line = workspace_my_tasks_hunt_test_function('workspace_my_tasks.js', 'addLine(h, opts)');

	pg_assert_true($line !== '', 'addLine() is found');
	pg_assert_contains("if ((event.key === 'Tab') && title && !busy && !event.shiftKey", $line);
}
