<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Calendar View widget's "Day with times" view
 * (includes/fn/widgets_calendar_day.php): one day read by itself gives what
 * the month gives for it, the next day with an entry, the places an entry
 * tells of, the strip of seven days, its rows, and its ready layout.
 *
 * The month's own answer comes from get_calendar() as it is, in the
 * namespace tests/calendar_classic_page_days_test.php gives it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_calendar_day.php');
require_once(__DIR__ . '/calendar_classic_page_days_test.php');

// The occurrences the month view stands on a day, with the renderer's own
// functions: get_calendar()'s months from the look-back on, then the range.
function calendar_day_test_by_month($events, $removed, $day)
{
	$read = array();
	$month = date('Y-m-01', strtotime(pg_sw_calendar_lookback_day($day)));

	while ($month <= $day) {
		$read = array_merge($read, calendar_classic_page_view($events, 'monthly', date('m-d-Y', strtotime($month)), 'array', 1, $removed));
		$month = date('Y-m-d', strtotime($month . ' 12:00:00 +1 month'));
	}

	$times = array();
	foreach ($events as $event) {
		$times[(int) $event['id']] = $event;
	}

	return pg_sw_calendar_view_occurrences($read, $day, $day, $times);
}

function calendar_day_test_by_day($events, $removed, $day)
{
	$numbers = array();
	foreach ($removed as $row) {
		$numbers[(int) $row['calendar_event_id']][] = (int) $row['recurrence_number'];
	}

	return pg_sw_calendar_day_occurrences($events, $numbers, $day);
}

// Rows without the calendars get_calendar() adds from a query of its own.
function calendar_day_test_rows($rows)
{
	return array_map(function ($row) {
		unset($row['calendars']);
		$row['hidden_exception'] = (string) $row['hidden_exception'];

		return $row;
	}, array_values($rows));
}

function test_calendar_day_gives_what_the_month_gives()
{
	$workdays = array('recurrence_day_mon' => '1', 'recurrence_day_tue' => '1', 'recurrence_day_wed' => '1', 'recurrence_day_thu' => '1', 'recurrence_day_fri' => '1');
	$repeat = function ($type, $count, $more = array()) {
		return $more + array('recurrence_type' => $type, 'recurrence_number' => (string) $count, 'recurrence_month_type' => 'day_of_the_month');
	};
	$events = array(
		calendar_classic_page_event('12', '2027-01-04 10:00:00', '2027-01-04 10:30:00', $repeat('day', 90, $workdays)),
		calendar_classic_page_event('9', '2027-01-04 10:00:00', '2027-01-04 10:30:00', $repeat('day', 90, $workdays)),
		calendar_classic_page_event('3', '2027-01-03 22:00:00', '2027-01-04 02:00:00', $repeat('day', 50, array('recurrence_day_fri' => '1', 'recurrence_day_sat' => '1'))),
		calendar_classic_page_event('4', '2027-01-05 20:00:00', '2027-01-06 00:00:00', $repeat('week', 8)),
		calendar_classic_page_event('5', '2027-01-08 09:00:00', '2027-01-10 17:00:00', $repeat('week', 6)),
		calendar_classic_page_event('6', '2027-01-31 11:00:00', '2027-01-31 12:00:00', $repeat('month', 5)),
		calendar_classic_page_event('7', '2027-01-29 11:00:00', '2027-01-29 12:00:00', $repeat('month', 5, array('recurrence_month_type' => 'day_of_the_week'))),
		calendar_classic_page_event('8', '2024-02-29 08:00:00', '2024-02-29 09:00:00', $repeat('year', 5)),
		calendar_classic_page_event('10', '2027-01-20 00:00:00', '2027-02-25 23:59:00', array('all_day' => '1')),
		calendar_classic_page_event('11', '2027-02-10 14:00:00', '2027-02-10 15:00:00'),
		calendar_classic_page_event('13', '2027-02-01 07:00:00', '2027-02-01 08:00:00', $repeat('', 5)),
		calendar_classic_page_event('14', '2027-02-02 07:00:00', '2027-02-02 08:00:00', $repeat('day', 5)),
		calendar_classic_page_event('15', '2027-01-01 13:00:00', '2027-01-11 14:00:00', $repeat('week', 9)),
	);
	$removed = array(
		array('calendar_event_id' => '9', 'recurrence_number' => '20'),
		array('calendar_event_id' => '3', 'recurrence_number' => '9'),
		array('calendar_event_id' => '5', 'recurrence_number' => '4'),
		array('calendar_event_id' => '11', 'recurrence_number' => '0'),
		array('calendar_event_id' => '12', 'recurrence_number' => '0'),
	);
	$zone = date_default_timezone_get();

	try {
		// The clocks of Santiago go at midnight, those of New York at two.
		foreach (array('Europe/Istanbul', 'America/New_York', 'America/Santiago') as $name) {
			date_default_timezone_set($name);
			$seen = 0;

			for ($i = 0; $i < 110; $i++) {
				$day = pg_sw_calendar_day_step('2026-12-28', $i);
				$rows = calendar_day_test_by_day($events, $removed, $day);
				$seen += count($rows);
				pg_assert_same(calendar_day_test_rows(calendar_day_test_by_month($events, $removed, $day)), calendar_day_test_rows($rows), $name . ' ' . $day);
			}

			pg_assert_true($seen > 250, $name . ': days with entries were compared, ' . $seen);
		}
	} finally {
		date_default_timezone_set($zone);
	}
}

