<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the receipt of a cancelled order that was given back as store credit
 * while no record tied the receipt to the order.
 *
 * Store credit takes back the credit the order's receipts left on the
 * customer's account (erp_store_credit_catch_up()). A receipt recorded
 * without naming the order, or taken off its invoice, is not known to be the
 * order's: nothing is posted on a guess, and the account stays in credit.
 * This says how much that is and which receipts could be the order's. The
 * order card offers them; the one a person picks is tied to the order, and
 * the entry follows from the tie.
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

// How many receipts the order card offers at most.
if (!defined('ERP_ORDER_CREDIT_TIE_OFFERED')) {
    define('ERP_ORDER_CREDIT_TIE_OFFERED', 5);
}

/**
 * The part of an order's store credit that stays on the account as credit, in
 * the base currency: the part no entry has taken back, at most the credit the
 * account has once the sale itself is off it. A payment that was never
 * recorded left no credit, so nothing stays. Pure.
 *
 * @param int $balance  the account's balance, below zero when in credit
 * @param int $worth    what the order's standing invoice still charges
 * @param int $gap_base store credit given and not on the account yet
 * @return int
 */
function erp_order_credit_stays($balance, $worth, $gap_base)
{
    return max(0, min((int) $worth - (int) $balance, (int) $gap_base));
}

/**
 * The receipts that can be the order's, the likeliest first: those of exactly
 * the missing payment or the store credit not posted yet, then the others,
 * each in the order given. A receipt above what was paid for the order is
 * left out: tied, all of it would count as this order's money. Pure.
 *
 * @param array  $receipts rows with amount, currency, amount_base
 * @param int    $missing  the order's payment no record is tied to
 * @param int    $gap      store credit given and not on the account yet
 * @param string $currency the order's currency, that of both amounts
 * @param float  $rate     base units one unit of it is worth
 * @return array
 */
function erp_order_credit_fitting(array $receipts, $missing, $gap, $currency, $rate)
{
    $exact = array();
    $others = array();

    foreach ($receipts as $receipt) {
        if ((float) $rate <= 0) {
            break;
        }

        $amount = (strtoupper(trim((string) $receipt['currency'])) === $currency)
            ? (int) $receipt['amount'] : (int) round((int) $receipt['amount_base'] / (float) $rate);

        if (($amount <= 0) || ($amount > (int) $missing)) {
            continue;
        }

        if (($amount === (int) $missing) || ($amount === (int) $gap)) {
            $exact[] = $receipt;
        } else {
            $others[] = $receipt;
        }
    }

    return array_slice(array_merge($exact, $others), 0, ERP_ORDER_CREDIT_TIE_OFFERED);
}

/**
 * The store credit of a cancelled order that no receipt is tied to.
 *
 * @param int $order_id
 * @return array|null null when nothing stays on the account; else account_id,
 *                    stays (base currency), receipts (rows of
 *                    erp_cash_transactions, erp_order_credit_fitting())
 */
