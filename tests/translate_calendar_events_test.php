<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for calendar events in the site translation: which texts of an event
 * are read, which calendars the translatable pages show, which events are
 * over, the group and the scope of a save, where the texts are drawn, and
 * which saves open a job (never a visitor's).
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

// The place as the pages print it: the rooms, then the typed place. The
// translation reads the same line, so the two are built in one function.
function test_calendar_event_place_is_one_line()
{
	pg_assert_same('Main hall, Room 2, Side door', pg_calendar_event_place(array('Main hall', 'Room 2'), 'Side door'));
	pg_assert_same('Main hall', pg_calendar_event_place(array('Main hall'), ''));
	pg_assert_same('Garden', pg_calendar_event_place(array(), 'Garden'));
	pg_assert_same('Garden', pg_calendar_event_place(array(null, ''), 'Garden'), 'a deleted room gives no name');
	pg_assert_same('', pg_calendar_event_place(array(), ''));
}

function translate_calendar_events_row($fields = array())
{
	return $fields + array(
		'id' => '7', 'name' => 'Night at the museum', 'short_description' => 'Open until midnight',
		'full_description' => '<p>Bring a <strong>torch</strong>.</p><p>Tea is served.</p>', 'notes' => '<p>Use the side door.</p>',
		'location' => 'Side door', 'all_day' => '0', 'start_time' => '2026-11-09 19:00:00', 'end_time' => '2026-11-09 23:00:00',
		'recurrence' => '0', 'recurrence_number' => '0', 'recurrence_type' => 'week', 'recurrence_month_type' => 'day_of_the_month',
		'recurrence_day_sun' => '1', 'recurrence_day_mon' => '1', 'recurrence_day_tue' => '1', 'recurrence_day_wed' => '1',
		'recurrence_day_thu' => '1', 'recurrence_day_fri' => '1', 'recurrence_day_sat' => '1',
		'reservations' => '0', 'reserve_button_label' => 'Book a place', 'no_remaining_spots_message' => '<p>We are full.</p>',
	);
}

// The group on the screen, the whole-site scan, the scope of a save and its
// name in the updates list.
function test_translate_calendar_events_group()
{
	pg_tr_load();

	$groups = pg_tr_owner_groups();

	pg_assert_true(isset($groups['events']), 'the group is listed');
	pg_assert_same(array('calendar_event'), $groups['events']['types']);
	pg_assert_same(lang('Calendar Events'), $groups['events']['label']);
	pg_assert_same(array(array('calendar_event', '*')), pg_tr_scope_owners('group:events'));
	pg_assert_same(array(array('calendar_event', 7)), pg_tr_scope_owners('calendar_event:7'));
	pg_assert_same($groups['events']['label'], pg_tr_activity_scope_label('calendar_event:7', $groups, array()));

	$extract = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');
	pg_assert_contains("\$groups = array('catalog', 'services', 'events', 'shipping', 'lists', 'mails', 'forms', 'gallery', 'pictures');", $extract, 'the whole site reads them');

	$lines = pg_tr_screen_use_lines(array(array('owner_type' => 'calendar_event', 'owner_id' => 7)), array('calendar_event:7' => 'Night at the museum'));
	pg_assert_same(array('group' => 'events'), $lines[0]['scope']);
	pg_assert_same('Night at the museum', $lines[0]['label']);
	pg_assert_same(4, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/context.php'), "'calendar_event'"), 'the order, the owners, the names and their query');
}

// The texts of an event, in the order its page draws them.
function test_translate_calendar_event_segments()
{
	pg_tr_load();

	$texts = function ($row, $rooms = array(), $notes = false) {
		return array_column(pg_tr_calendar_event_segments($row, $rooms, $notes), 'text');
	};

	pg_assert_same(array('Night at the museum', 'Open until midnight', 'Bring a <strong>torch</strong>.', 'Tea is served.', 'Main hall, Side door'),
		$texts(translate_calendar_events_row(), array('Main hall')), 'the place is the one line the pages print');
	pg_assert_true(in_array('Use the side door.', $texts(translate_calendar_events_row(), array(), true), true), 'the notes only where a page draws them');

	$open = $texts(translate_calendar_events_row(array('reservations' => '1')));
	pg_assert_same(array('Book a place', 'We are full.'), array_slice($open, -2), 'the words of a reservation only where one is taken');

	pg_assert_same(array('name'), array_column(pg_tr_calendar_event_segments(array('name' => 'Fair'), array(), true), 'field'));
	pg_assert_same(array(0, 1, 2, 3, 4), array_column(pg_tr_calendar_event_segments(translate_calendar_events_row(), array(), false), 'position'));
}

// An event that is over is not read; a repeating one is over only after the
// last date it still has.
function test_translate_calendar_event_over()
{
	pg_tr_load();

	$at = function ($time) {
		return strtotime($time);
	};
	$single = translate_calendar_events_row();

	pg_assert_true(pg_tr_calendar_event_open($single, array(), $at('2026-11-09 22:00:00')), 'still on');
	pg_assert_false(pg_tr_calendar_event_open($single, array(), $at('2026-11-10 00:00:00')), 'over');

	$all_day = translate_calendar_events_row(array('all_day' => '1', 'start_time' => '2026-11-09 00:00:00', 'end_time' => '2026-11-09 00:00:00'));
	pg_assert_true(pg_tr_calendar_event_open($all_day, array(), $at('2026-11-09 18:00:00')), 'an all day event lasts its last day');
	pg_assert_false(pg_tr_calendar_event_open($all_day, array(), $at('2026-11-10 00:00:01')));

	$weekly = translate_calendar_events_row(array('recurrence' => '1', 'recurrence_number' => '3'));
	pg_assert_true(pg_tr_calendar_event_open($weekly, array(), $at('2026-11-30 20:00:00')), 'its third repeat is on');
	pg_assert_false(pg_tr_calendar_event_open($weekly, array(), $at('2026-12-01 00:00:00')), 'the rule gives no further date');
	pg_assert_false(pg_tr_calendar_event_open($weekly, array(3), $at('2026-11-24 00:00:00')), 'its last date was removed');
	pg_assert_false(pg_tr_calendar_event_open(translate_calendar_events_row(array('recurrence' => '1', 'recurrence_number' => '1')), array(0, 1), $at('2026-11-01 00:00:00')), 'every date was removed');
	pg_assert_true(pg_tr_calendar_event_open(array('recurrence' => '1', 'recurrence_number' => '2') + $all_day, array(), $at('2026-11-23 18:00:00')), 'an all day repeat lasts its day');
}

// Which calendars the pages show: those the placed widgets and the classic
// calendar pages name; a widget that names none shows every calendar.
function test_translate_calendars_shown()
{
	pg_tr_load();

	$view = json_encode(array('regionType' => 'calendar_view', 'calendar_ids' => array(3, '4')));
	$event = json_encode(array('regionType' => 'calendar_event_view', 'calendar_ids' => array(4)));
	$every = json_encode(array('regionType' => 'calendar_view', 'calendar_ids' => array()));
	$other = json_encode(array('regionType' => 'menu_region', 'calendar_ids' => array(9)));

	pg_assert_same(array(), pg_tr_calendars_of(array(), array()), 'no page shows one');
	pg_assert_same(array(), pg_tr_calendars_of(array($other, null, 'x'), array()), 'another widget shows none');
	pg_assert_same(array(3, 4), pg_tr_calendars_of(array($view, $event), array()));
	pg_assert_same(array(3, 4, 6), pg_tr_calendars_of(array($view), array('6', '4')), 'the classic pages add theirs');
	pg_assert_same(null, pg_tr_calendars_of(array($event, $every), array('6')), 'every calendar');
}

// The read: published, in a calendar a page shows, not over by its stored
// end unless it repeats. No calendar shown reads nothing.
function test_translate_calendar_events_read()
{
	pg_tr_load();

	$sql = pg_tr_calendar_events_sql(array(3, 4), '2026-11-10');

	pg_assert_contains("published = '1'", $sql);
	pg_assert_contains("(end_time >= '2026-11-10 00:00:00' OR (recurrence = '1' AND recurrence_number > 0))", $sql);
	pg_assert_contains('calendar_id IN (3,4)', $sql);
	pg_assert_true(strpos($sql, 'calendar_events.id =') === false);
	pg_assert_contains("calendar_events.id = '7'", pg_tr_calendar_events_sql(array(3), '2026-11-10', '7'), 'one event, on its save');
	pg_assert_true(strpos(pg_tr_calendar_events_sql(null, '2026-11-10'), 'calendar_id IN') === false, 'every calendar');
	pg_assert_contains('INNER JOIN calendars', pg_tr_calendar_events_sql(null, '2026-11-10'), 'a calendar that was deleted shows nothing');
	pg_assert_same('', pg_tr_calendar_events_sql(array(), '2026-11-10'));

	$prune = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');
	pg_assert_contains('pg_tr_calendar_events_prune($page_ids)', $prune, 'an event that is over leaves with the deleted pages');
}

// Where the texts are drawn: what stands in one line with another text is
// translated before it is joined; the .ics files keep the stored wording.
function test_translate_calendar_events_drawn()
{
	$source = function ($file) {
		return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	};
	$calendar = $source('includes/fn/calendar.php');

	// The month grid of the calendar widget prints "19:00 Night at ...".
	pg_assert_contains("\$name = \$user ? \$calendar_event['name'] : pg_tr_data_text((string) \$calendar_event['name']);", $calendar);
	pg_assert_contains("\$short_description = \$user ? \$calendar_event['short_description'] : pg_tr_data_text((string) \$calendar_event['short_description']);", $calendar);

	$start = strpos($calendar, 'function get_calendar_event(');
	pg_assert_true(strpos(substr($calendar, $start, strpos($calendar, 'function get_calendar_event_options(') - $start), 'pg_tr_') === false, 'the stored event, which the .ics files read too');

	pg_assert_contains("h(pg_tr_data_text((string) \$calendar_event['location']))", $source('get_calendar_event_view_screen_content.php'));
	pg_assert_contains("pg_tr_data_text((string) \$calendar_event['name'])", $source('get_order_receipt_in_plain_text.php'));
	pg_assert_contains("\$values['service'] = pg_tr_data_text(\$values['service']);", $source('includes/fn/booking_messages.php'));
	pg_assert_contains("(lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service')) => pg_booking_service_for(pg_tr_data_text((string) \$bm_row['service_name'])", $source('booking_manage.php'));

	$tickets = $source('includes/fn/event_tickets_page.php');
	$views = strpos($tickets, 'function pg_event_tickets_page_views(');
	pg_assert_true(strpos($tickets, "pg_tr_data_text(\$event['name'])") > $views, 'the ticket page');
	pg_assert_true(strpos($tickets, "pg_tr_data_text(\$event['place'])") > $views);
	pg_assert_same(3, substr_count($tickets, 'pg_tr_data_text('), 'with the product; not where the .ics reads the event');
}

// An order's tickets for several events: each name on its own.
function test_translate_calendar_events_account_titles()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_event_tickets.php');

	pg_assert_same('Fair, food and fun, Night', pg_event_tickets_account_titles("Fair, food and fun\nNight"));
	pg_assert_same('', pg_event_tickets_account_titles(null));
	pg_assert_contains("SEPARATOR '\\n'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_event_tickets.php'));
}

// A job is opened by a save of someone who may edit the event ...
function test_translate_calendar_events_saves_open_a_job()
{
	pg_assert_true(in_array('calendar_event', pg_tr_saved_owner_types(), true));
	pg_assert_contains("pg_tr_owner_auto_saved('calendar_event', ", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_calendar_event.php'));
	pg_assert_same(2, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php'), "pg_tr_owner_auto_saved('calendar_event', "), 'the API create and update');
	pg_assert_contains("pg_tr_owner_auto_saved('calendar_event', ", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_calendar_event.php'));

	// A change applied in the Workspace, a new event and a changed one, each
	// once its row and its calendars are written.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, 'function ws_change_write_calendar_event(');
	$writer = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	$call = "pg_tr_owner_auto_saved('calendar_event', \$id, (int) \$viewer['id']);";
	$first = strpos($writer, $call);
	pg_assert_same(2, substr_count($writer, $call), 'the Workspace create and update');
	pg_assert_true($first > strpos($writer, 'INSERT INTO calendar_events_calendars_xref'), 'after the new event is on its calendars');
	pg_assert_true(strpos($writer, $call, $first + 1) > strpos($writer, 'UPDATE calendar_events SET'), 'after the change is written');
}

// ... and by nothing a visitor does.
function test_translate_calendar_events_visitor_opens_no_job()
{
	$files = array('reserve_calendar_event.php', 'get_calendar_event_view_screen_content.php', 'get_calendar_view_screen_content.php', 'tickets.php', 'stock_notify.php',
		'includes/fn/calendar.php', 'includes/fn/calendar_writes.php', 'includes/fn/reservation_spots.php', 'includes/fn/stock_notify.php', 'includes/fn/event_tickets.php',
		'includes/fn/ecommerce.php', 'includes/fn/booking_messages.php', 'includes/fn/booking_manage.php', 'booking_manage.php');

	foreach ($files as $file) {
		pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'pg_tr_owner_auto_saved(') === false, $file);
	}
}

// An event's plain fields are read as the pages print them: a "<" is part
// of the name, and the text is the one the pass over the page looks up.
function test_translate_calendar_event_plain_fields()
{
	pg_tr_load();

	$segments = pg_tr_calendar_event_segments(array('name' => 'Kids <12 & parents', 'short_description' => '<Şişli> walk', 'location' => 'Gate <A'), array(), false);

	pg_assert_same(array('Kids <12 & parents', '<Şişli> walk', 'Gate <A'), array_column($segments, 'text'));
	pg_assert_same(array('text', 'text', 'text'), array_column($segments, 'format'));
	pg_assert_same(pg_tr_hash(pg_tr_normalize('Kids <12 & parents', 'text'), 'text'), $segments[0]['hash']);
	pg_assert_same(array(), pg_tr_calendar_event_segments(array('name' => '2026'), array(), false), 'a number has nothing to translate');
}

// The names in "Used in:" and in the translator's context: a product's keeps
// a "<" that is no markup, an event's stands as it is written.
function test_translate_owner_names_keep_a_less_than()
{
	pg_tr_load();

	pg_assert_same('Cable <5 m, red', pg_tr_owner_name('product', 'Cable <5 m, red'));
	pg_assert_same('Cable red', pg_tr_owner_name('product', '<p>Cable <b>red</b></p>'));
	pg_assert_same('Cables <5 m', pg_tr_owner_name('product_group', 'Cables <5 m'));
	pg_assert_same('Kids <12', pg_tr_owner_name('calendar_event', 'Kids <12'));
	pg_assert_same('Contact', pg_tr_owner_name('form', '<h2>Contact</h2>'));

	foreach (array('context.php' => 'label', 'screen.php' => 'name') as $file => $column) {
		pg_assert_contains("(string) \$row['" . $column . "'])", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/' . $file));
		pg_assert_contains('pg_tr_owner_name($', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/' . $file), $file);
	}
}
