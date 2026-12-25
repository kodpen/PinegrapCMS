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

function test_mail_single_sends_store_notices_go_through_the_queue()
{
	$card = mail_single_sends_call('includes/fn/order_completion.php', "'subject' => pg_log_lang(array('string' => 'Gift card error'))");
	pg_assert_contains("'source' => 'order:' . (int) \$order_id", $card, 'gift card: its source');
	pg_assert_contains("'queue' => true", $card, 'gift card: queued');

	$profile = mail_single_sends_call('includes/fn/legacy_recurring_profile.php', "'subject' => pg_log_lang(array('string' => 'Recurring profile error'))");
	pg_assert_contains("'source' => 'order:'", $profile, 'recurring profile: its source');
	pg_assert_contains("'queue' => true", $profile, 'recurring profile: queued');
}

// A form sent with an order, and a product's e-mailed page without a title.
function test_mail_single_sends_order_mails_have_a_subject()
{
	$form = pg_test_function_source('pg_order_complete_line_form_create');

	pg_assert_same(2, substr_count($form, "'subject' => pg_cf_form_mail_subject("), 'both e-mails of the form');
	pg_assert_contains('custom_form_pages.form_name', $form, 'the form\'s name is read');
	pg_assert_contains("lang('Product Information')", pg_test_function_source('pg_order_complete_line_email_page'), 'the product\'s page');
}
