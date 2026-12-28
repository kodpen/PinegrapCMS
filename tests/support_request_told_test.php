<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a support request's page and My Account say while the
 * team's newest mail is one its customer has not been sent
 * (pg_support_request_told() in includes/fn/support_requests.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/support_requests.php';

function support_request_told_test_item($state, $at, $to = 'ana@example.test', $user_id = 75)
{
	return array('direction' => 'out', 'user_id' => $user_id, 'to_list' => $to, 'cc_list' => '', 'send_state' => $state, 'sent_at' => 0, 'created_at' => $at);
}

function support_request_told_test($items, $status = 'waiting', $in = 200, $out = 300)
{
	return pg_support_request_told(array('status' => $status, 'last_in_at' => $in, 'last_out_at' => $out), $items, array('ana@example.test'));
}

function test_an_answer_waiting_for_its_time_leaves_the_request_open()
{
	pg_assert_same(array('status' => 'open', 'last_out_at' => 0), support_request_told_test(array(support_request_told_test_item('later', 300))));
}

function test_a_mail_to_a_colleague_alone_leaves_the_last_answer_the_customer_saw()
{
	pg_assert_same(array('status' => 'open', 'last_out_at' => 100), support_request_told_test(array(
		support_request_told_test_item('sent', 100),
		support_request_told_test_item('sent', 300, 'ken@example.test'),
	)));
}

function test_an_answer_the_customer_saw_after_their_mail_still_waits_for_them()
{
	pg_assert_same(array('status' => 'waiting', 'last_out_at' => 250), support_request_told_test(array(
		support_request_told_test_item('sent', 250),
		support_request_told_test_item('later', 300),
	)));
}

function test_an_answer_sent_to_the_customer_is_told_as_it_is_stored()
{
	pg_assert_same(array('status' => 'waiting', 'last_out_at' => 300), support_request_told_test(array(support_request_told_test_item('sent', 300))));
	pg_assert_same(array('status' => 'waiting', 'last_out_at' => 300), support_request_told_test(array(support_request_told_test_item('queued', 300))));
}

function test_a_status_set_by_hand_and_a_closed_request_stay()
{
	pg_assert_same('waiting', support_request_told_test(array(), 'waiting', 200, 0)['status']);
	pg_assert_same('closed', support_request_told_test(array(support_request_told_test_item('later', 300)), 'closed')['status']);
}

function test_an_automatic_answer_a_draft_and_a_failed_mail_say_nothing()
{
	pg_assert_same(array('status' => 'waiting', 'last_out_at' => 300), support_request_told_test(array(
		support_request_told_test_item('sent', 210, 'ken@example.test', 0),
		support_request_told_test_item('draft', 220),
		support_request_told_test_item('failed', 230),
	)));
}
