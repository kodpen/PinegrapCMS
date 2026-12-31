<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Payment Received for many orders at once: the money a carrier collected at
 * the door, or many bank transfers read off one statement. The orders list's
 * bulk bar uses it (edit_orders.php).
 *
 * pg_order_payments_review() says what would be recorded and writes nothing.
 * pg_order_payments_record() records a list, one order after another, through
 * pg_order_payments_record_one(), which records what the order screen's own
 * Payment Received records (pg_order_record_payment()) and, when a till is
 * named, a receipt on the order's ERP invoice. A caller needs only order ids
 * and, where it knows them, the amounts. A fee kept from the payment is one
 * expense out of the same till (pg_order_payments_fee(), checked before the
 * first order is recorded, and pg_order_payments_fee_record() after the last).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_auto_receipt.php');

/**
 * How many orders one run takes: each may issue an invoice and send a mail.
 *
 * @return int
 */
function pg_order_payments_max()
{
    return 500;
}

/**
 * Whether the viewer is asked for a till and a date: the ERP is on and they
 * may record a receipt. The ERP's functions are loaded when it is on.
 *
 * @return bool
 */
function pg_order_payments_receipts_on()
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    return erp_can_record_receipt();
}

/**
 * Why an order is left alone, '' when its payment can be recorded. A payment
 * a service still holds, or a card nobody charged, is not money a carrier or
 * a bank brought: the order's own screen words and records that one. Pure
 * but for the settings its readers ask.
 *
 * @param array $order orders row
 * @return string cancelled, incomplete, paid, not_waiting, service or ''
 */
function pg_order_payments_left_reason(array $order)
{
    $status = (string) ($order['status'] ?? '');

    if (($status === 'cancelled') || ($status === 'incomplete')) {
        return $status;
    }

    if (!isset($order['paid_at']) || !pg_order_awaiting_payment($order)) {
        return ((int) ($order['paid_at'] ?? 0) > 0) ? 'paid' : 'not_waiting';
    }

    return (pg_order_payment_pending($order) || pg_order_card_uncharged($order)) ? 'service' : '';
}

/**
 * The currency a till holds. While foreign currencies are off a till may
 * still carry the fixed code every till was once written with, whatever the
 * store's currency was, so that code is read as the store's. Pure.
 *
 * @param string|null $stored erp_cash_accounts.currency
 * @param string      $base   erp_base_currency()
 * @param bool        $fx_on  erp_fx_enabled()
 * @return string
 */
function pg_order_payments_till_currency($stored, $base, $fx_on)
{
    $currency = strtoupper(trim((string) $stored));

    return (($currency === '') || (!$fx_on && ($currency === 'TRY'))) ? (string) $base : $currency;
}

/**
 * One order as the run sees it now.
 *
 * @param int  $order_id
 * @param bool $receipts whether a receipt is to be recorded: the amount is
 *                       then what the order's open invoice asks for
 * @return array|null order (the row), number, reason
 *                    (pg_order_payments_left_reason(), 'shared' for an order
 *                    whose invoice stands for others too, or 'nothing' when
 *                    nothing is left to pay), invoice (the open invoice's row
 *                    or null), currency, amount (minor units), mailed (the
 *                    buyer is told by e-mail once it is recorded); null when
 *                    the order is gone
 */
function pg_order_payments_read($order_id, $receipts)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order) || !$order) {
        return null;
    }

    $out = array(
        'order' => $order,
        'number' => pg_order_log_number($order),
        'reason' => pg_order_payments_left_reason($order),
        'invoice' => null,
        'currency' => pg_order_amount_currency($order, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''),
        'amount' => 0,
        'mailed' => false,
    );

    if ($out['reason'] !== '') {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payment_received.php');

    if (pg_order_shared_invoice_refusal((int) $order_id, false) !== '') {
        $out['reason'] = 'shared';

        return $out;
    }

    $invoice = null;
    $open = 0;

    if ($receipts) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        $invoice_id = erp_invoice_for_order((int) $order_id);
        $invoice = ($invoice_id > 0) ? erp_receipt_invoice_row($invoice_id) : null;
        $open = ($invoice !== null) ? erp_invoice_open_amount($invoice) : 0;
    }

    if ($open > 0) {
        $out['invoice'] = $invoice;
        $out['currency'] = erp_fx_money_currency($invoice);
        $out['amount'] = pg_order_payments_invoice_part($order, $open);
    } else {
        $out['amount'] = pg_order_cod_remainder(array(
            'received' => pg_order_erp_received((int) $order_id),
            'returned' => pg_order_erp_returned((int) $order_id),
        ) + $order);
    }

    if ($out['amount'] <= 0) {
        $out['reason'] = 'nothing';
    }

    $out['mailed'] = ($out['reason'] === '') && pg_order_payments_mails($order);

    return $out;
}

/**
 * Whether the run's record of an order's payment e-mails its buyer. The run
 * records a part the gift cards left unpaid and the order's own payment one
 * after the other (pg_order_payments_mark()), so the last of them counts.
 *
 * @param array       $order  orders row before the record
 * @param string|null $sender pg_order_paid_mail_to()
 * @return bool
 */
function pg_order_payments_mails(array $order, $sender = null)
{
    $part = pg_order_record_payment_plan($order);

    if ($part === 'gift_card_short') {
        $rest = array('gift_card_short' => 0) + $order;

        if (pg_order_awaiting_payment($rest)) {
            $order = $rest;
            $part = pg_order_record_payment_plan($rest);
        }
    }

    return ($part !== '') && (pg_order_paid_mail_notice($order, $part, $sender) === 'email');
}

/**
 * What a run over these orders would record. Writes nothing.
 *
 * @param int[] $order_ids
 * @param bool  $receipts pg_order_payments_receipts_on()
 * @return array amounts (order id => minor units), sums (currency =>
 *               array(count, amount)), left (reason => order numbers),
 *               no_invoice (order numbers with no open invoice to receipt),
 *               mailed (how many buyers are told by e-mail)
 */
