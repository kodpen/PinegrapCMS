<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A storefront API order paid on PayPal's or iyzico's own page: what the
 * service is told when the payment starts, and what it is asked when the
 * shopper is back. The order's row alone says which payment that is, and only
 * the service's answer decides. The start and the way back themselves are
 * api_order_payment.php's.
 *
 * Loaded by api_order_payment.php, not by functions.php.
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
 * The services an order is paid at on a page of their own, and how each is
 * asked about the payment the order holds.
 *
 * @return array driver => function (order, total, call), call as
 *               pg_payment_call()
 */
function pg_storefront_payment_drivers()
{
    return array(
        'paypal'          => 'pg_storefront_payment_ask_paypal',
        'pay_with_iyzico' => 'pg_storefront_payment_ask_iyzico',
    );
}

/**
 * What the service's page needs of an order beside its amount.
 *
 * @param int    $order_id
 * @param array  $totals subtotal, discount, shipping
 * @param string $ip     the connection's where the buyer's is not known: iyzico wants one
 * @return array of a driver's authorize() request
 */
function pg_storefront_payment_request($order_id, array $totals, $ip)
{
    $lines = array();
    $result = db_q(pg_order_lines_sql(), array((string) (int) $order_id)) or output_error('Query failed.');

    while ($line = mysqli_fetch_assoc($result)) {
        $lines[] = $line;
    }

    return array(
        'subtotal'  => (int) $totals['subtotal'],
        'discount'  => (int) $totals['discount'],
        'charges'   => array('shipping' => (int) $totals['shipping'], 'surcharge' => 0),
        'lines'     => $lines,
        'ship_to'   => pg_payment_order_ship_to($order_id),
        'basket_id' => (string) (int) $order_id,
        'ip'        => (string) $ip,
    );
}

/**
 * Asks PayPal about the payment the order holds, and captures it when the
 * shopper approved it: PayPal takes no money before that. What a visit keeps
 * at the website's checkout is read from the order's row.
 *
 * @param array    $order orders row
 * @param int      $total
 * @param callable $call  function (driver, operation, args)
 * @return array the driver's answer
 */
function pg_storefront_payment_ask_paypal($order, $total, $call)
{
    return $call('paypal', 'complete', array($order, $total, array(), array(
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
 * What became of the payment of an open order whose shopper is back: the
 * service is asked, and a payment it took completes the order. Under the
 * order's payment lock.
 *
 * @param array  $order  orders row
 * @param string $driver a key of pg_storefront_payment_drivers()
 * @param array  $sent   what the service added to the address
 * @param array  $io     pg_api_order_payment_io()
 * @return array as pg_api_order_pay(); declined when nothing was taken and
 *               the cart is open again, unclear while the order still waits
 */
function pg_storefront_payment_back($order, $driver, array $sent, array $io)
{
    $answer = $io['ask']($driver, $order, (int) round((float) $order['total']));

    if ($answer['success'] && in_array($answer['status'], array('paid', 'authorized', 'pending'), true)) {
        return pg_api_order_payment_taken($order, $answer, $driver, $io);
    }

    if (!empty($answer['unclear'])) {
        return pg_api_order_payment_failed($order, $answer, $driver, true, $io);
    }

    $over = $answer['success'] && ($answer['status'] === 'none');

    // PayPal says that nothing was taken, and only a capture of the site
    // takes it: the order lets go of the payment, which is never captured
    // after that. Only for the payment the address names, so that a return
    // of an earlier one does not end the one the shopper is at now.
    if (!$answer['success'] && !empty($answer['raw']['untaken']) && (($sent['token'] ?? '') === (string) $order['transaction_id'])) {
        $over = $io['let_go']($order);
    }

    if ($over) {
        return pg_api_order_payment_failed($order, $answer, $driver, true, $io);
    }

    foreach ($answer['log'] as $line) {
        $io['log']($line);
    }

    return array('status' => 'unclear', 'error' => (string) $answer['error']);
}
