<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the date and the order of a designed form list's RSS items
 * (pg_sw_form_feed_pick(), includes/fn/widgets.php): where the list's
 * filters hold one date field to now, an item is dated by the later of the
 * moment the list first shows the record and the moment it was sent, and the
 * 50 are picked by that date; without such a filter the query and the dates
 * stay as they were.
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

// A record row as the feed's query gives it; $live null when the list has
// no such field.
function form_feed_dates_test_row($id, $submitted, $live = null)
{
	$row = array('id' => $id, 'reference_code' => 'R' . $id, 'submitted_timestamp' => strtotime($submitted));

	return ($live === null) ? $row : $row + array('pg_feed_live_value' => $live);
}

function form_feed_dates_test_rules()
{
	return array(array('is less than or equal to', 'current date and time'));
}

// A post sent on the 18th and planned for the 23rd is dated the 23rd and
// comes before one sent on the 22nd; one sent after its date keeps the day
// it was sent.
function test_form_feed_dates_planned_post_dated_when_it_went_live()
{
	$rows = pg_sw_form_feed_newest(array(
		form_feed_dates_test_row(1, '2026-12-22 10:00:00', '2026-12-22 09:00:00'),
		form_feed_dates_test_row(2, '2026-12-18 10:00:00', '2026-12-23 11:11:00'),
		form_feed_dates_test_row(3, '2026-12-17 10:00:00', '2026-12-17 10:00:00'),
	), form_feed_dates_test_rules(), 50);

	pg_assert_same(array(2, 1, 3), array_column($rows, 'id'), 'the planned post first');
	pg_assert_same(strtotime('2026-12-23 11:11:00'), $rows[0]['feed_timestamp'], 'dated when it went live');
	pg_assert_same(strtotime('2026-12-22 10:00:00'), $rows[1]['feed_timestamp'], 'sent after its date: the day it was sent');
	pg_assert_same('R2', $rows[0]['reference_code'], 'the record is untouched: its guid stays');
}

// Without rules the rows keep the query's own order, ties included, and
// the day they were sent.
function test_form_feed_dates_without_a_live_field_as_before()
{
	$rows = pg_sw_form_feed_newest(array(
		form_feed_dates_test_row(8, '2026-12-22 10:00:00'),
		form_feed_dates_test_row(9, '2026-12-22 10:00:00'),
		form_feed_dates_test_row(7, '2026-12-22 10:00:00'),
	), array(), 50);

	pg_assert_same(array(8, 9, 7), array_column($rows, 'id'));
	pg_assert_same(strtotime('2026-12-22 10:00:00'), $rows[2]['feed_timestamp']);
}

// The two picks can hold one record twice, and give more than the limit.
function test_form_feed_dates_merge_takes_each_record_once_up_to_the_limit()
{
	$planned = form_feed_dates_test_row(5, '2026-12-01 10:00:00', '2026-12-23 09:00:00');
	$rows = pg_sw_form_feed_newest(array(
		form_feed_dates_test_row(6, '2026-12-22 10:00:00', ''),
		form_feed_dates_test_row(4, '2026-12-21 10:00:00', ''),
		$planned,
		$planned,
	), form_feed_dates_test_rules(), 2);

	pg_assert_same(array(5, 6), array_column($rows, 'id'));
}

// The second pick is asked only when the first one is full, and from two
// days before the oldest date already picked: a date shown from the next
// midnight, over a day of 25 hours, is still inside.
function test_form_feed_dates_planned_pick_starts_at_the_oldest_date()
{
	$rows = array(
		array('feed_timestamp' => strtotime('2026-12-22 10:00:00')),
		array('feed_timestamp' => strtotime('2026-12-20 10:00:00')),
	);

	pg_assert_same('', pg_sw_form_feed_planned_from($rows, 3), 'every record is there already');
	pg_assert_same('2026-12-18', pg_sw_form_feed_planned_from($rows, 2));
	pg_assert_same('', pg_sw_form_feed_planned_from(array(), 50), 'no record');
}

// The planned pick looks up the ids by the date field alone, then puts the
// list's own conditions to those records.
function test_form_feed_dates_planned_sql_keeps_the_filters()
{
	$ids = pg_sw_form_feed_planned_sql(366, '2026-12-18', 1766000000);
	pg_assert_contains("form_field_id = '366'", $ids);
	pg_assert_contains(">= '2026-12-18'", $ids);
	pg_assert_contains("forms.submitted_timestamp <= '1766000000'", $ids, 'only those the first pick cannot hold');

	$clause = array('join' => ' LEFT JOIN x ON 1', 'where' => " AND (x.a = 'b')");
	$sql = pg_sw_form_feed_pick_sql(7, $clause, pg_sw_form_feed_planned_extra(array('limit' => 9, 'where' => ' AND (c = 1)'), array('4', 5)));

	pg_assert_contains("forms.page_id = '7'", $sql);
	pg_assert_contains('forms.complete = 1', $sql);
	pg_assert_contains("AND (x.a = 'b') AND (c = 1) AND forms.id IN (4, 5)", $sql);
	pg_assert_contains('ORDER BY pg_feed_live_value DESC', $sql);
	pg_assert_contains('LIMIT 9', $sql);
}

// The rule itself is the flows' and the Fediverse posts' one.
function test_form_feed_dates_one_rule()
{
	pg_assert_contains('ws_flow_records_date(', pg_test_function_source('pg_sw_form_feed_newest'));
	$pick = pg_test_function_source('pg_sw_form_feed_pick');
	pg_assert_contains('ws_flow_records_live_field(', $pick);
	pg_assert_contains('ws_flow_records_live_rules(', $pick);
	pg_assert_contains("(int)\$record['feed_timestamp']", pg_test_function_source('pg_sw_form_feed_parts'), 'an item is dated by the pick');
}
