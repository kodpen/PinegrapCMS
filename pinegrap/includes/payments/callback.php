<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Payments - what payment_callback.php does with a message a payment service
 * sends on its own (a webhook, a server-to-server callback).
 *
 * The driver's notify() checks the message's signature and says what it is
 * about (pg_payment_<key>_notify(), includes/payments/driver.php); this file
 * finds the order it names and decides what the store does. Mostly that is
 * telling the people who run the site: a payment that went through for an
 * order still incomplete, a refund or a dispute made on the service's own
 * screen each write a line to the activity log and raise an operations alert
 * (pg_ops_alert()). Two changes are made to an order: recording the payment
 * of an order placed with its payment pending (pg_order_payment_pending())
 * once the service reports it settled, for the amount the order totals; and
 * completing an order still incomplete whose own payment the service reports
 * taken, for its total in the store's currency, or, for an order that charges
 * nothing today, whose own card it reports saved, when the visitor left
 * before coming back (pg_order_complete_from_payment()).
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
 * The largest body accepted. A service's event is a few kilobytes.
 *
 * @return int bytes
 */
function pg_payment_callback_max_body()
{
    return 1048576;
}

/**
 * The request's headers from $_SERVER, by lowercase name with dashes:
 * HTTP_STRIPE_SIGNATURE -> stripe-signature. getallheaders() is not there
 * under every server API (PHP-FPM before 7.3).
 *
 * @param array $server
 * @return array
 */
function pg_payment_request_headers($server)
{
    $headers = array();

    foreach ((array) $server as $name => $value) {
        if (!is_string($name) || !is_scalar($value)) {
            continue;
        }

        if (strpos($name, 'HTTP_') === 0) {
            $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = (string) $value;
        } elseif (in_array($name, array('CONTENT_TYPE', 'CONTENT_LENGTH'), true)) {
            $headers[strtolower(str_replace('_', '-', $name))] = (string) $value;
        }
    }

    return $headers;
}

/**
 * How the order a notify() answer names is looked up: by id when the
 * reference is an order id, else by the payment id the order keeps as its
 * transaction id.
 *
 * @param array $answer pg_payment_answer()
 * @return array id (int, 0 for none), transaction_id ('' for none)
 */
function pg_payment_notify_order_terms($answer)
{
    $reference = isset($answer['order_reference']) ? (string) $answer['order_reference'] : '';

    if (preg_match('/^[1-9][0-9]{0,18}$/', $reference) === 1) {
        return array('id' => (int) $reference, 'transaction_id' => '');
    }

    return array('id' => 0, 'transaction_id' => $reference);
}

/**
 * The order a payment attempt was made for, when the driver says so
 * (raw.attempt_order_id: PayTR's merchant_oid "PG<id>T<time>", new for each
 * attempt, while the order keeps only the last one). Pure.
 *
 * @param array $answer pg_payment_answer() of notify()
 * @return int order id, 0 for none
 */
function pg_payment_notify_attempt_order_id($answer)
{
    $id = isset($answer['raw']['attempt_order_id']) ? $answer['raw']['attempt_order_id'] : 0;

    return (is_int($id) && ($id > 0)) ? $id : 0;
}

/**
 * Whether a payment a notify() answer reports is an earlier attempt of an
 * order still incomplete: started by this store (raw.attempt_started,
 * pg_payment_notify_attempt_started()) for this order
 * (pg_payment_notify_attempt_order_id()), though the order keeps a later
 * attempt's id. Such a payment is the order's
 * own only for its total in its currency (pg_payment_notify_matches_order()).
 * Pure.
 *
 * @param array $answer pg_payment_answer() of notify()
 * @param array $order  pg_payment_notify_order()
 * @return bool
 */
function pg_payment_notify_attempt_of_order($answer, $order)
{
    $attempt = pg_payment_notify_attempt_order_id($answer);

    return ($attempt > 0)
        && ($attempt === (int) ($order['id'] ?? 0))
        && (($answer['raw']['attempt_started'] ?? '') === 'yes')
        && ((string) ($order['status'] ?? '') === 'incomplete');
}

/**
 * Whether a message would have paid an open order, by its number, total and
 * currency, but reports a payment this store is not known to have started.
 * Pure.
 *
 * @param array  $answer         pg_payment_answer() of notify()
 * @param array  $order          pg_payment_notify_order()
 * @param string $store_currency the order's currency
 * @return bool
 */
function pg_payment_notify_not_started($answer, $order, $store_currency)
{
    $known = $answer;
    $known['raw']['attempt_started'] = 'yes';

    return !pg_payment_notify_own_payment($answer, (string) ($order['transaction_id'] ?? ''))
        && !pg_payment_notify_attempt_of_order($answer, $order)
        && pg_payment_notify_attempt_of_order($known, $order)
        && pg_payment_notify_matches_order($known, $order, $store_currency);
}

/**
 * Whether this store started the payment attempt a message is about, for a
 * driver whose number names the order (raw.attempt_order_id). The driver
 * finds the store's own mark in the number (raw.attempt_marked). A number
 * without one, from before the marks, is looked for in the Site Log: the
 * line of a started payment names its number, and is written in the moment
 * the number itself carries (raw.attempt_at).
 *
 *   yes      the mark holds, or the line is there
 *   no       the log goes back further than that moment and has no such line
 *   unknown  the log begins later (it was cleared): nobody can say
 *
 * @param array    $answer pg_payment_answer() of notify()
 * @param callable $logged answers whether a line that holds the number was
 *                         written between two moments: (number, from, to)
 * @param callable $before answers whether the log has a line of a moment or
 *                         an earlier one: (moment)
 * @return string yes, no or unknown; '' for a message that names no attempt
 */
function pg_payment_notify_attempt_started($answer, $logged = 'pg_payment_notify_log_names', $before = 'pg_payment_notify_log_reaches')
{
    $at = isset($answer['raw']['attempt_at']) ? $answer['raw']['attempt_at'] : 0;

    if ((pg_payment_notify_attempt_order_id($answer) <= 0) || !is_int($at) || ($at <= 0)) {
        return '';
    }

    if (!empty($answer['raw']['attempt_marked'])) {
        return 'yes';
    }

    // The number is made before the service is asked, the line after its
    // answer: up to the request's own limit later.
    if (call_user_func($logged, (string) $answer['transaction_id'], $at - 5, $at + 120)) {
        return 'yes';
    }

    return call_user_func($before, $at) ? 'no' : 'unknown';
}

/**
 * @param string $number
 * @param int    $from
 * @param int    $to
 * @return bool
 */
