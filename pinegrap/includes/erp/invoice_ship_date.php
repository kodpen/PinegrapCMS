<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the ship date an order's documents state, and the order's own.
 *
 * The invoice copies the day the order's goods left when it is written
 * (erp_order_shipment()), and the e-document sends that copy. An invoice of
 * an order nobody has sent holds none and takes the day once the goods go.
 * While no provider has the document, a ship date corrected on the order is
 * taken over by the invoice. A date the order did not hold just
 * before the correction came from somewhere else (a delivery note), so it is
 * left alone, and the screens say that the two differ. A document that went,
 * a cancelled invoice and a delivery note keep their date.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * The date an invoice takes when its order's ship date was saved. Pure.
 *
 * @param string $invoice_date  erp_invoices.shipment_date
 * An invoice written before the goods were asked about may hold checkout's
 * estimate. The day they really leave replaces it; until then it is kept.
 *
 * @param string $before        erp_order_shipment()'s date before the save
 * @param string $after         The same after it
 * @param string $estimate      The ship date the order held before the save
 *                              though nothing had left
 *                              (pg_shipment_correction_invoice_date())
 * @return string|null  'Y-m-d', '0000-00-00' when the goods have not left
 *                      after all, null when the invoice stays as it is
 */
function erp_invoice_ship_date_next($invoice_date, $before, $after, $estimate = '')
{
    $invoice_date = ((string) $invoice_date !== '') ? (string) $invoice_date : '0000-00-00';
    $before = ((string) $before !== '') ? (string) $before : '0000-00-00';
    $after = ((string) $after !== '') ? (string) $after : '0000-00-00';

    if ($after === $invoice_date) {
        return null;
    }

    if (($invoice_date === (string) $estimate) && ($after !== '0000-00-00')) {
        return $after;
    }

    return (($invoice_date === '0000-00-00') || ($invoice_date === $before)) ? $after : null;
}

/**
 * Whether an invoice's ship date may still change: an issued sales invoice
 * whose e-document no provider has taken. Pure.
 *
 * @param array $invoice  An erp_invoices row
 * @return bool
 */
function erp_invoice_ship_date_open($invoice)
{
    return ((string) $invoice['direction'] === 'sales') && ((string) $invoice['doc_type'] === 'invoice')
        && !in_array((string) $invoice['status'], array('draft', 'cancelled'), true)
        && erp_edoc_invoice_party_editable($invoice);
}

/**
 * Writes an invoice's ship date where the row still stands as it was read: a
 * send that claimed it in between, or another save, is not written over.
 * updated_at moves with it, so a send that read the old date claims nothing
 * (erp_edoc_invoice_send_claim_where()). The PDF kept at issue shows the old
 * date and is replaced.
 *
 * The locked period is not asked: neither the invoice's own date nor an
 * amount moves, as for the buyer and the carrier completed on an unsent
 * invoice (erp_edoc_invoice_party_fix()).
 *
 * @param array  $invoice  The erp_invoices row, open (erp_invoice_ship_date_open())
 * @param string $date     'Y-m-d' or '0000-00-00'
 * @return bool
 */
