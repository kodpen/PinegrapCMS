<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An assistant fills the date, time and date-and-time fields of a record in
 * the site's time zone (includes/workspace/answer_dates.php), and what the
 * Site keeper publishes gets the date its page holds a record back to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php';
require_once PG_FUNCTIONS_DIR . '/includes/workspace/answer_dates.php';

function test_workspace_answer_dates_are_read_in_one_form()
{
	$zone = 'Europe/Istanbul';
	$read = array(
		array('date', '2026-12-28', '2026-12-28'),
		array('date', '2026-2-3', '2026-02-03'),
		array('time', '9:05', '09:05'),
		array('time', '23:59:30', '23:59'),
		array('date and time', '2026-12-28 14:30', '2026-12-28 14:30'),
		array('date and time', '2026-12-28T14:30:10', '2026-12-28 14:30'),
		// A moment with an offset is told in the site's zone.
		array('date and time', '2026-12-28T21:30:00Z', '2026-12-29 00:30'),
		array('date and time', '2026-12-28T21:30:00.000Z', '2026-12-29 00:30'),
		array('date and time', '2026-12-28 14:30+03:00', '2026-12-28 14:30'),
		array('date and time', '2026-12-28T06:30:00-05:00', '2026-12-28 14:30'),
		array('date and time', '2026-12-28T06:30-0500', '2026-12-28 14:30'),
		array('date', ' ', ''),
	);

	foreach ($read as $one) {
		pg_assert_same($one[2], ws_answer_date_value($one[0], $one[1], $zone), $one[0] . ' ' . $one[1]);
	}

	// The clock goes back in Berlin: summer and winter each by its own offset.
	pg_assert_same('2026-07-01 14:00', ws_answer_date_value('date and time', '2026-07-01T12:00Z', 'Europe/Berlin'));
	pg_assert_same('2026-12-01 13:00', ws_answer_date_value('date and time', '2026-12-01T12:00Z', 'Europe/Berlin'));
}

function test_workspace_answer_dates_that_are_none_are_refused()
{
	$wrong = array(
		'date'          => array('2026-02-30', '2026-13-01', '0000-00-00', '05.06.2026', '05/06/2026', 'tomorrow', '2026-12-28 10:00', "2026-12-28\nx"),
		'time'          => array('24:00', '12:60', '9', '9 PM', 'noon'),
		'date and time' => array('2026-12-28', '2026-02-30 10:00', '2026-12-28 25:00', '28.12.2026 10:00', 'now', '2026-12-28 10:00+99:00', '2026-12-28 10:00+03:75'),
	);

	foreach ($wrong as $type => $values) {
		foreach ($values as $value) {
			pg_assert_same(null, ws_answer_date_value($type, $value, 'Europe/Istanbul'), $type . ' ' . $value);
		}
	}

	$types = array('Title' => 'text box', 'publish_date' => 'date and time', 'day' => 'date');
	$said = ws_answer_dates_read(array('Title' => '05.06.2026', 'publish_date' => 'soon'), $types);

	pg_assert_same(lang(array('string' => 'The answer to {var:1} is not a date and time: send it as YYYY-MM-DD HH:MM.', 'vars' => 'publish_date')), $said['error']);
	pg_assert_same(array('answers' => array('Title' => '05.06.2026', 'publish_date' => '2026-12-28 09:00', 'day' => ''), 'error' => ''),
		ws_answer_dates_read(array('Title' => '05.06.2026', 'publish_date' => '2026-12-28T9:00', 'day' => null), $types), 'a text keeps its words');
	// Not an object of answers: left to the check of the field.
	pg_assert_same(array('answers' => 'x', 'error' => ''), ws_answer_dates_read('x', $types));
}

