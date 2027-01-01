<?php
/**
 *
 * Pinegrap - Kodpen Web Solution Framework
 *
 * An order whose payment has started keeps its customer and its billing
 * details: whoever started the payment is the one completing the order. Every
 * place that would write either of them on the row asks here first.
 *
 * The question goes to the payment service, only to read
 * (pg_payment_<driver>_look()), at most once a minute for one payment however
 * often a link is opened. An order without a started payment asks nobody.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_earlier.php');

/**
 * How long the service's answer about one payment is kept, in seconds.
 */
const PG_ORDER_UNDER_PAYMENT_KEEP = 60;

/**
 * Whether an order is under a payment.
 *
 *   free   no payment, or nothing can come of it any more; the caller may
 *          write. The order's payment lock is held for that write:
 *          pg_payment_order_unlock() follows it, or the end of the request
 *   open   the payment may still come, or nobody knows
 *   taken  the order was completed, by this question or before it
 *
 * A payment found taken completes its order as the service's own notice would.
 *
 * @param int   $order_id
 * @param array $io stand-ins: lock, unlock, order, look, earlier, complete,
 *                  record, log, alert, kept, keep, let_go,
 *                  known, mine; now
 * @param bool  $ask_again true for the visit that started the payment: it has
 *                  just been to the service, so no kept answer is used
 * @param bool  $opening   true when somebody takes the cart over: a payment
 *                  that ran out is let go of (pg_payment_let_go())
 * @return string free, open or taken
 */
function pg_order_under_payment($order_id, $io = array(), $ask_again = false, $opening = false)
{
    return pg_db_not_keeping(function () use ($order_id, $io, $ask_again, $opening) {
        $order_id = (int) $order_id;
        $io += pg_order_under_payment_io();

        // A request that starts, finishes or notices the payment holds the lock.
        if (!$io['lock']($order_id)) {
            return 'open';
        }

        $order = $io['order']($order_id);
        $state = pg_order_under_payment_state($order, $io, $ask_again);

        if ($opening && ($state === 'free') && ((string) ($order['transaction_id'] ?? '') !== '') && !$io['let_go']($order)) {
            $state = 'open';
        }

        if ($state !== 'free') {
            $io['unlock']($order_id);
        }

        return $state;
    });
}

/**
 * The answer of pg_order_under_payment(), under the lock.
 *
 * @param array|null $order the orders row
 * @param array      $io
 * @param bool       $ask_again
 * @return string free, open or taken
 */
function pg_order_under_payment_state($order, array $io, $ask_again)
{
    if (!is_array($order)) {
        return 'free';
    }

    if (((string) $order['status'] !== 'incomplete') || !empty($order['order_number'])) {
        return 'taken';
    }

    $driver = pg_payment_earlier_driver($order);

    if ($driver === '') {
        return 'free';
    }

    // Nobody can be asked: the mark stands until staff take it off.
    if ($driver === 'unanswered') {
        return 'open';
    }

    $kept = $ask_again ? '' : $io['kept']($order, $io['now']);

    if ($kept !== '') {
        return $kept;
    }

    $total = (int) round((float) ($order['total'] ?? 0));
    $answer = $io['look']($driver, $order, $total);

    // Over by the clock or refused, but the service may still have it open:
    // it is ended there, as the checkout does before a new payment.
    if ($answer['success'] && ($answer['status'] === 'none') && !empty($answer['raw']['withdraw'])) {
        $earlier = $io['earlier']($order, $total);

        foreach ($earlier['log'] as $line) {
            $io['log']($line);
        }

        if ($earlier['answer'] !== null) {
            $answer = $earlier['answer'];
        }
    }

    $state = 'open';

    if ($answer['success'] && ($answer['status'] === 'none')) {
        $state = 'free';
        $io['known']((int) $order['id']);
    } elseif ($answer['success'] && in_array($answer['status'], array('paid', 'authorized'), true)) {
        $state = pg_order_under_payment_taken($order, $answer, $driver, $io);
    }

    if ($state !== 'taken') {
        $io['keep']($order, $state, $io['now']);
    }

    return $state;
}

/**
 * Completes the order of a payment the service reports as taken.
 *
 * @param array  $order
 * @param array  $answer
 * @param string $driver
 * @param array  $io
 * @return string taken, or open while the order could not be completed
 */
