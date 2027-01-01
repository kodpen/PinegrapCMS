<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a return opened for an order ("create" of the return kind) and
 * the return's label ("label"), as changes an assistant proposes, alone or as
 * steps of one chain. Both are written by the panel's own functions
 * (pg_return_staff_record(), pg_return_create_label()), whose locks keep two
 * presses from making two; this file reads what they would do now, says it
 * before the press and refuses what the return's screen refuses. Neither
 * tells the customer's name or address: a reply names the return and the
 * order by number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * The fields a new return is opened with, beside the kind's own, which are
 * its moves.
 *
 * @return array as 'create' of ws_change_types()
 */
function ws_return_open_fields()
{
    return array(
        'order_id'      => array('ids', 'order', lang('Order'), ''),
        'lines'         => array('lines', array(100, 40), lang('Items to Return'), '', 'each'),
        'reason'        => array('enum', array_keys(pg_return_reasons()), lang('Reason'), ''),
        'customer_note' => array('long', PG_RETURN_NOTE_MAX, lang('Customer\'s note'), ''),
        'notify'        => array('bool', 0, lang('E-mail the customer that the request was received'), ''),
        'never_left'    => array('bool', 0, lang('These units never left the shop'), ''),
    );
}

/**
 * The lines asked for, by order item: "5 x 2" as a cart quote writes its
 * products. Pure.
 *
 * @param mixed $lines
 * @return array|null order item id => quantity; null when an entry is no
 *                    line or an item is named twice
 */
function ws_return_open_quantities($lines)
{
    $out = array();

    foreach (ws_ai_store_cart_quote_lines($lines) as $line) {
        $id = (int) $line['product_id'];

        if (($id <= 0) || isset($out[$id])) {
            return null;
        }

        $out[$id] = (int) $line['quantity'];
    }

    return $out;
}

/**
 * The delivery the lines asked for came in. A return is of one delivery, as
 * on the order's form. Pure but for lang().
 *
 * @param array[] $deliveries pg_return_staff_deliveries()
 * @param array   $quantities ws_return_open_quantities()
 * @return array delivery (null when refused), why
 */
function ws_return_open_delivery($deliveries, $quantities)
{
    $of = array();
    $left = array();

    foreach ((array) $deliveries as $delivery) {
        foreach ($delivery['lines'] as $line) {
            if ((int) $line['returnable'] <= 0) {
                continue;
            }

            $of[(int) $line['id']] = (int) $delivery['ship_to_id'];
            $left[] = (int) $line['id'] . ': ' . $line['name'] . ' × ' . (int) $line['returnable'];
        }
    }

    $unknown = array_diff_key((array) $quantities, $of);

    if (!$left) {
        return array('delivery' => null, 'why' => lang('All that can still come back are parts kept of a returned set. They are recorded on the order\'s own screen, not by a proposal.'));
    }

    if ($unknown || !$quantities) {
        return array('delivery' => null, 'why' => lang(array('string' => 'Name what comes back in lines, each as "order_item_id x quantity". What this order can still return: {var:1}.', 'vars' => array(implode('; ', $left)))));
    }

    $asked = array_unique(array_values(array_intersect_key($of, $quantities)));

    if (count($asked) > 1) {
        return array('delivery' => null, 'why' => lang('One return is for one delivery of the order: propose the lines of each delivery as a return of its own.'));
    }

    return array('delivery' => $deliveries[$asked[0]], 'why' => '');
}

/**
 * What opening the return would do to the order as it stands. Reads only.
 *
 * @param array $values  the action's fields
 * @param int   $user_id who presses
 * @return array why ('' when it can be opened), order (id, number), delivery
 *               (ship_to_id, breach, lines, state), quantities, at_once
 *               (received as it is recorded), mail_to
 */
