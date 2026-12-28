<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what My calendar says about its days: the range's title and the
 * dashboard's calendars range written as each language writes a day, a plan
 * of several days (no time on its later days, listed once with its span, how
 * many days each time lasts in the plan drawer), the step of a repeating
 * plan's rule, the day menu's row for the Planning Board and the bar's title.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/my_calendar.php');

function workspace_my_calendar_plan_days_script()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_calendar.js');
}

// The names of the months are the active language's; the full stop and the
// word are the language's asked for.
function test_workspace_my_calendar_title_writes_the_day_as_the_language_does()
{
	$week = function ($from, $to, $language) {
		return ws_my_calendar_label(array('view' => 'week', 'from' => $from, 'to' => $to, 'month' => substr($from, 0, 7)), $language);
	};
	$november = lang('November');
	$december = lang('December');
	$january = lang('January');

	foreach (array('en', 'tr', 'fr') as $language) {
		pg_assert_same('21 – 27 ' . $december . ' 2026', $week('2026-12-21', '2026-12-27', $language), $language . ': inside a month');
		pg_assert_same('30 ' . $november . ' 2026 – 6 ' . $december . ' 2026', $week('2026-11-30', '2026-12-06', $language), $language . ': over two months');
		pg_assert_same('28 ' . $december . ' 2026 – 3 ' . $january . ' 2027', $week('2026-12-28', '2027-01-03', $language), $language . ': over two years');
	}

	pg_assert_same('21. – 27. ' . $december . ' 2026', $week('2026-12-21', '2026-12-27', 'de'), 'German: inside a month');
	pg_assert_same('30. ' . $november . ' 2026 – 6. ' . $december . ' 2026', $week('2026-11-30', '2026-12-06', 'de'), 'German: over two months');
	pg_assert_same('28. ' . $december . ' 2026 – 3. ' . $january . ' 2027', $week('2026-12-28', '2027-01-03', 'de'), 'German: over two years');

	pg_assert_same('21 – 27 de ' . $december . ' de 2026', $week('2026-12-21', '2026-12-27', 'es'), 'Spanish: inside a month');
	pg_assert_same('30 de ' . $november . ' de 2026 – 6 de ' . $december . ' de 2026', $week('2026-11-30', '2026-12-06', 'es'), 'Spanish: over two months');
	pg_assert_same('28 de ' . $december . ' de 2026 – 3 de ' . $january . ' de 2027', $week('2026-12-28', '2027-01-03', 'es'), 'Spanish: over two years');

	pg_assert_same($december . ' 2026', ws_my_calendar_label(array('view' => 'month', 'month' => '2026-12'), 'de'), 'a month has no day');
}

function test_workspace_my_calendar_phone_day_title()
{
	$monday = ws_weekday_short_names()[1];
	$december = lang('December');

	pg_assert_same($monday . ' 21 ' . $december . ' 2026', ws_my_calendar_day_title('2026-12-21', 'tr'));
	pg_assert_same($monday . '., 21. ' . $december . ' 2026', ws_my_calendar_day_title('2026-12-21', 'de'), 'German, as pg_date_pattern() writes a short date');
	pg_assert_same($monday . ' 21 de ' . $december . ' de 2026', ws_my_calendar_day_title('2026-12-21', 'es'));
}

function test_dashboard_calendars_range_writes_the_day_as_the_language_does()
{
	$first = strtotime('2026-12-21 00:00:00');
	$december = lang('December');

	pg_assert_same('21 ' . $december, pg_date_day_month($first, false, 'en'));
	pg_assert_same('21 ' . $december, pg_date_day_month($first, false, 'tr'));
	pg_assert_same('21 ' . $december, pg_date_day_month($first, false, 'fr'));
	pg_assert_same('21. ' . $december, pg_date_day_month($first, false, 'de'));
	pg_assert_same('21 de ' . $december, pg_date_day_month($first, false, 'es'));
	pg_assert_same('21 de ' . $december . ' de 2026', pg_date_day_month($first, true, 'es'), 'with the year');

	$card = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/calendars.php');
	pg_assert_contains("\$range = pg_date_day_month(\$first) . ' – ' . pg_date_day_month(\$last);", $card, 'the card asks it for both days');
}

