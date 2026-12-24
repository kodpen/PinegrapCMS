<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The date range of the panel's list screens (orders, contacts, submitted
 * forms, the reports): the month, the week and the year the period navigator's
 * arrows move to, the day a week starts on, the range put the right way round and
 * written as a heading; and the whole weeks a calendar grid draws.
 *
 * A range is the six values the screens keep in their session and read from
 * the address: start_month, start_day, start_year, stop_month, stop_day and
 * stop_year, each a zero-padded string ('09', '05', '2026').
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
 * The whole calendar month a timestamp falls in, as a range.
 *
 * @param int $timestamp any moment of the month
 * @return array start_month, start_day, start_year, stop_month, stop_day, stop_year
 */
function pg_list_period_month($timestamp)
{
    return array(
        'start_month' => date('m', $timestamp),
        'start_day'   => '01',
        'start_year'  => date('Y', $timestamp),
        'stop_month'  => date('m', $timestamp),
        'stop_day'    => date('t', $timestamp),
        'stop_year'   => date('Y', $timestamp),
    );
}

/**
 * The range with its start and stop the right way round. Start and End are
 * two separate pickers, so an End before the Start reached the query as
 * start <= t <= stop and the list came out empty without a word; the range
 * is swapped instead, as the audit trail and ERP Profit read it.
 *
 * @param array $range the six start_/stop_ parts (zero-padded strings);
 *                     other keys are kept as they are
 * @return array the range, its start and stop parts swapped when the start
 *               day comes after the stop day
 */
function pg_list_period_ordered(array $range)
{
    $start = mktime(0, 0, 0, (int) ($range['start_month'] ?? 0), (int) ($range['start_day'] ?? 0), (int) ($range['start_year'] ?? 0));
    $stop = mktime(0, 0, 0, (int) ($range['stop_month'] ?? 0), (int) ($range['stop_day'] ?? 0), (int) ($range['stop_year'] ?? 0));

    if ($start > $stop) {
        foreach (array('month', 'day', 'year') as $part) {
            list($range['start_' . $part], $range['stop_' . $part]) = array($range['stop_' . $part] ?? '', $range['start_' . $part] ?? '');
        }
    }

    return $range;
}

/**
 * The default range of a list screen: a month (31 calendar days, so a clock
 * change in between moves no day) ago, or the day of
 * $start when one is given (the contacts list starts with the oldest
 * contact), to the day of $now.
 *
 * @param int      $now   the current time
 * @param int|null $start the first day's timestamp; a month before $now when null
 * @return array start_month, start_day, start_year, stop_month, stop_day, stop_year
 */
function pg_list_period_default($now, $start = null)
{
    $month_ago = ($start === null) ? pg_calendar_days_later(-31, $now) : (int) $start;

    return array(
        'start_month' => date('m', $month_ago),
        'start_day'   => date('d', $month_ago),
        'start_year'  => date('Y', $month_ago),
        'stop_month'  => date('m', $now),
        'stop_day'    => date('d', $now),
        'stop_year'   => date('Y', $now),
    );
}

/**
 * Whether two ranges name the same days: each of the six parts the same
 * number, so '1' and '01' match; a part that is not digits matches nothing.
 *
 * @param array $a a range
 * @param array $b a range
 * @return bool
 */
function pg_list_period_same_range(array $a, array $b)
{
    foreach (array('start_month', 'start_day', 'start_year', 'stop_month', 'stop_day', 'stop_year') as $key) {
        $left = (string) ($a[$key] ?? '');
        $right = (string) ($b[$key] ?? '');

        if (!ctype_digit($left) || !ctype_digit($right) || ((int) $left !== (int) $right)) {
            return false;
        }
    }

    return true;
}

/**
 * A list screen's remembered date range for this request. Unless the user
 * picked a range, it is a month ago to today, worked out on every request:
 * a default kept in the session stayed on the day it was written, so after
 * midnight an open session left out the day's rows. A range that comes in the
 * request is marked as picked ('range_picked') and stays until the screen is
 * reset, unless it is the whole default range (a filter form sends its date
 * pickers filled with it), which ends a pick instead; a part of it that is not a number of up to four digits falls back to
 * the default (mktime() throws for one). The range is put the right way round.
 *
 * @param array    $state   the screen's session values (other keys are kept)
 * @param array    $request the request's values ($_REQUEST)
 * @param int      $now     the current time
 * @param int|null $start   the default range's first day (pg_list_period_default())
 * @return array the session values with the six start_/stop_ parts set
 */
