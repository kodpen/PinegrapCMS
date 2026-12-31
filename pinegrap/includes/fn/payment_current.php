<?php
/**
 *
 * Pinegrap - Kodpen Web Solution Framework
 *
 * Money is taken only for the payment an order holds now: a return or a
 * message counts when its reference is the order's own current one
 * (orders.transaction_id). A cart opened after its payment ran out lets go of
 * that payment here, whichever driver it was at.
 *
 * What was let go of is kept as a row of iyzipay_3ds_state, the table of
 * started payments: the reference in conversation_id, PG_PAYMENT_LET_GO in
 * payment_id. No return ever claims such a row.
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
 * A reference its order let go of.
 */
const PG_PAYMENT_LET_GO = 'let go';

/**
 * One whose money came late and was dealt with: a message sent again does
 * nothing.
 */
const PG_PAYMENT_LET_GO_SETTLED = 'let go, settled';

/**
 * The old PayPal Express Checkout of submit_order.php, which is no driver, and
 * the mode it comes back with. Its reference is PayPal's token (EC-…).
 */
const PG_PAYMENT_EXPRESS = 'paypal_express';
const PG_PAYMENT_EXPRESS_MODE = 'paypal_express_checkout_return';

/**
 * A reference as it is compared. An iyzico mark is known by its conversation
 * id; the basket behind it is not posted back. The mark of a PayPal Express
 * charge without an answer (payment_unanswered.php) is known by its token. Pure.
 *
 * @param mixed $reference orders.transaction_id, or the reference of a return
 * @return string
 */
function pg_payment_reference_key($reference)
{
    $reference = is_scalar($reference) ? (string) $reference : '';

    if (preg_match('/^unanswered-(EC-[A-Z0-9]+)-[0-9]+$/D', $reference, $match) === 1) {
        return $match[1];
    }

    return (preg_match('/^iyzico-(?:card|bank)-[0-9]+/', $reference, $match) === 1) ? $match[0] : $reference;
}

/**
 * The reference a return is about: what the driver kept in the session, or
 * the conversation id iyzico's 3-D Secure page posts back. Pure.
 *
 * @param string $key    driver key
 * @param mixed  $state  what the driver kept for the return
 * @param mixed  $return $_POST
 * @return string '' when the return names none; the driver then refuses it
 */
function pg_payment_return_reference($key, $state, $return)
{
    $text = function ($values, $name) {
        return (is_array($values) && isset($values[$name]) && is_scalar($values[$name])) ? (string) $values[$name] : '';
    };

    switch ((string) $key) {
        case 'stripe':
            return ($text($state, 'setup_intent') !== '') ? $text($state, 'setup_intent') : $text($state, 'payment_intent');

        case 'paypal':
            return $text($state, 'paypal_order');

        case 'pay_with_iyzico':
            return ($text($state, 'token') !== '') ? 'iyzico-page-' . $text($state, 'token') : '';

        case 'iyzico':
            return (preg_match('/^[0-9]+$/D', $text($return, 'conversationId')) === 1) ? 'iyzico-bank-' . $text($return, 'conversationId') : '';
    }

    return '';
}

/**
 * The order a PayPal Express return is for: the one the visit started the
 * token's payment for, else the visit's cart. Pure.
 *
 * @param mixed $shop  $_SESSION['ecommerce']
 * @param mixed $token the request's token parameter
 * @return int 0 without a token or an order
 */
function pg_payment_express_return_order_id($shop, $token)
{
    if (!is_array($shop) || !is_string($token) || ($token === '')) {
        return 0;
    }

    $kept = $shop['paypal_express'] ?? null;

    if (is_array($kept) && isset($kept['order_id'], $kept['tokens']) && is_array($kept['tokens']) && in_array($token, $kept['tokens'], true)) {
        return (int) $kept['order_id'];
    }

    return (isset($shop['order_id']) && is_scalar($shop['order_id'])) ? (int) $shop['order_id'] : 0;
}

/**
 * Writes the token of a PayPal Express payment on its order, where a driver's
 * payment keeps its reference. Called under the order's payment lock, before
 * the visitor leaves for PayPal.
 *
 * @param int   $order_id
 * @param mixed $token the TOKEN of PayPal's answer
 * @return void
 */
