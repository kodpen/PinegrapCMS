<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the ledger core: transactions, guarded queries and balance caches.
 *
 * A receipt is two rows - money into a till and a credit against a customer -
 * and a half-written pair is a balance that disagrees with its own ledger. The
 * rest of the software has never needed a database transaction; this module
 * does, which is why the ERP tables are InnoDB and why every posting goes
 * through erp_tx_* here rather than calling db() and hoping.
 *
 * db() ends the request when a query fails. Inside a transaction that is the
 * wrong answer: the rollback has to happen first and the caller has to be told.
 * erp_query() is the same call without the exit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_erp.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/receipt_numbers.php');

/**
 * Run a statement without ending the request when it fails.
 *
 * @param string $query
 * @return mysqli_result|bool  false on failure
 */
function erp_query($query)
{
    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    return @mysqli_query(db::$con, $query);
}

/**
 * Last database error, for reporting a failed posting.
 *
 * @return string
 */
function erp_db_error()
{
    // A posting refused by the period lock is not a database error, and what
    // the operator needs to read is the reason (includes/erp/lock.php).
    if (!empty($GLOBALS['_erp_refusal'])) {
        $refusal = (string) $GLOBALS['_erp_refusal'];
        $GLOBALS['_erp_refusal'] = '';

        return $refusal;
    }

    return (isset(db::$con) && db::$con) ? (string) mysqli_error(db::$con) : '';
}

/**
 * Open a transaction.
 *
 * Nested calls are counted rather than opened again: MySQL has no nested
 * transactions, and a second START would silently commit the first.
 *
 * The depth lives in one place, $GLOBALS['_erp_tx_depth'], and the three
 * functions below all read and write that same counter. A second counter that
 * only one of them reset would leave the next posting in the request believing
 * a transaction was already open when none was.
 *
 * Nothing is entered while the shop moves to another base currency and the
 * books are not carried over yet: every writer of an amount comes through
 * here, and its record is read under a lock that lasts as long as the entry
 * (pg_base_move_erp_refusal()).
 *
 * @return bool  false with the reason in erp_tx_error()
 */
function erp_tx_begin()
{
    $depth = erp_tx_depth();

    if ($depth === 0) {
        if (!@mysqli_begin_transaction(db::$con)) {
            return false;
        }

        $refusal = pg_base_move_erp_refusal(true);

        if ($refusal !== '') {
            @mysqli_rollback(db::$con);
            erp_lock_refused($refusal);

            return false;
        }

        $GLOBALS['_erp_tx_moves'] = array();
        $GLOBALS['_erp_tx_withdrawn'] = array();
        $GLOBALS['_erp_tx_taken'] = array();
    }

    $GLOBALS['_erp_tx_depth'] = $depth + 1;

    return true;
}

/**
 * Why erp_tx_begin() said no: the refusal it left, else that the database
 * did not open a transaction.
 *
 * @return string  plain text
 */
function erp_tx_error()
{
    $refusal = (string) ($GLOBALS['_erp_refusal'] ?? '');
    $GLOBALS['_erp_refusal'] = '';

    return ($refusal !== '') ? $refusal : lang('Could not start a database transaction.');
}

/**
 * How many erp_tx_begin() calls are waiting for their commit.
 *
 * @return int
 */
function erp_tx_depth()
{
    return isset($GLOBALS['_erp_tx_depth']) ? (int) $GLOBALS['_erp_tx_depth'] : 0;
}

/**
 * Commit, once the outermost caller is done.
 *
 * What the posting left on an account kept in a foreign currency is settled
 * first (erp_fx_square_settle()): only here is it known where the account
 * ended, whichever path moved it.
 *
 * @return bool  false with the reason in erp_db_error() and the caller
 *               expected to roll back
 */
function erp_tx_commit()
{
    $depth = erp_tx_depth();

    if ($depth <= 1) {
        if ((!empty($GLOBALS['_erp_tx_moves']) || !empty($GLOBALS['_erp_tx_taken'])) && !erp_fx_square_settle()) {
            return false;
        }

        $GLOBALS['_erp_tx_moves'] = array();
        $GLOBALS['_erp_tx_withdrawn'] = array();
        $GLOBALS['_erp_tx_taken'] = array();
        $GLOBALS['_erp_tx_depth'] = 0;
        return @mysqli_commit(db::$con);
    }

    $GLOBALS['_erp_tx_depth'] = $depth - 1;

    return true;
}

