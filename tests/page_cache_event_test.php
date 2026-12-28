<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a calendar event's page in the page cache
 * (includes/fn/page_cache_event.php, includes/fn/page_cache.php): only the
 * address the calendar and the sitemap write for a date the event has is kept,
 * the copy ends when the page changes by the clock, and "Back to Calendar",
 * the one part that is the visitor's own, never goes into it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_event.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sitemap_calendar_events.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A signed-out visitor's request, as pg_page_cache_apply() hands it over.
function page_cache_event_request(array $change = array())
{
	return $change + array('ttl' => 120, 'method' => 'GET', 'status' => 200, 'query_string' => '?id=5',
		'get' => array('page' => 'event', 'id' => '5'), 'rendered_html_page' => true, 'access_control_type' => 'public',
		'cookies' => array(), 'session' => array(), 'set_cookies' => array(), 'session_name' => 'PHPSESSID', 'event' => true);
}

function page_cache_event_row(array $change = array())
{
	return $change + array('id' => '5', 'recurrence' => '1', 'total_recurrence_number' => '4', 'recurrence_type' => 'week',
		'reservations' => '1', 'reservations_close_minutes' => 0,
		'start_date_and_time' => '2027-03-10 10:00:00', 'end_date_and_time' => '2027-03-10 12:00:00');
}

// ── The address ────────────────────────────────────────────────────────────

function test_page_cache_event_code_reads_one_spelling()
{
	pg_assert_same('5', pg_page_cache_event_code('/event?id=5'));
	pg_assert_same('5-2', pg_page_cache_event_code('/event?id=5&recurrence_number=2'));

	foreach (array('', '?', '?id=', '?id=0', '?id=05', '?id=+5', '?id=-5', '?id=5x', '?id=5&', '?id=12345678901', '?ID=5', '?id[]=5', '?id=5%20',
		"?id=5\n", '?id=5&id=6', '?id=5&x=1', '?x=1&id=5', '?recurrence_number=2&id=5', '?id=5&recurrence_number=', '?id=5&recurrence_number=0',
		'?id=5&recurrence_number=02', '?id=5&recurrence_number=2&x=1', '?id=5&amp;recurrence_number=2', '?id=5&icalendar=true', '?r=5', '?rss=true') as $query) {
		pg_assert_same('', pg_page_cache_event_code('/event' . $query), $query);
	}
}

// The query kept is the one the sitemap writes, and the router reads it back.
function test_page_cache_event_query_is_the_sitemaps()
{
	$row = page_cache_event_row();

	foreach (array(0 => array(), 1 => array(0 => true), 3 => array(0 => true, 1 => true, 2 => true)) as $number => $removed) {
		$sitemap = pg_sitemap_event_query(array('id' => 5, 'recurrence' => '1', 'recurrence_number' => '4', 'recurrence_type' => 'week'), $removed);
		pg_assert_same($sitemap, pg_page_cache_event_query($row, $number), 'date ' . $number);
		pg_assert_same('5' . ($number ? '-' . $number : ''), pg_page_cache_event_code('/event' . $sitemap));
	}
}

// A number the event has no date for is no address of it, though a single
// event is drawn whatever number is asked for.
function test_page_cache_event_query_refuses_dates_the_event_has_not()
{
	pg_assert_same('?id=5&recurrence_number=4', pg_page_cache_event_query(page_cache_event_row(), 4), 'the last date');
	pg_assert_same('', pg_page_cache_event_query(page_cache_event_row(), 5), 'past the last date');
	pg_assert_same('', pg_page_cache_event_query(page_cache_event_row(array('recurrence' => '0')), 1), 'a single event with an old repeat count');
	pg_assert_same('?id=5', pg_page_cache_event_query(page_cache_event_row(array('recurrence' => 0)), 0), 'a single event');
	pg_assert_same('', pg_page_cache_event_query(page_cache_event_row(array('recurrence_type' => '')), 1), 'an unknown repeat');
	pg_assert_same('', pg_page_cache_event_query(page_cache_event_row(array('id' => 0)), 0), 'no event');
}

