<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Public Library design template's features added in 2.1.0
 * (includes/design_templates/pinegrap-library.php): the library calendar
 * and its event page, the branches on the contact page's map with their
 * sample records, the accessibility statement, the volunteering page whose
 * offer form a volunteer programme reads, My Account's shifts, the links
 * to each, the study room booked at a free time with its sample services,
 * the sample events, the Friends' reference price, and the features
 * Publish switches on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

function test_library_refresh_version_and_features()
{
	$tpl = _tpl_threads_tpl('pinegrap-library');
	pg_assert_true(version_compare($tpl['version'], '2.1.0', '>='), 'the version went up');
	foreach ($tpl['features'] as $f) {
		pg_assert_true(in_array($f, pg_design_template_feature_names(), true), "$f is a feature switch");
	}
	pg_assert_contains('pg-map-list', $tpl['assets']['css'], 'the map block\'s rules ship with the template');
}

// The calendar page places the calendar view, whose dates open the calendar
// event page; both keep the editor's layout. The events page, the footer
// and the calendar link each other.
function test_library_refresh_calendar()
{
	$tpl = _tpl_threads_tpl('pinegrap-library');
	$cal = $tpl['widgets']['library_calendar'];
	pg_assert_same('calendar_view', pg_sw_widget_kind($cal['config']), 'a calendar view');
	pg_assert_same('calendar', $cal['page'], 'on the calendar page');
	pg_assert_same('monthly', $cal['config']['default_view'], 'a month at a time');
	pg_assert_same('monday', $cal['config']['week_start'], 'Monday first');
	pg_assert_same('{{tab:calendar_event}}', $cal['config']['event_page_id'], 'dates open the calendar event page');
	pg_assert_true(empty($cal['config']['calendar_ids']), 'every calendar of the site');
	pg_assert_true(trim($cal['config']['empty_message']) !== '', 'says when the month is empty');
	pg_assert_same('starter', $cal['tree'], 'the editor\'s layout');
	$ev = $tpl['widgets']['library_calendar_event'];
	pg_assert_same('calendar_event_view', pg_sw_widget_kind($ev['config']), 'a calendar event view');
	pg_assert_same('starter', $ev['tree'], 'the editor\'s layout');

	$cal_page = _tpl_threads_page($tpl, 'calendar');
	$ev_page = _tpl_threads_page($tpl, 'calendar_event');
	pg_assert_contains('"templateWidget":"library_calendar"', json_encode($cal_page['tree']), 'the calendar page places the calendar');
	pg_assert_contains('"templateWidget":"library_calendar_event"', json_encode($ev_page['tree']), 'the event page places the event');
	pg_assert_contains('"_fx"', json_encode($cal_page['tree']), 'the calendar page moves');
	pg_assert_false($ev_page['sitemap'], 'a calendar event is out of the sitemap');
	pg_assert_contains('{{page:events}}', json_encode($cal_page['tree']), 'the calendar links the events');
	pg_assert_contains('{{page:calendar}}', json_encode(_tpl_threads_page($tpl, 'events')['tree']), 'the events link the calendar');
	pg_assert_contains('{{page:calendar}}', json_encode($tpl['shared']['footer']['tree']), 'the footer links the calendar');
}

// The contact page's Getting Here section: the Map of places block over the
// Branches on the Map list, whose form writes every branch at Publish.
function test_library_refresh_branch_map()
{
	$tpl = _tpl_threads_tpl('pinegrap-library');
	$contact = json_encode(_tpl_threads_page($tpl, 'contact')['tree']);
	foreach (array('data-pg-map', 'data-pg-map-list', 'data-pg-map-search', 'data-pg-map-sample', 'lib-map-q', '"id":"getting-here"', '#getting-here') as $needle) {
		pg_assert_contains($needle, $contact, "the contact page carries $needle");
	}
	$order = _tpl_threads_order(_tpl_threads_page($tpl, 'contact')['tree']);
	pg_assert_same(array('contact_form', 'branch_places'), $order, 'the form, then the branches under the map');
	$list = $tpl['widgets']['branch_places'];
	pg_assert_same('form_list_view', $list['config']['regionType']);
	pg_assert_same('{{tab:place_entry}}', $list['config']['custom_form_page_id'], 'the list reads the branches');

	$entry = _tpl_threads_page($tpl, 'place_entry');
	pg_assert_same('private', $entry['folder'], 'staff only');
	pg_assert_same(1, $entry['form']['collection'], 'a collection');
	$records = $entry['form']['sample_records'];
	pg_assert_same(3, count($records), 'one record per branch');
	$fields = array('name', 'address', 'hours', 'phone', 'latitude', 'longitude', 'getting_here');
	$form = json_encode($tpl['widgets']['place_form']['tree']);
	foreach ($fields as $f) pg_assert_contains('"value":"' . $f . '"', $form, "the form asks $f");
	foreach ($records as $r) {
		pg_assert_same($fields, array_keys($r), $r['name'] . ': every field');
		pg_assert_true(is_numeric($r['latitude']) && abs((float)$r['latitude']) <= 90, $r['name'] . ': a latitude');
		pg_assert_true(is_numeric($r['longitude']) && abs((float)$r['longitude']) <= 180, $r['name'] . ': a longitude');
		pg_assert_true(trim($r['getting_here']) !== '', $r['name'] . ': the way there');
	}
	pg_assert_contains('{{page:place_entry}}', json_encode($tpl['shared']['staff_bar']['tree']), 'the staff bar adds a branch');
}