function pg_order_payments_review(array $order_ids, $receipts)
{
    $out = array('amounts' => array(), 'sums' => array(), 'left' => array(), 'no_invoice' => array(), 'mailed' => 0);

    foreach (array_unique(array_map('intval', $order_ids)) as $order_id) {
        $read = pg_order_payments_read($order_id, $receipts);

        if ($read === null) {
            $out['left']['gone'][] = (string) $order_id;
            continue;
        }

        if ($read['reason'] !== '') {
            $out['left'][$read['reason']][] = $read['number'];
            continue;
        }

        $out['amounts'][$order_id] = $read['amount'];
        $out['mailed'] += $read['mailed'] ? 1 : 0;
        $out['sums'] = pg_order_payments_add($out['sums'], $read['currency'], $read['amount']);

        if ($receipts && ($read['invoice'] === null)) {
            $out['no_invoice'][] = $read['number'];
        }
    }

    ksort($out['sums'], SORT_STRING);

    return $out;
}

/**
 * Adds one amount to the sums, each currency on its own. Pure.
 *
 * @param array  $sums currency => array(count, amount)
 * @param string $currency
 * @param int    $amount minor units
 * @return array
 */
function pg_order_payments_add(array $sums, $currency, $amount)
{
    $sum = $sums[$currency] ?? array('count' => 0, 'amount' => 0);
    $sums[$currency] = array('count' => $sum['count'] + 1, 'amount' => $sum['amount'] + (int) $amount);

    return $sums;
}

/**
 * The till and the date of a run's receipts, checked once before the first
 * order, so a till taken off or a locked date stops the run with one sentence
 * and not once for each order.
 *
 * @param int    $till_id
 * @param string $date    Y-m-d
 * @return array error (plain text, '' when they can be used), till (id,
 *               currency, method: how the money came), date, rate (exchange
 *               rate of the till's currency on that date, as
 *               erp_post_receipt() takes it)
 */
function pg_order_payments_till($till_id, $date)
{
    $fail = function ($error) {
        return array('error' => $error, 'till' => null, 'date' => '', 'rate' => array());
    };

    if ((int) $till_id <= 0) {
        return $fail(lang('Choose a till or bank account.'));
    }

    $row = db_item("SELECT id, kind, currency, is_active FROM erp_cash_accounts WHERE id = '" . (int) $till_id . "' LIMIT 1");

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    foreach (array(erp_cash_till_row_refusal($row), erp_lock_refusal((string) $date), erp_till_future_date_refusal((string) $date)) as $refusal) {
        if ($refusal !== '') {
            return $fail($refusal);
        }
    }

    $base = erp_base_currency();
    $fx_on = erp_fx_enabled();
    $currency = pg_order_payments_till_currency($row['currency'], $base, $fx_on);
    $rate = array('exchange_rate' => 1.0, 'exchange_rate_date' => (string) $date, 'exchange_rate_source' => 'base');

    if ($currency !== $base) {
        // With foreign currencies off the receipt takes its invoice's own
        // rate (erp_receipt_money()).
        $rate = array();

        if ($fx_on) {
            $known = erp_fx_rate_for($currency, (string) $date);

            if (!is_array($known)) {
                return $fail(lang(array(
                    'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates and try again.',
                    'vars' => array($currency, prepare_form_data_for_output((string) $date, 'date')),
                )));
            }

            $rate = array('exchange_rate' => (float) $known['rate'], 'exchange_rate_date' => (string) $known['rate_date'], 'exchange_rate_source' => (string) $known['source']);
        }
    }

    return array(
        'error' => '',
        'till' => array('id' => (int) $row['id'], 'currency' => $currency, 'method' => ((string) $row['kind'] === 'cash') ? 'cash' : 'transfer'),
        'date' => (string) $date,
        'rate' => $rate,
    );
}

/**
 * Records the payment of one order: everything its own Payment Received
 * records and, with a till, a receipt over what its invoice is short of.
 *
 * An order whose invoice is open is marked and receipted in one transaction,
 * so a receipt that is refused leaves the order waiting. An order whose
 * invoice is only issued by the payment is marked first; a receipt refused
 * then is reported beside the recorded payment.
 *
 * @param int   $order_id
 * @param array $options user_id; amount (the amount that was agreed to, null
 *                       when none was: an order that asks for another one now
 *                       is left alone); till, date, rate
 *                       (pg_order_payments_till()), till null for no receipt
 * @return array status ('recorded' or 'left'), reason ('' or why it was left:
 *               pg_order_payments_read()'s, gone, currency, changed, failed),
 *               number, currency, amount, receipt ('', 'recorded',
 *               'no_invoice' or 'failed'), error (plain text)
 */
function pg_order_payments_record_one($order_id, array $options)
{
    // The till chosen for the run wins over the one the automatic receipts
    // name, so none is written by itself while this order is recorded.
    $held = pg_order_auto_receipt_held((($options['till'] ?? null) !== null) ? true : null);

    try {
        return pg_order_payments_record_one_held($order_id, $options);
    } finally {
        pg_order_auto_receipt_held($held);
    }
}

/**
 * pg_order_payments_record_one(), with the automatic receipt held back.
 *
 * @param int   $order_id
 * @param array $options
 * @return array
 */
