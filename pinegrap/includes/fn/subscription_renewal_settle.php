<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A held renewal settled by the staff on the Subscriptions screen
 * (view_subscriptions.php). The first move asks the payment service about the
 * charge and writes what it says, as the daily run does
 * (includes/fn/subscription_renewal_ask.php). Only while the service gives no
 * clear answer, or cannot be asked, may a person say what they saw on the
 * service's own screen: that the money arrived, under the payment's number, or
 * that none was taken.
 *
 * A row is written by the functions the service's own message uses, under the
 * renewal's lock, so the message and a person never both write one charge.
 *
 * The history keeps each move as a subscription_events row: staff_check,
 * staff_check_unclear (no clear answer), staff_paid and staff_unpaid. The
 * detail names the person and the payment. staff_paid is written first and
 * claims the number (remote_event_id), so no second renewal can take it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   Pure rules
   --------------------------------------------------------------------------- */

/**
 * Whether a person may settle a renewal: whoever may refund an order
 * (view_order.php, validate_ecommerce_access()).
 *
 * @param array $user validate_user()'s answer
 * @return bool
 */
function pg_subscription_settle_allowed($user)
{
    return ((int) ($user['role'] ?? 3) < 3) || !empty($user['manage_ecommerce']);
}

/**
 * The moves of this file, as the form posts them.
 *
 * @return string[]
 */
function pg_subscription_settle_actions()
{
    return array('settle_check', 'settle_paid', 'settle_unpaid');
}

/**
 * What a held row waits for, and which moves it has.
 *
 * @param array|null $row     the subscriptions row
 * @param array      $events  its events, newest first (id, kind, amount,
 *                            detail, created_at)
 * @param bool       $can_ask whether the driver can ask about a charge
 * @return array|null null when the row is not held; else hold_id, kind (the
 *                    event that held it), held_at, reference ('' for a charge
 *                    sent without one), asked_at (the staff's last question
 *                    without a clear answer, 0 for none) and by_hand (whether a
 *                    person may say what became of the money)
 */
function pg_subscription_settle_state($row, array $events, $can_ask)
{
    if (!pg_subscription_renewal_is_held($row, (string) ($row['driver'] ?? ''))) {
        return null;
    }

    $state = null;
    $asked_at = 0;
    $asked = false;
    $reference = '';

    foreach ($events as $event) {
        $kind = (string) $event['kind'];

        if (($kind === 'renewal_sent') && ($reference === '')) {
            $reference = (string) $event['detail'];
        } elseif (in_array($kind, array('staff_check', 'staff_check_unclear'), true) && !$asked && ($state === null)) {
            $asked = true;
            $asked_at = ($kind === 'staff_check_unclear') ? (int) $event['created_at'] : 0;
        } elseif (in_array($kind, array('confirm_needed', 'renewal_pending', 'renewal_unclear'), true) && ($state === null)) {
            $state = array('hold_id' => (int) $event['id'], 'kind' => $kind, 'held_at' => (int) $event['created_at']);
        }
    }

    return ($state === null) ? null : $state + array(
        'reference' => $reference,
        'asked_at'  => $asked_at,
        'by_hand'   => ($asked_at > 0) || !$can_ask,
    );
}

/**
 * A payment's number as the staff typed it.
 *
 * @param mixed $number
 * @return string '' when it cannot be one
 */
function pg_subscription_settle_number($number)
{
    $number = is_scalar($number) ? trim((string) $number) : '';

    return (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:\/-]{0,89}$/D', $number) === 1) ? $number : '';
}

/**
 * The history's line of a move: the person, then the payment.
 *
 * @param array  $user
 * @param string $number the payment's number or the charge's reference
 * @return string at most 255 characters
 */
function pg_subscription_settle_detail($user, $number)
{
    $name = trim((string) ($user['username'] ?? ''));
    $name = ($name !== '') ? $name : trim((string) ($user['email_address'] ?? ''));

    return pg_subscription_operator_detail(array('username' => mb_substr($name, 0, 100)) + $user) . (((string) $number !== '') ? '; ' . $number : '');
}

/**
 * Why a payment does not pay a renewal, in words.
 *
 * @param array  $raw    the driver's raw.misfit, found and expected
 * @param string $number
 * @return string
 */
