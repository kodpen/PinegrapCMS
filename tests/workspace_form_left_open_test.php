<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task's form left open while a colleague changes the same
 * task: a save writes what the person changed on the form
 * and leaves the rest as it is stored (ws_task_form_request() in
 * includes/workspace/tasks.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php';

function workspace_form_left_open_test_task($changes)
{
	$was = array(
		'task_id' => 7, 'title' => 'Print the menu', 'description' => '- [ ] Proof', 'start_date' => '', 'due_date' => '2027-01-05',
		'priority' => 'normal', 'estimate_minutes' => 0, 'assignees' => array(75), 'refs' => array('<#product:3>'),
		'recurrence' => array('frequency' => 'weekly', 'interval' => 1),
	);

	return $changes + $was + array('force' => 0, 'was' => $was);
}

function test_a_task_form_writes_only_what_was_changed_on_it()
{
	$asked = ws_task_form_request(workspace_form_left_open_test_task(array('title' => 'Print the menu now')), array(75, 76), array('<#product:3>'));

	pg_assert_same('Print the menu now', $asked['title'], 'the title typed');
	pg_assert_same(7, $asked['task_id'], 'the task is still named');

	foreach (array('description', 'due_date', 'start_date', 'assignees', 'refs', 'priority', 'recurrence', 'was') as $field) {
		pg_assert_false(array_key_exists($field, $asked), $field . ' is left as it is stored');
	}
}

function test_a_task_form_keeps_the_people_and_records_added_meanwhile()
{
	$asked = ws_task_form_request(workspace_form_left_open_test_task(array('assignees' => array(74), 'refs' => array('<#product:3>', '<#order:9>'))),
		array('75', '76'), array('<#product:3>', '<#contact:4>'));

	pg_assert_same(array(76, 74), $asked['assignees'], 'the one taken off goes, the one added meanwhile stays');
	pg_assert_same(array('<#product:3>', '<#contact:4>', '<#order:9>'), $asked['refs'], 'the record tagged meanwhile stays');
}

function test_a_task_forms_new_date_takes_its_repeat_along()
{
	$asked = ws_task_form_request(workspace_form_left_open_test_task(array('due_date' => '2027-01-12')), array(75), array());

	pg_assert_same('weekly', $asked['recurrence']['frequency'], 'the series moves with the date');
}

function test_files_taken_out_of_the_words_leave_the_records_stored_now()
{
	$asked = ws_task_form_request(workspace_form_left_open_test_task(array('description' => '', 'files_out' => array(5))), array(75), array('<#file:5>', '<#order:9>'));

	pg_assert_same(array('<#file:5>', '<#order:9>'), $asked['refs'], 'the list files_out is taken from');
}

function test_a_request_without_the_forms_opening_values_stays_as_it_is()
{
	$request = array('task_id' => 7, 'due_date' => '', 'assignees' => array(75));

	pg_assert_same($request, ws_task_form_request($request, array(76), array()), 'a board card names only its fields');
}

function test_the_task_form_says_how_it_opened()
{
	$read = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');
	$workspace = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_true(strpos($read, 'data.was = ctx.drawer.valuesStart') !== false, 'the task page');
	pg_assert_true(strpos($workspace, 'self.valuesStart = task ? self.values() : null;') !== false, 'taken when the form is drawn');
}
