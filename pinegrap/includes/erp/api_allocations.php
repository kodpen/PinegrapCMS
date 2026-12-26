<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - matching money that is already recorded with invoices, through the
 * external API.
 *
 * The three moves of the receipt's screen (erp_receipt.php): its open money is
 * put on open invoices, an allocation is taken off, and what a return left on
 * an invoice is freed. No till and no account balance moves; the writes are
 * the screen's own (erp_settlement_allocate(), erp_settlement_remove(),
 * erp_over_allocated_free()). Every path passes the cash gate: the
 * erp_cash:write scope on the key and the cash right of its owner.
 *
 * Every check is made before the first write, which is where X-Dry-Run stops
 * (includes/api/dry_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most invoices one request puts a receipt on.
if (!defined('ERP_API_ALLOCATIONS_MAX')) {
    define('ERP_API_ALLOCATIONS_MAX', 100);
}

/**
 * The owner of the application, or a 403 when they do not hold the cash right.
 *
 * @return array  id, username, cash
 */
function erp_api_allocations_owner()
{
    $owner = erp_api_owner();

    if (!$owner['cash']) {
        api_fail(403, 'forbidden', lang('The application owner does not hold the ERP cash right.'));
    }

    return $owner;
}

/**
 * Refuses the caller api_orders_payment_cards_gate() refuses when the call
 * would leave an invoice paid whose order still has gift cards to make, by
 * the rule erp_invoice_refresh_paid() applies after the write.
 *
 * @param int    $invoice_id
 * @param int    $paid      money the call puts on it, minor units
 * @param int    $returned  what a return raised by the call takes off it
 * @param string $field     the parameter named in the refusal
 * @return void
 */
function erp_api_invoice_cards_gate($invoice_id, $paid, $returned, $field)
{
    if (!pg_order_gift_cards_caller_closed()) {
        return;
    }

    $invoice = db_item("SELECT order_id, grand_total, paid_total FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

    if (!is_array($invoice) || ((int) $invoice['order_id'] <= 0)) {
        return;
    }

    $due = (int) $invoice['grand_total'] - erp_invoice_returned_total((int) $invoice_id) - (int) $returned;

    if (erp_invoice_paid_status((int) $invoice['paid_total'] + (int) $paid, $due, (int) $invoice['grand_total']) === 'paid') {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/order_payment_refund.php');
        api_orders_payment_cards_gate((int) $invoice['order_id'], $field);
    }
}

/**
 * The lines of an allocate request, read strictly: a figure that is not a
 * whole number is refused, never rounded. Pure.
 *
 * @param mixed $items  As sent: a list of {invoice_id, amount}
 * @return array  lines: [{invoice_id, amount, field}], error, field
 */
function erp_api_allocations_lines($items)
{
    $refuse = function ($message, $field) {
        return array('lines' => array(), 'error' => $message, 'field' => $field);
    };

    $lines = array();
    $seen = array();

    foreach (array_values((array) $items) as $index => $item) {
        $field = 'allocations[' . $index . ']';

        if (!is_array($item) || (!empty($item) && (array_keys($item) === range(0, count($item) - 1)))) {
            return $refuse(lang('Each item must be an object.'), $field);
        }

        foreach (array_keys($item) as $key) {
            if (!in_array((string) $key, array('invoice_id', 'amount'), true)) {
                $key = mb_substr((string) $key, 0, 60);

                return $refuse(lang(array('string' => 'An item does not take a field called {var:1}.', 'vars' => $key)), $field . '.' . $key);
            }
        }

        foreach (array('invoice_id', 'amount') as $name) {
            $raw = $item[$name] ?? null;

            if ((!is_int($raw) && !is_string($raw)) || !preg_match('/^\d{1,10}$/D', (string) $raw) || ((int) $raw < 1) || ((int) $raw > 4294967295)) {
                return $refuse(lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => array($field . '.' . $name, 1, 4294967295))), $field . '.' . $name);
            }
        }

        if (isset($seen[(int) $item['invoice_id']])) {
            return $refuse(lang('The same invoice is named twice.'), $field . '.invoice_id');
        }

        $seen[(int) $item['invoice_id']] = true;
        $lines[] = array('invoice_id' => (int) $item['invoice_id'], 'amount' => (int) $item['amount'], 'field' => $field);
    }

    if (empty($lines)) {
        return $refuse(lang(array('string' => '{var:1} is required.', 'vars' => 'allocations')), 'allocations');
    }

    return array('lines' => $lines, 'error' => '', 'field' => '');
}

