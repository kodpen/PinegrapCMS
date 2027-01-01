<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - one job for many orders as a card of rows (bulk_work.php): the
 * invoice, the delivery note, the shipping label and the shipped mark, a row
 * for each order and step.
 *
 * A row is checked and written by the functions of the single change
 * (change_order_documents.php, change_order_label.php, change_order_ship.php),
 * so it does what the order's own button does, for the person who pressed.
 * Nothing of it is undone from the card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Labels a card buys at most: what Create Labels asks of a carrier a run
// (pg_shipment_label_bulk_create()).
define('WS_BULK_ORDERS_LABELS', 20);

/**
 * The steps a card takes, in the order an order's rows are worked. Pure.
 *
 * @return string[]
 */
function ws_bulk_orders_actions()
{
    return array('invoice', 'waybill', 'label', 'ship');
}

/**
 * The steps a call asks for, or why it is not one. Pure but for lang().
 *
 * @param array $bulk operation (run), value: names with commas between
 * @return array error, actions
 */
function ws_bulk_orders_asked($bulk)
{
    $value = $bulk['value'] ?? '';
    $names = is_array($value) ? array_filter($value, 'is_string') : preg_split('/[\s,;]+/', is_scalar($value) ? (string) $value : '', -1, PREG_SPLIT_NO_EMPTY);
    $names = array_map('strtolower', array_map('trim', $names));

    if (((string) ($bulk['action'] ?? 'update') !== 'update') || ((string) ($bulk['operation'] ?? '') !== 'run') || !$names || array_diff($names, ws_bulk_orders_actions())) {
        return array('error' => lang(array('string' => 'Many orders at once take action update, operation run and value, one or more of: {var:1}. Anything else about an order is a change of its own.', 'vars' => implode(', ', ws_bulk_orders_actions()))), 'actions' => array());
    }

    return array('error' => '', 'actions' => array_values(array_intersect(ws_bulk_orders_actions(), $names)));
}

/**
 * The orders a call names, by their ids or by a filter, oldest first. A cart
 * is never one, and a cancelled order only where its status is asked for.
 *
 * @param array $bulk  ids, or filter: status, from, to (days), paid
 * @param int   $limit
 * @return array error, orders: id => id, number, name, total (base
 *               minor units, for a sum), money (in the order's own currency)
 */
