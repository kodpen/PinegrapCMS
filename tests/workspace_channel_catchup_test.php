<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the channel's catch-up line (ws_channel_catchup(),
 * includes/workspace/briefing.php): shown only when something came or a task
 * is late, its counts as words, and the message it opens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The module files hold functions and constants only; loading them runs nothing.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_workspace_channel_catchup_is_quiet_when_nothing_came()
{
	pg_assert_same(null, ws_channel_catchup(array()), 'no signals');
	pg_assert_same(null, ws_channel_catchup(array('messages' => 0, 'mentions' => 0, 'overdue' => 0, 'first_unread' => 40)), 'nothing new, nothing late');
}

function test_workspace_channel_catchup_says_the_counts_and_opens_the_first_mention()
{
	$line = ws_channel_catchup(array('messages' => 12, 'mentions' => 1, 'overdue' => 2, 'first_unread' => 40, 'first_mention' => 52));

	pg_assert_same('While you were away', $line['lead']);
	pg_assert_same(array('12 new messages', 'a mention', '2 overdue tasks'), $line['parts']);
	pg_assert_same(52, $line['go'], 'a mention is opened before the first unread');
	pg_assert_true($line['mention']);
	pg_assert_true($line['tasks']);
}

function test_workspace_channel_catchup_opens_the_first_unread_without_a_mention()
{
	$line = ws_channel_catchup(array('messages' => 1, 'first_unread' => 40));

	pg_assert_same(array('a new message'), $line['parts']);
	pg_assert_same(40, $line['go']);
	pg_assert_false($line['mention']);
	pg_assert_false($line['tasks']);
}

function test_workspace_channel_catchup_for_late_tasks_alone_opens_no_message()
{
	$line = ws_channel_catchup(array('overdue' => 1, 'first_unread' => 40));

	pg_assert_same('Waiting for you', $line['lead'], 'late tasks did not come while the reader was away');
	pg_assert_same(array('an overdue task'), $line['parts']);
	pg_assert_same(0, $line['go'], 'no message came, so none is offered');
	pg_assert_true($line['tasks']);
}

function test_workspace_channel_task_counts_leave_an_empty_due_date_out()
{
	$open = array(
		array('id' => 1, 'due_date' => '0000-00-00', 'status' => 'todo'),
		array('id' => 2, 'due_date' => null, 'status' => 'waiting'),
		array('id' => 3, 'due_date' => '2026-11-04', 'status' => 'doing'),
		array('id' => 4, 'due_date' => '2026-11-05', 'status' => 'todo'),
		array('id' => 5, 'due_date' => '2026-11-09', 'status' => 'todo'),
	);
	$people = array(1 => array(7), 3 => array(7, 8), 5 => array(8));

	$counts = ws_channel_task_counts($open, $people, 7, '2026-11-05');

	pg_assert_same(1, $counts['overdue'], 'a 0000-00-00 due date is no due date, not a late one');
	pg_assert_same(1, $counts['due_today']);
	pg_assert_same(1, $counts['waiting']);
	pg_assert_same(2, $counts['mine']);
}

// The line's look: a quiet pill in the rounder scope that never scrolls; only
// its summary does, and on a phone nothing in it is taller than its row.
function test_workspace_channel_catchup_is_a_quiet_pill_that_never_scrolls()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("var box = el('div', 'ws-catchup pg-round');", $js, 'the line is the rounder scope');
	pg_assert_contains("var close = button('pg-icon-button ws-catchup-close', '', 'bi-x-lg', t('close'));", $js, 'Close is the look\'s icon button');
	pg_assert_false(strpos($js, 'btn-close ws-catchup-close') !== false, 'not Bootstrap\'s close mark');

	$css = (string) pg_css_bundle_text('assets/css/backend.min.css');

	preg_match('/\n\.ws-catchup \{([^}]*)\}/', $css, $box);
	pg_assert_contains('background: var(--pg-quiet);', $box[1] ?? '', 'a quiet fill');
	pg_assert_contains('border-radius: var(--pg-radius-round);', $box[1] ?? '', 'a pill');
	pg_assert_false(strpos($box[1] ?? '', 'ws-accent') !== false, 'no violet');

	preg_match('/\n\.ws-strip > \.ws-catchup \{([^}]*)\}/', $css, $strip);
	pg_assert_false(strpos($strip[1] ?? '', 'overflow') !== false, 'the line itself never scrolls');

	preg_match('/\n\.ws-catchup-recap \{([^}]*)\}/', $css, $recap);
	pg_assert_contains('overflow-y: auto;', $recap[1] ?? '', 'only the summary scrolls');
	pg_assert_contains('max-height: 40vh;', $recap[1] ?? '');

	preg_match_all('/\n  \.ws-catchup-(?:action|close|row) \{([^}]*)\}/', $css, $phone);
	pg_assert_false(strpos(implode('', $phone[1]), 'margin-block: -') !== false, 'no negative margin lets a button stand taller than the row');
	pg_assert_false(strpos(implode('', $phone[1]), 'min-height: 2.5rem') !== false, 'no touch minimum past the look\'s button');
}
