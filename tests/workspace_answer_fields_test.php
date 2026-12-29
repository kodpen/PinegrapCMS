<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An assistant fills the date, time, date-and-time and one-choice fields of a
 * record (includes/workspace/answer_fields.php), and what the Site keeper
 * publishes gets the Status and the date its page asks for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php';
require_once PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php';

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

function test_workspace_answer_choices_are_held_to_the_options()
{
	pg_assert_true(ws_answer_fills(array('type' => 'pick list', 'multiple' => '0')));
	pg_assert_true(ws_answer_fills(array('type' => 'radio button')));
	// A choice of several is told by its options, here not given.
	pg_assert_same(false, ws_answer_fills(array('type' => 'pick list', 'multiple' => '1')));
	pg_assert_same(false, ws_answer_fills(array('type' => 'check box')));
	pg_assert_same(false, ws_answer_fills(array('type' => 'check box', 'options' => array('I agree'))), 'a single box is the person\'s own');
	pg_assert_same(false, ws_answer_fills(array('type' => 'file upload')));

	$options = array('Draft', 'Published');
	pg_assert_same('', ws_answer_choice_refusal($options, 'Published', 'status'));
	pg_assert_same('', ws_answer_choice_refusal($options, '', 'status'));
	// A field that points at other records is asked by its kind.
	pg_assert_same('', ws_answer_choice_refusal(null, 'X-1', 'author'));
	$said = ws_answer_choice_refusal($options, 'published', 'status');
	pg_assert_contains('status', $said);
	pg_assert_contains('Draft | Published', $said, 'the options are named, so that the model writes one');
	pg_assert_same('one of: Draft | Published', ws_plain_fields_told('form', array('__answer_kinds' => array('status' => array('type' => 'pick list', 'options' => $options))))['text_fields']['status']);
}

function test_workspace_publish_asks_of_the_page()
{
	$row = function ($field, $operator, $value, $dynamic) {
		return array('field' => $field, 'operator' => $operator, 'value' => $value, 'dynamic_value' => $dynamic);
	};
	$kinds = array(
		'Status' => array('type' => 'pick list', 'choice' => true), 'Publish_Date' => array('type' => 'date and time', 'choice' => false),
		'aired' => array('type' => 'date', 'choice' => false), 'ends' => array('type' => 'date', 'choice' => false), 'Title' => array('type' => 'text box', 'choice' => false),
	);

	// The filter of the News template's article page.
	pg_assert_same(array('live' => array('Status' => 'Live'), 'dates' => array('Publish_Date' => 'date and time')), ws_publish_asks(array(
		$row('status', 'is equal to', 'Live', ''),
		$row('publish_date', 'is greater than or equal to', '2000-01-01 00:00:00', ''),
		$row('publish_date', 'is less than or equal to', '', 'current date and time'),
	), $kinds));
	pg_assert_same(array('aired' => 'date'), ws_publish_asks(array($row('aired', 'is less than or equal to', '', 'current date')), $kinds)['dates']);
	// A last day, a fixed date, a text and a field that is no date name none.
	pg_assert_same(array('live' => array(), 'dates' => array()), ws_publish_asks(array(
		$row('ends', 'is greater than or equal to', '', 'current date'),
		$row('aired', 'is less than', '2030-01-01', ''),
		$row('title', 'is less than', '', 'current date'),
		$row('title', 'is equal to', 'A', ''),
		$row('status', 'is not equal to', 'Draft', ''),
		$row('gone', 'is equal to', 'x', ''),
	), $kinds));
}

