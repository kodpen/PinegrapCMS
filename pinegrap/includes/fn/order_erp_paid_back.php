<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the Payment card of the order screen says of money paid back from the
 * order's ERP card ("Refund of the money"): such a payment moves no
 * orders.refunded_amount, so nothing else on the card names it.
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
 * What the ERP paid back of an order's money beyond the refunds the order
 * counts itself: an automatic receipt taken back for one of them is a payment
 * out as well. Asked with the ERP off too, as what it recorded stays paid
 * back; an order without such a payment loads nothing of it.
 *
 * @param array $order orders row with id, refunded_amount, charged_currency,
 *                     charged_rate and order_date
 * @return int minor units of the order's currency
 */
function pg_order_erp_paid_back(array $order)
{
    $order_id = (int) ($order['id'] ?? 0);

    if (($order_id <= 0) || !pg_schema_has('erp_cash_transactions', 'order_id') || !pg_schema_has('orders', 'erp_invoice_id')
        || !db_value("SELECT 1 FROM erp_cash_transactions WHERE order_id = '" . $order_id . "' AND direction = 'out' AND doc_type = 'payment' LIMIT 1")) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_restored.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_refunds.php');

    $back = erp_order_paid_back($order_id);

    if ($back['amount'] <= 0) {
        return 0;
    }

    $money = erp_order_invoice_currency($order, erp_base_currency());

    // The ERP counts in the currency the money came in; the order's figures
    // are in its own.
    $amount = ($back['currency'] === $money['currency']) ? (int) $back['amount']
        : (int) array_sum(array_column(erp_store_credit_receipts($order_id, $money['currency'], (float) $money['rate']), 'out'));

    return pg_credit_refund_sent_part($amount, (int) round((float) ($order['refunded_amount'] ?? 0)),
        pg_schema_has('order_refunds', 'refund_type') ? erp_store_credit_refunded($order_id) : 0, $amount);
}

/**
 * The sentence under the payment. Pure but for lang().
 *
 * @param int    $amount   pg_order_erp_paid_back()
 * @param string $money    the amount as it is printed on the order
 * @param bool   $may_read whether the reader holds the ERP right; the sum is
 *                         named to nobody else
 * @return string '' when nothing was paid back
 */
function pg_order_erp_paid_back_text($amount, $money, $may_read)
{
    if ((int) $amount <= 0) {
        return '';
    }

    return $may_read
        ? lang(array('string' => '{var:1} of this order\'s money was already paid back to the customer from the ERP.', 'vars' => array($money)))
        : lang('Money of this order was already paid back to the customer.');
}
