<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a single calendar event's page on the site: the classic
 * calendar event view page (get_calendar_event_view_screen_content.php)
 * and the calendar event system widget. Which occurrence the page shows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function calendar_event_page_test_event($fields = array())
{
	return array_merge(array(
		'recurrence' => '1',
		'total_recurrence_number' => '4',
		'separate_reservations' => '0',
	), $fields);
}

// A repeating event shows its first date and each repeat up to its stored
// count; a number past the last repeat is a date that does not take place.
function test_calendar_event_page_occurrence_inside_the_series()
{
	$event = calendar_event_page_test_event();

	pg_assert_true(pg_calendar_event_occurrence_shown($event, '', array()), 'no number: the first date');
	pg_assert_true(pg_calendar_event_occurrence_shown($event, '0', array()), 'the first date');
	pg_assert_true(pg_calendar_event_occurrence_shown($event, '4', array()), 'the last repeat');
	pg_assert_false(pg_calendar_event_occurrence_shown($event, '5', array()), 'past the last repeat');
	pg_assert_false(pg_calendar_event_occurrence_shown($event, '900', array()), 'far past the last repeat');
}

// A date removed from the calendar is not shown on the event page either.
function test_calendar_event_page_removed_occurrence_is_not_shown()
{
	$event = calendar_event_page_test_event();

	pg_assert_false(pg_calendar_event_occurrence_shown($event, '2', array('2')), 'removed repeat');
	pg_assert_false(pg_calendar_event_occurrence_shown($event, '', array('0')), 'removed first date');
	pg_assert_true(pg_calendar_event_occurrence_shown($event, '3', array('2')), 'another repeat');
}

// A single event has one date whatever number the address carries.
function test_calendar_event_page_single_event_ignores_the_number()
{
	$event = calendar_event_page_test_event(array('recurrence' => '0', 'total_recurrence_number' => '0'));

	pg_assert_true(pg_calendar_event_occurrence_shown($event, '7', array()), 'single event');
	pg_assert_true(pg_calendar_event_occurrence_shown($event, 3, array('3')), 'single event, number as int');
}

// Both event pages ask whether the occurrence takes place before they
// draw it.
function test_calendar_event_page_checks_the_occurrence()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_calendar_event_view_screen_content.php');
	pg_assert_contains('pg_calendar_event_occurrence_takes_place($calendar_event, $recurrence_number)', $page);

	$widgets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$render = strpos($widgets, 'function _render_system_widget_calendar_event_view(');
	pg_assert_true($render !== false, 'calendar event widget not found');
	pg_assert_true(strpos($widgets, 'pg_calendar_event_occurrence_takes_place($event, $recurrence)', $render) !== false, 'widget does not check the occurrence');
}

// Draws an event's date words with pg_calendar_event_date_range() in a
// fresh PHP, in the given site language (the constants cannot be defined
// twice in one test run); null when PHP cannot be started again.
function calendar_event_page_test_ranges($language)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcalrange');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('SOFTWARE_LANGUAGE', $language);
define('DATE_FORMAT', 'day_month');
define('TIME_FORMAT', 'twenty_four_hours');
date_default_timezone_set('Europe/Istanbul');
require $pg_dir . '/functions.php';

echo json_encode(array(
	'timed' => pg_calendar_event_date_range('0', '2026-12-16', '2026-12-16', '2026-12-16 10:00:00', '2026-12-16 12:30:00', '1', '1'),
	'days' => pg_calendar_event_date_range('0', '2026-12-16', '2026-12-17', '2026-12-16 21:00:00', '2026-12-17 02:00:00', '1', '1'),
	'all_day' => pg_calendar_event_date_range('1', '2026-12-31', '2027-01-01', '2026-12-31 00:00:00', '2027-01-01 23:59:59', '0', '0'),
));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$language = ' . var_export($language, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['timed'], $result['days'], $result['all_day'])) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

// On a Turkish site the event page, the cart and the order write the
// event's day and month names in Turkish, as the calendar view does; they
// were always English (date('l, j F, Y')).
function test_calendar_event_page_dates_in_the_site_language()
{
	$result = calendar_event_page_test_ranges('tr');

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_false(isset($result['error']), $result['error'] ?? '');

	if (isset($result['error'])) {
		return;
	}

	pg_assert_same('Çarşamba, 16 Aralık, 2026 10:00 - 12:30', $result['timed']['date_and_time_range'], 'one day');
	pg_assert_same('10:00 - 12:30', $result['timed']['time_range'], 'one day, times');
	pg_assert_same('Çarşamba, 16 Aralık, 2026 21:00 - Perşembe, 17 Aralık, 2026 02:00', $result['days']['date_and_time_range'], 'two days');
	pg_assert_same('Perşembe, 31 Aralık, 2026 - Cuma, 1 Ocak, 2027', $result['all_day']['date_and_time_range'], 'all day over the new year');
	pg_assert_same('', $result['all_day']['time_range'], 'all day, no times');
}

// An English site keeps the words it always had.
function test_calendar_event_page_dates_in_english_unchanged()
{
	$result = calendar_event_page_test_ranges('en');

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_false(isset($result['error']), $result['error'] ?? '');

	if (isset($result['error'])) {
		return;
	}

	pg_assert_same('Wednesday, 16 December, 2026 10:00 - 12:30', $result['timed']['date_and_time_range'], 'one day');
	pg_assert_same('Wednesday, 16 December, 2026 21:00 - Thursday, 17 December, 2026 02:00', $result['days']['date_and_time_range'], 'two days');
	pg_assert_same('Thursday, 31 December, 2026 - Friday, 1 January, 2027', $result['all_day']['date_and_time_range'], 'all day over the new year');
}

// The notice a calendar event view page shows in the panel's preview is
// translated, like the other detail pages' notices.
function test_calendar_event_page_panel_notice_is_translated()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_calendar_event_view_screen_content.php');

	pg_assert_contains("lang('Calendar Event details will be displayed here when this page is linked to from a Calendar Page Type.')", $page);
}

// The widget's "no places left" message is written in the rich text editor,
// so it is HTML; its wrapping paragraph goes, as it is drawn in a paragraph.
function test_calendar_event_widget_closed_message_is_html()
{
	pg_assert_true(function_exists('pg_sw_calendar_event_closed_message'), 'the message has its function');
	if (function_exists('pg_sw_calendar_event_closed_message')) {
		$event = array(
			'limit_reservations' => '1', 'number_of_remaining_spots' => '0', 'no_remaining_spots_message' => '<p>We are <strong>full</strong>.</p>',
			'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0', 'out_of_stock_message' => '<p>Sold out &amp; gone.</p>',
		);
		pg_assert_same('We are <strong>full</strong>.', pg_sw_calendar_event_closed_message($event), 'no places');
		pg_assert_same('We are <strong>full</strong>. Sold out &amp; gone.', pg_sw_calendar_event_closed_message(array('inventory' => '1') + $event), 'no stock either');
		pg_assert_same('Sold out &amp; gone.', pg_sw_calendar_event_closed_message(array('inventory' => '1', 'number_of_remaining_spots' => '3') + $event), 'no stock');
		pg_assert_same('', pg_sw_calendar_event_closed_message(array('no_remaining_spots_message' => '<p><br></p>') + $event), 'an empty editor');
	}

	$widgets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$render = substr($widgets, (int) strpos($widgets, 'function _render_system_widget_calendar_event_view('), 9000);
	pg_assert_contains("array('__event_description', '__event_notes', '__reservation_message')", $render, 'not escaped again');
}
