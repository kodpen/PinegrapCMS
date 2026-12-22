<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the calendar view of a workflow table: its rows as chips on
 * the day of a date column, in the Work Calendar's month grid, on the tables
 * screen (workspace_wtables.php?id=N&view=calendar). What is here only
 * shapes rows the store read and draws the grid; a chip opens its row in the
 * row drawer, and a day's "+" opens a new row with that date, both written
 * as any row is (ws_wtable_row_create(), ws_wtable_row_update()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Chips a day shows before "more" shows the rest. */
const WS_WTABLE_CALENDAR_CHIPS = 3;

/**
 * The date columns of a table, the ones a calendar can be read by.
 *
 * @param array $columns column id => column
 * @return array column id => name
 */
function ws_wtable_calendar_date_columns($columns)
{
    $out = array();

    foreach ((array) $columns as $id => $column) {
        if (($column['type'] ?? '') === 'date') {
            $out[(int) $id] = (string) $column['name'];
        }
    }

    return $out;
}

/**
 * The date column a calendar reads: the one asked for when it is a date
 * column, else the table's first.
 *
 * @param array $columns column id => column
 * @param mixed $asked   the column id from the address
 * @return int 0 when the table has none
 */
function ws_wtable_calendar_column_id($columns, $asked)
{
    $dates = ws_wtable_calendar_date_columns($columns);

    if (is_scalar($asked) && isset($dates[(int) $asked])) {
        return (int) $asked;
    }

    return empty($dates) ? 0 : (int) array_keys($dates)[0];
}

/**
 * The month the address asks for (Y-m), else the month of today.
 *
 * @param mixed  $asked
 * @param string $today Y-m-d
 * @return string Y-m
 */
function ws_wtable_calendar_month($asked, $today)
{
    if (is_string($asked) && preg_match('/^(\d{4})-(\d{2})$/', $asked, $parts) && checkdate((int) $parts[2], 1, (int) $parts[1])) {
        return $asked;
    }

    return substr((string) $today, 0, 7);
}

/**
 * The months before and after one.
 *
 * @param string $month Y-m
 * @return array previous, next (Y-m)
 */
function ws_wtable_calendar_month_steps($month)
{
    $first = strtotime($month . '-15 12:00:00');

    return array(date('Y-m', strtotime('-1 month', $first)), date('Y-m', strtotime('+1 month', $first)));
}

/**
 * The days the grid draws: the whole weeks, Monday first, that hold the
 * month, as the Work Calendar draws them.
 *
 * @param string $month Y-m
 * @param string $today Y-m-d
 * @return array[] date, day, in_month, today, weekend
 */
function ws_wtable_calendar_days($month, $today)
{
    $first = strtotime($month . '-01 12:00:00');
    $last = strtotime(date('Y-m-t', $first) . ' 12:00:00');
    $day = strtotime('-' . ((int) date('N', $first) - 1) . ' days', $first);
    $end = strtotime('+' . (7 - (int) date('N', $last)) . ' days', $last);
    $days = array();

    while ($day <= $end) {
        $date = date('Y-m-d', $day);
        $days[] = array(
            'date'     => $date,
            'day'      => (int) date('j', $day),
            'in_month' => (substr($date, 0, 7) === $month),
            'today'    => ($date === $today),
            'weekend'  => ((int) date('N', $day) >= 6),
        );
        $day = strtotime('+1 day', $day);
    }

    return $days;
}

/**
 * The rows on the grid's days by the date column, each day's in the order
 * the rows came (the table's, or the query bar's sort). A row whose cell
 * holds no date is counted; one dated outside the grid is left out.
 *
 * @param array   $columns   column id => column
 * @param array   $rows      ws_wtable_rows(), in order
 * @param int     $column_id the date column
 * @param array[] $days      ws_wtable_calendar_days()
 * @return array days (date => list of chips: id, title, time, revision), undated
 */
function ws_wtable_calendar_place($columns, $rows, $column_id, $days)
{
    $shown = array_flip(array_column($days, 'date'));
    $out = array('days' => array(), 'undated' => 0);

    foreach ((array) $rows as $row) {
        $value = $row['cells'][$column_id] ?? null;

        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}:\d{2}))?$/', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $out['undated']++;
            continue;
        }

        $date = $parts[1] . '-' . $parts[2] . '-' . $parts[3];

        if (!isset($shown[$date])) {
            continue;
        }

        $out['days'][$date][] = array(
            'id'       => (int) $row['id'],
            'title'    => ws_wtable_calendar_title($row, $columns),
            'time'     => isset($parts[4]) ? $parts[4] : '',
            'revision' => (int) $row['revision'],
        );
    }

    return $out;
}

