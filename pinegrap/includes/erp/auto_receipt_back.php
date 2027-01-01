<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - an automatic receipt's way back: when the order that wrote a receipt
 * by itself (includes/erp/auto_receipt_writer.php) is refunded or cancelled,
 * the money leaves the same till by a payment out. The receipt is never
 * edited and never cancelled.
 *
 * Nothing is told how much was refunded: the order's own records say what
 * went back so far (erp_auto_receipt_gone()), and the payment out is what the
 * till has not given yet. So a refund announced twice writes one payment, and
 * one that could not be written goes with the next.
 *
 * The payment out names its order (erp_cash_transactions.order_id), by which
 * the order's ERP card counts it as money given back
 * (erp_order_money_rows()), and nobody as its writer (created_by 0).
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
 * What of an order's payment went back to the buyer, by where it left from.
 *
 * refunded_amount holds every refund the store made or recorded, those given
 * as store credit too. A cancellation's void and "Mark refund as processed"
 * raise no refunded_amount: they write refund_status 'refunded', and then all
 * of the payment is back, unless the reference says it became store credit.
 *
 * A refund recorded as made another way although the provider could have sent
 * it left some other till, which nothing names: a person records that
 * payment. Where the provider cannot send one, by hand is the way the money
 * came. Pure.
 *
 * @param array $order            orders row: status, total, paid_at,
 *                                refunded_amount, refund_status, refund_reference
 * @param int   $credit           of refunded_amount, given as store credit
 * @param int   $by_hand          of it, returns recorded as refunded another way
 * @param int   $unclear          of it, refunds the provider gave no clear answer about
 * @param bool  $provider_refunds whether the order's provider can send a refund
 * @return array till (out of the receipt's till), elsewhere, unclear: minor
 *               units of the order's currency
 */
function erp_auto_receipt_gone_parts(array $order, $credit, $by_hand, $unclear, $provider_refunds)
{
    $gone = (int) round((float) ($order['refunded_amount'] ?? 0));

    if (((string) ($order['status'] ?? '') === 'cancelled') && ((string) ($order['refund_status'] ?? '') === 'refunded')
        && (strpos((string) ($order['refund_reference'] ?? ''), 'store_credit:') !== 0) && ((int) ($order['paid_at'] ?? 1) > 0)) {
        $gone = max($gone, (int) round((float) ($order['total'] ?? 0)));
    }

    $gone = max(0, $gone - max(0, (int) $credit));
    $elsewhere = $provider_refunds ? min($gone, max(0, (int) $by_hand)) : 0;
    $unclear = min($gone - $elsewhere, max(0, (int) $unclear));

    return array('till' => $gone - $elsewhere - $unclear, 'elsewhere' => $elsewhere, 'unclear' => $unclear);
}

/**
 * erp_auto_receipt_gone_parts() of an order, read from its records.
 *
 * @param array $order orders row
 * @return array
 */
function erp_auto_receipt_gone(array $order)
{
    $sums = array('credit' => 0, 'by_hand' => 0, 'unclear' => 0);

    if (pg_schema_has('order_refunds', 'refund_type')) {
        $unclear = pg_schema_has('order_refunds', 'notes') ? "refund_type = 'return' AND notes LIKE 'Return request #%(unconfirmed%'" : '1 = 0';
        $row = db_item("SELECT
                COALESCE(SUM(CASE WHEN refund_type IN ('credit', 'return_credit') THEN amount_cents ELSE 0 END), 0) AS credit,
                COALESCE(SUM(CASE WHEN refund_type = 'return_manual' THEN amount_cents ELSE 0 END), 0) AS by_hand,
                COALESCE(SUM(CASE WHEN " . $unclear . " THEN amount_cents ELSE 0 END), 0) AS unclear
            FROM order_refunds WHERE order_id = '" . (int) $order['id'] . "'");
        $sums = is_array($row) ? $row : $sums;
    }

    return erp_auto_receipt_gone_parts($order, $sums['credit'], $sums['by_hand'], $sums['unclear'],
        (trim((string) ($order['transaction_id'] ?? '')) !== '') && (pg_payment_refund_driver($order) !== ''));
}

/**
 * What the till has still to give back. A payment a person recorded for the
 * order counts first for the refunds a person has to record. Pure.
 *
 * @param array $gone     erp_auto_receipt_gone_parts()
 * @param int   $auto     paid out by itself so far
 * @param int   $person   paid out by people so far for what was refunded
 * @param int   $reported everything refunded on the payment so far, as the
 *                        provider's message says: it may know a refund the
 *                        order does not. 0 for none
 * @return int never below 0
 */
function erp_auto_receipt_back_due(array $gone, $auto, $person, $reported = 0)
{
    $by_order = $gone['till'] - max(0, (int) $person - $gone['elsewhere'] - $gone['unclear']);
    $by_provider = (int) $reported - max(0, (int) $person - $gone['elsewhere']);

    return max(0, max($by_order, $by_provider) - (int) $auto);
}

/**
 * Which receipts give an amount back, each at most what it still holds: less
 * the payments out of its own till, then those a person made from another.
 * Pure.
 *
 * @param array $receipts erp_auto_receipts_of_order(), oldest first
 * @param array $outs     cash_account_id, amount: in the receipts' currency
 * @param int   $due
 * @return array receipt id => amount, those that give something
 */
function erp_auto_receipt_back_split(array $receipts, array $outs, $due)
{
    $holds = array();

    foreach ($receipts as $receipt) {
        $holds[(int) $receipt['id']] = (int) $receipt['amount'];
    }

    foreach (array(true, false) as $own_till) {
        foreach ($outs as $key => $out) {
            foreach ($receipts as $receipt) {
                if (!$own_till || ((int) $receipt['cash_account_id'] === (int) $out['cash_account_id'])) {
                    $take = min($holds[(int) $receipt['id']], (int) $outs[$key]['amount']);
                    $holds[(int) $receipt['id']] -= $take;
                    $outs[$key]['amount'] -= $take;
                }
            }
        }
    }

    $split = array();

    foreach ($holds as $id => $held) {
        $take = min($held, (int) $due);

        if ($take > 0) {
            $split[$id] = $take;
            $due -= $take;
        }
    }

    return $split;
}

/**
 * Where an order's automatic receipts stand against what went back.
 *
 * @param array $order orders row
 * @return array|null null without an automatic receipt; else receipts (id =>
 *                    row), outs (rows in the receipts' currency), gone
 *                    (erp_auto_receipt_gone_parts()), auto, person (less the
 *                    payments that are no refund's record)
 */
function erp_auto_receipt_back_state(array $order)
{
    $currency = erp_order_invoice_currency($order, erp_base_currency())['currency'];
    $receipts = array();

    foreach (erp_auto_receipts_of_order((int) $order['id']) as $receipt) {
        // Its amounts are compared with the order's.
        if (strtoupper(trim((string) $receipt['currency'])) === $currency) {
            $receipts[(int) $receipt['id']] = $receipt;
        }
    }

    if (empty($receipts)) {
        return null;
    }

    $first = reset($receipts);
    $rate = ((int) $first['amount'] > 0) ? (int) $first['amount_base'] / (int) $first['amount'] : 0;
    $rate_of = function ($code, $date) use ($currency, $rate) {
        return erp_fx_day_rate($code, $date, $currency, $rate);
    };
    $state = array('receipts' => $receipts, 'outs' => array(), 'gone' => erp_auto_receipt_gone($order), 'auto' => 0, 'person' => 0);
    $slack = 0;

    foreach ((array) db_items("SELECT c.cash_account_id, c.amount, c.amount_base, c.currency, c.doc_date, c.created_by FROM erp_cash_transactions c
        WHERE c.order_id = '" . (int) $order['id'] . "' AND c.direction = 'out' AND c.doc_type = 'payment'
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id)
        ORDER BY c.id ASC") as $out) {
        if ((strtoupper(trim((string) $out['currency'])) !== $currency) && ($rate > 0)) {
            // Money out of another till counts at the rate of its own day, as
            // the order card's refund step counts it.
            $counted = erp_fx_money_sum(array($out), $currency, $rate_of);
            $out['amount'] = $counted['amount'];
            $slack += $counted['slack'];
        }

        $state['outs'][] = $out;
        $state[((int) $out['created_by'] === 0) ? 'auto' : 'person'] += (int) $out['amount'];
    }

    // A payment that a later refund counted as given already records none of
    // the refunds: each of them leaves the till by a payment of its own. Once
    // everything reads refunded, the whole payment is in what went back, and
    // such a payment with it.
    if ($state['person'] > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/paid_back_apart.php');
        $whole = max(0, array_sum($state['gone']) + erp_store_credit_refunded((int) $order['id']) - (int) round((float) ($order['refunded_amount'] ?? 0)));
        $state['person'] -= max(0, erp_order_paid_back_apart($order, $currency, $rate)['apart'] - $whole);
    }

    // What the rounding of a home cent hides is no rest to give back.
    $rest = array_sum($state['gone']) - $state['auto'] - $state['person'];
    $state['person'] += (($rest > 0) && ($rest <= $slack)) ? $rest : 0;

    return $state;
}

/**
 * The payment out that gives an amount of a receipt back, for
 * erp_post_receipt(): dated today, or the first day the period lock leaves
 * open, at the rate recorded for that day, else the receipt's own.
 *
 * @param array $order
 * @param array $receipt erp_auto_receipts_of_order()
 * @param int   $amount
 * @return array
 */
function erp_auto_receipt_back_payment(array $order, array $receipt, $amount)
{
    $day = erp_fx_open_day(date('Y-m-d'));
    $currency = strtoupper(trim((string) $receipt['currency']));
    $rate = array();

    // With foreign currencies off it takes the order's invoice's rate
    // (erp_receipt_money_invoice()).
    if (($currency === erp_base_currency()) || erp_fx_enabled()) {
        $rate = erp_auto_receipt_rate(array(
            'source' => ($currency === erp_base_currency()) ? 'base' : (string) $receipt['exchange_rate_source'],
            'rate' => (float) $receipt['exchange_rate'],
            'rate_date' => (string) $receipt['exchange_rate_date'],
        ), '', $day, ($currency === erp_base_currency()) ? false : erp_fx_rate_for($currency, $day));
    }

    return array(
        'direction' => 'payment',
        'account_id' => (int) $receipt['account_id'],
        'cash_account_id' => (int) $receipt['cash_account_id'],
        'amount' => (int) $amount,
        'doc_date' => $day,
        'currency' => $currency,
        'payment_method' => (string) $receipt['payment_method'],
        'description' => mb_substr(pg_log_lang(array('string' => 'Refund for order {var:1}', 'vars' => array((string) $order['order_number']))), 0, 255),
        'order_id' => (int) $order['id'],
        'created_by' => 0,
    ) + $rate;
}

/**
 * Take what went back to an order's buyer out of the till its automatic
 * receipt came into, unless that was done.
 *
 * Asked whether the automatic receipts are on or not: what was written by
 * itself is taken back by itself. Under the order's invoicing lock, as the
 * receipt is written.
 *
 * @param int $order_id
 * @param int $reported erp_auto_receipt_back_due()
 * @return array done (bool), skipped (schema, missing, no_receipt, nothing
 *               or ''), cash_ids, error
 */
function erp_auto_receipt_back_for_order($order_id, $reported = 0)
{
    $order_id = (int) $order_id;
    $answer = array('done' => false, 'skipped' => '', 'cash_ids' => array(), 'error' => '');

    if (!erp_overdue_column_exists('erp_cash_transactions', 'order_id')) {
        return array('skipped' => 'schema') + $answer;
    }

    // Nearly every refund ends here, without waiting for a lock.
    if (empty(erp_auto_receipts_of_order($order_id))) {
        return array('skipped' => 'no_receipt') + $answer;
    }

    $locked = erp_order_invoice_lock($order_id);

    if ($locked === 0) {
        $answer['error'] = erp_notice_text(erp_notice_key('order_busy'));
        erp_auto_receipt_back_refused($order_id, $answer['error']);

        return $answer;
    }

    try {
        return erp_auto_receipt_back_locked($order_id, $reported) + $answer;
    } finally {
        if ($locked === 1) {
            erp_order_invoice_lock($order_id, false);
        }
    }
}

/**
 * erp_auto_receipt_back_for_order(), once the order's lock is held.
 *
 * @param int $order_id
 * @param int $reported
 * @return array the keys of its answer that are not empty
 */
function erp_auto_receipt_back_locked($order_id, $reported)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1");
    $state = is_array($order) ? erp_auto_receipt_back_state($order) : null;

    if ($state === null) {
        return array('skipped' => is_array($order) ? 'no_receipt' : 'missing');
    }

    $split = erp_auto_receipt_back_split($state['receipts'], $state['outs'],
        erp_auto_receipt_back_due($state['gone'], $state['auto'], $state['person'], $reported));

    if (empty($split)) {
        return array('skipped' => 'nothing');
    }

    $cash_ids = array();

    foreach ($split as $receipt_id => $amount) {
        $receipt = $state['receipts'][$receipt_id];
        $posted = erp_post_receipt(erp_auto_receipt_back_payment($order, $receipt, $amount));

        if (empty($posted['success'])) {
            // The order's ERP card says so too (erp_auto_receipt_back_note()).
            erp_auto_receipt_back_refused($order_id, (string) $posted['error']);

            return array('error' => (string) $posted['error'], 'cash_ids' => $cash_ids);
        }

        $cash_ids[] = (int) $posted['cash_id'];
        log_activity(pg_log_lang(array(
            'string' => 'Money of order (#{var:1}) went back to the buyer: {var:2} was taken out of {var:3} automatically, payment #{var:4}.',
            'vars' => array((string) $order['order_number'], pg_staff_lang(function () use ($amount, $receipt) {
                    return erp_money_out_currency($amount, strtoupper(trim((string) $receipt['currency'])));
                }),
                erp_auto_receipt_back_till_name($receipt), (int) $posted['cash_id']),
        )));
    }

    return array('done' => true, 'cash_ids' => $cash_ids);
}

/**
 * The name of a receipt's till, its number when it is gone.
 *
 * @param array $receipt
 * @return string
 */
function erp_auto_receipt_back_till_name(array $receipt)
{
    $name = trim((string) db_value("SELECT name FROM erp_cash_accounts WHERE id = '" . (int) $receipt['cash_account_id'] . "' LIMIT 1"));

    return ($name !== '') ? $name : '#' . (int) $receipt['cash_account_id'];
}

/**
 * Say in the site log that a refund did not leave the till, once a request:
 * a full refund asks again when it cancels the order.
 *
 * @param int    $order_id
 * @param string $reason
 * @return void
 */
function erp_auto_receipt_back_refused($order_id, $reason)
{
    static $said = array();

    $key = (int) $order_id . ':' . $reason;

    if (isset($said[$key])) {
        return;
    }

    $said[$key] = true;
    log_activity(pg_log_lang(array(
        'string' => 'Money of order (#{var:1}) went back to the buyer, but it could not be taken out of the till automatically: {var:2}',
        'vars' => array((string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1"), trim((string) $reason)),
    )));
}

/**
 * What went back to an order's buyer and no payment out shows yet, by its
 * records alone: a refund only the provider's message told of is in the site
 * log.
 *
 * @param array $order orders row
 * @return array|null null when nothing is missing; else amount, till (of it,
 *                    what should have left by itself), unclear (of it, what
 *                    the provider has not confirmed), receipt
 */
function erp_auto_receipt_back_missing(array $order)
{
    $state = erp_auto_receipt_back_state($order);

    if ($state === null) {
        return null;
    }

    $split = erp_auto_receipt_back_split($state['receipts'], $state['outs'],
        max(0, array_sum($state['gone']) - $state['auto'] - $state['person']));

    if (empty($split)) {
        return null;
    }

    $amount = array_sum($split);
    $till = min($amount, erp_auto_receipt_back_due($state['gone'], $state['auto'], $state['person']));

    return array(
        'amount' => $amount,
        'till' => $till,
        'unclear' => min($amount - $till, $state['gone']['unclear']),
        'receipt' => $state['receipts'][(int) key($split)],
    );
}

/**
 * The note of the order's ERP card for a refund no till shows, with the way
 * to recording it; '' when there is none.
 *
 * @param array $order orders row
 * @return string HTML
 */
function erp_auto_receipt_back_note(array $order)
{
    $missing = erp_auto_receipt_back_missing($order);

    if ($missing === null) {
        return '';
    }

    $receipt = $missing['receipt'];
    $currency = strtoupper(trim((string) $receipt['currency']));
    $texts = array();

    foreach (array('till' => $missing['till'], 'unclear' => $missing['unclear'], 'elsewhere' => $missing['amount'] - $missing['till'] - $missing['unclear']) as $reason => $amount) {
        if ($amount > 0) {
            $texts[] = erp_auto_receipt_back_text($reason, erp_money_out_currency($amount, $currency), erp_auto_receipt_back_till_name($receipt),
                ($reason === 'till') ? erp_post_receipt_check(erp_auto_receipt_back_payment($order, $receipt, $amount)) : '');
        }
    }

    return erp_auto_receipt_note_html(implode(' ', $texts), !erp_can_record_receipt() ? array() : array(array(
        'label' => lang('Record a Payment'),
        'url' => 'add_erp_receipt.php?direction=payment&account_id=' . (int) $receipt['account_id'] . '&amount=' . (int) $missing['amount']
            . '&currency=' . rawurlencode($currency) . '&method=' . rawurlencode((string) $receipt['payment_method']) . '&back_order=' . (int) $order['id']
            . '&description=' . rawurlencode(lang(array('string' => 'Refund for order {var:1}', 'vars' => (string) $order['order_number']))),
    )));
}

/**
 * Why a refund is in no till, for the order's ERP card. Pure but for lang().
 *
 * @param string $reason  till, elsewhere or unclear
 * @param string $amount  with its currency
 * @param string $till    the till's name
 * @param string $refusal why the till cannot pay it now, '' when it could
 * @return string plain text
 */
function erp_auto_receipt_back_text($reason, $amount, $till, $refusal)
{
    if ((string) $reason === 'elsewhere') {
        return lang(array('string' => '{var:1} was given back to the buyer another way, so it was not taken out of a till automatically. Record which till or bank it left.', 'vars' => array($amount)));
    }

    if ((string) $reason === 'unclear') {
        return lang(array('string' => 'The payment provider has not confirmed the refund of {var:1}, so it was not taken out of a till. Once it is confirmed, record it.', 'vars' => array($amount)));
    }

    return trim(lang(array('string' => '{var:1} went back to the buyer, but it was not taken out of {var:2} automatically.', 'vars' => array($amount, $till))) . ' ' . $refusal);
}
