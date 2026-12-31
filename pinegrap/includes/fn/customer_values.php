<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Customer value summary: repeat purchase, value per customer, cohorts and
 * the groups' cells, worked out from the orders by the general job and kept
 * as one settings text (config_text 'customer_values'). No table: the job
 * walks the orders by date in runs bounded in time, keeps its place and the
 * per-customer state in a temp file between runs, and replaces the summary
 * in one write when the whole walk is done. Nothing is added to the order
 * path; a figure is never repaired in place, only rebuilt.
 *
 * One rule says which orders count (pg_customer_value_order_counts()), one
 * says for how much (pg_customer_value_order_amount(), in base units
 * pg_customer_value_order_base()), one in which unit
 * (pg_customer_value_order_unit()) and one who the customer is
 * (pg_customer_value_key(); an order with no address joins the address its
 * contact gives, pg_customer_value_add_rows()). Every figure goes through
 * them.
 *
 * The summary holds no name, address or e-mail: a customer is a hash while
 * the walk runs, and a top customer is kept as their last order's number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// A summary older than this is rebuilt.
define('PG_CUSTOMER_VALUE_INTERVAL', 86400);

// Seconds of a general job tick the rebuild may use.
define('PG_CUSTOMER_VALUE_TICK_SECONDS', 20);

// Orders read per query.
define('PG_CUSTOMER_VALUE_PAGE', 2000);

// Months kept in the summary's month table, cohorts kept, top customers kept.
define('PG_CUSTOMER_VALUE_MONTHS', 36);
define('PG_CUSTOMER_VALUE_COHORTS', 24);
define('PG_CUSTOMER_VALUE_TOP', 20);

/**
 * Whether an order counts: complete or exported, never cancelled, and not
 * refunded in full. A free order counts. An exchange refunded in full does
 * too: the money of the order before it went back with it.
 *
 * @param array $order  status, total, refunded_amount, cancelled_at, follows_kind, return_paid
 * @return bool
 */
function pg_customer_value_order_counts($order)
{
    $status = isset($order['status']) ? (string) $order['status'] : '';

    if (($status !== 'complete') && ($status !== 'exported')) {
        return false;
    }

    if (!empty($order['cancelled_at'])) {
        return false;
    }

    $refunded = isset($order['refunded_amount']) ? (int) $order['refunded_amount'] : 0;

    if (($refunded <= 0) || ($refunded < (int) $order['total'])) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    return pg_order_return_paid($order) > 0;
}

/**
 * What an order is worth: its total less what was refunded, never below
 * zero, and less what a return paid of it, which the order before it counts
 * (pg_order_revenue()): an exchange that was refunded is below zero.
 *
 * @param array $order  total, refunded_amount, follows_kind, return_paid
 * @return int minor units
 */
function pg_customer_value_order_amount($order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $refunded = isset($order['refunded_amount']) ? (int) $order['refunded_amount'] : 0;

    return pg_order_revenue($order) - min($refunded, (int) $order['total']);
}

/**
 * pg_customer_value_order_amount() in SQL, for what a customer spent: the
 * order's own units (wrap it in pg_order_base_sql() for a sum).
 *
 * @param string $table         the orders table's name or alias
 * @param bool   $has_refunded  orders.refunded_amount exists
 * @param bool|null $has_returned  as pg_customer_value_order_back_sql() takes it
 * @return string  SQL
 */
function pg_customer_value_order_amount_sql($table, $has_refunded, $has_returned = null)
{
    $table = (string) preg_replace('/[^a-z0-9_]/i', '', (string) $table);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $revenue = pg_order_revenue_sql($table);

    if (!$has_refunded) {
        return $revenue;
    }

    return '(CAST(' . $revenue . ' AS SIGNED) - GREATEST(0, LEAST(CAST(' . $table . '.total AS SIGNED), CAST('
        . pg_customer_value_order_back_sql($table, true, $has_returned) . ' AS SIGNED))))';
}

/**
 * What came off an order after it was placed, in SQL: the money refunded or
 * what its return invoices credit, whichever is more. Goods given back on an
 * order nobody has paid yet (on account, cash on delivery) return no money,
 * only the invoice falls; of a paid order both name the same goods. The part
 * of a return that paid an exchange stays with this order, as the exchange
 * counts without it (pg_order_revenue()). Read as refunded_amount
 * it is what pg_customer_value_order_counts() and
 * pg_customer_value_order_amount() take off.
 *
 * @param string    $table         the orders table's name or alias
 * @param bool      $has_refunded  orders.refunded_amount exists
 * @param bool|null $has_returned  the ERP's return invoices exist, read when null
 * @return string  SQL, in the order's own units
 */
