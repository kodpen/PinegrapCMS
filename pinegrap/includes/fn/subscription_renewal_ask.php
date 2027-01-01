<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What became of a renewal's charge (includes/fn/subscription_renewal.php):
 * the charge is written down before it is sent, the payment service is asked
 * about one whose answer never came, and a renewal that was never sent waits.
 *
 * The note is a subscription_events row of the kind renewal_sent, whose detail
 * is the charge's reference. It is there only while the outcome is open:
 * taken off with a paid or refused charge and with one that was not sent, kept
 * with a held one. So a note of the attempt a row is due for means that a run
 * was cut short after the charge may have gone out.
 *
 * The reference names the subscription, the date and the try of the charge and
 * the first order; a repeat of the same attempt carries the same one. The
 * service gets it with the charge (its idempotency key where it takes one) and
 * is asked by it.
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
 * The name of one attempt at a renewal.
 *
 * @param array $row   the subscriptions row (id, next_charge_at, retry_count)
 * @param array $order the first order (reference_code)
 * @return string
 */
function pg_subscription_renewal_reference($row, $order)
{
    $id = (int) ($row['id'] ?? 0);

    return 'renewal-' . $id . '-' . (int) ($row['next_charge_at'] ?? 0) . '-' . (int) ($row['retry_count'] ?? 0)
        . '-' . substr(sha1($id . '|' . (string) ($order['reference_code'] ?? '')), 0, 12);
}

/**
 * The date and the try a reference names.
 *
 * @param mixed $reference
 * @return array|null id, next_charge_at, retry_count; null when it is none
 */
function pg_subscription_renewal_reference_parts($reference)
{
    if (preg_match('/^renewal-([1-9][0-9]*)-([1-9][0-9]*)-([0-9]+)-[0-9a-f]{12}$/D', is_scalar($reference) ? (string) $reference : '', $match) !== 1) {
        return null;
    }

    return array('id' => (int) $match[1], 'next_charge_at' => (int) $match[2], 'retry_count' => (int) $match[3]);
}

/**
 * Whether a note is about the attempt a due row stands at. One of an earlier
 * attempt was left by a run that ended between the row's move and the note's
 * removal: its outcome is known.
 *
 * @param array|null $open the note (detail)
 * @param array      $row  the subscriptions row
 * @return bool
 */
function pg_subscription_renewal_note_is_current($open, $row)
{
    $parts = is_array($open) ? pg_subscription_renewal_reference_parts($open['detail'] ?? '') : null;

    return ($parts !== null)
        && ($parts['next_charge_at'] === (int) ($row['next_charge_at'] ?? 0))
        && ($parts['retry_count'] === (int) ($row['retry_count'] ?? 0));
}

/**
 * How long after a charge was sent the service's "no such charge" is taken:
 * by then the request that carried it can no longer be under way.
 *
 * @return int seconds
 */
function pg_subscription_renewal_ask_wait()
{
    return 35 * 60;
}

/**
 * What an answer to the question about a charge means for a held row.
 *
 * @param array $answer pg_payment_answer() of renewal_result()
 * @param int   $sent_at when the charge was sent
 * @param int   $now
 * @return string paid, failed, confirm, wait (the service still works on it),
 *                none (it has no such charge) or unanswered
 */
function pg_subscription_renewal_asked_outcome($answer, $sent_at, $now)
{
    if (is_array($answer) && !empty($answer['success']) && (($answer['status'] ?? '') === 'none')) {
        return ((int) $now - (int) $sent_at >= pg_subscription_renewal_ask_wait()) ? 'none' : 'unanswered';
    }

    $outcome = pg_subscription_renewal_outcome($answer);

    return array('paid' => 'paid', 'failed' => 'failed', 'confirm' => 'confirm', 'pending' => 'wait')[$outcome] ?? 'unanswered';
}

/**
 * Whether a charge was sent and nothing at all came back: the driver's code
 * for a service it did not hear from. A service that answers with an error of
 * its own is there. Pure.
 *
 * @param array $answer pg_payment_answer() of charge_renewal()
 * @return bool
 */
function pg_subscription_renewal_silent($answer)
{
    $code = (is_array($answer) && is_scalar($answer['raw']['code'] ?? null)) ? (string) $answer['raw']['code'] : '';

    return (pg_subscription_renewal_outcome($answer) === 'unclear') && (($code === 'unreached') || (strpos($code, 'curl_') === 0));
}

