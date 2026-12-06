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
