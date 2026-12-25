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
	foreach (array('my_account_profile.php' => 'pg_member_profile_save($liveform, (int) $_SESSION[\'sessionuserid\']', 'get_my_account_profile.php' => 'WHERE user_id = ?') as $file => $lookup) {
		$source = my_account_profile_hunt_test_source($file);

		pg_assert_same(0, substr_count($source, 'WHERE user_username = ?'), $file . ': no lookup by the session username');
		pg_assert_contains($lookup, $source, $file . ': lookup by the session user id');
		pg_assert_contains("\$_SESSION['sessionuserid']", $source, $file . ': reads the session user id');
	}

	pg_assert_contains('FROM user WHERE user_id = ?', my_account_profile_hunt_test_source('includes/fn/member_profile.php'), 'the writer too');
}

// A member without a contact (an administrator made the account) gets one on
// the first save. It carried no e-mail address, so the contact list, the
// campaigns and the address's other records never met it, and it was not
// announced as customer.created as every other door's new contact is.
function test_my_account_profile_new_contact_has_the_account_address()
{
	$source = my_account_profile_hunt_test_source('includes/fn/member_profile.php');
	$at = strpos($source, 'INSERT INTO contacts');
	$before = substr($source, 0, $at);
	$after = substr($source, $at, strpos($source, 'pg_audience_door_join', $at) - $at);

	pg_assert_contains("array('email_address' => \$user_email)", $before, 'the account address is written');
	pg_assert_contains('+ pg_my_account_profile_new_contact_opt_in(', $before, 'the opt-in is written, not left to the column default 1');
	pg_assert_contains('pg_announce_contact_created(', $after, 'the new contact is announced');
	pg_assert_contains('SELECT user_contact, user_email FROM user', $before, 'the account address is read');
}

// The profile asks no consent: the new contact takes the status the address
// already has on its other contacts (one status an address), else none.
function test_my_account_profile_new_contact_opt_in()
{
	$opt_in = function ($refused, $opted_in) {
		return pg_my_account_profile_new_contact_opt_in($refused, $opted_in)['opt_in'];
	};

	pg_assert_same('0', $opt_in(null, null), 'no other contact: not opted in');
	pg_assert_same('0', $opt_in(0, 0), 'only contacts nobody asked: not opted in');
	pg_assert_same('0', $opt_in('1', '0'), 'the address opted out');
	pg_assert_same('0', $opt_in('1', '2'), 'a refusal wins');
	pg_assert_same('1', $opt_in('0', '1'), 'the address opted in');
}

// A post from the default screen or a page's custom layout (no pg_controls)
// wrote every column, so a layout that leaves out a field (the fax, the time
// zone) emptied the member's stored value on each save. It now writes the
// fields the form sent, as it already did for the tax fields; a designed
// page still writes the controls it drew.
function test_my_account_profile_columns_legacy_post_writes_what_was_sent()
{
	pg_assert_same(
		array('first_name', 'last_name', 'timezone'),
		pg_my_account_profile_columns(null, array('token', 'first_name', 'last_name', 'timezone', 'submit')));
	pg_assert_same(
		array('salutation', 'first_name', 'last_name', 'business_state'),
		pg_my_account_profile_columns(null, array('salutation', 'first_name', 'last_name', 'business_state')));
}

function test_my_account_profile_columns_widget_post_writes_its_controls()
{
	pg_assert_same(
		array('first_name', 'business_phone', 'timezone'),
		pg_my_account_profile_columns(array('first_name', 'business_phone', 'timezone', 'tax_number'), array('first_name', 'last_name')));
	pg_assert_same(array(), pg_my_account_profile_columns(array(), array('first_name')));
}

// The processor writes the contact columns and the time zone from that list.
function test_my_account_profile_writes_the_listed_columns()
{
	pg_assert_contains('$pg_controls, array_keys($_POST))', my_account_profile_hunt_test_source('my_account_profile.php'), 'the page hands over the post');

	$source = my_account_profile_hunt_test_source('includes/fn/member_profile.php');

	pg_assert_contains('pg_my_account_profile_columns($controls, $posted)', $source, 'the list is built from the post');
	pg_assert_contains("in_array('timezone', \$columns, true)", $source, 'the time zone only when listed');
}
