<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A text somebody else reads is written in the reader's language, not in the
 * language of the request that sends it: pg_site_lang() for people outside
 * the panel, pg_order_mail_lang() for an order's customer, pg_staff_lang()
 * for staff.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Whether $inside stands after $around in a function's source.
 *
 * @param string $function
 * @param string $around
 * @param string $inside
 * @param string $message
 * @return void
 */
function reader_language_test_inside($function, $around, $inside, $message)
{
	$source = pg_test_function_source($function);
	$start = strpos($source, $around);
	$at = strpos($source, $inside);

	pg_assert_true(($start !== false) && ($at !== false) && ($start < $at), $message);
}

// The site's language is held whatever the request speaks, and given back.
function test_reader_language_site_lang()
{
	$site = pg_tr_source_language();
	$other = ($site === 'tr') ? 'en' : 'tr';

	$seen = pg_tr_hold_language($other, function () {
		return array(
			'other' => pg_site_lang('pg_tr_language'),
			'own'   => pg_site_lang('pg_tr_language', true),
			'after' => pg_tr_language(),
		);
	});

	pg_assert_same($site, $seen['other'], 'somebody else\'s request');
	pg_assert_same($other, $seen['own'], 'the reader\'s own request on a translated page');
	pg_assert_same($other, $seen['after'], 'the request gets its language back');
	pg_assert_same($site, pg_site_lang('pg_tr_language', true), 'staff and the job have no language of the reader');
}

// The comment e-mails: the subject's record data, the comment's block, the page.
function test_reader_language_comment_mails()
{
	foreach (array('send_comment_email_to_custom_form_submitter', 'send_comment_email_to_watchers') as $function) {
		reader_language_test_inside($function, '= pg_site_lang(function () use ($page_id, $item_id,', 'pg_comment_mail_subject_filled(', $function . ': the subject');
		reader_language_test_inside($function, '$extra_system_content = pg_site_lang(', "lang('Added by')", $function . ': the comment');
		reader_language_test_inside($function, '$body = pg_staff_lang(', ' = get_page_content(', $function . ': the page');
	}
}

// A low score's task and channel line are read by staff; the request is the
// customer's answer.
function test_reader_language_survey_follow_up()
{
	reader_language_test_inside('pg_feedback_followup_start', '$input = pg_staff_lang(', 'pg_feedback_followup_input(', 'the task');
	reader_language_test_inside('pg_feedback_followup_start', "(int) \$channel['id'], pg_staff_lang(", 'pg_feedback_followup_line(', 'the channel\'s line');
}

// A survey's message is sent by the job; its fixed words follow the question.
function test_reader_language_survey_message()
{
	reader_language_test_inside('pg_feedback_message_send', 'pg_site_lang(', '_pg_feedback_message_send(', 'the site\'s language');
}

// The operator's bell line of a chat a visitor starts on a translated page.
function test_reader_language_chat_bell()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php');

	pg_assert_contains("'title' => pg_log_lang(array('string' => 'New site chat message'))", $source, 'the software language');
}

// The answer to a product question goes to the asker, who made no request.
function test_reader_language_product_answer()
{
	reader_language_test_inside('pg_product_question_answer_mail', '$text = pg_site_lang(', 'pg_product_question_answer_mail_text(', 'the site\'s language');
}

// "Your turn" is sent by the desk; only taking a number is the person's own.
function test_reader_language_queue_notice()
{
	reader_language_test_inside('pg_waiting_notify', '$text = pg_site_lang(', 'pg_waiting_notice_text(', 'the site\'s language');
	pg_assert_contains("}, \$kind === 'taken');", pg_test_function_source('pg_waiting_notify'), 'a number taken on a translated page');
}

// Store credit: the profile's fields in the site's language, the refund of a
// cancelled order in the language it was placed in.
function test_reader_language_store_credit()
{
	reader_language_test_inside('pg_credit_mail_content', '$values = pg_site_lang(', 'pg_credit_kinds()', 'the source\'s name');
	reader_language_test_inside('pg_credit_mail_content', '$values = pg_site_lang(', 'get_absolute_time(', 'the last day');
	reader_language_test_inside('pg_credit_refund_cancel_mail', '$mail = pg_order_mail_lang($order,', "'Your refund for order #{var:1}'", 'the subject');
	reader_language_test_inside('pg_credit_refund_cancel_mail', '$mail = pg_order_mail_lang($order,', 'pg_credit_refund_cancel_mail_body(', 'the body');

	$site = pg_tr_source_language();
	$other = ($site === 'tr') ? 'en' : 'tr';

	foreach (array(null, '', 'x', json_encode(array('types' => array())), json_encode(array('types' => array(), 'pg_lang' => 'xx'))) as $kept) {
		pg_assert_same($site, pg_tr_hold_language($other, function () use ($kept) {
			return pg_order_mail_lang(array('legal_acceptance' => $kept), 'pg_tr_language');
		}), 'an order that names no language the site serves');
	}

	pg_assert_same($site, pg_order_mail_lang(array(), 'pg_tr_language'), 'a row without the column');
}

