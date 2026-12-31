<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Renewal charges whose outcome no row waits for any more
 * (includes/fn/subscription_renewal.php). A charge is written down before it
 * is sent (renewal_sent, includes/fn/subscription_renewal_ask.php) and the
 * note is taken off once its outcome is written. A note that stays behind
 * without the row standing at that charge means that the outcome was never
 * written: a run was cut short after the row had moved and before its order
 * or its event, or the subscription was paused or cancelled while the charge
 * was open. The money may have been taken, so the service is asked, and what
 * is missing is written.
 *
 * Loaded by the daily run alone (pg_subscription_renewals_ask_held()).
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
 * How long a note left behind is asked about.
 *
 * @return int days
 */
function pg_subscription_renewal_left_days()
{
    return 30;
}

/**
 * The query of the notes without an outcome that no held row waits for, after
 * the last subscription read. A row that is due for the noted charge is among
 * them: only its reference tells (pg_subscription_renewal_left_state()).
 * Placeholders: sent before, sent after, the last subscription, how many.
 *
 * @return string
 */
function pg_subscription_renewal_left_sql()
{
    return "SELECT s.id, s.driver, s.card_ref
        FROM subscription_events AS n
        INNER JOIN subscriptions AS s ON s.id = n.subscription_id
        WHERE (n.kind = 'renewal_sent') AND (n.created_at <= ?) AND (n.created_at > ?) AND (s.id > ?)
            AND NOT EXISTS (SELECT 1 FROM subscription_events AS e
                WHERE (e.subscription_id = n.subscription_id) AND (e.id > n.id)
                    AND ((e.kind IN ('renewed', 'renewal_failed'))
                        OR ((s.status IN ('active', 'past_due')) AND (s.next_charge_at = 0)
                            AND (e.kind IN ('confirm_needed', 'renewal_pending', 'renewal_unclear')))))
        ORDER BY s.id ASC
        LIMIT ?";
}

/**
 * What a note stands for beside its row. Pure.
 *
 * @param array|null $row
 * @param array|null $note  the open renewal_sent event
 * @param string[]   $kinds the kinds of the row's events after the note
 * @return string '' nothing to do: no note, its outcome is written, or the row
 *                waits for it; hold (the run was cut after it held the row, so
 *                nothing says what the row waits for); moved (the row went on
 *                or was paused); cancelled (the customer or the shop cancelled
 *                while the charge was open); elsewhere (another service
 *                charges the subscription by now)
 */
function pg_subscription_renewal_left_state($row, $note, array $kinds)
{
    if (!is_array($row) || !is_array($note) || array_intersect(array('renewed', 'renewal_failed'), $kinds)) {
        return '';
    }

    if (in_array((string) $row['status'], array('active', 'past_due'), true)) {
        if ((int) $row['next_charge_at'] === 0) {
            return array_intersect(array('confirm_needed', 'renewal_pending', 'renewal_unclear'), $kinds) ? '' : 'hold';
        }

        if (pg_subscription_renewal_note_is_current($note, $row)) {
            return '';
        }
    }

    if (in_array('card_moved', $kinds, true)) {
        return 'elsewhere';
    }

    // Cancelled later, in a period that charge had paid, the row holds a date
    // after the one the charge was for.
    $parts = pg_subscription_renewal_reference_parts($note['detail']);
    $moved_on = ($parts !== null) && ((int) $row['next_charge_at'] > $parts['next_charge_at']);

    return (in_array('status_cancelled', $kinds, true) && !$moved_on) ? 'cancelled' : 'moved';
}

/**
 * Settles one note left behind, under the renewal lock.
 *
 * @param array $found pg_subscription_renewal_left_sql()'s row
 * @param int   $now
 * @param array $io    pg_subscription_renewal_io()
 * @return string paid, failed, none (nothing was taken), held, unowed (taken
 *                for a cancelled subscription), wait, unanswered, unreached or
 *                skipped
 */
