<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Calendar View widget's "Day with times" view (default_view 'daily'):
 * a strip of seven days and the entries of the picked one. get_calendar()
 * expands whole months, thousands of dates for a site with an entry every
 * quarter of an hour; here one day is read: the same events, removed dates
 * and order as the month gives for that day, without walking the dates
 * before it. Also the places left of many dates at once, answered as the
 * event page answers for one (get_calendar_event()).
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How many days ahead the next day with an entry is looked for. */
const PG_SW_CALENDAR_DAYS_AHEAD = 62;

/** The longest occurrence of a repeating event looked for on its later days. */
const PG_SW_CALENDAR_DAY_SPAN = 366;

/**
 * A day some days after another, YYYY-MM-DD. Pure.
 *
 * @param string $day  YYYY-MM-DD
 * @param int    $days below 0 for days before
 * @return string
 */
function pg_sw_calendar_day_step($day, $days)
{
    list($y, $m, $d) = array_map('intval', explode('-', $day));

    return gmdate('Y-m-d', gmmktime(12, 0, 0, $m, $d + (int) $days, $y));
}

/**
 * The days from one day to another, below 0 for an earlier one. Pure.
 *
 * @param string $from YYYY-MM-DD
 * @param string $to   YYYY-MM-DD
 * @return int
 */
function pg_sw_calendar_days_between($from, $to)
{
    return (int) round((strtotime($to . ' 12:00:00 UTC') - strtotime($from . ' 12:00:00 UTC')) / 86400);
}

/**
 * The occurrence of a stored event that starts on a day, as
 * pg_calendar_event_dates() numbers them, found from the day itself instead
 * of by walking the dates before it. A removed date is still found. Pure.
 *
 * @param array  $event calendar_events row: start_time, recurrence_number,
 *                      recurrence_type, recurrence_month_type,
 *                      recurrence_day_sun..sat
 * @param string $day   YYYY-MM-DD
 * @return int|null null when none starts that day
 */
function pg_sw_calendar_day_number(array $event, $day)
{
    $first = substr((string) $event['start_time'], 0, 10);
    $between = pg_sw_calendar_days_between($first, $day);

    if ($between <= 0) {
        return ($between === 0) ? 0 : null;
    }

    $type = (string) $event['recurrence_type'];
    $total = pg_calendar_repeat_count($event['recurrence_number'], $type);

    if ($total === 0) {
        return null;
    }

    $days = pg_calendar_event_repeat_days($event);

    if ($type === 'day') {
        // The chosen days of the week after the first date, up to this day.
        $names = array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat');
        $weekday = (int) gmdate('w', strtotime($day . ' 12:00:00 UTC'));

        if ($days[$names[$weekday]] !== 1) {
            return null;
        }

        $number = intdiv($between, 7) * count(array_keys($days, 1, true));

        for ($i = 0; $i < $between % 7; $i++) {
            $number += ($days[$names[($weekday - $i + 7) % 7]] === 1) ? 1 : 0;
        }
    } elseif ($type === 'week') {
        if ($between % 7 !== 0) {
            return null;
        }

        $number = intdiv($between, 7);
    } else {
        $years = (int) substr($day, 0, 4) - (int) substr($first, 0, 4);
        $number = ($type === 'year') ? $years : ($years * 12) + (int) substr($day, 5, 2) - (int) substr($first, 5, 2);

        if (($number < 1) || (pg_calendar_occurrence_date($first, $type, (string) $event['recurrence_month_type'], $days, $number) !== $day)) {
            return null;
        }
    }

    return ($number <= $total) ? $number : null;
}

/**
 * The occurrences that stand on a day, by start: those that start on it and
 * those that began earlier and still run, in get_calendar()'s shape and
 * order. Pure.
 *
 * @param array[] $events  pg_sw_calendar_day_events()
 * @param array   $removed event id => removed occurrence numbers
 * @param string  $day     YYYY-MM-DD
 * @return array[]
 */
