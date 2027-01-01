<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order cancelled and restored, on the ERP's side. The cancel is answered
 * there by a person: the invoice is cancelled or returned, the money is paid
 * back from the order's card. A restore asks here how much of the money went
 * back, and whether its invoice was returned in full: then the order lets go
 * of it, as of a cancelled one, and is invoiced again by a person. The money
 * that closed the returned invoice closes the new one.
 *
 * An invoice that stands for other orders too is left as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');

/**
 * What of an order's money the store paid back from the ERP: the payments
 * recorded for the order, never another payment to its customer.
 *
 * @param int $order_id
 * @return array amount (minor units), currency, whole (all that came in for
 *               the order went back)
 */
function erp_order_paid_back($order_id)
{
    $none = array('amount' => 0, 'currency' => '', 'whole' => false);
    $order = db_item("SELECT id, erp_invoice_id FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1");
    $invoice = is_array($order) ? erp_order_flow_invoice_row($order) : null;

    if (!is_array($invoice)) {
        return $none;
    }

    $rows = erp_order_money_own_rows($invoice, (int) $order_id);

    if (empty($rows['refunds'])) {
        return $none;
    }

    $rate = (float) $invoice['exchange_rate'];
    $rate_of = function ($code, $date) use ($invoice, $rate) {
        return erp_fx_day_rate($code, $date, erp_order_flow_money_currency($invoice), $rate);
    };

    // What the order's money still holds after them, as its card counts it.
    $left = erp_order_flow_money_count($rows['receipts'], $rows['refunds'], 0, 0, erp_order_flow_money_currency($invoice), $rate_of);
    $back = erp_order_flow_money_count($rows['refunds'], array(), 0, 0, $left['currency'], $rate_of);
    $share = erp_invoice_order_share($invoice, (int) $order_id);
    $in = ($left['in'] > 0) ? $left['in'] : (($share !== null) ? (int) $share['total'] : (int) $invoice['grand_total']);

    return array(
        'amount'   => $back['in'],
        'currency' => $back['currency'],
        'whole'    => ($back['in'] > 0) && (($left['in'] > 0) ? ($left['owed'] === 0) : ($back['in'] >= $in)),
    );
}

/**
 * The order's own invoice, when returns took all of it back. Null for any
 * other, a cancelled one and one other orders stand on too.
 *
 * @param int $order_id
 * @return array|null erp_invoices row
 */
function erp_order_returned_invoice($order_id)
{
    $invoice_id = erp_invoice_for_order((int) $order_id);
    $invoice = ($invoice_id > 0) ? db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1") : null;

    if (!is_array($invoice) || ((string) $invoice['status'] === 'draft') || (count(erp_invoice_orders($invoice)) > 1)) {
        return null;
    }

    return erp_order_flow_returned_in_full((int) $invoice['grand_total'], erp_invoice_returned_total($invoice_id), count(erp_invoice_returns($invoice_id))) ? $invoice : null;
}

/**
 * The invoice an order shares with other orders, when returns took all of its
 * part back. Such an invoice is not let go of: it counts the order again once
 * the return invoice is cancelled.
 *
 * @param int $order_id
 * @return array|null invoice (its number), returns (rows of id and full_number)
 */
function erp_order_returned_share($order_id)
{
    $invoice_id = erp_invoice_for_order((int) $order_id);
    $invoice = ($invoice_id > 0) ? db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1") : null;
    $share = is_array($invoice) ? erp_invoice_order_share($invoice, (int) $order_id) : null;

    if ($share === null) {
        return null;
    }

    $returns = erp_order_flow_own_returns(erp_invoice_returns($invoice_id), (int) $order_id);

    return erp_order_flow_returned_in_full($share['total'], $share['returned'], count($returns))
        ? array('invoice' => (string) $invoice['full_number'], 'returns' => $returns) : null;
}

/**
 * The order lets go of an invoice returned in full: erp_invoice_of_order()
 * finds none then, and the order can be invoiced again.
 *
 * @param int $order_id
 * @return bool whether there was one
 */
function erp_order_returned_invoice_free($order_id)
{
    $invoice = erp_order_returned_invoice($order_id);

    return ($invoice !== null)
        && (erp_query("UPDATE orders SET erp_invoice_id = 0 WHERE id = '" . (int) $order_id . "' AND erp_invoice_id = '" . (int) $invoice['id'] . "'") !== false);
}

