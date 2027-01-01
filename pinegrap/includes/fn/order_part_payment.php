<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order whose bank transfer came only in part: receipts recorded on its
 * ERP invoice (pg_order_erp_received()) that do not reach what the order
 * costs. View Order's pill, Payment card and Payment Received question, the
 * orders list, Print Order and the customer's order page all read it here. orders.paid_at stays 0 until the
 * whole payment is recorded, so it does not tell this.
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
 * What came in of an Offline Payment order and what did not, null when no
 * receipt was recorded on it or the receipts cover it. Pure.
 *
 * Goods that went back on a return invoice are not paid for: the invoice asks
 * for that much less. A refund of the same goods is counted once.
 *
 * @param array $order    status, payment_method, paid_at, total,
 *                        refunded_amount, gift_card_short and returned, minor
 *                        units (pg_order_erp_returned()) (absent: 0)
 * @param int   $received pg_order_erp_received(), minor units of the order's
 *                        currency
 * @return array|null 'state' waiting (the rest is still to be paid), marked
 *                    (Payment Received was pressed: the rest is only open on
 *                    the invoice) or cancelled; 'received' and 'left', minor
 *                    units (left is 0 on a cancelled order and once a
 *                    return gave money back)
 */
function pg_order_part_payment(array $order, $received)
{
    $received = (int) $received;
    $status = (string) ($order['status'] ?? '');

    if (($received <= 0) || ((string) ($order['payment_method'] ?? '') !== 'Offline Payment')) {
        return null;
    }

    $marked = ((int) ($order['paid_at'] ?? 0) > 0);

    if ($status === 'cancelled') {
        return $marked ? null : array('state' => 'cancelled', 'received' => $received, 'left' => 0);
    }

    if (!in_array($status, array('complete', 'exported'), true)) {
        return null;
    }

    // A return gives money back only beyond what the goods kept come to
    // (pg_return_refund_most()), so nothing is owed on them after it. The
    // payment itself stays unmarked.
    $refunded = max(0, (int) ($order['refunded_amount'] ?? 0));

    if (($refunded > 0) && ($refunded <= $received)) {
        return $marked ? null : array('state' => 'waiting', 'received' => $received, 'left' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    // What a return paid of an exchange order leaves no receipt.
    $left = $marked
        ? (pg_order_money_asked($order) - max(0, (int) ($order['refunded_amount'] ?? 0), (int) ($order['returned'] ?? 0)) - $received)
        : pg_order_cod_remainder(array('received' => $received) + $order);

    return ($left > 0) ? array('state' => $marked ? 'marked' : 'waiting', 'received' => $received, 'left' => $left) : null;
}

/**
 * pg_order_part_payment() of an orders row, its receipts and returns read. Only an
 * Offline Payment order asks the database.
 *
 * @param array $order the orders row, with its id
 * @return array|null
 */
function pg_order_part_payment_of(array $order)
{
    if ((string) ($order['payment_method'] ?? '') !== 'Offline Payment') {
        return null;
    }

    $received = ((string) ($order['status'] ?? '') === 'cancelled') ? pg_order_cancel_received($order) : null;
    $received = ($received !== null) ? $received : pg_order_erp_received((int) ($order['id'] ?? 0));

    if ($received <= 0) {
        return null;
    }

    return pg_order_part_payment(array('returned' => pg_order_erp_returned((int) ($order['id'] ?? 0))) + $order, $received);
}

/**
 * What came in of an order by the books, once it is cancelled, over the
 * query's orders row: what is settled on its invoice, less gift cards and a
 * remainder the shop closed, and its receipts that stand on no invoice, as
 * they do once that invoice is cancelled or returned. Money put on another
 * invoice since is not the order's any more. NULL when nothing came in, for
 * a payment that is no transfer and for an unpaid order on the customer's
 * account; a paid one came in for what it asked less what was credited on it
 * (pg_order_credited_unpaid_sql()), and so did a paid transfer the books name
 * no receipt for. A counter sale is read whatever it was paid with. A receipt
 * in another currency counts as pg_order_cancel_foreign_sql() says. Pure when
 * $base is given.
 *
 * @param string|null $base the home currency's code whose rates are recorded
 *                          (currency_rates), '' for none; null asks the site
 * @return string SQL, minor units of the order's currency
 */
function pg_order_cancel_received_sql($base = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

    // Asked of the receipt's row, which is the order's: MySQL 5.7 does not know
    // the orders row in the ON of the join below.
    $bill = erp_order_last_invoice_sql('cash.order_id');
    $spent = pg_erp_settled_receipt_sql('cash.id');

    $settled = pg_erp_settled_sql("(orders.erp_invoice_id > 0) AND (e.invoice_id = orders.erp_invoice_id)
            AND EXISTS (SELECT 1 FROM erp_account_transactions entry WHERE (entry.id = e.account_txn_id) AND (entry.doc_type NOT IN ('gift_card', 'remainder', 'return')))");

    // Of an invoice of several orders only what came for this one.
    if (erp_invoice_line_orders_ready()) {
        $settled = '(CASE WHEN ' . erp_order_shares_invoice_sql() . ' THEN ' . pg_order_erp_received_amount_sql() . ' ELSE ' . $settled . ' END)';
    }

    $base = ($base !== null) ? (string) $base : ((defined('BASE_CURRENCY_CODE') && pg_schema_has('currency_rates')) ? pg_order_currency_code(BASE_CURRENCY_CODE) : '');

    $free = "(SELECT COALESCE(SUM(CASE WHEN cash.currency = bill.currency THEN cash.amount - " . pg_erp_settled_sql($spent) . "
            ELSE " . pg_order_cancel_foreign_sql('(cash.amount_base - ' . pg_erp_settled_sql($spent, '', 'amount_base') . ')', $base !== '') . " END), 0)
        FROM erp_cash_transactions cash
        INNER JOIN erp_invoices bill ON bill.id = " . $bill . (($base === '') ? '' : "
        LEFT JOIN currency_rates day_rate ON day_rate.id = (SELECT known.id FROM currency_rates known
            WHERE (known.base_code = '" . escape($base) . "') AND (known.currency_code = bill.currency) AND (known.rate_date <= cash.doc_date) AND (known.rate > 0)
            ORDER BY known.rate_date DESC LIMIT 1)") . "
        WHERE (cash.order_id = orders.id) AND (cash.direction = 'in') AND (cash.doc_type = 'collection')
            AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions undone WHERE (undone.doc_type = 'cancel') AND (undone.doc_id = cash.id)))";

    $credited = pg_order_credited_unpaid_sql();
    $rest = 'GREATEST(0, ' . pg_order_cancel_asked_sql() . ' - ' . $credited . ')';

    return "COALESCE(NULLIF(CASE WHEN (orders.type = 'local') OR ((orders.payment_method = 'Offline Payment') AND (orders.erp_on_account = 0))
        THEN GREATEST(0, " . $settled . ' + ' . $free . ")
        WHEN (orders.payment_method = 'Offline Payment') AND (orders.paid_at > 0)
        THEN " . $rest . " END, 0),
        CASE WHEN (orders.type <> 'local') AND (orders.payment_method = 'Offline Payment') AND (orders.paid_at > 0) AND (" . $credited . ' > 0) THEN ' . $rest . ' END)';
}

