<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - money held as a deposit: a receipt, or a payment to a supplier, that
 * is to be given back (a tenant's deposit, a key deposit).
 *
 * Money on an account that no document has taken covers what is overdue there.
 * A deposit must not: erp_account_transactions.held_deposit marks it, and
 * erp_held_deposit_free_sql() is the one place that keeps it out of the
 * account's free money. It leaves by a person's step alone:
 * erp_held_deposit_give_back() or erp_held_deposit_set_against().
 *
 * held_deposit: 0 ordinary money; 1 a deposit; 2 a movement that closes one
 * (money given back, a cancellation, a bounced cheque). The till row of money
 * given back names the deposit's till row in transfer_pair_id: written by
 * erp_held_deposit_tie() alone and read through erp_held_deposit_tie_sql()
 * alone, as on a transfer the same column names the other half.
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

/**
 * Whether the mark can be kept: code runs before the site's update does.
 *
 * @return bool
 */
function erp_held_deposit_ready()
{
    return function_exists('erp_overdue_column_exists') && erp_overdue_column_exists('erp_account_transactions', 'held_deposit');
}

/* ----------------------------------------------------------------- reading */

/**
 * The part of a ledger row that is the account's free money, as SQL: the
 * whole amount of an ordinary row; of a deposit only what a document was given
 * (that document asks for as much less); nothing of a row that closes one.
 *
 * Every reader of the money no document has taken sums this in place of the
 * amount: erp_account_open_deposits() and erp_aging_unallocated_sql().
 *
 * @param string $alias  the alias of erp_account_transactions
 * @param string $as_of  Y-m-d, already checked; '' for now
 * @param string $column 'amount' or 'amount_base'
 * @return string
 */
function erp_held_deposit_free_sql($alias, $as_of = '', $column = 'amount')
{
    if (!erp_held_deposit_ready()) {
        return $alias . '.' . $column;
    }

    return "IF(" . $alias . ".held_deposit = 0, " . $alias . "." . $column . ", " . pg_erp_settled_sql('e.account_txn_id = ' . $alias . '.id', $as_of, $column) . ")";
}

/**
 * The condition that keeps ordinary money alone, ' AND …', '' before the
 * site's update.
 *
 * @param string $alias
 * @return string
 */
function erp_held_deposit_ordinary_sql($alias)
{
    return erp_held_deposit_ready() ? ' AND ' . $alias . '.held_deposit = 0' : '';
}

/**
 * Whether a standing exchange difference of its currency (fx_square, or the
 * deposits' own, fx_square_held) counted a ledger row, as SQL. As erp_fx_square_holds(): one written after the row, and
 * after no other that still stood then and was taken back since.
 *
 * @param string $alias  the alias of the ledger row
 * @param string $as_of  Y-m-d, already checked; '' for now
 * @return string
 */
function erp_held_deposit_squared_sql($alias, $as_of = '')
{
    $by = function ($row) use ($as_of) {
        return ($as_of !== '') ? ' AND ' . $row . ".doc_date <= '" . escape($as_of) . "'" : '';
    };
    $square = function ($row) use ($alias, $by) {
        return "SELECT 1 FROM erp_account_transactions " . $row . " INNER JOIN erp_account_transactions " . $row . "k ON " . $row . "k.id = " . $row . ".doc_id AND " . $row . "k.currency = " . $alias . ".currency
                    WHERE " . $row . ".account_id = " . $alias . ".account_id AND " . $row . ".kind = 'fx_diff' AND " . $row . ".doc_type IN ('fx_square', 'fx_square_held') AND " . $row . ".id > " . $alias . ".id" . $by($row);
    };
    $undone = function ($row, $more = '') use ($by) {
        return "EXISTS (SELECT 1 FROM erp_account_transactions " . $row . "c WHERE " . $row . "c.kind = 'fx_diff' AND " . $row . "c.doc_type = 'cancel' AND " . $row . "c.doc_id = " . $row . ".id" . $by($row . 'c') . $more . ")";
    };

    return "EXISTS (" . $square('hq') . " AND NOT " . $undone('hq') . "
                    AND NOT EXISTS (" . $square('hj') . " AND hj.id < hq.id AND " . $undone('hj', ' AND hjc.id > hq.id') . "))";
}

/**
 * What a deposit's row still stands for in the home currency, as SQL: its value
 * less what documents took.
 *
 * What was given back stands on a row of its own at the rate of its day. Once
 * the difference between the two rates is written (fx_square), the deposit's
 * part of it is the deposit's too: what is left is then the unreturned part at
 * the deposit's own rate, beside the counted rows that gave the rest back. So
 * nothing is left of one that went back whole, to the last minor unit.
 *
 * @param string $alias  the alias of erp_account_transactions
 * @param string $as_of  Y-m-d, already checked; '' for now
 * @return string
 */
function erp_held_deposit_base_sql($alias, $as_of = '')
{
    $day = ($as_of !== '') ? " AND %s.doc_date <= '" . escape($as_of) . "'" : '';
    $counted = function ($column) use ($alias, $as_of, $day) {
        return "COALESCE((SELECT SUM(hb." . $column . ") FROM erp_cash_transactions hg
                INNER JOIN erp_account_transactions hb ON hb.doc_type = hg.doc_type AND hb.doc_id = hg.id
                WHERE hg.account_id = " . $alias . ".account_id AND " . erp_held_deposit_tie_sql('hg') . " = " . $alias . ".doc_id" . str_replace('%s', 'hb', $day) . "
                  AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions hc
                      WHERE hc.doc_type = 'cancel' AND hc.doc_id = hg.id" . str_replace('%s', 'hc', $day) . ")
                  AND " . erp_held_deposit_squared_sql('hb', $as_of) . "), 0)";
    };
    $plain = $alias . ".amount_base - " . erp_held_deposit_free_sql($alias, $as_of, 'amount_base');
    $unit = pg_currency_minor_step(erp_base_currency());

    return "IF(" . $alias . ".held_deposit = 1 AND " . $alias . ".currency <> '" . escape(erp_base_currency()) . "' AND " . $counted('amount') . " > 0,
            ROUND(" . $alias . ".amount_base * 1.0 * (" . $alias . ".amount - " . erp_held_deposit_free_sql($alias, $as_of) . " - " . $counted('amount') . ") / " . $alias . ".amount / " . $unit . ") * " . $unit . " + " . $counted('amount_base') . ",
            " . $plain . ")";
}