function ws_bulk_orders_find($bulk, $limit)
{
    $fail = function ($error) {
        return array('error' => $error, 'orders' => array());
    };
    $where = array("orders.status <> 'incomplete'");
    $filter = $bulk['filter'] ?? null;
    $filter = (is_string($filter) && (trim($filter) !== '')) ? json_decode($filter, true) : $filter;
    $ids = $bulk['ids'] ?? array();
    $ids = is_array($ids) ? $ids : preg_split('/[\s,;]+/', (string) $ids, -1, PREG_SPLIT_NO_EMPTY);
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if ($ids) {
        $where = array("orders.id IN ('" . implode("','", array_slice($ids, 0, $limit + 1)) . "')");
    } elseif (!is_array($filter) || !$filter || array_diff(array_keys($filter), array('status', 'from', 'to', 'paid'))) {
        return $fail(lang('Name the orders with ids, or with filter: status, from and to (the days they were placed on), paid (true or false).'));
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/search_ai.php');
        $status = strtolower(trim(is_scalar($filter['status'] ?? null) ? (string) $filter['status'] : ''));

        if (($status !== '') && !in_array($status, ws_search_ai_order_statuses(), true)) {
            return $fail(lang(array('string' => 'An order\'s status is one of: {var:1}.', 'vars' => implode(', ', ws_search_ai_order_statuses()))));
        }

        $range = ws_search_ai_range($filter);

        if ($range['error'] !== '') {
            return $fail($range['error']);
        }

        $times = ws_search_ai_range_times($range['from'], $range['to']);
        $where[] = ($status !== '') ? "orders.status = '" . e($status) . "'" : "orders.status <> 'cancelled'";

        if ($times['start'] > 0) {
            $where[] = "orders.order_date >= '" . (int) $times['start'] . "'";
        }

        if ($times['end'] > 0) {
            $where[] = "orders.order_date < '" . (int) $times['end'] . "'";
        }

        if (isset($filter['paid']) && ($filter['paid'] !== '')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_paid.php');
            $paid = filter_var($filter['paid'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($paid === null) {
                return $fail(lang('paid is true or false.'));
            }

            $where[] = $paid ? pg_order_paid_access_settled_sql() : 'NOT COALESCE(' . pg_order_paid_access_settled_sql() . ', 0)';
        }
    }

    $rows = db_items("SELECT orders.id, orders.order_number, orders.billing_first_name, orders.billing_last_name, orders.billing_company, orders.total, " . (pg_order_charged_ready() ? 'orders.charged_currency, ' : '') . pg_order_base_sql('orders.total') . " AS base_total
        FROM orders WHERE " . implode(' AND ', $where) . " ORDER BY orders.order_date, orders.id LIMIT " . ((int) $limit + 1));
    $orders = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        $name = trim($row['billing_first_name'] . ' ' . $row['billing_last_name']);
        $orders[(int) $row['id']] = array('id' => (int) $row['id'], 'number' => (string) $row['order_number'],
            'name' => ($name !== '') ? $name : trim((string) $row['billing_company']), 'total' => (int) round((float) $row['base_total']),
            'money' => ws_order_money_out($row, (int) $row['total']));
    }

    $gone = array_diff($ids, array_keys($orders));

    if ($gone && (count($orders) <= $limit)) {
        return $fail(lang('Order not found.') . ' (id ' . implode(', ', $gone) . ')');
    }

    return array('error' => $orders ? '' : lang('No order is so. Say so in the answer.'), 'orders' => $orders);
}

/**
 * The fields of each row a step of one order takes: one row, or one for each
 * of its shipping addresses where the step goes to an address and none is
 * named; a tracking number is never spread over several.
 *
 * @param string $action
 * @param int    $order_id
 * @param array  $given    address_id, parcels, ship_date
 * @return array[]
 */
function ws_bulk_orders_fields($action, $order_id, $given)
{
    $fields = array_intersect_key((array) $given, array_flip(($action === 'ship') ? array('address_id', 'parcels', 'ship_date') : (($action === 'invoice') ? array() : array('address_id'))));
    $addresses = array();

    if (($action === 'invoice') || isset($fields['address_id'])) {
        return array($fields);
    }

    if ($action !== 'waybill') {
        $addresses = array_column(ws_order_ship_addresses($order_id), 'id');
    } elseif (defined('ERP_ENABLED') && ERP_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybill_addresses.php');
        $read = erp_waybill_addresses_read($order_id);
        $addresses = $read['several'] ? (array) $read['missing'] : array();
    }

    // A tracking number belongs to one address's parcel, and its customer is
    // mailed it: given without an address, the step names none either and is
    // refused with the addresses to choose from (ws_order_ship_refusal()).
    if ((count($addresses) < 2) || !empty($fields['parcels'])) {
        return array($fields);
    }

    return array_map(function ($id) use ($fields) {
        return array('address_id' => (int) $id) + $fields;
    }, array_values($addresses));
}

/**
 * Why a card of many buys no label for an address its order's own button
 * would: Create Labels passes over one with a tracking number.
 *
 * @param string  $action
 * @param array[] $fields the row's, as stored: name, to
 * @return string
 */
function ws_bulk_orders_refused($action, $fields)
{
    $address = (int) (array_column((array) $fields, 'to', 'name')['address_id'] ?? 0);

    if (($action !== 'label') || ($address <= 0)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');

    return pg_shipment_label_bulk_numbered_refusal((int) db_value("SELECT COUNT(*) FROM shipping_tracking_numbers WHERE ship_to_id = '" . $address . "'"));
}

/**
 * What a row does, as the person reads it before the press.
 *
 * @param string  $action
 * @param array   $order  ws_bulk_orders_find()
 * @param array[] $fields as stored
 * @return string
 */
function ws_bulk_orders_does($action, $order, $fields)
{
    $values = array_column((array) $fields, 'to', 'name');
    $parts = array(ws_bulk_orders_labels()[$action]);
    $addresses = ($action === 'invoice') ? array() : array_column(ws_order_ship_addresses($order['id']), null, 'id');

    if ((count($addresses) > 1) && isset($addresses[(int) ($values['address_id'] ?? 0)])) {
        $parts[] = ws_order_ship_address_label($addresses[(int) $values['address_id']], false);
    }

    if ($action === 'invoice') {
        $parts[] = (string) $order['money'];
    } elseif ($action === 'label') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_label.php');
        $driver = (string) ws_order_label_read($order['id'], $values)['facts']['driver'];
        $parts[] = lang(array('string' => '{var:1} may charge for it', 'vars' => ($driver !== '') ? pg_shipment_label_driver_name($driver) : lang('The carrier')));
    } elseif ($action === 'ship') {
        foreach (array('parcels', 'ship_date') as $name) {
            $parts[] = !empty($values[$name]) ? ws_change_show('order', $name, $values[$name], 80) : '';
        }

        $parts[] = ws_order_ship_mail_warning($order['id'], (int) ($values['address_id'] ?? 0));
    }

    return implode(' · ', array_filter(array_map('strval', $parts), 'strlen'));
}

/**
 * The steps by the names of the order screen's buttons.
 *
 * @return array action => label
 */
function ws_bulk_orders_labels()
{
    return array_intersect_key(ws_order_document_labels(), array_flip(ws_bulk_orders_actions())) + array('ship' => lang('Mark as shipped'));
}

/**
 * Checks the card for the person who will press it (ws_bulk_work_input()): a
 * step they may not take refuses the whole, an order that does not take it is
 * a row marked refused, with its reason.
 *
 * @return array ok, error, spec, matched, sample
 */
function ws_bulk_orders_input($asker, $bulk, $for_proposal = false)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'spec' => null, 'matched' => 0, 'sample' => array());
    };
    $asked = ws_bulk_orders_asked($bulk);

    foreach (($asked['error'] === '') ? $asked['actions'] : array() as $action) {
        $why = ($action === 'ship') ? '' : ws_order_documents_refused($asker, 'order', $action);
        $asked['error'] = ($asked['error'] !== '') ? $asked['error'] : $why;
    }

    if ($asked['error'] !== '') {
        return $fail($asked['error']);
    }

    $found = ws_bulk_orders_find($bulk, WS_BULK_CREATE_MAX);
    $values = $bulk['values'] ?? array();
    $values = is_string($values) ? json_decode($values, true) : $values;

    if ($found['error'] !== '') {
        return $fail($found['error']);
    }

    if (!is_array($values) || array_diff(array_map('intval', array_keys($values)), array_keys($found['orders']))) {
        return $fail(lang('values is an object of order id => {address_id, parcels, ship_date}, for orders of this card.'));
    }

    $over = lang(array('string' => 'One card takes at most {var:1} rows, a row for each order and step. Ask for fewer orders or for one step at a time.', 'vars' => WS_BULK_CREATE_MAX));

    if ((count($found['orders']) * count($asked['actions'])) > WS_BULK_CREATE_MAX) {
        return $fail($over);
    }

    $rows = array();
    $sample = array();
    $refused = array();
    $labels = 0;

    foreach ($found['orders'] as $id => $order) {
        $called = trim('#' . $order['number'] . ' ' . $order['name']);

        foreach ($asked['actions'] as $action) {
            foreach (ws_bulk_orders_fields($action, $id, (array) ($values[$id] ?? array())) as $fields) {
                $checked = ws_changes_input(array(array('type' => 'order', 'action' => $action, 'id' => $id, 'fields' => $fields)), (int) $asker['id'], 0, 0, $for_proposal);
                $why = $checked['ok'] ? ws_bulk_orders_refused($action, $checked['rows'][0]['fields']) : preg_replace('/^changes\[0\]: /', '', (string) $checked['error']);

                if (($why === '') && ($action === 'label') && (++$labels > WS_BULK_ORDERS_LABELS)) {
                    $why = lang(array('string' => 'One card buys at most {var:1} labels. Ask for the others once these are made.', 'vars' => WS_BULK_ORDERS_LABELS));
                }

                if ($why !== '') {
                    $refused[] = array('label' => $called, 'from' => '', 'to' => ws_bulk_orders_labels()[$action] . ': ' . $why, 'row' => 0, 'state' => 'refused');
                    continue;
                }

                $key = count($rows) + 1;
                $rows[$key] = array('id' => $id, 'number' => $order['number'], 'action' => $action, 'fields' => $checked['rows'][0]['fields'], 'total' => $order['total']);
                $sample[] = array('label' => $called, 'row' => $key, 'from' => '', 'to' => ws_bulk_orders_does($action, $order, $rows[$key]['fields']));
            }
        }
    }

    if (!$rows) {
        return $fail(lang(array('string' => 'None of these rows may be proposed. The first: {var:1}', 'vars' => $refused[0]['label'] . ': ' . $refused[0]['to'])));
    }

    // An order of several addresses takes a row for each.
    if (count($rows) > WS_BULK_CREATE_MAX) {
        return $fail($over);
    }

    return array('ok' => true, 'error' => '', 'matched' => count($rows), 'sample' => array_merge($sample, $refused), 'spec' => array(
        'type' => 'order', 'action' => 'update', 'scope' => 'work', 'operation' => 'run', 'field' => '', 'fields' => array(), 'rows' => $rows));
}