function pg_customer_value_order_back_sql($table, $has_refunded, $has_returned = null)
{
    $table = (string) preg_replace('/[^a-z0-9_]/i', '', (string) $table);
    $refunded = $has_refunded ? 'COALESCE(' . $table . '.refunded_amount, 0)' : '0';

    if ($has_returned === null) {
        $has_returned = pg_schema_has('orders', 'erp_invoice_id') && pg_schema_has('erp_invoices', 'parent_invoice_id');
    }

    if (!$has_returned) {
        return $refunded;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    $returned = 'CAST(' . pg_order_erp_returned_amount_sql($table) . ' AS SIGNED)'
        . (pg_order_return_paid_ready() ? ' - CAST(' . pg_order_exchanged_away_sql($table . '.id', 1) . ' AS SIGNED)' : '');

    return 'CASE WHEN ' . $table . '.erp_invoice_id > 0 THEN GREATEST(' . $refunded . ', ' . $returned . ') ELSE ' . $refunded . ' END';
}

/**
 * What came off one order, by the rule of pg_customer_value_order_back_sql():
 * the money refunded or what its return invoices credit, whichever is more.
 * Nothing is asked of the database for an order that has no invoice.
 *
 * @param array $order the orders row: id, refunded_amount, erp_invoice_id when the caller read it
 * @return int in the order's own units
 */
function pg_customer_value_order_back(array $order)
{
    $refunded = max(0, (int) ($order['refunded_amount'] ?? 0));
    $order_id = (int) ($order['id'] ?? 0);

    if (
        ($order_id <= 0)
        || (isset($order['erp_invoice_id']) && ((int) $order['erp_invoice_id'] <= 0))
        || !pg_schema_has('orders', 'erp_invoice_id')
        || !pg_schema_has('erp_invoices', 'parent_invoice_id')
    ) {
        return $refunded;
    }

    $back = db_value('SELECT ' . pg_customer_value_order_back_sql('orders', pg_schema_has('orders', 'refunded_amount'), true)
        . " FROM orders WHERE orders.id = '" . $order_id . "'");

    return max($refunded, (int) $back);
}

/**
 * The part of an order's total that was refunded, in SQL: the money that
 * went back, without goods only credited on a return invoice
 * (pg_customer_value_order_back_sql()), never more than the total, in the order's own units. Pure.
 *
 * @param string $table         the orders table's name or alias
 * @param bool   $has_refunded  orders.refunded_amount exists
 * @return string  SQL
 */
function pg_customer_value_order_refunded_sql($table, $has_refunded)
{
    $table = (string) preg_replace('/[^a-z0-9_]/i', '', (string) $table);

    if (!$has_refunded) {
        return '0';
    }

    return 'GREATEST(0, LEAST(CAST(' . $table . '.total AS SIGNED), CAST(COALESCE(' . $table . '.refunded_amount, 0) AS SIGNED)))';
}

/**
 * What an order is worth in base minor units: a web order charged in
 * another currency (a market's) keeps its amounts in that currency and
 * counts at its own rate, as in the other sums over orders; 0 when the rate
 * is not known. Pure.
 *
 * @param array       $order  total, refunded_amount, charged_currency, charged_rate
 * @param string|null $base   BASE_CURRENCY_CODE when omitted
 * @return int
 */
function pg_customer_value_order_base($order, $base = null)
{
    return pg_order_base_amount(pg_customer_value_order_amount($order), $order, $base);
}

/**
 * The unit an order is counted in: the base currency, except for a
 * marketplace order whose currency code names another unit. A web order's
 * currency_code is only what the visitor was shown. Pure.
 *
 * @param array  $order  type, currency_code
 * @param string $base   BASE_CURRENCY_CODE
 * @return string
 */
function pg_customer_value_order_unit($order, $base)
{
    $base = strtoupper((string) $base);

    if (!isset($order['type']) || ((string) $order['type'] !== 'marketplace')) {
        return $base;
    }

    $code = strtoupper(trim(isset($order['currency_code']) ? (string) $order['currency_code'] : ''));

    return ($code === '') ? $base : $code;
}

/**
 * Who the customer is: the billing e-mail folded to lower case, hashed so
 * no address is kept; an order with no e-mail goes by its contact. '' when
 * the order has neither. Worked out again at every rebuild, where an order
 * that goes by its contact joins the address that contact gives
 * (pg_customer_value_place()). Pure.
 *
 * @param array $order  billing_email_address, contact_id
 * @return string
 */
function pg_customer_value_key($order)
{
    $email = isset($order['billing_email_address']) ? trim((string) $order['billing_email_address']) : '';

    if ($email !== '') {
        $email = function_exists('mb_strtolower') ? mb_strtolower($email, 'UTF-8') : strtolower($email);

        return 'e' . substr(md5($email), 0, 20);
    }

    $contact = isset($order['contact_id']) ? (int) $order['contact_id'] : 0;

    return ($contact > 0) ? 'c' . $contact : '';
}

/**
 * A month as a running number (year * 12 + month - 1) in the site's time.
 * Pure.
 *
 * @param int $time
 * @return int
 */
function pg_customer_value_month($time)
{
    return ((int) date('Y', (int) $time) * 12) + (int) date('n', (int) $time) - 1;
}

/**
 * A running month number as 'YYYY-MM'. Pure.
 *
 * @param int $month
 * @return string
 */
function pg_customer_value_month_label($month)
{
    return sprintf('%04d-%02d', intdiv((int) $month, 12), ((int) $month % 12) + 1);
}

/**
 * The state of a new rebuild that counts the orders placed up to $started.
 *
 * @param int $started
 * @return array
 */
function pg_customer_value_state_new($started)
{
    return array(
        'v' => 3,
        'started' => (int) $started,
        'date' => 0,
        'id' => 0,
        'done' => 0,
        'total' => 0,
        'unplaced' => 0,
        // key => "time,amount,number" of each order, oldest first, joined by ";"
        'customers' => array(),
        // contact id => the key of the address the contact gave last
        'links' => array(),
        // unit => array(orders, value)
        'apart' => array(),
    );
}

/**
 * Two customers' order lists as one, oldest first; at one second the first
 * list's order comes first. Pure.
 *
 * @param string $a  "time,amount,number;…", oldest first
 * @param string $b
 * @return string
 */
function _pg_customer_value_orders_join($a, $b)
{
    $a = explode(';', $a);
    $b = explode(';', $b);
    $joined = array();
    $j = 0;

    foreach ($a as $order) {
        // (int) of "time,amount,number" is its time.
        while (isset($b[$j]) && ((int) $b[$j] < (int) $order)) {
            $joined[] = $b[$j++];
        }

        $joined[] = $order;
    }

    return implode(';', array_merge($joined, array_slice($b, $j)));
}

/**
 * Whose order it is when a contact's orders are read in date order: an
 * order with an address is that address's customer, one without goes to the
 * address its contact gave last, or waits under the contact while it gave
 * none. The contact's first address takes over the orders waiting there:
 * the caller moves them. Only an order in the base currency's unit tells an
 * address. The one place this rule is written: the Customers Report and
 * customer rhythm both ask it. Pure.
 *
 * @param array  $links  contact id => the key of the address given last
 * @param array  $order  billing_email_address, contact_id, type,
 *                       currency_code; one that counts
 * @param string $base   BASE_CURRENCY_CODE
 * @return array  array(key, the waiting key it takes over); '' for none
 */
function pg_customer_value_place(&$links, $order, $base)
{
    $key = pg_customer_value_key($order);
    $contact = isset($order['contact_id']) ? (int) $order['contact_id'] : 0;

    if (($key === '') || ($contact <= 0)) {
        return array($key, '');
    }

    $waiting = 'c' . $contact;

    if ($key === $waiting) {
        return array(isset($links[$contact]) ? $links[$contact] : $key, '');
    }

    if (pg_customer_value_order_unit($order, $base) !== strtoupper((string) $base)) {
        return array($key, '');
    }

    $links[$contact] = $key;

    return array($key, $waiting);
}

/**
 * Adds an amount to a customer's latest order, the count left as it is. A
 * customer none of whose own orders was read yet is left out. Pure.
 *
 * @param array  $customers key => "time,amount,number;…"
 * @param string $key
 * @param int    $amount
 * @return array the customers
 */
function _pg_customer_value_amount_add($customers, $key, $amount)
{
    if (((int) $amount === 0) || !isset($customers[$key])) {
        return $customers;
    }

    $orders = explode(';', $customers[$key]);
    $last = explode(',', array_pop($orders));
    $last[1] = (int) $last[1] + (int) $amount;
    $orders[] = implode(',', $last);
    $customers[$key] = implode(';', $orders);

    return $customers;
}

/**
 * Add a page of order rows, read in date order, to the state and move its
 * place to the last row. An order without an address goes where
 * pg_customer_value_place() puts it. An order that follows another is no
 * order more: its amount joins the customer's latest order. Pure.
 *
 * @param array  $state
 * @param array  $rows
 * @param string $base
 * @return void
 */
function pg_customer_value_add_rows(&$state, $rows, $base)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $base = strtoupper((string) $base);

    foreach ($rows as $order) {
        $own = pg_order_is_own_sale($order);
        $state['date'] = (int) $order['order_date'];
        $state['id'] = (int) $order['id'];
        $state['done']++;

        // An order with no date cannot be placed in a month or an age; the
        // pass's total leaves it out too.
        if (((int) $order['order_date'] <= 0) || !pg_customer_value_order_counts($order)) {
            continue;
        }

        $unit = pg_customer_value_order_unit($order, $base);
        $amount = ($unit === $base) ? pg_customer_value_order_base($order, $base) : pg_customer_value_order_amount($order);

        if ($unit !== $base) {
            if (!isset($state['apart'][$unit])) {
                $state['apart'][$unit] = array(0, 0);
            }

            $state['apart'][$unit][0] += $own ? 1 : 0;
            $state['apart'][$unit][1] += $amount;
            continue;
        }

        list($key, $waiting) = pg_customer_value_place($state['links'], $order, $base);

        if ($key === '') {
            $state['unplaced']++;
            continue;
        }

        if (($waiting !== '') && isset($state['customers'][$waiting])) {
            $state['customers'][$key] = isset($state['customers'][$key])
                ? _pg_customer_value_orders_join($state['customers'][$key], $state['customers'][$waiting])
                : $state['customers'][$waiting];
            unset($state['customers'][$waiting]);
        }

        // With none of the customer's own orders before it, an exchange stands
        // for the sale it follows; goods sent again have nothing to stand for.
        if (!$own && (isset($state['customers'][$key]) || !pg_order_gave($order))) {
            $state['customers'] = _pg_customer_value_amount_add($state['customers'], $key, $amount);
            continue;
        }

        $text = (int) $order['order_date'] . ',' . $amount . ',' . (int) $order['order_number'];

        if (isset($state['customers'][$key])) {
            $state['customers'][$key] .= ';' . $text;
        } else {
            $state['customers'][$key] = $text;
        }
    }
}

