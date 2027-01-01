<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - closing invoices with the money that came in for them.
 *
 * The money movement is not here. A receipt has already credited the account and
 * lowered the balance; what this adds is the allocation - that receipt paid this
 * invoice. Keeping the two apart is the whole point: posting a ledger entry for
 * a settlement would count the same money a second time and the balance would
 * drift away from the till by exactly the amount that was collected.
 *
 * Nothing here matches anything automatically. Paying off the oldest open
 * invoice first is the obvious guess and it is wrong often enough to matter: a
 * customer who paid a specific invoice and finds a different one marked closed
 * cannot reconcile with you, and the correction costs more than the entry saved.
 * The allocation is always somebody's decision.
 *
 * The one allocation nobody decides is the gift card. The part of an order paid
 * with one was paid when the order was placed, against this order and no
 * other, so the invoice raised for it arrives already settled by that amount
 * (erp_settle_gift_card). It is still money in: the customer's account is
 * credited, so the balance shows what is actually left to collect.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

/**
 * The words for the stored invoice statuses, shared by every screen that
 * shows one.
 *
 * @return array  status code => translated label
 */
function erp_invoice_status_labels()
{
    return array(
        'draft' => lang('Draft'),
        'issued' => lang('Issued'),
        'partially_paid' => lang('Partly paid'),
        'paid' => lang('Paid'),
        'cancelled' => lang('Cancelled'),
    );
}

/**
 * The Direction cell of the invoice list: a return says so beside its
 * direction, on the screen and in the list's Excel file. Its total is written
 * without a sign, as the document has it, so the word tells it from a sale.
 *
 * @param string $direction  the direction in words
 * @param string $doc_type   erp_invoices.doc_type
 * @return string HTML
 */
function erp_invoice_direction_html($direction, $doc_type)
{
    return h($direction) . (((string) $doc_type === 'return') ? ' ' . pg_pill(lang('Return'), 'warning') : '');
}

/**
 * One invoice status in words; an unknown code is returned as it is.
 *
 * @param string $status
 * @return string
 */
function erp_invoice_status_label($status)
{
    $labels = erp_invoice_status_labels();

    return $labels[(string) $status] ?? (string) $status;
}

/**
 * What is still to be collected on an invoice.
 *
 * Two things reduce it, and they are not the same thing: money that came in
 * (settlements) and goods that went back (returns). Both stop it being
 * collectable, so both count here. The status is worked out somewhere else
 * (erp_invoice_refresh_paid) and measures the money against the same figure,
 * so the two never disagree about whether anything is left to collect.
 *
 * A return document has nothing to collect against it; it is the credit.
 * Neither has a draft, which is not a document yet.
 *
 * @param array|int $invoice   Invoice row (needs id), or its id
 * @param int|null  $returned  What its returns give back, for a caller that
 *                             has read it for many invoices at once
 *                             (erp_invoices_returned_totals()); null reads it
 * @return int  Kurus. Never negative: an over-covered invoice reads as closed.
 */