function pg_subscription_settle_misfit($raw, $number)
{
    $money = function ($name) use ($raw) {
        $sum = (isset($raw[$name]) && is_array($raw[$name])) ? array_values($raw[$name]) : array();

        return trim(pg_format_number((int) ($sum[0] ?? 0) / 100, 2) . ' ' . (string) ($sum[1] ?? ''));
    };

    switch ((string) ($raw['misfit'] ?? '')) {
        case 'unknown':
            return lang(array('string' => 'The payment service has no payment with the number {var:1}. Nothing was written.', 'vars' => array($number)));

        case 'customer':
            return lang(array('string' => 'The customer does not fit: payment {var:1} is not for this subscription. Nothing was written.', 'vars' => array($number)));

        case 'currency':
            return lang(array('string' => 'The currency does not fit: payment {var:1} is {var:2}, this renewal {var:3}. Nothing was written.', 'vars' => array($number, $money('found'), $money('expected'))));

        case 'amount':
            return lang(array('string' => 'The amount does not fit: payment {var:1} is {var:2}, this renewal {var:3}. Nothing was written.', 'vars' => array($number, $money('found'), $money('expected'))));

        case 'status':
            return lang(array('string' => 'The payment service does not say that payment {var:1} was paid. Nothing was written.', 'vars' => array($number)));

        case 'refunded':
            return lang(array('string' => 'Payment {var:1} was given back, so it does not pay this renewal. Nothing was written.', 'vars' => array($number)));
    }

    return lang(array('string' => 'The payment service did not answer about payment {var:1}. Nothing was written: try again later.', 'vars' => array($number)));
}

/* ---------------------------------------------------------------------------
   The moves
   --------------------------------------------------------------------------- */

/**
 * Makes one of the staff's moves on a held row.
 *
 * @param array      $user   validate_user()'s answer
 * @param int        $id     the subscription
 * @param string     $action pg_subscription_settle_actions()
 * @param mixed      $number the payment's number (settle_paid)
 * @param int        $now
 * @param array|null $io     pg_subscription_settle_io(); stand-ins for tests
 * @return array result: paid, failed, none, early, wait, confirm, unanswered,
 *               refused or number (the number is refused); text: what to say
 */
function pg_subscription_settle_action($user, $id, $action, $number, $now, $io = null)
{
    $io = is_array($io) ? $io : pg_subscription_settle_io();
    $id = (int) $id;
    $refused = function ($text) {
        return array('result' => 'refused', 'text' => $text);
    };

    if (!pg_subscription_settle_allowed($user)) {
        return $refused(lang('Only those who may refund an order can settle a renewal.'));
    }

    $row = call_user_func($io['read'], $id);
    $state = pg_subscription_settle_state($row, call_user_func($io['events'], $id), call_user_func($io['can'], (string) ($row['driver'] ?? ''), 'renewal_result'));

    if ($state === null) {
        return $refused(lang('This renewal no longer waits for an answer. Its history says what became of it.'));
    }

    if ((string) $action === 'settle_check') {
        return pg_subscription_settle_check($user, $row, $state, $now, $io);
    }

    if (!$state['by_hand']) {
        return $refused(lang('Ask the payment service first. Only when it gives no clear answer can it be settled by hand.'));
    }

    return ((string) $action === 'settle_paid')
        ? pg_subscription_settle_paid($user, $row, $state, $number, $now, $io)
        : pg_subscription_settle_unpaid($user, $row, $state, $now, $io);
}

/**
 * Asks the service about the charge a row waits for; a clear answer is written
 * by the daily run's own function. A row that already waits for the customer's
 * confirmation is not told again when the service still waits for it.
 *
 * @param array $user
 * @param array $row
 * @param array $state
 * @param int   $now
 * @param array $io
 * @return array as pg_subscription_settle_action()
 */
