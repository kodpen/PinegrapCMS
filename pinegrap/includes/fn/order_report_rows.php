<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The orders listed under the groups of the Order Report
 * (view_order_report.php), read a part at a time. The groups, their sums and
 * the grand total are worked out over every order of the period before any
 * row is drawn; what is listed here adds nothing to them.
 *
 * The screen prints the first orders of the report where they stand. A group
 * whose orders go on, or that stands after them, carries a button with the
 * ids of its other orders, in the report's order, and the panel action
 * order_report_orders answers their rows. So the orders shown are the ones
 * the sums counted, and no later part runs the report again.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_sales.php');

/**
 * The orders listed at first, and the most one request adds.
 *
 * @return int
 */
function pg_order_report_batch()
{
    return 100;
}

/**
 * The columns of an order the report's figures are made of
 * (pg_order_report_order()).
 *
 * @return string SQL
 */
function pg_order_report_columns_sql()
{
    return "orders.id,
            orders.order_number,
            orders.order_date,
            orders.subtotal,
            orders.discount,
            orders.tax,
            orders.shipping,
            orders.gift_card_discount,
            orders.surcharge,
            orders.installment_charges,
            orders.total,
            " . (pg_order_charged_ready() ? 'orders.charged_currency, orders.charged_rate,' : '') . "
            " . (pg_schema_has('orders', 'return_paid') ? 'orders.return_paid, orders.follows_kind,' : '') . "
            " . (pg_schema_has('orders', 'prices_include_tax') ? 'orders.prices_include_tax,' : '') . "
            orders.status";
}

/**
 * The figures of the picked carts. A cart's subtotal and tax come from its
 * active lines (a line saved for later counts in no total), as the orders
 * list shows its cart total: the orders.* figures are written only when the
 * order is placed. Its shipping is its recipients' shipping_cost, which holds
 * the base rates and the shipping offer that the lines' per-unit shipping
 * leaves out; a recipient with no active line is not counted. The report's
 * own filters only pick the carts: a picked cart is summed from all its
 * active lines, so a product name filter does not drop its other lines and a
 * cart with several recipients does not count a line once per recipient.
 *
 * @param string $picked a SELECT of the picked carts' ids
 * @return array pg_order_report_carts()
 */