/**
 * A row's name on its chip: its first filled text cell, else "Row n", as a
 * board card is named.
 *
 * @param array $row     ws_wtable_row_out()
 * @param array $columns column id => column
 * @return string
 */
function ws_wtable_calendar_title($row, $columns)
{
    foreach ((array) $columns as $id => $column) {
        if ($column['type'] !== 'text') {
            continue;
        }

        $text = trim(ws_wtable_screen_cell_text($column, $row['cells'][$id] ?? null, array()));

        if ($text !== '') {
            return mb_substr($text, 0, 200);
        }
    }

    return lang(array('string' => 'Row {var:1}', 'vars' => ws_wtable_row_label($row)));
}

/**
 * What the address of the calendar carries after ?id=N: the view, the date
 * column and the month.
 *
 * @param int    $column_id
 * @param string $month Y-m
 * @return string '&…'
 */
function ws_wtable_calendar_qs($column_id, $month)
{
    return '&view=calendar&by=' . (int) $column_id . '&month=' . $month;
}

/**
 * The value a new row's date field starts with when a day's "+" opened it:
 * the day, at nine o'clock for a date with a time. '' when the day is no
 * date or the column no date column.
 *
 * @param array $column
 * @param mixed $date Y-m-d from the address
 * @return string the field's value (date or datetime-local)
 */
function ws_wtable_calendar_new_value($column, $date)
{
    if ((($column['type'] ?? '') !== 'date') || !is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts)
        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return '';
    }

    return empty($column['options']['time']) ? $date : $date . 'T09:00';
}

/**
 * The month grid: the weekday heads, a cell a day with its number and, for
 * a writer, a "+" that opens a new row on the day; the day's chips, the
 * first few shown and "N more" showing the rest. A writer's chip opens its
 * row in the row drawer; a reader's is only text. Under the grid, the line a
 * phone shows for a month it draws no day of (ws_wtable_calendar_style()).
 *
 * @param array[] $days   ws_wtable_calendar_days()
 * @param array   $placed ws_wtable_calendar_place()
 * @param string  $open   the address a row id follows to open it, '' for a reader
 * @param string  $add    the address a date follows to open a new row, '' for a reader
 * @return string HTML
 */
function ws_wtable_calendar_grid_html($days, $placed, $open, $add)
{
    $names = ws_weekday_short_names();
    $head = '';

    foreach (array_values($names) as $index => $name) {
        $head .= '<div' . (($index >= 5) ? ' class="ws-cal-weekend"' : '') . '>' . h($name) . '</div>';
    }

    $cells = '';
    $drawn = false; // a day a phone draws: of the month, with a row or today
    $date_format = defined('DATE_FORMAT') ? (string) DATE_FORMAT : '';
    $time_format = defined('TIME_FORMAT') ? (string) TIME_FORMAT : '';

    foreach ($days as $day) {
        $chips = (array) ($placed['days'][$day['date']] ?? array());
        $drawn = $drawn || ($day['in_month'] && ($day['today'] || !empty($chips)));
        $label = ($names[(int) date('N', strtotime($day['date'] . ' 12:00:00'))] ?? '') . ' ' . ws_wtable_screen_date_text($day['date'], $date_format, $time_format);
        $body = '';

        foreach ($chips as $place => $chip) {
            $extra = ($place >= WS_WTABLE_CALENDAR_CHIPS);
            // The clock as the site writes it: the date's ten letters and a space dropped.
            $time = ($chip['time'] !== '') ? substr(ws_wtable_screen_date_text($day['date'] . ' ' . $chip['time'], $date_format, $time_format), 11) : '';
            $text = (($time !== '') ? $time . ' ' : '') . $chip['title'];
            $inner = '<span class="ws-cal-task-title">' . (($time !== '') ? '<span class="ws-wt-cal-time">' . h($time) . '</span> ' : '') . h($chip['title']) . '</span>';
            $class = 'ws-cal-task ws-wt-cal-chip' . ($extra ? ' ws-wt-cal-extra' : '');

            $body .= ($open !== '')
                ? '<a class="' . $class . '" href="' . h($open . (int) $chip['id'] . '#ws-wt-row-form') . '" title="' . h($text) . '"' . ($extra ? ' hidden' : '') . '>' . $inner . '</a>'
                : '<span class="' . $class . '" title="' . h($text) . '"' . ($extra ? ' hidden' : '') . '>' . $inner . '</span>';
        }

        if (count($chips) > WS_WTABLE_CALENDAR_CHIPS) {
            $body .= '<button type="button" class="ws-cal-more" data-ws-wt-cal-more>'
                . h(lang(array('string' => '{var:1} more', 'vars' => count($chips) - WS_WTABLE_CALENDAR_CHIPS))) . '</button>';
        }

        $new = ($add !== '')
            ? '<a class="pg-icon-button pg-icon-button-sm ws-wt-cal-add" href="' . h($add . $day['date'] . '#ws-wt-row-form') . '" data-ws-wt-date="' . h($day['date']) . '"'
                . ' title="' . h(lang('New row') . ' · ' . $label) . '" aria-label="' . h(lang('New row') . ' · ' . $label) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i></a>'
            : '';
        $classes = 'ws-cal-day' . ($day['in_month'] ? '' : ' ws-cal-out') . ($day['today'] ? ' ws-cal-today' : '') . ($day['weekend'] ? ' ws-cal-weekend' : '')
            . ((empty($chips) && !$day['today']) ? ' is-empty' : '');

        $cells .= '<div class="' . $classes . '" role="listitem" aria-label="' . h($label) . '">'
            . '<div class="ws-cal-day-top"><span class="ws-cal-num">' . (int) $day['day'] . '</span>'
            . '<span class="ws-wt-cal-day-name pg-text-meta">' . h($label) . '</span>' . $new . '</div>'
            . $body . '</div>';
    }

    return '<div class="ws-cal ws-wt-cal">'
        . '<div class="ws-cal-head" aria-hidden="true">' . $head . '</div>'
        . '<div class="ws-cal-grid" role="list">' . $cells . '</div>'
        . ($drawn ? '' : '<p class="ws-wt-cal-none pg-text-meta">' . h(lang('No row in this month.')) . '</p>') . '</div>';
}

