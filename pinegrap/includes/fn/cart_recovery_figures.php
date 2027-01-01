<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Recovered carts figures, read from cart_recovery_touch (written by
 * includes/fn/cart_recovery.php). A touched cart belongs to the period of its
 * first touch; for it the figures say whether it was reached, returned
 * (a touch clicked or restored) and recovered, with the recovered total, in
 * all, by channel and by message. Left = the touched carts plus the left
 * carts no message touched. pg_cart_recovery_figures() is the pure part;
 * pg_cart_recovery_period() reads the rows for a period. A touch is read
 * against its order (pg_cart_recovery_touch_read()): a cancelled or fully
 * refunded order is not recovered, a cart open under 6 hours not left.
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
 * The channels in the order the figures list them.
 *
 * @return string[]
 */
function pg_cart_recovery_channels()
{
    return array('email', 'whatsapp', 'sms', 'page');
}

/**
 * A share in percent with one decimal; null when the base is 0. Pure.
 *
 * @param int $part
 * @param int $base
 * @return float|null
 */
function pg_cart_recovery_rate($part, $base)
{
    $base = (int) $base;

    if ($base < 1) {
        return null;
    }

    return round((int) $part / $base * 100, 1);
}

/**
 * One touch of a cart marked on that cart's figures for a channel or a
 * message: reached once, returned and recovered once, the recovered total
 * added. Pure.
 *
 * @param array  $seen      name => figures of this cart
 * @param string $name
 * @param bool   $returned
 * @param bool   $recovered
 * @param int    $total
 * @return array
 */
function pg_cart_recovery_mark(array $seen, $name, $returned, $recovered, $total)
{
    if (!isset($seen[$name])) {
        $seen[$name] = array('reached' => 1, 'returned' => 0, 'recovered' => 0, 'revenue' => 0);
    }

    if ($returned) {
        $seen[$name]['returned'] = 1;
    }

    if ($recovered) {
        $seen[$name]['recovered'] = 1;
        $seen[$name]['revenue'] += (int) $total;
    }

    return $seen;
}

/**
 * The message a touch row counts under, pure: its source, except that an
 * e-mail campaign made from a campaign profile counts as that profile. The
 * abandoned-order mail makes one campaign per cart, so by campaign every
 * mail would be a message of its own with one send.
 *
 * @param array $row touch row; campaign_profile_id from pg_cart_recovery_touch_rows()
 * @return array array(source_type, source_id): campaign, profile, template, popup or flow
 */
function pg_cart_recovery_message_source(array $row)
{
    $type = (string) $row['source_type'];
    $profile = isset($row['campaign_profile_id']) ? (int) $row['campaign_profile_id'] : 0;

    if (($type === 'campaign') && ($profile > 0)) {
        return array('profile', $profile);
    }

    return array($type, (int) $row['source_id']);
}

/**
 * The figures of a period, pure.
 *
 * @param array $touches   touch rows (order_id, channel, source_type, source_id,
 *                         sent_at, clicked_at, restored_at, recovered,
 *                         completed_total, campaign_profile_id); rows of
 *                         carts whose first touch
 *                         is outside [from, to) and channel '' rows are left out
 * @param int   $from      unix time, included
 * @param int   $to        unix time, excluded
 * @param int   $untouched left carts of the period no message touched
 * @return array{left: int, untouched: int, reached: int, returned: int,
 *               recovered: int, revenue: int, channels: array, messages: array}
 */