/**
 * The ledger position, debit less credit, that an account holds as deposits,
 * as SQL: negative while its own money is held, '0' before the site's update.
 * In the base currency with the deposits' part of the exchange differences
 * (erp_held_deposit_base_sql()): the rest of the balance is ordinary money.
 *
 * @param string $account_id  a number, or the column that names the account
 * @param string $currency    '' for all of it in the base currency
 * @param string $as_of       Y-m-d, already checked; '' for now
 * @return string
 */
function erp_held_deposit_position_sql($account_id, $currency = '', $as_of = '')
{
    if (!erp_held_deposit_ready()) {
        return '0';
    }

    $worth = ($currency === '') ? erp_held_deposit_base_sql('hp', $as_of) : 'hp.amount - ' . erp_held_deposit_free_sql('hp', $as_of);

    return "(SELECT COALESCE(SUM(IF(hp.direction = 'debit', 1, -1) * (" . $worth . ")), 0)
        FROM erp_account_transactions hp
        WHERE hp.account_id = " . $account_id . " AND hp.held_deposit > 0"
            . (($currency !== '') ? " AND hp.currency = '" . escape($currency) . "'" : '')
            . (($as_of !== '') ? " AND hp.doc_date <= '" . escape($as_of) . "'" : '') . ")";
}

/**
 * erp_held_deposit_position_sql() of one account.
 *
 * @param int    $account_id
 * @param string $currency
 * @param string $as_of
 * @param bool   $lock  a locking read, which sees what was committed since the
 *                      caller's transaction took its first plain read
 * @return int
 */
function erp_held_deposit_position($account_id, $currency = '', $as_of = '', $lock = false)
{
    // The fragment without its brackets is a statement of its own.
    return erp_held_deposit_ready()
        ? (int) db_value(substr(erp_held_deposit_position_sql((string) (int) $account_id, $currency, $as_of), 1, -1) . ($lock ? ' LOCK IN SHARE MODE' : ''))
        : 0;
}

/**
 * Whether an account has, or had, a deposit in a currency.
 *
 * @param int    $account_id
 * @param string $currency
 * @return bool
 */
function erp_held_deposit_on($account_id, $currency)
{
    return erp_held_deposit_ready()
        && ((int) db_value("SELECT 1 FROM erp_account_transactions WHERE account_id = '" . (int) $account_id . "' AND currency = '" . escape($currency) . "' AND held_deposit > 0 LIMIT 1") === 1);
}

/**
 * Where an account's deposits in one foreign currency stand, debit less
 * credit: the sum in it, and their home value as erp_held_deposit_base_sql()
 * counts it.
 *
 * Asked at every posting on an account with a deposit, so its movements are
 * read once here. The SQL looks for what gave a deposit back among all the
 * account's till rows, once for each deposit.
 *
 * @param int    $account_id
 * @param string $currency
 * @param string $rows      erp_fx_square_rows(): the condition over t
 * @return array amount, base, last_id and last_date of its last movement,
 *               taken_date (the last day a document took a part of one or gave
 *               it back, '' for none)
 */