function pg_payment_notify_log_names($number, $from, $to)
{
    return ($number !== '') && ((int) db_value(
        "SELECT COUNT(*) FROM log
        WHERE (log_timestamp BETWEEN '" . (int) $from . "' AND '" . (int) $to . "')
            AND (log_description LIKE '%" . e(escape_like($number)) . "%')") > 0);
}

/**
 * @param int $at
 * @return bool
 */
function pg_payment_notify_log_reaches($at)
{
    return (string) db_value("SELECT log_id FROM log WHERE log_timestamp <= '" . (int) $at . "' LIMIT 1") !== '';
}

/**
 * The orders row a notify() answer names.
 *
 * @param array $answer pg_payment_answer()
 * @return array|null id, status, transaction_id, reference_code, payment_method, total,
 *                    paid_at (0 on a schema without the column); for a saved
 *                    card also discount, discount_offer_id, shipping and
 *                    shipping_now (pg_payment_notify_order_free())
 */
function pg_payment_notify_order($answer)
{
    $terms = pg_payment_notify_order_terms($answer);

    if ($terms['id'] > 0) {
        $where = "id = '" . $terms['id'] . "'";
    } elseif ($terms['transaction_id'] !== '') {
        $where = "transaction_id = '" . e($terms['transaction_id']) . "'";
    } else {
        return null;
    }

    $paid_at = pg_schema_has('orders', 'paid_at') ? 'paid_at' : '0 AS paid_at';
    // A market's order is charged in its own currency (order_currency.php).
    $charged = pg_order_charged_ready() ? ', charged_currency' : '';
    // What the store has refunded itself, for a refund message.
    $refunded = pg_schema_has('orders', 'refunded_amount') ? ', refunded_amount' : '';
    // The cancellation's own void records its refund here, not in
    // refunded_amount (pg_payment_notify_refund_known()).
    $refunded .= pg_schema_has('orders', 'refund_status') ? ', refund_status, refund_reference' : '';
    $columns = "id, order_number, status, transaction_id, reference_code, payment_method, total, " . $paid_at . $charged . $refunded;

    if (($answer['status'] ?? '') === 'saved') {
        $columns .= ", discount, discount_offer_id, shipping, (SELECT COALESCE(SUM(ship_tos.shipping_cost), 0) FROM ship_tos WHERE ship_tos.order_id = orders.id) AS shipping_now";
    }

    $order = db_item("SELECT " . $columns . " FROM orders WHERE " . $where . " ORDER BY id DESC LIMIT 1");

    // A payment of an earlier attempt: the order keeps a later one's id.
    if (!is_array($order) && (pg_payment_notify_attempt_order_id($answer) > 0)) {
        $order = db_item("SELECT " . $columns . " FROM orders WHERE id = '" . pg_payment_notify_attempt_order_id($answer) . "'");
    }

    // The fee of a submitted form that was deleted while its payment ran.
    if (is_array($order) && (((string) $order['status'] === 'incomplete') || pg_order_payment_pending($order))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');
        $order['record_gone'] = pg_form_fee_record_gone((int) $order['id']);
    }

    return is_array($order) ? $order : null;
}

/**
 * Whether the payment a notify() answer reports is the one an order's
 * transaction id names: the payment's own id, or the id of the service's
 * order it belongs to (raw.order_id: PayPal's capture names its PayPal
 * order, the id an order the visitor left incomplete keeps from the
 * redirect). Pure.
 *
 * @param array  $answer            pg_payment_answer() of notify()
 * @param string $order_transaction orders.transaction_id
 * @return bool
 */
function pg_payment_notify_own_payment($answer, $order_transaction)
{
    $order_transaction = (string) $order_transaction;

    if ($order_transaction === '') {
        return false;
    }

    $related = (isset($answer['raw']['order_id']) && is_string($answer['raw']['order_id'])) ? $answer['raw']['order_id'] : '';

    return ($order_transaction === (string) ($answer['transaction_id'] ?? ''))
        || ($order_transaction === $related);
}

/**
 * Whether a payment a notify() answer reports is the incomplete order's own,
 * whole: the order keeps that payment id, or the service's order id the
 * payment belongs to, as its transaction id (written when the visitor was
 * sent to the service; pg_payment_notify_own_payment()) or the payment is an
 * earlier attempt of it (pg_payment_notify_attempt_of_order()), the amount equals orders.total in
 * integer hundredths, or exceeds it by the installment difference of a
 * payment in two or more installments (pg_payment_paid_totals()), and the
 * currency is the one the order is kept in. Pure.
 *
 * @param array  $answer         pg_payment_answer() of notify()
 * @param array  $order          pg_payment_notify_order()
 * @param string $store_currency the order's currency (pg_order_amount_currency())
 * @return bool
 */
function pg_payment_notify_matches_order($answer, $order, $store_currency)
{
    $currency = (isset($answer['raw']['currency']) && is_string($answer['raw']['currency'])) ? strtoupper($answer['raw']['currency']) : '';

    return (pg_payment_notify_own_payment($answer, (string) ($order['transaction_id'] ?? '')) || pg_payment_notify_attempt_of_order($answer, $order))
        && (pg_payment_paid_totals($answer['amount'] ?? null, $answer['installments'] ?? 0, $order['total'] ?? null) !== null)
        && ($currency !== '')
        && ($currency === strtoupper((string) $store_currency));
}

/**
 * Whether the card a notify() answer reports saved was saved for this order:
 * the message carries the order's reference code beside its id, which an
 * order of the same number in another shop on the service account has not.
 * Pure.
 *
 * @param array      $answer pg_payment_answer() of notify()
 * @param array|null $order  pg_payment_notify_order()
 * @return bool
 */
function pg_payment_notify_saved_for($answer, $order)
{
    $code = (isset($answer['raw']['reference_code']) && is_string($answer['raw']['reference_code'])) ? $answer['raw']['reference_code'] : '';

    return ($answer['status'] === 'saved')
        && is_array($order)
        && ($code !== '')
        && ($code === (string) ($order['reference_code'] ?? ''));
}

/**
 * Whether an incomplete order that totalled nothing when the visitor was sent
 * to confirm the card still does. The total the order keeps is the one from
 * then; a discount whose offer has left the cart since, or a shipping cost
 * the cart did not have, means it costs something now. (Changed items are
 * found by pg_order_complete_from_payment(), and gift cards it can no longer
 * redeem hold the order as awaiting payment.) Pure.
 *
 * @param array $order pg_payment_notify_order() of a saved card
 * @return bool
 */
function pg_payment_notify_order_free($order)
{
    $figure = function ($name) use ($order) {
        return (int) round((float) ($order[$name] ?? 0));
    };

    return is_numeric($order['total'] ?? null)
        && ($figure('total') === 0)
        && !(($figure('discount') > 0) && ($figure('discount_offer_id') === 0))
        && !(($figure('shipping') === 0) && ($figure('shipping_now') > 0));
}

/**
 * Whether a saved card completes the incomplete order it names: saved for
 * this order (pg_payment_notify_saved_for()), by the request the order keeps
 * from the redirect, while the order still totals nothing, in the currency
 * its later charges were agreed in. Pure.
 *
 * @param array  $answer         pg_payment_answer() of notify(), status saved
 * @param array  $order          pg_payment_notify_order()
 * @param string $store_currency the order's currency (pg_order_amount_currency())
 * @return bool
 */
function pg_payment_notify_saved_matches($answer, $order, $store_currency)
{
    $currency = (isset($answer['raw']['currency']) && is_string($answer['raw']['currency'])) ? strtoupper($answer['raw']['currency']) : '';

    return pg_payment_notify_saved_for($answer, $order)
        && pg_payment_notify_own_payment($answer, (string) ($order['transaction_id'] ?? ''))
        && pg_payment_notify_order_free($order)
        && ($currency !== '')
        && ($currency === strtoupper((string) $store_currency));
}

/**
 * Whether a taken payment names an order of this store that keeps another
 * payment: the shopper paid twice (a first payment whose answer was lost, a
 * payment page still open in another tab). What tells it from an order of
 * another shop on the same service account is the order's reference code
 * beside the order id (raw.reference_code: Stripe's metadata), or, for a
 * payment number that names the order alone, that this store started it
 * (raw.attempt_started, pg_payment_notify_attempt_started()). Where that
 * cannot be known the payment is told: a needless look costs less than a
 * payment nobody hears of. Pure.
 *
 * @param array      $answer pg_payment_answer() of notify()
 * @param array|null $order  pg_payment_notify_order()
 * @return bool
 */
function pg_payment_notify_second_payment($answer, $order)
{
    $code = (isset($answer['raw']['reference_code']) && is_string($answer['raw']['reference_code'])) ? $answer['raw']['reference_code'] : '';

    if (!is_array($order) || !in_array($answer['status'], array('paid', 'authorized'), true)) {
        return false;
    }

    if (($code !== '') && ($code === (string) ($order['reference_code'] ?? ''))) {
        return true;
    }

    $attempt = pg_payment_notify_attempt_order_id($answer);

    return ($attempt > 0) && ($attempt === (int) ($order['id'] ?? 0))
        && in_array($answer['raw']['attempt_started'] ?? '', array('yes', 'unknown'), true);
}

/**
 * What the store writes about a second payment
 * (pg_payment_notify_second_payment()), by what became of the order. Pure.
 *
 * @param array $order pg_payment_notify_order()
 * @return string a result of pg_payment_notify_line()
 */
function pg_payment_notify_second_result($order)
{
    if ((string) ($order['transaction_id'] ?? '') === '') {
        return 'second_placed';
    }

    $results = array('cancelled' => 'second_cancelled', 'incomplete' => 'second_incomplete');

    return $results[(string) ($order['status'] ?? '')] ?? 'second_payment';
}

/**
 * The service's own line of a message: its answer's first log line.
 *
 * @param string $key
 * @param array  $answer
 * @return string
 */
function pg_payment_notify_source($key, $answer)
{
    return isset($answer['log'][0])
        ? $answer['log'][0]
        : pg_log_lang(array('string' => '{var:1} reports {var:2} for payment {var:3}', 'vars' => array(pg_payment_log_name($key), $answer['status'], $answer['transaction_id'])));
}

/**
 * What the store does with a notify() answer for the order it names. Pure:
 * the caller writes the log lines and raises the alert.
 *
 *   refused        not signed, not readable, no secret: 400, nothing done
 *   error          the driver failed in a way that says nothing (it threw):
 *                  500, so the service sends it again
 *   ignored        an event the store does not use: 200
 *   unknown_order  no order of this store, or a payment that is not known to
 *                  be for this store's order of that number: 200, nothing
 *                  done
 *   nothing        a payment for an order already placed and paid, or
 *                  cancelled after its payment was recorded, or a failed
 *                  payment for an order still incomplete (a declined attempt
 *                  at the checkout): 200; or a refund the order already
 *                  records (pg_payment_notify_refund_known()): 200 and a log
 *                  line
 *   recorded       a payment for an order placed with its payment pending,
 *                  for the order's total: 200, a log line, and the caller
 *                  marks the order paid (mark_paid); with an alert beside it
 *                  when the submitted form it is the fee of was deleted
 *   complete       a payment taken or authorized for an order still
 *                  incomplete, which is the order's own payment id or an
 *                  earlier attempt of it (pg_payment_notify_attempt_of_order()), for its
 *                  total, in the store's currency: 200, and the caller
 *                  completes the order (complete) and writes the log line;
 *                  or a card saved for an incomplete order that charges
 *                  nothing today (pg_payment_notify_saved_matches())
 *   alerted        a second payment of an order that keeps another one, is
 *                  placed without it or is cancelled, one started earlier
 *                  for another total, or one for an order that was deleted
 *                  since (pg_payment_notify_second_payment()),
 *                  a payment or a saved card for an order still incomplete
 *                  that does not match it, a payment for an order cancelled before its
 *                  payment was recorded, a payment for the fee of a submitted form that
 *                  was deleted (record_gone), a pending payment for another amount, a refund
 *                  for more than the order records as refunded (made on the
 *                  service's own screen), a failed payment of a placed order,
 *                  a cancellation or a dispute: 200, a log line and an alert
 *
 * @param string     $key            driver key
 * @param array      $answer         pg_payment_answer() of notify(); the
 *                                   payment's currency in raw.currency
 * @param array|null $order          pg_payment_notify_order()
 * @param string     $store_currency the order's currency (pg_order_amount_currency())
 * @return array http (status code), status, log (lines), alert (detail, '' for none),
 *               mark_paid (bool), complete (bool), source (the service's line,
 *               once the message names an order), second (bool: the alert is
 *               about a payment beside the order's own)
 */
function pg_payment_notify_outcome($key, $answer, $order, $store_currency = '')
{
    $outcome = array('http' => 200, 'status' => '', 'log' => array(), 'alert' => '', 'mark_paid' => false, 'complete' => false, 'second' => false);

    if (empty($answer['success'])) {
        if (!empty($answer['raw']['ignored'])) {
            $outcome['status'] = 'ignored';
        } elseif (!empty($answer['unclear'])) {
            $outcome['http'] = 500;
            $outcome['status'] = 'error';
        } else {
            $outcome['http'] = 400;
            $outcome['status'] = 'refused';
        }

        return $outcome;
    }

    // The lines name the order as every screen does.
    $order_name = is_array($order) ? pg_order_log_number($order) : '';

    $order_transaction = (is_array($order) && isset($order['transaction_id'])) ? (string) $order['transaction_id'] : '';

    $second = function ($order_id, $result, $payment = '') use ($outcome, $key, $answer) {
        $line = pg_payment_notify_line($key, pg_payment_notify_source($key, $answer), $order_id, $result, array('payment' => $payment));

        return array('status' => 'alerted', 'log' => array($line), 'alert' => $line, 'second' => true) + $outcome;
    };

    // An order this store started the payment for and has deleted since.
    if (!is_array($order) && in_array($answer['status'], array('paid', 'authorized'), true) && (($answer['raw']['attempt_started'] ?? '') === 'yes')) {
        return $second(pg_payment_notify_attempt_order_id($answer), 'second_deleted');
    }

    if (is_array($order) && in_array($answer['status'], array('paid', 'authorized'), true) && pg_payment_notify_not_started($answer, $order, $store_currency)) {
        return $second($order_name, 'not_started');
    }

    // A metadata order id from another shop on the same account names an
    // order of this one by chance; its payment id gives it away.
    if (!is_array($order)
        || (($order_transaction !== '') && ($answer['transaction_id'] !== '') && !pg_payment_notify_own_payment($answer, $order_transaction)
            && !(pg_payment_notify_attempt_of_order($answer, $order) && pg_payment_notify_matches_order($answer, $order, $store_currency)))) {
        $outcome['status'] = 'unknown_order';

        if (pg_payment_notify_second_payment($answer, $order)) {
            return $second($order_name, pg_payment_notify_second_result($order), $order_transaction);
        }

        return $outcome;
    }

    // An order that keeps no payment id, beside a number that names an order
    // alone: another shop's payment unless this one started it.
    if (($order_transaction === '') && (($answer['raw']['attempt_started'] ?? '') === 'no')) {
        $outcome['status'] = 'unknown_order';

        return $outcome;
    }

    // Placed without a payment (nothing left to pay, a bank transfer), while
    // a payment started before was taken. One cancelled before anything was
    // paid has its own line below.
    if (($order_transaction === '') && ((string) $order['status'] !== 'incomplete')
        && (((string) $order['status'] !== 'cancelled') || ((int) ($order['paid_at'] ?? 0) > 0))
        && pg_payment_notify_second_payment($answer, $order)) {
        return $second($order_name, pg_payment_notify_second_result($order));
    }

    $source = pg_payment_notify_source($key, $answer);
    $outcome['source'] = $source;

    // A card saved without a payment: no money moved, so an order that is no
    // longer incomplete has nothing to be told.
    if ($answer['status'] === 'saved') {
        if (!pg_payment_notify_saved_for($answer, $order)) {
            $outcome['status'] = 'unknown_order';

            return $outcome;
        }

        if ((string) $order['status'] !== 'incomplete') {
            $outcome['status'] = 'nothing';

            return $outcome;
        }

        if (pg_payment_notify_saved_matches($answer, $order, $store_currency)) {
            $outcome['status'] = 'complete';
            $outcome['log'] = array(pg_payment_notify_line($key, $source, $order_name, 'completed'));
            $outcome['complete'] = true;

            return $outcome;
        }

        $line = pg_payment_notify_line($key, $source, $order_name, 'saved_not_matching');
    } elseif (($answer['status'] === 'paid') && pg_order_payment_pending($order)) {
        if (($order_transaction !== '') && ($answer['amount'] !== null) && ((int) $answer['amount'] === (int) ($order['total'] ?? -1))) {
            $outcome['status'] = 'recorded';
            $outcome['log'] = array(pg_payment_notify_line($key, $source, $order_name, 'recorded'));
            $outcome['mark_paid'] = true;

            // The fee of a submitted form that is gone: the money came, so
            // it is recorded, and the staff are told to give it back.
            if (!empty($order['record_gone'])) {
                $outcome['log'] = array(pg_payment_notify_line($key, $source, $order_name, 'recorded_gone'));
                $outcome['alert'] = $outcome['log'][0];
            }

            return $outcome;
        }

        $line = pg_payment_notify_line($key, $source, $order_name, ($order_transaction === '') ? 'not_started' : 'not_total');
    } elseif (in_array($answer['status'], array('paid', 'authorized'), true)) {
        // Cancelled before its payment was recorded (a pending capture the
        // operator gave up on, a basket cancelled while the visitor paid):
        // the money arrived on an order the store no longer ships.
        if (((string) $order['status'] === 'cancelled') && ((int) ($order['paid_at'] ?? 0) === 0)) {
            $line = pg_payment_notify_line($key, $source, $order_name, 'cancelled');
            $outcome['status'] = 'alerted';
            $outcome['log'] = array($line);
            $outcome['alert'] = $line;

            return $outcome;
        }

        if ((string) $order['status'] !== 'incomplete') {
            $outcome['status'] = 'nothing';

            return $outcome;
        }

        // The fee of a submitted form that is gone: as for a cancelled order,
        // the money arrived for something the store no longer gives.
        if (!empty($order['record_gone'])) {
            $line = pg_payment_notify_line($key, $source, $order_name, 'record_gone');
            $outcome['status'] = 'alerted';
            $outcome['log'] = array($line);
            $outcome['alert'] = $line;

            return $outcome;
        }

        if (pg_payment_notify_matches_order($answer, $order, $store_currency)) {
            $outcome['status'] = 'complete';
            $outcome['log'] = array(pg_payment_notify_line($key, $source, $order_name, 'completed'));
            $outcome['complete'] = true;

            return $outcome;
        }

        $line = pg_payment_notify_line($key, $source, $order_name, 'not_matching');
    } elseif (($answer['status'] === 'refunded') && pg_payment_notify_refund_known($answer, $order)) {
        // A refund the store made itself (the order screen's, a return's):
        // the order already records it, so there is nothing to check.
        $outcome['status'] = 'nothing';
        $outcome['log'] = array(pg_payment_notify_line($key, $source, $order_name, 'known_refund'));

        return $outcome;
    } elseif (($answer['status'] === 'cancelled') && ((string) $order['status'] === 'incomplete')) {
        // A declined attempt while the visitor is still at the checkout
        // (Stripe reports each one): the order was never placed, and the
        // visitor may pay again.
        $outcome['status'] = 'nothing';

        return $outcome;
    } else {
        $line = pg_payment_notify_line($key, $source, $order_name, (pg_payment_notify_dispute($answer) !== '') ? 'disputed' : 'unchanged');
    }

    $outcome['status'] = 'alerted';
    $outcome['log'] = array($line);
    $outcome['alert'] = $line;

    return $outcome;
}

/**
 * Seconds a refund message waits for the order screen's refund lock: long
 * enough for the service call and the write that follows, short of the
 * service's own delivery timeout (Stripe waits about 20 seconds).
 *
 * @return int
 */
function pg_payment_notify_refund_wait()
{
    return 10;
}

/**
 * Waits for a checkout that is still writing the order a payment is for. A
 * card charged without the bank's page is written on its order only after
 * the service has answered, and the service's message can come first (a card
 * saved without that page as well): the order is then incomplete and keeps no
 * payment. It is read again each second, as long as
 * pg_payment_notify_refund_wait(), until the checkout has written it; an
 * order that stays so is one whose checkout never learned of the payment.
 *
 * @param array      $answer pg_payment_answer() of notify()
 * @param array|null $order  pg_payment_notify_order()
 * @param callable   $read   answers the order's row as it is now
 * @param callable   $pause  waits a second
 * @return array|null the order as last read
 */
function pg_payment_notify_wait_placed($answer, $order, $read, $pause)
{
    for ($second = 0; $second < pg_payment_notify_refund_wait(); $second++) {
        if (!is_array($order)
            || (!in_array($answer['status'], array('paid', 'authorized'), true) && !pg_payment_notify_saved_for($answer, $order))
            || ((string) $order['status'] !== 'incomplete')
            || ((string) $order['transaction_id'] !== '')) {
            return $order;
        }

        call_user_func($pause);
        $order = call_user_func($read);
    }

    return $order;
}

/**
 * Whether a refund a notify() answer reports is one the order already
 * records: its amount (integer hundredths, everything refunded on the
 * payment so far: Stripe's amount_refunded is cumulative) is above 0 and not
 * more than orders.refunded_amount, which every refund the store makes adds
 * to in the same hundredths (pg_order_refunded_add_expr()). A cancelled
 * order whose refund_status is 'refunded' with a reference that is not a
 * store credit one had its payment given back by the cancellation's void
 * (the driver's cancel(), which writes no refunded_amount): it knows its whole
 * total as refunded. An order that records no refund, a message with no
 * amount, or one for more is not known. Pure.
 *
 * @param array $answer pg_payment_answer() of notify(), status refunded
 * @param array $order  pg_payment_notify_order(), with refunded_amount
 * @return bool
 */
function pg_payment_notify_refund_known($answer, $order)
{
    $amount = $answer['amount'] ?? null;
    $recorded = (is_array($order) && isset($order['refunded_amount']) && is_numeric($order['refunded_amount']))
        ? (int) round((float) $order['refunded_amount'])
        : 0;

    if (is_array($order) && pg_payment_notify_order_voided($order)) {
        $recorded = max($recorded, is_numeric($order['total'] ?? null) ? (int) round((float) $order['total']) : 0);
    }

    return is_numeric($amount) && ((int) $amount > 0) && ($recorded > 0) && ((int) $amount <= $recorded);
}

/**
 * The outcome of a refund made on the service's own screen, with the invoices
 * its money pays by now said in the log line and the alert. The message
 * carries everything refunded on the payment so far, so only what the order
 * does not record yet is new.
 *
 * @param array $outcome pg_payment_notify_outcome()
 * @param array $answer  pg_payment_answer() of notify(), status refunded
 * @param array $order   pg_payment_notify_order()
 * @param array|null $back pg_order_auto_receipt_back(): what the till of the
 *                       order's automatic receipt gave back for this message
 * @return array the outcome
 */
function pg_payment_notify_elsewhere($outcome, $answer, $order, $back = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');

    // The till paid it out, now or at an earlier message: the ERP knows.
    $known = is_array($back) && (!empty($back['done']) || (($back['skipped'] ?? '') === 'nothing'));

    // A message without an amount says a refund and not how much: the whole
    // order is looked at.
    $amount = is_numeric($answer['amount'] ?? null) ? (int) $answer['amount'] : (int) round((float) $order['total']);
    $elsewhere = $known ? pg_refund_elsewhere_gone((int) $order['id'], true)
        : pg_refund_elsewhere((int) $order['id'], $amount - (int) round((float) ($order['refunded_amount'] ?? 0)));

    if ($elsewhere['amount'] > 0) {
        $said = ' ' . pg_staff_lang(function () use ($elsewhere, $known) {
            // Nothing is taken off by itself. The note with its button stands
            // on the invoice once the ERP knows that the money went out.
            return pg_refund_elsewhere_text($elsewhere, false) . ' '
                . ($known ? lang('The payment to the customer is recorded in the ERP; the invoice and the account show a note about this money.') : lang('The payment to the customer has to be recorded on the order\'s "Invoice and delivery documents" card; the invoice and the account then show a note about this money.'));
        });
        $outcome['alert'] .= $said;

        if (!empty($outcome['log'])) {
            $outcome['log'][count($outcome['log']) - 1] .= $said;
        }
    }

    return $outcome;
}

/**
 * The outcome of a refund the order does not record, while an attempt of it
 * waits for a clear answer: the message may be about that one, so the line and
 * the alert say where it is settled.
 *
 * @param array      $outcome pg_payment_notify_outcome()
 * @param array|null $attempt pg_refund_attempt_open()
 * @return array the outcome
 */
function pg_payment_notify_open_attempt($outcome, $attempt)
{
    if (!is_array($attempt)) {
        return $outcome;
    }

    $said = ' ' . pg_staff_lang(function () use ($attempt) {
        // Short: an alert is cut.
        return lang(array('string' => 'It may be refund attempt {var:1}, which got no clear answer: settle it on the order\'s screen.', 'vars' => array((int) $attempt['id'])));
    });
    $outcome['alert'] .= $said;

    if (!empty($outcome['log'])) {
        $outcome['log'][count($outcome['log']) - 1] .= $said;
    }

    return $outcome;
}

/**
 * Answers a message about a refund that came back (status failed) and ends
 * the request. A message about no refund of this store is acknowledged; a busy
 * order answers 503, so the service sends it again.
 *
 * @param string $key
 * @param array  $answer notify()'s answer with raw.refund
 * @return void
 */
function pg_payment_callback_refund_failed($key, $answer)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');

    $back = pg_refund_attempt_came_back($key, is_array($answer['raw']['refund'] ?? null) ? $answer['raw']['refund'] : array());

    if (!empty($back['busy'])) {
        pg_payment_callback_answer(503, array('status' => 'busy'));
    }

    if ($back === null) {
        pg_payment_callback_answer(200, array('status' => 'nothing'));
    }

    $line = pg_staff_lang(function () use ($back) {
        return pg_refund_attempt_came_back_text($back['order'], $back['attempt'], $back['invoice']);
    });
    log_activity($line, 'SYSTEM');
    pg_ops_alert('payment_notice', $line, pg_payment_alert_subject((int) $back['order']['id']) . '_refund_' . (int) $back['attempt']['id']);
    pg_payment_callback_answer(200, array('status' => 'alerted'));
}

/**
 * Whether a cancelled order's payment was given back by the cancellation's
 * void: refund_status 'refunded' and a refund reference that is the
 * service's (pg_payment_cancel_outcome() writes the refund id, else the
 * payment id). A store credit refund of a cancelled order writes
 * 'refunded' with a store_credit: reference: the card was not refunded. Pure.
 *
 * @param array $order pg_payment_notify_order()
 * @return bool
 */
function pg_payment_notify_order_voided($order)
{
    $reference = (string) ($order['refund_reference'] ?? '');

    return ((string) ($order['status'] ?? '') === 'cancelled')
        && ((string) ($order['refund_status'] ?? '') === 'refunded')
        && ($reference !== '')
        && (strpos($reference, 'store_credit:') !== 0);
}

/**
 * The number of the dispute a notify() answer reports, '' for any other
 * message. Pure.
 *
 * @param array $answer pg_payment_answer() of notify()
 * @return string
 */
function pg_payment_notify_dispute($answer)
{
    return (isset($answer['raw']['dispute']) && is_string($answer['raw']['dispute'])) ? $answer['raw']['dispute'] : '';
}

/**
 * What the alert of a message is about, for the once-a-day rule of
 * pg_ops_alert(): the order. A payment beside the order's own is told by its
 * own number, and a dispute by the dispute's, so an alert the order had
 * earlier that day does not hold them back: a dispute has a last day to
 * answer it. Pure.
 *
 * @param array      $outcome pg_payment_notify_outcome()
 * @param array      $answer  pg_payment_answer() of notify()
 * @param array|null $order   pg_payment_notify_order()
 * @return string
 */
function pg_payment_notify_alert_subject($outcome, $answer, $order)
{
    $subject = pg_payment_alert_subject(is_array($order) ? (int) $order['id'] : pg_payment_notify_attempt_order_id($answer));

    if (!empty($outcome['second'])) {
        return $subject . '_' . $answer['transaction_id'];
    }

    $dispute = pg_payment_notify_dispute($answer);

    return ($dispute !== '') ? $subject . '_' . $dispute : $subject;
}

/**
 * The site log line of a message about an order, in the software language:
 * the service's own line, then what the store did with it.
 *
 * @param string $key      driver key
 * @param string $source   the service's line (its answer's first log line)
 * @param int|string $order_id how the line names the order
 *                         (pg_order_log_number(): its order number, the row
 *                         id only for one still incomplete)
 * @param string $result   recorded, not_total, completed, not_completed,
 *                         cancelled, record_gone, recorded_gone, not_matching, saved_not_matching,
 *                         saved_not_completed, known_refund,
 *                         second_payment, second_placed, second_cancelled,
 *                         second_incomplete, second_deleted, not_started,
 *                         let_go_back, let_go_unclear, let_go_kept,
 *                         disputed or unchanged
 * @param array  $detail   completed: number (the order number);
 *                         second_payment, second_cancelled,
 *                         second_incomplete: payment (the one the order keeps);
 *                         not_completed, saved_not_completed,
 *                         let_go_kept, let_go_unclear: reason
 * @return string
 */
function pg_payment_notify_line($key, $source, $order_id, $result, array $detail = array())
{
    $service = pg_payment_log_name($key);

    switch ($result) {
        case 'recorded':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which was awaiting it. The payment was recorded.', 'vars' => array($source, $order_id)));

        case 'not_total':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which is awaiting payment, but not for the order\'s total. The payment was not recorded: check it on {var:3}\'s own screen.', 'vars' => array($source, $order_id, $service)));

        case 'completed':
            // Before the completion has run, the line has no order number yet.
            if (!isset($detail['number'])) {
                return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which was still incomplete. The order was completed from the message.', 'vars' => array($source, $order_id)));
            }

            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which was still incomplete. The order was completed from the message. Order number: {var:3}.', 'vars' => array($source, $order_id, $detail['number'])));

        case 'not_completed':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which was still incomplete. The order was not completed: {var:3}. Check the payment on {var:4}\'s own screen.', 'vars' => array($source, $order_id, isset($detail['reason']) ? $detail['reason'] : '', $service)));

        case 'cancelled':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which was cancelled before its payment was recorded. The order was not changed: refund the payment on {var:3}\'s own screen or restore the order.', 'vars' => array($source, $order_id, $service)));

        case 'record_gone':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, the fee of a submitted form that was deleted. The order was not completed: refund the payment on {var:3}\'s own screen.', 'vars' => array($source, $order_id, $service)));

        case 'recorded_gone':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, the fee of a submitted form that was deleted. The payment was recorded: give it back on the order\'s screen.', 'vars' => array($source, $order_id)));

        case 'second_payment':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which keeps another payment, {var:3}: the customer may have paid twice. The order was not changed: check both payments on {var:4}\'s own screen and refund the one that is not owed.', 'vars' => array($source, $order_id, isset($detail['payment']) ? $detail['payment'] : '', $service)));

        case 'second_placed':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which was placed without this payment. The order was not changed: check the payment on {var:3}\'s own screen and refund it if it is not owed.', 'vars' => array($source, $order_id, $service)));

        case 'second_cancelled':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which is cancelled and keeps another payment, {var:3}. The order was not changed: refund this payment on {var:4}\'s own screen.', 'vars' => array($source, $order_id, isset($detail['payment']) ? $detail['payment'] : '', $service)));

        case 'second_incomplete':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which is still incomplete and now waits for another payment, {var:3}. This one was started earlier and is not for the order as it is now. The order was not completed: refund this payment on {var:4}\'s own screen.', 'vars' => array($source, $order_id, isset($detail['payment']) ? $detail['payment'] : '', $service)));

        case 'not_started':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, but this store has no record of starting that payment. The order was not changed: check the payment on {var:3}\'s own screen.', 'vars' => array($source, $order_id, $service)));

        case 'second_deleted':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which was deleted. No order holds this payment: refund it on {var:3}\'s own screen.', 'vars' => array($source, $order_id, $service)));

        case 'let_go_back':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which had let go of this payment: its cart was opened again after the payment ran out. The order was not changed and the money was given back.', 'vars' => array($source, $order_id)));

        case 'let_go_unclear':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which had let go of this payment: its cart was opened again after the payment ran out. The order was not changed. No clear answer came to the request to give the money back: look on {var:3}\'s own screen whether it went back before you refund it. {var:4}', 'vars' => array($source, $order_id, $service, isset($detail['reason']) ? $detail['reason'] : '')));

        case 'let_go_kept':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which had let go of this payment: its cart was opened again after the payment ran out. The order was not changed. The money could not be given back automatically. MANUAL REFUND REQUIRED: refund it on {var:3}\'s own screen. {var:4}', 'vars' => array($source, $order_id, $service, isset($detail['reason']) ? $detail['reason'] : '')));

        case 'known_refund':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}. The order already records this refund: the store made it itself. The order was not changed.', 'vars' => array($source, $order_id)));

        case 'disputed':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}. Answer it on {var:3}\'s own screen in time, and do not refund this payment meanwhile. The order was not changed.', 'vars' => array($source, $order_id, $service)));

        case 'saved_not_matching':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which is still incomplete, but the card was not saved for the order as it is now. Nothing was charged and the order was not completed.', 'vars' => array($source, $order_id)));

        case 'saved_not_completed':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which was still incomplete. Nothing was charged and the order was not completed: {var:3}.', 'vars' => array($source, $order_id, isset($detail['reason']) ? $detail['reason'] : '')));

        case 'not_matching':
            return pg_log_lang(array('string' => '{var:1} for order #{var:2}, which is still incomplete, but not for its own payment, its total or the store\'s currency. The order was not completed: check the payment on {var:3}\'s own screen.', 'vars' => array($source, $order_id, $service)));
    }

    return pg_log_lang(array('string' => '{var:1} for order #{var:2}. The order was not changed.', 'vars' => array($source, $order_id)));
}

