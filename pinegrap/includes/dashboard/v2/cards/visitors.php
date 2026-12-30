<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Visitor summaries card: visits, page views and pages per visit for
 * the period (under the visits, how many saw no page), a line of visits (hours for today, days for 7 and 30 days)
 * with the previous period or last year dashed beside it, and the most read
 * content. Read from the hourly rollups widget 5 reads
 * (pg_visitor_stats_range(), pg_visitor_top_content()); only the visits that
 * saw no page come from the figures module (pg_visitor_no_page_visits():
 * the daily summary, the raw rows for the days it does not cover).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

// pg_dashboard_days_back() and pg_dashboard_year_back().
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

/**
 * The dates a period covers and the dates it is compared with.
 *
 * @param int $period  0 today, 1 last 7 days, 2 last 30 days
 * @param int $compare 0 the period before, 1 the same dates a year ago, 2 none
 *                     (the edit mode's Compare: previous period, last year, off)
 * @param int $now
 * @return array dates (Y-m-d, oldest first), compare (same length, or empty),
 *               before (the period before, for the change figure), hourly
 */
function pg_dashboard_v2_visitor_dates($period, $compare, $now)
{
    $days = array(0 => 1, 1 => 7, 2 => 30);
    $count = $days[$period] ?? 1;

    $dates = array();
    $before = array();
    $last_year = array();

    // Days are stepped with strtotime(): across a clock change a day is not
    // 86,400 seconds.
    for ($i = $count - 1; $i >= 0; $i--) {
        $day = strtotime('-' . $i . ' days', $now);
        $dates[] = date('Y-m-d', $day);
        $before[] = date('Y-m-d', strtotime('-' . ($i + $count) . ' days', $now));
    }

    // A year ago, from the last day back: 29 February is set against the 28th,
    // so the days before it move one back and no day is taken twice.
    for ($i = 0; $i < $count; $i++) {
        $date = date('Y-m-d', pg_dashboard_year_back(strtotime('-' . $i . ' days', $now)));

        if ($last_year && ($date >= $last_year[0])) {
            $date = date('Y-m-d', strtotime($last_year[0] . ' -1 day'));
        }

        array_unshift($last_year, $date);
    }

    return array(
        'dates'   => $dates,
        'before'  => $before,
        'compare' => ($compare === 0) ? $before : (($compare === 1) ? $last_year : array()),
        'hourly'  => ($count === 1),
    );
}

/**
 * The plotted series from the rollup rows: one point an hour for a single
 * day (up to $upto_hour), else one point a day (the last day up to
 * $upto_hour).
 *
 * @param array $stats     date => hour => array(visitors, page_views)
 * @param array $dates
 * @param bool  $hourly
 * @param int   $upto_hour the last hour counted, 23 for a whole day
 * @return array visits (points), views (total)
 */
function pg_dashboard_v2_visitor_series($stats, $dates, $hourly, $upto_hour = 23)
{
    $points = array();
    $views = 0;

    if ($hourly) {
        $date = (string) reset($dates);
        $points = array_fill(0, (int) $upto_hour + 1, 0);

        foreach ((array) ($stats[$date] ?? array()) as $hour => $values) {
            $hour = (int) $hour;

            if ($hour <= $upto_hour) {
                $points[$hour] = (int) $values['visitors'];
                $views += (int) $values['page_views'];
            }
        }

        return array('visits' => $points, 'views' => $views);
    }

    $last = (string) end($dates);

    foreach ($dates as $date) {
        $sum = 0;

        foreach ((array) ($stats[$date] ?? array()) as $hour => $values) {
            // Only the last day is cut at $upto_hour: the earlier period's
            // last day set against today, which has not ended yet.
            if (((string) $date === $last) && ((int) $hour > (int) $upto_hour)) {
                continue;
            }

            $sum += (int) $values['visitors'];
            $views += (int) $values['page_views'];
        }

        $points[] = $sum;
    }

    return array('visits' => $points, 'views' => $views);
}

/**
 * The rollup rows of a set of dates (one range read per set).
 *
 * @param array $dates oldest first
 * @return array
 */
function pg_dashboard_v2_visitor_stats($dates)
{
    if (empty($dates)) {
        return array();
    }

    return pg_visitor_stats_range(reset($dates), end($dates));
}

