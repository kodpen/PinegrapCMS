<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Rooms and devices on the staff's booking screens (view_bookings.php,
 * edit_booking.php): the agenda's filter, what a booking took and what stands
 * in its way, what a free time would take, and the choice of another room on
 * an existing booking. What is free and how it is taken is in
 * booking_resources.php and booking_resource_take.php; the three tables are
 * read there alone.
 *
 * A viewer who sees only their own bookings is shown the rooms of those, and
 * a room somebody else has is left out of a choice without a word on whose
 * booking it is.
 *
 * Loaded by the screens that need it, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

/**
 * The agenda's filter "Room or device" (pure but for lang()): the resources
 * it lists and the one chosen. One that is switched off is listed while a
 * booking of the shown time has it, or when it is the one chosen.
 *
 * @param array      $resources pg_booking_resources() by id
 * @param mixed      $asked     the filter's value
 * @param int[]      $shown     those the bookings of the shown time took
 * @param int[]|null $reach     those the viewer may know of, null for every one
 * @return array chosen (0 for none), options (id => label)
 */
function pg_booking_agenda_room_options($resources, $asked, $shown, $reach)
{
    if ($reach !== null) {
        $resources = array_intersect_key($resources, array_flip($reach));
    }

    $chosen = (is_scalar($asked) && ctype_digit((string) $asked) && isset($resources[(int) $asked])) ? (int) $asked : 0;
    $options = array();

    foreach ($resources as $id => $resource) {
        if (!empty($resource['enabled']) || ($id === $chosen) || in_array($id, $shown, true)) {
            $options[$id] = pg_booking_agenda_room_label($resource);
        }
    }

    return array('chosen' => $chosen, 'options' => $options);
}

/**
 * A room's or device's name in a list, with a word when it is switched off.
 *
 * @param array $resource name, enabled
 * @return string plain text
 */
function pg_booking_agenda_room_label($resource)
{
    return empty($resource['enabled'])
        ? lang(array('string' => '{var:1} (switched off)', 'vars' => $resource['name']))
        : (string) $resource['name'];
}

/**
 * The rooms and devices of the agenda for a viewer and a shown time. A site
 * without any is asked nothing more.
 *
 * @param int|null $scope     the one staff id the viewer sees, null for all
 * @param mixed    $asked     the filter's value
 * @param int      $start     unix
 * @param int      $end       unix
 * @param bool     $under_way as pg_booking_agenda_rows() reads the bookings
 * @param string[] $statuses
 * @return array resources (id => row; empty when the screen names none),
 *               chosen, options
 */
function pg_booking_agenda_rooms($scope, $asked, $start, $end, $under_way, $statuses)
{
    $resources = array_column(pg_booking_resources(), null, 'id');

    if (!$resources) {
        return array('resources' => array(), 'chosen' => 0, 'options' => array());
    }

    $shown = array();
    $reach = null;

    if (in_array(0, array_map('intval', array_column($resources, 'enabled')), true)) {
        $where = pg_booking_agenda_rows_where($start, $end, (int) $scope, $under_way);
        $where['sql'] .= " AND bookings.status IN ('" . implode("', '", array_intersect($statuses, pg_booking_statuses())) . "')";
        $shown = pg_booking_resources_booked($where);
    }

    if ($scope !== null) {
        $reach = pg_booking_resources_booked(array('sql' => "bookings.staff_id = '" . (int) $scope . "'", 'params' => array()));
    }

    $filter = pg_booking_agenda_room_options($resources, $asked, $shown, $reach);

    return array('resources' => $filter['options'] ? $resources : array()) + $filter;
}

/**
 * What stands in the way of a booking's rooms and devices (pure but for
 * lang()): one switched off, or out of use in what is left of the booking. A booking
 * that is over, or stands no more, needs nobody to act and has none.
 *
 * @param array $rooms     what it took: rows with id
 * @param array $resources pg_booking_resources() by id
 * @param array $booking   start_at, end_at, status, hold_until
 * @param int   $now
 * @return string[] plain text
 */
