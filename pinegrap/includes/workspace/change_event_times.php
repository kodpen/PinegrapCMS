<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the start and end of an all-day calendar event a change makes
 * or moves: the whole of its days, from 00:00 on the first to 23:59 on the
 * last, as edit_calendar_event.php and the Site API
 * (api_calendar_event_times()) store them.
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
 * A change's fields with the times its event is stored with. A new event
 * sent without an end lasts an hour, as a plan item of the Work Calendar
 * does: the event screen takes no event that ends as it starts. An all-day
 * event gets its start and end, the one the change leaves out too: an end sent as a day alone reads as its
 * first minute, and an event ending there is over before its day begins. The
 * times stand in the change itself, so its card, its check against the
 * stored event, the event's rooms and an Undo all know them. A time the
 * event has already is no part of it. An end before the start is left for
 * the kind's check to refuse. Pure.
 *
 * @param string     $action create or update
 * @param array|null $record calendar_events row, null for a new event
 * @param array[]    $list   name, from, to
 * @return array[]
 */
function ws_change_event_times_fill($action, $record, $list)
{
    $sent = array_column((array) $list, 'to', 'name');
    $record = (($action === 'update') && is_array($record)) ? $record : array();

    if (!array_intersect_key($sent, array('start_time' => 1, 'end_time' => 1, 'all_day' => 1))
        || empty($sent['all_day'] ?? (int) ($record['all_day'] ?? 0))) {
        return ($action === 'create') ? ws_change_event_times_hour($sent, $list) : $list;
    }

    $start = (string) ($sent['start_time'] ?? ($record['start_time'] ?? ''));
    $end = (string) ($sent['end_time'] ?? ($record['end_time'] ?? ''));

    if ($start === '') {
        return $list;
    }

    $times = array(
        'start_time' => substr($start, 0, 10) . ' 00:00:00',
        'end_time'   => substr(($end !== '') ? $end : $start, 0, 10) . ' 23:59:00',
    );
    $out = array();

    foreach ($list as $item) {
        $name = (string) $item['name'];

        if (isset($times[$name])) {
            $item['to'] = $times[$name];
            unset($times[$name]);

            if ($record && ($item['to'] === $item['from'])) {
                continue;
            }
        }

        $out[] = $item;
    }

    $added = array();

    foreach ($times as $name => $to) {
        $from = $record ? (string) ($record[$name] ?? '') : null;

        if ($from !== $to) {
            $added[] = array('name' => $name, 'from' => $from, 'to' => $to);
        }
    }

    // The end reads after the start.
    $place = array_search('start_time', array_column($out, 'name'), true);
    array_splice($out, ($place === false) ? count($out) : $place + 1, 0, $added);

    return $out;
}

/**
 * A new event's fields with an end an hour after its start when it was sent
 * without one, on the card for the person who applies it. Pure.
 *
 * @param array   $sent name => value
 * @param array[] $list name, from, to
 * @return array[]
 */
function ws_change_event_times_hour($sent, $list)
{
    $starts_at = strtotime((string) ($sent['start_time'] ?? ''));

    if (($starts_at === false) || ((string) ($sent['end_time'] ?? '') !== '')) {
        return $list;
    }

    $list = array_values(array_filter((array) $list, function ($item) {
        return $item['name'] !== 'end_time';
    }));
    $place = (int) array_search('start_time', array_column($list, 'name'), true);
    array_splice($list, $place + 1, 0, array(array('name' => 'end_time', 'from' => null, 'to' => ws_change_event_hour_on($sent['start_time']))));

    return $list;
}

/**
 * The end of an event that names none: an hour on, on the clock (an hour the
 * clocks skip is not an end before the start). Pure.
 *
 * @param string $start Y-m-d H:i:s
 * @return string
 */
function ws_change_event_hour_on($start)
{
    return gmdate('Y-m-d H:i:s', (int) strtotime($start . ' UTC') + 3600);
}