function pg_order_payments_record_one_held($order_id, array $options)
{
    $order_id = (int) $order_id;
    $user_id = (int) ($options['user_id'] ?? 0);
    $till = $options['till'] ?? null;
    $receipts = ($till !== null);
    $read = pg_order_payments_read($order_id, $receipts);

    $out = array('status' => 'left', 'reason' => 'gone', 'number' => (string) $order_id, 'currency' => '', 'amount' => 0, 'receipt' => '', 'error' => '');

    if ($read === null) {
        return $out;
    }

    $out = array('reason' => $read['reason'], 'number' => $read['number'], 'currency' => $read['currency'], 'amount' => $read['amount']) + $out;

    if ($out['reason'] !== '') {
        return $out;
    }

    if ($receipts && ($read['currency'] !== $till['currency'])) {
        return array('reason' => 'currency') + $out;
    }

    if (isset($options['amount']) && ((int) $options['amount'] !== $read['amount'])) {
        return array('reason' => 'changed') + $out;
    }

    $audit_before = pg_audit_fetch('orders', $order_id);

    if ($read['invoice'] !== null) {
        $error = pg_order_payments_mark_and_receipt($order_id, $user_id, $read, $options);

        if ($error !== '') {
            return in_array($error, array('paid', 'changed'), true)
                ? array('reason' => $error) + $out
                : array('reason' => 'failed', 'error' => $error) + $out;
        }

        $out['receipt'] = 'recorded';
    } else {
        if (!pg_order_payments_mark($order_id, $user_id, (int) $read['order']['total'])) {
            // Its total changed since it was read, or somebody else paid it.
            $now = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");

            return array('reason' => (is_array($now) && pg_order_awaiting_payment($now)) ? 'changed' : 'paid') + $out;
        }

        // The payment may have issued the order's invoice just now.
        if ($receipts) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            $invoice_id = erp_invoice_for_order($order_id);
            $invoice = ($invoice_id > 0) ? erp_receipt_invoice_row($invoice_id) : null;
            $out['receipt'] = 'no_invoice';

            // By the order as it was before the mark, which clears its rest.
            $amount = ($invoice !== null) ? pg_order_payments_invoice_part($read['order'], erp_invoice_open_amount($invoice)) : 0;

            if ($amount > 0) {
                $posted = pg_order_payments_post_receipt($order_id, $user_id, $invoice, $amount, $options);
                $out['receipt'] = $posted['success'] ? 'recorded' : 'failed';
                $out['error'] = (string) $posted['error'];
            }
        }
    }

    pg_audit_record('update', 'orders', $order_id, $audit_before);

    return array('status' => 'recorded') + $out;
}

/**
 * Payment Received until the order waits for nothing: a part its gift cards
 * left unpaid and its own payment are two presses on the order screen, and
 * the money that came is for both.
 *
 * @param int $order_id
 * @param int $user_id
 * @param int|null $total the order's total as it was read, null not to compare
 * @return bool false when somebody else recorded the payment meanwhile, or
 *              the order asks for another total now
 */
function pg_order_payments_mark($order_id, $user_id, $total = null)
{
    $recorded = pg_order_record_payment((int) $order_id, (int) $user_id, '', $total);

    if ($recorded) {
        $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

        if (is_array($order) && pg_order_awaiting_payment($order)) {
            pg_order_record_payment((int) $order_id, (int) $user_id);
        }
    }

    return $recorded;
}

/**
 * The mark and the receipt of an order whose invoice is open, both or
 * neither. The rows are locked in erp_post_receipt()'s order.
 *
 * @param int   $order_id
 * @param int   $user_id
 * @param array $read    pg_order_payments_read()
 * @param array $options pg_order_payments_record_one()
 * @return string '' when recorded, 'paid' when the order was paid meanwhile,
 *                'changed' when a part of it was, else the refusal
 */
function pg_order_payments_mark_and_receipt($order_id, $user_id, array $read, array $options)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    if (!erp_tx_begin()) {
        return erp_tx_error();
    }

    if (!erp_lock_rows('erp_cash_accounts', array($options['till']['id']))
        || !erp_lock_rows('erp_invoices', array((int) $read['invoice']['id']))
        || !erp_receipt_series_lock('collection', (string) $options['date'])
        || !erp_lock_rows('erp_accounts', array((int) $read['invoice']['account_id']))) {
        $error = erp_db_error();
        erp_tx_rollback();

        return ($error !== '') ? $error : lang('The receipt was not saved.');
    }

    // Under the invoice's lock: a receipt that landed since the order was
    // read closed the invoice and marked the order.
    $invoice = erp_receipt_invoice_row((int) $read['invoice']['id'], true);

    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");
    $open = (($invoice !== null) && is_array($order)) ? pg_order_payments_invoice_part($order, erp_invoice_open_amount($invoice)) : 0;

    if (($open !== $read['amount']) || !pg_order_payments_mark($order_id, $user_id)) {
        erp_tx_rollback();

        return (($open > 0) && ($open !== $read['amount'])) ? 'changed' : 'paid';
    }

    $posted = pg_order_payments_post_receipt($order_id, $user_id, $invoice, $open, $options);

    if (!$posted['success']) {
        erp_tx_rollback();

        return ((string) $posted['error'] !== '') ? (string) $posted['error'] : lang('The receipt was not saved.');
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();

        return lang('The receipt was not saved.') . ' ' . $error;
    }

    return '';
}

/**
 * The part of an order's open invoice the payment closes: all it is short of.
 * A return paid the rest of an exchange order, so only the unpaid difference
 * comes in, though the invoice is open by both until the return invoice.
 *
 * @param array $order orders row before the payment is recorded
 * @param int   $open  erp_invoice_open_amount()
 * @return int minor units
 */