function test_workspace_personal_plans_later_days_continue()
{
	$days = array();

	foreach (array('2026-12-21', '2026-12-22', '2026-12-23') as $date) {
		$days[$date] = array('date' => $date, 'events' => array());
	}

	$days = ws_personal_plans_place($days, array(
		array('id' => 5, 'title' => 'Harvest', 'all_day' => 0, 'starts_at' => strtotime('2026-12-21 09:00'), 'ends_at' => strtotime('2026-12-23 10:00'), 'repeat_frequency' => 'weekly', 'repeat_interval' => 2),
		array('id' => 6, 'title' => 'Late call', 'all_day' => 0, 'starts_at' => strtotime('2026-12-21 22:00'), 'ends_at' => strtotime('2026-12-22 00:00')),
		array('id' => 7, 'title' => 'Fair', 'all_day' => 1, 'starts_at' => strtotime('2026-12-19 00:00'), 'ends_at' => strtotime('2026-12-23 00:00')),
	));
	$first = $days['2026-12-21']['events'];
	$last = $days['2026-12-23']['events'];

	pg_assert_same(array(false, false, true), array_column($first, 'continues'), 'begun on an earlier day');
	pg_assert_same(array('2026-12-23', '2026-12-21', '2026-12-22'), array_column($first, 'last'), 'the last day: midnight is still the day before');
	pg_assert_same(array(5), array_column($last, 'plan_id'));
	pg_assert_same(true, $last[0]['continues']);
	pg_assert_same('10:00', $last[0]['until'], 'the week\'s hours keep where it stands');
	pg_assert_same('00:00', $last[0]['time']);
	pg_assert_same(ws_personal_plan_repeat_label('weekly', 2), $first[0]['repeat_label']);
	pg_assert_same('', $first[1]['repeat_label'], 'a plan that does not repeat');
}

function test_workspace_personal_plan_repeat_label_names_the_step()
{
	$every = function ($text, $count) {
		return lang(array('string' => $text, 'vars' => $count));
	};

	pg_assert_same(lang('Every day'), ws_personal_plan_repeat_label('daily', 1));
	pg_assert_same(lang('Every week'), ws_personal_plan_repeat_label('weekly', 1));
	pg_assert_same(lang('Every month'), ws_personal_plan_repeat_label('monthly', 1));
	pg_assert_same(lang('Every year'), ws_personal_plan_repeat_label('yearly', 0), 'no step is one');
	pg_assert_same($every('Every {var:1} days', 3), ws_personal_plan_repeat_label('daily', 3));
	pg_assert_same($every('Every {var:1} weeks', 2), ws_personal_plan_repeat_label('weekly', 2));
	pg_assert_same($every('Every {var:1} months', 6), ws_personal_plan_repeat_label('monthly', 6));
	pg_assert_same($every('Every {var:1} years', 4), ws_personal_plan_repeat_label('yearly', 4));
	pg_assert_same('', ws_personal_plan_repeat_label('', 1), 'no rule');
}

function test_workspace_my_calendar_draws_the_later_days_without_a_time()
{
	$js = workspace_my_calendar_plan_days_script();
	$week = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_calendar_week.js');

	pg_assert_contains("(event.time && !event.continues ? window.PGWsDates.clock(event.time, event.time_zone) + ' ' : '') + event.title", $js, 'the chip');
	pg_assert_contains("event.continues && event.time ? '' : (window.PGWsDates.clock(event.time, event.time_zone) || h.t('all_day'))", $js, 'the list\'s row');
	pg_assert_contains("(event.continues ? '' : window.PGWsDates.clock(clock(place.start), event.time_zone) + ' ')", $week, 'the block\'s tooltip');
	pg_assert_contains('events: day.events.filter(function (event) {', $js, 'a plan of several days is listed on one day');
	pg_assert_contains(": (h.cfg.event_kinds && h.cfg.event_kinds[event.kind]) || '')) + (planSpan(event) ? ' · ' + planSpan(event) : ''),", $js, 'a plan item\'s row names its days');
	pg_assert_contains("(event.repeat_label ? ' · ' + event.repeat_label : '')", $js, 'the rule with its step');
	pg_assert_true(strpos($js, 'S.repeat_options[event.repeat]') === false, 'never the rule without its step');
}