function pg_subscription_settle_check($user, $row, $state, $now, array $io)
{
    $id = (int) $row['id'];
    $ask = $io['ask'];
    $said = null;
    $io['ask'] = function ($driver, $driver_row, $sent) use ($ask, $state, &$said) {
        $said = call_user_func($ask, $driver, $driver_row, $sent);

        return (($state['kind'] === 'confirm_needed') && (pg_subscription_renewal_outcome($said) === 'confirm')) ? array('status' => 'pending') + $said : $said;
    };

    $found = array('id' => $id, 'driver' => $row['driver'], 'card_ref' => $row['card_ref'], 'kind' => $state['kind'], 'held_at' => $state['held_at']);
    $outcome = pg_subscription_renewal_ask_row($found, $now, $io);

    if ($outcome === 'skipped') {
        return array('result' => 'refused', 'text' => lang('This renewal is being settled at this moment, or was settled meanwhile. Look at it again.'));
    }

    if (($outcome === 'wait') && (pg_subscription_renewal_outcome($said) === 'confirm')) {
        $outcome = 'confirm';
    } elseif (($outcome === 'unanswered') && is_array($said) && !empty($said['success']) && (($said['status'] ?? '') === 'none')) {
        $outcome = 'early';
    } elseif ($outcome === 'unreached') {
        $outcome = 'unanswered';
    }

    $payment = is_array($said) ? (string) ($said['transaction_id'] ?? '') : '';
    pg_subscription_settle_note($user, $id, ($outcome === 'unanswered') ? 'staff_check_unclear' : 'staff_check', ($payment !== '') ? $payment : $state['reference'], $io);

    $texts = array(
        'paid'       => lang('The payment service says that the money was taken. The renewal order was written.'),
        'failed'     => lang('The payment service says that the payment was refused. It counts as a failed payment.'),
        'none'       => lang('The payment service has no such charge: no money was taken. The card is charged again with the next daily run.'),
        'early'      => lang(array('string' => 'The payment service has no such charge yet, and it was sent only a short while ago. Ask again in {var:1} minutes.', 'vars' => array(max(1, (int) ceil(($state['held_at'] + pg_subscription_renewal_ask_wait() - $now) / 60))))),
        'wait'       => lang('The payment service is still working on this payment. Nothing was changed.'),
        'confirm'    => lang('The customer still has to confirm this payment at their bank. Nothing was charged.'),
        'unanswered' => ($said === null)
            ? lang('The payment service could not be asked: its keys, the stored card or the first order cannot be read on this site.')
            : lang('The payment service gave no clear answer. Look at the payment on its own screen, then say here what you saw.'),
    );

    return array('result' => $outcome, 'text' => $texts[$outcome]);
}

/**
 * The row as the renewal's lock shows it, given to the writer only while it is
 * still held by the same charge as before the lock.
 *
 * @param array    $state pg_subscription_settle_state()
 * @param array    $io
 * @param callable $last  function ($row): '' to go on, or why not
 * @param string   $why   set to the reason nothing was written
 * @return callable the writer's read
 */
function pg_subscription_settle_read($state, array $io, $last, &$why)
{
    return function ($id) use ($state, $io, $last, &$why) {
        $row = call_user_func($io['read'], $id);
        $still = pg_subscription_settle_state($row, call_user_func($io['events'], $id), true);
        $why = (($still !== null) && ($still['hold_id'] === $state['hold_id'])) ? (string) call_user_func($last, $row) : 'meanwhile';

        return ($why === '') ? $row : null;
    };
}

/**
 * "The money arrived": written as the service's paid message, under the number
 * the staff read at the service. Where the driver can look the number up, the
 * payment must fit first.
 *
 * @param array $user
 * @param array $row
 * @param array $state
 * @param mixed $number
 * @param int   $now
 * @param array $io
 * @return array as pg_subscription_settle_action()
 */
