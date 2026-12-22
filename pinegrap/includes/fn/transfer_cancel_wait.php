<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The wait before unpaid bank transfer orders are cancelled after the general
 * job stood still. While the job did not run nobody may have entered the
 * transfers that came in, so its first run would cancel every order whose
 * days ran out in the meantime at once. After a gap longer than
 * PG_TRANSFER_CANCEL_GAP the sweep of job.php (part offline_payment_cancel)
 * cancels nobody for PG_TRANSFER_CANCEL_WAIT and the team is told when it
 * goes on. The wait is a row of config_text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Seconds the sweep waits after the general job stood still. */
const PG_TRANSFER_CANCEL_WAIT = 86400;

/** Seconds a job that runs once a day may start late or early. */
const PG_TRANSFER_CANCEL_SLACK = 1800;

/**
 * Seconds between two runs of the general job after which the sweep waits: a
 * day and the slack. With a day alone a job run once a day, some seconds late,
 * would open the wait every day and no order would ever be cancelled.
 */
const PG_TRANSFER_CANCEL_GAP = 86400 + PG_TRANSFER_CANCEL_SLACK;

/** The config_text row that keeps the wait. */
const PG_TRANSFER_CANCEL_STATE = 'transfer_cancel_wait';

/**
 * Whether a run of the general job may cancel unpaid transfer orders. A gap
 * longer than PG_TRANSFER_CANCEL_GAP opens a wait, or opens it again while
 * one lasts; no known run before this one opens none. A job that runs about
 * once a day ends the wait up to PG_TRANSFER_CANCEL_SLACK early, as its next
 * run comes a day later; one that runs more often keeps to the end. Pure.
 *
 * @param int $last_run the general job's run before this one, 0 for none known
 * @param int $now
 * @param int $until    the end of the wait kept, 0 for none
 * @return array array('cancel' => bool, 'until' => int the end of the wait, 0 for none)
 */
function pg_transfer_cancel_decide($last_run, $now, $until)
{
    if (($last_run > 0) && (($now - $last_run) > PG_TRANSFER_CANCEL_GAP)) {
        return array('cancel' => false, 'until' => $now + PG_TRANSFER_CANCEL_WAIT);
    }

    $daily = ($last_run > 0) && (($now - $last_run) >= (PG_TRANSFER_CANCEL_WAIT - PG_TRANSFER_CANCEL_SLACK));

    if ($now < ($until - ($daily ? PG_TRANSFER_CANCEL_SLACK : 0))) {
        return array('cancel' => false, 'until' => $until);
    }

    return array('cancel' => true, 'until' => 0);
}

/**
 * One run's answer and what it keeps for the next. The run before is the last
 * one that reached its end, or a later one that reached the sweep ('seen'): a
 * job that dies after the sweep on every tick never moves its completed run,
 * and each tick would open the wait anew. 'seen' is kept only while the
 * completed run is that old. Pure.
 *
 * @param array $state    pg_transfer_cancel_state_parse()'s
 * @param int   $finished when the general job last reached its end, 0 for never
 * @param int   $now
 * @return array array('cancel' => bool, 'state' => array)
 */
function pg_transfer_cancel_step(array $state, $finished, $now)
{
    $state += array('until' => 0, 'seen' => 0, 'told' => 0);
    $answer = pg_transfer_cancel_decide(max((int) $finished, (int) $state['seen']), (int) $now, (int) $state['until']);
    $unfinished = ($finished > 0) && (($now - $finished) > PG_TRANSFER_CANCEL_GAP);

    return array(
        'cancel' => $answer['cancel'],
        'state'  => array(
            'until' => $answer['until'],
            'seen'  => $unfinished ? (int) $now : (int) $state['seen'],
            // A wait that is opened, or opened again, is told anew.
            'told'  => (!$answer['cancel'] && ($answer['until'] === (int) $state['until'])) ? (int) $state['told'] : 0,
        ),
    );
}

/**
 * The kept state from the row's text; anything unreadable is no wait. Pure.
 *
 * @param string $text
 * @return array array('until' => int, 'seen' => int, 'told' => int)
 */
function pg_transfer_cancel_state_parse($text)
{
    $data = json_decode((string) $text, true);
    $state = array('until' => 0, 'seen' => 0, 'told' => 0);

    foreach ($state as $key => $value) {
        if (is_array($data) && isset($data[$key]) && is_int($data[$key]) && ($data[$key] > 0)) {
            $state[$key] = $data[$key];
        }
    }

    return $state;
}

/**
 * The row's text of a state. Pure.
 *
 * @param array $state
 * @return string
 */
function pg_transfer_cancel_state_text(array $state)
{
    return (string) json_encode(array('until' => (int) $state['until'], 'seen' => (int) $state['seen'], 'told' => (int) $state['told']));
}

/**
 * The row's text, read fresh: pg_config_text() keeps its first answer for the
 * whole request, and the general job writes the row on its way.
 *
 * @return string
 */
function pg_transfer_cancel_state_read()
{
    return pg_schema_has('config_text')
        ? (string) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_TRANSFER_CANCEL_STATE) . "'")
        : '';
}

/**
 * Whether this run of the general job may cancel unpaid transfer orders; a
 * wait it opens is kept. Called before the job stamps its own end, so the
 * stamp read here is the run before's. A wait that cannot be written still
 * keeps this run from cancelling.
 *
 * @param int $now
 * @return bool
 */