function pg_cart_recovery_figures(array $touches, $from, $to, $untouched)
{
    $from = (int) $from;
    $to = (int) $to;

    $carts = array();

    foreach ($touches as $touch) {
        if (((string) $touch['channel'] === '') || ((int) $touch['sent_at'] < 1)) {
            continue;
        }

        $carts[(int) $touch['order_id']][] = $touch;
    }

    $empty = array('reached' => 0, 'returned' => 0, 'recovered' => 0, 'revenue' => 0);

    $out = array(
        'left'      => 0,
        'untouched' => max(0, (int) $untouched),
        'reached'   => 0,
        'returned'  => 0,
        'recovered' => 0,
        'revenue'   => 0,
        'channels'  => array(),
        'messages'  => array(),
    );

    $channels = array();

    foreach ($carts as $rows) {
        $first = null;

        foreach ($rows as $row) {
            $first = ($first === null) ? (int) $row['sent_at'] : min($first, (int) $row['sent_at']);
        }

        if (($first < $from) || ($first >= $to)) {
            continue;
        }

        $out['reached']++;

        // What this cart did, per channel and per message, counted once each.
        $cart_returned = false;
        $by_channel = array();
        $by_message = array();

        foreach ($rows as $row) {
            $channel = (string) $row['channel'];
            list($source_type, $source_id) = pg_cart_recovery_message_source($row);
            // A flow writes by more than one channel, and a row names one.
            $key = $source_type . ':' . $source_id . (($source_type === 'flow') ? ':' . $channel : '');
            $returned = ((int) $row['clicked_at'] > 0) || ((int) $row['restored_at'] > 0);
            $recovered = ((int) $row['recovered'] === 1);
            $total = $recovered ? (int) $row['completed_total'] : 0;

            if (!isset($out['messages'][$key])) {
                $out['messages'][$key] = array(
                    'source_type' => $source_type,
                    'source_id'   => $source_id,
                    'channel'     => $channel,
                    'sent'        => 0,
                ) + $empty;
            }

            $out['messages'][$key]['sent']++;

            $by_channel = pg_cart_recovery_mark($by_channel, $channel, $returned, $recovered, $total);
            $by_message = pg_cart_recovery_mark($by_message, $key, $returned, $recovered, $total);

            if ($returned) {
                $cart_returned = true;
            }

            if ($recovered) {
                $out['recovered']++;
                $out['revenue'] += $total;
            }
        }

        if ($cart_returned) {
            $out['returned']++;
        }

        foreach ($by_channel as $channel => $figures) {
            if (!isset($channels[$channel])) {
                $channels[$channel] = $empty;
            }

            foreach ($figures as $name => $value) {
                $channels[$channel][$name] += $value;
            }
        }

        foreach ($by_message as $key => $figures) {
            foreach ($figures as $name => $value) {
                $out['messages'][$key][$name] += $value;
            }
        }
    }

    foreach (pg_cart_recovery_channels() as $channel) {
        if (isset($channels[$channel])) {
            $out['channels'][$channel] = $channels[$channel];
        }
    }

    ksort($out['messages'], SORT_NATURAL);

    $out['left'] = $out['reached'] + $out['untouched'];

    return $out;
}

/**
 * The conditions an open cart meets to be a left cart no message touched,
 * over the outer query's `orders`, pure: still incomplete, holding a line not
 * saved for later, with no touch. An unfinished counter sale (type local) is
 * the till's cart, never a shopper's, so it is left out once the column is
 * there.
 *
 * @param bool $has_type whether orders.type exists
 * @return string SQL
 */