/**
 * Which charge an answer is about. A renewal message is taken only for the
 * subscription it belongs to: it carries the reference of the charge and the
 * first order's own. A message about a charge sent without them, before the
 * update, is known by the subscription's number as it was then.
 *
 * @param array      $answer notify()'s, or the service's answer to a question
 *                           (raw.asked)
 * @param array|null $row    the subscriptions row
 * @param array      $io     sent_open, first_order
 * @return string held (the charge the row waits for), other (one of this
 *                subscription's, but not that) or foreign
 */
function pg_subscription_renewal_message_about($answer, $row, array $io)
{
    $raw = (is_array($answer) && isset($answer['raw']) && is_array($answer['raw'])) ? $answer['raw'] : array();

    if (!empty($raw['asked']) || !is_array($row)) {
        return 'held';
    }

    $code = (string) ($raw['reference_code'] ?? '');
    $renewal = (string) ($raw['renewal'] ?? '');
    $open = isset($io['sent_open']) ? call_user_func($io['sent_open'], (int) $row['id']) : null;

    if (is_array($open) && ($renewal !== '') && hash_equals((string) $open['detail'], $renewal)) {
        return 'held';
    }

    if (($code === '') && ($renewal === '')) {
        return is_array($open) ? 'other' : 'held';
    }

    $first = call_user_func($io['first_order'], $row);
    $own = is_array($first) ? (string) ($first['order']['reference_code'] ?? '') : '';

    return (($own !== '') && ($code !== '') && hash_equals($own, $code)) ? 'other' : 'foreign';
}

/**
 * Whether a row waits for the outcome a message or an answer brings: held, or
 * still due because the run that sent the charge was cut short before it
 * could write anything. Asked under the renewal lock.
 *
 * @param array|null $row
 * @param string     $driver
 * @param array      $io sent_open
 * @return bool
 */
function pg_subscription_renewal_awaits($row, $driver, array $io)
{
    if (pg_subscription_renewal_is_held($row, $driver)) {
        return true;
    }

    return is_array($row) && isset($io['sent_open'])
        && in_array((string) $row['status'], array('active', 'past_due'), true) && ((string) $row['driver'] === (string) $driver)
        && pg_subscription_renewal_note_is_current(call_user_func($io['sent_open'], (int) $row['id']), $row);
}

/**
 * The staff alert's sentence about held renewals whose charge the service said
 * nothing about. At most 250 characters in every language.
 *
 * @param int[]  $ids    the subscriptions
 * @param string $driver
 * @return string
 */
function pg_subscription_renewals_unanswered_line($ids, $driver)
{
    $named = implode(', ', array_map(function ($id) {
        return '#' . (int) $id;
    }, array_slice($ids, 0, 4))) . ((count($ids) > 4) ? ' +' . (count($ids) - 4) : '');

    return lang(array(
        'string' => '{var:2} gives no answer about the renewal payment of subscription {var:1}. It may have been taken; nothing more is charged. Settle it on its page in Subscriptions: without an answer it ends {var:3} days after the charge.',
        'vars'   => array($named, pg_subscription_driver_name($driver), pg_subscription_renewal_hold_days()),
    ));
}

/* ---------------------------------------------------------------------------
   One charge
   --------------------------------------------------------------------------- */

/**
 * Charges a due row, or asks about the charge when an earlier run already
 * sent this attempt. The charge is written down first; when that fails it is
 * not sent.
 *
 * @param array $row        the subscriptions row, amount as charged now
 * @param array $driver_row what charge_renewal() takes
 * @param int   $now
 * @param array $io         charge; sent_open, sent_write, sent_close, ask
 * @return array array(the driver's answer, the amount it is about)
 */
