<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The door's entries of a series whose days move. An entry of a series
 * ticket names its date by the date's number in the series, so when the
 * first day or the repeat pattern changes the number stands for another day.
 * A ticket of an event that is no series is marked used on its own row
 * instead, so an event made a series turns that into the entry of its day,
 * and one made a single event turns the entry of its day into that.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');

/**
 * What becomes of the entries of a series whose dates changed. An entry goes
 * with its day to the number that day has now. One whose day left the series
 * keeps its number while the date now on it is over, as that evening counts
 * as entered, and is dropped when that date is still to come: its ticket has
 * to be let in then. A ticket has one entry on a date, the one of that very
 * day first. Pure.
 *
 * @param array  $entries rows of id, ticket_id, recurrence_number, and day
 *                        ('Y-m-d') where the number does not tell it
 * @param array  $before  date number => 'Y-m-d' before the change
 * @param array  $after   date number => 'Y-m-d' after it
 * @param string $today   'Y-m-d'
 * @return array move (entry id => new number, changed ones only), drop (ids)
 */
function pg_event_checkins_moved(array $entries, array $before, array $after, $today)
{
    $plan = array('move' => array(), 'drop' => array());

    if ($before === $after) {
        return $plan;
    }

    $numbers = array_flip($after);
    $left = array();
    $taken = array();

    foreach ($entries as $entry) {
        $was = (int) $entry['recurrence_number'];
        $day = $entry['day'] ?? ($before[$was] ?? '');

        if (($day === '') || !isset($numbers[$day]) || isset($taken[(int) $entry['ticket_id']][(int) $numbers[$day]])) {
            $left[] = $entry;
            continue;
        }

        $taken[(int) $entry['ticket_id']][(int) $numbers[$day]] = true;

        if ((int) $numbers[$day] !== $was) {
            $plan['move'][(int) $entry['id']] = (int) $numbers[$day];
        }
    }

    foreach ($left as $entry) {
        $was = (int) $entry['recurrence_number'];

        if (!isset($after[$was]) || ($after[$was] >= $today) || isset($taken[(int) $entry['ticket_id']][$was])) {
            $plan['drop'][] = (int) $entry['id'];
            continue;
        }

        $taken[(int) $entry['ticket_id']][$was] = true;
    }

    return $plan;
}

/**
 * The days of an event as stored now, by their numbers, and whether it gives
 * series tickets.
 *
 * @param int $event_id
 * @return array series (bool), days (date number => 'Y-m-d'; date 0 alone for
 *               an event that gives no series tickets)
 */
