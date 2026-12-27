<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Customer rhythm rules: how long a unit of a product lasts (days per unit),
 * a customer's own interval between orders, the store's chance curve, the
 * stages a customer moves through between orders and the products due for
 * a reorder. Every function here is pure and works on plain arrays; the
 * nightly pass reads the orders and hands them over.
 *
 * Which orders count and who the customer is come from the Customers
 * Report's own rules (pg_customer_value_order_counts(),
 * pg_customer_value_key()); nothing here copies them. A marketplace order
 * counts for a product's rhythm only: its buyer is never a reorder target
 * and never has a rhythm of their own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Days back a repeat purchase is read for a product's rhythm (24 months).
define('PG_CUSTOMER_RHYTHM_WINDOW_DAYS', 730);

// A product's own rhythm needs this many pairs from this many customers.
define('PG_CUSTOMER_RHYTHM_MIN_PAIRS', 10);
define('PG_CUSTOMER_RHYTHM_MIN_CUSTOMERS', 5);

// Under this many customers with two orders the fixed curve is used.
define('PG_CUSTOMER_RHYTHM_CURVE_CUSTOMERS', 200);

// A band of the store curve needs this many customers who reached it.
define('PG_CUSTOMER_RHYTHM_BAND_MIN', 20);

// Highest band worked out (20 times the interval); above it the last one.
define('PG_CUSTOMER_RHYTHM_BAND_TOP', 40);

// Under this chance a customer past three intervals is Lost.
define('PG_CUSTOMER_RHYTHM_LOST_CHANCE', 0.10);

// Days before a due day the reorder window opens.
define('PG_CUSTOMER_RHYTHM_LEAD_DAYS', 3);

/**
 * The median of a list of numbers as a float; null for an empty list. Pure.
 *
 * @param array $values
 * @return float|null
 */
function pg_customer_rhythm_median($values)
{
    $values = array_values($values);
    $count = count($values);

    if ($count === 0) {
        return null;
    }

    sort($values);
    $middle = (int) floor($count / 2);

    if ($count % 2) {
        return (float) $values[$middle];
    }

    return ($values[$middle - 1] + $values[$middle]) / 2.0;
}

/**
 * Days between two times, as a float rounded to two places. Pure.
 *
 * @param int $from
 * @param int $to
 * @return float
 */
function pg_customer_rhythm_days_between($from, $to)
{
    return round(((int) $to - (int) $from) / 86400, 2);
}

/**
 * The closed periods of the shop as times (includes/fn/shop_closed_periods.php),
 * up to a year ahead; none for a shop without one.
 *
 * @param int $now
 * @return array  pg_shop_closed_ranges()
 */
function pg_customer_rhythm_closed($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_closed_periods.php');

    return pg_shop_closed_ranges(pg_shop_closed_periods(), (int) $now + (366 * 86400));
}

/**
 * The seconds between two times that count: those of a closed period of the
 * shop are no silence. Pure.
 *
 * @param int   $from
 * @param int   $to
 * @param array $closed  pg_customer_rhythm_closed()
 * @return int
 */
function pg_customer_rhythm_counted($from, $to, $closed)
{
    return $closed ? pg_shop_counted_seconds($closed, $from, $to) : ((int) $to - (int) $from);
}

/**
 * Each product's purchases per customer: one entry per purchase time, the
 * quantities of one order added up, in time order. Purchases less than a day
 * apart are one visit. Pure.
 *
 * @param array $lines  customer, product_id, quantity, time
 * @param array $skip   product ids left out
 * @return array        product_id => customer => list of array(time, quantity)
 */
function pg_customer_rhythm_purchases($lines, $skip = array())
{
    $skip = array_flip(array_map('intval', $skip));
    $by = array();

    foreach ($lines as $line) {
        $product = (int) $line['product_id'];
        $customer = (string) $line['customer'];
        $time = (int) $line['time'];

        if (($customer === '') || ($time <= 0) || isset($skip[$product])) {
            continue;
        }

        $by[$product][$customer][$time] = (isset($by[$product][$customer][$time]) ? $by[$product][$customer][$time] : 0) + (int) $line['quantity'];
    }

    $out = array();

    foreach ($by as $product => $customers) {
        foreach ($customers as $customer => $times) {
            ksort($times);
            $list = array();

            foreach ($times as $time => $quantity) {
                $last = count($list) - 1;

                if (($last >= 0) && (($time - $list[$last][0]) < 86400)) {
                    $list[$last][1] += $quantity;
                    continue;
                }

                $list[] = array($time, $quantity);
            }

            $out[$product][$customer] = $list;
        }
    }

    return $out;
}

