<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the entry a rounded cash payment leaves.
 *
 * 257.84 is asked and 257.80 is in the drawer: the receipt is 257.80, as the
 * till holds, and the 0.04 is an entry of its own on the account (kind
 * writeoff, doc_type cash_rounding, doc_id the till movement), allocated to
 * the invoice, which is then paid in full. Rounded up, the receipt is the
 * larger one, only the amount asked is allocated and the entry takes the
 * rest off the account. The invoice and its tax do not change.
 *
 * It is no small remainder (includes/erp/remainder.php): nobody gave anything
 * up, so that limit is not asked, and Profit and loss names it apart. The
 * rules are in includes/fn/cash_rounding.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_rounding.php');

/**
 * The amount a cash movement stands for when it was rounded, or null when it
 * stands for itself.
 *
 * The caller names it (rounded_from: a part of a split payment, a refund), or
 * the cash is what the open amount of the sales invoice it closes rounds to,
 * so an invoice collected later in cash is settled the same way whoever
 * records it. A figure the rule does not give is no rounding and stays a part
 * payment.
 *
 * @param array  $data      as erp_post_receipt()
 * @param int    $open      what the named invoice is short of, 0 for none
 * @param string $currency  the money's
 * @return int|null
 */
function erp_cash_rounding_exact($data, $open, $currency)
{
    $amount = (int) ($data['amount'] ?? 0);

    if (((string) ($data['payment_method'] ?? 'cash') !== 'cash') || ($amount <= 0)) {
        return null;
    }

    $is_collection = (($data['direction'] ?? 'collection') === 'collection');

    foreach (array((int) ($data['rounded_from'] ?? 0), $is_collection ? (int) $open : 0) as $exact) {
        if (($exact > 0) && ($exact !== $amount) && (pg_cash_rounding($exact, $currency, !$is_collection) === $amount)) {
            return $exact;
        }
    }

    return null;
}

/**
 * Write the difference between a cash movement and the amount it stands for.
 * Runs inside the movement's transaction, under its locks.
 *
 * Its base value is what the two amounts differ by at the movement's rate, so
 * the invoice closes as an exact payment at that rate would close it.
 *
 * @param array $movement  account_id, doc_date, direction (collection, payment),
 *                         amount, amount_base, currency, exchange_rate, exchange_rate_date,
 *                         exchange_rate_source, created_by
 * @param int   $cash_id
 * @param int   $exact     erp_cash_rounding_exact()
 * @param array|null $invoice  id and grand_total_base of the invoice the money closes
 * @param int   $open      what that invoice is still short of after the movement
 * @return bool
 */
function erp_cash_rounding_post($movement, $cash_id, $exact, $invoice = null, $open = 0)
{
    $amount = (int) $movement['amount'];
    $exact = (int) $exact;
    $is_collection = ((string) $movement['direction'] === 'collection');
    $less = ($exact > $amount);
    $booked = array((int) $movement['amount_base'], (int) ($invoice['grand_total_base'] ?? 0));
    $value = function ($minor) use ($movement, $booked) {
        return ((string) $movement['currency'] === erp_base_currency()) ? $minor : erp_home_value($minor, (float) $movement['exchange_rate'], $booked);
    };
    $difference = abs($exact - $amount);
    $difference_base = abs($value($exact) - $value($amount));

    $txn_id = erp_account_post(array(
        // Less cash than asked: the entry stands with the money, else against it.
        'direction' => ($is_collection === $less) ? 'credit' : 'debit',
        'kind' => 'writeoff',
        'amount' => $difference,
        'amount_base' => $difference_base,
        'doc_type' => 'cash_rounding',
        'doc_id' => (int) $cash_id,
        'description' => lang(array('string' => $is_collection ? 'Cash rounding of receipt #{var:1}' : 'Cash rounding of payment #{var:1}', 'vars' => (int) $cash_id)),
    ) + $movement);

    if ($txn_id === false) {
        return false;
    }

    $settled = ($less && is_array($invoice)) ? min($difference, (int) $open) : 0;

    if (($settled > 0) && !erp_settle(array(
        'invoice_id' => (int) $invoice['id'],
        'account_txn_id' => $txn_id,
        'account_id' => (int) $movement['account_id'],
        'amount' => $settled,
        'amount_base' => ($settled === $difference) ? $difference_base : $value($settled),
        'doc_date' => (string) $movement['doc_date'],
        'created_by' => (int) $movement['created_by'],
    ))) {
        return false;
    }

    log_activity(pg_staff_lang(function () use ($is_collection, $cash_id, $amount, $exact, $movement) {
        return lang(array(
            'string' => $is_collection
                ? 'erp receipt (#{var:1}): {var:2} was taken in cash for {var:3} (cash rounding)'
                : 'erp payment (#{var:1}): {var:2} was given in cash for {var:3} (cash rounding)',
            'vars' => array((int) $cash_id, erp_money_out_currency($amount, (string) $movement['currency']), erp_money_out_currency($exact, (string) $movement['currency'])),
        ));
    }));

    return true;
}

/**
 * Turn the rounding of a movement round: its allocation goes and an opposite
 * entry is written today. True with nothing written when none stands. Runs
 * inside the caller's transaction.
 *
 * @param int $cash_id
 * @param int $created_by
 * @param int $invoice_id  only when it is allocated to this invoice; 0 for any
 * @return bool
 */