function pg_transfer_cancel_may_run($now)
{
    $runs = pg_cron_last_runs();
    $finished = (int) ($runs['job'] ?? 0);
    $text = pg_transfer_cancel_state_read();
    $before = pg_transfer_cancel_state_parse($text);
    $step = pg_transfer_cancel_step($before, $finished, $now);

    // Of two runs that overlap one writes; the other's answer is the same.
    if ($step['state'] !== $before) {
        pg_config_text_claim(PG_TRANSFER_CANCEL_STATE, $text, pg_transfer_cancel_state_text($step['state']));
    }

    if ($step['state']['until'] !== $before['until']) {
        pg_system_status_forget();
    }

    if (!$step['cancel']) {
        pg_transfer_cancel_tell($now);
    }

    return $step['cancel'];
}

/**
 * How many orders a query of the sweep finds, and the date of the oldest.
 * Pure.
 *
 * @param string $sql pg_offline_payment_cancel_sql()'s
 * @return string
 */
function pg_transfer_cancel_count_sql($sql)
{
    return "SELECT COUNT(*) AS n, MIN(orders.order_date) AS oldest
        FROM (" . $sql . ") AS due
        INNER JOIN orders ON orders.id = due.id";
}

/**
 * The orders held back by a wait that lasts: those the sweep would cancel
 * now. Null when there is no wait, the setting is off or no order is past
 * its time.
 *
 * @param int $now
 * @return array|null array('count' => int, 'until' => int, 'oldest' => int Unix time)
 */
function pg_transfer_cancel_waiting($now)
{
    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)
        || !defined('ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS') || (ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS <= 0)
        || !pg_schema_has('orders', 'paid_at')) {
        return null;
    }

    $state = pg_transfer_cancel_state_parse(pg_transfer_cancel_state_read());

    if ($state['until'] <= $now) {
        return null;
    }

    $row = db_item(pg_transfer_cancel_count_sql(pg_offline_payment_cancel_sql(
        $now - ((int) ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS * 86400),
        pg_schema_has('orders', 'erp_on_account'),
        1000000,
        pg_cod_event_on(),
        array('restores' => pg_audit_ready(), 'bookings' => pg_booking_deposit_ready())
    )));

    if ((int) ($row['n'] ?? 0) === 0) {
        return null;
    }

    return array('count' => (int) $row['n'], 'until' => $state['until'], 'oldest' => (int) $row['oldest']);
}

/**
 * Tell the team once about a wait that holds orders back: a bell row for
 * whoever may manage orders (pg_notification_visible()). While no order is
 * past its time nothing is said, and a later run of the same wait asks again.
 *
 * @param int $now
 * @return void
 */
function pg_transfer_cancel_tell($now)
{
    $text = pg_transfer_cancel_state_read();
    $state = pg_transfer_cancel_state_parse($text);

    if (($state['until'] <= $now) || ($state['told'] > 0)) {
        return;
    }

    $waiting = pg_transfer_cancel_waiting($now);

    if ($waiting === null) {
        return;
    }

    $state['told'] = 1;

    if (pg_config_text_claim(PG_TRANSFER_CANCEL_STATE, $text, pg_transfer_cancel_state_text($state))) {
        create_notification(pg_transfer_cancel_notice($waiting));
    }
}

/**
 * The bell row of a wait. It keeps the figures, not the sentence, so each
 * reader gets it in their own language: title the number of orders,
 * order_total the end of the wait, form_id the date of the oldest order
 * (both Unix time). Pure.
 *
 * @param array $waiting pg_transfer_cancel_waiting()'s
 * @return array for create_notification()
 */
function pg_transfer_cancel_notice(array $waiting)
{
    return array(
        'action'      => 'transfer_cancel_wait',
        'type'        => 'warning',
        'title'       => (string) (int) $waiting['count'],
        'order_total' => (string) (int) $waiting['until'],
        'form_id'     => (int) $waiting['oldest'],
        'user'        => 'system',
    );
}

/**
 * What the team reads while the wait lasts, the bell and System Status alike.
 *
 * @param int $count orders past their time
 * @param int $until the end of the wait
 * @return string
 */
function pg_transfer_cancel_wait_text($count, $until)
{
    return lang(array(
        'string' => '{var:1} bank transfer order(s) are past their time. Cancelling starts by itself at {var:2}. Enter the transfers that came in.',
        'vars'   => array((int) $count, pg_maintenance_time_text($until)),
    ));
}

/**
 * The orders awaiting a bank transfer, on All Orders afresh, its period
 * started on the oldest order past its time when that is older than the
 * list's default month.
 *
 * @param int $oldest the order date (Unix time) of the oldest one, 0 for none
 * @param int $now
 * @return string a URL relative to the panel's directory
 */
function pg_transfer_cancel_orders_url($oldest, $now)
{
    $url = 'view_orders.php?reset=true&status=awaiting_transfer';
    $default = pg_list_period_default((int) $now);

    if (($oldest > 0) && (date('Y-m-d', $oldest) < $default['start_year'] . '-' . $default['start_month'] . '-' . $default['start_day'])) {
        $url .= '&start_month=' . date('m', $oldest) . '&start_day=' . date('d', $oldest) . '&start_year=' . date('Y', $oldest);
    }

    return $url;
}
