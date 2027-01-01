<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a custom form that is a quiz (includes/fn/custom_form.php,
 * pg_cf_quiz_score()): which fields are questions, when an answer is right,
 * and which paths write the score.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A quiz question as a form_fields row.
function _test_quiz_field($id, $answer, $type = 'text box', $more = array())
{
	return $more + array('id' => (string) $id, 'type' => $type, 'quiz_question' => '1', 'quiz_answer' => $answer, 'rules' => null);
}

function _test_quiz_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

function test_form_quiz_score_counts_the_questions_only()
{
	$fields = array(
		_test_quiz_field(1, 'Paris'),
		_test_quiz_field(2, '4', 'radio button'),
		_test_quiz_field(3, 'Red', 'check box'),
		array('quiz_question' => '0') + _test_quiz_field(4, 'x'),
	);

	pg_assert_same(100, pg_cf_quiz_score($fields, array('1' => 'paris', '2' => '4', '3' => array('Red'), '4' => 'y')));
	pg_assert_same(67, pg_cf_quiz_score($fields, array('1' => 'Paris', '2' => '4', '3' => '')));
	pg_assert_same(0, pg_cf_quiz_score($fields, array('1' => 'Rome', '2' => '3')), 'an answer that did not come is wrong');
	pg_assert_same(100, pg_cf_quiz_score(array(), array()), 'no question: nothing to get wrong');
}

// "Show this field if" hides a question, or a step holding it: the visitor
// was never asked it, and still could not reach 100%.
function test_form_quiz_a_question_the_visitor_was_not_shown_is_not_scored()
{
	$fields = array(_test_quiz_field(1, 'Yes', 'radio button'), _test_quiz_field(2, 'Paris'));

	pg_assert_same(100, pg_cf_quiz_score($fields, array('1' => 'Yes', '2' => ''), array('2' => true)));
	pg_assert_same(50, pg_cf_quiz_score($fields, array('1' => 'Yes', '2' => '')), 'shown and left empty: wrong');

	$form = _test_quiz_source('custom_form.php');
	pg_assert_contains('pg_cf_shown_when_hidden($page_fields, $shown_when_values), pg_cf_quiz_options($page_fields))', $form, 'the form\'s own script scores through it');
}

// "Save for Later" is no answer yet: it was scored on what was filled so far
// and sent back with "you did not pass the quiz".
function test_form_quiz_saved_for_later_is_neither_scored_nor_failed()
{
	$form = _test_quiz_source('custom_form.php');

	$saved = strpos($form, "pg_form_sent_once_remember(\$url, '', true);\n        go(\$url);");

	pg_assert_true($saved !== false, 'a draft is sent back to its form');
	pg_assert_true(strpos($form, 'pg_cf_quiz_score(') > $saved, 'before the score');
	pg_assert_true(strpos($form, 'pg_cf_quiz_passed(') > $saved, 'and before the result');
}

function test_form_quiz_the_record_page_shows_no_score_of_a_draft()
{
	pg_assert_contains("'quiz' => empty(\$form_row['complete']) ? 0 : (int)db_value(", _test_quiz_source('includes/fn/widgets.php'), 'a draft would read 0%');
}

// A quiz saved for later kept the score of its half filled draft for good,
// so its course lesson could never be completed.
function test_form_quiz_a_form_finished_later_is_scored_from_its_stored_answers()
{
	$fields = array(
		_test_quiz_field(1, 'Red', 'check box'),
		_test_quiz_field(2, '', 'file upload', array('quiz_question' => '0')),
		_test_quiz_field(3, 'x', 'radio button', array('rules' => '{"other":{"label":"Other"}}')),
	);
	$rows = array(
		array('form_field_id' => '1', 'data' => 'Blue', 'file_id' => '0'),
		array('form_field_id' => '1', 'data' => 'Red', 'file_id' => '0'),
		array('form_field_id' => '2', 'data' => '', 'file_id' => '9'),
		array('form_field_id' => '3', 'data' => 'Other: Rome', 'file_id' => '0'),
		array('form_field_id' => '8', 'data' => 'a deleted field', 'file_id' => '0'),
	);

	pg_assert_same(array(1 => array('Blue', 'Red'), 2 => '9', 3 => 'Other: Rome'), pg_cf_quiz_stored_values($fields, $rows));
	pg_assert_same('pg-other', pg_cf_quiz_stored_values($fields, $rows, true)[3], 'as "Shown when" names it');

	$mail = _test_quiz_source('includes/fn/mail.php');
	$mail = substr($mail, strpos($mail, 'function pg_send_custom_form_notifications('));
	pg_assert_true(strpos($mail, 'pg_cf_quiz_rescore($form_id);') < strpos($mail, "if (!\$custom_form['enabled'])"), 'scored whether or not an e-mail goes, and before it');

	$api = _test_quiz_source('includes/api/resources/forms.php');
	pg_assert_same(2, substr_count($api, 'pg_cf_quiz_rescore('), 'a record the API completes or makes');
}

