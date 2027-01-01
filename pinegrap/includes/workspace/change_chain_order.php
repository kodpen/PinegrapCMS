<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what can be done to an order now and why not, for an assistant
 * that is to propose the steps in their order: the status it may take, the
 * shipping, and where each ERP document stands (erp_order_flow_state()), as
 * the order's own screen decides them and with the rights of the person who
 * asked.
 *
 * Loaded with require_once where an assistant reads an order.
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
 * @param array    $asker    ws_change_viewer_for_id()
 * @param int      $order_id
 * @param string[] $scopes   the permissions of the application that reads:
 *                           the documents need erp:read
 * @return array status (now, may_become), ship (possible, why_not), return
 *               (what can still come back: ws_return_open_now()), and
 *               documents for whoever may use the ERP: step, state, can
 *               (what may be done now), propose (the action it is proposed
 *               as), and why_not, warning or note (ws_order_step_words());
 *               after_cancelled, how the invoice is taken back once the order
 *               is cancelled (ws_order_after_cancel()). No amount and no name
 *               of its own; empty for no such order or no right to orders
 */
function ws_change_order_now($asker, $order_id, $scopes)
{
    $order = !empty($asker['ecommerce']) ? db_item("SELECT id, status, type FROM orders WHERE id = '" . (int) $order_id . "'") : null;

    if (!is_array($order)) {
        return array();
    }

    $status = (string) $order['status'];
    $may = array_values(array_filter(array('complete', 'exported', 'cancelled'), function ($to) use ($status) {
        return !in_array(pg_order_status_move($status, $to), array('none', 'refuse'), true);
    }));

    $addresses = ws_order_ship_addresses((int) $order_id);
    ws_order_ship_load();
    $open = 0;

    foreach ($addresses as $address) {
        $open += !empty(pg_order_ship_mark_read((int) $order_id, (int) $address['id'])['offered']) ? 1 : 0;
    }

    $why = ws_order_ship_refusal($status, $addresses, (count($addresses) > 1) ? array('address_id' => (int) $addresses[0]['id']) : array(), date('Y-m-d'));

    if (($why === '') && ($open === 0)) {
        $why = lang('Nothing of this order is left to be marked as shipped.');
    }

    $out = array(
        'status' => array('now' => $status, 'may_become' => $may),
        'ship'   => array('possible' => ($why === '')) + (($why !== '') ? array('why_not' => $why) : array('addresses_left' => $open)),
    );

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php');
    $out['return'] = ws_return_open_now((int) $order_id, $status, (string) $order['type']);

    // The label and Paraşüt's own documents ask for the order's right alone.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_label.php');
    $rows = ws_order_label_now((int) $order_id, $addresses);

    if (ws_order_parasut_road('invoice')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_parasut.php');
        $rows = array_merge($rows, ws_order_parasut_now((int) $order_id));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money.php');
    $rows = array_merge($rows, ws_order_money_now((int) $order_id, $asker));

    $out += $rows ? array('documents' => $rows) : array();

    if (empty($asker['erp']) || !in_array('erp:read', (array) $scopes, true) || !defined('ERP_ENABLED') || !ERP_ENABLED || !pg_schema_has('orders', 'erp_invoice_id')) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow_returns.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_advice.php');
    $state = erp_order_flow_state((int) $order_id);
    $steps = (array) ($state['steps'] ?? array());

    // Whoever only reads the ERP is offered nothing to do.
    $readonly = ws_change_erp_readonly_refusal($asker, 'erp_account');

    // Without a provider the card draws neither e-document; what is missing
    // is said here, so that nobody is sent to look for a button.
    if (is_array($state) && ((string) $state['provider'] === '') && !ws_order_parasut_road('invoice')) {
        $none = array('state' => 'unavailable', 'action' => '');
        $steps += array('edoc' => $none + array('label' => lang('e-Invoice or e-Archive'), 'reason' => ws_order_no_provider_text()),
            'ewaybill' => $none + array('label' => lang('e-Delivery Note'), 'reason' => ''));
    }

    foreach ($steps as $key => $step) {
        $action = ($readonly !== '') ? '' : (string) ($step['action'] ?? '');
        $propose = ($readonly !== '') ? '' : ws_order_document_action_of((string) $key, $action, erp_order_flow_return_offered($state) && (erp_order_flow_return_refusal($state) === ''));

        // A warning with names or values in it has words without them.
        $step = (isset($step['told']) ? array('reason' => $step['told']) : array()) + $step;

        // What Paraşüt writes is offered in a row of its own.
        if (($propose !== '') && (ws_order_document_road($propose) !== 'erp')) {
            $propose = $action = '';
        }

        // Paper is what the Workspace issues.
        if (($key === 'ewaybill') && !in_array((string) $step['state'], array('done', 'waiting'), true)) {
            $step = array('state' => 'unavailable', 'reason' => ws_order_ewaybill_text($state['steps']['ewaybill'] ?? null, (array) ($steps['waybill'] ?? array()))) + $step;
            $action = '';
        }

        if (($readonly !== '') && ((string) $step['state'] === 'ready')) {
            $step = array('state' => 'blocked', 'reason' => $readonly) + $step;
        }

        // Said beside another warning too, which the card's step sets aside.
        if ($propose === 'invoice') {
            $gap = ws_order_seller_gap($state);

            if (($gap !== '') && (strpos((string) $step['reason'], $gap) === false)) {
                $step = array('warn' => true, 'reason' => trim((!empty($step['warn']) ? $step['reason'] : '') . ' ' . $gap)) + $step;
            }
        }

        $words = erp_order_flow_actions()[(string) strtok($action, ':')] ?? array('');
        $out['documents'][] = array('step' => (string) $key, 'label' => (string) $step['label'], 'state' => (string) $step['state'])
            + (($action !== '') ? array('can' => (string) $words[0]) : array())
            + (($propose !== '') ? array('propose' => $propose) : array())
            + ws_order_step_words((string) $key, $step);
    }

    // What an order alone does not take yet, a chain that cancels it does.
    if (is_array($state) && ($readonly === '') && in_array('cancelled', $may, true)
        && (ws_change_check($asker, 'order', 'update', ws_change_record('order', (int) $order_id), array('status' => 'cancelled')) === '')) {
        $after = ws_order_after_cancel(ws_order_document_facts('unbill', $state, $asker));
        $out += $after ? array('after_cancelled' => $after) : array();
    }

    return $out;
}

/**
 * An order or a sales quote as ws_ai_record_present() reads it, with what can
 * be done to it now beside its fields; every other record as it was read.
 *
 * @param array    $present
 * @param array    $asker
 * @param string   $type
 * @param int      $id
 * @param string[] $scopes as ws_change_order_now()
 * @return array
 */
function ws_change_order_now_added($present, $asker, $type, $id, $scopes)
{
    if (!in_array((string) $type, array('order', 'erp_quote'), true) || isset($present['error'])) {
        return $present;
    }

    if ((string) $type === 'erp_quote') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_records.php');
        $now = ws_change_quote_now($asker, (int) $id, $scopes);
    } else {
        $now = ws_change_order_now($asker, (int) $id, $scopes);
    }

    return $now ? $present + array('can_now' => $now) : $present;
}
