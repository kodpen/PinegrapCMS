<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sales watch: the store learns how many orders each channel usually brings
 * in each hour of the week and says when that rhythm breaks - orders stopped
 * on a channel or everywhere, carts that reach payment and do not complete.
 * Told through the operations alerts (includes/fn/ops_alerts.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the sales watch.
//
// Everything is read after the fact from orders and marketplace_order_map;
// checkout and the order importer are not entered. The norm is computed from
// orders and kept in data/temp/sales_watch_norm.json only as a cache: a lost
// file is rebuilt on the next pass.
//
// A channel is the site (type 'online'), or one marketplace account
// (marketplace_order_map.account_id). Counter sales (type 'local') stay out.
//
// The norm of an hour is the median, over the eight same hours of the week
// before it, of that hour blended with its two neighbours, times the scale of
// the last 7 days against the 8 weeks (0.5 to 2). Hours are counted back by
// whole weeks of 168 hours, so no time zone is involved.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The windows every pass looks back over, in hours.
 *
 * @return int[]
 */
function pg_sales_watch_window_hours()
{
    return array(1, 2, 3, 6, 12);
}

/**
 * The alert codes of the watch that Settings › Alerts switches on or off.
 *
 * @return string[]
 */
function pg_sales_watch_alert_names()
{
    return array('orders_stopped', 'payment_broken', 'price_error', 'return_spike');
}

/**
 * The sensitivity levels: the chance below which a window is told.
 *
 * @return array<string,float>
 */
function pg_sales_watch_levels()
{
    return array(
        'low'    => 0.001,
        'normal' => 0.01,
        'high'   => 0.05,
    );
}

/**
 * The settings of the watch from their config_text row (sales_watch), every
 * value held to what it may be. No row reads as the defaults: every alert on
 * (while operations alerts are on), normal sensitivity, no product taken off
 * sale, a price under half the usual one, nothing paused. Pure.
 *
 * The row is JSON: off (the alert codes switched off, so a code added later
 * starts on), level, close_products, price_drop (percent, 10 to 90) and
 * paused (channel key or 'store' => the time the pause ends).
 *
 * @param string|array|null $stored the row's value, or it decoded
 * @return array orders_stopped, payment_broken, price_error, return_spike
 *               (bool), level, sensitivity (float), close_products (bool),
 *               price_drop (float share), paused (key => int)
 */
function pg_sales_watch_settings_normalize($stored)
{
    if (is_string($stored)) {
        $stored = json_decode($stored, true);
    }

    if (!is_array($stored)) {
        $stored = array();
    }

    $off = isset($stored['off']) ? array_map('strval', (array) $stored['off']) : array();
    $settings = array();

    foreach (pg_sales_watch_alert_names() as $name) {
        $settings[$name] = !in_array($name, $off, true);
    }

    $levels = pg_sales_watch_levels();
    $level = (isset($stored['level']) && is_string($stored['level']) && isset($levels[$stored['level']])) ? $stored['level'] : 'normal';

    $settings['level'] = $level;
    $settings['sensitivity'] = $levels[$level];
    $settings['close_products'] = !empty($stored['close_products']);

    $drop = (isset($stored['price_drop']) && is_numeric($stored['price_drop'])) ? (int) $stored['price_drop'] : 50;
    $settings['price_drop'] = min(90, max(10, $drop)) / 100;

    $paused = array();

    foreach ((isset($stored['paused']) && is_array($stored['paused'])) ? $stored['paused'] : array() as $key => $until) {
        if (preg_match('/^(store|site|mp_[0-9]+)$/', (string) $key) && is_numeric($until) && ((int) $until > 0)) {
            $paused[(string) $key] = (int) $until;
        }
    }

    $settings['paused'] = $paused;

    return $settings;
}

/**
 * The config_text row of settings from pg_sales_watch_settings_normalize().
 * Pure.
 *
 * @param array $settings
 * @return string JSON
 */
function pg_sales_watch_settings_encode(array $settings)
{
    $off = array();

    foreach (pg_sales_watch_alert_names() as $name) {
        if (isset($settings[$name]) && !$settings[$name]) {
            $off[] = $name;
        }
    }

    return json_encode(array(
        'off'            => $off,
        'level'          => (string) $settings['level'],
        'close_products' => $settings['close_products'] ? 1 : 0,
        'price_drop'     => (int) round($settings['price_drop'] * 100),
        'paused'         => (object) $settings['paused'],
    ));
}

/**
 * The settings of the watch, read once per request.
 *
 * @return array pg_sales_watch_settings_normalize()
 */
function pg_sales_watch_settings()
{
    static $settings = null;

    if ($settings === null) {
        $settings = pg_sales_watch_settings_normalize(function_exists('pg_config_text') ? pg_config_text('sales_watch') : '');
    }

    return $settings;
}

/**
 * Whether a channel is paused at $now: its own pause, or the store's. Pure.
 *
 * @param array  $settings pg_sales_watch_settings_normalize()
 * @param string $key      'site', 'mp_<id>' or 'store'
 * @param int    $now
 * @return bool
 */
function pg_sales_watch_paused(array $settings, $key, $now)
{
    foreach (array('store', (string) $key) as $name) {
        if (isset($settings['paused'][$name]) && ((int) $now < $settings['paused'][$name])) {
            return true;
        }
    }

    return false;
}

/**
 * The end of a pause typed as a date: the watch is paused through that whole
 * day, so it ends at the next midnight in the site's time zone.
 *
 * @param string $date Y-m-d, or '' for no pause
 * @return int|false 0 for no pause, false for a date that is not one
 */
function pg_sales_watch_pause_end($date)
{
    $date = trim((string) $date);

    if ($date === '') {
        return 0;
    }

    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $date, $match)
        || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
        return false;
    }

    return mktime(0, 0, 0, (int) $match[2], (int) $match[3] + 1, (int) $match[1]);
}

/**
 * The settings from the posted Sales watch part. An alert not posted is off;
 * a pause already over, or for a channel not listed, is dropped. Pure but
 * for the site's time zone.
 *
 * @param array    $post     alerts (codes on), level, close_products,
 *                           price_drop, pause (key => Y-m-d)
 * @param string[] $channels the channel keys the form listed ('store' is always taken)
 * @param int      $now
 * @return array array('settings' => pg_sales_watch_settings_normalize(),
 *               'invalid' => the pause keys whose date is not one)
 */
function pg_sales_watch_settings_from_post(array $post, array $channels, $now)
{
    $on = isset($post['alerts']) ? array_map('strval', (array) $post['alerts']) : array();
    $paused = array();
    $invalid = array();
    $keys = array_merge(array('store'), array_map('strval', $channels));

    foreach ((isset($post['pause']) && is_array($post['pause'])) ? $post['pause'] : array() as $key => $date) {

        $key = (string) $key;

        if (!in_array($key, $keys, true)) {
            continue;
        }

        $end = pg_sales_watch_pause_end(is_string($date) ? $date : '');

        if ($end === false) {
            $invalid[] = $key;
        } elseif ($end > (int) $now) {
            $paused[$key] = $end;
        }
    }

    return array(
        'settings' => pg_sales_watch_settings_normalize(array(
            'off'            => array_values(array_diff(pg_sales_watch_alert_names(), $on)),
            'level'          => isset($post['level']) ? (string) $post['level'] : 'normal',
            'close_products' => !empty($post['close_products']),
            'price_drop'     => (isset($post['price_drop']) && is_numeric($post['price_drop'])) ? (int) $post['price_drop'] : 50,
            'paused'         => $paused,
        )),
        'invalid'  => $invalid,
    );
}

