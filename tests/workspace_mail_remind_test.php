<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Remind me later on an e-mail conversation
 * (includes/workspace/mail_remind.php): the times each choice names in the
 * person's zone, the conditions that set a conversation aside and bring it
 * back unread, the pane's offer, the schema step and the wiring. No
 * database.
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

function workspace_mail_remind_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

function test_workspace_mail_remind_time_in_the_persons_zone()
{
	// Wednesday 2026-11-18 22:30 UTC: already Thursday 01:30 in Istanbul.
	$now = gmmktime(22, 30, 0, 11, 18, 2026);

	pg_assert_same(array(true, $now + 3600), array_values(array_intersect_key(ws_mail_remind_time('hour', '', 'Europe/Istanbul', $now), array('ok' => 1, 'at' => 1))), 'in an hour');

	pg_assert_same(gmmktime(6, 0, 0, 11, 20, 2026), ws_mail_remind_time('morning', '', 'Europe/Istanbul', $now)['at'], 'tomorrow is Friday in Istanbul: 09:00 there');
	pg_assert_same(gmmktime(9, 0, 0, 11, 19, 2026), ws_mail_remind_time('morning', '', 'UTC', $now)['at'], 'tomorrow is Thursday in UTC');
	pg_assert_same(gmmktime(6, 0, 0, 11, 23, 2026), ws_mail_remind_time('week', '', 'Europe/Istanbul', $now)['at'], 'next week: Monday 09:00');

	$monday = gmmktime(12, 0, 0, 11, 23, 2026);
	pg_assert_same(gmmktime(9, 0, 0, 11, 30, 2026), ws_mail_remind_time('week', '', 'UTC', $monday)['at'], 'on a Monday, the Monday after');

	$sunday = gmmktime(12, 0, 0, 11, 22, 2026);
	pg_assert_same(gmmktime(9, 0, 0, 11, 23, 2026), ws_mail_remind_time('week', '', '', $sunday)['at'], 'on a Sunday, the next day; no zone reads as UTC');

	pg_assert_same(gmmktime(6, 30, 0, 11, 20, 2026), ws_mail_remind_time('at', '2026-11-20T09:30', 'Europe/Istanbul', $now)['at'], 'a chosen time in the zone');
}

function test_workspace_mail_remind_short_time()
{
	$now = gmmktime(12, 0, 0, 11, 15, 2026);
	$at = gmmktime(6, 0, 0, 11, 16, 2026);

	pg_assert_same('16 Nov 09:00', ws_mail_remind_short_time($at, $now, 'Europe/Istanbul', false, false), 'day, month and hour in the zone; no year, no zone');
	pg_assert_same('Nov 16 9:00 AM', ws_mail_remind_short_time($at, $now, 'Europe/Istanbul', true, true), 'month first, twelve hours');
	pg_assert_same('5 Jan 2027 09:00', ws_mail_remind_short_time(gmmktime(9, 0, 0, 1, 5, 2027), $now, 'UTC', false, false), 'the year when it is not this year');
	pg_assert_same('1 Jan 2027 01:30', ws_mail_remind_short_time(gmmktime(22, 30, 0, 12, 31, 2026), $now, 'Europe/Istanbul', false, false), 'the year as the zone reads it');
}

function test_workspace_mail_remind_time_refuses()
{
	$now = gmmktime(12, 0, 0, 11, 14, 2026);

	pg_assert_same('choice', ws_mail_remind_time('soon', '', 'UTC', $now)['error'], 'an unknown choice');
	pg_assert_same('missing', ws_mail_remind_time('at', '', 'UTC', $now)['error'], 'no time typed');
	pg_assert_same('past', ws_mail_remind_time('at', '2026-11-14T11:00', 'UTC', $now)['error'], 'in the past');
	pg_assert_same('too_far', ws_mail_remind_time('at', '2027-02-14T12:00', 'UTC', $now)['error'], 'past sixty days');
	pg_assert_same('format', ws_mail_remind_time('at', '2027-03-28T02:30', 'Europe/Berlin', $now)['error'], 'an hour the zone skips');

	foreach (array('choice', 'missing', 'format', 'past', 'too_far') as $error) {
		pg_assert_true(ws_mail_remind_error_text($error) !== '', $error . ' is told');
	}
}