function ws_return_open_read($values, $user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

    $out = array('why' => '', 'order' => array('id' => 0, 'number' => ''), 'delivery' => null, 'quantities' => array(), 'at_once' => false, 'mail_to' => '');
    $no = function ($why) use (&$out) {
        return array('why' => (string) $why) + $out;
    };

    foreach (array_keys((array) $values) as $name) {
        if (!isset(ws_return_open_fields()[$name])) {
            return $no(lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array($name, 'create'))));
        }
    }

    $orders = array_values((array) ($values['order_id'] ?? array()));
    $order = (count($orders) === 1) ? db_item("SELECT id, order_number, status, type FROM orders WHERE id = '" . (int) $orders[0] . "'") : null;

    if (count($orders) !== 1) {
        return $no(lang('Name the one order the goods are from in order_id.'));
    }

    if (!is_array($order)) {
        return $no(lang('The order could not be found.'));
    }

    $out['order'] = array('id' => (int) $order['id'], 'number' => ((string) $order['order_number'] !== '') ? (string) $order['order_number'] : (string) (int) $order['id']);

    if (!pg_returns_ready()) {
        return $no(lang('Returns are not installed yet: the database has to be updated first.'));
    }

    if (!in_array((string) $order['status'], array('complete', 'exported'), true)) {
        return $no(lang('Only a completed order can be returned.'));
    }

    $open = pg_return_staff_open($out['order']['id'], (string) $order['type'], date('Y-m-d'));
    $quantities = ws_return_open_quantities($values['lines'] ?? array());
    $of = $open['deliveries'] ? ws_return_open_delivery($open['deliveries'], $quantities) : array('delivery' => null, 'why' => $open['empty']);

    if ($of['why'] !== '') {
        return $no($of['why']);
    }

    $out['delivery'] = $of['delivery'];
    $out['at_once'] = pg_return_received_at_once($of['delivery']['state']);
    $posted = array();

    foreach ($quantities as $id => $quantity) {
        $posted['qty_' . $id] = (string) $quantity;
    }

    $asked = pg_return_staff_asked($of['delivery']['lines'], $posted);

    if ($asked['errors']) {
        return $no(reset($asked['errors']));
    }

    $out['quantities'] = $asked['quantities'];
    $checked = pg_return_create_check($out['order']['id'], (int) $of['delivery']['ship_to_id'], $asked['quantities'], (string) ($values['reason'] ?? ''),
        (string) ($values['customer_note'] ?? ''), array('source' => 'panel', 'user_id' => (int) $user_id, 'never_left' => !empty($values['never_left'])));

    if (!$checked['ok']) {
        return $no(pg_return_staff_refusal($checked['code'], $checked['error'])['message']);
    }

    if (!empty($values['notify']) && !empty($values['never_left'])) {
        return $no(lang('Nothing is asked of the customer for units that never left the shop, so no request-received e-mail is sent: leave notify out.'));
    }

    $out['mail_to'] = $out['at_once'] ? '' : pg_return_staff_mail_to($out['order']['id']);

    if (!empty($values['notify']) && ($out['mail_to'] === '')) {
        return $no($out['at_once'] ? lang('This return is recorded as received, so no request-received e-mail is sent: leave notify out.')
            : lang('The customer cannot be told by e-mail: the order has no e-mail address, or the site has no sender address.'));
    }

    return $out;
}

/**
 * What a person has to know before the press: what is recorded at once, and
 * which e-mail goes. A rule the customer is held to that this return breaks is
 * said at its tick (ws_return_open_late()).
 *
 * @param array $values
 * @param int   $user_id
 * @return string '' when no return would be opened
 */
function ws_return_open_warning($values, $user_id)
{
    $read = ws_return_open_read($values, $user_id);

    if ($read['why'] !== '') {
        return '';
    }

    $says = array();

    if ($read['at_once']) {
        $says[] = lang('There is nothing to send back. The return is recorded as received; the money is given back next.');
        $says[] = lang('What goes back into stock is said on the return\'s own screen.');
    } elseif (!empty($values['never_left'])) {
        $says[] = lang('The units never left the shop: nothing is sent back, and once the return is refunded the order no longer waits for them.');
    } elseif (!empty($values['notify'])) {
        $says[] = lang('The customer is sent the request-received e-mail.');
    } else {
        $says[] = lang('The customer is not told by e-mail that the return was opened.');
    }

    return implode(' ', $says);
}

/**
 * The tick a return needs that the customer could not ask for from their
 * account ('shows' of the kind's choice "late").
 *
 * @param string $action
 * @param int    $record_id
 * @param array  $values
 * @return array|null off, on
 */
function ws_return_open_late($action, $record_id, $values)
{
    $read = ws_return_open_read($values, 0);
    $text = $read['delivery'] ? pg_return_staff_breach_text($read['delivery']['breach']) : '';

    if ($text === '') {
        return null;
    }

    return array('off' => $text . ' ' . lang('The customer could not ask for this return from their account.'), 'on' => lang('The return is opened all the same: staff are not held to the customer\'s timing rules.'));
}

