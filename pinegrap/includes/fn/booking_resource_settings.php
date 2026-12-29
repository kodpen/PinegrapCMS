<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - Bookings: the rooms and devices as the Rooms and equipment
 * row posts them, what a service needs as its drawer posts it, their lines of
 * state, and the writes of both. The rules of what is free are in
 * booking_resources.php; this file is loaded, after that one, by the Bookings
 * pane and its save, the Site API's writes of both and an assistant's
 * proposals.
 *
 * What the screen posts:
 *   booking_resource[<id>|new][name], [enabled], [customer_sees], and the days
 *       out of use as rows [x_from][], [x_to][], [x_open][], [x_close][];
 *       new has [count] too, how many of them to add, and [order], the place
 *       in the list after the last one (pg_booking_resources_added())
 *   booking_resource_order              every id in the list's order
 *   booking_need[<service id>|new][seen]
 *   booking_need[<service id>|new][<n>][]   the resources of one need; each
 *       need posts a 0 of its own, so one with nothing chosen is still told
 *
 * A drawer posts only once it was opened: a resource or a service that is not
 * in the post was not looked at and stays as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// need_group is a TINYINT; far fewer needs than it holds are of use.
const PG_BOOKING_NEEDS_MAX = 100;

// The most rooms or devices "How many" adds in one save; the next save goes on.
const PG_BOOKING_RESOURCES_AT_ONCE = 100;

/**
 * The id of a room's or device's drawer in the Bookings pane: its id, or
 * 'new' for the add drawer.
 *
 * @param int|string $key
 * @return string
 */
function pg_booking_resource_drawer($key)
{
    return 'pgset-booking-resource-' . $key;
}

/**
 * The line of state of the Rooms and equipment row: how many there are and
 * how many are off.
 *
 * @param array $resources rows of booking_resources
 * @return string
 */
function pg_booking_resources_fold_line($resources)
{
    $count = count($resources);

    if ($count === 0) {
        return lang('No room or device yet');
    }

    $off = count(array_filter($resources, function ($resource) {
        return empty($resource['enabled']);
    }));

    $line = ($count === 1) ? lang('1 room or device') : lang(array('string' => '{var:1} rooms or devices', 'vars' => $count));

    return ($off > 0) ? $line . ' · ' . lang(array('string' => '{var:1} switched off', 'vars' => $off)) : $line;
}

/**
 * A room's or device's line in its row: whether it can be booked, whether the
 * customer reads its name, and its days out of use still ahead.
 *
 * @param array  $resource a row of booking_resources
 * @param string $today    'YYYY-MM-DD'
 * @return string
 */
function pg_booking_resource_line($resource, $today)
{
    $parts = array(!empty($resource['enabled']) ? lang('Can be booked') : lang('Switched off'));

    if (!empty($resource['customer_sees'])) {
        $parts[] = lang('named to the customer');
    }

    $days = count(pg_booking_resource_days_ahead($resource['exceptions'] ?? null, $today));

    if ($days === 1) {
        $parts[] = lang('1 day out of use');
    } elseif ($days > 1) {
        $parts[] = lang(array('string' => '{var:1} days out of use', 'vars' => $days));
    }

    return implode(' · ', $parts);
}

/**
 * The days out of use from today on. Pure.
 *
 * @param mixed  $exceptions booking_resources.exceptions, JSON text or array
 * @param string $today      'YYYY-MM-DD'
 * @return array as pg_booking_exceptions_clean()
 */
function pg_booking_resource_days_ahead($exceptions, $today)
{
    $ahead = array();

    foreach (pg_booking_exceptions_clean($exceptions) as $day => $ranges) {
        if ((string) $day >= $today) {
            $ahead[$day] = $ranges;
        }
    }

    return $ahead;
}

/**
 * Names for several rooms or devices of one kind: the name with the first
 * numbers no other one has, "Desk 1" to "Desk 40", and on from 41 the next
 * time. A name that ends in a number counts from it ("Room 101"), its leading
 * zeros kept. One alone keeps its name while it is free. Pure.
 *
 * @param string $name
 * @param int    $count
 * @param array  $taken lower-case names in use, as keys
 * @return string[] none longer than the column's 100 characters
 */
