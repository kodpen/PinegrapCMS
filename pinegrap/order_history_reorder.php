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

// An id sent as an array counts as not given (it would read as order 1).
$old_order_id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;

$my_account_url = pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY);

// get order information, with the currency its amounts were charged in
$query =
    "SELECT
        user_id,
        order_number,
        reference_code,
        status" . (pg_order_charged_ready() ? ",
        charged_currency,
        charged_rate" : "") . (pg_schema_has('orders', 'prices_include_tax') ? ",
        prices_include_tax" : "") . "
    FROM orders
    WHERE id = ?";
$result = db_q($query, array((string) $old_order_id)) or output_error(lang('Query failed.'));

// if the order was not found, output error
if (mysqli_num_rows($result) == 0) {
    output_error(lang('The order could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

$row = mysqli_fetch_assoc($result);
// the account the order's rights belong to
$order_user_id = pg_order_rights_user_id(array('id' => $old_order_id, 'user_id' => $row['user_id']));
$status = $row['status'];
$old_order = $row;

// get user information
$query =
    "SELECT
        user_id,
        user_contact
    FROM user
    WHERE " . pg_email_address_sql('user_username', $_SESSION['sessionusername'] ?? '');
$result = db_q($query, array()) or output_error(lang('Query failed.'));
$row = mysqli_fetch_assoc($result);
$user_id = $row['user_id'] ?? null;
$contact_id = $row['user_contact'] ?? 0;

// if order user id is different than user id, output error
if (!pg_order_view_owner_matches($order_user_id, $user_id)) {
    output_error(lang('You do not have access to this order.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// if the order is incomplete, output error
if ($status == 'incomplete') {
    output_error(lang('The order is incomplete. You may only reorder complete orders.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// The button pressed twice: the second request finds the cart the first one
// just made, and goes to it. It made a second order, and the first stayed in
// the order history as a left cart, mailed a reminder.
if (pg_order_reorder_repeated($_SESSION['ecommerce']['last_reorder'] ?? null, $old_order_id, $_SESSION['ecommerce']['order_id'] ?? 0, time())
    && ((int) db_value("SELECT COUNT(*) FROM order_items WHERE order_id = '" . (int) $_SESSION['ecommerce']['order_id'] . "'") > 0)) {
    $reorder_page_name = pg_live_page_name(ECOMMERCE_RETRIEVE_ORDER_NEXT_PAGE_ID);
    go(($reorder_page_name != '') ? PATH . encode_url_path($reorder_page_name) : $my_account_url);
}

include_once('liveform.class.php');

// Nothing is sold while the shop's prices are carried over to another base
// currency; the cart the shopper has stays as it is.
$held = new liveform('my_account');

if (pg_base_move_sale_refuse($held, 'reorder')) {
    go($my_account_url);
}

// A booking's deposit or a form's fee is no product to buy again: the cart
// would hold the money alone, with no time kept and no form sent.
$paid_record = pg_order_reorder_paid_record_message(pg_order_reorder_paid_record($old_order_id));

if ($paid_record !== '') {
    $refused = new liveform('my_account');
    $refused->mark_error('reorder', $paid_record);
    go($my_account_url);
}

// The lines whose product can be ordered now, and the ones left out. When
// nothing can be, the cart the shopper has stays as it is.
$lines = array();
$left_lines = array();

foreach (pg_order_reorder_lines($old_order_id) as $line) {
    if (pg_order_reorder_line_sold($line)) {
        $lines[] = $line;
    } else {
        $left_lines[] = $line;
    }
}

if (!$lines) {
    $refused = new liveform('my_account');
    $refused->mark_error('reorder', lang('None of these products can be ordered now.'));
    go($my_account_url);
}

$reference_code = generate_order_reference_code();

$offline_payment_allowed = '0';

// if offline payment is on, and if only on specific orders is off, then set the allow offline payment to 1
if ((ECOMMERCE_OFFLINE_PAYMENT == TRUE) && (ECOMMERCE_OFFLINE_PAYMENT_ONLY_SPECIFIC_ORDERS == FALSE)) {
    $offline_payment_allowed = '1';
}

$query =
    "INSERT INTO orders (
        order_date,
        last_modified_timestamp,
        user_id,
        contact_id,
        reference_code,
        tracking_code,
        utm_source,
        utm_medium,
        utm_campaign,
        utm_term,
        utm_content,
        affiliate_code,
        http_referer,
        ip_address,
        currency_code,
        offline_payment_allowed,
        opt_in)
    VALUES (
        UNIX_TIMESTAMP(),
        UNIX_TIMESTAMP(),
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        IFNULL(INET_ATON(?), 0),
        ?,
        ?,
        1)";
// opt_in is what the checkout's box starts with until it is answered.
$result = db_q($query, array(
    (string) $user_id,
    (string) $contact_id,
    (string) $reference_code,
    (string) get_tracking_code(),
    (string) ($_SESSION['software']['utm_source'] ?? ''),
    (string) ($_SESSION['software']['utm_medium'] ?? ''),
    (string) ($_SESSION['software']['utm_campaign'] ?? ''),
    (string) ($_SESSION['software']['utm_term'] ?? ''),
    (string) ($_SESSION['software']['utm_content'] ?? ''),
    (string) get_affiliate_code(),
    (string) ($_SESSION['software']['http_referer'] ?? ''),
    (string) pg_auth_request_address(),
    (string) VISITOR_CURRENCY_CODE,
    (string) $offline_payment_allowed)) or output_error(lang('Query failed.'));
$new_order_id = mysqli_insert_id(db::$con);

$order_switched = false;
$previous_order_id = ($_SESSION['ecommerce']['order_id'] ?? '');

// if there is already an active order in this user's session, then take note of that
if (($_SESSION['ecommerce']['order_id'] ?? '')) {
    $order_switched = true;
}

// store order id in session
$_SESSION['ecommerce']['order_id'] = $new_order_id;
pg_cart_staff_unreminded($new_order_id);

// The new cart follows the visitor's market before its lines are written:
// a donation line keeps the amount written here, as no later repricing
// touches it.
pg_market_cart_sync();

// The old order's lines go in the way any product is added to a cart, at
// today's price and shipping, on the event date they were reserved for.
$quantity_refusals = array();
$added_lines = array();
$added_units = array();

foreach ($lines as $line) {
    $donation_amount = 0;

    // A donation keeps the amount given on the old order, carried from the
    // currency that order was charged in into the new cart's; one whose old
    // rate is not known is left out.
    if ($line['selection_type'] == 'donation') {
        $donation_amount = pg_market_cart_carried_amount_for(pg_market_cart($new_order_id), $line['old_price'], $old_order, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');

        if ($donation_amount === null) {
            $left_lines[] = $line;
            continue;
        }
    }

    // A refused line is left out as well; one over the cards or the product
    // forms a line holds says so.
    $added_line = add_order_item($line['product_id'], $line['quantity'], $donation_amount, $line['ship_to_name'], '', $line['calendar_event_id'], $line['recurrence_number']);

    if ($added_line) {
        $added_lines[] = array(
            'from' => $line['order_item_id'],
            'line' => (int) $added_line,
            'product_id' => $line['product_id'],
            'quantity' => $line['quantity'],
            'name' => (trim((string) $line['short_description']) !== '') ? trim((string) $line['short_description']) : (string) $line['product_name'],
            // The giver sets a donation's amount, not the shop.
            'old_price' => ($line['selection_type'] === 'donation') ? null : $line['old_price'],
            'before' => $added_units[(int) $added_line] ?? 0,
        );
        $added_units[(int) $added_line] = ($added_units[(int) $added_line] ?? 0) + (int) $line['quantity'];
    } else {
        $line_refusal = pg_line_quantity_refusal_take();

        if ($line_refusal !== '') {
            $quantity_refusals[$line_refusal] = pg_line_quantity_refusal_html($line_refusal);
        } else {
            $left_lines[] = $line;
        }
    }
}

// The answers and files of the lines' product forms follow once every line is
// in, so a copy that fails costs no line.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_reorder_forms.php');
$reorder_forms = pg_order_reorder_forms_copy($old_order_id, $new_order_id, $added_lines, (int) $user_id);

$reorder_notices = array_merge(array_values($quantity_refusals), pg_order_reorder_check());

// Not one line passed the cart's rules (an event that is over or full): the
// new cart goes and the shopper has the one they had.
if ((int) db_value("SELECT COUNT(*) FROM order_items WHERE order_id = '" . (int) $new_order_id . "'") === 0) {
    db_q("DELETE FROM orders WHERE id = ? AND status = 'incomplete'", array((string) $new_order_id)) or output_error(lang('Query failed.'));
    $_SESSION['ecommerce']['order_id'] = $previous_order_id;

    $refused = new liveform('my_account');
    $refused->mark_error('reorder', $quantity_refusals ? implode(' ', $quantity_refusals) : lang('None of these products can be ordered now.'));
    go($my_account_url);
}

$reorder_notices = array_merge($reorder_notices, pg_order_reorder_price_notices($new_order_id, $old_order, array_filter($added_lines, function ($line) {
    return $line['old_price'] !== null;
})));

foreach (pg_subscription_second_notices(pg_subscription_running_names((int) $user_id, array_column($added_lines, 'product_id'))) as $subscription_notice) {
    $reorder_notices[] = h($subscription_notice);
}

$_SESSION['ecommerce']['last_reorder'] = array('from' => $old_order_id, 'cart' => (int) $new_order_id, 'at' => time());

foreach (pg_order_reorder_forms_notices(
    pg_order_reorder_forms_standing($new_order_id, $reorder_forms),
    ((int) $old_order['order_number'] > 0) ? (string) $old_order['order_number'] : (string) $old_order['reference_code']) as $forms_notice) {
    $reorder_notices[] = h($forms_notice);
}

if ($left_lines) {
    $reorder_notices[] = h(pg_order_reorder_left_message($left_lines));
}

// if visitor tracking is on, update visitor record with order information, if visitor has not already created a previous order
// (a visitor who signed in without a page view first has no visitor record)
if ((VISITOR_TRACKING == true) && !empty($_SESSION['software']['visitor_id'])) {
    $query =
        "UPDATE visitors
        SET
            order_id = ?,
            order_created = '1',
            stop_timestamp = UNIX_TIMESTAMP()
        WHERE
            (id = ?)
            AND (order_created = '0')";
    $result = db_q($query, array((string) $new_order_id, (string) $_SESSION['software']['visitor_id'])) or output_error(lang('Query failed.'));
}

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
        $liveform->add_notice(lang('A new order has been created, and it appears below.') . $order_switched_notice);

        foreach ($reorder_notices as $reorder_notice) {
            $liveform->add_notice($reorder_notice);
        }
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
    $liveform->add_notice(lang('A new order has been created.') . $order_switched_notice);

    foreach ($reorder_notices as $reorder_notice) {
        $liveform->add_notice($reorder_notice);
    }

    go($my_account_url);
}