<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names of calendar events that share one
 * (includes/fn/calendar_event_names.php) and for the places that name events:
 * the event choice of a feedback survey, its results by event and the event of
 * a campaign profile, read over an in-memory database
 * (tests/helpers/calendar_event_names_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_names.php');

function calendar_event_names_test_run()
{
	static $run = null;

	if ($run === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/calendar_event_names_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$run = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		pg_assert_true(is_array($run), 'the reads ran: ' . substr($output, 0, 400));
	}

	return $run;
}

function test_calendar_event_names_tell_events_of_one_name_apart()
{
	$event = function ($name, $start, $all_day = 0) {
		return array('name' => $name, 'start_time' => $start, 'all_day' => $all_day);
	};
	$hour = function ($event) {
		return $event['all_day'] ? '' : substr($event['start_time'], 11, 5);
	};
	$date = function ($event) {
		return substr($event['start_time'], 0, 10);
	};

	pg_assert_same(array(1 => 'Aurora, 16:00', 2 => 'Aurora, 20:30', 3 => 'Cobalt'), pg_calendar_event_names(array(
		1 => $event('Aurora', '2026-12-28 16:00:00'),
		2 => $event('Aurora', '2026-12-28 20:30:00'),
		3 => $event('Cobalt', '2026-12-28 20:30:00'),
	), $hour, $date), 'a film shown twice a day; a name that stands alone is left');
	pg_assert_same(array(1 => 'Aurora, 16:00, 2026-12-28', 4 => 'Aurora, 16:00, 2027-01-04', 5 => 'Aurora, 20:30', 7 => 'Yoga, 09:00, 2027-01-04 (#7)', 9 => 'Yoga, 09:00, 2027-01-04 (#9)'), pg_calendar_event_names(array(
		1 => $event('Aurora', '2026-12-28 16:00:00'),
		4 => $event('Aurora', '2027-01-04 16:00:00'),
		5 => $event('Aurora', '2026-12-28 20:30:00'),
		7 => $event('Yoga', '2027-01-04 09:00:00'),
		9 => $event('Yoga', '2027-01-04 09:00:00'),
	), $hour, $date), 'the first date, then the number, where the hour is the same');
	pg_assert_same(array(1 => 'Fair, 2027-05-01', 2 => 'Fair, 2027-06-01', 3 => 'Fair, 10:00'), pg_calendar_event_names(array(
		1 => $event('Fair', '2027-05-01 00:00:00', 1),
		2 => $event('Fair', '2027-06-01 00:00:00', 1),
		3 => $event('Fair', '2027-05-01 10:00:00'),
	), $hour, $date), 'an all-day event has no hour to give');
	pg_assert_same(array(), pg_calendar_event_names(array(), $hour, $date));
}

function test_calendar_event_names_in_the_event_choice_of_a_survey()
{
	pg_assert_same(array(
		2 => 'Aurora, 16:00',
		1 => 'Aurora, 20:30',
		6 => 'Cobalt & Co, 16:00',
		3 => 'Cobalt & Co, 20:30',
		7 => 'Fair, 2027-05-01',
		8 => 'Fair, 2027-06-01',
		4 => 'Yoga, 09:00, 2027-01-04',
		5 => 'Yoga, 09:00, 2027-01-05',
	), calendar_event_names_test_run()['survey'], 'each showing has its own line, the earlier one first');
}

function test_calendar_event_names_in_the_survey_results_by_event()
{
	$run = calendar_event_names_test_run();

	pg_assert_same(array(1 => 'Aurora, 20:30', 2 => 'Aurora, 16:00', 4 => 'Yoga'), $run['report'], 'two showings with answers are two different rows');
	pg_assert_same(array(1 => 'Aurora', 3 => 'Cobalt & Co'), $run['alone'], 'a name shown once is left');
}

function test_calendar_event_names_in_the_event_of_a_campaign_profile()
{
	pg_assert_same(array(
		''  => '-Select {var:1}-',
		2   => 'Aurora, 16:00',
		1   => 'Aurora, 20:30',
		3   => 'Cobalt &amp; Co - Late show',
		7   => 'Fair, 2027-05-01',
		8   => 'Fair, 2027-06-01',
		4   => 'Yoga - Beginners',
		5   => 'Yoga - Advanced',
	), calendar_event_names_test_run()['picker'], 'a description that differs tells enough, an event the user may not see is not compared');
}

function test_calendar_event_names_in_the_campaign_profile_list()
{
	$run = calendar_event_names_test_run();

	pg_assert_same(array(1 => 'Aurora, 20:30', 2 => 'Aurora, 16:00', 3 => 'Cobalt & Co'), $run['profiles'], 'two profiles of two showings read apart; an event that is gone has no name');
	pg_assert_same(array(), $run['none']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_email_campaign_profiles.php');

	pg_assert_same(4, substr_count($source, "\$event_names[(int) \$email_campaign_profile['action_item_id']]"), 'the list and its export both print them');
}