/**
 * A count of rows in words (ws_bulk_work_count()).
 *
 * @param string $what order:update, and :ask or :done
 * @return string
 */
function ws_bulk_orders_count($what, $count)
{
    $vars = array('vars' => (int) $count, 'suffix' => ((int) $count === 1) ? '' : 's');
    $texts = array(
        'order:update'      => lang(array('string' => '{var:1} step{suffix:1} on orders') + $vars),
        'order:update:ask'  => lang(array('string' => 'This does {var:1} step{suffix:1} on orders, one after another, and none of them is undone from here. Go on?') + $vars),
        'order:update:done' => lang(array('string' => '{var:1} step{suffix:1} done.') + $vars),
    );

    return $texts[(string) $what] ?? '';
}

/**
 * The card's heading: how many rows of each step, on how many orders of how
 * much. The decision, where some of its readers may not open the orders, says
 * the steps without the amount.
 *
 * @return string
 */
function ws_bulk_orders_summary($spec, $values = true)
{
    $rows = (array) ($spec['rows'] ?? array());
    $steps = array();

    foreach (array_count_values(array_column($rows, 'action')) as $action => $count) {
        $steps[] = (ws_bulk_orders_labels()[$action] ?? $action) . ' (' . $count . ')';
    }

    $totals = array_column($rows, 'total', 'id');

    return implode(', ', $steps) . ' · ' . lang(array('string' => '{var:1} order{suffix:1}', 'vars' => count($totals), 'suffix' => (count($totals) === 1) ? '' : 's'))
        . ($values ? ' · ' . lang('Total') . ': ' . ws_money_out(array_sum($totals)) : '');
}