/**
 * Whether the late return was opened knowingly, for the decision ('said').
 *
 * @param bool  $set
 * @param array $facts
 * @return string
 */
function ws_return_open_late_said($set, $facts)
{
    return $set ? lang('Opened although the customer could not ask for it from their account.') : '';
}

/**
 * Opens the return, as the order's Record a Return Request form does.
 *
 * @param array $viewer
 * @param array $values
 * @return array ok, error, id, told, kinds
 */
function ws_return_open_write($viewer, $values)
{
    $read = ws_return_open_read($values, (int) $viewer['id']);

    if ($read['why'] !== '') {
        return array('ok' => false, 'error' => $read['why'], 'id' => 0);
    }

    $done = pg_return_staff_record($read['order']['id'], (int) $read['delivery']['ship_to_id'], $read['quantities'], (string) $values['reason'],
        (string) ($values['customer_note'] ?? ''), array('notify' => !empty($values['notify']), 'user_id' => (int) $viewer['id'], 'never_left' => !empty($values['never_left'])));

    if (!$done['ok']) {
        return array('ok' => false, 'error' => pg_return_staff_refusal($done['code'], $done['error'])['message'], 'id' => 0);
    }

    return array('ok' => true, 'error' => '', 'id' => (int) $done['id']) + ws_change_said_told(array(array(array('order' => (int) $read['order']['id']), array(
        lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => array((int) $done['id'], $read['order']['number']))) . '. ' . pg_return_staff_notice($done)))));
}

/**
 * The return a step that died had already opened: by the same person, of the
 * same order and the very same lines, since the step began.
 *
 * @param array $values
 * @param int   $user_id
 * @param int   $began   unix time the step began
 * @return array|null type, id
 */
function ws_return_open_already($values, $user_id, $began)
{
    $order_id = (int) (array_values((array) ($values['order_id'] ?? array()))[0] ?? 0);
    $quantities = array_filter((array) ws_return_open_quantities($values['lines'] ?? array()));

    if (($order_id <= 0) || !$quantities || ((int) $began <= 0)) {
        return null;
    }

    $rows = db_items("SELECT order_returns.id, order_return_items.order_item_id, order_return_items.quantity
        FROM order_returns INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        WHERE order_returns.order_id = '" . $order_id . "' AND order_returns.source = 'panel' AND order_returns.requested_by = '" . (int) $user_id . "'
            AND order_returns.requested_at >= '" . (int) $began . "'
        ORDER BY order_returns.id");
    $returns = array();

    foreach ((array) $rows as $row) {
        $returns[(int) $row['id']][(int) $row['order_item_id']] = (int) $row['quantity'];
    }

    foreach ($returns as $id => $lines) {
        if ($lines == $quantities) {
            return array('type' => 'return', 'id' => $id);
        }
    }

    return null;
}

/**
 * The return as the opening leaves it, for the steps after it in a chain:
 * they are checked against it when the chain is proposed. Its id is no
 * return's, so nothing of another one is read for it (an order screen's own
 * return label carries 0).
 *
 * @param array $values
 * @param int   $user_id
 * @return array columns of order_returns; empty when none would be opened
 */
function ws_return_open_left($values, $user_id)
{
    $read = ws_return_open_read($values, $user_id);

    if ($read['why'] !== '') {
        return array();
    }

    $now = time();

    return array('id' => -1, 'order_id' => $read['order']['id'], 'ship_to_id' => (int) $read['delivery']['ship_to_id'],
        'status' => $read['at_once'] ? 'received' : 'requested', 'reason' => (string) $values['reason'], 'source' => 'panel', 'decision_note' => '',
        'carrier' => '', 'carrier_code' => '', 'tracking_number' => '', 'requested_at' => $now, 'decided_at' => $read['at_once'] ? $now : 0, 'goods_waived_at' => 0, 'shipped_at' => 0,
        'received_at' => $read['at_once'] ? $now : 0, 'refunded_at' => 0, 'closed_at' => 0, 'refund_amount' => 0, 'refund_unclear' => 0, 'exchange_order_id' => 0)
        + (!empty($values['never_left']) ? array('items' => array(array('never_left' => true))) : array());
}

/**
 * Why a step on a return its chain opens cannot be made as the steps before
 * it leave that return.
 *
 * @param array  $left   ws_return_open_left() with the moves since
 * @param string $action update | label | return_inv
 * @param array  $values
 * @return string '' when it can
 */
function ws_return_open_next_refusal($left, $action, $values)
{
    if ($action === 'label') {
        return ws_return_label_read($left)['why'];
    }

    if ($action === 'return_inv') {
        return lang('A return invoice is proposed once the return is opened and can be refunded.');
    }

    $to = (string) ($values['status'] ?? '');

    // The amount is worked out from the return's own lines, tax and earlier
    // refunds, which are there to be read once it is.
    if ($to === 'refunded') {
        return lang('A refund is proposed once the return is opened: read the return then, for the amount it gives back.');
    }

    $refusal = ws_ai_store_return_refusal((string) $left['status'], $values, ws_ai_store_return_moves($left));

    if (($refusal === '') && ($to === 'approved')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_never_left.php');
        $refusal = pg_return_never_left_approval_refusal($left);
    }

    if (($refusal === '') && ($to === 'approved')) {
        $options = ws_ai_store_return_options($to, $values, isset($values['carrier']) ? array() : pg_return_suggested_approval($left), array());
        $refusal = pg_return_approval_needs_note($options, pg_return_send_address()) ? pg_return_approval_note_text() : '';
    }

    return $refusal;
}

/**
 * The lines of a new return as its card names them, each with the event date
 * it reserved.
 *
 * @param mixed $lines
 * @return string
 */
function ws_return_open_lines_text($lines)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_receipt.php');

    $quantities = (array) ws_return_open_quantities($lines);
    $names = pg_withdrawal_line_names(array_keys($quantities));
    $out = array();

    foreach ($quantities as $id => $quantity) {
        $name = (string) ($names[$id] ?? '');
        $out[] = (($name !== '') ? $name : lang('Deleted product')) . ' × ' . $quantity;
    }

    return implode('; ', $out);
}

