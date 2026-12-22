<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for calendar events in the site translation: which texts of an event
 * are read, which calendars the translatable pages show, which events are
 * over, the group and the scope of a save, where the texts are drawn, and
 * which saves open a job (never a visitor's).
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

// The place as the pages print it: the rooms, then the typed place. The
// translation reads the same line, so the two are built in one function.
function test_calendar_event_place_is_one_line()
{
	pg_assert_same('Main hall, Room 2, Side door', pg_calendar_event_place(array('Main hall', 'Room 2'), 'Side door'));
	pg_assert_same('Main hall', pg_calendar_event_place(array('Main hall'), ''));
	pg_assert_same('Garden', pg_calendar_event_place(array(), 'Garden'));
	pg_assert_same('Garden', pg_calendar_event_place(array(null, ''), 'Garden'), 'a deleted room gives no name');
	pg_assert_same('', pg_calendar_event_place(array(), ''));
}
