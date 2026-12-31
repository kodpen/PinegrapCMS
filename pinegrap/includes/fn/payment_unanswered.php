<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guard against a second charge after one nobody answered, for the
 * payment ways that cannot be asked what became of a payment: the card
 * gateways of submit_order.php that are no drivers, and PayPal Express
 * Checkout.
 *
 * The order is marked before the charge leaves: orders.transaction_id, which
 * keeps a started payment's reference until the payment is known, holds
 * 'unanswered-<way>-<Unix time>'. A definite answer takes the mark off; while
 * it stands the order starts no other charge, whichever way it is paid
 * (pg_payment_earlier()).
 *
 * The gateway bodies call pg_payment_unanswered_no_answer() where no answer
 * came and pg_payment_unanswered_refused() where one did. Neither returns
 * while the money may have been taken.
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
 * The ways, key => the name staff read. Pure.
 *
 * @return array
 */
function pg_payment_unanswered_ways()
{
    return array(
        'authorizenet'  => 'Authorize.Net',
        'clearcommerce' => 'ClearCommerce',
        'firstdata'     => 'First Data Global Gateway',
        'payflow'       => 'PayPal Payflow Pro',
        'paymentspro'   => 'PayPal Payments Pro',
        'sage'          => 'Sage',
        'stripeclassic' => 'Stripe',
        'express'       => 'PayPal Express Checkout',
    );
}

/**
 * The way a checkout request charges through. Express takes the money on the
 * buyer's return alone. Pure.
 *
 * @param string $method  the payment method
 * @param string $gateway the Payment Gateway value
 * @param string $mode    the request's mode
 * @return string '' when the request charges through none of them
 */
function pg_payment_unanswered_way($method, $gateway, $mode)
{
    if ($method === 'PayPal Express Checkout') {
        return ($mode === 'paypal_express_checkout_return') ? 'express' : '';
    }

    return ($method === 'Credit/Debit Card') ? (string) array_search((string) $gateway, pg_payment_unanswered_ways(), true) : '';
}

/**
 * The mark's value. Express keeps its token in it, so the buyer's return
 * opened again is still known as the order's own. Pure.
 *
 * @param string $way
 * @param string $token Express: the payment's token
 * @param int    $now
 * @return string at most 50 characters
 */
function pg_payment_unanswered_value($way, $token, $now)
{
    $token = (($way === 'express') && (preg_match('/^EC-[A-Z0-9]{1,24}$/D', (string) $token) === 1)) ? (string) $token : '';

    return 'unanswered-' . (($token !== '') ? $token : $way) . '-' . (int) $now;
}

/**
 * Reads a mark. Pure.
 *
 * @param string|null $transaction_id
 * @return array|null way, token, at; null when it is no mark
 */
function pg_payment_unanswered_read($transaction_id)
{
    if (preg_match('/^unanswered-(EC-[A-Z0-9]{1,24}|[a-z]+)-([0-9]{1,12})$/D', (string) $transaction_id, $match) !== 1) {
        return null;
    }

    $token = (strpos($match[1], 'EC-') === 0) ? $match[1] : '';
    $way = ($token !== '') ? 'express' : $match[1];

    return isset(pg_payment_unanswered_ways()[$way]) ? array('way' => $way, 'token' => $token, 'at' => (int) $match[2]) : null;
}

/**
 * Whether cURL failed before the request left the server. A timeout may have
 * sent it, unless the transfer says that nothing went out. Pure.
 *
 * @param int      $errno        curl_errno()
 * @param int|null $request_size CURLINFO_REQUEST_SIZE, null when not known
 * @return bool
 */
function pg_payment_unanswered_never_left($errno, $request_size = null)
{
    // No proxy, host or connection, or no TLS session.
    return in_array((int) $errno, array(5, 6, 7, 35, 51, 58, 59, 60, 77), true)
        || (((int) $errno !== 0) && ($request_size !== null) && ((int) $request_size === 0));
}

/**
 * Whether a gateway's answer is a definite refusal: nothing was taken. A
 * payment held for review, a processor that did not answer the gateway, a
 * server error and a page that is not the gateway's answer are not. Pure.
 *
 * @param string       $way
 * @param string|array $answer the answer as the gateway's body has it; an
 *                             array for the ways that answer in name=value
 * @return bool
 */
