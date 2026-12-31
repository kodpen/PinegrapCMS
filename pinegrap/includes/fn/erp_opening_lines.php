<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An opening balance in lines: one entry of the account's ledger for each
 * document that was open on the day the books start, with the old document's
 * number, its date and its due date. The balance is the sum of the lines. A
 * line is aged by its due date and takes money as an invoice does; it is no
 * document of this program and has no number of its series.
 *
 * An opening in one amount has no due date and stays as it is: it is on
 * erp_opening_change.php.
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

/** The characters an old document's number may have. */
const ERP_OPENING_NUMBER_LENGTH = 32;

/** The lines one account can be opened with at a time. */
const ERP_OPENING_LINES_MAX = 200;

/**
 * The lines as they were typed. A row with nothing in it is no line. Pure.
 *
 * @param array  $typed     rows of number, date, due_date (Y-m-d, '' for an
 *                          empty box, null for one that is no date), side
 *                          (debit or credit) and amount as typed
 * @param string $day       Y-m-d, the day the books start
 * @param string $currency  The account's
 * @return array  ['lines' => number, date, due_date, direction, amount (minor
 *                units); 'errors' => row key => [field, message]]
 */
function erp_opening_lines_read(array $typed, $day, $currency)
{
    $lines = array();
    $errors = array();

    foreach ($typed as $key => $row) {
        $text = function ($field) use ($row) {
            return (is_array($row) && is_scalar($row[$field] ?? null)) ? trim((string) $row[$field]) : '';
        };

        // A box that holds something unreadable is not an empty one.
        if (!is_array($row) || (($text('number') . $text('amount') . $text('date') . $text('due_date') === '')
            && ((array_key_exists('date', $row) ? $row['date'] : '') !== null)
            && ((array_key_exists('due_date', $row) ? $row['due_date'] : '') !== null))) {
            continue;
        }

        $date = $text('date');
        $due = ($text('due_date') === '') ? $date : $text('due_date');

        if ($text('number') === '') {
            $errors[$key] = array('number', lang('Enter the number of the old document.'));
        } elseif (mb_strlen($text('number')) > ERP_OPENING_NUMBER_LENGTH) {
            $errors[$key] = array('number', lang(array('string' => 'The number of an old document has at most {var:1} characters.', 'vars' => ERP_OPENING_NUMBER_LENGTH)));
        } elseif (array_key_exists('date', $row) && ($row['date'] === null)) {
            $errors[$key] = array('date', lang('Please enter a valid date.'));
        } elseif ($date === '') {
            $errors[$key] = array('date', lang('Enter the date of the old document.'));
        } elseif ($date > $day) {
            $errors[$key] = array('date', lang('An old document is not dated after the opening balance.'));
        } elseif (array_key_exists('due_date', $row) && ($row['due_date'] === null)) {
            $errors[$key] = array('due_date', lang('Please enter a valid date.'));
        } elseif ($due < $date) {
            $errors[$key] = array('due_date', lang('The due date is not before the date of the document.'));
        } elseif (!erp_amount_text_valid($text('amount')) || (erp_kurus($text('amount'), $currency) <= 0)) {
            $errors[$key] = array('amount', lang('Enter an amount greater than zero.'));
        } elseif (($refusal = pg_money_fraction_refusal(lang('Amount'), erp_kurus($text('amount'), $currency), $currency, null, $text('amount'))) !== '') {
            $errors[$key] = array('amount', $refusal);
        } else {
            $lines[$key] = array(
                'number' => $text('number'),
                'date' => $date,
                'due_date' => $due,
                'direction' => ($text('side') === 'credit') ? 'credit' : 'debit',
                'amount' => erp_kurus($text('amount'), $currency),
            );
        }
    }

    return array('lines' => $lines, 'errors' => $errors);
}

/**
 * The balance lines come to: what the account owes the shop above zero, what
 * the shop owes it below. Pure.
 *
 * @param array $lines  direction and amount
 * @return int
 */