function pg_dashboard_v2_card_visitors($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('visitors', $user)) {
        return array('status' => 'denied');
    }

    $now = time();
    $range = pg_dashboard_v2_visitor_dates($period, $compare, $now);
    $hour = (int) date('G', $now);
    $upto = $range['hourly'] ? $hour : 23;

    $current = pg_dashboard_v2_visitor_series(pg_dashboard_v2_visitor_stats($range['dates']), $range['dates'], $range['hourly'], $upto);

    // The change compares like with like: a period ending today, whose last
    // day runs up to this hour, with the period before it whose last day
    // stops at the same hour (a whole day there read every morning as a
    // fall).
    $before = pg_dashboard_v2_visitor_series(pg_dashboard_v2_visitor_stats($range['before']), $range['before'], $range['hourly'], $hour);

    $compare_line = null;

    if (!empty($range['compare'])) {
        $compare_line = pg_dashboard_v2_visitor_series(pg_dashboard_v2_visitor_stats($range['compare']), $range['compare'], $range['hourly'], 23)['visits'];
    }

    $visits = array_sum($current['visits']);
    $change = pg_dashboard_v2_change($visits, array_sum($before['visits']));
    $per_visit = ($visits > 0) ? ($current['views'] / $visits) : 0;

    $labels = array();

    if ($range['hourly']) {
        for ($h = 0; $h < 24; $h++) {
            $labels[] = pg_form_output_time($h . ':00');
        }
    } else {
        foreach ($range['dates'] as $date) {
            $labels[] = get_absolute_time(array('timestamp' => strtotime($date), 'type' => 'date', 'year' => false, 'format' => 'plain_text', 'timezone_type' => 'site'));
        }
    }

    $chart_labels = array(
        0 => lang('Visits per hour today'),
        1 => lang('Visits per day, last 7 days'),
        2 => lang('Visits per day, last 30 days'),
    );

    $compare_names = array(
        0 => ($period === 0) ? lang('Yesterday') : lang('Previous period'),
        1 => lang('Last year'),
    );

    // How many of the visits saw no page (not found, a redirect, a closed
    // page), from the first day of the period up to now: the same visitor
    // rows the hourly rollup counted.
    $no_page = ($visits > 0) ? pg_visitor_no_page_line(pg_visitor_no_page_visits(reset($range['dates']), $now)) : '';

    $rows = array();
    // Records rank among the pages by their titles; the page drawing them
    // is left out.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_records.php');

    $first = reset($range['dates']);
    $last = end($range['dates']);
    $top = pg_visitor_record_top_content($first, $last, 5, pg_visitor_records_told_sql($first, $last, $user));
    $most = empty($top) ? 0 : (int) $top[0]['views'];

    foreach ($top as $row) {
        $rows[] = array(
            'text'  => (string) $row['label'],
            'value' => (int) $row['views'],
            'share' => ($most > 0) ? round(((int) $row['views']) / $most, 3) : 0,
            'note'  => pg_format_number((int) $row['views'], 0),
        );
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/tips.php');

    $tips = pg_dashboard_v2_tips($labels, $current['visits'], function ($n) {
        return lang(array('string' => '{var:1} visit{suffix:1}', 'vars' => pg_format_number($n, 0), 'suffix' => pg_dashboard_v2_plural_suffix($n)));
    }, $compare_line, ($compare_line === null) ? '' : $compare_names[$compare]);

    return array('status' => 'success', 'data' => array(
        'tiles' => array(
            array('label' => lang('Visits'), 'text' => pg_format_number($visits, 0), 'note' => ($change === null) ? '' : $change['text'], 'tone' => ($change === null) ? '' : $change['tone'], 'detail' => $no_page),
            array('label' => lang('Page views'), 'text' => pg_format_number($current['views'], 0), 'note' => '', 'tone' => ''),
            array('label' => lang('Pages per visit'), 'text' => pg_format_number($per_visit, 1), 'note' => '', 'tone' => ''),
        ),
        'points'        => $current['visits'],
        'compare'       => $compare_line,
        'compare_label' => ($compare_line === null) ? '' : $compare_names[$compare],
        'labels'        => $labels,
        'tips'          => $tips,
        'chart_label'   => $chart_labels[$period] ?? $chart_labels[0],
        'rows_title'    => lang('Most read'),
        'rows'          => $rows,
        'empty'         => (($visits === 0) && (array_sum((array) $compare_line) === 0)) ? lang('No visits in this period yet.') : '',
        // See all opens the visitor report's ready report over time with
        // the card's days (1, 7 or 30: the date changer's own presets).
        'url'           => pg_ready_report_url('visitors_over_time', count($range['dates'])),
    ));
}
