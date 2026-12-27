<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the order view's and the my account widget's
// lists (widgets_lists.php), so a designer draws an order's parts and a
// member's orders from elements of their own instead of server-built
// blocks:
//
//   order.shipments  the order's recipients (ship_tos), one row each;
//   order.items      the order's items, or one recipient's;
//   order.parcels    the tracking numbers, or one recipient's;
//   order.steps      the order's steps (created, paid, shipped, delivered,
//                    cancelled), what the order timeline part draws;
//   order.offers     the offers applied to the order, as its receipt names
//                    them;
//   order.proofs     the proofs of the order's lines, a row a version, what
//                    the proofs part draws;
//   order.item_forms       an item's product form blocks (one per quantity
//                          or one), keyed by ^^__item_id^^;
//   order.item_form_fields a form block's fields and answers, keyed by
//                          ^^__form_key^^;
//   order.item_gift_cards  an item's gift cards, keyed by ^^__item_id^^:
//                          what the item form and gift card parts draw;
//   order.returns    the order's return requests, what the returns part
//                    draws;
//   order.return_lines     a return's products, keyed by ^^__return_id^^;
//   order.return_deliveries the deliveries a return may still be asked
//                    for, one request form each (the return form part);
//   order.return_delivery_lines a delivery's products with what may go
//                    back, keyed by ^^__return_delivery_id^^;
//   account.upcoming_bookings, account.past_bookings
//                    the signed-in member's bookings, the bookings
//                    section's two parts;
//   account.orders   the signed-in member's orders, what the my account
//                    widget's order history section draws;
//   account.subscriptions the member's subscriptions with their action
//                    forms, the subscriptions section;
//   account.store_credit the member's store credit cards, and
//   account.store_credit_uses each card's orders, keyed by
//                    ^^__credit_id^^: the store credit section's cards;
//   account.tickets  the member's orders that hold event tickets, the
//                    tickets section (widgets_event_tickets.php);
//   account.requests the member's support requests, the requests section
//                    (widgets_support_requests.php);
//   account.referrals the member's referrals, the referral section's rows
//                    (widgets_referral.php);
//   account.volunteering the member's coming volunteer shifts, the
//                    volunteering section's next shifts (widgets_volunteering.php);
//   account.volunteer_programmes the member's volunteer programmes, the
//                    volunteering section's cards, and, keyed by
//                    ^^__volunteer_id^^, account.volunteer_shifts,
//   account.volunteer_offers and account.volunteer_documents: a card's
//                    next shifts, shifts for the member and documents.
//
// The order lists read ^^__ship_to_key^^: 0 outside a shipments list (the
// static value: the whole order), the recipient's id inside one, so an items
// or parcels list there lists that recipient's. Shipments, steps and offers
// have rows under 0 only. The item lists read the item they stand in (the item
// loop's row, or an items list's). The account list reads ^^account_id^^.
//
// The row tokens carry the names the widgets already fill (an item row the
// main loop's ^^__item_name^^, a recipient row ^^__shipping_name^^, a parcel
// ^^__tracking_code^^): inside a list a token is the row's. The renderers
// publish the rows (_render_system_widget_order_view(),
// _render_system_widget_my_account()), the order receipt e-mail included.
//
// Loaded by functions.php through require_once, never on its own.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The order and account sources, in pg_sw_list_sources()'s shape.
function pg_sw_list_order_sources()
{
    return array(
        'order.shipments' => array(
            'family'       => 'order',
            'key'          => '__ship_to_key',
            'label'        => lang('Recipients of the order'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array_merge(array(
                array('__ship_to_key', lang('Recipient in the order')),
                array('__shipping_name', lang('Recipient Full Name')),
                array('__shipping_first_name', lang('Recipient First Name')),
                array('__shipping_last_name', lang('Recipient Last Name')),
                array('__shipping_company', lang('Company')),
                array('__shipping_phone', lang('Phone')),
                array('__shipping_address_1', lang('Address line 1')),
                array('__shipping_address_2', lang('Address line 2')),
                array('__shipping_city', lang('City')),
                array('__shipping_state', lang('State / Province')),
                array('__shipping_zip', lang('Zip Code')),
                array('__shipping_country', lang('Country')),
                array('__shipping_full_address', lang('Full address (single line)')),
                array('__shipping_method', lang('Shipping method / carrier')),
                array('__arrival_date', lang('Estimated delivery date')),
                array('__ship_to_item_count', lang('Number of items')),
            ), pg_sw_list_order_entity_tokens('ship_to')),
        ),
        'order.items' => array(
            'family'       => 'order',
            'key'          => '__ship_to_key',
            'label'        => lang('Items of the order'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array_merge(array(
                array('__item_id', lang('Row ID (order_items.id)')),
                array('__item_name', lang('Product name (products.name)')),
                array('__item_number', lang('Stock code (SKU)')),
                array('__item_short_description', lang('Short description (display name)')),
                array('__item_summary', lang('Description summary (one line, plain text)')),
                array('__item_qty', lang('Quantity')),
                array('__item_price', lang('Unit price')),
                array('__item_original_price', lang('Original unit price (when discounted, to be struck through)')),
                array('__item_total', lang('Row total')),
                array('__item_image', lang('Image URL')),
                array('__item_image_alt', lang('Image alt text')),
                array('__item_url', lang('Product detail page URL')),
                array('__item_ship_to', lang('This item\'s shipping address')),
                array('__item_contents', lang('Contents of the bundle as it was sold')),
                array('__item_booking', lang('The booking a deposit holds')),
                array('__item_has_form_data', lang('Has product form answers (1 or empty)')),
                array('__item_has_gift_card', lang('Has gift cards (1 or empty)')),
            ), pg_sw_list_order_entity_tokens('order_line'), pg_sw_list_order_entity_tokens('product')),
        ),
        'order.parcels' => array(
            'family'       => 'order',
            'key'          => '__ship_to_key',
            'label'        => lang('Parcels of the order'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__tracking_code', lang('Shipment tracking number')),
                array('__tracking_link', lang('Shipment tracking link (carrier deep link)')),
                array('__tracking_company_name', lang('Carrier name')),
            ),
        ),
        'order.steps' => array(
            'family'       => 'order',
            'key'          => '__ship_to_key',
            'label'        => lang('Steps of the order'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__step_label', lang('Step')),
                array('__step_date', lang('Date')),
                array('__step_kind', lang('Kind of step (created, paid, shipped, delivered, cancelled)')),
                array('__step_note', lang('Note (the reason of a cancellation)')),
                array('__step_is_estimate', lang('Estimated (1 or empty)')),
            ),
        ),
        'order.offers' => array(
            'family'       => 'order',
            'key'          => '__ship_to_key',
            'label'        => lang('Offers applied to the order'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__offer_code', lang('Offer code')),
                array('__offer_text', lang('Offer text')),
            ),
        ),
        'order.proofs' => array(
            'family'       => 'order',
            'key'          => '__ship_to_key',
            'label'        => lang('Proofs of the order'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__proof_id', lang('Proof version ID')),
                array('__proof_product', lang('Product name')),
                array('__proof_version', lang('Number of the version, empty while none was sent')),
                array('__proof_version_label', lang('Version (Version 2)')),
                array('__proof_sent', lang('Date sent')),
                array('__proof_newest', lang('The newest version of its item (1 or empty)')),
                array('__proof_status', lang('Status code (to_send, sent, changes, approved, replaced)')),
                array('__proof_status_label', lang('Status')),
                array('__proof_file_name', lang('File name')),
                array('__proof_file_url', lang('File address')),
                array('__proof_file_gone', lang('Text for a file that is no longer there')),
                array('__proof_note', lang('Note from the shop')),
                array('__proof_note_html', lang('Note from the shop (HTML)')),
                array('__proof_answer', lang('Who answered and when')),
                array('__proof_answer_note', lang('The buyer\'s words')),
                array('__proof_answer_note_html', lang('The buyer\'s words (HTML)')),
                array('__proof_page_url', lang('Address of the page that shows and answers the proof')),
                array('__proof_page_label', lang('Label of the button to that page')),
            ),
        ),
        'order.item_forms' => array(
            'family'       => 'order',
            'key'          => '__item_id',
            'label'        => lang('Product forms of the item'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__form_key', lang('Form in the order')),
                array('__form_name', lang('Form name')),
                array('__form_number', lang('Number of the form')),
                array('__form_count', lang('Number of forms')),
                array('__form_has_legend', lang('Has a heading (1 or empty)')),
            ),
        ),
        'order.item_form_fields' => array(
            'family'       => 'order',
            'key'          => '__form_key',
            'label'        => lang('Fields of the product form'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__field_label', lang('Label')),
                array('__field_value_html', lang('Answer (HTML)')),
                array('__field_info_html', lang('Information (HTML)')),
                array('__field_is_info', lang('Information field (1 or empty)')),
            ),
        ),
        'order.item_gift_cards' => array(
            'family'       => 'order',
            'key'          => '__item_id',
            'label'        => lang('Gift cards of the item'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__gift_card_number', lang('Number of the gift card')),
                array('__gift_card_count', lang('Number of gift cards')),
                array('__gift_card_amount', lang('Amount')),
                array('__gift_card_email', lang('Recipient Email')),
                array('__gift_card_from_name', lang('Your Name')),
                array('__gift_card_message_html', lang('Message (HTML)')),
                array('__gift_card_delivery', lang('Delivery Date')),
            ),
        ),
        'order.returns' => array(
            'family'       => 'order',
            'key'          => '__ship_to_key',
            'label'        => lang('Return requests of the order'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__return_id', lang('Return request ID')),
                array('__return_title', lang('Heading (Return request #12)')),
                array('__return_asked', lang('Date asked (Asked on …)')),
                array('__return_status', lang('Status code (requested, approved, rejected, shipped, received, refunded, closed)')),
                array('__return_status_label', lang('Status')),
                array('__return_has_lines', lang('Has products (1 or empty)')),
                array('__return_reason', lang('Reason')),
                array('__return_customer_note', lang('Your note')),
                array('__return_customer_note_html', lang('Your note (HTML)')),
                array('__return_decision_note', lang('Note from the shop')),
                array('__return_decision_note_html', lang('Note from the shop (HTML)')),
                array('__return_how', lang('How to send the goods back')),
                array('__return_code', lang('Return code')),
                array('__return_tracking_number', lang('Tracking number')),
                array('__return_exchanged', lang('The return was exchanged (1 or empty)')),
                array('__return_exchange_html', lang('What the return was exchanged for (HTML)')),
                array('__return_refund_deadline', lang('Refund due by')),
                array('__return_actions_html', lang('The customer\'s moves: sent, withdraw (HTML)')),
                array('__return_can_mark_sent', lang('The customer may say the parcel is sent (1 or empty)')),
                array('__return_can_withdraw', lang('The customer may withdraw the request (1 or empty)')),
                array('__return_label_url', lang('Return label download URL')),
                array('__return_has_label', lang('Has a return label to download (1 or empty)')),
            ),
        ),
        'order.return_lines' => array(
            'family'       => 'order',
            'key'          => '__return_id',
            'label'        => lang('Products of the return request'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__return_line_name', lang('Product name')),
                array('__return_line_qty', lang('Quantity')),
            ),
        ),
        // The return request form part (pg_sw_part_order_return_form()):
        // one form per delivery a return may still be asked for, whose
        // controls are the system's (pg_sw_order_return_form_wire()).
        'order.return_deliveries' => array(
            'family'       => 'order',
            'key'          => '__ship_to_key',
            'label'        => lang('Deliveries a return may be asked for'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__return_delivery_id', lang('Recipient ID')),
                array('__return_delivery_label', lang('Recipient')),
                array('__return_delivery_several', lang('The order has several deliveries (1 or empty)')),
                array('__return_delivery_deadline', lang('Return requests accepted until')),
                array('__return_delivery_shipping', lang('Who pays for sending the goods back')),
                array('__return_reason_options_html', lang('Choices of the reason (HTML)')),
                array('__return_delivery_note', lang('Note entered')),
            ),
        ),
        'order.return_delivery_lines' => array(
            'family'       => 'order',
            'key'          => '__return_delivery_id',
            'label'        => lang('Products of the delivery'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__return_item_id', lang('Order item ID')),
                array('__return_item_name', lang('Product name')),
                array('__return_item_ordered', lang('Ordered')),
                array('__return_item_left', lang('How many may go back')),
                array('__return_item_gift_card', lang('Gift card (1 or empty)')),
                array('__return_item_none', lang('Why nothing may go back')),
                array('__return_item_qty_label', lang('Label of the quantity box')),
                array('__return_item_qty', lang('Quantity entered')),
                array('__return_item_qty_invalid', lang('Error class of the quantity box')),
                array('__return_item_pieces_html', lang('Pieces to tick, and money back or another size or colour (HTML)')),
            ),
        ),
        'account.orders' => array(
            'family'       => 'account',
            'key'          => 'account_id',
            'label'        => lang('Orders of the member'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__order_id', lang('Order ID (numeric)')),
                array('__order_no', lang('Order number')),
                array('__order_date', lang('Order date')),
                array('__order_total', lang('Grand total')),
                array('__order_status', lang('Status (raw text)')),
                array('__order_is_cancelled', lang('Cancelled (1 or empty)')),
                array('__order_url', lang('Order detail URL')),
            ),
        ),
        // The member's bookings (the bookings section's two parts,
        // pg_booking_customer_view_rows()): upcoming ones with their manage
        // page, then past ones.
        'account.upcoming_bookings' => array(
            'family'       => 'account',
            'key'          => 'account_id',
            'label'        => lang('Upcoming bookings of the member'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__booking_id', lang('Booking ID')),
                array('__booking_service', (lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service'))),
                array('__booking_status', lang('Status (raw text)')),
                array('__booking_status_label', lang('Status')),
                array('__booking_tone', lang('Status colour (warning, success or secondary)')),
                array('__booking_details', lang('Date, time, staff and deposit')),
                array('__booking_manage_url', lang('Manage booking URL')),
                array('__booking_manage_label', lang('Manage button label')),
                array('__booking_ics_url', lang('Add to calendar URL')),
            ),
        ),
        'account.past_bookings' => array(
            'family'       => 'account',
            'key'          => 'account_id',
            'label'        => lang('Past bookings of the member'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__booking_id', lang('Booking ID')),
                array('__booking_service', (lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service'))),
                array('__booking_status', lang('Status (raw text)')),
                array('__booking_status_label', lang('Status')),
                array('__booking_tone', lang('Status colour (warning, success or secondary)')),
                array('__booking_details', lang('Date, time, staff and deposit')),
                array('__booking_manage_url', lang('Manage booking URL')),
                array('__booking_manage_label', lang('Manage button label')),
                array('__booking_ics_url', lang('Add to calendar URL')),
            ),
        ),
        // The member's subscriptions (pg_subscription_customer_view_rows()),
        // those that can still charge first; the action forms are the section's own, with the
        // form token.
        'account.subscriptions' => array(
            'family'       => 'account',
            'key'          => 'account_id',
            'label'        => lang('Subscriptions of the member'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__subscription_id', lang('Subscription ID')),
                array('__subscription_product', lang('Product')),
                array('__subscription_amount', lang('Amount')),
                array('__subscription_status', lang('Status (raw text)')),
                array('__subscription_status_label', lang('Status')),
                array('__subscription_tone', lang('Status colour (warning, success or secondary)')),
                array('__subscription_next', lang('Next charge or the last day')),
                array('__subscription_price', lang('Price change notice')),
                array('__subscription_card', lang('Card')),
                array('__subscription_event', lang('Last event')),
                array('__subscription_address', lang('Delivery address')),
                array('__subscription_address_note', lang('Why the delivery address is not the chosen one')),
                array('__subscription_confirm_url', lang('Payment confirmation URL')),
                array('__subscription_actions_html', lang('Pause, resume, cancel and card update forms (HTML)')),
                array('__subscription_has_actions', lang('Offers an action (yes/no)')),
            ),
        ),
        // The member's store credit cards (pg_credit_account_view()), newest
        // first, and the orders that spent each.
        'account.store_credit' => array(
            'family'       => 'account',
            'key'          => 'account_id',
            'label'        => lang('Store credit of the member'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__credit_id', lang('Card ID')),
                array('__credit_kind_label', lang('Source')),
                array('__credit_reason', lang('Reason')),
                array('__credit_state', lang('State (raw text)')),
                array('__credit_state_label', lang('Status')),
                array('__credit_tone', lang('State colour (success, secondary or warning)')),
                array('__credit_balance', lang('Balance')),
                array('__credit_amount', lang('Amount')),
                array('__credit_last_day', lang('Last day')),
                array('__credit_has_uses', lang('Spent on an order (yes/no)')),
            ),
        ),
        'account.store_credit_uses' => array(
            'family'       => 'account',
            'key'          => '__credit_id',
            'label'        => lang('Orders that spent the card'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__credit_use_order_no', lang('Order number')),
                array('__credit_use_order_url', lang('Order detail URL')),
                array('__credit_use_date', lang('Order date')),
                array('__credit_use_amount', lang('Amount spent')),
            ),
        ),
        // The member's orders that hold event tickets
        // (pg_event_tickets_account_view()), newest first, each with its
        // signed tickets page link.
        'account.tickets' => array(
            'family'       => 'account',
            'key'          => 'account_id',
            'label'        => lang('Tickets of the member'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__tickets_order_no', lang('Order number')),
                array('__tickets_order_date', lang('Order date')),
                array('__tickets_events', lang('Events and products')),
                array('__tickets_count', lang('Number of tickets')),
                array('__tickets_count_label', lang('Number of tickets (words)')),
                array('__tickets_valid', lang('Valid tickets')),
                array('__tickets_state_label', lang('Status')),
                array('__tickets_tone', lang('State colour (success or secondary)')),
                array('__tickets_url', lang('Tickets page URL')),
            ),
        ),
        // The member's support requests, latest first, at most 50
        // (pg_sw_list_account_request_rows()).
        'account.requests' => array(
            'family'       => 'account',
            'key'          => 'account_id',
            'label'        => lang('Requests of the member'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__request_number', lang('Request number')),
                array('__request_subject', lang('Subject')),
                array('__request_last_answer', lang('Date of the last answer')),
                array('__request_state', lang('State (open, waiting or closed)')),
                array('__request_state_label', lang('Status')),
                array('__request_tone', lang('State colour (success, warning or secondary)')),
                array('__request_url', lang('Request page URL')),
            ),
        ),
        // The member's referrals, newest first, at most 50
        // (pg_sw_list_account_referral_rows()).
        'account.referrals' => array(
            'family'       => 'account',
            'key'          => 'account_id',
            'label'        => lang('Referrals of the member'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__referral_friend', lang('Friend (initials)')),
                array('__referral_date', lang('Date')),
                array('__referral_amount', lang('Amount')),
                array('__referral_state', lang('State (rewarded or taken_back)')),
                array('__referral_state_label', lang('Status')),
                array('__referral_tone', lang('State colour (success or secondary)')),
            ),
        ),
        // The member's coming volunteer shifts in every programme
        // (pg_sw_list_account_volunteering_rows()), soonest first.
        'account.volunteering' => array(
            'family'       => 'account',
            'key'          => 'account_id',
            'label'        => lang('Volunteer shifts of the member'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__volunteering_programme', lang('Programme')),
                array('__volunteering_when', lang('Date, time and place')),
                array('__volunteering_date', lang('Date')),
                array('__volunteering_time', lang('Time')),
                array('__volunteering_place', lang('Place')),
                array('__volunteering_role', (lang(array('string' => 'Role (of a volunteer)', 'if_known' => true)) ?? lang('Role'))),
                array('__volunteering_state', lang('State (signed, offered, asked, waiting or swap)')),
                array('__volunteering_state_label', lang('Status')),
                array('__volunteering_tone', lang('State colour (success, warning or info)')),
            ),
        ),
        // The member's volunteer programmes (pg_sw_list_account_volunteer_rows()),
        // one card each, and in a card its shifts, offers and documents.
        'account.volunteer_programmes' => array(
            'family'       => 'account',
            'key'          => 'account_id',
            'label'        => lang('Volunteer programmes of the member'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__volunteer_id', lang('Volunteer ID')),
                array('__volunteer_programme', lang('Programme')),
                array('__volunteer_note', lang('Note')),
                array('__volunteer_has_shifts', lang('Has next shifts (yes/no)')),
                array('__volunteer_takes_shifts', lang('Takes sign-ups (yes/no)')),
                array('__volunteer_has_offers', lang('Has shifts for the member (yes/no)')),
                array('__volunteer_is_active', lang('Active volunteer (yes/no)')),
                array('__volunteer_hours', lang('Approved hours this year')),
                array('__volunteer_poster_url', lang('Poster scan page URL')),
                array('__volunteer_certificate_url', lang('Certificate page URL')),
                array('__volunteer_hours_form_html', lang('Form for hours outside a shift (HTML)')),
                array('__volunteer_shows_documents', lang('Shows documents (yes/no)')),
                array('__volunteer_has_documents', lang('Has documents (yes/no)')),
                array('__volunteer_takes_documents', lang('Takes a new document (yes/no)')),
                array('__volunteer_document_form_html', lang('Document upload form (HTML)')),
                array('__volunteer_has_calls', lang('Has shift calls (yes/no)')),
                array('__volunteer_calls_form_html', lang('Shift calls form (HTML)')),
                array('__volunteer_has_moves', lang('Can pause or leave (yes/no)')),
                array('__volunteer_moves_html', lang('Pause and leave buttons (HTML)')),
            ),
        ),
        'account.volunteer_shifts' => array(
            'family'       => 'account',
            'key'          => '__volunteer_id',
            'label'        => lang('Next shifts of the programme'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__volunteer_shift_when', lang('Date, time and place')),
                array('__volunteer_shift_role', (lang(array('string' => 'Role (of a volunteer)', 'if_known' => true)) ?? lang('Role'))),
                array('__volunteer_shift_state_label', lang('Status')),
                array('__volunteer_shift_tone', lang('State colour (success, warning or info)')),
                array('__volunteer_shift_note', lang('Note')),
                array('__volunteer_shift_has_actions', lang('Offers an action (yes/no)')),
                array('__volunteer_shift_actions_html', lang('Cancel, offer and keep buttons (HTML)')),
            ),
        ),
        'account.volunteer_offers' => array(
            'family'       => 'account',
            'key'          => '__volunteer_id',
            'label'        => lang('Shifts for the member'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__volunteer_offer_when', lang('Date, time and place')),
                array('__volunteer_offer_note', lang('Note')),
                array('__volunteer_offer_actions_html', lang('Sign-up buttons (HTML)')),
            ),
        ),
        'account.volunteer_documents' => array(
            'family'       => 'account',
            'key'          => '__volunteer_id',
            'label'        => lang('Documents of the volunteer'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__volunteer_document_kind', lang('Document')),
                array('__volunteer_document_url', lang('Document URL')),
                array('__volunteer_document_date', lang('Validity (words)')),
                array('__volunteer_document_is_expired', lang('Expired (yes/no)')),
            ),
        ),
    );
}

// The allow-listed values (pg_sw_entity_fields($entity)) a row of the
// order's lists carries beside its own tokens, as array(token, label), a
// yes/no value with 'cond' after (a condition reads it, never a text
// binding): the twin of the editor's SW_*_ENTITY_TOKENS list.
function pg_sw_list_order_entity_tokens($entity)
{
    // The bare figure's label says which unit the site is on.
    $size = array(pg_measure_unit_label('length', pg_site_metric_units()));
    $labels = array(
        'ship_to' => array(
            '__ship_to_name'            => lang('Ship-to name'),
            '__shipping_salutation'     => lang('Salutation (Mr/Ms)'),
            '__shipping_address_type'   => lang('Address type (Residential address, Business address)'),
            '__shipping_ship_date'      => lang('Ship date (shipped or planned)'),
            '__shipping_delivered_date' => lang('Delivered date'),
        ),
        'order_line' => array(
            '__item_shipped_qty'         => lang('Quantity shipped (when the shop shows it)'),
            '__item_vat'                 => lang('Line VAT (with symbol)'),
            '__item_payment_period'      => lang('Subscription payment period'),
            '__item_payment_count'       => lang('Subscription number of payments'),
            '__item_first_payment_date'  => lang('First payment date (subscriptions)'),
            '__item_event_name'          => lang('Reserved event name'),
            '__item_event_date'          => lang('Reserved event date and time'),
            '__item_added_by_offer'      => lang('Added by an offer'),
            '__item_discounted_by_offer' => lang('Discounted by an offer'),
        ),
        'product' => array(
            '__keywords'            => lang('Keywords'),
            '__length'              => lang(array('string' => 'Length (number, in {var:1})', 'vars' => $size)),
            '__length_with_unit'    => lang('Length (with unit)'),
            '__width'               => lang(array('string' => 'Width (number, in {var:1})', 'vars' => $size)),
            '__width_with_unit'     => lang('Width (with unit)'),
            '__height'              => lang(array('string' => 'Height (number, in {var:1})', 'vars' => $size)),
            '__height_with_unit'    => lang('Height (with unit)'),
            '__minimum_quantity'    => lang('Minimum order quantity'),
            '__maximum_quantity'    => lang('Maximum order quantity'),
            '__preparation_days'    => lang('Preparation time (days)'),
            '__extra_shipping_cost' => lang('Extra shipping cost (with symbol)'),
            '__vat_rate'            => lang('VAT rate (number, without the % sign)'),
            '__payment_period'      => lang('Subscription payment period'),
            '__number_of_payments'  => lang('Subscription number of payments'),
            '__is_free_shipping'    => lang('Ships free'),
            '__is_gift_card'        => lang('Is a gift card'),
            '__is_donation'         => lang('Is a donation'),
        ),
    );

    $out = array();
    foreach (pg_sw_entity_fields($entity) as $token => $spec) {
        $row = array($token, isset($labels[$entity][$token]) ? (string)$labels[$entity][$token] : $token);
        if ($spec[1] === 'yesno') $row[] = 'cond';
        $out[] = $row;
    }

    return $out;
}

// The order's shipping method as an order page names it: a pickup with the
// place the goods wait at, also when that location was turned off since; a
// delivery by its name alone. $ship_to: a row with shipping_method_id and
// shipping_method. Plain text.
function pg_ov_shipping_method_text(array $ship_to)
{
    $method = (string)($ship_to['shipping_method'] ?? '');
    $method_id = (int)($ship_to['shipping_method_id'] ?? 0);
    if ($method === '' || $method_id <= 0) return $method;
    require_once PG_FUNCTIONS_DIR . '/includes/fn/stock_pickup.php';
    $place = pg_stock_pickup_location($method_id, false);
    return $place ? pg_stock_pickup_describe($method_id, $method, false, false) : $method;
}

// The total of an order page is what is left to pay after the gift cards,
// and the designs drew no line that says so: 300.00 and 5.00 of shipping
// stood over 155.00. A tree that prints a figure beside the total and names
// the gift cards nowhere gets a line under its last figure, a copy of that
// figure's line, shown only where a card paid. A tree of another shape is
// left alone, and the stored tree is not written.
function pg_ov_add_gift_card_row(&$tree)
{
    if (!is_array($tree) || strpos((string)json_encode($tree), 'gift_card_discount') !== false) return;
    _pg_ov_gift_card_row_into($tree);
}

// pg_ov_add_gift_card_row() for one node and its children; true once a line
// was put in.
function _pg_ov_gift_card_row_into(&$node)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return false;
    $figures = array('__order_subtotal', '__order_discount', '__order_tax', '__order_shipping', '__order_surcharge');
    $node['children'] = array_values($node['children']);
    $after = -1;
    $row = null;
    foreach ($node['children'] as $i => $child) {
        $tokens = array_keys(_pg_op_subtree_marks($child)['tokens']);
        if (count($tokens) !== 1) continue;
        if ($tokens[0] === '__order_total') {
            if ($row === null) return false;
            array_splice($node['children'], $after + 1, 0, array($row));
            return true;
        }
        if (!in_array($tokens[0], $figures, true)) continue;
        $copy = pg_ov_gift_card_row_from($child);
        if ($copy !== null) {
            $row = $copy;
            $after = $i;
        }
    }
    foreach ($node['children'] as &$child) {
        if (_pg_ov_gift_card_row_into($child)) return true;
    }
    unset($child);
    return false;
}

// The gift card line made from a figure's line: its one text becomes the
// label and its one bound value the amount with a minus. null for a line
// with more or fewer texts than one label and one value. Pure.
function pg_ov_gift_card_row_from(array $row)
{
    $labels = 0;
    $values = 0;
    $walk = function (&$node) use (&$walk, &$labels, &$values) {
        unset($node['id']);
        $props = isset($node['props']) && is_array($node['props']) ? $node['props'] : array();
        if (!empty($props['_bindings']['text'])) {
            $values++;
            unset($props['_bindings']['text'], $props['_bindParams'], $props['_bindFormats']);
            $props['text'] = '-^^__order_gift_card_discount^^';
            $node['props'] = $props;
        } elseif (isset($props['text']) && is_scalar($props['text']) && trim((string)$props['text']) !== '') {
            $labels++;
            $node['props']['text'] = lang('Gift card');
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as &$child) {
                if (is_array($child)) $walk($child);
            }
            unset($child);
        }
    };
    $walk($row);
    if ($labels !== 1 || $values !== 1) return null;
    if (!isset($row['props']['_bindings']) || !is_array($row['props']['_bindings'])) $row['props']['_bindings'] = array();
    $row['props']['_bindings']['eo_visible_if'] = 'has_gift_card_discount';
    if (isset($row['props']['customName'])) $row['props']['customName'] = lang('Gift card');
    return $row;
}

// One recipient's row from its ship_tos row (first_name, last_name,
// company, phone_number, address_1, address_2, city, state, zip_code,
// country, arrival_date, shipping_method: the order view's shipping
// columns) as the order view's shipping tokens print them; 'country_label'
// (pg_geo_country_label_site()) names the country in the one-line address,
// as the order view's own shipping address does. $arrival
// formats a Y-m-d arrival date, and the shipped and delivered dates of its
// allow-listed values (pg_sw_entity_fields('ship_to')), which ride along.
// The item count is set by pg_sw_list_order_rows().
function pg_sw_list_order_shipment_row($st, $arrival)
{
    $g = function ($k) use ($st) { return isset($st[$k]) ? (string)$st[$k] : ''; };
    $name = pg_person_name($g('first_name'), $g('last_name'), $g('country'));
    $full = implode(', ', pg_address_lines(array('name' => $name) + $st));
    $date = $g('arrival_date');
    return array(
        '__ship_to_key'           => (string)(isset($st['id']) ? (int)$st['id'] : 0),
        '__shipping_name'         => $name,
        '__shipping_first_name'   => $g('first_name'),
        '__shipping_last_name'    => $g('last_name'),
        '__shipping_company'      => $g('company'),
        '__shipping_phone'        => $g('phone_number'),
        '__shipping_address_1'    => $g('address_1'),
        '__shipping_address_2'    => $g('address_2'),
        '__shipping_city'         => $g('city'),
        '__shipping_state'        => $g('state'),
        '__shipping_zip'          => $g('zip_code'),
        '__shipping_country'      => $g('country'),
        '__shipping_full_address' => $full,
        '__shipping_method'       => $g('shipping_method'),
        '__arrival_date'          => ($date !== '' && $date !== '0000-00-00' && is_callable($arrival)) ? (string)$arrival($date) : '',
        '__ship_to_item_count'    => '0',
    ) + pg_sw_entity_values('ship_to', $st, array(
        'format_stamp' => function ($ts) use ($arrival) { return is_callable($arrival) ? (string)$arrival(date('Y-m-d', $ts)) : date('Y-m-d', $ts); },
    ));
}

// An item's shipping address on one line (__item_ship_to), in the order of
// its country, without the second address line and the company. $r: the order view's item query row (st_first_name, st_last_name,
// st_address_1, st_city, st_state, st_zip, st_district, st_country and
// st_country_label, the name the caller gave it). '' without a recipient.
function pg_sw_list_order_item_ship_to($r)
{
    $g = function ($k) use ($r) { return isset($r[$k]) ? (string)$r[$k] : ''; };
    return implode(', ', pg_address_lines(array(
        'first_name' => $g('st_first_name'), 'last_name' => $g('st_last_name'), 'address_1' => $g('st_address_1'),
        'district' => $g('st_district'), 'city' => $g('st_city'), 'state' => $g('st_state'), 'zip_code' => $g('st_zip'),
        'country' => $g('st_country'), 'country_label' => $r['st_country_label'] ?? $g('st_country'),
    )));
}

// One item's row from the order view's item (its $items entry), raw: the
// pass escapes it once.
// Its allow-listed line and product values ride along, those the order
// view read ('entity'), the rest empty: they are the list's own tokens.
function pg_sw_list_order_item_row($item)
{
    $g = function ($k) use ($item) { return isset($item[$k]) ? (string)$item[$k] : ''; };
    $entity = array();
    foreach (array_merge(pg_sw_entity_fields('order_line'), pg_sw_entity_fields('product')) as $token => $spec) {
        $entity[$token] = isset($item['entity'][$token]) ? (string)$item['entity'][$token] : '';
    }
    return array(
        '__item_id'                => (string)(int)$g('id'),
        '__item_name'              => $g('name'),
        '__item_number'            => $g('item_number'),
        '__item_short_description' => pg_product_store_name($g('short_description'), $g('name')),
        '__item_summary'           => pg_sw_item_summary($g('full_description')),
        '__item_qty'               => (string)(int)$g('qty'),
        '__item_price'             => $g('unit_price'),
        '__item_original_price'    => $g('original_price'),
        '__item_total'             => $g('line_total'),
        '__item_image'             => $g('image'),
        '__item_image_alt'         => pg_product_store_name($g('short_description'), $g('name')),
        '__item_url'               => $g('url'),
        '__item_ship_to'           => $g('ship_to'),
        '__item_contents'          => $g('contents'),
        '__item_booking'           => $g('booking'),
        '__item_has_form_data'     => !empty($item['has_form_data']) ? '1' : '',
        '__item_has_gift_card'     => !empty($item['has_gift_card']) ? '1' : '',
    ) + $entity;
}

// The order view's parcels from its shipping_tracking_numbers rows (number,
// ship_to_id, and since 11.0.20 carrier and tracking_url): array('number',
// 'url', 'carrier', 'ship_to') each, the carrier as its name. $methods is
// pg_shipment_methods() of their addresses. Every row goes through
// pg_shipment_view(), so the carrier and the link the row names win, and a
// row without them is recognised from its address's method, $default and the
// number's shape, as the order screen, the e-mails and the SMS show it. A
// row without a number is no parcel.
function pg_sw_order_parcels($rows, $default, $methods)
{
    $parcels = array();
    foreach ((array)$rows as $row) {
        if (!is_array($row)) continue;
        $ship_to_id = isset($row['ship_to_id']) ? (int)$row['ship_to_id'] : 0;
        $view = pg_shipment_view($row, isset($methods[$ship_to_id]) ? $methods[$ship_to_id] : '', (string)$default);
        if ($view['number'] === '') continue;
        $parcels[] = array(
            'number'  => $view['number'],
            'url'     => $view['url'],
            'carrier' => $view['carrier_name'],
            'ship_to' => $ship_to_id,
        );
    }
    return $parcels;
}

// The order view's timeline events once the order is settled: a cancelled
// order ships nothing, so its checkout estimates (Estimated shipping,
// Estimated delivery) are left out; a step a record backs stays, "Returned
// to sender" too (pg_sw_order_returned_step()). Pure.
function pg_sw_order_steps_settled($events)
{
    $events = is_array($events) ? $events : array();
    $cancelled = false;
    foreach ($events as $e) {
        if (is_array($e) && isset($e['kind']) && $e['kind'] === 'cancelled' && !empty($e['ts'])) $cancelled = true;
    }
    if (!$cancelled) return $events;
    return array_values(array_filter($events, function ($e) { return !is_array($e) || empty($e['estimate']) || !empty($e['returned']); }));
}

// The timeline step of an address the carrier brings its parcels back from.
// $name: the recipient, '' when the whole order comes back; $date as the
// timeline prints it. It takes the delivery step's place and is of its kind,
// marked as not delivered: the timeline saved in a site's design has an icon
// for the kinds it knows, and draws this one with the grey box. Pure.
function pg_sw_order_returned_step($name, $date)
{
    return array(
        'label'    => lang('Returned to sender'),
        'ts'       => (string)$date,
        'kind'     => 'delivered',
        'estimate' => true,
        'returned' => true,
        'note'     => (string)$name,
    );
}

// The timeline steps of the money that went back, one for each refund kept
// in order_refunds ($rows: amount_cents, at as a unix time), its amount as
// the note. A cancellation's refund may leave only its time on the order
// ($order: refund_status, refunded_at). Of the kind "paid", for the icon a
// saved timeline has. $date and $money print a time and minor units. Pure.
function pg_sw_order_refund_steps($rows, array $order, $date, $money)
{
    $steps = array();
    $step = function ($ts, $note) use ($date) {
        return array('label' => lang('Refunded'), 'ts' => $date((int)$ts), 'kind' => 'paid', 'note' => $note);
    };
    foreach ((array)$rows as $row) {
        if ((int)$row['amount_cents'] > 0) $steps[] = $step($row['at'], $money((int)$row['amount_cents']));
    }
    if (!$steps && (string)($order['refund_status'] ?? '') === 'refunded' && (int)($order['refunded_at'] ?? 0) > 0) {
        $steps[] = $step($order['refunded_at'], '');
    }
    return $steps;
}

// The timeline with its refund steps: before the first day still to come,
// else at the end. Pure.
function pg_sw_order_steps_with_refunds(array $events, array $refunds)
{
    foreach ($events as $i => $e) {
        if (!empty($e['estimate']) && empty($e['returned'])) {
            array_splice($events, $i, 0, $refunds);
            return $events;
        }
    }
    return array_merge($events, $refunds);
}

// A recipient's ship_tos row with the days that are true now. While something
// is on its way or left to ship ($address, as pg_shipment_timeline_steps()
// takes one) arrival_date stays, "Estimated delivery date"; after that no
// estimate is left. delivery_date, stored as the checkout's estimate, becomes
// the day the last parcel arrived, "Delivered date", or ''. Pure.
function pg_sw_order_recipient_days($ship_to, $address)
{
    $progress = pg_shipment_address_progress($address);
    if (isset($ship_to['arrival_date']) && !$progress['waits']) $ship_to['arrival_date'] = '';
    if (isset($ship_to['delivery_date'])) {
        $ship_to['delivery_date'] = (!$progress['waits'] && $progress['last'] > 0) ? date('Y-m-d', $progress['last']) : '';
    }
    return $ship_to;
}

// When the order view's "Payment Received" step happened, a unix time, 0
// for no such step. $order: payment_method, transaction_id, paid_at,
// gift_card_short, status and order_date (a unix time). paid_at wins; an
// order from before the column ($paid_at_ready false) has a transaction
// reference stand in for it at the order's date. A payment that may still
// pend, or a part the gift cards left unpaid, is no payment while paid_at
// is 0, whatever the status: a cancelled order is asked as the complete one
// it was, as its debit that failed is why it was cancelled. A bank transfer
// nobody knows of (pg_transfer_payment_unknown()) is no step either.
function pg_sw_order_paid_step_ts(array $order, $paid_at_ready)
{
    $paid = (int)($order['paid_at'] ?? 0);
    if ($paid > 0) return $paid;
    $created = (int)($order['order_date'] ?? 0);
    if ($created <= 0 || trim((string)($order['transaction_id'] ?? '')) === '') return 0;
    if ($paid_at_ready) {
        $asked = $order;
        if ((string)($asked['status'] ?? '') === 'cancelled') $asked['status'] = 'complete';
        if (pg_transfer_payment_unknown($asked) || pg_order_awaiting_payment($asked)) return 0;
    }
    return $created;
}

// An order line's link to its product: the product's address under the
// page product links open (pg_sw_catalog_detail_page_name()), as the cart
// and the product lists build it; a bare /<address> does not resolve. ''
// for a removed or switched-off product, one without an address, or a site
// without a detail page. $base: the site's output path. Pure.
function pg_sw_order_item_url($address_name, $enabled, $detail_page_name, $base)
{
    $address_name = (string)$address_name;
    $detail_page_name = (string)$detail_page_name;
    if ($address_name === '' || !$enabled || $detail_page_name === '') return '';
    return (string)$base . encode_url_path($detail_page_name) . '/' . encode_url_path($address_name);
}

// The offers applied to a placed order, in the order its receipt names them:
// the lines' offers recipient by recipient, a recipient's own (free shipping)
// after its lines, the order's discount offer last; each once. $lines:
// order_items.offer_id and the recipient's ship_to_offer_id by ship_to_id
// and id. Pure.
function pg_sw_list_order_applied_offer_ids($lines, $discount_offer_id)
{
    $by_recipient = array();
    foreach ((array)$lines as $line) {
        $key = (int)($line['ship_to_id'] ?? 0) . ':' . (int)($line['ship_to_offer_id'] ?? 0);
        if (!isset($by_recipient[$key])) $by_recipient[$key] = array('lines' => array(), 'own' => (int)($line['ship_to_offer_id'] ?? 0));
        $by_recipient[$key]['lines'][] = (int)($line['offer_id'] ?? 0);
    }
    $ids = array();
    foreach ($by_recipient as $recipient) {
        $ids = array_merge($ids, $recipient['lines'], array($recipient['own']));
    }
    $ids[] = (int)$discount_offer_id;
    return array_values(array_unique(array_filter($ids, function ($id) { return $id > 0; })));
}

// The offers of the placed order $order_id, each array('id', 'code',
// 'description'), as pg_sw_list_offer_rows() takes them. An offer that ended
// or was switched off since was applied all the same, so its status is not
// asked (a cart's reader, pg_sw_list_checkout_applied_offers(), asks); one
// deleted since has no words left and is not named.
function pg_sw_list_order_applied_offers($order_id)
{
    $order_id = (int)$order_id;
    if ($order_id <= 0) return array();
    $lines = db_items(
        "SELECT order_items.ship_to_id, order_items.offer_id, ship_tos.offer_id AS ship_to_offer_id
         FROM order_items
         LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id
         WHERE order_items.order_id = '" . $order_id . "'
         ORDER BY order_items.ship_to_id ASC, order_items.id ASC"
    );
    $ids = pg_sw_list_order_applied_offer_ids($lines, db_value("SELECT discount_offer_id FROM orders WHERE id = '" . $order_id . "' LIMIT 1"));
    if (!$ids) return array();
    $offers = array();
    foreach ((array)db_items("SELECT id, code, description FROM offers WHERE id IN (" . implode(',', $ids) . ")") as $offer) {
        $offers[(int)$offer['id']] = $offer;
    }
    return array_values(array_filter(array_map(function ($id) use ($offers) { return $offers[$id] ?? null; }, $ids)));
}

// The unit price an offer lowered on an order's line, minor units of the base
// currency, null when there is none to strike through: decided as the receipt
// does (pg_order_line_original(), pg_order_line_was_minor_for()), so an order
// kept in another currency than the shop's has none. $order: status and
// order_date; $line: product_id, product_price (products.price), price and
// discounted_by_offer; $charged: orders.charged_currency, '' the base.
function pg_sw_order_item_was_minor($order, $line, $charged, $base)
{
    $charged = pg_order_currency_code($charged);
    if ($charged !== '' && $charged !== pg_order_currency_code($base)) return null;
    require_once PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php';
    $was = pg_order_line_original($order['status'], (int)$order['order_date'], (int)$line['product_id'],
        (int)$line['product_price'], (int)$line['price'], (int)$line['discounted_by_offer'] === 1);
    // A cart's price of today may be the line's own: nothing to strike.
    return pg_order_line_was_minor_for((int)$was, (int)$line['price'], (int)$was > (int)$line['price'], false);
}

// The rows of the order lists, as pg_sw_list_publish('order') files them:
// source => key => rows. $shipments: shipment rows
// (pg_sw_list_order_shipment_row()); $items: the order view's items, each
// with its 'ship_to_id'; $parcels: array('number', 'url', 'carrier',
// 'ship_to') each; $steps: the timeline's events, each with 'kind',
// 'step_label', 'ts', 'note' and 'estimate'. Key 0 holds the whole order, a
// recipient's id its items and parcels; a recipient's item count is
// counted here.
function pg_sw_list_order_rows($shipments, $items, $parcels, $steps)
{
    $out = array('order.shipments' => array(), 'order.items' => array(), 'order.parcels' => array(), 'order.steps' => array());
    foreach ((array)$items as $item) {
        if (!is_array($item)) continue;
        $row = pg_sw_list_order_item_row($item);
        $out['order.items'][0][] = $row;
        $st = isset($item['ship_to_id']) ? (int)$item['ship_to_id'] : 0;
        if ($st > 0) $out['order.items'][$st][] = $row;
    }
    foreach ((array)$shipments as $row) {
        if (!is_array($row)) continue;
        $st = (int)$row['__ship_to_key'];
        $row['__ship_to_item_count'] = (string)(isset($out['order.items'][$st]) ? count($out['order.items'][$st]) : 0);
        $out['order.shipments'][0][] = $row;
    }
    foreach ((array)$parcels as $p) {
        if (!is_array($p)) continue;
        $row = array(
            '__tracking_code'         => isset($p['number']) ? (string)$p['number'] : '',
            '__tracking_link'         => isset($p['url']) ? (string)$p['url'] : '',
            '__tracking_company_name' => isset($p['carrier']) ? (string)$p['carrier'] : '',
        );
        $out['order.parcels'][0][] = $row;
        $st = isset($p['ship_to']) ? (int)$p['ship_to'] : 0;
        if ($st > 0) $out['order.parcels'][$st][] = $row;
    }
    foreach ((array)$steps as $e) {
        if (!is_array($e) || empty($e['ts'])) continue;
        $out['order.steps'][0][] = array(
            '__step_label'       => isset($e['step_label']) ? (string)$e['step_label'] : (isset($e['label']) ? (string)$e['label'] : ''),
            '__step_date'        => (string)$e['ts'],
            '__step_kind'        => isset($e['kind']) ? (string)$e['kind'] : '',
            '__step_note'        => isset($e['note']) ? (string)$e['note'] : '',
            '__step_is_estimate' => !empty($e['estimate']) ? '1' : '',
        );
    }
    return $out;
}

// An order history row's total as plain text: in the order's own currency
// when it is kept in another than the base (charged_currency; the old base
// while a move of the base has not reached the order, pg_order_in_move()),
// else with the base symbol as before. $o['total'] is in major units.
function pg_sw_list_account_order_total($o)
{
    $total = isset($o['total']) ? $o['total'] : 0;
    $base = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '';
    if (pg_order_amount_currency($o, $base) !== pg_order_currency_code($base)) {
        return pg_order_money($o, (int)round((float)$total * 100));
    }
    return html_entity_decode(prepare_amount($total), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

// The rows of the account list, as pg_sw_list_publish('account') files
// them: array('account.orders' => array($account_id => rows)), and the
// member's support requests as the widget read them, 'account.requests'
// (pg_support_request_account_shown()), and their referrals likewise,
// 'account.referrals' (pg_referral_account_shown()): all are filed on every
// site, a shop or not. $orders: the
// rows the order history reads (id, order_number, order_date as a unix
// time, total in major units, status), newest first; $view_url: the view
// order page ('' for none: the row links nowhere, '#'). The total is what
// the order history prints, as plain text.
function pg_sw_list_account_rows($account_id, $orders, $view_url, $date_format)
{
    $rows = array();
    foreach ((array)$orders as $o) {
        if (!is_array($o)) continue;
        $id = isset($o['id']) ? (int)$o['id'] : 0;
        $rows[] = array(
            '__order_id'           => (string)$id,
            '__order_no'           => isset($o['order_number']) ? (string)$o['order_number'] : '',
            '__order_date'         => _pg_sw_short_date(isset($o['order_date']) ? (int)$o['order_date'] : 0, $date_format),
            '__order_total'        => pg_sw_list_account_order_total($o),
            '__order_status'       => isset($o['status']) ? (string)$o['status'] : '',
            '__order_is_cancelled' => (isset($o['status']) && $o['status'] === 'cancelled') ? '1' : '',
            '__order_url'          => ((string)$view_url !== '') ? $view_url . '?id=' . $id : '#',
        );
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_support_requests.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_referral.php');
    return array('account.orders' => array((int)$account_id => $rows))
        + pg_sw_list_account_request_rows($account_id, pg_support_request_account_shown($account_id))
        + pg_sw_list_account_referral_rows($account_id, pg_referral_account_shown($account_id));
}

// The rows of the booking lists, as pg_sw_list_publish('account') files
// them: array('account.upcoming_bookings' => array($account_id => rows),
// 'account.past_bookings' => …). $view: pg_booking_customer_view_rows().
function pg_sw_list_account_booking_rows($account_id, $view)
{
    $out = array();
    foreach (array('upcoming' => 'account.upcoming_bookings', 'past' => 'account.past_bookings') as $part => $source) {
        $rows = array();
        foreach ((array)(isset($view[$part]) ? $view[$part] : array()) as $b) {
            if (!is_array($b)) continue;
            $rows[] = array(
                '__booking_id'           => (string)(int)$b['id'],
                '__booking_service'      => (string)$b['service'],
                '__booking_status'       => (string)$b['status'],
                '__booking_status_label' => (string)$b['status_label'],
                '__booking_tone'         => (string)$b['tone'],
                '__booking_details'      => (string)$b['details'] . (((string)($b['note'] ?? '') !== '') ? ' · ' . (string)$b['note'] : ''),
                '__booking_manage_url'   => (string)$b['manage_url'],
                '__booking_manage_label' => (string)$b['manage_label'],
                '__booking_ics_url'      => (string)$b['ics_url'],
            );
        }
        $out[$source] = array((int)$account_id => $rows);
    }
    return $out;
}

// The rows of the subscriptions list, as pg_sw_list_publish('account')
// files them: array('account.subscriptions' => array($account_id => rows)).
// $view: pg_subscription_customer_view_rows(). Plain words, escaped once by
// the pass; the actions are the section's forms (a raw key).
function pg_sw_list_account_subscription_rows($account_id, $view)
{
    $rows = array();
    foreach ((array)$view as $s) {
        if (!is_array($s)) continue;
        $rows[] = array(
            '__subscription_id'           => (string)(int)$s['id'],
            '__subscription_product'      => (string)$s['product'],
            '__subscription_amount'       => (string)$s['amount'],
            '__subscription_status'       => (string)$s['status'],
            '__subscription_status_label' => (string)$s['status_label'],
            '__subscription_tone'         => (string)$s['tone'],
            '__subscription_next'         => (string)$s['next'],
            '__subscription_price'        => (string)$s['price'],
            '__subscription_card'         => (string)$s['card'],
            '__subscription_event'        => (string)$s['event'],
            '__subscription_address'      => (string)$s['address'],
            '__subscription_address_note' => (string)$s['address_note'],
            '__subscription_confirm_url'  => (string)$s['confirm_url'],
            '__subscription_actions_html' => (string)$s['actions_html'],
            '__subscription_has_actions'  => ((string)$s['actions_html'] !== '') ? '1' : '',
        );
    }
    return array('account.subscriptions' => array((int)$account_id => $rows));
}

// The rows of the store credit lists: array('account.store_credit' =>
// array($account_id => rows), 'account.store_credit_uses' => array(card id
// => rows)). $cards: pg_credit_account_view()'s cards; an order with no
// view order page links nowhere ('').
function pg_sw_list_account_credit_rows($account_id, $cards)
{
    $rows = array();
    $uses = array();
    foreach ((array)$cards as $c) {
        if (!is_array($c)) continue;
        $id = (int)$c['id'];
        $rows[] = array(
            '__credit_id'          => (string)$id,
            '__credit_kind_label'  => (string)$c['kind_label'],
            '__credit_reason'      => (string)$c['reason'],
            '__credit_state'       => (string)$c['state'],
            '__credit_state_label' => (string)$c['state_label'],
            '__credit_tone'        => pg_credit_account_tone((string)$c['state']),
            '__credit_balance'     => (string)$c['balance_info'],
            '__credit_amount'      => (string)$c['amount_info'],
            '__credit_last_day'    => (string)$c['last_day_info'],
            '__credit_has_uses'    => !empty($c['uses']) ? '1' : '',
        );
        $uses[$id] = array();
        foreach ((array)$c['uses'] as $u) {
            $uses[$id][] = array(
                '__credit_use_order_no'  => (string)$u['order_number'],
                '__credit_use_order_url' => (string)$u['view_url'],
                '__credit_use_date'      => (string)$u['date_info'],
                '__credit_use_amount'    => (string)$u['amount_info'],
            );
        }
    }
    return array('account.store_credit' => array((int)$account_id => $rows), 'account.store_credit_uses' => $uses);
}

// The rows of an item's product form lists: array('order.item_forms' =>
// array(item id => rows), 'order.item_form_fields' => array(form key =>
// rows)). $item: the order view's item (id, qty, form_name translated,
// form_quantity_type); $fields: the product's form_fields rows (id, name,
// label, type, information, wysiwyg) in their order; $data: the item's
// form_data rows (form_field_id, name, type, data, quantity_number). An item with no saved
// answer has no form. 'One Form per Quantity' gives a block per unit (at
// most 100), numbered when there is more than one; a form changed since the
// order still gives every piece answered (pg_product_form_pieces()), and one
// switched off or deleted the answers alone. A heading shows when
// the form has a name or a number. A block's key is the item id times
// 1000 plus its number. Answers as the order pages print them: several
// values of one field joined with ", ", rich text filtered, the rest
// prepared for HTML; an information field gives its label and text (an
// empty one nothing). A File Upload answer's row may carry file_html
// (pg_pfu_order_answer_html()), drawn in place of its text. A line of more
// pieces than forms says so in an information field of the last form, as a
// custom layout does (pg_product_form_reviews_with_pieces_without()).
function pg_sw_list_order_item_form_rows($item, $fields, $data)
{
    $out = array('order.item_forms' => array(), 'order.item_form_fields' => array());
    $id  = isset($item['id']) ? (int)$item['id'] : 0;
    if ($id <= 0 || !$data) return $out;

    $by_q = array();
    foreach ((array)$data as $r) {
        $by_q[max(1, (int)$r['quantity_number'])][] = $r;
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
    $count   = pg_product_form_pieces($item['form_quantity_type'] ?? '', $item['qty'] ?? 1, max(array_keys($by_q)));
    $name    = isset($item['form_name']) ? (string)$item['form_name'] : '';

    for ($q = 1; $q <= $count; $q++) {
        $key = (string)($id * 1000 + $q);
        $out['order.item_forms'][$id][] = array(
            '__form_key'        => $key,
            '__form_name'       => $name,
            '__form_number'     => (string)$q,
            '__form_count'      => (string)$count,
            '__form_has_legend' => ($name !== '' || $count > 1) ? '1' : '',
        );
        // A field changed or deleted since the sale: its answer follows by
        // the field's name, or gets a row of its own.
        $matched = pg_product_form_answers_matched((array)$fields, isset($by_q[$q]) ? $by_q[$q] : array());
        $rows = array();
        foreach ($matched['fields'] as $f) {
            $type  = isset($f['type']) ? (string)$f['type'] : '';
            $label = isset($f['label']) ? (string)$f['label'] : '';
            if ($type === 'information') {
                $info = isset($f['information']) ? (string)$f['information'] : '';
                if ($label === '' && $info === '') continue;
                $rows[] = array('__field_label' => $label, '__field_value_html' => '', '__field_info_html' => $info, '__field_is_info' => '1');
                continue;
            }
            $fid   = isset($f['id']) ? (int)$f['id'] : 0;
            $given = isset($matched['answers'][$fid]) ? $matched['answers'][$fid] : array();
            $value = implode(', ', array_map('strval', array_column($given, 'data')));
            // A kept file is drawn by its reader; rich text holds the
            // shopper's markup: filtered, not escaped.
            $html = (count($given) === 1 && isset($given[0]['file_html']) && (string)$given[0]['file_html'] !== '') ? (string)$given[0]['file_html']
                : (!empty($f['wysiwyg'])
                ? prepare_form_data_for_output(pg_defuse_php_tags(pg_sanitize_rich_text($value)), $type, false)
                : prepare_form_data_for_output($value, $type, true));
            $rows[] = array('__field_label' => $label, '__field_value_html' => (string)$html, '__field_info_html' => '', '__field_is_info' => '');
        }
        $without = ($q === $count) ? pg_product_form_pieces_without_html($item['form_quantity_type'] ?? '', $item['qty'] ?? 1, $count) : '';
        if ($without !== '') $rows[] = array('__field_label' => '', '__field_value_html' => '', '__field_info_html' => $without, '__field_is_info' => '1');
        if ($rows) $out['order.item_form_fields'][$key] = $rows;
    }
    return $out;
}

// The rows of an item's gift card list: array('order.item_gift_cards' =>
// array(item id => rows)). $item: the order view's item (id, qty);
// $cards: its order_item_gift_cards rows (quantity_number, from_name,
// recipient_email_address, message, delivery_date); $amount: one card's
// amount as the order view prints it; $fmt_date formats a Y-m-d date. One
// row per card filled in, numbered among the item's quantity (at most
// 100); a card without a delivery date is delivered at once ("Immediate"),
// or as its delivery_word (pg_order_gift_card_delivery_word()) says.
function pg_sw_list_order_item_gift_card_rows($item, $cards, $amount, $fmt_date)
{
    $id  = isset($item['id']) ? (int)$item['id'] : 0;
    $qty = isset($item['qty']) ? (int)$item['qty'] : 0;
    if ($id <= 0 || $qty <= 0 || !$cards) return array('order.item_gift_cards' => array());

    $by_q = array();
    foreach ((array)$cards as $c) $by_q[max(1, (int)$c['quantity_number'])] = $c;
    $count = min(100, $qty);
    $rows  = array();
    for ($q = 1; $q <= $count; $q++) {
        if (!isset($by_q[$q])) continue;
        $c    = $by_q[$q];
        $date = isset($c['delivery_date']) ? (string)$c['delivery_date'] : '';
        $word = (string)($c['delivery_word'] ?? (($date === '' || $date === '0000-00-00') ? lang('Immediate') : ''));
        $rows[] = array(
            '__gift_card_number'       => (string)$q,
            '__gift_card_count'        => (string)$count,
            '__gift_card_amount'       => (string)$amount,
            '__gift_card_email'        => isset($c['recipient_email_address']) ? (string)$c['recipient_email_address'] : '',
            '__gift_card_from_name'    => isset($c['from_name']) ? (string)$c['from_name'] : '',
            '__gift_card_message_html' => nl2br(h(isset($c['message']) ? (string)$c['message'] : '')),
            '__gift_card_delivery'     => $word !== '' ? $word : (string)call_user_func($fmt_date, $date),
        );
    }
    return array('order.item_gift_cards' => $rows ? array($id => $rows) : array());
}

// Reads the product form answers and gift cards of the order view's
// $items when the layout lists them ($wanted: pg_sw_list_wanted('order')),
// one query each, and returns pg_sw_list_order_item_parts_rows(). An answer
// about a product inside a bundle comes under the line's own forms.
function pg_sw_list_order_item_parts_read(&$items, $wanted, $fmt_money, $fmt_date)
{
    $forms = isset($wanted['order.item_forms']) || isset($wanted['order.item_form_fields']);
    $cards = isset($wanted['order.item_gift_cards']);
    $form_items = array();
    $card_items = array();
    $products   = array();
    foreach ((array)$items as $item) {
        if ($forms) {
            $form_items[(int)$item['id']] = true;
            if ((int)$item['product_id'] > 0) $products[(int)$item['product_id']] = true;
        }
        if ($cards && !empty($item['is_gift_card'])) $card_items[(int)$item['id']] = true;
    }

    $fields = array();
    $data   = array();
    $part_data = array();
    if ($form_items) {
        if ($products) foreach ((array)db_items(
            "SELECT id, product_id, name, label, type, information, wysiwyg
             FROM form_fields
             WHERE product_id IN (" . implode(',', array_keys($products)) . ") AND form_type = 'product'
             ORDER BY sort_order ASC, id ASC"
        ) as $f) {
            $fields[(int)$f['product_id']][] = $f;
        }
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
        foreach ((array)db_items(
            "SELECT order_item_id, " . pg_form_data_part_column_sql() . ", form_field_id, data, type, " . pg_form_data_name_sql() . " AS name, quantity_number, " . pg_pfu_order_file_name_sql() . " AS file_name
             FROM form_data
             WHERE order_item_id IN (" . implode(',', array_keys($form_items)) . ")
             ORDER BY quantity_number ASC, id ASC"
        ) as $d) {
            // A File Upload answer: a link, or its name in an e-mailed receipt.
            $d['file_html'] = pg_pfu_order_answer_html($d['file_name'], 'frontend');
            if ((int)$d['part_product_id'] > 0) {
                $part_data[(int)$d['order_item_id']][(int)$d['part_product_id']][] = $d;
                continue;
            }
            $data[(int)$d['order_item_id']][] = $d;
        }
    }
    $gift_cards = array();
    if ($card_items) {
        foreach ((array)db_items(
            "SELECT order_item_id, quantity_number, from_name, recipient_email_address, message, delivery_date
             FROM order_item_gift_cards
             WHERE order_item_id IN (" . implode(',', array_keys($card_items)) . ")
             ORDER BY quantity_number ASC"
        ) as $c) {
            $c['delivery_word'] = pg_order_gift_card_delivery_word($c['order_item_id'], $c['delivery_date']);
            $gift_cards[(int)$c['order_item_id']][] = $c;
        }
    }
    $rows = pg_sw_list_order_item_parts_rows($items, $forms ? $fields : array(), $data, $cards ? $gift_cards : array(), $fmt_money, $fmt_date);
    if ($part_data) {
        $order_forms = pg_order_form_parts(db_value("SELECT order_id FROM order_items WHERE id = '" . (int)key($part_data) . "'"));
        $rows = pg_sw_list_order_item_bundle_rows($items, $rows, $part_data, $order_forms);
    }
    return $rows;
}

// Adds the forms of the products inside a bundle to the rows of its line
// ($rows: pg_sw_list_order_item_parts_rows()), each headed by the product's
// name and numbered on its own. $part_data: item id => part product id =>
// form_data rows; $order_forms: pg_order_form_parts(). A block's key is digits,
// as pg_sw_lists_expand() reads no other: the item id, the block's place in
// five digits and 900, made as the cart's is (pg_bundle_item_part_form_blocks()).
// A key of the line's own form ends in 001 to 127, so the two never meet.
function pg_sw_list_order_item_bundle_rows(&$items, $rows, $part_data, $order_forms)
{
    foreach ($items as $i => $item) {
        $id = (int)$item['id'];
        $n  = 0;
        foreach ($order_forms[$id]['parts'] ?? array() as $part) {
            $pid = $part['product_id'];
            $name = pg_order_part_legend(array('pieces' => 1) + $part, 1, false);
            $of_part = pg_sw_list_order_item_form_rows(
                array('id' => $id, 'qty' => $part['units'], 'form_quantity_type' => $part['type'], 'form_name' => $name),
                pg_order_part_form($pid)['fields'], $part_data[$id][$pid] ?? array());
            foreach ($of_part['order.item_forms'][$id] ?? array() as $block) {
                $key = $block['__form_key'];
                $block['__form_key'] = $id . sprintf('%05d', ++$n) . '900';
                $rows['order.item_forms'][$id][] = $block;
                if (isset($of_part['order.item_form_fields'][$key])) {
                    $rows['order.item_form_fields'][$block['__form_key']] = $of_part['order.item_form_fields'][$key];
                }
                $items[$i]['has_form_data'] = true;
            }
        }
    }
    return $rows;
}

// The rows of the three item lists for the order view's $items:
// $fields: product id => form_fields rows; $data: item id => form_data
// rows; $gift_cards: item id => order_item_gift_cards rows. Marks the
// items that have rows (has_form_data, has_gift_card). A form's name is
// translated here; a card's amount is the item's unit price ($fmt_money
// formats minor units), $fmt_date formats a delivery date.
function pg_sw_list_order_item_parts_rows(&$items, $fields, $data, $gift_cards, $fmt_money, $fmt_date)
{
    $out = array('order.item_forms' => array(), 'order.item_form_fields' => array(), 'order.item_gift_cards' => array());
    if (!is_array($items)) return $out;
    foreach ($items as $i => $item) {
        $id  = isset($item['id']) ? (int)$item['id'] : 0;
        $pid = isset($item['product_id']) ? (int)$item['product_id'] : 0;
        if (!empty($data[$id])) {
            $name = isset($item['form_name']) ? (string)$item['form_name'] : '';
            $item['form_name'] = ($name !== '') ? (string)lang($name) : '';
            $rows = pg_sw_list_order_item_form_rows($item, $fields[$pid] ?? array(), $data[$id]);
            if ($rows['order.item_forms']) {
                $items[$i]['has_form_data'] = true;
                $out['order.item_forms'] += $rows['order.item_forms'];
                $out['order.item_form_fields'] += $rows['order.item_form_fields'];
            }
        }
        if (!empty($item['is_gift_card']) && !empty($gift_cards[$id])) {
            $amount = call_user_func($fmt_money, isset($item['unit_cents']) ? (int)$item['unit_cents'] : 0);
            $rows = pg_sw_list_order_item_gift_card_rows($item, $gift_cards[$id], $amount, $fmt_date);
            if ($rows['order.item_gift_cards']) {
                $items[$i]['has_gift_card'] = true;
                $out['order.item_gift_cards'] += $rows['order.item_gift_cards'];
            }
        }
    }
    return $out;
}

// Why nothing of a delivery line may go back, where the design's own words
// (a gift card, already in a return) do not say it; else ''.
function pg_sw_order_return_item_none($line)
{
    $text = ((int)$line['returnable'] > 0 || !empty($line['gift_card'])) ? '' : pg_return_none_text($line);
    return ($text === lang('Already in a return')) ? '' : $text;
}

// The rows of the return form lists: array('order.return_deliveries' =>
// array(0 => rows), 'order.return_delivery_lines' => array(delivery id =>
// rows)). $deliveries: pg_return_customer_view()'s deliveries (ship_to_id,
// label, deadline, shipping, lines: id, name, quantity, returnable, gift_card); a
// gift card line is marked, as it is never returnable; a delivery with
// nothing left to give back gets no form, as pg_return_form_html() skips
// it. $sent: what a refused request sent (pg_return_form_sent()): the
// delivery it names gets its quantities, reason and note back, so the
// customer fixes what is missing instead of filling the form again.
// Raw words: the pass escapes them once, the reasons are markup.
function pg_sw_list_order_return_form_rows($deliveries, $sent = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');
    $out = array('order.return_deliveries' => array(), 'order.return_delivery_lines' => array());
    $rule = true;
    $deliveries = is_array($deliveries) ? $deliveries : array();
    $sent_id = (is_array($sent) && isset($sent['ship_to_id'])) ? (int)$sent['ship_to_id'] : 0;
    $reasons = pg_return_reasons();
    $several = (count($deliveries) > 1);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_sent.php');
    foreach ($deliveries as $delivery) {
        if (!is_array($delivery)) continue;
        $id = (int)$delivery['ship_to_id'];
        $mine = ($sent_id > 0 && $sent_id === $id);
        $chosen = $mine ? (string)$sent['reason'] : '';
        $options = '<option value="">' . h(lang('Choose a reason')) . '</option>';
        foreach ($reasons as $code => $label) {
            $options .= '<option value="' . h($code) . '"' . (($chosen !== '' && (string)$code === $chosen) ? ' selected' : '') . '>' . h($label) . '</option>';
        }
        $lines = array();
        $any = false;
        foreach ((array)$delivery['lines'] as $line) {
            $wish = pg_return_exchange_form_html($line, $mine ? ($sent['exchange'][(int)$line['id']] ?? 0) : 0, false, $rule);
            $rule = $rule && ($wish === '');
            $left = max(0, (int)$line['returnable']);
            if ($left > 0) $any = true;
            $box = pg_return_quantity_box(($mine && isset($sent['qty'][(int)$line['id']])) ? (string)$sent['qty'][(int)$line['id']] : null, $left);
            $lines[] = array(
                '__return_item_id'        => (string)(int)$line['id'],
                '__return_item_name'      => (string)$line['name'],
                '__return_item_ordered'   => (string)(int)$line['quantity'],
                '__return_item_left'      => (string)$left,
                '__return_item_gift_card' => !empty($line['gift_card']) ? '1' : '',
                '__return_item_none'      => pg_sw_order_return_item_none($line),
                '__return_item_qty_label' => lang(array('string' => 'How many to return: {var:1}', 'vars' => array((string)$line['name']))),
                '__return_item_qty'       => $box['value'],
                '__return_item_qty_invalid' => $box['invalid'] ? 'is-invalid' : '',
                // The system's own ticks (pg_sw_order_return_pieces_wire()),
                // after how many were sent.
                '__return_item_pieces_html' => pg_return_sent_html($line, 'small text-muted') . pg_return_pieces_form_html($line, $mine ? ($sent['pieces'][(int)$line['id']] ?? array()) : array()),
            );
            // Money back or another variant stands under the ticks.
            $lines[count($lines) - 1]['__return_item_pieces_html'] .= $wish;
        }
        if (!$any) continue;
        $label = isset($delivery['label']) ? (string)$delivery['label'] : '';
        $out['order.return_deliveries'][0][] = array(
            '__return_delivery_id'         => (string)$id,
            '__return_delivery_label'      => $label,
            '__return_delivery_several'    => ($several && $label !== '') ? '1' : '',
            '__return_delivery_deadline'   => isset($delivery['deadline']) ? (string)$delivery['deadline'] : '',
            '__return_delivery_shipping'   => isset($delivery['shipping']) ? (string)$delivery['shipping'] : '',
            '__return_reason_options_html' => $options,
            '__return_delivery_note'       => $mine ? (string)$sent['note'] : '',
        );
        $out['order.return_delivery_lines'][$id] = $lines;
    }
    return $out;
}

// The rows of the proofs list: array('order.proofs' => array(0 => rows)).
// $proofs: pg_order_proof_buyer_rows(), whose words the classic order view
// writes too, raw: the pass escapes them once; the notes keep their line
// breaks in the two HTML values.
function pg_sw_list_order_proof_rows($proofs)
{
    $rows = array();
    foreach ((array)$proofs as $proof) {
        $sent = ((int)$proof['version'] > 0);
        $rows[] = array(
            '__proof_id'               => $sent ? (string)(int)$proof['proof_id'] : '',
            '__proof_product'          => (string)$proof['product'],
            '__proof_version'          => $sent ? (string)(int)$proof['version'] : '',
            '__proof_version_label'    => $sent ? lang(array('string' => 'Version {var:1}', 'vars' => array((int)$proof['version']))) : '',
            '__proof_sent'             => (string)$proof['sent'],
            '__proof_newest'           => !empty($proof['newest']) ? '1' : '',
            '__proof_status'           => (string)$proof['state'],
            '__proof_status_label'     => (string)$proof['label'],
            '__proof_file_name'        => (string)$proof['file_name'],
            '__proof_file_url'         => (string)$proof['file_url'],
            '__proof_file_gone'        => ($sent && (string)$proof['file_name'] === '') ? pg_order_proof_file_gone_text() : '',
            '__proof_note'             => (string)$proof['note'],
            '__proof_note_html'        => nl2br(h((string)$proof['note'])),
            '__proof_answer'           => (string)$proof['answer'],
            '__proof_answer_note'      => (string)$proof['answer_note'],
            '__proof_answer_note_html' => nl2br(h((string)$proof['answer_note'])),
            '__proof_page_url'         => (string)$proof['page_url'],
            '__proof_page_label'       => ((string)$proof['page_url'] !== '') ? pg_order_proof_open_label((string)$proof['state']) : '',
        );
    }
    return array('order.proofs' => array(0 => $rows));
}

// The rows of the returns lists: array('order.returns' => array(0 =>
// rows), 'order.return_lines' => array(return id => rows)). $returns:
// pg_return_present() rows; $form: what pg_return_actions_html() posts
// with. Words as pg_returns_list_html() writes them, raw: the pass escapes
// them once; the notes keep their line breaks and the customer's moves are
// the forms returns.php builds, both HTML.
function pg_sw_list_order_return_rows($returns, $form)
{
    $out = array('order.returns' => array(), 'order.return_lines' => array());
    foreach ((array)$returns as $return) {
        if (!is_array($return)) continue;
        $id = (int)$return['id'];
        $lines = array();
        foreach ((array)$return['lines'] as $line) {
            // The pieces that come back stand beside the name: every layout
            // prints it.
            $told = pg_return_pieces_told($line);
            $lines[] = array('__return_line_name' => (string)$line['name'] . ($told ? ' (' . implode('; ', $told) . ')' : ''), '__return_line_qty' => (string)(int)$line['quantity']);
        }
        if ($lines) $out['order.return_lines'][$id] = $lines;
        $how = ((string)$return['status'] === 'approved') ? pg_return_how($return) : array('text' => '');
        $asked = (string)$return['requested'];
        // Set only while the label is offered (pg_return_customer_view()).
        $label = isset($return['label_url']) ? (string)$return['label_url'] : '';
        $out['order.returns'][0][] = array(
            '__return_id'                 => (string)$id,
            '__return_title'              => lang(array('string' => 'Return request #{var:1}', 'vars' => array($id))),
            '__return_asked'              => ($asked !== '') ? lang(array('string' => 'Asked on {var:1}', 'vars' => array($asked))) : '',
            '__return_status'             => (string)$return['status'],
            '__return_status_label'       => (string)$return['status_label'],
            '__return_has_lines'          => $lines ? '1' : '',
            '__return_reason'             => (string)$return['reason_label'],
            '__return_customer_note'      => (string)$return['customer_note'],
            '__return_customer_note_html' => nl2br(h((string)$return['customer_note'])),
            '__return_decision_note'      => (string)$return['decision_note'],
            '__return_decision_note_html' => nl2br(h((string)$return['decision_note'])),
            '__return_how'                => $how['text'],
            '__return_code'               => (string)$return['carrier_code'],
            '__return_tracking_number'    => (string)$return['tracking_number'],
            '__return_exchanged'          => ((string)($return['exchange_html'] ?? '') !== '') ? '1' : '',
            '__return_exchange_html'      => (string)($return['exchange_html'] ?? ''),
            '__return_refund_deadline'    => (string)$return['refund_deadline'],
            '__return_actions_html'       => pg_return_actions_html($return, $form),
            '__return_can_mark_sent'      => !empty($return['can_mark_sent']) ? '1' : '',
            '__return_can_withdraw'       => !empty($return['can_withdraw']) ? '1' : '',
            '__return_label_url'          => $label,
            '__return_has_label'          => ($label !== '') ? '1' : '',
        );
    }
    return $out;
}

// The Order View widget's drawn markup with its long words (a product code,
// an answer) breakable inside their place, as on the classic order pages
// (pg_order_long_words_breakable()). The page and each row of its lists come
// here once. What the finish pass still reads is set aside first: the values
// carried for conditions, attributes and lists, and a value with a format
// (^^name^^(%%format%%)), which a box around it would change.
function pg_sw_order_long_words($html)
{
    $html = (string)$html;
    if ($html === '') return '';

    $nonce = preg_quote(pg_sw_marker_nonce(), '~');
    $kept  = array();
    $text  = preg_replace_callback(
        '~<!--(pg-[cl]v:' . $nonce . ':[^>]*?)-->.*?<!--/\\1-->|\^\^[^\^\s<>]+\^\^(?:\(%%.*?%%\))?~s',
        function ($match) use (&$kept) {
            $key = '<!--pg-kept:' . count($kept) . '-->';
            $kept[$key] = $match[0];
            return $key;
        },
        $html
    );
    if ($text === null) return $html;

    return strtr(pg_order_long_words_breakable($text), $kept);
}
