<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the invoice and the delivery note of an order on a site whose
 * order documents are Paraşüt's own (parasut_order_documents_in_erp() says
 * no): the same two actions of change_order_documents.php, written as the
 * order screen's Create Invoice and E-Shipment buttons write them, with the
 * checks those buttons run and the right they ask for, the shop's.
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
 * Whether an action writes at Paraşüt through the order screen's buttons.
 *
 * @param string $action
 * @return bool
 */
function ws_order_parasut_road($action)
{
    if (!in_array((string) $action, array('invoice', 'waybill'), true) || !defined('ENABLE_PARASUT') || !ENABLE_PARASUT) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');

    return parasut_order_buttons_on() && !parasut_order_documents_in_erp();
}

/**
 * What the button would do to an order as it stands, its refusals in the
 * button's order. Pure but for lang().
 *
 * @param string $action  invoice or waybill
 * @param array  $order   orders row: id, status, contact_id,
 *                        parasut_invoice_id, parasut_shipment_id
 * @param array  $facts   erp (parasut_order_erp_invoice()), goods (lines of a
 *                        product with a tracked stock), identity (why a
 *                        shipment lacks the buyer's number, '')
 * @param array  $values  field => value
 * @return array why, key, run, made as ws_order_document_plan()
 */
function ws_order_parasut_plan($action, $order, $facts, $values)
{
    $no = function ($why, $key = '', $made = null) {
        return array('why' => (string) $why, 'key' => $key, 'run' => '', 'made' => $made);
    };

    $invoice = ($action === 'invoice');
    $kept = trim((string) ($order[$invoice ? 'parasut_invoice_id' : 'parasut_shipment_id'] ?? ''));

    if (!empty($values['address_id'])) {
        return $no(lang('Paraşüt writes one delivery note for the whole order, so no address is named.'));
    }

    if (($kept !== '') && !parasut_order_invoice_unsure($kept)) {
        return $no($invoice ? lang('This order already has a sales invoice in Paraşüt.') : lang('This order already has a shipment document in Paraşüt.'),
            'already', array('type' => 'order', 'id' => (int) $order['id']));
    }

    $button = $invoice ? 'invoice' : 'shipment';
    $why = parasut_order_status_refusal((string) $order['status'], $button);

    if ($why !== '') {
        return $no($why, ((string) $order['status'] === 'cancelled') ? 'order_cancelled' : '');
    }

    if (empty($order['contact_id'])) {
        return $no(lang('No contact is linked to this order. Please ensure billing information is complete.'));
    }

    if (!$invoice && ($facts['goods'] === 0)) {
        return $no(lang('No line of this order is a product with a tracked stock, so it takes no delivery note at Paraşüt.'));
    }

    $why = (!$invoice && ($facts['identity'] !== '')) ? $facts['identity'] : parasut_order_press_refusal($order, $button, $facts['erp']);

    // The invoice waits for a shipment that got no answer.
    if (($why === '') && $invoice) {
        $why = parasut_order_shipment_unsure_refusal((string) $order['parasut_shipment_id']);
    }

    return ($why !== '') ? $no($why) : array('why' => '', 'key' => '', 'run' => $button, 'made' => null);
}

/**
 * ws_order_parasut_plan() of an order as it is now. Paraşüt is not asked.
 *
 * @param string $action
 * @param int    $order_id
 * @param array  $values
 * @return array why, key, run, made; state (null for no such order); facts:
 *               goods, others (lines), unsure
 */