// "İstanbul" lowered by the default rules is "i̇stanbul" with a combining dot,
// "IRMAK" is "irmak": neither met what a visitor types.
function test_form_quiz_an_answer_is_read_in_turkish_letters_too()
{
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'İstanbul'), 'istanbul'));
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'İstanbul'), 'Istanbul'));
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'istanbul'), 'İSTANBUL'));
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'ırmak'), 'IRMAK'));
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'Ireland'), 'ireland'), 'the default rules still hold');
	pg_assert_same(false, pg_cf_quiz_right(_test_quiz_field(1, 'kapı'), 'kapi'), 'another letter is another word');
}

// The Correct Answer box keeps a space typed after the word, the site's form
// trims what the visitor types; the designer keeps a date as it was typed.
function test_form_quiz_spaces_and_a_date_typed_the_site_way_do_not_fail_an_answer()
{
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'Vince Young '), 'vince  young'));
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, '1/4/2006', 'date'), '1/4/2006'));
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, '2006-01-04', 'date'), '2006-01-04'));
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, '14:30', 'time'), '14:30'));
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, '5'), '5.0'), 'a number is its value, as before');
	pg_assert_same(false, pg_cf_quiz_right(_test_quiz_field(1, 'Vince Young'), 'VinceYoung'));
}

// The right word typed beside "Other" is stored as "Other: Paris", and a
// chosen "Other" is never "Other" alone: both were always wrong.
function test_form_quiz_an_other_answer_can_be_the_correct_one()
{
	$rules = array('rules' => '{"other":{"label":"Other"}}');

	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'Paris', 'radio button', $rules), 'Other: paris'), 'the text typed');
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'Other', 'radio button', $rules), 'Other: none of them'), 'the option itself');
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'Other: Paris', 'radio button', $rules), 'Other: Paris'));
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'Paris', 'check box', $rules), array('Other: Paris')));
	pg_assert_same(false, pg_cf_quiz_right(_test_quiz_field(1, 'Paris', 'radio button', $rules), 'Other: Rome'));
	pg_assert_same(false, pg_cf_quiz_right(_test_quiz_field(1, 'Paris'), 'Other: Paris'), 'a field without the option');
}

// A choice stores its value ("CA"), the author reads and types its text
// ("California"); a radio group of the designer is born with values the
// author never sees ("secenek_1").
function test_form_quiz_the_correct_choice_may_be_named_by_its_text()
{
	$options = array('1' => array(
		array('label' => 'Arkansas', 'value' => 'AK'),
		array('label' => 'California', 'value' => 'CA'),
	));

	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'california', 'pick list'), 'CA', $options['1']));
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'CA', 'pick list'), 'CA', $options['1']), 'its value, as before');
	pg_assert_same(false, pg_cf_quiz_right(_test_quiz_field(1, 'California', 'pick list'), 'AK', $options['1']));
	pg_assert_same(100, pg_cf_quiz_score(array(_test_quiz_field(1, 'California', 'pick list')), array('1' => 'CA'), array(), $options));

	$crossed = array(array('label' => '2', 'value' => '1'), array('label' => '1', 'value' => '2'));
	pg_assert_same(false, pg_cf_quiz_right(_test_quiz_field(1, '1', 'radio button'), '2', $crossed), 'an answer that is a value names no text');

	pg_assert_contains('pg_cf_quiz_options($page_fields))', _test_quiz_source('custom_form.php'), 'the site\'s form');
}