/**
 * What a person has to know before the press, of the steps still waiting.
 *
 * @return string
 */
function ws_bulk_orders_warning($spec, $state)
{
    $open = array_intersect_key((array) ($spec['rows'] ?? array()), array_flip(ws_bulk_work_open($spec, $state)));
    $said = array();

    foreach (array_unique(array_column($open, 'action')) as $action) {
        $said[] = ($action === 'ship') ? lang('A shipped mark is not undone from this card.') : ws_order_document_way_back($action);
    }

    return implode(' ', $said);
}

/**
 * The rows one reader sees, those left out with them: whoever may see orders,
 * the asker all of them and anybody else the first few. A waiting row brings
 * the question its press asks, a written one what it made to who may read that
 * (ws_change_said_row()).
 *
 * @return array rows
 */
function ws_bulk_orders_rows_for($viewer, $row, $spec, $rows, $asker)
{
    $one = (array) (array_values((array) ($spec['rows'] ?? array()))[0] ?? array());

    if (!$one || !ws_change_sees($viewer, 'order', (string) (ws_change_types()['order']['right'] ?? 'ecommerce'), ws_bulk_work_single($row, $spec, $one))) {
        return array();
    }

    $rows = array_values($asker ? $rows : array_slice($rows, 0, WS_BULK_SAMPLE));
    $went = (array) (json_decode((string) ($row['snapshot'] ?? ''), true)['rows'] ?? array());

    // What a row's own press asks first.
    foreach ($rows as &$shown) {
        if (!ws_change_said_row($viewer, (array) ($went[(int) ($shown['row'] ?? 0)] ?? array()), $asker)) {
            $shown['why'] = '';
        }

        if ((($shown['state'] ?? '') === '') && isset($spec['rows'][(int) ($shown['row'] ?? 0)])) {
            $shown['asks'] = ws_bulk_orders_warning(array('rows' => array(1 => $spec['rows'][(int) $shown['row']])), array());
        }
    }

    return $rows;
}