function pg_subscription_settle_paid($user, $row, $state, $number, $now, array $io)
{
    $id = (int) $row['id'];
    $driver = (string) $row['driver'];
    $typed = pg_subscription_settle_number($number);

    if ($typed === '') {
        return array('result' => 'number', 'text' => lang('Enter the number the payment has at the payment service.'));
    }

    $answer = array('success' => true, 'status' => 'paid', 'transaction_id' => $typed, 'amount' => (int) $row['amount'], 'raw' => array());

    if (call_user_func($io['can'], $driver, 'renewal_payment')) {
        $driver_row = pg_subscription_driver_row($row);
        $driver_row['card_ref'] = (string) call_user_func($io['open'], $row['card_ref'] ?? '');
        $answer = call_user_func($io['payment'], $driver, $driver_row, $typed);

        if (empty($answer['success'])) {
            return array('result' => 'number', 'text' => pg_subscription_settle_misfit($answer['raw'] ?? array(), $typed));
        }
    }

    $payment = (string) $answer['transaction_id'];
    $answer['raw'] = array('asked' => true) + $answer['raw'];
    $why = '';
    $claim = 0;
    $writer = array('read' => pg_subscription_settle_read($state, $io, function ($row) use ($io, $user, $id, $payment, &$claim) {
        if (call_user_func($io['number_held'], $payment)) {
            return 'number';
        }

        $claim = (int) pg_subscription_settle_note($user, $id, 'staff_paid', $payment, $io, 'staff:' . $payment);

        return ($claim > 0) ? '' : 'number';
    }, $why)) + $io;
    $written = pg_subscription_renewal_confirmed($driver, $id, $answer, $now, $writer);

    if ($written === 'paid') {
        return array('result' => 'paid', 'text' => lang('The renewal was recorded as paid and its order was written.'));
    }

    if ($claim > 0) {
        call_user_func($io['event_delete'], $claim);
    }

    if ($why === 'number') {
        return array('result' => 'number', 'text' => lang(array('string' => 'Payment {var:1} already belongs to another order or renewal. Nothing was written.', 'vars' => array($payment))));
    }

    return array('result' => 'refused', 'text' => ($written === 'refused')
        ? lang('The renewal order cannot be written: the subscription\'s first order or its line is missing. Nothing was written.')
        : lang('This renewal is being settled at this moment, or was settled meanwhile. Look at it again.'));
}

/**
 * "No money was taken": written as the service's refusal, so the row goes on
 * the retry days.
 *
 * @param array $user
 * @param array $row
 * @param array $state
 * @param int   $now
 * @param array $io
 * @return array as pg_subscription_settle_action()
 */
function pg_subscription_settle_unpaid($user, $row, $state, $now, array $io)
{
    $why = '';
    $writer = array('read' => pg_subscription_settle_read($state, $io, function ($row) {
        return '';
    }, $why)) + $io;
    $answer = array('success' => false, 'charge' => 'refused', 'error' => lang('No money was taken.'), 'raw' => array('asked' => true));

    if (pg_subscription_renewal_held_failed((string) $row['driver'], (int) $row['id'], $answer, $now, $writer) !== 'failed') {
        return array('result' => 'refused', 'text' => lang('This renewal is being settled at this moment, or was settled meanwhile. Look at it again.'));
    }

    pg_subscription_settle_note($user, (int) $row['id'], 'staff_unpaid', $state['reference'], $io);

    return array('result' => 'failed', 'text' => lang('The renewal was recorded as a failed payment.'));
}

/**
 * Writes a move to the history and to the Site Log.
 *
 * @param array  $user
 * @param int    $id
 * @param string $kind   staff_*
 * @param string $number the payment's number or the charge's reference
 * @param array  $io
 * @param string $remote the event's unique name, '' for none
 * @return int the event, 0 when it was not written
 */
function pg_subscription_settle_note($user, $id, $kind, $number, array $io, $remote = '')
{
    $event = (int) call_user_func($io['event'], (int) $id, $kind, 0, 0, pg_subscription_settle_detail($user, $number), $remote);

    if ($event > 0) {
        $button = ($kind === 'staff_paid') ? pg_log_lang(array('string' => 'The money arrived'))
            : (($kind === 'staff_unpaid') ? pg_log_lang(array('string' => 'No money was taken')) : pg_log_lang(array('string' => 'Check with the payment service')));
        call_user_func($io['audit'], pg_log_lang(array(
            'string' => 'Held renewal of subscription {var:1}: {var:2} pressed "{var:3}" (payment {var:4}).',
            'vars'   => array((int) $id, trim((string) ($user['username'] ?? '')) . ' (#' . (int) ($user['id'] ?? 0) . ')',
                $button, ((string) $number !== '') ? $number : '-'),
        )));
    }

    return $event;
}

/* ---------------------------------------------------------------------------
   Database
   --------------------------------------------------------------------------- */

/**
 * pg_subscription_renewal_io() with what this file adds.
 *
 * @return array
 */