function erp_invoice_ship_date_write($invoice, $date)
{
    $invoice_id = (int) $invoice['id'];
    $old = (string) $invoice['shipment_date'];

    if ((erp_query("UPDATE erp_invoices SET shipment_date = '" . escape($date) . "', updated_at = '" . time() . "'
        WHERE id = '" . $invoice_id . "' AND shipment_date = '" . escape($old) . "' AND status NOT IN ('draft', 'cancelled')
            AND edoc_status = '" . escape((string) ($invoice['edoc_status'] ?? 'none')) . "' AND edoc_external_id = ''") === false)
        || (mysqli_affected_rows(db::$con) !== 1)) {
        return false;
    }

    erp_archive_replace_invoice($invoice_id);

    log_activity(lang(array('string' => 'erp invoice ({var:1}) took its order\'s ship date: {var:2} instead of {var:3}', 'vars' => array(
        (string) $invoice['full_number'],
        ($date !== '0000-00-00') ? $date : '-',
        (($old !== '') && ($old !== '0000-00-00')) ? $old : '-',
    ))));

    return true;
}

/**
 * What left of each order: what the order does not say itself, its first open
 * delivery note that knows it does. Pure.
 *
 * @param array $shipments  order id => erp_order_shipment()
 * @param array $notes      The orders' open erp_waybills rows, oldest first
 * @return array  order id => shipment_date, carrier_title, carrier_vkn
 */
function erp_invoice_shipments_noted(array $shipments, array $notes)
{
    foreach ($notes as $note) {
        $order_id = (int) $note['order_id'];

        if (!isset($shipments[$order_id])) {
            continue;
        }

        $day = (string) $note['ship_date'];

        if (((string) $shipments[$order_id]['shipment_date'] === '0000-00-00') && ($day !== '') && ($day !== '0000-00-00')) {
            $shipments[$order_id]['shipment_date'] = $day;
        }

        if ((trim((string) $shipments[$order_id]['carrier_title']) === '') && (trim((string) $note['carrier_title']) !== '')) {
            $shipments[$order_id]['carrier_title'] = trim((string) $note['carrier_title']);
            $shipments[$order_id]['carrier_vkn'] = trim((string) $note['carrier_vkn']);
        }
    }

    return $shipments;
}

/**
 * The ship date and the carrier an invoice of several orders states: each
 * only where every order says the same, as when it is written
 * (erp_invoice_orders_sale()). Orders that left on different days, or one that
 * has not left, give no day; each order's own is on its delivery note. Pure.
 *
 * @param array $shipments  order id => erp_order_shipment()
 * @param array $notes      As erp_invoice_shipments_noted() takes them
 * @return array  shipment_date, carrier_title, carrier_vkn, as erp_order_shipment()
 */
function erp_invoice_shipment_stated(array $shipments, array $notes = array())
{
    $shipments = erp_invoice_shipments_noted($shipments, $notes);
    $none = array('shipment_date' => '0000-00-00', 'carrier_title' => '', 'carrier_vkn' => '');

    if (!$shipments) {
        return $none;
    }

    // The rest of the sale is not asked about: the same on every order.
    $rest = array('is_internet_sale' => 0, 'web_address' => '', 'payment_method' => '', 'payment_date' => '0000-00-00');

    return array_intersect_key(erp_invoice_orders_sale(array_map(function ($shipment) use ($rest) {
        return $shipment + $rest;
    }, array_values($shipments))), $none);
}

/**
 * erp_invoice_shipments_noted() of these orders, read from the database.
 *
 * @param int[] $order_ids
 * @param array $days       As erp_invoice_orders_shipment() takes them
 * @return array  order id => shipment_date, carrier_title, carrier_vkn
 */
function erp_invoice_order_shipments(array $order_ids, array $days = array())
{
    $order_ids = array_map('intval', $order_ids);

    if (!$order_ids) {
        return array();
    }

    $shipments = array();

    foreach ($order_ids as $order_id) {
        $shipments[$order_id] = erp_order_shipment($order_id);

        if (isset($days[$order_id])) {
            $shipments[$order_id]['shipment_date'] = ($days[$order_id] !== '') ? $days[$order_id] : '0000-00-00';
        }
    }

    return erp_invoice_shipments_noted($shipments, (array) db_items("SELECT order_id, ship_date, carrier_title, carrier_vkn FROM erp_waybills
        WHERE order_id IN (" . implode(', ', $order_ids) . ") AND status <> 'cancelled' ORDER BY id ASC"));
}

/**
 * erp_invoice_shipment_stated() of these orders, read from the database.
 *
 * @param int[] $order_ids  erp_invoice_orders()
 * @param array $days       order id => 'Y-m-d' or '0000-00-00': the day to
 *                          take in place of the order's, as it stood before a save
 * @return array
 */
function erp_invoice_orders_shipment(array $order_ids, array $days = array())
{
    return erp_invoice_shipment_stated(erp_invoice_order_shipments($order_ids, $days));
}

/**
 * Carries the day an order's goods left onto its invoice
 * (erp_invoice_ship_date_next()). Called once the order's addresses or
 * parcels are written.
 *
 * @param int    $order_id
 * @param string $before   erp_order_shipment()'s date before the save
 * @param string $estimate as erp_invoice_ship_date_next() takes it
 * @return bool  Whether the invoice was written
 */
function erp_invoice_ship_date_follow($order_id, $before, $estimate = '')
{
    $invoice_id = erp_invoice_for_order((int) $order_id);
    $invoice = ($invoice_id > 0) ? db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1") : null;

    if (!is_array($invoice) || !erp_invoice_ship_date_open($invoice)) {
        return false;
    }

    $orders = erp_invoice_orders($invoice);

    // An invoice of several orders states the day all of them left on, and
    // was never given an estimate.
    if (count($orders) > 1) {
        $date = erp_invoice_ship_date_next((string) $invoice['shipment_date'],
            erp_invoice_orders_shipment($orders, array((int) $order_id => (string) $before))['shipment_date'],
            erp_invoice_orders_shipment($orders)['shipment_date']);

        return ($date !== null) && erp_invoice_ship_date_write($invoice, $date);
    }

    // A delivery note states its own day, which can equal the estimate.
    if (((string) $estimate !== '') && db_value("SELECT id FROM erp_waybills WHERE order_id = '" . (int) $order_id . "' AND status <> 'cancelled' AND ship_date = '" . escape($estimate) . "' LIMIT 1")) {
        $estimate = '';
    }

    $date = erp_invoice_ship_date_next((string) $invoice['shipment_date'], $before, erp_order_shipment((int) $order_id)['shipment_date'], $estimate);

    return ($date !== null) && erp_invoice_ship_date_write($invoice, $date);
}

/**
 * How an invoice's ship date and its order's differ, or null when there is
 * nothing to say: they agree, nothing of the order has left, or a
 * document that went or was cancelled never stated one. For an invoice of
 * several orders the date is the one all of them say.
 *
 * The row does not say when a date was changed, so the text states what each
 * says now.
 *
 * @param array $invoice  An erp_invoices row
 * @return array|null  open => whether the invoice may still take the order's
 *                     date, date => the order's date, text => string
 */
function erp_invoice_ship_date_difference($invoice)
{
    if (((string) $invoice['direction'] !== 'sales') || ((string) $invoice['doc_type'] !== 'invoice') || !($orders = erp_invoice_orders($invoice))) {
        return null;
    }

    $shared = (count($orders) > 1);

    $own = (string) $invoice['shipment_date'];
    $own = ($own !== '0000-00-00') ? $own : '';
    $date = ($shared ? erp_invoice_orders_shipment($orders) : erp_order_shipment($orders[0]))['shipment_date'];
    $open = erp_invoice_ship_date_open($invoice);

    if (($date === '0000-00-00') || ($date === $own) || (!$open && ($own === ''))) {
        return null;
    }

    $vars = array(prepare_form_data_for_output($date, 'date', false), ($own !== '') ? prepare_form_data_for_output($own, 'date', false) : '');

    if ($shared) {
        if ($open) {
            $text = ($own !== '')
                ? lang(array('string' => 'The ship date of the orders is {var:1}, this invoice says {var:2}.', 'vars' => $vars))
                : lang(array('string' => 'The ship date of the orders is {var:1}, this invoice has none.', 'vars' => $vars[0]));
        } elseif ((string) $invoice['status'] === 'cancelled') {
            $text = lang(array('string' => 'The ship date of the orders is now {var:1}. The invoice is cancelled and keeps {var:2}.', 'vars' => $vars));
        } else {
            $text = lang(array('string' => 'The ship date of the orders is now {var:1}. The e-document of this invoice went with {var:2}, so the invoice keeps it.', 'vars' => $vars));
        }
    } elseif ($open) {
        $text = ($own !== '')
            ? lang(array('string' => 'The order\'s ship date is {var:1}, this invoice says {var:2}.', 'vars' => $vars))
            : lang(array('string' => 'The order\'s ship date is {var:1}, this invoice has none.', 'vars' => $vars[0]));
    } elseif ((string) $invoice['status'] === 'cancelled') {
        $text = lang(array('string' => 'The order\'s ship date is now {var:1}. The invoice is cancelled and keeps {var:2}.', 'vars' => $vars));
    } else {
        $text = lang(array('string' => 'The order\'s ship date is now {var:1}. The e-document of this invoice went with {var:2}, so the invoice keeps it.', 'vars' => $vars));
    }

    return array('open' => $open, 'date' => $date, 'text' => $text);
}

/**
 * Puts the order's ship date onto its invoice: the operator's click where
 * the two differ.
 *
 * @param int $invoice_id
 * @return array ['success' => bool, 'message' => string, 'error' => string]
 */
function erp_invoice_ship_date_use_order($invoice_id)
{
    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");
    $difference = is_array($invoice) ? erp_invoice_ship_date_difference($invoice) : null;

    if (($difference === null) || !$difference['open'] || !erp_invoice_ship_date_write($invoice, $difference['date'])) {
        return array('success' => false, 'message' => '', 'error' => lang('The shipment date was not changed: the invoice or the order has changed since this screen was opened.'));
    }

    return array('success' => true, 'error' => '', 'message' => lang(array(
        'string' => (count(erp_invoice_orders($invoice)) > 1) ? 'The invoice\'s shipment date is now {var:1}, as on its orders.' : 'The invoice\'s shipment date is now {var:1}, as on the order.',
        'vars' => prepare_form_data_for_output($difference['date'], 'date', false),
    )));
}

/**
 * The line on a delivery note whose order holds another ship date now, for
 * the note's own address; '' when they agree or the order has none.
 *
 * @param array $waybill  An erp_waybills row
 * @return string
 */
function erp_waybill_ship_date_line($waybill)
{
    if ((int) $waybill['order_id'] <= 0) {
        return '';
    }

    $date = erp_order_shipment((int) $waybill['order_id'], (int) ($waybill['ship_to_id'] ?? 0))['shipment_date'];

    if (($date === '0000-00-00') || ($date === (string) $waybill['ship_date'])) {
        return '';
    }

    // The order's date is the day the address's first part left.
    if (((int) ($waybill['ship_to_id'] ?? 0) > 0) && ((erp_waybill_parts(erp_waybills_for_order((int) $waybill['order_id']), (int) $waybill['ship_to_id'])[(int) $waybill['id']] ?? 0) > 1)) {
        return '';
    }

    return lang(array('string' => 'The order\'s ship date is now {var:1}. The delivery note keeps its own.', 'vars' => prepare_form_data_for_output($date, 'date', false)));
}
