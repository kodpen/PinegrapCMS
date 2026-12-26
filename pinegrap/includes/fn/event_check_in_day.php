<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Ticket check-in for a whole day ("Today, all entries"): the event dates
 * that begin on the day, their counts, the hour an answer names, and which
 * day a page left open may still work on. Everything takes the user and the
 * day; loaded by includes/fn/event_check_in.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether a user may work on a pick at all: a whole day for whoever may
 * manage calendars (each ticket's own event is judged as it is scanned), any
 * other pick as its event or product. Pure.
 *
 * @param array    $pick
 * @param array    $user
 * @param callable $event_access function (int $event_id): bool
 * @return bool
 */
function pg_check_in_pick_allowed(array $pick, array $user, $event_access)
{
    if ($pick['kind'] === 'day') {
        return ((int) ($user['role'] ?? 3) < 3) || !empty($user['manage_calendars']);
    }

    return pg_check_in_allowed((int) $pick['event_id'], $user, $event_access);
}

/**
 * The number of the occurrence of an event that begins on a day, counted
 * without walking its dates: a daily event sold for three years has a
 * thousand of them. Pure.
 *
 * @param array  $event start_time, recurrence, total, recurrence_type,
 *                      recurrence_month_type, recurrence_day_sun..sat
 * @param string $day   YYYY-MM-DD
 * @return int|null null when none begins on it
 */
function pg_check_in_day_number(array $event, $day)
{
    $first = substr((string) $event['start_time'], 0, 10);

    if ($first === $day) {
        return 0;
    }

    $type = (string) $event['recurrence_type'];

    if (($day < $first) || ((int) $event['recurrence'] !== 1) || !in_array($type, array('day', 'week', 'month', 'year'), true)) {
        return null;
    }

    $from = strtotime($first . ' 12:00:00');
    $to = strtotime($day . ' 12:00:00');
    // Noon to noon, rounded: a day across a clock change is 23 or 25 hours.
    $apart = (int) round(($to - $from) / 86400);
    $days = array();
    $chosen = array();

    foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $i => $name) {
        $days[$name] = (int) ($event['recurrence_day_' . $name] ?? 0);
        $chosen[$i] = ($days[$name] === 1);
    }

    if ($type === 'day') {
        if (!$chosen[(int) date('w', $to)]) {
            return null;
        }

        // Whole weeks, then the days left over, each on its day of the week.
        $number = intdiv($apart, 7) * count(array_filter($chosen));

        for ($i = 1; $i <= $apart % 7; $i++) {
            $number += $chosen[((int) date('w', $from) + $i) % 7] ? 1 : 0;
        }
    } else {
        $months = ((int) date('Y', $to) - (int) date('Y', $from)) * 12 + (int) date('n', $to) - (int) date('n', $from);
        $number = ($type === 'week') ? intdiv($apart, 7) : (($type === 'month') ? $months : intdiv($months, 12));

        if (($number < 1) || (pg_calendar_occurrence_date($first, $type, (string) $event['recurrence_month_type'], $days, $number) !== $day)) {
            return null;
        }
    }

    return ($number <= (int) $event['total']) ? $number : null;
}

/**
 * The events that may have a date on a day, with what the day's reading
 * needs of them.
 *
 * @param string $day YYYY-MM-DD
 * @return array sql, params
 */
function pg_check_in_day_events_sql($day)
{
    return array(
        'sql'    => "SELECT id, name, start_time, end_time, all_day, show_start_time, show_end_time, recurrence, recurrence_number AS total,
            separate_reservations, recurrence_type, recurrence_month_type, recurrence_day_sun, recurrence_day_mon, recurrence_day_tue,
            recurrence_day_wed, recurrence_day_thu, recurrence_day_fri, recurrence_day_sat
        FROM calendar_events
        WHERE (start_time <= ?) AND ((recurrence = 1) OR (start_time >= ?))",
        'params' => array($day . ' 23:59:59', $day . ' 00:00:00'),
    );
}

/**
 * The dates of events that begin on a day, by their start: those taken off
 * the calendar left out. Pure.
 *
 * @param array  $events       rows of pg_check_in_day_events_sql()
 * @param array  $removed      event id => its removed date numbers
 * @param string $day
 * @param bool   $series_ready whether series entries can be kept
 *                             (pg_event_ticket_checkins_ready())
 * @return array rows of event_id, number (the date's), series (its tickets
 *               are kept on date 0 and entered on this date), name, start,
 *               end, ends (when it is over), hour ('' when it shows none)
 */
