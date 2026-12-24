<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of what a member whose membership has ended is told: after the
 * activation on a designed page, on My Account and by an album for members.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_membership_one_year_activation_notice_of_an_ended_membership()
{
	$active = lang('Your membership is active. You are now signed in.');
	$ended = pg_membership_confirmation_ended_notice('M100', '2026-12-11', '2026-12-12');

	pg_assert_same($active, pg_membership_activated_notice(array(), 'M100', '2026-12-12', '2026-12-12'), 'the last day is active');
	pg_assert_same($active, pg_membership_activated_notice(array(), 'M100', '0000-00-00', '2026-12-12'), 'a lifetime membership is active');
	pg_assert_same($ended, pg_membership_activated_notice(array(), 'M100', '2026-12-11', '2026-12-12'), 'an ended one is not called active');

	$cfg = array('confirmation_message' => 'Welcome & hello');
	pg_assert_same('Welcome &amp; hello', pg_membership_activated_notice($cfg, 'M100', '2027-01-01', '2026-12-12'), 'the site\'s own message');
	pg_assert_same($ended . 'Welcome &amp; hello', pg_membership_activated_notice($cfg, 'M100', '2026-12-11', '2026-12-12'), 'the end comes before the site\'s own message');
}

function test_membership_one_year_designed_activation_uses_the_notice()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/membership_entrance.php');

	pg_assert_same(1, substr_count($source, 'pg_membership_activated_notice('), 'a linked membership of a designed page asks about the end');
	pg_assert_contains('pg_membership_activated_notice(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php'), 'and so does an activation');
}

function test_membership_one_year_my_account_marks_an_ended_membership()
{
	foreach (array('my_account.php', 'my_account_system.php') as $template) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . $template);

		pg_assert_same(1, preg_match(
			'/if \(pg_membership_ended\(USER_EXPIRATION_DATE, date\(\'Y-m-d\'\)\)\): \?>\s*\(<\?=h\(lang\(\'Ended\'\)\)\?>\)/', $source),
			$template . ' says that the membership ended');
	}
}

function test_membership_one_year_album_names_the_end()
{
	$message = pg_membership_album_refusal_message('expired', '2026-12-11');
	$date = prepare_form_data_for_output('2026-12-11', 'date', false);

	pg_assert_true(strpos($message, $date) !== false, 'an ended membership is refused with its date');
	pg_assert_same('', pg_membership_album_refusal_message('', '2026-12-11'), 'no refusal, no message');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');
	pg_assert_same(2, substr_count($source, 'output_error(pg_membership_album_refusal_message($membership_refusal, $membership_end), 403)'), 'both layouts refuse with it, as a refusal');
}
