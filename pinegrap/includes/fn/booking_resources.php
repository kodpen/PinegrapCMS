<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Rooms and devices of appointment bookings (2026.11.0): what a service
 * needs, what is busy, which resources a booking takes and which it took.
 *
 * booking_resources holds the rooms and devices, booking_service_resources
 * the needs of a service: its resources in groups (need_group), one of each
 * group is needed and any one of a group is enough. booking_resource_uses is
 * what a booking took, kept after it ends or is cancelled; how it is written
 * is in booking_resource_take.php. No third file names the three tables.
 *
 * A resource is busy as a staff member is (bookings.php): by the live
 * bookings that took it, with the larger buffer of the two, and on its days
 * out of use. It has no weekly hours. One that is switched off is free for
 * nobody, and a service without needs asks nothing.
 *
 * Loaded by its callers, after bookings.php; every reader below answers empty
 * until the upgrade has created the tables.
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
function pg_booking_resources_ready()
{
    return pg_booking_ready()
        && pg_schema_has('booking_resources', 'exceptions')
        && pg_schema_has('booking_service_resources', 'need_group')
        && pg_schema_has('booking_resource_uses', 'resource_id');
}

/**
 * A column for the reads of booking_services: needs_resources, 1 for a
 * service that needs a room or device. It comes with the service's own row,
 * so a service without needs costs no query (pg_booking_takes_resources()).
 *
 * @return string SQL, after the last column of the list
 */
function pg_booking_service_needs_sql()
{
    return ', ' . (pg_booking_resources_ready()
        ? 'EXISTS (SELECT 1 FROM booking_service_resources WHERE booking_service_resources.service_id = booking_services.id)'
        : '0') . ' AS needs_resources';
}

/**
 * The condition that a row of bookings takes resources: its service needs
 * some now, or the booking has some of a need taken off the service since.
 *
 * @return string SQL
 */
function pg_booking_row_takes_sql()
{
    return pg_booking_resources_ready()
        ? '(EXISTS (SELECT 1 FROM booking_service_resources WHERE booking_service_resources.service_id = bookings.service_id)'
            . ' OR EXISTS (SELECT 1 FROM booking_resource_uses WHERE booking_resource_uses.booking_id = bookings.id))'
        : '0';
}

/**
 * The condition that a row of bookings took a resource, for a list of one
 * room's bookings.
 *
 * @param int $resource_id
 * @return string SQL
 */
function pg_booking_took_one_sql($resource_id)
{
    return pg_booking_resources_ready()
        ? "EXISTS (SELECT 1 FROM booking_resource_uses WHERE booking_resource_uses.booking_id = bookings.id AND booking_resource_uses.resource_id = '" . (int) $resource_id . "')"
        : '0';
}

/**
 * The statement that deletes bookings with what they took.
 *
 * @param string $where condition on bookings
 * @return string SQL
 */
function pg_booking_delete_sql($where)
{
    return pg_booking_resources_ready()
        ? 'DELETE bookings, booking_resource_uses FROM bookings LEFT JOIN booking_resource_uses ON booking_resource_uses.booking_id = bookings.id WHERE ' . $where
        : 'DELETE FROM bookings WHERE ' . $where;
}

/**
 * Deletes what bookings took that are gone, for a delete in batches, whose
 * LIMIT a statement over two tables may not have. They are read first: a
 * delete over the join would lock every row of the table meanwhile.
 *
 * @return void
 */
function pg_booking_resource_uses_gone()
{
    if (!pg_booking_resources_ready()) {
        return;
    }

    $ids = db_values('SELECT DISTINCT booking_resource_uses.booking_id FROM booking_resource_uses LEFT JOIN bookings ON bookings.id = booking_resource_uses.booking_id WHERE bookings.id IS NULL');

    foreach (array_chunk((array) $ids, 500) as $chunk) {
        db_q('DELETE FROM booking_resource_uses WHERE booking_id IN (' . implode(',', array_map('intval', $chunk)) . ')');
    }
}

