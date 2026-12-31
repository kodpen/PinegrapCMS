<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the shipping label of one address of an order as an action of
 * the order kind ("label"), beside its other documents
 * (change_order_documents.php). It is made by the order screen's own write
 * (pg_shipment_label_create()), whose lock and asked row keep two presses
 * from buying two labels, and asks for the right that screen asks: the
 * shop's, not the ERP's.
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
 * What the label action would do to an order as it stands. Pure but for
 * lang().
 *
 * @param string      $status    orders.status
 * @param array[]     $addresses ws_order_ship_addresses()
 * @param array       $values    the action's fields: address_id
 * @param array|null  $check     pg_shipment_label_create_check() of the
 *                               address, null while it cannot be told
 * @param array[]     $rows      pg_shipment_label_rows() of the address
 * @return array why, key, run, made as ws_order_document_plan()
 */
function ws_order_label_plan($status, $addresses, $values, $check, $rows)
{
    $no = function ($why, $key = '', $made = null) {
        return array('why' => (string) $why, 'key' => $key, 'run' => '', 'made' => $made);
    };

    if (!$addresses) {
        return $no(lang('This order has no shipping address, so it takes no label.'));
    }

    $address_id = ws_order_ship_address_id($values, $addresses);
    $names = implode('; ', array_map('ws_order_ship_address_label', $addresses));

    if ($address_id === 0) {
        return $no(lang(array('string' => 'This order ships to more than one address: name one in address_id ({var:1}).', 'vars' => array($names))));
    }

    if (!in_array($address_id, array_map('intval', array_column($addresses, 'id')), true)) {
        return $no(lang(array('string' => 'That address is not one of this order\'s: {var:1}.', 'vars' => array($names))));
    }

    if (!empty($check['ok'])) {
        return array('why' => '', 'key' => '', 'run' => 'label', 'made' => null);
    }

    $code = (string) ($check['code'] ?? '');
    $error = (string) ($check['error'] ?? '');

    if ($code === 'label_exists') {
        $id = ws_order_label_active($rows);

        return $no($error, ($id > 0) ? 'already' : '', ($id > 0) ? array('type' => 'label', 'id' => $id) : null);
    }

    if (($code === 'not_completed') && ((string) $status === 'cancelled')) {
        return $no($error, 'order_cancelled');
    }

    // What the order's screen asks a person to confirm is confirmed there.
    if (in_array($code, array('cod_not_collected', 'asked_before', 'refunded_before_sending', 'proof_waits'), true)) {
        $error .= ' ' . lang('Look at it on the order\'s own screen, where the label can still be made.');
    }

    return $no($error);
}

/**
 * The newest label an address leaves with: made, not cancelled, not a
 * return's and not on a parcel that came back. Pure.
 *
 * @param array[] $rows pg_shipment_label_rows(), newest first
 * @return int its id, 0 for none
 */
function ws_order_label_active($rows)
{
    foreach ((array) $rows as $row) {
        if (((string) $row['state'] === 'active') && empty($row['is_return']) && empty($row['came_back'])) {
            return (int) $row['id'];
        }
    }

    return 0;
}

/**
 * ws_order_label_plan() of an order as it is now. Reads only: no service is
 * asked.
 *
 * @param int   $order_id
 * @param array $values
 * @return array why, key, run, made; state (null for no such order); facts:
 *               address (its row), driver
 */
function ws_order_label_read($order_id, $values)
{
    $status = db_value("SELECT status FROM orders WHERE id = '" . (int) $order_id . "'");
    $status = is_scalar($status) ? (string) $status : '';

    if ($status === '') {
        return array('why' => lang('Order not found.'), 'key' => '', 'run' => '', 'made' => null, 'state' => null, 'facts' => array());
    }

    $addresses = ws_order_ship_addresses($order_id);
    $address = array_column($addresses, null, 'id')[ws_order_ship_address_id($values, $addresses)] ?? null;
    $check = $address ? pg_shipment_label_create_check((int) $address['id']) : null;
    $rows = ($address && ((string) $check['code'] === 'label_exists')) ? (array) pg_shipment_label_rows((int) $address['id']) : array();

    return ws_order_label_plan($status, $addresses, $values, $check, $rows)
        + array('state' => array('order' => array('id' => (int) $order_id, 'status' => $status)), 'facts' => array('address' => $address, 'driver' => (string) ($check['driver'] ?? '')));
}

/**
 * What a person has to know before the press: who makes the label and for
 * which address, that it costs, and where it can be cancelled.
 *
 * @param array $read ws_order_label_read()
 * @return string '' when no label would be made
 */
function ws_order_label_warning($read)
{
    if ($read['run'] === '') {
        return '';
    }

    $driver = $read['facts']['driver'];
    $name = pg_shipment_label_driver_name($driver);

    return lang(array('string' => 'The label is bought from {var:1} for {var:2}, and the service may charge for it. The customer is not told of it.', 'vars' => array($name, ws_order_ship_address_label($read['facts']['address'], false))))
        . ' ' . ((pg_label_can($driver, 'cancel') && pg_label_ready($driver))
            ? lang('It is not undone from this card: it can be cancelled on the order\'s own screen while the service still allows it.')
            : lang(array('string' => 'It is not undone from here: {var:1} takes a cancellation only in its own panel.', 'vars' => array($name))));
}

/**
 * Makes the label, as the order screen's Create Label does.
 *
 * @param array $viewer
 * @param array $read   ws_order_label_read()
 * @return array ok, error, made (type, id), told, kinds
 */
function ws_order_label_write($viewer, $read)
{
    $done = pg_shipment_label_create((int) $read['facts']['address']['id'], (int) $viewer['id']);

    if (empty($done['ok'])) {
        return array('ok' => false, 'error' => (string) $done['error']);
    }

    $told = array(((string) $done['number'] !== '')
        ? lang(array('string' => 'The shipping label was created. Tracking number: {var:1}', 'vars' => array($done['number'])))
        : lang('The shipping label was created.'));

    if ((string) ($done['collect_text'] ?? '') !== '') {
        $told[] = lang(array('string' => 'The carrier collects {var:1} on delivery.', 'vars' => array($done['collect_text'])));
    }

    return array('ok' => true, 'error' => '', 'made' => array('type' => 'label', 'id' => (int) $done['id'])) + ws_change_said_told(array(array(array('label' => (int) $done['id']), $told)));
}

/**
 * The rows of what an order takes now for its labels: one an address.
 *
 * @param int     $order_id
 * @param array[] $addresses ws_order_ship_addresses()
 * @return array[] as the documents of ws_change_order_now()
 */
function ws_order_label_now($order_id, $addresses)
{
    $out = array();

    foreach ($addresses as $address) {
        $read = ws_order_label_read($order_id, array('address_id' => (int) $address['id']));
        $out[] = array('step' => 'label', 'label' => lang('Shipping Label'), 'address_id' => (int) $address['id'], 'state' => ($read['key'] === 'already') ? 'done' : (($read['run'] !== '') ? 'ready' : 'unavailable'))
            + (($read['run'] !== '') ? array('propose' => 'label') : array('why_not' => $read['why']));
    }

    return $out;
}
