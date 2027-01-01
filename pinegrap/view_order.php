<?php
/**
 * Pinegrap - Enterprise Website Platform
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

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
$user = validate_user();
validate_ecommerce_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page. The id is the one the handlers below act on: POST on a
// submit, GET on the form.
$requested_order_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
$id = is_scalar($requested_order_id) ? (int) $requested_order_id : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM orders WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// Opening the order reads its bell rows for the person who opened it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_picker.php');
pg_notification_record_opened('order_id', $id, $user);

include_once('liveform.class.php');
$liveform = new liveform('view_order');

// The fields post the values they were opened with, and a save writes only
// what was changed.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_opened_earlier.php');

// A refund through the payment service and the e-mail that tells the buyer.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

// Whether the event date of a line still takes place.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

// The pieces of a line nobody was asked about.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

// The files the customer sent, all at once.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_files.php');

// The form records a line made.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_forms.php');

// "Edit the answers" of a line's product form.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_answers.php');

// "Move to another date" and "Fewer pieces" of a reservation line.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move_html.php');

// The block "Proof" of each line.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_panel.php');
// The certificates behind a tax-exempt order.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_order.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');

// Handle Parasut API actions submitted from the order detail page.
if (isset($_POST['parasut_action'])) {
    validate_token_field();
    $order_id = $id;

    if ($order_id && defined('ENABLE_PARASUT') && ENABLE_PARASUT && defined('PARASUT_COMPANY_ID') && PARASUT_COMPANY_ID !== '') {
        $parasut_action = $_POST['parasut_action'];

        $redirect = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode(pg_send_to_url(''));

        // With the ERP and an e-document provider on, the order's invoice and
        // delivery note are the ERP's; sending the order from here as well
        // would put the same sale into Paraşüt twice. The buttons are not
        // drawn then, so a post that gets here comes from a page opened
        // before the provider was switched on.
        if (parasut_order_documents_in_erp()) {
            $liveform->mark_error('_error', lang('The ERP issues this order\'s invoice and delivery note, and its e-document provider takes them to GİB. Use the Invoice and delivery documents card of the order.'));
            go($redirect);
        }

        // Validate that a contact is linked before invoicing.
        $parasut_order = db_item("SELECT status, contact_id, custom_field_1, custom_field_2, parasut_shipment_id FROM orders WHERE id = '$order_id'");
        $parasut_contact_id = $parasut_order['contact_id'] ?? '';

        // Only a finished sale is invoiced or shipped. The buttons are drawn
        // for no other status, so a post that gets here comes from a page
        // opened before the order was cancelled; the writers refuse it too,
        // and this says so before the buyer's details are asked about.
        $parasut_status_refusal = parasut_order_status_refusal($parasut_order['status'] ?? '', ($parasut_action === 'e_irsaliye') ? 'shipment' : 'invoice');
        if ($parasut_status_refusal !== '') {
            $liveform->mark_error('_error', $parasut_status_refusal);
            go($redirect);
        }

        if (!$parasut_contact_id) {
            $liveform->mark_error('_error', lang('No contact is linked to this order. Please ensure billing information is complete.'));
            go($redirect);
        }

        // A missing tax number is not a reason to refuse. A buyer without one is
        // not registered for e-invoice, which is exactly the case an e-archive
        // covers - blocking here left ordinary consumer orders with no way to be
        // invoiced at all. Only the e-shipment path needs the number: the
        // order's custom field when the Paraşüt settings name one for it, the
        // number the order goes by (pg_order_tax()) otherwise. An order already shipped
        // goes on to parasut_create_shipment(), which refuses a second
        // shipment document in its own words; one whose last try got no
        // answer (the unsure mark) may write the document, so it is asked.
        if (($parasut_action === 'e_irsaliye')
            && (((string) ($parasut_order['parasut_shipment_id'] ?? '') === '') || parasut_order_shipment_unsure($parasut_order['parasut_shipment_id']))) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
            $parasut_identity_refusal = _parasut_shipment_identity_refusal(
                defined('PARASUT_TC_IN_FIELD') ? PARASUT_TC_IN_FIELD : 'do not use',
                $parasut_order,
                pg_order_tax((int) $order_id, (int) $parasut_contact_id)['tax_number']
            );
            if ($parasut_identity_refusal !== '') {
                $liveform->mark_error('_error', $parasut_identity_refusal);
                go($redirect);
            }
        }

        $parasut_notices = array();

        if ($parasut_action === 'invoice') {
            $result = parasut_create_invoice($order_id, $parasut_notices);
            if ($result['success']) {
                $kind_label = ($result['edoc_kind'] === 'einvoice') ? lang('E-Invoice') : lang('E-Archive');
                $state_note = (($result['edoc_state'] ?? '') === 'done')
                    ? ''
                    : ' ' . lang('The document is still being processed at Parasut; check its status there in a few minutes.');
                $liveform->add_notice(lang(array(
                    'string' => '{var:1} created in Parasut.',
                    'vars' => $kind_label,
                )) . ' (ID: ' . h($result['parasut_invoice_id']) . ')' . $state_note);
            } else {
                $liveform->mark_error('_error', lang('Parasut Invoice Error') . ': ' . h($result['error']));
            }

        } elseif ($parasut_action === 'e_irsaliye') {
            $result = parasut_create_shipment($order_id, $parasut_notices);
            if ($result['success']) {
                $liveform->add_notice(lang('E-Shipment document created successfully in Parasut.') . ' (ID: ' . h($result['parasut_shipment_id']) . ')');
            } else {
                $liveform->mark_error('_error', lang('Parasut E-Shipment Error') . ': ' . h($result['error']));
            }
        }

        // A record the order kept that Paraşüt no longer holds (deleted on
        // Paraşüt's screen) was left out by the press, and its id cleared.
        // Shown as a warning: it is no success, and it stands beside a
        // refusal as well as beside a record created.
        foreach ($parasut_notices as $parasut_notice) {
            $liveform->add_warning(h($parasut_notice));
        }
    }

    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode(pg_send_to_url('')));
}

// if the form has not just been submitted, then output form
if (!$_POST) {
    $query = "SELECT
                orders.*,
                INET_NTOA(ip_address) AS ip_address,
                user.user_username AS username,
                user.user_role AS username_role,
                contacts.id AS contact_id,
                contacts.first_name AS contact_first_name,
                contacts.last_name AS contact_last_name,
                contacts.email_address AS contact_email_address,
                contacts.company AS contact_company,
                contacts.business_country AS contact_country,
                contacts.member_id,
                contacts.file_id as contact_file_id,
                contacts.image AS contact_image,
                contacts.tax_number AS contact_tax_number,
                contacts.tax_office AS contact_tax_office
             FROM orders
             LEFT JOIN user ON orders.user_id = user.user_id
             LEFT JOIN contacts ON orders.contact_id = contacts.id" . pg_contact_since_sql('orders', null) . "
             WHERE orders.id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    // The id comes straight from the query string, so it can point at an order
    // that was deleted or never existed. Without this the ~100 reads below all
    // run against null and the screen renders as a shell full of blanks.
    if (!$row) {
        output_error(lang('The order could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
    }

    // Only built for shipping orders, inside the ship-to loop further below,
    // but printed unconditionally when the screen is assembled.
    $output_shipping_details = '';

    $status = $row['status'];
    $order_type = $row['type'];
    $order_number = $row['order_number'];
    $order_date = get_absolute_time(array('timestamp' => $row['order_date']));
    $order_placed_at = (int) $row['order_date'];
    $subtotal = $row['subtotal'] / 100;
    $discount = $row['discount'] / 100;
    $tax = $row['tax'] / 100;
    $shipping = $row['shipping'] / 100;
    $gift_card_discount = $row['gift_card_discount'] / 100;
    $surcharge = $row['surcharge'] / 100;
    $payment_installment = $row['payment_installment'];
    $installment_charges = $row['installment_charges'] / 100;
    $total = $row['total'] / 100;
    $total_cents = (int)$row['total'];
    $refunded_amount_cents = (int)($row['refunded_amount'] ?? 0);
    // What a cancelled order still owes (payment money only when a payment
    // arrived, the gift card part the cards really gave), read before $row is
    // reused below.
    $refund_owed = pg_order_cancel_refund_owed($row);
    // What of it gift cards and store credit paid, for the refund banner and
    // the cancel box; null when no card is owed anything.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_parts.php');
    $order_card_parts = ($refund_owed['gift_card'] > 0) ? pg_order_cancel_parts_of($row) : null;

    // Captured here with the rest of the order fields, and deliberately NOT
    // read from $row where the refund banner is built further down: $row is
    // reassigned by half a dozen later queries on this screen, so by that
    // point it holds another result set entirely. The columns are 2026.1.27
    // additions, hence the defaults.
    $order_refund_status    = isset($row['refund_status']) ? (string) $row['refund_status'] : '';
    $order_refunded_at      = isset($row['refunded_at']) ? (int) $row['refunded_at'] : 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payment_received.php');
    $order_awaiting_payment    = pg_order_payment_received_offered($row);
    $order_paid_at             = isset($row['paid_at']) ? (int) $row['paid_at'] : null;
    $order_cancelled_at        = isset($row['cancelled_at']) ? (int) $row['cancelled_at'] : 0;
    $order_cancellation_reason = isset($row['cancellation_reason']) ? trim((string) $row['cancellation_reason']) : '';

    // An order put on the customer's account (ERP, 10.60) is an offline
    // payment too, but no transfer is coming: the account pays it by its due
    // date, once it is invoiced.
    $order_on_account = !empty($row['erp_on_account']);

    // The order row as read, for the head's pills: $row is reused below. With
    // it what came in of a bank transfer that does not cover the order.
    // With what its gift cards gave and what is owed of it, which its Refunded
    // pill reads.
    $head_order = pg_order_refund_cards_of($id) + $row;
    $head_order['part_payment'] = pg_order_part_payment_of($row);

    // The gift cards made only once the payment arrives, or once a person of
    // the store sends them.
    $gift_cards_waiting = pg_order_gift_cards_waiting((int) $row['id']);

    // The lines whose folder or membership opens only then.
    $access_waiting = array_column(pg_order_paid_access_waiting_lines((int) $row['id']), null, 'order_item_id');

    // A PayPal Checkout payment PayPal left pending (under review, an eCheck),
    // or a Stripe payment still processing (a bank debit), waits the same
    // way, but on the service rather than on a bank statement.
    $order_payment_pending = $order_awaiting_payment && pg_order_payment_pending($row);
    $order_payment_pending_on_stripe = $order_payment_pending && (pg_order_payment_pending_service($row) === 'stripe');

    $output_payment_pending_banner = $order_payment_pending
        ? '<div class="alert theme-warning d-flex align-items-center gap-3 pg-print-none" role="alert">
                <i class="bi bi-hourglass-split"></i>
                <div class="flex-grow-1">
                    <strong>' . pg_order_payment_pending_label($row) . '</strong>
                    <div class="small">' . ($order_payment_pending_on_stripe
                        ? lang('Stripe has not settled this payment yet (a bank debit can take several days) and may still report it failed. Wait for it before shipping: the order is marked paid when Stripe reports that it succeeded.')
                        : lang('PayPal has not settled this payment yet and may still deny it. Check it on PayPal before shipping, and record it with Payment Received once PayPal completes it.')) . '</div>
                </div>
            </div>'
        : '';

    // The payment of an order whose unpaid invoice stands for other orders too
    // is recorded on that invoice: the sentence stands here instead of the
    // Payment Received button.
    $order_shared_invoice = $order_awaiting_payment
        ? pg_order_shared_invoice_refusal_html($id, ((int) $user['role'] < 3) || !empty($user['manage_erp'])) : '';
    $output_shared_invoice_banner = ($order_shared_invoice !== '')
        ? '<div class="alert theme-info d-flex align-items-center gap-3 pg-print-none" role="alert">
                <i class="bi bi-receipt" aria-hidden="true"></i>
                <div class="flex-grow-1">' . $order_shared_invoice . '</div>
            </div>'
        : '';

    // An unpaid order on the customer's account is prepared at once; what is
    // wrong with that account is told here and holds nothing back.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_attention.php');
    $output_account_attention = pg_account_attention_banner_html(pg_orders_account_attention(array($id), $user)[(int) $id] ?? null);

    // An imported marketplace order shows its package's note (a refusal, a
    // notice), the lines the marketplace cancelled after it shipped or was
    // invoiced (still on the order) and the lines that left it when the
    // marketplace cancelled them earlier.
    $output_marketplace_banner = '';
    if ((string) $row['type'] === 'marketplace') {
        foreach (mp_line_cancel_order_notes($id) as $marketplace_note) {
            if ($marketplace_note['note'] !== '') {
                $output_marketplace_banner .= '<div class="alert theme-warning d-flex align-items-center gap-3 pg-print-none" role="alert">
                    <i class="bi bi-shop" aria-hidden="true"></i>
                    <div class="flex-grow-1">
                        <strong>' . h(lang('Marketplace note')) . '</strong>
                        <div class="small">' . h($marketplace_note['note']) . '</div>
                    </div>
                </div>';
            }

            foreach (mp_line_cancel_notes($marketplace_note['lines'], (string) $row['currency_code']) as $marketplace_lines) {
                $marketplace_items = '';
                foreach ($marketplace_lines['lines'] as $marketplace_line) {
                    $marketplace_items .= '<li>' . h($marketplace_line) . '</li>';
                }

                $output_marketplace_banner .= '<div class="alert theme-' . $marketplace_lines['tone'] . ' d-flex align-items-center gap-3 pg-print-none" role="alert">
                    <i class="bi ' . $marketplace_lines['icon'] . '" aria-hidden="true"></i>
                    <div class="flex-grow-1">
                        <strong>' . h($marketplace_lines['title']) . '</strong>
                        <div class="small">' . h($marketplace_lines['text']) . '</div>
                        <ul class="small mb-0 mt-1">' . $marketplace_items . '</ul>
                    </div>
                </div>';
            }
        }
    }

    // Units of the order that went back to a stock location where they are
    // not for sale: after a cancel here, and after one nobody sat in front
    // of (a marketplace's, the API's, the job's). Printed with the
    // marketplace's notes; gone once the units are moved or the location is on.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');
    foreach (pg_stock_put_back_notes($id) as $stock_put_back_note) {
        $output_marketplace_banner .= '<div class="alert theme-warning d-flex align-items-center gap-3 pg-print-none" role="alert">
            <i class="bi bi-box-seam" aria-hidden="true"></i>
            <div class="flex-grow-1">
                <strong>' . h(lang('Stock put back')) . '</strong>
                <div class="small">' . pg_stock_put_back_note_html($stock_put_back_note) . '</div>
            </div>
        </div>';
    }

    // A contact group the buyer is still in after a cancel or a payment taken back.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
    $output_marketplace_banner .= pg_order_group_left_html($id, $user, $_GET['send_to'] ?? '');

    // The member already on file whose membership this order did not renew.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_member_on_file.php');
    $output_marketplace_banner .= pg_order_member_on_file_html($id, $user);

    // The Delete button's question, with the "Put the stock back" switch while
    // the order still holds units; a hidden field tells that it was drawn.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_delete_stock.php');
    $delete_stock_offers = pg_order_delete_stock_offers(array($id));
    $delete_stock_offer = $delete_stock_offers[(int) $id] ?? null;
    $output_delete_question = pg_order_delete_button_attributes(lang(array('string' => 'WARNING: This {var:1} will be permanently deleted.', 'vars' => array(lang('order')))), $delete_stock_offer);
    $output_delete_stock_field = ($delete_stock_offer !== null) ? '<input type="hidden" name="put_stock_back_delete_shown" value="1">' : '';

    // A counter sale (add_order.php): its user is the operator who rang it
    // up, it has no opt-in and no web visit, and its payment is what the
    // till recorded.
    $order_is_local = ((string) $row['type'] === 'local');

    // A cancelled order says when and by whom, next to the status it
    // explains; the reason is a row only when one was typed. A cancel with
    // no user (a marketplace's own, the unpaid transfer sweep) names nobody.
    $output_cancellation_rows = '';
    // What the cancel put back (stock_returned), a row of its own and the
    // units Restore takes again.
    $order_stock_returned = ($status == 'cancelled') ? pg_order_stock_returned_units($id) : 0;
    $order_stock_put_back_text = pg_order_view_stock_put_back_text($order_stock_returned);
    if ($status == 'cancelled') {
        $order_cancelled_by = (int) ($row['cancelled_by'] ?? 0);
        $order_cancelled_by_name = ($order_cancelled_by > 0)
            ? ((string) db_value("SELECT user_username FROM user WHERE user_id = '" . $order_cancelled_by . "' LIMIT 1") ?: pg_user_picker_label($order_cancelled_by))
            : '';
        $order_cancelled_when = ($order_cancelled_at > 0) ? get_absolute_time(array('timestamp' => $order_cancelled_at)) : '';
        $order_cancelled_who = ($order_cancelled_by_name !== '') ? h(lang(array('string' => 'By {var:1}', 'vars' => array($order_cancelled_by_name)))) : '';

        $output_cancellation_rows = pg_order_view_kv(lang('Cancelled'), ($order_cancelled_when !== '')
                ? $order_cancelled_when . (($order_cancelled_who !== '') ? '<span class="pg-kv-note">' . $order_cancelled_who . '</span>' : '')
                : $order_cancelled_who)
            . (($order_cancellation_reason !== '') ? pg_order_view_kv(lang('Cancellation reason'), h($order_cancellation_reason)) : '')
            . (($order_stock_put_back_text !== null) ? pg_order_view_kv(lang('Stock put back'), h(lang($order_stock_put_back_text))) : '');
    }
    $order_refund_reference = isset($row['refund_reference']) ? (string) $row['refund_reference'] : '';
    // Who may get a refund as store credit: the buyer's account. A counter
    // sale's user_id is the operator who rang it up, and a walk-in has none.
    $order_customer_id = pg_order_rights_user_id(array('id' => (int) $id) + $row);
    $commission = $row['commission'] / 100;
    $transaction_id = pg_payment_unanswered_shown($row['transaction_id']);
    $authorization_code = $row['authorization_code'];
    $special_offer_code = $row['special_offer_code'];
    // The key code behind the offer code, when it is another word.
    $order_key_code = (string) ($row['key_code'] ?? '');
    if (pg_offer_codes_same($order_key_code, $special_offer_code)) {
        $order_key_code = '';
    }
    $referral_source_code = $row['referral_source_code'];
    $reference_code = $row['reference_code'];
    $tracking_code = $row['tracking_code'];
    $utm_source = $row['utm_source'];
    $utm_medium = $row['utm_medium'];
    $utm_campaign = $row['utm_campaign'];
    $utm_term = $row['utm_term'];
    $utm_content = $row['utm_content'];
    $affiliate_code = $row['affiliate_code'];
    // The currency the order is kept in, when another than the base; else
    // the one the visitor was shown. Every amount of the order is printed in
    // it (pg_order_money_symbol()); gift card balances stay in base.
    $charged_code = pg_order_currency_code($row['charged_currency'] ?? '');
    $currency_code = ($charged_code !== '') ? $charged_code : $row['currency_code'];
    $order_money = pg_order_money_symbol($row);
    $order_amount = function ($amount) use ($order_money) {
        return pg_format_money($amount, $order_money['symbol'], $order_money['suffix'], $order_money['code']);
    };
    $order_cents = function ($cents) use ($order_amount) {
        return $order_amount($cents / 100);
    };
    $http_referer = $row['http_referer'];
    $user_id = $row['user_id'];
    $username = $row['username'];
    $username_role = $row['username_role'];
    $contact_id = $row['contact_id'];
    $contact_image = $row['contact_image'];
    $contact_file_id = $row['contact_file_id'];
    $contact_first_name = $row['contact_first_name'];
    $contact_last_name = $row['contact_last_name'];
    $contact_email_address = $row['contact_email_address'];
    $contact_company = $row['contact_company'];
    $contact_country = $row['contact_country'];
    $member_id = $row['member_id'];
    $contact_tax_number = $row['contact_tax_number'] ?? '';
    $contact_tax_office  = $row['contact_tax_office']  ?? '';
    $billing_salutation = $row['billing_salutation'] ?? '';
    $billing_first_name = $row['billing_first_name'] ?? '';
    $billing_last_name = $row['billing_last_name'] ?? '';
    $billing_email_address = $row['billing_email_address'] ?? '';
    $billing_company = $row['billing_company'] ?? '';
    $billing_address_1 = $row['billing_address_1'] ?? '';
    $billing_address_2 = $row['billing_address_2'] ?? '';
    $billing_city = $row['billing_city'] ?? '';
    $billing_state = $row['billing_state'] ?? '';
    $billing_country = $row['billing_country'] ?? '';
    $billing_zip_code = $row['billing_zip_code'] ?? '';
    $billing_postcode_province = pg_shipping_postcode_province($billing_country, $billing_state, $billing_zip_code);
    $billing_district_note = pg_place_district_note($billing_country, $billing_state, $billing_city);
    $billing_phone_number = $row['billing_phone_number'] ?? '';
    $billing_fax_number = $row['billing_fax_number'] ?? '';
    $custom_field_1 = $row['custom_field_1'] ?? '';
    $custom_field_2 = $row['custom_field_2'] ?? '';
    $po_number = $row['po_number'] ?? '';
    $order_note = $row['notes'] ?? '';
    $order_staff_note = $row['staff_note'] ?? '';
    $payment_method = $row['payment_method'];
    $ip_address = $row['ip_address'];
    $parasut_invoice_id  = $row['parasut_invoice_id']  ?? '';
    $parasut_shipment_id = $row['parasut_shipment_id'] ?? '';
    // Set when Create Invoice saw the e-document's conversion finish (and by
    // the spreadsheet export): the invoice badge says "Sent" only then.
    $parasut_exported = !empty($row['parasut_exported']);

    $source = '';

    $output_contact_image = '';

    // Only set when a contact image is found below, but read in both branches.
    $accent_color = '';

    // A picture file deleted in the File Manager leaves contacts.file_id
    // behind; without its files row the contact gets the letters.
    $contact_picture_name = pg_contact_picture_name($contact_file_id);

    if ($contact_picture_name !== '') {
        $accent_color = get_dominant_area_color(FILE_DIRECTORY_PATH . '/' . $contact_picture_name);
        $output_contact_image = '
        <div class="col-auto overflow-hidden pg-print-none rounded-circle bg-1 border border-2" style="width:50px;height:50px;background-color:' . h($accent_color) . ';">
            <img class="lazy object-fit-contain w-100 h-100" alt="" src="' . OUTPUT_PATH . SOFTWARE_DIRECTORY . '/assets/images/loading.gif" data-src="' . h(pg_contact_picture_address($contact_file_id)) . '" />
        </div>';
    } elseif (((int) $contact_file_id == 0) && $contact_image) {
        $accent_color = get_dominant_area_color(FILE_DIRECTORY_PATH . '/' . $contact_image);
        $output_contact_image = '
        <div class="col-auto overflow-hidden pg-print-none rounded-circle bg-1 border border-2" style="width:50px;height:50px;background-color:' . h($accent_color) . ';">
            <img class="lazy object-fit-contain w-100 h-100" alt="" src="' . OUTPUT_PATH . SOFTWARE_DIRECTORY . '/assets/images/loading.gif" data-src="' . h(pg_contact_image_address($contact_image)) . '" />
        </div>';
    } elseif ((trim((string) $contact_first_name) === '') && (trim((string) $contact_last_name) === '')) {
        // No name to draw letters from: the look's icon, named for a screen
        // reader. It opens nothing, so it is not a button.
        $output_contact_image = '
        <span class="pg-icon-button pg-print-none" role="img" aria-label="' . h(pg_order_view_no_contact_text($order_is_local && ($contact_id == ''), $billing_first_name, $billing_last_name, $billing_company, $billing_country)) . '"><span class="bi ' . (($order_is_local && ($contact_id == '')) ? 'bi-person' : 'bi-question-circle') . '" aria-hidden="true"></span></span>';
    } else {
        $output_contact_image = '
        <div class="col-auto pg-print-none">' . pg_avatar_markup_for($contact_first_name, $contact_last_name, '', isset($contact_id) ? $contact_id : '', 'pg-avatar-50') . '</div>';
    }


    // Where the order came from: rows of the Order Information card under
    // its "Source" label, each only with a value.
    $http_referer_text = (mb_strlen((string) $http_referer) > 25) ? mb_substr($http_referer, 0, 25) . '...' : (string) $http_referer;
    $output_source_rows = pg_order_view_kv(lang('Tracking Code'), h($tracking_code))
        . ($http_referer ? pg_order_view_kv(lang('Referring URL'), '<a href="' . h(escape_url($http_referer)) . '" target="_blank" rel="noopener noreferrer">' . h($http_referer_text) . '</a>') : '')
        . pg_order_view_kv(lang('Referral Source'), h($referral_source_code));
    $output_utm_rows = $utm_source
        ? pg_order_view_kv(lang('UTM') . ' ' . lang('Source'), h($utm_source))
            . pg_order_view_kv(lang('Campaign Medium'), h($utm_medium))
            . pg_order_view_kv(lang('Campaign'), h($utm_campaign))
            . pg_order_view_kv(lang('Term'), h($utm_term))
            . pg_order_view_kv(lang('Content'), h($utm_content))
        : '';
    $source = (($output_source_rows . $output_utm_rows) !== '')
        ? '<h3 class="pg-group-label mt-5 pt-5 border-top">' . lang('Source') . '</h3>'
            . (($output_source_rows !== '') ? '<dl class="pg-kv">' . $output_source_rows . '</dl>' : '')
            . (($output_utm_rows !== '') ? '<dl class="pg-kv' . (($output_source_rows !== '') ? ' pg-kv-rule' : '') . '">' . $output_utm_rows . '</dl>' : '')
        : '';

    if ($payment_method == 'Credit/Debit Card') {
        $card_type = $row['card_type'];
        $cardholder = $row['cardholder'];
        $card_number = $row['card_number'];
        
        // if the credit card number is encrypted
        if ((mb_substr($card_number, 0, 1) != '*') && (mb_strlen($card_number) > 16)) {
            // if encryption is enabled, then decrypt the credit card number
            if (
                (defined('ENCRYPTION_KEY') == TRUE)
                && (extension_loaded('openssl') == TRUE)
            ) {
                $card_number = decrypt_credit_card_number($card_number, ENCRYPTION_KEY);
                
                // if the credit card number is not numeric, then there was a decryption error
                if (is_numeric($card_number) == FALSE) {
                    $card_number = '[decryption error]';
                    
                // else the credit card number was decrypted successfully,
                // so if the user does not have access to view card data,
                // then protect the credit card number
                } else {
                    $card_number = pg_card_number_for_user($card_number, $user);
                }
                
            // else encryption is disabled, so output error
            } else {
                $card_number = '[decryption error]';
            }
            
        // else the number is stored in plain text (an old order): mask it the same way
        } else {
            $card_number = pg_card_number_for_user($card_number, $user);
        }
        
        $expiration_month = $row['expiration_month'];
        $expiration_year = $row['expiration_year'];
        $card_verification_number = pg_card_verification_number_for_user($row['card_verification_number'], $user);
    }

    if ($row['opt_in']) {
        $opt_in = lang('Yes');
    } else {
        $opt_in = lang('No');
    }

    // A VAT id VIES confirmed at checkout: the reverse charge behind the
    // tax-exempt flag, with the time of the check and the consultation number,
    // shown while at least one line is without VAT by it.
    // Taken now: $row holds other result sets by the time the card is drawn.
    $order_vat_id = (string) ($row['vat_id'] ?? '');
    $order_vat_row = $row;

    if (trim($order_vat_id) !== '') {
        $order_vat_row['vat_lines'] = pg_vat_order_lines($id);
    }

    $order_vat_note = pg_vat_order_note($order_vat_row);
    $order_outside_note = pg_vat_outside_note(pg_vat_order_outside_countries($id));

    $order_tax_exempt_shown = pg_vat_order_tax_exempt_shown($order_vat_row);
    $order_certificates = $order_tax_exempt_shown ? pg_order_certificates($id) : null;
    $order_vat_id = pg_vat_id_shown($order_vat_id);

    if ($order_tax_exempt_shown) {
        $tax_exempt = lang('Yes');
    } else {
        $tax_exempt = lang('No');
    }

    $output_gift_card_discount_row = '';

    // if there is a gift card discount, then prepare to output row for it
    if ($gift_card_discount > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_past.php');

        // get applied gift cards in order to output them
        $query =
            "SELECT
                id,
                gift_card_id,
                code,
                amount,
                new_balance,
                givex,
                authorization_number
            FROM applied_gift_cards
            WHERE order_id = ?
            ORDER BY id ASC";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        
        $applied_gift_cards = array();
        
        // loop through applied gift cards in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $applied_gift_cards[] = $row;
        }
        
        // The customer's store credit and the plain cards, each by its name.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/credit_in_totals.php');

        foreach (pg_credit_order_totals_lines_staff($id, $gift_card_discount * 100) as $totals_line) {
            $output_gift_card_discount_row .= pg_order_view_kv(h($totals_line['label']), '-' . $order_amount($totals_line['amount'] / 100));
        }
    }
    // A credit card surcharge and the instalment fee: rows of the Payment
    // card's totals only when the order has them (the number of instalments
    // is a row of how it was paid).
    $output_surcharge_row = ($surcharge > 0) ? pg_order_view_kv(lang('Surcharge'), $order_amount($surcharge)) : '';
    $output_installment_charge_row = (($installment_charges != 0) && ($payment_installment >= 2))
        ? pg_order_view_kv(lang('Installment Charge'), $order_amount($installment_charges))
        : '';
    // How it was paid, the left part of the Payment card: the method with
    // its tile and the card's grey line, then the rows that hold a value.
    $output_payment_method = '';

    if ($payment_method != '') {
        $output_card_line = '';
        $output_card_rows = '';
        $paid_with_method = ($payment_method == 'Credit/Debit Card') && pg_order_paid_with_method($payment_method, $card_type);

        // A method other than a card (iDEAL, Klarna, BLIK, ...) is kept
        // where a card's brand is: the line names it and draws no card.
        if ($paid_with_method) {
            $output_card_line = h(lang('Paid with') . ' ' . $card_type);
        } elseif ($payment_method == 'Credit/Debit Card') {
            // A number shown whole is never read by "Watch my screen".
            $output_card_line = implode(' · ', array_filter(array(
                trim(h($card_type) . ' ' . (preg_match('/^[0-9]/', (string) $card_number) ? '<span data-pg-secret>' . h($card_number) . '</span>' : h($card_number))),
                ($expiration_month and $expiration_year) ? h(lang('Expiration') . ' ' . $expiration_month . '/' . $expiration_year) : '',
            ), 'strlen'));
            $output_card_rows = pg_order_view_kv(lang('Cardholder'), h($cardholder))
                . pg_order_view_kv(lang('Verification Number'), preg_match('/^[0-9]/', (string) $card_verification_number) ? '<span data-pg-secret>' . h($card_verification_number) . '</span>' : h($card_verification_number));
        }

        // An order that charged nothing and saved the card for its
        // subscription's renewals.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_saved.php');
        $output_card_line = pg_subscription_card_saved_line_html(pg_subscription_card_saved_of_order($id), $output_card_line);

        $output_payment_rows = ((($order_paid_at !== null) && ($order_paid_at > 0)) ? pg_order_view_kv(lang('Paid on'), get_absolute_time(array('timestamp' => $order_paid_at))) : '')
            . pg_order_part_payment_rows($head_order, $head_order['part_payment'], pg_order_part_payment_receipt_url($head_order, $head_order['part_payment']))
            . $output_card_rows
            . (($payment_method == 'Credit/Debit Card') ? pg_order_view_kv(lang('Payment Provider'), h(pg_payment_provider_name($head_order))) : '')
            . pg_order_view_kv(lang('Transaction ID'), h($transaction_id))
            . pg_order_view_kv(lang('Authorization Code'), h($authorization_code))
            . ((($installment_charges != 0) && ($payment_installment >= 2)) ? pg_order_view_kv(lang('Number of Installments'), (int) $payment_installment) : '');

        // Where the sale stands in the accounting service the site books
        // into: sent, waiting, or not sent with the reason.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_log.php');
        $accounting_sync_line = pg_accounting_sync_record_line('orders', $id);

        if ($accounting_sync_line) {
            $output_payment_rows .= pg_order_view_kv($accounting_sync_line['label'], $accounting_sync_line['html']);
        }

        $output_payment_method =
            '<div>
                <div class="pg-order-pay-method">
                    <span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><span class="bi ' . ((($payment_method == 'Credit/Debit Card') && !$paid_with_method) ? 'bi-credit-card' : ($order_on_account ? 'bi-journal-text' : 'bi-wallet2')) . '"></span></span>
                    <div class="pg-order-pay-method-text">
                        <strong class="pg-list-row-title">' . h($order_on_account ? lang('Put on account') : pg_payment_method_label($payment_method)) . '</strong>
                        ' . (($output_card_line !== '') ? '<span class="pg-text-meta">' . $output_card_line . '</span>' : '') . '
                    </div>
                </div>
                ' . (($output_payment_rows !== '') ? '<dl class="pg-kv mt-5">' . $output_payment_rows . '</dl>' : '') . '
            </div>';
    }

    // What is owed less the payment money a till paid back already, which
    // store credit and a counter sale's note leave out.
    $refund_credit_owed = pg_credit_refund_cancel_owed($head_order, $refund_owed);

    // A counter sale stores no payment method: with the ERP on its payment is
    // the receipts the till wrote against the order's invoice
    // (pg_local_order_complete()), without it nothing records how it was
    // paid. The card shows that and no more.
    $counter_payment = null;

    if ($order_is_local && ($status != 'incomplete')) {
        $counter_erp = defined('ERP_ENABLED') && ERP_ENABLED && waf_table_has_column('orders', 'erp_invoice_id');
        $counter_invoice_id = $counter_erp ? (int) ($head_order['erp_invoice_id'] ?? 0) : 0;
        list($counter_receipts, $counter_rounding) = pg_order_view_counter_receipts($counter_invoice_id, $id);

        $counter_payment = pg_order_view_counter_payment(array(
            'erp' => $counter_erp,
            'rounding' => $counter_rounding,
            'receipts' => $counter_receipts,
            'total' => $total_cents,
            'returned' => pg_order_erp_returned($id),
            'cancelled' => ($status == 'cancelled'),
            'paid_now' => ((int) $order_paid_at > 0),
        ) + pg_order_view_counter_back($order_refund_status, $refunded_amount_cents, $refund_credit_owed, $order_cents));

        $counter_opens_receipt = ((int) $user['role'] < 3) || (!empty($user['manage_erp']) && !empty($user['manage_erp_cash']));
        $counter_rows = '';

        foreach ($counter_receipts as $counter_receipt) {
            $counter_amount = '<span class="pg-tabular">' . $order_amount((int) $counter_receipt['amount'] / 100) . '</span>';
            $counter_rows .= pg_order_view_kv(
                implode(' · ', array_filter(array(lang(pg_order_view_counter_method($counter_receipt['method'])), (string) $counter_receipt['till']), 'strlen')),
                $counter_opens_receipt
                    ? '<a class="pg-link-secondary" href="erp_receipt.php?id=' . (int) $counter_receipt['id'] . '" title="' . h(lang('Receipt') . ' #' . (int) $counter_receipt['id']) . '">' . $counter_amount . '</a>'
                    : $counter_amount);
        }

        if ($counter_rounding !== 0) {
            $counter_rows .= pg_order_view_kv(lang('Cash rounding'), '<span class="pg-tabular">' . (($counter_rounding < 0) ? '-' : '') . $order_amount(abs($counter_rounding) / 100) . '</span>');
        }

        $output_payment_method =
            '<div>
                <div class="pg-order-pay-method">
                    <span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><span class="bi bi-shop"></span></span>
                    <div class="pg-order-pay-method-text">
                        <strong class="pg-list-row-title">' . h(lang($counter_payment['title'])) . '</strong>
                    </div>
                </div>
                ' . (($counter_rows !== '') ? '<dl class="pg-kv mt-5">' . $counter_rows . '</dl>' : '') . '
                ' . (is_array($counter_payment['note']) ? '<p class="small fg-emphasis-warning bg-subtle-warning rounded-4 px-3 py-1 mt-5 mb-0"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>' . h(lang($counter_payment['note'])) . '</p>' : '') . '
            </div>';
    }

    // If we don't know the IP address for the order, then set it to empty string.
    if ($ip_address == '0.0.0.0') {
        $ip_address = '';
    }

    // The Customer card of the side panel: the picture, the contact's name
    // and the count of their placed orders (one query), then the rows that
    // hold a value.
    // A counter sale with no contact was sold to an ERP account without one,
    // or to whoever stood at the till.
    $output_customer_who = '<span class="pg-text-meta">' . h(pg_order_view_no_contact_text($order_is_local && ($contact_id == ''), $billing_first_name, $billing_last_name, $billing_company, $billing_country)) . '</span>';

    if ($contact_id != '') {
        // The contact's name, else the company, the e-mail address or the
        // id marked as one (a card with none of them read as a bare number).
        $output_contact = pg_order_view_contact_text($contact_id, $contact_first_name, $contact_last_name, $contact_company, $contact_email_address, $contact_country);
        $contact_orders_count = pg_order_view_contact_orders_count($contact_id);
        // An exchange or goods sent again is not among them, so it is never the first.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
        $output_contact_orders = (($contact_orders_count === 1) && !pg_order_is_own_sale($head_order))
            ? '' : h(pg_order_view_orders_count_text($contact_orders_count));

        if (($contact_orders_count > 1) && pg_can_open_contact($user, $contact_id)) {
            $output_contact_orders = '<a class="pg-link-secondary" href="view_orders_for_contact.php?id=' . (int) $contact_id . '">' . $output_contact_orders . '</a>';
        }

        $output_customer_who =
            '<div class="pg-order-who-text">
                <strong class="pg-list-row-title">' . (pg_can_open_contact($user, $contact_id) ? '<a class="pg-link-secondary" href="edit_contact.php?id=' . (int) $contact_id . '">' . $output_contact . '</a>' : $output_contact) . '</strong>
                <span class="pg-text-meta">' . implode(' · ', array_filter(array(h(lang('Contact')), $output_contact_orders), 'strlen')) . '</span>
            </div>';
    }

    // The order's user: the customer's account, or for a counter sale the
    // operator, named on the Order Information card as "Sold by", a deleted
    // operator's account by its number.
    $output_order_user = ($username != '')
        ? (pg_can_open_user($user, $username_role) ? '<a class="pg-link-secondary" href="edit_user.php?id=' . (int) $user_id . '">' . h($username) . '</a>' : h($username))
        : ($order_is_local ? h(pg_user_picker_label($user_id)) : '');

    // An erased person's links were closed: the staff copy a new one here.
    $output_new_links = '';

    if (pg_privacy_order_erased(array('billing_email_address' => $billing_email_address, 'billing_first_name' => $billing_first_name))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_public_addresses.php');

        foreach (pg_privacy_order_new_links($id, array('billing_email_address' => $billing_email_address, 'billing_first_name' => $billing_first_name)) as $new_link_label => $new_link) {
            $output_new_links .= pg_order_view_kv($new_link_label, pg_copy_button($new_link, lang('Copy the link')));
        }
    }

    // Of a contact's accounts one holds a counter sale's rights: the row names
    // it when the contact has more than one.
    $sale_account = $order_is_local ? pg_order_view_sale_account($contact_id, $order_customer_id) : null;
    $output_sale_account = pg_order_view_sale_account_html($sale_account, ($sale_account !== null) && pg_can_open_user($user, $sale_account['user_role']));

    $output_customer_rows = $output_new_links . pg_order_view_kv(lang('Email'), pg_privacy_is_person_token($billing_email_address) ? h(pg_privacy_shown_address($billing_email_address, 'words')) : (((string) $billing_email_address !== '') ? '<span id="pg_order_email">' . h($billing_email_address) . '</span> <span class="pg-copy">' . pg_copy_button($billing_email_address, lang('Copy the e-mail address'), 'pg_order_email') . '</span>' : ''))
        . pg_order_view_kv(lang('Phone'), pg_phone_call_link($billing_phone_number))
        . pg_order_view_kv(lang('Fax'), h($billing_fax_number))
        . ((($username != '') && !$order_is_local) ? pg_order_view_kv(lang('User'), $output_order_user) : '')
        . pg_order_view_kv(lang('User'), $output_sale_account)
        . pg_order_view_kv(pg_member_id_label(MEMBER_ID_LABEL), h($member_id))
        // Nobody is asked at the counter, and the address is the till's.
        . ($order_is_local ? '' : pg_order_view_kv(lang('Opt-In'), $opt_in) . pg_order_view_kv(lang('IP Address'), h($ip_address)));

    $output_customer_card =
        '<div class="card pg-card">
            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                <h2 class="pg-title-section mb-0">' . lang('Customer') . '</h2>
            </div>
            <div class="card-body">
                <div class="pg-order-who">' . $output_contact_image . $output_customer_who . '</div>
                ' . (($output_customer_rows !== '') ? '<dl class="pg-kv mt-5">' . $output_customer_rows . '</dl>' : '') . '
            </div>
        </div>';

    $output_affiliate = '';

    // If the affiliate program is enabled and this order had an affiliate code, prepare affiliate output.
    if (AFFILIATE_PROGRAM and $affiliate_code) {

        // The name stays empty, and its row hidden, when no contact carries
        // the code any more or the contact has no affiliate name.
        $output_affiliate_name = '';

        // get affiliate information from contact
        $query = "SELECT id, affiliate_name FROM contacts WHERE affiliate_code = ?";
        $result = db_q($query, array((string) $affiliate_code)) or output_error('Query failed.');
        
        // if a contact was found for affiliate code, prepare affilate name with link to contact
        if (mysqli_num_rows($result) > 0) {
            $row = mysqli_fetch_assoc($result);
            $affiliate_contact_id = $row['id'];
            $affiliate_name = $row['affiliate_name'];
            
            if ($affiliate_name) {
                $output_affiliate_name = pg_can_open_contact($user, $affiliate_contact_id)
                    ? '<a href="edit_contact.php?id=' . $affiliate_contact_id . '">' . h($affiliate_name) . '</a>'
                    : h($affiliate_name);
            }
        }
        
        // The order keeps the commission it earned; whether it is still owed,
        // paid or voided is the commission's own status.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/commission_list.php');
        $commission_status = pg_commission_order_status_label($id);

        $output_affiliate =
            '<div class="card pg-card mt-5">
                <h2 class="card-header bg-reset border-0 pg-title-section">
                    ' . lang('Affiliate Information') . '
                </h2>
                <div class="card-body">
                    ' . pg_order_view_row(lang('Affiliate Name'), $output_affiliate_name) . '
                    <div class="d-flex justify-content-between gap-3">
                        <span class="translateable fg-secondary">' . lang('Affiliate Code') . '</span>
                        <span class="text-end text-break">' . h($affiliate_code) . '</span>
                    </div>
                    <div class="d-flex justify-content-between gap-3">
                        <span class="translateable fg-secondary">' . lang('Commission') . '</span>
                        <span class="text-end text-break">' . $order_amount($commission) . (($commission_status !== '') ? ' <span class="fg-secondary">(' . h($commission_status) . ')</span>' : '') . '</span>
                    </div>
                </div>
            </div>';
    }

    $output_custom_billing_information = '';

    $output_custom_billing_form = get_submitted_form_content_without_form_fields(array('type' => 'custom_billing_form', 'order_id' => $id, 'style' => 'padding: 10px'));

    if ($output_custom_billing_form != '') {
        $output_custom_billing_information =
            '<div class="card pg-card mt-5">
                <h2 class="card-header bg-reset border-0 pg-title-section">
                    ' . lang('Custom Billing Information') . '
                </h2>
                <div class="card-body">
                    ' . pg_order_long_words_breakable($output_custom_billing_form) . '
                </div>
            </div>';
    }

    // get all ship tos for order
    $query = "SELECT
                DISTINCT ship_to_id,
                ship_to_name,
                salutation,
                first_name,
                last_name,
                company,
                address_1,
                address_2,
                city,
                " . (pg_ship_to_district_ready() ? "ship_tos.district," : "") . "
                state,
                zip_code,
                country,
                address_verified,
                phone_number,
                address_type,
                arrival_date,
                arrival_date_code,
                ship_date,
                delivery_date,
                shipping_method_code,
                shipping_methods.id AS shipping_method_id,
                shipping_methods.name AS shipping_method_name,
                shipping_cost,
                packages
             FROM order_items
             LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id
             LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
             WHERE order_items.order_id = ?" . pg_order_item_active_sql() . "
             ORDER BY ship_to_id";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');

    $ship_tos = array();

    // What each line's sale took from the stock, for its "Taken from stock"
    // note; NULL before the column's step.
    $stock_taken_column = pg_stock_taken_ready('order_items') ? 'order_items.stock_taken,' : 'NULL AS stock_taken,';
    $stock_taken_column .= pg_stock_returned_ready('order_items') ? ' order_items.stock_returned,' : ' NULL AS stock_returned,';

    // assume that there are no real ship tos until we find out that there is one
    $ship_to_exists = false;

    // foreach ship to, add ship to to array
    while ($row = mysqli_fetch_assoc($result)) {
        $ship_tos[] = $row;
        
        // if this is a real ship to, remember that
        if ($row['ship_to_id'] > 0) {
            $ship_to_exists = true;
        }
    }
    
    // the save and cancel buttons will only be outputted if a real ship to exists
    $output_save_button = '';

    // Which of the lines' pictures have their file, asked once for all the
    // recipients: a line whose picture was deleted has none.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
    $line_pictures = pg_product_pictures_read(db_values(
        "SELECT DISTINCT products.image_name
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . e($id) . "') AND (products.image_name != '')"));

    // The bundles' components and the gift cards of every line.
    $lines_read = pg_order_view_lines_read($id);

    // What the head's pills and grey line are worked out from, gathered as
    // the addresses, their parcels and the lines are read below.
    $head_addresses = array();
    $head_items = 0;
    $head_units = 0;

    // The booking a deposit's line pays for, under that line.
    $booking_lines = pg_booking_deposit_order_lines($id, $user);

    // What a product inside a bundle line gives when it is sold alone: staff
    // hand it over. Nothing to hand over for a cancelled order.
    $bundle_gift_lines = pg_bundle_order_gift_lines($id);

    // What was answered on each line, its own form's and its parts'.
    $order_forms = pg_order_form_parts($id);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');
    $order_units_back = pg_orders_units_back(array($id));

    // The shipment cards (board O1, marks 2 and 3), one per address with
    // lines, in the order the addresses are read: their parts are gathered
    // here and drawn once the head's pills are known, each card with its
    // address's pill. The lines of no address go into one card after them.
    $shipment_cards = array();
    $shipment_lines = array();
    $unshipped_lines = '';

    // "Mark as shipped" on a card, and the address the shipping e-mail goes
    // to: the contact's, else the order's billing address, as
    // create_auto_email_campaigns() picks it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
    // While one is drawn, a hidden submit button opens the form, so Return
    // in a field still saves, never marks the first card shipped (the
    // browser presses the form's first submit button).
    $ship_mark_shown = false;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_left.php');
    $units_left_marks = ($status === 'cancelled') ? array() : pg_units_left_marks($id);
    $ship_mark_address = pg_order_ship_mail_address(array('id' => $id, 'contact_id' => $contact_id, 'billing_email_address' => $billing_email_address));
    $unshipped_ships = false;

    // What of every line was sent, refunded before that and is still to send,
    // read once for the addresses and for the lines without one.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    $order_units = pg_orders_units_to_send(array($id))[(int) $id] ?? array();

    // A line with no address is in no pack, so its pre-order is told here, in
    // an order that has an address for other lines too.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
    $no_address_notes = array_map(function ($note) {
        return pg_pack_text_pills(array('waits' => $note));
    }, pg_order_view_preorders($id, true));

    if ($ship_to_exists == true) {
        // get all custom shipping form data for this order
        $query =
            "SELECT
                ship_to_id,
                data,
                name,
                " . pg_form_data_label_sql() . " AS label,
                type
            FROM form_data
            WHERE
                (order_id = ?)
                AND (ship_to_id != '0')
            ORDER BY id ASC";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        
        // initialize array that will be used for storing custom shipping form data for ship tos
        $ship_tos_for_custom_fields = array();
        
        // initialize array that will be used for storing custom field names for custom shipping form data
        $custom_field_names = array();
        
        // loop through the fields in order to determine custom field names and add fields to ship tos array for custom shipping form data
        while ($field = mysqli_fetch_assoc($result)) {
            // if this field name has not been added to the custom field names array, then add it,
            // so we can keep track of all necessary field names
            if (in_array($field['name'], $custom_field_names) == FALSE) {
                $custom_field_names[] = $field['name'];
            }
            
            // if there is not already form data for this field in the ship tos array, then just add data to the array
            if ((isset($ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]) == FALSE) || ($ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]['data'] == '')) {
                $ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]['data'] = $field['data'];
                $ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]['type'] = $field['type'];
                $ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]['label'] = $field['label'];
                
            // else there is already form data for this field, so this is probably a field that supports multiple values,
            // so just append this additional value
            } else {
                $ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]['data'] .= ', ' . $field['data'];
            }
        }
        
        $output_colspan = 13 + count($custom_field_names);

        // The names of the arrival dates the recipients chose (what the
        // checkout showed), one query for the whole order; a code whose row
        // is gone falls back to the code itself.
        $arrival_date_names = pg_order_view_arrival_names(pg_order_view_arrival_codes($ship_tos));

        // What every address below asks of the whole order, read once.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');
        $ship_marks_read = $ship_to_exists ? pg_order_ship_marks_read($id, 0, $order_units) : null;

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_setup_door.php');
        $ship_mark_door = (pg_order_shipped_mail_status() === 'none') ? pg_mail_setup_door('order_shipped', $user) : '';
        $delivery_read = $ship_to_exists ? pg_delivery_told_order_read($id, $order_units) : null;

        // What whoever packs is told of the addresses' lines: units not in
        // the shop yet, a trial box nothing was paid for.
        $line_states = pg_pack_order_view_states(array_column($ship_tos, 'ship_to_id'));

        // loop through all ship tos
        foreach ($ship_tos as $key => $recipient) {
            // if ship to is a real ship to, prepare header with ship to information
            if ($ship_tos[$key]['ship_to_id'] > 0) {
                $head_addresses[(int) $ship_tos[$key]['ship_to_id']] = array(
                    'ship_date' => (string) $ship_tos[$key]['ship_date'],
                    'delivery_date' => (string) $ship_tos[$key]['delivery_date'],
                    'lines' => array(),
                    'parcels' => array(),
                );

                // if this shipping address is verified, then convert salutation and country to all uppercase
                if ($ship_tos[$key]['address_verified'] == 1) {
                    $ship_tos[$key]['salutation'] = mb_strtoupper($ship_tos[$key]['salutation']);
                    $ship_tos[$key]['country'] = mb_strtoupper($ship_tos[$key]['country']);
                }
                
                // A postcode of another province is only noted, never blocked.
                $output_postcode_province = '';
                $postcode_province = pg_shipping_postcode_province($ship_tos[$key]['country'], $ship_tos[$key]['state'], $ship_tos[$key]['zip_code']);

                if ($postcode_province !== '') {
                    $output_postcode_province = '<span class="col-12 small fg-emphasis-warning bg-subtle-warning rounded-4 px-3 py-1 mt-1"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>' . h(pg_shipping_postcode_province_text($postcode_province)) . '</span>';
                }

                // A district the Turkish list does not hold is only noted.
                $district_note = pg_place_district_note($ship_tos[$key]['country'], $ship_tos[$key]['state'], $ship_tos[$key]['city']);

                if ($district_note !== '') {
                    $output_postcode_province .= '<span class="col-12 small fg-emphasis-warning bg-subtle-warning rounded-4 px-3 py-1 mt-1"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>' . h($district_note) . '</span>';
                }

                $output_address_verified_check_mark = '';
                
                // if the address has been verified, then prepare to output check mark
                if ($ship_tos[$key]['address_verified'] == 1) {
                    $output_address_verified_check_mark = '<i class="bi bi-check-lg fg-success" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Yes')) . '</span>';
                }

                $output_arrival_date = '';

                if ($ship_tos[$key]['arrival_date'] != '0000-00-00') {
                    $output_arrival_date = get_absolute_time(array('timestamp' => strtotime($ship_tos[$key]['arrival_date']), 'type' => 'date', 'format' => 'plain_text'));
                }

                // The date, then the arrival date's name as the customer saw
                // it at the checkout; the name alone for a dateless choice.
                $output_arrival_date = pg_order_view_arrival_text($output_arrival_date, $ship_tos[$key]['arrival_date_code'], $arrival_date_names);

                $output_ship_date_field = '';
                $output_delivery_date_field = '';
                $output_shipping_tracking_numbers = '';
                $output_shipping_tracking_numbers_field = '';
                $output_shipment_labels = '';
                $output_shipment_label_actions = '';
                $output_ship_mark = '';

                // An incomplete order takes no shipment, so its card shows no
                // empty ship date, delivery date or tracking number labels.
                $output_tracking_numbers_caption = ($status != 'incomplete')
                    ? '<span class="form-label d-block">' . lang('Tracking Numbers') . '</span>'
                    : '';
                
                // If the order is complete, then output ship date and shipping tracking numbers.
                if ($status != 'incomplete') {
                  // A cancelled order shows what it had, read only: it takes
                  // no shipment (update_order() refuses it).
                  if ($status == 'cancelled') {
                    foreach (array('ship_date' => 'output_ship_date_field', 'delivery_date' => 'output_delivery_date_field') as $date_column => $date_output) {
                        $$date_output = ($ship_tos[$key][$date_column] != '0000-00-00')
                            ? '<span class="form-control-plaintext p-0">' . h(prepare_form_data_for_output($ship_tos[$key][$date_column], 'date')) . '</span>'
                            : '';
                    }
                  } else {
                    // Each date with the day it was opened with beside it. After a
                    // refused save a date that was left alone shows what is
                    // stored now, a changed one what was typed.
                    foreach (array('ship_date' => 'output_ship_date_field', 'delivery_date' => 'output_delivery_date_field') as $date_column => $date_output) {
                        $date_field = 'ship_to_id_' . $ship_tos[$key]['ship_to_id'] . '_' . $date_column;
                        $date_stored = pg_order_opened_day($ship_tos[$key][$date_column]);
                        $date_typed = $liveform->get($date_field);
                        $date_parsed = pg_order_ship_date_parse($date_typed, DATE_FORMAT == 'month_day');

                        if (($date_typed === null)
                            || ($date_parsed['ok'] && (pg_order_opened_value($date_parsed['date'], $liveform->get($date_field . '_was'), $date_stored) === $date_stored))
                        ) {
                            $liveform->assign_field_value($date_field, ($date_stored !== '') ? prepare_form_data_for_output($date_stored, 'date') : '');
                        }

                        $$date_output =
                            $liveform->output_field(array('class'=>'form-control', 'type' => 'text', 'id' => $date_field, 'name' => $date_field, 'size' => '10', 'maxlength' => '10', 'data-pg-date' => '')) . pg_order_opened_field($date_field, $date_stored) . pg_fields_script();
                    }
                  }
 
                    // The parcels of this address, each with its carrier, its
                    // status and the format warning the write path set
                    // (includes/fn/shipping.php). A number whose carrier is not
                    // known is listed as well, without a link.
                    $ship_to_id = (int) $ship_tos[$key]['ship_to_id'];
                    $shipment_rows = pg_shipment_rows($ship_to_id);

                    // "Automatic" resolves to the carrier the shipping method
                    // names, else to the guess every screen makes from the
                    // method code, the site's default and the number.
                    if (!isset($shipment_methods)) {
                        $shipment_methods = pg_shipment_methods(array_column($ship_tos, 'ship_to_id'));
                    }

                    $shipment_method = $shipment_methods[$ship_to_id] ?? '';
                    $shipment_default = pg_shipping_default_carrier();

                    foreach ($shipment_rows as $shipment_row) {

                        $shipment = pg_shipment_view($shipment_row, $shipment_method, $shipment_default);

                        if ($shipment['number'] === '') {
                            continue;
                        }

                        require_once(dirname(__FILE__) . '/includes/fn/units_to_send.php');
                        require_once(dirname(__FILE__) . '/includes/fn/shipment_returned.php');

                        if (!pg_shipment_made_good($shipment_row, $shipment_rows)) {
                            $head_addresses[$ship_to_id]['parcels'][] = pg_shipment_pill_word($shipment_row);
                        }

                        $shipment_automatic = pg_shipment_view(array('number' => $shipment['number']), $shipment_method, $shipment_default);

                        $shipment_select = 'ship_to_id_' . $ship_to_id . '_carrier_' . (int) $shipment_row['id'];

                        // A carrier the row keeps as typed has no key; its
                        // name as typed is its option's value.
                        $shipment_typed = ($shipment['named'] && ($shipment['carrier'] === '')) ? $shipment['carrier_name'] : '';

                        $shipment_carrier = $shipment['named'] ? (($shipment_typed !== '') ? $shipment_typed : (string) $shipment['carrier']) : '';
                        $liveform->assign_field_value($shipment_select, pg_order_opened_value($liveform->get($shipment_select), $liveform->get($shipment_select . '_was'), $shipment_carrier));

                        $shipment_delivered_on = pg_shipment_delivered_day($shipment_row);

                        // A parcel: its number (a link when its carrier is
                        // known) with a copy button, its status pill and the day it
                        // arrived, its carrier select.
                        $output_shipping_tracking_numbers .=
                            '<li class="pg-shipment-parcel">
                                ' . (($shipment['url'] !== '')
                                    ? '<a class="pg-link-secondary pg-shipment-number" href="' . h($shipment['url']) . '" target="_blank" rel="noopener noreferrer">' . h($shipment['number']) . '</a>'
                                    : '<span class="pg-shipment-number">' . h($shipment['number']) . '</span>') . '
                                <span class="pg-copy pg-print-none">' . pg_copy_button($shipment['number'], lang('Copy the tracking number')) . '</span>
                                ' . pg_pill(pg_shipment_status_label($shipment['status']), str_replace('theme-', '', pg_shipment_status_class($shipment['status']))) . '
                                ' . (($shipment_delivered_on !== '') ? '<span class="pg-text-meta">' . h($shipment_delivered_on) . '</span>' : '') . '
                                <span class="ms-auto pg-print-none">' . (($status == 'cancelled') ? h($shipment['carrier_name']) :
                                    $liveform->output_field(array(
                                        'type'    => 'select',
                                        'name'    => $shipment_select,
                                        'id'      => $shipment_select,
                                        'class'   => 'form-control form-control-sm',
                                        'options' => pg_shipment_carrier_options($shipment_automatic['carrier_name'], $shipment_typed),
                                    )) . pg_order_opened_field($shipment_select, $shipment_carrier) . '
                                    <label class="visually-hidden" for="' . h($shipment_select) . '">' . h(lang(array('string' => 'Shipping carrier of {var:1}', 'vars' => array($shipment['number'])))) . '</label>') . '
                                </span>
                                ' . ($shipment['warning']
                                    ? '<span class="w-100 small fg-emphasis-warning bg-subtle-warning rounded-4 px-3 py-1"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>' . h(pg_shipment_warning_text($shipment['carrier_name'])) . '</span>'
                                    : '') . '
                            </li>';
                    }

                    if ($output_shipping_tracking_numbers !== '') {
                        $output_shipping_tracking_numbers = '<ul class="pg-shipment-parcels">' . $output_shipping_tracking_numbers . '</ul>';
                    }

                    // The address's carrier labels (includes/fn/shipment_labels.php):
                    // each printed through shipment_label.php, cancelled while
                    // its driver can cancel (a marketplace's label has none:
                    // includes/api/outbound/labels.php), and "Create Label"
                    // while a label service is on and the address has no
                    // active label. A package whose marketplace makes its
                    // label for its own carrier now asks the marketplace
                    // instead, with its number of boxes: a carrier label
                    // service's label would be a second shipment. The buttons
                    // and the box count post the form outside the order form
                    // ($output_shipment_label_form). A label service that
                    // books pickups adds "Request Pickup" and its dialog.
                    if (!isset($shipment_label_drivers)) {
                        $shipment_label_drivers = pg_shipment_labels_ready() ? pg_shipment_label_drivers() : array();
                    }

                    if (!isset($shipment_label_pickup_drivers)) {
                        $shipment_label_pickup_drivers = pg_shipment_label_pickup_drivers();
                    }

                    $shipment_label_marketplace = pg_shipment_label_marketplace($ship_to_id);
                    $output_shipment_labels = '';
                    $shipment_label_active = array(0 => false, 1 => false);
                    $shipment_label_pickup = array();

                    foreach (pg_shipment_label_rows($ship_to_id) as $shipment_label) {
                        // An automatic label that could not be made, or a
                        // label the service did not say it made (user_id of
                        // the person who pressed Create Label), is a row
                        // without a number or document: it is shown, never
                        // printed, and Create Label stays.
                        // An asked one says what to do next.
                        if (in_array($shipment_label['state'], array('failed', 'asked'), true)) {
                            $output_shipment_labels .=
                                '<li class="d-flex flex-wrap align-items-center gap-3 py-2 border-bottom">
                                    <span class="badge theme-danger text-wrap text-break">' . ((((int) $shipment_label['user_id'] > 0) || ($shipment_label['state'] === 'asked')) ? lang('The service did not say whether this label was created') : lang('Automatic label could not be created')) . '</span>
                                    <span class="small fg-secondary">' . h(pg_shipment_label_driver_name($shipment_label['driver'])) . ' · ' . get_absolute_time(array('timestamp' => (int) $shipment_label['created_at'], 'type' => 'date')) . '</span>
                                    ' . ((int) $shipment_label['is_return'] ? '<span class="badge theme-info">' . lang('Return Label') . '</span>' : '')
                                    . (($shipment_label['state'] === 'asked') ? '<span class="small w-100">' . lang('Check the shipment at the service. If the label is there, use its number; if it is not, create the label again.') . '</span>' : '') . '
                                </li>';
                            continue;
                        }

                        $shipment_label_cancelled = ($shipment_label['state'] === 'cancelled');
                        $shipment_label_return = (int) $shipment_label['is_return'] ? 1 : 0;
                        // One whose parcel came back leaves Create Label too.
                        $shipment_label_active[$shipment_label_return] = $shipment_label_active[$shipment_label_return] || (!$shipment_label_cancelled && empty($shipment_label['came_back']));

                        // A booked pickup is shown on its label; an active
                        // outbound label of a service that books pickups
                        // offers "Request Pickup" below.
                        $shipment_label_pickup_badge = pg_shipment_label_pickup_badge($shipment_label);

                        if (!$shipment_label_cancelled && !$shipment_label_return && in_array($shipment_label['driver'], $shipment_label_pickup_drivers, true)) {
                            $shipment_label_pickup[] = $shipment_label;
                        }

                        $output_shipment_labels .=
                            '<li class="d-flex flex-wrap align-items-center gap-3 py-2 border-bottom">
                                <span class="fw-medium text-break">' . h($shipment_label['number']) . '</span>
                                <span class="small fg-secondary">' . h(pg_shipment_label_driver_name($shipment_label['driver'])) . ' · ' . get_absolute_time(array('timestamp' => (int) $shipment_label['created_at'], 'type' => 'date')) . '</span>
                                ' . ($shipment_label_return ? '<span class="badge theme-info">' . lang('Return Label') . '</span>' : '') . '
                                ' . ($shipment_label_cancelled ? '<span class="badge theme-secondary">' . lang('Cancelled') . '</span>' : '') . '
                                ' . (($shipment_label_pickup_badge !== '') ? '<span class="badge theme-success text-wrap"><span>' . $shipment_label_pickup_badge . '</span></span>' : '') . '
                                <span class="ms-auto pg-print-none">
                                    <a class="btn btn-link pg-link-secondary py-0" href="shipment_label.php?id=' . (int) $shipment_label['id'] . '" target="_blank" rel="noopener"><i class="bi bi-printer me-1" aria-hidden="true"></i>' . lang('Print Label') . '</a>
                                    ' . (($shipment_label_cancelled || !pg_label_can($shipment_label['driver'], 'cancel')) ? '' : '<button type="submit" form="shipment-label-form" name="label_request" value="cancel-' . (int) $shipment_label['id'] . '" class="btn btn-link pg-link-danger py-0" data-confirm-cancels data-confirm-content="' . h(lang('The label is cancelled at the carrier label service and its tracking number is removed from this address. Continue?')) . '"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . lang('Cancel Label') . '</button>') . '
                                </span>
                            </li>';
                    }

                    // Another parcel of the address, packed or being packed,
                    // gets a label of its own beside the first one's.
                    if ($shipment_label_active[0] && pg_shipment_label_another($ship_to_id)) {
                        $shipment_label_active[0] = false;
                    }

                    if ($output_shipment_labels !== '') {
                        $output_shipment_labels = '<ul class="list-unstyled mb-3">' . $output_shipment_labels . '</ul>';
                    }

                    $shipment_label_by_marketplace = $shipment_label_marketplace && ($shipment_label_marketplace['offer'] === 'create') && !$shipment_label_active[0];

                    // A method that names no carrier and links no driver,
                    // with two or more drivers ready: Create Label opens the
                    // carrier chooser instead of its confirm
                    // (includes/fn/shipment_label_chooser.php).
                    $shipment_label_method = ($shipment_label_drivers && !$shipment_label_by_marketplace && !$shipment_label_active[0]) ? pg_shipment_label_chooser_method_read($ship_to_id) : null;
                    $shipment_label_choose = $shipment_label_method && pg_shipment_label_chooser_due($shipment_label_method['carrier'], $shipment_label_method['method_driver'], $shipment_label_drivers);
                    $shipment_label_chooser_shown = !empty($shipment_label_chooser_shown) || $shipment_label_choose;

                    if (($shipment_label_drivers || $shipment_label_by_marketplace) && !in_array($status, array('incomplete', 'cancelled'), true)) {
                        if ($shipment_label_by_marketplace) {
                            require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/labels.php');
                        }

                        // The label buttons sit at the right of the card's title.
                        $output_shipment_label_actions = '<span class="d-contents">'
                            . ($shipment_label_by_marketplace
                                ? '<label class="visually-hidden" for="label_boxes_' . $ship_to_id . '">' . lang('Boxes') . '</label>'
                                    . '<input type="number" form="shipment-label-form" id="label_boxes_' . $ship_to_id . '" name="label_boxes_' . $ship_to_id . '" value="1" min="1" max="' . mp_label_max_boxes() . '" step="1" class="form-control form-control-sm" style="max-width:5rem" onkeydown="if (event.key === \'Enter\') { event.preventDefault(); document.getElementById(\'label_marketplace_' . $ship_to_id . '\').click(); }">'
                                    . '<button type="submit" form="shipment-label-form" id="label_marketplace_' . $ship_to_id . '" name="label_request" value="marketplace-' . $ship_to_id . '" class="pg-button pg-button-quiet pg-button-sm" data-confirm-content="' . h(lang(array('string' => '{var:1} makes the shipping label of this package for its carrier, one per box. A package not accepted yet is accepted first, which starts its dispatch time. Continue?', 'vars' => array($shipment_label_marketplace['name'])))) . '"><i class="bi bi-upc-scan me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Get {var:1} label', 'vars' => array($shipment_label_marketplace['name'])))) . '</button>'
                                : (($shipment_label_active[0] || !$shipment_label_drivers) ? '' : '<button ' . ($shipment_label_choose ? 'type="button" data-pg-label-chooser="' . $ship_to_id . '"' : 'type="submit" form="shipment-label-form" name="label_request" value="create-' . $ship_to_id . '" data-confirm-content="' . h(lang('A shipment is opened at the carrier label service for this address and its label is bought. Continue?')) . '"') . ' class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-upc-scan me-1" aria-hidden="true"></i>' . lang('Create Label') . '</button>'))
                            . (($shipment_label_active[1] || !$shipment_label_drivers) ? '' : '<button type="submit" form="shipment-label-form" name="label_request" value="return-' . $ship_to_id . '" class="pg-button pg-button-quiet pg-button-sm" data-confirm-content="' . h(lang('A return shipment, collected from this address and delivered to the store, is opened at the carrier label service and its label is bought. Continue?')) . '"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>' . lang('Create Return Label') . '</button>')
                            . (!$shipment_label_pickup ? '' : '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="dialog" data-bs-target="#shipment_pickup_' . $ship_to_id . '"><i class="bi bi-truck me-1" aria-hidden="true"></i>' . lang('Request Pickup') . '</button>'
                                . pg_shipment_label_pickup_dialog('shipment_pickup_' . $ship_to_id, 'shipment-label-form', 'pickup-' . $ship_to_id, pg_shipment_label_pickup_warning(pg_shipment_label_pickup_booked(array($shipment_label_pickup)))))
                            . '</span>';
                    }

                    if ($output_shipment_labels !== '') {
                        $output_shipment_labels =
                            '<div class="form-field mt-5" id="shipment-labels-' . (int) $ship_to_id . '">
                                <span class="form-label d-block">' . lang('Shipping Labels') . '</span>
                                ' . $output_shipment_labels . '
                            </div>';
                    }

                  // A cancelled order lists its numbers above but takes no new one.
                  if ($status != 'cancelled') {
                  // The numbers of the address, with what a refused save had
                  // added or taken out laid over them.
                  $shipment_numbers = array();

                  foreach ($shipment_rows as $shipment_row) {
                      if (trim((string) $shipment_row['number']) !== '') {
                          $shipment_numbers[] = $shipment_row['number'];
                      }
                  }

                  $shipment_numbers_name = 'ship_to_id_' . $ship_to_id . '_tracking_numbers';
                  $shipment_numbers_merged = pg_order_opened_merge_numbers($liveform->get($shipment_numbers_name), $liveform->get($shipment_numbers_name . '_was'), $shipment_numbers);
                  $liveform->assign_field_value($shipment_numbers_name, implode(',', $shipment_numbers_merged['numbers']));

                // One field per address: the id carries the address, so a second
                // recipient's field is not a duplicate id that tagin never reaches.
                $shipment_numbers_field = 'ship_to_id_tracking_numbers_' . $ship_to_id;

                $output_shipping_tracking_numbers_field = $liveform->output_field(array('type'=>'text', 'id'=>$shipment_numbers_field, 'name'=>$shipment_numbers_name,'class'=>'form-control tagin min-height-tagin', 'data-pg-chips' => '' )) . pg_order_opened_field($shipment_numbers_name, implode(',', $shipment_numbers)) . pg_fields_script();

                // A number typed by mistake recorded what its parcel carried
                // (pg_units_left_record()); taking the number away leaves that.
                if ((int) db_value("SELECT COUNT(*) FROM order_items WHERE (ship_to_id = '" . (int) $ship_to_id . "') AND (show_shipped_quantity = 1) AND (shipped_quantity < quantity)" . pg_order_item_active_sql()) > 0) {
                    $output_shipping_tracking_numbers_field .= '<p class="form-text fg-secondary mb-0 mt-2 pg-print-none">' . h(lang('A tracking number you remove leaves the shipped quantity recorded with it. To clear that too, empty the Shipped box beside the product above.')) . '</p>';
                }

                // A label, not an aria-label: the chips box takes its name
                // from the hidden input's <label>.
                $output_tracking_numbers_caption = '<label class="form-label" for="' . h($shipment_numbers_field) . '">' . lang('Tracking Numbers') . '</label>';

                // "Mark as shipped" under the tracking numbers: what "Mark
                // Shipped Selected" writes, for this address, with the numbers
                // typed here. Drawn while the address has a line to ship and
                // no number its customer was told of (pg_order_ship_mark_offered()),
                // with the line saying whether the customer is e-mailed.
                $ship_mark = pg_order_ship_mark_read($id, $ship_to_id, $ship_marks_read);

                $ship_mark_waits = (is_array($ship_mark) && ($ship_mark['waits'] > 0))
                    ? '<p class="form-text fg-secondary mb-0" data-pg-ship-waits><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>' . h(pg_units_waiting_text($ship_mark['waits'])) . '</p>'
                    : '';

                // Nothing of it can go: the sentence stands without the button.
                if (is_array($ship_mark) && $ship_mark['not_in'] && ($ship_mark_waits !== '')) {
                    $output_ship_mark = '<div class="pg-shipment-mark pg-print-none mt-5">' . $ship_mark_waits . '</div>';
                }

                if (is_array($ship_mark) && $ship_mark['offered']) {
                    $ship_mark_shown = true;
                    $output_ship_mark =
                        '<div class="pg-shipment-mark pg-print-none mt-5">
                            <button type="submit" name="submit_mark_shipped" value="' . $ship_to_id . '" class="pg-button pg-button-quiet pg-button-sm" aria-describedby="pg_ship_mark_help_' . $ship_to_id . '"' . pg_order_ship_mark_ask_attribute($ship_mark['ask']) . '><i class="bi bi-truck" aria-hidden="true"></i>' . h(lang('Mark as shipped')) . '</button>
                            <p class="form-text fg-secondary mb-0 mt-2" id="pg_ship_mark_help_' . $ship_to_id . '">' . h(lang('Saves today as the ship date with the tracking numbers and stays on this order.')) . '</p>
                            ' . $ship_mark_waits . '
                            ' . pg_order_ship_mark_mail_line(pg_order_shipped_mail_status(), pg_order_cancellation_mails_customer($head_order), $ship_mark_address, $ship_mark_door) . '
                        </div>';
                }
                  }

                  // Goods arrived but the delivery was not announced, for a
                  // reason only staff can settle: why, and "Mark as delivered".
                  $output_ship_mark .= pg_delivery_told_card($id, $ship_to_id, $status, $delivery_read);
                }

                // If the shipping method still exists, then show name and code and link to it.
                if ($recipient['shipping_method_id']) {

                    $shipping_method =
                        '<a class="pg-link-secondary" href="edit_shipping_method.php?id=' . h($recipient['shipping_method_id']) . '">' .
                            h($recipient['shipping_method_name'] . ((trim((string) $recipient['shipping_method_code']) !== '') ? ' (' . $recipient['shipping_method_code'] . ')' : '')) .
                        '</a>';

                    // The place a pickup order is collected at, also when the location
                    // was turned off after the order was placed.
                    $pickup_location = pg_stock_pickup_location($recipient['shipping_method_id'], false);

                    if ($pickup_location) {
                        $shipping_method .= '<div class="small fg-secondary">' . h(lang('Pickup at') . ': ' . pg_stock_pickup_place($pickup_location)) . '</div>';
                    }

                // Otherwise the shipping method no longer exists, so just show code.
                } else {
                    $shipping_method = h($recipient['shipping_method_code']);
                }

                $output_custom_field_cells = '';
                
                // loop through the custom field names in order to output cells for values
                foreach ($custom_field_names as $custom_field_name) {
                    // An address of a multi-address order may have no answer
                    // for a field another address filled in.
                    $custom_field_value = isset($ship_tos_for_custom_fields[$ship_tos[$key]['ship_to_id']][$custom_field_name])
                        ? $ship_tos_for_custom_fields[$ship_tos[$key]['ship_to_id']][$custom_field_name]
                        : array('data' => '', 'type' => '');

                    $data = $custom_field_value['data'];
                    $type = $custom_field_value['type'];
                    
                    // assume that we need to prepare data for HTML until we find out otherwise
                    $prepare_for_html = TRUE;
                    
                    // if type is html, then don't prepare data for html, because data is already html
                    if ($type == 'html') {
                        $prepare_for_html = FALSE;
                    }
                    
                    // A row of the card's list, headed with the question as the
                    // customer read it, like the printed order and the packing
                    // slip, and left out when the address has no answer for it.
                    $output_custom_field_cells .= pg_order_view_kv(
                        pg_form_answer_question($custom_field_value['label'] ?? '', $custom_field_name),
                        prepare_form_data_for_output($data, $type, $prepare_for_html)
                    );
                }
                
                $output_ship_dates_row = '';

                // Labelled boxes, in one row with the tracking numbers; a
                // cancelled order shows its dates as text, so their captions
                // name no field.
                if ($status != 'incomplete') {
                    $ship_dates_field_id = 'ship_to_id_' . (int) $ship_tos[$key]['ship_to_id'];

                    foreach (array('ship_date' => array(lang('Ship Date'), $output_ship_date_field), 'delivery_date' => array(lang('Delivery Date'), $output_delivery_date_field)) as $date_column => $date_box) {
                        $output_ship_dates_row .= '
                            <div class="form-field">
                                ' . (($status == 'cancelled')
                                    ? '<span class="form-label d-block">' . $date_box[0] . '</span>'
                                    : '<label class="form-label" for="' . $ship_dates_field_id . '_' . $date_column . '">' . $date_box[0] . '</label>') . '
                                ' . (($date_box[1] !== '') ? $date_box[1] : '<span class="form-control-plaintext p-0">&mdash;</span>') . '
                            </div>';
                    }
                }

                // The order list's shipment tracking button jumps to the first
                // card's shipping fields; the others carry their address id,
                // so no id repeats.
                $tracking_anchor_id = ($shipment_cards === array())
                    ? 'trackin_number_from_view_orders'
                    : 'trackin_number_from_view_orders_' . (int) $ship_tos[$key]['ship_to_id'];

                // The shipping address as an address block, the salutation
                // before the name; phone and address type in grey under it,
                // then the postcode and district notes and Address verified.
                $shipping_address = $ship_tos[$key];
                $shipping_address_id = 'pg_ship_address_' . (int) $ship_tos[$key]['ship_to_id'];
                $shipping_address_meta = implode(' · ', array_filter(array(
                    pg_phone_call_link($ship_tos[$key]['phone_number']),
                    pg_order_view_address_type($ship_tos[$key]['address_type']),
                ), 'strlen'));

                // A parcel closed short on the Pack screen: the "Short" pill,
                // its missing lines and "Finish the pack".
                $output_pack_short = '';

                if (pg_pick_waves_ready()) {
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
                    $output_pack_short = pg_pack_short_notice((int) $ship_tos[$key]['ship_to_id']);
                }

                $shipment_cards[(int) $ship_tos[$key]['ship_to_id']] = array(
                    'name' => (string) $ship_tos[$key]['ship_to_name'],
                    'actions' => $output_shipment_label_actions,
                    'top' =>
                        '<div class="pg-shipment-top">
                            <div class="pg-shipment-address">
                                <div class="pg-shipment-caption">' . h(lang('Shipping address')) . '<span class="pg-copy pg-print-none">' . pg_copy_button(implode("\n", pg_order_view_address_lines($shipping_address)), lang('Copy the shipping address'), $shipping_address_id) . '</span></div>
                                ' . pg_order_view_address_block($shipping_address, $shipping_address_id) . '
                                ' . (($shipping_address_meta !== '') ? '<p class="pg-address-meta">' . $shipping_address_meta . '</p>' : '') . '
                                ' . str_replace('col-12 small', 'd-block small', $output_postcode_province) . '
                                ' . (($ship_tos[$key]['address_verified'] == 1) ? '<p class="pg-address-same"><i class="bi bi-patch-check" aria-hidden="true"></i>' . h(lang('Address verified')) . '</p>' : '') . '
                                ' . $output_pack_short . '
                            </div>
                            <dl class="pg-kv">
                                ' . pg_order_view_kv(lang('Shipping Method'), $shipping_method) . '
                                ' . pg_order_view_kv(lang('Req. Arrival Date'), $output_arrival_date) . '
                                ' . pg_order_view_kv(lang('Shipping Cost'), '<span class="pg-tabular">' . $order_amount($ship_tos[$key]['shipping_cost'] / 100) . '</span>') . '
                                ' . pg_order_view_kv(lang('Packages'), h($ship_tos[$key]['packages'])) . '
                                ' . $output_custom_field_cells . '
                            </dl>
                        </div>',
                    // Under the lines, on a hairline: the two dates and the
                    // tracking numbers in one row, the parcels under them,
                    // then the labels. An incomplete order has none of them.
                    'fields' => ($status != 'incomplete')
                        ? '<div class="pg-shipment-fields" id="' . $tracking_anchor_id . '">
                            <div class="pg-shipment-fields-row">
                                ' . $output_ship_dates_row . '
                                <div class="form-field pg-shipment-numbers">
                                    ' . $output_tracking_numbers_caption . '
                                    ' . (($output_shipping_tracking_numbers_field !== '') ? $output_shipping_tracking_numbers_field : (($output_shipping_tracking_numbers === '') ? '<span class="form-control-plaintext p-0">&mdash;</span>' : '')) . '
                                </div>
                            </div>
                            ' . pg_order_proof_hold_html($id, $ship_tos[$key]['ship_to_id']) . $output_ship_mark . '
                            ' . $output_shipping_tracking_numbers . '
                            ' . $output_shipment_labels . '
                        </div>'
                        : '<span id="' . $tracking_anchor_id . '"></span>',
                );
            }
            
            $output_custom_field_1_heading = '';

            // If the first custom product field is active, then output heading for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL != '') {
                $output_custom_field_1_heading = h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL);
            }

            $output_custom_field_2_heading = '';

            // If the second custom product field is active, then output heading for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL != '') {
                $output_custom_field_2_heading = h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL);
            }

            $output_custom_field_3_heading = '';

            // If the third custom product field is active, then output heading for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL != '') {
                $output_custom_field_3_heading = h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL);
            }

            $output_custom_field_4_heading = '';

            // If the fourth custom product field is active, then output heading for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL != '') {
                $output_custom_field_4_heading = h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL);
            }
            
 
            
            // get all order items in order for this ship to
            $query = "SELECT
                        order_items.id,
                        order_items.product_name,
                        order_items.quantity,
                        order_items.price,
                        order_items.recurring_payment_period,
                        order_items.recurring_number_of_payments,
                        order_items.recurring_start_date,
                        order_items.calendar_event_id,
                        order_items.recurrence_number,
                        order_items.show_shipped_quantity,
                        order_items.shipped_quantity,
                        " . $stock_taken_column . "
                        products.inventory AS stock_tracked,
                        products.id as product_id,
                        products.image_name as image_name,
                        " . pg_order_line_title_sql() . " AS short_description,
                        products.form_quantity_type,
                        products.custom_field_1,
                        products.custom_field_2,
                        products.custom_field_3,
                        products.custom_field_4
                     FROM order_items
                     LEFT JOIN products ON order_items.product_id = products.id
                     WHERE order_id = ? AND ship_to_id = ?" . pg_order_item_active_sql();
            $result = db_q($query, array((string) $id, (string) $ship_tos[$key]['ship_to_id'])) or output_error('Query failed.');
            
            $order_items = array();
            
            // loop through order items in order to add them to array
            while ($row = mysqli_fetch_assoc($result)) {
                $order_items[] = $row;
                $head_items++;
                $head_units += (int) $row['quantity'];
            }

            if (isset($head_addresses[(int) $ship_tos[$key]['ship_to_id']])) {
                $head_addresses[(int) $ship_tos[$key]['ship_to_id']]['lines'] = $order_items;
            }
            
            // loop through order items in order to output them
            foreach ($order_items as $order_item) {
                $order_item_id = $order_item['id'];
                $product_name = $order_item['product_name'];
                $image_name = pg_product_picture_shown($order_item['image_name'], $line_pictures);
                $quantity = $order_item['quantity'];
                $product_price = $order_item['price'] / 100;
                $product_total = ($order_item['price'] * $quantity) / 100;
                $recurring_payment_period = $order_item['recurring_payment_period'];
                $recurring_number_of_payments = $order_item['recurring_number_of_payments'];
                $recurring_start_date = $order_item['recurring_start_date'];
                $calendar_event_id = $order_item['calendar_event_id'];
                $recurrence_number = $order_item['recurrence_number'];
                $show_shipped_quantity = $order_item['show_shipped_quantity'];
                $shipped_quantity = $order_item['shipped_quantity'];
                $product_id = $order_item['product_id'];
                $short_description = h($order_item['short_description']);
                
                // The product's name (its short description, else its SKU), a link
                // to the product while it exists; the SKU and a calendar event's name
                // and time join the row's grey line.
                $output_line_meta = array();
                $output_product_name = ($short_description !== '') ? $short_description : h($product_name);

                if ($short_description !== '') {
                    $output_line_meta[] = h($product_name);
                }

                $output_image = $image_name ? '<img class="pg-line-image" src="' . h(pg_file_page_address($image_name)) . '" alt=""/>' : '';

                if ($product_id) {
                    $output_product_name = '<a href="edit_product.php?id=' . (int) $product_id . '" class="pg-link-secondary">' . $output_product_name . '</a>';

                    if ($output_image !== '') {
                        $output_image = '<a href="edit_product.php?id=' . (int) $product_id . '" class="d-block" tabindex="-1" aria-hidden="true">' . $output_image . '</a>';
                    }
                }

                if ((CALENDARS == TRUE) && ($calendar_event_id != 0)) {
                    $output_line_meta[] = pg_order_view_line_event(
                        pg_calendar_event_reserved($calendar_event_id, $recurrence_number),
                        pg_calendar_event_date_gone_now($calendar_event_id, $recurrence_number)
                    );
                }

                $output_line_meta[] = $booking_lines[(int) $order_item_id] ?? '';
                $output_line_meta[] = ($status == 'cancelled') ? '' : ($bundle_gift_lines[(int) $order_item_id] ?? '');
                
                $output_shipped_quantity_field = '';
                
                // A cancelled order shows the quantity it had, read only.
                if ($status == 'cancelled') {
                    if ($show_shipped_quantity == 1) {
                        $output_shipped_quantity_field = '<span class="pg-tabular">' . (int) $shipped_quantity . '</span>';
                    }

                // if the order is complete, then show shipped quantity field
                } elseif ($status != 'incomplete') {
                    $shipped_quantity_name = 'order_item_id_' . $order_item_id . '_shipped_quantity';
                    $shipped_quantity_stored = pg_order_opened_quantity(array('show_shipped_quantity' => $show_shipped_quantity, 'shipped_quantity' => $shipped_quantity));
                    $liveform->assign_field_value($shipped_quantity_name, pg_order_opened_value($liveform->get($shipped_quantity_name), $liveform->get($shipped_quantity_name . '_was'), $shipped_quantity_stored));

                    // A whole number from 0 to the ordered quantity (update_order()
                    // refuses anything else); max stops the + button there.
                    // Inputmask's right alignment would override text-center.
                    $output_shipped_quantity_field = $liveform->output_field(array('class'=>'form-control text-center border-start-0 border-end-0','type'=>'text', 'id'=>'order_item_id_' . $order_item_id . '_shipped_quantity', 'name'=>'order_item_id_' . $order_item_id . '_shipped_quantity', 'size'=>'2', 'maxlength'=>'9', 'min'=>'0', 'max'=>(string) (int) $quantity, 'inputmode'=>'numeric', 'aria-label'=>lang('Shipped Qty'), 'data-inputmask-alias'=>'integer', 'data-inputmask-allowminus'=>'false', 'data-inputmask-rightalign'=>'false', 'data-inputmask-placeholder'=>'0'));
                    
                    
                    $output_shipped_quantity_field = '
                        <div class="input-group number-controls">
                            <button class="btn material-icons minus border border-end-0 pg-print-none" type="button" aria-label="' . h(lang('Decrease')) . '">remove</button>
                            ' . $output_shipped_quantity_field . pg_order_opened_field($shipped_quantity_name, $shipped_quantity_stored) . '
                            <button class="btn material-icons plus border border-start-0 pg-print-none" type="button" aria-label="' . h(lang('Increase')) . '">add</button>
                        </div>';


                    
                    
                    
                }
                
                $output_recurring_payment_period = '';
                $output_recurring_number_of_payments = '';
                $output_recurring_start_date = '';
                
                // if order item is a recurring order item, then prepare 
                if ($recurring_payment_period != '') {
                    $output_recurring_payment_period = pg_order_view_line_meta_part(h(lang('Payment Period')), lang($recurring_payment_period));
                    
                    // if the number of payments is set to 0, then change value to "No limit"
                    if ($recurring_number_of_payments == 0) {
                        $output_recurring_number_of_payments = lang('No limit');
                        
                    // else the number of payments is greater than 0, so show value
                    } else {
                        $output_recurring_number_of_payments = pg_format_number($recurring_number_of_payments, 0);
                    }
                    $output_recurring_number_of_payments = pg_order_view_line_meta_part(h(lang('Number of Payments')), $output_recurring_number_of_payments);
                        
                    $output_recurring_start_date = pg_order_view_line_meta_part(h(lang('Start Date')), get_absolute_time(array('timestamp' => strtotime($recurring_start_date), 'type' => 'date')));
                }

                $output_custom_field_1 = '';
                // If the first custom product field is active, then output cell for it.
                if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL != '') {

                    $output_custom_field_1 = pg_order_view_line_meta_part($output_custom_field_1_heading, h($order_item['custom_field_1']));
                }

                $output_custom_field_2= '';

                // If the second custom product field is active, then output cell for it.
                if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL != '') {
                    $output_custom_field_2 = pg_order_view_line_meta_part($output_custom_field_2_heading, h($order_item['custom_field_2']));
                }

                $output_custom_field_3 = '';

                // If the third custom product field is active, then output cell for it.
                if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL != '') {
                    $output_custom_field_3 = pg_order_view_line_meta_part($output_custom_field_3_heading, h($order_item['custom_field_3']));
                }

                $output_custom_field_4 = '';

                // If the fourth custom product field is active, then output cell for it.
                if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL != '') {
                    $output_custom_field_4 = pg_order_view_line_meta_part($output_custom_field_4_heading, h($order_item['custom_field_4']));
                }

                $output_gift_cards = '';
                
                // get maximum quantity number, so we can determine how many gift cards there are for this order item
                $number_of_gift_cards = $lines_read['gift_cards'][(int) $order_item_id] ?? 0;
                
                // if there is a gift card for this order item, then prepare to output gift card data
                if ($number_of_gift_cards > 0) {
                    // create loop in order to output all gift cards
                    for ($quantity_number = 1; $quantity_number <= $number_of_gift_cards; $quantity_number++) {
                     
                        $output_legend_content = lang('Gift Card');
                        
                        // if number of gift cards is greater than 1, then add quantity number to legend
                        if ($number_of_gift_cards > 1) {
                            $output_legend_content .= ' (' . lang(array( 'string'=>'{var:1} of {var:2}','vars'=>array($quantity_number,$number_of_gift_cards) )) . ')'; 
                        }

                        // Get gift card data from database.
                        $order_item_gift_card = db_item(
                            "SELECT
                                gift_cards.id,
                                gift_cards.code,
                                order_item_gift_cards.from_name,
                                order_item_gift_cards.recipient_email_address,
                                order_item_gift_cards.message,
                                order_item_gift_cards.delivery_date
                            FROM order_item_gift_cards
                            LEFT JOIN gift_cards ON ((order_item_gift_cards.order_item_id = gift_cards.order_item_id) AND (order_item_gift_cards.quantity_number = gift_cards.quantity_number))
                            WHERE
                                (order_item_gift_cards.order_item_id = '" . $order_item_id . "')
                                AND (order_item_gift_cards.quantity_number = '" . $quantity_number . "')");

                        $output_code = '';

                        if ($order_item_gift_card['id']) {
                            $output_code = '<a class="pg-link-secondary" href="edit_gift_card.php?id=' . $order_item_gift_card['id'] . '">' . output_gift_card_code($order_item_gift_card['code']) . '</a>';
                        }

                        $output_delivery_date = '';

                        if (($delivery_word = pg_order_gift_card_delivery_word($order_item_id, $order_item_gift_card['delivery_date'])) !== '') {
                            $output_delivery_date = $delivery_word;

                        } else {
                            $output_delivery_date = get_absolute_time(array('timestamp' => strtotime($order_item_gift_card['delivery_date']), 'type' => 'date'));
                        }
                        
                        $output_gift_cards .=
                            pg_order_view_line_part(
                                $output_legend_content,
                                '<div class="order-line-facts">
                                        ' . pg_order_view_line_fact(lang('Code'), $output_code) . '
                                        ' . pg_order_view_line_fact(lang('Amount'), $order_amount($product_price)) . '
                                        ' . pg_order_view_line_fact(lang('Recipient Email'), h($order_item_gift_card['recipient_email_address'])) . '
                                        ' . pg_order_view_line_fact(lang('From Name'), h($order_item_gift_card['from_name'])) . '
                                        ' . pg_order_view_line_fact(lang('Message'), nl2br(h($order_item_gift_card['message']))) . '
                                        ' . pg_order_view_line_fact(lang('Delivery Date'), $output_delivery_date) . '
                                    </div>'
                            );
                    }
                }

                // assume that there is not a form to output until we find out otherwse
                $output_forms = '';
                
                // get maximum quantity number, so we can determine how many product forms there are for this order item
                $number_of_forms = $order_forms[(int) $order_item_id]['own'] ?? 0;
                
                // if there is a form for this order item, then prepare to output form
                if ($number_of_forms > 0) {
                    // create loop in order to output all forms
                    for ($quantity_number = 1; $quantity_number <= $number_of_forms; $quantity_number++) {
                       
                        $output_legend_content = lang('Form');
                        
                        // if number of forms is greater than 1, then add quantity number to legend
                        if ($number_of_forms > 1) {
                            $output_legend_content .= ' (' . lang(array( 'string'=>'{var:1} of {var:2}','vars'=>array($quantity_number,$number_of_forms) )) . ')';  
                        }

                        // The answers of a piece given back are nobody's order any more.
                        if (pg_order_piece_is_back($order_units_back[(int) $order_item_id] ?? null, $quantity_number, $number_of_forms)) {
                            $output_legend_content .= ' ' . pg_pill(lang('Returned'), 'rose');
                        }
                        
                        $output_forms .=
                            pg_order_view_line_part($output_legend_content, '<table>' . pg_order_long_words_breakable(get_submitted_product_form_content_without_form_fields($order_item_id, $quantity_number, 'backend')) . '</table>' . pg_order_line_answers_button($id, $order_item_id, $quantity_number));
                    }

                    $output_forms .= pg_product_form_pieces_without_html($order_item['form_quantity_type'], $quantity, $number_of_forms);
                }

                // The forms of a bundle's products, after the line's own.
                foreach (pg_order_line_part_forms($order_forms, $order_item_id, true) as $part_form) {
                    $output_forms .= pg_order_view_line_part(h($part_form['legend']), '<table>' . pg_order_long_words_breakable(get_submitted_product_form_content_without_form_fields($order_item_id, $part_form['piece'], 'backend', $part_form['part'])) . '</table>')
                        . pg_order_part_without_html($part_form);
                }
                
                // The line's row: quantity × price, the shipped quantity over
                // the ordered one, the total; the rest in its grey line. A
                // line with no address goes into the card after the shipments.
                // A cancelled order's put-back lowered stock_taken, so its
                // "Taken from stock" note would read as oversold: none there.
                $units_added_text = pg_units_left_added_text($units_left_marks[(int) $order_item_id] ?? null);

                $output_line_row = pg_order_view_line(array(
                    'name_html' => $output_product_name . ($line_states[(int) $order_item_id] ?? ($no_address_notes[(int) $order_item_id] ?? '')),
                    'image_html' => $output_image,
                    'meta' => array_merge($output_line_meta, array(
                        pg_order_view_contents_fact($lines_read['components'][(int) $order_item_id] ?? array(), $quantity, $status != 'cancelled', $order_units[(int) $order_item_id]['refunded'] ?? 0),
                        ($status == 'cancelled') ? '' : pg_order_view_stock_taken_fact($order_item['stock_taken'], $quantity, $order_item['stock_tracked'], $order_item['stock_returned'], $order_units[(int) $order_item_id]['refunded'] ?? 0),
                        pg_order_view_line_places($id, $order_item_id),
                        pg_order_made_forms_line($id, $order_item_id, $user),
                        isset($access_waiting[(int) $order_item_id]) ? pg_order_view_line_meta_part(h(lang('Access')), h(lang('When the payment arrives'))) : '',
                        $output_recurring_payment_period,
                        $output_recurring_number_of_payments,
                        $output_recurring_start_date,
                        $output_custom_field_1,
                        $output_custom_field_2,
                        $output_custom_field_3,
                        $output_custom_field_4,
                    )),
                    'amount_html' => (int) $quantity . ' × ' . $order_amount($product_price),
                    'shipped_html' => pg_order_view_line_shipped($output_shipped_quantity_field, $quantity),
                    'total_html' => $order_amount($product_total),
                    'parts_html' => (($units_added_text !== '') ? '<p class="form-text fg-secondary mb-2 pg-print-none" data-pg-units-added><i class="bi bi-truck me-1" aria-hidden="true"></i>' . h($units_added_text) . '</p>' : '') . $output_gift_cards . $output_forms . pg_event_ticket_move_button($order_item_id, $calendar_event_id, $status, $user, pg_order_proof_line_name($order_item)) . pg_event_ticket_fewer_button($order_item_id, $calendar_event_id, $quantity, $order_awaiting_payment, pg_order_proof_line_name($order_item)) . pg_order_proof_block($id, $order_item_id, pg_order_proof_line_name($order_item)),
                ));

                if ((int) $ship_tos[$key]['ship_to_id'] > 0) {
                    $shipment_lines[(int) $ship_tos[$key]['ship_to_id']] = ($shipment_lines[(int) $ship_tos[$key]['ship_to_id']] ?? '') . $output_line_row;
                } else {
                    $unshipped_lines .= $output_line_row;
                    $unshipped_ships = ($status != 'incomplete');
                }
            }
            

            
        
        }
        
        // if the order is complete, then output save (a cancelled order has
        // nothing to save: its shipping is read only)
        if (($status != 'incomplete') && ($status != 'cancelled')) {
            $output_save_button = '<button type="submit" name="submit_save" value="Save" class="btn my-1  btn-solid theme-success "><i class="bi bi-floppy me-3" aria-hidden="true"></i><span class="pg-btn-label" >' . lang(array('string'=>'Save') ) . '</span></button>';
        }

    // else a real ship to does not exist
    } else {
        $output_custom_field_1_heading = '';

        // If the first custom product field is active, then output heading for it.
        if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL != '') {
            $output_custom_field_1_heading =  h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL);
        }

        $output_custom_field_2_heading = '';

        // If the second custom product field is active, then output heading for it.
        if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL != '') {
            $output_custom_field_2_heading = h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL);
        }

        $output_custom_field_3_heading = '';

        // If the third custom product field is active, then output heading for it.
        if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL != '') {
            $output_custom_field_3_heading = h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL);
        }

        $output_custom_field_4_heading = '';

        // If the fourth custom product field is active, then output heading for it.
        if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL != '') {
            $output_custom_field_4_heading = h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL);
        }
        
        // get all order items in order for this ship to
        $query = "SELECT
                    order_items.id,
                    order_items.product_name,
                    order_items.quantity,
                    order_items.price,
                    order_items.recurring_payment_period,
                    order_items.recurring_number_of_payments,
                    order_items.recurring_start_date,
                    order_items.calendar_event_id,
                    order_items.recurrence_number,
                    " . $stock_taken_column . "
                    products.inventory AS stock_tracked,
                    products.id as product_id,
                    products.image_name as image_name,
                    " . pg_order_line_title_sql() . " AS short_description,
                    products.form_quantity_type,
                    products.custom_field_1,
                    products.custom_field_2,
                    products.custom_field_3,
                    products.custom_field_4
                 FROM order_items
                 LEFT JOIN products ON order_items.product_id = products.id
                 WHERE order_id = ?" . pg_order_item_active_sql();
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        
        $order_items = array();
        
        // loop through order items in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $order_items[] = $row;
            $head_items++;
            $head_units += (int) $row['quantity'];
        }
        

        // loop through order items in order to output them
        $counter_waiting = ($order_type === 'local') ? pg_counter_handover_lines($id) : array();
        $counter_handed = ($order_type === 'local') ? pg_counter_handed_lines($id) : array();

        foreach ($order_items as $order_item) {
            $order_item_id = $order_item['id'];
            $image_name = pg_product_picture_shown($order_item['image_name'], $line_pictures);
            $product_name = $order_item['product_name'];
            $quantity = $order_item['quantity'];
            $product_price = $order_item['price'] / 100;
            $product_total = ($order_item['price'] * $quantity) / 100;
            $recurring_payment_period = $order_item['recurring_payment_period'];
            $recurring_number_of_payments = $order_item['recurring_number_of_payments'];
            $recurring_start_date = $order_item['recurring_start_date'];
            $calendar_event_id = $order_item['calendar_event_id'];
            $recurrence_number = $order_item['recurrence_number'];
            $product_id = $order_item['product_id'];
            $short_description = h($order_item['short_description']);
            

            // The product's name (its short description, else its SKU), a link
            // to the product while it exists; the SKU and a calendar event's name
            // and time join the row's grey line.
            $output_line_meta = array();
            $output_product_name = ($short_description !== '') ? $short_description : h($product_name);

            if ($short_description !== '') {
                $output_line_meta[] = h($product_name);
            }

            $output_image = $image_name ? '<img class="pg-line-image" src="' . h(pg_file_page_address($image_name)) . '" alt=""/>' : '';

            if ($product_id) {
                $output_product_name = '<a href="edit_product.php?id=' . (int) $product_id . '" class="pg-link-secondary">' . $output_product_name . '</a>';

                if ($output_image !== '') {
                    $output_image = '<a href="edit_product.php?id=' . (int) $product_id . '" class="d-block" tabindex="-1" aria-hidden="true">' . $output_image . '</a>';
                }
            }

            if ((CALENDARS == TRUE) && ($calendar_event_id != 0)) {
                $output_line_meta[] = pg_order_view_line_event(
                    pg_calendar_event_reserved($calendar_event_id, $recurrence_number),
                    pg_calendar_event_date_gone_now($calendar_event_id, $recurrence_number)
                );
            }

            $output_line_meta[] = $booking_lines[(int) $order_item_id] ?? '';
            $output_line_meta[] = ($status == 'cancelled') ? '' : ($bundle_gift_lines[(int) $order_item_id] ?? '');
            
            $output_recurring_payment_period = '';
            $output_recurring_number_of_payments = '';
            $output_recurring_start_date = '';
            
            // if order item is a recurring order item, then prepare 
            if ($recurring_payment_period != '') {
                $output_recurring_payment_period = pg_order_view_line_meta_part(h(lang('Payment Period')), lang($recurring_payment_period));
                
                // if the number of payments is set to 0, then change value to "No limit"
                if ($recurring_number_of_payments == 0) {
                    $output_recurring_number_of_payments = lang('No limit');
                    
                // else the number of payments is greater than 0, so show value
                } else {
                    $output_recurring_number_of_payments = pg_format_number($recurring_number_of_payments, 0);
                }
                $output_recurring_number_of_payments = pg_order_view_line_meta_part(h(lang('Number of Payments')), $output_recurring_number_of_payments);
                        
                $output_recurring_start_date = pg_order_view_line_meta_part(h(lang('Start Date')), get_absolute_time(array('timestamp' => strtotime($recurring_start_date), 'type' => 'date')));
            }

            $output_custom_field_1 = '';

            // If the first custom product field is active, then output cell for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL != '') {
                $output_custom_field_1 = pg_order_view_line_meta_part($output_custom_field_1_heading, h($order_item['custom_field_1']));
            }

            $output_custom_field_2 = '';

            // If the second custom product field is active, then output cell for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL != '') {
                $output_custom_field_2 = pg_order_view_line_meta_part($output_custom_field_2_heading, h($order_item['custom_field_2']));
            }

            $output_custom_field_3 = '';

            // If the third custom product field is active, then output cell for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL != '') {
                $output_custom_field_3 = pg_order_view_line_meta_part($output_custom_field_3_heading, h($order_item['custom_field_3']));
            }

            $output_custom_field_4 = '';

            // If the fourth custom product field is active, then output cell for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL != '') {
                $output_custom_field_4 = pg_order_view_line_meta_part($output_custom_field_4_heading, h($order_item['custom_field_4']));
            }

            $output_gift_cards = '';
            
            // get maximum quantity number, so we can determine how many gift cards there are for this order item
            $number_of_gift_cards = $lines_read['gift_cards'][(int) $order_item_id] ?? 0;
            
            // if there is a gift card for this order item, then prepare to output gift card data
            if ($number_of_gift_cards > 0) {
                // create loop in order to output all gift cards
                for ($quantity_number = 1; $quantity_number <= $number_of_gift_cards; $quantity_number++) {
                   
                    $output_legend_content = lang('Gift Card');
                    
                    // if number of gift cards is greater than 1, then add quantity number to legend
                    if ($number_of_gift_cards > 1) {
                        $output_legend_content .= ' (' . lang(array( 'string'=>'{var:1} of {var:2}','vars'=>array($quantity_number,$number_of_gift_cards) )) . ')';
                    }

                    // Get gift card data from database.
                    $order_item_gift_card = db_item(
                        "SELECT
                            gift_cards.id,
                            gift_cards.code,
                            order_item_gift_cards.from_name,
                            order_item_gift_cards.recipient_email_address,
                            order_item_gift_cards.message,
                            order_item_gift_cards.delivery_date
                        FROM order_item_gift_cards
                        LEFT JOIN gift_cards ON ((order_item_gift_cards.order_item_id = gift_cards.order_item_id) AND (order_item_gift_cards.quantity_number = gift_cards.quantity_number))
                        WHERE
                            (order_item_gift_cards.order_item_id = '" . $order_item_id . "')
                            AND (order_item_gift_cards.quantity_number = '" . $quantity_number . "')");

                    $output_code = '';

                    if ($order_item_gift_card['id']) {
                        $output_code = '<a class="pg-link-secondary" href="edit_gift_card.php?id=' . $order_item_gift_card['id'] . '">' . output_gift_card_code($order_item_gift_card['code']) . '</a>';
                    }

                    $output_delivery_date = '';

                    if (($delivery_word = pg_order_gift_card_delivery_word($order_item_id, $order_item_gift_card['delivery_date'])) !== '') {
                        $output_delivery_date = $delivery_word;

                    } else {
                        $output_delivery_date = get_absolute_time(array('timestamp' => strtotime($order_item_gift_card['delivery_date']), 'type' => 'date'));
                    }
                    
                    $output_gift_cards .=
                        pg_order_view_line_part(
                                $output_legend_content,
                                '<div class="order-line-facts">
                                    ' . pg_order_view_line_fact(lang('Code'), $output_code) . '
                                    ' . pg_order_view_line_fact(lang('Amount'), $order_amount($product_price)) . '
                                    ' . pg_order_view_line_fact(lang('Recipient Email'), h($order_item_gift_card['recipient_email_address'])) . '
                                    ' . pg_order_view_line_fact(lang('From Name'), h($order_item_gift_card['from_name'])) . '
                                    ' . pg_order_view_line_fact(lang('Message'), nl2br(h($order_item_gift_card['message']))) . '
                                    ' . pg_order_view_line_fact(lang('Delivery Date'), $output_delivery_date) . '
                                </div>'
                            );
                        
                }
            }
            
            // assume that there is not a form to output until we find out otherwse
            $output_forms = '';
            
            // get maximum quantity number, so we can determine how many product forms there are for this order item
            $number_of_forms = $order_forms[(int) $order_item_id]['own'] ?? 0;
            
            // if there is a form for this order item, then prepare to output form
            if ($number_of_forms > 0) {
                // create loop in order to output all forms
                for ($quantity_number = 1; $quantity_number <= $number_of_forms; $quantity_number++) {
                
                    $output_legend_content = lang('Form');
                    
                    // if number of forms is greater than 1, then add quantity number to legend
                    if ($number_of_forms > 1) {
                        $output_legend_content .= ' (' . lang(array( 'string'=>'{var:1} of {var:2}','vars'=>array($quantity_number,$number_of_forms) )) . ')';
                    }

                    // The answers of a piece given back are nobody's order any more.
                    if (pg_order_piece_is_back($order_units_back[(int) $order_item_id] ?? null, $quantity_number, $number_of_forms)) {
                        $output_legend_content .= ' ' . pg_pill(lang('Returned'), 'rose');
                    }
                    
                    $output_forms .=
                        pg_order_view_line_part($output_legend_content, '<table>' . pg_order_long_words_breakable(get_submitted_product_form_content_without_form_fields($order_item_id, $quantity_number, 'backend')) . '</table>' . pg_order_line_answers_button($id, $order_item_id, $quantity_number));
                }

                $output_forms .= pg_product_form_pieces_without_html($order_item['form_quantity_type'], $quantity, $number_of_forms);
            }

            // The forms of a bundle's products, after the line's own.
            foreach (pg_order_line_part_forms($order_forms, $order_item_id, true) as $part_form) {
                $output_forms .= pg_order_view_line_part(h($part_form['legend']), '<table>' . pg_order_long_words_breakable(get_submitted_product_form_content_without_form_fields($order_item_id, $part_form['piece'], 'backend', $part_form['part'])) . '</table>')
                    . pg_order_part_without_html($part_form);
            }
            
            // A line of an order with no address (a download, a
            // membership, a gift card): no shipped quantity.
            $unshipped_lines .= pg_order_view_line(array(
                'name_html' => $output_product_name . ($counter_waiting[(int) $order_item_id]['pills'] ?? ($no_address_notes[(int) $order_item_id] ?? '')),
                'image_html' => $output_image,
                'meta' => array_merge($output_line_meta, array(
                    pg_order_view_contents_fact($lines_read['components'][(int) $order_item_id] ?? array(), $quantity, $status != 'cancelled', $order_units[(int) $order_item_id]['refunded'] ?? 0),
                    ($status == 'cancelled') ? '' : pg_order_view_stock_taken_fact($order_item['stock_taken'], $quantity, $order_item['stock_tracked'], $order_item['stock_returned'], $order_units[(int) $order_item_id]['refunded'] ?? 0),
                    pg_order_view_line_places($id, $order_item_id),
                    pg_order_made_forms_line($id, $order_item_id, $user),
                    isset($access_waiting[(int) $order_item_id]) ? pg_order_view_line_meta_part(h(lang('Access')), h(lang('When the payment arrives'))) : '',
                    $output_recurring_payment_period,
                    $output_recurring_number_of_payments,
                    $output_recurring_start_date,
                    $output_custom_field_1,
                    $output_custom_field_2,
                    $output_custom_field_3,
                    $output_custom_field_4,
                )),
                'amount_html' => (int) $quantity . ' × ' . $order_amount($product_price),
                'total_html' => $order_amount($product_total),
                'parts_html' => $output_gift_cards . $output_forms . pg_counter_handover_button($counter_waiting[(int) $order_item_id] ?? null) . pg_counter_take_back_button($counter_handed[(int) $order_item_id] ?? null) . pg_event_ticket_move_button($order_item_id, $calendar_event_id, $status, $user, pg_order_proof_line_name($order_item)) . pg_event_ticket_fewer_button($order_item_id, $calendar_event_id, $quantity, $order_awaiting_payment, pg_order_proof_line_name($order_item)) . pg_order_proof_block($id, $order_item_id, pg_order_proof_line_name($order_item)),
            ));
        }
    }

    // A cancelled order goes back to complete with or without a shipping
    // address: built after both branches above, so an order of downloads,
    // gift cards or a counter sale without shipping gets the button too.
    // An order whose money went back in full is not restored: the button
    // says why instead (pg_order_restore_refused()).
    $order_restore_refused = ($status === 'cancelled') && pg_order_restore_refused($id);
    // The question names what the restore cannot give back.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_said.php');
    $output_restore_button = pg_order_view_restore_button($status, $order_restore_refused ? pg_order_restore_refused_text($id) : false,
        (($status === 'cancelled') && !$order_restore_refused) ? pg_order_restore_sentences($id, pg_order_restore_preview($id)) : array());

    // if multi currency is enabled, output miscellaneous fieldset with currency information
    if ((ECOMMERCE_MULTICURRENCY === true) || ($charged_code !== '')) {
        $currency_name_and_code = '';
        
        // if there is a currency code, then output it
        if ($currency_code != '') {
            $currency_name_and_code = pg_currency_name_and_code(get_currency_name_from_code($currency_code), $currency_code);
        }
        $output_currency_code_row = pg_order_view_kv(lang('Currency'), h($currency_name_and_code));
    } else {
        $output_currency_code_row = '';
    }
    $output_applied_gift_cards = '';

    // if there is a gift card discount and there is at least one applied gift card, then prepare to output applied gift cards
    // this double check is not redundant, because there can be a situation where there is a discount with no gift cards if there was an error when the gift card transaction was submitted
    if (($gift_card_discount > 0)  && (count($applied_gift_cards) > 0)) {
        $output_applied_gift_card_rows = '';
        // A customer's store credit is told apart from the gift cards.
        $store_credit_ids = pg_credit_applied_ids($id);

        // loop through applied gift cards in order to prepare to output them
        foreach ($applied_gift_cards as $applied_gift_card) {
            if ($applied_gift_card['givex'] == 0) {
                $output_gift_card_code = '<a href="edit_gift_card.php?id=' . $applied_gift_card['gift_card_id'] . '">' . output_gift_card_code($applied_gift_card['code']) . '</a>';
            } else {
                $output_gift_card_code = h($applied_gift_card['code']);
            }

            $output_applied_gift_card_rows .=
                '<div class="d-flex justify-content-between gap-3">
                    <span class="translateable fg-secondary">' . (isset($store_credit_ids[(int) $applied_gift_card['id']]) ? lang('Store credit') : lang('Code')) . '</span>
                    <span class="text-end text-break">' . $output_gift_card_code . '</span>
                </div>
                <div class="d-flex justify-content-between gap-3">
                    <span class="translateable fg-secondary">' . lang('Amount') . '</span>
                    <span class="text-end text-break">' . $order_amount($applied_gift_card['amount'] / 100) . '</span>
                </div>';

            // Only a Givex redemption writes an authorization number; the
            // shop's own cards have none.
            if ($applied_gift_card['givex'] != 0) {
                $output_applied_gift_card_rows .=
                    '<div class="d-flex justify-content-between gap-3">
                        <span class="translateable fg-secondary">' . lang('Givex Auth') . ' #</span>
                        <span class="text-end text-break">' . h($applied_gift_card['authorization_number']) . '</span>
                    </div>';
            }

            $output_applied_gift_card_rows .=
                '<div class="d-flex justify-content-between gap-3">
                    <span class="translateable fg-secondary">' . lang('Remaining Balance') . '</span>
                    <span class="text-end text-break">' . pg_format_money(pg_base_move_past_card_base($applied_gift_card['new_balance'], $order_placed_at, pg_base_move_past()) / 100, BASE_CURRENCY_SYMBOL) . '</span>
                </div>';
        }
        
        $output_applied_gift_cards =
            '<div class="card pg-card mt-5">
                    <h2 class="card-header bg-reset border-0 pg-title-section">
                        ' . h(pg_credit_applied_heading(pg_credit_applied_cards($id))) . '
                    </h2>
                    <div class="card-body">
                        ' . $output_applied_gift_card_rows . '
                    </div>
                </div>';
    }


	// The payment provider's panel is a row of the toolbar's three-dots menu;
	// the refund stays on the bar.
	$output_gateway_menu_item = '';
	$output_refund_button = '';
    // The provider's own panel, at this order's payment when that provider is
    // known to have taken it, in a tab of its own.
    $gateway_panel = pg_payment_provider_panel($head_order);
    if ($gateway_panel !== null) {
        $output_gateway_menu_item = '<a class="menu-item pg-link-body-emphasis" href="' . h($gateway_panel['url']) . '" target="_blank" rel="noopener noreferrer" title="' . h($gateway_panel['label']) . '"><i class="bi bi-box-arrow-up-right me-3" aria-hidden="true"></i>' . h(lang(array('string' => '{var:1} panel', 'vars' => $gateway_panel['label']))) . '</a>';
    }

    // The refund goes through the driver that took the order's payment
    // (pg_payment_provider_refund_offer()), only when the payment completed
    // and the order is not cancelled and still has money on it. Without that
    // provider's keys the window says where the money is given back. The cancel button is
    // NOT built here - it stays gateway-independent (see $output_cancel_button
    // below) so bank-transfer / cash-on-delivery orders can be cancelled.
    $refund_offer = pg_payment_provider_refund_offer($head_order);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $exchanged_away_cents = pg_order_exchanged_away($head_order);
    $refund_open = pg_order_refund_open(array('id' => (int) $id) + $head_order);
    $refund_remaining_cents = $refund_open['left'];
    // All of the money went back from the ERP card: the window only says so.
    $refund_all_back = ($refund_remaining_cents <= 0) && ($refund_open['paid_back'] > 0);
    $refund_offered = ($refund_offer['service'] !== '')
        && $transaction_id
        && ($status != 'cancelled')
        && ($status != 'incomplete')
        && (($refund_remaining_cents > 0) || $refund_all_back);

    // A refund attempt without a clear answer holds back every other one, so
    // the note about it stands in the button's place.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempt_panel.php');
    $output_refund_attempt = pg_refund_attempt_panel($head_order, $user, get_token_field(), (string) ($_GET['send_to'] ?? ''));
    $refund_attempt_waits = (pg_refund_attempt_open((int) $id) !== null);
    $refund_offered = $refund_offered && !$refund_attempt_waits;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_unanswered_panel.php');
    $output_payment_unanswered = pg_payment_unanswered_panel($head_order, get_token_field(), (string) ($_GET['send_to'] ?? ''));

    // A counter sale no payment service took money for: given from the till by
    // hand, chosen by lines, and recorded.
    $refund_till = (!$refund_offered && !$refund_attempt_waits) ? pg_order_refund_till_offer($head_order, $user) : null;

    if ($refund_till !== null) {
        $refund_offered = true;
        $refund_remaining_cents = $refund_till['remaining'];
    }

    if ($refund_offered) {
        $output_refund_button = '<button type="button" class="btn btn-sm btn-text theme-secondary" data-bs-toggle="dialog" data-bs-target="#payment-refund-modal"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>' . lang('Refund') . '</button>';
    }

    // With the ERP on, a card refund is chosen by line and quantity instead of
    // typed as an amount: the amount is then the same figure the return
    // invoice will carry (includes/erp/order_refund.php).
    $erp_refund = null;
    $erp_refund_invoice = null;
    if (defined('ERP_ENABLED') && ERP_ENABLED && (((int) $user['role'] < 3) || !empty($user['manage_erp'])) && waf_table_has_column('orders', 'erp_invoice_id')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
        $erp_refund = erp_order_refund_lines($id);
        $erp_refund_order = db_item("SELECT erp_invoice_id FROM orders WHERE id = '" . $id . "' LIMIT 1");
        $erp_refund_invoice = (is_array($erp_refund_order) && ((int) $erp_refund_order['erp_invoice_id'] > 0))
            ? db_item("SELECT id, full_number, status FROM erp_invoices WHERE id = '" . (int) $erp_refund_order['erp_invoice_id'] . "' AND status <> 'cancelled' LIMIT 1")
            : null;
    }

    // The same invoice for a person who issues none: both windows then say who
    // takes it back.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_invoice_kept.php');
    $invoice_kept = pg_order_invoice_kept((int) $id, $user);

    // Build the refund modal (separate form, placed outside the main form).
    // The CANCEL modal is built further down and is gateway-independent.
    $output_payment_refund_modal = '';
    if ($refund_offered && ($refund_till === null) && $refund_all_back) {
        $output_payment_refund_modal = pg_order_refund_paid_back_dialog($head_order, $refund_open);
    } elseif ($refund_offered && ($refund_till === null) && ($refund_offer['driver'] === '')) {
        $output_payment_refund_modal = pg_payment_provider_elsewhere_dialog($head_order, ((int) $user['role'] <= 2)
            ? pg_payment_gateway_connections_url(pg_payment_provider_page(pg_payment_provider_known($head_order))) : '');
    } elseif ($refund_offered) {
        $refund_service = $refund_offer['service'];
        // A text box: a number box drops the comma of "5,00" in a browser of
        // another language and gives 500 back.
        $refund_remaining_value = pg_money_box($refund_remaining_cents, pg_order_amount_currency($head_order, BASE_CURRENCY_CODE));
        $refund_remaining_formatted = $order_amount($refund_remaining_cents / 100);
        $refund_refunded_formatted = $order_amount($refunded_amount_cents / 100);

        // A refused refund comes back with what was typed: always the e-mail's
        // switch and sentence, the amount or the quantities only when they, or
        // the sentence, are what was refused. The dialog opens again then.
        $refund_refused = $liveform->check_form_errors()
            && ($liveform->get_field_value('submit_payment_refund') === 'refund')
            && ((int) $liveform->get_field_value('id') === (int) $id);
        $refund_reopen = $refund_refused
            && ($liveform->check_field_error('refund_message') || $liveform->check_field_error('refund_amount') || $liveform->check_field_error('refund_qty'));
        $refund_typed_quantities = array();

        if ($refund_reopen) {
            if ((string) $liveform->get_field_value('refund_amount') !== '') {
                $refund_remaining_value = h((string) $liveform->get_field_value('refund_amount'));
            }

            foreach ((array) $liveform->get_field_value('refund_qty') as $refund_line_id => $refund_line_quantity) {
                if (is_scalar($refund_line_quantity) && ((int) $refund_line_quantity > 0)) {
                    $refund_typed_quantities[(int) $refund_line_id] = (int) $refund_line_quantity;
                }
            }
        }

        $refund_typed_message = $refund_refused ? $liveform->get_field_value('refund_message') : '';
        $refund_mail_to = pg_order_mail_address((int) $id);
        $refund_cards_text = pg_order_refund_cards_text($head_order);
        $output_refund_mail_fields = pg_order_refund_mail_fields(
            $refund_mail_to,
            pg_order_refund_mail_refusal($head_order, $refund_mail_to),
            !$refund_refused || ((string) $liveform->get_field_value('refund_tell_buyer') === '1'),
            is_scalar($refund_typed_message) ? (string) $refund_typed_message : '',
            $liveform->check_field_error('refund_message'),
            ($refund_cards_text !== '') || ($refund_open['paid_back'] > 0)
        );

        // The booking whose deposit is refunded: only the whole amount cancels
        // the order, and the booking with it.
        $output_refund_booking = pg_booking_deposit_cancel_html(pg_booking_deposit_cancel_offer($id, $user, time()), 'payment_refund', time(),
            (($refund_cards_text !== '') || ($refund_open['paid_back'] > 0)) ? lang('Only when the refund cancels the order.') : lang('Only when the whole amount goes back, which cancels the order.'),
            !$refund_refused || ((string) $liveform->get_field_value('cancel_booking') === '1'));

        // What the modal asks for: an amount, or - with the ERP - the lines
        // and quantities that came back, the amount worked out from them.
        // With the ERP off the lines stand over the amount, for who wants them.
        $output_payment_refund_body = '
                                    <label class="form-label fw-semibold" for="payment_refund_amount">' . lang('Refund Amount') . ' (' . lang('max') . ': ' . $refund_remaining_formatted . ')</label>
                                    <label class="form-control form-adorn">
                                        <span class="form-adorn-text" aria-hidden="true">' . (($order_money['symbol'] !== '') ? $order_money['symbol'] : h($charged_code)) . '</span>
                                        <input type="text" inputmode="decimal" autocomplete="off" class="form-ghost' . ($liveform->check_field_error('refund_amount') ? ' is-invalid' : '') . '" id="payment_refund_amount" name="refund_amount" value="' . $refund_remaining_value . '" required>
                                    </label>
                                    <p class="form-text fg-secondary mt-3">' . (($refund_till !== null) ? h(lang('This order was paid at the counter. Give the money back there, from the till or on the card terminal, then record it here.') . ' ' . lang('This only records that you processed the refund; it does not move any money.')) : lang(array('string' => 'This will refund the specified amount via {var:1}.', 'vars' => h($refund_service)))) . '</p>';

        $erp_refund_dialog = '';
        $refund_free_source = null;
        if (!pg_order_refund_erp_on()) {
            $refund_free_source = ($refund_till !== null) ? $refund_till['source'] : pg_order_refund_source($id, $user);

            if ($refund_till !== null) {
                $output_payment_refund_body .= '<input type="hidden" name="refund_till" value="1"><input type="hidden" name="given_was" value="' . h(pg_order_refund_till_given($refund_till['source'])) . '" autocomplete="off">';
            }

            if (!is_array($refund_free_source) || !array_filter($refund_free_source['lines'], 'pg_order_refund_line_open')) {
                $refund_free_source = null;
            }
        } elseif ($refund_till !== null) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
            $erp_refund_dialog = erp_order_refund_dialog($refund_till['source'], $id, $refunded_amount_cents, $refund_remaining_cents, $charged_code, true)
                . '<input type="hidden" name="refund_till" value="1"><input type="hidden" name="given_was" value="' . h(pg_order_refund_till_given($refund_till['source'])) . '" autocomplete="off">'
                . (($refund_till['remaining'] > 0) ? '<p class="small fg-secondary mt-3 mb-0">' . h(lang('This order was paid at the counter. Give the money back there, from the till or on the card terminal, then record it here.') . ' ' . lang('This only records that you processed the refund; it does not move any money.')) . '</p>' : '');

            // Nothing was collected, so no money goes back to write about.
            if ($refund_till['remaining'] <= 0) {
                $output_refund_mail_fields = '';
            }
        } elseif (is_array($erp_refund)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
            $erp_refund_dialog = erp_order_refund_dialog($erp_refund, $id, $refunded_amount_cents, $refund_remaining_cents, $charged_code, false, pg_return_erp_hand_off($user));
        }

        // An amount names no line, so what the lines gave stays; what was
        // spent from a gift card stays spent whichever amount goes back.
        $refund_stays_text = ($erp_refund_dialog === '') ? pg_order_refund_amount_text($id) : '';
        $output_refund_sum_texts = (($erp_refund_dialog === '') && ($refund_cards_text !== '')) ? '<p class="small fg-emphasis-warning mt-3 mb-0">' . h($refund_cards_text) . '</p>' : '';
        $output_refund_sum_texts .= ($refund_stays_text !== '') ? '<p class="small fg-secondary mt-3 mb-0">' . h($refund_stays_text) . '</p>' : '';
        $output_refund_sum_texts .= ($erp_refund_dialog === '') ? pg_order_invoice_kept_refund_html($invoice_kept) : '';
        foreach (($erp_refund_dialog === '') ? pg_order_refund_cards_spent_texts($id) : array() as $refund_card_spent) {
            $output_refund_sum_texts .= '<p class="small fg-emphasis-warning mt-3 mb-0">' . h(lang($refund_card_spent)) . '</p>';
        }
        if ($erp_refund_dialog !== '') {
            $output_payment_refund_body = $erp_refund_dialog;
        } elseif ($refund_free_source !== null) {
            // What was typed stays over the lines' figure only where the
            // amount was not what was refused.
            $output_payment_refund_body = pg_order_refund_lines_body($head_order, $refund_free_source, $output_payment_refund_body,
                pg_money_box($refund_remaining_cents, pg_order_amount_currency($head_order, BASE_CURRENCY_CODE)), $output_refund_sum_texts, $refund_till !== null,
                ($refund_reopen && $refund_typed_quantities && !$liveform->check_field_error('refund_amount')) ? (string) $liveform->get_field_value('refund_amount') : '');
        } else {
            $output_payment_refund_body .= $output_refund_sum_texts;
        }

        $output_payment_refund_modal =
            '<dialog class="dialog" id="payment-refund-modal" aria-labelledby="payment-refund-modal-label" data-pg-question>
                    <form class="d-contents" method="post">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . h($id) . '">
                        <input type="hidden" name="send_to" value="' . h($_GET['send_to'] ?? '') . '">
                        <input type="hidden" name="refunded_was" value="' . (int) $refunded_amount_cents . '" autocomplete="off">
                            <div class="dialog-header">
                                <h5 class="dialog-title" id="payment-refund-modal-label">' . (($refund_till !== null) ? lang('Payment Refund') : lang(array('string' => 'Refund via {var:1}', 'vars' => h($refund_service)))) . '</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . lang('Close') . '"></button>
                            </div>
                            <div class="dialog-body">
                                ' . ($refunded_amount_cents > 0 ?
                                    '<p class="fg-secondary small">' . lang('Total Refunded') . ': ' . $refund_refunded_formatted . '</p>'
                                : '') . (($refund_open['paid_back'] > 0) ? '<p class="fg-secondary small">' . h(pg_order_refund_paid_back_text($head_order, $refund_open, false)) . '</p>' : '') . (($refund_reopen && $liveform->check_field_error('refund_qty'))
                                    ? '<div class="alert theme-danger small py-3" role="alert">' . implode(' ', $liveform->get_errors()) . '</div>'
                                : '') . $output_payment_refund_body . '
                                ' . $output_refund_booking . '
                                ' . $output_refund_mail_fields . '
                            </div>
                            <div class="dialog-footer">
                                <p class="small fg-secondary me-auto mb-0" id="payment-refund-status" role="status" aria-live="polite"></p>
                                <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . lang('Close') . '</button>
                                <button type="submit" name="submit_payment_refund" value="refund" class="pg-button pg-button-fill">' . (($refund_till !== null) ? lang('Record the refund') : lang('Confirm Refund')) . '</button>
                            </div>
                    </form>
            </dialog>
            <script>
            (function () {
                // The refund is sent once: the first submit goes, any later one
                // is cancelled until the page leaves, however long the payment
                // service takes (the window guard only covers 3 seconds). The
                // button is never disabled, so submit_payment_refund travels.
                // Listening on window lets a handler that cancels a submit (a
                // check that failed) keep the dialog usable.
                var payment_refund_sent = false;
                var dialog = document.getElementById("payment-refund-modal");
                var form = dialog ? dialog.querySelector("form") : null;
                var status = document.getElementById("payment-refund-status");
                if (!form) { return; }
                window.addEventListener("submit", function (event) {
                    if (event.target !== form) { return; }
                    if (payment_refund_sent) { event.preventDefault(); return; }
                    if (event.defaultPrevented) { return; }
                    payment_refund_sent = true;
                    dialog.setAttribute("aria-busy", "true");
                    if (status) { status.textContent = "' . escape_javascript(($refund_till !== null) ? lang('Recording the refund. Wait for the answer before leaving this page.') : lang('Sending the refund. Wait for the answer before leaving this page.')) . '"; }
                });
                window.addEventListener("pageshow", function (event) {
                    if (!event.persisted) { return; }
                    payment_refund_sent = false;
                    dialog.removeAttribute("aria-busy");
                    if (status) { status.textContent = ""; }
                });
                ' . ($refund_reopen ? '
                // Refused for what was typed in it: open again, as it was sent.
                document.addEventListener("DOMContentLoaded", function () {
                    var quantities = ' . json_encode((object) $refund_typed_quantities) . ';
                    Object.keys(quantities).forEach(function (id) {
                        var box = form.querySelector("[data-refund-line=\"" + id + "\"]");
                        if (!box) { return; }
                        box.value = quantities[id];
                        box.dispatchEvent(new Event("input", { bubbles: true }));
                    });
                    window.pgUI.ready(function () {
                        window.pgUI.on(dialog, "dialog", "shown", function () {
                            var wrong = form.querySelector(".is-invalid");
                            if (wrong) { wrong.focus(); }
                        }, { once: true });
                        window.pgUI.show("dialog", dialog);
                    });
                });' : '') . '
            })();
            </script>';
    }

    // ── Order cancellation (gateway-independent) ────────────────────────
    // Deliberately NOT gated on ECOMMERCE_PAYMENT_GATEWAY or $transaction_id:
    // an operator has to be able to cancel a bank-transfer, cash-on-delivery
    // or zero-total order too. When the order WAS paid through iyzico we pass
    // attempt_refund=true on submit so the payment is voided as well; the
    // modal copy below tells the operator which of the two will happen.
    $output_cancel_button = '';
    $output_cancel_modal  = '';

    // A refund or a cancel refused because part of its money pays another
    // invoice is asked about once more.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
    $output_refund_question = pg_refund_elsewhere_markup(pg_refund_elsewhere_take('view_order.php', $id), get_token_field());

    // Bank transfer that has not arrived yet, or a PayPal payment still
    // pending (on an order put on the account the button is the quiet one, as
    // nothing waits for it): the operator records the money when they see it on the
    // statement or PayPal completes it. The button carries its own form,
    // because the button bar sits outside the order form and a nested form
    // would not post.
    $output_mark_paid_button = '';
    if ($order_awaiting_payment && ($order_shared_invoice === '')) {
        $output_mark_paid_button =
            '<form method="post" class="d-inline">
                ' . get_token_field() . '
                <input type="hidden" name="payment_total" value="' . (int) $head_order['total'] . '" autocomplete="off">
                <input type="hidden" name="id" value="' . h($id) . '">
                <input type="hidden" name="send_to" value="' . h($_GET['send_to'] ?? '') . '">
                <input type="hidden" name="payment_part" value="' . h(pg_order_record_payment_plan($head_order)) . '" autocomplete="off">
                <button type="submit" name="submit_mark_paid" value="paid" class="pg-button ' . (($order_on_account && !pg_order_gift_card_short_waits($head_order)) ? 'pg-button-quiet' : 'pg-button-fill') . '" data-confirm-content="' . h(pg_order_payment_question($head_order)) . h(pg_order_paid_mail_line($head_order)) . '"><i class="bi bi-cash-coin"></i>' . lang('Payment Received') . '</button>
            </form>';
    }

    // Payment Received pressed by mistake, or a transfer that went back: the
    // paid mark is taken back from the three-dots menu.
    $output_undo_paid_menu_item = '';
    if (($order_paid_at > 0) && (pg_order_payment_undo_refusal($head_order, pg_order_has_return($id)) === '')) {
        $undo_paid_invoice = (defined('ERP_ENABLED') && ERP_ENABLED && ((int) ($head_order['erp_invoice_id'] ?? 0) > 0))
            ? (string) db_value("SELECT full_number FROM erp_invoices WHERE id = '" . (int) $head_order['erp_invoice_id'] . "' AND status = 'paid'")
            : '';
        $undo_paid_days = pg_order_payment_undo_cancel_days($head_order, defined('ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS') ? ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS : 0, time());
        $output_undo_paid_menu_item =
            '<form method="post" class="d-contents disable_shortcut">
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . h($id) . '">
                <input type="hidden" name="send_to" value="' . h($_GET['send_to'] ?? '') . '">
                <button type="submit" name="submit_undo_paid" value="undo" class="menu-item pg-link-body-emphasis" data-confirm-content="' . h(pg_order_payment_undo_question($undo_paid_invoice, $undo_paid_days, pg_order_gift_cards_stay_text($head_order))) . '"><i class="bi bi-arrow-counterclockwise me-3" aria-hidden="true"></i>' . lang('Take Back Payment Received') . '</button>
            </form>';
    }

    // Gift cards that wait for the payment: the store may send them to a buyer
    // it trusts. Those of a paid order wait for this step alone.
    $output_send_cards_menu_item = '';
    if ($gift_cards_waiting) {
        $output_send_cards_menu_item =
            '<form method="post" class="d-contents disable_shortcut">
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . h($id) . '">
                <input type="hidden" name="send_to" value="' . h($_GET['send_to'] ?? '') . '">
                <button type="submit" name="submit_send_gift_cards" value="send" class="menu-item pg-link-body-emphasis" data-confirm-content="' . h(pg_order_gift_cards_send_question(pg_order_money($head_order, array_sum(array_column($gift_cards_waiting, 'amount'))), in_array(true, array_column($gift_cards_waiting, 'paid'), true))) . '"><i class="bi bi-gift me-3" aria-hidden="true"></i>' . lang('Send the Gift Cards Now') . '</button>
            </form>';
    }

    // ── Manual refund state ─────────────────────────────────────────────
    //
    // process_order_cancellation() writes refund_status = 'manual_required'
    // when the gateway could not void the payment, or would not have been
    // asked to. Until 2026.4.2 nothing could clear that: the refund itself
    // happens in the provider's dashboard, outside this software, so no code
    // path here ever learned it was done. The flag was therefore permanent,
    // and the dashboard card built on it would have shown the same orders
    // forever — a queue that never drains stops being read.
    //
    // The button below does not move money. It records the operator's
    // statement that they moved it, which is the only thing this side can
    // honestly know, and it leaves an activity log entry naming them.
    $output_refund_banner = '';
    $output_refund_modal  = '';

    // From the copy taken next to the main order query; see the note there.
    $refund_state = $order_refund_status;

    // Why Restore Order is disabled, where the refund is read: a disabled
    // button shows no tooltip.
    $restore_refused_note = $order_restore_refused
        ? '<div class="small">' . h(pg_order_restore_refused_text($id)) . '</div>'
        : '';

    // The money still to return is the payment money left and the gift card
    // part (pg_order_cancel_refund_owed()): an order cancelled before its
    // transfer or pending payment arrived owes only the gift card part. Each
    // part gets its own instruction: the provider sentence only when payment
    // money is left, the gift card one only when cards paid.
    // The amounts are in the store's base currency, the unit they were
    // charged in; orders.currency_code is only what the visitor was shown.
    $refund_amount_text   = $order_amount($refund_owed['total'] / 100);

    $refund_instructions = '';
    if ($refund_credit_owed['sent'] > 0) {
        $refund_instructions .= '<div class="small">' . lang(array('string' => '{var:1} of it was paid back already, as the ERP records. Store credit gives only the rest.', 'vars' => array($order_cents($refund_credit_owed['sent'])))) . '</div>';
    }
    if ($refund_credit_owed['payment'] > 0 || $refund_owed['total'] <= 0) {
        $refund_instructions .= '<div class="small">' . pg_order_refund_instruction(pg_order_refund_way(array('id' => (int) $id, 'payment_method' => $payment_method) + $head_order), pg_payment_provider_name($head_order)) . '</div>';
        $refund_taken_back = pg_order_refund_taken_back_text($payment_method);
        $refund_instructions .= ($refund_taken_back !== '') ? '<div class="small">' . h($refund_taken_back) . '</div>' : '';
    }
    // What the cards really gave, less what a return gave back of it: a card
    // that failed at checkout paid nothing and is owed nothing.
    if ($order_card_parts !== null) {
        foreach (pg_order_cancel_parts_lines($order_card_parts, $order_cents, false) as $refund_card_line) {
            $refund_instructions .= '<div class="small">' . lang($refund_card_line) . '</div>';
        }
    }

    if (in_array($refund_state, array('manual_required', 'failed', 'pending'), true)) {
        // A counter sale's deposit that pays another sale by now, or whose
        // receipt was cancelled.
        if (($refund_owed['total'] <= 0) && pg_order_cancel_nothing_left($head_order)) {
            $refund_instructions = '<div class="small">' . lang('Nothing is left to give back: the money pays another invoice, or its receipt was cancelled.') . '</div>';
        }

        // A customer's order may get what it owes as store credit instead
        // (pg_credit_refund_cancelled_order()), the site's bonus on top of
        // the payment part.
        $refund_credit_text = '';
        // The card is kept in the base currency at the order's own rate; an
        // order in another currency without a known rate is not offered it.
        $refund_credit_cents = pg_credit_refund_card_base((int) $refund_credit_owed['total'], (int) $refund_credit_owed['payment'], pg_credit_refund_bonus(), pg_order_card_rate_for((int) $id), pg_order_money_step((int) $id));
        if (($status == 'cancelled') && ($refund_credit_owed['total'] > 0) && ($refund_credit_cents !== null) && pg_credit_refund_possible($order_customer_id)) {
            $refund_credit_text = pg_order_log_money($refund_credit_cents);
        }

        $output_refund_banner =
            '<div class="alert theme-warning d-flex flex-wrap align-items-center gap-3 pg-print-none" role="alert">
                <i class="bi bi-cash-coin"></i>
                <div class="flex-grow-1">
                    <strong>' . lang('Refund Pending') . '</strong> · ' . $refund_amount_text . '
                    ' . $refund_instructions . '
                </div>
                <button type="button" class="btn btn-sm btn-solid theme-warning" data-bs-toggle="dialog" data-bs-target="#order-refund-modal">
                    <i class="bi bi-check2 me-1"></i>' . lang('Mark refund as processed') . '
                </button>
            </div>';

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_processed.php');
        $output_refund_modal = pg_order_refund_dialog_html('
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . h($id) . '">
                        <input type="hidden" name="send_to" value="' . h($_GET['send_to'] ?? '') . '">
                        <input type="hidden" name="refund_owed_was" value="' . (int) $refund_owed['total'] . '" autocomplete="off">',
            $refund_amount_text, $refund_credit_text, pg_credit_refund_cancel_mail_to((int) $id) !== '');

    } elseif ($refund_state === 'refunded') {

        // Shown too, so the order carries its own evidence rather than the
        // absence of a warning.
        $refund_done_when = ($order_refunded_at > 0)
            ? ' · ' . get_relative_time(array('timestamp' => $order_refunded_at))
            : '';

        $refund_done_card = pg_credit_refund_card_id($order_refund_reference);
        $refund_done_reference = ($refund_done_card > 0)
            ? ' · <a href="edit_gift_card.php?id=' . $refund_done_card . '">' . lang('Store credit') . ' #' . $refund_done_card . '</a>'
            : (($order_refund_reference !== '') ? ' · ' . h($order_refund_reference) : '');

        $output_refund_banner =
            '<div class="alert theme-success d-flex align-items-center gap-3 pg-print-none" role="alert">
                <i class="bi bi-check2-circle"></i>
                <div><strong>' . lang('Refunded') . '</strong>' . $refund_done_when . $refund_done_reference . $restore_refused_note . '</div>
            </div>';
    }

    // An order refunded in full some other way (a refund or returns before
    // the cancellation) has no refund banner to carry the note.
    // While nobody knows whether a refund went out, nothing asks for another.
    if (pg_refund_attempt_open((int) $id) !== null) {
        $output_refund_banner = '';
    }

    if (($restore_refused_note !== '') && ($output_refund_banner === '')) {
        $output_refund_banner =
            '<div class="alert theme-info d-flex align-items-center gap-3 pg-print-none" role="alert">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <div>' . $restore_refused_note . '</div>
            </div>';
    }

    // The return a cancelled exchange order was paid by is free again.
    if ($status === 'cancelled') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
        $output_refund_banner .= pg_order_freed_return_html($id);
    }

    if ($status != 'cancelled' && $status != 'incomplete') {

        // The decision process_order_cancellation() makes when this window
        // is confirmed (it forces the void, hence the auto refund on): the
        // same driver, the money left after earlier refunds, and whether a
        // bank transfer or pending payment arrived at all (paid_at). The
        // window speaks of a refund only when the cancellation flags one.
        $cancel_driver = pg_payment_cancel_driver($head_order);
        $cancel_payment_plan = pg_order_cancel_plan_kept(pg_order_cancel_payment_plan(pg_order_money_asked($head_order), $refunded_amount_cents, $payment_method, (string) $transaction_id, $cancel_driver, true, $order_paid_at, pg_order_card_uncharged($head_order), pg_order_cancel_received($head_order)), $exchanged_away_cents);
        $cancel_by_transfer = ($payment_method === 'Offline Payment');

        // As the cancelled order's screen will name the money: less what a
        // till paid back, and a counter sale's when its card asks for it.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_box.php');
        $cancel_counter_note = ($counter_payment === null) ? null : pg_order_view_counter_payment(array(
            'erp' => $counter_erp,
            'receipts' => $counter_receipts,
            'total' => $total_cents,
            'cancelled' => true,
            'paid_now' => ((int) $order_paid_at > 0),
        ) + pg_order_view_counter_back($order_refund_status, $refunded_amount_cents, $refund_credit_owed, $order_cents))['note'];
        $cancel_payment_plan = pg_order_cancel_box_payment($cancel_payment_plan, $refund_credit_owed, $cancel_counter_note !== null);

        // What the cancel does to this order, a line only where it applies
        // (pg_order_cancel_effects()), read from the rows
        // process_order_cancellation() changes.
        $cancel_order_id = $id;
        $cancel_mails = pg_order_cancellation_mail_on()
            && pg_order_cancellation_mails_customer(array('type' => $order_type))
            && (pg_order_mail_address((int) $id) !== '');
        $cancel_yesterday = date('Y-m-d', strtotime('-1 day'));
        $cancel_commissions = (pg_schema_has('commissions', 'status_before_cancel')
                ? (int) db_value("SELECT COUNT(*) FROM commissions WHERE (order_id = '" . $cancel_order_id . "') AND (status IN ('pending', 'payable'))")
                : 0)
            + (pg_schema_has('recurring_commission_profiles', 'disabled_by_cancel')
                ? (int) db_value("SELECT COUNT(*) FROM recurring_commission_profiles WHERE (order_id = '" . $cancel_order_id . "') AND (enabled = 1)")
                : 0);
        $cancel_event_places = (function_exists('pg_event_tickets_on') && pg_event_tickets_on() && defined('CALENDARS') && CALENDARS)
            ? (int) db_value("SELECT COUNT(*) FROM order_items
                INNER JOIN calendar_events ON calendar_events.id = order_items.calendar_event_id
                WHERE (order_items.order_id = '" . $cancel_order_id . "') AND (order_items.quantity > 0)
                    AND (calendar_events.reservations = 1) AND (calendar_events.limit_reservations = 1)" . pg_order_item_active_sql())
            : 0;
        // The stock switches: the units that have not left, on, as a cancel
        // with no box does; the sent ones, off.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_stock.php');
        $cancel_stock_offer = pg_order_cancel_stock_offer($cancel_order_id);
        $cancel_stock_switches = pg_order_cancel_stock_switches($cancel_stock_offer, $order_is_local);

        // The cancelled order's "Mark refund as processed" gives what is owed
        // as store credit, on the same terms as there. Of an order whose
        // payment is voided that is what the cards paid.
        $cancel_credit_offer = '';
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_settled.php');
        $cancel_credit_owed = pg_order_cancel_credit_owed($cancel_payment_plan, $refund_credit_owed);
        if (($order_card_parts !== null) && ($cancel_credit_owed['total'] > 0)
            && (pg_credit_refund_card_base($cancel_credit_owed['total'], $cancel_credit_owed['payment'], pg_credit_refund_bonus(), pg_order_card_rate_for((int) $id), pg_order_money_step((int) $id)) !== null)
            && pg_credit_refund_possible($order_customer_id)) {
            $cancel_credit_offer = $order_cents($cancel_credit_owed['total']);
        }

        // The bought labels whose parcels are still here: the cancel leaves
        // them, so the box names each and leads to its address's labels.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
        $cancel_labels = array();
        foreach (pg_order_parcels_left($cancel_order_id)['label'] as $cancel_label) {
            $cancel_labels[] = array('text' => (string) $cancel_label['number'], 'href' => '#shipment-labels-' . (int) $cancel_label['ship_to_id']);
        }

        // The invoice is the ERP's, and cancelling the order leaves it alone:
        // an official document is taken back with a return, not deleted. The
        // operator is told here, before, and the card offers the steps after.
        $cancel_effects = pg_order_cancel_effects(array(
            'payment' => $cancel_payment_plan,
            'transfer' => $cancel_by_transfer,
            'counter' => (pg_order_refund_way(array('id' => (int) $id, 'payment_method' => $payment_method) + $head_order) === ''),
            'driver_label' => h(pg_payment_driver_label($cancel_driver)),
            'refunded_text' => $order_amount($cancel_payment_plan['refunded'] / 100),
            'remaining_text' => $order_amount($cancel_payment_plan['remaining'] / 100),
            'card_lines' => ($order_card_parts === null) ? array() : pg_order_cancel_parts_lines($order_card_parts, $order_cents, true),
            'credit_offer' => $cancel_credit_offer,
            'labels' => $cancel_labels,
            'pickup' => pg_order_cancel_pickup_line($cancel_order_id, $cancel_stock_offer['here'] > 0),
            'mails' => $cancel_mails,
            'gift_cards_spent' => array_map(function ($spent) {
                return array('vars' => array_map('h', $spent['vars'])) + $spent;
            }, pg_order_refund_cards_spent_texts($cancel_order_id)),
            'gift_cards' => (int) db_value("SELECT COUNT(*) FROM gift_cards WHERE (order_id = '" . $cancel_order_id . "') AND ((expiration_date = '0000-00-00') OR (expiration_date > '" . $cancel_yesterday . "'))"),
            'commissions' => $cancel_commissions,
            'event_places' => $cancel_event_places,
            'event_covers' => ($cancel_event_places > 0) ? pg_order_event_places_cover_preview($cancel_order_id) : array(),
            'invoice' => (is_array($erp_refund_invoice) && ((string) $erp_refund_invoice['status'] !== 'draft')) ? h((string) $erp_refund_invoice['full_number']) : '',
            'invoice_shared' => is_array($erp_refund_invoice) && (erp_order_shared_invoice($id) !== null),
        ));
        $cancel_effects = pg_order_invoice_kept_cancel_effects($cancel_effects, $invoice_kept);

        $cancel_effects = pg_payment_provider_cancel_effects($cancel_effects, $cancel_payment_plan, h(pg_payment_provider_name($head_order)),
            $order_amount($cancel_payment_plan['refunded'] / 100), $order_amount($cancel_payment_plan['remaining'] / 100));

        // The folders and the membership days its lines sold, by the plans the
        // cancel follows.
        $cancel_rights = pg_order_cancel_folder_effects(
            pg_order_folder_access_back(pg_order_folder_access_lines($cancel_order_id), pg_order_rights_user_id($head_order), $cancel_order_id),
            function ($folder) {
                return h((string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . (int) $folder . "'"));
            },
            function ($date) {
                return h(prepare_form_data_for_output($date, 'date'));
            },
            date('Y-m-d'));
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');
        $cancel_membership = pg_order_membership_back($cancel_order_id);
        $cancel_rights[] = pg_order_membership_cancel_effect(
            $cancel_membership['action'],
            ($cancel_membership['action'] === 'update') ? h(prepare_form_data_for_output($cancel_membership['end'], 'date')) : '',
            ($cancel_membership['action'] === 'update') ? h(prepare_form_data_for_output($cancel_membership['expiration_date'], 'date')) : '');

        foreach ($cancel_rights as $cancel_right) {
            $cancel_effects = pg_order_membership_cancel_effects_with($cancel_effects, $cancel_right);
        }

        $cancel_payment_note = '';
        foreach ($cancel_effects as $cancel_effect) {
            $cancel_effect_links = '';
            foreach ($cancel_effect['links'] ?? array() as $cancel_effect_link) {
                $cancel_effect_links .= ' <a class="text-break" href="' . h($cancel_effect_link['href']) . '" onclick="bootstrap.Dialog.getInstance(this.closest(\'dialog\')).hide()">' . h($cancel_effect_link['text']) . '</a>';
            }
            $cancel_payment_note .= '<li class="pg-cancel-effect' . (($cancel_effect['tone'] === 'secondary') ? '' : ' fg-emphasis-' . $cancel_effect['tone']) . '"><i class="bi ' . h($cancel_effect['icon']) . '" aria-hidden="true"></i><span>' . lang($cancel_effect['text']) . $cancel_effect_links . '</span></li>';
        }
        $cancel_payment_note = ($cancel_payment_note !== '')
            ? '<p class="fw-semibold mb-2">' . h(lang('Cancelling this order:')) . '</p><ul class="pg-cancel-effects">' . $cancel_payment_note . '</ul>'
            : '';

        // Each switch row as the look's form drawer draws one (title, its
        // line, the switch at the end); the hidden field tells the handler
        // the box asked, so an unchecked switch is read as off.
        $output_cancel_stock = '';
        foreach ($cancel_stock_switches as $cancel_stock_switch) {
            $output_cancel_stock .=
                '<input type="hidden" name="' . $cancel_stock_switch['name'] . '_shown" value="1">
                <div class="pg-card-inner mt-3"><div class="pg-card-inner-row">
                    <span class="pg-icon-tile pg-tone-teal" aria-hidden="true"><i class="bi ' . ($cancel_stock_switch['on'] ? 'bi-box-seam' : 'bi-truck') . '"></i></span>
                    <div class="flex-grow-1 min-w-0">
                        <label class="pg-list-row-title d-block" for="' . $cancel_stock_switch['name'] . '">' . h(lang($cancel_stock_switch['label'])) . '</label>
                        <div class="pg-text-meta" id="' . $cancel_stock_switch['name'] . '_line">' . h(implode(' ', array_map('lang', $cancel_stock_switch['lines']))) . '</div>
                    </div>
                    <input type="checkbox" class="pg-switch" id="' . $cancel_stock_switch['name'] . '" name="' . $cancel_stock_switch['name'] . '" value="1" aria-describedby="' . $cancel_stock_switch['name'] . '_line"' . ($cancel_stock_switch['on'] ? ' checked' : '') . '>
                </div></div>';
        }

        // The switch for the subscriptions this order started, drawn only
        // while one runs; on, as a cancel with no window does.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');
        $cancel_subscriptions_switch = pg_order_subscriptions_switch(pg_order_subscriptions_running($cancel_order_id), function ($timestamp) {
            return prepare_form_data_for_output(date('Y-m-d', $timestamp), 'date');
        });
        $output_cancel_subscriptions = '';
        if ($cancel_subscriptions_switch !== null) {
            $cancel_subscriptions_lines = '';
            foreach ($cancel_subscriptions_switch['lines'] as $cancel_subscriptions_line) {
                $cancel_subscriptions_lines .= '<div class="text-break">' . h(lang($cancel_subscriptions_line)) . '</div>';
            }
            $output_cancel_subscriptions =
                '<input type="hidden" name="cancel_subscriptions_shown" value="1">
                <div class="pg-card-inner mt-3"><div class="pg-card-inner-row">
                    <span class="pg-icon-tile pg-tone-violet" aria-hidden="true"><i class="bi bi-arrow-repeat"></i></span>
                    <div class="flex-grow-1 min-w-0">
                        <label class="pg-list-row-title d-block" for="cancel_subscriptions">' . h(lang($cancel_subscriptions_switch['title'])) . '</label>
                        <div class="pg-text-meta" id="cancel_subscriptions_line">' . $cancel_subscriptions_lines . h(lang($cancel_subscriptions_switch['off'])) . '</div>
                    </div>
                    <input type="checkbox" class="pg-switch" id="cancel_subscriptions" name="cancel_subscriptions" value="1" aria-describedby="cancel_subscriptions_line" checked>
                </div></div>';
        }

        // The booking whose deposit the order holds, and the switch that
        // cancels it with the order.
        $output_cancel_booking = pg_booking_deposit_cancel_html(pg_booking_deposit_cancel_offer($cancel_order_id, $user, time()), 'order_cancel', time());

        $output_cancel_button =
            '<button type="button" class="btn btn-sm btn-outline theme-warning" data-bs-toggle="dialog" data-bs-target="#order-cancel-modal"><i class="bi bi-x-circle me-1"></i>' . lang('Cancel Order') . '</button>';

        // A marketplace's buyer has no order page here and gets no e-mail.
        $cancel_reason_read = pg_order_cancellation_mails_customer(array('type' => $order_type));

        $output_cancel_modal =
            '<dialog class="dialog" id="order-cancel-modal" aria-labelledby="order-cancel-modal-label" data-pg-question>
                    <form class="d-contents" method="post">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . h($id) . '">
                        <input type="hidden" name="send_to" value="' . h($_GET['send_to'] ?? '') . '">
                            <div class="dialog-header">
                                <h5 class="dialog-title" id="order-cancel-modal-label">' . lang('Confirm Cancellation') . '</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . lang('Close') . '"></button>
                            </div>
                            <div class="dialog-body">
                                <p>' . lang('Are you sure you want to cancel this order?') . '</p>
                                ' . $cancel_payment_note . '
                                ' . $output_cancel_stock . '
                                ' . $output_cancel_subscriptions . '
                                ' . $output_cancel_booking . '
                                <label class="form-label fw-semibold mt-3" for="cancellation_reason">' . lang('Cancellation reason') . ' <span class="fg-secondary fw-normal">(' . lang('optional') . ')</span></label>
                                <textarea class="form-control" id="cancellation_reason" name="cancellation_reason" rows="2" maxlength="500"' . ($cancel_reason_read ? ' aria-describedby="cancellation_reason_help"' : '') . '></textarea>
                                ' . ($cancel_reason_read ? '<div class="form-text" id="cancellation_reason_help">' . h(lang('The customer can read it, on their order page and in the cancellation e-mail.')) . '</div>' : '') . '
                            </div>
                            <div class="dialog-footer">
                                <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . lang('Close') . '</button>
                                <button type="submit" name="submit_cancel_order" value="cancel" class="pg-button pg-button-danger">' . lang('Cancel Order') . '</button>
                            </div>
                    </form>
            </dialog>
            <script>
                // A statement of withdrawal leads here to cancel its order.
                window.addEventListener("load", function () {
                    if (location.hash === "#order-cancel-modal") {
                        pgUI.dialog.show(document.getElementById("order-cancel-modal"));
                    }
                });
            </script>';
    }


    // Build Parasut action buttons if API integration is enabled and credentials are set.
    // Paraşüt's buttons are rows of the toolbar's three-dots menu: menu rows
    // carry no colour, so the badges tell the document's state.
    $output_parasut_menu_items   = array();
    $output_parasut_forms        = '';
    $output_parasut_status_rows  = '';
    if (parasut_order_buttons_on()) {
        $parasut_order_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $id;

        // Determine shippable vs non-shippable line composition.
        // Only products with inventory tracking can appear in a Paraşüt e-irsaliye.
        $shippable_count     = 0;
        $non_shippable_count = 0;
        $_oi_q = "SELECT COALESCE(products.inventory, 0) AS inv
                  FROM order_items
                  LEFT JOIN products ON order_items.product_id = products.id
                  WHERE order_items.order_id = ?";
        $_oi_r = db_q($_oi_q, array((string) $id));
        while ($_oi_r && ($_oi_row = mysqli_fetch_assoc($_oi_r))) {
            if (!empty($_oi_row['inv'])) { $shippable_count++; } else { $non_shippable_count++; }
        }
        $has_shippable = ($shippable_count > 0);
        $is_mixed      = ($shippable_count > 0 && $non_shippable_count > 0);

        // Only a finished sale gets the buttons (the ERP's billable statuses:
        // complete, exported); the writers refuse any other status as well.
        $parasut_billable = (parasut_order_status_refusal($status, 'invoice') === '');

        // An order the ERP invoiced through its e-document provider: its
        // invoice is that one, so Create Invoice is not offered, and the
        // status row names it. E-Shipment judges its Paraşüt record as it
        // judges the order's own invoice.
        $parasut_erp_invoice = parasut_order_erp_invoice($id);

        // Show invoice status badge. The unsure mark a create with no answer
        // leaves (parasut_order_invoice_unsure()) is no invoice: it asks for
        // Paraşüt to be checked, and Create Invoice stays offered, since the
        // press looks for the record there before it writes one. "Sent" only
        // for an e-document whose conversion was seen to finish.
        $parasut_invoice_unsure = parasut_order_invoice_unsure($parasut_invoice_id);
        $parasut_invoice_sent = ($parasut_invoice_id !== '') && !$parasut_invoice_unsure;
        $output_parasut_invoice_badge = parasut_order_invoice_status_badge($parasut_invoice_id, true, $parasut_exported);
        // The same for the shipment document: the unsure mark of an
        // E-Shipment that got no answer asks for Paraşüt to be checked, and
        // the button stays offered, since the press looks for the document
        // there before it writes one.
        $parasut_shipment_unsure = parasut_order_shipment_unsure($parasut_shipment_id);
        $parasut_shipment_sent = ($parasut_shipment_id !== '') && !$parasut_shipment_unsure;
        $output_parasut_shipment_badge = parasut_order_shipment_status_badge($parasut_shipment_id, true);

        // Status rows shown inside the Order Information card.
        $invoice_row_badge  = parasut_order_invoice_row_badge($parasut_invoice_id, $parasut_exported, $parasut_erp_invoice);
        $shipment_row_badge = $parasut_shipment_id !== ''
            ? parasut_order_shipment_status_badge($parasut_shipment_id)
            : ($has_shippable
                ? '<span class="badge theme-secondary">' . lang('Not Sent') . '</span>'
                : '<span class="badge badge-subtle theme-secondary fg-secondary">' . lang('No shippable items') . '</span>');

        $output_parasut_status_rows = '<dl class="pg-kv pg-kv-rule">'
            . pg_order_view_kv(lang('E-Invoice') . ' / ' . lang('E-Archive'), $invoice_row_badge)
            . pg_order_view_kv(lang('E-Shipment'), $shipment_row_badge)
            . '</dl>';

        // With the ERP and an e-document provider on, the order's documents
        // are the ERP's (parasut_order_documents_in_erp()): no buttons, and
        // the status rows only for an order already sent from here.
        $parasut_in_erp = parasut_order_documents_in_erp();

        if ($parasut_in_erp && ($parasut_invoice_id === '') && ($parasut_shipment_id === '')) {
            $output_parasut_status_rows = '';
        }

        // Inline mini-forms that post back to this page with a parasut_action field.
        $output_parasut_forms = '
        <form method="post" id="parasut-invoice-form" class="d-none">
            ' . get_token_field() . '
            <input type="hidden" name="id" value="' . $id . '" />
            <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '" />
            <input type="hidden" name="parasut_action" value="invoice" />
        </form>
        ';

        // E-irsaliye form is only rendered when the order has at least one shippable (stock-tracked) item.
        if ($has_shippable) {
            $output_parasut_forms .= '<form method="post" id="parasut-e-irsaliye-form" class="d-none">
            ' . get_token_field() . '
            <input type="hidden" name="id" value="' . $id . '" />
            <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '" />
            <input type="hidden" name="parasut_action" value="e_irsaliye" />
        </form>';
        }

        // Escape single quotes in translated strings so they are safe inside JS confirm('...').
        // On an order that keeps its record's id the press asks Paraşüt for
        // that record first and creates the document again only if it was
        // deleted there (parasut_stored_record_check()).
        $js_confirm_invoice  = str_replace("'", "\\'", $parasut_invoice_sent
            ? lang('This order already has a sales invoice in Paraşüt. Pressing again first asks Paraşüt for it and creates a new one only if it was deleted there. Continue?')
            : lang('This will invoice the order in Parasut. Whether it is issued as an e-invoice or an e-archive is decided from the buyer\'s tax number. Continue?'));
        $js_confirm_shipment = str_replace("'", "\\'", $parasut_shipment_sent
            ? lang('This order already has a shipment document in Paraşüt. Pressing again first asks Paraşüt for it and creates a new one only if it was deleted there. Continue?')
            : ($parasut_shipment_unsure
                ? lang('The last try to ship this order got no answer from Paraşüt. Pressing again first looks for that shipment document at Paraşüt and creates one only if none is there. Continue?')
                : lang('This will create an e-shipment document in Parasut for this order. Continue?')));
        if ($is_mixed) {
            $js_confirm_shipment = str_replace("'", "\\'", lang('This order contains both shippable and non-shippable items. Only shippable (stock-tracked) items will be included in the e-shipment document.')) . '\n\n' . $js_confirm_shipment;
        }

        // Build the e-irsaliye button separately so the main button group stays simple.
        // An order whose shipment document is already in Paraşüt stays offered
        // the action: parasut_create_shipment() refuses a second document while
        // Paraşüt holds the first, and creates one only if it was deleted there.
        $output_parasut_shipment_button = '';
        if ($has_shippable) {
            $shipment_btn_title = $parasut_shipment_sent
                ? h(lang('This order already has a shipment document in Paraşüt.'))
                : ($is_mixed ? h(lang('E-Shipment (only shippable items will be included)')) : 'Paraşüt ' . h(lang('E-Shipment')));
            $shipment_mixed_icon = $is_mixed ? ' <i class="bi bi-exclamation-triangle-fill fg-warning small"></i>' : '';
            $shipment_btn_action = ' onclick="pgConfirm({title:\'Paraşüt ' . h(lang('E-Shipment')) . '\', message:\'' . $js_confirm_shipment . '\', confirmText:\'' . lang('Continue') . '\', cancelText:\'' . lang('Cancel') . '\', variant:\'primary\'}).then(function(ok){if(ok) document.getElementById(\'parasut-e-irsaliye-form\').submit();}); return false;"
                title="' . $shipment_btn_title . '"';
            $output_parasut_shipment_button = '
            <button type="button"
                class="menu-item pg-link-body-emphasis"' . $shipment_btn_action . '>
                <i class="bi bi-truck me-3" aria-hidden="true"></i>Paraşüt ' . lang('E-Shipment') . $shipment_mixed_icon . $output_parasut_shipment_badge . '
            </button>';
        }

        // One button, not two. Whether the document is an e-invoice or an e-archive
        // follows from whether the buyer is registered with the tax authority, so
        // it is not the operator's to choose - and choosing wrong produced a
        // document that was not valid.
        // An order that already has its sales invoice in Paraşüt stays offered
        // the action: parasut_create_invoice() refuses a second invoice while
        // Paraşüt holds the first, and creates one only if it was deleted there.
        $output_parasut_invoice_action = ' onclick="pgConfirm({title:\'Paraşüt\', message:\'' . $js_confirm_invoice . '\', confirmText:\'' . lang('Continue') . '\', cancelText:\'' . lang('Cancel') . '\', variant:\'primary\'}).then(function(ok){if(ok) document.getElementById(\'parasut-invoice-form\').submit();}); return false;"
                title="' . ($parasut_invoice_sent
                    ? h(lang('This order already has a sales invoice in Paraşüt.'))
                    : ($parasut_invoice_unsure
                        ? h(lang('The last try to invoice this order got no answer from Paraşüt, which may hold its sales invoice.') . ' ' . lang('Pressed again, it looks for the invoice at Paraşüt first and writes one only if none is there.'))
                        : 'Paraşüt')) . '"';

        $output_parasut_invoice_button = ($parasut_erp_invoice['state'] === 'none')
            ? '
            <button type="button"
                class="menu-item pg-link-body-emphasis"' . $output_parasut_invoice_action . '>
                <i class="bi bi-receipt me-3" aria-hidden="true"></i>Paraşüt ' . lang('Create Invoice') . $output_parasut_invoice_badge . '
            </button>'
            : '';

        $output_parasut_menu_items = array_values(array_filter(array($output_parasut_invoice_button, $output_parasut_shipment_button)));

        if ($parasut_in_erp || !$parasut_billable) {
            $output_parasut_menu_items = array();
            $output_parasut_forms = '';
        }
    }

    // The ERP's own invoice for this order, for a user the module lets in: the
    // document when one exists, a button to issue it otherwise. A counter sale
    // with no customer is billed to the account named on the settings card, so
    // it qualifies through erp_account_id rather than a contact.
    // Rows of the toolbar's three-dots menu.
    $output_erp_menu_items = array();
    if (defined('ERP_ENABLED') && ERP_ENABLED && (((int) $user['role'] < 3) || !empty($user['manage_erp'])) && waf_table_has_column('orders', 'erp_invoice_id')) {
        $erp_order = db_item("SELECT status, contact_id, erp_invoice_id, erp_account_id FROM orders WHERE id = '" . $id . "' LIMIT 1");
        // The ERP's read-only right (the accountant's) sees the documents but
        // is offered nothing to issue.
        $erp_writes = ((int) $user['role'] < 3) || empty($user['manage_erp_readonly']);
        $erp_invoice = ($erp_order && ((int) $erp_order['erp_invoice_id'] > 0))
            ? db_item("SELECT id, full_number, status FROM erp_invoices WHERE id = '" . (int) $erp_order['erp_invoice_id'] . "' LIMIT 1")
            : null;

        // The delivery note for the shipment, when the module's tables are
        // there: the one written, or the way to write it from the order.
        $output_erp_waybill = '';
        if ($erp_order && in_array((string) $erp_order['status'], array('complete', 'exported'), true) && waf_table_has_column('erp_waybills', 'order_id')) {
            $erp_waybill = db_item("SELECT id, full_number FROM erp_waybills WHERE order_id = '" . $id . "' AND status <> 'cancelled' ORDER BY id ASC LIMIT 1");
            if ($erp_waybill) {
                $output_erp_waybill = '<a class="menu-item pg-link-body-emphasis" href="edit_erp_waybill.php?id=' . (int) $erp_waybill['id'] . '" title="' . lang('Delivery Note') . '"><i class="bi bi-truck me-3" aria-hidden="true"></i>' . h($erp_waybill['full_number']) . '</a>';
            } elseif ($erp_writes && (((int) $erp_order['contact_id'] > 0) || ((int) $erp_order['erp_account_id'] > 0))) {
                $output_erp_waybill = '<a class="menu-item pg-link-body-emphasis" href="add_erp_waybill.php?order_id=' . $id . '" title="' . lang('Delivery Note') . '"><i class="bi bi-truck me-3" aria-hidden="true"></i>' . lang('Issue the Delivery Note') . '</a>';
            }
        }

        if ($erp_invoice) {
            $output_erp_menu_items = array('<a class="menu-item pg-link-body-emphasis" href="edit_erp_invoice.php?id=' . (int) $erp_invoice['id'] . '" title="' . lang('Invoice') . '"><i class="bi bi-receipt me-3" aria-hidden="true"></i>' . h($erp_invoice['full_number']) . '</a>', $output_erp_waybill);
        } elseif ($erp_writes && $erp_order && in_array((string) $erp_order['status'], array('complete', 'exported'), true)) {
            if (((int) $erp_order['contact_id'] > 0) || ((int) $erp_order['erp_account_id'] > 0)) {
                $output_erp_menu_items = array('
            <form method="post" action="add_erp_invoice.php" class="d-contents disable_shortcut">
                ' . get_token_field() . '
                <input type="hidden" name="order_id" value="' . $id . '" />
                <input type="hidden" name="from_order_screen" value="1" />
                <button type="submit" name="submit_create" value="Create" class="menu-item pg-link-body-emphasis" data-confirm-content="' . h(lang('An invoice is issued for this order from the ERP, with a number from the sales series. Continue?')) . '"><i class="bi bi-receipt me-3" aria-hidden="true"></i>' . lang('Issue the Invoice') . '</button>
            </form>', $output_erp_waybill);
            } else {
                $output_erp_menu_items = array('<span class="menu-item disabled" aria-disabled="true" title="' . h(lang('No walk-in sales account is named in Site Settings › Accounting › Sales, so this sale cannot be invoiced unless a customer is picked.')) . '"><i class="bi bi-receipt me-3" aria-hidden="true"></i>' . lang('Issue the Invoice') . '</span>');
            }
        }
    }

    // The order's costs and net profit (includes/erp/order_profit_view.php):
    // only with Accounting on and ERP access, as product cost is seen nowhere
    // else; nothing is read otherwise.
    $output_order_profit = '';
    if (defined('ERP_ENABLED') && ERP_ENABLED && (((int) $user['role'] < 3) || !empty($user['manage_erp']))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_view.php');

        if (erp_order_profit_shown($user)) {
            $output_order_profit = erp_order_profit_card($id, (string) $status);
        }
    }

    // The order's documents in the order they are made - invoice, its
    // e-document, delivery note, e-delivery note - each with where it
    // stands and the next one as a single button. It replaces the ERP
    // buttons of the bar above, which offered the same links one by one.
    $output_erp_documents = '';
    if (defined('ERP_ENABLED') && ERP_ENABLED && (((int) $user['role'] < 3) || !empty($user['manage_erp'])) && waf_table_has_column('orders', 'erp_invoice_id')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
        $output_erp_documents = erp_order_flow_card($id);
        if ($output_erp_documents !== '') {
            $output_erp_menu_items = array();
        }
    }

    // Where the order was talked about in the workspace, and the tasks about it.
    $output_workspace_button = '';
    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $output_workspace_button = ws_record_button($user, 'order', $id, lang('Order') . ' ' . $order_number, 'menu-item pg-link-body-emphasis');
    }

    // Goods that arrived broken, were lost or were the wrong ones.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_send_again.php');
    list($output_send_again_menu_item, $output_send_again_modal) = pg_order_send_again_panel($head_order, $liveform);

    // The bar keeps the everyday work (Mark as paid, Refund, Print, Cancel
    // Order); the payment provider's panel, the integrations and the
    // workspace go into the three-dots menu, so the bar never holds more
    // than four buttons beside the primary one.
    $toolbar_more = array_values(array_filter(array_merge(
        array($output_send_again_menu_item, $output_send_cards_menu_item, $output_undo_paid_menu_item, $output_gateway_menu_item),
        $output_parasut_menu_items,
        $output_erp_menu_items,
        array($output_workspace_button)
    ), 'strlen'));
    $output_toolbar_more = $toolbar_more
        ? '<div class="pg-menu-wrap">
                <button type="button" class="pg-icon-button" data-bs-toggle="menu" data-bs-display="static" data-bs-placement="bottom-end" aria-expanded="false" title="' . h(lang('More')) . '" aria-label="' . h(lang('More')) . '"><i class="bi bi-three-dots-vertical" aria-hidden="true"></i></button>
                <ul class="menu pg-menu-end">
                    <li>' . implode('</li>
                    <li>', $toolbar_more) . '</li>
                </ul>
            </div>'
        : '';

    // The head: the order's number with its copy button and the order,
    // payment and shipping pills; the grey line; the toolbar at the right.
    $head_addresses = pg_order_addresses_refunded(array($id => $head_addresses))[$id];
    $head_order['counter_received'] = ($order_is_local && ($status == 'cancelled')) ? (pg_counter_sale_cancel_received(array($id))[(int) $id] ?? null) : null;
    $head_states = pg_order_view_states($head_order, $head_addresses, date('Y-m-d'));

    // A counter sale whose invoice the till did not settle in full is not
    // called paid: the pill follows its receipts.
    if (is_array($counter_payment) && is_array($counter_payment['pill'])) {
        $head_states['payment'] = array(lang($counter_payment['pill'][0]), $counter_payment['pill'][1]);
    }

    // The shipment cards, each titled with its place among the order's
    // addresses, the name the customer gave the address and its pill; at
    // the title's right Print Packing Slip and the label buttons. Inside:
    // the address and the shipping method, the lines, the shipping fields.
    $shipment_number = 0;
    foreach ($shipment_cards as $shipment_card_id => $shipment_card) {
        $shipment_number++;
        $shipment_pill = $head_states['addresses'][$shipment_card_id] ?? null;
        $output_shipping_details .=
            '<section class="card pg-card pg-shipment' . (($output_shipping_details !== '') ? ' mt-5' : '') . '" aria-labelledby="pg_shipment_title_' . (int) $shipment_card_id . '">
                <div class="card-header bg-reset border-0 pg-shipment-head">
                    <h2 class="pg-title-section mb-0" id="pg_shipment_title_' . (int) $shipment_card_id . '">' . h(pg_order_view_shipment_title($shipment_number, count($shipment_cards))) . '</h2>
                    ' . (($shipment_card['name'] !== '') ? '<span class="pg-text-meta">' . h($shipment_card['name']) . '</span>' : '') . '
                    ' . (is_array($shipment_pill) ? pg_pill((string) $shipment_pill[0], (string) $shipment_pill[1]) : '') . '
                    <div class="pg-shipment-actions pg-print-none">
                        <button type="button" class="pg-button pg-button-quiet pg-button-sm" aria-label="' . h(lang('Print Packing Slip')) . '" onclick="window.open(\'print_packing_slip.php?ship_to_id=' . (int) $shipment_card_id . '\', \'\', \'width=750, height=600, resizable=1, scrollbars=1\'); return false;"><i class="bi bi-printer" aria-hidden="true"></i>' . lang('Print Packing Slip') . '</button>
                        ' . $shipment_card['actions'] . '
                    </div>
                </div>
                <div class="card-body">
                    ' . $shipment_card['top'] . '
                    ' . pg_order_view_line_list($shipment_lines[$shipment_card_id] ?? '', $status != 'incomplete') . '
                    ' . $shipment_card['fields'] . '
                </div>
            </section>';
    }

    // The lines of no address: "Items not shipped" after the shipments,
    // "Products" when the order has no address.
    if ($unshipped_lines !== '') {
        $output_shipping_details .=
            '<section class="card pg-card pg-shipment' . (($output_shipping_details !== '') ? ' mt-5' : '') . '" aria-labelledby="pg_shipment_title_0">
                <div class="card-header bg-reset border-0 pg-shipment-head">
                    <h2 class="pg-title-section mb-0" id="pg_shipment_title_0">' . h(pg_order_view_unshipped_title($ship_to_exists)) . '</h2>
                </div>
                <div class="card-body">
                    ' . pg_order_view_line_list($unshipped_lines, $unshipped_ships) . '
                </div>
            </section>';
    }

    $head_customer = '';
    if ($contact_id != '') {
        $head_customer = pg_order_view_contact_text($contact_id, $contact_first_name, $contact_last_name, $contact_company, $contact_email_address, $contact_country);
        if (pg_can_open_contact($user, $contact_id)) {
            $head_customer = '<a class="pg-link-secondary" href="edit_contact.php?id=' . (int) $contact_id . '">' . $head_customer . '</a>';
        }
    }

    // The buyer's note, the card the Pack screen shows a parcel's note in: it
    // stands above the shipments, to be read before anything is packed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_staff_note.php');
    $output_staff_note_card = pg_order_staff_note_view($id, $order_staff_note);
    $output_note_text = pg_order_note_html($order_note);
    $output_note_card = ($output_note_text === '') ? '' :
        '<section class="pg-kind-card pg-tone-amber" id="order_note" aria-labelledby="order_note_title">
            <div class="pg-kind-head">
                <span class="pg-icon-tile" aria-hidden="true"><span class="bi bi-pencil"></span></span>
                <h2 class="pg-kind-label mb-0" id="order_note_title">' . h(lang('Buyer\'s note')) . '</h2>
            </div>
            <div class="pg-kind-body text-break" dir="auto">' . $output_note_text . '</div>
        </section>';

    // The Payment card (board O1, mark 4): its title carries the payment
    // pill; how it was paid on the left, the totals on the right (stacked
    // when the card is narrow).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');
    $order_tax_text = function ($cents) use ($head_order, $order_amount) {
        return pg_order_tax_words($head_order['prices_include_tax'] ?? 0, $cents, $order_amount($cents / 100));
    };
    $output_tax_rows = '';
    // No tax row in a shop that charges none, unless this order held tax.
    $order_tax_rows = pg_order_view_period_tax_shown(pg_tax_switched_on(), (int) $head_order['tax'])
        ? pg_tax_rows(pg_order_tax_lines($id, $head_order['tax'], ($status == 'incomplete') ? $head_order['discount'] : null), lang('Tax'), $order_tax_text($head_order['tax']), $order_tax_text)
        : array();

    foreach ($order_tax_rows as $tax_row) {
        $output_tax_rows .= '<div><dt>' . $tax_row['label_html'] . '</dt><dd>' . $tax_row['amount'] . '</dd></div>';
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_offer_code.php');
    $output_discount_code = pg_order_discount_code($head_order);
    $output_payment_totals = pg_order_view_kv(lang('Subtotal'), '<span class="pg-tabular">' . $order_amount($subtotal) . '</span>')
        . (($discount > 0) ? '<div><dt>' . h(lang('Discount')) . (($output_discount_code !== '') ? ' <span class="pg-text-meta">' . h($output_discount_code) . '</span>' : '') . '</dt><dd>-' . $order_amount($discount) . '</dd></div>' : '')
        . $output_tax_rows
        . pg_order_view_kv(lang('Shipping'), $order_amount($shipping))
        . $output_gift_card_discount_row
        . $output_surcharge_row
        . $output_installment_charge_row;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php');
    $order_net = pg_order_net_of(array('id' => $id) + $head_order);
    $output_payment_sum = pg_order_view_kv(lang('Total'), '<strong class="pg-tabular">' . $order_amount($total) . '</strong>')
        . (($order_net['refunded'] > 0) ? pg_order_view_kv(lang('Total Refunded'), '<span class="fg-danger">-' . $order_amount($order_net['refunded'] / 100) . '</span>') : '')
        . (($order_net['credited'] > 0) ? pg_order_view_kv(lang('Credited on return invoices'), '<span class="fg-danger">-' . $order_amount($order_net['credited'] / 100) . '</span>') : '')
        . (($order_net['refunded'] + $order_net['credited'] > 0) ? pg_order_view_kv(lang('Net Total'), '<strong class="pg-tabular">' . $order_amount($order_net['net'] / 100) . '</strong>') : '');

    $order_stands_text = pg_order_refund_stands_text($head_order);
    $output_order_stands = ($order_stands_text !== '') ? '<p class="pg-text-meta mt-3 mb-0">' . h($order_stands_text) . '</p>' : '';

    foreach (pg_refund_attempts_came_back_rows($head_order) as $came_back) {
        $output_payment_sum .= pg_order_view_kv(lang('Refund Sent'), '<span class="pg-tabular">' . h($came_back['money']) . '</span><span class="pg-kv-note">' . h($came_back['note']) . '</span>');
    }

    // Under the totals, an invoice that goes to Paraşüt a kurus lower.
    $order_lower = parasut_order_document_lower($head_order);
    if ($order_lower !== null) {
        $output_payment_sum .= pg_order_view_kv(lang('Invoice at Paraşüt'), '<span class="pg-tabular">' . $order_cents($order_lower['total'] - $order_lower['left']) . '</span>'
            . '<span class="pg-kv-note">' . h(lang(array('string' => '{var:1} below the total: with Paraşüt\'s VAT no amount comes to it.', 'vars' => erp_money_out_currency($order_lower['left'], pg_order_amount_currency($head_order, BASE_CURRENCY_CODE))))) . '</span>');
    }

    // Money paid back from the order's ERP card moves no refunded_amount. The
    // Refund Pending banner names that sum itself, and a refund recorded as
    // processed covers it.
    $output_erp_paid_back = '';
    if (($refund_state !== 'refunded')
        && (($output_refund_banner === '') || ($refund_credit_owed['sent'] <= 0) || !in_array($refund_state, array('manual_required', 'failed', 'pending'), true))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_erp_paid_back.php');
        $erp_paid_back = pg_order_erp_paid_back(array('id' => (int) $id) + $head_order);
        $erp_paid_back_text = pg_order_erp_paid_back_text($erp_paid_back, $order_cents($erp_paid_back));
        $output_erp_paid_back = ($erp_paid_back_text !== '') ? '<p class="pg-text-meta mt-5 mb-0">' . $erp_paid_back_text . '</p>' : '';
    }
    $output_payment_card =
        '<div class="card pg-card">
            <div class="card-header bg-reset border-0 d-flex flex-wrap align-items-center gap-3">
                <h2 class="pg-title-section mb-0">' . lang('Payment') . '</h2>' . (is_array($head_states['payment']) ? pg_pill((string) $head_states['payment'][0], (string) $head_states['payment'][1]) : '') . '
            </div>
            <div class="card-body">
                <div class="pg-order-pay">
                    ' . (($output_erp_paid_back !== '') ? '<div>' . $output_payment_method . $output_erp_paid_back . '</div>' : $output_payment_method) . '
                    <div>
                        <dl class="pg-kv">' . $output_payment_totals . '</dl>
                        <dl class="pg-kv pg-kv-rule">' . $output_payment_sum . '</dl>' . $output_order_stands . '
                    </div>
                </div>
            </div>
        </div>';

    // Billing Information of the side panel: the address block with its copy
    // button, "Same as the shipping address" when the order's one address
    // equals it, the warnings about its postcode and district, then under a
    // hairline the rows that hold a value.
    $billing_address = pg_order_view_billing_address($head_order);
    $billing_address_lines = pg_order_view_address_lines($billing_address);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_edit.php');
    $output_billing_rows = pg_order_tax_view_rows($head_order, array('tax_number' => $contact_tax_number, 'tax_office' => $contact_tax_office,
        'first_name' => $contact_first_name, 'last_name' => $contact_last_name))
        . pg_order_view_kv(lang('EU VAT ID'), (($order_vat_note !== '') ? h($order_vat_id) . '<span class="pg-kv-note">' . h($order_vat_note) . '</span>' : ''))
        . ($order_tax_exempt_shown ? pg_order_view_kv(lang('Tax-Exempt'), $tax_exempt . pg_order_certificates_html($order_certificates)) : '')
        . pg_order_view_kv(lang('Tax'), h($order_outside_note))
        . pg_order_view_kv(lang('PO Number'), h($po_number))
        . pg_order_view_kv(lang('Salutation'), h($billing_salutation))
        . pg_order_view_kv(lang('Custom Field') . ' #1', h($custom_field_1))
        . pg_order_view_kv(lang('Custom Field') . ' #2', h($custom_field_2));
    $output_billing_address = trim(pg_order_view_address_block($billing_address, 'pg_billing_address')
        . (pg_order_view_same_address($billing_address, $ship_tos) ? '<p class="pg-address-same"><i class="bi bi-check2" aria-hidden="true"></i>' . h(lang('Same as the shipping address')) . '</p>' : '')
        . ((($head_order['billing_address_verified'] ?? '') == '1') ? '<p class="pg-address-same"><i class="bi bi-patch-check" aria-hidden="true"></i>' . h(lang('Address verified')) . '</p>' : '')
        . (($billing_postcode_province !== '')
            ? '<span class="d-block small fg-emphasis-warning bg-subtle-warning rounded-4 px-3 py-1 mt-3"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>' . h(pg_shipping_postcode_province_text($billing_postcode_province)) . '</span>'
            : '')
        . (($billing_district_note !== '')
            ? '<span class="d-block small fg-emphasis-warning bg-subtle-warning rounded-4 px-3 py-1 mt-3"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>' . h($billing_district_note) . '</span>'
            : ''));
    $output_billing_card =
        '<div class="card pg-card mt-5">
            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                <h2 class="pg-title-section mb-0">' . lang('Billing Information') . '</h2>
                ' . (($billing_address_lines !== array()) ? '<span class="pg-copy ms-auto">' . pg_copy_button(implode("\n", $billing_address_lines), lang('Copy the billing address'), 'pg_billing_address') . '</span>' : '') . '
            </div>
            <div class="card-body">
                ' . (($output_billing_address !== '') ? '<div class="pg-address-block">' . $output_billing_address . '</div>' : '') . '
                ' . (($output_billing_rows !== '') ? '<dl class="pg-kv">' . $output_billing_rows . '</dl>' : '') . '
                ' . ((($output_billing_address === '') && ($output_billing_rows === '')) ? '<span class="pg-text-meta">' . h(lang('No billing address')) . '</span>' : '') . '
            </div>
        </div>';

    // Order Information of the side panel; the order's number and status are
    // the head's. Under a hairline, where the order came from.
    pg_widget_load('order_lists');
    $order_offers = pg_order_view_offer_names(pg_sw_list_order_applied_offers($id), $special_offer_code);
    $output_order_information_card =
        '<div class="card pg-card mt-5">
            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                <h2 class="pg-title-section mb-0">' . lang('Order Information') . '</h2>
            </div>
            <div class="card-body">
                <dl class="pg-kv">
                    ' . pg_order_view_kv(lang('Type'), lang(h(ucwords($order_type)))) . '
                    ' . pg_order_view_kv(lang('Order Date'), $order_date) . '
                    ' . ($order_is_local ? pg_order_view_kv(lang('Sold by'), $output_order_user) : '') . '
                    ' . $output_cancellation_rows . '
                    ' . pg_order_view_kv(lang('Special Offer Code'), h($special_offer_code) . ($order_offers['typed'] ? '<span class="pg-kv-note">' . h(lang('Applied')) . '</span>' : '')) . '
                    ' . pg_order_view_kv(lang('Key Code'), h($order_key_code)) . '
                    ' . pg_order_view_offers_row($order_offers['names']) . '
                    ' . pg_order_view_kv(lang('Reference Code'), ((string) $reference_code !== '') ? '<span id="pg_order_reference_code" class="pg-tabular">' . h($reference_code) . '</span> <span class="pg-copy">' . pg_copy_button($reference_code, lang('Copy the reference code'), 'pg_order_reference_code') . '</span>' : '') . '
                    ' . $output_currency_code_row . '
                </dl>
                ' . $output_parasut_status_rows . '
                ' . $source . '
            </div>
        </div>';

    // The ERP documents card stands in the form column, inside the screen's
    // form; its own hidden form goes after the screen's.
    list($output_erp_card, $output_erp_forms) = pg_order_view_split_forms($output_erp_documents);
    $output_returns_card = pg_returns_panel_card($id);

    $output_head = pg_record_head(array(
        'part' => true,
        'title' => pg_order_view_head_title($order_number, $id),
        'copy' => (string) $order_number,
        'copy_label' => lang('Copy the order number'),
        'pills' => array($head_states['order'], $head_states['payment'], $head_states['shipping'], pg_order_proof_head_pill($id), ($order_certificates === array()) ? array(lang('No certificate on file'), 'amber') : null),
        'meta' => array(
            $order_date,
            lang(h(ucwords($order_type))),
            $head_customer,
            h(pg_order_view_counts_text($head_items, $head_units)),
            (($status == 'cancelled') && ($order_cancellation_reason !== ''))
                ? h(lang(array('string' => 'Cancellation reason: {var:1}', 'vars' => array($order_cancellation_reason))))
                : '',
            implode(' · ', pg_order_follow_head($head_order)),
        ),
        'actions' => pg_screen_toolbar(array(
                    'primary' => $output_mark_paid_button,
                    'secondary' => array(
                        $output_refund_button,
                        '<button type="button" class="pg-button pg-button-ghost" title="' . h(lang('Print Order')) . '" aria-label="' . h(lang('Print Order')) . '" onclick="window.open(\'print_order.php?id=' . $id . '\', \'\', \'width=794, height=1123, resizable=1, scrollbars=1\'); return false;"><i class="bi bi-printer" aria-hidden="true"></i>' . lang('Print') . '</button>',
                        pg_order_files_button($id, $order_number),
                        $output_cancel_button,
                    ),
                    'overflow' => $output_toolbar_more,
                ), array('class' => 'pg-print-none')),
    ));

    // Folder access the order sold and could give to no account.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

    // The record this screen shows, named to the top bar's "Ask the assistant".
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_subject('order', $id);

    echo

    pg_page_shell(
        array(
            // An incomplete order has no number yet: its tab names the order id.
            'title'=> (((string) $order_number !== '') ? '#' . $order_number : lang('Incomplete') . ' #' . (int) $id) . ' - ' . lang('Order'),
            'extra classes'=>'store view_order pg-measure-edit',
            'icon'=>'store',
            'heading'=>lang('View Order'),
            'heading_description' => lang('View the details of this order and update shipping information.'),
            'cancel'=>array('enable'=>'true','url'=>pg_send_to_url('view_orders.php'))
        ,
            'breadcrumb' => array(array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'), array('label' => ((string) $order_number !== '') ? '#' . $order_number : lang('Incomplete') . ' #' . (int) $id)),
        )
    ) . '<main id="content" class="container-fluid">' . get_date_picker_format() . '

                <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                ' . $output_payment_pending_banner . '
                ' . $output_shared_invoice_banner . '
                ' . $output_account_attention . '
                ' . $output_marketplace_banner . '
                ' . $output_payment_unanswered . $output_refund_attempt . $output_refund_banner . '
                ' . pg_order_access_waiting_html(pg_order_access_waiting($id)) . pg_order_parts_unasked_html($id, $status) . '
                ' . $output_head . '
                <form method="post"' . pg_record_form_attributes('order', $id, (bool) $liveform->check_form_errors()) . '>
                    ' . get_token_field() . '
                    ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'id', 'value'=>$id)) . '
                    ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'send_to', 'value'=>($_GET['send_to'] ?? ''))) . '
                    ' . ($ship_mark_shown ? '<button type="submit" class="d-none" tabindex="-1" aria-hidden="true"></button>' : '') . '

                    <div class="row g-7" data-pg-records-part="order">
                        <!-- The form column in the order of the drawing, on every width:
                             the shipments, "Items not shipped", Payment across the
                             whole column (its two halves side by side when there is
                             room), the ERP documents, then the later cards. -->
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="d-flex flex-column gap-7">
                                ' . $output_note_card . $output_staff_note_card . '
                                ' . (($output_shipping_details !== '') ? '<div class="pg-order-shipments">' . $output_shipping_details . '</div>' : '') . '
                                ' . $output_payment_card . '
                                ' . pg_order_view_card_flush($output_erp_card) . '
                                ' . pg_order_view_card_grid(array(
                                    $output_returns_card,
                                    pg_legal_documents_panel_card($id),
                                    $output_order_profit,
                                    $output_applied_gift_cards,
                                    $output_affiliate,
                                    $output_custom_billing_information,
                                )) . '
                            </div>
                        </div>
                        <!-- The side panel: who ordered, the billing address and the
                             order\'s facts. It does not stick: three cards are taller
                             than a laptop\'s window, so a sticking column would hide
                             its own end. Written after the form column, so on a
                             narrow screen it does not push the first card off screen. -->
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            ' . $output_customer_card . '
                            ' . $output_billing_card . '
                            ' . $output_order_information_card . '
                        </div>
                        <!-- Sticky on the column: the row is as tall as the whole form,
                             so the bar has the length of the form to travel in. -->
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class=" btn-group flex-wrap justify-content-center pg-print-none">
                                        ' . pg_save_bar_return_button() . $output_delete_stock_field . '
                                        <button type="submit" name="submit_delete" value="Delete" class="btn my-1  btn-solid theme-danger "' . $output_delete_question . '><i class="bi bi-trash me-3" aria-hidden="true"></i><span class="pg-btn-label" >' . lang(array('string'=>'Delete') ) . '</span></button>
                                        ' . $output_restore_button . '
                                        ' . $output_save_button . '
                                    </div>
                                </div>
                            </nav>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    ' .
        $output_payment_refund_modal .
        $output_cancel_modal .
        $output_send_again_modal .
        $output_refund_modal .
        $output_erp_forms .
        $output_parasut_forms .
        (!empty($shipment_label_chooser_shown) ? pg_shipment_label_chooser_dialog() : '') .
        // Create Label refused for a carrier that does not collect cash on
        // delivery: asked again here, sent with the confirmation on a yes.
        $output_refund_question .
        pg_order_proof_dialogs($id) .
        ((strpos($unshipped_lines . implode('', $shipment_lines), 'data-pg-ticket-move') !== false) ? pg_event_ticket_move_dialog() : '') .
        pg_order_staff_note_form($id) .
        (pg_shipment_labels_ready() ? pg_shipment_label_confirm_markup(pg_shipment_label_confirm_take($id), get_token_field(), pg_send_to_url('')) : '') .
        '<form method="post" action="shipment_label.php" id="shipment-label-form" class="d-none">
            ' . get_token_field() . '
            <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '" />
        </form>
        </main>' . output_footer();
        $liveform->remove_form();

// else the form has been submitted
} else {
    
    validate_token_field();
    
    $liveform->add_fields_to_session();

    // The order row as it was, for the audit trail of whichever action below
    // changes it.
    $audit_before = pg_audit_fetch('orders', $id);

    // Reasons typed on the shipment cards for sending goods before their proof
    // is approved.
    pg_order_proof_release_posted($_POST);
    
    // if the operator submitted the cancel modal
    if ($liveform->get_field_value('submit_cancel_order') == 'cancel') {

        $order_id = $id;

        // The box's stock switches; for one not drawn (no such units) the
        // cancel's default.
        $cancel_put_stock_back = pg_order_cancel_stock_asked($liveform->get_field_value('put_stock_back_shown'), $liveform->get_field_value('put_stock_back'));
        $cancel_put_sent_stock_back = pg_order_cancel_stock_asked($liveform->get_field_value('put_sent_stock_back_shown'), $liveform->get_field_value('put_sent_stock_back'));

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');

        // One shared implementation for every cancel entry point (customer
        // self-service, admin per-row, admin bulk, this screen). Passing
        // attempt_refund=true forces the iyzico void the operator just
        // confirmed in the modal, independent of the site-wide
        // ECOMMERCE_ORDER_CANCEL_AUTO_REFUND default.
        $response = process_order_cancellation(
            $order_id,
            (string) $liveform->get_field_value('cancellation_reason'),
            true,                                   // admin context (page is admin-gated)
            (int) (isset($user['id']) ? $user['id'] : 0),   // validate_user() key is "id", not "user_id"
            true,                                   // attempt the gateway void
            $cancel_put_stock_back,                 // the box's switch, null when it drew none
            // "Also cancel the subscription", read the same way.
            pg_order_cancel_stock_asked($liveform->get_field_value('cancel_subscriptions_shown'), $liveform->get_field_value('cancel_subscriptions')),
            // The yes to the question below; false: ask before anything is written.
            pg_refund_elsewhere_posted($_POST) ?? false,
            // "Also cancel the booking", null when no switch was drawn.
            pg_order_cancel_stock_asked($liveform->get_field_value('cancel_booking_shown'), $liveform->get_field_value('cancel_booking')),
            // "Put the sent units back".
            array('sent_stock_back' => ($cancel_put_sent_stock_back === true))
        );

        // Part of the payment pays another invoice by now: nothing was
        // cancelled, and the screen asks once more.
        if ($response['status'] == 'money_elsewhere') {
            pg_refund_elsewhere_keep('view_order.php', $order_id, $_POST, $response['elsewhere'], array(
                'title'  => lang('Cancel the order and refund it all the same?'),
                'button' => lang('Cancel Order'),
            ));
            $liveform->add_warning(h($response['message']) . ' ' . h(lang('The order has not been cancelled yet.')));
            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        if ($response['status'] == 'already') {
            $liveform->mark_error('_error', lang('Order is already cancelled.'));
            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        if ($response['status'] == 'shipped') {
            $liveform->mark_error('_error', lang('This order has already shipped and can no longer be cancelled.'));
            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        if ($response['status'] != 'success') {
            $liveform->mark_error('_error', h($response['message']));
            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        pg_audit_record('cancel', 'orders', $order_id, $audit_before);

        $liveform->add_notice(lang('The order has been cancelled.'));
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
        pg_order_group_left_tell($liveform, (int) $order_id);

        // Surface the refund outcome so a failed void is never silent. The
        // provider wording applies only where the cancellation left payment
        // money to staff; what gift cards paid is told apart, as it never
        // goes back by itself.
        $cancelled_order_row = (array) db_item("SELECT * FROM orders WHERE id = '" . e($order_id) . "'");
        $cancelled_gift_card_cents = pg_order_cancel_refund_owed($cancelled_order_row)['gift_card'];

        if ($response['refund_status'] == 'refunded') {
            $liveform->add_notice(lang('The payment has been refunded.'));
        } elseif (!empty($response['payment_by_hand'])) {
            $liveform->add_notice(pg_order_refund_instruction(pg_order_refund_way((array) $cancelled_order_row), pg_payment_provider_name($cancelled_order_row)));

            $cancelled_refusal = pg_order_refund_refusal_text(pg_payment_provider_name($cancelled_order_row), $response['refund_refusal'] ?? '');
            if ($cancelled_refusal !== '') {
                $liveform->add_notice($cancelled_refusal);
            }
        }

        if ($cancelled_gift_card_cents > 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_parts.php');
            $cancelled_money = function ($cents) use ($cancelled_order_row) {
                return h(pg_order_money($cancelled_order_row, $cents));
            };
            foreach (pg_order_cancel_parts_lines(pg_order_cancel_parts_of($cancelled_order_row), $cancelled_money, false) as $cancelled_line) {
                $liveform->add_notice(lang($cancelled_line));
            }
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');
        foreach (pg_order_subscriptions_cancel_notices($response['subscriptions'] ?? array()) as $subscription_notice) {
            $liveform->{$subscription_notice['warning'] ? 'add_warning' : 'add_notice'}($subscription_notice['html']);
        }

        foreach (pg_booking_deposit_cancel_notices_for($response['booking'] ?? null, $user) as $booking_notice) {
            $liveform->{$booking_notice['warning'] ? 'add_warning' : 'add_notice'}($booking_notice['html']);
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));

    // if the user lifted the mark of a payment that had no answer
    } elseif ($liveform->get_field_value('submit_payment_unanswered') === 'lift') {

        $payment_lifted = pg_payment_unanswered_staff_lift((int) $id, is_string($_POST['payment_unanswered'] ?? null) ? $_POST['payment_unanswered'] : '');

        if ($payment_lifted['ok']) {
            $liveform->add_notice(h($payment_lifted['text']));
        } else {
            $liveform->mark_error('_error', h($payment_lifted['text']));
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));

    // if the user settled a refund attempt, or sent one that came back again
    } elseif (in_array($liveform->get_field_value('submit_refund_attempt'), array('ask', 'paid', 'not_paid', 'again'), true)) {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempt_panel.php');
        $attempt_done = pg_refund_attempt_act((string) $liveform->get_field_value('submit_refund_attempt'), (int) ($_POST['refund_attempt'] ?? 0), (int) $id, $user);
        $attempt_booked = is_array($attempt_done['settled']) && ($attempt_done['settled']['kind'] === 'order') ? $attempt_done['settled']['done'] : null;

        if (!$attempt_done['ok']) {
            $liveform->mark_error('_error', h($attempt_done['text']));
        } elseif (is_array($attempt_booked) && is_array($attempt_booked['by_lines']) && ($attempt_booked['source']['source'] === 'invoice') && pg_return_erp_hand_off($user)) {
            // As after a refund by lines: the return invoice comes next.
            $liveform_return = new liveform('add_erp_return');
            $liveform_return->add_notice(h($attempt_done['text']) . ' ' . h(lang('Issue the return invoice for the same lines to finish.')));
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
            go(PATH . SOFTWARE_DIRECTORY . '/add_erp_return.php?' . http_build_query(array(
                'invoice_id' => (int) $attempt_booked['source']['invoice_id'],
                'back_order' => (int) $id,
                'refund'     => erp_return_hand_off_keep((int) $attempt_booked['source']['invoice_id'], $attempt_booked['by_lines']['quantities']),
            )));
        } else {
            $liveform->add_notice(h($attempt_done['text']));
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));

    // if the user submitted the refund modal
    } elseif ($liveform->get_field_value('submit_payment_refund') === 'refund') {

        $order_id = $id;
        $typed_refund_amount = pg_normalize_amount($liveform->get_field_value('refund_amount'));

        // What the buyer is told, looked at before any money moves: a sentence
        // that is too long sends the dialog back with nothing refunded.
        $refund_mail = pg_order_refund_mail_asked($liveform->get_field_value('refund_tell_buyer'), $liveform->get_field_value('refund_message'));

        if ($refund_mail['error'] !== '') {
            $liveform->mark_error('refund_message', h($refund_mail['error']));
            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        // The checks, the call to the payment service and what follows it are
        // shared with the Site API (includes/fn/order_refund.php). With the
        // ERP on the refund is chosen by line and quantity, and its amount is
        // worked out there, never taken from the page; a counter sale's money
        // given from the till is always chosen by line then. With the ERP off
        // the lines are optional and the amount is the one typed, checked
        // against them. Whether this order and this person may is asked there.
        $refund_from_till = ((string) $liveform->get_field_value('refund_till') === '1');
        $refund_lines_free = !pg_order_refund_erp_on();
        $refund_by_lines = $refund_lines_free
            ? (bool) pg_order_refund_lines_chosen($_POST['refund_qty'] ?? null)
            : ($refund_from_till || (($liveform->get_field_value('refund_mode') == 'lines') && pg_order_refund_by_lines($user)));
        $refund_typed_counts = !$refund_by_lines || $refund_lines_free;
        $refund_ask = array(
            'till'            => $refund_from_till,
            'given_was'       => $_POST['given_was'] ?? null,
            'cents'           => ($refund_typed_counts && is_numeric($typed_refund_amount)) ? (int) round((float) $typed_refund_amount * 100) : null,
            // As it was typed: a third decimal is gone from the cents.
            'typed'           => !$refund_typed_counts ? null : $liveform->get_field_value('refund_amount'),
            'quantities'      => $refund_by_lines ? ((isset($_POST['refund_qty']) && is_array($_POST['refund_qty'])) ? $_POST['refund_qty'] : array()) : null,
            'user'            => $user,
            'refunded_was'    => $_POST['refunded_was'] ?? null,
            'money_elsewhere' => pg_refund_elsewhere_posted($_POST),
            // What an answer that comes later needs: whether the buyer is told,
            // and "Also cancel the booking" of the refund window.
            'mail'            => $refund_mail,
            'cancel_booking'  => pg_order_cancel_stock_asked($liveform->get_field_value('cancel_booking_shown'), $liveform->get_field_value('cancel_booking')),
            // "Put back into stock", drawn for lines that have not left.
            'put_stock_back'  => pg_order_cancel_stock_asked($_POST['put_stock_back_shown'] ?? '', $_POST['put_stock_back'] ?? ''),
        );
        $refund_done = pg_order_refund_send($order_id, $refund_ask);

        if (!$refund_done['ok']) {
            if ($refund_done['code'] === 'not_found') {
                output_error(lang('Order not found.'));
            }

            // Money a return freed pays a later invoice by now: nothing is
            // refunded until the screen has asked once more.
            if ($refund_done['code'] === 'money_elsewhere') {
                pg_refund_elsewhere_keep('view_order.php', $order_id, $_POST, $refund_done['elsewhere'], array(
                    'title'  => $refund_from_till ? lang('Record the refund all the same?') : lang('Refund it all the same?'),
                    'button' => $refund_from_till ? lang('Record the refund') : lang('Confirm Refund'),
                ));
                $liveform->add_warning(h($refund_done['error']) . ' ' . h(lang('Nothing has been refunded yet.')));
            } else {
                $refund_fields = array('amount' => 'refund_amount', 'lines' => 'refund_qty');
                $liveform->mark_error($refund_fields[$refund_done['field']] ?? '_error', h($refund_done['error']));
            }

            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        $order_row = $refund_done['order'];
        $refund_followed = pg_order_refund_follow($refund_done, $refund_mail, (int) (isset($user['id']) ? $user['id'] : 0), $audit_before, '',
            $refund_ask['cancel_booking']);
        $response = is_array($refund_followed['cancelled']) ? $refund_followed['cancelled'] : array();
        $refund_told = $refund_followed['told'];
        // Only for who may save it: anyone else stays on the order.
        $refund_to_return = $refund_by_lines && ($refund_done['source']['source'] === 'invoice') && pg_return_erp_hand_off($user);

        // The return invoice opens next instead of this order, whose screen
        // says where units went back to a closed location.
        if (((int) ($response['stock_put_back'] ?? 0) + $refund_done['stock_put_back'] > 0) && $refund_to_return) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');
            $liveform_put_back = new liveform('add_erp_return');
            foreach (pg_stock_put_back_notices(array($order_id)) as $put_back_notice) {
                $liveform_put_back->add_warning($put_back_notice);
            }
        }

        if (($response['status'] ?? '') == 'success') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
            pg_order_group_left_tell($refund_to_return ? new liveform('add_erp_return') : $liveform, (int) $order_id);
        }

        // Another cancellation or a restore did not end in time.
        if (($response['status'] ?? '') == 'busy') {
            $liveform->add_warning(lang('The refund was made, but the order was not cancelled.') . ' ' . h($response['message']));
        }

        // The subscriptions the order started went with that cancellation. A
        // partial refund cancels nothing, so the module may not be loaded yet.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');
        foreach (pg_order_subscriptions_cancel_notices($response['subscriptions'] ?? array()) as $subscription_notice) {
            $liveform->{$subscription_notice['warning'] ? 'add_warning' : 'add_notice'}($subscription_notice['html']);
        }

        foreach (pg_booking_deposit_cancel_notices_for($response['booking'] ?? null, $user) as $booking_notice) {
            $liveform->{$booking_notice['warning'] ? 'add_warning' : 'add_notice'}($booking_notice['html']);
        }

        $refund_told_warning = (($refund_told !== null) && !$refund_told['mailed']) ? pg_order_refund_told_failure($refund_told) : '';
        $refund_short_text = pg_order_refund_short_text($refund_done);
        $refund_done_text = $refund_from_till
            ? pg_order_refund_till_done_text($refund_done) . (($refund_mail['send'] && ($refund_done['cents'] <= 0)) ? ' ' . lang('No e-mail was sent to the buyer.') : '')
            : lang('The refund has been processed.');

        // The return invoice for the same lines comes next, filled in; the
        // operator checks it and saves. Nothing is issued without them.
        if ($refund_to_return) {
            $liveform_return = new liveform('add_erp_return');
            $liveform_return->add_notice($refund_from_till
                ? h($refund_done_text . ' ' . lang('Issue the return invoice for the same lines to finish.'))
                : lang(array('string' => 'The card refund of {var:1} has been processed. Issue the return invoice for the same lines to finish.', 'vars' => h(pg_order_money($order_row, $refund_done['cents'])))));
            if ($refund_short_text !== '') {
                $liveform_return->add_warning(h($refund_short_text));
            }
            if ($refund_told_warning !== '') {
                $liveform_return->add_warning(h($refund_told_warning));
            } elseif ($refund_told !== null) {
                $liveform_return->add_notice(lang('The buyer was told by e-mail.'));
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
            go(PATH . SOFTWARE_DIRECTORY . '/add_erp_return.php?' . http_build_query(array(
                'invoice_id' => (int) $refund_done['source']['invoice_id'],
                'back_order' => $order_id,
                'refund'     => erp_return_hand_off_keep((int) $refund_done['source']['invoice_id'], $refund_done['by_lines']['quantities']),
            )));
        }

        $liveform->add_notice(h($refund_done_text) . (($refund_told !== null) && $refund_told['mailed'] ? ' ' . lang('The buyer was told by e-mail.') : ''));
        if ($refund_told_warning !== '') {
            $liveform->add_warning(h($refund_told_warning));
        }
        if ($refund_short_text !== '') {
            $liveform->add_warning(h($refund_short_text));
        }
        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));

    // if the operator recorded that the bank transfer for this order arrived
    } elseif ($liveform->get_field_value('submit_mark_paid') == 'paid') {

        $order_id = $id;

        $paid_row = db_item("SELECT * FROM orders WHERE id = '" . e($order_id) . "'");

        if (!$paid_row) {
            output_error(lang('Order not found.'));
        }

        // Only an order that is still waiting: a charged card, a cancelled order
        // or one already marked paid has nothing to record, and refusing keeps
        // paid_at meaning what it says.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payment_received.php');

        if (!pg_order_payment_received_offered($paid_row)) {
            $liveform->mark_error('_error', lang('This order is not awaiting payment.'));
            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        // The payment the page asked about, never another one the order waits
        // for by now: a page left open while somebody recorded the gift
        // cards' part would record the order's own payment.
        $paid_part = (string) $liveform->get_field_value('payment_part');
        $paid_refusal = pg_order_payment_shown_refusal($paid_row, $paid_part);

        // The helper clears the part the gift cards left unpaid, writes
        // paid_at and the activity log entries; it is a no-op when another
        // path recorded the payment in the meantime.
        $paid_total = (string) $liveform->get_field_value('payment_total');

        if (($paid_refusal === '') && ($paid_total !== '') && ((int) $paid_total !== (int) $paid_row['total'])) {
            $paid_refusal = lang('The total of this order changed since the page was opened, so nothing was recorded. Compare it with what arrived, then record the payment again.');
        }

        if ($paid_refusal === '') {
            $paid_refusal = pg_order_shared_invoice_refusal($order_id, ((int) $user['role'] < 3) || !empty($user['manage_erp']));
        }

        if (($paid_refusal === '') && pg_order_record_payment($order_id, (int) (isset($user['id']) ? $user['id'] : 0), pg_order_record_payment_plan($paid_row), ($paid_total === '') ? null : (int) $paid_total)) {
            pg_audit_record('update', 'orders', $order_id, $audit_before);
        } elseif ($paid_refusal === '') {
            // Somebody recorded it since the read above; the order may wait
            // for its other payment now.
            $paid_row = db_item("SELECT * FROM orders WHERE id = '" . e($order_id) . "'");
            $paid_refusal = ($paid_row && pg_order_awaiting_payment($paid_row)) ? pg_order_payment_shown_text() : '';
        }

        if ($paid_refusal !== '') {
            $liveform->mark_error('_error', h($paid_refusal));
            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        $liveform->add_notice(lang('Payment recorded.'));
        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));

    // if the operator took back a payment recorded by mistake
    } elseif ($liveform->get_field_value('submit_undo_paid') == 'undo') {

        $order_id = $id;

        $paid_row = db_item("SELECT * FROM orders WHERE id = '" . e($order_id) . "'");

        if (!$paid_row) {
            output_error(lang('Order not found.'));
        }

        $undo_refusal = pg_order_payment_undo_refusal($paid_row, pg_order_has_return($order_id));

        // A press the page no longer offers: another tab, an order cancelled
        // or refunded since it was opened.
        if ($undo_refusal !== '') {
            $liveform->mark_error('_error', $undo_refusal);
        } elseif (pg_order_unmark_paid($order_id, (int) (isset($user['id']) ? $user['id'] : 0))) {
            pg_audit_record('update', 'orders', $order_id, $audit_before);
            $liveform->add_notice(lang('The payment was taken back. The order waits for its payment again.'));
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
            pg_order_group_left_tell($liveform, (int) $order_id);
        } else {
            // Somebody changed the order between the check and the write: the
            // order as it stands now gives the reason.
            $paid_row = db_item("SELECT * FROM orders WHERE id = '" . e($order_id) . "'");
            $undo_refusal = $paid_row ? pg_order_payment_undo_refusal($paid_row, pg_order_has_return($order_id)) : lang('Order not found.');
            $liveform->mark_error('_error', ($undo_refusal !== '') ? $undo_refusal : lang('This order has no bank transfer recorded as received.'));
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));

    // if the operator takes the buyer out of a contact group the order joined
    } elseif ((int) $liveform->get_field_value('submit_leave_group') > 0) {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
        $leave_refusal = pg_order_group_left_take_out($user, (array) db_item("SELECT * FROM orders WHERE id = '" . e($id) . "'") + array('id' => (int) $id), (int) $liveform->get_field_value('submit_leave_group'));

        if ($leave_refusal !== '') {
            $liveform->mark_error('_error', h($leave_refusal));
        } else {
            $liveform->add_notice(lang('The buyer was taken out of the contact group.'));
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));

    // if goods of the order are sent again
    } elseif ($liveform->get_field_value('submit_send_again') == 'send') {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_send_again_make.php');

        $order_id = $id;
        $send_again = pg_order_send_again_make(db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'"), $_POST);

        foreach ($send_again['errors'] as $send_again_field => $send_again_error) {
            $liveform->mark_error($send_again_field, h($send_again_error));
        }

        if (!$send_again['errors']) {
            $liveform->remove_form();
            $order_id = $send_again['order_id'] ?: $send_again['before'];
            $liveform->add_notice(($send_again['order_id'] < 1)
                ? lang('The goods had already been sent again: this is the order that was made. No other was made.')
                : (lang('The goods are sent again with this order.') . ' ' . ($send_again['mailed'] ? lang('The customer is told by e-mail.') : lang('The customer was not told: no e-mail could be sent.'))));

            if ($send_again['short']) {
                $liveform->add_warning(h(lang(array('string' => 'Stock does not cover this order: {var:1}.', 'vars' => array(implode(', ', array_map(function ($product) {
                    return $product['name'] . ' (' . lang(array('string' => 'In stock: {var:1}', 'vars' => array($product['stock']))) . ')';
                }, $send_again['short'])))))));
            }
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . ($order_id ?: $id) . '&send_to=' . urlencode(is_scalar($_POST['send_to'] ?? null) ? (string) $_POST['send_to'] : ''));

    // if the operator sends the gift cards of an order that is not paid yet
    } elseif ($liveform->get_field_value('submit_send_gift_cards') == 'send') {

        $order_id = $id;

        // None waits any more: another tab, the payment, or a cancelled order.
        if (pg_order_gift_cards_send($order_id, (int) (isset($user['id']) ? $user['id'] : 0), USER_USERNAME) > 0) {
            $liveform->add_notice(lang('The gift cards were sent.'));
        } else {
            $liveform->mark_error('_error', lang('This order has no gift card that waits to be sent.'));
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));

    // if the operator confirmed that they processed the refund themselves
    } elseif ($liveform->get_field_value('submit_mark_refunded') == 'refunded') {

        // The refund happens in the payment provider's dashboard, outside this
        // software. Nothing here can observe it, so the operator says so and
        // this records the statement — that is the honest limit of what the
        // panel can know, and it is what lets the pending-refund queue drain.
        $order_id = $id;

        if (!pg_schema_has('orders', 'refund_status')) {
            output_error(lang('The refund columns do not exist yet. Please run the software upgrade to create them.'));
        }

        $refund_row = db_item("SELECT id, order_number, refund_status" . (pg_order_charged_ready() ? ', charged_currency' : '') . " FROM orders WHERE id = '" . e($order_id) . "'");

        if (!$refund_row) {
            output_error(lang('Order not found.'));
        }

        // The amount the dialog showed: when the order owes another one by
        // now, nothing is recorded. A page without the field showed none.
        $refund_shown = $liveform->get_field_value('refund_owed_was');
        $refund_shown = is_numeric($refund_shown) ? (int) $refund_shown : -1;

        // Part of the money pays another invoice by now: nothing was given or
        // recorded, and the screen asks once more.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
        $refund_by_credit = ($liveform->get_field_value('refund_as') == 'credit');
        $refund_ask = function ($refused) use ($liveform, $order_id, $refund_by_credit) {
            pg_refund_elsewhere_keep('view_order.php', $order_id, $_POST, $refused['elsewhere'], array(
                'title'  => $refund_by_credit ? lang('Refund as store credit all the same?') : lang('Record the refund all the same?'),
                'button' => $refund_by_credit ? lang('Refund as store credit') : lang('Record the refund'),
            ));
            $liveform->add_warning(h($refused['error']) . ' ' . h(lang('Nothing has been recorded yet.')));
            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        };

        // What the order owes given as store credit: the card, the refund
        // record and the customer's mail (pg_credit_refund_cancelled_order()).
        // The dialog sends no reference with it; one that comes all the same
        // is refused before anything is given.
        if ($refund_by_credit) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_processed.php');
            $refund_reference_refusal = pg_order_refund_credit_reference_refusal($liveform->get_field_value('refund_reference'));

            if ($refund_reference_refusal !== '') {
                $liveform->mark_error('_error', h($refund_reference_refusal));
                go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
            }

            $refund_credit = pg_credit_refund_cancelled_order($order_id, (int) (isset($user['id']) ? $user['id'] : 0), $refund_shown, pg_refund_elsewhere_posted($_POST));

            if (($refund_credit['code'] ?? '') === 'money_elsewhere') {
                $refund_ask($refund_credit);
            }

            if (!$refund_credit['ok']) {
                $liveform->mark_error('_error', h($refund_credit['error']));
                go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
            }

            pg_audit_record('refund', 'orders', $order_id, $audit_before);

            $liveform->add_notice(h($refund_credit['mailed']
                ? lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}. The customer was told by e-mail.', 'vars' => array(pg_return_money_text($refund_credit['amount'], $refund_row), pg_return_money_text($refund_credit['credit']))))
                : lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}, but the e-mail to the customer could not be sent.', 'vars' => array(pg_return_money_text($refund_credit['amount'], $refund_row), pg_return_money_text($refund_credit['credit']))))));

            // Store credit whose receipt is not tied to the order is still on
            // the customer's account; whoever sees the documents card is told.
            if (defined('ERP_ENABLED') && ERP_ENABLED && (((int) $user['role'] < 3) || !empty($user['manage_erp']))) {
                require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
                require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
                $refund_untied = erp_order_credit_message($order_id);

                if ($refund_untied !== '') {
                    $liveform->add_warning(h($refund_untied));
                }
            }

            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        // The one writer of the record, the Site API's too.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_processed.php');
        $refund_marked = pg_order_refund_mark_processed($order_id, $liveform->get_field_value('refund_reference'), $refund_shown, pg_refund_elsewhere_posted($_POST));

        if ($refund_marked['code'] === 'money_elsewhere') {
            $refund_ask($refund_marked);
        }

        if (!$refund_marked['ok']) {
            $liveform->mark_error('_error', h($refund_marked['error']));
            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        pg_audit_record('update', 'orders', $order_id, $audit_before);

        $liveform->add_notice(lang('The refund has been marked as processed.'));
        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));

    // if the user selected to restore a cancelled order back to complete
    } elseif ($liveform->get_field_value('submit_restore_order') == 'restore') {

        $order_id = $id;

        $order_status = db_value("SELECT status FROM orders WHERE id = '" . e($order_id) . "'");

        if ($order_status != 'cancelled') {
            $liveform->mark_error('_error', lang('Only cancelled orders can be restored.'));
            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        // Status, the cancellation bookkeeping, an unfinished refund flag and
        // the gift cards the cancellation expired: one path with the external
        // API's status change (pg_order_restore_cancelled()). False when
        // another request restored the order in the meantime, when its
        // money went back in full ($restore_refusal 'refunded'), or when a
        // cancellation or a restore under way did not end in time ('busy').
        $restore_refusal = '';
        $restore_found = array();
        if (!pg_order_restore_cancelled($order_id, 'complete', $restore_refusal, $restore_found)) {
            $restore_answers = array('refunded' => pg_order_restore_refused_text($order_id), 'busy' => pg_order_cancel_busy_message(), 'refund_unclear' => pg_order_restore_unclear_message());
            $liveform->mark_error('_error', h($restore_answers[$restore_refusal] ?? lang('Only cancelled orders can be restored.')));
            go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));
        }

        pg_audit_record('restore', 'orders', $order_id, $audit_before);

        // The move back is a status change like any other: announced with the
        // shape the API and the workspace give order.status_changed.
        pg_announce('order.status_changed', array(
            'id'           => (int) $order_id,
            'order_number' => db_value("SELECT order_number FROM orders WHERE id = '" . e($order_id) . "'"),
            'status'       => 'complete',
            'previous'     => 'cancelled',
        ));

        $liveform->add_notice(lang('The order has been restored to complete.'));

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_said.php');
        foreach (pg_order_restore_sentences($order_id, $restore_found, true, $user) as $restored_said) {
            if ($restored_said['warning']) {
                $liveform->add_warning($restored_said['html']);
            } else {
                $liveform->add_notice($restored_said['html']);
            }
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));

    // "Mark as shipped" on a shipment card: that one address gets what "Mark
    // Shipped Selected" writes (today's ship date, every line shipped, the
    // customer's shipping e-mail) with the tracking numbers typed on the
    // card, through update_order(); a shipped quantity typed beside a line is
    // sent as typed. The order opens again with a notice and
    // the saved values; nothing else typed on the screen is written.
    } elseif ((string) $liveform->get_field_value('submit_mark_shipped') !== '') {

        $order_id = $id;
        $ship_to_id = (int) $liveform->get_field_value('submit_mark_shipped');
        $back = URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode($liveform->get_field_value('send_to'));

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
        require_once(dirname(__FILE__) . '/update_order.php');

        // One mark of an order at a time: a second person's press waits here
        // and then reads what the first one wrote.
        if (!pg_order_ship_mark_lock($order_id)) {
            $liveform->mark_error('_error', h(lang('The order could not be marked shipped.')));
            go($back);
        }

        // Read again: the screen may be older than a mark or a cancel made
        // elsewhere since.
        $ship_mark = pg_order_ship_mark_read($order_id, $ship_to_id);

        // The rest of a pack closed short is marked only from a screen that
        // showed its box as sent: a second press for the same box, or another
        // person's, would mail the customer again.
        if (!is_array($ship_mark) || !$ship_mark['offered']
            || ($ship_mark['rest'] && !pg_order_ship_mark_seen($ship_mark['items'], $_POST))) {
            $liveform->mark_error('_error', h(pg_order_ship_mark_refused_text($ship_mark)));
            go($back);
        }

        // An address sent in part stays offered: a second press from a screen
        // opened before the first one would write over its quantities and
        // tell the customer again. The order opens with what is stored.
        if (pg_order_opened_shipped_older($_POST, $ship_mark['items'])) {
            pg_order_ship_mark_unlock($order_id);
            $liveform->remove_form();
            $liveform->mark_error('_error', h(lang('This shipment can no longer be marked shipped.')));
            go($back);
        }

        // The numbers typed on the card with the carriers chosen in their
        // selects, as Save sends them: a parcel recorded since the screen was
        // opened stays.
        $ship_mark_tracking = pg_order_opened_tracking_request($_POST, $ship_to_id, pg_shipment_rows($ship_to_id));

        // A shipped quantity typed beside a line is what goes today; a line
        // nobody touched goes in full, or as far as the shop holds it.
        $ship_mark_typed = pg_order_opened_shipped_request($_POST, $ship_mark['items']);

        if ($ship_mark_typed['error'] !== '') {
            pg_order_ship_mark_unlock($order_id);
            $liveform->mark_error($ship_mark_typed['field'], $ship_mark_typed['error']);
            go($back);
        }

        $ship_mark_request = pg_order_ship_mark_request(
            $ship_mark['recipient'],
            $ship_mark['items'],
            date('Y-m-d'),
            $ship_mark_tracking['tracking_numbers'] ?? array(),
            $ship_mark_typed['items']);

        if (isset($ship_mark_request['tracking_numbers'], $ship_mark_tracking['tracking_numbers_shown'])) {
            $ship_mark_request['tracking_numbers_shown'] = $ship_mark_tracking['tracking_numbers_shown'];
        }

        $response = update_order(array('order' => array('id' => $order_id, 'recipients' => array($ship_mark_request))));
        pg_order_ship_mark_unlock($order_id);

        if (!is_array($response) || (($response['status'] ?? '') !== 'success')) {
            $liveform->mark_error('_error', h(is_array($response) ? (string) ($response['message'] ?? '') : lang('The order could not be marked shipped.')));
            go($back);
        }

        // The saved values are drawn, not what was posted.
        $liveform->remove_form();
        $ship_mark_waits = pg_units_waiting_text(pg_units_waiting($ship_mark_request['items']));
        $liveform->add_notice(lang('The shipment has been marked shipped.') . (($ship_mark_waits !== '') ? ' ' . h($ship_mark_waits) : ''));
        go($back);

    // "Mark as delivered" on a shipment card: nothing more will be sent to
    // that address (pg_delivery_told_mark()).
    } elseif ((string) $liveform->get_field_value('submit_mark_delivered') !== '') {

        $ship_to_id = (int) $liveform->get_field_value('submit_mark_delivered');

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');

        if (pg_delivery_told_mark($id, $ship_to_id)) {
            $liveform->remove_form();
            $liveform->add_notice(lang('The address has been marked as delivered.'));
        } else {
            $liveform->mark_error('_error', h(lang('This address can no longer be marked as delivered.')));
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $id . '&send_to=' . urlencode($liveform->get_field_value('send_to')));

    // if the user selected to delete this order, then delete it
    } elseif ($liveform->get_field_value('submit_delete') == 'Delete') {

        $order['id'] = $id;
        // The question's switch; the default when it drew none.
        $order['put_stock_back'] = pg_order_cancel_stock_asked($_POST['put_stock_back_delete_shown'] ?? '', $_POST['put_stock_back_delete'] ?? '');

        require_once(dirname(__FILE__) . '/delete_order.php');

        $response = delete_order(array('order' => $order));

        if ($response['status'] == 'error') {
            output_error(h($response['message']));
        }
        
        // An order opened without send_to (Create Order, the notification
        // bell, the dashboard, Ctrl+K) goes back to All Orders, never to the
        // site's front page.
        $target = pg_safe_redirect_path($liveform->get_field_value('send_to'), PATH . SOFTWARE_DIRECTORY . '/view_orders.php');

        // if the user is going to be sent to the view orders screen, then prepare notice
        if (basename((string) parse_url($target, PHP_URL_PATH)) === 'view_orders.php') {
            $liveform_view_orders = new liveform('view_orders');
            $liveform_view_orders->add_notice(lang('The order has been deleted.'));
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_delete_stock.php');
            $delete_stock = pg_order_delete_stock_texts($response['stock_put_back'], $response['stock_put_back_notes']);
            if ($response['payment_note'] !== '') {
                $liveform_view_orders->add_warning(h($response['payment_note']));
            }
            if ($delete_stock['notice'] !== '') {
                $liveform_view_orders->add_notice(h($delete_stock['notice']));
            }
            foreach ($delete_stock['warnings'] as $delete_stock_warning) {
                $liveform_view_orders->add_warning($delete_stock_warning);
            }
        }

        header('Location: ' . URL_SCHEME . HOSTNAME . $target);
        
    // else the user selected to save the order
    } else {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
        require_once(dirname(__FILE__) . '/update_order.php');

        $order = array('id' => $id);
        $back = URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $id . '&send_to=' . urlencode($liveform->get_field_value('send_to'));

        // Only what was changed on the screen goes to update_order(): a
        // parcel, date or shipped quantity recorded since it was opened stays.
        $read_save = function () use ($id) {

            $save = array('recipients' => array(), 'field' => '', 'error' => '');

            foreach ((array) db_items("SELECT id, ship_date, delivery_date FROM ship_tos WHERE order_id = '" . $id . "'") as $recipient) {

                $part = pg_order_opened_save_request(
                    $_POST,
                    $recipient,
                    pg_shipment_rows($recipient['id']),
                    db_items(
                        "SELECT id, quantity, shipped_quantity, show_shipped_quantity
                        FROM order_items
                        WHERE ship_to_id = '" . e($recipient['id']) . "'"),
                    DATE_FORMAT == 'month_day');

                if ($part['error'] !== '') {
                    return array('field' => $part['field'], 'error' => $part['error']) + $save;
                }

                $save['recipients'][] = $part['request'];
            }

            return $save;
        };

        $save = $read_save();

        // An import, the API and "Mark as shipped" read, write and mail an
        // order's parcels under one lock. A save that writes any of that waits
        // for it and compares again with what they left; one that writes
        // nothing does not wait.
        $save_locked = ($save['error'] === '') && pg_order_ship_request_writes($save['recipients']);

        if ($save_locked) {

            if (!pg_order_ship_mark_lock($id)) {
                $liveform->mark_error('_error', h(pg_order_ship_mark_busy_text()));
                go($back);
            }

            $save = $read_save();
        }

        // Refused here, on its own box, before anything is saved.
        if ($save['error'] !== '') {
            if ($save_locked) {
                pg_order_ship_mark_unlock($id);
            }

            $liveform->mark_error($save['field'], $save['error']);
            go($back);
        }

        $order['recipients'] = $save['recipients'];

        $response = update_order(array('order' => $order));

        // The mails are queued: the next shipment of the order may start.
        if ($save_locked) {
            pg_order_ship_mark_unlock($id);
        }

        // A refused save (a cancelled order, a shipped quantity out of
        // range) comes back to the screen with what was typed.
        if ($response['status'] == 'error') {
            $liveform->mark_error('_error', h($response['message']));
            go($back);
        }
        
        // An order opened without send_to (Create Order, the notification
        // bell, the dashboard, Ctrl+K) goes back to All Orders, never to the
        // site's front page.
        $target = pg_safe_redirect_path($liveform->get_field_value('send_to'), PATH . SOFTWARE_DIRECTORY . '/view_orders.php');

        // if the user is going to be sent to the view orders screen, then prepare notice
        if (basename((string) parse_url($target, PHP_URL_PATH)) === 'view_orders.php') {
            $liveform_view_orders = new liveform('view_orders');
            $save_added = pg_units_left_saved_text($response['units_added']);
            $liveform_view_orders->add_notice(lang('The order has been saved.') . (($save_added !== '') ? ' ' . h($save_added) : ''));
        }
        
        header('Location: ' . URL_SCHEME . HOSTNAME . $target);
    }
    
    $liveform->remove_form();
    exit();
}