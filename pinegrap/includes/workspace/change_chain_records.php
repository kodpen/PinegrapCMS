<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a chain's step leaves a return request or a sales quote
 * in, and what can be done to one now, as its own screen decides it.
 *
 * Two declarations of a kind are read here:
 *
 * - follows (true): its changes are moves of one record, each made from the
 *   state the one before it leaves. Several of them may be steps of one
 *   chain; ws_change_chain_left() says what a move leaves. A new move of
 *   such a kind gets its line there.
 * - makes (action => kind): the action makes a record of another kind, which
 *   a later step may name as its id, "step:<position>".
 *
 * Loaded with require_once where a chain is checked and where an assistant
 * reads a record.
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
 * The columns of a record that hold something else once the move is made.
 *
 * @param string $type
 * @param array  $record the record as the steps before leave it
 * @param array  $values field => value of the step
 * @return array column => value; empty for a kind without moves
 */
function ws_change_chain_left($type, $record, $values)
{
    return ((string) $type === 'return') ? ws_change_chain_left_return($record, $values) : array();
}

/**
 * What a return's move leaves in its row, as pg_return_move(),
 * pg_return_waive_goods(), pg_return_not_sent() and pg_return_refund()
 * write it.
 *
 * @param array $record
 * @param array $values
 * @return array column => value
 */
function ws_change_chain_left_return($record, $values)
{
    $to = (string) ($values['status'] ?? '');
    $now = time();
    $note = array('decision_note' => pg_return_text((string) ($values['note'] ?? ''), PG_RETURN_NOTE_MAX));

    // The closed return stays closed and holds its goods no more.
    if ($to === 'not_sent') {
        return array('shipped_at' => 0);
    }

    if ($to === 'without_goods') {
        $approves = ((string) ($record['status'] ?? '') === 'requested');

        return array('status' => 'approved', 'goods_waived_at' => $now)
            + ($approves ? array('decided_at' => $now, 'carrier' => '', 'carrier_code' => '') : array())
            + (($approves || isset($values['note'])) ? $note : array());
    }

    $left = array('status' => $to, pg_return_stamp_column($to) => $now);

    // A parcel that arrived after all opens the return again.
    if (($to === 'received') && ((string) ($record['status'] ?? '') === 'closed')) {
        $left['closed_at'] = 0;
    }

    if (in_array($to, array('approved', 'rejected'), true)) {
        $left += $note;
    }

    if (in_array($to, array('approved', 'shipped'), true)) {
        $options = ws_ai_store_return_options($to, $values, (($to === 'approved') && !isset($values['carrier'])) ? pg_return_suggested_approval($record) : array(), array());

        if (isset($options['carrier'])) {
            $left['carrier'] = pg_return_carrier($options['carrier']);
        }

        if (($to === 'shipped') && isset($options['tracking_number'])) {
            $left['tracking_number'] = pg_return_text($options['tracking_number'], 100);
        }
    }

    return $left;
}

/**
 * Takes a checked step into what the chain's moves leave: the step before it
 * on the same record, which it needs, and the record as it leaves it.
 *
 * @param array      $moves    by reference: record => at (the last step on
 *                             it), left (column => value); refunds, order
 *                             id => the step that refunds a return of it
 * @param array      $types    ws_change_types()
 * @param array      $row      the checked row
 * @param array|null $record   as it is now, null for one not made yet
 * @param string     $own      "kind:id", or "step:<position>"
 * @param int        $position
 * @param int        $person   who asked: a return is opened as theirs
 * @return array error, after (the step it stands on, 0 for none)
 */
function ws_change_chain_followed(&$moves, $types, $row, $record, $own, $position, $person = 0)
{
    $type = (string) $row['type'];

    $action = (string) $row['action'];

    if (($type === 'erp_quote') && ($action !== 'create')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_quote_moves.php');

        return ws_quote_chain_followed($moves, $row, $record, $own, $position);
    }

    // The next payment of the invoice is laid on what this one leaves open.
    if (($type === 'erp_invoice') && ($action === 'payment')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
        $moves[$own] = array('at' => (int) $position, 'left' => ws_erp_payment_chain_left((array) ($moves[$own]['left'] ?? array()), (array) $row['fields']));

        return array('error' => '', 'after' => 0);
    }

    if (empty($types[$type]['follows']) || (($action !== 'update') && ($type !== 'return'))) {
        return array('error' => '', 'after' => 0);
    }

    $values = array_column((array) $row['fields'], 'to', 'name');

    // A return the chain opens: the steps after it are laid on it as the
    // opening, and each of them, leaves it.
    if ($type === 'return') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php');

        if ($action === 'create') {
            $moves['step:' . (int) $position] = array('at' => (int) $position, 'left' => ws_return_open_left($values, (int) $person));

            return array('error' => '', 'after' => 0);
        }

        $opened = !is_array($record) && !empty($moves[$own]['left']);
        $record = $opened ? $moves[$own]['left'] : $record;
        $refusal = $opened ? ws_return_open_next_refusal($record, $action, $values) : '';

        if (($action === 'label') && isset($moves['labels'][$own])) {
            $refusal = lang(array('string' => 'Step {var:1} already makes the label of this return.', 'vars' => $moves['labels'][$own]));
        }

        if (($action === 'return_inv') && isset($moves['return_invoices'][$own])) {
            $refusal = lang(array('string' => 'Step {var:1} already issues the return invoice of this return.', 'vars' => $moves['return_invoices'][$own]));
        }

        if ($refusal !== '') {
            return array('error' => $refusal, 'after' => 0);
        }

        if (in_array($action, array('label', 'return_inv'), true)) {
            $after = (int) ($moves[$own]['at'] ?? 0);
            $moves[($action === 'label') ? 'labels' : 'return_invoices'][$own] = (int) $position;
            $moves[$own] = array('at' => (int) $position, 'left' => (array) ($moves[$own]['left'] ?? array()));

            return array('error' => '', 'after' => $after);
        }
    }

    $after = (int) ($moves[$own]['at'] ?? 0);
    $left = (array) ($moves[$own]['left'] ?? array());
    $order = (int) ($record['order_id'] ?? 0);

    // A refund is laid on what the order had refunded when it was proposed,
    // so a second one of the chain would find that figure moved.
    if (($type === 'return') && (($values['status'] ?? '') === 'refunded') && ($order > 0)) {
        if (isset($moves['refunds'][$order])) {
            return array('after' => 0, 'error' => lang(array('string' => 'Step {var:1} already refunds a return of this order. Propose the second refund on its own, once the first one was made.', 'vars' => $moves['refunds'][$order])));
        }

        $moves['refunds'][$order] = (int) $position;
    }

    $moves[$own] = array('at' => (int) $position, 'left' => is_array($record) ? ws_change_chain_left($type, $left + $record, $values) + $left : $left);

    return array('error' => '', 'after' => $after);
}

