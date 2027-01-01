<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The customer's own subscriptions in My Account: the list the my_account
 * widget draws in its "subscriptions" section, and what the customer may do
 * with a row there (subscription_action.php). The store runs every
 * subscription (includes/fn/subscriptions.php); the customer can
 *
 *   pause         an active row: no charge until it is resumed
 *   resume        a paused row: charged again from its next date
 *   cancel        an active, past_due or paused row, at the end of the
 *                 period already paid: the row is cancelled at once (no
 *                 charge is due for a cancelled row) and keeps
 *                 next_charge_at; the renewal job ends it when the paid
 *                 period is over (pg_subscription_paid_until())
 *                 (pg_subscription_cancelled_ends_run()). No refund or
 *                 proration.
 *   update_card   a running row: the payment service's own card page
 *                 (includes/fn/subscription_card_move.php)
 *   address       a running row: where its renewals are delivered
 *                 (includes/fn/subscription_address_account.php)
 *
 * A past_due row was not paid for its period, so it cannot be paused (that
 * would stop the retries) and its cancel ends it at the next job run.
 *
 * Every action reads the row with the customer's user id: another
 * customer's row is answered as not found. Every move goes through
 * pg_subscription_set_status() and pg_subscription_transition_allowed(), and
 * leaves an event.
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
 * The status an action moves a row to; '' for an action that moves none.
 *
 * @param string $action
 * @return string|null null for an unknown action
 */
function pg_subscription_customer_action_status($action)
{
    $statuses = array('pause' => 'paused', 'resume' => 'active', 'cancel' => 'cancelled', 'skip' => '', 'unskip' => '', 'update_card' => '');

    return isset($statuses[(string) $action]) ? $statuses[(string) $action] : null;
}

/**
 * The actions the customer may take on a row, in the order they are shown.
 *
 * @param array $row the subscriptions row
 * @return string[]
 */
function pg_subscription_customer_actions($row)
{
    $status = (string) ($row['status'] ?? '');
    $by_status = array(
        'active'   => array('pause', 'skip', 'unskip', 'cancel', 'update_card'),
        'past_due' => array('cancel', 'update_card'),
        'paused'   => array('resume', 'cancel', 'update_card'),
    );

    if (!isset($by_status[$status])) {
        return array();
    }

    // A running row with next_charge_at 0 is held until the payment service
    // reports a renewal's outcome. It is not paused: the paid report settles
    // only an active or past_due row (pg_subscription_renewal_is_held()), and
    // a held row resumed would never be due again.
    $held = isset($row['next_charge_at']) && ((int) $row['next_charge_at'] === 0);
    $actions = array();

    foreach ($by_status[$status] as $action) {
        $to = pg_subscription_customer_action_status($action);

        if (($action === 'pause') && $held) {
            continue;
        }

        if (($action === 'skip') && (pg_subscription_skip_refusal($row) !== '')) {
            continue;
        }

        if (($action === 'unskip') && !pg_subscription_skip_can_take_back($row)) {
            continue;
        }

        // A move the status rules refuse is never offered.
        if (($to === '') || pg_subscription_transition_allowed($status, $to)) {
            $actions[] = $action;
        }
    }

    return $actions;
}

/**
 * Whether a customer may take an action on a row they asked for.
 *
 * @param array|null $row     the row read by its id, null when none
 * @param int        $user_id the signed-in customer
 * @param string     $action
 * @return string '' when allowed; not_found (no row, or another customer's),
 *                refused (the action does not fit the row's status)
 */
function pg_subscription_customer_action_check($row, $user_id, $action)
{
    if (!is_array($row) || ((int) $user_id <= 0) || ((int) ($row['user_id'] ?? 0) !== (int) $user_id)) {
        return 'not_found';
    }

    if (pg_subscription_customer_action_status($action) === null) {
        return 'refused';
    }

    return in_array((string) $action, pg_subscription_customer_actions($row), true) ? '' : 'refused';
}

/**
 * Whether a cancelled row's paid period (pg_subscription_paid_until()) is
 * over, so the renewal job ends it.
 * A row cancelled while past_due (retry_count above 0) or held
 * (next_charge_at 0) has no paid period left.
 *
 * @param array $row
 * @param int   $now
 * @return bool
 */
function pg_subscription_cancelled_is_over($row, $now)
{
    if ((string) ($row['status'] ?? '') !== 'cancelled') {
        return false;
    }

    return (pg_subscription_paid_until($row) <= (int) $now) || ((int) ($row['retry_count'] ?? 0) > 0);
}

