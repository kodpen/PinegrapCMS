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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php');

function get_view_order_screen_content($properties)
{
    // An order kept in another currency than the base prints in it, as
    // charged, not converted into the visitor's currency.
    $order_id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
    $display = pg_order_display_begin($order_id);
    $output = get_view_order_screen_body($properties);
    pg_order_display_end($display);

    return $output;
}

function get_view_order_screen_body($properties)
{
    // The id is used in SQL, session comparisons and links below, so keep it an
    // integer. An id sent as an array counts as not given (it would read as order 1).
    $order_id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
    // The default screen (forms.php, a site without a View Order page) passes
    // no page, so there is no id and no device type.
    $page_id = $properties['page_id'] ?? '';

    // These are only added to / set further below under some conditions, but they are always
    // read when the totals and the layout are assembled.
    $subtotal = 0;
    $grand_tax = 0;
    // The lines charged today, for their tax after the order discount
    // (pg_order_items_charged_tax()).
    $charged_item_ids = array();
    $grand_shipping = 0;
    $order_discount = 0;
    $output_shipping = '';
    $output_discount = '';
    $output_grand_tax = '';
    $output_grand_shipping = '';
    $output_delete_button = '';

    // Both are only ever appended to, inside loops that do not run for every
    // order, so they have to start out empty.
    $output_ship_tos = '';
    $output_recurring_ship_tos = '';

    // Set while the order's items are listed, which does not happen for an
    // order without items, but read for the totals and the layout either way.
    $recurring_products_exist = false;
    $applied_offers = array();
    $output_recurring_products = '';

    $device_type = $properties['device_type'] ?? '';



    // A page that is not set up as an order receipt has no properties row, so this can be null.
    $properties = get_page_type_properties($page_id, 'order receipt');

    $product_description_type = isset($properties['product_description_type']) ? $properties['product_description_type'] : '';

    $layout_type = get_layout_type($page_id);

    $form = new liveform('view_order');



    // What was cancelled or given back since the order was placed, each once
    // the schema has it.
    $state_columns = '';

    foreach (array('refunded_amount', 'refund_status', 'cancellation_reason', 'gift_card_short') as $state_column) {
        if (pg_schema_has('orders', $state_column)) {
            $state_columns .= 'orders.' . $state_column . ', ';
        }
    }

    // get order info that we will need to use below
    $query =
        "SELECT
            orders.id,
            orders.status,
            orders.order_number,
            orders.order_date,
            orders.billing_salutation,
            orders.billing_first_name,
            orders.billing_last_name,
            orders.billing_company,
            orders.billing_address_1,
            orders.billing_address_2,
            orders.billing_city,
            orders.billing_state,
            orders.billing_zip_code,
            orders.billing_country,
            orders.billing_phone_number,
            orders.billing_fax_number,
            orders.billing_email_address,
            orders.custom_field_1,
            orders.custom_field_2,
            orders.po_number,
            orders.tax_exempt,
            orders.discount_offer_id,
            orders.discount,
            orders.tax,
            orders.total,
            orders.gift_card_discount,
            orders.surcharge,
            orders.payment_installment,
            orders.installment_charges,
            orders.payment_method,
            orders.transaction_id,
            " . (pg_schema_has('orders', 'paid_at') ? 'orders.paid_at,' : '') . "
            " . $state_columns . "
            orders.card_type,
            orders.card_number,
            orders.cardholder,
            orders.shipping,
            orders.user_id,
            orders.reference_code
        FROM orders
        WHERE
            (orders.id = ?)";
    $result = db_q($query, array((string) $order_id)) or output_error('Query failed.');
    
    // If the user came from the control panel, then there is no order to show, so return the
    // placeholder notice right away instead of running the order and ownership checks below.
    if ((isset($_GET['from']) == true) && (($_GET['from'] ?? '') == 'control_panel')) {
        $form->add_notice(lang('Order information will be displayed here when this page is linked to from a My Account Page Type.'));
        $output = $form->output_notices();
        $form->remove();

        return
            '<div class="software_order_view">
                ' . $output . '
            </div>';
    }

    // if the order was not found, output error
    if (mysqli_num_rows($result) == 0) {
        output_error(lang('The order could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
    }

    $row = mysqli_fetch_assoc($result);

    $order_number = $row['order_number'];
    $status = $row['status'];
    $order_date = $row['order_date'];
    $billing_salutation = $row['billing_salutation'];
    $billing_first_name = $row['billing_first_name'];
    $billing_last_name = $row['billing_last_name'];
    $billing_company = $row['billing_company'];
    $billing_address_1 = $row['billing_address_1'];
    $billing_address_2 = $row['billing_address_2'];
    $billing_city = $row['billing_city'];
    $billing_state = $row['billing_state'];
    $billing_zip_code = $row['billing_zip_code'];
    // Named in the visitor's language from the stored code, also when the
    // country was deleted after the order.
    $billing_country = pg_geo_country_label_site($row['billing_country']);
    $billing_phone_number = $row['billing_phone_number'];
    $billing_fax_number = $row['billing_fax_number'];
    $billing_email_address = $row['billing_email_address'];
    $custom_field_1 = $row['custom_field_1'];
    $custom_field_2 = $row['custom_field_2'];
    $po_number = $row['po_number'];
    $tax_exempt = $row['tax_exempt'];
    $discount_offer_id = $row['discount_offer_id'];
    $gift_card_discount = $row['gift_card_discount'] / 100;
    $surcharge = $row['surcharge'] / 100;
    $payment_installment = $row['payment_installment'];
    $installment_charges = $row['installment_charges'] / 100;
    $payment_method = pg_order_payment_method_shown(array('id' => $order_id) + $row);
    $card_type = $row['card_type'];
    $card_number = $row['card_number'];
    $cardholder = $row['cardholder'];

    // A payment the service has not settled yet (a bank debit still
    // processing, a PayPal payment under review).
    $payment_confirming_note = pg_order_payment_confirming_note($row);
    $order_user_id = $row['user_id'];
    $reference_code = $row['reference_code'];

    // The discount, tax and total the order was charged, or the visitor's
    // cart's discount while it is not placed (pg_order_page_figures()).
    $figures = pg_order_page_figures($row, $_SESSION['ecommerce'] ?? array());

    $output_order_state = pg_order_page_state_html($row);

    // A bank transfer that came only in part.
    $output_order_state .= pg_order_part_payment_notice(pg_order_part_payment_of($row));

    // Where the money of a bank transfer still awaited goes.
    $output_order_state .= pg_transfer_order_html($order_id);

    // The shipping the order was charged stays after Shipping is switched off.
    $shipping_shown = pg_order_view_shipping_shown(ECOMMERCE_SHIPPING, $row);

    // get user id for user
    $query = "SELECT user_id FROM user WHERE user_username = ?";
    $result = db_q($query, array((string) ($_SESSION['sessionusername'] ?? ''))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $user_id = $row['user_id'] ?? null;

    // if order user id is different than user id, output error
    if (!pg_order_view_owner_matches($order_user_id, $user_id)) {
        output_error(lang('You do not have access to this order.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // The order's returns (includes/fn/returns.php), for the signed-in account
    // that owns the order and never in a page drawn as an e-mail. A request, a
    // withdrawal or a parcel sent back is posted to order_return.php, which
    // answers through liveform 'order_receipt' (the order view widget's
    // messages node) and sends the customer back here. This screen's own
    // liveform 'view_order' is shared with the panel's order screens and is
    // not printed by the system layout, so the answer is not moved there.
    $render_context = function_exists('pg_sw_render_context') ? pg_sw_render_context() : array();
    $output_return_messages = '';
    $output_returns = '';

    if (pg_return_classic_visible(defined('USER_ID') ? USER_ID : 0, $order_user_id, !empty($render_context['email']))) {
        $return_answer = new liveform('order_receipt');
        $output_return_messages = $return_answer->get_messages();
        // A refused request's values, read before remove() drops them.
        $return_sent = pg_return_form_sent($return_answer->get_field_value('return_request'), $order_id);
        $return_answer->remove();

        $output_returns = pg_return_classic_block($order_id, REQUEST_URL, $return_sent);
    }

    // prepare shipped quantity variables
    $shipped_quantities_exist = FALSE;
    $output_shipped_quantity_heading_cell = '';
    
    // the number of shipped quantity columns will either be 0 or 1 and will be used to set colspans
    $number_of_shipped_quantity_columns = 0;
    
    // if the order is complete, then continue to check if there are shipped quantities
    if ($status != 'incomplete') {
        $query =
            "SELECT COUNT(*)
            FROM order_items
            WHERE
                (order_id = ?)
                AND (show_shipped_quantity = '1')";
        $result = db_q($query, array((string) $order_id)) or output_error('Query failed.');
        $row = mysqli_fetch_row($result);
        
        // if there is at least one order item where shipped quantities will be shown, then set various values for that
        if ($row[0] > 0) {
            $shipped_quantities_exist = TRUE;
            $output_shipped_quantity_heading_cell = pg_order_view_shipped_heading_cell();
            $number_of_shipped_quantity_columns = 1;
        }
    }






    // Without a View Order page there is no layout setting: the system layout
    // draws the order, as on the other default screens (get_login.php).
    if ($layout_type == 'system' || !$layout_type) {

        // set shipping to false until we find out that this is a shipping order
        $shipping = false;
        
        // get all ship tos
        $query = "SELECT DISTINCT ship_to_id FROM order_items WHERE order_id = ? ORDER BY ship_to_id";
        $result = db_q($query, array((string) $order_id)) or output_error('Query failed.');

        $ship_tos = array();

        // foreach ship to, add ship to to array
        while ($row = mysqli_fetch_assoc($result)) {
            $ship_tos[] = $row['ship_to_id'];
        }
        
        // if there is at least one product in cart
        if ($ship_tos) {
            // set recurring to false before we check all products for recurring
            $recurring_products_exist = false;
            
            // intialize payment periods array that we will use to store data about payment periods for recurring products
            $payment_periods = array(
                'Monthly' => '',
                'Weekly' => '',
                'Every Two Weeks' => '',
                'Twice every Month' => '',
                'Every Four Weeks' => '',
                'Quarterly' => '',
                'Twice every Year' => '',
                'Yearly' => '');
            
            foreach ($payment_periods as $key => $value) {
                $payment_periods[$key] = array(
                    'exists' => false,
                    'subtotal' => 0,
                    'tax' => 0);
            }
            
            $applied_offers = array();
            
            // loop through all ship tos
            foreach ($ship_tos as $ship_to_id) {
                // get ship to information
                $query =
                    "SELECT
                        ship_tos.ship_to_name,
                        ship_tos.salutation,
                        ship_tos.first_name,
                        ship_tos.last_name,
                        ship_tos.company,
                        ship_tos.address_1,
                        ship_tos.address_2,
                        ship_tos.city,
                        ship_tos.state,
                        ship_tos.zip_code,
                        ship_tos.country,
                        ship_tos.address_verified,
                        ship_tos.arrival_date,
                        ship_tos.arrival_date_id,
                        ship_tos.shipping_method_id,
                        ship_tos.shipping_method_code,
                        shipping_methods.name as shipping_method_name,
                        shipping_methods.description as shipping_method_description,
                        ship_tos.shipping_cost,
                        ship_tos.original_shipping_cost,
                        ship_tos.offer_id
                    FROM ship_tos
                    LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id
                    WHERE ship_tos.id = ?";
                
                $result = db_q($query, array((string) (int) $ship_to_id)) or output_error('Query failed.');
                $row = mysqli_fetch_assoc($result);
                $ship_to_name = $row['ship_to_name'] ?? '';
                $salutation = $row['salutation'] ?? '';
                $first_name = $row['first_name'] ?? '';
                $last_name = $row['last_name'] ?? '';
                $company = $row['company'] ?? '';
                $address_1 = $row['address_1'] ?? '';
                $address_2 = $row['address_2'] ?? '';
                $city = $row['city'] ?? '';
                $state = $row['state'] ?? '';
                $zip_code = $row['zip_code'] ?? '';
                $country = $row['country'] ?? '';
                $address_verified = $row['address_verified'] ?? '';
                $arrival_date = $row['arrival_date'] ?? '';
                $arrival_date_id = $row['arrival_date_id'] ?? '';
                $shipping_method_id = $row['shipping_method_id'] ?? '';
                $shipping_method_code = $row['shipping_method_code'] ?? '';
                $shipping_method_name = $row['shipping_method_name'] ?? '';
                $shipping_method_description = $row['shipping_method_description'] ?? '';
                $shipping_cost = ($row['shipping_cost'] ?? 0) / 100;
                $original_shipping_cost = ($row['original_shipping_cost'] ?? 0) / 100;
                $ship_to_offer_id = $row['offer_id'] ?? '';
                
                // Named in the visitor's language from the stored code, also when the
                // country was deleted after the order.
                $country = pg_geo_country_label_site($country);
                
                // if this shipping address is verified, then convert salutation and country to all uppercase
                if ($address_verified == 1) {
                    $salutation = mb_strtoupper($salutation);
                    $country = mb_strtoupper($country);
                }

                // get all order items in order for this ship to
                $query =
                    "SELECT
                        order_items.id,
                        order_items.product_id,
                        order_items.product_name,
                        order_items.quantity,
                        order_items.price,
                        order_items.tax_total,
                        order_items.offer_id,
                        order_items.discounted_by_offer,
                        order_items.recurring_payment_period,
                        order_items.recurring_number_of_payments,
                        order_items.recurring_start_date,
                        order_items.calendar_event_id,
                        order_items.show_shipped_quantity,
                        order_items.shipped_quantity,
                        order_items.recurrence_number,
                        products.short_description,
                        products.full_description,
                        products.price as product_price,
                        products.recurring,
                        products.recurring_schedule_editable_by_customer,
                        products.selection_type,
                        products.gift_card,
                        products.form,
                        products.form_name,
                        products.form_label_column_width,
                        products.form_quantity_type
                    FROM order_items
                    LEFT JOIN products ON order_items.product_id = products.id
                    WHERE
                        (order_items.order_id = ?)
                        AND (order_items.ship_to_id = ?)
                    ORDER BY order_items.id";
                $result = db_q($query, array((string) $order_id, (string) $ship_to_id)) or output_error('Query failed.');

                $order_items = array();

                // loop through order items in order to add them to array
                while ($row = mysqli_fetch_assoc($result)) {
                    $order_items[] = $row;
                }

                $output_products = '';
                $output_recurring_products = '';

                // initialize variables to determine which types of products are being displayed
                // these variables will be used later to determine column heading labels
                $non_donations_exist_in_non_recurring = false;
                $non_donations_exist_in_recurring = false;
                $donations_exist_in_non_recurring = false;
                $donations_exist_in_recurring = false;
                $row_count = 1;

                // loop through order items
                foreach ($order_items as $order_item) {
                    $order_item_id = $order_item['id'];
                    $product_id = $order_item['product_id'];
                    $name = $order_item['product_name'];
                    $quantity = $order_item['quantity'];
                    $product_price = $order_item['price'] / 100;
                    $product_tax = $order_item['tax_total'] / 100;
                    $offer_id = $order_item['offer_id'];
                    $discounted_by_offer = $order_item['discounted_by_offer'];
                    $recurring_payment_period = $order_item['recurring_payment_period'];
                    $recurring_number_of_payments = $order_item['recurring_number_of_payments'];
                    $recurring_start_date = $order_item['recurring_start_date'];
                    $calendar_event_id = $order_item['calendar_event_id'];
                    $recurrence_number = $order_item['recurrence_number'];
                    $short_description = $order_item['short_description'];
                    $full_description = $order_item['full_description'];
                    $original_product_price = $order_item['product_price'] / 100;
                    $recurring = $order_item['recurring'];
                    $recurring_schedule_editable_by_customer = $order_item['recurring_schedule_editable_by_customer'];
                    // Only selected for recurring products.
                    $start = $order_item['start'] ?? '';
                    $payment_period = $order_item['payment_period'] ?? '';
                    $selection_type = $order_item['selection_type'];
                    $gift_card = $order_item['gift_card'];
                    $form = $order_item['form'];
                    $form_name = $order_item['form_name'];
                    $form_label_column_width = $order_item['form_label_column_width'];
                    $form_quantity_type = $order_item['form_quantity_type'];
                    $show_shipped_quantity = $order_item['show_shipped_quantity'];
                    $shipped_quantity = $order_item['shipped_quantity'];
                    

                    $output_shipped_quantity_cell = '';
            
                    // if shipped quantities exist in this order, then output shipped quantity cell
                    if ($shipped_quantities_exist == TRUE) {
                        // if this order item has a shipped quantity, then output it
                        if ($show_shipped_quantity == 1) {
                            $output_shipped_quantity_cell = '<td class="mobile_left" style="vertical-align: top; text-align: center; white-space: nowrap; margin-left: .5em">(' . pg_format_number($shipped_quantity, 0) . ')</td>';
                            
                        // else this order item does not have a shipped quantity, so output empty cell
                        } else {
                            $output_shipped_quantity_cell = '<td class="mobile_left" style="vertical-align: top; text-align: center; white-space: nowrap;">-</td>';
                        }
                    }

                    // if the product description type for this order receipt page is full description, then use the full description
                    if ($product_description_type == 'full_description') {
                        $output_description = $full_description;

                    // else the product description type is short description, so use the short description
                    } else {
                        $output_description = h($short_description);
                    }
                    
                    // if calendars is enabled and this order item is for a calendar event reservation, then add calendar event name and date and time range to the description
                    if ((CALENDARS == TRUE) && ($calendar_event_id != 0)) {
                        $calendar_event = get_calendar_event($calendar_event_id, $recurrence_number);
                        
                        $output_description .=
                            '<p>
                                ' . h($calendar_event['name']) . '<br />
                                ' . $calendar_event['date_and_time_range'] . '
                            </p>';
                    }
                    
                    // if order item is a donation, do not display quantity
                    if ($selection_type == 'donation') {
                        $output_quantity = '';
                    
                    // else order is not a donation, so output quantity
                    } else {
                        $output_quantity = $quantity;
                    }

                    // if order item is a donation, do not display price
                    if ($selection_type == 'donation') {
                        $output_product_price = '';
                        
                    // else the order item is not a donation, so prepare to output price
                    } else {
                        // assume that the order item is not discounted, until we find out otherwise
                        $discounted = FALSE;

                        // if the order item is discounted, then prepare to show that
                        if ($discounted_by_offer == 1) {
                            $discounted = TRUE;
                        }
                        
                        $original_minor = pg_order_line_original($status, $order_date, $product_id, $original_product_price * 100, $product_price * 100, $discounted);
                        $output_product_price = pg_order_line_price_output($original_minor, $product_price * 100, $original_minor !== null, 'html');
                    }

                    $total_price = $product_price * $quantity;
                    // tax_total already covers the line, so no quantity here.
                    $total_tax = $product_tax;
                    
                    // assume that we don't need to output a recurring schedule fieldset, until we find out otherwise
                    $output_recurring_schedule_fieldset = '';
                    
                    // if the product is a recurring product and the recurring schedule is editable by the customer, then output recurring schedule fieldset
                    if (($recurring == 1) && ($recurring_schedule_editable_by_customer == 1)) {
                        // if the number of payments is set to 0, then change value to [no limit]
                        if ($recurring_number_of_payments == 0) {
                            $output_recurring_number_of_payments = '[no limit]';
                            
                        // else the number of payments is greater than 0, so show value
                        } else {
                            $output_recurring_number_of_payments = pg_format_number($recurring_number_of_payments, 0);
                        }
                        
                        // determine if start row should be outputted
                        $output_start_date_row = '';
                        
                        // if credit/debit card payment method is not enabled or the payment gateway is not ClearCommerce, then output start date row
                        if ((ECOMMERCE_CREDIT_DEBIT_CARD == false) || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')) {
                            $output_start_date_row =
                                '<tr>
                                    <td>' . h(lang('Start Date')) . ':</td>
                                    <td>' . get_absolute_time(array('timestamp' => strtotime($recurring_start_date), 'type' => 'date', 'size' => 'long')) . '</td>
                                </tr>';
                        }
                        
                        $output_recurring_schedule_fieldset =
                            '<fieldset class="software_fieldset">
                                <legend class="software_legend">' . h(lang('Payment Schedule')) . '</legend>
                                    <table>
                                        <tr>
                                            <td>' . h(lang('Frequency')) . ':</td>
                                            <td>' . $recurring_payment_period . '</td>
                                        </tr>
                                        <tr>
                                            <td>' . h(lang('Number of Payments')) . ':</td>
                                            <td>' . $output_recurring_number_of_payments . '</td>
                                        </tr>
                                        ' . $output_start_date_row . '
                                    </table>
                            </fieldset>';
                    }

                    $output_gift_cards = '';
                    
                    // If this order item is a gift card, then output gift card data.
                    if ($gift_card == 1) {
                        // If the quantity is 100 or less, then set the number of gift cards to the quantity.
                        if ($quantity <= 100) {
                            $number_of_gift_cards = $quantity;
                            
                        // Otherwise the quantity is greater than 100, so set the number of gift cards to 100.
                        // We do this in order to prevent a ton of forms from appearing and causing a slowdown.
                        } else {
                            $number_of_gift_cards = 100;
                        }
                        
                        // Loop through all quantities in order to output data for each gift card.
                        for ($quantity_number = 1; $quantity_number <= $number_of_gift_cards; $quantity_number++) {
                            $output_legend_quantity_number = '';
                            
                            // If number of gift cards is greater than 1, then add quantity number to legend.
                            if ($number_of_gift_cards > 1) {
                                $output_legend_quantity_number .= ' (' . lang(array('string' => '{var:1} of {var:2}', 'vars' => array($quantity_number, $number_of_gift_cards))) . ')';
                            }

                            // Get gift card data from database.
                            $order_item_gift_card = db_item(
                                "SELECT
                                    id,
                                    from_name,
                                    recipient_email_address,
                                    message,
                                    delivery_date
                                FROM order_item_gift_cards
                                WHERE
                                    (order_item_id = '" . $order_item_id . "')
                                    AND (quantity_number = '" . $quantity_number . "')");

                            $output_delivery_date = '';

                            if ($order_item_gift_card['delivery_date'] == '0000-00-00') {
                                $output_delivery_date = lang('Immediate');

                            } else {
                                $output_delivery_date = get_absolute_time(array('timestamp' => strtotime($order_item_gift_card['delivery_date']), 'type' => 'date', 'size' => 'long'));
                            }
                            
                            $output_gift_cards .=
                                '<fieldset class="software_fieldset" style="margin-bottom: 1em">
                                    <legend class="software_legend">' . h(lang('Gift Card')) . $output_legend_quantity_number . '</legend>
                                        <table>
                                            <tr>
                                                <td>' . h(lang('Amount')) . ':</td>
                                                <td><strong>' . prepare_price_for_output($product_price * 100, false, $discounted_price = '', 'html') . '</strong></td>
                                            </tr>
                                            <tr>
                                                <td>' . h(lang('Recipient Email')) . ':</td>
                                                <td>' . h($order_item_gift_card['recipient_email_address']) . '</td>
                                            </tr>
                                            <tr>
                                                <td>' . h(lang('Your Name')) . ':</td>
                                                <td>' . h($order_item_gift_card['from_name']) . '</td>
                                            </tr>
                                            <tr>
                                                <td style="vertical-align: top">' . h(lang('Message')) . ':</td>
                                                <td>' . nl2br(h($order_item_gift_card['message'])) . '</td>
                                            </tr>
                                            <tr>
                                                <td>' . h(lang('Delivery Date')) . ':</td>
                                                <td>' . $output_delivery_date . '</td>
                                            </tr>
                                        </table>
                                </fieldset>';
                        }
                    }
                    
                    // assume that there is not a form to output until we find out otherwse
                    $output_forms = '';
                    
                    // if there is a form for this product, then prepare to output form
                    if ($form == 1) {
                        // if there should be one form per quantity, then set the number of forms to the quantity of this order item
                        if ($form_quantity_type == 'One Form per Quantity') {
                            // if the quantity is 100 or less, then set the number of forms to the quantity
                            if ($quantity <= 100) {
                                $number_of_forms = $quantity;
                                
                            // else the quantity is greater than 100, so set the number of forms to 100
                            } else {
                                $number_of_forms = 100;
                            }
                            
                        // else there should be one form per product, so set the number of forms to 1
                        } elseif ($form_quantity_type == 'One Form per Product') {
                            $number_of_forms = 1;
                        }
                        
                        // create loop in order to output all forms
                        for ($quantity_number = 1; $quantity_number <= $number_of_forms; $quantity_number++) {
                            $output_legend_content = '';
                            
                            // if there is a form name, then add form name to legend
                            if ($form_name != '') {
                                $output_legend_content .= h($form_name);
                            }
                            
                            // if number of forms is greater than 1, then add quantity number to legend
                            if ($number_of_forms > 1) {
                                $output_legend_content .= ' (' . lang(array('string' => '{var:1} of {var:2}', 'vars' => array($quantity_number, $number_of_forms))) . ')';
                            }
                            
                            $output_legend = '';
                            
                            // if the legend content is not blank, then output a legend
                            if ($output_legend_content != '') {
                                $output_legend = '<legend class="software_legend">' . $output_legend_content . '</legend>';
                            }
                            
                            $output_forms .=
                                '<fieldset class="software_fieldset" style="margin-bottom: 1em">
                                    ' . $output_legend . '
                                        <table>
                                            ' . get_submitted_product_form_content_with_form_fields($order_item_id, $quantity_number) . '
                                        </table>
                                </fieldset>';
                        }
                    }
                    
                    // if product is not a recurring product or if start date is less than or equal to the order date and payment gateway is not ClearCommerce, then it is in the non-recurring order
                    if (
                        ($recurring == 0)
                        ||
                        (
                            ($recurring_start_date <= date('Y-m-d', $order_date))
                            && ((ECOMMERCE_CREDIT_DEBIT_CARD == false) || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce'))
                        )
                    ) {
                        $in_nonrecurring = true;
                        
                    } else {
                        $in_nonrecurring = false;
                    }

                    // if product is in non-recurring order
                    if ($in_nonrecurring) {
                        $subtotal = $subtotal + $total_price;
                        $charged_item_ids[] = $order_item['id'];
                        $grand_tax = $grand_tax + $total_tax;
                        
                        $output_recurring_schedule_row = '';
                        
                        // if there is a recurring schedule fieldset to output, then prepare row
                        if ($output_recurring_schedule_fieldset != '') {
                            $output_recurring_schedule_row =
                                '<tr class="products data row_' . ($row_count % 2) . '">
                                    <td class="mobile_hide">&nbsp;</td>
                                    <td colspan="4">
                                        ' . $output_recurring_schedule_fieldset . '
                                    </td>
                                </tr>';
                        }

                        $output_gift_card_row = '';
                        
                        // If there is a gift card to output, then output row for it.
                        if ($output_gift_cards != '') {
                            $output_gift_card_row =
                                 '<tr class="products data row_' . ($row_count % 2) . '">
                                    <td class="mobile_hide">&nbsp;</td>
                                    <td colspan="4">
                                        ' . $output_gift_cards . '
                                    </td>
                                </tr>';
                        }
                        
                        $output_form_row = '';
                        
                        // if there is a form to output, then prepare form row
                        if ($output_forms != '') {
                            $output_form_row =
                                '<tr class="products data row_' . ($row_count % 2) . '">
                                    <td class="mobile_hide">&nbsp;</td>
                                    <td colspan="4">
                                        ' . $output_forms . '
                                    </td>
                                </tr>';
                        }

                        $output_products .=
                            '<tr class="products data row_' . ($row_count % 2) . '">
                                <td class="mobile_left" style="vertical-align: top">' . h($name) . '</td>
                                <td class="mobile_right mobile_width" style="vertical-align: top">' . $output_description . '</td>';

                        // if donation product, output empty cells for quantity and price and hide any styling from mobile
                        if ($selection_type == 'donation') {
                            $output_products .=
                                '<td class="mobile_hide"></td>
                                <td class="mobile_hide"></td>';
                        } else {
                            $output_products .=
                                '<td class="mobile_left" style="vertical-align: top; margin-right: .5em">' . $output_quantity . '</td>
                                ' . $output_shipped_quantity_cell . '
                                <td class="mobile_left" style="vertical-align: top; text-align: right; white-space: nowrap; margin-right: .5em">' . $output_product_price . '</td>';
                        }

                        $output_products .=
                                '<td class="mobile_right" style="vertical-align: top; text-align: right; white-space: nowrap">' . prepare_price_for_output($total_price * 100, FALSE, $discounted_price = '', 'html') . '</td>
                            </tr>
                            ' . $output_recurring_schedule_row . '
                            ' . $output_gift_card_row . '
                            ' . $output_form_row;
                            
                        // if order item is a donation
                        if ($selection_type == 'donation') {
                            $donations_exist_in_non_recurring = true;
                        } else {
                            $non_donations_exist_in_non_recurring = true;
                        }
                    }

                    // if product is a recurring product
                    if ($recurring) {
                        $recurring_products_exist = true;
                        
                        $output_recurring_schedule_row = '';
                        $output_gift_card_row = '';
                        $output_form_row = '';
                        
                        // if product is not in non-recurring, then prepare recurring schedule and form rows
                        if ($in_nonrecurring == false) {
                            // if there is a recurring schedule fieldset to output, then prepare row
                            if ($output_recurring_schedule_fieldset != '') {
                                $output_recurring_schedule_row =
                                    '<tr class="products data row_' . ($row_count % 2) . '">
                                        <td class="mobile_hide">&nbsp;</td>
                                        <td colspan="5">
                                            ' . $output_recurring_schedule_fieldset . '
                                        </td>
                                    </tr>';
                            }

                            // If there is a gift card to output, then prepare row.
                            if ($output_gift_cards != '') {
                                $output_gift_card_row =
                                    '<tr class="products data row_' . ($row_count % 2) . '">
                                        <td class="mobile_hide">&nbsp;</td>
                                        <td colspan="5">
                                            ' . $output_gift_cards . '
                                        </td>
                                    </tr>';
                            }
                            
                            // if there is a form to output, then prepare row
                            if ($output_forms != '') {
                                $output_form_row =
                                    '<tr class="products data row_' . ($row_count % 2) . '">
                                        <td class="mobile_hide">&nbsp;</td>
                                        <td colspan="5">
                                            ' . $output_forms . '
                                        </td>
                                    </tr>';
                            }
                        }

                        $output_recurring_products .=
                            '<tr class="products data row_' . ($row_count % 2) . '">
                                <td class="mobile_left" style="vertical-align: top">' . h($name) . '</td>
                                <td class="mobile_right mobile_width" style="vertical-align: top">' . $output_description . '</td>
                                <td class="mobile_left" style="vertical-align: top">' . $recurring_payment_period . '</td>
                                <td class="mobile_left" style="vertical-align: top; text-align: center">' . $output_quantity . '</td>
                                <td class="mobile_right" style="vertical-align: top; text-align: right; white-space: nowrap; margin-left: .5em">' . $output_product_price . '</td>
                                <td class="mobile_right" style="vertical-align: top; text-align: right">' . prepare_price_for_output($total_price * 100, FALSE, $discounted_price = '', 'html') . '</td>
                            </tr>
                            ' . $output_recurring_schedule_row . '
                            ' . $output_gift_card_row . '
                            ' . $output_form_row;
                            
                        // if order item is a donation
                        if ($selection_type == 'donation') {
                            $donations_exist_in_recurring = true;
                        } else {
                            $non_donations_exist_in_recurring = true;
                        }
                        
                        // store information for payment period
                        $payment_periods = pg_order_view_period_add($payment_periods, $recurring_payment_period, $total_price, $total_tax);
                    }
                    
                    // if there is an offer applied to this order item and offer has not already been added to applied offers array,
                    // store this offer as an applied offer
                    if ($offer_id && (in_array($offer_id, $applied_offers) == false)) {
                        $applied_offers[] = $offer_id;
                    }

                    $row_count++;
                }

                // if there is at least one product in non-recurring folder for this ship to, then output header and product information
                if ($output_products) {
                    // if shipping is on and this ship to is a real ship to, then add header with ship to label
                    if ($shipping_shown && ($ship_to_id != 0)) {
                        $output_ship_to_name = '';

                        // If multi-recipient shipping is enabled, then output ship to name.
                        // We can't output ship to name for single-recipient because we don't know if it is being sent to "myself" or someone else.
                        if (ECOMMERCE_RECIPIENT_MODE == 'multi-recipient') {
                            $output_ship_to_name = ' <span class="software_highlight">' . h($ship_to_name) . '</span>';
                        }
                        
                        $output_shipping_tracking_numbers = '';
                        // if the order is complete, then get shipping tracking numbers for this ship to if they exist
                        if ($status != 'incomplete') {
                            $query =
                                "SELECT number
                                FROM shipping_tracking_numbers
                                WHERE ship_to_id = ?
                                ORDER BY id ASC";
                            $result = db_q($query, array((string) $ship_to_id)) or output_error('Query failed.');
                            $shipping_tracking_numbers = mysqli_fetch_items($result);
                            
                            // if there is at least one shipping tracking number, then output them
                            if (count($shipping_tracking_numbers) > 0) {
                                $plural_suffix = '';
                                
                                // if there is more than one number, then output plural suffix
                                if (count($shipping_tracking_numbers) > 1) {
                                    $plural_suffix = 's';
                                }
                                
                                $output_shipping_tracking_numbers .= '<div style="margin-bottom: .5em">Tracking Number' . $plural_suffix . ': ';
                                
                                // loop through the shipping tracking numbers in order to output them
                                foreach ($shipping_tracking_numbers as $key => $shipping_tracking_number) {
                                    // if this is not the first shipping tracking number then add a comma and space for separation
                                    if ($key != 0) {
                                        $output_shipping_tracking_numbers .= ', ';
                                    }
                                    
                                    $shipping_tracking_url = get_shipping_tracking_url($shipping_tracking_number['number'], $shipping_method_code);
                                    
                                    // if a shipping tracking url was found, then output link
                                    if ($shipping_tracking_url != '') {
                                        $output_shipping_tracking_numbers .= '<a href="' . h($shipping_tracking_url) . '" target="_blank">' . h($shipping_tracking_number['number']) . '</a>';
                                        
                                    } else {
                                        $output_shipping_tracking_numbers .= h($shipping_tracking_number['number']);
                                    }
                                }
                                
                                $output_shipping_tracking_numbers .= '</div>';
                            }
                        }

                        $address = '';
                        
                        // if there is a salutation and a last name, then add salutation to address
                        if (($salutation != '') && ($last_name != '')) {
                            $address .= h($salutation);
                        }
                        
                        // if there is a first name, then add it to address
                        if ($first_name != '') {
                            // if the address is not blank, then add a space
                            if ($address != '') {
                                $address .= ' ';
                            }
                            
                            $address .= h($first_name);
                        }
                        
                        // if there is a last name, then add it to address
                        if ($last_name != '') {
                            // if the address is not blank, then add a space
                            if ($address != '') {
                                $address .= ' ';
                            }
                            
                            $address .= h($last_name);
                        }
                        
                        // if the address is not blank, then add a line break
                        if ($address != '') {
                            $address .= '<br />';
                        }
                        
                        if ($company) {
                            $address .= h($company) . ', ';
                        }
                        
                        $address .= h($address_1);

                        if ($address_2) {
                            if ($address) {
                                $address .= ', ';
                            }
                            
                            $address .= h($address_2);
                        }

                        if ($city) {
                            if ($address) {
                                $address .= ', ';
                            }
                            
                            $address .= h($city);
                        }
                        
                        if ($state) {
                            if ($address) {
                                $address .= ', ';
                            }
                            
                            $address .= h($state);
                        }

                        if ($zip_code) {
                            if ($address) {
                                $address .= ', ';
                            }
                            
                            $address .= h($zip_code);
                        }

                        if ($country) {
                            if ($address) {
                                $address .= ', ';
                            }
                            
                            $address .= h($country);
                        }

                        $output_ship_tos .=
                            '<tr class="ship_tos">
                                <td colspan="5">
                                    <div class="heading">' . h(lang('Ship to')) . $output_ship_to_name . '</div>
                                    <div class="data">
                                        ' . $output_shipping_tracking_numbers . '
                                        ' . $address . '
                                        ' . get_submitted_form_content_with_form_fields(array('type' => 'custom_shipping_form', 'ship_to_id' => $ship_to_id)) . '
                                    </div>
                                </td>
                            </tr>';
                    }

                    // if shipping is on and this is a real ship to, output shipping row
                    if ($shipping_shown && ($ship_to_id != 0)) {
                        // set shipping to true because we now know that this is a shipping order
                        $shipping = true;

                        // update grand shipping total
                        $grand_shipping += $shipping_cost;

                        $shipping_description = h(lang('Shipping Method')) . ': ' . $shipping_method_name;

                        // get arrival date information
                        $query = "SELECT name, custom FROM arrival_dates WHERE id = ?";
                        $result = db_q($query, array((string) $arrival_date_id)) or output_error('Query failed.');
                        
                        // if an arrival date was selected, then prepare requested arrival date content
                        if (mysqli_num_rows($result) > 0) {
                            $row = mysqli_fetch_assoc($result);
                            
                            $shipping_description .= '; ' . h(lang('Requested Arrival Date')) . ': ';
                            
                            // if selected arrival date had a custom field, use actual date in description
                            if ($row['custom'] == 1) {
                                $shipping_description .= get_absolute_time(array('timestamp' => strtotime($arrival_date), 'type' => 'date', 'size' => 'long'));

                            // else selected arrival date did not have a custom field, so use arrival date name
                            } else {
                                $shipping_description .= h($row['name']);
                            }
                        }

                        $shipping_description .= '; ' . $shipping_method_description;
                        
                        // if there is an offer applied to this ship to, then prepare to output shipping cost in a certain way and add offer to applied offers array if necessary
                        if ($ship_to_offer_id != 0) {
                            $original_price = $original_shipping_cost * 100;
                            $discounted = TRUE;
                            $discounted_price = $shipping_cost * 100;
                            
                            // if the offer has not already been added to the applied offers array, then store this offer as an applied offer
                            if (in_array($ship_to_offer_id, $applied_offers) == false) {
                                $applied_offers[] = $ship_to_offer_id;
                            }
                            
                        // else there is not an offer applies to this ship to, so prepare shipping cost in a different way
                        } else {
                            $original_price = $shipping_cost * 100;
                            $discounted = FALSE;
                            $discounted_price = '';
                        }

                        $output_shipping =
                            '<tr class="ship_tos data">
                                <td class="mobile_hide" style="vertical-align: top">&nbsp;</td>
                                <td class="mobile_left" colspan="' . (1 + $number_of_shipped_quantity_columns) . '" style="vertical-align: top">' . $shipping_description . '</td>
                                <td class="mobile_hide" style="vertical-align: top">&nbsp;</td>
                                <td class="mobile_hide" style="vertical-align: top">&nbsp;</td>
                                <td class="mobile_right" style="vertical-align: top; text-align: right; white-space: nowrap; margin-left: .5em">' . prepare_price_for_output($original_price, $discounted, $discounted_price, 'html') . '</td>
                            </tr>';
                    }

                    if (($non_donations_exist_in_non_recurring == true) || ($donations_exist_in_non_recurring == false)) {
                        $output_quantity_heading = lang('Qty');
                        $output_price_heading = lang('Price');
                    } else {
                        $output_quantity_heading = '';
                        $output_price_heading = '';
                    }

                    // prepare output for this ship to
                    $output_ship_tos .=
                        '<tr class="product heading mobile_hide" style="border: none">
                            <th class="heading_item" style="text-align: left">' . h(lang('Item')) . '</th>
                            <th class="heading_description" style="text-align: left">' . h(lang('Description')) . '</th>
                            <th class="heading_selection" style="text-align: left">' . $output_quantity_heading . '</th>
                            ' . $output_shipped_quantity_heading_cell . '
                            <th class="heading_price" style="text-align: right">' . $output_price_heading . '</th>
                            <th class="heading_amount" style="text-align: right">' . h(lang('Amount')) . '</th>
                        </tr>
                        ' . $output_products . '
                        ' . $output_shipping . '
                        <tr class="ship_tos data">
                            <td colspan="5">&nbsp;</td>
                        </tr>';
                }

                // if there is at least one product in recurring folder for this ship to, then output header and product information
                if ($output_recurring_products) {
                    // if shipping is on and this ship to is a real ship to, then add header with ship to label
                    if ($shipping_shown && ($ship_to_id != 0)) {
                        $output_ship_to_name = '';

                        // If multi-recipient shipping is enabled, then output ship to name.
                        // We can't output ship to name for single-recipient because we don't know if it is being sent to "myself" or someone else.
                        if (ECOMMERCE_RECIPIENT_MODE == 'multi-recipient') {
                            $output_ship_to_name = ' <span class="software_highlight">' . h($ship_to_name) . '</span>';
                        }

                        $address = '';
                        
                        // if there is a salutation and a last name, then add salutation to address
                        if (($salutation != '') && ($last_name != '')) {
                            $address .= h($salutation);
                        }
                        
                        // if there is a first name, then add it to address
                        if ($first_name != '') {
                            // if the address is not blank, then add a space
                            if ($address != '') {
                                $address .= ' ';
                            }
                            
                            $address .= h($first_name);
                        }
                        
                        // if there is a last name, then add it to address
                        if ($last_name != '') {
                            // if the address is not blank, then add a space
                            if ($address != '') {
                                $address .= ' ';
                            }
                            
                            $address .= h($last_name);
                        }
                        
                        // if the address is not blank, then add a line break
                        if ($address != '') {
                            $address .= '<br />';
                        }
                        
                        if ($company) {
                            $address .= h($company) . ', ';
                        }
                        
                        $address .= h($address_1);

                        if ($address_2) {
                            if ($address) {
                                $address .= ', ';
                            }
                            
                            $address .= h($address_2);
                        }

                        if ($city) {
                            if ($address) {
                                $address .= ', ';
                            }
                            
                            $address .= h($city);
                        }
                        
                        if ($state) {
                            if ($address) {
                                $address .= ', ';
                            }
                            
                            $address .= h($state);
                        }

                        if ($zip_code) {
                            if ($address) {
                                $address .= ', ';
                            }
                            
                            $address .= h($zip_code);
                        }

                        if ($country) {
                            if ($address) {
                                $address .= ', ';
                            }
                            
                            $address .= h($country);
                        }

                        $output_recurring_ship_tos .=
                            '<tr class="ship_tos">
                                <td colspan="6">
                                    <div class="heading">' . h(lang('Ship to')) . $output_ship_to_name . '</div>
                                    <div class="data">
                                        ' . $address . '
                                        ' . get_submitted_form_content_with_form_fields(array('type' => 'custom_shipping_form', 'ship_to_id' => $ship_to_id)) . '
                                    </div>
                                </td>
                            </tr>';
                    }

                    if (($non_donations_exist_in_recurring == true) || ($donations_exist_in_recurring == false)) {
                        $output_quantity_heading = lang('Qty');
                        $output_price_heading = lang('Price');
                    } else {
                        $output_quantity_heading = '';
                        $output_price_heading = '';
                    }

                    // prepare recurring output for this ship to
                    $output_recurring_ship_tos .=
                        '<tr class="products heading mobile_hide" style="border: none">
                            <th class="heading_item" style="text-align: left">' . h(lang('Item')) . '</th>
                            <th class="heading_description" style="text-align: left">' . h(lang('Description')) . '</th>
                            <th class="heading_frequency" style="text-align: left">' . h(lang('Frequency')) . '</th>
                            <th class="heading_selection" style="text-align: left">' . $output_quantity_heading . '</th>
                            ' . $output_shipped_quantity_heading_cell . '
                            <th class="heading_price" style="text-align: right">' . $output_price_heading . '</th>
                            <th class="heading_amount" style="text-align: right">' . h(lang('Amount')) . '</th>
                        </tr>
                        ' . $output_recurring_products . '
                        <tr class="ship_tos data">
                            <td colspan="6">&nbsp;</td>
                        </tr>';
                }
            }
        }
        
        // get all unique products that are in order, in order to prepare order receipt messages
        $query =
            "SELECT
               DISTINCT(order_items.product_id),
               products.order_receipt_message
            FROM order_items
            LEFT JOIN products ON order_items.product_id = products.id
            WHERE
                (order_items.order_id = ?)
                AND (products.order_receipt_message != '')
                AND (products.order_receipt_message != '<p />')
            ORDER BY ship_to_id";
        $result = db_q($query, array((string) $order_id)) or output_error('Query failed.');
        
        $output_order_receipt_messages = '';

        // What stands in place of the products' own messages while the
        // purchase is not open, or once the order is cancelled.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
        $access_messages = pg_order_access_receipt_messages($order_id);

        foreach (array_filter($access_messages) as $access_message) {
            $output_order_receipt_messages .=
                '<fieldset style="margin-bottom: 15px" class="software_fieldset">' . $access_message . '</fieldset>';
        }

        while ($row = mysqli_fetch_assoc($result)) {
            if (isset($access_messages[$row['product_id']])) {
                continue;
            }

            $order_receipt_message = $row['order_receipt_message'];
            
            $output_order_receipt_messages .=
                '<fieldset style="margin-bottom: 15px" class="software_fieldset">
                        ' . $order_receipt_message . '
                </fieldset>';
        }

        // Nothing was bought yet, or the order was cancelled.
        if (!pg_order_page_messages_shown($status)) {
            $output_order_receipt_messages = '';
        }

        // format subtotal, tax, and total
        $subtotal = $subtotal;

        // start grand total off with just the subtotal (we will add tax and shipping later, if necessary)
        $grand_total = $subtotal;

        // if there is an order discount from an offer, prepare order discount
        $order_discount = $figures['discount'] / 100;

        if ($order_discount > 0) {
            $grand_total = $subtotal - $order_discount;

            if ($grand_total < 0) {
                $grand_total = 0;
            }

            $output_discount =
                    '<tr class="order_totals data">
                        <td class="mobile_left" colspan="' . (4 + $number_of_shipped_quantity_columns) . '" style="text-align: right">' . h(lang('Discount')) . ':</td>
                        <td class="mobile_right" style="text-align: right">-' . prepare_price_for_output($order_discount * 100, FALSE, $discounted_price = '', 'html') . '</td>
                    </tr>';
        }

        // if tax is on or the order was charged tax, update grand total and prepare tax row
        if ((ECOMMERCE_TAX == true) || ($figures['tax'] > 0)) {
            // A placed order shows the tax it was charged.
            if ($figures['tax'] !== null) {
                $grand_tax = $figures['tax'] / 100;

            // if there is an order discount, adjust tax
            } elseif (($subtotal > 0) && ($order_discount > 0)) {
                // Taken again per rate on what the discount leaves of the lines,
                // as submit_order.php charges it.
                $grand_tax = pg_order_items_charged_tax($charged_item_ids, (int) round($order_discount * 100)) / 100;
            }

            // If the tax is negative then set it to zero.  The tax might be negative
            // if there is an offer that discounts the order or if there are
            // negative price products.  We don't want to allow a negative tax though.
            if ($grand_tax < 0) {
                $grand_tax = 0;
            }
            
            $grand_total = $grand_total + $grand_tax;

            $output_grand_tax =
                    '<tr class="order_totals data">
                        <td class="mobile_left" colspan="' . (4 + $number_of_shipped_quantity_columns) . '" style="text-align: right">' . h(lang('Tax')) . ':</td>
                        <td class="mobile_right" style="text-align: right">' . prepare_price_for_output($grand_tax * 100, FALSE, $discounted_price = '', 'html') . '</td>
                    </tr>';
        }

        // if there was at least one shipping recipient for this order, output grand shipping total
        if ($shipping == true) {
            // update grand total
            $grand_total = $grand_total + $grand_shipping;

            $output_grand_shipping =
                '<tr class="order_totals data">
                    <td class="mobile_left" colspan="' . (4 + $number_of_shipped_quantity_columns) . '" style="text-align: right">' . h(lang('Shipping')) . ':</td>
                    <td class="mobile_right" style="text-align: right">' . prepare_price_for_output($grand_shipping * 100, FALSE, $discounted_price = '', 'html') . '</td>
                </tr>';
        }
        
        $output_gift_card_discount = '';
        
        // if there is a gift card discount, then prepare to output it
        if ($gift_card_discount > 0) {
            // get applied gift cards in order to output them
            $query =
                "SELECT
                    code,
                    new_balance,
                    givex
                FROM applied_gift_cards
                WHERE order_id = ?
                ORDER BY id ASC";
            $result = db_q($query, array((string) $order_id)) or output_error('Query failed.');

            $applied_gift_cards = array();
            
            // loop through applied gift cards in order to add them to array
            while ($row = mysqli_fetch_assoc($result)) {
                $applied_gift_cards[] = $row;
            }
            
            $output_gift_card_label = h(lang('Gift Card'));
            
            // if there is more than 1 applied gift card, then name them in the plural
            if (count($applied_gift_cards) > 1) {
                $output_gift_card_label = h(lang('Gift Cards'));
            }
            
            // update the grand total
            $grand_total = $grand_total - $gift_card_discount;
            
            // if the grand total is less than 0, then set the grand total to 0
            // this should not happen, however for some reason with gift card discounts, PHP is setting the grand total to -0.00000001 for example instead of 0
            // which results in $-0.00, which we don't want
            if ($grand_total < 0) {
                $grand_total = 0;
            }
            
            $output_gift_card_discount =
                '<tr class="gift_card_discount">
                    <td class="mobile_left" colspan="' . (4 + $number_of_shipped_quantity_columns) . '" style="text-align: right">' . $output_gift_card_label . ':</td>
                    <td class="mobile_right" style="text-align: right; white-space: nowrap">-' . prepare_price_for_output($gift_card_discount * 100, FALSE, $discounted_price = '', 'html') . '</td>
                </tr>';
        }

        $output_surcharge = '';

        // If there is a credit card surcharge, then output row for it.
        if ($surcharge > 0) {
            $grand_total = $grand_total + $surcharge;

            $output_surcharge =
                '<tr class="order_totals data">
                    <td class="mobile_left" colspan="' . (4 + $number_of_shipped_quantity_columns) . '" style="text-align: right">' . h(lang('Surcharge')) . ':</td>
                    <td class="mobile_right" style="text-align: right">' . prepare_price_for_output($surcharge * 100, FALSE, $discounted_price = '', 'html') . '</td>
                </tr>';
        }
        //if there is installment charge and payment installment((1) is no installment)
        $output_number_of_installment = '';
        $output_installment_charges = '';
        if(($installment_charges != 0)&&($payment_installment >= 2)){
            $grand_total = $grand_total + $installment_charges;
            
            $output_number_of_installment = 
                '<tr class="order_totals data">
                    <td class="mobile_left" colspan="4" style="text-align: right">' . h(lang('Number of Installments')) . ':</td>
                    <td class="mobile_right" style="text-align: right">' . $payment_installment . '</td>
                </tr>';

            $output_installment_charges =
                '<tr class="order_totals data">
                    <td class="mobile_left" colspan="4" style="text-align: right">' . h(lang('Installment Charge')) . ':</td>
                    <td class="mobile_right" style="text-align: right">' . prepare_price_for_output($installment_charges * 100, FALSE, $discounted_price = '', 'html') . '</td>
                </tr>';
        }

        // A placed order shows the total it was charged, the one the order
        // history lists.
        if ($figures['total'] !== null) {
            $grand_total = $figures['total'] / 100;
        }

        // if there is a recurring product
        if ($recurring_products_exist == true) {
            $number_of_payment_periods = 0;
            
            // loop through all payment periods to determine how many payment periods exist for the products in the cart
            foreach ($payment_periods as $payment_period) {
                if ($payment_period['exists'] == true) {
                    $number_of_payment_periods++;
                }
            }
            
            $output_payment_periods = '';
            
            $count = 1;
            
            foreach ($payment_periods as $payment_period_name => $payment_period) {
                // if there is a recurring product in the cart for this payment period
                if ($payment_period['exists'] == true) {
                    $output_payment_periods .=
                        '<tr class="order_totals data">
                            <td class="mobile_left" colspan="5" style="text-align: right">' . h(lang($payment_period_name)) . ' ' . h(lang('Subtotal')) . ':</td>
                            <td class="mobile_right" style="text-align: right">' . prepare_price_for_output($payment_period['subtotal'] * 100, FALSE, $discounted_price = '', 'html') . '</td>
                        </tr>';
                        
                    // if tax is on or was charged, prepare tax row
                    if (pg_order_view_period_tax_shown(ECOMMERCE_TAX, $payment_period['tax'])) {

                        // If the tax is negative then set it to zero.  The tax
                        // might be negative if there are negative price products.
                        // We don't want to allow a negative tax though.
                        if ($payment_period['tax'] < 0) {
                            $payment_period['tax'] = 0;
                        }

                        $payment_period_total = $payment_period['subtotal'] + $payment_period['tax'];

                        $output_payment_periods .=
                                '<tr class="order_totals data">
                                    <td class="mobile_left" colspan="5" style="text-align: right">' . h(lang($payment_period_name)) . ' ' . h(lang('Tax')) . ':</td>
                                    <td class="mobile_right" style="text-align: right">' . prepare_price_for_output($payment_period['tax'] * 100, FALSE, $discounted_price = '', 'html') . '</td>
                                </tr>';

                    } else {
                        $payment_period_total = $payment_period['subtotal'];
                    }
                    
                    $output_payment_periods .=
                        '<tr class="order_totals data">
                            <td class="mobile_left" colspan="5" style="text-align: right"><strong>' . h(lang($payment_period_name)) . ' ' . h(lang('Total')) . ':</strong></td>
                            <td class="mobile_right" style="text-align: right"><strong>' . prepare_price_for_output($payment_period_total * 100, FALSE, $discounted_price = '', 'html') . '</strong></td>
                        </tr>';
                        
                    // if this is not the last payment period, add a blank line for spacing
                    if ($count < $number_of_payment_periods) {
                        $output_payment_periods .=
                            '<tr class="ship_to data">
                                <td colspan="6">&nbsp;</td>
                            </tr>';
                    }
                    
                    $count++;
                }
            }
            
            $output_recurring_products =
                '<div class="recurring_products">
                <fieldset style="padding: 0px 10px 10px 10px; margin-bottom: 15px" class="software_fieldset">
                    <legend class="software_legend">' . h(lang('Recurring Charges')) . '</legend>
                    <table class="products" width="100%" cellspacing="2" cellpadding="2" border="0">
                        ' . $output_recurring_ship_tos . '
                        ' . $output_payment_periods . '
                    </table>
                </fieldset>
                </div>';
        }
        
        // if there is an order discount and this offer has not already been added to the applied offers,
        // add order discount offer to applied offers
        if ($discount_offer_id && (in_array($discount_offer_id, $applied_offers) == FALSE)) {
            $applied_offers[] = $discount_offer_id;
        }

        $output_applied_offers = '';

        // if offer(s) have been applied, prepare list of applied offer(s)
        if ($applied_offers) {
            $output_applied_offers =
                '<div class="applied_offers" style="margin-bottom: 1em">
                    <div class="heading">' . h(lang('Applied Offers')) . '</div>
                    <div class="data">
                    <ul style="margin-top: 0em">';
            
            // loop through each applied offer
            foreach ($applied_offers as $offer_id) {
                // get offer data
                $query = "SELECT code, description FROM offers WHERE id = ?";
                $result = db_q($query, array((string) $offer_id)) or output_error('Query failed.');
                $row = mysqli_fetch_assoc($result);
                $offer_description = pg_offer_public_label($row);
                
                $output_applied_offers .= '<li><em>' . h($offer_description) . '</em></li>';
            }
            
            $output_applied_offers .=
                '   </ul>
                </div></div>';
        }
        
        // if the credit card number is not already protected, then protect it
        if (mb_substr($card_number, 0, 1) != '*') {
            // if the credit card number is encrypted, then decrypt it and then protect it
            if (mb_strlen($card_number) > 16) {
                // if encryption is enabled, then decrypt the credit card number
                if (
                    (defined('ENCRYPTION_KEY') == TRUE)
                    && (extension_loaded('openssl') == TRUE)
                ) {
                    $card_number = decrypt_credit_card_number($card_number, ENCRYPTION_KEY);
                    
                    // if the credit card number is not numeric, then there was a decryption error, so clear credit card number
                    if (is_numeric($card_number) == FALSE) {
                        $card_number = '';
                        
                    // else the decryption was successful, so protect credit card number
                    } else {
                        $card_number = protect_credit_card_number($card_number);
                    }
                    
                // else encryption is disabled, so clear credit card number
                } else {
                    $card_number = '';
                }
                
            // else the credit card number is not encrypted, so just protect it
            } else {
                $card_number = protect_credit_card_number($card_number);
            }
        }
        
        // prepare billing information
        $output_billing_information = '';
        
        // get custom field information
        $query =
            "SELECT
                custom_field_1_label,
                custom_field_2_label
            FROM billing_information_pages
            WHERE page_id = ?";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['billing_information_page_id'] ?? ''))) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        // The labels come from the billing information page of this visit's
        // checkout; a customer who only looks back at an order has none.
        $custom_field_1_label = $row['custom_field_1_label'] ?? '';
        $custom_field_2_label = $row['custom_field_2_label'] ?? '';

        // if there is a custom field 1 label and custom field 1 is not blank, then prepare to output data
        if (($custom_field_1_label != '') && ($custom_field_1 != '')) {
            $output_billing_information .= h($custom_field_1_label) . ': ' . h($custom_field_1) . '<br />';
        }

        // if there is a custom field 2 label and custom field 2 is not blank, then prepare to output data
        if (($custom_field_2_label != '') && ($custom_field_2 != '')) {
            $output_billing_information .= h($custom_field_2_label) . ': ' . h($custom_field_2) . '<br />';
        }
        
        if ($billing_salutation) {
            $output_billing_information .= h($billing_salutation) . ' ' . h($billing_first_name) . ' ' . h($billing_last_name) . '<br />';
        } else {
            $output_billing_information .= h($billing_first_name) . ' ' . h($billing_last_name) . '<br />';
        }

        if ($billing_company) {
            $output_billing_information .= h($billing_company) . '<br />';
        }

        $output_billing_information .= h($billing_address_1) . '<br />';

        if ($billing_address_2) {
            $output_billing_information .= h($billing_address_2) . '<br />';
        }

        if ($billing_city) {
            $output_billing_information .= h($billing_city) . ', ';
        }

        $output_billing_information .= h($billing_state) . ' ' . h($billing_zip_code) . '<br />
            ' . h($billing_country) . '<br />';

        if ($billing_phone_number) {
            $output_billing_information .= h(lang('Phone')) . ': ' . h($billing_phone_number) . '<br />';
        }

        if ($billing_fax_number) {
            $output_billing_information .= h(lang('Fax')) . ': ' . h($billing_fax_number) . '<br />';
        }

        $output_billing_information .= h($billing_email_address) . '<br />';
        
        if ($po_number) {
            $output_billing_information .= h(lang('PO Number')) . ': ' . h($po_number) . '<br />';
        }
        
        if (ECOMMERCE_TAX_EXEMPT == true) {
            // if tax-exempt was checked, or the reverse charge left a line
            // without VAT
            if ($tax_exempt && pg_vat_order_tax_exempt_shown(array('tax_exempt' => $tax_exempt) + pg_vat_order_columns($order_id))) {
                $output_billing_information .= h(lang('Tax-Exempt')) . '<br />';
            }
        }

        $output_unconverted_total = '';
        $output_multicurrency_disclaimer = '';

        // If the visitor's currency is different from the base currency,
        // then show actual base currency amount and disclaimer because the base currency will be charged.
        if (pg_order_display_converts()) {
            $output_unconverted_total = '* <span style="white-space: nowrap">(' . prepare_amount($grand_total) . ' ' . h(BASE_CURRENCY_CODE) . ')</span>';

            $base_currency_name = pg_base_currency_label();
            
            $output_multicurrency_disclaimer = '<div style="margin-bottom: 15px">' . lang(array('string' => '*This amount is based on our current currency exchange rate to {var:1} and may differ from the exact charges (displayed above in {var:1}).', 'vars' => h($base_currency_name))) . '</div>';
        }

        $output_applied_gift_cards = '';
        
        // if there is a gift card discount and there is at least one applied gift card, then prepare to output applied gift cards
        // this double check is not redundant, because there can be a situation where there is a discount with no gift cards if there was an error when the gift card transaction was submitted
        if (($gift_card_discount > 0)  && (count($applied_gift_cards) > 0)) {
            $output_applied_gift_cards =
                '<div class="applied_gift_cards" style="margin-bottom: 1em">
                    <div class="heading">' . h(lang('Applied Gift Cards')) . '</div>
                    <div class="data">
                    <ul style="margin-top: 0em">';
            
            // loop through applied gift cards in order to prepare to output them
            foreach ($applied_gift_cards as $applied_gift_card) {
                if ($applied_gift_card['givex'] == 0) {
                    $protected_gift_card_code = protect_gift_card_code($applied_gift_card['code']);
                } else {
                    $protected_gift_card_code = protect_givex_gift_card_code($applied_gift_card['code']);
                }
                
                $output_applied_gift_cards .= '<li>' . h($protected_gift_card_code) . ' (' . h(lang('Remaining Balance')) . ': ' . prepare_price_for_output($applied_gift_card['new_balance'], FALSE, $discounted_price = '', 'html') . ')</li>';
            }
            
            $output_applied_gift_cards .=
                '   </ul>
                </div></div>';
        }
        
        $output_payment_information = '';
        
        // if there was a payment method, then prepare to output payment information
        if ($payment_method != '') {
            // The customer sees the name the checkout offered the method under.
            $output_payment_method = h(pg_order_payment_name_of($order_id, $payment_method));
            
            $output_credit_debit_card_information = '';
            
            // if Credit/Debit Card payment method was selected, then prepare to output value for that
            if ($payment_method == 'Credit/Debit Card') {
                $output_credit_debit_card_information =
                    lang('Card Type') . ': ' . $card_type . '<br />
                    ' . lang('Card Number') . ': ' . $card_number . '<br />';
            }
            
            $output_payment_information =
                '<div class="payment heading">' . lang('Payment Information') . '</div>
                <div class="payment data">
                ' . lang('Payment Method') . ': ' . $output_payment_method . '<br />' 
                . $output_credit_debit_card_information
                . (($payment_confirming_note !== '') ? '<span class="payment_confirming_note">' . h($payment_confirming_note) . '</span><br />' : '')
                . '</div>';
        }

        // if order is complete, then prepare to output order number
        if ($status != 'incomplete') {
            $output_order_number_or_reference_code = lang('Order Number') . ': <strong>' . $order_number . '</strong>';

        // else order is incomplete, so prepare to output reference code
        } else {
            $output_order_number_or_reference_code = lang('Reference Code') . ': <strong>' . $reference_code . '</strong>';
        }
        
        $output =
            '<div class="product_messages">' . $output_order_receipt_messages . '</div>
            <div class="order data" style="margin-bottom: 15px">' . $output_order_number_or_reference_code . '&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;' . lang('Order Date') . ': ' . get_absolute_time(array('timestamp' => $order_date, 'size' => 'long')) . '</div>
            <table class="order_receipt_totals" style="width: 100%; margin-bottom: 15px">
                ' . $output_ship_tos . '
                <tr class="order_totals data">
                    <td colspan="' . (5 + $number_of_shipped_quantity_columns) . '">
                        <div class="heading">' . lang('Order Totals') . '</div>
                    </td>
                </tr>
                <tr class="order_totals data">
                    <td class="mobile_left" colspan="' . (4 + $number_of_shipped_quantity_columns) . '" style="text-align: right">' . lang('Subtotal') . ':</td>
                    <td class="mobile_right" style="text-align: right">' . prepare_price_for_output($subtotal * 100, FALSE, $discounted_price = '', 'html') . '</td>
                </tr>
                ' . $output_discount . '
                ' . $output_grand_tax . '
                ' . $output_grand_shipping . '
                ' . $output_gift_card_discount . '
                ' . $output_surcharge . '
                <tr class="order_totals data">
                    <td class="mobile_left" colspan="' . (4 + $number_of_shipped_quantity_columns) . '" style="text-align: right"><strong>' . lang('Total') . ':</strong></td>
                    <td class="mobile_right" style="text-align: right"><strong>' . prepare_price_for_output($grand_total * 100, FALSE, $discounted_price = '', 'html') . $output_unconverted_total . '</strong></td>
                </tr>
            </table>
            ' . $output_multicurrency_disclaimer . '
            ' . $output_recurring_products . '
            ' . $output_applied_offers . '
            <div class="billing heading">' . lang('Billing Information') . '</div>
            <div class="billing data" style="margin-bottom: 15px">
                '. $output_billing_information . '
                ' . get_submitted_form_content_with_form_fields(array('type' => 'custom_billing_form', 'order_id' => $order_id)) . '
            </div>
            ' . $output_applied_gift_cards . '
            ' . $output_payment_information;

        // Reorder and Retrieve fill a cart, so they are left out while the shop
        // is switched off.
        $output_primary_button = '';
        $output_delete_button = '';

        if ($status != 'incomplete') {
            if (!pg_shop_off()) {
                $output_primary_button = '<a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/order_history_reorder.php?id=' . h($order_id) . get_token_query_string_field() . '" class="software_button_primary">' . lang('Reorder') . '</a>&nbsp;&nbsp;&nbsp;';
            }
        } else {
            // if this incomplete order is not the active order, then prepare to output retrieve button
            if (($order_id != ($_SESSION['ecommerce']['order_id'] ?? '')) && !pg_shop_off()) {
                $output_primary_button = '<a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/order_history_retrieve_order.php?id=' . h($order_id) . get_token_query_string_field() . '" class="software_button_primary">' . lang('Retrieve') . '</a>&nbsp;&nbsp;&nbsp;';
            }
            // Example code desc.: Replaced custom confirm dialog with native browser confirm for link redirection
            $output_delete_button = '&nbsp;&nbsp;&nbsp;<a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/order_history_delete_order.php?id=' . h($order_id) . get_token_query_string_field() . '" class="software_button_secondary delete_button" onclick="return confirm(\'' . addslashes(lang('The order will be deleted.')) . '\');">' . lang('Delete') . '</a>';
        }

        $output = pg_order_long_words_breakable($output);

        return
            '<div class="software_order_view">
                '  . $output_order_state . $output_return_messages . $output . $output_returns . '
            </div>
            <div>' . $output_primary_button . '<a href="' . h(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY)) . '" class="software_button_secondary back_button">' . h(lang('Back')) . '</a>' . $output_delete_button . '</div>';

    // Otherwise this is a custom layout.
    } else {

        $recipients = array();

        // If there is at least one unshippable item, then add empty recipient.
        if (
            db_value(
                "SELECT COUNT(*)
                FROM order_items
                WHERE
                    (order_id = '" . e($order_id) . "')
                    AND (ship_to_id = '0')")
        ) {
            $recipients[] = array('id' => '0');
        }

        $ship_tos = db_items(
            "SELECT
                ship_tos.id,
                ship_tos.ship_to_name,
                ship_tos.salutation,
                ship_tos.first_name,
                ship_tos.last_name,
                ship_tos.company,
                ship_tos.address_1,
                ship_tos.address_2,
                ship_tos.city,
                ship_tos.state,
                ship_tos.zip_code,
                ship_tos.country,
                ship_tos.address_verified,
                ship_tos.arrival_date,
                ship_tos.arrival_date_id,
                arrival_dates.name AS arrival_date_name,
                arrival_dates.custom AS arrival_date_custom,
                ship_tos.shipping_method_id,
                ship_tos.shipping_method_code,
                shipping_methods.name AS shipping_method_name,
                shipping_methods.description AS shipping_method_description,
                (ship_tos.shipping_cost / 100) AS shipping_cost,
                (ship_tos.original_shipping_cost / 100) AS original_shipping_cost,
                ship_tos.offer_id
            FROM ship_tos
            LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id
            LEFT JOIN arrival_dates ON ship_tos.arrival_date_id = arrival_dates.id
            WHERE ship_tos.order_id = '" . e($order_id) . "'
            ORDER BY ship_tos.id");

        // Each country named in the visitor's language from the stored code,
        // also when the country was deleted after the order.
        foreach ($ship_tos as $key => $ship_to) {
            $ship_tos[$key]['country'] = pg_geo_country_label_site($ship_to['country']);
        }

        $recipients = array_merge($recipients, $ship_tos);

        // A product named here keeps its own message off the page (the loop
        // over the items below adds one only for a product not yet set).
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
        $order_receipt_messages = pg_order_access_receipt_messages($order_id);
        $taxable_items = false;
        $shippable_items = false;
        $nonrecurring_items = false;
        $recurring_items = false;
        $arrival_dates = false;
        $start_date = false;
        $show_subtotal = false;
        $subtotal = 0;
        $subtotal_info = '';
        $discount = 0;
        $discount_info = '';
        $tax = 0;
        // The lines charged today, for their tax after the order discount
        // (pg_order_items_charged_tax()).
        $charged_item_ids = array();
        $tax_info = '';
        $shipping = 0;
        $shipping_info = '';
        $applied_gift_cards = array();
        $gift_card_discount_info = '';
        $surcharge_info = '';
        $number_of_installment = '';
        $installment_charges_info = '';
        $total = 0;
        $total_info = '';
        $base_currency_total_info = '';
        $base_currency_name = '';
        $total_disclaimer = false;
        $payment_periods = array();
        $applied_offers = array();
        $billing_form = false;
        $billing_form_title = '';
        $fields = array();

        // If shipping is enabled and there is at least one active arrival date,
        // then remember that there are arrival dates, so we can output
        // arrival date info for each recipient.
        if (
            $shipping_shown
            and db_value(
                "SELECT id
                FROM arrival_dates
                WHERE
                    (status = 'enabled')
                    AND (start_date <= CURRENT_DATE())
                    AND (concat(end_date, ' " . ECOMMERCE_END_OF_DAY_TIME . "') > NOW())
                LIMIT 1")
        ) {
            $arrival_dates = true;
        }

        // intialize payment periods array that we will use to store data
        // about payment periods for recurring products
        $payment_periods = array(
            'Unknown' => '',
            'Monthly' => '',
            'Weekly' => '',
            'Every Two Weeks' => '',
            'Twice every Month' => '',
            'Every Four Weeks' => '',
            'Quarterly' => '',
            'Twice every Year' => '',
            'Yearly' => '');
        
        foreach ($payment_periods as $key => $value) {
            $payment_periods[$key] = array(
                'name' => $key,
                'exists' => false,
                'subtotal' => 0,
                'tax' => 0);
        }

        // If credit/debit card payment method is not enabled or the payment gateway
        // is not ClearCommerce, then remember that we need to deal with the start date.
        if (
            !ECOMMERCE_CREDIT_DEBIT_CARD
            or (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')
        ) {
            $start_date = true;
        }

        foreach ($recipients as $key => $recipient) {

            $recipient['shipping'] = false;

            if ($recipient['id']) {
                $recipient['shipping'] = true;
            }

            // The layout counts and loops over this list for a completed order.
            $recipient['shipping_tracking_numbers'] = array();

            if ($status != 'incomplete') {
                $query =
                    "SELECT number
                    FROM shipping_tracking_numbers
                    WHERE ship_to_id = ?
                    ORDER BY id ASC";
                $result = db_q($query, array((string) $recipient['id'])) or output_error('Query failed.');
                $shipping_tracking_numbers = mysqli_fetch_items($result);
                
                // if there is at least one shipping tracking number, then output them
                if (count($shipping_tracking_numbers) > 0) {
                    $recipient['shipping_tracking_numbers'] = $shipping_tracking_numbers;
                }
            }



            $recipient['ship_to_heading'] = false;

            if ($shipping_shown and $recipient['shipping']) {

                $recipient['ship_to_heading'] = true;

                // If this shipping address is verified,
                // then convert salutation and country to all uppercase.
                if ($recipient['address_verified']) {
                    $recipient['salutation'] = mb_strtoupper($recipient['salutation']);
                    $recipient['country'] = mb_strtoupper($recipient['country']);
                }

                $recipient['update_url'] = PATH . encode_url_path(get_page_name($_SESSION['ecommerce']['shipping_address_and_arrival_page_id'] ?? '')) . '?ship_to_id=' . $recipient['id'];

                $recipient['name'] = '';

                if ($recipient['salutation'] and $recipient['last_name']) {
                    $recipient['name'] = $recipient['salutation'];
                }

                if ($recipient['first_name']) {
                    if ($recipient['name']) {
                        $recipient['name'] .= ' ';
                    }
                    
                    $recipient['name'] .= $recipient['first_name'];
                }

                if ($recipient['last_name']) {
                    if ($recipient['name']) {
                        $recipient['name'] .= ' ';
                    }
                    
                    $recipient['name'] .= $recipient['last_name'];
                }

                $recipient['address'] = $recipient['company'];

                if ($recipient['address_1']) {
                    if ($recipient['address']) {
                        $recipient['address'] .= ', ';
                    }
                    
                    $recipient['address'] .= $recipient['address_1'];
                }
                
                if ($recipient['address_2']) {
                    if ($recipient['address']) {
                        $recipient['address'] .= ', ';
                    }
                    
                    $recipient['address'] .= $recipient['address_2'];
                }
                
                if ($recipient['city']) {
                    if ($recipient['address']) {
                        $recipient['address'] .= ', ';
                    }
                    
                    $recipient['address'] .= $recipient['city'];
                }
                
                if ($recipient['state']) {
                    if ($recipient['address']) {
                        $recipient['address'] .= ', ';
                    }
                    
                    $recipient['address'] .= $recipient['state'];
                }
                
                if ($recipient['zip_code']) {
                    if ($recipient['address']) {
                        $recipient['address'] .= ', ';
                    }
                    
                    $recipient['address'] .= $recipient['zip_code'];
                }
                
                if ($recipient['country']) {
                    if ($recipient['address']) {
                        if (!$recipient['zip_code']) {
                            $recipient['address'] .= ',';
                        }

                        $recipient['address'] .= ' ';
                    }
                    
                    $recipient['address'] .= $recipient['country'];
                }

                $recipient['form'] = false;

                // Get custom shipping form info, if it exists.
                $form_info = get_form_review_info(array(
                    'type' => 'custom_shipping_form',
                    'ship_to_id' => $recipient['id']));

                if ($form_info) {
                    $recipient['form'] = true;
                    $recipient['form_title'] = $form_info['title'];
                    $recipient['form_data'] = $form_info['data'];
                    $recipient['fields'] = $form_info['fields'];
                }
                    
                // If there is an offer applied to this recipient,
                // then remember that and add offer to applied offers array
                if ($recipient['offer_id']) {
                    $recipient['discounted'] = true;

                    $recipient['shipping_cost_info'] = prepare_price_for_output($recipient['original_shipping_cost'] * 100, true, $recipient['shipping_cost'] * 100, 'html');
                    
                    // if the offer has not already been added to the applied offers array, then store this offer as an applied offer
                    if (!in_array($recipient['offer_id'], $applied_offers)) {
                        $applied_offers[] = $recipient['offer_id'];
                    }

                } else {
                    $recipient['discounted'] = false;

                    $recipient['shipping_cost_info'] = prepare_price_for_output($recipient['shipping_cost'] * 100, false, $discounted_price = '', 'html');

                }

                $shipping += $recipient['shipping_cost'];

            }


            $recipient['items'] = db_items(
                "SELECT
                    order_items.id,
                    order_items.product_id,
                    order_items.product_name AS name,
                    order_items.quantity,
                    order_items.price / 100 AS price,
                    order_items.tax_total / 100 AS tax,
                    order_items.offer_id,
                    order_items.added_by_offer,
                    order_items.discounted_by_offer,
                    order_items.recurring_payment_period,
                    order_items.recurring_number_of_payments,
                    order_items.recurring_start_date,
                    order_items.calendar_event_id,
                    order_items.recurrence_number,
                    order_items.show_shipped_quantity,
                    order_items.shipped_quantity,
                    products.image_name,
                    products.short_description,
                    products.full_description,
                    products.inventory,
                    products.inventory_quantity,
                    products.out_of_stock_message,
                    products.price / 100 AS product_price,
                    products.recurring,
                    products.recurring_schedule_editable_by_customer,
                    products.start,
                    products.number_of_payments,
                    products.payment_period,
                    products.selection_type,
                    products.taxable,
                    products.shippable,
                    products.gift_card,
                    products.form,
                    products.form_name AS form_title,
                    products.form_label_column_width,
                    products.form_quantity_type,
                    products.order_receipt_message,
                    products.submit_form,
                    products.submit_form_custom_form_page_id,
                    products.submit_form_update,
                    products.submit_form_update_where_field,
                    products.submit_form_update_where_value
                FROM order_items
                LEFT JOIN products ON order_items.product_id = products.id
                WHERE order_items.order_id = '" . e($order_id) . "' AND order_items.ship_to_id = '" . $recipient['id'] . "'
                ORDER BY order_items.id");

            $recipient['in_nonrecurring'] = false;
            $recipient['in_recurring'] = false;
            $recipient['non_donations_in_nonrecurring'] = false;
            $recipient['non_donations_in_recurring'] = false;
            $recipient['donations_in_nonrecurring'] = false;
            $recipient['donations_in_recurring'] = false;

            foreach ($recipient['items'] as $item_key => $item) {

                // If this item has an order receipt message, and the message has
                // not already been added for this product, then add it.
                if (
                    $item['order_receipt_message']
                    and ($item['order_receipt_message'] != '<p />')
                    and ($item['order_receipt_message'] != '<P />')
                    and ($item['order_receipt_message'] != '<p></p>')
                    and ($item['order_receipt_message'] != '<P></P>')
                    and !isset($order_receipt_messages[$item['product_id']])
                ) {
                    $order_receipt_messages[$item['product_id']] = $item['order_receipt_message'];
                }

                $item['amount'] = $item['price'] * $item['quantity'];

                $item['recurring_schedule'] = false;

                // If this is a recurring item and the schedule is editable
                // by the customer, then remember that.
                if ($item['recurring'] and $item['recurring_schedule_editable_by_customer']) {
                    $item['recurring_schedule'] = true;
                }

                $item['in_nonrecurring'] = false;

                // if product is not a recurring product or if start date is less than or equal to the order date and payment gateway is not ClearCommerce, then it is in the non-recurring order
                if (
                    (!$item['recurring'])
                    or
                    (

                        ($item['recurring_start_date'] <= date('Y-m-d', $order_date))
                        and
                        (
                            !ECOMMERCE_CREDIT_DEBIT_CARD
                            or (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')
                        )
                    )
                ) {
                    // Remember that there are nonrecurring items,
                    // so we know if the nonrecurring item table should be shown.
                    $nonrecurring_items = true;

                    // Remember that the recipient contains a nonrecurring item,
                    // so we know if we need to output nonrecurring content for it.
                    $recipient['in_nonrecurring'] = true;

                    // Remember that the item is a nonrecurring item,
                    // so we know if we need to output nonrecurring content for it.
                    $item['in_nonrecurring'] = true;

                    $subtotal += $item['amount'];
                    $charged_item_ids[] = $item['id'];
                    $tax += $item['tax'];
                    
                    if ($item['selection_type'] == 'donation') {
                        $recipient['donations_in_nonrecurring'] = true;
                    } else {
                        $recipient['non_donations_in_nonrecurring'] = true;
                    }
                }

                $item['image_url'] = '';

                if ($item['image_name'] != '') {
                    $item['image_url'] = PATH . encode_url_path($item['image_name']);
                }

                // If calendars is enabled and this order item is for a calendar event,
                // then get calendar event info like the name and date & time.
                // The layout templates always read this key, so it has to exist on every item.
                $item['calendar_event'] = false;

                if (CALENDARS and $item['calendar_event_id']) {
                    $item['calendar_event'] = get_calendar_event($item['calendar_event_id'], $item['recurrence_number']);
                }

                // If this item is a gift card, then prepare info.
                if ($item['gift_card']) {
                    // If the quantity is 100 or less, then set the number
                    // of gift cards to the quantity.
                    if ($item['quantity'] <= 100) {
                        $item['number_of_gift_cards'] = $item['quantity'];
                        
                    // Otherwise the quantity is greater than 100, so set the
                    // number of gift cards to 100. We do this in order to prevent
                    // a ton of forms from appearing and causing a slowdown.
                    } else {
                        $item['number_of_gift_cards'] = 100;
                    }

                    $item['gift_cards'] = array();

                    // Loop through all quantities in order to prepare fields for each quantity.
                    for ($quantity_number = 1; $quantity_number <= $item['number_of_gift_cards']; $quantity_number++) {

                        // Get saved gift card data from database.
                        $item['gift_cards'][] = db_item(
                            "SELECT
                                id,
                                from_name,
                                recipient_email_address,
                                message,
                                delivery_date,
                                quantity_number
                            FROM order_item_gift_cards
                            WHERE
                                (order_item_id = '" . $item['id'] . "')
                                AND (quantity_number = '$quantity_number')");

                    }

                }

                // If this item has a product form, then prepare info.
                if ($item['form']) {

                    // If there should be one form per quantity,
                    // then set the number of forms to the quantity of this order item.
                    if ($item['form_quantity_type'] == 'One Form per Quantity') {
                        // If the quantity is 100 or less,
                        // then set the number of forms to the quantity
                        if ($item['quantity'] <= 100) {
                            $item['number_of_forms'] = $item['quantity'];
                            
                        // Otherwise the quantity is greater than 100,
                        // so set the number of forms to 100.
                        } else {
                            $item['number_of_forms'] = 100;
                        }
                        
                    // Otherwise there should be one form per product,
                    // so set the number of forms to 1.
                    } elseif ($item['form_quantity_type'] == 'One Form per Product') {
                        $item['number_of_forms'] = 1;
                    }

                    $item['forms'] = array();

                    // Loop through all forms in order to get data.
                    for ($quantity_number = 1; $quantity_number <= $item['number_of_forms']; $quantity_number++) {

                        // Get product form info, if it exists.
                        $form_info = get_form_review_info(array(
                            'type' => 'product_form',
                            'order_item_id' => $item['id'],
                            'quantity_number' => $quantity_number,
                            'product_id' => $item['product_id']));

                        if ($form_info) {
                            $form_info['quantity_number'] = $quantity_number;
                            $item['forms'][] = $form_info;
                        }

                    }

                }

                $item['discounted'] = false;

                if ($item['discounted_by_offer']) {
                    $item['discounted'] = true;
                }

                // If this item is not a donation then prepare price.
                if ($item['selection_type'] != 'donation') {
                    $original_minor = pg_order_line_original($status, $order_date, $item['product_id'], $item['product_price'] * 100, $item['price'] * 100, $item['discounted']);
                    $item['price_info'] = pg_order_line_price_output($original_minor, $item['price'] * 100, $original_minor !== null, 'html');
                }

                $item['amount_info'] = prepare_price_for_output($item['amount'] * 100, false, $discounted_price = '', 'html');

                if (ECOMMERCE_TAX and $item['taxable']) {
                    $taxable_items = true;
                }
                
                if ($shipping_shown and $item['shippable']) {
                    $shippable_items = true;
                }

                $item['in_recurring'] = false;

                if ($item['recurring']) {

                    $recurring_items = true;
                    $recipient['in_recurring'] = true;
                    $item['in_recurring'] = true;

                    if ($item['selection_type'] == 'donation') {
                        $recipient['donations_in_recurring'] = true;
                    } else {
                        $recipient['non_donations_in_recurring'] = true;
                    }

                    $payment_periods = pg_order_view_period_add($payment_periods, $item['recurring_payment_period'], $item['amount'], $item['tax']);

                }

                // If there is an offer applied to this order item
                // and offer has not already been added to applied offers array,
                // then store this offer as an applied offer.
                if ($item['offer_id'] and !in_array($item['offer_id'], $applied_offers)) {
                    $applied_offers[] = $item['offer_id'];
                }

                $recipient['items'][$item_key] = $item;

            }

            // If there is an offer applied to this ship to
            // and offer has not already been added to applied offers array,
            // then store this offer as an applied offer (the recipient of the
            // unshippable items is no ship to and has no offer)
            if (!empty($recipient['offer_id']) and !in_array($recipient['offer_id'], $applied_offers)) {
                $applied_offers[] = $recipient['offer_id'];
            }

            $recipients[$key] = $recipient;
        }

        $total = $subtotal;

        $subtotal_info = prepare_price_for_output($subtotal * 100, false, $discounted_price = '', 'html');

        $discount = $figures['discount'] / 100;

        // If there is a discount, then prepare discount info and total.
        if ($discount) {

            $discount_info = prepare_price_for_output($discount * 100, false, $discounted_price = '', 'html');

            $total -= $discount;

            if ($total < 0) {
                $total = 0;
            }

        }

        // if tax is on or the order was charged tax, update grand total and prepare tax row
        if (ECOMMERCE_TAX or ($figures['tax'] > 0)) {
            // A placed order shows the tax it was charged.
            if ($figures['tax'] !== null) {
                $tax = $figures['tax'] / 100;

            // if there is an order discount, adjust tax
            } elseif ($subtotal and $discount) {
                // Taken again per rate on what the discount leaves of the lines,
                // as submit_order.php charges it.
                $tax = pg_order_items_charged_tax($charged_item_ids, (int) round($discount * 100)) / 100;
            }

            // If the tax is negative then set it to zero.  The tax might be negative
            // if there is an offer that discounts the order or if there are
            // negative price products.  We don't want to allow a negative tax though.
            if ($tax < 0) {
                $tax = 0;
            }

            $total += $tax;

            $tax_info = prepare_price_for_output($tax * 100, false, $discounted_price = '', 'html');
        }

        // The cost counts also when its product no longer ships or is gone.
        if ($shippable_items or ($shipping > 0)) {
            $total += $shipping;

            $shipping_info = prepare_price_for_output($shipping * 100, false, $discounted_price = '', 'html');
        }

        // If there is a gift card discount then get applied gift cards
        // and prepare gift card info.
        if ($gift_card_discount) {

            $total -= $gift_card_discount;

            // if the grand total is less than 0, then set the grand total to 0
            // this should not happen, however for some reason with gift card discounts, PHP is setting the grand total to -0.00000001 for example instead of 0
            // which results in $-0.00, which we don't want
            if ($total < 0) {
                $total = 0;
            }

            $gift_card_discount_info = prepare_price_for_output($gift_card_discount * 100, false, $discounted_price = '', 'html');

            // get applied gift cards in order to output them
            $applied_gift_cards = db_items(
                "SELECT
                    id,
                    code,
                    (amount / 100) AS amount,
                    (old_balance / 100) AS old_balance,
                    (new_balance / 100) AS new_balance,
                    givex
                FROM applied_gift_cards
                WHERE order_id = '" . e($order_id) . "'
                ORDER BY id ASC");
                
            // Loop through the applied gift cards to prepare info for each one.
            foreach ($applied_gift_cards as $key => $gift_card) {

                $gift_card['amount_info'] = prepare_price_for_output($gift_card['amount'] * 100, false, $discounted_price = '', 'html');

                $gift_card['old_balance_info'] = prepare_price_for_output($gift_card['old_balance'] * 100, false, $discounted_price = '', 'html');

                $gift_card['new_balance_info'] = prepare_price_for_output($gift_card['new_balance'] * 100, false, $discounted_price = '', 'html');

                if ($gift_card['givex'] == 0) {
                    $gift_card['protected_code'] = protect_gift_card_code($gift_card['code']);
                } else {
                    $gift_card['protected_code'] = protect_givex_gift_card_code($gift_card['code']);
                }

                $applied_gift_cards[$key] = $gift_card;

            }

        }
        if(($installment_charges > 0)&&($payment_installment >= 2)){
            $total += $installment_charges;
            $number_of_installment = $payment_installment;
            $installment_charges_info = prepare_price_for_output($installment_charges * 100, false, $discounted_price = '', 'html');
        }

        // If there is a discount, tax, shipping, or gift card discount,
        // then show subtotal row.
        if ($discount_info or $tax_info or $shipping_info or $gift_card_discount_info or $installment_charges_info) {
            $show_subtotal = true;
        }

        // If there is a credit card surcharge, then prepare info for it.
        if ($surcharge) {
            $total += $surcharge;

            $surcharge_info = prepare_price_for_output($surcharge * 100, false, $discounted_price = '', 'html');
        }

        // A placed order shows the total it was charged, the one the order
        // history lists.
        if ($figures['total'] !== null) {
            $total = $figures['total'] / 100;
        }

        $total_info = prepare_price_for_output($total * 100, false, $discounted_price = '', 'html');
        
        // If the visitor's currency is different from the base currency,
        // then show actual base currency amount and disclaimer
        // because the base currency will be charged.
        if (pg_order_display_converts()) {
            $base_currency_total_info = '<span style="white-space: nowrap">' . prepare_amount($total) . ' ' . h(BASE_CURRENCY_CODE) . '</span>';

            $base_currency_name = pg_base_currency_label();

            $total_disclaimer = true;
        }

        // If there is at least one recurring item, then prepare payment periods.
        if ($recurring_items) {
            // Loop through payment periods in order to prepare info
            // and remove ones that are not relevant to this order.
            foreach ($payment_periods as $key => $payment_period) {

                if ($payment_period['exists']) {

                    $payment_period['subtotal_info'] = prepare_price_for_output($payment_period['subtotal'] * 100, false, $discounted_price = '', 'html');

                    $payment_period['total'] = $payment_period['subtotal'];

                    if (pg_order_view_period_tax_shown(ECOMMERCE_TAX, $payment_period['tax'])) {

                        // If the tax is negative then set it to zero.  The tax
                        // might be negative if there are negative price products.
                        // We don't want to allow a negative tax though.
                        if ($payment_period['tax'] < 0) {
                            $payment_period['tax'] = 0;
                        }

                        $payment_period['total'] += $payment_period['tax'];

                        $payment_period['tax_info'] = prepare_price_for_output($payment_period['tax'] * 100, false, $discounted_price = '', 'html');
                        
                    }

                    $payment_period['total_info'] = prepare_price_for_output($payment_period['total'] * 100, false, $discounted_price = '', 'html');

                    $payment_periods[$key] = $payment_period;

                } else {
                    unset($payment_periods[$key]);
                }

            }
        }

        // If there is an order discount and this offer has not already
        // been added to the applied offers, then add it.
        if ($discount_offer_id and !in_array($discount_offer_id, $applied_offers)) {
            $applied_offers[] = $discount_offer_id;
        }

        // Loop through the offers in order to get more info about each one.
        foreach ($applied_offers as $key => $offer_id) {
            $offer = db_item(
                "SELECT id, code, description
                FROM offers WHERE id = '" . e($offer_id) . "'");

            if ($offer) {
                $offer['description'] = pg_offer_public_label($offer);
                $applied_offers[$key] = $offer;
            } else {
                unset($applied_offers[$key]);
            }
        }

        // If tax is enabled and tax-exempt is allowed, then prepare tax-exempt
        // value from the customer.
        if (ECOMMERCE_TAX and ECOMMERCE_TAX_EXEMPT) {
            settype($tax_exempt, 'bool');

        // Otherwise force tax-exempt to be false.
        } else {
            $tax_exempt = false;
        }

        // get custom field information
        $query =
            "SELECT
                custom_field_1_label,
                custom_field_2_label
            FROM billing_information_pages
            WHERE page_id = ?";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['billing_information_page_id'] ?? ''))) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        // The labels come from the billing information page of this visit's
        // checkout; a customer who only looks back at an order has none.
        $custom_field_1_label = $row['custom_field_1_label'] ?? '';
        $custom_field_2_label = $row['custom_field_2_label'] ?? '';

        $fields = array();

        // Get custom billing form info, if it exists.
        $form_info = get_form_review_info(array(
            'type' => 'custom_billing_form',
            'order_id' => $order_id));

        if ($form_info) {
            $billing_form = true;
            $billing_form_title = $form_info['title'];
            $fields = $form_info['fields'];
        }

        $payment_method_label = '';

        if ($payment_method) {

            // The customer sees the name the checkout offered the method under.
            $payment_method_label = pg_order_payment_name_of($order_id, $payment_method);

            if ($payment_method == 'Credit/Debit Card') {

                // if the credit card number is not already protected, then protect it
                if (mb_substr($card_number, 0, 1) != '*') {
                    // if the credit card number is encrypted, then decrypt it and then protect it
                    if (mb_strlen($card_number) > 16) {
                        // if encryption is enabled, then decrypt the credit card number
                        if (
                            (defined('ENCRYPTION_KEY') == TRUE)
                            && (extension_loaded('openssl') == TRUE)
                        ) {
                            $card_number = decrypt_credit_card_number($card_number, ENCRYPTION_KEY);
                            
                            // if the credit card number is not numeric, then there was a decryption error, so clear credit card number
                            if (is_numeric($card_number) == FALSE) {
                                $card_number = '';
                                
                            // else the decryption was successful, so protect credit card number
                            } else {
                                $card_number = protect_credit_card_number($card_number);
                            }
                            
                        // else encryption is disabled, so clear credit card number
                        } else {
                            $card_number = '';
                        }
                        
                    // else the credit card number is not encrypted, so just protect it
                    } else {
                        $card_number = protect_credit_card_number($card_number);
                    }
                }

            }

        }

        // An account the order's auto-registration opened. No password is
        // handed out: $auto_registration_password, which layouts written
        // before print under a "Password" label, carries a sentence with
        // the set password link (see pg_cf_new_account_password_note()).
        $auto_registration_email_address = pg_order_new_account_email();
        $auto_registration = ($auto_registration_email_address !== '');
        $auto_registration_for_customer = pg_order_new_account_drawn_for_customer();
        $auto_registration_set_password_url = $auto_registration ? pg_order_new_account_link() : '';
        $auto_registration_password = $auto_registration ? pg_cf_new_account_password_note($auto_registration_set_password_url, $auto_registration_for_customer) : '';

        $currency = false;
        $currency_attributes = '';
        $currencies = array();
        $currency_system = '';

        if (pg_currency_choice_shown()) {
            // Get all currencies where the exchange rate is not 0, with base currency first.
            $currencies = db_items(
                "SELECT
                    id,
                    name,
                    base,
                    code,
                    symbol,
                    exchange_rate
                FROM currencies
                WHERE exchange_rate != '0'
                ORDER BY
                    base DESC,
                    name ASC");

            // If there is at least one extra currency, in addition to the base currency,
            // then continue to prepare currency info.
            if (count($currencies) > 1) {

                $currency = true;

                $currency_attributes =
                    'action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/update_currency.php" ' .
                    'method="post"';

                $currency_options = array();

                foreach ($currencies as $currency) {
                    $label = h(pg_currency_label($currency['name']) . ' (' . $currency['code'] . ')');

                    $currency_options[$label] = $currency['id'];
                }

                $form->set('currency_id', 'options', $currency_options);
                $form->set('currency_id', VISITOR_CURRENCY_ID);
                $form->set('send_to', REQUEST_URL);

                $currency_system =
                    get_token_field() . '
                    <input type="hidden" name="send_to">
                    <script>software.init_currency()</script>';

            } else {
                $currencies = array();
            }
        }
        // Nothing was bought yet, or the order was cancelled.
        if (!pg_order_page_messages_shown($status)) {
            $order_receipt_messages = array();
        }

        $content = render_layout(array(
            'page_id' => $page_id,
            'messages' => $form->get_messages(),
            'form' => $form,
            'status' => $status,
            'reference_code' => $reference_code,
            'order_user_id' => $order_user_id,
            'order_id' => $order_id,
            'order_receipt_messages' => $order_receipt_messages,
            'order_number' => $order_number,
            'order_date' => $order_date,
            'recipients' => $recipients,
            'product_description_type' => $product_description_type,
            'show_subtotal' => $show_subtotal,
            'subtotal' => $subtotal,
            'subtotal_info' => $subtotal_info,
            'discount' => $discount,
            'discount_info' => $discount_info,
            'tax' => $tax,
            'tax_info' => $tax_info,
            'shipping' => $shipping,
            'shipping_info' => $shipping_info,
            'applied_gift_cards' => $applied_gift_cards,
            'number_of_applied_gift_cards' => count($applied_gift_cards),
            'gift_card_discount' => $gift_card_discount,
            'gift_card_discount_info' => $gift_card_discount_info,
            'number_of_installment' => $number_of_installment,
            'installment_charges' => $installment_charges,
            'installment_charges_info' => $installment_charges_info,
            'surcharge' => $surcharge,
            'surcharge_info' => $surcharge_info,
            'total' => $total,
            'total_info' => $total_info,
            'base_currency_total_info' => $base_currency_total_info,
            'base_currency_name' => $base_currency_name,
            'total_disclaimer' => $total_disclaimer,
            'taxable_items' => $taxable_items,
            'shippable_items' => $shippable_items,
            'nonrecurring_items' => $nonrecurring_items,
            'recurring_items' => $recurring_items,
            'arrival_dates' => $arrival_dates,
            'start_date' => $start_date,
            'payment_periods' => $payment_periods,
            'applied_offers' => $applied_offers,
            'number_of_applied_offers' => count($applied_offers),
            'custom_field_1_label' => $custom_field_1_label,
            'custom_field_1' => $custom_field_1,
            'custom_field_2_label' => $custom_field_2_label,
            'custom_field_2' => $custom_field_2,
            'billing_salutation' => $billing_salutation,
            'billing_first_name' => $billing_first_name,
            'billing_last_name' => $billing_last_name,
            'billing_company' => $billing_company,
            'billing_address_1' => $billing_address_1,
            'billing_address_2' => $billing_address_2,
            'billing_city' => $billing_city,
            'billing_state' => $billing_state,
            'billing_zip_code' => $billing_zip_code,
            'billing_country' => $billing_country,
            'billing_phone_number' => $billing_phone_number,
            'billing_fax_number' => $billing_fax_number,
            'billing_email_address' => $billing_email_address,
            'po_number' => $po_number,
            'tax_exempt' => $tax_exempt,
            'discount_offer_id' => $discount_offer_id,
            'billing_form' => $billing_form,
            'billing_form_title' => $billing_form_title,
            'fields' => $fields,
            'payment_method' => $payment_method,
            'payment_method_label' => $payment_method_label,
            'payment_confirming_note' => $payment_confirming_note,
            'card_type' => $card_type,
            'card_number' => $card_number,
            'cardholder' => $cardholder,
            'auto_registration' => $auto_registration,
            'auto_registration_email_address' => $auto_registration_email_address,
            'auto_registration_password' => $auto_registration_password,
            'auto_registration_set_password_url' => $auto_registration_set_password_url,
            'auto_registration_for_customer' => $auto_registration_for_customer,
            'currency_symbol' => pg_visitor_currency_parts()['symbol'],
            'currency_code' => pg_visitor_currency_parts()['suffix'],
            'currency' => $currency,
            'currency_attributes' => $currency_attributes,
            'currencies' => $currencies,
            'shipped_quantities_exist' => $shipped_quantities_exist,
            'number_of_shipped_quantity_columns' => $number_of_shipped_quantity_columns,
            'my_account_url' => pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY),
            'currency_system' => $currency_system));

        $content = $form->prepare($content);

        $form->remove();

        $content = pg_order_long_words_breakable($content);

        return
            '<div class="software_order_view">
                '  . $output_order_state . $output_return_messages . $content . $output_returns . '
            </div>';

    }

}