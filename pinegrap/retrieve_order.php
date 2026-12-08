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
    pg_cart_link_take_over($order['id']);

    // If this visitor has a tracking code, then update tracking code in order.  If this visitor
    // does not have a tracking code, then we don't update the tracking code for the order, because
    // we don't want to lose a previous tracking code.

    $tracking_code = get_tracking_code();

    $sql_tracking_code = "";

    if ($tracking_code != '') {
        $sql_tracking_code = "tracking_code = '" . e($tracking_code) . "',";
    }

    $sql_utm = "";

    if (!empty($_SESSION['software']['utm_source'])) {
        $sql_utm =
            "utm_source = '" . e($_SESSION['software']['utm_source']) . "',
            utm_medium = '" . e($_SESSION['software']['utm_medium']) . "',
            utm_campaign = '" . e($_SESSION['software']['utm_campaign']) . "',
            utm_term = '" . e($_SESSION['software']['utm_term']) . "',
            utm_content = '" . e($_SESSION['software']['utm_content']) . "',";
    }

    // Clear billing information for order, in case the billing information contains information
    // for a different person (e.g. the person that setup the order). Update the IP address for the
    // order because the visitor might have a different IP address now.

    db("
        UPDATE orders SET
            billing_salutation = '',
            billing_first_name = '',
            billing_last_name = '',
            billing_company = '',
            billing_address_1 = '',
            billing_address_2 = '',
            billing_city = '',
            billing_state = '',
            billing_zip_code = '',
            billing_country = '',
            billing_address_verified = '0',
            billing_phone_number = '',
            billing_fax_number = '',
            billing_email_address = '',
            billing_complete = '0',
            opt_in = '1',
            referral_source_code = '',
            $sql_tracking_code
            $sql_utm
            ip_address = IFNULL(INET_ATON('" . e(pg_auth_request_address()) . "'), 0)
        WHERE id = '" . e(($_SESSION['ecommerce']['order_id'] ?? '')) . "'");

    // If visitor tracking is on, update visitor record with order information, if visitor has not
    // already created order or retrieved an order. A bot, or a request without a page view
    // first, has no visitor record.

    if (VISITOR_TRACKING && !empty($_SESSION['software']['visitor_id'])) {

        db("
            UPDATE visitors SET
                order_id = '" . e(($_SESSION['ecommerce']['order_id'] ?? '')) . "',
                order_retrieved = '1',
                stop_timestamp = UNIX_TIMESTAMP()
            WHERE
                (id = '" . e($_SESSION['software']['visitor_id']) . "')
                AND (order_created = '0')
                AND (order_retrieved = '0')");
    }

    log_activity(pg_log_lang(array('string' => 'The {var:1} was retrieved ({var:2}).', 'vars' => array($order_label, $reference_code))));
    return success_response(lang(array('string' => 'The {var:1} was retrieved.', 'vars' => array($order_label))));
} 