function erp_order_credit_untied($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_schema_has('order_refunds', 'refund_type')
        || !erp_overdue_column_exists('erp_cash_transactions', 'order_id')) {
        return null;
    }

    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' AND status = 'cancelled' LIMIT 1");
    $document = is_array($order) ? erp_order_invoice_currency($order, erp_base_currency()) : null;

    if (($document === null) || ((float) $document['rate'] <= 0)) {
        return null;
    }

    $rate = (float) $document['rate'];
    $gap = erp_store_credit_refunded($order_id) - erp_store_credit_posted($order_id)['amount'];

    if ($gap <= 0) {
        return null;
    }

    $invoice = db_item("SELECT id, order_id, account_id, status, currency, exchange_rate, grand_total_base FROM erp_invoices
        WHERE id IN (" . erp_order_documents_in($order_id) . ") AND direction = 'sales' AND doc_type = 'invoice' AND status <> 'draft'
        ORDER BY (status <> 'cancelled') DESC, id DESC LIMIT 1");
    $account_id = is_array($invoice) ? (int) $invoice['account_id'] : erp_order_invoice_account_id($order);

    if ($account_id <= 0) {
        return null;
    }

    $worth = 0;
    $tied = 0;

    if (is_array($invoice) && ((string) $invoice['status'] !== 'cancelled')) {
        $shared = erp_invoice_is_shared($invoice);
        $worth = max(0, ($shared ? erp_home_value(erp_invoice_order_total($invoice, $order_id), (float) $invoice['exchange_rate']) : (int) $invoice['grand_total_base'])
            - (int) db_value("SELECT COALESCE(SUM(grand_total_base), 0) FROM erp_invoices
            WHERE parent_invoice_id = '" . (int) $invoice['id'] . "' AND doc_type = 'return' AND status <> 'cancelled'"
            . ($shared ? " AND id IN (" . erp_order_documents_in($order_id) . ")" : '')));
        $tied = (int) erp_store_credit_order_money($invoice, $order_id)['in'];
    } else {
        foreach (erp_store_credit_receipts($order_id, $document['currency'], $rate) as $money) {
            $tied += (int) $money['in'];
        }
    }

    $balance = (int) db_value("SELECT COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount_base ELSE -amount_base END), 0)
        FROM erp_account_transactions WHERE account_id = '" . $account_id . "'") - erp_held_deposit_position($account_id);
    $stays = erp_order_credit_stays($balance, $worth, erp_home_value($gap, $rate, array($balance, $worth)));

    if ($stays <= 0) {
        return null;
    }

    // refunded_amount is every payment of the order that went back, as money
    // or as store credit: what its receipts came to.
    $missing = max($gap, (int) ($order['refunded_amount'] ?? 0) - $tied);

    $no_deposit = erp_held_deposit_ready()
        ? " AND NOT EXISTS (SELECT 1 FROM erp_account_transactions h WHERE h.doc_type = 'collection' AND h.doc_id = c.id AND h.held_deposit > 0)" : '';

    $receipts = (array) db_items("SELECT c.id, c.cash_account_id, c.doc_date, c.amount, c.currency, c.amount_base, c.description
        FROM erp_cash_transactions c
        WHERE c.account_id = '" . $account_id . "' AND c.direction = 'in' AND c.doc_type = 'collection' AND c.order_id = 0
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id)
          AND NOT EXISTS (SELECT 1 FROM erp_account_transactions t
              WHERE t.doc_type = 'collection' AND t.doc_id = c.id AND " . pg_erp_settled_sql('e.account_txn_id = t.id') . " <> 0)" . $no_deposit . "
        ORDER BY c.doc_date DESC, c.id DESC LIMIT 200");

    $receipts = array_filter(erp_order_credit_fitting($receipts, $missing, $gap, $document['currency'], $rate), function ($receipt) {
        // A bounced cheque's movements cancel each other out.
        return erp_cheque_allocation_refusal(erp_cheque_for_cash((int) $receipt['id'])) === '';
    });

    return array('account_id' => $account_id, 'stays' => $stays, 'receipts' => array_values($receipts));
}

/**
 * What the order screen says after the refund when part of the store credit
 * stays on the customer's account; '' when nothing does.
 *
 * @param int $order_id
 * @return string plain text
 */
function erp_order_credit_message($order_id)
{
    $untied = erp_order_credit_untied($order_id);

    if ($untied === null) {
        return '';
    }

    return lang(array(
        'string' => '{var:1} of this order\'s store credit is still credit on the customer\'s ERP account, because no receipt there is tied to this order. Settle it in the "Refund of the money" step of "Invoice and delivery documents" below.',
        'vars' => erp_money_out($untied['stays']),
    ));
}

/**
 * The "Refund of the money" step while store credit stays on the account: the
 * receipts that can be the order's, each a button that asks first.
 *
 * @param array $untied   erp_order_credit_untied()
 * @param bool  $can_cash erp_order_flow_can_cash()
 * @return array a step of erp_order_flow_state(), with choices
 */
function erp_order_credit_step(array $untied, $can_cash)
{
    $step = array(
        'label' => lang('Refund of the money'),
        'state' => 'blocked',
        'title' => '',
        'facts' => array(),
        'action' => '',
        'reason' => lang(array('string' => 'The order was given back as store credit, but {var:1} of it is still credit on the customer\'s account: no receipt there is tied to this order.', 'vars' => erp_money_out($untied['stays']))),
        'links' => array(array('label' => lang('Open the account'), 'url' => 'edit_erp_account.php?id=' . (int) $untied['account_id'])),
        'choices' => array(),
    );

    if (empty($untied['receipts'])) {
        $step['reason'] .= ' ' . lang('No receipt on the account fits what was paid for the order; look at its movements.');

        return $step;
    }

    if (!$can_cash) {
        $step['reason'] .= ' ' . lang('Choosing the receipt needs the cash right. A user who has it can do it here.');

        return $step;
    }

    $step['state'] = 'ready';
    $step['reason'] .= ' ' . lang('Which receipt was this order\'s payment?');

    foreach ($untied['receipts'] as $receipt) {
        $money = erp_money_out_currency((int) $receipt['amount'], strtoupper(trim((string) $receipt['currency'])));
        $date = prepare_form_data_for_output((string) $receipt['doc_date'], 'date', false);
        $description = trim((string) $receipt['description']);
        $confirm = lang(array('string' => 'Was receipt #{var:1} of {var:2}, dated {var:3}, this order\'s payment? It is tied to the order, and the store credit is taken off the customer\'s account.', 'vars' => array((int) $receipt['id'], $money . (($description !== '') ? ' (' . $description . ')' : ''), $date)));

        $step['choices'][] = array(
            'action' => 'receipt_tie:' . (int) $receipt['id'],
            'label' => lang(array('string' => 'Receipt #{var:1}', 'vars' => (int) $receipt['id'])) . ' · ' . $date . ' · ' . $money,
            'confirm' => $confirm,
        );
    }

    return $step;
}

/**
 * Tie a receipt to the order whose payment it was, and put the store credit
 * given for the order on the account. Both or neither.
 *
 * @param int $order_id
 * @param int $cash_id
 * @param int $user_id
 * @return array success, message, error
 */
function erp_order_credit_tie($order_id, $cash_id, $user_id = 0)
{
    $order_id = (int) $order_id;
    $cash_id = (int) $cash_id;
    $fail = function ($message) {
        return array('success' => false, 'message' => '', 'error' => $message);
    };

    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' LIMIT 1");
    $receipt = db_item("SELECT cash_account_id, account_id FROM erp_cash_transactions WHERE id = '" . $cash_id . "' LIMIT 1");

    if (!is_array($order) || !is_array($receipt)) {
        return $fail(lang('The receipt could not be found.'));
    }

    // The order's invoicing lock, as the refund takes it: an invoice written
    // or a refund given meanwhile is either read below or comes after.
    $locked = erp_order_invoice_lock($order_id);

    if ($locked === 0) {
        return $fail(erp_notice_text(erp_notice_key('order_busy')));
    }

    $accounts = array_merge(erp_store_credit_order_accounts($order), array((int) $receipt['account_id']));
    $error = '';
    $posted = 0;

    if (!erp_tx_begin()) {
        $error = erp_tx_error();
    } else {
        // Till, movement, account: the order every ERP write locks in. The
        // receipts are read again under the locks, so one cancelled,
        // allocated or tied in the meantime is no longer among them.
        if (!erp_lock_rows('erp_cash_accounts', array((int) $receipt['cash_account_id']))
            || !erp_lock_rows('erp_cash_transactions', array($cash_id))
            || !erp_lock_rows('erp_accounts', $accounts)) {
            $error = erp_db_error();
        } else {
            $untied = erp_order_credit_untied($order_id);
            $before = erp_store_credit_posted($order_id)['base'];

            if (($untied === null) || !in_array($cash_id, array_map('intval', array_column($untied['receipts'], 'id')), true)) {
                $error = lang('This step is not available for the order any more; the screen has been refreshed.');
            } elseif ((erp_query("UPDATE erp_cash_transactions SET order_id = '" . $order_id . "' WHERE id = '" . $cash_id . "' AND order_id = 0") === false)
                || !erp_store_credit_catch_up($order_id, 0, (int) $user_id)) {
                $error = trim(lang('The receipt was not tied to the order.') . ' ' . erp_db_error());
            } else {
                $posted = erp_store_credit_posted($order_id)['base'] - $before;
            }
        }

        if (($error === '') && !erp_tx_commit()) {
            $error = trim(lang('The receipt was not tied to the order.') . ' ' . erp_db_error());
        }

        if ($error !== '') {
            erp_tx_rollback();
        }
    }

    if ($locked === 1) {
        erp_order_invoice_lock($order_id, false);
    }

    if ($error !== '') {
        return $fail($error);
    }

    log_activity(pg_log_lang(array('string' => 'erp receipt (#{var:1}) was tied to order ({var:2})', 'vars' => array($cash_id, (string) $order['order_number']))));

    return array('success' => true, 'error' => '', 'message' => lang(array(
        'string' => 'Receipt #{var:1} is tied to the order, and {var:2} of store credit was taken off the customer\'s account.',
        'vars' => array($cash_id, erp_money_out($posted)),
    )));
}
