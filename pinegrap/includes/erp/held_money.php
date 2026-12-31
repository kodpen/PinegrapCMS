<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - money an account holds that no document has taken, said to the
 * account and set against the late payment fee.
 *
 * What counts as such money is erp_aging_unallocated() (aging.php) alone. Here
 * it is put beside the open documents of its own currency for My Invoices and
 * the reconciliation letter, and followed day by day for the late payment fee
 * (late_fee.php), which must not run on a debt the money already covered.
 * Nothing is allocated and nothing is written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(__DIR__ . '/own_debt.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

/**
 * The money one account holds on a day beside what its open documents ask
 * for, a row per currency that holds any. Pure.
 *
 * @param array  $open_rows    erp_aging_invoices('', $day) of the account
 * @param array  $unallocated  erp_aging_unallocated() of the same rows
 * @param int    $account_id
 * @param string $direction    'sales' or 'purchase'
 * @param string $base         erp_base_currency()
 * @param bool   $fx_on        erp_fx_enabled()
 * @param array  $own          erp_own_debt() of the account, for its sales side
 * @return array  [['currency' => string, 'held' => kurus, 'own' => kurus the
 *                firm owes it on due invoices, 'later' => kurus on those not
 *                due yet, 'open' => kurus (every open document of that
 *                currency), 'left' => kurus after both], ...]
 */
function erp_held_money_rows($open_rows, $unallocated, $account_id, $direction, $base, $fx_on, $own = array())
{
    $open = array();

    foreach ($open_rows as $row) {
        if (((int) $row['account_id'] === (int) $account_id) && ((string) $row['direction'] === (string) $direction)) {
            $code = erp_fx_money_currency($row, $fx_on);
            $code = ($code === '') ? $base : $code;
            $open[$code] = ($open[$code] ?? 0) + (int) $row['open'];
        }
    }

    $rows = array();
    $held = $unallocated[(int) $account_id] ?? array();
    // The firm's debt covers what is open, so it is no news in a currency
    // nothing is open in.
    $own = array_intersect_key($own, $open);

    foreach (array_keys($held + $own) as $code) {
        $money = (int) ($held[$code]['amount'] ?? 0);
        $debt = (int) ($own[$code]['amount'] ?? 0);
        $rows[] = array(
            'currency' => (string) $code,
            'held' => $money,
            'own' => $debt,
            'later' => (int) ($own[$code]['later'] ?? 0),
            'open' => (int) ($open[$code] ?? 0),
            'left' => max(0, (int) ($open[$code] ?? 0) - $money - $debt),
        );
    }

    return $rows;
}

/**
 * erp_held_money_rows() of one account on a day, its open opening lines among
 * the documents. Empty for an account with no open document of the direction:
 * nothing is asked of it.
 *
 * @param int    $account_id
 * @param string $as_of      Y-m-d
 * @param string $direction  'sales' or 'purchase'
 * @param array|null $open_rows  erp_aging_invoices('', $as_of) of the account when already read
 * @return array
 */
function erp_held_money($account_id, $as_of, $direction = 'sales', $open_rows = null)
{
    if ($open_rows === null) {
        $open_rows = erp_aging_invoices('', $as_of, array('account_id' => (int) $account_id));
    }

    // The money is measured against the open lines of the opening balance
    // too, so they are asked for with the invoices.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');
    $open_rows = erp_opening_lines_joined($open_rows, $as_of, array((int) $account_id));

    $own = ((string) $direction === 'sales') ? (erp_own_debt($open_rows, $as_of)[(int) $account_id] ?? array()) : array();

    return erp_held_money_rows($open_rows, erp_aging_unallocated($open_rows, $direction, $as_of), $account_id, $direction, erp_base_currency(), erp_fx_enabled(), $own);
}

/**
 * The money as the account reads it: one text per currency with the amount
 * held, what its open documents of that currency come to and what is left of
 * them after the money and after what the firm owes the account on due invoices
 * (own_debt.php); then, once, what the account can do about the money.
 *
 * @param array  $rows       erp_held_money()
 * @param string $direction  'sales' (a customer reads it) or 'purchase' (a supplier)
 * @return string[]  plain text
 */
function erp_held_money_texts($rows, $direction = 'sales')
{
    $texts = array();
    $asks = false;

    foreach ($rows as $row) {
        $supplier = ((string) $direction === 'purchase');
        $amounts = array();
        $asks = $asks || ((int) $row['held'] > 0);

        if ((int) ($row['own'] ?? 0) > 0) {
            $texts[] = erp_held_money_own_text($row);
            continue;
        }

        foreach (array('held', 'open', 'left') as $key) {
            $amounts[] = erp_money_out_currency((int) $row[$key], (string) $row['currency'], false);
        }

        if ((int) $row['open'] <= 0) {
            $texts[] = $supplier
                ? lang(array('string' => 'We have paid you {var:1} that is not yet matched to an invoice; none of your open invoices is in that currency.', 'vars' => $amounts[0]))
                : lang(array('string' => 'Your account holds {var:1} that is not yet matched to an invoice; none of your open invoices is in that currency.', 'vars' => $amounts[0]));
            continue;
        }

        $texts[] = $supplier
            ? lang(array('string' => 'We have paid you {var:1} that is not yet matched to an invoice. Your open invoices come to {var:2}; after this money {var:3} is left.', 'vars' => $amounts))
            : lang(array('string' => 'Your account holds {var:1} that is not yet matched to an invoice. Your open invoices come to {var:2}; after this money {var:3} is left to pay.', 'vars' => $amounts));
    }

    if ($asks) {
        $texts[] = erp_held_money_request($direction);
    }

    return $texts;
}

/**
 * A row in which the firm owes the account something due, as a customer reads
 * it: the sum alone, as their own books name the invoices. Pure.
 *
 * @param array $row  one of erp_held_money()
 * @return string  plain text
 */
function erp_held_money_own_text($row)
{
    $amount = function ($key) use ($row) {
        return erp_money_out_currency((int) $row[$key], (string) $row['currency'], false);
    };

    return ((int) $row['held'] > 0)
        ? lang(array('string' => 'Your account holds {var:1} that is not yet matched to an invoice, and we owe you {var:2} on your invoices that are due. Your open invoices come to {var:3}; after both {var:4} is left to pay.', 'vars' => array($amount('held'), $amount('own'), $amount('open'), $amount('left'))))
        : lang(array('string' => 'We owe you {var:1} on your invoices that are due. Your open invoices come to {var:2}; after our debt {var:3} is left to pay.', 'vars' => array($amount('own'), $amount('open'), $amount('left'))));
}

/**
 * What the account is asked to do about the money: a customer sent it and
 * knows what it is for; a supplier was sent it by the shop, and knows only
 * where they booked it. Pure.
 *
 * @param string $direction  'sales' or 'purchase'
 * @return string  plain text
 */
function erp_held_money_request($direction)
{
    return ((string) $direction === 'purchase')
        ? lang('Please let us know which of your invoices you have set this money against.')
        : lang('Please let us know what this money is for.');
}

/**
 * The money a customer account held at the end of each day it changed. Pure.
 *
 * On every day it is the amount erp_aging_unallocated() gives for that day,
 * worked out in one pass, as a fee can span years of movements.
 *
 * @param array  $moves    [[day, currency, at_par, position (debit less credit)], ...]
 * @param array  $docs     [[id, direction, currency, exchange_rate, issue_date, grand_total], ...]
 * @param array  $credits  what came off them: [[invoice_id, day, amount], ...]
 * @param string $base     erp_base_currency()
 * @param bool   $fx_on    erp_fx_enabled()
 * @return array  Y-m-d => currency => kurus, oldest day first; a day where
 *                nothing changed is left out
 */
function erp_held_money_days($moves, $docs, $credits, $base, $fx_on)
{
    return erp_held_money_day_sums($moves, $docs, $credits, $base, $fx_on)['held'];
}

/**
 * erp_held_money_days(), and beside it what the firm owed the account on due
 * purchase invoices at the end of each day (own_debt.php). Pure.
 *
 * @param array  $moves
 * @param array  $docs     a purchase with effective_due counts as the firm's
 *                         debt from that day; direction 'gone' is a cancelled
 *                         one, which is in no other sum
 * @param array  $credits
 * @param string $base
 * @param bool   $fx_on
 * @return array  held and own, each as erp_held_money_days()
 */
function erp_held_money_day_sums($moves, $docs, $credits, $base, $fx_on)
{
    $code_of = function ($row) use ($base, $fx_on) {
        $code = erp_fx_money_currency($row, $fx_on);

        return ($code === '') ? $base : $code;
    };

    $steps = array();
    $kinds = array();

    foreach ($docs as $doc) {
        $id = (int) $doc['id'];
        $side = in_array((string) $doc['direction'], array('purchase', 'gone'), true) ? (string) $doc['direction'] : 'sales';
        $kinds[$id] = array($code_of($doc), $side, (string) $doc['issue_date']);
        $steps[$kinds[$id][2]]['open'][] = array($id, (int) $doc['grand_total']);

        if (($side !== 'sales') && !empty($doc['effective_due'])) {
            $steps[max((string) $doc['effective_due'], $kinds[$id][2])]['due'][] = $id;
        }
    }

    foreach ($credits as $credit) {
        $id = (int) $credit['invoice_id'];

        // Money allocated to an invoice dated after it counts from the invoice's day.
        if (isset($kinds[$id])) {
            $steps[max((string) $credit['day'], $kinds[$id][2])]['open'][] = array($id, -(int) $credit['amount']);
        }
    }

    foreach ($moves as $move) {
        $code = $code_of(array('currency' => $move['currency'], 'exchange_rate' => ((int) $move['at_par'] === 1) ? 1 : 0));
        $steps[(string) $move['day']]['money'][] = array($code, (int) $move['position']);
    }

    ksort($steps);

    $left = array();
    $sums = array();
    $last = array();
    $days = array();
    $due = array();
    $own_last = array();
    $own_days = array();

    foreach ($steps as $day => $step) {
        foreach (($step['due'] ?? array()) as $id) {
            $due[$id] = $kinds[$id][0];
        }

        foreach (($step['money'] ?? array()) as $part) {
            $sums[$part[0]]['position'] = ($sums[$part[0]]['position'] ?? 0) + $part[1];
        }

        foreach (($step['open'] ?? array()) as $part) {
            list($code, $side) = $kinds[$part[0]];
            $before = max(0, $left[$part[0]] ?? 0);
            $left[$part[0]] = ($left[$part[0]] ?? 0) + $part[1];
            $sums[$code][$side] = ($sums[$code][$side] ?? 0) + max(0, $left[$part[0]]) - $before;
        }

        $held = array();

        foreach ($sums as $code => $sum) {
            // A currency without a movement holds no money, as in erp_aging_unallocated_fold().
            $amount = isset($sum['position'])
                ? erp_open_deposit_credit($sum['position'], $sum['sales'] ?? 0, $sum['purchase'] ?? 0, true)
                : 0;

            if ($amount > 0) {
                $held[$code] = $amount;
            }
        }

        if ($held != $last) {
            $days[$day] = $held;
            $last = $held;
        }

        $own = array();

        foreach ($due as $id => $code) {
            $own[$code] = ($own[$code] ?? 0) + max(0, $left[$id] ?? 0);
        }

        // What the firm had paid ahead is no debt.
        foreach ($own as $code => $amount) {
            $sum = $sums[$code] ?? array();
            $ahead = isset($sum['position']) ? erp_open_deposit_credit($sum['position'], $sum['sales'] ?? 0, $sum['purchase'] ?? 0, false) : 0;
            $own[$code] = max(0, $amount - $ahead);
        }

        $own = array_filter($own);

        if ($own != $own_last) {
            $own_days[$day] = $own;
            $own_last = $own;
        }
    }

    return array('held' => $days, 'own' => $own_days);
}

/**
 * What closes the invoices of paid orders (erp_overdue_unpaid_documents())
 * for the held money: their whole amount on the day the payment came. Money
 * on the account may be the receipt of that very order, so it is no money
 * left for another invoice. Of an exchange order's invoice it is the part its
 * buyer does not owe (erp_exchange_invoice_reductions()), and of an invoice
 * of several orders what the paid ones come to
 * (erp_overdue_shared_reductions()). Pure.
 *
 * @param array  $docs    documents with id, order_id, grand_total
 * @param array  $orders  erp_overdue_orders()
 * @param string $as_of   Y-m-d, the last day asked for
 * @param array  $credits what is booked on them: [[invoice_id, day, amount], ...],
 *                        a return invoice's with returned
 * @return array  [[invoice_id, day, amount], ...]
 */
function erp_held_money_paid_credits($docs, $orders, $as_of, $credits = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_exchange_money.php');
    $asked = erp_exchange_orders_asked($orders);
    $shared = erp_overdue_shared_orders($orders);
    $booked = array();

    if ($asked || $shared) {
        foreach ($credits as $credit) {
            $booked[(int) $credit['invoice_id']][] = array('date' => (string) $credit['day'], 'amount' => (int) $credit['amount'], 'returned' => !empty($credit['returned']));
        }
    }

    $paid_at = array_column((array) $orders, 'paid_at', 'id');
    $unpaid = array_column(erp_overdue_unpaid_documents($docs, $orders), 'id', 'id');
    $off = array();

    foreach ($docs as $doc) {
        if (((int) $doc['order_id'] <= 0) && isset($shared[(int) $doc['id']])) {
            foreach (erp_overdue_shared_reductions($shared[(int) $doc['id']], $booked[(int) $doc['id']] ?? array()) as $row) {
                if ($row['date'] <= (string) $as_of) {
                    $off[] = array('invoice_id' => $doc['id'], 'day' => $row['date'], 'amount' => $row['amount']);
                }
            }
        } elseif (!isset($unpaid[$doc['id']])) {
            $day = date('Y-m-d', (int) $paid_at[(int) $doc['order_id']]);

            if ($day <= (string) $as_of) {
                $off[] = array('invoice_id' => $doc['id'], 'day' => $day, 'amount' => (int) $doc['grand_total']);
            }
        } elseif (isset($asked[(int) $doc['order_id']])) {
            foreach (erp_exchange_invoice_reductions((int) $doc['grand_total'], $asked[(int) $doc['order_id']], date('Y-m-d', (int) $paid_at[(int) $doc['order_id']]), $booked[(int) $doc['id']] ?? array()) as $row) {
                if ($row['date'] <= (string) $as_of) {
                    $off[] = array('invoice_id' => $doc['id'], 'day' => $row['date'], 'amount' => $row['amount']);
                }
            }
        }
    }

    return $off;
}

/**
 * erp_held_money_days() of one account up to a day.
 *
 * A deposit to be given back (held_deposit.php) covers no day: its own row is
 * left out, and what was set against an invoice counts from that day on.
 *
 * An invoice or a return cancelled later is left out until the day it was
 * cancelled, as erp_aging_unallocated_sql() does: its entry is counted from
 * the day of its reversal, where the two come to nothing. A cancelled receipt
 * and a cheque that bounced are left out the same way: that money never came,
 * and matched to an invoice it would not have stopped the fee either. The
 * invoice of an order that is paid asks for nothing from the day its payment
 * came (erp_held_money_paid_credits()). Only there does a past day differ from
 * erp_aging_unallocated(), which gives the ledger as it stood.
 *
 * @param int    $account_id
 * @param string $as_of  Y-m-d
 * @return array
 */
function erp_held_money_history($account_id, $as_of)
{
    return erp_held_money_histories($account_id, $as_of)['held'];
}

/**
 * erp_held_money_history(), and the firm's own due debt on the same days. A
 * purchase invoice cancelled later was owed until then
 * (erp_own_debt_cancelled()).
 *
 * @param int    $account_id
 * @param string $as_of  Y-m-d
 * @return array  erp_held_money_day_sums()
 */
function erp_held_money_histories($account_id, $as_of)
{
    $account_id = (int) $account_id;
    $day = escape($as_of);

    $bounced = erp_cheques_ready()
        ? "COALESCE((SELECT MAX(b.doc_date) FROM erp_cheques q INNER JOIN erp_cash_transactions b ON b.id = q.close_cash_id
                    WHERE t.doc_type IN ('collection', 'payment') AND q.account_id = t.account_id AND q.status = 'bounced' AND q.open_cash_id = t.doc_id), t.doc_date)"
        : 't.doc_date';

    $set_against = erp_held_deposit_ready()
        ? " UNION ALL SELECT s.doc_date, t.currency, (t.exchange_rate = 1), IF(t.direction = 'debit', s.amount, -s.amount)
            FROM erp_settlements s INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id
            WHERE t.account_id = '" . $account_id . "' AND t.held_deposit > 0"
        : '';

    $moves = (array) db_items("SELECT m.day, m.currency, m.at_par, SUM(m.position) AS position FROM (
            SELECT GREATEST(t.doc_date, " . $bounced . ", COALESCE((SELECT MAX(x.doc_date) FROM erp_cash_transactions x
                    WHERE t.doc_type IN ('collection', 'payment', 'cash_rounding') AND x.doc_type = 'cancel' AND x.doc_id = t.doc_id), t.doc_date), COALESCE((SELECT MAX(c.doc_date) FROM erp_account_transactions c
                    INNER JOIN erp_invoices v ON v.id = c.doc_id AND v.status = 'cancelled'
                    WHERE t.kind IN ('invoice', 'return') AND c.account_id = t.account_id AND c.doc_type = 'cancel' AND c.doc_id = t.doc_id
                      AND c.direction <> t.direction AND c.amount = t.amount), t.doc_date)) AS day,
                t.currency, (t.exchange_rate = 1) AS at_par, IF(t.direction = 'debit', t.amount, -t.amount) AS position
            FROM erp_account_transactions t
            WHERE t.account_id = '" . $account_id . "' AND t.doc_date <= '" . $day . "' AND t.kind <> 'fx_diff'" . erp_held_deposit_ordinary_sql('t') . $set_against . ") m
        WHERE m.day <= '" . $day . "'
        GROUP BY m.day, m.currency, m.at_par");

    $docs = "FROM erp_invoices i WHERE i.account_id = '" . $account_id . "' AND i.doc_type = 'invoice'
        AND i.status NOT IN ('draft', 'cancelled') AND i.issue_date <= '" . $day . "'";

    $credits = array_merge(
        (array) db_items("SELECT s.invoice_id, s.doc_date AS day, SUM(s.amount) AS amount FROM "
            . pg_erp_settlement_days_sql("e.doc_date <= '" . $day . "' AND e.invoice_id IN (SELECT i.id " . $docs . ")") . " s
            GROUP BY s.invoice_id, s.doc_date"),
        (array) db_items("SELECT r.parent_invoice_id AS invoice_id, r.issue_date AS day, SUM(r.grand_total) AS amount, 1 AS returned FROM erp_invoices r
            WHERE r.doc_type = 'return' AND r.status <> 'cancelled' AND r.issue_date <= '" . $day . "'
              AND r.parent_invoice_id IN (SELECT i.id " . $docs . ")
            GROUP BY r.parent_invoice_id, r.issue_date")
    );

    $documents = (array) db_items("SELECT i.id, i.direction, i.currency, i.exchange_rate, i.issue_date, i.grand_total, i.order_id, " . erp_aging_due_sql('i') . " AS effective_due " . $docs);
    $gone = erp_own_debt_cancelled($account_id, $as_of);

    // A line of the opening balance is open from the day the books start until
    // money is put on it, as in erp_aging_unallocated().
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');
    $lines = erp_opening_lines_rows(" AND t.account_id = '" . $account_id . "'", $as_of);

    foreach ($lines as $line) {
        $documents[] = array('id' => -(int) $line['id'], 'direction' => ((string) $line['direction'] === 'credit') ? 'purchase' : 'sales', 'issue_date' => $line['doc_date'],
            'grand_total' => $line['amount'], 'order_id' => 0) + $line;
    }

    $credits = array_merge($credits, $lines ? (array) db_items("SELECT -CAST(s.opening_txn_id AS SIGNED) AS invoice_id, s.doc_date AS day, SUM(s.amount) AS amount FROM "
        . pg_erp_settlement_days_sql("e.doc_date <= '" . $day . "' AND e.opening_txn_id IN (" . implode(',', array_map('intval', array_column($lines, 'id'))) . ')') . " s
        GROUP BY s.opening_txn_id, s.doc_date") : array());

    foreach ($gone as $doc) {
        $credits[] = array('invoice_id' => $doc['id'], 'day' => $doc['gone_on'], 'amount' => $doc['grand_total']);
    }

    return erp_held_money_day_sums(
        $moves,
        array_merge($documents, $gone),
        array_merge($credits, erp_held_money_paid_credits($documents, erp_overdue_orders($documents), $as_of, $credits)),
        erp_base_currency(),
        erp_fx_enabled()
    );
}

/**
 * Invoices with the held money taken off them, for the late payment fee: on
 * every day the money of a currency covers the invoices of that currency, the
 * one due first before the next, and it is off an invoice from the day it came
 * in to the day it went elsewhere. Pure.
 *
 * What the money covers is added to the invoice's reductions, and given back
 * as a negative one when the money is gone or moves on to an older invoice.
 *
 * @param array  $invoices  as erp_late_fee_lines() takes them, the one due first
 *                          first, with currency and exchange_rate
 * @param array  $days      erp_held_money_days()
 * @param string $base      erp_base_currency()
 * @param bool   $fx_on     erp_fx_enabled()
 * @return array  the same invoices
 */
function erp_held_money_cover($invoices, $days, $base, $fx_on)
{
    if (!$days) {
        return $invoices;
    }

    $codes = array();
    $owed = array();
    $covered = array();
    $steps = array();

    foreach ($invoices as $key => $invoice) {
        $code = erp_fx_money_currency($invoice, $fx_on);
        $codes[$key] = ($code === '') ? $base : $code;
        $owed[$key] = (int) $invoice['grand_total'];
        $covered[$key] = 0;

        foreach ($invoice['reductions'] as $reduction) {
            $steps[(string) $reduction['date']][] = array($key, (int) $reduction['amount']);
        }
    }

    foreach (array_keys($days) as $day) {
        $steps[$day] = $steps[$day] ?? array();
    }

    ksort($steps);

    $held = array();

    foreach ($steps as $day => $step) {
        foreach ($step as $part) {
            $owed[$part[0]] -= $part[1];
        }

        $held = $days[$day] ?? $held;
        $left = $held;

        foreach ($codes as $key => $code) {
            $cover = min(max(0, $owed[$key]), $left[$code] ?? 0);

            if ($cover > 0) {
                $left[$code] -= $cover;
            }

            if ($cover !== $covered[$key]) {
                $invoices[$key]['reductions'][] = array('date' => (string) $day, 'amount' => $cover - $covered[$key]);
                $covered[$key] = $cover;
            }
        }
    }

    return $invoices;
}
