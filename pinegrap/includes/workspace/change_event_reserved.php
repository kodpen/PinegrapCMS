<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a proposed change that deletes or moves a calendar event
 * others have reserved: the places its card names, in the words the event
 * screen (edit_calendar_event.php) uses for the same act. Loaded by the
 * functions of changes.php that meet such a change.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

/**
 * Whether a change is one the people who reserved would have to hear of: the
 * event is deleted, or its start, end, all-day mark or place becomes another.
 * Pure.
 *
 * @param string     $action create, update or delete
 * @param array|null $record calendar_events row as stored
 * @param array      $values field => new value
 * @return bool
 */
function ws_change_event_reserved_touched($action, $record, $values)
{
    if (!is_array($record)) {
        return false;
    }

    if ($action !== 'update') {
        return $action === 'delete';
    }

    return (ws_change_calendar_event_move($record, $values) !== null)
        || (isset($values['all_day']) && ((bool) $values['all_day'] !== ((int) $record['all_day'] === 1)))
        || (isset($values['location']) && ((string) $values['location'] !== (string) $record['location']));
}

/**
 * How many reserved places on dates still to come a waiting change touches.
 *
 * @param string $action
 * @param int    $event_id
 * @param array  $values field => new value
 * @return int
 */
function ws_change_event_reserved_places($action, $event_id, $values)
{
    $record = db_item("SELECT id, start_time, end_time, all_day, location FROM calendar_events WHERE id = '" . (int) $event_id . "'");

    return ws_change_event_reserved_touched($action, $record, $values) ? pg_calendar_event_places_reserved($event_id) : 0;
}

/**
 * A card's warning with the reserved places after what it says already. Pure.
 *
 * @param string $warning
 * @param int    $places
 * @return string
 */
function ws_change_event_reserved_said($warning, $places)
{
    return trim($warning . ' ' . pg_calendar_event_reserved_text($places));
}