function test_workspace_mail_remind_conditions()
{
	pg_assert_same('', ws_mail_remind_hidden_sql(7, false), 'nothing before the table is there');
	pg_assert_same('', ws_mail_remind_woken_sql(7, false));
	pg_assert_same('', ws_mail_remind_hidden_sql(0, true), 'nobody: nothing');

	$hidden = ws_mail_remind_hidden_sql(7, true);
	pg_assert_contains("NOT EXISTS (SELECT 1 FROM ws_mail_reminders mr WHERE mr.conversation_id = ws_mail_conversations.id AND mr.user_id = '7'", $hidden);
	pg_assert_contains("mr.kind = 'later' AND mr.woken_at = 0)", $hidden, 'only the person\'s own, still waiting');

	$woken = ws_mail_remind_woken_sql(7, true);
	pg_assert_contains("EXISTS (SELECT 1 FROM ws_mail_reminders mr", $woken);
	pg_assert_contains("mr.kind = 'later' AND mr.woken_at > 0)", $woken, 'back and not read since');

	pg_assert_same("channel_id IN (3) AND message_id > 0", ws_mail_list_where(array('view' => 'all', 'status' => 'all', 'holder' => 'all', 'overdue' => false), 7, array(3)),
		'the list is unchanged without the table');
}

function test_workspace_mail_remind_tool()
{
	pg_assert_same(null, ws_mail_remind_tool(false, true, null), 'not offered outside the team');
	pg_assert_same(null, ws_mail_remind_tool(true, false, null), 'nor before the table is there');
	pg_assert_same(array('on' => false, 'at' => 0, 'short' => '', 'text' => ''), ws_mail_remind_tool(true, true, null), 'offered, none set');

	$set = ws_mail_remind_tool(true, true, array('due_at' => gmmktime(9, 0, 0, 11, 20, 2026)));
	pg_assert_true($set['on'], 'one set');
	pg_assert_same(gmmktime(9, 0, 0, 11, 20, 2026), $set['at']);
	pg_assert_true($set['text'] !== '', 'says when');
	pg_assert_true(($set['short'] !== '') && (mb_strlen($set['short']) < mb_strlen($set['text'])), 'the button\'s label is the short time');

	foreach (ws_mail_remind_js_strings() as $key => $text) {
		pg_assert_true($text !== '', $key . ' has words');
	}
}

function test_workspace_mail_remind_step()
{
	$source = workspace_mail_remind_test_source('includes/migrations/2026.11.0.php');

	pg_assert_same(1, substr_count($source, "\tupgrade_2026_11_0_ws_mail_reminders();       // 11.0.212\n"), 'called once under 11.0.212');

	$step = strstr((string) strstr($source, 'function upgrade_2026_11_0_ws_mail_reminders'), "\n}\n", true);
	pg_assert_contains("install_create_table('ws_mail_reminders', \"CREATE TABLE ws_mail_reminders (", $step);

	foreach (array('conversation_id INT UNSIGNED', 'user_id         INT UNSIGNED', 'kind            VARCHAR(10)', 'item_id         INT UNSIGNED',
		'due_at          INT UNSIGNED', 'woken_at        INT UNSIGNED', 'created_at      INT UNSIGNED',
		'UNIQUE KEY uniq_person (conversation_id, user_id, kind)', 'KEY idx_due (woken_at, due_at)') as $part) {
		pg_assert_contains($part, $step, 'the shape the owner approved: ' . $part);
	}

	pg_assert_true(strpos($step, 'db(') === false, 'only the runner helpers');
	pg_assert_contains("'ws_mail_reminders',", workspace_mail_remind_test_source('install/index.php'), 'listed for a reinstall');
}

function test_workspace_mail_remind_wiring()
{
	pg_assert_contains("ws_mail_remind_new_mail(\$conversation_id, \$now);", workspace_mail_remind_test_source('includes/workspace/mail.php'), 'a new mail brings it back');
	pg_assert_contains("ws_mail_remind_new_mail(\$conversation_id, \$now);", workspace_mail_remind_test_source('includes/workspace/mail_phone.php'), 'a new WhatsApp or SMS message brings it back');

	$reminders = workspace_mail_remind_test_source('includes/workspace/reminders.php');
	pg_assert_contains('ws_mail_reminders_waiting()', $reminders, 'the job\'s first look');
	pg_assert_contains('ws_mail_reminders_run($limit);', $reminders, 'the general job wakes it');
	pg_assert_contains("/includes/workspace/mail_remind.php'", workspace_mail_remind_test_source('job.php'), 'loaded before the first look');

	pg_assert_contains("case 'mail_remind':", workspace_mail_remind_test_source('includes/workspace/notify.php'), 'the inbox line is described');
	pg_assert_true(in_array('mail_remind', pg_notification_mail_kinds(), true), 'the bell shows it with the Workspace off');
	pg_assert_true(in_array('ws_mail_remind', ws_mail_actions_without_workspace(), true), 'the action works with the Workspace off');

	pg_assert_contains('ws_mail_remind_hidden_sql(', workspace_mail_remind_test_source('includes/workspace/frame.php'), 'the list leaves it out (ws_mail_list_where())');
	pg_assert_contains('ws_mail_remind_woken_sql(', workspace_mail_remind_test_source('includes/workspace/frame.php'), 'unread when back (ws_mail_unread_sql())');
	pg_assert_contains('ws_mail_remind_read($user_id, $conversation_id);', workspace_mail_remind_test_source('includes/workspace/frame.php'), 'read: done (ws_mail_read_mark())');
	pg_assert_contains("'remind'     => function_exists('ws_mail_remind_tool')", workspace_mail_remind_test_source('includes/workspace/mail_pane.php'), 'offered on the pane');
	pg_assert_contains("h.api('ws_mail_remind'", workspace_mail_remind_test_source('assets/js/workspace_mail.js'), 'the screen asks for it');
}

