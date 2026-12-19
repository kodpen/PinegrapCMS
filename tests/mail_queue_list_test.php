<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the queue helpers (includes/fn/mail_queue_list.php): the text
 * message kinds' labels, a long text wrapping in an inner block, the delete
 * question by status, and the queues listed on Communication › Sends.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_queue_list.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $mail_queue_list_test_name => $mail_queue_list_test_value) {
	if (!defined($mail_queue_list_test_name)) {
		define($mail_queue_list_test_name, $mail_queue_list_test_value);
	}
}

// Every kind the SMS layer queues has a label on the screen: a back-in-stock
// text is not shown under its raw key, and the cash-on-delivery code shares
// the otp kind with the sign-in code, so that label names neither alone.
function test_sms_queue_list_kinds_cover_the_layer()
{
	pg_assert_same(array(), array_values(array_diff(array_keys(pg_sms_kinds()), array_keys(pg_sms_queue_list_kinds()))), 'a label for every kind');

	$kinds = pg_sms_queue_list_kinds();
	pg_assert_same(lang('One-time code'), $kinds['otp']);
	pg_assert_same(lang('Back in stock'), $kinds['stock']);
}

// A long text wraps in an inner block, never on the cell itself.
function test_mail_queue_list_wrap()
{
	pg_assert_same('<div class="text-break" style="white-space:normal;min-width:12rem;max-width:28rem;">x</div>', pg_mail_queue_list_wrap('x'));
}

// Both queues are listed in Communication › Sends on the list table driver:
// the screen prints the first rows, the next come from list_table_rows, so a
// message past the 100th can be found, retried and deleted.
function test_mail_queue_screen_on_the_driver()
{
	// The queues are listed in Communication › Sends; mail_queue.php leads
	// there with its tab as the channel.
	$door = (string) file_get_contents(PG_FUNCTIONS_DIR . '/mail_queue.php');
	pg_assert_contains('pg_messages_sends_queue_door($_GET)', $door, 'the old address is a door');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/messages_sends.php');
	pg_assert_contains('pg_list_table_html($sends_source', $source);
	pg_assert_contains("pg_list_table_search_box('messages_sends')", $source);
	pg_assert_false(strpos($source, 'LIMIT 100') !== false, 'no fixed 100-row window');
	pg_assert_contains("is_string(\$_POST['sends_action'])", $source, 'a non-string action is empty');
	pg_assert_contains('pg_mail_queue_run(1, 20, $id)', pg_test_function_source('pg_mail_queue_retry'), 'a retry while the queue is inactive sends the message');

	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	pg_assert_false(strpos($actions, "'mail_queue_list_rows'") !== false, 'the old paged action is gone');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
	pg_assert_same('pg_messages_sends_list_source', pg_list_table_definition('messages_sends')['source']);
	pg_assert_same(null, pg_list_table_definition('mail_queue'), 'the old e-mail queue list is gone');
	pg_assert_same(null, pg_list_table_definition('mail_queue_sms'), 'and the old SMS queue list');
}

function test_mail_queue_list_delete_question_unknown_outcome()
{
	// A text whose outcome is unknown may already be on the phone: its
	// delete question must not promise that it will not be sent.
	$unknown = pg_mail_queue_list_delete_question('uncertain');
	pg_assert_true($unknown !== lang('The message will be deleted from the queue and not sent.'), 'an unknown outcome is not called unsent');
	pg_assert_contains(lang('It may already have reached the recipient.'), $unknown);
	pg_assert_same(lang('The message will be deleted from the queue and not sent.'), pg_mail_queue_list_delete_question('failed'));
	pg_assert_same(lang('The message will be deleted from the queue.'), pg_mail_queue_list_delete_question('sent'));

	// The Sends screen asks the same question with the row's own state.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php');
	$sms = pg_messages_sends_delete_question(array('sid' => pg_messages_sends_sid(9, 2), 'row_kind' => 'message', 'state' => 'uncertain'));
	pg_assert_same($unknown, $sms, 'the Sends screen keeps the unknown outcome');
}
