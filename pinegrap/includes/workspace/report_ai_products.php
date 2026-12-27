<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the products sold in a period, by units or by revenue, for
 * read_report (report_ai.php). It counts what the dashboard's best sellers
 * count (pg_dashboard_best_sellers_sql()): the lines of the orders completed
 * or exported, by order date, less what exchanges took back, gift cards and
 * goods sent again left out. The database ranks every product and hands back
 * the first ones.
 *
 * No cost and no profit is read: the report opens with the right to the
 * orders alone, without the accounting.
 *
 * Loaded where the report is read (ws_report_ai_read()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The lines a period's sold products are counted from: FROM and WHERE, with
 * oi, o and p. Pure.
 *
 * @param int    $from  first second
 * @param int    $to    last second
 * @param int[]  $cards the gift card products
 * @param string $own   pg_order_gave_sql('o')
 * @return string
 */
function ws_report_ai_products_lines_sql($from, $to, $cards, $own)
{
    return "FROM orders o
        JOIN order_items oi ON oi.order_id = o.id
        JOIN products p ON p.id = oi.product_id
        WHERE o.status IN ('complete', 'exported')" . $own . "
        AND o.order_date BETWEEN " . (int) $from . ' AND ' . (int) $to
        . ($cards ? ' AND p.id NOT IN (' . implode(',', array_map('intval', $cards)) . ')' : '');
}

/**
 * The first products of a period, ranked over all of them. The names are
 * read for those alone. Pure.
 *
 * @param string $lines     ws_report_ai_products_lines_sql()
 * @param string $line_base SQL of one line's amount in base minor units
 * @param string $sort      units or revenue
 * @param int    $limit
 * @return string
 */
function ws_report_ai_products_sql($lines, $line_base, $sort, $limit)
{
    $rank = ($sort === 'revenue') ? 'revenue DESC, units DESC, id ASC' : 'units DESC, revenue DESC, id ASC';

    return "SELECT ranked.id, COALESCE(NULLIF(named.short_description, ''), named.name) AS name, ranked.units, ranked.revenue
        FROM (
            SELECT p.id AS id, SUM(oi.quantity) AS units, COALESCE(SUM(" . $line_base . "), 0) AS revenue
            " . $lines . "
            GROUP BY p.id
            ORDER BY " . $rank . "
            LIMIT " . max(1, (int) $limit) . "
        ) AS ranked
        JOIN products AS named ON named.id = ranked.id
        ORDER BY " . $rank;
}

/**
 * The ranked rows with what exchanges took back off them, ranked again. The
 * rows are read with as many places more as products came back, so the ones
 * that move up are among them; a product all of whose units came back is no
 * seller. Pure.
 *
 * @param array  $rows ws_report_ai_products_sql() rows
 * @param int[]  $units  product id => units taken back
 * @param int[]  $amounts product id => their amount, base minor units
 * @param string $sort units or revenue
 * @return array
 */
function ws_report_ai_products_less_back($rows, $units, $amounts, $sort)
{
    if (!$units) {
        return $rows;
    }

    foreach ($rows as $key => $row) {
        $id = (int) $row['id'];
        $rows[$key]['units'] = $row['units'] - ($units[$id] ?? 0);
        $rows[$key]['revenue'] = $row['revenue'] - ($amounts[$id] ?? 0);

        if ($rows[$key]['units'] <= 0) {
            unset($rows[$key]);
        }
    }

    $then = ($sort === 'revenue') ? 'units' : 'revenue';

    usort($rows, function ($a, $b) use ($sort, $then) {
        return ($b[$sort] <=> $a[$sort]) ?: (($b[$then] <=> $a[$then]) ?: ((int) $a['id'] - (int) $b['id']));
    });

    return $rows;
}

/**
 * The report as the tool answers it. The row read beyond the limit is not
 * told: it says whether products left out are level with the last one. Pure.
 *
 * @param array  $rows   ws_report_ai_products_sql() rows, one more than $limit
 * @param array  $totals products, units, revenue of the whole period
 * @param string $sort   units or revenue
 * @param int    $limit
 * @return array
 */
function ws_report_ai_products_present($rows, $totals, $sort, $limit)
{
    $rows = array_values((array) $rows);
    $products = array();

    foreach (array_slice($rows, 0, $limit) as $row) {
        $products[] = array(
            'product_id' => (int) $row['id'],
            'name'       => (string) $row['name'],
            'units'      => (int) $row['units'],
            'revenue'    => (int) round((float) $row['revenue']),
        );
    }

    return array(
        'products_count'      => (int) ($totals['products'] ?? 0),
        'units'               => (int) ($totals['units'] ?? 0),
        'revenue'             => (int) round((float) ($totals['revenue'] ?? 0)),
        'products'            => $products,
        'tied_after_the_list' => isset($rows[$limit]) && ((int) round((float) $rows[$limit][$sort]) === $products[$limit - 1][$sort]),
    );
}

/**
 * The products sold in a period. Whether the asker may read it is asked
 * before (ws_report_ai_read()).
 *
 * @param array $query from, to (Y-m-d), limit, sort
 * @return array status, body
 */
function ws_report_ai_products($query)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_sales.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_exchange_lines.php');

    $from = (int) strtotime($query['from'] . ' 00:00:00');
    $to = (int) strtotime($query['to'] . ' 23:59:59');
    $sort = (($query['sort'] ?? '') === 'revenue') ? 'revenue' : 'units';
    $limit = (int) $query['limit'];
    $cards = pg_gift_card_sale_products();
    $lines = ws_report_ai_products_lines_sql($from, $to, $cards, pg_order_gave_sql('o'));
    $line_base = pg_order_base_sql(pg_order_line_charged_sql(pg_line_amount_without_tax_sql('(oi.price * oi.quantity)', 'oi.tax_total', 'o'), $from, 'oi', 'o'), 'o');

    $back = array_filter(pg_order_exchange_lines('orders.order_date BETWEEN ' . $from . ' AND ' . $to), function ($line) use ($cards) {
        return !in_array($line['product_id'], array_map('intval', $cards), true);
    });
    $units = pg_order_exchange_lines_sum($back, 'product_id', 'units');
    $amounts = pg_order_exchange_lines_sum($back, 'product_id', 'line');

    $rows = db_items(ws_report_ai_products_sql($lines, $line_base, $sort, $limit + 1 + count($units)));
    $totals = db_item('SELECT COUNT(DISTINCT p.id) AS products, COALESCE(SUM(oi.quantity), 0) AS units, COALESCE(SUM(' . $line_base . '), 0) AS revenue ' . $lines);

    // A failed read is told as one, never as a period without a sale.
    if (!is_array($totals) || !isset($totals['products']) || (!$rows && ((int) $totals['products'] > 0))) {
        return array('status' => 500, 'body' => array('error' => array('message' => 'The report could not be read.')));
    }

    if ($units) {
        $sold = db_items('SELECT p.id AS id, SUM(oi.quantity) AS units ' . $lines . ' AND p.id IN (' . implode(',', array_keys($units)) . ') GROUP BY p.id');

        foreach ((array) $sold as $row) {
            $totals['products'] -= ($row['units'] <= $units[(int) $row['id']]) ? 1 : 0;
        }

        $totals['units'] -= array_sum($units);
        $totals['revenue'] -= array_sum($amounts);
        $rows = ws_report_ai_products_less_back($rows, $units, $amounts, $sort);
    }

    return array('status' => 200, 'body' => ws_report_ai_products_present($rows, $totals, $sort, $limit));
}