function pg_check_in_day_dates(array $events, array $removed, $day, $series_ready = true)
{
    $dates = array();

    foreach ($events as $event) {
        $number = pg_check_in_day_number($event, $day);
        $event_id = (int) $event['id'];
        $repeats = (int) $event['recurrence'] === 1;

        if (($number === null) || ($repeats && in_array($number, array_map('intval', $removed[$event_id] ?? array()), true))) {
            continue;
        }

        $series = $series_ready && pg_event_ticket_is_series($event + array('total_recurrence_number' => $event['total']));

        // Dates that share their places keep their tickets on date 0.
        if (!$series && ($number > 0) && ((int) $event['separate_reservations'] !== 1)) {
            continue;
        }

        list($start, $end) = pg_calendar_occurrence_window($day, $event['start_time'], $event['end_time']);
        $dates[] = array(
            'event_id' => $event_id,
            'number'   => $number,
            'series'   => $series,
            'name'     => (string) $event['name'],
            'start'    => $start,
            'end'      => $end,
            'ends'     => pg_check_in_date_ends(array('end_date_and_time' => date('Y-m-d H:i:s', $end)) + $event),
            'hour'     => (empty($event['all_day']) && !empty($event['show_start_time'])) ? pg_check_in_hour($start) : '',
        );
    }

    usort($dates, function ($a, $b) {
        return array($a['start'], $a['name'], $a['event_id']) <=> array($b['start'], $b['name'], $b['event_id']);
    });

    return pg_check_in_day_labels($dates);
}

/**
 * An hour on the site's clock, as the site writes it.
 *
 * @param int $time
 * @return string
 */
function pg_check_in_hour($time)
{
    return (string) get_absolute_time(array('timestamp' => (int) $time, 'type' => 'time', 'format' => 'plain_text', 'timezone_type' => 'site'));
}

/**
 * Adds to each entry the event's name where the hour alone does not tell it
 * from the others: two events at one hour, or no hour shown. Pure.
 *
 * @param array $dates
 * @return array the entries with title ('' where the hour is enough)
 */
function pg_check_in_day_labels(array $dates)
{
    $at = array_count_values(array_column($dates, 'hour'));

    foreach ($dates as $i => $date) {
        $dates[$i]['title'] = (($date['hour'] === '') || ($at[$date['hour']] > 1)) ? $date['name'] : '';
    }

    return $dates;
}

/**
 * Which events a user may check in, for a day's entries: read at once for a
 * person of the user role, whose right is by calendar
 * (validate_calendar_event_access()). A scanned ticket is still judged by
 * its own event.
 *
 * @param array         $user id, role, manage_calendars
 * @param int[]         $event_ids
 * @param callable|null $read pg_check_in_rows() by default
 * @return int[] the allowed ids
 */
function pg_check_in_day_allowed(array $user, array $event_ids, $read = null)
{
    $mine = array();

    if (((int) ($user['role'] ?? 3) >= 3) && !empty($user['manage_calendars']) && $event_ids) {
        $rows = call_user_func(($read === null) ? 'pg_check_in_rows' : $read,
            "SELECT DISTINCT events.calendar_event_id
            FROM calendar_events_calendars_xref AS events
            INNER JOIN users_calendars_xref AS mine ON mine.calendar_id = events.calendar_id
            WHERE (mine.user_id = ?) AND (events.calendar_event_id IN (" . implode(',', array_fill(0, count($event_ids), '?')) . "))",
            array_merge(array((int) $user['id']), array_values($event_ids)));
        $mine = array_flip(array_map('intval', array_column($rows, 'calendar_event_id')));
    }

    return array_values(array_filter($event_ids, function ($event_id) use ($user, $mine) {
        return pg_check_in_allowed($event_id, $user, function ($id) use ($mine) {
            return isset($mine[$id]);
        });
    }));
}

/**
 * The entries of a day a user may check in and that hold tickets, with how
 * many are in. Worked out once a request: three or four queries, however
 * many entries there are.
 *
 * @param string $day   YYYY-MM-DD
 * @param array  $user
 * @param bool   $fresh whether to count again (after a check-in)
 * @return array rows of pg_check_in_day_dates() with checked_in, sold
 */
