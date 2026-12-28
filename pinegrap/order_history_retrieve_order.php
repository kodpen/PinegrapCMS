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

validate_token_field();

// The id is stored in the session and reused in later SQL, so keep it an
// integer. An id sent as an array counts as not given (it would read as order 1).
$order_id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;

// get order information
$query =
    "SELECT
        user_id,
        status
    FROM orders
    WHERE id = ?";
$result = db_q($query, array((string) $order_id)) or output_error(lang('Query failed.'));

// if the order was not found, output error
if (mysqli_num_rows($result) == 0) {
    output_error(lang('The order could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

$row = mysqli_fetch_assoc($result);
$order_user_id = $row['user_id'];
$status = $row['status'];

// get user id for user
$query = "SELECT user_id FROM user WHERE " . pg_email_address_sql('user_username', $_SESSION['sessionusername'] ?? '');
$result = db_q($query, array()) or output_error(lang('Query failed.'));
$row = mysqli_fetch_assoc($result);
$user_id = $row['user_id'] ?? null;

// if order user id is different than user id, output error
if (!pg_order_view_owner_matches($order_user_id, $user_id)) {
    output_error(lang('You do not have access to this order.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// if the order is complete, output error
if ($status != 'incomplete') {
    output_error(lang('The order is complete. You may only retrieve incomplete orders.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// An order under a payment stays as it is, and only the visit that started the payment gets it.
$door = pg_order_under_payment_door($order_id);

if (($door === 'open') || ($door === 'taken')) {
    output_error(h(pg_order_under_payment_note()) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

if ($door === 'own') {
    $_SESSION['ecommerce']['order_id'] = $order_id;
    $own_page = pg_live_page_name(ECOMMERCE_RETRIEVE_ORDER_NEXT_PAGE_ID);
    go(($own_page != '') ? PATH . encode_url_path($own_page) : pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY));
}

$order_switched = false;

// if there is already an active order in this user's session, then take note of that
if (($_SESSION['ecommerce']['order_id'] ?? '')) {
    $order_switched = true;
}

// set order in user's session
$_SESSION['ecommerce']['order_id'] = $order_id;

// set the ship tos so that they are incomplete, so that the customer will be required to complete the shipping screens again
// this is the only retrieve order area where we do this.  we do not do this for the retrieve order feature for shopping cart and express order pages.
// this is so someone can complete the ship tos for an order and then send the retrieve order link to someone else and the recipient won't have to complete the shipping
$query = "UPDATE ship_tos SET complete = 0 WHERE order_id = ?";
$result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));

// remove applied gift cards, because they might not be valid anymore
$query = "DELETE FROM applied_gift_cards WHERE order_id = ?";
$result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));

// If this visitor has a tracking code, then update tracking
// code in order.  If this visitor does not have a tracking code,
// then we don't update the tracking code for the order,
// because we don't want to lose a previous tracking code.

$tracking_code = get_tracking_code();

$sql_tracking_code = "";
$sql_tracking_code_values = array();

if ($tracking_code != '') {
    $sql_tracking_code = "tracking_code = ?,";
    $sql_tracking_code_values = array((string) $tracking_code);
}

$sql_utm = "";
$sql_utm_values = array();

if (!empty($_SESSION['software']['utm_source'])) {
    $sql_utm =
        "utm_source = ?,
        utm_medium = ?,
        utm_campaign = ?,
        utm_term = ?,
        utm_content = ?,";
    $sql_utm_values = array(
        (string) $_SESSION['software']['utm_source'],
        (string) $_SESSION['software']['utm_medium'],
        (string) $_SESSION['software']['utm_campaign'],
        (string) $_SESSION['software']['utm_term'],
        (string) $_SESSION['software']['utm_content']);
}

// clear billing information for order, in case the billing information contains information for a different person
// (e.g. the person that setup the order)
// update the IP address for the order because the visitor might have a different IP address now

$query =
    "UPDATE orders
    SET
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
        ip_address = IFNULL(INET_ATON(?), 0)
    WHERE id = ?";
$result = db_q($query, array_merge(
    $sql_tracking_code_values,
    $sql_utm_values,
    array((string) pg_auth_request_address(), (string) ($_SESSION['ecommerce']['order_id'] ?? '')))) or output_error(lang('Query failed.'));
pg_payment_order_unlock($order_id);

// So does the tax number, which goes with the billing information.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
pg_order_tax_write((int) ($_SESSION['ecommerce']['order_id'] ?? 0), array('tax_number' => '', 'tax_office' => ''));

// if visitor tracking is on, update visitor record with order information, if visitor has not already created order or retrieved an order
// (a visitor who signed in without a page view first has no visitor record)
if ((VISITOR_TRACKING == true) && !empty($_SESSION['software']['visitor_id'])) {
    $query =
        "UPDATE visitors
        SET
            order_id = ?,
            order_retrieved = '1',
            stop_timestamp = UNIX_TIMESTAMP()
        WHERE
            (id = ?)
            AND (order_created = '0')
            AND (order_retrieved = '0')";
    $result = db_q($query, array(
        (string) ($_SESSION['ecommerce']['order_id'] ?? ''),
        (string) $_SESSION['software']['visitor_id'])) or output_error(lang('Query failed.'));
}

include_once('liveform.class.php');

// The page set to go on to; one that was deleted or lies in the Recycle Bin
// counts as not set.
$retrieve_order_next_page_name = pg_live_page_name(ECOMMERCE_RETRIEVE_ORDER_NEXT_PAGE_ID);

// if there is a retrieve order next page set, then prepare notice for page
if ($retrieve_order_next_page_name != '') {
    // The form the next page prints its notices from: a classic cart or
    // express order page by its type, a designer page by the cart or express
    // order widget it places; none when the page prints neither.
    $notice_form = pg_order_history_next_page_form(ECOMMERCE_RETRIEVE_ORDER_NEXT_PAGE_ID);
    $liveform = ($notice_form !== '') ? new liveform($notice_form) : null;
    
    // if a liveform was set, then prepare notice
    if ($liveform) {
        $order_switched_notice = '';
        
        // if orders were switched then prepare to alert user to that fact
        if ($order_switched == true) {
            $order_switched_notice = ' ' . lang('Your previous order has been saved and may be retrieved when needed.');
        }
        
        // prepare confirmation notice for next screen
        $liveform->add_notice(lang('The order has been retrieved, and it appears below.') . $order_switched_notice);
    }
    
    // send user to next page
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . encode_url_path($retrieve_order_next_page_name));
    
// else there is not a retrieve order next page set, so prepare notice for my account screen
} else {
    $liveform = new liveform('my_account');
    
    $order_switched_notice = '';
    
    // if orders were switched then prepare to alert user to that fact
    if ($order_switched == true) {
        $order_switched_notice = ' ' . lang('Your previous order has been saved and may be retrieved when needed.');
    }
    
    // prepare confirmation notice for next screen
    $liveform->add_notice(lang('The order has been retrieved.') . $order_switched_notice);

    go(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY));
}