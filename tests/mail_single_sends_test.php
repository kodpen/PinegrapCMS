<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for single e-mails a request sends on its own: they are handed to the
 * mail queue with their source, so nobody waits on the mail server and a
 * refused one is tried again, and none goes out without a subject.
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
 * The email() call that holds $mark in a product file, '' when there is none.
 */
function mail_single_sends_call($file, $mark)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$at = strpos($source, $mark);

	if ($at === false) {
		return '';
	}

	$start = strrpos(substr($source, 0, $at), 'email(array(');
	$end = strpos($source, ');', $at);

	return ($start === false) ? '' : substr($source, $start, $end - $start);
}

function test_mail_single_sends_cancellation_goes_through_the_queue()
{
	$call = mail_single_sends_call('includes/fn/ecommerce.php', "'to_name'            => \$customer");

	pg_assert_same(1, preg_match("/'source'\s*=> 'order:' \. \\\$order_id/", $call), 'its source');
	pg_assert_same(1, preg_match("/'queue'\s*=> true/", $call), 'queued');
}

function test_mail_single_sends_chat_notice_goes_through_the_queue()
{
	$call = mail_single_sends_call('chat.php', "'subject' => pg_log_lang(array('string' => 'New site chat message'))");

	pg_assert_contains("'source' => 'system'", $call, 'its source');
	pg_assert_contains("'queue' => true", $call, 'queued');
}

// The sender's copy and the staff's, sent after a record is added or edited
// in the panel.
function test_mail_single_sends_form_notifications_have_a_subject()
{
	$source = pg_test_function_source('pg_send_custom_form_notifications');

	pg_assert_same(2, substr_count($source, "'subject' => pg_cf_form_mail_subject("), 'both e-mails');
	pg_assert_contains('custom_form_pages.form_name', $source, 'the form\'s name is read');
	pg_assert_same(2, substr_count($source, "'source' => 'form:' . (int) \$form_id"), 'their source');
}
