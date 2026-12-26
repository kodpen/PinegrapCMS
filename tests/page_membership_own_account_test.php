<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a page in a membership folder (get_page.php) checks the
 * signed-in account's own membership: its member id and membership end date
 * as the account was loaded by its user id (USER_MEMBER_ID,
 * USER_EXPIRATION_DATE), read through pg_membership_refusal()
 * (includes/fn/membership.php), the way
 * get_file.php reads a membership file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// No member id refuses; a blank or zero end date is a lifetime membership;
// the end date itself still counts.
function test_page_membership_refusal_values()
{
	pg_assert_same('', pg_membership_refusal('M-1', '', '2026-12-15'), 'no end date is a lifetime membership');
	pg_assert_same('', pg_membership_refusal('M-1', '0000-00-00', '2026-12-15'), 'a zero date is a lifetime membership');
	pg_assert_same('', pg_membership_refusal('M-1', null, '2026-12-15'), 'a null date is a lifetime membership');
	pg_assert_same('', pg_membership_refusal('M-1', '2026-12-15', '2026-12-15'), 'the last day still counts');
	pg_assert_same('', pg_membership_refusal('M-1', '2027-01-01', '2026-12-15'), 'a membership that runs on');
	pg_assert_same('expired', pg_membership_refusal('M-1', '2026-12-14', '2026-12-15'), 'a membership that ended');
	pg_assert_same('member_id', pg_membership_refusal('', '2027-01-01', '2026-12-15'), 'no member id');
	pg_assert_same('member_id', pg_membership_refusal(null, null, '2026-12-15'), 'an account without a contact');
	pg_assert_same('member_id', pg_membership_refusal(array('M-1'), '', '2026-12-15'), 'not a list');
	// A member id of 0 is a member id, as USER_MEMBER and get_file.php read it.
	pg_assert_same('', pg_membership_refusal('0', '', '2026-12-15'), 'member id 0');
}

// The membership case of get_page.php reads the loaded account's membership
// and no longer looks the account or its contact up.
function test_page_membership_case_reads_the_loaded_account()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	$start = strpos($source, "case 'membership':");
	pg_assert_true($start !== false, "get_page.php has the membership case");

	$end = strpos($source, 'break;', $start);
	$case = substr($source, $start, $end - $start);

	pg_assert_same(0, substr_count($case, 'user_username'), 'no lookup by the username');
	pg_assert_same(0, substr_count($case, "\$_SESSION['sessionusername']"), 'no session username');
	pg_assert_same(0, substr_count($case, 'FROM contacts'), 'membership comes from the loaded account');
	pg_assert_same(1, substr_count($case, 'pg_membership_refusal('), 'one membership check');
	pg_assert_true(strpos($case, "defined('USER_MEMBER_ID') ? USER_MEMBER_ID") !== false, 'member id read guarded');
	pg_assert_true(strpos($case, "defined('USER_EXPIRATION_DATE') ? USER_EXPIRATION_DATE") !== false, 'end date read guarded');
	// Edit rights to the folder still open the page first.
	pg_assert_true(strpos($case, 'if (check_edit_access($folder_id) == false)') !== false, 'edit rights checked first');
}

// A membership bought without an account waits for its member number: the
// refusal leads to where it is typed, and back to the page afterwards.
function test_page_membership_refusal_leads_to_the_entrance()
{
	if (!defined('MEMBER_ID_LABEL')) {
		define('MEMBER_ID_LABEL', 'Member ID');
	}

	$message = pg_membership_page_no_member_message('/entrance?send_to=%2Fmembers&x=1');

	pg_assert_contains('Your ' . h(MEMBER_ID_LABEL) . ' could not be found.', $message);
	pg_assert_contains('<a class="pg-error-link" href="/entrance?send_to=%2Fmembers&amp;x=1">' . h(lang('Open your membership')) . '</a>', $message);
	pg_assert_contains('pg_membership_page_no_member_message(pg_url_with_send_to(pg_membership_entrance_url(), pg_visitor_return_url()))', (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php'));
}
