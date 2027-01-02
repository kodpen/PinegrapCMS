<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded by pg_widget_load('list_sources') (includes/fn/widget_load.php): what
// the lists of an order, a member, the cart and the checkout are called and
// which tokens their rows carry. Every page with a list of any kind asks for
// all the sources (pg_sw_list_sources()), so they stand apart from the files
// that read the rows: widgets_lists_order.php, widgets_lists_cart.php and
// widgets_lists_checkout.php, whose heads tell what each list holds.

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
        'order.withdrawals' => array(
            'family'       => 'order',
            'key'          => '__ship_to_key',
            'label'        => lang('Withdrawals of the order'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__withdrawal_id', lang('Withdrawal ID')),
                array('__withdrawal_title', lang('Heading (The whole order, Only some items)')),
                array('__withdrawal_stated', lang('Date stated (Stated on …)')),
                array('__withdrawal_status', lang('Status code (received, handled, refused)')),
                array('__withdrawal_status_label', lang('Status')),
                array('__withdrawal_has_lines', lang('Has products (1 or empty)')),
                array('__withdrawal_reason', lang('Why it was not accepted')),
                array('__withdrawal_reason_html', lang('Why it was not accepted (HTML)')),
                array('__withdrawal_answered', lang('Date answered (Answered on …)')),
            ),
        ),
        'order.withdrawal_lines' => array(
            'family'       => 'order',
            'key'          => '__withdrawal_id',
            'label'        => lang('Products of the withdrawal'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__withdrawal_line_name', lang('Product name')),
                array('__withdrawal_line_qty', lang('Quantity')),
            ),
        ),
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
                array('__subscription_quantity', lang('Quantity')),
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

