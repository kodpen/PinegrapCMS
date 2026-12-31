<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pays an order of the storefront API at a payment service and takes the
 * shopper back from the bank's page. Such an order has no checkout page and
 * no visit: what a visit keeps of a started payment stands in the order's
 * row, and where the shopper goes on stands, signed, in the address the bank
 * sends them to (payment_return.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_placing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/storefront_payment.php');

/* ---------------------------------------------------------------------------
   The signed address (pure)
   --------------------------------------------------------------------------- */

/**
 * Nothing in it changes between two calls: the payment service answers a
 * charge sent again with the first one's result only when both are alike.
 *
 * @param array  $says order, app, currency, address
 * @param string $key  the site's own key, '' where it has none
 * @return string '' without a key
 */
function pg_api_payment_return_token(array $says, $key)
{
    if ((string) $key === '') {
        return '';
    }

    $body = rtrim(strtr(base64_encode((string) json_encode(array((int) $says['order'], (int) $says['app'], (string) $says['currency'], (string) $says['address']), JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');

    return $body . '.' . hash_hmac('sha256', "pg-storefront-payment-return\n" . $body, (string) $key);
}

/**
 * What a token says, or null when it was not signed here.
 *
 * @param mixed  $token
 * @param string $key
 * @return array|null order, app, currency, address
 */
function pg_api_payment_return_read($token, $key)
{
    if (((string) $key === '') || !is_string($token) || (preg_match('/^([A-Za-z0-9_-]{1,3000})\.([0-9a-f]{64})$/D', $token, $match) !== 1)
        || !hash_equals(hash_hmac('sha256', "pg-storefront-payment-return\n" . $match[1], (string) $key), $match[2])) {
        return null;
    }

    $says = json_decode((string) base64_decode(strtr($match[1], '-_', '+/')), true);

    if (!is_array($says) || (count($says) !== 4)) {
        return null;
    }

    return array(
        'order'    => (int) $says[0],
        'app'      => (int) $says[1],
        'currency' => (string) $says[2],
        'address'  => (string) $says[3],
    );
}

/* ---------------------------------------------------------------------------
   Paying
   --------------------------------------------------------------------------- */

/**
 * What a payment asks of the site; a test plays it.
 *
 * @return array name => callable
 */
function pg_api_order_payment_io()
{
    return array(
        // PayPal's money is taken by the return alone, so it waits for a
        // request that only looks.
        'lock'    => 'pg_payment_order_lock',
        'ask'     => function ($driver, $order, $total) {
            return call_user_func(pg_storefront_payment_drivers()[$driver], $order, $total, 'pg_payment_call');
        },
    ) + pg_order_under_payment_io() + array(
        'before'  => function ($order, $amount, $driver) {
            return pg_payment_earlier($order, $amount, $driver, array());
        },
        'write'   => 'pg_order_placing_figures',
        'charge'  => function ($driver, $order, $amount, $request) {
            return pg_payment_call($driver, 'authorize', array($order, $amount, $request));
        },
        'return'  => function ($driver, $order, $amount, $sent, $state) {
            return pg_payment_call($driver, 'complete', array($order, $amount, $sent, $state));
        },
        'recurring' => 'pg_payment_order_recurring',
        'fee'     => 'pg_payment_fee_record',
        'unhold'  => 'pg_stock_hold_release',
        'unsure'  => function ($order_id) {
            pg_stock_hold_unclear($order_id, true);
        },
        'forget'  => function ($order) {
            $file = pg_order_under_payment_file($order);

            if (is_file($file)) {
                @unlink($file);
            }
        },
        'address' => function ($token) {
            return URL_SCHEME . HOSTNAME . pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/payment_return.php?to=' . $token);
        },
        'key'     => 'pg_encryption_key_own',
    );
}

/**
 * Charges the order and completes it, or says where the shopper has to go.
 * The caller holds the order's payment lock. The figures are on the order
 * before the service is asked, and the payment's id the moment it is known,
 * so that the service's own message can finish what this request does not.
 *
 * @param int   $order_id
 * @param array $what method, driver, totals (as pg_order_placing_figures(),
 *                    with the surcharge), acceptance, address, token,
 *                    return_to, app_id, customer_id; request: what the
 *                    service's own page needs beside that
 * @param array $io   stand-ins for pg_api_order_payment_io()
 * @return array status placed (order_number, payment: paid, held, settling),
 *               redirect (url), ordered (order_number: the service's message
 *               placed the order and this request got no answer), declined or
 *               unclear (error)
 */
function pg_api_order_pay($order_id, array $what, array $io = array())
{
    $order_id = (int) $order_id;
    $io += pg_api_order_payment_io();
    $total = (int) $what['totals']['total'];
    $driver = (string) $what['driver'];
    $method = (string) $what['method'];
    $order = $io['order']($order_id);

    if (!is_array($order) || ((string) $order['status'] !== 'incomplete')) {
        return array('status' => 'declined', 'error' => lang('The order could not be placed. Read the checkout again and try once more.'));
    }

    // A payment the order was sent away with before is settled first.
    $earlier = $io['before']($order, $total, $driver);
    $order = $earlier['order'];
    $answer = $earlier['answer'];

    foreach ($earlier['log'] as $line) {
        $io['log']($line);
    }

    if ($answer !== null) {
        $driver = $earlier['driver'];
        // The order keeps that payment, so also the method it was started with:
        // the two together say whom to ask next time.
        $method = ($earlier['method'] !== '') ? $earlier['method'] : (string) ($order['payment_method'] ?? '');
    }

    $write = function ($transaction_id) use ($io, $order_id, $what, $method, $driver) {
        return $io['write']($order_id, $what['totals'], $method, $driver, $what['acceptance'], $what['address'], $transaction_id);
    };
    $write((string) $order['transaction_id']);
    $order = $io['order']($order_id);
    $asked_about = (string) ($order['transaction_id'] ?? '');

    if ($answer === null) {
        $token = pg_api_payment_return_token(array(
            'order'    => $order_id,
            'app'      => $what['app_id'],
            'currency' => pg_order_amount_currency($order, defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : ''),
            'address'  => $what['return_to'],
        ), $io['key']());

        if ($token === '') {
            $io['unhold']($order_id);

            return array('status' => 'declined', 'error' => lang('This payment method is not available.'));
        }

        $answer = $io['charge']($driver, $order, $total, ($what['request'] ?? array()) + array(
            'token'       => $what['token'],
            'return_url'  => $io['address']($token),
            'recurring'   => $io['recurring']($order_id),
            'customer_id' => (int) $what['customer_id'],
            'ip'          => $what['address'],
            // The write says nothing of an order that was completed meanwhile, so
            // the row is read back: one that does not keep the id is not charged.
            'opened'      => function ($id) use ($write, $io, $order_id, &$asked_about) {
                $asked_about = (string) $id;
                $write($id);
                $kept = $io['order']($order_id);

                return is_array($kept) && ((string) $kept['status'] === 'incomplete') && ((string) $kept['transaction_id'] === (string) $id);
            },
            'dropped'     => function () use ($write) {
                $write('');
            },
        ));
    }

    if (!$answer['success']) {
        $now = empty($answer['unclear']) ? null : $io['order']($order_id);

        if (pg_payment_unclear_settled(array('transaction_id' => $asked_about), true, $now)) {
            return array('status' => 'ordered', 'order_number' => (string) ($now['order_number'] ?? ''));
        }

        return pg_api_order_payment_failed($order, $answer, $driver, false, $io);
    }

    // Without its reference on the order the payment could not be asked about
    // later, so nobody is sent to it.
    if (($answer['status'] === 'redirect') && (((string) $answer['transaction_id'] === '') || ((string) $answer['redirect_url'] === ''))) {
        return pg_api_order_payment_failed($order, array('success' => false, 'error' => lang('The payment was not accepted.')) + $answer, $driver, false, $io);
    }

    $write((string) $answer['transaction_id']);

    if ($answer['status'] === 'redirect') {
        foreach ($answer['log'] as $line) {
            $io['log']($line);
        }

        return array('status' => 'redirect', 'url' => (string) $answer['redirect_url']);
    }

    return pg_api_order_payment_taken(array('transaction_id' => (string) $answer['transaction_id']) + $order, $answer, $driver, $io);
}

/**
 * Completes an order whose payment was taken, held or accepted for later.
 *
 * @return array as pg_api_order_pay()
 */
function pg_api_order_payment_taken($order, $answer, $driver, array $io)
{
    $order_id = (int) $order['id'];

    if (pg_order_under_payment_taken($order, $answer, $driver, $io) !== 'taken') {
        return array('status' => 'unclear', 'error' => lang('Your payment was taken, but the order could not be completed. Please do not pay again: the store has been told.'));
    }

    $io['fee']($order_id, $answer);
    $placed = $io['order']($order_id);
    $payments = array('authorized' => 'held', 'pending' => 'settling');

    return array('status' => 'placed', 'order_number' => (string) ($placed['order_number'] ?? ''), 'payment' => $payments[$answer['status']] ?? 'paid');
}

/**
 * Notes a payment that was refused, or whose result nobody knows: the staff
 * are told of the second, and it keeps the stock it holds.
 *
 * @return array as pg_api_order_pay()
 */
function pg_api_order_payment_failed($order, $answer, $driver, $return, array $io)
{
    $line = pg_payment_unclear_line($driver, (int) $order['id'], $answer);

    foreach ((($line !== '') && !$answer['log']) ? array($line) : $answer['log'] as $entry) {
        $io['log']($entry);
    }

    if (!empty($answer['unclear'])) {
        if ($line !== '') {
            $io['alert']($line, $order);
        }

        // Placing the units again took the mark off: an earlier payment that
        // still gives no answer sets it once more, as a new charge does.
        $io['unsure']((int) $order['id']);

        return array('status' => 'unclear', 'error' => $answer['error']);
    }

    $io['unhold']((int) $order['id']);

    // The kept look at this payment would say it is still open.
    if ($return) {
        $io['forget']($order);
    }

    return array('status' => 'declined', 'error' => $answer['error']);
}

/* ---------------------------------------------------------------------------
   Coming back
   --------------------------------------------------------------------------- */

/**
 * The shopper is back from the bank. Only the payment the order's row names
 * is asked about: a return naming another one says nothing, and asking would
 * let go of a payment that is under way.
 *
 * @param array $says pg_api_payment_return_read()
 * @param array $sent what the service added to the address
 * @param array $io   stand-ins for pg_api_order_payment_io()
 * @return array|null as pg_api_order_pay(), null when nothing was asked
 */
function pg_api_payment_return(array $says, array $sent, array $io = array())
{
    $io += pg_api_order_payment_io();

    if (!$io['lock']($says['order'])) {
        return null;
    }

    try {
        $order = $io['order']($says['order']);
        $named = (isset($sent['payment_intent']) && is_string($sent['payment_intent'])) ? $sent['payment_intent'] : '';

        if (!is_array($order) || ((string) $order['status'] !== 'incomplete')) {
            return null;
        }

        $driver = pg_payment_earlier_driver($order);

        if (isset(pg_storefront_payment_drivers()[$driver])) {
            return pg_storefront_payment_back($order, $driver, $sent, $io);
        }

        if (($driver !== 'stripe') || ($named === '') || ($named !== (string) $order['transaction_id'])) {
            return null;
        }

        $answer = $io['return']('stripe', $order, (int) $order['total'], $sent, array(
            'payment_intent' => $named,
            'order_id'       => (string) (int) $order['id'],
            'amount'         => (int) $order['total'],
        ) + (($says['currency'] !== '') ? array('currency' => $says['currency']) : array()));

        return $answer['success']
            ? pg_api_order_payment_taken($order, $answer, 'stripe', $io)
            : pg_api_order_payment_failed($order, $answer, 'stripe', true, $io);
    } finally {
        $io['unlock']($says['order']);
    }
}

/**
 * The application's own page the shopper goes on to, '' for none: the host may
 * have been taken off the application's list since the payment was started.
 *
 * @param array         $says pg_api_payment_return_read()
 * @param callable|null $app  id => the application's row; a test plays it
 * @return string
 */
function pg_api_payment_return_address(array $says, $app = null)
{
    if ($says['address'] === '') {
        return '';
    }

    $row = $app ? $app($says['app']) : db_item("SELECT id, api_key FROM api_apps WHERE id = '" . (int) $says['app'] . "'");

    return is_array($row)
        ? api_return_address_check($says['address'], api_return_hosts_of($row['id'], $row['api_key']), $row['api_key'])['address']
        : '';
}

/**
 * The page of the site a shopper sees who has no application to go on to:
 * how the order stands and its number, nothing else of it.
 *
 * @param array|null $order the order's row, null for a link that says nothing
 * @param array      $home  pg_shipment_lookup_home()
 * @return string
 */
function pg_api_payment_return_page($order, $home)
{
    $placed = is_array($order) && in_array((string) $order['status'], array('complete', 'exported'), true);

    if ($placed) {
        $title = lang('Thank you for your order.');
        $body = lang('Order Number') . ': ' . (string) $order['order_number'];
    } elseif (is_array($order)) {
        $title = lang('Your order is not placed yet.');
        $body = lang('Go back to where you were ordering to see whether the payment went through before you pay again.');
    } else {
        $title = lang('This link is not valid.');
        $body = lang('Go back to where you were ordering to see how your order stands.');
    }

    return pg_withdrawal_page_html($title, '<p>' . h($body) . '</p>', $home);
}
