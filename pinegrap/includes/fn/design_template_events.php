<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sample calendar events a design template sets up when it is
 * published. A template that places a calendar carries a top-level `events`
 * key:
 *
 *   'events' => array(
 *       'calendar' => lang('Events'),
 *       'items'    => array(
 *           array('name' => lang('Open day'), 'day' => 7, 'start' => '18:00',
 *               'minutes' => 120, 'description' => lang('…')),
 *       ),
 *   )
 *
 * `day` is the number of calendar days after the day of publishing (0 to
 * 365), `start` the local start time (HH:MM), `minutes` the length (15 to
 * 1440), `description` optional, at most 255 characters.
 *
 * Publish makes the calendar and its events only while the site has no
 * upcoming calendar event: every starter site ships calendars but none with
 * a coming date, so the template's calendar page would open empty. A
 * calendar of the same name is used when there is one. The events are
 * published; they are the operator's to change or delete in Calendars. One
 * more set-up of pg_design_template_publish_setups().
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
 * What is wrong with the template's `events` key, one line per fault; empty
 * when the key is right or absent. Pure.
 *
 * @param array $tpl a template (pg_design_template() or its file)
 * @return string[]
 */
function pg_design_template_events_problems($tpl)
{
    if (!is_array($tpl) || !array_key_exists('events', $tpl)) {
        return array();
    }

    $events = $tpl['events'];
    if (!is_array($events)) {
        return array('events is not a list');
    }

    $problems = array();
    foreach (array_diff(array_keys($events), array('calendar', 'items')) as $key) {
        $problems[] = 'unknown key ' . $key;
    }

    if (!isset($events['calendar']) || !is_string($events['calendar']) || (trim($events['calendar']) === '') || (mb_strlen($events['calendar'], 'UTF-8') > 100)) {
        $problems[] = 'calendar is not a name of 1 to 100 characters';
    }

    $items = isset($events['items']) ? $events['items'] : null;
    if (!is_array($items) || !$items || (array_values($items) !== $items)) {
        $problems[] = 'items is not a list of events';
        $items = array();
    }

    foreach ($items as $i => $item) {
        if (!is_array($item) || array_diff(array_keys($item), array('name', 'day', 'start', 'minutes', 'description'))) {
            $problems[] = 'event ' . $i . ' holds keys other than name, day, start, minutes, description';
            continue;
        }
        if (!isset($item['name']) || !is_string($item['name']) || (trim($item['name']) === '') || (mb_strlen($item['name'], 'UTF-8') > 100)) {
            $problems[] = 'event ' . $i . ' has no name of 1 to 100 characters';
        }
        if (!isset($item['day']) || !is_int($item['day']) || ($item['day'] < 0) || ($item['day'] > 365)) {
            $problems[] = 'event ' . $i . ' day is not an integer of 0 to 365';
        }
        if (!isset($item['start']) || !is_string($item['start']) || !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $item['start'])) {
            $problems[] = 'event ' . $i . ' start is not a time HH:MM';
        }
        if (!isset($item['minutes']) || !is_int($item['minutes']) || ($item['minutes'] < 15) || ($item['minutes'] > 1440)) {
            $problems[] = 'event ' . $i . ' minutes is not an integer of 15 to 1440';
        }
        if (array_key_exists('description', $item) && (!is_string($item['description']) || (mb_strlen($item['description'], 'UTF-8') > 255))) {
            $problems[] = 'event ' . $i . ' description is not a text of at most 255 characters';
        }
    }

    return $problems;
}

/**
 * The template's sample events, cleaned, in date order. Empty items when
 * the key is missing or wrong. Pure.
 *
 * @param array $tpl
 * @return array calendar => name, items => list of (name, day, start, minutes, description)
 */
function pg_design_template_events($tpl)
{
    $none = array('calendar' => '', 'items' => array());

    if (!is_array($tpl) || !isset($tpl['events']) || pg_design_template_events_problems($tpl)) {
        return $none;
    }

    $items = array();
    foreach ($tpl['events']['items'] as $item) {
        $items[] = array(
            'name'        => trim($item['name']),
            'day'         => $item['day'],
            'start'       => $item['start'],
            'minutes'     => $item['minutes'],
            'description' => isset($item['description']) ? trim($item['description']) : '',
        );
    }

    // Stable by day, then start time: the order the calendar shows them.
    $order = array_keys($items);
    usort($order, function ($a, $b) use ($items) {
        $by = array($items[$a]['day'], $items[$a]['start'], $a);
        $to = array($items[$b]['day'], $items[$b]['start'], $b);

        return ($by < $to) ? -1 : (($by > $to) ? 1 : 0);
    });

    $sorted = array();
    foreach ($order as $i) {
        $sorted[] = $items[$i];
    }

    return array('calendar' => trim($tpl['events']['calendar']), 'items' => $sorted);
}

/**
 * The start and end of a sample event in the site's local time
 * ('Y-m-d H:i:s', as calendar_events keeps them), counted from $now in
 * calendar days so a clock change does not shift the date. Pure.
 *
 * @param array $item as pg_design_template_events()
 * @param int   $now
 * @return string[] start, end
 */
