<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Marketing answers are written to the contacts the account speaks for: the
 * preferences page reads its boxes from them and saves to them
 * (pg_email_answers_where()), and a sign-up writes to its own contact only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');

function _email_answers_source($relative)
{
	return (string) preg_replace('/\s+/', ' ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative));
}

function _email_answers_function($relative, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
	$start = strpos($source, "\nfunction " . $name . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_email_answers_contacts_condition()
{
	$own = pg_email_contacts_where(7, 'family@example.com', false);
	pg_assert_same("(contacts.id = '7')", $own, 'not confirmed: the own contact alone');
	pg_assert_contains('family', pg_email_contacts_where(7, 'family@example.com', true), 'confirmed: the address too');
	pg_assert_contains("contacts.id = '7'", pg_email_contacts_where(7, 'family@example.com', true), 'and the own contact');
	pg_assert_same("(contacts.id = '7')", pg_email_contacts_where(7, ' ', true), 'no address: the own contact alone');
}

function test_email_answers_contact_made_for_the_account()
{
	$made = function ($source, $by, $at) {
		return array('source' => $source, 'user_id' => (string) $by, 'created_at' => (string) $at);
	};

	pg_assert_true(pg_email_contact_made_for_account($made('site', 0, 1000), 5, 1000), 'the sign-up');
	pg_assert_true(pg_email_contact_made_for_account($made('site', 0, 1000), 5, 1003), 'the account a moment later');
	pg_assert_true(pg_email_contact_made_for_account($made('site', 5, 9000), 5, 1000), 'made while signed in');
	pg_assert_false(pg_email_contact_made_for_account($made('site', 0, 1000), 5, 5000), 'a guest\'s contact from before');
	pg_assert_false(pg_email_contact_made_for_account($made('site', 6, 1000), 5, 1000), 'another account\'s');
	pg_assert_false(pg_email_contact_made_for_account($made('site', 0, 1000), 5, 0), 'no time on the account');
	pg_assert_false(pg_email_contact_made_for_account($made('site', 0, 0), 0, 0), 'no account');

	foreach (array('panel', 'api', 'job', '') as $source) {
		pg_assert_false(pg_email_contact_made_for_account($made($source, 5, 1000), 5, 1000), 'written by ' . $source);
	}

	pg_assert_false(pg_email_contact_made_for_account(null, 5, 1000), 'no line of its creation');
	pg_assert_false(pg_email_contact_made_for_account(false, 5, 1000), 'a failed read');
}

function test_email_answers_no_contact_draws_nothing()
{
	pg_assert_false(pg_email_opt_in_shown(''), 'the opt-in');
	pg_assert_same(array(), pg_email_lists_shown(''), 'the lists');
}

// The boxes and the save ask one function: neither picks contacts beside it.
function test_email_answers_boxes_and_save_ask_the_same()
{
	foreach (array('email_preferences.php', 'get_email_preferences.php', 'includes/fn/widgets_account.php') as $file) {
		$source = _email_answers_source($file);

		pg_assert_contains('$answers_where = pg_email_answers_where(', $source, $file);
		pg_assert_contains('pg_email_opt_in_shown($answers_where)', $source, $file . ': the opt-in box');
		pg_assert_contains('pg_email_lists_shown($answers_where)', $source, $file . ': the lists');
	}

	$save = _email_answers_source('email_preferences.php');
	pg_assert_contains('$answers_held ? "id = \'" . (int) $contact_id . "\'" : $answers_where)', $save, 'the save picks by it');
	pg_assert_same(1, substr_count($save, ' FROM contacts WHERE " . ($answers_held'), 'one pick');
	pg_assert_false(strpos($save, 'FROM contacts WHERE " . pg_email_address_sql(') !== false, 'none by the address beside it');
}

// A contact that is not known to be the account's own takes no answer.
function test_email_answers_held_contact_takes_none()
{
	$save = _email_answers_source('email_preferences.php');

	pg_assert_contains("if (\$answers_held) { \$answer = array('opt_in' => null, 'lists' => array(), 'ticked_now' => array()); \$contact_groups = array(); }", $save);
	pg_assert_contains('!$answers_held && $sms_drawn', $save, 'nor the SMS one');
}

function test_email_answers_unproven_source()
{
	pg_assert_true(in_array('account_unproven', pg_consent_log_sources(), true), 'a consent source');
	pg_assert_false(in_array('account_unproven', pg_consent_log_proving_sources(), true), 'proves nothing');
	pg_assert_contains("? 'account' : 'account_unproven'", _email_answers_source('email_preferences.php'), 'the save names it');
}

function test_email_answers_sign_up_writes_its_own_contact()
{
	$register = _email_answers_function('includes/fn/auth.php', 'pg_member_register');
	pg_assert_true($register !== '', 'found');
	pg_assert_false(strpos($register, 'UPDATE contacts') !== false, 'no other contact is written');

	$activate = _email_answers_function('includes/fn/auth.php', 'pg_member_activate_write');
	pg_assert_contains('if ($address_proven && ($contact_opt_in !== \'\'))', $activate, 'a membership: with a confirmed address only');
}