/**
 * Sends the answer and ends the request.
 *
 * @param int   $http
 * @param array $data
 * @return void
 */
function pg_payment_callback_answer($http, $data)
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code((int) $http);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    echo json_encode($data);

    exit;
}

/**
 * The plain body a service needs back instead of the JSON answer (PayTR
 * stops resending only on "OK"): the driver's reply, for a message the
 * store took (status 200). A refused or failed message gets the JSON answer,
 * so the service sends it again. Pure.
 *
 * @param array $answer  pg_payment_answer() of notify()
 * @param array $outcome pg_payment_notify_outcome()
 * @return string '' for the JSON answer
 */
function pg_payment_callback_reply($answer, $outcome)
{
    $reply = isset($answer['reply']) ? (string) $answer['reply'] : '';

    return (((int) $outcome['http'] === 200) && (preg_match('/^[A-Za-z0-9 _.-]{1,64}$/', $reply) === 1)) ? $reply : '';
}

/**
 * Sends a driver's plain reply and ends the request.
 *
 * @param string $reply
 * @return void
 */
function pg_payment_callback_answer_text($reply)
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');

    echo $reply;

    exit;
}

/**
 * Answers a paid renewal a service reports (pg_subscription_renewal_confirmed())
 * and ends the request. Busy (a cron run holds the row) is answered 503, so
 * the service sends it again.
 *
 * @param string $key
 * @param array  $answer notify()'s answer with raw.subscription_id
 * @return void
 */