function pg_list_period_state(array $state, array $request, $now, $start = null)
{
    $defaults = pg_list_period_default($now, $start);

    $sent = array();

    foreach (array_keys($defaults) as $key) {
        if (isset($request[$key]) && is_string($request[$key])) {
            $sent[$key] = trim($request[$key]);
        }
    }

    // A filter form (the orders' and submitted forms' Advanced Filters) sends
    // its date pickers with every other filter, filled with the default. A
    // whole range equal to today's default, or to yesterday's for a form
    // drawn before midnight and sent after it, is not a pick: kept as one,
    // it stayed on that day and hid the next day's rows.
    if ((count($sent) === count($defaults))
        && (pg_list_period_same_range($sent, $defaults)
            || pg_list_period_same_range($sent, pg_list_period_default(strtotime('-1 day', $now), $start)))) {
        unset($state['range_picked']);
        $sent = array();
    }

    foreach ($sent as $key => $value) {
        $state[$key] = $value;
        $state['range_picked'] = true;
    }

    $picked = !empty($state['range_picked']);

    foreach ($defaults as $key => $value) {
        if (!$picked || !preg_match('/^\d{1,4}$/', (string) ($state[$key] ?? ''))) {
            $state[$key] = $value;
        }
    }

    return pg_list_period_ordered($state);
}

/**
 * The months the ‹ Month › arrows move to: the whole month before and the
 * whole month after the LAST month on screen. Stepping from the first month
 * skipped a month on any range that crosses one (the default "26 September -
 * 27 October" went back to August) and went to the year 2020 on the contacts'
 * all-time range, so a multi-month range steps from its last month too.
 *
 * @param array $range the range on screen; a missing or impossible stop
 *                     month counts as this month
 * @return array array('previous' => range, 'next' => range)
 */
function pg_list_period_month_steps($range)
{
    $month = (int) ($range['stop_month'] ?? 0);
    $year = (int) ($range['stop_year'] ?? 0);

    if (($month < 1) || ($month > 12)) {
        $month = (int) date('n');
    }

    if ($year < 1) {
        $year = (int) date('Y');
    }

    // mktime() rolls month 0 and month 13 into the neighbouring years.
    return array(
        'previous' => pg_list_period_month(mktime(0, 0, 0, $month - 1, 1, $year)),
        'next'     => pg_list_period_month(mktime(0, 0, 0, $month + 1, 1, $year)),
    );
}

/**
 * The years the ‹ Year › arrows move to: the whole year before and the whole
 * year after the LAST year on screen, as the month arrows step from the last
 * month. Stepping from the first year skipped the year that just ended on a
 * January range ("4 December 2026 - 2 January 2027" went back to 2025).
 *
 * @param array $range the range on screen; a missing stop year counts as
 *                     this year
 * @return array array('previous' => range, 'next' => range)
 */
function pg_list_period_year_steps($range)
{
    $year = (int) ($range['stop_year'] ?? 0);

    if ($year < 1) {
        $year = (int) date('Y');
    }

    $steps = array();

    foreach (array('previous' => $year - 1, 'next' => $year + 1) as $step => $to) {
        $to = sprintf('%04d', $to);

        $steps[$step] = array(
            'start_month' => '01',
            'start_day'   => '01',
            'start_year'  => $to,
            'stop_month'  => '12',
            'stop_day'    => '31',
            'stop_year'   => $to,
        );
    }

    return $steps;
}

/**
 * The day a week starts on in a language, as date('w') counts it: 1 (Monday)
 * in Turkish and German, 0 (Sunday) in English - the shipped list's
 * first_day, the same choice the date pickers make (get_date_picker_format()).
 *
 * @param string|null $code a panel language code; null for the panel's own
 * @return int 0 or 1
 */
function pg_list_period_week_first_day($code = null)
{
    if ($code === null) {
        $code = (string) lang(array('info' => ''));
    }

    return pg_software_language_first_day($code);
}

