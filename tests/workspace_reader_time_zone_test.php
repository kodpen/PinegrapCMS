<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a colleague whose time zone is not the site's, at work in the
 * Workspace: "Today", "Tomorrow" and "overdue" of a task are said by their
 * own day wherever the Workspace says them.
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

/**
 * Runs $script in a fresh PHP as a signed-in person of $user_zone on a site
 * in $site_zone: both are constants, so one process holds one pair. The
 * script leaves its answer in $answer. Null when PHP cannot be started again.
 */
function workspace_reader_time_zone_run($site_zone, $user_zone, $script)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgzone');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. "define('SOFTWARE_LANGUAGE', 'en');\ndefine('DATE_FORMAT', 'day_month');\ndefine('TIME_FORMAT', 'twenty_four_hours');\n"
		. "define('USER_LOGGED_IN', true);\ndefine('USER_ID', 7);\ndefine('USER_TIMEZONE', " . var_export($user_zone, true) . ");\n"
		. 'date_default_timezone_set(' . var_export($site_zone, true) . ");\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. 'require_once($pg_dir . \'/includes/workspace/bootstrap.php\');' . "\n"
		. $script . "\n" . 'echo json_encode($answer);' . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$answer = json_decode(implode("\n", $lines), true);

	return is_array($answer) ? $answer : array('error' => implode("\n", $lines));
}

/**
 * A pair of zones whose days differ at this moment, whatever the hour the
 * tests run at: Kiritimati (UTC+14) and Pago Pago (UTC-11) are 25 hours
 * apart, so theirs always do.
 */
function workspace_reader_time_zone_pairs()
{
	return array(
		array('Pacific/Pago_Pago', 'Pacific/Kiritimati'),
		array('Pacific/Kiritimati', 'Pacific/Pago_Pago'),
	);
}

// My Tasks called a task late while the line above Messages and the
// dashboard's greeting did not, or the other way round: they counted by the
// site's day.
function test_workspace_reader_time_zone_counts_late_tasks_by_the_readers_day()
{
	$channel = pg_test_function_source('ws_channel_briefing');
	pg_assert_contains('$today = ws_task_reader_today();', $channel, 'the line above Messages');
	pg_assert_contains('$me, $today)', $channel, 'counts with it');

	$dashboard = pg_test_function_source('ws_dashboard_signals');
	pg_assert_contains('$tasks_day = ws_task_reader_today();', $dashboard, 'the daily briefing');
	pg_assert_contains("t.due_date < '\" . e(\$tasks_day) . \"' THEN", $dashboard, 'late');
	pg_assert_contains("t.due_date = '\" . e(\$tasks_day) . \"' THEN", $dashboard, 'due today');
	pg_assert_contains('ws_task_due_label($task, $tasks_day)', $dashboard, 'the task handed over');
	pg_assert_contains('ws_events_between($today, $today)', $dashboard, 'the calendar keeps the site\'s day');
}

// "/task Call Ayşe today" stored the site's day: for a person already on the
// next one the new task stood under Overdue, for one behind it under
// Tomorrow.
function test_workspace_reader_time_zone_typed_day_is_the_readers()
{
	foreach (workspace_reader_time_zone_pairs() as $pair) {
		$answer = workspace_reader_time_zone_run($pair[0], $pair[1], <<<'PHP'
require_once($pg_dir . '/includes/workspace/commands.php');
require_once($pg_dir . '/includes/workspace/task_work.php');
require_once($pg_dir . '/includes/workspace/meetings.php');
$days = ws_command_suggestions('en');
$own = new DateTime('now', new DateTimeZone(USER_TIMEZONE));
$item = ws_checklist_item_task_fields('Call the printer tomorrow', 7, array());
$answer = array(
	'own' => $own->format('Y-m-d'),
	'after' => $own->modify('+1 day')->format('Y-m-d'),
	'site' => date('Y-m-d'),
	'item' => $item['due_date'],
	'tasks' => $days['task_dates'][0],
	'plans' => $days['dates'][0],
	'own_label' => ws_day_label(ws_task_reader_today()),
	'site_label' => ws_day_label(date('Y-m-d')),
);
PHP
		);

		if ($answer === null) {
			return;
		}

		pg_assert_false(isset($answer['error']), (string) ($answer['error'] ?? ''));
		pg_assert_true($answer['own'] !== $answer['site'], 'the pair is on two days');
		pg_assert_same($answer['after'], $answer['item'], 'an item\'s "tomorrow" follows the day of ' . $pair[1]);
		pg_assert_same(array('value' => 'today', 'meta' => $answer['own_label'], 'top' => true), $answer['tasks'], 'the day offered after /task');
		pg_assert_same(array('value' => 'today', 'meta' => $answer['site_label'], 'top' => true), $answer['plans'], 'a plan\'s day stays the site\'s');
	}
}