/**
 * Each product's rhythm (H1, H2): over the last 24 months, every time a
 * customer bought a product again, the days between the two purchases
 * divided by the units of the first. The median of those, from at least 10
 * pairs of 5 customers; with fewer, the median of its product group's pairs
 * (the group with the most pairs that has enough); with none, no rhythm. A
 * subscription product runs on its own clock and is left out, also from its
 * groups. Pure.
 *
 * @param array $lines          customer, product_id, quantity, time; only
 *                              orders that count, marketplace ones included
 * @param array $groups         product_id => group id or list of group ids
 * @param array $subscriptions  product ids sold as a subscription
 * @param int   $now
 * @return array  product_id => days_per_unit, pairs, customers, from
 *                ('product' or 'group'), ordered by product id
 */
function pg_customer_rhythm_products($lines, $groups, $subscriptions, $now)
{
    $pairs = array();
    pg_customer_rhythm_pairs_add($pairs, $lines, $subscriptions, $now);

    return pg_customer_rhythm_products_from_pairs($pairs, $groups, $subscriptions);
}

/**
 * Adds the repeat-purchase pairs of some lines to $pairs: every time a
 * customer bought a product again within the last 24 months, the days
 * between the two purchases divided by the units of the first. The nightly
 * pass hands one customer's lines at a time, so the whole store's lines are
 * never held at once. Pure.
 *
 * @param array $pairs          product_id => v (list of days per unit),
 *                              c (customer => true)
 * @param array $lines          customer, product_id, quantity, time
 * @param array $subscriptions  product ids sold as a subscription
 * @param int   $now
 * @return void
 */
function pg_customer_rhythm_pairs_add(&$pairs, $lines, $subscriptions, $now)
{
    $since = (int) $now - (PG_CUSTOMER_RHYTHM_WINDOW_DAYS * 86400);

    foreach (pg_customer_rhythm_purchases($lines, $subscriptions) as $product => $customers) {
        foreach ($customers as $customer => $list) {
            for ($i = 1, $n = count($list); $i < $n; $i++) {
                if (($list[$i - 1][0] < $since) || ($list[$i - 1][1] <= 0)) {
                    continue;
                }

                if (!isset($pairs[$product])) {
                    $pairs[$product] = array('v' => array(), 'c' => array());
                }

                $pairs[$product]['v'][] = pg_customer_rhythm_days_between($list[$i - 1][0], $list[$i][0]) / $list[$i - 1][1];
                $pairs[$product]['c'][(string) $customer] = true;
            }
        }
    }
}

/**
 * Each product's rhythm from the pairs of pg_customer_rhythm_pairs_add()
 * (H1, H2): its own median with enough pairs, else its product group's.
 * Pure.
 *
 * @param array $pairs          pg_customer_rhythm_pairs_add()
 * @param array $groups         product_id => group id or list of group ids
 * @param array $subscriptions  product ids sold as a subscription
 * @return array  as pg_customer_rhythm_products()
 */
function pg_customer_rhythm_products_from_pairs($pairs, $groups, $subscriptions)
{
    $skip = array_flip(array_map('intval', $subscriptions));
    $products = array();
    $pooled = array();

    foreach ($groups as $product => $ids) {
        if (isset($skip[(int) $product])) {
            continue;
        }

        $products[(int) $product] = array_map('intval', is_array($ids) ? $ids : array($ids));

        foreach ($products[(int) $product] as $group) {
            if (!isset($pooled[$group])) {
                $pooled[$group] = array('v' => array(), 'c' => array());
            }

            if (isset($pairs[(int) $product])) {
                foreach ($pairs[(int) $product]['v'] as $value) {
                    $pooled[$group]['v'][] = $value;
                }

                $pooled[$group]['c'] += $pairs[(int) $product]['c'];
            }
        }
    }

    foreach (array_keys($pairs) as $product) {
        if (!isset($products[$product]) && !isset($skip[(int) $product])) {
            $products[$product] = array();
        }
    }

    $out = array();

    foreach ($products as $product => $ids) {
        $rhythm = pg_customer_rhythm_from_pairs(isset($pairs[$product]) ? $pairs[$product] : array('v' => array(), 'c' => array()), 'product');

        if ($rhythm === null) {
            foreach ($ids as $group) {
                $candidate = pg_customer_rhythm_from_pairs($pooled[$group], 'group');

                if (($candidate !== null) && (($rhythm === null) || ($candidate['pairs'] > $rhythm['pairs']))) {
                    $rhythm = $candidate;
                }
            }
        }

        if ($rhythm !== null) {
            $out[$product] = $rhythm;
        }
    }

    ksort($out);

    return $out;
}