function test_page_cache_event_has_a_key_of_its_own()
{
	$parts = array('scheme' => 'https', 'host' => 'www.example.com', 'path' => '/event?id=5', 'version' => '1');
	$keys = array(
		pg_page_cache_key($parts),
		pg_page_cache_key($parts + array('event' => '5')),
		pg_page_cache_key($parts + array('event' => '6')),
		pg_page_cache_key($parts + array('event' => '5-2')),
		pg_page_cache_key($parts + array('event' => '52')),
		pg_page_cache_key($parts + array('record' => '5')),
	);

	pg_assert_same(count($keys), count(array_unique($keys)));
	pg_assert_same($keys[0], pg_page_cache_key($parts + array('event' => '')), 'every other address keeps its key');
}

// ── The gate ───────────────────────────────────────────────────────────────

function test_page_cache_event_gate()
{
	$reason = function (array $change = array()) {
		$decision = pg_page_cache_decide(page_cache_event_request($change));

		return $decision['cacheable'] ? '' : $decision['reason'];
	};

	pg_assert_same('', $reason());
	pg_assert_same('', $reason(array('query_string' => '?id=5&recurrence_number=2', 'get' => array('page' => 'event', 'id' => '5', 'recurrence_number' => '2'))));
	pg_assert_same('query', $reason(array('event' => false)), 'no widget says that it shows the event');
	pg_assert_same('query', $reason(array('query_string' => '?id=5&x=1')), 'the address is read again');
	pg_assert_same('query', $reason(array('get' => array('page' => 'event', 'id' => '5', 'x' => '1'))));
	pg_assert_same('query', $reason(array('query_string' => '', 'event' => false)), 'a parameter from elsewhere');
	pg_assert_same('status', $reason(array('status' => 404)), 'an event that is not there');
	pg_assert_same('access', $reason(array('access_control_type' => 'membership')), 'a page only some may open');
	pg_assert_same('session', $reason(array('session' => array('ecommerce' => array('order_id' => 4)))), 'a visitor with a cart');
	pg_assert_same('token', $reason(array('token_left' => 1)), 'a form nobody marked');
	pg_assert_same('personal_calendar_back', $reason(array('personal' => 'calendar_back')));
}

function test_page_cache_event_router_lets_the_address_through()
{
	$check = function ($uri) {
		return pg_page_cache_serve_check(array('ttl' => 120, 'file' => true, 'generation_known' => true, 'method' => 'GET',
			'uri' => $uri, 'host' => 'www.example.com', 'hostname' => 'www.example.com', 'cookies' => array()));
	};

	pg_assert_same('', $check('/event?id=5'));
	pg_assert_same('', $check('/event?id=5&recurrence_number=2'));
	pg_assert_same('query', $check('/event?recurrence_number=2&id=5'));
	pg_assert_same('query', $check('/event?id=5&x=1'));
}

// A proxy that keys on the path alone would answer one event with another.
function test_page_cache_event_is_private_to_a_proxy()
{
	$apply = pg_test_function_source('pg_page_cache_apply');

	pg_assert_contains('$record || $event || pg_page_cache_shared_private(', $apply, 'the page as it is drawn');
	pg_assert_contains('pg_page_cache_record_kept($record || $event)', $apply, 'its copy');
	pg_assert_same('Cache-Control: private, max-age=0', pg_page_cache_headers(120, true)[0]);
}

// ── The clock ──────────────────────────────────────────────────────────────

