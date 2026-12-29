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

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

// Nothing is sold while the shop is switched off.
pg_shop_off_refuse();

validate_token_field();
require_cookies();
initialize_order();

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
pg_widget_load('order_form');
$liveform = new liveform('order_form');
$liveform->add_fields_to_session();

// The page, the drop-down layout's product and quantity, and the recipient each post one
// value (the list layout's per-product fields are checked in its loop below). One posted
// as an array (quantity[]=) counts as not given, as for an empty field.
pg_liveform_single_values($liveform, array('page_id', 'product_id', 'quantity', 'donation_amount', 'ship_to', 'add_name'));

// get page type properties for order form
$query =
    "SELECT
        order_form_pages.product_group_id,
        order_form_pages.product_layout,
        order_form_pages.add_button_next_page_id,
        order_form_pages.skip_button_next_page_id,
        page.page_name,
        page.page_folder AS folder_id
    FROM order_form_pages
    LEFT JOIN page ON order_form_pages.page_id = page.page_id
    WHERE order_form_pages.page_id = ?";
$result = db_q($query, array((int) $liveform->get_field_value('page_id'))) or output_error('Query failed.');

$row = mysqli_fetch_assoc($result);

// A page the visitor may not open is answered as one that does not exist. One
// that opens to whoever signs in, or goes on as a guest, is asked for below.
if (!$row || (pg_page_for_visitor($liveform->get_field_value('page_id'), 'order form', true) === null)) {
    if ($row) {
        log_activity(pg_log_lang(array('string' => 'access denied to submit order form ({var:1}) because visitor does not have access to view order form', 'vars' => array($row['page_name']))), $_SESSION['sessionusername'] ?? '');
    }

    pg_page_not_found();
}

$product_group_id = $row['product_group_id'];
$product_layout = $row['product_layout'];
$add_button_next_page_id = $row['add_button_next_page_id'];
$skip_button_next_page_id = $row['skip_button_next_page_id'];
$page_name = $row['page_name'];
$folder_id = $row['folder_id'];