function pg_subscription_settle_io()
{
    return array(
        'events' => 'pg_subscription_settle_events',
        'can' => 'pg_payment_can',
        'payment' => function ($driver, $driver_row, $number) {
            return pg_payment_call((string) $driver, 'renewal_payment', array($driver_row, $number));
        },
        // An order keeps the first 50 characters of its payment's number.
        'number_held' => function ($number) {
            return ((int) db_value("SELECT COUNT(*) FROM orders WHERE transaction_id = '" . e(mb_substr($number, 0, 50)) . "'") > 0)
                || ((int) db_value("SELECT COUNT(*) FROM subscription_events WHERE remote_event_id = '" . e($number) . "'") > 0);
        },
        'event_delete' => function ($event_id) {
            db_q("DELETE FROM subscription_events WHERE id = ?", array((int) $event_id));
        },
        'audit' => function ($message) {
            log_activity($message);
        },
    ) + pg_subscription_renewal_io();
}

/**
 * The events pg_subscription_settle_state() reads, newest first.
 *
 * @param int $id
 * @return array
 */
function pg_subscription_settle_events($id)
{
    return (array) db_items("SELECT id, kind, amount, detail, created_at FROM subscription_events
        WHERE (subscription_id = '" . e((int) $id) . "')
            AND (kind IN ('confirm_needed', 'renewal_pending', 'renewal_unclear', 'renewal_sent', 'staff_check', 'staff_check_unclear'))
        ORDER BY id DESC LIMIT 50");
}

/* ---------------------------------------------------------------------------
   The screen
   --------------------------------------------------------------------------- */

/**
 * The customer's part of a confirmation: which mails go out.
 *
 * @param string[] $mails their names; empty for none
 * @param bool     $maybe a flow may mail them as well, which is not promised
 *                        and not denied either
 * @return string '' when nothing is known
 */
function pg_subscription_settle_mail_line(array $mails, $maybe = false)
{
    if ($mails) {
        return lang(array('string' => 'The customer gets by e-mail: {var:1}.', 'vars' => array(implode(', ', $mails))));
    }

    return $maybe ? '' : lang('The customer gets no e-mail.');
}

/**
 * The live flows that mail the customer of the events the two moves announce.
 *
 * @return array event => 'sure' for a flow that mails at every run, 'maybe'
 *               for one that may (pg_event_flow_mails()); none for no flow
 */
function pg_subscription_settle_flows()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

    $flows = array();

    foreach (array('subscription.renewed', 'subscription.failed') as $event) {
        if (pg_event_flow_mails($event)) {
            $flows[$event] = pg_event_flow_mails($event, true) ? 'sure' : 'maybe';
        }
    }

    return $flows;
}

/**
 * What each of the two moves does, said before it is made.
 *
 * @param array $row      the subscriptions row
 * @param array $item     the first order's line
 * @param int   $left     pg_subscription_renewal_payments_left()
 * @param int   $now
 * @param bool  $receipt  the checkout mails the order's receipt
 * @param array $profiles the actions of the campaign profiles that are on
 * @param callable $date  timestamp => text
 * @param array $flows    pg_subscription_settle_flows()
 * @return array paid, unpaid
 */
function pg_subscription_settle_consequences($row, $item, $left, $now, $receipt, array $profiles, $date, array $flows = array())
{
    $names = array(
        'subscription_renewed'   => lang('Subscription Renewed'),
        'subscription_failed'    => lang('Subscription Payment Failed'),
        'subscription_cancelled' => lang('Subscription Cancelled'),
    );
    $mail = function ($event, $plan, array $mails) use ($row, $profiles, $names, $flows) {
        $before = (string) $row['status'];
        $after = pg_subscription_renewal_status_after($row, $plan);
        $action = pg_subscription_mail_action($event, $before, $after);
        $flow = $flows[pg_subscription_webhook_event($event, $before, $after)] ?? '';

        // No flow starts on the end a last failed charge brings. One that
        // starts on the failure hears of it, but its e-mail is about a charge
        // that is tried again, so nothing is promised of it.
        if (($event === 'renewal_failed') && ($action !== 'subscription_failed') && ($flow === 'sure')) {
            $flow = 'maybe';
        }

        if (in_array($action, $profiles, true) || ($flow === 'sure')) {
            $mails[] = $names[$action];
        }

        $line = pg_subscription_settle_mail_line($mails, $flow === 'maybe');

        return ($line !== '') ? ' ' . $line : '';
    };

    $paid = pg_subscription_renewal_plan($row, 'paid', array(), $now, $item, ($left === 0) || ($left === 1));
    $unpaid = pg_subscription_renewal_plan($row, 'failed', array(), $now, $item);

    return array(
        'paid' => (($paid['status'] === 'ended')
            ? lang('The renewal order is written as paid. It was the last payment, so the subscription ends.')
            : lang(array('string' => 'The renewal order is written as paid, and the next charge is on {var:1}.', 'vars' => array(call_user_func($date, $paid['fields']['next_charge_at'])))))
            . $mail('renewed', $paid, $receipt ? array(lang('Order Receipt')) : array()),
        'unpaid' => (($unpaid['status'] === 'ended')
            ? lang('It counts as a failed payment. It was the last try, so the subscription ends.')
            : lang(array('string' => 'It counts as a failed payment: the card is charged again on {var:1}.', 'vars' => array(call_user_func($date, $unpaid['fields']['next_charge_at'])))))
            . $mail('renewal_failed', $unpaid, array()),
    );
}

