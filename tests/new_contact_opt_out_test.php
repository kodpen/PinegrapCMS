<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contacts added for an account that has none: an e-mail
 * address that turned off all e-mail is not opted in by the column's default.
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

// The call comes after the row's id is read and before anybody hears of it.
function _new_contact_keeps($part, $call, $before)
{
	$id = strpos($part, 'mysqli_insert_id(db::$con);');
	$kept = strpos($part, $call);
	$heard = strpos($part, $before);

	pg_assert_true(($id !== false) && ($kept !== false) && ($heard !== false), 'the row, the opt-out, what follows');
	pg_assert_true(($id < $kept) && ($kept < $heard), 'in that order');
}

function test_create_contact_on_edit_user_keeps_the_opt_out()
{
	_new_contact_keeps(
		_new_contact_part('edit_user.php', "== 'Create Contact')", "pg_audit_record('update', 'user'"),
		"pg_email_keep_opt_out(\$contact_id, \$saved_user['user_email'] ?? '');",
		'pg_announce_contact_created($contact_id);');
}

function test_account_menu_name_keeps_the_opt_out()
{
	_new_contact_keeps(
		_new_contact_part('includes/fn/contacts.php', 'function pg_contact_quick_save(', "\n}"),
		"pg_email_keep_opt_out(\$contact_id, \$user['user_email'], true);",
		'pg_audience_door_join($contact_id');
}

// Before the page's own opt-in box is written, so a tick in it stands.
function test_email_preferences_new_contact_keeps_the_opt_out()
{
	$part = _new_contact_part('email_preferences.php', 'if a contact was not found, create contact', '$address_opted_out = false;');

	_new_contact_keeps($part, 'pg_email_keep_opt_out((int) $contact_id, $current_email_address, true);', 'pg_announce_contact_created($contact_id);');
	_new_contact_keeps($part, 'pg_email_keep_opt_out((int) $contact_id, $current_email_address, true);', '$stored_opt_in = (int) db_value(');
}