function pg_order_under_payment_taken($order, $answer, $driver, array $io)
{
    foreach ($answer['log'] as $line) {
        $io['log']($line);
    }

    $completed = $io['complete']($order, $answer, $driver);

    if ($completed['status'] === 'completed') {
        $io['record']($order, $answer, $driver);
    }

    if ($completed['status'] !== 'refused') {
        return 'taken';
    }

    $line = pg_log_lang(array(
        'string' => 'Order #{var:1} was paid by payment {var:2} at {var:3}, but could not be completed: {var:4}. Check the payment on {var:3}\'s own screen.',
        'vars'   => array((int) $order['id'], $answer['transaction_id'], pg_payment_log_name($driver), $completed['reason'])));
    $io['log']($line);
    $io['alert']($line, $order);

    return 'open';
}

/**
 * What pg_order_under_payment() works with outside a test.
 *
 * @return array
 */
function pg_order_under_payment_io()
{
    return array(
        'now'      => time(),
        'lock'     => function ($order_id) {
            return pg_payment_order_lock($order_id, 3);
        },
        'unlock'   => 'pg_payment_order_unlock',
        'order'    => function ($order_id) {
            return db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'") ?: null;
        },
        'look'     => function ($driver, $order, $total) {
            return pg_payment_call($driver, 'look', array($order, $total));
        },
        'earlier'  => function ($order, $total) {
            return pg_payment_earlier($order, $total, '', array());
        },
        'complete' => function ($order, $answer, $driver) {
            return pg_order_complete_from_payment((int) $order['id'], (string) $answer['status'], array(
                'amount' => $answer['amount'], 'installments' => $answer['installments'], 'card_brand' => $answer['card_brand'],
                'card_last4' => $answer['card_last4'], 'card_exp_month' => $answer['card_exp_month'], 'card_exp_year' => $answer['card_exp_year'],
                'transaction_id' => $answer['transaction_id'],
            ), $driver);
        },
        'record'   => function ($order, $answer, $driver) {
            pg_subscription_checkout_record((int) $order['id'], $driver, $answer);
        },
        'log'      => function ($line) {
            log_activity($line);
        },
        'alert'    => function ($line, $order) {
            return pg_payment_unclear_alert($line, $order, false);
        },
        'let_go'   => 'pg_payment_let_go',
        // Not taken after all: the units it held need not wait any more.
        'known'    => function ($order_id) {
            pg_stock_hold_unclear($order_id, false);
        },
        'mine'     => 'pg_order_payment_is_mine',
        'kept'     => 'pg_order_under_payment_kept',
        'keep'     => 'pg_order_under_payment_keep',
    );
}

/**
 * The file that keeps the answer about an order's payment.
 *
 * @param array $order id, transaction_id
 * @return string
 */
function pg_order_under_payment_file($order)
{
    return PG_FUNCTIONS_DIR . '/data/cache/order_payment/' . sha1((int) $order['id'] . '|' . (string) $order['transaction_id']) . '.json';
}

/**
 * The kept answer about an order's payment, '' for none.
 *
 * @param array $order
 * @param int   $now
 * @return string free, open or ''
 */
function pg_order_under_payment_kept($order, $now)
{
    $file = pg_order_under_payment_file($order);
    $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;

    if (!is_array($data) || !in_array($data['state'] ?? '', array('free', 'open'), true)) {
        return '';
    }

    $age = (int) $now - (int) ($data['at'] ?? 0);

    return (($age >= 0) && ($age < PG_ORDER_UNDER_PAYMENT_KEEP)) ? $data['state'] : '';
}

/**
 * Keeps the answer, and now and then removes the files of old ones.
 *
 * @param array  $order
 * @param string $state free or open
 * @param int    $now
 * @return bool false when the folder cannot be written
 */
function pg_order_under_payment_keep($order, $state, $now)
{
    $file = pg_order_under_payment_file($order);
    $directory = dirname($file);

    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
        return false;
    }

    if (mt_rand(1, 50) === 1) {
        foreach ((array) glob($directory . '/*') as $old) {
            if ((int) @filemtime($old) < (int) $now - 3600) {
                @unlink($old);
            }
        }
    }

    $raw = json_encode(array('state' => (string) $state, 'at' => (int) $now));
    $temporary = $file . '.' . str_replace('.', '', uniqid('', true)) . '.tmp';

    if ((@file_put_contents($temporary, $raw) !== strlen($raw)) || !@rename($temporary, $file)) {
        @unlink($temporary);

        return false;
    }

    return true;
}

/**
 * Notes that this visit starts a payment of an order.
 *
 * @param int $order_id
 * @return void
 */
