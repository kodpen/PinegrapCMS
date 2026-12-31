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

require_once(dirname(__FILE__) . '/includes/fn/shipment_correction.php');
require_once(dirname(__FILE__) . '/includes/fn/shipment_later.php');
require_once(dirname(__FILE__) . '/includes/fn/delivery_told.php');
require_once(dirname(__FILE__) . '/includes/fn/order_ship_mark.php');
require_once(dirname(__FILE__) . '/includes/fn/units_to_send.php');
require_once(dirname(__FILE__) . '/includes/fn/units_left.php');
require_once(dirname(__FILE__) . '/includes/fn/order_proof_ship.php');

// Updates an order (currently just supports updating shipping & tracking for completed order).
//
// Tracking numbers and deliveries go through the shipment write path
// (includes/fn/shipping.php): a number already on the address is updated in
// place, a number left out of the list is removed, and a delivery is
// announced once per address. $request['source'] says who is saving
// (pg_shipment_sources(); the order screen and the Workspace are 'panel', the
// default).
//
// A request that writes anything runs under the order's ship mark lock. A
// caller that decides from what it read (what is new, whether it is news to
// the customer) takes the lock itself before it reads.

function update_order($request, $locked = false) {

    if (!$locked and pg_order_ship_request_writes($request['order']['recipients'] ?? null)) {

        $order_id = (int) ($request['order']['id'] ?? 0);

        if (!pg_order_ship_mark_lock($order_id)) {
            return error_response(pg_order_ship_mark_busy_text());
        }

        try {
            return update_order($request, true);
        } finally {
            pg_order_ship_mark_unlock($order_id);
        }
    }

    $source = pg_shipment_source(isset($request['source']) ? $request['source'] : 'panel');

    // The addresses whose delivery this save records, and whether their
    // customer is told about it.
    $deliveries = array();

    $order = db_item(
        "SELECT id, billing_email_address, order_number, contact_id, status,
            " . (pg_schema_has('orders', 'type') ? 'type' : "'' AS type") . "
        FROM orders
        WHERE id = '" . e($request['order']['id']) . "'");

    if (!$order) {
        return error_response('The order could not be found.');
    }

    // A cancelled order takes no shipment: no parcel row, no shipped event,
    // mail, review request or invoice on shipment. The API's shipment route
    // and the order list's bulk action refuse it the same way.
    if ($order['status'] === 'cancelled') {
        return error_response(lang('This order was cancelled, so a shipment cannot be recorded against it.'));
    }

    // A marketplace sold order's address is the marketplace's relay for its
    // buyer, who hears about the shipment from the marketplace: the shop's
    // shipped and delivered e-mails, text message and review request stay
    // back, whatever the caller asked. The shipment itself still counts (the
    // events, the invoice on shipment).
    $mails_customer = pg_order_cancellation_mails_customer($order);

    if (!is_array($request['order']['recipients'])) {
        return error_response('There are no recipients in the request.');
    }

    // Everything is checked before anything is written: a refusal after the
    // dates and tracking numbers were stored would keep them, and the next
    // save would no longer see those numbers as new (no shipped event,
    // e-mail, text message or invoice on shipment).
    $check_ship_tos = array();
    $check_items = array();

    foreach ($request['order']['recipients'] as $recipient_request) {

        if (!is_array($recipient_request) || !isset($recipient_request['id']) || !is_scalar($recipient_request['id'])) {
            continue;
        }

        $check_ship_to = db_item(
            "SELECT id, order_id FROM ship_tos WHERE id = '" . e($recipient_request['id']) . "'");

        if ($check_ship_to) {
            $check_ship_tos[(string) $recipient_request['id']] = $check_ship_to;
        }

        if (!isset($recipient_request['items']) || !is_array($recipient_request['items'])) {
            continue;
        }

        foreach ($recipient_request['items'] as $item_request) {

            if (!is_array($item_request) || !isset($item_request['id']) || !is_scalar($item_request['id'])) {
                continue;
            }

            $check_item = db_item(
                "SELECT id, ship_to_id AS recipient_id, quantity FROM order_items
                WHERE id = '" . e($item_request['id']) . "'");

            if ($check_item) {
                $check_items[(string) $item_request['id']] = $check_item;
            }
        }
    }

    $refusal = pg_order_update_request_error($request['order']['recipients'], $order['id'], $check_ship_tos, $check_items);

    if ($refusal !== '') {
        return error_response($refusal);
    }

    // Goods whose proof the buyer has not approved stay in the shop.
    $proof_check = pg_order_proof_ship_check($order['id'], $request['order']['recipients']);

    if ($proof_check['refusal'] !== '') {
        return array('code' => 'proof_waits') + error_response($proof_check['refusal']);
    }

    $order['recipients'] = array();
    $short_items = array();

    $invoice_ship_date = pg_shipment_correction_invoice_date($order['id']);
    $audit_before = pg_audit_ready() ? pg_shipment_correction_audit_read($order['id']) : null;
    $state_before = pg_shipment_correction_state_read($order['id']);

    foreach ($request['order']['recipients'] as $recipient_request) {

        $recipient = db_item(
            "SELECT id, order_id, ship_to_name, arrival_date, ship_date, delivery_date
            FROM ship_tos WHERE id = '" . e($recipient_request['id']) . "'");

        if (!$recipient) {
            return error_response('The recipient could not be found.');
        }

        if ($recipient['order_id'] != $order['id']) {
            return error_response('The recipient does not belong to that order.');
        }

        // A parcel sent on an address whose goods all left long ago (a repaired
        // piece going back, a spare part) is not the shipment of the sale: it
        // starts nothing the sale's shipment starts once.
        $recipient['sent_later'] = pg_shipment_later_read($recipient['id']);

        // The parcels that had left before this save: one that leaves now is
        // written on lines the shop holds a part of.
        $recipient['left_before'] = pg_units_parcels_left($recipient['id']);

        // What the address held before this save, to tell a correction by.
        $stored_ship_date = (string) $recipient['ship_date'];
        $stored_delivery_date = (string) $recipient['delivery_date'];
        $stored_told = pg_delivery_told((int) $recipient['id']);
        $stored_told_parcels = ($stored_told > 0) ? pg_delivery_told_parcels($recipient['id']) : array();

        // The time the goods left, when this save states it.
        $stated_ship_time = isset($recipient_request['ship_date'])
            ? pg_shipment_correction_ship_time($stored_ship_date, (string) $recipient_request['ship_date'], time())
            : 0;
        $parcel_added = false;

        // If the request contains a shipped override, then remember that. This allows an email to
        // be sent to customer, even if there is no tracking code (foreign address).  This overrides
        // the manual detection below for new tracking numbers or shipped qty, to determine if the
        // recipient was just shipped, so we know if we should send email or not.
        if (isset($recipient_request['shipped'])) {
            $recipient['shipped'] = $recipient_request['shipped'];
        }

        // If there is a ship date or delivery date in the request, then update recipient.
        if (isset($recipient_request['ship_date']) or isset($recipient_request['delivery_date'])) {

            // Each date is a real day or empty: anything else would be stored
            // as 0000-00-00 and wipe the saved date.
            foreach (array('ship_date', 'delivery_date') as $date_key) {
                $date_value = isset($recipient_request[$date_key]) ? (string) $recipient_request[$date_key] : '';

                if (!in_array($date_value, array('', '0000-00-00'), true) && (pg_shipment_date($date_value) !== $date_value)) {
                    return error_response(lang('The ship or delivery date is not a valid date.'));
                }
            }

            // A delivery date entered, or changed, to a day that has come is
            // the goods arriving (pg_shipment_delivery_entered()). Read before
            // the write, because afterwards the two are indistinguishable. It
            // is recorded once the tracking numbers below are written, so a
            // number entered in the same save is delivered with the others.
            if (isset($recipient_request['delivery_date'])
                && pg_shipment_delivery_entered(
                    (string) $recipient['delivery_date'],
                    (string) $recipient_request['delivery_date'],
                    date('Y-m-d'))
            ) {
                // The customer is told unless the caller said not to, the same
                // switch that keeps the shipping e-mail back.
                $deliveries[$recipient['id']] = array(
                    'day'    => pg_shipment_date((string) $recipient_request['delivery_date']),
                    'notify' => $mails_customer && !(isset($recipient_request['shipped']) && !$recipient_request['shipped']),
                );
            }

            db(
                "UPDATE ship_tos SET
                    ship_date = '" . e($recipient_request['ship_date']) . "',
                    delivery_date = '" . e($recipient_request['delivery_date']) . "'
                WHERE id = '" . e($recipient['id']) . "'");
            pg_shop_off_delivery_changed();

            $recipient['ship_date'] = $recipient_request['ship_date'];
            $recipient['delivery_date'] = $recipient_request['delivery_date'];
        }

        // If there are tracking numbers in the request, then handle them. The
        // list replaces what the address has: each number is recorded (added,
        // or its row updated in place), then the rows of numbers that are no
        // longer listed are removed. With tracking_numbers_shown (the numbers
        // the caller's screen was opened with) only those can be removed: a
        // parcel recorded since then stays.
        if (isset($recipient_request['tracking_numbers'])) {

            $kept_numbers = array();
            $named_parcels = array();
            $stored_parcels = pg_shipment_correction_rows($recipient['id']);

            foreach ((array) $recipient_request['tracking_numbers'] as $entry) {

                // A number, or array('number' => ..., 'carrier' => ...) when the
                // caller chose the parcel's carrier ('' is "Automatic": the
                // carrier the shipping method names, or none).
                $opts = array('source' => $source, 'shipped_at' => $stated_ship_time);

                if (is_array($entry)) {

                    $number = pg_shipment_number_clean(isset($entry['number']) ? $entry['number'] : '');

                    if (array_key_exists('carrier', $entry)) {
                        $opts['carrier'] = is_scalar($entry['carrier']) ? (string) $entry['carrier'] : '';
                        $opts['carrier_chosen'] = true;
                    }

                } else {
                    $number = pg_shipment_number_clean($entry);
                }

                // If there is no number then skip to next number.
                if ($number === '') {
                    continue;
                }

                $recorded = pg_shipment_record($order['id'], $recipient['id'], $number, $opts);

                if (!$recorded['ok']) {
                    return error_response(lang('The tracking numbers could not be saved.'));
                }

                // If this tracking number did not already exist, then it was just added.
                if ($recorded['created']) {

                    // If we do not already know if this recipient was just shipped, now we know,
                    // so remember for later.
                    if (!isset($recipient['shipped'])) {
                        $recipient['shipped'] = true;
                    }

                    // Kept apart from the flag above, which decides whether the
                    // customer is mailed and can be set by the caller. A number
                    // that was not there a moment ago is the shipment itself,
                    // and an integration is told about it whether or not the
                    // customer is.
                    $recipient['new_tracking_number'] = true;
                    $recipient['new_numbers'][] = $recorded['number'];
                    $parcel_added = true;
                }

                // The spelling the row keeps (pg_shipment_record()), so the
                // event and the answer say what the order screen shows.
                // A parcel listed in two spellings is named once.
                $named_parcels[$recorded['id']] = $recorded['number'];
                $recipient['tracking_numbers'] = array_values($named_parcels);

                $kept_numbers[] = $number;
            }

            // Delete old tracking numbers that were not included in this request.
            pg_shipment_prune($recipient['id'], $kept_numbers,
                isset($recipient_request['tracking_numbers_shown']) ? (array) $recipient_request['tracking_numbers_shown'] : null);

            // A number corrected after the goods arrived is no new shipment to
            // tell the customer about, unless the caller says to.
            if (pg_shipment_correction_number_write($recipient['id'], $stored_parcels, $stored_delivery_date, $stated_ship_time)
                && !isset($recipient_request['shipped'])) {
                unset($recipient['shipped']);
            }
        }

        // A ship date corrected moves the parcels it was about. With a number
        // added in the same save it is the day that one left.
        if (($stated_ship_time > 0) && !$parcel_added) {
            pg_shipment_correction_shipped_write($recipient['id'], $stored_ship_date, $stated_ship_time);
        }

        // A delivery date corrected or cleared also corrects the parcels that
        // hold it, those of a number corrected in the same save included. Not
        // one that is about a parcel sent after the address was announced.
        $told_sent_after = ($stored_told > 0)
            && pg_delivery_told_sent_after($stored_told, pg_delivery_told_parcels($recipient['id']), (string) $recipient['delivery_date']);

        if (isset($recipient_request['delivery_date']) && !$told_sent_after) {
            pg_shipment_correction_delivery_write($recipient['id'], $stored_delivery_date, (string) $recipient_request['delivery_date']);
        }

        // The time the address was announced with follows them.
        pg_delivery_told_follow($recipient['id'], $stored_told, $stored_told_parcels, $stored_delivery_date, (string) $recipient['delivery_date'], $told_sent_after);

        // If there are items in the request, then deal with updating shipped qty for them.
        if (is_array($recipient_request['items'])) {
            
            foreach ($recipient_request['items'] as $item_request) {

                $item = db_item(
                    "SELECT id, ship_to_id AS recipient_id, quantity, shipped_quantity FROM order_items
                    WHERE id = '" . e($item_request['id']) . "'");

                if (!$item) {
                    return error_response('The item could not be found (id: ' . $item_request['id'] . ').');
                }

                if ($item['recipient_id'] != $recipient['id']) {
                    return error_response('The item (id: ' . $item_request['id'] . ') does not belong to that recipient (id: ' . $recipient['id'] . ').');
                }

                if (!isset($item_request['shipped_quantity'])) {
                    continue;
                }

                // Blank hides the quantity; otherwise a whole number from 0
                // to the ordered quantity.
                $shipped = pg_order_shipped_quantity($item_request['shipped_quantity'], $item['quantity']);

                if (!$shipped['ok']) {
                    return error_response(lang(array('string' => 'The shipped quantity must be a whole number from 0 to {var:1}.', 'vars' => array((int) $item['quantity']))));
                }

                $show_shipped_quantity = $shipped['show'];
                $shipped_quantity = $shipped['quantity'];

                // What a door counted of a line that is short is no figure
                // the person typed: it is written below, on its own line.
                if (!empty($item_request['waits'])) {
                    $short_items[(int) $item['id']] = (int) $shipped_quantity;
                    continue;
                }
            
                db("UPDATE order_items
                    SET
                        show_shipped_quantity = '" . e($show_shipped_quantity) . "',
                        shipped_quantity = '" . e($shipped_quantity) . "'
                    WHERE id = '" . e($item['id']) . "'");

                // If we do not already know if this recipient was just shipped, and the shipped qty
                // is larger than before, then we know it was just shipped, so remember for later.
                // Not when the caller says they are the units of a parcel somebody else
                // recorded meanwhile: the customer was told of it then.
                if (!isset($recipient['shipped']) and empty($recipient_request['quantities_told']) and $shipped_quantity > $item['shipped_quantity']) {
                    $recipient['shipped'] = true;
                }
            }
        }

        // If this recipient was just shipped, then remember that order was just shipped, so we
        // know below whether to create auto email campaigns or not for entire order.
        if (!empty($recipient['shipped'])) {
            $order['shipped'] = true;
        }

        // The ship date saved with a parcel sent later is that parcel's day: the
        // sale's invoice keeps the day its own goods left. A date corrected
        // without sending anything still reaches it.
        if (!empty($recipient['sent_later']) && (!empty($recipient['shipped']) || $parcel_added)) {
            $invoice_ship_date = null;
        }

        // Add this recipient to order array so we can pass data to create_auto_email_campaigns().
        $order['recipients'][] = $recipient;
    }

    db("UPDATE orders SET last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE id = '" . e($order['id']) . "'");

    $audit_after = ($audit_before !== null) ? pg_shipment_correction_audit_read($order['id']) : null;

    pg_units_left_write($order['id'], $short_items, true);

    // The order's ERP invoice states the ship date until its e-document goes.
    if ($invoice_ship_date !== null) {
        pg_shipment_correction_invoice_follow($order['id'], $invoice_ship_date);
    }

    log_activity(lang(array('string' => 'Shipping info for order ({var:1}) was updated.', 'vars' => array($order['order_number']))));

    pg_order_proof_ship_log($order['id'], $proof_check['lines']);

    // Who changed which date, number or quantity, from what. A save that
    // changed none leaves no line.
    if ($audit_before !== null) {
        pg_audit('update', 'order', (int) $order['id'], $audit_before,
            $audit_after, pg_audit_label_of('orders', $order));
    }

    // A number typed here, or the arrival of a labelled parcel, sends off what
    // the shop holds of a line, after the quantities typed in this save and on
    // an audit line of its own. A file, the API and ShipWorks count the lines
    // themselves.
    $units_added = 0;

    foreach (($source === 'panel') ? $order['recipients'] : array() as $left_recipient) {
        $units_added += array_sum(pg_units_left_new($order['id'], $left_recipient['id'], $left_recipient['left_before'],
            pg_units_parcels_left($left_recipient['id'], isset($deliveries[$left_recipient['id']]))));
    }

    // A shipment or delivery entered by mistake and taken back: what waits to
    // tell the customer of it goes, before this save makes messages of its own.
    pg_shipment_correction_withdraw($order, $state_before);

    // The event, once per address that gained a number. Announced here rather
    // than in the screen and the endpoint separately: order.shipped has to mean
    // the same thing whether the shipment was entered by hand or posted by a
    // fulfilment system.
    //
    // Queued, not sent: the cron delivers it, so a slow receiver cannot hold up
    // the save.
    foreach ($order['recipients'] as $shipped_recipient) {

        $flows_only = pg_order_ship_flows_only($shipped_recipient, $mails_customer);

        if (empty($shipped_recipient['new_tracking_number']) && !$flows_only) {
            continue;
        }

        // The customer's messages link to the parcel just added, not to one
        // they were told about before.
        $new_numbers = $shipped_recipient['new_numbers'] ?? array();
        $told_numbers = array_merge($new_numbers, $shipped_recipient['tracking_numbers'] ?? array());

        $shipped_payload = array(
            'id'               => (int) $order['id'],
            'order_number'     => $order['order_number'],
            'ship_to_id'       => (int) $shipped_recipient['id'],
            'tracking_numbers' => isset($shipped_recipient['tracking_numbers'])
                ? array_values($shipped_recipient['tracking_numbers'])
                : array(),
            'ship_date'        => pg_shipment_event_ship_date($shipped_recipient['ship_date'] ?? null),
            'parcels'          => pg_shipment_api_parcels((int) $shipped_recipient['id']),
        ) + pg_shipment_event_values(pg_shipment_mail_fields(array((int) $shipped_recipient['id']), $new_numbers));

        // Marked shipped without a new number: told to the flows whose start
        // box asks for it, as the shipping e-mail goes then too. No webhook,
        // text or WhatsApp message, which say a number was recorded.
        if ($flows_only) {
            pg_event_record('order.shipped', pg_event_order_follow('order.shipped', $shipped_payload) + array('untracked' => 1));
            continue;
        }

        require_once(dirname(__FILE__) . '/includes/api/outbound/webhooks.php');

        // Webhooks hear every number alike; the kept copy says when this save
        // keeps the shipping e-mail back.
        pg_announce('order.shipped', $shipped_payload, array(
            'listeners' => false,
            'kept'      => pg_order_ship_untold($shipped_recipient, $mails_customer) ? array('untold' => 1) : array(),
        ));

        // The customer's text and WhatsApp messages, held back like the
        // e-mail when the caller says the customer is not to be told.
        if ($mails_customer && !empty($shipped_recipient['shipped']) && !empty($shipped_recipient['tracking_numbers'])) {
            pg_sms_order_shipped((int) $order['id'], (int) $shipped_recipient['id'], $told_numbers);
            pg_whatsapp_order_shipped((int) $order['id'], (int) $shipped_recipient['id'], $told_numbers);
            pg_site_push_order_moment((int) $order['id'], (int) $shipped_recipient['id'], 'shipped');
        }
    }

    // If at least one recipient was just shipped, then check if email needs to be sent to customer.
    if (!empty($order['shipped']) && $mails_customer) {

        // Allow mail-merge fields, like ^^order_number^^ to be put in the subject or body of email.

        // ^^tracking_numbers^^, ^^carrier_name^^ and ^^tracking_url^^ of the
        // addresses this save shipped, not of every address of the order.
        $shipped_ids = array();
        $order_new_numbers = array();

        foreach ($order['recipients'] as $shipped_recipient) {
            if (!empty($shipped_recipient['shipped'])) {
                $shipped_ids[] = (int) $shipped_recipient['id'];
                $order_new_numbers = array_merge($order_new_numbers, $shipped_recipient['new_numbers'] ?? array());
            }
        }

        // ^^pickup_place^^: where a pickup order is collected; the shipped
        // mail is also the one a pickup order gets when it is ready.
        // Built in the language the customer ordered in.
        $fields = function () use ($order, $shipped_ids, $order_new_numbers) {
            return array_merge(
                array(array('name' => 'order_number', 'data' => $order['order_number'])),
                pg_shipment_mail_fields($shipped_ids, $order_new_numbers),
                pg_stock_pickup_mail_fields($shipped_ids));
        };

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');

        create_auto_email_campaigns(array(
            'action' => 'order_shipped',
            'order_id' => (int) $order['id'],
            'ending' => pg_withdrawal_shipping_mail_ending((int) $order['id']),
            'contact_id' => $order['contact_id'],
            'record' => array('orders', (int) $order['id']),
            'email_address' => $order['billing_email_address'],
            'fields' => $fields,
            'data' => array('order' => $order)));

        // Ask the customer to review what was bought, once per order. The
        // helper keeps the review form's own rule: an order placed with an
        // account and bought (paid, or put on the account). Not for a parcel
        // sent long after the goods: the customer has had them all along,
        // unless it may bring what was sold on pre-order.
        foreach ($order['recipients'] as $shipped_recipient) {
            if (!empty($shipped_recipient['shipped']) && (empty($shipped_recipient['sent_later']) || pg_review_preorder_after_parcel((int) $shipped_recipient['id']))) {
                pg_review_request_start((int) $order['id']);
                break;
            }
        }
    }

    // The deliveries this save recorded, after the shipment so a save that
    // does both announces them in that order. pg_shipment_delivered() marks
    // the address's parcels and announces order.delivered (and starts the
    // order_delivered e-mail) once, when nothing is waited for any more;
    // 'first' says that goods without a tracking number arrived.
    // There the delivery of a first part announces nothing: the day the rest
    // arrives is entered as a new delivery date and speaks for the order.
    foreach ($order['recipients'] as $key => $delivered_recipient) {

        if (!isset($deliveries[$delivered_recipient['id']])) {
            continue;
        }

        $delivery = $deliveries[$delivered_recipient['id']];

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');
        $order['recipients'][$key]['just_delivered'] = pg_shipment_delivered_address(
            $delivered_recipient['id'],
            pg_shipment_day_time($delivery['day'], time()),
            array('notify' => $delivery['notify'], 'first' => !pg_ship_to_part_sent($order['id'], $delivered_recipient['id'])));
    }

    // A store that invoices orders on their own once they ship (ERP settings)
    // gets this one's invoice now: a recipient was just shipped, or gained a
    // tracking number even where the caller keeps the customer's e-mail back.
    // A parcel sent later is no reason: the sale was invoiced in its day, here
    // or before the store kept its books here.
    $just_shipped = false;

    foreach ($order['recipients'] as $shipped_recipient) {
        if (empty($shipped_recipient['sent_later']) && (!empty($shipped_recipient['shipped']) || !empty($shipped_recipient['new_tracking_number']))) {
            $just_shipped = true;
        }
    }

    if ($just_shipped) {
        pg_erp_auto_invoice((int) $order['id'], 'order_shipped');
    }

    return array(
        'status' => 'success',
        // Units a further parcel's number counted (pg_units_left_new()).
        'units_added' => $units_added,
        'order' => $order);
}