/**
 * The card of a held row on its page: what is known, then the moves.
 *
 * @param array $row        the subscriptions row
 * @param array $state      pg_subscription_settle_state()
 * @param bool  $can_ask
 * @param bool  $allowed    pg_subscription_settle_allowed()
 * @param array $says       pg_subscription_settle_consequences()
 * @param string|null $refused the number as typed when it was refused: the
 *                             dialog opens again, and the panel shows the
 *                             error under its field
 * @param string $token     get_token_field()
 * @param callable $date    timestamp => text
 * @return string HTML
 */
function pg_subscription_settle_card($row, $state, $can_ask, $allowed, array $says, $refused, $token, $date)
{
    $id = (int) $row['id'];
    $service = pg_subscription_driver_name($row['driver']);
    $lines = array(lang(array('string' => 'Asked for on {var:1}. Without an answer the subscription ends on {var:2}.', 'vars' => array(
        call_user_func($date, $state['held_at']), call_user_func($date, $state['held_at'] + pg_subscription_renewal_hold_days() * 86400)))));

    if ($state['reference'] !== '') {
        $lines[] = lang(array('string' => 'The charge was sent to {var:1} as {var:2}.', 'vars' => array($service, $state['reference'])));
    }

    if (!$can_ask) {
        $lines[] = lang(array('string' => '{var:1} cannot be asked about one payment. Look at it on its own screen, then say here what you saw.', 'vars' => array($service)));
    } elseif ($state['asked_at'] > 0) {
        $lines[] = lang(array('string' => '{var:1} was asked on {var:2} and gave no clear answer. Look at the payment on its own screen, then say here what you saw.', 'vars' => array($service, call_user_func($date, $state['asked_at']))));
    }

    $output_lines = '';

    foreach ($lines as $line) {
        $output_lines .= '
                    <p class="small fg-secondary text-break mb-3">' . h($line) . '</p>';
    }

    $form = function ($action, $button) use ($id, $token) {
        return '
                        <form action="view_subscriptions.php?id=' . $id . h(pg_subscription_send_to_query()) . '" method="post" class="d-inline-block disable_shortcut">
                            ' . $token . '
                            <input type="hidden" name="id" value="' . $id . '">
                            <input type="hidden" name="action" value="' . $action . '">
                            ' . $button . '
                        </form>';
    };
    $buttons = '';
    $dialog = '';

    if ($allowed && $can_ask) {
        $buttons .= $form('settle_check', '<button type="submit" class="pg-button pg-button-fill"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . h(lang('Check with the payment service')) . '</button>');
    }

    if ($allowed && $state['by_hand']) {
        $wrong = ($refused !== null);
        $buttons .= '
                        <button type="button" class="pg-button pg-button-quiet" data-bs-toggle="dialog" data-bs-target="#settle_paid_dialog"><i class="bi bi-check-circle" aria-hidden="true"></i>' . h(lang('The money arrived')) . '</button>'
            . $form('settle_unpaid', '<button type="submit" class="pg-button pg-button-quiet" data-confirm-content="' . h($says['unpaid']) . '"><i class="bi bi-x-circle" aria-hidden="true"></i>' . h(lang('No money was taken')) . '</button>');
        $dialog = '
            <dialog class="dialog" id="settle_paid_dialog" aria-labelledby="settle_paid_title" data-pg-question' . ($wrong ? ' data-reopen="1"' : '') . '>
                <form action="view_subscriptions.php?id=' . $id . h(pg_subscription_send_to_query()) . '" method="post" class="d-contents disable_shortcut">
                    ' . $token . '
                    <input type="hidden" name="id" value="' . $id . '">
                    <input type="hidden" name="action" value="settle_paid">
                    <div class="dialog-header">
                        <h5 class="dialog-title" id="settle_paid_title">' . h(lang('The money arrived')) . '</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                    </div>
                    <div class="dialog-body">
                        <p>' . h($says['paid']) . '</p>
                        <label class="form-label" for="payment_number">' . h(lang(array('string' => 'The payment\'s number at {var:1}', 'vars' => array($service)))) . '</label>
                        <input type="text" class="form-control' . ($wrong ? ' is-invalid' : '') . '" id="payment_number" name="payment_number" value="' . h((string) $refused) . '" maxlength="90" autocomplete="off" autocapitalize="off" spellcheck="false" required autofocus' . ($wrong ? ' aria-invalid="true"' : '') . '>
                    </div>
                    <div class="dialog-footer">
                        <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
                        <button type="submit" class="pg-button pg-button-fill"><i class="bi bi-check-circle" aria-hidden="true"></i>' . h(lang('Record as paid')) . '</button>
                    </div>
                </form>
            </dialog>' . ($wrong ? '
            <script>
            window.addEventListener("load", function () {
                var toggle = document.querySelector("[data-bs-target=\'#settle_paid_dialog\']");
                if (toggle) { toggle.click(); }
            });
            </script>' : '');
    }

    return '
            <div class="card pg-card my-7" id="held_renewal">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Renewal payment not settled')) . '</h2>
                <div class="card-body">
                    <p class="mb-3">' . h(($state['kind'] === 'confirm_needed')
                        ? lang('The customer has not confirmed this payment at their bank yet.')
                        : lang('The payment service has not said whether the money was taken.')) . '</p>' . $output_lines . (($buttons !== '') ? '
                    <div class="d-flex flex-wrap gap-3 mt-5">' . $buttons . '
                    </div>' : (!$allowed ? '
                    <p class="small fg-secondary mb-0">' . h(lang('Only those who may refund an order can settle a renewal.')) . '</p>' : '')) . '
                </div>
            </div>' . $dialog;
}

