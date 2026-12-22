<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lengths a member's own texts may have: the sign-up form
 * (pg_member_register()) and the membership entrance (pg_member_activate())
 * refuse an e-mail address, a username or a name longer than its column with
 * one sentence at the field, instead of letting the non-strict session cut
 * it; so does the address change on the e-mail preferences page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/member_email_test.php';

// A valid address of $length characters on example.com, which is on the
// block list of member_email_test_post(): an address that passes the length
// check stops there, before the first query.
function signup_text_lengths_address($length)
{
	return str_repeat('a', $length - strlen('@example.com')) . '@example.com';
}

function signup_text_lengths_post($fields)
{
	return member_email_test_post('pg_member_register', 'register', $fields + array(
		'first_name' => 'Jane',
		'last_name' => 'Cooper',
		'email' => 'jane@example.com',
		'password' => 'a',
		'password_verify' => 'b',
	));
}

function test_signup_refuses_an_address_longer_than_its_column()
{
	$long = signup_text_lengths_address(101);
	pg_assert_true(validate_email_address($long), 'a valid address');

	$result = signup_text_lengths_post(array('email' => $long));

	if ($result === null) {
		return;
	}

	pg_assert_same('Email can be at most 100 characters long.', member_email_test_message($result, 'email'), '101 characters');

	$result = signup_text_lengths_post(array('email' => signup_text_lengths_address(100)));
	pg_assert_same('This email address cannot be used on this site.', member_email_test_message($result, 'email'), '100 characters go on to the next check');
}

// Letters are counted, not bytes: 50 Turkish letters are 100 bytes and fit.
function test_signup_refuses_a_name_longer_than_its_column()
{
	$result = signup_text_lengths_post(array(
		'first_name' => str_repeat('ş', 51),
		'last_name' => str_repeat('Ğ', 51)));

	if ($result === null) {
		return;
	}

	pg_assert_same('First Name can be at most 50 characters long.', member_email_test_message($result, 'first_name'), 'first name');
	pg_assert_same('Last Name can be at most 50 characters long.', member_email_test_message($result, 'last_name'), 'last name');

	$result = signup_text_lengths_post(array(
		'first_name' => str_repeat('ş', 50),
		'last_name' => str_repeat('Ğ', 50)));
	pg_assert_same(null, member_email_test_message($result, 'first_name'), '50 letters fit');
	pg_assert_same(null, member_email_test_message($result, 'last_name'), '50 letters fit');
}

function test_signup_refuses_a_username_longer_than_its_column()
{
	$result = signup_text_lengths_post(array('username' => str_repeat('u', 101)));

	if ($result === null) {
		return;
	}

	pg_assert_same('Username can be at most 100 characters long.', member_email_test_message($result, 'username'), '101 characters');
}

// The membership entrance, whose address field has two spellings.
function test_membership_refuses_texts_longer_than_their_columns()
{
	foreach (array('email_address', 'email') as $field) {
		$result = member_email_test_post('pg_member_activate', 'membership_entrance', array(
			'first_name' => str_repeat('ş', 51),
			'last_name' => str_repeat('Ğ', 51),
			'member_id' => '',
			$field => signup_text_lengths_address(101),
			'password' => 'a',
			'password_verify' => 'b',
		));

		if ($result === null) {
			return;
		}

		pg_assert_same('First Name can be at most 50 characters long.', member_email_test_message($result, 'first_name'), $field . ': first name');
		pg_assert_same('Last Name can be at most 50 characters long.', member_email_test_message($result, 'last_name'), $field . ': last name');
		pg_assert_same('Email can be at most 100 characters long.', member_email_test_message($result, $field), $field);
	}
}

// The address change checks the length before the errors send the form back
// and before anything is written.
function test_email_preferences_checks_the_length_before_it_writes()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/email_preferences.php');
	$check = strpos($source, "pg_member_text_lengths(\$liveform, array('email' => 'email_address'))");

	pg_assert_true($check !== false, 'the check is there');
	pg_assert_true($check < strpos($source, 'if ($liveform->check_form_errors() == true) {'), 'before the errors are read');
	pg_assert_true($check < strpos($source, 'UPDATE user SET'), 'before the account is written');
}

// A custom form that opens an account holds its address to the account's
// column; a shorter limit of the field and other forms stay as they are.
function test_custom_form_account_address_has_a_limit()
{
	$email = array('type' => 'email address', 'label' => 'Email', 'maxlength' => 0);

	pg_assert_same(100, pg_cf_account_email_field($email, '1')['maxlength'], 'no limit of its own');
	pg_assert_same(100, pg_cf_account_email_field(array('maxlength' => 255) + $email, 1)['maxlength'], 'a longer one');
	pg_assert_same(60, pg_cf_account_email_field(array('maxlength' => 60) + $email, 1)['maxlength'], 'a shorter one');
	pg_assert_same($email, pg_cf_account_email_field($email, 0), 'a form that opens no account');

	$text = array('type' => 'text box', 'label' => 'Note', 'maxlength' => 0);
	pg_assert_same($text, pg_cf_account_email_field($text, 1), 'another field');

	pg_assert_same('Email can be at most 100 characters long.',
		pg_cf_max_length_error(pg_cf_account_email_field($email, 1), signup_text_lengths_address(101)), '101 characters');
	pg_assert_same(null, pg_cf_max_length_error(pg_cf_account_email_field($email, 1), signup_text_lengths_address(100)), '100 characters');

	pg_assert_contains('pg_cf_account_email_field($field, $auto_registration)', file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php'), 'the form asks it');
}
