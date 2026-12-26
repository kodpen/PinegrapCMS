<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The date patterns of get_absolute_time(), get_relative_time() and the
 * list period heading per panel language: German writes the day as an
 * ordinal with a full stop and no comma before the year ("Dienstag,
 * 1. Dezember 2026", "Mo., 17. Mai 2021", "31. Okt. – 1. Dez. 2026");
 * Spanish joins the day, the month's full name and the year with "de"
 * ("martes, 1 de diciembre de 2026"); French writes no comma ("mardi 1
 * décembre 2026"); only the month-first order has a comma before the year
 * ("Cuma, 25 Aralık 2026", "Friday, December 25, 2026").
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function date_language_pattern_test_range($start, $stop)
{
	return array(
		'start_month' => date('m', strtotime($start)), 'start_day' => date('d', strtotime($start)), 'start_year' => date('Y', strtotime($start)),
		'stop_month' => date('m', strtotime($stop)), 'stop_day' => date('d', strtotime($stop)), 'stop_year' => date('Y', strtotime($stop)),
	);
}

function test_date_language_german_takes_the_day_dot_in_day_month_order()
{
	pg_assert_true(pg_date_day_dot('de', 'day_month'), 'German, day first');
	pg_assert_same(false, pg_date_day_dot('de', 'month_day'), 'German, month first keeps the chosen order');
	pg_assert_same(false, pg_date_day_dot('tr', 'day_month'), 'Turkish');
	pg_assert_same(false, pg_date_day_dot('en', 'day_month'), 'English');
	pg_assert_same(false, pg_date_day_dot('xx', 'day_month'), 'an unknown code');
}

function test_date_language_german_patterns()
{
	pg_assert_same('l, j. F Y', pg_date_pattern('long', 'day_month', true, 'de'), 'long');
	pg_assert_same('l, j. F', pg_date_pattern('long', 'day_month', false, 'de'), 'long, no year');
	pg_assert_same('D., j. M Y', pg_date_pattern('short', 'day_month', true, 'de'), 'short');
	pg_assert_same('D., j. M', pg_date_pattern('short', 'day_month', false, 'de'), 'short, no year');
	pg_assert_same('j. M Y', pg_date_pattern('plain', 'day_month', true, 'de'), 'plain');

	// The pattern drawn: the English day and month names, as date() writes
	// them before the panel language's names are put in.
	$timestamp = mktime(12, 0, 0, 12, 1, 2026);
	pg_assert_same('Tuesday, 1. December 2026', date(pg_date_pattern('long', 'day_month', true, 'de'), $timestamp), 'long drawn');
	pg_assert_same('Mon., 17. May 2021', date(pg_date_pattern('short', 'day_month', true, 'de'), mktime(12, 0, 0, 5, 17, 2021)), 'short drawn');
}

function test_date_language_english_and_turkish_patterns()
{
	foreach (array('en', 'tr') as $language) {
		pg_assert_same('l, j F Y', pg_date_pattern('long', 'day_month', true, $language), $language . ' long: no comma before the year, day first');
		pg_assert_same('l, j F', pg_date_pattern('long', 'day_month', false, $language), $language . ' long, no year');
		pg_assert_same('l, F j, Y', pg_date_pattern('long', 'month_day', true, $language), $language . ' long, month first');
		pg_assert_same('D j M Y', pg_date_pattern('short', 'day_month', true, $language), $language . ' short');
		pg_assert_same('D M j Y', pg_date_pattern('short', 'month_day', true, $language), $language . ' short, month first');
		pg_assert_same('D j M', pg_date_pattern('short', 'day_month', false, $language), $language . ' short, no year');
		pg_assert_same('j M Y', pg_date_pattern('plain', 'day_month', true, $language), $language . ' plain');
		pg_assert_same('M j Y', pg_date_pattern('plain', 'month_day', true, $language), $language . ' plain, month first');
	}
	pg_assert_same('l, F j, Y', pg_date_pattern('long', 'month_day', true, 'de'), 'German, month first keeps the comma');
}

function test_date_language_german_list_period_heading()
{
	$range = date_language_pattern_test_range('2026-10-31', '2026-12-01');
	pg_assert_same('31. ' . lang('Oct') . ' – 1. ' . lang('Dec') . ' 2026', pg_list_period_heading($range, 'day_month', true, 'de'), 'short, the year once');
	pg_assert_same('31. October 2026 – 1. December 2026', pg_list_period_heading($range, 'day_month', false, 'de'), 'long');
	pg_assert_same('31 ' . lang('Oct') . ' – 1 ' . lang('Dec') . ' 2026', pg_list_period_heading($range, 'day_month', true, 'tr'), 'Turkish kept');
	pg_assert_same(lang('Oct') . ' 31 – ' . lang('Dec') . ' 1, 2026', pg_list_period_heading($range, 'month_day', true, 'de'), 'German, month first kept');
}

function test_date_language_spanish_takes_its_word_in_day_month_order()
{
	pg_assert_same('de', pg_date_of_word('es', 'day_month'), 'Spanish, day first');
	pg_assert_same('', pg_date_of_word('es', 'month_day'), 'Spanish, month first keeps the chosen order');
	foreach (array('de', 'fr', 'tr', 'en', 'xx') as $language) {
		pg_assert_same('', pg_date_of_word($language, 'day_month'), $language . ' writes no word');
	}
}

function test_date_language_spanish_patterns()
{
	$timestamp = mktime(12, 0, 0, 12, 1, 2026);
	pg_assert_same('Tuesday, 1 de December de 2026', date(pg_date_pattern('long', 'day_month', true, 'es'), $timestamp), 'long');
	pg_assert_same('Tuesday, 1 de December', date(pg_date_pattern('long', 'day_month', false, 'es'), $timestamp), 'long, no year');
	pg_assert_same('Tue 1 Dec 2026', date(pg_date_pattern('short', 'day_month', true, 'es'), $timestamp), 'short: the short month name takes no word');
	pg_assert_same('Tue 1 Dec', date(pg_date_pattern('short', 'day_month', false, 'es'), $timestamp), 'short, no year');
	pg_assert_same('1 Dec 2026', date(pg_date_pattern('plain', 'day_month', true, 'es'), $timestamp), 'plain');
	pg_assert_same('l, F j, Y', pg_date_pattern('long', 'month_day', true, 'es'), 'long, month first');
}

function test_date_language_spanish_dates_built_by_hand()
{
	$range = date_language_pattern_test_range('2026-10-31', '2026-12-01');
	pg_assert_same('31 de October de 2026 – 1 de December de 2026', pg_list_period_heading($range, 'day_month', false, 'es'), 'period, long');
	pg_assert_same('31 ' . lang('Oct') . ' – 1 ' . lang('Dec') . ' 2026', pg_list_period_heading($range, 'day_month', true, 'es'), 'period, short');
	pg_assert_same('October 31, 2026 – December 1, 2026', pg_list_period_heading($range, 'month_day', false, 'es'), 'period, month first');
	pg_assert_same('2 de November de 2026', pg_a11y_statement_date_text('2026-11-02', 'day_month', 'es'), 'accessibility statement');
	pg_assert_same('2. November 2026', pg_a11y_statement_date_text('2026-11-02', 'day_month', 'de'), 'accessibility statement, German kept');
	pg_assert_same('November 2, 2026', pg_a11y_statement_date_text('2026-11-02', 'month_day', 'es'), 'accessibility statement, month first');
}

function test_date_language_french_writes_no_comma_in_day_month_order()
{
	pg_assert_true(pg_date_bare('fr', 'day_month'), 'French, day first');
	pg_assert_same(false, pg_date_bare('fr', 'month_day'), 'French, month first keeps the chosen order');
	foreach (array('de', 'es', 'tr', 'en', 'xx') as $language) {
		pg_assert_same(false, pg_date_bare($language, 'day_month'), $language . ' keeps its commas');
	}
}

function test_date_language_french_patterns()
{
	pg_assert_same('l j F Y', pg_date_pattern('long', 'day_month', true, 'fr'), 'long');
	pg_assert_same('l j F', pg_date_pattern('long', 'day_month', false, 'fr'), 'long, no year');
	pg_assert_same('D j M Y', pg_date_pattern('short', 'day_month', true, 'fr'), 'short');
	pg_assert_same('D j M', pg_date_pattern('short', 'day_month', false, 'fr'), 'short, no year');
	pg_assert_same('j M Y', pg_date_pattern('plain', 'day_month', true, 'fr'), 'plain');
	pg_assert_same('l, F j, Y', pg_date_pattern('long', 'month_day', true, 'fr'), 'long, month first');
}

function test_date_language_french_dates_built_by_hand()
{
	$range = date_language_pattern_test_range('2026-10-31', '2026-12-01');
	pg_assert_same('31 October 2026 – 1 December 2026', pg_list_period_heading($range, 'day_month', false, 'fr'), 'period, long');
	pg_assert_same('31 ' . lang('Oct') . ' – 1 ' . lang('Dec') . ' 2026', pg_list_period_heading($range, 'day_month', true, 'fr'), 'period, short');
	pg_assert_same('2 November 2026', pg_a11y_statement_date_text('2026-11-02', 'day_month', 'fr'), 'accessibility statement');
}

function test_date_language_helpers_use_the_pattern()
{
	$core = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
	foreach (array("'l, ' . \$month_and_day_format", "'D ' . \$month_and_day_format", "\$month_and_day_format . ' Y'") as $fixed) {
		pg_assert_same(false, strpos($core, $fixed), 'core.php builds no date pattern of its own: ' . $fixed);
	}
}

// The kept map is that of the software language alone: a held language gets
// its own names, and the software's come back after it.
function test_date_names_follow_a_held_language()
{
	$before = pg_date_names(true);
	pg_assert_same($before, pg_date_names(true), 'the same map again');
	pg_assert_same(lang('May'), $before['May'], 'long May');
	$short = pg_short_month_names();
	$names = pg_date_names(false);
	pg_assert_same($short['May'], $names['May'], 'short May');

	$other = (pg_software_language_spoken() === 'de') ? 'tr' : 'de';
	$held = pg_tr_hold_language($other, function () {
		return pg_date_names(true);
	});
	pg_assert_same(($other === 'de') ? 'Dezember' : 'Aralık', $held['December'], 'the held language');
	pg_assert_same($before, pg_date_names(true), 'the software language again');
}
