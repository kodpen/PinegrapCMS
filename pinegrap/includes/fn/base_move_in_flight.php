<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order that completes while or after the shop moves to another base
 * currency (base_move.php), whose amounts were written before: it keeps the
 * old base's code and the move's rate from its completion on. The job cannot
 * give them, as the order is placed later than the move.
 *
 * What the amounts are in is read from what the completing request itself
 * holds, never guessed from a date:
 * - A request that began before the new base was saved still has the old
 *   base's code (BASE_CURRENCY_CODE is read once a request), and priced the
 *   order in it.
 * - A payment was asked in one currency. The payment service names it in its
 *   message, and pg_payment_call() keeps it in the state the visitor's
 *   return reads. A payment for the order's whole total says what the total
 *   is in, whichever base the shop has by then.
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

/**
 * The currency columns of an order completed by a request that began before
 * the new base was saved, array() when they stay as they are. A move that is
 * through counts only when it ended after the request began: its record
 * stays, and says nothing of a base set back by hand later. Pure.
 *
 * @param string     $charged  orders.charged_currency
 * @param string     $base     the base's code as the request read it
 * @param array|null $move     pg_base_move_decode()
 * @param int        $began    when the request began
 * @return array  charged_currency, charged_rate
 */
function pg_base_move_request_values($charged, $base, $move, $began)
{
    if (!is_array($move) || (pg_order_currency_code($charged) !== '') || (pg_order_currency_code($base) !== $move['old'])
        || (!pg_base_move_is_open($move) && ((int) $move['finished'] < (int) $began))) {
        return array();
    }

    return array('charged_currency' => $move['old'], 'charged_rate' => $move['rate']);
}

/**
 * The currency columns of an order whose payment was asked in $asked, in a
 * request of the new base, array() when they stay as they are. An order
 * without a currency whose payment was asked in the old base was priced in
 * it. A cart the job took for one paying in the old base, but whose payment
 * was asked in the new one (started between the save and the job), is in the
 * new. Pure.
 *
 * @param string     $charged  orders.charged_currency
 * @param string     $asked    the payment's currency
 * @param string     $base     the base's code as the request read it
 * @param array|null $move     pg_base_move_decode()
 * @return array  charged_currency, charged_rate
 */
function pg_base_move_asked_values($charged, $asked, $base, $move)
{
    $charged = pg_order_currency_code($charged);
    $asked = pg_order_currency_code($asked);

    if (!is_array($move) || (pg_order_currency_code($base) !== $move['new'])) {
        return array();
    }

    if (($charged === '') && ($asked === $move['old'])) {
        return array('charged_currency' => $move['old'], 'charged_rate' => $move['rate']);
    }

    if (($charged === $move['old']) && ($asked === $move['new'])) {
        return array('charged_currency' => $move['new'], 'charged_rate' => '1.00000000');
    }

    return array();
}

/**
 * pg_base_move_asked_values() of a payment a service's message reports for
 * an order still incomplete: only of the order's own payment, taken for its
 * whole total (pg_payment_notify_matches_order()). Pure.
 *
 * @param array      $answer  pg_payment_answer() of notify(), its currency in raw.currency
 * @param array|null $order   pg_payment_notify_order()
 * @param string     $base    the base's code as the request read it
 * @param array|null $move    pg_base_move_decode()
 * @return array  charged_currency, charged_rate
 */
function pg_base_move_message_values(array $answer, $order, $base, $move)
{
    $asked = pg_base_move_message_currency($answer, $order);

    if (($asked === '') || !pg_payment_notify_matches_order($answer, $order, $asked)) {
        return array();
    }

    return pg_base_move_asked_values($order['charged_currency'] ?? '', $asked, $base, $move);
}

/**
 * The currency a message names for a payment taken for an order still
 * incomplete, '' for any other message. Pure.
 *
 * @param array      $answer
 * @param array|null $order
 * @return string
 */
function pg_base_move_message_currency(array $answer, $order)
{
    if (empty($answer['success']) || !in_array($answer['status'] ?? '', array('paid', 'authorized'), true)
        || !is_array($order) || ((string) ($order['status'] ?? '') !== 'incomplete')) {
        return '';
    }

    return pg_order_currency_code($answer['raw']['currency'] ?? '');
}

/**
 * The currency an order's payment is asked in now: its own, else the base's.
 *
 * @param array $order
 * @return string
 */
function pg_base_move_order_currency(array $order)
{
    return pg_order_amount_currency($order, defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '');
}

/**
 * The move's record as it is stored now, null when there is none or the
 * orders cannot name a currency.
 *
 * @return array|null
 */
function pg_base_move_now()
{
    return pg_order_charged_ready() ? pg_base_move_decode((string) pg_base_move_read()) : null;
}

/**
 * The columns pg_order_complete() adds to its own. One small read, of the
 * record as it is now: the request began before the move, so nothing it read
 * earlier tells it. The order is read only when the request is of the old
 * base.
 *
 * @param int $order_id
 * @return array  charged_currency, charged_rate; array() for none
 */
function pg_base_move_completion_values($order_id)
{
    $move = pg_base_move_now();
    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $began = (int) ($_SERVER['REQUEST_TIME'] ?? 0);

    if (pg_base_move_request_values('', $base, $move, $began) === array()) {
        return array();
    }

    $order = db_item("SELECT charged_currency FROM orders WHERE id = '" . (int) $order_id . "'");

    return is_array($order) ? pg_base_move_request_values($order['charged_currency'], $base, $move, $began) : array();
}

/**
 * Writes the columns on an order still incomplete that has the currency it
 * was read with.
 *
 * @param array $order   id, charged_currency
 * @param array $values  charged_currency, charged_rate; array() writes nothing
 * @return array  the order with them
 */
function pg_base_move_order_keep(array $order, array $values)
{
    if (($values === array()) || empty($order['id'])) {
        return $order;
    }

    db_q("UPDATE orders SET charged_currency = ?, charged_rate = ? WHERE id = ? AND status = 'incomplete' AND charged_currency = ?",
        array($values['charged_currency'], $values['charged_rate'], (string) (int) $order['id'], (string) ($order['charged_currency'] ?? '')));

    return $values + $order;
}

/**
 * The order a service's message is about, in the currency its payment was
 * asked in, written on it when the move left it out. No query unless the
 * payment's currency is another than the order's.
 *
 * @param array      $answer  pg_payment_answer() of notify()
 * @param array|null $order   pg_payment_notify_order()
 * @return array|null  $order
 */
function pg_base_move_message_order(array $answer, $order)
{
    $asked = pg_base_move_message_currency($answer, $order);

    if (($asked === '') || ($asked === pg_base_move_order_currency($order))) {
        return $order;
    }

    return pg_base_move_order_keep($order, pg_base_move_message_values($answer, $order, (string) BASE_CURRENCY_CODE, pg_base_move_now()));
}

/**
 * The columns of the order a visitor returns to from a payment page, from
 * the currency the payment was asked in. No query unless it is another than
 * the order's.
 *
 * @param array|null $order  the orders row
 * @param array|null $state  what pg_payment_call() kept: currency
 * @return array  charged_currency, charged_rate; array() for none
 */
function pg_base_move_return_values($order, $state)
{
    $asked = is_array($state) ? pg_order_currency_code($state['currency'] ?? '') : '';

    if (($asked === '') || !is_array($order) || !defined('BASE_CURRENCY_CODE') || ($asked === pg_base_move_order_currency($order))) {
        return array();
    }

    return pg_base_move_asked_values($order['charged_currency'] ?? '', $asked, (string) BASE_CURRENCY_CODE, pg_base_move_now());
}