function test_workspace_mail_no_answer_days_and_due()
{
	foreach (array(array('1', 1), array(3, 3), array('7', 7), array('', 0), array('2', 0), array('30', 0), array(array('3'), 0), array(null, 0)) as $case) {
		pg_assert_same($case[1], ws_mail_no_answer_days($case[0]), 'offered: ' . json_encode($case[0]));
	}

	$now = gmmktime(12, 0, 0, 11, 15, 2026);
	pg_assert_same($now + 3 * 86400, ws_mail_no_answer_due(3, 0, $now), 'sent at once: from now');
	pg_assert_same($now + 3600 + 86400, ws_mail_no_answer_due(1, $now + 3600, $now), 'sent later: from its sending');
	pg_assert_same($now + 10 + 7 * 86400, ws_mail_no_answer_due(7, $now + 10, $now), 'waiting for Undo: from its sending');
	pg_assert_same($now + 86400, ws_mail_no_answer_due(1, $now - 50, $now), 'a past send time counts from now');
}

function test_workspace_mail_no_answer_left()
{
	foreach (array('', 'sent', 'queued', 'later', 'external') as $state) {
		pg_assert_true(ws_mail_no_answer_left($state), $state . ' left or is leaving');
	}

	foreach (array('draft', 'failed') as $state) {
		pg_assert_false(ws_mail_no_answer_left($state), $state . ': nothing to wait for');
	}

	// The item's row is gone: its draft was deleted, or sent again as a new item.
	pg_assert_false(ws_mail_no_answer_left(null), 'no item row: nothing to wait for');

	pg_assert_contains('No answer yet', ws_mail_no_answer_badge_html(), 'the row\'s and pane\'s words');
	pg_assert_contains('badge theme-warning', ws_mail_no_answer_badge_html());
}

function test_workspace_mail_no_answer_wiring()
{
	$actions = workspace_mail_remind_test_source('includes/workspace/actions.php');
	pg_assert_same(2, substr_count($actions, "ws_mail_no_answer_set(\$viewer, \$result, \$request['remind_days'] ?? 0, time());"), 'Reply by e-mail and New e-mail');

	$module = workspace_mail_remind_test_source('includes/workspace/mail_remind.php');
	pg_assert_contains("db(\"DELETE FROM ws_mail_reminders WHERE conversation_id = '\" . (int) \$conversation_id . \"' AND kind = '\" . WS_MAIL_REMIND_NO_ANSWER . \"'\");", $module, 'an incoming mail ends it');
	pg_assert_contains("\$no_answer ? 'mail_no_answer' : 'mail_remind'", $module, 'its own inbox kind');

	pg_assert_contains("case 'mail_no_answer':", workspace_mail_remind_test_source('includes/workspace/notify.php'));
	pg_assert_true(in_array('mail_no_answer', pg_notification_mail_kinds(), true), 'the bell shows it with the Workspace off');
	pg_assert_contains('ws_mail_no_answer_ids($viewer_id, $ids)', workspace_mail_remind_test_source('includes/workspace/mail_list.php'), 'the writer\'s row');
	pg_assert_contains("\$pane['no_answer']", workspace_mail_remind_test_source('includes/workspace/mail_pane.php'), 'the pane');

	$script = workspace_mail_remind_test_source('assets/js/workspace_mail.js');
	pg_assert_same(2, substr_count($script, 'var noAnswer = noAnswerField(h);'), 'on both forms');
	pg_assert_same(2, substr_count($script, 'post.remind_days = noAnswer.value();'), 'posted by both');
}