/**
 * A rhythm from the pairs of a product or a group, or null with fewer than
 * 10 pairs of 5 customers. Pure.
 *
 * @param array  $pairs  v (list of days per unit), c (customer => true)
 * @param string $from   'product' or 'group'
 * @return array|null
 */
function pg_customer_rhythm_from_pairs($pairs, $from)
{
    if ((count($pairs['v']) < PG_CUSTOMER_RHYTHM_MIN_PAIRS) || (count($pairs['c']) < PG_CUSTOMER_RHYTHM_MIN_CUSTOMERS)) {
        return null;
    }

    // Four places: a product bought by the thousand lasts a few thousandths
    // of a day a unit, which two places would round to 0.01 or to nothing.
    return array(
        'days_per_unit' => round(pg_customer_rhythm_median($pairs['v']), 4),
        'pairs' => count($pairs['v']),
        'customers' => count($pairs['c']),
        'from' => $from,
    );
}

/**
 * One customer's rhythm (H3): orders, first, last, the gaps between them in
 * days, the own interval (median of the gaps), the days since the last
 * order, the average order and the best 365 days. Only orders that count
 * and are not marketplace orders are read; orders less than a day apart are
 * one visit, so they make no gap. The days the shop was closed are left out
 * of the gaps and of the days since the last order. With no gap the interval
 * is the store's median days to a second order ('own' false); null when the
 * store has none either. Pure.
 *
 * @param array      $orders        order_date, total, refunded_amount,
 *                                  status, cancelled_at, type
 * @param float|null $store_median  pg_customer_rhythm_store_median()
 * @param int        $now
 * @param array      $closed        pg_customer_rhythm_closed()
 * @return array
 */
function pg_customer_rhythm_customer($orders, $store_median, $now, $closed = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $times = array();
    $amounts = array();

    foreach ($orders as $order) {
        $time = isset($order['order_date']) ? (int) $order['order_date'] : 0;

        if (($time <= 0) || (isset($order['type']) && ((string) $order['type'] === 'marketplace')) || !pg_customer_value_order_counts($order)) {
            continue;
        }

        // Nobody came back to buy an exchange: only its money counts.
        if (pg_order_is_own_sale($order)) {
            $times[] = $time;
        }

        $amounts[] = array($time, pg_customer_value_order_base($order));
    }

    sort($times);
    $gaps = array();

    for ($i = 1, $n = count($times); $i < $n; $i++) {
        $counted = pg_customer_rhythm_counted($times[$i - 1], $times[$i], $closed);

        if ($counted >= 86400) {
            $gaps[] = pg_customer_rhythm_days_between(0, $counted);
        }
    }

    $own = ($gaps !== array());
    $interval = $own ? round(pg_customer_rhythm_median($gaps), 2) : (($store_median === null) ? null : (float) $store_median);
    $last = $times ? $times[count($times) - 1] : 0;
    $total = 0;

    foreach ($amounts as $amount) {
        $total += $amount[1];
    }

    return array(
        'orders' => count($times),
        'first' => $times ? $times[0] : 0,
        'last' => $last,
        'gaps' => $gaps,
        'first_gap' => $own ? $gaps[0] : null,
        'interval' => $interval,
        'own' => $own,
        'days' => $last ? (int) floor(pg_customer_rhythm_counted($last, $now, $closed) / 86400) : 0,
        'average' => $times ? (int) round($total / count($times)) : 0,
        'best_year' => pg_customer_rhythm_best_year($amounts),
    );
}

/**
 * The most a customer spent in any 365 days, in minor units. Pure.
 *
 * @param array $amounts  list of array(time, amount)
 * @return int
 */
