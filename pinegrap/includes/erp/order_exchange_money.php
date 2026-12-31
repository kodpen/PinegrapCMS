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
 * Until then the exchange order's invoice is open by the return's part too,
 * which its buyer does not owe: they are asked for the difference alone.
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
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');
    $first_id = (int) $first_id;

    return (int) db_value("SELECT COALESCE(SUM(s.amount), 0)
        FROM " . pg_erp_settlements_sql("e.invoice_id IN (SELECT i.id FROM erp_invoices i INNER JOIN orders o ON o.id = " . erp_invoice_one_order_sql('i') . "
            WHERE o.follows_order_id = '" . $first_id . "' AND o.follows_kind = 'exchange'" . (((int) $exchange_id > 0) ? " AND o.id = '" . (int) $exchange_id . "'" : '') . "
              AND i.doc_type = 'invoice' AND i.status <> 'cancelled')") . " s
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id AND t.doc_type = 'collection'
        INNER JOIN erp_cash_transactions c ON c.id = t.doc_id
        INNER JOIN erp_invoices n ON n.id = s.invoice_id
        INNER JOIN orders x ON x.id = " . erp_invoice_one_order_sql('n') . "
        WHERE t.created_at < x.order_date OR c.order_id = '" . $first_id . "' OR s.account_txn_id IN (SELECT first.account_txn_id
            FROM " . pg_erp_settlements_sql("e.invoice_id IN (" . erp_order_documents_in($first_id) . ")", true) . " first)");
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

/**
 * What an order's exchanges take off its invoice's total when the account's
 * credit is read as its money: the part of an exchange order a return paid,
 * which its first order gives back, the difference its buyer never paid, and
 * what its own returns paid other orders with. Pure.
 *
 * @param int $paid     what a return paid of the order (pg_order_return_paid())
 * @param int $paid_now what of it the order still answers for (pg_order_return_paid_now())
 * @param int $short    the unpaid difference inside its total
 * @param int $away     pg_order_exchanged_away()
 * @param int $given    erp_order_exchange_given()
 * @return int
 */
function erp_order_exchange_guess_shift($paid, $paid_now, $short, $away, $given)
{
    return max(0, (int) $paid - (int) $paid_now) + max(0, (int) $short) + max(0, (int) $away) + max(0, (int) $given);
}

/**
 * erp_order_exchange_guess_shift() of an order, 0 for one no exchange touches.
 *
 * @param int $order_id
 * @return int minor units of the order's currency
 */
function erp_order_exchange_guess_off($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $order_id = (int) $order_id;
    $row = pg_order_return_paid_row(array('id' => $order_id));
    $exchange = (string) $row['follows_kind'] === 'exchange';

    return erp_order_exchange_guess_shift(
        pg_order_return_paid($row), $exchange ? pg_order_return_paid_now($order_id) : 0,
        $exchange ? (int) $row['gift_card_short'] : 0, pg_order_exchanged_away(array('id' => $order_id)), erp_order_exchange_given($order_id)
    );
}

/**
 * What a till paid back on a cancelled exchange order beyond the money its
 * buyer paid for it: that was the return's, so the first order does not owe
 * it any more. Pure.
 *
 * @param int $out   payments back and store credit recorded on the exchange order
 * @param int $in    its receipts
 * @param int $asked what it asked for in money (pg_order_money_asked()), paid with no receipt too
 * @param int $paid  pg_order_return_paid()
 * @param int $held  pg_order_return_paid_now(), taken off the first order already
 * @return int
 */
function erp_order_exchange_given_part($out, $in, $asked, $paid, $held)
{
    return max(0, min((int) $paid, (int) $out - max((int) $in, (int) $asked)) - max(0, (int) $held));
}

/**
 * erp_order_exchange_given_part() over the cancelled exchange orders of an
 * order.
 *
 * @param int $first_id
 * @return int minor units of the order's currency
 */
function erp_order_exchange_given($first_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $given = 0;

    if (!pg_order_return_paid_ready() || !erp_overdue_column_exists('erp_cash_transactions', 'order_id')) {
        return 0;
    }

    foreach ((array) db_items("SELECT * FROM orders WHERE follows_order_id = '" . (int) $first_id . "'
        AND follows_kind = 'exchange' AND status = 'cancelled' AND return_paid > 0") as $order) {
        $order_id = (int) $order['id'];
        $invoice = erp_order_flow_invoice_row($order);

        if (!is_array($invoice)) {
            continue;
        }

        $rows = erp_order_money_own_rows($invoice, $order_id);

        if (!$rows['refunds']) {
            continue;
        }

        $currency = erp_order_flow_money_currency($invoice);
        $rate = (float) $invoice['exchange_rate'];
        $sum = function (array $money) use ($currency, $rate) {
            return (int) erp_fx_money_sum($money, $currency, function ($code, $date) use ($currency, $rate) {
                return erp_fx_day_rate($code, $date, $currency, $rate);
            })['amount'];
        };

        $given += erp_order_exchange_given_part(
            $sum($rows['refunds']) + erp_store_credit_posted($order_id)['amount'], $sum($rows['receipts']),
            pg_order_money_asked($order), pg_order_return_paid($order), pg_order_return_paid_now($order_id)
        );
    }

    return $given;
}

/**
 * What the buyers of exchange orders still owe, in each order's currency: the
 * unpaid difference, 0 once it is paid or the goods are back. Other orders
 * have no entry: their invoice says what is owed.
 *
 * @param array $orders erp_overdue_orders()
 * @return array order id => minor units
 */
function erp_exchange_orders_asked($orders)
{
    $asked = array();

    foreach ((array) $orders as $order) {
        if (((string) ($order['follows_kind'] ?? '') === 'exchange') && ((int) $order['paid_at'] > 0)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
            $asked[(int) $order['id']] = pg_order_short_asked($order);
        }
    }

    return $asked;
}

/**
 * Open documents with those of exchange orders open by what their buyers
 * still owe. Pure.
 *
 * @param array $rows  documents with order_id and open; open_base where it is there
 * @param array $asked erp_exchange_orders_asked()
 * @return array the same rows
 */
function erp_exchange_documents_asked($rows, array $asked)
{
    foreach ($rows as $key => $row) {
        if (isset($asked[(int) ($row['order_id'] ?? 0)])) {
            $rows[$key] = erp_overdue_document_at_most($row, $asked[(int) $row['order_id']]);
        }
    }

    return $rows;
}

/**
 * What comes off an exchange order's invoice, beside what is booked on it, so
 * that its buyer owes the difference from the day the order was made. What is
 * booked later is first the return's own money, moved to this invoice: it is
 * taken off here again, not counted twice. Pure.
 *
 * @param int    $total  the invoice's total
 * @param int    $rest   what the buyer still owes of it
 * @param string $day    Y-m-d, the day the order was made
 * @param array  $booked [['date' => Y-m-d, 'amount' => minor units], ...]
 * @return array rows as $booked; one below zero adds to what is owed
 */
function erp_exchange_invoice_reductions($total, $rest, $day, array $booked)
{
    $left = max(0, (int) $total - (int) $rest);

    if ($left <= 0) {
        return array();
    }

    $rows = array(array('date' => (string) $day, 'amount' => $left));
    usort($booked, function ($a, $b) {
        return strcmp((string) $a['date'], (string) $b['date']);
    });

    foreach ($booked as $row) {
        $same = min($left, max(0, (int) $row['amount']));

        if ($same > 0) {
            $rows[] = array('date' => max((string) $row['date'], (string) $day), 'amount' => -$same);
            $left -= $same;
        }
    }

    return $rows;
}