/**
 * The state as the text kept between runs. Pure.
 *
 * @param array $state
 * @return string
 */
function pg_customer_value_state_encode($state)
{
    return serialize($state);
}

/**
 * The state read back, or null when the text is not one. A state of an
 * earlier shape (v 2 kept no single orders) is not one either, so its pass
 * starts again.
 *
 * @param string $text
 * @return array|null
 */
function pg_customer_value_state_decode($text)
{
    $state = @unserialize((string) $text, array('allowed_classes' => false));

    if (!is_array($state) || !isset($state['v'], $state['started'], $state['customers']) || ((int) $state['v'] !== 3)) {
        return null;
    }

    return $state;
}

/**
 * Keep the best PG_CUSTOMER_VALUE_TOP rows by value, order number breaking
 * a tie. Pure.
 *
 * @param array $top    rows array(number, value, orders)
 * @param array $row
 * @return array
 */
function _pg_customer_value_top_add($top, $row)
{
    if ($row[1] <= 0) {
        return $top;
    }

    $top[] = $row;

    if (count($top) > PG_CUSTOMER_VALUE_TOP * 2) {
        $top = _pg_customer_value_top_sort($top);
    }

    return $top;
}

/**
 * @param array $top
 * @return array
 */
function _pg_customer_value_top_sort($top)
{
    usort($top, function ($a, $b) {
        if ($a[1] !== $b[1]) {
            return ($a[1] < $b[1]) ? 1 : -1;
        }

        return ($a[0] < $b[0]) ? -1 : (($a[0] > $b[0]) ? 1 : 0);
    });

    return array_slice($top, 0, PG_CUSTOMER_VALUE_TOP);
}

/**
 * The groups' age bounds in days: a last order within each, then longer.
 * Pure.
 *
 * @return int[]
 */
function pg_customer_value_ages()
{
    return array(30, 90, 180, 365);
}

/**
 * The age row of a customer whose last order was $days ago: 0 for within
 * 30 days (30 itself included), up to 4 for longer than 365. Pure.
 *
 * @param float $days
 * @return int
 */
function pg_customer_value_cell_age($days)
{
    foreach (pg_customer_value_ages() as $i => $bound) {
        if ($days <= $bound) {
            return $i;
        }
    }

    return count(pg_customer_value_ages());
}

/**
 * The orders column of a customer: 0 for one order, 1 for two or three, 2
 * for four or more. Pure.
 *
 * @param int $orders
 * @return int
 */
function pg_customer_value_cell_band($orders)
{
    return ($orders >= 4) ? 2 : (($orders >= 2) ? 1 : 0);
}

/**
 * The summary of a finished walk. Tiles are kept for the last 1, 3, 6, 12
 * and 24 whole months and for all time, each array(customers, customers with
 * two orders or more, orders, value, average days between orders); months
 * array(first-time orders, first-time value, returning orders, returning
 * value); cohorts array(size, then of the twelve months after the first how
 * many ordered in each); cells [last order age][orders] array(customers,
 * value), ages up to 30, 90, 180, 365 days and longer, orders 1, 2-3, 4+.
 * Pure.
 *
 * @param array  $state
 * @param string $base
 * @return array
 */
