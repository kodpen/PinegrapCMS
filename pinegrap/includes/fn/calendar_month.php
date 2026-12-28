<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The month of the panel's Calendars screen (get_calendar() for a panel
 * user), on the grid the server draws (calendar_grid.php): whole weeks, an
 * event on each of its days, chips and "N more". get_calendar() reads the
 * events and checks who may see them; here they are laid on the days and
 * drawn. The site's calendar pages and the dashboard's small table keep their
 * own markup; the days of the small table are laid out here too.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_grid.php');

/**
 * How many chips a day of the month lists before "N more".
 */
const PG_CALENDAR_MONTH_SHOWN = 4;

/**
 * The last day an occurrence stands on: its first day and the event's number
 * of days, counted as pg_calendar_occurrence_window() counts them. One with
 * hours that ends at midnight takes no part of the day it ends on. Pure.
 *
 * @param string $date    the occurrence's first day, YYYY-MM-DD
 * @param string $start   the event's start, YYYY-MM-DD HH:MM:SS
 * @param string $end     the event's end, YYYY-MM-DD HH:MM:SS
 * @param mixed  $all_day 1 for an all-day event
 * @return string YYYY-MM-DD, never before $date
 */
function pg_calendar_occurrence_last_day($date, $start, $end, $all_day)
{
    $days = (int) round((strtotime(substr($end, 0, 10) . ' 12:00:00') - strtotime(substr($start, 0, 10) . ' 12:00:00')) / 86400);

    if (!$all_day && (substr($end, 11, 5) === '00:00')) {
        $days--;
    }

    return ($days > 0) ? date('Y-m-d', strtotime($date . ' 12:00:00 +' . $days . ' days')) : $date;
}

/**
 * The occurrences under each of the days they stand on, in the order given.
 * Pure.
 *
 * @param array[]  $events rows with event_start_date and event_end_date
 * @param string[] $dates  the days drawn, YYYY-MM-DD
 * @return array date => rows; a day without any is left out
 */
function pg_calendar_occurrences_by_day($events, $dates)
{
    $days = array();

    foreach ($dates as $date) {
        foreach ($events as $event) {
            if (($event['event_start_date'] <= $date) && ($date <= $event['event_end_date'])) {
                $days[$date][] = $event;
            }
        }
    }

    return $days;
}

/**
 * The days of the dashboard's small month table with the occurrences each
 * one marks: an event on each of its days, a removed repeat on none. Pure.
 *
 * @param array[] $events get_calendar()'s rows, with event_end_date
 * @param mixed   $year
 * @param mixed   $month  1 to 12
 * @return array day of the month => rows; a day without any is left out
 */
function pg_calendar_small_month_days($events, $year, $month)
{
    $dates = array();

    for ($day = 1; $day <= 31; $day++) {
        if (checkdate((int) $month, $day, (int) $year)) {
            $dates[] = sprintf('%04d-%02d-%02d', $year, $month, $day);
        }
    }

    $kept = array_filter($events, function ($event) {
        return $event['hidden_exception'] != '1';
    });
    $days = array();

    foreach (pg_calendar_occurrences_by_day($kept, $dates) as $date => $on_day) {
        $days[(int) substr($date, 8, 2)] = $on_day;
    }

    return $days;
}

/**
 * Whether a day of the calendar offers "Close this day": a date begins on it
 * that can be removed, that this person may remove and that is not over. Pure.
 *
 * @param array[]  $events get_calendar()'s rows, those of other days too
 * @param string   $date   the day, YYYY-MM-DD
 * @param array    $user
 * @param string   $today  YYYY-MM-DD
 * @param callable $over   function (array $event): bool, asked for today's
 *                         dates only
 * @return bool
 */
function pg_calendar_day_close_offered($events, $date, $user, $today, $over)
{
    if ($date < $today) {
        return false;
    }

    foreach ($events as $event) {
        if ((substr((string) $event['event_start_date_and_time'], 0, 10) === $date) && ($event['recurring_event'] > 0) && ($event['hidden_exception'] != '1')
            && pg_calendar_event_panel_rights($event, $user)['changes'] && (($date !== $today) || !call_user_func($over, $event))) {
            return true;
        }
    }

    return false;
}

