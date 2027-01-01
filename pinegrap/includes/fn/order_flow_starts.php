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
 * Announces that a product was ordered, once for each product of an order,
 * with the units of all its lines together
 * (pg_order_complete_line_campaigns()).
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

/**
 * Whether a run that a due review started asks the customer for it: a message
 * of it went out, or the run is open and one may still go. A box whose message
 * was not due asks nothing. Pure.
 *
 * @param string  $graph  the run's version, JSON
 * @param string  $status ws_flow_runs.status
 * @param array[] $steps  ws_flow_run_steps rows: node_id, status, result
 * @return bool
 */
function pg_order_review_run_asks($graph, $status, array $steps)
{
    $graph = json_decode((string) $graph, true);
    $left = array();

    foreach ((is_array($graph) && is_array($graph['nodes'] ?? null)) ? $graph['nodes'] : array() as $node) {
        if (in_array($node['kind'] ?? '', array('email', 'sms', 'whatsapp'), true) && (($node['config']['recipient'] ?? '') === 'record_person')) {
            $left[(string) ($node['id'] ?? '')] = true;
        }
    }

    foreach ($steps as $step) {
        if (!isset($left[(string) $step['node_id']]) || ((string) $step['status'] !== 'done')) {
            continue;
        }

        $data = json_decode((string) $step['result'], true)['data'] ?? array();

        if (((int) ($data['sent'] ?? 0) + (int) ($data['emailed'] ?? 0)) > 0) {
            return true;
        }

        unset($left[(string) $step['node_id']]);
    }

    return $left && in_array((string) $status, array('running', 'waiting'), true);
}

/**
 * Whether a flow asked the customer of an order for a review, or is about to
 * (pg_order_review_run_asks()), as a campaign profile's request does. Read by
 * the start key a due review gives each flow once.
 *
 * @param int $order_id
 * @param int $since    runs started before it do not count
 * @return bool
 */
function pg_order_review_flow_asked($order_id, $since)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_schema_has('ws_flow_run_steps') || !pg_schema_has('ws_scheduled_actions', 'flow_id')) {
        return false;
    }

    $runs = db_items(
        "SELECT ws_flow_runs.id, ws_flow_runs.status, ws_flow_runs.context, ws_flow_versions.graph
        FROM ws_scheduled_actions
        INNER JOIN ws_flow_runs ON ws_flow_runs.flow_id = ws_scheduled_actions.flow_id
        INNER JOIN ws_flow_versions ON ws_flow_versions.id = ws_flow_runs.version_id
        WHERE
            (ws_scheduled_actions.flow_id > 0)
            AND (ws_scheduled_actions.rules LIKE '%order.review_due%')
            AND (ws_flow_runs.start_key = 'key:order.review_due:" . (int) pg_order_review_due_key($order_id) . "')
            AND (ws_flow_runs.started_at >= '" . (int) $since . "')");

    foreach (is_array($runs) ? $runs : array() as $run) {
        // A renewal goes under the key of its subscription's first order.
        $about = json_decode((string) $run['context'], true)['event_payload']['id'] ?? 0;
        $steps = ((int) $about === $order_id)
            ? db_items("SELECT node_id, status, result FROM ws_flow_run_steps WHERE run_id = '" . (int) $run['id'] . "'") : null;

        if (is_array($steps) && pg_order_review_run_asks($run['graph'], $run['status'], $steps)) {
            return true;
        }
    }

    return false;
}
