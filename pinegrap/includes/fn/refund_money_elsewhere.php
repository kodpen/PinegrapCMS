<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A refund of money that already pays another invoice.
 *
 * What a return left on its ERP invoice can be freed and allocated to a later
 * invoice of the account (includes/erp/over_allocated.php). The order still
 * reads as paid and not refunded, so its refund would give the same money a
 * second time. Every door that gives an order's money back asks
 * pg_refund_elsewhere() before anything moves: without a confirmation it is
 * refused with the invoices and the amounts, and the panel then asks once
 * more in its confirm dialog. A yes also takes the money off the other
 * invoice (includes/erp/refund_elsewhere.php), so it asks for it again; the
 * dialog's switch leaves the invoice as it is.
 *
 * A refund that came without the question, from the payment service or a
 * customer's own cancel, is read back by pg_refund_elsewhere_gone().
 *
 * With the ERP off nothing is asked and nothing is queried.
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

/* ------------------------------------------------------------- the figures */

/**
 * How much of a refund is money that stands elsewhere: what the refund takes
 * beyond the money that is still there for it. 100 paid and 40 put on another
 * invoice leave 60, so a refund of 60 is 0 and one of 70 is 10. Pure.
 *
 * @param int $paid      what was paid for the order
 * @param int $given     what went back already
 * @param int $elsewhere what of it stands on other invoices
 * @param int $amount    what this refund gives back
 * @return int minor units, never negative
 */
function pg_refund_elsewhere_part($paid, $given, $elsewhere, $amount)
{
    $elsewhere = max(0, (int) $elsewhere);
    $free = max(0, (int) $paid - max(0, (int) $given) - $elsewhere);

    return max(0, min($elsewhere, (int) $amount - $free));
}

/**
 * The part of a refund that stands on other invoices, from the rows read.
 *
 * Counted in the currency the money came in: the receipts' when all of them
 * share one, else the order's. An order of 100.00 EUR paid with 112.00 USD
 * is 112.00 there, and a refund of 50.00 EUR is 56.00.
 *
 * A receipt that no record ties to the order may pay several customers'
 * orders at once: what of it pays another invoice counts only as far as this
 * order's payment is no longer on the order's own invoice or unallocated.
 * Pure.
 *
 * @param array $receipts rows with currency, amount, amount_base, own (on the
 *                        order's invoices), foreign (true: recorded for
 *                        another order, so only 'own' is this order's) and
 *                        others (rows with settlement, id, full_number,
 *                        amount; the newest allocation first)
 * @param array $order    currency, rate (home units per unit, 0 not known),
 *                        total, refunded
 * @param array $payouts  payments recorded for the order in the ERP: currency,
 *                        amount, amount_base; rate, as in a receipt and in
 *                        $refund, is the order's currency's on the day the
 *                        money moved, the order's own where it is absent
 * @param array $refund   amount, currency, amount_base; payout true when it
 *                        is itself a payment recorded in the ERP, which may
 *                        be the record of a refund the order knows already;
 *                        gone true counts what went back already instead of
 *                        a new refund, with all true the whole payment
 * @return array amount, currency, invoices (rows with id, full_number, amount:
 *               what stands there), takes (the allocations the amount comes
 *               off: settlement, id, full_number, amount, currency, in the
 *               receipt's currency; pg_refund_elsewhere_read() adds doc_date,
 *               exchange_rate, payment_method and amount_base)
 */
