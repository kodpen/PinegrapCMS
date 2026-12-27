<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the channel's catch-up line (ws_channel_catchup(),
 * includes/workspace/briefing.php): shown only when something came or a task
 * is late, its counts as words, and the message it opens; what the screen
 * still shows of it once a mention was gone to or the line closed
 * (catchupShown() of workspace.js, run under node).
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

// The module files hold functions and constants only; loading them runs nothing.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/briefing.php');

function test_workspace_channel_catchup_is_quiet_when_nothing_came()
{
	pg_assert_same(null, ws_channel_catchup(array()), 'no signals');
	pg_assert_same(null, ws_channel_catchup(array('messages' => 0, 'mentions' => 0, 'overdue' => 0, 'first_unread' => 40)), 'nothing new, nothing late');
}

function test_workspace_channel_catchup_says_the_counts_and_opens_the_first_mention()
{
	$line = ws_channel_catchup(array('messages' => 12, 'overdue' => 2, 'first_unread' => 40, 'newest' => 70, 'mention_ids' => array(52)));

	pg_assert_same('While you were away', $line['lead']);
	pg_assert_same(array('12 new messages', 'a mention', '2 overdue tasks'), $line['parts']);
	pg_assert_same(1, $line['mention_part'], 'where the mentions\' words stand');
	pg_assert_same(52, $line['go'], 'a mention is opened before the first unread');
	pg_assert_same(40, $line['unread']);
	pg_assert_true($line['mention']);
	pg_assert_same(array(52), $line['mentions']);
	pg_assert_same(70, $line['newest'], 'the newest message the line stands for');
	pg_assert_true($line['tasks']);
}

function test_workspace_channel_catchup_names_every_unread_mention_and_the_newest()
{
	$line = ws_channel_catchup(array('mention_ids' => array(31, 44, 58)));

	pg_assert_same(array('3 mentions'), $line['parts']);
	pg_assert_same(0, $line['mention_part']);
	pg_assert_same(31, $line['go']);
	pg_assert_same(array(31, 44, 58), $line['mentions']);
	pg_assert_same(58, $line['newest'], 'with nothing new, the last mention');
	pg_assert_same(0, $line['unread']);
}

function test_workspace_channel_catchup_opens_the_first_unread_without_a_mention()
{
	$line = ws_channel_catchup(array('messages' => 1, 'first_unread' => 40));

	pg_assert_same(array('a new message'), $line['parts']);
	pg_assert_same(-1, $line['mention_part']);
	pg_assert_same(40, $line['go']);
	pg_assert_same(40, $line['newest'], 'no newest given: the first unread');
	pg_assert_false($line['mention']);
	pg_assert_false($line['tasks']);
}

function test_workspace_channel_catchup_for_late_tasks_alone_opens_no_message()
{
	$line = ws_channel_catchup(array('overdue' => 1, 'first_unread' => 40));

	pg_assert_same('Waiting for you', $line['lead'], 'late tasks did not come while the reader was away');
	pg_assert_same(array('an overdue task'), $line['parts']);
	pg_assert_same(0, $line['go'], 'no message came, so none is offered');
	pg_assert_same(0, $line['newest'], 'late tasks alone stand for no message');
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

// The news is a pill that floats over the conversation from a holder with no
// height; of the catch-up only the summary in the bar's panel scrolls.
function test_workspace_channel_catchup_floats_as_a_pill_and_only_its_summary_scrolls()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_false(strpos($js, 'ws-catchup-row') !== false, 'no line of its own');
	pg_assert_false(strpos($css, '.ws-catchup') !== false, 'nor its rules');

	preg_match('/\n\.ws-news \{([^}]*)\}/', $css, $holder);
	pg_assert_contains('height: 0;', $holder[1] ?? '', 'the conversation keeps its height');
	pg_assert_contains('pointer-events: none;', $holder[1] ?? '', 'what is beside the pill can be pressed');

	preg_match('/\n\.ws-news-pill \{([^}]*)\}/', $css, $pill);
	pg_assert_contains('position: absolute;', $pill[1] ?? '', 'the pill floats');
	pg_assert_contains('box-shadow: var(--pg-shadow-float);', $pill[1] ?? '');
	pg_assert_false(strpos($pill[1] ?? '', 'overflow') !== false, 'and never scrolls');
	pg_assert_contains('body.ws-keyboard .ws-center > .ws-news', $css, 'not drawn with the keyboard up');

	preg_match('/\n\.ws-chbar-recap \{([^}]*)\}/', $css, $recap);
	pg_assert_contains('overflow-y: auto;', $recap[1] ?? '', 'a long summary scrolls');
	pg_assert_contains('max-height: 40vh;', $recap[1] ?? '');

	pg_assert_same(1, substr_count($js, "api('ws_brief_recap'"), 'the pill and the panel ask for one summary');
	pg_assert_contains("            // Without an AI connected there is no summary to offer.\n            if (facts.recap) {", $js);
}