// How many days each time of a plan lasts, run in Node as the browser runs it.
function test_workspace_my_calendar_plan_length()
{
	$js = workspace_my_calendar_plan_days_script();

	pg_assert_same(1, preg_match('/\n    function planDays\(.*?\n    }\n/s', $js, $match), 'planDays() is there');

	$cases = array(
		array(array('2026-12-21', '2026-12-21', true, '', ''), 0, 'one day'),
		array(array('2026-12-21', '2026-12-27', true, '', ''), 7, 'Monday to Sunday'),
		array(array('2026-12-21', '2026-12-27', false, '09:00', '10:00'), 7, 'with hours'),
		array(array('2026-12-28', '2027-01-03', true, '', ''), 7, 'over the year'),
		array(array('2026-12-21', '2026-12-22', false, '22:00', '02:00'), 0, 'a night is no day'),
		array(array('2026-12-21', '2026-12-22', false, '00:00', '00:00'), 1, 'midnight to midnight'),
		array(array('2026-12-21', '2026-12-23', false, '09:00', '00:00'), 2, 'until midnight'),
		array(array('2026-12-21', '2026-12-20', true, '', ''), 0, 'ends before it starts'),
		array(array('2026-12-21', '', true, '', ''), 0, 'no last day'),
	);

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgdays');
	file_put_contents($file, $match[0] . "\nconsole.log(JSON.stringify(" . json_encode(array_column($cases, 0)) . '.map(function (one) { return planDays.apply(null, one); })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$answers = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answers), 'Node answered: ' . implode(' ', $out));

	foreach ($cases as $index => $case) {
		pg_assert_same($case[1], $answers[$index] ?? null, $case[2]);
	}
}

function test_workspace_my_calendar_plan_drawer_says_the_length()
{
	$js = workspace_my_calendar_plan_days_script();
	$strings = ws_personal_plan_drawer_js_strings();

	pg_assert_contains('{1}', $strings['plan_lasts'] ?? '', 'the number\'s place');
	pg_assert_same(lang('Each time lasts 1 day'), $strings['plan_lasts_one'] ?? '', 'one day has its own words');
	pg_assert_contains("[first, last, from, until, whole].forEach(function (control) {", $js, 'follows the days and the hours');

	foreach (array('tr', 'de', 'fr', 'es') as $language) {
		$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/e.json');
		pg_assert_contains('"Each time lasts {var:1} days"', $file, $language);
		pg_assert_contains('"Each time lasts 1 day"', $file, $language);
	}
}

function test_workspace_my_calendar_day_menu_names_the_planning_board()
{
	$js = workspace_my_calendar_plan_days_script();

	pg_assert_same(lang('Add to the Planning Board'), ws_my_calendar_js_strings()['add_to_board'] ?? '');
	pg_assert_contains("{ icon: 'bi-calendar-plus', label: s('add_to_board'),", $js, 'the day menu\'s row');
	pg_assert_true(strpos($js, "h.t('add_plan_item')") === false, 'the Board\'s own words are not used here');
	pg_assert_same(lang('Add to the plan'), ws_js_strings()['add_plan_item'], 'the Board\'s button keeps its name');
}

function test_workspace_my_calendar_bar_title_has_room()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains("@container ws-bar (max-width: 1000px) {\n  .ws-mycal-screen .ws-bar-frame.pg-round .pg-toolbar.ws-bar {\n    flex-wrap: wrap;\n  }\n  .ws-mycal-screen .ws-bar-frame.pg-round .ws-bar .ws-cal-title {\n    order: 1;\n    flex: 1 0 100%;", $css, 'a line of its own while the bar holds the views, the Work Calendar and the switch');
	pg_assert_contains(".ws-mycal-screen .ws-bar .ws-cal-title {\n  text-transform: none;\n}\n.ws-mycal-screen .ws-bar .ws-cal-title::first-letter {\n  text-transform: uppercase;\n}", $css, '"21 – 27 de diciembre de 2026" keeps its small words');
}