function erp_cash_rounding_take_back($cash_id, $created_by = 0, $invoice_id = 0)
{
    $cash_id = (int) $cash_id;
    $standing = pg_cash_rounding_of(array($cash_id))[$cash_id] ?? null;

    if ($standing === null) {
        return true;
    }

    $settled = (array) db_items("SELECT s.id, s.invoice_id, i.currency FROM " . pg_erp_settlements_sql("e.account_txn_id IN (SELECT t.id FROM erp_account_transactions t
            WHERE t.doc_type = 'cash_rounding' AND t.doc_id = '" . $cash_id . "')") . " s
        INNER JOIN erp_invoices i ON i.id = s.invoice_id");

    if (((int) $invoice_id > 0) && !in_array((int) $invoice_id, array_map('intval', array_column($settled, 'invoice_id')), true)) {
        return true;
    }

    foreach ($settled as $row) {
        if (!erp_lock_rows('erp_invoices', array((int) $row['invoice_id'])) || !erp_unsettle((int) $row['id'], (int) $created_by)
            || !erp_settlement_after_reopen((int) $row['invoice_id'], (string) $row['currency'], (int) $created_by, date('Y-m-d'))) {
            return false;
        }
    }

    $entry = db_item("SELECT * FROM erp_account_transactions WHERE doc_type = 'cash_rounding' AND doc_id = '" . $cash_id . "' ORDER BY id DESC LIMIT 1");

    return (erp_account_post(array(
        'account_id' => (int) $entry['account_id'],
        'doc_date' => date('Y-m-d'),
        'kind' => 'writeoff',
        'direction' => ((string) $entry['direction'] === 'debit') ? 'credit' : 'debit',
        'amount' => (int) $entry['amount'],
        'currency' => (string) $entry['currency'],
        'exchange_rate' => (float) $entry['exchange_rate'],
        'exchange_rate_date' => (string) $entry['exchange_rate_date'],
        'exchange_rate_source' => (string) $entry['exchange_rate_source'],
        'amount_base' => (int) $entry['amount_base'],
        'doc_type' => 'cash_rounding',
        'doc_id' => $cash_id,
        'reverses' => (int) $entry['id'],
        'description' => lang(array('string' => 'Cash rounding of #{var:1} taken back', 'vars' => $cash_id)),
        'created_by' => (int) $created_by,
    )) !== false) && erp_account_refresh_balance((int) $entry['account_id']);
}

/**
 * Rows of till movements with the amount each stands for in place of the cash
 * that moved, which stays in 'cash': what an order has had back is the 257.84
 * it was owed, not the 257.80 in coins.
 *
 * @param array $rows  each with id, amount, amount_base
 * @return array
 */
function erp_cash_rounding_exact_rows(array $rows)
{
    $rounded = pg_cash_rounding_of(array_column($rows, 'id'));

    foreach ($rows as $key => $row) {
        $difference = $rounded[(int) $row['id']] ?? array('amount' => 0, 'amount_base' => 0);
        $rows[$key]['cash'] = (int) $row['amount'];
        $rows[$key]['amount'] = (int) $row['amount'] + $difference['amount'];
        $rows[$key]['amount_base'] = (int) $row['amount_base'] + $difference['amount_base'];
    }

    return $rows;
}

/**
 * What cash rounding came to in a period by month, in the base currency,
 * above 0 a gain. One taken back counts on the day it was.
 *
 * @param string $from  Y-m-d
 * @param string $to    Y-m-d
 * @return array  'Y-m' => ['amount' => int, 'rows' => int]
 */
function erp_cash_rounding_by_month($from, $to)
{
    $months = array();

    foreach ((array) db_items("SELECT DATE_FORMAT(doc_date, '%Y-%m') AS month, COUNT(*) AS movements,
            SUM(CASE WHEN direction = 'debit' THEN amount_base ELSE -amount_base END) AS amount
        FROM erp_account_transactions
        WHERE doc_type = 'cash_rounding' AND doc_date BETWEEN '" . escape($from) . "' AND '" . escape($to) . "'
        GROUP BY DATE_FORMAT(doc_date, '%Y-%m')") as $row) {
        $months[(string) $row['month']] = array('amount' => (int) $row['amount'], 'rows' => (int) $row['movements']);
    }

    return $months;
}

/**
 * The cash rounding of a period as a sheet of the accountant's pack, one row
 * an entry, a loss below zero. Its total is the line of Profit and loss.
 *
 * @param string $from  Y-m-d
 * @param string $to    Y-m-d
 * @return array|null  null when the period has none
 */
function erp_cash_rounding_sheet($from, $to)
{
    $rows = array();

    foreach ((array) db_items("SELECT t.doc_date, t.doc_id, t.direction, t.amount, t.amount_base, t.currency, t.description, a.title
        FROM erp_account_transactions t
        LEFT JOIN erp_accounts a ON a.id = t.account_id
        WHERE t.doc_type = 'cash_rounding' AND t.doc_date BETWEEN '" . escape($from) . "' AND '" . escape($to) . "'
        ORDER BY t.doc_date ASC, t.id ASC") as $row) {
        $sign = ((string) $row['direction'] === 'debit') ? 1 : -1;
        $rows[] = array(
            array('t' => 'date', 'v' => (string) $row['doc_date']),
            (string) $row['title'],
            (string) $row['description'],
            $sign * (int) $row['amount'],
            strtoupper((string) $row['currency']),
            $sign * (int) $row['amount_base'],
        );
    }

    return empty($rows) ? null : array('title' => lang('Cash rounding'), 'columns' => array(
        array('label' => lang('Date'), 'type' => 'date', 'width' => 11),
        array('label' => lang('Account'), 'type' => 'text', 'width' => 30),
        array('label' => lang('Description'), 'type' => 'text', 'width' => 40),
        array('label' => lang('Amount'), 'type' => 'money', 'width' => 13),
        array('label' => lang('Currency'), 'type' => 'text', 'width' => 8),
        array('label' => lang(array('string' => 'Net ({var:1})', 'vars' => erp_base_currency())), 'type' => 'money', 'width' => 14),
    ), 'rows' => $rows);
}
