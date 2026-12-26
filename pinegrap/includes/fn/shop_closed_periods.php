<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The days the shop is closed: a list of periods, each with its first and
 * last day and whether it comes back every year, kept in the config_text row
 * 'shop_closed_periods'. It is the shop's, not one report's: whoever measures
 * a silence in days asks here how many of them count
 * (pg_shop_counted_seconds()). A period that has passed stays in the list, as
 * old gaps between orders are read again each night.
 *
 * Loaded where it is needed, never by functions.php. Days are those of the
 * site's time zone.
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
 * One period from its parts, or what is wrong with it. A period of every year
 * may be given with its last day before its first (1 October to 30 April):
 * the last day is then the next one of that name. Pure.
 *
 * @param string $from    Y-m-d
 * @param string $to      Y-m-d, the first day again for a single day
 * @param bool   $yearly
 * @return array|string  from, to, yearly; else 'date', 'order' or 'long'
 */
function pg_shop_closed_period($from, $to, $yearly)
{
    foreach (array($from, $to) as $day) {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $day, $part) || !checkdate((int) $part[2], (int) $part[3], (int) $part[1])
            || ((int) $part[1] < 1970) || ((int) $part[1] > 2099)) {
            return 'date';
        }
    }

    // ISO days compare as text.
    if ($to < $from) {
        if (!$yearly) {
            return 'order';
        }

        $year = (int) substr($from, 0, 4) + ((substr($to, 4) < substr($from, 4)) ? 1 : 0);
        $to = sprintf('%04d-%02d-%02d', $year, substr($to, 5, 2), min((int) substr($to, 8, 2), (int) date('t', mktime(0, 0, 0, (int) substr($to, 5, 2), 1, $year))));
    }

    if ($yearly && ($to >= sprintf('%04d', (int) substr($from, 0, 4) + 1) . substr($from, 4))) {
        return 'long';
    }

    return array('from' => $from, 'to' => $to, 'yearly' => (bool) $yearly);
}

/**
 * The periods from their stored text, by first day, each once; what is no
 * period is left out. Pure.
 *
 * @param string|array|null $stored
 * @return array  list of pg_shop_closed_period()
 */
function pg_shop_closed_periods_normalize($stored)
{
    $periods = array();

    foreach ((array) (is_string($stored) ? json_decode($stored, true) : $stored) as $row) {
        if (!is_array($row) || !isset($row['from'], $row['to']) || !is_string($row['from']) || !is_string($row['to'])) {
            continue;
        }

        $period = pg_shop_closed_period($row['from'], $row['to'], !empty($row['yearly']));

        if (is_array($period)) {
            $periods[implode('|', $period)] = $period;
        }
    }

    ksort($periods, SORT_STRING);

    return array_values($periods);
}

/**
 * The periods as stored; '' for none, which removes the row. Pure.
 *
 * @param array $periods
 * @return string  JSON
 */
function pg_shop_closed_periods_encode($periods)
{
    $rows = array();

    foreach (pg_shop_closed_periods_normalize($periods) as $period) {
        $rows[] = array('from' => $period['from'], 'to' => $period['to'], 'yearly' => $period['yearly'] ? 1 : 0);
    }

    return $rows ? (string) json_encode($rows) : '';
}

/**
 * The shop's closed periods.
 *
 * @return array  pg_shop_closed_periods_normalize()
 */
function pg_shop_closed_periods()
{
    return pg_shop_closed_periods_normalize(pg_config_text('shop_closed_periods'));
}

/**
 * The periods as times: each from the midnight its first day begins to the
 * midnight after its last, in time order, those that overlap or touch joined.
 * A yearly period stands in every year, also before the one it was given
 * with. On 29 February it begins on 1 March, or ends on 28 February, in a
 * year without that day. Pure but for the site's time zone.
 *
 * @param array $periods  pg_shop_closed_periods_normalize()
 * @param int   $until    periods beginning after it are left out
 * @return array  list of array(start, end, closed seconds before the start)
 */