/**
 * A day's menu with "Close this day" (calendar_day_close_html.php).
 *
 * @param string $date     YYYY-MM-DD
 * @param string $day_text the day in the site's order, plain text
 * @return string HTML
 */
function pg_calendar_day_close_menu_html($date, $day_text)
{
    $label = lang(array('string' => 'More actions for {var:1}', 'vars' => array($day_text)));

    return '<span class="pg-menu-wrap pg-cal-day-more"><button type="button" class="pg-icon-button pg-icon-button-sm" data-bs-toggle="menu" data-bs-placement="bottom-end" aria-expanded="false" title="' . h($label) . '" aria-label="' . h($label) . '"><i class="bi bi-three-dots" aria-hidden="true"></i></button>'
        . '<ul class="menu pg-menu-end"><li><button type="button" class="menu-item" data-pg-day-close="' . h($date) . '"><i class="bi bi-calendar-x me-3" aria-hidden="true"></i>' . h(lang('Close this day')) . '</button></li></ul></span>';
}

/**
 * What the panel says of an occurrence's state, in words. Pure but for lang().
 *
 * @param array     $event get_calendar()'s row
 * @param bool|null $open  pg_calendar_occurrence_open()
 * @return array state => words; a published one without reservations has none
 */
function pg_calendar_occurrence_states($event, $open)
{
    return array_filter(array(
        'removed'     => ($event['hidden_exception'] == '1') ? lang('Removed') : '',
        'unpublished' => ($event['published'] == 0) ? lang('Not published') : '',
        'open'        => ($open === true) ? lang('Reservations open') : '',
        'closed'      => ($open === false) ? lang('Reservations closed') : '',
    ), 'strlen');
}

/**
 * The states as pills after an event's name, where a list has the room.
 *
 * @param array $states pg_calendar_occurrence_states()
 * @return string HTML
 */
function pg_calendar_state_pills_html($states)
{
    $html = '';

    foreach ($states as $state => $words) {
        $html .= ' <span class="pg-pill pg-tone-' . (($state === 'open') ? 'teal' : 'gray') . '">' . h($words) . '</span>';
    }

    return $html;
}

/**
 * One occurrence as a chip of a day: its clock on the day it starts, its
 * name, and for a repeating event the button that removes this date or
 * brings it back.
 *
 * @param array  $event   get_calendar()'s row
 * @param string $date    the day the chip stands on, YYYY-MM-DD
 * @param array  $details clock, range (plain text), open (pg_calendar_occurrence_open())
 * @param array  $user
 * @param string $link    the screen that opens an event
 * @return string HTML
 */
function pg_calendar_month_chip_html($event, $date, $details, $user, $link)
{
    $rights = pg_calendar_event_panel_rights($event, $user);
    $removed = ($event['hidden_exception'] == '1');
    $clock = ($date === $event['event_start_date']) ? $details['clock'] : '';
    $title = $event['name'] . (($details['range'] !== '') ? ' · ' . $details['range'] : '');

    $states = pg_calendar_occurrence_states($event, $details['open']);

    $text = (($details['open'] === null) ? '' : pg_calendar_availability_icon($details['open'], $user)) . (($event['published'] == 0) ? pg_calendar_unpublished_mark() : '')
        . '<span class="ws-cal-task-title">' . (($clock !== '') ? '<span class="pg-calmonth-time">' . h($clock) . '</span> ' : '') . h($event['name']) . '</span>';

    if ($removed) {
        $text = '<span class="calendar_event_exception"><span class="visually-hidden">' . h(lang('Removed')) . ': </span>' . $text . '</span>';
    }

    $hint = implode(' · ', array_merge(array_values($states), array($title)));
    $html = $rights['opens']
        ? '<a class="pg-calmonth-event" href="' . h(escape_url($link)) . '?id=' . h($event['id']) . h(pg_calendar_occurrence_query($event['recurrence_number'])) . '" title="' . h($hint) . '">' . $text . '</a>'
        : '<span class="pg-calmonth-event" title="' . h($hint) . '">' . $text . '</span>';

    if ($rights['changes'] && ($removed || ($event['recurring_event'] > 0))) {
        $label = ($removed ? lang('Unremove') : lang('Remove')) . ' · ' . $title;

        $html .= '<a class="pg-calmonth-change" href="update_calendar_event_exception.php?action=' . ($removed ? 'delete' : 'create')
            . '&amp;calendar_event_id=' . h($event['id']) . '&amp;recurrence_number=' . h($event['recurrence_number']) . get_token_query_string_field()
            . '" title="' . h($label) . '" aria-label="' . h($label) . '"><span class="bi ' . ($removed ? 'bi-arrow-counterclockwise' : 'bi-x-lg') . '" aria-hidden="true"></span></a>';
    }

    return '<div class="ws-cal-event ws-kind-site pg-calmonth-chip">' . $html . '</div>';
}