function pg_sw_calendar_day_occurrences(array $events, array $removed, $day)
{
    $rows = array();

    foreach ($events as $event) {
        $first = substr((string) $event['start_time'], 0, 10);
        $total = pg_calendar_repeat_count($event['recurrence_number'], $event['recurrence_type']);
        $span = max(0, pg_sw_calendar_days_between($first, substr((string) $event['end_time'], 0, 10)));

        // One date is asked for itself, a repeating event for each start
        // that could reach this day.
        if ($total === 0) {
            $before = pg_sw_calendar_days_between($first, $day);
            $starts = (($before >= 0) && ($before <= $span)) ? array($before) : array();
        } else {
            $starts = range(0, min($span, PG_SW_CALENDAR_DAY_SPAN));
        }

        foreach ($starts as $back) {
            $date = ($back === 0) ? $day : pg_sw_calendar_day_step($day, -$back);
            $number = pg_sw_calendar_day_number($event, $date);

            if (($number === null) || (($total > 0) && in_array($number, $removed[(int) $event['id']] ?? array(), true))) {
                continue;
            }

            if ($back > 0) {
                list(, $end) = pg_calendar_occurrence_window($date, $event['start_time'], $event['end_time']);

                if (pg_sw_calendar_occurrence_last_day($date, $end) < $day) {
                    continue;
                }
            }

            $time = substr((string) $event['start_time'], 11);
            $rows[] = array(
                'id' => $event['id'],
                'name' => $event['name'],
                'published' => $event['published'],
                'short_description' => $event['short_description'],
                'event_start_date' => $date,
                'event_end_date' => $date,
                'event_start_time' => $time,
                'show_start_time' => $event['show_start_time'],
                'event_start_date_and_time' => $date . ' ' . $time,
                'recurring_event' => $total,
                'recurrence_number' => $number,
                'all_day' => $event['all_day'],
                'hidden_exception' => '0',
                'reservations' => $event['reservations'],
            );
        }
    }

    usort($rows, function ($a, $b) {
        return strcmp($a['event_start_date_and_time'], $b['event_start_date_and_time']) ?: ((int) $a['id'] - (int) $b['id']);
    });

    return $rows;
}

/**
 * Whether one of a day's occurrences is not over yet. Pure.
 *
 * @param array[] $occurrences pg_sw_calendar_day_occurrences()
 * @param array[] $events      event id => row
 * @param int     $now
 * @return bool
 */
function pg_sw_calendar_day_open(array $occurrences, array $events, $now)
{
    foreach ($occurrences as $row) {
        $event = $events[(int) $row['id']];

        if (!pg_calendar_occurrence_ended($row['event_start_date'], $event['start_time'], $event['end_time'], $now)) {
            return true;
        }
    }

    return false;
}

/**
 * The published events of some calendars that may stand on a day between two
 * days: event id => row. Whether one does is pg_sw_calendar_day_number()'s.
 *
 * @param int[]  $calendar_ids
 * @param string $from YYYY-MM-DD
 * @param string $to   YYYY-MM-DD
 * @return array[]
 */
