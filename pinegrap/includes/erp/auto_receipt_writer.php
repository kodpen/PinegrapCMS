<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the receipt a paid order writes by itself, into the till named for
 * its payment method and currency (includes/erp/auto_receipts.php).
 *
 * One receipt for one payment: erp_order_payment_has_receipt() says whether
 * the order's payment has one, whoever wrote it, and it is asked under the
 * order's invoicing lock. The receipt names its order
 * (erp_cash_transactions.order_id) and nobody as its writer (created_by 0);
 * by the two it is found again, by the invoice issued later and by the refund
 * that takes the money back (includes/erp/auto_receipt_back.php). It is never
 * edited.
 *
 * It is for what the provider or the shop took, never for the part a gift
 * card paid (erp_settle_gift_card()), on the account the order's invoice is
 * or would be written to.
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
 * Whether an order's payment has a receipt: money that stands on its invoice
 * or was recorded for the order, and did not all go back. A gift card's part
 * and a closed remainder are no receipt. An invoice of several orders counts
 * with the order's own share, once it is paid. The one reader of this
 * question.
 *
 * @param int $order_id
 * @return bool
 */
function erp_order_payment_has_receipt($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return false;
    }

    $invoice_id = erp_invoice_for_order($order_id);
    $in = 0;
    $out = 0;

    if (($invoice_id > 0) && (erp_order_shared_invoice($order_id) !== null)) {
        $in = pg_order_erp_received($order_id);
    } elseif ($invoice_id > 0) {
        $in = (int) db_value("SELECT " . pg_erp_settled_sql("e.invoice_id = '" . $invoice_id . "'
            AND NOT EXISTS (SELECT 1 FROM erp_account_transactions t WHERE t.id = e.account_txn_id AND t.doc_type IN ('gift_card', 'remainder'))", '', 'amount_base'));
    }

    foreach ((array) db_items("SELECT c.direction, c.amount_base FROM erp_cash_transactions c
        WHERE c.order_id = '" . $order_id . "'
          AND ((c.direction = 'in' AND c.doc_type = 'collection') OR (c.direction = 'out' AND c.doc_type = 'payment'))
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id)
          AND " . pg_erp_settled_sql("e.invoice_id = '" . $invoice_id . "' AND " . pg_erp_settled_receipt_sql('c.id')) . " = 0") as $row) {
        if ((string) $row['direction'] === 'in') {
            $in += (int) $row['amount_base'];
        } else {
            $out += (int) $row['amount_base'];
        }
    }

    return $in > $out;
}

/**
 * The receipts an order wrote by itself that stand, oldest first.
 *
 * @param int $order_id
 * @return array id, cash_account_id, account_id, amount, amount_base,
 *               currency, exchange_rate, exchange_rate_date,
 *               exchange_rate_source, payment_method, txn_id (its row on the
 *               account)
 */
function erp_auto_receipts_of_order($order_id)
{
    if (((int) $order_id <= 0) || !erp_overdue_column_exists('erp_cash_transactions', 'order_id')) {
        return array();
    }

    return (array) db_items("SELECT c.id, c.cash_account_id, c.account_id, c.amount, c.amount_base, c.currency,
            c.exchange_rate, c.exchange_rate_date, c.exchange_rate_source, c.payment_method, t.id AS txn_id
        FROM erp_cash_transactions c
        INNER JOIN erp_account_transactions t ON t.doc_type = 'collection' AND t.doc_id = c.id
        WHERE c.order_id = '" . (int) $order_id . "' AND c.direction = 'in' AND c.doc_type = 'collection' AND c.created_by = 0
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id)
        ORDER BY c.id ASC");
}

/**
 * Why an order writes no receipt by itself whatever its tills are, '' when it
 * may. Pure.
 *
 * @param array $order       orders row
 * @param int   $books_start erp_books_start_time(), 0 for none
 * @return string status, counter_sale, marketplace, account, unpaid,
 *                invoiced_outside, sent_again, before_books, no_method or ''
 */
function erp_auto_receipt_left_reason(array $order, $books_start = 0)
{
    if (!in_array((string) ($order['status'] ?? ''), erp_order_billable_statuses(), true)) {
        return 'status';
    }

    // The cashier chose the till of a counter sale; a marketplace's money
    // comes with its payout.
    if ((string) ($order['type'] ?? '') === 'local') {
        return 'counter_sale';
    }

    if ((string) ($order['type'] ?? '') === 'marketplace') {
        return 'marketplace';
    }

    if (!empty($order['erp_on_account'])) {
        return 'account';
    }

    if ((int) ($order['paid_at'] ?? 0) <= 0) {
        return 'unpaid';
    }

    // No invoice of such an order comes into these books, so its money would
    // stay on the account as credit.
    $kept_out = erp_order_kept_out($order, $books_start);

    if ($kept_out !== '') {
        return $kept_out;
    }

    return (trim((string) ($order['payment_method'] ?? '')) === '') ? 'no_method' : '';
}

/**
 * What the provider or the shop took for an order, minor units of the order's
 * currency. orders.total has the gift cards off already. The part they left
 * unpaid came with an offline payment (a transfer, the money at the door);
 * beside a payment a provider took it came some other way, which nothing on
 * the order names. Goods returned before an offline payment were not paid
 * for. Pure.
 *
 * @param array $order    orders row: payment_method, total, gift_card_discount, gift_card_short
 * @param int   $redeemed what the gift cards gave
 * @param int   $returned pg_order_erp_returned()
 * @return int never below 0
 */
function erp_auto_receipt_amount(array $order, $redeemed, $returned = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $amount = pg_order_money_asked($order);

    // A return paid the rest of an exchange order: only the difference came
    // in, and only once it was paid.
    if (pg_order_short_reason($order) === 'exchange') {
        return max(0, $amount - (int) $returned);
    }

    if ((string) ($order['payment_method'] ?? '') === 'Offline Payment') {
        $amount += max(0, (int) ($order['gift_card_discount'] ?? 0) - (int) $redeemed - (int) ($order['gift_card_short'] ?? 0)) - (int) $returned;
    }

    return max(0, $amount);
}

/**
 * How the money came, as a till movement words it. Pure.
 *
 * @param string $method erp_auto_receipt_method()
 * @param string $kind   erp_cash_accounts.kind
 * @return string one of erp_cash_payment_methods()
 */
function erp_auto_receipt_cash_method($method, $kind)
{
    if ((string) $kind === 'cash') {
        return 'cash';
    }

    if ((string) $method === 'Credit/Debit Card') {
        return 'card';
    }

    // At the counter the till says how: a terminal's money is a card's.
    if ((string) $method === ERP_AUTO_RECEIPTS_ARRIVAL) {
        return erp_till_usual_method($kind);
    }

    return in_array((string) $method, array('Offline Payment', ERP_AUTO_RECEIPTS_COD), true) ? 'transfer' : 'other';
}

/**
 * The rate a receipt is recorded at. A payment made with the order takes the
 * order's own, as its invoice does; one that came later the rate recorded for
 * its day, or the order's where none is. Pure.
 *
 * @param array       $money  erp_order_invoice_currency()
 * @param string      $placed Y-m-d, the order's day
 * @param string      $paid   Y-m-d, the payment's day
 * @param array|false $known  erp_fx_rate_for() of the payment's day
 * @return array exchange_rate, exchange_rate_date, exchange_rate_source
 */
function erp_auto_receipt_rate(array $money, $placed, $paid, $known)
{
    if (($money['source'] !== 'base') && ((string) $placed !== (string) $paid)
        && is_array($known) && ((float) ($known['rate'] ?? 0) > 0)) {
        return array(
            'exchange_rate' => (float) $known['rate'],
            'exchange_rate_date' => (string) $known['rate_date'],
            'exchange_rate_source' => (string) $known['source'],
        );
    }

    return array(
        'exchange_rate' => (float) $money['rate'],
        'exchange_rate_date' => ($money['rate_date'] !== '') ? (string) $money['rate_date'] : (string) $paid,
        'exchange_rate_source' => (string) $money['source'],
    );
}

/**
 * What the receipt of an order would be, before any account is looked for.
 *
 * @param array $order orders row
 * @return array skipped (erp_auto_receipt_left_reason(), 'nothing', or ''),
 *               method, money (erp_order_invoice_currency()), amount, till
 *               (0 for none), reason (erp_auto_receipt_till())
 */
function erp_auto_receipt_ask(array $order)
{
    $ask = array('skipped' => erp_auto_receipt_left_reason($order, erp_books_start_time(erp_books_start_date())),
        'method' => '', 'money' => array(), 'amount' => 0, 'till' => 0, 'reason' => '');

    if ($ask['skipped'] !== '') {
        return $ask;
    }

    $order_id = (int) $order['id'];
    $offline = ((string) $order['payment_method'] === 'Offline Payment');
    $ask['amount'] = erp_auto_receipt_amount(
        $order,
        $offline ? (int) db_value("SELECT " . pg_order_gift_card_redeemed_sql("'" . $order_id . "'")) : 0,
        $offline ? pg_order_erp_returned($order_id) : 0
    );

    if ($ask['amount'] <= 0) {
        $ask['skipped'] = 'nothing';

        return $ask;
    }

    $ask['method'] = erp_auto_receipt_method($order['payment_method'], $order['erp_on_account'] ?? 0, pg_cod_event_on(), pg_order_hands_over($order_id), pg_order_paid_on_arrival($order));
    $ask['money'] = erp_order_invoice_currency($order, erp_base_currency());

    return erp_auto_receipt_till($ask['method'], $ask['money']['currency']) + $ask;
}

/**
 * Write the receipt of an order's payment, unless it has one.
 *
 * Two requests that find one order paid (a provider's message delivered
 * twice, the buyer's return beside it) wait for each other at the order's
 * invoicing lock, and the second finds the first one's receipt. An invoice
 * issued at the same moment waits there too, and then takes the receipt
 * (erp_auto_receipt_tie()).
 *
 * @param int $order_id
 * @return array done (bool), skipped (reason code or ''), cash_id, error
 */
function erp_auto_receipt_for_order($order_id)
{
    $order_id = (int) $order_id;
    $answer = array('done' => false, 'skipped' => '', 'cash_id' => 0, 'error' => '');

    // Without the column a receipt could not be found again.
    if (!erp_overdue_column_exists('erp_cash_transactions', 'order_id')) {
        return array('skipped' => 'schema') + $answer;
    }

    $locked = erp_order_invoice_lock($order_id);

    if ($locked === 0) {
        $answer['error'] = erp_notice_text(erp_notice_key('order_busy'));
        erp_auto_receipt_refused($order_id, $answer['error']);

        return $answer;
    }

    try {
        return erp_auto_receipt_for_order_locked($order_id) + $answer;
    } finally {
        if ($locked === 1) {
            erp_order_invoice_lock($order_id, false);
        }
    }
}

/**
 * What of an exchange order's difference no receipt brought yet, once money
 * stands on its invoice.
 *
 * @param array $order  orders row
 * @param int   $amount the difference, recorded as paid
 * @return int|null null for any other order, and with no money on the invoice
 */
function erp_auto_receipt_exchange_rest(array $order, $amount)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $invoice_id = (pg_order_return_paid($order) > 0) ? erp_invoice_for_order((int) $order['id']) : 0;

    if (($invoice_id <= 0) || ((int) db_value('SELECT ' . pg_erp_settled_sql("e.invoice_id = '" . $invoice_id . "'")) <= 0)) {
        return null;
    }

    return max(0, (int) $amount - pg_order_exchange_received((int) $order['id']));
}

