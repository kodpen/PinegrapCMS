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
 * And the limit the sweep keeps to: orders.paid_at came with 2026.4.4 and
 * nothing filled it, so on an order placed before the store's first recorded
 * payment 0 means not known, not unpaid. A site of a new installation recorded
 * its payments from its first day, so its limit is the installation. The limit
 * is found once, kept in a row of config_text and never moved.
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

/** The config_text row that keeps the limit, a Unix time. */
const PG_TRANSFER_CANCEL_LIMIT = 'transfer_cancel_limit';

/**
 * Whether the sweep may touch an order: one placed before the limit is left
 * alone, and every order while no limit is known. Pure.
 *
 * @param int $order_date orders.order_date
 * @param int $limit      pg_transfer_cancel_limit()'s
 * @return bool
 */
function pg_transfer_cancel_may_touch($order_date, $limit)
{
    return ((int) $limit > 0) && ((int) $order_date >= (int) $limit);
}

/**
 * The first payment the store recorded. A marketplace import writes the order
 * date as paid_at, and a counter sale paid at the till the moment of the sale,
 * so neither says that the store records its bank transfers. Pure.
 *
 * @return string
 */
function pg_transfer_cancel_first_payment_sql()
{
    return "SELECT MIN(orders.paid_at) FROM orders WHERE (orders.paid_at > 0) AND (COALESCE(orders.type, '') NOT IN ('marketplace', 'local'))";
}

/**
 * When the site was installed, 0 for an upgraded site or a restored backup:
 * only an installation leaves the row.
 *
 * @return int Unix time
 */
function pg_transfer_cancel_installed()
{
    return max(0, (int) pg_config_text(pg_session_new_installation_name()));
}

/**
 * The limit: the installation of a new site, whose first payment may be
 * marked long after its first order; elsewhere the first recorded payment, or
 * this moment while there is none. Pure.
 *
 * @param mixed $first_paid pg_transfer_cancel_first_payment_sql()'s answer
 * @param int   $now
 * @param int   $installed  pg_transfer_cancel_installed()'s
 * @return int
 */
function pg_transfer_cancel_limit_pick($first_paid, $now, $installed = 0)
{
    if ((int) $installed > 0) {
        return (int) $installed;
    }

    return ((int) $first_paid > 0) ? (int) $first_paid : (int) $now;
}

/**
 * The stored limit, read fresh as the general job writes it on its way.
 *
 * @return int 0 while none is stored
 */
function pg_transfer_cancel_limit()
{
    return pg_schema_has('config_text')
        ? (int) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_TRANSFER_CANCEL_LIMIT) . "'")
        : 0;
}

/**
 * The limit, found and stored by the first run that asks. That run also
 * tells the team, once, of the orders the sweep cancelled before a limit was
 * kept. Needs orders.paid_at.
 *
 * @param int $now
 * @return int 0 when it could not be found or stored: nobody is cancelled
 */
function pg_transfer_cancel_limit_find($now)
{
    $limit = pg_transfer_cancel_limit();

    if ($limit > 0) {
        return $limit;
    }

    $result = db_q(pg_transfer_cancel_first_payment_sql());

    // A failed query is not a store without payments.
    if (!$result) {
        return 0;
    }

    $limit = pg_transfer_cancel_limit_pick(mysqli_fetch_row($result)[0] ?? 0, $now, pg_transfer_cancel_installed());

    // Of two runs that overlap one writes; the other reads what it wrote.
    if (!pg_config_text_claim(PG_TRANSFER_CANCEL_LIMIT, '', (string) $limit)) {
        return pg_transfer_cancel_limit();
    }

    $cancelled = pg_transfer_cancel_before_limit($limit);

    if ($cancelled !== null) {
        create_notification(pg_transfer_cancel_old_notice($cancelled));
    }

    return $limit;
}

/**
 * The reason the sweep writes on an order it cancels, in every language the
 * software comes with: the job wrote it in the software language of its day.
 *
 * @return array texts with {var:1} for the days
 */
function pg_transfer_cancel_reason_texts()
{
    $english = 'Cancelled automatically: bank transfer not received within {var:1} days.';

    return pg_lang_wordings($english);
}

/**
 * Texts with {var:n} as patterns for LIKE … ESCAPE '|'. Pure.
 *
 * @param array $texts
 * @return array
 */
function pg_transfer_cancel_reason_patterns(array $texts)
{
    $patterns = array();

    foreach ($texts as $text) {
        if ((string) $text !== '') {
            $patterns[] = preg_replace('/\{var:\d+\}/', '%', strtr((string) $text, array('|' => '||', '%' => '|%', '_' => '|_')));
        }
    }

    return array_values(array_unique($patterns));
}

