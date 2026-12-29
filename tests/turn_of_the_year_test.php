<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for days shown or offered around 1 January: a day of another year
 * carries its year on a task's due date, on a time entry, on a channel's day
 * line, on a flow's note and on a chat's list and messages, and the expenses
 * list still offers the years its expenses are in.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');

// What a script prints with Node, read as JSON; null without Node.
function turn_of_the_year_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgyear');
	file_put_contents($file, $script);
	$out = array();
	@exec('TZ=UTC node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : implode("\n", $out);
}

function turn_of_the_year_js($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

// A clock that stands at 2 January 2027, for a script's own new Date().
function turn_of_the_year_clock()
{
	return "var RealDate = Date, NOW = Date.UTC(2027, 0, 2, 10, 0, 0);\n"
		. "Date = function (a) { return (arguments.length === 0) ? new RealDate(NOW) : new RealDate(a); };\n"
		. "Date.now = function () { return NOW; }; Date.UTC = RealDate.UTC;\n";
}

function test_turn_of_the_year_due_label_says_another_year()
{
	$late = ws_task_due_label(array('due_date' => '2026-12-30', 'status' => 'todo'), '2027-01-02');
	pg_assert_contains(ws_mail_invitation_day('2026-12-30', '2027'), $late, 'overdue since last year');
	pg_assert_contains('2026', $late);
	pg_assert_contains('2027', ws_task_due_label(array('due_date' => '2027-01-04', 'status' => 'todo'), '2026-12-30'), 'due next year');
	pg_assert_same(ws_day_label('2027-01-04'), ws_task_due_label(array('due_date' => '2027-01-04', 'status' => 'todo'), '2027-01-02'), 'this year: no year');
	pg_assert_same(lang('Tomorrow'), ws_task_due_label(array('due_date' => '2027-01-01', 'status' => 'todo'), '2026-12-31'), 'New Year\'s Day from the day before is tomorrow');
}

function test_turn_of_the_year_time_entry_day_says_another_year()
{
	$row = array('id' => 1, 'task_id' => 1, 'user_id' => 1, 'minutes' => 30, 'started_at' => 0, 'worked_on' => '2019-12-30', 'note' => '', 'billable' => 0, 'invoice_id' => 0);
	$entry = ws_task_time_present(array('id' => 1, 'role' => 3), $row, array(1 => array('id' => 1, 'name' => 'A')));
	pg_assert_same(ws_mail_invitation_day('2019-12-30', date('Y')), $entry['day_label']);
	pg_assert_contains('2019', $entry['day_label']);
}

function test_turn_of_the_year_channel_day_line()
{
	pg_assert_same(1, preg_match('/\n        dayLineText: (function \(timestamp\) \{\n.*?\n        \}),\n/s', turn_of_the_year_js('workspace.js'), $match), 'the day line has its words from one place');

	$read = turn_of_the_year_node(turn_of_the_year_clock() . "var window = {}, CFG = { locale: 'en-GB', timezone: 'UTC' };\n" . turn_of_the_year_js('workspace_dates.js') . "\nvar f = " . ($match[1] ?? 'null') . ";\n"
		. "console.log(JSON.stringify([f(RealDate.UTC(2026, 11, 31, 12) / 1000), f(RealDate.UTC(2027, 0, 1, 12) / 1000)]));");

	if ($read !== null) {
		pg_assert_contains('31 December 2026', $read[0] ?? '', 'last year\'s day carries its year');
		pg_assert_contains('1 January', $read[1] ?? '');
		pg_assert_false(strpos($read[1] ?? '', '2027'), 'this year\'s day does not');
	}

	pg_assert_true(strpos(turn_of_the_year_js('workspace.js'), "el('div', 'ws-day', self.dayLineText(message.timestamp))") !== false, 'the conversation draws it');
}

function test_turn_of_the_year_flow_note_day()
{
	pg_assert_same(1, preg_match('/\n    (function noteDay\(day\) \{\n.*?\n    \})\n/s', turn_of_the_year_js('workspace_flow.js'), $match), 'a note\'s day has its words from one place');

	$read = turn_of_the_year_node(turn_of_the_year_clock() . "var CFG = { locale: 'en-GB' };\n" . ($match[1] ?? '') . "\n"
		. "console.log(JSON.stringify([noteDay('2026-12-31'), noteDay('2027-01-01'), noteDay(''), noteDay('x')]));");

	if ($read !== null) {
		pg_assert_same(array('31 Dec 2026', '1 Jan', '', ''), $read);
	}
}

function test_turn_of_the_year_chat_times()
{
	$source = turn_of_the_year_js('chat_backend.src.js');
	pg_assert_same(1, preg_match('/\n    function zoneParts\(.*?\n    \}\n.*?\n    function formatTime\(.*?\n    \}\n/s', $source, $match));

	$read = turn_of_the_year_node(turn_of_the_year_clock() . "var config = { clock: { zone: 'UTC', date_order: 'day_month' } };\n" . ($match[0] ?? '') . "\n"
		. "var last = RealDate.UTC(2026, 11, 30, 14, 5) / 1000, now = RealDate.UTC(2027, 0, 1, 9, 0) / 1000;\nvar out = [formatTime(last), formatTime(now), formatTime(last, true)];\n"
		. "config.clock.date_order = 'month_day'; out.push(formatTime(last), formatTime(now));\nconsole.log(JSON.stringify(out));");

	if ($read !== null) {
		pg_assert_same(array('30.12.2026 14:05', '01.01 09:00', '14:05', '12/30/2026 14:05', '01/01 09:00'), $read);
	}
}

function test_turn_of_the_year_expense_years()
{
	pg_assert_same(array(2027, 2026, 2025, 2024), erp_expense_period_years('2024-03-05', '2027-01-01'), 'the year before last stays while it has expenses');
	pg_assert_same(array(2027, 2026), erp_expense_period_years('2026-12-31', '2027-01-01'), 'this year and last year are always there');
	pg_assert_same(array(2027, 2026), erp_expense_period_years('', '2027-01-01'), 'no expense yet');
	pg_assert_same(ERP_PROFIT_FIRST_YEAR, min(erp_expense_period_years('1024-03-05', '2027-01-01')), 'no year the reports do not reach');
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_expenses.php'), 'erp_expense_period_years(') !== false, 'the screen offers them');
}

function test_turn_of_the_year_day_label_told()
{
	$now = strtotime('2027-01-02 10:00:00');
	pg_assert_same(ws_day_label('2026-12-31', true), ws_day_label_told('2026-12-31', $now));
	pg_assert_same(ws_day_label('2027-01-04'), ws_day_label_told('2027-01-04', $now), 'this year: no year');
}

function test_turn_of_the_year_range_of_days_says_another_year()
{
	$december = strtotime('2026-12-28 10:00:00');
	pg_assert_same(ws_day_label('2026-12-30', true) . ' – ' . ws_day_label('2027-01-05', true), ws_day_range_label('2026-12-30', '2027-01-05', $december));
	pg_assert_same(ws_day_label('2027-01-04', true), ws_day_range_label('2027-01-04', '2027-01-04', $december), 'a single day of next year');
	pg_assert_same(ws_day_label('2027-01-04') . ' – ' . ws_day_label('2027-01-05'), ws_day_range_label('2027-01-04', '2027-01-05', strtotime('2027-01-02 10:00:00')), 'this year: no year');
}

function test_turn_of_the_year_away_days_say_another_year()
{
	pg_assert_contains('2019', ws_mail_away_days_text(array('start' => '2019-12-30', 'end' => '2019-12-31')));
	pg_assert_contains('2019', ws_mail_away_days_text(array('start' => '2019-12-30', 'end' => '2019-12-30')), 'one day');
	$year = date('Y');
	pg_assert_same(ws_day_label($year . '-03-02'), ws_mail_away_days_text(array('start' => $year . '-03-02', 'end' => $year . '-03-02')), 'this year: no year');
}

// The lines of the inbox and of the panel that are read weeks later.
function test_turn_of_the_year_notices_name_the_day_with_its_year()
{
	pg_assert_contains("ws_day_label_told(date('Y-m-d', (int) \$event['starts_at']))", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/notify.php'), 'a meeting that is over');
	pg_assert_same(2, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plans.php'), "ws_day_label_told(date('Y-m-d', (int) \$plan['starts_at']))"), 'a plan\'s reminder');
	pg_assert_contains('ws_day_label_told($last)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_29.php'), 'the card\'s last day');
}
