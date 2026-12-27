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


function submit_order($type) {
    switch($type) {
        case 'order preview':
            $type_value = 'order_preview';
            break;
        
        case 'express order':
            $type_value = 'express_order';
            break;
    }
    
   
    // Only a string can name the page; page_id[]= counts as empty.
    $page_id = (isset($_REQUEST['page_id']) && is_string($_REQUEST['page_id'])) ? $_REQUEST['page_id'] : '';
    

    // The BLIK code is sent to the payment service only: it is taken out of
    // the request before the form's values are kept in the session.
    $payment_blik_code = pg_payment_posted_secret('payment_blik_code');

    // A return from a payment page belongs to a payment this visit started for
    // this order.
    pg_payment_return_gate($type_value, $_GET['mode'] ?? '');

    // The settings of the page the form names count while it is a checkout
    // page. The order of one that is no longer gets the site's rule, as an
    // order with no page does, and its buyer is led back to $page_id, a page
    // that shows the form. A payment service is told the page the form named.
    $posted_page_id = $page_id;
    $settings_page_id = pg_checkout_page_serves($type_value, $page_id) ? $page_id : '';
    $page_id = pg_checkout_back_page_id($type_value, $page_id);

    $liveform = new liveform($type_value);

    $ghost = $_SESSION['software']['ghost'] ?? false;
    
    // if the mode is paypal_express_checkout_return, then set payment method value, because it might no longer exist in the session
    // for example, if the customer was taken to PayPal, clicked the back button to go back to the website, and then clicked the forward button to go to PayPal again
    // if we don't do this, then the order will be allowed to be submitted without a payment method
    if (($_GET['mode'] ?? '') == 'paypal_express_checkout_return') {
        $liveform->assign_field_value('payment_method', 'PayPal Express Checkout');
    }
    // A payment driver's return (the iyzico 3-D Secure and Pay With Iyzico
    // returns among them) is for the method that driver serves.
    $payment_return_method = pg_payment_return_method((string) ($_GET['mode'] ?? ''));
    if ($payment_return_method !== '') {
        $liveform->assign_field_value('payment_method', $payment_return_method);
    }

    check_banned_ip_addresses('complete order');
    
    // If the customer came from the order preview screen or PayPal, then verify that shipping &
    // billing info is complete.  We don't have to do this if the customer just submitted the
    // express order page because it already does that by validating all the fields on the screen.
    // Normally, the billing and shipping info should be complete at this point, however there are
    // edge cases where a customer might do something unusual, which requires that we check.  For
    // example, a customer might open an additional browser window and submit blank shipping
    // or billing info and then come back to the original window and try to complete the order.

    if (($type == 'order preview') || pg_payment_is_return_mode($_GET['mode'] ?? '')) {

        // Sends the customer back to a step of the checkout with an error on
        // its form. A page kept in the session that was deleted or lies in the
        // Recycle Bin is replaced by the site's live page of that step, else by
        // an express order page (which takes every recipient itself), else by
        // the cart.
        $go_to_step = function ($next_step, $form_name, $field, $message, $query = '') {
            $kept = $_SESSION['ecommerce'];
            $step_page_id = pg_checkout_next_page_id($next_step, $kept['shopping_cart_page_id'] ?? 0, $kept[$form_name . '_page_id'] ?? 0);
            $url = PATH . encode_url_path(pg_live_page_name($step_page_id)) . $query;

            if ($step_page_id <= 0) {
                $form_name = 'shopping_cart';
                $url = pg_sw_cart_url() ?: PATH;
            } elseif (pg_checkout_page_is_express($step_page_id)) {
                $form_name = 'express_order';
                $url = PATH . encode_url_path(pg_live_page_name($step_page_id));
            }

            $step_form = new liveform($form_name);
            $step_form->mark_error($field, $message);
            go($url);
        };

        // Sends the customer to the shipping step of a recipient, told what no
        // longer holds (pg_cart_checkout_shipping_check()).
        $ask_shipping_again = function ($recipient_id, $shipping_changes) use ($go_to_step, $type, $liveform, $page_id) {
            $message = lang('Sorry, your order could not be completed because the shipping info is incomplete. Please update the shipping info below.');

            if ($shipping_changes) {
                $message = implode('<br>', array_merge(
                    isset($shipping_changes[$recipient_id]) ? array() : array($message),
                    array_map('h', array_map('pg_cart_shipping_change_text', $shipping_changes))));
                log_activity(pg_staff_lang(function () use ($shipping_changes) {
                    return implode(' ', array_map('pg_cart_shipping_change_text', $shipping_changes));
                }));
            } else {
                log_activity(pg_log_lang(array('string' => 'Sorry, your order could not be completed because the shipping info is incomplete. Please update the shipping info below.')));
            }

            // If the customer came from order preview, then send customer to shipping address page.
            if ($type == 'order preview') {

                $go_to_step('shopping_cart_shipping', 'shipping_address_and_arrival', 'incomplete_ship_tos_error', $message,
                    '?ship_to_id=' . $recipient_id);

            // Otherwise the customer came from PayPal, by way of express order, so send customer
            // to express order page.
            } else {

                $liveform->mark_error('incomplete_ship_tos_error', $message);
                go(PATH . encode_url_path(get_page_name($page_id)));
            }
        };

        // The day or the method of a recipient may have closed while the order
        // preview was open. Not asked on the way back from a payment: that
        // money is authorised or taken already.
        $shipping_changes = array();

        if (!pg_payment_is_return_mode($_GET['mode'] ?? '')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_restored_shipping.php');
            $shipping_changes = pg_order_preview_shipping_check($_SESSION['ecommerce']['order_id'] ?? 0);
        }

        // Check for an incomplete recipient: its shipping cost was not worked
        // out for the address it holds now.
        $incomplete_recipient_id = db("
            SELECT id FROM ship_tos
            WHERE
                (order_id = '" . e(($_SESSION['ecommerce']['order_id'] ?? '')) . "')
                AND (complete = '0')" . pg_ship_to_active_sql() . "
            ORDER BY id LIMIT 1");

        // If there is an incomplete recipient, show error.
        if ($incomplete_recipient_id) {
            $ask_shipping_again($incomplete_recipient_id, $shipping_changes);
        }

        // Check if billing info is complete. A saved cart opened again through
        // its link has none, and the order preview page can be opened from a
        // bookmark without the billing step.
        $billing_complete = db("
            SELECT billing_complete FROM orders
            WHERE id = '" . e(($_SESSION['ecommerce']['order_id'] ?? '')) . "'");

        // A site without a page that takes the billing details still sells
        // from its order preview page.
        if (
            !$billing_complete
            && !pg_payment_is_return_mode($_GET['mode'] ?? '')
            && (pg_checkout_next_page_id('shopping_cart', $_SESSION['ecommerce']['shopping_cart_page_id'] ?? 0, $_SESSION['ecommerce']['billing_information_page_id'] ?? 0) <= 0)
        ) {
            $billing_complete = 1;
        }
        
        // If billing info is not complete, show error.
        if (!$billing_complete) {

            $message = lang('Sorry, your order could not be completed because the billing info is incomplete. Please update the billing info below.');

            log_activity(pg_log_lang(array('string' => 'Sorry, your order could not be completed because the billing info is incomplete. Please update the billing info below.')));

            // If the customer came from order preview, then send customer to billing info page.
            if ($type == 'order preview') {

                $go_to_step('shopping_cart', 'billing_information', 'incomplete_billing_error', $message);

            // Otherwise the customer came from PayPal, by way of express order, so send customer
            // to express order page.
            } else {

                $liveform->mark_error('incomplete_billing_error', $message);
                go(PATH . encode_url_path(get_page_name($page_id)));
            }
        }
    }

    $user_id = '';
    $contact_id = '';
    // Whether this submit made the contact (it then starts unsubscribed when
    // the e-mail box was not drawn).
    $contact_made_here = false;

    // If the user is logged in and not ghosting, then use this user and contact.
    if (USER_LOGGED_IN and !$ghost) {
        $user_id = USER_ID;
        $contact_id = USER_CONTACT_ID;
    }

    // Back from the payment page with nobody signed in: the order keeps the
    // customer it left with. Nobody is signed in by it.
    $return_customer = null;

    if (!USER_LOGGED_IN) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_return_customer.php');
        $return_customer = pg_payment_return_customer($_GET['mode'] ?? '', (int) ($_SESSION['ecommerce']['order_id'] ?? 0));

        if ($return_customer !== null) {
            $user_id = $return_customer['user_id'];
            $contact_id = $return_customer['contact_id'];
        }
    }

    // If a contact has not been found, then look for one in order.
    if (!$contact_id) {

        // get contact id for this order
        $query = "SELECT contact_id FROM orders WHERE id = ?";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $contact_id = $row['contact_id'];
        
        // check to see if this contact is connected to a user
        $query = "SELECT user_id FROM user WHERE user_contact = ?";
        $result = db_q($query, array((string) $contact_id)) or output_error('Query failed.');
        
        // if the contact is connected to a user, then the contact should not be used
        if (mysqli_num_rows($result) > 0) {
            $contact_id = 0;
        }
    }

    // If a contact id has been found, then check to make sure contact still exists.
    if ($contact_id) {
        $contact_id = db("SELECT id FROM contacts WHERE id = '" . e($contact_id) . "'");
    }

    // If we could not find a contact, then create one.
    if (!$contact_id) {
        // The contact starts opted out: an answer of the e-mail box is
        // written below.
        $query =
            "INSERT INTO contacts
            SET
                " . pg_contact_opt_in_sql(false, true, 0) . ",
                user = ?,
                timestamp = UNIX_TIMESTAMP()";
        $result = db_q($query, array((string) $user_id)) or output_error('Query failed.');
        $contact_id = mysqli_insert_id(db::$con);
        $contact_made_here = true;
        pg_audit_site_record('create', 'contacts', (int) $contact_id);

        // if user is logged in, connect new contact record to user record
        if ($user_id) {
            $query = "UPDATE user SET user_contact = ? WHERE user_id = ?";
            $result = db_q($query, array((string) $contact_id, (string) $user_id)) or output_error('Query failed.');
        }
    }

    // add contact to the Orders contact group (unless already in it or the group
    // is filled by rules) and announce the join
    pg_audience_door_join($contact_id, pg_audience_orders_group_id());
    
    // add user id and contact id to order record in database
    $query = "UPDATE orders
             SET
                user_id = ?,
                contact_id = ?
             WHERE id = ?";
    $result = db_q($query, array((string) $user_id, (string) $contact_id, (string) (int) ($_SESSION['ecommerce']['order_id'] ?? 0))) or output_error('Query failed.');

    // A market's order is placed at the rate its lines were priced at; a
    // payment's return keeps the rate written before the buyer left.
    if (!pg_payment_is_return_mode($_GET['mode'] ?? '')) {
        pg_market_cart_seal((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    }
    
    // initialize a variable for storing the total balance of all gift cards
    $gift_card_balance = 0;

    // The part of it that is store credit (a card with a user_id): credit
    // never pays for the order's gift card lines (pg_gift_card_applied_discount()).
    $credit_balance = 0;
    
    // if gift cards are enabled, then check if applied gift cards are still valid and refresh balances
    if (ECOMMERCE_GIFT_CARD == TRUE) {
        // get applied gift cards
        $query =
            "SELECT
                id,
                gift_card_id,
                code,
                old_balance,
                givex
            FROM applied_gift_cards
            WHERE order_id = ?
            ORDER BY id ASC";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');

        $applied_gift_cards = array();

        // loop through applied gift cards in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $applied_gift_cards[] = $row;
        }
        
        // if there is at least one applied gift card, then continue to check gift card balances
        if (count($applied_gift_cards) > 0) {
            // If there are only gift card products in the order,
            // then remove all applied gift cards and output error.
            if (
                db_value(
                    "SELECT COUNT(*)
                    FROM order_items
                    LEFT JOIN products ON order_items.product_id = products.id
                    WHERE
                        (order_items.order_id = '" . ($_SESSION['ecommerce']['order_id'] ?? '') . "')" . pg_order_item_active_sql() . "
                        AND products.gift_card = '0'") == 0
            ) {
                db("DELETE FROM applied_gift_cards WHERE order_id = '" . ($_SESSION['ecommerce']['order_id'] ?? '') . "'");
                $liveform->mark_error('gift_card', lang('Sorry, we do not allow gift cards to be applied to an order that only contains gift cards.  We have removed the previously applied gift card(s).  Please add a different type of item to your order in order to apply a gift card.'));
                go(PATH . encode_url_path(get_page_name($page_id)));
            }

            $gift_card_plural_suffix = '';
            
            // A card applied twice to the order (two page views racing to
            // apply the same credit or code) counts once: each row adds its
            // full balance below, so a repeat would cover the order with
            // money the card does not hold.
            foreach (pg_gift_card_applied_repeats($applied_gift_cards) as $key) {
                db_q("DELETE FROM applied_gift_cards WHERE id = ?", array((int) $applied_gift_cards[$key]['id']));
                unset($applied_gift_cards[$key]);
            }

            // The cards and the store credit the order spends are locked until
            // the request ends, before their balances are read below, so a
            // second checkout spending the same card waits for this one's
            // payment and completion and then reads what is left. A payment's
            // return waits too, but is not sent back: the payment may already
            // be taken.
            if (!pg_order_gift_card_use_lock($applied_gift_cards) && !pg_payment_is_return_mode($_GET['mode'] ?? '')) {
                $liveform->add_notice(lang('Another order is using the same gift card or store credit right now. Please submit the order again in a moment.'));
            }

            // A card's balance is kept in the base currency and is spent at
            // the order's rate. An order in another currency whose rate is not
            // known cannot be paid with cards: one base unit taken as one unit
            // of the order's currency would pay the wrong value. The cards are
            // taken off the order and the customer is told why.
            $card_rate = pg_order_card_rate_for((int) ($_SESSION['ecommerce']['order_id'] ?? 0));

            if (($card_rate === null) && $applied_gift_cards && !pg_payment_is_return_mode($_GET['mode'] ?? '')) {
                db_q("DELETE FROM applied_gift_cards WHERE order_id = ?", array((int) ($_SESSION['ecommerce']['order_id'] ?? 0)));
                pg_credit_checkout_choose((int) ($_SESSION['ecommerce']['order_id'] ?? 0), false);
                $liveform->mark_error('gift_card', lang('Gift cards and store credit cannot pay this order, because the exchange rate of its currency is not known. They have been removed from your order.'));
                go(PATH . encode_url_path(get_page_name($page_id)));
            }

            // if the number of applied gift cards is greater than 1, then prepare plural suffix
            if (count($applied_gift_cards) > 1) {
                $gift_card_plural_suffix = 's';
            }
            
            // loop through the applied gift cards in order to check if they are valid and refresh balances
            foreach ($applied_gift_cards as $key => $applied_gift_card) {
                // If this is a gift card in this system (i.e. not givex),
                // then check that gift card still exists and balance is good.
                if ($applied_gift_card['givex'] == 0) {
                    // Check for a gift card in this system.
                    $gift_card = db_item(
                        "SELECT
                            id,
                            balance,
                            expiration_date"
                        . pg_credit_owner_select_sql() . "
                        FROM gift_cards
                        WHERE id = '" . $applied_gift_card['gift_card_id']  . "'")
                        ?: array('id' => ''); // the card was deleted after it was applied

                    // A customer's store credit pays only that customer's order:
                    // signed out or signed in as someone else, it is dropped as
                    // a card that is not there.
                    if (($gift_card['id'] != '') && !pg_credit_card_usable_by($gift_card['user_id'], pg_credit_checkout_user())) {
                        $gift_card = array('id' => '');
                    }

                    // If a gift card no longer exists, then output error.
                    if ($gift_card['id'] == '') {
                        $liveform->mark_error('gift_card_' . $applied_gift_card['id'], lang(array('string'=>'Sorry, we could not find a gift card for that code ({var:1}).  Therefore, the gift card has been removed from your order. You may try using a different gift card.','vars'=>array(h(protect_gift_card_code($applied_gift_card['code']))))));
                        db("DELETE FROM applied_gift_cards WHERE id = '" . escape($applied_gift_card['id']) . "'");
                        unset($applied_gift_cards[$key]);

                    // Otherwise, if the card has expired, then output error.
                    } else if (
                        ($gift_card['expiration_date'] != '0000-00-00')
                        && ($gift_card['expiration_date'] < date('Y-m-d'))
                    ) {
                        $liveform->mark_error('gift_card_' . $applied_gift_card['id'], lang(array('string'=>'Sorry, we cannot accept the gift card ({var:1}) because it has expired. Therefore, the gift card has been removed from your order. You may try using a different gift card.','vars'=>array(h(protect_gift_card_code($applied_gift_card['code']))))));
                        db("DELETE FROM applied_gift_cards WHERE id = '" . escape($applied_gift_card['id']) . "'");
                        unset($applied_gift_cards[$key]);

                    // Otherwise, if the balance is 0, then output error.
                    } else if ($gift_card['balance'] == 0) {
                        $liveform->mark_error('gift_card_' . $applied_gift_card['id'], lang(array('string'=>'Sorry, we cannot accept the gift card ({var:1}) because there is no remaining balance. Therefore, the gift card has been removed from your order. You may try using a different gift card.','vars'=>array(h(protect_gift_card_code($applied_gift_card['code']))))));
                        db("DELETE FROM applied_gift_cards WHERE id = '" . escape($applied_gift_card['id']) . "'");
                        unset($applied_gift_cards[$key]);

                    // Otherwise the card is valid, so update data for card in database and array.
                    } else {
                        $balance = $gift_card['balance'];

                        // update old balance in database
                        $query = "UPDATE applied_gift_cards SET old_balance = ? WHERE id = ?";
                        $result = db_q($query, array((string) $balance, (string) $applied_gift_card['id'])) or output_error('Query failed.');

                        // update old balance in array
                        $applied_gift_cards[$key]['old_balance'] = $balance;

                        // update total gift card balance, in the order's currency
                        $gift_card_balance = $gift_card_balance + pg_order_card_from_base($balance, $card_rate);

                        if ((int) $gift_card['user_id'] > 0) {
                            $credit_balance += pg_order_card_from_base($balance, $card_rate);
                        }
                    }

                // Otherwise this is a givex gift card, so check if gift card still exists
                // and if balance is good.
                } else {
                    // if cURL does not exist, then add error and send user back to previous screen
                    if (function_exists('curl_init') == FALSE) {
                        $liveform->mark_error('gift_card', lang(array('string'=>'Sorry, we cannot communicate with the gift card service, because cURL is not installed, so we cannot accept the gift card{var:1}. The administrator of this website should install cURL. If you would like to proceed without using the gift card{var:1}, then you may remove the gift card{var:1} and continue.','vars'=>array($gift_card_plural_suffix))));
                        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($page_id)));
                        exit();
                    }

                    // send a balance request to Givex in order to check gift card balance
                    $result = send_givex_request('balance', $applied_gift_card['code']);
                    
                    // if there was an error or the balance is 0 then add error and possibly remove applied gift card
                    if ((isset($result['curl_errno']) == TRUE) || (isset($result['error_message']) == TRUE) || ($result['balance'] == 0)) {
                        // if there was a curl error, then prepare error message
                        if (isset($result['curl_errno']) == TRUE) {
                            $error_message = lang(array('string'=>'Sorry, we cannot communicate with the gift card service at the moment, so we cannot accept the gift card ({var:1}). Please try again later. If the problem continues, then please contact the administrator of this website. If you would like to proceed without using the gift card, then you may remove the card and continue. cURL Error Number: {var:2}. cURL Error Message: {var:3}.','vars'=>array(h(protect_givex_gift_card_code($applied_gift_card['code'])), h($result['curl_errno']), h($result['curl_error']))));
                        
                        // else if there was a Givex error, then prepare error message and remove gift card
                        } else if (isset($result['error_message']) == TRUE) {
                            $error_message = lang(array('string'=>'Sorry, we cannot accept the gift card ({var:1}) because there was an error from the gift card service: {var:2}. Therefore, the gift card has been removed from your order. You may try using a different gift card.','vars'=>array(h(protect_givex_gift_card_code($applied_gift_card['code'])), h($result['error_message']))));
                            
                            // remove applied gift card from database
                            $query = "DELETE FROM applied_gift_cards WHERE id = ?";
                            $result = db_q($query, array((string) $applied_gift_card['id'])) or output_error(lang('Query failed.'));
                            
                            // remove applied gift card from array
                            unset($applied_gift_cards[$key]);
                            
                        // else if the balance is 0, then prepare error message and remove gift card
                        } else if ($result['balance'] == 0) {
                            $error_message = lang(array('string'=>'Sorry, we cannot accept the gift card ({var:1}) because there is no remaining balance. Therefore, the gift card has been removed from your order. You may try using a different gift card.','vars'=>array(h(protect_givex_gift_card_code($applied_gift_card['code'])))));
                            
                            // remove applied gift card from database
                            $query = "DELETE FROM applied_gift_cards WHERE id = ?";
                            $result = db_q($query, array((string) $applied_gift_card['id'])) or output_error(lang('Query failed.'));
                            
                            // remove applied gift card from array
                            unset($applied_gift_cards[$key]);
                        }
                        
                        // add error
                        $liveform->mark_error('gift_card_' . $applied_gift_card['id'], $error_message);
                        
                    // else the card is valid, so update data for card in database and array
                    } else {
                        // Givex answers in major units; the order counts integer minor units.
                        $balance = pg_givex_minor_units($result['balance']);
                        
                        // update old balance in database
                        $query = "UPDATE applied_gift_cards SET old_balance = ? WHERE id = ?";
                        $result = db_q($query, array((string) $balance, (string) $applied_gift_card['id'])) or output_error('Query failed.');
                        
                        // update old balance in array
                        $applied_gift_cards[$key]['old_balance'] = $balance;
                        
                        // update total gift card balance, in the order's currency
                        $gift_card_balance = $gift_card_balance + pg_order_card_from_base($balance, $card_rate);
                    }
                }
            }
        }
    
    // else gift cards are disabled, so delete any applied gift cards that might exist for this order
    // this is used to delete any gift cards that might have been applied right before gift cards were disabled
    } else {
        $query = "DELETE FROM applied_gift_cards WHERE order_id = ?";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
    }
    
    // if the mode is not paypal_express_checkout_return, then add field values to session and validate data
    if (!pg_payment_is_return_mode($_GET['mode'] ?? '')) {
        // An express order's fields are in the session already: express_order.php
        // added this post before its own checks and then adjusted some values
        // (the billing name and address taken from the recipient when the
        // billing address is the same as the shipping address, the tax number
        // without separators, sanitized rich-text answers, cleared codes).
        // Reading the request again here put the raw post back over them: the
        // hidden, empty billing fields failed the required checks below.
        if ($type != 'express order') {
            $liveform->add_fields_to_session();
        }

        // The billing and payment fields post one value each (express_order.php has done this
        // for an express order already), and the totals the visitor saw are compared below as
        // numbers, so an array there counts as a total not posted.
        pg_liveform_single_values($liveform, array('billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number', 'billing_email_address', 'custom_field_1', 'custom_field_2', 'opt_in', 'opt_in_displayed', 'opt_in_sms', 'opt_in_sms_shown', 'tax_exempt', 'tax_number', 'tax_office', 'po_number', 'referral_source', 'update_contact', 'gift_card_code', 'payment_method', 'card_number', 'cardholder', 'expiration', 'expiration_month', 'expiration_year', 'card_verification_number', 'installment', 'notes', 'terms', 'agree_terms', 'legal_preinfo', 'legal_contract', 'legal_kvkk'));
        pg_liveform_single_values($liveform, array('total', 'total_with_surcharge'), null);
        pg_consent_checkout_staff_quiet($liveform);

        // Clear stale field errors from a PREVIOUS submit before re-validating.
        // Without this, a payment_gateway error from a prior Iyzipay/PayPal
        // failure (e.g. expired SSL CA, mid-flow timeout) stays in session and
        // wedges every subsequent submit: validation passes, but the check at
        // line ~1328 sees the leftover error and redirects back to the page —
        // visitor sees the SAME old "Ödeme başlatılamadı" banner forever and
        // assumes the system is still broken. The validators below re-add any
        // errors that are *still* applicable to the current POST.
        //
        // Not for an express order: express_order.php has already validated
        // THIS post before calling here (shipping address and method, gift
        // card recipients, product forms, recurring schedules) and none of
        // those checks run again below. Clearing here threw their errors
        // away, and the order went through without them - a gift card with
        // no recipient, a parcel with no shipping method. express_order.php
        // clears the previous submit's errors itself, before its checks.
        if (($type != 'express order') && method_exists($liveform, 'unmark_errors')) {
            $liveform->unmark_errors();
        }

        // if order was submitted from an express order screen, then validate billing information fields
        if ($type == 'express order') {
            // Get page info.
            $query =
                "SELECT
                    custom_field_1_label,
                    custom_field_1_required,
                    custom_field_2_label,
                    custom_field_2_required,
                    form
                FROM express_order_pages
                WHERE page_id = ?";
            $result = db_q($query, array((string) $settings_page_id)) or output_error('Query failed.');
            // No row when no express order page serves the order: no custom fields then.
            $row = mysqli_fetch_assoc($result) ?: array();

            $custom_field_1_label = $row['custom_field_1_label'] ?? '';
            $custom_field_1_required = $row['custom_field_1_required'] ?? '';
            $custom_field_2_label = $row['custom_field_2_label'] ?? '';
            $custom_field_2_required = $row['custom_field_2_required'] ?? '';
            $form = $row['form'] ?? '';

            // if there is a custom field 1 label and custom field 1 is required, then validate required field
            if (($custom_field_1_label != '') && ($custom_field_1_required == 1)) {
                $liveform->validate_required_field('custom_field_1', lang(array('string'=>'{var:1} is required.','vars'=>array($custom_field_1_label))));
            }

            // if there is a custom field 2 label and custom field 2 is required, then validate required field
            if (($custom_field_2_label != '') && ($custom_field_2_required == 1)) {
                $liveform->validate_required_field('custom_field_2', lang(array('string'=>'{var:1} is required.','vars'=>array($custom_field_2_label))));
            }
            
            $liveform->validate_required_field('billing_first_name', lang('First Name is required.'));
            $liveform->validate_required_field('billing_last_name', lang('Last Name is required.'));
            $liveform->validate_required_field('billing_address_1', lang('Address 1 is required.'));
            $liveform->validate_required_field('billing_city', pg_address_required_error('city', $liveform->get('billing_country')));
            $liveform->validate_required_field('billing_country', lang('Country is required.'));

            // If a country has been selected and then determine if state and zip code are required.
            if ($liveform->get('billing_country')) {

                // If there is a state in this system for the selected country, then require state.
                if (db(
                    "SELECT states.id FROM states
                    LEFT JOIN countries ON countries.id = states.country_id
                    WHERE countries.code = '" . e($liveform->get('billing_country')) . "'
                    LIMIT 1")
                ) {
                    $liveform->validate_required_field('billing_state', pg_address_required_error('state', $liveform->get('billing_country')));
                }

                // If this country requires a zip code, then require it.
                if (
                    db(
                        "SELECT zip_code_required FROM countries
                        WHERE code = '" . e($liveform->get('billing_country')) . "'")
                ) {
                    $liveform->validate_required_field('billing_zip_code', lang('Zip/Postal Code is required.'));
                }
            }            
            
            $liveform->validate_required_field('billing_phone_number', lang('Phone is required.'));
            $liveform->validate_required_field('billing_email_address', lang('Email is required.'));

            // if there is not already an error for the e-mail address field, validate e-mail address
            if ($liveform->check_field_error('billing_email_address') == false) {
                if (validate_email_address($liveform->get_field_value('billing_email_address')) == false) {
                    $liveform->mark_error('billing_email_address', lang('Email is invalid.'));
                }
            }

            // express_order.php asked this already, but a required check above
            // takes back the error of a field that holds a value.
            pg_address_liveform_lengths($liveform, 'billing_', array('tax_office', 'po_number'));

            // If a custom billing form is enabled, then submit form.
            if ($form == 1) {

                submit_custom_form(array(
                    'form' => $liveform,
                    'page_id' => $settings_page_id,
                    'page_type' => 'express order',
                    'form_type' => 'billing',
                    'require' => true));
            }
            
            // if there was no opt-in field on previous screen or if the opt-in checkbox was checked
            if (($liveform->get_field_value('opt_in_displayed') == 'false') || ($liveform->get_field_value('opt_in') == '1')) {
                $opt_in = 1;
                
            // else this order is not opted in
            } else {
                $opt_in = 0;
            }
            
            // if tax-exempt was checked
            if ($liveform->get_field_value('tax_exempt') == '1') {
                $tax_exempt = 1;
                
            // else tax-exempt was not checked
            } else {
                $tax_exempt = 0;
            }

            // An EU VAT id typed for a member state other than the site's is
            // checked against VIES. When the answer changes the tax, the total
            // check below sends the customer back to the new total.
            $vat_id_shown = pg_vat_order_id($_SESSION['ecommerce']['order_id'] ?? 0);
            $tax_exempt = pg_vat_checkout_apply($liveform, $tax_exempt, $_SESSION['ecommerce']['order_id'] ?? 0);
            // What the check says stops no order; it is shown again when
            // another check sends the customer back. It stays on the form,
            // which sends the order back once, when it ended the reverse
            // charge of the total the customer last saw: an instalment
            // payment skips the total check below.
            $vat_notices = (($vat_id_shown === '') || (pg_vat_order_id($_SESSION['ecommerce']['order_id'] ?? 0) !== ''))
                ? pg_vat_checkout_notices_take($liveform)
                : array();
            
            // get old address verified value from the database
            $query = "SELECT billing_address_verified FROM orders WHERE id = ?";
            $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);

            // The query above selects billing_address_verified, so that is the key to read.
            $address_verified = isset($row['billing_address_verified']) ? $row['billing_address_verified'] : '';

            // Verify address if address verification is enabled and it is a US address

            require_once(dirname(__FILE__) . '/shipping.php');

            $address_verified = verify_address(array(
                'liveform' => $liveform,
                'address_type' => 'billing',
                'old_address_verified' => $address_verified));

            // If there are errors, then set billing incomplete.
            if ($liveform->check_form_errors()) {
                $billing_complete = 0;

            // Otherwise there are no errors, so set billing complete.
            } else {
                $billing_complete = 1;
            }
            
            // add data to orders table
            $query =
                "UPDATE orders
                 SET
                    billing_salutation = ?,
                    billing_first_name = ?,
                    billing_last_name = ?,
                    billing_company = ?,
                    billing_address_1 = ?,
                    billing_address_2 = ?,
                    billing_city = ?,
                    billing_state = ?,
                    billing_zip_code = ?,
                    billing_country = ?,
                    billing_address_verified = ?,
                    billing_phone_number = ?,
                    billing_fax_number = ?,
                    billing_email_address = ?,
                    custom_field_1 = ?,
                    custom_field_2 = ?,
                    opt_in = ?,
                    tax_exempt = ?,
                    po_number = ?,
                    referral_source_code = ?,
                    billing_complete = ?,
                    ip_address = IFNULL(INET_ATON(?), 0)
                WHERE id = ?";
            $result = db_q($query, array((string) ($liveform->get_field_value('billing_salutation')), (string) ($liveform->get_field_value('billing_first_name')), (string) ($liveform->get_field_value('billing_last_name')), (string) ($liveform->get_field_value('billing_company')), (string) ($liveform->get_field_value('billing_address_1')), (string) ($liveform->get_field_value('billing_address_2')), (string) ($liveform->get_field_value('billing_city')), (string) ($liveform->get_field_value('billing_state')), (string) ($liveform->get_field_value('billing_zip_code')), (string) ($liveform->get_field_value('billing_country')), (string) $address_verified, (string) ($liveform->get_field_value('billing_phone_number')), (string) ($liveform->get_field_value('billing_fax_number')), (string) ($liveform->get_field_value('billing_email_address')), (string) ($liveform->get_field_value('custom_field_1')), (string) ($liveform->get_field_value('custom_field_2')), (string) $opt_in, (string) $tax_exempt, (string) ($liveform->get_field_value('po_number')), (string) ($liveform->get_field_value('referral_source')), (string) $billing_complete, (string) pg_auth_request_address(), (string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');

            // The buyer's note (EO widget: `_bindings.eo_field='notes'`). An
            // empty one clears what this draft order held.
            if ($liveform->field_in_session('notes')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
                pg_order_note_save($_SESSION['ecommerce']['order_id'] ?? 0, $liveform->get_field_value('notes'));
            }

            // If the user is logged in and not ghosting and the user selected that he/she
            // does not want his/her contact info updated with billing info,
            // then remember that in the session, so if the user comes back
            // to the billing information screen the check box will be unchecked.
            if (USER_LOGGED_IN and !$ghost and !$liveform->get_field_value('update_contact')) {
                $_SESSION['software']['update_contact'] = false;
            } else {
                unset($_SESSION['software']['update_contact']);
            }

            // The order keeps the number typed for it, whatever the card below keeps.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
            pg_order_tax_save_typed((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $liveform);

            // If the user is not logged in or is ghosting or if the user is logged in and wants
            // his/her contact info updated with billing info, then update contact.
            if (!USER_LOGGED_IN or $ghost or ((isset($_SESSION['software']['update_contact']) ? $_SESSION['software']['update_contact'] : null) !== false)) {

                $sql_fax = '';

                // If a fax field appeared on the form, then update fax number for contact.
                // We don't want to clear the contact's fax number if there was no fax field.
                if ($liveform->field_in_session('billing_fax_number')) {
                    $sql_fax = "business_fax = '" . e($liveform->get('billing_fax_number')) . "',";
                }

                // Identity / tax number and tax office for the invoice, only
                // when the form had them: a layout without them must not
                // clear what the contact already carries.
                $sql_tax = '';
                if ($liveform->field_in_session('tax_number') || $liveform->field_in_session('tax_office')) {
                    $sql_tax = "tax_number = '" . e(trim((string) $liveform->get_field_value('tax_number'))) . "', "
                             . "tax_office = '" . e(trim((string) $liveform->get_field_value('tax_office'))) . "',";
                }
                
                // The box's answer where the screen drew it; without the box a
                // contact made above starts at 0 and one found keeps its own opt_in.
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');
                $opt_in_written = pg_checkout_opt_in(($liveform->get_field_value('opt_in_displayed') === 'true'), $contact_made_here, $opt_in, (int) $contact_id, $liveform->get_field_value('billing_email_address'), $user_id);
                $sql_opt_in = $opt_in_written['set'];

                $contact_old_email = db_value("SELECT email_address FROM contacts WHERE id = '" . (int) $contact_id . "'");

                $audit_before = pg_audit_fetch('contacts', (int) $contact_id);
                $query =
                    "UPDATE contacts
                    SET
                        salutation = '" . escape($liveform->get_field_value('billing_salutation')) . "',
                        first_name = '" . escape($liveform->get_field_value('billing_first_name')) . "',
                        last_name = '" . escape($liveform->get_field_value('billing_last_name')) . "',
                        company = '" . escape($liveform->get_field_value('billing_company')) . "',
                        business_address_1 = '" . escape($liveform->get_field_value('billing_address_1')) . "',
                        business_address_2 = '" . escape($liveform->get_field_value('billing_address_2')) . "',
                        business_city = '" . escape($liveform->get_field_value('billing_city')) . "',
                        business_state = '" . escape($liveform->get_field_value('billing_state')) . "',
                        business_zip_code = '" . escape($liveform->get_field_value('billing_zip_code')) . "',
                        business_country = '" . escape($liveform->get_field_value('billing_country')) . "',
                        business_phone = '" . escape($liveform->get_field_value('billing_phone_number')) . "',
                        $sql_fax
                        $sql_tax
                        email_address = '" . escape($liveform->get_field_value('billing_email_address')) . "',
                        lead_source = '" . escape($liveform->get_field_value('referral_source')) . "',
                        $sql_opt_in
                        user = '$user_id',
                        timestamp = UNIX_TIMESTAMP()
                    WHERE id = '" . $contact_id . "'";
                $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

                // An address that had unsubscribed stays so when the contact takes it
                // and the box was not drawn; an answer given here stands. The contact's
                // own 0 is a refusal only for a signed-in buyer: one found through the
                // order started at 0 because nobody was asked.
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

                if (!$opt_in_written['answered'] && !$contact_made_here && pg_email_given($contact_old_email, $liveform->get_field_value('billing_email_address'))) {
                    pg_email_keep_opt_out((int) $contact_id, $liveform->get_field_value('billing_email_address'), true, ((int) $user_id > 0));
                }

                // The other contacts of a proven address, and an answer that waits.
                pg_checkout_opt_in_spread($opt_in_written, (int) $contact_id, $liveform->get_field_value('billing_email_address'), $user_id);

                pg_email_move_waiting_mail($contact_old_email, $liveform->get_field_value('billing_email_address'));

                pg_audit_site_record('update', 'contacts', (int) $contact_id, $audit_before);

                // The box's answer goes to the consent log as the contact now
                // holds it, here where the contact takes it: this runs also
                // for a submit whose billing or payment is refused, or that a
                // payment page never brings back, and the contact keeps the
                // answer then too. A gateway return skips this block.
                pg_consent_log_checkout($liveform->get_field_value('billing_email_address'), $user_id, $contact_id, ($opt_in_written['answered'] ? 'true' : ''), $ghost, $opt_in,
                    pg_checkout_sms_answers($opt_in_written, pg_consent_checkout_sms_answers($liveform->get_field_value('opt_in_sms_shown'), $ghost, $liveform->get_field_value('billing_phone_number'), $liveform->get_field_value('opt_in_sms'), $liveform->get_field_value('billing_country')),
                        (int) $contact_id, $liveform->get_field_value('billing_email_address'), (int) $user_id));
            } else {
                if ($liveform->field_in_session('tax_number')) {
                    // The card is not updated from the billing block, but a card with no
                    // tax number still takes the one typed here, for the customer's next
                    // order; this one keeps its own (pg_order_tax_save_typed()).
                    pg_checkout_fill_contact_tax((int) $contact_id, (string) $liveform->get_field_value('tax_number'), (string) $liveform->get_field_value('tax_office'), (string) $liveform->get_field_value('billing_country'), (int) $user_id);
                }

                // So does a card without a phone, when the form had no "Update my
                // contact info" box for the buyer to answer.
                pg_checkout_fill_contact_phone((int) $contact_id, (string) $liveform->get_field_value('billing_phone_number'), $liveform->get_field_value('update_contact_displayed'), (int) $user_id);

                // The marketing boxes are questions of their own: their answers are
                // written whether or not the contact takes the billing block.
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');
                pg_checkout_opt_in_alone($liveform, (int) $contact_id, $contact_made_here, (int) $user_id);
            }
        }
        
        // even though we are not done with validating all fields, we have to close out of this condition,
        // because we have to get data in order to figure out if the payment method is required and the data is also used by a paypal return
    }
    
    // get billing information for order (we will use this in various areas below)
    $query =
        "SELECT
            billing_salutation,
            billing_first_name,
            billing_last_name,
            billing_company,
            billing_address_1,
            billing_address_2,
            billing_city,
            billing_state,
            billing_zip_code,
            billing_country,
            billing_phone_number,
            billing_fax_number,
            billing_email_address,
            custom_field_1,
            custom_field_2,
            po_number,
            tax_exempt,
            offline_payment_allowed,
            reference_code,
            special_offer_code,
            affiliate_code
        FROM orders
        WHERE id = ?";
    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    
    $billing_salutation = $row['billing_salutation'];
    $billing_first_name = $row['billing_first_name'];
    $billing_last_name = $row['billing_last_name'];
    $billing_company = $row['billing_company'];
    $billing_address_1 = $row['billing_address_1'];
    $billing_address_2 = $row['billing_address_2'];
    $billing_city = $row['billing_city'];
    $billing_state = $row['billing_state'];
    $billing_zip_code = $row['billing_zip_code'];
    $billing_country = $row['billing_country'];
    $billing_phone_number = $row['billing_phone_number'];
    $billing_fax_number = $row['billing_fax_number'];
    $billing_email_address = $row['billing_email_address'];
    $custom_field_1 = $row['custom_field_1'];
    $custom_field_2 = $row['custom_field_2'];
    $po_number = $row['po_number'];
    $tax_exempt = $row['tax_exempt'];
    $offline_payment_allowed = $row['offline_payment_allowed'];
    $reference_code = $row['reference_code'];
    $order_affiliate_code = (string) $row['affiliate_code'];
    $special_offer_code = $row['special_offer_code'];
    
    // A VAT id confirmed on an earlier day is asked about again before the
    // payment; when the order is taxed now, the notice sends the customer
    // back to the new total. A payment's return is not asked again: the
    // payment may already be taken.
    if ((ECOMMERCE_TAX == true) && !pg_payment_is_return_mode($_GET['mode'] ?? '')) {
        $vat_notice = pg_vat_order_recheck($_SESSION['ecommerce']['order_id'] ?? 0);

        // Nor is an order sold without tax on a certificate that ran out, or
        // holds nowhere it goes. The box is off when the page comes back.
        if ($vat_notice === '') {
            $vat_notice = pg_checkout_exempt_settle($_SESSION['ecommerce']['order_id'] ?? 0);

            if ($vat_notice !== '') {
                $liveform->assign_field_value('tax_exempt', '');
            }
        }

        if ($vat_notice !== '') {
            $liveform->add_notice(h($vat_notice));
            $tax_exempt = 0;
        }
    }

    // if tax is on, apply taxes to order
    if (ECOMMERCE_TAX == true) {
        update_order_item_taxes();
    }

    // The rule the cart is priced by, whether its prices hold their tax: its
    // totals are taken by it and the order keeps it.
    $include_tax = pg_order_include_tax((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    
    // get all products in cart
    $query = pg_order_lines_sql();
    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');

    $products = array();

    // foreach product in cart, add product to array
    while ($row = mysqli_fetch_assoc($result)) {
        $products[] = $row;
    }

    // if there are no items in the cart, output error
    if (count($products) == 0) {
        output_error(lang('There are no items. The order cannot be submitted.') . '<a href="javascript:history.go(-1)">' . lang('Go back') . '</a>');
    }
    
    $nonrecurring_products = array();
    $recurring_products = array();

    $recurring_transaction = false;

    // Loop through all ordered products to determine if they are non-recurring
    // or recurring.
    foreach ($products as $product) {
        // if product is not a recurring product or if start date is less than or equal to today's date and payment gateway is not ClearCommerce, then it will go in nonrecurring transaction
        // note: there can be recurring products in the nonrecurring transaction if the products have a start date of 0
        if (
            ($product['recurring'] == 0)
            ||
            (
                ($product['recurring_start_date'] <= date('Y-m-d'))
                && ((ECOMMERCE_CREDIT_DEBIT_CARD == false) || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce'))
            )
        ) {
            $nonrecurring_products[] = $product;
        }

        // if product is a recurring product, then add it to array
        if ($product['recurring']) {
            
            $recurring_products[] = $product;

            if ($product['price'] > 0) {
                $recurring_transaction = true;
            }

        }
    }

    // These are only added to in the loop below, so they have to start at zero.
    $subtotal = 0;
    $tax = 0;

    // Only the payment gateway branches further below set these; an offline or zero-total
    // order never touches them, but they are always written to the order record.
    $transaction_id = '';
    $authorization_code = '';
    // The payment driver's answer ('paid', 'pending', ...); the legacy gateways leave it ''.
    $payment_status = '';
    $payment_installment = '';
    $installment_charge = '';
    $commission = '';

    // The lines charged today with the rate each was taxed at, for the tax
    // after an order discount (pg_order_charged_tax()).
    $charged_lines = array();

    // The smallest unit of the order's currency: whole units of a market's
    // currency without decimals, so every amount of the total is one the
    // payment services charge as it is (pg_order_money_step()).
    $money_step = pg_order_money_step((int) ($_SESSION['ecommerce']['order_id'] ?? 0));

    // An order discount is not taken off a donation.
    $donation_items = pg_order_donation_items((int) ($_SESSION['ecommerce']['order_id'] ?? 0));

    // loop through all nonrecurring products in order to get totals for order
    foreach ($nonrecurring_products as $product) {

        $quantity = $product['quantity'];

        $total_price = $product['price'] * $product['quantity'];
        // tax_total is already the whole line, so no quantity here.
        $total_tax = $product['tax_total'];

        // update subtotal
        $subtotal = $subtotal + $total_price;

        // update tax
        $tax = $tax + $total_tax;

        $charged_lines[(int) $product['order_item_id']] = array(
            'amount' => (int) $product['price'] * max(1, (int) $product['quantity']),
            'rate' => $product['line_tax_rate'] ?? null,
            'tax' => (int) $product['tax_total'],
            'gift_card' => !empty($product['gift_card']),
            'donation' => isset($donation_items[(int) $product['order_item_id']]),
        );
    }

    // If the tax is negative then set it to zero.  The tax might be negative
    // if there are negative price products.  We don't want to allow a negative tax though.
    if ($tax < 0) {
        $tax = 0;
    }
    
    // Set the discount for the order if there is one: what the cart worked
    // out, at most the subtotal charged today (recurring lines that start
    // later are not in $subtotal) without its donations.
    $discount = pg_order_charged_discount($_SESSION['ecommerce']['order_discount'] ?? 0, min($subtotal, array_sum(pg_order_discount_amounts($charged_lines))));

    // The order's pages and its invoice ask later whether it was placed after
    // the site began to spare donations, so the moment is kept before it is.
    if ($discount && $donation_items) {
        pg_order_discount_donation_since();
    }
    
    // store the orginal tax in case there is a discount
    // and we need to add a discount line item for PayPal Express Checkout
    $original_tax = $tax;

    // If there is an order discount, the tax is taken again per rate on what
    // the discount leaves of the lines, as the order's invoice takes it
    // (pg_order_charged_tax(); never below zero). A discount is only above
    // zero when the subtotal is.
    if ($discount && ($subtotal > 0)) {
        $tax = pg_order_charged_tax($charged_lines, $discount, $money_step, $include_tax);
    }
    
    // get shipping total for all ship tos
    // (a recipient who pays no tax is charged it without the tax it holds)
    $shipping_costs = pg_order_shipping_costs((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $discount);
    $shipping = (int) array_sum(array_column($shipping_costs, 'cost'));
    $charged_lines = pg_order_shipping_apart((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $charged_lines);

    // The shipping holds tax: on the order's invoice it is taken with the
    // goods of each rate, on their sum, and where that leaves a rate's total
    // no amount reaches (57.93 at 20%) the shipping is charged a minor unit
    // lower (pg_order_charges_reachable()), as the checkout showed it. The
    // recipient that gives up the minor units is the last one whose cost
    // covers them; its cost is lowered when the order is placed (below), so
    // the order's pages read what was charged.
    if (($shipping > 0) && pg_order_charges_settle_rates()) {
        $settled = pg_order_charges_reachable($charged_lines, $discount, array('shipping' => $shipping), $money_step, $include_tax);

        if ($settled['shipping'] < $shipping) {
            foreach (array_reverse($shipping_costs, true) as $ship_to_id => $ship_to_cost) {
                if (!$ship_to_cost['untaxed'] && ($ship_to_cost['cost'] >= $shipping - $settled['shipping'])) {
                    $shipping_costs[$ship_to_id]['cost'] -= $shipping - $settled['shipping'];
                    $shipping = $settled['shipping'];
                    break;
                }
            }
        }
    }

    $total = $subtotal - $discount + pg_order_tax_added($include_tax, $tax) + $shipping;

    $gift_card_discount = 0;

    // If the total is greater than 0 then set gift card discount: store
    // credit and plain cards together pay at most the part of the total that
    // is not gift card lines, so no applied card ever buys a new gift card
    // (pg_gift_card_applied_discount()).
    if ($total > 0) {
        pg_widget_load('cart');
        $gift_card_discount = pg_gift_card_applied_discount($total, pg_gift_card_lines_part($charged_lines, $discount, $money_step, $include_tax),
            $credit_balance, $gift_card_balance - $credit_balance, $money_step)['discount'];
    }
    
    // update the total to include the gift card discount
    $total = $total - $gift_card_discount;

    // Store the total without the surcharge that we might add below.
    // We use this further below in the affiliate area,
    // when determining the percent of the gift card discount to the total.
    $total_without_surcharge = $total;

    $surcharge = 0;
    
    // if the total is greater than 0, then a non-recurring transaction is required
    if ($total > 0) {
        $nonrecurring_transaction = TRUE;

        // If a credit card surcharge is enabled and the credit card payment method
        // was selected, then calculate surcharge and add it to total: the
        // exact product rounded half away from zero, the same figure on every
        // PHP version (pg_percent_of()).
        if (
            (ECOMMERCE_SURCHARGE_PERCENTAGE > 0)
            && ($liveform->get_field_value('payment_method') == 'Credit/Debit Card')
        ) {
            $surcharge = pg_round_to_step(pg_percent_of($total, ECOMMERCE_SURCHARGE_PERCENTAGE), $money_step);

            // Like the shipping, a minor unit lower where it would leave a
            // rate's total no amount reaches (pg_order_charges_reachable()).
            if (pg_order_charges_settle_rates()) {
                $surcharge = pg_order_charges_reachable($charged_lines, $discount, array('shipping' => $shipping, 'surcharge' => (int) $surcharge), $money_step, $include_tax)['surcharge'];
            }

            $total = $total + $surcharge;
        }
        
    // else the total is not greater than 0, so a non-recurring transaction is not required
    } else {
        $nonrecurring_transaction = FALSE;
    }

    // PayPal is asked only about an amount due today: with nothing due there
    // is no payment a PayPal Express return could belong to.
    if (($_GET['mode'] ?? '') === 'paypal_express_checkout_return') {
        pg_payment_return_gate($type_value, $_GET['mode'], $nonrecurring_transaction == TRUE);

        // What is paid is the cart the payment was started for.
        $express_refusal = pg_payment_express_refusal($recurring_transaction == TRUE, $total, $_GET['token'] ?? '', $_SESSION['ecommerce'] ?? null);

        if ($express_refusal !== '') {
            log_activity(pg_log_lang(array('string' => 'A PayPal Express Checkout return for order (id: {var:1}) was not charged: the cart is not the one the payment was started for.', 'vars' => array((int) ($_SESSION['ecommerce']['order_id'] ?? 0)))));
            $liveform->mark_error('paypal_express_checkout', h($express_refusal));
            pg_stock_hold_release((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
            exit();
        }
    }

    // get various properties for previous express order or order preview page
    // we just need the terms page name in the block below, however we will go ahead and get other values
    // that we will use later in the code, in order to minimize database queries
    $query = pg_order_checkout_page_sql($type_value);
    $result = db_q($query, array((string) $settings_page_id)) or output_error('Query failed.');
    // No row when no page of this type serves the order: none of its settings then.
    $row = mysqli_fetch_assoc($result) ?: array();
    
    $terms_page_name = $row['page_name'] ?? '';
    $offline_payment_always_allowed = pg_checkout_page_offline_always($type_value, (int) $settings_page_id, $row['offline_payment_always_allowed'] ?? 0);
    $auto_registration = $row['auto_registration'] ?? '';
    $pre_save_hook_code = $row['pre_save_hook_code'] ?? '';
    $post_save_hook_code = $row['post_save_hook_code'] ?? '';
    $order_receipt_email = $row['order_receipt_email'] ?? '';
    $order_receipt_email_subject = $row['order_receipt_email_subject'] ?? '';
    $order_receipt_email_format = $row['order_receipt_email_format'] ?? '';
    $order_receipt_email_header = $row['order_receipt_email_header'] ?? '';
    $order_receipt_email_footer = $row['order_receipt_email_footer'] ?? '';
    $order_receipt_email_page_id = $row['order_receipt_email_page_id'] ?? '';
    $next_page_id = $row['next_page_id'] ?? '';
    
    // The order preview layouts shipped with the turkish_default install seed post the
    // translated label of the offline payment option as the field value instead of the
    // canonical name. Normalize it before validation so that the allow-list below, the
    // payment method switches and the stored orders.payment_method all see the canonical
    // value. Whether offline payment is actually offered is still decided by the allow-list.
    // The compared string is the UTF-8 byte sequence of the Turkish label "Cevrimdisi Odeme"
    // (with the Turkish characters), written as escapes to keep this file ASCII-only.
    if ($liveform->get_field_value('payment_method') === "\xc3\x87evrimd\xc4\xb1\xc5\x9f\xc4\xb1 \xc3\x96deme") {
        $liveform->assign_field_value('payment_method', 'Offline Payment');
    }

    // "Put it on my account" (ERP, config.erp_open_account_payment) posts
    // 'On Account'. orders.payment_method has no value of its own for it, so
    // from here on the order is an offline payment; whether it may go on the
    // account is decided with the other payment checks below, which set
    // $erp_on_account, and orders.erp_on_account records it.
    $erp_on_account_requested = ($liveform->get_field_value('payment_method') === 'On Account');
    $erp_on_account = false;

    if ($erp_on_account_requested) {
        $liveform->assign_field_value('payment_method', 'Offline Payment');
    }

    // A card typed into the payment service's own fields (Stripe's Payment
    // Element) never reaches this site: the form posts the service's token,
    // which the driver checks, and there are no card inputs to validate.
    $payment_hosted_card_driver = pg_payment_hosted_card_driver(ECOMMERCE_PAYMENT_GATEWAY);

    // if the mode is not a payment service's return, then validate the rest of the fields
    if (!pg_payment_is_return_mode($_GET['mode'] ?? '')) {
        // if a nonrecurring transaction or recurring transaction is required, then require a payment method
        if (($nonrecurring_transaction == TRUE) || ($recurring_transaction == TRUE)) {
            $liveform->validate_required_field('payment_method', lang('A payment method is required.'));

            // Legacy checkout layouts post the translated label as the value, so a
            // value that matches the translation of a known method is mapped back
            // to its constant before anything downstream reads it. Anything else
            // is refused here: orders.payment_method is an ENUM and the connection
            // runs without strict mode, so an unknown value would be stored as ''
            // and the order would be saved with no payment method at all.
            if ($liveform->check_field_error('payment_method') == FALSE) {
                $known_payment_methods = pg_payment_method_values();
                $posted_payment_method = trim((string) $liveform->get_field_value('payment_method'));

                if (in_array($posted_payment_method, $known_payment_methods, true) == FALSE) {
                    $matched_payment_method = '';

                    foreach ($known_payment_methods as $known_payment_method) {
                        if (mb_strtolower($posted_payment_method, 'UTF-8') == mb_strtolower(trim((string) lang($known_payment_method)), 'UTF-8')) {
                            $matched_payment_method = $known_payment_method;
                            break;
                        }
                    }

                    if ($matched_payment_method != '') {
                        $liveform->assign_field_value('payment_method', $matched_payment_method);
                    } else {
                        $liveform->mark_error('payment_method', lang('Please select a payment method.'));
                    }
                }
            }

            // If there is not already an error for the payment method field, then require the
            // selected payment method to be one that is offered for this order. This is an
            // allow-list on purpose: an unknown value would fall through the payment switches
            // further below and complete the order without a charge.
            if ($liveform->check_field_error('payment_method') == FALSE) {
                $allowed_payment_methods = pg_payment_checkout_methods(array(
                    'recurring'       => ($recurring_transaction == TRUE),
                    'offline_allowed' => pg_offline_payment_offered($offline_payment_always_allowed, $offline_payment_allowed),
                ));

                // An order goes on the account only for a member who has one
                // to put it on (pg_erp_open_account()) and only while the
                // account's credit limit still covers it; the offline payment
                // settings above are not asked. A subscription is charged
                // again and again, so it never goes on account.
                if ($erp_on_account_requested) {
                    $erp_on_account_refusal = ($recurring_transaction == TRUE)
                        ? lang('The selected payment method is not available.')
                        : pg_erp_open_account_refusal($total, (int) ($_SESSION['ecommerce']['order_id'] ?? 0));

                    if ($erp_on_account_refusal === '') {
                        $erp_on_account = true;
                    } else {
                        $liveform->mark_error('payment_method', $erp_on_account_refusal);
                    }

                } elseif (in_array($liveform->get_field_value('payment_method'), $allowed_payment_methods, TRUE) == FALSE) {
                    $liveform->mark_error('payment_method', lang('The selected payment method is not available.'));
                }
            }

            // On a driver that runs subscriptions itself and cannot save a
            // card without a payment, an order that charges nothing today and
            // whose recurring lines all start later would leave them no card.
            if ($liveform->check_field_error('payment_method') == FALSE) {
                $later_start_driver = pg_payment_order_driver((string) $liveform->get_field_value('payment_method'), (string) ECOMMERCE_PAYMENT_GATEWAY);

                if (
                    ($later_start_driver !== '')
                    && pg_subscription_checkout_starts_later_only($products, pg_payment_recurring_mode($later_start_driver), ($nonrecurring_transaction == TRUE), date('Y-m-d'),
                        pg_payment_can($later_start_driver, 'save_card'))
                ) {
                    $liveform->mark_error('payment_method', lang('Nothing is charged today, so your card cannot be saved for the subscription. Please choose today as the start date.'));
                }
            }
            
            // if there is not already an error for the payment method field and the credit/debit card payment method was selected, then validate credit/debit card fields
            if (
                ($liveform->check_field_error('payment_method') == FALSE)
                && ($liveform->get_field_value('payment_method') == 'Credit/Debit Card')
                && ($payment_hosted_card_driver === '')
            ) {
                
                $liveform->validate_required_field('card_number', lang('Card Number is required.'));

                // With no payment gateway the number is kept on the order for
                // manual processing, and only ever encrypted: without the key
                // or openssl the card is refused instead of stored in clear.
                if (
                    !$liveform->check_field_error('card_number')
                    && (ECOMMERCE_PAYMENT_GATEWAY == '') && !credit_card_encryption_is_available()
                ) {
                    $liveform->mark_error('card_number', lang('Card payments cannot be accepted right now. Please choose another payment method.'));
                }

                // If there was a single expiration field (new way) then require that field.
                if ($liveform->field_in_session('expiration')) {

                    $expiration_single = true;
                    $liveform->validate_required_field('expiration', lang('Expiration is required.'));

                // Otherwise there must be two expiration fields (old way), so require both fields.
                } else {

                    $expiration_single = false;
                    $liveform->validate_required_field('expiration_month', lang('Expiration Month is required.'));
                    $liveform->validate_required_field('expiration_year', lang('Expiration Year is required.'));
                }

                // If there was a cardholder field then require it.
                if ($liveform->field_in_session('cardholder')) {
                    $liveform->validate_required_field('cardholder', lang('Cardholder is required.'));
                }

                // If there was a security code field then require it.
                if ($liveform->field_in_session('card_verification_number')) {
                    $liveform->validate_required_field('card_verification_number', lang('Security Code is required.'));
                }
                // If there is not already an error for the card number field validate card number
                if (!$liveform->check_field_error('card_number')) {
                
                    // remove non-numeric characters from credit card number
                    $card_number = preg_replace('/[^0-9]/', '', $liveform->get_field_value('card_number'));
                
                    $card_number_prefix4  = mb_substr($card_number, 0, 4);
                    $card_number_prefix6  = mb_substr($card_number, 0, 6);
                    $card_number_prefix2  = mb_substr($card_number, 0, 2);
                    $card_number_length   = mb_strlen($card_number);
                
                    $card_type = '';
                
                    if (
                        ECOMMERCE_AMERICAN_EXPRESS and ($card_number_length == 15) &&
                        ((($card_number_prefix4 >= 3400) && ($card_number_prefix4 <= 3499)) ||
                         (($card_number_prefix4 >= 3700) && ($card_number_prefix4 <= 3799)))
                    ) {
                        $card_type = 'American Express';
                    
                    } else if (
                        ECOMMERCE_DINERS_CLUB and ($card_number_length == 14) &&
                        ((($card_number_prefix4 >= 3000) && ($card_number_prefix4 <= 3059)) ||
                         (($card_number_prefix4 >= 3600) && ($card_number_prefix4 <= 3699)) ||
                         (($card_number_prefix4 >= 3800) && ($card_number_prefix4 <= 3889)))
                    ) {
                        $card_type = 'Diners Club';
                    
                    } else if (
                        ECOMMERCE_DISCOVER_CARD and ($card_number_length == 16) &&
                        (
                            mb_substr($card_number, 0, 4) == 6011 ||
                            mb_substr($card_number, 0, 2) == 65 ||
                            (mb_substr($card_number, 0, 3) >= 644 && mb_substr($card_number, 0, 3) <= 649) ||
                            (mb_substr($card_number, 0, 6) >= 622126 && mb_substr($card_number, 0, 6) <= 622925)
                        )
                    ) {
                        $card_type = 'Discover Card';
                    
                    } else if (
                        ECOMMERCE_MASTERCARD and ($card_number_length == 16) &&
                        (
                            ($card_number_prefix4 >= 5100 && $card_number_prefix4 <= 5599) ||
                            ($card_number_prefix4 >= 2221 && $card_number_prefix4 <= 2720)
                        )
                    ) {
                        $card_type = 'MasterCard';
                    
                    } else if (
                        ECOMMERCE_VISA and
                        (($card_number_length == 13) || ($card_number_length == 16) || ($card_number_length == 19)) &&
                        ($card_number_prefix4 >= 4000) && ($card_number_prefix4 <= 4999)
                    ) {
                        $card_type = 'Visa';
                    
                    } else if (
                        ECOMMERCE_TROY and ($card_number_length == 16) &&
                        (
                            $card_number_prefix6 == 657366 ||
                            $card_number_prefix6 == 657998 ||
                            ($card_number_prefix6 >= 979200 && $card_number_prefix6 <= 979299)
                        ) &&
                        (ECOMMERCE_PAYMENT_GATEWAY == 'Iyzipay' || ECOMMERCE_PAYMENT_GATEWAY == '')
                    ) {
                        $card_type = 'Troy';
                    }

                
                    // Assume that card number is not valid, until we find out otherwise.
                    $valid_credit_card = false;
                
                    // If the credit card number is valid so far, perform mod10 check.
                    if ($card_type) {
                    
                        $checksum = 0;
                    
                        // add even digits in even length strings or odd digits in odd length strings.
                        for ($location = 1 - ($card_number_length % 2); $location < $card_number_length; $location += 2) {
                            $checksum += mb_substr($card_number, $location, 1);
                        }
                    
                        // analyze odd digits in even length strings or even digits in odd length strings.
                        for ($location = ($card_number_length % 2); $location < $card_number_length; $location += 2) {
                            $digit = mb_substr($card_number, $location, 1) * 2;
                            if ($digit < 10) {
                                $checksum += $digit;
                            } else {
                                $checksum += $digit - 9;
                            }
                        }
                    
                        // if checksum is divisible by 10 then credit card number is valid
                        if ($checksum % 10 == 0) {
                            $valid_credit_card = true;
                        }
                    }
                
                    // If the credit card number is not valid, mark error.
                    if (!$valid_credit_card) {
                        $liveform->mark_error('card_number', lang('The credit/debit card number is invalid. Please check that you have entered the number correctly. If the number is correct, then we might not support that type of card, so please try a different card.'));
                    }
                }

                // If there is not already an error for the expiration, then get values.
                if (
                    !$liveform->check_field_error('expiration')
                    and !$liveform->check_field_error('expiration_month')
                    and !$liveform->check_field_error('expiration_year')
                ) {

                    // If there was a single expiration field (new way) then get month and year.
                    if ($expiration_single) {

                        list($expiration_month, $expiration_year) = pg_card_expiration_split($liveform->get('expiration'));

                        if (!$expiration_month or !$expiration_year) {

                            $liveform->mark_error('expiration', lang('The expiration is not valid.'));

                        } else {

                            // If the month has 1 digit, then convert to 2.
                            if (mb_strlen($expiration_month) == 1) {
                                $expiration_month = '0' . $expiration_month;
                            }

                            // If the year has 2 digits, then convert to 4.
                            if (mb_strlen($expiration_year) == 2) {
                                $expiration_year = '20' . $expiration_year;
                            }
                        }

                    // Otherwise there must be two expiration fields (old way).
                    } else {
                        $expiration_month = $liveform->get('expiration_month');
                        $expiration_year = $liveform->get('expiration_year');
                    }
                }

                // If there is not already an error for the expiration, then check if expiration is
                // in the past, or too far in the future.
                if (
                    !$liveform->check_field_error('expiration')
                    and !$liveform->check_field_error('expiration_month')
                    and !$liveform->check_field_error('expiration_year')
                ) {

                    $current_year = date('Y');
                    $current_month = date('m');

                    // If the expiration is in the past, then add error.
                    if (
                        $expiration_year < $current_year
                        or ($expiration_year == $current_year and $expiration_month < $current_month)
                    ) {

                        $message = lang('The expiration date has passed.');

                        // If there was a single expiration field (new way).
                        if ($expiration_single) {
                            $liveform->mark_error('expiration', $message);

                        // Otherwise there must be two expiration fields (old way).
                        } else {
                            $liveform->mark_error('expiration_month', $message);
                            $liveform->mark_error('expiration_year', '');
                        }

                    // Otherwise if the expiration is too far in the future, then add error.
                    } else if ($expiration_year > ($current_year + 20)) {

                        $message = lang(array('string'=>'Sorry, the expiration year ({var:1}) is too far in the future. Please check that you have entered the correct year. We allow a maximum of 20 years in the future.','vars'=>array(h($expiration_year))));
                        // If there was a single expiration field (new way).
                        if ($expiration_single) {
                            $liveform->mark_error('expiration', $message);

                        // Otherwise there must be two expiration fields (old way).
                        } else {
                            $liveform->mark_error('expiration_year', $message);
                        }
                    }
                }
            }
        }

        // The terms checkbox is required when the page has a terms page and
        // drew the control: a layout without it cannot refuse every order.
        // The designer's express order widget names its box agree_terms.
        if (pg_checkout_terms_required($terms_page_name, $page_id, $_SESSION['ecommerce'] ?? null)
            && !pg_checkout_terms_agreed($liveform->get_field_value('terms'), $liveform->get_field_value('agree_terms'))) {
            $liveform->mark_error('terms', lang('Agreement to the terms and conditions is required.'));
        }

        // The pre-information form and the distance sales contract are each
        // accepted when the store asks for them (pg_legal_documents_inject()
        // draws their checkboxes on every checkout).
        if (pg_legal_documents_enabled()) {
            // Ticked by the rule the kept acceptance reads: a posted '0'
            // passes a required-field check but accepts nothing.
            foreach (pg_legal_document_types() as $legal_type => $legal_label) {
                if (!pg_legal_document_ticked($liveform->get_field_value('legal_' . $legal_type))) {
                    $liveform->mark_error('legal_' . $legal_type, lang(array('string' => '{var:1} must be accepted.', 'vars' => array($legal_label))));
                }
            }
        }
        
        // we are done with the validation of fields now
    }

    // Loop through the order items in order to determine if we need to remove order items
    // for products that have been deleted or disabled.  We have to have a special area to
    // do this here because this function does not run the update_order_item_prices() function,
    // which takes care of removing order items in other areas of the system.  In the future,
    // we might need to decide if we should just run update_order_item_prices() here also.
    // Not on a payment's return: the payment may already be taken, and an order whose line went
    // here was completed neither by the return nor by the payment service's own message, whose
    // lines have to sum to what was paid. The order is completed as it was submitted.
    $payment_returned = pg_payment_is_return_mode($_GET['mode'] ?? '');
    foreach ($payment_returned ? array() : $products as $product) {
        // If the product for this order item has been deleted or is disabled
        // then remove order item and add error.
        if (
            ($product['id'] == '')
            || ($product['enabled'] == 0)
        ) {
            remove_order_item($product['order_item_id']);

            // prepare product description for notice
            $product_description = '';
            
            // if there is a name, then add it to the description
            if ($product['product_name'] != '') {
                $product_description .= $product['product_name'];
            }
            
            // if there is a short description, then add it to the description
            if ($product['short_description'] != '') {
                // if the description is not blank, then add separator
                if ($product_description != '') {
                    $product_description .= ' - ';
                }
                
                $product_description .= $product['short_description'];
            }
            
            // if the description is blank, then set default description
            if ($product_description == '') {
                $product_description = lang('an item');
            }
            ;


            $liveform->add_notice(lang(array('string'=>'We are sorry, {var:1} has been removed from your order because it is not currently available.','vars'=>array(h($product_description)))));
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    // A page left open while the shop moved to another base currency: the cart is priced again
    // and the customer sees the new amounts before a payment is asked. The server decides, from
    // the base the cart was last priced in, never from the total the page posts.
    if (!$payment_returned && pg_base_move_cart_confirm((int) ($_SESSION['ecommerce']['order_id'] ?? 0))) {
        $liveform->add_notice(lang('The shop\'s currency has changed, so the amounts of your order were updated. Please review the new total and submit the order again.'));
    }

    // The same for a page left open while the shop turned "Prices include tax": the total moved, a
    // lower one too, which the check of the total below lets pass.
    foreach ($payment_returned ? array() : pg_cart_tax_rule_notices((int) ($_SESSION['ecommerce']['order_id'] ?? 0)) as $tax_rule_notice) {
        $liveform->add_notice($tax_rule_notice);
    }

    // Check min and max quantity requirements for products.
    if (!$payment_returned) {
        check_quantity($liveform);
    }

    // A gift card line over its unit limit (a cart filled before the limit)
    // would be charged for cards it never issues: the order waits until the
    // quantity is lowered.
    if (pg_order_gift_card_lines_over_limit($_SESSION['ecommerce']['order_id'] ?? '') > 0) {
        $liveform->mark_error('', pg_gift_card_line_quantity_error());
    }
    
    // Check that every line is still in stock and that the dates of its events still have places.
    // Not on a payment's return: a line taken off or lowered here would leave the order paid and
    // never placed. What the stock or a date no longer covers is told to the team when the order
    // is completed (pg_stock_oversold_warn()).
    if (!$payment_returned) {
        check_inventory($liveform);
        check_reservations($liveform);
    }

    if (!$payment_returned) {
        // A cart filled before the limit of one product form a piece: the order waits until the
        // buyer lowers the quantity, so what was typed for each piece stays. Asked last, as a
        // smaller maximum or stock has lowered the line above.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
        foreach (pg_product_form_lines_over_limit($_SESSION['ecommerce']['order_id'] ?? '') as $over_line_id => $over_line_error) {
            $liveform->mark_error('quantity[' . $over_line_id . ']', h($over_line_error));
        }

        // A line, or a part of its set, without a required answer of its product form: one put into
        // the cart since the cart's Checkout asked, a cart that came back, a field made required or a
        // part put into the set since. The answers of a part taken out of the set go first.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
        pg_bundle_part_answers_gone_drop($_SESSION['ecommerce']['order_id'] ?? 0);
        foreach (pg_product_form_missing_told($_SESSION['ecommerce']['order_id'] ?? 0) as $form_field_name => $form_field_error) {
            if (!$liveform->check_field_error($form_field_name)) {
                $liveform->mark_error($form_field_name, $form_field_error);
            }
        }
    }
    
    // loop through all order items in order to determine if all required products are in order;
    // a line the checks above took off requires nothing
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');
    $lines_in_order = array_map('intval', (array) db_values("SELECT id FROM order_items WHERE order_id = '" . (int) ($_SESSION['ecommerce']['order_id'] ?? 0) . "'" . pg_order_item_active_sql()));
    foreach ($payment_returned ? array() : $products as $product) {
        if (!in_array((int) $product['order_item_id'], $lines_in_order, true)) {
            continue;
        }
        // if product has a required product, then make sure required product is in cart
        if ($product['required_product']) {
            // find out if required product is in cart
            $query =
                "SELECT id
                FROM order_items
                WHERE
                    (order_id = ?)" . pg_order_item_active_sql() . "
                    AND (product_id = ?)";
            $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $product['required_product'])) or output_error('Query failed.');

            // if required product is not in cart, add product to cart and add notice, so user knows that required product was added to cart
            if (mysqli_num_rows($result) == 0) {
                // get information about required product
                $query = "SELECT name, short_description FROM products WHERE id = ?";
                $result = db_q($query, array((string) $product['required_product'])) or output_error('Query failed.');
                $required_product = (array) mysqli_fetch_assoc($result);

                // add required product to cart; one that cannot be bought now
                // holds the order, which was sent back for ever with the
                // notice that it had been added
                if (!pg_required_product_add($product['required_product'], $product['order_item_id'])) {
                    $liveform->mark_error('required_product', pg_required_product_error(($product['short_description'] != '') ? $product['short_description'] : $product['product_name']));
                    continue;
                }

                $liveform->add_notice(pg_required_product_notice($product, $required_product));
            }
        }
    }
    
    /* begin: check that there are no free order items alone in a ship to */
    
    // products.short_description is the name the shopper sees; order_items.product_name
    // carries the item code, which means nothing to them in a warning.
    foreach (pg_cart_free_lines_alone($_SESSION['ecommerce']['order_id'] ?? '') as $free_line) {
        // a recipient that collects the goods has no carriage to pay
        if (pg_stock_pickup_free_lines_alone($free_line['ship_to_id'])) {
            continue;
        }
        $liveform->mark_error('free_order_item_error', lang(array('string' => '{var:1} is a free item that you have requested to ship with no non-free items. Free items must be shipped with at least one non-free item. You may update your order so that the item is shipped with at least one non-free item or you may remove the item.', 'vars' => array(h($free_line['short_description'] != '' ? $free_line['short_description'] : $free_line['product_name'])))));
        break;
    }

    /* end: check that there are no free order items alone in a ship to */
    
    // If this is not a PayPal return and there is not already an error or notice and the total is
    // greater than the total that was last displayed to the user, then we need to show the correct
    // total to the user before the order is submitted, so add error.  We don't want to charge the
    // customer a greater amount than they saw.  We have to do this in case gift card balances have
    // changed or tax has changed (e.g. after billing info is submitted on express order screen).
    // If the new total is less than the old total, then we just allow the order to be submitted,
    // because the customer won't care that they are being charged less.  We use round() to resolve
    // any floating point issues with the total.  We use @ to suppress any warnings in PHP 7.1+.
    
    // Installment surcharges (Iyzipay): when the visitor picks an installment
    // plan, the gateway adds a per-plan fee BEFORE the actual capture. The
    // express-order JS updates the visible total + hidden total_with_surcharge
    // to reflect that fee — but if a stale form roundtrip drops the JS-side
    // update, the comparison below would reject a legit order ("total
    // changed" while the only delta is the installment surcharge the visitor
    // explicitly opted into). We allow the discrepancy when:
    //   • visitor selected installment >= 2 (their choice → server fee OK)
    //   • payment_method is the one that does installments (Credit/Debit Card)
    //   • the gateway is Iyzipay (only installment-charging path today)
    // The iyzico driver (pg_payment_iyzico_authorize_with()) works the fee
    // out itself from this server-side total and iyzico's installmentPrice
    // for the card, never from the total the form posted, so nothing is lost
    // by bypassing this preliminary check.
    $_pg_inst_chosen = (int)$liveform->get_field_value('installment');
    $_pg_inst_method = (string)$liveform->get_field_value('payment_method');
    $_pg_skip_total_check =
           $_pg_inst_chosen >= 2
        && $_pg_inst_method === 'Credit/Debit Card'
        && defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY === 'Iyzipay';

    if( !pg_payment_is_return_mode($_GET['mode'] ?? '')
        and ($liveform->check_form_errors() == FALSE)
        and ($liveform->check_form_notices() == FALSE)
        and !$_pg_skip_total_check
        and
        (
            (
                ($surcharge == 0)
                and (round($total) > round(@($liveform->get('total') * 100)))
            )
            or
            (
                ($surcharge > 0)
                and (round($total) > round(@($liveform->get('total_with_surcharge') * 100)))
            )
        )
    ) {
        $liveform->mark_error('total', lang('Sorry, the order was not accepted, because the total has changed. Can you please review the new total and submit the order again? This might happen if a cost has changed since you last reviewed the order.'));

        if ($surcharge == 0) {
            $old_total = $liveform->get('total');
        } else {
            $old_total = $liveform->get('total_with_surcharge');
        }
        log_activity(pg_log_lang(array(
            'string' => 'Order (id: {var:1}, reference code: {var:2}) was not accepted because the new total ({var:3}) was greater than the old total ({var:4}) that the customer saw. The customer was asked to review the new total and submit the order again. This might be normal, if, for example, the customer stayed on the page for a long time before submitting the order, because a cost might have changed during that time period. Or, it might be normal if you are using an express order page with tax enabled, because the customer\'s tax is not known until an address is supplied. However, if this issue happens often, then it might indicate an issue that needs to be addressed.',
            'vars' => array(($_SESSION['ecommerce']['order_id'] ?? ''), $reference_code, pg_order_log_money($total), pg_order_log_money((float) str_replace(',', '', (string) $old_total) * 100))
        )));

    }

    // A signed-in customer's contact groups may set a minimum order value
    // (includes/fn/minimum_order.php): the goods in the cart's minor units.
    // A payment's return is not refused here: the cart was checked when it
    // was sent to the payment and the payment may already be taken.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');
    $minimum_order = pg_minimum_order_check(pg_minimum_order_customer(), (int) round((float) get_order_subtotal()), 1.0);

    if (!$minimum_order['ok'] && !pg_payment_is_return_mode($_GET['mode'] ?? '')) {
        $liveform->mark_error('minimum_order', $minimum_order['message']);
        log_activity(pg_log_lang(array(
            'string' => 'Order (id: {var:1}) was not accepted because it is below the minimum order value of the customer\'s contact group ({var:2}).',
            'vars' => array(($_SESSION['ecommerce']['order_id'] ?? ''), pg_order_log_money($minimum_order['minimum'])),
        )));
    }

    // If hooks are enabled and there is pre-save hook code, then run it.
    if ((defined('PHP_REGIONS') and PHP_REGIONS) && ($pre_save_hook_code != '')) {
        // The site's own code may change anything a page shows.
        pg_page_cache_mark_dirty();
        eval(prepare_for_eval($pre_save_hook_code));
    }

    // The offers the order uses are asked again before the payment: the cart
    // worked their discount out earlier, and an offer may have ended or
    // reached its usage limit since. The limited ones stay locked until the
    // request ends, so a second checkout using the last use waits for this
    // one and then finds the limit reached. A payment's return is not asked
    // again: the payment may already be taken.
    if (!pg_payment_is_return_mode($_GET['mode'] ?? '')) {
        $offer_use = pg_order_offer_use_check((int) ($_SESSION['ecommerce']['order_id'] ?? 0));

        if ($offer_use == 'changed') {
            $liveform->add_notice(lang('An offer on your order has ended or reached its usage limit, so it was removed and the total has changed. Please review the new total and submit the order again.'));
        } elseif ($offer_use == 'busy') {
            $liveform->add_notice(lang('Another order is using the same offer right now. Please submit the order again in a moment.'));
        }

        // A product whose maximum counts the customer's earlier orders: the
        // billing address is known here, so a guest's are counted too. An
        // order of the same customer placed at this moment is waited for.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');
        $customer_quantity = pg_customer_quantity_check_order((int) ($_SESSION['ecommerce']['order_id'] ?? 0));

        foreach ($customer_quantity['over'] as $index => $over) {
            $liveform->mark_error('customer_quantity_' . $index, h($over['sentence'] . ' ' . lang('Please lower the quantity or take the product out of your order.')));
        }

        if ($customer_quantity['state'] == 'busy') {
            $liveform->mark_error('customer_quantity', lang('Another order of the same customer is being completed right now. Please submit the order again in a moment.'));
        }
    }

    // A cash-on-delivery order is placed only with the code texted to its
    // billing phone number (the SMS Messages card's cod_code event). Checked
    // last, once nothing else stops the order, so a right code is not used
    // up by a submit that comes back for another reason (the stock hold
    // below gives it back); a code sent to another number than the order's
    // reads as expired.
    $sms_code_posted = (isset($_POST['sms_code']) && is_string($_POST['sms_code'])) ? $_POST['sms_code'] : '';
    $liveform->assign_field_value('sms_code', '');
    $sms_code_kept = $_SESSION['software']['sms_code']['cod'] ?? null;
    $sms_code_refusal = null;

    if (
        !pg_payment_is_return_mode($_GET['mode'] ?? '')
        && (($nonrecurring_transaction == TRUE) || ($recurring_transaction == TRUE))
        && ($liveform->check_form_errors() == FALSE)
        && ($liveform->check_form_notices() == FALSE)
        && pg_sms_cod_applies($liveform->get_field_value('payment_method'), $erp_on_account_requested, pg_sms_code_on('cod'), pg_order_hands_over((int) ($_SESSION['ecommerce']['order_id'] ?? 0)))
    ) {
        $sms_code_refusal = pg_sms_code_verify('cod', 'order:' . (int) ($_SESSION['ecommerce']['order_id'] ?? 0), (string) $billing_phone_number, $sms_code_posted, (string) $billing_country);

        if ($sms_code_refusal !== '') {
            $liveform->mark_error(($sms_code_refusal === 'number') ? 'billing_phone_number' : 'sms_code', pg_sms_code_sentence($sms_code_refusal));
        }
    }
    
    // if an error or notice exists, then send user back to previous screen
    if (($liveform->check_form_errors() == TRUE) || ($liveform->check_form_notices() == TRUE)) {
        // The checks above may have taken a line off or changed a quantity.
        // The order preview page does not price the cart, so without this the
        // order discount and the gifts worked out for the old cart stayed on
        // what was left of it.
        if (($liveform->check_form_notices() == TRUE) && !pg_payment_is_return_mode($_GET['mode'] ?? '')) {
            update_order_item_prices();
            apply_offers_to_cart();
        }

        foreach ($vat_notices ?? array() as $vat_notice) {
            $liveform->add_notice($vat_notice);
        }

        // A hold left by an earlier submit (the visitor came back from the
        // bank's page) or kept for a payment that came back refused is freed.
        pg_stock_hold_release((int) ($_SESSION['ecommerce']['order_id'] ?? 0));

        // The checkout comes back with "Put it on my account" still chosen.
        if ($erp_on_account_requested) {
            $liveform->assign_field_value('payment_method', 'On Account');
        }

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
        exit();
    }
    
    // Every check has passed: the units the order needs are held for a few
    // minutes before the payment is asked for (includes/fn/stock_holds.php),
    // so another checkout cannot pay for the same last unit meanwhile. Each
    // product is locked only for the read and the write of its row. When the
    // units are not free (another checkout holds them, or a lock was not got
    // in time), nothing is charged: the check cuts or removes the line with
    // its notice and the visitor is sent back. A payment's return is not held
    // again: the payment may already be taken, and one that outlived its
    // hold completes as before and is flagged as sold beyond the stock.
    $stock_hold_order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if (!pg_payment_is_return_mode($_GET['mode'] ?? '')) {
        $stock_hold = pg_stock_hold_place($stock_hold_order_id);

        if (!$stock_hold['placed']) {
            check_inventory($liveform);
            update_order_item_prices();
            apply_offers_to_cart();

            // The order was not placed: a right code it used stays good for
            // the submit after this one.
            if ($sms_code_refusal === '') {
                $_SESSION['software']['sms_code']['cod'] = $sms_code_kept;
            }

            if ($liveform->check_form_notices() == FALSE) {
                $liveform->add_notice(lang('We\'re sorry, the availability of an item in your order could not be confirmed. Please review your order and submit it again.'));
            }

            log_activity(pg_log_lang(array(
                'string' => 'Order (id: {var:1}) was sent back before payment because the stock of product {var:2} could not be held for it.',
                'vars' => array($stock_hold_order_id, (int) $stock_hold['product_id']),
            )));

            if ($erp_on_account_requested) {
                $liveform->assign_field_value('payment_method', 'On Account');
            }

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
            exit();
        }
    }

    // An order that charges nothing, today or later, keeps no payment method: one
    // chosen before an offer code or a gift card took the total to 0 named a
    // payment nobody makes. A payment service's return keeps its method.
    if (!pg_payment_is_return_mode($_GET['mode'] ?? '')) {
        $liveform->assign_field_value('payment_method', pg_order_payment_method_shown(array('total' => $total, 'payment_method' => $liveform->get_field_value('payment_method')), $recurring_transaction));
    }

    // if a nonrecurring transaction or recurring transaction is required, then prepare for communication with payment service differently based on selected payment method
    if (($nonrecurring_transaction == TRUE) || ($recurring_transaction == TRUE)) {
        switch ($liveform->get_field_value('payment_method')) {
            // is credit/debit card payment method was selected, process transaction through a payment gateway if one is selected
            case 'Credit/Debit Card':
                // A driver's return is finished by that driver, whichever
                // gateway the store has now.
                switch (($payment_return_method !== '') ? '' : ECOMMERCE_PAYMENT_GATEWAY) {
                    case 'Authorize.Net':
                        // if cURL is not installed, then prepare error and send user back to previous screen
                        if (function_exists('curl_init') == false) {
                            $liveform->mark_error('payment_gateway', lang('This website cannot communicate with the payment gateway. The administrator of this website should install cURL.'));
                        
                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                    
                        break;
                    
                    case 'ClearCommerce':
                        // if cURL is not installed, then prepare error and send user back to previous screen
                        if (function_exists('curl_init') == false) {
                            $liveform->mark_error('payment_gateway', lang('This website cannot communicate with the payment gateway. The administrator of this website should install cURL.'));
                        
                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        if (ECOMMERCE_PAYMENT_GATEWAY_MODE == 'test') {
                            $clearcommerce_mode = 'Y';
                            $payment_gateway_host = 'https://test5x.clearcommerce.com:11500';
                        } else {
                            $clearcommerce_mode = 'P';
                            $payment_gateway_host = 'https://xmlic.payfuse.com';
                        }
                        
                        // if transaction type is set to Authorize, then prepare type to send
                        if (ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE == 'Authorize') {
                            $clearcommerce_type = 'PreAuth';
                            
                        // else transaction type is Authorize & Capture, so prepare type to send
                        } else {
                            $clearcommerce_type = 'Auth';
                        }

                        // Prepare ClearCommerce currency code.
                        switch (BASE_CURRENCY_CODE) {
                            default:
                            case 'USD':
                                $clearcommerce_currency_code = '840';
                                break;

                            case 'AUD':
                                $clearcommerce_currency_code = '036';
                                break;

                            case 'CAD':
                                $clearcommerce_currency_code = '124';
                                break;

                            case 'EUR':
                                $clearcommerce_currency_code = '978';
                                break;

                            case 'GBP':
                                $clearcommerce_currency_code = '826';
                                break;
                        }
                        
                        break;
                        
                    case 'First Data Global Gateway':
                        // if cURL is not installed, then prepare error and send user back to previous screen
                        if (function_exists('curl_init') == false) {
                            $liveform->mark_error('payment_gateway', lang('This website cannot communicate with the payment gateway. The administrator of this website should install cURL.'));

                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        if (ECOMMERCE_PAYMENT_GATEWAY_MODE == 'test') {
                            $first_data_global_gateway_mode = 'GOOD';
                        } else {
                            $first_data_global_gateway_mode = 'LIVE';
                        }
                        
                        // if transaction type is set to Authorize, then prepare type to send
                        if (ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE == 'Authorize') {
                            $first_data_global_gateway_type = 'PREAUTH';
                            
                        // else transaction type is Authorize & Capture, so prepare type to send
                        } else {
                            $first_data_global_gateway_type = 'SALE';
                        }
                        
                        break;
                    
                    case 'PayPal Payflow Pro':
                        $payment_gateway_communication_method = '';
                        
                        // if cURL is installed, then use it
                        if (function_exists('curl_init') == true) {
                            $payment_gateway_communication_method = 'curl';
                            
                        // else cURL is not installed, so check for PayPal Payflow Pro Client
                        } else {
                            // if this server is on Windows, use COM object to connect to PayPal Payflow Pro
                            if (mb_strtoupper(mb_substr(PHP_OS, 0, 3)) == 'WIN') {
                                $payflowpro = new COM("PFProCOMControl.PFProCOMControl.1");
                                
                                // if connection was successful, set communication method
                                if ($payflowpro) {
                                    $payment_gateway_communication_method = 'payflow pro com object';
                                }
                                
                            // else this server is not on Windows, so check for PayPal Payflow Pro Client for Unix (i.e. PHP pfpro extension) is installed
                            } else {
                                // if connection was successful, set communication method
                                if (function_exists('pfpro_process') == true) {
                                    $payment_gateway_communication_method = 'pfpro extension';
                                }
                            }
                        }
                        
                        // set different payment gateway settings based on communication method
                        switch ($payment_gateway_communication_method) {
                            case 'curl':
                                // set payment gateway host
                                if (ECOMMERCE_PAYMENT_GATEWAY_MODE == 'test') {
                                    $payment_gateway_host = 'https://pilot-payflowpro.paypal.com';
                                } else {
                                    $payment_gateway_host = 'https://payflowpro.paypal.com';
                                }
                                
                                break;
                                
                            case 'payflow pro com object':
                            case 'pfpro extension':
                                // set the Pay Flow Pro certificate path so that PHP can find the certificate file (f73e89fd.0)
                                function_exists('putenv') && putenv('PFPRO_CERT_PATH=./certs/');
                                
                                // set payment gateway host
                                if (ECOMMERCE_PAYMENT_GATEWAY_MODE == 'test') {
                                    $payment_gateway_host = 'test-payflow.verisign.com';
                                } else {
                                    $payment_gateway_host = 'payflow.verisign.com';
                                }
                                
                                break;
                        }
                        
                        // if there is a communication error with PayPal Payflow Pro, then prepare error and send user back to previous screen
                        if (!$payment_gateway_communication_method) {
                            $liveform->mark_error('payment_gateway', lang('This website cannot communicate with the payment gateway. The administrator of this website should install cURL or the Payflow Pro Client (i.e. PHP pfpro extension for Unix, Payflow Pro COM Object for Windows).'));
                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        // if a user was entered for payment gateway, then use user
                        if (ECOMMERCE_PAYPAL_PAYFLOW_PRO_USER) {
                            $payment_gateway_user = ECOMMERCE_PAYPAL_PAYFLOW_PRO_USER;
                            
                        // else a user was not entered for payment gateway, so use merchant login
                        } else {
                            $payment_gateway_user = ECOMMERCE_PAYPAL_PAYFLOW_PRO_MERCHANT_LOGIN;
                        }
                        
                        break;
                        
                    // if PayPal Payments Pro payment method was selected
                    case 'PayPal Payments Pro':
                        // if cURL is not installed, then prepare error and send user back to previous screen
                        if (function_exists('curl_init') == false) {
                            $liveform->mark_error('payment_gateway', lang('This website cannot communicate with the payment gateway. The administrator of this website should install cURL.'));
                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        // if the payment gateway mode is set to test, set the payment gatway host to the sandbox posting url.
                        if (ECOMMERCE_PAYMENT_GATEWAY_MODE == 'test') {
                            $payment_gateway_host = 'https://api-3t.sandbox.paypal.com/nvp';
                            
                        // else, the payment gameway mode is set to live, so use the live payment gateway host.
                        } else {
                            $payment_gateway_host = 'https://api-3t.paypal.com/nvp';
                        }
                        
                        // Setup the credit card type required for the payment gateway.
                        switch ($card_type) {
                            case 'American Express':
                                $credit_card_type = 'Amex';
                                break;
                            
                            case 'Diners Club':
                                $credit_card_type = 'Diners Club';
                                break;
                            
                            case 'Discover Card':
                                $credit_card_type = 'Discover';
                                break;
                            
                            case 'MasterCard':
                                $credit_card_type = 'MasterCard';
                                break;
                            
                            case 'Visa':
                                $credit_card_type = 'Visa';
                                break;
                        }
                        
                        break;
                        
                    case 'Sage':
                        // if cURL is not installed, then prepare error and send user back to previous screen
                        if (function_exists('curl_init') == false) {
                            $liveform->mark_error('payment_gateway', lang('This website cannot communicate with the payment gateway. The administrator of this website should install cURL.'));

                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        // if transaction type is set to Authorize, then prepare type to send
                        if (ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE == 'Authorize') {
                            $sage_transaction_type = '02';
                            
                        // else transaction type is Authorize & Capture, so prepare type to send
                        } else {
                            $sage_transaction_type = '01';
                        }
                        
                        break;

                    case 'Stripe':
                        // if cURL is not installed, then prepare error and send user back to previous screen
                        if (function_exists('curl_init') == false) {
                            $liveform->mark_error('payment_gateway', lang('This website cannot communicate with the payment gateway. The administrator of this website should install cURL.'));

                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        break;

                    case 'Iyzipay':
                        // if cURL is not installed, then prepare error and send user back to previous screen
                        if (function_exists('curl_init') == false) {
                            $liveform->mark_error('payment_gateway', lang('This website cannot communicate with the payment gateway. The administrator of this website should install cURL.'));

                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        break;
                }
                
                break;
                
            // if PayPal payment method was selected
            case 'PayPal Express Checkout':
                // if cURL is not installed, then prepare error and send user back to previous screen
                if (function_exists('curl_init') == false) {
                    $liveform->mark_error('paypal_express_checkout', lang('This website cannot communicate with PayPal. The administrator of this website should install cURL.'));

                    pg_stock_hold_release($stock_hold_order_id);
                    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                    exit();
                }
                
                break;

            // Nothing needs to be prepared for these payment methods.
            case 'Pay With Iyzico':
            case 'Offline Payment':
                break;

            // The allow-list above already rejects any other value; refuse to continue rather than
            // completing the order without a charge. A redirect driver's method is paid by its
            // driver below, which also finishes a return after the method was switched off.
            default:
                if (($payment_return_method !== '') || isset(pg_payment_checkout_driver_keys()[$liveform->get_field_value('payment_method')])) {
                    break;
                }

                $liveform->mark_error('payment_method', lang('The selected payment method is not available.'));
                pg_stock_hold_release($stock_hold_order_id);
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                exit();
        }
    }
    
    // An order that charges nothing today but sells a subscription has its
    // card saved by the driver instead of charged. A visitor who comes back
    // from confirming that card started it here (the kept state says so).
    $card_save_driver = pg_payment_order_driver((string) $liveform->get_field_value('payment_method'), (string) ECOMMERCE_PAYMENT_GATEWAY);
    $card_save = ($card_save_driver !== '')
        && (pg_subscription_checkout_card_step($products, pg_payment_recurring_mode($card_save_driver), pg_payment_can($card_save_driver, 'save_card'), $nonrecurring_transaction == TRUE) === 'save_card');
    $card_save_returned = $card_save && pg_payment_is_return_mode($_GET['mode'] ?? '');
    $card_save_confirmed = $card_save_returned && !empty($_SESSION['ecommerce']['payment_state'][$card_save_driver]['save_card']);

    // A payment a driver serves (includes/payments/) is taken by the driver,
    // and the gateway code below does not run for it. The order records the
    // driver's answer in the same variables the gateway code sets.
    $payment_driver = (($nonrecurring_transaction == TRUE) || ($card_save && (!$card_save_returned || $card_save_confirmed)))
        ? pg_payment_checkout_driver((string) $liveform->get_field_value('payment_method'), (string) ECOMMERCE_PAYMENT_GATEWAY, (string) ($_GET['mode'] ?? ''),
            pg_payment_return_started($_GET['mode'] ?? '', $_SESSION['ecommerce'] ?? null, $_POST))
        : '';

    $legal_types_ticked = function () use ($liveform) {
        return array_keys(array_filter(array(
            'preinfo'  => pg_legal_document_ticked($liveform->get_field_value('legal_preinfo')),
            'contract' => pg_legal_document_ticked($liveform->get_field_value('legal_contract')),
            'kvkk'     => pg_legal_document_ticked($liveform->get_field_value('legal_kvkk')),
        )));
    };

    $payment_return_mode = ($payment_driver !== '') ? pg_payment_return_mode($payment_driver) : '';
    $payment_return = ($payment_return_mode !== '') && (($_GET['mode'] ?? '') === $payment_return_mode);

    // One request at a time pays an order (a second tab, a double click).
    $payment_order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if (!pg_payment_order_lock($payment_order_id)) {
        $liveform->mark_error('payment_gateway', h(pg_payment_wait_busy_sentence()));
        pg_stock_hold_release($stock_hold_order_id);
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
        exit();
    }

    $payment_order = db_item("SELECT * FROM orders WHERE id = '" . $payment_order_id . "'");
    $payment_order = is_array($payment_order) ? $payment_order : array();

    // The request this one waited for completed the order: its receipt.
    if (in_array((string) ($payment_order['status'] ?? ''), array('complete', 'exported'), true)) {
        $_SESSION['ecommerce']['completed_order_id'] = $payment_order_id;
        unset($_SESSION['ecommerce']['order_id']);
        $liveform->remove_form($type_value);

        header('Location: ' . pg_order_next_page_url($page_id, $next_page_id, $payment_order_id));
        exit();
    }

    // The order may have been paid already by a payment it was sent away
    // with before, whichever way it is paid now: that one is settled first
    // (includes/fn/payment_earlier.php).
    $payment_earlier = array('answer' => null);

    if (!$payment_return) {
        $payment_earlier = pg_payment_earlier($payment_order, (int) $total, $payment_driver, $_SESSION['ecommerce']['payment_state'] ?? array());
        $shipping_changes = array();

        // The first look at the shipping left an order with a started payment
        // alone. Now that nothing was paid, a new one starts only while the
        // day and the method still hold.
        if (($type == 'order preview') && !pg_payment_is_return_mode($_GET['mode'] ?? '')) {
            $shipping_checked = pg_order_preview_unpaid_shipping_check($payment_order, $payment_earlier, function () use ($payment_order, $total) {
                return pg_payment_earlier($payment_order, (int) $total, '', $_SESSION['ecommerce']['payment_state'] ?? array());
            });
            $payment_earlier = $shipping_checked['earlier'];
            $shipping_changes = $shipping_checked['changes'];
        }

        $payment_order = $payment_earlier['order'];

        foreach ($payment_earlier['log'] as $payment_log_line) {
            log_activity($payment_log_line);
        }

        if ($shipping_changes) {
            pg_stock_hold_release($stock_hold_order_id);
            $ask_shipping_again((int) key($shipping_changes), $shipping_changes);
        }

        if ($payment_earlier['answer'] !== null) {
            $payment_driver = $payment_earlier['driver'];
            $payment_return_mode = pg_payment_return_mode($payment_driver);

            if ($payment_earlier['answer']['success']) {
                $liveform->assign_field_value('payment_method', $payment_earlier['method']);
            }
        }
    }

    // A gift card or a coupon took the rest of the order while the customer was
    // at the payment. On the way back that payment is settled above and kept no
    // card; a card typed into the service's own fields was typed to be
    // charged, and the service saves none from it. It is entered once more.
    if (
        (($payment_driver === '') && $card_save_returned)
        || ($card_save && !$card_save_returned && ($payment_earlier['answer'] === null) && ($payment_hosted_card_driver !== '') && ((float) $liveform->get('total') > 0))
    ) {
        $liveform->mark_error('payment_gateway', lang('Your order has nothing to pay today any more. Please enter your card once more, so that it can be saved for the subscription.'));
        pg_stock_hold_release($stock_hold_order_id);
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
        exit();
    }

    if ($payment_driver !== '') {
        if ($payment_earlier['answer'] !== null) {
            $payment_answer = $payment_earlier['answer'];
        } elseif ($payment_return) {
            $payment_answer = pg_payment_call($payment_driver, 'complete', array(
                $payment_order,
                $total,
                $_POST,
                $_SESSION['ecommerce']['payment_state'][$payment_driver] ?? array(),
            ));
        } else {
            $payment_request = array(
                'card_number'              => isset($card_number) ? $card_number : '',
                'expiration_month'         => isset($expiration_month) ? $expiration_month : '',
                'expiration_year'          => isset($expiration_year) ? $expiration_year : '',
                'card_verification_number' => $liveform->get_field_value('card_verification_number'),
                'installment'              => (int) $liveform->get_field_value('installment'),
                'threeds'                  => isset($_POST['threedsecure']),
                'recurring'                => ($recurring_transaction === TRUE),
                'subtotal'                 => $subtotal,
                'discount'                 => $discount,
                'prices_include_tax'       => $include_tax,
                // What the instalment charge is settled against: it goes the
                // fewest kurus lower where it would leave a rate's total out
                // of reach, as the shipping does (pg_order_installment_charge()).
                'settle_rates'             => pg_order_charges_settle_rates(),
                'charged_lines'            => $charged_lines,
                'charges'                  => array('shipping' => (int) $shipping, 'surcharge' => (int) $surcharge),
                'lines'                    => $products,
                'ship_to'                  => pg_payment_order_ship_to((int) ($_SESSION['ecommerce']['order_id'] ?? 0)),
                'customer_id'              => $user_id,
                'ip'                       => pg_auth_request_address(),
                'basket_id'                => (string) $posted_page_id,
                'checkout_type'            => $type_value,
                // In the language the order was placed in (pg_lang): the
                // return completes the order, sends its receipt and leads to
                // the receipt page.
                'return_url'               => ($payment_return_mode !== '')
                    ? URL_SCHEME . HOSTNAME . pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/' . $type_value . '.php?mode=' . $payment_return_mode . '&page_id=' . (int) $posted_page_id)
                    : '',
                // The payment service's token for a card typed into its own fields.
                'token'                    => (isset($_POST['payment_token']) && is_string($_POST['payment_token'])) ? $_POST['payment_token'] : '',
                // BLIK's code, typed into the checkout's own field.
                'blik_code'                => $payment_blik_code,
            );

            $payment_answer = $card_save
                ? pg_payment_call($payment_driver, 'save_card', array($payment_order, $payment_request))
                : pg_payment_call($payment_driver, 'authorize', array($payment_order, $total, $payment_request));
        }

        // What the driver keeps for the visitor's return stays in the session,
        // never in the page; an answer without it ends the wait.
        $payment_state = pg_payment_return_state($payment_answer, $payment_return_mode, (int) ($_SESSION['ecommerce']['order_id'] ?? 0));

        // The return finishes a saved card, not a payment.
        if (($payment_state !== array()) && $card_save) {
            $payment_state['save_card'] = 1;
        }

        if ($payment_state !== array()) {
            $_SESSION['ecommerce']['payment_state'][$payment_driver] = $payment_state;
        } else {
            unset($_SESSION['ecommerce']['payment_state'][$payment_driver]);
        }

        // A payment nobody knows the result of: a driver that wrote no line
        // of its own gets one, and the staff are told outside the log too.
        $payment_unclear_line = pg_payment_unclear_line($payment_driver, (int) ($payment_order['id'] ?? 0), $payment_answer);

        if (($payment_unclear_line !== '') && !$payment_answer['log']) {
            $payment_answer['log'][] = $payment_unclear_line;
        }

        foreach ($payment_answer['log'] as $payment_log_line) {
            log_activity($payment_log_line);
        }

        pg_payment_unclear_alert($payment_unclear_line, $payment_order, $payment_return);

        // A checkout page drawn while the payment waits (in another tab, or
        // after a return that got no answer) asks for the documents again:
        // what was accepted before the payment waits with it.
        if ($payment_answer['unclear'] || ($payment_answer['status'] === 'redirect')) {
            $_SESSION['ecommerce']['payment_documents'] = pg_payment_documents_kept(
                $payment_return ? ($_SESSION['ecommerce']['payment_documents'] ?? null) : null,
                (int) ($_SESSION['ecommerce']['order_id'] ?? 0),
                $legal_types_ticked());
        }

        if (!$payment_answer['success']) {
            $liveform->mark_error('payment_gateway', h($payment_answer['error']));
            pg_stock_hold_release($stock_hold_order_id);
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
            exit();
        }

        // The bank's 3-D Secure page, or the service's own payment page.
        if ($payment_answer['status'] === 'redirect') {
            // The ad services' purchase rows with the buyer's ids, while the
            // visitor's own request is still here; the service's message that
            // completes the order later carries no visitor.
            pg_ad_conversion_payment_step((int) ($_SESSION['ecommerce']['order_id'] ?? 0));

            // The order keeps the payment the service now finishes, so the
            // service's own message about it finds the order even when the
            // visitor never returns.
            // It also keeps the payment method, the figures the total is made
            // of and the checkout page, which that message's completion reads.
            $payment_started = pg_payment_started_order_values($payment_answer, $total);

            if ($payment_started !== null) {
                $payment_started_query = pg_order_payment_started_query(
                    (int) ($_SESSION['ecommerce']['order_id'] ?? 0),
                    $payment_started,
                    array(
                        'payment_method' => (string) $liveform->get_field_value('payment_method'),
                        'payment_driver' => $payment_driver,
                        'subtotal' => $subtotal,
                        'discount' => $discount,
                        'tax' => $tax,
                        'shipping' => $shipping,
                        'gift_card_discount' => $gift_card_discount,
                        'surcharge' => $surcharge,
                        'checkout_page_id' => (int) $settings_page_id,
                        // The boxes the visitor ticked, with their address
                        // and browser, for the documents a later completion
                        // keeps, and the language the checkout was served
                        // in, which that completion mails the receipt in.
                        // Written on every store: with the documents and the
                        // KVKK notice off it keeps only the language and
                        // marks that no document was shown.
                        // The rate a market's order was sealed at goes with it.
                        'legal_acceptance' => pg_base_move_sealed_json(pg_order_legal_acceptance_json(
                            $legal_types_ticked(),
                            pg_auth_request_address(),
                            $_SERVER['HTTP_USER_AGENT'] ?? '',
                            time(),
                            pg_tr_active() ? pg_tr_language() : '',
                            pg_legal_documents_enabled() || pg_legal_kvkk_enabled(),
                            pg_legal_acceptance_source()),
                            $_SESSION['ecommerce']['sealed_rate'] ?? null,
                            (int) ($_SESSION['ecommerce']['order_id'] ?? 0)),
                    ),
                    array_values(array_filter(array('checkout_page_id', 'legal_acceptance', 'payment_driver'), function ($column) {
                        return pg_schema_has('orders', $column);
                    })));

                if ($payment_started_query !== null) {
                    db_q($payment_started_query['sql'], $payment_started_query['params']) or output_error('Query failed.');
                }
            }

            pg_order_sent_to_pay_log($reference_code);

            if ($payment_answer['html'] !== '') {
                echo $payment_answer['html'];
            } else {
                header('Location: ' . $payment_answer['redirect_url']);
            }

            exit();
        }

        $payment_totals = pg_payment_checkout_totals($payment_answer, $total);
        $total = $payment_totals['total'];
        $installment_charge = $payment_totals['installment_charge'];
        $total_witout_installment_charge = $payment_totals['total_without_installment_charge'];
        $payment_installment = $payment_totals['payment_installment'];
        $transaction_id = $payment_answer['transaction_id'];
        $payment_status = $payment_answer['status'];

        if ($liveform->get_field_value('payment_method') == 'Credit/Debit Card') {
            $card_type = $payment_answer['card_brand'];

            // The order keeps what the service says of a card the site never
            // saw: its last four digits (masked like any card number below)
            // and its expiry.
            // A card typed now is not the one an earlier payment was made with.
            if (pg_payment_can($payment_driver, 'hosted_fields') || ($payment_earlier['answer'] !== null)) {
                $card_number = ($payment_answer['card_last4'] !== '') ? str_repeat('0', 12) . $payment_answer['card_last4'] : '';
                $expiration_month = $payment_answer['card_exp_month'];
                $expiration_year = $payment_answer['card_exp_year'];

            // The bank's 3-D Secure return posts no card and the card checks
            // above do not run for it: the order keeps no card number.
            } elseif ($payment_return) {
                $card_number = '';
                $expiration_month = '';
                $expiration_year = '';
            }
        }
    }

    // if a non-recurring transaction is required, then process transaction through payment gateway, if there is one
    if (($nonrecurring_transaction == TRUE) && ($payment_driver === '')) {
        
        // process transaction differently based on selected payment method
        switch ($liveform->get_field_value('payment_method')) {
            // is credit/debit card payment method was selected, process transaction through a payment gateway if one is selected
            case 'Credit/Debit Card':
                switch (ECOMMERCE_PAYMENT_GATEWAY) {
                    case 'Authorize.Net':
                        // If the Authorize.Net URL has been set in the config.php file
                        // (for an Authorize.Net emulator service), then use it.
                        if ((defined('AUTHORIZENET_URL') == true) && (AUTHORIZENET_URL != '')) {
                            $payment_gateway_host = AUTHORIZENET_URL;
                            
                        // Otherwise use the standard Authorize.Net url.
                        } else {
                            $payment_gateway_host = 'https://secure2.authorize.net/gateway/transact.dll';
                        }

                        if (ECOMMERCE_PAYMENT_GATEWAY_MODE == 'test') {
                            $x_test_request = 'TRUE';
                        } else {
                            $x_test_request = 'FALSE';
                        }
                        
                        // if transaction type is set to Authorize, then prepare x_type to send
                        if (ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE == 'Authorize') {
                            $x_type = 'AUTH_ONLY';
                            
                        // else transaction type is Authorize & Capture, so prepare x_type to send
                        } else {
                            $x_type = 'AUTH_CAPTURE';
                        }
                        
                        if ($tax_exempt == 1) {
                            $x_tax_exempt = 'TRUE';
                        } else {
                            $x_tax_exempt = 'FALSE';
                        }
                        
                        $transaction_values =
                            array(
                                'x_version' => '3.1',
                                'x_login' => ECOMMERCE_AUTHORIZENET_API_LOGIN_ID,
                                'x_tran_key' => ECOMMERCE_AUTHORIZENET_TRANSACTION_KEY,
                                'x_test_request' => $x_test_request,
                                'x_delim_data' => 'TRUE',
                                'x_delim_char' => ',',
                                'x_relay_response' => 'FALSE',
                                'x_type' => $x_type,
                                'x_first_name' => $billing_first_name,
                                'x_last_name' => $billing_last_name,
                                'x_company' => $billing_company,
                                'x_email' => $billing_email_address,
                                'x_address' => $billing_address_1 . ' ' . $billing_address_2,
                                'x_city' => $billing_city,
                                'x_state' => $billing_state,
                                'x_zip' => $billing_zip_code,
                                'x_phone' => $billing_phone_number,
                                'x_fax' => $billing_fax_number,
                                'x_po_num' => $po_number,
                                'x_tax_exempt' => $x_tax_exempt,
                                'x_customer_ip' => pg_auth_request_address(),
                                'x_amount' => sprintf("%01.2lf", $total / 100),
                                'x_currency_code' => BASE_CURRENCY_CODE,
                                'x_tax' => sprintf("%01.2lf", $tax / 100),
                                'x_card_num' => $card_number,
                                'x_exp_date' => $expiration_month . '/' . $expiration_year,
                                'x_card_code' => $liveform->get_field_value('card_verification_number'),
                                'x_solution_id' => 'A1000013');
                        
                        $post_data = '';
                        
                        foreach ($transaction_values as $name => $value) {
                            if ($post_data) {
                                $post_data .= '&';
                            }
                            
                            $post_data .= $name . '=' . urlencode($value);
                        }
                        
                        $ch = curl_init();
                        
                        curl_setopt($ch, CURLOPT_URL, $payment_gateway_host);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                        pg_curl_tls($ch);
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                        curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                        curl_setopt($ch, CURLOPT_POST, 1);
                        
                        // if there is a proxy address, then send cURL request through proxy
                        if (PROXY_ADDRESS != '') {
                            curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                            curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                        }
                        
                        $response_data = curl_exec($ch);
                        
                        $curl_errno = curl_errno($ch);
                        $curl_error = curl_error($ch);
                        
                        unset($ch);
                        
                        $response = explode(',', $response_data);
                        
                        // increment the keys of the array by one, so that the keys match up with Authorize.net numbers
                        array_unshift($response, '');

                        // If transaction failed, prepare error.
                        // We had to update the test below to change "trim($response[1]) != 1",
                        // "to trim($response[1]) !== '1'", because Authorize.Net started returning
                        // "1.0" for the response code when there was an error.  That is strange,
                        // because "1" means success, which was causing our previous PHP comparison to match.
                        // Other codes (e.g. "2", "3", etc.)  mean failure, so we have no idea
                        // why they decided to start returning "1.0" for a failure.  "1.0" is
                        // not mentioned in their documentation as being a valid code.
                        if ((count($response) == 1) || (trim($response[1]) !== '1')) {
                            // if there was a response from the payment gateway, then use response text in error
                            if ($response[4]) {
                                $payment_gateway_error = array('string' => 'Error message from payment gateway: {var:1}', 'vars' => array($response[4]));
                            // else there was no response, so there was a communication problem
                            } else {
                                $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway.');
                                
                                // if there was a cURL error, add error number and error message to payment gateway error message
                                if ($curl_errno) {
                                    $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway. cURL Error Number: {var:1}. cURL Error Message: {var:2}.', 'vars' => array($curl_errno, $curl_error));
                                }
                            }

                            $payment_gateway_error_message = lang($payment_gateway_error);

                            log_activity(pg_log_lang($payment_gateway_error));
                            
                            $liveform->mark_error('payment_gateway', h($payment_gateway_error_message));

                            // send user back to previous screen
                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        $transaction_id = $response[7];
                        $authorization_code = $response[5];
                        
                        break;

                    // We originally added the round function to the total below
                    // in order to solve a problem where there might be a decimal value
                    // for the total, which contains cents (e.g. 1099.5 cents), when an
                    // order discount was applied.  ClearCommerce would return an error then.
                    // We have since fixed the issue so that the discount in cents should
                    // never contain a decimal. This means that the round function is probably
                    // not needed anymore however we have decided to leave it for now, in case it is.
                    
                    case 'ClearCommerce':
                        $transaction_xml =
                            '<EngineDocList>
                                <DocVersion>1.0</DocVersion>
                                <EngineDoc>
                                    <ContentType>OrderFormDoc</ContentType>
                                    <User>
                                        <Name>' . h(ECOMMERCE_CLEARCOMMERCE_USER_ID) . '</Name>
                                        <Password>' . h(ECOMMERCE_CLEARCOMMERCE_PASSWORD) . '</Password>
                                        <Alias>' . h(ECOMMERCE_CLEARCOMMERCE_CLIENT_ID) . '</Alias>
                                    </User>
                                    <Instructions>
                                        <Pipeline>Payment</Pipeline>
                                    </Instructions>
                                    <OrderFormDoc>
                                        <Mode>' . $clearcommerce_mode . '</Mode>
                                        <Consumer>
                                            <PaymentMech>
                                                <CreditCard>
                                                    <Number>' . $card_number . '</Number>
                                                    <Expires DataType="ExpirationDate" Locale="840">' . h($expiration_month) . '/' . h($expiration_year) . '</Expires>
                                                    <Cvv2Val>' . h($liveform->get_field_value('card_verification_number')) . '</Cvv2Val>
                                                    <Cvv2Indicator>1</Cvv2Indicator>
                                                </CreditCard>
                                            </PaymentMech>
                                            <BillTo>
                                                <Location>
                                                    <Address>
                                                        <Name>' . h($billing_first_name) . ' ' . h($billing_last_name) . '</Name>
                                                        <Company>' . h($billing_company) . '</Company>
                                                        <Street1>' . h($billing_address_1) . '</Street1>
                                                        <Street2>' . h($billing_address_2) . '</Street2>
                                                        <City>' . h($billing_city) . '</City>
                                                        <StateProv>' . h($billing_state) . '</StateProv>
                                                        <PostalCode>' . h($billing_zip_code) . '</PostalCode>
                                                        <Country>' . get_country_number($billing_country) . '</Country>
                                                    </Address>
                                                </Location>
                                            </BillTo>
                                        </Consumer>
                                        <Transaction>
                                            <Type>' . $clearcommerce_type . '</Type>
                                            <CurrentTotals>
                                                <Totals>
                                                    <Total DataType="Money" Currency="' . $clearcommerce_currency_code . '">' . round($total) . '</Total>
                                                </Totals>
                                            </CurrentTotals>
                                        </Transaction>
                                    </OrderFormDoc>
                                </EngineDoc>
                            </EngineDocList>';
                        
                        $ch = curl_init();
                        
                        curl_setopt($ch, CURLOPT_URL, $payment_gateway_host);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                        pg_curl_tls($ch);
                        curl_setopt($ch, CURLOPT_POSTFIELDS, 'CLRCMRC_XML=' . urlencode($transaction_xml));
                        curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                        curl_setopt($ch, CURLOPT_POST, 1);
                        
                        // if there is a proxy address, then send cURL request through proxy
                        if (PROXY_ADDRESS != '') {
                            curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                            curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                        }
                        
                        $response_data = curl_exec($ch);
                        
                        $curl_errno = curl_errno($ch);
                        $curl_error = curl_error($ch);
                        
                        unset($ch);
                        
                        // get CcErrCode
                        preg_match('/<CcErrCode DataType="S32">(.*?)<\/CcErrCode>/', $response_data, $matches);
                        $clearcommerce_CcErrCode = $matches[1];
                        
                        // get CcReturnMsg
                        preg_match('/<CcReturnMsg DataType="String">(.*?)<\/CcReturnMsg>/', $response_data, $matches);
                        $clearcommerce_CcReturnMsg = $matches[1];
                        
                        // get Text
                        preg_match('/<Text DataType="String">(.*?)<\/Text>/', $response_data, $matches);
                        $clearcommerce_Text = $matches[1];
                        
                        // if transaction failed, prepare error
                        if ($clearcommerce_CcErrCode != '1') {
                            // if there was a cErrCode value, then use CcReturnMsg for error message
                            if ($clearcommerce_CcErrCode != '') {
                                $payment_gateway_error = array('string' => 'Error message from payment gateway: {var:1}', 'vars' => array($clearcommerce_CcReturnMsg));
                                
                            // else if there was a Text value, then use value for error message
                            } elseif ($clearcommerce_Text != '') {
                                $payment_gateway_error = array('string' => 'Error message from payment gateway: {var:1}', 'vars' => array($clearcommerce_Text));
                                
                            // else there was no response, so there was a communication problem
                            } else {
                                $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway.');
                                
                                // if there was a cURL error, add error number and error message to payment gateway error message
                                if ($curl_errno) {
                                    $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway. cURL Error Number: {var:1}. cURL Error Message: {var:2}.', 'vars' => array($curl_errno, $curl_error));
                                }
                            }

                            $payment_gateway_error_message = lang($payment_gateway_error);

                            log_activity(pg_log_lang($payment_gateway_error));
                            
                            $liveform->mark_error('payment_gateway', h($payment_gateway_error_message));

                            // send user back to previous screen
                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        // get transaction id
                        preg_match('/<TransactionId DataType="String">(.*?)<\/TransactionId>/', $response_data, $matches);
                        $transaction_id = $matches[1];
                        
                        // get authorization code
                        preg_match('/<AuthCode DataType="String">(.*?)<\/AuthCode>/', $response_data, $matches);
                        $authorization_code = $matches[1];
                        
                        break;
                        
                    case 'First Data Global Gateway':
                        // Get the numerical portion of the 1st billing address.
                        preg_match('/[0-9]+/', $billing_address_1, $matches);
                        $avs_address_number = $matches[0];
                        
                        // Build the First Data Global Gateway XML Packet
                        // They do not appear to support foreign currencies (at least at the API level),
                        // so we are not passing currency info.
                        $transaction_xml =
                            '<order>
                                <billing>
                                    <name>' . h($billing_first_name) . ' ' . h($billing_last_name) . '</name>
                                    <company>' . h($billing_company) . '</company>
                                    <address1>' . h($billing_address_1) . '</address1>
                                    <address2>' . h($billing_address_2) . '</address2>
                                    <city>' . h($billing_city) . '</city>
                                    <state>' . h($billing_state) . '</state>
                                    <zip>' . h($billing_zip_code) . '</zip>
                                    <country>' . h($billing_country) . '</country>
                                    <phone>' . h($billing_phone_number) . '</phone>
                                    <fax>' . h($billing_fax_number) . '</fax>
                                    <email>' . h($billing_email_address) . '</email>
                                    <addrnum>' . $avs_address_number . '</addrnum>
                                </billing>
                                <transactiondetails>
                                    <ip>' . h(pg_auth_request_address()) . '</ip>
                                </transactiondetails>
                                <orderoptions>
                                    <ordertype>' . $first_data_global_gateway_type . '</ordertype>
                                    <result>' . $first_data_global_gateway_mode . '</result>
                                </orderoptions>
                                <payment>
                                    <subtotal>' . $subtotal / 100 . '</subtotal>
                                    <tax>' . pg_order_tax_added($include_tax, $tax) / 100 . '</tax>
                                    <shipping>' . $shipping / 100 . '</shipping>
                                    <chargetotal>' . sprintf("%01.2lf", $total / 100) . '</chargetotal>
                                </payment>
                                <creditcard>
                                    <cardnumber>' . $card_number . '</cardnumber>
                                    <cardexpmonth>' . h($expiration_month) . '</cardexpmonth>
                                    <cardexpyear>' .  h(mb_substr($expiration_year, -2)) . '</cardexpyear>
                                    <cvmvalue>' .  h($liveform->get_field_value('card_verification_number')) . '</cvmvalue>
                                    <cvmindicator>provided</cvmindicator>
                                </creditcard>
                                <merchantinfo>
                                    <configfile>' . h(ECOMMERCE_FIRST_DATA_GLOBAL_GATEWAY_STORE_NUMBER) . '</configfile>
                                </merchantinfo>
                            </order>';
                        
                        $ch = curl_init();
                        
                        curl_setopt($ch, CURLOPT_URL, 'https://secure.linkpt.net:1129');
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                        // Setup an SSL connection using the supplied .pem file from First Data Global Gateway
                        curl_setopt($ch, CURLOPT_SSLCERT, FILE_DIRECTORY_PATH . '/' . ECOMMERCE_FIRST_DATA_GLOBAL_GATEWAY_PEM_FILE_NAME);
                        pg_curl_tls($ch);
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $transaction_xml);
                        curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                        curl_setopt($ch, CURLOPT_POST, 1);
                        
                        // if there is a proxy address, then send cURL request through proxy
                        if (PROXY_ADDRESS != '') {
                            curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                            curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                        }
                        
                        $response_data = curl_exec($ch);

                        $curl_errno = curl_errno($ch);
                        $curl_error = curl_error($ch);
                        
                        unset($ch);

                        // get r_approved
                        preg_match('/<r_approved>(.*?)<\/r_approved>/', $response_data, $matches);
                        $first_data_global_gateway_approved = $matches[1];
                        
                        // get r_error
                        preg_match('/<r_error>(.*?)<\/r_error>/', $response_data, $matches);
                        $first_data_global_gateway_error = $matches[1];
                        
                        // get r_message
                        preg_match('/<r_message>(.*?)<\/r_message>/', $response_data, $matches);
                        $first_data_global_gateway_message = $matches[1];
                        
                        // if transaction failed, prepare error
                        if ($first_data_global_gateway_approved != 'APPROVED') {
                            // if there was a cErrCode value, then use CcReturnMsg for error message
                            if ($first_data_global_gateway_error != '') {
                                $payment_gateway_error = array('string' => 'Error message from payment gateway: {var:1}', 'vars' => array($first_data_global_gateway_error));
                            
                            // else if there was a Text value, then use value for error message
                            } elseif ($first_data_global_gateway_message != '') {
                                $payment_gateway_error = array('string' => 'Error message from payment gateway: {var:1}', 'vars' => array($first_data_global_gateway_message));
                            
                            // else there was no response, so there was a communication problem
                            } else {
                                $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway.');
                            
                                // if there was a cURL error, add error number and error message to payment gateway error message
                                if ($curl_errno) {
                                    $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway. cURL Error Number: {var:1}. cURL Error Message: {var:2}.', 'vars' => array($curl_errno, $curl_error));
                                }
                            }
                        
                            $payment_gateway_error_message = lang($payment_gateway_error);

                        
                            log_activity(pg_log_lang($payment_gateway_error));
                        
                            $liveform->mark_error('payment_gateway', h($payment_gateway_error_message));
                        
                            // send user back to previous screen
                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        // get transaction id
                        preg_match('/<r_ordernum>(.*?)<\/r_ordernum>/', $response_data, $matches);
                        $transaction_id = $matches[1];
                        
                        // We dont need to get the authorization code
                        $authorization_code = '';
                        
                        break;
                    
                    case 'PayPal Payflow Pro':
                        // if transaction type is set to Authorize, then prepare TRXTYPE to send
                        if (ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE == 'Authorize') {
                            $payflow_pro_TRXTYPE = 'A';
                            
                        // else transaction type is Authorize & Capture, so prepare TRXTYPE to send
                        } else {
                            $payflow_pro_TRXTYPE = 'S';
                        }
                        
                        $transaction_values = array(
                            'PARTNER' => ECOMMERCE_PAYPAL_PAYFLOW_PRO_PARTNER,
                            'VENDOR'  => ECOMMERCE_PAYPAL_PAYFLOW_PRO_MERCHANT_LOGIN,
                            'USER'    => $payment_gateway_user,
                            'PWD'     => ECOMMERCE_PAYPAL_PAYFLOW_PRO_PASSWORD,
                            'TRXTYPE' => $payflow_pro_TRXTYPE,
                            'TENDER'  => 'C',
                            'AMT'     => sprintf("%01.2lf", $total / 100),
                            'CURRENCY' => BASE_CURRENCY_CODE,
                            'TAXAMT'  => sprintf("%01.2lf", $tax / 100),
                            'ACCT'    => $card_number,
                            'EXPDATE' => $expiration_month . mb_substr($expiration_year, -2),
                            'CVV2'    => $liveform->get_field_value('card_verification_number'),
                            'FIRSTNAME' => $billing_first_name,
                            'LASTNAME' => $billing_last_name,
                            'COMPANYNAME' => $billing_company,
                            'EMAIL' =>   $billing_email_address,
                            'STREET'  => $billing_address_1 . ' ' . $billing_address_2,
                            'CITY'    => $billing_city,
                            'STATE'    => $billing_state,
                            'ZIP'     => $billing_zip_code,
                            'BILLTOCOUNTRY' => $billing_country);
                        
                        // process transaction differently based on communication method
                        switch ($payment_gateway_communication_method) {
                            case 'curl':
                                $current_time_parts = gettimeofday();
                                $request_id = md5($current_time_parts['sec'] . '.' . $current_time_parts['usec']);
                                
                                $headers =
                                    array(
                                        'Content-Type: text/namevalue',
                                        'X-VPS-VIT-Client-Certification-Id: 978cd78328cf44d58863f98e863f64dd',
                                        'X-VPS-Request-ID: ' . $request_id
                                    );
                                
                                $post_data = '';
                                
                                foreach ($transaction_values as $name => $value) {
                                    if ($post_data) {
                                        $post_data .= '&';
                                    }
                                    
                                    $value = str_replace('"', '', $value);
                                    
                                    $post_data .= $name . '[' . strlen($value) . ']' . '=' . $value;
                                }
                                
                                $ch = curl_init();
                                
                                curl_setopt($ch, CURLOPT_URL, $payment_gateway_host);
                                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
                                curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/4.0 (compatible; MSIE 5.01; Windows NT 5.0)');
                                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                                curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                                pg_curl_tls($ch);
                                curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                                curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                                curl_setopt($ch, CURLOPT_POST, 1);
                                
                                // if there is a proxy address, then send cURL request through proxy
                                if (PROXY_ADDRESS != '') {
                                    curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                                    curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                                    curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                                }
                                
                                $response_data = curl_exec($ch);
                                
                                $curl_errno = curl_errno($ch);
                                $curl_error = curl_error($ch);
                                
                                unset($ch);
                                
                                parse_str($response_data, $response);
                                    
                                break;
                                
                            case 'payflow pro com object':
                                $post_data = '';
                                
                                foreach ($transaction_values as $name => $value) {
                                    if ($post_data) {
                                        $post_data .= '&';
                                    }
                                    
                                    $value = str_replace('"', '', $value);
                                    
                                    $post_data .= $name . '[' . strlen($value) . ']' . '=' . $value;
                                }
                                
                                $payflowpro = new COM("PFProCOMControl.PFProCOMControl.1");

                                $context = $payflowpro->CreateContext($payment_gateway_host, 443, 30, '', 0, '', '');
                                $response_data = $payflowpro->SubmitTransaction($context, $post_data, strlen($post_data));

                                $payflowpro->DestroyContext($context);
                                
                                parse_str($response_data, $response);
                                
                                break;
                                
                            case 'pfpro extension':
                                $response = pfpro_process($transaction_values, $payment_gateway_host, 443, 30);
                                
                                break;
                        }

                        // if transaction was unsuccessful, prepare error
                        if (!$response || ($response['RESULT'] != 0)) {
                            // if there was a response from the payment gateway
                            if ($response) {
                                switch ($response['RESULT']) {
                                    case 112:
                                        $payment_gateway_error = array('string' => 'Error message from payment gateway: The billing address that you entered does not match the billing address for this bank card. Please correct the billing address and try again. If you continue to receive this message, please try another bank card, or contact us for help.');
                                        break;
                                    
                                    case 114:
                                        $payment_gateway_error = array('string' => 'Error message from payment gateway: The verification number that you entered does not match the verification number for this bank card. Please correct the verification number and try again. If you continue to receive this message, please try another bank card, or contact us for help.');
                                        break;
                                    
                                    default:
                                        $payment_gateway_error = array('string' => 'Error message from payment gateway: {var:1}', 'vars' => array($response['RESPMSG']));
                                        break;
                                }
                            
                            // else there was no response, so there was a communication problem
                            } else {
                                $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway.');
                            
                                // if there was a cURL error, add error number and error message to payment gateway error message
                                if ($curl_errno) {
                                    $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway. cURL Error Number: {var:1}. cURL Error Message: {var:2}.', 'vars' => array($curl_errno, $curl_error));
                                }
                            }
                        
                            $payment_gateway_error_message = lang($payment_gateway_error);

                        
                            log_activity(pg_log_lang($payment_gateway_error));
                        
                            $liveform->mark_error('payment_gateway', h($payment_gateway_error_message));
                        
                            // send user back to previous screen
                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        $transaction_id = $response['PNREF'];
                        $authorization_code = $response['AUTHCODE'];
                        
                        break;
                        
                    case 'PayPal Payments Pro':
                        // if transaction type is set to Authorize, prepare to authorize transaction.
                        if (ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE == 'Authorize') {
                            $paypal_payments_pro_transaction_type = 'Authorization';
                            
                        // else transaction type is Authorize & Capture, prepare to authorize and capture payment.
                        } else {
                            $paypal_payments_pro_transaction_type = 'Sale';
                        }
                        
                        
                        // check if there are shippable items in order
                        $paypal_payments_pro_shipping = false;
                        $query =
                            "SELECT COUNT(*)
                            FROM order_items
                            LEFT JOIN products ON products.id = order_items.product_id
                            WHERE
                                (order_items.order_id = ?)" . pg_order_item_active_sql() . "
                                AND (products.shippable = '1')";
                        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
                        $row = mysqli_fetch_row($result);
                        
                        // if there are shippable items in order, then prepare to send information to PayPal
                        if ($row[0] > 0) {
                            // check how many recipients there are for order
                            $query = "SELECT COUNT(*) FROM ship_tos WHERE order_id = ?";
                            $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
                            $row = mysqli_fetch_row($result);
                            
                            // if there is just one recipient, then prepare to send shipping information to PayPal
                            if ($row[0] == 1) {
                                
                                // getting shipping information for recipient
                                $query =
                                    "SELECT
                                        first_name,
                                        last_name,
                                        address_1,
                                        address_2,
                                        city,
                                        state,
                                        country,
                                        zip_code,
                                        phone_number
                                    FROM ship_tos
                                    WHERE order_id = ?";
                                $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
                                $row = mysqli_fetch_assoc($result);
                                
                                $first_name = $row['first_name'];
                                $last_name = $row['last_name'];
                                $address_1 = $row['address_1'];
                                $address_2 = $row['address_2'];
                                $city = $row['city'];
                                $state = $row['state'];
                                $country = $row['country'];
                                $zip_code = $row['zip_code'];
                                $phone_number = $row['phone_number'];
                                
                                $shipping_values = array(
                                    'SHIPTONAME' => $first_name . " " . $last_name,
                                    'SHIPTOSTREET' => $address_1,
                                    'SHIPTOCITY' => $city,
                                    'SHIPTOSTATE' => $state,
                                    'SHIPTOCOUNTRYCODE' => $country,
                                    'SHIPTOZIP' => $zip_code,
                                    'SHIPTOSTREET2' => $address_2,
                                    'PHONENUM' => $phone_number);
                                
                                $paypal_payments_pro_shipping = true;
                            }
                        }
                        
                        // Assign values to their names
                        $transaction_values = array(
                            'METHOD' => 'doDirectPayment',
                            'VERSION' => '3.0',
                            'PWD' => ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_PASSWORD,
                            'USER' => ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_USERNAME,
                            'SIGNATURE' => ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_SIGNATURE,
                            'PAYMENTACTION' => $paypal_payments_pro_transaction_type,
                            'BUTTONSOURCE' => 'Camelback_Cart_DP',
                            'IPADDRESS' => pg_auth_request_address(),
                            'AMT' => sprintf("%01.2lf", $total / 100),
                            'CREDITCARDTYPE' => $credit_card_type,
                            'ACCT' => $card_number,
                            'EXPDATE' => $expiration_month . $expiration_year,
                            'CVV2' => $liveform->get_field_value('card_verification_number'),
                            'EMAIL' => $billing_email_address,
                            'FIRSTNAME' => $billing_first_name,
                            'LASTNAME' => $billing_last_name,
                            'STREET' => $billing_address_1 . ' ' . $billing_address_2,
                            'CITY' => $billing_city,
                            'STATE' => $billing_state,
                            'ZIP' => $billing_zip_code,
                            'COUNTRYCODE' => $billing_country,
                            'CURRENCYCODE' => BASE_CURRENCY_CODE);
                        
                        // If there is not a gift card discount and not a surcharge, then prepare to send optional details.
                        // We can't send this data if there is a gift card discount or surcharge, because PayPal returns an error:
                        // "The totals of the cart item amounts do not match order amounts."
                        // Goods that come to nothing send the total alone too: PayPal takes no item total of zero.
                        if (($gift_card_discount == 0) && ($surcharge == 0) && ($subtotal > $discount)) {
                            $transaction_values['ITEMAMT'] = sprintf("%01.2lf", ($subtotal - $discount) / 100);
                            $transaction_values['SHIPPINGAMT'] = sprintf("%01.2lf", $shipping / 100);
                            // PayPal adds the three up: a tax the items hold is not told apart.
                            $transaction_values['TAXAMT'] = sprintf("%01.2lf", pg_order_tax_added($include_tax, $tax) / 100);
                        }
                        
                        $post_data = '';
                        
                        // Create name value pairs.
                        foreach ($transaction_values as $name => $value) {
                            if ($post_data) {
                                $post_data .= '&';
                            }
                            
                            $value = str_replace('"', '', $value);
                            
                            $post_data .= $name . '=' . urlencode($value);
                        }
                        
                        // if there are shippable items and there are not multiple recipients, create name value pairs for the shipping address.
                        if ($paypal_payments_pro_shipping === true) {
                            foreach ($shipping_values as $name => $value) {
                                if ($post_data) {
                                    $post_data .= '&';
                                }
                                
                                $value = str_replace('"', '', $value);
                                
                                $post_data .= $name . '=' . urlencode($value);
                            }
                        }
                        
                        // Setup cURL options.
                        $ch = curl_init();
                        curl_setopt($ch, CURLOPT_URL, $payment_gateway_host);
                        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/4.0 (compatible; MSIE 5.01; Windows NT 5.0)');
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                        pg_curl_tls($ch);
                        curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                        curl_setopt($ch, CURLOPT_POST, 1);
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                        
                        // if there is a proxy address, then send cURL request through proxy
                        if (PROXY_ADDRESS != '') {
                            curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                            curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                        }
                        
                        $response_data = curl_exec($ch);
                        
                        $curl_errno = curl_errno($ch);
                        $curl_error = curl_error($ch);
                        
                        unset($ch);
                        
                        parse_str($response_data, $response);
                        
                        // if transaction was unsuccessful, prepare error
                        if (!$response || (isset($response['L_ERRORCODE0']) == true)) {
                            // if there was a response from the payment gateway
                            if ($response) {
                                $payment_gateway_error = array('string' => 'Error message from payment gateway: {var:1}', 'vars' => array($response['L_LONGMESSAGE0']));
                            
                            // else there was no response, so there was a communication problem
                            } else {
                                $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway.');
                            
                                // if there was a cURL error, add error number and error message to payment gateway error message
                                if ($curl_errno) {
                                    $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway. cURL Error Number: {var:1}. cURL Error Message: {var:2}.', 'vars' => array($curl_errno, $curl_error));
                                }
                            }
                        
                            $payment_gateway_error_message = lang($payment_gateway_error);

                        
                            log_activity(pg_log_lang($payment_gateway_error));
                        
                            $liveform->mark_error('payment_gateway', h($payment_gateway_error_message));
                        
                            // send user back to previous screen
                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        $transaction_id = $response['TRANSACTIONID'];
                        $authorization_code = '';
                        
                        break;
                        
                    case 'Sage':
                        $sage_t_shipping = '';
                        $sage_c_ship_name = '';
                        $sage_c_ship_address = '';
                        $sage_c_ship_city = '';
                        $sage_c_ship_state = '';
                        $sage_c_ship_zip = '';
                        $sage_c_ship_country = '';
                        
                        // determine if there are shippable items
                        $query =
                            "SELECT COUNT(*)
                            FROM order_items
                            LEFT JOIN products ON products.id = order_items.product_id
                            WHERE
                                (order_items.order_id = ?)" . pg_order_item_active_sql() . "
                                AND (products.shippable = '1')";
                        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
                        $row = mysqli_fetch_row($result);
                        
                        // if there are shippable items in order, then determine if there is only one recipient
                        if ($row[0] > 0) {
                            // check how many recipients there are for order
                            $query = "SELECT COUNT(*) FROM ship_tos WHERE order_id = ?";
                            $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
                            $row = mysqli_fetch_row($result);
                            
                            // if there is just one recipient, then prepare to send shipping information to Sage
                            if ($row[0] == 1) {
                                $sage_t_shipping = sprintf("%01.2lf", $shipping / 100);
                                
                                // getting shipping information for recipient
                                $query =
                                    "SELECT
                                        first_name,
                                        last_name,
                                        address_1,
                                        address_2,
                                        city,
                                        state,
                                        zip_code,
                                        country
                                    FROM ship_tos
                                    WHERE order_id = ?";
                                $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
                                $row = mysqli_fetch_assoc($result);
                                
                                $sage_c_ship_name = $row['first_name'] . ' ' . $row['last_name'];
                                $sage_c_ship_address = $row['address_1'] . ' ' . $row['address_2'];
                                $sage_c_ship_city = $row['city'];
                                $sage_c_ship_state = $row['state'];
                                $sage_c_ship_zip = $row['zip_code'];
                                $sage_c_ship_country = $row['country'];
                            }
                        }

                        // They do not appear to support foreign currencies (at least at the API level),
                        // so we are not passing currency info.
                        
                        $transaction_values = array(
                            'M_id' => ECOMMERCE_SAGE_MERCHANT_ID,
                            'M_key' => ECOMMERCE_SAGE_MERCHANT_KEY,
                            'C_name' => $billing_first_name . ' ' . $billing_last_name,
                            'C_address' => $billing_address_1 . ' ' . $billing_address_2,
                            'C_city' => $billing_city,
                            'C_state' => $billing_state,
                            'C_zip' => $billing_zip_code,
                            'C_country' => $billing_country,
                            'C_email' => $billing_email_address,
                            'C_telephone' => $billing_phone_number,
                            'C_fax' => $billing_fax_number,
                            'C_cardnumber' => $card_number,
                            'C_exp' => $expiration_month . mb_substr($expiration_year, -2), // mmyy
                            'C_cvv' => $liveform->get_field_value('card_verification_number'),
                            'T_amt' => sprintf("%01.2lf", $total / 100),
                            'T_code' => $sage_transaction_type,
                            'T_ordernum' => $reference_code, // we use our reference code instead of order number because we do not know order number yet
                            'T_tax' => sprintf("%01.2lf", $tax / 100),
                            'T_shipping' => $sage_t_shipping,
                            'C_ship_name' => $sage_c_ship_name,
                            'C_ship_address' => $sage_c_ship_address,
                            'C_ship_city' => $sage_c_ship_city,
                            'C_ship_state' => $sage_c_ship_state,
                            'C_ship_zip' => $sage_c_ship_zip,
                            'C_ship_country' => $sage_c_ship_country
                        );
                        
                        $post_data = '';
                        
                        // Create name value pairs.
                        foreach ($transaction_values as $name => $value) {
                            if ($post_data) {
                                $post_data .= '&';
                            }
                            
                            $post_data .= $name . '=' . urlencode($value);
                        }
                        
                        // Setup cURL options.
                        $ch = curl_init();
                        curl_setopt($ch, CURLOPT_URL, 'https://gateway.sagepayments.net/cgi-bin/eftBankcard.dll?transaction');
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                        pg_curl_tls($ch);
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                        curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                        curl_setopt($ch, CURLOPT_POST, 1);
                        
                        // if there is a proxy address, then send cURL request through proxy
                        if (PROXY_ADDRESS != '') {
                            curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                            curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                        }
                        
                        $response_data = curl_exec($ch);
                        
                        $curl_errno = curl_errno($ch);
                        $curl_error = curl_error($ch);
                        
                        unset($ch);
                        
                        // if there was not a response, then there was a communication problem, so prepare error and send user back to previous screen
                        if ($response_data === FALSE) {
                            $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway.');
                        
                            // if there was a cURL error, add error number and error message to payment gateway error message
                            if ($curl_errno) {
                                $payment_gateway_error = array('string' => 'An error occurred while trying to communicate with the payment gateway. cURL Error Number: {var:1}. cURL Error Message: {var:2}.', 'vars' => array($curl_errno, $curl_error));
                            }
                        
                            $payment_gateway_error_message = lang($payment_gateway_error);

                        
                            log_activity(pg_log_lang($payment_gateway_error));
                        
                            $liveform->mark_error('payment_gateway', h($payment_gateway_error_message));
                        
                            // send user back to previous screen
                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }

                        // the approval indicator is the 2nd character in the response data string
                        $sage_approval_indicator = trim($response_data[1]);

                        // if the transaction was rejected, then prepare error and forward user back to previous screen
                        if ($sage_approval_indicator != 'A') {
                            $sage_code = trim(mb_substr($response_data, 2, 6));
                            $sage_message = trim(mb_substr($response_data, 8, 32));
                        
                            $payment_gateway_error = array('string' => 'Error message from payment gateway: {var:1}', 'vars' => array($sage_message . ' (' . $sage_code . ')'));
                        
                            $payment_gateway_error_message = lang($payment_gateway_error);

                        
                            log_activity(pg_log_lang($payment_gateway_error));
                        
                            $liveform->mark_error('payment_gateway', h($payment_gateway_error_message));
                        
                            // send user back to previous screen
                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }
                        
                        // set the transaction id to Sage's reference code
                        $transaction_id = trim(mb_substr($response_data, 46, 10));
                        
                        // Sage does not return an authorization code
                        $authorization_code = trim(mb_substr($response_data, 2, 6));
                        
                        break;


                    case 'Stripe':
                        require_once(dirname(__FILE__) . '/includes/stripe/lib/Stripe.php');

                        Stripe::setApiKey(ECOMMERCE_STRIPE_API_KEY);

                        // If transaction type is set to Authorize, then set capture to false.
                        if (ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE == 'Authorize') {
                            $capture = false;
                            
                        // Otherwise transaction type is Authorize & Capture, so set capture to true.
                        } else {
                            $capture = true;
                        }

                        try {
                            $response = Stripe_Charge::create(array(
                                'amount' => $total,
                                'currency' => strtolower(BASE_CURRENCY_CODE),
                                'card' => array(
                                    'number' => $card_number,
                                    'exp_month' => $expiration_month,
                                    'exp_year' => $expiration_year,
                                    'cvc' => $liveform->get_field_value('card_verification_number'),
                                    'name' => $liveform->get_field_value('cardholder'),
                                    'address_line1' => $billing_address_1,
                                    'address_line2' => $billing_address_2,
                                    'address_city' => $billing_city,
                                    'address_zip' => $billing_zip_code,
                                    'address_state' => $billing_state,
                                    'address_country' => $billing_country),
                                'description' => $billing_email_address,
                                'capture' => $capture
                            ));

                            $transaction_id = $response->id;
                            $authorization_code = '';

                        } catch (Exception $e) {
                            $payment_gateway_error = array('string' => 'Error message from payment gateway: {var:1}', 'vars' => array($e->getMessage()));

                            $payment_gateway_error_message = lang($payment_gateway_error);

                            log_activity(pg_log_lang($payment_gateway_error), $_SESSION['sessionusername'] ?? '');

                            $liveform->mark_error('payment_gateway', h($payment_gateway_error_message));

                            pg_stock_hold_release($stock_hold_order_id);
                            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                            exit();
                        }

                        break; 

                    // Paid by the iyzico driver above (pg_payment_checkout_driver()), so
                    // this is reached only if that driver did not take the payment:
                    // refuse rather than record an order nobody was charged for.
                    case 'Iyzipay':
                        $liveform->mark_error('payment_gateway', lang('The selected payment method is not available.'));
                        pg_stock_hold_release($stock_hold_order_id);
                        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                        exit();
                }
                
                break;
            
            // if PayPal Express Checkout payment method was selected, process transaction through PayPal
            case 'PayPal Express Checkout':
                if (ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_MODE == 'sandbox') {
                    $paypal_express_checkout_host = 'https://api-3t.sandbox.paypal.com/nvp';
                } else {
                    $paypal_express_checkout_host = 'https://api-3t.paypal.com/nvp';
                }
                
                // if transaction type is set to Authorize, then prepare paymentaction to send
                if (ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_TRANSACTION_TYPE == 'Authorize') {
                    $paypal_express_checkout_paymentaction = 'Authorization';
                    
                // else transaction type is Authorize & Capture, so prepare paymentaction to send
                } else {
                    $paypal_express_checkout_paymentaction = 'Sale';
                }

                $paypal_express_checkout_shipping = '';

                // check if there are shippable order items in order
                $query =
                    "SELECT COUNT(*)
                    FROM order_items
                    LEFT JOIN products ON products.id = order_items.product_id
                    WHERE
                        (order_items.order_id = ?)" . pg_order_item_active_sql() . "
                        AND (products.shippable = '1')";
                $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
                $row = mysqli_fetch_row($result);
                
                // if there are shippable order items in order, then prepare to send information to PayPal
                if ($row[0] > 0) {
                    // check how many recipients there are for order
                    $query = "SELECT COUNT(*) FROM ship_tos WHERE order_id = ?";
                    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
                    $row = mysqli_fetch_row($result);
                    
                    // if there is just one recipient, then prepare to send shipping information to PayPal
                    if ($row[0] == 1) {
                        // getting shipping information for recipient
                        $query =
                            "SELECT
                                ship_to_name,
                                first_name,
                                last_name,
                                address_1,
                                address_2,
                                city,
                                state,
                                country,
                                zip_code,
                                phone_number
                            FROM ship_tos
                            WHERE order_id = ?";
                        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
                        $row = mysqli_fetch_assoc($result);
                        
                        $ship_to_name = $row['ship_to_name'];
                        
                        // if recipient is myself (i.e. single-recipient or myself under multi-recipient), then send shipping information to PayPal
                        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');
                        if (pg_own_recipient_is($ship_to_name)) {
                            $first_name = $row['first_name'];
                            $last_name = $row['last_name'];
                            $address_1 = $row['address_1'];
                            $address_2 = $row['address_2'];
                            $city = $row['city'];
                            $state = $row['state'];
                            $country = $row['country'];
                            $zip_code = $row['zip_code'];
                            $phone_number = $row['phone_number'];
                            
                            $paypal_express_checkout_noshipping = '0';
                            $paypal_express_checkout_addroverride = '1';
                            
                            $paypal_express_checkout_shipping =
                                'PAYMENTREQUEST_0_SHIPTONAME=' . urlencode($first_name) . ' ' . urlencode($last_name) . '&' .
                                'PAYMENTREQUEST_0_SHIPTOSTREET=' . urlencode($address_1) . '&' .
                                'PAYMENTREQUEST_0_SHIPTOCITY=' . urlencode($city) . '&' .
                                'PAYMENTREQUEST_0_SHIPTOSTATE=' . urlencode($state) . '&' .
                                'PAYMENTREQUEST_0_SHIPTOCOUNTRYCODE=' . urlencode($country) . '&' .
                                'PAYMENTREQUEST_0_SHIPTOZIP=' . urlencode($zip_code) . '&' .
                                'PAYMENTREQUEST_0_SHIPTOSTREET2=' . urlencode($address_2) . '&' .
                                'PAYMENTREQUEST_0_PHONENUM=' . urlencode($phone_number) . '&';
                        
                        // else the recipient is not myself, so don't send shipping information to PayPal
                        // we don't want to send shipping information to PayPal under this condition,
                        // because PayPal has a bug where it will prefill the PayPal sign up form with this shipping information,
                        // which will cause confusion if the recipient is not myself
                        } else {
                            $paypal_express_checkout_noshipping = '1';
                            $paypal_express_checkout_addroverride = '0';
                            $paypal_express_checkout_shipping = '';
                        }
                        
                    // else there is more than one recipient, so suppress shipping at PayPal and prepare to not send shipping information to PayPal
                    } else {
                        $paypal_express_checkout_noshipping = '1';
                        $paypal_express_checkout_addroverride = '0';
                        $paypal_express_checkout_shipping = '';
                    }
                    
                // else there are no shippable order items in order, so suppress shipping at PayPal
                } else {
                    $paypal_express_checkout_noshipping = '1';
                    $paypal_express_checkout_addroverride = '0';
                    $paypal_express_checkout_shipping = '';
                }

                $paypal_express_checkout_order_details = '';
                
                // if there is not a gift card discount and not a surcharge,
                // then prepare order details so additional information about order totals and line items appears at PayPal
                // we can't send this data if there is a gift card discount or surcharge,
                // because PayPal returns an error: The totals of the cart item amounts do not match order amounts.
                // there is a chance we could add the gift card discount as a line item with a negative amount (i.e. similar to the order discount),
                // however we have decided not to do that for now because we don't know if that would work and it has not been tested
                // For example, what if the gift card discounts more than the whole subtotal
                // Goods that come to nothing (free products, a whole discount) with a delivery to pay
                // send the total alone as well: PayPal takes no item total of zero.
                if (($gift_card_discount == 0) && ($surcharge == 0) && ($subtotal > $discount)) {
                    $paypal_express_checkout_order_details .=
                        'PAYMENTREQUEST_0_ITEMAMT=' . sprintf("%01.2lf", ($subtotal - $discount) / 100) . '&' .
                        'PAYMENTREQUEST_0_SHIPPINGAMT=' . sprintf("%01.2lf", $shipping / 100) . '&' .
                        'PAYMENTREQUEST_0_TAXAMT=' . sprintf("%01.2lf", pg_order_tax_added($include_tax, $tax) / 100) . '&';

                    // loop through non-recurring order items in order to send order item details to PayPal Express Checkout
                    foreach ($nonrecurring_products as $line_item_number => $product) {
                        $paypal_express_checkout_order_details .=
                            'L_PAYMENTREQUEST_0_NAME' . $line_item_number . '=' . urlencode($product['short_description']) . '&' .
                            'L_PAYMENTREQUEST_0_NUMBER' . $line_item_number . '=' . urlencode($product['product_name']) . '&' .
                            'L_PAYMENTREQUEST_0_AMT' . $line_item_number . '=' . sprintf("%01.2lf", $product['price'] / 100) . '&' .
                            'L_PAYMENTREQUEST_0_QTY' . $line_item_number . '=' . $product['quantity'] . '&';
                    }

                    // if there is an order discount, then add line item for discount
                    if ($discount) {
                        $line_item_number += 1;

                        $tax_discount = pg_order_tax_added($include_tax, $original_tax - $tax);

                        $paypal_express_checkout_order_details .=
                            'L_PAYMENTREQUEST_0_NAME' . $line_item_number . '=' . urlencode('Discount') . '&' .
                            'L_PAYMENTREQUEST_0_AMT' . $line_item_number . '=-' . sprintf("%01.2lf", $discount / 100) . '&' .
                            'L_PAYMENTREQUEST_0_QTY' . $line_item_number . '=1&' .
                            'L_PAYMENTREQUEST_0_TAXAMT' . $line_item_number . '=-' . sprintf("%01.2lf", $tax_discount / 100) . '&';
                    }
                }
                
                // if mode is not paypal_express_checkout_return, then prepare to send SetExpressCheckout request to PayPal
                if (($_GET['mode'] ?? '') != 'paypal_express_checkout_return') {
                    // Back in the language the order was placed in, as the
                    // other payment services' return.
                    $paypal_express_checkout_returnurl = URL_SCHEME . HOSTNAME . pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/' . $type_value . '.php?mode=paypal_express_checkout_return&page_id=' . $posted_page_id);
                    $paypal_express_checkout_cancelurl = URL_SCHEME . HOSTNAME . (defined('LANGUAGE_PATH') ? LANGUAGE_PATH : PATH) . get_page_name($page_id);
                    
                    $post_data =
                        'METHOD=SetExpressCheckout&' .
                        'VERSION=85.0&' .
                        'USER=' . urlencode(ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_USERNAME) . '&' .
                        'PWD=' . urlencode(ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_PASSWORD) . '&' .
                        'SIGNATURE=' . urlencode(ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_SIGNATURE) . '&' .
                        'SOLUTIONTYPE=Sole&' . // this parameter and the one below tell PayPal to allow the customer to pay by credit/debit card without having a PayPal account
                        'LANDINGPAGE=Billing&' .
                        'PAYMENTREQUEST_0_PAYMENTACTION=' . $paypal_express_checkout_paymentaction . '&' .
                        'PAYMENTREQUEST_0_AMT=' . sprintf("%01.2lf", $total / 100) . '&' .
                        'PAYMENTREQUEST_0_CURRENCYCODE=' . BASE_CURRENCY_CODE . '&' .
                        'RETURNURL=' . urlencode($paypal_express_checkout_returnurl) . '&' .
                        'CANCELURL=' . urlencode($paypal_express_checkout_cancelurl) . '&' .
                        'NOSHIPPING=' . $paypal_express_checkout_noshipping . '&' .
                        'ADDROVERRIDE=' . $paypal_express_checkout_addroverride . '&' .
                        $paypal_express_checkout_shipping .
                        $paypal_express_checkout_order_details .
                        'EMAIL=' . urlencode($billing_email_address);
                    
                // else mode is paypal_express_checkout_return, so prepare to send DoExpressCheckoutPayment request to PayPal
                } else {

                    // PayPal returns one token and one payer id; an array or a missing
                    // one counts as empty, and PayPal answers that with its own error.
                    $paypal_express_checkout_token = (isset($_GET['token']) && is_string($_GET['token'])) ? $_GET['token'] : '';
                    $paypal_express_checkout_payer_id = (isset($_GET['PayerID']) && is_string($_GET['PayerID'])) ? $_GET['PayerID'] : '';

                    // Asked again on the row read under the payment lock: money is
                    // taken only for the token the order holds now.
                    if (!pg_payment_is_current($payment_order, $paypal_express_checkout_token)) {
                        $liveform->mark_error('paypal_express_checkout', h(pg_payment_not_current_sentence()));
                        pg_stock_hold_release($stock_hold_order_id);
                        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                        exit();
                    }

                    $post_data =
                        'METHOD=DoExpressCheckoutPayment&' .
                        'VERSION=85.0&' .
                        'USER=' . urlencode(ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_USERNAME) . '&' .
                        'PWD=' . urlencode(ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_PASSWORD) . '&' .
                        'SIGNATURE=' . urlencode(ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_SIGNATURE) . '&' .
                        'TOKEN=' . urlencode($paypal_express_checkout_token) . '&' .
                        'PAYERID=' . urlencode($paypal_express_checkout_payer_id) . '&' .
                        'PAYMENTREQUEST_0_PAYMENTACTION=' . $paypal_express_checkout_paymentaction . '&' .
                        'BUTTONSOURCE=Camelback_Cart_EC&' .
                        $paypal_express_checkout_shipping .
                        $paypal_express_checkout_order_details .
                        'PAYMENTREQUEST_0_AMT=' . sprintf("%01.2lf", $total / 100) . '&' .
                        'PAYMENTREQUEST_0_CURRENCYCODE=' . BASE_CURRENCY_CODE;
                }
                
                $ch = curl_init();
                
                curl_setopt($ch, CURLOPT_URL, $paypal_express_checkout_host);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                pg_curl_tls($ch);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                curl_setopt($ch, CURLOPT_POST, 1);
                
                // if there is a proxy address, then send cURL request through proxy
                if (PROXY_ADDRESS != '') {
                    curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                    curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                    curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                }
                
                $response_data = curl_exec($ch);
                
                $curl_errno = curl_errno($ch);
                $curl_error = curl_error($ch);
                
                unset($ch);
                
                parse_str($response_data, $response);
                
                // if transaction was unsuccessful, prepare error
                if (!$response || (isset($response['L_ERRORCODE0']) == true)) {
                    // if there was a response from PayPal
                    if ($response) {
                        $paypal_express_checkout_error = array('string' => 'Error message from PayPal: {var:1}', 'vars' => array($response['L_LONGMESSAGE0']));

                    // else there was no response, so there was a communication problem
                    } elseif ($curl_errno) {
                        // A cURL error adds its number and message.
                        $paypal_express_checkout_error = array('string' => 'An error occurred while trying to communicate with PayPal. cURL Error Number: {var:1}. cURL Error Message: {var:2}.', 'vars' => array($curl_errno, $curl_error));
                    } else {
                        $paypal_express_checkout_error = array('string' => 'An error occurred while trying to communicate with PayPal.');
                    }

                    // The visitor reads it in the page's language, the site log in the software language.
                    $paypal_express_checkout_error_message = lang($paypal_express_checkout_error);

                    log_activity(pg_log_lang($paypal_express_checkout_error));
                    
                    $liveform->mark_error('paypal_express_checkout', h($paypal_express_checkout_error_message));

                    // send user back to previous screen
                    pg_stock_hold_release($stock_hold_order_id);
                    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                    exit();
                }
                
                // if mode is not paypal_express_checkout_return, then send user to PayPal
                if (($_GET['mode'] ?? '') != 'paypal_express_checkout_return') {
                    if (ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_MODE == 'sandbox') {
                        $paypal_express_checkout_url = 'https://www.sandbox.paypal.com/webscr&cmd=_express-checkout&useraction=commit&token=';
                    } else {
                        $paypal_express_checkout_url = 'https://www.paypal.com/webscr&cmd=_express-checkout&useraction=commit&token=';
                    }
                    
                    // The visitor's return is known by this token, which the order
                    // holds as its payment.
                    pg_payment_express_hold($payment_order_id, $response['TOKEN'] ?? '');
                    $_SESSION['ecommerce']['paypal_express_totals'] = pg_payment_express_totals($_SESSION['ecommerce']['paypal_express_totals'] ?? null, $response['TOKEN'] ?? '', $total);
                    $_SESSION['ecommerce']['paypal_express'] = pg_payment_express_kept($_SESSION['ecommerce']['paypal_express'] ?? null, (int) ($_SESSION['ecommerce']['order_id'] ?? 0), $response['TOKEN'] ?? '');

                    // send user to PayPal
                    header('Location: ' . $paypal_express_checkout_url . $response['TOKEN']);
                    exit();
                    
                // else mode is paypal_express_checkout_return, so get transaction id
                } else {
                    $transaction_id = $response['PAYMENTINFO_0_TRANSACTIONID'];
                }

                break;

            // An offline payment is not charged here.
            case 'Offline Payment':
                break;

            // The allow-list above already rejects any other value, and a driver's method (Pay With
            // Iyzico) is paid by its driver above; refuse to continue rather than completing the
            // order without a charge.
            default:
                $liveform->mark_error('payment_method', lang('The selected payment method is not available.'));
                pg_stock_hold_release($stock_hold_order_id);
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($page_id));
                exit();
        }
    }

    // A key code the special offer code names: the offer code it stands for
    // is written with the order; a single-use one is used up once the order
    // is completed.
    $key_code = pg_order_key_code($special_offer_code);

    $special_offer_values = array();

    if ($key_code && ($key_code['report'] == 'offer_code')) {
        $special_offer_values = array('special_offer_code' => $key_code['offer_code']);
    }
    
    // set order date
    $order_date = time();

    // Unset any existing auto-registration info, from a previous order.  This is important because
    // a user might be submitting multiple orders on behalf of multiple customers, and we don't
    // want the auto-registration info from a previous order to appear on the receipt for a
    // different order/customer.
    unset($_SESSION['software']['auto_registration']);

    // What auto-registration did, for the address book and the receipt.
    $registration = pg_order_auto_register_none();

    // If auto-registration is enabled, or a line grants private access to a folder, which needs an
    // account, and the user is not logged in or is ghosting, then deal with auto-registration.
    // Not for an order that came back from the payment page with its account: it keeps that one, as
    // pg_order_complete_from_payment() does.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

    // On a site that does not say whether an address has an account, a guest's order leaves the
    // same note and receipt for every address, and signs nobody in.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');

    $account_one_answer = !USER_LOGGED_IN && !$ghost && empty($return_customer['user_id']) && pg_account_opening_quiet();
    $account_asked = false;

    if (pg_order_access_opens_account($auto_registration, $products) and (!USER_LOGGED_IN or $ghost) and empty($return_customer['user_id'])) {

        $account_asked = true;

        // The account with the billing e-mail when its address is proven,
        // or a new one when no account has it (none for a blocked address or
        // an account whose address is not proven: the order still goes
        // through as a guest order). This order is connected to it further
        // below.
        $registration = pg_order_auto_register($billing_email_address, $contact_id);
        $user_id = ($registration['user_id'] > 0) ? $registration['user_id'] : '';

        if ($account_one_answer) {
            $_SESSION['software']['auto_registration'] = pg_account_opening_note();
        } elseif ($registration['type'] === 'new') {

            // Remember the account in the session, so the receipt page can
            // name it and give the customer its set password link. A staff
            // member ordering for the customer (ghosting) is not the
            // customer: their receipt page names the account only
            // (pg_order_new_account_link()).
            $registration['account']['ghost'] = (bool) $ghost;
            $registration['account']['kiosk'] = !$ghost && pg_form_account_in_kiosk($_SESSION);
            $_SESSION['software']['auto_registration'] = $registration['account'];

            // If this user is not ghosting, then auto-login user.  We don't want to auto-login the
            // user if they are ghosting, because they probably want to remain logged in to their
            // main account. Nor in kiosk mode, whose browser is the next customer's too: the set
            // password link goes by e-mail (pg_form_account_kiosk_mail()).
            if (!$ghost && !$registration['account']['kiosk']) {

                pg_session_sign_in($registration['user_id'], $registration['username'], 'order');

                // Bind this fresh session to a device token while the device
                // limit is on, so it counts toward the limit and can be signed
                // out from another device. No-op when the limit is off.
                pg_login_set_device_cookie((int) $_SESSION['sessionuserid'], false);
            }
        }
    }

    if ($account_one_answer) {
        $registration['account'] = pg_account_opening_order_entry($registration['account'], $account_asked);
    }

    // The affiliate's commission is a value of the order; its rows are
    // written once the order is completed.
    $affiliate_code = pg_order_submit_affiliate_code(get_affiliate_code(), $order_affiliate_code);
    $affiliate_rate = null;

    if ((AFFILIATE_PROGRAM == true) && ($affiliate_code != '')) {
        $affiliate_rate = pg_order_affiliate_rate($affiliate_code, array(
            'user_id'    => (int) $user_id,
            'contact_id' => (int) $contact_id,
            'email'      => (string) $billing_email_address,
        ));
    }

    if ($affiliate_rate !== null) {
        $commission = pg_order_commission(pg_order_mark_donations($nonrecurring_products, (int) ($_SESSION['ecommerce']['order_id'] ?? 0)), $affiliate_rate, $discount, $subtotal, $gift_card_discount, $total_without_surcharge, $include_tax);
    }
    
    // if Credit/Debit Card payment method was selected, then prepare to update fields in order table for Credit/Debit Card
    if ($liveform->get_field_value('payment_method') == 'Credit/Debit Card') {
        // The card's type, expiry and what pg_card_number_kept() keeps of its
        // number. The security code is never stored. An order with nothing to
        // pay and no subscription asked for no card.
        $card_values = array(
            'card_type' => $card_type ?? '',
            'card_number' => pg_card_number_kept($card_number ?? '', ((string) ECOMMERCE_PAYMENT_GATEWAY !== '') || ($payment_driver !== '') || ($transaction_id != '')),
            'expiration_month' => $expiration_month ?? '',
            'expiration_year' => $expiration_year ?? '',
            'cardholder' => $liveform->get('cardholder') ?? '',
            'card_verification_number' => '',
        );
    } else {
        $card_values = array();
    }

    // If this visitor has a tracking code, then update tracking
    // code in order.  If this visitor does not have a tracking code,
    // then we don't update the tracking code for the order,
    // because we don't want to lose a previous tracking code.

    $tracking_code = get_tracking_code();

    $tracking_values = array();

    if ($tracking_code != '') {
        $tracking_values['tracking_code'] = $tracking_code;
    }

    if (!empty($_SESSION['software']['utm_source'])) {
        $tracking_values += array(
            'utm_source' => $_SESSION['software']['utm_source'] ?? '',
            'utm_medium' => $_SESSION['software']['utm_medium'] ?? '',
            'utm_campaign' => $_SESSION['software']['utm_campaign'] ?? '',
            'utm_term' => $_SESSION['software']['utm_term'] ?? '',
            'utm_content' => $_SESSION['software']['utm_content'] ?? '',
        );
    }


    // An order put on the customer's account is billed to that account
    // (erp_invoice_from_order() reads orders.erp_account_id, the due date
    // comes from the account) and marked, so the job that cancels bank
    // transfers that never arrived leaves it alone. The receipt names the
    // choice the way checkout offered it.
    $erp_values = array();

    if ($erp_on_account && (($erp_open_account = pg_erp_open_account()) !== null)) {
        $erp_values = array('erp_on_account' => '1', 'erp_account_id' => (int) $erp_open_account['id']);
        $_SESSION['ecommerce']['offline_payment_label'] = lang('Put it on my account');

    // A later bank transfer in the same visit is not called that.
    } elseif (($_SESSION['ecommerce']['offline_payment_label'] ?? '') === lang('Put it on my account')) {
        unset($_SESSION['ecommerce']['offline_payment_label']);
    }

    // A recipient charged without tax, and the one that gave up the shipping's
    // minor units (see the totals above), keep the cost the order was charged.
    // A compare-and-set on the cost read above: the payment service's message
    // may complete the order while this return waits on the service
    // (pg_order_complete_from_payment()), and a recipient is lowered once.
    pg_order_shipping_costs_store((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $shipping_costs);

    // Complete the order (includes/fn/order_completion.php): its values, the
    // status, the order number, the legal documents, order.created, the order
    // SMS, and then every stage of the completion, from the key code and the
    // gift cards to the receipt, each line's stock, forms and e-mails, the
    // reward points and the new_order notification. The user id is written
    // again, in case we now have new user info from the auto-registration
    // feature that ran above.
    // paid_at: a gateway-confirmed payment lands when the order is placed; an
    // offline payment has no confirmed moment here, so it stays 0, and so does
    // a payment its service left pending (pg_order_checkout_paid_at()) and a
    // card with no gateway, which the store charges by hand. A gateway that
    // charged the card is paid whether or not it named a transaction.
    $order_method = (string) $liveform->get_field_value('payment_method');
    $order_paid_at = pg_order_card_was_charged($order_method, $nonrecurring_transaction, ($payment_driver !== '') ? $payment_driver : (string) ECOMMERCE_PAYMENT_GATEWAY,
            (string) $payment_status, defined('ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE') && (ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE == 'Authorize'))
        ? (int) $order_date
        : pg_order_checkout_paid_at($order_method, (string) $transaction_id, (string) $payment_status, (int) $order_date);

    // The first order placed on an uncharged card opens the reading of them,
    // before its own e-mails are made.
    if (($order_method === 'Credit/Debit Card') && ((string) $transaction_id === '') && ($order_paid_at === 0) && ($total > 0)) {
        pg_card_charge_open((int) $order_date);
    }

    // The ad services' purchase rows with the buyer's ids (consent read
    // here, in the visitor's request); completion below queues them.
    pg_ad_conversion_payment_step((int) ($_SESSION['ecommerce']['order_id'] ?? 0));

    $order_number = pg_order_complete(
        (int) ($_SESSION['ecommerce']['order_id'] ?? 0),
        array('payment_method' => $liveform->get_field_value('payment_method'))
        + $erp_values
        + $card_values
        + array(
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'shipping' => $shipping,
            'gift_card_discount' => $gift_card_discount,
            'surcharge' => $surcharge,
            'total' => $total,
            'payment_installment' => $payment_installment,
            'installment_charges' => $installment_charge,
            'commission' => $commission,
            'order_date' => $order_date,
            'user_id' => $user_id,
        )
        + (pg_schema_has('orders', 'prices_include_tax') ? array('prices_include_tax' => $include_tax) : array())
        + $special_offer_values
        + array(
            'last_modified_timestamp' => $order_date,
            'transaction_id' => $transaction_id,
            'paid_at' => $order_paid_at,
            'authorization_code' => $authorization_code,
        )
        // The provider that took the payment; none for the gateways that are
        // no drivers, whatever a payment started earlier had written.
        + pg_payment_provider_values($payment_driver)
        + $tracking_values
        + array(
            'affiliate_code' => $affiliate_code,
            'ip_address' => pg_auth_request_address(),
        )
        // The checkout page, once step 11.0.120 has added its column.
        + (pg_schema_has('orders', 'checkout_page_id') ? array('checkout_page_id' => pg_order_checkout_page_id($settings_page_id)) : array()),
        ($payment_return_method !== '')
            ? pg_payment_documents_kept($_SESSION['ecommerce']['payment_documents'] ?? null, (int) ($_SESSION['ecommerce']['order_id'] ?? 0), $legal_types_ticked())['types']
            : $legal_types_ticked(),
        array(
            'lines' => $products,
            'order' => compact(
                'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
                'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state',
                'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number',
                'billing_email_address', 'custom_field_1', 'custom_field_2', 'po_number'),
            'contact_id' => $contact_id,
            'reference_code' => $reference_code,
            'receipt' => array(
                'email' => $order_receipt_email,
                'subject' => $order_receipt_email_subject,
                'format' => $order_receipt_email_format,
                'header' => $order_receipt_email_header,
                'footer' => $order_receipt_email_footer,
                'page_id' => $order_receipt_email_page_id,
            ),
            'new_account' => $registration['account'],
            'auto_registration' => $registration['type'],
            'card_saved' => ($payment_status === 'saved'),
            'card_last4' => ($payment_status === 'saved') ? (string) $payment_answer['card_last4'] : '',
            'key_code' => $key_code,
            'affiliate_rate' => $affiliate_rate,
            'recurring_products' => $recurring_products,
            'created_user_id' => USER_ID,
            'actor' => $_SESSION['sessionusername'] ?? '',
            'visitor_id' => $_SESSION['software']['visitor_id'] ?? 0,
        )
    );

    // An account opened in kiosk mode is handed over by e-mail alone.
    if (!$account_one_answer && !empty($_SESSION['software']['auto_registration']['kiosk'])) {
        $_SESSION['software']['auto_registration'] = pg_form_account_kiosk_mail($_SESSION['software']['auto_registration']);
    }

    // The order is on the account now: the next checkout of the same account
    // may weigh its own order (pg_erp_open_account_refusal() kept the lock).
    if ($erp_values !== array()) {
        erp_credit_unlock((int) $erp_values['erp_account_id']);
    }

    // A placed order is the person's own act: the browser that allowed
    // marketing cookies is tied to the order's contact (visitor journey).
    if ($order_number && ((int) $contact_id > 0)) {
        pg_lead_tie('order', (int) $contact_id, (int) ($_SESSION['ecommerce']['order_id'] ?? 0));
        pg_lead_became('order', (int) $contact_id, (int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    }

    // Another request completed this order first (a second submit of the
    // same checkout): that one does the rest, so this one writes nothing more
    // and shows the receipt.
    if ($order_number === null) {
        $completed_order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

        // The payment service's message may have completed the order first,
        // without the card this return carries: the subscriptions of its
        // recurring lines are made here (rows already made are kept).
        if (($payment_driver !== '') && ($recurring_transaction == TRUE)) {
            pg_subscription_checkout_record($completed_order_id, $payment_driver, $payment_answer, $products);
        }

        pg_lead_order_return($completed_order_id); // the visitor's own browser: tie it, mark the customer

        log_activity(pg_log_lang(array('string' => 'A second checkout of an order that was already completed changed nothing.')) . ' (' . $completed_order_id . ')');

        $_SESSION['ecommerce']['completed_order_id'] = $completed_order_id;
        unset($_SESSION['ecommerce']['order_id']);
        $liveform->remove_form($type_value);

        header('Location: ' . pg_order_next_page_url($page_id, $next_page_id, $completed_order_id));
        exit();
    }

    // The fee the payment service kept becomes the order's payment cost in
    // the Accounting module, in place of the method's typed rate.
    if (($payment_driver !== '') && ($payment_answer['fee'] !== null)) {
        pg_payment_fee_record((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $payment_answer);
    }

    // A payment driver that runs subscriptions itself (recurring mode
    // 'store') gets a subscription per paid recurring line, charged later
    // from the card its payment stored; a line that got none is logged.
    if (($payment_driver !== '') && ($recurring_transaction == TRUE)) {
        pg_subscription_checkout_record((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $payment_driver, $payment_answer, $products);
    }

    // The frozen legacy gateways' recurring profiles need the card the
    // visitor typed, so they stay with this request, after the completion.
    // if a recurring transaction is required
    // and Credit/Debit Card was the selected payment method
    // and there is an active payment gateway, process recurring transactions
    // The gateway is the one that took the payment: the store may have chosen
    // another one while the visitor was at the bank.
    $recurring_gateway = ($payment_driver !== '')
        ? (string) (pg_payment_driver($payment_driver)['gateway'] ?? '')
        : (string) ECOMMERCE_PAYMENT_GATEWAY;

    if (
        ($recurring_transaction == TRUE)
        && ($liveform->get_field_value('payment_method') == 'Credit/Debit Card')
        && ($recurring_gateway != '')
    ) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_recurring_profile.php');

        // prepare for communicating with payment gateway in different ways depending on the selected payment gateway
        switch ($recurring_gateway) {
            case 'Authorize.Net':
                $start_date_format = 'Y-m-d';

                // If the Authorize.Net recurring URL has been set in the config.php file
                // (for an Authorize.Net emulator service), then use it.
                if ((defined('AUTHORIZENET_RECURRING_URL') == true) && (AUTHORIZENET_RECURRING_URL != '')) {
                    $payment_gateway_host = AUTHORIZENET_RECURRING_URL;
                    
                // Otherwise if test mode is enabled, use standard Authorize.net URL for test mode.
                } else if (ECOMMERCE_PAYMENT_GATEWAY_MODE == 'test') {
                    $payment_gateway_host = 'https://apitest.authorize.net/xml/v1/request.api';

                // Otherwise use standard production Authorize.Net URL.
                } else {
                    $payment_gateway_host = 'https://api2.authorize.net/xml/v1/request.api';
                }
                
                break;
                
            case 'First Data Global Gateway':
                $start_date_format = 'Ymd';
                
                break;
            
            case 'PayPal Payflow Pro':
                $start_date_format = 'mdY';
                
                break;
                
            case 'PayPal Payments Pro':
                $start_date_format = 'Y-m-d\TH:i:s.00\Z';
                
                break;
                
            case 'Sage':
                $start_date_format = 'm/d/Y';
                
                break;
        }
        
        // Loop through the recurring products in order to create recurring
        // transaction if necessary.
        foreach ($recurring_products as $product) {

            // If this product's price is less than or equal to 0,
            // then we don't need to create a transaction for it,
            // so skip to the next product.
            if ($product['price'] <= 0) {
                continue;
            }

            $price = $product['price'] * $product['quantity'];
            $tax = $product['tax_total'];
            $amount = $price + pg_order_tax_added($include_tax, $tax);
            
            // prepare values in a certain way for several payment gateways
            if (
                ($recurring_gateway == 'Authorize.Net')
                || ($recurring_gateway == 'First Data Global Gateway')
                || ($recurring_gateway == 'PayPal Payflow Pro')
                || ($recurring_gateway == 'PayPal Payments Pro')
                || ($recurring_gateway == 'Sage')
            ) {
                // convert amount from cents to dollars
                $amount = sprintf("%01.2lf", $amount / 100);
                
                if ($billing_company) {
                    $profile_name = $billing_company;
                } else {
                    $profile_name = $billing_first_name . ' ' . $billing_last_name;
                }
                
                $profile_name .= ' - ' . $order_number;
                
                // if the recurring start date for the order item is less than or equal to today,
                // then the order item was included in non-recurring transaction, so determine actual start date for profile
                if ($product['recurring_start_date'] <= date('Y-m-d')) {
                    switch ($product['recurring_payment_period']) {
                        case 'Monthly':
                            $start_date = date($start_date_format, pg_calendar_days_later(30));
                            break;

                        case 'Weekly':
                            $start_date = date($start_date_format, pg_calendar_days_later(7));
                            break;

                        case 'Every Two Weeks':
                            $start_date = date($start_date_format, pg_calendar_days_later(14));
                            break;

                        case 'Twice every Month':
                            $start_date = date($start_date_format, pg_calendar_days_later(15));
                            break;

                        case 'Every Four Weeks':
                            $start_date = date($start_date_format, pg_calendar_days_later(28));
                            break;

                        case 'Quarterly':
                            $start_date = date($start_date_format, pg_calendar_days_later(90));
                            break;

                        case 'Twice every Year':
                            $start_date = date($start_date_format, pg_calendar_days_later(180));
                            break;

                        case 'Yearly':
                            $start_date = date($start_date_format, pg_calendar_days_later(365));
                            break;
                    }
                    
                // else the recurring start date is greater than today, so figure out start date from start value
                } else {
                    $start_date = date($start_date_format, strtotime($product['recurring_start_date']));
                }
            }
            
            // What the gateway answers about this line's profile; null for one
            // that is asked for none (iyzico, Stripe (classic)).
            $profile_answer = null;
            $response_data = false;
            $curl_errno = 0;
            $curl_error = '';

            // process the recurring transaction differently based on the payment gateway
            switch ($recurring_gateway) {
                case 'Authorize.Net':
                    // get the payment period for the payment period
                    switch ($product['recurring_payment_period']) {
                        case 'Monthly':  // 1 month
                            $payment_period_length = '1';
                            $payment_period_units = 'months';
                            break;
                        
                        case 'Weekly':  // 7 days
                            $payment_period_length = '7';
                            $payment_period_units = 'days';
                            break;
                        
                        case 'Every Two Weeks':  // 14 days
                            $payment_period_length = '14';
                            $payment_period_units = 'days';
                            break;
                        
                        case 'Twice every Month':  // 15 days
                            $payment_period_length = '15';
                            $payment_period_units = 'days';
                            break;
                        
                        case 'Every Four Weeks':  // 28 days
                            $payment_period_length = '28';
                            $payment_period_units = 'days';
                            break;
                        
                        case 'Quarterly':  //  3 months
                            $payment_period_length = '3';
                            $payment_period_units = 'months';
                            break;
                        
                        case 'Twice every Year':  //  6 months
                            $payment_period_length = '6';
                            $payment_period_units = 'months';
                            break;
                        
                        case 'Yearly':  // 12 months
                            $payment_period_length = '12';
                            $payment_period_units = 'months';
                            break;
                    }
                    
                    // if the number of payments is 0, then set number of payments to 9999, because Authorize.Net requires that for unlimited
                    if ($product['recurring_number_of_payments'] == 0) {
                        $number_of_payments = 9999;
                        
                    // else the number of payments is not 0, so set it to the number of payments
                    } else {
                        $number_of_payments = $product['recurring_number_of_payments'];
                    }
                    
                    // prepare the transaction XML
                    // Authorize.Net does not appear to support foreign currencies at the transaction level
                    // so we have not included anything for that.  Maybe they support changing that at the
                    // account/processor level.
                    $transaction_xml =
                        "<?xml version=\"1.0\" encoding=\"utf-8\"?>" .
                        "<ARBCreateSubscriptionRequest xmlns=\"AnetApi/xml/v1/schema/AnetApiSchema.xsd\">" .
                        "<merchantAuthentication>".
                        "<name>" . h(ECOMMERCE_AUTHORIZENET_API_LOGIN_ID) . "</name>".
                        "<transactionKey>" . h(ECOMMERCE_AUTHORIZENET_TRANSACTION_KEY) . "</transactionKey>".
                        "</merchantAuthentication>".
                            "<subscription>".
                            "<name>" . h($profile_name) . "</name>".
                                "<paymentSchedule>".
                                    "<interval>".
                                        "<length>". $payment_period_length . "</length>".
                                        "<unit>". $payment_period_units . "</unit>".
                                    "</interval>".
                                    "<startDate>" . $start_date . "</startDate>".
                                    "<totalOccurrences>". $number_of_payments . "</totalOccurrences>".
                                "</paymentSchedule>".
                                "<amount>". $amount . "</amount>".
                                "<payment>".
                                    "<creditCard>".
                                        "<cardNumber>" . h($card_number) . "</cardNumber>".
                                        "<expirationDate>" . h($expiration_year) . "-" . h($expiration_month) . "</expirationDate>".
                                    "</creditCard>".
                                "</payment>".
                                "<order>".
                                    "<invoiceNumber>" . $order_number . "</invoiceNumber>".
                                    "<description>" . h($profile_name) . "</description>".
                                "</order>".
                                "<customer>".
                                    "<email>" . h($billing_email_address) . "</email>".
                                "</customer>".
                                "<billTo>".
                                    "<firstName>". h($billing_first_name) . "</firstName>".
                                    "<lastName>" . h($billing_last_name) . "</lastName>".
                                    "<company>" . h($billing_company) . "</company>".
                                    "<address>" . h($billing_address_1) . ' ' . h($billing_address_2) . "</address>".
                                    "<city>" . h($billing_city) . "</city>".
                                    "<state>" . h($billing_state) . "</state>".
                                    "<zip>" . h($billing_zip_code) . "</zip>".
                                    "<country>" . h($billing_country) . "</country>".
                                "</billTo>".
                            "</subscription>".
                        "</ARBCreateSubscriptionRequest>";
                    
                    $ch = curl_init();
                    
                    curl_setopt($ch, CURLOPT_URL, $payment_gateway_host);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                    curl_setopt($ch, CURLOPT_HTTPHEADER, Array("Content-Type: text/xml"));
                    curl_setopt($ch, CURLOPT_HEADER, 1);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $transaction_xml);
                    curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                    curl_setopt($ch, CURLOPT_POST, 1);
                    pg_curl_tls($ch);
                    
                    // if there is a proxy address, then send cURL request through proxy
                    if (PROXY_ADDRESS != '') {
                        curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                        curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                    }
                    
                    $response_data = curl_exec($ch);
                    $curl_errno = curl_errno($ch);
                    $curl_error = curl_error($ch);
                    unset($ch);

                    $profile_answer = pg_recurring_profile_answer('Authorize.Net', $response_data);
                    
                    break;
                    
                case 'ClearCommerce':
                    // set frequency
                    switch ($product['recurring_payment_period']) {
                        case 'Monthly':
                            $clearcommerce_OrderFrequencyCycle = 'M';
                            $clearcommerce_OrderFrequencyInterval = '1';
                            break;
                        
                        case 'Weekly':
                            $clearcommerce_OrderFrequencyCycle = 'W';
                            $clearcommerce_OrderFrequencyInterval = '1';
                            break;
                        
                        case 'Every Two Weeks':
                            $clearcommerce_OrderFrequencyCycle = 'W';
                            $clearcommerce_OrderFrequencyInterval = '2';
                            break;
                        
                        case 'Twice every Month':
                            $clearcommerce_OrderFrequencyCycle = 'D';
                            $clearcommerce_OrderFrequencyInterval = '15';
                            break;
                        
                        case 'Every Four Weeks':
                            $clearcommerce_OrderFrequencyCycle = 'W';
                            $clearcommerce_OrderFrequencyInterval = '4';
                            break;
                        
                        case 'Quarterly':
                            $clearcommerce_OrderFrequencyCycle = 'M';
                            $clearcommerce_OrderFrequencyInterval = '3';
                            break;
                        
                        case 'Twice every Year':
                            $clearcommerce_OrderFrequencyCycle = 'M';
                            $clearcommerce_OrderFrequencyInterval = '6';
                            break;
                        
                        case 'Yearly':
                            $clearcommerce_OrderFrequencyCycle = 'M';
                            $clearcommerce_OrderFrequencyInterval = '12';
                            break;
                    }
                    
                    $transaction_xml =
                        '<EngineDocList>
                            <DocVersion>1.0</DocVersion>
                            <EngineDoc>
                                <ContentType>OrderFormDoc</ContentType>
                                <User>
                                    <Name>' . h(ECOMMERCE_CLEARCOMMERCE_USER_ID) . '</Name>
                                    <Password>' . h(ECOMMERCE_CLEARCOMMERCE_PASSWORD) . '</Password>
                                    <Alias>' . h(ECOMMERCE_CLEARCOMMERCE_CLIENT_ID) . '</Alias>
                                </User>
                                <Instructions>
                                    <Pipeline>Payment</Pipeline>
                                </Instructions>
                                <OrderFormDoc>
                                    <Mode>' . $clearcommerce_mode . '</Mode>
                                    <Consumer>
                                        <PaymentMech>
                                            <CreditCard>
                                                <Number>' . $card_number . '</Number>
                                                <Expires DataType="ExpirationDate" Locale="840">' . h($expiration_month) . '/' . h($expiration_year) . '</Expires>
                                                <Cvv2Val>' . h($liveform->get_field_value('card_verification_number')) . '</Cvv2Val>
                                                <Cvv2Indicator>1</Cvv2Indicator>
                                            </CreditCard>
                                        </PaymentMech>
                                        <BillTo>
                                            <Location>
                                                <Address>
                                                    <Name>' . h($billing_first_name) . ' ' . h($billing_last_name) . '</Name>
                                                    <Company>' . h($billing_company) . '</Company>
                                                    <Street1>' . h($billing_address_1) . '</Street1>
                                                    <Street2>' . h($billing_address_2) . '</Street2>
                                                    <City>' . h($billing_city) . '</City>
                                                    <StateProv>' . h($billing_state) . '</StateProv>
                                                    <PostalCode>' . h($billing_zip_code) . '</PostalCode>
                                                    <Country>' . get_country_number($billing_country) . '</Country>
                                                </Address>
                                            </Location>
                                        </BillTo>
                                    </Consumer>
                                    <Transaction>
                                        <Type>' . $clearcommerce_type . '</Type>
                                        <CurrentTotals>
                                            <Totals>
                                                <Total DataType="Money" Currency="' . $clearcommerce_currency_code . '">' . $amount . '</Total>
                                            </Totals>
                                        </CurrentTotals>
                                    </Transaction>
                                    <PbOrder>
                                        <OrderType DataType="S32">0</OrderType>
                                        <TotalNumberPayments DataType="S32">' . $product['recurring_number_of_payments'] . '</TotalNumberPayments>
                                        <OrderFrequencyCycle>' . $clearcommerce_OrderFrequencyCycle . '</OrderFrequencyCycle>
                                        <OrderFrequencyInterval DataType="S32">' . $clearcommerce_OrderFrequencyInterval . '</OrderFrequencyInterval>
                                    </PbOrder>
                                </OrderFormDoc>
                            </EngineDoc>
                        </EngineDocList>';
                    
                    $ch = curl_init();
                    
                    curl_setopt($ch, CURLOPT_URL, $payment_gateway_host);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                    pg_curl_tls($ch);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, 'CLRCMRC_XML=' . urlencode($transaction_xml));
                    curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                    curl_setopt($ch, CURLOPT_POST, 1);
                    
                    // if there is a proxy address, then send cURL request through proxy
                    if (PROXY_ADDRESS != '') {
                        curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                        curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                    }
                    
                    $response_data = curl_exec($ch);
                    $curl_errno = curl_errno($ch);
                    $curl_error = curl_error($ch);
                    unset($ch);

                    $profile_answer = pg_recurring_profile_answer('ClearCommerce', $response_data);
                    
                    break;
                    
                case 'First Data Global Gateway':
                    // Get the numerical portion of the 1st billing address.
                    preg_match('/[0-9]+/', $billing_address_1, $matches);
                    $avs_address_number = $matches[0];
                    
                    // set frequency
                    switch ($product['recurring_payment_period']) {
                        case 'Monthly':
                            $first_data_global_gateway_periodicity = 'monthly';
                            break;
                        
                        case 'Weekly':
                            $first_data_global_gateway_periodicity = 'weekly';
                            break;
                        
                        case 'Every Two Weeks':
                            $first_data_global_gateway_periodicity = 'biweekly';
                            break;
                        
                        case 'Twice every Month':
                            $first_data_global_gateway_periodicity = 'd15';
                            break;
                        
                        case 'Every Four Weeks':
                            $first_data_global_gateway_periodicity = 'w4';
                            break;
                        
                        case 'Quarterly':
                            $first_data_global_gateway_periodicity = 'm3';
                            break;
                        
                        case 'Twice every Year':
                            $first_data_global_gateway_periodicity = 'm6';
                            break;
                        
                        case 'Yearly':
                            $first_data_global_gateway_periodicity = 'yearly';
                            break;
                    }
                    
                    // Build the transaction XML
                    $transaction_xml =
                        '<order>
                            <billing>
                                <name>' . h($billing_first_name) . ' ' . h($billing_last_name) . '</name>
                                <company>' . h($billing_company) . '</company>
                                <address1>' . h($billing_address_1) . '</address1>
                                <address2>' . h($billing_address_2) . '</address2>
                                <city>' . h($billing_city) . '</city>
                                <state>' . h($billing_state) . '</state>
                                <zip>' . h($billing_zip_code) . '</zip>
                                <country>' . h($billing_country) . '</country>
                                <phone>' . h($billing_phone_number) . '</phone>
                                <fax>' . h($billing_fax_number) . '</fax>
                                <email>' . h($billing_email_address) . '</email>
                                <addrnum>' . $avs_address_number . '</addrnum>
                            </billing>
                            <transactiondetails>
                                <ip>' . h(pg_auth_request_address()) . '</ip>
                            </transactiondetails>
                            <orderoptions>
                                <ordertype>' . $first_data_global_gateway_type . '</ordertype>
                                <result>' . $first_data_global_gateway_mode . '</result>
                            </orderoptions>
                            <payment>
                                <tax>' . $tax / 100 . '</tax>
                                <chargetotal>' . $amount . '</chargetotal>
                            </payment>
                            <periodic>
                                <action>SUBMIT</action>
                                <installments>' . $product['recurring_number_of_payments'] . '</installments>
                                <threshold>3</threshold>
                                <startdate>' . $start_date . '</startdate>
                                <periodicity>' . $first_data_global_gateway_periodicity . '</periodicity>
                            </periodic>
                            <creditcard>
                                <cardnumber>' . $card_number . '</cardnumber>
                                <cardexpmonth>' . h($expiration_month) . '</cardexpmonth>
                                <cardexpyear>' .  h(mb_substr($expiration_year, -2)) . '</cardexpyear>
                                <cvmvalue>' .  h($liveform->get_field_value('card_verification_number')) . '</cvmvalue>
                                <cvmindicator>provided</cvmindicator>
                            </creditcard>
                            <merchantinfo>
                                <configfile>' . h(ECOMMERCE_FIRST_DATA_GLOBAL_GATEWAY_STORE_NUMBER) . '</configfile>
                            </merchantinfo>
                        </order>';

                    $ch = curl_init();
                    
                    curl_setopt($ch, CURLOPT_URL, 'https://secure.linkpt.net:1129');
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                    // Setup an SSL connection using the supplied .pem file from First Data Global Gateway
                    curl_setopt($ch, CURLOPT_SSLCERT, FILE_DIRECTORY_PATH . '/' . ECOMMERCE_FIRST_DATA_GLOBAL_GATEWAY_PEM_FILE_NAME);
                    pg_curl_tls($ch);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $transaction_xml);
                    curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                    curl_setopt($ch, CURLOPT_POST, 1);
                    
                    // if there is a proxy address, then send cURL request through proxy
                    if (PROXY_ADDRESS != '') {
                        curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                        curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                    }
                    
                    $response_data = curl_exec($ch);
                    $curl_errno = curl_errno($ch);
                    $curl_error = curl_error($ch);
                    unset($ch);

                    $profile_answer = pg_recurring_profile_answer('First Data Global Gateway', $response_data);
                    
                    break;
                    
                case 'PayPal Payflow Pro':
                    // get the Verisign payment period code for the payment period
                    switch ($product['recurring_payment_period']) {
                        case 'Monthly':  // 1 month
                            $payment_period = 'MONT';
                            break;

                        case 'Weekly':  // 7 days
                            $payment_period = 'WEEK';
                            break;

                        case 'Every Two Weeks':  // 14 days
                            $payment_period = 'BIWK';
                            break;

                        case 'Twice every Month':  // 15 days
                            $payment_period = 'SMMO';
                            break;

                        case 'Every Four Weeks':  // 28 days
                            $payment_period = 'FRWK';
                            break;

                        case 'Quarterly':  //  3 months
                            $payment_period = 'QTER';
                            break;

                        case 'Twice every Year':  //  6 months
                            $payment_period = 'SMYR';
                            break;

                        case 'Yearly':  // 12 months
                            $payment_period = 'YEAR';
                            break;
                    }
                    
                    $transaction_values = array(
                        'PARTNER' => ECOMMERCE_PAYPAL_PAYFLOW_PRO_PARTNER,
                        'VENDOR'  => ECOMMERCE_PAYPAL_PAYFLOW_PRO_MERCHANT_LOGIN,
                        'USER'    => $payment_gateway_user,
                        'PWD'     => ECOMMERCE_PAYPAL_PAYFLOW_PRO_PASSWORD,
                        'TRXTYPE' => 'R',
                        'TENDER'  => 'C',
                        'ACTION'  => 'A',
                        'PROFILENAME' => $profile_name,
                        'AMT'     => $amount,
                        'CURRENCY' => BASE_CURRENCY_CODE,
                        'TAXAMT'  => sprintf("%01.2lf", $tax / 100),
                        'ACCT'    => $card_number,
                        'EXPDATE' => $expiration_month . mb_substr($expiration_year, -2),
                        'CVV2'    => $liveform->get_field_value('card_verification_number'),
                        'START'   => $start_date,
                        'TERM'    => $product['recurring_number_of_payments'],
                        'PAYPERIOD' => $payment_period,
                        'FIRSTNAME' => $billing_first_name,
                        'LASTNAME' => $billing_last_name,
                        'COMPANYNAME' => $billing_company,
                        'EMAIL' =>   $billing_email_address,
                        'STREET'  => $billing_address_1 . ' ' . $billing_address_2,
                        'CITY'    => $billing_city,
                        'STATE'    => $billing_state,
                        'ZIP'     => $billing_zip_code,
                        'COUNTRY' => $billing_country,
                        'COMMENT1' => $profile_name);
                    
                    // process the PayPal Payflow Pro transaction differently based on communication method
                    switch ($payment_gateway_communication_method) {
                        case 'curl':
                            $current_time_parts = gettimeofday();
                            $request_id = md5($current_time_parts['sec'] . '.' . $current_time_parts['usec']);
                            
                            $headers =
                                array(
                                    'Content-Type: text/namevalue',
                                    'X-VPS-VIT-Client-Certification-Id: 978cd78328cf44d58863f98e863f64dd',
                                    'X-VPS-Request-ID: ' . $request_id
                                );
                            
                            $post_data = '';
                            
                            foreach ($transaction_values as $name => $value) {
                                if ($post_data) {
                                    $post_data .= '&';
                                }
                                
                                $value = str_replace('"', '', $value);
                                
                                $post_data .= $name . '[' . strlen($value) . ']' . '=' . $value;
                            }
                            
                            $ch = curl_init();
                            
                            curl_setopt($ch, CURLOPT_URL, $payment_gateway_host);
                            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
                            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/4.0 (compatible; MSIE 5.01; Windows NT 5.0)');
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                            curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                            pg_curl_tls($ch);
                            curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                            curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                            curl_setopt($ch, CURLOPT_POST, 1);
                            
                            // if there is a proxy address, then send cURL request through proxy
                            if (PROXY_ADDRESS != '') {
                                curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                                curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                                curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                            }
                            
                            $response_data = curl_exec($ch);
                            $curl_errno = curl_errno($ch);
                            $curl_error = curl_error($ch);
                            unset($ch);
                            
                            break;
                            
                        case 'payflow pro com object':
                            $post_data = '';
                            
                            foreach ($transaction_values as $name => $value) {
                                if ($post_data) {
                                    $post_data .= '&';
                                }
                                
                                $value = str_replace('"', '', $value);
                                
                                $post_data .= $name . '[' . strlen($value) . ']' . '=' . $value;
                            }
                            
                            $payflowpro = new COM("PFProCOMControl.PFProCOMControl.1");

                            $context = $payflowpro->CreateContext($payment_gateway_host, 443, 30, '', 0, '', '');
                            $response_data = $payflowpro->SubmitTransaction($context, $post_data, strlen($post_data));
                            $payflowpro->DestroyContext($context);
                            
                            break;
                            
                        case 'pfpro extension':
                            $response_data = pfpro_process($transaction_values, $payment_gateway_host, 443, 30);
                            
                            break;
                    }

                    $profile_answer = pg_recurring_profile_answer('PayPal Payflow Pro', $response_data);
                    
                    break;
                    
                case 'PayPal Payments Pro':
                    // get the payment period and frequency for the payment profile
                    switch ($product['recurring_payment_period']) {
                        case 'Monthly':  // 1 month
                            $payment_period = 'Month';
                            $payment_frequency = '1';
                            break;

                        case 'Weekly':  // 1 week
                            $payment_period = 'Week';
                            $payment_frequency = '1';
                            break;

                        case 'Every Two Weeks':  // 2 weeks
                            $payment_period = 'Week';
                            $payment_frequency = '2';
                            break;

                        case 'Twice every Month':  // 2 weeks
                            $payment_period = 'Week';
                            $payment_frequency = '2';
                            break;

                        case 'Every Four Weeks':  // 4 weeks
                            $payment_period = 'Week';
                            $payment_frequency = '4';
                            break;

                        case 'Quarterly':  //  3 months
                            $payment_period = 'Month';
                            $payment_frequency = '3';
                            break;

                        case 'Twice every Year':  //  6 months
                            $payment_period = 'Month';
                            $payment_frequency = '6';
                            break;

                        case 'Yearly':  // 1 year
                            $payment_period = 'Year';
                            $payment_frequency = '1';
                            break;
                    }
                    
                    // Setup the transaction values
                    $transaction_values = array(
                        'METHOD' => 'CreateRecurringPaymentsProfile',
                        'VERSION' => '50.0',
                        'PWD' => ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_PASSWORD,
                        'USER' => ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_USERNAME,
                        'SIGNATURE' => ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_SIGNATURE,
                        'SUBSCRIBERNAME' => $billing_first_name . ' ' . $billing_last_name,
                        'EMAIL' =>   $billing_email_address,
                        'PROFILESTARTDATE' => $start_date,
                        'PROFILEREFERENCE' => $profile_name,
                        'DESC' => $product['short_description'],
                        'BILLINGPERIOD' => $payment_period,
                        'BILLINGFREQUENCY' => $payment_frequency,
                        'TOTALBILLINGCYCLES' => $product['recurring_number_of_payments'],
                        'AMT' => sprintf("%01.2lf", $price / 100),
                        'TAXAMT'  => sprintf("%01.2lf", $tax / 100),
                        'CREDITCARDTYPE' => $credit_card_type,
                        'ACCT' => $card_number,
                        'EXPDATE' => $expiration_month . $expiration_year,
                        'CVV2' => $liveform->get_field_value('card_verification_number'),
                        'FIRSTNAME' => $billing_first_name,
                        'LASTNAME' => $billing_last_name,
                        'STREET' => $billing_address_1 . ' ' . $billing_address_2, // using STREET instead of STREET1 and STREET2 because they do not appear to work correctly, even though API says they should
                        'CITY' => $billing_city,
                        'STATE' => $billing_state,
                        'ZIP' => $billing_zip_code,
                        'COUNTRYCODE' => $billing_country,
                        'CURRENCYCODE' => BASE_CURRENCY_CODE);
                    
                    $post_data = '';
                    
                    // Place the transaction values into the correct format
                    foreach ($transaction_values as $name => $value) {
                        if ($post_data) {
                            $post_data .= '&';
                        }
                        
                        $value = str_replace('"', '', $value);
                        
                        $post_data .= $name . '=' . urlencode($value);
                    }
                    
                    $ch = curl_init();
                    
                    curl_setopt($ch, CURLOPT_URL, $payment_gateway_host);
                    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/4.0 (compatible; MSIE 5.01; Windows NT 5.0)');
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                    pg_curl_tls($ch);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                    curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                    curl_setopt($ch, CURLOPT_POST, 1);
                    
                    // if there is a proxy address, then send cURL request through proxy
                    if (PROXY_ADDRESS != '') {
                        curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                        curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                    }
                    
                    $response_data = curl_exec($ch);
                    $curl_errno = curl_errno($ch);
                    $curl_error = curl_error($ch);
                    unset($ch);
                    
                    $profile_answer = pg_recurring_profile_answer('PayPal Payments Pro', $response_data);
                    
                    // if a recurring profile id was returned, then set recurring profile id for order item
                    if ($profile_answer['state'] === 'made') {
                        $query =
                            "UPDATE order_items
                            SET
                                recurring_profile_id = ?,
                                recurring_profile_enabled = '1'
                            WHERE id = ?";
                        $result = db_q($query, array($profile_answer['profile_id'], (string) $product['order_item_id'])) or output_error('Query failed.');
                    }
                    
                    break;

                case 'Iyzipay':
                
                    // This product is configured for recurring payments.
                    // Iyzipay does not use recurring profile IDs like PayPal.
                    // Instead, we rely on stored card tokens for future charges.
                
                    // Mark the order item as recurring-enabled
                    $query = "
                        UPDATE order_items
                        SET recurring_profile_enabled = '1'
                        WHERE id = ?";
                    $result = db_q($query, array((string) $product['order_item_id'])) or output_error('Query failed.');
                
                    break;


                case 'Sage':
                    $sage_shipping_recipient = '';
                    $sage_shipping_address = '';
                    $sage_shipping_city = '';
                    $sage_shipping_state = '';
                    $sage_shipping_zip = '';
                    $sage_shipping_country = '';
                    
                    // if this order item is part of a ship to, then get shipping information
                    if ($product['ship_to_id'] != 0) {
                        $query =
                            "SELECT
                                first_name,
                                last_name,
                                address_1,
                                address_2,
                                city,
                                state,
                                zip_code,
                                country
                            FROM ship_tos
                            WHERE id = ?";
                        $result = db_q($query, array((string) $product['ship_to_id'])) or output_error('Query failed.');
                        $row = mysqli_fetch_assoc($result);
                        
                        $sage_shipping_recipient = $row['first_name'] . ' ' . $row['last_name'];
                        $sage_shipping_address = $row['address_1'] . ' ' . $row['address_2'];
                        $sage_shipping_city = $row['city'];
                        $sage_shipping_state = $row['state'];
                        $sage_shipping_zip = $row['zip_code'];
                        $sage_shipping_country = $row['country'];
                    }
                    
                    // create recurring customer
                    
                    // all of these fields are required to be sent even though some do not have values
                    $transaction_values = array(
                        'M_ID' => ECOMMERCE_SAGE_MERCHANT_ID,
                        'M_KEY' => ECOMMERCE_SAGE_MERCHANT_KEY,
                        'CUSTOMER_TYPE' => '1', // "1" is Active and "0" is Inactive.
                        'FIRST_NAME' => $billing_first_name,
                        'LAST_NAME' => $billing_last_name,
                        'ADDRESS' => $billing_address_1 . ' ' . $billing_address_2,
                        'CITY' => $billing_city,
                        'STATE' => $billing_state,
                        'ZIP' => $billing_zip_code,
                        'COUNTRY' => $billing_country,
                        'TELEPHONE' => $billing_phone_number,
                        'FAX' => $billing_fax_number,
                        'EMAIL_ADDRESS' => $billing_email_address,
                        'SHIPPING_RECIPIENT' => $sage_shipping_recipient,
                        'SHIPPING_ADDRESS' => $sage_shipping_address,
                        'SHIPPING_CITY' => $sage_shipping_city,
                        'SHIPPING_STATE' => $sage_shipping_state,
                        'SHIPPING_ZIP' => $sage_shipping_zip,
                        'SHIPPING_COUNTRY' => $sage_shipping_country,
                        'HOLD' => '0', // we don't know what this is
                        'HOLD_MESSAGE' => '', // we don't know what this is
                        'REFERENCE' => $order_number
                    );
                    
                    $post_data = '';
                    
                    foreach ($transaction_values as $name => $value) {
                        if ($post_data) {
                            $post_data .= '&';
                        }
                        
                        $post_data .= $name . '=' . urlencode($value);
                    }
                    
                    // Setup cURL options.
                    $ch = curl_init();
                    curl_setopt($ch, CURLOPT_URL, 'https://www.sagepayments.net/web_services/vterm_extensions/recurring.asmx/CREATE_RECURRING_CUSTOMER');
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                    pg_curl_tls($ch);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                    curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                    curl_setopt($ch, CURLOPT_POST, 1);
                    
                    // if there is a proxy address, then send cURL request through proxy
                    if (PROXY_ADDRESS != '') {
                        curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                        curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                    }
                    
                    $response_data = curl_exec($ch);
                    
                    $curl_errno = curl_errno($ch);
                    $curl_error = curl_error($ch);
                    
                    unset($ch);
                    
                    $profile_answer = pg_recurring_profile_answer('Sage', $response_data, 'CUSTOMER_ID');
                    
                    // if there was not an error, then get customer ID and continue with the rest of the recurring transactions
                    if ($profile_answer['state'] === 'made') {
                        // get customer ID
                        preg_match('/<CUSTOMER_ID>(.*?)<\/CUSTOMER_ID>/', $response_data, $matches);
                        $sage_customer_id = $matches[1];
                        
                        $sage_group_id = $product['sage_group_id'];
                        
                        // if this order item's product does not have a Sage group ID, then create recurring group
                        if ($sage_group_id == 0) {
                            // create recurring group
                            
                            $transaction_values = array(
                                'M_ID' => ECOMMERCE_SAGE_MERCHANT_ID,
                                'M_KEY' => ECOMMERCE_SAGE_MERCHANT_KEY,
                                'GROUP_DESCRIPTION' => $profile_name
                            );
                            
                            $post_data = '';
                            
                            foreach ($transaction_values as $name => $value) {
                                if ($post_data) {
                                    $post_data .= '&';
                                }
                                
                                $post_data .= $name . '=' . urlencode($value);
                            }
                            
                            // Setup cURL options.
                            $ch = curl_init();
                            curl_setopt($ch, CURLOPT_URL, 'https://www.sagepayments.net/web_services/vterm_extensions/recurring.asmx/CREATE_RECURRING_GROUP');
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                            curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                            pg_curl_tls($ch);
                            curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                            curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                            curl_setopt($ch, CURLOPT_POST, 1);
                            
                            // if there is a proxy address, then send cURL request through proxy
                            if (PROXY_ADDRESS != '') {
                                curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                                curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                                curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                            }
                            
                            $response_data = curl_exec($ch);
                            
                            $curl_errno = curl_errno($ch);
                            $curl_error = curl_error($ch);
                            
                            unset($ch);
                            
                            $profile_answer = pg_recurring_profile_answer('Sage', $response_data, 'GROUP_ID');
                            
                            // if there was not an error, then get group ID
                            if ($profile_answer['state'] === 'made') {
                                // get customer ID
                                preg_match('/<GROUP_ID>(.*?)<\/GROUP_ID>/', $response_data, $matches);
                                $sage_group_id = $matches[1];
                            }
                        }
                        
                        // if there was not an error getting/creating the group, then continue with the rest of the recurring transactions
                        if ($profile_answer['state'] === 'made') {
                            // create either a monthly or daily schedule based on the payment period
                            switch ($product['recurring_payment_period']) {
                                case 'Monthly':
                                case 'Quarterly':
                                case 'Twice every Year':
                                case 'Yearly':
                                    // create recurring monthly schedule
                                    
                                    $sage_monthly_interval = '';
                                    
                                    // set monthly interval differently based on the payment period
                                    switch ($product['recurring_payment_period']) {
                                        case 'Monthly':
                                            $sage_monthly_interval = '1';
                                            break;
                                            
                                        case 'Quarterly':
                                            $sage_monthly_interval = '3';
                                            break;
                                        
                                        case 'Twice every Year':
                                            $sage_monthly_interval = '6';
                                            break;
                                        
                                        case 'Yearly':
                                            $sage_monthly_interval = '12';
                                            break;
                                    }
                                    
                                    $start_date_parts = explode('/', $start_date);
                                    $sage_day_of_month = $start_date_parts[1];
                                    
                                    // all of these fields are required to be sent even though some do not have values
                                    $transaction_values = array(
                                        'M_ID' => ECOMMERCE_SAGE_MERCHANT_ID,
                                        'M_KEY' => ECOMMERCE_SAGE_MERCHANT_KEY,
                                        'SCHEDULE_DESCRIPTION' => $profile_name . ' - ' . $product['recurring_payment_period'],
                                        'MONTHLY_INTERVAL' => $sage_monthly_interval,
                                        'DAY_OF_MONTH' => $sage_day_of_month,
                                        'NON_BUSINESS_DAYS' => '2', // that day (not before or after)
                                        'START_OFFSET' => '0' // we don't know what this is
                                    );
                                    
                                    $post_data = '';
                                    
                                    foreach ($transaction_values as $name => $value) {
                                        if ($post_data) {
                                            $post_data .= '&';
                                        }
                                        
                                        $post_data .= $name . '=' . urlencode($value);
                                    }
                                    
                                    // Setup cURL options.
                                    $ch = curl_init();
                                    curl_setopt($ch, CURLOPT_URL, 'https://www.sagepayments.net/web_services/vterm_extensions/recurring.asmx/CREATE_RECURRING_MONTHLY_SCHEDULE');
                                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                                    curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                                    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                                    pg_curl_tls($ch);
                                    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                                    curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                                    curl_setopt($ch, CURLOPT_POST, 1);
                                    
                                    // if there is a proxy address, then send cURL request through proxy
                                    if (PROXY_ADDRESS != '') {
                                        curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                                        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                                        curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                                    }
                                    
                                    $response_data = curl_exec($ch);
                                    
                                    $curl_errno = curl_errno($ch);
                                    $curl_error = curl_error($ch);
                                    
                                    unset($ch);
                                    
                                    $profile_answer = pg_recurring_profile_answer('Sage', $response_data, 'SCHEDULE_ID');
                                    
                                    // if there was not an error, then get schedule ID
                                    if ($profile_answer['state'] === 'made') {
                                        preg_match('/<SCHEDULE_ID>(.*?)<\/SCHEDULE_ID>/', $response_data, $matches);
                                        $sage_schedule_id = $matches[1];
                                    }
                                    
                                    break;
                                    
                                case 'Weekly':
                                case 'Every Two Weeks':
                                case 'Twice every Month':
                                case 'Every Four Weeks':
                                    // create recurring daily schedule
                                    
                                    $sage_daily_interval = '';
                                    
                                    // set daily interval differently based on the payment period
                                    switch ($product['recurring_payment_period']) {
                                        case 'Weekly':
                                            $sage_daily_interval = '7';
                                            break;
                                            
                                        case 'Every Two Weeks':
                                            $sage_daily_interval = '14';
                                            break;
                                        
                                        case 'Twice every Month':
                                            $sage_daily_interval = '15';
                                            break;
                                        
                                        case 'Every Four Weeks':
                                            $sage_daily_interval = '28';
                                            break;
                                    }
                                    
                                    $transaction_values = array(
                                        'M_ID' => ECOMMERCE_SAGE_MERCHANT_ID,
                                        'M_KEY' => ECOMMERCE_SAGE_MERCHANT_KEY,
                                        'SCHEDULE_DESCRIPTION' => $profile_name . ' - ' . $product['recurring_payment_period'],
                                        'DAILY_INTERVAL' => $sage_daily_interval,
                                        'START_DATE' => $start_date,
                                        'NON_BUSINESS_DAYS' => '2' // that day (not before or after)
                                    );
                                    
                                    $post_data = '';
                                    
                                    foreach ($transaction_values as $name => $value) {
                                        if ($post_data) {
                                            $post_data .= '&';
                                        }
                                        
                                        $post_data .= $name . '=' . urlencode($value);
                                    }
                                    
                                    // Setup cURL options.
                                    $ch = curl_init();
                                    curl_setopt($ch, CURLOPT_URL, 'https://www.sagepayments.net/web_services/vterm_extensions/recurring.asmx/CREATE_RECURRING_DAILY_SCHEDULE');
                                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                                    curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                                    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                                    pg_curl_tls($ch);
                                    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                                    curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                                    curl_setopt($ch, CURLOPT_POST, 1);
                                    
                                    // if there is a proxy address, then send cURL request through proxy
                                    if (PROXY_ADDRESS != '') {
                                        curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                                        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                                        curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                                    }
                                    
                                    $response_data = curl_exec($ch);
                                    
                                    $curl_errno = curl_errno($ch);
                                    $curl_error = curl_error($ch);
                                    
                                    unset($ch);
                                    
                                    $profile_answer = pg_recurring_profile_answer('Sage', $response_data, 'SCHEDULE_ID');
                                    
                                    // if there was not an error, then get schedule ID
                                    if ($profile_answer['state'] === 'made') {
                                        preg_match('/<SCHEDULE_ID>(.*?)<\/SCHEDULE_ID>/', $response_data, $matches);
                                        $sage_schedule_id = $matches[1];
                                    }
                                    
                                    break;
                            }
                            
                            // if there was not an error creating schedule, then continue to process the final recurring transaction
                            if ($profile_answer['state'] === 'made') {
                                // create recurring bankcard payer and transaction
                                
                                // if the number of payments is 0, then set values so recurring profile does not expire
                                if ($product['recurring_number_of_payments'] == 0) {
                                    $sage_times_to_process = '0';
                                    $sage_indefinite = '1';
                                    
                                // else the number of payments is not 0, so set values so recurring profile will expire
                                } else {
                                    $sage_times_to_process = $product['recurring_number_of_payments'];
                                    $sage_indefinite = '0';
                                }
                                
                                $transaction_values = array(
                                    'M_ID' => ECOMMERCE_SAGE_MERCHANT_ID,
                                    'M_KEY' => ECOMMERCE_SAGE_MERCHANT_KEY,
                                    'ACTIVE' => '1',
                                    'CUSTOMER_ID' => $sage_customer_id,
                                    'FIRST_NAME' => $billing_first_name,
                                    'LAST_NAME' => $billing_last_name,
                                    'ADDRESS' => $billing_address_1 . ' ' . $billing_address_2,
                                    'CITY' => $billing_city,
                                    'STATE' => $billing_state,
                                    'ZIP' => $billing_zip_code,
                                    'COUNTRY' => $billing_country,
                                    'EMAIL_ADDRESS' => $billing_email_address,
                                    'SHIPPING_RECIPIENT' => $sage_shipping_recipient,
                                    'SHIPPING_ADDRESS' => $sage_shipping_address,
                                    'SHIPPING_CITY' => $sage_shipping_city,
                                    'SHIPPING_STATE' => $sage_shipping_state,
                                    'SHIPPING_ZIP' => $sage_shipping_zip,
                                    'SHIPPING_COUNTRY' => $sage_shipping_country,
                                    'CARDNUMBER' => $card_number,
                                    'CARD_EXP_MONTH' => $expiration_month,
                                    'CARD_EXP_YEAR' => mb_substr($expiration_year, -2),
                                    'GROUP_ID' => $sage_group_id,
                                    'SCHEDULE_ID' => $sage_schedule_id,
                                    'AMOUNT' => $amount,
                                    'T_CODE' => $sage_transaction_type,
                                    'TIMES_TO_PROCESS' => $sage_times_to_process,
                                    'INDEFINITE' => $sage_indefinite,
                                    'REFERENCE' => $order_number,
                                    'START_DATE' => $start_date
                                );
                                
                                $post_data = '';
                                
                                foreach ($transaction_values as $name => $value) {
                                    if ($post_data) {
                                        $post_data .= '&';
                                    }
                                    
                                    $post_data .= $name . '=' . urlencode($value);
                                }
                                
                                // Setup cURL options.
                                $ch = curl_init();
                                curl_setopt($ch, CURLOPT_URL, 'https://www.sagepayments.net/web_services/vterm_extensions/recurring.asmx/CREATE_RECURRING_BANKCARD_PAYER_AND_TRANSACTION');
                                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                                curl_setopt($ch, CURLOPT_TIMEOUT, 300);
                                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
                                pg_curl_tls($ch);
                                curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
                                curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
                                curl_setopt($ch, CURLOPT_POST, 1);
                                
                                // if there is a proxy address, then send cURL request through proxy
                                if (PROXY_ADDRESS != '') {
                                    curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
                                    curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
                                    curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
                                }
                                
                                $response_data = curl_exec($ch);
                                
                                $curl_errno = curl_errno($ch);
                                $curl_error = curl_error($ch);
                                
                                unset($ch);
                                
                                $profile_answer = pg_recurring_profile_answer('Sage', $response_data);
                            }
                        }
                    }
                    
                    break;
            }

            // The order is paid and stands: the store hears that this line
            // has no profile, or that it may have none.
            if (($profile_answer !== null) && ($profile_answer['state'] !== 'made')) {
                pg_recurring_profile_tell((int) ($_SESSION['ecommerce']['order_id'] ?? 0), pg_recurring_profile_message(
                    $recurring_gateway, $order_number,
                    (string) (($product['short_description'] != '') ? $product['short_description'] : $product['product_name']),
                    $profile_answer, pg_recurring_profile_secrets($card_number ?? '', $liveform->get_field_value('card_verification_number')),
                    $curl_errno, $curl_error));
            }
        }
    }

    // store order id as completed order id so it can be found by order receipt screen
    $_SESSION['ecommerce']['completed_order_id'] = ($_SESSION['ecommerce']['order_id'] ?? '');

    // Add values to session for order number and total so they can be easily accessed
    // for outputting to conversion tracking JavaScript services and etc.
    $_SESSION['software']['order_number'] = $order_number;
    $_SESSION['software']['order_total'] = sprintf("%01.2lf", $total / 100);

    // If hooks are enabled and there is post-save hook code, then run it.
    if ((defined('PHP_REGIONS') and PHP_REGIONS) && ($post_save_hook_code != '')) {
        pg_page_cache_mark_dirty();
        eval(prepare_for_eval($post_save_hook_code));
    }
    
    // Capture the just-completed order id BEFORE clearing the cart session
    // so we can pass it to the receipt page via `?order_id=N`. Designers can
    // drop an `order_view` system widget on the configured next_page to show
    // the order summary; without the query string the widget renders empty.
    $completed_order_id = (int)($_SESSION['ecommerce']['order_id'] ?? 0);

    // A store that invoices paid orders on their own (ERP settings) gets this
    // one's invoice once the customer has been answered, so the redirect to
    // the receipt never waits for it. The ERP decides whether the order is
    // paid: a confirmed gateway payment, the customer's account, or nothing
    // left to pay.
    pg_erp_auto_invoice($completed_order_id, 'order_paid', true);

    // remove order id from session so shopping cart is emptied, in case user tries to shop again
    unset($_SESSION['ecommerce']['order_id']);

    // remove liveform because software does not need it anymore
    $liveform->remove_form($type_value);

    // send user to next page (with ?order_id=N for the order_view widget), or
    // to the site's receipt page when that page is gone
    header('Location: ' . pg_order_next_page_url($page_id, $next_page_id, $completed_order_id));
}