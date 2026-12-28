<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The names of calendar events where one is chosen or reported by its name. A
 * repeating event has one hour a day, so a film shown twice a day is two
 * events with one name; the names that repeat are told apart by the hour, the
 * first date and the event's number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in_day.php');

/**
 * The events' names, the ones that share a name told apart: by the hour they
 * start at, by the first date too where two start at one hour, by the event's
 * number where that is the same as well. A name that stands alone is left as
 * it is. Pure.
 *
 * @param array    $events event id => row with name
 * @param callable $hour   (event row) => the hour it starts at, as text, ''
 *                         where it has none
 * @param callable $date   (event row) => its first date, as text
 * @return array event id => name
 */
function pg_calendar_event_names(array $events, $hour, $date)
{
    $labels = array_map(function ($event) {
        return (string) $event['name'];
    }, $events);
    $steps = array(
        function ($id) use ($events, $hour) {
            $text = (string) call_user_func($hour, $events[$id]);

            return ($text === '') ? '' : ', ' . $text;
        },
        function ($id) use ($events, $date) {
            return ', ' . call_user_func($date, $events[$id]);
        },
        function ($id) {
            return ' (#' . $id . ')';
        },
    );

    foreach ($steps as $step) {
        $at = array_count_values($labels);

        foreach ($labels as $id => $label) {
            if ($at[$label] > 1) {
                $labels[$id] = $label . $step($id);
            }
        }
    }

    return $labels;
}

/**
 * The names of the events of one list as the site writes hours and dates
 * (pg_calendar_event_names()). Plain text: the caller escapes it.
 *
 * @param array $events event id => row with name, start_time and all_day, in
 *                      the order of the list
 * @return array event id => name
 */
function pg_calendar_event_names_apart(array $events)
{
    return pg_calendar_event_names($events, function ($event) {
        return empty($event['all_day']) ? pg_check_in_hour(strtotime((string) $event['start_time'])) : '';
    }, function ($event) {
        return prepare_form_data_for_output(substr((string) $event['start_time'], 0, 10), 'date');
    });
}

/**
 * The names of the events a list points to, told apart among themselves
 * (pg_calendar_event_names_apart()).
 *
 * @param array $ids event ids; repeated ones and 0 are allowed
 * @return array event id => name in plain text; an event that is gone has none
 */
function pg_calendar_event_names_of(array $ids)
{
    $ids = array_filter(array_unique(array_map('intval', $ids)));

    if (!$ids) {
        return array();
    }

    $events = array();

    foreach (db_items("SELECT id, name, start_time, all_day FROM calendar_events WHERE id IN (" . implode(',', $ids) . ") ORDER BY id") as $event) {
        $events[(int) $event['id']] = $event;
    }

    return pg_calendar_event_names_apart($events);
}
