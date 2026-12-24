<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The payment an order still incomplete was sent away with, asked about
 * before another one is started. The money may have been taken though the
 * store never heard of it: the buyer closed the page, or the answer was lost.
 *
 * orders.transaction_id keeps what the order was sent away with until the
 * payment is known, and names its service by its shape, so the provider that
 * may have taken the payment is asked, whichever one the store has now and
 * whichever way the buyer pays now. What it answers is settled by its driver
 * (the 'earlier' operation, includes/payments/driver.php).
 *
 * PayTR is not asked: its own message completes the order by the order id in
 * its payment number (includes/payments/callback.php).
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
 * The driver to ask about the payment an incomplete order keeps. Pure.
 *
 * @param array|null $order status, transaction_id, payment_method
 * @return string driver key, '' when there is nothing to ask about
 */
function pg_payment_earlier_driver($order)
{
    if (!is_array($order) || ((string) ($order['status'] ?? '') !== 'incomplete')) {
        return '';
    }

    $payment = (string) ($order['transaction_id'] ?? '');

    if (preg_match('/^iyzico-(card|bank|page)-/', $payment, $match) === 1) {
        return ($match[1] === 'page') ? 'pay_with_iyzico' : 'iyzico';
    }

    if (strpos($payment, 'pi_') === 0) {
        return 'stripe';
    }

    return (((string) ($order['payment_method'] ?? '') === 'PayPal Checkout') && (preg_match('/^[A-Z0-9]{1,36}$/D', $payment) === 1)) ? 'paypal' : '';
}

/**
 * Asks about an order's earlier payment before a new one is started, and
 * settles it. Stripe and PayPal ask about their own when they are the ones
 * about to take the new one.
 *
 * @param array  $order  the orders row
 * @param int    $amount hundredths the order totals now
 * @param string $key    the driver about to be asked, '' for none
 * @param array  $states driver key => what the visit keeps for its return
 * @param array  $io     stand-ins for tests: call(key, args), change(order id,
 *                       from, to)
 * @return array answer (pg_payment_answer() to act on in place of the new
 *               payment, null to go on), driver and method (whose answer it
 *               is), log (lines to write when going on), order (the row as it
 *               is now)
 */
function pg_payment_earlier($order, $amount, $key, $states, $io = array())
{
    $go_on = array('answer' => null, 'driver' => '', 'method' => '', 'log' => array(), 'order' => $order);
    $driver = pg_payment_earlier_driver($order);

    if (($driver === '') || (($driver === (string) $key) && in_array($driver, array('stripe', 'paypal'), true))) {
        return $go_on;
    }

    $io += array(
        'call'   => function ($driver, $args) {
            return pg_payment_call($driver, 'earlier', $args);
        },
        'change' => 'pg_payment_wait_change',
    );

    $state = (is_array($states) && isset($states[$driver]) && is_array($states[$driver])) ? $states[$driver] : array();
    $answer = call_user_func($io['call'], $driver, array($order, (int) $amount, array('driver' => (string) $key, 'state' => $state)));

    if ($answer['success'] && ($answer['status'] === 'none')) {
        // Only the request that lets the payment go starts the next one.
        // Another service's id stays until a new payment replaces it: a late
        // message of that service still finds the order by it.
        if (in_array($driver, array('iyzico', 'pay_with_iyzico'), true)) {
            if (!call_user_func($io['change'], (int) $order['id'], (string) $order['transaction_id'], '')) {
                return array('answer' => pg_payment_failure(pg_payment_wait_busy_sentence()), 'driver' => $driver) + $go_on;
            }

            $order['transaction_id'] = '';
        }

        return array('log' => $answer['log'], 'order' => $order) + $go_on;
    }

    // The visitor may still come back from the page that payment is on.
    if (!$answer['success'] && ($answer['state'] === array())) {
        $answer['state'] = $state;
    }

    $definition = pg_payment_driver($driver);

    return array(
        'answer' => $answer,
        'driver' => $driver,
        'method' => (is_array($definition) && ($definition['kind'] === 'redirect')) ? (string) $definition['method'] : 'Credit/Debit Card',
    ) + $go_on;
}

/**
 * Changes the payment an incomplete order keeps, only from what this request
 * read: of two requests one succeeds.
 *
 * @param int    $order_id
 * @param string $from
 * @param string $to
 * @return bool
 */
function pg_payment_wait_change($order_id, $from, $to)
{
    db_q("UPDATE orders SET transaction_id = ? WHERE id = ? AND status = 'incomplete' AND COALESCE(transaction_id, '') = ?",
        array((string) $to, (string) (int) $order_id, (string) $from)) or output_error('Query failed.');

    return mysqli_affected_rows(db::$con) === 1;
}

/**
 * Lets one request at a time pay an order: a second tab waits for the first
 * one's answer, then finds the order as that left it. Held until
 * pg_payment_order_unlock() or the end of the request.
 *
 * @param int $order_id
 * @param int $seconds  how long to wait
 * @return bool false while another request pays the order
 */
function pg_payment_order_lock($order_id, $seconds = 20)
{
    if ((int) $order_id <= 0) {
        return true;
    }

    // GET_LOCK names belong to the whole database server, hence the database.
    $got = db_value('SELECT GET_LOCK(' . pg_payment_order_lock_name($order_id) . ', ' . (int) $seconds . ')');

    // NULL is a server that cannot lock: the order's own change decides then.
    return (string) $got !== '0';
}

/**
 * @param int $order_id
 * @return void
 */
function pg_payment_order_unlock($order_id)
{
    if ((int) $order_id > 0) {
        db_value('SELECT RELEASE_LOCK(' . pg_payment_order_lock_name($order_id) . ')');
    }
}

/**
 * The lock's name, as SQL. Pure.
 *
 * @param int $order_id
 * @return string
 */
function pg_payment_order_lock_name($order_id)
{
    return "CONCAT('pg_pay_', MD5(CONCAT(DATABASE(), ':', " . (int) $order_id . ")))";
}

/**
 * What a buyer reads who pays an order another request is paying.
 *
 * @return string
 */
function pg_payment_wait_busy_sentence()
{
    return lang('Another payment for this order is being processed right now, so nothing new was charged. Please wait a moment and check your order before you pay again.');
}
