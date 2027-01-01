<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The touch an automation flow's reminder of a left cart leaves for
 * "Recovered carts" (cart_recovery.php): in a run the left cart started,
 * every message to the cart's customer that really went out, by e-mail, SMS
 * or WhatsApp, is one touch whose source is the flow. It is written where a
 * message is claimed and sent once, so a message sent on a later try, a box
 * taken up again or two runs of the job at a time leave one. A process that
 * stops between the sending and the writing leaves none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    header('HTTP/1.0 404 Not Found');
    exit;
}

/**
 * The order whose left cart started a run, 0 for a run anything else
 * started. Pure.
 *
 * @param array $context ws_flow_run_context()
 * @return int
 */
function pg_cart_recovery_flow_order(array $context)
{
    if (($context['event'] ?? '') !== 'order.abandoned') {
        return 0;
    }

    $id = is_array($context['event_payload'] ?? null) ? ($context['event_payload']['id'] ?? 0) : 0;

    return is_scalar($id) ? max(0, (int) $id) : 0;
}

/**
 * The run and the box a flow's SMS or WhatsApp message was queued by, from
 * its reference flow:<run>:<pass>:<box> (ws_step_sms_reference()). null for
 * any other message. Pure.
 *
 * @param string $reference
 * @return array|null run_id, node, cut (whether the reference was cut at its
 *                    length, so that node is only the beginning of the id)
 */
function pg_cart_recovery_flow_reference($reference)
{
    if (!preg_match('/^flow:([1-9][0-9]*):([0-9]+):([A-Za-z0-9._-]+)$/', (string) $reference, $found)) {
        return null;
    }

    return array('run_id' => (int) $found[1], 'node' => $found[3], 'cut' => strlen((string) $reference) >= 64);
}

/**
 * Whether the box a reference names writes to the person of the run's
 * record; a typed number is a notice to somebody else. Pure.
 *
 * @param string $graph the run's version, JSON
 * @param array  $found pg_cart_recovery_flow_reference()
 * @return bool
 */
function pg_cart_recovery_flow_to_customer($graph, array $found)
{
    $graph = json_decode((string) $graph, true);

    foreach ((is_array($graph) && is_array($graph['nodes'] ?? null)) ? $graph['nodes'] : array() as $node) {
        if (!is_array($node) || !is_scalar($node['id'] ?? null)) {
            continue;
        }

        // The reference holds the box's id with its other characters changed,
        // and its beginning alone when it was too long.
        $id = (string) preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $node['id']);

        if (($id === $found['node']) || ($found['cut'] && (strpos($id, $found['node']) === 0))) {
            return (is_array($node['config'] ?? null) ? ($node['config']['recipient'] ?? '') : '') === 'record_person';
        }
    }

    return false;
}

/**
 * A flow's message went out: a touch of the cart, when it is still a left
 * one at the sending.
 *
 * @param int    $order_id
 * @param int    $flow_id ws_flows.id
 * @param string $channel email, sms or whatsapp
 * @param int    $sent_at
 * @return int the touch's id, 0 when nothing was written
 */
function pg_cart_recovery_flow_sent($order_id, $flow_id, $channel, $sent_at)
{
    if (((int) $order_id < 1) || ((int) $flow_id < 1) || !pg_cart_recovery_ready()) {
        return 0;
    }

    $cart = pg_cart_recovery_left_cart((int) $order_id, 0, (int) $sent_at);

    return ($cart > 0) ? pg_cart_recovery_touch($cart, $channel, 'flow', (int) $flow_id, (int) $sent_at) : 0;
}

/**
 * Called by the SMS and WhatsApp queues when a row becomes sent.
 *
 * @param string $reference the row's reference
 * @param string $channel   sms or whatsapp
 * @param int    $sent_at
 * @return int the touch's id, 0 when nothing was written
 */
function pg_cart_recovery_flow_queue_sent($reference, $channel, $sent_at)
{
    $found = pg_cart_recovery_flow_reference($reference);

    if (($found === null) || !pg_cart_recovery_ready() || !pg_schema_has('ws_flow_runs')) {
        return 0;
    }

    $run = db_item(
        "SELECT ws_flow_runs.flow_id, ws_flow_runs.context, ws_flow_versions.graph
        FROM ws_flow_runs
        INNER JOIN ws_flow_versions ON ws_flow_versions.id = ws_flow_runs.version_id
        WHERE ws_flow_runs.id = '" . $found['run_id'] . "'");

    if (!is_array($run)) {
        return 0;
    }

    $context = json_decode((string) $run['context'], true);
    $order_id = is_array($context) ? pg_cart_recovery_flow_order($context) : 0;

    if (($order_id < 1) || !pg_cart_recovery_flow_to_customer($run['graph'], $found)) {
        return 0;
    }

    return pg_cart_recovery_flow_sent($order_id, (int) $run['flow_id'], $channel, $sent_at);
}

/**
 * What an e-mail of a flow's box carries to email() so its sending leaves a
 * touch: the outcome handler the mail queue calls and its reference. Empty
 * for a run no left cart started and for a typed address. Pure.
 *
 * @param array $context ws_flow_run_context()
 * @param int   $flow_id
 * @param array $config  the box's settings
 * @return array on_outcome, outcome_ref
 */
function pg_cart_recovery_flow_mail(array $context, $flow_id, array $config)
{
    $order_id = pg_cart_recovery_flow_order($context);

    if (($order_id < 1) || ((int) $flow_id < 1) || (($config['recipient'] ?? '') !== 'record_person')) {
        return array();
    }

    return array('on_outcome' => 'cart_reminder', 'outcome_ref' => $order_id . ':' . (int) $flow_id);
}

/**
 * Called by the mail queue when a flow's reminder was sent, given up or
 * blocked (pg_mail_outcome_handlers()), and by ws_scheduled_mail() for one
 * sent at once.
 *
 * @param int    $outbox_id
 * @param string $outcome sent, failed or suppressed
 * @param string $ref     order:flow
 * @return void
 */
function pg_cart_recovery_flow_mail_sent($outbox_id, $outcome, $ref)
{
    if (($outcome === 'sent') && preg_match('/^([1-9][0-9]*):([1-9][0-9]*)$/', (string) $ref, $found)) {
        pg_cart_recovery_flow_sent((int) $found[1], (int) $found[2], 'email', time());
    }
}
