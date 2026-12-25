<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a form that takes one answer of each member
 * (includes/fn/form_one_answer.php): two devices at the same moment.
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