function pg_subscription_renewal_charge($row, $driver_row, $now, array $io)
{
    $id = (int) $row['id'];
    $amount = (int) $row['amount'];
    $driver_row['renewal_reference'] = pg_subscription_renewal_reference($row, $driver_row['order']);

    if (!isset($io['sent_open'], $io['sent_write'], $io['ask'])) {
        return array(call_user_func($io['charge'], $row['driver'], $driver_row), $amount);
    }

    $open = call_user_func($io['sent_open'], $id);

    if (pg_subscription_renewal_note_is_current($open, $row)) {
        $asked = pg_subscription_renewal_question($row, $driver_row, $open, $io);

        if (pg_subscription_renewal_asked_outcome($asked, (int) $open['created_at'], $now) !== 'none') {
            return array($asked, (int) $open['amount']);
        }
    }

    pg_subscription_renewal_sent_close($id, $io);

    if (!call_user_func($io['sent_write'], $id, $driver_row['renewal_reference'], $amount)) {
        return array(pg_payment_renewal_unsent(lang('An error on this site stopped the charge before it was sent.')), $amount);
    }

    $answer = call_user_func($io['charge'], $row['driver'], $driver_row);

    if ((pg_subscription_renewal_outcome($answer) === 'unsent') || (pg_subscription_renewal_keys_refused($answer) !== '')) {
        pg_subscription_renewal_sent_close($id, $io);
    }

    return array($answer, $amount);
}

/**
 * Asks the service about one charge.
 *
 * @param array      $row
 * @param array      $driver_row pg_subscription_driver_row() with order
 * @param array|null $open       the note; null for a charge sent before notes
 *                               were kept
 * @param array      $io         ask
 * @param int        $at         when it was sent, for a charge without a note
 * @return array pg_payment_answer(), with raw.asked
 */
function pg_subscription_renewal_question($row, $driver_row, $open, array $io, $at = 0)
{
    $sent = is_array($open)
        ? array('reference' => (string) $open['detail'], 'at' => (int) $open['created_at'], 'amount' => (int) $open['amount'])
        : array('reference' => '', 'at' => (int) $at, 'amount' => (int) $row['amount']);

    $answer = call_user_func($io['ask'], $row['driver'], array('amount' => $sent['amount'], 'renewal_reference' => $sent['reference']) + $driver_row, $sent);
    $answer = is_array($answer) ? $answer : array();
    $answer['raw'] = array('asked' => true) + ((isset($answer['raw']) && is_array($answer['raw'])) ? $answer['raw'] : array());

    return $answer;
}

/**
 * Takes the note of a charge off: its outcome is known.
 *
 * @param int   $id
 * @param array $io
 */
function pg_subscription_renewal_sent_close($id, array $io)
{
    if (isset($io['sent_close'])) {
        call_user_func($io['sent_close'], (int) $id);
    }
}

/**
 * A due row whose card was not asked: it stays as it is. The history says so
 * once for each date, which also tells the second day from the first.
 *
 * @param array  $row
 * @param string $reason unreached, unsent or order
 * @param string $detail why, for the history
 * @param int    $now
 * @param array  $io     unsent_since, event, waited
 */
function pg_subscription_renewal_wait($row, $reason, $detail, $now, array $io)
{
    $again = false;

    if (isset($io['unsent_since'])) {
        $day = function ($at) {
            return (int) mktime(0, 0, 0, (int) date('n', $at), (int) date('j', $at), (int) date('Y', $at));
        };
        $first = (int) call_user_func($io['unsent_since'], (int) $row['id'], $day((int) $row['next_charge_at']));

        if ($first <= 0) {
            call_user_func($io['event'], (int) $row['id'], 'renewal_unsent', 0, 0, $detail);
        }

        $again = ($first > 0) && ($first < $day((int) $now));
    }

    if (isset($io['waited'])) {
        call_user_func($io['waited'], $reason, $again);
    }
}

/* ---------------------------------------------------------------------------
   The rows held without an answer
   --------------------------------------------------------------------------- */

/**
 * The query of the held rows, after the last one read: a pending or an
 * unanswered charge, and one the customer has to confirm, as they may have
 * done so on the service's page without its message reaching this site.
 * Placeholders: the last id, and how many.
 *
 * @return string
 */
function pg_subscription_renewal_asked_sql()
{
    return "SELECT s.id, s.driver, s.card_ref, h.kind, h.created_at AS held_at
        FROM subscriptions AS s
        INNER JOIN subscription_events AS h ON h.id = (SELECT MAX(e.id) FROM subscription_events AS e
            WHERE (e.subscription_id = s.id) AND (e.kind IN ('confirm_needed', 'renewal_pending', 'renewal_unclear')))
        WHERE (s.status IN ('active', 'past_due')) AND (s.next_charge_at = 0)
            AND (s.id > ?)
        ORDER BY s.id ASC
        LIMIT ?";
}

