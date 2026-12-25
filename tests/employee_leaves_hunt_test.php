<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the records that still name somebody who left the team: a task
 * and a plan item can be saved, keep the name until somebody takes it off,
 * and never pass to whoever saves them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_employee_leaves_record_keeps_whom_it_names()
{
	pg_assert_same(array('people' => array(7, 8), 'refused' => array()), ws_people_asked(array('7', 8), array('7', 8), array(8, 9)), 'somebody who left stays on what names them');
	pg_assert_same(array('people' => array(9), 'refused' => array()), ws_people_asked(array(9), array(7), array(8, 9)), 'and is taken off by a save that leaves them out');
	pg_assert_same(array('people' => array(8), 'refused' => array(7)), ws_people_asked(array(7, 8), array(), array(8, 9)), 'nobody who left is put on something new');
	pg_assert_same(array('people' => array(8), 'refused' => array()), ws_people_asked(array(0, 8, '8', -1), array(), array(8)), 'each once, no number that is no account');
	pg_assert_same(array('people' => array(), 'refused' => array()), ws_people_asked(null, array(7), array(8)), 'nothing sent');
}

function test_employee_leaves_task_and_plan_ask_it()
{
	pg_assert_contains("ws_people_asked(\$data['assignees'], is_array(\$current) ? ws_task_assignee_ids(", pg_test_function_source('ws_task_validate'));

	$plan = pg_test_function_source('ws_event_save_check');

	pg_assert_contains("ws_event_named_ids((int) \$data['id'])", $plan);
	pg_assert_contains("ws_people_asked(\$data['people'] ?? array(), \$named, \$team)", $plan);
	pg_assert_true(strpos($plan, 'ws_people_asked(') < strpos($plan, "\$people[(int) \$viewer['id']]"), 'whoever saves it steps in only where nobody is named');
	pg_assert_true(strpos($plan, "'ws_is_team_member'") === false, 'a leave is still about somebody who left');
}

function test_employee_leaves_forms_draw_whom_they_name()
{
	$script = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));

	pg_assert_contains('allowed, task && task.assignees);', $script, 'the task form');
	pg_assert_contains('event.people : undefined, event && event.left);', $script, 'the plan form');
	pg_assert_contains('h.peopleWithLeft(h.boot().people, field.value(), ctx.task && ctx.task.assignees)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js'), 'the task read page');
	pg_assert_contains("'left'] = ws_people_left(", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));

	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $out, $code);

	if (($code !== 0) || !preg_match('/\n    function peopleWithLeft\(.*?\n    \}\n/s', $script, $match)) {
		pg_assert_true($code !== 0, 'peopleWithLeft() is there');
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgleftjs');
	file_put_contents($file, $match[0] . '
		var left = [{ id: 7, name: "Ada" }, { id: 8, name: "Bo" }];
		console.log(JSON.stringify([
			peopleWithLeft([{ id: 8, name: "Bo" }], [7, 8], left),
			peopleWithLeft([{ id: 8, name: "Bo" }], [8], left),
			peopleWithLeft([{ id: 8, name: "Bo" }], [7])
		]));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	pg_assert_same('[[{"id":7,"name":"Ada","left":true},{"id":8,"name":"Bo"}],[{"id":8,"name":"Bo"}],[{"id":8,"name":"Bo"}]]', implode('', $out), 'the one who left stands before the team, marked');
}
