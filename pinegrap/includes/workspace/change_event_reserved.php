<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a proposed change that deletes or moves a calendar event
 * others have reserved: the places its card names and the person's choice to
 * tell those who reserved, in the words and through the functions the event
 * screen (edit_calendar_event.php) uses for the same act. The choice
 * 'notify_reserved' of the kind calendar_event (change_choices.php).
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
 * The sentences of a waiting change that touches reserved places, while the
 * people are not told and while they are; null when nobody has reserved.
 *
 * @param string $action
 * @param int    $event_id
 * @param array  $values field => new value
 * @return array|null off, on
 */
function ws_change_event_reserved_shows($action, $event_id, $values)
{
    $record = db_item("SELECT id, start_time, end_time, all_day, location FROM calendar_events WHERE id = '" . (int) $event_id . "'");
    $places = ws_change_event_reserved_touched($action, $record, $values) ? pg_calendar_event_places_reserved($event_id) : 0;

    if ($places <= 0) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_text.php');

    return array('off' => pg_calendar_event_reserved_text($places), 'on' => pg_calendar_event_reserved_text($places, true, pg_calendar_event_texts_on()));
}

/**
 * "Notify the people who reserved", set: reads who they are and what they
 * know of the event, and tells them once the change is written.
 *
 * @param array  $viewer
 * @param string $action
 * @param int    $event_id
 * @return callable answers how many were told, texted, wait and failed
 */
function ws_change_event_reserved_starts($viewer, $action, $event_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');

    $before = pg_calendar_event_notice_before($event_id, true);

    return function () use ($before, $viewer) {
        $sent = pg_calendar_event_notice_send($before, ws_change_event_saver($viewer)['username']);

        // Counts alone: those who are left are named to nobody here.
        return array_map('intval', array_intersect_key($sent, array('people' => 1, 'told' => 1, 'texted' => 1, 'waiting' => 1, 'failed' => 1)));
    };
}

/**
 * What came of the choice, in the event screen's words. Names nobody.
 *
 * @param bool  $set
 * @param array $facts ws_change_event_reserved_starts()
 * @return string
 */
function ws_change_event_reserved_said($set, $facts)
{
    if (!$set) {
        return lang('The people who reserved were not told.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');

    $words = pg_calendar_event_notice_words(0, true, true, $facts + array('people' => 0, 'told' => 0, 'texted' => 0, 'waiting' => 0, 'failed' => 0));
    $lines = array_merge($words['notices'], $words['warnings']);

    return $lines ? implode(' ', $lines) : lang('None of the people who reserved had to be told.');
}
