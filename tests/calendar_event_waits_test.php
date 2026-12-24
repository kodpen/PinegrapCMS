<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bell line of an event that waits for being published
 * (includes/fn/calendar_event_waits.php): which saves make or remove it and
 * who is shown it. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_waits.php');

function test_calendar_event_waits_step()
{
	$author = array('role' => 3, 'publish_calendar_events' => false);
	$editor = array('role' => 3, 'publish_calendar_events' => true);
	$draft = array('published' => '0', 'over' => false);

	pg_assert_same('note', pg_calendar_event_waits_step($draft, $author));
	pg_assert_same('keep', pg_calendar_event_waits_step($draft, $editor));
	pg_assert_same('keep', pg_calendar_event_waits_step($draft, array('role' => 2, 'publish_calendar_events' => false)));
	pg_assert_same('keep', pg_calendar_event_waits_step(array('over' => true) + $draft, $author));
	pg_assert_same('forget', pg_calendar_event_waits_step(array('published' => '1', 'over' => false), $author));
	pg_assert_same('forget', pg_calendar_event_waits_step(null, $author));
}

function test_calendar_event_waits_shown_to_those_who_may_publish()
{
	$draft = array('published' => '0');
	$editor = array('role' => 3, 'publishes' => true, 'manages' => true, 'calendar' => true);

	pg_assert_true(pg_calendar_event_waits_shown($draft, $editor));
	pg_assert_true(pg_calendar_event_waits_shown($draft, array('role' => 2, 'publishes' => false, 'manages' => false, 'calendar' => false)));

	foreach (array('publishes', 'manages', 'calendar') as $right) {
		pg_assert_same(false, pg_calendar_event_waits_shown($draft, array($right => false) + $editor), $right);
	}

	// Published on any screen, or deleted: the line is gone for everybody.
	pg_assert_same(false, pg_calendar_event_waits_shown(array('published' => '1'), $editor));
	pg_assert_same(false, pg_calendar_event_waits_shown(null, $editor));
}

function test_calendar_event_waits_line_leads_to_the_event()
{
	$line = pg_calendar_event_waits_display(array('title' => 'Yoga', 'reference_id' => '7'));
	pg_assert_true(strpos($line['title'], 'Yoga') !== false);
	pg_assert_same('edit_calendar_event.php?id=7', $line['url']);
}

function test_calendar_event_waits_saved_by_every_screen()
{
	foreach (array('add', 'duplicate', 'edit') as $screen) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen . '_calendar_event.php');
		pg_assert_true(strpos($source, 'pg_calendar_event_waits_saved(') !== false, $screen);
	}
}
