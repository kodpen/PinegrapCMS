<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The site's calendars and their events.
//
// What a booking tool, a newsletter or a mobile app asks of a calendar: which
// calendars there are, and what is on them. An event can be added, changed and
// removed here as far as its words, its times, its calendars and whether it is
// published. Repeats, reservation spots, the product they are sold through,
// the rooms it books and the page a visitor goes to next are built on the
// event's own screen, and are left as they are by a write here.
//
// A repeating event is one row with a rule, and it is answered that way: once,
// with its first start and end and the rule that repeats it, which every
// calendar library on the other side knows how to read. Its dates are worked
// out only against a window a client names (from and to of the list,
// includes/api/calendar_window.php), whose length is bounded.
//
// The times are the site's own wall-clock times, as the event screen stores
// them, written with the site's offset so a reader in another timezone places
// them correctly.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/record_numbers.php');

// Whether the site runs its calendars at all. Answered 503 rather than with an
// empty list when it does not, so an integration can tell "nothing on" from
// "switched off".
function api_calendars_require() {

	if (defined('CALENDARS') && (CALENDARS !== true)) {

		api_fail(503, 'service_unavailable', lang('Calendars are switched off on this site.'));

	}

}

// The calendars the application's owner may open, as an IN list for SQL, or
// null for all of them. The calendar screens open every calendar to roles 0 to
// 2 and the assigned ones to a user with the calendars right, and an
// application never reads more than the person who owns it. $owner is that
// person; left out, the calling application's. A caller without one (Pinegrap
// AI's read in a panel request) passes it.
function api_calendar_ids_visible($owner = null) {

	static $ids = array();

	$owner = api_reads_for($owner);

	if ((int)$owner['role'] < 3) {

		return null;

	}

	$id = (int)$owner['id'];

	// Read anew once the person is asked again (ws_person_ask_again()).
	$key = $id . '.' . (int)($GLOBALS['ws_person_rounds'][$id] ?? 0);

	if (!isset($ids[$key])) {

		$ids[$key] = array();

		foreach (api_rows("SELECT calendar_id FROM users_calendars_xref WHERE user_id = '" . $id . "'") as $row) {

			$ids[$key][] = (int)$row['calendar_id'];

		}

	}

	return $ids[$key];

}

// A stored wall-clock time as ISO-8601 with the site's offset, or null for the
// empty date the table defaults to.
function api_calendar_time($value) {

	$value = (string)$value;

	if (($value === '') || (strpos($value, '0000-00-00') === 0)) {

		return null;

	}

	$unix = strtotime($value);

	return ($unix === false) ? null : date('c', $unix);

}

// The repeat rule of an event, or null for one that happens once. $skipped are
// the numbers of its removed dates.
function api_calendar_event_recurrence($row, $skipped = array()) {

	if ((int)$row['recurrence'] !== 1) {

		return null;

	}

	$rule = array(
		'unit'  => (string)$row['recurrence_type'],
		// How many more times it happens after the first.
		'times' => (int)$row['recurrence_number'],
		'days'  => null,
		'month_by' => null
	);

	// A daily repeat can be limited to days of the week. A weekly repeat is
	// every seven days from its start: the calendar never reads the weekday
	// columns for it, so they are not part of its rule.
	if ($rule['unit'] === 'day') {

		$rule['days'] = array();

		foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {

			if ((int)$row['recurrence_day_' . $day] === 1) {

				$rule['days'][] = $day;

			}

		}

	}

	// A monthly repeat lands on the same date, or on the same weekday of the
	// same week of the month ("the second Tuesday").
	if ($rule['unit'] === 'month') {

		$rule['month_by'] = ($row['recurrence_month_type'] === 'day_of_the_week') ? 'weekday' : 'date';

	}

	// The same in words, with the dates the calendar shows.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_days.php');
	$rule['summary'] = pg_calendar_event_days_told($row, $skipped);

	return $rule;

}

function api_calendar_event_select() {

	return "SELECT calendar_events.id, calendar_events.name, calendar_events.published,
			calendar_events.short_description, calendar_events.full_description, calendar_events.location,
			calendar_events.start_time, calendar_events.end_time, calendar_events.all_day,
			calendar_events.show_start_time, calendar_events.show_end_time,
			calendar_events.recurrence, calendar_events.recurrence_number, calendar_events.recurrence_type,
			calendar_events.recurrence_month_type,
			calendar_events.recurrence_day_sun, calendar_events.recurrence_day_mon, calendar_events.recurrence_day_tue,
			calendar_events.recurrence_day_wed, calendar_events.recurrence_day_thu, calendar_events.recurrence_day_fri,
			calendar_events.recurrence_day_sat,
			calendar_events.reservations, calendar_events.separate_reservations, calendar_events.limit_reservations,
			calendar_events.number_of_initial_spots, calendar_events.product_id,
			calendar_events.unpublish_days,
			" . (pg_schema_has('calendar_events', 'reservations_close_minutes') ? 'calendar_events.reservations_close_minutes' : '0') . " AS reservations_close_minutes,
			calendar_events.created_timestamp, calendar_events.last_modified_timestamp
		FROM calendar_events";

}