function pg_payment_express_hold($order_id, $token)
{
    if (((int) $order_id <= 0) || !is_string($token) || ($token === '')) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');
    pg_order_payment_started_here($order_id);

    db_q("UPDATE orders SET transaction_id = ? WHERE id = ? AND status = 'incomplete'",
        array($token, (string) (int) $order_id)) or output_error('Query failed.');
}

/**
 * Whether a reference is the order's current one. An order that holds none
 * takes a payment it never wrote down (started before the update), but not
 * one it let go of.
 *
 * @param array         $order     the orders row, read under its payment lock
 * @param string        $reference
 * @param callable|null $let_go    whether the order let go of it: (reference)
 * @return bool
 */
function pg_payment_is_current($order, $reference, $let_go = null)
{
    $held = pg_payment_reference_key($order['transaction_id'] ?? '');

    if ($held !== '') {
        return $held === pg_payment_reference_key($reference);
    }

    return !call_user_func(($let_go === null) ? 'pg_payment_was_let_go' : $let_go, $reference);
}

/**
 * The row of a reference an order let go of.
 *
 * @param array $references
 * @return array|null id, order_id, conversation_id, payment_id
 */
function pg_payment_let_go_row($references)
{
    foreach ((array) $references as $reference) {
        $reference = pg_payment_reference_key($reference);

        if ($reference === '') {
            continue;
        }

        $result = db_q('SELECT id, order_id, conversation_id, payment_id FROM iyzipay_3ds_state WHERE conversation_id = ? AND payment_id IN (?, ?) ORDER BY id DESC LIMIT 1',
            array($reference, PG_PAYMENT_LET_GO, PG_PAYMENT_LET_GO_SETTLED)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        // The column compares without case, the services' ids do not.
        if (is_array($row) && ((string) $row['conversation_id'] === $reference)) {
            return $row;
        }
    }

    return null;
}

/**
 * Keeps a reference as let go of.
 *
 * @param int    $order_id
 * @param string $reference
 * @param string $as        PG_PAYMENT_LET_GO or PG_PAYMENT_LET_GO_SETTLED
 * @return void
 */
function pg_payment_let_go_mark($order_id, $reference, $as = PG_PAYMENT_LET_GO)
{
    db_q('INSERT INTO iyzipay_3ds_state (conversation_id, payment_id, order_id, subtotal_cents) VALUES (?, ?, ?, 0)',
        array(pg_payment_reference_key($reference), $as, (string) (int) $order_id)) or output_error('Query failed.');
}

/**
 * The payment a message is about, when its order let go of it. PayTR gives
 * each attempt a number of its own, of which the order holds the last alone:
 * with that one the order let go of every attempt before it. An attempt this
 * store did not start is left to the message's own answer.
 *
 * @param array      $answer pg_payment_answer() of notify()
 * @param array|null $order  pg_payment_notify_order()
 * @param array      $io     stand-ins: row(references), since(order id, Unix
 *                           time), started(answer)
 * @return array|null pg_payment_let_go_row(); id 0 for one without a row yet
 */
function pg_payment_let_go_find($answer, $order, $io = array())
{
    $io += array('row' => 'pg_payment_let_go_row', 'since' => 'pg_payment_let_go_since', 'started' => 'pg_payment_notify_attempt_started');

    // The payment the order holds is its own, whatever was let go of before.
    if (empty($answer['success']) || (is_array($order) && pg_payment_notify_own_payment($answer, (string) $order['transaction_id']))) {
        return null;
    }

    $payment = (string) $answer['transaction_id'];
    $related = (isset($answer['raw']['order_id']) && is_string($answer['raw']['order_id'])) ? $answer['raw']['order_id'] : '';
    $row = call_user_func($io['row'], array($payment, $related));
    $attempt = pg_payment_notify_attempt_order_id($answer);

    if (($row !== null) || ($attempt <= 0) || (call_user_func($io['started'], $answer) !== 'yes')
        || !call_user_func($io['since'], $attempt, (int) $answer['raw']['attempt_at'])) {
        return $row;
    }

    return array('id' => 0, 'order_id' => $attempt, 'conversation_id' => $payment, 'payment_id' => PG_PAYMENT_LET_GO);
}

/**
 * @param string $reference
 * @return bool
 */
function pg_payment_was_let_go($reference)
{
    return pg_payment_let_go_row(array($reference)) !== null;
}

/**
 * Whether an order let go of a payment after a moment: a visit that started
 * its payment before is not the one paying any more.
 *
 * @param int $order_id
 * @param int $since    Unix time
 * @return bool
 */
function pg_payment_let_go_since($order_id, $since)
{
    $result = db_q('SELECT id FROM iyzipay_3ds_state WHERE order_id = ? AND payment_id IN (?, ?) AND UNIX_TIMESTAMP(created_at) > ? LIMIT 1',
        array((string) (int) $order_id, PG_PAYMENT_LET_GO, PG_PAYMENT_LET_GO_SETTLED, (string) (int) $since)) or output_error('Query failed.');

    return is_array(mysqli_fetch_assoc($result));
}

/**
 * Lets go of the payment of an order whose cart is being opened. The only
 * place that does; pg_order_under_payment() calls it under the order's
 * payment lock, once nothing can come of the payment any more.
 *
 * @param array $order the orders row
 * @param array $io    stand-ins: mark(order id, reference), change(order id,
 *                     from, to), held(order id), log(line)
 * @return bool false when the order holds another payment by now
 */
function pg_payment_let_go($order, $io = array())
{
    $order_id = (int) ($order['id'] ?? 0);
    $payment = (string) ($order['transaction_id'] ?? '');

    if ($payment === '') {
        return true;
    }

    $io += array(
        'mark'   => 'pg_payment_let_go_mark',
        'change' => 'pg_payment_wait_change',
        'held'   => function ($order_id) {
            return (string) db_value("SELECT transaction_id FROM orders WHERE id = '" . (int) $order_id . "'");
        },
        'log'    => function ($line) {
            log_activity($line);
        },
    );

    // Marked first: a request that ends in between leaves an order that holds
    // the payment, never a payment nobody knows was let go of.
    $io['mark']($order_id, $payment);

    // iyzico's was taken off the order when it was ended there.
    if (!$io['change']($order_id, $payment, '') && ($io['held']($order_id) !== '')) {
        return false;
    }

    $io['log'](pg_log_lang(array(
        'string' => 'The cart of order #{var:1} was opened after its payment {var:2} had run out: the order let go of that payment, which cannot pay it any more.',
        'vars'   => array($order_id, $payment))));

    return true;
}

/**
 * What a buyer reads whose payment the order does not hold any more.
 *
 * @param bool $given_back the service had something of it to undo
 * @return string
 */
function pg_payment_not_current_sentence($given_back = false)
{
    return $given_back
        ? lang('This cart was taken over or closed while you were paying, so your payment was cancelled. If money was taken from you, it is on its way back.')
        : lang('This cart was taken over or closed while you were paying, so your payment was not accepted. Nothing was taken from you.');
}

/**
 * The answer to a return whose reference is not the order's current one.
 * PayPal (Express Checkout too) and iyzico's 3-D Secure take money only when
 * the store asks, which it does not. Stripe and iyzico's own page take it
 * themselves: they are asked, and what they took is given back.
 *
 * @param string        $key
 * @param array|null    $order     the orders row, null when it is gone
 * @param int           $order_id
 * @param string        $reference
 * @param callable|null $call      pg_payment_call() or a stand-in
 * @return array an answer: always a failure
 */
function pg_payment_not_current_answer($key, $order, $order_id, $reference, $call = null)
{
    $log = array(pg_log_lang(array(
        'string' => 'A return from {var:1} was not taken for order #{var:2}: the order does not hold payment {var:3} any more.',
        'vars'   => array(((string) $key === PG_PAYMENT_EXPRESS) ? 'PayPal Express Checkout' : pg_payment_log_name($key), (int) $order_id, (string) $reference))));
    $raw = array('not_current' => true);

    if (!in_array((string) $key, array('stripe', 'pay_with_iyzico'), true) || (strpos((string) $reference, 'seti_') === 0)) {
        return array('success' => false, 'error' => pg_payment_not_current_sentence(), 'log' => $log, 'raw' => $raw);
    }

    // As the earlier payment of an order that costs nothing: whatever was
    // taken is for another total, and goes back whole.
    $asked = array('id' => (string) (int) $order_id, 'status' => 'incomplete', 'transaction_id' => (string) $reference, 'total' => '0') + (is_array($order) ? $order : array());
    $answer = call_user_func(($call === null) ? 'pg_payment_call' : $call, $key, 'earlier', array($asked, 0, array('driver' => '', 'state' => array())));
    $log = array_merge($log, $answer['log']);

    if (!$answer['success'] && !empty($answer['unclear'])) {
        return array('success' => false, 'unclear' => true, 'error' => $answer['error'], 'log' => $log, 'raw' => $raw + $answer['raw']);
    }

    return array('success' => false, 'error' => pg_payment_not_current_sentence(count($log) > 1), 'log' => $log, 'raw' => $raw);
}

/**
 * Looks at a driver's return before the checkout writes anything: one whose
 * payment the order does not hold any more ends here, and the cart leaves the
 * visit, unless the payment it holds is a later one of the same visit (PayPal
 * Express Checkout in two tabs). Any other goes on with the order's payment
 * lock held to the end of the request, so nobody can open the cart in between.
 *
 * @param string $type_value order_preview or express_order
 * @param mixed  $mode       the request's mode parameter
 * @return void
 */
function pg_payment_return_hold($type_value, $mode)
{
    $express = is_scalar($mode) && ((string) $mode === PG_PAYMENT_EXPRESS_MODE);
    $key = is_scalar($mode) ? array_search((string) $mode, pg_payment_return_modes(), true) : false;

    if ($express) {
        $key = PG_PAYMENT_EXPRESS;
    } elseif (($key === false) || !pg_payment_load($key)) {
        return;
    }

    $shop = (isset($_SESSION['ecommerce']) && is_array($_SESSION['ecommerce'])) ? $_SESSION['ecommerce'] : array();
    $token = (isset($_GET['token']) && is_string($_GET['token'])) ? $_GET['token'] : '';
    $reference = $express ? $token : pg_payment_return_reference($key, $shop['payment_state'][$key] ?? array(), $_POST);

    if ($reference === '') {
        return;
    }

    if ($express) {
        $order_id = pg_payment_express_return_order_id($shop, $token);
    } elseif ($key === 'iyzico') {
        require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
        $row = pg_payment_iyzico_threeds_find((string) $_POST['conversationId']);
        $order_id = is_array($row) ? (int) $row['order_id'] : 0;

        // Another visit's payment says nothing here.
        if (!pg_order_payment_is_ours($order_id, $shop)) {
            return;
        }
    } else {
        $order_id = pg_payment_return_state_order_id($mode, $shop['payment_state'] ?? array());
    }

    if ($order_id <= 0) {
        return;
    }

    if (!pg_payment_order_lock($order_id)) {
        pg_payment_return_stop($type_value, pg_payment_wait_busy_sentence());
    }

    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");
    $order = is_array($order) ? $order : null;

    // The charge this order was marked for had no answer. PayPal takes nothing
    // for an Express return any more, whatever the cart totals now, and no
    // sentence may say that nothing was charged.
    if ($express && is_array($order) && ((string) ($order['status'] ?? '') === 'incomplete')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_unanswered.php');

        if (pg_payment_unanswered_read($order['transaction_id'] ?? '') !== null) {
            $answer = pg_payment_unanswered_met($order);
            log_activity($answer['log'][0]);
            pg_payment_unclear_alert($answer['log'][0], $order, false);
            pg_payment_return_stop($type_value, $answer['error']);
        }
    }

    if (pg_payment_return_stands($order, $reference)) {
        return;
    }

    $answer = pg_payment_answer('complete', pg_payment_not_current_answer($key, $order, $order_id, $reference));
    pg_payment_order_unlock($order_id);

    foreach ($answer['log'] as $line) {
        log_activity($line);
    }

    if ($express && is_array($order) && ((string) $order['status'] === 'incomplete')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');

        if (pg_order_payment_is_mine($order_id)) {
            pg_payment_return_stop($type_value, lang('The payment could not be verified. Please try again.'));
        }
    }

    pg_payment_unclear_alert(pg_payment_unclear_line($key, $order_id, $answer), is_array($order) ? $order : array('id' => $order_id), false);

    unset($_SESSION['ecommerce']['payment_state'][$key], $_SESSION['ecommerce']['payment_started'][$order_id]);

    if ((int) ($shop['order_id'] ?? 0) === $order_id) {
        unset($_SESSION['ecommerce']['order_id'], $_SESSION['ecommerce']['payment_documents']);
        // Nor does it come back by itself.
        pg_cart_saved_forget();
    }

    pg_payment_return_stop($type_value, $answer['error'], true);
}

/**
 * Whether a return goes on: its order is there and holds its payment, or is
 * placed already and never let go of it (the receipt is shown then).
 *
 * @param array|null    $order
 * @param string        $reference
 * @param callable|null $let_go    pg_payment_is_current()
 * @return bool
 */
function pg_payment_return_stands($order, $reference, $let_go = null)
{
    if (!is_array($order)) {
        return false;
    }

    // A placed order holds the number of the payment itself, which need not
    // be the one it was started under.
    if ((string) ($order['status'] ?? '') !== 'incomplete') {
        return !call_user_func(($let_go === null) ? 'pg_payment_was_let_go' : $let_go, $reference);
    }

    return pg_payment_is_current($order, $reference, $let_go);
}

/**
 * Ends a return with a sentence: on the cart page when the cart is gone from
 * the visit, else on the checkout page it came back to.
 *
 * @param string $type_value
 * @param string $sentence
 * @param bool   $to_cart
 * @return void
 */
function pg_payment_return_stop($type_value, $sentence, $to_cart = false)
{
    $url = $to_cart ? (string) pg_sw_cart_url() : '';

    if ($url !== '') {
        pg_order_under_payment_note($sentence);
        header('Location: ' . $url);
        exit();
    }

    include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
    $liveform = new liveform($type_value);
    $liveform->mark_error('payment_gateway', h($sentence));

    // The designer's page hands its own id over in the posted values.
    $page_id = $_GET['page_id'] ?? ($_POST['page_id'] ?? '');

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path((string) get_page_name(is_scalar($page_id) ? (int) $page_id : 0)));
    exit();
}

