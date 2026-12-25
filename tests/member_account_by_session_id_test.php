<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the member screens find the signed-in account by the session's
 * user id. E-mail Preferences and Update Address Book looked the account up by
 * $_SESSION['sessionusername'], while a session is valid by sessionuserid
 * (pg_session_signed_in()). A username changed in another browser left this
 * session's name stale: the screens found no account, or the account that
 * later took the old name, and read and wrote its records.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// pg_session_user_id() reads the id only: a missing, empty, list or
// non-numeric id is 0, and the username is never used.
function test_member_account_session_user_id_reads_the_id()
{
	pg_assert_same(42, pg_session_user_id(array('sessionuserid' => 42, 'sessionusername' => 'old@example.com')));
	pg_assert_same(42, pg_session_user_id(array('sessionuserid' => '42')));
	pg_assert_same(0, pg_session_user_id(array('sessionusername' => 'old@example.com')));
	pg_assert_same(0, pg_session_user_id(array('sessionuserid' => '')));
	pg_assert_same(0, pg_session_user_id(array('sessionuserid' => array(42))));
	pg_assert_same(0, pg_session_user_id(array('sessionuserid' => 'abc')));
	pg_assert_same(0, pg_session_user_id(array('sessionuserid' => -3)));
	pg_assert_same(0, pg_session_user_id(null));
}

// The member screens of the issue look the account up by user_id and no
// longer by the session's username.
function test_member_account_screens_look_up_by_user_id()
{
	$files = array(
		'email_preferences.php',
		'get_email_preferences.php',
		'update_address_book.php',
		'get_update_address_book.php',
		'remove_recipient.php',
	);

	foreach ($files as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_false(
			(bool) preg_match('/WHERE\s+user_username\s*=\s*\?|user_username\s*!=\s*\?/', $source),
			$file . ' still finds the account by its username');
		pg_assert_false(
			strpos($source, "(string) \$_SESSION['sessionusername']") !== false,
			$file . ' still passes the session username to a query');
		pg_assert_true(
			strpos($source, 'pg_session_user_id($_SESSION)') !== false,
			$file . ' does not read the session user id');
	}
}

// E-mail Preferences decides whether the username follows the new address
// from the account's own username, not from the session's copy of it.
function test_member_account_email_preferences_compares_stored_username()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/email_preferences.php');

	pg_assert_true(strpos($source, "pg_email_address_matches(\$current_email_address, \$current_username)") !== false, 'username change not decided by the stored username');
	pg_assert_false(strpos($source, "\$current_email_address == \$_SESSION['sessionusername']") !== false, 'username change still decided by the session username');
	pg_assert_false(strpos($source, "!empty(\$_SESSION['sessionusername'])") !== false, 'signed-in branch still chosen by the session username');
}

// The registration and membership confirmation screens (and the staff
// notice built from them) name the account of the session's user id, with
// the address and the username read from that account.
function test_member_account_confirmation_screens_look_up_by_user_id()
{
	$files = array(
		'get_registration_confirmation_screen_content.php',
		'get_membership_confirmation_screen_content.php',
	);

	foreach ($files as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_false(
			(bool) preg_match('/user_username\s*=\s*\?/', $source),
			$file . ' still finds the account by its username');
		pg_assert_false(
			strpos($source, "\$_SESSION['sessionusername']") !== false,
			$file . ' still reads the session username');
		pg_assert_true(
			strpos($source, 'pg_session_user_id($_SESSION)') !== false,
			$file . ' does not read the session user id');
	}
}

// The classic Affiliate Sign Up Form page prefills from the account of the
// session's user id; a session without an id finds no account and keeps the
// blank form.
function test_member_account_affiliate_sign_up_form_screen_looks_up_by_user_id()
{
	$file = 'get_affiliate_sign_up_form_screen_content.php';
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

	pg_assert_false(
		(bool) preg_match('/user_username\s*=\s*\?/', $source),
		$file . ' still finds the account by its username');
	pg_assert_false(
		strpos($source, "\$_SESSION['sessionusername']") !== false,
		$file . ' still reads the session username');
	pg_assert_true(
		(bool) preg_match('/WHERE\s+user_id\s*=\s*\?/', $source),
		$file . ' does not find the account by its user id');
	pg_assert_true(
		strpos($source, 'pg_session_user_id($_SESSION)') !== false,
		$file . ' does not read the session user id');
}
