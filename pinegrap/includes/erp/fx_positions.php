<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the two positions an account has in a foreign currency.
 *
 * A deposit that is to be given back and an unpaid invoice of the same amount
 * cancel out in the currency, and both are still open. So the deposits with
 * what was given back of them are one position ('held'), and the ordinary
 * rows with what documents took of the deposits, at the rate the deposit was
 * taken at, are the other ('own'). Each has its exchange difference written
 * when it comes to zero by itself.
 *
 * What an account at zero is written, by doc_type:
 * - fx_square: every movement in the currency; an account without a deposit
 *   in it, and the rows from before the two were told apart;
 * - fx_square_own: the ordinary position of an account with deposits;
 * - fx_square_held: the deposits' position.
 *
 * An fx_square written while a deposit was held counted two open positions as
 * one closed (erp_fx_square_mixed()). It is turned round by a row of its own,
 * at the account's next movement or on request, and never edited.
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
require_once(__DIR__ . '/held_deposit.php');

/**
 * Where an account stands in one foreign currency, as its two positions: the
 * one place that says whether it is at zero.
 *
 * @param int    $account_id
 * @param string $currency
 * @param bool   $home  the account is kept in the home currency
 * @return array 'own' => erp_fx_square_position()'s figures; 'held' => the
 *               same of the deposits, null on an account without one
 */
