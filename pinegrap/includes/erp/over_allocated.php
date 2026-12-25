<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the money a return leaves on an invoice.
 *
 * An invoice of 1,000 holds a receipt of 500 when goods for 700 come back: it
 * asks for 300 and keeps the 500, so the receipt reads as allocated in full
 * while the account is 200 in credit, and a later invoice stays overdue
 * beside money the shop has. The receipt and the invoice name that part, and
 * one press takes exactly it off the allocation: the receipt then reads as
 * unallocated by it and offers the open invoices as it always does.
 *
 * Nothing is freed by itself, and nothing is posted for it: an allocation is
 * no money (settlement.php). Only the exchange difference of an invoice in
 * another currency is worked out again, as after an allocation taken off.
 *
 * What is on the invoice too many is not enough to know: it may have been
 * paid back or given as store credit since, and the allocation does not say
 * so. The account does (erp_account_open_deposits()), so no more is named
 * than the part of its credit that stands on no receipt yet.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/* ------------------------------------------------------------- what is there */

/**
 * How much money an invoice holds beyond what it asks for. A closed remainder
 * is no money, so it is not in it. Pure.
 *
 * @param array $allocations rows with amount and source_type
 * @param int   $due         the invoice's total less its returns
 * @return int  Kurus, never negative
 */
function erp_over_allocated_excess(array $allocations, $due)
{
    $money = 0;

    foreach ($allocations as $row) {
        $money += ((string) $row['source_type'] === 'remainder') ? 0 : (int) $row['amount'];
    }

    return max(0, $money - max(0, (int) $due));
}

/**
 * The receipts a surplus comes off, the newest first: the earlier money paid
 * the invoice. Pure.
 *
 * @param array $allocations rows with id, doc_date, amount, source_type and
 *                           'stays' (true: never taken off, a bounced cheque)
 * @param int   $wanted
 * @return array the rows taken from, each with 'over', the part of it
 */
function erp_over_allocated_pick(array $allocations, $wanted)
{
    usort($allocations, function ($a, $b) {
        $by_date = strcmp((string) $b['doc_date'], (string) $a['doc_date']);

        return ($by_date !== 0) ? $by_date : ((int) $b['id'] - (int) $a['id']);
    });

    $wanted = (int) $wanted;
    $picked = array();

    foreach ($allocations as $row) {
        if (!empty($row['stays']) || !in_array((string) $row['source_type'], array('collection', 'payment'), true)) {
            continue;
        }

        $share = min($wanted, (int) $row['amount']);

        if ($share <= 0) {
            continue;
        }

        $row['over'] = $share;
        $picked[] = $row;
        $wanted -= $share;
    }

    return $picked;
}

/**
 * The money that waits on an invoice which asks for less after a return.
 *
 * What does not count:
 * - what the account no longer holds: paid back, given as store credit, or
 *   covering a debt no invoice stands for;
 * - a gift card's allocation, which goes only with its invoice;
 * - a closed remainder, a bounced cheque or note, and a receipt whose money
 *   is in another currency than the invoice.
 *
 * A receipt dated in the closed period is named, with 'locked' set: its
 * allocation stays as it was filed.
 *
 * @param array $invoice id, account_id, direction, doc_type, status, currency,
 *                       exchange_rate, grand_total, paid_total
 * @return array over (named), free (what a press takes off), locked (why the
 *               rest is not, '' when nothing is held back), rows (settlement
 *               id, account_txn_id, cash_id, source_type, doc_date, amount,
 *               over, locked)
 */
