<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Ready reports: reports defined in code that a report screen opens by an
 * address parameter (view_order_report.php?ready=<key>,
 * view_visitor_report.php?ready=<key>) as a new, unsaved report. Saving
 * one makes it the person's own saved report. Every function here is pure;
 * the screen applies the entry to its form.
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
 * Every ready report, by key. Pure.
 *
 * Each entry: 'key', 'screen' (the report screen that opens it), 'title'
 * (English, printed through lang()), 'levels' (summarize-by levels in order,
 * each 'by' and 'order'), 'filters' (field, operator, value) and 'period'
 * (the number of calendar days counted, today included; 0 for no bound).
 *
 * sales_by_region counts what the dashboard's Sales map card counts
 * (includes/dashboard/v2/cards/salesmap.php, pg_sales_map_collect()): placed
 * orders by their billing country, then billing state, over the last 30
 * days from today's midnight in the site's time. sales_over_time counts what
 * the Ecommerce summary card sums (includes/dashboard/v2/cards/shop.php: the
 * same complete and exported orders), day by day; the card opens it with its
 * own period (pg_ready_report_url($key, $days)). sales_by_payment_method,
 * sales_by_source (the UTM source) and sales_by_offer are the strip's other entries. The order
 * report has no product level, so there is no sales by product.
 *
 * The visitor report's entries count visitors over time, by referring host
 * name, by landing page and by country. They carry no date filter: their
 * period is the screen's own preset (pg_ready_report_visitor_preset()), so
 * the date changer stays, as on any visitor report without a date filter.
 *
 * @return array
 */
function pg_ready_reports()
{
    return array(
        'sales_by_region' => array(
            'key' => 'sales_by_region',
            'screen' => 'order_report',
            'title' => 'Sales by region',
            'levels' => array(
                array('by' => 'billing_country', 'order' => 'total'),
                array('by' => 'billing_state', 'order' => 'total'),
            ),
            // The new report's own filters: carts and cancelled orders left
            // out, which leaves the complete and exported orders the card sums.
            'filters' => pg_order_report_default_filters(),
            'period' => 30,
        ),
        'sales_over_time' => array(
            'key' => 'sales_over_time',
            'screen' => 'order_report',
            'title' => 'Sales over time',
            'levels' => array(
                array('by' => 'year', 'order' => 'alphabet'),
                array('by' => 'month', 'order' => 'alphabet'),
                array('by' => 'day', 'order' => 'alphabet'),
            ),
            'filters' => pg_order_report_default_filters(),
            'period' => 30,
        ),
        'sales_by_payment_method' => array(
            'key' => 'sales_by_payment_method',
            'screen' => 'order_report',
            'title' => 'Sales by payment method',
            'levels' => array(
                array('by' => 'payment_method', 'order' => 'total'),
            ),
            'filters' => pg_order_report_default_filters(),
            'period' => 30,
        ),
        'sales_by_source' => array(
            'key' => 'sales_by_source',
            'screen' => 'order_report',
            'title' => 'Sales by source',
            'levels' => array(
                array('by' => 'utm_source', 'order' => 'total'),
            ),
            'filters' => pg_order_report_default_filters(),
            'period' => 30,
        ),
        // Each offer that changed an order, a code typed or not.
        'sales_by_offer' => array(
            'key' => 'sales_by_offer',
            'screen' => 'order_report',
            'title' => 'Sales by offer',
            'levels' => array(
                array('by' => 'offer', 'order' => 'total'),
            ),
            'filters' => pg_order_report_default_filters(),
            'period' => 30,
        ),
        'visitors_over_time' => array(
            'key' => 'visitors_over_time',
            'screen' => 'visitor_report',
            'title' => 'Visitors over time',
            'levels' => array(
                array('by' => 'year', 'order' => 'alphabet'),
                array('by' => 'month', 'order' => 'alphabet'),
                array('by' => 'day', 'order' => 'alphabet'),
            ),
            'filters' => array(),
            'period' => 30,
        ),
        'visitors_by_source' => array(
            'key' => 'visitors_by_source',
            'screen' => 'visitor_report',
            'title' => 'Visitors by source',
            'levels' => array(
                array('by' => 'referring_host_name', 'order' => 'number of visitors'),
            ),
            'filters' => array(),
            'period' => 30,
        ),
        'visitors_by_page' => array(
            'key' => 'visitors_by_page',
            'screen' => 'visitor_report',
            'title' => 'Visitors by landing page',
            'levels' => array(
                array('by' => 'landing_page_name', 'order' => 'number of visitors'),
            ),
            'filters' => array(),
            'period' => 30,
        ),
        'visitors_by_country' => array(
            'key' => 'visitors_by_country',
            'screen' => 'visitor_report',
            'title' => 'Visitors by country',
            'levels' => array(
                array('by' => 'country', 'order' => 'number of visitors'),
            ),
            'filters' => array(),
            'period' => 30,
        ),
    );
}

/**
 * The visitor report's period preset (pg_visitor_report_preset_keys()) for
 * a number of days counted, today included: 1 today, 7, 30 or 90 the last
 * days; '' for a count no preset gives. Pure.
 *
 * @param int $days
 * @return string
 */
function pg_ready_report_visitor_preset($days)
{
    $presets = array(1 => 'today', 7 => '7d', 30 => '30d', 90 => '90d');

    return $presets[(int) $days] ?? '';
}