function pg_booking_agenda_room_faults($rooms, $resources, $booking, $now)
{
    if (!in_array((string) $booking['status'], array('held', 'requested', 'confirmed'), true)
        || ((int) $booking['end_at'] <= (int) $now)
        || !pg_booking_busy_from_rows(array($booking), $now)) {
        return array();
    }

    $faults = array();

    foreach ($rooms as $room) {
        $resource = $resources[$room['id']] ?? null;

        if ($resource === null) {
            continue;
        }

        if (empty($resource['enabled'])) {
            $faults[] = lang(array('string' => '{var:1} is switched off', 'vars' => $resource['name']));
            continue;
        }

        foreach (pg_booking_resource_closed($resource['exceptions'], new DateTimeZone(date_default_timezone_get())) as $range) {
            if ((max((int) $booking['start_at'], (int) $now) < $range[1]) && ((int) $booking['end_at'] > $range[0])) {
                $faults[] = lang(array('string' => '{var:1} is out of use at this time', 'vars' => $resource['name']));
                break;
            }
        }
    }

    return $faults;
}

/**
 * The agenda's rows with what they took: one query for all of them, none
 * when no row took any.
 *
 * @param array[] $rows      pg_booking_agenda_rows() with took_resources
 * @param array   $resources pg_booking_resources() by id
 * @param int     $now
 * @return array[] the rows; one that took something has resources (the names)
 *                 and room_faults
 */
function pg_booking_agenda_rows_rooms($rows, $resources, $now)
{
    $took = array_filter($rows, function ($row) {
        return (int) ($row['took_resources'] ?? 0) === 1;
    });
    $uses = $took ? pg_booking_resource_uses(array_column($took, 'id')) : array();

    foreach (array_keys($took) as $key) {
        $rooms = $uses[(int) $rows[$key]['id']] ?? array();
        $rows[$key]['resources'] = implode(', ', array_column($rooms, 'name'));
        $rows[$key]['room_faults'] = pg_booking_agenda_room_faults($rooms, $resources, $rows[$key], $now);
    }

    return $rows;
}

/**
 * The lines of a booking's card, or of its cell in the list, that name what
 * it took and what stands in its way. A long name is cut, whole in its title.
 *
 * @param array  $row   a row of pg_booking_agenda_rows_rooms()
 * @param string $class of the line with the names
 * @return string HTML, '' for a booking that took nothing
 */
function pg_booking_agenda_rooms_html($row, $class = 'small fg-secondary')
{
    $names = (string) ($row['resources'] ?? '');

    if ($names === '') {
        return '';
    }

    return '<span class="d-block text-truncate ' . $class . '" title="' . h($names) . '"><span class="visually-hidden">' . h(lang('Room or device')) . ': </span>' . h($names) . '</span>'
        . pg_booking_agenda_faults_html($row['room_faults'] ?? array());
}

/**
 * The lines that say what stands in the way of a booking's rooms.
 *
 * @param string[] $faults
 * @return string HTML
 */
function pg_booking_agenda_faults_html($faults)
{
    $html = '';

    foreach ($faults as $fault) {
        $html .= '<span class="d-block small text-break"><i class="bi bi-exclamation-triangle fg-warning me-1" aria-hidden="true"></i>' . h($fault) . '</span>';
    }

    return $html;
}

/**
 * A booking's row with what it took, for the edit screen and the audit trail.
 *
 * @param array $row a bookings row; read with pg_booking_row_took_sql(), one
 *                   that took nothing costs no query
 * @return array the row; one that took something has rooms
 *               (pg_booking_resource_uses()) and resources (their names)
 */
function pg_booking_agenda_with_rooms($row)
{
    if ($row && !isset($row['rooms']) && ((int) ($row['took_resources'] ?? 1) === 1)) {
        $rooms = pg_booking_resource_uses(array($row['id']))[(int) $row['id']] ?? array();

        if ($rooms) {
            $row['rooms'] = $rooms;
            $row['resources'] = implode(', ', array_column($rooms, 'name'));
        }
    }

    return $row;
}