/**
 * The calendar's own rules beside the Work Calendar's cells: a day is no
 * button here, "+" shows on a day the pointer is over or the keyboard is in,
 * and on a phone the month becomes one column of the days that hold a row
 * (and today), each named in full, as the Sends calendar does, or a line
 * when it has none.
 *
 * @return string HTML
 */
function ws_wtable_calendar_style()
{
    return '<style>
@layer custom {
    .ws-wt-cal {
        border: 0;
        border-radius: 0 0 var(--pg-radius-card) var(--pg-radius-card);
        box-shadow: none;
    }
    .ws-wt-cal .ws-cal-day {
        cursor: default;
        min-height: 7.5rem;
    }
    .ws-wt-cal .ws-cal-day-top {
        gap: .25rem;
    }
    .ws-wt-cal-day-name,
    .ws-wt-cal-none {
        display: none;
    }
    .ws-wt-cal-none {
        margin: 0;
        padding: .75rem;
    }
    .ws-wt-cal-add {
        margin-inline-start: auto;
        opacity: 0;
    }
    .ws-wt-cal .ws-cal-day:is(:hover, :focus-within, .is-empty) .ws-wt-cal-add {
        opacity: 1;
    }
    .ws-wt-cal .ws-cal-day.is-empty:not(:hover, :focus-within) .ws-wt-cal-add {
        opacity: .45;
    }
    .ws-wt-cal-chip {
        color: var(--pg-fg-body);
    }
    .ws-wt-cal .ws-wt-cal-chip[hidden] {
        display: none;
    }
    .ws-wt-cal-time {
        color: var(--pg-fg-2);
    }
    @media (hover: none) {
        .ws-wt-cal-add {
            opacity: 1;
        }
    }
    @media (max-width: 767.98px) {
        .ws-wt-cal .ws-cal-head {
            display: none;
        }
        .ws-wt-cal .ws-cal-grid {
            grid-template-columns: minmax(0, 1fr);
        }
        .ws-wt-cal .ws-cal-day {
            min-height: 0;
            padding: .5rem .75rem;
            border-right: 0;
        }
        .ws-wt-cal .ws-cal-day:is(.is-empty, .ws-cal-out) {
            display: none;
        }
        .ws-wt-cal-none {
            display: block;
        }
        .ws-wt-cal .ws-cal-day-top {
            justify-content: flex-start;
        }
        .ws-wt-cal-day-name {
            display: inline;
            flex: 1 1 auto;
            margin-inline-start: .5rem;
        }
        .ws-wt-cal-add {
            opacity: 1;
        }
        /* The Work Calendar draws a phone\'s chips as bare bars; a row keeps
           its words and its link. */
        .ws-wt-cal .ws-cal-task.ws-wt-cal-chip {
            height: auto;
            padding: .25rem .5rem;
            margin-bottom: .25rem;
            font-size: .75rem;
            border-radius: var(--ws-radius-xs);
            background: rgba(var(--ws-accent-rgb), .1);
            pointer-events: auto;
        }
        .ws-wt-cal .ws-cal-task.ws-wt-cal-chip > * {
            display: inline;
        }
        .ws-wt-cal .ws-cal-more {
            font-size: .75rem;
        }
    }
}
</style>';
}
