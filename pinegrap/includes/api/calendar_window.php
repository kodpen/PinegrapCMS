<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The window of GET /calendars/events (from and to): every event with a date
 * in it, a repeating one by each of its dates, however long ago it began.
 * The dates are those of the calendar's own walk
 * (pg_calendar_event_days_between()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_days.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/event_repeats.php');

// The longest window, in days, and how far away the end left out is.
const API_CALENDAR_WINDOW_DAYS = 366;

// The most dates listed of one event; count gives them all.
const API_CALENDAR_WINDOW_DATES = 62;

// The most repeating events whose dates are worked out for one answer.
const API_CALENDAR_WINDOW_REPEATING = 1000;

// The window a list was asked for with, or null for none: start, and end,
// which is no longer in it (to is, and holds a bare day whole). The site's
// time zone counts its days, so a clock change makes none longer.
function api_calendar_window($params) {

	if (!isset($params['from']) && !isset($params['to'])) {

		return null;

	}

	$end = isset($params['to']) ? ((int)$params['to'] + 1) : null;

	$start = isset($params['from']) ? (int)$params['from'] : (int)strtotime('-' . API_CALENDAR_WINDOW_DAYS . ' days', $end);

	$longest = (int)strtotime('+' . API_CALENDAR_WINDOW_DAYS . ' days', $start);

	if ($end === null) {

		$end = $longest;

	}

	return array('start' => $start, 'end' => $end, 'ordered' => ($end > $start), 'fits' => (!isset($params['from']) || ($end <= $longest)));

}

// A stored wall-clock time as a number that keeps its order and turns back
// into the same time: read in UTC, which has no clock change.
function api_calendar_window_key($wall) {

	return (int)strtotime((string)$wall . ' UTC');

}

// The cursor of a list with a window. It is marked: the place it holds is a
// date in the window, not the first start the list without one goes on from.
function api_calendar_window_cursor($wall, $id) {

	return 'w.' . api_cursor_encode(api_calendar_window_key($wall), $id);

}

// array('at' => the wall-clock time, 'id' => int), null for a cursor that is
// unreadable or was made by the list without a window.
function api_calendar_window_cursor_read($cursor) {

	$cursor = (string)$cursor;

	$place = (strpos($cursor, 'w.') === 0) ? api_cursor_decode(substr($cursor, 2)) : null;

	return ($place === null) ? null : array('at' => gmdate('Y-m-d H:i:s', $place['v']), 'id' => (int)$place['i']);

}

// The condition of an event of one date that is on in the window, as
// pg_calendar_event_days_between() places one of a repeating event: a timed
// one that ends as the window begins is over, an all-day one is not.
function api_calendar_window_single_sql($window) {

	$start = date('Y-m-d H:i:s', $window['start']);

	return "NOT " . pg_calendar_event_repeats_sql() . "
		AND start_time > '1000-01-01 00:00:00'
		AND start_time < '" . date('Y-m-d H:i:s', $window['end']) . "'
		AND (start_time >= '" . $start . "' OR end_time > '" . $start . "' OR (all_day = 1 AND end_time >= '" . $start . "'))";

}

function api_calendar_window_repeating_sql($window) {

	return pg_calendar_event_repeats_sql() . "
		AND start_time < '" . date('Y-m-d H:i:s', $window['end']) . "'
		AND " . pg_calendar_event_reaches_sql($window['start']);

}

// The repeating events with a date in the window: id, at (the wall-clock start
// of the first one there) and count. $removed is an event's id => the numbers
// of its removed dates. The dates themselves are not kept: over a year they
// would be a few hundred for each event, and only those of a page are told.
function api_calendar_window_placed($rows, $removed, $window) {

	$placed = array();

	foreach ($rows as $row) {

		$id = (int)$row['id'];

		$days = pg_calendar_event_days_between($row, isset($removed[$id]) ? $removed[$id] : array(), $window['start'], $window['end']);

		if ($days) {

			$first = reset($days);

			$placed[] = array('id' => $id, 'at' => $first[0] . substr((string)$row['start_time'], 10), 'count' => count($days));

		}

	}

	return $placed;

}

// The next events of both kinds in their one order, at most $most. $singles
// begin after the cursor already; the repeating ones are all there.
function api_calendar_window_page($singles, $placed, $after, $most) {

	$all = $singles;

	foreach ($placed as $event) {

		$past = ($after === null) ? 1 : (strcmp($event['at'], $after['at']) ?: ($event['id'] - $after['id']));

		if ($past > 0) {

			$all[] = $event;

		}

	}

	usort($all, function ($a, $b) {

		return strcmp($a['at'], $b['at']) ?: ($a['id'] - $b['id']);

	});

	return array_slice($all, 0, $most);

}

// What an event says of the window: how many of its dates are there (null when
// its count is too large to work out), the first of them, and in words those
// of a repeating one.
function api_calendar_window_told($row, $days) {

	$repeats = ($days !== null);

	if (!$repeats) {

		$days = array(array(substr((string)$row['start_time'], 0, 10)));

	}

	$known = !$repeats || ((int)$row['recurrence_number'] <= PG_CALENDAR_EVENT_DAYS_WALKED);

	$has_end = (api_calendar_time($row['end_time']) !== null);

	$dates = array();

	foreach (array_slice($days, 0, API_CALENDAR_WINDOW_DATES, true) as $number => $day) {

		$times = pg_calendar_occurrence_window($day[0], (string)$row['start_time'], (string)$row['end_time']);

		$dates[] = array('number' => (int)$number, 'start' => date('c', $times[0]), 'end' => $has_end ? date('c', $times[1]) : null);

	}

	return array(
		'count'   => $known ? count($days) : null,
		'dates'   => $dates,
		'summary' => $repeats ? pg_calendar_event_days_between_told($days, $known) : null
	);

}

// Answers the list of a window. $where are the conditions of who asks and of
// the other filters: both reads carry them, before anything is counted.
function api_calendar_window_list($where, $window, $params) {

	if (!$window['ordered']) {

		api_fail_validation(lang('The end of the window has to be after its start.'), 'to');

	}

	if (!$window['fits']) {

		api_fail_validation(lang(array('string' => 'A window can be at most {var:1} days long.', 'vars' => API_CALENDAR_WINDOW_DAYS)), 'to');

	}

	$after = null;

	if (isset($params['cursor']) && ($params['cursor'] !== '')) {

		$after = api_calendar_window_cursor_read($params['cursor']);

		if ($after === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

	}

	// What places them alone: up to 1,000 long descriptions are not read.
	$repeating = api_rows("SELECT id, start_time, end_time, all_day, recurrence, recurrence_number, recurrence_type, recurrence_month_type,
			recurrence_day_sun, recurrence_day_mon, recurrence_day_tue, recurrence_day_wed, recurrence_day_thu, recurrence_day_fri, recurrence_day_sat
		FROM calendar_events
		WHERE " . implode(' AND ', array_merge($where, array(api_calendar_window_repeating_sql($window)))) . "
		ORDER BY calendar_events.id ASC
		LIMIT " . (API_CALENDAR_WINDOW_REPEATING + 1));

	if (count($repeating) > API_CALENDAR_WINDOW_REPEATING) {

		api_fail_validation(lang(array('string' => 'More than {var:1} repeating events can be on in this window. Name a calendar or a search.', 'vars' => API_CALENDAR_WINDOW_REPEATING)), 'from');

	}

	$removed = ws_event_repeats_removed(array_column($repeating, 'id'));

	$placed = api_calendar_window_placed($repeating, $removed, $window);

	$repeating = array_column($repeating, null, 'id');

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$single_where = implode(' AND ', array_merge($where, array(api_calendar_window_single_sql($window))));

	$singles = array();

	$rows = array();

	foreach (api_rows(api_calendar_event_select() . "
		WHERE " . $single_where . (($after === null) ? '' : "
		AND (calendar_events.start_time > '" . $after['at'] . "'
			OR (calendar_events.start_time = '" . $after['at'] . "' AND calendar_events.id > '" . $after['id'] . "'))") . "
		ORDER BY calendar_events.start_time ASC, calendar_events.id ASC
		LIMIT " . ($limit + 1)) as $row) {

		$singles[] = array('id' => (int)$row['id'], 'at' => (string)$row['start_time'], 'count' => 1);

		$rows[(int)$row['id']] = $row;

	}

	$page = api_calendar_window_page($singles, $placed, $after, $limit + 1);

	$next_cursor = null;

	if (count($page) > $limit) {

		array_pop($page);

		$last = end($page);

		$next_cursor = api_calendar_window_cursor($last['at'], $last['id']);

	}

	$total = null;

	if (!empty($params['include_count'])) {

		$total = count($placed) + (int)api_value("SELECT COUNT(*) FROM calendar_events WHERE " . $single_where);

	}

	$ids = array_column($page, 'id');

	$unread = array_diff($ids, array_keys($rows));

	if ($unread) {

		$rows += array_column(api_rows(api_calendar_event_select() . "
			WHERE calendar_events.id IN (" . implode(',', $unread) . ")"), null, 'id');

	}

	$extras = api_calendar_event_extras($ids);

	$out = array();

	foreach ($page as $event) {

		// Deleted since it was placed.
		if (!isset($rows[$event['id']])) {

			continue;

		}

		$row = $rows[$event['id']];

		$days = isset($repeating[$event['id']])
			? pg_calendar_event_days_between($repeating[$event['id']], isset($removed[$event['id']]) ? $removed[$event['id']] : array(), $window['start'], $window['end'])
			: null;

		$extras['in_window'][$event['id']] = api_calendar_window_told($row, $days);

		$out[] = api_calendar_event_present($row, $extras);

	}

	api_ok_list($out, $limit, $next_cursor, $total);

}
