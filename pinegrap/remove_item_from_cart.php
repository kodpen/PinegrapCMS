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

pg_shop_off_refuse();

// Each of these is one value: one sent as an array counts as not given.
pg_request_single_values(array('order_item_id', 'screen', 'send_to'));

validate_token_field();
initialize_order();

if (!($_SESSION['ecommerce']['order_id'] ?? '')) {
    output_error(lang('Sorry, we can\'t remove an item from your cart, because you do not have an active cart.'));
}

$order_item_id = $_GET['order_item_id'] ?? '';

if (!$order_item_id) {
    output_error(lang('Sorry, we don\'t know what item you want to remove from the cart, because "order_item_id" in the request is empty.'));
}

$order_item = db_item(
    "SELECT id, order_id, ship_to_id, offer_id, offer_action_id, added_by_offer
    FROM order_items WHERE id = '" . e($order_item_id) . "'");

if (!$order_item) {
    output_error(lang('Sorry, we can\'t remove the item from your cart, because it does not exist. It might have already been removed.'));
}

// If the order item is for a different order, then log and output error.
if ($order_item['order_id'] != ($_SESSION['ecommerce']['order_id'] ?? '')) {
    log_activity(pg_log_lang(array('string' => 'Access denied to remove item from different cart.')));
    output_error(lang('Sorry, we can\'t allow you to remove that item, because it is not in your cart.'));
}

$ship_to_id = $order_item['ship_to_id'];

// A gift the offer placed by itself would come straight back on the next cart
// refresh, so a removal is remembered: this offer does not offer that product
// again for the rest of the order.
if ($order_item['added_by_offer'] && $order_item['offer_id']) {
    pg_offer_gift_refuse($order_item['order_id'], $order_item['offer_id'], $order_item['offer_action_id']);
}

// delete order item
$query = "DELETE FROM order_items WHERE (id = ?) AND (order_id = ?)";
$result = db_q($query, array((string) $order_item_id, (string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));

db("DELETE FROM order_item_gift_cards WHERE order_item_id = '" . escape($order_item_id) . "'");

// A file the shopper uploaded with the line's product form goes with its answer.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
pg_pfu_remove_line_files($order_item_id);

// delete product form data for this order item
$query = "DELETE FROM form_data WHERE (order_item_id = ?) AND (order_item_id != '0') AND (order_id = ?) AND (order_id != '0')";
$result = db_q($query, array((string) $order_item_id, (string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));

// the cart has changed, so offers might have changed, so we need to refresh prices
update_order_item_prices();

// the cart has changed, so we need to refresh the cart with offers
apply_offers_to_cart();

// get all order items for ship to id, so we can figure out if we may delete ship to record
$query = "SELECT id FROM order_items WHERE ship_to_id = ?";
$result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));

// if there are no order items left for ship to, then delete ship to and determine where user should be sent
if (mysqli_num_rows($result) == 0) {
    $query = "DELETE FROM ship_tos WHERE id = ?";
    $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
    
    // delete custom shipping form data for ship to
    $query = "DELETE FROM form_data WHERE (ship_to_id = ?) AND (ship_to_id != '0') AND (order_id = ?) AND (order_id != '0')";
    $result = db_q($query, array((string) $ship_to_id, (string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));

    // if user removed item from a shipping method screen, check to see if there is another recipient to send user to
    if (($_GET['screen'] ?? '') == 'shipping_method') {
        // check to see if there is another recipient in this order that the user needs to fill out information for
        $query = "SELECT id FROM ship_tos WHERE (order_id = ?) AND (complete = 0) AND (id > ?)";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $ship_to_id)) or output_error(lang('Query failed.'));

        // if there is another recipient, send user to shipping address & arrival screen for that recipient
        if (mysqli_num_rows($result) > 0) {
            // get next recipient ship to id
            $row = mysqli_fetch_assoc($result);
            $next_ship_to_id = $row['id'];

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($_SESSION['ecommerce']['shipping_address_and_arrival_page_id']) . '?ship_to_id=' . $next_ship_to_id);
            exit();
        // else there is not another recipient, so find out where we should send the user
        } else {
            // if user came from an express order page, then forward user to express order page
            if ($_SESSION['ecommerce']['express_order_page_id']) {
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($_SESSION['ecommerce']['express_order_page_id']));
                exit();
                
            // else user did not come from an express order page, so figure out where user should be forwarded
            } else {
                // check to see if there is at least one item in cart
                $query = "SELECT id FROM order_items WHERE order_id = ?";
                $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
                
                // if there is at least one item in the cart
                if (mysqli_num_rows($result) > 0) {
                    // find out if billing information is complete
                    $query = "SELECT billing_complete FROM orders WHERE id = ?";
                    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
                    $row = mysqli_fetch_assoc($result);
                    $billing_complete = $row['billing_complete'];
                    
                    // if billing information is not complete, send user to billing information screen
                    if ($billing_complete == 0) {
                        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($_SESSION['ecommerce']['billing_information_page_id']));
                        exit();
                        
                    // else billing information is complete, so send user to order preview screen
                    } else {
                        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($_SESSION['ecommerce']['order_preview_page_id']));
                        exit();
                    }
                
                // else there is not at least one item in the cart, so send user to shopping cart
                } else {
                    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($_SESSION['ecommerce']['shopping_cart_page_id']));
                    exit();
                }
            }
        }
    }
// else there are order items left for ship to
} else {
    // if there is a ship to for this order item
    if ($ship_to_id) {
        // check if ship to's shipping is complete
        $query = "SELECT complete FROM ship_tos WHERE id = ?";
        $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
        $row = mysqli_fetch_assoc($result);
        $complete = $row['complete'];
        
        // if ship to is complete, then update shipping cost for ship to
        if ($complete == 1) {
            require_once(dirname(__FILE__) . '/shipping.php');
            update_shipping_cost_for_ship_to($ship_to_id);
        }
    }
}

// Send the visitor back to the screen the remove link was on. The value
// arrives in the query string, so only a same-site path is accepted; anything
// else falls back to the site root.
header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($_GET['send_to'] ?? ''));