function erp_held_deposit_in_currency($account_id, $currency, $rows)
{
    $settled = 'e.account_txn_id = t.id';
    $moves = (array) db_items("SELECT t.id, t.doc_id, t.held_deposit, IF(t.direction = 'debit', 1, -1) AS side, t.amount, t.amount_base, t.doc_date,
            IF(t.held_deposit = 1, " . pg_erp_settled_sql($settled) . ", 0) AS taken,
            IF(t.held_deposit = 1, " . pg_erp_settled_sql($settled, '', 'amount_base') . ", 0) AS taken_base,
            IF(t.held_deposit = 2, (SELECT " . erp_held_deposit_tie_sql('g') . " FROM erp_cash_transactions g WHERE g.id = t.doc_id AND g.doc_type = t.doc_type
                AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions c WHERE c.doc_type = 'cancel' AND c.doc_id = g.id)), 0) AS gives_back
        FROM erp_account_transactions t
        WHERE t.account_id = '" . (int) $account_id . "' AND t.held_deposit > 0 AND " . $rows . "
        ORDER BY t.id ASC");
    $squares = (array) db_items("SELECT s.id, COALESCE((SELECT MAX(c.id) FROM erp_account_transactions c WHERE c.kind = 'fx_diff' AND c.doc_type = 'cancel' AND c.doc_id = s.id), 0) AS undone
        FROM erp_account_transactions s INNER JOIN erp_account_transactions k ON k.id = s.doc_id AND k.currency = '" . escape($currency) . "'
        WHERE s.account_id = '" . (int) $account_id . "' AND s.kind = 'fx_diff' AND s.doc_type IN ('fx_square', 'fx_square_held')
        ORDER BY s.id ASC");

    $worth = erp_held_deposit_worth($moves, $squares, pg_currency_minor_step(erp_base_currency()));
    $worth['taken_date'] = $moves ? (string) db_value("SELECT MAX(s.doc_date) FROM " . pg_erp_settlement_days_sql('e.account_txn_id IN (' . implode(',', array_map('intval', array_column($moves, 'id'))) . ')') . " s") : '';

    return $worth;
}

/**
 * erp_held_deposit_in_currency() from what was read. Pure.
 *
 * @param array $moves    the deposits and what closed them, by id: id, doc_id,
 *                        held_deposit, side (1 or -1), amount, amount_base,
 *                        doc_date, taken, taken_base, gives_back (the
 *                        deposit's till row)
 * @param array $squares  the differences that count deposits, by id: id and
 *                        undone, the row that turned it round, 0 while it stands
 * @param int   $unit     the home currency's smallest unit
 * @return array amount, base, last_id, last_date
 */
function erp_held_deposit_worth(array $moves, array $squares, $unit)
{
    $given = array();

    foreach ($moves as $move) {
        if (((int) $move['gives_back'] > 0) && erp_held_deposit_squared((int) $move['id'], $squares)) {
            $sum = $given[(int) $move['gives_back']] ?? array('amount' => 0, 'base' => 0);
            $given[(int) $move['gives_back']] = array('amount' => $sum['amount'] + (int) $move['amount'], 'base' => $sum['base'] + (int) $move['amount_base']);
        }
    }

    $worth = array('amount' => 0, 'base' => 0, 'last_id' => 0, 'last_date' => '');

    foreach ($moves as $move) {
        $amount = (int) $move['amount'] - (int) $move['taken'];
        $base = (int) $move['amount_base'] - (int) $move['taken_base'];
        $counted = ((int) $move['held_deposit'] === 1) ? ($given[(int) $move['doc_id']] ?? null) : null;

        if (($counted !== null) && ($counted['amount'] > 0)) {
            $base = (int) round((int) $move['amount_base'] * ($amount - $counted['amount']) / (int) $move['amount'] / $unit) * $unit + $counted['base'];
        }

        $worth['amount'] += (int) $move['side'] * $amount;
        $worth['base'] += (int) $move['side'] * $base;
        $worth['last_id'] = max($worth['last_id'], (int) $move['id']);
        $worth['last_date'] = max($worth['last_date'], (string) $move['doc_date']);
    }

    return $worth;
}

/**
 * erp_held_deposit_squared_sql() from the differences read. Pure.
 *
 * @param int   $row_id
 * @param array $squares  erp_held_deposit_worth()
 * @return bool
 */
function erp_held_deposit_squared($row_id, array $squares)
{
    // The last row that turned round a difference written after the movement
    // and before the one looked at.
    $undone = 0;

    foreach ($squares as $square) {
        if ((int) $square['id'] <= $row_id) {
            continue;
        }

        if (((int) $square['undone'] === 0) && ($undone <= (int) $square['id'])) {
            return true;
        }

        $undone = max($undone, (int) $square['undone']);
    }

    return false;
}

/**
 * The deposit a receipt or payment gives back, as SQL over its till row: the
 * deposit's till row, 0 for every other movement, a transfer included.
 *
 * @param string $alias  the alias of erp_cash_transactions
 * @return string
 */
function erp_held_deposit_tie_sql($alias)
{
    return "IF(" . $alias . ".doc_type IN ('collection', 'payment'), " . $alias . ".transfer_pair_id, 0)";
}

/**
 * Names the deposit on the till row of the movement that gives it back.
 *
 * @param int $cash_id     that movement, written in the caller's transaction
 * @param int $deposit_id  the deposit's till row
 * @return bool
 */
function erp_held_deposit_tie($cash_id, $deposit_id)
{
    return erp_query("UPDATE erp_cash_transactions SET transfer_pair_id = '" . (int) $deposit_id . "'
        WHERE id = '" . (int) $cash_id . "' AND doc_type IN ('collection', 'payment')") !== false;
}

/**
 * What was given back of a deposit, as SQL over its ledger row.
 *
 * @param string $alias
 * @param string $as_of  Y-m-d, already checked; '' for now
 * @return string
 */
function erp_held_deposit_given_sql($alias, $as_of = '')
{
    $day = ($as_of !== '') ? " AND %s.doc_date <= '" . escape($as_of) . "'" : '';

    return "COALESCE((SELECT SUM(hg.amount) FROM erp_cash_transactions hg
                WHERE hg.account_id = " . $alias . ".account_id AND " . erp_held_deposit_tie_sql('hg') . " = " . $alias . ".doc_id" . str_replace('%s', 'hg', $day) . "
                  AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions hc
                      WHERE hc.doc_type = 'cancel' AND hc.doc_id = hg.id" . str_replace('%s', 'hc', $day) . ")), 0)";
}

/**
 * The deposits still held, one row each, the oldest first. A cancelled receipt
 * and a bounced cheque hold nothing.
 *
 * @param int[]  $account_ids
 * @param string $direction  'sales': money of customers; 'purchase': money the
 *                           firm left with suppliers
 * @param string $as_of      Y-m-d, '' for now
 * @return array  rows with account_id, cash_id, doc_date, currency (never
 *                blank), left (kurus) and left_base (kurus at the booked rate)
 */
function erp_held_deposit_rows($account_ids, $direction = 'sales', $as_of = '')
{
    $account_ids = array_values(array_unique(array_filter(array_map('intval', (array) $account_ids))));

    if (!$account_ids || !erp_held_deposit_ready()) {
        return array();
    }

    $day = ($as_of !== '') ? erp_aging_as_of($as_of) : '';
    $by = function ($column) use ($day) {
        return ($day !== '') ? ' AND ' . $column . " <= '" . escape($day) . "'" : '';
    };

    $bounced = erp_cheques_ready()
        ? " AND NOT EXISTS (SELECT 1 FROM erp_cheques q WHERE q.account_id = t.account_id AND q.status = 'bounced' AND q.open_cash_id = t.doc_id" . $by('q.closed_date') . ")"
        : '';

    $rows = (array) db_items("SELECT t.account_id, t.doc_id AS cash_id, t.doc_date, t.currency, t.exchange_rate, t.amount, t.amount_base,
            t.amount - " . erp_held_deposit_free_sql('t', $day) . " - " . erp_held_deposit_given_sql('t', $day) . " AS held_left
        FROM erp_account_transactions t
        WHERE t.account_id IN (" . implode(',', $account_ids) . ") AND t.held_deposit = 1
          AND t.doc_type = '" . (((string) $direction === 'purchase') ? 'payment' : 'collection') . "'" . $by('t.doc_date') . "
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions c WHERE c.doc_type = 'cancel' AND c.doc_id = t.doc_id" . $by('c.doc_date') . ")" . $bounced . "
        HAVING held_left > 0
        ORDER BY t.doc_date ASC, t.id ASC");

    foreach ($rows as $key => $row) {
        $code = erp_fx_money_currency($row);
        $rows[$key] = array(
            'account_id' => (int) $row['account_id'],
            'cash_id' => (int) $row['cash_id'],
            'doc_date' => (string) $row['doc_date'],
            'currency' => ($code === '') ? erp_base_currency() : $code,
            'left' => (int) $row['held_left'],
            'left_base' => (int) round((int) $row['amount_base'] * ((int) $row['held_left'] / max(1, (int) $row['amount']))),
        );
    }

    return $rows;
}