function pg_subscription_renewal_left_row($found, $now, array $io)
{
    $id = (int) $found['id'];

    if (!call_user_func($io['lock'], $id)) {
        return 'skipped';
    }

    $told = array();

    try {
        return pg_subscription_renewal_left_settle($id, $now, $io, $told);
    } finally {
        call_user_func($io['unlock'], $id);

        // With the lock let go: the mail renders a page.
        if ($told !== array()) {
            call_user_func_array($io['mail'], $told);
        }
    }
}

/**
 * pg_subscription_renewal_left_row() inside the lock.
 *
 * @param int   $id
 * @param int   $now
 * @param array $io
 * @param array $told set to the mail's arguments
 * @return string
 */
function pg_subscription_renewal_left_settle($id, $now, array $io, array &$told)
{
    $row = call_user_func($io['read'], $id);
    $note = call_user_func($io['sent_open'], $id);
    $state = pg_subscription_renewal_left_state($row, $note, is_array($note) ? call_user_func($io['left_kinds'], $id, (int) $note['id']) : array());

    if ($state === '') {
        return 'skipped';
    }

    if ($state === 'hold') {
        // The event the run did not come to: the held rows are asked about,
        // and end, by it.
        call_user_func($io['event'], $id, 'renewal_unclear', 0, 0, '');

        return 'held';
    }

    $first = call_user_func($io['first_order'], $row);

    if (($state === 'elsewhere') || !is_array($first) || (pg_subscription_renewal_wait_reason($row, $io) !== '')) {
        return 'unanswered';
    }

    $driver_row = pg_subscription_driver_row($row);
    $driver_row['order'] = $first['order'];
    $driver_row['card_ref'] = isset($io['open']) ? (string) call_user_func($io['open'], $row['card_ref'] ?? '') : (string) ($row['card_ref'] ?? '');
    $answer = pg_subscription_renewal_question($row, $driver_row, $note, $io);
    $outcome = pg_subscription_renewal_asked_outcome($answer, (int) $note['created_at'], $now);

    if (in_array($outcome, array('wait', 'unanswered'), true)) {
        return (($outcome === 'unanswered') && !empty($answer['raw']['unreached'])) ? 'unreached' : $outcome;
    }

    if ($outcome === 'paid') {
        return pg_subscription_renewal_left_paid(array('amount' => (int) $note['amount']) + $row, $first, $answer, $state, $now, $io, $told);
    }

    if ($outcome === 'failed') {
        $error = (string) ($answer['error'] ?? '');
        $event_id = (int) call_user_func($io['event'], $id, 'renewal_failed', 0, 0, $error);

        // A paused or cancelled subscription has no payment for its customer
        // to see to.
        if (in_array((string) $row['status'], array('past_due', 'ended'), true) && ($state === 'moved')) {
            $told = array($id, $event_id, 'renewal_failed', (string) $row['status'], (string) $row['status'], 0, $error);
        }
    }

    pg_subscription_renewal_sent_close($id, $io);

    return ($outcome === 'failed') ? 'failed' : 'none';
}

/**
 * Writes what is missing of a charge that was paid: the renewal order when
 * none holds the payment, and its event. A payment taken for a subscription
 * cancelled meanwhile is told to the staff, as one the service reports is.
 *
 * @param array  $row    the subscriptions row, amount as it was charged
 * @param array  $first
 * @param array  $answer
 * @param string $state
 * @param int    $now
 * @param array  $io
 * @param array  $told
 * @return string paid, unowed or skipped
 */