// Every date of every kind of repeat, found from the day alone.
function test_calendar_day_numbers_a_date_as_the_walk_does()
{
	foreach (array(
		array('day', 'day_of_the_month', array('sun', 'wed')), array('day', 'day_of_the_month', array()),
		array('week', 'day_of_the_month', array()), array('month', 'day_of_the_month', array()),
		array('month', 'day_of_the_week', array()), array('year', 'day_of_the_month', array()), array('', '', array()),
	) as $case) {
		foreach (array('2024-02-29', '2025-01-31', '2025-03-10') as $first) {
			$event = calendar_classic_page_event('1', $first . ' 09:00:00', $first . ' 10:00:00', array(
				'recurrence_number' => '30', 'recurrence_type' => $case[0], 'recurrence_month_type' => $case[1]));
			foreach ($case[2] as $name) {
				$event['recurrence_day_' . $name] = '1';
			}
			$walk = array_flip(pg_calendar_event_dates($event, $first));

			for ($i = -3; $i < 1200; $i++) {
				$day = pg_sw_calendar_day_step($first, $i);
				$number = pg_sw_calendar_day_number($event, $day);
				if ($number !== ($walk[$day] ?? null)) {
					pg_assert_same($walk[$day] ?? null, $number, $case[0] . ' ' . $case[1] . ' from ' . $first . ' on ' . $day);
				}
			}
			pg_assert_same(0, pg_sw_calendar_day_number($event, $first), 'the first date');
		}
	}
}

// An exhibition of half a year stands on its last day too.
function test_calendar_day_holds_a_long_event()
{
	$event = calendar_classic_page_event('1', '2027-01-01 00:00:00', '2027-06-30 23:59:00', array('all_day' => '1'));

	pg_assert_same(1, count(pg_sw_calendar_day_occurrences(array($event), array(), '2027-06-30')));
	pg_assert_same(0, count(pg_sw_calendar_day_occurrences(array($event), array(), '2027-07-01')));
}

function test_calendar_day_knows_when_nothing_is_left()
{
	$events = array(
		1 => calendar_classic_page_event('1', '2027-02-10 10:00:00', '2027-02-10 10:30:00'),
		2 => calendar_classic_page_event('2', '2027-02-10 16:00:00', '2027-02-10 16:30:00'),
	);
	$rows = pg_sw_calendar_day_occurrences($events, array(), '2027-02-10');

	pg_assert_true(pg_sw_calendar_day_open($rows, $events, strtotime('2027-02-10 16:30:00')), 'the last one is still running');
	pg_assert_false(pg_sw_calendar_day_open($rows, $events, strtotime('2027-02-10 16:31:00')), 'all are over');
	pg_assert_false(pg_sw_calendar_day_open(array(), array(), 0), 'none');
}

function calendar_day_test_places($more = array(), $now = '2027-02-10 09:00:00', $shop_on = true)
{
	return array_values(pg_sw_calendar_place_values($more + array(
		'reservations' => '1', 'product_id' => '7', 'product_enabled' => '1', 'end_date_and_time' => '2027-02-10 10:30:00',
		'limit_reservations' => '1', 'number_of_remaining_spots' => '12', 'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0',
	), strtotime($now), $shop_on));
}