/**
 * Deposits summed per account and currency. Currencies are never added
 * together. Pure.
 *
 * @param array $rows  erp_held_deposit_rows()
 * @return array  account id => currency => ['amount' => kurus in it,
 *                'amount_base' => kurus]
 */
function erp_held_deposit_sums($rows)
{
    $sums = array();

    foreach ($rows as $row) {
        $sum = $sums[$row['account_id']][$row['currency']] ?? array('amount' => 0, 'amount_base' => 0);
        $sums[$row['account_id']][$row['currency']] = array('amount' => $sum['amount'] + $row['left'], 'amount_base' => $sum['amount_base'] + $row['left_base']);
    }

    return $sums;
}

/**
 * One account's deposits, currency => kurus.
 *
 * @param int    $account_id
 * @param string $direction  as erp_held_deposit_rows()
 * @param string $as_of      Y-m-d, '' for now
 * @return array
 */
function erp_held_deposit_amounts($account_id, $direction = 'sales', $as_of = '')
{
    $sums = erp_held_deposit_sums(erp_held_deposit_rows(array((int) $account_id), $direction, $as_of));

    return array_map(function ($sum) {
        return $sum['amount'];
    }, $sums[(int) $account_id] ?? array());
}

/**
 * How one receipt or payment stands to a deposit.
 *
 * @param array $receipt  id, ledger_id
 * @return array  mark (0, 1 or 2); left, still held (kurus); given, the live
 *                movements that gave a part back [[id, doc_date, amount], ...];
 *                gives_back, the deposit's till row for one that gives back, else 0
 */
function erp_held_deposit_state($receipt)
{
    $state = array('mark' => 0, 'left' => 0, 'given' => array(), 'gives_back' => 0);

    if (!erp_held_deposit_ready() || ((int) ($receipt['ledger_id'] ?? 0) <= 0)) {
        return $state;
    }

    $state['mark'] = (int) db_value("SELECT held_deposit FROM erp_account_transactions WHERE id = '" . (int) $receipt['ledger_id'] . "' LIMIT 1");

    if ($state['mark'] === 2) {
        $state['gives_back'] = (int) db_value("SELECT " . erp_held_deposit_tie_sql('g') . " FROM erp_cash_transactions g WHERE g.id = '" . (int) $receipt['id'] . "' LIMIT 1");
    } elseif ($state['mark'] === 1) {
        $state['left'] = erp_txn_unallocated((int) $receipt['ledger_id']);
        $state['given'] = erp_held_deposit_given((int) $receipt['id']);
    }

    return $state;
}

/**
 * The movements that gave a part of a deposit back and still stand.
 *
 * @param int $cash_id  the deposit's till row
 * @return array  rows with id, doc_date and amount, the oldest first
 */
function erp_held_deposit_given($cash_id)
{
    return (array) db_items("SELECT g.id, g.doc_date, g.amount FROM erp_cash_transactions g
        WHERE " . erp_held_deposit_tie_sql('g') . " = " . (int) $cash_id . "
          AND g.account_id = (SELECT d.account_id FROM erp_cash_transactions d WHERE d.id = '" . (int) $cash_id . "')
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions c WHERE c.doc_type = 'cancel' AND c.doc_id = g.id)
        ORDER BY g.doc_date ASC, g.id ASC");
}

/**
 * What of a movement's amount is not there to allocate because of the mark:
 * the part of a deposit that was given back, the whole of a movement that
 * gave one back.
 *
 * @param array $txn  the whole erp_account_transactions row
 * @return int  kurus
 */
function erp_held_deposit_gone($txn)
{
    $mark = (int) ($txn['held_deposit'] ?? 0);

    if ($mark === 0) {
        return 0;
    }

    return ($mark === 1)
        ? (int) array_sum(array_column(erp_held_deposit_given((int) $txn['doc_id']), 'amount'))
        : (int) $txn['amount'];
}

/* ------------------------------------------------------------------- words */

/**
 * A deposit as the account reads it, one sentence a currency. Pure.
 *
 * @param array  $amounts   erp_held_deposit_amounts()
 * @param string $direction 'sales' (a customer reads it) or 'purchase' (a supplier)
 * @return string[]  plain text
 */
function erp_held_deposit_texts($amounts, $direction = 'sales')
{
    $texts = array();

    foreach ($amounts as $code => $amount) {
        $texts[] = lang(array(
            'string' => ((string) $direction === 'purchase')
                ? 'You hold a deposit of {var:1} from us. It is to be given back and is not set against your invoices.'
                : 'We hold a deposit of {var:1} from you. It is to be given back and is not set against your invoices.',
            'vars' => erp_money_out_currency((int) $amount, (string) $code, false),
        ));
    }

    return $texts;
}

/**
 * The same for the staff. Pure.
 *
 * @param array  $amounts   erp_held_deposit_amounts()
 * @param string $direction
 * @return string[]  plain text
 */
function erp_held_deposit_staff_texts($amounts, $direction = 'sales')
{
    $texts = array();

    foreach ($amounts as $code => $amount) {
        $texts[] = lang(array(
            'string' => ((string) $direction === 'purchase')
                ? 'Deposit left with this supplier, to be given back: {var:1}. It covers no invoice.'
                : 'Deposit held, to be given back: {var:1}. It covers no invoice.',
            'vars' => erp_money_out_currency((int) $amount, (string) $code, false),
        ));
    }

    return $texts;
}

