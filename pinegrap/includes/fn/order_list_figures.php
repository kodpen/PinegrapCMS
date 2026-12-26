<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The figures of the Orders list (view_orders.php): its orders, their total,
 * the daily bars, what was refunded, what the Type and Status filters hide
 * and the count of each quick filter. One query reads the period's orders
 * once and answers all of them.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The orders of the list's dates, search and profit filter, counted in cells:
 * one row for each day (or month) and each answer to "does the Status filter
 * keep it", "does the Type filter keep it", "which quick filters is it in".
 * pg_order_list_figures() adds the cells up into the figures.
 *
 * The orders are read without DISTINCT, which kept a copy of every row; only
 * a join of the advanced filters can repeat one, and then their ids are
 * gathered first. The LIMIT keeps the inner query from being folded into the
 * outer one, where the walk over an order's lines would run once for each
 * column that names it.
 *
 * @param array  $filter        pg_order_page_list_filter()
 * @param string $quick         the quick filter in use, '' for All
 * @param string $bucket        SQL of the day or month of orders.order_date
 * @param bool   $previous      the period before: only the orders Status and
 *                              Type keep, and only what $quick asks of them
 * @param bool|null $refunds_known as for pg_order_list_quick_sql()
 * @return string
 */
function pg_order_list_figures_sql(array $filter, $quick, $bucket, $previous = false, $refunds_known = null)
{
    $quick = (string) $quick;
    $status = pg_order_list_condition_sql($filter['status']);
    $type = pg_order_list_condition_sql($filter['type_only']);
    // What stands between Type and the quick filter: the profit filter.
    $where = $filter['where'] . ' ' . substr($filter['type_without_quick'], strlen($filter['type_only']));

    if ($previous) {
        // The condition starts with the period; only that part is swapped.
        $where = $filter['where_previous_period'] . substr($where, strlen($filter['where_period']))
            . ' ' . $filter['status'] . ' ' . $filter['type_only'];
        $status = $type = '1 = 1';
    }

    $condition = function ($code) use ($filter, $refunds_known) {
        return pg_order_list_quick_sql($code, $filter['today'], $filter['paid_known'], $filter['status_ready'], null, null, null, $refunds_known);
    };

    // A quick filter's question is put to the orders the list shows, and to
    // the hidden ones too while that filter is on. Each is a walk over the
    // order's lines: an order nobody counts is not asked.
    $asked = function (array $codes, $sql) use ($quick, $previous, $status, $type) {
        if (in_array($quick, $codes, true)) {
            return $sql;
        }

        return $previous ? '0' : "CASE WHEN " . $status . " AND " . $type . " THEN " . $sql . " ELSE 0 END";
    };
    $one = function ($sql) {
        return "(CASE WHEN " . $sql . " THEN 1 ELSE 0 END)";
    };

    $refunded = pg_customer_value_order_refunded_sql('orders', pg_schema_has('orders', 'refunded_amount'));
    $foreign = pg_order_charged_ready()
        ? $one("UPPER(TRIM(orders.charged_currency)) NOT IN ('', '" . escape(pg_order_currency_code(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '')) . "')")
        : '0';
    $joins = trim(implode(' ', array_filter($filter['joins'])));
    $from = 'orders';

    // One user and one contact stand behind an order: they add nothing here
    // unless the condition names them.
    if (preg_match('/\buser\./', $joins . ' ' . $where)) {
        $from .= ' LEFT JOIN user ON orders.user_id = user.user_id';
    }

    if (preg_match('/\bcontacts\./', $joins . ' ' . $where)) {
        $from .= ' LEFT JOIN contacts ON orders.contact_id = contacts.id';
    }

    $orders = ($joins === '')
        ? $from . ' ' . $where
        : '(SELECT DISTINCT orders.id FROM ' . $from . ' ' . $joins . ' ' . $where . ') AS found JOIN orders ON orders.id = found.id';

    // An order still to send is To ship only once it is paid and its goods
    // are out: a question for the few orders at that stage.
    return "SELECT quick.bucket, quick.in_status, quick.in_type, quick.awaiting, quick.proof,
            CASE WHEN quick.state = 3 AND EXISTS (SELECT 1 FROM orders WHERE orders.id = quick.id AND " . $condition('to_ship') . ") THEN 4 ELSE quick.state END AS stage,
            COUNT(*) AS n, SUM(quick.total) AS total, SUM(quick.refunded) AS refunded, SUM(quick.other_currency) AS other_currency
        FROM (SELECT orders.id, " . $bucket . " AS bucket,
                " . $one($status) . " AS in_status,
                " . $one($type) . " AS in_type,
                " . pg_order_base_sql('orders.total') . " AS total,
                " . pg_order_base_sql($refunded) . " AS refunded,
                " . $foreign . " AS other_currency,
                " . $asked(array('awaiting_payment'), $one($condition('awaiting_payment'))) . " AS awaiting,
                " . $asked(array('proof'), $one($condition('proof'))) . " AS proof,
                COALESCE(" . $asked(array('to_ship', 'shipped', 'delivered'), $condition('state')) . ", 0) AS state
            FROM " . $orders . "
            LIMIT 9223372036854775807) AS quick
        GROUP BY quick.bucket, quick.in_status, quick.in_type, quick.awaiting, quick.proof, stage";
}