function pg_customer_rhythm_best_year($amounts)
{
    usort($amounts, function ($a, $b) {
        return $a[0] - $b[0];
    });

    $best = 0;
    $sum = 0;
    $start = 0;

    foreach ($amounts as $i => $amount) {
        $sum += $amount[1];

        while (($amount[0] - $amounts[$start][0]) >= (365 * 86400)) {
            $sum -= $amounts[$start][1];
            $start++;
        }

        $best = max($best, $sum);
    }

    return (int) $best;
}

/**
 * The store's median days to a second order, for one-order customers (H3);
 * null when no customer has ordered twice. Pure.
 *
 * @param array $customers  pg_customer_rhythm_customer() results
 * @return float|null
 */
function pg_customer_rhythm_store_median($customers)
{
    $gaps = array();

    foreach ($customers as $customer) {
        if ($customer['first_gap'] !== null) {
            $gaps[] = $customer['first_gap'];
        }
    }

    $median = pg_customer_rhythm_median($gaps);

    return ($median === null) ? null : round($median, 2);
}

/**
 * The band of a silence: its multiple of the interval in steps of 0.5. Pure.
 *
 * @param float $multiple
 * @return int
 */
function pg_customer_rhythm_band($multiple)
{
    return min(PG_CUSTOMER_RHYTHM_BAND_TOP + 1, max(0, (int) floor(($multiple / 0.5) + 1e-9)));
}

/**
 * The fixed curve, used under 200 customers with two orders (H4): the
 * chance a customer still orders again by band, falling from 90% below one
 * interval to 8% from six intervals on. Pure.
 *
 * @param int $band
 * @return float
 */
function pg_customer_rhythm_fixed_chance($band)
{
    $curve = array(0.90, 0.90, 0.80, 0.70, 0.55, 0.45, 0.35, 0.28, 0.22, 0.17, 0.13, 0.11);

    return isset($curve[$band]) ? $curve[$band] : 0.08;
}

/**
 * The store's chance curve (H4): for each band, among the customers whose
 * silence once reached it, the share who ordered again. A band reached by
 * fewer than 20 customers ends the curve; it never rises from one band to
 * the next. Fixed when fewer than 200 customers have two orders. Pure.
 *
 * @param array $customers  pg_customer_rhythm_customer() results
 * @return array  fixed (bool), bands (band => chance)
 */
function pg_customer_rhythm_curve($customers)
{
    $counts = pg_customer_rhythm_curve_counts();

    foreach ($customers as $customer) {
        pg_customer_rhythm_curve_add($counts, $customer);
    }

    return pg_customer_rhythm_curve_finish($counts);
}

/**
 * The empty counts the store curve is added up in. Pure.
 *
 * @return array  repeat, reached, returned
 */
function pg_customer_rhythm_curve_counts()
{
    $reached = array_fill(0, PG_CUSTOMER_RHYTHM_BAND_TOP + 2, 0);

    return array('repeat' => 0, 'reached' => $reached, 'returned' => $reached);
}

/**
 * Adds one customer to the curve's counts: the highest band their silence
 * reached, and the highest band they came back from. Pure.
 *
 * @param array $counts    pg_customer_rhythm_curve_counts()
 * @param array $customer  pg_customer_rhythm_customer()
 * @return void
 */
function pg_customer_rhythm_curve_add(&$counts, $customer)
{
    if ($customer['orders'] >= 2) {
        $counts['repeat']++;
    }

    if (($customer['interval'] === null) || ($customer['interval'] <= 0) || !$customer['orders']) {
        return;
    }

    $back = -1;

    foreach ($customer['gaps'] as $gap) {
        $back = max($back, pg_customer_rhythm_band($gap / $customer['interval']));
    }

    $top = max($back, pg_customer_rhythm_band($customer['days'] / $customer['interval']));

    // Counted once per customer and band, added up from the top below.
    $counts['reached'][$top]++;

    if ($back >= 0) {
        $counts['returned'][$back]++;
    }
}

/**
 * The store curve from its counts. Pure.
 *
 * @param array $counts  pg_customer_rhythm_curve_counts() with every customer added
 * @return array  fixed (bool), bands (band => chance)
 */