function ws_order_parasut_read($action, $order_id, $values)
{
    $order = db_item("SELECT id, status, contact_id, custom_field_1, custom_field_2, parasut_invoice_id, parasut_shipment_id FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order)) {
        return array('why' => lang('Order not found.'), 'key' => '', 'run' => '', 'made' => null, 'state' => null, 'facts' => array());
    }

    $lines = (array) db_item("SELECT COUNT(*) AS lines_all, SUM(IF(products.inventory = '1', 1, 0)) AS goods
        FROM order_items LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . (int) $order_id . "'" . pg_order_item_active_sql());
    $goods = (int) ($lines['goods'] ?? 0);
    $facts = array('erp' => parasut_order_erp_invoice($order_id), 'goods' => $goods, 'others' => (int) ($lines['lines_all'] ?? 0) - $goods, 'identity' => '',
        'unsure' => parasut_order_invoice_unsure($order[($action === 'invoice') ? 'parasut_invoice_id' : 'parasut_shipment_id']));

    if (($action === 'waybill') && !empty($order['contact_id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
        $facts['identity'] = _parasut_shipment_identity_refusal(defined('PARASUT_TC_IN_FIELD') ? PARASUT_TC_IN_FIELD : 'do not use', $order,
            pg_order_tax((int) $order_id, (int) $order['contact_id'])['tax_number']);
    }

    return ws_order_parasut_plan($action, $order, $facts, $values) + array('state' => array('order' => $order), 'facts' => $facts);
}

/**
 * What a person has to know before the press.
 *
 * @param string $action
 * @param array  $read   ws_order_parasut_read()
 * @return string '' when nothing would be written
 */
function ws_order_parasut_warning($action, $read)
{
    if ($read['run'] === '') {
        return '';
    }

    if ($action === 'invoice') {
        $text = lang('The order is invoiced in Paraşüt. Whether it goes as an e-invoice or an e-archive is decided from the buyer\'s tax number.');
    } else {
        $text = lang('An e-shipment document is created in Paraşüt for the whole order.')
            . (($read['facts']['others'] > 0) ? ' ' . lang('This order contains both shippable and non-shippable items. Only shippable (stock-tracked) items will be included in the e-shipment document.') : '');
    }

    return $text . (!empty($read['facts']['unsure']) ? ' ' . lang('The last try got no answer from Paraşüt, so it is looked for there first and written only if none is there.') : '')
        . ' ' . lang('There is no way back from here: it is cancelled only in Paraşüt.');
}

/**
 * Presses the button.
 *
 * @param string $action
 * @param int    $order_id
 * @return array ok, error, made (the order: Paraşüt's record is no record
 *               here), told
 */
function ws_order_parasut_write($action, $order_id)
{
    $notices = array();

    if ($action === 'invoice') {
        $done = parasut_create_invoice((int) $order_id, $notices);
        $id = (string) ($done['parasut_invoice_id'] ?? '');
        $told = lang(array('string' => '{var:1} created in Parasut.', 'vars' => (($done['edoc_kind'] ?? '') === 'einvoice') ? lang('E-Invoice') : lang('E-Archive')));
        $late = (($done['edoc_state'] ?? '') === 'done') ? '' : ' ' . lang('The document is still being processed at Parasut; check its status there in a few minutes.');
        $failed = lang('Parasut Invoice Error');
    } else {
        $done = parasut_create_shipment((int) $order_id, $notices);
        $id = (string) ($done['parasut_shipment_id'] ?? '');
        $told = lang('E-Shipment document created successfully in Parasut.');
        $late = '';
        $failed = lang('Parasut E-Shipment Error');
    }

    // A record Paraşüt no longer holds is said beside a refusal too.
    $notices = array_values(array_map('strval', (array) $notices));

    if (empty($done['success'])) {
        return array('ok' => false, 'error' => trim($failed . ': ' . (string) ($done['error'] ?? '') . ' ' . implode(' ', $notices)));
    }

    return array('ok' => true, 'error' => '', 'made' => array('type' => 'order', 'id' => (int) $order_id), 'told' => array_merge(array($told . ' (ID: ' . $id . ')' . $late), $notices));
}

/**
 * What an order takes now at Paraşüt, a row for each of the two.
 *
 * @param int $order_id
 * @return array[] as the documents of ws_change_order_now(); none on a site
 *                 that writes them elsewhere
 */
function ws_order_parasut_now($order_id)
{
    $out = array();

    foreach (array('invoice' => lang('Issue the Invoice'), 'waybill' => lang('Issue the Delivery Note')) as $action => $label) {
        if (!ws_order_parasut_road($action)) {
            break;
        }

        $read = ws_order_parasut_read($action, $order_id, array());
        $out[] = array('step' => $action, 'label' => $label . ' (Paraşüt)', 'state' => ($read['key'] === 'already') ? 'done' : (($read['run'] !== '') ? 'ready' : 'unavailable'))
            + (($read['run'] !== '') ? array('propose' => $action) : array('why_not' => $read['why']));
    }

    return $out;
}