function pg_order_payment_started_here($order_id)
{
    if (((int) $order_id > 0) && isset($_SESSION)) {
        $_SESSION['ecommerce']['payment_started'][(int) $order_id] = time();
    }
}

/**
 * Whether the order's payment is still the one this visit started: it did
 * start one, and nobody has opened the cart since.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_payment_is_mine($order_id)
{
    $shop = $_SESSION['ecommerce'] ?? array();

    return pg_order_payment_is_ours($order_id, $shop)
        && !pg_payment_let_go_since($order_id, (int) ($shop['payment_started'][(int) $order_id] ?? 0));
}

/**
 * Whether this visit started a payment of the order. Pure.
 *
 * @param int   $order_id
 * @param mixed $shop $_SESSION['ecommerce']
 * @return bool
 */
function pg_order_payment_is_ours($order_id, $shop)
{
    $order_id = (int) $order_id;
    $shop = is_array($shop) ? $shop : array();

    if (($order_id <= 0) || !empty($shop['payment_started'][$order_id])) {
        return $order_id > 0;
    }

    // A payment started before this release: what its return needs names it.
    $named = array($shop['payment_documents']['order_id'] ?? 0, $shop['pay_with_iyzico_order_id'] ?? 0);

    foreach ((isset($shop['payment_state']) && is_array($shop['payment_state'])) ? $shop['payment_state'] : array() as $state) {
        $named[] = is_array($state) ? ($state['order_id'] ?? 0) : 0;
    }

    foreach ($named as $id) {
        if (is_scalar($id) && ((int) $id === $order_id)) {
            return true;
        }
    }

    return false;
}

/**
 * What a visit without the order as its cart may do with it: free (open it,
 * the lock is held), own (this visit's own payment: the order becomes its cart
 * and nothing on it is written), open or taken (it stays closed, and
 * pg_order_under_payment_note() says why).
 *
 * @param int $order_id
 * @return string
 */
function pg_order_under_payment_door($order_id)
{
    $state = pg_order_under_payment($order_id, array(), false, true);

    if ($state === 'open') {
        if (pg_order_payment_is_mine($order_id)) {
            return 'own';
        }

        $order = db_item("SELECT user_id, transaction_id FROM orders WHERE id = '" . (int) $order_id . "'");
        $owner = (int) ($order['user_id'] ?? 0);
        $own_account = defined('USER_LOGGED_IN') && USER_LOGGED_IN && ($owner > 0) && ((int) USER_ID === $owner);
        pg_order_under_payment_note(pg_order_under_payment_sentence($own_account, $order['transaction_id'] ?? '', time()));
    } elseif ($state === 'taken') {
        pg_order_under_payment_note(lang('The cart this link opened has already been ordered.'));
    }

    return $state;
}

/**
 * Whether an order's payment is left to the store: it got no answer from a
 * service nobody can ask (payment_unanswered.php), and its request cannot run
 * any more, which it may for five minutes. Until the store has looked, its
 * buyer goes on with another cart. Pure.
 *
 * @param string|null $payment orders.transaction_id
 * @param int         $now
 * @return bool
 */
function pg_order_under_payment_left($payment, $now)
{
    $mark = pg_payment_unanswered_read($payment);

    return ($mark !== null) && ((int) $now - $mark['at'] > 300);
}

/**
 * What the visitor reads whose cart is being paid for: nothing of the order or
 * of who pays. A payment that got no answer from a service nobody can ask
 * (payment_unanswered.php) cannot be finished anywhere: its account is asked
 * to wait for the store, and anybody else reads why the cart is closed. While
 * its request may still run (pg_order_under_payment_left()), the payment is
 * open as any other.
 *
 * @param bool        $own_account the visitor is signed in to the order's account
 * @param string|null $payment     orders.transaction_id
 * @param int         $now
 * @return string
 */
function pg_order_under_payment_sentence($own_account, $payment = '', $now = 0)
{
    if (pg_order_under_payment_left($payment, $now)) {
        return $own_account
            ? lang('No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.')
            : lang('This cart cannot be opened, because the store is checking a payment made for it. If you paid, please ask the store before you order again.');
    }

    return $own_account
        ? lang('Your payment for this cart is still open, so the cart cannot be opened here. Finish the payment where you started it, or try again later.')
        : lang('This cart is being paid for right now, so it cannot be opened. Please try again later.');
}

/**
 * Keeps the sentence of a closed cart for the next cart page, or takes it. The
 * first one of a request stays: a link followed comes before the visitor's own
 * cart. One older than a minute is dropped, the payment may be settled by then.
 *
 * @param string|null $sentence null takes the kept one
 * @return string
 */
