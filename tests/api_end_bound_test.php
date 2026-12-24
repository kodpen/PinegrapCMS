<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's end bounds: a date-only `to` / `*_to`
 * parameter counts to the end of that day in the site's time zone, a value
 * with a time stays that moment.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/time.php');

function test_api_end_bound_names()
{
	pg_assert_true(api_param_is_end_bound('to'), 'to');
	pg_assert_true(api_param_is_end_bound('date_to'), 'date_to');
	pg_assert_true(api_param_is_end_bound('issued_to'), 'issued_to');
	pg_assert_true(!api_param_is_end_bound('from'), 'from');
	pg_assert_true(!api_param_is_end_bound('updated_since'), 'updated_since');
	pg_assert_true(!api_param_is_end_bound('created_before'), 'created_before is exclusive, not a day');
	pg_assert_true(!api_param_is_end_bound('starts_before'), 'starts_before');
	pg_assert_true(!api_param_is_end_bound('total'), 'a name merely ending in to');
}

function test_api_end_bound_date_only_counts_the_whole_day_in_the_site_zone()
{
	$zone = date_default_timezone_get();

	date_default_timezone_set('Europe/Istanbul');

	$end = api_time_parse_end_bound('2026-10-20');
	$exact = api_time_parse_end_bound('2026-10-20T18:21:00+03:00');
	$midnight = api_time_parse_end_bound('2026-10-20T00:00:00+03:00');
	$stamp = api_time_parse_end_bound('1760000000');
	$bad = api_time_parse_end_bound('not a day');
	$empty = api_time_parse_end_bound('');

	date_default_timezone_set('America/New_York');

	// A day with a clock change still ends at its own 23:59:59.
	$dst = api_time_parse_end_bound('2026-11-01');

	date_default_timezone_set($zone);

	pg_assert_same(gmmktime(20, 59, 59, 10, 20, 2026), $end, '23:59:59 Istanbul');
	pg_assert_same(gmmktime(15, 21, 0, 10, 20, 2026), $exact, 'a time stays that moment');
	pg_assert_same(gmmktime(21, 0, 0, 10, 19, 2026), $midnight, 'an explicit midnight stays midnight');
	pg_assert_same(1760000000, $stamp, 'a unix stamp stays');
	pg_assert_same(null, $bad, 'unreadable');
	pg_assert_same(null, $empty, 'empty');
	pg_assert_same(gmmktime(4, 59, 59, 11, 2, 2026), $dst, '23:59:59 EST after the change');
}

// The parameter reader applies it to every end-bound datetime, in one place.
function test_api_router_reads_end_bounds_through_the_helper()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/router.php');

	pg_assert_true((bool)preg_match("/case 'datetime':\s*(?:\/\/[^\n]*\s*)*\\\$parsed = api_param_is_end_bound\(\\\$name\) \? api_time_parse_end_bound\(\\\$raw\) : api_time_parse\(\\\$raw\);/", $source), 'datetime case');

	$bootstrap = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/bootstrap.php');

	pg_assert_true(strpos($bootstrap, "require_once(\$pg_api_directory . '/time.php');") !== false, 'loaded by the API entry');
}

