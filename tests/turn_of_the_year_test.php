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