function test_page_cache_event_ends_when_the_page_changes()
{
	$at = function ($time) { return strtotime('2027-03-10 ' . $time); };
	$row = page_cache_event_row(array('reservations_close_minutes' => 90));

	pg_assert_same($at('08:30:00'), pg_page_cache_event_turns_at($row, $at('08:00:00')), 'the sale closes first');
	pg_assert_same($at('08:30:00'), pg_page_cache_event_turns_at($row, $at('08:29:59')));
	pg_assert_same($at('12:00:01'), pg_page_cache_event_turns_at($row, $at('08:30:00')), 'then the date ends');
	pg_assert_same($at('12:00:01'), pg_page_cache_event_turns_at($row, $at('12:00:00')), 'its last second is still open');
	pg_assert_same(0, pg_page_cache_event_turns_at($row, $at('12:00:01')), 'nothing is left to change');
	pg_assert_same($at('12:00:01'), pg_page_cache_event_turns_at(page_cache_event_row(), $at('08:00:00')), 'a sale that runs to the end');
	pg_assert_same(0, pg_page_cache_event_turns_at(page_cache_event_row(array('reservations' => '0')), $at('08:00:00')), 'an event nobody reserves');
}

// The moments are the page's own: closed at the first, open before it.
function test_page_cache_event_end_is_the_moment_the_sale_closes()
{
	$row = page_cache_event_row(array('reservations_close_minutes' => 90));
	$moment = pg_page_cache_event_turns_at($row, strtotime('2027-03-10 08:00:00'));

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
	pg_assert_false(pg_event_sale_closed($row['start_date_and_time'], 90, $moment - 1));
	pg_assert_true(pg_event_sale_closed($row['start_date_and_time'], 90, $moment));
}

// ── Back to Calendar ───────────────────────────────────────────────────────

function page_cache_event_tree(array $more = array())
{
	return array('type' => 'root', 'props' => array(), 'children' => array_merge(array(
		array('type' => 'content', 'props' => array('contentType' => 'link', '_bindings' => array('href' => '__back_url', 'eo_visible_if' => 'has_back_url'))),
		array('type' => 'semantic', 'props' => array('tag' => 'div', '_bindings' => array('eo_visible_if' => 'has_back_url')), 'children' => array(
			array('type' => 'content', 'props' => array('contentType' => 'link', '_bindings' => array('href' => '__back_url'))),
		)),
		array('type' => 'content', 'props' => array('contentType' => 'heading', '_bindings' => array('text' => '__event_title'))),
	), $more));
}

function test_page_cache_event_back_links_are_marked()
{
	$tree = page_cache_event_tree();
	pg_assert_true(pg_event_back_mark($tree));

	$mark = function ($node) {
		return array_column($node['props']['_attrs'] ?? array(), 'value', 'name')['data-pg-calendar-back'] ?? null;
	};

	pg_assert_same('link', $mark($tree['children'][0]));
	pg_assert_same('part', $mark($tree['children'][1]));
	pg_assert_same('link', $mark($tree['children'][1]['children'][0]));
	pg_assert_same(null, $mark($tree['children'][2]));
	pg_assert_same('__back_url', $tree['children'][0]['props']['_bindings']['href'], 'the binding stays');
}

// A design that prints the address elsewhere is drawn each time.
function test_page_cache_event_back_anywhere_else_keeps_the_page_out()
{
	foreach (array(
		'a text' => array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'Go to ^^__back_url^^')),
		'a bound text' => array('type' => 'content', 'props' => array('contentType' => 'paragraph', '_bindings' => array('text' => '__back_url'))),
		'an attribute' => array('type' => 'semantic', 'props' => array('tag' => 'div', '_attrs' => array(array('name' => 'data-x', 'value' => '^^__back_url^^')))),
		'a condition' => array('type' => 'semantic', 'props' => array('tag' => 'div', '_bindings' => array('show_if' => '__back_url'))),
	) as $label => $node) {
		$tree = $before = page_cache_event_tree(array($node));
		pg_assert_false(pg_event_back_mark($tree), $label);
		pg_assert_same($before, $tree, $label . ': nothing is marked');
	}
}

