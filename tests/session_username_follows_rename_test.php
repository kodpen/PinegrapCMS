<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A person renamed while signed in: the session's copy of the username
 * follows the account on their next request, so no screen that finds the
 * account by it finds none, or the one that took the old name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_session_username_follows_the_account()
{
	$session = array('sessionuserid' => '7', 'sessionusername' => 'old');

	pg_assert_same('new', pg_session_username($session, array('id' => '7', 'username' => 'new')), 'renamed by somebody else');
	pg_assert_same('old', pg_session_username($session, array('id' => '7', 'username' => 'old')));
	pg_assert_same('old', pg_session_username($session, array('id' => '8', 'username' => 'other')), 'the request signs another account in (API credentials)');
	pg_assert_same(null, pg_session_username(array(), array('id' => '7', 'username' => 'new')), 'no session of the account');
}

function test_every_request_brings_the_session_username_up_to_date()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	$body = substr($source, strpos($source, 'function initialize_user()'));
	$set = strpos($body, "\$_SESSION['sessionusername'] = pg_session_username(\$_SESSION, \$user);");

	pg_assert_true($set !== false, 'set from the loaded account');
	pg_assert_true($set !== false && $set < strpos($body, "define('USER_USERNAME', \$user['username'])"), 'beside USER_USERNAME');
}
