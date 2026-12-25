<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for records whose planned moment has come
 * (includes/fn/record_live_time.php): which fields the lists compare with
 * now, which stored values were passed between two looks of the general job,
 * and that kept pages are made old only then. The look runs in a namespace
 * whose database functions are the stand-ins below.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_live_time.php');

function _record_live_filter($field, $operator, $dynamic, $value = '')
{
	return array('field' => $field, 'operator' => $operator, 'value' => $value, 'dynamic_value' => $dynamic);
}

// The start and the end of a plan both count; a fixed value, another
// operator and another dynamic value read no clock.
function test_record_live_fields_compared_with_now()
{
	pg_assert_same(
		array('now' => array('publish_date' => true, 'until' => true), 'day' => array('last_day' => true)),
		pg_record_live_fields(array(
			_record_live_filter('Publish_Date', 'is less than or equal to', 'current date and time'),
			_record_live_filter('until', 'is greater than', 'current date and time'),
			_record_live_filter('last_day', 'is greater than or equal to', 'current date'),
			_record_live_filter('publish_date', 'is greater than or equal to', '', '2000-01-01 00:00:00'),
			_record_live_filter('fixed', 'is less than', 'current date', '2026-01-01'),
			_record_live_filter('equal', 'is equal to', 'current date'),
			_record_live_filter('recent', 'is greater than', 'days ago'),
			'not a filter',
		)));

	pg_assert_same(array('now' => array(), 'day' => array()), pg_record_live_fields(null));
}

// A stored minute falls into exactly one of two looks that follow each other,
// also when the look falls on the minute itself.
function test_record_live_spans_hold_each_minute_once()
{
	$minute = strtotime('2026-12-23 09:00:00');
	$holds = function ($from, $to, $kind, $value) {
		$spans = pg_record_live_spans($from, $to);

		return isset($spans[$kind]) && (strcmp($value, $spans[$kind][0]) > 0) && (strcmp($value, $spans[$kind][1]) <= 0);
	};

	pg_assert_true($holds($minute - 30, $minute + 30, 'now', '2026-12-23 09:00'));
	pg_assert_false($holds($minute + 30, $minute + 90, 'now', '2026-12-23 09:00'), 'not again');
	pg_assert_true($holds($minute - 60, $minute, 'now', '2026-12-23 09:00'), 'the look on the minute');
	pg_assert_false($holds($minute, $minute + 60, 'now', '2026-12-23 09:00'), 'once');
	pg_assert_true($holds($minute - 3 * 86400, $minute + 86400, 'now', '2026-12-23 09:00'), 'the server was off');
}

function test_record_live_spans_of_a_day_turn_at_midnight()
{
	$midnight = strtotime('2026-12-23 00:00:00');

	pg_assert_same(array('2026-12-21', '2026-12-23'), pg_record_live_spans($midnight - 30, $midnight + 30)['day']);
	pg_assert_false(isset(pg_record_live_spans($midnight, $midnight + 60)['day']), 'the same day');
	pg_assert_same(array(), pg_record_live_spans($midnight, $midnight), 'no time between');
	pg_assert_same(array(), pg_record_live_spans($midnight + 60, $midnight), 'the clock was set back');
}

// A closing date is the last day a record is shown ("closing date is at least
// the current date"): the record comes off when the day after begins, so the
// day that ended is asked for beside the one that begins.
function test_record_live_spans_hold_the_last_day_that_ended()
{
	$midnight = strtotime('2026-12-26 00:00:00');
	$span = pg_record_live_spans($midnight - 30, $midnight + 30)['day'];
	$holds = function ($value) use ($span) {
		return (strcmp($value, $span[0]) > 0) && (strcmp($value, $span[1]) <= 0);
	};

	pg_assert_true($holds('2026-12-25'), 'closed when the 25th ended');
	pg_assert_true($holds('2026-12-26'), 'begins on the 26th');
	pg_assert_false($holds('2026-12-24'));
	pg_assert_false($holds('2026-12-27'));

	// The first of a month, and the day a clock change makes 23 hours long.
	pg_assert_same('2026-12-30', pg_record_live_spans(strtotime('2026-12-31 23:59:30'), strtotime('2027-01-01 00:00:30'))['day'][0]);
	pg_assert_same('2026-03-28', pg_record_live_spans(strtotime('2026-03-29 23:59:30'), strtotime('2026-03-30 00:00:30'))['day'][0]);
}

function _record_live_look($from, $fields, $found)
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		eval('namespace PgTestRecordLive;
			class Calls { public static $from; public static $fields; public static $found; public static $asked; public static $bumps; public static $saved; }
			function pg_config_text($name) { return Calls::$from; }
			function pg_config_text_save($name, $value) { Calls::$saved = $value; }
			function pg_record_live_field_ids() { return Calls::$fields; }
			function pg_page_cache_bump() { Calls::$bumps++; }
			function e($value) { return addslashes($value); }
			function db_value($sql) { Calls::$asked[] = $sql; return Calls::$found; }
			function pg_record_live_spans($from, $now) { return \pg_record_live_spans($from, $now); }
			' . pg_test_function_source('pg_record_live_run'));
	}

	$calls = '\PgTestRecordLive\Calls';
	$calls::$from = $from;
	$calls::$fields = $fields;
	$calls::$found = $found;
	$calls::$asked = array();
	$calls::$bumps = 0;
	$calls::$saved = null;

	return \PgTestRecordLive\pg_record_live_run(strtotime('2026-12-23 09:00:30'));
}

function test_record_live_run_makes_kept_pages_old_once()
{
	$now = strtotime('2026-12-23 09:00:30');
	$fields = array('now' => array(366 => true), 'day' => array());

	pg_assert_true(_record_live_look((string) ($now - 60), $fields, '727'), 'a moment passed');
	pg_assert_same(1, \PgTestRecordLive\Calls::$bumps);
	pg_assert_same((string) $now, \PgTestRecordLive\Calls::$saved);
	pg_assert_contains('forms.complete = 1', \PgTestRecordLive\Calls::$asked[0], 'a record saved for later is on no page');

	pg_assert_false(_record_live_look((string) ($now - 60), $fields, ''), 'none passed');
	pg_assert_same(0, \PgTestRecordLive\Calls::$bumps);

	pg_assert_false(_record_live_look('', $fields, '727'), 'the first look only remembers the time');
	pg_assert_same(array(), \PgTestRecordLive\Calls::$asked);
	pg_assert_same((string) $now, \PgTestRecordLive\Calls::$saved);

	pg_assert_false(_record_live_look((string) ($now - 60), array('now' => array(), 'day' => array()), '727'), 'no list compares with now');
	pg_assert_same(null, \PgTestRecordLive\Calls::$saved, 'nothing is written');
}

function test_record_live_run_is_part_of_the_general_job()
{
	pg_assert_contains('pg_record_live_run()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php'));
}