function pg_order_payments_invoice_part(array $order, $open)
{
    if (((string) ($order['follows_kind'] ?? '') !== 'exchange') || ((int) ($order['paid_at'] ?? 0) <= 0)) {
        return (int) $open;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    return min((int) $open, pg_order_short_asked($order));
}

/**
 * The receipt of one order's invoice. It carries the order's id, by which the
 * money of an order is found again.
 *
 * @param int   $order_id
 * @param int   $user_id
 * @param array $invoice erp_receipt_invoice_row()
 * @param int   $amount  pg_order_payments_invoice_part()
 * @param array $options pg_order_payments_record_one()
 * @return array erp_post_receipt()'s answer
 */
function pg_order_payments_post_receipt($order_id, $user_id, array $invoice, $amount, array $options)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    return erp_post_receipt(array(
        'direction' => 'collection',
        'account_id' => (int) $invoice['account_id'],
        'cash_account_id' => (int) $options['till']['id'],
        'amount' => (int) $amount,
        'doc_date' => (string) $options['date'],
        'currency' => (string) $options['till']['currency'],
        'payment_method' => (string) $options['till']['method'],
        'description' => lang(array('string' => 'Invoice {var:1}', 'vars' => array((string) $invoice['full_number']))),
        'invoice_id' => (int) $invoice['id'],
        'order_id' => (int) $order_id,
        'created_by' => (int) $user_id,
    ) + (array) ($options['rate'] ?? array()));
}

/**
 * Records a list of payments, one order after another. An order that fails,
 * or ends in an error, is reported and the ones after it are still recorded.
 *
 * @param array         $amounts order id => the amount agreed to, or null
 * @param array         $options pg_order_payments_record_one(), without amount
 * @param callable|null $record  function ($order_id, $options): array, for a
 *                               test; pg_order_payments_record_one() by default
 * @return array sums (currency => array(count, amount)) of what was recorded;
 *               receipted (minor units that went into the till);
 *               left (reason => order numbers); no_invoice (numbers recorded
 *               without a receipt); errors (list of array(number, error,
 *               recorded): an order that failed, or whose receipt did)
 */
function pg_order_payments_record(array $amounts, array $options, $record = null)
{
    $record = ($record === null) ? 'pg_order_payments_record_one' : $record;
    $out = array('sums' => array(), 'receipted' => 0, 'left' => array(), 'no_invoice' => array(), 'errors' => array());

    foreach ($amounts as $order_id => $amount) {
        try {
            $one = call_user_func($record, (int) $order_id, array('amount' => $amount) + $options);
        } catch (Throwable $e) {
            if (function_exists('erp_tx_depth') && (erp_tx_depth() > 0)) {
                erp_tx_rollback();
            }

            error_log('Payment Received, order ' . (int) $order_id . ': ' . $e->getMessage());
            // The error may have come after the order was marked paid.
            $now = pg_order_payments_read($order_id, false);
            $one = array(
                'status' => (($now !== null) && ($now['reason'] === 'paid')) ? 'recorded' : 'left',
                'reason' => 'failed',
                'number' => ($now !== null) ? $now['number'] : (string) (int) $order_id,
                'currency' => ($now !== null) ? $now['currency'] : '',
                'amount' => (int) $amount,
                'receipt' => 'failed',
                'error' => lang('An unexpected error stopped it; the server\'s error log has the details.'),
            );
        }

        if ($one['status'] !== 'recorded') {
            if ($one['reason'] === 'failed') {
                $out['errors'][] = array('number' => $one['number'], 'error' => $one['error'], 'recorded' => false);
            } else {
                $out['left'][$one['reason']][] = $one['number'];
            }

            continue;
        }

        $out['sums'] = pg_order_payments_add($out['sums'], $one['currency'], $one['amount']);

        if ($one['receipt'] === 'recorded') {
            $out['receipted'] += $one['amount'];
        } elseif ($one['receipt'] === 'no_invoice') {
            $out['no_invoice'][] = $one['number'];
        } elseif ($one['receipt'] === 'failed') {
            $out['errors'][] = array('number' => $one['number'], 'error' => $one['error'], 'recorded' => true);
        }
    }

    ksort($out['sums'], SORT_STRING);

    return $out;
}

/**
 * The fee a carrier or a payment service kept from the payment, as the
 * dialog posts it, checked before the first order is recorded: the buyers
 * paid in full, so every receipt is for the full amount and the fee is an
 * expense of its own, paid from the same till on the same date.
 *
 * @param array $post   payments_fee (the sum kept, tax included),
 *                      payments_fee_category, payments_fee_tax_rate (empty:
 *                      no tax)
 * @param array $sums   what the orders ask for now, currency =>
 *                      array(count, amount) (pg_order_payments_review())
 * @param array $chosen pg_order_payments_till()
 * @return array error (plain text), expense (erp_expense_save()'s data, null
 *               when no fee was typed)
 */