/**
 * Whether a subscription cancelled now ends at the next run, as nothing of
 * it is paid for any more: a payment is due or being settled, or the charge
 * day went by while it was paused or after it was skipped. Any other runs
 * until the end of the paid period. Pure.
 *
 * @param array    $row the row before the cancel
 * @param int|null $now null is the current time
 * @return bool
 */
function pg_subscription_cancel_ends_now($row, $now = null)
{
    return ((string) ($row['status'] ?? '') === 'past_due')
        || pg_subscription_cancelled_is_over(array('status' => 'cancelled') + $row, ($now === null) ? time() : (int) $now);
}

/**
 * The confirmation link of a past_due row whose renewal waits for the
 * customer (Stripe authentication_required): the link of its latest
 * confirm_needed event, while that is the latest renewal event.
 *
 * @param array      $row
 * @param array|null $event the row's latest event of kind renewed,
 *                          renewal_failed or confirm_needed
 * @return string an https address, '' for none
 */
function pg_subscription_customer_confirm_url($row, $event)
{
    if (((string) ($row['status'] ?? '') !== 'past_due') || !is_array($event) || ((string) ($event['kind'] ?? '') !== 'confirm_needed')) {
        return '';
    }

    $url = trim((string) ($event['detail'] ?? ''));

    return (preg_match('~^https://[^\s<>"]+$~i', $url) === 1) ? $url : '';
}

/* ---------------------------------------------------------------------------
   Actions
   --------------------------------------------------------------------------- */

/**
 * The database and payment service behind pg_subscription_customer_action().
 *
 * @return array
 */
function pg_subscription_customer_io()
{
    return array(
        'read' => function ($id) {
            return db_item(pg_subscription_with_skip_facts_sql($id));
        },
        'skip_move' => 'pg_subscription_skip_move',
        'together' => 'pg_subscription_transaction',
        'announce' => 'pg_subscription_announce',
        // The day the customer was told, when the shop moved it.
        'mail' => function ($id, $day) {
            return pg_subscription_mail_send($id, 1, 'charge_moved', 'active', 'active', 0, $day);
        },
        // Why a card page cannot be asked for (pg_subscription_renewal_wait_reason()).
        'unreadable' => 'pg_subscription_renewal_card_unreadable',
        'keys_missing' => 'pg_subscription_renewal_keys_missing',
        'set_status' => 'pg_subscription_set_status',
        'event' => function ($id, $kind, $detail) {
            $event_id = pg_subscription_event_write($id, $kind, 0, 0, '', $detail);

            // The folders without days end with the period paid for, and no
            // longer do once the skip is taken back.
            if (($event_id > 0) && in_array((string) $kind, array('skipped', 'skip_taken_back'), true)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access_skip.php');
                pg_subscription_folder_access_skip_written($id);
            }

            return $event_id;
        },
        // The first order: iyzico's card page names the buyer by its e-mail.
        'first_order' => 'pg_subscription_renewal_first_order',
        'call' => function ($driver, $operation, $driver_row) {
            return pg_payment_call((string) $driver, $operation, array($driver_row));
        },
        // The stored card is forgotten only when no other running
        // subscription is charged to it.
        'card_shared' => function ($row) {
            return pg_subscription_card_is_shared((string) $row['driver'], (int) $row['order_id'],
                pg_subscription_card_ref_open($row['card_ref'] ?? ''), pg_subscription_cards_elsewhere($row));
        },
        'log' => function ($message) {
            log_activity($message, 'UNKNOWN');
        },
        // The renewal job's row lock (pg_subscription_renewal_io()).
        'lock' => function ($id, $wait = 0) {
            return (int) db_value("SELECT GET_LOCK('" . e('pg_subscription_renewal_' . (int) $id) . "', " . (int) $wait . ")") === 1;
        },
        'unlock' => function ($id) {
            db_value("SELECT RELEASE_LOCK('" . e('pg_subscription_renewal_' . (int) $id) . "')");
        },
    ) + pg_subscription_card_move_io();
}

/**
 * Takes a customer's action on one of their subscriptions.
 *
 * @param int    $user_id    the signed-in customer
 * @param int    $id         the subscription
 * @param string $action     pause, resume, skip, unskip, cancel or update_card
 * @param string $return_url where the payment service's card page sends the
 *                           customer back (absolute)
 * @param array|null $io     stand-ins for tests; null for the database
 * @param mixed  $shown      the day a skip's or a take back's form was about
 * @return array result: done, not_found, refused, or for the card page what
 *               pg_subscription_card_open() answers; url: the card page
 */
