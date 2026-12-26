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

// The campaigns a person scheduled are not sent once the account is gone or
// switched off (email_campaign_right.php): both questions name them.
function test_employee_leaves_questions_name_scheduled_campaigns()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');

	pg_assert_same('What is left behind: scheduled campaigns that are put on hold: 2; open tasks given to the account: 1.', pg_user_left_behind_text(array('tasks' => 1, 'campaigns' => 2)));
	pg_assert_same(array('Scheduled campaigns that are put on hold at their hour if the account is still disabled then: 2.'), pg_user_disabled_sentences(array('campaigns' => 2)), 'they are put on hold, and do not go on by themselves');

	$sql = pg_user_scheduled_campaigns_sql('email_campaigns', 'last_modified_user_id', 'created_user_id', 7);

	pg_assert_contains("status = 'ready'", $sql);
	pg_assert_contains("last_modified_user_id = '7' OR (last_modified_user_id = 0 AND created_user_id = '7')", $sql, 'whoever saved it last scheduled it, as pg_email_campaign_scheduler_id() says');
}

// Only its owner can stop a running timer, so it stops with the account.
function test_employee_leaves_timer_stops()
{
	pg_assert_contains('ws_gone_timer_stop($user_id, true)', pg_test_function_source('ws_channels_user_deleted'), 'a deleted account');
	pg_assert_contains('ws_gone_timer_stop($user_id, false)', pg_test_function_source('ws_channels_user_left_team'), 'a disabled one or one out of the team');
	pg_assert_contains('ws_task_time_close($row, null, !$deleted)', pg_test_function_source('ws_gone_timer_stop'), 'as a task that goes to the bin stops it');
}

// View Order names whoever sold at the counter or cancelled the order after
// their account was deleted: the row is not left out.
function test_employee_leaves_order_names_the_seller()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php'));

	pg_assert_true(strpos($source, '/includes/fn/user_picker.php') < strpos($source, 'pg_user_picker_label('), 'its module is loaded first');
	pg_assert_contains('($order_is_local ? h(pg_user_picker_label($user_id)) : \'\')', $source, 'Sold by');
	pg_assert_contains('?: pg_user_picker_label($order_cancelled_by)', $source, 'Cancelled');
}