// Quiz Question ticked with Correct Answer left empty: leaving the question
// blank was right and every answer wrong. A field turned into an upload
// keeps its flag and could never be right.
function test_form_quiz_a_question_nothing_can_answer_is_not_scored()
{
	$paris = _test_quiz_field(1, 'Paris');

	pg_assert_same(0, pg_cf_quiz_score(array($paris, _test_quiz_field(2, '')), array('1' => 'Rome', '2' => '')));
	pg_assert_same(100, pg_cf_quiz_score(array($paris, _test_quiz_field(2, ' ')), array('1' => 'Paris', '2' => 'my reason')));
	pg_assert_same(100, pg_cf_quiz_score(array($paris, _test_quiz_field(2, 'x', 'file upload')), array('1' => 'Paris', '2' => '')));
	pg_assert_same(100, pg_cf_quiz_score(array($paris, _test_quiz_field(2, 'x', 'signature')), array('1' => 'Paris', '2' => '')));
	pg_assert_same(50, pg_cf_quiz_score(array($paris, _test_quiz_field(2, '', 'check box')), array('1' => 'Paris', '2' => array('Yes'))), 'a box to be left empty');
	pg_assert_same(100, pg_cf_quiz_score(array($paris, _test_quiz_field(2, '', 'check box')), array('1' => 'Paris', '2' => '')));
	pg_assert_same(100, pg_cf_quiz_score(array(_test_quiz_field(1, '0')), array('1' => '0')), 'zero is an answer');
}

// Correct Answer took one right choice and one of the ticked boxes was
// enough: ticking every box answered any question.
function test_form_quiz_several_choices_are_right_as_the_exact_set()
{
	$pick = array('multiple' => '1');
	$all = array('Red', 'Blue', 'Green');

	foreach (array(array('check box', array()), array('pick list', $pick)) as $kind) {
		$two = _test_quiz_field(1, "Red\r\n\n blue ", $kind[0], $kind[1]);
		pg_assert_same(true, pg_cf_quiz_right($two, array('Blue', 'Red')), $kind[0] . ': the set, in any order');
		pg_assert_same(false, pg_cf_quiz_right($two, 'Red'), $kind[0] . ': one missing');
		pg_assert_same(false, pg_cf_quiz_right($two, array('Red', 'Green')), $kind[0] . ': one missing, a wrong one');
		pg_assert_same(false, pg_cf_quiz_right($two, $all), $kind[0] . ': one too many, all ticked');
		pg_assert_same(false, pg_cf_quiz_right($two, ''), $kind[0] . ': none ticked');

		$one = _test_quiz_field(1, 'Red', $kind[0], $kind[1]);
		pg_assert_same(true, pg_cf_quiz_right($one, array('Red')), $kind[0] . ': a single line');
		pg_assert_same(true, pg_cf_quiz_right($one, 'Red'), $kind[0] . ': one stored value');
		pg_assert_same(false, pg_cf_quiz_right($one, $all), $kind[0] . ': a single line, all ticked');
	}

	pg_assert_same(false, pg_cf_quiz_right(_test_quiz_field(1, '', 'check box'), $all), 'a box to be left empty');
}

function test_form_quiz_each_line_may_name_a_choice_by_its_text_or_value()
{
	$options = array(
		array('label' => 'Arkansas', 'value' => 'AK'),
		array('label' => 'California', 'value' => 'CA'),
		array('label' => 'Texas', 'value' => 'TX'),
	);
	$two = _test_quiz_field(1, "California\nAK", 'check box');

	pg_assert_same(true, pg_cf_quiz_right($two, array('AK', 'CA'), $options));
	pg_assert_same(false, pg_cf_quiz_right($two, array('AK', 'CA', 'TX'), $options));
	pg_assert_same(false, pg_cf_quiz_right($two, array('AK'), $options));

	$other = _test_quiz_field(1, "Red\nParis", 'check box', array('rules' => '{"other":{"label":"Other"}}'));
	pg_assert_same(true, pg_cf_quiz_right($other, array('Red', 'Other: paris')));
	pg_assert_same(false, pg_cf_quiz_right($other, array('Red', 'Other: Rome')));
}

function test_form_quiz_one_choice_or_a_typed_answer_takes_any_line()
{
	$typed = _test_quiz_field(1, "İstanbul\nConstantinople");

	pg_assert_same(true, pg_cf_quiz_right($typed, 'istanbul'));
	pg_assert_same(true, pg_cf_quiz_right($typed, 'CONSTANTINOPLE'));
	pg_assert_same(false, pg_cf_quiz_right($typed, 'Ankara'));
	pg_assert_same(false, pg_cf_quiz_right($typed, 'İstanbul Constantinople'), 'the lines are no one answer');
	pg_assert_same(false, pg_cf_quiz_right($typed, ''));

	foreach (array('radio button', 'pick list') as $type) {
		pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, "4\nfour", $type, array('multiple' => '0')), 'Four'), $type);
	}

	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, "2006-01-04\n2006-01-05", 'date'), '2006-01-05'));
	pg_assert_same(100, pg_cf_quiz_score(array($typed), array('1' => 'Istanbul')));
}