// Runs catchupShown(), catchupSeenAfterGo(), newsPill() and newsPlace() of
// workspace.js under node over the cases; false when node is missing, null when the functions are
// not found.
function workspace_channel_catchup_test_js($cases)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/^    function catchupShown\(line, seen, today\) \{.*?^    \}$/ms', $source, $shown)
		|| !preg_match('/^    function catchupSeenAfterGo\(line, shown, seen\) \{.*?^    \}$/ms', $source, $after)
		|| !preg_match('/^    function newsPill\(shown, messages, gone\) \{.*?^    \}$/ms', $source, $pill)
		|| !preg_match('/^    function newsPlace\(top, height, end, panel, call\) \{.*?^    \}$/ms', $source, $place)) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwscu');

	if ($file === false) {
		return false;
	}

	file_put_contents($file, $shown[0] . "\n" . $after[0] . "\n" . $pill[0] . "\n" . $place[0] . "\n"
		. 'var cases = ' . json_encode($cases) . ';' . "\n"
		. 'console.log(JSON.stringify(cases.map(function (c) {' . "\n"
		. '    if (c.place) { return newsPlace.apply(null, c.place); }' . "\n"
		. '    if (c.pill) { return newsPill(catchupShown(c.line, c.seen, c.today), c.messages || 0, !!c.gone); }' . "\n"
		. '    if (c.go) { var s = catchupShown(c.line, c.seen, c.today); return catchupSeenAfterGo(c.line, s, c.seen); }' . "\n"
		. '    return catchupShown(c.line, c.seen, c.today);' . "\n"
		. '})));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

// Go to where you were mentioned steps through the mentions waiting, the
// count going down, and takes the line away after the last; Go to new
// messages and Done take it away; a message newer than what was dismissed
// brings it back, counting only the mentions not yet gone to; late tasks
// alone are closed for the day. The chip and the pill read the same line;
// Close takes the pill alone.
function test_workspace_channel_catchup_goes_away_once_used_and_comes_back_with_news()
{
	$three = ws_channel_catchup(array('messages' => 4, 'first_unread' => 30, 'newest' => 60, 'mention_ids' => array(31, 44, 58)));
	$plain = ws_channel_catchup(array('messages' => 2, 'first_unread' => 40, 'newest' => 41));
	$tasks = ws_channel_catchup(array('overdue' => 1));
	$later = ws_channel_catchup(array('messages' => 1, 'first_unread' => 75, 'newest' => 75, 'mention_ids' => array(31, 44, 58, 75)));

	$result = workspace_channel_catchup_test_js(array(
		array('line' => $three, 'seen' => null, 'today' => '2026-12-06'),
		array('line' => $three, 'seen' => null, 'today' => '2026-12-06', 'go' => true),
		array('line' => $three, 'seen' => array('upto' => 31), 'today' => '2026-12-06'),
		array('line' => $three, 'seen' => array('upto' => 44), 'today' => '2026-12-06', 'go' => true),
		array('line' => $three, 'seen' => array('upto' => 60), 'today' => '2026-12-06'),
		array('line' => $plain, 'seen' => null, 'today' => '2026-12-06', 'go' => true),
		array('line' => $plain, 'seen' => array('upto' => 41), 'today' => '2026-12-07'),
		array('line' => $later, 'seen' => array('upto' => 60), 'today' => '2026-12-06'),
		array('line' => $tasks, 'seen' => array('upto' => 60, 'day' => '2026-12-06'), 'today' => '2026-12-06'),
		array('line' => $tasks, 'seen' => array('upto' => 60, 'day' => '2026-12-05'), 'today' => '2026-12-06'),
		array('line' => $three, 'seen' => null, 'today' => '2026-12-06', 'pill' => true, 'messages' => 4),
		array('line' => $three, 'seen' => null, 'today' => '2026-12-06', 'pill' => true, 'messages' => 4, 'gone' => true),
		array('line' => $three, 'seen' => array('upto' => 60), 'today' => '2026-12-06', 'pill' => true, 'messages' => 4),
		array('line' => $plain, 'seen' => null, 'today' => '2026-12-06', 'pill' => true, 'messages' => 2),
		array('line' => $later, 'seen' => array('upto' => 60), 'today' => '2026-12-06', 'pill' => true, 'messages' => 1),
		array('line' => $tasks, 'seen' => null, 'today' => '2026-12-06', 'pill' => true),
	));

	pg_assert_true($result !== null, 'workspace.js defines catchupShown(), catchupSeenAfterGo(), newsPill() and newsPlace()');

	if ($result === false) {
		return;
	}

	pg_assert_same(array('go' => 31, 'mention' => true, 'mentions' => 3, 'tasks' => false), $result[0], 'three mentions: the first');
	pg_assert_same(31, $result[1]['upto'], 'the press marks the mention gone to, two still wait');
	pg_assert_same(array('go' => 44, 'mention' => true, 'mentions' => 2, 'tasks' => false), $result[2], 'the count goes down and the button leads to the next');
	pg_assert_same(60, $result[3]['upto'], 'after the last mention the whole line is done');
	pg_assert_same(null, $result[4], 'nothing newer than what was handled: no line, on any later open');
	pg_assert_same(41, $result[5]['upto'], 'Go to new messages takes the line away');
	pg_assert_same(null, $result[6], 'remembered by the message, not by the day');
	pg_assert_same(array('go' => 75, 'mention' => true, 'mentions' => 1, 'tasks' => false), $result[7], 'a later mention brings the line back, the old ones left out');
	pg_assert_same(null, $result[8], 'late tasks alone, closed today');
	pg_assert_same(array('go' => 0, 'mention' => false, 'mentions' => 0, 'tasks' => true), $result[9], 'closed yesterday: shown again');

	pg_assert_same(array('count' => 4, 'mentions' => 3), $result[10], 'the pill says the same news');
	pg_assert_same(null, $result[11], 'Close, Go or the "New" line read: no pill in this visit');
	pg_assert_same(array('go' => 31, 'mention' => true, 'mentions' => 3, 'tasks' => false), $result[0], 'and Close leaves the chip its count');
	pg_assert_same(null, $result[12], 'Done takes both');
	pg_assert_same(array('count' => 2, 'mentions' => 0), $result[13], 'without a mention');
	pg_assert_same(array('count' => 1, 'mentions' => 1), $result[14], 'news after Done brings the pill back');
	pg_assert_same(null, $result[15], 'late tasks alone draw no pill');
}

// The pill steps aside where it would cover what cannot be moved out from
// under it, and is back after.
function test_workspace_channel_news_pill_steps_aside_for_what_it_would_cover()
{
	$result = workspace_channel_catchup_test_js(array(
		array('place' => array(400, 600, 600, false, null)),
		array('place' => array(0, 600, 900, false, null)),
		array('place' => array(0, 600, 240, false, null)),
		array('place' => array(0, 600, 493, false, null)),
		array('place' => array(400, 190, 190, false, null)),
		array('place' => array(400, 600, 600, true, null)),
		array('place' => array(400, 600, 600, false, array('top' => -80, 'bottom' => 40))),
		array('place' => array(400, 600, 600, false, array('top' => 300, 'bottom' => 500))),
	));

	pg_assert_true($result !== null, 'workspace.js defines newsPlace()');

	if ($result === false) {
		return;
	}

	pg_assert_same(10, $result[0], 'the top centre');
	pg_assert_same(-1, $result[1], 'the first lines and "Older messages" stand there');
	pg_assert_same(250, $result[2], 'a conversation shorter than the pane (folded application lines): under its last line');
	pg_assert_same(-1, $result[3], 'no room under it beside the jump to the newest message');
	pg_assert_same(-1, $result[4], 'a pane too low');
	pg_assert_same(-1, $result[5], 'the open panel');
	pg_assert_same(-1, $result[6], 'a call\'s window over its place');
	pg_assert_same(10, $result[7], 'one that stands elsewhere');
}