function test_workspace_publish_gives_the_record_what_the_page_asks()
{
	$now = gmmktime(21, 30, 0, 12, 28, 2026);
	$stored = array('Title' => 'A', 'status' => 'Draft', 'publish_date' => '', 'Body' => 'b');
	$asks = array('live' => array('status' => 'Live'), 'dates' => array('publish_date' => 'date and time'));
	$complete = array('name' => 'complete', 'from' => false, 'to' => true);

	// The record alone was completed: the answers come beside it.
	$laid = ws_publish_lay(array($complete), $stored, $asks, $now, 'Europe/Istanbul');
	pg_assert_same(array('status' => 'Live', 'publish_date' => '2026-12-29 00:30'), $laid['set']);
	pg_assert_same($complete, $laid['fields'][0]);
	pg_assert_same(array('name' => 'answers', 'from' => $stored, 'to' => array('Title' => 'A', 'status' => 'Live', 'publish_date' => '2026-12-29 00:30', 'Body' => 'b'), 'filled' => array('status', 'publish_date')), $laid['fields'][1]);
	pg_assert_same('2026-12-29', ws_publish_lay(array($complete), $stored, array('live' => array(), 'dates' => array('publish_date' => 'date')), $now, 'Europe/Istanbul')['set']['publish_date']);

	// Beside answers of its own, a card older than these fields among them.
	$laid = ws_publish_lay(array($complete, array('name' => 'answers', 'from' => array('Title' => 'A', 'Body' => 'b'), 'to' => array('Title' => 'New', 'Body' => 'b'))), $stored, $asks, $now, 'UTC');
	pg_assert_same(array('Title' => 'A', 'Body' => 'b', 'status' => 'Draft', 'publish_date' => ''), $laid['fields'][1]['from']);
	pg_assert_same(array('Title' => 'New', 'Body' => 'b', 'status' => 'Live', 'publish_date' => '2026-12-28 21:30'), $laid['fields'][1]['to']);
	pg_assert_same(array('status', 'publish_date'), $laid['fields'][1]['filled'], 'not the title, which the change wrote itself');
	// What an Undo lays against the record finds it as it was written.
	pg_assert_same($laid['fields'][1]['to'], ws_answers_now(array('Title' => 'New', 'status' => 'Live', 'publish_date' => '2026-12-28 21:30', 'Body' => 'b'), $laid['fields'][1]['to']));
}

function test_workspace_publish_never_writes_over_a_date_that_stands()
{
	$asks = array('live' => array('status' => 'Live'), 'dates' => array('publish_date' => 'date and time'));
	$complete = array('name' => 'complete', 'from' => false, 'to' => true);

	// A person's date, a coming one too; the Status holds what the page asks.
	pg_assert_same(array('fields' => array($complete), 'set' => array()), ws_publish_lay(array($complete), array('status' => 'Live', 'publish_date' => '2027-01-15 08:00'), $asks, 1, 'UTC'));
	// The change's own.
	$fields = array($complete, array('name' => 'answers', 'from' => array('publish_date' => ''), 'to' => array('publish_date' => '2027-01-15 08:00')));
	pg_assert_same(array('fields' => $fields, 'set' => array()), ws_publish_lay($fields, array('publish_date' => ''), $asks, 1, 'UTC'));
	// Fields the record lacks.
	pg_assert_same(array(), ws_publish_lay(array($complete), array('Title' => 'A'), $asks, 1, 'UTC')['set']);
}

function test_workspace_publish_is_said_in_the_run_record()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/assist_record.php';
	$context = array('title' => function () { return 'Article'; }, 'place' => function () { return ''; }, 'assistant' => 'Pinegrap AI');
	$said = ws_assist_record_sentence(array('kind' => 'shown_set', 'values' => array('record_type' => 'form', 'record_id' => 4, 'set' => array('status' => 'Live', 'publish_date' => '2026-12-29 00:30'))), $context);
	pg_assert_true(in_array('status: Live', $said['detail'], true) && in_array('publish_date: 2026-12-29 00:30', $said['detail'], true));
	$said = ws_assist_record_sentence(array('kind' => 'box_left', 'values' => array('record_type' => 'form', 'record_id' => 4, 'box' => 'I wrote this')), $context);
	pg_assert_contains('I wrote this', $said['text']);
}

