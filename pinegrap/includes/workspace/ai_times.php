<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the times in what an assistant's reading tools answer. The
 * Site API writes a moment in UTC ("2026-12-24T22:22:00Z"). A model that
 * is handed it tells the bare day, which near midnight is not the site's:
 * that moment is 25 December, 01:22, in Istanbul. So every reading tool
 * passes its answer through here: the day and the hour are the site's, with
 * their distance from UTC ("2026-12-25T01:22:00+03:00"). It is still one
 * moment, also in the hour that comes twice when the clocks go back, and a
 * filter or a proposal's date takes it as it stands (api_time_parse(),
 * ws_change_local_moment()).
 *
 * The Site API and its MCP twin answer UTC, as they tell outside
 * applications; only what a tool of ws_ai_step() reads is changed.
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
 * A moment as a model reads it, in the site's zone. Pure.
 *
 * @param int $unix
 * @return string YYYY-MM-DDTHH:MM:SS+hh:mm
 */
function ws_ai_time_in_zone($unix)
{
    return date('Y-m-d\TH:i:sP', (int) $unix);
}

/**
 * A UTC time as api_time() writes it, in the site's zone; anything else as
 * it is. Pure.
 *
 * @param mixed $value
 * @return mixed
 */
function ws_ai_time_told($value)
{
    if (!is_string($value) || (strlen($value) !== 20) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})Z$/D', $value, $part)
        || !checkdate((int) $part[2], (int) $part[3], (int) $part[1]) || ((int) $part[4] > 23) || ((int) $part[5] > 59) || ((int) $part[6] > 59)) {
        return $value;
    }

    return ws_ai_time_in_zone(gmmktime((int) $part[4], (int) $part[5], (int) $part[6], (int) $part[2], (int) $part[3], (int) $part[1]));
}

/**
 * What an assistant's tool read, its times in the site's zone. The same
 * tools run for a Site API route (ws_ai_tool_caller()): an application is
 * answered in UTC, as everywhere there.
 *
 * @param array $read
 * @return array
 */
function ws_ai_times_tell($read)
{
    return (function_exists('ws_ai_tool_caller') && ws_ai_tool_caller()) ? $read : ws_ai_times_walk($read);
}

/**
 * The versions of a canvas a model reads, "2026-12-24 22:22 UTC" in the
 * site's zone. What the canvas says is not looked at. Pure.
 *
 * @param array $read ws_canvas_ai_read()
 * @return array
 */
function ws_ai_times_versions($read)
{
    foreach ((array) ($read['versions'] ?? array()) as $i => $version) {
        if (preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}) UTC$/D', (string) ($version['created_at'] ?? ''), $part)) {
            $read['versions'][$i]['created_at'] = ws_ai_time_told($part[1] . 'T' . $part[2] . ':00Z');
        }
    }

    return $read;
}

/**
 * Every UTC time in it in the site's zone, at any depth. A list's cursor
 * goes back as it came. Pure.
 *
 * @param array $node
 * @return array
 */
function ws_ai_times_walk($node)
{
    foreach ($node as $name => $value) {
        if (is_array($value)) {
            $node[$name] = ws_ai_times_walk($value);
        } elseif ($name !== 'next_cursor') {
            $node[$name] = ws_ai_time_told($value);
        }
    }

    return $node;
}

/* ---------------------------------------------------------------------------
   The day of the week beside a date: a model works it out wrongly
   --------------------------------------------------------------------------- */

/**
 * Whether the days of the week are told: to the site's own assistant, while
 * an application is answered as everywhere in the Site API.
 *
 * @return bool
 */
function ws_ai_days_asked()
{
    return !function_exists('ws_ai_tool_caller') || !ws_ai_tool_caller();
}

/**
 * The kinds of read_module whose rows say when something takes place, and
 * whether their rows name the day: false for a read of one day, which names
 * it once at its top.
 *
 * @return bool[]
 */
