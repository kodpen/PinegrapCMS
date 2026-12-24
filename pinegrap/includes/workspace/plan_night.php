<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - plans that pass midnight. A plan from 22:00 to 06:00 on one day
 * ends on the next day, on the shared plan (schedule.php) and on a person's
 * own (personal_plans.php) alike; the drawers say so while the times are
 * chosen (formParts.night() in workspace.js).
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
 * Whether a timed plan passes midnight by its hours alone: it ends at or
 * before the hour it starts at. Pure.
 *
 * @param string $start_time H:i
 * @param string $end_time   H:i, '' for none
 * @return bool false when either is no time
 */
function ws_plan_night($start_time, $end_time)
{
    $minutes = function ($time) {
        return preg_match('/^([01]?[0-9]|2[0-3]):([0-5][0-9])$/', (string) $time, $m) ? (int) $m[1] * 60 + (int) $m[2] : -1;
    };
    $from = $minutes($start_time);
    $until = $minutes($end_time);

    return ($from >= 0) && ($until >= 0) && ($until <= $from);
}

/**
 * The day a timed plan ends on: the day after its first when it was given
 * one day alone and its hours pass midnight, else the last day given. A day
 * of the calendar, not 24 hours: the clocks may change that night. Pure.
 *
 * @param string $start_day  Y-m-d
 * @param string $end_day    Y-m-d
 * @param string $start_time H:i
 * @param string $end_time   H:i, '' for none
 * @return string Y-m-d
 */
function ws_plan_end_day($start_day, $end_day, $start_time, $end_time)
{
    if (($end_day !== $start_day) || !ws_plan_night($start_time, $end_time)) {
        return $end_day;
    }

    return gmdate('Y-m-d', strtotime($start_day . ' 00:00:00 UTC') + 86400);
}

/**
 * The last day of a plan whose days or hours were changed without naming a
 * new last day: as many days after the first as before, except that the day a
 * night gave it goes with the night (22:00 to 06:00 made 09:00 to 10:00 is
 * one day again). Pure.
 *
 * @param array  $before     the plan as it is: start, end (Y-m-d),
 *                           start_time, end_time (H:i, '' for whole days)
 * @param string $start_day  the first day now
 * @param string $start_time the hours now
 * @param string $end_time
 * @return string Y-m-d
 */
function ws_plan_kept_end_day($before, $start_day, $start_time, $end_time)
{
    $first = strtotime($start_day . ' 00:00:00 UTC');
    $days = (int) round((strtotime($before['end'] . ' 00:00:00 UTC') - strtotime($before['start'] . ' 00:00:00 UTC')) / 86400);

    if (($days === 1) && ws_plan_night($before['start_time'], $before['end_time']) && ($start_time !== '') && !ws_plan_night($start_time, $end_time)) {
        $days = 0;
    }

    return gmdate('Y-m-d', $first + max(0, $days) * 86400);
}
