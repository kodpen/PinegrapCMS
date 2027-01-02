<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A refund through a payment service as an attempt (order_refund_attempts):
 * written before the service is asked, so a lost answer or a process that
 * ends in between leaves a trace; while one waits for a clear answer no other
 * refund of its order is sent. An attempt nobody knows the end of is settled
 * by asking the service again or by a person who looked there.
 *
 * What a paid attempt books is written where that refund is booked:
 * pg_order_refund_book() (View Order and the Site API), pg_return_refund_book()
 * (a return) and, here, a cancellation's and one sent again.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_refund_result.php');

/** Seconds an attempt without an answer reads as being sent; then it is unclear. */
if (!defined('PG_REFUND_ATTEMPT_ANSWER_WAIT')) {
    define('PG_REFUND_ATTEMPT_ANSWER_WAIT', 300);
}

/** Seconds before "the service has no such refund" is believed: a report may list one late. */
if (!defined('PG_REFUND_ATTEMPT_NONE_AFTER')) {
    define('PG_REFUND_ATTEMPT_NONE_AFTER', 3600);
}

/** Seconds between two rounds of the scheduled run, and how old an attempt it still asks about. */
if (!defined('PG_REFUND_ATTEMPT_ROUND')) {
    define('PG_REFUND_ATTEMPT_ROUND', 900);
    define('PG_REFUND_ATTEMPT_ASKED_FOR', 30 * 86400);
}

/**
 * Whether the table is there: an updated site gets it with the upgrade.
 *
 * @return bool
 */
function pg_refund_attempts_ready()
{
    return pg_schema_has('order_refund_attempts', 'attempt_key');
}

/**
 * What the attempt was for, as the details column keeps it until the attempt
 * is settled. The one writer of that column's text. Pure.
 *
 * @param array $details lines (refund line id => quantity), source ('order' or
 *                       'invoice': whose line ids they are), invoice (its id),
 *                       units (order item id => units), cards (gift card id =>
 *                       the date it had), tell (bool), message,
 *                       cancel_booking and put_stock_back (bool or null),
 *                       never_left (order line ids of a return:
 *                       pg_return_never_left_lines()), freed
 *                       (pg_return_refund_stood() of a return that was
 *                       refunded before, empty for any other), asked (what
 *                       was asked for where the service gave back less),
 *                       ceiling (true: the amount was held to what is left
 *                       beside money paid back by hand, pg_order_refund_left(),
 *                       null where a return's refund did not ask it). These
 *                       two alone are kept once the attempt is settled
 * @return string|null JSON; null when there is nothing to keep
 */
function pg_refund_attempt_details_text(array $details)
{
    $details = array_filter($details, function ($value) {
        return ($value !== null) && ($value !== '') && ($value !== array()) && ($value !== 0);
    });

    return $details ? (string) json_encode($details, JSON_UNESCAPED_UNICODE) : null;
}

/**
 * The one reader of the details column. Pure.
 *
 * @param array $attempt the row
 * @return array every key pg_refund_attempt_details_text() names
 */
function pg_refund_attempt_details(array $attempt)
{
    $read = json_decode((string) ($attempt['details'] ?? ''), true);
    $read = is_array($read) ? $read : array();
    $list = function ($name) use ($read) {
        return (isset($read[$name]) && is_array($read[$name])) ? $read[$name] : array();
    };

    return array(
        'lines'          => $list('lines'),
        'source'         => (($read['source'] ?? '') === 'invoice') ? 'invoice' : 'order',
        'invoice'        => (int) ($read['invoice'] ?? 0),
        'units'          => array_map('intval', $list('units')),
        'cards'          => array_map('strval', $list('cards')),
        'tell'           => !empty($read['tell']),
        'message'        => is_string($read['message'] ?? null) ? $read['message'] : '',
        'cancel_booking' => isset($read['cancel_booking']) ? (bool) $read['cancel_booking'] : null,
        'put_stock_back' => isset($read['put_stock_back']) ? (bool) $read['put_stock_back'] : null,
        'never_left'     => array_map('intval', $list('never_left')),
        'freed'          => $list('freed'),
        'asked'          => (int) ($read['asked'] ?? 0),
        'ceiling'        => !empty($read['ceiling']) ? true : null,
    );
}

/**
 * Takes the sentence to the buyer out of attempts that wait for an answer;
 * the lines stay, so they can still be booked.
 *
 * @param string $where a condition on order_refund_attempts, escaped
 * @return void
 */
function pg_refund_attempts_forget_message($where)
{
    $rows = db_items("SELECT id, details FROM order_refund_attempts WHERE (" . $where . ") AND (details IS NOT NULL)");

    foreach (is_array($rows) ? $rows : array() as $row) {
        $text = pg_refund_attempt_details_text(array('message' => '') + pg_refund_attempt_details($row));
        db("UPDATE order_refund_attempts SET details = " . (($text === null) ? 'NULL' : "'" . e($text) . "'") . " WHERE id = '" . (int) $row['id'] . "'");
    }
}

/**
 * @param int $attempt_id
 * @return array|null the row
 */
function pg_refund_attempt_load($attempt_id)
{
    $attempt = pg_refund_attempts_ready() ? db_item("SELECT * FROM order_refund_attempts WHERE id = '" . (int) $attempt_id . "'") : null;

    return (is_array($attempt) && $attempt) ? $attempt : null;
}

/**
 * The attempt that holds back every other refund of an order.
 *
 * @param int $order_id
 * @return array|null the oldest one asked or unclear
 */
