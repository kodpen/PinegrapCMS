<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a customer does about a return, whichever door they come through: the
 * order page (order_return.php) and the storefront API ask, withdraw and say
 * "sent" here, on one hourly allowance. The rules are those of
 * includes/fn/returns.php. The caller has checked that the order is theirs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Return actions an hour, per customer: a request mails the customer and
// rings the staff's bell, and a withdrawn request can be made again. More
// than any real return takes.
define('PG_RETURN_CUSTOMER_ACTIONS', 10);

/**
 * Counts one action of the customer.
 *
 * @param int $user_id
 * @return bool this one is over the allowance
 */
function pg_return_customer_limited($user_id)
{
    return function_exists('waf_rate_exceeded')
        && waf_rate_exceeded('return|' . (int) $user_id, 'order_return', PG_RETURN_CUSTOMER_ACTIONS, 3600);
}

/**
 * Whether the customer's next action would be over the allowance. Counts
 * nothing.
 *
 * @param int $user_id
 * @return bool
 */
function pg_return_customer_used_up($user_id)
{
    return function_exists('waf_rate_hits')
        && (waf_rate_hits('return|' . (int) $user_id, 'order_return', 3600) >= PG_RETURN_CUSTOMER_ACTIONS);
}

/**
 * Records the customer's request, mails them, rings the staff's bell and
 * writes the activity line. The same request sent twice is written, mailed
 * and rung once.
 *
 * @param array  $order      id, order_number
 * @param int    $user_id
 * @param int    $ship_to_id
 * @param mixed  $quantities order item id => quantity
 * @param string $reason
 * @param string $note
 * @param mixed  $pieces     order item id => pieces
 * @param string $username   for the activity line; '' for the signed-in one
 * @param mixed  $exchange   order item id => the variant wished for instead
 * @param mixed  $parts      order item id => product id => units: kept parts
 *                           of a set returned before
 * @return array pg_return_create()'s
 */
function pg_return_customer_request($order, $user_id, $ship_to_id, $quantities, $reason, $note, $pieces, $username = '', $exchange = array(), $parts = array())
{
    $created = pg_return_create((int) $order['id'], (int) $ship_to_id, $quantities, $reason, $note,
        array('source' => 'customer', 'user_id' => (int) $user_id, 'pieces' => $pieces, 'exchange' => $exchange, 'parts' => $parts));

    if (!$created['ok'] || !empty($created['repeat'])) {
        return $created;
    }

    // The request is kept whatever happens to the mail and the bell.
    pg_return_send_request_mail($created['id']);
    pg_return_notify_staff($created['id'], 'requested');

    log_activity(pg_log_lang(array('string' => 'Return request {var:1} was made for order {var:2}.', 'vars' => array($created['id'], pg_return_customer_order_name($order)))), $username);

    return $created;
}

/**
 * Whether the customer may make a move on a return of the order, in their
 * own words. Writes nothing.
 *
 * @param int    $order_id
 * @param int    $return_id
 * @param string $target 'closed' (withdraw the request) or 'shipped'
 * @return array ok, error, code: return_missing or return_not_movable
 */
function pg_return_customer_move_check($order_id, $return_id, $target)
{
    $current = ((int) $return_id > 0) ? db_item("SELECT order_id, status FROM order_returns WHERE id = '" . (int) $return_id . "'") : null;

    // A return of another order is not one of this customer's.
    if (!$current || ((int) $current['order_id'] !== (int) $order_id)) {
        return array('ok' => false, 'error' => lang('The return could not be found.'), 'code' => 'return_missing');
    }

    // The shop answered meanwhile: said in the customer's words rather than
    // as the two statuses.
    if (!in_array($target, array('closed', 'shipped'), true) || !pg_return_can_move((string) $current['status'], $target, 'customer')) {
        return array('ok' => false, 'error' => lang('This return request can no longer be changed here.'), 'code' => 'return_not_movable');
    }

    return array('ok' => true, 'error' => '', 'code' => '');
}

/**
 * The customer's own move on a return: withdraw the request, or say the
 * parcel is on its way, which rings the staff's bell.
 *
 * @param array  $order           id, order_number
 * @param int    $user_id
 * @param int    $return_id
 * @param string $target          'closed' or 'shipped'
 * @param mixed  $tracking_number of a parcel sent back
 * @param string $username        as pg_return_customer_request()
 * @return array as pg_return_customer_move_check()
 */
function pg_return_customer_move($order, $user_id, $return_id, $target, $tracking_number = '', $username = '')
{
    $checked = pg_return_customer_move_check($order['id'], $return_id, $target);

    if (!$checked['ok']) {
        return $checked;
    }

    $options = array('by' => 'customer', 'user_id' => (int) $user_id);

    if ($target === 'shipped') {
        $options['tracking_number'] = $tracking_number;
    }

    $moved = pg_return_move($return_id, $target, $options);

    if (!$moved['ok']) {
        return array('ok' => false, 'error' => $moved['error'], 'code' => 'return_not_movable');
    }

    $names = array((int) $return_id, pg_return_customer_order_name($order));

    if ($target === 'shipped') {
        pg_return_notify_staff($return_id, 'shipped');
        log_activity(pg_log_lang(array('string' => 'Return request {var:1} of order {var:2} was sent back by the customer.', 'vars' => $names)), $username);
    } else {
        log_activity(pg_log_lang(array('string' => 'Return request {var:1} of order {var:2} was withdrawn by the customer.', 'vars' => $names)), $username);
    }

    return $checked;
}

/**
 * The order as the log names it: its number, else its id. Pure.
 *
 * @param array $order id, order_number
 * @return string
 */
function pg_return_customer_order_name($order)
{
    return ((string) $order['order_number'] !== '') ? (string) $order['order_number'] : (string) (int) $order['id'];
}