/**
 * The staff's lines with the receipts behind them, where the deposit is given
 * back or set against a document: for an account's Balance card and an open
 * invoice.
 *
 * @param array     $rows      erp_held_deposit_rows() of one account
 * @param string    $direction
 * @param bool|null $can_open  as erp_receipt_link_html()
 * @return string  HTML, '' without a deposit
 */
function erp_held_deposit_html($rows, $direction = 'sales', $can_open = null)
{
    $output = '';

    foreach (erp_held_deposit_sums($rows) as $currencies) {
        foreach ($currencies as $code => $sum) {
            $links = array();

            foreach ($rows as $row) {
                if ($row['currency'] === (string) $code) {
                    $label = lang(array('string' => ((string) $direction === 'purchase') ? 'Payment #{var:1}' : 'Receipt #{var:1}', 'vars' => $row['cash_id']));
                    $links[] = erp_receipt_link_html($row['cash_id'], $label, 'pg-link-body-emphasis', $can_open);
                }
            }

            $output .= '<div class="small">' . h(implode('', erp_held_deposit_staff_texts(array($code => $sum['amount']), $direction)))
                . ' ' . implode(', ', array_slice($links, 0, ERP_OPEN_DEPOSITS_SHOWN)) . ((count($links) > ERP_OPEN_DEPOSITS_SHOWN) ? ', …' : '') . '</div>';
        }
    }

    return $output;
}

/**
 * An account's statement as it is printed and mailed: the deposits stand apart
 * from the payments, after one line with the total owed without them. What was
 * set against an invoice is a payment among the movements from its day, and
 * comes off the deposits; what was taken back from one is a line of the day it
 * was taken back. The two parts end on the ledger's own balance.
 *
 * @param array  $statement  erp_account_statement()
 * @param int    $account_id
 * @param string $from       Y-m-d, the first day of the statement, or ''
 * @param string $to         Y-m-d, or ''
 * @return array  the same, its rows in that order; a row with 'heading' is a
 *                line of words and a balance alone. Unchanged without a deposit.
 */
function erp_held_deposit_statement($statement, $account_id, $from = '', $to = '')
{
    if (!erp_held_deposit_ready()) {
        return $statement;
    }

    $before = ((string) $from !== '') ? date('Y-m-d', strtotime($from . ' -1 day')) : '';
    $held = ($before !== '') ? erp_held_deposit_position($account_id, '', $before) : 0;
    $set = (array) db_items("SELECT s.id, s.doc_date, s.amount, s.amount_base, t.currency, t.direction, t.doc_type, t.doc_id, i.full_number
        FROM " . pg_erp_settlement_days_sql("e.account_txn_id IN (SELECT d.id FROM erp_account_transactions d WHERE d.account_id = '" . (int) $account_id . "' AND d.held_deposit = 1)"
            . (((string) $from !== '') ? " AND e.doc_date >= '" . escape($from) . "'" : '')
            . (((string) $to !== '') ? " AND e.doc_date <= '" . escape($to) . "'" : '')) . " s
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id
        LEFT JOIN erp_invoices i ON i.id = s.invoice_id
        ORDER BY s.doc_date ASC, s.id ASC");

    return erp_held_deposit_statement_split($statement, $held, $set, erp_held_deposit_differences($account_id, $statement['rows'], $before));
}

/**
 * The deposits' part of the exchange differences written or taken back in a
 * statement's rows, by day: what the deposits' position moved by beside their
 * own rows and what documents took.
 *
 * @param int    $account_id
 * @param array  $rows    erp_account_statement()'s
 * @param string $before  Y-m-d, the day before the statement begins, or ''
 * @return array  Y-m-d => debit less credit, base currency; no day at 0
 */