/**
 * A receipt in another currency than the invoice's, in the invoice's: at the
 * rate of the day it came in, the invoice's where none is recorded or it was
 * booked one to one, as the order's ERP card counts it (erp_fx_money_sum()).
 * Whole units of a currency without decimals; money short of what the order
 * asked by no more than the rounding of a home cent hides is all of it. A
 * counter sale's counts at the invoice's rate, as its Payment card lists it
 * (pg_order_view_counter_tied_sql()). Pure.
 *
 * @param string $home  SQL of the home minor units
 * @param bool   $rated whether the query joins day_rate
 * @return string SQL over orders, bill and day_rate
 */
function pg_order_cancel_foreign_sql($home, $rated)
{
    $at_bill = '(' . $home . ' / NULLIF(bill.exchange_rate, 0))';

    if (!$rated) {
        return 'ROUND(' . $at_bill . ')';
    }

    $rate = '(CASE WHEN ABS(bill.exchange_rate - 1) < 0.000001 THEN 1 ELSE COALESCE(day_rate.rate, NULLIF(bill.exchange_rate, 0)) END)';
    $units = '(' . $home . ' / ' . $rate . ')';
    $asked = pg_order_cancel_asked_sql();

    return "(CASE WHEN orders.type = 'local' THEN ROUND(" . $at_bill . ")
                WHEN (" . $rate . " < 1) AND (ABS(" . $asked . " - " . $units . ") <= 0.5 / " . $rate . ") THEN " . $asked . "
                WHEN bill.currency IN ('" . implode("', '", pg_currency_whole_codes()) . "') THEN ROUND(ROUND(" . $units . ") / 100) * 100
                ELSE ROUND(" . $units . ") END)";
}

