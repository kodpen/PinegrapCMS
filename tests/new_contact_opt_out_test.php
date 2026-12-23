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

// The part of a file from one text to the next one after it.
function _new_contact_part($file, $from, $to)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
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

function test_create_contact_on_edit_user_starts_off()
{
	_new_contact_starts_off(_new_contact_part('edit_user.php', "== 'Create Contact')", "pg_audit_record('update', 'user'"));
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
	$answer = strpos($part, '($opt_in_posted ? "opt_in = ?" . pg_contact_answered_sql()');

	pg_assert_true(($made !== false) && ($answer !== false) && ($made < $answer), 'the answer comes after the row');
}

// A signed-in buyer who leaves "update my contact" off keeps the row as the
// INSERT made it.
function test_checkout_new_contact_starts_off()
{
	foreach (array('billing_information.php', 'express_order.php', 'submit_order.php') as $file) {
		pg_assert_contains('pg_consent_contact_opt_in(false, true, 0)', _new_contact_part($file, 'If we could not find a contact, then create one.', 'add contact to the Orders contact group'), $file);
	}
}