function pg_refund_attempt_open($order_id)
{
    if (((int) $order_id <= 0) || !pg_refund_attempts_ready()) {
        return null;
    }

    $attempt = db_item("SELECT * FROM order_refund_attempts
        WHERE (order_id = '" . (int) $order_id . "') AND (status IN ('asked', 'unclear'))
        ORDER BY id LIMIT 1");

    return (is_array($attempt) && $attempt) ? $attempt : null;
}

/**
 * Whether an open attempt can be settled: the service gave no clear answer,
 * or none in time. Pure.
 *
 * @param array $attempt
 * @param int   $now
 * @return bool false for one still being sent, and for one that is settled
 */
function pg_refund_attempt_is_unclear(array $attempt, $now)
{
    return ((string) $attempt['status'] === 'unclear')
        || (((string) $attempt['status'] === 'asked') && ((int) $attempt['created_at'] <= (int) $now - PG_REFUND_ATTEMPT_ANSWER_WAIT));
}

/**
 * Writes an attempt down, before the service is asked. The caller holds the
 * order's payment refund lock, has looked for an open attempt under it, and
 * has no transaction open, so the row is committed when this returns.
 *
 * @param array  $order
 * @param string $driver
 * @param int    $amount  minor units of the order's currency
 * @param string $source  order, api, return, cancel or again
 * @param int    $user_id who refunds, 0 for nobody
 * @param array  $details pg_refund_attempt_details_text()
 * @param array  $ties    return_id; order_refund_id, for one sent again
 * @return array|null the row; null when it could not be written, and then
 *                    nothing may be sent
 */
function pg_refund_attempt_start(array $order, $driver, $amount, $source, $user_id = 0, array $details = array(), array $ties = array())
{
    $key = bin2hex(random_bytes(20));
    $text = pg_refund_attempt_details_text($details);

    db("INSERT INTO order_refund_attempts (order_id, return_id, order_refund_id, user_id, created_at, amount, payment_service, status, source, attempt_key, details)
        VALUES (
            '" . (int) $order['id'] . "',
            '" . (int) ($ties['return_id'] ?? 0) . "',
            '" . (int) ($ties['order_refund_id'] ?? 0) . "',
            '" . (int) $user_id . "',
            '" . time() . "',
            '" . (int) $amount . "',
            '" . e($driver) . "',
            'asked',
            '" . e($source) . "',
            '" . e($key) . "',
            " . (($text === null) ? 'NULL' : "'" . e($text) . "'") . ")");

    $attempt = db_item("SELECT * FROM order_refund_attempts WHERE attempt_key = '" . e($key) . "'");

    return (is_array($attempt) && $attempt) ? $attempt : null;
}

/**
 * The orders row a driver is given, with the refund's own name on it.
 *
 * @param array      $order
 * @param array|null $attempt null where the table is not there yet
 * @return array
 */
function pg_refund_attempt_order(array $order, $attempt)
{
    return is_array($attempt) ? array('refund_key' => (string) $attempt['attempt_key']) + $order : $order;
}

// The service's words for the message column: PHP's own text (an exception's)
// is for the log alone.
function pg_refund_attempt_words(array $answer)
{
    $words = isset($answer['raw']['exception']) ? '' : trim((string) ($answer['raw']['message'] ?? ''));

    return mb_substr(($words !== '') ? $words : (string) ($answer['error'] ?? ''), 0, 255);
}

/**
 * Settles an open attempt: the only write that ends one. What it was for goes
 * with it, but for the sum asked for where less went back.
 *
 * @param array $attempt
 * @param string $status done, refused or checked
 * @param array $set     order_refund_id, reference, message, checked_user_id;
 *                       one left out stays
 * @return bool false when it was settled already
 */
function pg_refund_attempt_close(array $attempt, $status, array $set = array())
{
    $text = pg_refund_attempt_details_text(array_intersect_key(pg_refund_attempt_details($attempt), array('asked' => 0, 'ceiling' => 0)));
    $fields = array("status = '" . e($status) . "'", "settled_at = '" . time() . "'", 'details = ' . (($text === null) ? 'NULL' : "'" . e($text) . "'"));

    foreach (array('order_refund_id', 'checked_user_id') as $name) {
        if (isset($set[$name])) {
            $fields[] = $name . " = '" . (int) $set[$name] . "'";
        }
    }

    foreach (array('reference' => 190, 'message' => 255) as $name => $length) {
        if (isset($set[$name])) {
            $fields[] = $name . " = '" . e(mb_substr((string) $set[$name], 0, $length)) . "'";
        }
    }

    db("UPDATE order_refund_attempts SET " . implode(', ', $fields) . "
        WHERE (id = '" . (int) $attempt['id'] . "') AND (status IN ('asked', 'unclear'))");

    return mysqli_affected_rows(db::$con) === 1;
}

/**
 * What a refund gave back: the sum the service names in its answer where that
 * is less than was asked, and what was asked everywhere else. Pure.
 *
 * @param int      $asked minor units
 * @param int|null $said  the answer's amount, null for a service that names none
 * @param int      $step  the smallest unit of the order's currency in
 *                        hundredths: less than one is no difference
 * @return int minor units
 */
function pg_order_refund_given($asked, $said, $step = 1)
{
    return (((int) $said > 0) && ((int) $asked - (int) $said >= max(1, (int) $step))) ? (int) $said : (int) $asked;
}

/**
 * Keeps on an open attempt the sum the service gave back, for what books it
 * and for a refund that comes back later, and beside it the sum asked for.
 *
 * @param array $attempt
 * @param int   $cents   pg_order_refund_given()
 * @return array the row
 */
function pg_refund_attempt_given(array $attempt, $cents)
{
    if ((int) $attempt['amount'] !== (int) $cents) {
        $attempt['details'] = pg_refund_attempt_details_text(array('asked' => (int) $attempt['amount']) + pg_refund_attempt_details($attempt));
        db("UPDATE order_refund_attempts SET amount = '" . (int) $cents . "', details = '" . e($attempt['details']) . "' WHERE id = '" . (int) $attempt['id'] . "'");
        $attempt['amount'] = (int) $cents;
    }

    return $attempt;
}

/**
 * What is said of a refund that gave back less than was asked for. Plain text.
 *
 * @param array $done pg_order_refund_send(), ok: order, cents, asked
 * @return string '' when all of it went back
 */
function pg_order_refund_short_text(array $done)
{
    $asked = (int) ($done['asked'] ?? 0);

    return ($asked <= (int) $done['cents']) ? '' : lang(array(
        'string' => 'The payment service gave back {var:1} of the {var:2} asked for. The rest is still on the order and can be refunded again.',
        'vars'   => array(pg_order_money($done['order'], (int) $done['cents']), pg_order_money($done['order'], $asked))));
}

/**
 * Notes that the service gave no clear answer; the attempt stays open.
 *
 * @param array  $attempt
 * @param array  $answer   pg_payment_call()
 * @param array  $order
 * @param string $log_user
 * @return void
 */
function pg_refund_attempt_unclear(array $attempt, array $answer, array $order, $log_user = '')
{
    db("UPDATE order_refund_attempts SET status = 'unclear', message = '" . e(pg_refund_attempt_words($answer)) . "'
        WHERE (id = '" . (int) $attempt['id'] . "') AND (status = 'asked')");

    log_activity(pg_log_lang(array(
        'string' => 'The refund of {var:2} of order #{var:1} got no clear answer from {var:3}: the money may have been sent. No other refund of this order is sent before attempt {var:4} is settled on the order\'s screen.',
        'vars'   => array(pg_order_log_number($order), pg_staff_lang(function () use ($order, $attempt) {
            return pg_order_money($order, (int) $attempt['amount']);
        }), pg_payment_log_name((string) $attempt['payment_service']), (int) $attempt['id']))), $log_user);
}

/**
 * Why no other refund of the order is sent now. Plain text; names the attempt.
 *
 * @param array    $order
 * @param array    $attempt
 * @param int|null $now
 * @return string
 */
function pg_refund_attempt_held_text(array $order, array $attempt, $now = null)
{
    $vars = array((int) $attempt['id'], pg_order_money($order, (int) $attempt['amount']), pg_payment_provider_label((string) $attempt['payment_service']));

    return pg_refund_attempt_is_unclear($attempt, ($now === null) ? time() : $now)
        ? lang(array('string' => 'Refund attempt {var:1} of this order, {var:2} through {var:3}, got no clear answer: the money may have been sent. Nothing was refunded now. Settle that attempt on the order\'s screen first.', 'vars' => $vars))
        : lang(array('string' => 'Refund attempt {var:1} of this order, {var:2} through {var:3}, is being sent. Nothing was refunded now. Wait for its answer.', 'vars' => $vars));
}

/** The refusal of a refund that could not be written down. Plain text. */
function pg_refund_attempt_unwritten_text()
{
    return lang('The refund could not be written down, so nothing was sent. Try again in a moment.');
}

/**
 * Removes the attempts of an order that is being deleted.
 *
 * @param int $order_id
 * @return void
 */
function pg_refund_attempts_delete_for_order($order_id)
{
    if (((int) $order_id > 0) && pg_refund_attempts_ready()) {
        db("DELETE FROM order_refund_attempts WHERE order_id = '" . (int) $order_id . "'");
    }
}

/* ---------------------------------------------------------------------------
   Settling
   --------------------------------------------------------------------------- */

/**
 * Settles an unclear attempt as paid or not paid. Paid does what the refund
 * would have done after a clear answer; not paid leaves the order as if the
 * service had refused it. Once: the attempt is read again under the locks its
 * refund was sent under.
 *
 * @param int   $attempt_id
 * @param bool  $paid
 * @param array $how        by ('service' or 'person'), user_id, reference (the
 *                          service's), message, log_user
 * @return array ok, code ('' or gone, settled, busy, sending, gift_card_busy,
 *               not_written), error (plain text), kind (order, return, cancel,
 *               again), done (the booked plan of pg_order_refund_book()),
 *               followed (pg_order_refund_follow())
 */
function pg_refund_attempt_settle($attempt_id, $paid, array $how)
{
    $how += array('by' => 'person', 'user_id' => 0, 'reference' => '', 'message' => '', 'log_user' => '');
    $answer = function ($code, $error = '', array $more = array()) {
        return $more + array('ok' => ($code === ''), 'code' => $code, 'error' => (string) $error, 'kind' => '', 'done' => null, 'followed' => null);
    };
    $attempt = pg_refund_attempt_load($attempt_id);

    if ($attempt === null) {
        return $answer('gone', lang('This refund attempt could not be found.'));
    }

    $order_id = (int) $attempt['order_id'];
    $locks = ((int) $attempt['return_id'] > 0) ? pg_return_refund_lock_names($order_id) : array(pg_payment_refund_lock_name($order_id));

    if (!pg_payment_refund_locks_take($locks, 5)) {
        return $answer('busy', lang('A refund is being sent for this order. Try again in a moment.'));
    }

    $audit_before = pg_audit_fetch('orders', $order_id);

    try {
        $attempt = pg_refund_attempt_load($attempt_id);
        $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");

        if (($attempt === null) || !is_array($order) || !$order) {
            return $answer('gone', lang('This refund attempt could not be found.'));
        }

        if (!in_array((string) $attempt['status'], array('asked', 'unclear'), true)) {
            return $answer('settled', lang('This refund attempt was settled meanwhile. Look at what the order shows.'));
        }

        if (!pg_refund_attempt_is_unclear($attempt, time())) {
            return $answer('sending', pg_refund_attempt_held_text($order, $attempt));
        }

        // The one tied to a booked refund already is that refund sent again.
        $kind = ((int) $attempt['order_refund_id'] > 0) ? 'again'
            : (((int) $attempt['return_id'] > 0) ? 'return' : (((string) $attempt['source'] === 'cancel') ? 'cancel' : 'order'));

        pg_refund_attempt_cards_back($attempt);

        if (!$paid) {
            $settled = pg_refund_attempt_not_paid($attempt, $order, $kind, $how);

            return $settled ? $answer('', '', array('kind' => $kind)) : $answer('settled', lang('This refund attempt was settled meanwhile. Look at what the order shows.'));
        }

        if ($kind === 'return') {
            // Lets go of the locks itself, before it mails.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');
            $booked = pg_return_refund_attempt_paid($attempt, $how, function () use (&$locks) {
                pg_payment_refund_locks_release($locks);
                $locks = array();
            });

            return $booked['ok'] ? $answer('', '', array('kind' => $kind, 'done' => $booked)) : $answer((string) $booked['code'], $booked['error']);
        }

        if ($kind === 'order') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');
            $done = pg_order_refund_attempt_paid($attempt, $order, $how);

            if (!$done['ok']) {
                return $answer((string) $done['code'], $done['error']);
            }
        } else {
            $done = array('ok' => true);

            if (!(($kind === 'again') ? pg_refund_attempt_book_again($attempt, $order, $how) : pg_refund_attempt_book_cancel($attempt, $how))) {
                return $answer('not_written', lang('The refund could not be recorded. Try again.'));
            }

            pg_refund_attempt_log_settled($attempt, $order, true, $how);
        }
    } finally {
        pg_payment_refund_locks_release($locks);
    }

    if ($kind !== 'order') {
        pg_order_auto_receipt_back($order_id);

        if ($kind === 'again') {
            pg_refund_attempt_cancel_whole($attempt);
        }

        pg_audit_record('refund', 'orders', $order_id, $audit_before);

        return $answer('', '', array('kind' => $kind));
    }

    $details = pg_refund_attempt_details($attempt);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');
    return $answer('', '', array('kind' => $kind, 'done' => $done, 'followed' => pg_order_refund_follow($done,
        array('send' => $details['tell'], 'message' => $details['message']), (int) $attempt['user_id'], $audit_before, (string) $how['log_user'], $details['cancel_booking'])));
}

// The status a settled attempt gets: a person's word is told apart from the
// service's.
function pg_refund_attempt_settled_status($paid, array $how)
{
    return ($how['by'] === 'person') ? 'checked' : ($paid ? 'done' : 'refused');
}

// What pg_refund_attempt_close() keeps of who settled it and what was said.
function pg_refund_attempt_settled_fields(array $how)
{
    $set = array('checked_user_id' => ($how['by'] === 'person') ? (int) $how['user_id'] : 0);

    foreach (array('reference', 'message') as $name) {
        if ((string) $how[$name] !== '') {
            $set[$name] = (string) $how[$name];
        }
    }

    return $set;
}

// The gift cards a request stopped and did not live to give their dates back:
// it expired them before it asked the service. A card somebody changed since
// is left as it is.
function pg_refund_attempt_cards_back(array $attempt)
{
    if ((string) $attempt['status'] !== 'asked') {
        return;
    }

    $last_day = date('Y-m-d', strtotime('-1 day', (int) $attempt['created_at']));

    $cards = pg_refund_attempt_details($attempt)['cards'];

    foreach ($cards as $card_id => $date) {
        db("UPDATE gift_cards SET expiration_date = '" . e($date) . "' WHERE (id = '" . (int) $card_id . "') AND (expiration_date = '" . $last_day . "')");
    }

    if ($cards) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_rights.php');
        pg_order_refund_cards_cancelled((int) $attempt['order_id']);
    }
}

// The attempt ends and nothing is booked; a return goes back to where it was.
function pg_refund_attempt_not_paid(array $attempt, array $order, $kind, array $how)
{
    // A cancellation at this moment reads the attempt and the return together.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_waiting.php');
    $unlock = ($kind === 'return') ? pg_order_rights_lock((int) $attempt['order_id']) : function () {};

    if (!pg_refund_attempt_close($attempt, pg_refund_attempt_settled_status(false, $how), pg_refund_attempt_settled_fields($how))) {
        $unlock();

        return false;
    }

    if ($kind === 'return') {
        $details = pg_refund_attempt_details($attempt);
        $freed = $details['freed'];
        pg_return_refund_undone((int) $attempt['return_id'], $freed, $details['never_left']);
        $unlock();

        if (!$freed && ((string) $order['status'] === 'cancelled')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points_undone.php');
            pg_credit_points_return_undone($order, (int) $attempt['return_id']);
        }
    }

    pg_refund_attempt_log_settled($attempt, $order, false, $how);

    return true;
}

/**
 * The Site Log line of a settled attempt.
 *
 * @param array $attempt
 * @param array $order
 * @param bool  $paid
 * @param array $how
 * @return void
 */
function pg_refund_attempt_log_settled(array $attempt, array $order, $paid, array $how)
{
    $person = ($how['by'] === 'person');
    $texts = array(
        'Refund attempt {var:1} of order #{var:2} ({var:3}): {var:4} says that the money did not go out.',
        'Refund attempt {var:1} of order #{var:2} ({var:3}): {var:4} says that the money went out.',
        'Refund attempt {var:1} of order #{var:2} ({var:3}): a person looked on {var:4}\'s own screen, and the money did not go out.',
        'Refund attempt {var:1} of order #{var:2} ({var:3}): a person looked on {var:4}\'s own screen, and the money went out.',
    );

    log_activity(pg_log_lang(array(
        'string' => $texts[($person ? 2 : 0) + ($paid ? 1 : 0)],
        'vars'   => array((int) $attempt['id'], pg_order_log_number($order), pg_staff_lang(function () use ($order, $attempt) {
            return pg_order_money($order, (int) $attempt['amount']);
        }), pg_payment_log_name((string) $attempt['payment_service'])))), (string) $how['log_user']);
}

// A cancellation's void went through: the order says so as after a clear
// answer. The void writes no refunded amount, unless cards paid a part
// (pg_order_void_beside_cards()).
function pg_refund_attempt_book_cancel(array $attempt, array $how)
{
    if (!pg_refund_attempt_close($attempt, pg_refund_attempt_settled_status(true, $how), pg_refund_attempt_settled_fields($how))) {
        return false;
    }

    $reference = ((string) $how['reference'] !== '') ? (string) $how['reference'] : (string) db_value("SELECT transaction_id FROM orders WHERE id = '" . (int) $attempt['order_id'] . "'");
    pg_refund_attempt_order_refunded((int) $attempt['order_id'], $reference);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_settled.php');
    pg_order_void_beside_cards((int) $attempt['order_id'], (int) $attempt['amount'], $reference, $attempt);

    return true;
}

// Marks a cancelled order that waits for its refund as refunded.
function pg_refund_attempt_order_refunded($order_id, $reference)
{
    db("UPDATE orders SET refund_status = 'refunded', refunded_at = '" . time() . "', refund_reference = '" . e(mb_substr((string) $reference, 0, 255)) . "', " . pg_order_touch_sql() . "
        WHERE (id = '" . (int) $order_id . "') AND (status = 'cancelled') AND (refund_status IN ('manual_required', 'failed', 'pending'))");
}

/**
 * A cancelled order whose last owed money is back now is refunded.
 *
 * @param int    $order_id
 * @param string $reference
 * @return void
 */
function pg_refund_attempt_order_paid_back($order_id, $reference)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

    if (is_array($order) && ((string) $order['status'] === 'cancelled') && array_key_exists('refund_status', $order) && (pg_order_cancel_refund_owed($order)['total'] <= 0)) {
        pg_refund_attempt_order_refunded($order_id, $reference);
    }
}

/* ---------------------------------------------------------------------------
   Asking the service again
   --------------------------------------------------------------------------- */

/**
 * Whether the attempt's service can be asked what became of it.
 *
 * @param array $attempt
 * @return bool
 */
function pg_refund_attempt_can_ask(array $attempt)
{
    return pg_payment_can((string) $attempt['payment_service'], 'refund_result');
}

/**
 * Asks the service what became of an unclear attempt, and settles it when the
 * service says so. Never sends money.
 *
 * @param array  $attempt
 * @param int    $user_id
 * @param string $log_user
 * @return array pg_refund_attempt_settle(), with found: refunded, pending,
 *               failed, none, or '' when nobody knows (the code is then
 *               unknown, or not_listed for one it may list later)
 */
function pg_refund_attempt_ask(array $attempt, $user_id = 0, $log_user = '')
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $attempt['order_id'] . "'");
    $not = array('ok' => false, 'code' => 'unknown', 'error' => '', 'kind' => '', 'done' => null, 'followed' => null, 'found' => '');

    if (!is_array($order) || !$order) {
        return array('code' => 'gone', 'error' => lang('This refund attempt could not be found.')) + $not;
    }

    if (!pg_refund_attempt_is_unclear($attempt, time())) {
        return array('code' => 'sending', 'error' => pg_refund_attempt_held_text($order, $attempt)) + $not;
    }

    $said = pg_payment_call((string) $attempt['payment_service'], 'refund_result', array(pg_refund_attempt_order($order, $attempt), array(
        'key'    => (string) $attempt['attempt_key'],
        'amount' => (int) $attempt['amount'],
        'at'     => (int) $attempt['created_at'],
    )));

    if (!$said['success']) {
        $words = pg_refund_attempt_words($said);
        db("UPDATE order_refund_attempts SET message = '" . e($words) . "' WHERE (id = '" . (int) $attempt['id'] . "') AND (status IN ('asked', 'unclear')) AND ('" . e($words) . "' <> '')");

        return array('error' => (string) $said['error']) + $not;
    }

    if (($said['status'] === 'none') && ((int) $attempt['created_at'] > time() - PG_REFUND_ATTEMPT_NONE_AFTER)) {
        return array('code' => 'not_listed', 'found' => 'none', 'error' => lang(array(
            'string' => '{var:1} does not list this refund so far. It may list it late, so ask again after {var:2}.',
            'vars'   => array(pg_payment_provider_label((string) $attempt['payment_service']), get_absolute_time(array('timestamp' => (int) $attempt['created_at'] + PG_REFUND_ATTEMPT_NONE_AFTER, 'format' => 'plain_text')))))) + $not;
    }

    return array('found' => $said['status']) + pg_refund_attempt_settle((int) $attempt['id'], in_array($said['status'], array('refunded', 'pending'), true), array(
        'by'        => 'service',
        'user_id'   => (int) $user_id,
        'reference' => (string) $said['refund_reference'],
        'log_user'  => (string) $log_user,
    ));
}

