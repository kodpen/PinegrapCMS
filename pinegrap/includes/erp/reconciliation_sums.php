<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the sums the reconciliation letter asks the other side to agree to
 * while a deposit that is to be given back is held.
 *
 * Such a deposit pays nothing off, and in the other side's books it stands on
 * an account of its own. So what is owed without the deposits is one sum and
 * each deposit is another, in its own currency and never added to it; the
 * ledger's balance, which has them all in it, only explains.
 *
 * Loaded by what writes a letter or names its sums, not by the ERP's bootstrap.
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
 * An account's sums as of a date.
 *
 * @param int    $account_id
 * @param string $as_of    Y-m-d
 * @param array  $balance  erp_reconciliation_balance() of that date
 * @return array|null  null while no deposit is held; else owed, the balance
 *                     without the deposits in the shape of $balance, and
 *                     deposits [[direction 'sales' (we hold it) or 'purchase'
 *                     (they hold it), currency, amount (minor units)], ...]
 */
function erp_reconciliation_sums($account_id, $as_of, $balance)
{
    $deposits = array();

    foreach (array('sales', 'purchase') as $direction) {
        foreach (erp_held_deposit_amounts($account_id, $direction, $as_of) as $code => $amount) {
            $deposits[] = array('direction' => $direction, 'currency' => (string) $code, 'amount' => (int) $amount);
        }
    }

    if (!$deposits) {
        return null;
    }

    $owed = $balance;
    $owed['base'] -= erp_held_deposit_position($account_id, '', $as_of);

    if (($balance['currency'] === '') || ($balance['currency'] === erp_base_currency())) {
        $owed['fc'] = $owed['base'];
    } else {
        $owed['fc'] -= erp_held_deposit_position($account_id, $balance['currency'], $as_of);
        $owed['other'] -= erp_reconciliation_other_deposits($account_id, $as_of, $balance['currency']);
    }

    return array('owed' => $owed, 'deposits' => $deposits);
}

/**
 * The deposits' part of erp_reconciliation_balance()'s 'other': their rows in
 * any currency but the account's, less what documents took, at the rates they
 * were booked at.
 *
 * @param int    $account_id
 * @param string $as_of     Y-m-d
 * @param string $currency  the account's
 * @return int  debit less credit, base currency
 */
function erp_reconciliation_other_deposits($account_id, $as_of, $currency)
{
    return (int) db_value("SELECT COALESCE(SUM(IF(t.direction = 'debit', 1, -1) * (t.amount_base - " . erp_held_deposit_free_sql('t', $as_of, 'amount_base') . ")), 0)
        FROM erp_account_transactions t
        WHERE t.account_id = '" . (int) $account_id . "' AND t.held_deposit > 0 AND t.doc_date <= '" . escape($as_of) . "' AND t.currency <> '" . escape($currency) . "'");
}

/**
 * erp_held_deposit_amounts() of one direction, out of the sums. Pure.
 *
 * @param array|null $sums       erp_reconciliation_sums()
 * @param string     $direction  'sales' or 'purchase'
 * @return array  currency => minor units
 */
function erp_reconciliation_sums_held($sums, $direction)
{
    $amounts = array();

    foreach (($sums['deposits'] ?? array()) as $deposit) {
        if ($deposit['direction'] === $direction) {
            $amounts[$deposit['currency']] = $deposit['amount'];
        }
    }

    return $amounts;
}

/**
 * The sums as the letter lists them, the debt first. Each is asked for by
 * itself and has its own place in the reply.
 *
 * @param array $sums     erp_reconciliation_sums()
 * @param bool  $show_fc  the account is kept in another currency
 * @return array  rows with name, amount, amount_fc and side, all text
 */
function erp_reconciliation_sum_rows($sums, $show_fc)
{
    $owed = $sums['owed'];
    $rows = array(array(
        'name' => lang('Without the deposits:'),
        'amount' => erp_money_out(abs($owed['base']), false),
        'amount_fc' => $show_fc ? erp_reconciliation_fc_figure($owed['fc'], $owed['base'], $owed['currency']) : '',
        'side' => ($owed['base'] > 0) ? lang('Debit') : (($owed['base'] < 0) ? lang('Credit') : ''),
    ));

    foreach ($sums['deposits'] as $deposit) {
        $rows[] = array(
            'name' => ($deposit['direction'] === 'purchase') ? lang('Deposit you hold for us:') : lang('Deposit we hold for you:'),
            'amount' => erp_money_out_currency($deposit['amount'], $deposit['currency'], false),
            'amount_fc' => '',
            'side' => '',
        );
    }

    return $rows;
}

/**
 * What the letter's balance sentence becomes: it is told without the deposits,
 * the deposits follow, and the ledger's balance comes last as their sum.
 *
 * @param string $owed_sentence  the sentences on what is owed
 * @param string $held_sentence  erp_reconciliation_held_sentence()
 * @param int    $balance_base   the ledger's balance
 * @param array  $sums           erp_reconciliation_sums()
 * @return string
 */
function erp_reconciliation_sums_sentence($owed_sentence, $held_sentence, $balance_base, $sums)
{
    $sentence = lang('Without the deposits:') . ' ' . $owed_sentence . ' ' . $held_sentence;

    if ((int) $sums['owed']['base'] !== (int) $balance_base) {
        $sentence .= ' ' . lang(array('string' => 'The closing balance of {var:1} is what is left when the deposits are counted too.', 'vars' => erp_money_out((int) $balance_base)));
    }

    return $sentence;
}

/**
 * The movements a letter has room for. The earliest are left out, each part by
 * itself: those before the total owed are in the opening balance, those of the
 * deposits in a line under it, so neither the total nor the deposits are lost.
 * The deposits take at most half of the room while the others need it. Pure
 * but for lang().
 *
 * @param array $rows  erp_held_deposit_statement()'s, with or without headings
 * @param int   $max   how many movements are listed
 * @return array  rows; folded and folded_deposits, how many were left out of
 *                each part; opening, the balance the list begins with, null
 *                when nothing was left out before the total owed
 */
function erp_reconciliation_fold(array $rows, $max)
{
    $before = array();
    $headings = array();
    $deposits = array();

    foreach ($rows as $row) {
        if (!empty($row['heading'])) {
            $headings[] = $row;
        } elseif ($headings) {
            $deposits[] = $row;
        } else {
            $before[] = $row;
        }
    }

    $room = min(count($deposits), max(intdiv((int) $max, 2), (int) $max - count($before)));
    $folded = max(0, count($before) - ((int) $max - $room));
    $folded_deposits = count($deposits) - $room;

    if ($folded_deposits > 0) {
        // Takes the place of the line of the deposits held before the period.
        $headings = array($headings[0], array(
            'description' => lang('Deposits held before the movements below'),
            'running_balance' => $deposits[$folded_deposits - 1]['running_balance'],
        ) + $headings[0]);
    }

    return array(
        'rows' => array_merge(array_slice($before, $folded), $headings, array_slice($deposits, $folded_deposits)),
        'folded' => $folded,
        'folded_deposits' => $folded_deposits,
        'opening' => ($folded > 0) ? (int) $before[$folded - 1]['running_balance'] : null,
    );
}