function pg_order_under_payment_note($sentence = null)
{
    static $stored = false;

    $kept = $_SESSION['ecommerce']['under_payment_note'] ?? null;

    if ($sentence !== null) {
        if (!$stored || ($kept === null)) {
            $_SESSION['ecommerce']['under_payment_note'] = array('text' => (string) $sentence, 'at' => time());
            $stored = true;
        }

        return (string) $sentence;
    }

    unset($_SESSION['ecommerce']['under_payment_note']);

    return (is_array($kept) && is_string($kept['text'] ?? null) && ((time() - (int) ($kept['at'] ?? 0)) < PG_ORDER_UNDER_PAYMENT_KEEP)) ? $kept['text'] : '';
}

/**
 * Puts the kept sentence into a cart page's messages.
 *
 * @param liveform|null $form
 * @return void
 */
function pg_order_under_payment_tell($form)
{
    $note = $form ? pg_order_under_payment_note() : '';

    if (($note !== '') && !pg_order_under_payment_told()) {
        $form->add_notice(h($note));
        pg_order_under_payment_told(true);
    }
}

/**
 * Whether this request has told the visitor why a cart stayed closed.
 *
 * @param bool $now true notes it
 * @return bool
 */
function pg_order_under_payment_told($now = false)
{
    static $told = false;

    $told = $told || $now;

    return $told;
}

/**
 * Whether the customer of this visit's cart may be written now. A cart that
 * is under a payment gets its customer once the payment is settled
 * (pg_order_under_payment_visit()). The caller unlocks the order after its
 * write.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_under_payment_may_bind($order_id)
{
    $mine = pg_order_payment_is_mine($order_id);
    $free = pg_order_under_payment($order_id, array(), $mine, !$mine) === 'free';

    if ($free) {
        unset($_SESSION['ecommerce']['customer_waits']);
    } else {
        $_SESSION['ecommerce']['customer_waits'] = (int) $order_id;
    }

    return $free;
}

/**
 * Writes a billing detail of an unfinished order while a page is drawn, which
 * is no form of the visit's. The visit that started the payment writes its
 * own; any other one only while nothing can come of the payment, and then
 * under the order's payment lock.
 *
 * @param int      $order_id
 * @param callable $write
 * @param array    $io pg_order_under_payment()
 * @return bool false when nothing was written
 */
function pg_order_under_payment_bill($order_id, $write, $io = array())
{
    $io += pg_order_under_payment_io();

    if ($io['mine']($order_id)) {
        $write();

        return true;
    }

    if (pg_order_under_payment($order_id, $io, false, true) !== 'free') {
        return false;
    }

    $write();
    $io['unlock']((int) $order_id);

    return true;
}

/**
 * What a form sent by a visit does with the visit's cart, before the page's
 * own script runs. A visit that did not start the cart's payment cannot write
 * to it: the cart leaves that visit. The visit that did, and signed in
 * meanwhile, gets its account on the cart once the payment is settled; a
 * return from the service settles it itself.
 *
 * @param array $order the cart: id, status, transaction_id, payment_method
 * @param array $get   $_GET
 * @return bool false when the order is not the visit's cart any more
 */
function pg_order_under_payment_visit($order, $get)
{
    $order_id = (int) ($order['id'] ?? 0);

    if (pg_order_payment_is_mine($order_id)) {
        if (((int) ($_SESSION['ecommerce']['customer_waits'] ?? 0) === $order_id) && empty($get['mode'])) {
            require_once(PG_FUNCTIONS_DIR . '/connect_user_to_order.php');
            connect_user_to_order();
        }

        return true;
    }

    // A card being saved for the order (Stripe's seti_) is no payment to ask
    // about, but the one who saves it is the one completing.
    if ((pg_payment_earlier_driver($order) === '') && (strpos((string) ($order['transaction_id'] ?? ''), 'seti_') !== 0)) {
        return true;
    }

    // Back from a payment the order does not hold any more: the cart is
    // somebody else's, and the return itself is answered by
    // pg_payment_return_hold().
    if (pg_payment_is_return_mode($get['mode'] ?? '')) {
        unset($_SESSION['ecommerce']['order_id']);

        return false;
    }

    if (pg_order_under_payment_door($order_id) === 'free') {
        pg_payment_order_unlock($order_id);

        return true;
    }

    unset($_SESSION['ecommerce']['order_id']);

    return false;
}