// Each place that reads a task's day out of words, and the script that shows
// the day a word means.
function test_workspace_reader_time_zone_every_typed_task_day()
{
	pg_assert_contains('ws_command_parse_task($text, ws_task_reader_today())', pg_test_function_source('ws_command_task'), '/task');
	pg_assert_contains('ws_command_parse_task($rest, ws_task_reader_today())', pg_test_function_source('ws_command_task_suggest'), 'the line under it');
	pg_assert_contains("ws_task_date_value(\$task['due_date']), ws_task_reader_today())", pg_test_function_source('ws_command_run_postpone'), '/postpone');
	pg_assert_contains('ws_command_parse_task($text, ws_task_reader_today())', pg_test_function_source('ws_meeting_action_task'), 'a meeting\'s action item');
	pg_assert_contains("(argument.entry.key === 'task') || (argument.entry.key === 'postpone')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'the days offered');
}

// The list said "Today" and the drawer the same task opened in "Tomorrow" (or
// "overdue"), its sub-tasks' tags too.
function test_workspace_reader_time_zone_drawer_says_the_lists_day()
{
	$detail = pg_test_function_source('ws_task_detail');
	$set = strpos($detail, "\$task['_ws_today'] = ws_task_reader_today();");
	pg_assert_true(($set !== false) && ($set < strpos($detail, 'ws_task_brief($task')), 'the day is set before the task is worded');

	$list = pg_test_function_source('ws_subtask_list_parts');
	pg_assert_contains('$today = ws_task_reader_today();', $list);
	pg_assert_contains('$seen[$id], $today);', $list, 'each tag is given it');

	foreach (workspace_reader_time_zone_pairs() as $pair) {
		$answer = workspace_reader_time_zone_run($pair[0], $pair[1], <<<'PHP'
require_once($pg_dir . '/includes/workspace/subtasks.php');
$row = array('id' => 5, 'title' => 'Proof', 'status' => 'todo', 'due_date' => ws_task_reader_today(), 'due_time' => null);
$answer = array('tag' => ws_subtask_tag_html($row, null, true, ws_task_reader_today()));
PHP
		);

		if ($answer === null) {
			return;
		}

		pg_assert_contains('<span class="ws-subtask-due">Today</span>', (string) ($answer['tag'] ?? json_encode($answer)), $pair[1]);
	}
}

// A task due "Today" in the list turned to "Tomorrow" or "overdue" once it was
// moved, labelled or put to another status there: the answer that draws it
// again read the site's day, as did its card in the conversation.
function test_workspace_reader_time_zone_answer_after_an_action()
{
	pg_assert_contains("array('_ws_today' => ws_task_reader_today()) + \$task", pg_test_function_source('ws_task_brief_reader'));
	pg_assert_contains("array('_ws_today' => ws_task_reader_today()) + \$task", pg_test_function_source('ws_task_card_html'), 'the card in a channel');
	pg_assert_contains("array('_ws_today' => ws_task_reader_today()) + \$task", pg_test_function_source('ws_record_refs'), 'the tasks that name a record');

	$actions = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));

	foreach (array('ws_task_stage', 'ws_task_place', 'ws_task_labels', 'ws_task_status') as $action) {
		$from = (int) strpos($actions, "case '" . $action . "':");
		$body = substr($actions, $from, (int) strpos($actions, "\n        case '", $from + 10) - $from);
		pg_assert_contains('ws_task_brief_reader(', $body, $action);
		pg_assert_false(strpos($body, 'ws_task_brief(') !== false, $action . ' words the task by the reader\'s day alone');
	}

	pg_assert_contains('ws_task_due_label($task, ws_task_reader_today())', pg_test_function_source('ws_customer_followup_open'), 'Remind me on a customer');
	pg_assert_contains('ws_task_due_label($task, ws_task_reader_today())', pg_test_function_source('ws_contact_followup_open'), 'Remind me on a contact');
}