function pg_refund_elsewhere_count(array $receipts, array $order, array $payouts, array $refund)
{
    $nothing = array('amount' => 0, 'currency' => (string) $order['currency'], 'invoices' => array(), 'takes' => array());
    $currencies = array_values(array_unique(array_column($receipts, 'currency')));

    if (empty($receipts) || ((int) $order['total'] <= 0)) {
        return $nothing;
    }

    $currency = (count($currencies) === 1) ? (string) $currencies[0] : (string) $order['currency'];
    $order_rate = (float) $order['rate'];
    $received = (int) array_sum(array_column($receipts, 'amount'));
    $received_base = (int) array_sum(array_column($receipts, 'amount_base'));

    // Units of $currency one unit of the order's is worth: what was really
    // taken for the order, and not less than the rates say, as a part of the
    // payment may have no receipt.
    $scale = 1.0;

    if ($currency !== (string) $order['currency']) {
        $scale = max($received / (int) $order['total'], (($received > 0) && ($received_base > 0)) ? $order_rate * $received / $received_base : 0.0);
    }

    $slack = 0;
    $in = function ($row) use ($currency, $order, $order_rate, $scale, $received, $received_base, &$slack) {
        if ((string) $row['currency'] === $currency) {
            return (int) $row['amount'];
        }

        if ((string) $row['currency'] === (string) $order['currency']) {
            return (int) round((int) $row['amount'] * $scale);
        }

        if ($currency === (string) $order['currency']) {
            $rate = ((float) ($row['rate'] ?? 0) > 0) ? (float) $row['rate'] : $order_rate;

            if ($rate <= 0) {
                return (int) $row['amount_base'];
            }

            $units = erp_fx_units_of_home($row['amount_base'], $rate, $currency);
            $slack += $units['slack'];

            return $units['amount'];
        }

        return ($received_base > 0) ? (int) round((int) $row['amount_base'] * $received / $received_base) : 0;
    };
    // A part of a receipt, at the receipt's own worth.
    $share = function ($receipt, $amount) use ($in) {
        return ((int) $receipt['amount'] > 0) ? (int) round($in($receipt) * (int) $amount / (int) $receipt['amount']) : 0;
    };

    $paid = (int) round((int) $order['total'] * $scale);
    $stays = 0;
    $others = array();

    foreach ($receipts as $receipt) {
        $stays += $share($receipt, (int) $receipt['own']);

        if (!empty($receipt['foreign'])) {
            continue;
        }

        $there = 0;

        foreach ($receipt['others'] as $other) {
            $there += (int) $other['amount'];
            $others[] = array(
                'id' => (int) $other['id'],
                'full_number' => (string) $other['full_number'],
                'amount' => $share($receipt, (int) $other['amount']),
                'settlement' => (int) ($other['settlement'] ?? 0),
                'stands' => (int) $other['amount'],
                'currency' => (string) $receipt['currency'],
            );
        }

        $stays += $share($receipt, max(0, (int) $receipt['amount'] - (int) $receipt['own'] - $there));
    }

    $elsewhere = min((int) array_sum(array_column($others, 'amount')), max(0, $paid - $stays));

    if ($elsewhere <= 0) {
        return $nothing;
    }

    $paid_out = 0;

    foreach ($payouts as $payout) {
        $paid_out += $in($payout);
    }

    // One refund is known to the order and to the ERP's tills: the larger
    // figure is what went back, never their sum.
    $given = max((int) round(max(0, (int) $order['refunded']) * $scale), $paid_out);
    $amount = $in($refund);

    if (!empty($refund['payout'])) {
        $amount = max(0, $paid_out + $amount - $given);
    }

    if (!empty($refund['gone'])) {
        $amount = !empty($refund['all']) ? $paid : $given;
        $given = 0;
    }

    $part = pg_refund_elsewhere_part($paid, $given, $elsewhere, $amount);

    // What the rounding of a home cent hides is no money of another invoice.
    if ($part <= $slack) {
        return $nothing;
    }

    // The newest allocations are the ones the order's money went to.
    $invoices = array();
    $takes = array();
    $left = $elsewhere;
    $part_left = $part;

    foreach ($others as $other) {
        $take = min($left, $other['amount']);

        if ($take <= 0) {
            continue;
        }

        if (!isset($invoices[$other['id']])) {
            $invoices[$other['id']] = array('amount' => 0, 'id' => $other['id'], 'full_number' => $other['full_number']);
        }

        $invoices[$other['id']]['amount'] += $take;
        $left -= $take;

        // Of it, what the refund takes: as it stands on the allocation, in
        // the receipt's currency and its whole units.
        $off = min($part_left, $take);

        if ($off > 0) {
            $takes[] = array(
                'settlement' => $other['settlement'],
                'id' => $other['id'],
                'full_number' => $other['full_number'],
                'amount' => ($off === $other['amount']) ? $other['stands']
                    : min($other['stands'], (int) pg_round_to_step($other['stands'] * $off / $other['amount'], pg_currency_minor_step($other['currency']))),
                'currency' => $other['currency'],
            );
            $part_left -= $off;
        }
    }

    return array('amount' => $part, 'currency' => $currency, 'invoices' => array_values($invoices), 'takes' => $takes);
}

