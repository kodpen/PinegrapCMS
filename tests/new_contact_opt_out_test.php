<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contacts added where nobody was asked about campaign
 * e-mail: they start opted out, never at the column's default.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

// The part of a file from one text to the next one after it.
function _new_contact_part($file, $from, $to)
{
	$source = pg_test_checkout_source($file);
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start);

	return ($end === false) ? '' : (string) preg_replace('/\s+/', ' ', substr($source, $start, $end - $start));
}

// The INSERT of a new contact names opt_in and takes it from the rule for a
// question nobody asked, and the address's other contacts are not written: the
// new contact's own 0 would read as an opt-out of theirs.
function _new_contact_starts_off($part)
{
	pg_assert_same(1, substr_count($part, 'INSERT INTO contacts SET '), 'one INSERT');
	pg_assert_same(1, preg_match('/INSERT INTO contacts SET [^;]*" \. pg_contact_opt_in_sql\(false, true, 0\) \. "/', $part), 'the row takes the value of a question nobody asked, with its mark');
	pg_assert_false(strpos($part, 'pg_email_keep_opt_out('), 'no other contact of the address is written');
}

// Edit User's asks the address first: a refusal outlives the contact it was
// given for. What it writes is run in tests/user_own_contact_test.php.
function test_create_contact_on_edit_user_starts_off()
{
	pg_assert_contains('pg_user_contact_make(', _new_contact_part('edit_user.php', "== 'Create Contact')", "header('Location: '"));

	$part = _new_contact_part('includes/fn/user_own_contact.php', 'function pg_user_contact_make(', "\n}");
	$asked = strpos($part, 'pg_contact_form_address_refused($email)');
	$made = strpos($part, 'INSERT INTO contacts');
	$kept = strpos($part, "pg_contact_form_new_opt_in_keep(\$contact_id, \$email, '')");

	pg_assert_contains("pg_contact_form_new_opt_in_columns('', \$address_refused)", $part, 'a question nobody asked');
	pg_assert_true(($asked !== false) && ($asked < $made) && ($made < $kept) && ($kept < strpos($part, 'pg_announce_contact_created(')), 'asked before the row, kept before the event');
}

function test_account_menu_name_starts_off()
{
	_new_contact_starts_off(_new_contact_part('includes/fn/contacts.php', 'function pg_contact_quick_save(', "\n}"));
}

// The answer of a drawn box is written after the row, to every contact of the
// address, so a tick in it stands.
function test_email_preferences_new_contact_starts_off()
{
	_new_contact_starts_off(_new_contact_part('email_preferences.php', 'if a contact was not found, create contact', '// if e-mail address has changed'));

	$part = _new_contact_part('email_preferences.php', 'if a contact was not found, create contact', '$address_opted_out = false;');
	$made = strpos($part, 'INSERT INTO contacts');
	$answer = strpos($part, '(($opt_in_saved !== null) ? "opt_in = ?" . pg_contact_answered_sql()');

	pg_assert_true(($made !== false) && ($answer !== false) && ($made < $answer), 'the answer comes after the row');
}

// A signed-in buyer who leaves "update my contact" off keeps the row as the
// INSERT made it.
function test_checkout_new_contact_starts_off()
{
	foreach (array('billing_information.php', 'express_order.php', 'submit_order.php') as $file) {
		_new_contact_starts_off(_new_contact_part($file, 'If we could not find a contact, then create one.', 'add contact to the Orders contact group'));
	}
}