function erp_over_allocated($invoice)
{
    $none = array('over' => 0, 'free' => 0, 'locked' => '', 'rows' => array());

    if (!is_array($invoice) || ((string) $invoice['doc_type'] !== 'invoice') || in_array((string) $invoice['status'], array('draft', 'cancelled'), true)
        || ((int) $invoice['paid_total'] <= 0)) {
        return $none;
    }

    $invoice_id = (int) $invoice['id'];
    $due = (int) $invoice['grand_total'] - erp_invoice_returned_total($invoice_id);

    if ((int) $invoice['paid_total'] <= $due) {
        return $none;
    }

    $currency = erp_fx_money_currency($invoice);
    $allocations = (array) db_items("SELECT s.id, s.account_txn_id, s.amount, s.doc_date, t.doc_type AS source_type,
            t.doc_id AS cash_id, t.currency, t.exchange_rate
        FROM erp_settlements s
        LEFT JOIN erp_account_transactions t ON s.account_txn_id = t.id
        WHERE s.invoice_id = '" . $invoice_id . "'");
    $excess = erp_over_allocated_excess($allocations, $due);

    if ($excess <= 0) {
        return $none;
    }

    // The part of the account's credit that stands on no receipt: the money
    // still there that nobody can allocate yet.
    $held = erp_account_open_deposits((int) $invoice['account_id'], $currency, (string) $invoice['direction'] === 'sales');
    $waiting = min($excess, (int) $held['total'] - (int) $held['named']);

    if ($waiting <= 0) {
        return $none;
    }

    foreach ($allocations as $key => $row) {
        $allocations[$key]['stays'] = (erp_fx_money_currency($row) !== $currency)
            || (erp_cheque_allocation_refusal(erp_cheque_for_cash((int) $row['cash_id'])) !== '');
    }

    $over = $none;

    foreach (erp_over_allocated_pick($allocations, $waiting) as $row) {
        $row['locked'] = erp_lock_refusal((string) $row['doc_date']);
        $over['over'] += $row['over'];
        $over['free'] += ($row['locked'] === '') ? $row['over'] : 0;
        $over['locked'] = ($over['locked'] !== '') ? $over['locked'] : $row['locked'];
        $over['rows'][] = $row;
    }

    return $over;
}

/**
 * The same for one receipt on one of its invoices: its own share alone.
 *
 * @param array $over   erp_over_allocated()
 * @param int   $txn_id the receipt's ledger row
 * @return array the same shape
 */
function erp_over_allocated_of(array $over, $txn_id)
{
    $own = array('over' => 0, 'free' => 0, 'locked' => '', 'rows' => array());

    foreach ($over['rows'] as $row) {
        if ((int) $row['account_txn_id'] === (int) $txn_id) {
            $own = array('over' => $row['over'], 'free' => ($row['locked'] === '') ? $row['over'] : 0, 'locked' => $row['locked'], 'rows' => array($row));
        }
    }

    return $own;
}

/**
 * The columns erp_over_allocated() reads, for a query over erp_invoices i.
 *
 * @return string
 */
function erp_over_allocated_columns()
{
    return 'i.id, i.account_id, i.direction, i.doc_type, i.status, i.currency, i.exchange_rate, i.full_number, i.grand_total, i.paid_total';
}

/**
 * What a list of receipts has too many on each of their invoices.
 *
 * @param int[] $txn_ids the receipts' ledger rows
 * @return array ledger row => invoice id => array('invoice' => row, 'own' => erp_over_allocated_of())
 */
function erp_over_allocated_receipts($txn_ids)
{
    $txn_ids = array_values(array_unique(array_filter(array_map('intval', (array) $txn_ids))));
    $found = array();

    if (empty($txn_ids)) {
        return $found;
    }

    // Only an invoice with a standing return can hold too much.
    foreach ((array) db_items("SELECT DISTINCT " . erp_over_allocated_columns() . "
        FROM erp_settlements s
        INNER JOIN erp_invoices i ON i.id = s.invoice_id
        WHERE s.account_txn_id IN (" . implode(',', $txn_ids) . ")
          AND EXISTS (SELECT 1 FROM erp_invoices r WHERE r.parent_invoice_id = i.id AND r.doc_type = 'return' AND r.status <> 'cancelled')
        ORDER BY i.id ASC") as $invoice) {
        $over = erp_over_allocated($invoice);

        foreach ($over['rows'] as $row) {
            if (in_array((int) $row['account_txn_id'], $txn_ids, true)) {
                $found[(int) $row['account_txn_id']][(int) $invoice['id']] = array('invoice' => $invoice, 'own' => erp_over_allocated_of($over, $row['account_txn_id']));
            }
        }
    }

    return $found;
}

/**
 * The invoices of an account that hold money in one currency beyond what they
 * ask for, the oldest first, together never more than what waits.
 *
 * @param int    $account_id
 * @param string $currency  erp_fx_money_currency()
 * @param bool   $is_sales
 * @param int    $waiting   the account's credit that stands on no receipt
 * @return array rows with id, full_number and over
 */
function erp_over_allocated_invoices($account_id, $currency, $is_sales, $waiting)
{
    $found = array();
    $waiting = (int) $waiting;

    if ($waiting <= 0) {
        return $found;
    }

    foreach ((array) db_items("SELECT " . erp_over_allocated_columns() . "
        FROM erp_invoices i
        INNER JOIN (SELECT r.parent_invoice_id, SUM(r.grand_total) AS returned FROM erp_invoices r
            WHERE r.account_id = '" . (int) $account_id . "' AND r.doc_type = 'return' AND r.status <> 'cancelled'
            GROUP BY r.parent_invoice_id) b ON b.parent_invoice_id = i.id
        WHERE i.account_id = '" . (int) $account_id . "'
          AND i.direction = '" . ($is_sales ? 'sales' : 'purchase') . "'
          AND i.doc_type = 'invoice' AND i.status NOT IN ('draft', 'cancelled')
          AND i.paid_total > i.grand_total - b.returned
        ORDER BY i.issue_date ASC, i.id ASC") as $invoice) {
        if (($waiting <= 0) || (erp_fx_money_currency($invoice) !== $currency)) {
            continue;
        }

        $share = min($waiting, erp_over_allocated($invoice)['over']);

        if ($share > 0) {
            $found[] = array('id' => (int) $invoice['id'], 'full_number' => (string) $invoice['full_number'], 'over' => $share);
            $waiting -= $share;
        }
    }

    return $found;
}

/**
 * What an account holds that no invoice has taken, in each currency it has
 * movements in, with the invoices some of it still stands on.
 *
 * @param int $account_id
 * @return array rows of erp_account_open_deposits() with currency, is_sales
 *               and invoices (erp_over_allocated_invoices())
 */
function erp_over_allocated_account($account_id)
{
    $currencies = array();

    foreach ((array) db_items("SELECT DISTINCT currency, exchange_rate = 1 AS at_one FROM erp_account_transactions
        WHERE account_id = '" . (int) $account_id . "' AND kind <> 'fx_diff'") as $row) {
        $currency = erp_fx_money_currency(array('currency' => $row['currency']) + (((int) $row['at_one'] === 1) ? array('exchange_rate' => 1) : array()));
        $currencies[$currency] = $currency;
    }

    $held = array();
    $kind = (string) db_value("SELECT kind FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1");

    foreach ($currencies as $currency) {
        foreach (array(true, false) as $is_sales) {
            $row = erp_account_open_deposits((int) $account_id, $currency, $is_sales);
            $row['total'] = erp_over_allocated_account_held($kind, $is_sales, (int) $row['total'], (int) $row['named']);

            if ((int) $row['total'] > 0) {
                $held[] = $row + array(
                    'currency' => $currency,
                    'is_sales' => $is_sales,
                    'invoices' => erp_over_allocated_invoices((int) $account_id, $currency, $is_sales, (int) $row['total'] - (int) $row['named']),
                );
            }
        }
    }

    return $held;
}

/**
 * How much of an account's credit is money that somebody holds. What a firm
 * still owes a supplier from before (an opening balance) is a credit on the
 * account too, and no money the supplier left there; a customer's opening
 * debt is the same the other way round. On the side an account does not have,
 * only money that came or went by a receipt or payment counts. Pure.
 *
 * @param string $kind      customer, supplier or both
 * @param bool   $is_sales  the money a customer has with the firm; false: the
 *                          firm's with a supplier
 * @param int    $total     erp_account_open_deposits()
 * @param int    $named     the part of it on receipts or payments
 * @return int
 */
function erp_over_allocated_account_held($kind, $is_sales, $total, $named)
{
    return ((string) $kind === ($is_sales ? 'supplier' : 'customer')) ? min((int) $total, (int) $named) : (int) $total;
}

/* ---------------------------------------------------------------- freeing it */

/**
 * Take the surplus off an invoice's allocations. The money stays on the
 * account and reads as unallocated on its receipt.
 *
 * Every figure is read again under the locks an allocation takes, in its
 * order, so a second press waits, finds nothing left and writes nothing.
 *
 * @param int $invoice_id
 * @param int $seen        the amount the person was asked about; another one
 *                         now is refused
 * @param int $created_by
 * @param int $txn_id      one receipt's ledger row; 0: all of them
 * @return array ['success' => bool, 'freed' => int, 'rows' => array, 'error' => string]
 */
function erp_over_allocated_free($invoice_id, $seen, $created_by = 0, $txn_id = 0)
{
    $invoice_id = (int) $invoice_id;

    $fail = function ($message) {
        return array('success' => false, 'freed' => 0, 'rows' => array(), 'error' => ($message !== '') ? $message : lang('The allocation could not be saved.'));
    };
    $undo = function () use ($fail) {
        $error = erp_db_error();
        erp_tx_rollback();

        return $fail($error);
    };

    $account_id = (int) db_value("SELECT account_id FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if ($account_id <= 0) {
        return $fail(lang('The invoice could not be found.'));
    }

    // The receipts are listed before the transaction, so their tills can be
    // locked first; one allocated in between is not among them and the
    // figures asked again below then differ.
    $receipts = (array) db_items("SELECT DISTINCT t.id, t.doc_id AS cash_id, c.cash_account_id
        FROM erp_settlements s
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id AND t.doc_type IN ('collection', 'payment')
        INNER JOIN erp_cash_transactions c ON c.id = t.doc_id
        WHERE s.invoice_id = '" . $invoice_id . "'" . (((int) $txn_id > 0) ? " AND t.id = '" . (int) $txn_id . "'" : ''));

    if (empty($receipts)) {
        return $fail(lang('No money is left to free on this invoice.'));
    }

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    if (!erp_lock_rows('erp_cash_accounts', array_column($receipts, 'cash_account_id'))
        || !erp_lock_rows('erp_cash_transactions', array_column($receipts, 'cash_id'))
        || !erp_lock_rows('erp_invoices', array($invoice_id))
        || !erp_lock_rows('erp_accounts', array($account_id))
        || !erp_lock_rows('erp_account_transactions', array_column($receipts, 'id'))) {
        return $undo();
    }

    $invoice = db_item("SELECT " . erp_over_allocated_columns() . " FROM erp_invoices i WHERE i.id = '" . $invoice_id . "' LIMIT 1 FOR UPDATE");

    if (!is_array($invoice) || ((int) $invoice['account_id'] !== $account_id)) {
        erp_tx_rollback();

        return $fail(lang('The invoice could not be found.'));
    }

    $over = erp_over_allocated($invoice);

    if ((int) $txn_id > 0) {
        $over = erp_over_allocated_of($over, $txn_id);
    }

    $refusal = '';

    if ($over['over'] <= 0) {
        $refusal = lang('No money is left to free on this invoice.');
    } elseif ($over['free'] <= 0) {
        $refusal = $over['locked'];
    } elseif ($over['free'] !== (int) $seen) {
        $refusal = lang('What can be freed on this invoice has changed since the page was opened. Look at the amount again.');
    }

    if ($refusal !== '') {
        erp_tx_rollback();

        return $fail($refusal);
    }

    $rows = array();
    $known = array_map('intval', array_column($receipts, 'id'));

    foreach ($over['rows'] as $row) {
        if ($row['locked'] !== '') {
            continue;
        }

        if (!in_array((int) $row['account_txn_id'], $known, true) || !erp_over_allocated_lower($invoice, $row, (int) $created_by)) {
            return $undo();
        }

        $rows[] = $row;
    }

    if (!erp_settlement_after_reopen($invoice_id, (string) $invoice['currency'], (int) $created_by) || !erp_tx_commit()) {
        return $undo();
    }

    foreach ($rows as $row) {
        log_activity(pg_log_lang(array(
            'string' => ((string) $row['source_type'] === 'payment')
                ? 'erp payment (#{var:1}): {var:2} on invoice ({var:3}) was freed after a return and is unallocated'
                : 'erp receipt (#{var:1}): {var:2} on invoice ({var:3}) was freed after a return and is unallocated',
            'vars' => array((int) $row['cash_id'], erp_money_out_currency($row['over'], (string) $invoice['currency']), (string) $invoice['full_number']),
        )));
    }

    return array('success' => true, 'freed' => $over['free'], 'rows' => $rows, 'error' => '');
}

/**
 * Lower one allocation by its surplus, or take it off when nothing is left
 * of it.
 *
 * @param array $invoice
 * @param array $row        one of erp_over_allocated()'s rows
 * @param int   $created_by
 * @return bool
 */
function erp_over_allocated_lower($invoice, $row, $created_by)
{
    $left = (int) $row['amount'] - (int) $row['over'];

    if ($left <= 0) {
        // The allocation is what tied the receipt to the invoice's order.
        // Money that was the order's alone keeps the order's number, so a
        // refund of the order still finds where it went.
        if (((string) $row['source_type'] === 'collection') && erp_overdue_column_exists('erp_cash_transactions', 'order_id')
            && (erp_query("UPDATE erp_cash_transactions c
                INNER JOIN erp_invoices i ON i.id = '" . (int) $invoice['id'] . "' AND i.order_id > 0
                SET c.order_id = i.order_id
                WHERE c.id = '" . (int) $row['cash_id'] . "' AND COALESCE(c.order_id, 0) = 0 AND c.amount = '" . (int) $row['amount'] . "'") === false)) {
            return false;
        }
    }

    return erp_allocation_lower($invoice, $row, $created_by);
}

/**
 * Take 'over' off one allocation, or the whole of it when nothing is left.
 * The base value is the rest at the receipt's own rate, as an allocation of
 * that amount would have been given. Runs inside the caller's transaction.
 *
 * @param array $invoice    id, account_id
 * @param array $row        id, account_txn_id, amount, over, doc_date,
 *                          currency and exchange_rate (the receipt's)
 * @param int   $created_by
 * @return bool
 */
function erp_allocation_lower($invoice, $row, $created_by)
{
    $left = (int) $row['amount'] - (int) $row['over'];

    if ($left <= 0) {
        return erp_unsettle((int) $row['id']);
    }

    return erp_settle(array(
        'invoice_id' => (int) $invoice['id'],
        'account_txn_id' => (int) $row['account_txn_id'],
        'account_id' => (int) $invoice['account_id'],
        'amount' => $left,
        'amount_base' => (erp_fx_money_currency($row) === erp_base_currency()) ? $left : erp_home_allocation_read((int) $invoice['id'], $left, (float) $row['exchange_rate'], (int) $row['account_txn_id'])['base'],
        'doc_date' => (string) $row['doc_date'],
        'created_by' => (int) $created_by,
    ));
}

/* ------------------------------------------------------------------ screens */

/**
 * The question asked before the press: the invoice, the amount, the receipts
 * and what becomes free. Plain text.
 *
 * @param array $over    erp_over_allocated() or erp_over_allocated_of()
 * @param array $invoice full_number, currency, exchange_rate
 * @return string
 */
function erp_over_allocated_question(array $over, $invoice)
{
    $currency = (string) $invoice['currency'];
    $names = array();

    foreach ($over['rows'] as $row) {
        if ($row['locked'] === '') {
            $names[] = erp_over_allocated_receipt_name($row) . ' (' . erp_money_out_currency($row['over'], $currency) . ')';
        }
    }

    return lang(array(
        'string' => 'Free {var:1} on invoice {var:2}? It becomes unallocated on {var:3} and can be allocated to an open invoice.',
        'vars' => array(erp_money_out_currency($over['free'], $currency), (string) $invoice['full_number'], implode(', ', $names)),
    )) . ' ' . (erp_document_in_base($invoice)
        ? lang('The invoice keeps what it asks for, and the balance of the account does not change.')
        : lang(array(
            'string' => 'The invoice keeps what it asks for, and the balance in {var:1} does not change; the exchange difference is worked out again.',
            'vars' => strtoupper(trim($currency)),
        )));
}

/**
 * A receipt or a payment by its number. Plain text.
 *
 * @param array $row cash_id, source_type
 * @return string
 */
function erp_over_allocated_receipt_name($row)
{
    return lang(array(
        'string' => ((string) $row['source_type'] === 'payment') ? 'Payment #{var:1}' : 'Receipt #{var:1}',
        'vars' => (int) $row['cash_id'],
    ));
}

/**
 * The result line of a press. Plain text.
 *
 * @param array $freed    erp_over_allocated_free()
 * @param string $currency
 * @return string
 */
function erp_over_allocated_done(array $freed, $currency)
{
    return lang(array(
        'string' => '{var:1} has been freed and is unallocated on {var:2}.',
        'vars' => array(erp_money_out_currency($freed['freed'], $currency), implode(', ', array_map('erp_over_allocated_receipt_name', $freed['rows']))),
    ));
}

/**
 * The note on an invoice or on a receipt: how much is more than the invoice
 * asks for, where it stands and the button that frees it.
 *
 * @param array  $over    erp_over_allocated() or erp_over_allocated_of()
 * @param array  $invoice id, full_number, currency, exchange_rate
 * @param string $names   the invoice's or the receipts' links, as HTML
 * @param string $form    the opening of the form with its fields, as HTML;
 *                        '' for a viewer who may not allocate
 * @return string HTML, '' when nothing waits
 */
function erp_over_allocated_html(array $over, $invoice, $names, $form)
{
    if ($over['over'] <= 0) {
        return '';
    }

    $currency = (string) $invoice['currency'];
    $locked_id = 'erp_over_allocated_locked_' . (int) $invoice['id'];
    $locked = ($over['locked'] !== '') ? '
                            <div class="small mt-3" id="' . $locked_id . '">' . h($over['locked']) . '</div>' : '';

    return '
                    <div class="alert theme-primary d-flex align-items-start gap-3 mt-5 mb-0" data-erp-over-allocated="' . (int) $invoice['id'] . '">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        <div class="flex-grow-1">
                            <div>' . h(lang(array('string' => '{var:1} more than the invoice asks for', 'vars' => erp_money_out_currency($over['over'], $currency)))) . '</div>
                            ' . $names . '
                            <div class="small mt-3">' . h(lang('After a return the invoice asks for less. Freed, this money can be allocated to an open invoice.')) . '</div>'
        . $locked
        . (($form !== '') ? '
                            ' . $form . '
                                <input type="hidden" name="over_allocated" value="' . (int) $over['free'] . '" />
                                <button type="submit" class="pg-button pg-button-quiet pg-button-sm"' . (($over['free'] > 0)
                ? ' data-confirm-content="' . h(erp_over_allocated_question($over, $invoice)) . '"'
                : ' disabled aria-describedby="' . $locked_id . '"') . '><i class="bi bi-unlock" aria-hidden="true"></i>'
            . h(lang(array('string' => 'Free {var:1} from this invoice', 'vars' => erp_money_out_currency(($over['free'] > 0) ? $over['free'] : $over['over'], $currency)))) . '</button>
                            </form>' : '') . '
                        </div>
                    </div>';
}

/**
 * The invoices some of an account's money still stands on, one line each,
 * as HTML; '' without one.
 *
 * @param array  $invoices erp_over_allocated_invoices()
 * @param string $currency
 * @return string
 */
function erp_over_allocated_lines(array $invoices, $currency)
{
    $lines = '';

    foreach ($invoices as $invoice) {
        $lines .= '<li>' . lang(array(
            'string' => '{var:1} is on invoice {var:2}, more than it asks for; free it there.',
            'vars' => array(
                '<b class="text-nowrap">' . h(erp_money_out_currency($invoice['over'], $currency)) . '</b>',
                '<a href="edit_erp_invoice.php?id=' . (int) $invoice['id'] . '" class="pg-link-body-emphasis">' . h($invoice['full_number']) . '</a>',
            ),
        )) . '</li>';
    }

    return ($lines !== '') ? '<ul class="list-unstyled small mt-3 mb-0">' . $lines . '</ul>' : '';
}

/**
 * What an account holds that no invoice has taken, for its Balance card, as
 * HTML; '' when it holds nothing.
 *
 * @param array $held erp_over_allocated_account()
 * @return string
 */
function erp_over_allocated_account_html(array $held)
{
    $output = '';

    foreach ($held as $row) {
        $output .= '<div class="small">' . h(lang(array(
            'string' => $row['is_sales'] ? 'The account holds {var:1} that is not tied to an invoice yet.' : 'You have {var:1} with this account that is not tied to an invoice yet.',
            'vars' => erp_money_out_currency((int) $row['total'], (string) $row['currency']),
        ))) . '</div>' . erp_over_allocated_lines($row['invoices'], (string) $row['currency']);
    }

    return $output;
}
