<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether an order's screen offers "Payment Received". Asked by that screen
 * and by the Workspace, which records no payment on the invoice of such an
 * order: the payment belongs to the order.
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
 * Without paid_at, on a database that has not been upgraded, nothing tells
 * an unpaid bank transfer from a paid one, so nothing is offered.
 *
 * @param array $order the orders row, as for pg_order_awaiting_payment()
 * @return bool
 */
function pg_order_payment_received_offered(array $order): bool
{
    return isset($order['paid_at']) && pg_order_awaiting_payment($order);
}
