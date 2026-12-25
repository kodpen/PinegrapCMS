<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The orders' part of the move to another base currency (base_move.php).
 *
 * An order keeps every figure as it was charged; only what names its unit is
 * written. An order without a charged currency was in the old base: it gets
 * the old base's code and the move's rate. An order charged in a third
 * currency has a rate to the old base: it is turned into one to the new
 * base. An order charged in what is now the base is worth its own figure:
 * rate 1. No total, line or refund is touched, and an order's modification
 * time is not either: nothing a reader of changed orders asks for changed.
 *
 * The orders are read by id from the newest down: the ones most likely to be
 * opened or refunded while the job runs come first. Orders made after the
 * move was opened are in the new base already and are left out, by their id
 * (an imported marketplace order carries an older date) and by the date they
 * were placed (a cart made before the move and ordered after it).
 *
 * A cart is no order yet: it is priced again when its visitor comes back, so
 * it keeps its empty currency, unless a payment was started for it. That
 * payment was asked in the old base, and the service's answer must find the
 * order in it. These carts are read before the orders.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How long before the move a 3-D Secure page may have been opened for the
// payment to count as still under way.
define('PG_BASE_MOVE_PAYMENT_SECONDS', 86400);

/**
 * The first place: the carts, from the newest id down. null when the newest
 * id could not be read.
 *
 * @return array|null  stage ('carts', then 'placed'), before (ids below it
 *                     are still to read), top (ids below it are older than
 *                     the move)
 */
function pg_base_move_orders_start()
{
    $result = db_q("SELECT MAX(id) FROM orders");

    if (!($result instanceof mysqli_result)) {
        return null;
    }

    $row = mysqli_fetch_row($result);
    $top = (int) $row[0] + 1;

    return array('stage' => 'carts', 'before' => $top, 'top' => $top);
}

/**
 * The currency and rate an order gets, null when it stays as it is. An old
 * order whose rate was never known keeps it and is answered as such
 * (unknown), to be counted. Pure.
 *
 * @param array $row    status, type, order_date, currency_code,
 *                      charged_currency, charged_rate, paying (a payment was
 *                      started for a cart)
 * @param array $move   old, new, rate, at
 * @param float $known  only for a rate that is not the row's own: a third
 *                      currency's worth in the new base today for a cart; on
 *                      the order's day for a marketplace order that never got
 *                      its charged currency. 0 when not known
 * @return array|null  currency, rate, kind (old, third, same, unknown, paying)
 */
function pg_base_move_order_values(array $row, array $move, $known = 0.0)
{
    $code = pg_order_currency_code($row['charged_currency'] ?? '');
    $stored = number_format((float) ($row['charged_rate'] ?? 0), 8, '.', '');
    $cart = ((string) $row['status'] === 'incomplete');
    $kind = 'third';
    $rate = '';

    if (!$cart && ((int) ($row['order_date'] ?? 0) > (int) $move['at'])) {
        return null;
    }

    if ($cart && ($code === '')) {
        // A counter sale's cart is priced in the base of the day it is rung
        // up and never follows a market back to it.
        if (empty($row['paying']) || ((string) ($row['type'] ?? '') === 'local')) {
            return null;
        }

        $kind = 'paying';
    } elseif (($code === '') && pg_order_currency_fill_needs($row, $move['old'])) {
        $code = pg_order_currency_code($row['currency_code']);
        $rate = pg_store_currency_rate_storable($known);
    } elseif (($code !== '') && ($code !== $move['old']) && ($code !== $move['new'])) {
        if ($cart) {
            // The checkout seals a cart's rate again; whether this one was
            // written before or after the move does not show.
            $rate = pg_store_currency_rate_storable($known);

            if ($rate === '') {
                return null;
            }
        } elseif ((float) $stored > 0) {
            $rate = pg_store_currency_rate_storable((float) $stored * (float) $move['rate']);
        }
    }

    if (($code === '') || ($code === $move['old'])) {
        $code = $move['old'];
        $rate = $move['rate'];
        $kind = ($kind === 'paying') ? $kind : 'old';
    } elseif ($code === $move['new']) {
        $rate = '1.00000000';
        $kind = 'same';
    } elseif ($rate === '') {
        // Not known, or one the column cannot keep: 0 counts as nothing in a
        // sum, a rate to the old base would count as a wrong figure.
        $rate = '0.00000000';
        $kind = 'unknown';
    }

    if (($kind !== 'unknown') && ($code === pg_order_currency_code($row['charged_currency'] ?? '')) && ($rate === $stored)) {
        return null;
    }

    return array('currency' => $code, 'rate' => $rate, 'kind' => $kind);
}