function pg_booking_resource_names($name, $count, $taken)
{
    $name = trim((string) $name);

    if (($count <= 1) && !isset($taken[mb_strtolower($name, 'UTF-8')])) {
        return array($name);
    }

    $number = ($count <= 1) ? 2 : 1;
    $digits = 1;

    if (preg_match('/^(.*\D)(\d{1,6})$/su', $name, $match) === 1) {
        $name = $match[1];
        $number = (int) $match[2];
        $digits = strlen($match[2]);
    } else {
        $name .= ' ';
    }

    // Room for the number, however far it counts.
    if (mb_strlen($name, 'UTF-8') > 93) {
        $name = rtrim(mb_substr($name, 0, 92, 'UTF-8')) . ' ';
    }

    $names = array();

    while (count($names) < $count) {

        $next = $name . str_pad((string) $number++, $digits, '0', STR_PAD_LEFT);

        if (!isset($taken[mb_strtolower($next, 'UTF-8')])) {
            $names[] = $next;
        }
    }

    return $names;
}

/**
 * Whether the posted new rooms or devices stand already: the same names and
 * values from the place in the list the add drawer was drawn with. So a form
 * whose answer was lost adds nothing when it is sent again, and one drawn
 * since, with the next place, does. Pure.
 *
 * @param array  $row    name, enabled, customer_sees, exceptions
 * @param int    $count  how many are added
 * @param mixed  $order  the posted place; none is never a form sent again
 * @param array  $stored rows of booking_resources
 * @param string $today  'YYYY-MM-DD' in the site's zone
 * @return bool
 */
function pg_booking_resources_added($row, $count, $order, $stored, $today)
{
    $order = filter_var($order, FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));

    if (($order === false) || ($row['name'] === '')) {
        return false;
    }

    $before = array();
    $standing = array();

    foreach ($stored as $resource) {
        if ((int) $resource['sort_order'] < $order) {
            $before[mb_strtolower((string) $resource['name'], 'UTF-8')] = true;
        } else {
            $standing[(int) $resource['sort_order']] = $resource;
        }
    }

    foreach (($count > 1) ? pg_booking_resource_names($row['name'], $count, $before) : array($row['name']) as $place => $name) {

        $resource = $standing[$order + $place] ?? null;

        if (($resource === null)
            || ($name !== (string) $resource['name'])
            || ($row['enabled'] !== (int) $resource['enabled'])
            || ($row['customer_sees'] !== (int) $resource['customer_sees'])
            || ($row['exceptions'] !== pg_booking_resource_days_ahead($resource['exceptions'], $today))) {
            return false;
        }
    }

    return true;
}

/**
 * The posted rooms and devices, checked: which rows to write and which boxes
 * are wrong. A name is needed and stands once in the list, whatever its case,
 * against the rows of this post as they will be and the others as they are; a
 * name that stood twice before and is not touched refuses nothing. Pure.
 *
 * @param mixed  $posted booking_resource of the post
 * @param array  $stored rows of booking_resources
 * @param string $today  'YYYY-MM-DD' in the site's zone
 * @param bool   $adding the add drawer's own Save was pressed, so its empty
 *                       name is refused instead of passed over
 * @return array rows => id => columns of the rows that changed, new => columns
 *               or null, with names => the list of names when several are
 *               added, errors => list of array(key, box, reason), reason one
 *               of name, twice, count, days, long, unknown
 */