/**
 * What of a paid Offline Payment order was credited on its return invoices
 * and never paid: goods that went back before the payment. Its receipts are
 * that much short of what it asked; goods credited after a full payment leave
 * no such gap. Goods credited after the payment whose money was given back had
 * been paid for. With no receipt in the books the return invoices made by the
 * moment it was marked paid say it. What an exchange took is told apart
 * (pg_order_exchanged_away()). Pure.
 *
 * @return string SQL over the query's orders row, minor units
 */
function pg_order_credited_unpaid_sql()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    $received = 'CAST(' . pg_order_erp_received_amount_sql() . ' AS SIGNED)';
    $away = pg_order_return_paid_ready() ? ' - CAST(' . pg_order_exchanged_away_sql('orders.id', 1) . ' AS SIGNED)' : '';
    $returned = 'CAST(' . pg_order_erp_returned_amount_sql() . ' AS SIGNED)' . $away;
    $before = 'CAST(' . pg_order_erp_returned_amount_sql('orders', '(erp_invoices.created_at <= orders.paid_at)') . ' AS SIGNED)' . $away;

    $unpaid = 'GREATEST(' . $before . ', ' . $returned . ' - CAST(orders.refunded_amount AS SIGNED))';

    return '(CASE WHEN ' . $received . ' > 0 THEN GREATEST(0, LEAST(' . $unpaid . ', CAST(' . pg_order_money_asked_sql() . ' AS SIGNED) - ' . $received . '))
        ELSE GREATEST(0, ' . $before . ') END)';
}

/**
 * pg_order_credited_unpaid_sql() of one order; 0 for one that is not paid,
 * was paid through a payment service, or was sold at the counter.
 *
 * @param array $order the orders row
 * @return int minor units
 */
function pg_order_credited_unpaid(array $order)
{
    if (((string) ($order['payment_method'] ?? '') !== 'Offline Payment') || ((string) ($order['type'] ?? '') === 'local')
        || ((int) ($order['paid_at'] ?? 0) <= 0) || !pg_order_cancel_received_ready()) {
        return 0;
    }

    return max(0, (int) db_value('SELECT ' . pg_order_credited_unpaid_sql() . " FROM orders WHERE orders.id = '" . (int) $order['id'] . "'"));
}

/**
 * What the order asked for, the most of what came in that is its payment:
 * its total and, while its payment is not marked, the part its gift cards
 * left short (pg_order_cod_remainder()). Pure.
 *
 * @return string SQL over the query's orders row
 */
function pg_order_cancel_asked_sql()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    return '(CAST(' . pg_order_money_asked_sql() . ' AS SIGNED) + CASE WHEN orders.paid_at = 0 THEN CAST(orders.gift_card_short AS SIGNED) ELSE 0 END)';
}

/**
 * The payment money that came in of an order, at most what it asked for, NULL
 * where the books name no receipt. While the payment is not marked, a receipt
 * may be of the part its customer paid in the gift cards' place, which the
 * order owes back apart (pg_order_gift_card_came_sql()): the receipts are that
 * part's first. Pure.
 *
 * @return string SQL over the query's orders row
 */
function pg_order_cancel_came_sql()
{
    $rest = '(CASE WHEN orders.paid_at = 0 THEN ' . pg_order_gift_card_rest_sql() . ' ELSE 0 END)';

    return 'GREATEST(0, LEAST(' . pg_order_cancel_asked_sql() . ' + ' . $rest . ', ' . pg_order_cancel_received_sql() . ') - ' . $rest . ')';
}