function pg_subscription_renewal_left_paid($row, $first, $answer, $state, $now, array $io, array &$told)
{
    $id = (int) $row['id'];
    $payment = (string) ($answer['transaction_id'] ?? '');

    if ($state === 'cancelled') {
        call_user_func($io['left_told'], $id, lang(array(
            'string' => 'Subscription {var:1} was cancelled while a payment was open, and {var:2} says that it was taken ({var:3}). No order was written: refund it there if it is not owed.',
            'vars'   => array('#' . $id, pg_subscription_driver_name((string) $row['driver']), $payment),
        )), true);
        pg_subscription_renewal_sent_close($id, $io);

        return 'unowed';
    }

    $order_id = (int) call_user_func($io['left_order'], $payment, (int) $row['user_id']);

    if ($order_id <= 0) {
        // As before a charge: the affiliates' profiles are converted first.
        if ((isset($io['settled']) && !call_user_func($io['settled'])) || (pg_subscription_renewal_figures($row, $first['item']) === null)) {
            return 'skipped';
        }

        $order_id = (int) call_user_func($io['write_order'], $row, $first, $answer, $now);
    }

    if (($order_id > 0) && isset($io['commission'])) {
        call_user_func($io['commission'], $row, $order_id);
    }

    $detail = ($order_id > 0) ? '' : pg_subscription_renewal_order_missing($id, $answer, $io);
    $event_id = (int) call_user_func($io['event'], $id, 'renewed', $order_id, (int) $row['amount'], $detail, $payment);
    pg_subscription_renewal_sent_close($id, $io);
    $told = array($id, $event_id, 'renewed', (string) $row['status'], (string) $row['status'], $order_id, '');

    return 'paid';
}

/**
 * Settles the notes left behind. A service not reached three times in a row
 * is not asked again in this run.
 *
 * @param int   $now
 * @param array $io pg_subscription_renewal_io(); left lists the rows
 * @return array outcome of pg_subscription_renewal_left_row() => count
 */
function pg_subscription_renewals_left_run($now, array $io)
{
    $counts = array();
    $unreached = array();
    $last = 0;

    while ($rows = call_user_func($io['left'], $now, $last, 25)) {
        foreach ($rows as $found) {
            $last = (int) $found['id'];
            $driver = (string) $found['driver'];
            $outcome = (($unreached[$driver] ?? 0) >= 3) ? 'unreached' : pg_subscription_renewal_left_row($found, $now, $io);
            $unreached[$driver] = ($outcome === 'unreached') ? ($unreached[$driver] ?? 0) + 1 : 0;
            $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;

            if (in_array($outcome, array('unanswered', 'unreached'), true)) {
                $note = call_user_func($io['sent_open'], $last);

                if (is_array($note) && (date('Y-m-d', (int) $note['created_at']) < date('Y-m-d', (int) $now))) {
                    call_user_func($io['left_told'], $last, lang(array(
                        'string' => 'Nobody knows whether a renewal payment of subscription {var:1} was taken: {var:2} gives no answer about it and no order holds it. Look for {var:3} on its own screen.',
                        'vars'   => array('#' . $last, pg_subscription_driver_name($driver), (string) $note['detail']),
                    )), false);
                }
            }
        }
    }

    return $counts;
}

/**
 * The part of pg_subscription_renewal_io() this file uses.
 *
 * @return array
 */
function pg_subscription_renewal_left_io()
{
    return array(
        'left_kinds' => function ($id, $note_id) {
            return array_column((array) db_items("SELECT kind FROM subscription_events
                WHERE (subscription_id = '" . e((int) $id) . "') AND (id > '" . e((int) $note_id) . "')"), 'kind');
        },
        // An order keeps the first 50 characters of its payment's number.
        'left_order' => function ($payment, $user_id) {
            return ((string) $payment === '') ? 0 : (int) db_value("SELECT id FROM orders
                WHERE (transaction_id = '" . e(mb_substr((string) $payment, 0, 50)) . "') AND (user_id = '" . e((int) $user_id) . "') AND (status != 'incomplete')
                ORDER BY id DESC LIMIT 1");
        },
        // One nobody answers about is told at every run: the Site Log keeps it
        // only where the alerts are switched off.
        'left_told' => function ($id, $line, $once) {
            pg_ops_alert('renewals_waiting', $line, ($once ? 'unowed:' : 'left:') . (int) $id, (int) $id);

            if ($once || !pg_ops_alerts_enabled()) {
                log_activity($line, 'SYSTEM');
            }
        },
    );
}
