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
