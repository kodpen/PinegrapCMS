<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The calendar grid the server draws, in the Work Calendar's look (.ws-cal):
 * the weekday heads and a cell a day over the whole weeks of a month, or over
 * one week. Communication's Sends calendar and a Data table's calendar draw
 * it. The grid knows days only: what stands on a day, its links and who may
 * see it are the screen's, which hands them in as parts.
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

/**
 * The days a grid draws (pg_list_period_whole_weeks()): the whole weeks that
 * hold a month, or the one week that holds a day.
 *
 * @param string   $period    a real month (Y-m) or a real day (Y-m-d)
 * @param string   $today     Y-m-d
 * @param int|null $first_day the day the week starts on, 0 (Sunday) to 6; the
 *                            panel language's when null
 * @return array[] date, day (number), in_range (in the month asked; a week's
 *                 days always are), today, weekend
 */
function pg_calendar_grid_days($period, $today, $first_day = null)
{
    $whole_month = (strlen($period) === 7);
    $days = array();

    foreach (pg_list_period_whole_weeks($period, $first_day) as $date) {
        $days[] = array(
            'date'     => $date,
            'day'      => (int) substr($date, 8),
            'in_range' => !$whole_month || (substr($date, 0, 7) === $period),
            'today'    => ($date === $today),
            'weekend'  => ((int) date('N', strtotime($date . ' 12:00:00')) >= 6),
        );
    }

    return $days;
}

/**
 * The weekdays' short names by their number, 1 Monday to 7 Sunday.
 *
 * @return array 1..7 => name
 */
function pg_calendar_grid_weekdays()
{
    return array(1 => lang('Mon'), 2 => lang('Tue'), 3 => lang('Wed'), 4 => lang('Thu'), 5 => lang('Fri'), 6 => lang('Sat'), 7 => lang('Sun'));
}

/**
 * A day's chips: the first few, then the rest behind "N more".
 *
 * @param array    $items what stands on the day, in order
 * @param int      $shown how many are listed
 * @param callable $chip  function ($item, bool $extra): string HTML; $extra
 *                        is true past the limit, where a screen draws the chip
 *                        hidden or gives ''
 * @param callable $more  function (int $rest): string HTML of the "N more"
 *                        control, called only when there is a rest
 * @return string HTML
 */
function pg_calendar_grid_chips_html($items, $shown, $chip, $more)
{
    $html = '';

    foreach (array_values($items) as $place => $item) {
        $html .= call_user_func($chip, $item, $place >= $shown);
    }

    return $html . ((count($items) > $shown) ? call_user_func($more, count($items) - $shown) : '');
}

/**
 * The grid: the weekday heads, read off the first seven days, and a cell a
 * day with its number, its full name (hidden until a phone lists the days one
 * under the other) and what the screen draws in it. A day with nothing on it
 * is marked is-empty, unless it is today.
 *
 * @param array[] $days  pg_calendar_grid_days()
 * @param array   $items date (Y-m-d) => what stands on that day, in the shape
 *                       'body' reads; a day without anything is left out. An
 *                       item over several days stands under each of them
 * @param array   $parts class: the grid's own classes;
 *                       name: the class of a day's full name;
 *                       date_text: function (string $date): string, the date
 *                       as the screen writes it, not escaped;
 *                       body: function (array $day, array $items): string HTML
 *                       under the day's head;
 *                       optional: id: the grid's id; day: a class of every
 *                       cell; number: function (array $day, string $label):
 *                       string HTML in place of the plain day number; tools:
 *                       function (array $day, string $label): string HTML at
 *                       the end of the day's head; after: HTML under the days,
 *                       inside the grid's box
 * @return string HTML
 */
function pg_calendar_grid_html($days, $items, $parts)
{
    $names = pg_calendar_grid_weekdays();
    $head = '';
    $cells = '';

    foreach (array_slice($days, 0, 7) as $day) {
        $head .= '<div' . ($day['weekend'] ? ' class="ws-cal-weekend"' : '') . '>' . h($names[(int) date('N', strtotime($day['date'] . ' 12:00:00'))]) . '</div>';
    }

    foreach ($days as $day) {
        $on_day = (array) ($items[$day['date']] ?? array());
        $label = $names[(int) date('N', strtotime($day['date'] . ' 12:00:00'))] . ' ' . call_user_func($parts['date_text'], $day['date']);
        $classes = 'ws-cal-day' . (empty($parts['day']) ? '' : ' ' . $parts['day']) . ($day['in_range'] ? '' : ' ws-cal-out') . ($day['today'] ? ' ws-cal-today' : '')
            . ($day['weekend'] ? ' ws-cal-weekend' : '') . ((empty($on_day) && !$day['today']) ? ' is-empty' : '');

        $cells .= '<div class="' . h($classes) . '" role="listitem" aria-label="' . h($label) . '">'
            . '<div class="ws-cal-day-top">'
            . (isset($parts['number']) ? call_user_func($parts['number'], $day, $label) : '<span class="ws-cal-num">' . (int) $day['day'] . '</span>')
            . '<span class="' . h($parts['name']) . ' pg-text-meta">' . h($label) . '</span>'
            . (isset($parts['tools']) ? call_user_func($parts['tools'], $day, $label) : '') . '</div>'
            . call_user_func($parts['body'], $day, $on_day) . '</div>';
    }

    return '<div' . (isset($parts['id']) ? ' id="' . h($parts['id']) . '"' : '') . ' class="ws-cal ' . h($parts['class']) . '">'
        . '<div class="ws-cal-head" aria-hidden="true">' . $head . '</div>'
        . '<div class="ws-cal-grid" role="list">' . $cells . '</div>'
        . ($parts['after'] ?? '') . '</div>';
}