// The bell said "Due: Tomorrow" of a task My Tasks had under Today. The line
// is worded for its reader, also when a colleague's request writes it.
function test_workspace_reader_time_zone_bell_says_the_readers_day()
{
	$bell = pg_test_function_source('ws_inbox_describe');
	pg_assert_same(3, substr_count($bell, "ws_task_due_label(\$task, ws_task_today_of(\$viewer['id']))"), 'given, reminded and a move not kept');
	pg_assert_same(1, substr_count($bell, 'ws_task_due_label($task)'), 'a task gone overdue keeps the day it went overdue by');

	foreach (workspace_reader_time_zone_pairs() as $pair) {
		$answer = workspace_reader_time_zone_run($pair[0], $pair[1], <<<'PHP'
$answer = array('own' => ws_task_today_of(7), 'reader' => ws_task_reader_today(), 'site' => date('Y-m-d'));
PHP
		);

		if ($answer === null) {
			return;
		}

		pg_assert_same($answer['reader'] ?? '', $answer['own'] ?? json_encode($answer), 'the signed-in person');
		pg_assert_true($answer['own'] !== $answer['site'], 'is on another day than the site');
	}

	pg_assert_contains("SELECT timezone FROM user WHERE user_id = '", pg_test_function_source('ws_task_today_of'), 'anybody else by their account');
}

// "Good night" and yesterday's date over a list of the person's own day.
function test_workspace_reader_time_zone_greeting_is_the_readers()
{
	$answer = workspace_reader_time_zone_run('Europe/Istanbul', 'Pacific/Auckland', <<<'PHP'
$answer = array('hour' => ws_task_reader_hour(strtotime('2026-12-28 23:30:00')), 'winter' => ws_task_reader_hour(strtotime('2026-06-28 23:30:00')));
PHP
	);

	if ($answer !== null) {
		pg_assert_same(array('hour' => 9, 'winter' => 8), $answer, 'the clock in Auckland, summer time and not');
	}

	$answer = workspace_reader_time_zone_run('Europe/Istanbul', '', <<<'PHP'
$answer = array('hour' => ws_task_reader_hour(strtotime('2026-12-28 23:30:00')));
PHP
	);

	if ($answer !== null) {
		pg_assert_same(array('hour' => 23), $answer, 'no zone of their own: the site\'s');
	}

	$home = pg_test_function_source('ws_home');
	pg_assert_contains('ws_home_date_label($tasks_day)', $home, 'the date on Today');
	pg_assert_contains('ws_home_greeting(ws_task_reader_hour())', $home, 'its greeting');
	pg_assert_contains('ws_home_calendar($viewer, $today)', $home, 'the calendar keeps the site\'s day');
	pg_assert_contains("'calendar_date' => (\$today !== \$tasks_day) ? ws_home_date_label(\$today) : '',", $home, 'and names it when the reader is on another');
	pg_assert_contains("data.calendar_date ? t('home_calendar_day').replace('{date}', data.calendar_date) : t('home_calendar')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'in the card\'s title');
	pg_assert_contains('$hour = ws_task_reader_hour();', pg_test_function_source('ws_channel_briefing'), 'the greeting above Messages');
}

// The date picker's "Today" was the computer's day: on a trip with the
// account's zone at home it wrote a day the list called overdue.
function test_workspace_reader_time_zone_pickers_today_is_the_lists()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');
	pg_assert_contains("'reader_today'    => ws_task_reader_today(),", $screen);
	pg_assert_contains("'reader_timezone' => pg_time_uses_user_zone(array()) ? (string) USER_TIMEZONE : date_default_timezone_get(),", $screen);
	pg_assert_contains('helpers.today = function () { return CFG.reader_today; };', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'handed to the drawer');

	$drawer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');
	pg_assert_false(strpos($drawer, 'localToday()') !== false, 'no part of the drawer asks the computer\'s day alone');
	pg_assert_same(3, preg_match_all('/[^n] localToday\((h|ctx\.h)\)/', $drawer), 'the month, the due chip and New task\'s');
}