/**
 * The writes of a batch and what they do, rows with the same values before
 * and after in one write. Pure but for $known.
 *
 * @param array    $rows   the orders read
 * @param array    $move
 * @param callable $known  (row) => the rate pg_base_move_order_values() asks
 * @return array  writes, counts
 */
function pg_base_move_orders_writes(array $rows, array $move, $known)
{
    $writes = array();
    $counts = array();

    foreach ($rows as $row) {
        $values = pg_base_move_order_values($row, $move, (float) call_user_func($known, $row));

        if ($values === null) {
            continue;
        }

        $counts[$values['kind']] = ($counts[$values['kind']] ?? 0) + 1;

        if (($values['currency'] === (string) $row['charged_currency']) && ((float) $values['rate'] === (float) $row['charged_rate'])) {
            continue;
        }

        $was = array('charged_currency' => (string) $row['charged_currency'], 'charged_rate' => (string) $row['charged_rate']);

        if ((string) $row['status'] === 'incomplete') {
            $was['status'] = 'incomplete';
        }

        // A code that stays is left out: a full batch has to fit the record.
        $set = ($values['currency'] === (string) $row['charged_currency']) ? array() : array('charged_currency' => $values['currency']);
        $set['charged_rate'] = $values['rate'];
        $key = implode('|', $was) . '>' . implode('|', $set);

        if (!isset($writes[$key])) {
            $writes[$key] = array('table' => 'orders', 'was' => $was, 'set' => $set, 'ids' => array());
        }

        $writes[$key]['ids'][] = (int) $row['id'];
    }

    return array('writes' => array_values($writes), 'counts' => $counts);
}

/**
 * The place after a batch. Pure.
 *
 * @param array $place
 * @param int   $last   the smallest id read
 * @param int   $read   how many rows were read
 * @param int   $limit  how many were asked for
 * @return array  place, done
 */
function pg_base_move_orders_next(array $place, $last, $read, $limit)
{
    if ((int) $read >= (int) $limit) {
        $place['before'] = (int) $last;

        return array('place' => $place, 'done' => false);
    }

    if ($place['stage'] === 'carts') {
        return array('place' => array('stage' => 'placed', 'before' => $place['top'], 'top' => $place['top']), 'done' => false);
    }

    return array('place' => $place, 'done' => true);
}

/**
 * The condition for a cart whose payment was started before the move. The
 * catalogue's part asks it too: the lines of such a cart stay in the old base.
 * A PayPal Express token (EC-…) does not count: PayPal sends no message about
 * it, and its return is refused when the cart's total has changed.
 *
 * @param int $at  the moment of the move
 * @return string  over the table orders
 */
function pg_base_move_orders_paying_sql($at)
{
    $paying = "(COALESCE(orders.transaction_id, '') <> '' AND orders.transaction_id NOT LIKE 'EC-%')";

    if (!pg_schema_has('iyzipay_3ds_state')) {
        return $paying;
    }

    // iyzico's 3-D Secure page leaves its trace in a table of its own.
    return "(" . $paying . " OR EXISTS (SELECT 1 FROM iyzipay_3ds_state
        WHERE iyzipay_3ds_state.order_id = orders.id
            AND COALESCE(iyzipay_3ds_state.payment_id, '') = ''
            AND iyzipay_3ds_state.created_at >= FROM_UNIXTIME(" . ((int) $at - PG_BASE_MOVE_PAYMENT_SECONDS) . ")))";
}

/**
 * The next batch (base_move.php).
 *
 * @param array $move
 * @param array $place  pg_base_move_orders_start()
 * @param array $again  orders another request wrote between a plan and its
 *                      write: a checkout that completed a cart, or a cart
 *                      that went back to its market. What it wrote is of the
 *                      new base, so they stay
 * @param int   $limit
 * @return array|null
 */