function pg_payment_unanswered_is_refusal($way, $answer)
{
    $text = is_string($answer) ? $answer : '';
    $fields = is_array($answer) ? $answer : array();

    switch ($way) {
        case 'authorizenet':
            return preg_match('/^[\s"|]*[23](\.0)?[\s"|]*,/', $text) === 1;

        case 'clearcommerce':
            return preg_match('/<(CcErrCode DataType="S32"|Text DataType="String")>[^<]+</', $text) === 1;

        case 'firstdata':
            return preg_match('/<(r_error|r_message)>[^<]+</', $text) === 1;

        case 'payflow':
            $result = $fields['RESULT'] ?? '';

            // -1: no connection to the host. 104: the processor did not
            // answer. 126: held for review.
            return is_scalar($result) && (preg_match('/^-?[0-9]+$/D', (string) $result) === 1)
                && (((int) $result > 0) || ((int) $result === -1)) && !in_array((int) $result, array(104, 126), true);

        case 'paymentspro':
        case 'express':
            // 10001: PayPal's internal error. 10415: the token was paid already.
            return in_array($fields['ACK'] ?? '', array('Failure', 'FailureWithWarning'), true)
                && !in_array((string) ($fields['L_ERRORCODE0'] ?? ''), array('', '10001', '10415'), true);

        case 'sage':
            return preg_match('/^\x02[EX]/', $text) === 1;
    }

    return false;
}

/**
 * The mark this request put on an order, until its charge has an answer.
 *
 * @param array|null|false $set a mark to keep, false to forget it
 * @return array|null order, from, mark, way, io
 */
function pg_payment_unanswered_held($set = null)
{
    static $held = null;

    if ($set !== null) {
        $held = ($set === false) ? null : $set;
    }

    return $held;
}

/**
 * Marks an order before its charge leaves. Under the order's payment lock.
 *
 * @param array  $order the orders row as this request read it
 * @param string $way
 * @param string $token Express: the payment's token
 * @param array  $io    leave(sentence): sends the buyer back and ends the
 *                      request; the rest are stand-ins for tests: change(order
 *                      id, from, to), started(order id), log(line), alert(line,
 *                      order), keep(order id), now
 * @return bool false when the order did not take the mark: no charge may leave
 */
function pg_payment_unanswered_begin($order, $way, $token, $io)
{
    $io += array(
        'change'  => 'pg_payment_wait_change',
        'started' => 'pg_order_payment_started_here',
        'log'     => 'log_activity',
        'alert'   => function ($line, $order) {
            return pg_payment_unclear_alert($line, $order, false);
        },
        'keep'    => function ($order_id) {
            pg_stock_hold_unclear($order_id, true);
        },
        'now'     => time(),
    );
    $from = (string) ($order['transaction_id'] ?? '');
    $mark = pg_payment_unanswered_value($way, $token, $io['now']);

    if (!call_user_func($io['change'], (int) $order['id'], $from, $mark)) {
        return false;
    }

    // The visit that started the payment keeps its cart.
    call_user_func($io['started'], (int) $order['id']);
    pg_payment_unanswered_held(array('order' => $order, 'from' => $from, 'mark' => $mark, 'way' => $way, 'io' => $io));

    return true;
}

/**
 * Takes this request's mark off: nothing was taken.
 *
 * @return void
 */
function pg_payment_unanswered_lift()
{
    $held = pg_payment_unanswered_held();

    if ($held !== null) {
        call_user_func($held['io']['change'], (int) $held['order']['id'], $held['mark'], $held['from']);
        pg_payment_unanswered_held(false);
    }
}

/**
 * No answer came to the charge. A request that never left takes the mark off
 * and goes on to the gateway's own error; for any other the mark and the held
 * units stay, the staff are told and the request ends here.
 *
 * @param int      $errno        cURL's number, 0 for none
 * @param string   $error        cURL's words, or what came instead of an answer
 * @param int|null $request_size CURLINFO_REQUEST_SIZE, null when not known
 * @return void
 */
function pg_payment_unanswered_no_answer($errno, $error, $request_size = null)
{
    $held = pg_payment_unanswered_held();

    if ($held === null) {
        return;
    }

    if (pg_payment_unanswered_never_left($errno, $request_size)) {
        pg_payment_unanswered_lift();

        return;
    }

    $detail = ((int) $errno !== 0) ? 'cURL ' . (int) $errno . ': ' . $error : (string) $error;
    $line = pg_log_lang(array(
        'string' => '{var:1} did not answer the payment of order #{var:2} ({var:3}): the money may have been taken. Look for the payment on {var:1}\'s own screen before the customer pays again.',
        'vars'   => array(pg_payment_unanswered_ways()[$held['way']], (int) $held['order']['id'], ($detail !== '') ? $detail : '-')));

    call_user_func($held['io']['log'], $line);
    call_user_func($held['io']['alert'], $line, $held['order']);
    call_user_func($held['io']['keep'], (int) $held['order']['id']);
    pg_payment_unanswered_held(false);
    call_user_func($held['io']['leave'], lang('No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.'));
}

/**
 * The gateway did not take the payment. The mark goes on a definite refusal;
 * an answer that does not say so counts as none.
 *
 * @param string|array|false|null $answer the answer as the gateway's body has it
 * @return void
 */
function pg_payment_unanswered_refused($answer)
{
    $held = pg_payment_unanswered_held();

    if ($held === null) {
        return;
    }

    if (pg_payment_unanswered_is_refusal($held['way'], $answer)) {
        pg_payment_unanswered_lift();
    } else {
        pg_payment_unanswered_no_answer(0, '');
    }
}
