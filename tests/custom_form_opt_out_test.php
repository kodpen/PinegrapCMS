<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mail opt-out a contact made by a custom form takes over
 * from the other contacts with its address (pg_cf_new_contact_keeps_opt_out(),
 * includes/fn/custom_form.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A contact form sent by an address that turned off all e-mail: the new
// contact stays out of commercial campaigns too.
function test_custom_form_opt_out_new_contact_of_opted_out_address_keeps_it()
{
	pg_assert_true(pg_cf_new_contact_keeps_opt_out(true, false, false, true));
}

// The form asked the opt-in question: the posted answer is the person's.
function test_custom_form_opt_out_asked_question_wins()
{
	pg_assert_false(pg_cf_new_contact_keeps_opt_out(true, true, false, true));
}

// A sign-up to a mailing list is the person asking for mail again.
function test_custom_form_opt_out_sign_up_to_a_list_is_not_kept()
{
	pg_assert_false(pg_cf_new_contact_keeps_opt_out(true, false, true, true));
}

// Nothing to keep: an existing contact (its own value stays), or an address
// no contact turned off.
function test_custom_form_opt_out_nothing_to_keep()
{
	pg_assert_false(pg_cf_new_contact_keeps_opt_out(false, false, false, true), 'existing contact');
	pg_assert_false(pg_cf_new_contact_keeps_opt_out(true, false, false, false), 'address not opted out');
}
