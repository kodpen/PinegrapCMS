<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where the bell's failed e-mail notice leads (pg_notification_display(),
 * includes/notifications.php): one message to that message in Communication ›
 * Sends however old it is, several to the failed ones of the longest period,
 * and what the screen says when nothing stands there any more
 * (pg_messages_sends_message(), pg_messages_sends_message_note(),
 * pg_messages_sends_none_failed_note(), includes/fn/messages_sends_message.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/messages_sends_message.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_sends_message.php');
}

// The filters the screen reads out of a notice's address.
function mail_failed_notice_filters($url)
{
	parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

	return pg_messages_sends_filters($query);
}

function test_mail_failed_notice_of_several_opens_the_failed_ones()
{
	$notices = pg_mail_given_up_notices(array(
		array('id' => 1, 'recipient' => 'a@example.com', 'reason' => 'x'),
		array('id' => 2, 'recipient' => 'b@example.com', 'reason' => 'x'),
	), 1);
	$url = pg_notification_display($notices[0])['url'];
	$filters = mail_failed_notice_filters($url);

	pg_assert_same('messages_sends.php?channel=email&state=failed&period=90', $url);
	pg_assert_same(array('channel' => 'email', 'source' => '', 'state' => 'failed', 'period' => '90'), $filters);
	pg_assert_same($url, pg_messages_sends_url($filters), 'the address the screen builds itself');
	pg_assert_same((string) max(array_keys(pg_messages_sends_periods())), $filters['period'], 'the longest period');
}

function test_mail_failed_notice_of_one_opens_that_message()
{
	// The subject is read through the queue's table; the address is not.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/notifications.php');
	pg_assert_true(strpos($source, "'messages_sends.php?message=' . \$outbox_id") !== false);
	pg_assert_false(strpos($source, "'mail_queue.php'"), 'no notice opens the bare queue');

	$filters = mail_failed_notice_filters('messages_sends.php?message=101');
	pg_assert_same('101', $filters['message']);
	pg_assert_same('messages_sends.php?message=101', pg_messages_sends_url($filters), 'kept by Retry and by the next batch');
}

function test_mail_failed_notice_message_is_read_by_its_id_alone()
{
	$user = array('id' => 1, 'role' => 1);
	$filters = pg_messages_sends_filters(array('message' => '101', 'state' => 'queued', 'period' => '1'));
	$mail = pg_messages_sends_branch_sql('mail', $filters, $user, 1700000000, array(), true);

	pg_assert_contains('WHERE mail_outbox.id = ?', $mail['sql'], 'no period, no state');
	pg_assert_same(array(101), $mail['params']);

	foreach (array('sms', 'whatsapp', 'email_campaign', 'sms_campaign', 'automatic', 'automatic_delayed') as $branch) {
		pg_assert_same(null, pg_messages_sends_branch_sql($branch, $filters, $user, 1700000000, array(), true), $branch . ' is left out');
	}

	pg_assert_same(null, pg_messages_sends_branch_sql('mail', $filters, array('id' => 5, 'role' => 3), 1700000000, array(), true), 'the queue stays closed to a campaign maker');

	foreach (array('0', '-1', '1x', '', "1' OR 1", array('1'), '99999999999') as $bad) {
		pg_assert_false(isset(pg_messages_sends_filters(array('message' => $bad))['message']), var_export($bad, true));
	}
}

function test_mail_failed_notice_screen_says_what_became_of_it()
{
	$failed = pg_messages_sends_message_note('failed');
	$sent = pg_messages_sends_message_note('sent');
	$waits = pg_messages_sends_message_note('queued');
	$gone = pg_messages_sends_message_note('');

	pg_assert_same(4, count(array_unique(array($failed, $sent, $waits, $gone))), 'each its own words');

	foreach (array($failed, $sent, $waits, pg_messages_sends_message_note('suppressed')) as $note) {
		pg_assert_contains('state=failed&amp;period=90', $note, 'the way to the other failed ones');
	}

	pg_assert_false(strpos($gone, 'href'), 'the failed ones stand under it already');
}

function test_mail_failed_notice_empty_list_says_why()
{
	$filters = array('channel' => 'email', 'source' => '', 'state' => 'failed', 'period' => '90');

	pg_assert_true(pg_messages_sends_none_failed_note($filters, 0) !== '');
	pg_assert_same('', pg_messages_sends_none_failed_note($filters, 1), 'a list with rows speaks for itself');
	pg_assert_same('', pg_messages_sends_none_failed_note(array('period' => '7') + $filters, 0), 'older ones may stand in a longer period');
	pg_assert_same('', pg_messages_sends_none_failed_note(array('source' => 'order') + $filters, 0));
	pg_assert_same('', pg_messages_sends_none_failed_note(array('channel' => 'sms') + $filters, 0));
}