/**
 * The invoices of an order that were returned in full and that it let go of,
 * each with its returns.
 *
 * @param int $order_id
 * @return array erp_invoices rows with returns (rows of id and full_number)
 */
function erp_order_invoices_let_go($order_id)
{
    $ids = array_diff(erp_invoices_of_order((int) $order_id), array(erp_invoice_for_order((int) $order_id)));
    $invoices = array();

    foreach ($ids ? (array) db_items("SELECT * FROM erp_invoices
        WHERE id IN (" . implode(',', $ids) . ") AND direction = 'sales' AND doc_type = 'invoice' AND status NOT IN ('cancelled', 'draft')
        ORDER BY id") : array() as $invoice) {
        if (count(erp_invoice_orders($invoice)) > 1) {
            continue;
        }

        $returns = erp_invoice_returns((int) $invoice['id']);

        if (erp_order_flow_returned_in_full((int) $invoice['grand_total'], erp_invoice_returned_total((int) $invoice['id']), count($returns))) {
            $invoices[] = $invoice + array('returns' => $returns);
        }
    }

    return $invoices;
}

/**
 * What the order's card says of them.
 *
 * @param array $invoices erp_order_invoices_let_go()
 * @return array facts (plain texts), links (label, url)
 */
function erp_order_let_go_card(array $invoices)
{
    $card = array('facts' => array(), 'links' => array());

    foreach ($invoices as $invoice) {
        $card['facts'][] = array('text' => lang(array('string' => 'Invoice {var:1} was returned in full: {var:2}.', 'vars' => array(
            (string) $invoice['full_number'], implode(', ', array_column($invoice['returns'], 'full_number'))))));

        foreach ($invoice['returns'] as $return) {
            $card['links'][] = array('label' => (string) $return['full_number'], 'url' => 'edit_erp_invoice.php?id=' . (int) $return['id']);
        }
    }

    return $card;
}

/**
 * The money that closed the invoices an order let go of closes its new one.
 * Called under the order's invoicing lock, once the new invoice is committed:
 * what cannot be moved leaves the invoice open and is said in the log.
 *
 * @param int $order_id
 * @param int $invoice_id the new invoice
 * @param int $created_by
 * @return int how much was tied, minor units of the invoice's currency
 */
function erp_order_let_go_money_move($order_id, $invoice_id, $created_by = 0)
{
    $moved = 0;

    foreach (erp_order_invoices_let_go($order_id) as $invoice) {
        // What a gift card gave was posted by the invoice itself, and the new
        // one posts it again.
        if (((int) $invoice['gift_card_total'] > 0) && !erp_unsettle_gift_card((int) $invoice['id'], (int) $created_by)) {
            erp_order_let_go_log($invoice, erp_db_error());
        }

        foreach ((array) db_items("SELECT s.id, s.account_txn_id FROM " . pg_erp_settlements_sql("e.invoice_id = '" . (int) $invoice['id'] . "'") . " s
            INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id
            WHERE t.doc_type NOT IN ('gift_card', 'cash_rounding')") as $settlement) {
            $freed = erp_settlement_remove((int) $settlement['id'], (int) $created_by, array('invoice_id' => (int) $invoice['id']));
            $amount = $freed['success'] ? min(erp_txn_unallocated((int) $settlement['account_txn_id']), erp_invoice_open_amount((int) $invoice_id)) : 0;
            $tied = ($amount > 0) ? erp_settlement_allocate(array(
                'invoice_id'     => (int) $invoice_id,
                'account_txn_id' => (int) $settlement['account_txn_id'],
                'amount'         => $amount,
                'created_by'     => (int) $created_by,
            )) : $freed;

            if (!$tied['success']) {
                erp_order_let_go_log($invoice, (string) $tied['error']);
                continue;
            }

            $moved += $amount;
        }
    }

    return $moved;
}

/**
 * Says in the log that money of a returned invoice stayed on it.
 *
 * @param array  $invoice
 * @param string $reason
 * @return void
 */
function erp_order_let_go_log($invoice, $reason)
{
    log_activity(pg_log_lang(array(
        'string' => 'The money of the returned invoice ({var:1}) could not be moved to the order\'s new invoice: {var:2}',
        'vars'   => array((string) $invoice['full_number'], trim((string) $reason)))));
}