function pg_customer_value_finish($state, $base)
{
    $now = (int) $state['started'];
    $this_month = pg_customer_value_month($now);
    $recent_from = $now - 365 * 86400;
    $periods = array(1, 3, 6, 12, 24);
    $ages = pg_customer_value_ages();

    $tiles = array();
    $repeaters = array();

    foreach ($periods as $p) {
        $tiles[(string) $p] = array(0, 0, 0, 0, 0, 0);
        $repeaters[$p] = array($this_month - $p, $this_month - 1);
    }

    $tiles['all'] = array(0, 0, 0, 0, 0, 0);

    $cohorts = array();
    $cohort_from = $this_month - PG_CUSTOMER_VALUE_COHORTS + 1;

    for ($m = $cohort_from; $m <= $this_month; $m++) {
        $cohorts[$m] = array_fill(0, 13, 0);
    }

    $cells = array();

    for ($a = 0; $a <= count($ages); $a++) {
        $cells[$a] = array(array(0, 0), array(0, 0), array(0, 0));
    }

    $top_all = array();
    $top_year = array();
    $customers = 0;

    // month => array(first orders, first value, returning orders, returning value, gap seconds, gaps)
    $month_rows = array();

    foreach ($state['customers'] as $text) {
        $last = 0;
        $number = 0;
        $orders = 0;
        $value = 0;
        $recent_orders = 0;
        $recent_value = 0;
        $months = array();
        $customers++;

        foreach (explode(';', $text) as $order) {
            $order = explode(',', $order);
            $time = (int) $order[0];
            $amount = (int) $order[1];
            $month = pg_customer_value_month($time);

            if (!isset($month_rows[$month])) {
                $month_rows[$month] = array(0, 0, 0, 0, 0, 0);
            }

            if ($orders === 0) {
                $month_rows[$month][0]++;
                $month_rows[$month][1] += $amount;
            } else {
                $month_rows[$month][2]++;
                $month_rows[$month][3] += $amount;
                $month_rows[$month][4] += $time - $last;
                $month_rows[$month][5]++;
            }

            if ($time >= $recent_from) {
                $recent_orders++;
                $recent_value += $amount;
            }

            $months[] = $month;
            $orders++;
            $value += $amount;
            $last = $time;
            $number = (int) $order[2];
        }

        $tiles['all'][0]++;

        if ($orders >= 2) {
            $tiles['all'][1]++;
        }

        foreach ($repeaters as $p => $range) {
            $in = 0;

            foreach ($months as $m) {
                if (($m >= $range[0]) && ($m <= $range[1])) {
                    $in++;
                }
            }

            if ($in > 0) {
                $tiles[(string) $p][0]++;

                if ($in >= 2) {
                    $tiles[(string) $p][1]++;
                }
            }
        }

        $first_month = $months[0];

        if (isset($cohorts[$first_month])) {
            $cohorts[$first_month][0]++;
            $seen = array();

            foreach ($months as $m) {
                $k = $m - $first_month;

                if (($k >= 1) && ($k <= 12) && !isset($seen[$k])) {
                    $seen[$k] = true;
                    $cohorts[$first_month][$k]++;
                }
            }
        }

        $age = pg_customer_value_cell_age(($now - $last) / 86400);
        $band = pg_customer_value_cell_band($orders);
        $cells[$age][$band][0]++;
        $cells[$age][$band][1] += $value;

        $top_all = _pg_customer_value_top_add($top_all, array($number, $value, $orders));
        $top_year = _pg_customer_value_top_add($top_year, array($number, $recent_value, $recent_orders));
    }

    $month_table = array();
    $orders_counted = 0;

    foreach ($month_rows as $m => $row) {
        $orders_counted += $row[0] + $row[2];
        $targets = array('all');

        foreach ($repeaters as $p => $range) {
            if (($m >= $range[0]) && ($m <= $range[1])) {
                $targets[] = (string) $p;
            }
        }

        foreach ($targets as $t) {
            $tiles[$t][2] += $row[0] + $row[2];
            $tiles[$t][3] += $row[1] + $row[3];
            $tiles[$t][4] += $row[4];
            $tiles[$t][5] += $row[5];
        }
    }

    for ($m = $this_month - PG_CUSTOMER_VALUE_MONTHS + 1; $m <= $this_month; $m++) {
        $row = isset($month_rows[$m]) ? $month_rows[$m] : array(0, 0, 0, 0, 0, 0);
        $month_table[pg_customer_value_month_label($m)] = array($row[0], $row[1], $row[2], $row[3]);
    }

    foreach ($tiles as $t => $row) {
        $gap = ($row[5] > 0) ? round($row[4] / $row[5] / 86400, 1) : 0.0;
        $tiles[$t] = array($row[0], $row[1], $row[2], $row[3], (float) $gap);
    }

    $cohort_table = array();

    foreach ($cohorts as $m => $row) {
        $cohort_table[pg_customer_value_month_label($m)] = $row;
    }

    $apart = $state['apart'];
    ksort($apart);

    return array(
        'v' => 1,
        'at' => $now,
        'unit' => strtoupper((string) $base),
        'orders' => $orders_counted,
        'customers' => $customers,
        'unplaced' => (int) $state['unplaced'],
        'tiles' => $tiles,
        'months' => $month_table,
        'cohorts' => $cohort_table,
        'cells' => $cells,
        'top' => array('all' => _pg_customer_value_top_sort($top_all), 'year' => _pg_customer_value_top_sort($top_year)),
        'apart' => $apart,
    );
}

/**
 * The summary as the settings text holds it. Pure.
 *
 * @param array $summary
 * @return string
 */
function pg_customer_value_summary_encode($summary)
{
    return (string) json_encode($summary, JSON_PRESERVE_ZERO_FRACTION);
}

/**
 * @param string $json
 * @return array|null
 */
function pg_customer_value_summary_decode($json)
{
    $summary = json_decode((string) $json, true);

    return (is_array($summary) && isset($summary['v'], $summary['at'])) ? $summary : null;
}

/**
 * The summary the last finished rebuild wrote, or null before the first.
 *
 * @return array|null
 */
function pg_customer_value_summary()
{
    return pg_customer_value_summary_decode(pg_config_text('customer_values'));
}

/**
 * The read of one page of orders after the place ($date, $id), in date
 * order on the order_date index, up to the pass's start; an order with no
 * date is left out, as the pass's total leaves it. A column the site
 * does not have yet reads as its default. refunded_amount is read with what
 * the return invoices credit (pg_customer_value_order_back_sql()). Pure when
 * $returned is given.
 *
 * @param int   $until
 * @param int   $date
 * @param int   $id
 * @param int   $limit
 * @param array $present  the optional columns the orders table has
 * @param bool|null $returned  as pg_customer_value_order_back_sql() takes it
 * @return array  array(sql, params)
 */
function pg_customer_value_page_query($until, $date, $id, $limit, $present, $returned = null)
{
    $optional = array('follows_kind' => "''", 'return_paid' => '0', 'type' => "'online'", 'cancelled_at' => 'NULL', 'charged_currency' => "''", 'charged_rate' => '0');
    $columns = array('id', 'order_date', 'order_number', 'billing_email_address', 'contact_id', 'total', 'currency_code', 'status');

    foreach ($optional as $column => $default) {
        $columns[] = in_array($column, $present, true) ? $column : $default . ' AS ' . $column;
    }

    $columns[] = pg_customer_value_order_back_sql('orders', in_array('refunded_amount', $present, true), $returned) . ' AS refunded_amount';

    $sql = 'SELECT ' . implode(', ', $columns) . ' FROM orders'
        . " WHERE (status IN ('complete', 'exported')) AND (order_date > 0) AND (order_date <= ?)"
        . ' AND (order_date >= ?) AND ((order_date > ?) OR (id > ?))'
        . ' ORDER BY order_date, id LIMIT ' . max(1, (int) $limit);

    return array($sql, array((int) $until, (int) $date, (int) $date, (int) $id));
}