function pg_design_template_event_times($item, $now)
{
    $day = pg_calendar_days_later((int) $item['day'], (int) $now);
    list($hour, $minute) = array_map('intval', explode(':', $item['start']));
    $start = mktime($hour, $minute, 0, (int) date('n', $day), (int) date('j', $day), (int) date('Y', $day));
    $end = mktime($hour, $minute + (int) $item['minutes'], 0, (int) date('n', $day), (int) date('j', $day), (int) date('Y', $day));

    return array(date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $end));
}

/**
 * Whether the site has a calendar event still to come: one that ends now or
 * later (one stored without an end ends as it starts), or one that repeats.
 *
 * @param int $now
 * @return bool|null null when the query failed
 */
function pg_design_template_events_site_has_upcoming($now)
{
    $result = db_q("SELECT 1 FROM calendar_events WHERE (GREATEST(start_time, end_time) >= ?) OR (recurrence = 1) LIMIT 1", array(date('Y-m-d H:i:s', (int) $now)));
    if (!$result) {
        return null;
    }

    return mysqli_num_rows($result) > 0;
}

/**
 * Whether Publish makes the template's events on this site now: the
 * template carries events and the site has none to come.
 *
 * @param array $tpl
 * @param int   $now
 * @return bool
 */
function pg_design_template_events_due($tpl, $now)
{
    if (!pg_design_template_events($tpl)['items']) {
        return false;
    }

    return pg_design_template_events_site_has_upcoming($now) === false;
}

/**
 * The items of the events Publish makes: the calendar, then one an event
 * with its date beside it. Pure but for lang().
 *
 * @param array $events as pg_design_template_events()
 * @param int   $now
 * @return array
 */
function pg_design_template_events_items($events, $now)
{
    if (!$events['items']) {
        return array();
    }

    $items = array(array(
        'setup' => 'events',
        'key'   => 'calendar',
        'icon'  => 'bi-calendar3',
        'label' => $events['calendar'],
        'line'  => lang(array('string' => '{var:1} events', 'vars' => count($events['items']))),
    ));

    foreach ($events['items'] as $i => $item) {
        $times = pg_design_template_event_times($item, $now);
        $items[] = array(
            'setup' => 'events',
            'key'   => 'event-' . $i,
            'icon'  => 'bi-calendar-event',
            'label' => $item['name'],
            'line'  => substr($times[0], 0, 16),
        );
    }

    return $items;
}

/**
 * @param array $tpl
 * @return array items
 */
function pg_design_template_events_preview($tpl)
{
    $now = time();

    return pg_design_template_events_due($tpl, $now) ? pg_design_template_events_items(pg_design_template_events($tpl), $now) : array();
}

/**
 * Makes the template's calendar (or takes the one of that name) and its
 * events, dated from today, while the site has no event to come, and logs
 * it.
 *
 * @param array $tpl
 * @param array $user
 * @return array items made
 */
function pg_design_template_events_run($tpl, $user)
{
    $now = time();
    if (!pg_design_template_events_due($tpl, $now) || empty($user['id'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_writes.php');

    $events = pg_design_template_events($tpl);
    $user_id = (int) $user['id'];
    $name = mb_substr($events['calendar'], 0, 100, 'UTF-8');

    $calendar_id = (int) db_value("SELECT id FROM calendars WHERE name = '" . escape($name) . "' ORDER BY id LIMIT 1");
    if ($calendar_id <= 0) {
        $calendar_id = pg_calendar_save(0, $name, $user_id);
    }
    if ($calendar_id <= 0) {
        return array();
    }

    foreach ($events['items'] as $item) {
        $times = pg_design_template_event_times($item, $now);
        $description = $item['description'];
        $result = db_q("INSERT INTO calendar_events SET
                name = ?, published = 1, unpublish_days = 45,
                short_description = ?, full_description = ?, location = '', notes = '',
                start_time = ?, end_time = ?, all_day = 0, show_start_time = 1, show_end_time = 1,
                recurrence = 0, recurrence_number = 0, recurrence_type = 'day',
                recurrence_day_sun = 1, recurrence_day_mon = 1, recurrence_day_tue = 1, recurrence_day_wed = 1,
                recurrence_day_thu = 1, recurrence_day_fri = 1, recurrence_day_sat = 1,
                recurrence_month_type = 'day_of_the_month',
                reservations = 0, separate_reservations = 1, limit_reservations = 1, number_of_initial_spots = 1,
                no_remaining_spots_message = ?, reserve_button_label = ?, product_id = 0, next_page_id = 0,
                created_user_id = ?, created_timestamp = UNIX_TIMESTAMP(),
                last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP()",
            array(mb_substr($item['name'], 0, 100, 'UTF-8'), $description,
                ($description === '') ? '' : '<p>' . h($description) . '</p>',
                $times[0], $times[1],
                '<p>' . lang('Sorry, we are not accepting any more reservations at this time.') . '</p>', lang('Reserve'),
                $user_id, $user_id));
        $event_id = $result ? (int) mysqli_insert_id(db::$con) : 0;
        if ($event_id > 0) {
            db_q("INSERT INTO calendar_events_calendars_xref (calendar_event_id, calendar_id) VALUES (?, ?)", array($event_id, $calendar_id));
        }
    }

    log_activity(lang(array(
        'string' => 'publishing the design template "{var:1}" made its sample calendar events: {var:2}',
        'vars'   => array(isset($tpl['name']) ? (string) $tpl['name'] : '', implode(', ', array_column($events['items'], 'name'))))),
        isset($user['username']) ? (string) $user['username'] : '');

    return pg_design_template_events_items($events, $now);
}
