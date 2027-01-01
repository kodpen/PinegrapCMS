<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The places of an event's dates after Edit Event changed how many it has.
 * Loaded by edit_calendar_event.php alone.
 *
 * A date made smaller than what its orders hold leaves some of them without
 * a place: the newest lines are written so (order_items.places_taken), as an
 * order sold beyond the places is. A place that comes back then covers them
 * (pg_reservation_spots_write()) instead of being sold once more. An event
 * that grew covers them first.
 *
 * While places are not limited no sale takes one and no cancel gives one
 * back, so a limit switched on again counts every date from its orders.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

/**
 * The places each date of an event has left, as stored. Read before the
 * event is saved.
 *
 * @param int $event_id
 * @return int[] date => places left; a date nobody reserved has no entry
 */
function pg_calendar_event_places_left($event_id)
{
    $left = array();

    foreach ((array) db_items("SELECT recurrence_number, MIN(number_of_remaining_spots) AS spots
        FROM remaining_reservation_spots
        WHERE calendar_event_id = '" . (int) $event_id . "'
        GROUP BY recurrence_number") as $row) {
        $left[(int) $row['recurrence_number']] = (int) $row['spots'];
    }

    return $left;
}

/**
 * Whether an event counts the places it has left. Pure.
 *
 * @param array $event pg_calendar_event_spots_settings()
 * @return bool
 */
function pg_calendar_event_places_counted(array $event)
{
    return ((int) ($event['reservations'] ?? 0) === 1) && ((int) ($event['limit_reservations'] ?? 0) === 1);
}

/**
 * Whether a save stopped an event's count: every date whose places had run
 * out can be reserved again. Pure.
 *
 * @param array $before pg_calendar_event_spots_settings() before the save
 * @param array $after  the same after it
 * @return bool
 */
function pg_calendar_event_places_unlimited(array $before, array $after)
{
    return pg_calendar_event_places_counted($before) && ((int) ($after['reservations'] ?? 0) === 1) && !pg_calendar_event_places_counted($after);
}

/**
 * How many places orders hold that a smaller event no longer has. Only a date
 * with no place left is short; what was typed for one that has some stands.
 * Never more than the save took off beyond the places that were free, so a
 * date staff had given more places by hand is not counted as short. Pure.
 *
 * @param int $held   the places the date's orders hold
 * @param int $left   the date's places left after the save
 * @param int $before the date's places left before it
 * @param int $was    the event's places before
 * @param int $now    the event's places after
 * @return int
 */
function pg_calendar_event_places_short($held, $left, $before, $was, $now)
{
    if (((int) $left > 0) || ((int) $now >= (int) $was)) {
        return 0;
    }

    return max(0, min((int) $held - (int) $now, (int) $was - (int) $now - (int) $before));
}

/**
 * Takes places off a date's lines, the newest first, so the orders placed
 * first keep theirs. A line's units that refunds took count as got, as in
 * pg_reservation_cover_plan(). The places of a piece go with it: a line sold
 * without a limit, or before they were kept, has none written, and could not
 * be told from one of smaller pieces once it holds a part. Pure.
 *
 * @param array $lines pg_reservation_cover_lines(), the oldest order first
 * @param int   $short the places to take off
 * @return array order item id => array(places_taken, places of a piece)
 */
function pg_calendar_event_places_shrink_plan(array $lines, $short)
{
    $short = max(0, (int) $short);
    $taken = array();

    foreach (array_reverse($lines) as $line) {
        if ($short === 0) {
            break;
        }

        $asked = max(0, (int) $line['quantity']);
        $refunded = min($asked, max(0, (int) $line['refunded']));
        $piece = pg_reservation_piece_places($line['places_taken'], $asked, $line['piece_places'] ?? 1, $line['sold_places'] ?? null);
        $held = pg_reservation_places_to_open($line['places_taken'], $asked, $refunded, $asked - $refunded, $piece, $piece);
        $off = min($short, $held);

        if ($off > 0) {
            $taken[(int) $line['order_item_id']] = array(($refunded * $piece) + $held - $off, $piece);
            $short -= $off;
        }
    }

    return $taken;
}

/**
 * Writes which orders of an event's dates have a place after the event was
 * saved with another number of places, or with its limit switched on. Called
 * after every other write of the save.
 *
 * @param int      $event_id
 * @param array    $before pg_calendar_event_spots_settings() before the save
 * @param int[]    $left   pg_calendar_event_places_left() before the save
 * @param int|null $typed  the date whose places left were typed in the save
 * @return int[] the dates that have more places than before and still take place
 */
function pg_calendar_event_places_settle($event_id, array $before, array $left, $typed = null)
{
    $event_id = (int) $event_id;
    $after = pg_calendar_event_spots_settings($event_id);
    $was = (int) ($before['number_of_initial_spots'] ?? 0);
    $now = (int) ($after['number_of_initial_spots'] ?? 0);
    $on_again = !pg_calendar_event_places_counted($before);
    $opened = array();

    if (!pg_calendar_event_places_counted($after) || (!$on_again && ($was === $now)) || !pg_schema_has('order_items', 'places_taken')) {
        return $opened;
    }

    $dates = array_keys($left);

    if ($on_again) {
        // Places sold without a limit left no row behind.
        $dates = array_unique(array_merge($dates, array_map('intval', (array) db_values("SELECT DISTINCT order_items.recurrence_number
            FROM order_items
            INNER JOIN orders ON orders.id = order_items.order_id
            WHERE (order_items.calendar_event_id = '" . $event_id . "') AND (orders.status NOT IN ('incomplete', 'cancelled'))" . pg_order_item_active_sql()))));
    }

    foreach ($dates as $date) {
        // The date's own lock, which its other writes take too; the same
        // connection may take it again inside.
        $lock = pg_reservation_spots_lock_name(defined('DB_DATABASE') ? DB_DATABASE : '', $event_id, $date);
        $locked = ((int) db_value("SELECT GET_LOCK('" . $lock . "', " . PG_RESERVATION_SPOTS_LOCK_WAIT . ")") === 1);
        $stored = (array) pg_reservation_spots_rows($event_id, $date);
        $current = $stored ? min($stored) : $now;
        $lines = pg_reservation_cover_lines($event_id, $date, 0, true);
        $held = pg_reservation_spots_held($lines);
        $counts = $on_again && (($typed === null) || ((int) $date !== (int) $typed));

        if ($counts) {
            $short = max(0, $held - $now);
            $free = max(0, $now - $held);
        } else {
            $short = $on_again
                ? (($current > 0) ? 0 : max(0, $held - $now))
                : pg_calendar_event_places_short($held, $current, $left[$date] ?? $current, $was, $now);
            $free = ($now > $was) || $on_again ? max(0, $now - $held - $current) : 0;
        }

        foreach (pg_calendar_event_places_shrink_plan($lines, $short) as $order_item_id => $taken) {
            pg_order_places_taken_record($order_item_id, $taken[0], $taken[1]);
        }

        // Orders sold without a place come first.
        $rest = ($free > 0) ? pg_reservation_cover_write($event_id, $date, $free, 0) : 0;

        if ($counts && ($current !== $rest)) {
            pg_reservation_spots_write($event_id, $date, 'set', $rest, $now);

            if (($rest > $current) && !pg_calendar_event_date_gone_now($event_id, $date)) {
                $opened[] = (int) $date;
            }
        }

        if ($locked) {
            db_value("SELECT RELEASE_LOCK('" . $lock . "')");
        }
    }

    return $opened;
}