/**
 * The query of the orders placed before the limit that carry the sweep's
 * reason: how many, and the oldest and newest order date. Pure.
 *
 * @param int   $limit
 * @param array $patterns pg_transfer_cancel_reason_patterns()'s
 * @return array|null array(sql, params); null without a pattern
 */
function pg_transfer_cancel_before_limit_query($limit, array $patterns)
{
    if (!$patterns) {
        return null;
    }

    $like = implode(' OR ', array_fill(0, count($patterns), "(orders.cancellation_reason LIKE ? ESCAPE '|')"));

    return array(
        "SELECT COUNT(*) AS n, MIN(orders.order_date) AS oldest, MAX(orders.order_date) AS newest
            FROM orders
            WHERE (orders.status = 'cancelled') AND (orders.order_date < " . (int) $limit . ") AND (" . $like . ")",
        array_values($patterns),
    );
}

/**
 * The orders placed before the limit that the sweep cancelled.
 *
 * @param int $limit
 * @return array|null array('count' => int, 'oldest' => int, 'newest' => int Unix time); null for none
 */
function pg_transfer_cancel_before_limit($limit)
{
    $query = pg_transfer_cancel_before_limit_query($limit, pg_transfer_cancel_reason_patterns(pg_transfer_cancel_reason_texts()));
    $result = ($query === null) ? false : db_q($query[0], $query[1]);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if ((int) ($row['n'] ?? 0) === 0) {
        return null;
    }

    return array('count' => (int) $row['n'], 'oldest' => (int) $row['oldest'], 'newest' => (int) $row['newest']);
}

/**
 * The bell row of those orders. As pg_transfer_cancel_notice() it keeps the
 * figures: title the number, form_id and order_total the order date of the
 * oldest and the newest. Pure.
 *
 * @param array $cancelled pg_transfer_cancel_before_limit()'s
 * @return array for create_notification()
 */
function pg_transfer_cancel_old_notice(array $cancelled)
{
    return array(
        'action'      => 'transfer_cancel_old',
        'type'        => 'warning',
        'title'       => (string) (int) $cancelled['count'],
        'form_id'     => (int) $cancelled['oldest'],
        'order_total' => (string) (int) $cancelled['newest'],
        'user'        => 'system',
    );
}

/**
 * What the team reads about them.
 *
 * @param int $count
 * @param int $oldest order date of the oldest
 * @param int $newest order date of the newest
 * @return string
 */
function pg_transfer_cancel_old_text($count, $oldest, $newest)
{
    $format = (defined('DATE_FORMAT') && (DATE_FORMAT == 'month_day')) ? 'm/d/Y' : 'd.m.Y';

    return lang(array(
        'string' => '{var:1} old transfer order(s) ({var:2} – {var:3}) were cancelled; they may have been paid. Please check them.',
        'vars'   => array((int) $count, date($format, (int) $oldest), date($format, (int) $newest)),
    ));
}

/**
 * The cancelled orders of that period on All Orders.
 *
 * @param int $oldest order date of the oldest
 * @param int $newest order date of the newest
 * @return string a URL relative to the panel's directory
 */
function pg_transfer_cancel_old_url($oldest, $newest)
{
    return 'view_orders.php?reset=true&status=cancelled'
        . '&start_month=' . date('m', (int) $oldest) . '&start_day=' . date('d', (int) $oldest) . '&start_year=' . date('Y', (int) $oldest)
        . '&stop_month=' . date('m', (int) $newest) . '&stop_day=' . date('d', (int) $newest) . '&stop_year=' . date('Y', (int) $newest);
}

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
 * The general job's run before this one. On a new site whose scheduled task
 * is set up late the first run has none: the time since the installation is
 * its gap, so the transfers that came in meanwhile can be entered first. Pure.
 *
 * @param mixed $finished  when the job last reached its end, 0 for never
 * @param int   $installed pg_transfer_cancel_installed()'s
 * @return int
 */
function pg_transfer_cancel_run_before($finished, $installed)
{
    return ((int) $finished > 0) ? (int) $finished : (int) $installed;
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
    $finished = pg_transfer_cancel_run_before($runs['job'] ?? 0, pg_transfer_cancel_installed());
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
        array('restores' => pg_audit_ready(), 'bookings' => pg_booking_deposit_ready(), 'tickets' => pg_event_tickets_ready(), 'checkins' => pg_event_ticket_checkins_ready(), 'outside' => pg_schema_has('orders', 'erp_invoiced_outside'), 'limit' => pg_transfer_cancel_limit())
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
