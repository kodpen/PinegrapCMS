<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - the calendar events: the name, the descriptions,
 * the place and the reservation's words of the events a visitor can still
 * find. Only the events of calendars a translatable page shows are read, by
 * a calendar widget placed on it or by the classic calendar page types, and
 * only until they are over; what an event over by now left in
 * translation_uses goes with the texts of deleted pages
 * (pg_tr_uses_prune()). Its strings and translations stay.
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
 * The calendars the given widgets and classic calendar pages show. A
 * calendar widget that names no calendar shows every one. Pure.
 *
 * @param array $configs      system_region_config of the placed widgets
 * @param array $calendar_ids the calendars the classic pages name
 * @return int[]|null calendar ids in order, null for every calendar
 */
function pg_tr_calendars_of(array $configs, array $calendar_ids)
{
    $shown = array_map('intval', $calendar_ids);

    foreach ($configs as $config_json) {
        $config = json_decode((string) $config_json, true);

        if (!is_array($config) || !in_array($config['regionType'] ?? '', array('calendar_view', 'calendar_event_view'), true)) {
            continue;
        }

        $named = array_filter(array_map('intval', (isset($config['calendar_ids']) && is_array($config['calendar_ids'])) ? $config['calendar_ids'] : array()));

        if (!$named) {
            return null;
        }

        $shown = array_merge($shown, $named);
    }

    $shown = array_values(array_unique(array_filter($shown)));
    sort($shown);

    return $shown;
}

/**
 * The calendars the translatable pages show, and whether one of those pages
 * draws an event's notes. A widget counts when a page's tree places it, or
 * when a component the page places does (the page's page_ref rows).
 *
 * @param array $page_ids the translatable pages
 * @return array('calendars' => int[]|null, 'notes' => bool); calendars null
 *               for every calendar
 */
