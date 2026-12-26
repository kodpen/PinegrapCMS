<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what an exchange moves between the refund steps of two orders.
 *
 * A return that paid an exchange order leaves the first order's receipt where
 * it was booked: the store does not owe that money back, the goods sent
 * instead took it. The exchange order was paid by it without a receipt of its
 * own. Once staff free the receipt and allocate it to the new invoice, the
 * receipts say so themselves and nothing is moved here any more.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * What is taken off the money an order owes back, in its own currency; below
 * zero it is added. Pure.
 *
 * The part its returns paid for exchange orders counts only as far as the
 * invoice already gave the goods back beyond the money refunded: until the
 * return invoice is issued the goods are still in what the sale is worth.
 *
 * A cancelled exchange order frees its return: both parts are 0 then, and a
 * receipt still standing on its invoice counts for the first order again.
 *
 * @param int  $away       paid out of its returns for exchange orders (pg_order_exchanged_away())
 * @param int  $away_moved the part of it whose receipt pays the new invoice
 * @param int  $paid       what a return pays of this order (pg_order_return_paid_now())
 * @param int  $paid_moved the part of it a receipt of the first order pays
 * @param int  $returned   total of the invoice's returns
 * @param int  $refunded   orders.refunded_amount
 * @param bool $cancelled  the invoice is cancelled and is worth nothing
 * @return int
 */
function erp_order_exchange_shift($away, $away_moved, $paid, $paid_moved, $returned, $refunded, $cancelled)
{
    $off = (int) $away - (int) $away_moved;

    if (!$cancelled) {
        $off = min($off, max(0, (int) $returned - (int) $refunded));
    }

    return $off - (int) $paid + (int) $paid_moved;
}

/**
 * What the first order's receipts pay of the invoices of its exchange orders,
 * or of one of them. A receipt taken whole off the first invoice is still one
 * of the first order's, and so is one filed before the exchange order was
 * made: an allocation removed in an open period leaves no trace of its invoice.
 *
 * @param int $first_id
 * @param int $exchange_id 0 for every one
 * @return int
 */
function erp_order_exchange_moved($first_id, $exchange_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');
    $first_id = (int) $first_id;

    return (int) db_value("SELECT COALESCE(SUM(s.amount), 0)
        FROM " . pg_erp_settlements_sql("e.invoice_id IN (SELECT i.id FROM erp_invoices i INNER JOIN orders o ON o.id = i.order_id
            WHERE o.follows_order_id = '" . $first_id . "' AND o.follows_kind = 'exchange'" . (((int) $exchange_id > 0) ? " AND o.id = '" . (int) $exchange_id . "'" : '') . "
              AND i.doc_type = 'invoice' AND i.status <> 'cancelled')") . " s
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id AND t.doc_type = 'collection'
        INNER JOIN erp_cash_transactions c ON c.id = t.doc_id
        INNER JOIN erp_invoices n ON n.id = s.invoice_id
        INNER JOIN orders x ON x.id = n.order_id
        WHERE t.created_at < x.order_date OR c.order_id = '" . $first_id . "' OR s.account_txn_id IN (SELECT first.account_txn_id
            FROM " . pg_erp_settlements_sql("e.invoice_id IN (SELECT f.id FROM erp_invoices f WHERE f.order_id = '" . $first_id . "')", true) . " first)");
}

/**
 * erp_order_exchange_shift() of an order, 0 for one no exchange touches.
 *
 * @param int   $order_id
 * @param array $invoice id, status
 * @return int
 */
function erp_order_exchange_owed_off($order_id, array $invoice)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    if (!pg_order_return_paid_ready() || !erp_overdue_column_exists('erp_cash_transactions', 'order_id')) {
        return 0;
    }

    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1");

    if (!is_array($order)) {
        return 0;
    }

    $away = pg_order_exchanged_away($order);
    $follows = (pg_order_return_paid($order) > 0) ? (int) $order['follows_order_id'] : 0;

    return erp_order_exchange_shift(
        $away, erp_order_exchange_moved($order_id),
        ($follows > 0) ? pg_order_return_paid_now($order_id) : 0, ($follows > 0) ? erp_order_exchange_moved($follows, $order_id) : 0,
        erp_invoice_returned_total((int) $invoice['id']), (int) ($order['refunded_amount'] ?? 0), (string) $invoice['status'] === 'cancelled'
    );
}
