<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Workspace change that moves a repeating calendar event to another day:
 * its cancelled dates, stored by their number in the series, are cleared
 * with the move, its card says how many before the approval, a new clock
 * time alone keeps them, and Undo cancels them again
 * (includes/workspace/changes.php, agent_tiers.php).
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
// db layer that keeps every query and fails the one holding $fails. $dates
// are the numbers cancelled before the write, null when they cannot be read.
// Without a $record the change makes a new event.
function workspace_change_event_moved_test_write($values, $fails = '', $dates = array(), $record = false)
{
	$record = ($record === false) ? workspace_change_event_moved_test_record() : $record;
	$code = '';

	foreach (array('ws_change_calendar_event_move', 'ws_change_calendar_event_clears_dates', 'ws_change_calendar_event_repeat', 'ws_change_calendar_event_dates_words', 'ws_change_write_calendar_event') as $name) {
		$code .= workspace_change_event_moved_test_body($name) . "\n";
	}

	$code = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', $code);
	// No connection to read a new event's id from.
	$code = str_replace('mysqli_insert_id(db::$con)', '7', $code);

	$result = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/includes/workspace/change_said.php"; $fails = ' . var_export($fails, true) . '; $dates = ' . var_export($dates, true) . ";\n" . <<<'PHP'
$asked = array();
class db { public static $con = null; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes($text); }
function db_q($sql, $params = array()) { $GLOBALS['asked'][] = array($sql, $params); return ($GLOBALS['fails'] === '') || (strpos($sql, $GLOBALS['fails']) === false); }
function db($sql) { return db_q($sql); }
function ws_change_calendar_event_dates_cancelled($id, $lock = false) { $GLOBALS['asked'][] = array($lock ? 'READ AND LOCK' : 'READ', array()); return $GLOBALS['dates']; }
function ws_change_types() { return array('calendar_event' => array('fields' => array(
	'name' => array('text', 100, 'Name', 'name'), 'start_time' => array('datetime', 0, 'Start', 'start_time'), 'end_time' => array('datetime', 0, 'End', 'end_time')))); }
function pg_calendar_event_messages_waiting($id) { return array(); }
function pg_calendar_event_messages_follow($id, $waiting) { $GLOBALS['asked'][] = array('FOLLOW', array()); }
function pg_event_checkins_before($id) { return array(); }
function pg_event_checkins_follow($id, array $before) {}
function pg_tr_owner_auto_saved($type, $id, $user) {}
function ws_change_log($line) {}
function db_value($sql) { return '0'; }
function ws_change_event_published_refusal($viewer, $record) { return ''; }
function ws_change_event_saver($viewer) { return array(); }
function pg_calendar_event_back_forget($id) {}
function pg_calendar_event_waits_saved($id, array $user) {}
function pg_calendar_event_exceptions_moved($stored, $posted) { return substr($stored['start_time'], 0, 10) !== substr($posted['start_time'], 0, 10); }
PHP
	. "\n" . $code . '$done = null;
// No connection to read a new event\'s id from: what was asked is what counts.
try { $done = ws_change_write_calendar_event(array("id" => 1), "' . ($record ? 'update' : 'create') . '", ' . var_export($record, true) . ', ' . var_export($values, true) . '); } catch (Throwable $thrown) {}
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

	pg_assert_same(array('START TRANSACTION', 'READ AND LOCK', 'UPDATE calendar_events SET', 'DELETE FROM calendar_event_exceptions', 'COMMIT', 'FOLLOW'), $result['steps']);
	pg_assert_contains("calendar_event_id = '7'", $result['asked'][3][0], 'of this event');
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

	pg_assert_same(array('START TRANSACTION', 'READ AND LOCK', 'UPDATE calendar_events SET', 'DELETE FROM calendar_event_exceptions', 'ROLLBACK'), $result['steps']);
	pg_assert_false($result['done']['ok'], 'refused');
}

// The card's warning, only while the change waits.
function test_workspace_change_event_moved_card_says_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
	pg_assert_contains("(\$type === 'calendar_event') && (\$action === 'update') && \$pending) {\n        \$warning = ws_change_calendar_event_dates_warning(",
		pg_test_function_source('ws_change_card_warning'));
	pg_assert_contains('$warning = ws_change_card_warning(', workspace_change_event_moved_test_body('ws_changes_map'));
	pg_assert_contains('ws_change_calendar_event_clears_dates($record, $values)', workspace_change_event_moved_test_body('ws_change_calendar_event_dates_warning'));
}

// The write tells which numbers it cleared, for the Undo and for the decision.
function test_workspace_change_event_moved_tells_what_it_cleared()
{
	$result = workspace_change_event_moved_test_write(array('start_time' => '2027-02-09 10:00:00'), '', array(2, 5));

	if ($result === null) {
		return;
	}

	pg_assert_same(array(2, 5), $result['done']['dates_was']['numbers']);
	pg_assert_contains('cancelled dates are no longer cancelled', $result['done']['notice']);

	$none = workspace_change_event_moved_test_write(array('start_time' => '2027-02-09 10:00:00'));

	pg_assert_same(array(), $none['done']['dates_was']['numbers'], 'kept as none, so a date cancelled later is told apart');
	pg_assert_same('', $none['done']['notice']);

	$clock = workspace_change_event_moved_test_write(array('start_time' => '2027-02-01 18:30:00'), '', array(2, 5));

	pg_assert_false(isset($clock['done']['dates_was']), 'a new clock time clears none');

	$unread = workspace_change_event_moved_test_write(array('start_time' => '2027-02-09 10:00:00'), '', null);

	pg_assert_same(array('START TRANSACTION', 'READ AND LOCK', 'ROLLBACK'), $unread['steps'], 'numbers that cannot be read are not cleared');
	pg_assert_false($unread['done']['ok']);
}