/**
 * Roll back the whole transaction, whatever the depth.
 *
 * A failure anywhere in a posting invalidates all of it, so an inner caller
 * cannot undo only its own part and leave the rest standing.
 *
 * @return bool
 */
function erp_tx_rollback()
{
    $GLOBALS['_erp_tx_depth'] = 0;
    $GLOBALS['_erp_tx_moves'] = array();
    $GLOBALS['_erp_tx_withdrawn'] = array();
    $GLOBALS['_erp_tx_taken'] = array();

    return @mysqli_rollback(db::$con);
}

/**
 * Lock rows until the caller's transaction ends, in the order of their ids.
 *
 * Every ERP write takes its locks in one order, so that two of them wait for
 * each other in a line and never in a circle: the record the step starts from
 * (cheque, expense), the tills, the till movement, the invoices, the number
 * series, the accounts. A till or an account is locked before a movement is
 * written to it: working its balance out reads every movement it has, and
 * would wait for the new row of a request that waits for the till or the
 * account itself.
 *
 * Outside a transaction the lock ends with the statement and holds nobody up.
 *
 * @param string $table  A table keyed by id
 * @param int[]  $ids    Ids of 0 are left out
 * @return bool  false when the wait ran out or the query failed, with the
 *               reason in erp_db_error() and the caller expected to roll back
 */
function erp_lock_rows($table, array $ids)
{
    $ids = array_unique(array_filter(array_map('intval', $ids)));

    if (empty($ids)) {
        return true;
    }

    sort($ids);

    if (erp_query("SELECT id FROM " . $table . " WHERE id IN (" . implode(',', $ids) . ") ORDER BY id FOR UPDATE") !== false) {
        return true;
    }

    // 1205: the wait ran out. 1213: chosen to end a circle of waits.
    if (in_array(mysqli_errno(db::$con), array(1205, 1213), true)) {
        erp_lock_refused(lang('Another entry for the same account or till is still being saved; try again in a moment.'));
    }

    return false;
}

/* ------------------------------------------------------------------ ledger */

/**
 * Append one movement to an account's ledger.
 *
 * Append only: a correction is an opposite movement, never an edit, but for
 * an opening balance nothing has covered yet (erp_opening_change()). amount is
 * always positive and direction says which way it goes, so a ledger can be read
 * without having to remember which kinds carry a sign.
 *
 * Runs inside the caller's transaction and never opens one of its own - a
 * movement on its own is rarely the whole story.
 *
 * @param array $movement  account_id, doc_date, kind, direction, amount (kurus),
 *                         currency, exchange_rate, exchange_rate_date,
 *                         exchange_rate_source, amount_base, doc_type, doc_id,
 *                         description, created_by, held_deposit
 *                         (held_deposit.php); reverses is the ledger row
 *                         a 'cancel' movement turns round, when doc_id is not
 *                         the invoice or return it takes back
 * @return int|false  Row id, or false with the caller expected to roll back
 */