function erp_fx_positions($account_id, $currency, $home = false)
{
    $all = erp_fx_square_position($account_id, $currency, array(), $home);

    if (!erp_held_deposit_on($account_id, $currency)) {
        return array('own' => $all, 'held' => null);
    }

    $held = erp_held_deposit_in_currency($account_id, $currency, erp_fx_square_rows($currency, $home));
    $last = db_item("SELECT COALESCE(MAX(t.id), 0) AS last_id, COALESCE(MAX(t.doc_date), '') AS last_date
        FROM erp_account_transactions t
        WHERE t.account_id = '" . (int) $account_id . "' AND " . erp_fx_square_rows($currency, $home) . " AND t.held_deposit = 0");

    // A document that took a part moved both on that day.
    return array(
        'own' => array(
            'amount' => $all['amount'] - $held['amount'],
            'base' => $all['base'] - $held['base'],
            'last_id' => (int) ($last['last_id'] ?? 0),
            'last_date' => max((string) ($last['last_date'] ?? ''), $held['taken_date']),
        ),
        'held' => array(
            'amount' => $held['amount'],
            'base' => $held['base'],
            'last_id' => $held['last_id'],
            'last_date' => max($held['last_date'], $held['taken_date']),
        ),
    );
}

/**
 * The positions of an account that are at zero in a currency and still carry
 * something for it in the home currency.
 *
 * @param array $positions  erp_fx_positions()
 * @return array  'own' and 'held', those alone
 */
function erp_fx_positions_left(array $positions)
{
    return array_filter($positions, function ($position) {
        return is_array($position) && ($position['amount'] === 0) && ($position['base'] !== 0) && ($position['last_id'] > 0);
    });
}

/**
 * The doc_type a position's difference is written under.
 *
 * @param string $which      own | held
 * @param array  $positions  erp_fx_positions()
 * @return string
 */
function erp_fx_position_type($which, array $positions)
{
    return ($positions['held'] === null) ? 'fx_square' : 'fx_square_' . $which;
}

/**
 * Notes that both positions of an account moved with no ledger row written: a
 * document took a part of a deposit or gave one back, or a movement became a
 * deposit or stopped being one. The commit settles them
 * (erp_fx_square_settle()).
 *
 * @param array $txn         the movement: account_id, currency, direction
 * @param int   $change      what the document has of it more than before, 0
 *                           for a mark
 * @param int   $made_at     when the allocation changed was made, unix time
 * @param bool  $in_place    its row was rewritten, so what is stored no longer
 *                           says what it was
 * @param int   $created_by
 * @return void
 */
function erp_fx_positions_moved($txn, $change, $made_at, $in_place, $created_by)
{
    $currency = strtoupper(trim((string) $txn['currency']));

    if (($currency === '') || ($currency === erp_base_currency())) {
        return;
    }

    $GLOBALS['_erp_tx_taken'][(int) $txn['account_id']][] = array(
        'currency' => $currency,
        // Above 0 for a debit, as the ledger counts it.
        'change' => ((string) $txn['direction'] === 'debit') ? (int) $change : -(int) $change,
        'released' => ((int) $change < 0),
        'made_at' => (int) $made_at,
        'in_place' => (bool) $in_place,
        'created_by' => (int) $created_by,
    );
}

/**
 * erp_fx_positions_moved() for a change of what a movement has on an invoice.
 *
 * @param int  $txn_id      erp_account_transactions.id
 * @param int  $change
 * @param int  $made_at
 * @param bool $in_place
 * @param int  $created_by
 * @return void
 */
function erp_fx_positions_allocated($txn_id, $change, $made_at, $in_place, $created_by)
{
    $txn = erp_held_deposit_ready()
        ? db_item("SELECT account_id, currency, direction FROM erp_account_transactions WHERE id = '" . (int) $txn_id . "' AND held_deposit = 1 LIMIT 1") : null;

    if (is_array($txn) && $txn) {
        erp_fx_positions_moved($txn, $change, $made_at, $in_place, $created_by);
    }
}

/**
 * The movements of one position in the order they came, each with the ledger
 * row it stands at: its own id, and for a part a document took of a deposit
 * the last row that was on the account by then.
 *
 * An allocation of an open day is rewritten in place, so what the posting
 * under way changed on one ($GLOBALS['_erp_tx_taken']) is put back here and
 * stands at the end.
 *
 * @param int    $account_id
 * @param string $currency
 * @param bool   $home
 * @return array rows with id, amount (above 0 for a debit), held (bool), taken
 *               (bool: a part a document took, which the ordinary position has
 *               with this sign and the deposits' with the other)
 */
function erp_fx_position_moves($account_id, $currency, $home)
{
    $account_id = (int) $account_id;
    $place = function ($made_at) use ($account_id) {
        return "(SELECT COALESCE(MAX(p.id), 0) FROM erp_account_transactions p WHERE p.account_id = '" . $account_id . "' AND p.created_at < " . $made_at . ")";
    };
    $moves = array();

    foreach ((array) db_items("SELECT t.id, IF(t.direction = 'debit', t.amount, -t.amount) AS amount, t.held_deposit FROM erp_account_transactions t
        WHERE t.account_id = '" . $account_id . "' AND " . erp_fx_square_rows($currency, $home) . "
        ORDER BY t.id ASC") as $row) {
        $moves[] = array('id' => (int) $row['id'], 'amount' => (int) $row['amount'], 'held' => ((int) $row['held_deposit'] > 0), 'taken' => false);
    }

    foreach ((array) db_items("SELECT s.id, IF(t.direction = 'debit', s.amount, -s.amount) AS amount, " . $place('s.created_at') . " AS place
        FROM " . pg_erp_settlement_days_sql("e.account_txn_id IN (SELECT d.id FROM erp_account_transactions d WHERE d.account_id = '" . $account_id . "' AND d.held_deposit = 1)") . " s
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id
        WHERE " . erp_fx_square_rows($currency, $home) . "
        ORDER BY s.id ASC") as $row) {
        $moves[] = array('id' => (int) $row['place'], 'amount' => (int) $row['amount'], 'held' => false, 'taken' => true);
    }

    foreach ((array) ($GLOBALS['_erp_tx_taken'][$account_id] ?? array()) as $taken) {
        if (($taken['currency'] === $currency) && $taken['in_place']) {
            $moves[] = array('id' => (int) db_value("SELECT " . $place("'" . $taken['made_at'] . "'")), 'amount' => -$taken['change'], 'held' => false, 'taken' => true);
            $moves[] = array('id' => PHP_INT_MAX, 'amount' => $taken['change'], 'held' => false, 'taken' => true);
        }
    }

    // On one row, the row itself first.
    $order = array_keys($moves);
    array_multisort(array_column($moves, 'id'), SORT_ASC, array_map('intval', array_column($moves, 'taken')), SORT_ASC, $order, SORT_ASC, $moves);

    return $moves;
}

/**
 * What one move adds to a position. Pure.
 *
 * @param array  $move   erp_fx_position_moves()
 * @param string $which  own | held
 * @return int
 */
function erp_fx_position_part($move, $which)
{
    if ($move['taken']) {
        return ($which === 'own') ? $move['amount'] : -$move['amount'];
    }

    return ($move['held'] === ($which === 'held')) ? $move['amount'] : 0;
}

/**
 * The standing difference of one position that counted a movement: the first
 * one written after it, unless the position was at zero in between. Pure.
 *
 * @param array  $moves    erp_fx_position_moves()
 * @param array  $squares  standing differences of the position: id, doc_id
 * @param string $which    own | held
 * @param int    $from     the ledger row the movement stands at
 * @param bool   $taken    the movement is a part a document took
 * @return int  the row the difference is keyed on, 0 for none
 */
function erp_fx_position_square_of(array $moves, array $squares, $which, $from, $taken = false)
{
    foreach ($squares as $square) {
        if ((int) $square['id'] <= (int) $from) {
            continue;
        }

        $sum = 0;

        foreach ($moves as $move) {
            if ($move['id'] >= (int) $square['id']) {
                break;
            }

            $sum += erp_fx_position_part($move, $which);

            // At zero before the row it is keyed on: the movement belongs to
            // that zero, which left nothing to write.
            if (($sum === 0) && ($move['id'] < (int) $square['doc_id'])
                && ($taken ? (($move['id'] > (int) $from) || (($move['id'] === (int) $from) && $move['taken'])) : ($move['id'] >= (int) $from))) {
                return 0;
            }
        }

        return (int) $square['doc_id'];
    }

    return 0;
}

/**
 * The differences of an account that stand, for one currency.
 *
 * @param int    $account_id
 * @param string $currency
 * @param string $doc_type
 * @return array rows with id, doc_id, doc_date, direction and amount_base, the oldest first
 */
function erp_fx_squares_standing($account_id, $currency, $doc_type)
{
    return (array) db_items("SELECT s.id, s.doc_id, s.doc_date, s.direction, s.amount_base FROM erp_account_transactions s
        WHERE s.account_id = '" . (int) $account_id . "' AND s.kind = 'fx_diff' AND s.doc_type = '" . escape($doc_type) . "'
          AND EXISTS (SELECT 1 FROM erp_account_transactions k WHERE k.id = s.doc_id AND k.currency = '" . escape($currency) . "')
          AND NOT EXISTS (SELECT 1 FROM erp_account_transactions c
              WHERE c.kind = 'fx_diff' AND c.doc_type = 'cancel' AND c.doc_id = s.id)
        ORDER BY s.id ASC");
}

/**
 * Takes back what one position was written, when a movement it counted leaves:
 * a cancelled row, a part a document gives back, a movement marked as a
 * deposit. Runs inside the caller's transaction.
 *
 * @param int    $account_id
 * @param string $currency
 * @param bool   $home
 * @param string $which       own | held
 * @param int    $from        the ledger row the movement stands at
 * @param bool   $taken       erp_fx_position_square_of()
 * @param int    $created_by
 * @param string $left        erp_fx_reverse_entries()
 * @return bool
 */
function erp_fx_position_withdraw($account_id, $currency, $home, $which, $from, $taken, $created_by, $left = '')
{
    $type = 'fx_square_' . $which;
    $squares = array_filter(erp_fx_squares_standing($account_id, $currency, $type), function ($square) use ($from) {
        return (int) $square['id'] > (int) $from;
    });

    if (!$squares) {
        return true;
    }

    $key = erp_fx_position_square_of(erp_fx_position_moves($account_id, $currency, $home), $squares, $which, $from, $taken);

    return ($key === 0) || erp_fx_square_take_back($account_id, $currency, $type, $key, $created_by, $left);
}

/**
 * erp_fx_position_withdraw() for every part a document gave back in the
 * posting under way.
 *
 * @param int    $account_id
 * @param string $currency
 * @param bool   $home
 * @param string $left
 * @return bool
 */
function erp_fx_positions_released($account_id, $currency, $home, $left = '')
{
    foreach ((array) ($GLOBALS['_erp_tx_taken'][(int) $account_id] ?? array()) as $taken) {
        if (($taken['currency'] !== $currency) || !$taken['released']) {
            continue;
        }

        $from = (int) db_value("SELECT COALESCE(MAX(p.id), 0) FROM erp_account_transactions p
            WHERE p.account_id = '" . (int) $account_id . "' AND p.created_at < '" . (int) $taken['made_at'] . "'");

        if (!erp_fx_position_withdraw($account_id, $currency, $home, 'own', $from, true, $taken['created_by'], $left)) {
            return false;
        }
    }

    return true;
}

/**
 * The differences written while a deposit was still held and the ordinary
 * movements were open the other way: the currency was at zero, neither
 * position was. One is no longer named once both came to zero together: what
 * was written by then counts all of it.
 *
 * @param int    $account_id
 * @param string $currency  '' for every foreign currency of the account
 * @return array currency => rows of erp_fx_squares_standing()
 */
function erp_fx_square_mixed($account_id, $currency = '')
{
    if (!erp_held_deposit_ready()) {
        return array();
    }

    $account_id = (int) $account_id;
    $home = null;
    $mixed = array();

    // Asked at every posting: an account without a deposit ends here.
    foreach ((array) db_items("SELECT DISTINCT h.currency FROM erp_account_transactions h
        WHERE h.account_id = '" . $account_id . "' AND h.held_deposit = 1 AND h.currency NOT IN ('" . escape(erp_base_currency()) . "', '')
          AND EXISTS (SELECT 1 FROM erp_account_transactions s WHERE s.account_id = h.account_id AND s.kind = 'fx_diff' AND s.doc_type = 'fx_square' AND s.id > h.id)") as $row) {
        $code = strtoupper((string) $row['currency']);

        if (($currency !== '') && ($code !== $currency)) {
            continue;
        }

        $squares = erp_fx_squares_standing($account_id, $code, 'fx_square');

        if (!$squares) {
            continue;
        }

        if ($home === null) {
            $home = in_array(strtoupper(trim((string) db_value("SELECT currency FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1"))), array('', erp_base_currency()), true);
        }

        $squares = erp_fx_square_mixed_of(erp_fx_position_moves($account_id, $code, $home), $squares);

        if ($squares) {
            $mixed[$code] = $squares;
        }
    }

    return $mixed;
}

/**
 * erp_fx_square_mixed() from what was read. Pure.
 *
 * @param array $moves    erp_fx_position_moves()
 * @param array $squares  erp_fx_squares_standing() of fx_square
 * @return array those of them that are
 */
function erp_fx_square_mixed_of(array $moves, array $squares)
{
    $mixed = array();
    $at = 0;
    $own = 0;
    $held = 0;

    foreach ($squares as $square) {
        for (; ($at < count($moves)) && ($moves[$at]['id'] < (int) $square['id']); $at++) {
            $own += erp_fx_position_part($moves[$at], 'own');
            $held += erp_fx_position_part($moves[$at], 'held');

            if (($own === 0) && ($held === 0)) {
                $mixed = array();
            }
        }

        if ($held !== 0) {
            $mixed[] = $square;
        }
    }

    for (; $at < count($moves); $at++) {
        $own += erp_fx_position_part($moves[$at], 'own');
        $held += erp_fx_position_part($moves[$at], 'held');

        if (($own === 0) && ($held === 0)) {
            return array();
        }
    }

    return $mixed;
}

/**
 * Turns those differences round, each by a row of its own on its own day, the
 * first open day when that one is locked. Runs inside the caller's transaction.
 *
 * @param int    $account_id
 * @param string $currency
 * @param array  $squares     erp_fx_square_mixed() of the currency
 * @param int    $created_by
 * @return bool
 */
function erp_fx_square_unmix($account_id, $currency, array $squares, $created_by)
{
    foreach ($squares as $square) {
        if (!erp_fx_square_take_back($account_id, $currency, 'fx_square', (int) $square['doc_id'], $created_by, '')) {
            return false;
        }
    }

    return true;
}

/**
 * Marks a movement as a deposit or takes the mark off: a difference of the
 * position it leaves goes when it counted the movement. Runs inside the
 * caller's transaction.
 *
 * @param int  $txn_id      erp_account_transactions.id
 * @param bool $on
 * @param int  $created_by
 * @return bool
 */
function erp_fx_positions_mark($txn_id, $on, $created_by)
{
    $txn = db_item("SELECT t.id, t.account_id, t.currency, t.direction, a.currency AS own FROM erp_account_transactions t
        INNER JOIN erp_accounts a ON a.id = t.account_id WHERE t.id = '" . (int) $txn_id . "' LIMIT 1");

    if (!is_array($txn) || !$txn) {
        return false;
    }

    $currency = strtoupper(trim((string) $txn['currency']));
    $home = in_array(strtoupper(trim((string) $txn['own'])), array('', erp_base_currency()), true);

    if (($currency !== erp_base_currency()) && ($currency !== '')
        && !erp_fx_square_withdraw((int) $txn['account_id'], $currency, (int) $txn['id'], $created_by, $home)) {
        return false;
    }

    erp_fx_positions_moved($txn, 0, 0, false, $created_by);

    return erp_query("UPDATE erp_account_transactions SET held_deposit = '" . ($on ? 1 : 0) . "' WHERE id = '" . (int) $txn_id . "'") !== false;
}

/**
 * The last ledger row an account had when documents took parts of its deposits
 * for an invoice, 0 for none.
 *
 * @param int $invoice_id
 * @param int $account_id
 * @return int
 */
function erp_fx_position_taken_last($invoice_id, $account_id)
{
    return (int) db_value("SELECT MAX(p.id) FROM erp_account_transactions p WHERE p.account_id = '" . (int) $account_id . "'
        AND p.created_at < (SELECT MAX(s.created_at) FROM " . pg_erp_settlement_days_sql("e.invoice_id = '" . (int) $invoice_id . "'
            AND e.account_txn_id IN (SELECT d.id FROM erp_account_transactions d WHERE d.account_id = '" . (int) $account_id . "' AND d.held_deposit = 1)") . " s)");
}

/**
 * erp_fx_position_withdraw() for a ledger row, from the position it stands in.
 *
 * @param int    $account_id
 * @param string $currency
 * @param bool   $home
 * @param int    $row_id
 * @param int    $created_by
 * @param string $left        erp_fx_reverse_entries()
 * @return bool
 */
function erp_fx_position_withdraw_row($account_id, $currency, $home, $row_id, $created_by, $left = '')
{
    if (!erp_held_deposit_on($account_id, $currency)) {
        return true;
    }

    $held = ((int) db_value("SELECT held_deposit FROM erp_account_transactions WHERE id = '" . (int) $row_id . "' LIMIT 1") > 0);

    return erp_fx_position_withdraw($account_id, $currency, $home, $held ? 'held' : 'own', $row_id, false, $created_by, $left);
}

/**
 * Whether what a position at zero carries came from the posting under way,
 * which wrote no movement in the currency on it: without the posting's rows
 * nothing was left. An allocation taken off an invoice does that to the
 * ordinary position; the deposits' own moves only with a row or a part taken.
 *
 * @param int    $account_id
 * @param string $currency
 * @param string $which      own | held
 * @param array  $positions  erp_fx_positions()
 * @param bool   $home
 * @return bool
 */
function erp_fx_position_left_now($account_id, $currency, $which, array $positions, $home)
{
    $before = erp_fx_square_position($account_id, $currency, array_keys($GLOBALS['_erp_tx_moves'][$account_id] ?? array()), $home);

    return ($which === 'own') && (($before['base'] - (int) ($positions['held']['base'] ?? 0)) === 0);
}