// Which calendars each of a set of events is on, and the repeats that were
// cancelled, in one read each.
function api_calendar_event_extras($ids) {

	$extras = array('calendars' => array(), 'skipped' => array(), 'kinds' => array());

	$ids = array_values(array_unique(array_map('intval', $ids)));

	if (empty($ids)) {

		return $extras;

	}

	$in = implode(',', $ids);

	foreach (api_rows("SELECT calendar_event_id, calendar_id FROM calendar_events_calendars_xref
		WHERE calendar_event_id IN (" . $in . ")
		ORDER BY calendar_event_id ASC, calendar_id ASC") as $row) {

		$extras['calendars'][(int)$row['calendar_event_id']][] = (int)$row['calendar_id'];

	}

	foreach (api_rows("SELECT calendar_event_id, recurrence_number FROM calendar_event_exceptions
		WHERE calendar_event_id IN (" . $in . ")
		ORDER BY calendar_event_id ASC, recurrence_number ASC") as $row) {

		$extras['skipped'][(int)$row['calendar_event_id']][] = (int)$row['recurrence_number'];

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
	$extras['kinds'] = pg_event_ticket_kind_rows($ids);

	return $extras;

}

// The shape of an event on the wire. $full adds the long description, which a
// page of fifty events does not need.
function api_calendar_event_present($row, $extras = array(), $full = false) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');


	$id = (int)$row['id'];

	$out = array(
		'id'                => $id,
		'name'              => (string)$row['name'],
		'published'         => ((int)$row['published'] === 1),
		'short_description' => (string)$row['short_description'],
		'location'          => (string)$row['location'],
		'start'             => api_calendar_time($row['start_time']),
		'end'               => api_calendar_time($row['end_time']),
		'all_day'           => ((int)$row['all_day'] === 1),
		// Whether the site shows the clock time with the date. An all-day
		// event and an event whose time is not announced both hide it.
		'show_start_time'   => ((int)$row['show_start_time'] === 1),
		'show_end_time'     => ((int)$row['show_end_time'] === 1),
		'recurrence'        => api_calendar_event_recurrence($row, isset($extras['skipped'][$id]) ? $extras['skipped'][$id] : array()),
		// The numbers of the repeats that were cancelled: 1 is the first
		// repeat after the original date.
		'skipped_occurrences' => isset($extras['skipped'][$id]) ? $extras['skipped'][$id] : array(),
		'calendar_ids'      => isset($extras['calendars'][$id]) ? $extras['calendars'][$id] : array(),
		'reservations'      => array(
			'enabled'         => ((int)$row['reservations'] === 1),
			'per_occurrence'  => ((int)$row['separate_reservations'] === 1),
			'limited'         => ((int)$row['limit_reservations'] === 1),
			'initial_spots'   => (int)$row['number_of_initial_spots'],
			// The product a reservation is sold through, when it is sold: the
			// first of the event's ticket kinds.
			'product_id'      => ((int)$row['product_id'] > 0) ? (int)$row['product_id'] : null,
			'ticket_kinds'    => array_map(function ($kind) {

				return array('product_id' => $kind['product_id'], 'places' => $kind['places'], 'max_per_date' => $kind['max_per_date']);

			}, pg_event_ticket_kinds_of(isset($extras['kinds'][$id]) ? $extras['kinds'][$id] : array(), $row['product_id'])),
			// Minutes before a date's start its sale closes; 0 sells until
			// the date ends.
			'close_minutes'   => (int)$row['reservations_close_minutes']
		),
		// How many days after it ends the event leaves the published calendar.
		'unpublish_days'    => (int)$row['unpublish_days'],
		'created_at'        => api_time($row['created_timestamp']),
		'updated_at'        => api_time($row['last_modified_timestamp']),
		'updated_at_unix'   => (int)$row['last_modified_timestamp']
	);

	if ($full) {

		$out['description'] = (string)$row['full_description'];

	}

	// Only on a list asked for with a window.
	if (isset($extras['in_window'][$id])) {

		$out['in_window'] = $extras['in_window'][$id];

	}

	// Only on the answer to a change that asked for them to be told.
	if (isset($extras['reserved_told'])) {

		$out['reserved_told'] = api_calendar_reserved_told_present($extras['reserved_told']);

	}

	// Only on the answer to a change that moved the event.
	if (array_key_exists('reserved_places', $extras)) {

		$out['reserved_places'] = $extras['reserved_places'];

	}

	return $out;

}

function api_calendar_select() {

	return "SELECT calendars.id, calendars.name, calendars.last_modified_timestamp,
			(SELECT COUNT(*) FROM calendar_events_calendars_xref
				WHERE calendar_events_calendars_xref.calendar_id = calendars.id) AS event_count
		FROM calendars";

}

// The shape of a calendar on the wire.
function api_calendar_present($row) {

	return array(
		'id'          => (int)$row['id'],
		'name'        => (string)$row['name'],
		'event_count' => (int)$row['event_count'],
		'updated_at'  => api_time($row['last_modified_timestamp'])
	);

}

function api_calendars_list($params) {

	api_calendars_list_for(api_current_app()['owner'], $params);

}

// api_calendars_list() for one owner: the calling
// application's, or the person who asked an assistant.
function api_calendars_list_for($owner, $params) {

	api_calendars_require();

	$visible = api_calendar_ids_visible($owner);

	$where = '';

	if ($visible !== null) {

		$where = empty($visible) ? ' WHERE 0' : ' WHERE calendars.id IN (' . implode(',', $visible) . ')';

	}

	$out = array();

	foreach (api_rows(api_calendar_select() . $where . "
		ORDER BY calendars.name ASC, calendars.id ASC") as $row) {

		$out[] = api_calendar_present($row);

	}

	// A site has a handful of calendars, so they come back in one page.
	api_ok_list($out, max(1, count($out)), null);

}

// The events still to come or still running at $now, and every repeating one.
// An event stored without an end (0000-00-00 00:00:00) ends as it starts, as
// pg_calendar_occurrence_ended() counts it. Pure.
function api_calendar_events_upcoming_sql($now) {

	return "(GREATEST(calendar_events.start_time, calendar_events.end_time) >= '" . date('Y-m-d H:i:s', (int)$now) . "' OR calendar_events.recurrence = '1')";

}

function api_calendar_events_list($params) {

	api_calendar_events_list_for(api_current_app()['owner'], $params);

}

// api_calendar_events_list() for one owner: the calling
// application's, or the person who asked an assistant.
function api_calendar_events_list_for($owner, $params) {

	api_calendars_require();

	$where = array();

	$visible = api_calendar_ids_visible($owner);

	if (isset($params['calendar_id'])) {

		if (($visible !== null) && !in_array((int)$params['calendar_id'], $visible, true)) {

			api_fail_not_found(lang('Calendar'));

		}

		$where[] = "calendar_events.id IN (SELECT calendar_event_id FROM calendar_events_calendars_xref
			WHERE calendar_id = '" . (int)$params['calendar_id'] . "')";

	} elseif ($visible !== null) {

		$where[] = empty($visible)
			? "0"
			: "calendar_events.id IN (SELECT calendar_event_id FROM calendar_events_calendars_xref
				WHERE calendar_id IN (" . implode(',', $visible) . "))";

	}

	if (isset($params['published'])) {

		$where[] = "calendar_events.published = '" . ($params['published'] ? '1' : '0') . "'";

	}

	// The stored times are the site's wall clock, so the bounds are turned
	// into the same before they are compared.
	if (isset($params['starts_after'])) {

		$where[] = "calendar_events.start_time >= '" . escape(date('Y-m-d H:i:s', (int)$params['starts_after'])) . "'";

	}

	if (isset($params['starts_before'])) {

		$where[] = "calendar_events.start_time < '" . escape(date('Y-m-d H:i:s', (int)$params['starts_before'])) . "'";

	}

	// Still to come, or still running: what a "what's on" list wants. A
	// repeating event counts, because its later occurrences may be.
	if (!empty($params['upcoming'])) {

		$where[] = api_calendar_events_upcoming_sql(time());

	}

	if (isset($params['updated_since'])) {

		$where[] = "calendar_events.last_modified_timestamp >= '" . (int)$params['updated_since'] . "'";

	}

	if (isset($params['search']) && $params['search'] !== '') {

		$search = escape(escape_like($params['search']));

		$where[] = "(calendar_events.name LIKE '%" . $search . "%' OR calendar_events.location LIKE '%" . $search . "%')";

	}

	// What is on in a window of days, a repeating event by each of its dates.
	require_once(dirname(__DIR__) . '/calendar_window.php');

	$window = api_calendar_window($params);

	if ($window !== null) {

		api_calendar_window_list($where, $window, $params);

	}

	// Paged in date order, the order a calendar is read in. The cursor holds
	// the start of the last event handed out and its id, which breaks the tie
	// between events that start at the same moment.
	$cursor_clause = '';

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$start = escape(date('Y-m-d H:i:s', $cursor['v']));

		$cursor_clause = "(calendar_events.start_time > '" . $start . "'
			OR (calendar_events.start_time = '" . $start . "' AND calendar_events.id > '" . $cursor['i'] . "'))";

	}

	$paged_where = $where;

	if ($cursor_clause !== '') {

		$paged_where[] = $cursor_clause;

	}

	$where_sql = empty($paged_where) ? '' : ' WHERE ' . implode(' AND ', $paged_where);

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = api_rows(api_calendar_event_select() . $where_sql . "
		ORDER BY calendar_events.start_time ASC, calendar_events.id ASC
		LIMIT " . ($limit + 1));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	$next_cursor = null;

	if ($has_more && !empty($rows)) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_cursor_encode((int)strtotime($last['start_time']), $last['id']);

	}

	$total = null;

	if (!empty($params['include_count'])) {

		$total = (int)api_value("SELECT COUNT(*) FROM calendar_events"
			. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)));

	}

	$extras = api_calendar_event_extras(array_map(function ($row) { return $row['id']; }, $rows));

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_calendar_event_present($row, $extras);

	}

	api_ok_list($out, $limit, $next_cursor, $total);

}