function pg_subscription_customer_action($user_id, $id, $action, $return_url, $io = null, $shown = null)
{
    if ($io === null) {
        if (!pg_subscriptions_ready()) {
            return array('result' => 'not_found', 'url' => '');
        }

        $io = pg_subscription_customer_io();
    }

    $row = $io['read']((int) $id);
    $check = pg_subscription_customer_action_check($row ?: null, $user_id, $action);

    if ($check !== '') {
        return array('result' => $check, 'url' => '');
    }

    $action = (string) $action;

    if (!pg_subscription_skip_shown_fits($row, $action, $shown)) {
        return array('result' => 'refused', 'url' => '');
    }

    if ($action === 'update_card') {
        return pg_subscription_card_open($row, $return_url, $io);
    }

    if (!pg_subscription_store_move($row, $action, 'customer', $io)) {
        return array('result' => 'refused', 'url' => '');
    }

    return array('result' => 'done', 'url' => '');
}

/**
 * Makes a pause, resume, skip, unskip or cancel on a row already checked against its
 * status: the customer's own action and the operator's
 * (includes/fn/subscriptions_operator.php) both end here, so both write the
 * same status_<to> event and send the same mail. A skip leaves the status
 * and moves the next charge (pg_subscription_skip()), as does its take back.
 *
 * @param array  $row    the subscriptions row as read
 * @param string $action pause, resume, skip, unskip or cancel
 * @param string $detail who moved it, for the history
 * @param array  $io     pg_subscription_customer_io() or stand-ins
 * @return bool false when the move was not written
 */
function pg_subscription_store_move($row, $action, $detail, $io)
{
    $to = pg_subscription_customer_action_status($action);

    if (($to === null) || (($to === '') && !in_array($action, array('skip', 'unskip'), true))) {
        return false;
    }

    // The renewal's row lock: a charge in flight when the row is paused or
    // cancelled would lose its save to the new status, so its next_charge_at
    // stays due and a resumed row is charged for the same period again. A
    // move that cannot wait for the charge is refused.
    if (!$io['lock']((int) $row['id'], 10)) {
        return false;
    }

    $moved = '';

    try {
        if ($action === 'skip') {
            return pg_subscription_skip($row, (string) $detail, $io);
        }

        if ($action === 'unskip') {
            $done = pg_subscription_skip_take_back($row, (string) $detail, $io);

            // The shop moves a day the customer chose or was told.
            if ($done && ((string) $detail !== 'customer') && pg_subscription_skip_customer_heard($row)) {
                $moved = date('Y-m-d', (int) $row['next_charge_at']);
            }

            return $done;
        }

        // The renewal that held the lock may have replaced the card or left
        // the row held without changing its status: the move is checked, and
        // the card forgotten, on the row as it stands now.
        $now = $io['read']((int) $row['id']);

        if (!is_array($now) || ((string) $now['status'] !== (string) $row['status'])
            || !in_array((string) $action, pg_subscription_customer_actions($now), true)) {
            return false;
        }

        $row = $now;

        // The status the row was read with is the condition of the write: a
        // renewal or another move made meanwhile wins and this one is refused.
        if (!$io['set_status']((int) $row['id'], $to, (string) $detail, (string) $row['status'])) {
            return false;
        }

        // Nothing is charged again: the stored card is forgotten at the
        // service unless another running subscription is charged to it. A
        // failure there leaves the cancel standing.
        if (($action === 'cancel') && !$io['card_shared']($row)) {
            $answer = $io['call']((string) $row['driver'], 'subscription_cancel', pg_subscription_driver_row($row));

            if (empty($answer['success'])) {
                $io['log'](pg_log_lang(array('string' => 'The payment service did not forget the card of cancelled subscription {var:1}.', 'vars' => array((int) $row['id']))));
            }
        }

        return true;
    } finally {
        $io['unlock']((int) $row['id']);

        // With the lock let go: a mail never holds up a renewal.
        if ($moved !== '') {
            $io['mail']((int) $row['id'], $moved);
        }
    }
}

/**
 * Ends the cancelled subscriptions whose paid period is over
 * (pg_subscription_cancelled_is_over()), from the renewal job.
 *
 * @param int $now
 * @param int $limit
 * @return int how many were ended
 */