function pg_customer_rhythm_curve_finish($counts)
{
    if ($counts['repeat'] < PG_CUSTOMER_RHYTHM_CURVE_CUSTOMERS) {
        return array('fixed' => true, 'bands' => array());
    }

    $bands = array();
    $reach = 0;
    $back = 0;
    $totals = array();

    for ($band = PG_CUSTOMER_RHYTHM_BAND_TOP + 1; $band >= 0; $band--) {
        $reach += $counts['reached'][$band];
        $back += $counts['returned'][$band];
        $totals[$band] = array($reach, $back);
    }

    $floor = 1.0;

    for ($band = 0; $band <= PG_CUSTOMER_RHYTHM_BAND_TOP + 1; $band++) {
        if ($totals[$band][0] < PG_CUSTOMER_RHYTHM_BAND_MIN) {
            break;
        }

        $floor = min($floor, $totals[$band][1] / $totals[$band][0]);
        $bands[$band] = $floor;
    }

    return array('fixed' => false, 'bands' => $bands);
}

/**
 * The chance a customer silent for $days at their interval still orders
 * again (H4). Past the store curve's last band: the fixed curve, never above
 * that last band. 0 without an interval. Pure.
 *
 * @param array      $curve     pg_customer_rhythm_curve()
 * @param int        $days
 * @param float|null $interval
 * @return float
 */
function pg_customer_rhythm_chance($curve, $days, $interval)
{
    if (($interval === null) || ($interval <= 0)) {
        return 0.0;
    }

    $band = pg_customer_rhythm_band($days / $interval);

    if (!empty($curve['fixed']) || empty($curve['bands'])) {
        return pg_customer_rhythm_fixed_chance($band);
    }

    if (isset($curve['bands'][$band])) {
        return (float) $curve['bands'][$band];
    }

    return (float) min(end($curve['bands']), pg_customer_rhythm_fixed_chance($band));
}

/**
 * Expected spend in the next 12 months (H5): chance x 365 / interval x the
 * average order, at most twice the best 365 days; minor units. A shop with
 * closed periods has fewer days in its year, as the interval has. Pure.
 *
 * @param float      $chance
 * @param float|null $interval
 * @param int        $average
 * @param int        $best_year
 * @param int|float  $year       the days of the next 12 months that count
 * @return int
 */
function pg_customer_rhythm_expected($chance, $interval, $average, $best_year, $year = 365)
{
    if (($interval === null) || ($interval <= 0)) {
        return 0;
    }

    return (int) round(min($chance * $year / $interval * $average, 2 * $best_year));
}

/**
 * A stage's place in the order a customer moves through between orders.
 * Regular and Won back are both on time. Pure.
 *
 * @param string $stage
 * @return int  -1 for no stage
 */
function pg_customer_rhythm_stage_rank($stage)
{
    $ranks = array('regular' => 0, 'won_back' => 0, 'due' => 1, 'late' => 2, 'slipping' => 3, 'lost' => 4);

    return isset($ranks[$stage]) ? $ranks[$stage] : -1;
}

/**
 * The stage for $days since the last order at interval i (H6): Regular
 * (d < i), Due (i <= d < 2i), Late (2i <= d < 3i), Slipping away (d >= 3i,
 * chance 10% or more), Lost (d >= 3i, chance under 10%); Won back instead of
 * Regular after a return from Late or later. '' without an interval. Pure.
 *
 * @param int        $days
 * @param float|null $interval
 * @param float      $chance
 * @param bool       $won_back  the last order came after Late, Slipping away or Lost
 * @return string  regular, won_back, due, late, slipping, lost or ''
 */
function pg_customer_rhythm_stage($days, $interval, $chance, $won_back)
{
    if (($interval === null) || ($interval <= 0)) {
        return '';
    }

    if ($days < $interval) {
        return $won_back ? 'won_back' : 'regular';
    }

    if ($days < 2 * $interval) {
        return 'due';
    }

    if ($days < 3 * $interval) {
        return 'late';
    }

    return ($chance >= PG_CUSTOMER_RHYTHM_LOST_CHANCE) ? 'slipping' : 'lost';
}

/**
 * Between orders a stage only moves forward: the later of the stored and
 * the worked-out stage. Pure.
 *
 * @param string $stored
 * @param string $computed
 * @return string
 */
function pg_customer_rhythm_stage_forward($stored, $computed)
{
    return (pg_customer_rhythm_stage_rank($computed) > pg_customer_rhythm_stage_rank($stored)) ? $computed : (string) $stored;
}