function pg_shop_closed_ranges($periods, $until)
{
    $spans = array();
    $last_year = (int) date('Y', (int) $until);

    foreach ($periods as $period) {
        list($from_year, $from_month, $from_day) = array_map('intval', explode('-', $period['from']));
        list($to_year, $to_month, $to_day) = array_map('intval', explode('-', $period['to']));
        $years = $period['yearly'] ? range(1969, max(1969, $last_year)) : array($from_year);

        foreach ($years as $year) {
            $end_year = $year + $to_year - $from_year;
            $start = mktime(0, 0, 0, $from_month, $from_day, $year);
            $days = (int) date('t', mktime(0, 0, 0, $to_month, 1, $end_year));
            $end = mktime(0, 0, 0, $to_month, min($to_day, $days) + 1, $end_year);

            if (($start < $end) && ($start <= (int) $until)) {
                $spans[] = array($start, $end);
            }
        }
    }

    sort($spans);
    $ranges = array();
    $closed = 0;

    foreach ($spans as $span) {
        $last = count($ranges) - 1;

        if (($last >= 0) && ($span[0] <= $ranges[$last][1])) {
            $longer = max(0, $span[1] - $ranges[$last][1]);
            $ranges[$last][1] += $longer;
            $closed += $longer;
            continue;
        }

        $ranges[] = array($span[0], $span[1], $closed);
        $closed += $span[1] - $span[0];
    }

    return $ranges;
}

/**
 * The place of the last range that began by a time, -1 for none. Pure.
 *
 * @param array $ranges  pg_shop_closed_ranges()
 * @param int   $time
 * @return int
 */
function pg_shop_closed_place($ranges, $time)
{
    $low = 0;
    $high = count($ranges) - 1;

    while ($low <= $high) {
        $middle = ($low + $high) >> 1;

        if ($ranges[$middle][0] <= $time) {
            $low = $middle + 1;
        } else {
            $high = $middle - 1;
        }
    }

    return $high;
}

/**
 * How much of the time between two moments counts: all of it but what lies in
 * a closed period. In seconds, so the caller rounds to days as it did. Pure.
 *
 * @param array $ranges  pg_shop_closed_ranges()
 * @param int   $from
 * @param int   $to
 * @return int
 */
function pg_shop_counted_seconds($ranges, $from, $to)
{
    $closed = array();

    foreach (array((int) $from, (int) $to) as $time) {
        $place = pg_shop_closed_place($ranges, $time);
        $closed[] = ($place < 0) ? 0 : $ranges[$place][2] + min($time, $ranges[$place][1]) - $ranges[$place][0];
    }

    return (int) $to - (int) $from - ($closed[1] - $closed[0]);
}

/**
 * The end of the closed period a moment lies in, 0 when the shop is open.
 * Pure.
 *
 * @param array $ranges  pg_shop_closed_ranges()
 * @param int   $time
 * @return int  the midnight after its last day
 */
function pg_shop_closed_until($ranges, $time)
{
    $place = pg_shop_closed_place($ranges, (int) $time);

    return (($place >= 0) && ((int) $time < $ranges[$place][1])) ? $ranges[$place][1] : 0;
}

/**
 * When the shop last opened again before a moment, 0 for never. Pure.
 *
 * @param array $ranges  pg_shop_closed_ranges()
 * @param int   $time
 * @return int  the midnight after a period's last day
 */
function pg_shop_closed_opened($ranges, $time)
{
    $place = pg_shop_closed_place($ranges, (int) $time);

    if (($place >= 0) && ((int) $time < $ranges[$place][1])) {
        $place--;
    }

    return ($place >= 0) ? $ranges[$place][1] : 0;
}

/**
 * Whether two lists count the days up to a moment differently; a period still
 * to come, or a running one made longer, changes nothing yet. Pure but for
 * the site's time zone.
 *
 * @param array $one    pg_shop_closed_periods_normalize()
 * @param array $other
 * @param int   $now
 * @return bool
 */
function pg_shop_closed_differs($one, $other, $now)
{
    $past = array();

    foreach (array($one, $other) as $index => $periods) {
        $past[$index] = array();

        foreach (pg_shop_closed_ranges($periods, (int) $now) as $range) {
            $past[$index][] = array($range[0], min((int) $now, $range[1]));
        }
    }

    return $past[0] !== $past[1];
}

/**
 * The periods from the posted rows (closed[…][from, to, yearly]). A row
 * without dates is no period. Pure but for the words and the site's date form.
 *
 * @param mixed $posted
 * @return array  periods; rows (as typed, with their error) when one of them
 *                is refused, else none
 */
