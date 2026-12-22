<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the social sign-in rules around a finished sign-in that need no
 * database: which connected provider still counts as a way in when another
 * one is disconnected (includes/fn/signin.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_a_provider_that_is_off_is_not_another_way_in()
{
	pg_assert_same(false, pg_signin_other_way_in(3, array('google', 'microsoft'), array('microsoft'), 'microsoft'),
		'the provider left behind is turned off: the last working one stays');
	pg_assert_same(true, pg_signin_other_way_in(3, array('google', 'microsoft'), array('microsoft'), 'google'),
		'the one that is off may go while the other works');
	pg_assert_same(true, pg_signin_other_way_in(3, array('google', 'microsoft'), array('google', 'microsoft'), 'microsoft'),
		'both on: either may go');
	pg_assert_same(false, pg_signin_other_way_in(3, array('google'), array('google', 'apple'), 'google'),
		'a provider that is on but not connected is no way in');
	pg_assert_same(true, pg_signin_other_way_in(4, array('google'), array(), 'google'),
		'an account with a password keeps it');
}

function test_can_remove_asks_which_providers_are_on()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/signin.php');
	$start = strpos($source, 'function pg_signin_can_remove(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_same(true, strpos($body, 'pg_signin_enabled') !== false, 'the providers counted are the ones that work now');
	pg_assert_same(true, strpos($body, 'pg_signin_other_way_in(') !== false, 'the rule is the shared one');
}