/**
 * A customer's stage after a rebuild (H6, H7). With no order since the
 * stored one the stored interval is kept and the stage only moves forward;
 * a new order fixes the bounds again from the customer's interval, and the
 * stage the silence before it had reached decides Won back. Pure.
 *
 * @param array|null $stored    stage, interval, last; null for a new customer
 * @param array      $customer  pg_customer_rhythm_customer()
 * @param array      $curve     pg_customer_rhythm_curve()
 * @return array  stage, interval, last, from (the stage before), moved
 */
function pg_customer_rhythm_step($stored, $customer, $curve)
{
    $from = ($stored && isset($stored['stage'])) ? (string) $stored['stage'] : '';
    $days = (int) $customer['days'];

    if ($stored && ($from !== '') && ((int) $customer['last'] <= (int) $stored['last'])) {
        $interval = ($stored['interval'] === null) ? $customer['interval'] : (float) $stored['interval'];
        $computed = pg_customer_rhythm_stage($days, $interval, pg_customer_rhythm_chance($curve, $days, $interval), $from === 'won_back');
        $stage = pg_customer_rhythm_stage_forward($from, $computed);
    } else {
        $interval = $customer['interval'];
        $won_back = false;

        if ($customer['gaps']) {
            // The silence before the latest order, at the bounds it ran under.
            $gap = $customer['gaps'][count($customer['gaps']) - 1];
            $before_interval = ($stored && !empty($stored['interval'])) ? (float) $stored['interval'] : $interval;
            $before = pg_customer_rhythm_stage($gap, $before_interval, pg_customer_rhythm_chance($curve, $gap, $before_interval), false);
            $won_back = pg_customer_rhythm_stage_rank(pg_customer_rhythm_stage_forward($from, $before)) >= pg_customer_rhythm_stage_rank('late');
        }

        $stage = pg_customer_rhythm_stage($days, $interval, pg_customer_rhythm_chance($curve, $days, $interval), $won_back);
    }

    return array(
        'stage' => $stage,
        'interval' => $interval,
        'last' => (int) $customer['last'],
        'from' => $from,
        'moved' => ($stage !== $from),
    );
}

/**
 * The products due for a reorder for one customer (H8): for each product
 * with a rhythm, its last purchase's day plus days per unit x units; due
 * once the window has opened, 3 days before. A product bought again since
 * is judged by the new purchase. A marketplace purchase is never due, but
 * one made since the last web purchase of the product means the customer
 * has it, so that product is not due either.
 * Products off sale or out of stock (false in $available) are left out.
 * Pure.
 *
 * @param array      $lines      customer, product_id, quantity, time, type
 * @param array      $rhythms    pg_customer_rhythm_products()
 * @param int        $now
 * @param array|null $available  product_id => bool; a missing id is available
 * @param int        $lead_days
 * @return array  list of product_id, quantity, last, due; by product id
 */
function pg_customer_rhythm_due_products($lines, $rhythms, $now, $available = null, $lead_days = PG_CUSTOMER_RHYTHM_LEAD_DAYS)
{
    $own = array();
    $market = array();

    foreach ($lines as $line) {
        if (isset($line['type']) && ((string) $line['type'] === 'marketplace')) {
            $product = (int) $line['product_id'];
            $market[$product] = max(isset($market[$product]) ? $market[$product] : 0, (int) $line['time']);
            continue;
        }

        $line['customer'] = 'self';
        $own[] = $line;
    }

    $due = array();

    foreach (pg_customer_rhythm_purchases($own) as $product => $customers) {
        if (!isset($rhythms[$product]) || ((float) $rhythms[$product]['days_per_unit'] <= 0) || (is_array($available) && isset($available[$product]) && !$available[$product])) {
            continue;
        }

        $last = $customers['self'][count($customers['self']) - 1];

        // Bought again on a marketplace since the last web purchase: not
        // due from the web purchase.
        if (($last[1] <= 0) || (isset($market[$product]) && ($market[$product] >= $last[0]))) {
            continue;
        }

        $day = $last[0] + (int) round($rhythms[$product]['days_per_unit'] * $last[1] * 86400);

        if ((int) $now >= ($day - ((int) $lead_days * 86400))) {
            $due[$product] = array('product_id' => (int) $product, 'quantity' => (int) $last[1], 'last' => (int) $last[0], 'due' => $day);
        }
    }

    ksort($due);

    return array_values($due);
}