// The accessibility statement: a sample-text note, its search section, the
// branches' help rising on view, and the footer's link.
function test_library_refresh_accessibility()
{
	$tpl = _tpl_threads_tpl('pinegrap-library');
	$page = _tpl_threads_page($tpl, 'accessibility');
	$json = json_encode($page['tree']);
	pg_assert_same('public', $page['folder']);
	pg_assert_contains('"id":"lib-accessibility"', $json, 'a search section');
	pg_assert_contains('(WCAG) 2.2', $json, 'names the guidelines');
	pg_assert_contains('"effect":"slide-up"', $json, 'the help rises on view');
	pg_assert_false((bool)preg_match('/\b20[0-9]{2}-[0-9]{2}-[0-9]{2}\b/', $json), 'no fixed date');
	pg_assert_contains('{{page:accessibility}}', json_encode($tpl['shared']['footer']['tree']), 'the footer links it');
}

// The volunteering page: its offer form asks the free days in the site's
// day names and the skills under the names a volunteer programme reads;
// the footer and the about page link it, My Account shows the shifts.
function test_library_refresh_volunteering()
{
	$tpl = _tpl_threads_tpl('pinegrap-library');
	$page = _tpl_threads_page($tpl, 'volunteer');
	pg_assert_same('{{site_email}}', $page['form']['notify_email'], 'the library is told');
	pg_assert_contains('"_fx"', json_encode($page['tree']), 'the page moves');
	$form = json_encode($tpl['widgets']['volunteer_form']['tree']);
	foreach (array('"value":"free_days"', '"value":"skills"', '"value":"email"', '"section":"captcha"', '{{page:privacy}}') as $needle) {
		pg_assert_contains($needle, $form, "the offer form carries $needle");
	}
	foreach (array('Monday', 'Sunday') as $day) pg_assert_contains('"value":' . json_encode(lang($day)), $form, "$day in the site's words");
	pg_assert_contains('{{page:volunteer}}', json_encode($tpl['shared']['footer']['tree']), 'the footer links it');
	pg_assert_contains('{{page:volunteer}}', json_encode(_tpl_threads_page($tpl, 'about')['tree']), 'the about page links it');
	$account = json_encode($tpl['widgets']['my_account']['tree']);
	pg_assert_contains('"section":"volunteering"', $account, 'My Account lists the shifts');
	pg_assert_contains('"eo_visible_if":"has_volunteering"', $account, 'only for a volunteer');
}

// A free time in the group study room is booked on a page of its own: the
// booking widget beside the room request; the request, the spaces page and
// the footer link it, and Publish makes the services.
function test_library_refresh_study_room_booking()
{
	$tpl = _tpl_threads_tpl('pinegrap-library');
	$page = _tpl_threads_page($tpl, 'book_online');
	pg_assert_same('public', $page['folder']);
	pg_assert_contains('"templateWidget":"booking_slots"', json_encode($page['tree']), 'the page places the booking widget');
	pg_assert_contains('{{page:room_booking}}', json_encode($page['tree']), 'the other rooms are asked for');
	pg_assert_contains('"_fx"', json_encode($page['tree']), 'the page moves');
	foreach (array('room_booking', 'spaces') as $key) {
		pg_assert_contains('{{page:book_online}}', json_encode(_tpl_threads_page($tpl, $key)['tree']), "$key links the booking page");
	}
	pg_assert_contains('{{page:book_online}}', json_encode($tpl['shared']['footer']['tree']), 'the footer links the booking page');
	pg_assert_same(array(60, 120), array_column($tpl['booking']['services'], 'minutes'), 'an hour or two');
	foreach ($tpl['booking']['services'] as $s) pg_assert_same(0, $s['price'], 'free');
	$hours = $tpl['booking']['staff']['hours'];
	pg_assert_same(array(1, 2, 3, 4, 5, 6, 7), array_keys($hours), 'open every day');
	pg_assert_same(array(array('09:00', '18:00')), $hours[6], 'the Central Library\'s Saturday');
	pg_assert_same(array(array('12:00', '17:00')), $hours[7], 'the Central Library\'s Sunday');
}

// Publish fills the empty calendar with sample events.
function test_library_refresh_sample_events()
{
	$tpl = _tpl_threads_tpl('pinegrap-library');
	pg_assert_true(isset($tpl['events']) && count($tpl['events']['items']) >= 3, 'sample events');
}

// A Friends price that is reduced shows the lowest price of the last 30
// days under it, on the card and on the about page's band, and nothing
// when the shop has none to show.
function test_library_refresh_friends_reference_price()
{
	$tpl = _tpl_threads_tpl('pinegrap-library');
	foreach (array('friends_catalog', 'friends_band') as $key) {
		$found = false;
		foreach (_tpl_threads_nodes($tpl['widgets'][$key]['tree']) as $n) {
			if (strpos((string)($n['props']['cssClass'] ?? ''), 'pg-hide-if-empty') === false) continue;
			$json = json_encode($n);
			if (strpos($json, '__reference_label') !== false && strpos($json, '__reference_price') !== false) $found = true;
		}
		pg_assert_true($found, "$key shows the reference price, hidden while empty");
	}
}
