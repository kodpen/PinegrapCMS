<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one write path of a calendar event date's remaining places
 * (remaining_reservation_spots): an order taking them, a cancel or a
 * refunded return giving them back, a restore taking them again and Edit
 * Event setting them. Every write runs under a named lock for the date, so
 * two first reservations at once cannot leave two rows; a date that already
 * has several rows is reduced to one. get_calendar_event() reads the rows.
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
 * Seconds a write waits for the date's lock before it goes on without it.
 */
define('PG_RESERVATION_SPOTS_LOCK_WAIT', 10);

/**
 * The name of a date's lock. GET_LOCK names belong to the whole database
 * server, so the database is part of the name; hashed, so a long database
 * name never passes the 64 characters a name may have. Pure.
 *
 * @param string $database
 * @param int    $event_id
 * @param int    $date     the recurrence number the places are counted on
 * @return string
 */
function pg_reservation_spots_lock_name($database, $event_id, $date)
{
    return 'pg_spots_' . md5((string) $database . ':' . (int) $event_id . ':' . max(0, (int) $date));
}

/**
 * The places a date with several rows keeps: the smaller of the recount
 * (initial places less what placed orders hold) and the smallest row, since
 * Edit Event may have set the places by hand, which no order line records.
 * Never more than any row, so the merge never sells a place twice. Pure.
 *
 * @param array    $rows    the rows' number_of_remaining_spots
 * @param int|null $recount null when it could not be counted
 * @return int
 */
function pg_reservation_spots_merged(array $rows, $recount)
{
    $value = min(array_map('intval', $rows));

    if ($recount !== null) {
        $value = min($value, (int) $recount);
    }

    return max(0, $value);
}

/**
 * The statements one write of a date runs, from the rows the date has now.
 * Pure.
 *
 * @param int      $event_id
 * @param int      $date
 * @param array    $rows     the date's number_of_remaining_spots, one a row
 * @param string   $mode     take (an order), give (a cancel or a refunded
 *                           return), retake (a restore), set (Edit Event)
 * @param int      $quantity the places moved, or the value set
 * @param int      $initial  the event's initial places
 * @param int|null $recount  pg_reservation_spots_recount(), for several rows
 * @return array sql (statements in order), changed (whether the places move)
 */
function pg_reservation_spots_plan($event_id, $date, array $rows, $mode, $quantity, $initial, $recount)
{
    $event_id = (int) $event_id;
    $date = max(0, (int) $date);
    $quantity = max(0, (int) $quantity);
    $where = " WHERE (calendar_event_id = '" . $event_id . "') AND (recurrence_number = '" . $date . "')";
    $plan = array('sql' => array(), 'changed' => false);

    if (($event_id <= 0) || !in_array($mode, array('take', 'give', 'retake', 'set'), true)) {
        return $plan;
    }

    $current = null;

    if (count($rows) > 1) {
        $plan['sql'][] = "DELETE FROM remaining_reservation_spots" . $where;
        $current = pg_reservation_spots_merged($rows, $recount);
    } elseif (count($rows) === 1) {
        $current = (int) reset($rows);

        // One row: a relative statement, still right should the lock have
        // been missed.
        if ($mode === 'set') {
            $plan['sql'][] = "UPDATE remaining_reservation_spots SET number_of_remaining_spots = '" . $quantity . "'" . $where;
            $plan['changed'] = true;
        } elseif ($quantity > 0) {
            $plan['sql'][] = "UPDATE remaining_reservation_spots SET number_of_remaining_spots = "
                . (($mode === 'give') ? "number_of_remaining_spots + " . $quantity : "IF(number_of_remaining_spots > " . $quantity . ", number_of_remaining_spots - " . $quantity . ", 0)")
                . $where;
            $plan['changed'] = true;
        }

        return $plan;
    }

    // No row (a date nobody reserved has its initial places) or the rows
    // just deleted: one row with the value after the write.
    if ($current === null) {
        if ($mode === 'take') {
            $value = max(0, (int) $initial - $quantity);
        } elseif ($mode === 'set') {
            $value = $quantity;
        } else {
            return $plan;
        }
    } elseif ($mode === 'set') {
        $value = $quantity;
    } elseif ($mode === 'give') {
        $value = $current + $quantity;
    } else {
        $value = max(0, $current - $quantity);
    }

    $plan['sql'][] = "INSERT INTO remaining_reservation_spots (calendar_event_id, recurrence_number, number_of_remaining_spots)"
        . " VALUES ('" . $event_id . "', '" . $date . "', '" . $value . "')";
    $plan['changed'] = true;

    return $plan;
}

