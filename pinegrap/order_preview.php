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

// The gateway callbacks (PayPal Express Checkout and the payment drivers'
// returns: iyzipay 3-D Secure, Pay With Iyzico, any driver's <key>_return)
// arrive from the payment service, cross-site, and carry no form token: the
// token check and the cookie re-stamp skip them all (pg_payment_is_return_mode()),
// as express_order.php does.
$is_gateway_return = pg_payment_is_return_mode($_GET['mode'] ?? '');

// Nothing is sold while the shop is switched off. A visitor coming back from
// a payment started before that still finishes the order.
if ($is_gateway_return) {
    pg_shop_off_refuse_return('order_preview', $_GET['mode'] ?? '');
} else {
    pg_shop_off_refuse();
}

if (!$is_gateway_return) {
    validate_token_field();
    // Before anything is written: what a member sends while an update's
    // database steps have not run is kept, not stored.
    pg_upgrade_member_post_gate('order_preview.php');

    // The 3-D Secure and PayPal returns are cross-site POSTs; re-issue the
    // session cookie with SameSite=None (HttpOnly, Secure on https) so they
    // still carry the session. See pg_session_cookie_allow_cross_site().
    // After the token check, so a request that fails it never loosens the
    // visitor's cookie.
    pg_session_cookie_allow_cross_site();
}

// The form names the order preview page it was posted from, and the order is
// placed with that page's settings (terms, payment options, receipt e-mail,
// next page). An id that names no such page the visitor may open (unknown,
// empty or posted as an array) stops here instead of placing the order without
// them. A gateway callback brings back the id its submit was checked with.
if (!pg_checkout_step_page_known('order preview', $is_gateway_return)) {
    pg_page_not_found();
}

// The payment service's own message may have completed the order before
// the visitor came back: init.php has let go of it, and the return leads
// to its receipt instead of checking out a new, empty order.
if ($is_gateway_return) {
    pg_payment_return_receipt('order_preview', $_GET['mode'] ?? '');
}

initialize_order();

// The buyer of a page that is no checkout any more is led back to one that
// shows the form. submit_order() reads the page the form named itself.
if (!$is_gateway_return) {
    $_POST['page_id'] = pg_checkout_back_page_id('order_preview', $_POST['page_id'] ?? '');
}

// Another button than the purchase one keeps the billing details typed so far.
$preview_only = !$is_gateway_return && (isset($_POST['submit_apply_gift_card']) || isset($_POST['submit_store_credit']));

if ($preview_only && isset($_POST['billing_asked'])) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
    pg_order_preview_billing_keep((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
}

// A changed "Use my store credit" choice (or its Update button) shows the
// page again with the new totals; a purchase is never charged for a total
// not seen.
if (
    !$is_gateway_return
    && (pg_credit_checkout_take_post((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $_POST) || isset($_POST['submit_store_credit']))
) {
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($_POST['page_id'])));
    exit();
}

// A gift card code typed and sent with the purchase button, "Apply" not
// clicked, is taken as "Apply" takes it and the page shown again: the order is
// never charged in full with the card left in its box.
pg_widget_load('express_order');
$gift_card_sent_with_purchase = !$is_gateway_return && !isset($_POST['submit_apply_gift_card'])
    && pg_checkout_gift_card_typed($_POST['gift_card_code'] ?? null, ECOMMERCE_GIFT_CARD == TRUE);

