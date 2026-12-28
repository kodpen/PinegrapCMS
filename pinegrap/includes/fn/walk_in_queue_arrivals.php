<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How a walk-in queue number arrives beyond a plain walk-in: a priority
 * group given at the kiosk or by staff, and changed at the desk; a booking
 * folded in ("I have a booking" finds today's booking with one of the
 * place's Bookings staff by the phone or e-mail it was made with, and the
 * number then stands at the booked time within the grace window); and a
 * person who took a number from the site saying "I'm on my way". Bookings
 * keep their rows and moves: the arrival is only a queue row naming the
 * booking. The matching rules are pure; the reads need pg_waiting_ready()
 * and pg_booking_ready().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Booking states a person may arrive with: the others are over or not booked. */
const PG_WAITING_BOOKING_STATES = array('confirmed', 'requested');

/**
 * How far past an end of the day "I have a booking" looks where the place does
 * not close at that midnight, in seconds: two hours. A day that ends in mid
 * opening would hide the booking of 00:10 from who comes at 23:50, and that of
 * 23:55 from who comes at 00:05. Two hours cover coming early and coming late;
 * a longer reach would offer the bookings of another evening.
 */
const PG_WAITING_BOOKING_MARGIN = 7200;

/**
 * A priority group's key when the place has that group, '' otherwise (no
 * priority). Pure.
 *
 * @param mixed $key
 * @param array $groups the place's settings priority list
 * @return string
 */
function pg_waiting_priority_clean($key, $groups)
{
    if (!is_scalar($key) || ((string) $key === '')) {
        return '';
    }

    foreach ((array) $groups as $group) {
        if (is_array($group) && (($group['key'] ?? '') === (string) $key)) {
            return (string) $key;
        }
    }

    return '';
}

/**
 * Whether a place folds bookings in: it names Bookings staff and the
 * bookings are installed.
 *
 * @param array $place
 * @return bool
 */
function pg_waiting_takes_bookings($place)
{
    return !empty($place['settings']['booking_staff']) && function_exists('pg_booking_ready') && pg_booking_ready();
}

/**
 * Whether a booking row was made with this phone or e-mail: the phones
 * compared as pg_sms_number() writes them, the e-mails without case. Pure
 * but for pg_sms_number().
 *
 * @param array  $booking phone, email
 * @param string $phone   as pg_sms_number() gives it, '' for none
 * @param string $email   '' for none
 * @return bool
 */
function pg_waiting_booking_matches($booking, $phone, $email)
{
    $email = strtolower(trim((string) $email));

    if (($email !== '') && (strtolower(trim((string) ($booking['email'] ?? ''))) === $email)) {
        return true;
    }

    if ((string) $phone === '') {
        return false;
    }

    $booked = trim((string) ($booking['phone'] ?? ''));

    return ($booked !== '') && (pg_sms_number($booked) === (string) $phone);
}

/**
 * The booking a person arrives with among the day's matching ones: a live
 * one (confirmed or requested) not already in the queue, the nearest to
 * now. People who share a phone or an address are told apart by the name
 * typed: a booking in that name goes before a nearer one in another. Pure.
 *
 * @param array  $bookings rows with id, start_at, status, name
 * @param int[]  $in_queue booking ids that already have a number
 * @param int    $now
 * @param string $name     '' for none
 * @return array|null
 */
function pg_waiting_booking_pick($bookings, $in_queue, $now, $name = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

    $in_queue = array_map('intval', (array) $in_queue);
    $best = null;
    $words = pg_person_name_words($name);

    foreach ((array) $bookings as $booking) {

        if (!is_array($booking) || !in_array((string) ($booking['status'] ?? ''), PG_WAITING_BOOKING_STATES, true)
            || in_array((int) ($booking['id'] ?? 0), $in_queue, true)) {
            continue;
        }

        // Compared in this order: the name, how near, the lower id. A first
        // name alone is enough among the bookings of one phone.
        $booked = pg_person_name_words($booking['name'] ?? '');
        $named = pg_person_name_same($name, $booking['name'] ?? '') || ((count($words) === 1) && $booked && ($booked[0] === $words[0]));
        $rank = array($named ? 0 : 1, abs((int) $booking['start_at'] - (int) $now), (int) $booking['id']);

        if (($best === null) || ($rank < $best[0])) {
            $best = array($rank, $booking);
        }

    }

    return ($best === null) ? null : $best[1];
}

/**
 * The start and end (exclusive) of a place's day in the site's zone, unix
 * UTC: from its midnight to the next one, or to the end of the opening that
 * runs on past it, so at 00:10 a booking of 23:45 is still today's.
 *
 * @param array $place hours, exceptions
 * @param int   $now
 * @return int[] array(start, end)
 */
function pg_waiting_day_bounds($place, $now)
{
    $zone = new DateTimeZone(date_default_timezone_get());
    $day = (string) preg_replace('/^(\d{4})(\d{2})(\d{2})$/', '$1-$2-$3', (string) pg_waiting_place_day($place, $now));
    $night = pg_waiting_night_ends_at(pg_booking_hours_clean($place['hours'] ?? array()), pg_booking_exceptions_clean($place['exceptions'] ?? array()), $day, $zone);

    return array(pg_booking_wall_time($day, '00:00', $zone), max($night, pg_booking_wall_time($day, '24:00', $zone)));
}

/**
 * The start and end (exclusive) between which a person's booking is looked for:
 * the place's day (pg_waiting_day_bounds()), and PG_WAITING_BOOKING_MARGIN past
 * each end at which the place stays open around the clock. An end at which it
 * is closed, or whose night runs on to a closing time, stays as it is. The
 * margin is time that passes, so a day of 23 or 25 hours moves nothing.
 *
 * @param array $place hours, exceptions
 * @param int   $now
 * @return int[] array(start, end)
 */