/**
 * What an order can give back now, for whoever proposes a return of it: the
 * lines by order item, each delivery's timing, and nobody's name.
 *
 * @param int    $order_id
 * @param string $status   orders.status
 * @param string $type     orders.type
 * @return array possible, why_not or deliveries (lines: order_item_id,
 *               product, returnable, never_left_up_to of a line sent in
 *               part; late)
 */
function ws_return_open_now($order_id, $status, $type)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_receipt.php');

    if (!pg_returns_ready() || !in_array((string) $status, array('complete', 'exported'), true)) {
        return array('possible' => false, 'why_not' => pg_returns_ready() ? lang('Only a completed order can be returned.') : lang('Returns are not installed yet: the database has to be updated first.'));
    }

    $open = pg_return_staff_open((int) $order_id, (string) $type, date('Y-m-d'));

    if (!$open['deliveries']) {
        return array('possible' => false, 'why_not' => $open['empty']);
    }

    $deliveries = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_never_left.php');

    foreach ($open['deliveries'] as $delivery) {
        $lines = array();
        $kept = array();
        $rooms = pg_return_never_left_rooms($order_id, $delivery['lines']);

        foreach ($delivery['lines'] as $line) {
            foreach ($line['kept_parts'] ?? array() as $part) {
                $kept[] = array('set' => (string) $line['name'], 'part' => (string) $part['name'], 'returnable' => (int) $part['open']);
            }

            if ((int) $line['returnable'] > 0) {
                $lines[] = array('order_item_id' => (int) $line['id'], 'product' => pg_withdrawal_line_name($line['name'], $line['event'] ?? ''), 'returnable' => (int) $line['returnable'])
                    + (!empty($rooms[(int) $line['id']]['asks']) ? array('never_left_up_to' => $rooms[(int) $line['id']]['most']) : array());
            }
        }

        $late = pg_return_staff_breach_text($delivery['breach']);
        // The kept parts of a returned set are recorded on the order's Returns
        // card, not by a proposal.
        $deliveries[] = array('lines' => $lines) + ($kept ? array('kept_parts_recorded_on_the_order_screen' => $kept) : array()) + (($late !== '') ? array('late' => $late) : array());
    }

    return array('possible' => true, 'deliveries' => $deliveries);
}

/**
 * What the label action would do to a return as it stands. Reads only: no
 * service is asked.
 *
 * @param array|null $return an order_returns row
 * @return array why, driver, made (type, id of the active label it has)
 */
