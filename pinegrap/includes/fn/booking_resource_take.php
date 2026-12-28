<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How an appointment booking takes the rooms and devices its service needs
 * (2026.11.0), in the same lock as the booking itself.
 *
 * The locks are always taken in one order: the staff members' first, the
 * lower id first (pg_booking_move_lock_order()), then one of every resource
 * the booking may take or has, the lower id first, whatever the order of the
 * service's groups. Two services that need the same two rooms the other way
 * round therefore never wait for each other in a circle. No staff member's
 * lock is asked for while a resource's is held. A booking no staff member
 * takes has the resources' locks alone.
 *
 * A write goes in three parts: pg_booking_resource_claim() locks, looks and
 * picks, the caller writes its booking, pg_booking_resource_settle() keeps or
 * undoes what was taken and gives the locks back. What a cancelled booking or
 * a hold that ran out took is free by the booking's state; its rows stay.
 *
 * Loaded by the doors of bookings.php only for a booking that needs or has a
 * resource, so a site without rooms never reads this file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

/**
 * The name of the lock a resource is taken under, beside the staff members'
 * (pg_booking_lock_name()).
 *
 * @param int $resource_id
 * @return string
 */
function pg_booking_resource_lock_name($resource_id)
{
    return pg_booking_lock_name(0) . 'r' . (int) $resource_id;
}

/**
 * The resources whose locks a booking holds, in the order they are taken: all
 * its service may take and all it has, the lower id first. Pure.
 *
 * @param array $needs one service's groups => resource ids
 * @param int[] $had   what the booking has
 * @return int[]
 */
function pg_booking_resource_lock_order($needs, $had)
{
    $ids = array_map('intval', (array) $had);

    foreach ((array) $needs as $resource_ids) {
        $ids = array_merge($ids, array_map('intval', (array) $resource_ids));
    }

    $ids = array_values(array_unique($ids));
    sort($ids);

    return $ids;
}

/**
 * What a booking takes at $start: of each group the resource it has already
 * where that is free, else the first free one (pg_booking_resource_pick()).
 * With $keep, for a hold that still lives, all it has stays while nobody else
 * is there, also where the service's needs were changed since. Pure.
 *
 * @param array             $needs   one service's groups => resource ids
 * @param int[]             $had     what the booking has
 * @param array             $busy    as pg_booking_resource_busy() answers
 * @param int               $start
 * @param array             $service with length_minutes, buffer_before, buffer_after
 * @param bool              $keep
 * @param DateTimeZone|null $zone
 * @return int[]|null resource ids; null when a group has no free one
 */
function pg_booking_resource_choose($needs, $had, $busy, $start, $service, $keep, $zone = null)
{
    $had = array_map('intval', (array) $had);

    if ($keep && $had && pg_booking_needs_met(array_map(function ($id) {
        return array($id);
    }, $had), $busy, $start, $service, $zone)) {
        return $had;
    }

    foreach ((array) $needs as $group => $resource_ids) {
        $needs[$group] = array_merge(array_values(array_intersect($resource_ids, $had)), array_values(array_diff($resource_ids, $had)));
    }

    $picked = pg_booking_resource_pick($needs, $busy, $start, $service, $zone);

    return ($picked === null) ? null : array_values($picked);
}

/**
 * What a booking has once staff chose other resources for some of its needs:
 * each choice takes the place of the first one the booking has of that group,
 * the rest stays. Pure.
 *
 * @param array             $needs   one service's groups => resource ids
 * @param int[]             $had     what the booking has
 * @param array             $chosen  group => resource id
 * @param array             $busy    as pg_booking_resource_busy() answers
 * @param int               $start
 * @param array             $service with length_minutes, buffer_before, buffer_after
 * @param DateTimeZone|null $zone
 * @return int[]|null resource ids; null when a choice is not free, or is not
 *                    of its group any more
 */
function pg_booking_resource_chosen($needs, $had, $chosen, $busy, $start, $service, $zone = null)
{
    $take = array_map('intval', (array) $had);

    foreach ((array) $chosen as $group => $id) {
        $of_group = array_map('intval', (array) ($needs[$group] ?? array()));

        if (!in_array((int) $id, $of_group, true)) {
            return null;
        }

        if (in_array((int) $id, $take, true)) {
            continue;
        }

        if (!isset($busy[(int) $id]) || pg_booking_overlaps($start, $service, $busy[(int) $id], $zone)) {
            return null;
        }

        $take = array_merge(array_values(array_diff($take, array_slice(array_intersect($of_group, $take), 0, 1))), array((int) $id));
    }

    return $take;
}

