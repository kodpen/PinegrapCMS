<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the restore of a cancelled order asks the ERP: whether the order's
 * money was paid back from there, and whether its invoice was returned in
 * full. Nothing with the ERP off.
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
 * Whether the ERP is on; its files are loaded then.
 *
 * @return bool
 */
function pg_order_restore_erp_on()
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !pg_schema_has('orders', 'erp_invoice_id')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_restored.php');

    return true;
}

/**
 * Whether all of an order's money was paid back from the ERP, which the order
 * itself does not know.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_restore_erp_paid_back($order_id)
{
    return pg_order_restore_erp_on() && erp_order_paid_back($order_id)['whole'];
}

/**
 * What the ERP holds of a cancelled order that its restore has to name. Read
 * before the restore.
 *
 * @param int $order_id
 * @return array paid_back (money as text, '' for none), returned (its invoice
 *               was returned in full), returned_share (null, or invoice and
 *               returns as text: its part of an invoice it shares was)
 */
function pg_order_restore_erp_preview($order_id)
{
    if (!pg_order_restore_erp_on()) {
        return array('paid_back' => '', 'returned' => false, 'returned_share' => null);
    }

    $back = erp_order_paid_back($order_id);
    $share = erp_order_returned_share($order_id);

    return array(
        'paid_back' => ($back['amount'] > 0) ? erp_money_out_currency($back['amount'], $back['currency']) : '',
        'returned'  => (erp_order_returned_invoice($order_id) !== null),
        'returned_share' => ($share === null) ? null : array('invoice' => $share['invoice'], 'returns' => implode(', ', array_column($share['returns'], 'full_number'))),
    );
}

/**
 * The restored order lets go of an invoice returned in full.
 *
 * @param int $order_id
 * @return void
 */
function pg_order_restore_erp_free($order_id)
{
    if (pg_order_restore_erp_on()) {
        erp_order_returned_invoice_free($order_id);
    }
}

/**
 * The sentence on the money. Pure but for lang().
 *
 * @param array $erp pg_order_restore_erp_preview()
 * @return string plain text, '' when none went back
 */
function pg_order_restore_erp_money_text(array $erp)
{
    return (($erp['paid_back'] ?? '') === '') ? ''
        : lang(array('string' => '{var:1} of this order\'s money was already paid back to the customer from the ERP.', 'vars' => array($erp['paid_back'])));
}

/**
 * The sentence on the invoice. Pure but for lang().
 *
 * @param array $erp pg_order_restore_erp_preview()
 * @return string plain text, '' when its invoice stands or it has none
 */
function pg_order_restore_erp_invoice_text(array $erp)
{
    if (!empty($erp['returned_share'])) {
        return lang(array('string' => 'Its part of invoice {var:1}, which also stands for other orders, was returned in full: {var:2}. Cancel the return invoice so that the invoice counts this order again.',
            'vars' => array($erp['returned_share']['invoice'], $erp['returned_share']['returns'])));
    }

    return empty($erp['returned']) ? '' : lang('Its invoice was returned in full, so the order needs a new invoice.');
}