function pg_order_report_read_carts($picked)
{
    $lines = db_items(
        "SELECT
            cart_items.order_id AS id,
            SUM(cart_items.price * CAST(cart_items.quantity AS signed)) as subtotal,
            SUM(cart_items.tax_total) as tax
        FROM order_items AS cart_items
        WHERE cart_items.order_id IN ($picked)" . pg_order_item_active_sql('cart_items') . "
        GROUP BY cart_items.order_id");

    $recipients = db_items(
        "SELECT
            cart_recipients.order_id AS id,
            SUM(cart_recipients.shipping_cost) as shipping
        FROM ship_tos AS cart_recipients
        WHERE
            cart_recipients.order_id IN ($picked)
            AND EXISTS (
                SELECT 1
                FROM order_items AS cart_items
                WHERE cart_items.ship_to_id = cart_recipients.id" . pg_order_item_active_sql('cart_items') . ")
        GROUP BY cart_recipients.order_id");

    return pg_order_report_carts($lines, $recipients);
}

/**
 * Orders by their ids, with the figures the sums counted them with.
 *
 * @param array $ids
 * @return array id => pg_order_report_order(), without an order deleted since
 */
function pg_order_report_read_orders(array $ids)
{
    $ids = array_unique(array_filter(array_map('intval', $ids)));

    if (!$ids) {
        return array();
    }

    $in = implode(',', $ids);
    $rows = db_items("SELECT " . pg_order_report_columns_sql() . " FROM orders WHERE orders.id IN ($in)");
    $carts = in_array('incomplete', array_column($rows, 'status'), true)
        ? pg_order_report_read_carts("SELECT orders.id FROM orders WHERE orders.id IN ($in) AND orders.status = 'incomplete'")
        : array();
    $sales = pg_gift_card_sales("SELECT orders.id FROM orders WHERE orders.id IN ($in)");
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_exchange_lines.php');
    $taken_back = pg_order_exchange_lines_sum(pg_order_exchange_lines("orders.id IN ($in)"), 'order_id', 'net');
    $orders = array();

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $orders[$id] = pg_order_report_order($row, $carts[$id] ?? null, $sales[$id]['sold'] ?? 0, $taken_back[$id] ?? 0);
    }

    return $orders;
}

/**
 * The groups of every level in the order chosen for it: the largest first, or
 * as they are for a level kept in its own order. Pure.
 *
 * @param array $groups pg_order_report_file()'s groups
 * @param array $keys   pg_order_report_sort_key() of each level, level 1 first
 * @return array
 */
function pg_order_report_sort_groups(array $groups, array $keys)
{
    $key = (string) array_shift($keys);

    if (($key !== '') && $groups) {
        $figures = array_column($groups, $key);
        array_multisort($figures, SORT_DESC, $groups);
    }

    if ($keys) {
        foreach ($groups as $place => $group) {
            if (isset($group['results'])) {
                $groups[$place]['results'] = pg_order_report_sort_groups($group['results'], $keys);
            }
        }
    }

    return $groups;
}

/**
 * The groups of the marked levels by their names, A to Z: a level whose names
 * are made after the query, which cannot order by them. Pure.
 *
 * @param array $groups pg_order_report_file()'s groups
 * @param array $marked whether each level is one of those, level 1 first
 * @return array
 */
function pg_order_report_sort_names(array $groups, array $marked)
{
    if (array_shift($marked) && $groups) {
        $names = array_map('strval', array_column($groups, 'name'));
        array_multisort($names, SORT_ASC, SORT_STRING, $groups);
    }

    if (in_array(true, $marked, true)) {
        foreach ($groups as $place => $group) {
            $groups[$place]['results'] = pg_order_report_sort_names($group['results'] ?? array(), $marked);
        }
    }

    return $groups;
}

/**
 * The orders filed under the groups' last level, group after group. An order
 * of two offers stands under both. Pure.
 *
 * @param array $groups pg_order_report_sort_groups()
 * @return array what pg_order_report_file() kept of each order
 */
function pg_order_report_listed(array $groups)
{
    $lists = array();

    foreach ($groups as $group) {
        $lists[] = $group['orders'] ?? pg_order_report_listed($group['results'] ?? array());
    }

    return $lists ? call_user_func_array('array_merge', $lists) : array();
}

/**
 * Order ids as a button carries them: each as its distance from the one
 * before, in base 36, about a third of the ids' own length. Read back by
 * unpackIds() in assets/js/pg_report_view.js. Pure.
 *
 * @param array $ids
 * @return string '' for none
 */
function pg_order_report_pack_ids(array $ids)
{
    $before = 0;
    $packed = array();

    foreach ($ids as $id) {
        $step = (int) $id - $before;
        $packed[] = (($step < 0) ? '-' : '') . base_convert((string) abs($step), 10, 36);
        $before = (int) $id;
    }

    return implode(' ', $packed);
}

/**
 * What the rows of a report are drawn with, read from a request: the levels
 * in play (0 to 3), the group's total, the optional columns the table shows
 * and the saved report's id. The values only shape the row; the figures are
 * read from the orders. Pure.
 *
 * @param mixed $request 'levels', 'whole', 'charge', 'sale', 'report'
 * @return array 'levels', 'whole', 'charge', 'sale' (columns), 'report'
 */
function pg_order_report_rows_view($request)
{
    $request = is_array($request) ? $request : array();
    $number = function ($name) use ($request) {
        return is_scalar($request[$name] ?? null) ? (int) $request[$name] : 0;
    };
    $charge = is_array($request['charge'] ?? null) ? $request['charge'] : array();

    return array(
        'levels' => max(0, min(3, $number('levels'))),
        'whole' => $number('whole'),
        'charge' => array_values(array_intersect(array('gift_card_discount', 'surcharge', 'installment_charges', 'return_paid'), array_filter($charge, 'is_string'))),
        'sale' => empty($request['sale']) ? array() : pg_order_report_sale_names(),
        'report' => max(0, $number('report')),
    );
}

/**
 * The money cells of a report row's optional columns.
 *
 * @param array $figures a group or an order
 * @param array $columns figure names
 * @return string HTML
 */
function pg_order_report_column_cells(array $figures, array $columns)
{
    $output = '';

    foreach ($columns as $column) {
        $output .= '<td class="align-middle text-end">' . pg_format_money($figures[$column] / 100, BASE_CURRENCY_SYMBOL) . '</td>';
    }

    return $output;
}

/**
 * Where an order opened from the report returns to, '' for a reader who may
 * not open it: view_order.php asks for commerce, not for commerce reports, so
 * who may only read the report gets the number without a link rather than one
 * that lands on "Access denied".
 *
 * @param int $report the saved report's id, 0 for a new one
 * @return string
 */
function pg_order_report_back($report)
{
    if (!defined('USER_MANAGE_ECOMMERCE') || !USER_MANAGE_ECOMMERCE) {
        return '';
    }

    return PATH . SOFTWARE_DIRECTORY . '/view_order_report.php' . ($report ? '?id=' . (int) $report : '');
}

/**
 * An order's row under its group.
 *
 * @param array $order   pg_order_report_order()
 * @param array $view    pg_order_report_rows_view(), 'whole' the total its
 *                       share is taken of
 * @param string $back   the report's address, which the order's screen
 *                       returns to (pg_order_report_back()); '' for a
 *                       number without a link
 * @return string HTML
 */
function pg_order_report_order_row(array $order, array $view, $back)
{
    $number = h($order['order_number'] ? $order['order_number'] : '[' . lang('Incomplete') . ']');

    if ($back !== '') {
        $url = 'view_order.php?id=' . (int) $order['id'] . '&send_to=' . urlencode($back);
        $number = '<a href="' . h($url) . '">' . $number . '</a>';
    }

    return
        '<tr class="pg-report-detail">
            <td' . (($view['levels'] > 1) ? ' colspan="' . $view['levels'] . '"' : '') . '>&nbsp;</td>
            <td class="align-middle text-nowrap">' . $number . '</td>
            <td class="align-middle text-nowrap">' . get_relative_time(array('timestamp' => $order['order_date'])) . '</td>
            <td>&nbsp;</td>
            <td>&nbsp;</td>
            <td class="align-middle text-end">' . prepare_amount($order['subtotal'] / 100) . '</td>
            <td class="align-middle text-end">' . pg_format_money($order['discount'] / 100, BASE_CURRENCY_SYMBOL) . '</td>
            <td class="align-middle text-end">' . pg_format_money($order['tax'] / 100, BASE_CURRENCY_SYMBOL) . '</td>
            <td class="align-middle text-end">' . pg_format_money($order['shipping'] / 100, BASE_CURRENCY_SYMBOL) . '</td>
            ' . pg_order_report_column_cells($order, $view['charge']) . '
            <td class="align-middle text-end">' . prepare_amount($order['total'] / 100) . '</td>
            <td class="align-middle text-end">' . h(pg_order_report_share_text($order['total'], $view['whole'])) . '</td>
            ' . pg_order_report_column_cells($order, $view['sale']) . '
        </tr>';
}

/**
 * The button that brings the next orders of a group.
 *
 * @param array  $ids   the group's orders not listed yet, in order
 * @param int    $whole the group's total, which their shares are taken of
 * @param string $text  the button's text
 * @param string $name  the group's name, read out beside the text; '' for none
 * @return string HTML
 */
function pg_order_report_orders_button(array $ids, $whole, $text, $name = '')
{
    return '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-report-orders="' . pg_order_report_pack_ids($ids) . '" data-pg-report-whole="' . (int) $whole . '"'
        . (($name !== '') ? ' aria-label="' . h($text . ': ' . $name) . '"' : '') . '><i class="bi bi-chevron-down" aria-hidden="true"></i>' . h($text) . '</button>';
}

/**
 * The row under a group's last listed order while more of them are left.
 *
 * @param array $view  pg_order_report_rows_view()
 * @param array $ids   the orders left
 * @param int   $whole the group's total
 * @return string HTML
 */
function pg_order_report_more_row(array $view, array $ids, $whole)
{
    return
        '<tr class="pg-report-detail pg-report-more pg-print-none">
            <td' . (($view['levels'] > 1) ? ' colspan="' . $view['levels'] . '"' : '') . '>&nbsp;</td>
            <td colspan="' . (10 + count($view['charge']) + count($view['sale'])) . '">' . pg_order_report_orders_button($ids, $whole, lang('Show more')) . ' <span data-pg-report-left="' . h(lang(array('string' => '{var:1} left', 'vars' => '{n}'))) . '">' . h(lang(array('string' => '{var:1} left', 'vars' => pg_format_number(count($ids), 0)))) . '</span></td>
        </tr>';
}
