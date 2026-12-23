<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an order says of a bank transfer that never came. orders.paid_at 0
 * means the money has not arrived, but on a bank transfer order placed
 * before the store's first recorded payment it means nobody knows: such an
 * order is neither awaited nor called paid. The limit is the one the cancel
 * sweep keeps (pg_transfer_cancel_limit()). An order cancelled with paid_at
 * 0 after it took no payment.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/transfer_cancel_wait.php');

/**
 * pg_transfer_cancel_limit(), read once a request: the lists ask it of every
 * row.
 *
 * @param int|null $set a limit to go on with instead of the stored one
 * @return int 0 while none is stored
 */
function pg_transfer_payment_limit($set = null)
{
    static $limit = null;

    if ($set !== null) {
        $limit = (int) $set;
    } elseif ($limit === null) {
        $limit = pg_transfer_cancel_limit();
    }

    return $limit;
}

/**
 * Whether nobody knows if an order's bank transfer came: paid_at 0 on an
 * Offline Payment order placed before the limit. While no limit is stored,
 * and on a row without its order_date, 0 reads as not arrived.
 *
 * @param array $order Row carrying payment_method, paid_at and order_date
 * @return bool
 */
function pg_transfer_payment_unknown(array $order): bool
{
    if (((string) ($order['payment_method'] ?? '') !== 'Offline Payment') || ((int) ($order['paid_at'] ?? 0) !== 0) || !isset($order['order_date'])) {
        return false;
    }

    $limit = pg_transfer_payment_limit();

    return ($limit > 0) && !pg_transfer_cancel_may_touch($order['order_date'], $limit);
}

/**
 * pg_transfer_payment_unknown() over the current orders row, as SQL.
 *
 * @return string '' while no limit is stored
 */
function pg_transfer_payment_unknown_sql(): string
{
    $limit = pg_transfer_payment_limit();

    return ($limit > 0)
        ? "((orders.payment_method = 'Offline Payment') AND (orders.paid_at = 0) AND (orders.order_date < " . $limit . '))'
        : '';
}

/**
 * Whether an order was cancelled before its payment came: a bank transfer, or
 * a payment its service left pending, with paid_at still 0.
 *
 * @param array $order Row carrying status, payment_method, transaction_id,
 *                     paid_at, total and order_date
 * @return bool
 */
function pg_transfer_payment_never_came(array $order): bool
{
    return ((string) ($order['status'] ?? '') === 'cancelled')
        && pg_order_payment_not_arrived(array('status' => 'complete') + $order);
}
