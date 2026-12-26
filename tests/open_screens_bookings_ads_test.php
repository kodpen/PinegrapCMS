<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Bookings, calendar events, calendars, event locations, ads, ad regions and
 * auto dialogs left open while the record changes: what the save takes from
 * the stored record instead of writing the old value back
 * (includes/fn/form_opened_values.php), which screens follow a change, and
 * an agenda or a month exchanged whole (assets/js/pg_record_follow.js).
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
require_once(__DIR__ . '/open_screen_follows_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/ad_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/ad_region_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/auto_dialog_form.php');

// Only what moved and was left alone, for a form drawn from $drawn.
function open_bookings_ads_moved(array $drawn, array $posted, array $stored, array $kinds = array(), array $groups = array())
{
	$opened = pg_form_opened_text($drawn, $kinds + array_fill_keys(array_keys($drawn), 'text'));

	return pg_form_opened_moved($opened, $posted + $drawn, $stored + $drawn, $kinds, $groups);
}

function test_open_bookings_ads_a_moved_value_nobody_typed_is_kept()
{
	list($moved) = open_bookings_ads_moved(array('name' => 'A', 'place' => 'X', 'note' => 'n'), array('note' => 'typed'), array('place' => 'Y', 'note' => 'theirs'));
	pg_assert_same(array('place'), $moved, 'moved and left alone; the typed one is written, the other did not move');

	pg_assert_same(array(array(), ''), pg_form_opened_moved(null, array('name' => 'A'), array('name' => 'B')), 'a form without the field is written as posted');

	list($moved) = open_bookings_ads_moved(array('name' => 'A'), array(), array('calendar_9' => '1'));
	pg_assert_same(array('calendar_9'), $moved, 'a box the form never had is not an unticked one');

	list($moved) = open_bookings_ads_moved(array('a' => '1', 'b' => '2'), array('a' => '5'), array('b' => '3'), array(), array(array('a', 'b')));
	pg_assert_same(array(), $moved, 'fields that mean something together are written together');
}

function test_open_bookings_ads_a_refused_save_starts_from_what_it_took()
{
	list(, $opened) = open_bookings_ads_moved(array('name' => 'A', 'place' => 'X'), array('name' => ''), array('place' => 'Y'));

	// Drawn again with Y; it moves once more before the second save.
	list($moved) = pg_form_opened_moved($opened, array('name' => 'B', 'place' => 'Y'), array('name' => 'A', 'place' => 'Z'));
	pg_assert_same(array('place'), $moved);
	list($moved) = pg_form_opened_moved($opened, array('name' => 'B', 'place' => 'X'), array('name' => 'A', 'place' => 'Z'));
	pg_assert_same(array(), $moved, 'the old value put back by hand is typed');
}

function test_open_bookings_ads_the_editors_own_spelling_is_no_change()
{
	$stored = "<p>Don't miss it &ccedil;</p><p><img src=\"/a.png\"><b>x</b></p>";
	$editor = "<p>Don&#39;t miss it \u{00E7}</p>\r\n\r\n<p><img src=\"/a.png\" /><b>x</b></p>\r\n";

	pg_assert_same(pg_form_opened_digest($stored, 'html'), pg_form_opened_digest($editor, 'html'));
	pg_assert_false(pg_form_opened_digest($stored, 'html') === pg_form_opened_digest(str_replace('miss', 'lose', $editor), 'html'), 'a word is');
	pg_assert_false(pg_form_opened_digest($stored, 'text') === pg_form_opened_digest($editor, 'text'), 'and other columns compare as before');
}

function open_bookings_ads_event(array $changes = array())
{
	$fields = array('name' => 'Concert', 'unpublish_days' => '0', 'full_description' => '<p>a</p>', 'notes' => '', 'no_remaining_spots_message' => '',
		'all_day' => '0', 'start_time' => '2027-03-10 10:00', 'end_time' => '2027-03-10 12:00', 'location' => 'Garden',
		'recurrence' => '0', 'total_recurrence_number' => '1', 'recurrence_type' => '', 'recurrence_month_type' => 'day_of_the_month',
		'reservations' => '1', 'product_id' => '5', 'close_number' => '', 'close_unit' => 'minutes',
		'calendar_1' => '1', 'calendar_2' => '', 'calendar_event_location_1' => '1', 'calendar_event_location_2' => '');

	return $changes + $fields;
}

// The same event as the form posts it back: no box for what is off, the
// select on its first choice, the row of the one ticket kind.
function open_bookings_ads_event_posted(array $changes = array())
{
	return $changes + open_bookings_ads_event(array('unpublish_days' => '', 'all_day' => null, 'recurrence' => null, 'recurrence_type' => 'day',
		'calendar_2' => null, 'calendar_event_location_2' => null, 'kind_places' => array('1'), 'kind_max' => array('')));
}