// The gates of the event page: _render_system_widget_calendar_event_view().
function test_calendar_day_places_say_what_the_event_page_says()
{
	$left = lang(array('string' => '{var:1} left', 'vars' => '12'));
	$full = array(lang(array('string' => 'Full (no places left)', 'if_known' => true)) ?? lang('Full'), '1', '');
	$nothing = array('', '', '');

	pg_assert_same(array($left, '', '1'), calendar_day_test_places());
	pg_assert_same($full, calendar_day_test_places(array('number_of_remaining_spots' => '0')));
	pg_assert_same($full, calendar_day_test_places(array('inventory' => '1')), 'sold out by the stock');
	pg_assert_same(array($left, '', '1'), calendar_day_test_places(array('inventory' => '1', 'backorder' => '1')), 'sold past the stock');
	pg_assert_same(array('', '', '1'), calendar_day_test_places(array('limit_reservations' => '0')), 'no limit, no number');
	pg_assert_same($nothing, calendar_day_test_places(array('reservations' => '0')));
	pg_assert_same($nothing, calendar_day_test_places(array('product_id' => null)), 'its product is gone');
	pg_assert_same($nothing, calendar_day_test_places(array('product_enabled' => '0')));
	pg_assert_same(array($left, '', '1'), calendar_day_test_places(array(), '2027-02-10 10:30:00'), 'open to its last minute');
	pg_assert_same($nothing, calendar_day_test_places(array('number_of_remaining_spots' => '0'), '2027-02-10 10:30:01'), 'over');
	pg_assert_same($nothing, calendar_day_test_places(array(), '2027-02-10 09:00:00', false), 'the shop is switched off');

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$page = substr($page, (int) strpos($page, 'function _render_system_widget_calendar_event_view('));
	pg_assert_contains("(int)\$event['reservations'] === 1 && (string)\$event['product_id'] !== ''", $page, 'the page still asks the same');
	pg_assert_contains("(int)\$event['product_enabled'] === 1 && \$end_ts >= time()", $page);
	pg_assert_contains("((int)\$event['inventory'] === 0 || (int)\$event['inventory_quantity'] > 0 || (int)\$event['backorder'] === 1)", $page);
}

// 10 February 2027 is a Wednesday.
function test_calendar_day_strip_starts_on_the_languages_first_day()
{
	pg_assert_same(array('2027-02-08', '2027-02-14'), array(pg_sw_calendar_day_strip('2027-02-10', 1)[0], pg_sw_calendar_day_strip('2027-02-10', 1)[6]), 'Monday');
	pg_assert_same('2027-02-07', pg_sw_calendar_day_strip('2027-02-10', 0)[0], 'Sunday');
	pg_assert_same('2027-02-06', pg_sw_calendar_day_strip('2027-02-10', 6)[0], 'Saturday');
	pg_assert_same('2027-02-10', pg_sw_calendar_day_strip('2027-02-10', 3)[0], 'its own first day');
	pg_assert_same(array('2027-12-27', '2028-01-02'), array(pg_sw_calendar_day_strip('2028-01-01', 1)[0], pg_sw_calendar_day_strip('2028-01-01', 1)[6]), 'over the new year');
	pg_assert_same(7, count(array_unique(pg_sw_calendar_day_strip('2027-03-14', 0))));
}

function test_calendar_day_rows_of_the_strip()
{
	$rows = pg_sw_list_calendar_rows(strtotime('2027-02-06'), strtotime('2027-02-12'), null,
		array('2027-02-10' => array(array('__event_title' => 'A', '__event_url' => ''))), 'monday', 'd.m.Y', '2027-02-09',
		function ($ts) { return '/day?date=' . date('m-d-Y', $ts); }, '2027-02-10');
	$days = $rows['calendar.days'][0];

	pg_assert_same(7, count($days));
	pg_assert_same(array('', '', '', '1', '', '', ''), array_column($days, '__day_is_today'));
	pg_assert_same(array('', '', '', '', '1', '', ''), array_column($days, '__day_is_picked'));
	pg_assert_same(array('', '', '', '', '1', '', ''), array_column($days, '__day_event_count'), 'the other days are not read, not empty');
	pg_assert_same('/day?date=02-06-2027', $days[0]['__day_url']);
	pg_assert_same(lang('Saturday'), $rows['calendar.weekdays'][0][0]['__weekday_name'], 'the heads follow the strip');
	pg_assert_same('6', $rows['calendar.weeks'][0][0]['__week_number'], 'the ISO week of its Monday, 8 February');
	pg_assert_same(array(20270210), array_keys($rows['calendar.events']));
}

