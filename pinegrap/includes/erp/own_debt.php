<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the firm's own due debt to an account that is also its customer.
 *
 * A supplier who buys from the shop is owed for their purchase invoices. While
 * one of those is due and unpaid, they are not reminded of, or charged a late
 * payment fee for, as much of what they owe: the money they hold on the
 * account covers first (held_money.php), then these invoices, the one due
 * first before the next, each currency by itself. A purchase invoice that is
 * not due yet covers nothing. Nothing is allocated and no document changes.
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
 * What the firm owes on due purchase invoices to the accounts that have an
 * open sale, less what it has paid them without naming an invoice.
 *
 * @param array  $open_rows  erp_aging_invoices('', $as_of), both directions
 * @param string $as_of      Y-m-d
 * @return array  erp_own_debt_fold()
 */
function erp_own_debt($open_rows, $as_of)
{
    $sales = array();
    $due = array();

    foreach ($open_rows as $row) {
        if ((string) $row['direction'] === 'sales') {
            $sales[(int) $row['account_id']] = true;
        } elseif ((int) $row['days'] >= 0) {
            $due[(int) $row['account_id']] = true;
        }
    }

    $both = array_intersect_key($due, $sales);
    unset($both[0]);

    // Most shops have no such account, and the ledger is not read for them.
    if (!$both) {
        return array();
    }

    $rows = array_values(array_filter($open_rows, function ($row) use ($both) {
        return isset($both[(int) $row['account_id']]);
    }));

    return erp_own_debt_fold($rows, erp_aging_unallocated($rows, 'purchase', $as_of), erp_base_currency(), erp_fx_enabled());
}

/**
 * erp_own_debt() without the database. Pure.
 *
 * What the firm paid ahead is set against its purchase invoices first, the one
 * due first before the next: money sent is no debt.
 *
 * @param array  $open_rows  the one due first first
 * @param array  $paid_ahead erp_aging_unallocated() of the purchase side
 * @param string $base       erp_base_currency()
 * @param bool   $fx_on      erp_fx_enabled()
 * @return array  account id => currency => ['amount' => minor units due in it,
 *                'amount_base' => in the base currency, 'later' => what is not
 *                due yet, 'invoices' => [[id, number, amount], ...] the due
 *                ones]; only where something is due
 */
function erp_own_debt_fold($open_rows, $paid_ahead, $base, $fx_on)
{
    $debts = array();
    $ahead = array();
    $step = pg_currency_minor_step($base);

    foreach ($open_rows as $row) {
        if ((string) $row['direction'] !== 'purchase') {
            continue;
        }

        $account_id = (int) $row['account_id'];
        $code = erp_fx_money_currency($row, $fx_on);
        $code = ($code === '') ? $base : $code;
        $free = $ahead[$account_id][$code] ?? (int) ($paid_ahead[$account_id][$code]['amount'] ?? 0);
        $paid = min($free, (int) $row['open']);
        $left = (int) $row['open'] - $paid;
        $ahead[$account_id][$code] = $free - $paid;

        if ($left <= 0) {
            continue;
        }

        $debt = $debts[$account_id][$code] ?? array('amount' => 0, 'amount_base' => 0, 'later' => 0, 'invoices' => array());

        if ((int) $row['days'] < 0) {
            $debt['later'] += $left;
        } else {
            $debt['amount'] += $left;
            $debt['amount_base'] += ($paid === 0) ? (int) $row['open_base'] : erp_to_step($left, (int) $row['open_base'] / (int) $row['open'], $step);
            $debt['invoices'][] = array('id' => (int) $row['id'], 'number' => (string) $row['full_number'], 'amount' => $left);
        }

        $debts[$account_id][$code] = $debt;
    }

    foreach ($debts as $account_id => $currencies) {
        $debts[$account_id] = array_filter($currencies, function ($debt) {
            return $debt['amount'] > 0;
        });
    }

    return array_filter($debts);
}

