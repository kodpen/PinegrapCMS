<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - which of an order's payments out are money of their own beside its
 * refunds. A payment a person records for an order names no refund: it is
 * either the record of one, or other money the buyer was given. The order in
 * time tells them apart.
 *
 * A payment recorded before a refund whose ceiling takes such payments off
 * (pg_order_refund_left()) is money of its own: that refund counted it as
 * given already and gave only what was left beside it. One recorded after a
 * refund that no payment shows yet is that refund's record. A first refund of
 * a return that was only recorded asks no such ceiling, nor did one sent
 * through the payment service before its attempt kept that it asked (ceiling):
 * a payment recorded before it may be its counterpart written first and is
 * read as that.
 *
 * Loaded where it is needed (require_once), not by includes/erp/bootstrap.php.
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
 * Walk an order's refunds and payments out in the order they happened. Pure.
 *
 * @param array $moves  rows of kind and amount (minor units of the order's
 *                      currency), oldest first. Kinds: auto (a payment
 *                      written by itself), person (one a person recorded),
 *                      refund (its ceiling took the payments before it off),
 *                      first (a return's first refund that asked none), booked (payments out themselves, added to the
 *                      refunded amount)
 * @param int   $before what the order counts as refunded and no row names
 * @return array apart (of the payments by people, money no refund of the
 *               order may be read as recorded by), ahead (of the payments
 *               written by themselves, what no refund of the order explains)
 */
function erp_paid_back_walk(array $moves, $before = 0)
{
    $open = max(0, (int) $before);
    $own = 0;
    $apart = 0;
    $ahead = 0;
    $take = function (&$from, $amount) {
        $taken = min(max(0, (int) $from), (int) $amount);
        $from -= $taken;

        return (int) $amount - $taken;
    };

    foreach ($moves as $move) {
        $amount = max(0, (int) $move['amount']);

        if ($move['kind'] === 'auto') {
            $ahead += $take($open, $amount);
        } elseif ($move['kind'] === 'person') {
            $own += $take($open, $amount);
        } elseif ($move['kind'] === 'booked') {
            $open += $take($ahead, $take($own, $amount));
            $apart = min($apart, $own);
        } else {
            if ($move['kind'] === 'refund') {
                $apart = $own;
            }

            $amount = $take($ahead, $amount);
            $free = $own - $apart;
            $amount = ($move['kind'] === 'first') ? $take($free, $amount) : $amount;
            $own = $apart + $free;
            $open += $amount;
        }
    }

    return array('apart' => $apart, 'ahead' => $ahead);
}

/**
 * The refunds of an order for erp_paid_back_walk(), each at the moment it was
 * asked for: one the payment service answered late is booked later than that.
 *
 * @param array $rows     order_refunds rows: id, amount_cents, refund_type,
 *                        notes, at; oldest first
 * @param array $attempts order_refund_attempts rows: order_refund_id,
 *                        created_at, amount, status, ceiling (whether it
 *                        asked what was left); oldest first
 * @return array moves (kind, amount, at), counted (their sum), waits (what
 *               refunds that came back gave: the order does not count them any
 *               more, the payment written for them stands)
 */
function erp_paid_back_refunds(array $rows, array $attempts)
{
    $asked = array();
    $refused = array();
    $held = array();

    foreach ($attempts as $attempt) {
        $row_id = (int) $attempt['order_refund_id'];
        $asked[$row_id] = (int) $attempt['created_at'];
        $held[$row_id] = !empty($held[$row_id]) || !empty($attempt['ceiling']);
        $refused[$row_id] = ((string) $attempt['status'] === 'refused') ? (int) $attempt['amount'] : 0;
    }

    $moves = array();
    $counted = 0;
    $waits = 0;
    $returns = array();

    foreach ($rows as $row) {
        $row_id = (int) $row['id'];
        $type = (string) $row['refund_type'];
        $amount = (int) $row['amount_cents'];
        $return_id = (preg_match('/^Return request #(\d+)/', (string) $row['notes'], $match) === 1) ? (int) $match[1] : 0;
        $second = ($return_id > 0) && isset($returns[$return_id]);
        $returns[$return_id] = true;

        // Store credit and a gift card's part leave no till.
        if (!in_array($type, array('refund', 'return', 'return_manual'), true)) {
            continue;
        }

        if ($amount <= 0) {
            $waits += $refused[$row_id] ?? 0;
            continue;
        }

        $kind = (($type === 'refund') || $second || (($type === 'return') && !empty($held[$row_id]))) ? 'refund' : 'first';
        $moves[] = array(
            'kind'   => (($type === 'refund') && ((string) $row['notes'] === 'Paid back from a till')) ? 'booked' : $kind,
            'amount' => $amount,
            'at'     => $asked[$row_id] ?? (int) $row['at'],
        );
        $counted += $amount;
    }

    return array('moves' => $moves, 'counted' => $counted, 'waits' => $waits);
}