// if the apply gift card button was clicked and gift cards are enabled, then check to see if a gift card code was entered
if ($gift_card_sent_with_purchase || ((isset($_POST['submit_apply_gift_card']) == TRUE) && (ECOMMERCE_GIFT_CARD == TRUE))) {
    include_once('liveform.class.php');
    $liveform = new liveform('order_preview');

    // The purchase comes back with what was chosen and typed on the page, as
    // when submit_order() refuses it; the BLIK code is never kept.
    if ($gift_card_sent_with_purchase) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
        pg_order_preview_billing_keep((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
        pg_payment_posted_secret('payment_blik_code');
        $liveform->add_fields_to_session();
        pg_liveform_single_values($liveform, array_keys($_POST));
        $liveform->unmark_errors();
    }
    
    // The code is one string; one not posted, or posted as an array, counts as empty.
    pg_request_single_values(array('gift_card_code'));

    $liveform->assign_field_value('gift_card_code', $_POST['gift_card_code'] ?? '');
    
    // if the gift card code field was not blank, then continue to check if the code is valid
    if ($liveform->get_field_value('gift_card_code') != '') {
        // If there are only gift card products in the order,
        // then do not allow a gift card to be applied to order.
        if (
            db_value(
                "SELECT COUNT(*)
                FROM order_items
                LEFT JOIN products ON order_items.product_id = products.id
                WHERE
                    (order_items.order_id = '" . ($_SESSION['ecommerce']['order_id'] ?? '') . "')" . pg_order_item_active_sql() . "
                    AND products.gift_card = '0'") == 0
        ) {
            $liveform->assign_field_value('gift_card_code', '');
            $liveform->mark_error('gift_card_code', lang('Sorry, we do not allow a gift card to be applied to an order that only contains gift cards. Please add a different type of item to your order in order to apply the gift card.'));
            go(PATH . encode_url_path(get_page_name($_POST['page_id'])));
        }

        // Remove non-alphanumeric characters from gift card code,
        // in order to get rid of dashes, spaces, and etc.
        $gift_card_code = preg_replace('/[^A-Za-z0-9]/', '', $liveform->get_field_value('gift_card_code'));

        // check if the gift card has already been added to the order
        $query = "SELECT COUNT(*) FROM applied_gift_cards WHERE (order_id = ?) AND (code = ?)";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $gift_card_code)) or output_error('Query failed.');
        $row = mysqli_fetch_row($result);
        
        // if the gift card has already been added to the order, then add error
        if ($row[0] > 0) {
            $liveform->mark_error('gift_card_code', lang('Sorry, the gift card has already been applied. Please enter a different code.'));
            
        // else the gift card has not already been added to the order, so determine if the gift card code is valid
        } else {
            // Check for a gift card in this system.
            $gift_card = db_item(
                "SELECT
                    id,
                    balance,
                    expiration_date"
                    . pg_credit_owner_select_sql() . "
                FROM gift_cards
                WHERE code = '" . escape($gift_card_code)  . "'")
                ?: array('id' => ''); // no card with this code

            // A customer's store credit is applied only by that customer; to anyone
            // else its code is no card at all.
            if (($gift_card['id'] != '') && !pg_credit_card_usable_by($gift_card['user_id'], pg_credit_checkout_user())) {
                $gift_card = array('id' => '');
            }

            // If a gift card could not be found in this system,
            // and givex is disabled (or the code was only dashes and spaces), then output error.
            if (($gift_card['id'] == '') && ((ECOMMERCE_GIVEX == false) || ($gift_card_code === ''))) {
                $liveform->mark_error('gift_card_code', lang('Sorry, we could not find a gift card for that code. Please check that you entered the code correctly.'));
                go(PATH . encode_url_path(get_page_name($_POST['page_id'])));
            }

            // If a gift card was found in this system, but it has expired, then output error.
            if (
                ($gift_card['id'] != '')
                && ($gift_card['expiration_date'] != '0000-00-00')
                && ($gift_card['expiration_date'] < date('Y-m-d'))
            ) {
                $liveform->mark_error('gift_card_code', lang('Sorry, we cannot accept the gift card because it has expired. You may enter a different gift card code.'));
                $liveform->assign_field_value('gift_card_code', '');
                go(PATH . encode_url_path(get_page_name($_POST['page_id'])));
            }

            // If a gift card was found in this system, but the balance is 0, then output error.
            if (($gift_card['id'] != '') && ($gift_card['balance'] == 0)) {
                $liveform->mark_error('gift_card_code', lang('Sorry, we cannot accept the gift card because there is no remaining balance. You may enter a different gift card code.'));
                $liveform->assign_field_value('gift_card_code', '');
                go(PATH . encode_url_path(get_page_name($_POST['page_id'])));
            }

            // If a gift card was found in this system, then prepare values.
            if ($gift_card['id'] != '') {
                $gift_card_id = $gift_card['id'];
                $old_balance = $gift_card['balance'];
                $givex = 0;

            // Otherwise a gift card was not found in this system,
            // so if givex is enabled, then check if card exists at givex.
            } else if (ECOMMERCE_GIVEX == true) {
                // if cURL does not exist, then add error and send user back to previous screen
                if (function_exists('curl_init') == FALSE) {
                    $liveform->mark_error('gift_card_code', lang('Sorry, we cannot communicate with the gift card service, because cURL is not installed, so we cannot accept the gift card. The administrator of this website should install cURL. If you would like to proceed without using the gift card, then you may remove the code and continue.'));
                    
                    // send visitor back to the previous screen
                    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($_POST['page_id'])));
                    exit();
                }
                
                // send a balance request to Givex in order to check if the gift card code is valid
                $result = send_givex_request('balance', $gift_card_code);
                
                // if there was an error or the balance is 0 then prepare error message and send user back to previous screen
                if ((isset($result['curl_errno']) == TRUE) || (isset($result['error_message']) == TRUE) || ($result['balance'] == 0)) {
                    // if there was a curl error, then prepare error message
                    if (isset($result['curl_errno']) == TRUE) {
                        $error_message = lang(array('string' => 'Sorry, we cannot communicate with the gift card service at the moment, so we cannot accept the gift card. Please try again later. If the problem continues, then please contact the administrator of this website. If you would like to proceed without using the gift card, then you may remove the code and continue. cURL Error Number: {var:1}. cURL Error Message: {var:2}.', 'vars' => array(h($result['curl_errno']), h($result['curl_error']))));
                        
                    // else if there was a Givex error, then prepare error message
                    } else if (isset($result['error_message']) == TRUE) {
                        $error_message = lang(array('string' => 'Sorry, we cannot accept the gift card because there was an error from the gift card service: {var:1}. Please verify that you have entered the gift card code correctly.', 'vars' => h($result['error_message'])));
                        
                    // else if the balance is 0, then prepare error message
                    } else if ($result['balance'] == 0) {
                        $error_message = lang('Sorry, we cannot accept the gift card because there is no remaining balance. You may enter a different gift card code.');
                        $liveform->assign_field_value('gift_card_code', '');
                    }
                    
                    // add error
                    $liveform->mark_error('gift_card_code', $error_message);
                    
                    // send visitor back to the previous screen
                    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($_POST['page_id'])));
                    exit();
                }

                $gift_card_id = '';
                $old_balance = pg_givex_minor_units($result['balance']);
                $givex = 1;
            }
            
            // add record to database for applied gift card
            $query =
                "INSERT INTO applied_gift_cards (
                    gift_card_id,
                    order_id,
                    code,
                    old_balance,
                    givex)
                VALUES (?, ?, ?, ?, ?)";
            $result = db_q($query, array(
                (string) $gift_card_id,
                (string) ($_SESSION['ecommerce']['order_id'] ?? ''),
                (string) $gift_card_code,
                (string) $old_balance,
                (string) $givex)) or output_error('Query failed.');
            
            // clear the gift card code form field
            $liveform->assign_field_value('gift_card_code', '');

            if ($gift_card_sent_with_purchase) {
                $liveform->add_notice(lang('Your gift card has been applied. Please review the new total and submit the order again.'));
            }
        }
    }
    
    // send visitor back to the previous screen
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($_POST['page_id'])));
    exit();
    
// else the mode is paypal_express_checkout_return or the purchase now button was clicked, so submit the order
} else {
    // Each card a gift card line issues is made from its own recipient row.
    // The recipients are entered in the cart, and a cart can reach this page
    // without them (the designer cart saves only the units it drew before a
    // quantity raised in the same post; a visitor may open the checkout
    // without the legacy cart's Checkout button): the order waits for them
    // instead of issuing cards with no recipient. A gift card product issues
    // its cards whether or not the store accepts gift cards as payment, so
    // the check does not depend on that switch.
    if (!$is_gateway_return) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_recipients.php');

        if (pg_order_gift_card_recipients_missing($_SESSION['ecommerce']['order_id'] ?? 0) > 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
            pg_order_preview_billing_keep((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
            include_once('liveform.class.php');
            $liveform = new liveform('order_preview');
            $liveform->mark_error('', pg_gift_card_recipients_missing_error());
            go(PATH . encode_url_path(get_page_name($_POST['page_id'])));
        }
    }

    // The same checkout sent once more, after its order was placed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_sent_again.php');
    pg_order_sent_again_receipt('order_preview');

    require(dirname(__FILE__) . '/submit_order.php');
    submit_order('order preview');
}
?>