function pg_check_in_day_entries($day, array $user, $fresh = false)
{
    static $known = array();

    $key = (int) ($user['id'] ?? 0) . ' ' . $day;

    if (!isset($known[$key])) {
        $events = pg_check_in_day_events_sql($day);
        $rows = array();

        foreach (pg_check_in_rows($events['sql'], $events['params']) as $event) {
            if (pg_check_in_day_number($event, $day) !== null) {
                $rows[(int) $event['id']] = $event;
            }
        }

        $rows = array_intersect_key($rows, array_flip(pg_check_in_day_allowed($user, array_keys($rows))));
        $removed = array();

        if ($rows) {
            $ids = array_keys($rows);

            foreach (pg_check_in_rows("SELECT calendar_event_id, recurrence_number FROM calendar_event_exceptions
                WHERE calendar_event_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")", $ids) as $row) {
                $removed[(int) $row['calendar_event_id']][] = (int) $row['recurrence_number'];
            }
        }

        $known[$key] = pg_check_in_day_counted(pg_check_in_day_dates($rows, $removed, $day, pg_event_ticket_checkins_ready()));
        $known[$key] = pg_check_in_day_labels(array_values(array_filter($known[$key], function ($entry) {
            return $entry['sold'] > 0;
        })));
    } elseif ($fresh) {
        $known[$key] = pg_check_in_day_counted($known[$key]);
    }

    return $known[$key];
}

/**
 * The entries with their counts now, by one grouped query.
 *
 * @param array $entries
 * @return array the entries with checked_in, sold
 */
function pg_check_in_day_counted(array $entries)
{
    $rows = array();

    if ($entries) {
        $statement = pg_check_in_day_counts_sql(array('kind' => 'day', 'entries' => $entries));

        foreach (pg_check_in_rows($statement['sql'], $statement['params']) as $row) {
            $rows[(int) $row['calendar_event_id']][] = $row;
        }
    }

    foreach ($entries as $i => $entry) {
        $entries[$i] = pg_check_in_counts_from_rows($rows[$entry['event_id']] ?? array()) + $entry;
    }

    return $entries;
}

/**
 * The statement of a day's counts by event and state. An event has one date
 * on a day, so its id names the entry. Pure.
 *
 * @param array $pick a day with its entries
 * @return array sql, params
 */
function pg_check_in_day_counts_sql(array $pick)
{
    $series = pg_check_in_pick_is_series($pick);
    $where = pg_check_in_pick_where($pick, $series);
    $came = pg_check_in_series_read($pick, $series);

    return array(
        'sql'    => "SELECT t.calendar_event_id, CASE WHEN t.state = 'void' THEN 'void' WHEN " . $came['used'] . " THEN 'used' ELSE 'valid' END AS state, COUNT(*) AS n
            FROM event_tickets AS t" . $came['join'] . "
            WHERE " . $where['sql'] . "
            GROUP BY t.calendar_event_id, 2",
        'params' => array_merge($came['params'], $where['params']),
    );
}

/**
 * A pick with the entries of its day, any other pick as it is.
 *
 * @param array $pick pg_check_in_pick_parse()
 * @param array $user
 * @return array
 */
function pg_check_in_pick_with_day(array $pick, array $user)
{
    return ($pick['kind'] === 'day') ? array('entries' => pg_check_in_day_entries($pick['day'], $user)) + $pick : $pick;
}

/**
 * The entry of a day's pick an event has. Pure.
 *
 * @param array $pick
 * @param int   $event_id
 * @return array|null
 */
function pg_check_in_day_entry(array $pick, $event_id)
{
    foreach (($pick['kind'] === 'day') ? ($pick['entries'] ?? array()) : array() as $entry) {
        if ($entry['event_id'] === (int) $event_id) {
            return $entry;
        }
    }

    return null;
}

/**
 * Whether a scan is outside its entry's hour: before the start, or once it
 * is over. An entry that shows no hour is not early. Pure.
 *
 * @param array $entry
 * @param int   $now
 * @return string early, late or ''
 */
function pg_check_in_day_timing(array $entry, $now)
{
    if (($entry['hour'] !== '') && ($now < $entry['start'])) {
        return 'early';
    }

    return ($now > $entry['ends']) ? 'late' : '';
}

/**
 * An entry in one line: its hour, and its event where the hour does not
 * tell. Pure.
 *
 * @param array $entry
 * @return string
 */
function pg_check_in_day_entry_label(array $entry)
{
    return pg_check_in_detail_join(array($entry['hour'], $entry['title']));
}

/**
 * How many people a ticket admits, as the answer card names it: the places a
 * piece of its kind takes, and one person where it takes none.
 *
 * @param array    $ticket calendar_event_id, product_id
 * @param int|null $places null reads the kind (pg_event_ticket_piece_places())
 * @return string
 */