/**
 * The cells of pg_order_list_figures_sql() added up. Pure.
 *
 * @param array  $cells
 * @param string $quick the quick filter in use, '' for All
 * @return array n, total, refunded, other_currency: the orders of the list,
 *               their total and refunds in base minor units and how many are
 *               in another currency; without_type, without_status,
 *               without_both: the same orders with a filter off; quick: n_all
 *               and n_<code>, over the list without its quick filter;
 *               buckets: day or month => array(n, total)
 */
function pg_order_list_figures(array $cells, $quick)
{
    $stages = array('to_ship' => 4, 'shipped' => 2, 'delivered' => 1);
    $figures = array_fill_keys(array('n', 'total', 'refunded', 'other_currency', 'without_type', 'without_status', 'without_both'), 0)
        + array('quick' => array('n_all' => 0), 'buckets' => array());

    foreach ($cells as $cell) {
        $n = (int) $cell['n'];
        $in = array('awaiting_payment' => (int) $cell['awaiting'] === 1, 'proof' => (int) $cell['proof'] === 1);

        foreach ($stages as $code => $stage) {
            $in[$code] = ((int) $cell['stage'] === $stage);
        }

        $in_status = ((int) $cell['in_status'] === 1);
        $in_type = ((int) $cell['in_type'] === 1);

        if ($in_status && $in_type) {
            $figures['quick']['n_all'] += $n;
        }

        foreach ($in as $code => $yes) {
            $figures['quick']['n_' . $code] = ($figures['quick']['n_' . $code] ?? 0) + (($yes && $in_status && $in_type) ? $n : 0);
        }

        if (($quick !== '') && empty($in[$quick])) {
            continue;
        }

        $figures['without_both'] += $n;
        $figures['without_type'] += $in_status ? $n : 0;
        $figures['without_status'] += $in_type ? $n : 0;

        if (!$in_status || !$in_type) {
            continue;
        }

        $figures['n'] += $n;

        foreach (array('total', 'refunded', 'other_currency') as $sum) {
            $figures[$sum] += (int) $cell[$sum];
        }

        $bucket = (string) $cell['bucket'];
        $figures['buckets'] += array($bucket => array('n' => 0, 'total' => 0));
        $figures['buckets'][$bucket]['n'] += $n;
        $figures['buckets'][$bucket]['total'] += (int) $cell['total'];
    }

    return $figures;
}

/**
 * The figures of the list's period, or of the one before, read once.
 *
 * @param array  $filter   pg_order_page_list_filter()
 * @param string $quick    the quick filter in use, '' for All
 * @param string $bucket   as for pg_order_list_figures_sql()
 * @param bool   $previous as for pg_order_list_figures_sql()
 * @return array pg_order_list_figures()
 */
function pg_order_list_figures_read(array $filter, $quick, $bucket, $previous = false)
{
    return pg_order_list_figures((array) db_items(pg_order_list_figures_sql($filter, $quick, $bucket, $previous)), (string) $quick);
}

/**
 * The first batch of the list whose count is already known:
 * pg_list_table_page() without its count.
 *
 * @param array $source  pg_order_page_list_source()
 * @param int   $total   the orders of the list
 * @param int   $counted when they were counted (Unix time)
 * @return array|false as pg_list_table_page() answers
 */
function pg_order_list_first_page(array $source, $total, $counted)
{
    $batch = pg_list_table_batch();

    $result = db_q(
        'SELECT ' . pg_list_table_select_sql($source)
        . ' FROM ' . $source['from']
        . ' WHERE (' . $source['where'] . ')'
        . ($source['group'] ? ' GROUP BY ' . $source['id'] : '')
        . ' ORDER BY ' . pg_list_table_order_sql($source)
        . ' LIMIT ' . ($batch + 1),
        array_merge($source['from_params'], $source['params']));

    if (!$result) {
        return false;
    }

    $page = pg_list_table_page_answer($source, $result, $batch, (int) $total, false);

    return ($page === false) ? false : $page + array('counted' => (int) $counted, 'newest' => null);
}
