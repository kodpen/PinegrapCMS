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
 * A payment that was started is always asked about before its order is
 * closed: by the checkout, a form's fee and a booking's deposit
 * (pg_payment_earlier()), and before an open order is deleted
 * (pg_payment_earlier_before_delete()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_current.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_unanswered.php');

/**
 * The driver to ask about the payment an incomplete order keeps. Pure.
 *
 * @param array|null $order status, transaction_id, payment_method
 * @return string driver key, '' when there is nothing to ask about;
 *                'unanswered' for a charge of a way that cannot be asked
 *                (payment_unanswered.php)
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

    if (preg_match('/^PG[1-9][0-9]{0,18}T[0-9]{1,12}(K[0-9a-f]{16})?$/D', $payment) === 1) {
        return 'paytr';
    }

    if (pg_payment_unanswered_read($payment) !== null) {
        return 'unanswered';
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
 *                       from, to), alert(line, subject)
 * @return array answer (pg_payment_answer() to act on in place of the new
 *               payment, null to go on), driver and method (whose answer it
 *               is), log (lines to write when going on), order (the row as it
 *               is now), unpaid (true once the service said that nothing of
 *               it is left; false with a null answer when it was not asked)
 */
function pg_payment_earlier($order, $amount, $key, $states, $io = array())
{
    $go_on = array('answer' => null, 'driver' => '', 'method' => '', 'log' => array(), 'order' => $order, 'unpaid' => false);
    $driver = pg_payment_earlier_driver($order);
    $io += array(
        'alert' => function ($line, $subject) {
            // Read by the staff, so in the software language.
            return pg_staff_lang(function () use ($line, $subject) {
                return pg_ops_alert('payment_notice', $line, $subject);
            });
        },
    );

    if (($driver === '') || (($driver === (string) $key) && in_array($driver, array('stripe', 'paypal'), true))) {
        return $go_on;
    }

    if ($driver === 'unanswered') {
        return array(
            'answer' => pg_payment_unanswered_met($order),
            'driver' => $driver,
            'method' => (pg_payment_unanswered_read($order['transaction_id'])['way'] === 'express') ? 'PayPal Express Checkout' : 'Credit/Debit Card',
        ) + $go_on;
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

        return array('log' => $answer['log'], 'order' => $order, 'unpaid' => true) + $go_on;
    }

    // The account may not ask at all: told once a day, not for every order
    // (pg_payment_unclear_line() then has nothing left to tell).
    if (!$answer['success'] && (($answer['raw']['alert'] ?? '') !== '')) {
        $io['alert']($answer['raw']['alert'], 'inquiry_' . $driver);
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
 * How an order keeps the payment a driver opens before it takes the money, for
 * a driver whose service gives the payment an id first. Part of authorize()'s
 * $payment.
 *
 * @param array         $order the orders row
 * @param callable|null $write writes the id with whatever the caller knows of
 *                             the order (id); null writes the id alone
 * @return array opened (id): false when the order did not take it, and the
 *               money is then not taken; dropped (id): after a definite
 *               refusal the order keeps no payment again
 */
function pg_payment_order_keeps($order, $write = null)
{
    $order_id = (int) ($order['id'] ?? 0);

    return array(
        'opened'  => function ($id) use ($order, $order_id, $write) {
            if ($write !== null) {
                $write($id);
            } else {
                pg_payment_wait_change($order_id, (string) ($order['transaction_id'] ?? ''), $id);
            }

            return (string) db_value("SELECT transaction_id FROM orders WHERE id = '" . $order_id . "' AND status = 'incomplete'") === (string) $id;
        },
        'dropped' => function ($id) use ($order_id) {
            pg_payment_wait_change($order_id, $id, '');
        },
    );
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

/**
 * The answer of an earlier payment that was taken, does not pay the order as
 * it is now and could not be given back: nothing new is started, and the
 * staff are told (pg_payment_unclear_line() reads the last line).
 *
 * @param int    $order_id
 * @param array  $log     lines, the last one what the staff have to do
 * @param string $message the service's words
 * @return array
 */
function pg_payment_earlier_kept($order_id, $log, $message)
{
    $log = array_values((array) $log);
    $line = (string) end($log);

    // The alert names the order, whichever line the service's driver wrote.
    if (($line !== '') && (strpos($line, '#' . (int) $order_id) === false)) {
        $log[count($log) - 1] = pg_log_lang(array('string' => 'Order #{var:1}: {var:2}', 'vars' => array((int) $order_id, $line)));
    }

    return array(
        'log' => $log,
    ) + pg_payment_unclear(
        lang('An earlier payment for this order was taken for another total and could not be given back automatically, so nothing new was charged. Please contact the store before you pay again.'),
        array('message' => (string) $message, 'kept' => true));
}

/**
 * The answer while a service does not say what became of an earlier payment.
 *
 * @param string $service  its name
 * @param int    $order_id
 * @param string $payment  the payment's own number
 * @param string $message  what came back
 * @return array
 */
function pg_payment_earlier_unknown($service, $order_id, $payment, $message)
{
    return array(
        'log' => array(pg_log_lang(array(
            'string' => '{var:1} did not say whether the earlier payment {var:2} of order #{var:3} was taken. Look for it on {var:1}\'s own screen before the customer pays again. {var:4}',
            'vars'   => array((string) $service, (string) $payment, (int) $order_id, (string) $message)))),
    ) + pg_payment_unclear(
        lang('No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.'),
        array('message' => (string) $message));
}

/**
 * What a person reads whose deletion found the order paid.
 *
 * @return string
 */
function pg_payment_earlier_taken_text()
{
    return lang('The payment of this order was taken, so it was not deleted. Open the order to see its state.');
}

/**
 * Whether the Site Log has a line of a pattern since a moment.
 *
 * @param string $pattern with % for any text
 * @param int    $since   Unix time
 * @return bool
 */
function pg_payment_earlier_log_has($pattern, $since)
{
    return (string) db_value("SELECT log_id FROM log WHERE (log_timestamp >= '" . (int) $since . "') AND (log_description LIKE '" . e((string) $pattern) . "') LIMIT 1") !== '';
}

/**
 * Settles the payment an open order was sent away with before the order is
 * deleted. One taken for its total completes the order, which is then not
 * deleted; one for another total is given back. When the service does not
 * say, or the money cannot be given back, the deletion goes on: the staff
 * read what is unknown, and one alert names it. A service that did not
 * answer is not asked again in the same request.
 *
 * @param array $order the orders row
 * @param array $io    stand-ins for tests: earlier(order, amount), complete(
 *                     order, answer, driver), log(line), alert(line, order)
 * @return array delete (bool), message (why it was not deleted, or what is
 *               unknown; '' for nothing to say)
 */
function pg_payment_earlier_before_delete($order, $io = array())
{
    static $silent = array();

    $driver = pg_payment_earlier_driver($order);

    if ($driver === '') {
        return array('delete' => true, 'message' => '');
    }

    $io += array(
        'earlier'  => function ($order, $amount) {
            return pg_payment_earlier($order, $amount, '', array());
        },
        'complete' => function ($order, $answer, $driver) {
            return pg_order_complete_from_payment((int) $order['id'], (string) $answer['status'], array(
                'amount' => $answer['amount'], 'installments' => $answer['installments'], 'card_brand' => $answer['card_brand'], 'transaction_id' => $answer['transaction_id'],
            ), $driver);
        },
        'log'      => function ($line) {
            log_activity($line);
        },
        'alert'    => function ($line, $order) {
            return pg_payment_unclear_alert($line, $order, false);
        },
    );

    $unknown = lang(array(
        'string' => 'Order {var:1} was sent to a payment at {var:2}, and it is not known whether the money was taken. Check payment {var:3} on {var:2}\'s own screen.',
        'vars'   => array((int) $order['id'], pg_payment_log_name($driver), (string) $order['transaction_id'])));

    if ($driver === 'unanswered') {
        $unknown = pg_payment_unanswered_met($order)['log'][0];
    }

    if (isset($silent[$driver]) || ($driver === 'unanswered')) {
        $io['log']($unknown);
        $io['alert']($unknown, $order);

        return array('delete' => true, 'message' => $unknown);
    }

    $earlier = $io['earlier']($order, (int) round((float) ($order['total'] ?? 0)));
    $answer = $earlier['answer'];

    foreach (($answer === null) ? $earlier['log'] : $answer['log'] as $line) {
        $io['log']($line);
    }

    if ($answer === null) {
        return array('delete' => true, 'message' => '');
    }

    if ($answer['success'] && in_array($answer['status'], array('paid', 'authorized', 'pending'), true)) {
        $completed = $io['complete']($order, $answer, $driver);

        if ($completed['status'] === 'completed') {
            return array('delete' => false, 'message' => lang(array(
                'string' => 'The payment of this order was taken, so it was not deleted: it is now order {var:1}.',
                'vars'   => array($completed['order_number']))));
        }

        if ($completed['status'] === 'refused') {
            $line = pg_log_lang(array(
                'string' => 'Order #{var:1} was paid by payment {var:2} at {var:3}, but could not be completed: {var:4}. It was not deleted. Check the payment on {var:3}\'s own screen.',
                'vars'   => array((int) $order['id'], $answer['transaction_id'], pg_payment_log_name($driver), $completed['reason'])));
            $io['log']($line);
            $io['alert']($line, $order);
        }

        return array('delete' => false, 'message' => pg_payment_earlier_taken_text());
    }

    if (!empty($answer['raw']['kept'])) {
        $unknown = lang(array(
            'string' => 'Order {var:1} was paid by payment {var:3} at {var:2} for another total, and the money could not be given back automatically. Refund it on {var:2}\'s own screen.',
            'vars'   => array((int) $order['id'], pg_payment_log_name($driver), (string) $order['transaction_id'])));
    } elseif (!empty($answer['unclear'])) {
        $silent[$driver] = true;
    }

    if (!empty($answer['unclear'])) {
        $io['alert'](pg_payment_unclear_line($driver, (int) $order['id'], $answer), $order);
    }

    return array('delete' => true, 'message' => $unknown);
}
