<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the money an account holds that no invoice has taken yet, named on
 * an open invoice of that account.
 *
 * A deposit is recorded before there is an invoice, so nothing ties it to the
 * one issued later: the invoice asks for the whole amount while the account
 * already holds a part of it. This only reads and names; allocating stays a
 * person's step on the receipt's screen (erp_settlement_allocate()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

// How many receipts an invoice names at most; the rest is counted.
if (!defined('ERP_OPEN_DEPOSITS_SHOWN')) {
    define('ERP_OPEN_DEPOSITS_SHOWN', 5);
}

/**
 * The part of an account's money that no open invoice explains: what the
 * customer has paid beyond their invoices on a sale, what the shop has paid
 * the supplier beyond theirs on a purchase. Pure.
 *
 * The balance alone does not say it: a customer who owes 4,260 on an invoice
 * and left a deposit of 1,000 has a balance of 3,260, not a credit.
 *
 * @param int  $position      the ledger, debit less credit
 * @param int  $open_sales    open on the account's sales invoices
 * @param int  $open_purchase open on its purchase invoices
 * @param bool $is_sales      whose money is asked for
 * @return int  Kurus, never negative
 */
function erp_open_deposit_credit($position, $open_sales, $open_purchase, $is_sales)
{
    $credit = (int) $open_sales - (int) $open_purchase - (int) $position;

    return max(0, $is_sales ? $credit : -$credit);
}

/**
 * The receipts to name, with the part of each that is named, together never
 * more than the credit. Pure.
 *
 * Money given back is a movement of its own that no record ties to the
 * receipt it returns, so that receipt still reads as unallocated. One whose
 * left amount went the other way on the same day or later is therefore named
 * only when the others do not make up the credit; otherwise the newest first.
 *
 * @param array $receipts rows with id, doc_date and left_amount
 * @param array $returned the unallocated movements the other way, same keys
 * @param int   $credit   erp_open_deposit_credit()
 * @return array  the rows named, each with a 'named' amount
 */
function erp_open_deposit_pick(array $receipts, array $returned, $credit)
{
    $newest_first = function ($a, $b) {
        $by_date = strcmp((string) $b['doc_date'], (string) $a['doc_date']);

        return ($by_date !== 0) ? $by_date : ((int) $b['id'] - (int) $a['id']);
    };

    usort($receipts, $newest_first);
    usort($returned, $newest_first);

    // The receipts by their left amount, so an account with many of both is
    // not compared one by one.
    $by_amount = array();
    foreach ($receipts as $index => $receipt) {
        $by_amount[(int) $receipt['left_amount']][] = $index;
    }

    // The oldest return first, each to the newest receipt it can give back:
    // a receipt taken before one return was taken before the later ones too.
    $last = array();
    foreach (array_reverse($returned) as $return) {
        $amount = (int) $return['left_amount'];

        foreach (($by_amount[$amount] ?? array()) as $place => $index) {
            if (strcmp((string) $receipts[$index]['doc_date'], (string) $return['doc_date']) <= 0) {
                $last[$index] = true;
                unset($by_amount[$amount][$place]);
                break;
            }
        }
    }

    $ordered = array_merge(array_diff_key($receipts, $last), array_intersect_key($receipts, $last));
    $credit = (int) $credit;
    $named = array();

    foreach ($ordered as $receipt) {
        $share = min($credit, (int) $receipt['left_amount']);

        if ($share <= 0) {
            break;
        }

        $receipt['named'] = $share;
        $named[] = $receipt;
        $credit -= $share;
    }

    return $named;
}

/**
 * The condition that keeps the rows whose money is in one currency, as
 * erp_fx_money_currency() reads a row. Pure.
 *
 * @param string $alias    the table's alias
 * @param string $currency erp_fx_money_currency() of the invoice
 * @param string $base     erp_base_currency()
 * @param bool   $fx_on    erp_fx_enabled()
 * @return string
 */
function erp_open_deposit_currency_sql($alias, $currency, $base, $fx_on)
{
    $code = escape($currency);

    if ($fx_on) {
        return $alias . ".currency = '" . $code . "'";
    }

    return ($currency === $base)
        ? '(' . $alias . ".currency IN ('', '" . $code . "') OR " . $alias . '.exchange_rate = 1)'
        : '(' . $alias . ".currency = '" . $code . "' AND " . $alias . '.exchange_rate <> 1)';
}

/**
 * The receipts (on a purchase invoice the payments) with money left that the
 * account of an open invoice holds.
 *
 * Only money in the invoice's currency: a receipt in another one cannot close
 * it (erp_settlement_allocate()). A cancelled receipt is left out, and so are
 * both movements of a bounced cheque or note, which take no allocation.
 *
 * @param array $invoice id, account_id, direction, doc_type, status, currency,
 *                       exchange_rate, grand_total, paid_total
 * @return array  erp_open_deposit_pick()
 */
function erp_open_deposits($invoice)
{
    $account_id = (int) ($invoice['account_id'] ?? 0);

    if (($account_id <= 0) || (erp_invoice_open_amount($invoice) <= 0)) {
        return array();
    }

    $is_sales = ((string) $invoice['direction'] === 'sales');
    $currency = erp_fx_money_currency($invoice);
    $base = erp_base_currency();
    $fx_on = erp_fx_enabled();

    // An exchange difference squares the base value of a document in another
    // currency; it is nobody's money.
    $position = (int) db_value("SELECT COALESCE(SUM(IF(t.direction = 'debit', t.amount, -t.amount)), 0)
        FROM erp_account_transactions t
        WHERE t.account_id = '" . $account_id . "'
          AND t.kind <> 'fx_diff'
          AND " . erp_open_deposit_currency_sql('t', $currency, $base, $fx_on));

    $open = array('sales' => 0, 'purchase' => 0);
    foreach ((array) db_items("SELECT i.direction, SUM(GREATEST(0, i.grand_total - i.paid_total - COALESCE(
                (SELECT SUM(r.grand_total) FROM erp_invoices r
                    WHERE r.parent_invoice_id = i.id AND r.doc_type = 'return' AND r.status <> 'cancelled'), 0))) AS open_amount
        FROM erp_invoices i
        WHERE i.account_id = '" . $account_id . "'
          AND i.doc_type = 'invoice'
          AND i.status IN ('issued', 'partially_paid')
          AND " . erp_open_deposit_currency_sql('i', $currency, $base, $fx_on) . "
        GROUP BY i.direction") as $row) {
        $open[(string) $row['direction']] = (int) $row['open_amount'];
    }

    $credit = erp_open_deposit_credit($position, $open['sales'], $open['purchase'], $is_sales);

    if ($credit <= 0) {
        return array();
    }

    $bounced = erp_cheques_ready()
        ? " AND NOT EXISTS (SELECT 1 FROM erp_cheques q
                WHERE q.account_id = t.account_id AND q.status = 'bounced' AND t.doc_id IN (q.open_cash_id, q.close_cash_id))"
        : '';

    $rows = array('collection' => array(), 'payment' => array());
    foreach ((array) db_items("SELECT t.id, t.doc_type, t.doc_date, t.description, t.doc_id AS cash_id,
            t.amount - COALESCE((SELECT SUM(s.amount) FROM erp_settlements s WHERE s.account_txn_id = t.id), 0) AS left_amount
        FROM erp_account_transactions t
        WHERE t.account_id = '" . $account_id . "'
          AND t.doc_type IN ('collection', 'payment')
          AND " . erp_open_deposit_currency_sql('t', $currency, $base, $fx_on) . "
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions c WHERE c.doc_type = 'cancel' AND c.doc_id = t.doc_id)" . $bounced . "
        HAVING left_amount > 0") as $row) {
        $rows[(string) $row['doc_type']][] = $row;
    }

    return $is_sales
        ? erp_open_deposit_pick($rows['collection'], $rows['payment'], $credit)
        : erp_open_deposit_pick($rows['payment'], $rows['collection'], $credit);
}
