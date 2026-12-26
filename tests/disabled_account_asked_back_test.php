<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an address whose accounts are all disabled is not asked to come
 * back: no review request, abandoned cart or store credit reminder
 * (includes/fn/email_campaign_send.php), no satisfaction survey
 * (includes/fn/feedback_sends.php), no reorder reminder
 * (includes/fn/customer_rhythm_tell.php) and no run of a flow about customers
 * who stopped ordering (includes/workspace/flow_no_order.php). No database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_sends.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_rhythm_tell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_no_order.php');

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
	pg_assert_true(pg_email_campaign_account_disabled('credit_expiring', 'margaret@example.com', $accounts), 'store credit about to end');
	pg_assert_false(pg_email_campaign_account_disabled('credit_issued', 'margaret@example.com', $accounts), 'a credit given is told');
	pg_assert_false(pg_email_campaign_account_disabled('order_review_request', 'peter@example.com', $accounts), 'an enabled account is asked');
	pg_assert_false(pg_email_campaign_account_disabled('order_review_request', 'guest@example.com', $accounts), 'an address without an account is asked');

	$asked = 0;
	pg_assert_false(pg_email_campaign_account_disabled('order_shipped', 'margaret@example.com', $accounts), 'news of an order still goes');
	pg_assert_false(pg_email_campaign_account_disabled(null, 'margaret@example.com', $accounts), 'a campaign without an action');
	pg_assert_same(0, $asked, 'the accounts are read only for those e-mails');
}

function test_campaign_both_paths_ask_for_the_account()
{
	foreach (array('send_email_campaign.php', 'email_campaign_job.php') as $file) {
		pg_assert_contains('pg_email_campaign_account_disabled(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_survey_of_a_disabled_account_is_not_sent()
{
	$accounts = function ($user_ids, $addresses) {
		return array(array('user_id' => 1, 'user_email' => 'margaret@example.com', 'user_disabled_at' => 1700000000));
	};
	$contact = function ($contact_id) {
		return ((int) $contact_id === 41) ? 'margaret@example.com' : '';
	};

	pg_assert_true(pg_feedback_person_disabled(array('recipient' => 'margaret@example.com', 'contact_id' => 0), $contact, $accounts), 'by the address it goes to');
	pg_assert_true(pg_feedback_person_disabled(array('recipient' => '905321234567', 'contact_id' => 41), $contact, $accounts), 'a number: by the address of its contact');
	pg_assert_false(pg_feedback_person_disabled(array('recipient' => '905321234567', 'contact_id' => 42), $contact, $accounts), 'a contact without an address');
	pg_assert_false(pg_feedback_person_disabled(array('recipient' => '905321234567', 'contact_id' => 0), $contact, $accounts), 'a number without a contact');
	pg_assert_false(pg_feedback_person_disabled(array('recipient' => 'peter@example.com', 'contact_id' => 41), $contact, $accounts), 'the address it goes to decides, not the contact');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/feedback_sends.php');
	pg_assert_same(3, substr_count($source, 'pg_feedback_person_disabled('), 'asked at the send and at the reminder');
}

function test_reorder_reminder_skips_contacts_of_disabled_accounts()
{
	$accounts = function ($user_ids, $addresses) {
		return array(
			array('user_id' => 1, 'user_email' => 'margaret@example.com', 'user_disabled_at' => 1700000000),
			array('user_id' => 2, 'user_email' => 'peter@example.com', 'user_disabled_at' => 0),
		);
	};

	pg_assert_same(array(41 => true), pg_customer_rhythm_disabled_contacts(array(
		array('id' => '41', 'email_address' => 'Margaret@example.com'),
		array('id' => '42', 'email_address' => 'peter@example.com'),
		array('id' => '43', 'email_address' => ''),
		array('id' => '44', 'email_address' => 'guest@example.com'),
	), $accounts), 'only the contact whose accounts are all disabled');
	pg_assert_same(array(), pg_customer_rhythm_disabled_contacts(array(array('id' => '43', 'email_address' => '')), $accounts), 'no address, nothing to ask');
}

function test_no_order_flow_skips_contacts_of_disabled_accounts()
{
	$accounts = function ($user_ids, $addresses) {
		return array(array('user_id' => 1, 'user_email' => 'margaret@example.com', 'user_disabled_at' => 1700000000));
	};
	$last = array(
		41 => array('contact_id' => 41, 'id' => 7),
		42 => array('contact_id' => 42, 'id' => 8),
		43 => array('contact_id' => 43, 'id' => 9),
	);
	$contacts = array(
		array('id' => 41, 'email_address' => 'margaret@example.com'),
		array('id' => 42, 'email_address' => 'peter@example.com'),
	);

	pg_assert_same(array(42, 43), array_keys(ws_flow_no_order_enabled($last, $contacts, $accounts)), 'only the disabled account is left out');
	pg_assert_same(array(), ws_flow_no_order_enabled(array(), array(), $accounts), 'nobody');
	pg_assert_same(2, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_no_order.php'), 'ws_flow_no_order_enabled('), 'the scan asks');
}