/**
 * Writes an existing booking. One that takes no resources is written by the
 * first call alone: its UPDATE carries the condition that the row takes none,
 * so no query is spent on asking. Only when that matched no row is it asked
 * whether resources were why, and the booking written with them.
 *
 * @param int      $booking_id
 * @param callable $write  function ($and, $lane = ''): runs the UPDATE with
 *                         $lane at the end of its SET (pg_booking_resource_write())
 *                         and $and at the end of its WHERE; answers 'ok', 'changed' for no
 *                         row matched, 'taken' or 'error'
 * @param callable $locked function ($write): runs $write inside the
 *                         resources' locks (booking_resource_take.php)
 * @return string $write's answer, or 'taken' when a resource is not free
 */
function pg_booking_row_write($booking_id, $write, $locked)
{
    if (!pg_booking_resources_ready()) {
        return $write('');
    }

    $answer = $write(' AND NOT ' . pg_booking_row_takes_sql());

    if (($answer !== 'changed')
        || ((int) db_value("SELECT COUNT(*) FROM bookings WHERE id = '" . (int) $booking_id . "' AND " . pg_booking_row_takes_sql()) !== 1)) {
        return $answer;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');

    return $locked(function ($lane = '') use ($write) {
        return $write('', $lane);
    });
}

/**
 * A service with its needs and when their resources are busy, for
 * pg_booking_slots().
 *
 * @param array $service
 * @param int   $from
 * @param int   $until
 * @param int   $now
 * @param int   $except a booking id whose own resources are not busy
 * @param array|null $all pg_booking_resources(), read already
 * @return array the service with needs and needs_busy, as it was without needs
 */
function pg_booking_service_with_needs($service, $from, $until, $now, $except = 0, $all = null)
{
    $needs = pg_booking_service_needs(array((int) $service['id']));

    if (!$needs) {
        return $service;
    }

    $service['needs'] = $needs[(int) $service['id']];
    $ids = array_values(array_unique(array_merge(...array_values($service['needs']))));
    $resources = array_filter(($all === null) ? pg_booking_resources() : $all, function ($resource) use ($ids) {
        return in_array((int) $resource['id'], $ids, true);
    });
    $service['needs_busy'] = pg_booking_resource_busy($resources, pg_booking_resource_rows($ids, $from, $until, $service, $except), $now, new DateTimeZone(date_default_timezone_get()));

    return $service;
}

/**
 * A service with the length a booking of it was made for, whatever the
 * service's length is now. Pure.
 *
 * @param array $service with length_minutes
 * @param array $booking with start_at, end_at
 * @return array
 */
function pg_booking_service_as_booked($service, $booking)
{
    if (pg_booking_end_at($booking['start_at'], $service['length_minutes']) !== (int) $booking['end_at']) {
        $service['length_minutes'] = (int) (((int) $booking['end_at'] - (int) $booking['start_at']) / 60);
    }

    return $service;
}

/**
 * What is left of a booking under way, for giving it another room or device:
 * whoever had that one before now has given it back. A booking that has not
 * begun, or is over, is left as it is. Pure.
 *
 * @param array $service as long as the booking (pg_booking_service_as_booked())
 * @param int   $start
 * @param int   $now
 * @return array start, service
 */
function pg_booking_service_rest($service, $start, $now)
{
    $start = (int) $start;
    $from = (int) $now - ((int) $now % 60);
    $end = pg_booking_end_at($start, $service['length_minutes']);

    if (($from <= $start) || ($from >= $end)) {
        return array('start' => $start, 'service' => $service);
    }

    return array('start' => $from, 'service' => pg_booking_service_as_booked($service, array('start_at' => $from, 'end_at' => $end)));
}

/**
 * The needs in rows of booking_service_resources. Pure.
 *
 * @param array $rows rows with service_id, resource_id, need_group, the
 *                    resources in the list's order
 * @return array service id => array(group => resource ids in the rows' order)
 */
function pg_booking_needs_from_rows($rows)
{
    $needs = array();

    foreach ((array) $rows as $row) {
        $needs[(int) $row['service_id']][(int) $row['need_group']][] = (int) $row['resource_id'];
    }

    foreach ($needs as $service_id => $groups) {
        ksort($groups);
        $needs[$service_id] = $groups;
    }

    return $needs;
}

/**
 * The times a resource is out of use, as busy ranges. An exception is a day
 * in the shape of a staff member's: an empty list takes the whole day, hours
 * leave the resource in use for those alone. The ranges keep no buffer, as a
 * staff member's hours keep none. Pure.
 *
 * @param mixed        $exceptions booking_resources.exceptions, JSON text or array
 * @param DateTimeZone $zone       the zone of the days
 * @return array list of ranges, as pg_booking_overlaps() reads them
 */
function pg_booking_resource_closed($exceptions, $zone)
{
    $closed = array();

    foreach (pg_booking_exceptions_clean($exceptions) as $day => $ranges) {
        $from = pg_booking_wall_time($day, '00:00', $zone);

        foreach ($ranges as $range) {
            $opens = pg_booking_wall_time($day, $range[0], $zone);

            if ($from < $opens) {
                $closed[] = array($from, $opens, 0, 0, true, true);
            }

            $from = pg_booking_wall_time($day, $range[1], $zone);
        }

        $until = pg_booking_wall_time($day, '24:00', $zone);

        if ($from < $until) {
            $closed[] = array($from, $until, 0, 0, true, true);
        }
    }

    return $closed;
}

/**
 * When each resource is busy. One that is switched off has no entry, which
 * pg_booking_resource_pick() reads as free for nobody. Pure.
 *
 * @param array        $resources rows with id, enabled, exceptions
 * @param array        $rows      bookings that took one, as
 *                                pg_booking_resource_rows() reads them
 * @param int          $now
 * @param DateTimeZone $zone      the zone of the days out of use
 * @return array resource id => ranges, as pg_booking_overlaps() reads them
 */
function pg_booking_resource_busy($resources, $rows, $now, $zone)
{
    $busy = array();

    foreach ((array) $resources as $resource) {
        if (!empty($resource['enabled'])) {
            $busy[(int) $resource['id']] = pg_booking_resource_closed($resource['exceptions'], $zone);
        }
    }

    foreach ((array) $rows as $row) {
        if (isset($busy[(int) $row['resource_id']])) {
            foreach (pg_booking_busy_from_rows(array($row), $now) as $range) {
                $busy[(int) $row['resource_id']][] = $range;
            }
        }
    }

    return $busy;
}

/**
 * The resources a booking at $start takes: of each group the first free one
 * in the list's order, none for two groups. A resource stands in one group of
 * a service (the table's key), so a group's choice takes nothing from
 * another's. Pure.
 *
 * @param array             $needs   one service's groups => resource ids
 * @param array             $busy    as pg_booking_resource_busy() answers
 * @param int               $start   unix start of the slot
 * @param array             $service with length_minutes, buffer_before, buffer_after
 * @param DateTimeZone|null $zone    the zone of the hours; null: the PHP zone
 * @return int[]|null group => resource id, empty for a service without needs;
 *                    null when a group has no free one
 */
function pg_booking_resource_pick($needs, $busy, $start, $service, $zone = null)
{
    $picked = array();

    foreach ((array) $needs as $group => $resource_ids) {
        foreach ($resource_ids as $resource_id) {
            if (isset($busy[$resource_id])
                && !in_array($resource_id, $picked, true)
                && !pg_booking_overlaps($start, $service, $busy[$resource_id], $zone)) {
                $picked[$group] = $resource_id;
                break;
            }
        }

        if (!isset($picked[$group])) {
            return null;
        }
    }

    return $picked;
}

/**
 * Whether every need of a service is met at $start. Pure; the parameters are
 * those of pg_booking_resource_pick().
 *
 * @param array             $needs
 * @param array             $busy
 * @param int               $start
 * @param array             $service
 * @param DateTimeZone|null $zone
 * @return bool
 */
function pg_booking_needs_met($needs, $busy, $start, $service, $zone = null)
{
    return pg_booking_resource_pick($needs, $busy, $start, $service, $zone) !== null;
}

/**
 * Every room and device in the list's order, those switched off included.
 *
 * @return array rows of booking_resources
 */
function pg_booking_resources()
{
    return pg_booking_resources_ready() ? (array) db_items("SELECT * FROM booking_resources ORDER BY sort_order, id") : array();
}

/**
 * What services need, each group's resources in the list's order.
 *
 * @param int[] $service_ids
 * @return array service id => array(group => resource ids); a service without
 *               needs has no entry
 */
function pg_booking_service_needs($service_ids)
{
    $ids = array_filter(array_map('intval', (array) $service_ids));

    if (!$ids || !pg_booking_resources_ready()) {
        return array();
    }

    // A need whose resource is gone stays a need nobody can meet.
    return pg_booking_needs_from_rows(db_items(
        "SELECT booking_service_resources.service_id, booking_service_resources.resource_id, booking_service_resources.need_group
        FROM booking_service_resources
        LEFT JOIN booking_resources ON booking_resources.id = booking_service_resources.resource_id
        WHERE booking_service_resources.service_id IN (" . implode(',', $ids) . ")
        ORDER BY booking_resources.sort_order, booking_service_resources.resource_id"));
}

/**
 * The bookings that took resources near a time, each with its service's
 * buffers: those whose time, widened by the larger buffer of either side,
 * meets it.
 *
 * @param int[] $resource_ids
 * @param int   $from    unix start of the slot or of the days asked about
 * @param int   $until   its unix end
 * @param array $service the service to be booked, with buffer_before, buffer_after
 * @param int   $except  a booking id to leave out (0: none)
 * @return array rows with resource_id, booking_id, service_id, staff_id,
 *               start_at, end_at, status, hold_until, buffer_before,
 *               buffer_after
 */
function pg_booking_resource_rows($resource_ids, $from, $until, $service, $except = 0)
{
    $ids = array_filter(array_map('intval', (array) $resource_ids));

    if (!$ids || !pg_booking_resources_ready()) {
        return array();
    }

    $before = isset($service['buffer_before']) ? (int) $service['buffer_before'] * 60 : 0;
    $after = isset($service['buffer_after']) ? (int) $service['buffer_after'] * 60 : 0;

    return (array) db_items(
        "SELECT booking_resource_uses.resource_id, bookings.id AS booking_id, bookings.service_id, bookings.staff_id, bookings.start_at, bookings.end_at, bookings.status, bookings.hold_until, bookings.slot_at,
            COALESCE(booking_services.buffer_before, 0) AS buffer_before,
            COALESCE(booking_services.buffer_after, 0) AS buffer_after
        FROM booking_resource_uses
        INNER JOIN bookings ON bookings.id = booking_resource_uses.booking_id
        LEFT JOIN booking_services ON booking_services.id = bookings.service_id
        WHERE
            booking_resource_uses.resource_id IN (" . implode(',', $ids) . ")
            " . (((int) $except > 0) ? "AND bookings.id <> '" . (int) $except . "'" : '') . "
            AND bookings.start_at < '" . (int) $until . "' + GREATEST(" . $after . ", COALESCE(booking_services.buffer_before, 0) * 60)
            AND bookings.end_at + GREATEST(" . $before . ", COALESCE(booking_services.buffer_after, 0) * 60) > '" . (int) $from . "'
            AND bookings.status <> 'cancelled'");
}

/**
 * What bookings took, in the list's order.
 *
 * @param int[] $booking_ids
 * @return array booking id => rows with id, name, customer_sees; a booking
 *               that took nothing has no entry
 */
function pg_booking_resource_uses($booking_ids)
{
    $ids = array_filter(array_map('intval', (array) $booking_ids));

    if (!$ids || !pg_booking_resources_ready()) {
        return array();
    }

    $uses = array();

    foreach ((array) db_items(
        "SELECT booking_resource_uses.booking_id, booking_resources.id, booking_resources.name, booking_resources.customer_sees
        FROM booking_resource_uses
        INNER JOIN booking_resources ON booking_resources.id = booking_resource_uses.resource_id
        WHERE booking_resource_uses.booking_id IN (" . implode(',', $ids) . ")
        ORDER BY booking_resources.sort_order, booking_resources.id") as $row) {
        $uses[(int) $row['booking_id']][] = array('id' => (int) $row['id'], 'name' => $row['name'], 'customer_sees' => (int) $row['customer_sees']);
    }

    return $uses;
}

/**
 * The resources some bookings took.
 *
 * @param array $where sql (a condition on bookings) and params, as
 *                     pg_booking_agenda_rows_where() answers
 * @return int[]
 */
function pg_booking_resources_booked($where)
{
    $ids = array();
    $result = pg_booking_resources_ready()
        ? db_q('SELECT DISTINCT booking_resource_uses.resource_id FROM bookings INNER JOIN booking_resource_uses ON booking_resource_uses.booking_id = bookings.id WHERE ' . $where['sql'], $where['params'])
        : false;

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $ids[] = (int) $row['resource_id'];
    }

    return $ids;
}

/**
 * A column for the reads of bookings: took_resources, 1 for a booking that
 * took a room or device. It comes with the booking's own row, so one that
 * took none costs no query (pg_booking_rows_took()).
 *
 * @param string $bookings the table's name in the query
 * @return string SQL, after the last column of the list
 */
function pg_booking_row_took_sql($bookings = 'bookings')
{
    return ', ' . (pg_booking_resources_ready()
        ? 'EXISTS (SELECT 1 FROM booking_resource_uses WHERE booking_resource_uses.booking_id = ' . $bookings . '.id)'
        : '0') . ' AS took_resources';
}

/**
 * Rows read with pg_booking_row_took_sql(), with the names of what they took
 * as they are now: one query for all of them, none when no row took any.
 *
 * @param array[] $rows
 * @return array[] the rows without took_resources; one that took something
 *                 has resources (every name, for the staff) and
 *                 resources_told (those the customer is told, may be '')
 */
function pg_booking_rows_took($rows)
{
    $took = array();

    foreach ($rows as $key => $row) {
        if ((int) ($row['took_resources'] ?? 0) === 1) {
            $took[$key] = (int) $row['id'];
        }

        unset($rows[$key]['took_resources']);
    }

    $uses = $took ? pg_booking_resource_uses($took) : array();

    foreach ($took as $key => $id) {
        $names = array_column($uses[$id] ?? array(), 'name');
        $told = array_filter($uses[$id] ?? array(), function ($use) {
            return $use['customer_sees'] === 1;
        });

        if ($names) {
            $rows[$key]['resources'] = implode(', ', $names);
            $rows[$key]['resources_told'] = implode(', ', array_column($told, 'name'));
        }
    }

    return $rows;
}

/**
 * Rows of bookings with the names of what they took that customers are told
 * (customer_sees), for a person's data.
 *
 * @param array $rows
 * @return array the rows; one that took something named has resources, the
 *               names after each other
 */
function pg_booking_rows_with_resources($rows)
{
    $uses = pg_booking_resource_uses(array_column($rows, 'id'));

    foreach ($rows as $key => $row) {
        $names = array();

        foreach ($uses[(int) $row['id']] ?? array() as $use) {
            if ($use['customer_sees'] === 1) {
                $names[] = $use['name'];
            }
        }

        if ($names) {
            $rows[$key]['resources'] = implode(', ', $names);
        }
    }

    return $rows;
}