function pg_waiting_booking_window($place, $now)
{
    list($start, $end) = pg_waiting_day_bounds($place, $now);
    $days = pg_waiting_place_queue_days($place, $now);
    $next = pg_waiting_place_queue_days($place, $end);

    // More than one day in the queue: the place did not close before the
    // first of them. At the end that has to be the next day, as a night that
    // runs on keeps the day it began.
    return array(
        (count($days) > 1) ? $start - PG_WAITING_BOOKING_MARGIN : $start,
        ((count($next) > 1) && ($next[0] !== $days[0])) ? $end + PG_WAITING_BOOKING_MARGIN : $end,
    );
}

/**
 * The bookings that already have a number in the queue: every number naming
 * one but those that left it. A person who pressed "Leave the queue" may
 * come back with the same booking; a number waiting, called, served or not
 * here keeps it. A booking moved to another time since frees itself from a
 * number that is over or of an earlier day: that one was for the old time.
 * Pure.
 *
 * @param array $tickets rows with booking_id, booking_at, state, day
 * @param int[] $starts  the bookings' present starts by id
 * @param int[] $days    the days in the queue now
 * @return int[]
 */
function pg_waiting_bookings_in_queue($tickets, $starts = array(), $days = array())
{
    $ids = array();

    foreach ((array) $tickets as $ticket) {
        $id = is_array($ticket) ? (int) ($ticket['booking_id'] ?? 0) : 0;
        $state = $ticket['state'] ?? '';

        if (($id < 1) || ($state === 'left')) {
            continue;
        }

        $moved = isset($starts[$id]) && ((int) ($ticket['booking_at'] ?? 0) !== (int) $starts[$id]);
        $standing = in_array($state, array('waiting', 'called'), true) && in_array((int) ($ticket['day'] ?? 0), array_map('intval', $days), true);

        if (!$moved || $standing) {
            $ids[] = $id;
        }
    }

    return $ids;
}

/**
 * Today's booking with one of the place's Bookings staff made with this
 * phone or e-mail and not yet in the queue, or null. Where the place does not
 * close at midnight, also one just past it (pg_waiting_booking_window()).
 *
 * @param array    $place
 * @param string   $phone as pg_sms_number() gives it
 * @param string   $email
 * @param int|null $now
 * @param string   $name  the name typed, '' for none
 * @return array|null id, start_at, status
 */
function pg_waiting_booking_find($place, $phone, $email, $now = null, $name = '')
{
    $now = ($now === null) ? time() : (int) $now;

    if (!pg_waiting_takes_bookings($place) || (((string) $phone === '') && ((string) $email === ''))) {
        return null;
    }

    list($start, $end) = pg_waiting_booking_window($place, $now);
    $staff = implode(',', array_map('intval', $place['settings']['booking_staff']));
    $rows = (array) db_items("SELECT id, start_at, status, phone, email, name FROM bookings WHERE staff_id IN (" . $staff . ") AND start_at >= '" . $start . "' AND start_at < '" . $end . "' AND status IN ('confirmed', 'requested')");
    $rows = array_values(array_filter($rows, function ($row) use ($phone, $email) {
        return pg_waiting_booking_matches($row, $phone, $email);
    }));

    if (!$rows) {
        return null;
    }

    $starts = array_column($rows, 'start_at', 'id');
    $in_queue = pg_waiting_bookings_in_queue((array) db_items("SELECT booking_id, booking_at, state, day FROM waiting_tickets WHERE booking_id IN (" . implode(',', array_map('intval', array_column($rows, 'id'))) . ")"), $starts, pg_waiting_place_queue_days($place, $now));

    return pg_waiting_booking_pick($rows, $in_queue, $now, $name);
}

/**
 * Whether the person's page offers "I'm on my way": a number taken from
 * the site (not at the place), still waiting, not said yet. Pure.
 *
 * @param array $ticket source, state, on_way_at
 * @return bool
 */
function pg_waiting_on_way_offered($ticket)
{
    return (($ticket['source'] ?? '') === 'site') && (($ticket['state'] ?? '') === 'waiting') && ((int) ($ticket['on_way_at'] ?? 0) === 0);
}

/**
 * "I'm on my way": written once, while the number waits. The desk sees it
 * as the On the way pill.
 *
 * @param array    $ticket
 * @param int|null $now
 * @return bool
 */
function pg_waiting_on_way($ticket, $now = null)
{
    if (!pg_waiting_on_way_offered($ticket)) {
        return false;
    }

    $done = db_q("UPDATE waiting_tickets SET on_way_at = ? WHERE id = ? AND state = 'waiting' AND on_way_at = 0", array(($now === null) ? time() : (int) $now, (int) $ticket['id']));

    return ($done !== false) && (mysqli_affected_rows(db::$con) > 0);
}

/**
 * The desk gives a waiting number a priority group or takes it away ('').
 *
 * @param array  $place
 * @param int    $ticket_id
 * @param string $key       a group's key, '' for none
 * @return bool
 */
function pg_waiting_set_priority($place, $ticket_id, $key)
{
    $key = pg_waiting_priority_clean($key, $place['settings']['priority']);
    $done = db_q("UPDATE waiting_tickets SET priority = ? WHERE id = ? AND place_id = ? AND state = 'waiting'", array($key, (int) $ticket_id, (int) $place['id']));

    return ($done !== false) && (mysqli_affected_rows(db::$con) > 0);
}