/**
 * The scheduled run: asks about the attempts without a clear answer, a few a
 * round. One the service cannot say anything of stays for a person.
 *
 * @param int $now
 * @param int $limit attempts a round
 * @return int attempts settled
 */
function pg_refund_attempts_run($now, $limit = 5)
{
    if (!pg_refund_attempts_ready() || ((int) db_value("SELECT COUNT(*) FROM order_refund_attempts WHERE status IN ('asked', 'unclear')") === 0)) {
        return 0;
    }

    // "<time of the last round>:<last attempt asked>".
    $last = explode(':', (string) db_value("SELECT value FROM config_text WHERE name = 'refund_attempts_asked'") . ':');

    if ((int) $last[0] > (int) $now - PG_REFUND_ATTEMPT_ROUND) {
        return 0;
    }

    $waiting = db_items("SELECT * FROM order_refund_attempts
        WHERE (status IN ('asked', 'unclear'))
            AND (created_at BETWEEN '" . ((int) $now - PG_REFUND_ATTEMPT_ASKED_FOR) . "' AND '" . ((int) $now - PG_REFUND_ATTEMPT_ANSWER_WAIT) . "')
        ORDER BY (id > '" . (int) $last[1] . "') DESC, id LIMIT " . max(1, (int) $limit));
    $settled = 0;

    foreach (is_array($waiting) ? $waiting : array() as $attempt) {
        // Kept before each question: a run cut in the middle goes on with the
        // next one.
        db_q("INSERT INTO config_text (name, value) VALUES ('refund_attempts_asked', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", array((int) $now . ':' . (int) $attempt['id']));

        if (pg_refund_attempt_can_ask($attempt)) {
            $settled += pg_refund_attempt_ask($attempt, 0, 'SYSTEM')['ok'] ? 1 : 0;
        }
    }

    return $settled;
}

/* ---------------------------------------------------------------------------
   A refund that came back
   --------------------------------------------------------------------------- */

/**
 * A service reports that a refund it had accepted failed there: the money is
 * the store's again. The attempt is refused and keeps its amount; the refund's
 * row keeps its day and its lines with an amount of 0, so nothing the lines
 * gave is taken twice; the order's refunded amount goes down, and a cancelled
 * order waits for its refund again. What the refund took back stays taken, and
 * so does a return invoice.
 *
 * Any service's message comes through here (pg_payment_callback_receive()).
 *
 * @param string $driver
 * @param array  $refund  key (the refund's own name) and reference (the
 *                        service's), either of them; message
 * @return array|null order, attempt, invoice (the return invoice's number, ''
 *                    for none); null when no attempt of the store is meant, or
 *                    it is known already
 */
function pg_refund_attempt_came_back($driver, array $refund)
{
    if (!pg_refund_attempts_ready()) {
        return null;
    }

    $key = pg_payment_refund_key(array('refund_key' => $refund['key'] ?? ''));
    $reference = (string) ($refund['reference'] ?? '');
    $attempt = ($key !== '') ? db_item("SELECT * FROM order_refund_attempts WHERE attempt_key = '" . e($key) . "'") : null;

    if ((!is_array($attempt) || !$attempt) && ($reference !== '')) {
        $attempt = db_item("SELECT * FROM order_refund_attempts WHERE (payment_service = '" . e($driver) . "') AND (reference = '" . e($reference) . "') ORDER BY id DESC LIMIT 1");
    }

    if (!is_array($attempt) || !$attempt) {
        return null;
    }

    $message = (string) ($refund['message'] ?? '');
    $order_id = (int) $attempt['order_id'];
    $lock = pg_payment_refund_lock_name($order_id);

    if (!pg_payment_refund_locks_take(array($lock), 10)) {
        return array('busy' => true);
    }

    $audit_before = pg_audit_fetch('orders', $order_id);

    try {
        $attempt = pg_refund_attempt_load((int) $attempt['id']);
        $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");
        $paid = ($attempt !== null) && in_array((string) $attempt['status'], array('done', 'checked'), true)
            && (((int) $attempt['order_refund_id'] > 0) || ((string) $attempt['source'] === 'cancel'));

        if ($paid && is_array($order) && $order) {
            db('START TRANSACTION');
            db("UPDATE order_refund_attempts SET status = 'refused', settled_at = '" . time() . "', message = '" . e(mb_substr($message, 0, 255)) . "'
                WHERE (id = '" . (int) $attempt['id'] . "') AND (status IN ('done', 'checked'))");
            $written = (mysqli_affected_rows(db::$con) === 1);

            if ((int) $attempt['order_refund_id'] > 0) {
                db("UPDATE order_refunds SET amount_cents = 0 WHERE (id = '" . (int) $attempt['order_refund_id'] . "') AND (amount_cents = '" . (int) $attempt['amount'] . "')");
                $written = $written && (mysqli_affected_rows(db::$con) === 1);
                $written = $written && (db("UPDATE orders SET refunded_amount = GREATEST(0, CAST(COALESCE(refunded_amount, 0) AS SIGNED) - " . (int) $attempt['amount'] . "), " . pg_order_touch_sql() . " WHERE id = '" . $order_id . "'") !== false);
            }

            if ((string) $order['status'] === 'cancelled') {
                $written = $written && (db("UPDATE orders SET refund_status = 'manual_required', refunded_at = NULL, refund_reference = '', " . pg_order_touch_sql() . " WHERE id = '" . $order_id . "'") !== false);
            }

            db($written ? 'COMMIT' : 'ROLLBACK');

            if (!$written) {
                return array('busy' => true);
            }

            // What left the order's refunded amount, which never goes below
            // 0. A void that wrote no such amount has no row and tells none.
            if ((int) $attempt['order_refund_id'] > 0) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_event.php');
                pg_order_refund_announce($order_id, -min((int) $attempt['amount'], max(0, (int) ($order['refunded_amount'] ?? 0))),
                    pg_order_refund_attempt_units($attempt), (int) $attempt['return_id']);
            }
        }
    } finally {
        pg_payment_refund_locks_release(array($lock));
    }

    if (!is_array($order) || !$order || ($attempt === null)) {
        return null;
    }

    // Still open: the message is its answer.
    if (in_array((string) $attempt['status'], array('asked', 'unclear'), true)) {
        $settled = pg_refund_attempt_settle((int) $attempt['id'], false, array('by' => 'service', 'message' => $message, 'log_user' => 'SYSTEM'));

        return $settled['ok'] ? null : array('busy' => true);
    }

    if (!$paid) {
        return null;
    }

    pg_audit_record('refund', 'orders', $order_id, $audit_before);

    return array('order' => $order, 'attempt' => array('status' => 'refused', 'message' => $message) + $attempt, 'invoice' => pg_refund_attempt_return_invoice($order));
}

/**
 * The number of the last return invoice of an order, which stays when its
 * refund comes back. On an invoice of several orders, one that gives back
 * other orders' lines alone is none of it.
 *
 * @param array $order
 * @return string '' for none
 */
function pg_refund_attempt_return_invoice(array $order)
{
    $invoice_id = (int) ($order['erp_invoice_id'] ?? 0);

    if (($invoice_id <= 0) || !pg_schema_has('erp_invoices', 'parent_invoice_id')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    return (string) db_value("SELECT r.full_number FROM erp_invoices r
        WHERE (r.parent_invoice_id = '" . $invoice_id . "') AND (r.doc_type = 'return') AND (r.status NOT IN ('draft', 'cancelled'))
            AND (r.order_id > 0 OR " . erp_invoice_typed_sql('r') . " OR " . erp_invoice_names_order_sql('r', "'" . (int) ($order['id'] ?? 0) . "'") . ")
        ORDER BY r.id DESC LIMIT 1");
}

/**
 * The sentence about a refund that came back: for the alert, the Site Log and
 * the order's screen. Plain text.
 *
 * @param array  $order
 * @param array  $attempt
 * @param string $invoice pg_refund_attempt_return_invoice()
 * @return string
 */
function pg_refund_attempt_came_back_text(array $order, array $attempt, $invoice = '')
{
    return lang(array(
        'string' => 'The refund of {var:1} for order #{var:2} failed at {var:3} after it was accepted ({var:4}): the money is back with the store, and the customer did not get it.',
        'vars'   => array(pg_order_money($order, (int) $attempt['amount']), pg_order_log_number($order), pg_payment_provider_label((string) $attempt['payment_service']),
            ((string) $attempt['message'] !== '') ? (string) $attempt['message'] : lang('no reason given'))))
        . (($invoice !== '') ? ' ' . lang(array('string' => 'The return invoice {var:1} stays.', 'vars' => array($invoice))) : '');
}

/**
 * The refund of an order that came back and was not sent again or given
 * another way since.
 *
 * @param array $order     orders row
 * @param int   $return_id only the refund of this return; 0 for any
 * @return array|null the attempt
 */
function pg_refund_attempt_to_send_again(array $order, $return_id = 0)
{
    if (!pg_refund_attempts_ready() || (((string) $order['status'] === 'cancelled') && ((string) ($order['refund_status'] ?? '') === 'refunded'))) {
        return null;
    }

    $attempt = db_item("SELECT order_refund_attempts.* FROM order_refund_attempts
        INNER JOIN order_refunds ON (order_refunds.id = order_refund_attempts.order_refund_id) AND (order_refunds.amount_cents = 0)
        WHERE (order_refund_attempts.order_id = '" . (int) $order['id'] . "') AND (order_refund_attempts.status = 'refused')"
            . (((int) $return_id > 0) ? " AND (order_refund_attempts.return_id = '" . (int) $return_id . "')" : '') . "
        ORDER BY order_refund_attempts.id DESC LIMIT 1");

    if (!is_array($attempt) || !$attempt) {
        return null;
    }

    // What a return paid, what this order's returns paid others with and what
    // its ERP card paid back is not the payment service's to give back.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');

    return ((int) $attempt['amount'] <= pg_order_refund_remaining($order)) ? $attempt : null;
}

/**
 * Did the refund of a return come back from the payment service, with nothing
 * given in its place since: the return reads refunded, the money did not
 * arrive.
 *
 * @param array $return a row of order_returns
 * @return bool
 */
function pg_refund_attempt_return_came_back(array $return)
{
    if (((string) ($return['status'] ?? '') !== 'refunded') || ((string) ($return['refund_method'] ?? '') !== 'driver')) {
        return false;
    }

    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $return['order_id'] . "'");

    return is_array($order) && $order && (pg_refund_attempt_to_send_again($order, (int) $return['id']) !== null);
}

/**
 * Sends a refund that came back once more: the same amount, tied to the same
 * row. Only the money is booked; what the lines gave went back the first time.
 *
 * @param int    $attempt_id the attempt that came back
 * @param int    $user_id
 * @param string $log_user
 * @return array ok, code ('' or busy, held, not_again, unavailable,
 *               not_written, refused, unclear), error (plain text), attempt (the
 *               open one, for held), short (pg_order_refund_short_text())
 */
function pg_refund_attempt_send_again($attempt_id, $user_id, $log_user = '')
{
    $answer = function ($code, $error = '', $attempt = null) {
        return array('ok' => ($code === ''), 'code' => $code, 'error' => (string) $error, 'attempt' => $attempt);
    };
    $first = pg_refund_attempt_load($attempt_id);
    $order_id = ($first !== null) ? (int) $first['order_id'] : 0;
    $lock = pg_payment_refund_lock_name($order_id);

    if (($order_id === 0) || !pg_payment_refund_locks_take(array($lock), 0)) {
        return $answer('busy', lang('A refund is already being sent for this order. Wait for its answer before sending another.'));
    }

    $audit_before = pg_audit_fetch('orders', $order_id);

    try {
        $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");
        $open = pg_refund_attempt_open($order_id);

        if ($open !== null) {
            return $answer('held', pg_refund_attempt_held_text($order, $open), $open);
        }

        $back = is_array($order) ? pg_refund_attempt_to_send_again($order) : null;

        if (($back === null) || ((int) $back['id'] !== (int) $attempt_id)) {
            return $answer('not_again', lang('This refund does not wait to be sent again. Look at what the order shows as refunded.'));
        }

        $driver = pg_payment_refund_driver($order);

        if ($driver === '') {
            return $answer('unavailable', pg_payment_provider_refund_refusal($order));
        }

        $attempt = pg_refund_attempt_start($order, $driver, (int) $back['amount'], 'again', $user_id, array('ceiling' => true),
            array('return_id' => (int) $back['return_id'], 'order_refund_id' => (int) $back['order_refund_id']));

        if ($attempt === null) {
            return $answer('not_written', pg_refund_attempt_unwritten_text());
        }

        $lines = db_items("SELECT * FROM order_items WHERE (order_id = '" . $order_id . "') AND (saved_for_later = 0) ORDER BY id ASC");
        $said = pg_payment_call($driver, 'refund', array(pg_refund_attempt_order($order, $attempt), (int) $back['amount'], is_array($lines) ? $lines : array()));

        foreach ($said['log'] as $line) {
            log_activity($line, $log_user);
        }

        if ($said['unclear']) {
            pg_refund_attempt_unclear($attempt, $said, $order, $log_user);

            return $answer('unclear', $said['error'], $attempt);
        }

        if (!$said['success']) {
            // Not tied to the row any more: the one that came back is offered
            // again.
            pg_refund_attempt_close($attempt, 'refused', array('message' => pg_refund_attempt_words($said), 'order_refund_id' => 0));

            return $answer('refused', $said['error']);
        }

        $attempt = pg_refund_attempt_given($attempt, pg_order_refund_given((int) $back['amount'], $said['amount'] ?? null, pg_order_money_step($order_id)));

        if (!pg_refund_attempt_book_again($attempt, $order, array('by' => 'service', 'user_id' => 0, 'reference' => (string) $said['refund_reference'], 'message' => ''), (int) $back['amount'] - (int) $attempt['amount'])) {
            return $answer('unclear', lang('The refund was made, but it could not be recorded.') . ' ' . pg_refund_attempt_held_text($order, $attempt), $attempt);
        }

        log_activity(lang(array('string' => 'The refund of {var:1} that had come back for order #{var:2} was sent again.', 'vars' => array(pg_order_money($order, (int) $attempt['amount']), pg_order_log_number($order)))), $log_user);
        $short = pg_order_refund_short_text(array('order' => $order, 'cents' => (int) $attempt['amount'], 'asked' => (int) $back['amount']));

        if ($short !== '') {
            log_activity(lang(array('string' => 'Order #{var:1}', 'vars' => array(pg_order_log_number($order)))) . ': ' . $short, $log_user);
        }
    } finally {
        pg_payment_refund_locks_release(array($lock));
    }

    pg_order_auto_receipt_back($order_id);
    pg_refund_attempt_cancel_whole($attempt);
    pg_audit_record('refund', 'orders', $order_id, $audit_before);

    return array('short' => $short) + $answer('');
}

/**
 * Cancels the order whose last money went back with a refund sent again, as
 * pg_order_refund_follow() does after every other one. A return's refund
 * cancels nothing, the first time or later.
 *
 * @param array $attempt the one sent again, booked
 * @return void
 */
function pg_refund_attempt_cancel_whole(array $attempt)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_stock.php');

    $order = ((int) $attempt['return_id'] > 0) ? null : db_item("SELECT * FROM orders WHERE id = '" . (int) $attempt['order_id'] . "'");

    if (!is_array($order) || !$order) {
        return;
    }

    // The attempt forgot its lines once it was settled; its refund's row names
    // them still.
    $by_lines = pg_schema_has('order_refunds', 'notes')
        && ((int) db_value("SELECT COUNT(*) FROM order_refunds WHERE (id = '" . (int) $attempt['order_refund_id'] . "') AND (notes LIKE '%lines:%')") > 0);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');

    if (pg_order_refund_cancels(array('order' => $order, 'refunded_total' => (int) $order['refunded_amount'], 'paid_back' => pg_order_refund_open($order)['paid_back'], 'by_lines' => $by_lines ? array() : null), true)) {
        // Worded when it is written: in the buyer's language for their e-mail.
        process_order_cancellation((int) $order['id'], function () {
            return lang('The full amount was refunded.');
        }, true, (int) $attempt['user_id'], false, null, null, null, null);
    }
}

// The money of a refund sent again: the row has its amount back. $less is how
// much less than the first time went out, which its return then reads too.
function pg_refund_attempt_book_again(array $attempt, array $order, array $how, $less = 0)
{
    db('START TRANSACTION');

    $written = pg_refund_attempt_close($attempt, pg_refund_attempt_settled_status(true, $how), pg_refund_attempt_settled_fields($how));

    if ($written) {
        db("UPDATE order_refunds SET amount_cents = '" . (int) $attempt['amount'] . "', transaction_id = '" . e($how['reference']) . "'
            WHERE (id = '" . (int) $attempt['order_refund_id'] . "') AND (amount_cents = 0)");
        $written = (mysqli_affected_rows(db::$con) === 1)
            && (db("UPDATE orders SET refunded_amount = " . pg_order_refunded_add_expr((int) $attempt['amount']) . ", " . pg_order_touch_sql() . " WHERE id = '" . (int) $order['id'] . "'") !== false);
    }

    db($written ? 'COMMIT' : 'ROLLBACK');

    if ($written) {
        pg_refund_attempt_order_paid_back((int) $order['id'], (string) $how['reference']);

        // The return names the refund that reached the customer, not the one
        // that failed.
        if ((int) $attempt['return_id'] > 0) {
            db("UPDATE order_returns SET refund_reference = '" . e($how['reference']) . "'" . (($less > 0) ? ", refund_amount = refund_amount - LEAST(refund_amount, " . (int) $less . ")" : '') . pg_return_touch_sql() . "
                WHERE (id = '" . (int) $attempt['return_id'] . "') AND (refund_method = 'driver') AND (refunded_at > 0)");
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_event.php');
        pg_order_refund_announce((int) $order['id'], (int) $attempt['amount'], pg_order_refund_attempt_units($attempt), (int) $attempt['return_id']);
    }

    return $written;
}

/**
 * Books the refund of a return whose attempt had no clear answer and turned
 * out to have paid (pg_refund_attempt_settle()).
 *
 * @param array    $attempt
 * @param array    $how     pg_refund_attempt_settle()
 * @param callable $release lets go of the order's locks
 * @return array as pg_return_refund()
 */
function pg_return_refund_attempt_paid(array $attempt, array $how, $release)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');

    $return = pg_return_load((int) $attempt['return_id']);
    $plan = $return ? pg_return_refund_plan($return) : null;

    if (!is_array($plan)) {
        return array('ok' => false, 'code' => 'gone', 'error' => lang('The return could not be found.'));
    }

    $amount = (int) $attempt['amount'];
    $details = pg_refund_attempt_details($attempt);
    $freed = $details['freed'];

    // What was left when the service was asked: nothing else was given back
    // since, as the attempt held it.
    $split = array('payment' => $amount, 'gift_card' => 0);

    return pg_return_refund_book(array(
        'return'    => $return,
        'moved'     => $return,
        'before'    => db_item("SELECT * FROM order_returns WHERE id = '" . (int) $return['id'] . "'"),
        'plan'      => $plan,
        'split'     => $split,
        'amount'    => $amount,
        'freed'     => ($freed !== array()),
        'second'    => !empty($freed['second']),
        'given'     => (int) ($freed['given'] ?? 0),
        'method'    => 'driver',
        'reference' => pg_return_text((string) $how['reference'], 255),
        'credit'    => 0,
        'unclear'   => null,
        'attempt'   => $attempt,
        'how'       => $how,
        'erp_on'    => false,
        'unmove'    => function () {},
        'release'   => $release,
        'elsewhere' => pg_refund_elsewhere((int) $return['order_id'], $amount),
        'options'   => array('notify' => $details['tell'], 'put_stock_back' => $details['put_stock_back']),
        'user_id'   => (int) $attempt['user_id'],
        'log_user'  => (string) $how['log_user'],
    ));
}

/**
 * Puts a return back whose refund had no clear answer and did not go out:
 * received again, or approved when its goods were never wanted, also when
 * somebody closed it meanwhile. One that was refunded before stays refunded,
 * with what that refund wrote; the rest of a refund leaves a closed one closed.
 *
 * @param int   $return_id
 * @param array $freed     pg_return_refund_stood(), empty for a first refund
 * @param int[] $never_left pg_return_never_left_lines() before the refund
 * @return void
 */
function pg_return_refund_undone($return_id, array $freed = array(), array $never_left = array())
{
    if ($freed) {
        db("UPDATE order_returns
            SET " . (empty($freed['second']) ? "status = 'refunded', closed_at = 0, " : '') . "refund_amount = '" . (int) ($freed['given'] ?? 0) . "', refund_method = '" . e($freed['method'] ?? '') . "',
                refund_reference = '" . e($freed['reference'] ?? '') . "', refund_unclear = 0" . pg_return_touch_sql() . "
            WHERE (id = '" . (int) $return_id . "') AND (status IN ('refunded', 'closed')) AND (refunded_at > 0)");

        return;
    }

    db("UPDATE order_returns
        SET status = CASE WHEN received_at > 0 THEN 'received' ELSE 'approved' END, refunded_at = 0, closed_at = 0" . (pg_schema_has('order_returns', 'refund_method')
            ? ", refund_amount = 0, refund_method = '', refund_reference = '', refund_unclear = 0" : '') . pg_return_touch_sql() . "
        WHERE (id = '" . (int) $return_id . "') AND (status IN ('refunded', 'closed')) AND (refunded_at > 0)");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_unsent.php');
    pg_return_unsent_clear($return_id, $never_left);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
    pg_return_later_paid_clear($return_id);
}

/**
 * What the operator reads when a return's refund got no clear answer.
 *
 * @param array  $order
 * @param int    $amount
 * @param string $service the driver's label
 * @param string $message the service's own words, '' for none
 * @return string plain text
 */
function pg_return_refund_waits_text($order, $amount, $service, $message)
{
    return lang(array(
        'string' => 'No clear answer came from {var:2} ({var:3}): the refund of {var:1} may have been made. The return reads refunded, not confirmed, and nothing was booked. Settle the refund attempt on the order\'s screen: until then no other refund of this order is sent.',
        'vars'   => array(pg_return_money_text($amount, $order), (string) $service, ((string) $message !== '') ? (string) $message : lang('no answer'))));
}
