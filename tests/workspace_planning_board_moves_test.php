<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Planning Board and the Work Calendar send from their
 * own screens (startBoard() and startCalendar() in
 * assets/js/workspace.js): the due date a dragged task gets, a cell's "+"
 * menu, the week and the person a link opens the board on, and the range
 * and the tasks Clashes counts.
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

// A function of the script by its name and its indent, whole.
function workspace_planning_board_moves_body($name, $indent = 4)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$pad = str_repeat(' ', $indent);
	$start = strpos($source, "\n" . $pad . 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	return substr($source, $start, strpos($source, "\n" . $pad . "}\n", $start) - $start + $indent + 3);
}

// What Node prints for a script, read as JSON, in a browser's time zone;
// null without Node.
function workspace_planning_board_moves_node($script, $zone = 'UTC')
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgboardjs') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'process.env.TZ = ' . json_encode($zone) . ";\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A task over several days is carried by the piece taken hold of: its due
// date moves by as many days, across the clock change too.
function test_workspace_planning_board_a_drag_moves_the_task_by_the_days_carried()
{
	$result = workspace_planning_board_moves_node(workspace_planning_board_moves_body('dayText', 8) . workspace_planning_board_moves_body('dueCarried', 8)
		. 'console.log(JSON.stringify([
			dueCarried("2030-05-10", "2030-05-06", "2030-05-07"),
			dueCarried("2030-05-10", "2030-05-08", "2030-05-08"),
			dueCarried("2030-05-10", "2030-05-10", "2030-05-06"),
			dueCarried("2030-03-12", "2030-03-08", "2030-03-11"),
			dueCarried("", "2030-05-06", "2030-05-09")
		]));', 'America/New_York');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('2030-05-11', '2030-05-10', '2030-05-06', '2030-03-15', '2030-05-09'), $result, 'Monday\'s piece a day on, another row on the same day, back by four, over the clock change, a task with a start alone');
}

function test_workspace_planning_board_a_drop_where_it_came_from_changes_nothing()
{
	$board = workspace_planning_board_moves_body('startBoard');

	pg_assert_contains("from_date: day.date", $board, 'the day it was taken from is kept');
	pg_assert_contains("(from.from_date === day.date) && (from.from_user_id === row.person.id)", $board, 'the same cell saves nothing');
	pg_assert_contains("item.addEventListener('dragend', function () { dragged = null; });", $board, 'a drag given up leaves nothing to drop');
}

// The menu of a cell's "+" is the screen's floating menu: one drawn inside
// the board was cut at its edge on the last row and took no keys.
function test_workspace_planning_board_the_add_menu_floats_over_the_board()
{
	$add = workspace_planning_board_moves_body('addHere', 8);

	pg_assert_contains('ctxMenu(', $add, 'the floating menu');
	pg_assert_false(strpos($add, 'appendChild') !== false, 'nothing is drawn in the cell');
	pg_assert_contains("menuButton(button('ws-board-add'", workspace_planning_board_moves_body('startBoard'), 'the button says it opens a menu');
}

// "Open the week on the board" of a day opens that day's week, and a board
// opened on one person says so in "Filter" and can be widened again.
function test_workspace_planning_board_opens_on_the_day_and_the_person_asked()
{
	$calendar = workspace_planning_board_moves_body('startCalendar');
	$board = workspace_planning_board_moves_body('startBoard');

	pg_assert_contains("CFG.urls.board + '?from=' + day.date + (state.person_id ? '&person=' + state.person_id : '')", $calendar, 'the week of the day');
	pg_assert_contains("{ label: t('person'), control: personSelect,", $board, 'the person is a filter of the board');
	pg_assert_contains('state.person_id = data.person_id || 0;', $board, 'and shows the one the server kept');
}

function test_workspace_planning_board_narrows_by_department_and_person()
{
	pg_assert_same(array(array(5), 5), ws_board_people(array(4, 5, 6), null, 5), 'one person');
	pg_assert_same(array(array(5, 6), 0), ws_board_people(array(4, 5, 6), array(5, 6, 9), 0), 'a department\'s people in view');
	pg_assert_same(array(array(5, 6), 0), ws_board_people(array(4, 5, 6), array(5, 6), 4), 'a person outside the department picked falls away, as on the Work Calendar');
	pg_assert_same(array(array(4, 5), 0), ws_board_people(array(4, 5), null, 8), 'somebody the reader may not see is not picked');
}

// Clashes counts the two weeks from the board's first day on the reader's
// own calendar, and the tasks the board weighs.
function test_workspace_planning_board_clashes_read_the_boards_days_and_tasks()
{
	$range = workspace_planning_board_moves_node('var state = { from: "2030-01-07", agent_channels: "only" };'
		. workspace_planning_board_moves_body('dayText', 8) . workspace_planning_board_moves_body('conflictRange', 8)
		. 'console.log(JSON.stringify(conflictRange()));', 'Pacific/Auckland');

	if ($range !== null) {
		pg_assert_same(array('from' => '2030-01-07', 'to' => '2030-01-20', 'agent_channels' => 'only'), $range, 'fourteen days east of the date line too');
	}

	$schedule = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/schedule.php');
	$start = strpos($schedule, "\nfunction ws_conflicts(");
	pg_assert_contains('ws_tasks_agent_rule(ws_tasks_agent_channels(), $agent_channels)', substr($schedule, $start, strpos($schedule, "\n}\n", $start) - $start), 'agent channels\' tasks are left out as on the board');
	pg_assert_contains("ws_conflicts(\$viewer, \$from, \$to, ws_agent_channel_mode(\$request['agent_channels'] ?? ''))", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'), 'the action says which');
}