/**
 * erp_paid_back_walk() of an order, read from its records.
 *
 * @param array  $order    orders row with id and refunded_amount
 * @param string $currency the order's
 * @param float  $rate     the order's, for a day without a recorded rate
 * @return array apart, and waits (of the payments written by themselves, those
 *               of a refund that came back and was not sent again)
 */
function erp_order_paid_back_apart(array $order, $currency, $rate)
{
    $none = array('apart' => 0, 'waits' => 0);
    $order_id = (int) ($order['id'] ?? 0);

    if (($order_id <= 0) || !pg_schema_has('order_refunds', 'refund_type') || !pg_schema_has('order_refunds', 'notes')) {
        return $none;
    }

    $rows = (array) db_items("SELECT id, amount_cents, refund_type, COALESCE(notes, '') AS notes, " . pg_site_unixtime_sql('created_at', 946684800, time()) . " AS at
        FROM order_refunds WHERE order_id = '" . $order_id . "' ORDER BY id ASC");

    if (!$rows) {
        return $none;
    }

    $refunds = erp_paid_back_refunds($rows, pg_schema_has('order_refund_attempts', 'order_refund_id')
        ? (array) db_items("SELECT order_refund_id, created_at, amount, status, details LIKE '%\"ceiling\":true%' AS ceiling FROM order_refund_attempts
            WHERE order_id = '" . $order_id . "' AND order_refund_id > 0 ORDER BY id ASC") : array());
    $moves = array();

    foreach ((array) db_items("SELECT c.id, c.amount, c.amount_base, c.currency, c.doc_date, c.created_by, c.created_at FROM erp_cash_transactions c
        WHERE c.order_id = '" . $order_id . "' AND c.account_id > 0 AND c.direction = 'out' AND c.doc_type = 'payment'
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id)
        ORDER BY c.id ASC") as $out) {
        $sum = erp_fx_money_sum(array(array('currency' => strtoupper(trim((string) $out['currency']))) + $out), $currency, function ($code, $date) use ($currency, $rate) {
            return erp_fx_day_rate($code, $date, $currency, $rate);
        });
        $moves[] = array('kind' => ((int) $out['created_by'] === 0) ? 'auto' : 'person', 'amount' => $sum['amount'], 'at' => (int) $out['created_at']);
    }

    // In one second a person's payment came first, so the refund counted it;
    // a payment written by itself follows its refund.
    $moves = array_merge($moves, $refunds['moves']);
    $turn = array('person' => 0, 'refund' => 1, 'first' => 1, 'booked' => 1, 'auto' => 2);
    $keys = array_keys($moves);
    usort($keys, function ($a, $b) use ($moves, $turn) {
        return array($moves[$a]['at'], $turn[$moves[$a]['kind']], $a) <=> array($moves[$b]['at'], $turn[$moves[$b]['kind']], $b);
    });

    $credit = erp_store_credit_refunded($order_id);
    $walk = erp_paid_back_walk(array_map(function ($key) use ($moves) { return $moves[$key]; }, $keys),
        (int) round((float) ($order['refunded_amount'] ?? 0)) - $credit - $refunds['counted']);

    return array('apart' => $walk['apart'], 'waits' => min($walk['ahead'], $refunds['waits']));
}