function ws_ai_days_kinds()
{
    return array(
        'calendar_events'  => true,
        'bookings'         => true,
        'booking_times'    => false,
        'booking_rooms'    => true,
        'booking_room_day' => false,
        'volunteer_shifts' => true,
        'volunteer_hours'  => true,
        'plan_items'       => true,
        'plan_board'       => true,
        'my_day'           => true,
        'time_entries'     => true,
    );
}

/**
 * A sentence with the day of the week behind each date it names,
 * "2027-01-04 (Monday)". One that has its day already stays. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_ai_days_named($text)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_days.php');

    return (string) preg_replace_callback('/(?<![\d-])\d{4}-\d{2}-\d{2}(?![\dT-]| \()/', function ($found) {
        return pg_calendar_event_day_named($found[0]);
    }, (string) $text);
}

/**
 * The day of the week of a date or a local time a row gives. English. Pure.
 *
 * @param mixed $value YYYY-MM-DD, alone or before a time
 * @return string '' for anything else, a UTC time too, whose day here may be
 *                another one
 */
function ws_ai_day_of($value)
{
    if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ]\d{2}:\d{2}.*)?$/D', $value, $part) || (substr($value, -1) === 'Z')
        || !checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
        return '';
    }

    return gmdate('l', gmmktime(12, 0, 0, (int) $part[2], (int) $part[3], (int) $part[1]));
}

/**
 * A row with the day of the week right behind each date that says when it
 * takes place (start, start_weekday). The dates stay as they are, as a tool
 * takes them back. An end is named only when it is another day than the
 * start. Pure.
 *
 * @param array $node
 * @param bool  $deep the rows inside it too
 * @return array
 */
function ws_ai_days_beside($node, $deep = true)
{
    $ends = array('end' => 'start', 'end_at' => 'start_at', 'end_date' => 'start_date', 'last_day' => 'day');
    $names = array_flip(array('start', 'start_at', 'start_date', 'day', 'date', 'due_date', 'worked_on')) + $ends;
    $out = array();

    foreach ((array) $node as $name => $value) {
        $out[$name] = ($deep && is_array($value)) ? ws_ai_days_beside($value) : $value;

        if (!is_string($name) || !isset($names[$name])) {
            continue;
        }

        $day = ws_ai_day_of($value);

        if (($day === '') || (isset($ends[$name]) && (substr((string) ($node[$ends[$name]] ?? ''), 0, 10) === substr($value, 0, 10)))) {
            continue;
        }

        $out[$name . '_weekday'] = $day;
    }

    return $out;
}

/**
 * What a read of read_module holds, with the days of the week its kind asks
 * for (ws_ai_days_kinds()), the sentence of a repeating event too. Pure.
 *
 * @param string $kind
 * @param array  $body
 * @return array
 */
function ws_ai_days_module($kind, $body)
{
    $kinds = ws_ai_days_kinds();

    if (!isset($kinds[$kind]) || !ws_ai_days_asked()) {
        return $body;
    }

    $body = ws_ai_days_beside($body, $kinds[$kind]);

    if ($kind !== 'calendar_events') {
        return $body;
    }

    $said = function ($event) {
        if (is_array($event) && isset($event['recurrence']['summary'])) {
            $event['recurrence']['summary'] = ws_ai_days_named($event['recurrence']['summary']);
        }

        return $event;
    };

    if (isset($body['data']) && is_array($body['data'])) {
        $body['data'] = array_map($said, $body['data']);
    }

    return $said($body);
}

/**
 * The line about a tagged record as the assistant reads it: with the day of
 * the week where the kind has one for it (ws_refs_resolve()), else, and for
 * an application, the line people see.
 *
 * @param array $ref ws_refs_resolve() entry, or a row of ws_ref_search()
 * @return string
 */
function ws_ai_ref_about($ref)
{
    return (string) ((isset($ref['about']) && ws_ai_days_asked()) ? $ref['about'] : ($ref['meta'] ?? ''));
}
