<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Appointment bookings (2026.11.0, 11.0.157): the model of the three tables
 * booking_services, booking_staff and bookings, and the slot engine.
 *
 * Times are unix seconds (UTC) in the tables; a staff member's hours are
 * wall-clock times of the site's zone, turned into real time day by day, so a
 * DST change day has one hour less or more to offer. A slot is a start time:
 * the service's length must fit inside the day's hours, and the slot with its
 * buffers before and after must not meet a busy range (another booking, a
 * Workspace calendar event). Buffers keep bookings apart; they do not shorten
 * the hours.
 *
 * A row in bookings takes its slot through the unique key (staff_id, lane,
 * slot_at); slot_at is a copy of start_at on every row but a cancelled one,
 * where it is NULL, so a cancelled booking gives its slot back and keeps its
 * real time (a cancel or a reschedule writes slot_at with the status or the
 * times in one UPDATE). A booking marked done before its end may give its time
 * back the same way: slot_at NULL on a done row (pg_booking_time_freed()). A
 * visitor's hold is a 'held' row that lives until hold_until,
 * confirming turns it into 'requested' or 'confirmed', and a second row for
 * the same staff member and start is refused by the key, which is the "just
 * taken" answer. A slot of another length that only overlaps is refused
 * under a per-staff lock before the INSERT.
 *
 * A service with hours of its own (booking_services.own_hours) is taken by no
 * staff member: its booking has staff_id 0, its rooms and devices alone say
 * whether it is free (pg_booking_resource_claim(), under a lock on each), and
 * lane, the first of them, keeps two such bookings of one start apart in the
 * key. lane is 0 on every booking of a staff member.
 *
 * The manage link's token is an HMAC of the booking and bookings.manage_token
 * under the site's ENCRYPTION_KEY, so every mail draws the same link from the
 * row and a move, which leaves that column alone, stops none. The column is a
 * hash of the booking's customer: it changes when the booking goes to another.
 *
 * Every reader asks pg_booking_ready() first: files land before the upgrade
 * creates the tables.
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
 * Whether the upgrade has created the three tables.
 *
 * @return bool
 */
function pg_booking_ready()
{
    return function_exists('pg_schema_has')
        && pg_schema_has('booking_services', 'length_minutes')
        && pg_schema_has('booking_staff', 'hours')
        && pg_schema_has('bookings', 'hold_until');
}

/**
 * The values of bookings.status, in the order of the ENUM.
 *
 * @return string[]
 */
function pg_booking_statuses()
{
    return array('held', 'requested', 'confirmed', 'cancelled', 'no_show', 'done');
}

/**
 * Whether a booking may move from one status to another. A hold becomes a
 * request, a confirmed booking or nothing (cancelled); a request is confirmed
 * or cancelled; a confirmed booking ends as done, no-show or cancelled. The
 * last three are final, and nothing goes back to a hold.
 *
 * @param string $from
 * @param string $to
 * @return bool
 */
function pg_booking_can_move($from, $to)
{
    $moves = array(
        'held'      => array('requested', 'confirmed', 'cancelled'),
        'requested' => array('confirmed', 'cancelled'),
        'confirmed' => array('cancelled', 'no_show', 'done'),
    );

    return isset($moves[$from]) && in_array($to, $moves[$from], true);
}

/**
 * A wall-clock time "H:MM" or "HH:MM" as minutes of the day, 0-1440 ("24:00"
 * is the end of the day); null for anything else.
 *
 * @param mixed $value
 * @return int|null
 */
function pg_booking_minutes($value)
{
    if (!is_string($value) || (preg_match('/^(\d{1,2}):(\d{2})$/', trim($value), $match) !== 1)) {
        return null;
    }

    $hour = (int) $match[1];
    $minute = (int) $match[2];

    if (($minute > 59) || ($hour > 24) || (($hour === 24) && ($minute !== 0))) {
        return null;
    }

    return ($hour * 60) + $minute;
}

/**
 * A list of [start, end] wall-clock ranges cleaned: unreadable or empty
 * ranges dropped, the rest sorted, and overlapping or touching ones merged.
 *
 * @param mixed $ranges
 * @return array list of array('HH:MM', 'HH:MM')
 */
function pg_booking_ranges_clean($ranges)
{
    if (!is_array($ranges)) {
        return array();
    }

    $spans = array();

    foreach ($ranges as $range) {

        if (!is_array($range) || (count($range) !== 2)) {
            continue;
        }

        $range = array_values($range);
        $start = pg_booking_minutes($range[0]);
        $end = pg_booking_minutes($range[1]);

        if (($start !== null) && ($end !== null) && ($start < $end)) {
            $spans[] = array($start, $end);
        }

    }

    sort($spans);

    $merged = array();

    foreach ($spans as $span) {

        $last = count($merged) - 1;

        if (($last >= 0) && ($span[0] <= $merged[$last][1])) {
            $merged[$last][1] = max($merged[$last][1], $span[1]);
        } else {
            $merged[] = $span;
        }

    }

    $clean = array();

    foreach ($merged as $span) {
        $clean[] = array(sprintf('%02d:%02d', intdiv($span[0], 60), $span[0] % 60), sprintf('%02d:%02d', intdiv($span[1], 60), $span[1] % 60));
    }

    return $clean;
}

/**
 * A JSON text or an array as decoded data; an empty array for anything else.
 *
 * @param mixed $value
 * @return array
 */
function pg_booking_json($value)
{
    if (is_string($value)) {
        $value = json_decode($value, true);
    }

    return is_array($value) ? $value : array();
}

/**
 * A staff member's weekly hours (booking_staff.hours) cleaned: ISO weekday
 * 1 (Monday) to 7 (Sunday) => ranges as pg_booking_ranges_clean(). A day
 * without a range is left out, which is a day off.
 *
 * @param mixed $hours JSON text or array
 * @return array
 */