/**
 * The part of a refund that already pays other invoices.
 *
 * @param int   $order_id
 * @param int   $amount  what the refund gives back of the order's payment
 *                       money (never its gift card part), minor units
 * @param array $payout  a payment recorded in the ERP instead of a refund of
 *                       the order: currency, amount_base and doc_date (absent:
 *                       today); empty for the
 *                       order's own refunds, which are in its currency
 * @return array amount (0: nothing to ask), currency, invoices, takes
 *               (pg_refund_elsewhere_count())
 */
function pg_refund_elsewhere($order_id, $amount, array $payout = array())
{
    return ((int) $amount > 0) ? pg_refund_elsewhere_read((int) $order_id, (int) $amount, $payout) : pg_refund_elsewhere_nothing();
}

/**
 * What of the money that went back already still pays other invoices: a
 * refund the payment service reported, one confirmed with the invoice left as
 * it is, or a payment recorded for the order. A customer's own cancel whose
 * refund is still to be made counts as the whole payment. Nothing once the
 * money is off those invoices.
 *
 * @param int  $order_id
 * @param bool $made     true: only what really went back, without a refund
 *                       that is still to be made
 * @return array pg_refund_elsewhere()
 */
function pg_refund_elsewhere_gone($order_id, $made = false)
{
    return pg_refund_elsewhere_read((int) $order_id, 0, array(), $made ? 'made' : 'all');
}

/**
 * Nothing stands elsewhere.
 *
 * @return array pg_refund_elsewhere()
 */
function pg_refund_elsewhere_nothing()
{
    return array('amount' => 0, 'currency' => '', 'invoices' => array(), 'takes' => array());
}

/**
 * A receipt with what of it stands on the order's invoice, less what the other
 * orders of that invoice are worth: that part is taken off the receipt whole,
 * as if it had been paid apart. Pure.
 *
 * @param array $receipt amount, amount_base, own
 * @param int   $amount  what of it stands on the invoice
 * @param int   $others  what the other orders are worth and no receipt has
 *                       paid yet; less by what this one pays of it
 * @return array the receipt
 */
function pg_refund_elsewhere_own_part(array $receipt, $amount, &$others)
{
    $theirs = max(0, min((int) $others, (int) $amount));
    $others -= $theirs;

    if ($theirs > 0) {
        $receipt['amount_base'] -= (int) round($receipt['amount_base'] * $theirs / $receipt['amount']);
        $receipt['amount'] -= $theirs;
    }

    $receipt['own'] += (int) $amount - $theirs;

    return $receipt;
}

/**
 * The reader behind both.
 *
 * @param int   $order_id
 * @param int   $amount
 * @param array $payout
 * @param string $gone    pg_refund_elsewhere_gone(): 'all' or 'made'; '' for a
 *                        refund that is asked about
 * @return array pg_refund_elsewhere()
 */