function pg_booking_resources_checked($posted, $stored, $today, $adding = false)
{
    $known = array_column($stored, null, 'id');
    $answer = array('rows' => array(), 'new' => null, 'errors' => array());
    $values = array();
    $count = 1;

    foreach ((is_array($posted) ? $posted : array()) as $key => $row) {

        $key = (string) $key;
        $row = is_array($row) ? $row : array();

        if (($key !== 'new') && !isset($known[$key])) {
            $answer['errors'][] = array($key, 'name', 'unknown');
            continue;
        }

        $days = pg_booking_settings_exceptions_from_rows($row['x_from'] ?? array(), $row['x_to'] ?? array(), $row['x_open'] ?? array(), $row['x_close'] ?? array(), $today);
        $name = pg_booking_settings_plain($row['name'] ?? '', 100);

        // The add drawer opened and left empty adds nothing.
        if (($key === 'new') && ($name === '') && !$adding && !$days['exceptions'] && !$days['bad'] && !$days['long']) {
            continue;
        }

        if ($name === '') {
            $answer['errors'][] = array($key, 'name', 'name');
        }

        if (($key === 'new') && isset($row['count'])) {

            $count = filter_var($row['count'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 1, 'max_range' => PG_BOOKING_RESOURCES_AT_ONCE)));

            if ($count === false) {
                $answer['errors'][] = array($key, 'count', 'count');
                $count = 1;
            }
        }

        if ($days['bad'] || $days['long']) {
            $answer['errors'][] = array($key, 'x_from', $days['bad'] ? 'days' : 'long');
        }

        $values[$key] = array(
            'name'          => $name,
            'enabled'       => !empty($row['enabled']) ? 1 : 0,
            'customer_sees' => !empty($row['customer_sees']) ? 1 : 0,
            'exceptions'    => $days['exceptions'],
        );
    }

    $fold = function ($name) {
        return mb_strtolower($name, 'UTF-8');
    };

    if (isset($values['new']) && pg_booking_resources_added($values['new'], $count, $posted['new']['order'] ?? null, $stored, $today)) {
        unset($values['new']);
    }

    // The names that stay, then each changed one against those before it.
    $taken = array();

    foreach ($known as $id => $resource) {
        if (!isset($values[$id]) || ($values[$id]['name'] === (string) $resource['name'])) {
            $taken[$fold((string) $resource['name'])] = true;
        }
    }

    foreach ($values as $key => $row) {

        // Several take the numbers that are left once every other name stands.
        if (($row['name'] === '') || (($key === 'new') && ($count > 1)) || (isset($known[$key]) && ($row['name'] === (string) $known[$key]['name']))) {
            continue;
        }

        if (isset($taken[$fold($row['name'])])) {
            $answer['errors'][] = array((string) $key, 'name', 'twice');
        }

        $taken[$fold($row['name'])] = true;
    }

    foreach ($values as $key => $row) {

        if ($key === 'new') {
            $answer['new'] = $row + ((($count > 1) && ($row['name'] !== '')) ? array('names' => pg_booking_resource_names($row['name'], $count, $taken)) : array());
        } elseif (($row['name'] !== (string) $known[$key]['name'])
            || ($row['enabled'] !== (int) $known[$key]['enabled'])
            || ($row['customer_sees'] !== (int) $known[$key]['customer_sees'])
            || ($row['exceptions'] !== pg_booking_resource_days_ahead($known[$key]['exceptions'], $today))) {
            $answer['rows'][(int) $key] = $row;
        }
    }

    return $answer;
}

/**
 * What a refused room or device is told, for the screen, the Site API and a
 * proposed change alike.
 *
 * @param string $reason of pg_booking_resources_checked()
 * @return string plain text
 */
function pg_booking_resource_refusal_text($reason)
{
    $texts = array(
        'name'    => lang('Type a name for the room or device.'),
        'twice'   => lang('Another room or device has this name: give each its own.'),
        'count'   => lang(array('string' => 'Type how many to add, from 1 to {var:1}.', 'vars' => PG_BOOKING_RESOURCES_AT_ONCE)),
        'unknown' => lang('This room or device is no longer there. Open Bookings again.'),
        'days'    => lang('A row of the days out of use is not right: the first day must be a date, the last day not before it, and the hours must end after they start.'),
        'long'    => lang('A row of the days out of use covers a year at most. Split a longer time into rows of up to a year, or switch off Can be booked.'),
    );

    return $texts[$reason];
}

/**
 * What a refused need is told, as pg_booking_resource_refusal_text().
 *
 * @param string $reason of pg_booking_needs_checked(), or 'alone' for a
 *                       service of pg_booking_needs_missing()
 * @param string $name   the resource it is about
 * @return string plain text
 */
function pg_booking_need_refusal_text($reason, $name = '')
{
    switch ($reason) {
        case 'empty':
            return lang('Choose at least one room or device, or remove this need.');

        case 'twice':
            return lang(array('string' => '{var:1} stands in two needs of this service: leave it in one.', 'vars' => $name));

        case 'many':
            return lang(array('string' => 'A service has {var:1} needs at most.', 'vars' => PG_BOOKING_NEEDS_MAX));

        case 'alone':
            return lang('A service no staff member takes needs a room or device: add one under Needs, or let staff members take it.');
    }

    return pg_booking_resource_refusal_text('unknown');
}

/**
 * The places in the list after Move up or Move down: only the rows whose
 * place changes. Ids that are no resource are passed over, a resource the
 * post does not name (added meanwhile) goes last. Pure.
 *
 * @param mixed $posted booking_resource_order of the post, ids with commas
 * @param array $stored rows of booking_resources in the list's order
 * @return array id => sort_order
 */