function pg_event_checkins_days($event_id)
{
    $event = db_item("SELECT start_time, recurrence, recurrence_number, recurrence_type, recurrence_month_type, separate_reservations,
            recurrence_day_sun, recurrence_day_mon, recurrence_day_tue, recurrence_day_wed, recurrence_day_thu, recurrence_day_fri, recurrence_day_sat
        FROM calendar_events WHERE id = '" . (int) $event_id . "'");

    if (!is_array($event)) {
        return array('series' => false, 'days' => array());
    }

    $start = substr((string) $event['start_time'], 0, 10);
    $series = pg_event_ticket_is_series($event + array('total_recurrence_number' => $event['recurrence_number'] ?? 0));

    return array('series' => $series, 'days' => $series ? pg_calendar_event_dates($event, $start) : array($start));
}

/**
 * The days of an event people were checked in on, read before the event is
 * saved, for pg_event_checkins_follow().
 *
 * @param int $event_id
 * @return array pg_event_checkins_days(), empty when nobody was checked in
 */
function pg_event_checkins_before($event_id)
{
    if (!pg_event_ticket_checkins_ready()
        || !db_value("SELECT EXISTS (SELECT 1 FROM event_ticket_checkins WHERE calendar_event_id = '" . (int) $event_id . "')
            OR EXISTS (SELECT 1 FROM event_tickets WHERE (calendar_event_id = '" . (int) $event_id . "') AND (recurrence_number = 0) AND (used_at > 0))")) {
        return array();
    }

    return pg_event_checkins_days($event_id);
}

/**
 * Brings the entries to the numbers their days have once the event is saved
 * (pg_event_checkins_moved()). An event made a series gets the entries of
 * the tickets used before. In one that no longer is a series those entered on
 * the day it has now are used, and the entries of other days stay.
 *
 * @param int   $event_id
 * @param array $before   pg_event_checkins_before()
 * @return void
 */
function pg_event_checkins_follow($event_id, array $before)
{
    $after = $before ? pg_event_checkins_days($event_id) : $before;

    if ($after === $before) {
        return;
    }

    if (!$after['series']) {
        $number = $before['series'] ? pg_event_checkins_number($before['days'], $after['days']) : null;

        if ($number !== null) {
            pg_event_checkins_leave($event_id, $number);
        }

        return;
    }

    $of = "WHERE calendar_event_id = '" . (int) $event_id . "'";
    $entries = (array) db_items("SELECT id, ticket_id, recurrence_number, checked_at FROM event_ticket_checkins " . $of);

    // Kept while the event was no series: its day may have changed since, so
    // the numbers no longer tell the days.
    if (!$before['series']) {
        foreach ($entries as &$entry) {
            $entry['day'] = pg_event_checkins_day_of((int) $entry['checked_at'], $after['days']);
        }

        unset($entry);
    }

    $used = $before['series'] ? array() : pg_event_checkins_used($event_id, $before['days'][0]);
    $plan = pg_event_checkins_moved(array_merge($used, $entries), $before['series'] ? $before['days'] : array(), $after['days'], date('Y-m-d'));

    pg_event_checkins_write(array_column($entries, 'id'), $plan);
    pg_event_checkins_enter($event_id, $used, $plan);
}

/**
 * The day of a series an entry was made on, by the time it was made: that
 * day, or the one before for an evening that ran past midnight, as the door
 * takes a date as over at six in the morning. Pure but for the time zone.
 *
 * @param int   $checked_at unix time
 * @param array $days       date number => 'Y-m-d'
 * @return string '' when the series has neither day
 */
function pg_event_checkins_day_of($checked_at, array $days)
{
    foreach (array($checked_at, $checked_at - 6 * 3600) as $time) {
        $day = date('Y-m-d', $time);

        if (in_array($day, $days, true)) {
            return $day;
        }
    }

    return '';
}

/**
 * The number the one day of an event had while it was a series. Pure.
 *
 * @param array $before date number => 'Y-m-d' of the series
 * @param array $after  the event's day under 0
 * @return int|null null when the series had no such day
 */
function pg_event_checkins_number(array $before, array $after)
{
    $number = array_search($after[0] ?? '', $before, true);

    return ($number === false) ? null : (int) $number;
}

/**
 * Marks the tickets entered on a date of the series used on their own rows,
 * as the door reads them once the event has that day alone. A void ticket
 * stays void and keeps when it was used, for a restore of its order.
 *
 * @param int $event_id
 * @param int $number the date's number in the series
 * @return void
 */
function pg_event_checkins_leave($event_id, $number)
{
    $of = "(event_ticket_checkins.calendar_event_id = '" . (int) $event_id . "') AND (event_ticket_checkins.recurrence_number = '" . (int) $number . "')";

    if (db_q("UPDATE event_tickets INNER JOIN event_ticket_checkins ON event_ticket_checkins.ticket_id = event_tickets.id
            SET event_tickets.state = IF(event_tickets.state = 'valid', 'used', event_tickets.state),
                event_tickets.used_at = event_ticket_checkins.checked_at, event_tickets.used_by = event_ticket_checkins.checked_by
            WHERE " . $of . " AND (event_tickets.recurrence_number = 0)")) {
        db_q("DELETE FROM event_ticket_checkins WHERE " . $of);
    }
}

/**
 * The tickets used while the event was no series, as entries of its day for
 * pg_event_checkins_moved(). Their ids are the tickets' below 0, so they
 * meet no entry's. A void ticket is one of them when it was used before.
 *
 * @param int    $event_id
 * @param string $day 'Y-m-d'
 * @return array
 */
function pg_event_checkins_used($event_id, $day)
{
    return array_map(function ($ticket_id) use ($day) {
        return array('id' => -(int) $ticket_id, 'ticket_id' => (int) $ticket_id, 'recurrence_number' => 0, 'day' => $day);
    }, (array) db_values("SELECT id FROM event_tickets
        WHERE (calendar_event_id = '" . (int) $event_id . "') AND (recurrence_number = 0) AND (used_at > 0)"));
}

/**
 * Writes the entries of the tickets used before their event was a series.
 * Their own rows are valid again, as a series ticket's is: one left used
 * would be refused on every date.
 *
 * @param int   $event_id
 * @param array $used pg_event_checkins_used()
 * @param array $plan pg_event_checkins_moved()
 * @return void
 */
function pg_event_checkins_enter($event_id, array $used, array $plan)
{
    $numbers = array();

    foreach ($used as $entry) {
        $numbers[in_array($entry['id'], $plan['drop'], true) ? '' : (int) ($plan['move'][$entry['id']] ?? 0)][] = $entry['ticket_id'];
    }

    foreach ($numbers as $number => $ticket_ids) {
        $of = "WHERE id IN (" . implode(', ', $ticket_ids) . ")";

        if (($number !== '') && !db_q("INSERT IGNORE INTO event_ticket_checkins (ticket_id, calendar_event_id, recurrence_number, checked_at, checked_by)
            SELECT id, calendar_event_id, " . (int) $number . ", used_at, used_by FROM event_tickets " . $of)) {
            continue;
        }

        db_q("UPDATE event_tickets SET state = IF(state = 'used', 'valid', state), used_at = 0, used_by = 0 " . $of);
    }
}

/**
 * Writes what became of the entries that stand.
 *
 * @param array $ids  their ids
 * @param array $plan pg_event_checkins_moved()
 * @return void
 */
function pg_event_checkins_write(array $ids, array $plan)
{
    $drop = array_intersect($plan['drop'], $ids);
    $move = array_intersect_key($plan['move'], array_flip($ids));

    if ($drop) {
        db_q("DELETE FROM event_ticket_checkins WHERE id IN (" . implode(', ', $drop) . ")");
    }

    if (!$move) {
        return;
    }

    $cases = '';

    foreach ($move as $id => $number) {
        $cases .= ' WHEN ' . $id . ' THEN ' . $number;
    }

    // A ticket has one row a number, checked row by row: the new numbers are
    // set beside the old ones first, then brought down together.
    $moved = "WHERE id IN (" . implode(', ', array_keys($move)) . ")";

    if (db_q("UPDATE event_ticket_checkins SET recurrence_number = 1000000 + CASE id" . $cases . " END " . $moved)) {
        db_q("UPDATE event_ticket_checkins SET recurrence_number = recurrence_number - 1000000 " . $moved . " ORDER BY recurrence_number");
    }
}