// A ranking is stored as its options in the visitor's order, one a line.
function test_form_quiz_a_ranking_is_right_in_its_order()
{
	$field = _test_quiz_field(1, "Gold\nSilver\nBronze", 'text area', array('rules' => '{"kind":{"is":"ranking","options":["Silver","Gold","Bronze"]}}'));

	pg_assert_same(true, pg_cf_quiz_right($field, "Gold\r\nSilver\r\nBronze"));
	pg_assert_same(false, pg_cf_quiz_right($field, "Silver\nGold\nBronze"), 'another order');
	pg_assert_same(false, pg_cf_quiz_right($field, "Gold\nSilver"), 'one missing');
	pg_assert_same(false, pg_cf_quiz_right($field, 'Gold'), 'a place alone is no order');
	pg_assert_same(false, pg_cf_quiz_right($field, ''));
}

// The field screens store one answer a line; a date line keeps its format.
function test_form_quiz_the_correct_answer_box_keeps_its_lines()
{
	pg_assert_same("Red\nBlue", pg_cf_quiz_answer_for_input(" Red \r\n\r\nBlue\r\n", 'check box'));
	pg_assert_same('', pg_cf_quiz_answer_for_input(" \r\n", 'text box'));
	pg_assert_same('0', pg_cf_quiz_answer_for_input('0', 'text box'));
	pg_assert_same("2006-01-04\n2006-01-05", pg_cf_quiz_answer_for_input("2006-01-04\n2006-01-05", 'date'));

	$shown = pg_cf_quiz_answer_for_output("2006-01-04\n2006-01-05", 'date');
	pg_assert_same("2006-01-04\n2006-01-05", pg_cf_quiz_answer_for_input($shown, 'date'), 'shown the site\'s way and read back');
	pg_assert_same("a & b\n<c>", pg_cf_quiz_answer_for_output("a & b\n<c>", 'text box'), 'escaped by the screen, once');

	$form = _test_quiz_source('includes/forms/field_form.php');
	pg_assert_contains('<textarea name="quiz_answer" id="quiz_answer"', $form);
	pg_assert_contains('id="quiz_answer_help"', $form);
	pg_assert_contains('<textarea class="form-control form-control-sm mt-1 sd-cf-answer"', _test_quiz_source('assets/js/style_designer.src.js'));

	foreach (array('add_field.php', 'edit_field.php') as $screen) {
		pg_assert_contains("pg_cf_quiz_answer_for_input(\$_POST['quiz_answer'] ?? '', \$_POST['type'])", _test_quiz_source($screen), $screen);
	}

	pg_assert_contains('quiz_answer, multiple, ', _test_quiz_source('includes/fn/custom_form.php'), 'a stored form is scored with the field\'s "multiple"');
}

// A cut answer would stand as another right one: one too long is refused.
function test_form_quiz_an_answer_too_long_for_its_column_is_refused()
{
	pg_assert_same(null, pg_cf_quiz_answer_error(str_repeat('ş', 255)), 'characters, not bytes');
	pg_assert_contains('256', pg_cf_quiz_answer_error(str_repeat('ş', 256)));

	foreach (array('add_field.php', 'edit_field.php') as $screen) {
		pg_assert_contains('pg_field_form_validate_quiz($liveform, $_POST);', _test_quiz_source($screen), $screen);
	}

	pg_assert_false(strpos(_test_quiz_source('includes/forms/field_form.php'), 'rows="3" maxlength="255"'), 'the browser would cut a pasted answer');
	pg_assert_false(strpos(_test_quiz_source('assets/js/style_designer.src.js'), 'sd-cf-answer" rows="3" maxlength'), 'nor the designer');
}

