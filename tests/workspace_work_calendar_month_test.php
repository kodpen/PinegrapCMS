<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Work Calendar's month as a whole (ws_calendar(),
 * includes/workspace/calendar.php), run in a process of its own with its
 * reads answered from fixed rows: the months the arrows go to, the figures
 * beside the grid, and the day a message is counted on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * ws_calendar() for a board holder over the given rows.
 *
 * @param array $asked month, person, language, zone, tasks (ws_tasks rows with people), messages (unix times)
 * @return array|null null where no process can be started
 */
function workspace_work_calendar_test_run($asked)
{
	if (!function_exists('exec')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwscal');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
define('WS_DEFAULT_TASK_MINUTES', 60);
define('WS_SIDE_UNREAD_CAP', 100);
$asked = json_decode(base64_decode($argv[2]), true);
date_default_timezone_set($asked['zone'] ?? 'UTC');

function lang($text)
{
	global $asked;

	// The panel's language, which the week's first day is read from.
	if (is_array($text) && isset($text['info'])) {
		return $asked['language'] ?? 'tr';
	}

	return is_array($text) ? $text['string'] : $text;
}
function e($text) { return (string) $text; }
function db_items($sql)
{
	global $asked;

	if (strpos($sql, 'FROM ws_tasks') !== false) {
		return array_map(function ($task) {
			unset($task['people']);
			return $task;
		}, $asked['tasks'] ?? array());
	}

	// The grouped read of the messages, by the bucket the query names.
	if (preg_match('/FLOOR\(created_at \/ ([0-9]+)\) AS ([a-z_]+)/', $sql, $match)) {
		$buckets = array();

		foreach ($asked['messages'] ?? array() as $time) {
			$bucket = (int) floor($time / (int) $match[1]);
			$buckets[$bucket] = ($buckets[$bucket] ?? 0) + 1;
		}

		$rows = array();

		foreach ($buckets as $bucket => $count) {
			$rows[] = array('channel_id' => 1, $match[2] => $bucket, 'n' => $count);
		}

		return $rows;
	}

	return array();
}
function ws_task_live_sql($alias = '') { return '1 = 1'; }
function ws_board_scope($viewer) { return true; }
function ws_team_ids() { return array(1, 2, 3); }
function ws_department_member_ids($id) { return array(); }
function ws_tasks_agent_keeps($rule, $id) { return true; }
function ws_task_assignees_map($ids)
{
	global $asked;
	$out = array();

	foreach ($asked['tasks'] ?? array() as $task) {
		$out[(int) $task['id']] = $task['people'];
	}

	return $out;
}
function ws_can_see_task($viewer, $task, $people = null) { return true; }
function ws_tasks_ahead($viewer, $rows, $assignees = null, $drawn = true) { return array(); }
function ws_tasks_ahead_end($before) { }
function ws_task_is_open($status) { return in_array($status, array('todo', 'doing', 'waiting'), true); }
function ws_task_number($id) { return 'T-' . $id; }
function ws_user_department_ids($id) { return array(); }
function pg_booking_ready() { return false; }
function ws_channels_for($viewer, $archived = false)
{
	return $archived ? array() : array(array('id' => 1, 'name' => 'team', 'kind' => 'public', 'department_id' => 0));
}
function ws_people($ids)
{
	global $asked;
	$out = array();

	foreach ($ids as $id) {
		$out[$id] = array('id' => $id, 'name' => $asked['names'][$id] ?? 'Person ' . $id);
	}

	return $out;
}
function ws_minutes_label($minutes) { return $minutes . ' min'; }
function ws_day_label($date) { return $date; }
function ws_workdays_ready() { return false; }
function ws_weekday_short_names() { return array(1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'); }

require $argv[3];
require PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php';
require PG_FUNCTIONS_DIR . '/includes/fn/list_period.php';
require PG_FUNCTIONS_DIR . '/includes/fn/geo.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/schedule.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php';

echo json_encode(ws_calendar(array('id' => 1), $asked['month'], $asked['person'] ?? 0));
PHP;

	file_put_contents($file, "<?php\n" . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . escapeshellarg(base64_encode(json_encode($asked))) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_since_none.php') . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);

	if (!is_array($result)) {
		throw new Exception('ws_calendar() did not answer: ' . implode("\n", $output));
	}

	return $result;
}

function workspace_work_calendar_test_task($id, $people, $due, $overrides = array())
{
	return $overrides + array('id' => $id, 'title' => 'Task ' . $id, 'channel_id' => 1, 'department_id' => 0, 'status' => 'todo', 'priority' => 'normal',
		'start_date' => null, 'due_date' => $due, 'estimate_minutes' => 60, 'completed_at' => 0, 'created_at' => strtotime('2030-01-02 12:00:00'), 'people' => $people);
}

// The arrows leave from the month shown, whatever the tasks' own days are.
function test_workspace_work_calendar_arrows_follow_the_month_shown()
{
	$month = workspace_work_calendar_test_run(array('month' => '2030-05', 'tasks' => array(
		workspace_work_calendar_test_task(1, array(1), '2030-07-12', array('start_date' => '2030-02-04')),
	)));

	if ($month === null) {
		return;
	}

	pg_assert_same(array('2030-04', '2030-06'), array($month['prev'], $month['next']), 'a task running since February does not move the arrows');

	$turn = workspace_work_calendar_test_run(array('month' => '2030-12', 'tasks' => array(workspace_work_calendar_test_task(1, array(1), '2030-12-12'))));
	pg_assert_same(array('2030-11', '2031-01'), array($turn['prev'], $turn['next']), 'over the year\'s end');
}

// Picking a person narrows the grid and the month's figures; the people
// beside them keep their own figures, so "least work" stays true.
function test_workspace_work_calendar_people_keep_their_figures_beside_a_picked_person()
{
	$tasks = array(
		workspace_work_calendar_test_task(1, array(1), '2030-05-06'),
		workspace_work_calendar_test_task(2, array(2), '2030-05-07'),
		workspace_work_calendar_test_task(3, array(2, 1), '2030-05-08'),
		workspace_work_calendar_test_task(4, array(2), '2030-05-09'),
	);
	$month = workspace_work_calendar_test_run(array('month' => '2030-05', 'person' => 1, 'tasks' => $tasks));

	if ($month === null) {
		return;
	}

	$figures = array();

	foreach ($month['people'] as $row) {
		$figures[$row['person']['id']] = $row['total'];
	}

	pg_assert_same(array(2 => 3, 1 => 2, 3 => 0), $figures, 'everyone\'s own tasks');
	pg_assert_same(2, $month['totals']['tasks'], 'the month\'s figures are the picked person\'s');
	pg_assert_same(array(), $month['weeks'][1]['1']['tasks'], 'the grid shows no task of somebody else');
}

// The weeks, their heads and the weekend follow the language's first day.
function test_workspace_work_calendar_weeks_start_on_the_language_s_first_day()
{
	$starts = array(
		'tr' => array('2030-04-29', '2030-06-02', 'Mon', array(5, 6)),
		'en' => array('2030-04-28', '2030-06-01', 'Sun', array(0, 6)),
		'ar' => array('2030-04-27', '2030-05-31', 'Sat', array(0, 1)),
	);

	foreach ($starts as $language => $expected) {
		$month = workspace_work_calendar_test_run(array('month' => '2030-05', 'language' => $language));

		if ($month === null) {
			return;
		}

		$weeks = $month['weeks'];
		$last = end($weeks);
		$weekend = array_keys(array_filter(array_column($weeks[1], 'weekend')));

		pg_assert_same($expected, array($weeks[0][0]['date'], $last[6]['date'], $month['weekdays'][0], $weekend), $language);
		pg_assert_same(array(7, 7), array(count($last), count($month['weekdays'])), 'whole weeks, ' . $language);
	}
}

// A zone half an hour off the hour: midnight falls inside a clock hour of
// the database's time, and each side of it is its own day.
function test_workspace_work_calendar_counts_a_message_on_its_own_day_in_a_half_hour_zone()
{
	$month = workspace_work_calendar_test_run(array('month' => '2030-05', 'zone' => 'Asia/Kolkata', 'messages' => array(
		strtotime('2030-05-07 23:40:00 +0530'), strtotime('2030-05-07 23:59:59 +0530'), strtotime('2030-05-08 00:10:00 +0530'),
	)));

	if ($month === null) {
		return;
	}

	$counts = array();

	foreach ($month['weeks'] as $week) {
		foreach ($week as $day) {
			if ($day['messages'] > 0) {
				$counts[$day['date']] = $day['messages'];
			}
		}
	}

	pg_assert_same(array('2030-05-07' => 2, '2030-05-08' => 1), $counts, 'before midnight and after it');
}

// A month nobody has work in names nobody as having the most or the least.
function test_workspace_work_calendar_a_month_without_work_names_nobody()
{
	$month = workspace_work_calendar_test_run(array('month' => '2030-05', 'tasks' => array()));

	if ($month === null) {
		return;
	}

	pg_assert_same(array(null, null), array($month['most'], $month['least']));
	pg_assert_same(3, count($month['people']), 'the people beside the grid stay');
}

// People of the same total stand in the order of the alphabet.
function test_workspace_work_calendar_people_follow_the_alphabet()
{
	$month = workspace_work_calendar_test_run(array('month' => '2030-05', 'names' => array(1 => 'Zeynep', 2 => 'Çınar', 3 => 'Berk')));

	if (($month === null) || !class_exists('Collator')) {
		return;
	}

	pg_assert_same(array('Berk', 'Çınar', 'Zeynep'), array_column(array_column($month['people'], 'person'), 'name'));
}
