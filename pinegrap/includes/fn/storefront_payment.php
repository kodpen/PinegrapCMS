<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An application's checkout paid on a payment service's own page (PayPal,
 * Pay with iyzico): the payment is started, the shopper comes back to
 * storefront_payment_return.php, the service is asked what became of the
 * payment by the order's own row, and the shopper goes on to the
 * application's address. That address travels signed inside the address the
 * service is given and is kept nowhere. What the service sends along with
 * the shopper says nothing of the payment.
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

/**
 * The services whose own page an application's order can be paid on, each
 * with the function that asks it on the way back.
 *
 * @return array driver key => function name
 */
function pg_storefront_payment_drivers()
{
    return array(
        'paypal'          => 'pg_storefront_payment_ask_paypal',
        'pay_with_iyzico' => 'pg_storefront_payment_ask_iyzico',
    );
}

/* ---------------------------------------------------------------------------
   The address the shopper comes back to
   --------------------------------------------------------------------------- */

/**
 * The signature of a return. Pure.
 *
 * @param int    $order_id
 * @param string $address the application's address, '' for none
 * @param string $key     the site's own key
 * @return string
 */
function pg_storefront_payment_signature($order_id, $address, $key)
{
    return hash_hmac('sha256', 'storefront-payment-return:' . (int) $order_id . ':' . $address, (string) $key);
}

/**
 * The query of a return: the order, the application's address and the
 * signature over both. The address is encoded, because a firewall takes a
 * whole address in a query for an attack. Pure.
 *
 * @param int    $order_id
 * @param string $address checked by api_return_address_check(), '' for none
 * @param string $key     the site's own key
 * @return string '' without a key: the site then can sign nothing
 */
function pg_storefront_payment_return_query($order_id, $address, $key)
{
    if (((string) $key === '') || ((int) $order_id <= 0)) {
        return '';
    }

    return 'order=' . (int) $order_id
        . '&to=' . rtrim(strtr(base64_encode((string) $address), '+/', '-_'), '=')
        . '&sign=' . pg_storefront_payment_signature($order_id, (string) $address, $key);
}

/**
 * Reads the query of a return. Pure.
 *
 * @param mixed  $query $_GET
 * @param string $key   the site's own key
 * @return array|null order_id, address ('' for none); null when this site did not sign it
 */
function pg_storefront_payment_return_read($query, $key)
{
    foreach (array('order', 'to', 'sign') as $name) {
        if (!is_array($query) || !isset($query[$name]) || !is_string($query[$name])) {
            return null;
        }
    }

    if (((string) $key === '') || (preg_match('/^[1-9][0-9]{0,9}$/D', $query['order']) !== 1)) {
        return null;
    }

    $address = base64_decode(strtr($query['to'], '-_', '+/'), true);

    if (!is_string($address) || !hash_equals(pg_storefront_payment_signature((int) $query['order'], $address, $key), $query['sign'])) {
        return null;
    }

    return array('order_id' => (int) $query['order'], 'address' => $address);
}

/* ---------------------------------------------------------------------------
   The start
   --------------------------------------------------------------------------- */

/**
 * Starts the payment of an order and keeps it on the order's row, as the
 * checkout page does before it sends the shopper on. Under
 * pg_payment_order_lock().
 *
 * @param int    $order_id
 * @param array  $totals     subtotal, discount, tax, shipping, gift_card_discount, total: what the buyer was shown
 * @param string $method     orders.payment_method
 * @param string $driver     a key of pg_storefront_payment_drivers()
 * @param string $acceptance pg_order_placing_acceptance()
 * @param array  $buyer      user_id, ip (the connection's where the buyer's is not known), stated (the buyer's, '' when not known)
 * @param string $address    the application's address, '' for none
 * @param array  $io         stand-ins for tests: order(id), lines(id), ship_to(id), call(driver, args), write(query, order_id, stated), log(line), alert(line, order), page(name and query), key
 * @return array url (the service's page) and error, one of them ''
 */