function pg_shop_closed_periods_from_post($posted)
{
    $periods = array();
    $rows = array();
    $refused = false;
    $errors = array(
        'date' => lang('Give the first and the last day of the period.'),
        'order' => lang('The last day is before the first day.'),
        'long' => lang('A period that comes back every year is shorter than a year.'),
    );

    foreach (is_array($posted) ? $posted : array() as $row) {
        $text = array();

        foreach (array('from', 'to') as $part) {
            $text[$part] = (is_array($row) && isset($row[$part]) && is_scalar($row[$part])) ? trim((string) $row[$part]) : '';
        }

        if (($text['from'] === '') && ($text['to'] === '')) {
            continue;
        }

        $yearly = !empty($row['yearly']);
        $to = pg_date_input_iso($text['to']);
        $period = (($text['to'] !== '') && ($to === '')) ? 'date' : pg_shop_closed_period(pg_date_input_iso($text['from']), $to, $yearly);
        $error = '';

        if (is_array($period)) {
            $periods[] = $period;
        } else {
            $refused = true;
            $error = (($period === 'date') && ($text['from'] !== '') && ($text['to'] !== '')) ? lang('This is not a date.') : $errors[$period];
        }

        $rows[] = array('from' => pg_date_input_iso($text['from']), 'to' => $to, 'yearly' => $yearly, 'error' => $error);
    }

    return array('periods' => pg_shop_closed_periods_normalize($periods), 'rows' => $refused ? $rows : array());
}

/**
 * One row of the form.
 *
 * @param string|int $index  its place in the posted names
 * @param array      $row    from, to, yearly, optional error
 * @return string HTML
 */
function pg_shop_closed_periods_row_html($index, $row)
{
    $name = 'closed[' . $index . ']';
    $id = 'closed_' . $index;
    $error = isset($row['error']) ? (string) $row['error'] : '';
    $day = function ($part, $label) use ($name, $id, $row, $error) {
        return '<div><label class="pg-field-label" for="' . h($id . '_' . $part) . '">' . h($label) . '</label>'
            . '<span class="d-inline-block" style="width:9rem"><input type="date" data-pg-date class="pg-input" id="' . h($id . '_' . $part) . '" name="' . h($name . '[' . $part . ']') . '" min="1970-01-01" max="2099-12-31" value="' . h(isset($row[$part]) ? $row[$part] : '') . '"'
            . (($error !== '') ? ' aria-invalid="true" aria-describedby="' . h($id) . '_error"' : '') . '></span></div>';
    };

    return '<div class="pg-card-inner-row flex-wrap align-items-end" role="group" aria-label="' . h(lang('Closed period')) . '" data-pg-closed-row>'
        . $day('from', lang('First day')) . $day('to', lang('Last day'))
        . '<label class="pg-field-label d-inline-flex align-items-center gap-2 mb-0 py-2"><input type="checkbox" class="check" name="' . h($name) . '[yearly]" value="1"' . (!empty($row['yearly']) ? ' checked' : '') . '>' . h(lang('Every year')) . '</label>'
        . '<button type="button" class="pg-icon-button ms-auto" data-pg-closed-remove aria-label="' . h(lang('Remove')) . '" title="' . h(lang('Remove')) . '"><span class="bi bi-x-lg" aria-hidden="true"></span></button>'
        . (($error !== '') ? '<div class="pg-field-help pg-field-error w-100" id="' . h($id) . '_error">' . h($error) . '</div>' : '')
        . '</div>';
}

/**
 * The list of periods as a part of a form. An empty row stands ready without
 * JavaScript; emptied dates remove a period.
 *
 * @param array $rows  pg_shop_closed_periods() or the rows of
 *                     pg_shop_closed_periods_from_post()
 * @return string HTML
 */
function pg_shop_closed_periods_fields_html($rows)
{
    $list = '';

    foreach (array_values($rows) as $index => $row) {
        $list .= pg_shop_closed_periods_row_html($index, $row);
    }

    return '<fieldset id="pg_closed_periods" class="mt-5" aria-describedby="pg_closed_periods_help" data-pg-closed data-next="' . count($rows) . '">
                    <legend class="pg-field-label">' . h(lang('Closed periods')) . '</legend>
                    <input type="hidden" name="closed_periods" value="1">
                    <div class="pg-field-help mb-3" id="pg_closed_periods_help">' . h(lang('Days the shop is closed do not count as silence, nor between two orders. Leave a past period in the list: old orders are read again each night. Every year counts for past years too.')) . '</div>
                    <div class="pg-card-inner mb-3" data-pg-closed-list>' . $list . '</div>
                    <noscript><div class="pg-card-inner mb-3">' . pg_shop_closed_periods_row_html(count($rows), array()) . '</div></noscript>
                    <template data-pg-closed-template>' . pg_shop_closed_periods_row_html('__row__', array()) . '</template>
                    <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-closed-add><span class="bi bi-plus-lg" aria-hidden="true"></span>' . h(lang('Add a period')) . '</button>
                </fieldset>
                ' . get_date_picker_format() . pg_fields_script() . '
                <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/shop_closed_periods.js?v=' . filemtime(PG_FUNCTIONS_DIR . '/assets/js/shop_closed_periods.js') . '"></script>';
}
