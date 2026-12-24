<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Calendars screen tells staff after an event is put back,
 * saved from the site's page or created without the right to publish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Unremove said only "unremoved": those who had been told by e-mail that the
// date would not take place stayed away from it.
function test_calendar_event_unremoved_date_names_its_reserved_places()
{
	pg_assert_same('', pg_calendar_event_returned_text(0));
	pg_assert_true(strpos(pg_calendar_event_returned_text(2), '2') !== false);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_calendar_event_exception.php');
	$back = strrpos($source, 'DELETE FROM calendar_event_exceptions');
	$count = strrpos($source, 'pg_calendar_event_places_reserved(');

	// The places of a removed date count as none, so they are read once the date is back.
	pg_assert_true(($back !== false) && ($count > $back), 'the places are read after the date is put back');
	pg_assert_true(strpos($source, 'pg_calendar_event_returned_text(', $back) !== false);
}
