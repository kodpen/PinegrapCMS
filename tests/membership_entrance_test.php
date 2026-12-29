<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the classic membership entrance screen (get_membership_entrance.php)
 * after a sign-in that matched no account: when the pending record still
 * counts, what is prefilled from it, that the prefill is decided before the
 * notice is put on the form, and that the sign-in buttons are not drawn again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/signin.php');

function test_membership_entrance_pending_live_for_fifteen_minutes()
{
	$now = 1700000000;

	pg_assert_true(pg_signin_membership_pending_live(array('time' => $now - 60), $now), 'a fresh record');
	pg_assert_true(pg_signin_membership_pending_live(array('time' => $now - 900), $now), 'the last second');
	pg_assert_false(pg_signin_membership_pending_live(array('time' => $now - 901), $now), 'an old record');
	pg_assert_false(pg_signin_membership_pending_live(null, $now), 'no record');
	pg_assert_false(pg_signin_membership_pending_live('x', $now), 'not a record');
}

function test_membership_entrance_prefill_from_the_pending_record()
{
	$values = pg_signin_membership_prefill(array(
		'first_name' => 'Ada',
		'last_name'  => 'Lovelace',
		'email'      => 'ada@example.com',
	));

	pg_assert_same('Ada', $values['first_name'], 'first name');
	pg_assert_same('Lovelace', $values['last_name'], 'last name');
	pg_assert_same('ada@example.com', $values['email_address'], 'address');
	pg_assert_same('ada@example.com', $values['email_address_verify'], 'address copy');
	pg_assert_same('ada', $values['username_base'], 'username from the address');

	$empty = pg_signin_membership_prefill(array());
	pg_assert_same('', $empty['first_name'], 'missing name');
	pg_assert_same('', $empty['email_address'], 'missing address');
	pg_assert_same('', $empty['username_base'], 'no username base');
}

function test_membership_entrance_prefills_before_the_notice()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_membership_entrance.php');

	// The notice is stored on the form in the session, so a check of the
	// form's emptiness after it always said "not empty" and nothing was
	// prefilled. The prefill asks whether the form was submitted instead.
	pg_assert_false(strpos($src, 'is_empty()') !== false, 'no emptiness check');
	$prefill = strpos($src, 'pg_signin_membership_prefill(');
	$notice  = strpos($src, 'pg_signin_membership_notice(');
	pg_assert_true($prefill !== false && $notice !== false && $prefill < $notice, 'prefill before the notice');
}

function test_membership_entrance_no_sign_in_buttons_on_the_return()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_membership_entrance.php');

	pg_assert_same(1, substr_count($src, 'pg_signin_buttons('), 'one call');
	pg_assert_true(strpos($src, "\$google_signup ? '' : pg_signin_buttons(") !== false, 'not on the return');
}

function test_membership_confirmation_sends_a_signed_out_visitor_to_the_entrance()
{
	// The confirmation tells the visitor they are now signed in and prints
	// a page of a membership folder: a signed-out visitor is sent to the
	// entrance instead, keeping where the confirmation would have led.
	pg_assert_same('/pinegrap/membership_entrance.php', pg_membership_confirmation_entrance_path('/pinegrap', ''), 'no destination');
	pg_assert_same('/pinegrap/membership_entrance.php?send_to=%2Fmembers%2Fhome', pg_membership_confirmation_entrance_path('/pinegrap', '/members/home'), 'the destination is kept');
	pg_assert_same('/pinegrap/membership_entrance.php', pg_membership_confirmation_entrance_path('/pinegrap', 'https://evil.example/x'), 'another site is dropped');
	pg_assert_same('/pinegrap/membership_entrance.php', pg_membership_confirmation_entrance_path('/pinegrap', array('/a')), 'an array is no destination');
}

// A post that is neither of the screen's forms (a program's, or one whose
// marker is missing) went through every branch and left a blank page.
function test_membership_entrance_post_of_neither_form_goes_back()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/membership_entrance.php');

	pg_assert_same(1, preg_match('~\} else \{\s+header\(\'Location: \' \. URL_SCHEME \. HOSTNAME \. PATH \. SOFTWARE_DIRECTORY \. \'/membership_entrance\.php\' \. \$query_string\);\s+exit\(\);\s+\}\s+\}\s*$~', $source), 'the last branch sends the visitor back');
}