/**
 * Locks the resources a booking may take and picks them, inside the staff
 * member's lock. What an existing booking takes anew is written here, before
 * its own row changes; what it no longer has goes in
 * pg_booking_resource_settle(), which must follow an 'ok' whatever became of
 * the booking. After any other answer nothing is held and nothing written.
 *
 * @param int   $service_id
 * @param array $service    with length_minutes, buffer_before, buffer_after
 * @param int   $start
 * @param int   $booking_id 0 for a booking not written yet
 * @param int   $now
 * @param bool  $keep       a hold that still lives: it keeps what it has,
 *                          also a resource switched off or out of use since
 * @param array $chosen     what staff chose (pg_booking_resource_chosen());
 *                          without a choice the free ones are picked
 * @return array answer 'ok' / 'taken' / 'error', booking_id, had, take, locks,
 *               start, now, under_way (a choice made while the booking lasts)
 */
function pg_booking_resource_claim($service_id, $service, $start, $booking_id, $now, $keep = false, $chosen = array())
{
    $claim = array('answer' => 'error', 'booking_id' => (int) $booking_id, 'had' => array(), 'take' => array(), 'locks' => array(), 'start' => (int) $start, 'now' => (int) $now, 'under_way' => false);

    $needs = pg_booking_service_needs(array((int) $service_id));
    $needs = $needs[(int) $service_id] ?? array();

    if ($claim['booking_id'] > 0) {
        $claim['had'] = array_map('intval', (array) db_values("SELECT resource_id FROM booking_resource_uses WHERE booking_id = '" . $claim['booking_id'] . "' ORDER BY resource_id"));
    }

    $ids = pg_booking_resource_lock_order($needs, $claim['had']);

    foreach ($ids as $id) {
        $lock = pg_booking_resource_lock_name($id);

        if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") !== 1) {
            pg_booking_resource_unlock($claim);
            return $claim;
        }

        $claim['locks'][] = $lock;
    }

    $resources = array();

    foreach ($ids ? pg_booking_resources() : array() as $resource) {
        if (in_array((int) $resource['id'], $ids, true)) {
            if ($keep && in_array((int) $resource['id'], $claim['had'], true)) {
                $resource['enabled'] = 1;
                $resource['exceptions'] = '';
            }

            $resources[] = $resource;
        }
    }

    $rows = pg_booking_resource_rows($ids, $start, pg_booking_end_at($start, $service['length_minutes']), $service, $claim['booking_id']);

    $zone = new DateTimeZone(date_default_timezone_get());
    $busy = pg_booking_resource_busy($resources, $rows, $now, $zone);

    // What staff choose while the booking lasts is needed from now on.
    $rest = pg_booking_service_rest($service, $start, $now);
    $claim['under_way'] = $chosen && ($rest['start'] > (int) $start);
    $take = $chosen
        ? pg_booking_resource_chosen($needs, $claim['had'], $chosen, $busy, $rest['start'], $rest['service'], $zone)
        : pg_booking_resource_choose($needs, $claim['had'], $busy, $start, $service, $keep, $zone);

    if ($take === null) {
        pg_booking_resource_unlock($claim);
        $claim['answer'] = 'taken';
        return $claim;
    }

    $claim['take'] = $take;

    if (($claim['booking_id'] > 0) && !pg_booking_resource_add($claim['booking_id'], array_diff($take, $claim['had']))) {
        pg_booking_resource_unlock($claim);
        return $claim;
    }

    $claim['answer'] = 'ok';

    return $claim;
}

/**
 * Ends an 'ok' of pg_booking_resource_claim() once the booking was written or
 * not: a new booking gets its rows, a changed one loses what it no longer
 * has, one that was not written loses what it had just taken. A new booking
 * whose rows cannot be written is taken back, or it would stand without its
 * room.
 *
 * @param array $claim
 * @param bool  $written    whether the booking's own write went through
 * @param int   $booking_id the id of a booking just made
 * @return bool false when a new booking had to be taken back
 */
function pg_booking_resource_settle($claim, $written, $booking_id = 0)
{
    $done = true;

    if ($claim['booking_id'] > 0) {
        pg_booking_resource_drop($claim['booking_id'], $written
            ? array_diff($claim['had'], $claim['take'])
            : array_diff($claim['take'], $claim['had']));
    } elseif ($written && !pg_booking_resource_add($booking_id, $claim['take'])) {
        db_q("DELETE FROM bookings WHERE id = ?", array((int) $booking_id));
        $done = false;
    }

    pg_booking_resource_unlock($claim);

    return $done;
}

