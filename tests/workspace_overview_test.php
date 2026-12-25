<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the workspace overview (includes/workspace/home.php, drawHome()
 * and its cards in assets/js/workspace.js): the greeting by the hour, the
 * line under it, today's calendar rows; the cards in their drawn order, a
 * task ticked off from it, a meeting's link, the waiting rows of the
 * approval and read-receipt files.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// The body of one method of the channel screen in workspace.js, or ''.
function workspace_overview_test_method($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/\n        ' . preg_quote($name, '/') . ': function \([^)]*\) \{\n(.*?)\n        \},\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_overview_greets_by_the_hour()
{
	$cases = array(
		0 => 'Good night', 4 => 'Good night', 5 => 'Good morning', 11 => 'Good morning',
		12 => 'Good afternoon', 17 => 'Good afternoon', 18 => 'Good evening', 22 => 'Good evening', 23 => 'Good night',
	);

	foreach ($cases as $hour => $words) {
		pg_assert_same($words, ws_home_greeting($hour), $hour . ':00');
	}
}

function test_workspace_overview_lead_says_the_counts_or_that_all_is_read()
{
	pg_assert_same(array('Everything is read and nothing is due today.'), ws_home_lead(array()), 'nothing new, nothing due');
	pg_assert_same(
		array('12 new messages', '1 mention', '2 approval requests', '1 read receipt asked of you', '3 tasks due today or overdue'),
		ws_home_lead(array('messages' => 12, 'mentions' => 1, 'approvals' => 2, 'acks' => 1, 'due' => 3))
	);
	pg_assert_same(array('1 new message', '1 task due today or overdue'), ws_home_lead(array('messages' => 1, 'mentions' => -2, 'due' => 1)), 'a count below one says nothing');
}

function test_workspace_overview_lead_opens_with_a_capital()
{
	pg_assert_same(array('Bugüne kadar bitmesi gereken 8 görev'), ws_home_lead_capitalised(array('bugüne kadar bitmesi gereken 8 görev')), 'a part starting with a word opens the line');
	pg_assert_same(array('Çok', 'bugüne kadar'), ws_home_lead_capitalised(array('çok', 'bugüne kadar')), 'only the line\'s first letter');
	pg_assert_same(array('2 yeni mesaj', 'bugüne kadar'), ws_home_lead_capitalised(array('2 yeni mesaj', 'bugüne kadar')), 'a count opens the line as it is');
	pg_assert_same(array(), ws_home_lead_capitalised(array()), 'nothing');
}

function test_workspace_overview_panel_heading_follows_the_view()
{
	$headings = ws_channels_screen_headings();

	foreach (array('channel', 'home', 'scheduled_actions', 'scheduled_messages') as $key) {
		pg_assert_true(isset($headings[$key]['heading'], $headings[$key]['description']), $key . ' has a heading and a description');
	}

	pg_assert_same('Today', $headings['home']['heading'], 'Today is called Today');
	pg_assert_true(strpos(workspace_overview_test_method('showHome'), "screenHeading('home');") !== false, 'Today sets its heading');
	pg_assert_true(strpos(workspace_overview_test_method('showScheduled'), "screenHeading(staff ? 'scheduled_actions' : 'scheduled_messages');") !== false, 'the scheduled lists set theirs');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace.php');
	pg_assert_true(strpos($page, "'headings'     => \$headings,") !== false, 'the screen hands the headings to the script');
}

function test_workspace_overview_calendar_rows_by_the_hour()
{
	$start = strtotime('2026-10-31 00:00:00');
	$end = strtotime('2026-10-31 23:59:59');
	$at = function ($time) {
		return strtotime('2026-10-31 ' . $time . ':00');
	};

	$rows = ws_home_calendar_rows(array(
		array('id' => 3, 'title' => 'Shoot', 'starts_at' => $at('20:00'), 'ends_at' => $at('21:00')),
		array('id' => 2, 'title' => 'Weekly', 'starts_at' => $at('17:00'), 'ends_at' => $at('19:00'), 'meeting_url' => 'https://meet.example.com/w'),
		array('id' => 1, 'title' => 'Call', 'starts_at' => $at('09:30'), 'ends_at' => $at('10:00')),
		array('id' => 4, 'title' => 'Holiday', 'all_day' => 1, 'starts_at' => $start, 'ends_at' => $end),
		array('id' => 5, 'title' => 'Overnight', 'starts_at' => strtotime('2026-10-30 22:00:00'), 'ends_at' => $at('08:00'), 'layer' => 'Home'),
	), $start, $end, $at('17:30'));

	pg_assert_same(array('Holiday', 'Overnight', 'Call', 'Weekly', 'Shoot'), array_column($rows, 'title'), 'all-day items first, then by the hour');
	pg_assert_same('', $rows[0]['time'], 'an all-day item has no hour');
	pg_assert_false($rows[0]['now'] || $rows[0]['past'], 'an all-day item is neither going on nor over');
	pg_assert_same(array('00:00', '08:00', 'Home'), array($rows[1]['time'], $rows[1]['until'], $rows[1]['layer']), 'begun yesterday: from midnight, with its calendar');
	pg_assert_true($rows[2]['past'] && !$rows[2]['now'], 'the morning call is over');
	pg_assert_true($rows[3]['now'] && !$rows[3]['past'], 'the meeting is going on');
	pg_assert_same('https://meet.example.com/w', $rows[3]['meeting_url']);
	pg_assert_true(!$rows[4]['now'] && !$rows[4]['past'], 'the shoot is still to come');
	pg_assert_false(array_key_exists('at', $rows[0]), 'the sort key is not sent');
}

