<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The two moments of an order that start a Workspace flow beside the
 * campaign profile of the same moment: a product ordered
 * (order.product_ordered) and an order ready to be reviewed
 * (order.review_due). What each tells is ids and plain facts, never a link or
 * a text made for the customer; pg_event_record() alone hears it.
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

/**
 * Whether pg_event_record() would keep the event now: asked before the reads
 * that only its data needs. The rules are read once a request.
 *
 * @param string $event
 * @return bool
 */
function pg_order_flow_start_waits($event)
{
    $workspace = defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED;

    if (!$workspace && !pg_flows_enabled()) {
        return false;
    }

    return pg_schema_has('ws_events_in')
        && pg_event_workspace_kept($event, $workspace, pg_event_workspace_waiting_rules($event, !$workspace));
}

/**
 * Announces that a product was ordered, once for each product of an order:
 * its lines tell the same, the units of all of them together, so the second
 * line of a product finds the flow started.
 *
 * @param array $line     product_id, product_name (its code),
 *                        short_description (its title) and quantity
 * @param int   $order_id
 * @return void
 */
function pg_order_product_ordered_event(array $line, $order_id)
{
    $order_id = (int) $order_id;
    $product_id = (int) ($line['product_id'] ?? 0);

    if (($order_id <= 0) || ($product_id <= 0) || !pg_order_flow_start_waits('order.product_ordered')) {
        return;
    }

    $units = (int) db_value(
        "SELECT SUM(order_items.quantity) FROM order_items
        WHERE
            (order_items.order_id = '" . $order_id . "')
            AND (order_items.product_id = '" . $product_id . "')" . pg_order_item_active_sql());
    $title = trim((string) ($line['short_description'] ?? ''));

    pg_event_record('order.product_ordered', array(
        'product_id'   => $product_id,
        'product_name' => ($title !== '') ? $title : (string) ($line['product_name'] ?? ''),
        'quantity'     => ($units > 0) ? $units : (int) ($line['quantity'] ?? 0),
        '_key'         => $order_id . ':' . $product_id,
    ) + pg_order_flow_start_data($order_id, db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'")));
}

/**
 * Announces that an order is ready to be reviewed.
 *
 * @param int        $order_id
 * @param string|int $order_number
 * @return void
 */
function pg_order_review_due_event($order_id, $order_number)
{
    if (!pg_order_flow_start_waits('order.review_due')) {
        return;
    }

    pg_event_record('order.review_due', array(
        '_key' => (string) pg_order_review_due_key($order_id),
    ) + pg_order_flow_start_data($order_id, $order_number));
}

/**
 * The order a review is asked under, so one start for each: a subscription's
 * renewal goes under the order the subscription began with, as its campaign
 * profile asks once a subscription (pg_review_request_subscription_asked()).
 *
 * @param int $order_id
 * @return int
 */
function pg_order_review_due_key($order_id)
{
    $first = pg_subscriptions_ready() ? (int) db_value(
        "SELECT MIN(subscriptions.order_id)
        FROM subscription_events
        INNER JOIN subscriptions ON subscriptions.id = subscription_events.subscription_id
        WHERE
            (subscription_events.kind = 'renewed')
            AND (subscription_events.order_id = '" . (int) $order_id . "')
            AND (subscriptions.order_id > 0)") : 0;

    return ($first > 0) ? $first : (int) $order_id;
}

/**
 * What both say of the order.
 *
 * @param int        $order_id
 * @param string|int $order_number
 * @return array id, order_number and pg_order_follow_event_fields()
 */
function pg_order_flow_start_data($order_id, $order_number)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_fields.php');

    return array(
        'id'           => (int) $order_id,
        'order_number' => pg_event_number($order_number),
    ) + pg_order_follow_event_fields($order_id);
}

/**
 * Whether a payment recorded after the shipment asks for the review through
 * flows alone. Whether the customer was told of the shipment is read from the
 * Order Shipped e-mail (pg_order_state_shipped_mail_sql()); a shop that sends
 * none has nothing to read, and its flows are asked all the same. An e-mail
 * that was withdrawn, or a profile of it that is on and sent nothing for this
 * order, says the customer was not told.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_review_due_for_flows_alone($order_id)
{
    return pg_order_flow_start_waits('order.review_due')
        && !db_value("SELECT 1 FROM email_campaigns WHERE (order_id = '" . (int) $order_id . "') AND (action = 'order_shipped') LIMIT 1")
        && !db_value("SELECT 1 FROM email_campaign_profiles WHERE (action = 'order_shipped') AND (enabled = '1') LIMIT 1");
}
