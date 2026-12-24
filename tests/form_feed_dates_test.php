<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the date and the order of a form list's RSS items, a designed
 * one's (pg_sw_form_feed_pick(), includes/fn/widgets.php) and a classic one's
 * (get_page.php, pg_form_list_view_live_filter()): where the list's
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

// A classic list's filter row, as form_list_view_filters holds it.
function form_feed_dates_test_filter($field_id, $operator = 'is less than or equal to', $dynamic = 'current date and time', $value = '', $standard = '')
{
	return array('form_field_id' => (string)$field_id, 'standard_field' => $standard, 'operator' => $operator, 'value' => $value, 'dynamic_value' => $dynamic, 'dynamic_value_attribute' => '0');
}

// Which filter of a classic list holds a post planned ahead back: one date
// field of the form against now or today, with no fixed value.
function test_form_feed_dates_classic_live_filter()
{
	$fields = array(
		array('id' => '7', 'name' => 'publish_date', 'type' => 'date and time'),
		array('id' => '8', 'name' => 'day', 'type' => 'date'),
		array('id' => '9', 'name' => 'title', 'type' => 'text box'),
		array('id' => '10', 'name' => 'publish_date', 'type' => 'date'),
	);
	$none = array(0, array());
	$ask = function () use ($fields) {
		return pg_form_list_view_live_filter(func_get_args(), $fields);
	};
	$now = form_feed_dates_test_filter(7);

	pg_assert_same(array(7, array(array('is less than or equal to', 'current date and time'))), $ask($now));
	pg_assert_same(array(8, array(array('is less than', 'current date'))), $ask(form_feed_dates_test_filter(8, 'is less than', 'current date')));
	pg_assert_same(7, $ask($now, form_feed_dates_test_filter(9, 'is equal to', '', 'Live'))[0], 'beside another filter');
	pg_assert_same(2, count($ask($now, form_feed_dates_test_filter(7, 'is less than', 'current date'))[1]), 'two rules on one field');
	pg_assert_same($none, $ask(), 'no filter');
	pg_assert_same($none, $ask(form_feed_dates_test_filter(7, 'is less than or equal to', '', '2026-12-24')), 'a fixed day');
	pg_assert_same($none, $ask(form_feed_dates_test_filter(7, 'is less than or equal to', 'current date and time', '2027-01-01')), 'the fixed value goes before the dynamic one, as in the list');
	pg_assert_same($none, $ask(form_feed_dates_test_filter(7, 'is greater than')), 'an end date');
	pg_assert_same($none, $ask(form_feed_dates_test_filter(7, 'is less than', 'days ago')), 'days ago');
	pg_assert_same($none, $ask(form_feed_dates_test_filter(9)), 'no date field');
	pg_assert_same($none, $ask(form_feed_dates_test_filter(99)), 'a field of no form');
	pg_assert_same($none, $ask(form_feed_dates_test_filter(0, 'is less than', 'current date', '', 'submitted_date_and_time')), 'the day it was sent is the item\'s date already');
	pg_assert_same($none, $ask($now, form_feed_dates_test_filter(8)), 'two date fields');
	pg_assert_same($none, $ask($now, form_feed_dates_test_filter(10)), 'two fields of one name are two');
}

// The two reads and their merge, whoever asks the database: the second read
// is for the ids found, by the date field, and only when the first is full.
function test_form_feed_dates_rows_reads_twice_only_when_full()
{
	$asked = array();
	$read = function ($extra) use (&$asked) {
		$asked[] = $extra;
		return isset($extra['order'])
			? array(form_feed_dates_test_row(5, '2026-12-01 10:00:00', '2026-12-23 09:00:00'))
			: array(form_feed_dates_test_row(6, '2026-12-22 10:00:00', ''), form_feed_dates_test_row(4, '2026-12-21 10:00:00', ''));
	};
	$found = array();
	$ids = function ($sql) use (&$found) {
		$found[] = $sql;
		return array(array('id' => '5'));
	};

	$rows = pg_sw_form_feed_rows(array('limit' => 2), 7, form_feed_dates_test_rules(), $read, $ids);
	pg_assert_same(array(5, 6), array_column($rows, 'id'));
	pg_assert_contains("form_field_id = '7'", $asked[0]['select']);
	pg_assert_contains('forms.id IN (5)', $asked[1]['where']);
	pg_assert_contains("form_field_id = '7'", $found[0]);

	$asked = $found = array();
	pg_assert_same(array(6, 4), array_column(pg_sw_form_feed_rows(array('limit' => 3), 7, form_feed_dates_test_rules(), $read, $ids), 'id'), 'not full');
	pg_assert_same(array(1, 0), array(count($asked), count($found)));

	$asked = $found = array();
	pg_assert_same(array(6, 4), array_column(pg_sw_form_feed_rows(array('limit' => 2), 0, array(), $read, $ids), 'id'), 'no date field');
	pg_assert_same(array(array('limit' => 2)), $asked, 'the one query, with nothing added');
	pg_assert_same(array(), $found);
}

// A value that is no stored date passes the list's text comparison at once
// or never, whatever strtotime() makes of it.
function test_form_feed_dates_value_that_is_no_stored_date()
{
	foreach (array('10:30', '01/05/2027', '1.2.2027', '2027', '2026-1-5', '2026-13-40 10:00:00', '0000-00-00', '') as $value) {
		pg_assert_same(100, ws_flow_records_date(100, $value, form_feed_dates_test_rules()), $value);
	}
	pg_assert_same(strtotime('2026-12-23 09:05:00'), ws_flow_records_date(100, '2026-12-23 09:05', form_feed_dates_test_rules()), 'without seconds');
}

// Both of the classic feed's queries pick through the shared reads, and both
// item writers print the pick's date.
function test_form_feed_dates_classic_feed_uses_the_pick()
{
	$page = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page.php');

	pg_assert_same(2, substr_count($page, 'pg_form_list_view_live_filter($filters_closed ? array() : $filters, $custom_fields)'));
	pg_assert_same(2, substr_count($page, '= pg_sw_form_feed_rows(array(), '));
	pg_assert_same(2, substr_count($page, "\$submitted_form['feed_timestamp']) . '</pubDate>"));
	pg_assert_same(0, substr_count($page, "\$submitted_form['submitted_timestamp']) . '</pubDate>"));
}
