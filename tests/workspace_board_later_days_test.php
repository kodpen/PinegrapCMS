<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hours of a plan item over several days on the Planning Board
 * (ws_plan_grid(), includes/workspace/schedule.php): the hour stands on the
 * first day only, and the later days carry the minutes without "00:00".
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
 * The cells of person 1 from 6 to 9 May 2030 over the given plan items.
 *
 * @param array[] $events id, starts, ends, all_day
 * @return array|null date => list of "time title minutes"; null where no process can be started
 */
function workspace_board_later_days_test_cells($events)
{
	if (!function_exists('exec')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwsboard');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
define('WS_DEFAULT_TASK_MINUTES', 60);
date_default_timezone_set('UTC');
$asked = json_decode(base64_decode($argv[2]), true);

function lang($text) { return is_array($text) ? ($text['string'] ?? 'en') : $text; }
function e($text) { return (string) $text; }
function db_items($sql)
{
	global $asked;

	if (strpos($sql, 'FROM ws_events') === false) {
		return array();
	}

	return array_map(function ($event) {
		return array(
			'id' => $event[0], 'kind' => 'visit', 'title' => 'Item ' . $event[0], 'scope' => 'company', 'people' => '', 'user_id' => 1, 'department_id' => 0,
			'starts_at' => strtotime($event[1]), 'ends_at' => strtotime($event[2]), 'all_day' => $event[3], 'meeting_url' => '',
		);
	}, $asked);
}
function db_item($sql) { return array(); }
function db_value($sql) { return ''; }
function ws_task_live_sql($alias = '') { return '1 = 1'; }
function ws_tasks_agent_sql($rule) { return ''; }
function ws_capacity($user_id) { return array('day_minutes' => 480, 'workdays' => 127); }

require PG_FUNCTIONS_DIR . '/includes/workspace/schedule.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php';

$out = array();

foreach (ws_plan_grid(array(1), '2030-05-06', '2030-05-09')[1]['days'] as $date => $cell) {
	$out[$date] = array_map(function ($event) {
		return $event['time'] . ' ' . $event['title'] . ' ' . $event['minutes'];
	}, $cell['events']);
}

echo json_encode($out);
PHP;

	file_put_contents($file, "<?php\n" . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . escapeshellarg(base64_encode(json_encode($events))) . ' 2>&1', $output);
	@unlink($file);
	$result = json_decode(implode("\n", $output), true);

	if (!is_array($result)) {
		throw new Exception('ws_plan_grid() did not answer: ' . implode("\n", $output));
	}

	return $result;
}

function test_workspace_board_later_days_carry_no_hour()
{
	$cells = workspace_board_later_days_test_cells(array(array(1, '2030-05-06 14:00:00', '2030-05-08 11:00:00', 0)));

	if ($cells === null) {
		return;
	}

	pg_assert_same(array('14:00 Item 1 480'), $cells['2030-05-06'], 'the hour on the first day');
	pg_assert_same(array(' Item 1 480'), $cells['2030-05-07'], 'none on the day between');
	pg_assert_same(array(' Item 1 480'), $cells['2030-05-08'], 'none on the last day, whose minutes stop at the end');
	pg_assert_same(array(), $cells['2030-05-09']);
}

function test_workspace_board_later_days_midnight_is_an_hour_on_the_first_day()
{
	$cells = workspace_board_later_days_test_cells(array(
		array(1, '2030-05-06 00:00:00', '2030-05-07 01:00:00', 0),
		array(2, '2030-05-07 09:30:00', '2030-05-08 00:00:00', 0),
		array(3, '2030-05-08 00:00:00', '2030-05-09 23:59:59', 1),
	));

	if ($cells === null) {
		return;
	}

	pg_assert_same(array('00:00 Item 1 480'), $cells['2030-05-06'], 'an item that begins at midnight keeps its hour');
	pg_assert_same(array(' Item 1 60', '09:30 Item 2 480'), $cells['2030-05-07'], 'the one begun before stands first, its last hour counted');
	pg_assert_same(array(' Item 3 480'), $cells['2030-05-08'], 'one that ends at midnight is not on the next day; a whole day has no hour');
}

function test_workspace_board_later_days_seen_from_the_middle()
{
	$cells = workspace_board_later_days_test_cells(array(array(1, '2030-05-04 14:00:00', '2030-05-06 11:00:00', 0)));

	if ($cells !== null) {
		pg_assert_same(array(' Item 1 480'), $cells['2030-05-06'], 'begun before the days in view');
	}
}