function open_bookings_ads_event_taken(array $posted, array $stored, array $drawn = array())
{
	$taken = pg_calendar_event_form_moved(pg_calendar_event_form_opened_text(open_bookings_ads_event($drawn)),
		open_bookings_ads_event_posted($posted), open_bookings_ads_event($stored));
	unset($taken['opened_values']);

	return $taken;
}

function test_open_event_moved_meanwhile_keeps_its_time_and_room()
{
	pg_assert_same(array(), open_bookings_ads_event_taken(array('name' => 'Concert B'), array()), 'nothing moved: written as posted');

	$move = array('start_time' => '2027-04-01 15:00', 'end_time' => '2027-04-01 17:00', 'location' => 'Hall', 'calendar_event_location_1' => '', 'calendar_event_location_2' => '1', 'calendar_2' => '1');
	$taken = open_bookings_ads_event_taken(array('name' => 'Concert B'), $move);
	ksort($move);
	ksort($taken);
	pg_assert_same($move, $taken, 'the time, the room and the calendar it was put on');

	$taken = open_bookings_ads_event_taken(array('start_time' => '2027-03-10 11:00'), $move);
	pg_assert_false(isset($taken['start_time']) || isset($taken['end_time']), 'a time typed here is written whole, not half of each');
	pg_assert_same('1', $taken['calendar_event_location_2'], 'the room still follows');
}

function test_open_event_all_day_is_compared_by_the_day()
{
	$day = array('all_day' => '1', 'start_time' => '2027-03-12 00:00', 'end_time' => '2027-03-13 23:59');
	$posted = array('all_day' => '1', 'start_time' => '2027-03-12', 'end_time' => '2027-03-13');

	pg_assert_same(array(), open_bookings_ads_event_taken($posted, $day, $day), 'the box posts the day alone');
	pg_assert_same(array('start_time' => '2027-05-01', 'end_time' => '2027-05-02'),
		open_bookings_ads_event_taken($posted, array('all_day' => '1', 'start_time' => '2027-05-01 00:00', 'end_time' => '2027-05-02 23:59'), $day), 'and takes the day alone');
	pg_assert_same(array('start_time' => '2027-05-01 09:00', 'end_time' => '2027-05-01 10:00', 'all_day' => '0'),
		open_bookings_ads_event_taken($posted, array('start_time' => '2027-05-01 09:00', 'end_time' => '2027-05-01 10:00'), $day), 'one that is timed by now');
}

function test_open_event_tickets_are_one_choice()
{
	$kinds = array('product_id' => '5', 'kind_product' => array('6'), 'kind_places' => array('1', '2'), 'kind_max' => array('', '4'));

	pg_assert_same($kinds, open_bookings_ads_event_taken(array('name' => 'B'), $kinds), 'what is sold, and how many places a piece takes');
	pg_assert_same(array(), open_bookings_ads_event_taken(array('product_id' => '7'), $kinds), 'a product chosen here');
	pg_assert_same(array('close_number' => '2', 'close_unit' => 'hours'), open_bookings_ads_event_taken(array(), array('close_number' => '2', 'close_unit' => 'hours')));
}

function test_open_event_save_takes_it_before_the_checks()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_calendar_event.php');
	$take = strpos($screen, 'pg_calendar_event_form_moved($liveform->get_field_value(\'opened_values\')');

	pg_assert_true(($take !== false) && ($take < strpos($screen, 'pg_calendar_event_form_validate($liveform, $liveform->get_field_value(\'id\'))')), 'the room is checked for the time the event has');
	pg_assert_contains('validate_calendar_access($choice[\'id\'])', pg_test_function_source('pg_calendar_event_form_stored'), 'a calendar out of the person\'s reach is not named by the form');
}

function test_open_booking_never_writes_a_move_back()
{
	$write = pg_test_function_source('pg_booking_agenda_status_write') . pg_test_function_source('pg_booking_agenda_status_sets');

	foreach (array('start_at =', 'end_at =', 'staff_id =', 'service_id =', 'resource_id =') as $column) {
		pg_assert_false(strpos($write, $column), $column . ' the time, the staff member and the room are none of this save\'s');
	}

	// Moved by a visitor or a colleague: the form of before is refused.
	pg_assert_true(pg_booking_agenda_form_stale('1799990000', array('updated_at' => 1799990005, 'start_at' => 1, 'staff_id' => 2)));

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php');
	pg_assert_true(strpos($screen, "\$_POST['updated_at_was']") < strpos($screen, 'pg_booking_agenda_status_write('), 'asked before the write');

	foreach (array('staff_id', 'start_at', 'end_at') as $column) {
		pg_assert_contains($column . ' = ?', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php'), 'a move is the move step\'s');
	}
}

