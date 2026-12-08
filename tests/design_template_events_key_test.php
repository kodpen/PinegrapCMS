<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a design template's `events` key
 * (includes/fn/design_template_events.php): the key's shape, the reader's
 * date order, the dates counted from the day of publishing, the items the
 * Publish sheet lists and the set-up's place after the bookings.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');

// A right key, changed by $change.
function design_template_events_key_test_tpl($change = array())
{
	$events = array(
		'calendar' => 'Events',
		'items'    => array(
			array('name' => 'Concert', 'day' => 14, 'start' => '20:00', 'minutes' => 150),
			array('name' => 'Open day', 'day' => 3, 'start' => '10:00', 'minutes' => 240, 'description' => 'Doors open.'),
			array('name' => 'Talk', 'day' => 3, 'start' => '09:30', 'minutes' => 60),
		),
	);

	return array('name' => 'Hall', 'features' => array('calendars'), 'events' => array_replace($events, $change));
}

function test_design_template_events_key_shipped_templates()
{
	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	pg_assert_true(is_array($files) && count($files) > 0, 'the shipped templates are found');
	foreach ($files ? $files : array() as $file) {
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl) || !isset($tpl['events'])) {
			continue;
		}
		$id = basename($file, '.php');
		pg_assert_same(array(), pg_design_template_events_problems($tpl), $id . ': the events key has the right shape');
		pg_assert_true(in_array('calendars', pg_design_template_features($tpl), true), $id . ': a template with events switches Calendars on');
	}
}

function test_design_template_events_key_shape_refused()
{
	pg_assert_same(array(), pg_design_template_events_problems(array('name' => 'x')), 'no key, nothing wrong');
	pg_assert_same(array(), pg_design_template_events_problems(design_template_events_key_test_tpl()), 'a right key');
	pg_assert_same(array('events is not a list'), pg_design_template_events_problems(array('events' => 'yes')));

	$wrong = function ($change) {
		return count(pg_design_template_events_problems(design_template_events_key_test_tpl($change))) > 0;
	};
	$one = function ($item) {
		return array('items' => array($item + array('name' => 'A', 'day' => 1, 'start' => '10:00', 'minutes' => 60)));
	};
	pg_assert_false($wrong($one(array())), 'one right event');
	pg_assert_true($wrong(array('calendar' => '')), 'no calendar name');
	pg_assert_true($wrong(array('calendar' => str_repeat('a', 101))), 'a calendar name too long');
	pg_assert_true($wrong(array('items' => array())), 'no event');
	pg_assert_true($wrong(array('items' => array('a' => array('name' => 'A', 'day' => 1, 'start' => '10:00', 'minutes' => 60)))), 'events keyed by name');
	pg_assert_true($wrong($one(array('name' => ''))), 'an empty name');
	pg_assert_true($wrong($one(array('day' => -1))), 'a day before publishing');
	pg_assert_true($wrong($one(array('day' => 366))), 'a day past a year');
	pg_assert_true($wrong($one(array('day' => '3'))), 'a day as text');
	pg_assert_true($wrong($one(array('start' => '24:00'))), 'an hour past 23');
	pg_assert_true($wrong($one(array('start' => '9:00'))), 'a start without its leading zero');
	pg_assert_true($wrong($one(array('minutes' => 10))), 'too short');
	pg_assert_true($wrong($one(array('minutes' => 1441))), 'too long');
	pg_assert_true($wrong($one(array('description' => str_repeat('a', 256)))), 'a description too long');
	pg_assert_true($wrong($one(array('price' => 0))), 'an unknown event key');
	pg_assert_true($wrong(array('extra' => 1)), 'an unknown key');
}

function test_design_template_events_key_reader()
{
	$events = pg_design_template_events(design_template_events_key_test_tpl());
	pg_assert_same('Events', $events['calendar'], 'the calendar name');
	pg_assert_same(array('Talk', 'Open day', 'Concert'), array_column($events['items'], 'name'), 'in date order, then start time');
	pg_assert_same('Doors open.', $events['items'][1]['description'], 'the description');
	pg_assert_same('', $events['items'][0]['description'], 'no description, empty');
	pg_assert_same(array('calendar' => '', 'items' => array()), pg_design_template_events(array('events' => array('calendar' => 'x'))), 'a wrong key gives nothing');
}

function test_design_template_events_key_times()
{
	$now = mktime(15, 42, 7, 12, 8, 2026);
	pg_assert_same(array('2026-12-11 09:30:00', '2026-12-11 10:30:00'), pg_design_template_event_times(array('day' => 3, 'start' => '09:30', 'minutes' => 60), $now), 'three days after publishing, at its time');
	pg_assert_same(array('2026-12-31 23:00:00', '2027-01-01 01:00:00'), pg_design_template_event_times(array('day' => 23, 'start' => '23:00', 'minutes' => 120), $now), 'an end past midnight and the year');
	pg_assert_same(array('2026-12-08 18:00:00', '2026-12-08 18:15:00'), pg_design_template_event_times(array('day' => 0, 'start' => '18:00', 'minutes' => 15), $now), 'day 0 is the day of publishing');
}

function test_design_template_events_key_items_and_setup()
{
	$now = mktime(12, 0, 0, 12, 8, 2026);
	$items = pg_design_template_events_items(pg_design_template_events(design_template_events_key_test_tpl()), $now);
	pg_assert_same(4, count($items), 'the calendar, then one item an event');
	pg_assert_same('events', $items[0]['setup'], 'its set-up');
	pg_assert_same('calendar', $items[0]['key'], 'the calendar first');
	pg_assert_same('Events', $items[0]['label'], 'the calendar\'s name');
	pg_assert_same('Talk', $items[1]['label'], 'the first event');
	pg_assert_same('2026-12-11 09:30', $items[1]['line'], 'its date and time');
	pg_assert_same(array(), pg_design_template_events_items(array('calendar' => '', 'items' => array()), $now), 'nothing to make');

	$setups = pg_design_template_publish_setups();
	pg_assert_same($setups['events']['note'], pg_design_template_publish_note($items), 'the events\' note');
	pg_assert_same('pg_design_template_events_run', $setups['events']['run'], 'its run');
}
