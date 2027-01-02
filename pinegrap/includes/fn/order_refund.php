<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A refund of an order that stays, through the payment service that took its
 * payment: "Refund" > "Confirm Refund" on View Order and POST
 * /orders/{id}/refund with method service. What is checked, the call to the
 * service, what is booked, and what follows: the cancellation of an order
 * refunded in full, the audit line and the buyer's e-mail. A counter sale no
 * service took money for goes the same way, with a record in place of the
 * call (order_refund_till.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_mail.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_earlier.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_rights.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_till.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_lines.php');

/**
 * Whether a person refunds by line and quantity. With the ERP on that takes
 * ERP rights and stands in place of an amount, which is then the figure the
 * return invoice will carry. With the ERP off everybody who refunds may pick
 * lines, or give an amount alone (pg_order_refund_lines_needed()).
 *
 * @param array $user role, manage_erp
 * @return bool
 */
function pg_order_refund_by_lines(array $user)
{
    // Without the ERP the refund's own note is all that says which lines
    // went back.
    return pg_order_refund_erp_on()
        ? (((int) ($user['role'] ?? 9) < 3) || !empty($user['manage_erp'])) && waf_table_has_column('orders', 'erp_invoice_id')
        : pg_schema_has('order_refunds', 'notes');
}

/**
 * Whether a person refunds by lines alone, never by an amount.
 *
 * @param array $user role, manage_erp
 * @return bool
 */
function pg_order_refund_lines_needed(array $user)
{
    return pg_order_refund_erp_on() && pg_order_refund_by_lines($user);
}

/**
 * The lines a refund is chosen from, or null where it is an amount.
 *
 * @param int   $order_id
 * @param array $user role, manage_erp
 * @return array|null erp_order_refund_lines()
 */
function pg_order_refund_source($order_id, array $user)
{
    return pg_order_refund_by_lines($user) ? pg_order_refund_lines((int) $order_id) : null;
}

/**
 * Why nothing of an order can be sent back through its payment service, or
 * null: the conditions under which View Order offers the refund. Pure but for
 * the settings the driver's readers ask.
 *
 * @param array $order orders row
 * @return array|null code, error (plain text)
 */
function pg_order_refund_closed(array $order)
{
    if ((string) $order['status'] === 'cancelled') {
        return array('code' => 'order_cancelled', 'error' => lang('Order is already cancelled.'));
    }

    if ((string) $order['status'] === 'incomplete') {
        return array('code' => 'order_incomplete', 'error' => lang('This order was never placed, so there is nothing to refund.'));
    }

    if (((string) ($order['transaction_id'] ?? '') === '') || (pg_payment_refund_driver($order) === '')) {
        return array('code' => 'refund_unavailable', 'error' => pg_payment_provider_refund_refusal($order));
    }

    return null;
}

/**
 * What a refund would do, checked, with nothing sent. The refund itself asks
 * it under the order's payment refund lock; a dry run without.
 *
 * @param int   $order_id
 * @param array $ask cents (int minor units, null when none was given;
 *                   with quantities, only compared with what they come to,
 *                   or, with the ERP off, that or less),
 *                   typed (the text the amount was typed as, null for one
 *                   that came in minor units or for none asked),
 *                   quantities (refund line id => quantity, null for an
 *                   amount), user (who refunds, for
 *                   pg_order_refund_source()), till (true: money given from
 *                   the till of a counter sale, which is recorded and never
 *                   sent; with the ERP on by quantities alone), given_was
 *                   (pg_order_refund_till_given() as the caller saw it, null
 *                   when it said none), refunded_was (the refunded
 *                   amount the caller saw, null when it said none),
 *                   money_elsewhere
 *                   (pg_refund_elsewhere_asks()'s $confirmed); for the send:
 *                   source ('order' for the screen, 'api'), mail
 *                   (pg_order_refund_mail_asked()), cancel_booking and
 *                   put_stock_back (with quantities: false leaves the unsent
 *                   units out of the stock, null when nobody was asked), which
 *                   the attempt keeps until it is settled
 * @return array ok, code, field ('amount', 'lines' or ''), error (plain
 *               text); then order (the row), cents, remaining (what is left
 *               before it), paid_back (what the order's ERP card paid back,
 *               taken off remaining), driver, elsewhere, by_lines
 *               (erp_order_refund_amount() or null), source, cards (the gift
 *               cards the lines take along, pg_order_refund_cards()), units
 *               (order item id => units the lines stand for), put_stock_back
 *               (as asked, null for an amount), attempt (the
 *               open one that holds this refund back, with the code
 *               refund_unclear), till (null, or pg_order_refund_till_money():
 *               the money is given by hand, and cents may be 0), cancels
 *               (pg_order_refund_cancels())
 */
function pg_order_refund_plan($order_id, array $ask)
{
    $plan = array('ok' => false, 'code' => '', 'field' => '', 'error' => '', 'order' => null, 'cents' => 0, 'remaining' => 0, 'paid_back' => 0,
        'driver' => '', 'elsewhere' => array('amount' => 0, 'currency' => '', 'invoices' => array()), 'by_lines' => null, 'source' => null, 'cards' => array(), 'units' => array(), 'put_stock_back' => null, 'attempt' => null, 'till' => null, 'cancels' => false);
    $refuse = function ($code, $error, $field = '') use (&$plan) {
        return array('code' => $code, 'error' => (string) $error, 'field' => $field) + $plan;
    };

    // The whole row, because it is what the payment driver is given.
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!$order) {
        return $refuse('not_found', lang('Order not found.'));
    }

    $plan['order'] = $order;
    $open = pg_order_refund_open($order);
    $plan['remaining'] = $open['left'];
    $plan['paid_back'] = $open['paid_back'];
    $by_till = !empty($ask['till']);
    $closed = $by_till ? pg_order_refund_till_closed($order, (array) ($ask['user'] ?? array())) : pg_order_refund_closed($order);

    if ($closed !== null) {
        return $refuse($closed['code'], $closed['error']);
    }

    // An attempt nobody knows the end of left refunded_amount as it was: its
    // money may be on its way already.
    $plan['attempt'] = pg_refund_attempt_open((int) $order_id);

    if ($plan['attempt'] !== null) {
        return $refuse('refund_unclear', pg_refund_attempt_held_text($order, $plan['attempt']));
    }

    // The amount asked for was worked out from the refunded total the caller
    // saw: another refund made since may have given the same money back
    // already, and what is left can still cover this one.
    $moved = pg_order_refund_moved_error($ask['refunded_was'] ?? null, $order);

    if ($moved !== '') {
        return $refuse('refund_changed', $moved);
    }

    // All of it went back from the ERP card. Lines of a counter sale still
    // come off it, with 0.
    if (($open['left'] <= 0) && ($open['paid_back'] > 0) && !$by_till) {
        return $refuse('amount_exceeds_remaining', pg_order_refund_paid_back_text($order, $open), isset($ask['quantities']) ? 'lines' : 'amount');
    }

    // With the ERP off a sum may name lines or none.
    $lines_free = !pg_order_refund_erp_on();

    if (isset($ask['quantities']) || ($by_till && !$lines_free)) {
        // Worked out here, never taken from the caller, by the function the
        // return invoice uses, on the lines as they stand now.
        $plan['source'] = $by_till ? pg_order_refund_till_source($order_id) : pg_order_refund_source($order_id, (array) ($ask['user'] ?? array()));
        if (is_array($plan['source'])) {
            pg_order_refund_lines_load();
        }

        $plan['by_lines'] = is_array($plan['source'])
            ? erp_order_refund_amount($plan['source'], (array) ($ask['quantities'] ?? array()))
            : array('error' => lang('Order not found.'));

        $moved = ($by_till && is_array($plan['source'])) ? pg_order_refund_till_moved($ask['given_was'] ?? null, $plan['source']) : '';

        if ($moved !== '') {
            return $refuse('refund_changed', $moved);
        }

        if ($plan['by_lines']['error'] !== '') {
            return $refuse('lines_refused', $plan['by_lines']['error'], 'lines');
        }

        $part = pg_order_refund_lines_part_refusal($plan['source'], (array) $plan['by_lines']['quantities']);

        if ($part !== '') {
            return $refuse('lines_refused', $part, 'lines');
        }

        // With the ERP on the sum is the return invoice's.
        if ($lines_free) {
            $plan['by_lines'] = pg_order_refund_lines_worth($plan['source'], $plan['by_lines']);
        }

        // The gift cards these lines sold stop with the refund; one that
        // was used keeps its line from being refunded.
        $plan['units'] = pg_credit_points_erp_quantities((int) $order_id, $plan['source'], (array) $plan['by_lines']['quantities']);
        $cards = pg_order_refund_cards((int) $order_id, $plan['units']);

        if ($cards['used'] !== null) {
            return $refuse('gift_card_spent', pg_order_refund_card_used_text($cards['used']), 'lines');
        }

        $plan['cards'] = $cards['stop'];
        $plan['put_stock_back'] = isset($ask['put_stock_back']) ? (bool) $ask['put_stock_back'] : null;

        // A part paid another way (a gift card) is not on the card to give
        // back; the card refund stops at what is left on it.
        $plan['cents'] = min((int) $plan['by_lines']['amount'], $plan['remaining']);

        if ($by_till) {
            $plan['till'] = pg_order_refund_till_money($order, $plan['source'], (array) $plan['by_lines']['quantities'], (int) $plan['by_lines']['amount']);
            $plan['cents'] = $plan['till']['cents'];
            $plan['remaining'] = $plan['till']['remaining'];
        }

        if ($lines_free) {
            // A box that holds no amount is not the lines' whole worth.
            if (!isset($ask['cents']) && isset($ask['typed'])) {
                return $refuse('amount_refused', lang('Please enter a valid amount.'), 'amount');
            }

            // No return invoice has to carry the sum, so less may be given.
            $cents = pg_order_refund_lines_sum($plan['cents'], $ask['cents'] ?? null);
            $fraction = ($cents === null) ? '' : pg_money_fraction_refusal(lang('Refund Amount'), $cents, pg_order_amount_currency($order, BASE_CURRENCY_CODE), $plan['cents'], isset($ask['cents']) ? ($ask['typed'] ?? null) : null);

            if ($fraction !== '') {
                return $refuse('amount_refused', $fraction, 'amount');
            }

            if (($cents === null) && ((int) $ask['cents'] <= 0)) {
                return $refuse('amount_refused', lang('The refund amount must be greater than 0.'), 'amount');
            }

            if ($cents === null) {
                return $refuse('amount_mismatch', trim(lang(array(
                    'string' => 'The chosen lines come to {var:1}, and no more than that is given back for them. Nothing was refunded.',
                    'vars'   => array(pg_order_money($order, $plan['cents'])))) . ' ' . pg_order_refund_paid_back_text($order, $open, false)), 'amount');
            }

            $plan['cents'] = $cents;
        } elseif (isset($ask['cents']) && ((int) $ask['cents'] !== $plan['cents'])) {
            return $refuse('amount_mismatch', trim(lang(array(
                'string' => 'The chosen lines come to {var:1} ({var:2} in hundredths), another amount than the one sent. Nothing was refunded.',
                'vars'   => array(pg_order_money($order, $plan['cents']), $plan['cents']))) . ' ' . pg_order_refund_paid_back_text($order, $open, false)), 'amount');
        }
    } elseif (!isset($ask['cents'])) {
        return $refuse('amount_refused', lang('Please enter a valid amount.'), 'amount');
    } else {
        $plan['cents'] = (int) $ask['cents'];

        // A fraction in a currency without decimals, unless it is all that is
        // left of an order that has one.
        $fraction = pg_money_fraction_refusal(lang('Refund Amount'), $plan['cents'], pg_order_amount_currency($order, BASE_CURRENCY_CODE), $plan['remaining'], $ask['typed'] ?? null);

        if ($fraction !== '') {
            return $refuse('amount_refused', $fraction, 'amount');
        }

        $plan['till'] = $by_till ? array('cents' => $plan['cents'], 'remaining' => $plan['remaining'], 'part' => null) : null;
    }

    // Units of a sale nobody paid come off it with 0.
    if (($plan['cents'] <= 0) && (!$by_till || ($plan['by_lines'] === null))) {
        return $refuse('amount_refused', lang('The refund amount must be greater than 0.'), is_array($plan['by_lines']) ? 'lines' : 'amount');
    }

    if ($plan['cents'] > $plan['remaining']) {
        return $refuse('amount_exceeds_remaining', trim(lang('The refund amount exceeds the remaining refundable amount.') . ' ' . pg_order_refund_paid_back_text($order, $open)), 'amount');
    }

    $plan['driver'] = pg_payment_refund_driver($order);
    $plan['cancels'] = pg_order_refund_cancels($plan);

    // Money a return freed can pay a later invoice by now: nothing is
    // refunded until the caller has confirmed it.
    $plan['elsewhere'] = pg_refund_elsewhere((int) $order_id, $plan['cents']);

    if (pg_refund_elsewhere_asks($plan['elsewhere'], $ask['money_elsewhere'] ?? null)) {
        return $refuse('money_elsewhere', pg_refund_elsewhere_text($plan['elsewhere']));
    }

    return array('ok' => true) + $plan;
}