/**
 * Whether the books can say what came in of an order.
 *
 * @return bool
 */
function pg_order_cancel_received_ready()
{
    return defined('ERP_ENABLED') && ERP_ENABLED && pg_order_erp_received_ready() && pg_schema_has('erp_cash_transactions', 'order_id')
        && pg_schema_has('orders', 'type') && pg_schema_has('orders', 'paid_at') && pg_schema_has('orders', 'erp_on_account') && pg_schema_has('orders', 'gift_card_short');
}

/**
 * What came in of one order, which is what it owes back once it is
 * cancelled, whether its payment is marked or not.
 *
 * @param array $order the orders row: id, payment_method, type (absent: not
 *                     known, so it is looked up)
 * @return int|null minor units, at most what the order asked for; null when
 *                  the books name no receipt, and its paid_at decides
 */
function pg_order_cancel_received(array $order)
{
    if (((int) ($order['id'] ?? 0) <= 0) || !pg_order_cancel_received_ready()
        || (((string) ($order['payment_method'] ?? '') !== 'Offline Payment') && ((string) ($order['type'] ?? 'local') !== 'local'))) {
        return null;
    }

    $received = db_value('SELECT ' . pg_order_cancel_came_sql() . " FROM orders WHERE orders.id = '" . (int) $order['id'] . "'");

    return is_numeric($received) ? max(0, (int) $received) : null;
}

/**
 * Whether a cancelled counter sale has nothing left to give back though the
 * books name no money of it: it was invoiced and never paid in full, and the
 * deposit pays another invoice by now or its receipt was cancelled. Such a
 * sale names no payment method, so without this its whole total would read as
 * owed. A transfer's mark (orders.paid_at) says it, and pg_refund_elsewhere()
 * asks there. Pure.
 *
 * @return string SQL over the query's orders row: 1 or 0
 */
