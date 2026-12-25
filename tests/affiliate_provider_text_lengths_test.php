<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an e-mail address or a name longer than its column on the
 * affiliate sign-up form (affiliate_sign_up_form.php) and on a sign-up
 * through a provider (includes/fn/signin.php): the form refuses it before
 * anything is written, the provider opens no account under a cut address and
 * shortens a name at the column's length.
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

// An address filter_var() accepts (at most 64 characters before the @ and 63
// a label), as pg_signin_finish() asks of a provider's address.
function affiliate_provider_text_lengths_address($length)
{
	$domain = '@' . str_repeat('b', 50) . '.example.com';

	return str_repeat('a', $length - strlen($domain)) . $domain;
}

function test_affiliate_form_checks_the_lengths_before_it_writes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');
	$check = strpos($source, "pg_member_text_lengths(\$liveform, array('first_name' => 'first_name', 'last_name' => 'last_name', 'email' => 'email_address'));");

	pg_assert_true($check !== false, 'the names and the address are checked');
	pg_assert_true($check > strpos($source, "\$liveform->validate_required_field('email_address'"), 'after the required fields');
	pg_assert_true($check < strpos($source, "\$query = \"SELECT user_id FROM user WHERE ((\" . pg_email_address_sql('user_username'"), 'before the address is looked up');
	pg_assert_true($check < strpos($source, 'if ($liveform->check_form_errors() == false) {'), 'before the errors are read');
	pg_assert_true($check < strpos($source, 'UPDATE contacts'), 'before the contact is written');
}

function test_provider_address_longer_than_its_column_is_a_problem()
{
	$long = affiliate_provider_text_lengths_address(101);
	pg_assert_true(filter_var($long, FILTER_VALIDATE_EMAIL) !== false, 'an address the sign-in takes');

	$problem = pg_signin_new_account_problem(array('label' => 'Google', 'email' => $long));
	pg_assert_contains('Google', $problem, 'names the provider');
	pg_assert_contains($long, $problem, 'names the whole address');
	pg_assert_contains('100', $problem, 'names the limit');

	pg_assert_same('', pg_signin_new_account_problem(array('label' => 'Google', 'email' => affiliate_provider_text_lengths_address(100))), '100 characters fit');
}

function test_provider_account_is_refused_before_anything_is_written()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/signin.php');
	$start = strpos($source, "\nfunction pg_signin_create_member(");
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	$check = strpos($body, 'pg_signin_new_account_problem($identity)');
	$refusal = strpos($body, 'pg_signin_fail($problem, $identity)');

	pg_assert_true($check !== false, 'the address is checked');
	pg_assert_true(($refusal !== false) && ($refusal > $check), 'the person is told on the sign-in screen');
	pg_assert_true($refusal < strpos($body, 'INSERT INTO contacts'), 'before the contact is written');
}

// A person cannot change the name on the provider's answer here, so one past
// the column is shortened; letters are counted, not bytes.
function test_provider_names_are_shortened_at_their_column()
{
	$names = pg_signin_names(array('given_name' => str_repeat('ş', 51), 'family_name' => str_repeat('Ğ', 51)), '', 'a@example.com');
	pg_assert_same(str_repeat('ş', 50), $names['first_name'], 'first name');
	pg_assert_same(str_repeat('Ğ', 50), $names['last_name'], 'last name');

	$names = pg_signin_names(array('given_name' => str_repeat('ş', 50), 'family_name' => 'Yılmaz'), '', 'a@example.com');
	pg_assert_same(array('first_name' => str_repeat('ş', 50), 'last_name' => 'Yılmaz'), $names, 'names that fit stay');

	$names = pg_signin_names(array('given_name' => str_repeat('a', 49) . ' Maria', 'family_name' => 'Smith'), '', 'a@example.com');
	pg_assert_same(str_repeat('a', 49), $names['first_name'], 'no space is left at the cut');
}