function pg_booking_hours_clean($hours)
{
    $clean = array();

    foreach (pg_booking_json($hours) as $day => $ranges) {

        $day = (string) $day;

        if (preg_match('/^[1-7]$/', $day) !== 1) {
            continue;
        }

        $ranges = pg_booking_ranges_clean($ranges);

        if ($ranges) {
            $clean[(int) $day] = $ranges;
        }

    }

    ksort($clean);

    return $clean;
}

/**
 * A staff member's dated exceptions (booking_staff.exceptions) cleaned:
 * 'YYYY-MM-DD' => the hours of that day in place of the weekly ones; an empty
 * list is a day off. Impossible dates are dropped.
 *
 * @param mixed $exceptions JSON text or array
 * @return array
 */
function pg_booking_exceptions_clean($exceptions)
{
    $clean = array();

    foreach (pg_booking_json($exceptions) as $date => $ranges) {

        $date = (string) $date;

        if (!pg_booking_date_valid($date)) {
            continue;
        }

        $clean[$date] = pg_booking_ranges_clean($ranges);

    }

    ksort($clean);

    return $clean;
}

/**
 * Whether a text is a real calendar day 'YYYY-MM-DD'.
 *
 * @param mixed $date
 * @return bool
 */
function pg_booking_date_valid($date)
{
    return is_string($date)
        && (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $match) === 1)
        && checkdate((int) $match[2], (int) $match[3], (int) $match[1]);
}

/**
 * The hours of one staff member on one day: the dated exception when there is
 * one (an empty list is a day off), else none on a holiday, else the weekly
 * hours of the day. Pure.
 *
 * @param array  $staff  array with hours and exceptions (JSON text or arrays)
 * @param string $day    'YYYY-MM-DD'
 * @param array  $policy holidays (list of 'YYYY-MM-DD')
 * @return array list of array('HH:MM', 'HH:MM'), ascending
 */
function pg_booking_day_ranges($staff, $day, $policy)
{
    $exceptions = pg_booking_exceptions_clean(isset($staff['exceptions']) ? $staff['exceptions'] : array());

    if (isset($exceptions[$day])) {
        return $exceptions[$day];
    }

    $holidays = (isset($policy['holidays']) && is_array($policy['holidays'])) ? $policy['holidays'] : array();

    if (in_array($day, $holidays, true)) {
        return array();
    }

    $hours = pg_booking_hours_clean(isset($staff['hours']) ? $staff['hours'] : array());
    $weekday = (int) (new DateTime($day . ' 12:00:00', new DateTimeZone('UTC')))->format('N');

    return isset($hours[$weekday]) ? $hours[$weekday] : array();
}

/**
 * The free slot starts of one day for one service and staff member.
 *
 * Pure: everything it needs comes in. The day's hours are its dated
 * exception when there is one, else the weekly hours of its weekday; a
 * holiday closes the day unless an exception sets hours for it. Each range
 * is walked in real time from its start in steps of step_minutes (the
 * service's length by default); a start is free when the service, a whole day
 * included (pg_booking_end_at()), fits before the range's end (one at
 * midnight goes on into a next day open from midnight), the start is no
 * earlier than now plus the lead time and
 * no later than now plus the horizon, the slot with its buffers meets no
 * busy range, and each need of the service has a resource free then.
 *
 * @param array  $service array with length_minutes, buffer_before,
 *                        buffer_after; needs and needs_busy for a service
 *                        that needs a room or device (pg_booking_service_at())
 * @param array  $staff   array with hours and exceptions (JSON text or arrays)
 * @param string $day     'YYYY-MM-DD' in the site's zone
 * @param array  $busy    list of array(start, end) unix ranges that are taken
 * @param int    $now     unix time
 * @param array  $policy  zone (default: the PHP zone), lead_minutes (0),
 *                        horizon_days (0: none), step_minutes, holidays (list
 *                        of 'YYYY-MM-DD'), starts (unix starts asked for
 *                        beside the steps: a booking's own time)
 * @return int[] unix start times, ascending
 */