// A volunteer's e-mail is built by the sender's request; no caller hands over
// a text worded before the reader's language is held.
function test_reader_language_volunteer_mails()
{
	$source = pg_test_function_source('_pg_volunteer_mail');

	pg_assert_contains("(\$reader === 'staff') ? pg_staff_lang(\$build) : pg_site_lang(\$build, \$reader === 'own')", $source, 'each reader\'s language');

	$calls = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_*.php') as $file) {
		preg_match_all('/^\s+_pg_volunteer_mail\(.*$/m', pg_test_read_source($file), $found);

		foreach ($found[0] as $line) {
			pg_assert_contains(', function () use (', $line, basename($file));
			$calls++;
		}
	}

	pg_assert_same(9, $calls, 'every call is read');
	pg_assert_contains("}, 'staff');", pg_test_function_source('_pg_volunteer_self_move'), 'the coordinators read the software language');
	pg_assert_contains("}, 'staff');", pg_test_function_source('pg_volunteer_document_notices_run'), 'of a document too');
	reader_language_test_inside('pg_volunteer_send', 'pg_site_lang(', '_pg_volunteer_send(', 'calls and reminders');
	reader_language_test_inside('pg_volunteer_move', '$message = pg_site_lang(', "'welcome'", 'the welcome');
}

// An application programme's links go to people outside the panel; a member
// of staff presses Send, and reads what stopped a link in the panel's language.
function test_reader_language_application_links()
{
	$juror = 'pg_application_juror_send';
	reader_language_test_inside($juror, '= pg_site_lang(function () use (', "'Hello {var:1},'", 'the juror\'s body');
	reader_language_test_inside($juror, '= pg_site_lang(function () use (', "'{var:1}: your link to review applications'", 'the juror\'s subject');

	$fix = 'pg_application_fix_send';
	reader_language_test_inside($fix, "lang('The correction link could not be made.')", '= pg_site_lang(function () use (', 'the refusals stay in the panel\'s language');
	reader_language_test_inside($fix, '= pg_site_lang(function () use (', 'get_absolute_time(', 'the last day');
	// And on the site's clock, not on that of the member of staff who sends it.
	reader_language_test_inside($fix, 'get_absolute_time(', "'timezone_type' => 'site'", 'the last hour on the site\'s clock');
	reader_language_test_inside($fix, '= pg_site_lang(function () use (', "'{var:1}: please correct your application'", 'the correction\'s subject');
	reader_language_test_inside($fix, '= pg_site_lang(function () use (', 'does not meet the programme', 'the correction\'s body');

	foreach (array($juror, $fix) as $function) {
		reader_language_test_inside($function, "\n    });", 'email(array(', $function . ': the language is let go before the mail is sent');
	}
}

// The reminder is one text for two readers.
function test_reader_language_application_reminder()
{
	$function = 'pg_application_reminders_run';

	reader_language_test_inside($function, '$build = function () use (', 'pg_application_reminder_subject(', 'the subject');
	reader_language_test_inside($function, '$build = function () use (', 'get_absolute_time(', 'the round\'s end');
	pg_assert_contains("((int) \$reviewer['user_id'] > 0) ? pg_staff_lang(\$build) : pg_site_lang(\$build)", pg_test_function_source($function), 'each reader\'s language');
	reader_language_test_inside($function, 'pg_site_lang($build)', 'email(array(', 'the language is let go before the mail is sent');
}

// "New Account": an account sent to the panel reads its language, a customer
// the site's.
function test_reader_language_new_account()
{
	$function = 'pg_user_new_account_mail';
	$source = pg_test_function_source($function);

	reader_language_test_inside($function, '$build = function () use (', "lang('Login')", 'the sign-in line');
	reader_language_test_inside($function, '$build = function () use (', "lang('New Account')", 'the subject');
	reader_language_test_inside($function, '$build = function () use (', 'pg_new_user_email_body(', 'the body');
	pg_assert_contains('$panel ? pg_staff_lang($build) : pg_site_lang($build)', $source, 'each reader\'s language');
	reader_language_test_inside($function, 'pg_site_lang($build)', 'email(array(', 'the language is let go before the mail is sent');
}