/**
 * Asks about the charge of one held row and writes what the service says:
 * paid as the service's own report, refused as a failure on the retry ladder,
 * and with no such charge the row goes back to its date, to be charged again
 * under the same reference.
 *
 * @param array $found pg_subscription_renewal_asked_sql()'s row
 * @param int   $now
 * @param array $io
 * @return string paid, failed, confirm, wait, none, unanswered, unreached (as
 *                unanswered: the service could not be asked) or skipped
 */
function pg_subscription_renewal_ask_row($found, $now, array $io)
{
    $id = (int) $found['id'];

    if (pg_subscription_renewal_wait_reason($found, $io) !== '') {
        return 'unanswered';
    }

    if (!call_user_func($io['lock'], $id)) {
        return 'skipped';
    }

    $row = call_user_func($io['read'], $id);
    $first = pg_subscription_renewal_is_held($row, (string) $found['driver']) ? call_user_func($io['first_order'], $row) : null;

    if (!is_array($first)) {
        call_user_func($io['unlock'], $id);

        return pg_subscription_renewal_is_held($row, (string) $found['driver']) ? 'unanswered' : 'skipped';
    }

    $open = call_user_func($io['sent_open'], $id);
    $driver_row = pg_subscription_driver_row($row);
    $driver_row['order'] = $first['order'];

    if (isset($io['open'])) {
        $driver_row['card_ref'] = (string) call_user_func($io['open'], $row['card_ref'] ?? '');
    }

    $held_at = (int) $found['held_at'];
    $answer = pg_subscription_renewal_question($row, $driver_row, $open, $io, $held_at);
    $outcome = pg_subscription_renewal_asked_outcome($answer, is_array($open) ? (int) $open['created_at'] : $held_at, $now);

    // The customer has the page and the mail already.
    if (($outcome === 'confirm') && (($found['kind'] ?? '') === 'confirm_needed')) {
        $outcome = 'wait';
    }

    if ($outcome === 'none') {
        $parts = is_array($open) ? pg_subscription_renewal_reference_parts($open['detail']) : null;
        $at = ($parts !== null) ? $parts['next_charge_at'] : $held_at;
        call_user_func($io['save'], $row, array('fields' => array('updated_at' => (int) $now, 'next_charge_at' => $at), 'status' => '', 'event' => '', 'detail' => ''));
        pg_subscription_renewal_sent_close($id, $io);
        pg_subscription_renewal_wait(array('next_charge_at' => $at) + $row, 'unsent', lang('No record of the charge at the payment service.'), $now, $io);
    } elseif ($outcome === 'confirm') {
        $plan = pg_subscription_renewal_plan($row, 'confirm', $answer, $now);
        call_user_func($io['save'], $row, $plan);
        $event_id = call_user_func($io['event'], $id, $plan['event'], 0, 0, $plan['detail']);
    }

    call_user_func($io['unlock'], $id);

    if ($outcome === 'confirm') {
        call_user_func($io['mail'], $id, (int) $event_id, $plan['event'], (string) $row['status'], pg_subscription_renewal_status_after($row, $plan), 0, $plan['detail']);
    } elseif ($outcome === 'paid') {
        $written = pg_subscription_renewal_confirmed((string) $row['driver'], $id, $answer, $now, $io);

        // Its amount or its first order does not fit: staff must look.
        return ($written === 'refused') ? 'unanswered' : (($written === 'paid') ? 'paid' : 'skipped');
    } elseif ($outcome === 'failed') {
        return (pg_subscription_renewal_held_failed((string) $row['driver'], $id, $answer, $now, $io) === 'failed') ? 'failed' : 'skipped';
    }

    return (($outcome === 'unanswered') && !empty($answer['raw']['unreached'])) ? 'unreached' : $outcome;
}

/**
 * Asks about every held row's charge, after the charges no row waits for any
 * more (includes/fn/subscription_renewal_left.php). A service not reached three times in a
 * row is not asked again in this run.
 *
 * @param int   $now
 * @param array $io pg_subscription_renewal_io(); held lists the rows
 * @return array driver => ids of the rows held since an earlier day whose
 *               charge the service said nothing about, and of those whose
 *               charge did not arrive there for the second day
 */