// The cart source, in pg_sw_list_sources()'s shape.
function pg_sw_list_cart_sources()
{
    return array(
        'cart.items' => array(
            'family'       => 'cart',
            'key'          => '__ship_to_key',
            'label'        => lang('Products in the cart'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__item_id', lang('Row ID (order_items.id)')),
                array('__item_name', lang('Product name (products.name)')),
                array('__item_short_description', lang('Short description (display name)')),
                array('__item_qty', lang('Quantity')),
                array('__item_price', lang('Unit price')),
                array('__item_total', lang('Row total')),
                array('__item_image', lang('Image URL')),
                array('__item_image_alt', lang('Image alt text')),
                array('__item_url', lang('Product detail page URL')),
                array('__item_remove_url', lang('Remove from cart URL')),
            ),
        ),
        // The gift cards of a cart line, one row per unit (at most 100):
        // the cart widget's gift card part (pg_sw_part_cart_item_gift_card())
        // draws a box of controls per card. The controls' names and values
        // are the system's (pg_sw_cart_gift_card_control()).
        'cart.item_gift_cards' => array(
            'family'       => 'cart',
            'key'          => '__item_id',
            'label'        => lang('Gift cards of the item'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__gift_card_number', lang('Number of the gift card')),
                array('__gift_card_count', lang('Number of gift cards')),
                array('__gift_card_field', lang('Name of the card\'s fields')),
                array('__gift_card_email', lang('Recipient Email')),
                array('__gift_card_from_name', lang('From Name')),
                array('__gift_card_message', lang('Message')),
                array('__gift_card_delivery_date', lang('Delivery Date')),
                array('__gift_card_delivery_invalid', lang('Error class of the delivery date')),
                array('__gift_card_delivery_error', lang('Message of the last save')),
            ),
        ),
        // The payment schedule of a cart line whose product lets the
        // customer set it, one row: the cart widget's schedule part
        // (pg_sw_part_cart_item_schedule()) draws its controls, whose names,
        // values and rules are the system's (pg_sw_cart_schedule_control()).
        'cart.item_schedule' => array(
            'family'       => 'cart',
            'key'          => '__item_id',
            'label'        => lang('Payment schedule of the item'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__schedule_item', lang('Number of the cart line')),
                array('__schedule_period', (lang(array('string' => 'Frequency (of payments)', 'if_known' => true)) ?? lang('Frequency'))),
                array('__schedule_payments', lang('Number of Payments')),
                array('__schedule_start', lang('Start Date')),
                array('__schedule_payments_required', lang('Whether the number of payments is required (1 / empty)')),
                array('__schedule_payments_help', lang('The accepted number of payments')),
                array('__schedule_start_shown', lang('Whether the start date may be chosen (1 / empty)')),
                array('__schedule_period_invalid', lang('Error class of the frequency')),
                array('__schedule_payments_invalid', lang('Error class of the number of payments')),
                array('__schedule_start_invalid', lang('Error class of the start date')),
                array('__schedule_period_options_html', lang('Choices of the frequency (HTML)')),
            ),
        ),
        // A cart line's product form, a block per unit when the product
        // asks for one per quantity: the cart widget's product form part
        // (pg_sw_part_cart_item_form()) draws a box per block.
        'cart.item_forms' => array(
            'family'       => 'cart',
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
        // The fields of a product form block, in the product's order. The
        // controls' names, values and whether they are required are the
        // system's (pg_sw_cart_form_control()); __field_control picks which
        // control a field shows.
        'cart.item_form_fields' => array(
            'family'       => 'cart',
            'key'          => '__form_key',
            'label'        => lang('Fields of the product form'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__field_key', lang('Field in the form')),
                array('__field_label', lang('Label')),
                array('__field_control', lang('Control of the field (input, textarea, select, choice, file, info)')),
                array('__field_required', lang('Required (1 or empty)')),
                array('__field_is_info', lang('Information field (1 or empty)')),
                array('__field_has_info', lang('Has an information text (1 or empty)')),
                array('__field_info_html', lang('Information (HTML)')),
                array('__field_name', lang('Name of the control')),
                array('__field_id', lang('ID of the control')),
                array('__field_type', lang('Type of the input')),
                array('__field_value', lang('Value')),
                array('__field_maxlength', lang('Maximum length')),
                array('__field_rows', lang('Rows')),
                array('__field_cols', lang('Columns')),
                array('__field_multiple', lang('Several choices (1 or empty)')),
                array('__field_options_html', lang('Choices of the pick list (HTML)')),
                array('__field_file', lang('Current file')),
                array('__field_file_size', lang('Size of the current file')),
                array('__field_file_url', lang('Address of the current file')),
                array('__field_file_image', lang('Preview of the current file (an image\'s address, or empty)')),
                array('__field_file_remove', lang('Name of the Remove check of the current file')),
                array('__field_accept', lang('The file types an upload takes, for its accept attribute')),
                array('__field_file_takes', lang('Types and largest size an upload takes, in words')),
                array('__field_file_box', lang('What the browser checks a chosen file by')),
                array('__field_control_required', lang('The control is required (1 or empty; not with a kept file)')),
                array('__field_error', lang('Message of the last save')),
            ),
        ),
        // The choices of a radio button or check box field, each a control.
        'cart.item_form_field_options' => array(
            'family'       => 'cart',
            'key'          => '__field_key',
            'label'        => lang('Choices of the field'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__option_label', lang('Label')),
                array('__option_value', lang('Value')),
                array('__option_id', lang('ID of the control')),
                array('__option_name', lang('Name of the control')),
                array('__option_type', lang('Type of the input')),
                array('__option_checked', lang('Chosen (1 or empty)')),
                array('__option_required', lang('Required (1 or empty)')),
            ),
        ),
        // The offers the cart's applied offers box names, and the recurring
        // amount of each payment period: the cart widget's opened parts
        // (pg_cart_part()).
        'cart.offers' => array(
            'family'       => 'cart',
            'key'          => '__ship_to_key',
            'label'        => lang('Offers applied to the cart'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__offer_code', lang('Offer code')),
                array('__offer_text', lang('Offer text')),
            ),
        ),
        'cart.periods' => array(
            'family'       => 'cart',
            'key'          => '__ship_to_key',
            'label'        => lang('Recurring totals by period'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__period_name', lang('Payment Period')),
                array('__period_subtotal', lang('Subtotal')),
            ),
        ),
    );
}

// The checkout sources, in pg_sw_list_sources()'s shape.
function pg_sw_list_checkout_sources()
{
    return array(
        'checkout.offers' => array(
            'family'       => 'checkout',
            'key'          => '__ship_to_key',
            'label'        => lang('Offers applied to the order'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__offer_code', lang('Offer code')),
                array('__offer_text', lang('Offer text')),
            ),
        ),
        'checkout.suggestions' => array(
            'family'       => 'checkout',
            'key'          => '__ship_to_key',
            'label'        => lang('Offers to suggest'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__offer_text', lang('Offer text')),
                array('__offer_action_url', lang('Offer page URL')),
                array('__offer_action_label', lang('Offer button label')),
            ),
        ),
        'checkout.gift_cards' => array(
            'family'       => 'checkout',
            'key'          => '__ship_to_key',
            'label'        => lang('Gift cards applied to the order'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__gift_card_code', lang('Gift card code (masked)')),
                array('__gift_card_amount', lang('Amount taken from the card')),
                array('__gift_card_balance', lang('Remaining Balance')),
                array('__gift_card_balance_html', lang('Remaining balance (HTML)')),
                array('__gift_card_remove_url', lang('Remove gift card URL')),
            ),
        ),
        'checkout.recipients' => array(
            'family'       => 'checkout',
            'key'          => '__ship_to_key',
            'label'        => lang('Recipients in the cart'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__ship_to_key', lang('Recipient in the order')),
                array('__recipient_index', lang('Recipient number')),
                array('__recipient_name', lang('Recipient name')),
                array('__recipient_address_first_name', lang('Recipient First Name')),
                array('__recipient_address_last_name', lang('Recipient Last Name')),
                array('__recipient_address_company', lang('Company')),
                array('__recipient_address_address_1', lang('Address line 1')),
                array('__recipient_address_address_2', lang('Address line 2')),
                array('__recipient_address_city', lang('City')),
                array('__recipient_address_state', lang('State / Province')),
                array('__recipient_address_zip_code', lang('Zip Code')),
                array('__recipient_address_country', lang('Country')),
                array('__recipient_address_phone_number', lang('Phone')),
                array('__ship_to_item_count', lang('Number of items')),
            ),
        ),
        'checkout.periods' => array(
            'family'       => 'checkout',
            'key'          => '__ship_to_key',
            'label'        => lang('Recurring payments by period'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__period_name', lang('Payment Period')),
                array('__period_subtotal', lang('Subtotal')),
                array('__period_tax', lang('Tax')),
                array('__period_total', lang('Total')),
                array('__period_stored', lang('Payment period, as stored')),
                array('__period_subtotal_html', lang('Subtotal (HTML)')),
                array('__period_tax_html', lang('Tax (HTML)')),
                array('__period_total_html', lang('Total (HTML)')),
            ),
        ),
        // The order preview's recipients and their items (its only): the
        // recipient's id is the key the lines read, a line's id the key its
        // gift cards read (pg_op_list_rows()).
        'checkout.ship_tos' => array(
            'family'       => 'checkout',
            'key'          => '__ship_to_key',
            'label'        => lang('Recipients to ship to'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__ship_to_key', lang('Recipient in the order')),
                array('__ship_to_heading', lang('Shipped to an address (1 or empty)')),
                array('__ship_to_name', lang('Ship to')),
                array('__ship_to_person', lang('Recipient name')),
                array('__ship_to_address', lang('Address')),
                array('__ship_to_arrival', lang('Requested Arrival Date')),
                array('__ship_to_method', lang('Shipping Method')),
                array('__ship_to_cost_html', lang('Shipping cost (HTML)')),
                array('__ship_to_has_cost', lang('Has a shipping cost (1 or empty)')),
                array('__ship_to_update_url', lang('Change address URL')),
                array('__ship_to_form_html', lang('Custom shipping form answers (HTML)')),
                array('__ship_to_has_form', lang('Has custom shipping form answers (1 or empty)')),
                array('__ship_to_today', lang('Has items charged today (1 or empty)')),
                array('__ship_to_today_products', lang('Has products charged today, not donations alone (1 or empty)')),
                array('__ship_to_recurring', lang('Has recurring items (1 or empty)')),
                array('__ship_to_recurring_products', lang('Has recurring products, not donations alone (1 or empty)')),
                array('__ship_to_recurring_only', lang('Has recurring items and none charged today (1 or empty)')),
                array('__ship_to_complete', lang('Its shipping is chosen (1 or empty)')),
                array('__ship_to_method_description', lang('Description of the shipping method')),
                array('__ship_to_method_alone', lang('The shipping method has no description (1 or empty)')),
                array('__ship_to_form', lang('Has a custom shipping form (1 or empty)')),
                array('__ship_to_form_title', lang('Title of the custom shipping form')),
                array('__ship_to_answered', lang('The custom shipping form is answered (1 or empty)')),
                array('__answers_key', lang('Form in the order')),
            ),
        ),
        'checkout.lines' => array(
            'family'       => 'checkout',
            'key'          => '__ship_to_key',
            'label'        => lang('Items of the recipient'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__line_key', lang('Item in the order')),
                array('__line_title_html', lang('Product description (HTML)')),
                array('__line_name', lang('Product')),
                array('__line_qty', lang('Quantity')),
                array('__line_price_html', lang('Price (HTML)')),
                array('__line_has_price', lang('Has a price (1 or empty)')),
                array('__line_amount_html', lang('Amount (HTML)')),
                array('__line_stock_html', lang('Out of stock message (HTML)')),
                array('__line_has_stock_note', lang('Out of stock (1 or empty)')),
                array('__line_preorder_label', lang('Pre-order note')),
                array('__line_customer_quantity_label', lang('Maximum for one customer')),
                array('__line_event', lang('Event')),
                array('__line_event_dates', lang('Event dates')),
                array('__line_recurring', lang('Payment schedule')),
                array('__line_forms_html', lang('Product form answers (HTML)')),
                array('__line_has_forms', lang('Has product form answers (1 or empty)')),
                array('__line_today', lang('Charged today (1 or empty)')),
                array('__line_in_recurring', lang('Charged again in each period (1 or empty)')),
                array('__line_recurring_only', lang('Recurring and not charged today (1 or empty)')),
                array('__line_short_text', lang('Short description, as stored')),
                array('__line_description_html', lang('Full description (HTML)')),
                array('__line_image', lang('Image URL')),
                array('__line_no_image', lang('Has no image (1 or empty)')),
                array('__line_event_dates_html', lang('Event dates (HTML)')),
                array('__line_schedule', lang('Shows its payment schedule (1 or empty)')),
                array('__line_period', lang('Payment period, as stored')),
                array('__line_product_period', lang('Payment period of the product, as stored')),
                array('__line_payments', lang('Number of Payments')),
                array('__line_no_limit', lang('No limit of payments (1 or empty)')),
                array('__line_start', lang('Start Date')),
                array('__line_gift_card', lang('Is a gift card (1 or empty)')),
                array('__line_card_count', lang('Number of gift cards')),
                array('__line_several_cards', lang('Has several gift cards (1 or empty)')),
                array('__line_form', lang('Has a product form (1 or empty)')),
                array('__line_form_title', lang('Form name')),
                array('__line_form_count', lang('Number of forms')),
                array('__line_several_forms', lang('Has several forms (1 or empty)')),
            ),
        ),
        'checkout.line_gift_cards' => array(
            'family'       => 'checkout',
            'key'          => '__line_key',
            'label'        => lang('Gift cards of the item'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__line_card_number', lang('Gift card number')),
                array('__line_card_email', lang('Recipient Email')),
                array('__line_card_from', lang('From')),
            ),
        ),
        // Every gift card of the item, the item's forms, and the answers of a
        // form: a recipient's or an item's, whose row carries their key.
        'checkout.line_cards' => array(
            'family'       => 'checkout',
            'key'          => '__line_key',
            'label'        => lang('All gift cards of the item'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__line_gift_number', lang('Gift card number')),
                array('__line_gift_number_text', lang('Number of the gift card among the item\'s')),
                array('__line_gift_email', lang('Recipient Email')),
                array('__line_gift_from', lang('From')),
                array('__line_gift_message_html', lang('Message (HTML)')),
                array('__line_gift_now', lang('Delivered at once (1 or empty)')),
                array('__line_gift_delivery', lang('Delivery Date')),
            ),
        ),
        'checkout.line_forms' => array(
            'family'       => 'checkout',
            'key'          => '__line_key',
            'label'        => lang('Forms of the item'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__answers_key', lang('Form in the order')),
                array('__line_form_number', lang('Number of the form')),
                array('__line_form_number_text', lang('Number of the form among the item\'s')),
            ),
        ),
        'checkout.answers' => array(
            'family'       => 'checkout',
            'key'          => '__answers_key',
            'label'        => lang('Answers of the form'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__answer_is_info', lang('Information field (1 or empty)')),
                array('__answer_is_field', lang('Answered field (1 or empty)')),
                array('__answer_info_html', lang('Information (HTML)')),
                array('__answer_label', lang('Label')),
                array('__answer_label_html', lang('Label (HTML)')),
                array('__answer_html', lang('Answer (HTML)')),
            ),
        ),
    );
}

// The Shipping Method widget's own source, in pg_sw_list_sources()'s shape. The list
// reads ^^__ship_to_key^^, always 0 here: the page has one recipient.
function pg_sw_list_shipping_sources()
{
    return array(
        'shipping.items' => array(
            'family'       => 'shipping',
            'key'          => '__ship_to_key',
            'label'        => lang('Items of the recipient'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__item_short_description', lang('Short description (display name)')),
                array('__item_qty', lang('Quantity')),
                array('__item_total', lang('Row total')),
                array('__item_restriction', lang('Why the item cannot be sent to the address (empty when it can)')),
                array('__item_remove_url', lang('Remove from cart URL')),
                array('__item_take_out_url', lang('Remove from cart URL, on every item')),
                array('__item_name', lang('Product name (products.name)')),
                array('__item_short_text', lang('Short description, as stored')),
                array('__item_description_html', lang('Full description (HTML)')),
                array('__item_image', lang('Image URL')),
                array('__item_no_image', lang('Has no image (1 or empty)')),
                array('__item_price_html', lang('Price (HTML)')),
                array('__item_amount_html', lang('Amount (HTML)')),
                array('__item_stock_html', lang('Out of stock message (HTML)')),
                array('__item_preorder_label', lang('Pre-order note')),
                array('__item_event', lang('Event')),
                array('__item_event_dates_html', lang('Event dates')),
                array('__item_row_class', lang('Row class (danger when the item cannot be sent to the address)')),
            ),
        ),
    );
}