/**
 * What can still be refunded of an order: not what a return paid, nor what
 * this order's returns paid others with, nor what its ERP card paid back
 * (pg_order_refund_left(), the measure of a cancel).
 *
 * @param array $order orders row
 * @return array left, paid_back (minor units of the order's currency)
 */
function pg_order_refund_open(array $order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php');

    return pg_order_refund_left($order, pg_order_money_asked($order) - (int) round((float) ($order['refunded_amount'] ?? 0)) - pg_order_exchanged_away($order));
}

/**
 * What the payment service can still give back of an order.
 *
 * @param array $order orders row
 * @return int minor units
 */
function pg_order_refund_remaining(array $order)
{
    return pg_order_refund_open($order)['left'];
}

/**
 * Sends the money back through the order's payment service and books it.
 *
 * Under the order's payment refund lock, taken without waiting: a second
 * request for the same order (the dialog sent twice while the service was
 * still answering) is turned away rather than checked against a refunded
 * total the first one has not written yet.
 *
 * @param int    $order_id
 * @param array  $ask      as for pg_order_refund_plan()
 * @param string $log_user who the activity lines name, '' for the person
 *                         signed in
 * @return array the plan, with ok (the money is back and booked), unclear (the
 *               service gave no clear answer: it may have sent the money, and
 *               nothing is booked until the attempt is settled), attempt (the
 *               row the refund was written down as), reference (the service's),
 *               asked (minor units sent to the service, above cents where
 *               it gave back less), refunded_total (after this refund) and
 *               stock_put_back (units;
 *               those of a refund that cancels the order are in the
 *               cancellation's answer); a refusal by the
 *               service has the code 'refused' or 'unclear'
 */
