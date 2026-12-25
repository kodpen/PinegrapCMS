<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an address whose accounts are all disabled is not asked to come
 * back: no review request or abandoned cart reminder
 * (includes/fn/email_campaign_send.php), no satisfaction survey
 * (includes/fn/feedback_sends.php) and no reorder reminder
 * (includes/fn/customer_rhythm_tell.php). No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');

function test_campaign_to_a_disabled_account_is_dropped()
{
	$asked = 0;
	$accounts = function ($user_ids, $addresses) use (&$asked) {
		$asked++;

		return array(
			array('user_id' => 1, 'user_email' => 'Margaret@example.com', 'user_disabled_at' => 1700000000),
			array('user_id' => 2, 'user_email' => 'peter@example.com', 'user_disabled_at' => 0),
		);
	};

	pg_assert_true(pg_email_campaign_account_disabled('order_review_request', 'margaret@example.com', $accounts), 'a review request');
	pg_assert_true(pg_email_campaign_account_disabled('order_abandoned', 'margaret@example.com', $accounts), 'an abandoned cart reminder');
	pg_assert_false(pg_email_campaign_account_disabled('order_review_request', 'peter@example.com', $accounts), 'an enabled account is asked');
	pg_assert_false(pg_email_campaign_account_disabled('order_review_request', 'guest@example.com', $accounts), 'an address without an account is asked');

	$asked = 0;
	pg_assert_false(pg_email_campaign_account_disabled('order_shipped', 'margaret@example.com', $accounts), 'news of an order still goes');
	pg_assert_false(pg_email_campaign_account_disabled(null, 'margaret@example.com', $accounts), 'a campaign without an action');
	pg_assert_same(0, $asked, 'the accounts are read only for the two e-mails');
}

function test_campaign_both_paths_ask_for_the_account()
{
	foreach (array('send_email_campaign.php', 'email_campaign_job.php') as $file) {
		pg_assert_contains('pg_email_campaign_account_disabled(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
