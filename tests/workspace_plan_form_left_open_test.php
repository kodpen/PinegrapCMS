<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a plan item's window left open while a colleague changes the
 * same item: a save writes what the person changed on the form
 * and leaves the rest as it is stored (ws_event_form_request() in
 * includes/workspace/schedule.php).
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
require_once PG_FUNCTIONS_DIR . '/includes/workspace/schedule.php';

function workspace_plan_form_left_open_test_event($changes)
{
	$was = array(
		'id' => 4, 'kind' => 'meeting', 'title' => 'Supplier', 'scope' => 'people', 'people' => array(75), 'department_id' => 0,
		'start' => '2027-01-05', 'end' => '2027-01-05', 'all_day' => 0, 'start_time' => '10:00', 'end_time' => '11:00', 'note' => '', 'meeting_url' => '',
	);

	return array($changes + $was + array('was' => $was), array(
		'kind' => 'meeting', 'title' => 'Supplier', 'scope' => 'people', 'people' => array(75, 76), 'department_id' => 0,
		'start' => '2027-01-07', 'end' => '2027-01-07', 'all_day' => 0, 'start_time' => '14:00', 'end_time' => '15:30', 'note' => 'Bring samples', 'meeting_url' => 'https://meet.example.test/a',
	));
}

function test_a_plan_items_title_leaves_its_time_people_and_note()
{
	list($request, $stored) = workspace_plan_form_left_open_test_event(array('title' => 'Supplier visit'));
	$asked = ws_event_form_request($request, $stored);

	pg_assert_same('Supplier visit', $asked['title'], 'the title typed');

	foreach (array('start', 'end', 'start_time', 'end_time', 'people', 'note', 'meeting_url') as $field) {
		pg_assert_same($stored[$field], $asked[$field], $field . ' as stored');
	}

	pg_assert_same(4, $asked['id'], 'the item');
	pg_assert_false(array_key_exists('was', $asked), 'nothing else is passed on');
}

function test_a_plan_items_hours_go_together_and_keep_the_day_moved_meanwhile()
{
	list($request, $stored) = workspace_plan_form_left_open_test_event(array('end_time' => '12:00'));
	$asked = ws_event_form_request($request, $stored);

	pg_assert_same(array('10:00', '12:00'), array($asked['start_time'], $asked['end_time']), 'the hours the person saw');
	pg_assert_same('2027-01-07', $asked['start'], 'the day a colleague chose');
}

function test_another_scope_starts_its_people_anew()
{
	list($request, $stored) = workspace_plan_form_left_open_test_event(array('scope' => 'people'));
	$request['was']['scope'] = 'company';
	$stored['scope'] = 'company';
	$stored['people'] = array();

	pg_assert_same(array(75), ws_event_form_request($request, $stored)['people'], 'the people as the form shows them');
}

function test_a_plan_item_request_without_opening_values_stays_as_it_is()
{
	pg_assert_same(array('id' => 4, 'title' => 'x'), ws_event_form_request(array('id' => 4, 'title' => 'x'), array('title' => 'y')), 'the quick leave and the API');
}

function test_the_plan_items_window_says_how_it_opened()
{
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'sent.was = opened;') !== false, 'its save sends the opening values');
}
