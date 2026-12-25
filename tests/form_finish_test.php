<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form saved for later and finished by its sender: who its sender is, that
 * it gives its contact part once, and what its stored answers write to the
 * contact (includes/fn/form_finish.php, includes/fn/form_gives.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');

function _form_finish_line($action, $complete)
{
	return array('action' => $action, 'after_json' => json_encode(array('complete' => (string) $complete)));
}

function test_form_finish_is_the_senders_own()
{
	pg_assert_true(pg_form_finish_by_sender(false, '7', '7'), 'the sender');
	pg_assert_false(pg_form_finish_by_sender(true, '7', '7'), 'staff, on a record of their own too');
	pg_assert_false(pg_form_finish_by_sender(false, '8', '7'), 'the record\'s form editor or another registered user');
	pg_assert_false(pg_form_finish_by_sender(false, '0', '0'), 'nobody signed in, saved by a guest');
}

function test_form_finish_gives_once()
{
	pg_assert_false(pg_form_finish_given(array(), false), 'a draft nobody finished');
	pg_assert_true(pg_form_finish_given(array(_form_finish_line('finished', 1), _form_finish_line('update', 0)), false), 'finished, taken back by staff');
	pg_assert_true(pg_form_finish_given(array(_form_finish_line('update', 0)), false), 'sent in one go, taken back by staff');
	pg_assert_false(pg_form_finish_given(array(_form_finish_line('update', 1), _form_finish_line('update', 0)), false), 'completed by staff, which gives nothing, and taken back');
	pg_assert_true(pg_form_finish_given(array(), true), 'taken back before the lines were kept: its bell row or member number');
	pg_assert_false(pg_form_finish_given(array(array('action' => 'update', 'after_json' => null)), false), 'a line that says no status');
}

function _form_finish_test_answers(array $answers, array $hidden = array(), $sms_dropped = false)
{
	$fields = array();
	$rows = array();
	$kinds = array(
		array('text box', 'first_name'), array('email address', 'email_address'), array('pick list', 'home_country'),
		array('check box', 'opt_in'), array('check box', 'title'), array('text box', 'department'), array('check box', 'opt_in_sms'), array('file upload', 'image'),
	);

	foreach ($kinds as $i => $kind) {
		$fields[] = array('id' => (string) ($i + 1), 'type' => $kind[0], 'multiple' => '0', 'contact_field' => $kind[1], 'office_use_only' => ($i === 5) ? '1' : '0');
	}

	foreach ($answers as $id => $values) {
		foreach ((array) $values as $value) {
			$rows[] = array('form_field_id' => (string) $id, 'data' => ($id === 8) ? '' : $value, 'file_id' => ($id === 8) ? $value : '0');
		}
	}

	return pg_form_finish_answers($fields, $rows, $hidden, array(3 => 2, 4 => 1, 5 => 2, 7 => 1), $sms_dropped, true);
}

function test_form_finish_reads_the_answers_as_they_stand()
{
	$out = _form_finish_test_answers(array(1 => 'Jörg', 2 => 'joerg@example.test', 3 => 'Germany', 4 => '1', 5 => array('a', 'b'), 6 => 'desk', 7 => '1', 8 => '12'));

	pg_assert_same(array('first_name' => 'Jörg', 'email_address' => 'joerg@example.test', 'home_country' => 'Germany', 'opt_in' => '1', 'opt_in_unasked' => '0', 'department' => 'desk', 'file_id' => '12', 'image' => ''), $out['columns']);
	pg_assert_same(array(true, true, '1'), array($out['opt_in_asked'], $out['sms_opt_in_asked'], $out['sms_opt_in']));
	pg_assert_same(array('joerg@example.test', 'Jörg', 'joerg@example.test'), array($out['email'], $out['first_name'], $out['email_guess']));
}

function test_form_finish_an_unticked_box_is_a_refusal_and_a_hidden_one_no_answer()
{
	$out = _form_finish_test_answers(array(4 => '', 5 => 'a', 7 => ''), array(), true);
	pg_assert_same(array('opt_in' => '', 'opt_in_unasked' => '0'), $out['columns'], 'one box of a group writes nothing, as in one go');
	pg_assert_true($out['opt_in_asked']);
	pg_assert_false($out['sms_opt_in_asked'], 'the SMS question is not asked without a number');

	$out = _form_finish_test_answers(array(1 => '', 4 => ''), array('1' => true, '4' => true));
	pg_assert_same(array(), $out['columns'], 'a question the rules hid clears no column');
	pg_assert_false($out['opt_in_asked']);
}

function test_form_finish_both_doors_call_one_function()
{
	$go = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php');
	$finish = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	pg_assert_contains('$gives = pg_form_gives(array(', $go);
	pg_assert_contains('$gives = pg_form_gives(array(', $finish);

	foreach (array('INSERT INTO contacts', 'INSERT INTO key_codes', 'INSERT INTO aclfolder') as $gift) {
		pg_assert_same(false, strpos($go . $finish . $screen, $gift), 'no copy of what a form gives: ' . $gift);
	}

	pg_assert_true(strpos($go, 'pg_form_saved_keep_connect(') < strpos($go, 'pg_form_gives('), 'a form saved for later ends before it');

	$given = strpos($screen, 'pg_form_finish($custom_form_page_id, $id, $finish)');
	pg_assert_true(($given !== false) && ($given > strpos($screen, 'if ($completed_now) {')), 'only the save that completed the record');
	pg_assert_true($given < strpos($screen, 'pg_submitted_form_completed_actions('), 'the contact is there before the e-mails');
	pg_assert_true(strpos($finish, "pg_audit('finished'") < strpos($finish, 'UPDATE forms SET submitted_timestamp'), 'nothing is given without its line');
}

function test_form_finish_asks_the_fee_only_of_the_sender_and_once()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$finish = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');
	$body = function ($name) use ($finish) {
		$at = strpos($finish, 'function ' . $name . '(');

		return substr($finish, $at, strpos($finish, "\n}\n", $at) - $at);
	};

	pg_assert_contains('pg_form_fee($settings,', $body('pg_form_finish_fee'), 'worked out by the function Submit uses');
	pg_assert_contains('$fee === null', $body('pg_form_finish_fee'), 'answers that owe nothing write no order');
	pg_assert_contains('pg_form_payment_open(', $body('pg_form_finish_pay'), 'the order Submit writes');
	pg_assert_contains("if (\$completed_now) {\n                    pg_form_finish_pay(", $screen, 'only the save that completed the record writes it');
	pg_assert_contains('pg_form_finish_pay_again(', $screen, 'a second press finds it');
	pg_assert_same(false, strpos($body('pg_form_finish_pay_again'), 'INSERT'), 'and writes none');
	pg_assert_contains('pg_typed_fee_write(', $body('pg_form_finish_staff_fee'), 'staff leave it unpaid, as a record they type in');
	pg_assert_contains("(int) \$record['order_id'] > 0", $body('pg_form_finish_staff_fee'), 'one order a record');
	pg_assert_contains("'fee_owed'     => (\$finish['fee'] !== null)", $body('pg_form_finish_send'), 'the e-mails wait for the payment');
	pg_assert_contains("pg_form_payment_open(", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_payment_step.php'));
}

function test_form_finish_an_amount_is_refused_in_the_words_of_submit()
{
	pg_assert_same(lang('The amount is below the minimum.'), pg_form_payment_amount_message('below_min'));
	pg_assert_same(lang('The amount is above the maximum.'), pg_form_payment_amount_message('above_max'));
	pg_assert_same(lang('Please enter an amount.'), pg_form_payment_amount_message('no_amount'));
}

function test_form_finish_every_door_keeps_the_status_change()
{
	foreach (array('edit_submitted_form.php' => 2, 'includes/fn/submitted_form_list_edit.php' => 2, 'includes/api/resources/forms.php' => 1, 'includes/workspace/changes.php' => 1) as $file => $count) {
		pg_assert_same($count, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'pg_form_status_keep('), $file);
	}
}

// A quiz begun on a phone and finished the next day: its sender reads the
// result, as one sent in one go does.
function test_form_finish_a_quiz_not_passed_says_so()
{
	$done = 'The form has been completed.';

	pg_assert_contains('Your score was 20%', pg_form_finish_message($done, array('quiz' => '1', 'quiz_pass_percentage' => '60', 'quiz_score' => '20')), 'not passed');
	pg_assert_same($done, pg_form_finish_message($done, array('quiz' => '1', 'quiz_pass_percentage' => '60', 'quiz_score' => '80')), 'passed');
	pg_assert_same($done, pg_form_finish_message($done, array('quiz' => '1', 'quiz_pass_percentage' => '0', 'quiz_score' => '0')), 'nothing to pass');
	pg_assert_same($done, pg_form_finish_message($done, array('quiz' => '0', 'quiz_pass_percentage' => '60', 'quiz_score' => '0')), 'no quiz');
	pg_assert_same($done, pg_form_finish_message($done, null), 'a record that is gone');
}