function erp_opening_lines_sum(array $lines)
{
    $sum = 0;

    foreach ($lines as $line) {
        $sum += ((string) $line['direction'] === 'credit') ? -(int) $line['amount'] : (int) $line['amount'];
    }

    return $sum;
}

/**
 * Lines of the ledger as the aging report reads an open invoice, those with
 * something open on them. A line has no invoice id; opening_txn_id says which
 * it is. Pure.
 *
 * @param array  $rows   ledger rows with opening_number, opening_date,
 *                       opening_due_date, title, paid and paid_base
 * @param string $as_of  Y-m-d
 * @param int    $step   erp_home_unit()
 * @return array  rows as erp_aging_invoices() gives them
 */
function erp_opening_lines_aged(array $rows, $as_of, $step)
{
    $aged = array();

    foreach ($rows as $row) {
        $open = (int) $row['amount'] - (int) $row['paid'];

        if ($open <= 0) {
            continue;
        }

        $days = erp_aging_days((string) $row['opening_due_date'], $as_of);

        $aged[] = array(
            'id' => 0,
            'opening_txn_id' => (int) $row['id'],
            'direction' => ((string) $row['direction'] === 'credit') ? 'purchase' : 'sales',
            'full_number' => (string) $row['opening_number'],
            'account_id' => (int) $row['account_id'],
            'title' => (string) $row['title'],
            'order_id' => 0,
            'issue_date' => (string) $row['opening_date'],
            'booked_on' => (string) ($row['doc_date'] ?? ''),
            'due_date' => (string) $row['opening_due_date'],
            'effective_due' => (string) $row['opening_due_date'],
            'currency' => (string) $row['currency'],
            'exchange_rate' => (string) $row['exchange_rate'],
            'grand_total' => (int) $row['amount'],
            'grand_total_base' => (int) $row['amount_base'],
            'on_road' => 0,
            'open' => $open,
            'open_base' => erp_aging_open_base($open, (int) $row['amount'], (int) $row['amount_base'], $step),
            'open_ledger' => (int) $row['amount_base'] - (int) $row['paid_base'],
            'days' => $days,
            'bucket' => erp_aging_bucket($days),
        );
    }

    return $aged;
}

/**
 * Whether an opening balance can be kept in lines.
 *
 * @return bool false until the software update has run
 */
function erp_opening_lines_ready()
{
    return pg_schema_has('erp_account_transactions', 'opening_due_date') && pg_schema_has('erp_settlements', 'opening_txn_id');
}

/**
 * The condition that keeps the opening entries that are lines, or those in one
 * amount: a line has a due date, always.
 *
 * @param string    $alias    of erp_account_transactions in the query
 * @param bool      $lines    true for the lines, false for the others
 * @param bool|null $ready    erp_opening_lines_ready(), null asks it
 * @return string  starts with AND
 */
function erp_opening_lines_sql($alias, $lines, $ready = null)
{
    if (!(($ready === null) ? erp_opening_lines_ready() : $ready)) {
        return $lines ? ' AND 1 = 0' : '';
    }

    return ' AND ' . $alias . '.opening_due_date ' . ($lines ? '>' : '=') . " '0000-00-00'";
}

/**
 * The lines of opening balances, the one due first before the next, with what
 * has been put on each.
 *
 * @param string $where  over t, starts with AND
 * @param string $as_of  Y-m-d, only what stood on that day; '' for now
 * @return array  ledger rows with title, paid and paid_base
 */