function test_calendar_day_picker_offers_the_calendars_alone()
{
	$two = array(array('id' => 1, 'name' => 'A'), array('id' => 2, 'name' => 'B'));

	pg_assert_same('', pg_sw_calendar_picker_html('/c', '', array($two[0]), 0, 'daily'), 'nothing to choose');
	$html = pg_sw_calendar_picker_html('/c', '<input type="hidden" name="date" value="02-10-2027">', $two, 2, 'daily');
	pg_assert_contains('name="calendar_id"', $html);
	pg_assert_contains('value="02-10-2027"', $html, 'the day stays');
	pg_assert_false(strpos($html, 'name="view"') !== false, 'the view is fixed');
	pg_assert_contains('name="view"', pg_sw_calendar_picker_html('/c', '', $two, 0, 'weekly'));
}

// Two links to a day with opposite conditions, the picked one named to a
// screen reader; the entries in the one main loop.
function test_calendar_day_ready_layout()
{
	$layouts = pg_sw_starter_layouts('calendar_view');
	pg_assert_same(array('day_times'), array_column($layouts, 'key'));
	$text = json_encode($layouts[0]['body']);

	pg_assert_same(1, substr_count($text, '"aria-current"'));
	pg_assert_same(2, substr_count($text, '"href":"__day_url"'));
	pg_assert_same(1, substr_count($text, '"source":"calendar.days"'));
	pg_assert_same(2, substr_count($text, '"loop_area"'));
	pg_assert_contains('"href":"__event_url"', $text);
	pg_assert_contains('"text":"__next_entries"', $text);

	preg_match_all('/"show_if":"([^"]+)"/', $text, $conditions);
	foreach (array_unique($conditions[1]) as $token) {
		pg_assert_true(pg_sw_cond_token_allowed($token), $token . ' may decide what is drawn');
	}
	pg_assert_contains('"text":"__empty_message","eo_visible_if":"no_events"', $text, 'a day without entries says so');
}

// The view reads its own day and never an event at a time; the links of
// days and weeks are not for robots to follow.
function test_calendar_day_renderer_wiring()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$from = (int) strpos($source, 'function _render_system_widget_calendar_view(');
	$source = substr($source, $from, (int) strpos($source, "\n}\n", $from) - $from);

	pg_assert_contains("\$events = \$day['events'];", $source);
	pg_assert_contains("\$detail = \$daily ? \$day_detail : (\$needs_detail ? get_calendar_event(", $source);
	pg_assert_contains("pg_sw_stamp_nofollow(\$tree, \$daily ? array('__day_url', '__prev_url', '__next_url') : array('__day_url'));", $source);
	pg_assert_contains("array('monthly', 'weekly', 'daily', 'upcoming')", $source);
	pg_assert_contains("in_array(\$_GET['view'], array('monthly', 'weekly'), true)", $source, 'no visitor switches a month to a day');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('data-sw-cfg-choices="monthly,weekly,daily,upcoming"', $js);
}

// The widget keeps the calendar's address for the event page's way back in
// every view, and that marks the page as the visitor's own: neither the page
// cache nor a CDN stores it, the places are read each time. The marker itself
// is tried in page_cache_calendar_visit_test.php.
function test_calendar_day_page_is_never_stored()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$widget = substr($source, (int) strpos($source, 'function _render_system_widget_calendar_view('));
	$kept = strpos($widget, ' pg_sw_keep_calendar_address($kept);');
	pg_assert_true($kept !== false);
	pg_assert_true($kept < strpos($widget, "\nfunction "), 'the calendar widget itself keeps the address');
	pg_assert_false(strpos(substr($widget, 0, (int) $kept), 'daily'), 'before the view is chosen');

	$keeper = substr($source, (int) strpos($source, 'function pg_sw_keep_calendar_address('), 400);
	pg_assert_contains("pg_page_cache_personal('calendar')", $keeper);
}