function test_open_ad_moved_to_another_region_stays_there()
{
	$row = array('name' => 'Spring', 'content' => '<p>a</p>', 'caption' => '', 'ad_region_id' => '1', 'label' => 'L', 'sort_order' => '0');
	$drawn = pg_ad_form_stored($row);

	pg_assert_same('', $drawn['sort_order'], 'random order is a blank box');
	list($moved) = open_bookings_ads_moved($drawn, array('label' => 'New'), pg_ad_form_stored(array('ad_region_id' => '2', 'sort_order' => '4') + $row), pg_ad_form_opened_kinds());
	pg_assert_same(array('ad_region_id', 'sort_order'), $moved);

	// The region decides who may edit the ad: the right is asked of the one it is written to.
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_ad.php');
	$keep = strpos($screen, 'pg_form_opened_keep(');
	pg_assert_true(($keep !== false) && ($keep < strpos($screen, 'pg_ad_form_validate($liveform, $user')));
	pg_assert_contains("get_items_user_can_edit('ad_regions', \$user['id'])", pg_test_function_source('pg_ad_form_validate'));
}

function test_open_ad_region_and_dialog_keep_what_moved()
{
	$row = array('id' => '3', 'name' => 'banner', 'display_type' => 'dynamic', 'transition_type' => 'slide', 'transition_duration' => '0', 'slideshow' => '1', 'slideshow_interval' => '5', 'slideshow_continuous' => '0');
	$kinds = pg_ad_region_form_opened_kinds();

	pg_assert_false(array_key_exists('name', pg_ad_region_form_stored($row, false)), 'who may not rename a region posts no name');
	list($moved) = open_bookings_ads_moved(pg_ad_region_form_stored($row, true), array('name' => 'top', 'slideshow_continuous' => null),
		pg_ad_region_form_stored(array('display_type' => 'static', 'slideshow_interval' => '9') + $row, true), $kinds, array(array('slideshow', 'slideshow_interval')));
	pg_assert_same(array('display_type', 'slideshow_interval'), $moved);

	$row = array('name' => 'Popup', 'enabled' => '1', 'url' => '/a', 'page' => '', 'width' => '0', 'height' => '600', 'delay' => '5', 'frequency' => '0',
		'open_on' => 'delay', 'open_scroll' => '50', 'audience' => 'all', 'place' => 'centre', 'content' => 'url', 'component_id' => '0');
	$drawn = pg_auto_dialog_form_stored($row, true);
	pg_assert_same(array('', '600', '', ''), array($drawn['width'], $drawn['height'], $drawn['frequency'], $drawn['component_id']), 'a number that is not set is a blank box');
	pg_assert_false(array_key_exists('content', pg_auto_dialog_form_stored($row, false)), 'a form that does not ask what it shows');
	list($moved) = open_bookings_ads_moved($drawn, array('url' => '/b'), pg_auto_dialog_form_stored(array('enabled' => '0', 'place' => 'top') + $row, true), array('enabled' => 'number'));
	pg_assert_same(array('enabled', 'place'), $moved, 'one switched off meanwhile is not switched on again');
}

function test_open_bookings_ads_screens_joined()
{
	foreach (array('view_bookings' => 'booking', 'view_calendars' => 'calendar', 'view_calendar_event_locations' => 'event_location', 'view_ads' => 'ad', 'view_auto_dialogs' => 'auto_dialog') as $file => $kind) {
		pg_assert_contains("'records' => '" . $kind . "'", file_get_contents(PG_FUNCTIONS_DIR . '/' . $file . '.php'), $file);
	}

	pg_assert_contains("'records' => (\$filter === 'all_ad_regions') ? 'ad_region' : ''", file_get_contents(PG_FUNCTIONS_DIR . '/view_regions.php'));
	pg_assert_contains('data-pg-records="booking" data-pg-records-view="bookings"', file_get_contents(PG_FUNCTIONS_DIR . '/view_bookings.php'), 'the day and the week');
	pg_assert_contains('data-pg-records="calendar_event calendar" data-pg-records-view="calendar_', file_get_contents(PG_FUNCTIONS_DIR . '/calendars.php'), 'the month');

	// The page read again is the screen itself: who may not open the record
	// is refused by its own gate, which stands before any of its values.
	foreach (array(
		'edit_booking' => array('booking', 'pg_booking_agenda_scope_sql($booking_scope)'),
		'edit_calendar_event' => array('calendar_event', "validate_calendar_event_access(\$_REQUEST['id'])"),
		'edit_calendar' => array('calendar', 'validate_calendar_access($id)'),
		'edit_calendar_event_location' => array('event_location', "output_error(lang('Access denied.'))"),
		'edit_ad' => array('ad', "in_array(\$ad_region_id, get_items_user_can_edit('ad_regions'"),
		'edit_ad_region' => array('ad_region', "get_items_user_can_edit('ad_regions'"),
		'edit_auto_dialog' => array('auto_dialog', 'validate_area_access('),
	) as $file => $rule) {
		$screen = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file . '.php');
		$gate = strpos($screen, $rule[1]);
		$form = strrpos($screen, "pg_record_form_attributes('" . $rule[0] . "', ");
		pg_assert_true($gate !== false, $file . ': its gate');
		pg_assert_true($form !== false, $file . ': its form');
		pg_assert_true($gate < $form, $file . ': the gate stands first');
	}
}