/**
 * The chance one window must fall below: the sensitivity split over the
 * five windows, so the pass as a whole keeps to it. 1% when unset.
 *
 * @param float $sensitivity
 * @return float
 */
function pg_sales_watch_alpha($sensitivity)
{
    $sensitivity = (float) $sensitivity;

    if (($sensitivity <= 0) || ($sensitivity >= 1)) {
        $sensitivity = 0.01;
    }

    return $sensitivity / count(pg_sales_watch_window_hours());
}

/**
 * The windows of a channel: a window shorter than the channel's sync
 * interval is not counted, so polling delay never reads as silence.
 *
 * @param int $interval seconds between two syncs; 0 for the site
 * @return int[] hours
 */
function pg_sales_watch_windows($interval)
{
    $windows = array();

    foreach (pg_sales_watch_window_hours() as $hours) {
        if (($hours * 3600) >= (int) $interval) {
            $windows[] = $hours;
        }
    }

    return $windows;
}

/**
 * log(exp(a) + exp(b)) without leaving the log scale.
 *
 * @param float $a
 * @param float $b
 * @return float
 */
function pg_sales_watch_log_add($a, $b)
{
    if ($a === -INF) {
        return $b;
    }

    if ($b === -INF) {
        return $a;
    }

    $high = max($a, $b);

    return $high + log(1 + exp(min($a, $b) - $high));
}

/**
 * log(n!), summed: the counts here are small enough, and PHP has no
 * lgamma() everywhere.
 *
 * @param int $n
 * @return float
 */
function pg_sales_watch_log_factorial($n)
{
    static $cache = array(0.0);

    $n = max(0, (int) $n);

    for ($i = count($cache); $i <= $n; $i++) {
        $cache[$i] = $cache[$i - 1] + log($i);
    }

    return $cache[$n];
}

/**
 * Poisson lower tail: the chance of $k orders or fewer when $lambda are
 * expected. Summed on the log scale, so a large expectation does not
 * underflow.
 *
 * @param int   $k
 * @param float $lambda
 * @return float
 */
function pg_sales_watch_poisson_lower($k, $lambda)
{
    $k = (int) $k;
    $lambda = (float) $lambda;

    if (($lambda <= 0) || ($k < 0)) {
        return ($k < 0) ? 0.0 : 1.0;
    }

    $log_lambda = log($lambda);
    $sum = -INF;

    for ($i = 0; $i <= $k; $i++) {
        $sum = pg_sales_watch_log_add($sum, ($i * $log_lambda) - $lambda - pg_sales_watch_log_factorial($i));
    }

    return min(1.0, exp($sum));
}

/**
 * Binomial lower tail: the chance of $k successes or fewer in $n tries of
 * chance $p.
 *
 * @param int   $k
 * @param int   $n
 * @param float $p
 * @return float
 */
function pg_sales_watch_binomial_lower($k, $n, $p)
{
    $k = (int) $k;
    $n = (int) $n;
    $p = (float) $p;

    if ($k >= $n) {
        return 1.0;
    }

    if (($k < 0) || ($p >= 1)) {
        return 0.0;
    }

    if ($p <= 0) {
        return 1.0;
    }

    $log_p = log($p);
    $log_q = log(1 - $p);
    $log_n = pg_sales_watch_log_factorial($n);
    $sum = -INF;

    for ($i = 0; $i <= $k; $i++) {
        $sum = pg_sales_watch_log_add($sum, $log_n - pg_sales_watch_log_factorial($i) - pg_sales_watch_log_factorial($n - $i) + ($i * $log_p) + (($n - $i) * $log_q));
    }

    return min(1.0, exp($sum));
}

/**
 * Hourly counts from order times.
 *
 * @param int[] $times unix times
 * @return array hour index (unix time / 3600) => count
 */
function pg_sales_watch_hourly_counts(array $times)
{
    $counts = array();

    foreach ($times as $time) {
        $hour = intdiv((int) $time, 3600);
        $counts[$hour] = (isset($counts[$hour]) ? $counts[$hour] : 0) + 1;
    }

    return $counts;
}

/**
 * The norm of a channel from its hourly counts of the 8 weeks before $cut.
 *
 * @param array $counts hour index => orders, covering at least the 8 weeks
 *                      and an hour before $cut
 * @param int   $cut    the hour index the counts end before
 * @return array|null array('counts', 'cut', 'total', 'scale'); null under 20
 *                    orders in the 8 weeks: too little to learn from
 */
function pg_sales_watch_norm(array $counts, $cut)
{
    $cut = (int) $cut;
    $total = 0;
    $week = 0;

    foreach ($counts as $hour => $count) {

        $hour = (int) $hour;

        if (($hour >= $cut) || ($hour < ($cut - (8 * 168)))) {
            continue;
        }

        $total += (int) $count;

        if ($hour >= ($cut - 168)) {
            $week += (int) $count;
        }
    }

    if ($total < 20) {
        return null;
    }

    $scale = $week / ($total / 8);

    return array(
        'counts' => $counts,
        'cut'    => $cut,
        'total'  => $total,
        'scale'  => min(2.0, max(0.5, $scale)),
    );
}

/**
 * Orders expected in one hour.
 *
 * @param array $norm pg_sales_watch_norm()
 * @param int   $hour hour index; up to a week after the norm's cut
 * @return float
 */
function pg_sales_watch_expected_hour(array $norm, $hour)
{
    $counts = $norm['counts'];
    $at = function ($index) use ($counts) {
        return isset($counts[$index]) ? (float) $counts[$index] : 0.0;
    };

    $values = array();

    for ($k = 1; $k <= 8; $k++) {
        $index = (int) $hour - (168 * $k);
        $values[] = (0.25 * $at($index - 1)) + (0.5 * $at($index)) + (0.25 * $at($index + 1));
    }

    sort($values);

    return (($values[3] + $values[4]) / 2) * $norm['scale'];
}

/**
 * Orders expected between two times, part hours counted by their share.
 *
 * @param array $norm
 * @param int   $start unix time
 * @param int   $end   unix time
 * @return float
 */
function pg_sales_watch_expected(array $norm, $start, $end)
{
    $start = (int) $start;
    $end = (int) $end;
    $sum = 0.0;

    for ($hour = intdiv($start, 3600); ($hour * 3600) < $end; $hour++) {

        $overlap = min($end, ($hour + 1) * 3600) - max($start, $hour * 3600);

        if ($overlap > 0) {
            $sum += ($overlap / 3600) * pg_sales_watch_expected_hour($norm, $hour);
        }
    }

    return $sum;
}

/**
 * Whether a channel's orders stopped: every window ending at $end, orders
 * against the norm's sum, Poisson lower tail.
 *
 * @param array|null $norm     pg_sales_watch_norm(); null judges nothing
 * @param int[]      $times    the channel's order times, at least the last
 *                             12 hours before $end
 * @param int        $end      where the windows end: now, or a marketplace's
 *                             last successful sync
 * @param int        $interval the channel's sync interval in seconds
 * @param float      $alpha    pg_sales_watch_alpha()
 * @return array|null the most unusual window, array('hours', 'orders',
 *                    'expected', 'p'); null when nothing is unusual
 */