function pg_payment_callback_renewal($key, $answer)
{
    $result = pg_subscription_renewal_confirmed($key, (int) $answer['raw']['subscription_id'], $answer, time());
    $source = $answer['log'] ? $answer['log'][0] : pg_log_lang(array('string' => 'A subscription renewal was reported'));
    // An alert is raised once a day for its subject: each payment has its own.
    $subject = 'renewal_' . (int) $answer['raw']['subscription_id'] . '_' . $answer['transaction_id'];

    if ($result === 'paid') {
        log_activity(pg_log_lang(array('string' => '{var:1}. The renewal order was written.', 'vars' => array($source))), 'SYSTEM');
    } elseif ($result === 'refused') {
        $line = pg_log_lang(array('string' => '{var:1}. The amount or the subscription\'s first order does not match: nothing was written. Check the payment on {var:2}\'s own screen.', 'vars' => array($source, pg_payment_log_name($key))));
        log_activity($line, 'SYSTEM');
        pg_ops_alert('payment_notice', $line, $subject);
    } elseif ($result === 'unrecorded') {
        $line = pg_log_lang(array('string' => '{var:1}. The subscription no longer waits for this payment and no renewal order holds it: nothing was written. Check the payment on {var:2}\'s own screen and refund it if it is not owed.', 'vars' => array($source, pg_payment_log_name($key))));
        log_activity($line, 'SYSTEM');
        pg_ops_alert('payment_notice', $line, $subject);
    }

    pg_payment_callback_answer(($result === 'busy') ? 503 : 200, array('status' => $result));
}