/**
 * The month: the whole weeks that hold it, each day with its chips. A day's
 * number starts an event on that day for a person who may add one.
 *
 * @param string  $month  YYYY-MM
 * @param array[] $events get_calendar()'s rows, in order, with event_end_date
 * @param array   $parts  user; link: the screen that opens an event;
 *                        calendar_id: the viewed calendar, '' for all;
 *                        day_add: bool; details: function (array $event):
 *                        array, the chip's $details and over (it has ended);
 *                        optional: today (YYYY-MM-DD), first_day (0 to 6)
 * @return string HTML
 */
function pg_calendar_month_html($month, $events, $parts)
{
    $days = pg_calendar_grid_days($month, $parts['today'] ?? date('Y-m-d'), $parts['first_day'] ?? null);

    // Read once for an occurrence, however many days it stands on.
    foreach ($events as $key => $event) {
        $events[$key]['details'] = call_user_func($parts['details'], $event);
    }

    $grid = array(
        // The id gives the grid the Workspace's measures (--ws-*).
        'id'        => 'ws-calendars',
        'class'     => 'pg-calmonth',
        'name'      => 'pg-calmonth-day-name',
        'date_text' => function ($date) {
            return prepare_form_data_for_output($date, 'date');
        },
        'body'      => function ($day, $on_day) use ($parts) {
            $chip = function ($event) use ($day, $parts) {
                return pg_calendar_month_chip_html($event, $day['date'], $event['details'], $parts['user'], $parts['link']);
            };

            return pg_calendar_grid_chips_html($on_day, PG_CALENDAR_MONTH_SHOWN, function ($event, $extra) use ($chip) {
                return $extra ? '' : $chip($event);
            }, function ($rest) use ($on_day, $chip) {
                return '<details class="pg-calmonth-rest"><summary class="ws-cal-more">' . h(lang(array('string' => '{var:1} more', 'vars' => array(pg_format_number($rest, 0))))) . '</summary>'
                    . implode('', array_map($chip, array_slice($on_day, PG_CALENDAR_MONTH_SHOWN))) . '</details>';
            });
        },
    );

    if ($parts['day_add']) {
        $grid['number'] = function ($day) use ($parts) {
            $day_text = get_absolute_time(array('timestamp' => strtotime($day['date'] . ' 12:00:00'), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text'));

            return pg_calendar_day_add_link($day['date'], $parts['calendar_id'], $day_text, (string) $day['day'], 'ws-cal-num pg-cal-day-add');
        };
    }

    $by_day = pg_calendar_occurrences_by_day($events, array_column($days, 'date'));

    $grid['tools'] = function ($day) use ($by_day, $parts) {
        $offered = pg_calendar_day_close_offered($by_day[$day['date']] ?? array(), $day['date'], $parts['user'], $parts['today'] ?? date('Y-m-d'), function ($event) {
            return !empty($event['details']['over']);
        });

        return $offered ? pg_calendar_day_close_menu_html($day['date'], get_absolute_time(array('timestamp' => strtotime($day['date'] . ' 12:00:00'), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text'))) : '';
    };

    $in_month = false;

    foreach ($days as $day) {
        $in_month = $in_month || ($day['in_range'] && isset($by_day[$day['date']]));
    }

    // A phone draws the month's days with an event only, so one without any
    // says so there (backend.src.css, .pg-calmonth-none).
    if (!$in_month) {
        $grid['after'] = '<p class="pg-calmonth-none pg-text-meta">' . h(lang('No events this month.')) . '</p>';
    }

    // The box scrolls sideways where the seven days do not fit.
    return '<div class="monthly position-relative">' . pg_calendar_grid_html($days, $by_day, $grid) . '</div>';
}
