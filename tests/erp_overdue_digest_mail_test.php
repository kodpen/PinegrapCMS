<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the overdue digest and the customers' reminder as e-mails
 * (includes/erp/notify.php): both go through the mail queue, and a digest no
 * channel carried leaves its documents unannounced, so the next run lists
 * them again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');

// The e-mail is the only channel and the mail server refused it: nobody was
// told.
function test_erp_overdue_digest_undelivered_when_only_the_mail_failed()
{
	pg_assert_true(erp_overdue_digest_undelivered(false, false, false, array('a@example.test')));
}

// The bell or the devices carried it, the mail went, or there was no mail to
// send: announced.
function test_erp_overdue_digest_delivered()
{
	$to = array('a@example.test');

	pg_assert_false(erp_overdue_digest_undelivered(true, false, false, $to), 'the bell told it');
	pg_assert_false(erp_overdue_digest_undelivered(false, true, false, $to), 'the devices told it');
	pg_assert_false(erp_overdue_digest_undelivered(false, false, true, $to), 'the mail went');
	pg_assert_false(erp_overdue_digest_undelivered(false, false, null, array()), 'only the customers are written to');
	pg_assert_false(erp_overdue_digest_undelivered(false, false, false, array()), 'no address: trying again changes nothing');
}

// The run asks before it stamps the documents.
function test_erp_overdue_send_asks_before_the_stamps()
{
	$source = pg_test_function_source('erp_overdue_send');
	$ask = strpos($source, 'erp_overdue_digest_undelivered(');
	$stamp = strpos($source, 'SET overdue_notified_at');

	pg_assert_true(($ask !== false) && ($stamp !== false) && ($ask < $stamp), 'asked before the stamps');
}

// A mail server away for a minute: the queue tries again.
function test_erp_overdue_mails_go_through_the_queue()
{
	pg_assert_contains("'queue'", pg_test_function_source('erp_overdue_send'), 'the digest');
	pg_assert_contains("'queue'", pg_test_function_source('erp_overdue_notify_customers'), 'the customer\'s reminder');
}
