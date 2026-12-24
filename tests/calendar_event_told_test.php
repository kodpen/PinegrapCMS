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

// Edit Event opened from the event's page on the site went back there without
// showing how many were told by e-mail and how many could not be.
function test_calendar_event_saved_from_the_site_shows_who_was_told()
{
	$none = array('notices' => array(), 'warnings' => array());

	pg_assert_same('/etkinlik?id=3', pg_calendar_event_saved_return('/etkinlik?id=3', $none));
	pg_assert_same('', pg_calendar_event_saved_return('/etkinlik?id=3', array('warnings' => array('x')) + $none));
	pg_assert_same('', pg_calendar_event_saved_return('/etkinlik?id=3', array('notices' => array('x')) + $none));
	pg_assert_same('', pg_calendar_event_saved_return('', $none));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_calendar_event.php');
	pg_assert_true(strpos($source, "pg_calendar_event_saved_return(\$send_to, \$reserved_words)") !== false);
}

// A user who may not publish read only "created successfully": the event never
// reached the site and nothing said that somebody else has to publish it.
function test_calendar_event_created_without_the_right_to_publish_says_so()
{
	pg_assert_true(pg_calendar_event_draft_text(array('role' => 3, 'publish_calendar_events' => false)) !== '');
	pg_assert_same('', pg_calendar_event_draft_text(array('role' => 3, 'publish_calendar_events' => 'yes')));
	pg_assert_same('', pg_calendar_event_draft_text(array('role' => 2, 'publish_calendar_events' => false)));

	foreach (array('add', 'duplicate') as $screen) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen . '_calendar_event.php');
		pg_assert_true(strpos($source, 'pg_calendar_event_draft_text($user)') !== false, $screen);
	}
}