function pg_cart_recovery_open_untouched_sql($has_type)
{
    return "(orders.status = 'incomplete')" . ($has_type ? "
            AND (orders.type <> 'local')" : '') . "
            AND NOT EXISTS (
                SELECT 1 FROM cart_recovery_touch
                WHERE cart_recovery_touch.order_id = orders.id)
            AND EXISTS (
                SELECT 1 FROM order_items
                WHERE (order_items.order_id = orders.id)" . pg_order_item_active_sql('order_items') . ")";
}

/**
 * Left carts of [from, to) no message touched: the carts completed in the
 * period with no touch (their channel '' row) and the carts still open that
 * were started in the period, are at least 6 hours old, hold a line and have
 * no touch (pg_cart_recovery_open_untouched_sql()).
 *
 * @param int $from
 * @param int $to
 * @param int $now
 * @return int
 */
function pg_cart_recovery_untouched($from, $to, $now)
{
    $completed = (int) pg_cart_recovery_first(
        "SELECT COUNT(*) FROM cart_recovery_touch
        WHERE (channel = '') AND (completed_at >= ?) AND (completed_at < ?)",
        array((string) (int) $from, (string) (int) $to));

    $until = min((int) $to, (int) $now - PG_CART_RECOVERY_LEFT_AFTER + 1);

    if ($until <= (int) $from) {
        return $completed;
    }

    $open = (int) pg_cart_recovery_first(
        "SELECT COUNT(*) FROM orders
        WHERE
            (orders.order_date >= ?)
            AND (orders.order_date < ?)
            AND " . pg_cart_recovery_open_untouched_sql(pg_schema_has('orders', 'type')),
        array((string) (int) $from, (string) $until));

    return $completed + $open;
}

/**
 * One touch row as the figures read it, pure. The row carries its order's
 * columns from the LEFT JOIN (order_found, order_status, order_cancelled_at,
 * order_total, order_refunded_amount, order_date); with no order row (the
 * order was deleted or purged) it is read as written.
 * - An order the Customers report does not count (cancelled, or refunded in
 *   full, pg_customer_value_order_counts()) is not recovered and brings no
 *   revenue; the cart is still left, reached and came back.
 * - A partial refund keeps the cart recovered; its revenue is the recovered
 *   total less the refund, never below zero.
 * - The revenue is in base minor units: an order charged in another currency
 *   (order_charged_currency, order_charged_rate) is converted at its rate,
 *   and counts 0 when no rate is known (pg_order_base_amount()).
 * - A cart still open and started under 6 hours before now was not left:
 *   null, so it is in no figure until the 6 hours pass.
 *
 * @param array $row
 * @param int   $now
 * @return array|null
 */
function pg_cart_recovery_touch_read(array $row, $now)
{
    if (!isset($row['order_found']) || ((int) $row['order_found'] < 1)) {
        return $row;
    }

    $order = array(
        'status'          => (string) $row['order_status'],
        'cancelled_at'    => $row['order_cancelled_at'],
        'total'           => (int) $row['order_total'],
        'refunded_amount' => (int) $row['order_refunded_amount'],
    );

    $started = (int) $row['order_date'];

    if (($order['status'] === 'incomplete') && ($started > 0) && (((int) $now - $started) < PG_CART_RECOVERY_LEFT_AFTER)) {
        return null;
    }

    if ((int) $row['recovered'] === 1) {
        if (!pg_customer_value_order_counts($order)) {
            $row['recovered'] = 0;
            $row['completed_total'] = 0;
        } else {
            $left = max(0, (int) $row['completed_total'] - $order['refunded_amount']);

            $row['completed_total'] = pg_order_base_amount($left, array(
                'charged_currency' => isset($row['order_charged_currency']) ? (string) $row['order_charged_currency'] : '',
                'charged_rate'     => isset($row['order_charged_rate']) ? $row['order_charged_rate'] : 0,
            ));
        }
    }

    return $row;
}

/**
 * pg_cart_recovery_touch_read() over a list of rows, the carts not left yet
 * left out. Pure.
 *
 * @param array $rows
 * @param int   $now
 * @return array
 */
function pg_cart_recovery_touches_read(array $rows, $now)
{
    $out = array();

    foreach ($rows as $row) {
        $row = pg_cart_recovery_touch_read($row, $now);

        if ($row !== null) {
            $out[] = $row;
        }
    }

    return $out;
}

/**
 * The touch rows of every cart with a touch sent in [from, to), each with all
 * its touches, so pg_cart_recovery_figures() can find the cart's first one.
 * Each row is joined to its order and read by pg_cart_recovery_touch_read():
 * every reader of recovered and completed_total takes them from here.
 *
 * @param int $from
 * @param int $to
 * @param int $now
 * @return array
 */
function pg_cart_recovery_touch_rows($from, $to, $now)
{
    // A market order's total is in its own currency; the revenue reads it
    // in base (pg_cart_recovery_touch_read()).
    $charged = pg_order_charged_ready()
        ? "orders.charged_currency AS order_charged_currency,
            orders.charged_rate AS order_charged_rate,"
        : '';

    $result = db_q(
        "SELECT
            " . $charged . "
            cart_recovery_touch.order_id,
            cart_recovery_touch.channel,
            cart_recovery_touch.source_type,
            cart_recovery_touch.source_id,
            cart_recovery_touch.sent_at,
            cart_recovery_touch.clicked_at,
            cart_recovery_touch.restored_at,
            cart_recovery_touch.recovered,
            cart_recovery_touch.completed_total,
            cart_recovery_touch.completed_at,
            email_campaigns.email_campaign_profile_id AS campaign_profile_id,
            orders.id AS order_found,
            orders.status AS order_status,
            orders.cancelled_at AS order_cancelled_at,
            orders.total AS order_total,
            " . pg_customer_value_order_back_sql('orders', true) . " AS order_refunded_amount,
            orders.order_date AS order_date
        FROM cart_recovery_touch
        LEFT JOIN orders ON orders.id = cart_recovery_touch.order_id
        LEFT JOIN email_campaigns ON
            (cart_recovery_touch.source_type = 'campaign')
            AND (email_campaigns.id = cart_recovery_touch.source_id)
        WHERE
            (cart_recovery_touch.channel <> '')
            AND cart_recovery_touch.order_id IN (
                SELECT order_id FROM cart_recovery_touch
                WHERE (channel <> '') AND (sent_at >= ?) AND (sent_at < ?))",
        array((string) (int) $from, (string) (int) $to));

    $rows = array();

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }

    return pg_cart_recovery_touches_read($rows, $now);
}