// Undo: the numbers are cancelled again in the transaction of the times.
function test_workspace_change_event_moved_undo_cancels_them_again()
{
	$back = array('start_time' => '2027-01-25 10:00:00', '__dates_back' => array(2, 5));
	$result = workspace_change_event_moved_test_write($back);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('START TRANSACTION', 'READ AND LOCK', 'UPDATE calendar_events SET', 'DELETE FROM calendar_event_exceptions', 'INSERT INTO calendar_event_exceptions', 'COMMIT', 'FOLLOW'), $result['steps']);
	pg_assert_contains("('7', '2'), ('7', '5')", $result['asked'][4][0]);
	pg_assert_same(array('2027-01-25 10:00:00'), $result['asked'][2][1], 'the numbers are no column');

	$failed = workspace_change_event_moved_test_write($back, 'INSERT INTO');

	pg_assert_same('ROLLBACK', end($failed['steps']), 'neither the times nor the dates');
	pg_assert_false($failed['done']['ok']);

	foreach (array(array(2, 5), array()) as $kept) {
		$since = workspace_change_event_moved_test_write(array('__dates_back' => $kept) + $back, '', array(3));

		pg_assert_same(array('START TRANSACTION', 'READ AND LOCK', 'ROLLBACK'), $since['steps'], 'a date cancelled since is not written over');
		pg_assert_same('The record changed after this change, so it cannot be undone.', $since['done']['error']);
	}
}

// What the Undo reads from the change.
function test_workspace_change_event_moved_dates_back()
{
	$record = workspace_change_event_moved_test_record() + array('recurrence_type' => 'day', 'recurrence_month_type' => 'day_of_the_month',
		'recurrence_day_sun' => '1', 'recurrence_day_mon' => '1', 'recurrence_day_tue' => '1', 'recurrence_day_wed' => '1', 'recurrence_day_thu' => '1', 'recurrence_day_fri' => '1', 'recurrence_day_sat' => '1');
	$kept = function ($numbers) use ($record) {
		$item = array('name' => 'start_time', 'from' => 'a', 'to' => 'b', 'dates_was' => array('numbers' => $numbers, 'repeat' => ws_change_calendar_event_repeat($record)));

		return json_decode((string) json_encode(array(array('name' => 'name'), $item)), true);
	};

	pg_assert_same(array(2, 5), ws_change_calendar_event_dates_back($kept(array(2, 5)), $record));
	pg_assert_same(array(), ws_change_calendar_event_dates_back($kept(array()), $record));
	pg_assert_same(null, ws_change_calendar_event_dates_back(array(array('name' => 'start_time', 'from' => 'a', 'to' => 'b')), $record), 'applied before the numbers were kept');

	foreach (array(array('recurrence' => '0'), array('recurrence_type' => 'week'), array('recurrence_day_sun' => '0')) as $edit) {
		pg_assert_same(false, ws_change_calendar_event_dates_back($kept(array(2, 5)), $edit + $record), 'the numbers name other days now');
		pg_assert_same(array(), ws_change_calendar_event_dates_back($kept(array()), $edit + $record), 'no number to misplace');
	}

	pg_assert_same(array(2, 5), ws_change_calendar_event_dates_back($kept(array(2, 5)), array('recurrence_number' => '9', 'name' => 'Other') + $record), 'a longer series and a new name keep every number on its day');
}

// Every Undo ends in one function, which reads them; the apply keeps them.
function test_workspace_change_event_moved_is_kept_and_read()
{
	pg_assert_contains('ws_change_calendar_event_dates_keep((int) $change[\'id\'], $fields, $done[\'dates_was\'])', workspace_change_event_moved_test_body('ws_change_apply'));
	pg_assert_contains('ws_change_calendar_event_dates_back(', pg_test_function_source('ws_agent_change_undo'));
}

function test_workspace_change_new_event_takes_place_once()
{
	$result = workspace_change_event_moved_test_write(array('name' => 'Concert', 'start_time' => '2027-01-10 18:00:00', 'end_time' => '2027-01-10 20:00:00'), '', array(), null);
	$insert = implode("\n", array_filter(array_column($result['asked'], 0), function ($sql) {
		return strpos($sql, 'INSERT INTO calendar_events SET') === 0;
	}));

	pg_assert_contains("start_time = '2027-01-10 18:00:00'", $insert);
	pg_assert_contains("recurrence = '0'", $insert);
	pg_assert_contains("recurrence_number = '0'", $insert, 'the calendar draws the event once more for each repeat stored, whether or not it repeats');
}