function test_workspace_answer_dates_a_person_types_the_sites_way()
{
	$month_first = defined('DATE_FORMAT') && (DATE_FORMAT === 'month_day');

	pg_assert_same($month_first ? '2026-05-06' : '2026-06-05', ws_answer_date_value('date', '05.06.2026', 'Europe/Istanbul', true));
	pg_assert_same('2026-12-28 14:30', ws_answer_date_value('date and time', '2026-12-28 2:30 PM', 'Europe/Istanbul', true));
	pg_assert_same(null, ws_answer_date_value('date', '45.45.2026', 'Europe/Istanbul', true));
}

function test_workspace_answer_dates_of_a_submission_are_taken()
{
	$fields = array(
		array('name' => 'Title', 'type' => 'text box', 'required' => 1, 'label' => ''),
		array('name' => 'publish_date', 'type' => 'date and time', 'required' => 1, 'label' => 'Publication'),
		array('name' => 'own', 'type' => 'check box', 'required' => 0, 'label' => ''),
	);

	pg_assert_same('', ws_ai_agenda_form_answers_refusal($fields, array('Title' => 'A', 'publish_date' => '2026-12-28 09:00'), true));
	pg_assert_contains('Publication', ws_ai_agenda_form_answers_refusal($fields, array('Title' => 'A'), true));
	pg_assert_contains('own', ws_ai_agenda_form_answers_refusal($fields, array('Title' => 'A', 'own' => 'Yes'), false));
}

function test_workspace_answer_dates_of_a_new_record()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php';

	pg_assert_true(ws_assist_rn_fills(array('type' => 'date and time', 'control' => '')));
	pg_assert_true(ws_assist_rn_fills(array('type' => 'time', 'control' => '')));
	pg_assert_true(ws_assist_rn_fills(array('type' => 'text box', 'control' => 'text')));
	pg_assert_same(false, ws_assist_rn_fills(array('type' => 'check box', 'control' => '')));
	pg_assert_same(false, ws_assist_rn_fills(array('type' => 'file upload', 'control' => '')));
}

function test_workspace_answer_dates_are_told_to_the_model()
{
	$told = ws_plain_fields_told('form', array('__answer_kinds' => array(
		'Title' => array('type' => 'text box'), 'publish_date' => array('type' => 'date and time'), 'at' => array('type' => 'time'), 'day' => array('type' => 'date'),
	)))['text_fields'];

	pg_assert_same('plain text, no HTML tags', $told['Title']);
	pg_assert_same('a date and time, YYYY-MM-DD HH:MM, in the site\'s time zone', $told['publish_date']);
	pg_assert_same('a time, HH:MM (24 hours)', $told['at']);
	pg_assert_same('a date, YYYY-MM-DD', $told['day']);
}

function test_workspace_answer_dates_card_made_before_is_not_stale()
{
	$was = array('Title' => 'A', 'Body' => 'b');

	pg_assert_same($was, ws_answers_now(array('Title' => 'A', 'publish_date' => '', 'Body' => 'b'), $was));
	// In the order of the change, which a date laid in later follows.
	pg_assert_same(array('Title' => 'A', 'Body' => 'b', 'day' => ''), ws_answers_now(array('Title' => 'A', 'day' => '', 'Body' => 'b'), array('Title' => 'A', 'Body' => 'x', 'day' => '1')));
	// Another answer, or a field that is gone, still is a record that moved.
	pg_assert_true(ws_answers_now(array('Title' => 'B', 'Body' => 'b'), $was) !== $was);
	pg_assert_true(ws_answers_now(array('Title' => 'A'), $was) !== $was);
	pg_assert_same(array('Title' => 'A'), ws_answers_now(array('Title' => 'A'), null));
}