/**
 * Whether every line can be put on its invoice, asked with the screen's own
 * checks. The lines are measured one after the other against what the ones
 * before them leave on the receipt, so a list that asks for more than the
 * receipt holds is refused at the line that passes it. Writes nothing; asked
 * before a rehearsal stops and again under the locks.
 *
 * @param array $row    erp_api_receipt_row()
 * @param array $lines  erp_api_allocations_lines()
 * @return array  lines with `total`, what the receipt will hold on the
 *                invoice; error, field
 */
function erp_api_allocations_check($row, $lines)
{
    $refuse = function ($message, $field) {
        return array('lines' => array(), 'error' => $message, 'field' => $field);
    };

    $ledger = db_item("SELECT t.id, t.account_id, t.doc_type, t.currency, t.exchange_rate,
            (SELECT r.id FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = t.doc_id LIMIT 1) AS reversal_id
        FROM erp_account_transactions t
        WHERE t.id = '" . (int) $row['ledger_id'] . "' LIMIT 1");

    if (!is_array($ledger)) {
        return $refuse(lang('The receipt could not be found.'), 'id');
    }

    $is_payment = ((string) $ledger['doc_type'] === 'payment');

    if ((int) $ledger['reversal_id'] > 0) {
        return $refuse($is_payment ? lang('That payment has been cancelled.') : lang('That receipt has been cancelled.'), 'id');
    }

    if (($refusal = erp_cheque_allocation_refusal(erp_cheque_for_cash((int) $row['id']))) !== '') {
        return $refuse($refusal, 'id');
    }

    // A deposit goes on an invoice only by the step a person makes in the panel.
    if (($refusal = erp_held_deposit_allocation_refusal(array('held_deposit' => $row['held_deposit'] ?? 0))) !== '') {
        return $refuse($refusal, 'id');
    }

    $currency = erp_fx_money_currency($ledger);
    $left = erp_txn_unallocated((int) $ledger['id']);

    foreach ($lines as $key => $line) {
        $invoice = db_item("SELECT " . erp_over_allocated_columns() . " FROM erp_invoices i WHERE i.id = '" . (int) $line['invoice_id'] . "' LIMIT 1");

        if (!is_array($invoice)) {
            return $refuse(lang('That invoice could not be found.'), $line['field'] . '.invoice_id');
        }

        if (($refusal = erp_receipt_invoice_refusal($invoice, (int) $ledger['account_id'], $currency, !$is_payment)) !== '') {
            return $refuse($refusal, $line['field'] . '.invoice_id');
        }

        // The amount comes on top of what the receipt already holds there; the
        // pair is one row, so the total is what gets written.
        $lines[$key]['total'] = $line['amount'] + (int) db_value("SELECT COALESCE(SUM(amount), 0) FROM erp_settlements
            WHERE account_txn_id = '" . (int) $ledger['id'] . "' AND invoice_id = '" . (int) $line['invoice_id'] . "'");

        if (($refusal = erp_settlement_amount_refusal($invoice, (int) $ledger['id'], $lines[$key]['total'], $is_payment)) !== '') {
            return $refuse($refusal, $line['field'] . '.amount');
        }

        $left -= $line['amount'];

        if ($left < 0) {
            return $refuse($is_payment ? lang('That amount is more than is unallocated on this payment.') : lang('That amount is more than is unallocated on this receipt.'), $line['field'] . '.amount');
        }
    }

    return array('lines' => $lines, 'error' => '', 'field' => '');
}

/**
 * Puts the receipt's money on every invoice of the list, or on none. The
 * locks of the whole list are taken at once in the order of erp_lock_rows()'s
 * callers: line by line, the second invoice would be locked after the account.
 * Every line is asked again under them before the first is written.
 *
 * @param array $row    erp_api_receipt_row()
 * @param array $lines  erp_api_allocations_lines()
 * @param int   $created_by
 * @return array  error, field ('' and '' once written)
 */
function erp_api_allocations_write($row, $lines, $created_by)
{
    $refuse = function ($message, $field) {
        return array('error' => ($message !== '') ? $message : lang('The allocation could not be saved.'), 'field' => $field);
    };

    if (!erp_tx_begin()) {
        return $refuse(erp_tx_error(), 'id');
    }

    if (!erp_lock_rows('erp_cash_accounts', array($row['cash_account_id']))
        || !erp_lock_rows('erp_cash_transactions', array($row['id']))
        || !erp_lock_rows('erp_invoices', array_column($lines, 'invoice_id'))
        || !erp_lock_rows('erp_accounts', array($row['account_id']))
        || !erp_lock_rows('erp_account_transactions', array($row['ledger_id']))) {
        $error = erp_db_error();
        erp_tx_rollback();

        return $refuse($error, 'id');
    }

    $checked = erp_api_allocations_check($row, $lines);

    if ($checked['error'] !== '') {
        erp_tx_rollback();

        return $refuse($checked['error'], $checked['field']);
    }

    foreach ($checked['lines'] as $line) {
        $result = erp_settlement_allocate(array(
            'invoice_id' => $line['invoice_id'],
            'account_txn_id' => (int) $row['ledger_id'],
            'amount' => $line['total'],
            'created_by' => (int) $created_by,
        ));

        if (empty($result['success'])) {
            // It takes the whole transaction back when it fails on the way; a
            // refusal before its first lock leaves the lines written so far.
            erp_tx_rollback();

            return $refuse((string) $result['error'], $line['field'] . '.amount');
        }
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();

        return $refuse($error, 'id');
    }

    return array('error' => '', 'field' => '');
}

/**
 * What stays open after one of the three moves: the receipts and the invoices
 * it touched, and the orders that wait for their payment again.
 *
 * @param array $cash_ids
 * @param array $invoice_ids
 * @param array $orders  erp_orders_put_back()
 * @return array
 */
function erp_api_allocations_answer(array $cash_ids, array $invoice_ids, array $orders = array())
{
    $receipts = array();
    $rows = array();

    foreach (array_unique(array_map('intval', $cash_ids)) as $cash_id) {
        $rows[] = erp_api_receipt_row($cash_id);
    }

    $settlements = erp_api_receipt_settlements(array_column($rows, 'ledger_id'));

    foreach ($rows as $row) {
        $receipts[] = erp_api_receipt_present($row, $settlements[(int) $row['ledger_id']] ?? array());
    }

    $invoices = array();

    foreach ((array) db_items("SELECT " . erp_over_allocated_columns() . " FROM erp_invoices i
        WHERE i.id IN (" . implode(',', array_map('intval', $invoice_ids)) . ")
        ORDER BY i.id ASC") as $invoice) {
        $invoices[] = array(
            'id' => (int) $invoice['id'],
            'number' => (string) $invoice['full_number'],
            'status' => (string) $invoice['status'],
            'currency' => strtoupper(trim((string) $invoice['currency'])),
            'open' => api_money(erp_invoice_open_amount($invoice)),
            'over_allocated' => api_money(erp_over_allocated($invoice)['over']),
        );
    }

    $waiting = array();

    foreach ($orders as $order) {
        $waiting[] = array('id' => (int) $order['id'], 'order_number' => (string) $order['order_number']);
    }

    return array('receipts' => $receipts, 'invoices' => $invoices, 'orders_waiting' => $waiting);
}

// What erp_api_allocations_answer() returns, declared for the OpenAPI document.
function erp_api_allocation_schema()
{
    return array(
        'receipts' => 'ErpReceipt[]',
        'invoices' => array(array(
            'id' => 'integer',
            'number' => 'string',
            'status' => 'string',
            'currency' => 'string',
            'open' => 'integer',
            'over_allocated' => 'integer',
        )),
        'orders_waiting' => array(array(
            'id' => 'integer',
            'order_number' => 'string',
        )),
    );
}

// POST /erp/receipts/{id}/allocate - the receipt's open money put on a list of
// invoices, all of them or none.
function erp_api_receipts_allocate($params)
{
    $owner = erp_api_allocations_owner();
    $row = erp_api_receipt_row((int) $params['id']);
    $read = erp_api_allocations_lines($params['allocations'] ?? array());

    if ($read['error'] !== '') {
        api_fail_validation($read['error'], $read['field']);
    }

    $checked = erp_api_allocations_check($row, $read['lines']);

    if ($checked['error'] !== '') {
        api_fail_validation($checked['error'], $checked['field']);
    }

    foreach ($read['lines'] as $line) {
        erp_api_invoice_cards_gate($line['invoice_id'], $line['amount'], 0, $line['field'] . '.invoice_id');
    }

    $amount = array_sum(array_column($read['lines'], 'amount'));

    api_dry_run_stop('allocated', 'erp_receipt', array(
        'id' => (int) $row['id'],
        'currency' => (string) $row['currency'],
        'amount' => api_money($amount),
        'unallocated' => api_money(erp_txn_unallocated((int) $row['ledger_id']) - $amount),
        'invoice_ids' => array_column($read['lines'], 'invoice_id'),
    ));

    $written = erp_api_allocations_write($row, $read['lines'], $owner['id']);

    if ($written['error'] !== '') {
        api_fail_validation($written['error'], $written['field']);
    }

    erp_api_log(lang(array(
        'string' => ((string) $row['doc_type'] === 'payment')
            ? 'erp payment (#{var:1}) was allocated to {var:2} invoice(s)'
            : 'erp receipt (#{var:1}) was allocated to {var:2} invoice(s)',
        'vars' => array((int) $row['id'], count($read['lines'])),
    )));

    api_ok(erp_api_allocations_answer(array($row['id']), array_column($read['lines'], 'invoice_id')));
}

// POST /erp/receipts/{id}/unallocate - the receipt's allocation taken off one
// invoice. A receipt has one allocation an invoice, so the invoice names it.
function erp_api_receipts_unallocate($params)
{
    $owner = erp_api_allocations_owner();
    $row = erp_api_receipt_row((int) $params['id']);
    $ledger_id = (int) $row['ledger_id'];
    $invoice_id = (int) $params['invoice_id'];

    $settlement = ($ledger_id > 0) ? db_item("SELECT s.id, s.amount, s.doc_date, i.status
        FROM erp_settlements s
        LEFT JOIN erp_invoices i ON i.id = s.invoice_id
        WHERE s.account_txn_id = '" . $ledger_id . "' AND s.invoice_id = '" . $invoice_id . "' LIMIT 1") : null;

    if (!is_array($settlement)) {
        api_fail_validation(lang('The allocation could not be found.'), 'invoice_id');
    }

    if ((string) $settlement['status'] === 'cancelled') {
        api_fail_validation(lang('That invoice has been cancelled.'), 'invoice_id');
    }

    if (($refusal = erp_lock_refusal((string) $settlement['doc_date'])) !== '') {
        api_fail(422, 'period_locked', $refusal, 'id');
    }

    // Read while the allocation still stands.
    $orders = array_intersect_key(erp_txn_orders_to_wait($ledger_id), array((int) $settlement['id'] => true));

    api_dry_run_stop('unallocated', 'erp_receipt', array(
        'id' => (int) $row['id'],
        'invoice_id' => $invoice_id,
        'currency' => (string) $row['currency'],
        'amount' => api_money($settlement['amount']),
        'order_ids_to_wait' => array_values(array_column($orders, 'id')),
    ));

    $removed = erp_settlement_remove((int) $settlement['id'], $owner['id'], array('account_txn_id' => $ledger_id, 'invoice_id' => $invoice_id));

    if (empty($removed['success'])) {
        api_fail_validation((string) $removed['error'], 'invoice_id');
    }

    erp_api_log(lang(array(
        'string' => ((string) $row['doc_type'] === 'payment')
            ? 'erp allocation was removed from payment (#{var:1})'
            : 'erp allocation was removed from receipt (#{var:1})',
        'vars' => (int) $row['id'],
    )));

    api_ok(erp_api_allocations_answer(array($row['id']), array($invoice_id), erp_orders_put_back($orders)));
}

// POST /erp/invoices/{id}/free-over-allocated - what a return left on the
// invoice, back on the receipts it came from. The amount the caller read comes
// with the request, as the question on the screen carries it.
function erp_api_invoices_free_over_allocated($params)
{
    $owner = erp_api_allocations_owner();
    $invoice = erp_api_invoice_row((int) $params['id']);
    $txn_id = 0;

    if ((int) ($params['receipt_id'] ?? 0) > 0) {
        $txn_id = (int) db_value("SELECT id FROM erp_account_transactions
            WHERE doc_type IN ('collection', 'payment') AND doc_id = '" . (int) $params['receipt_id'] . "' LIMIT 1");

        if ($txn_id <= 0) {
            api_fail_validation(lang('The receipt could not be found.'), 'receipt_id');
        }
    }

    $over = erp_over_allocated($invoice);

    if ($txn_id > 0) {
        $over = erp_over_allocated_of($over, $txn_id);
    }

    if ($over['over'] <= 0) {
        api_fail_validation(lang('No money is left to free on this invoice.'), ($txn_id > 0) ? 'receipt_id' : 'id');
    }

    if ($over['free'] <= 0) {
        api_fail(422, 'period_locked', $over['locked'], 'id');
    }

    // A part in the closed period stays, so what can be freed may be less than
    // the over_allocated the caller read; the refusal names the figure.
    if ($over['free'] !== (int) $params['amount']) {
        api_fail_validation(lang(array(
            'string' => 'What can be freed on this invoice is {var:1}.',
            'vars' => erp_money_out_currency($over['free'], (string) $invoice['currency']),
        )), 'amount');
    }

    $rows = array_filter($over['rows'], function ($row) {
        return ($row['locked'] === '');
    });

    api_dry_run_stop('freed', 'erp_invoice', array(
        'id' => (int) $invoice['id'],
        'currency' => (string) $invoice['currency'],
        'amount' => api_money($over['free']),
        'receipt_ids' => array_values(array_map('intval', array_column($rows, 'cash_id'))),
    ));

    // It logs itself, with the application's name in the audit trail.
    $freed = erp_over_allocated_free((int) $invoice['id'], $over['free'], $owner['id'], $txn_id);

    if (empty($freed['success'])) {
        api_fail_validation((string) $freed['error'], 'amount');
    }

    api_ok(erp_api_allocations_answer(array_column($freed['rows'], 'cash_id'), array((int) $invoice['id'])));
}