/**
 * Settles the rows a killed run left uncertain (ws_bulk_step(), under its
 * lock): a document the order has now was written, an invoice or a delivery
 * note it has not was not. A label or a shipped mark nobody can tell stays
 * uncertain; none is written again.
 *
 * @param array $state by reference
 */
function ws_bulk_orders_settle($viewer, $spec, &$state)
{
    foreach ((array) ($state['rows'] ?? array()) as $key => $went) {
        $row = $spec['rows'][$key] ?? null;

        if (($went[0] !== 'lost') || !$row || ($row['action'] === 'ship')) {
            continue;
        }

        // Not theirs to read any more: the row stays uncertain.
        if (ws_order_documents_refused($viewer, 'order', $row['action']) !== '') {
            continue;
        }

        if (ws_order_documents_already($viewer, $row['action'], (int) $row['id'], array_column($row['fields'], 'to', 'name'))) {
            $state['rows'][$key] = array('done', lang('The work stopped at this row, and the order has the document.'), array('order' => (int) $row['id']));
        } elseif ($row['action'] !== 'label') {
            $state['rows'][$key] = array('failed', lang('The work stopped at this row before the document was written. Ask for it again.'));
        }
    }

    $state = ws_bulk_work_tally($state) + $state;
}

/**
 * Why Pinegrap AI may not propose the card (ws_bulk_work_refusal()): the
 * permission to read orders its application lacks, or an id it did not read.
 *
 * @return string
 */
function ws_bulk_orders_refusal($bulk, $seen, $scopes)
{
    if (!in_array('orders:read', $scopes, true)) {
        return 'Pinegrap AI\'s application lacks the permission orders:read. Tell the person who asked that an administrator grants it on the Pinegrap AI row of Site Settings > Assistants and agents, and propose nothing of this kind.';
    }

    $ids = is_array($bulk['ids'] ?? null) ? $bulk['ids'] : preg_split('/[\s,;]+/', (string) ($bulk['ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);

    foreach ($ids as $id) {
        if (!in_array('order:' . (int) $id, $seen, true)) {
            return 'Do not guess ids. Name the orders with filter, or find them with search_records first, then call propose_bulk_change again.';
        }
    }

    return '';
}

/**
 * What Pinegrap AI and an application are told of a card of orders.
 *
 * @return string
 */
function ws_bulk_orders_guide()
{
    return 'One job for many orders (invoice them, issue delivery notes, make labels, mark them shipped) is one call: type order, action update, operation run, value the steps with commas between, of invoice, waybill (the delivery note), label and ship; which orders by filter, a JSON object of status, from and to (the days they were placed on, YYYY-MM-DD) and paid (true or false), or by ids; '
        . 'values, when an order has details of its own: a JSON object of order id => {address_id, parcels: [{number, carrier}], ship_date}. "Invoice and label today\'s paid orders" is filter {"from": today, "to": today, "paid": true} and value invoice,label. '
        . 'It makes one card with a row for each order and step, at most ' . WS_BULK_CREATE_MAX . ' rows and ' . WS_BULK_ORDERS_LABELS . ' labels; an order that does not take a step comes back in left_out with its reason: say it. To correct one row, propose_change that order and step alone: its row leaves the card and the others stay. ';
}
