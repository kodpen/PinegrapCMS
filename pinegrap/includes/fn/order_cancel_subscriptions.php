<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What cancelling an order does to the subscriptions it started
 * (subscriptions.order_id): they are cancelled with it unless the caller
 * keeps them, by the move the Subscriptions screen makes
 * (pg_subscription_store_move()), so the event, the webhook, the e-mail and
 * the forgotten card are the same.
 *
 * process_order_cancellation() takes the step; the order screen's cancel
 * window, the notices after a cancel, the external API's dry run, Restore
 * Order and the return screen read the rows here.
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
 * The subscriptions an order started, oldest first, with the product's name
 * as it was sold. A renewal order started none.
 *
 * @param int $order_id
 * @return array subscriptions rows without the stored card
 */
function pg_order_subscriptions_of($order_id)
{
    if (((int) $order_id <= 0) || !pg_subscriptions_ready()) {
        return array();
    }

    $rows = db_items("SELECT s.id, s.order_id, s.order_item_id, s.product_id, s.status, s.next_charge_at, s.retry_count,
            " . pg_subscription_product_code_sql() . " AS product_name
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON oi.id = s.order_item_id
        LEFT JOIN products AS p ON p.id = s.product_id
        WHERE s.order_id = '" . e((int) $order_id) . "'
        ORDER BY s.id");

    return is_array($rows) ? $rows : array();
}

/**
 * Whether a subscription is neither cancelled nor ended. Pure.
 *
 * @param array $row
 * @return bool
 */
function pg_order_subscription_runs($row)
{
    return pg_subscription_transition_allowed((string) ($row['status'] ?? ''), 'cancelled');
}

/**
 * The order's subscriptions that still run.
 *
 * @param int $order_id
 * @return array pg_order_subscriptions_of() rows
 */
function pg_order_subscriptions_running($order_id)
{
    return array_values(array_filter(pg_order_subscriptions_of($order_id), 'pg_order_subscription_runs'));
}

/**
 * How many of the order's subscriptions are cancelled or ended.
 *
 * @param int $order_id
 * @return int
 */
function pg_order_subscriptions_stopped_count($order_id)
{
    $rows = pg_order_subscriptions_of($order_id);

    return count($rows) - count(array_filter($rows, 'pg_order_subscription_runs'));
}

/**
 * The product a subscription is named by, its number when the name is gone.
 * Pure.
 *
 * @param array $row
 * @return string plain text
 */
function pg_order_subscription_name($row)
{
    $name = trim((string) ($row['product_name'] ?? ''));

    return ($name !== '') ? $name : '#' . (int) ($row['id'] ?? 0);
}

/**
 * Cancels one running subscription.
 *
 * @param int    $id
 * @param string $detail who cancelled it, for its history
 * @param array  $io     pg_subscription_customer_io() or stand-ins
 * @return string cancelled; left (it still runs); gone (cancelled or ended
 *                by somebody else meanwhile)
 */
function pg_order_subscription_cancel($id, $detail, $io)
{
    $row = $io['read']((int) $id);

    // Twice at most: a renewal that ended while the move waited for its lock
    // may have changed the status (active to past_due), and the move is
    // refused for the status it was read with. A lock that could not be had
    // leaves the status as it was and is not waited for again.
    for ($try = 0; $try < 2; $try++) {
        if (!is_array($row)) {
            return 'left';
        }

        if (!pg_order_subscription_runs($row)) {
            return 'gone';
        }

        try {
            if (pg_subscription_store_move($row, 'cancel', $detail, $io)) {
                return 'cancelled';
            }
        } catch (\Throwable $exception) {
            // The status is written before the webhook, the mail and the
            // payment service: the row says whether the cancel stands.
            $io['log'](pg_log_lang(array(
                'string' => 'Cancelling subscription {var:1} with its order met an error: {var:2}',
                'vars'   => array((int) $id, $exception->getMessage()),
            )));
            $now = $io['read']((int) $id);

            return (is_array($now) && !pg_order_subscription_runs($now)) ? 'cancelled' : 'left';
        }

        $before = (string) $row['status'];
        $row = $io['read']((int) $id);

        if (is_array($row) && ((string) $row['status'] === $before)) {
            return 'left';
        }
    }

    return (is_array($row) && !pg_order_subscription_runs($row)) ? 'gone' : 'left';
}

/**
 * Cancels the running subscriptions an order started.
 *
 * @param int        $order_id
 * @param string     $detail who cancelled them, for their history
 * @param array|null $io     stand-ins for tests; null for the database
 * @return array 'cancelled' and 'left' (still running) rows, 'kept' empty
 */
function pg_order_subscriptions_cancel($order_id, $detail, $io = null)
{
    $result = array('cancelled' => array(), 'left' => array(), 'kept' => array());

    if ($io === null) {
        $io = pg_subscription_customer_io() + array('of_order' => 'pg_order_subscriptions_running');
    }

    foreach (call_user_func($io['of_order'], $order_id) as $row) {
        $outcome = pg_order_subscription_cancel((int) $row['id'], $detail, $io);

        if ($outcome !== 'gone') {
            $result[$outcome][] = $row;
        }
    }

    return $result;
}

/**
 * Who a subscription's history names for a cancel that came with the order:
 * the customer, the staff member, or that the order was cancelled when
 * nobody clicked (a marketplace, the unpaid transfer job).
 *
 * @param bool $is_admin
 * @param int  $user_id
 * @return string
 */
function pg_order_subscriptions_cancel_detail($is_admin, $user_id)
{
    if (!$is_admin) {
        return 'customer';
    }

    $user = ((int) $user_id > 0)
        ? db_item("SELECT user_id AS id, user_username AS username, user_email AS email_address FROM user WHERE user_id = '" . (int) $user_id . "'")
        : null;

    return $user ? pg_subscription_operator_detail($user) : pg_log_lang(array('string' => 'Order cancelled.'));
}

/**
 * The cancellation's step for the subscriptions the order started, and its
 * site log lines. The order's cancel lock is held; a subscription's own lock
 * is taken inside it, never the other way round.
 *
 * @param int       $order_id
 * @param string    $order_number         as the site log names the order
 * @param bool|null $cancel_subscriptions false keeps them, anything else
 *                                        cancels them
 * @param bool      $is_admin
 * @param int       $user_id
 * @return array pg_order_subscriptions_cancel(), 'kept' the rows left
 *               running by choice
 */
function pg_order_subscriptions_cancel_step($order_id, $order_number, $cancel_subscriptions, $is_admin, $user_id)
{
    if ($cancel_subscriptions !== false) {
        $result = pg_order_subscriptions_running($order_id)
            ? pg_order_subscriptions_cancel($order_id, pg_order_subscriptions_cancel_detail($is_admin, $user_id))
            : array('cancelled' => array(), 'left' => array(), 'kept' => array());
    } else {
        $result = array('cancelled' => array(), 'left' => array(), 'kept' => pg_order_subscriptions_running($order_id));
    }

    $lines = array(
        'cancelled' => array('string' => 'Order #{var:1}: subscription {var:2} it started was cancelled with it.'),
        'left'      => array('string' => 'SUBSCRIPTION ACTION REQUIRED — order #{var:1} was cancelled, but subscription {var:2} it started could not be cancelled and its card is charged again. Cancel it on the Subscriptions screen.'),
        'kept'      => array('string' => 'Order #{var:1} was cancelled; subscription {var:2} it started keeps running, as chosen.'),
    );

    foreach ($lines as $outcome => $line) {
        foreach ($result[$outcome] as $row) {
            log_activity(pg_log_lang($line + array('vars' => array($order_number, (int) $row['id']))));
        }
    }

    return $result;
}

/**
 * The cancel window's switch "Also cancel the subscription". Pure.
 *
 * @param array    $rows the order's running subscriptions
 * @param callable $date prints a unix time as a date
 * @return array|null null for no switch, else 'title', 'lines' (one a
 *                    subscription) and 'off' (what switching it off leaves),
 *                    lang() arguments whose values are plain text
 */
function pg_order_subscriptions_switch(array $rows, $date)
{
    if (!$rows) {
        return null;
    }

    $lines = array();

    foreach ($rows as $row) {
        $name = pg_order_subscription_name($row);
        $next = (int) ($row['next_charge_at'] ?? 0);

        if ((string) $row['status'] === 'paused') {
            $lines[] = array('string' => '{var:1}, paused.', 'vars' => array($name));
        } elseif ($next > 0) {
            $lines[] = array('string' => '{var:1}, next charge on {var:2}.', 'vars' => array($name, call_user_func($date, $next)));
        } else {
            $lines[] = array('string' => '{var:1}, a payment is being settled.', 'vars' => array($name));
        }
    }

    $one = (count($rows) === 1);

    return array(
        'title' => $one ? array('string' => 'Also cancel the subscription') : array('string' => 'Also cancel the subscriptions'),
        'lines' => $lines,
        'off'   => $one
            ? array('string' => 'Switched off, it goes on as it is.')
            : array('string' => 'Switched off, they go on as they are.'),
    );
}

/**
 * What became of the subscriptions of a cancelled order, a sentence each.
 * Pure but for lang().
 *
 * @param array $result the 'subscriptions' of process_order_cancellation()'s
 *                      answer
 * @return array[] id, outcome (cancelled, left, kept), text (plain), row
 */
function pg_order_subscriptions_cancel_texts(array $result)
{
    $texts = array(
        'cancelled' => array('string' => 'The subscription to {var:1} was cancelled too. Its card is not charged again.'),
        'left'      => array('string' => 'The subscription to {var:1} could not be cancelled and its card is charged again. Cancel it on its own screen.'),
        'kept'      => array('string' => 'The subscription to {var:1} keeps running.'),
    );
    $said = array();

    foreach ($texts as $outcome => $text) {
        foreach ((array) ($result[$outcome] ?? array()) as $row) {
            $said[] = array(
                'id'      => (int) ($row['id'] ?? 0),
                'outcome' => $outcome,
                'text'    => lang($text + array('vars' => array(pg_order_subscription_name($row)))),
                'row'     => $row,
            );
        }
    }

    return $said;
}

/**
 * What staff read of the subscriptions after a cancel.
 *
 * @param array $result the 'subscriptions' of process_order_cancellation()'s
 *                      answer
 * @return array of 'warning' bool and 'html', ready for a liveform notice
 */
function pg_order_subscriptions_cancel_notices(array $result)
{
    return array_map(function ($said) {
        return array(
            'warning' => ($said['outcome'] === 'left'),
            'html'    => h($said['text']) . (($said['outcome'] === 'cancelled') ? '' : ' ' . pg_order_subscription_link($said['row'])),
        );
    }, pg_order_subscriptions_cancel_texts($result));
}

/**
 * The link to a subscription's page on the Subscriptions screen.
 *
 * @param array $row
 * @return string HTML
 */
function pg_order_subscription_link($row)
{
    return '<a href="view_subscriptions.php?id=' . (int) ($row['id'] ?? 0) . '">' . h(lang('Open the subscription')) . '</a>';
}

/**
 * What Restore Order says of the subscriptions that were cancelled or ended:
 * the card is not charged again without a person asking for it.
 *
 * @param int $stopped the order's subscriptions that do not run
 * @return string plain text, '' for none
 */
function pg_order_subscriptions_not_restarted_text($stopped)
{
    if ((int) $stopped <= 0) {
        return '';
    }

    return ((int) $stopped === 1)
        ? lang('The subscription this order started is not started again.')
        : lang('The subscriptions this order started are not started again.');
}