// An API caller's moment is written as the form's typed time in the person's
// zone, so Send later's limits hold for it.
function test_workspace_mail_remind_local()
{
	$at = gmmktime(7, 30, 45, 12, 6, 2026);

	pg_assert_same('2026-12-06T10:30', ws_mail_remind_local($at, 'Europe/Istanbul'), 'seconds dropped, in the zone');
	pg_assert_same('2026-12-06T07:30', ws_mail_remind_local($at, ''), 'no zone: UTC');
	pg_assert_same('2026-12-06T07:30', ws_mail_remind_local($at, 'Not/AZone'), 'an unknown zone: UTC');

	$now = gmmktime(7, 0, 0, 12, 6, 2026);
	$time = ws_mail_remind_time('at', ws_mail_remind_local($at, 'Europe/Istanbul'), 'Europe/Istanbul', $now);
	pg_assert_same(array(true, $at - 45), array($time['ok'], $time['at']), 'the same moment back, to the minute');
	pg_assert_same('past', ws_mail_remind_time('at', ws_mail_remind_local($now + 60, 'Europe/Istanbul'), 'Europe/Istanbul', $now)['error'], 'under 5 minutes ahead');
}

// The inbox line of a reminder names the conversation: by its subject, and
// a WhatsApp or SMS conversation (no subject) by the customer or the number,
// never "(no subject)" with nothing under it.
function test_workspace_mail_remind_line()
{
	$mail = array('subject' => 'Order 1045', 'customer_name' => 'Ayşe Kaya', 'customer_email' => 'ayse@example.com', 'customer_phone' => '');

	pg_assert_same(array('subject' => 'Order 1045', 'body' => 'Ayşe Kaya'), ws_mail_remind_line($mail), 'an e-mail: its subject, the customer under it');
	pg_assert_same(array('subject' => 'Order 1045', 'body' => 'ayse@example.com'), ws_mail_remind_line(array('customer_name' => ' ') + $mail), 'no name: the address');
	pg_assert_same(array('subject' => lang('(no subject)'), 'body' => 'Ayşe Kaya'), ws_mail_remind_line(array('subject' => '') + $mail), 'an e-mail without a subject');

	$phone = array('subject' => '', 'customer_name' => 'Ali Veli', 'customer_email' => '', 'customer_phone' => '905551112233');

	pg_assert_same(array('subject' => 'Ali Veli', 'body' => '+905551112233'), ws_mail_remind_line($phone), 'a WhatsApp or SMS conversation: the customer, the number under it');
	pg_assert_same(array('subject' => '+905551112233', 'body' => ''), ws_mail_remind_line(array('customer_name' => '') + $phone), 'no name: the number');
	pg_assert_same(array('subject' => lang('(no subject)'), 'body' => ''), ws_mail_remind_line(null), 'the conversation gone');
	pg_assert_same(array('subject' => lang('(no subject)'), 'body' => ''), ws_mail_remind_line(array('subject' => '', 'customer_name' => '', 'customer_email' => '')), 'before the phone column');
}

// Send now on a mail set for later: its no-answer reminder counts from now,
// not from the time it was set to leave; one that came due already stays.
function test_workspace_mail_no_answer_due_after_send_now()
{
	$now = 1767225600;
	$send_at = $now + 30 * 86400;
	$due = ws_mail_no_answer_due(3, $send_at, $now - 60);

	pg_assert_same($now + 3 * 86400, ws_mail_no_answer_due_now($due, $send_at, $now), 'three days from the moment it left');
	pg_assert_same($due, ws_mail_no_answer_due_now($due, $now - 5, $now), 'a time already passed changes nothing');
	pg_assert_contains('ws_mail_no_answer_sent_now(', pg_test_function_source('ws_mail_later_send_now'), 'Send now moves it');
}

// The row of a conversation set aside leaves the list, but not a search,
// which still finds it; a list left without rows is asked again, so it says
// it is empty or brings the next rows.
function test_workspace_mail_remind_row_and_empty_list()
{
	$script = str_replace("\r\n", "\n", workspace_mail_remind_test_source('assets/js/workspace_mail.js'));
	$remind = (string) strstr((string) strstr($script, '        function remind(offer) {'), "\n        }\n", true);

	pg_assert_contains("if (row && row.parentNode && !searching()) {", $remind, 'a search keeps the row');
	pg_assert_contains("if (gone && !root.querySelector('[data-ws-mail-row]')) {\n                        refresh();", $remind, 'the last row gone: the list is asked again');
	pg_assert_true(strpos($remind, 'close();') < strpos($remind, "if (gone &&"), 'once the pane is closed, so no conversation is marked open');

	$searching = (string) strstr((string) strstr($script, '        function searching() {'), "\n        }\n", true);

	pg_assert_contains("new URLSearchParams(window.location.search).get('q')", $searching, 'the search of the address, as refresh() reads it');
}
