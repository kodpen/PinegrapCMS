<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Customers card: the Customers Report's stored summary
 * (pg_customer_value_summary()), its 12-month tile and its last twelve
 * whole months as first and returning orders. Nothing is counted here: the
 * general job worked the summary out. Before its first rebuild the card
 * says so, with the pass's progress when one is under way. The summary
 * holds no name, and the card adds none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * How many months the card's bars cover: the summary's 12-month tile.
 */
if (!defined('PG_DASHBOARD_V2_CUSTOMERS_MONTHS')) {
    define('PG_DASHBOARD_V2_CUSTOMERS_MONTHS', 12);
}

/**
 * What the card says before the first rebuild: the pass's progress while
 * one is under way, else that the scheduled jobs will work it out; the
 * Customers Report's own words. Pure.
 *
 * @param array $pass started, done, total (pg_customer_value_pass_read())
 * @return string
 */
function pg_dashboard_v2_customers_waiting($pass)
{
    if ((int) ($pass['started'] ?? 0) > 0) {
        return lang(array('string' => 'The figures are being worked out from your orders: {var:1} of {var:2} orders read. They appear here when every order has been read.', 'vars' => array(pg_format_number((int) $pass['done'], 0), pg_format_number((int) $pass['total'], 0))));
    }

    return lang('The figures are worked out from your orders by the scheduled jobs. They appear here after the next run.');
}

/**
 * The card's data from the summary: three tiles (customers of the last
 * twelve whole months, the share of them with two orders or more, first
 * orders in those months) and a pair of bars a month, first orders and
 * returning orders, oldest first. Counts only, no value and no name. Pure.
 *
 * @param array $summary pg_customer_value_summary()
 * @return array tiles, months (name, first, returning), tips, at
 */
function pg_dashboard_v2_customers_view($summary)
{
    $tile = isset($summary['tiles']['12']) ? (array) $summary['tiles']['12'] : array(0, 0, 0, 0, 0);
    $customers = (int) ($tile[0] ?? 0);
    $repeat = (int) ($tile[1] ?? 0);
    $months = array_slice(pg_customer_value_period_months($summary, (string) PG_DASHBOARD_V2_CUSTOMERS_MONTHS), -PG_DASHBOARD_V2_CUSTOMERS_MONTHS, null, true);

    $first_total = 0;
    $bars = array();
    $tips = array();
    $first_label = lang('First order');
    $back_label = lang('Came back');

    foreach ($months as $key => $row) {
        $first = (int) ($row[0] ?? 0);
        $back = (int) ($row[2] ?? 0);
        $name = pg_customer_value_month_name($key);
        $first_total += $first;
        $bars[] = array('name' => $name, 'first' => $first, 'returning' => $back);
        $tips[] = $name . ': ' . $first_label . ' ' . pg_format_number($first, 0) . ' · ' . $back_label . ' ' . pg_format_number($back, 0);
    }

    return array(
        'tiles'  => array(
            array('label' => lang('Customers'), 'text' => pg_format_number($customers, 0)),
            array('label' => $back_label, 'text' => ($customers > 0) ? pg_customer_value_share($repeat, $customers) : '–'),
            array('label' => $first_label, 'text' => pg_format_number($first_total, 0)),
        ),
        'months' => $bars,
        'tips'   => $tips,
        'at'     => (int) ($summary['at'] ?? 0),
    );
}

function pg_dashboard_v2_card_customers($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('customers', $user)) {
        return array('status' => 'denied');
    }

    $url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_customer_report.php';
    $summary = pg_customer_value_summary();

    if ($summary === null) {
        list(, $pass) = pg_customer_value_pass_read();

        return array('status' => 'success', 'data' => array(
            'waiting' => pg_dashboard_v2_customers_waiting($pass),
            'url'     => $url,
            'link'    => lang('Customers Report'),
        ));
    }

    $view = pg_dashboard_v2_customers_view($summary);

    return array('status' => 'success', 'data' => array(
        'tiles'        => $view['tiles'],
        'months'       => $view['months'],
        'tips'         => $view['tips'],
        'chart_label'  => lang('First and returning orders by month'),
        'first_label'  => lang('First order'),
        'back_label'   => lang('Came back'),
        'note'         => lang('New and returning, 12 months'),
        'as_of'        => ($view['at'] > 0) ? lang(array('string' => 'As of {var:1}', 'vars' => html_entity_decode(strip_tags(get_absolute_time(array('timestamp' => $view['at']))), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) : '',
        'url'          => $url,
        'link'         => lang('Customers Report'),
    ));
}