/**
 * Answers a failed renewal a service reports (pg_subscription_renewal_held_failed())
 * and ends the request. Busy is answered 503, so the service sends it again.
 *
 * @param string $key
 * @param array  $answer notify()'s answer with raw.renewal_failed
 * @return void
 */
function pg_payment_callback_renewal_failed($key, $answer)
{
    $result = pg_subscription_renewal_held_failed($key, (int) $answer['raw']['subscription_id'], $answer, time());

    if ($result === 'failed') {
        $source = $answer['log'] ? $answer['log'][0] : pg_log_lang(array('string' => 'A subscription renewal was reported'));
        log_activity(pg_log_lang(array('string' => '{var:1}. The held renewal went on the retry ladder.', 'vars' => array($source))), 'SYSTEM');
    }

    pg_payment_callback_answer(($result === 'busy') ? 503 : 200, array('status' => $result));
}

/**
 * A paid message's answer with what the service says of the payment when it
 * is asked (paid_details()): the card and the fee, never the amount, the
 * order or the payment's number, which stay those of the verified message.
 * A method the message names itself keeps its name, and the order then keeps
 * no card. The lines for the log follow the message's own. Pure.
 *
 * @param array $answer  pg_payment_answer() of notify()
 * @param array $details pg_payment_answer() of paid_details()
 * @return array the answer
 */
