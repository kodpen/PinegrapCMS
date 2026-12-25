<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt found in a customer's own support
 * requests (includes/fn/support_requests.php): a Reply box answer of
 * Unicode spaces only, the same answer sent twice by a double click, and
 * plain-box conversations crowding requests off My Account. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_requests.php');

function test_support_requests_hunt_reply_of_unicode_spaces_is_empty()
{
	// No-break space, ideographic space, zero-width space and BOM, around
	// line breaks: nothing a person wrote.
	$blank = "\u{00A0}\u{3000}\n\u{200B}\u{FEFF} \u{2007}";
	$check = pg_support_request_reply_check($blank);

	pg_assert_true($check['error'] !== '', 'an answer of Unicode spaces only is refused');
	pg_assert_same('', $check['text']);

	$check = pg_support_request_reply_check("\u{00A0} Thank you.\u{3000}\n");
	pg_assert_same('', $check['error']);
	pg_assert_same('Thank you.', $check['text'], 'the spaces around a real answer are cut');

	// Spaces inside the text stay as typed.
	$check = pg_support_request_reply_check("Order\u{00A0}12\n\nThanks");
	pg_assert_same("Order\u{00A0}12\n\nThanks", $check['text']);
}

function test_support_requests_hunt_double_submit_keeps_one_message_id()
{
	$now = 1700000100;
	$first = pg_support_request_reply_message_id(9, 'It came broken.', $now, 'shop.test');

	pg_assert_true((bool) preg_match('/^pg-request-9-[0-9a-f]{16}@shop\.test$/', $first), $first);
	pg_assert_same($first, pg_support_request_reply_message_id(9, 'It came broken.', $now + 2, 'shop.test'),
		'a second click with the same answer is the same mail, which the intake takes as a duplicate');
	pg_assert_true($first !== pg_support_request_reply_message_id(9, 'It came broken!', $now, 'shop.test'), 'another answer');
	pg_assert_true($first !== pg_support_request_reply_message_id(10, 'It came broken.', $now, 'shop.test'), 'another request');
	pg_assert_true($first !== pg_support_request_reply_message_id(9, 'It came broken.', $now + 3600, 'shop.test'),
		'the same words written again later are a new answer');
}

function test_support_requests_hunt_duplicate_counts_as_taken_in()
{
	pg_assert_true(pg_support_request_reply_taken(array('status' => 'stored')));
	pg_assert_true(pg_support_request_reply_taken(array('status' => 'duplicate', 'item_id' => 5)), 'the first click already took it in');
	pg_assert_false(pg_support_request_reply_taken(array('status' => 'held')));
	pg_assert_false(pg_support_request_reply_taken(array('status' => 'refused', 'reason' => 'error')));
	pg_assert_false(pg_support_request_reply_taken(null));
}

function test_support_requests_hunt_account_where_leaves_plain_boxes_out()
{
	pg_assert_same("c.user_id = '5' AND b.transport NOT IN ('whatsapp', 'sms') AND c.box_id NOT IN ('3', '8')",
		pg_support_request_account_where('5', array(3, '8', 0, -1)), 'plain boxes cannot fill the rows read');
	pg_assert_same("c.user_id = '5' AND b.transport NOT IN ('whatsapp', 'sms')", pg_support_request_account_where(5, array()));
	pg_assert_same("c.user_id = '5' AND b.transport NOT IN ('whatsapp', 'sms')", pg_support_request_account_where(5));
}

function test_support_requests_hunt_wiring()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/support_requests.php');

	pg_assert_true(strpos($source, 'pg_support_request_account_where($user_id, ws_mail_plain_box_ids(), $proven)') !== false, 'the account read passes the plain boxes');
	pg_assert_true(strpos($source, 'pg_support_request_reply_message_id((int) $conversation[\'id\'], (string) $text, time(), $host)') !== false, 'the reply uses the stable Message-ID');
	pg_assert_true(strpos($source, 'pg_support_request_reply_taken($result)') !== false, 'a duplicate is no failure');
}
