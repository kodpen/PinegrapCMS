<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether an order's screen offers "Payment Received". Asked by that screen
 * and by the Workspace, which records no payment on the invoice of such an
 * order: the payment belongs to the order. And why a person records none on
 * an order whose invoice stands for other orders too.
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

/**
 * Why a person may not record the payment of one order, or '': its invoice
 * stands for other orders too and is not paid, so the money goes on the
 * invoice, which marks all of them. Recorded on the order as well it would be
 * asked for twice. What a payment service reports is not asked here.
 *
 * @param int  $order_id
 * @param bool $numbered whether the reader may see invoices, so that the
 *                       sentence names this one
 * @return string plain text the caller escapes
 */
function pg_order_shared_invoice_refusal($order_id, $numbered)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !pg_schema_has('orders', 'erp_invoice_id')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');
    $shared = erp_order_shared_invoice($order_id);

    if (($shared === null) || ($shared['status'] === 'paid')) {
        return '';
    }

    return ($numbered && ($shared['full_number'] !== ''))
        ? lang(array('string' => 'This order stands on invoice {var:1} together with other orders, so its payment is recorded on that invoice.', 'vars' => array($shared['full_number'])))
        : lang('This order stands on one invoice together with other orders, so its payment is recorded on that invoice.');
}

/**
 * pg_order_shared_invoice_refusal() for a screen that draws it where its
 * payment button would be, with a link to the invoice for a reader who may
 * open it.
 *
 * @param int  $order_id
 * @param bool $opens whether the reader may see invoices
 * @return string HTML, '' when the payment may be recorded on the order
 */
function pg_order_shared_invoice_refusal_html($order_id, $opens)
{
    $refusal = h(pg_order_shared_invoice_refusal($order_id, $opens));

    if (($refusal === '') || !$opens) {
        return $refusal;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

    return $refusal . ' <a href="edit_erp_invoice.php?id=' . (int) erp_order_shared_invoice($order_id)['id'] . '">' . h(lang('Open the invoice')) . '</a>';
}
