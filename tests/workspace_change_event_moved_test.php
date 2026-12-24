<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Workspace change that moves a repeating calendar event to another day:
 * its cancelled dates, stored by their number in the series, are cleared
 * with the move, its card says how many before the approval, and a new clock
 * time alone keeps them (includes/workspace/changes.php).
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
require_once(__DIR__ . '/helpers/php_run.php');

function workspace_change_event_moved_test_record()
{
	return array('id' => '7', 'name' => 'Class', 'start_time' => '2027-02-01 10:00:00', 'end_time' => '2027-02-01 11:00:00', 'recurrence' => '1');
}

// The body of one function of changes.php.
function workspace_change_event_moved_test_body($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, 'function ' . $name . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);
}

// Runs the change through the writer in a PHP process of its own, on a fake
// db layer that keeps every query and fails the one holding $fails.
function workspace_change_event_moved_test_write($values, $fails = '')
{
	$code = '';

	foreach (array('ws_change_calendar_event_move', 'ws_change_calendar_event_clears_dates', 'ws_change_write_calendar_event') as $name) {
		$code .= workspace_change_event_moved_test_body($name) . "\n";
	}

	$code = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');", '', $code);

	$result = pg_test_php_run('$fails = ' . var_export($fails, true) . ";\n" . <<<'PHP'
$asked = array();
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes($text); }
function db_q($sql, $params = array()) { $GLOBALS['asked'][] = array($sql, $params); return ($GLOBALS['fails'] === '') || (strpos($sql, $GLOBALS['fails']) === false); }
function db($sql) { return db_q($sql); }
function ws_change_types() { return array('calendar_event' => array('fields' => array(
	'name' => array('text', 100, 'Name', 'name'), 'start_time' => array('datetime', 0, 'Start', 'start_time'), 'end_time' => array('datetime', 0, 'End', 'end_time')))); }
function pg_calendar_event_messages_waiting($id) { return array(); }
function pg_calendar_event_messages_follow($id, $waiting) { $GLOBALS['asked'][] = array('FOLLOW', array()); }
function pg_tr_owner_auto_saved($type, $id, $user) {}
function ws_change_log($line) {}
function pg_calendar_event_exceptions_moved($stored, $posted) { return substr($stored['start_time'], 0, 10) !== substr($posted['start_time'], 0, 10); }
PHP
	. "\n" . $code . '$done = ws_change_write_calendar_event(array("id" => 1), "update", ' . var_export(workspace_change_event_moved_test_record(), true) . ', ' . var_export($values, true) . ');
echo json_encode(array("done" => $done, "asked" => $asked));');

	if ($result === null) {
		return null;
	}

	pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));

	$result['steps'] = array_map(function ($query) {
		return implode(' ', array_slice(explode(' ', $query[0]), 0, 3));
	}, (array) ($result['asked'] ?? array()));

	return $result;
}

function test_workspace_change_event_moved_clears_only_for_another_day()
{
	$record = workspace_change_event_moved_test_record();

	pg_assert_true(ws_change_calendar_event_clears_dates($record, array('start_time' => '2027-02-09 10:00:00', 'end_time' => '2027-02-09 11:00:00')), 'another first day');
	pg_assert_false(ws_change_calendar_event_clears_dates($record, array('start_time' => '2027-02-01 18:30:00', 'end_time' => '2027-02-01 19:30:00')), 'a new clock time');
	pg_assert_false(ws_change_calendar_event_clears_dates($record, array('end_time' => '2027-02-02 01:00:00')), 'a new end');
	pg_assert_false(ws_change_calendar_event_clears_dates($record, array('name' => 'Other')), 'a new name');
	pg_assert_false(ws_change_calendar_event_clears_dates(null, array('start_time' => '2027-02-09 10:00:00')), 'a new event');
}

function test_workspace_change_event_moved_is_written_in_one_transaction()
{
	$result = workspace_change_event_moved_test_write(array('start_time' => '2027-02-09 10:00:00', 'end_time' => '2027-02-09 11:00:00'));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('START TRANSACTION', 'UPDATE calendar_events SET', 'DELETE FROM calendar_event_exceptions', 'COMMIT', 'FOLLOW'), $result['steps']);
	pg_assert_contains("calendar_event_id = '7'", $result['asked'][2][0], 'of this event');
	pg_assert_true($result['done']['ok'], 'written');
}

function test_workspace_change_event_moved_clock_time_keeps_the_dates()
{
	$result = workspace_change_event_moved_test_write(array('name' => 'Yoga?', 'start_time' => '2027-02-01 18:30:00'));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('UPDATE calendar_events SET', 'FOLLOW'), $result['steps']);
	pg_assert_same(array('Yoga?', '2027-02-01 18:30:00'), $result['asked'][0][1], 'values are bound: a question mark in a name is only a letter');
}

function test_workspace_change_event_moved_failure_takes_both_back()
{
	$result = workspace_change_event_moved_test_write(array('start_time' => '2027-02-09 10:00:00'), 'DELETE FROM');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('START TRANSACTION', 'UPDATE calendar_events SET', 'DELETE FROM calendar_event_exceptions', 'ROLLBACK'), $result['steps']);
	pg_assert_false($result['done']['ok'], 'refused');
}

// The card's warning, only while the change waits.
function test_workspace_change_event_moved_card_says_it()
{
	pg_assert_contains("(\$type === 'calendar_event') && (\$action === 'update') && (\$row['status'] === 'pending')) {\n            \$warning = ws_change_calendar_event_dates_warning(",
		workspace_change_event_moved_test_body('ws_changes_map'));
	pg_assert_contains('ws_change_calendar_event_clears_dates($record, $values)', workspace_change_event_moved_test_body('ws_change_calendar_event_dates_warning'));
}