/**
 * The lane of a booking no staff member takes, under the claim's locks: the
 * first room or device it takes, whose start is freed from a hold that ran
 * out. A booking under way keeps the lane it has: on the new one its start may
 * be that of a booking that is over.
 *
 * @param array $claim    an 'ok' of pg_booking_resource_claim()
 * @param int   $staff_id the staff member the booking gets, 0 for none
 * @return int 0 for a staff member's, when it takes nothing or keeps its lane
 */
function pg_booking_resource_lane($claim, $staff_id)
{
    if (((int) $staff_id > 0) || !$claim['take'] || $claim['under_way']) {
        return 0;
    }

    $lane = (int) $claim['take'][0];
    pg_booking_clear_expired_hold(0, $claim['start'], $claim['now'], $lane, $claim['booking_id']);

    return $lane;
}

/**
 * Gives a claim's locks back, the last one taken first.
 *
 * @param array $claim
 */
function pg_booking_resource_unlock(&$claim)
{
    foreach (array_reverse($claim['locks']) as $lock) {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }

    $claim['locks'] = array();
}

/**
 * Writes that a booking takes resources.
 *
 * @param int   $booking_id
 * @param int[] $resource_ids
 * @return bool
 */
function pg_booking_resource_add($booking_id, $resource_ids)
{
    $rows = array();

    foreach ($resource_ids as $resource_id) {
        $rows[] = '(' . (int) $booking_id . ', ' . (int) $resource_id . ')';
    }

    return !$rows || (bool) db_q("INSERT INTO booking_resource_uses (booking_id, resource_id) VALUES " . implode(', ', $rows));
}

/**
 * Takes resources from a booking.
 *
 * @param int        $booking_id
 * @param int[]|null $resource_ids null for all it has
 */
function pg_booking_resource_drop($booking_id, $resource_ids = null)
{
    if ($resource_ids !== array()) {
        db_q("DELETE FROM booking_resource_uses WHERE booking_id = " . (int) $booking_id
            . (($resource_ids === null) ? '' : " AND resource_id IN (" . implode(',', array_map('intval', $resource_ids)) . ")"));
    }
}

/**
 * pg_booking_resource_claim() for a booking at the time it has, read under
 * the staff member's lock.
 *
 * @param int  $booking_id
 * @param int  $now
 * @param bool $keep
 * @param array $chosen see pg_booking_resource_claim()
 * @return array pg_booking_resource_claim()'s answer, or answer 'changed'
 *               when the booking is gone
 */
function pg_booking_resource_claim_own($booking_id, $now, $keep, $chosen = array())
{
    $row = db_item(
        "SELECT bookings.service_id, bookings.start_at, bookings.end_at, booking_services.length_minutes, booking_services.buffer_before, booking_services.buffer_after
        FROM bookings
        LEFT JOIN booking_services ON booking_services.id = bookings.service_id
        WHERE bookings.id = '" . (int) $booking_id . "'");

    if (!$row) {
        return array('answer' => 'changed');
    }

    return pg_booking_resource_claim($row['service_id'], pg_booking_service_as_booked($row, $row), (int) $row['start_at'], $booking_id, $now, $keep, $chosen);
}

/**
 * Changes a booking at the time it has, under its staff member's lock and
 * its resources'.
 *
 * @param int      $booking_id
 * @param int      $now
 * @param bool     $keep  see pg_booking_resource_claim()
 * @param callable $write writes the booking, answers 'ok' or why not
 * @param array    $chosen see pg_booking_resource_claim()
 * @return string $write's answer, 'taken', 'changed' or 'error'
 */
function pg_booking_resource_own_write($booking_id, $now, $keep, $write, $chosen = array())
{
    $staff_id = (int) db_value("SELECT staff_id FROM bookings WHERE id = '" . (int) $booking_id . "'");

    if (!pg_booking_staff_lock($staff_id)) {
        return 'error';
    }

    $answer = pg_booking_resource_write(pg_booking_resource_claim_own($booking_id, $now, $keep, $chosen), $staff_id, $write);

    pg_booking_staff_unlock($staff_id);

    return $answer;
}

/**
 * Writes an existing booking inside a claim and settles it.
 *
 * @param array    $claim    pg_booking_resource_claim()'s answer
 * @param int      $staff_id the staff member the booking gets, 0 for none
 * @param callable $write function ($lane): writes the booking with $lane at
 *                        the end of its SET, answers 'ok' or why not
 * @return string
 */
function pg_booking_resource_write($claim, $staff_id, $write)
{
    if ($claim['answer'] !== 'ok') {
        return $claim['answer'];
    }

    $lane = pg_booking_resource_lane($claim, $staff_id);
    $answer = call_user_func($write, ($lane > 0) ? ', lane = ' . $lane : '');
    pg_booking_resource_settle($claim, $answer === 'ok');

    return $answer;
}