function test_workspace_overview_calendar_shows_at_most_eight()
{
	$start = strtotime('2026-10-31 00:00:00');
	$items = array();

	for ($i = 1; $i <= 10; $i++) {
		$items[] = array('id' => $i, 'title' => 'Item ' . $i, 'starts_at' => $start + $i * 3600, 'ends_at' => $start + $i * 3600 + 1800);
	}

	$rows = ws_home_calendar_rows($items, $start, $start + 86399, $start);

	pg_assert_same(8, count($rows));
	pg_assert_same('Item 1', $rows[0]['title'], 'the earliest stay');
}

// The greeting only here, then the cards as drawn: waiting, due, calendar;
// the channels' news and the latest decisions; joining and what this is.
function test_workspace_overview_cards_in_their_order()
{
	$draw = workspace_overview_test_method('drawHome');
	$marks = array("t('home_greeting', data.greeting", 'data.lead', "t('home_new_channel')", 'self.homeWaiting(', 'self.homeDue(', 'self.homeCalendar(', 'self.homeDigest(', 'self.homeDecisions(', 'data.join.length', 'self.homeJoin(', 'self.homeAbout(');
	$last = -1;

	pg_assert_true($draw !== '', 'drawHome() is found');

	foreach ($marks as $mark) {
		$at = strpos($draw, $mark);

		pg_assert_true($at !== false, $mark . ' is drawn');
		pg_assert_true($at > $last, $mark . ' comes after the part before it');
		$last = (int) $at;
	}

	pg_assert_true(strpos(workspace_overview_test_method('showHome'), 'data.date') === false, 'the header holds the name alone; the day stands over the greeting');
}

function test_workspace_overview_cards_act_from_the_page()
{
	$due = workspace_overview_test_method('homeDue');
	$calendar = workspace_overview_test_method('homeCalendar');
	$waiting = workspace_overview_test_method('homeWaiting');

	pg_assert_contains('parts.mark(task, helpers, function () { self.showHome(false); })', $due, 'a task is ticked off from the overview');
	pg_assert_contains("taskDrawer.open(task.id", $due, 'the rest of the row opens it');
	pg_assert_contains('/^https?:/i.test(item.meeting_url)', $calendar, 'a meeting link is followed only when it is a web address');
	pg_assert_contains("call.rel = 'noopener noreferrer';", $calendar);
	pg_assert_contains('feature.homeRows(data, self, helpers, list)', $waiting, 'approvals and read receipts draw their own rows');

	foreach (array('workspace_approvals.js', 'workspace_acks.js') as $file) {
		pg_assert_contains('homeRows: homeRows', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file), $file . ' gives the overview its rows');
	}
}

function test_workspace_overview_texts_are_given()
{
	$texts = ws_home_js_strings();

	foreach (array('home_greeting', 'home_waiting', 'home_waiting_empty', 'home_due', 'home_calendar', 'home_calendar_more', 'home_calendar_empty', 'home_all_day', 'home_now', 'home_digest', 'home_digest_empty', 'home_digest_new') as $key) {
		pg_assert_true(isset($texts[$key]), $key . ' is given');
	}

	pg_assert_true(isset(ws_approvals_js_strings()['apv_home_asks']), 'an approval row says what is asked');
	pg_assert_true(isset(ws_acks_js_strings()['ack_home_asks']), 'a read-receipt row says what is asked');
}

function test_workspace_overview_due_reads_today_apart_from_the_overdue()
{
	pg_assert_true(function_exists('ws_home_due_filters'), 'the due card asks with its own filters');

	if (!function_exists('ws_home_due_filters')) {
		return;
	}

	$filters = ws_home_due_filters('2026-03-01', 6);

	pg_assert_same(
		array('scope' => 'mine', 'status' => 'open', 'today' => '2026-03-01', 'from' => '2026-03-01', 'to' => '2026-03-01', 'limit' => 6),
		$filters['today'],
		'the ones due today are read on their own, so overdue ones never take their places'
	);
	pg_assert_same(
		array('scope' => 'mine', 'status' => 'open', 'today' => '2026-03-01', 'from' => '0001-01-01', 'to' => '2026-02-28', 'limit' => 6),
		$filters['overdue'],
		'the overdue ones up to yesterday, an undated 0000-00-00 task left out by the first day'
	);
	pg_assert_same('2025-12-31', ws_home_due_filters('2026-01-01', 6)['overdue']['to'], 'yesterday across a year');
}

