<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The invoice an order keeps after its refund or its cancel, for a person who
 * may not issue one: the order's document card, which offers the next step, is
 * drawn for the ERP's people alone, so View Order's refund and cancel windows
 * say who has to take the invoice back. Loaded by View Order and by
 * pg_return_erp_hand_off().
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
 * Whether a person issues and cancels invoices: the manager role and above,
 * and the ERP right that is not the accountant's, which only reads. Pure.
 *
 * @param array $user role, manage_erp, manage_erp_readonly
 * @return bool
 */
function pg_order_invoice_writer(array $user)
{
    return ((int) ($user['role'] ?? 3) < 3) || (!empty($user['manage_erp']) && empty($user['manage_erp_readonly']));
}

/**
 * The standing invoice of an order that somebody else has to take back.
 *
 * @param int   $order_id
 * @param array $user the person at the screen
 * @return array|null number, shared (it stands for other orders too); null
 *                    with the ERP off, for a person who issues invoices, and
 *                    without an issued invoice
 */
function pg_order_invoice_kept($order_id, array $user)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || pg_order_invoice_writer($user) || !waf_table_has_column('orders', 'erp_invoice_id')) {
        return null;
    }

    $invoice = db_item("SELECT erp_invoices.full_number
        FROM orders
        INNER JOIN erp_invoices ON erp_invoices.id = orders.erp_invoice_id
        WHERE (orders.id = '" . (int) $order_id . "') AND (erp_invoices.status NOT IN ('draft', 'cancelled'))");

    if (!is_array($invoice) || ((string) $invoice['full_number'] === '')) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

    return array('number' => (string) $invoice['full_number'], 'shared' => (erp_order_shared_invoice($order_id) !== null));
}

/**
 * The cancel window's lines with the one about the invoice: in place of the
 * one that promises the document card, or after the others. Pure.
 *
 * @param array      $effects pg_order_cancel_effects()
 * @param array|null $kept    pg_order_invoice_kept()
 * @return array
 */
function pg_order_invoice_kept_cancel_effects(array $effects, $kept)
{
    if ($kept === null) {
        return $effects;
    }

    $effects = array_values(array_filter($effects, function ($effect) {
        return $effect['key'] !== 'invoice';
    }));

    $effects[] = array(
        'key'  => 'invoice',
        'tone' => 'info',
        'icon' => 'bi-receipt',
        'text' => array(
            'string' => $kept['shared']
                ? 'This order has invoice {var:1}, which also stands for other orders. Cancelling the order does not change it: someone who uses the ERP has to issue a return invoice for this order\'s lines afterwards.'
                : 'This order has invoice {var:1}. Cancelling the order does not change it: someone who uses the ERP has to cancel the invoice or issue a return invoice afterwards.',
            'vars'   => array(h($kept['number'])),
        ),
    );

    return $effects;
}

/**
 * The refund window's sentence about the invoice, as View Return's refund
 * says it.
 *
 * @param array|null $kept pg_order_invoice_kept()
 * @return string HTML, '' without one
 */
function pg_order_invoice_kept_refund_html($kept)
{
    return ($kept === null) ? '' : '<p class="small fg-secondary mt-3 mb-0">'
        . h(lang(array('string' => 'The return invoice for {var:1} is not issued here: someone who uses the ERP must issue it after the refund.', 'vars' => array($kept['number'])))) . '</p>';
}
