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
 * what a booking took, kept after it ends or is cancelled. No other file
 * reads the three tables.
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
 * @return array rows with resource_id, start_at, end_at, status, hold_until,
 *               buffer_before, buffer_after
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
        "SELECT booking_resource_uses.resource_id, bookings.start_at, bookings.end_at, bookings.status, bookings.hold_until,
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
