<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A timestamp column read in the site's own time by MySQL, daylight saving
 * time included.
 *
 * pg_site_session_zone_set() gives the MySQL session the site's offset at
 * the moment of the request, not a named zone: many hosts have no MySQL time
 * zone tables. Where the server refuses that offset the session has the
 * nearest one it takes (pg_site_session_offset()). FROM_UNIXTIME() therefore reads every timestamp
 * with today's offset, and in a zone with daylight saving time a timestamp
 * from the other season comes out an hour off: a visit at 00:20 summer time
 * on 1 October falls on 30 September under a winter session. PHP's own
 * dates (mktime(), date(), get_absolute_time()) follow the zone's rules, so
 * a report that picks its window in PHP and groups its days in SQL would
 * disagree with itself.
 *
 * pg_site_time_sql() adds to the column, for the window a report reads, the
 * difference between the zone's offset at that moment and the session's, so
 * FROM_UNIXTIME() gives the site's wall-clock time. A zone without a change
 * in the window, in the session's own season, keeps the plain
 * FROM_UNIXTIME(column).
 *
 * pg_site_datetime_sql() is the same for a column read without a window (a
 * record's own date), pg_site_day_number_sql() for a count by day, and
 * pg_site_unixtime_sql() the way back, a DATETIME column as a timestamp.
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
 * The nearest offset to $offset that every supported server takes: MariaDB,
 * and MySQL before 8.0.19, refuse one outside -12:59 to +13:00. Pure.
 *
 * @param int $offset seconds east of UTC
 * @return int
 */
function pg_site_session_offset_nearest($offset)
{
    return max(-46740, min(46800, (int) $offset));
}

/**
 * An offset as SET time_zone reads it, '+05:45'. Pure.
 *
 * @param int $offset seconds east of UTC
 * @return string
 */
function pg_site_session_offset_text($offset)
{
    $minutes = intdiv(abs((int) $offset), 60);

    return sprintf('%s%02d:%02d', ($offset < 0) ? '-' : '+', intdiv($minutes, 60), $minutes % 60);
}

/**
 * Give the MySQL session the offset PHP's default zone has now. The server
 * is asked rather than its version read: one that takes the offset gets this
 * one statement, and only one that refuses an offset past the common range
 * (Pacific/Kiritimati, Pacific/Chatham in its summer time) gets the nearest
 * one after it. A refusal never ends the request.
 *
 * @param callable|null $send runs a statement, false when refused; the
 *                            request's connection when null
 * @param int|null      $now  time() when null
 * @return bool whether the session has an offset of ours
 */
function pg_site_session_zone_set($send = null, $now = null)
{
    if ($send === null) {
        $send = function ($statement) {
            if (!class_exists('db', false) || !isset(db::$con) || !db::$con) {
                return false;
            }

            try {
                return @mysqli_query(db::$con, $statement);
            } catch (Throwable $exception) {
                return false;
            }
        };
    }

    $offset = (int) date('Z', ($now === null) ? time() : (int) $now);
    $taken = &pg_site_session_offset_taken();
    $taken = null;

    foreach (array_unique(array($offset, pg_site_session_offset_nearest($offset))) as $try) {
        if (call_user_func($send, "SET time_zone='" . pg_site_session_offset_text($try) . "'")) {
            $taken = $try;

            return true;
        }
    }

    return false;
}

/**
 * The offset the server took from pg_site_session_zone_set(), null before.
 *
 * @return int|null by reference
 */
function &pg_site_session_offset_taken()
{
    static $taken = null;

    return $taken;
}

/**
 * The offset the MySQL session has, in seconds: the one the server took, or
 * the site's own of this moment while none was given.
 *
 * @return int
 */
function pg_site_session_offset()
{
    $taken = pg_site_session_offset_taken();

    return ($taken === null) ? (int) date('Z') : $taken;
}

/**
 * The shifts a timestamp in [$from, $to] needs so that FROM_UNIXTIME() under
 * the session offset of $now reads it in the zone's own time.
 *
 * Each segment holds the shift in seconds and the first timestamp it no
 * longer covers (null for the last one). Neighbouring segments never share
 * a shift. An unknown zone, an empty window or no window at all (null)
 * gives one segment without a shift.
 *
 * @param int|null    $from First timestamp of the window
 * @param int|null    $to   Last timestamp of the window
 * @param string|null $zone Time zone name; the site's (PHP's default) when null
 * @param int|null    $now  The moment of $zone whose offset the session is taken to
 *                          have; the offset it really has when null
 * @return array List of array('until' => int|null, 'shift' => int)
 */
function pg_site_time_shifts($from, $to, $zone = null, $now = null)
{
    $plain = array(array('until' => null, 'shift' => 0));

    if (($from === null) || ($to === null) || ((int) $from > (int) $to)) {
        return $plain;
    }

    $from = (int) $from;
    $to = (int) $to;

    try {
        $timezone = new DateTimeZone(($zone === null) ? date_default_timezone_get() : (string) $zone);
    } catch (Exception $exception) {
        return $plain;
    }

    $offset_at = function ($timestamp) use ($timezone) {
        $moment = new DateTime('@' . (int) $timestamp);
        $moment->setTimezone($timezone);

        return $moment->getOffset();
    };

    $session_offset = ($now === null) ? pg_site_session_offset() : $offset_at($now);

    $segments = array();
    $shift = $offset_at($from) - $session_offset;

    // getTransitions() leaves out a change at its end moment itself, so a
    // row stored on the very second of a change at $to kept the old shift.
    $transitions = $timezone->getTransitions($from, $to + 1);

    foreach (is_array($transitions) ? $transitions : array() as $transition) {
        // The first entry describes $from itself, not a change.
        if (($transition['ts'] <= $from) || ($transition['ts'] > $to)) {
            continue;
        }

        $next_shift = (int) $transition['offset'] - $session_offset;

        if ($next_shift == $shift) {
            continue;
        }

        $segments[] = array('until' => (int) $transition['ts'], 'shift' => $shift);
        $shift = $next_shift;
    }

    $segments[] = array('until' => null, 'shift' => $shift);

    return $segments;
}

/**
 * FROM_UNIXTIME($column, $format) in the site's own time for the rows of
 * [$from, $to] (pg_site_time_shifts()). A row outside the window takes the
 * shift of the nearest end, so the window must hold every row the query
 * reads.
 *
 * @param string      $column SQL expression of a Unix timestamp
 * @param string      $format MySQL date format, e.g. '%Y-%m-%d'
 * @param int|null    $from   First timestamp of the window
 * @param int|null    $to     Last timestamp of the window
 * @param string|null $zone   Time zone name; the site's when null
 * @param int|null    $now    See pg_site_time_shifts()
 * @return string
 */
function pg_site_time_sql($column, $format, $from, $to, $zone = null, $now = null)
{
    $expression = pg_site_time_shifted_sql($column, pg_site_time_shifts($from, $to, $zone, $now));

    return 'FROM_UNIXTIME(' . $expression . ", '" . str_replace(array('\\', "'"), array('\\\\', "''"), (string) $format) . "')";
}

/**
 * $column with the shift of its segment added. Pure.
 *
 * @param string $column   SQL expression of a Unix timestamp
 * @param array  $segments pg_site_time_shifts()
 * @return string
 */
function pg_site_time_shifted_sql($column, array $segments)
{
    $shifted = function ($shift) use ($column) {
        if ($shift == 0) {
            return $column;
        }

        // The timestamp columns are INT UNSIGNED: MySQL refuses "col - n"
        // for a row below n (a 0 timestamp) with "BIGINT UNSIGNED value is
        // out of range" and the whole query fails. Read as signed, such a
        // row gives FROM_UNIXTIME(negative), which is NULL.
        if ($shift < 0) {
            return 'CAST(' . $column . ' AS SIGNED) - ' . abs($shift);
        }

        return $column . ' + ' . $shift;
    };

    if (count($segments) == 1) {
        $expression = $shifted($segments[0]['shift']);
    } else {
        $expression = 'CASE';

        foreach ($segments as $segment) {
            if ($segment['until'] === null) {
                $expression .= ' ELSE ' . $shifted($segment['shift']);
            } else {
                $expression .= ' WHEN ' . $column . ' < ' . $segment['until'] . ' THEN ' . $shifted($segment['shift']);
            }
        }

        $expression .= ' END';
    }

    return $expression;
}

/**
 * The DATETIME of a timestamp column in the site's own time, for a query
 * that reads rows of any age and so has no window to give: every change of
 * the zone since 2000 has its shift. A zone without a change since then
 * keeps the plain FROM_UNIXTIME(column).
 *
 * @param string      $column SQL expression of a Unix timestamp, not in the future
 * @param string|null $zone   Time zone name; the site's when null
 * @param int|null    $now    See pg_site_time_shifts()
 * @return string
 */
function pg_site_datetime_sql($column, $zone = null, $now = null)
{
    // 1 January 2000, UTC: older than any record the software wrote.
    $segments = pg_site_time_shifts(946684800, ($now === null) ? time() : (int) $now, $zone, $now);

    return 'FROM_UNIXTIME(' . pg_site_time_shifted_sql($column, $segments) . ')';
}

/**
 * UNIX_TIMESTAMP($column) of a DATETIME kept on the site's clock: the
 * session's offset alone puts a time on the other side of a clock change an
 * hour off.
 *
 * @param string      $column SQL expression of a DATETIME
 * @param int         $from   First timestamp of the window the rows lie in
 * @param int         $to     Last timestamp of the window
 * @param string|null $zone   Time zone name; the site's when null
 * @param int|null    $now    See pg_site_time_shifts()
 * @return string
 */
function pg_site_unixtime_sql($column, $from, $to, $zone = null, $now = null)
{
    $value = 'UNIX_TIMESTAMP(' . $column . ')';
    $shifts = pg_site_time_shifts($from, $to, $zone, $now);
    $segments = array();

    foreach ($shifts as $index => $shift) {
        // A clock time that comes twice is read as its first, and one the
        // clocks skip counts on from before the change, as in strtotime().
        $segments[] = array(
            'until' => ($shift['until'] === null) ? null : $shift['until'] + max($shift['shift'], $shifts[$index + 1]['shift']),
            'shift' => -$shift['shift'],
        );
    }

    return pg_site_time_shifted_sql($value, $segments);
}

/**
 * The number of the site's day a timestamp falls on (days since 1970-01-01,
 * as FLOOR((time + offset) / 86400)), each row with the zone's offset at its
 * own moment: with the offset of today alone, a row of the first or last
 * hour of a day before a clock change was counted on the day beside it.
 *
 * @param string      $column SQL expression of a Unix timestamp
 * @param int         $from   First timestamp of the window
 * @param int         $to     Last timestamp of the window
 * @param string|null $zone   Time zone name; the site's when null
 * @return string
 */
function pg_site_day_number_sql($column, $from, $to, $zone = null)
{
    // The shifts are counted from the offset of $to, added to them here.
    $offset = (new DateTime('@' . (int) $to))->setTimezone(new DateTimeZone(($zone === null) ? date_default_timezone_get() : (string) $zone))->getOffset();
    $segments = array();

    foreach (pg_site_time_shifts($from, $to, $zone, $to) as $segment) {
        $segments[] = array('until' => $segment['until'], 'shift' => $segment['shift'] + $offset);
    }

    return 'FLOOR((' . pg_site_time_shifted_sql($column, $segments) . ') / 86400)';
}

/**
 * The first moment of a day number (pg_site_day_number_sql()) in the site's
 * zone. Pure.
 *
 * @param int $day days since 1970-01-01
 * @return int
 */
function pg_site_day_number_start($day)
{
    return (int) strtotime(gmdate('Y-m-d', (int) $day * 86400) . ' 00:00:00');
}