/**
 * A service as pg_booking_agenda_free_slots() reads it for a day, with its
 * needs read already, so the times and what they would take
 * (pg_booking_agenda_takes()) come from one reading.
 *
 * @param array  $service pg_booking_agenda_services()'s row
 * @param string $day     'YYYY-MM-DD'
 * @param int    $now
 * @param int    $except  a booking whose own rooms are not busy
 * @return array the service; one with needs has room_names (id => name)
 */
function pg_booking_agenda_service_on($service, $day, $now, $except = 0)
{
    if ((int) ($service['needs_resources'] ?? 0) !== 1) {
        return $service;
    }

    $from = pg_booking_wall_time($day, '00:00', new DateTimeZone(date_default_timezone_get()));
    $all = pg_booking_resources();
    $service = pg_booking_service_with_needs($service, $from - 86400, $from + (2 * 86400), $now, $except, $all);
    $service['room_names'] = array_column($all, 'name', 'id');
    // Its needs are in it: the free times do not read them again.
    $service['needs_resources'] = 0;

    return $service;
}

/**
 * What a booking would take at each of the times offered.
 *
 * @param array $service pg_booking_agenda_service_on()
 * @param int[] $starts
 * @param int[] $had     what the booking has, which it keeps where that is free
 * @return array start => names, in the list's order; empty without needs
 */
