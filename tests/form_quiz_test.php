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
	pg_assert_contains('pg_cf_quiz_score($fields, $quiz_values, $shown_when_hidden', $form, 'the form\'s own script scores through it');
}

// "Save for Later" is no answer yet: it was scored on what was filled so far
// and sent back with "you did not pass the quiz".
function test_form_quiz_saved_for_later_is_neither_scored_nor_failed()
{
	$form = _test_quiz_source('custom_form.php');

	pg_assert_same(2, substr_count($form, 'if (($quiz == 1) && $complete) {'), 'the score and the pass mark wait for the sent form');
	pg_assert_false(strpos($form, 'if ($quiz == 1) {'), 'no quiz step runs for a draft');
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
	pg_assert_same(true, pg_cf_quiz_right(_test_quiz_field(1, 'Paris', 'check box', $rules), array('Rome', 'Other: Paris')));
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

	pg_assert_contains('$shown_when_hidden, pg_cf_quiz_options($fields))', _test_quiz_source('custom_form.php'), 'the site\'s form');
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
