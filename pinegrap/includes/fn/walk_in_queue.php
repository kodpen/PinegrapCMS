<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The walk-in queue's rules, pure: they read no table and take plain arrays,
 * so the store, the desk, the person's page and the API share one answer.
 *
 * - The order: within a service the oldest number first; a priority person
 *   before everyone else; a booking that arrived within the grace window
 *   goes in at its booked time, after it as a walk-in at its arrival.
 * - A number is its service's letter and the day's count: A-012.
 * - No new number once the daily cap is reached, outside the hours, or when
 *   the estimate passes the closing time.
 * - The estimate: the median handling time of the handled numbers (from 20;
 *   before that the minutes the place gives), times the people ahead,
 *   divided by the open desks serving the service; shown rounded to five
 *   minutes. Without a handling time only "N ahead" is shown.
 * - "Not here" is offered M minutes after the call; the first time a person
 *   may be moved back (a setting, off by default) and stands as if they
 *   joined at that moment, the second time they leave.
 * - A number's page opens by a signed link: an HMAC of the number under the
 *   site's ENCRYPTION_KEY (pg_booking_key()), only its sha256 stored, the
 *   way a booking's manage link is.
 *
 * Times are unix UTC; a day and its hours are in the site's zone. A place
 * open past midnight stays on the day its opening began (pg_waiting_day()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Handled numbers a service needs before its own median is used. */
const PG_WAITING_MEDIAN_FROM = 20;

/** The estimate is shown rounded to this many minutes. */
const PG_WAITING_ROUND_MINUTES = 5;

/** Days a number's personal fields are kept: the default and the bounds. */
const PG_WAITING_KEEP_DAYS = 30;
const PG_WAITING_KEEP_MIN = 1;
const PG_WAITING_KEEP_MAX = 365;

/**
 * The moment a number takes its place in the order. A walk-in stands at the
 * time it joined; a booking that arrived no later than its time plus the
 * grace window stands at its booked time (never earlier, even when it came
 * early), a later one at its arrival as a walk-in. A number moved back
 * after "Not here" waits again with called_at kept as the moment it was
 * moved back, and stands there: behind everyone who was already waiting,
 * never before its own place.
 *
 * @param array $ticket        joined_at, booking_at (0 without a booking), moved_back, called_at
 * @param int   $grace_seconds the place's grace window
 * @return int
 */
function pg_waiting_order_time($ticket, $grace_seconds)
{
    $joined = isset($ticket['joined_at']) ? (int) $ticket['joined_at'] : 0;
    $booked = isset($ticket['booking_at']) ? (int) $ticket['booking_at'] : 0;
    $time = (($booked > 0) && ($joined <= $booked + max(0, (int) $grace_seconds))) ? $booked : $joined;

    if (!empty($ticket['moved_back']) && !empty($ticket['called_at'])) {
        $time = max($time, (int) $ticket['called_at']);
    }

    return $time;
}

/**
 * Whether a number belongs to a priority person: a non-empty reason.
 *
 * @param array $ticket
 * @return bool
 */
function pg_waiting_is_priority($ticket)
{
    return isset($ticket['priority']) && (trim((string) $ticket['priority']) !== '');
}

/**
 * Waiting numbers in the order they are called: priority people first, then
 * by pg_waiting_order_time(), then by id, so two numbers never tie.
 *
 * @param array $tickets       list of array(id, service, joined_at, priority, booking_at)
 * @param int   $grace_seconds
 * @return array the same rows, ordered, re-indexed
 */
function pg_waiting_order($tickets, $grace_seconds)
{
    $keyed = array();

    foreach ((array) $tickets as $ticket) {

        if (!is_array($ticket)) {
            continue;
        }

        $keyed[] = array(
            pg_waiting_is_priority($ticket) ? 0 : 1,
            pg_waiting_order_time($ticket, $grace_seconds),
            isset($ticket['id']) ? (int) $ticket['id'] : 0,
            $ticket,
        );

    }

    usort($keyed, function ($a, $b) {
        for ($i = 0; $i < 3; $i++) {
            if ($a[$i] !== $b[$i]) {
                return ($a[$i] < $b[$i]) ? -1 : 1;
            }
        }
        return 0;
    });

    return array_column($keyed, 3);
}

/**
 * The number a desk calls next among the waiting ones, null when none of
 * the desk's services has anyone waiting.
 *
 * @param array $tickets       waiting numbers as pg_waiting_order()
 * @param array $services      the service keys the desk serves
 * @param int   $grace_seconds
 * @return array|null
 */
function pg_waiting_next($tickets, $services, $grace_seconds)
{
    $services = array_map('strval', (array) $services);

    foreach (pg_waiting_order($tickets, $grace_seconds) as $ticket) {
        if (isset($ticket['service']) && in_array((string) $ticket['service'], $services, true)) {
            return $ticket;
        }
    }

    return null;
}

/**
 * How many people of the same service stand before a number; null when the
 * number is not among the waiting ones.
 *
 * @param array $tickets       waiting numbers as pg_waiting_order()
 * @param int   $ticket_id
 * @param int   $grace_seconds
 * @return int|null
 */
function pg_waiting_ahead($tickets, $ticket_id, $grace_seconds)
{
    $ordered = pg_waiting_order($tickets, $grace_seconds);
    $service = null;

    foreach ($ordered as $ticket) {
        if ((int) $ticket['id'] === (int) $ticket_id) {
            $service = isset($ticket['service']) ? (string) $ticket['service'] : '';
            break;
        }
    }

    if ($service === null) {
        return null;
    }

    $ahead = 0;

    foreach ($ordered as $ticket) {

        if ((int) $ticket['id'] === (int) $ticket_id) {
            break;
        }

        if (isset($ticket['service']) && ((string) $ticket['service'] === $service)) {
            $ahead++;
        }

    }

    return $ahead;
}

/**
 * A service's letter cleaned: one Latin capital A-Z, '' for anything else.
 *
 * @param mixed $letter
 * @return string
 */
function pg_waiting_letter_clean($letter)
{
    $letter = strtoupper(trim((string) $letter));

    return (preg_match('/^[A-Z]$/', $letter) === 1) ? $letter : '';
}

/**
 * The number shown for a service's letter and the day's count: 'A-012'.
 * The count is padded to three digits and keeps going past 999.
 *
 * @param string $letter
 * @param int    $count  1 for the day's first number
 * @return string '' without a letter or a count
 */
function pg_waiting_number($letter, $count)
{
    $letter = pg_waiting_letter_clean($letter);
    $count = (int) $count;

    if (($letter === '') || ($count <= 0)) {
        return '';
    }

    return $letter . '-' . sprintf('%03d', $count);
}

/**
 * The count of a service's next number from the day's last one (0 when the
 * day has none yet).
 *
 * @param int $last
 * @return int
 */
function pg_waiting_next_count($last)
{
    return max(0, (int) $last) + 1;
}

/**
 * Why a new number is refused, '' when it may be given.
 *
 * - 'closed': outside the hours ($closes_at is 0 or already passed).
 * - 'cap': the day's numbers have reached the daily cap (0 is no cap).
 * - 'closing': the estimate for the new number passes the closing time.
 *   Without an estimate only the hours count.
 *
 * @param int      $taken_today      numbers given today at the place
 * @param int      $cap              the place's daily cap, 0 for none
 * @param int|null $estimate_seconds the new number's estimate, null for none
 * @param int      $now
 * @param int      $closes_at        end of the open range now is in, 0 when closed
 * @return string
 */
function pg_waiting_join_refusal($taken_today, $cap, $estimate_seconds, $now, $closes_at)
{
    $now = (int) $now;
    $closes_at = (int) $closes_at;

    if (($closes_at <= 0) || ($now >= $closes_at)) {
        return 'closed';
    }

    if (((int) $cap > 0) && ((int) $taken_today >= (int) $cap)) {
        return 'cap';
    }

    if (($estimate_seconds !== null) && ($now + (int) $estimate_seconds > $closes_at)) {
        return 'closing';
    }

    return '';
}

/** Days back pg_waiting_day() looks for the last opening: a row of days off covers a year at most. */
const PG_WAITING_DAY_BACK = 400;

/**
 * Days a place open around the clock looks past midnight: back for the people
 * still in its queue, on for the moment it closes. Nobody waits a week.
 */
const PG_WAITING_AROUND_DAYS = 7;

/**
 * The open ranges of a calendar day: its dated exception when there is one
 * (an empty one is a day off), else its weekday's hours. Both are cleaned
 * already (pg_booking_hours_clean(), pg_booking_exceptions_clean()).
 *
 * @param array  $hours
 * @param array  $exceptions
 * @param string $date       'YYYY-MM-DD'
 * @return array list of array('HH:MM', 'HH:MM')
 */
function pg_waiting_day_ranges($hours, $exceptions, $date)
{
    if (array_key_exists($date, $exceptions)) {
        return $exceptions[$date];
    }

    $weekday = (int) (new DateTime($date . ' 12:00:00', new DateTimeZone('UTC')))->format('N');

    return isset($hours[$weekday]) ? $hours[$weekday] : array();
}

/**
 * When the opening of a day's evening ends after midnight, 0 when it does
 * not run on. Hours past midnight are kept as two ranges: one until 24:00
 * and one from 00:00 on the day after. A day open from 00:00 to 24:00 is an
 * opening of its own: were it joined to the evening before, a place that
 * never closes would stay on one day for ever, and its count and its daily
 * cap would never start again. The people of the evening stay in the queue
 * all the same (pg_waiting_queue_days()).
 *
 * @param array        $hours      cleaned
 * @param array        $exceptions cleaned
 * @param string       $date       'YYYY-MM-DD', the day of the evening
 * @param DateTimeZone $zone       the site's zone
 * @return int
 */
function pg_waiting_night_ends_at($hours, $exceptions, $date, $zone)
{
    $evening = pg_waiting_day_ranges($hours, $exceptions, $date);
    $next = pg_waiting_date_shift($date, 1);
    $morning = pg_waiting_day_ranges($hours, $exceptions, $next);

    if (!$evening || !$morning || ($evening[count($evening) - 1][1] !== '24:00')
        || ($morning[0][0] !== '00:00') || ($morning[0][1] === '24:00')) {
        return 0;
    }

    return pg_booking_wall_time($next, $morning[0][1], $zone);
}

/**
 * A calendar day moved by some days.
 *
 * @param string $date 'YYYY-MM-DD'
 * @param int    $days
 * @return string 'YYYY-MM-DD'
 */
function pg_waiting_date_shift($date, $days)
{
    return (new DateTime($date . ' 12:00:00', new DateTimeZone('UTC')))->modify(sprintf('%+d days', (int) $days))->format('Y-m-d');
}

/**
 * Which day it is for a place at a moment: the day its opening began. A
 * place open past midnight stays on that evening until its next opening
 * begins: its numbers, its count and its daily cap go on over midnight, and
 * the people still waiting when it closes can be called. Any other place is
 * on the calendar day in the site's zone.
 *
 * Every reader of a number's day asks this (pg_waiting_place_day()).
 *
 * @param mixed        $hours      JSON text or array, in the bookings' shape
 * @param mixed        $exceptions JSON text or array, in the bookings' shape
 * @param int          $now
 * @param DateTimeZone $zone       the site's zone
 * @return int YYYYMMDD
 */
function pg_waiting_day($hours, $exceptions, $now, $zone)
{
    $hours = pg_booking_hours_clean($hours);
    $exceptions = pg_booking_exceptions_clean($exceptions);
    $today = (new DateTime('@' . (int) $now))->setTimezone($zone)->format('Y-m-d');
    $day = $today;

    for ($back = 0; ($back < PG_WAITING_DAY_BACK) && ($hours || $exceptions); $back++) {

        $before = pg_waiting_date_shift($day, -1);
        $ranges = pg_waiting_day_ranges($hours, $exceptions, $day);

        // The hours that end the night before are no opening of this day.
        if (pg_waiting_night_ends_at($hours, $exceptions, $before, $zone) > 0) {
            array_shift($ranges);
        }

        if ($ranges && (($back > 0) || ((int) $now >= pg_booking_wall_time($day, $ranges[0][0], $zone)))) {
            // The last opening: only one that ran on past midnight holds its day.
            if (pg_waiting_night_ends_at($hours, $exceptions, $day, $zone) === 0) {
                $day = $today;
            }

            return (int) str_replace('-', '', $day);
        }

        $day = $before;

    }

    return (int) str_replace('-', '', $today);
}

/**
 * The days whose people are in a place's queue at a moment: the day the place
 * is on (pg_waiting_day()) and, when that day is open from 00:00 to 24:00, the
 * days before it back to where the place last opened. Whoever waits or is
 * called at 00:00 in a place that does not close stays in the queue, while the
 * new day counts its own numbers. Any other place has the one day.
 *
 * @param mixed        $hours      JSON text or array, in the bookings' shape
 * @param mixed        $exceptions JSON text or array, in the bookings' shape
 * @param int          $now
 * @param DateTimeZone $zone       the site's zone
 * @return int[] YYYYMMDD, the place's day first, then backwards
 */
function pg_waiting_queue_days($hours, $exceptions, $now, $zone)
{
    $hours = pg_booking_hours_clean($hours);
    $exceptions = pg_booking_exceptions_clean($exceptions);
    $days = array(pg_waiting_day($hours, $exceptions, $now, $zone));
    $date = (string) preg_replace('/^(\d{4})(\d{2})(\d{2})$/', '$1-$2-$3', (string) $days[0]);

    while (count($days) <= PG_WAITING_AROUND_DAYS) {

        $ranges = pg_waiting_day_ranges($hours, $exceptions, $date);
        $date = pg_waiting_date_shift($date, -1);
        $evening = pg_waiting_day_ranges($hours, $exceptions, $date);

        if (!$ranges || ($ranges[0] !== array('00:00', '24:00')) || !$evening || ($evening[count($evening) - 1][1] !== '24:00')) {
            break;
        }

        $days[] = (int) str_replace('-', '', $date);

    }

    return $days;
}

/**
 * The SQL condition on waiting_tickets that keeps a place's queue: every
 * number of its day, and of the days before (pg_waiting_queue_days()) those
 * still waiting or called. Pure.
 *
 * @param int[] $days pg_waiting_queue_days()
 * @return string
 */
function pg_waiting_queue_days_sql($days)
{
    $days = array_map('intval', array_values((array) $days));
    $today = "day = '" . (int) array_shift($days) . "'";

    return $days ? '(' . $today . ' OR (day IN (' . implode(', ', $days) . ") AND state IN ('waiting', 'called')))" : $today;
}

/**
 * The SQL condition on waiting_tickets for the numbers a new one is counted
 * after: those of the place's day, and of whoever is still in the queue from
 * the days before, so no two people in the place hold the same number. A
 * number sent to another service keeps the day it was taken on and is unique
 * there too. Pure.
 *
 * @param int[] $days    pg_waiting_queue_days()
 * @param int   $own_day the day the number is written with, 0 for the place's
 * @return string
 */
function pg_waiting_counted_days_sql($days, $own_day = 0)
{
    $where = pg_waiting_queue_days_sql($days);

    if (((int) $own_day > 0) && ((int) $own_day !== (int) reset($days))) {
        $where = '(' . $where . " OR day = '" . (int) $own_day . "')";
    }

    return $where;
}

/**
 * The moment the place closes, 0 when it is closed now: the end of the open
 * range a moment falls in, and for one until midnight that runs on, the end
 * of the hours after it, over as many midnights as the place stays open. One
 * that never closes gives a moment a week on.
 *
 * @param mixed        $hours      JSON text or array
 * @param mixed        $exceptions JSON text or array
 * @param int          $now
 * @param DateTimeZone $zone       the site's zone
 * @return int
 */
function pg_waiting_closes_at($hours, $exceptions, $now, $zone)
{
    $hours = pg_booking_hours_clean($hours);
    $exceptions = pg_booking_exceptions_clean($exceptions);
    $day = (new DateTime('@' . (int) $now))->setTimezone($zone)->format('Y-m-d');

    foreach (pg_waiting_day_ranges($hours, $exceptions, $day) as $range) {

        $start = pg_booking_wall_time($day, $range[0], $zone);
        $end = pg_booking_wall_time($day, $range[1], $zone);

        if (((int) $now >= $start) && ((int) $now < $end)) {

            for ($on = 0, $until = $range[1]; ($until === '24:00') && ($on < PG_WAITING_AROUND_DAYS); $on++) {

                $day = pg_waiting_date_shift($day, 1);
                $morning = pg_waiting_day_ranges($hours, $exceptions, $day);

                if (!$morning || ($morning[0][0] !== '00:00')) {
                    break;
                }

                $until = $morning[0][1];
                $end = pg_booking_wall_time($day, $until, $zone);

            }

            return $end;
        }

    }

    return 0;
}

/**
 * The median of a list of numbers, null for an empty list; the mean of the
 * middle two for an even count, rounded to a whole second.
 *
 * @param array $values
 * @return int|null
 */
function pg_waiting_median($values)
{
    $values = array_map('intval', array_values((array) $values));
    $count = count($values);

    if ($count === 0) {
        return null;
    }

    sort($values);
    $middle = intdiv($count, 2);

    if (($count % 2) === 1) {
        return $values[$middle];
    }

    return (int) round(($values[$middle - 1] + $values[$middle]) / 2);
}

/**
 * A service's handling time in seconds: the median of its handled numbers
 * once there are PG_WAITING_MEDIAN_FROM of them, before that the minutes
 * the place gives, null when neither is there.
 *
 * @param array $durations     seconds each handled number took (the caller's window, 14 days)
 * @param int   $start_minutes the place's length for the service, 0 for none
 * @return int|null
 */
function pg_waiting_handling_seconds($durations, $start_minutes)
{
    $durations = (array) $durations;

    if (count($durations) >= PG_WAITING_MEDIAN_FROM) {
        return pg_waiting_median($durations);
    }

    return ((int) $start_minutes > 0) ? ((int) $start_minutes * 60) : null;
}

/**
 * How many open desks serve a service. A paused or closed desk is not
 * counted.
 *
 * @param array  $desks   list of array(state, services)
 * @param string $service
 * @return int
 */
function pg_waiting_open_desks($desks, $service)
{
    $count = 0;

    foreach ((array) $desks as $desk) {

        if (!is_array($desk) || !isset($desk['state']) || ($desk['state'] !== 'open')) {
            continue;
        }

        $services = isset($desk['services']) ? array_map('strval', (array) $desk['services']) : array();

        if (in_array((string) $service, $services, true)) {
            $count++;
        }

    }

    return $count;
}

/**
 * The wait before a number in seconds: the people ahead times the handling
 * time, divided by the open desks. Null without a handling time or an open
 * desk.
 *
 * @param int      $ahead
 * @param int|null $handling_seconds
 * @param int      $open_desks
 * @return int|null
 */
function pg_waiting_estimate_seconds($ahead, $handling_seconds, $open_desks)
{
    if (($handling_seconds === null) || ((int) $open_desks <= 0)) {
        return null;
    }

    return (int) round(max(0, (int) $ahead) * (int) $handling_seconds / (int) $open_desks);
}

/**
 * The estimate as shown, "about" so many minutes: to the nearest five, and
 * never below five while there is a wait. Null stays null.
 *
 * @param int|null $seconds
 * @return int|null
 */
function pg_waiting_estimate_minutes($seconds)
{
    if ($seconds === null) {
        return null;
    }

    $seconds = (int) $seconds;

    if ($seconds <= 0) {
        return 0;
    }

    $step = PG_WAITING_ROUND_MINUTES * 60;

    return max(1, (int) round($seconds / $step)) * PG_WAITING_ROUND_MINUTES;
}

/**
 * Whether "Not here" may be pressed: M minutes have passed since the call.
 *
 * @param int $called_at 0 when the number has not been called
 * @param int $now
 * @param int $minutes   the place's setting
 * @return bool
 */
function pg_waiting_not_here_allowed($called_at, $now, $minutes)
{
    if ((int) $called_at <= 0) {
        return false;
    }

    return (int) $now - (int) $called_at >= max(0, (int) $minutes) * 60;
}

/**
 * What "Not here" does to a number: 'moved_back' the first time when the
 * place moves people back, otherwise 'left'.
 *
 * @param int  $moved_back how many times the number was moved back already
 * @param bool $move_back  the place's setting, off by default
 * @return string
 */
function pg_waiting_not_here_outcome($moved_back, $move_back)
{
    return ($move_back && ((int) $moved_back < 1)) ? 'moved_back' : 'left';
}

/**
 * The raw token of a number's page link: an HMAC of the number and the time
 * it joined under the site's key. Only its sha256 is stored.
 *
 * @param int    $ticket_id
 * @param int    $joined_at
 * @param string $key       the site's ENCRYPTION_KEY (pg_booking_key())
 * @return string 64 hex characters, '' without a number or a key
 */
function pg_waiting_ticket_token($ticket_id, $joined_at, $key)
{
    $ticket_id = (int) $ticket_id;
    $key = (string) $key;

    if (($ticket_id <= 0) || ($key === '')) {
        return '';
    }

    return hash_hmac('sha256', 'waiting-ticket:' . $ticket_id . ':' . (int) $joined_at, $key);
}

/**
 * Whether a link's token matches a number's stored hash. A number whose
 * hash was cleared opens nothing.
 *
 * @param string $token  from the link
 * @param string $stored sha256 of the token
 * @return bool
 */
function pg_waiting_ticket_token_valid($token, $stored)
{
    $token = (string) $token;
    $stored = (string) $stored;

    if ((preg_match('/^[0-9a-f]{64}$/', $token) !== 1) || (strlen($stored) !== 64)) {
        return false;
    }

    return hash_equals($stored, hash('sha256', $token));
}

/**
 * A place's keep period in days, from its settings (keep_days): 30 when it
 * is not set, within 1 and 365.
 *
 * @param mixed $settings JSON text or array
 * @return int
 */
function pg_waiting_keep_days($settings)
{
    if (is_string($settings)) {
        $settings = json_decode($settings, true);
    }

    if (!is_array($settings) || !isset($settings['keep_days']) || !is_numeric($settings['keep_days'])) {
        return PG_WAITING_KEEP_DAYS;
    }

    return max(PG_WAITING_KEEP_MIN, min(PG_WAITING_KEEP_MAX, (int) $settings['keep_days']));
}

/**
 * The moment before which a number joined has passed its keep period.
 *
 * @param int $days
 * @param int $now
 * @return int
 */
function pg_waiting_keep_cutoff($days, $now)
{
    return (int) $now - (max(PG_WAITING_KEEP_MIN, (int) $days) * 86400);
}

/**
 * What a number's personal fields become once its keep period has passed:
 * the name, phone, e-mail, contact and priority reason are emptied and its
 * link stops opening (an empty hash opens nothing). The service, state,
 * desk, staff member and times stay for the report.
 *
 * @return array column => value
 */
function pg_waiting_clear_fields()
{
    return array(
        'name'       => '',
        'phone'      => '',
        'email'      => '',
        'contact_id' => 0,
        'priority'   => '',
        'token_hash' => '',
    );
}