function erp_invoice_open_amount($invoice, $returned = null)
{
    if (!is_array($invoice)) {
        $invoice = db_item("SELECT id, doc_type, grand_total, paid_total, status FROM erp_invoices
            WHERE id = '" . (int) $invoice . "' LIMIT 1");
    }

    if (!is_array($invoice)) {
        return 0;
    }

    // A draft is not a document yet: nothing is owed on it until it is
    // issued, so no money may close it.
    if (in_array((string) $invoice['status'], array('cancelled', 'draft'), true)) {
        return 0;
    }

    if (isset($invoice['doc_type']) && ((string) $invoice['doc_type'] === 'return')) {
        return 0;
    }

    $open = (int) $invoice['grand_total']
        - (int) $invoice['paid_total']
        - (($returned === null) ? erp_invoice_returned_total((int) ($invoice['id'] ?? 0)) : (int) $returned);

    return ($open > 0) ? $open : 0;
}

/**
 * What the returns of several invoices give back, with one query for all of
 * them: erp_invoice_returned_total() for a list.
 *
 * @param array $invoices  Invoice rows (each needs id)
 * @return array  Invoice id => kurus; an invoice with no live return is not in it
 */
function erp_invoices_returned_totals($invoices)
{
    $ids = array();
    foreach ((array) $invoices as $invoice) {
        $ids[(int) $invoice['id']] = (int) $invoice['id'];
    }
    unset($ids[0]);

    if (empty($ids)) {
        return array();
    }

    $totals = array();
    foreach ((array) db_items("SELECT parent_invoice_id, SUM(grand_total) AS returned FROM erp_invoices
        WHERE parent_invoice_id IN (" . implode(',', $ids) . ")
          AND doc_type = 'return'
          AND status <> 'cancelled'
        GROUP BY parent_invoice_id") as $row) {
        $totals[(int) $row['parent_invoice_id']] = (int) $row['returned'];
    }

    return $totals;
}

/**
 * Whether a stored date column holds no date.
 *
 * @param mixed $date
 * @return bool
 */
function erp_invoice_date_empty($date)
{
    $date = (string) $date;

    return ($date === '') || ($date === '0000-00-00');
}

/**
 * The payment date an invoice should store after its paid figure was worked
 * out again, or '' when the stored one stays.
 *
 * The day the invoice was paid off is the day of the receipt that closed it,
 * filled in only when the document does not already state one. An invoice
 * that is no longer paid (its closing receipt was cancelled) loses a date
 * that a receipt gave it, so the receipt that closes it next dates it again;
 * kept, the cancelled receipt's date would stay on the document, the API and
 * the e-document for good. An internet sale keeps its date, which the gateway
 * gave and no receipt did. A cancelled or draft invoice keeps its status, so
 * there only an invoice left with no money at all loses its date.
 *
 * @param string $status            The status just worked out
 * @param int    $paid              The allocated total, minor units
 * @param string $stored            The stored payment_date
 * @param int    $is_internet_sale
 * @param string $closing_date      The latest allocation's doc_date ('' when not looked up)
 * @return string  'Y-m-d', '0000-00-00' to clear it, or '' to keep the stored one
 */
function erp_invoice_payment_date_next($status, $paid, $stored, $is_internet_sale, $closing_date)
{
    $status = (string) $status;

    if ($status === 'paid') {
        if (erp_invoice_date_empty($stored) && !erp_invoice_date_empty($closing_date)) {
            return (string) $closing_date;
        }

        return '';
    }

    if (((int) $is_internet_sale !== 0) || erp_invoice_date_empty($stored)) {
        return '';
    }

    $unpaid = (($status === 'issued') || ($status === 'partially_paid'));

    if ($unpaid || ((int) $paid <= 0)) {
        return '0000-00-00';
    }

    return '';
}

/**
 * The status an issued invoice has with this much allocated to it. Pure.
 *
 * An invoice of 0 (a guarantee repair, a part given free) owes nothing, so it
 * is paid without any money. One whose due came down to 0 by a return is not
 * that: it is told apart by its own total, and only money makes it paid.
 *
 * @param int      $paid  the allocated total, minor units
 * @param int      $due   the invoice's total less what was returned against it
 * @param int|null $total the invoice's own total; null when it is not 0
 * @return string issued, partially_paid or paid
 */
function erp_invoice_paid_status($paid, $due, $total = null)
{
    if ((int) $paid <= 0) {
        return (($total !== null) && ((int) $total === 0)) ? 'paid' : 'issued';
    }

    return ((int) $paid >= (int) $due) ? 'paid' : 'partially_paid';
}

/**
 * The status and payment date an invoice is issued with, before any money.
 * One of 0 is paid from its issue, on its own date unless it states another;
 * no receipt is written for it. Any other keeps the date it came with. Pure.
 *
 * @param int    $total        The invoice's total, minor units
 * @param string $issue_date   'Y-m-d'
 * @param string $payment_date The date the document states, '0000-00-00' for none
 * @return array status, payment_date
 */
function erp_invoice_issue_state($total, $issue_date, $payment_date)
{
    $status = erp_invoice_paid_status(0, (int) $total, (int) $total);

    if (($status === 'paid') && erp_invoice_date_empty($payment_date)) {
        $payment_date = $issue_date;
    }

    return array('status' => $status, 'payment_date' => (string) $payment_date);
}

/**
 * The update that marks the issued invoices of 0 paid. An invoice a return
 * brought down to 0 keeps its own total, so it is not among them. Pure.
 *
 * @param int $now Unix time
 * @return string
 */
function erp_zero_invoices_settle_sql($now)
{
    return "UPDATE erp_invoices
        SET status = 'paid',
            payment_date = CASE WHEN payment_date = '0000-00-00' THEN issue_date ELSE payment_date END,
            updated_at = '" . (int) $now . "'
        WHERE doc_type = 'invoice' AND status = 'issued' AND grand_total = 0";
}

/**
 * Mark paid the invoices of 0 that are stored as issued. Run by the daily
 * overdue job. No payment was made, so no paid event is announced.
 *
 * @return int how many were changed
 */
function erp_zero_invoices_settle()
{
    if (erp_query(erp_zero_invoices_settle_sql(time())) === false) {
        return 0;
    }

    return max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * Whether a change of status leaves an invoice asking for money it had, so
 * that its order waits for the payment again. An invoice returned in full
 * asks for nothing, whatever is allocated to it, and a cancelled or draft one
 * is not waiting to be paid. Pure.
 *
 * @param string $before the stored status
 * @param string $after  the status just worked out
 * @param int    $due    the invoice's total less what was returned against it
 * @return bool
 */
function erp_invoice_stops_being_paid($before, $after, $due)
{
    return ((string) $before === 'paid')
        && in_array((string) $after, array('issued', 'partially_paid'), true)
        && ((int) $due > 0);
}

/**
 * The buyer's own money on the invoice of an exchange order now. An order a
 * return paid a part of stands on an invoice of its own.
 *
 * @param int $invoice_id
 * @return int 0 for the invoice of any other order, or of several
 */
function erp_invoice_exchange_received($invoice_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    if (!pg_order_exchange_received_ready()) {
        return 0;
    }

    $invoice = db_item("SELECT id, order_id FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");
    $orders = is_array($invoice) ? erp_invoice_orders($invoice) : array();

    return (count($orders) === 1) ? pg_order_exchange_received($orders[0]) : 0;
}

/**
 * Work the paid figure out again from the allocations, and set the status to match.
 *
 * Derived rather than incremented, like the balances: a counter that is only ever
 * added to drifts, and once it has drifted there is nothing left to check it
 * against.
 *
 * The money is measured against what the invoice still asks for, which is its
 * total less what has been returned against it - the same figure
 * erp_invoice_open_amount() works from. Measured against the full total, an
 * invoice with a partial return could never be paid: the receipt screen would
 * refuse the missing kurus as "already closed" while the status sat at
 * partially_paid. Only money makes such an invoice paid, though: one that
 * was returned in full and never collected on stays issued, because nothing
 * was collected on it. An invoice whose own total is 0 needs none
 * (erp_invoice_paid_status()).
 *
 * Called after a settlement moves and after a return is raised or cancelled,
 * since both change the answer.
 *
 * A cancelled or draft invoice keeps its status - neither is waiting to be paid.
 *
 * Every order the invoice stands for follows it: all of them are paid with
 * the invoice and none by a part of it, and all wait again once it is short.
 * One of several orders whose lines all went back is left as it was, as its
 * own invoice would leave it: the money of the others does not pay it, and it
 * waits for none of what the invoice is short of.
 *
 * The order of an exchange follows the buyer's own money on the invoice
 * instead of its status, which the return's part keeps open
 * (pg_order_exchange_follows_invoice()).
 *
 * @param int      $invoice_id
 * @param int|null $exchange_before erp_invoice_exchange_received() before a
 *                                  settlement moved
 * @return bool
 */
function erp_invoice_refresh_paid($invoice_id, $exchange_before = null)
{
    $invoice_id = (int) $invoice_id;

    $invoice = db_item("SELECT grand_total, status, order_id, payment_date, is_internet_sale FROM erp_invoices
        WHERE id = '" . $invoice_id . "' LIMIT 1");

    // Money on a line of an opening balance has no invoice to work out.
    if (!is_array($invoice)) {
        return ($invoice_id === 0);
    }

    $paid = (int) db_value("SELECT " . pg_erp_settled_sql("e.invoice_id = '" . $invoice_id . "'"));

    $status = (string) $invoice['status'];

    $due = (int) $invoice['grand_total'] - erp_invoice_returned_total($invoice_id);

    if (($status !== 'cancelled') && ($status !== 'draft')) {
        $status = erp_invoice_paid_status($paid, $due, (int) $invoice['grand_total']);

        // What the e-document was issued lower for is no payment: an invoice
        // with that alone is as unpaid as before it.
        if ($status === 'partially_paid') {
            $lowered = (int) db_value("SELECT COALESCE(SUM(s.amount), 0)
                FROM " . pg_erp_settlements_sql("e.invoice_id = '" . $invoice_id . "'") . " s
                INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id
                WHERE t.doc_type = 'remainder' AND t.created_by = 0");
            $status = ($lowered === $paid) ? 'issued' : $status;
        }
    }

    $closing_date = '';
    if (($status === 'paid') && erp_invoice_date_empty($invoice['payment_date'] ?? '')) {
        $closing_date = (string) db_value("SELECT COALESCE(MAX(s.last_date), '') FROM "
            . pg_erp_settlements_sql("e.invoice_id = '" . $invoice_id . "'") . " s");

        // No receipt closes an invoice of 0: its own date is the day.
        if ((int) $invoice['grand_total'] === 0) {
            $closing_date = (string) db_value("SELECT issue_date FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");
        }
    }

    $payment_date = erp_invoice_payment_date_next($status, $paid,
        (string) ($invoice['payment_date'] ?? ''), (int) ($invoice['is_internet_sale'] ?? 0), $closing_date);

    $updated = (erp_query("UPDATE erp_invoices
        SET paid_total = '" . $paid . "',
            status = '" . escape($status) . "',
            " . (($payment_date !== '') ? "payment_date = '" . escape($payment_date) . "'," : '') . "
            updated_at = '" . time() . "'
        WHERE id = '" . $invoice_id . "'") !== false);

    // Paid is a moment worth announcing once: when the status arrives there,
    // not on every refresh that finds it still there.
    if ($updated && ($status === 'paid') && ((string) $invoice['status'] !== 'paid')) {
        erp_event_invoice($invoice_id, 'erp.invoice.paid');

        // The contact of a sales invoice's account becomes a customer
        // (first and last touch of the visitor journey).
        if (function_exists('pg_lead_became_invoice')) {
            pg_lead_became_invoice($invoice_id);
        }
    }

    if ($updated) {
        $orders = erp_invoice_orders(array('id' => $invoice_id) + $invoice);

        if ((count($orders) > 1) && (($status === 'paid') || erp_invoice_stops_being_paid((string) $invoice['status'], $status, $due))) {
            $orders = array_diff($orders, erp_invoice_orders_given_back($invoice_id));
        }

        foreach ($orders as $order_id) {
            erp_invoice_order_follows($order_id, (string) $invoice['status'], $status, $due, $exchange_before);
        }
    }

    return $updated;
}

/**
 * Has one order of an invoice follow the invoice's status.
 *
 * A receipt that settles the invoice is the confirmed payment moment for a
 * bank transfer or a card charged by hand, so the order is marked paid here,
 * through the same helper the order screen's Payment Received button uses (a
 * no-op once paid_at is set, and it logs the activity). Runs inside the
 * caller's transaction, so it rolls back with the receipt. Only an offline
 * order and a card the store charges by hand are touched: any other card order
 * already carries the gateway's date.
 *
 * @param int      $order_id
 * @param string   $before          the invoice's status before
 * @param string   $after           its status now
 * @param int      $due             what it asks for, its returns off
 * @param int|null $exchange_before erp_invoice_refresh_paid()
 * @return void
 */
function erp_invoice_order_follows($order_id, $before, $after, $due, $exchange_before)
{
    if (!in_array($after, array('cancelled', 'draft'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

        if (pg_order_exchange_follows_invoice($order_id, $exchange_before)) {
            return;
        }
    }

    if (($after === 'paid') && function_exists('pg_order_mark_paid')) {
        $order_row = db_item("SELECT payment_method, transaction_id, order_date, type FROM orders WHERE id = '" . $order_id . "' LIMIT 1");

        if (is_array($order_row) && (((string) $order_row['payment_method'] === 'Offline Payment') || pg_order_card_by_hand($order_row))) {
            pg_order_mark_paid($order_id, 0);
        }

        // A counter sale has no payment method; one left owed keeps paid_at 0,
        // and the receipt that closes its own invoice is the payment it
        // waited for.
        if (($before !== 'paid') && is_array($order_row) && pg_order_is_counter_sale($order_row)) {
            pg_order_paid_access_open($order_id);
            pg_order_paid_mail($order_id);
        }
    }

    // The way back: a cancelled receipt, a removed allocation or a bounced
    // cheque leaves the invoice short, and its order waits for the payment
    // again, whoever had marked it paid.
    if (function_exists('pg_order_unmark_paid') && erp_invoice_stops_being_paid($before, $after, $due)) {
        pg_order_unmark_paid($order_id, 0);

        // Its buyer hears of one payment, not of each time it is recorded.
        if (pg_order_is_counter_sale(db_item("SELECT type FROM orders WHERE id = '" . $order_id . "'"))) {
            pg_order_paid_mail_counter_undone($order_id, true);
        }
    }
}

/**
 * The orders that would wait for their payment again if the allocations of
 * one ledger movement were taken off, by the rule erp_invoice_refresh_paid()
 * applies, so a confirmation can name them before anything is written.
 *
 * @param int $account_txn_id
 * @return array settlement id => array('id' => order id, 'order_number' => string,
 *               and 'counter_sale' => true for one); the further orders of an
 *               invoice of several under "settlement id:order id"
 *               (erp_orders_to_wait_of())
 */
function erp_txn_orders_to_wait($account_txn_id)
{
    $exchanges = erp_txn_exchanges_to_wait($account_txn_id);
    $orders = array();

    $rows = (array) db_items("SELECT s.id, s.amount, i.id AS invoice_id, i.order_id, i.status, i.grand_total, i.paid_total
        FROM " . pg_erp_settlements_sql("e.account_txn_id = '" . (int) $account_txn_id . "'") . " s
        INNER JOIN erp_invoices i ON s.invoice_id = i.id
        WHERE i.status = 'paid'
        ORDER BY s.id ASC");
    $of = erp_invoices_orders(array_map(function ($row) {
        return array('id' => $row['invoice_id'], 'order_id' => $row['order_id']);
    }, $rows));
    $ids = $of ? array_unique(array_merge(...array_values($of))) : array();
    $paid = !$ids ? array() : array_column((array) db_items("SELECT o.id, o.order_number, o.type FROM orders o
        WHERE o.id IN (" . implode(', ', $ids) . ")
          AND ((o.payment_method = 'Offline Payment') OR (" . pg_order_card_by_hand_sql('o') . " AND (o.paid_at > o.order_date)) OR (o.type = 'local'))
          AND o.paid_at > 0
          AND o.status IN ('complete', 'exported')"), null, 'id');

    foreach ($rows as $row) {
        $due = (int) $row['grand_total'] - erp_invoice_returned_total((int) $row['invoice_id']);
        $status = erp_invoice_paid_status((int) $row['paid_total'] - (int) $row['amount'], $due);

        if (!erp_invoice_stops_being_paid((string) $row['status'], $status, $due)) {
            continue;
        }

        $kept = (count($of[(int) $row['invoice_id']]) > 1) ? erp_invoice_orders_given_back((int) $row['invoice_id']) : array();

        foreach (array_diff($of[(int) $row['invoice_id']], $kept) as $order_id) {
            if (!isset($paid[$order_id]) || isset($exchanges[$order_id])) {
                continue;
            }

            $orders[isset($orders[(int) $row['id']]) ? $row['id'] . ':' . $order_id : (int) $row['id']] = array('id' => $order_id, 'order_number' => (string) $paid[$order_id]['order_number'])
                + (((string) $paid[$order_id]['type'] === 'local') ? array('counter_sale' => true) : array());
        }
    }

    foreach ($exchanges as $order) {
        if ($order['settlement_id'] > 0) {
            $orders[$order['settlement_id']] = array('id' => $order['id'], 'order_number' => $order['order_number']);
        }
    }

    return $orders;
}

/**
 * The orders of erp_txn_orders_to_wait() that one allocation keeps paid. Pure.
 *
 * @param array $orders        erp_txn_orders_to_wait()
 * @param int   $settlement_id
 * @return array the same rows
 */
function erp_orders_to_wait_of(array $orders, $settlement_id)
{
    return array_filter($orders, function ($key) use ($settlement_id) {
        return (int) $key === (int) $settlement_id;
    }, ARRAY_FILTER_USE_KEY);
}

/**
 * The exchange orders whose invoices one ledger movement pays, with its
 * allocation where the difference would be asked for again without it.
 *
 * @param int $account_txn_id
 * @return array order id => array(id, order_number, settlement_id: 0 when the
 *               difference stays paid)
 */
function erp_txn_exchanges_to_wait($account_txn_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    if (!pg_order_exchange_received_ready()) {
        return array();
    }

    $without = pg_erp_settled_exchange_sql('o', "(e.account_txn_id <> '" . (int) $account_txn_id . "')");
    $orders = array();

    foreach ((array) db_items("SELECT s.id, o.id AS order_id, o.order_number, o.status, o.total, o.return_paid, o.follows_kind, o.gift_card_short,
            " . pg_erp_settled_exchange_sql('o') . " AS received, " . $without . " AS without
        FROM " . pg_erp_settlements_sql("e.account_txn_id = '" . (int) $account_txn_id . "'") . " s
        INNER JOIN erp_invoices i ON s.invoice_id = i.id
        INNER JOIN orders o ON " . erp_invoice_one_order_sql('i') . " = o.id
        WHERE o.follows_kind = 'exchange' AND o.return_paid > 0
        ORDER BY s.id ASC") as $row) {
        $asks = ((int) $row['gift_card_short'] === 0) && in_array((string) $row['status'], array('complete', 'exported'), true)
            && pg_order_exchange_stops_being_covered((int) $row['received'], (int) $row['without'], pg_order_exchange_difference($row));
        $orders[(int) $row['order_id']] = array('id' => (int) $row['order_id'], 'order_number' => (string) $row['order_number'], 'settlement_id' => $asks ? (int) $row['id'] : 0);
    }

    return $orders;
}

/**
 * The orders of a list that wait for their payment now: what a correction
 * really put back, for its result line.
 *
 * @param array $orders rows with id and order_number (erp_txn_orders_to_wait())
 * @return array the same rows
 */
function erp_orders_put_back(array $orders)
{
    $ids = array_filter(array_map('intval', array_column($orders, 'id')));

    if (!$ids) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    return (array) db_items("SELECT id, order_number FROM orders
        WHERE id IN (" . implode(', ', $ids) . ") AND " . (pg_order_return_paid_ready() ? "((paid_at = 0) OR ((follows_kind = 'exchange') AND (gift_card_short > 0)))" : 'paid_at = 0') . "
        ORDER BY id ASC");
}

/**
 * The sentence that names the orders a correction puts back to waiting for
 * their payment, as HTML; '' without an order.
 *
 * @param array     $orders   rows with id and order_number
 * @param bool      $done     true for the result, whose numbers lead to the
 *                            orders; false for the question asked before
 * @param bool|null $can_open whether the viewer may open an order
 *                            (erp_order_link_html())
 * @return string
 */
function erp_orders_waiting_text(array $orders, $done, $can_open = null)
{
    $numbers = array();

    foreach ($orders as $order) {
        $numbers[(int) $order['id']] = erp_order_link_html((int) $order['id'], (string) $order['order_number'], true, '', $done ? $can_open : false);
    }

    if (!$numbers) {
        return '';
    }

    $vars = array(implode(', ', $numbers));

    if ($done) {
        return (count($numbers) === 1)
            ? lang(array('string' => 'Order {var:1} waits for its payment again.', 'vars' => $vars))
            : lang(array('string' => 'Orders {var:1} wait for their payment again.', 'vars' => $vars));
    }

    // No reminder went out for a sale paid at the till.
    $reminded = array_filter(array_column($orders, 'counter_sale')) ? ' ' . lang('Its buyer can be sent overdue reminders again.') : '';

    return ((count($numbers) === 1)
        ? lang(array('string' => 'Order {var:1} is marked paid and will wait for its payment again.', 'vars' => $vars))
        : lang(array('string' => 'Orders {var:1} are marked paid and will wait for their payment again.', 'vars' => $vars))) . $reminded;
}

/**
 * "The money was not taken": a counter sale whose cashier pressed "Paid now"
 * by mistake is owed again. It has no receipt to cancel, so orders.paid_at
 * goes back to 0 here, only while the invoice is open and no money stands on
 * it. The invoice is locked first, so a receipt being recorded at the same
 * moment either stands already or finds the sale owed.
 *
 * @param int $invoice_id
 * @return bool whether this call put it back; a second one changes nothing
 */
function erp_counter_payment_not_taken($invoice_id)
{
    $invoice_id = (int) $invoice_id;
    $sale = db_item("SELECT o.id, o.order_number FROM erp_invoices i INNER JOIN orders o ON o.erp_invoice_id = i.id
        WHERE i.id = '" . $invoice_id . "' AND o.type = 'local' LIMIT 1");

    if (!is_array($sale) || !erp_tx_begin()) {
        return false;
    }

    $order_id = (int) $sale['id'];
    $before = pg_audit_fetch('orders', $order_id);
    $done = erp_lock_rows('erp_invoices', array($invoice_id))
        && (erp_query("UPDATE orders SET paid_at = 0, " . pg_order_touch_sql() . "
            WHERE id = '" . $order_id . "' AND type = 'local' AND paid_at > 0
                AND EXISTS (SELECT 1 FROM erp_invoices i WHERE i.id = '" . $invoice_id . "' AND i.status = 'issued')
                AND " . pg_erp_settled_sql("e.invoice_id = '" . $invoice_id . "'") . " = 0") !== false)
        && (mysqli_affected_rows(db::$con) === 1)
        // The payment date the sale gave its invoice goes with it.
        && erp_invoice_refresh_paid($invoice_id);

    if ($done) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
        pg_order_payment_taken_back_keep($order_id);
    }

    if (!$done || !erp_tx_commit()) {
        erp_tx_rollback();

        return false;
    }

    log_activity(pg_log_lang(array(
        'string' => 'Order (#{var:1}) waits for its payment: the money was not taken at the counter.',
        'vars' => array((string) $sale['order_number']),
    )), $_SESSION['sessionusername'] ?? '');
    pg_audit_record('update', 'orders', $order_id, $before);

    return true;
}

/**
 * Tie a movement on an account to an invoice.
 *
 * Called from inside the caller's transaction - it neither opens nor commits
 * one, because an allocation that survives the receipt it belongs to is worse
 * than no allocation at all.
 *
 * Re-allocating the same movement to the same invoice replaces the earlier
 * figure rather than adding to it, so a corrected entry does not quietly pay
 * the invoice twice. How it is written: erp_settlement_write().
 *
 * @param array $data  invoice_id, account_txn_id, account_id, amount (kurus),
 *                     amount_base, doc_date, created_by
 * @return bool
 */
function erp_settle($data)
{
    $invoice_id = (int) ($data['invoice_id'] ?? 0);
    $txn_id = (int) ($data['account_txn_id'] ?? 0);
    $amount = (int) ($data['amount'] ?? 0);

    if (($invoice_id <= 0) || ($txn_id <= 0) || ($amount <= 0)) {
        return false;
    }

    return erp_settlement_write($data, $amount, (int) ($data['amount_base'] ?? $amount));
}

/**
 * Bring what one movement has on one invoice to a figure: the only writer of
 * erp_settlements, and the one place that asks the period lock for it. Both
 * figures are what is to stand afterwards, 0 and 0 for nothing.
 *
 * A row whose day is closed is never rewritten. The difference to what stands
 * goes on a row of the first open day (changed_on, its doc_date the same day),
 * so every figure up to the lock date stays what was filed. There is one such
 * row a day; while its day is open it takes further changes, and it goes when
 * they come to nothing. An allocation whose own day is open is corrected in
 * place, and goes when nothing is left of it.
 *
 * A new one is dated the receipt's day, or the first open day when that one is
 * closed: the receipt was filed as money no invoice had taken.
 *
 * The money is on an invoice or on a line of the account's opening balance
 * (opening_txn_id, erp_opening_lines.php), on exactly one of them; anything
 * else is refused.
 *
 * Runs inside the caller's transaction, under the invoice's lock, a line's
 * under the account's, and works the invoice out again
 * (erp_invoice_refresh_paid()).
 *
 * @param array $data        invoice_id or opening_txn_id, account_txn_id, account_id, doc_date, created_by
 * @param int   $amount      the invoice's currency
 * @param int   $amount_base
 * @return bool
 */
function erp_settlement_write($data, $amount, $amount_base)
{
    $invoice_id = (int) ($data['invoice_id'] ?? 0);
    $opening_id = (int) ($data['opening_txn_id'] ?? 0);
    $txn_id = (int) $data['account_txn_id'];

    if (($invoice_id > 0) === ($opening_id > 0)) {
        return false;
    }

    $rows = (array) db_items("SELECT * FROM erp_settlements
        WHERE " . (($opening_id > 0) ? "opening_txn_id = '" . $opening_id . "'" : "invoice_id = '" . $invoice_id . "'") . " AND account_txn_id = '" . $txn_id . "'
        ORDER BY doc_date ASC, id ASC");
    $last = end($rows);
    $change = (int) $amount - (int) array_sum(array_column($rows, 'amount'));
    $change_base = (int) $amount_base - (int) array_sum(array_column($rows, 'amount_base'));
    $closed = is_array($last) && erp_locked((string) $last['doc_date']);

    if (($change === 0) && ($change_base === 0)) {
        return erp_invoice_refresh_paid($invoice_id);
    }

    $exchange_before = erp_invoice_exchange_received($invoice_id);

    if (is_array($last) && !$closed) {
        $left = (int) $last['amount'] + $change;
        $left_base = (int) $last['amount_base'] + $change_base;
        $written = erp_query((($left === 0) && ($left_base === 0))
            ? "DELETE FROM erp_settlements WHERE id = '" . (int) $last['id'] . "'"
            : "UPDATE erp_settlements SET amount = '" . $left . "', amount_base = '" . $left_base . "' WHERE id = '" . (int) $last['id'] . "'");
    } elseif ($closed && !pg_schema_has('erp_settlements', 'changed_on')) {
        // Before the software update has run there is nowhere to keep it.
        erp_lock_refused(erp_lock_refusal((string) $last['doc_date']));

        return false;
    } else {
        $day = erp_fx_open_day((string) ($closed ? $last['doc_date'] : ($data['doc_date'] ?? date('Y-m-d'))));
        $written = erp_query("INSERT INTO erp_settlements SET
            invoice_id = '" . $invoice_id . "'," . (($opening_id > 0) ? "
            opening_txn_id = '" . $opening_id . "'," : '') . "
            account_txn_id = '" . $txn_id . "',
            account_id = '" . (int) ($closed ? $last['account_id'] : ($data['account_id'] ?? 0)) . "',
            doc_date = '" . escape($day) . "',
            " . ($closed ? "changed_on = '" . escape($day) . "'," : '') . "
            amount = '" . $change . "',
            amount_base = '" . $change_base . "',
            created_by = '" . (int) ($data['created_by'] ?? 0) . "',
            created_at = '" . time() . "'");
    }

    // A part of a deposit moves from the deposits to the ordinary money.
    erp_fx_positions_allocated($txn_id, $change, is_array($last) ? (int) ($closed ? $rows[0]['created_at'] : $last['created_at']) : 0, is_array($last) && !$closed, (int) ($data['created_by'] ?? 0));

    return ($written !== false) && erp_invoice_refresh_paid($invoice_id, $exchange_before);
}

/**
 * Settle the part of an invoice that was paid with a gift card.
 *
 * Called from inside the transaction that raises the invoice. The gift card is
 * money the shop already holds, so nothing moves through a till; what happens
 * is a credit on the customer's account, of kind collection, and the allocation
 * of that credit to the invoice. Without the credit the account would carry the
 * gift card amount as owed forever; without the allocation the invoice would
 * stay open for money that was paid before it was raised.
 *
 * The movement is marked doc_type gift_card so a cancellation can find and
 * reverse it, and so the receipt screens can tell it from money somebody
 * collected.
 *
 * The amount is in the invoice's currency: the home one, or the currency an
 * order was charged in, with its rate (currency, exchange_rate,
 * exchange_rate_date, exchange_rate_source), so the credit and the invoice
 * convert alike.
 *
 * @param array $data  invoice_id, account_id, amount (kurus), doc_date,
 *                     description, created_by; optional currency,
 *                     exchange_rate, exchange_rate_date, exchange_rate_source
 * @return bool
 */
function erp_settle_gift_card($data)
{
    $invoice_id = (int) ($data['invoice_id'] ?? 0);
    $account_id = (int) ($data['account_id'] ?? 0);
    $amount = (int) ($data['amount'] ?? 0);

    if (($invoice_id <= 0) || ($account_id <= 0) || ($amount <= 0)) {
        return false;
    }

    $doc_date = (string) ($data['doc_date'] ?? date('Y-m-d'));
    $base = erp_base_currency();
    $currency = strtoupper(trim((string) ($data['currency'] ?? $base)));
    $foreign = ($currency !== $base);
    $exchange_rate = $foreign ? (float) ($data['exchange_rate'] ?? 0) : 1.0;

    if ($foreign && ($exchange_rate <= 0)) {
        return false;
    }

    $amount_base = $foreign ? erp_home_allocation_read($invoice_id, $amount, $exchange_rate)['base'] : $amount;

    $txn_id = erp_account_post(array(
        'account_id' => $account_id,
        'doc_date' => $doc_date,
        'kind' => 'collection',
        'direction' => 'credit',
        'amount' => $amount,
        'currency' => $currency,
        'exchange_rate' => $exchange_rate,
        'exchange_rate_date' => (string) ($data['exchange_rate_date'] ?? $doc_date),
        'exchange_rate_source' => $foreign ? (string) ($data['exchange_rate_source'] ?? '') : 'base',
        'amount_base' => $amount_base,
        'doc_type' => 'gift_card',
        'doc_id' => $invoice_id,
        'description' => (string) ($data['description'] ?? ''),
        'created_by' => (int) ($data['created_by'] ?? 0),
    ));

    if ($txn_id === false) {
        return false;
    }

    return erp_settle(array(
        'invoice_id' => $invoice_id,
        'account_txn_id' => $txn_id,
        'account_id' => $account_id,
        'amount' => $amount,
        'amount_base' => $amount_base,
        'doc_date' => $doc_date,
        'created_by' => (int) ($data['created_by'] ?? 0),
    ));
}

/**
 * How much of a credit an entry takes back, with its base value. Never more
 * than what is left of it; taking all of it takes all of its base value, so
 * no rounding stays behind. Pure.
 *
 * @param int   $wanted    minor units of the credit's currency
 * @param int   $left      what is left of the credit
 * @param int   $left_base its base value
 * @param float $rate
 * @return array amount, base
 */
function erp_credit_take($wanted, $left, $left_base, $rate)
{
    $amount = max(0, min((int) $wanted, (int) $left));

    if ($amount === 0) {
        return array('amount' => 0, 'base' => 0);
    }

    if ($amount === (int) $left) {
        return array('amount' => $amount, 'base' => max(0, (int) $left_base));
    }

    return array('amount' => $amount, 'base' => max(0, min((int) $left_base, erp_home_value($amount, (float) $rate, array((int) $left_base)))));
}

/**
 * How much of a refund's payment money goes on the account: what was given as
 * store credit and is not on it yet, up to the order's money that is still
 * there. A payment nobody recorded put no credit on the account, so there is
 * nothing to turn round until its receipt is recorded. Pure.
 *
 * @param int $given    payment money given as store credit
 * @param int $posted   the part of it the account already carries
 * @param int $received the order's receipts
 * @param int $paid_out the order's payments back to the customer
 * @return int
 */
function erp_store_credit_payment_due($given, $posted, $received, $paid_out)
{
    return max(0, min((int) $given - (int) $posted, (int) $received - (int) $paid_out - (int) $posted));
}

/**
 * The gift card credits of an invoice with what is left of each: the credit
 * less what refunds given as store credit took back of it. Those entries name
 * the invoice or a return of it, a cancelled return included.
 *
 * @param int $invoice_id
 * @return array ledger rows with left and left_base
 */
function erp_gift_card_credits($invoice_id)
{
    $invoice_id = (int) $invoice_id;

    $credits = (array) db_items("SELECT id, account_id, doc_date, amount, currency, exchange_rate,
            exchange_rate_date, exchange_rate_source, amount_base, description
        FROM erp_account_transactions
        WHERE doc_type = 'gift_card' AND doc_id = '" . $invoice_id . "' AND direction = 'credit'
        ORDER BY id ASC");

    if (empty($credits)) {
        return array();
    }

    $back = db_item("SELECT COALESCE(SUM(amount), 0) AS amount, COALESCE(SUM(amount_base), 0) AS base
        FROM erp_account_transactions
        WHERE doc_type = 'gift_card' AND direction = 'debit'
          AND doc_id IN (SELECT id FROM erp_invoices WHERE id = '" . $invoice_id . "' OR parent_invoice_id = '" . $invoice_id . "')");
    $amount = (int) ($back['amount'] ?? 0);
    $base = (int) ($back['base'] ?? 0);

    foreach ($credits as $key => $credit) {
        $taken = min($amount, (int) $credit['amount']);
        $taken_base = min($base, (int) $credit['amount_base']);
        $credits[$key]['left'] = (int) $credit['amount'] - $taken;
        $credits[$key]['left_base'] = (int) $credit['amount_base'] - $taken_base;
        $amount -= $taken;
        $base -= $taken_base;
    }

    return $credits;
}

/**
 * The payment money of an order that refunds turned into store credit, as the
 * account carries it: doc_type store_credit on any of the order's documents,
 * store_credit_order on the order itself (erp_store_credit_order_given()),
 * whose exchange difference counts in the base value alone.
 *
 * @param int $order_id
 * @param int $account_id only what this account carries, 0 for all
 * @return array amount (the order's currency), base (the differences in it),
 *               difference (the exchange differences alone, above 0: a debit),
 *               withdrawn (one was taken back and none stands). One taken back
 *               is in none of the figures
 */
function erp_store_credit_posted($order_id, $account_id = 0)
{
    $order_id = (int) $order_id;
    $row = ($order_id > 0) ? db_item("SELECT
            COALESCE(SUM(CASE WHEN t.kind = 'fx_diff' THEN 0 ELSE t.amount END), 0) AS amount,
            COALESCE(SUM(CASE WHEN t.direction = 'debit' THEN t.amount_base ELSE -t.amount_base END), 0) AS base,
            COALESCE(SUM(CASE WHEN t.kind <> 'fx_diff' THEN 0 WHEN t.direction = 'debit' THEN t.amount_base ELSE -t.amount_base END), 0) AS difference
        FROM erp_account_transactions t
        LEFT JOIN erp_account_transactions r ON t.kind = 'fx_diff' AND r.kind = 'fx_diff' AND r.doc_type = 'cancel' AND r.doc_id = t.id
        WHERE ((t.doc_type = 'store_credit' AND t.direction = 'debit' AND t.doc_id IN (" . erp_order_documents_in($order_id) . "))
            OR (t.doc_type = 'store_credit_order' AND t.doc_id = '" . $order_id . "' AND r.id IS NULL))"
          . (((int) $account_id > 0) ? " AND t.account_id = '" . (int) $account_id . "'" : '')) : null;

    return array('amount' => (int) ($row['amount'] ?? 0), 'base' => (int) ($row['base'] ?? 0),
        'difference' => (int) ($row['difference'] ?? 0),
        'withdrawn' => ($order_id > 0) && ((int) ($row['difference'] ?? 0) === 0) && ((int) db_value("SELECT COUNT(*) FROM erp_account_transactions d
            INNER JOIN erp_account_transactions r ON r.kind = 'fx_diff' AND r.doc_type = 'cancel' AND r.doc_id = d.id
            WHERE d.kind = 'fx_diff' AND d.doc_type = 'store_credit_order' AND d.doc_id = '" . $order_id . "'") > 0));
}

/**
 * Take back the exchange difference of an order given back as store credit
 * when one of the order's receipts or payments back is withdrawn: it was
 * worked out with that money. The receipt recorded in its place brings a new
 * one (erp_store_credit_catch_up()). Runs inside the caller's transaction.
 *
 * @param int    $ledger_id   the withdrawn movement's ledger row
 * @param int    $created_by
 * @param string $left        erp_fx_reverse_entries()
 * @return bool
 */
function erp_store_credit_withdraw_difference($ledger_id, $created_by, $left)
{
    if (!erp_overdue_column_exists('erp_cash_transactions', 'order_id')) {
        return true;
    }

    $order_id = (int) db_value("SELECT c.order_id FROM erp_account_transactions t
        INNER JOIN erp_cash_transactions c ON c.id = t.doc_id
        WHERE t.id = '" . (int) $ledger_id . "' AND t.doc_type IN ('collection', 'payment') LIMIT 1");

    return ($order_id <= 0) || erp_fx_reverse_entries('store_credit_order', $order_id, $created_by, $left);
}

/**
 * The payment money the order's refunds gave as store credit: a return's
 * (return_credit) and a cancelled order's (credit). Read past the
 * transaction's snapshot: the refund may have been written while this request
 * waited for the account.
 *
 * @param int $order_id
 * @return int minor units of the order's currency
 */
function erp_store_credit_refunded($order_id)
{
    return (int) db_value("SELECT COALESCE(SUM(amount_cents), 0) FROM order_refunds
        WHERE order_id = '" . (int) $order_id . "' AND refund_type IN ('return_credit', 'credit') LOCK IN SHARE MODE");
}

/**
 * The money of one order as the ERP recorded it: its receipts, allocated to
 * the invoice or recorded for the order, and the payments back. The one
 * reader of the order card's Refund step and of a refund given as store
 * credit. The gift card part is not in it. The receipts of an invoice of
 * several orders are all in it, whichever of them is asked for: what of them
 * is one order's says erp_order_money_own_rows().
 *
 * @param array $invoice   id, order_id, currency, exchange_rate
 * @param int   $order_id
 * @return array receipts, refunds: rows with doc_date, amount, amount_base,
 *               currency (erp_order_flow_money_currency()), exchange_rate and
 *               payment_method, a receipt's '' or null for no till row
 */
function erp_order_money_rows($invoice, $order_id)
{
    $invoice_id = (int) $invoice['id'];
    $order_id = (int) $order_id;
    $not_reversed = "NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id)";

    $receipts = (array) db_items("SELECT s.doc_date, s.amount, s.amount_base,
            COALESCE(t.currency, '" . escape((string) $invoice['currency']) . "') AS currency,
            COALESCE(t.exchange_rate, '" . escape((string) $invoice['exchange_rate']) . "') AS exchange_rate,
            (SELECT m.payment_method FROM erp_cash_transactions m WHERE m.id = t.doc_id AND t.doc_type = 'collection') AS payment_method
        FROM " . pg_erp_settlements_sql("e.invoice_id = '" . $invoice_id . "'") . " s
        LEFT JOIN erp_account_transactions t ON s.account_txn_id = t.id
        WHERE (t.id IS NULL OR t.doc_type <> 'gift_card')");

    $refunds = array();

    if (erp_overdue_column_exists('erp_cash_transactions', 'order_id')) {
        // Less what of them has gone to other invoices: money a return left
        // here and somebody put on a later invoice is not owed back again.
        $receipts = array_merge($receipts, erp_cash_rounding_exact_rows((array) db_items("SELECT c.id, c.doc_date, c.currency, c.exchange_rate, c.payment_method,
                c.amount - " . pg_erp_settled_sql(pg_erp_settled_receipt_sql('c.id')) . " AS amount,
                c.amount_base - " . pg_erp_settled_sql(pg_erp_settled_receipt_sql('c.id'), '', 'amount_base') . " AS amount_base
            FROM erp_cash_transactions c
            WHERE c.order_id = '" . $order_id . "' AND c.direction = 'in' AND c.doc_type = 'collection' AND " . $not_reversed . "
              AND " . pg_erp_settled_sql("e.invoice_id = '" . $invoice_id . "' AND " . pg_erp_settled_receipt_sql('c.id')) . " = 0")));

        $refunds = (array) db_items("SELECT c.id, c.doc_date, c.amount, c.amount_base, c.currency, c.exchange_rate, c.payment_method FROM erp_cash_transactions c
            WHERE c.order_id = '" . $order_id . "' AND c.direction = 'out' AND c.doc_type = 'payment' AND " . $not_reversed . "
            ORDER BY c.doc_date ASC, c.id ASC");
        $refunds = erp_cash_rounding_exact_rows($refunds);
    }

    foreach ($receipts as $key => $receipt) {
        $receipts[$key]['currency'] = erp_order_flow_money_currency($receipt);
    }
    foreach ($refunds as $key => $refund) {
        $refunds[$key]['currency'] = erp_order_flow_money_currency($refund);
    }

    return array('receipts' => $receipts, 'refunds' => $refunds);
}

/**
 * erp_order_money_rows() with no more of an invoice of several orders than
 * the order's own: its share of the invoice's receipts, none before the
 * invoice is paid (pg_order_erp_received_amount_sql()), and the receipts
 * recorded for the order itself, which alone have an id.
 *
 * @param array $invoice   id, order_id, currency, exchange_rate
 * @param int   $order_id
 * @return array receipts, refunds
 */
function erp_order_money_own_rows($invoice, $order_id)
{
    $rows = erp_order_money_rows($invoice, $order_id);

    if (erp_invoice_is_shared($invoice)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');
        $own = array_filter($rows['receipts'], function ($receipt) {
            return isset($receipt['id']);
        });
        $rows['receipts'] = array_merge(erp_order_money_share(array_values(array_diff_key($rows['receipts'], $own)), pg_order_erp_received($order_id)), array_values($own));
    }

    return $rows;
}

/**
 * One order's share of the receipts of an invoice of several orders: every
 * receipt pays each order in the same proportion, and the shares of a receipt
 * come to the order's money without a unit lost to rounding. Pure.
 *
 * @param array $receipts  amount, amount_base
 * @param int   $own       the order's money, in minor units
 * @return array  the receipts that have a share, with it
 */
function erp_order_money_share($receipts, $own)
{
    $all = array_sum(array_map('intval', array_column($receipts, 'amount')));
    $rows = array();
    $sum = array('amount' => 0, 'amount_base' => 0);
    $given = $sum;

    foreach (($all > 0) ? $receipts : array() as $receipt) {
        foreach (array_keys($sum) as $column) {
            $sum[$column] += (int) $receipt[$column];
            $receipt[$column] = (int) round($sum[$column] * min($all, max(0, (int) $own)) / $all) - $given[$column];
            $given[$column] += $receipt[$column];
        }

        if ($receipt['amount'] !== 0) {
            $rows[] = $receipt;
        }
    }

    return $rows;
}

/**
 * What an invoice asks for one of its orders: all of it, or of an invoice of
 * several orders that order's total.
 *
 * @param array $invoice   id, order_id, grand_total
 * @param int   $order_id
 * @return int minor units of the invoice's currency
 */
function erp_invoice_order_total($invoice, $order_id)
{
    return erp_invoice_is_shared($invoice)
        ? (int) db_value("SELECT total FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1")
        : (int) ($invoice['grand_total'] ?? 0);
}

/**
 * The order's money on the account in the invoice's currency
 * (erp_store_credit_money_count()).
 *
 * @param array $invoice  id, order_id, currency, exchange_rate, grand_total
 * @param int   $order_id
 * @return array in, out, limit, base, gap
 */
function erp_store_credit_order_money($invoice, $order_id)
{
    $rows = erp_order_money_own_rows($invoice, $order_id);
    $currency = erp_order_flow_money_currency($invoice);
    $rate = (float) $invoice['exchange_rate'];

    return erp_store_credit_money_count($rows['receipts'], $rows['refunds'], $currency, $rate, erp_invoice_order_total($invoice, $order_id), function ($code, $date) use ($currency, $rate) {
        return erp_fx_day_rate($code, $date, $currency, $rate);
    }, erp_home_step(array((int) ($invoice['grand_total_base'] ?? db_value("SELECT grand_total_base FROM erp_invoices WHERE id = '" . (int) $invoice['id'] . "' LIMIT 1")))));
}

/**
 * An order's money counted for a refund given as store credit, in the
 * invoice's currency: what came in another one counts at the rate of its own
 * day.
 *
 * The refund is written at the invoice's rate, as the return is. What the
 * rate did to the money in another currency is the gap; nothing else would
 * write it, as that money is allocated to no invoice. The gap of the money in
 * the invoice's own currency belongs to the invoice (erp_fx_post_difference())
 * or to the account at zero (erp_fx_square_settle()). Paid above the invoice,
 * only the invoice's share counts: the rest stays in the buyer's favour. Pure.
 *
 * @param array    $receipts  erp_order_money_rows()
 * @param array    $refunds
 * @param string   $currency  the invoice's
 * @param float    $rate      the invoice's
 * @param int      $total     the invoice's
 * @param callable $rate_of   (code, date) => home units per unit
 * @param int      $step      erp_home_step() of the invoice's home total
 * @return array in, out (the payments back), limit (of in, the invoice's
 *               share), base (the home value of limit less out at the
 *               invoice's rate), gap (home currency, above 0: more came in)
 */
function erp_store_credit_money_count(array $receipts, array $refunds, $currency, $rate, $total, $rate_of, $step = 1)
{
    $rate = ((float) $rate > 0) ? (float) $rate : 1.0;
    $home = function ($units) use ($rate, $step) {
        return ($step > 1) ? erp_to_step($units, $rate, $step) : (int) round($units * $rate);
    };
    $elsewhere = function ($row) use ($currency) {
        return (string) $row['currency'] !== $currency;
    };
    $others = array_filter($receipts, $elsewhere);
    $in = erp_fx_money_sum($receipts, $currency, $rate_of);
    $other = erp_fx_money_sum($others, $currency, $rate_of);
    $out = erp_fx_money_sum($refunds, $currency, $rate_of);
    $came = $in['amount'];

    if (($total > 0) && (abs($came - $total) <= $in['slack'])) {
        $came = (int) $total;
    }

    $limit = ($total > 0) ? min($came, (int) $total) : $came;
    $other_base = array_sum(array_map('intval', array_column($others, 'amount_base')));
    $base = (($total > 0) && ($came >= $total)) ? erp_to_step((int) $total, $rate, $step) : $home($in['exact']);
    $out_base = $home($out['exact']);
    $gap = 0;

    if (!empty($others) || !empty(array_filter($refunds, $elsewhere))) {
        $own_base = erp_to_step($in['amount'] - $other['amount'], $rate, $step);
        $over = min($other['amount'], $came - $limit);
        $share = ($over > 0) ? (int) pg_round_to_step(round($other_base * ($other['amount'] - $over) / $other['amount']), $step) : $other_base;
        $gap = (empty($others) ? 0 : $share - ($base - $own_base))
            - (array_sum(array_map('intval', array_column($refunds, 'amount_base'))) - $out_base);
    }

    return array('in' => $came, 'out' => $out['amount'], 'limit' => $limit, 'base' => $base - $out_base, 'gap' => $gap);
}

/**
 * What a refund given as store credit writes on the account of a standing
 * invoice: the payment money not there yet, at the invoice's rate, the last
 * of it with the rest of the home value so that the pieces add up. What the
 * rate did (erp_store_credit_money_count()) goes with that last piece, or alone
 * when a cancel took it back and the money is there again. Pure.
 *
 * @param int   $given  payment money given as store credit, in all
 * @param array $posted erp_store_credit_posted()
 * @param array $money  erp_store_credit_money_count()
 * @param float $rate   the invoice's
 * @return array amount (the invoice's currency), base, difference (home
 *               currency, above 0: a debit)
 */
function erp_store_credit_entry($given, $posted, $money, $rate)
{
    $amount = erp_store_credit_payment_due($given, $posted['amount'], $money['in'], $money['out']);
    $left = (int) $money['limit'] - (int) $money['out'] - (int) $posted['amount'];
    $take = ($amount > $left)
        ? array('amount' => $amount, 'base' => erp_home_value($amount, (float) $rate, array((int) $money['base'])))
        : erp_credit_take($amount, $left, (int) $money['base'] - ((int) $posted['base'] - (int) $posted['difference']), (float) $rate);

    return $take + array('difference' => ((($amount > 0) || !empty($posted['withdrawn'])) && ($amount >= $left)) ? (int) $money['gap'] - (int) $posted['difference'] : 0);
}

/**
 * The day the money of an order given back as store credit was settled: the
 * latest of its invoice, its receipts, its payments back and its store credit
 * entries; the first open day when that one is locked (erp_fx_open_day()).
 *
 * @param array  $invoice  id, order_id, currency, exchange_rate, issue_date
 * @param int    $order_id
 * @param string $entry    the day of the entry just written, '' for none
 * @return string  Y-m-d
 */
function erp_store_credit_settled_day($invoice, $order_id, $entry)
{
    $rows = erp_order_money_own_rows($invoice, $order_id);
    $given = (string) db_value("SELECT MAX(doc_date) FROM erp_account_transactions
        WHERE (doc_type = 'store_credit' AND direction = 'debit' AND doc_id IN (" . erp_order_documents_in($order_id) . "))"
        . (erp_invoice_is_shared($invoice) ? " OR (doc_type = 'store_credit_order' AND kind <> 'fx_diff' AND doc_id = '" . (int) $order_id . "')" : ''));

    return erp_fx_open_day(max(array_merge(array((string) $invoice['issue_date'], (string) $entry, $given),
        array_map('strval', array_column($rows['receipts'], 'doc_date')), array_map('strval', array_column($rows['refunds'], 'doc_date')))));
}

/**
 * Put a refund given as store credit on the customer's account.
 *
 * The opposite of erp_settle_gift_card(): the customer has been given back
 * what they paid, as store credit, so the credits their gift card and their
 * receipts left on the account are turned round. Nothing moves through a till.
 * The entries carry the invoice's currency and rate, as its return does, and
 * name the invoice's latest standing return, or the invoice when it has none.
 * The allocations stay: the invoice was paid, and its return takes it back.
 *
 * Runs inside the caller's transaction, which gives the store credit too. The
 * payment part that has no receipt yet is written with the receipt
 * (erp_store_credit_catch_up()).
 *
 * On an invoice of several orders the refund is one order's: the caller names
 * it, and the entries name the order, as those of a cancelled order do.
 *
 * @param array $data invoice_id, order_id (needed on an invoice of several
 *                    orders), gift_card and payment (minor units of the
 *                    order's currency), created_by; payment null: what the
 *                    order's refunds gave and the account does not carry yet
 * @return bool
 */
function erp_store_credit_given($data)
{
    $invoice_id = (int) ($data['invoice_id'] ?? 0);
    $created_by = (int) ($data['created_by'] ?? 0);
    $account_id = (int) db_value("SELECT account_id FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    // The account is locked before the figures are read, so a receipt saved
    // at the same moment is either in them or sees this refund.
    if (($account_id <= 0) || !erp_lock_rows('erp_accounts', array($account_id))) {
        return false;
    }

    $invoice = db_item("SELECT id, account_id, order_id, full_number, currency, exchange_rate, exchange_rate_date, exchange_rate_source, grand_total, issue_date
        FROM erp_invoices
        WHERE id = '" . $invoice_id . "' AND direction = 'sales' AND doc_type = 'invoice' AND status NOT IN ('draft', 'cancelled')
        LIMIT 1");

    if (!is_array($invoice)) {
        return false;
    }

    $shared = erp_invoice_is_shared($invoice);
    $order_id = $shared ? (int) ($data['order_id'] ?? 0) : erp_invoice_one_order($invoice);

    if ($shared && !in_array($order_id, erp_invoice_orders($invoice), true)) {
        return false;
    }

    $returns = erp_invoice_returns($invoice_id);

    // The other orders' returns are not this one's paper.
    if ($shared) {
        $named = erp_invoices_of_order($order_id);
        $returns = array_filter($returns, function ($return) use ($named) {
            return in_array((int) $return['id'], $named, true);
        });
    }

    $document = empty($returns) ? $invoice : end($returns);
    $entries = array();
    $day = date('Y-m-d');
    $wanted = max(0, (int) ($data['gift_card'] ?? 0));

    foreach (($wanted > 0) ? erp_gift_card_credits($invoice_id) : array() as $credit) {
        $take = erp_credit_take($wanted, $credit['left'], $credit['left_base'], (float) $credit['exchange_rate']);
        $wanted -= $take['amount'];
        $entries[] = $take + array('doc_type' => 'gift_card');
    }

    $posted = erp_store_credit_posted($order_id);
    $given = isset($data['payment'])
        ? $posted['amount'] + (int) $data['payment']
        : erp_store_credit_refunded($order_id);

    if (($given > $posted['amount']) || $posted['withdrawn']) {
        $entries[] = erp_store_credit_entry($given, $posted, erp_store_credit_order_money($invoice, $order_id), (float) $invoice['exchange_rate'])
            + ($shared ? array('doc_type' => 'store_credit_order', 'doc_id' => $order_id) : array('doc_type' => 'store_credit'));
    }

    foreach ($entries as $entry) {
        $entry += array('difference' => 0, 'doc_id' => (int) $document['id']);

        if (($entry['amount'] > 0) && (erp_account_post(array(
            'account_id' => $account_id,
            'doc_date' => $day,
            'kind' => 'adjustment',
            'direction' => 'debit',
            'amount' => $entry['amount'],
            'currency' => (string) $invoice['currency'],
            'exchange_rate' => (float) $invoice['exchange_rate'],
            'exchange_rate_date' => (string) $invoice['exchange_rate_date'],
            'exchange_rate_source' => (string) $invoice['exchange_rate_source'],
            'amount_base' => $entry['base'],
            'doc_type' => $entry['doc_type'],
            'doc_id' => $entry['doc_id'],
            'description' => (string) $document['full_number'] . ' - ' . lang('Store credit'),
            'created_by' => $created_by,
        )) === false)) {
            return false;
        }

        // Dated the last movement that settled the order's money. It names
        // the order, as the one of a cancelled order does.
        if (($entry['difference'] !== 0) && erp_fx_auto_diff() && (erp_account_post(array(
            'account_id' => $account_id,
            'doc_date' => erp_store_credit_settled_day($invoice, $order_id, ($entry['amount'] > 0) ? $day : ''),
            'kind' => 'fx_diff',
            'direction' => ($entry['difference'] > 0) ? 'debit' : 'credit',
            'amount' => abs($entry['difference']),
            'currency' => erp_base_currency(),
            'exchange_rate' => 1,
            'exchange_rate_source' => 'base',
            'amount_base' => abs($entry['difference']),
            'doc_type' => 'store_credit_order',
            'doc_id' => $order_id,
            'description' => lang(array('string' => 'Exchange difference on {var:1}', 'vars' => (string) $document['full_number'])),
            'created_by' => $created_by,
        )) === false)) {
            return false;
        }
    }

    return erp_account_refresh_balance($account_id);
}

/**
 * What a cancelled order's refund as store credit puts on one account when no
 * invoice of the order stands: the payment money given and not there yet, up
 * to what is left of the order's money, at the order's rate. Once all of that
 * money is turned round, what the rate did between the order and its receipts
 * is the exchange difference (above 0: a debit). Pure.
 *
 * @param int   $wanted payment money given and on no account yet
 * @param array $money  in, in_base, out, out_base (the order's receipts and
 *                      payments), posted, posted_base (erp_store_credit_posted())
 * @param float $rate   the order's
 * @return array amount (the order's currency), base, difference (base)
 */
function erp_store_credit_order_due($wanted, $money, $rate)
{
    $left = (int) $money['in'] - (int) $money['out'] - (int) $money['posted'];
    $amount = max(0, min((int) $wanted, $left));
    $left_base = (int) $money['in_base'] - (int) $money['out_base'] - (int) $money['posted_base'];
    $base = erp_home_value($amount, (float) $rate, array($left_base));
    $closed = ($left === $amount) && (($amount > 0) || ((int) $money['posted'] > 0));

    // Yen given back in pieces can be one off the whole: rounding, no rate.
    if ($closed && ($amount > 0) && (erp_home_unit() > 1) && (abs($left_base - $base) <= erp_home_unit())) {
        $base = $left_base;
    }

    return array(
        'amount' => $amount,
        'base' => $base,
        'difference' => $closed ? $left_base - $base : 0,
    );
}

/**
 * The order's money per account when no invoice of the order stands: its
 * receipts, less what of them is allocated to other invoices, and its
 * payments back. Cancelled ones are left out.
 *
 * @param int    $order_id
 * @param string $currency the order's
 * @param float  $rate     the order's, for money in another currency on a day
 *                         without a recorded rate
 * @return array account id => in, in_base, out, out_base
 */
function erp_store_credit_receipts($order_id, $currency, $rate)
{
    $money = array();

    if (!erp_overdue_column_exists('erp_cash_transactions', 'order_id')) {
        return $money;
    }

    foreach ((array) db_items("SELECT c.account_id, c.direction, c.currency, c.doc_date,
            c.amount - IF(c.doc_type = 'collection', " . pg_erp_settled_sql(pg_erp_settled_receipt_sql('c.id')) . ", 0) AS amount,
            c.amount_base - IF(c.doc_type = 'collection', " . pg_erp_settled_sql(pg_erp_settled_receipt_sql('c.id'), '', 'amount_base') . ", 0) AS amount_base
        FROM erp_cash_transactions c
        WHERE c.order_id = '" . (int) $order_id . "' AND c.account_id > 0
          AND ((c.direction = 'in' AND c.doc_type = 'collection') OR (c.direction = 'out' AND c.doc_type = 'payment'))
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id)
        ORDER BY c.id ASC") as $row) {
        $account_id = (int) $row['account_id'];
        $side = ((string) $row['direction'] === 'in') ? 'in' : 'out';
        $money += array($account_id => array('in' => 0, 'in_base' => 0, 'out' => 0, 'out_base' => 0));
        $money[$account_id][$side] += erp_fx_money_sum(array(array('currency' => strtoupper(trim((string) $row['currency']))) + $row), $currency, function ($code, $date) use ($currency, $rate) {
            return erp_fx_day_rate($code, $date, $currency, $rate);
        })['amount'];
        $money[$account_id][$side . '_base'] += (int) $row['amount_base'];
    }

    return $money;
}

/**
 * The accounts a cancelled order's refund as store credit may post to, for
 * the caller to lock before its transaction reads anything: its invoice's,
 * its receipts' and the one its invoice would be written to.
 *
 * @param array $order orders row
 * @return int[]
 */
function erp_store_credit_order_accounts($order)
{
    $order_id = (int) ($order['id'] ?? 0);
    $accounts = array(erp_order_invoice_account_id($order));

    foreach ((array) db_items("SELECT account_id FROM erp_invoices
        WHERE id IN (" . erp_order_documents_in($order_id) . ") AND direction = 'sales' AND doc_type = 'invoice'") as $row) {
        $accounts[] = (int) $row['account_id'];
    }

    foreach (erp_overdue_column_exists('erp_cash_transactions', 'order_id') ? (array) db_items("SELECT DISTINCT account_id
        FROM erp_cash_transactions WHERE order_id = '" . $order_id . "'") : array() as $row) {
        $accounts[] = (int) $row['account_id'];
    }

    return array_values(array_unique(array_filter($accounts)));
}

/**
 * Put a cancelled order's refund given as store credit on the customer's
 * account when no invoice of the order stands (never issued, or cancelled).
 *
 * The gift card part left with the invoice (erp_unsettle_gift_card()) or
 * never came, so only the payment part is turned round, on the accounts the
 * order's receipts are on. The entries name the order, in its currency at
 * its rate, as its invoice would have been.
 *
 * Runs inside the caller's transaction.
 *
 * @param array    $order      orders row
 * @param int|null $payment    payment money being given now; null: what the
 *                             order's refunds gave and no account carries yet
 * @param int      $created_by
 * @return bool
 */
function erp_store_credit_order_given($order, $payment = null, $created_by = 0)
{
    $order_id = (int) ($order['id'] ?? 0);

    if (!erp_lock_rows('erp_accounts', erp_store_credit_order_accounts($order))) {
        return false;
    }

    $document = erp_order_invoice_currency($order, erp_base_currency());

    // No rate, no invoice and no store credit either (pg_order_card_rate()).
    if ((float) $document['rate'] <= 0) {
        return true;
    }

    $posted = erp_store_credit_posted($order_id);
    $wanted = ($payment !== null) ? max(0, (int) $payment) : max(0, erp_store_credit_refunded($order_id) - $posted['amount']);
    $label = lang(array('string' => 'Order #{var:1}', 'vars' => (string) $order['order_number']));

    foreach (erp_store_credit_receipts($order_id, $document['currency'], (float) $document['rate']) as $account_id => $money) {
        $there = erp_store_credit_posted($order_id, $account_id);
        $due = erp_store_credit_order_due($wanted, $money + array('posted' => $there['amount'], 'posted_base' => $there['base']), (float) $document['rate']);
        $wanted -= $due['amount'];
        $shared = array(
            'account_id' => $account_id,
            'doc_date' => date('Y-m-d'),
            'doc_type' => 'store_credit_order',
            'doc_id' => $order_id,
            'created_by' => (int) $created_by,
        );

        if (($due['amount'] > 0) && (erp_account_post($shared + array(
            'kind' => 'adjustment',
            'direction' => 'debit',
            'amount' => $due['amount'],
            'currency' => $document['currency'],
            'exchange_rate' => (float) $document['rate'],
            'exchange_rate_date' => ($document['rate_date'] !== '') ? $document['rate_date'] : date('Y-m-d'),
            'exchange_rate_source' => $document['source'],
            'amount_base' => $due['base'],
            'description' => $label . ' - ' . lang('Store credit'),
        )) === false)) {
            return false;
        }

        if (($due['difference'] !== 0) && erp_fx_auto_diff() && (erp_account_post($shared + array(
            'kind' => 'fx_diff',
            'direction' => ($due['difference'] > 0) ? 'debit' : 'credit',
            'amount' => abs($due['difference']),
            'currency' => erp_base_currency(),
            'exchange_rate' => 1,
            'exchange_rate_source' => 'base',
            'amount_base' => abs($due['difference']),
            'description' => lang(array('string' => 'Exchange difference on {var:1}', 'vars' => $label)),
        )) === false)) {
            return false;
        }

        if (!erp_account_refresh_balance($account_id)) {
            return false;
        }
    }

    return true;
}

/**
 * Put a cancelled order's refund on the account as it is given: against its
 * invoice while that stands, else against the order's own receipts. Runs
 * inside the caller's transaction, which has locked the accounts
 * (erp_store_credit_order_accounts()).
 *
 * @param array $order      orders row
 * @param int   $gift_card  minor units of the order's currency
 * @param int   $payment
 * @param int   $created_by
 * @return bool
 */
function erp_store_credit_cancelled_given($order, $gift_card, $payment, $created_by = 0)
{
    $invoice_id = erp_invoice_for_order((int) $order['id']);

    if ($invoice_id <= 0) {
        return erp_store_credit_order_given($order, $payment, $created_by);
    }

    return erp_store_credit_given(array(
        'invoice_id' => $invoice_id,
        'order_id' => (int) $order['id'],
        'gift_card' => $gift_card,
        'payment' => $payment,
        'created_by' => (int) $created_by,
    ));
}

/**
 * Put on the account the payment money an order's refunds gave as store
 * credit and the account does not carry yet. Called inside the transaction
 * that records or allocates a receipt, or cancels the invoice of a cancelled
 * order. Nothing to do for an order without such a refund, nor for one that
 * is not cancelled and has no standing invoice: its next invoice writes it.
 *
 * @param int $order_id   0: every order of the invoice
 * @param int $invoice_id the invoice the money went to, 0 for none
 * @param int $created_by
 * @return bool false only when a write failed
 */
function erp_store_credit_catch_up($order_id, $invoice_id, $created_by = 0)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) && ((int) $invoice_id > 0)) {
        $invoice = db_item("SELECT id, order_id FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

        foreach (is_array($invoice) ? erp_invoice_orders($invoice) : array() as $order_id) {
            if (!erp_store_credit_catch_up($order_id, $invoice_id, $created_by)) {
                return false;
            }
        }

        return true;
    }

    if (($order_id <= 0) || !pg_schema_has('order_refunds', 'refund_type')) {
        return true;
    }

    $invoice_id = erp_invoice_for_order($order_id);
    $order = null;

    if ($invoice_id <= 0) {
        $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' AND status = 'cancelled' LIMIT 1");

        if (!is_array($order)) {
            return true;
        }
    }

    // The account before the refund rows, as the refund takes them: the other
    // way round each could wait for the other.
    if (!erp_lock_rows('erp_accounts', is_array($order) ? erp_store_credit_order_accounts($order)
        : array((int) db_value("SELECT account_id FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1")))) {
        return false;
    }

    if (erp_store_credit_refunded($order_id) <= 0) {
        return true;
    }

    return is_array($order)
        ? erp_store_credit_order_given($order, null, (int) $created_by)
        : erp_store_credit_given(array('invoice_id' => $invoice_id, 'order_id' => $order_id, 'created_by' => (int) $created_by));
}

/**
 * Take back the gift card credit posted for an invoice that is being cancelled.
 *
 * Runs inside the caller's transaction. The credit is reversed by an opposite
 * movement rather than deleted, like every other correction in the ledger, and
 * the allocation rows that pointed at it go. The part a refund already gave
 * back as store credit has its own opposite entry (erp_store_credit_given()),
 * so only the rest is reversed. The invoice status is left to the caller,
 * which is about to set it to cancelled.
 *
 * @param int $invoice_id
 * @param int $created_by
 * @return bool
 */
function erp_unsettle_gift_card($invoice_id, $created_by = 0)
{
    $invoice_id = (int) $invoice_id;

    foreach (erp_gift_card_credits($invoice_id) as $credit) {
        $reversed = ($credit['left'] <= 0) ? 0 : erp_account_post(array(
            'account_id' => (int) $credit['account_id'],
            'doc_date' => date('Y-m-d'),
            'kind' => 'adjustment',
            'direction' => 'debit',
            // Reversed in the credit's own currency and base value, so the
            // account returns to where it stood.
            'amount' => (int) $credit['left'],
            'currency' => (string) $credit['currency'],
            'exchange_rate' => (float) $credit['exchange_rate'],
            'exchange_rate_date' => (string) $credit['exchange_rate_date'],
            'exchange_rate_source' => (string) $credit['exchange_rate_source'],
            'amount_base' => (int) $credit['left_base'],
            'doc_type' => 'cancel',
            'doc_id' => $invoice_id,
            'reverses' => (int) $credit['id'],
            'description' => lang(array(
                'string' => '{var:1} cancelled',
                'vars' => (string) $credit['description'],
            )),
            'created_by' => (int) $created_by,
        ));

        if ($reversed === false) {
            return false;
        }

        if (!erp_settlement_write(array('invoice_id' => $invoice_id, 'account_txn_id' => (int) $credit['id'], 'created_by' => (int) $created_by), 0, 0)) {
            return false;
        }
    }

    return true;
}

/**
 * How many allocations on an invoice came from money somebody collected.
 *
 * The gift card allocation the invoice posted for itself is left out, and so
 * is what its e-document was issued lower for (erp_remainder_lowered()):
 * neither is a decision anyone took, so neither is a reason to refuse a
 * cancellation, which takes both back.
 *
 * @param int $invoice_id
 * @return int
 */
function erp_invoice_receipt_count($invoice_id)
{
    return (int) db_value("SELECT COUNT(*)
        FROM " . pg_erp_settlements_sql("e.invoice_id = '" . (int) $invoice_id . "'") . " s
        LEFT JOIN erp_account_transactions t ON s.account_txn_id = t.id
        WHERE (t.id IS NULL OR (t.doc_type <> 'gift_card' AND NOT (t.doc_type = 'remainder' AND t.created_by = 0)))");
}

/**
 * Undo one allocation. The money stays where it is; only the pairing goes.
 *
 * @param int $settlement_id
 * @param int $created_by
 * @return bool
 */
function erp_unsettle($settlement_id, $created_by = 0)
{
    $settlement = db_item("SELECT * FROM erp_settlements WHERE id = '" . (int) $settlement_id . "' LIMIT 1");

    return is_array($settlement) && erp_settlement_write(array('created_by' => (int) $created_by) + $settlement, 0, 0);
}

/**
 * The invoices an account still owes money on, oldest first.
 *
 * Oldest first because that is the order somebody reads them in, not because
 * anything here pays them in that order.
 *
 * @param int    $account_id
 * @param int    $limit
 * @param string $direction  'sales' or 'purchase'
 * @param string|null $currency  only those in this money (erp_fx_money_currency()), null for every one
 * @return array  Invoice rows with an extra 'open_amount'
 */
function erp_open_invoices($account_id, $limit = 200, $direction = 'sales', $currency = null)
{
    $account_id = (int) $account_id;

    if ($account_id <= 0) {
        return array();
    }

    // Money in closes what was sold; money out closes what was bought.
    $direction = ($direction === 'purchase') ? 'purchase' : 'sales';

    $limit = max(1, (int) $limit);
    $open = array();
    $read = 0;

    // Read on until the list is full: returned invoices and those in another
    // currency take no place in it.
    do {
        $rows = (array) db_items("SELECT id, doc_type, full_number, issue_date, due_date, currency,
                exchange_rate, grand_total, paid_total, status, order_id
            FROM erp_invoices
            WHERE account_id = '" . $account_id . "'
              AND direction = '" . $direction . "'
              AND doc_type = 'invoice'
              AND status IN ('issued', 'partially_paid')
              AND grand_total > paid_total
            ORDER BY issue_date ASC, id ASC
            LIMIT " . $limit . " OFFSET " . $read);
        $read += count($rows);

        if ($currency !== null) {
            $wanted = array_values(array_filter($rows, function ($row) use ($currency) {
                return erp_fx_money_currency($row) === $currency;
            }));
        } else {
            $wanted = $rows;
        }

        $returned = erp_invoices_returned_totals($wanted);

        foreach ($wanted as $row) {
            // A returned invoice can still read as unpaid; it is not outstanding.
            $row['open_amount'] = erp_invoice_open_amount($row, $returned[(int) $row['id']] ?? 0);

            if ($row['open_amount'] > 0) {
                $open[] = $row;
            }
        }
    } while ((count($open) < $limit) && (count($rows) === $limit));

    return array_slice($open, 0, $limit);
}

/**
 * The allocations made against an invoice, with the movement behind each one,
 * those taken back since they were filed too, whose amount is 0.
 *
 * @param int $invoice_id
 * @return array
 */
function erp_invoice_settlements($invoice_id)
{
    // The till is only reached through a receipt: a movement of another kind
    // (a gift card credit, say) has a doc_id of its own that is not a till row.
    return (array) db_items("SELECT s.*, t.description, t.kind, t.doc_type AS source_type,
            t.created_by AS source_by, t.doc_id AS cash_id, c.name AS cash_account_name
        FROM " . pg_erp_settlements_sql("e.invoice_id = '" . (int) $invoice_id . "'", true) . " s
        LEFT JOIN erp_account_transactions t ON s.account_txn_id = t.id
        LEFT JOIN erp_cash_transactions ct ON t.doc_id = ct.id AND t.doc_type = ct.doc_type
        LEFT JOIN erp_cash_accounts c ON ct.cash_account_id = c.id
        ORDER BY s.doc_date ASC, s.id ASC");
}

/**
 * The allocations made from one movement, with the invoice behind each one, or
 * the line of the opening balance: its invoice_id is 0, its invoice_doc_type
 * 'opening' and its figures are the line's, under the invoice's names.
 *
 * @param int  $account_txn_id
 * @param bool $undone also those taken back since they were filed, whose amount is 0
 * @return array
 */
function erp_txn_settlements($account_txn_id, $undone = false)
{
    $rows = (array) db_items("SELECT s.*, i.full_number, i.status AS invoice_status, i.currency AS invoice_currency,
            i.grand_total, i.paid_total, i.doc_type AS invoice_doc_type
        FROM " . pg_erp_settlements_sql("e.account_txn_id = '" . (int) $account_txn_id . "'", $undone) . " s
        LEFT JOIN erp_invoices i ON s.invoice_id = i.id
        ORDER BY s.doc_date ASC, s.id ASC");

    if (!array_filter(array_column($rows, 'opening_txn_id'))) {
        return $rows;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

    return erp_opening_lines_named($rows);
}

/**
 * What was taken back or added since each allocation was filed, the oldest
 * day first: the rows that follow the allocation itself.
 *
 * @param string $where over e, as pg_erp_settlements_sql() takes it
 * @return array id of the allocation => rows with doc_date and amount (above 0: added)
 */
function erp_settlement_changes($where)
{
    $changes = array();
    $filed = array();

    foreach ((array) db_items("SELECT s.* FROM " . pg_erp_settlement_days_sql($where) . " s ORDER BY s.id ASC") as $row) {
        $pair = $row['invoice_id'] . '-' . $row['account_txn_id'] . '-' . $row['opening_txn_id'];

        if (isset($filed[$pair])) {
            $changes[$filed[$pair]][] = $row;
        } else {
            $filed[$pair] = (int) $row['id'];
        }
    }

    return $changes;
}

/**
 * The changes of one allocation, a line each under it, as HTML.
 *
 * @param array    $changes rows of erp_settlement_changes()
 * @param callable $money   minor units to the printed amount, as HTML
 * @return string '' without one
 */
function erp_settlement_changes_html(array $changes, callable $money)
{
    $output = '';

    foreach ($changes as $change) {
        $output .= '<div class="small fg-secondary">' . lang(array(
            'string' => ((int) $change['amount'] < 0) ? '{var:1}: {var:2} taken back' : '{var:1}: {var:2} added',
            'vars' => array(h(prepare_form_data_for_output((string) $change['doc_date'], 'date', false)), $money(abs((int) $change['amount']))),
        )) . '</div>';
    }

    return $output;
}

/**
 * What the question before a removal says of an allocation of the closed
 * period. Plain text.
 *
 * @param string $doc_date the allocation's day
 * @return string '' when its day is open
 */
function erp_settlement_closed_note($doc_date)
{
    return !erp_locked($doc_date) ? '' : lang(array(
        'string' => 'The books of its day are closed, so it stays there as it was filed and is taken back on {var:1}.',
        'vars' => prepare_form_data_for_output(erp_fx_open_day($doc_date), 'date', false),
    ));
}

/**
 * How much of a movement has not been tied to an invoice, in its own currency.
 * Of a deposit it is what is still held (held_deposit.php).
 *
 * @param int $account_txn_id
 * @return int  Kurus, never negative
 */
function erp_txn_unallocated($account_txn_id)
{
    $account_txn_id = (int) $account_txn_id;

    $txn = db_item("SELECT * FROM erp_account_transactions WHERE id = '" . $account_txn_id . "' LIMIT 1");
    $amount = is_array($txn) ? (int) $txn['amount'] - erp_held_deposit_gone($txn) : 0;
    $allocated = (int) db_value("SELECT COALESCE(SUM(amount), 0) FROM erp_settlements WHERE account_txn_id = '" . $account_txn_id . "'");

    // What cash was rounded up by is in the till and on no account.
    if ($amount > $allocated) {
        $cash_id = (int) db_value("SELECT doc_id FROM erp_account_transactions WHERE id = '" . $account_txn_id . "' AND doc_type IN ('collection', 'payment') LIMIT 1");
        $amount += ($cash_id > 0) ? min(0, pg_cash_rounding_of(array($cash_id))[$cash_id]['amount'] ?? 0) : 0;
    }

    return max(0, $amount - $allocated);
}

/**
 * Remove one allocation, as an operation of its own.
 *
 * The money stays on the account, unallocated; the invoice asks for it
 * again. A gift card allocation is refused - it was posted by the invoice
 * for itself and is reversed with that invoice, not on its own. If the
 * invoice was foreign and no longer counts as paid, the exchange difference
 * that its closing posted is reversed too.
 *
 * One dated inside the locked books stays as it was filed; it is taken back
 * on the first open day (erp_settlement_write()).
 *
 * A screen names the record the allocation must hang on ($owner: the
 * invoice it shows, or the receipt's ledger row); an allocation of another
 * record is refused before anything is written. Without it the invoice and
 * receipt screens removed the other record's allocation, then reported that
 * nothing was found and logged nothing.
 *
 * @param int   $settlement_id
 * @param int   $created_by
 * @param array $owner  Optional: 'invoice_id' and/or 'account_txn_id' it must match
 * @return array ['success' => bool, 'invoice_id' => int, 'error' => string]
 */
function erp_settlement_remove($settlement_id, $created_by = 0, $owner = array())
{
    $settlement_id = (int) $settlement_id;

    $fail = function ($message) {
        return array('success' => false, 'invoice_id' => 0, 'error' => $message);
    };

    $settlement = db_item("SELECT s.*, t.doc_type AS source_type, t.doc_id AS source_id, i.currency, i.status
        FROM " . pg_erp_settlements_by_id_sql(array($settlement_id)) . " s
        LEFT JOIN erp_account_transactions t ON s.account_txn_id = t.id
        LEFT JOIN erp_invoices i ON s.invoice_id = i.id
        LIMIT 1");

    if (!is_array($settlement)) {
        return $fail(lang('The allocation could not be found.'));
    }

    foreach (array('invoice_id', 'account_txn_id') as $owner_key) {
        if (isset($owner[$owner_key]) && ((int) $owner[$owner_key] !== (int) $settlement[$owner_key])) {
            return $fail(lang('The allocation could not be found.'));
        }
    }

    if ((string) $settlement['source_type'] === 'gift_card') {
        return $fail(lang('A gift card allocation is removed with its invoice.'));
    }

    if ((int) ($settlement['opening_txn_id'] ?? 0) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

        return erp_opening_line_free($settlement, $created_by);
    }

    // A closed remainder is no money: its entry goes with the allocation.
    if ((string) $settlement['source_type'] === 'remainder') {
        return erp_remainder_take_back($settlement_id, $created_by);
    }

    if ((string) $settlement['status'] === 'cancelled') {
        return $fail(lang('That invoice has been cancelled.'));
    }

    $invoice_id = (int) $settlement['invoice_id'];

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    // The invoice before its allocation, as every other step takes them. The
    // cash rounding that closed this invoice goes with its receipt, or alone:
    // its entry is no money that could wait on the account.
    $is_rounding = ((string) $settlement['source_type'] === 'cash_rounding');
    $with_rounding = $is_rounding || in_array((string) $settlement['source_type'], array('collection', 'payment'), true);

    if (!erp_lock_rows('erp_invoices', array($invoice_id))
        || ($with_rounding && !erp_cash_rounding_take_back((int) $settlement['source_id'], $created_by, $invoice_id))
        || (!$is_rounding && !erp_unsettle($settlement_id, $created_by))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(($error !== '') ? $error : lang('The allocation could not be removed.'));
    }

    if (!erp_settlement_after_reopen($invoice_id, (string) $settlement['currency'], $created_by)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(($error !== '') ? $error : lang('The allocation could not be removed.'));
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    return array('success' => true, 'invoice_id' => $invoice_id, 'error' => '');
}

/**
 * What follows an allocation being taken off a foreign-currency invoice.
 *
 * The status has already been worked out again; if the invoice is no longer
 * paid, the exchange difference its closing posted is reversed. One that is
 * still paid, its returns covering what went, has it worked out again
 * (erp_fx_refresh_difference()). Runs inside the caller's transaction.
 *
 * @param int    $invoice_id
 * @param string $currency  The invoice's currency
 * @param int    $created_by
 * @param string $left      the date of the row that turned the movement behind
 *                          it round, '' when only the allocation went
 * @return bool
 */
function erp_settlement_after_reopen($invoice_id, $currency, $created_by = 0, $left = '')
{
    if (erp_document_in_base(array('currency' => $currency, 'exchange_rate' => db_value("SELECT exchange_rate FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1")))) {
        return true;
    }

    $status = (string) db_value("SELECT status FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

    if ($status === 'paid') {
        return erp_fx_refresh_difference((int) $invoice_id, $created_by, $left);
    }

    return erp_fx_reverse_difference((int) $invoice_id, $created_by, $left);
}

/**
 * Why an allocation of $amount from a receipt to an invoice cannot be
 * written now, or '' when it can.
 *
 * Read under the locks erp_settlement_allocate() takes, so the figures are
 * the committed ones: the invoice still open, never more than it is short
 * of, never more than the receipt has left unallocated. The unique pair
 * means an allocation to this invoice from this receipt replaces the earlier
 * figure, so what it already holds counts as free on both sides.
 *
 * @param array $invoice     The invoice row, read with its lock
 * @param int   $txn_id      The receipt's ledger row
 * @param int   $amount      Kurus
 * @param bool  $is_payment  A payment rather than a collection, for the wording
 * @return string
 */
function erp_settlement_amount_refusal($invoice, $txn_id, $amount, $is_payment)
{
    $txn_id = (int) $txn_id;
    $invoice_id = (int) $invoice['id'];

    if (((string) $invoice['doc_type'] !== 'invoice') || !in_array((string) $invoice['status'], array('issued', 'partially_paid'), true)) {
        return lang('That invoice is already closed.');
    }

    $held = (int) db_value("SELECT " . pg_erp_settled_sql("e.account_txn_id = '" . $txn_id . "' AND e.invoice_id = '" . $invoice_id . "'"));

    $open = erp_invoice_open_amount($invoice) + $held;

    if ($open <= 0) {
        return lang('That invoice is already closed.');
    }

    if ((int) $amount > $open) {
        return lang('That amount is more than the invoice is short of.');
    }

    if ((int) $amount > erp_txn_unallocated($txn_id) + $held) {
        return $is_payment ? lang('That amount is more than is unallocated on this payment.') : lang('That amount is more than is unallocated on this receipt.');
    }

    return '';
}

/**
 * Tie part of a receipt to an invoice, after the fact.
 *
 * Everything erp_post_receipt() checks when it allocates at recording time is
 * checked here: same account, money going the right way for the document,
 * the same currency, an invoice that is still open, and never more than the
 * receipt has left unallocated. The base figure is taken at the receipt's own
 * rate, as it would have been on the day.
 *
 * A deposit to be given back goes on an invoice only when from_deposit says a
 * person asked for it (erp_held_deposit_set_against()), and from that day.
 *
 * @param array $data  invoice_id, account_txn_id, amount (kurus), created_by,
 *                     from_deposit
 * @return array ['success' => bool, 'allocated' => int, 'error' => string]
 */
function erp_settlement_allocate($data)
{
    $invoice_id = (int) ($data['invoice_id'] ?? 0);
    $txn_id = (int) ($data['account_txn_id'] ?? 0);
    $amount = (int) ($data['amount'] ?? 0);
    $created_by = (int) ($data['created_by'] ?? 0);

    $fail = function ($message) {
        return array('success' => false, 'allocated' => 0, 'error' => $message);
    };

    if ($amount <= 0) {
        return $fail(lang('Enter an amount greater than zero.'));
    }

    $txn = db_item("SELECT t.*, (SELECT r.id FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = t.doc_id LIMIT 1) AS reversal_id
        FROM erp_account_transactions t
        WHERE t.id = '" . $txn_id . "' AND t.doc_type IN ('collection', 'payment') LIMIT 1");

    if (!is_array($txn)) {
        return $fail(lang('The receipt could not be found.'));
    }

    $is_payment = ((string) $txn['doc_type'] === 'payment');

    if ((int) $txn['reversal_id'] > 0) {
        return $fail($is_payment ? lang('That payment has been cancelled.') : lang('That receipt has been cancelled.'));
    }

    // A bounced cheque's or note's movements cancel each other out
    // (erp_cheque_allocation_refusal()).
    $cheque = function_exists('erp_cheque_for_cash') ? erp_cheque_for_cash((int) $txn['doc_id']) : null;
    $refusal = function_exists('erp_cheque_allocation_refusal') ? erp_cheque_allocation_refusal($cheque) : '';

    $refusal = ($refusal !== '') ? $refusal : erp_held_deposit_allocation_refusal($txn, !empty($data['from_deposit']));

    if ($refusal !== '') {
        return $fail($refusal);
    }

    $invoice = db_item("SELECT id, account_id, direction, doc_type, currency, exchange_rate, full_number, grand_total, grand_total_base, paid_total, status
        FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return $fail(lang('The invoice could not be found.'));
    }

    if ((int) $invoice['account_id'] !== (int) $txn['account_id']) {
        return $fail(lang('That invoice does not belong to this account.'));
    }

    if ((string) $invoice['direction'] !== (((string) $txn['doc_type'] === 'collection') ? 'sales' : 'purchase')) {
        return $fail(lang('That invoice cannot be closed by this kind of movement.'));
    }

    if (((string) $invoice['doc_type'] !== 'invoice') || !in_array((string) $invoice['status'], array('issued', 'partially_paid'), true)) {
        return $fail(lang('That invoice is already closed.'));
    }

    $base = erp_base_currency();
    $currency = erp_fx_money_currency($txn);

    // Asked whether or not foreign currencies are switched on: an order's
    // invoice is in the order's currency either way.
    if (erp_fx_money_currency($invoice) !== $currency) {
        return $fail(lang(array(
            'string' => $is_payment ? 'Invoice {var:1} is in {var:2}; record the payment in that currency.' : 'Invoice {var:1} is in {var:2}; record the receipt in that currency.',
            'vars' => array((string) $invoice['full_number'], strtoupper(trim((string) $invoice['currency']))),
        )));
    }

    $till_id = (int) $txn['doc_id'];
    $cash_account_id = (int) db_value("SELECT cash_account_id FROM erp_cash_transactions WHERE id = '" . $till_id . "' LIMIT 1");

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    // The till before its movement (erp_lock_rows()): a receipt being saved
    // holds the till while its balance reads this row.
    if (!erp_lock_rows('erp_cash_accounts', array($cash_account_id))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // A cancel of the receipt at the same moment takes its allocations off
    // under the till row's lock (erp_receipt_cancel()); asked only before
    // the transaction, an allocation written just after that cancel closed
    // the invoice with money that had been turned round. The till row is
    // locked first and the reversal asked again under it, by a plain read
    // (erp_receipt_cancel()).
    db_item("SELECT id FROM erp_cash_transactions WHERE id = '" . $till_id . "' LIMIT 1 FOR UPDATE");

    // Two allocations at the same moment (two tabs, the receipt screen and
    // the API) would both read the same open figures and together allocate
    // more than the invoice is short of or the receipt holds. After the till
    // row, the invoice, the account and then the receipt's ledger row are
    // locked, in that fixed order (erp_lock_rows()), before anything else is
    // read in the transaction, so the second request waits for the first and
    // every figure below is read after its commit.
    if (!erp_lock_rows('erp_invoices', array($invoice_id)) || !erp_lock_rows('erp_accounts', array((int) $txn['account_id']))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // A plain read, so it comes after every lock: the first one fixes what
    // the later ones see.
    if ((int) db_value("SELECT id FROM erp_cash_transactions
        WHERE doc_type = 'cancel' AND doc_id = '" . $till_id . "' LIMIT 1") > 0) {
        erp_tx_rollback();
        return $fail($is_payment ? lang('That payment has been cancelled.') : lang('That receipt has been cancelled.'));
    }

    $locked_txn = db_item("SELECT * FROM erp_account_transactions WHERE id = '" . $txn_id . "' LIMIT 1 FOR UPDATE");
    $invoice = db_item("SELECT id, account_id, direction, doc_type, currency, exchange_rate, full_number, grand_total, grand_total_base, paid_total, status
        FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1 FOR UPDATE");

    if (!is_array($locked_txn) || !is_array($invoice)) {
        erp_tx_rollback();
        return $fail(is_array($invoice) ? lang('The receipt could not be found.') : lang('The invoice could not be found.'));
    }

    // The mark may have been put on or taken off since it was first asked.
    if ((($refusal = erp_held_deposit_allocation_refusal($locked_txn, !empty($data['from_deposit']))) !== '')
        || (($refusal = erp_settlement_amount_refusal($invoice, $txn_id, $amount, $is_payment)) !== '')) {
        erp_tx_rollback();
        return $fail($refusal);
    }

    $settled = erp_settle(array(
        'invoice_id' => $invoice_id,
        'account_txn_id' => $txn_id,
        'account_id' => (int) $txn['account_id'],
        'amount' => $amount,
        'amount_base' => ($currency === $base) ? $amount : erp_home_allocation_read($invoice_id, $amount, (float) $txn['exchange_rate'], $txn_id)['base'],
        'doc_date' => empty($data['from_deposit']) ? (string) $txn['doc_date'] : date('Y-m-d'),
        'created_by' => $created_by,
    ));

    if (!$settled) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(($error !== '') ? $error : lang('The allocation could not be saved.'));
    }

    // A foreign invoice that is paid off now carries the gap between what was
    // invoiced and what was collected in the base currency.
    if (erp_fx_auto_diff()) {
        $status_now = (string) db_value("SELECT status FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");
        if (($status_now === 'paid') && !erp_fx_post_difference($invoice, $created_by)) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }
    }

    // The order's return may have given this money back as store credit.
    if (!$is_payment && !erp_store_credit_catch_up(0, $invoice_id, $created_by)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    return array('success' => true, 'allocated' => $amount, 'error' => '');
}

/**
 * A proposal for spreading a receipt's unallocated money over the account's
 * open invoices, oldest first.
 *
 * Nothing is written here. The proposal fills a form the operator reads and
 * changes before saving, so the allocation stays their decision; this only
 * saves the typing when the obvious answer is the right one.
 *
 * @param int        $account_txn_id
 * @param array|null $open_invoices  erp_open_invoices() of the receipt's account and side; null reads them
 * @return array  invoice_id => amount (kurus) for every open invoice in the receipt's currency, 0 where nothing is left
 */
function erp_settlement_suggest($account_txn_id, $open_invoices = null)
{
    $txn = db_item("SELECT account_id, doc_type, currency, exchange_rate FROM erp_account_transactions
        WHERE id = '" . (int) $account_txn_id . "' LIMIT 1");

    if (!is_array($txn)) {
        return array();
    }

    $left = erp_txn_unallocated((int) $account_txn_id);
    $currency = erp_fx_money_currency($txn);
    $suggestion = array();

    if ($open_invoices === null) {
        $open_invoices = erp_open_invoices((int) $txn['account_id'], 200, ((string) $txn['doc_type'] === 'collection') ? 'sales' : 'purchase', $currency);
    }

    foreach ($open_invoices as $invoice) {
        if (erp_fx_money_currency($invoice) !== $currency) {
            continue;
        }

        $share = min($left, (int) $invoice['open_amount']);
        $suggestion[(int) $invoice['id']] = $share;
        $left -= $share;
    }

    return $suggestion;
}