/**
 * A document's cover, taken from what the account has: its money first, then
 * the firm's due invoices in their order. Pure.
 *
 * @param int   $open   what the document asks for
 * @param array $cover  ['money' => minor units, 'invoices' => erp_own_debt_fold()'s];
 *                      what is taken goes off it
 * @return array  left => minor units, money => taken of the money, invoices =>
 *                [[id, number], ...] it was taken from
 */
function erp_own_debt_take($open, array &$cover)
{
    $money = min((int) $open, (int) $cover['money']);
    $cover['money'] -= $money;
    $left = (int) $open - $money;
    $from = array();

    foreach ($cover['invoices'] as $key => $invoice) {
        if ($left <= 0) {
            break;
        }

        $part = min($left, (int) $invoice['amount']);

        if ($part > 0) {
            $cover['invoices'][$key]['amount'] -= $part;
            $left -= $part;
            $from[] = array('id' => (int) $invoice['id'], 'number' => (string) $invoice['number']);
        }
    }

    return array('left' => $left, 'money' => $money, 'invoices' => $from);
}

/**
 * Two runs of days as one: on every day of either, both together. Pure.
 *
 * @param array $days   Y-m-d => currency => minor units, what stands until the
 *                      next day named (erp_held_money_days())
 * @param array $other  the same
 * @return array  the same
 */
function erp_own_debt_days_added($days, $other)
{
    $both = array();
    $now = array(array(), array());
    $names = array_unique(array_merge(array_keys($days), array_keys($other)));
    sort($names);

    foreach ($names as $day) {
        $now = array($days[$day] ?? $now[0], $other[$day] ?? $now[1]);
        $both[$day] = $now[0];

        foreach ($now[1] as $code => $amount) {
            $both[$day][$code] = ($both[$day][$code] ?? 0) + $amount;
        }
    }

    return $both;
}

/**
 * An account's purchase invoices that were cancelled, for the days they stood:
 * one covered until it was cancelled, and nothing is charged afterwards for
 * those days.
 *
 * @param int    $account_id
 * @param string $as_of  Y-m-d
 * @return array  rows as erp_held_money_days() takes its documents, with
 *                direction 'gone', effective_due and gone_on
 */
function erp_own_debt_cancelled($account_id, $as_of)
{
    return (array) db_items("SELECT i.id, 'gone' AS direction, i.currency, i.exchange_rate, i.issue_date, i.grand_total, " . erp_aging_due_sql('i') . " AS effective_due, MAX(c.doc_date) AS gone_on
        FROM erp_invoices i
        INNER JOIN erp_account_transactions t ON t.doc_type = 'invoice' AND t.doc_id = i.id AND t.account_id = i.account_id
        INNER JOIN erp_account_transactions c ON c.doc_type = 'cancel' AND c.doc_id = i.id AND c.account_id = i.account_id AND c.direction <> t.direction AND c.amount = t.amount
        WHERE i.account_id = '" . (int) $account_id . "' AND i.direction = 'purchase' AND i.doc_type = 'invoice' AND i.status = 'cancelled'
          AND i.issue_date <= '" . escape($as_of) . "'
        GROUP BY i.id, i.currency, i.exchange_rate, i.issue_date, i.grand_total, effective_due");
}

/* ------------------------------------------------------------------- words */

/**
 * The firm's due debt as its own staff read it, one sentence a currency. Pure.
 *
 * @param array $debts  one account's, from erp_own_debt()
 * @return string[]  plain text
 */
function erp_own_debt_staff_texts($debts)
{
    $texts = array();

    foreach ($debts as $code => $debt) {
        $texts[] = lang(array(
            'string' => 'You owe this account {var:1} on due purchase invoices ({var:2}).',
            'vars' => array(erp_money_out_currency((int) $debt['amount'], (string) $code, false), implode(', ', array_column($debt['invoices'], 'number'))),
        ));
    }

    return $texts;
}