function pg_check_in_admits_text(array $ticket, $places = null)
{
    if (($places === null) && ((int) ($ticket['calendar_event_id'] ?? 0) > 0) && ((int) ($ticket['product_id'] ?? 0) > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
        $places = pg_event_ticket_piece_places($ticket['calendar_event_id'], $ticket['product_id']);
    }

    return ((int) $places > 1) ? lang(array('string' => 'Admits {var:1} people', 'vars' => array((string) (int) $places))) : lang('Admits 1 person');
}

/**
 * What the answer card adds to a ticket of the day: its entry, whom it
 * admits, and a mark outside the entry's hour.
 *
 * @param string $answer pg_check_in_answer()
 * @param array  $ticket
 * @param array  $pick   a day with its entries
 * @param int    $now
 * @return array|null text, pill ('' within the hour); null for an answer
 *                    that lets nobody in
 */
function pg_check_in_day_answer($answer, array $ticket, array $pick, $now)
{
    $entry = pg_check_in_day_entry($pick, (int) $ticket['calendar_event_id']);

    if (($entry === null) || !in_array($answer, array('valid', 'used'), true)) {
        return null;
    }

    $timing = pg_check_in_day_timing($entry, $now);

    return array(
        'text' => pg_check_in_detail_join(array(
            ($entry['hour'] !== '') ? lang(array('string' => '{var:1} entry', 'vars' => array($entry['hour']))) : '',
            $entry['title'],
            ($answer === 'valid') ? pg_check_in_admits_text($ticket) : '',
        )),
        'pill' => ($timing === '') ? '' : (($timing === 'early') ? lang('Early') : lang('Late')),
    );
}

/**
 * The entry the strip stands at: the last one begun and not over, else the
 * next to begin, else the last. Pure.
 *
 * @param array $entries by their start
 * @param int   $now
 * @return int its place, -1 without entries
 */
function pg_check_in_day_at(array $entries, $now)
{
    $running = -1;
    $next = -1;

    foreach ($entries as $i => $entry) {
        if ($entry['start'] <= $now) {
            $running = ($entry['ends'] >= $now) ? $i : $running;
        } elseif ($next < 0) {
            $next = $i;
        }
    }

    return ($running >= 0) ? $running : (($next >= 0) ? $next : count($entries) - 1);
}

/**
 * A day's counts for the screen, read now: the whole day's and each entry's.
 *
 * @param array $pick
 * @param array $user
 * @param int   $now
 * @return array checked_in, sold, entries (hour, title, in, sold), at
 */
function pg_check_in_day_counts(array $pick, array $user, $now)
{
    $entries = pg_check_in_day_entries($pick['day'], $user, true);
    $out = array();

    foreach ($entries as $entry) {
        $out[] = array('hour' => $entry['hour'], 'title' => $entry['title'], 'in' => $entry['checked_in'], 'sold' => $entry['sold']);
    }

    return array(
        'checked_in' => array_sum(array_column($out, 'in')),
        'sold'       => array_sum(array_column($out, 'sold')),
        'entries'    => $out,
        'at'         => pg_check_in_day_at($entries, $now),
    );
}

/**
 * Whether the day a page shows may still be worked on: it is today, or one
 * of its entries still runs. Pure.
 *
 * @param array $pick a day with its entries
 * @param int   $now
 * @return bool
 */
function pg_check_in_day_open(array $pick, $now)
{
    $today = date('Y-m-d', $now);

    if ($pick['day'] >= $today) {
        return $pick['day'] === $today;
    }

    foreach ($pick['entries'] as $entry) {
        if ($entry['ends'] >= $now) {
            return true;
        }
    }

    return false;
}

/**
 * The select's choice of the whole day.
 *
 * @param string $day
 * @param array  $user
 * @return array|null value, label, detail; null when the user has no entry
 *                    on the day
 */
function pg_check_in_day_pick($day, array $user)
{
    if (!pg_check_in_day_entries($day, $user)) {
        return null;
    }

    return array(
        'value'  => 'd-' . $day,
        'label'  => lang('Today, all entries'),
        'detail' => pg_check_in_day_text($day),
    );
}

/**
 * A day as the site writes its dates.
 *
 * @param string $day YYYY-MM-DD
 * @return string
 */
function pg_check_in_day_text($day)
{
    return (string) get_absolute_time(array('timestamp' => strtotime($day . ' 12:00:00'), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text', 'timezone_type' => 'site'));
}