function pg_base_move_orders_plan(array $move, array $place, array $again, $limit)
{
    if ($place === array()) {
        // The part joined the move after it was opened.
        $place = pg_base_move_orders_start();

        if ($place === null) {
            return null;
        }
    }

    $carts = ($place['stage'] === 'carts');
    $paying = '0';
    $params = array();

    if ($carts) {
        $paying = pg_base_move_orders_paying_sql((int) $move['at']);
    }

    $params[] = (int) $place['before'];
    $result = db_q("SELECT id, status, type, order_date, currency_code, charged_currency, charged_rate, " . $paying . " AS paying
        FROM orders
        WHERE id < ?" . ($carts ? " AND status = 'incomplete'" : "") . "
        ORDER BY id DESC
        LIMIT " . (int) $limit, $params);

    if (!($result instanceof mysqli_result)) {
        return null;
    }

    $rows = array();
    $read = 0;
    $last = (int) $place['before'];

    while ($row = mysqli_fetch_assoc($result)) {
        $read++;
        $last = (int) $row['id'];

        if (((string) $row['status'] === 'incomplete') === $carts) {
            $rows[] = $row;
        }
    }

    return pg_base_move_orders_next($place, $last, $read, $limit) + pg_base_move_orders_writes($rows, $move, function ($row) use ($move) {
        if ((string) $row['status'] === 'incomplete') {
            return pg_order_today_rate($row['charged_currency']);
        }

        return pg_order_currency_fill_needs($row, $move['old']) ? pg_base_move_orders_day_rate($row, $move) : 0.0;
    });
}

/**
 * What one unit of a marketplace order's currency was worth in the new base
 * on the order's day: its recorded worth in the old base times the move's
 * rate, else today's rate in the new base.
 *
 * @param array $row  currency_code, order_date
 * @param array $move
 * @return float  0 when neither is known
 */
function pg_base_move_orders_day_rate(array $row, array $move)
{
    $day = pg_currency_rates_table_exists()
        ? pg_currency_rate($row['currency_code'], date('Y-m-d', (int) $row['order_date']), $move['old'])
        : false;

    return is_array($day) ? (float) $day['rate'] * (float) $move['rate'] : pg_order_today_rate($row['currency_code']);
}

/**
 * The part's line of the Site Log. Pure but for pg_log_lang().
 *
 * @param array $move
 * @param array $counts  old, third, same, unknown, paying
 * @return string
 */
function pg_base_move_orders_log(array $move, array $counts)
{
    return pg_log_lang(array(
        'string' => 'Move from {var:1} to {var:2}, orders: {var:3} marked as {var:1} at the rate {var:4}, {var:5} of them carts with a payment started; {var:6} in another currency given a rate to {var:2}, {var:7} already in {var:2}, {var:8} without a known rate.',
        'vars' => array(
            $move['old'],
            $move['new'],
            (int) ($counts['old'] ?? 0) + (int) ($counts['paying'] ?? 0),
            $move['rate'],
            (int) ($counts['paying'] ?? 0),
            (int) ($counts['third'] ?? 0),
            (int) ($counts['same'] ?? 0),
            (int) ($counts['unknown'] ?? 0),
        ),
    ));
}

/**
 * An order read while the job has not reached it yet, with the currency and
 * the rate the job will write: without them a refund made meanwhile would
 * ask the payment service for the old figure in the new base. Only an order
 * without a charged currency, and only when the row says which order it is
 * and when it was placed. Pure.
 *
 * @param array      $order  id, status, order_date, charged_currency
 * @param array|null $move   the record, null when no move is open
 * @return array  $order
 */
function pg_base_move_order_read(array $order, $move)
{
    if (!pg_base_move_is_open($move) || !isset($order['id'], $order['status'], $order['order_date'])
        || (pg_order_currency_code($order['charged_currency'] ?? '') !== '')
        || ((string) $order['status'] === 'incomplete') || ((int) $order['order_date'] > (int) $move['at'])
        || ((int) $order['id'] >= (int) ($move['places']['orders']['top'] ?? 0))) {
        return $order;
    }

    $order['charged_currency'] = $move['old'];
    $order['charged_rate'] = $move['rate'];

    return $order;
}