// If visitor does not have view access to the order that he/she claimed they submitted, log and output error.
if (pg_page_view_access($liveform->get_field_value('page_id'), $folder_id) == false) {
    log_activity(pg_log_lang(array('string' => 'access denied to submit order form ({var:1}) because visitor does not have access to view order form', 'vars' => array($page_name))), $_SESSION['sessionusername'] ?? '');
    output_error(lang('You do not have access to submit this order form.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

// The widget's box that takes the order as a pasted list posts here too.
if (isset($_POST['order_list'])) {
    $order_list_page_id = (int) $liveform->get_field_value('page_id');
    $liveform->remove_form('order_form');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_order_site.php');
    pg_pasted_site_post($order_list_page_id, $add_button_next_page_id);
}

// if the add button was clicked or the enter key was pressed, then proceed with adding products to order
if (($liveform->field_in_session('submit_add') == true) || ($liveform->field_in_session('submit_skip') == false)) {
    // Nothing is sold while the shop's prices are carried over to another base currency.
    if (pg_base_move_sale_refuse($liveform)) {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($liveform->get_field_value('page_id'))));
        exit();
    }

    // process products differently depending on page layout
    switch ($product_layout) {
        case '':
        case 'list':
            // get all products that are in product group
            $query =
                "SELECT
                    products.id,
                    products.name,
                    products.enabled,
                    products.short_description,
                    products.selection_type,
                    products.default_quantity,
                    products.recurring,
                    products.recurring_schedule_editable_by_customer,
                    products.start,
                    products.number_of_payments,
                    products.payment_period,
                    products.shippable,
                    products.inventory,
                    " . pg_stock_web_sql('products') . " AS inventory_quantity,
                    products.backorder
                FROM products_groups_xref
                LEFT JOIN products ON products.id = products_groups_xref.product
                INNER JOIN product_groups ON product_groups.id = products_groups_xref.product_group
                WHERE
                    (products_groups_xref.product_group = ?)
                    AND (product_groups.enabled = '1')
                ORDER BY products_groups_xref.sort_order, products.name";
            $result = db_q($query, array((string) $product_group_id)) or output_error('Query failed.');
            
            $products = array();
            
            // loop through results in order to add results to products array
            while ($row = mysqli_fetch_assoc($result)) {
                $products[] = $row;
            }

            $selected_products = array();

            // loop through products in order to determine which products were selected and perform validation
            foreach ($products as $product) {
                // The product's check box, quantity or donation amount and its recurring schedule
                // post one value each; one posted as an array counts as not given: the product is
                // not selected, or a required schedule field is reported missing.
                pg_liveform_single_values($liveform, array('product_' . $product['id'], 'donation_' . $product['id'], 'recurring_payment_period_' . $product['id'], 'recurring_number_of_payments_' . $product['id'], 'recurring_start_date_' . $product['id']));

                // assume that the product is not available until we find out otheriwse
                $available = FALSE;
                
                // If the product is enabled and there are not any inventory issues,
                // then the product is available.
                if (
                    ($product['enabled'] == 1)
                    &&
                    (
                        ($product['inventory'] == 0)
                        || ($product['inventory_quantity'] > 0)
                        || ($product['backorder'] == 1)
                    )
                ) {
                    $available = TRUE;
                }
                
                // assume that the product was not selected, until we find out otherwise
                $selected = false;
                
                // determine if the product is being added differently based on selection type
                switch ($product['selection_type']) {
                    case 'checkbox':
                        // if product was checked, then determine if we should add product to order
                        if ($liveform->get_field_value('product_' . $product['id'])) {
                            // A check box adds the default quantity: refused, as on the product
                            // page, when the product tracks stock with fewer left and no back orders.
                            if (($available == TRUE) && (pg_cart_add_stock_refusal($product, pg_product_default_quantity($product['default_quantity'])) === 'short')) {
                                $liveform->mark_error('product_' . $product['id'], pg_of_refusal_named($product, lang(array('string' => 'Not enough stock. Available: {var:1}', 'vars' => array((int) $product['inventory_quantity'])))));

                            // A pre-order takes no more than its limit.
                            } elseif (($available == TRUE) && (($preorder_refusal = pg_preorder_add_refusal($product['id'], pg_product_default_quantity($product['default_quantity']))) !== '')) {
                                $liveform->mark_error('product_' . $product['id'], pg_of_refusal_named($product, $preorder_refusal));

                            // if the product is available, then add product
                            } elseif ($available == TRUE) {
                                $selected = true;
                                
                                $selected_products[] = array(
                                    'id' => $product['id'],
                                    'quantity' => pg_product_default_quantity($product['default_quantity']),
                                    'donation_amount' => 0,
                                    'ship_to' => $liveform->get_field_value('ship_to'),
                                    'add_name' => $liveform->get_field_value('add_name'),
                                    'recurring' => $product['recurring'],
                                    'recurring_schedule_editable_by_customer' => $product['recurring_schedule_editable_by_customer'],
                                    'start' => $product['start'],
                                    'number_of_payments' => $product['number_of_payments'],
                                    'payment_period' => $product['payment_period']
                                );
                                
                            // else the product is not available, so add error
                            } else {
                                $liveform->mark_error('product_' . $product['id'], lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => h(pg_tr_data_text(pg_product_store_name($product['short_description'], $product['name']))))), false);
                            }
                        }
                        break;
                        
                    case 'quantity':
                        // Read with the site's separators (pg_cart_posted_quantity()):
                        // "1.250" on a site that writes 4.999,00 is 1250, and "2,5"
                        // stays as typed, so the check below refuses it.
                        $posted_quantity = pg_cart_posted_quantity($liveform->get_field_value('product_' . $product['id']));
                        if ($posted_quantity !== null) {
                            $liveform->assign_field_value('product_' . $product['id'], (string) $posted_quantity);
                        }

                        // if quantity entered is valid and greater than zero, then determine if we should add quantity to product in order
                        if ($posted_quantity > 0) {
                            // A quantity past the stock of a product that tracks it and takes no
                            // back orders is refused, as on the product page.
                            // More pieces than the product has forms for speak first.
                            $form_refusal = ($available == TRUE) ? pg_product_form_add_refusal($product['id'], $liveform->get_field_value('product_' . $product['id'])) : '';

                            if ($form_refusal !== '') {
                                $liveform->mark_error('product_' . $product['id'], pg_of_refusal_named($product, h($form_refusal)));

                            } elseif (($available == TRUE) && (pg_cart_add_stock_refusal($product, (int) $liveform->get_field_value('product_' . $product['id'])) === 'short')) {
                                $liveform->mark_error('product_' . $product['id'], pg_of_refusal_named($product, lang(array('string' => 'Not enough stock. Available: {var:1}', 'vars' => array((int) $product['inventory_quantity'])))));

                            // A pre-order takes no more than its limit.
                            } elseif (($available == TRUE) && (($preorder_refusal = pg_preorder_add_refusal($product['id'], (int) $liveform->get_field_value('product_' . $product['id']))) !== '')) {
                                $liveform->mark_error('product_' . $product['id'], pg_of_refusal_named($product, $preorder_refusal));

                            // if the product is available, then add quantity
                            } elseif ($available == TRUE) {
                                $selected = true;
                                
                                $selected_products[] = array(
                                    'id' => $product['id'],
                                    'quantity' => $liveform->get_field_value('product_' . $product['id']),
                                    'donation_amount' => 0,
                                    'ship_to' => $liveform->get_field_value('ship_to'),
                                    'add_name' => $liveform->get_field_value('add_name'),
                                    'recurring' => $product['recurring'],
                                    'recurring_schedule_editable_by_customer' => $product['recurring_schedule_editable_by_customer'],
                                    'start' => $product['start'],
                                    'number_of_payments' => $product['number_of_payments'],
                                    'payment_period' => $product['payment_period']
                                );
                                
                            // else the product is not available, so add error
                            } else {
                                $liveform->mark_error('product_' . $product['id'], lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => h(pg_tr_data_text(pg_product_store_name($product['short_description'], $product['name']))))), false);
                            }

                        // A box the shopper filled with no whole number ("2,5", "-1")
                        // says so instead of leaving the product out in silence.
                        } elseif (($posted_quantity === null) && (trim((string) $liveform->get_field_value('product_' . $product['id'])) !== '')) {
                            $liveform->mark_error('product_' . $product['id'], pg_of_refusal_named($product, lang('Please enter a valid quantity.')));
                        }
                        break;
                        
                    case 'donation':
                        $typed_donation = (string) $liveform->get_field_value('donation_' . $product['id']);

                        // A box left blank is a product not chosen.
                        if (trim($typed_donation) === '') {
                            break;
                        }

                        $donation_amount = pg_parse_amount($typed_donation);
                        // Minor units: the cart's own currency in a market's cart, else
                        // the visitor's display currency divided back into base.
                        $donation_amount = pg_market_cart_typed_minor($donation_amount);
                        
                        // An amount that cannot be taken ("abc", 0, one past what a line
                        // holds) says so instead of leaving the gift out in silence.
                        $donation_refusal = pg_donation_amount_refusal($typed_donation, $donation_amount, pg_donation_amount_in_cart($product['id']));

                        if ($donation_refusal !== '') {
                            $liveform->mark_error('donation_' . $product['id'], pg_of_refusal_named($product, $donation_refusal));
                        } else {
                            // if the product is available, then add donation
                            if ($available == TRUE) {
                                $selected = true;
                                
                                $selected_products[] = array(
                                    'id' => $product['id'],
                                    'quantity' => 1,
                                    'donation_amount' => $donation_amount,
                                    'ship_to' => $liveform->get_field_value('ship_to'),
                                    'add_name' => $liveform->get_field_value('add_name'),
                                    'recurring' => $product['recurring'],
                                    'recurring_schedule_editable_by_customer' => $product['recurring_schedule_editable_by_customer'],
                                    'start' => $product['start'],
                                    'number_of_payments' => $product['number_of_payments'],
                                    'payment_period' => $product['payment_period']
                                );
                                
                            // else the product is not available, so add error
                            } else {
                                $liveform->mark_error('donation_' . $product['id'], lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => h(pg_tr_data_text(pg_product_store_name($product['short_description'], $product['name']))))), false);
                            }
                        }
                        break;
                        
                    case 'autoselect':
                        // if the product is available, then check if we should add product
                        if ($available == TRUE) {
                            // assume that there is no ship to id for this product until we find out otherwise
                            $ship_to_id = 0;
                            
                            // If shipping is on and product is shippable, and mode is single-recipient
                            // or if mode is multi-recipient and a recipient has been selected or entered,
                            // then create ship to record or get existing ship to id.
                            // We do the extra checks to make sure that the visitor has selected/entered
                            // a recipient, because we don't want to create a ship to record until that is done.
                            // We deal with showing an error for that condition further below.
                            if (
                                (ECOMMERCE_SHIPPING == true)
                                && ($product['shippable'] == 1)
                                &&
                                (
                                    (ECOMMERCE_RECIPIENT_MODE == 'single recipient')
                                    ||
                                    (
                                        (
                                            ($liveform->get_field_value('ship_to') != '')
                                            && ($liveform->get_field_value('ship_to') != '- add name below -')
                                        )
                                        || ($liveform->get_field_value('add_name') != '')
                                    )
                                )
                            ) {
                                $ship_to_id = create_or_get_ship_to($liveform->get_field_value('ship_to'), $liveform->get_field_value('add_name'));
                            }

                            require_once(dirname(__FILE__) . '/check_for_products_in_cart.php');
                            
                            // if the product is not already in the order or ship to (if applicable), then continue to prepare to add product to order
                            if (
                                !check_for_products_in_cart(array(
                                    'products' => array($product),
                                    'quantity' => 1,
                                    'recipient' => array('id' => $ship_to_id)))
                            ) {
                                $selected = true;
                                
                                $selected_products[] = array(
                                    'id' => $product['id'],
                                    'quantity' => pg_product_default_quantity($product['default_quantity']),
                                    'donation_amount' => 0,
                                    'ship_to' => $liveform->get_field_value('ship_to'),
                                    'add_name' => $liveform->get_field_value('add_name'),
                                    'recurring' => $product['recurring'],
                                    'recurring_schedule_editable_by_customer' => $product['recurring_schedule_editable_by_customer'],
                                    'start' => $product['start'],
                                    'number_of_payments' => $product['number_of_payments'],
                                    'payment_period' => $product['payment_period']
                                );
                            }
                        
                        // else the product is not available, so add error
                        } else {
                            $liveform->mark_error('autoselect_' . $product['id'], lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => h(pg_tr_data_text(pg_product_store_name($product['short_description'], $product['name']))))), false);
                        }
                        
                        break;
                }

                // If this product was selected, then validate a few things.
                if ($selected == true) {
                    // If the product is a recurring product
                    // and the product's recurring schedule is editable by the customer,
                    // then validate data for product
                    if (
                        ($product['recurring'] == 1)
                        && ($product['recurring_schedule_editable_by_customer'] == 1)
                    ) {
                        $liveform->validate_required_field('recurring_payment_period_' . $product['id'], lang('Frequency is required.'));

                        // Only a period from the fixed option list may be stored: the value
                        // comes straight from the customer's POST and is later shown in the
                        // cart and on the order. Anything else is refused here, before the
                        // product is added, and the customer is asked to pick again.
                        if (in_array((string) $liveform->get_field_value('recurring_payment_period_' . $product['id']), array_values(get_payment_period_options()), true) == false) {
                            $liveform->mark_error('recurring_payment_period_' . $product['id'], lang('Frequency is required.'));
                        }
                        
                        // if credit/debit card is enabled as a payment method and the payment gateway is set to ClearCommerce or First Data Global Gateway
                        // then require number of payments
                        if (
                            (ECOMMERCE_CREDIT_DEBIT_CARD == true)
                            &&
                            (
                                (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce')
                                || (ECOMMERCE_PAYMENT_GATEWAY == 'First Data Global Gateway')
                            )
                        ) {
                            $liveform->validate_required_field('recurring_number_of_payments_' . $product['id'], lang('Number of Payments is required.'));
                        }
                        
                        // if credit/debit card payment method is not enabled or the payment gateway is not ClearCommerce, then require start date
                        if ((ECOMMERCE_CREDIT_DEBIT_CARD == false) || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')) {
                            $liveform->validate_required_field('recurring_start_date_' . $product['id'], lang('Start Date is required.'));
                        }
                        
                        // A whole number (blank is no limit), in the gateway's range: the
                        // value goes into an unsigned column, where "3.5" or "abc" made
                        // the update fail after the line was added.
                        $payments_check = pg_of_payments_check($liveform->get_field_value('recurring_number_of_payments_' . $product['id']), ECOMMERCE_CREDIT_DEBIT_CARD == true, (string) ECOMMERCE_PAYMENT_GATEWAY);
                        if (($payments_check[1] !== '') && ($liveform->check_field_error('recurring_number_of_payments_' . $product['id']) == false)) {
                            $liveform->mark_error('recurring_number_of_payments_' . $product['id'], $payments_check[1]);
                        }
                        
                        // if credit/debit card payment method is not enabled or the payment gateway is not ClearCommerce and there is a value for the start date, then validate start date
                        if (
                            (
                                (ECOMMERCE_CREDIT_DEBIT_CARD == false)
                                || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')
                            )
                            && ($liveform->get_field_value('recurring_start_date_' . $product['id']) != '')
                        ) {
                            // if the date is not valid, then mark error
                            if (validate_date($liveform->get_field_value('recurring_start_date_' . $product['id'])) == false) {
                                $liveform->mark_error('recurring_start_date_' . $product['id'], lang('Start Date must contain a valid date.'));
                                
                            // else the date is valid, so check if date is in the past
                            } else {
                                $start_date_for_comparison = prepare_form_data_for_input($liveform->get_field_value('recurring_start_date_' . $product['id']), 'date');
                                
                                // if the date is in the past, then mark error
                                if ($start_date_for_comparison < date('Y-m-d')) {
                                    $liveform->mark_error('recurring_start_date_' . $product['id'], lang('Start Date may not contain a date in the past.'));
                                }
                            }
                        }

                        // A second add joins the line the cart already holds, which has
                        // one schedule: another frequency would rewrite the first one's.
                        if (
                            !$liveform->check_field_error('recurring_payment_period_' . $product['id'])
                            && !$liveform->check_field_error('recurring_number_of_payments_' . $product['id'])
                            && !$liveform->check_field_error('recurring_start_date_' . $product['id'])
                            && pg_recurring_schedule_clashes($product['id'], array(
                                'recurring_payment_period'     => (string) $liveform->get_field_value('recurring_payment_period_' . $product['id']),
                                'recurring_number_of_payments' => $payments_check[0],
                                'recurring_start_date'         => ((ECOMMERCE_CREDIT_DEBIT_CARD == false) || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce'))
                                    ? prepare_form_data_for_input($liveform->get_field_value('recurring_start_date_' . $product['id']), 'date')
                                    : date('Y-m-d'),
                            ))
                        ) {
                            $liveform->mark_error('recurring_payment_period_' . $product['id'], lang('Your cart already holds this with another payment schedule. Change it in your cart, or place a separate order for this one.'));
                        }
                    }

                    // If multi-recipient shipping is enabled and this product is shippable,
                    // and we have not already added an error for the ship to field,
                    // and a recipient was not selected,
                    // and the add name field is blank,
                    // then add error to ship to field and add name field.
                    if (
                        (ECOMMERCE_SHIPPING == true)
                        && (ECOMMERCE_RECIPIENT_MODE == 'multi-recipient')
                        && ($product['shippable'] == 1)
                        && ($liveform->check_field_error('ship_to') == false)
                        && (
                            ($liveform->get_field_value('ship_to') == '')
                            || ($liveform->get_field_value('ship_to') == '- add name below -')
                        )
                        && ($liveform->get_field_value('add_name') == '')
                    ) {
                        $liveform->mark_error('ship_to', lang('Please select or enter a recipient.'));
                        $liveform->mark_error('add_name');
                    }
                }
            }
            
            // A ticket of an event is refused before any product of the form is added.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
            foreach (array_keys(pg_event_ticket_only(array_column($selected_products, 'id'))) as $product_id) {
                $liveform->mark_error('product_' . $product_id, pg_event_ticket_only_html(pg_event_ticket_only_refusal($product_id)));
            }

            // if there is an error, then forward user back to previous screen
            if ($liveform->check_form_errors() == true) {
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($liveform->get_field_value('page_id'))));
                exit();
            }
            
            // loop through selected products in order to add products to order
            foreach ($selected_products as $product) {
                // add product to order
                $order_item_id = add_order_item($product['id'], $product['quantity'], $product['donation_amount'], $product['ship_to'], $product['add_name']);

                // A line over its quantity limit was refused by add_order_item().
                $quantity_refusal = pg_line_quantity_refusal_take();
                if ($quantity_refusal !== '') {
                    $liveform->mark_error('', pg_line_quantity_refusal_html($quantity_refusal));
                    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($liveform->get_field_value('page_id'))));
                    exit();
                }
                
                // if the product is a recurring product, then update recurring values for order item
                if ($product['recurring'] == 1) {
                    // if the customer can set the recurring schedule for this product then set values that customer entered
                    if ($product['recurring_schedule_editable_by_customer'] == 1) {
                        // set values that will be updated
                        $recurring_payment_period = (string) $liveform->get_field_value('recurring_payment_period_' . $product['id']);
                        $recurring_number_of_payments = pg_of_payments_check($liveform->get_field_value('recurring_number_of_payments_' . $product['id']), ECOMMERCE_CREDIT_DEBIT_CARD == true, (string) ECOMMERCE_PAYMENT_GATEWAY)[0];
                        
                        // if credit/debit card payment method is not enabled or the payment gateway is not ClearCommerce, then set start date to the value that the customer entered
                        if ((ECOMMERCE_CREDIT_DEBIT_CARD == false) || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')) {
                            $recurring_start_date = prepare_form_data_for_input($liveform->get_field_value('recurring_start_date_' . $product['id']), 'date');
                            
                        // otherwise, set start date to today's date, because there was not a start date field
                        } else {
                            $recurring_start_date = date('Y-m-d');
                        }
                        
                    // else the customer cannot set the recurring schedule for this product, so use values from product
                    } else {
                        // if the payment period is blank, then default to Monthly
                        if ($product['payment_period'] == '') {
                            $recurring_payment_period = 'Monthly';
                            
                        // else the payment period is not blank, so set to the value in the product
                        } else {
                            $recurring_payment_period = $product['payment_period'];
                        }
                        
                        $recurring_number_of_payments = $product['number_of_payments'];
                        $recurring_start_date = date('Y-m-d', pg_calendar_days_later($product['start']));
                    }
                    
                    // update recurring fields for order item
                    $query =
                        "UPDATE order_items
                        SET
                            recurring_payment_period = ?,
                            recurring_number_of_payments = ?,
                            recurring_start_date = ?
                        WHERE id = ?";
                    $result = db_q($query, array(
                        (string) $recurring_payment_period,
                        (string) $recurring_number_of_payments,
                        (string) $recurring_start_date,
                        (string) $order_item_id)) or output_error('Query failed.');
                }
            }

            // If at least one product was added to the order, then offers for this order
            // need to be refreshed, so that the subtotal in a cart region is accurate.
            if (count($selected_products) > 0) {
                update_order_item_prices();
                apply_offers_to_cart();
            }
            
            break;

        case 'drop-down selection':
            // get information about product
            $query =
                "SELECT
                    products.id,
                    products.name,
                    products.enabled,
                    products.short_description,
                    products.selection_type,
                    products.price,
                    products.default_quantity,
                    products.inventory,
                    " . pg_stock_web_sql('products') . " AS inventory_quantity,
                    products.backorder
                FROM products
                INNER JOIN products_groups_xref ON products_groups_xref.product = products.id
                INNER JOIN product_groups ON product_groups.id = products_groups_xref.product_group
                WHERE
                    (products.id = ?)
                    AND (products_groups_xref.product_group = ?)
                    AND (product_groups.enabled = '1')
                LIMIT 1";
            $result = db_q($query, array((string) $liveform->get_field_value('product_id'), (string) $product_group_id)) or output_error('Query failed');
            // No row when the id names no product of the page's enabled group (unknown, empty,
            // posted as an array, or a product the page does not offer): the product then counts
            // as not available, without reading a row that is not there.
            $product = mysqli_fetch_assoc($result) ?: array('id' => 0, 'name' => '', 'enabled' => 0, 'short_description' => '', 'selection_type' => '', 'price' => 0, 'default_quantity' => 0, 'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 0);
            
            // If product is enabled and there are not any inventory issues,
            // then allow product to be added.
            if (
                ($product['enabled'] == 1)
                &&
                (
                    ($product['inventory'] == 0)
                    || ($product['inventory_quantity'] > 0)
                    || ($product['backorder'] == 1)
                )
            ) {
                // A quantity read with the site's separators (pg_cart_posted_quantity()):
                // "1.250" on a site that writes 4.999,00 is 1250, and "2,5" stays as
                // typed, so the checks below refuse it.
                $posted_quantity = pg_cart_posted_quantity($liveform->get_field_value('quantity'));
                if ($posted_quantity !== null) {
                    $liveform->assign_field_value('quantity', (string) $posted_quantity);

                // Something typed that is no quantity ("2,5", a tenth digit) is
                // refused for a donation too, whose quantity would else fall
                // back to the default one.
                } elseif (trim((string) $liveform->get_field_value('quantity')) !== '') {
                    $liveform->mark_error('quantity', lang('Please enter a valid quantity.'));
                    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($liveform->get_field_value('page_id'))));
                    exit();
                }

                // if product is a donation
                if ($product['selection_type'] == 'donation') {
                    $quantity = 1;
                    
                    // A posted whole number of at least one is the quantity; a missing,
                    // invalid or zero quantity falls back to the default quantity.
                    $actual_quantity = pg_order_form_posted_quantity($liveform->get_field_value('quantity'));

                    if ($actual_quantity < 1) {
                        $actual_quantity = pg_product_default_quantity($product['default_quantity']);
                    }

                    // The line is priced in the cart's currency, as add_order_item() prices
                    // any other line: a market's fixed price or the converted base price.
                    // The cart follows the visitor's market first, or a cart still in
                    // the market the visitor left priced the line in that one's currency.
                    pg_market_cart_sync();
                    $donation_amount = pg_market_cart_price($product['price'], $liveform->get_field_value('product_id')) * $actual_quantity;

                    // A donation whose amount the visitor types has no price: the
                    // amount is the one in the page's box.
                    if ($donation_amount <= 0) {
                        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_donation_box.php');
                        list($donation_amount, $donation_refusal) = pg_product_donation_read($liveform->get_field_value('donation_amount'), (int) $liveform->get_field_value('product_id'));

                        if ($donation_refusal !== '') {
                            $liveform->mark_error('donation_amount', h($donation_refusal));
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($liveform->get_field_value('page_id'))));
                            exit();
                        }
                    }

                // else product is not a donation, so just prepare quantity
                } else {
                    // If the quantity is not a whole number of at least one, then output error.
                    if (pg_order_form_posted_quantity($liveform->get_field_value('quantity')) < 1) {
                        $liveform->mark_error('quantity', lang('Please enter a valid quantity.'));
                        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($liveform->get_field_value('page_id'))));
                        exit();
                    }

                    $quantity = $liveform->get_field_value('quantity');
                    $donation_amount = 0;

                    // More pieces than the product has forms for, before the stock is
                    // looked at.
                    $form_refusal = pg_product_form_add_refusal($product['id'], $quantity);

                    if ($form_refusal !== '') {
                        $liveform->mark_error('quantity', h($form_refusal));
                        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($liveform->get_field_value('page_id'))));
                        exit();
                    }

                    // A quantity past the stock of a product that tracks it and takes no
                    // back orders is refused, as on the product page.
                    if (pg_cart_add_stock_refusal($product, (int) $quantity) === 'short') {
                        $liveform->mark_error('quantity', lang(array('string' => 'Not enough stock. Available: {var:1}', 'vars' => array((int) $product['inventory_quantity']))));
                        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($liveform->get_field_value('page_id'))));
                        exit();
                    }

                    // A pre-order takes no more than its limit.
                    $preorder_refusal = pg_preorder_add_refusal($liveform->get_field_value('product_id'), (int) $quantity);

                    if ($preorder_refusal !== '') {
                        $liveform->mark_error('quantity', $preorder_refusal);
                        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($liveform->get_field_value('page_id'))));
                        exit();
                    }
                }
                
                add_order_item($liveform->get_field_value('product_id'), $quantity, $donation_amount, $liveform->get_field_value('ship_to'), $liveform->get_field_value('add_name'));

                // A line over its quantity limit was refused by add_order_item().
                $quantity_refusal = pg_line_quantity_refusal_take();
                if ($quantity_refusal !== '') {
                    $liveform->mark_error('quantity', pg_line_quantity_refusal_html($quantity_refusal));
                    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($liveform->get_field_value('page_id'))));
                    exit();
                }

                // An item has been added to the order, so offers for this order
                // need to be refreshed, so that the subtotal in a cart region is accurate.
                update_order_item_prices();
                apply_offers_to_cart();
                
            // else the product is not available, so add error and forward user back to previous page
            } else {
                // A product the page does not offer has no name to tell.
                $product_label = pg_tr_data_text(pg_product_store_name($product['short_description'], $product['name']));
                $liveform->mark_error('product_id', ($product_label !== '')
                    ? lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => h($product_label)))
                    : lang('Sorry, the item is not currently available.'), false);
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($liveform->get_field_value('page_id'))));
                exit();
            }
            
            break;
    }

    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . pg_cart_next_page_path($add_button_next_page_id));
    
// else the skip button was clicked, so forward user to next page
} else {
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . encode_url_path(pg_live_page_name($skip_button_next_page_id)));
}

$liveform->remove_form('order_form');
?>