function erp_held_deposit_differences($account_id, $rows, $before = '')
{
    $days = array();

    foreach ($rows as $row) {
        if (((string) $row['kind'] === 'fx_diff') || ((int) ($row['held_deposit'] ?? 0) === 2)) {
            $days[(string) $row['doc_date']] = true;
        }
    }

    // Only an account that gave a deposit in another currency back has any.
    if (!$days || ((int) db_value("SELECT 1 FROM erp_account_transactions WHERE account_id = '" . (int) $account_id . "' AND held_deposit = 2
        AND currency <> '" . escape(erp_base_currency()) . "' LIMIT 1") !== 1)) {
        return array();
    }

    $parts = array();
    $last = ($before !== '') ? erp_held_deposit_difference($account_id, $before) : 0;

    foreach (array_keys($days) as $day) {
        $part = erp_held_deposit_difference($account_id, $day);

        if ($part !== $last) {
            $parts[$day] = $part - $last;
        }

        $last = $part;
    }

    return $parts;
}

/**
 * The deposits' part of the exchange differences that stand on a day.
 *
 * @param int    $account_id
 * @param string $day  Y-m-d
 * @return int  debit less credit, base currency
 */
function erp_held_deposit_difference($account_id, $day)
{
    return erp_held_deposit_position($account_id, '', $day)
        - (int) db_value("SELECT COALESCE(SUM(IF(t.direction = 'debit', 1, -1) * (t.amount_base - " . erp_held_deposit_free_sql('t', $day, 'amount_base') . ")), 0)
            FROM erp_account_transactions t WHERE t.account_id = '" . (int) $account_id . "' AND t.held_deposit > 0 AND t.doc_date <= '" . escape($day) . "'");
}

/**
 * A statement's money rows with the deposits' part of the exchange differences
 * taken out of them. The part comes off the day's difference of the same
 * amount, which is the deposits' own, else off the last one; on a day without
 * one it is a line on either side. Pure.
 *
 * @param array $money  rows of the statement, no deposit's
 * @param array $parts  erp_held_deposit_differences()
 * @return array  the money's rows, the deposits' rows
 */
function erp_held_deposit_differences_split($money, $parts)
{
    $deposits = array();
    $signed = function (array $row, $amount) {
        return array('direction' => ($amount < 0) ? 'credit' : 'debit', 'amount' => abs($amount), 'amount_base' => abs($amount)) + $row;
    };

    foreach ($parts as $day => $part) {
        $at = null;

        foreach ($money as $key => $row) {
            if (((string) $row['doc_date'] === (string) $day) && ((string) ($row['kind'] ?? '') === 'fx_diff')) {
                $at = $key;

                if ((((string) $row['direction'] === 'debit') ? (int) $row['amount_base'] : -(int) $row['amount_base']) === (int) $part) {
                    break;
                }
            }
        }

        $row = ($at !== null) ? $money[$at] : array('doc_date' => (string) $day, 'kind' => 'fx_diff', 'direction' => 'debit', 'amount' => 0, 'amount_base' => 0,
            'currency' => erp_base_currency(), 'doc_type' => 'fx_square', 'doc_id' => 0, 'description' => lang('Exchange difference'));
        $rest = (((string) $row['direction'] === 'debit') ? 1 : -1) * (int) $row['amount_base'] - (int) $part;
        $deposits[] = $signed($row, (int) $part);

        if ($at === null) {
            $money[] = $signed($row, $rest);
        } elseif ($rest === 0) {
            unset($money[$at]);
        } else {
            $money[$at] = $signed($row, $rest);
        }
    }

    return array($money, $deposits);
}

/**
 * erp_held_deposit_statement() without the database. Pure.
 *
 * @param array $statement  erp_account_statement()
 * @param int   $held       the deposits' ledger position before the first day
 * @param array $set        what was set against invoices in the period; an
 *                          amount below 0 was taken back from one
 * @param array $parts      erp_held_deposit_differences()
 * @return array
 */
function erp_held_deposit_statement_split($statement, $held, $set, $parts = array())
{
    $money = array();
    $deposits = array();

    foreach ($statement['rows'] as $row) {
        if ((int) ($row['held_deposit'] ?? 0) > 0) {
            $deposits[] = $row;
        } else {
            $money[] = $row;
        }
    }

    if (!$deposits && !$set && !$parts && ((int) $held === 0)) {
        return $statement;
    }

    list($money, $differences) = erp_held_deposit_differences_split($money, $parts);
    $deposits = array_merge($deposits, $differences);

    foreach ($set as $row) {
        $is_payment = ((string) $row['doc_type'] === 'payment');

        // Taken back, the money goes the other way: no amount below 0 is shown.
        if ((int) $row['amount'] < 0) {
            $words = $is_payment ? 'Deposit of payment #{var:1} taken back from invoice {var:2}' : 'Deposit of receipt #{var:1} taken back from invoice {var:2}';
            $row = array(
                'direction' => ((string) $row['direction'] === 'debit') ? 'credit' : 'debit',
                'amount' => -(int) $row['amount'],
                'amount_base' => -(int) $row['amount_base'],
            ) + $row;
        } else {
            $words = $is_payment ? 'Deposit of payment #{var:1} set against invoice {var:2}' : 'Deposit of receipt #{var:1} set against invoice {var:2}';
        }

        $row['description'] = lang(array('string' => $words, 'vars' => array((int) $row['doc_id'], (string) $row['full_number'])));
        $row['doc_type'] = 'deposit_set';
        $money[] = $row;
        $deposits[] = array('direction' => ((string) $row['direction'] === 'debit') ? 'credit' : 'debit') + $row;
    }

    // By day, and on one day in the order they were read.
    $by_day = function (array $rows) {
        $order = array_keys($rows);
        array_multisort(array_column($rows, 'doc_date'), SORT_ASC, SORT_STRING, $order, SORT_ASC, $rows);

        return $rows;
    };

    $running = (int) $statement['opening'] - (int) $held;
    $result = array('opening' => $running, 'rows' => array(), 'closing' => (int) $statement['closing']);
    $add = function (array $row) use (&$running, &$result) {
        $running += ((string) $row['direction'] === 'debit') ? (int) $row['amount_base'] : -(int) $row['amount_base'];
        $result['rows'][] = array('running_balance' => $running) + $row;
    };

    foreach ($by_day($money) as $row) {
        $add($row);
    }

    $result['owed'] = $running;
    $result['rows'][] = array('heading' => true, 'running_balance' => $running, 'doc_date' => '', 'direction' => '', 'amount' => 0, 'amount_base' => 0, 'currency' => '', 'doc_type' => '', 'doc_id' => 0,
        'description' => ($running >= 0) ? lang('Total owed, without the deposits') : lang('Balance without the deposits'));

    if ((int) $held !== 0) {
        $running += (int) $held;
        $result['rows'][] = array('heading' => true, 'running_balance' => $running, 'doc_date' => '', 'direction' => '', 'amount' => 0, 'amount_base' => 0, 'currency' => '', 'doc_type' => '', 'doc_id' => 0,
            'description' => lang('Deposits held before this period'));
    }

    foreach ($by_day($deposits) as $row) {
        $add($row);
    }

    return $result;
}

/* ---------------------------------------------------------------- refusals */

/**
 * Why a receipt being written cannot carry the mark, or ''.
 *
 * @param array $data  as erp_post_receipt()
 * @return string
 */
function erp_held_deposit_post_refusal($data)
{
    if (empty($data['held_deposit'])) {
        return '';
    }

    if (!erp_held_deposit_ready()) {
        return lang('A deposit can be marked once the site has been updated.');
    }

    if ((int) ($data['invoice_id'] ?? 0) > 0) {
        return lang('A deposit to be given back pays no invoice: leave the invoice out, or do not mark the money as a deposit.');
    }

    return ((int) ($data['order_id'] ?? 0) > 0) ? lang('Money taken for an order pays that order\'s invoice; it is not held as a deposit.') : '';
}

/**
 * Why the money of a movement goes on no document, or ''. A deposit goes on
 * one only by erp_held_deposit_set_against().
 *
 * @param array $txn          the whole erp_account_transactions row
 * @param bool  $from_deposit asked by that step
 * @return string
 */
function erp_held_deposit_allocation_refusal($txn, $from_deposit = false)
{
    $mark = (int) ($txn['held_deposit'] ?? 0);

    if ($mark === 2) {
        return lang('This movement gives a deposit back; it pays no invoice.');
    }

    if (($mark === 1) && !$from_deposit) {
        return lang('This money is held as a deposit to be given back. On its own screen it can be given back or set against a document.');
    }

    return (($mark === 0) && $from_deposit) ? lang('This money is not held as a deposit.') : '';
}

/**
 * Why a deposit cannot be cancelled, or '': a part of it went back, and that
 * movement would then give back money that never came.
 *
 * @param int $cash_id  the deposit's till row
 * @return string
 */
function erp_held_deposit_cancel_refusal($cash_id)
{
    $given = erp_held_deposit_ready() ? erp_held_deposit_given($cash_id) : array();

    return $given
        ? lang(array('string' => 'A part of this deposit was given back by movement #{var:1}. Cancel that one first.', 'vars' => (int) $given[0]['id']))
        : '';
}

/**
 * Why the mark of a receipt already written cannot be changed, or ''.
 *
 * @param array $receipt  erp_receipt()
 * @param bool  $on       put it on, or take it off
 * @return string
 */
function erp_held_deposit_mark_refusal($receipt, $on)
{
    if (!erp_held_deposit_ready()) {
        return lang('A deposit can be marked once the site has been updated.');
    }

    if (($refusal = erp_receipt_cancelled_refusal($receipt)) !== '') {
        return $refusal;
    }

    if (($refusal = erp_cheque_allocation_refusal(erp_cheque_for_cash((int) $receipt['id']))) !== '') {
        return $refusal;
    }

    $state = erp_held_deposit_state($receipt);

    if (((int) $receipt['ledger_id'] <= 0) || ($state['mark'] === 2)) {
        return lang('This movement gives a deposit back; it is no deposit itself.');
    }

    if ($on && (($refusal = erp_held_deposit_post_refusal(array('held_deposit' => 1, 'order_id' => $receipt['order_id'] ?? 0))) !== '')) {
        return $refusal;
    }

    if (erp_txn_settlements((int) $receipt['ledger_id'])) {
        return lang('A document has already taken money of this movement, so it can no longer be marked or unmarked. Remove the allocation first.');
    }

    return $state['given'] ? lang('A part of this deposit was given back, so it stays marked.') : '';
}

/* ------------------------------------------------------------------- steps */

/**
 * Puts the mark on an older receipt or payment, or takes it off. No money
 * moves; the site log keeps who did it.
 *
 * It leaves one position of the account for the other, so a difference that
 * counted it goes, and the commit settles both (erp_fx_positions()).
 *
 * @param int  $cash_id
 * @param bool $on
 * @param int  $created_by
 * @return array  success, error
 */
function erp_held_deposit_mark($cash_id, $on, $created_by = 0)
{
    $receipt = erp_receipt((int) $cash_id);
    $locked = erp_held_deposit_begin($receipt, array());

    if ($locked !== '') {
        return array('success' => false, 'error' => $locked);
    }

    $error = erp_held_deposit_mark_refusal(erp_receipt((int) $cash_id), $on);

    if (($error === '') && (!erp_fx_positions_mark((int) $receipt['ledger_id'], $on, $created_by) || !erp_tx_commit())) {
        $error = (erp_db_error() !== '') ? erp_db_error() : lang('The mark could not be saved.');
    }

    if ($error !== '') {
        erp_tx_rollback();

        return array('success' => false, 'error' => $error);
    }

    log_activity(pg_log_lang(array(
        'string' => $on ? 'erp movement (#{var:1}): {var:2} was marked as a deposit to be given back' : 'erp movement (#{var:1}): {var:2} is no longer marked as a deposit',
        'vars' => array((int) $receipt['id'], erp_money_out_currency((int) $receipt['amount'], (string) $receipt['currency'])),
    )));

    return array('success' => true, 'error' => '');
}

/**
 * Opens a step's transaction and takes its locks in erp_lock_rows()'s order:
 * the tills, the deposit's till row, the account. What is read after it is
 * what the steps it waited for have committed.
 *
 * @param array|null $receipt  erp_receipt()
 * @param int[]      $till_ids the other tills the step writes to
 * @return string  '' with the transaction open, else why there is none
 */
function erp_held_deposit_begin($receipt, array $till_ids)
{
    if (!is_array($receipt)) {
        return lang('The receipt could not be found.');
    }

    if (!erp_tx_begin()) {
        return erp_tx_error();
    }

    if (!erp_lock_rows('erp_cash_accounts', array_merge(array((int) $receipt['cash_account_id']), $till_ids))
        || !erp_lock_rows('erp_cash_transactions', array((int) $receipt['id']))
        || !erp_lock_rows('erp_accounts', array((int) $receipt['account_id']))) {
        $error = erp_db_error();
        erp_tx_rollback();

        return ($error !== '') ? $error : lang('The receipt could not be found.');
    }

    return '';
}

/**
 * Gives a deposit back, whole or in part: a customer's goes out of a till, one
 * left with a supplier comes into it. The movement is written by
 * erp_post_receipt(), so the period lock and the till's own rules hold.
 *
 * @param int   $cash_id  the deposit
 * @param array $data     amount (kurus), cash_account_id, doc_date (Y-m-d),
 *                        payment_method, description, created_by
 * @return array  success, cash_id of the movement written, error
 */
function erp_held_deposit_give_back($cash_id, $data)
{
    $fail = function ($message) {
        return array('success' => false, 'cash_id' => 0, 'error' => $message);
    };

    $receipt = erp_receipt((int) $cash_id);
    $amount = (int) ($data['amount'] ?? 0);
    $day = (string) ($data['doc_date'] ?? date('Y-m-d'));

    if (($error = erp_held_deposit_begin($receipt, array((int) ($data['cash_account_id'] ?? 0)))) !== '') {
        return $fail($error);
    }

    $is_customer = ((string) $receipt['doc_type'] === 'collection');
    $money = erp_money_out_currency($amount, (string) $receipt['currency']);
    $error = erp_held_deposit_give_back_refusal(erp_receipt((int) $cash_id), $amount, $day);
    $posted = array();

    if ($error === '') {
        $currency = strtoupper(trim((string) $receipt['currency']));
        $known = ($currency === erp_base_currency()) ? false : erp_fx_rate_for($currency, $day);
        $description = trim((string) ($data['description'] ?? ''));

        $posted = erp_post_receipt(array(
            'direction' => $is_customer ? 'payment' : 'collection',
            'account_id' => (int) $receipt['account_id'],
            'cash_account_id' => (int) ($data['cash_account_id'] ?? 0),
            'amount' => $amount,
            'doc_date' => $day,
            'currency' => $currency,
            'payment_method' => (string) ($data['payment_method'] ?? $receipt['payment_method']),
            'description' => mb_substr(($description !== '') ? $description : lang(array(
                'string' => $is_customer ? 'Deposit of receipt #{var:1} given back' : 'Deposit of payment #{var:1} given back',
                'vars' => (int) $receipt['id'],
            )), 0, 255),
            'created_by' => (int) ($data['created_by'] ?? 0),
            'closes_deposit' => true,
        ) + erp_auto_receipt_rate(array(
            'source' => ($currency === erp_base_currency()) ? 'base' : (string) $receipt['exchange_rate_source'],
            'rate' => (float) $receipt['exchange_rate'],
            'rate_date' => (string) $receipt['exchange_rate_date'],
        ), '', $day, $known));

        $error = empty($posted['success']) ? (string) $posted['error'] : '';

        if (($error === '') && !erp_held_deposit_tie((int) $posted['cash_id'], (int) $receipt['id'])) {
            $error = (erp_db_error() !== '') ? erp_db_error() : lang('The receipt was not saved.');
        }
    }

    if (($error === '') && !erp_tx_commit()) {
        $error = erp_db_error();
    }

    if ($error !== '') {
        erp_tx_rollback();

        return $fail($error);
    }

    log_activity(pg_log_lang(array(
        'string' => 'erp movement (#{var:1}): {var:2} of the deposit was given back, movement #{var:3}',
        'vars' => array((int) $receipt['id'], $money, (int) $posted['cash_id']),
    )));

    return array('success' => true, 'cash_id' => (int) $posted['cash_id'], 'error' => '');
}

/**
 * Why an amount of a deposit cannot be given back, or ''. The till, the period
 * lock and a date ahead are asked by erp_post_receipt_check().
 *
 * @param array|null $receipt  erp_receipt(), read under its lock
 * @param int        $amount
 * @param string     $day      Y-m-d
 * @return string
 */
function erp_held_deposit_give_back_refusal($receipt, $amount, $day)
{
    if (!is_array($receipt)) {
        return lang('The receipt could not be found.');
    }

    if (($refusal = erp_receipt_cancelled_refusal($receipt)) !== '') {
        return $refusal;
    }

    $state = erp_held_deposit_state($receipt);

    if ($state['mark'] !== 1) {
        return lang('This money is not held as a deposit.');
    }

    // A cheque the bank has not paid is no money yet: it goes back itself, and
    // a bounce would then return the same deposit a second time.
    $cheque = erp_cheque_for_cash((int) $receipt['id']);

    if (is_array($cheque) && in_array((string) $cheque['status'], array('portfolio', 'deposited', 'given', 'bounced'), true)) {
        return lang('This deposit is a cheque or note the bank has not paid; send it back on its own screen.');
    }

    if ((int) $amount <= 0) {
        return lang('Enter an amount greater than zero.');
    }

    if ((int) $amount > $state['left']) {
        return lang(array('string' => 'That is more than is still held of this deposit: {var:1}.', 'vars' => erp_money_out_currency($state['left'], (string) $receipt['currency'])));
    }

    return (strcmp((string) $day, (string) $receipt['doc_date']) < 0) ? lang('A deposit cannot be given back before the day it came in.') : '';
}

/**
 * Sets a part of a deposit against an open invoice of its account: damage, a
 * last rent. The invoice is covered from today, not from the day the deposit
 * came in: until now the money covered nothing. A part on an invoice that has
 * some of it already follows erp_settlement_write().
 *
 * @param int $cash_id
 * @param int $invoice_id
 * @param int $amount      kurus, on top of what the invoice has of it already
 * @param int $created_by
 * @return array  success, error
 */
function erp_held_deposit_set_against($cash_id, $invoice_id, $amount, $created_by = 0)
{
    $receipt = erp_receipt((int) $cash_id);

    if (!is_array($receipt)) {
        return array('success' => false, 'error' => lang('The receipt could not be found.'));
    }

    if ((int) $amount <= 0) {
        return array('success' => false, 'error' => lang('Enter an amount greater than zero.'));
    }

    $already = (int) db_value("SELECT " . pg_erp_settled_sql("e.account_txn_id = '" . (int) $receipt['ledger_id'] . "' AND e.invoice_id = '" . (int) $invoice_id . "'"));

    $result = erp_settlement_allocate(array(
        'invoice_id' => (int) $invoice_id,
        'account_txn_id' => (int) $receipt['ledger_id'],
        'amount' => (int) $amount + $already,
        'created_by' => (int) $created_by,
        'from_deposit' => true,
    ));

    if (empty($result['success'])) {
        return array('success' => false, 'error' => (string) $result['error']);
    }

    log_activity(pg_log_lang(array(
        'string' => 'erp movement (#{var:1}): {var:2} of the deposit was set against invoice ({var:3})',
        'vars' => array((int) $receipt['id'], erp_money_out_currency((int) $amount, (string) $receipt['currency']),
            (string) db_value("SELECT full_number FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1")),
    )));

    return array('success' => true, 'error' => '');
}