function pg_booking_resources_places($posted, $stored)
{
    $ids = array_map('intval', array_column($stored, 'id'));
    $asked = array_map('intval', explode(',', is_scalar($posted) ? (string) $posted : ''));
    $order = array_values(array_unique(array_merge(array_intersect($asked, $ids), $ids)));

    if ($order === $ids) {
        return array();
    }

    $places = array();
    $stands = array_column($stored, 'sort_order', 'id');

    foreach ($order as $place => $id) {
        if ((int) $stands[$id] !== $place) {
            $places[$id] = $place;
        }
    }

    return $places;
}

/**
 * The posted needs, checked: the services whose needs change and which boxes
 * are wrong. Every chosen id is a resource, every need has one chosen, and a
 * resource stands in one need of a service. Pure.
 *
 * @param mixed $posted    booking_need of the post
 * @param int[] $services  the ids of the services there are
 * @param array $needs     stored needs, as pg_booking_service_needs()
 * @param array $resources rows of booking_resources
 * @return array needs => service id or 'new' => list of resource id lists,
 *               those that differ from what is stored alone;
 *               errors => list of array(service key, need key, reason, name),
 *               reason one of empty, unknown, twice, many
 */
function pg_booking_needs_checked($posted, $services, $needs, $resources)
{
    $names = array_column($resources, 'name', 'id');
    $answer = array('needs' => array(), 'errors' => array());

    foreach ((is_array($posted) ? $posted : array()) as $service_id => $rows) {

        $service_id = (string) $service_id;

        if (!is_array($rows) || empty($rows['seen']) || (($service_id !== 'new') && !in_array($service_id, array_map('strval', $services), true))) {
            continue;
        }

        unset($rows['seen']);

        $list = array();
        $stands = array();

        foreach ($rows as $key => $ids) {

            // The need's own 0 says it was drawn; it is no choice.
            $chosen = array_values(array_unique(array_filter(is_array($ids) ? $ids : array(), function ($id) {
                return is_scalar($id) && !in_array((string) $id, array('', '0'), true);
            })));

            if (!$chosen) {
                $answer['errors'][] = array($service_id, (string) $key, 'empty', '');
            }

            foreach ($chosen as $id) {
                if (!isset($names[(string) $id])) {
                    $answer['errors'][] = array($service_id, (string) $key, 'unknown', '');
                    break;
                }

                if (isset($stands[(string) $id])) {
                    $answer['errors'][] = array($service_id, (string) $key, 'twice', (string) $names[(string) $id]);
                    break;
                }

                $stands[(string) $id] = true;
            }

            $list[] = array_map('intval', $chosen);
        }

        if (count($list) > PG_BOOKING_NEEDS_MAX) {
            $answer['errors'][] = array($service_id, (string) $key, 'many', '');
        }

        if (pg_booking_needs_sorted($list) !== pg_booking_needs_sorted($needs[(int) $service_id] ?? array())) {
            $answer['needs'][$service_id] = $list;
        }
    }

    return $answer;
}

/**
 * The services that no staff member takes and that would be left without a
 * need: nothing would then say when they are free. Pure.
 *
 * @param array $unstaffed service ids, and 'new' (pg_booking_settings_unstaffed())
 * @param array $changed   the needs being saved, as pg_booking_needs_checked()
 * @param array $needs     stored needs, as pg_booking_service_needs()
 * @return array of $unstaffed
 */
function pg_booking_needs_missing($unstaffed, $changed, $needs)
{
    return array_values(array_filter($unstaffed, function ($id) use ($changed, $needs) {
        return empty($changed[$id] ?? ($needs[$id] ?? array()));
    }));
}

/**
 * Whether a posted service has a resource chosen in any of its needs. Pure.
 *
 * @param mixed $rows booking_need[<service>] of the post
 * @return bool
 */
function pg_booking_needs_any($rows)
{
    foreach ((is_array($rows) ? $rows : array()) as $key => $ids) {
        if (($key !== 'seen') && is_array($ids) && array_diff(array_filter($ids, 'is_scalar'), array('', '0'))) {
            return true;
        }
    }

    return false;
}

/**
 * Needs in one shape, to compare them: numbered from 0, each one's resources
 * ascending. Pure.
 *
 * @param array $groups resource id lists
 * @return array
 */
function pg_booking_needs_sorted($groups)
{
    return array_map(function ($ids) {
        sort($ids);

        return $ids;
    }, array_values($groups));
}