/**
 * What the store does with a message about a payment its order let go of. The
 * order is never paid by it. Money that was taken is given back once, through
 * the service where the driver can, and the staff get one line.
 *
 * @param string     $key
 * @param array      $answer pg_payment_answer() of notify()
 * @param array      $row    pg_payment_let_go_find(), read under the order's
 *                           payment lock
 * @param array|null $order  pg_payment_notify_order()
 * @param array      $io     stand-ins: call(key, operation, args), can(key,
 *                           operation), settled(row)
 * @return array pg_payment_notify_outcome()
 */
function pg_payment_let_go_notified($key, $answer, $row, $order, $io = array())
{
    $outcome = array('http' => 200, 'status' => 'nothing', 'log' => array(), 'alert' => '', 'mark_paid' => false, 'complete' => false, 'second' => true);
    $name = is_array($order) ? pg_order_log_number($order) : (string) (int) $row['order_id'];
    $source = pg_payment_notify_source($key, $answer);
    $result = '';
    $message = '';

    if (pg_payment_notify_dispute($answer) !== '') {
        $result = 'disputed';
        $outcome['second'] = false;
    } elseif (in_array($answer['status'], array('paid', 'authorized'), true) && ((string) $row['payment_id'] !== PG_PAYMENT_LET_GO_SETTLED)) {
        $io += array(
            'call'    => 'pg_payment_call',
            'can'     => 'pg_payment_can',
            'settled' => function ($row) {
                if ((int) $row['id'] === 0) {
                    pg_payment_let_go_mark($row['order_id'], $row['conversation_id'], PG_PAYMENT_LET_GO_SETTLED);

                    return;
                }

                db_q('UPDATE iyzipay_3ds_state SET payment_id = ? WHERE id = ?', array(PG_PAYMENT_LET_GO_SETTLED, (string) (int) $row['id'])) or output_error('Query failed.');
            },
        );
        $payment = (string) $answer['transaction_id'];
        $paid = array('id' => (string) (int) $row['order_id'], 'transaction_id' => $payment, 'total' => (string) (int) $answer['amount']) + (is_array($order) ? $order : array());

        if (call_user_func($io['can'], $key, 'cancel')) {
            $back = call_user_func($io['call'], $key, 'cancel', array($paid, $payment));
        } elseif (call_user_func($io['can'], $key, 'refund')) {
            $back = call_user_func($io['call'], $key, 'refund', array($paid, (int) $answer['amount'], array()));
        } else {
            $back = array('success' => false, 'unclear' => false, 'error' => '');
        }

        $result = !empty($back['success']) ? 'let_go_back' : (!empty($back['unclear']) ? 'let_go_unclear' : 'let_go_kept');
        $message = (string) $back['error'];
        // However it went, the staff know: the same message sent again
        // neither asks the service nor tells them twice.
        call_user_func($io['settled'], $row);
    }

    if ($result === '') {
        return $outcome;
    }

    $line = pg_payment_notify_line($key, $source, $name, $result, array('reason' => $message));

    return array('status' => 'alerted', 'log' => array($line), 'alert' => $line) + $outcome;
}
