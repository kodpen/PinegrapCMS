<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// $request['order']: id, and put_stock_back (true, false, or left out for
// the default: the units the order holds that have not left the shop go back
// in stock, pg_order_delete_stock_back()). Answers status, order,
// stock_put_back (units) and stock_put_back_notes (units back where they are
// not for sale) and payment_note (what is not known of a payment the open
// order was sent away with, '' for nothing); 'busy' is true on the refusal
// of an order being cancelled or restored, 'paid' on that of an open order
// whose payment turned out to be taken.
function delete_order($request) {

    $order_id = (int) ($request['order']['id'] ?? 0);

    // A cancel of the same moment would put the same units back.
    if (!pg_order_cancel_lock($order_id)) {
        return array('busy' => true) + error_response(pg_order_cancel_busy_message());
    }

    try {
        return delete_order_locked($order_id, $request['order']['put_stock_back'] ?? null);
    } finally {
        pg_order_cancel_unlock($order_id);
    }
}

function delete_order_locked($order_id, $put_stock_back) {

    $order = db_item(
        "SELECT id, order_number, reference_code FROM orders
        WHERE id = '" . e($order_id) . "'");

    if (!$order) {
        return error_response(lang('The order could not be found.'));
    }

    // A payment an open order was sent away with is settled first, while no
    // checkout pays the order; one that waited reads what that left.
    $payment = array('delete' => true, 'message' => '');
    $payment_order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

    if (pg_payment_earlier_driver($payment_order) !== '') {
        if (!pg_payment_order_lock($order_id)) {
            return array('busy' => true) + error_response(lang('The customer is paying this order at this moment, so it was not deleted. Wait a moment and try again.'));
        }

        $payment_order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");
        $payment = (is_array($payment_order) && ($payment_order['status'] !== 'incomplete'))
            ? array('delete' => false, 'message' => pg_payment_earlier_taken_text())
            : pg_payment_earlier_before_delete($payment_order);
        pg_payment_order_unlock($order_id);

        if (!$payment['delete']) {
            return array('paid' => true) + error_response($payment['message']);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_delete_stock.php');
    $stock_back = pg_order_delete_stock_back($order['id'], ($put_stock_back === null) ? null : (bool) $put_stock_back);

    $audit_before = pg_audit_fetch('orders', $order['id']);

    // A form's record reads its fee from the order: whether the money went
    // back is kept for it, or the record would read Paid again.
    if (pg_form_payment_ready()) {
        $fee_ended = (string) db_value("SELECT " . pg_form_payment_ended_sql('forms') . " FROM forms WHERE forms.order_id = '" . e($order['id']) . "' LIMIT 1");

        if ($fee_ended !== '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
            pg_config_text_save('form_fee_ended_' . (int) $order['id'], $fee_ended);
        }
    }

    // The same for a booking whose deposit the order was.
    pg_booking_deposit_end_keep($order['id']);

    // The event places the order holds, read while the order is there.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_delete_places.php');
    $places_held = pg_order_delete_places_held((int) $order['id'], (string) $order['order_number']);

    db("DELETE FROM orders WHERE id = '" . e($order['id']) . "'");
    pg_order_delete_places_back($places_held);

    pg_audit_record('delete', 'orders', (int) $order['id'], $audit_before);

    // Its bell rows (new order, sold beyond stock, its returns, the automatic
    // invoice it did not get) and their read marks.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_delete_for_record('order_id', (int) $order['id']);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_forms.php');
    pg_order_made_forms_forget('order_id', (int) $order['id']);
    db("DELETE FROM order_items WHERE order_id = '" . e($order['id']) . "'");
    pg_order_event_places_back_forget((int) $order['id']);
    pg_site_push_order_drop((int) $order['id']);
    db("DELETE FROM ship_tos WHERE order_id = '" . e($order['id']) . "'");
    db("DELETE FROM order_item_gift_cards WHERE order_id = '" . e($order['id']) . "'");
    db("DELETE FROM applied_gift_cards WHERE order_id = '" . e($order['id']) . "'");
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    pg_pfu_remove_order_files($order['id']);
    db("DELETE FROM form_data WHERE (order_id = '" . e($order['id']) . "') AND (order_id != '0')");
    db("DELETE FROM shipping_tracking_numbers WHERE order_id = '" . e($order['id']) . "'");

    // The legal documents the customer accepted are copies that hold the
    // buyer's name, address, phone, e-mail, IP and browser. Left behind they
    // are personal data nothing can reach any more, and an order that later
    // gets the same id would find them "already stored" and show them as its
    // own (pg_legal_documents_store()).
    if (pg_schema_has('order_documents')) {
        db("DELETE FROM order_documents WHERE order_id = '" . e($order['id']) . "'");
    }

    // The problems found on the order's parcels (the delivery problem desk).
    pg_delivery_tower_delete_for_order($order['id']);

    // The order's shipping labels: the rows and the documents, which hold
    // the recipient's address.
    pg_shipment_labels_delete_for_order($order['id']);

    // The order's return requests and their lines name its order lines by id.
    pg_returns_delete_for_order($order['id']);

    // The refunds of the order that were asked of its payment service.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    pg_refund_attempts_delete_for_order($order['id']);

    // The proofs of its lines and their files.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
    pg_order_proofs_delete_for_order($order['id']);

    // The statements a buyer made to withdraw from it, with their name and
    // address.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');
    pg_withdrawals_delete_for_order($order['id']);

    // The order's event tickets: a row left behind would still pass at the
    // door.
    pg_event_tickets_delete_for_order($order['id']);

    // The order's addresses in pick waves and its packs. A wave keeps its
    // other orders; product_bins and pick_waves hold no order's rows.
    if (pg_schema_has('order_packs')) {
        db("DELETE FROM pick_wave_orders WHERE order_id = '" . e($order['id']) . "'");
        db("DELETE FROM order_packs WHERE order_id = '" . e($order['id']) . "'");
    }

    // The units held for the order while its payment ran.
    pg_stock_hold_release($order['id']);

    // The order's cost rows and its profit (Accounting): kept for the order
    // alone. The typed rates (erp_cost_rates) belong to no order and stay.
    if (pg_schema_has('erp_order_profit')) {
        db("DELETE FROM erp_order_costs WHERE order_id = '" . e($order['id']) . "'");
        db("DELETE FROM erp_order_profit WHERE order_id = '" . e($order['id']) . "'");
    }

    // What the order was charged under each named tax.
    pg_order_tax_parts_delete($order['id']);

    // Cancel the order abandoned and review request auto campaigns of this
    // order that have not been sent yet: both would reach the customer about
    // an order that is gone.
    db(
        "UPDATE email_campaigns
        SET
            email_campaigns.status = 'cancelled',
            email_campaigns.last_modified_user_id = '" . (defined('USER_ID') ? (int) USER_ID : 0) . "',
            email_campaigns.last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE
            (email_campaigns.action IN ('order_abandoned', 'order_review_request'))
            AND
            (
                (email_campaigns.status = 'ready')
                OR (email_campaigns.status = 'paused')
            )
            AND (email_campaigns.order_id = '" . e($order['id']) . "')");

    // If the order that is being deleted is the active order then remove active order from session
    if ($order['id'] == ($_SESSION['ecommerce']['order_id'] ?? '')) {
        unset($_SESSION['ecommerce']['order_id']);
    }

    if ($order['order_number']) {
        $log_code = $order['order_number'];
    } else {
        $log_code = $order['reference_code'];
    }

    log_activity(pg_log_lang(array('string'=>'Order ({var:1}) was deleted.','vars'=>$log_code)) );

    if ($stock_back['units'] > 0) {
        log_activity(pg_log_lang(array(
            'string' => 'Order #{var:1}: stock put back: {var:2} units.',
            'vars'   => array($log_code, $stock_back['units']))));
    }

    return array(
        'status' => 'success',
        'order' => $order,
        'stock_put_back' => $stock_back['units'],
        'stock_put_back_notes' => $stock_back['notes'],
        'payment_note' => $payment['message']);
}