function pg_order_refund_send($order_id, array $ask, $log_user = '')
{
    $order_id = (int) $order_id;
    $lock = pg_payment_refund_lock_name($order_id);
    $none = array('unclear' => false, 'reference' => '', 'refunded_total' => 0, 'stock_put_back' => 0);

    if (!pg_payment_refund_locks_take(array($lock), 0)) {
        return array('ok' => false, 'code' => 'refund_busy', 'field' => '',
            'error' => lang('A refund is already being sent for this order. Wait for its answer before sending another.')) + $none;
    }

    try {
        $make = function () use ($order_id, $ask, $none) {
            return pg_order_refund_plan($order_id, $ask) + $none;
        };
        // Given by hand from the till, no service is asked: there is no answer
        // to wait for and no attempt to settle.
        $send = function (array $plan) use ($ask, $log_user) {
            return ($plan['till'] !== null)
                ? pg_order_refund_book($plan, '', array('by' => '', 'user_id' => 0, 'message' => ''), $log_user)
                : pg_order_refund_send_locked($plan, $ask, $log_user);
        };
        $plan = $make();

        if (!$plan['ok']) {
            return $plan;
        }

        return $plan['cards'] ? pg_order_refund_cards_send($plan, $make, $send) : $send($plan);
    } finally {
        pg_payment_refund_locks_release(array($lock));
    }
}