/**
 * erp_auto_receipt_for_order(), once the order's lock is held.
 *
 * @param int $order_id
 * @return array the keys of its answer that are not empty
 */
function erp_auto_receipt_for_order_locked($order_id)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1");

    if (!is_array($order)) {
        return array('skipped' => 'missing');
    }

    $ask = erp_auto_receipt_ask($order);

    if ($ask['skipped'] !== '') {
        return array('skipped' => $ask['skipped']);
    }

    // Which order a receipt pays is not kept on an invoice of several orders:
    // a person records it there (erp_auto_receipt_shared_waits()).
    if (erp_order_shared_invoice($order_id) !== null) {
        return array('skipped' => 'shared');
    }

    // The receipts on an exchange order's invoice may pay the return's part,
    // or only some of the difference: the rest of it has none yet.
    $rest = erp_auto_receipt_exchange_rest($order, $ask['amount']);

    if (($rest !== null) ? ($rest <= 0) : erp_order_payment_has_receipt($order_id)) {
        return array('skipped' => 'receipted');
    }

    if ($rest !== null) {
        $ask['amount'] = $rest;
    }

    // Its payment had its receipt, and the money went back since.
    if (($rest === null) && !empty(erp_auto_receipts_of_order($order_id))) {
        return array('skipped' => 'given_back');
    }

    // The order's ERP card says which (erp_auto_receipt_card_note()).
    if ($ask['till'] <= 0) {
        return array('skipped' => 'till_' . $ask['reason']);
    }

    $fail = function ($error) use ($order_id) {
        erp_auto_receipt_refused($order_id, $error);

        return array('error' => $error);
    };

    $invoice_id = erp_invoice_for_order($order_id);
    $invoice = ($invoice_id > 0) ? erp_receipt_invoice_row($invoice_id) : null;
    $long_address = '';
    $account_id = is_array($invoice) ? (int) $invoice['account_id'] : erp_order_invoice_account_id($order);

    if ($account_id <= 0) {
        $account_id = erp_account_for_contact((int) $order['contact_id'], 0, $order, $long_address);
    }

    if ($account_id <= 0) {
        if ($long_address !== '') {
            return $fail(erp_notice_text(erp_notice_key('account_address_long', array(erp_account_address_max()))));
        }

        return $fail(erp_notice_text(erp_order_no_account_key($order)));
    }

    $money = $ask['money'];
    $paid = date('Y-m-d', (int) $order['paid_at']);

    // An invoice this money cannot close leaves it on the account, where it
    // is seen.
    if (is_array($invoice) && (erp_receipt_invoice_refusal($invoice, $account_id, $money['currency'], true) !== '')) {
        $invoice = null;
    }

    // With foreign currencies off a receipt takes its invoice's own rate
    // (erp_receipt_money()).
    $rate = (is_array($invoice) && !erp_fx_enabled()) ? array() : erp_auto_receipt_rate(
        $money,
        date('Y-m-d', (int) $order['order_date']),
        $paid,
        ($money['source'] !== 'base') ? erp_fx_rate_for($money['currency'], $paid) : false
    );
    $till = db_item("SELECT name, kind FROM erp_cash_accounts WHERE id = '" . (int) $ask['till'] . "' LIMIT 1");
    $reference = trim((string) ($order['transaction_id'] ?? ''));

    $posted = erp_post_receipt(array(
        'direction' => 'collection',
        'account_id' => $account_id,
        'cash_account_id' => (int) $ask['till'],
        'amount' => $ask['amount'],
        'doc_date' => $paid,
        'currency' => $money['currency'],
        'payment_method' => erp_auto_receipt_cash_method($ask['method'], (string) ($till['kind'] ?? '')),
        'description' => mb_substr(pg_log_lang(array('string' => 'Order #{var:1}', 'vars' => array((string) $order['order_number'])))
            . (($reference !== '') ? ' · ' . $reference : ''), 0, 255),
        'invoice_id' => is_array($invoice) ? (int) $invoice['id'] : 0,
        'order_id' => (int) $order_id,
        'created_by' => 0,
    ) + $rate);

    if (empty($posted['success'])) {
        return $fail((string) $posted['error']);
    }

    log_activity(pg_log_lang(array(
        'string' => 'Order (#{var:1}) was paid: receipt #{var:2} was written into {var:3} automatically.',
        'vars' => array((string) $order['order_number'], (int) $posted['cash_id'], (string) ($till['name'] ?? '')),
    )));

    return array('done' => true, 'cash_id' => (int) $posted['cash_id']);
}