/**
 * Where the walk's state lives between runs.
 *
 * @return string
 */
function pg_customer_value_state_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/customer_values.state';
}

/**
 * The pass record (config_text 'customer_values_pass'), read past the
 * request cache since it is compared and swapped: lease (until when a run
 * holds it), started, done, total.
 *
 * @return array  array(raw text, record)
 */
function pg_customer_value_pass_read()
{
    $raw = (string) db_value("SELECT value FROM config_text WHERE name = 'customer_values_pass'");
    $record = json_decode($raw, true);

    if (!is_array($record)) {
        $record = array();
    }

    return array($raw, array_merge(array('lease' => 0, 'started' => 0, 'done' => 0, 'total' => 0), $record));
}

/**
 * Whether a rebuild is due: one under way, or a summary missing or older
 * than PG_CUSTOMER_VALUE_INTERVAL, unless the last pass ended without
 * writing its summary less than that interval ago. Pure.
 *
 * @param array    $record
 * @param int|null $summary_at
 * @param int      $now
 * @return bool
 */
function pg_customer_value_due($record, $summary_at, $now)
{
    if ((int) $record['started'] > 0) {
        return true;
    }

    // The last pass could not write its summary: wait the interval from its
    // end, so a failing write does not run the whole rebuild every tick.
    if (isset($record['saved'], $record['ended']) && ((int) $record['saved'] === 0) && (((int) $now - (int) $record['ended']) < PG_CUSTOMER_VALUE_INTERVAL)) {
        return false;
    }

    return ($summary_at === null) || (((int) $now - (int) $summary_at) >= PG_CUSTOMER_VALUE_INTERVAL);
}

/**
 * The general job's rebuild: under one claim of the pass record, walk the
 * orders for at most $budget seconds from where the last run stopped; at
 * the end of the walk write the summary in one write. A run that loses the
 * claim, or finds another run's lease alive, does nothing.
 *
 * @param int      $budget  seconds
 * @param int|null $now
 * @return array|null  array('done' => bool, 'read' => orders read) or null when nothing ran
 */
function pg_customer_value_job_run($budget = PG_CUSTOMER_VALUE_TICK_SECONDS, $now = null)
{
    if (!defined('ECOMMERCE') || !ECOMMERCE || !pg_schema_has('config_text') || !pg_schema_has('orders')) {
        return null;
    }

    $now = ($now === null) ? time() : (int) $now;
    $budget = max(1, (int) $budget);
    $clock = microtime(true);

    list($raw, $record) = pg_customer_value_pass_read();

    if ((int) $record['lease'] > $now) {
        return null;
    }

    $summary = pg_customer_value_summary();

    // A summary written before it kept its top orders' ids is rebuilt at once.
    $at = (($summary === null) || !array_key_exists('top_orders', $summary)) ? null : (int) $summary['at'];

    if (!pg_customer_value_due($record, $at, $now)) {
        return null;
    }

    $state = null;
    $path = pg_customer_value_state_path();

    if (((int) $record['started'] > 0) && is_file($path)) {
        $state = pg_customer_value_state_decode((string) @file_get_contents($path));

        if (($state !== null) && ((int) $state['started'] !== (int) $record['started'])) {
            $state = null;
        }
    }

    if ($state === null) {
        $state = pg_customer_value_state_new($now);
        $state['total'] = (int) db_value("SELECT COUNT(*) FROM orders WHERE (status IN ('complete', 'exported')) AND (order_date > 0) AND (order_date <= " . (int) $now . ")");
    }

    $lease = array('lease' => $now + $budget + 60, 'started' => (int) $state['started'], 'done' => (int) $state['done'], 'total' => (int) $state['total']);

    if (!pg_config_text_claim('customer_values_pass', $raw, json_encode($lease))) {
        return null;
    }

    $present = array();

    foreach (array('follows_kind', 'return_paid', 'refunded_amount', 'type', 'cancelled_at', 'charged_currency', 'charged_rate') as $column) {
        if (pg_schema_has('orders', $column)) {
            $present[] = $column;
        }
    }

    $base = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : 'USD';
    $read = 0;
    $finished = false;

    while (true) {
        list($sql, $params) = pg_customer_value_page_query($state['started'], $state['date'], $state['id'], PG_CUSTOMER_VALUE_PAGE, $present);
        $result = db_q($sql, $params);

        if ($result === false) {
            break;
        }

        $rows = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }

        mysqli_free_result($result);
        pg_customer_value_add_rows($state, pg_contact_since_rows('orders', $rows), $base);
        $read += count($rows);

        if (count($rows) < PG_CUSTOMER_VALUE_PAGE) {
            $finished = true;
            break;
        }

        if ((microtime(true) - $clock) >= $budget) {
            break;
        }
    }

    $claimed = json_encode($lease);

    if ($finished) {
        $summary = pg_customer_value_finish($state, $base);
        $summary['top_orders'] = pg_customer_value_top_orders($summary);
        $saved = pg_config_text_save('customer_values', pg_customer_value_summary_encode($summary));
        @unlink($path);
        // A summary too large for its text keeps the last one; the pass
        // ends all the same and is tried again after the interval.
        pg_config_text_claim('customer_values_pass', $claimed, json_encode(array('lease' => 0, 'started' => 0, 'done' => (int) $state['done'], 'total' => (int) $state['total'], 'saved' => $saved ? 1 : 0, 'ended' => time())));

        return array('done' => true, 'read' => $read);
    }

    // Written whole, then moved, so a run killed while writing leaves the
    // last good state and its place behind.
    $temp = $path . '.' . (function_exists('getmypid') ? getmypid() : uniqid());

    if (@file_put_contents($temp, pg_customer_value_state_encode($state)) !== false) {
        @rename($temp, $path);
    }

    pg_config_text_claim('customer_values_pass', $claimed, json_encode(array('lease' => 0, 'started' => (int) $state['started'], 'done' => (int) $state['done'], 'total' => (int) $state['total'])));

    return array('done' => false, 'read' => $read);
}

/**
 * The periods the Customers report offers, as the summary keys its tiles:
 * the last whole months, or all time. Pure.
 *
 * @return array key => label
 */
function pg_customer_value_periods()
{
    return array(
        '1' => lang('Last month'),
        '3' => lang('3 months'),
        '6' => lang('6 months'),
        '12' => lang('12 months'),
        '24' => lang('24 months'),
        'all' => lang('All time'),
    );
}

/**
 * The period the screen shows: the one asked for when it is offered, else
 * the one kept, else twelve months. Pure.
 *
 * @param mixed $asked
 * @param mixed $kept
 * @return string
 */