/**
 * The places a date had before a write: its row, a merge's value for several
 * rows, the event's initial places for a date nobody reserved yet. Pure.
 *
 * @param array    $rows    the date's number_of_remaining_spots, one a row
 * @param int      $initial the event's initial places
 * @param int|null $recount pg_reservation_spots_recount(), for several rows
 * @return int
 */
function pg_reservation_spots_had(array $rows, $initial, $recount)
{
    if (count($rows) > 1) {
        return pg_reservation_spots_merged($rows, $recount);
    }

    return max(0, $rows ? (int) reset($rows) : (int) $initial);
}

/**
 * The places an order's lines asked beyond what their dates had left. A
 * date's first line says what it had; the lines after it found less because
 * of that line. Dates with enough places count for nothing. Pure.
 *
 * @param array $takes in line order: array(event id, date, places asked,
 *                     places the date had before the line)
 * @return array asked, had: summed over the short dates, 0 and 0 for none
 */
function pg_reservation_spots_short(array $takes)
{
    $dates = array();

    foreach ($takes as $take) {
        $key = (int) $take[0] . ':' . (int) $take[1];

        if (!isset($dates[$key])) {
            $dates[$key] = array(0, max(0, (int) $take[3]));
        }

        $dates[$key][0] += max(0, (int) $take[2]);
    }

    $short = array('asked' => 0, 'had' => 0);

    foreach ($dates as $date) {
        if ($date[0] > $date[1]) {
            $short['asked'] += $date[0];
            $short['had'] += $date[1];
        }
    }

    return $short;
}

/**
 * A date's places recounted from its orders: the initial places less the
 * places of the date's lines in placed orders that are not cancelled. A
 * refunded return is not taken off, so the count leans to fewer places.
 *
 * @param int $event_id
 * @param int $date
 * @param int $initial
 * @return int|null null when the lines could not be read
 */
function pg_reservation_spots_recount($event_id, $date, $initial)
{
    $result = db_q(
        "SELECT COALESCE(SUM(order_items.quantity), 0) AS places
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE
            (order_items.calendar_event_id = ?)
            AND (order_items.recurrence_number = ?)
            AND (orders.status NOT IN ('incomplete', 'cancelled'))" . pg_order_item_active_sql(),
        array((string) (int) $event_id, (string) max(0, (int) $date)));

    if (!$result) {
        return null;
    }

    $row = mysqli_fetch_assoc($result);

    return max(0, (int) $initial - (int) $row['places']);
}

/**
 * Writes a date's places under its lock (pg_reservation_spots_plan()). A
 * lock not had within PG_RESERVATION_SPOTS_LOCK_WAIT seconds stops nothing:
 * the write goes on and one Site Log line says so.
 *
 * @param int    $event_id
 * @param int    $date     the recurrence number the places are counted on
 * @param string $mode     take, give, retake or set
 * @param int    $quantity the places moved, or the value set
 * @param int    $initial  the event's initial places (take and a merge)
 * @param int|null $had    set to the places the date had before the write
 *                         (pg_reservation_spots_had()), null when the write
 *                         failed
 * @return bool whether the places moved; false also when a query failed
 */
function pg_reservation_spots_write($event_id, $date, $mode, $quantity, $initial = 0, &$had = null)
{
    $had = null;
    $event_id = (int) $event_id;
    $date = max(0, (int) $date);

    if ($event_id <= 0) {
        return false;
    }

    $lock = pg_reservation_spots_lock_name(defined('DB_DATABASE') ? DB_DATABASE : '', $event_id, $date);
    $locked = ((int) db_value("SELECT GET_LOCK('" . $lock . "', " . PG_RESERVATION_SPOTS_LOCK_WAIT . ")") === 1);

    if (!$locked) {
        log_activity(pg_log_lang(array('string' => 'The places of calendar event {var:1}, date {var:2}, were written without their lock, which another request held.', 'vars' => array($event_id, $date))));
    }

    $rows = array();
    $result = db_q("SELECT number_of_remaining_spots FROM remaining_reservation_spots WHERE (calendar_event_id = ?) AND (recurrence_number = ?)", array((string) $event_id, (string) $date));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = (int) $row['number_of_remaining_spots'];
    }

    $recount = (count($rows) > 1) ? pg_reservation_spots_recount($event_id, $date, $initial) : null;
    $plan = pg_reservation_spots_plan($event_id, $date, $rows, $mode, $quantity, $initial, $recount);
    $ok = (bool) $result;

    foreach ($plan['sql'] as $sql) {
        if (!db_q($sql)) {
            $ok = false;
            break;
        }
    }

    if ($locked) {
        db_value("SELECT RELEASE_LOCK('" . $lock . "')");
    }

    if ($ok) {
        $had = pg_reservation_spots_had($rows, $initial, $recount);
    }

    return $ok && $plan['changed'];
}
