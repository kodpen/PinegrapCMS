<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of what the affiliate sign-up form announces: affiliate.applied for
 * an application that waits, affiliate.approved for one the program approves
 * by itself, nothing for an affiliate or an unchanged application.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_payloads.php');

function test_affiliate_sign_up_event_of_a_stored_application()
{
	pg_assert_same('affiliate.applied', pg_affiliate_sign_up_event(null, 0, false), 'waiting, new contact');
	pg_assert_same('affiliate.applied', pg_affiliate_sign_up_event('0', 0, false), 'waiting, new or changed');
	pg_assert_same('', pg_affiliate_sign_up_event('0', 0, true), 'waiting, sent again unchanged');
	pg_assert_same('affiliate.approved', pg_affiliate_sign_up_event(null, 1, false), 'approved by the program, new contact');
	pg_assert_same('affiliate.approved', pg_affiliate_sign_up_event('0', 1, false), 'approved by the program, a contact of the shop');
	pg_assert_same('', pg_affiliate_sign_up_event('1', 1, false), 'an affiliate already');
	pg_assert_same('', pg_affiliate_sign_up_event('1', 1, true), 'an affiliate already, unchanged');
}

function test_affiliate_applied_event_payload()
{
	pg_assert_same(array('id' => 41, 'affiliate_code' => 'ADA01', 'affiliate_name' => 'Ada Blog'), pg_affiliate_applied_event('41', 'ADA01', 'Ada Blog'));
	pg_assert_same(null, pg_affiliate_applied_event(41, 'ADA01', '')['affiliate_name'], 'no name');
}

function test_affiliate_applied_is_in_the_catalogue()
{
	$events = api_webhook_events();
	$scopes = api_webhook_event_scopes();
	$payloads = api_webhook_event_payloads();

	pg_assert_true(isset($events['affiliate.applied']), 'the catalogue');
	pg_assert_same('customers:read', $scopes['affiliate.applied'] ?? '');
	pg_assert_same(array('id', 'affiliate_code', 'affiliate_name'), array_keys($payloads['affiliate.applied']['fields'] ?? array()));
	pg_assert_same(false, strpos($events['affiliate.approved'], 'not the sign-up form'), 'the automatic approval is announced now');
}

// One announcement, after the writes and the mails: an event that fails must
// not keep back the applicant's confirmation or the staff's request.
function test_affiliate_sign_up_handler_announces_once_after_the_writes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');
	$at = strpos($source, 'pg_announce_affiliate_sign_up(');

	pg_assert_true($at !== false, 'the handler announces');
	pg_assert_same(1, substr_count($source, 'pg_announce_affiliate_sign_up('), 'once');

	foreach (array('UPDATE user', 'pg_affiliate_codes_switch(', "lang('Welcome to the Affiliate Program')", "lang('Affiliate Approval Needed')") as $before) {
		pg_assert_true(strrpos($source, $before) < $at, 'after ' . $before);
	}

	pg_assert_true($at < strpos($source, "remove_form('affiliate_sign_up_form')"), 'before the applicant is sent on');
}

// A failed query ends the request on the error screen unless it is made to
// throw; the setting goes back to what it was.
function test_affiliate_sign_up_announcement_holds_a_failed_query()
{
	$source = pg_test_function_source('pg_announce_affiliate_sign_up');

	pg_assert_true(strpos($source, 'pg_error_throws(true);') < strpos($source, 'pg_announce('), 'a failed query throws');
	pg_assert_contains('} finally {', $source);
	pg_assert_contains('pg_error_throws($throws);', $source, 'the setting goes back');

	$before = pg_error_throws();
	pg_announce_affiliate_sign_up('', 41, 'ADA01', 'Ada Blog');
	pg_assert_same($before, pg_error_throws());
}