function pg_tr_calendars_shown($page_ids)
{
    $page_ids = array_values(array_unique(array_filter(array_map('intval', (array) $page_ids))));
    $shown = array('calendars' => array(), 'notes' => false);

    if (!$page_ids) {
        return $shown;
    }

    $pages = implode(',', $page_ids);
    $configs = array();
    $widgets = (array) db_items("SELECT id, system_region_config, (tree_json LIKE '%\\_\\_event\\_notes%') AS notes
                                 FROM shared_components
                                 WHERE system_region_config LIKE '%\"calendar\\_view\"%' OR system_region_config LIKE '%\"calendar\\_event\\_view\"%'");

    if ($widgets) {
        $index = pg_sw_widget_page_index();
        $referenced = array_map('intval', array_column((array) db_items("SELECT DISTINCT field FROM translation_uses
            WHERE owner_type = 'page_ref' AND node_id = 'shared' AND owner_id IN ($pages)"), 'field'));

        foreach ($widgets as $widget) {
            $placed = in_array((int) $widget['id'], $referenced, true);

            foreach ($placed ? array() : ($index['by_sid'][(int) $widget['id']] ?? array()) as $position) {
                $placed = $placed || in_array((int) $index['pages'][$position]['page_id'], $page_ids, true);
            }

            if ($placed) {
                $configs[] = $widget['system_region_config'];
                $shown['notes'] = $shown['notes'] || !empty($widget['notes']);
            }
        }
    }

    $classic = array();

    foreach (array('calendar view' => 'calendar_views_calendars_xref', 'calendar event view' => 'calendar_event_views_calendars_xref') as $type => $table) {
        foreach ((array) db_items("SELECT DISTINCT x.calendar_id FROM $table x
                                   INNER JOIN page ON page.page_id = x.page_id
                                   WHERE page.page_type = '$type' AND x.page_id IN ($pages)") as $row) {
            $classic[] = $row['calendar_id'];
        }
    }

    $shown['calendars'] = pg_tr_calendars_of($configs, $classic);
    $shown['notes'] = $shown['notes'] || (bool) db_value("SELECT 1 FROM calendar_event_view_pages v
        INNER JOIN page ON page.page_id = v.page_id
        WHERE v.notes = 1 AND page.page_type = 'calendar event view' AND v.page_id IN ($pages) LIMIT 1");

    return $shown;
}

/**
 * The read of the published events of the given calendars that may not be
 * over: those ending today or later, and every repeating one, whose dates
 * pg_tr_calendar_event_open() works out. Pure.
 *
 * @param int[]|null $calendars pg_tr_calendars_of()
 * @param string     $today     YYYY-MM-DD
 * @param int        $event_id  0 for all of them
 * @return string SQL, '' when no calendar is shown
 */
function pg_tr_calendar_events_sql($calendars, $today, $event_id = 0)
{
    if (is_array($calendars) && !$calendars) {
        return '';
    }

    return "SELECT * FROM calendar_events
        WHERE published = '1'
          AND (end_time >= '" . $today . " 00:00:00' OR (recurrence = '1' AND recurrence_number > 0))"
        . (((int) $event_id > 0) ? " AND calendar_events.id = '" . (int) $event_id . "'" : '') . "
          AND EXISTS (SELECT 1 FROM calendar_events_calendars_xref x
                      INNER JOIN calendars ON calendars.id = x.calendar_id
                      WHERE x.calendar_event_id = calendar_events.id"
        . (is_array($calendars) ? ' AND x.calendar_id IN (' . implode(',', array_map('intval', $calendars)) . ')' : '') . ")
        ORDER BY calendar_events.id";
}

/**
 * Whether an event has a date that is not over: its first one, or a repeat
 * its rule still gives (pg_calendar_event_repeat_left()), the removed dates
 * left out. An all day event lasts until the end of its last day. Pure.
 *
 * @param array $event      calendar_events row
 * @param array $exceptions the event's removed occurrence numbers
 * @param int   $now        timestamp
 * @return bool
 */
function pg_tr_calendar_event_open(array $event, array $exceptions, $now)
{
    if ((string) ($event['all_day'] ?? '') === '1') {
        $now = strtotime(date('Y-m-d', (int) $now) . ' 00:00:00');
    }

    $repeats = ((string) ($event['recurrence'] ?? '') === '1');

    if ((strtotime((string) $event['end_time']) >= $now) && (!$repeats || !in_array(0, array_map('intval', $exceptions), true))) {
        return true;
    }

    return pg_calendar_event_repeat_left($event, $exceptions, $now);
}

/**
 * The events in the translation now, or the one with $event_id when it is
 * among them. Null while Calendars is switched off: the pages draw none, and
 * what the store holds is left for the day it is on again.
 *
 * @param array $page_ids the translatable pages
 * @param int   $event_id 0 for all of them
 * @return array|null array('events' => id => calendar_events row, 'notes' => bool)
 */
function pg_tr_calendar_events_open($page_ids, $event_id = 0)
{
    if (!defined('CALENDARS') || !CALENDARS) {
        return null;
    }

    $shown = pg_tr_calendars_shown($page_ids);
    $sql = pg_tr_calendar_events_sql($shown['calendars'], date('Y-m-d'), $event_id);
    $events = array();
    $repeating = array();

    foreach (($sql !== '') ? (array) db_items($sql) : array() as $row) {
        $events[(int) $row['id']] = $row;

        if ((string) $row['recurrence'] === '1') {
            $repeating[] = (int) $row['id'];
        }
    }

    $exceptions = array();

    foreach (array_chunk($repeating, 500) as $chunk) {
        foreach ((array) db_items("SELECT calendar_event_id, recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id IN (" . implode(',', $chunk) . ")") as $row) {
            $exceptions[(int) $row['calendar_event_id']][] = (int) $row['recurrence_number'];
        }
    }

    foreach ($events as $id => $row) {
        if (!pg_tr_calendar_event_open($row, $exceptions[$id] ?? array(), time())) {
            unset($events[$id]);
        }
    }

    return array('events' => $events, 'notes' => $shown['notes']);
}

/**
 * The segments of one event, in the order its page draws them. The place is
 * the one line the pages print (pg_calendar_event_place()); the notes are
 * read where a page draws them, the reservation's words where the event
 * takes reservations. The plain fields are read as text: a "<" is part of
 * them, as on the page. Pure.
 *
 * @param array $row   calendar_events row
 * @param array $rooms the names of its locations, in order
 * @param bool  $notes a page draws the notes
 * @return array
 */
function pg_tr_calendar_event_segments(array $row, array $rooms, $notes)
{
    $row['location'] = pg_calendar_event_place($rooms, $row['location'] ?? '');
    $fields = array_merge(
        array('name', 'short_description', 'full_description', 'location'),
        $notes ? array('notes') : array(),
        !empty($row['reservations']) ? array('reserve_button_label', 'no_remaining_spots_message') : array()
    );
    $position = 0;
    $segments = array();

    foreach ($fields as $field) {
        $value = trim((string) ($row[$field] ?? ''));

        if (in_array($field, array('full_description', 'notes', 'no_remaining_spots_message'), true)) {
            $segments = array_merge($segments, pg_tr_field_segments($field, $value, $position));
            continue;
        }

        $text = pg_tr_normalize($value, 'text');

        if (($text !== '') && pg_tr_translatable($text)) {
            $segments[] = array(
                'hash'     => pg_tr_hash($text, 'text'),
                'text'     => $text,
                'format'   => 'text',
                'node_id'  => 'field',
                'field'    => $field,
                'position' => $position++,
            );
        }
    }

    return $segments;
}

/**
 * Reads the events and replaces the uses of the type, or only those of the
 * event with $event_id (one that is over, unpublished or in no calendar a
 * page shows keeps none).
 *
 * @param int $event_id 0 for all of them
 * @return array('owners' => int, 'segments' => int)
 */
function pg_tr_extract_calendar_events($event_id = 0)
{
    $summary = array('owners' => 0, 'segments' => 0);
    $event_id = (int) $event_id;
    $open = pg_tr_calendar_events_open(array_column(pg_tr_translatable_pages(), 'page_id'), $event_id);

    if ($open === null) {
        return $summary;
    }

    $rooms = array();

    foreach (array_chunk(array_keys($open['events']), 500) as $chunk) {
        foreach ((array) db_items("SELECT x.calendar_event_id, l.name
                                   FROM calendar_events_calendar_event_locations_xref x
                                   INNER JOIN calendar_event_locations l ON l.id = x.calendar_event_location_id
                                   WHERE x.calendar_event_id IN (" . implode(',', $chunk) . ")
                                   ORDER BY l.name") as $row) {
            $rooms[(int) $row['calendar_event_id']][] = $row['name'];
        }
    }

    $by_owner = array();

    foreach ($open['events'] as $id => $row) {
        $by_owner[$id] = pg_tr_calendar_event_segments($row, $rooms[$id] ?? array(), $open['notes']);
    }

    $by_owner = array_filter($by_owner);
    $summary['owners'] = count($by_owner);
    $summary['segments'] = pg_tr_store_owner_type('calendar_event', $by_owner, 'content', array(), ($event_id > 0) ? array($event_id) : null);

    return $summary;
}

/**
 * Lets go of the uses of the events that are over, unpublished, deleted or
 * in no calendar a page shows any more.
 *
 * @param array $page_ids the translatable pages
 * @return int uses removed
 */
function pg_tr_calendar_events_prune($page_ids)
{
    if (!db_value("SELECT 1 FROM translation_uses WHERE owner_type = 'calendar_event' LIMIT 1")) {
        return 0;
    }

    $open = pg_tr_calendar_events_open($page_ids);

    if ($open === null) {
        return 0;
    }

    db("DELETE FROM translation_uses WHERE owner_type = 'calendar_event'"
        . ($open['events'] ? ' AND owner_id NOT IN (' . implode(',', array_keys($open['events'])) . ')' : ''));

    return max(0, (int) mysqli_affected_rows(db::$con));
}