/**
 * The number of days an address asks a ready report to count instead of
 * its own period, or 0 for its own: a whole number from 1 to 366 written
 * in digits only; anything else is ignored. Pure.
 *
 * @param mixed $value the parameter as sent ($_GET['days'] ?? null)
 * @return int
 */
function pg_ready_report_days($value)
{
    if (!is_string($value) && !is_int($value)) {
        return 0;
    }

    $value = (string) $value;

    if (!ctype_digit($value) || (strlen($value) > 3)) {
        return 0;
    }

    $days = (int) $value;

    return (($days >= 1) && ($days <= 366)) ? $days : 0;
}

/**
 * The strip of a screen's ready reports: each one whose levels the screen
 * offers, with its address and whether it is the one open. Pure.
 *
 * @param string $screen  the screen ('order_report', 'visitor_report')
 * @param array  $levels  the summarize-by values the screen offers
 * @param string $current the key of the ready report open, '' for none
 * @return array of key, title (English), url, current
 */
function pg_ready_report_strip($screen, $levels, $current = '')
{
    $strip = array();

    foreach (pg_ready_reports() as $key => $report) {
        if ($report['screen'] !== $screen) {
            continue;
        }

        foreach ($report['levels'] as $level) {
            if (!in_array($level['by'], $levels, true)) {
                continue 2;
            }
        }

        $strip[] = array(
            'key' => $key,
            'title' => $report['title'],
            'url' => pg_ready_report_url($key),
            'current' => ($key === (string) $current),
        );
    }

    return $strip;
}

/**
 * The ready report an address parameter names for a screen, or null: a
 * value that is not a string, an unknown key or another screen's key opens
 * the plain new report. Pure.
 *
 * @param mixed  $value  the parameter as sent ($_GET['ready'] ?? null)
 * @param string $screen the screen asking ('order_report', 'visitor_report')
 * @return array|null
 */
function pg_ready_report_requested($value, $screen)
{
    if (!is_string($value) || ($value === '')) {
        return null;
    }

    $reports = pg_ready_reports();

    if (!isset($reports[$value]) || ($reports[$value]['screen'] !== $screen)) {
        return null;
    }

    return $reports[$value];
}

/**
 * The filters a ready report opens with: its own. Its period is no filter
 * but the date changer's range (pg_ready_report_range()), so the report
 * shows its period and the period control as every order report does. Pure.
 *
 * @param array $report an entry of pg_ready_reports()
 * @return array field, operator, value, dynamic_value and
 *               dynamic_value_attribute of each filter
 */
function pg_ready_report_filters($report)
{
    $filters = array();

    foreach ((array) ($report['filters'] ?? array()) as $filter) {
        $filters[] = array(
            'field' => (string) $filter['field'],
            'operator' => (string) $filter['operator'],
            'value' => (string) $filter['value'],
            'dynamic_value' => '',
            'dynamic_value_attribute' => '',
        );
    }

    return $filters;
}

/**
 * The date changer's range a ready report opens with: its days through
 * today, the first of them at midnight, in the default time zone (the
 * site's). The dashboard cards' windows start at that same midnight.
 * Pure but for the clock when $now is not given.
 *
 * @param array    $report an entry of pg_ready_reports()
 * @param int      $days   days to count instead of its period (0: its own;
 *                         pg_ready_report_days())
 * @param int|null $now    the moment to count back from (default: now)
 * @return array start_month, start_day, start_year, stop_month, stop_day,
 *               stop_year as zero-padded text, as the date changer keeps
 *               them; empty without a period (the range last chosen stays)
 */
function pg_ready_report_range($report, $days = 0, $now = null)
{
    $days = ((int) $days > 0) ? (int) $days : (int) ($report['period'] ?? 0);

    if ($days < 1) {
        return array();
    }

    $now = ($now === null) ? time() : (int) $now;
    $start = strtotime('-' . ($days - 1) . ' days', strtotime(date('Y-m-d', $now)));

    return array(
        'start_month' => date('m', $start),
        'start_day' => date('d', $start),
        'start_year' => date('Y', $start),
        'stop_month' => date('m', $now),
        'stop_day' => date('d', $now),
        'stop_year' => date('Y', $now),
    );
}

/**
 * The address that opens a ready report on its screen. Pure.
 *
 * An order report counts its days in its date changer's range (&days=N); a visitor
 * report by its date changer's preset (&p=<preset>), its own period's when
 * no days are given, none when the count has no preset (the range the
 * person last chose stays).
 *
 * @param string $key  a key of pg_ready_reports()
 * @param int    $days days to count instead of its period (0: its own)
 * @return string relative to the software directory
 */
function pg_ready_report_url($key, $days = 0)
{
    $reports = pg_ready_reports();
    $report = $reports[(string) $key] ?? null;

    if (($report !== null) && ($report['screen'] === 'visitor_report')) {
        $url = 'view_visitor_report.php?ready=' . rawurlencode((string) $key);
        $preset = pg_ready_report_visitor_preset(((int) $days > 0) ? (int) $days : (int) $report['period']);

        return ($preset !== '') ? $url . '&p=' . $preset : $url;
    }

    $url = 'view_order_report.php?ready=' . rawurlencode((string) $key);

    if ((int) $days > 0) {
        $url .= '&days=' . (int) $days;
    }

    return $url;
}