/**
 * Say in the site log that a payment got no receipt although a till is named
 * for it.
 *
 * @param int    $order_id
 * @param string $reason
 * @return void
 */
function erp_auto_receipt_refused($order_id, $reason)
{
    log_activity(pg_log_lang(array(
        'string' => 'Order (#{var:1}) was paid, but its receipt could not be written automatically: {var:2}',
        'vars' => array((string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1"), trim((string) $reason)),
    )));
}

/**
 * Tie the receipts an order wrote by itself to the invoice issued after them.
 * Called under the order's invoicing lock, once the invoice is committed: a
 * receipt that cannot be tied leaves the invoice open and is said in the log.
 *
 * @param int $order_id
 * @param int $invoice_id
 * @param int $created_by who issued the invoice
 * @return int how much was tied, minor units of the invoice's currency
 */
function erp_auto_receipt_tie($order_id, $invoice_id, $created_by = 0)
{
    $tied = 0;

    foreach (erp_auto_receipts_of_order($order_id) as $receipt) {
        $amount = min(erp_txn_unallocated((int) $receipt['txn_id']), erp_invoice_open_amount((int) $invoice_id));

        if ($amount <= 0) {
            continue;
        }

        $done = erp_settlement_allocate(array(
            'invoice_id' => (int) $invoice_id,
            'account_txn_id' => (int) $receipt['txn_id'],
            'amount' => $amount,
            'created_by' => (int) $created_by,
        ));

        if (empty($done['success'])) {
            log_activity(pg_log_lang(array(
                'string' => 'Receipt #{var:1} could not be tied to the invoice of its order: {var:2}',
                'vars' => array((int) $receipt['id'], (string) $done['error']),
            )));
            continue;
        }

        $tied += $amount;

        // Announced without an invoice when it was written, so the connected
        // accounting service has not heard of this payment.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync.php');
        pg_accounting_sync_erp_event('erp.receipt.created', array('id' => (int) $receipt['id'], 'invoice_id' => (int) $invoice_id));
    }

    return $tied;
}

/**
 * Whether an unpaid order whose receipt stands is still waiting for its
 * payment. A counter sale whose receipts cover its total is not: they are its
 * payment, as its Payment card reads them. Pure.
 *
 * @param array    $order    orders row: type, total
 * @param int|null $received pg_counter_sale_received()'s, minor units; null
 *                           when it is not known
 * @return bool
 */
function erp_auto_receipt_waits_again(array $order, $received)
{
    return ((string) ($order['type'] ?? '') !== 'local') || ($received === null) || ((int) $received < (int) $order['total']);
}

/**
 * The note of an order paid on its own whose invoice of several orders was
 * cancelled: no receipt was written while it stood on that invoice, and none
 * is written afterwards.
 *
 * @param array $order orders row
 * @return string HTML, '' when there is nothing to say
 */
function erp_auto_receipt_freed_note(array $order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $order_id = (int) $order['id'];

    if (((int) $order['paid_at'] <= 0) || !in_array((string) $order['status'], erp_order_billable_statuses(), true)
        || (pg_order_money_asked($order) <= 0) || (erp_invoice_of_order($order_id) > 0)) {
        return '';
    }

    $invoices = erp_sales_invoices_of_order($order_id);
    $number = $invoices ? (string) db_value("SELECT full_number FROM erp_invoices
        WHERE id IN (" . implode(', ', $invoices) . ") AND order_id = 0 AND status = 'cancelled'
        ORDER BY id DESC LIMIT 1") : '';

    if (($number === '') || erp_order_payment_has_receipt($order_id)) {
        return '';
    }

    $account_id = erp_order_invoice_account_id($order);

    return erp_auto_receipt_note_html(
        lang(array('string' => 'This order was paid while it stood on invoice {var:1} with other orders. That invoice was cancelled, and the payment has no receipt.', 'vars' => array($number))),
        erp_can_record_receipt() ? array(array('label' => lang('Record a Receipt'), 'url' => 'add_erp_receipt.php?direction=collection&'
            . (($account_id > 0) ? 'account_id=' . $account_id . '&' : '') . 'back_order=' . $order_id)) : array()
    );
}

/**
 * What the order's ERP card says about its payment's receipt: that none was
 * written for want of a till, with the way to the setting and to recording it
 * by hand, that one still stands while the order waits for its payment again,
 * or that a refund did not leave the till. '' when there is nothing to say.
 *
 * @param int $order_id
 * @return string HTML
 */
function erp_auto_receipt_card_note($order_id)
{
    $waits = erp_auto_receipt_shared_note($order_id);

    if ($waits !== '') {
        return $waits;
    }

    if (!erp_auto_receipts_ready()) {
        return '';
    }

    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1");

    if (!is_array($order)) {
        return '';
    }

    if (((int) $order['paid_at'] <= 0) && in_array((string) $order['status'], erp_order_billable_statuses(), true)) {
        $standing = erp_auto_receipts_of_order($order_id);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale.php');

        return (empty($standing) || !erp_auto_receipt_waits_again($order, pg_counter_sale_received(array($order_id))[(int) $order_id] ?? null)) ? '' : erp_auto_receipt_note_html(
            lang(array('string' => 'Receipt #{var:1}, written when this order was marked paid, still stands, while the order waits for its payment again. Cancel it if the money did not arrive.', 'vars' => array((int) $standing[0]['id']))),
            erp_can_open_receipt() ? array(array('label' => lang('Open the receipt'), 'url' => 'erp_receipt.php?id=' . (int) $standing[0]['id'])) : array()
        );
    }

    // Said with the switch off too: the receipt it is about was written.
    $back = erp_auto_receipt_back_note($order);

    if ($back === '') {
        $back = erp_auto_receipt_freed_note($order);
    }

    if (($back !== '') || !erp_auto_receipts_settings()['on']) {
        return $back;
    }

    $ask = erp_auto_receipt_ask($order);

    if ($ask['skipped'] !== '') {
        return '';
    }

    $invoice_id = erp_invoice_for_order($order_id);
    $reason = $ask['reason'];

    // Without an invoice to close, a receipt needs its currency in the ERP.
    if (($ask['till'] > 0) && ($invoice_id <= 0) && !erp_fx_currency_allowed($ask['money']['currency'])) {
        $reason = 'foreign';
    }

    if (($reason === '') || erp_order_payment_has_receipt($order_id) || !empty(erp_auto_receipts_of_order($order_id))) {
        return '';
    }

    $links = array();
    $settings = erp_auto_receipts_settings_url();

    if (($settings !== '') && ($reason !== 'foreign')) {
        $links[] = array('label' => lang('Choose the till'), 'url' => $settings);
    }

    if (erp_can_record_receipt() && ($reason !== 'foreign')) {
        $account_id = erp_order_invoice_account_id($order);
        $links[] = array('label' => lang('Record a Receipt'), 'url' => 'add_erp_receipt.php?direction=collection&'
            . (($invoice_id > 0) ? 'invoice_id=' . $invoice_id . '&' : (($account_id > 0) ? 'account_id=' . $account_id . '&' : '')) . 'back_order=' . (int) $order_id);
    }

    return erp_auto_receipt_note_html(erp_auto_receipt_till_text(
        $reason,
        erp_auto_receipt_method_label($ask['method']),
        $ask['money']['currency']
    ), $links);
}

/**
 * Whether the payment a service took for one order still waits for its receipt
 * on the invoice the order shares. A receipt of the order's total is that
 * payment, one receipt for one order, and so is one of all the paid orders
 * together, as a service pays out. Pure.
 *
 * @param int   $order_id
 * @param array $paid      paid orders of the open invoice: id => total, the
 *                         first paid first
 * @param int[] $receipts  what each receipt pays on the invoice
 * @return bool
 */
function erp_auto_receipt_shared_waits($order_id, array $paid, array $receipts)
{
    if (!isset($paid[$order_id]) || ((int) $paid[$order_id] <= 0) || in_array(array_sum($paid), array_map('intval', $receipts), true)) {
        return false;
    }

    $same = array_keys(array_map('intval', $receipts), (int) $paid[$order_id], true);
    $place = array_search((int) $order_id, array_keys($paid, $paid[$order_id]), true);

    return $place >= count($same);
}

/**
 * The paid orders of an invoice of several whose payment has no receipt on it
 * yet (erp_auto_receipt_shared_waits()). The order's ERP card and everything
 * that asks the customer for money read it here, so an order is paid for the
 * customer as long as its card says that the receipt is missing. A cancelled
 * order has no such note and comes after the others: what is said of them does
 * not hang on it. Pure.
 *
 * @param array $orders    the invoice's orders: id, status, paid_at, total
 * @param int[] $receipts  what each receipt pays on the invoice
 * @return array  order id => true
 */
function erp_auto_receipt_shared_waiting(array $orders, array $receipts)
{
    usort($orders, function ($a, $b) {
        return ((int) $a['paid_at'] - (int) $b['paid_at']) ?: ((int) $a['id'] - (int) $b['id']);
    });

    $paid = array();
    $cancelled = array();

    foreach ($orders as $order) {
        if (((int) $order['paid_at'] > 0) && ((string) $order['status'] === 'cancelled')) {
            $cancelled[(int) $order['id']] = (int) $order['total'];
        } elseif ((int) $order['paid_at'] > 0) {
            $paid[(int) $order['id']] = (int) $order['total'];
        }
    }

    $waiting = array();

    foreach ($paid + $cancelled as $order_id => $total) {
        if (erp_auto_receipt_shared_waits($order_id, isset($paid[$order_id]) ? $paid : $paid + $cancelled, $receipts)) {
            $waiting[$order_id] = true;
        }
    }

    return $waiting;
}

/**
 * What each receipt put on these invoices and took off them, by day.
 *
 * @param int[] $invoice_ids
 * @return array  invoice id => [[receipt, date, amount], ...]
 */
function erp_auto_receipt_shared_moves(array $invoice_ids)
{
    $moves = array();

    foreach ($invoice_ids ? (array) db_items("SELECT s.invoice_id, s.account_txn_id, s.doc_date, s.amount
        FROM " . pg_erp_settlement_days_sql('e.invoice_id IN (' . implode(',', array_map('intval', $invoice_ids)) . ')') . " s
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id AND t.doc_type = 'collection'") : array() as $row) {
        $moves[(int) $row['invoice_id']][] = array('receipt' => (int) $row['account_txn_id'], 'date' => (string) $row['doc_date'], 'amount' => (int) $row['amount']);
    }

    return $moves;
}

/**
 * What each receipt pays on an invoice; one taken back whole pays nothing.
 * Pure.
 *
 * @param array  $moves  of erp_auto_receipt_shared_moves(), one invoice's
 * @param string $day    Y-m-d, as it stood that day; '' for now
 * @return int[]
 */
function erp_auto_receipt_shared_receipts(array $moves, $day = '')
{
    $receipts = array();

    foreach ($moves as $move) {
        if (($day === '') || ($move['date'] <= $day)) {
            $receipts[$move['receipt']] = ($receipts[$move['receipt']] ?? 0) + $move['amount'];
        }
    }

    return array_values(array_filter($receipts));
}

/**
 * The note of an order paid through a service while the invoice it shares with
 * other orders is open: the invoice has no receipt of that money yet.
 *
 * @param int $order_id
 * @return string HTML, '' when there is nothing to say
 */
function erp_auto_receipt_shared_note($order_id)
{
    $shared = pg_schema_has('orders', 'paid_at') ? erp_order_shared_invoice($order_id) : null;

    if (($shared === null) || !in_array($shared['status'], array('issued', 'partially_paid'), true)) {
        return '';
    }

    $paid = array_column((array) db_items("SELECT id, status, paid_at, total FROM orders
        WHERE id IN (" . implode(', ', $shared['orders']) . ") AND paid_at > 0 AND status <> 'cancelled'"), null, 'id');

    if (!isset($paid[(int) $order_id])) {
        return '';
    }

    $moves = erp_auto_receipt_shared_moves(array((int) $shared['id']));

    if (!isset(erp_auto_receipt_shared_waiting($paid, erp_auto_receipt_shared_receipts($moves[(int) $shared['id']] ?? array()))[(int) $order_id])) {
        return '';
    }

    return erp_auto_receipt_note_html(
        lang(array('string' => 'This order was paid on its own, but invoice {var:1}, which it shares with other orders, has no receipt of that payment. Record it on the invoice, or the invoice stays open.', 'vars' => array($shared['full_number']))),
        erp_can_record_receipt() ? array(array('label' => lang('Record a Receipt'), 'url' => 'add_erp_receipt.php?direction=collection&invoice_id=' . (int) $shared['id'] . '&amount=' . (int) $paid[(int) $order_id]['total'] . '&back_order=' . (int) $order_id)) : array()
    );
}

/**
 * Why a payment got no receipt, for the order's ERP card. Pure but for
 * lang().
 *
 * @param string $reason   erp_auto_receipt_till(): none, deleted, closed or
 *                         currency; foreign: the ERP does not take the currency
 * @param string $method   the payment method's label
 * @param string $currency
 * @return string plain text
 */
function erp_auto_receipt_till_text($reason, $method, $currency)
{
    $vars = array((string) $method, (string) $currency);

    switch ((string) $reason) {
        case 'deleted':
            return lang(array('string' => 'No receipt was written for this payment: the till named for {var:1} in {var:2} was deleted.', 'vars' => $vars));
        case 'foreign':
            return lang(array('string' => 'No receipt was written for this payment: the ERP takes no money in {var:1} before the order has its invoice. Issue the invoice, then record its receipt.', 'vars' => array((string) $currency)));
        case 'closed':
            return lang(array('string' => 'No receipt was written for this payment: the till named for {var:1} in {var:2} was taken off.', 'vars' => $vars));
        case 'currency':
            return lang(array('string' => 'No receipt was written for this payment: the till named for {var:1} is not kept in {var:2} any more.', 'vars' => $vars));
        default:
            return lang(array('string' => 'No receipt was written for this payment: no till is named for {var:1} in {var:2}.', 'vars' => $vars));
    }
}

/**
 * The note's frame on the order's ERP card. Pure.
 *
 * @param string $text  plain text
 * @param array  $links label, url
 * @return string HTML
 */
function erp_auto_receipt_note_html($text, array $links)
{
    $buttons = '';

    foreach ($links as $link) {
        $buttons .= '<a href="' . h($link['url']) . '" class="pg-button pg-button-quiet pg-button-sm">' . h($link['label']) . '</a>';
    }

    return '
    <div class="px-5 pb-5">
        <div class="alert theme-warning d-flex align-items-start gap-3 mb-0" role="status">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <div class="flex-grow-1 min-w-0">' . h($text) . (($buttons !== '') ? '
                <div class="d-flex flex-wrap gap-3 mt-3">' . $buttons . '</div>' : '') . '
            </div>
        </div>
    </div>';
}
