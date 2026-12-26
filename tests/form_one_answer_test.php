<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a form that takes one answer of each member
 * (includes/fn/form_one_answer.php): two devices at the same moment, and a
 * draft completed after the form was switched off or an answer was sent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_one_answer.php');

function test_form_one_answer_lock_is_one_members_on_one_form()
{
	$name = pg_form_one_answer_lock_name('site', 7, 3);
	pg_assert_same($name, pg_form_one_answer_lock_name('site', '7', '3'), 'the same member on the same form waits');
	pg_assert_true($name !== pg_form_one_answer_lock_name('site', 7, 4), 'another member does not');
	pg_assert_true($name !== pg_form_one_answer_lock_name('site', 8, 3), 'nor another form');
	pg_assert_true($name !== pg_form_one_answer_lock_name('other', 7, 3), 'nor another site of the same database server');
	pg_assert_true(strlen(pg_form_one_answer_lock_name(str_repeat('x', 200), 7, 3)) <= 64, 'a name the server takes');
}

function test_form_one_answer_only_where_the_form_asks_for_it()
{
	pg_assert_true(pg_form_one_answer_asked(array('return_type' => 'message', 'return_message' => '<p>Sent.</p>')));
	pg_assert_true(pg_form_one_answer_asked(array('return_type' => 'page', 'return_page_id' => '12')));
	pg_assert_false(pg_form_one_answer_asked(array('return_type' => 'message', 'return_message' => '<p></p>')), 'a message without a text is the form');
	pg_assert_false(pg_form_one_answer_asked(array('return_type' => 'custom_form')));
	pg_assert_false(pg_form_one_answer_asked(null));
}

// Counted before the wait, both requests would read no answer.
function test_form_one_answer_the_post_waits_before_it_counts()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php');
	$hold = strpos($source, 'pg_form_one_answer_hold(');
	$count = strpos($source, 'pg_cf_answered_screen(');
	pg_assert_true($hold !== false && $count !== false && $hold < $count, 'the lock is asked before the answers are counted');
	pg_assert_true($count < strpos($source, 'INSERT INTO forms ('), 'and the answer is stored after both');
}

function _form_draft_refused($form = array(), $sent_before = false, $others = 0)
{
	return pg_form_draft_refused($form + array('enabled' => '1', 'return_type' => 'message', 'return_message' => 'Sent.', 'return_page_id' => '0'), $sent_before, $others);
}

function test_form_draft_of_a_form_switched_off_is_not_sent()
{
	pg_assert_same('', _form_draft_refused());
	pg_assert_same('closed', _form_draft_refused(array('enabled' => '0')));
	pg_assert_same('closed', _form_draft_refused(array('enabled' => '0', 'return_type' => 'custom_form')), 'whatever the form shows afterwards');
	pg_assert_same('', _form_draft_refused(array('enabled' => '0'), true), 'a record sent before and taken back is no new answer');
	pg_assert_same('', pg_form_draft_refused(null, false, 0), 'a form that is gone refuses nothing');
}

function test_form_draft_is_no_second_answer()
{
	pg_assert_same('answered', _form_draft_refused(array(), false, 1));
	pg_assert_same('answered', _form_draft_refused(array(), true, 1), 'also one taken back while another was sent');
	pg_assert_same('', _form_draft_refused(array('return_type' => 'custom_form'), false, 3), 'a form that takes many answers takes this one');
}
