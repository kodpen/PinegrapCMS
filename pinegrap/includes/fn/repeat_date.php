<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The k-th date of a record that repeats every few days, weeks, months or
 * years: a task series, a personal plan, a repeating expense or invoice of
 * the ERP. Loaded by the files that ask it, not by functions.php.
 *
 * workspace_recurrence.js works the same dates out in the browser (nth()): a
 * change here goes there too.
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
 * The k-th date counted from the first one (k = 0). A month or a year that
 * has no such day takes its last day, and the next one that has it is back on
 * it: from 31 January, 28 February and then 31 March. Pure.
 *
 * @param string   $first     Y-m-d
 * @param string   $frequency daily, weekly or yearly; anything else is monthly
 * @param int      $interval  every how many of them, at least 1
 * @param int      $k         a negative one is read as 0
 * @param int|null $day       the day of the month to keep, for a monthly or
 *                            yearly rule whose first date may already be cut
 *                            to a short month's end; the first date's own day
 *                            when null
 * @return string Y-m-d
 */
function pg_repeat_date($first, $frequency, $interval, $k, $day = null)
{
    $year = (int) substr((string) $first, 0, 4);
    $month = (int) substr((string) $first, 5, 2);
    $first_day = (int) substr((string) $first, 8, 2);
    $step = max(1, (int) $interval) * max(0, (int) $k);

    // Counted in UTC, where every day has 24 hours.
    if (($frequency === 'daily') || ($frequency === 'weekly')) {
        return gmdate('Y-m-d', gmmktime(0, 0, 0, $month, $first_day + $step * (($frequency === 'weekly') ? 7 : 1), $year));
    }

    $months = ($month - 1) + $step * (($frequency === 'yearly') ? 12 : 1);
    $year += intdiv($months, 12);
    $month = ($months % 12) + 1;
    $last = (int) gmdate('t', gmmktime(0, 0, 0, $month, 1, $year));

    return sprintf('%04d-%02d-%02d', $year, $month, min(($day === null) ? $first_day : max(1, (int) $day), $last));
}