/**
 * The resources of the first need no resource that is on can meet, so the
 * service is not offered. Pure.
 *
 * @param array $groups    one service's needs, as pg_booking_service_needs()
 * @param array $resources rows of booking_resources
 * @return string[]|null their names (empty when none of them is left); null
 *                       when every need can be met
 */
function pg_booking_needs_unmet($groups, $resources)
{
    $known = array_column($resources, null, 'id');

    foreach ($groups as $ids) {

        $names = array();

        foreach ($ids as $id) {

            if (!isset($known[$id])) {
                continue;
            }

            if (!empty($known[$id]['enabled'])) {
                continue 2;
            }

            $names[] = (string) $known[$id]['name'];
        }

        return $names;
    }

    return null;
}

/**
 * Write the rooms and devices: the changed rows, the new ones at the end of
 * the list, and the places that changed. Runs after the check.
 *
 * @param array      $rows   id => columns, as pg_booking_resources_checked()
 * @param array|null $new    columns of the one to add; names => the names of
 *                           several that share them
 * @param array      $places id => sort_order, as pg_booking_resources_places()
 * @param int        $now
 * @return bool false when a write failed
 */
function pg_booking_resources_save($rows, $new, $places, $now)
{
    $written = true;

    foreach ($rows as $id => $row) {
        $written = db_q("UPDATE booking_resources SET name = ?, enabled = ?, customer_sees = ?, exceptions = ?, updated_at = ? WHERE id = ?",
            array($row['name'], $row['enabled'], $row['customer_sees'], json_encode((object) $row['exceptions']), (int) $now, (int) $id)) && $written;
    }

    foreach ($places as $id => $place) {
        $written = db_q("UPDATE booking_resources SET sort_order = ?, updated_at = ? WHERE id = ?", array((int) $place, (int) $now, (int) $id)) && $written;
    }

    if ($new !== null) {
        $last = (int) db_value("SELECT COALESCE(MAX(sort_order) + 1, 0) FROM booking_resources");
        $values = array();

        foreach (($new['names'] ?? array($new['name'])) as $place => $name) {
            array_push($values, $name, $new['enabled'], $new['customer_sees'], min(65535, $last + $place), json_encode((object) $new['exceptions']), (int) $now, (int) $now);
        }

        $written = db_q("INSERT INTO booking_resources (name, enabled, customer_sees, sort_order, exceptions, created_at, updated_at) VALUES "
            . implode(', ', array_fill(0, (int) (count($values) / 7), '(?, ?, ?, ?, ?, ?, ?)')), $values) && $written;
    }

    return $written;
}

/**
 * How many of the bookings in a room or device a save leaves standing where
 * it can no longer be used: all of them when it is switched off, else those
 * that meet a time it was not out of use at before. Pure.
 *
 * @param array        $before its booking_resources row
 * @param array        $after  enabled and exceptions of the save
 * @param array        $rows   its bookings: start_at, end_at
 * @param DateTimeZone $zone
 * @return int
 */
function pg_booking_resource_left_in($before, $after, $rows, $zone)
{
    if (empty($after['enabled'])) {
        return empty($before['enabled']) ? 0 : count($rows);
    }

    $was = pg_booking_resource_closed($before['exceptions'], $zone);
    $closed = pg_booking_resource_closed($after['exceptions'], $zone);
    $meets = function ($row, $ranges) {
        foreach ($ranges as $range) {
            if (((int) $row['start_at'] < $range[1]) && ((int) $row['end_at'] > $range[0])) {
                return true;
            }
        }

        return false;
    };

    return count(array_filter($rows, function ($row) use ($was, $closed, $meets) {
        return $meets($row, $closed) && !$meets($row, $was);
    }));
}

/**
 * What a save that took rooms or devices out of use leaves standing, one
 * sentence for each with bookings ahead at such a time; plain text.
 *
 * @param array $stored rows of booking_resources before the save
 * @param array $rows   the rows written, as pg_booking_resources_checked()
 * @param int   $now
 * @return string[]
 */
