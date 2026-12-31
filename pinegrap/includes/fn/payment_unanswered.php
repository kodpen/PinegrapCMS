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
 * The mark takes the place of what the field held before. A refusal puts that
 * back, as this request read it. Staff who take the mark off later put back
 * what the mark itself carries: the token of a PayPal Express payment, nothing
 * for the other ways, whose earlier value was settled before the charge.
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
 * The mark as the screens, exports and the API show orders.transaction_id: it
 * is no transaction number. Pure.
 *
 * @param mixed $transaction_id
 * @return string '' for a mark
 */
function pg_payment_unanswered_shown($transaction_id)
{
    return (pg_payment_unanswered_read($transaction_id) === null) ? (string) $transaction_id : '';
}

/**
 * The orders without a mark, as SQL. Pure.
 *
 * @return string a condition over `orders`
 */
function pg_payment_unanswered_none_sql()
{
    return "(COALESCE(orders.transaction_id, '') NOT LIKE 'unanswered-%')";
}

/**
 * Whether cURL failed before the request left the server. A timeout may have
 * sent it, unless the transfer says that nothing went out, or cURL's words
 * say that the name was not resolved or no connection stood. Pure.
 *
 * @param int      $errno        curl_errno()
 * @param int|null $request_size CURLINFO_REQUEST_SIZE, null when not known
 * @param string   $error        curl_error()
 * @return bool
 */
function pg_payment_unanswered_never_left($errno, $request_size = null, $error = '')
{
    // No proxy, host or connection, or no TLS session.
    if (in_array((int) $errno, array(5, 6, 7, 35, 51, 58, 59, 60, 77), true)) {
        return true;
    }

    if ($request_size !== null) {
        return ((int) $errno !== 0) && ((int) $request_size === 0);
    }

    return ((int) $errno === 28) && (preg_match('/^(Resolving|Connection) timed out/', (string) $error) === 1);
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
    // field => what it says at a refusal, every one of them; '' is the whole
    // answer. Classic Stripe answers with an exception
    // (pg_payment_stripe_classic_unclear()).
    // Payflow -1: no connection to the host; 104: the processor did not
    // answer; 126: held for review. PayPal 10001: its internal error; 10415:
    // the token was paid already.
    $paypal = array('ACK' => '/^Failure(WithWarning)?$/D', 'L_ERRORCODE0' => '/^(?!(10001|10415)$)[0-9]+$/D');
    $refusals = array(
        'authorizenet'  => array('' => '/^[\s"|]*[23](\.0)?[\s"|]*,/'),
        'clearcommerce' => array('' => '/<CcErrCode DataType="S32">(?!1<)[^<]+<|^(?!.*<CcErrCode ).*<Text DataType="String">[^<]+</s'),
        'firstdata'     => array('' => '/<(r_error|r_message)>[^<]+</'),
        'payflow'       => array('RESULT' => '/^(-1|(?!(104|126)$)[1-9][0-9]*)$/D'),
        'paymentspro'   => $paypal,
        'express'       => $paypal,
        'sage'          => array('' => '/^\x02[EX]/'),
    );

    $fields = is_array($answer) ? $answer : array('' => $answer);

    foreach ($refusals[$way] ?? array() as $field => $says) {
        if (!isset($fields[$field]) || !is_scalar($fields[$field]) || (preg_match($says, (string) $fields[$field]) !== 1)) {
            return false;
        }
    }

    return isset($refusals[$way]);
}

/**
 * When the marked charge was sent, as staff read it.
 *
 * @param array $mark pg_payment_unanswered_read()
 * @return string
 */
function pg_payment_unanswered_when($mark)
{
    return get_absolute_time(array('timestamp' => (int) $mark['at'], 'format' => 'plain_text'));
}

/**
 * The answer for a try to pay an order that has the mark: nothing new is
 * started. Its line is what the staff are alerted with, since the request that
 * put the mark may have ended before it told anyone.
 *
 * @param array $order the orders row
 * @return array pg_payment_answer()
 */
function pg_payment_unanswered_met($order)
{
    $mark = pg_payment_unanswered_read($order['transaction_id'] ?? '');

    return pg_payment_answer('', pg_payment_return_unanswered(pg_payment_unanswered_ways()[$mark['way']], (int) $order['id'], pg_payment_unanswered_when($mark), array()));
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

    if (pg_payment_unanswered_never_left($errno, $request_size, $error)) {
        pg_payment_unanswered_lift();

        return;
    }

    $detail = ((int) $errno !== 0) ? 'cURL ' . (int) $errno . ': ' . $error : (string) $error;
    $answer = pg_payment_return_unanswered(pg_payment_unanswered_ways()[$held['way']], (int) $held['order']['id'], ($detail !== '') ? $detail : '-', array());

    call_user_func($held['io']['log'], $answer['log'][0]);
    call_user_func($held['io']['alert'], $answer['log'][0], $held['order']);
    call_user_func($held['io']['keep'], (int) $held['order']['id']);
    pg_payment_unanswered_held(false);
    call_user_func($held['io']['leave'], $answer['error']);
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

/**
 * Takes the mark off an order for a member of staff who looked at the
 * provider's own screen. Only the mark that was shown, only on an incomplete
 * order, and not while a request pays it.
 *
 * @param int    $order_id
 * @param string $mark     the mark the screen showed
 * @param array  $io       stand-ins for tests: lock(order id), unlock(order
 *                         id), change(order id, from, to), stock(order id),
 *                         log(line)
 * @return array ok, text (plain)
 */
function pg_payment_unanswered_staff_lift($order_id, $mark, $io = array())
{
    $io += array(
        'lock'   => function ($order_id) {
            return pg_payment_order_lock($order_id, 0);
        },
        'unlock' => 'pg_payment_order_unlock',
        'change' => 'pg_payment_wait_change',
        'stock'  => function ($order_id) {
            pg_stock_hold_unclear($order_id, false);
        },
        'log'    => 'log_activity',
    );
    $read = pg_payment_unanswered_read($mark);

    if (($read !== null) && !call_user_func($io['lock'], (int) $order_id)) {
        return array('ok' => false, 'text' => lang('A payment for this order is being processed right now. Open the order again in a few minutes.'));
    }

    $done = ($read !== null) && call_user_func($io['change'], (int) $order_id, (string) $mark, $read['token']);

    if ($done) {
        call_user_func($io['stock'], (int) $order_id);
        call_user_func($io['log'], pg_log_lang(array(
            'string' => 'Order #{var:1} can be paid again: the payment sent to {var:2} on {var:3}, which had no answer, was checked on {var:2}\'s own screen.',
            'vars'   => array((int) $order_id, pg_payment_unanswered_ways()[$read['way']], pg_payment_unanswered_when($read)))));
    }

    if ($read !== null) {
        call_user_func($io['unlock'], (int) $order_id);
    }

    return $done
        ? array('ok' => true, 'text' => lang('The order can be paid again.'))
        : array('ok' => false, 'text' => lang('The payment of this order has changed since this page was opened. Nothing was changed.'));
}
