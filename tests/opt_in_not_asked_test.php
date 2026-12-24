<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_consent_contact_opt_in() in includes/fn/privacy.php: the
 * contacts.opt_in a sign-up or a checkout writes. Where the e-mail box was
 * asked the answer is written; where it was not, an existing contact keeps
 * its own value and a contact made there starts at 0. The second part checks
 * that the member sign-ups, the provider sign-up and the checkout handlers
 * take the value from it.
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

// The box was asked: the answer is written, to a new contact and to an
// existing one alike.
function test_opt_in_not_asked_asked_writes_the_answer()
{
	pg_assert_same('1', pg_consent_contact_opt_in(true, false, '1'), 'existing, ticked');
	pg_assert_same('0', pg_consent_contact_opt_in(true, false, '0'), 'existing, unticked');
	pg_assert_same('1', pg_consent_contact_opt_in(true, true, 1), 'new, ticked');
	pg_assert_same('0', pg_consent_contact_opt_in(true, true, 0), 'new, unticked');
}

// The box was not asked: an existing contact is not written.
function test_opt_in_not_asked_existing_contact_is_left_alone()
{
	pg_assert_same(null, pg_consent_contact_opt_in(false, false, '0'), 'posted 0');
	pg_assert_same(null, pg_consent_contact_opt_in(false, false, '1'), 'posted 1');
	pg_assert_same(null, pg_consent_contact_opt_in(false, false, 1), 'legacy screen, contact already subscribed');
}

// The box was not asked: a contact made there starts at 0, whatever came in
// the post.
function test_opt_in_not_asked_new_contact_starts_at_zero()
{
	pg_assert_same('0', pg_consent_contact_opt_in(false, true, '0'), 'posted 0');
	pg_assert_same('0', pg_consent_contact_opt_in(false, true, '1'), 'posted 1');
	pg_assert_same('0', pg_consent_contact_opt_in(false, true, 1), 'legacy default 1');
}

// Only a 1 is a yes: anything else the box gives is written as 0.
function test_opt_in_not_asked_only_one_is_yes()
{
	pg_assert_same('0', pg_consent_contact_opt_in(true, false, ''), 'empty');
	pg_assert_same('0', pg_consent_contact_opt_in(true, false, null), 'null');
	pg_assert_same('0', pg_consent_contact_opt_in(true, false, array('1')), 'list');
	pg_assert_same('1', pg_consent_contact_opt_in(true, false, true), 'true');
}

// The source of a function in a file, from its declaration to the next one.
function opt_in_not_asked_test_function_source($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 10);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// The member sign-ups take the value from pg_consent_contact_opt_in() with
// the screen's opt_in_asked, and write contacts.opt_in only through it.
function test_opt_in_not_asked_member_sign_ups_use_the_rule()
{
	foreach (array('pg_member_register', 'pg_member_activate_write') as $name) {
		$body = opt_in_not_asked_test_function_source('includes/fn/auth.php', $name);

		pg_assert_true($body !== '', $name . ': found');
		pg_assert_same(1, preg_match("/pg_contact_opt_in_(?:sql|columns)\\(\\s*!empty\\(\\\$opts\\['opt_in_asked'\\]\\)/", $body), $name . ': uses the rule with opt_in_asked');
		pg_assert_same(0, preg_match("/opt_in\\s*=\\s*'\"\\s*\\.\\s*e\\(\\\$opt_in\\)/", $body), $name . ': no write of the posted value');
		pg_assert_same(0, preg_match("/'opt_in'\\s*=>\\s*\\\$opt_in\\b/", $body), $name . ': the new row does not take the posted value');
	}
}

// The provider sign-up opens a new contact with the rule's value for a box
// it never shows.
function test_opt_in_not_asked_provider_sign_up_uses_the_rule()
{
	$body = opt_in_not_asked_test_function_source('includes/fn/signin.php', 'pg_signin_create_member');

	pg_assert_true($body !== '', 'found');
	pg_assert_contains('pg_contact_opt_in_sql(false, true,', $body, 'new contact, box not asked');
	pg_assert_same(0, preg_match("/UPDATE\\s+contacts\\b[^;]*opt_in/s", $body), 'no other contact written');
}

// The checkout handlers write the contact's opt_in from the rule, asked only
// when the screen posted opt_in_displayed 'true'.
function test_opt_in_not_asked_checkouts_use_the_rule()
{
	foreach (array('billing_information.php', 'express_order.php', 'submit_order.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(1, preg_match("/pg_consent_contact_opt_in\\(\\s*\\(\\\$liveform->get_field_value\\('opt_in_displayed'\\)\\s*===\\s*'true'\\)/", $source), $file . ': uses the rule');
		pg_assert_same(0, preg_match("/\"opt_in = '\\\$opt_in', \"|^\\s*opt_in = '\\\$opt_in',\\s*\\n\\s*user = /m", $source), $file . ': the contact does not take the order\'s value');
	}
}