/**
 * A readable name for each message: a campaign profile's name, an e-mail
 * campaign's subject, an automation flow's name, else the kind and its
 * number. Messages whose source is gone, a deleted flow among them, keep the
 * number.
 *
 * @param array $messages pg_cart_recovery_figures()['messages']
 * @return array the same, each with 'label'
 */
function pg_cart_recovery_message_labels(array $messages)
{
    $campaign_ids = array();

    foreach ($messages as $message) {
        if (($message['source_type'] === 'campaign') && ($message['source_id'] > 0)) {
            $campaign_ids[] = (int) $message['source_id'];
        }
    }

    $subjects = array();
    $profile_ids = array();

    foreach ($messages as $message) {
        if (($message['source_type'] === 'profile') && ($message['source_id'] > 0)) {
            $profile_ids[] = (int) $message['source_id'];
        }
    }

    $names = array();
    $flow_names = array();
    $flow_ids = array();

    foreach ($messages as $message) {
        if (($message['source_type'] === 'flow') && ($message['source_id'] > 0)) {
            $flow_ids[(int) $message['source_id']] = (string) (int) $message['source_id'];
        }
    }

    if ($flow_ids && pg_schema_has('ws_flows')) {
        $result = db_q(
            "SELECT id, name FROM ws_flows WHERE (status <> 'binned') AND id IN (" . implode(',', array_fill(0, count($flow_ids), '?')) . ")",
            array_values($flow_ids));

        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $flow_names[(int) $row['id']] = (string) $row['name'];
            }
        }
    }

    if ($profile_ids) {
        $result = db_q(
            "SELECT id, name FROM email_campaign_profiles WHERE id IN (" . implode(',', array_fill(0, count($profile_ids), '?')) . ")",
            array_map('strval', $profile_ids));

        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $names[(int) $row['id']] = (string) $row['name'];
            }
        }
    }

    if ($campaign_ids) {
        $result = db_q(
            "SELECT id, subject FROM email_campaigns WHERE id IN (" . implode(',', array_fill(0, count($campaign_ids), '?')) . ")",
            array_map('strval', $campaign_ids));

        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $subjects[(int) $row['id']] = (string) $row['subject'];
            }
        }
    }

    foreach ($messages as $key => $message) {
        $id = (int) $message['source_id'];

        if (($message['source_type'] === 'profile') && isset($names[$id]) && (trim($names[$id]) !== '')) {
            $messages[$key]['label'] = $names[$id];
        } elseif (($message['source_type'] === 'campaign') && isset($subjects[$id]) && (trim($subjects[$id]) !== '')) {
            $messages[$key]['label'] = $subjects[$id];
        } elseif (($message['source_type'] === 'flow') && isset($flow_names[$id]) && (trim($flow_names[$id]) !== '')) {
            $messages[$key]['label'] = $flow_names[$id];
        } else {
            $messages[$key]['label'] = pg_cart_recovery_source_label($message['source_type'], $id);
        }
    }

    return $messages;
}

/**
 * The kind of a message and its number, when it has no name. Pure.
 *
 * @param string $source_type
 * @param int    $source_id
 * @return string
 */
function pg_cart_recovery_source_label($source_type, $source_id)
{
    $kinds = array(
        'campaign' => lang('E-mail campaign'),
        'profile'  => lang('Campaign Profile'),
        'template' => lang('Message template'),
        'popup'    => lang('Pop-up'),
        'flow'     => lang('Automation flow'),
    );

    $kind = isset($kinds[$source_type]) ? $kinds[$source_type] : lang('Message');

    return ((int) $source_id > 0) ? $kind . ' #' . (int) $source_id : $kind;
}

/**
 * The figures of [from, to) read from the database, the messages named;
 * null before the table exists.
 *
 * @param int      $from
 * @param int      $to
 * @param int|null $now unix time; now when null
 * @return array|null pg_cart_recovery_figures()
 */
function pg_cart_recovery_period($from, $to, $now = null)
{
    if (!pg_cart_recovery_ready()) {
        return null;
    }

    $now = ($now === null) ? time() : (int) $now;

    $figures = pg_cart_recovery_figures(
        pg_cart_recovery_touch_rows($from, $to, $now),
        $from,
        $to,
        pg_cart_recovery_untouched($from, $to, $now)
    );

    $figures['messages'] = pg_cart_recovery_message_labels($figures['messages']);

    return $figures;
}