/**
 * Whether the record a step makes by its action is one a step of this kind
 * is made on: the invoice draft of a quote for an invoice's own steps.
 *
 * @param array  $types ws_change_types()
 * @param array  $step  the earlier step: type, action
 * @param string $type  the later step's kind
 * @return bool
 */
function ws_change_chain_hands_on($types, $step, $type)
{
    $made = (string) ($types[(string) ($step['type'] ?? '')]['makes'][(string) ($step['action'] ?? '')] ?? '');

    return ($made !== '') && isset($types[$type]) && in_array($made, array((string) $type, (string) $types[$type]['tag']), true);
}

/**
 * Whether a return stands where a move leads that no status names: approved
 * without the goods, or closed with nothing sent. The rest is compared field
 * by field (ws_change_chain_already()).
 *
 * @param array $record
 * @param array $values field => value of the step
 * @return bool
 */
function ws_change_chain_return_stands($record, $values)
{
    $to = (string) ($values['status'] ?? '');

    return (($to === 'without_goods') && ((string) $record['status'] === 'approved') && pg_return_without_goods($record))
        || (($to === 'not_sent') && ((string) $record['status'] === 'closed') && ((int) $record['shipped_at'] === 0) && ((int) $record['received_at'] === 0));
}

/**
 * The move a return's step made, in the words its screen has for it.
 *
 * @param array $step ws_ai_changes
 * @return string
 */
function ws_change_chain_moved_to($step)
{
    $to = (string) (array_column((array) json_decode((string) $step['fields'], true), 'to', 'name')['status'] ?? '');

    return ($to !== '') ? ws_change_enum_label('return', $to) : lang('changed');
}

/**
 * What can be done to a return now: the moves its kind takes from here, and
 * whether its money can go back. The screen's own rules; a sum the payment
 * service would refuse is told when it is proposed.
 *
 * @param array      $return an order_returns row
 * @param array|null $viewer who asks
 * @return array status (now, may_become), refund (possible, why_not), label
 *               and ws_return_money_now()
 */
function ws_change_return_now($return, $viewer = null)
{
    $open = pg_return_refund_order_open((string) db_value("SELECT status FROM orders WHERE id = '" . (int) ($return['order_id'] ?? 0) . "'"));
    // Both promise money, which a cancelled order's cancellation gives back.
    $may = array_values(array_diff(ws_ai_store_return_moves($return), $open ? array() : array('refunded', 'without_goods')));
    $refund = in_array('refunded', $may, true);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_money.php');
    $label = ws_return_label_read($return);

    return array(
        'status' => array('now' => (string) $return['status'], 'may_become' => $may),
        'refund' => array('possible' => $refund) + ($refund ? array() : array('why_not' => $open
            ? pg_return_not_refundable_text($return)
            : lang('The order was cancelled: its money goes back with the cancellation, not with the return.'))),
        'label'  => array('possible' => ($label['why'] === '')) + (($label['why'] !== '') ? array('why_not' => $label['why']) : array()),
    ) + ws_return_money_now($return, $viewer);
}

/**
 * What can be done to a sales quote now: where it stands (an open one past
 * its day is expired) and each move it takes or why not.
 *
 * @param array    $asker    ws_change_viewer_for_id()
 * @param int      $quote_id
 * @param string[] $scopes   needs erp:read
 * @return array state and ws_quote_now(); empty for no such quote or no right
 *               to the ERP
 */
function ws_change_quote_now($asker, $quote_id, $scopes)
{
    if (empty($asker['erp']) || !in_array('erp:read', (array) $scopes, true) || !ws_change_erp_quote_load()) {
        return array();
    }

    $quote = erp_quote((int) $quote_id);

    if (!is_array($quote)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_quote_moves.php');

    return array('state' => erp_quote_state($quote)) + ws_quote_now($quote, ws_change_erp_readonly_refusal($asker, 'erp_quote'));
}