function ws_return_label_read($return)
{
    $no = function ($why, $made = null) {
        return array('why' => (string) $why, 'driver' => '', 'made' => $made);
    };

    if (!is_array($return)) {
        return $no(lang('The return could not be found.'));
    }

    if (pg_return_without_goods($return)) {
        return $no(lang('Nothing has to be sent back for this return.'));
    }

    if (!pg_shipment_labels_ready() || !pg_shipment_labels_link_returns()) {
        return $no(lang('Run the software update first: the table for shipping labels is missing.'));
    }

    $rows = pg_shipment_label_rows((int) $return['ship_to_id']);
    $plan = pg_shipment_label_return_plan($return, $rows, pg_shipment_label_drivers());

    if ($plan['label_id'] > 0) {
        return $no($plan['error'], array('type' => 'label', 'id' => (int) $plan['label_id']));
    }

    // What the return's screen asks a person to confirm is confirmed there.
    if (($plan['driver'] === '') && ((string) $return['status'] === 'approved') && pg_shipment_label_asked_pick($rows, (int) $return['id'])) {
        $plan['error'] .= ' ' . lang('Look at it on the return\'s own screen.');
    }

    return array('why' => ($plan['driver'] === '') ? (string) $plan['error'] : '', 'driver' => (string) $plan['driver'], 'made' => null);
}

/**
 * The check of the action.
 *
 * @param array|null $return
 * @param array      $values
 * @return string
 */
function ws_return_label_refusal($return, $values)
{
    foreach (array_keys((array) $values) as $name) {
        return lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array($name, 'label')));
    }

    return ws_return_label_read($return)['why'];
}

/**
 * What a person has to know before the press: who makes the label, that it
 * may cost, that the customer is mailed, and where it is cancelled.
 *
 * @param array|null $return null for a return the chain has yet to open,
 *                           whose service follows from its approval
 * @return string '' when no label would be made
 */
function ws_return_label_warning($return)
{
    $read = is_array($return) ? ws_return_label_read($return) : array('why' => '', 'driver' => '');

    if ($read['why'] !== '') {
        return '';
    }

    $driver = $read['driver'];

    if ($driver === '') {
        return lang('The return label is bought from the approval\'s carrier, and the service may charge for it. Its code is sent to the customer by e-mail.')
            . ' ' . lang('It is not undone from this card: it can be cancelled on the order\'s own screen while the service still allows it.');
    }

    $name = pg_shipment_label_driver_name($driver);

    return lang(array('string' => 'A return label is created with {var:1}; the service may charge for it. Its code is sent to the customer by e-mail.', 'vars' => array($name)))
        . ' ' . ((pg_label_can($driver, 'cancel') && pg_label_ready($driver))
            ? lang('It is not undone from this card: it can be cancelled on the order\'s own screen while the service still allows it.')
            : lang(array('string' => 'It is not undone from here: {var:1} takes a cancellation only in its own panel.', 'vars' => array($name))));
}

/**
 * Makes the label, as the return screen's Create Return Label does.
 *
 * @param array      $viewer
 * @param array|null $return
 * @return array ok, error, id, made (type, id), told, kinds
 */
function ws_return_label_write($viewer, $return)
{
    $id = is_array($return) ? (int) $return['id'] : 0;
    $why = ws_return_label_read($return)['why'];

    if ($why !== '') {
        return array('ok' => false, 'error' => $why, 'id' => $id);
    }

    $done = pg_return_create_label($id, (int) $viewer['id']);

    if (!$done['ok']) {
        return array('ok' => false, 'error' => (string) $done['error'], 'id' => $id);
    }

    if ((string) $done['code'] === '') {
        $told = lang('The return label was created, but the service gave no return code: the customer was not told by e-mail.');
    } elseif ($done['mailed']) {
        $told = lang(array('string' => 'The return label was created. Its return code {var:1} was sent to the customer by e-mail.', 'vars' => array($done['code'])));
    } else {
        $told = pg_return_mail_failure_text(lang(array('string' => 'The return label was created with the return code {var:1}, but the e-mail to the customer could not be sent.', 'vars' => array($done['code']))), (string) $done['mail_error']);
    }

    return array('ok' => true, 'error' => '', 'id' => $id, 'made' => array('type' => 'label', 'id' => (int) $done['id'])) + ws_change_said_told(array(array(array('label' => (int) $done['id']), array($told))));
}
