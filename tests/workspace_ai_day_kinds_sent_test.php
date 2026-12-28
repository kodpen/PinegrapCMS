<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A plan item an assistant proposes holds, on its card, what will be
 * written: a time that would be dropped is refused, the hour an item starts
 * at when none is named stands on the card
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