function pg_storefront_payment_start($order_id, array $totals, $method, $driver, $acceptance, array $buyer, $address, array $io = array())
{
    $order_id = (int) $order_id;
    $io += pg_storefront_payment_start_io();
    $query = pg_storefront_payment_return_query($order_id, $address, $io['key']);

    if (($query === '') || !isset(pg_storefront_payment_drivers()[$driver])) {
        return array('url' => '', 'error' => lang('This payment method is not available.'));
    }

    $order = $io['order']($order_id);
    $total = (int) $totals['total'];

    $answer = $io['call']($driver, array($order, $total, array(
        'subtotal'    => (int) $totals['subtotal'],
        'discount'    => (int) $totals['discount'],
        'charges'     => array('shipping' => (int) $totals['shipping'], 'surcharge' => 0),
        'lines'       => $io['lines']($order_id),
        'ship_to'     => $io['ship_to']($order_id),
        'customer_id' => (int) $buyer['user_id'],
        'ip'          => (string) $buyer['ip'],
        'basket_id'   => (string) $order_id,
        'return_url'  => $io['page']('storefront_payment_return.php?' . $query),
    )));

    $unclear = pg_payment_unclear_line($driver, $order_id, $answer);

    foreach (($answer['log'] || ($unclear === '')) ? $answer['log'] : array($unclear) as $line) {
        $io['log']($line);
    }

    if ($unclear !== '') {
        $io['alert']($unclear, $order);
    }

    if (!$answer['success']) {
        return array('url' => '', 'error' => $answer['error']);
    }

    // Without its reference on the order the payment could not be asked
    // about later, so nobody is sent to it.
    $started = pg_payment_started_order_values($answer, $total);
    $kept = ($started === null) ? null : pg_order_payment_started_query($order_id, $started,
        array('payment_method' => (string) $method, 'payment_driver' => $driver, 'surcharge' => 0, 'checkout_page_id' => 0, 'legal_acceptance' => (string) $acceptance) + $totals,
        array_values(array_filter(array('checkout_page_id', 'legal_acceptance', 'payment_driver'), function ($column) {
            return pg_schema_has('orders', $column);
        })));

    if (($kept === null) || ($answer['redirect_url'] === '')) {
        return array('url' => '', 'error' => lang('The payment was not accepted.'));
    }

    $io['write']($kept, $order_id, (string) $buyer['stated']);

    return array('url' => $answer['redirect_url'], 'error' => '');
}

/**
 * What pg_storefront_payment_start() reads and writes on the site.
 *
 * @return array
 */
function pg_storefront_payment_start_io()
{
    return array(
        'key'     => pg_encryption_key_own(),
        'page'    => function ($page) {
            return URL_SCHEME . HOSTNAME_SETTING . pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/' . $page);
        },
        'order'   => function ($order_id) {
            return db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'") ?: array();
        },
        'lines'   => function ($order_id) {
            $lines = array();
            $result = db_q(pg_order_lines_sql(), array((string) $order_id)) or output_error('Query failed.');

            while ($line = mysqli_fetch_assoc($result)) {
                $lines[] = $line;
            }

            return $lines;
        },
        'ship_to' => 'pg_payment_order_ship_to',
        'call'    => function ($driver, $args) {
            return pg_payment_call($driver, 'authorize', $args);
        },
        'write'   => function ($query, $order_id, $stated) {
            db_q($query['sql'], $query['params']) or output_error('Query failed.');

            if ($stated !== '') {
                db_q("UPDATE orders SET ip_address = IFNULL(INET_ATON(?), 0) WHERE id = ? AND status = 'incomplete'", array($stated, (string) $order_id)) or output_error('Query failed.');
            }
        },
        'log'     => 'log_activity',
        'alert'   => function ($line, $order) {
            return pg_payment_unclear_alert($line, $order, false);
        },
    );
}

/* ---------------------------------------------------------------------------
   The return
   --------------------------------------------------------------------------- */

/**
 * Asks PayPal about the payment the order holds, and captures it when the
 * shopper approved it: PayPal takes no money before that. What a visit keeps
 * at the website's checkout is read from the order's row.
 *
 * @param array    $order orders row
 * @param int      $total
 * @param callable $call  function (operation, args), pg_payment_call() of PayPal
 * @return array the driver's answer
 */
function pg_storefront_payment_ask_paypal($order, $total, $call)
{
    return $call('complete', array($order, $total, array(), array(
        'paypal_order' => (string) $order['transaction_id'],
        'order_id'     => (int) $order['id'],
        'amount'       => $total,
    )));
}

/**
 * Asks iyzico about its page the order waits on. iyzico took the money on
 * that page; a payment for another total is given back.
 *
 * @param array $order orders row
 * @param int   $total
 * @return array the driver's answer; status none for a payment that was not made
 */
function pg_storefront_payment_ask_iyzico($order, $total)
{
    $earlier = pg_payment_earlier($order, $total, '', array());

    if ($earlier['answer'] === null) {
        return array('status' => 'none', 'log' => $earlier['log']) + pg_payment_answer('earlier', array('success' => true, 'status' => 'none'));
    }

    return $earlier['answer'];
}

/**
 * What became of the payment of an order whose shopper came back: the
 * service is asked, and a payment it took completes the order, once.
 *
 * @param int    $order_id
 * @param string $named the payment the service named in the address, '' for none
 * @param array  $io    stand-ins for tests, over pg_order_under_payment_io(): ask(driver, order, total), release(order_id)
 * @return string placed, unpaid (nothing was taken, the cart is open again) or open (not known yet)
 */
