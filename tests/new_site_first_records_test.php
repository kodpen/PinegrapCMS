<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the screens a new site's owner meets before the first record of
 * a kind exists: a new booking with nothing to book, the calendar view with
 * no calendar, the product list after the first product, a volunteer
 * programme opened without its id, and the figures that spoke of records
 * that are not there (Work Calendar, SEO health).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A screen's source from the first mark to the next one.
function new_site_first_records_test_part($file, $from, $to)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, $from);

	pg_assert_true($start !== false, $file . ': ' . $from);

	$end = strpos($source, $to, (int) $start + strlen($from));

	return substr($source, (int) $start, ($end === false) ? null : ($end - (int) $start));
}

// With nothing to book the screen says where a service and a staff member are
// added, with the button only for a reader who may open those settings.
function test_new_site_first_records_new_booking_leads_to_the_booking_settings()
{
	$part = new_site_first_records_test_part('edit_booking.php', '$no_staff = ', 'pg_page_shell(');

	pg_assert_true(strpos($part, "pg_settings_may_open('bookings', \$user)") !== false, 'the reader may open them');
	pg_assert_true(strpos($part, "pg_settings_link('bookings')") !== false, 'the address');
}