/**
 * The seven-day week a timestamp falls in, moved by a number of weeks, as a
 * range. Day arithmetic through mktime() keeps a week across a daylight
 * saving change whole, where adding 86400-second days lands an hour off.
 *
 * @param int $timestamp any moment of the week
 * @param int $offset    weeks to move: -1 the week before, 1 the week after
 * @param int $first_day the day the week starts on, 0 (Sunday) to 6
 * @return array start_month, start_day, start_year, stop_month, stop_day, stop_year
 */
function pg_list_period_week($timestamp, $offset, $first_day)
{
    $month = (int) date('n', $timestamp);
    $year = (int) date('Y', $timestamp);
    $day = (int) date('j', $timestamp) - (((int) date('w', $timestamp) - $first_day + 7) % 7) + (7 * $offset);

    $start = mktime(0, 0, 0, $month, $day, $year);
    $stop = mktime(0, 0, 0, $month, $day + 6, $year);

    return array(
        'start_month' => date('m', $start),
        'start_day'   => date('d', $start),
        'start_year'  => date('Y', $start),
        'stop_month'  => date('m', $stop),
        'stop_day'    => date('d', $stop),
        'stop_year'   => date('Y', $stop),
    );
}

/**
 * The weeks the ‹ Week › arrows and the "This week" item move to: the week
 * before and the week after the one the range starts in, and this week.
 *
 * @param array    $range     the range on screen; a missing start counts as today
 * @param int|null $first_day the day the week starts on; the panel
 *                            language's (pg_list_period_week_first_day()) when null
 * @param int|null $now       the current time; time() when null
 * @return array array('previous' => range, 'current' => range, 'next' => range)
 */
function pg_list_period_week_steps($range, $first_day = null, $now = null)
{
    if ($first_day === null) {
        $first_day = pg_list_period_week_first_day();
    }

    if ($now === null) {
        $now = time();
    }

    $month = (int) ($range['start_month'] ?? 0);
    $day = (int) ($range['start_day'] ?? 0);
    $year = (int) ($range['start_year'] ?? 0);

    $start = (checkdate($month, $day, $year)) ? mktime(0, 0, 0, $month, $day, $year) : $now;

    return array(
        'previous' => pg_list_period_week($start, -1, $first_day),
        'current'  => pg_list_period_week($now, 0, $first_day),
        'next'     => pg_list_period_week($start, 1, $first_day),
    );
}

/**
 * The days of the whole weeks a calendar draws: those that hold a month
 * ('Y-m'), or the one week that holds a day ('Y-m-d'). Their number is a
 * multiple of seven, and every seventh one is the day the week starts on.
 *
 * @param string   $period    a real month (Y-m) or a real day (Y-m-d)
 * @param int|null $first_day the day the week starts on, 0 (Sunday) to 6; the
 *                            panel language's (pg_list_period_week_first_day())
 *                            when null
 * @return string[] the days in order, each Y-m-d
 */
function pg_list_period_whole_weeks($period, $first_day = null)
{
    if ($first_day === null) {
        $first_day = pg_list_period_week_first_day();
    }

    $whole_month = (strlen($period) === 7);
    // Counted at noon: a clock change never moves a day.
    $start = strtotime($period . ($whole_month ? '-01' : '') . ' 12:00:00');
    $before = ((int) date('w', $start) - (int) $first_day + 7) % 7;
    $count = (int) ceil(($before + ($whole_month ? (int) date('t', $start) : 1)) / 7) * 7;
    $days = array();

    for ($i = 0; $i < $count; $i++) {
        $days[] = date('Y-m-d', strtotime(($i - $before) . ' days', $start));
    }

    return $days;
}

/**
 * The range of two 'Y-m-d' dates, for a screen that keeps its period as
 * dates (the shipping report's start_date / end_date).
 *
 * @param string $start first day, 'Y-m-d'
 * @param string $stop  last day, 'Y-m-d'
 * @return array start_month, start_day, start_year, stop_month, stop_day, stop_year
 */