function pg_refund_elsewhere_read($order_id, $amount, array $payout, $gone = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    $nothing = pg_refund_elsewhere_nothing();

    if (!defined('ERP_ENABLED') || !ERP_ENABLED || ($order_id <= 0)) {
        return $nothing;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');

    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");

    if (!is_array($order)) {
        return $nothing;
    }

    $own = array_values(array_unique(array_merge(erp_sales_invoices_of_order($order_id), array_map('intval', array_column((array) db_items("SELECT id FROM erp_invoices
        WHERE id = '" . (int) ($order['erp_invoice_id'] ?? 0) . "'"), 'id')))));
    $linked = erp_overdue_column_exists('erp_cash_transactions', 'order_id');
    $not_reversed = "NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id)";
    $ties = array();

    if (!empty($own)) {
        $ties[] = "t.id IN (SELECT s.account_txn_id FROM " . pg_erp_settlements_sql("e.invoice_id IN (" . implode(',', $own) . ")") . " s)";
    }

    if ($linked) {
        $ties[] = "c.order_id = '" . $order_id . "'";
    }

    $receipts = array();
    $money = erp_order_invoice_currency($order, erp_base_currency());
    $rate_of = function ($date) use ($money) {
        return erp_fx_day_rate($money['currency'], (string) $date, $money['currency'], (float) $money['rate']);
    };

    foreach ($ties as $tie) {
        foreach ((array) db_items("SELECT t.id AS txn_id, c.amount, c.amount_base, c.currency, c.exchange_rate, c.doc_date, c.payment_method, " . ($linked ? 'c.order_id' : '0 AS order_id') . "
            FROM erp_cash_transactions c
            INNER JOIN erp_account_transactions t ON t.doc_type = 'collection' AND t.doc_id = c.id
            WHERE c.direction = 'in' AND c.doc_type = 'collection' AND " . $not_reversed . " AND " . $tie) as $row) {
            $receipts[(int) $row['txn_id']] = array(
                'currency' => erp_order_flow_money_currency($row),
                'amount' => (int) $row['amount'],
                'amount_base' => (int) $row['amount_base'],
                'exchange_rate' => (float) $row['exchange_rate'],
                'rate' => $rate_of($row['doc_date']),
                'payment_method' => (string) $row['payment_method'],
                'own' => 0,
                'foreign' => !in_array((int) $row['order_id'], array(0, $order_id), true),
                'others' => array(),
            );
        }
    }

    if (empty($receipts)) {
        return $nothing;
    }

    // Of an invoice of several orders the others' money is none of this one's:
    // it neither covers this order's refund nor counts as received for it.
    $others = array_map(function ($invoice) use ($order_id) {
        return erp_invoice_shares_order($invoice, $order_id)
            ? (int) $invoice['grand_total'] - erp_invoice_returned_total((int) $invoice['id']) - erp_invoice_order_sold((int) $invoice['id'], $order_id) + erp_invoice_order_returned((int) $invoice['id'], $order_id)
            : 0;
    }, array_column($own ? (array) db_items("SELECT id, order_id, grand_total FROM erp_invoices WHERE id IN (" . implode(',', $own) . ")") : array(), null, 'id'));
    $dates = array();

    foreach ((array) db_items("SELECT s.id, s.account_txn_id, s.invoice_id, s.amount, s.doc_date, i.full_number
        FROM " . pg_erp_settlements_sql("e.account_txn_id IN (" . implode(',', array_keys($receipts)) . ")") . " s
        INNER JOIN erp_invoices i ON i.id = s.invoice_id
        ORDER BY s.id DESC") as $row) {
        if (in_array((int) $row['invoice_id'], $own, true)) {
            $receipts[(int) $row['account_txn_id']] = pg_refund_elsewhere_own_part($receipts[(int) $row['account_txn_id']], (int) $row['amount'], $others[(int) $row['invoice_id']]);
        } else {
            $dates[(int) $row['id']] = array((string) $row['doc_date'], (int) $row['account_txn_id']);
            $receipts[(int) $row['account_txn_id']]['others'][] = array('settlement' => (int) $row['id'], 'id' => (int) $row['invoice_id'], 'full_number' => (string) $row['full_number'], 'amount' => (int) $row['amount']);
        }
    }

    $payouts = array();

    foreach ($linked ? (array) db_items("SELECT c.amount, c.amount_base, c.currency, c.exchange_rate, c.doc_date FROM erp_cash_transactions c
        WHERE c.order_id = '" . $order_id . "' AND c.direction = 'out' AND c.doc_type = 'payment' AND " . $not_reversed) : array() as $row) {
        $payouts[] = array('currency' => erp_order_flow_money_currency($row), 'amount' => (int) $row['amount'], 'amount_base' => (int) $row['amount_base'], 'rate' => $rate_of($row['doc_date']));
    }

    $found = pg_refund_elsewhere_count(array_values($receipts), array(
        'currency' => $money['currency'],
        'rate' => $money['rate'],
        'total' => (int) $order['total'],
        // A cancelled order whose refund was made or recorded gave all of it
        // back; refunded_amount does not show a payment the service voided.
        'refunded' => (((string) $order['status'] === 'cancelled') && ((string) ($order['refund_status'] ?? '') === 'refunded'))
            ? (int) $order['total'] : (int) ($order['refunded_amount'] ?? 0),
    ), $payouts, array(
        'amount' => (int) $amount,
        'currency' => (string) ($payout['currency'] ?? $money['currency']),
        'amount_base' => (int) ($payout['amount_base'] ?? 0),
        'rate' => $rate_of($payout['doc_date'] ?? date('Y-m-d')),
        'payout' => !empty($payout),
        'gone' => ($gone !== ''),
        'all' => ($gone === 'all') && pg_refund_elsewhere_waits($order),
    ));

    foreach ($found['takes'] as $key => $take) {
        list($date, $txn_id) = $dates[$take['settlement']];
        $receipt = $receipts[$txn_id];
        $found['takes'][$key] += array(
            'doc_date' => $date,
            'exchange_rate' => $receipt['exchange_rate'],
            'payment_method' => $receipt['payment_method'],
            'amount_base' => ($receipt['amount'] > 0) ? (int) round($receipt['amount_base'] * $take['amount'] / $receipt['amount']) : 0,
        );
    }

    return $found;
}

/**
 * Whether the customer cancelled the order and its refund is still to be
 * made by hand. A cancel by the shop does not count: the money may have been
 * moved to another purchase on purpose. Pure.
 *
 * @param array $order orders row
 * @return bool
 */
function pg_refund_elsewhere_waits(array $order)
{
    return ((string) ($order['status'] ?? '') === 'cancelled') && ((string) ($order['refund_status'] ?? '') === 'manual_required')
        && in_array((int) ($order['cancelled_by'] ?? 0), array(0, (int) ($order['user_id'] ?? 0)), true);
}

/**
 * The same for a cancellation at the site's own setting, before it is made:
 * only a cancel that voids the payment gives money back
 * (process_order_cancellation()).
 *
 * @param int $order_id
 * @return array pg_refund_elsewhere()
 */
function pg_refund_elsewhere_cancel($order_id)
{
    $auto_refund = defined('ECOMMERCE_ORDER_CANCEL_AUTO_REFUND') && ECOMMERCE_ORDER_CANCEL_AUTO_REFUND === true;
    $order = $auto_refund ? db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'") : null;

    if (!is_array($order)) {
        return pg_refund_elsewhere_nothing();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $plan = pg_order_cancel_plan_kept(pg_order_cancel_payment_plan(pg_order_money_asked($order), $order['refunded_amount'] ?? 0, $order['payment_method'], (string) ($order['transaction_id'] ?? ''),
        pg_payment_cancel_driver($order), true, isset($order['paid_at']) ? (int) $order['paid_at'] : null, pg_order_card_uncharged($order)), pg_order_exchanged_away($order));

    return pg_refund_elsewhere($order_id, ($plan['action'] === 'void') ? $plan['remaining'] : 0);
}

/* ---------------------------------------------------------------- the words */

/**
 * An amount with its sign and its currency's code: a sign alone does not say
 * which dollar it is. Plain text.
 *
 * @param int    $amount   minor units
 * @param string $currency
 * @return string
 */
function pg_refund_elsewhere_money($amount, $currency)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $text = erp_money_out_currency((int) $amount, $currency);
    $code = strtoupper(trim((string) $currency));

    return (($code === '') || (strpos($text, $code) !== false)) ? $text : $text . ' ' . $code;
}

/**
 * The invoices and what stands on them, for a sentence: at most five by
 * number, the rest by count. Plain text.
 *
 * @param array $found pg_refund_elsewhere()
 * @return string
 */
function pg_refund_elsewhere_names(array $found)
{
    $names = array();

    foreach (array_slice($found['invoices'], 0, 5) as $invoice) {
        $names[] = $invoice['full_number'] . ' (' . pg_refund_elsewhere_money((int) $invoice['amount'], $found['currency']) . ')';
    }

    $more = count($found['invoices']) - count($names);

    return implode(', ', $names) . (($more > 0) ? ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array($more))) : '');
}

/**
 * Why a refund waits for a confirmation: how much of it already pays which
 * invoices, and what becomes of those invoices. Plain text.
 *
 * @param array     $found pg_refund_elsewhere()
 * @param bool|null $frees whether a yes takes the money off them; null asks
 *                         pg_refund_elsewhere_may_free()
 * @return string '' when nothing stands elsewhere
 */
function pg_refund_elsewhere_text(array $found, $frees = null)
{
    if ((int) $found['amount'] <= 0) {
        return '';
    }

    $one = (count($found['invoices']) === 1);
    $frees = ($frees === null) ? pg_refund_elsewhere_may_free() : $frees;

    if ($frees) {
        $then = $one
            ? lang('Once you confirm, it is taken off that invoice, and it asks for that much again.')
            : lang('Once you confirm, it is taken off those invoices, and they ask for that much again.');
    } else {
        $then = $one
            ? lang('That invoice still counts it as paid after the refund, until the allocation is removed from it in the ERP.')
            : lang('Those invoices still count it as paid after the refund, until the allocations are removed from them in the ERP.');
    }

    return lang(array(
        'string' => $one
            ? '{var:1} of the money to be given back already pays another invoice: {var:2}.'
            : '{var:1} of the money to be given back already pays other invoices: {var:2}.',
        'vars' => array(pg_refund_elsewhere_money((int) $found['amount'], $found['currency']), pg_refund_elsewhere_names($found)),
    )) . ' ' . $then;
}

/**
 * The switch of the question: what comes off which invoice, in the receipt's
 * currency. Plain text.
 *
 * @param array $found pg_refund_elsewhere()
 * @return string
 */
function pg_refund_elsewhere_label(array $found)
{
    $invoices = array();

    foreach ($found['takes'] as $take) {
        $invoices[$take['id']] = array('amount' => ($invoices[$take['id']]['amount'] ?? 0) + $take['amount']) + $take;
    }

    if (count($invoices) !== 1) {
        return lang('Take it off those invoices');
    }

    $only = reset($invoices);

    return lang(array(
        'string' => 'Take {var:1} off {var:2}',
        'vars' => array(pg_refund_elsewhere_money($only['amount'], $only['currency']), $only['full_number']),
    ));
}

/**
 * Whether the one who gives the money back may also change an allocation: in
 * the panel the right to record receipts, over the API the key's own scope
 * for the till, which its owner has to hold as well. Without it the refund is
 * made and the invoice keeps the note for somebody who may.
 *
 * @return bool
 */
function pg_refund_elsewhere_may_free()
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return false;
    }

    if (function_exists('api_current_app') && is_array(api_current_app())) {
        return api_has_scope(api_current_scopes(), 'erp_cash:write');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    return erp_can_record_receipt();
}

/**
 * Whether the form leaves the switch set. Pure.
 *
 * @param array $post
 * @return bool
 */
function pg_refund_elsewhere_chosen(array $post)
{
    return ($post['money_elsewhere_stays'] ?? '') !== '1';
}

/**
 * Whether a refund still has to be confirmed. The panel's answer carries the
 * amount it was asked about: another one now asks again. An application says
 * yes with true, as nothing of a screen's age is behind it. Pure.
 *
 * @param array         $found     pg_refund_elsewhere()
 * @param bool|int|null $confirmed true, the amount confirmed, or null / false
 * @return bool
 */
function pg_refund_elsewhere_asks(array $found, $confirmed)
{
    if (((int) $found['amount'] <= 0) || ($confirmed === true)) {
        return false;
    }

    return !is_int($confirmed) || ($confirmed !== (int) $found['amount']);
}

/**
 * The confirmation a panel form carries.
 *
 * @param array $post
 * @return int|null
 */
function pg_refund_elsewhere_posted(array $post)
{
    $value = $post['confirm_money_elsewhere'] ?? null;

    return (is_string($value) && (preg_match('/^[1-9][0-9]{0,17}$/D', $value) === 1)) ? (int) $value : null;
}

/**
 * What follows a refund made although its money pays other invoices: one
 * activity line, whose user is who confirmed it, and the money taken off
 * those invoices unless the switch was turned off. The refund is made by
 * now, so a failure here does not undo it: it is logged, and the note on the
 * invoice offers it again.
 *
 * @param string $order_number
 * @param array  $found    pg_refund_elsewhere()
 * @param string $log_user '' for the signed-in person
 * @param bool   $free     false: the caller took it off already
 * @return void
 */
function pg_refund_elsewhere_log($order_number, array $found, $log_user = '', $free = true)
{
    if ((int) $found['amount'] <= 0) {
        return;
    }

    log_activity(pg_staff_lang(function () use ($order_number, $found) {
        return lang(array(
            'string' => 'Refund of order #{var:1}: {var:2} of it already pays invoice {var:3}; confirmed and refunded all the same.',
            'vars' => array((string) $order_number, pg_refund_elsewhere_money((int) $found['amount'], $found['currency']), pg_refund_elsewhere_names($found)),
        ));
    }), $log_user);

    $takes = $found['takes'];

    if (!$free || ($takes === array()) || !pg_refund_elsewhere_chosen($_POST) || !pg_refund_elsewhere_may_free()) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/refund_elsewhere.php');

    $app = function_exists('api_current_app') ? api_current_app() : null;
    $user_id = is_array($app) ? (int) ($app['owner']['id'] ?? 0) : (defined('USER_ID') ? (int) USER_ID : 0);
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $freed = erp_refund_elsewhere_free($takes, (string) $order_number, $user_id, null, $log_user);

    if (!$freed['success']) {
        log_activity(pg_log_lang(array(
            'string' => 'Refund of order #{var:1}: its money could not be taken off invoice {var:2}: {var:3}',
            'vars' => array((string) $order_number, pg_staff_lang(function () use ($found) {
                return pg_refund_elsewhere_names($found);
            }), $freed['error']),
        )), $log_user);
    }
}

/* -------------------------------------------------------- the panel's question */

/**
 * Keeps, for the screen's next load, the form that was refused for want of a
 * confirmation, so the screen asks and sends the same form again. One per
 * session; a later refusal replaces it.
 *
 * @param string $screen the script that takes the form, such as view_return.php
 * @param int    $id     the record the screen is open on
 * @param array  $post   the form as posted
 * @param array  $found  pg_refund_elsewhere()
 * @param array  $ask    title and button
 * @return void
 */
function pg_refund_elsewhere_keep($screen, $id, array $post, array $found, array $ask)
{
    unset($post['token'], $post['confirm_money_elsewhere'], $post['money_elsewhere_stays']);
    $may_free = pg_refund_elsewhere_may_free();

    $_SESSION['software']['refund_money_elsewhere'] = array(
        'screen' => (string) $screen,
        'id' => (int) $id,
        'post' => $post,
        'amount' => (int) $found['amount'],
        'question' => pg_refund_elsewhere_text($found, $may_free),
        'label' => $may_free ? pg_refund_elsewhere_label($found) : '',
        'stays' => pg_refund_elsewhere_text($found, false),
        'title' => (string) $ask['title'],
        'button' => (string) $ask['button'],
    );
}

/**
 * The kept form of a screen, taken out of the session so it is asked once.
 *
 * @param string $screen
 * @param int    $id
 * @return array|null
 */
function pg_refund_elsewhere_take($screen, $id)
{
    $kept = $_SESSION['software']['refund_money_elsewhere'] ?? null;

    if (!is_array($kept) || ((string) ($kept['screen'] ?? '') !== (string) $screen) || ((int) ($kept['id'] ?? 0) !== (int) $id)) {
        return null;
    }

    unset($_SESSION['software']['refund_money_elsewhere']);

    return $kept;
}

/**
 * A posted form as hidden fields, lists included. Pure.
 *
 * @param array  $post
 * @param string $within the list the names stand in, '' at the top
 * @return string
 */
function pg_refund_elsewhere_fields(array $post, $within = '')
{
    $output = '';

    foreach ($post as $name => $value) {
        $name = ($within === '') ? (string) $name : $within . '[' . $name . ']';

        if (is_array($value)) {
            $output .= pg_refund_elsewhere_fields($value, $name);
        } elseif (is_scalar($value)) {
            $output .= '
            <input type="hidden" name="' . h($name) . '" value="' . h((string) $value) . '" autocomplete="off">';
        }
    }

    return $output;
}

/**
 * The question of a screen whose refund was refused: the same form, hidden,
 * with the confirmation in it, and the script that asks in the panel's
 * confirm dialog and sends it on a yes. Its switch, set from the start, takes
 * the money off the other invoice; who may not do that has no switch. Pure.
 *
 * @param array|null $kept  pg_refund_elsewhere_take()
 * @param string     $token get_token_field()
 * @return string '' when nothing was kept
 */
function pg_refund_elsewhere_markup($kept, $token)
{
    if (!is_array($kept)) {
        return '';
    }

    $ask = array(
        'title' => (string) $kept['title'],
        'message' => (string) $kept['question'],
        'confirmText' => (string) $kept['button'],
        // "Cancel" beside "Cancel Order" would not say which is which.
        'cancelText' => lang('Not now'),
        'variant' => 'warning',
        'look' => 'a',
        'afterClose' => true,
    );
    $label = (string) ($kept['label'] ?? '');

    if ($label !== '') {
        $ask['message'] = (string) $kept['stays'];
        $ask['check'] = array('label' => $label, 'message' => (string) $kept['question'], 'on' => true);
    }

    return '<form method="post" action="' . h($kept['screen']) . '" id="refund-elsewhere-form" class="d-none">
            ' . $token . pg_refund_elsewhere_fields((array) $kept['post']) . '
            <input type="hidden" name="confirm_money_elsewhere" value="' . (int) $kept['amount'] . '" autocomplete="off">
            <input type="hidden" name="money_elsewhere_stays" value="0" autocomplete="off">
        </form>
        <script>
        (function () {
            // Part of the money to be given back pays another invoice: the
            // form goes again only after a yes here.
            var ask = ' . json_encode($ask, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
            function run() {
                var form = document.getElementById("refund-elsewhere-form");
                if (!form) { return; }
                var answer = (typeof window.pgConfirm === "function")
                    ? window.pgConfirm(ask)
                    : Promise.resolve(window.confirm((ask.check ? ask.check.message : ask.message) + "\n\n" + ask.title));
                answer.then(function (ok) {
                    if (!ok) { return; }
                    if (ask.check && ask.check.checked === false) { form.elements.money_elsewhere_stays.value = "1"; }
                    form.submit();
                });
            }
            if (document.readyState === "loading") {
                document.addEventListener("DOMContentLoaded", run);
            } else {
                run();
            }
        })();
        </script>';
}