// pg_order_refund_send()'s work once the plan stands and the lock is held.
function pg_order_refund_send_locked(array $plan, array $ask, $log_user)
{
    $order_id = (int) $plan['order']['id'];

    // The order's lines, for a service that refunds per line; a line saved
    // for later was not bought.
    $lines = db_items(
        "SELECT * FROM order_items
         WHERE order_id = '" . $order_id . "'"
         . (waf_table_has_column('order_items', 'saved_for_later') ? " AND saved_for_later = 0" : '') . "
         ORDER BY id ASC");

    // Written down before the service is asked, with what a later answer
    // needs to book it.
    if (pg_refund_attempts_ready()) {
        $plan['attempt'] = pg_refund_attempt_start($plan['order'], $plan['driver'], $plan['cents'], (string) ($ask['source'] ?? 'order'), (int) ($ask['user']['id'] ?? 0), array(
            'lines'          => is_array($plan['by_lines']) ? (array) $plan['by_lines']['quantities'] : array(),
            'source'         => is_array($plan['source']) ? (string) $plan['source']['source'] : '',
            'invoice'        => is_array($plan['source']) ? (int) $plan['source']['invoice_id'] : 0,
            'units'          => $plan['units'],
            'cards'          => array_column($plan['cards'], 'expiration_date', 'id'),
            'tell'           => !empty($ask['mail']['send']),
            'message'        => (string) ($ask['mail']['message'] ?? ''),
            'cancel_booking' => $ask['cancel_booking'] ?? null,
            'put_stock_back' => $plan['put_stock_back'],
        ));

        if ($plan['attempt'] === null) {
            return array('ok' => false, 'code' => 'not_written', 'error' => pg_refund_attempt_unwritten_text()) + $plan;
        }
    }

    $answer = pg_payment_call($plan['driver'], 'refund', array(pg_refund_attempt_order($plan['order'], $plan['attempt']), $plan['cents'], is_array($lines) ? $lines : array()));

    foreach ($answer['log'] as $log_line) {
        log_activity($log_line, $log_user);
    }

    if (!$answer['success']) {
        if (is_array($plan['attempt'])) {
            if ($answer['unclear']) {
                pg_refund_attempt_unclear($plan['attempt'], $answer, $plan['order'], $log_user);
            } else {
                pg_refund_attempt_close($plan['attempt'], 'refused', array('message' => pg_refund_attempt_words($answer)));
            }
        }

        return array('ok' => false, 'code' => $answer['unclear'] ? 'unclear' : 'refused', 'unclear' => (bool) $answer['unclear'], 'error' => (string) $answer['error']) + $plan;
    }

    // The money that went back is what is booked and told; the rest of what
    // was asked for stays refundable, as with lines whose sum was lowered.
    $plan['asked'] = (int) $plan['cents'];
    $plan['cents'] = pg_order_refund_given($plan['asked'], $answer['amount'] ?? null, pg_order_money_step($order_id));

    if (is_array($plan['attempt'])) {
        $plan['attempt'] = pg_refund_attempt_given($plan['attempt'], $plan['cents']);
    }

    return pg_order_refund_book($plan, (string) $answer['refund_reference'], array('by' => '', 'user_id' => 0, 'message' => ''), $log_user);
}

/**
 * Books a refund whose money is back: the order's refunded amount, the row of
 * order_refunds tied to its attempt, and what the refunded lines gave. Under
 * the order's payment refund lock.
 *
 * @param array  $plan      pg_order_refund_plan(), ok
 * @param string $reference the service's id of the refund
 * @param array  $how       by ('' for the refund's own answer, 'service' or
 *                          'person' for an attempt settled later), user_id,
 *                          message
 * @param string $log_user  as for pg_order_refund_send()
 * @return array the plan with reference, refunded_total and cancels; not ok, with the
 *               code unclear, when the money could not be written down: the
 *               attempt then stays open
 */
function pg_order_refund_book(array $plan, $reference, array $how, $log_user = '')
{
    $order_id = (int) $plan['order']['id'];
    $plan['reference'] = (string) $reference;
    $plan['settled'] = (string) $how['by'];
    // A cancellation at this moment takes its steps before these or after
    // them, so each unit's points and access are taken once.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_waiting.php');
    $unlock_rights = pg_order_rights_lock($order_id);
    // Somebody may have cancelled the order while the service was asked.
    $plan['order']['status'] = (string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'");
    // A cancelled order gave everything back already: its money alone is
    // booked, with the lines noted.
    $stays = ((string) $plan['order']['status'] !== 'cancelled');

    // A refund by lines takes those lines' reward points back. The points
    // taken are noted on the refund row, which a later cancellation (a full
    // refund) reads so it does not take them a second time; without the notes
    // column nothing could be noted, so nothing is taken here. The lines given
    // back are noted too (erp_order_refund_lines_note(): the order's own, or
    // the invoice's under its id), so the next refund by lines does not give
    // the same line back again, even before the return invoice is saved; on an
    // invoiced order the order lines are also noted for the points count
    // (pg_credit_points_lines_marker()), so a return of the same lines does
    // not take their points a second time.
    $note = '';
    $points_lines = array();

    if (is_array($plan['by_lines']) && pg_schema_has('order_refunds', 'notes')) {
        $quantities = (array) $plan['by_lines']['quantities'];
        $points_lines = $plan['units'];
        $points = $stays ? pg_credit_points_lines_refunded($order_id, $points_lines) : array('total' => 0);
        pg_order_refund_lines_load();
        $note = trim(trim(pg_credit_points_marker($points['total']) . ' ' . pg_order_refund_cards_marker($plan['cards'] ?? array())) . ' '
            . ((($plan['source']['source'] ?? '') === 'order')
                ? erp_order_refund_lines_note($quantities)
                : trim(erp_order_refund_lines_note($quantities, (int) $plan['source']['invoice_id']) . ' ' . pg_credit_points_lines_marker($points_lines))));
    }

    // The money, its row and the attempt's end are one write: a process that
    // ends in between leaves the attempt open and nothing booked.
    db('START TRANSACTION');

    // Added to the column, then read back: a refund recorded during the call
    // has added its own amount, which the total read above does not hold.
    $written = (db("UPDATE orders SET refunded_amount = " . pg_order_refunded_add_expr($plan['cents']) . ", " . pg_order_touch_sql() . " WHERE id = '" . $order_id . "'") !== false)
        && (db("INSERT INTO order_refunds (order_id, amount_cents, refund_type, transaction_id" . (($note !== '') ? ', notes' : '') . ", created_at)
            VALUES ('" . $order_id . "', '" . (int) $plan['cents'] . "', 'refund', '" . e($plan['reference']) . "'" . (($note !== '') ? ", '" . e($note) . "'" : '') . ", NOW())") !== false);

    if ($written && is_array($plan['attempt'])) {
        $set = array('order_refund_id' => (int) mysqli_insert_id(db::$con), 'reference' => $plan['reference']) + pg_refund_attempt_settled_fields(array('reference' => '') + $how);
        $written = pg_refund_attempt_close($plan['attempt'], pg_refund_attempt_settled_status(true, $how), $set);
    }

    db($written ? 'COMMIT' : 'ROLLBACK');

    if (!$written) {
        $unlock_rights();
    }

    if (!$written && (($plan['till'] ?? null) !== null)) {
        return array('ok' => false, 'code' => 'not_written', 'error' => lang('The refund could not be recorded. Nothing was changed; try again.')) + $plan;
    }

    if (!$written) {
        return array('ok' => false, 'code' => 'unclear', 'unclear' => true, 'error' => trim(lang('The refund was made, but it could not be recorded.') . ' ' . (is_array($plan['attempt']) ? pg_refund_attempt_held_text($plan['order'], $plan['attempt']) : ''))) + $plan;
    }

    $plan['refunded_total'] = (int) db_value("SELECT COALESCE(refunded_amount, 0) FROM orders WHERE id = '" . $order_id . "'");
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_event.php');

    // The ratings, the review request and the delivery survey; read after the
    // refund row above, whose note names the lines.
    pg_review_order_refunded($order_id);

    // What came back is what decides, not what was asked for.
    $plan['cancels'] = pg_order_refund_cancels($plan, true);

    if (!$stays) {
        $unlock_rights();
        pg_refund_attempt_order_paid_back($order_id, $plan['reference']);
        pg_order_refund_announce($order_id, $plan['cents'], $plan['units']);

        return $plan;
    }

    // The refunded lines' event tickets become void and their places come
    // back, as with a refunded return. After the refund row above, whose note
    // makes the cancellation that may follow free only the rest; an amount
    // without lines names no line and frees nothing.
    pg_event_tickets_return_refunded($order_id, $points_lines);

    // And so do the folder access and the membership days they gave, and the
    // gift cards they sold.
    pg_order_refund_rights_back($order_id, $points_lines);
    pg_order_refund_cards_stopped($plan['order'], $plan['cards'] ?? array(), $log_user);
    $unlock_rights();

    // The units that have not left the shop go back on sale; read after the
    // refund row above. A refund that cancels the order leaves them to the
    // cancellation that follows.
    if (($plan['put_stock_back'] !== false) && !$plan['cancels']) {
        $plan['stock_put_back'] = pg_order_refund_stock_back($plan['order'], $points_lines, $log_user);
    }

    // A referral's reward, when what is left of the order no longer counts;
    // read after the refund row above, so it is counted.
    pg_referral_order_refunded($order_id);

    // An address whose rest is not sent any more was delivered with its last
    // arrival.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');
    pg_delivery_told_order($order_id);

    // Before the cancellation a full refund leads to, which tells its own.
    pg_order_refund_announce($order_id, $plan['cents'], $plan['units']);

    return $plan;
}

/**
 * Books an unclear attempt of the order screen or the Site API whose money
 * turned out to have gone out, with the lines it was sent for. Under the
 * order's payment refund lock (pg_refund_attempt_settle()).
 *
 * The money is gone, so a gift card used since holds nothing back: the
 * unused cards of the lines stop.
 *
 * @param array $attempt
 * @param array $order   orders row now
 * @param array $how     pg_refund_attempt_settle()
 * @return array pg_order_refund_book()
 */
function pg_order_refund_attempt_paid(array $attempt, array $order, array $how)
{
    $order_id = (int) $order['id'];
    $details = pg_refund_attempt_details($attempt);
    $plan = array('ok' => true, 'code' => '', 'field' => '', 'error' => '', 'unclear' => false, 'order' => $order, 'cents' => (int) $attempt['amount'],
        'remaining' => pg_order_money_asked($order) - (int) ($order['refunded_amount'] ?? 0) - pg_order_exchanged_away($order), 'paid_back' => pg_order_refund_open($order)['paid_back'], 'driver' => (string) $attempt['payment_service'],
        'elsewhere' => pg_refund_elsewhere($order_id, (int) $attempt['amount']), 'by_lines' => null, 'source' => null, 'cards' => array(),
        'units' => $details['units'], 'put_stock_back' => $details['put_stock_back'], 'attempt' => $attempt, 'reference' => '', 'refunded_total' => 0, 'stock_put_back' => 0);

    if ($details['lines']) {
        // The lines' names, for the buyer's e-mail: only while the order is
        // still read from the document the lines were chosen on.
        $source = pg_order_refund_lines($order_id);
        $same = is_array($source) && ((string) $source['source'] === $details['source']) && ((int) $source['invoice_id'] === $details['invoice']);
        $plan['source'] = array('source' => $details['source'], 'invoice_id' => $details['invoice'], 'lines' => $same ? $source['lines'] : array());
        $plan['by_lines'] = array('error' => '', 'amount' => (int) $attempt['amount'], 'quantities' => $details['lines'], 'lines' => array());
    }

    $make = function () use ($plan, $order_id) {
        $stop = ($plan['units'] && ((string) $plan['order']['status'] !== 'cancelled')) ? pg_order_refund_cards($order_id, $plan['units'], true)['stop'] : array();

        return array('cards' => $stop) + $plan;
    };
    $book = function (array $plan) use ($how) {
        return pg_order_refund_book($plan, (string) $how['reference'], $how, (string) $how['log_user']);
    };
    $plan = $make();

    return $plan['cards'] ? pg_order_refund_cards_send($plan, $make, $book) : $book($plan);
}

/**
 * What follows once the money is back and booked, outside the refund lock:
 * the automatic receipt taken back, the activity line, the cancellation of an
 * order refunded in full, the audit line and the buyer's e-mail.
 *
 * A refund that leaves nothing of the order (cancels of the plan,
 * pg_order_refund_cancels()) cancels it through the store's one
 * cancellation: the canceller, date and reason are recorded, a waiting review
 * request is cancelled, the gift cards the order issued are expired, the
 * customer is mailed and order.cancelled is announced. No void: the money is
 * back already, and the cancellation reads refunded_amount, so it neither
 * voids nor flags the payment (what gift cards paid is still flagged, as on
 * every cancellation). An order another request cancelled meanwhile answers
 * 'already'. The shop's sentence for the buyer goes with the reason, which
 * that e-mail prints.
 *
 * @param array  $done         pg_order_refund_send(), ok
 * @param array  $mail         pg_order_refund_mail_asked()
 * @param int    $user_id      who refunded
 * @param array  $audit_before pg_audit_fetch('orders', …) before the refund
 * @param string $log_user     as for pg_order_refund_send()
 * @param bool|null $cancel_booking whether the booking whose deposit the order
 *                             is goes with a cancellation; null when nobody
 *                             was asked
 * @return array cancelled (process_order_cancellation()'s answer, null when
 *               the refund cancels nothing), told (pg_order_refund_mail_send(),
 *               null when no e-mail of the refund's own was due)
 */
function pg_order_refund_follow(array $done, array $mail, $user_id, array $audit_before, $log_user = '', $cancel_booking = null)
{
    $order = $done['order'];
    $order_id = (int) $order['id'];

    pg_order_auto_receipt_back($order_id);

    $currency = pg_order_amount_currency($order, BASE_CURRENCY_CODE);

    $settled = (string) ($done['settled'] ?? '');

    log_activity((($done['till'] ?? null) !== null) ? pg_order_refund_till_log_text($done) : lang(array(
        'string' => ($settled === 'person')
            ? 'Recorded {var:1} {var:2} as refunded for order #{var:3}: that refund had got no clear answer and staff found that the money went out. Nothing was sent to the payment service.'
            : (($settled === 'service')
                ? 'Recorded {var:1} {var:2} as refunded for order #{var:3}: that refund had got no clear answer and the payment service said later that the money went out. Nothing was sent again.'
                : 'Refunded {var:1} {var:2} for order #{var:3}.'),
        'vars' => array(pg_format_number($done['cents'] / 100, pg_money_decimals($done['cents'] / 100, $currency)), $currency, pg_order_log_number($order)))), $log_user);
    $short = pg_order_refund_short_text($done);

    if ($short !== '') {
        log_activity('#' . pg_order_log_number($order) . ': ' . $short, $log_user);
    }

    pg_refund_elsewhere_log(pg_order_log_number($order), $done['elsewhere'], $log_user);

    $cancelled = null;

    if (!empty($done['cancels'])) {
        // Worded when it is written: in the buyer's language for their e-mail.
        $cancelled = process_order_cancellation($order_id, function () use ($mail) {
            return trim(lang('The full amount was refunded.') . ' ' . $mail['message']);
        }, true, (int) $user_id, false, $done['put_stock_back'] ?? null, null, null, $cancel_booking);
    }

    // Somebody cancelled the order while this refund was on its way: that
    // cancellation may write its refund status only now.
    if (((string) ($order['status'] ?? '') === 'cancelled') || (is_array($cancelled) && ($cancelled['status'] === 'already'))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_settled.php');
        pg_order_cancelled_paid_back($order_id, (string) ($done['reference'] ?? ''));
    }

    // One line for the refund, the cancellation it caused included.
    pg_audit_record('refund', 'orders', $order_id, $audit_before);

    // The buyer is told last, and an e-mail that does not go changes nothing
    // above. One e-mail a refund: none when the cancellation wrote to them, and
    // none when no money went back.
    $told = null;

    if (((int) $done['cents'] > 0) && (pg_order_refund_mail_refusal($order, pg_order_mail_address($order_id)) === '')
        && pg_order_refund_mail_due($mail['send'], is_array($cancelled) ? $cancelled['status'] : null, pg_order_refund_cancel_mails())) {
        $told = pg_order_refund_mail_send($order, $done['cents'],
            is_array($done['by_lines']) ? pg_order_refund_mail_lines($done['source']['lines'], (array) $done['by_lines']['quantities']) : array(),
            $mail['message']);
    }

    return array('cancelled' => $cancelled, 'told' => $told);
}

/**
 * The sentence for a refund whose e-mail did not go. Plain text.
 *
 * @param array $told pg_order_refund_mail_send(), not mailed
 * @return string
 */
function pg_order_refund_told_failure(array $told)
{
    return pg_return_mail_failure_text(lang('The refund was made, but the e-mail to the buyer could not be sent. Tell them another way; do not refund again.'), $told['error']);
}