function test_workspace_answer_points_at_a_record_by_name_or_code()
{
	$choices = array('AB12CD34EF' => 'Ayşe Demir', 'GH56IJ78KL' => 'Şule Işık', 'MN90OP12QR' => 'Same', 'ST34UV56WX' => 'same');

	pg_assert_same('AB12CD34EF', ws_answer_pointed($choices, 'AB12CD34EF'));
	pg_assert_same('AB12CD34EF', ws_answer_pointed($choices, ' ayşe demir '));
	pg_assert_same('GH56IJ78KL', ws_answer_pointed($choices, 'Şule Işık'));
	pg_assert_same('', ws_answer_pointed($choices, ''));
	pg_assert_same(null, ws_answer_pointed($choices, 'Nobody'));
	pg_assert_same(null, ws_answer_pointed($choices, 'Same'), 'two records of one name: only the code tells them apart');

	$field = array('type' => 'pick list', 'multiple' => '0', 'kind' => 'reference', 'control' => '');
	pg_assert_true(ws_assist_rn_fills($field), 'the artist of a new artwork');
	pg_assert_same(false, ws_assist_rn_fills(array('multiple' => '1') + $field));
	pg_assert_same(false, ws_answer_points(array('kind' => '') + $field));
	pg_assert_contains('name or the code', ws_plain_fields_told('form', array('__answer_kinds' => array('artist' => array('type' => 'pick list', 'points' => true))))['text_fields']['artist']);
}

function test_workspace_answer_points_is_told_by_write_a_post()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php';
	$field = array('name' => 'artist', 'label' => 'Artist', 'type' => 'pick list', 'required' => true, 'options' => array());
	$home = array('page_id' => 5, 'name' => 'Artworks');

	pg_assert_contains('name or the code', ws_ai_posts_home_present($home, 'collection', 'studio', array($field + array('kind_target' => array('form_id' => 4))))['fields'][0]['takes']);
	pg_assert_same(false, isset(ws_ai_posts_home_present($home, 'collection', 'studio', array($field))['fields'][0]['takes']));
	pg_assert_contains('ws_answers_pointed($caller[\'owner\'], $values, (int) $home[\'home\'])', pg_test_function_source('ws_ai_posts_input'));
	pg_assert_contains('ws_ai_posts_input($caller, $home, $values, $live)', pg_test_function_source('ws_ai_posts_write'));
	pg_assert_contains('ws_ai_posts_input($caller, $home, $values)', pg_test_function_source('ws_ai_posts_check'));
}

function test_workspace_answer_never_names_a_record_the_person_may_not_read()
{
	$read = function ($role, $answers, $new = true) {
		$out = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/answer_points_run.php') . ' ' . escapeshellarg(json_encode(array('role' => $role, 'answers' => $answers, 'new' => $new))) . ' 2>&1');
		$got = json_decode((string) $out, true);
		pg_assert_true(is_array($got), (string) $out);

		return $got;
	};

	pg_assert_same(array('answers' => array('artist' => 'BBBBBBBBBB'), 'error' => ''), $read(1, array('artist' => 'hidden')), 'a manager names it');

	foreach (array('Hidden', 'BBBBBBBBBB', 'Nobody', '') as $asked) {
		$error = $read(3, array('artist' => $asked))['error'];
		pg_assert_contains('Ada (AAAAAAAAAA)', $error);
		pg_assert_same(false, strpos($error, 'Hidden'));
		pg_assert_same(false, strpos($error, 'BBBBBBBBBB'));
	}

	pg_assert_same('AAAAAAAAAA', $read(3, array('artist' => ' ada '))['answers']['artist']);
	pg_assert_same(array('answers' => array('title' => 'A'), 'error' => ''), $read(1, array('title' => 'A'), false), 'a change leaves out what it does not write');
	pg_assert_same(array('artist' => 'AAAAAAAAAA'), $read(1, array('artist' => 'Ada'))['answers'], 'nor is an optional one added');
}