function test_page_cache_event_back_leaves_no_address()
{
	$page = '<a href="/menu">x</a><a class="btn" href="/calendar?view=weekly&amp;q=a&gt;b" data-pg-calendar-back="link">Back</a>'
		. '<div title="1 > 0" data-pg-calendar-back="part"><b>or</b></div>';
	$taken = pg_event_back_taken($page);

	pg_assert_same('<a href="/menu">x</a><a class="btn" href="" data-pg-calendar-back="link" hidden>Back</a>'
		. '<div title="1 > 0" data-pg-calendar-back="part" hidden><b>or</b></div>', $taken);
	pg_assert_same($taken, pg_event_back_taken($taken), 'whoever draws it, the copy is the same');
	pg_assert_same('<p>x</p>', pg_event_back_taken('<p>x</p>'), 'a page without the link');
	pg_assert_same(null, pg_event_back_taken("<a href='/calendar' data-pg-calendar-back=\"link\">Back</a>"), 'an address it cannot take out');
}

// The widget says that the page may be kept, or that it is the visitor's.
function test_page_cache_event_widget_answers_either_way()
{
	$source = pg_test_function_source('_render_system_widget_calendar_event_view');

	pg_assert_contains('$back_kept = $shown && pg_page_cache_event_shown($event, $recurrence) && pg_event_back_mark($tree);', $source);
	pg_assert_contains("if (!\$back_kept) pg_page_cache_personal('calendar_back');", $source);
}

// ── The calendar ───────────────────────────────────────────────────────────

// A list of coming dates drops one when it is over, reserved or not.
function test_page_cache_event_listed_date_ends_the_copy()
{
	$at = strtotime('2027-03-10 08:00:00');
	$free = page_cache_event_row(array('reservations' => '0', 'reservations_close_minutes' => 90));

	pg_assert_same(strtotime('2027-03-10 12:00:01'), pg_page_cache_event_turns_at($free, $at, true), 'its sale closes nothing');
	pg_assert_same(strtotime('2027-03-10 08:30:00'), pg_page_cache_event_turns_at(array('reservations' => '1') + $free, $at, true));
	pg_assert_same(strtotime('2027-03-10 10:00:01'), pg_page_cache_event_turns_at(array('end_date_and_time' => '') + $free, $at, true), 'no end: over as it starts');
}

// The calendar widget is kept only when it says so; the classic page never.
function test_page_cache_event_calendar_asks_before_it_is_kept()
{
	$keeper = pg_test_function_source('pg_sw_keep_calendar_address');
	$widget = pg_test_function_source('_render_system_widget_calendar_view');

	pg_assert_contains("if (!\$kept && function_exists('pg_page_cache_personal')) pg_page_cache_personal('calendar');", $keeper);
	pg_assert_contains('$kept = pg_page_cache_calendar_kept($cfg);', $widget);
	pg_assert_contains('pg_page_cache_calendar_ends(', $widget);
	pg_assert_contains('pg_sw_keep_calendar_address(pg_page_cache_forms_on() && pg_page_cache_event_page_finds_back($calendar_event_view_page_id));', (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_calendar_view_screen_content.php'));
	pg_assert_false(pg_page_cache_calendar_kept(array()), 'nothing is kept while the setting is off');
}

// ── The forms and the writers ──────────────────────────────────────────────

function test_page_cache_event_form_is_asked_for_again_before_the_token()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/reserve_calendar_event.php');

	pg_assert_true(strpos($source, 'pg_page_cache_event_again($_POST)') < strpos($source, "\nvalidate_token_field();"));
	pg_assert_same('', pg_page_cache_event_again(array()), 'no event');
	pg_assert_same('', pg_page_cache_event_again(array('calendar_event_id' => array('5'), 'send_to' => '/event?id=5')), 'a list');
	pg_assert_same('', pg_page_cache_event_again(array('calendar_event_id' => '5', 'send_to' => '/event?id=5', 'token' => '')), 'a post without the copy\'s mark is refused as ever');
}

// The calendar's links take a date off and put it back with GET, which no rule
// of the request hears.
function test_page_cache_event_removed_date_marks_the_cache()
{
	pg_assert_contains('pg_page_cache_mark_dirty()', pg_test_function_source('pg_calendar_event_date_remove'));
	pg_assert_contains('pg_page_cache_mark_dirty()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_calendar_event_exception.php'));
}
