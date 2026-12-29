<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The door's entries of a series whose days move. An entry of a series
 * ticket names its date by the date's number in the series, so when the
 * first day or the repeat pattern changes the number stands for another day.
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
 * @param array  $entries rows of id, ticket_id, recurrence_number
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
        $day = $before[$was] ?? '';

        if (($day === '') || !isset($numbers[$day])) {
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
        }
    }

    return $plan;
}

/**
 * The days of a series as stored now, by their numbers; none for an event
 * that gives no series tickets.
 *
 * @param int $event_id
 * @return array date number => 'Y-m-d'
 */
function pg_event_checkins_days($event_id)
{
    $event = db_item("SELECT start_time, recurrence, recurrence_number, recurrence_type, recurrence_month_type, separate_reservations,
            recurrence_day_sun, recurrence_day_mon, recurrence_day_tue, recurrence_day_wed, recurrence_day_thu, recurrence_day_fri, recurrence_day_sat
        FROM calendar_events WHERE id = '" . (int) $event_id . "'");

    if (!is_array($event) || !pg_event_ticket_is_series($event + array('total_recurrence_number' => $event['recurrence_number'] ?? 0))) {
        return array();
    }

    return pg_calendar_event_dates($event, substr((string) $event['start_time'], 0, 10));
}

/**
 * The days of a series people were entered on, read before the event is
 * saved, for pg_event_checkins_follow().
 *
 * @param int $event_id
 * @return array empty when nobody was entered
 */
function pg_event_checkins_before($event_id)
{
    if (!pg_event_ticket_checkins_ready()
        || !db_value("SELECT id FROM event_ticket_checkins WHERE calendar_event_id = '" . (int) $event_id . "' LIMIT 1")) {
        return array();
    }

    return pg_event_checkins_days($event_id);
}

/**
 * Brings the entries to the numbers their days have once the event is saved
 * (pg_event_checkins_moved()). An event that no longer is a series keeps them.
 *
 * @param int   $event_id
 * @param array $before   pg_event_checkins_before()
 * @return void
 */
function pg_event_checkins_follow($event_id, array $before)
{
    $after = $before ? pg_event_checkins_days($event_id) : array();

    if (!$after || ($after === $before)) {
        return;
    }

    $of = "WHERE calendar_event_id = '" . (int) $event_id . "'";
    $plan = pg_event_checkins_moved((array) db_items("SELECT id, ticket_id, recurrence_number FROM event_ticket_checkins " . $of), $before, $after, date('Y-m-d'));

    if ($plan['drop']) {
        db_q("DELETE FROM event_ticket_checkins WHERE id IN (" . implode(', ', $plan['drop']) . ")");
    }

    if (!$plan['move']) {
        return;
    }

    $cases = '';

    foreach ($plan['move'] as $id => $number) {
        $cases .= ' WHEN ' . $id . ' THEN ' . $number;
    }

    // A ticket has one row a number, checked row by row: the new numbers are
    // set beside the old ones first, then brought down together.
    $moved = "WHERE id IN (" . implode(', ', array_keys($plan['move'])) . ")";

    if (db_q("UPDATE event_ticket_checkins SET recurrence_number = 1000000 + CASE id" . $cases . " END " . $moved)) {
        db_q("UPDATE event_ticket_checkins SET recurrence_number = recurrence_number - 1000000 " . $moved . " ORDER BY recurrence_number");
    }
}