function pg_payment_notify_add_details($answer, $details)
{
    if ($details['success']) {
        $keys = array('fee', 'fee_currency', 'fee_rate');

        if ($answer['card_brand'] === '') {
            $keys = array_merge($keys, array('card_brand', 'card_last4', 'card_exp_month', 'card_exp_year'));
        }

        foreach ($keys as $key) {
            $answer[$key] = $details[$key];
        }
    }

    $answer['log'] = array_merge($answer['log'], $details['log']);

    return $answer;
}

/**
 * Answers one message: payment_callback.php?driver=<key>.
 *
 * @return void
 */
function pg_payment_callback_receive()
{
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : '';
    $key = (isset($_GET['driver']) && is_string($_GET['driver'])) ? $_GET['driver'] : '';

    if ($method !== 'POST') {
        pg_payment_callback_answer(405, array('status' => 'method_not_allowed'));
    }

    if (!pg_payment_key_valid($key) || !pg_payment_can($key, 'notify')) {
        pg_payment_callback_answer(404, array('status' => 'unknown_driver'));
    }

    $length = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;

    // One byte more than the limit is read, so a body sent without a length
    // is caught at the limit rather than cut there.
    $body = ($length > pg_payment_callback_max_body()) ? false : @file_get_contents('php://input', false, null, 0, pg_payment_callback_max_body() + 1);

    if (($body === false) || (strlen($body) > pg_payment_callback_max_body())) {
        pg_payment_callback_answer(413, array('status' => 'too_large'));
    }

    $answer = pg_payment_call($key, 'notify', array(pg_payment_request_headers($_SERVER), (string) $body));

    // A card entered for a subscription another service charged until now: the
    // store asks for the page's outcome itself.
    if ($answer['success'] && !empty($answer['raw']['new_card'])) {
        $moved = pg_subscription_card_move_settle((int) $answer['raw']['new_card']);
        pg_payment_callback_answer(($moved === 'waiting') ? 503 : 200, array('status' => $moved));
    }

    // A subscription's renewal names no order: the renewal writer takes it.
    if ($answer['success'] && isset($answer['raw']['subscription_id'])) {
        pg_payment_callback_renewal($key, $answer);
    }

    if (!$answer['success'] && !empty($answer['raw']['renewal_failed']) && isset($answer['raw']['subscription_id'])) {
        pg_payment_callback_renewal_failed($key, $answer);
    }

    if ($answer['success'] && ($answer['status'] === 'failed')) {
        pg_payment_callback_refund_failed($key, $answer);
    }

    $order = $answer['success'] ? pg_payment_notify_order($answer) : null;

    // The order screen holds the order's refund lock from before its call to
    // the service until refunded_amount is written; the service's refund
    // message can arrive inside that window. Waiting for the lock, then
    // reading the order again, lets a refund the store is recording count.
    if (is_array($order) && ($answer['status'] === 'refunded')) {
        $refund_lock = pg_payment_refund_lock_name((int) $order['id']);

        if ((int) db_value("SELECT GET_LOCK('" . e($refund_lock) . "', " . pg_payment_notify_refund_wait() . ")") === 1) {
            db_value("SELECT RELEASE_LOCK('" . e($refund_lock) . "')");
        }

        // A refund that had got no clear answer: the service is asked whether
        // this message is about it, and the order then records it.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
        $attempt = pg_refund_attempt_open((int) $order['id']);

        if (($attempt !== null) && pg_refund_attempt_is_unclear($attempt, time()) && pg_refund_attempt_can_ask($attempt)) {
            pg_refund_attempt_ask($attempt, 0, 'SYSTEM');
        }

        $order = pg_payment_notify_order($answer);
    }

    $let_go = pg_payment_let_go_find($answer, $order);

    if ($let_go === null) {
        $order = pg_payment_notify_wait_placed($answer, $order, function () use ($answer) {
            return pg_payment_notify_order($answer);
        }, function () {
            sleep(1);
        });
    }

    // Nobody opens the cart between the look at the payment it holds and the
    // completion, and two deliveries of a message do not give back twice. The
    // service sends the message again when the order stays busy.
    $locked_id = is_array($order) ? (int) $order['id'] : (int) ($let_go['order_id'] ?? 0);

    if (($locked_id > 0) && in_array($answer['status'], array('paid', 'authorized', 'saved'), true)) {
        if (!pg_payment_order_lock($locked_id, pg_payment_notify_refund_wait())) {
            pg_payment_callback_answer(503, array('status' => 'busy'));
        }

        $order = pg_payment_notify_order($answer);
        $let_go = pg_payment_let_go_find($answer, $order);
    }

    if (is_array($order) ? !pg_payment_notify_own_payment($answer, (string) $order['transaction_id']) : $answer['success']) {
        $answer['raw']['attempt_started'] = pg_payment_notify_attempt_started($answer);
    }

    // A payment asked before the shop moved to another base currency: the
    // order is in the currency the message names, and keeps it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    $order = pg_base_move_message_order($answer, $order);

    // The currency the order's amounts are in: its charged one, else the base.
    $outcome = pg_payment_notify_outcome($key, $answer, $order, pg_order_amount_currency(is_array($order) ? $order : array(), defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : ''));

    // A payment the order let go of never counts for it.
    if ($let_go !== null) {
        $outcome = pg_payment_let_go_notified($key, $answer, $let_go, $order);
    }

    // The completion runs before the log line, which names its result: the
    // order's number, another request completing it first (nothing), or a
    // refusal, which alerts like any payment that does not match its order.
    if ($outcome['complete']) {
        // A saved card paid nothing: it completes only an order whose total
        // is still 0 when the completion reads it.
        if ($answer['status'] === 'saved') {
            $answer['amount'] = 0;
        } elseif (pg_payment_can($key, 'paid_details')) {
            // Asked here, with the order locked and found to be completed by
            // this message: no other message costs a call, and a repeated one
            // finds the order complete.
            $answer = pg_payment_notify_add_details($answer, pg_payment_call($key, 'paid_details', array($order, $answer['amount'], $answer['transaction_id'])));
        }

        $completion = pg_order_complete_from_payment((int) $order['id'], (string) $answer['status'], array('amount' => $answer['amount'], 'installments' => $answer['installments'], 'card_brand' => $answer['card_brand'], 'card_last4' => $answer['card_last4'], 'card_exp_month' => $answer['card_exp_month'], 'card_exp_year' => $answer['card_exp_year'], 'transaction_id' => $answer['transaction_id'], 'saved' => ($answer['status'] === 'saved')), $key);

        if ($completion['status'] === 'completed') {
            // The visitor may never come back from the payment page: the
            // subscriptions of the order's paid recurring lines are made from
            // the card the message carries.
            pg_subscription_checkout_record((int) $order['id'], $key, $answer);

            // The fee the service kept, as on the visitor's return.
            if ($answer['fee'] !== null) {
                pg_payment_fee_record((int) $order['id'], $answer);
            }

            $outcome['status'] = 'completed';
            // The driver's further lines (a card whose digits could not be
            // read) go with it.
            $outcome['log'] = array_merge(
                array(pg_payment_notify_line($key, $outcome['source'], (int) $order['id'], 'completed', array('number' => $completion['order_number']))),
                array_slice($answer['log'], 1));
        } elseif ($completion['status'] === 'nothing') {
            $outcome['status'] = 'nothing';
            $outcome['log'] = array();

            // Another request completed the order between the two reads: with
            // this payment (the visitor's own return), or with another one,
            // and then this one is a second payment.
            $order_now = pg_payment_notify_order($answer);

            if (is_array($order_now) && !pg_payment_notify_own_payment($answer, (string) $order_now['transaction_id'])) {
                $answer['raw']['attempt_started'] = pg_payment_notify_attempt_started($answer);
                $outcome_now = pg_payment_notify_outcome($key, $answer, $order_now, pg_order_amount_currency($order_now, defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : ''));
                $outcome = $outcome_now['second'] ? $outcome_now : $outcome;
            }
        } else {
            $outcome['status'] = 'alerted';
            $outcome['log'] = array(pg_payment_notify_line($key, $outcome['source'], (int) $order['id'], ($answer['status'] === 'saved') ? 'saved_not_completed' : 'not_completed', array('reason' => $completion['reason'])));
            $outcome['alert'] = $outcome['log'][0];
        }
    }

    $back = null;

    // A refund made on the service's own screen is not on the order, but the
    // money left the till all the same. The message counts everything
    // refunded on the payment so far.
    if (($answer['status'] === 'refunded') && ($let_go === null) && is_array($order) && in_array($outcome['status'], array('alerted', 'nothing'), true)) {
        $back = pg_order_auto_receipt_back((int) $order['id'], (int) $answer['amount']);
    }

    // A refund the store did not make has happened already: when part of its
    // money pays another invoice, the line and the alert say which. After the
    // till: a payment it wrote needs no recording by hand.
    if (($outcome['alert'] !== '') && ($answer['status'] === 'refunded') && is_array($order)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
        $outcome = pg_payment_notify_open_attempt($outcome, pg_refund_attempt_open((int) $order['id']));
        $outcome = pg_payment_notify_elsewhere($outcome, $answer, $order, $back);
    }

    foreach ($outcome['log'] as $line) {
        log_activity($line, 'SYSTEM');
    }

    // Made on the service's own screen, it is not on the order; the staff of a
    // booking whose whole deposit went back that way are told.
    if (($outcome['alert'] !== '') && ($answer['status'] === 'refunded') && is_array($order)) {
        pg_booking_deposit_order_refunded((int) $order['id'], (int) $answer['amount']);
    }

    if ($outcome['mark_paid']) {
        pg_order_mark_paid((int) $order['id'], 0);
    }

    if ($outcome['alert'] !== '') {
        pg_ops_alert('payment_notice', $outcome['alert'], pg_payment_notify_alert_subject($outcome, $answer, $order));
    }

    $reply = pg_payment_callback_reply($answer, $outcome);

    if ($reply !== '') {
        pg_payment_callback_answer_text($reply);
    }

    pg_payment_callback_answer($outcome['http'], array('status' => $outcome['status']));
}