function pg_sales_watch_judge_orders($norm, array $times, $end, $interval, $alpha)
{
    if (!is_array($norm)) {
        return null;
    }

    $found = null;

    foreach (pg_sales_watch_windows($interval) as $hours) {

        $start = (int) $end - ($hours * 3600);
        $expected = pg_sales_watch_expected($norm, $start, $end);

        if ($expected <= 0) {
            continue;
        }

        $orders = 0;

        foreach ($times as $time) {
            if (($time > $start) && ($time <= $end)) {
                $orders++;
            }
        }

        $p = pg_sales_watch_poisson_lower($orders, $expected);

        if (($p <= $alpha) && (($found === null) || ($p < $found['p']))) {
            $found = array('hours' => $hours, 'orders' => $orders, 'expected' => $expected, 'p' => $p);
        }
    }

    return $found;
}

/**
 * Whether payment broke on the site: carts that reached payment against
 * the orders completed in the same window, the 8 weeks' share as the norm,
 * binomial lower tail, at least 5 carts.
 *
 * @param int   $completed_norm site orders completed in the 8 weeks
 * @param int   $carts_norm     carts left at payment in the 8 weeks
 * @param int[] $completed      times of the site orders completed lately
 * @param int[] $carts          change times of the carts left at payment lately
 * @param int   $end
 * @param float $alpha
 * @return array|null array('hours', 'completed', 'carts', 'expected', 'p')
 */
function pg_sales_watch_judge_payment($completed_norm, $carts_norm, array $completed, array $carts, $end, $alpha)
{
    if ((int) $completed_norm < 20) {
        return null;
    }

    // One of each added, so a history without a single abandoned cart does
    // not make the first one impossible.
    $share = ((int) $completed_norm + 1) / ((int) $completed_norm + (int) $carts_norm + 2);

    $count = function (array $times, $start) use ($end) {
        $n = 0;
        foreach ($times as $time) {
            if (($time > $start) && ($time <= $end)) {
                $n++;
            }
        }
        return $n;
    };

    $found = null;

    foreach (pg_sales_watch_window_hours() as $hours) {

        $start = (int) $end - ($hours * 3600);
        $done = $count($completed, $start);
        $n = $done + $count($carts, $start);

        if ($n < 5) {
            continue;
        }

        $p = pg_sales_watch_binomial_lower($done, $n, $share);

        if (($p <= $alpha) && (($found === null) || ($p < $found['p']))) {
            $found = array('hours' => $hours, 'completed' => $done, 'carts' => $n, 'expected' => $n * $share, 'p' => $p);
        }
    }

    return $found;
}

/**
 * The condition of a site cart left at payment: the billing details are in,
 * the order did not complete and it still holds something to pay for. A cart
 * whose last line the checkout took off (the last piece went to another
 * shopper) never reached the payment: counted, an article sold out within
 * minutes read as a broken checkout.
 *
 * @return string an AND ... part for a query of orders
 */
function pg_sales_watch_payment_carts_sql()
{
    return "
            AND (status = 'incomplete')
            AND (billing_complete = '1')
            AND (type = 'online')
            AND EXISTS (SELECT 1 FROM order_items WHERE (order_items.order_id = orders.id)" . pg_order_item_active_sql() . ")";
}

/**
 * The payment methods the carts left at payment chose, most chosen first.
 *
 * @param string[] $methods orders.payment_method of each cart
 * @return string "Credit/Debit Card (3), not chosen (1)"
 */
function pg_sales_watch_payment_methods(array $methods)
{
    $counts = array();

    foreach ($methods as $method) {
        $method = trim((string) $method);
        $counts[$method] = (isset($counts[$method]) ? $counts[$method] : 0) + 1;
    }

    arsort($counts);

    $parts = array();

    foreach ($counts as $method => $count) {
        $parts[] = ((string) $method === '' ? lang('not chosen') : $method) . ' (' . $count . ')';
    }

    return implode(', ', $parts);
}

/**
 * One channel's finding as a sentence.
 *
 * @param string $label
 * @param array  $result pg_sales_watch_judge_orders()
 * @return string "Trendyol: 0 orders in 5 hours, about 9 expected"
 */
function pg_sales_watch_orders_sentence($label, array $result)
{
    $orders = (int) $result['orders'];
    $hours = (int) $result['hours'];

    return lang(array(
        'string' => '{var:1}: {var:2} order{suffix:1} in {var:3} hour{suffix:2}, about {var:4} expected',
        'vars'   => array($label, $orders, $hours, (int) round($result['expected'])),
        'suffix' => array(($orders === 1) ? '' : 's', ($hours === 1) ? '' : 's'),
    ));
}

/**
 * The payment-broken finding of the site as a sentence.
 *
 * @param array  $result  pg_sales_watch_judge_payment()
 * @param string $methods pg_sales_watch_payment_methods()
 * @return string
 */
function pg_sales_watch_payment_sentence(array $result, $methods)
{
    $hours = (int) $result['hours'];

    return lang(array(
        'string' => '{var:1}: {var:2} of {var:3} carts that reached payment were completed in {var:4} hour{suffix:1}, about {var:5} expected. Payment methods chosen: {var:6}.',
        'vars'   => array(lang('Site'), (int) $result['completed'], (int) $result['carts'], $hours, (int) round($result['expected']), (string) $methods),
        'suffix' => array(($hours === 1) ? '' : 's'),
    ));
}

/**
 * The orders-stopped alerts of a pass: all channels stopped together is
 * one alert for the store and no channel alert; otherwise one per channel.
 * A single channel is named by its own name.
 *
 * @param array $judged key => array('label' => string, 'result' => array|null),
 *                      every channel that has a norm
 * @return array subject => detail
 */
function pg_sales_watch_flow_alerts(array $judged)
{
    $stopped = array();

    foreach ($judged as $key => $channel) {
        if (is_array($channel['result'])) {
            $stopped[$key] = pg_sales_watch_orders_sentence($channel['label'], $channel['result']);
        }
    }

    if ((count($judged) >= 2) && (count($stopped) === count($judged))) {
        return array('store' => lang('No channel of the store has its usual orders') . '. ' . implode('; ', $stopped) . '.');
    }

    return $stopped;
}

/**
 * The seconds a channel told as closed is not told so again: the 8 weeks its
 * norm looks back, after which nothing is expected of it any more.
 */
define('PG_SALES_WATCH_CLOSED_WINDOW', 8 * 7 * 86400);

/**
 * Whether orders stopped because what was bought is not for sale now: the
 * orders of the 8 weeks that hold something still for sale would not call
 * the same windows unusual.
 *
 * @param array|null $result     pg_sales_watch_judge_orders() of all orders
 * @param array|null $still_norm pg_sales_watch_norm() of the orders that hold
 *                               something still for sale
 * @param int[]      $times      the channel's order times
 * @param int        $end
 * @param int        $interval
 * @param float      $alpha
 * @return bool
 */
function pg_sales_watch_closed_for_now($result, $still_norm, array $times, $end, $interval, $alpha)
{
    return is_array($result) && (pg_sales_watch_judge_orders($still_norm, $times, $end, $interval, $alpha) === null);
}

/**
 * The orders-stopped sentence of a channel whose goods are not for sale.
 *
 * @param string $label
 * @param array  $result pg_sales_watch_judge_orders()
 * @return string
 */
function pg_sales_watch_closed_sentence($label, array $result)
{
    return pg_sales_watch_orders_sentence($label, $result) . '. '
        . lang('Most of what was bought in the last 8 weeks is off sale or out of stock now, so this is told only once.');
}

// ----------------------------------------------------------------------------
// Reading the orders
// ----------------------------------------------------------------------------