function pg_customer_value_period_pick($asked, $kept)
{
    $periods = pg_customer_value_periods();

    foreach (array($asked, $kept) as $value) {
        if (is_string($value) && isset($periods[$value])) {
            return $value;
        }
    }

    return '12';
}

/**
 * Which group a cell of the groups table is: new, returning, loyal, at_risk
 * or lost, by its age row (pg_customer_value_cell_age()) and orders column
 * (pg_customer_value_cell_band()). Every cell has exactly one group. Pure.
 *
 * @param int $age
 * @param int $band
 * @return string
 */
function pg_customer_value_cell_group($age, $band)
{
    if ($age >= 4) {
        return 'lost';
    }

    if ($age === 3) {
        return 'at_risk';
    }

    if ($age === 2) {
        return array('at_risk', 'returning', 'loyal')[$band];
    }

    return array('new', 'returning', 'loyal')[$band];
}

/**
 * Each group's bounds as the screen states them beside its name. Pure.
 *
 * @return array key => text
 */
function pg_customer_value_group_bounds()
{
    return array(
        'new' => lang('one order, the last within 90 days'),
        'returning' => lang('two to three orders, the last within 180 days'),
        'loyal' => lang('four orders or more, the last within 180 days'),
        'at_risk' => lang('the last order 181 to 365 days ago, or one order 91 to 180 days ago'),
        'lost' => lang('the last order over 365 days ago'),
    );
}

/**
 * The groups' names as the screen writes them.
 *
 * @return array key => label
 */
function pg_customer_value_group_names()
{
    return array(
        'new' => lang('New customers'),
        'returning' => lang('Returning customers'),
        'loyal' => lang('Loyal customers'),
        'at_risk' => lang('At-risk customers'),
        'lost' => lang('Lost customers'),
    );
}

/**
 * A share as the screen writes it, one decimal; '' with nothing to share
 * out. Pure.
 *
 * @param int|float $part
 * @param int|float $whole
 * @return string
 */
function pg_customer_value_share($part, $whole)
{
    if ($whole <= 0) {
        return '';
    }

    return lang(array('string' => '{var:1}%', 'vars' => pg_format_number($part / $whole * 100, 1)));
}

/**
 * The report's tiles for one period: customers, repeat purchase rate,
 * orders per customer, value per customer, days between orders. Pure.
 *
 * @param array  $tile   a summary tile: customers, customers with two
 *                       orders or more, orders, value, days between orders
 * @param string $symbol the base currency's symbol
 * @return array pg_report_view_figure() arrays
 */
function pg_customer_value_figures($tile, $symbol)
{
    $customers = (int) $tile[0];
    $repeat = (int) $tile[1];
    $orders = (int) $tile[2];
    $value = (int) $tile[3];
    $days = (float) $tile[4];

    return array(
        pg_report_view_figure(lang('Customers'), pg_format_number($customers, 0), 'bi-people', 'blue'),
        pg_report_view_figure(lang('Repeat purchase rate'), ($customers > 0) ? pg_customer_value_share($repeat, $customers) : '–', 'bi-arrow-repeat', 'violet', lang(array('string' => '{var:1} with two orders or more', 'vars' => pg_format_number($repeat, 0)))),
        pg_report_view_figure(lang('Orders per customer'), ($customers > 0) ? pg_format_number($orders / $customers, 2) : '–', 'bi-bag', 'teal', lang(array('string' => '{var:1} order{suffix:1}', 'vars' => pg_format_number($orders, 0), 'suffix' => ($orders == 1) ? '' : 's'))),
        pg_report_view_figure(lang('Value per customer'), ($customers > 0) ? pg_report_view_money($value / $customers, $symbol) : '–', 'bi-cash-stack', 'amber', pg_report_view_money($value, $symbol)),
        pg_report_view_figure(lang('Days between orders'), ($days > 0) ? pg_format_number($days, 1) : '–', 'bi-calendar3', 'gray'),
    );
}

/**
 * The months of a period that the summary holds, oldest first: for N whole
 * months the N before the summary's month, for all time every month kept.
 * Pure.
 *
 * @param array  $summary
 * @param string $period
 * @return array 'YYYY-MM' => array(first orders, first value, returning orders, returning value)
 */
function pg_customer_value_period_months($summary, $period)
{
    $months = isset($summary['months']) ? (array) $summary['months'] : array();

    if ($period === 'all') {
        return $months;
    }

    // The month the summary was worked out in is the last key and is not a
    // whole month yet.
    $keys = array_keys($months);
    array_pop($keys);
    $keys = array_slice($keys, -max(1, (int) $period));

    return array_intersect_key($months, array_flip($keys));
}

/**
 * A 'YYYY-MM' month as the screen names it ('Kas 2026'). Pure.
 *
 * @param string $key
 * @return string
 */
function pg_customer_value_month_name($key)
{
    $time = mktime(12, 0, 0, (int) substr((string) $key, 5, 2), 1, (int) substr((string) $key, 0, 4));

    return lang(date('M', $time)) . ' ' . date('Y', $time);
}

/**
 * The chart of the months: value from first-time customers, with the value
 * from returning customers dashed beside it. Null for fewer than two months
 * or none with a sale. Pure.
 *
 * @param array  $months pg_customer_value_period_months()
 * @param string $symbol
 * @return array|null
 */
function pg_customer_value_month_chart($months, $symbol)
{
    if (count($months) < 2) {
        return null;
    }

    $first = lang('First-time customers');
    $returning = lang('Returning customers');
    $chart = array('kind' => 'line', 'label' => lang('Value by month'), 'series' => $first, 'compare_label' => $returning, 'values' => array(), 'compare' => array(), 'names' => array(), 'notes' => array(), 'compare_notes' => array(), 'tips' => array());
    $any = false;

    foreach ($months as $key => $row) {
        $name = pg_customer_value_month_name($key);
        $any = $any || ($row[1] > 0) || ($row[3] > 0);
        $chart['values'][] = round($row[1] / 100, 2);
        $chart['compare'][] = round($row[3] / 100, 2);
        $chart['names'][] = $name;
        $chart['notes'][] = pg_report_view_money($row[1], $symbol);
        $chart['compare_notes'][] = pg_report_view_money($row[3], $symbol);
        $chart['tips'][] = $name . ': ' . $first . ' ' . pg_report_view_money($row[1], $symbol) . ' · ' . $returning . ' ' . pg_report_view_money($row[3], $symbol);
    }

    return $any ? $chart : null;
}

