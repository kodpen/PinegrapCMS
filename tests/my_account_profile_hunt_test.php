<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found on the My Account profile screen
 * (my_account_profile.php, get_my_account_profile.php): whose account the
 * screen reads and writes, the contact it creates for a member without one,
 * and the columns a post from a custom layout writes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function my_account_profile_hunt_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The account is the session's user id, which pg_session_signed_in() checks.
// The username in the session is the one of the sign-in: after the address
// (and with it the username) was changed on another device, it named no
// account, so the save wrote an orphan contact and reported success, or it
// named the account that took the old username since.
function test_my_account_profile_reads_the_account_by_user_id()
{
	foreach (array('my_account_profile.php', 'get_my_account_profile.php') as $file) {
		$source = my_account_profile_hunt_test_source($file);

		pg_assert_same(0, substr_count($source, 'WHERE user_username = ?'), $file . ': no lookup by the session username');
		pg_assert_contains('WHERE user_id = ?', $source, $file . ': lookup by the session user id');
		pg_assert_contains("\$_SESSION['sessionuserid']", $source, $file . ': reads the session user id');
	}
}

// A member without a contact (an administrator made the account) gets one on
// the first save. It carried no e-mail address, so the contact list, the
// campaigns and the address's other records never met it, and it was not
// announced as customer.created as every other door's new contact is.
function test_my_account_profile_new_contact_has_the_account_address()
{
	$source = my_account_profile_hunt_test_source('my_account_profile.php');
	$insert = substr($source, strpos($source, 'INSERT INTO contacts'));
	$insert = substr($insert, 0, strpos($insert, 'pg_audience_door_join'));

	pg_assert_contains('email_address = ?', $insert, 'the account address is written');
	pg_assert_contains('opt_in = ?', $insert, 'the opt-in is written, not left to the column default 1');
	pg_assert_contains('pg_announce_contact_created(', $insert, 'the new contact is announced');
	pg_assert_contains('user_email', substr($source, 0, strpos($source, 'INSERT INTO contacts')), 'the account address is read');
}

// The profile asks no consent: the new contact takes the status the address
// already has on its other contacts (one status an address), else none.
function test_my_account_profile_new_contact_opt_in()
{
	pg_assert_same('0', pg_my_account_profile_new_contact_opt_in(null), 'no other contact: not opted in');
	pg_assert_same('0', pg_my_account_profile_new_contact_opt_in(false), 'no row: not opted in');
	pg_assert_same('0', pg_my_account_profile_new_contact_opt_in('0'), 'the address opted out');
	pg_assert_same('1', pg_my_account_profile_new_contact_opt_in('1'), 'the address opted in');
	pg_assert_same('1', pg_my_account_profile_new_contact_opt_in(1), 'an integer status');
}