/**
 * The hourly counts of a channel's orders that hold something still for sale:
 * a product on sale that is in stock, not tracked or sold on back order. A
 * line that names no product (a marketplace line not matched yet) says
 * nothing about it and counts. Read only when a channel's orders stopped.
 *
 * @param int $cut        hour index the norm ends before
 * @param int $account_id the marketplace account, 0 for the site
 * @return array hour index => orders
 */
function pg_sales_watch_still_for_sale_counts($cut, $account_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $counts = array();

    foreach ((array) db_items(
        "SELECT FLOOR(orders.order_date / 3600) AS hour, COUNT(DISTINCT orders.id) AS orders
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        LEFT JOIN products ON products.id = order_items.product_id"
        . (((int) $account_id > 0) ? "
        INNER JOIN marketplace_order_map ON marketplace_order_map.order_id = orders.id" : '') . "
        WHERE
            (orders.order_date >= '" . (((int) $cut - (8 * 168) - 26) * 3600) . "')
            AND (orders.order_date < '" . ((int) $cut * 3600) . "')
            AND " . (((int) $account_id > 0)
                ? "(marketplace_order_map.account_id = '" . (int) $account_id . "')"
                : "(orders.type = 'online') AND (orders.status <> 'incomplete')" . pg_order_own_sale_sql()) . "
            AND ((order_items.product_id = 0)
                OR ((products.enabled = 1) AND ((products.inventory = 0) OR (products.inventory_quantity > 0) OR (products.backorder = 1))))
        GROUP BY hour") as $row) {
        $counts[(int) $row['hour']] = (int) $row['orders'];
    }

    return $counts;
}

/**
 * Where the norm cache is.
 *
 * @return string
 */
function pg_sales_watch_cache_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/sales_watch_norm.json';
}

/**
 * The channels judged by a pass.
 *
 * @param int $now
 * @return array key => array('label', 'end', 'interval', 'account_id')
 */