function pg_list_period_range_from_dates($start, $stop)
{
    $start = strtotime((string) $start);
    $stop = strtotime((string) $stop);

    return array(
        'start_month' => date('m', $start), 'start_day' => date('d', $start), 'start_year' => date('Y', $start),
        'stop_month' => date('m', $stop), 'stop_day' => date('d', $stop), 'stop_year' => date('Y', $stop),
    );
}

/**
 * Whether a report screen's settings drawer opens by itself, and why. An
 * address that carries a period (the start_* parts, a preset in `p`) or a
 * page of the list belongs to someone who is already reading the report.
 * Pure.
 *
 * @param array $request             $_GET
 * @param bool  $has_results         a saved or a ready report is open
 * @param bool  $returned_with_error a save came back with an error
 * @return string 'error', 'new' (a plain new report was arrived at; the
 *                script leaves it shut on Back, Forward and a reload) or
 *                '' for shut
 */
function pg_list_period_settings_open(array $request, $has_results, $returned_with_error)
{
    if ($returned_with_error) {
        return 'error';
    }

    if ($has_results || isset($request['start_month']) || isset($request['p']) || isset($request['detail_page'])) {
        return '';
    }

    return 'new';
}

/**
 * One date of a range in the site's date order with the month's name in
 * the panel language: '26 September 2026' or 'September 26, 2026'; short,
 * '26 Sep 2026' or 'Sep 26, 2026'.
 *
 * @param array  $range       the range
 * @param string $which       'start' or 'stop'
 * @param string $date_format 'day_month' or 'month_day'
 * @param bool   $short       the month's short name
 * @param string|null $language a software language code; the active one
 *                              when null ('31. Okt. 2026' in German,
 *                              pg_date_day_dot(); '31 de octubre de
 *                              2026' in Spanish, pg_date_of_word())
 * @return string
 */
function pg_list_period_date($range, $which, $date_format, $short = false, $language = null)
{
    $number = (int) ($range[$which . '_month'] ?? 0);
    $short_names = array_combine(range(1, 12), array_values(pg_short_month_names()));
    $month = ($short && isset($short_names[$number]))
        ? $short_names[$number]
        : get_month_name_from_number(sprintf('%02d', $number));
    $day = (int) ($range[$which . '_day'] ?? 0);
    $year = (int) ($range[$which . '_year'] ?? 0);

    if ($date_format === 'month_day') {
        return $month . ' ' . $day . ', ' . $year;
    }

    // The word joins the month's full name only: '31 oct 2026'.
    $of = $short ? '' : pg_date_of_word($language, $date_format);
    if ($of !== '') {
        return $day . ' ' . $of . ' ' . $month . ' ' . $of . ' ' . $year;
    }

    return $day . (pg_date_day_dot($language, $date_format) ? '. ' : ' ') . $month . ' ' . $year;
}

/**
 * The range as the heading beside the period navigator, both dates in the
 * site's date order ('26 September 2026 – 27 October 2026'); a one-day
 * range is written once. Not escaped.
 *
 * Short, the months are their short names and a range inside one year
 * names the year once at its end ('22 Oct – 22 Nov 2026',
 * 'Oct 22 – Nov 22, 2026'), for a bar that must stay one row.
 *
 * @param array       $range       the range on screen
 * @param string|null $date_format 'day_month' or 'month_day'; the site's
 *                                 DATE_FORMAT when null
 * @param bool        $short       short month names, the year once
 * @param string|null $language    a software language code; the active
 *                                 one when null
 * @return string
 */
function pg_list_period_heading($range, $date_format = null, $short = false, $language = null)
{
    if ($date_format === null) {
        $date_format = defined('DATE_FORMAT') ? DATE_FORMAT : 'month_day';
    }

    $start = pg_list_period_date($range, 'start', $date_format, $short, $language);
    $stop = pg_list_period_date($range, 'stop', $date_format, $short, $language);

    if ($start === $stop) {
        return $start;
    }

    if ($short && ((int) ($range['start_year'] ?? 0) === (int) ($range['stop_year'] ?? 0))) {
        $year = (int) ($range['start_year'] ?? 0);
        $suffix = ($date_format === 'month_day') ? ', ' . $year : ' ' . $year;
        $start = substr($start, 0, -strlen($suffix));
    }

    return $start . ' – ' . $stop;
}