function test_workspace_overview_waiting_badge_counts_all_that_is_asked()
{
	$home = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/home.php');
	$draw = workspace_overview_test_method('drawHome');

	pg_assert_contains("'waiting_asked' => count(\$approvals) + count(\$acks) + count(\$questions),", $home, 'the server counts every approval, read receipt and question waiting, as the lead does');
	pg_assert_contains('+ (data.waiting_asked || 0);', $draw, 'the badge reads that count, not the five rows of each sent');
	pg_assert_false(strpos($draw, '(data.approvals || []).length') !== false, 'the badge no longer counts the rows sent');
}

function test_workspace_overview_talk_names_a_discussion_by_its_channel()
{
	pg_assert_true(function_exists('ws_home_talk_channel'), 'a waiting row names its place through one helper');

	if (!function_exists('ws_home_talk_channel')) {
		return;
	}

	$public = array('id' => 4, 'name' => 'sales', 'kind' => 'public');
	$private = array('id' => 5, 'name' => 'board', 'kind' => 'private');
	$thread = array('id' => 90, 'name' => 'Price of the March order', 'kind' => 'thread');

	pg_assert_same(array('id' => 4, 'name' => 'sales', 'private' => false), ws_home_talk_channel($public, null), 'a public channel by its name');
	pg_assert_same(array('id' => 5, 'name' => 'board', 'private' => true), ws_home_talk_channel($private, null), 'a private one with the lock');
	pg_assert_same(array('id' => 90, 'name' => 'board', 'private' => true), ws_home_talk_channel($thread, $private), 'a discussion by the channel it is in, opened by its own id');
	pg_assert_same(array('id' => 90, 'name' => 'sales', 'private' => false), ws_home_talk_channel($thread, $public));
	pg_assert_same(array('id' => 7, 'name' => 'Support', 'private' => true), ws_home_talk_channel(array('id' => 7, 'name' => 'Support', 'kind' => 'mailbox'), null), 'a mailbox room is not open to all');
}

function test_workspace_overview_calendar_leaves_out_what_ended_at_midnight()
{
	$start = strtotime('2026-10-31 00:00:00');
	$end = $start + 86399;
	$items = array(
		array('id' => 1, 'title' => 'Night shift', 'starts_at' => $start - 7200, 'ends_at' => $start),
		array('id' => 2, 'title' => 'Midnight reminder', 'starts_at' => $start, 'ends_at' => $start),
		array('id' => 3, 'title' => 'Into today', 'starts_at' => $start - 3600, 'ends_at' => $start + 60),
		array('id' => 4, 'title' => 'Tomorrow', 'starts_at' => $end + 1, 'ends_at' => $end + 3600),
	);

	$titles = array_map(function ($row) { return $row['title']; }, ws_home_calendar_rows($items, $start, $end, $start + 3600));

	pg_assert_same(array('Midnight reminder', 'Into today'), $titles, 'an item over at midnight or starting tomorrow is not today\'s');
}

function test_workspace_overview_coming_up_reads_dated_tasks_first()
{
	pg_assert_true(function_exists('ws_home_coming_filters'), 'Coming up asks with its own filters');

	if (!function_exists('ws_home_coming_filters')) {
		return;
	}

	pg_assert_same(
		array(
			array('scope' => 'mine', 'status' => 'open', 'today' => '2026-03-01', 'priority' => 'hot', 'soon' => 7, 'limit' => 5),
			array('scope' => 'mine', 'status' => 'open', 'today' => '2026-03-01', 'from' => '0001-01-01', 'limit' => 10),
			array('scope' => 'mine', 'status' => 'open', 'today' => '2026-03-01', 'limit' => 10),
		),
		ws_home_coming_filters('2026-03-01'),
		'the pressing ones, then the dated ones by their day (an undated 0000-00-00 task sorts before every date), then any'
	);
}

// An item that runs on past midnight ends at 24:00 today, as the calendars
// write it, not a minute before.
function test_workspace_overview_calendar_night_item_ends_at_24()
{
	$start = strtotime('2026-10-31 00:00:00');
	$end = $start + 86399;
	$rows = ws_home_calendar_rows(array(
		array('id' => 1, 'title' => 'Night shift', 'starts_at' => $start + 22 * 3600, 'ends_at' => $start + 30 * 3600),
		array('id' => 2, 'title' => 'Late shift', 'starts_at' => $start + 14 * 3600, 'ends_at' => $start + 22 * 3600),
		array('id' => 3, 'title' => 'Until midnight', 'starts_at' => $start + 23 * 3600, 'ends_at' => $end + 1),
	), $start, $end, $end);

	pg_assert_same(array('22:00', '24:00', '24:00'), array_column($rows, 'until'));
	pg_assert_true($rows[1]['now'] && !$rows[1]['past'], 'the night shift is still going on in the day\'s last second');
}

// What the person deleted for themselves is not quoted back to them.
function test_workspace_overview_leaves_out_messages_deleted_for_oneself()
{
	pg_assert_true(strpos(pg_test_function_source('ws_home_digest'), "ws_unread_hidden_sql(\$viewer['id'])") !== false, 'the last message of a channel');
	pg_assert_true(strpos(pg_test_function_source('ws_home_talk'), 'ws_unread_hidden_sql($me)') !== false, 'the replies and mentions');
}
