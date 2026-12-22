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

// Used by shopping cart and express order pages to retrieve order for customer if there is a
// reference code in the URL.

// The reference code in the URL: ?r= or the older ?reference_code=, r first. Each is one value,
// so an empty one or a list (?r[]=x) counts as not given and the other one is used. Returns ''
// when neither is there; the cart and express order pages only call retrieve_order() otherwise.
function retrieve_order_reference_code() {

    foreach (array('r', 'reference_code') as $name) {
        if (!empty($_GET[$name]) && is_string($_GET[$name])) {
            return $_GET[$name];
        }
    }

    return '';
}

function retrieve_order($request) {

    $order_label = $request['order_label'];

    if (!$order_label) {
        $order_label = 'cart';
    }

    $reference_code = retrieve_order_reference_code();

    if ($reference_code == '') {
        $message = array('string' => 'The {var:1} could not be retrieved, because there is no reference code in the URL.', 'vars' => array($order_label));
        log_activity(pg_log_lang($message));
        return error_response(lang($message));
    }

    $order = db_item("
        SELECT id, status FROM orders WHERE reference_code = '" . e($reference_code) . "'");

    if (!$order) {
        $message = array('string' => 'The {var:1} could not be retrieved, because it could not be found ({var:2}).', 'vars' => array($order_label, $reference_code));
        log_activity(pg_log_lang($message));
        return error_response(lang($message));
    }

    if ($order['status'] != 'incomplete') {
        $message = array('string' => 'The {var:1} could not be retrieved, because it has already been completed ({var:2}).', 'vars' => array($order_label, $reference_code));
        log_activity(pg_log_lang($message));
        return error_response(lang($message));
    }

    // If the order is already active for the customer, then return success.  It is important that
    // we not continue below and clear billing info if the customer is already using this order.
    if (($_SESSION['ecommerce']['order_id'] ?? '') == $order['id']) {
        return success_response();
    }

    $_SESSION['ecommerce']['order_id'] = $order['id'];

    // The order belongs to whoever completes it: the signed-in opener, or no account for a guest.
    $own_cart = pg_cart_link_take_over($order['id']);

    // Clear billing information for order, in case the billing information contains information
    // for a different person (e.g. the person that setup the order), and take off the gift cards
    // that person applied.
    pg_cart_link_reset_billing($order['id'], $own_cart);

    // A link of a message sent to the left cart was followed.
    pg_cart_recovery_restored($order['id']);

    // The visit that opened the link: the order's address, campaign code and
    // UTM, and the visit's "order retrieved" (pg_cart_link_record_visit()).
    pg_cart_link_record_visit($order['id']);

    log_activity(pg_log_lang(array('string' => 'The {var:1} was retrieved ({var:2}).', 'vars' => array($order_label, $reference_code))));
    return success_response(lang(array('string' => 'The {var:1} was retrieved.', 'vars' => array($order_label))));
} 