function pg_booking_slots($service, $staff, $day, $busy, $now, $policy)
{
    $length = isset($service['length_minutes']) ? (int) $service['length_minutes'] : 0;

    if (($length <= 0) || !pg_booking_date_valid($day)) {
        return array();
    }

    $step = !empty($policy['step_minutes']) ? (int) $policy['step_minutes'] : $length;
    $step = max(5, $step);

    try {
        $zone = new DateTimeZone(!empty($policy['zone']) ? (string) $policy['zone'] : date_default_timezone_get());
    } catch (Exception $exception) {
        return array();
    }

    $ranges = pg_booking_day_ranges($staff, $day, $policy);
    $day_end = pg_booking_wall_time($day, '24:00', $zone);

    $now = (int) $now;
    $earliest = $now + (isset($policy['lead_minutes']) ? max(0, (int) $policy['lead_minutes']) * 60 : 0);
    $latest = !empty($policy['horizon_days']) ? (new DateTime('@' . $now))->setTimezone($zone)->modify('+' . (int) $policy['horizon_days'] . ' days')->getTimestamp() : null;
    $slots = array();

    foreach ($ranges as $range) {

        $from = pg_booking_wall_time($day, $range[0], $zone);
        $until = pg_booking_wall_time($day, $range[1], $zone);

        // Hours past midnight are two ranges, one to the end of this day and
        // one from the start of the next: a service may run from the first
        // into the second. A start after midnight is the next day's own.
        // A whole-day service (24 hours) stays inside its day: started later it
        // would take two.
        if (($range[1] === '24:00') && ($length < 1440)) {
            $next = (new DateTime($day . ' 12:00:00', $zone))->modify('+1 day')->format('Y-m-d');
            $next_ranges = pg_booking_day_ranges($staff, $next, $policy);

            if ($next_ranges && ($next_ranges[0][0] === '00:00')) {
                $until = pg_booking_wall_time($next, $next_ranges[0][1], $zone);
            }
        }

        $candidates = array();

        for ($start = $from; ($start < $day_end) && (pg_booking_end_at($start, $length, $zone) <= $until); $start += $step * 60) {
            $candidates[] = $start;
        }

        foreach ((isset($policy['starts']) && is_array($policy['starts'])) ? $policy['starts'] : array() as $start) {
            $start = (int) $start;

            if (($start >= $from) && ($start < $day_end) && (pg_booking_end_at($start, $length, $zone) <= $until) && !in_array($start, $candidates, true)) {
                $candidates[] = $start;
            }
        }

        foreach ($candidates as $start) {

            if (($start < $earliest) || (($latest !== null) && ($start > $latest))) {
                continue;
            }

            $free = !pg_booking_overlaps($start, $service, $busy, $zone);

            if ($free && !empty($service['needs'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
                $free = pg_booking_needs_met($service['needs'], $service['needs_busy'], $start, $service, $zone);
            }

            if ($free) {
                $slots[] = $start;
            }

        }

    }

    sort($slots);

    return $slots;
}

/**
 * The unix time of a wall-clock "HH:MM" on a day in a zone; "24:00" is the
 * next day's midnight. A time the spring change skips moves forward, as
 * DateTime does.
 *
 * "24:00" is read from the next day's date: where the change skips midnight
 * this day starts at 01:00, and a day added to that would end an hour late.
 *
 * @param string       $day  'YYYY-MM-DD'
 * @param string       $time 'HH:MM'
 * @param DateTimeZone $zone
 * @return int
 */
function pg_booking_wall_time($day, $time, $zone)
{
    if ($time === '24:00') {
        $next = (new DateTime($day . ' 12:00:00', $zone))->modify('+1 day')->format('Y-m-d');
        $moment = new DateTime($next . ' 00:00:00', $zone);
    } else {
        $moment = new DateTime($day . ' ' . $time . ':00', $zone);
    }

    return $moment->getTimestamp();
}

/**
 * When a booking that starts at $start ends. A service of 24 hours is a whole
 * day: it ends where the next day starts, 23 or 25 hours on when the clocks
 * change that day. Any other length is that many minutes. Pure.
 *
 * @param int               $start          unix start
 * @param int               $length_minutes booking_services.length_minutes
 * @param DateTimeZone|null $zone           the zone of the hours; null: the PHP zone
 * @return int unix end
 */
function pg_booking_end_at($start, $length_minutes, $zone = null)
{
    $start = (int) $start;
    $length_minutes = (int) $length_minutes;

    if ($length_minutes !== 1440) {
        return $start + ($length_minutes * 60);
    }

    $moment = new DateTime('@' . $start);
    $moment->setTimezone($zone ? $zone : new DateTimeZone(date_default_timezone_get()));
    $day = $moment->format('Y-m-d');

    // From the day's first minute, which is not 00:00 where the change skips
    // midnight, to the next day's.
    if (pg_booking_wall_time($day, '00:00', $moment->getTimezone()) === $start) {
        return pg_booking_wall_time($day, '24:00', $moment->getTimezone());
    }

    return $moment->modify('+1 day')->getTimestamp();
}

/**
 * The zone's name for a moment whose clock time comes twice: on the night the
 * clocks go back, 2:00 AM is there in summer time and once more in winter
 * time, and the time alone does not say which. The short name (CEST, EST), or
 * the offset where the zone has none (+11). Pure.
 *
 * @param int    $moment unix
 * @param string $zone   a time zone name; the PHP zone when not valid
 * @return string '' for a moment whose clock time comes once
 */
function pg_booking_repeated_zone($moment, $zone)
{
    try {
        $tz = new DateTimeZone((string) $zone);
    } catch (\Exception $exception) {
        $tz = new DateTimeZone(date_default_timezone_get());
    }

    $moment = (int) $moment;
    $here = (new DateTime('@' . $moment))->setTimezone($tz);
    $offset = $here->getOffset();

    // The same clock time under the offset of the day before or after is
    // another moment only when that offset really holds there.
    foreach (array($moment - 86400, $moment + 86400) as $near) {
        $other = (new DateTime('@' . $near))->setTimezone($tz)->getOffset();

        if (($other !== $offset)
            && ((new DateTime('@' . ($moment + $offset - $other)))->setTimezone($tz)->getOffset() === $other)) {
            return $here->format('T');
        }
    }

    return '';
}

/**
 * What a range's two times name of their zone, each with its leading space:
 * nothing when neither lies in a repeated hour (pg_booking_repeated_zone()),
 * one name at the end when both ends have the same, else a name on each
 * (2:00 AM CEST – 2:00 AM CET). Pure.
 *
 * @param int    $start unix
 * @param int    $end   unix
 * @param string $zone  a time zone name; the PHP zone when not valid
 * @return string[] after the start, after the end
 */
function pg_booking_range_zones($start, $end, $zone)
{
    if ((pg_booking_repeated_zone($start, $zone) === '') && (pg_booking_repeated_zone($end, $zone) === '')) {
        return array('', '');
    }

    try {
        $tz = new DateTimeZone((string) $zone);
    } catch (\Exception $exception) {
        $tz = new DateTimeZone(date_default_timezone_get());
    }

    $from = (new DateTime('@' . (int) $start))->setTimezone($tz)->format('T');
    $to = (new DateTime('@' . (int) $end))->setTimezone($tz)->format('T');

    return array(($from === $to) ? '' : ' ' . $from, ' ' . $to);
}

/**
 * Whether a slot, widened by the buffers, meets a busy range. Ranges are
 * half-open: one that ends where the buffer starts is free.
 *
 * A booked range may carry its own service's buffers as a third and fourth
 * element (seconds before and after it). Buffers do not add up: between two
 * bookings the gap is the larger of the earlier one's buffer after and the
 * later one's buffer before, whichever was booked first. A range without
 * them (a Workspace event, a holiday) keeps only the new service's buffers.
 * A fifth and sixth element say that its start and its end keep none at all:
 * a closed day beside one opened with special hours (pg_booking_ws_ranges()).
 *
 * @param int   $start   unix start of the slot
 * @param array $service array with length_minutes, buffer_before, buffer_after
 * @param array $busy    list of array(start, end[, before, after[, free start, free end]])
 * @param DateTimeZone|null $zone the zone of the hours; null: the PHP zone
 * @return bool
 */
function pg_booking_overlaps($start, $service, $busy, $zone = null)
{
    $start = (int) $start;
    $end = pg_booking_end_at($start, $service['length_minutes'], $zone);
    $before = isset($service['buffer_before']) ? (int) $service['buffer_before'] * 60 : 0;
    $after = isset($service['buffer_after']) ? (int) $service['buffer_after'] * 60 : 0;

    foreach ((array) $busy as $range) {

        if (is_array($range) && (count($range) >= 2)) {

            $range = array_values($range);
            $range_before = isset($range[2]) ? max(0, (int) $range[2]) : 0;
            $range_after = isset($range[3]) ? max(0, (int) $range[3]) : 0;

            // The slot's start keeps the larger of its buffer before and the
            // range's buffer after from the range's end, and the other way round.
            $gap_before = empty($range[5]) ? max($before, $range_after) : 0;
            $gap_after = empty($range[4]) ? max($after, $range_before) : 0;

            if ((($start - $gap_before) < (int) $range[1]) && (($end + $gap_after) > (int) $range[0])) {
                return true;
            }

        }

    }

    return false;
}

/**
 * The busy ranges of one staff member's Workspace events: the one rule of
 * the site's booking pages and New booking. Pure.
 *
 * An all-day event is stored up to 23:59:59 of its last day and takes that
 * whole second too. A holiday read from a calendar and left out (skipped) is
 * a working day and takes none. A holiday is open on a day the staff member
 * has special hours for: it is cut at that day's midnights, and the days
 * beside it keep no buffer from it. Everything else takes its whole time.
 *
 * @param array        $events     ws_events rows with kind, starts_at,
 *                                 ends_at, all_day, skipped
 * @param mixed        $exceptions booking_staff.exceptions, JSON text or array
 * @param DateTimeZone $zone       the zone of the hours
 * @return array list of array(start, end[, 0, 0, free start, free end])
 */
function pg_booking_ws_ranges($events, $exceptions, $zone)
{
    $opened = array();

    foreach (array_keys(array_filter(pg_booking_exceptions_clean($exceptions))) as $day) {
        $opened[] = array(pg_booking_wall_time($day, '00:00', $zone), pg_booking_wall_time($day, '24:00', $zone));
    }

    $busy = array();

    foreach ((array) $events as $event) {
        if (!empty($event['skipped'])) {
            continue;
        }

        $pieces = array(array((int) $event['starts_at'], (int) $event['ends_at'] + (!empty($event['all_day']) ? 1 : 0), 0, 0, false, false));

        foreach ((isset($event['kind']) && ($event['kind'] === 'holiday')) ? $opened : array() as $day) {
            $left = array();

            foreach ($pieces as $piece) {
                if (($day[0] > $piece[1]) || ($day[1] < $piece[0])) {
                    $left[] = $piece;
                    continue;
                }

                // What stands before the opened day, and what comes after it.
                if ($piece[0] < $day[0]) {
                    $left[] = array($piece[0], $day[0], 0, 0, $piece[4], true);
                }

                if ($piece[1] > $day[1]) {
                    $left[] = array($day[1], $piece[1], 0, 0, true, $piece[5]);
                }
            }

            $pieces = $left;
        }

        foreach ($pieces as $piece) {
            $busy[] = ($piece[4] || $piece[5]) ? $piece : array($piece[0], $piece[1]);
        }
    }

    return $busy;
}

/**
 * The busy ranges of booking rows: a cancelled booking, a no-show and a hold
 * past its hold_until take no time. A row read with its service's buffer_before and
 * buffer_after (minutes) carries them in seconds as the range's third and
 * fourth element (pg_booking_overlaps()).
 *
 * @param array $rows rows with start_at, end_at, status, hold_until, slot_at and
 *                    optionally buffer_before, buffer_after
 * @param int   $now
 * @return array list of array(start, end[, before, after])
 */
function pg_booking_busy_from_rows($rows, $now)
{
    $busy = array();

    foreach ((array) $rows as $row) {

        if (pg_booking_slot_holder($row, $now) === 'taken') {
            $range = array((int) $row['start_at'], (int) $row['end_at']);

            if (array_key_exists('buffer_before', $row) || array_key_exists('buffer_after', $row)) {
                $range[] = isset($row['buffer_before']) ? (int) $row['buffer_before'] * 60 : 0;
                $range[] = isset($row['buffer_after']) ? (int) $row['buffer_after'] * 60 : 0;
            }

            $busy[] = $range;
        }

    }

    return $busy;
}

/**
 * Whether a booking marked done gave its remaining time back (pure): it has no
 * slot any more (slot_at NULL), while its times stay as they were booked. A
 * row read without slot_at gave nothing back.
 *
 * @param array $row with status and slot_at
 * @return bool
 */
function pg_booking_time_freed($row)
{
    return ((string) ($row['status'] ?? '') === 'done') && array_key_exists('slot_at', $row) && ($row['slot_at'] === null);
}

/**
 * Whether a booking that moves to a status now has time left to give back
 * (pure): one marked done before its end.
 *
 * @param array  $booking with status and end_at
 * @param string $to      the status it moves to
 * @param int    $now
 * @return bool
 */
function pg_booking_rest_can_be_freed($booking, $to, $now)
{
    return ((string) $to === 'done') && ((string) $booking['status'] !== 'done') && ((int) $now < (int) $booking['end_at']);
}

/**
 * What the row that sits on a slot means for it: 'free' without a row,
 * 'expired' for a hold past hold_until (the slot may be taken again once the
 * row is gone), 'cancelled' for a cancelled booking, 'missed' for a customer
 * who did not come, whose time is free for somebody else, 'freed' for a
 * booking done before its end whose remaining time was given back, else
 * 'taken'.
 *
 * @param array|null $row with status, hold_until and slot_at
 * @param int        $now
 * @return string
 */
function pg_booking_slot_holder($row, $now)
{
    if (!is_array($row)) {
        return 'free';
    }

    $status = isset($row['status']) ? (string) $row['status'] : '';

    if ($status === 'cancelled') {
        return 'cancelled';
    }

    if ($status === 'no_show') {
        return 'missed';
    }

    if (pg_booking_time_freed($row)) {
        return 'freed';
    }

    if (($status === 'held') && ((int) $row['hold_until'] < (int) $now)) {
        return 'expired';
    }

    return 'taken';
}

/**
 * The answer of an INSERT into bookings: 'ok', 'taken' when the unique key
 * (staff_id, lane, slot_at) refused it, else 'error'.
 *
 * @param mixed $result what db_q() returned
 * @param int   $errno  mysqli_errno() after it
 * @return string
 */
function pg_booking_insert_answer($result, $errno)
{
    if ($result) {
        return 'ok';
    }

    return ((int) $errno === 1062) ? 'taken' : 'error';
}

/**
 * The secret a booking's link starts from (pure): an HMAC of the booking and
 * its customer under the site's key. Its sha256 is bookings.manage_token; it
 * is never sent. Drawn twice for the same customer it is the same, so
 * a reset of the key that runs twice stops no link.
 *
 * @param array  $row id, created_at, name, email, phone
 * @param string $key the site's ENCRYPTION_KEY
 * @return string 64 hex characters, '' without a booking or a key
 */
function pg_booking_manage_origin($row, $key)
{
    $id = (int) ($row['id'] ?? 0);
    $key = (string) $key;

    if (($id <= 0) || ($key === '')) {
        return '';
    }

    return hash_hmac('sha256', implode("\n", array('booking-link', $id, (int) ($row['created_at'] ?? 0),
        (string) ($row['name'] ?? ''), (string) ($row['email'] ?? ''), (string) ($row['phone'] ?? ''))), $key);
}

/**
 * What bookings.manage_token holds for a booking's customer (pure).
 *
 * @param array  $row as in pg_booking_manage_origin()
 * @param string $key
 * @return string sha256, '' without a booking or a key
 */
function pg_booking_manage_stored($row, $key)
{
    $origin = pg_booking_manage_origin($row, $key);

    return ($origin !== '') ? hash('sha256', $origin) : '';
}

/**
 * The raw token of a booking's manage link (pure): an HMAC of the booking and
 * its stored hash under the site's key, drawn again whenever a message needs
 * the link. Its times and its staff member are no part of it, so a move
 * leaves every link sent before working. It changes when the stored hash
 * does: the booking went to another customer, or the key was reset.
 *
 * @param int    $booking_id
 * @param string $stored bookings.manage_token
 * @param string $key    the site's ENCRYPTION_KEY
 * @return string 64 hex characters, '' without a booking, a stored hash or a key
 */
function pg_booking_manage_token($booking_id, $stored, $key)
{
    $booking_id = (int) $booking_id;
    $stored = (string) $stored;
    $key = (string) $key;

    if (($booking_id <= 0) || (strlen($stored) !== 64) || ($key === '')) {
        return '';
    }

    return hash_hmac('sha256', 'booking-manage:' . $booking_id . ':' . $stored, $key);
}

/**
 * Whether a manage link's token is the booking's and the booking has not
 * ended yet (pure). The links of older mails carry the token whose sha256 is
 * the stored hash; they open the booking as well.
 *
 * @param string $token from the link
 * @param array  $row   id, manage_token, end_at
 * @param string $key   the site's ENCRYPTION_KEY
 * @param int    $now
 * @return bool
 */
function pg_booking_manage_token_valid($token, $row, $key, $now)
{
    $token = (string) $token;
    $stored = (string) ($row['manage_token'] ?? '');

    if ((preg_match('/^[0-9a-f]{64}$/D', $token) !== 1) || (strlen($stored) !== 64)) {
        return false;
    }

    $drawn = pg_booking_manage_token((int) ($row['id'] ?? 0), $stored, $key);
    $own = (($drawn !== '') && hash_equals($drawn, $token)) || hash_equals($stored, hash('sha256', $token));

    return $own && ((int) $now <= (int) ($row['end_at'] ?? 0));
}

/**
 * Whether a manage link's token is the booking's own and the booking has
 * ended since: the link opens nothing any more, but its holder is told why.
 *
 * @param string $token from the link
 * @param array  $row   id, manage_token, end_at
 * @param string $key   the site's ENCRYPTION_KEY
 * @param int    $now
 * @return bool
 */
function pg_booking_manage_token_ended($token, $row, $key, $now)
{
    $end = (int) ($row['end_at'] ?? 0);

    return ((int) $now > $end) && pg_booking_manage_token_valid($token, $row, $key, $end);
}

/**
 * Gives a stored booking its link: the hash of its customer is written, once
 * the row holds who that is.
 *
 * @param int $id
 * @return string the raw token, '' without a key or when the write failed
 */
function pg_booking_manage_give($id)
{
    $row = db_item("SELECT id, created_at, name, email, phone FROM bookings WHERE id = '" . (int) $id . "' LIMIT 1");
    $key = pg_booking_key();
    $stored = is_array($row) ? pg_booking_manage_stored($row, $key) : '';

    if (($stored === '') || !db_q("UPDATE bookings SET manage_token = ? WHERE id = ?", array($stored, (int) $id))) {
        return '';
    }

    return pg_booking_manage_token((int) $id, $stored, $key);
}

/**
 * Whether a change of a booking's details hands it to another customer
 * (pure), so the link sent to the one before must open nothing any more. The
 * same person with a corrected name, a new address or a new number is no
 * other customer: the address the link went to is kept, or the name is theirs
 * (pg_booking_names_differ()). Where no name tells, a kept number does.
 *
 * @param array $before name, email, phone
 * @param array $after  name, email, phone
 * @return bool
 */
function pg_booking_customer_replaced($before, $after)
{
    $email = function ($row) {
        return mb_strtolower(pg_email_one_spelling(trim((string) ($row['email'] ?? ''))), 'UTF-8');
    };
    $kept_phone = (pg_phone_search_national($before['phone'] ?? '') !== '')
        && (pg_phone_search_national($before['phone'] ?? '') === pg_phone_search_national($after['phone'] ?? ''));

    if (($email($before) !== '') && ($email($before) === $email($after))) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

    if (pg_person_name_words($before['name'] ?? '') && pg_person_name_words($after['name'] ?? '')) {
        // A number is a household's as well: it says the customer is the same
        // only where the link could have gone to no address.
        return pg_booking_names_differ($before['name'], $after['name']) && (($email($before) !== '') || !$kept_phone);
    }

    // Nobody was reached before: there is no link to stop.
    return !$kept_phone && (($email($before) !== '') || (trim((string) ($before['phone'] ?? '')) !== ''));
}

/**
 * The site's key for the manage token, '' when none is set.
 *
 * @return string
 */
function pg_booking_key()
{
    return pg_encryption_key_own();
}

/**
 * The name of the lock a staff member's bookings are written under. GET_LOCK
 * names belong to the whole database server, so the name carries the
 * database.
 *
 * @param int $staff_id
 * @return string
 */
function pg_booking_lock_name($staff_id)
{
    $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");

    return 'pg_booking_' . md5((string) $database) . '_' . (int) $staff_id;
}

/**
 * Whether no staff member takes a service: it has weekly hours of its own.
 * A row read without own_hours, or before the upgrade, is a staff member's.
 *
 * @param array $service booking_services row
 * @return bool
 */
function pg_booking_unstaffed($service)
{
    return trim((string) ($service['own_hours'] ?? '')) !== '';
}

/**
 * Who takes a service: the staff rows that do, in the order given, or for a
 * service no staff member takes one stand-in row with id 0, no name and the
 * service's own hours, which the slot engine reads as any other. A service
 * no staff member takes and that needs no room or device is offered by nobody.
 *
 * @param array $service    booking_services row with own_hours
 * @param array $staff_rows rows with id, service_ids, enabled
 * @return array
 */
function pg_booking_service_staff($service, $staff_rows)
{
    pg_widget_load('booking');

    if (!pg_booking_unstaffed($service)) {
        return pg_booking_staff_for($staff_rows, $service['id']);
    }

    if ((int) ($service['needs_resources'] ?? 1) === 0) {
        return array();
    }

    return array(array(
        'id'          => 0,
        'user_id'     => 0,
        'name'        => '',
        'service_ids' => array((int) $service['id']),
        'hours'       => $service['own_hours'],
        'exceptions'  => '',
        'enabled'     => 1,
    ));
}

/**
 * Takes the lock a staff member's bookings are written under. A booking of no
 * staff member has none: its rooms' and devices' locks stand in, and one lock
 * for all of them would make every desk wait for every other.
 *
 * @param int $staff_id 0 for no staff member
 * @return bool false when the lock did not come in ten seconds
 */
function pg_booking_staff_lock($staff_id)
{
    return ((int) $staff_id <= 0) || ((int) db_value("SELECT GET_LOCK('" . e(pg_booking_lock_name($staff_id)) . "', 10)") === 1);
}

/**
 * Gives back what pg_booking_staff_lock() took.
 *
 * @param int $staff_id
 */
function pg_booking_staff_unlock($staff_id)
{
    if ((int) $staff_id > 0) {
        db_value("SELECT RELEASE_LOCK('" . e(pg_booking_lock_name($staff_id)) . "')");
    }
}

/**
 * Whether a booking of a service takes rooms or devices. The service's row
 * says it (pg_booking_service_needs_sql()); one read without that column is
 * looked up by what is loaded here.
 *
 * @param array $service
 * @return bool
 */
function pg_booking_takes_resources($service)
{
    if (isset($service['needs_resources']) && ((int) $service['needs_resources'] === 0)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');

    return pg_booking_resources_ready();
}

/**
 * A service as pg_booking_slots() needs it for the days between two times:
 * with its rooms' and devices' busy times where it needs any.
 *
 * @param array $service booking_services row
 * @param int   $from
 * @param int   $until
 * @param int   $now
 * @param int   $except  a booking whose own resources are not busy: the one
 *                       being moved
 * @return array
 */
function pg_booking_service_at($service, $from, $until, $now, $except = 0)
{
    return pg_booking_takes_resources($service) ? pg_booking_service_with_needs($service, $from, $until, $now, $except) : $service;
}

/**
 * The customer columns of a booking from the caller's data, cut to their
 * column widths.
 *
 * @param array $booking
 * @return array
 */
function pg_booking_customer($booking)
{
    $text = function ($name, $width) use ($booking) {
        $value = isset($booking[$name]) ? trim((string) $booking[$name]) : '';
        return function_exists('mb_substr') ? mb_substr($value, 0, $width, 'UTF-8') : substr($value, 0, $width);
    };

    return array(
        'user_id' => isset($booking['user_id']) ? max(0, (int) $booking['user_id']) : 0,
        'name'    => $text('name', 100),
        'email'   => pg_email_one_spelling($text('email', 191)),
        'phone'   => $text('phone', 40),
        'notes'   => isset($booking['notes']) ? (string) $booking['notes'] : '',
    );
}

/**
 * Frees a start from a hold that ran out, under the staff member's lock, or
 * the lane's where no staff member takes the booking. A
 * hold with a deposit order is cancelled, not removed: a payment that still
 * arrives for the order finds its booking (pg_booking_deposit_mark_paid()).
 * The cancelled hold keeps its hold_until, which tells it from a booking
 * cancelled by staff or the customer (pg_booking_deposit_lapsed()).
 *
 * @param int $staff_id
 * @param int $start
 * @param int $now
 * @param int $lane   the booking's lane, for staff_id 0
 * @param int $except the booking being written, for staff_id 0
 */
function pg_booking_clear_expired_hold($staff_id, $start, $now, $lane = 0, $except = 0)
{
    $lane = ((int) $staff_id > 0) ? '' : ' AND lane = ' . (int) $lane . ' AND id <> ' . (int) $except;

    if (function_exists('pg_booking_deposit_ready') && pg_booking_deposit_ready()) {
        db_q("UPDATE bookings SET status = 'cancelled', slot_at = NULL, updated_at = ? WHERE staff_id = ? AND start_at = ? AND status = 'held' AND hold_until < ? AND order_id > 0" . $lane,
            array((int) $now, (int) $staff_id, (int) $start, (int) $now));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
    db_q(pg_booking_delete_sql("staff_id = ? AND start_at = ? AND status = 'held' AND hold_until < ?" . $lane), array((int) $staff_id, (int) $start, (int) $now));
}

/**
 * A staff member's live bookings near a slot, each with its service's
 * buffers: those whose time, widened by the larger buffer of either side,
 * meets the slot. The row being moved is left out.
 *
 * @param int   $staff_id
 * @param int   $start    unix start of the slot
 * @param int   $end      unix end of the slot
 * @param array $service  the new slot's service, with buffer_before, buffer_after
 * @param int   $except   a booking id to leave out (0: none)
 * @return array rows with start_at, end_at, status, hold_until, slot_at, buffer_before, buffer_after
 */
function pg_booking_rows_near($staff_id, $start, $end, $service, $except)
{
    $before = isset($service['buffer_before']) ? (int) $service['buffer_before'] * 60 : 0;
    $after = isset($service['buffer_after']) ? (int) $service['buffer_after'] * 60 : 0;

    return (array) db_items(
        "SELECT bookings.start_at, bookings.end_at, bookings.status, bookings.hold_until, bookings.slot_at,
            COALESCE(booking_services.buffer_before, 0) AS buffer_before,
            COALESCE(booking_services.buffer_after, 0) AS buffer_after
        FROM bookings
        LEFT JOIN booking_services ON booking_services.id = bookings.service_id
        WHERE
            bookings.staff_id = '" . (int) $staff_id . "'
            " . (((int) $except > 0) ? "AND bookings.id <> '" . (int) $except . "'" : '') . "
            AND bookings.start_at < '" . (int) $end . "' + GREATEST(" . $after . ", COALESCE(booking_services.buffer_before, 0) * 60)
            AND bookings.end_at + GREATEST(" . $before . ", COALESCE(booking_services.buffer_after, 0) * 60) > '" . (int) $start . "'
            AND bookings.status <> 'cancelled'");
}

/**
 * Writes one booking row under the staff member's lock: an expired hold on
 * the same start is removed first, a live booking that overlaps the slot with
 * the service's buffers refuses it, and the INSERT itself is refused by the
 * unique key (staff_id, lane, slot_at) when another live row sits on the
 * start. A service that needs a room or device takes one of each need in the
 * same lock, and is refused as the slot is when one has none free. One that no
 * staff member takes has staff_id 0 and is written under its rooms' and
 * devices' locks alone.
 *
 * @param array  $booking service (array, as in pg_booking_slots()), service_id,
 *                        staff_id, start_at and the customer columns
 * @param string $status  'held', 'requested' or 'confirmed'
 * @param int    $hold_until
 * @param string $source  bookings.source
 * @param int    $now
 * @return array answer 'ok' / 'taken' / 'invalid' / 'error', id
 */
function pg_booking_insert($booking, $status, $hold_until, $source, $now)
{
    $service = isset($booking['service']) && is_array($booking['service']) ? $booking['service'] : array();
    $staff_id = isset($booking['staff_id']) ? (int) $booking['staff_id'] : 0;
    $start = isset($booking['start_at']) ? (int) $booking['start_at'] : 0;
    $length = isset($service['length_minutes']) ? (int) $service['length_minutes'] : 0;

    $unstaffed = pg_booking_unstaffed($service);

    if (($unstaffed ? ($staff_id !== 0) : ($staff_id <= 0)) || ($start <= 0) || ($length <= 0) || empty($booking['service_id'])) {
        return array('answer' => 'invalid', 'id' => 0);
    }

    $end = pg_booking_end_at($start, $length);

    if (!pg_booking_staff_lock($staff_id)) {
        return array('answer' => 'error', 'id' => 0);
    }

    if (!$unstaffed) {

        pg_booking_clear_expired_hold($staff_id, $start, $now);

        if (pg_booking_overlaps($start, $service, pg_booking_busy_from_rows(pg_booking_rows_near($staff_id, $start, $end, $service, 0), $now))) {
            pg_booking_staff_unlock($staff_id);
            return array('answer' => 'taken', 'id' => 0);
        }

    }

    $claim = pg_booking_takes_resources($service) ? pg_booking_resource_claim($booking['service_id'], $service, $start, 0, $now) : null;

    // Without a staff member and without a room or device nothing would say
    // that the time is taken.
    if ($unstaffed && (($claim === null) || (($claim['answer'] === 'ok') && !$claim['take']))) {
        return array('answer' => 'invalid', 'id' => 0);
    }

    if (($claim !== null) && ($claim['answer'] !== 'ok')) {
        pg_booking_staff_unlock($staff_id);
        return array('answer' => $claim['answer'], 'id' => 0);
    }

    $lane = 0;

    if ($unstaffed) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');
        $lane = pg_booking_resource_lane($claim, 0);
    }

    $customer = pg_booking_customer($booking);

    $result = db_q(
        "INSERT INTO bookings
            (service_id, staff_id, user_id, name, email, phone, start_at, end_at, slot_at, status, source, manage_token, hold_until, notes, created_at, updated_at" . ($unstaffed ? ', lane' : '') . ")
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', ?, ?, ?, ?" . ($unstaffed ? ', ' . $lane : '') . ")",
        array((int) $booking['service_id'], $staff_id, $customer['user_id'], $customer['name'], $customer['email'], $customer['phone'],
            $start, $end, $start, (string) $status, substr((string) $source, 0, 20), (int) $hold_until, $customer['notes'], (int) $now, (int) $now));

    $answer = pg_booking_insert_answer($result, mysqli_errno(db::$con));
    $id = ($answer === 'ok') ? (int) mysqli_insert_id(db::$con) : 0;

    if (($claim !== null) && !pg_booking_resource_settle($claim, $answer === 'ok', $id)) {
        $answer = 'error';
        $id = 0;
    }

    pg_booking_staff_unlock($staff_id);

    return array('answer' => $answer, 'id' => $id);
}

/**
 * Holds a slot while the visitor fills the form: a 'held' row that lives
 * until now plus the hold minutes. 'taken' when another row has the slot.
 *
 * @param array $booking      as in pg_booking_insert()
 * @param int   $hold_minutes
 * @param int   $now
 * @param string $source
 * @return array answer, id
 */
function pg_booking_hold($booking, $hold_minutes, $now, $source = 'site')
{
    return pg_booking_insert($booking, 'held', (int) $now + (max(1, (int) $hold_minutes) * 60), $source, $now);
}

/**
 * Confirms a booking. With an id it turns that hold into a request or a
 * confirmed booking while the hold lives ('expired' once it has run out or
 * is gone, 'taken' when a room or device it needs is somebody else's);
 * without an id it books the slot at once (a staff-made booking)
 * through the same INSERT, 'taken' when another row has it. The manage
 * token's hash is stored and the raw token returned for the link.
 *
 * @param array  $booking as in pg_booking_insert(), id for a hold
 * @param string $status  'requested' or 'confirmed'
 * @param int    $now
 * @param string $source
 * @return array answer 'ok' / 'taken' / 'expired' / 'invalid' / 'error', id, token
 */
function pg_booking_confirm($booking, $status, $now, $source = 'site')
{
    if (!in_array($status, array('requested', 'confirmed'), true)) {
        return array('answer' => 'invalid', 'id' => 0, 'token' => '');
    }

    $id = isset($booking['id']) ? (int) $booking['id'] : 0;
    $customer = pg_booking_customer($booking);

    if ($id > 0) {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

        $answer = pg_booking_row_write($id, function ($and, $lane = '') use ($status, $customer, $now, $id) {
            $result = db_q(
                "UPDATE bookings
                SET status = ?, hold_until = 0, user_id = ?, name = ?, email = ?, phone = ?, notes = ?, updated_at = ?" . $lane . "
                WHERE id = ? AND status = 'held' AND hold_until >= ?" . $and,
                array($status, $customer['user_id'], $customer['name'], $customer['email'], $customer['phone'], $customer['notes'], (int) $now, $id, (int) $now));

            return $result ? ((mysqli_affected_rows(db::$con) === 1) ? 'ok' : 'changed') : 'error';
        }, function ($write) use ($id, $now) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');
            return pg_booking_resource_own_write($id, $now, true, $write);
        });

        if ($answer !== 'ok') {
            return array('answer' => ($answer === 'changed') ? 'expired' : $answer, 'id' => 0, 'token' => '');
        }

    } else {

        $written = pg_booking_insert($booking, $status, 0, $source, $now);

        if ($written['answer'] !== 'ok') {
            return $written + array('token' => '');
        }

        $id = $written['id'];

    }

    $token = pg_booking_manage_give($id);

    // booking.created (and booking.confirmed with its mail and text when it
    // is confirmed at once), after the row is complete.
    if (function_exists('pg_booking_created')) {
        pg_booking_created($id, $status, $source);
    }

    // A signed-in person's own booking on the site makes its contact a lead
    // (first and last touch of the visitor journey).
    if (function_exists('pg_lead_became_booking') && in_array($source, pg_lead_touch_booking_sources(), true)) {
        pg_lead_became_booking($customer['user_id'], $id);
    }

    return array('answer' => 'ok', 'id' => $id, 'token' => $token);
}

/**
 * The bookings with the phone number typed, however either is written
 * (pg_phone_search_or_sql()), for ws_record_search_where(). A text that is
 * no phone number finds none here. Pure.
 *
 * @param mixed $query as typed
 * @return string parenthesised SQL condition on bookings
 */
function pg_booking_phone_search_sql($query)
{
    return '(0 = 1' . pg_phone_search_or_sql(array('bookings.phone'), $query) . ')';
}