function test_open_bookings_ads_saved_line_says_when_and_who()
{
	pg_assert_same('<span id="record_saved_0" data-pg-records-part="saved">&mdash;</span>', pg_record_saved_html(0, 'ann'));
	pg_assert_contains('pg-records-time', pg_record_saved_html(1790000000, 'a<b'), 'the time told from now is no difference of its own');
	pg_assert_contains(' a&lt;b</span>', pg_record_saved_html(1790000000, 'a<b'));
	pg_assert_contains('id="record_saved_1790000000"', pg_record_saved_html(1790000000, ''), 'the save itself is');
}

function test_open_agenda_is_exchanged_whole()
{
	$got = open_screen_follows_form(<<<'JS'
		function View(name, text) { this.name = name; this.textContent = text; this.id = ''; this.isConnected = true; var self = this; this.parentNode = {replaceChild: function (node) { drawn.push(node.textContent); self.isConnected = false; views = [node]; node.isConnected = true; node.parentNode = self.parentNode; }}; }
		View.prototype = {cloneNode: function () { return this; }, querySelectorAll: function () { return []; }, contains: function () { return false; },
			getAttribute: function (n) { return n === 'data-pg-records' ? 'booking' : this.name; }, hasAttribute: function (n) { return n === 'data-pg-records-view'; }};
		var drawn = [], page = null, steps = [];
		document.importNode = function (node) { return node; };
		DOMParser = function () { this.parseFromString = function () { return {querySelector: function (what) { return page && (what === '[data-pg-records-view="' + page.name + '"]') ? page : null; }}; }; };
		live = null; views = [new View('bookings', 'Ann 10:00')]; views[0].pgRecordSays = ':Ann10:00:';
		var step = async function (records) { await tell(records); steps.push([fetched, drawn.length, said.length]); };
		page = new View('bookings', 'Ann 11:00');
		await step([{kind: 'order', id: 7}]);
		await step([{kind: 'booking', id: 7}]);
		await step([{kind: 'booking', id: 7}]);
		page = new View('other', 'Bob'); await step([{kind: 'booking', id: 7}]);
		page = null; await step([{kind: 'booking', id: 7, gone: true}]);
		console.log(JSON.stringify({steps: steps, drawn: drawn}));
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array('Ann 11:00'), $got['drawn']);
	pg_assert_same(array(array(0, 0, 0), array(1, 1, 1), array(2, 1, 1), array(3, 1, 1), array(4, 1, 1)), $got['steps'],
		'another kind asks nothing; a change is drawn and told once; another view of the page, or a page that refuses, changes nothing');
}

// A row on screen has its "Details" cell, the same row drawn again has none yet.
function test_open_list_row_that_says_the_same_is_not_told()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js');
	$from = strpos($source, '    function rowSays(row) {');
	$got = list_table_js_test_node(substr($source, $from, strpos($source, '    /**', $from) - $from) . <<<'JS'
var cell = function (name, text, mark) { return {textContent: text, getAttribute: function () { return name; }, hasAttribute: function (n) { return n === mark; }}; };
var row = function (cells) { return rowSays({cells: cells}); };
console.log(JSON.stringify([
	row([cell('name', 'Spring'), cell('', '', 'data-pg-card-more')]) === row([cell('name', ' Spring ')]),
	row([cell('name', 'Spring'), cell('score', '', 'data-pg-wait')]) === row([cell('name', 'Spring'), cell('score', '7')]),
	row([cell('name', 'Spring')]) === row([cell('name', 'Autumn')])
]));
JS
	);

	if ($got !== null) {
		pg_assert_same(array(true, false, false), $got);
	}
}