function pg_sales_watch_channels($now)
{
    $channels = array(
        'site' => array('label' => lang('Site'), 'end' => (int) $now, 'interval' => 0, 'account_id' => 0),
    );

    if (!pg_schema_has('marketplace_accounts', 'last_order_pull')) {
        return $channels;
    }

    $interval = 300;

    if (function_exists('pg_cron_jobs')) {
        $jobs = pg_cron_jobs();
        if (isset($jobs['api_sync_job']['interval'])) {
            $interval = (int) $jobs['api_sync_job']['interval'];
        }
    }

    $accounts = db_items(
        "SELECT id, provider, name, last_order_pull
        FROM marketplace_accounts
        WHERE
            (status = 'active')
            AND (pull_orders = '1')
            AND (last_order_pull > 0)
        ORDER BY id");

    foreach ((array) $accounts as $account) {

        // A cursor more than a week behind is a sync problem the account
        // screen reports; its old windows say nothing about today.
        $end = min((int) $now, (int) $account['last_order_pull']);

        if ($end < ((int) $now - (7 * 86400))) {
            continue;
        }

        $label = trim((string) $account['name']);

        $channels['mp_' . (int) $account['id']] = array(
            'label'      => ($label !== '') ? $label : ucfirst((string) $account['provider']),
            'end'        => $end,
            'interval'   => $interval,
            'account_id' => (int) $account['id'],
        );
    }

    return $channels;
}

/**
 * The channels Settings › Alerts can pause: the site and every active
 * marketplace account that pulls orders, whether or not a pass judges it
 * today.
 *
 * @return array key => label
 */
function pg_sales_watch_channel_list()
{
    $list = array('site' => lang('Site'));

    if (!pg_schema_has('marketplace_accounts', 'pull_orders')) {
        return $list;
    }

    foreach ((array) db_items(
        "SELECT id, provider, name
        FROM marketplace_accounts
        WHERE
            (status = 'active')
            AND (pull_orders = '1')
        ORDER BY id") as $account) {
        $label = trim((string) $account['name']);
        $list['mp_' . (int) $account['id']] = ($label !== '') ? $label : ucfirst((string) $account['provider']);
    }

    return $list;
}

/**
 * Read the norm's counts from orders: the 8 weeks and a day before $cut,
 * per channel, and the payment share's two totals.
 *
 * @param int $cut hour index
 * @return array array('cut', 'built', 'channels' => key => counts,
 *               'completed' => int, 'carts' => int)
 */
function pg_sales_watch_norm_read($cut)
{
    // An exchange or goods sent again is no order the shop sold.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $from = ((int) $cut - (8 * 168) - 26) * 3600;
    $to = (int) $cut * 3600;

    $data = array('cut' => (int) $cut, 'built' => time(), 'channels' => array('site' => array()), 'completed' => 0, 'carts' => 0);

    $rows = db_items(
        "SELECT FLOOR(order_date / 3600) AS hour, COUNT(*) AS orders
        FROM orders
        WHERE
            (order_date >= '" . $from . "')
            AND (order_date < '" . $to . "')
            AND (type = 'online')
            AND (status <> 'incomplete')" . pg_order_own_sale_sql() . "
        GROUP BY hour");

    foreach ((array) $rows as $row) {
        $data['channels']['site'][(int) $row['hour']] = (int) $row['orders'];
    }

    if (pg_schema_has('marketplace_accounts', 'last_order_pull')) {

        $rows = db_items(
            "SELECT marketplace_order_map.account_id, FLOOR(orders.order_date / 3600) AS hour, COUNT(DISTINCT orders.id) AS orders
            FROM orders
            INNER JOIN marketplace_order_map ON marketplace_order_map.order_id = orders.id
            WHERE
                (orders.order_date >= '" . $from . "')
                AND (orders.order_date < '" . $to . "')
            GROUP BY marketplace_order_map.account_id, hour");

        foreach ((array) $rows as $row) {
            $data['channels']['mp_' . (int) $row['account_id']][(int) $row['hour']] = (int) $row['orders'];
        }
    }

    $norm_from = ((int) $cut - (8 * 168)) * 3600;

    $data['completed'] = (int) db_value(
        "SELECT COUNT(*)
        FROM orders
        WHERE
            (order_date >= '" . $norm_from . "')
            AND (order_date < '" . $to . "')
            AND (type = 'online')
            AND (status <> 'incomplete')" . pg_order_own_sale_sql());

    $data['carts'] = (int) db_value(
        "SELECT COUNT(*)
        FROM orders
        WHERE
            (last_modified_timestamp >= '" . $norm_from . "')
            AND (last_modified_timestamp < '" . $to . "')" . pg_sales_watch_payment_carts_sql());

    return $data;
}

/**
 * The norm's counts, from the cache while it is under 6 hours old.
 *
 * @param int $now
 * @return array pg_sales_watch_norm_read()
 */
function pg_sales_watch_norm_data($now)
{
    $path = pg_sales_watch_cache_path();
    $cached = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

    if (is_array($cached) && isset($cached['cut'], $cached['built'], $cached['channels'], $cached['completed'], $cached['carts'])
        && is_array($cached['channels']) && ((int) $cached['built'] <= (int) $now) && (((int) $now - (int) $cached['built']) < 21600)) {

        // JSON keys come back as strings.
        foreach ($cached['channels'] as $key => $counts) {
            $cached['channels'][$key] = is_array($counts) ? array_map('intval', $counts) : array();
        }

        return $cached;
    }

    $data = pg_sales_watch_norm_read(intdiv((int) $now, 3600));

    pg_sales_watch_norm_keep($path, $data);

    return $data;
}

/**
 * Keeps the norm's counts in the cache file, written aside and renamed into
 * place, so a reader never sees half and a full disk leaves no cut-off file.
 *
 * @param string $path pg_sales_watch_cache_path()
 * @param array  $data pg_sales_watch_norm_read()
 * @return bool
 */
function pg_sales_watch_norm_keep($path, $data)
{
    if (!is_dir(dirname($path))) {
        @mkdir(dirname($path), 0755, true);
    }

    return pg_file_write_whole($path, (string) json_encode($data));
}

/**
 * The orders-stopped and payment-broken check of the operations alert pass.
 *
 * @param int $now
 * @return string[] the codes raised, told or not
 */
function pg_sales_watch_check($now)
{
    $found = array();

    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
        return $found;
    }

    $settings = pg_sales_watch_settings();

    if (empty($settings['orders_stopped']) && empty($settings['payment_broken'])) {
        return $found;
    }

    $now = (int) $now;

    // The store paused: nothing is read at all.
    if (pg_sales_watch_paused($settings, 'store', $now)) {
        return $found;
    }

    $alpha = pg_sales_watch_alpha($settings['sensitivity']);
    $data = pg_sales_watch_norm_data($now);
    $channels = pg_sales_watch_channels($now);

    // A paused channel is not judged; with one of two paused, the other is
    // told by its own name rather than as the store.
    foreach (array_keys($channels) as $key) {
        if (pg_sales_watch_paused($settings, $key, $now)) {
            unset($channels[$key]);
        }
    }

    $earliest = $now;
    foreach ($channels as $channel) {
        $earliest = min($earliest, $channel['end']);
    }
    $since = $earliest - (12 * 3600);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    if (!empty($settings['orders_stopped'])) {

        $times = array();

        foreach ((array) db_items(
            "SELECT order_date
            FROM orders
            WHERE
                (order_date > '" . $since . "')
                AND (type = 'online')
                AND (status <> 'incomplete')" . pg_order_own_sale_sql()) as $row) {
            $times['site'][] = (int) $row['order_date'];
        }

        if (count($channels) > (isset($channels['site']) ? 1 : 0)) {
            foreach ((array) db_items(
                "SELECT DISTINCT marketplace_order_map.account_id, orders.id, orders.order_date
                FROM orders
                INNER JOIN marketplace_order_map ON marketplace_order_map.order_id = orders.id
                WHERE (orders.order_date > '" . $since . "')") as $row) {
                $times['mp_' . (int) $row['account_id']][] = (int) $row['order_date'];
            }
        }

        $judged = array();
        $closed = array();

        foreach ($channels as $key => $channel) {

            $norm = isset($data['channels'][$key]) ? pg_sales_watch_norm($data['channels'][$key], $data['cut']) : null;

            if ($norm === null) {
                continue;
            }

            $own = isset($times[$key]) ? $times[$key] : array();
            $result = pg_sales_watch_judge_orders($norm, $own, $channel['end'], $channel['interval'], $alpha);

            // A shop whose season is over sells nothing on purpose: told once,
            // and not judged beside the channels that go on.
            if (is_array($result) && pg_sales_watch_closed_for_now(
                $result,
                pg_sales_watch_norm(pg_sales_watch_still_for_sale_counts($data['cut'], $channel['account_id']), $data['cut']),
                $own, $channel['end'], $channel['interval'], $alpha
            )) {
                $closed[$key] = pg_sales_watch_closed_sentence($channel['label'], $result);
                continue;
            }

            $judged[$key] = array('label' => $channel['label'], 'result' => $result);
        }

        foreach ($closed as $key => $detail) {
            if (pg_ops_alert_due(pg_ops_alert_last_sent('orders_stopped', $key . '_closed'), $now, PG_SALES_WATCH_CLOSED_WINDOW)) {
                pg_ops_alert('orders_stopped', $detail, $key . '_closed');
                $found['orders_stopped'] = 'orders_stopped';
            }
        }

        foreach (pg_sales_watch_flow_alerts($judged) as $subject => $detail) {
            pg_ops_alert('orders_stopped', $detail, $subject);
            $found['orders_stopped'] = 'orders_stopped';
        }
    }

    if (!empty($settings['payment_broken']) && isset($channels['site']) && ((int) $data['completed'] >= 20)) {

        $completed = array();

        foreach ((array) db_items(
            "SELECT order_date
            FROM orders
            WHERE
                (order_date > '" . ($now - (12 * 3600)) . "')
                AND (type = 'online')
                AND (status <> 'incomplete')" . pg_order_own_sale_sql()) as $row) {
            $completed[] = (int) $row['order_date'];
        }

        $carts = array();
        $methods = array();

        foreach ((array) db_items(
            "SELECT last_modified_timestamp, payment_method
            FROM orders
            WHERE
                (last_modified_timestamp > '" . ($now - (12 * 3600)) . "')" . pg_sales_watch_payment_carts_sql()) as $row) {
            $carts[] = (int) $row['last_modified_timestamp'];
            $methods[] = array((int) $row['last_modified_timestamp'], (string) $row['payment_method']);
        }

        $result = pg_sales_watch_judge_payment($data['completed'], $data['carts'], $completed, $carts, $now, $alpha);

        if ($result !== null) {

            $chosen = array();
            foreach ($methods as $method) {
                if ($method[0] > ($now - ($result['hours'] * 3600))) {
                    $chosen[] = $method[1];
                }
            }

            pg_ops_alert('payment_broken', pg_sales_watch_payment_sentence($result, pg_sales_watch_payment_methods($chosen)), 'site');

            $found['payment_broken'] = 'payment_broken';
        }
    }

    return array_values($found);
}

// ----------------------------------------------------------------------------
// The price error shield
// ----------------------------------------------------------------------------
//
// A product sold on the site or a marketplace in the last 6 hours at a price
// under half its usual one (or under the goods' cost with Accounting on), in
// units well above its norm: a price typed 100 for 1,000 that buyers found.
// Told as one bell row per pass; with the setting on, up to 5 products a pass
// and 20 a day are taken off sale (enabled = 0) through the API's product
// writer. More than 5 at once looks like a bulk price change: none is closed
// and the alert asks. A price an offer gives is never judged: the shield
// reads the prices written on the product. The products closed are kept in the config_text row
// sales_watch_closed; one enabled again, by anyone, leaves it and is left
// alone for 24 hours.

/**
 * The hours a pass looks back over for sales at a wrong price.
 */
define('PG_SALES_WATCH_PRICE_HOURS', 6);

/**
 * The days the usual price and the units' norm are learnt over.
 */
define('PG_SALES_WATCH_PRICE_DAYS', 30);

/**
 * The settings of the shield, with their defaults until the Sales watch part
 * of Settings › Alerts stores them in pg_sales_watch_settings().
 *
 * - price_error     the alert on or off
 * - close_products  take a product off sale (off by default)
 * - price_share     the share of the usual price under which a price is wrong
 *                   (the setting's price_drop)
 * - paused_until    the store's pause ends then; 0 for none
 *
 * @return array
 */
function pg_sales_watch_price_settings()
{
    $settings = pg_sales_watch_settings();
    $share = isset($settings['price_drop']) ? (float) $settings['price_drop'] : 0.5;

    return array(
        'price_error'    => isset($settings['price_error']) ? (bool) $settings['price_error'] : true,
        'close_products' => isset($settings['close_products']) ? (bool) $settings['close_products'] : false,
        'price_share'    => (($share > 0) && ($share < 1)) ? $share : 0.5,
        'paused_until'   => isset($settings['paused']['store']) ? (int) $settings['paused']['store'] : 0,
    );
}

/**
 * The usual price between two times: the median of the prices that applied,
 * each weighted by how long it applied, so a few hours of a typo do not move
 * it. A product younger than the window counts the time it has.
 *
 * @param array $rows  array('changed_at' => int, 'price' => int), oldest
 *                     first; the newest row before $start says the price then
 * @param int   $start
 * @param int   $end
 * @return int|null minor units; null with no row
 */
function pg_sales_watch_price_usual(array $rows, $start, $end)
{
    $start = (int) $start;
    $end = (int) $end;
    $spans = array();
    $count = count($rows);

    for ($i = 0; $i < $count; $i++) {

        $from = max($start, (int) $rows[$i]['changed_at']);
        $to = ($i + 1 < $count) ? min($end, (int) $rows[$i + 1]['changed_at']) : $end;

        if ($to > $from) {
            $price = (int) $rows[$i]['price'];
            $spans[$price] = (isset($spans[$price]) ? $spans[$price] : 0) + ($to - $from);
        }
    }

    if (!$spans) {
        return $count ? (int) $rows[$count - 1]['price'] : null;
    }

    ksort($spans);

    $half = array_sum($spans) / 2;
    $seen = 0;

    foreach ($spans as $price => $seconds) {
        $seen += $seconds;
        if ($seen >= $half) {
            return (int) $price;
        }
    }

    return (int) $price;
}

/**
 * Why a product's sales look like a price error, or '' when they do not.
 *
 * @param int      $price the price it sells at now, minor units
 * @param int|null $usual pg_sales_watch_price_usual()
 * @param int|float|null $cost the average cost with Accounting on (pg_stock_cost_number()), else null
 * @param float    $units units sold in the hours looked back over
 * @param float    $norm  units usually sold in as many hours
 * @param float    $share the share of the usual price under which a price is wrong
 * @return string 'half' (under the share of the usual price), 'cost' or ''
 */
function pg_sales_watch_price_reason($price, $usual, $cost, $units, $norm, $share)
{
    if (((float) $units < 5) || ((float) $units < (3 * (float) $norm))) {
        return '';
    }

    $price = (int) $price;

    if (($usual !== null) && ((int) $usual > 0) && ($price < ((int) $usual * (float) $share))) {
        return 'half';
    }

    if (($cost !== null) && ($cost > 0) && ($price < $cost)) {
        return 'cost';
    }

    return '';
}

/**
 * The sales_watch_closed record as read from its config_text row.
 *
 * - closed  product id => array('at', 'price', 'reason'), at most 200
 * - back    product id => when it was found on sale again
 * - times   when each of the last 24 hours' closings was made
 *
 * @param mixed $raw the stored JSON, or an array
 * @return array
 */
function pg_sales_watch_closed_normalize($raw)
{
    $data = is_array($raw) ? $raw : json_decode((string) $raw, true);
    $data = is_array($data) ? $data : array();
    $record = array('closed' => array(), 'back' => array(), 'times' => array());

    foreach ((isset($data['closed']) && is_array($data['closed'])) ? $data['closed'] : array() as $id => $entry) {
        if (((int) $id > 0) && is_array($entry)) {
            $record['closed'][(int) $id] = array(
                'at'     => isset($entry['at']) ? (int) $entry['at'] : 0,
                'price'  => isset($entry['price']) ? (int) $entry['price'] : 0,
                'reason' => isset($entry['reason']) ? (string) $entry['reason'] : '',
            );
        }
    }

    foreach ((isset($data['back']) && is_array($data['back'])) ? $data['back'] : array() as $id => $at) {
        if ((int) $id > 0) {
            $record['back'][(int) $id] = (int) $at;
        }
    }

    foreach ((isset($data['times']) && is_array($data['times'])) ? $data['times'] : array() as $at) {
        $record['times'][] = (int) $at;
    }

    return $record;
}

/**
 * Bring the record up to date: a closed product on sale again (enabled by
 * anyone, any way) leaves it and is left alone for 24 hours; one that is gone
 * leaves it too. Times older than a day are dropped.
 *
 * @param array $record  pg_sales_watch_closed_normalize()
 * @param array $enabled product id => whether it is on sale now, for the
 *                       closed products that still exist
 * @param int   $now
 * @return array
 */
function pg_sales_watch_closed_reconcile(array $record, array $enabled, $now)
{
    $now = (int) $now;

    foreach ($record['closed'] as $id => $entry) {

        if (!array_key_exists($id, $enabled)) {
            unset($record['closed'][$id]);
        } elseif ($enabled[$id]) {
            unset($record['closed'][$id]);
            $record['back'][$id] = $now;
        }
    }

    foreach ($record['back'] as $id => $at) {
        if ($at <= ($now - 86400)) {
            unset($record['back'][$id]);
        }
    }

    $times = array();

    foreach ($record['times'] as $at) {
        if ($at > ($now - 86400)) {
            $times[] = $at;
        }
    }

    $record['times'] = $times;

    return $record;
}

/**
 * Record the products closed by a pass. The oldest entries go beyond 200.
 *
 * @param array $record
 * @param array $entries product id => array('price', 'reason')
 * @param int   $now
 * @return array
 */
function pg_sales_watch_closed_add(array $record, array $entries, $now)
{
    foreach ($entries as $id => $entry) {
        unset($record['back'][(int) $id]);
        $record['closed'][(int) $id] = array(
            'at'     => (int) $now,
            'price'  => (int) $entry['price'],
            'reason' => (string) $entry['reason'],
        );
        $record['times'][] = (int) $now;
    }

    if (count($record['closed']) > 200) {
        uasort($record['closed'], function ($a, $b) {
            return $a['at'] - $b['at'];
        });
        $record['closed'] = array_slice($record['closed'], -200, null, true);
    }

    return $record;
}

/**
 * What a pass does with the products it found: which it tells of and which
 * it takes off sale.
 *
 * A product a person put back in the last 24 hours, or one already closed,
 * is left alone. More than 5 found at once closes none (a bulk price change
 * looks the same). At most 5 close a pass and 20 a day.
 *
 * @param array $flagged product id => details, most units first
 * @param array $record  pg_sales_watch_closed_reconcile()
 * @param int   $now
 * @param bool  $close   the setting that allows taking products off sale
 * @return array array('told' => ids, 'close' => ids, 'campaign' => bool)
 */
function pg_sales_watch_price_plan(array $flagged, array $record, $now, $close)
{
    $told = array();

    foreach (array_keys($flagged) as $id) {

        if (isset($record['closed'][$id])) {
            continue;
        }

        if (isset($record['back'][$id]) && ($record['back'][$id] > ((int) $now - 86400))) {
            continue;
        }

        $told[] = (int) $id;
    }

    $campaign = (count($told) > 5);
    $closing = array();

    if ($close && !$campaign) {

        $today = 0;

        foreach ($record['times'] as $at) {
            if ($at > ((int) $now - 86400)) {
                $today++;
            }
        }

        $closing = array_slice($told, 0, max(0, min(5, 20 - $today)));
    }

    return array('told' => $told, 'close' => $closing, 'campaign' => $campaign);
}

/**
 * The alert's text: the products counted, the first three named with their
 * price, usual price and units. No cost figure: the text also goes by e-mail
 * and chat, to people who may not read the books.
 *
 * The alert is cut at PG_OPS_ALERT_DETAIL_MAX characters. Where the products
 * taken off go on being sold is what a person has to act on, so the rest gives
 * way to it: fewer products named, then the hint on putting one back, then
 * the bundles' names, and the last product's name only after those.
 *
 * @param array    $flagged product id => array('name', 'price', 'usual', 'units', 'reason')
 * @param array    $plan    pg_sales_watch_price_plan()
 * @param string[] $goes_on where the products taken off go on being sold,
 *                          plain, the fuller sentence first; empty for nowhere
 * @return string
 */
function pg_sales_watch_price_detail(array $flagged, array $plan, array $goes_on = array())
{
    $goes_on = array_values(array_filter(array_map('trim', $goes_on), 'strlen'));

    if (!$goes_on) {
        return pg_sales_watch_price_text($flagged, $plan, 3, true);
    }

    $tries = array();

    foreach ($goes_on as $sentence) {
        foreach (array(array(3, true), array(2, true), array(1, true), array(1, false)) as $try) {
            $tries[] = array($sentence, $try[0], $try[1]);
        }
    }

    $tries[] = array(end($goes_on), 0, false);
    $text = '';

    foreach ($tries as $try) {
        $text = pg_sales_watch_price_text($flagged, $plan, $try[1], $try[2]) . ' ' . $try[0];

        if (mb_strlen($text, 'UTF-8') <= PG_OPS_ALERT_DETAIL_MAX) {
            break;
        }
    }

    return $text;
}

/**
 * The alert's text without that sentence.
 *
 * @param array $flagged
 * @param array $plan
 * @param int   $named how many products are named
 * @param bool  $hint  how a product is put back on sale is said
 * @return string
 */
function pg_sales_watch_price_text(array $flagged, array $plan, $named, $hint)
{
    $symbol = defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '';
    $money = function ($minor) use ($symbol) {
        return function_exists('pg_money_text')
            ? pg_money_text((int) $minor / 100, $symbol)
            : number_format((int) $minor / 100, 2);
    };

    $parts = array();

    foreach (array_slice($plan['told'], 0, $named) as $id) {

        $item = $flagged[$id];

        $parts[] = lang(array(
            'string' => '{var:1}: {var:2} sold at {var:3}, usually {var:4}',
            'vars'   => array($item['name'], (int) $item['units'], $money($item['price']), $money($item['usual'])),
        )) . (($item['reason'] === 'cost') ? ' (' . lang('under its cost') . ')' : '');
    }

    $count = count($plan['told']);

    // The verb agrees with the count, so one product has its own sentence.
    if ($plan['campaign']) {
        $text = lang(array('string' => 'Price drop on {var:1} products; a bulk price change?', 'vars' => array($count))) . ' ';
    } elseif ($count === 1) {
        $text = lang(array('string' => '{var:1} product sells well below its usual price in the last {var:2} hours', 'vars' => array($count, PG_SALES_WATCH_PRICE_HOURS))) . '. ';
    } else {
        $text = lang(array('string' => '{var:1} products sell well below their usual price in the last {var:2} hours', 'vars' => array($count, PG_SALES_WATCH_PRICE_HOURS))) . '. ';
    }

    // A question ends its own sentence, and an ellipsis takes no full stop.
    $text = $parts ? $text . implode('; ', $parts) . (($count > $named) ? '; …' : '.') : rtrim($text);

    if ($plan['close']) {
        $text .= ' ' . ($hint
            ? lang(array('string' => 'Taken off sale: {var:1}. Enabling a product again puts it back.', 'vars' => array(count($plan['close']))))
            : lang(array('string' => 'Taken off sale: {var:1}.', 'vars' => array(count($plan['close'])))));
    } elseif ($plan['campaign']) {
        $text .= ' ' . lang('None was taken off sale.');
    }

    return $text;
}

/**
 * The name an alert gives a product: its Product Name (short_description),
 * else its SKU (products.name). Pure.
 *
 * @param string      $sku   products.name
 * @param string|null $short products.short_description
 * @return string
 */
function pg_sales_watch_product_label($sku, $short)
{
    $short = trim((string) $short);

    return ($short !== '') ? $short : trim((string) $sku);
}

/**
 * Load the API's product writer, api_products_set_enabled(), in a process
 * that is not an API request.
 *
 * @return bool
 */
function pg_sales_watch_product_writer()
{
    if (!function_exists('api_products_set_enabled')) {

        if (!defined('PG_API_PANEL')) {
            define('PG_API_PANEL', true);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');
    }

    return function_exists('api_products_set_enabled');
}

/**
 * The query for the prices written on products over the window, with the
 * row before it that says the price at its start. Only the web channel has
 * rows today; a marketplace sells at the shop's price.
 *
 * Rows of source 'offer' are left out in both halves: a price an offer gives,
 * its end row too, is a deliberate price and never enters the shield, which
 * judges the price written on the product (by hand, an import, the API). An
 * empty or NULL source is a written price.
 *
 * @param array $ids   product ids
 * @param int   $start the window's first second
 * @return string empty with no id
 */
function pg_sales_watch_price_history_sql(array $ids, $start)
{
    $ids = array_values(array_filter(array_map('intval', $ids)));

    if (!$ids) {
        return '';
    }

    $list = implode(', ', $ids);
    $start = (int) $start;
    $written = "((source IS NULL) OR (source <> 'offer'))";

    return "SELECT product_id, price, currency, changed_at
            FROM product_price_history
            WHERE
                (id IN (
                    SELECT MAX(id) FROM product_price_history
                    WHERE (product_id IN (" . $list . ")) AND (channel = 'web') AND " . $written . " AND (changed_at < '" . $start . "')
                    GROUP BY product_id))
                OR ((product_id IN (" . $list . ")) AND (channel = 'web') AND " . $written . " AND (changed_at >= '" . $start . "'))
            ORDER BY product_id, changed_at, id";
}

/**
 * The products the price error shield judges, of those that sold: the ones
 * on sale (one already off sale has nothing to stop), without the donations.
 * A donation's price is the amount the shop suggests, not what it is sold
 * for: a lower suggestion while an appeal brings many gifts is no price
 * error, and must not take the donation off sale. Pure.
 *
 * @param array $ids product ids
 * @return string empty with no id
 */
function pg_sales_watch_price_products_sql(array $ids)
{
    $ids = array_filter(array_map('intval', $ids));

    if (!$ids) {
        return '';
    }

    return "SELECT id, name, short_description FROM products
        WHERE (id IN (" . implode(', ', $ids) . ")) AND (enabled = '1') AND (selection_type <> 'donation')";
}

/**
 * Judge one product's written prices: the newest one against the usual one
 * and the cost.
 *
 * @param array    $rows  array('changed_at', 'price') in time order,
 *                        pg_sales_watch_price_history_sql()
 * @param int      $start
 * @param int      $now
 * @param int|float|null $cost the average cost (pg_stock_cost_number()), null without Accounting
 * @param float    $units units sold in the hours looked back over
 * @param float    $norm
 * @param float    $share
 * @return array|null array('price', 'usual', 'units', 'reason'), null when
 *                    nothing looks wrong
 */
function pg_sales_watch_price_judge(array $rows, $start, $now, $cost, $units, $norm, $share)
{
    if (!$rows) {
        return null;
    }

    $newest = end($rows);
    $usual = pg_sales_watch_price_usual($rows, $start, $now);
    $reason = pg_sales_watch_price_reason($newest['price'], $usual, $cost, $units, $norm, $share);

    if ($reason === '') {
        return null;
    }

    return array(
        'price'  => (int) $newest['price'],
        'usual'  => (int) $usual,
        'units'  => $units,
        'reason' => $reason,
    );
}

/**
 * The products sold on the site or a marketplace in the last hours at a
 * price that looks wrong.
 *
 * @param int   $now
 * @param float $share
 * @return array product id => array('name', 'price', 'usual', 'units', 'reason'),
 *               most units first
 */
function pg_sales_watch_price_flagged($now, $share)
{
    $now = (int) $now;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $since = $now - (PG_SALES_WATCH_PRICE_HOURS * 3600);
    $start = $since - (PG_SALES_WATCH_PRICE_DAYS * 86400);
    $active = function_exists('pg_order_item_active_sql') ? pg_order_item_active_sql() : '';

    // Units in the hours looked back over: at least 5, or nothing to judge.
    $units = array();

    foreach ((array) db_items(
        "SELECT order_items.product_id, SUM(order_items.quantity) AS units
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE
            (orders.order_date > '" . $since . "')
            AND (orders.type IN ('online', 'marketplace'))
            AND (orders.status <> 'incomplete')" . pg_order_own_sale_sql() . "
            AND (order_items.product_id > 0)" . $active . "
        GROUP BY order_items.product_id
        HAVING units >= 5
        ORDER BY units DESC
        LIMIT 200") as $row) {
        $units[(int) $row['product_id']] = (float) $row['units'];
    }

    if (!$units) {
        return array();
    }

    $products = array();

    foreach ((array) db_items(pg_sales_watch_price_products_sql(array_keys($units))) as $row) {
        $products[(int) $row['id']] = pg_sales_watch_product_label($row['name'], $row['short_description']);
    }

    if (!$products) {
        return array();
    }

    $ids = "'" . implode("', '", array_keys($products)) . "'";

    // The norm: units of the 30 days before, per as many hours.
    $norm = array();

    foreach ((array) db_items(
        "SELECT order_items.product_id, SUM(order_items.quantity) AS units
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE
            (orders.order_date > '" . $start . "')
            AND (orders.order_date <= '" . $since . "')
            AND (orders.type IN ('online', 'marketplace'))
            AND (orders.status <> 'incomplete')" . pg_order_own_sale_sql() . "
            AND (order_items.product_id IN (" . $ids . "))" . $active . "
        GROUP BY order_items.product_id") as $row) {
        $norm[(int) $row['product_id']] = (float) $row['units'] * PG_SALES_WATCH_PRICE_HOURS / (PG_SALES_WATCH_PRICE_DAYS * 24);
    }

    // The prices written on the product over the 30 days, with the row
    // before them that says the price at their start.
    $rows = array();

    if (function_exists('pg_price_history_ready') && pg_price_history_ready()) {

        // Prices of before a move to another base currency at the move's rate.
        $move = pg_price_history_move();

        foreach ((array) db_items(pg_sales_watch_price_history_sql(array_keys($products), $start)) as $row) {
            $row = pg_price_history_rebased($row, $move, pg_price_history_currency());
            $rows[(int) $row['product_id']][] = array('changed_at' => (int) $row['changed_at'], 'price' => (int) $row['price']);
        }
    }

    $costs = array();

    if (defined('ERP_ENABLED') && ERP_ENABLED && pg_schema_has('erp_product_costs', 'avg_cost')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_cost.php');

        foreach ((array) db_items("SELECT product_id, " . pg_stock_cost_sql('avg_cost') . " AS avg_cost FROM erp_product_costs WHERE product_id IN (" . $ids . ")") as $row) {
            $costs[(int) $row['product_id']] = pg_stock_cost_number($row['avg_cost']);
        }
    }

    $flagged = array();

    foreach ($units as $id => $sold) {

        if (!isset($products[$id]) || empty($rows[$id])) {
            continue;
        }

        $judged = pg_sales_watch_price_judge($rows[$id], $start, $now, isset($costs[$id]) ? $costs[$id] : null, $sold, isset($norm[$id]) ? $norm[$id] : 0.0, $share);

        if ($judged !== null) {
            $flagged[$id] = array('name' => $products[$id]) + $judged;
        }
    }

    return $flagged;
}

/**
 * The price error check of the operations alert pass.
 *
 * @param int $now
 * @return string[] the codes raised, told or not
 */
function pg_sales_watch_price_check($now)
{
    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
        return array();
    }

    $settings = pg_sales_watch_price_settings();

    $now = (int) $now;

    // During a move to another base currency a price and a cost may be in two
    // currencies, and a product closed for it.
    if (!$settings['price_error'] || ($settings['paused_until'] > $now) || pg_base_move_waits('erp')) {
        return array();
    }

    // The record first: a product a person put back since the last pass is
    // out of it before anything is judged.
    $raw = (string) pg_config_text('sales_watch_closed');
    $record = pg_sales_watch_closed_normalize($raw);

    if ($record['closed']) {

        $enabled = array();

        foreach ((array) db_items(
            "SELECT id, enabled FROM products
            WHERE id IN ('" . implode("', '", array_keys($record['closed'])) . "')" . pg_catalog_bin_live_sql('products')) as $row) {
            $enabled[(int) $row['id']] = ((int) $row['enabled'] === 1);
        }

        $record = pg_sales_watch_closed_reconcile($record, $enabled, $now);

    } else {
        $record = pg_sales_watch_closed_reconcile($record, array(), $now);
    }

    $flagged = pg_sales_watch_price_flagged($now, $settings['price_share']);

    // Told once a day per product.
    foreach (array_keys($flagged) as $id) {
        if (!pg_ops_alert_due(pg_ops_alert_last_sent('price_error', 'p' . $id), $now)) {
            unset($flagged[$id]);
        }
    }

    $plan = pg_sales_watch_price_plan($flagged, $record, $now, $settings['close_products'] && pg_sales_watch_product_writer());

    $closed = array();

    foreach ($plan['close'] as $id) {
        if (api_products_set_enabled($id, false, lang('Sales watch'))) {
            $closed[$id] = array('price' => $flagged[$id]['price'], 'reason' => $flagged[$id]['reason']);
        }
    }

    $plan['close'] = array_keys($closed);
    $record = pg_sales_watch_closed_add($record, $closed, $now);

    $value = (string) json_encode($record);

    if (($value !== $raw) && ($record['closed'] || $record['back'] || $record['times'] || ($raw !== ''))) {
        pg_config_text_claim('sales_watch_closed', $raw, $value);
    }

    if (!$plan['told']) {
        return array();
    }

    // One row for the pass; it links the first product closed, else the
    // first named.
    $first = $plan['close'] ? $plan['close'][0] : $plan['told'][0];
    $goes_on = array();

    // The alert names the products itself, so the sentence does not.
    if ($plan['close']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');
        $facts = pg_product_off_sale_facts($plan['close']);
        $goes_on = array(pg_product_off_sale_sentence($facts, false), pg_product_off_sale_sentence($facts, false, true));
    }

    $sent = pg_ops_alert('price_error', pg_sales_watch_price_detail($flagged, $plan, $goes_on), 'p' . $first, $first);

    if ($sent['sent']) {
        pg_ops_alert_state(function ($state) use ($plan, $now) {
            foreach ($plan['told'] as $id) {
                $state['sent'][pg_ops_alert_key('price_error', 'p' . $id)] = $now;
            }
            return $state;
        });
    }

    return array('price_error');
}