/**
 * The cohort table's rows, newest cohort first: the month of the first
 * order, its customers and, for each of the twelve months after it, the
 * share that ordered again; null for a month that has not begun. Pure.
 *
 * @param array $summary
 * @param int   $count cohorts shown
 * @return array rows array('month' => 'YYYY-MM', 'size' => int, 'shares' => (string|null)[12])
 */
function pg_customer_value_cohort_rows($summary, $count = 12)
{
    $cohorts = isset($summary['cohorts']) ? (array) $summary['cohorts'] : array();
    $rows = array();
    $last = pg_customer_value_month((int) $summary['at']);

    foreach (array_slice($cohorts, -max(1, (int) $count), null, true) as $key => $row) {
        $month = ((int) substr($key, 0, 4) * 12) + (int) substr($key, 5, 2) - 1;
        $shares = array();

        for ($k = 1; $k <= 12; $k++) {
            $shares[] = (($month + $k) > $last) ? null : pg_customer_value_share((int) $row[$k], (int) $row[0]);
        }

        $rows[] = array('month' => (string) $key, 'size' => (int) $row[0], 'shares' => $shares);
    }

    return array_reverse($rows);
}

/**
 * The top customers' rows. A name and the order to open are given only to
 * a reader who may read contacts; others get the figures. Pure.
 *
 * @param array $top    summary rows array(last order number, value, orders)
 * @param array $orders order number => array('id' => int, 'name' => string),
 *                      read only for a reader who may see names
 * @param bool  $names  whether the reader may see names
 * @return array rows: rank, name, orders, value, order_id (0 when hidden)
 */
function pg_customer_value_top_rows($top, $orders, $names)
{
    $rows = array();

    foreach (array_values((array) $top) as $i => $row) {
        $number = (int) $row[0];
        $known = ($names && isset($orders[$number])) ? $orders[$number] : array('id' => 0, 'name' => '');

        $rows[] = array(
            'rank' => $i + 1,
            'name' => (string) $known['name'],
            'orders' => (int) $row[2],
            'value' => (int) $row[1],
            'order_id' => (int) $known['id'],
        );
    }

    return $rows;
}

/**
 * The orders the top customers are kept by, with the billing name each one
 * carries now: read when the screen is shown, so an erased person's name is
 * never kept. Call only for a reader who may read contacts.
 *
 * @param array $numbers order numbers
 * @return array order number => array('id' => int, 'name' => string)
 */
function pg_customer_value_order_names($numbers)
{
    return pg_customer_value_order_names_from_rows((array) _pg_customer_value_order_rows(pg_customer_value_order_names_query($numbers)));
}

/**
 * @param array $query array(sql, params); sql '' reads nothing
 * @return array|null the rows; null when they could not be read
 */