function pg_storefront_payment_return($order_id, $named = '', array $io = array())
{
    return pg_db_not_keeping(function () use ($order_id, $named, $io) {
        $order_id = (int) $order_id;
        $io += array(
            'lock'    => 'pg_payment_order_lock',
            'ask'     => function ($driver, $order, $total) {
                return call_user_func(pg_storefront_payment_drivers()[$driver], $order, $total, function ($operation, $args) use ($driver) {
                    return pg_payment_call($driver, $operation, $args);
                });
            },
            'alert'   => function ($line, $order) {
                return pg_payment_unclear_alert($line, $order, true);
            },
            'release' => 'pg_stock_hold_release',
        ) + pg_order_under_payment_io();

        if (!$io['lock']($order_id)) {
            return 'open';
        }

        $state = pg_storefront_payment_settle($io['order']($order_id), (string) $named, $io);
        $io['unlock']($order_id);

        return $state;
    });
}

/**
 * pg_storefront_payment_return() of the order read under its lock.
 *
 * @param array|null $order
 * @param string     $named
 * @param array      $io
 * @return string
 */
function pg_storefront_payment_settle($order, $named, array $io)
{
    if (!is_array($order)) {
        return 'open';
    }

    if (((string) $order['status'] !== 'incomplete') || !empty($order['order_number'])) {
        return 'placed';
    }

    $driver = pg_payment_earlier_driver($order);

    // The payment was let go of since; a payment at another service is asked
    // about by its own ways.
    if ($driver === '') {
        return 'unpaid';
    }

    if (!isset(pg_storefront_payment_drivers()[$driver])) {
        return 'open';
    }

    $answer = $io['ask']($driver, $order, (int) round((float) $order['total']));

    if ($answer['success'] && in_array($answer['status'], array('paid', 'authorized', 'pending'), true)) {
        return (pg_order_under_payment_taken($order, $answer, $driver, $io) === 'taken') ? 'placed' : 'open';
    }

    $unclear = pg_payment_unclear_line($driver, (int) $order['id'], $answer);

    foreach (($answer['log'] || ($unclear === '')) ? $answer['log'] : array($unclear) as $line) {
        $io['log']($line);
    }

    if ($unclear !== '') {
        $io['alert']($unclear, $order);
    }

    $over = $answer['success'] && ($answer['status'] === 'none');

    // PayPal says that nothing was taken, and only a capture of the site
    // takes it: the order lets go of the payment, which is never captured
    // after that. Only for the payment the address names, so that a return
    // of an earlier one does not end the one the shopper is at now.
    if (!$answer['success'] && !$answer['unclear'] && !empty($answer['raw']['untaken']) && ($named === (string) $order['transaction_id'])) {
        $over = $io['let_go']($order);
    }

    if (!$over) {
        return 'open';
    }

    $io['release']((int) $order['id']);

    return 'unpaid';
}

/**
 * The page a shopper sees who has no address of an application to go on to.
 *
 * @param string $state    pg_storefront_payment_return(), 'invalid' for an address this site did not sign
 * @param string $language html lang code
 * @param array  $home     pg_shipment_lookup_home()
 * @return string HTML
 */
function pg_storefront_payment_return_page($state, $language, array $home)
{
    $texts = array(
        'placed'  => array(lang('Thank you for your order'), lang('Your payment was received and your order has been placed.')),
        'unpaid'  => array(lang('Your order has not been placed'), lang('The payment was not completed. You can go back to where you were shopping and try again.')),
        'open'    => array(lang('Your payment is being checked'), lang('Please do not pay again before the store has checked it.')),
        'invalid' => array(lang('This link is not valid.'), ''),
    );
    $text = $texts[isset($texts[$state]) ? $state : 'open'];

    return pg_legal_document_page_html($text[0],
        '<h2>' . h($text[0]) . '</h2>' . (($text[1] !== '') ? '<p>' . h($text[1]) . '</p>' : '') . '<p><a href="' . h($home['url']) . '">' . h($home['name']) . '</a></p>',
        $language);
}

/**
 * Answers the request of a shopper who comes back from the service's page.
 *
 * @return void
 */
function pg_storefront_payment_return_receive()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_paid_mail.php');

    // The shopper may close the page while the payment is taken.
    pg_ignore_user_abort(true);

    $back = pg_storefront_payment_return_read($_GET, pg_encryption_key_own());
    $state = 'invalid';
    $to = '';

    if ($back !== null) {
        // PayPal adds its own id of the payment to the address.
        $state = pg_storefront_payment_return($back['order_id'], (isset($_GET['token']) && is_string($_GET['token'])) ? $_GET['token'] : '');
        $to = $back['address'];

        if (($to === '') && ($state === 'placed')) {
            $to = pg_order_paid_mail_url(array('id' => $back['order_id']));
        }
    }

    // What the shared code printed on the way through is dropped.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store, private');

    // 303: iyzico sends the shopper with a POST, which must not go on.
    if ($to !== '') {
        header('Location: ' . $to, true, 303);
        exit();
    }

    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: DENY');

    if ($state === 'invalid') {
        http_response_code(404);
    }

    echo pg_storefront_payment_return_page($state, pg_guest_page_language(),
        pg_shipment_lookup_home(defined('TITLE') ? TITLE : '', HOSTNAME_SETTING, PATH, defined('LANGUAGE_PATH') ? LANGUAGE_PATH : ''));
    exit();
}
