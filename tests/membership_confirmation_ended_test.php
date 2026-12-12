<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An expired membership can still be activated; the confirmation screen and
 * the staff notice of the activation then say that the membership has ended,
 * with the same rule as the contact's Ended pill (pg_membership_ended()):
 * the last day still counts, and a lifetime membership has no date.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_membership_ended_rule()
{
	pg_assert_true(pg_membership_ended('2026-12-11', '2026-12-12'), 'the day after the last day');
	pg_assert_same(false, pg_membership_ended('2026-12-12', '2026-12-12'), 'the last day still counts');
	pg_assert_same(false, pg_membership_ended('0000-00-00', '2026-12-12'), 'a stored lifetime membership');
	pg_assert_same(false, pg_membership_ended('', '2026-12-12'), 'a lifetime membership left blank');
	pg_assert_same(false, pg_membership_ended(null, '2026-12-12'), 'no date');
}

function test_membership_confirmation_says_an_expired_membership_ended()
{
	$notice = pg_membership_confirmation_ended_notice('M100', '2026-12-11', '2026-12-12');
	$date = prepare_form_data_for_output('2026-12-11', 'date', false);
	pg_assert_true($notice !== '', 'an expired membership gets the line');
	pg_assert_true(strpos($notice, h(lang(array(
		'string' => 'The account is open, but its membership ended on {var:1}. Member pages stay closed until the membership is renewed.',
		'vars'   => $date)))) !== false, 'the line names the date it ended');
}

function test_membership_confirmation_last_day_and_lifetime_say_nothing()
{
	pg_assert_same('', pg_membership_confirmation_ended_notice('M100', '2026-12-12', '2026-12-12'), 'the last day');
	pg_assert_same('', pg_membership_confirmation_ended_notice('M100', '0000-00-00', '2026-12-12'), 'a lifetime membership');
	pg_assert_same('', pg_membership_confirmation_ended_notice('', '2026-12-11', '2026-12-12'), 'no member id');
}

function test_membership_confirmation_content_reads_the_contact()
{
	// The screen and the staff notice both print this content.
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/get_membership_confirmation_screen_content.php');
	pg_assert_true(strpos($source, 'pg_membership_confirmation_ended_notice(') !== false, 'the content adds the line');
	pg_assert_true(strpos($source, 'contacts.expiration_date') !== false, 'the content reads the expiration date');
}
