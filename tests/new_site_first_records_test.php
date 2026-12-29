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

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/seo.php');

// A screen's source from the first mark to the next one.
function new_site_first_records_test_part($file, $from, $to)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, $from);

	pg_assert_true($start !== false, $file . ': ' . $from);

	$end = strpos($source, $to, (int) $start + strlen($from));

	return substr($source, (int) $start, (($end === false) ? strlen($source) : $end) - (int) $start);
}

// With nothing to book the screen says where a service and a staff member are
// added, with the button only for a reader who may open those settings.
function test_new_site_first_records_new_booking_leads_to_the_booking_settings()
{
	$part = new_site_first_records_test_part('edit_booking.php', '$no_staff = ', 'pg_page_shell(');

	pg_assert_true(strpos($part, "pg_settings_may_open('bookings', \$user)") !== false, 'the reader may open them');
	pg_assert_true(strpos($part, "pg_settings_link('bookings')") !== false, 'the address');
}

// An event is posted to a calendar: with none the view offers the calendar,
// not the event form, which cannot be saved.
function test_new_site_first_records_calendar_view_offers_the_calendar_first()
{
	$part = new_site_first_records_test_part('calendars.php', '$output_no_calendar = ', 'pg_page_shell(');

	pg_assert_true(strpos($part, 'if (!$calendars)') !== false, 'only with no calendar');
	pg_assert_true(strpos($part, "'add_calendar.php'") !== false, 'the calendar form');
	pg_assert_true(strpos($part, "\$user['role'] < 3") !== false, 'only for those who may add one');
}

// The product list keeps its Variant Sets view for the session; a product
// without variants is not in it.
function test_new_site_first_records_created_product_opens_the_product_view()
{
	$part = new_site_first_records_test_part('add_product.php', "new liveform('view_products')", "\n}");

	pg_assert_true(strpos($part, "/view_products.php?mode=products&filter=all_products'") !== false);
}

// The programme's screen without an id goes to the list's Add programme.
function test_new_site_first_records_programme_without_id_opens_the_list()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_volunteer_programme.php');
	$guard = strpos($source, "if (\$vp === null) {\n    go(\$vp_list . '?add=1');");

	pg_assert_true($guard !== false, 'the guard');
	pg_assert_true($guard < strpos($source, '$vp_kinds = pg_volunteer_programme_kinds($vp);'), 'before the programme is read');
}

// SEO health: "nothing is missing" is said of pages that were looked at.
function test_new_site_first_records_seo_card_says_there_is_no_page()
{
	pg_assert_same(lang('Nothing is missing on the pages.'), pg_dashboard_v2_seo_none(80));
	pg_assert_same(lang('Nothing is missing on the pages.'), pg_dashboard_v2_seo_none(0));
	pg_assert_same(lang('There is no page yet.'), pg_dashboard_v2_seo_none(null));
}