function api_calendar_events_get($params) {

	api_calendar_events_get_for(api_current_app()['owner'], $params);

}

// api_calendar_events_get() for one owner: the calling
// application's, or the person who asked an assistant.
function api_calendar_events_get_for($owner, $params) {

	api_calendars_require();

	$id = (int)$params['id'];

	$row = api_row(api_calendar_event_select() . " WHERE calendar_events.id = '" . $id . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Calendar event'));

	}

	$extras = api_calendar_event_extras(array($id));

	// An event on none of the owner's calendars is answered like one that does
	// not exist.
	$visible = api_calendar_ids_visible($owner);

	if (($visible !== null) && !array_intersect(isset($extras['calendars'][$id]) ? $extras['calendars'][$id] : array(), $visible)) {

		api_fail_not_found(lang('Calendar event'));

	}

	api_ok(api_calendar_event_present($row, $extras, true));

}

// What api_calendar_event_present() returns, declared for the OpenAPI document.
// description is added by the single-event endpoint only, in_window by a list
// asked for with from or to, reserved_told by a change sent with notify_reserved, reserved_places by a change that moves it.
function api_calendar_event_schema() {

	return array(
		'id'                => 'integer',
		'name'              => 'string',
		'published'         => 'boolean',
		'short_description' => 'string',
		'location'          => 'string',
		'start'             => 'string?',
		'end'               => 'string?',
		'all_day'           => 'boolean',
		'show_start_time'   => 'boolean',
		'show_end_time'     => 'boolean',
		'recurrence'        => 'CalendarRecurrence?',
		'skipped_occurrences' => 'integer[]',
		'calendar_ids'      => 'integer[]',
		'reservations'      => array(
			'enabled'        => 'boolean',
			'per_occurrence' => 'boolean',
			'limited'        => 'boolean',
			'initial_spots'  => 'integer',
			'product_id'     => 'integer?',
			'ticket_kinds'   => array(array(
				'product_id'   => 'integer',
				'places'       => 'integer',
				'max_per_date' => 'integer'
			)),
			'close_minutes'  => 'integer'
		),
		'unpublish_days'    => 'integer',
		'created_at'        => 'datetime?',
		'updated_at'        => 'datetime?',
		'updated_at_unix'   => 'integer',
		'description'       => 'string',
		'in_window'         => 'CalendarInWindow',
		'reserved_told'     => 'CalendarReservedTold',
		'reserved_places'   => 'integer?'
	);

}

// How many places are reserved on the event's dates still to come: the number
// the event screen's Delete question says (pg_calendar_event_places_reserved()).
// Null while the shop is off, since its orders are not read then. Asked before
// the first write; its file is loaded by the calls that need it alone.
function api_calendar_event_reserved_places($id) {

	if (defined('ECOMMERCE') && (ECOMMERCE != true)) {

		return null;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

	return pg_calendar_event_places_reserved($id);

}

// Whether the columns a change writes give those who reserved another time or
// place: the start, the end, all day or the location becomes another. Pure.
function api_calendar_event_moved_by($row, $set) {

	foreach (array('start_time', 'end_time', 'all_day', 'location') as $column) {

		if (isset($set[$column]) && ((string)$set[$column] !== (string)$row[$column])) {

			return true;

		}

	}

	return false;

}

// How many of the people who reserved were told of a change, of
// pg_calendar_event_notice_send(). Nobody is named and no number is answered:
// whoever has to be called stands on the orders.
function api_calendar_reserved_told_present($sent) {

	return array(
		'people'   => (int)$sent['people'],
		'email'    => (int)$sent['told'],
		'text'     => (int)$sent['texted'],
		// E-mails kept in the queue of a site no scheduled job sends from.
		'waiting'  => (int)$sent['waiting'],
		'not_told' => (int)$sent['failed']
	);

}

function api_calendar_reserved_told_schema() {

	return array(
		'people'   => 'integer',
		'email'    => 'integer',
		'text'     => 'integer',
		'waiting'  => 'integer',
		'not_told' => 'integer'
	);

}

// A repeat rule, declared as an object of its own so the event can carry it as
// nullable.
function api_calendar_recurrence_schema() {

	return array(
		'unit'     => 'string',
		'times'    => 'integer',
		'days'     => 'string[]?',
		'month_by' => 'string?',
		'summary'  => 'string'
	);

}

// The dates of an event in the window a list was asked for with
// (api_calendar_window_told()).
function api_calendar_in_window_schema() {

	return array(
		'count'   => 'integer?',
		'dates'   => array(array(
			'number' => 'integer',
			'start'  => 'datetime',
			'end'    => 'datetime?'
		)),
		'summary' => 'string?'
	);

}

function api_calendar_schema() {

	return array(
		'id'          => 'integer',
		'name'        => 'string',
		'event_count' => 'integer',
		'updated_at'  => 'datetime?'
	);

}

/* ----- Writes ------------------------------------------------------------- */

// Whether the account behind the application may publish events. Roles 0 to 2
// always may; a user with the calendars right only when publishing was given
// to them as well, and without it the event screens neither publish an event
// nor open a published one for editing.
function api_calendar_owner_publishes() {

	$app = api_current_app();

	if ((int)$app['owner']['role'] < 3) {

		return true;

	}

	$value = api_value("SELECT user_publish_calendar_events FROM user WHERE user_id = '" . (int)$app['owner']['id'] . "' LIMIT 1");

	return in_array(strtolower(trim((string)$value)), array('yes', '1', 'true'), true);

}

// Tells those who may publish, in the bell, that an event saved or deleted by
// the application waits for them, or no longer; its owner is who saved it.
// The file is loaded before the call: PHP looks the function up before it
// reads the call's arguments.
function api_calendar_event_waits($id) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_waits.php');

	$app = api_current_app();

	pg_calendar_event_waits_saved($id, array(
		'role'                    => (int)$app['owner']['role'],
		'publish_calendar_events' => api_calendar_owner_publishes(),
		'username'                => (string)$app['owner']['username']
	));

}