function erp_opening_lines_rows($where, $as_of = '')
{
    if (!erp_opening_lines_ready()) {
        return array();
    }

    return (array) db_items("SELECT t.id, t.account_id, t.doc_date, t.direction, t.amount, t.currency, t.exchange_rate, t.exchange_rate_date,
            t.exchange_rate_source, t.amount_base, t.opening_number, t.opening_date, t.opening_due_date, a.title,
            " . pg_erp_settled_sql('e.opening_txn_id = t.id', $as_of) . " AS paid,
            " . pg_erp_settled_sql('e.opening_txn_id = t.id', $as_of, 'amount_base') . " AS paid_base
        FROM erp_account_transactions t
        INNER JOIN erp_accounts a ON a.id = t.account_id
        WHERE t.doc_type = '' AND t.doc_id = 0 AND t.kind = 'opening'" . erp_opening_lines_sql('t', true, true) . (($as_of !== '') ? " AND t.doc_date <= '" . escape($as_of) . "'" : '') . $where . "
        ORDER BY t.opening_due_date ASC, t.id ASC");
}

/**
 * Open documents with the open lines of opening balances among them, for a
 * reader that measures an account's money against what is open on it. Rows that
 * have them already come back as they are.
 *
 * @param array      $open_rows    erp_aging_invoices(), both directions
 * @param string     $as_of        Y-m-d
 * @param int[]|null $account_ids  null for every account
 * @return array
 */
function erp_opening_lines_joined(array $open_rows, $as_of, $account_ids = null)
{
    if (($account_ids === array()) || array_filter(array_column($open_rows, 'opening_txn_id'))) {
        return $open_rows;
    }

    $as_of = erp_aging_as_of($as_of);
    $rows = erp_opening_lines_rows(($account_ids === null) ? '' : ' AND t.account_id IN (' . implode(',', array_map('intval', $account_ids)) . ')', $as_of);

    if (!$rows) {
        return $open_rows;
    }

    $all = array_merge($open_rows, erp_opening_lines_aged($rows, $as_of, erp_home_unit()));

    // The one due first first, as the invoices came.
    usort($all, function ($a, $b) {
        return strcmp((string) $a['effective_due'], (string) $b['effective_due']) ?: ((int) $a['id'] - (int) $b['id']);
    });

    return $all;
}

/**
 * What is open on an account's lines of one side, beside its open invoices, as
 * erp_open_invoices() gives those. The id is the line's below zero, so the two
 * stand in one list.
 *
 * @param int    $account_id
 * @param string $direction  'sales' or 'purchase'
 * @return array
 */
function erp_opening_lines_open($account_id, $direction)
{
    $rows = erp_opening_lines_rows(" AND t.account_id = '" . (int) $account_id . "' AND t.direction = '" . (($direction === 'purchase') ? 'credit' : 'debit') . "'");
    $open = array();

    foreach (erp_opening_lines_aged($rows, date('Y-m-d'), erp_home_unit()) as $row) {
        $open[] = array('id' => -$row['opening_txn_id'], 'open_amount' => $row['open']) + $row;
    }

    return $open;
}

/**
 * Where a figure of open sales leads: the invoice list, or the aging report
 * while a line is among what the figure counts, as that list shows none. Pure.
 *
 * @param array  $rows   erp_opening_lines_joined()
 * @param string $which  a key of erp_aging_buckets(), or 'due_soon' for what
 *                       erp_aging_summary() counts as due within 7 days
 * @param string $list   the invoice list's address
 * @return string  relative to the software's folder, not escaped
 */
function erp_opening_lines_list_url(array $rows, $which, $list)
{
    foreach ($rows as $row) {
        $days = (int) $row['days'];

        if (((int) ($row['opening_txn_id'] ?? 0) > 0) && ((string) $row['direction'] === 'sales')
            && (($which === 'due_soon') ? (($days <= 0) && (-$days <= 7)) : ((string) $row['bucket'] === (string) $which))) {
            return 'erp_aging.php?direction=sales';
        }
    }

    return $list;
}

/**
 * The old document's number on a line of the account.
 *
 * @param int $line_id
 * @param int $account_id
 * @return string  '' for no such line
 */
function erp_opening_line_number($line_id, $account_id)
{
    return (string) (erp_opening_lines_rows(" AND t.id = '" . (int) $line_id . "' AND t.account_id = '" . (int) $account_id . "'")[0]['opening_number'] ?? '');
}

/**
 * The account's sales lines due before a day as the late payment fee reads its
 * invoices (erp_late_fee_invoices()), with what was put on each and on which
 * day. A line is owed from the day the books start. The id is the line's below
 * zero.
 *
 * @param int    $account_id
 * @param string $as_of  Y-m-d
 * @return array  the one due first first
 */
function erp_opening_lines_owed($account_id, $as_of)
{
    $owed = array();

    foreach (erp_opening_lines_rows(" AND t.account_id = '" . (int) $account_id . "' AND t.direction = 'debit' AND t.opening_due_date < '" . escape($as_of) . "'", $as_of) as $line) {
        $owed[(int) $line['id']] = array(
            'id' => -(int) $line['id'],
            'full_number' => (string) $line['opening_number'],
            'currency' => (string) $line['currency'],
            'exchange_rate' => (string) $line['exchange_rate'],
            'grand_total' => (int) $line['amount'],
            'grand_total_base' => (int) $line['amount_base'],
            'effective_due' => (string) $line['opening_due_date'],
            'reductions' => array(
                array('date' => '1000-01-01', 'amount' => (int) $line['amount']),
                array('date' => (string) $line['doc_date'], 'amount' => -(int) $line['amount']),
            ),
        );
    }

    if (!$owed) {
        return array();
    }

    foreach ((array) db_items("SELECT s.opening_txn_id, s.doc_date, s.amount FROM "
        . pg_erp_settlement_days_sql('e.opening_txn_id IN (' . implode(',', array_keys($owed)) . ')') . " s") as $row) {
        $owed[(int) $row['opening_txn_id']]['reductions'][] = array('date' => (string) $row['doc_date'], 'amount' => (int) $row['amount']);
    }

    return array_values($owed);
}

/**
 * Allocations of a movement with the figures of the opening line under those
 * that are on one (erp_txn_settlements()).
 *
 * @param array $settlements
 * @return array
 */
function erp_opening_lines_named(array $settlements)
{
    $ids = array_filter(array_map('intval', array_column($settlements, 'opening_txn_id')));
    $lines = array_column($ids ? erp_opening_lines_rows(' AND t.id IN (' . implode(',', $ids) . ')') : array(), null, 'id');

    foreach ($settlements as $key => $settlement) {
        $line = $lines[(int) $settlement['opening_txn_id']] ?? null;

        if ($line) {
            $settlements[$key] = array(
                'full_number' => (string) $line['opening_number'],
                'invoice_status' => erp_invoice_paid_status((int) $line['paid'], (int) $line['amount']),
                'invoice_currency' => (string) $line['currency'],
                'grand_total' => (int) $line['amount'],
                'paid_total' => (int) $line['paid'],
                'invoice_doc_type' => 'opening',
                'issue_date' => (string) $line['opening_date'],
                'open_amount' => (int) $line['amount'] - (int) $line['paid'],
            ) + $settlement;
        }
    }

    return $settlements;
}

/**
 * Open an account's balance in lines, or add lines to one opened so.
 *
 * @param int    $account_id
 * @param array  $lines    erp_opening_lines_read()['lines'], at least one
 * @param string $day      Y-m-d, the day the books start; refused where the
 *                         lines the account has stand on another
 * @param array  $rate     exchange_rate, exchange_rate_date, exchange_rate_source
 * @param int    $user_id
 * @return string  Plain text, '' when done
 */
function erp_opening_lines_post($account_id, array $lines, $day, array $rate, $user_id)
{
    $account_id = (int) $account_id;
    $fail = function ($error) {
        erp_tx_rollback();

        return ((string) $error !== '') ? (string) $error : lang('The opening balance could not be saved.');
    };

    if (!erp_opening_lines_ready() || !$lines) {
        return lang('The opening balance could not be saved.');
    }

    if (!erp_tx_begin()) {
        return erp_tx_error();
    }

    // The account first, so two saves at one moment cannot both open it.
    if (!erp_lock_rows('erp_accounts', array($account_id))) {
        return $fail(erp_db_error());
    }

    $account = db_item("SELECT id, currency FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");

    if (!is_array($account)) {
        return $fail(lang('Choose an account.'));
    }

    foreach ((array) db_items("SELECT doc_date, opening_due_date FROM erp_account_transactions
        WHERE account_id = '" . $account_id . "' AND kind = 'opening'") as $entry) {
        if ((string) $entry['opening_due_date'] <= '0000-00-00') {
            return $fail(lang('This account already has an opening balance.'));
        }

        // The dates and the rate were read for the day the form had.
        if ((string) $entry['doc_date'] !== (string) $day) {
            return $fail(lang('The opening day of this account was changed meanwhile. Look at it and save again.'));
        }
    }

    $currency = ((string) $account['currency'] !== '') ? strtoupper((string) $account['currency']) : erp_base_currency();

    foreach ($lines as $line) {
        $posted = erp_account_post($rate + array(
            'account_id' => $account_id,
            'doc_date' => $day,
            'kind' => 'opening',
            'direction' => (string) $line['direction'],
            'amount' => (int) $line['amount'],
            'currency' => $currency,
            'description' => erp_opening_line_description($line['number'], $line['due_date']),
            'created_by' => (int) $user_id,
        ));

        if (($posted === false) || (erp_query("UPDATE erp_account_transactions SET
                opening_number = '" . escape((string) $line['number']) . "',
                opening_date = '" . escape((string) $line['date']) . "',
                opening_due_date = '" . escape((string) $line['due_date']) . "'
            WHERE id = '" . (int) $posted . "'") === false)) {
            return $fail(erp_db_error());
        }
    }

    if (!erp_account_refresh_balance($account_id) || !erp_tx_commit()) {
        return $fail(erp_db_error());
    }

    return '';
}

/**
 * What the account's statement says of a line.
 *
 * @param string $number
 * @param string $due_date  Y-m-d
 * @return string
 */
function erp_opening_line_description($number, $due_date)
{
    return mb_substr(lang(array(
        'string' => 'Opening balance: {var:1}, due {var:2}',
        'vars' => array((string) $number, prepare_form_data_for_output((string) $due_date, 'date', false)),
    )), 0, 255);
}

/**
 * Put a part of a receipt or a payment on a line, as erp_settlement_allocate()
 * puts it on an invoice: the same account, side and currency, never more than
 * the line is short of or the movement has left. What the movement has on the
 * line already is replaced.
 *
 * @param array $data  opening_txn_id, account_txn_id, amount, created_by
 * @return array ['success' => bool, 'allocated' => int, 'error' => string]
 */
function erp_opening_line_allocate($data)
{
    $line_id = (int) ($data['opening_txn_id'] ?? 0);
    $txn_id = (int) ($data['account_txn_id'] ?? 0);
    $amount = (int) ($data['amount'] ?? 0);
    $refuse = function ($error) {
        return array('success' => false, 'allocated' => 0, 'error' => (string) $error);
    };
    $fail = function ($error) use ($refuse) {
        erp_tx_rollback();

        return $refuse($error);
    };

    if ($amount <= 0) {
        return $refuse(lang('Enter an amount greater than zero.'));
    }

    $txn = db_item("SELECT id, account_id, doc_type, doc_id FROM erp_account_transactions
        WHERE id = '" . $txn_id . "' AND doc_type IN ('collection', 'payment') LIMIT 1");

    if (!is_array($txn)) {
        return $refuse(lang('The receipt could not be found.'));
    }

    $is_payment = ((string) $txn['doc_type'] === 'payment');
    $till_id = (int) $txn['doc_id'];
    $cheque = function_exists('erp_cheque_for_cash') ? erp_cheque_for_cash($till_id) : null;

    if (function_exists('erp_cheque_allocation_refusal') && (($refusal = erp_cheque_allocation_refusal($cheque)) !== '')) {
        return $refuse($refusal);
    }

    if (!erp_tx_begin()) {
        return $refuse(erp_tx_error());
    }

    // The order of erp_settlement_allocate(): the till, its movement, then the
    // account, under whose lock every figure below is read.
    if (!erp_lock_rows('erp_cash_accounts', array((int) db_value("SELECT cash_account_id FROM erp_cash_transactions WHERE id = '" . $till_id . "' LIMIT 1")))
        || !erp_lock_rows('erp_cash_transactions', array($till_id))
        || !erp_lock_rows('erp_accounts', array((int) $txn['account_id']))) {
        return $fail(erp_db_error());
    }

    if ((int) db_value("SELECT id FROM erp_cash_transactions WHERE doc_type = 'cancel' AND doc_id = '" . $till_id . "' LIMIT 1") > 0) {
        return $fail($is_payment ? lang('That payment has been cancelled.') : lang('That receipt has been cancelled.'));
    }

    $txn = db_item("SELECT * FROM erp_account_transactions WHERE id = '" . $txn_id . "' LIMIT 1 FOR UPDATE");
    $line = erp_opening_lines_rows(" AND t.id = '" . $line_id . "'")[0] ?? null;

    if (!is_array($txn) || !$line || ((int) $line['account_id'] !== (int) $txn['account_id'])) {
        return $fail(lang('That line does not belong to this account.'));
    }

    if ((string) $line['direction'] !== ($is_payment ? 'credit' : 'debit')) {
        return $fail(lang('That line cannot be closed by this kind of movement.'));
    }

    if (erp_fx_money_currency($line) !== erp_fx_money_currency($txn)) {
        return $fail(lang(array('string' => 'That line is in {var:1}; record the money in that currency.', 'vars' => strtoupper(trim((string) $line['currency'])))));
    }

    if (($refusal = erp_held_deposit_allocation_refusal($txn)) !== '') {
        return $fail($refusal);
    }

    $held = (int) db_value("SELECT " . pg_erp_settled_sql("e.account_txn_id = '" . $txn_id . "' AND e.opening_txn_id = '" . $line_id . "'"));

    if ($amount > (int) $line['amount'] - (int) $line['paid'] + $held) {
        return $fail(lang('That amount is more than the line is short of.'));
    }

    if ($amount > erp_txn_unallocated($txn_id) + $held) {
        return $fail($is_payment ? lang('That amount is more than is unallocated on this payment.') : lang('That amount is more than is unallocated on this receipt.'));
    }

    $written = erp_settlement_write(array(
        'opening_txn_id' => $line_id,
        'account_txn_id' => $txn_id,
        'account_id' => (int) $txn['account_id'],
        'doc_date' => (string) $txn['doc_date'],
        'created_by' => (int) ($data['created_by'] ?? 0),
    ), $amount, (erp_fx_money_currency($txn) === erp_base_currency()) ? $amount : erp_home_value($amount, (float) $txn['exchange_rate']));

    if (!$written || !erp_tx_commit()) {
        return $fail(erp_db_error() ?: lang('The allocation could not be saved.'));
    }

    return array('success' => true, 'allocated' => $amount, 'error' => '');
}

/**
 * Take money off a line again (erp_settlement_remove()). It stays on the
 * account; the line asks for it again.
 *
 * @param array $settlement  id and opening_txn_id of the allocation
 * @param int   $created_by
 * @return array ['success' => bool, 'invoice_id' => 0, 'error' => string]
 */
function erp_opening_line_free(array $settlement, $created_by)
{
    $account_id = (int) db_value("SELECT account_id FROM erp_account_transactions WHERE id = '" . (int) $settlement['opening_txn_id'] . "' LIMIT 1");

    if (!erp_tx_begin()) {
        return array('success' => false, 'invoice_id' => 0, 'error' => erp_tx_error());
    }

    if (!erp_lock_rows('erp_accounts', array($account_id)) || !erp_unsettle((int) $settlement['id'], (int) $created_by) || !erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();

        return array('success' => false, 'invoice_id' => 0, 'error' => ($error !== '') ? $error : lang('The allocation could not be removed.'));
    }

    return array('success' => true, 'invoice_id' => 0, 'error' => '');
}
