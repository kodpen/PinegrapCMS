<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A plan item and a status an assistant proposes hold, on their card, what
 * will be written: a time that would be dropped is refused, the hour an item
 * starts at when none is named stands on the card, a status ends at the moment
 * meant whatever zone the person lives in, and shows one end
 * (tests/helpers/table_row_change_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_ai_day_kinds_sent_test_run($scene)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/table_row_change_run.php') . ' ' . escapeshellarg('global $world; ' . $scene) . ' 2>&1', $lines);
	$text = implode("\n", $lines);
	$run = json_decode($text, true);

	return is_array($run) ? $run['out'] : $text;
}

function test_a_proposed_whole_day_item_takes_no_time_in_silence()
{
	foreach (array('"kind" => "leave", "start_time" => "14:00", "end_time" => "18:00"', '"all_day" => true, "start_time" => "14:00"', '"kind" => "holiday", "end_time" => "12:00"') as $fields) {
		pg_assert_same('changes[0]: A whole-day item takes no start or end time.', workspace_ai_day_kinds_sent_test_run('return propose_new("plan_item", array("start_date" => "2027-01-05", ' . $fields . '));'), $fields);
	}

	pg_assert_same(array('kind' => 'leave', 'start_date' => '2027-01-05'), workspace_ai_day_kinds_sent_test_run('return propose_new("plan_item", array("kind" => "leave", "start_date" => "2027-01-05"));'), 'a leave without a time');
}

function test_a_proposed_item_shows_the_hour_it_will_start_at()
{
	$kept = workspace_ai_day_kinds_sent_test_run('return propose_new("plan_item", array("title" => "Weekly", "start_date" => "2027-01-05"));');
	pg_assert_same('09:00', $kept['start_time'] ?? null, 'what the save takes when none is named');

	$kept = workspace_ai_day_kinds_sent_test_run('return propose_new("plan_item", array("title" => "Weekly", "start_date" => "2027-01-05", "start_time" => "14:00"));');
	pg_assert_same('14:00', $kept['start_time'] ?? null, 'the one named stays');

	$kept = workspace_ai_day_kinds_sent_test_run('return propose_new("plan_item", array("title" => "Weekly", "start_date" => "2027-01-05", "start_time" => ""));');
	pg_assert_same('09:00', $kept['start_time'] ?? null, 'an empty time is none');
}

// 15:00 in Istanbul is 07:00 in New York: the save reads the time in the
// person's zone.
function test_a_proposed_status_ends_at_the_moment_meant()
{
	$until = function ($value) {
		return workspace_ai_day_kinds_sent_test_run('return propose_new("own_status", array("kind" => "busy", "until" => "' . $value . '"));')['until'] ?? null;
	};

	pg_assert_same('2027-01-05 07:00:00', $until('2027-01-05T15:00:00+03:00'), 'a moment as the reading tools tell it');
	pg_assert_same('2027-01-05 07:00:00', $until('2027-01-05T12:00:00Z'), 'the same moment in UTC');
	pg_assert_same('2027-01-05 15:00:00', $until('2027-01-05 15:00'), 'a time without an offset is the person\'s own');
}

function test_a_proposed_status_shows_only_what_will_be_set()
{
	pg_assert_same(array('kind' => 'busy', 'until' => '2027-01-05 15:00:00'), workspace_ai_day_kinds_sent_test_run('return propose_new("own_status", array("kind" => "busy", "end" => "1h", "until" => "2027-01-05 15:00"));'), 'the chosen time stands instead of the end');
	pg_assert_same(array('kind' => 'clear'), workspace_ai_day_kinds_sent_test_run('return propose_new("own_status", array("kind" => "clear", "note" => "Lunch", "end" => "1h"));'), 'a cleared status has no note and no end');
}
