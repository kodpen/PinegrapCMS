<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A refund of an order the payment service gave no clear answer to: the trace
 * it leaves, whether it still waits, and "The money went out: record it only"
 * on View Order, which books it as a refund the service answered, once,
 * without asking the service anything.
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

/** Seconds a refund that got no clear answer holds back the next one of the Site API. */
if (!defined('PG_ORDER_REFUND_UNCLEAR_WAIT')) {
    define('PG_ORDER_REFUND_UNCLEAR_WAIT', 3600);
}

/** Seconds View Order offers to record it: the Site Log is searched no further back. */
if (!defined('PG_ORDER_REFUND_UNCLEAR_OFFER')) {
    define('PG_ORDER_REFUND_UNCLEAR_OFFER', 30 * 86400);
}

/**
 * The Site Log line of a refund the payment service gave no clear answer to.
 * It is the only trace of that refund, as nothing is booked: with % for the
 * amount and the service it is the pattern the line is found by
 * (pg_order_refund_unclear()).
 *
 * @param string $order_number pg_order_log_number()
 * @param string $amount       with its currency
 * @param string $service      the service's name for the log
 * @return string
 */
function pg_order_refund_unclear_line($order_number, $amount, $service)
{
    return pg_log_lang(array(
        'string' => 'The refund of {var:2} of order #{var:1} got no clear answer from {var:3}: the money may have been sent. Nothing was recorded; look for the refund on the service\'s own screen before sending it again.',
        'vars'   => array((string) $order_number, (string) $amount, (string) $service)));
}

/**
 * The last refund of an order that got no clear answer and that nothing has
 * settled since, or null. A refund booked after it settles it; one the
 * service refused after it does not, for that says nothing about where the
 * first one's money is.
 *
 * @param array $order id, order_number, status, total, refunded_amount
 * @return array|null id, at (Unix time), amount (as text, with its currency),
 *                    service (its name)
 */
function pg_order_refund_unclear(array $order)
{
    if (in_array((string) ($order['status'] ?? ''), array('cancelled', 'incomplete'), true)
        || ((int) $order['total'] <= (int) ($order['refunded_amount'] ?? 0))) {
        return null;
    }

    $number = pg_order_log_number($order);
    // The log adds who was signed in as another user after the line.
    $line = db_item(
        "SELECT log_id, log_timestamp, log_description FROM log
        WHERE (log_timestamp >= '" . (time() - PG_ORDER_REFUND_UNCLEAR_OFFER) . "')
            AND (log_description LIKE '" . e(pg_order_refund_unclear_line($number, '%', '%')) . "%')
        ORDER BY log_id DESC LIMIT 1");

    if (!is_array($line) || !$line) {
        return null;
    }

    $refunds = db_items(
        "SELECT " . (pg_schema_has('order_refunds', 'notes') ? 'notes' : "'' AS notes") . ", UNIX_TIMESTAMP(created_at) AS booked_at
        FROM order_refunds
        WHERE (order_id = '" . (int) $order['id'] . "') AND (refund_type <> 'points')");

    if (pg_order_refund_unclear_settled($line, is_array($refunds) ? $refunds : array())) {
        return null;
    }

    $amount = $service = '';
    $pattern = str_replace(array('AMOUNT', 'SERVICE'), array('(?<amount>.*)', '(?<service>.*)'), preg_quote(pg_order_refund_unclear_line($number, 'AMOUNT', 'SERVICE'), '/'));

    if (preg_match('/^' . $pattern . '/su', (string) $line['log_description'], $found)) {
        $amount = $found['amount'];
        $service = $found['service'];
    }

    return array('id' => (int) $line['log_id'], 'at' => (int) $line['log_timestamp'], 'amount' => $amount, 'service' => $service);
}

/**
 * Whether a refund of the order booked since settles the unclear one: any
 * later one, or the one whose note names it, whatever the clock did. Pure.
 *
 * @param array $line    the log row: log_id, log_timestamp
 * @param array $refunds order_refunds rows: notes, booked_at (Unix time)
 * @return bool
 */
function pg_order_refund_unclear_settled(array $line, array $refunds)
{
    foreach ($refunds as $refund) {
        if (((int) $refund['booked_at'] >= (int) $line['log_timestamp'])
            || preg_match('/(?:^|\s)' . pg_order_refund_unclear_marker($line['log_id']) . '(?:\s|$)/', (string) $refund['notes'])) {
            return true;
        }
    }

    return false;
}

/**
 * What the order_refunds note of a recorded refund names it by. It stands
 * before the lines marker, whose readers take what follows it. Pure.
 *
 * @param int $id pg_order_refund_unclear()'s id
 * @return string
 */
function pg_order_refund_unclear_marker($id)
{
    return 'unclear:' . (int) $id;
}

/**
 * Books a refund that got no clear answer and that staff found on the
 * service's own screen. Nothing is sent to the service; the rest is what a
 * refund it answered does (pg_order_refund_send(), then the caller's
 * pg_order_refund_follow()). Refused when that refund is not the one the
 * order still waits on, so it is booked once.
 *
 * @param int    $order_id
 * @param array  $ask      as for pg_order_refund_plan()
 * @param array  $unclear  the refund, as pg_order_refund_unclear() gives it;
 *                         its id is enough
 * @param string $log_user as for pg_order_refund_send()
 * @return array as pg_order_refund_send(), with the code no_unclear_refund
 */
function pg_order_refund_record($order_id, array $ask, array $unclear, $log_user = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');

    return pg_order_refund_send($order_id, array('record' => array('id' => (int) ($unclear['id'] ?? 0))) + $ask, $log_user);
}

/** The button that records such a refund. Plain text. */
function pg_order_refund_record_label()
{
    return lang('The money went out: record it only');
}

/**
 * What to do about a refund that got no clear answer. Plain text.
 *
 * @return string
 */
function pg_order_refund_unclear_hint()
{
    return lang(array(
        'string' => 'Look for the refund on the payment service\'s own screen. If it is there, press "{var:1}" on the order, choose the same lines or amount and press "{var:2}": nothing is sent again.',
        'vars'   => array(lang('Refund'), pg_order_refund_record_label())));
}

/**
 * The refund box's note of such a refund.
 *
 * @param array $unclear pg_order_refund_unclear()
 * @return string HTML
 */
function pg_order_refund_unclear_note(array $unclear)
{
    return '<div class="alert theme-warning small py-3">' . h(lang(array(
        'string' => 'The refund of {var:1} got no clear answer from {var:2} ({var:3}): the money may have been sent.',
        'vars'   => array($unclear['amount'], $unclear['service'], get_absolute_time(array('timestamp' => $unclear['at'], 'format' => 'plain_text')))))) . ' '
        . h(lang(array(
            'string' => 'Look for it on that service\'s own screen. If it is there, choose the same lines or amount and press "{var:1}": nothing is sent again, and the rest is done as with any refund.',
            'vars'   => array(pg_order_refund_record_label())))) . '</div>';
}