function erp_account_post($movement)
{
    $account_id = (int) ($movement['account_id'] ?? 0);
    $amount = (int) ($movement['amount'] ?? 0);

    if (($account_id <= 0) || ($amount < 0)) {
        return false;
    }

    // Nothing is written into a locked period, whichever path asked.
    if (function_exists('erp_lock_refusal') && (($refusal = erp_lock_refusal((string) ($movement['doc_date'] ?? date('Y-m-d')))) !== '')) {
        erp_lock_refused($refusal);
        return false;
    }

    // A movement with no currency is in the store's base currency, and a base
    // movement is its own base value; anything else is converted once, here.
    $base = erp_base_currency();
    $currency = strtoupper(trim((string) ($movement['currency'] ?? $base)));
    $exchange_rate = ($currency === $base) ? 1.0 : (float) ($movement['exchange_rate'] ?? 1);
    $amount_base = isset($movement['amount_base'])
        ? (int) $movement['amount_base']
        : (($currency === $base) ? $amount : erp_home_value($amount, $exchange_rate));

    // Before the row is written (erp_lock_rows()): the next movement of this
    // account waits here, holding nothing the balance below has to read.
    if (!erp_lock_rows('erp_accounts', array($account_id))) {
        return false;
    }

    // Only a marked row names the column, which an older schema does not have.
    $held_deposit = (int) ($movement['held_deposit'] ?? 0);

    $ok = erp_query("INSERT INTO erp_account_transactions
            (" . (($held_deposit > 0) ? 'held_deposit, ' : '') . "account_id, doc_date, kind, direction, amount, currency, exchange_rate,
             exchange_rate_date, exchange_rate_source, amount_base, doc_type, doc_id,
             description, created_by, created_at)
        VALUES (" . (($held_deposit > 0) ? "'" . $held_deposit . "'," : '') . "
            '" . $account_id . "',
            '" . escape($movement['doc_date'] ?? date('Y-m-d')) . "',
            '" . escape($movement['kind'] ?? 'adjustment') . "',
            '" . escape($movement['direction'] ?? 'debit') . "',
            '" . $amount . "',
            '" . escape($currency) . "',
            '" . escape(erp_rate_text($exchange_rate)) . "',
            '" . escape($movement['exchange_rate_date'] ?? ($movement['doc_date'] ?? date('Y-m-d'))) . "',
            '" . escape($movement['exchange_rate_source'] ?? '') . "',
            '" . $amount_base . "',
            '" . escape($movement['doc_type'] ?? '') . "',
            '" . (int) ($movement['doc_id'] ?? 0) . "',
            '" . escape($movement['description'] ?? '') . "',
            '" . (int) ($movement['created_by'] ?? 0) . "',
            '" . time() . "')");

    if ($ok === false) {
        return false;
    }

    $id = (int) mysqli_insert_id(db::$con);

    // For the commit, which looks where the account ended (erp_tx_commit()).
    $GLOBALS['_erp_tx_moves'][$account_id][$id] = array(
        'currency' => $currency,
        'kind' => (string) ($movement['kind'] ?? 'adjustment'),
        'doc_type' => (string) ($movement['doc_type'] ?? ''),
        'doc_id' => (int) ($movement['doc_id'] ?? 0),
        'reverses' => (int) ($movement['reverses'] ?? 0),
        'doc_date' => (string) ($movement['doc_date'] ?? date('Y-m-d')),
        'created_by' => (int) ($movement['created_by'] ?? 0),
    );

    return $id;
}

/**
 * Recompute an account's cached balance from its own ledger.
 *
 * balance is the position in the base currency and balance_fc the same in the
 * account's own currency, counting only the movements actually made in it - a
 * base-currency movement on a euro account says nothing about the euro
 * position.
 *
 * The cache exists so a list of two thousand accounts does not become two
 * thousand SUMs. It is never the source of the figure: this function derives it
 * from the ledger every time it is called, and every posting calls it.
 *
 * The index is named because the rows read stay locked until the commit: in a
 * ledger of few accounts the server would read the whole table instead, and
 * wait for a movement of another account.
 *
 * @param int $account_id
 * @return bool
 */
function erp_account_refresh_balance($account_id)
{
    $account_id = (int) $account_id;

    if ($account_id <= 0) {
        return false;
    }

    $stored = db_value("SELECT currency FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");

    if (($stored === null) || ($stored === false)) {
        return false;
    }

    // An account with no currency stored is kept in the base. Taken for a
    // missing one, it refused every posting with no reason to show.
    $currency = erp_account_own_currency($stored);

    return (erp_query("UPDATE erp_accounts SET
            balance = COALESCE((
                SELECT SUM(CASE WHEN direction = 'debit' THEN amount_base ELSE -amount_base END)
                FROM erp_account_transactions FORCE INDEX (idx_statement) WHERE account_id = '" . $account_id . "'), 0),
            balance_fc = COALESCE((
                SELECT SUM(CASE WHEN direction = 'debit' THEN amount ELSE -amount END)
                FROM erp_account_transactions FORCE INDEX (idx_statement)
                WHERE account_id = '" . $account_id . "' AND currency = '" . escape($currency) . "'), 0),
            balance_updated_at = '" . time() . "'
        WHERE id = '" . $account_id . "'") !== false);
}

/**
 * The statement's rows with the supplier's own number beside the store's on
 * each purchase invoice: "PGFA2026000000004 (ABC-118)". The supplier, who is
 * sent the reconciliation letter, knows the paper by that number alone. A
 * return carries the number of the invoice it was raised against. Pure.
 *
 * @param array $rows     erp_account_transactions rows
 * @param array $numbers  erp_invoices id, a return's too => supplier_invoice_no
 * @return array
 */
function erp_statement_supplier_numbers(array $rows, array $numbers)
{
    foreach ($rows as $index => $row) {
        $number = in_array((string) $row['doc_type'], array('invoice', 'return'), true) ? trim((string) ($numbers[(int) $row['doc_id']] ?? '')) : '';
        $description = trim((string) $row['description']);

        if (($number === '') || ($number === $description)) {
            continue;
        }

        $rows[$index]['description'] = ($description === '') ? $number : $description . ' (' . $number . ')';
    }

    return $rows;
}

/**
 * The statement's rows with a receipt or payment that was recorded without a
 * description named by its kind and number ("Payment #12"): the
 * reconciliation letter showed it as an amount with nothing beside it. A
 * deposit to be given back says so. Pure.
 *
 * @param array $rows  erp_account_transactions rows
 * @return array
 */
function erp_statement_money_words(array $rows)
{
    $words = array('payment' => lang('Payment'), 'collection' => lang('Receipt'));

    foreach ($rows as $index => $row) {
        $word = $words[(string) $row['doc_type']] ?? '';

        if (($word !== '') && (trim((string) $row['description']) === '')) {
            $rows[$index]['description'] = $word . ' #' . (int) $row['doc_id'];
        }

        if (($word !== '') && ((int) ($row['held_deposit'] ?? 0) === 1)) {
            $rows[$index]['description'] .= ' (' . lang('deposit, to be given back') . ')';
        }
    }

    return $rows;
}

/**
 * An account's movements with a running balance.
 *
 * Ordered the way the ledger is keyed (date, then id) so the running figure is
 * the same on every reading, including two movements posted on one day.
 *
 * @param int    $account_id
 * @param string $from  Y-m-d, optional
 * @param string $to    Y-m-d, optional
 * @return array  Rows with a running_balance in base-currency kurus
 */
function erp_account_statement($account_id, $from = '', $to = '')
{
    $account_id = (int) $account_id;
    $where = "account_id = '" . $account_id . "'";

    if ($from !== '') {
        $where .= " AND doc_date >= '" . escape($from) . "'";
    }
    if ($to !== '') {
        $where .= " AND doc_date <= '" . escape($to) . "'";
    }

    // Anything before the window is one opening figure rather than a list.
    $opening = 0;
    if ($from !== '') {
        $opening = (int) db_value("SELECT COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount_base ELSE -amount_base END), 0)
            FROM erp_account_transactions
            WHERE account_id = '" . $account_id . "' AND doc_date < '" . escape($from) . "'");
    }

    $rows = (array) db_items("SELECT * FROM erp_account_transactions WHERE " . $where . " ORDER BY doc_date ASC, id ASC");

    $numbers = array();
    foreach ((array) db_items("SELECT i.id, IF(i.doc_type = 'return', p.supplier_invoice_no, i.supplier_invoice_no) AS supplier_invoice_no
        FROM erp_invoices i
        LEFT JOIN erp_invoices p ON p.id = i.parent_invoice_id
        WHERE i.account_id = '" . $account_id . "' AND i.direction = 'purchase'
          AND IF(i.doc_type = 'return', p.supplier_invoice_no, i.supplier_invoice_no) <> ''") as $invoice) {
        $numbers[(int) $invoice['id']] = (string) $invoice['supplier_invoice_no'];
    }
    $rows = erp_statement_supplier_numbers($rows, $numbers);
    $rows = erp_statement_money_words(erp_statement_receipt_numbers($rows, erp_receipt_numbers_of_account($account_id)));

    $running = $opening;
    foreach ($rows as $index => $row) {
        $running += ($row['direction'] === 'debit') ? (int) $row['amount_base'] : -((int) $row['amount_base']);
        $rows[$index]['running_balance'] = $running;
    }

    return array('opening' => $opening, 'rows' => $rows, 'closing' => $running);
}