function test_workspace_answer_several_is_told_from_a_statement()
{
	$options = array('Vegetarian', 'Vegan', 'Spicy, hot');

	foreach (array(array('type' => 'check box'), array('type' => 'pick list', 'multiple' => '1')) as $field) {
		pg_assert_true(ws_answer_fills($field + array('options' => $options)));
		pg_assert_true(ws_assist_rn_fills($field + array('control' => '', 'options' => $options)));
	}

	pg_assert_same(false, ws_assist_rn_fills(array('type' => 'check box', 'control' => '', 'options' => array('I agree'))));
	pg_assert_same(false, ws_answer_is_several(array('type' => 'pick list', 'multiple' => '0', 'options' => $options)), 'one answer');
}

function test_workspace_answer_several_is_read_as_it_is_written()
{
	$options = array('Vegetarian', 'Vegan', 'Spicy, hot');

	// One a line, in the form's order.
	foreach (array(array('spicy, hot', 'Vegan'), "Spicy, hot\r\nvegan", 'Vegan | Spicy, hot', "Vegan\nVegan\nSpicy, hot") as $given) {
		pg_assert_same("Vegan\nSpicy, hot", ws_answer_several_text($options, $given));
	}

	pg_assert_same("Vegetarian\nVegan", ws_answer_several_text($options, 'Vegan, Vegetarian'));
	pg_assert_same('Spicy, hot', ws_answer_several_text($options, 'Spicy, hot'), 'a comma of an option parts nothing');
	pg_assert_same("Vegan\nSpicy, hot", ws_answer_several_text($options, 'spicy, hot, Vegan'), 'nor beside another');
	pg_assert_same(null, ws_answer_several_text($options, 'Vegan, Spicy, cold'));

	// A comma without a space after it, in an option and between two.
	foreach (array('1,5 kg, 2 kg', '2 kg,1,5 kg', '1,5 KG , 2 kg') as $given) {
		pg_assert_same("1,5 kg\n2 kg", ws_answer_several_text(array('1,5 kg', '2 kg', '5 kg'), $given), $given);
	}

	pg_assert_same("Vegan\nSpicy, hot", ws_answer_several_text($options, 'Vegan,Spicy,hot'));
	pg_assert_same('', ws_answer_several_text($options, ''));
	pg_assert_same('', ws_answer_several_text($options, array()));
	pg_assert_same(null, ws_answer_several_text($options, 'Vegan | Salty'));
	pg_assert_same(null, ws_answer_several_text($options, array('Vegan', array('Spicy, hot'))));

	pg_assert_same('', ws_answer_choice_refusal($options, "Vegan\nVegetarian", 'diet', true));
	pg_assert_contains('Vegetarian | Vegan', ws_answer_choice_refusal($options, "Vegan\nSalty", 'diet', true));
	pg_assert_same('any of these, one a line: Vegetarian | Vegan | Spicy, hot', ws_plain_fields_told('form', array('__answer_kinds' => array('diet' => array('type' => 'check box', 'several' => true, 'options' => $options))))['text_fields']['diet']);
}

function test_workspace_answer_several_of_a_new_record()
{
	$fields = array('name' => array('type' => 'text box', 'control' => 'text'), 'diet' => array('type' => 'check box', 'control' => '', 'options' => array('Vegetarian', 'Vegan')));

	pg_assert_same(array('name' => 'Soup', 'diet' => "Vegan\nVegetarian"), ws_assist_rn_answers($fields, array('name' => 'Soup', 'diet' => array('Vegan', 'Vegetarian'))));
	pg_assert_contains('not a list', ws_assist_rn_answers($fields, array('name' => array('Soup'))));
}

function test_workspace_answer_several_stand_in_one_line_on_a_card()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php';
	$fields = array('diet' => array('label' => 'Diet', 'several' => true), 'note' => array('label' => 'Note'));

	pg_assert_same(array('Diet' => 'Vegan, Spicy', 'Note' => "a\nb"), ws_change_answers_by_label(array('diet' => "Vegan\nSpicy", 'note' => "a\nb"), $fields));
}
