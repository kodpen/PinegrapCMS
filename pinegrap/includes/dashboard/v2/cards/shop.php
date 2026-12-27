<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Ecommerce summary card: revenue and orders for the period with the
 * change against the period it is compared with, the last seven days as
 * bars (today last), the best sellers, and the Stock part (the stock now,
 * widget 3's figures). Orders count as dashboard widget 3 counts them
 * (complete or exported), and the best sellers are its query
 * (pg_dashboard_best_sellers()).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

/**
 * The time windows one query sums: the period ("now"), the window its
 * change is measured against ("before": the period before, or the same
 * days a year ago when that is the compare setting), and the last seven
 * days one by one ("d0" six days ago to "d6" today). Each is [from, to),
 * midnight to midnight; days are stepped with strtotime() so a clock change
 * does not shift them.
 *
 * With $now the window compared with stops at the same time of day as the
 * period has reached: the period runs up to this moment, so a whole last day
 * there would read every morning as a fall.
 *
 * @param int      $period   0 today, 1 last 7 days, 2 last 30 days
 * @param int      $compare  0 the period before, 1 last year, 2 off (no change figure)
 * @param int      $midnight today's midnight
 * @param int|null $now      the current time; null compares whole days
 * @return array name => array(from, to)
 */
function pg_dashboard_v2_shop_windows($period, $compare, $midnight, $now = null)
{
    $days = pg_dashboard_v2_shop_days($period);
    $tomorrow = (int) strtotime('+1 day', $midnight);
    $from = (int) strtotime('-' . ($days - 1) . ' days', $midnight);

    $windows = array('now' => array($from, $tomorrow));
    $end = ($now === null) ? $tomorrow : min($tomorrow, max((int) $midnight, (int) $now));

    if ($compare === 1) {
        // A whole last day ends a day after its own start: a year before the
        // next midnight is another day beside a 29 February.
        $windows['before'] = array(
            pg_dashboard_year_back_start($midnight, $days),
            ($end < $tomorrow) ? pg_dashboard_year_back($end) : (int) strtotime('+1 day', pg_dashboard_year_back($midnight)),
        );
    } else {
        $windows['before'] = array((int) strtotime('-' . $days . ' days', $from), (int) strtotime('-' . $days . ' days', $end));
    }

    for ($i = 0; $i < 7; $i++) {
        $start = (int) strtotime('-' . (6 - $i) . ' days', $midnight);
        $windows['d' . $i] = array($start, (int) strtotime('+1 day', $start));
    }

    return $windows;
}

/**
 * pg_dashboard_v2_shop_windows() from the current moment: the period up to
 * now and the window compared with it up to the same time of day. Every card
 * that sets a period so far against an earlier one reads its windows here.
 * Pure.
 *
 * @param int $period
 * @param int $compare
 * @param int $now the current time
 * @return array name => array(from, to)
 */
function pg_dashboard_v2_shop_windows_at($period, $compare, $now)
{
    return pg_dashboard_v2_shop_windows($period, $compare, (int) strtotime(date('Y-m-d', (int) $now)), (int) $now);
}

/**
 * The number of days a period counts, today included. Pure.
 *
 * @param int $period 0 today, 1 last 7 days, 2 last 30 days
 * @return int 1, 7 or 30 (30 for an unknown period)
 */
function pg_dashboard_v2_shop_days($period)
{
    $lengths = array(0 => 1, 1 => 7, 2 => 30);

    return $lengths[$period] ?? 30;
}

/**
 * The SUM() columns of the windows: name_count and name_total for each.
 *
 * @param array $windows pg_dashboard_v2_shop_windows()
 * @return string SQL, after SELECT
 */
function pg_dashboard_v2_shop_columns($windows)
{
    $columns = array();

    foreach ($windows as $name => $window) {
        $in = "orders.order_date >= " . (int) $window[0] . " AND orders.order_date < " . (int) $window[1];
        $columns[] = "COALESCE(SUM(CASE WHEN " . $in . " THEN 1 ELSE 0 END), 0) AS " . $name . "_count";
        $columns[] = "COALESCE(SUM(CASE WHEN " . $in . " THEN " . pg_order_revenue_base_sql() . " ELSE 0 END), 0) AS " . $name . "_total";
    }

    return implode(",\n            ", $columns);
}

/**
 * Where the card's "See all" link goes: the order report's ready report
 * sales over time, counting the card's own days, for a person who may open
 * the order reports; for one who may only open the orders list, a fresh view
 * of it (the list keeps its last filters in the session) over the card's
 * days with every type of order, as the card counts them; no link otherwise.
 *
 * @param bool     $can_orders  the person may open view_orders.php
 * @param bool     $can_reports the person may open view_order_report.php
 * @param int      $days        the card's period in days (pg_dashboard_v2_shop_days())
 * @param int|null $now         unix time, the current time when null
 * @return string a panel address, or '' for no link
 */
function pg_dashboard_v2_shop_url($can_orders, $can_reports, $days = 30, $now = null)
{
    if ($can_reports) {
        return pg_ready_report_url('sales_over_time', $days);
    }

    if (!$can_orders) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    $now = ($now === null) ? time() : (int) $now;
    $from = (int) strtotime('-' . (max(1, (int) $days) - 1) . ' days', (int) strtotime(date('Y-m-d', $now)));

    return pg_dashboard_list_url('view_orders.php', array('reset' => 'true', 'type' => 'any'), $from, $now);
}

/**
 * The Stock part's kicker and three tiles: the products whose stock is
 * tracked (those at zero too) with the pieces under them, the stock value at
 * the current price (with what lies closed to sale, named under it), and the products out of stock, in the rose tone above zero and a link to the products list's out
 * of stock filter for a reader the Operations Desk card gives that link.
 * The figures are now, whatever the card's period. Pure.
 *
 * @param array $summary  pg_dashboard_stock_summary()
 * @param bool  $can_list the reader may open the products list (the `shop` gate)
 * @return array title, tiles (label, text, note, tone, url)
 */
function pg_dashboard_v2_shop_stock($summary, $can_list)
{
    $products = (int) ($summary['products'] ?? 0);
    $pieces = (int) ($summary['pieces'] ?? 0);
    $out = (int) ($summary['out'] ?? 0);
    $closed = (int) ($summary['closed_pieces'] ?? 0);
    $closed_value = (int) ($summary['closed_value'] ?? 0);
    $value = (int) ($summary['value'] ?? 0);

    return array(
        'title' => lang('Stock'),
        'tiles' => array(
            array(
                'label' => lang('Products tracked'),
                'text'  => pg_format_number($products, 0),
                'note'  => lang(array('string' => '{var:1} piece{suffix:1}', 'vars' => pg_format_number($pieces, 0), 'suffix' => ($pieces == 1) ? '' : 's'))
                    . (($closed > 0) ? ', ' . lang(array('string' => '{var:1} more closed to sale', 'vars' => pg_format_number($closed, 0))) : ''),
                'tone'  => '',
                'url'   => '',
            ),
            array(
                'label' => lang('Stock Value'),
                'text'  => pg_dashboard_v2_money($value),
                'note'  => ($closed > 0)
                    ? pg_stock_closed_split_text(pg_dashboard_v2_money($value - $closed_value), pg_dashboard_v2_money($closed_value), $closed)
                    : lang('At the current selling price'),
                'tone'  => '',
                'url'   => '',
            ),
            array(
                'label' => lang('Out of Stock'),
                'text'  => pg_format_number($out, 0),
                'note'  => ($out > 0) ? lang('Not selling') : lang('All in stock'),
                'tone'  => ($out > 0) ? 'bad' : '',
                'url'   => $can_list ? 'view_products.php?filter=out_of_stock_products' : '',
            ),
        ),
    );
}

function pg_dashboard_v2_card_shop($user, $period, $compare, $parts = array())
{
    if (!pg_dashboard_v2_gate('shop_summary', $user)) {
        return array('status' => 'denied');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_3.php');

    $time = time();
    $windows = pg_dashboard_v2_shop_windows_at($period, $compare, $time);
    $earliest = min(array_map(function ($window) {
        return $window[0];
    }, $windows));

    // One pass over the orders the windows cover; the WHERE compares the raw
    // column, so its index applies.
    $sums = (array) db_item(
        "SELECT
            " . pg_dashboard_v2_shop_columns($windows) . "
        FROM orders
        WHERE orders.status IN ('complete', 'exported')
            AND orders.order_date >= " . (int) $earliest
    );

    $money = 'pg_dashboard_v2_money';

    $total = (float) ($sums['now_total'] ?? 0);
    $count = (int) ($sums['now_count'] ?? 0);
    $change = ($compare !== 2) ? pg_dashboard_v2_change($total, (float) ($sums['before_total'] ?? 0)) : null;

    $period_names = array(0 => lang('Today'), 1 => lang('Last 7 days'), 2 => lang('Last 30 days'));

    $bars = array();
    $bar_labels = array();

    $day_names = array();

    for ($i = 0; $i < 7; $i++) {
        $bars[] = round((float) ($sums['d' . $i . '_total'] ?? 0) / 100, 2);
        $day_names[] = lang(date('D', $windows['d' . $i][0]));
        $bar_labels[] = get_absolute_time(array('timestamp' => $windows['d' . $i][0], 'type' => 'date', 'year' => false, 'format' => 'plain_text', 'timezone_type' => 'site'))
            . ': ' . $money($sums['d' . $i . '_total'] ?? 0);
    }

    $best = pg_dashboard_best_sellers($windows['now'][0], 5);
    $rows = array();

    foreach ($best as $row) {
        $rows[] = array(
            'text'  => (string) $row['name'],
            'value' => (float) $row['revenue'],
            'note'  => pg_format_number($row['qty'], 0) . ' · ' . $money($row['revenue']),
            'qty'   => lang(array('string' => '{var:1} piece{suffix:1}', 'vars' => pg_format_number($row['qty'], 0), 'suffix' => ($row['qty'] == 1) ? '' : 's')),
            'money' => $money($row['revenue']),
        );
    }

    // The gift cards stand after the ranked goods, whatever they took.
    $cards = pg_dashboard_best_sellers_gift_cards($windows['now'][0]);

    if ($cards !== null) {
        $rows[] = array(
            'text'  => lang('Gift Cards'),
            'value' => (float) $cards['revenue'],
            'note'  => pg_format_number($cards['qty'], 0) . ' · ' . $money($cards['revenue']),
            'qty'   => lang(array('string' => '{var:1} piece{suffix:1}', 'vars' => pg_format_number($cards['qty'], 0), 'suffix' => ($cards['qty'] == 1) ? '' : 's')),
            'money' => $money($cards['revenue']),
        );
    }

    $data = array(
        'figure'     => $money($total),
        'sub'        => $period_names[$period] . ' · ' . lang(array('string' => '{var:1} order{suffix:1}', 'vars' => pg_format_number($count, 0), 'suffix' => ($count == 1) ? '' : 's')),
        'change'     => pg_dashboard_v2_change_text($change, $period, $compare, $time),
        'tone'       => ($change === null) ? '' : $change['tone'],
        // The best sellers below leave gift cards out, the revenue does not.
        'basis'      => pg_gift_card_sale_products() ? lang('What customers paid; gift cards on the day they are sold.') : '',
        'bars'       => $bars,
        'days'       => $day_names,
        'bars_label' => lang('Revenue per day, last 7 days, today last') . ' — ' . implode(', ', $bar_labels),
        // Each bar's day and revenue on hover and keyboard focus.
        'tips'       => $bar_labels,
        'rows_title' => lang('Best Sellers'),
        'rows'       => $rows,
        'url'        => pg_dashboard_v2_shop_url(
            pg_dashboard_v2_gate('shop', $user),
            ((int) $user['role'] < 3) || (defined('USER_MANAGE_ECOMMERCE_REPORTS') && USER_MANAGE_ECOMMERCE_REPORTS),
            pg_dashboard_v2_shop_days($period)
        ),
    );

    if (!empty($parts['stock'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_9.php');
        $data['stock'] = pg_dashboard_v2_shop_stock(pg_dashboard_stock_summary(), pg_dashboard_v2_gate('shop', $user));
    }

    return array('status' => 'success', 'data' => $data);
}