function _pg_customer_value_order_rows($query)
{
    list($sql, $params) = $query;

    if ($sql === '') {
        return array();
    }

    $result = db_q($sql, $params);

    if ($result === false) {
        return null;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    mysqli_free_result($result);

    return $rows;
}

/**
 * The order numbers a summary keeps its top customers by.
 *
 * @param array $summary
 * @return int[]
 */
function pg_customer_value_top_numbers($summary)
{
    return array_map('intval', array_merge(
        array_column((array) $summary['top']['all'], 0),
        array_column((array) $summary['top']['year'], 0)
    ));
}

/**
 * The order each of the summary's top numbers stands for, looked up once at
 * the end of the rebuild: orders.order_number has no index, so a number is
 * found by reading every order of the shop. A number more than one order
 * carries is left out, as pg_customer_value_order_names_from_rows() does.
 *
 * @param array $summary
 * @return array|null order number => order id; null when it could not be read
 */
function pg_customer_value_top_orders($summary)
{
    $rows = _pg_customer_value_order_rows(pg_customer_value_order_names_query(pg_customer_value_top_numbers($summary)));

    return ($rows === null) ? null : array_map(function ($order) {
        return $order['id'];
    }, pg_customer_value_order_names_from_rows($rows));
}

/**
 * The names of a summary's top customers (pg_customer_value_order_names()),
 * their orders read by id. A summary written before it kept the ids is read
 * by the numbers until the next rebuild.
 *
 * @param array $summary
 * @return array order number => array('id' => int, 'name' => string)
 */
function pg_customer_value_top_names($summary)
{
    $numbers = pg_customer_value_top_numbers($summary);

    if (!isset($summary['top_orders'])) {
        return pg_customer_value_order_names($numbers);
    }

    $rows = (array) _pg_customer_value_order_rows(pg_customer_value_order_names_query($summary['top_orders'], 'id'));

    return array_intersect_key(pg_customer_value_order_names_from_rows($rows), array_flip($numbers));
}

/**
 * The read of pg_customer_value_order_names(): the counted orders that carry
 * one of $numbers. Only a complete or exported order can be the one the
 * summary kept. Pure.
 *
 * @param array  $numbers
 * @param string $column  'order_number', or 'id' when $numbers are order ids
 * @return array array(sql, params); sql '' when no number is given
 */
function pg_customer_value_order_names_query($numbers, $column = 'order_number')
{
    $numbers = array_values(array_unique(array_filter(array_map('intval', (array) $numbers))));

    if (empty($numbers)) {
        return array('', array());
    }

    return array(
        'SELECT id, order_number, billing_first_name, billing_last_name, billing_company, billing_country FROM orders'
            . " WHERE (status IN ('complete', 'exported')) AND (" . (($column === 'id') ? 'id' : 'order_number') . ' IN (' . implode(', ', array_fill(0, count($numbers), '?')) . '))',
        $numbers,
    );
}

/**
 * The names by order number from the rows read. orders.order_number has no
 * unique index, so a number carried by more than one order gives no name:
 * the summary cannot say which buyer it kept, and another buyer's name must
 * not be shown in their place. Pure.
 *
 * @param array $rows id, order_number, billing_first_name, billing_last_name, billing_company, billing_country
 * @return array order number => array('id' => int, 'name' => string)
 */
function pg_customer_value_order_names_from_rows($rows)
{
    $names = array();
    $shared = array();

    foreach ((array) $rows as $row) {
        $number = (int) $row['order_number'];

        if (isset($names[$number]) || isset($shared[$number])) {
            $shared[$number] = true;
            unset($names[$number]);
            continue;
        }

        $name = pg_person_name($row['billing_first_name'], $row['billing_last_name'], $row['billing_country'] ?? '');
        $names[$number] = array('id' => (int) $row['id'], 'name' => ($name !== '') ? $name : trim((string) $row['billing_company']));
    }

    return $names;
}

/**
 * Whether the orders behind a summary are too few to say anything: fewer
 * than twenty customers. Pure.
 *
 * @param array $summary
 * @return bool
 */
function pg_customer_value_too_little($summary)
{
    return (int) ($summary['customers'] ?? 0) < 20;
}

/**
 * The age rows of the groups table as the screen names them, youngest
 * first (pg_customer_value_cell_age()).
 *
 * @return string[]
 */
function pg_customer_value_age_labels()
{
    return array(lang('Within 30 days'), lang('31 to 90 days'), lang('91 to 180 days'), lang('181 to 365 days'), lang('More than 365 days'));
}

/**
 * The orders columns of the groups table as the screen names them
 * (pg_customer_value_cell_band()).
 *
 * @return string[]
 */
function pg_customer_value_band_labels()
{
    return array(lang('1 order'), lang('2 to 3 orders'), lang('4 or more orders'));
}

/**
 * The rules of a contact group filled by rules that stands for a cell of the
 * groups table: the last order within the row's upper bound and not within
 * its lower one, and the number of orders of the column. Only conditions the
 * rule editor already knows (core/audiences-rules.md); null for a cell that
 * does not exist. Pure.
 *
 * @param int $age  0 to 4
 * @param int $band 0 to 2
 * @return array|null array('match' => 'all', 'conditions' => [...])
 */
function pg_customer_value_cell_rules($age, $band)
{
    $ages = pg_customer_value_ages();
    $age = (int) $age;
    $band = (int) $band;

    if (($age < 0) || ($age > count($ages)) || ($band < 0) || ($band > 2)) {
        return null;
    }

    $conditions = array();

    if ($age < count($ages)) {
        $conditions[] = array('key' => 'last_order', 'op' => 'within', 'value' => $ages[$age]);
    }

    if ($age > 0) {
        $conditions[] = array('key' => 'last_order', 'op' => 'not_within', 'value' => $ages[$age - 1]);
    }

    if ($band === 0) {
        $conditions[] = array('key' => 'order_count', 'op' => 'eq', 'value' => 1);
    } else {
        $conditions[] = array('key' => 'order_count', 'op' => 'gte', 'value' => ($band === 1) ? 2 : 4);

        if ($band === 1) {
            $conditions[] = array('key' => 'order_count', 'op' => 'lte', 'value' => 3);
        }
    }

    return array('match' => 'all', 'conditions' => $conditions);
}

/**
 * The cell a "Make a contact group" button posts ('age-band'), or null for
 * anything else. Pure.
 *
 * @param mixed $value
 * @return array|null array(age, band)
 */
function pg_customer_value_cell_from($value)
{
    if (!is_string($value) || !preg_match('/^([0-4])-([0-2])$/', $value, $match)) {
        return null;
    }

    return array((int) $match[1], (int) $match[2]);
}

/**
 * The name a group made from a cell starts with: the cell's group, its
 * orders column and its age row. Pure.
 *
 * @param int $age
 * @param int $band
 * @return string
 */
function pg_customer_value_cell_group_name($age, $band)
{
    $names = pg_customer_value_group_names();
    $ages = pg_customer_value_age_labels();
    $bands = pg_customer_value_band_labels();

    return $names[pg_customer_value_cell_group($age, $band)] . ' · ' . $bands[$band] . ' · ' . $ages[$age];
}

/**
 * The first of $name, "$name (2)", "$name (3)"… that is not in $taken, cut
 * to the group name's 100 characters. Pure.
 *
 * @param string   $name
 * @param string[] $taken
 * @return string
 */
function pg_customer_value_free_name($name, $taken)
{
    $taken = array_flip(array_map('mb_strtolower', (array) $taken));

    for ($i = 1; ; $i++) {
        $suffix = ($i === 1) ? '' : ' (' . $i . ')';
        $candidate = mb_substr($name, 0, 100 - mb_strlen($suffix)) . $suffix;

        if (!isset($taken[mb_strtolower($candidate)])) {
            return $candidate;
        }
    }
}

/**
 * Whether $user may make a contact group from a cell: whoever may open the
 * contact group screens and edit rules (the manager role up), once the
 * upgrade has added the rule columns.
 *
 * @param array $user
 * @return bool
 */
function pg_customer_value_may_make_groups($user)
{
    return pg_audience_ready() && ((int) $user['role'] < 3) && (bool) validate_contacts_access($user, true);
}

/**
 * Makes a contact group filled by rules for a cell of the groups table, as
 * the group editor would save it, and answers its id (0 on a failed
 * query). The general job fills it; it counts as its rules do.
 *
 * @param array $user
 * @param int   $age
 * @param int   $band
 * @return int
 */
function pg_customer_value_group_create($user, $age, $band)
{
    $rules = pg_customer_value_cell_rules($age, $band);

    if ($rules === null) {
        return 0;
    }

    $base = pg_customer_value_cell_group_name($age, $band);
    $taken = array();
    $result = db_q('SELECT name FROM contact_groups WHERE name LIKE ?', array(pg_list_like_pattern(mb_substr($base, 0, 90))));

    if ($result !== false) {
        while ($row = mysqli_fetch_row($result)) {
            $taken[] = (string) $row[0];
        }

        mysqli_free_result($result);
    }

    $name = pg_customer_value_free_name($base, $taken);
    $stored = json_encode(pg_audience_rules_clean($rules), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $done = db_q(
        "INSERT INTO contact_groups (name, description, email_subscription, email_subscription_type, kind, rules, computed_at,
            created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
        VALUES (?, ?, 0, 'open', 'dynamic', ?, 0, ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())",
        array($name, lang('Made from the Customers Report.'), $stored, (int) $user['id'], (int) $user['id']));

    if ($done === false) {
        return 0;
    }

    $id = (int) mysqli_insert_id(db::$con);

    log_activity(lang(array('string' => 'contact group (name: {var:1}) was created', 'vars' => $name)), $_SESSION['sessionusername'] ?? '');

    return $id;
}

/**
 * The CSV of the top customers: a header, then each list's rows with the
 * name read from the last order, its number, orders and value in the base
 * currency. Only for a reader who may read contacts. Pure.
 *
 * @param array $summary
 * @param array $names   pg_customer_value_order_names()
 * @return string[] lines without their line ends
 */
function pg_customer_value_top_csv($summary, $names)
{
    $lines = array('list,rank,customer,last_order_number,orders,value,currency');
    $unit = (string) ($summary['unit'] ?? '');

    foreach (array('all', 'year') as $list) {
        foreach (array_values((array) ($summary['top'][$list] ?? array())) as $i => $row) {
            $number = (int) $row[0];
            $name = isset($names[$number]) ? (string) $names[$number]['name'] : '';

            $lines[] = $list . ',' . ($i + 1) . ',"' . csv_cell($name) . '",' . $number . ',' . (int) $row[2] . ',' . number_format((int) $row[1] / 100, 2, '.', '') . ',' . $unit;
        }
    }

    return $lines;
}