function api_calendar_publish_refused() {

	api_fail(403, 'forbidden', lang('The account that owns this application may not publish calendar events.'));

}

// The first calendar of a write that does not exist or that the owner may not
// open, or 0 when there is none. $kept are the calendars the event is on
// already: GET lists them all, those hidden from a user-role owner too, and a
// client that sends them back as it read them leaves them as they are.
function api_calendar_ids_refused($ids, $found, $visible, $kept = array()) {

	foreach ($ids as $calendar_id) {

		if (!in_array($calendar_id, $found, true)) {

			return $calendar_id;

		}

		if (($visible !== null) && !in_array($calendar_id, $visible, true) && !in_array($calendar_id, $kept, true)) {

			return $calendar_id;

		}

	}

	return 0;

}

// The calendars a write names. Each one has to exist and be one the owner may
// open or one the event is on already ($kept), and an event is always on at
// least one the owner may open.
function api_calendar_ids_in($raw, $kept = array()) {

	$ids = array();

	foreach ((array)$raw as $value) {

		$calendar_id = (int)$value;

		if (($calendar_id > 0) && !in_array($calendar_id, $ids, true)) {

			$ids[] = $calendar_id;

		}

	}

	if (empty($ids)) {

		api_fail_validation(lang('Please select at least one calendar.'), 'calendar_ids');

	}

	$found = array();

	foreach (api_rows("SELECT id FROM calendars WHERE id IN (" . implode(',', $ids) . ")") as $row) {

		$found[] = (int)$row['id'];

	}

	$visible = api_calendar_ids_visible();

	$refused = api_calendar_ids_refused($ids, $found, $visible, array_map('intval', (array)$kept));

	if ($refused > 0) {

		api_fail_validation(lang(array(
			'string' => 'There is no calendar with the id {var:1} that this application may use.',
			'vars'   => array($refused)
		)), 'calendar_ids');

	}

	if (($visible !== null) && !array_intersect($ids, $visible)) {

		api_fail_validation(lang('Please select at least one calendar.'), 'calendar_ids');

	}

	return $ids;

}

// The start and end an event is stored with, from two moments, the way the
// event screens store them: an all-day event runs from 00:00 on its first day
// to 23:59 on its last, and any other event ends after it starts. Returns the
// two wall-clock times, or null when the end comes too early.
function api_calendar_event_times($start, $end, $all_day) {

	if ($all_day) {

		$first = date('Y-m-d', (int)$start);

		$last = date('Y-m-d', (int)$end);

		if ($last < $first) {

			return null;

		}

		return array($first . ' 00:00:00', $last . ' 23:59:00');

	}

	if ((int)$end <= (int)$start) {

		return null;

	}

	return array(date('Y-m-d H:i:s', (int)$start), date('Y-m-d H:i:s', (int)$end));

}

function api_calendar_event_times_refused($all_day) {

	api_fail_validation($all_day
		? lang('Please enter an end date that is on or after the start date.')
		: lang('Please enter an end date & time that is after the start date & time.'), 'end');

}

// The event a write is about, answered like one that does not exist when it is
// on none of the owner's calendars, and closed to an owner who may not
// publish once it is published, as its screen is.
function api_calendar_event_writable_or_fail($id) {

	$id = (int)$id;

	$row = api_row(api_calendar_event_select() . " WHERE calendar_events.id = '" . $id . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Calendar event'));

	}

	$extras = api_calendar_event_extras(array($id));

	$on = isset($extras['calendars'][$id]) ? $extras['calendars'][$id] : array();

	$visible = api_calendar_ids_visible();

	if (($visible !== null) && !array_intersect($on, $visible)) {

		api_fail_not_found(lang('Calendar event'));

	}

	if (((int)$row['published'] === 1) && !api_calendar_owner_publishes()) {

		api_fail(403, 'forbidden', lang('This event is published, and the account that owns this application may not publish calendar events, so it cannot change or remove it.'));

	}

	$row['calendar_ids'] = $on;

	return $row;

}