function pg_sw_calendar_day_events(array $calendar_ids, $from, $to)
{
    $ids = array_filter(array_map('intval', $calendar_ids));
    $events = array();

    if (!$ids) {
        return $events;
    }

    foreach ((array) db_items(
        "SELECT id, name, published, short_description, all_day, start_time, end_time, show_start_time, recurrence_number, recurrence_type,
            recurrence_day_sun, recurrence_day_mon, recurrence_day_tue, recurrence_day_wed, recurrence_day_thu, recurrence_day_fri, recurrence_day_sat,
            recurrence_month_type, reservations
        FROM calendar_events
        WHERE (published = '1')
            AND (id IN (SELECT calendar_event_id FROM calendar_events_calendars_xref WHERE calendar_id IN (" . implode(',', $ids) . ")))
            AND (start_time < '" . e(pg_sw_calendar_day_step($to, 1)) . " 00:00:00')
            AND ((recurrence_number > 0) OR (end_time >= '" . e($from) . " 00:00:00') OR (start_time >= '" . e($from) . " 00:00:00'))") as $row) {
        $events[(int) $row['id']] = $row;
    }

    return $events;
}

/**
 * The dates removed from the calendar: event id => occurrence numbers.
 *
 * @param int[] $event_ids
 * @return array
 */
function pg_sw_calendar_day_removed(array $event_ids)
{
    $removed = array();

    if ($event_ids) {
        foreach ((array) db_items("SELECT calendar_event_id, recurrence_number FROM calendar_event_exceptions
            WHERE calendar_event_id IN (" . implode(',', array_map('intval', $event_ids)) . ")") as $row) {
            $removed[(int) $row['calendar_event_id']][] = (int) $row['recurrence_number'];
        }
    }

    return $removed;
}

/**
 * The day the view shows and its entries. The day asked for in the address
 * is shown whatever it holds; without one it is today, or, when nothing of
 * today is left, the next day that has an entry.
 *
 * @param int[]  $calendar_ids
 * @param string $asked YYYY-MM-DD, '' for none
 * @param int    $now
 * @return array day (YYYY-MM-DD), moved (whether a later day stands in for
 *               today), events (get_calendar()'s rows)
 */
function pg_sw_calendar_day_read(array $calendar_ids, $asked, $now)
{
    $day = ($asked !== '') ? $asked : date('Y-m-d', $now);
    $moved = false;
    $events = pg_sw_calendar_day_events($calendar_ids, $day, $day);
    $removed = pg_sw_calendar_day_removed(array_keys($events));
    $rows = pg_sw_calendar_day_occurrences($events, $removed, $day);

    if (($asked === '') && !pg_sw_calendar_day_open($rows, $events, $now)) {
        $later = pg_sw_calendar_day_events($calendar_ids, $day, pg_sw_calendar_day_step($day, PG_SW_CALENDAR_DAYS_AHEAD));
        $removed = pg_sw_calendar_day_removed(array_keys($later));

        for ($i = 1; $later && ($i <= PG_SW_CALENDAR_DAYS_AHEAD); $i++) {
            $next = pg_sw_calendar_day_step($day, $i);
            $found = pg_sw_calendar_day_occurrences($later, $removed, $next);

            if ($found) {
                list($day, $rows, $moved) = array($next, $found, true);
                break;
            }
        }
    }

    $calendars = array();
    $ids = array_unique(array_map('intval', array_column($rows, 'id')));

    if ($ids) {
        foreach ((array) db_items("SELECT calendar_event_id, calendar_id FROM calendar_events_calendars_xref
            WHERE calendar_event_id IN (" . implode(',', $ids) . ")") as $row) {
            $calendars[(int) $row['calendar_event_id']][] = $row['calendar_id'];
        }
    }

    foreach ($rows as $i => $row) {
        // In the page's language, as get_calendar() gives them to a site.
        $rows[$i]['name'] = pg_tr_data_text((string) $row['name']);
        $rows[$i]['short_description'] = pg_tr_data_text((string) $row['short_description']);
        $rows[$i]['calendars'] = $calendars[(int) $row['id']] ?? array();
    }

    return array('day' => $day, 'moved' => $moved, 'events' => $rows);
}

/**
 * What get_calendar_event() answers about many occurrences, in a few queries
 * for all of them: the end, the place, and what the places left are told
 * from. Keys as there; the words of an event are not among them.
 *
 * @param array[] $occurrences get_calendar()'s rows
 * @return array 'event id-occurrence number' => row
 */
function pg_sw_calendar_occurrence_details(array $occurrences)
{
    $ids = array_unique(array_filter(array_map('intval', array_column($occurrences, 'id'))));
    $details = array();

    if (!$ids) {
        return $details;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    $list = implode(',', $ids);
    $events = array();
    $left = array();
    $rooms = array();

    foreach ((array) db_items(
        "SELECT calendar_events.id, calendar_events.all_day, calendar_events.show_start_time, calendar_events.show_end_time, calendar_events.start_time,
            calendar_events.end_time, calendar_events.recurrence,
            calendar_events.recurrence_type, calendar_events.location, calendar_events.reservations, calendar_events.separate_reservations,
            calendar_events.limit_reservations, calendar_events.number_of_initial_spots, " . (pg_schema_has('calendar_events', 'reservations_close_minutes') ? 'calendar_events.reservations_close_minutes' : '0') . " AS reservations_close_minutes, products.id AS product_id,
            products.enabled AS product_enabled, products.inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, products.backorder
        FROM calendar_events
        LEFT JOIN products ON calendar_events.product_id = products.id
        WHERE calendar_events.id IN (" . $list . ")") as $row) {
        $events[(int) $row['id']] = $row;
    }

    pg_event_ticket_kinds_prime($ids);

    $numbers = array_unique(array_merge(array(0), array_map('intval', array_column($occurrences, 'recurrence_number'))));

    foreach ((array) db_items(
        "SELECT calendar_event_id, recurrence_number, number_of_remaining_spots
        FROM remaining_reservation_spots
        WHERE (calendar_event_id IN (" . $list . ")) AND (recurrence_number IN (" . implode(',', $numbers) . "))") as $row) {
        $left[(int) $row['calendar_event_id']][(int) $row['recurrence_number']] = $row['number_of_remaining_spots'];
    }

    foreach ((array) db_items(
        "SELECT calendar_events_calendar_event_locations_xref.calendar_event_id, calendar_event_locations.name
        FROM calendar_events_calendar_event_locations_xref
        LEFT JOIN calendar_event_locations ON calendar_events_calendar_event_locations_xref.calendar_event_location_id = calendar_event_locations.id
        WHERE calendar_events_calendar_event_locations_xref.calendar_event_id IN (" . $list . ")
        ORDER BY calendar_event_locations.name") as $row) {
        $rooms[(int) $row['calendar_event_id']][] = $row['name'];
    }

    foreach ($occurrences as $occurrence) {
        $id = (int) $occurrence['id'];
        $number = (int) $occurrence['recurrence_number'];

        if (!isset($events[$id])) {
            continue;
        }

        $row = $events[$id];

        if (!in_array((string) $row['recurrence_type'], array('day', 'week', 'month', 'year'), true)) {
            $row['recurrence'] = 0;
        }

        // Dates that share their places are counted on the first one.
        $counted = (((int) $row['recurrence'] === 1) && ((int) $row['separate_reservations'] === 1)) ? $number : 0;
        $row['number_of_remaining_spots'] = (((int) $row['reservations'] === 1) && ((int) $row['limit_reservations'] === 1))
            ? ($left[$id][$counted] ?? $row['number_of_initial_spots']) : 0;
        // The product fields are those of the ticket kind that can still be
        // bought on the date, as get_calendar_event() gives them.
        $row = pg_event_ticket_offer_row($row, (((int) $row['reservations'] === 1) && ((int) $row['limit_reservations'] === 1)) ? (int) $row['number_of_remaining_spots'] : null, $counted);
        $row['piece_places'] = $row['kind'] ? $row['kind']['places'] : 1;
        $row['kind_left'] = $row['kind'] ? pg_event_kind_left($row['kind'], $id, $counted) : null;
        $row['location'] = pg_calendar_event_place($rooms[$id] ?? array(), $row['location']);
        $row['start_date_and_time'] = $row['start_time'];
        $row['end_date_and_time'] = $row['end_time'];

        if (((int) $row['recurrence'] === 1) && ($number > 0)) {
            list(, $end) = pg_calendar_occurrence_window($occurrence['event_start_date'], $row['start_time'], $row['end_time']);
            $row['start_date_and_time'] = $occurrence['event_start_date'] . ' ' . substr($row['start_time'], 11);
            $row['end_date_and_time'] = date('Y-m-d H:i:s', $end);
        }

        $details[$id . '-' . $number] = $row;
    }

    return $details;
}

/**
 * What an entry says of its places, by the event page's own gates
 * (_render_system_widget_calendar_event_view()): nothing for one that takes
 * no reservations or is over, "Closed" once its sale has closed, "Full" where
 * the page has no Reserve button for want of places or stock, "12 left" where
 * places are limited. What else
 * decides whether a date sells is asked here and nowhere else in the view.
 *
 * @param array     $detail  pg_sw_calendar_occurrence_details() or
 *                           get_calendar_event()
 * @param int       $now
 * @param bool|null $shop_on null reads the site's switch
 * @return array the row tokens __event_places_text, __event_is_full and
 *               __event_is_bookable (1 or empty)
 */
function pg_sw_calendar_place_values(array $detail, $now, $shop_on = null)
{
    $values = array('__event_places_text' => '', '__event_is_full' => '', '__event_is_bookable' => '');

    if (((int) $detail['reservations'] !== 1) || ((string) $detail['product_id'] === '') || ((int) $detail['product_enabled'] !== 1)
        || (strtotime($detail['end_date_and_time']) < $now) || pg_shop_off($shop_on)) {
        return $values;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    // Closed before its start: neither full nor bookable.
    if (pg_event_sale_closed($detail['start_date_and_time'] ?? '', $detail['reservations_close_minutes'] ?? 0, $now)) {
        $values['__event_places_text'] = lang('Closed');

        return $values;
    }

    $limited = ((int) $detail['limit_reservations'] === 1);
    $left = (int) $detail['number_of_remaining_spots'];
    $in_stock = (((int) $detail['inventory'] === 0) || ((int) $detail['inventory_quantity'] > 0) || ((int) $detail['backorder'] === 1));

    if (pg_event_date_full($detail) || !$in_stock) {
        $values['__event_is_full'] = '1';
        // "Full" alone is a width or a file in other languages.
        $values['__event_places_text'] = lang(array('string' => 'Full (no places left)', 'if_known' => true)) ?? lang('Full');

        return $values;
    }

    $values['__event_is_bookable'] = '1';

    if ($limited) {
        $values['__event_places_text'] = lang(array('string' => '{var:1} left', 'vars' => (string) $left));
    }

    return $values;
}

/**
 * The seven days of the strip: the week of the picked day, from the first
 * day of the week in the page's language. Pure but for that.
 *
 * @param string   $day       YYYY-MM-DD
 * @param int|null $first_day 0 (Sunday) to 6, null for the language's
 * @return string[] YYYY-MM-DD
 */
function pg_sw_calendar_day_strip($day, $first_day = null)
{
    if ($first_day === null) {
        $first_day = pg_list_period_week_first_day();
    }

    $back = ((int) gmdate('w', strtotime($day . ' 12:00:00 UTC')) - (int) $first_day + 7) % 7;
    $days = array();

    for ($i = 0; $i < 7; $i++) {
        $days[] = pg_sw_calendar_day_step($day, $i - $back);
    }

    return $days;
}