function pg_order_cancel_nothing_left_sql()
{
    return "(CASE WHEN (orders.type = 'local') AND (orders.paid_at = 0)
            AND EXISTS (SELECT 1 FROM erp_invoices sale_bill WHERE (sale_bill.order_id = orders.id) AND (sale_bill.direction = 'sales') AND (sale_bill.doc_type = 'invoice'))
            AND (" . pg_order_cancel_received_sql() . ' IS NULL) THEN 1 ELSE 0 END)';
}

/**
 * pg_order_cancel_nothing_left_sql() of one order.
 *
 * @param array $order the orders row: id, paid_at, type (absent: looked up)
 * @return bool
 */
function pg_order_cancel_nothing_left(array $order)
{
    if (((int) ($order['id'] ?? 0) <= 0) || ((string) ($order['type'] ?? 'local') !== 'local')
        || ((int) ($order['paid_at'] ?? 0) > 0) || !pg_order_cancel_received_ready()) {
        return false;
    }

    return (int) db_value('SELECT ' . pg_order_cancel_nothing_left_sql() . " FROM orders WHERE orders.id = '" . (int) $order['id'] . "'") === 1;
}

/**
 * What came in of an order, over the query's orders row: a cancelled one's
 * receipts count off its invoice too (pg_order_cancel_received_sql()). Pure.
 *
 * @param bool $tied pg_order_cancel_received_ready()
 * @return string SQL, minor units
 */
function pg_order_part_payment_received_sql($tied)
{
    return $tied
        ? "(CASE WHEN orders.status = 'cancelled' THEN COALESCE(" . pg_order_cancel_received_sql() . ', ' . pg_order_erp_received_amount_sql() . ') ELSE ' . pg_order_erp_received_amount_sql() . ' END)'
        : pg_order_erp_received_amount_sql();
}

/**
 * The receipts and returns of many orders in one query. Pure.
 *
 * @param int[] $ids      orders.id
 * @param bool  $returned erp_invoices.parent_invoice_id exists
 * @param bool  $tied     pg_order_cancel_received_ready()
 * @return string SQL: id, received, returned
 */
function pg_order_part_payments_sql(array $ids, $returned = true, $tied = false)
{
    return "SELECT orders.id, " . pg_order_part_payment_received_sql($tied) . " AS received, "
        . ($returned ? pg_order_erp_returned_amount_sql() : '0') . " AS returned
        FROM orders WHERE orders.id IN (" . implode(', ', pg_order_list_ids($ids)) . ")";
}

/**
 * pg_order_part_payment_of() for the rows of a list: one query for all of
 * them, none when no row is an Offline Payment order.
 *
 * @param array $orders orders rows, each with its id
 * @return array order id => pg_order_part_payment(), only the partly paid
 */
function pg_order_part_payments(array $orders)
{
    $offline = array();

    foreach ($orders as $order) {
        if ((string) ($order['payment_method'] ?? '') === 'Offline Payment') {
            $offline[(int) ($order['id'] ?? 0)] = $order;
        }
    }

    unset($offline[0]);

    if (!$offline || !pg_order_erp_received_ready()) {
        return array();
    }

    $parts = array();

    foreach ((array) db_items(pg_order_part_payments_sql(array_keys($offline), pg_schema_has('erp_invoices', 'parent_invoice_id'), pg_order_cancel_received_ready())) as $row) {
        $part = pg_order_part_payment(array('returned' => (int) $row['returned']) + $offline[(int) $row['id']], (int) $row['received']);

        if ($part !== null) {
            $parts[(int) $row['id']] = $part;
        }
    }

    return $parts;
}

/**
 * The condition that a part of an order's transfer came while its payment
 * is not marked: pg_order_part_payment() with the state waiting or
 * cancelled. For an order whose gift cards were not short, which every
 * reader asks first. Pure.
 *
 * @param bool $returned erp_invoices.parent_invoice_id exists
 * @param bool $tied     pg_order_cancel_received_ready()
 * @return string SQL over orders
 */
function pg_order_part_payment_unmarked_sql($returned = true, $tied = false)
{
    $received = pg_order_part_payment_received_sql($tied);

    return "(orders.payment_method = 'Offline Payment' AND orders.paid_at = 0 AND " . $received . " > 0"
        . " AND (orders.status = 'cancelled' OR (orders.status IN ('complete', 'exported')"
        . " AND ((orders.refunded_amount > 0 AND orders.refunded_amount <= " . $received . ") OR orders.total > " . $received
        . ($returned ? " + " . pg_order_erp_returned_amount_sql() : '') . "))))";
}

/**
 * The Payment card's rows of View Order: what came in, and what is still to
 * be paid or, once the payment was marked, open on the invoice, with the way
 * to record the receipt of the rest for a viewer who may.
 *
 * @param array      $order       the orders row (its currency)
 * @param array|null $part        pg_order_part_payment()
 * @param string     $receipt_url pg_order_part_payment_receipt_url()
 * @return string HTML, '' for null
 */
function pg_order_part_payment_rows(array $order, $part, $receipt_url = '')
{
    if (!is_array($part)) {
        return '';
    }

    $amount = function ($minor) use ($order) {
        return '<span class="pg-tabular">' . h(pg_order_money($order, $minor)) . '</span>';
    };

    return pg_order_view_kv(lang('Received so far'), $amount($part['received']))
        . (($part['left'] > 0)
            ? pg_order_view_kv(($part['state'] === 'marked') ? lang('Open on the invoice') : lang('Still to be paid'), $amount($part['left'])
                . (($receipt_url !== '') ? '<br><a href="' . h($receipt_url) . '">' . h(lang('Record a Receipt')) . '</a>' : ''))
            : '');
}

/**
 * Record a Receipt for the rest of a partly paid order's invoice, back to the
 * order once saved. A receipt that closes the invoice of an order already
 * marked paid leaves its paid date alone (pg_order_mark_paid()).
 *
 * @param array      $order   the orders row, with id and erp_invoice_id
 * @param array|null $part    pg_order_part_payment()
 * @param bool|null  $can_record given right; null reads the viewer's
 *                            (erp_can_record_receipt())
 * @return string '' when nothing is open or the viewer may not record it
 */
function pg_order_part_payment_receipt_url(array $order, $part, $can_record = null)
{
    if (!is_array($part) || ($part['left'] <= 0) || ((int) ($order['erp_invoice_id'] ?? 0) <= 0)) {
        return '';
    }

    if ($can_record === null) {
        if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
            return '';
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        $can_record = erp_can_record_receipt();
    }

    return $can_record
        ? 'add_erp_receipt.php?direction=collection&invoice_id=' . (int) $order['erp_invoice_id'] . '&back_order=' . (int) ($order['id'] ?? 0)
        : '';
}

/**
 * The question Payment Received asks of an order that is partly paid, or
 * paid on delivery: that one names the amount to collect, as the carrier's
 * list does, and no bank transfer. A booking's deposit paid on arrival has
 * its own. Plain text.
 *
 * @param array      $order  the orders row (its currency)
 * @param array|null $part   pg_order_part_payment()
 * @param bool|null  $cod_on pg_cod_event_on(), read when null
 * @return string '' for a bank transfer
 */
function pg_order_part_payment_question(array $order, $part, $cod_on = null)
{
    if ($part === null) {
        if (pg_order_paid_on_arrival($order)) {
            return lang('Record that the deposit of this booking has been paid?');
        }

        if (!pg_order_row_is_cod($order, $cod_on)) {
            return '';
        }

        if (!isset($order['returned']) && ((int) ($order['erp_invoice_id'] ?? 0) > 0)) {
            $order['returned'] = pg_order_erp_returned((int) ($order['id'] ?? 0));
        }

        return lang(array(
            'string' => 'Record that the {var:1} collected on delivery for this order has arrived?',
            'vars' => array(pg_order_money($order, pg_order_cod_remainder($order))),
        ));
    }

    if (!is_array($part) || ($part['state'] !== 'waiting') || ($part['left'] <= 0)) {
        return '';
    }

    return lang(array(
        'string' => 'Only {var:1} came in and {var:2} is still to be paid. Mark this order paid all the same? Its invoice stays open for the rest until a receipt is recorded.',
        'vars' => array(pg_order_money($order, $part['received']), pg_order_money($order, $part['left'])),
    ));
}

/**
 * The question asked before the payment an order waits for is recorded, by
 * View Order's Payment Received and by a proposed change. Plain text.
 *
 * @param array $order orders row; part_payment (pg_order_part_payment_of())
 *                     is read when it is not there
 * @return string
 */
function pg_order_payment_question(array $order)
{
    if (pg_order_gift_card_short_waits($order)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

        return pg_order_short_text($order, 'question');
    }

    if (pg_order_payment_pending($order)) {
        return (pg_order_payment_pending_service($order) === 'stripe') ? lang('Record that Stripe completed the payment for this order?') : lang('Record that PayPal completed the payment for this order?');
    }

    $question = pg_order_part_payment_question($order, array_key_exists('part_payment', $order) ? $order['part_payment'] : pg_order_part_payment_of($order));

    if ($question !== '') {
        return $question;
    }

    if (pg_order_card_uncharged($order)) {
        return lang('Record that the card of this order has been charged?');
    }

    return !empty($order['erp_on_account'])
        ? lang('Record that this order, put on the customer\'s account, has been paid? A receipt recorded for its invoice does this by itself, and the order is sent without it.')
        : lang('Record that the bank transfer for this order has arrived?');
}

/**
 * The notice of a partly paid order at the top of My Account's order page.
 * Drawn by the page and not by its layout, so that a custom layout saved
 * earlier carries it (pg_order_page_state_html()). Nothing once the store
 * marked the order paid: the rest is then between it and its books.
 *
 * @param array|null    $part  pg_order_part_payment()
 * @param callable|null $money minor units to HTML; null prints as the page's
 *                             totals do
 * @return string HTML, '' when there is nothing to say
 */
function pg_order_part_payment_notice($part, $money = null)
{
    if (!is_array($part) || ($part['state'] !== 'waiting') || ($part['left'] <= 0)) {
        return '';
    }

    if ($money === null) {
        $money = function ($minor) {
            return prepare_price_for_output($minor, false, '', 'html');
        };
    }

    return '<div class="order_state order_part_payment alert alert-warning" role="status" style="margin-bottom: 15px">' /* @pg-site-output */
        . '<strong>' . h(lang('Partially paid')) . '</strong><br />'
        . h(lang('Received so far')) . ': ' . $money($part['received']) . '<br />'
        . h(lang('Still to be paid')) . ': ' . $money($part['left']) . '</div>';
}