function pg_booking_agenda_takes($service, $starts, $had = array())
{
    if (empty($service['needs'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');
    $takes = array();

    foreach ((array) $starts as $start) {
        $ids = (array) pg_booking_resource_choose($service['needs'], $had, $service['needs_busy'], $start, $service, false);
        $takes[(int) $start] = implode(', ', array_intersect_key($service['room_names'], array_flip($ids)));
    }

    return $takes;
}

/**
 * The labels of the free times with what each would take, where that is not
 * the same as $same.
 *
 * @param string[] $labels pg_booking_agenda_slot_labels()
 * @param string[] $takes  pg_booking_agenda_takes()
 * @param string   $same   names that go without saying
 * @return string[] start => text
 */
function pg_booking_agenda_takes_labels($labels, $takes, $same)
{
    foreach ($labels as $start => $label) {
        if ((($takes[$start] ?? '') !== '') && ($takes[$start] !== $same)) {
            $labels[$start] = $label . ' · ' . $takes[$start];
        }
    }

    return $labels;
}

/**
 * Why a time that was chosen is not free any more: its staff member is, but
 * no room or device, or the time itself is taken.
 *
 * @param array    $service pg_booking_agenda_services()'s row
 * @param array    $taker   the staff member's row
 * @param string   $day     'YYYY-MM-DD'
 * @param int      $start
 * @param int      $now
 * @param int      $except  the booking being moved
 * @return string
 */
function pg_booking_agenda_taken_text($service, $taker, $day, $start, $now, $except = 0)
{
    $needs = (int) ($service['needs_resources'] ?? 0) === 1;

    if ($needs && in_array((int) $start, pg_booking_agenda_free_slots(array('needs_resources' => 0) + $service, $taker, $day, $now, $except, array((int) $start)), true)) {
        return lang('The room or device for this time has just been taken. Choose another time.');
    }

    return lang('This time has just been taken. Choose another one.');
}

/**
 * Whether staff may choose other rooms for a booking (pure): it has its time,
 * and that is not over.
 *
 * @param array $booking a bookings row
 * @param int   $now
 * @return bool
 */
function pg_booking_agenda_rooms_open($booking, $now)
{
    return in_array((string) $booking['status'], array('requested', 'confirmed'), true)
        && isset($booking['slot_at'])
        && ((int) $now < (int) $booking['end_at']);
}

/**
 * The needs of an existing booking's service with what may be chosen for
 * each at the booking's time, or what is left of it: the free ones of the group, and the first
 * one it has of it. Pure but for lang().
 *
 * @param array $service   with needs and needs_busy, as long as the booking
 * @param array $rooms     what the booking has: rows with id, name
 * @param array $resources pg_booking_resources() by id
 * @param int   $start
 * @return array needs (group => array(had, options id => label, others:
 *               whether the group has more than the one it has)), rest (names
 *               of what it has beside them)
 */
function pg_booking_agenda_need_choices($service, $rooms, $resources, $start)
{
    $names = array_column($rooms, 'name', 'id');
    $needs = array();

    foreach ((array) ($service['needs'] ?? array()) as $group => $ids) {
        $had = (int) current(array_intersect($ids, array_keys($names)));
        $options = ($had === 0) ? array(0 => lang('None taken')) : array();

        unset($names[$had]);

        foreach ($ids as $id) {
            $free = !isset($names[$id]) && isset($service['needs_busy'][$id]) && !pg_booking_overlaps($start, $service, $service['needs_busy'][$id]);

            if (isset($resources[$id]) && ($free || ($id === $had))) {
                $label = pg_booking_agenda_room_label($resources[$id]);
                $options[$id] = in_array($label, $options, true) ? $label . ' #' . $id : $label;
            }
        }

        $needs[$group] = array('had' => $had, 'options' => $options, 'others' => count($ids) > 1);
    }

    return array('needs' => $needs, 'rest' => array_values($names));
}

/**
 * pg_booking_agenda_need_choices() of a booking, read now. One that may not
 * change its rooms has all of them in rest.
 *
 * @param array      $booking   pg_booking_agenda_with_rooms()
 * @param array|null $service   its booking_services row
 * @param array      $resources pg_booking_resources() by id
 * @param int        $now
 * @return array needs, rest
 */
function pg_booking_agenda_booking_needs($booking, $service, $resources, $now)
{
    $rest = array('start' => (int) $booking['start_at'], 'service' => array());

    if (pg_booking_agenda_rooms_open($booking, $now) && ((int) ($service['needs_resources'] ?? 0) === 1)) {
        $service = pg_booking_service_with_needs(pg_booking_service_as_booked($service, $booking), (int) $booking['start_at'], (int) $booking['end_at'], $now, (int) $booking['id'], $resources);
        $rest = pg_booking_service_rest($service, (int) $booking['start_at'], $now);
    }

    return pg_booking_agenda_need_choices($rest['service'], $booking['rooms'] ?? array(), $resources, $rest['start']);
}

/**
 * The rooms posted for a booking that are not the ones it has, and those of
 * them that are not free any more. Pure.
 *
 * @param array $needs  needs of pg_booking_agenda_booking_needs()
 * @param array $posted group => resource id
 * @return array chosen (group => id), gone (groups)
 */
function pg_booking_agenda_rooms_chosen($needs, $posted)
{
    $chosen = array();
    $gone = array();

    foreach ($needs as $group => $need) {
        $id = (int) ($posted[$group] ?? 0);

        if (($id > 0) && ($id !== $need['had'])) {
            $chosen[$group] = $id;

            if (!isset($need['options'][$id])) {
                $gone[] = $group;
            }
        }
    }

    return array('chosen' => $chosen, 'gone' => $gone);
}

/**
 * What a move changed of a booking's rooms and devices, '' when nothing.
 *
 * @param string $before the names before
 * @param string $after  the names after
 * @return string
 */
function pg_booking_agenda_rooms_moved_text($before, $after)
{
    if ((string) $before === (string) $after) {
        return '';
    }

    if ((string) $before === '') {
        return lang(array('string' => 'The booking now takes {var:1}.', 'vars' => (string) $after));
    }

    return ((string) $after === '')
        ? lang(array('string' => 'The booking no longer takes {var:1}.', 'vars' => (string) $before))
        : lang(array('string' => 'The booking now takes {var:1} instead of {var:2}.', 'vars' => array((string) $after, (string) $before)));
}
