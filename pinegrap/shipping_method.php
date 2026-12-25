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

// The form names the page it was posted from; the visitor comes back to it on
// an error and its settings hold the next page.
if (pg_page_for_visitor($_POST['page_id'] ?? '', 'shipping method', true) === null) {
    pg_page_not_found();
}

initialize_order();

// The form names the recipient, this page and the next one by id, each one string. One
// posted as an array (ship_to_id[]=) counts as empty: no recipient is found for it and
// the script stops below, and every later read of them gets a string.
foreach (array('ship_to_id', 'page_id', 'next_page_id') as $pg_post_field) {
    if (isset($_POST[$pg_post_field]) && !is_string($_POST[$pg_post_field])) {
        $_POST[$pg_post_field] = '';
    }
}

// get order id for ship to
$query =
    "SELECT
        order_id,
        address_1,
        state,
        zip_code,
        country,
        arrival_date
    FROM ship_tos
    WHERE id = ?";
$result = db_q($query, array((string) ($_POST['ship_to_id'] ?? ''))) or output_error('Query failed.');

// if ship to is not found, output error
if (mysqli_num_rows($result) == 0) {
    output_error(lang('The recipient could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

$row = mysqli_fetch_assoc($result);

// if order id for ship to is not equal to order id in session, output error
if ($row['order_id'] != ($_SESSION['ecommerce']['order_id'] ?? '')) {
    output_error(lang('You do not have access to this recipient.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// set state and country for ship to for later when we check to see if there are any invalid products
$state_code = $row['state'];
$country_code = $row['country'];
$ship_to_address_1 = $row['address_1'];
$ship_to_zip_code = $row['zip_code'];
$ship_to_arrival_date = $row['arrival_date'];

include_once('liveform.class.php');
$liveform = new liveform('shipping_method');

$liveform->add_fields_to_session();

// The method is one id; one posted as an array (shipping_method[]=) counts as not selected.
pg_liveform_single_values($liveform, array('shipping_method'));

$liveform->validate_required_field('shipping_method', lang('Please select a shipping method.'));

// if an error does not exist
if ($liveform->check_form_errors() == false) {
    /* begin: calculate shipping cost for selected shipping method */

    require_once(dirname(__FILE__) . '/shipping.php');

    // The method id comes from the shopper, so apply the same eligibility rules as the shipping
    // method screen: enabled, within its start/end time, not protected for this visitor, valid
    // for the address type, today's availability and the recipient's zones and arrival date.
    $shipping_method_check = check_shipping_method(array(
        'shipping_method_id' => $liveform->get_field_value('shipping_method'),
        'ship_to_id' => $_POST['ship_to_id'],
        'address_1' => $ship_to_address_1,
        'state' => $state_code,
        'zip_code' => $ship_to_zip_code,
        'country' => $country_code,
        'arrival_date' => $ship_to_arrival_date));

    if ($shipping_method_check['status'] != 'success') {
        log_activity(pg_log_lang(array(
            'string' => '{var:1} (Order ID: {var:2}, Ship To ID: {var:3}, Shipping Method ID: {var:4})',
            'vars'   => array($shipping_method_check['message'], $_SESSION['ecommerce']['order_id'] ?? '', $_POST['ship_to_id'], $liveform->get_field_value('shipping_method')))));
        // The step shows the sentence with the methods offered now.
        $liveform->mark_error('shipping_method', h($shipping_method_check['message']));
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . get_page_name($_POST['page_id']) . '?ship_to_id=' . urlencode($_POST['ship_to_id']));
        exit();
    }

    $shipping_method_id = (int)$shipping_method_check['shipping_method']['id'];

    // get shipping method info
    $query =
        "SELECT
            name,
            code,
            service,
            realtime_rate" . pg_shipping_label_rate_select() . ",
            base_rate,
            variable_base_rate,
            base_rate_2,
            base_rate_2_subtotal,
            base_rate_3,
            base_rate_3_subtotal,
            base_rate_4,
            base_rate_4_subtotal,
            primary_weight_rate,
            primary_weight_rate_first_item_excluded,
            secondary_weight_rate,
            secondary_weight_rate_first_item_excluded,
            item_rate,
            item_rate_first_item_excluded
        FROM shipping_methods
        WHERE id = ?";
    $result = db_q($query, array((string) $shipping_method_id)) or output_error('Query failed.');

    // if shipping method cannot be found, then shipping method was recently deleted or someone is trying to hack, so output error
    if (mysqli_num_rows($result) == 0) {
        output_error(lang('The selected shipping method could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $row = mysqli_fetch_assoc($result);
    $shipping_method_name = $row['name'];
    $shipping_method_code = $row['code'];
    $shipping_method_service = $row['service'];
    $shipping_method_realtime_rate = $row['realtime_rate'];
    $shipping_method_label_driver = $row['label_driver'];
    $shipping_method_label_service = $row['label_service'];
    $shipping_method_base_rate = $row['base_rate'];
    $shipping_method_variable_base_rate = $row['variable_base_rate'];
    $shipping_method_base_rate_2 = $row['base_rate_2'];
    $shipping_method_base_rate_2_subtotal = $row['base_rate_2_subtotal'];
    $shipping_method_base_rate_3 = $row['base_rate_3'];
    $shipping_method_base_rate_3_subtotal = $row['base_rate_3_subtotal'];
    $shipping_method_base_rate_4 = $row['base_rate_4'];
    $shipping_method_base_rate_4_subtotal = $row['base_rate_4_subtotal'];
    $shipping_method_primary_weight_rate = $row['primary_weight_rate'];
    $shipping_method_primary_weight_rate_first_item_excluded = $row['primary_weight_rate_first_item_excluded'];
    $shipping_method_secondary_weight_rate = $row['secondary_weight_rate'];
    $shipping_method_secondary_weight_rate_first_item_excluded = $row['secondary_weight_rate_first_item_excluded'];
    $shipping_method_item_rate = $row['item_rate'];
    $shipping_method_item_rate_first_item_excluded = $row['item_rate_first_item_excluded'];

    // check_shipping_method() returns the recipient's zone that is allowed for this method. A method
    // that is forced because no methods intersect for the destination has no zone, so no zone rates.
    $zone_id = '';
    $zone_base_rate = 0;
    $zone_primary_weight_rate = 0;
    $zone_secondary_weight_rate = 0;
    $zone_item_rate = 0;

    if (!empty($shipping_method_check['zone']['id'])) {
        $zone_id = (int)$shipping_method_check['zone']['id'];

        // get zone info
        $query = "SELECT base_rate, primary_weight_rate, secondary_weight_rate, item_rate FROM zones WHERE id = ?";
        $result = db_q($query, array((string) $zone_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        if ($row) {
            $zone_base_rate = $row['base_rate'];
            $zone_primary_weight_rate = $row['primary_weight_rate'];
            $zone_secondary_weight_rate = $row['secondary_weight_rate'];
            $zone_item_rate = $row['item_rate'];
        }
    }

    // A pickup at a location is free: it takes no zone rate and no extra
    // shipping cost (the zone still decides where it is offered).
    $pickup_locations = pg_stock_pickup_method_locations(array($shipping_method_id));
    list($zone_base_rate, $zone_primary_weight_rate, $zone_secondary_weight_rate, $zone_item_rate) = pg_stock_pickup_charged_rates(
        array($zone_base_rate, $zone_primary_weight_rate, $zone_secondary_weight_rate, $zone_item_rate),
        $pickup_locations[(int) $shipping_method_id] ?? 0);

    // get the active products in cart for this ship to (a line saved for later is not shipped)
    $order_items = db_items(
        "SELECT
            order_items.id,
            order_items.quantity,
            products.name,
            products.weight,
            products.primary_weight_points,
            products.secondary_weight_points,
            products.length,
            products.width,
            products.height,
            products.container_required,
            products.free_shipping,
            products.extra_shipping_cost
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . ($_SESSION['ecommerce']['order_id'] ?? '') . "' AND order_items.ship_to_id = '" . escape($_POST['ship_to_id'] ?? '') . "'" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    $shipping_cost = 0;

    $realtime_rate = get_shipping_realtime_rate(array(
        'ship_to_id' => $_POST['ship_to_id'],
        'service' => $shipping_method_service,
        'realtime_rate' => $shipping_method_realtime_rate,
        'label_driver' => $shipping_method_label_driver,
        'label_service' => $shipping_method_label_service,
        'country' => $country_code,
        'items' => $order_items));

    // If there was an error getting the realtime rate, then output error.
    if ($realtime_rate === false) {
        output_error(lang('Sorry, that shipping method is not currently available, because we could not find a real-time rate.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $shipping_cost += $realtime_rate;

    $shipping_cost += get_shipping_method_base_rate(array(
        'base_rate' => $shipping_method_base_rate,
        'variable_base_rate' => $shipping_method_variable_base_rate,
        'base_rate_2' => $shipping_method_base_rate_2,
        'base_rate_2_subtotal' => $shipping_method_base_rate_2_subtotal,
        'base_rate_3' => $shipping_method_base_rate_3,
        'base_rate_3_subtotal' => $shipping_method_base_rate_3_subtotal,
        'base_rate_4' => $shipping_method_base_rate_4,
        'base_rate_4_subtotal' => $shipping_method_base_rate_4_subtotal,
        'ship_to_id' => $_POST['ship_to_id']));

    $shipping_cost += $zone_base_rate;

    // Create a counter so that later we can determine if the first item
    // should be excluded from shipping charges based on shipping method settings.
    $count = 0;

    // loop through all items in cart for this recipient in order to calculate shipping cost
    foreach ($order_items as $key => $value) {
        $quantity = $order_items[$key]['quantity'];
        $primary_weight_points = $order_items[$key]['primary_weight_points'];
        $secondary_weight_points = $order_items[$key]['secondary_weight_points'];
        $free_shipping = $order_items[$key]['free_shipping'];
        $extra_shipping_cost = $order_items[$key]['extra_shipping_cost'];
        list($extra_shipping_cost) = pg_stock_pickup_charged_rates(array($extra_shipping_cost), $pickup_locations[(int) $shipping_method_id] ?? 0);

        // if this is not a free shipping product, calculate shipping cost for product
        if (($free_shipping == 0)) {
            $count++;

            $shipping_method_primary_weight_rate_quantity = $quantity;
            $shipping_method_secondary_weight_rate_quantity = $quantity;
            $shipping_method_item_rate_quantity = $quantity;

            // If this is the first order item that has a shipping charge,
            // then check if we need to reduce the quantity in order to exclude the first item
            // from shipping charges.
            if ($count == 1) {
                // If the first item should be excluded for the primary weight calculation
                // for the shipping method, then reduce the quantity by one.
                if ($shipping_method_primary_weight_rate_first_item_excluded == 1) {
                    $shipping_method_primary_weight_rate_quantity--;
                }

                // If the first item should be excluded for the secondary weight calculation
                // for the shipping method, then reduce the quantity by one.
                if ($shipping_method_secondary_weight_rate_first_item_excluded == 1) {
                    $shipping_method_secondary_weight_rate_quantity--;
                }

                // If the first item should be excluded for the item calculation
                // for the shipping method, then reduce the quantity by one.
                if ($shipping_method_item_rate_first_item_excluded == 1) {
                    $shipping_method_item_rate_quantity--;
                }
            }

            $shipping_method_cost = ($primary_weight_points * $shipping_method_primary_weight_rate * $shipping_method_primary_weight_rate_quantity) + ($secondary_weight_points * $shipping_method_secondary_weight_rate * $shipping_method_secondary_weight_rate_quantity) + ($shipping_method_item_rate * $shipping_method_item_rate_quantity);
            $zone_cost = ($primary_weight_points * $zone_primary_weight_rate * $quantity) + ($secondary_weight_points * $zone_secondary_weight_rate * $quantity) + ($zone_item_rate * $quantity);
            $extra_shipping_cost = $extra_shipping_cost * $quantity;
            $shipping_cost_for_item = $shipping_method_cost + $zone_cost + $extra_shipping_cost;
            $shipping_cost = $shipping_cost + $shipping_cost_for_item;
            
            // update shipping cost column for order item record
            $shipping_cost_for_item_per_unit = round(pg_market_cart_amount($shipping_cost_for_item) / $quantity);
            $query = "UPDATE order_items SET shipping = ? WHERE id = ?";
            $result = db_q($query, array((string) $shipping_cost_for_item_per_unit, (string) $order_items[$key]['id'])) or output_error('Query failed.');
        }
    }
    
    // prepare for checking for shipping discounts
    // we must do this here, because the order preview screen does not apply offers to cart
    // we don't use the apply_offers_to_cart function here for performance reasons
    // The rates are in base; the cart's shipping is in its currency.
    $shipping_cost = pg_market_cart_amount($shipping_cost);
    $original_shipping_cost = 0;
    $offer = array();
    
    // if there is at least one active shipping discount offer, then continue with check
    if (check_if_active_shipping_discount_offer_exists() == TRUE) {
        $offer = get_best_shipping_discount_offer($_POST['ship_to_id'], $shipping_method_id);
        
        // if a shipping discount offer was found, then discount shipping
        if ($offer != FALSE) {
            // remember the original shipping cost, before it is updated
            $original_shipping_cost = $shipping_cost;
            
            // update shipping cost to contain discount
            $shipping_cost = pg_market_cart_round(pg_percent_off($shipping_cost, $offer['discount_shipping_percentage']));
        }
    }
    
    /* end: calculate shipping cost for selected shipping method */

    if ($shipping_method_code) {
        $shipping_method = $shipping_method_code;
    } else {
        $shipping_method = $shipping_method_name;
    }
    
    // update ship to
    $query =
        "UPDATE ship_tos
        SET
            shipping_method_id = ?,
            shipping_method_code = ?,
            zone_id = ?,
            shipping_cost = ?,
            original_shipping_cost = ?,
            offer_id = ?,
            complete = '1'
        WHERE id = ?";
    $result = db_q($query, array((string) $shipping_method_id, (string) $shipping_method, (string) $zone_id, (string) $shipping_cost, (string) $original_shipping_cost, (string) (int) ($offer['id'] ?? 0), (string) ($_POST['ship_to_id'] ?? ''))) or output_error('Query failed.');

    // remove liveform because software does not need it anymore
    $liveform->remove_form('shipping_method');

    // check to see if there is another recipient that is not complete in this order that the user needs to fill out information for
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_recipient.php');
    $next_ship_to_id = pg_checkout_next_recipient($_SESSION['ecommerce']['order_id'] ?? 0, $_POST['ship_to_id'] ?? 0);

    // if there is another recipient, send user to shipping address & arrival screen for that recipient
    if ($next_ship_to_id > 0) {
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . get_page_name($_SESSION['ecommerce']['shipping_address_and_arrival_page_id']) . '?ship_to_id=' . $next_ship_to_id);
        
    // else there is not another recipient, so find out where we should send the user
    } else {
        // if user came from an express order page, then forward user to express order page
        if (!empty($_SESSION['ecommerce']['express_order_page_id'])) {
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . get_page_name($_SESSION['ecommerce']['express_order_page_id']));
            exit();
            
        // else user did not come from an express order page, so figure out where user should be forwarded
        } else {
            // find out if billing information is complete
            $query = "SELECT billing_complete FROM orders WHERE id = ?";
            $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            $billing_complete = $row['billing_complete'];
            
            // if billing information is not complete, send user to billing information screen
            if ($billing_complete == 0) {
                // The next page this page has set. One that is not set,
                // deleted or in the Recycle Bin: the billing information page
                // is found instead. None: the method stays saved and the
                // visitor comes back here.
                $pg_next_page_id = pg_checkout_posted_next_page_id('shipping_method', (int) $_POST['page_id'], $_POST['next_page_id'] ?? '');
                $pg_next_page_name = ($pg_next_page_id > 0) ? (string) get_page_name($pg_next_page_id) : '';
                if ($pg_next_page_name === '') {
                    $liveform->mark_error('', pg_checkout_next_page_missing_message());
                    $pg_back_page_name = (string) get_page_name($_POST['page_id'] ?? 0);
                    if ($pg_back_page_name === '') output_error(pg_checkout_next_page_missing_message());
                    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . $pg_back_page_name . '?ship_to_id=' . $_POST['ship_to_id']);
                    exit();
                }
                header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . $pg_next_page_name);
                exit();
                
            // else billing information is complete, so send user to order preview screen
            } else {
                header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . get_page_name($_SESSION['ecommerce']['order_preview_page_id']));
                exit();
            }
        }
    }

// else an error does exist
} else {
    // send user back to previous form
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . get_page_name($_POST['page_id']) . '?ship_to_id=' . $_POST['ship_to_id']);
}