// A design's save cut the answer to 255 characters.
function test_form_quiz_a_design_save_never_cuts_an_answer()
{
	$long = str_repeat('Red ', 80);

	pg_assert_same(array('question' => 1, 'answer' => 'Red'), pg_cf_quiz_kept(true, 'Red', 'Blue'));
	pg_assert_same(array('question' => 1, 'answer' => 'Blue'), pg_cf_quiz_kept(true, $long, 'Blue'), 'the stored answer stays');
	pg_assert_same(array('question' => 0, 'answer' => ''), pg_cf_quiz_kept(true, $long, ''), 'a new field has none and is not scored');

	pg_cf_quiz_refused();
	pg_assert_same(array('question' => 0, 'answer' => ''), pg_cf_quiz_save_values(array('name' => 'colours', 'label' => 'Colours', 'quiz_question' => true, 'quiz_answer' => $long), 0));
	pg_assert_same(array('Colours'), pg_cf_quiz_refused(), 'named to the person saving');
	pg_assert_same(array(), pg_cf_quiz_refused(), 'once');
	pg_assert_same(array('question' => 1, 'answer' => 'Red'), pg_cf_quiz_save_values(array('name' => 'c', 'quiz_question' => true, 'quiz_answer' => 'Red'), 0));
	pg_assert_same(array(), pg_cf_quiz_refused());

	pg_assert_contains('foreach (pg_cf_quiz_refused() as $label)', _test_quiz_source('includes/fn/form_widget_settle.php'));
}

// A quiz answered all wrong read as null, "no score", through the API.
function test_form_quiz_the_api_tells_a_score_of_zero()
{
	require_once(__DIR__ . '/../pinegrap/includes/api/resources/forms.php');

	$row = array('id' => 5, 'page_id' => 3, 'reference_code' => 'R', 'complete' => 1, 'contact_id' => 0,
		'quiz_score' => '0', 'quiz' => '1', 'submitted_timestamp' => 0, 'last_modified_timestamp' => 0);

	pg_assert_same(0, api_form_submission_present($row, array())['quiz_score']);
	pg_assert_same(null, api_form_submission_present(array('complete' => 0) + $row, array())['quiz_score'], 'saved for later: not scored yet');
	pg_assert_same(null, api_form_submission_present(array('quiz' => null) + $row, array())['quiz_score'], 'no quiz');
	pg_assert_same(80, api_form_submission_present(array('quiz' => '0', 'quiz_score' => '80') + $row, array())['quiz_score'], 'a score kept after the quiz went off');

	$api = _test_quiz_source('includes/api/resources/forms.php');
	pg_assert_same(2, substr_count($api, "\" . api_form_submission_quiz_sql() . \" AS quiz,"), 'both selects read it');
}

// A completed record added in the panel or imported kept the score 0.
function test_form_quiz_a_record_added_in_the_panel_is_scored()
{
	$source = _test_quiz_source('includes/fn/submitted_form_writes.php');
	$create = substr($source, (int) strpos($source, 'function pg_submitted_form_create('));
	$create = substr($create, 0, (int) strpos($create, "\n}\n"));
	$score = strpos($create, 'pg_cf_quiz_rescore($form_id);');

	pg_assert_true($score !== false, 'the writer scores the record');
	pg_assert_true($score > strpos($create, 'pg_signature_store_pending('), 'after every answer is stored');

	$completed = substr($create, (int) strpos($create, "if (\$complete) {\n"));
	$completed = substr($completed, 0, (int) strpos($completed, "\n    }\n"));
	pg_assert_contains('pg_cf_quiz_rescore($form_id);', $completed, 'a completed record only, whether or not e-mails go out');
}

function test_form_quiz_an_imported_record_is_scored()
{
	$import = _test_quiz_source('import_submitted_forms.php');
	$loop = strpos($import, 'while ($entry = pg_list_run_next($run)) {');
	$score = strpos($import, "if (\$is_quiz && (\$complete === '1')) {\n                    pg_cf_quiz_rescore(\$submitted_form_id);");

	pg_assert_true($score !== false, 'a row imported complete is scored, an incomplete one is not');
	pg_assert_true($score > strpos($import, 'INSERT INTO form_data'), 'after the row\'s answers are stored');
	pg_assert_true($score < strpos($import, "pg_list_run_note(\$run, array('+', 'imported'));\n            }"), 'inside the row loop');

	$asked = strpos($import, '$is_quiz = ');
	pg_assert_true(($asked !== false) && ($asked < $loop), 'a form that is no quiz costs one query a file, not one a row');
}