/**
 * The held row's card on view_subscriptions.php, '' for a row that is not held.
 *
 * @param array $user
 * @param int   $id
 * @param string|null $refused a refused number as typed
 * @return string HTML
 */
function pg_subscription_settle_html($user, $id, $refused)
{
    $row = db_item("SELECT * FROM subscriptions WHERE id = '" . e((int) $id) . "'");
    $can_ask = $row && pg_payment_can((string) $row['driver'], 'renewal_result');
    $state = $row ? pg_subscription_settle_state($row, pg_subscription_settle_events($id), $can_ask) : null;

    if ($state === null) {
        return '';
    }

    $date = function ($time) {
        return (string) get_absolute_time(array('timestamp' => (int) $time, 'type' => 'date', 'format' => 'plain_text'));
    };
    $says = array('paid' => '', 'unpaid' => '');

    if ($state['by_hand']) {
        $first = pg_subscription_renewal_first_order($row);
        $item = $first ? $first['item'] : array();
        $renewed = (int) db_value("SELECT COUNT(*) FROM subscription_events WHERE (subscription_id = '" . e((int) $id) . "') AND (kind = 'renewed')");
        $settings = pg_order_payment_page_settings(pg_order_checkout_page_row($first ? ($first['order']['checkout_page_id'] ?? 0) : 0));
        $profiles = array_column((array) db_items("SELECT DISTINCT action FROM email_campaign_profiles
            WHERE (enabled = 1) AND (action IN ('subscription_renewed', 'subscription_failed', 'subscription_cancelled'))"), 'action');
        $says = pg_subscription_settle_consequences($row, $item, pg_subscription_renewal_payments_left($row, $item, $renewed), time(), !empty($settings['receipt']['email']), $profiles, $date, pg_subscription_settle_flows());
    }

    return pg_subscription_settle_card($row, $state, $can_ask, pg_subscription_settle_allowed($user), $says, $refused, get_token_field(), $date);
}
