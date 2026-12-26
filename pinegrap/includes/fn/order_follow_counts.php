<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The two questions the readers of `orders` ask about an order that follows
 * another (orders.follows_kind, order_follow.php):
 *   is it a sale of its own?    a count of sales leaves out the others
 *   did it give what its products give?    an order sent again gave the goods
 *                                          alone, so nothing is taken back
 * Each as a function and as an SQL condition; tests/order_follow_counts_test.php
 * holds the two to each other and to pg_order_follow_leaves_out().
 *
 * The condition names follows_kind and never follows_order_id: that column
 * has an index, and nearly every order carries its 0, so a server could walk
 * the whole index in place of the caller's own.
 *
 * Loaded by the functions that ask, never by functions.php.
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
 * Whether an order is a sale of its own, not the exchange or the goods sent
 * again of another. Pure.
 *
 * @param array $order orders row; without follows_kind it is a sale
 * @return bool
 */
function pg_order_is_own_sale(array $order)
{
    return (string) ($order['follows_kind'] ?? '') === '';
}

/**
 * pg_order_is_own_sale() for a WHERE.
 *
 * @param string $table the orders table's name or alias in the query
 * @return string ' AND (…)', '' on a site whose update has not run yet
 */
function pg_order_own_sale_sql($table = 'orders')
{
    return pg_schema_has('orders', 'follows_kind') ? " AND (" . $table . ".follows_kind = '')" : '';
}

/**
 * Whether an order gave what its products give besides the goods: points,
 * membership days, folder access, a contact group. Goods sent again gave
 * them with the first order. Pure.
 *
 * @param array $order orders row; without follows_kind it is a sale
 * @return bool
 */
function pg_order_gave(array $order)
{
    return strpos((string) ($order['follows_kind'] ?? ''), 'resend_') !== 0;
}

/**
 * pg_order_gave() for a WHERE.
 *
 * @param string $table the orders table's name or alias in the query
 * @return string ' AND (…)', '' on a site whose update has not run yet
 */
function pg_order_gave_sql($table = 'orders')
{
    return pg_schema_has('orders', 'follows_kind') ? " AND (SUBSTR(" . $table . ".follows_kind, 1, 7) <> 'resend_')" : '';
}

/**
 * Whether a refunded return only records a refund made elsewhere, in SQL: it
 * gave no money back and its worth paid no exchange order. The order
 * screen's refund by lines may name the units of such a return too; those of
 * an exchanged one are its own.
 *
 * @param string $table order_returns' name or alias in the query
 * @return string for a site that has order_returns.refund_amount
 */
function pg_return_only_recorded_sql($table = 'order_returns')
{
    return "(" . $table . ".refund_amount = 0" . (pg_schema_has('order_returns', 'exchange_order_id') ? " AND " . $table . ".exchange_order_id = 0" : '') . ")";
}

/**
 * How a refund counts its units (pg_credit_points_units_taken()): 'screen'
 * by lines on the order screen, 'recorded' for a return that only records a
 * refund made elsewhere, 'paid' for one that gave money or was exchanged.
 *
 * @param array|null $return the return: id, amount (minor units); null for
 *                           the order screen
 * @return string
 */
function pg_return_refund_kind($return)
{
    if (!is_array($return)) {
        return 'screen';
    }

    if ((int) ($return['amount'] ?? 0) > 0) {
        return 'paid';
    }

    $id = (int) ($return['id'] ?? 0);

    return (($id > 0) && pg_schema_has('order_returns', 'exchange_order_id')
        && ((int) db_value("SELECT exchange_order_id FROM order_returns WHERE id = '" . $id . "'") > 0)) ? 'paid' : 'recorded';
}