function pg_order_payments_fee(array $post, array $sums, array $chosen)
{
    $read = function ($name) use ($post) {
        return is_scalar($post[$name] ?? null) ? trim((string) $post[$name]) : '';
    };
    $fail = function ($error) {
        return array('error' => $error, 'expense' => null);
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    if (!erp_expense_number_typed($read('payments_fee'), true)) {
        return $fail(lang('Enter the amount as a number.'));
    }

    $currency = (string) $chosen['till']['currency'];
    $fee = (int) erp_kurus($read('payments_fee'), $currency);

    if ($fee === 0) {
        return $fail('');
    }

    if (!erp_expenses_ready() || (count($sums) !== 1) || !isset($sums[$currency])) {
        return $fail(lang('A fee can be recorded only when all the orders are in the currency of the till.'));
    }

    if (($fee < 0) || ($fee > $sums[$currency]['amount'])) {
        return $fail(lang('The fee cannot be more than the sum of the payments.'));
    }

    $refusal = pg_money_fraction_refusal(lang('Fee kept from the payment'), $fee, $currency, null, $read('payments_fee'));

    if ($refusal !== '') {
        return $fail($refusal);
    }

    if (!erp_expense_number_typed($read('payments_fee_tax_rate'), false)) {
        return $fail(lang('Enter the tax rate as a number between 0 and 100.'));
    }

    $category_id = (int) $read('payments_fee_category');
    $tax_rate = erp_quantity_in($read('payments_fee_tax_rate'));
    $expense = array(
        'expense_date' => (string) $chosen['date'],
        'category_id' => $category_id,
        'supplier' => '',
        'supplier_tax_number' => '',
        'document_no' => '',
        'description' => lang('Fee kept from the payment'),
        'currency' => $currency,
        'amount' => $fee,
        'includes_tax' => true,
        'tax_rate' => $tax_rate,
        'tax_amount' => null,
        'tax_deductible' => ($tax_rate > 0) && erp_expense_category_deductible($category_id),
        'due_date' => '',
        'pay' => false,
        'cash_account_id' => (int) $chosen['till']['id'],
        'payment_method' => (string) $chosen['till']['method'],
        'paid_date' => (string) $chosen['date'],
    ) + (array) $chosen['rate'];

    // Without its payment: a cash till may hold too little until the
    // receipts are in it.
    $checked = erp_expense_save_check($expense);

    if ($checked['error'] === '') {
        $checked['error'] = erp_expense_till_refusal($expense['cash_account_id'], $currency, $expense['exchange_rate'] ?? 1);
    }

    return ($checked['error'] !== '') ? $fail((string) $checked['error']) : array('error' => '', 'expense' => array('pay' => true) + $expense);
}

/**
 * Records the fee after the run. When fewer receipts than expected went into
 * the till and they do not reach the fee, or none did (a second press), it is
 * not recorded and the list says so.
 *
 * @param array $expense   pg_order_payments_fee()
 * @param array $result    pg_order_payments_record()
 * @param int[] $order_ids the orders of the run, for the supplier's name
 * @param int   $user_id
 * @return array type (notice or error), text (plain)
 */
function pg_order_payments_fee_record(array $expense, array $result, array $order_ids, $user_id)
{
    $money = function ($amount) use ($expense) {
        return pg_order_money(array('charged_currency' => $expense['currency']), $amount);
    };

    if ($expense['amount'] > $result['receipted']) {
        return array('type' => 'error', 'text' => lang(array(
            'string' => 'The fee of {var:1} was not recorded: the receipts of these orders put {var:2} into the till.',
            'vars' => array($money($expense['amount']), $money($result['receipted'])),
        )));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $saved = erp_expense_save(array('supplier' => pg_order_payments_carrier($order_ids)) + $expense, (int) $user_id);

    if (empty($saved['success'])) {
        return array('type' => 'error', 'text' => lang(array('string' => 'The fee of {var:1} was not recorded: {var:2}', 'vars' => array($money($expense['amount']), (string) $saved['error']))));
    }

    return array('type' => 'notice', 'text' => lang(array(
        'string' => 'The fee of {var:1} was recorded as an expense paid from the till; {var:2} of these payments is left in it.',
        'vars' => array($money($expense['amount']), $money($result['receipted'] - $expense['amount'])),
    )));
}

/**
 * The carrier's name when one carrier took the parcels of all the orders,
 * '' when they were several, or an order has no parcel or an unknown carrier.
 *
 * @param int[] $order_ids
 * @return string
 */
function pg_order_payments_carrier(array $order_ids)
{
    $ids = array_filter(array_map('intval', $order_ids));

    if (!$ids) {
        return '';
    }

    $default = pg_shipping_default_carrier();
    $names = array();
    $found = array();

    $rows = (array) db_items("SELECT * FROM shipping_tracking_numbers WHERE order_id IN (" . implode(', ', $ids) . ")");
    $methods = pg_shipment_methods(array_column($rows, 'ship_to_id'));

    foreach ($rows as $row) {
        $view = pg_shipment_view($row, $methods[(int) $row['ship_to_id']] ?? '', $default);
        $names[(string) $view['carrier_name']] = true;
        $found[(int) $row['order_id']] = true;
    }

    return ((count($names) === 1) && (count($found) === count(array_unique($ids)))) ? (string) key($names) : '';
}

/**
 * The sentences about the orders a run leaves alone: how many, why, which.
 *
 * @param array $left reason => order numbers
 * @return string[] plain text
 */
function pg_order_payments_left_texts(array $left)
{
    $texts = array();

    foreach ($left as $reason => $numbers) {
        if (!$numbers) {
            continue;
        }

        $vars = array(pg_format_number(count($numbers), 0));

        switch ($reason) {
            case 'gone':
                // A deleted order has no number to name.
                $texts[] = lang(array('string' => '{var:1} of the selected orders had already been deleted by somebody else.', 'vars' => $vars));
                continue 2;
            case 'paid':
                $text = lang(array('string' => '{var:1} order(s) are already paid', 'vars' => $vars));
                break;
            case 'cancelled':
                $text = lang(array('string' => '{var:1} order(s) are cancelled', 'vars' => $vars));
                break;
            case 'incomplete':
                $text = lang(array('string' => '{var:1} order(s) were never completed', 'vars' => $vars));
                break;
            case 'service':
                $text = lang(array('string' => '{var:1} order(s) wait for a card or a payment service; open the order to record it', 'vars' => $vars));
                break;
            case 'shared':
                $text = lang(array('string' => '{var:1} order(s) stand on one invoice together with other orders; record the payment on that invoice', 'vars' => $vars));
                break;
            case 'nothing':
                $text = lang(array('string' => '{var:1} order(s) have nothing left to pay', 'vars' => $vars));
                break;
            case 'currency':
                $text = lang(array('string' => '{var:1} order(s) are in another currency than the till', 'vars' => $vars));
                break;
            case 'changed':
                $text = lang(array('string' => '{var:1} order(s) changed after you opened the list of payments', 'vars' => $vars));
                break;
            default:
                $text = lang(array('string' => '{var:1} order(s) do not wait for a payment', 'vars' => $vars));
        }

        $texts[] = $text . ': ' . pg_order_payments_numbers($numbers);
    }

    return $texts;
}

/**
 * Order numbers in one line, a long list cut. Plain text.
 *
 * @param array $numbers
 * @return string
 */
function pg_order_payments_numbers(array $numbers)
{
    return pg_bulk_result_names(array_map(function ($number) {
        return '#' . $number;
    }, $numbers));
}

/**
 * The sums in one line, each currency on its own: "$120.00, 45.00 EUR".
 *
 * @param array $sums currency => array(count, amount)
 * @return string plain text
 */
function pg_order_payments_sums_text(array $sums)
{
    $texts = array();

    foreach ($sums as $currency => $sum) {
        $texts[] = pg_order_money(array('charged_currency' => (string) $currency), $sum['amount']);
    }

    return implode(', ', $texts);
}

/**
 * What the orders list says after a run.
 *
 * @param array $result pg_order_payments_record()
 * @return array list of array(type: notice, warning or error; text: plain)
 */
function pg_order_payments_result_texts(array $result)
{
    $texts = array();
    $count = array_sum(array_column($result['sums'], 'count'));

    if ($count > 0) {
        $texts[] = array('type' => 'notice', 'text' => lang(array('string' => 'Payment recorded for {var:1} order(s): {var:2}.', 'vars' => array(pg_format_number($count, 0), pg_order_payments_sums_text($result['sums'])))));
    }

    if ($result['no_invoice']) {
        $texts[] = array('type' => 'warning', 'text' => lang(array('string' => '{var:1} order(s) have no open invoice, so they were marked paid without a receipt', 'vars' => array(pg_format_number(count($result['no_invoice']), 0)))) . ': ' . pg_order_payments_numbers($result['no_invoice']));
    }

    foreach (pg_order_payments_left_texts($result['left']) as $text) {
        $texts[] = array('type' => 'warning', 'text' => lang('Left as they were:') . ' ' . $text);
    }

    foreach (array_slice($result['errors'], 0, 10) as $error) {
        $texts[] = array('type' => 'error', 'text' => lang(array(
            'string' => $error['recorded'] ? 'Order #{var:1} was marked paid, but its receipt was not recorded: {var:2}' : 'The payment of order #{var:1} was not recorded: {var:2}',
            'vars' => array((string) $error['number'], (string) $error['error']),
        )));
    }

    if (count($result['errors']) > 10) {
        $texts[] = array('type' => 'error', 'text' => lang(array('string' => 'and {var:1} more', 'vars' => array(pg_format_number(count($result['errors']) - 10, 0)))) . ': ' . pg_order_payments_numbers(array_slice(array_column($result['errors'], 'number'), 10)));
    }

    return $texts;
}

/**
 * The amounts the dialog's confirm posts back. Pure.
 *
 * @param mixed $posted JSON object, order id => minor units
 * @param int   $max
 * @return array|null order id => int; null when it is no such list
 */
function pg_order_payments_posted($posted, $max)
{
    $posted = is_string($posted) ? json_decode($posted, true) : null;

    if (!is_array($posted) || !$posted || (count($posted) > (int) $max)) {
        return null;
    }

    $amounts = array();

    foreach ($posted as $order_id => $amount) {
        if (!is_int($order_id) || ($order_id <= 0) || !is_int($amount) || ($amount <= 0)) {
            return null;
        }

        $amounts[$order_id] = $amount;
    }

    return $amounts;
}

/**
 * The dialog of the orders list. Its body is read when it opens
 * (pg_order_payments_dialog_body()), because the selection can be the whole
 * list.
 *
 * @param string $list_tab the list's tab
 * @return string HTML
 */
function pg_order_payments_dialog($list_tab)
{
    return '<dialog id="order_payments_dialog" class="dialog" aria-labelledby="order_payments_title" data-pg-question>
                        <form method="post" action="view_orders.php" class="disable_shortcut" id="order_payments_form">
                            ' . get_token_field() . '
                            ' . pg_list_tab_field($list_tab) . '
                            <input type="hidden" name="action" value="payment_received">
                            <input type="hidden" name="selection" value="">
                            <div class="dialog-header">
                                <h5 class="dialog-title" id="order_payments_title">' . h(lang('Payment Received')) . '</h5>
                                <button type="button" class="btn-close no-submit" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                            </div>
                            <div class="dialog-body" id="order_payments_body" aria-live="polite" data-loading="' . h(lang('Reading the selected orders…')) . '" data-failed="' . h(lang('The selected orders could not be read. Close this window and try again.')) . '"></div>
                            <div class="dialog-footer">
                                <button type="button" class="pg-button pg-button-quiet no-submit" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
                                <button type="submit" class="pg-button pg-button-fill no-submit" id="order_payments_confirm" disabled><i class="bi bi-cash-coin" aria-hidden="true"></i>' . h(lang('Record the Payments')) . '</button>
                            </div>
                        </form>
                    </dialog>' . get_date_picker_format() . pg_fields_script() . pg_order_payments_script();
}

/**
 * The script of the till and fee boxes pg_order_payments_dialog_body() draws,
 * for the orders list's dialog and Import Payments: pgOrderPayments(body,
 * confirm) watches the boxes inside body and gives the function that sets the
 * rows and the confirm button by the till, to call once the boxes are drawn.
 *
 * @return string HTML
 */
function pg_order_payments_script()
{
    return '<script>
    window.pgOrderPayments = function (body, confirm) {
        // A till holds one currency: the rows it cannot take go pale and
        // are counted in one sentence.
        var till = function () {
            var select = document.getElementById("order_payments_till");
            var note = document.getElementById("order_payments_other");
            var chosen = (select && select.value) ? select.options[select.selectedIndex].getAttribute("data-currency") : "";
            var other = 0;
            var kept = 0;

            Array.prototype.forEach.call(body.querySelectorAll("tr[data-currency]"), function (row) {
                var out = (chosen !== "") && (row.getAttribute("data-currency") !== chosen);
                row.classList.toggle("opacity-50", out);
                if (out) { other += Number(row.getAttribute("data-count")); } else { kept += Number(row.getAttribute("data-count")); }
            });

            if (note) {
                note.hidden = (other === 0);
                note.textContent = other ? note.getAttribute("data-text").replace("{currency}", chosen).replace("{count}", String(other)) : "";
            }

            confirm.disabled = (kept === 0);
        };

        // The fee kept from the payment, read as erp_kurus() reads it (the
        // last separator with one or two digits behind it is the decimal
        // one, and so is one with three or more that groups no thousands),
        // and what is left of the sum.
        var fee = function () {
            var input = document.getElementById("order_payments_fee");
            if (!input) { return; }

            var text = input.value.replace(/[^0-9.,]/g, "");
            var at = Math.max(text.lastIndexOf(","), text.lastIndexOf("."));
            var cut = (at > -1) && (text.length - at - 1 <= 2);
            var whole = (cut ? text.slice(0, at) : text).replace(/[.,]/g, "");
            var kept = Math.round(parseFloat((whole || "0") + "." + ((cut && text.slice(at + 1)) || "0")) * 100);
            if ((input.getAttribute("data-decimals") === "3") || (/[.,][0-9]{3,}$/.test(text) && !/^[1-9][0-9]{0,2}[.,][0-9]{3}$/.test(text))) {
                kept = Math.floor(Math.round((window.pgTypedAmount(text, { decimal: input.getAttribute("data-mark") }) || 0) * 1000) / 10);
            }
            var sum = Number(input.getAttribute("data-sum"));
            var look = /1([^0-9]*)234[^0-9]*567([^0-9]+)89/.exec(input.getAttribute("data-sample"));

            var money = function (minor) {
                var parts = (minor / 100).toFixed(2).split(".");
                return input.getAttribute("data-sample").replace(look[0], parts[0].replace(/\B(?=(\d{3})+$)/g, look[1]) + (((input.getAttribute("data-decimals") === "0") && (minor % 100 === 0)) ? "" : look[2] + parts[1]));
            };

            input.setCustomValidity(((kept > sum) || (input.value.indexOf("-") > -1)) ? input.getAttribute("data-over") : "");
            Array.prototype.forEach.call(body.querySelectorAll("[data-payments-fee]"), function (part) { part.hidden = (kept === 0); });
            document.getElementById("order_payments_fee_category").required = (kept !== 0);
            document.getElementById("order_payments_fee_shown").textContent = money(kept);
            document.getElementById("order_payments_arrives").textContent = (kept > sum) ? "" : money(sum - kept);
        };

        body.addEventListener("input", function (event) {
            if (event.target && (event.target.id === "order_payments_fee")) { fee(); }
        });

        body.addEventListener("change", function (event) {
            if (event.target && (event.target.id === "order_payments_till")) { till(); }
        });

        return till;
    };
    </script>';
}

/**
 * What the dialog says a run does to each order, and how many buyers it
 * e-mails. Pure but for lang().
 *
 * @param int $count  the orders to record
 * @param int $mailed those of them whose buyer is told by e-mail
 * @return string plain text
 */
function pg_order_payments_mail_text($count, $mailed)
{
    if ($mailed >= $count) {
        return lang('Each order is marked paid and its customer is told by e-mail, as Payment Received on the order does.');
    }

    return lang('Each order is marked paid, as Payment Received on the order does.') . ' '
        . (($mailed > 0)
            ? lang(array('string' => 'E-mails go to the customers of {var:1} of these {var:2} orders; the others have no e-mail address or were sold on a marketplace, which tells its own customer.', 'vars' => array(pg_format_number($mailed, 0), pg_format_number($count, 0))))
            : lang('No customer is told by e-mail.'));
}

/**
 * The body of the dialog: what will be recorded, the till and date, and what
 * is left alone. The attribute data-payments marks an answer of this function;
 * its value is the number of orders to record.
 *
 * @param array $review   pg_order_payments_review()
 * @param bool  $receipts pg_order_payments_receipts_on()
 * @return string HTML
 */
function pg_order_payments_dialog_body(array $review, $receipts)
{
    $count = count($review['amounts']);
    $left = '';

    foreach (pg_order_payments_left_texts($review['left']) as $text) {
        $left .= '<li>' . h($text) . '</li>';
    }

    if ($left !== '') {
        $left = '<div class="col-12"><p class="pg-field-label mb-2">' . h(lang('Left as they are')) . '</p><ul class="pg-text-meta mb-0 ps-6">' . $left . '</ul></div>';
    }

    if ($count === 0) {
        return '<div data-payments="0"><p>' . h(lang('None of the selected orders waits for a payment that can be recorded here.')) . '</p><div class="row g-5">' . $left . '</div></div>';
    }

    $rows = '';

    foreach ($review['sums'] as $currency => $sum) {
        $rows .= '<tr data-currency="' . h((string) $currency) . '" data-count="' . (int) $sum['count'] . '">'
            . '<td>' . h((string) $currency) . '</td>'
            . '<td class="text-end pg-tabular">' . h(pg_format_number($sum['count'], 0)) . '</td>'
            . '<td class="text-end pg-tabular">' . h(pg_order_money(array('charged_currency' => (string) $currency), $sum['amount'])) . '</td></tr>';
    }

    $receipt = '';

    if ($receipts) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        $base = erp_base_currency();
        $fx_on = erp_fx_enabled();
        $options = '';
        $tills = (array) db_items("SELECT id, name, currency FROM erp_cash_accounts WHERE is_active = 1 ORDER BY sort_order ASC, name ASC");

        foreach ($tills as $till) {
            $currency = pg_order_payments_till_currency($till['currency'], $base, $fx_on);
            $options .= '<option value="' . (int) $till['id'] . '" data-currency="' . h($currency) . '">'
                . h(erp_till_option_label($till['name'], $currency, $base, true)) . '</option>';
        }

        $fee = ((count($review['sums']) === 1) && $tills && erp_expenses_ready()) ? pg_order_payments_fee_html($review['sums']) : '';
        $receipt = '
            <div class="col-12 sm:col-7">
                <label class="pg-field-label" for="order_payments_till">' . h(lang('Till or Bank Account')) . '</label>
                <select class="pg-input" id="order_payments_till" name="payments_till" required>
                    <option value="">' . h(lang('Choose a till or bank account')) . '</option>' . $options . '
                </select>' . erp_no_till_hint(count($tills)) . '
            </div>
            <div class="col-12 sm:col-5">
                <label class="pg-field-label" for="order_payments_date">' . h(lang('Date')) . '</label>
                <input type="text" data-pg-date class="pg-input" id="order_payments_date" name="payments_date" size="10" maxlength="10" autocomplete="off" value="' . h(prepare_form_data_for_output(date('Y-m-d'), 'date')) . '" required>
            </div>
            <div class="col-12">
                <div class="alert theme-warning small mb-4" id="order_payments_other" role="status" data-text="' . h(lang('The till is in {currency}: {count} order(s) in another currency stay as they are.')) . '" hidden></div>
                <p class="pg-text-meta mb-0">' . h(lang('Each invoice gets its own receipt in this till. If a carrier or a payment service pays them as one sum, choose a till kept for it and transfer what arrived to the bank: the bank statement then finds it.')) . '</p>
                ' . ($review['no_invoice'] ? '<p class="pg-text-meta mb-0 mt-3">' . h(lang(array('string' => 'With no open invoice, an order gets no receipt unless its payment issues one: {var:1}', 'vars' => array(pg_order_payments_numbers($review['no_invoice']))))) . '</p>' : '') . '
            </div>' . $fee;
    }

    return '<div data-payments="' . $count . '">
            <input type="hidden" name="payments" value="' . h(json_encode((object) $review['amounts'])) . '">
            <div class="row g-5">
            <div class="col-12">
                <p>' . h(pg_order_payments_mail_text($count, (int) ($review['mailed'] ?? 0))) . '</p>
                <div class="table-responsive"><table class="table my-0">
                    <thead><tr><th scope="col">' . h(lang('Currency')) . '</th><th scope="col" class="text-end">' . h(lang('Orders')) . '</th><th scope="col" class="text-end">' . h(lang('Total')) . '</th></tr></thead>
                    <tbody>' . $rows . '</tbody>
                </table></div>
            </div>' . $receipt . $left . '
            </div>
        </div>';
}

/**
 * The dialog's fee part: what was kept, its category and tax rate, and what
 * arrives, worked out while the fee is typed.
 *
 * @param array $sums one currency => array(count, amount)
 * @return string HTML
 */
function pg_order_payments_fee_html(array $sums)
{
    $currency = (string) key($sums);
    $order = array('charged_currency' => $currency);
    $amount = (int) $sums[$currency]['amount'];
    $options = '';
    $usual = array('Bank fees and commissions', lang('Bank fees and commissions'));

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    foreach (erp_expense_categories(true) as $category) {
        $options .= '<option value="' . (int) $category['id'] . '"' . (in_array((string) $category['name'], $usual, true) ? ' selected' : '') . '>' . h($category['name']) . '</option>';
    }

    // The sample tells the script how this currency's money is written.
    return '
            <div class="col-12">
                <label class="pg-field-label" for="order_payments_fee">' . h(lang('Fee kept from the payment')) . ' <span class="fg-2 fw-normal">' . h(lang('optional')) . '</span></label>
                <input type="text" class="pg-input text-end" id="order_payments_fee" name="payments_fee" maxlength="15" inputmode="decimal" autocomplete="off" aria-describedby="order_payments_fee_help"
                    data-sum="' . $amount . '" data-sample="' . h(pg_order_money($order, 123456789)) . '" data-decimals="' . pg_currency_written_decimals($currency !== '' ? $currency : (defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '')) . '" data-mark="' . h(pg_number_separators()['decimal']) . '" data-over="' . h(lang('The fee cannot be more than the sum of the payments.')) . '">
                <p class="pg-text-meta mb-0" id="order_payments_fee_help">' . h(lang('What a carrier or a payment service took before paying you, tax included. The receipts stay in full; the fee is recorded as an expense paid from the same till.')) . '</p>
            </div>
            <div class="col-12 sm:col-7" data-payments-fee hidden>
                <label class="pg-field-label" for="order_payments_fee_category">' . h(lang('Category')) . '</label>
                <select class="pg-input" id="order_payments_fee_category" name="payments_fee_category"><option value="">' . h(lang('Choose a category')) . '</option>' . $options . '</select>
            </div>
            <div class="col-12 sm:col-5" data-payments-fee hidden>
                <label class="pg-field-label" for="order_payments_fee_tax_rate">' . h(erp_tax_label('percent')) . ' <span class="fg-2 fw-normal">' . h(lang('optional')) . '</span></label>
                <input ' . pg_tax_rate_box_attributes() . ' class="pg-input text-end" id="order_payments_fee_tax_rate" name="payments_fee_tax_rate" maxlength="7">
            </div>
            <div class="col-12" data-payments-fee hidden>
                <dl class="row mb-0">
                    <dt class="col-7 fw-normal">' . h(lang('Sum of the payments')) . '</dt><dd class="col-5 text-end pg-tabular">' . h(pg_order_money($order, $amount)) . '</dd>
                    <dt class="col-7 fw-normal">' . h(lang('Fee')) . '</dt><dd class="col-5 text-end pg-tabular" id="order_payments_fee_shown"></dd>
                    <dt class="col-7 mb-0">' . h(lang('What arrives')) . '</dt><dd class="col-5 mb-0 text-end pg-tabular fw-semibold" id="order_payments_arrives" aria-live="polite"></dd>
                </dl>
            </div>';
}