// The rooms an event books (the locations on its screen) are kept free of
// double bookings by that screen, and a one-off event moved here is checked
// the same way. A repeating event is checked repeat by repeat on its own
// screen, so its times are not moved from here while it books a room.
function api_calendar_event_rooms_or_fail($row, $times) {

	$rooms = api_rows("SELECT calendar_event_locations.id, calendar_event_locations.name
		FROM calendar_events_calendar_event_locations_xref
		INNER JOIN calendar_event_locations
			ON calendar_event_locations.id = calendar_events_calendar_event_locations_xref.calendar_event_location_id
		WHERE calendar_events_calendar_event_locations_xref.calendar_event_id = '" . (int)$row['id'] . "'");

	if (empty($rooms)) {

		return;

	}

	if ((int)$row['recurrence'] === 1) {

		api_fail(409, 'repeating_event_books_room', lang('This repeating event books a room. Move it on its own screen, which checks every repeat against the room\'s other bookings.'), 'start');

	}

	foreach ($rooms as $room) {

		if (check_calendar_event_location_availability($room['id'], $times[0], $times[1], (string)(int)$row['id']) !== 'available') {

			api_fail(409, 'room_taken', lang(array(
				'string' => 'The room {var:1} is booked by another event at that time.',
				'vars'   => array((string)$room['name'])
			)), 'start');

		}

	}

}

// Whether the publishing fields a write sends would publish the event or
// change when it leaves the published calendar. $row is the stored event, or
// null for a new one, which starts unpublished with 45 days.
function api_calendar_publish_fields_change($params, $row) {

	if (isset($params['published']) && $params['published']) {

		return true;

	}

	if (isset($params['unpublish_days'])) {

		$stored = ($row === null) ? 45 : (int)$row['unpublish_days'];

		return ((int)$params['unpublish_days'] !== $stored);

	}

	return false;

}

// The words and switches a write sends, as columns. Publishing is refused to
// an owner who may not publish; published=false and unpublish_days as stored
// change nothing and pass, so an event can be sent back as GET answers it.
function api_calendar_event_fields_in($params, $row = null) {

	$set = array();

	if (isset($params['name'])) {

		if (trim((string)$params['name']) === '') {

			api_fail_validation(lang('Name is required.'), 'name');

		}

		$set['name'] = trim((string)$params['name']);

	}

	foreach (array('short_description' => 'short_description', 'location' => 'location') as $param => $column) {

		if (isset($params[$param])) {

			$set[$column] = (string)$params[$param];

		}

	}

	// The long description is printed as it is on the public calendar, so what
	// arrives from outside is cut down to the formatting the editor makes.
	if (isset($params['description'])) {

		$set['full_description'] = prepare_rich_text_editor_content_for_input(pg_sanitize_rich_text((string)$params['description'], 'staff'));

	}

	foreach (array('show_start_time', 'show_end_time') as $switch) {

		if (isset($params[$switch])) {

			$set[$switch] = $params[$switch] ? '1' : '0';

		}

	}

	if (isset($params['published']) || isset($params['unpublish_days'])) {

		if (api_calendar_publish_fields_change($params, $row) && !api_calendar_owner_publishes()) {

			api_calendar_publish_refused();

		}

		if (isset($params['published'])) {

			$set['published'] = $params['published'] ? '1' : '0';

		}

		if (isset($params['unpublish_days'])) {

			$set['unpublish_days'] = (string)(int)$params['unpublish_days'];

		}

	}

	return $set;

}

// $more holds what a change adds to the event: reserved_places.
function api_calendar_event_answer($id, $status = 200, $told = null, $more = array()) {

	$id = (int)$id;

	$row = api_row(api_calendar_event_select() . " WHERE calendar_events.id = '" . $id . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Calendar event'));

	}

	$extras = api_calendar_event_extras(array($id)) + $more;

	if ($told !== null) {

		$extras['reserved_told'] = $told;

	}

	api_ok(api_calendar_event_present($row, $extras, true), $status);

}

function api_calendar_events_create($params) {

	api_calendars_require();

	$app = api_current_app();

	$set = api_calendar_event_fields_in($params);

	if (!isset($set['name'])) {

		api_fail_validation(lang('Name is required.'), 'name');

	}

	$calendar_ids = api_calendar_ids_in(isset($params['calendar_ids']) ? $params['calendar_ids'] : array());

	$all_day = !empty($params['all_day']);

	$times = api_calendar_event_times($params['start'], $params['end'], $all_day);

	if ($times === null) {

		api_calendar_event_times_refused($all_day);

	}

	// The event screen's starting values for everything not sent: shown with
	// its times, unpublished, gone from the published calendar 45 days after
	// it ends, and no repeat, reservation or room.
	$set += array(
		'published'         => '0',
		'unpublish_days'    => '45',
		'short_description' => '',
		'full_description'  => '',
		'location'          => '',
		'show_start_time'   => '1',
		'show_end_time'     => '1'
	);

	$set += array(
		'all_day'                    => $all_day ? '1' : '0',
		'start_time'                 => $times[0],
		'end_time'                   => $times[1],
		'notes'                      => '',
		'recurrence'                 => '0',
		'recurrence_number'          => '0',
		'recurrence_type'            => 'day',
		'recurrence_day_sun'         => '1',
		'recurrence_day_mon'         => '1',
		'recurrence_day_tue'         => '1',
		'recurrence_day_wed'         => '1',
		'recurrence_day_thu'         => '1',
		'recurrence_day_fri'         => '1',
		'recurrence_day_sat'         => '1',
		'recurrence_month_type'      => 'day_of_the_month',
		'reservations'               => '0',
		'separate_reservations'      => '1',
		'limit_reservations'         => '1',
		'number_of_initial_spots'    => '1',
		'no_remaining_spots_message' => '<p>' . lang('Sorry, we are not accepting any more reservations at this time.') . '</p>',
		'reserve_button_label'       => lang('Reserve'),
		'product_id'                 => '0',
		'next_page_id'               => '0'
	);

	api_dry_run_stop('created', 'calendar_event', array(
		'name'         => $set['name'],
		'start'        => api_calendar_time($times[0]),
		'end'          => api_calendar_time($times[1]),
		'calendar_ids' => $calendar_ids,
		'published'    => ($set['published'] === '1')
	));

	$owner_id = (int)$app['owner']['id'];

	$columns = array();

	foreach ($set as $column => $value) {

		$columns[] = $column . " = '" . escape((string)$value) . "'";

	}

	api_exec("INSERT INTO calendar_events SET " . implode(', ', $columns) . ",
		created_user_id = '" . $owner_id . "', created_timestamp = UNIX_TIMESTAMP(),
		last_modified_user_id = '" . $owner_id . "', last_modified_timestamp = UNIX_TIMESTAMP()");

	$id = api_insert_id();

	if ($id <= 0) {

		api_fail_server();

	}

	foreach ($calendar_ids as $calendar_id) {

		api_exec("INSERT INTO calendar_events_calendars_xref (calendar_event_id, calendar_id)
			VALUES ('" . $id . "', '" . (int)$calendar_id . "')");

	}

	// Its line names the calendars it was put on.
	pg_audit_record('create', 'calendar_events', $id);

	// Those who may publish read in the bell that it waits, or no longer.
	api_calendar_event_waits($id);

	// Translate on save: the event's texts go to the engine.
	pg_tr_owner_auto_saved('calendar_event', $id, $owner_id);

	log_activity(lang(array(
		'string' => 'Calendar event ({var:1}) was created through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($set['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_calendar_event_answer($id, 201);

}

// Whether a change moves a repeating event's repeats to other days, by the
// event screen's rule. The repeat pattern is not written through the API, so
// only the start decides; null when no time was sent.
function api_calendar_event_repeats_moved($row, $start_time) {

	if ($start_time === null) {

		return false;

	}

	return pg_calendar_event_exceptions_moved(array('start_time' => $row['start_time']), array('start_time' => $start_time));

}

function api_calendar_events_update($params) {

	api_calendars_require();

	$app = api_current_app();

	$row = api_calendar_event_writable_or_fail($params['id']);

	$id = (int)$row['id'];

	$set = api_calendar_event_fields_in($params, $row);

	$moved = false;

	// The times are worked out again from what is sent and what is stored
	// whenever one of the three changes, so switching all_day alone turns the
	// stored times into whole days and back.
	if (isset($params['start']) || isset($params['end']) || isset($params['all_day'])) {

		$all_day = isset($params['all_day']) ? (bool)$params['all_day'] : ((int)$row['all_day'] === 1);

		$start = isset($params['start']) ? (int)$params['start'] : (int)strtotime($row['start_time']);

		$end = isset($params['end']) ? (int)$params['end'] : (int)strtotime($row['end_time']);

		$times = api_calendar_event_times($start, $end, $all_day);

		if ($times === null) {

			api_calendar_event_times_refused($all_day);

		}

		if (($times[0] !== date('Y-m-d H:i:s', strtotime($row['start_time']))) || ($times[1] !== date('Y-m-d H:i:s', strtotime($row['end_time'])))) {

			api_calendar_event_rooms_or_fail($row, $times);

			$moved = true;

		}

		$set['all_day'] = $all_day ? '1' : '0';
		$set['start_time'] = $times[0];
		$set['end_time'] = $times[1];

	}

	// The calendars sent replace the ones the owner may open; a calendar the
	// owner cannot see keeps the event, as on the event screen.
	$calendars = null;

	if (isset($params['calendar_ids'])) {

		$calendars = api_calendar_ids_in($params['calendar_ids'], $row['calendar_ids']);

	}

	if (empty($set) && ($calendars === null)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	// A cancelled repeat is stored by its number in the series, not by its
	// date, so once the first day moves the number points at a different day:
	// the cancelled day would come back and the repeat now on that number
	// would drop off the calendar. A new clock time keeps them, as on the
	// event screen.
	$skipped = api_calendar_event_repeats_moved($row, isset($set['start_time']) ? $set['start_time'] : null)
		? (int)api_value("SELECT COUNT(*) FROM calendar_event_exceptions WHERE calendar_event_id = '" . $id . "'")
		: 0;

	$detail = array(
		'id'      => $id,
		'changes' => array_merge(array_keys($set), ($calendars === null) ? array() : array('calendar_ids'))
	);

	if ($skipped > 0) {

		$detail['skipped_occurrences_cleared'] = $skipped;

	}

	// Said whether or not they are to be told, as the event screen warns.
	$reserved = api_calendar_event_moved_by($row, $set) ? array('reserved_places' => api_calendar_event_reserved_places($id)) : array();

	$detail += $reserved;

	api_dry_run_stop('updated', 'calendar_event', $detail);

	$audit_before = pg_audit_fetch('calendar_events', $id);

	if (!empty($set)) {

		// The reminders that wait for the event go with it to its new time.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');

		$reserved_before = pg_calendar_event_notice_before($id, !empty($params['notify_reserved']));

		$waiting_messages = $moved ? pg_calendar_event_messages_waiting($id) : array();

		// So do the door's entries of a series, which are kept by date number.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_checkins_moved.php');

		$entered_days = pg_event_checkins_before($id);

		$columns = array();

		foreach ($set as $column => $value) {

			$columns[] = $column . " = '" . escape((string)$value) . "'";

		}

		api_exec("UPDATE calendar_events SET " . implode(', ', $columns) . ",
				last_modified_user_id = '" . (int)$app['owner']['id'] . "', last_modified_timestamp = UNIX_TIMESTAMP()
			WHERE id = '" . $id . "'");

	} else {

		api_exec("UPDATE calendar_events SET last_modified_user_id = '" . (int)$app['owner']['id'] . "',
				last_modified_timestamp = UNIX_TIMESTAMP()
			WHERE id = '" . $id . "'");

	}

	if ($skipped > 0) {

		api_exec("DELETE FROM calendar_event_exceptions WHERE calendar_event_id = '" . $id . "'");

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_back.php');

		pg_calendar_event_back_forget($id);

	}

	// Once the skipped dates are cleared: a series starts with the first left.
	if (!empty($set)) {

		pg_calendar_event_messages_follow($id, $waiting_messages);

		pg_event_checkins_follow($id, $entered_days);

	}

	if ($calendars !== null) {

		$visible = api_calendar_ids_visible();

		foreach (array_diff($row['calendar_ids'], $calendars) as $calendar_id) {

			if (($visible === null) || in_array((int)$calendar_id, $visible, true)) {

				api_exec("DELETE FROM calendar_events_calendars_xref
					WHERE calendar_event_id = '" . $id . "' AND calendar_id = '" . (int)$calendar_id . "'");

			}

		}

		foreach (array_diff($calendars, $row['calendar_ids']) as $calendar_id) {

			api_exec("INSERT INTO calendar_events_calendars_xref (calendar_event_id, calendar_id)
				VALUES ('" . $id . "', '" . (int)$calendar_id . "')");

		}

	}

	// One line for the event's own fields and its calendars.
	pg_audit_record('update', 'calendar_events', $id, $audit_before);

	// Those who may publish read in the bell that it waits, or no longer.
	api_calendar_event_waits($id);

	pg_tr_owner_auto_saved('calendar_event', $id, (int)$app['owner']['id']);

	log_activity(lang(array(
		'string' => 'Calendar event ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array(isset($set['name']) ? $set['name'] : (string)$row['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	$told = null;

	if (!empty($set)) {

		$sent = pg_calendar_event_notice_send($reserved_before, $app['owner']['username']);
		$told = !empty($params['notify_reserved']) ? $sent : null;

	}

	api_calendar_event_answer($id, 200, $told, $reserved);

}

// With what goes with it, as on the event screen: the cancelled repeats, its
// calendars and rooms, and the spots left for reservations.
function api_calendar_events_delete($params) {

	api_calendars_require();

	$app = api_current_app();

	$row = api_calendar_event_writable_or_fail($params['id']);

	$id = (int)$row['id'];

	// Said whether or not they are to be told, as the event screen's question.
	$reserved_places = api_calendar_event_reserved_places($id);

	api_dry_run_stop('deleted', 'calendar_event', array('id' => $id, 'name' => (string)$row['name'], 'reserved_places' => $reserved_places));

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_orders.php');

	$reserved_before = pg_calendar_event_notice_before($id, !empty($params['notify_reserved']));

	$reserved_orders = pg_calendar_event_orders_reserved($id);

	$audit_before = pg_audit_fetch('calendar_events', $id);

	api_exec("DELETE FROM calendar_events WHERE id = '" . $id . "'");

	pg_audit_record('delete', 'calendar_events', $id, $audit_before);

	api_exec("DELETE FROM calendar_event_exceptions WHERE calendar_event_id = '" . $id . "'");

	api_exec("DELETE FROM calendar_events_calendars_xref WHERE calendar_event_id = '" . $id . "'");

	api_exec("DELETE FROM calendar_events_calendar_event_locations_xref WHERE calendar_event_id = '" . $id . "'");

	api_exec("DELETE FROM remaining_reservation_spots WHERE calendar_event_id = '" . $id . "'");

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
	pg_event_ticket_kinds_forget_event($id);

	pg_stock_notify_forget_event($id);

	// So do the people kept of its cancelled dates and its line in the bell.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_back.php');
	pg_calendar_event_back_forget($id);
	api_calendar_event_waits($id);

	log_activity(lang(array(
		'string' => 'Calendar event ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).',
		'vars'   => array((string)$row['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	pg_calendar_event_orders_kept((string)$row['name'], $reserved_orders, $app['owner']['username']);

	$sent = pg_calendar_event_notice_send($reserved_before, $app['owner']['username']);
	$answer = array('id' => $id, 'deleted' => true);

	if (!empty($params['notify_reserved'])) {

		$answer['reserved_told'] = api_calendar_reserved_told_present($sent);

	}

	$answer['reserved_places'] = $reserved_places;

	api_ok($answer);

}

/* ----- Calendar writes ---------------------------------------------------- */

// A calendar the owner may open, or 404: one outside the assigned calendars of
// a user with the calendars right is answered as if it did not exist.
function api_calendar_or_fail($id) {

	$id = (int)$id;

	$row = api_row(api_calendar_select() . " WHERE calendars.id = '" . $id . "' LIMIT 1");

	$visible = api_calendar_ids_visible();

	if (($row === null) || (($visible !== null) && !in_array($id, $visible, true))) {

		api_fail_not_found(lang('Calendar'));

	}

	return $row;

}

// The name a calendar write sends: required and unused by another calendar,
// as on the calendar screens (pg_calendar_form_validate_name()).
function api_calendar_name_in($name, $except_id = 0) {

	$name = trim((string)$name);

	if ($name === '') {

		api_fail_validation(lang('Name is required.'), 'name');

	}

	$taken = pg_calendar_name_taken($name, $except_id);

	if ($taken === null) {

		api_fail_server();

	}

	if ($taken) {

		api_fail(409, 'name_taken', lang('The name that you entered is already in use, so please enter a different name.'), 'name');

	}

	return $name;

}

function api_calendar_log($string, $name) {

	$app = api_current_app();

	log_activity(lang(array(
		'string' => $string,
		'vars'   => array($name, $app['name'], $app['api_key'])
	)), $app['owner']['username']);

}

// A new calendar, as on add_calendar.php: that screen is closed to the user
// role, which reaches only the calendars assigned to it.
function api_calendars_create($params) {

	api_calendars_require();

	$app = api_current_app();

	if ((int)$app['owner']['role'] >= 3) {

		api_fail(403, 'forbidden', lang('The account that owns this application may not create calendars.'));

	}

	$name = api_calendar_name_in(isset($params['name']) ? $params['name'] : '');

	api_dry_run_stop('created', 'calendar', array('name' => $name));

	$id = pg_calendar_save(0, $name, (int)$app['owner']['id']);

	if ($id <= 0) {

		api_fail_server();

	}

	api_calendar_log('Calendar ({var:1}) was created through the API by the application {var:2} (key {var:3}).', $name);

	api_ok(api_calendar_present(api_calendar_or_fail($id)), 201);

}

// A calendar's name, as on edit_calendar.php.
function api_calendars_update($params) {

	api_calendars_require();

	$app = api_current_app();

	$row = api_calendar_or_fail($params['id']);

	$id = (int)$row['id'];

	if (!isset($params['name'])) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	$name = api_calendar_name_in($params['name'], $id);

	api_dry_run_stop('updated', 'calendar', array('id' => $id, 'changes' => array('name')));

	if (pg_calendar_save($id, $name, (int)$app['owner']['id']) <= 0) {

		api_fail_server();

	}

	api_calendar_log('Calendar ({var:1}) was changed through the API by the application {var:2} (key {var:3}).', $name);

	api_ok(api_calendar_present(api_calendar_or_fail($id)));

}

// An empty calendar, with its user assignments and its place in the calendar
// views. One that still holds events is refused, as on edit_calendar.php.
function api_calendars_delete($params) {

	api_calendars_require();

	$row = api_calendar_or_fail($params['id']);

	$id = (int)$row['id'];

	$events = pg_calendar_event_count($id);

	if ($events === null) {

		api_fail_server();

	}

	if ($events > 0) {

		api_fail(409, 'calendar_has_events', lang('Please delete or remove all calendar events from this calendar before deleting this calendar.'));

	}

	api_dry_run_stop('deleted', 'calendar', array('id' => $id, 'name' => (string)$row['name']));

	if (!pg_calendar_delete($id)) {

		api_fail_server();

	}

	api_calendar_log('Calendar ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).', (string)$row['name']);

	api_ok(array('id' => $id, 'deleted' => true));

}

/* ----- Event locations ---------------------------------------------------- */

// The event location screens open to roles 0 to 2 only: a user with the
// calendars right reaches its assigned calendars, not the rooms every calendar
// shares, so such an owner is refused every location route.
function api_calendar_locations_require($owner = null) {

	api_calendars_require();

	$owner = api_reads_for($owner);

	if ((int)$owner['role'] >= 3) {

		api_fail(403, 'forbidden', lang('The account that owns this application may not manage event locations.'));

	}

}

function api_calendar_location_select() {

	return "SELECT calendar_event_locations.id, calendar_event_locations.name,
			calendar_event_locations.created_timestamp, calendar_event_locations.last_modified_timestamp,
			(SELECT COUNT(*) FROM calendar_events_calendar_event_locations_xref
				WHERE calendar_events_calendar_event_locations_xref.calendar_event_location_id = calendar_event_locations.id) AS event_count
		FROM calendar_event_locations";

}

// The shape of an event location on the wire. event_count is how many events
// book it.
function api_calendar_location_present($row) {

	return array(
		'id'          => (int)$row['id'],
		'name'        => (string)$row['name'],
		'event_count' => (int)$row['event_count'],
		'created_at'  => api_time($row['created_timestamp']),
		'updated_at'  => api_time($row['last_modified_timestamp'])
	);

}

function api_calendar_location_schema() {

	return array(
		'id'          => 'integer',
		'name'        => 'string',
		'event_count' => 'integer',
		'created_at'  => 'datetime?',
		'updated_at'  => 'datetime?'
	);

}

function api_calendar_location_or_fail($id) {

	$row = api_row(api_calendar_location_select() . " WHERE calendar_event_locations.id = '" . (int)$id . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Event location'));

	}

	return $row;

}

// The name a location write sends: required and unused by another location,
// as on the location screens (pg_calendar_event_location_form_name_in_use()).
function api_calendar_location_name_in($name, $except_id = 0) {

	$name = trim((string)$name);

	if ($name === '') {

		api_fail_validation(lang('Name is required.'), 'name');

	}

	$taken = pg_calendar_location_name_taken($name, $except_id);

	if ($taken === null) {

		api_fail_server();

	}

	if ($taken) {

		api_fail(409, 'name_taken', lang('The name that you entered is already in use, so please enter a different name.'), 'name');

	}

	return $name;

}

function api_calendar_locations_list($params) {

	api_calendar_locations_list_for(api_current_app()['owner'], $params);

}

// api_calendar_locations_list() for one owner: the calling
// application's, or the person who asked an assistant.
function api_calendar_locations_list_for($owner, $params) {

	api_calendar_locations_require($owner);

	$out = array();

	foreach (api_rows(api_calendar_location_select() . "
		ORDER BY calendar_event_locations.name ASC, calendar_event_locations.id ASC") as $row) {

		$out[] = api_calendar_location_present($row);

	}

	// A site has a handful of rooms, so they come back in one page.
	api_ok_list($out, max(1, count($out)), null);

}

function api_calendar_locations_get($params) {

	api_calendar_locations_get_for(api_current_app()['owner'], $params);

}

// api_calendar_locations_get() for one owner: the calling
// application's, or the person who asked an assistant.
function api_calendar_locations_get_for($owner, $params) {

	api_calendar_locations_require($owner);

	api_ok(api_calendar_location_present(api_calendar_location_or_fail($params['id'])));

}

// A new location, as on add_calendar_event_location.php.
function api_calendar_locations_create($params) {

	api_calendar_locations_require();

	$app = api_current_app();

	$name = api_calendar_location_name_in(isset($params['name']) ? $params['name'] : '');

	api_dry_run_stop('created', 'calendar_location', array('name' => $name));

	$id = pg_calendar_location_save(0, $name, (int)$app['owner']['id']);

	if ($id <= 0) {

		api_fail_server();

	}

	api_calendar_log('Event location ({var:1}) was created through the API by the application {var:2} (key {var:3}).', $name);

	api_ok(api_calendar_location_present(api_calendar_location_or_fail($id)), 201);

}

// A location's name, as on edit_calendar_event_location.php.
function api_calendar_locations_update($params) {

	api_calendar_locations_require();

	$app = api_current_app();

	$row = api_calendar_location_or_fail($params['id']);

	$id = (int)$row['id'];

	if (!isset($params['name'])) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	$name = api_calendar_location_name_in($params['name'], $id);

	api_dry_run_stop('updated', 'calendar_location', array('id' => $id, 'changes' => array('name')));

	if (pg_calendar_location_save($id, $name, (int)$app['owner']['id']) <= 0) {

		api_fail_server();

	}

	api_calendar_log('Event location ({var:1}) was changed through the API by the application {var:2} (key {var:3}).', $name);

	api_ok(api_calendar_location_present(api_calendar_location_or_fail($id)));

}

// A location with its bookings, as on edit_calendar_event_location.php: the
// events that booked it stay, without that room.
function api_calendar_locations_delete($params) {

	api_calendar_locations_require();

	$row = api_calendar_location_or_fail($params['id']);

	$id = (int)$row['id'];

	api_dry_run_stop('deleted', 'calendar_location', array('id' => $id, 'name' => (string)$row['name'], 'event_count' => (int)$row['event_count']));

	if (!pg_calendar_location_delete($id)) {

		api_fail_server();

	}

	api_calendar_log('Event location ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).', (string)$row['name']);

	api_ok(array('id' => $id, 'deleted' => true));

}

/* ----- Reservations ------------------------------------------------------- */

// An event on one of the calendars the owner may open, or 404.
function api_calendar_event_visible_or_fail($id, $owner = null) {

	$id = (int)$id;

	$row = api_row(api_calendar_event_select() . " WHERE calendar_events.id = '" . $id . "' LIMIT 1");

	$visible = api_calendar_ids_visible($owner);

	if (($row !== null) && ($visible !== null)) {

		$extras = api_calendar_event_extras(array($id));

		if (!array_intersect(isset($extras['calendars'][$id]) ? $extras['calendars'][$id] : array(), $visible)) {

			$row = null;

		}

	}

	if ($row === null) {

		api_fail_not_found(lang('Calendar event'));

	}

	return $row;

}

// Whether a reservation names its buyer: the name and e-mail are the order's
// billing data, so the owner must open the order screens (roles 0 to 2 or the
// e-commerce right, api_owner_scopes()) and the key must hold orders:read.
// calendars:read alone never hands out order data.
function api_calendar_reservation_customer_shown($owner, $scopes) {

	$reads_orders = ((int)$owner['role'] < 3) || !empty($owner['manage_ecommerce']);

	return $reads_orders && api_has_scope($scopes, 'orders:read');

}

function api_calendar_owner_reads_orders($owner = null) {

	$owner = api_reads_for($owner);

	return api_calendar_reservation_customer_shown($owner, api_current_scopes());

}

// The shape of a reservation on the wire: one order line that reserved the
// event. customer is null unless api_calendar_reservation_customer_shown(),
// order_number for a key without orders:read.
function api_calendar_reservation_present($row, $with_customer) {

	$customer = null;

	if ($with_customer) {

		$customer = array(
			'contact_id' => ((int)$row['contact_id'] > 0) ? (int)$row['contact_id'] : null,
			'name'       => trim((string)$row['billing_first_name'] . ' ' . (string)$row['billing_last_name']),
			'email'      => pg_privacy_shown_address($row['billing_email_address'], 'api')
		);

	}

	$order_number = api_record_number($row['order_number'], 'orders:read');

	return array(
		'id'                => (int)$row['id'],
		'order_id'          => (int)$row['order_id'],
		'order_number'      => ($order_number !== null) ? (int)$order_number : null,
		'order_status'      => (string)$row['status'],
		'recurrence_number' => (int)$row['recurrence_number'],
		'quantity'          => (int)$row['quantity'],
		'places'            => max(0, (int)$row['quantity'] - (int)($row['returned'] ?? 0)) * max(0, (int)($row['piece_places'] ?? 1)),
		'reserved_at'       => api_time($row['order_date']),
		'customer'          => $customer
	);

}

function api_calendar_reservation_schema() {

	return array(
		'id'                => 'integer',
		'order_id'          => 'integer',
		'order_number'      => 'integer?',
		'order_status'      => 'string',
		'recurrence_number' => 'integer',
		'quantity'          => 'integer',
		'places'            => 'integer',
		'reserved_at'       => 'datetime?',
		'customer'          => 'CalendarReservationCustomer?'
	);

}

function api_calendar_reservation_customer_schema() {

	return array(
		'contact_id' => 'integer?',
		'name'       => 'string',
		'email'      => 'string?'
	);

}

// The reservations of an event: the lines of placed orders (not carts) that
// reserve it, oldest first, cursor paged. A cancelled order's line is listed
// with its status, as the order keeps it.
function api_calendar_event_reservations($params) {

	api_calendar_event_reservations_for(api_current_app()['owner'], $params);

}

// api_calendar_event_reservations() for one owner: the calling
// application's, or the person who asked an assistant.
function api_calendar_event_reservations_for($owner, $params) {

	api_calendars_require();

	$event = api_calendar_event_visible_or_fail($params['id'], $owner);

	$where = array(
		"order_items.calendar_event_id = '" . (int)$event['id'] . "'",
		"orders.status != 'incomplete'"
	);

	if (isset($params['recurrence_number'])) {

		$where[] = "order_items.recurrence_number = '" . (int)$params['recurrence_number'] . "'";

	}

	$paged = $where;

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$paged[] = "order_items.id > '" . (int)$cursor['i'] . "'";

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

	$rows = api_rows("SELECT order_items.id, order_items.order_id, order_items.recurrence_number, order_items.quantity,
			" . pg_event_ticket_places_sql((int)$event['id']) . " AS piece_places,
			" . pg_calendar_event_returned_sql("order_items.calendar_event_id = '" . (int)$event['id'] . "'") . " AS returned,
			orders.order_number, orders.status, orders.order_date, orders.contact_id,
			orders.billing_first_name, orders.billing_last_name, orders.billing_email_address
		FROM order_items
		INNER JOIN orders ON orders.id = order_items.order_id
		WHERE " . implode(' AND ', $paged) . pg_order_item_active_sql() . "
		ORDER BY order_items.id ASC
		LIMIT " . ($limit + 1));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	$next_cursor = null;

	if ($has_more && !empty($rows)) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_cursor_encode((int)$last['id'], $last['id']);

	}

	$total = null;

	if (!empty($params['include_count'])) {

		$total = (int)api_value("SELECT COUNT(*) FROM order_items
			INNER JOIN orders ON orders.id = order_items.order_id
			WHERE " . implode(' AND ', $where) . pg_order_item_active_sql());

	}

	$with_customer = api_calendar_owner_reads_orders($owner);

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_calendar_reservation_present($row, $with_customer);

	}

	api_ok_list($out, $limit, $next_cursor, $total);

}