function test_api_time_parse_takes_only_the_documented_forms()
{
	$zone = date_default_timezone_get();

	date_default_timezone_set('Europe/Istanbul');

	$day = api_time_parse('2099-12-31');
	$basic_day = api_time_parse('20991231');
	$basic_end = api_time_parse_end_bound('20991231');
	$basic_time = api_time_parse('20261020T182100Z');
	$offset = api_time_parse('2026-10-20T18:21:00.5+0300');
	$no_zone = api_time_parse('2026-10-20 18:21');

	date_default_timezone_set($zone);

	pg_assert_same(gmmktime(21, 0, 0, 12, 30, 2099), $day, 'a day is its 00:00 in the site zone');
	pg_assert_same($day, $basic_day, 'eight digits are a basic ISO day, not a 1970 stamp');
	pg_assert_same(gmmktime(20, 59, 59, 12, 31, 2099), $basic_end, 'a basic day as an end bound counts whole');
	pg_assert_same(gmmktime(18, 21, 0, 10, 20, 2026), $basic_time, 'basic day and time in UTC');
	pg_assert_same(gmmktime(15, 21, 0, 10, 20, 2026), $offset, 'fraction and +hhmm offset');
	pg_assert_same(gmmktime(15, 21, 0, 10, 20, 2026), $no_zone, 'no zone is the site zone');
	pg_assert_same(1760000000, api_time_parse('1760000000'), 'a unix stamp');

	foreach (array('2026-02-30', '2026-13-01', 'next monday', 'tomorrow', '+1 day', 'abc', '2026-1020',
		'2026-10-20T25:00', '2026-10-20T18:60', '2026-10-20T18:21:00+15:00', '20260230', '') as $bad) {
		pg_assert_same(null, api_time_parse($bad), 'refused: ' . $bad);
		pg_assert_same(null, api_time_parse_end_bound($bad), 'refused as an end bound: ' . $bad);
	}
}

// Date.now() in JavaScript is a timestamp in milliseconds. Read as seconds it
// named a day of the year 58967, which a date column keeps as 0000-00-00.
function test_api_time_parse_refuses_a_moment_past_the_year_9999()
{
	$zone = date_default_timezone_get();

	foreach (array('UTC', 'Europe/Istanbul', 'America/New_York') as $site_zone) {
		date_default_timezone_set($site_zone);

		$last = api_time_parse_end_bound('9999-12-31');
		$last_day = ($last === null) ? '' : date('Y-m-d H:i:s', $last);
		$last_stamp = api_time_parse((string)$last);
		$read = array();

		foreach (array('1798675200000', '1798675200000000', '99999999999999999999999', (string)((int)$last + 1)) as $far) {
			$read[$far] = array(api_time_parse($far), api_time_parse_end_bound($far));
		}

		date_default_timezone_set($zone);

		pg_assert_same('9999-12-31 23:59:59', $last_day, $site_zone . ': the last day is read');
		pg_assert_same($last, $last_stamp, $site_zone . ': its last second as a unix stamp');

		foreach ($read as $far => $values) {
			pg_assert_same(array(null, null), $values, $site_zone . ': refused: ' . $far);
		}
	}

	date_default_timezone_set('Europe/Istanbul');

	// Already the year 10000 in the site's zone.
	$zoned = api_time_parse('9999-12-31T23:30:00Z');

	date_default_timezone_set($zone);

	pg_assert_same(null, $zoned, 'a written time past the last day of the site zone');
}

// A + written into an address as it is arrives as a space, so
// updated_since=2026-10-20T18:21:00+03:00 was refused as no date. A space
// before hh:mm that follows a time can only be that +.
function test_api_time_parse_reads_a_plus_the_address_turned_into_a_space()
{
	$moment = gmmktime(15, 21, 0, 10, 20, 2026);

	pg_assert_same($moment, api_time_parse('2026-10-20T18:21:00 03:00'), 'extended form');
	pg_assert_same($moment, api_time_parse('2026-10-20T18:21:00.123 03:00'), 'a fraction of a second');
	pg_assert_same($moment, api_time_parse('20261020T182100 0300'), 'basic form');
	pg_assert_same($moment, api_time_parse_end_bound('2026-10-20 18:21 03:00'), 'an end bound');
	pg_assert_same(null, api_time_parse('2026-10-20 03:00 99:00'), 'no zone is that far');
	pg_assert_same(null, api_time_parse('2026-10-20T18:21:00 03'), 'two digits alone are no zone');
	pg_assert_same(api_time_parse('2026-10-20T03:00'), api_time_parse('2026-10-20 03:00'), 'a day and a time stay that');
}