function pg_subscription_cancelled_ends_run($now, $limit = 200)
{
    if (!pg_subscriptions_ready()) {
        return 0;
    }

    $rows = (array) db_items("SELECT s.id, s.status, s.next_charge_at, s.retry_count, s.created_at, s.period, " . pg_subscription_skip_facts_sql() . "
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        WHERE (s.status = 'cancelled')
            AND ((s.next_charge_at <= '" . e((int) $now) . "') OR (s.retry_count > 0) OR " . pg_subscription_skip_day_come_sql($now) . ")
        ORDER BY s.id ASC
        LIMIT " . (int) $limit);
    $ended = 0;

    foreach ($rows as $row) {
        if (pg_subscription_cancelled_is_over($row, $now) && pg_subscription_set_status((int) $row['id'], 'ended', 'period over')) {
            $ended++;
        }
    }

    return $ended;
}

/* ---------------------------------------------------------------------------
   The list
   --------------------------------------------------------------------------- */

/** The most cancelled and ended subscriptions the my account section lists. */
define('PG_SUBSCRIPTION_CUSTOMER_LIMIT', 50);

/**
 * The condition of a customer's subscriptions that can still charge them, or
 * of the others (cancelled and ended ones).
 *
 * @param int  $user_id
 * @param bool $charging
 * @return string
 */
function pg_subscription_customer_where($user_id, $charging)
{
    return "(s.user_id = '" . (int) $user_id . "') AND (s.status " . ($charging ? '' : 'NOT ')
        . "IN ('" . implode("', '", array_map('e', pg_subscription_renewal_charging_statuses())) . "'))";
}

/**
 * The latest event of each of some subscriptions, by subscription id. One
 * query for all.
 *
 * @param int[]  $ids
 * @param string $kinds the condition on kind (SQL)
 * @return array subscription id => kind, detail, created_at
 */
function pg_subscription_last_events(array $ids, $kinds)
{
    if (!$ids) {
        return array();
    }

    return array_column((array) db_items("SELECT e.subscription_id, e.kind, e.detail, e.created_at
        FROM subscription_events AS e
        INNER JOIN (SELECT MAX(id) AS id FROM subscription_events
            WHERE (subscription_id IN (" . implode(', ', array_map('intval', $ids)) . ")) AND (" . $kinds . ")
            GROUP BY subscription_id) AS latest ON latest.id = e.id"), null, 'subscription_id');
}

/**
 * A customer's subscriptions: every one that can still charge them, then the
 * newest PG_SUBSCRIPTION_CUSTOMER_LIMIT of the cancelled and ended ones, each
 * part newest first. With the product's name and the
 * latest event: kind, detail, created_at as last_kind, last_detail,
 * last_at; the latest renewal event as renewal_kind, renewal_detail; and
 * a price change told but not charged yet as price_pending
 * (pg_subscription_price_pending()), with vat_id when the VAT id is its reason.
 * skip_ends is what a skip leaves without access (pg_subscription_skip_ends()),
 * resume_ends what a resume does (pg_subscription_resume_ends()).
 * A check of the VAT id and a folder closed with a renewal are the shop's own
 * matter and no last event.
 * The number of queries does not grow with the rows.
 *
 * @param int $user_id
 * @return array
 */
function pg_subscription_customer_rows($user_id)
{
    if (((int) $user_id <= 0) || !pg_subscriptions_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_account.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    $select = "SELECT s.id, s.user_id, s.product_id, s.driver, s.status, s.period, s.amount, s.currency,
            s.next_charge_at, s.retry_count, s.card_last4, s.created_at, s.cancelled_at, s.ended_at,
            " . pg_subscription_skip_facts_sql() . ",
            " . (pg_subscription_line_ready() ? pg_subscription_change_facts_sql() . ', ' : '') . "
            " . pg_subscription_product_name_sql() . " AS product_name
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON oi.id = s.order_item_id
        LEFT JOIN products AS p ON p.id = s.product_id
        WHERE ";
    $rows = array_merge(
        (array) db_items($select . pg_subscription_customer_where($user_id, true) . " ORDER BY s.id DESC"),
        (array) db_items($select . pg_subscription_customer_where($user_id, false) . " ORDER BY s.id DESC LIMIT " . PG_SUBSCRIPTION_CUSTOMER_LIMIT));

    if (!$rows) {
        return array();
    }

    $ids = array_column($rows, 'id');
    $last = pg_subscription_last_events($ids, "kind NOT IN ('vat_check', 'folder_closed')");
    $renewals = pg_subscription_last_events($ids, "kind IN ('renewed', 'renewal_failed', 'confirm_needed')");
    $rows = pg_subscription_rows_price_pending($rows);
    $unknown = pg_subscriptions_card_unknown($ids);
    $ends = pg_subscription_skip_ends($rows);
    $resumed = pg_subscription_resume_ends($rows);
    $checks = pg_subscription_last_events(array_column(array_filter($rows, function ($row) {
        return !empty($row['price_pending']['reason']);
    }), 'id'), "kind = 'vat_check'");

    foreach ($rows as $index => $row) {
        $id = (int) $row['id'];
        $rows[$index]['last_kind'] = (string) ($last[$id]['kind'] ?? '');
        $rows[$index]['last_at'] = (int) ($last[$id]['created_at'] ?? 0);
        $rows[$index]['renewal_kind'] = (string) ($renewals[$id]['kind'] ?? '');
        $rows[$index]['renewal_detail'] = (string) ($renewals[$id]['detail'] ?? '');
        $rows[$index]['card_unknown'] = isset($unknown[$id]);
        $rows[$index]['skip_ends'] = $ends[$id] ?? array();
        $rows[$index]['resume_ends'] = $resumed[$id] ?? array();
        $rows[$index]['vat_id'] = isset($checks[$id]) ? (string) (pg_subscription_vat_parts($checks[$id]['detail'])['id'] ?? '') : '';
    }

    return $rows;
}

/**
 * The words a customer reads for a status.
 *
 * @param string $status
 * @return string
 */
function pg_subscription_customer_status_label($status)
{
    switch ((string) $status) {
        case 'active':
            return lang('Active');
        case 'past_due':
            return lang('Payment due');
        case 'paused':
            return lang('Paused');
        case 'cancelled':
            return lang('Cancelled');
        case 'ended':
            return lang('Ended');
    }

    return '';
}

/**
 * The words a customer reads for an event.
 *
 * @param string $kind subscription_events.kind
 * @return string
 */
function pg_subscription_customer_event_label($kind)
{
    switch ((string) $kind) {
        case 'created':
            return lang('Started');
        case 'renewed':
            return lang('Renewed');
        case 'renewal_sent':
        case 'renewal_unsent':
            return lang('Payment in progress');
        case 'renewal_failed':
            return lang('Payment failed');
        case 'card_unknown':
            return lang('Card has to be saved again');
        case 'confirm_needed':
            return lang('Payment needs your confirmation');
        case 'renewal_pending':
        case 'renewal_unclear':
            return lang('Payment in progress');
        case 'renewal_shop_off':
            return lang('Not charged: the shop was closed');
        case 'address_changed':
            return lang('Delivery address changed');
        case 'address_cleared':
            return lang('Delivery address set back to the first order\'s');
        case 'card_update_opened':
        case 'card_move_opened':
            return lang('Card update opened');
        case 'card_moved':
            return lang('New card saved');
        case 'card_move_dropped':
            return lang('New card not used');
        case 'changed':
            return lang('Subscription changed');
        case 'skipped':
            return lang('Delivery skipped');
        case 'skip_taken_back':
            return lang('Skip taken back');
        case 'price_notice':
            return lang('Price change notice');
        case 'vat_check':
            return lang('VAT id check');
        case 'status_active':
            return lang('Resumed');
        case 'status_paused':
            return lang('Paused');
        case 'status_past_due':
            return lang('Payment due');
        case 'status_cancelled':
            return lang('Cancelled');
        case 'status_ended':
            return lang('Ended');
    }

    return '';
}

/**
 * What the subscriptions section shows of each row, as plain text (escape
 * it): id, product, amount, status, status_label, tone (the badge's colour:
 * success, warning or secondary), next ("Next charge: …", for a paused row "Next charge if resumed: …", or "Runs until: …", with what a skip or a resume leaves without access after it),
 * price (a price change told), card, event ("Last event: …"), address
 * ("Delivery address: …") and address_note (why it is not the one chosen),
 * both '' for a row that delivers nothing, confirm_url,
 * and actions_html: the row's action forms with the form token (markup). The
 * section and the account.subscriptions list both read it.
 *
 * @param array  $rows       pg_subscription_customer_rows(), with delivery
 *                           (pg_subscription_address_account_rows())
 * @param string $action_url subscription_action.php
 * @param string $send_to    the page to come back to (a path)
 * @param string $token      the session's form token
 * @return array
 */
function pg_subscription_customer_view_rows($rows, $action_url, $send_to, $token)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_account.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_account.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_vat_other.php');

    $date_format = pg_sw_default_date_format('date');
    $short_date = function ($time) use ($date_format) {
        return _pg_sw_short_date($time, $date_format);
    };
    $view = array();
    // Read at once for every row that tells of an ended VAT id.
    $idle = pg_subscription_vat_idle_read(array_column(array_filter((array) $rows, function ($row) {
        return ($row['price_pending']['reason'] ?? '') === 'vat_ended';
    }), 'id'));

    foreach ((array) $rows as $row) {
        $id = (int) $row['id'];
        $next = pg_subscription_operator_next_charge($row);
        $status = (string) $row['status'];
        $running = in_array($status, array('active', 'past_due', 'paused'), true);
        $event = pg_subscription_customer_event_label((string) $row['last_kind']);
        $pending = $row['price_pending'] ?? null;
        $line = array(
            'id'           => $id,
            'product'      => (string) $row['product_name'],
            'amount'       => trim(pg_money_figure((int) $row['amount'] / 100, (string) $row['currency']) . ' ' . (string) $row['currency']),
            'status'       => $status,
            'status_label' => pg_subscription_customer_status_label($status),
            'tone'         => ($status === 'past_due') ? 'warning' : (($status === 'active') ? 'success' : 'secondary'),
            'quantity'     => pg_subscription_quantity_text($row['change_quantity'] ?? 0),
            'next'         => '',
            'price'        => '',
            'card'         => '',
            'event'        => '',
            'address'      => (string) ($row['delivery']['address'] ?? ''),
            'address_note' => (string) ($row['delivery']['address_note'] ?? ''),
            'confirm_url'  => pg_subscription_customer_confirm_url($row, array('kind' => $row['renewal_kind'], 'detail' => $row['renewal_detail'])),
            'actions_html' => pg_subscription_customer_actions_html($row, $action_url, $send_to, $token)
                . pg_subscription_address_account_html($row['delivery'] ?? array(), $id, (string) $row['product_name'], $action_url, $send_to, $token)
                . pg_subscription_change_account_html($row['change'] ?? array(), $id, (string) $row['product_name'], $action_url, $send_to, $token),
        );

        if (($next > 0) && $running) {
            // Nothing is charged while the row is paused.
            $line['next'] = (($status === 'paused') ? lang('Next charge if resumed') . ':' : lang('Next charge:')) . ' ' . _pg_sw_short_date($next, $date_format);
            $ends = pg_subscription_skip_ends_beside($row, $short_date);
            $line['next'] .= ($ends !== '') ? '. ' . $ends : '';
        } elseif (($status === 'cancelled') && ($next > 0)) {
            $line['next'] = lang('Runs until:') . ' ' . _pg_sw_short_date($next, $date_format);
        }

        if (is_array($pending) && $running) {
            $line['price'] = lang(array(
                'string' => 'New amount from {var:1}: {var:2}',
                'vars'   => array(_pg_sw_short_date((int) strtotime($pending['date']), $date_format), trim(pg_money_figure($pending['amount'] / 100, (string) $row['currency']) . ' ' . (string) $row['currency'])),
            ));

            if (!empty($pending['reason'])) {
                $line['price'] .= '. ' . pg_subscription_notice_reason_of(array('vat_profile_idle' => $idle[$id]['profile'] ?? false) + $row, $pending['reason']);
            }
        }

        if ((string) $row['card_last4'] !== '') {
            $line['card'] = lang(array('string' => 'Card ending {var:1}', 'vars' => array((string) $row['card_last4'])));
        }

        if (!empty($row['card_unknown']) && $running) {
            $line['card'] .= (($line['card'] !== '') ? '. ' : '') . pg_subscription_card_unknown_text();
        }

        if ($event !== '') {
            $line['event'] = lang('Last event:') . ' ' . $event
                . (((int) $row['last_at'] > 0) ? ' (' . _pg_sw_short_date((int) $row['last_at'], $date_format) . ')' : '');
        }

        $view[] = $line;
    }

    return $view;
}

/**
 * A row's action forms (subscription_action.php, the form token): pause,
 * resume and update card as one button each, the others asked twice, and so a
 * resume that leaves days without access; the section puts them in a row of
 * buttons. '' when the row offers none.
 *
 * @param array  $row        a pg_subscription_customer_rows() row
 * @param string $action_url subscription_action.php
 * @param string $send_to    the page to come back to (a path)
 * @param string $token      the session's form token
 * @return string
 */
function pg_subscription_customer_actions_html($row, $action_url, $send_to, $token)
{
    $actions = pg_subscription_customer_actions($row);

    if (!$actions) {
        return '';
    }

    $button_labels = array(
        'pause'       => lang('Pause'),
        'resume'      => lang('Resume'),
        'update_card' => lang('Update card'),
    );
    $date = function ($time) {
        return _pg_sw_short_date($time, pg_sw_default_date_format('date'));
    };
    $resume = '';

    if (in_array('resume', $actions, true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');
        $resume = pg_subscription_resume_question($row, $date);
    }

    $html = '';

    foreach ($actions as $action) {
        $fields = '<input type="hidden" name="token" value="' . h($token) . '">'
            . '<input type="hidden" name="id" value="' . (int) $row['id'] . '">'
            . '<input type="hidden" name="action" value="' . h($action) . '">'
            . '<input type="hidden" name="send_to" value="' . h($send_to) . '">';

        if ($action === 'cancel') {
            // Asked twice without a script: the button that cancels shows
            // only once the customer opened this.
            $html .= '<details class="pg-sw-subscription-cancel"><summary class="btn btn-sm btn-outline-danger">' . h(lang('Cancel subscription')) . '</summary>'
                . '<form method="post" action="' . h($action_url) . '" class="mt-2">' . $fields
                . '<p class="small mb-2">' . h(pg_subscription_cancel_ends_now($row)
                    ? lang('No further charges will be made and the subscription ends.')
                    : lang('No further charges will be made. The subscription runs until the end of the period already paid.')) . ' ' . h(lang('This cannot be undone.')) . '</p>'
                . '<button type="submit" class="btn btn-sm btn-danger">' . h(lang('Yes, cancel')) . '</button>'
                . '</form></details>';
        } elseif (($action === 'skip') || ($action === 'unskip')) {
            // Opened first as well: it says which day is meant, and sends it.
            $skip = ($action === 'skip');
            $html .= '<details class="pg-sw-subscription-' . $action . '"><summary class="btn btn-sm btn-outline-secondary">' . h($skip ? lang('Skip next delivery') : lang('Take back the skip')) . '</summary>'
                . '<form method="post" action="' . h($action_url) . '" class="mt-2">' . $fields
                . '<input type="hidden" name="day" value="' . h(pg_subscription_skip_shown_day($row, $action)) . '">'
                . '<p class="small mb-2">' . h($skip
                    ? pg_subscription_skip_question($row, $date) . ' ' . lang('It can be taken back until the day before.')
                    : pg_subscription_skip_back_question($row, $date)) . '</p>'
                . '<button type="submit" class="btn btn-sm btn-secondary">' . h($skip ? lang('Yes, skip it') : lang('Yes, take it back')) . '</button>'
                . '</form></details>';
        } elseif (($action === 'resume') && ($resume !== '')) {
            $html .= '<details class="pg-sw-subscription-resume"><summary class="btn btn-sm btn-outline-secondary">' . h($button_labels[$action]) . '</summary>'
                . '<form method="post" action="' . h($action_url) . '" class="mt-2">' . $fields
                . '<p class="small mb-2">' . h($resume) . '</p>'
                . '<button type="submit" class="btn btn-sm btn-secondary">' . h(lang('Yes, resume it')) . '</button>'
                . '</form></details>';
        } else {
            $html .= '<form method="post" action="' . h($action_url) . '">' . $fields
                . '<button type="submit" class="btn btn-sm btn-outline-secondary">' . h($button_labels[$action]) . '</button>'
                . '</form>';
        }
    }

    return $html;
}

/**
 * The subscriptions section of the my_account widget: one item per row with
 * its figures and a form per action (subscription_action.php, the form
 * token). Site output, Bootstrap 5.3.8. '' when the customer has none.
 *
 * @param array  $rows       pg_subscription_customer_rows()
 * @param string $action_url subscription_action.php
 * @param string $send_to    the page to come back to (a path)
 * @param string $token      the session's form token
 * @return string
 */
function pg_subscription_customer_section_html($rows, $action_url, $send_to, $token)
{
    return pg_subscription_customer_view_html(pg_subscription_customer_view_rows($rows, $action_url, $send_to, $token));
}

/**
 * The subscriptions section from pg_subscription_customer_view_rows(). Pure;
 * the designer canvas draws its twin (_sdAccountSubscriptionsHtml()).
 *
 * @param array $view
 * @return string
 */
function pg_subscription_customer_view_html($view)
{
    if (!$view) {
        return '';
    }

    $html = '<div class="list-group pg-sw-subscriptions">';

    foreach ($view as $s) {
        $html .= '<div class="list-group-item">'
            . '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">'
            . '<span class="fw-semibold text-break">' . h($s['product']) . '</span>'
            . '<span>' . h($s['amount']) . '</span>'
            . '</div>'
            . '<div class="small text-body-secondary">'
            . '<span class="badge text-bg-' . h($s['tone']) . ' me-2">' . h($s['status_label']) . '</span>';

        foreach (array('quantity', 'next', 'price', 'card') as $key) {
            if (($s[$key] ?? '') !== '') {
                $html .= '<span class="me-2">' . h($s[$key]) . '</span>';
            }
        }

        if ($s['event'] !== '') {
            $html .= '<span>' . h($s['event']) . '</span>';
        }

        $html .= '</div>';

        if ($s['address'] !== '') {
            $html .= '<div class="small text-break">' . h($s['address']) . '</div>';
        }

        if ($s['address_note'] !== '') {
            $html .= '<div class="small fw-semibold">' . h($s['address_note']) . '</div>';
        }

        if ($s['confirm_url'] !== '') {
            $html .= '<div class="mt-2"><a href="' . h($s['confirm_url']) . '" class="btn btn-sm btn-warning" rel="noopener noreferrer">'
                . h(lang('Confirm the payment')) . '</a></div>';
        }

        if ($s['actions_html'] !== '') {
            $html .= '<div class="d-flex flex-wrap gap-2 mt-2">' . $s['actions_html'] . '</div>';
        }

        $html .= '</div>';
    }

    return $html . '</div>';
}

/**
 * The names of the subscriptions a customer already has to one of these
 * products: one that charges, or is paused and may go on. One changed to
 * another product counts for those it was sold or charged with too, under the
 * name it has now. Only products an order would start a subscription for now.
 *
 * @param int   $user_id
 * @param int[] $product_ids
 * @return string[]
 */
function pg_subscription_running_names($user_id, $product_ids)
{
    $ids = array_filter(array_unique(array_map('intval', (array) $product_ids)));

    if (((int) $user_id <= 0) || !$ids || !pg_subscriptions_ready()) {
        return array();
    }

    $asked = implode(',', $ids);
    $sold = "INNER JOIN products AS sold ON sold.id = oi.product_id AND sold.recurring = 1 AND sold.id IN (" . $asked . ")";

    return (array) db_values("SELECT DISTINCT COALESCE(NULLIF(p.short_description, ''), p.name)
        FROM subscriptions AS s
        INNER JOIN products AS p ON p.id = s.product_id
        WHERE s.user_id = '" . (int) $user_id . "' AND s.status IN ('active', 'past_due', 'paused')
            AND ((p.recurring = 1 AND s.product_id IN (" . $asked . "))
                OR EXISTS (SELECT 1 FROM order_items AS oi " . $sold . " WHERE oi.id = s.order_item_id)
                OR EXISTS (SELECT 1 FROM subscription_events AS e INNER JOIN order_items AS oi ON oi.order_id = e.order_id " . $sold . "
                    WHERE e.subscription_id = s.id AND e.kind = 'renewed' AND e.order_id > 0))
        ORDER BY s.product_id");
}

/**
 * What a customer reads when a product they have a subscription to is put in
 * a cart from an earlier order: the renewals' orders stand in the order
 * history beside the others, and one ordered again is no box sent again but a
 * second subscription. Plain text. Pure.
 *
 * @param string[] $names pg_subscription_running_names()
 * @return string[]
 */
function pg_subscription_second_notices($names)
{
    $notices = array();

    foreach (array_unique(array_filter(array_map('trim', (array) $names), 'strlen')) as $name) {
        $notices[] = lang(array('string' => 'You already have a subscription to {var:1}. This order starts a second one beside it.', 'vars' => array($name)));
    }

    return $notices;
}