function test_workspace_answer_dates_the_page_holds_a_record_back_to()
{
	$row = function ($field, $operator, $value, $dynamic) {
		return array('field' => $field, 'operator' => $operator, 'value' => $value, 'dynamic_value' => $dynamic);
	};
	$types = array('Status' => 'pick list', 'Publish_Date' => 'date and time', 'aired' => 'date', 'ends' => 'date', 'Title' => 'text box');

	// The filter of the News template's article page.
	pg_assert_same(array('Publish_Date' => 'date and time'), ws_publish_dates_of(array(
		$row('status', 'is equal to', 'Live', ''),
		$row('publish_date', 'is greater than or equal to', '2000-01-01 00:00:00', ''),
		$row('publish_date', 'is less than or equal to', '', 'current date and time'),
	), $types));
	pg_assert_same(array('aired' => 'date'), ws_publish_dates_of(array($row('aired', 'is less than or equal to', '', 'current date')), $types));
	// A last day, a fixed date and a field that is no date name none.
	pg_assert_same(array(), ws_publish_dates_of(array(
		$row('ends', 'is greater than or equal to', '', 'current date'),
		$row('aired', 'is less than', '2030-01-01', ''),
		$row('title', 'is less than', '', 'current date'),
	), $types));
}

function test_workspace_answer_dates_a_publication_gets_its_moment()
{
	$now = gmmktime(21, 30, 0, 12, 28, 2026);
	$stored = array('Title' => 'A', 'publish_date' => '', 'Body' => 'b');
	$dates = array('publish_date' => 'date and time');
	$complete = array('name' => 'complete', 'from' => false, 'to' => true);

	// The status alone was changed: the answers come beside it.
	$laid = ws_publish_dates_lay(array($complete), $stored, $dates, $now, 'Europe/Istanbul');
	pg_assert_same(array('publish_date' => '2026-12-29 00:30'), $laid['set']);
	pg_assert_same($complete, $laid['fields'][0]);
	pg_assert_same(array('name' => 'answers', 'from' => $stored, 'to' => array('Title' => 'A', 'publish_date' => '2026-12-29 00:30', 'Body' => 'b')), $laid['fields'][1]);
	pg_assert_same(array('publish_date' => '2026-12-29'), ws_publish_dates_lay(array($complete), $stored, array('publish_date' => 'date'), $now, 'Europe/Istanbul')['set']);

	// Beside answers of its own, one card older than the date among them.
	$laid = ws_publish_dates_lay(array($complete, array('name' => 'answers', 'from' => array('Title' => 'A', 'Body' => 'b'), 'to' => array('Title' => 'New', 'Body' => 'b'))), $stored, $dates, $now, 'UTC');
	pg_assert_same(array('Title' => 'A', 'Body' => 'b', 'publish_date' => ''), $laid['fields'][1]['from']);
	pg_assert_same(array('Title' => 'New', 'Body' => 'b', 'publish_date' => '2026-12-28 21:30'), $laid['fields'][1]['to']);
	// What an Undo lays against the record finds it as it was written.
	pg_assert_same($laid['fields'][1]['to'], ws_answers_now(array('Title' => 'New', 'publish_date' => '2026-12-28 21:30', 'Body' => 'b'), $laid['fields'][1]['to']));
}

function test_workspace_answer_dates_never_over_one_that_stands()
{
	$dates = array('publish_date' => 'date and time');
	$complete = array('name' => 'complete', 'from' => false, 'to' => true);
	$fields = array($complete);

	// The person's, a coming one too.
	pg_assert_same(array('fields' => $fields, 'set' => array()), ws_publish_dates_lay($fields, array('publish_date' => '2027-01-15 08:00'), $dates, 1, 'UTC'));
	// The change's own.
	$fields[] = array('name' => 'answers', 'from' => array('publish_date' => ''), 'to' => array('publish_date' => '2027-01-15 08:00'));
	pg_assert_same(array('fields' => $fields, 'set' => array()), ws_publish_dates_lay($fields, array('publish_date' => ''), $dates, 1, 'UTC'));
	// A field the record lacks.
	pg_assert_same(array(), ws_publish_dates_lay(array($complete), array('Title' => 'A'), $dates, 1, 'UTC')['set']);
}