function pg_subscription_renewals_ask_held($now, array $io)
{
    $unanswered = array();
    $unreached = array();
    $again = false;
    $last = 0;

    $io['waited'] = function ($reason, $since) use (&$again) {
        $again = $since;
    };

    // First the charges no row waits for: a row a run left held without its
    // event is one of the held rows from then on.
    if (isset($io['left'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal_left.php');
        pg_subscription_renewals_left_run($now, $io + pg_subscription_renewal_left_io());
    }

    while ($rows = call_user_func($io['held'], $last, 25)) {
        foreach ($rows as $found) {
            $last = (int) $found['id'];
            $driver = (string) $found['driver'];
            $again = false;
            $outcome = (($unreached[$driver] ?? 0) >= 3) ? 'unreached' : pg_subscription_renewal_ask_row($found, $now, $io);
            $unreached[$driver] = ($outcome === 'unreached') ? ($unreached[$driver] ?? 0) + 1 : 0;

            // Sent again and again without a trace at the service: staff too.
            if (($outcome === 'none') && $again) {
                $unanswered[$driver][] = $last;
            }

            if (in_array($outcome, array('unanswered', 'unreached'), true) && (date('Y-m-d', (int) $found['held_at']) < date('Y-m-d', (int) $now))) {
                $unanswered[$driver][] = $last;
            }
        }
    }

    return $unanswered;
}

/**
 * Tells the staff of the held rows nobody could settle, while there is time to
 * before they end. The alert's subject is the rows, so one that joins the next
 * day is told although the others were.
 *
 * @param array $unanswered pg_subscription_renewals_ask_held()
 */
function pg_subscription_renewals_unanswered_alert(array $unanswered)
{
    foreach ($unanswered as $driver => $ids) {
        $line = pg_subscription_renewals_unanswered_line($ids, (string) $driver);
        pg_ops_alert('renewals_waiting', $line, 'unanswered:' . $driver . ':' . substr(sha1(implode(',', $ids)), 0, 12), (count($ids) === 1) ? (int) $ids[0] : 0);

        if (!pg_ops_alerts_enabled()) {
            log_activity($line, 'SYSTEM');
        }
    }
}

/* ---------------------------------------------------------------------------
   Database
   --------------------------------------------------------------------------- */

/**
 * The part of pg_subscription_renewal_io() this file uses.
 *
 * @return array
 */
function pg_subscription_renewal_ask_io()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_account.php');

    return array(
        'ask' => function ($driver, $driver_row, $sent) {
            return pg_payment_call((string) $driver, 'renewal_result', array($driver_row, $sent));
        },
        'sent_open' => function ($id) {
            $open = db_item("SELECT id, detail, amount, created_at FROM subscription_events
                WHERE (subscription_id = '" . e((int) $id) . "') AND (kind = 'renewal_sent')
                ORDER BY id DESC LIMIT 1");

            return $open ? $open : null;
        },
        'sent_write' => function ($id, $reference, $amount) {
            return pg_subscription_event_write($id, 'renewal_sent', 0, $amount, '', $reference) > 0;
        },
        'sent_close' => function ($id) {
            db_q("DELETE FROM subscription_events WHERE (subscription_id = ?) AND (kind = 'renewal_sent')", array((int) $id));
        },
        // When a row that waits was first not sent, since a time.
        'unsent_since' => function ($id, $since) {
            return (int) db_value("SELECT MIN(created_at) FROM subscription_events
                WHERE (subscription_id = '" . e((int) $id) . "') AND (kind = 'renewal_unsent') AND (created_at >= '" . e((int) $since) . "')");
        },
        // The rows of includes/fn/subscription_renewal_left.php.
        'left' => function ($now, $after_id, $count) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal_left.php');
            $result = db_q(pg_subscription_renewal_left_sql(), array((int) $now - pg_subscription_renewal_ask_wait(),
                (int) $now - pg_subscription_renewal_left_days() * 86400, (int) $after_id, (int) $count));
            $rows = array();

            while ($result && ($found = mysqli_fetch_assoc($result))) {
                $rows[] = $found;
            }

            return $rows;
        },
        'card_unknown_noted' => 'pg_subscription_card_unknown_noted',
        'held' => function ($after_id, $count) {
            $result = db_q(pg_subscription_renewal_asked_sql(), array((int) $after_id, (int) $count));
            $rows = array();

            while ($result && ($found = mysqli_fetch_assoc($result))) {
                $rows[] = $found;
            }

            return $rows;
        },
    );
}