// One rule for the result shown, what the form gives and a course lesson.
function test_form_quiz_passed_reads_the_score_against_the_percentage()
{
	pg_assert_true(pg_cf_quiz_passed(null, 0), 'no quiz, or one without a pass percentage');
	pg_assert_true(pg_cf_quiz_passed(0, 0), 'no pass percentage: any score');
	pg_assert_false(pg_cf_quiz_passed(null, 70), 'no score');
	pg_assert_false(pg_cf_quiz_passed(69, 70), 'below');
	pg_assert_true(pg_cf_quiz_passed('70', '70'), 'at it, as the columns are read');
	pg_assert_true(pg_cf_quiz_passed(100, 70), 'above');
	pg_assert_true(pg_cf_quiz_passed(pg_cf_quiz_score(array(_test_quiz_field(1, '')), array('1' => 'x')), 100), 'no question with a correct answer: everybody passes');

	pg_assert_contains('pg_cf_quiz_passed(', _test_quiz_source('course_action.php'), 'a lesson reads the same rule');
	pg_assert_false(strpos(_test_quiz_source('custom_form.php'), '$quiz_score < '), 'no second comparison');
}

// The score was compared only before the confirmation, after everything the
// form gives had been given.
function test_form_quiz_what_the_form_gives_waits_for_the_result()
{
	$form = _test_quiz_source('custom_form.php');
	$start = strpos($form, "if (!\$quiz_passed) {\n        \$membership = 0;");
	pg_assert_true($start !== false, 'a submission that did not pass is given nothing');
	$block = substr($form, $start, (int) strpos(substr($form, $start), "\n    }\n"));

	foreach (array('$membership = 0;', '$private = 0;', '$contact_group_id = 0;', '$offer_id = 0;') as $line) {
		pg_assert_contains($line, $block);
	}

	pg_assert_true($start > strpos($form, '$quiz_passed = pg_cf_quiz_passed('), 'after the result is known');
	pg_assert_true($start > strpos($form, 'pg_form_sent_once_remember($url, \'\', true);'), 'a form saved for later ends before it');

	foreach (array('pg_form_gives(') as $gives) {
		pg_assert_true(strpos($form, $gives) > $start, $gives . ' comes after it');
	}

	$part = _test_quiz_source('includes/fn/form_gives.php');

	foreach (array('INSERT INTO key_codes', 'INSERT INTO aclfolder', 'SET user_home', '"member_id = \'"', 'pg_fs_hold_group(', 'INSERT INTO contacts_contact_groups_xref') as $gives) {
		pg_assert_contains($gives, $part);
	}

	pg_assert_contains("'offer'                                 => \$offer,", $form, 'the e-mails still go, without a key code');
}

// Failing a quiz makes the visitor a contact; the offer for new contacts
// would then never reach them at the submission that passes.
function test_form_quiz_a_contact_a_failed_try_made_is_not_known_yet()
{
	$tries = array(array('page_id' => '5', 'quiz_score' => '40'));

	pg_assert_true(pg_cf_quiz_only_failed($tries, 70));
	pg_assert_false(pg_cf_quiz_only_failed(array(), 70), 'a contact the form did not make');
	pg_assert_false(pg_cf_quiz_only_failed(array(array('quiz_score' => '80')), 70), 'made by the submission that passed');
	pg_assert_false(pg_cf_quiz_only_failed($tries, 0), 'no pass percentage: as ever');
}

function test_form_quiz_settings_say_when_no_question_has_a_correct_answer()
{
	pg_assert_true(pg_cf_quiz_has_question(array(_test_quiz_field(1, ''), _test_quiz_field(2, 'Paris'))));
	pg_assert_true(pg_cf_quiz_has_question(array(_test_quiz_field(1, '', 'check box'))), 'right when left empty');
	pg_assert_false(pg_cf_quiz_has_question(array(_test_quiz_field(1, ''), array('quiz_question' => '0') + _test_quiz_field(2, 'x'))));
	pg_assert_false(pg_cf_quiz_has_question(array()));
	pg_assert_contains('No question of this form has a correct answer yet', _test_quiz_source('includes/forms/page_form.php'));
}

// The office hears of a quiz that was not passed too: the bell's row stands
// before the notice that ends the request.
function test_form_quiz_not_passed_reaches_the_bell()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php');
	$bell = strpos($source, "'action'=>'form_submited'");
	$refused = strpos($source, 'however you did not pass the quiz');

	pg_assert_true(($bell !== false) && ($refused !== false) && ($bell < $refused), 'the bell first');
	pg_assert_same(1, substr_count($source, "'action'=>'form_submited'"), 'and once');
}