function pg_booking_resources_left_warnings($stored, $rows, $now)
{
    $zone = new DateTimeZone(date_default_timezone_get());
    $stored = array_column($stored, null, 'id');
    $warnings = array();

    foreach ($rows as $id => $row) {
        $booked = (array) db_items("SELECT start_at, end_at FROM bookings
            WHERE bookings.status IN ('requested', 'confirmed') AND bookings.end_at > '" . (int) $now . "' AND " . pg_booking_took_one_sql($id));
        $count = pg_booking_resource_left_in($stored[$id], $row, $booked, $zone);

        if ($count > 0) {
            $warnings[] = lang(array(
                'string' => 'Bookings already made in {var:1} for a time it can no longer be used: {var:2}. They still stand and the customers were told nothing: look at them in Bookings.',
                'vars'   => array($row['name'], pg_format_number($count, 0)),
            ));
        }
    }

    return $warnings;
}

/**
 * Add rooms or devices of one kind beside those there are, in use and seen by
 * the customer; a name in use is numbered on.
 *
 * @param string $name
 * @param int    $count
 * @param int    $now
 * @return int[] their ids in order, none when they could not all be written
 */
function pg_booking_resources_add($name, $count, $now)
{
    $taken = array();

    foreach ((array) db_values("SELECT name FROM booking_resources") as $other) {
        $taken[mb_strtolower((string) $other, 'UTF-8')] = true;
    }

    $names = pg_booking_resource_names($name, $count, $taken);

    if (!pg_booking_resources_save(array(), array('names' => $names, 'enabled' => 1, 'customer_sees' => 1, 'exceptions' => array()), array(), $now)) {
        return array();
    }

    $ids = array_map('intval', (array) db_values("SELECT id FROM booking_resources WHERE name IN ('" . implode("','", array_map('e', $names)) . "') ORDER BY sort_order, id"));

    return (count($ids) === count($names)) ? $ids : array();
}

/**
 * Write what one service needs: the rows that are gone deleted, the new and
 * the moved ones written, in one transaction, so no reader finds the service
 * without a need it keeps.
 *
 * @param int   $service_id
 * @param array $list       resource id lists, as pg_booking_needs_checked()
 * @return bool false when a write failed; the needs are then as they were
 */
function pg_booking_needs_save($service_id, $list)
{
    $service_id = (int) $service_id;
    $rows = array();

    foreach ($list as $group => $ids) {
        foreach ($ids as $id) {
            $rows[(int) $id] = (int) $group;
        }
    }

    if (($service_id <= 0) || !db_q("START TRANSACTION")) {
        return false;
    }

    $keep = $rows ? " AND resource_id NOT IN (" . implode(',', array_keys($rows)) . ")" : '';
    $written = (bool) db_q("DELETE FROM booking_service_resources WHERE service_id = ?" . $keep, array($service_id));

    foreach ($rows as $id => $group) {
        $written = $written && db_q("INSERT INTO booking_service_resources (service_id, resource_id, need_group) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE need_group = VALUES(need_group)", array($service_id, $id, $group));
    }

    if (!$written || !db_q("COMMIT")) {
        db_q("ROLLBACK");

        return false;
    }

    return true;
}

/**
 * The id of the service this save just added, for its needs.
 *
 * @param string $name
 * @param int    $now  the save's time
 * @return int 0 when it was not added
 */
function pg_booking_needs_new_service($name, $now)
{
    return (int) db_value("SELECT MAX(id) FROM booking_services WHERE name = '" . e($name) . "' AND created_at = '" . (int) $now . "'");
}

/**
 * The stored service a posted new one is already, 0 when it is none: the same
 * values on the same place of the order. The add drawer carries the place
 * after the last service, so a form drawn once that service stands has the
 * next one, and the same service wanted twice is added twice. Pure.
 *
 * @param array $values the new one's columns (as pg_booking_settings_service_clean() values)
 * @param array $known  id => stored row (pg_booking_settings_services())
 * @return int
 */
function pg_booking_settings_service_added($values, $known)
{
    foreach ($known as $id => $row) {
        if (!pg_booking_settings_services_to_write(array($id => $values), array($id => $row))) {
            return (int) $id;
        }
    }

    return 0;
}

/**
 * The posted services whose values differ from the stored ones: every drawer
 * is posted with each save, and only these are written. Pure.
 *
 * @param array $rows  id => columns (as pg_booking_settings_service_clean() values)
 * @param array $known id => stored row (pg_booking_settings_services())
 * @return array the changed ones of $rows
 */
function pg_booking_settings_services_to_write($rows, $known)
{
    return array_filter($rows, function ($values, $id) use ($known) {

        foreach ($values as $column => $value) {
            if ((string) ($known[$id][$column] ?? '') !== (string) $value) {
                return true;
            }
        }

        return false;
    }, ARRAY_FILTER_USE_BOTH);
}
