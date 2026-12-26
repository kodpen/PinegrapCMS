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

// An order with a File Upload field posts multipart: a body over
// post_max_size arrives empty and would read as a missing token.
pg_upload_refuse_discarded_body();

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

// Cross-site gateway callbacks. Iyzipay 3DS, PayPal Express and Pay With
// Iyzico all POST back to this page from their own domains. Browsers default
// the session cookie to SameSite=Lax, which drops it on a cross-site POST: the
// server would see a fresh session with no form data and the "Country is
// required, First Name is required, ..." validation cascade follows.
//
// The session cookie is therefore re-issued with SameSite=None on every load
// EXCEPT the return-mode requests themselves (those only consume the cookie
// already set): the initial visit and every Submit re-stamp it so it travels
// across the eventual gateway round-trip. That needs HTTPS - browsers reject
// SameSite=None without Secure; on plain http the cookie stays Lax and the
// cross-site return loses the session.
//
// The gateway callbacks (PayPal Express Checkout and the payment drivers'
// returns: iyzipay 3-D Secure, Pay With Iyzico, Stripe) arrive from the
// payment service (cross-site POSTs, or a redirect back), so the cookie
// re-stamp, the CSRF check and the session field capture below treat them
// alike (pg_payment_is_return_mode()).
$is_gateway_return = pg_payment_is_return_mode($_GET['mode'] ?? '');

// Nothing is sold while the shop is switched off. A visitor coming back from
// a payment started before that still finishes the order.
if ($is_gateway_return) {
    pg_shop_off_refuse_return('express_order', $_GET['mode'] ?? '');
} else {
    pg_shop_off_refuse();
}

// CSRF token validation — skipped for ALL three gateway return modes
// because the cross-site POST from iyzipay/paypal can\'t echo our
// session-bound CSRF token. The cookie re-stamp below ensures the session
// itself is intact for those returns; it comes after the token check, so a
// request that fails the check never loosens the visitor's cookie.
if (!$is_gateway_return) {
    validate_token_field();
    // Before anything is written: what a member sends while an update's
    // database steps have not run is kept, not stored.
    pg_upgrade_member_post_gate('express_order.php');
    pg_session_cookie_allow_cross_site();
}

require_cookies();

// The form names the express order page it was posted from, and the order is
// checked and placed with that page's settings (custom forms and fields,
// terms, receipt e-mail, next page). An id that names no such page the visitor
// may open (unknown, empty or posted as an array) stops here instead of placing
// the order without them. A gateway callback brings back the id its submit was
// checked with.
if (!pg_checkout_step_page_known('express order', $is_gateway_return)) {
    pg_page_not_found();
}

// The payment service's own message may have completed the order before
// the visitor came back: init.php has let go of it, and the return leads
// to its receipt instead of checking out a new, empty order.
if ($is_gateway_return) {
    pg_payment_return_receipt('express_order', $_GET['mode'] ?? '');
}

initialize_order();

$liveform = new liveform('express_order');

$ghost = $_SESSION['software']['ghost'] ?? false;

// Only a visitor's own submit is captured into the session; a gateway
// callback POST carries the gateway's fields, not the form's.
if (!$is_gateway_return) {
    // The BLIK code is sent to the payment service only, never kept.
    pg_payment_posted_secret('payment_blik_code');
    $liveform->add_fields_to_session();

    // The billing, payment and quick add fields post one value each, and so do each
    // recipient's address, arrival date and shipping method; the custom forms' fields are
    // checked by submit_custom_form(), the totals by submit_order().
    pg_liveform_single_values($liveform, array('billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number', 'billing_email_address', 'billing_same_as_shipping', 'custom_field_1', 'custom_field_2', 'opt_in', 'opt_in_displayed', 'opt_in_sms', 'opt_in_sms_shown', 'tax_exempt', 'tax_number', 'tax_office', 'po_number', 'referral_source', 'update_contact', 'update_contact_displayed', 'offline_payment_allowed', 'special_offer_code', 'gift_card_code', 'payment_method', 'card_number', 'cardholder', 'expiration', 'expiration_month', 'expiration_year', 'card_verification_number', 'installment', 'notes', 'terms', 'legal_preinfo', 'legal_contract', 'legal_kvkk', 'quick_add_product_id', 'quick_add_quantity', 'quick_add_amount', 'quick_add_ship_to', 'quick_add_add_name'));
    pg_consent_checkout_staff_quiet($liveform);
    pg_liveform_salutation_values($liveform, array('billing_salutation'));

    foreach (db_values("SELECT id FROM ship_tos WHERE order_id = '" . e($_SESSION['ecommerce']['order_id'] ?? '') . "'") as $pg_ship_to_id) {
        $pg_prefix = 'shipping_' . $pg_ship_to_id . '_';
        pg_liveform_single_values($liveform, array($pg_prefix . 'salutation', $pg_prefix . 'first_name', $pg_prefix . 'last_name', $pg_prefix . 'company', $pg_prefix . 'address_1', $pg_prefix . 'address_2', $pg_prefix . 'city', $pg_prefix . 'district', $pg_prefix . 'state', $pg_prefix . 'zip_code', $pg_prefix . 'country', $pg_prefix . 'address_type', $pg_prefix . 'phone_number', $pg_prefix . 'arrival_date', $pg_prefix . 'method', $pg_prefix . 'method_wanted'));
        pg_liveform_single_values($liveform, array($pg_prefix . 'custom_arrival_date_' . $liveform->get_field_value($pg_prefix . 'arrival_date')));
        pg_liveform_salutation_values($liveform, array($pg_prefix . 'salutation'));
    }

    // An offer code box nobody touched is not an answer: the order keeps the
    // code it holds by now, and the page shows that one.
    if (pg_express_order_code_untouched($_POST['special_offer_code'] ?? null, $_POST['special_offer_code_drawn'] ?? null)) {
        unset($_POST['special_offer_code']);
        $liveform->assign_field_value('special_offer_code', (string) db_value("SELECT special_offer_code FROM orders WHERE id = '" . e($_SESSION['ecommerce']['order_id'] ?? '') . "'"));
    }

    // Errors of the previous submit go before this one is checked; every
    // check below re-marks what still applies. (submit_order() used to do
    // this and so also discarded the errors raised here.)
    if (method_exists($liveform, 'unmark_errors')) {
        $liveform->unmark_errors();
    }

    // "My billing address is the same as my shipping address": the billing
    // name and address are taken from the recipient's fields, which the form
    // shows while the billing ones are hidden. Only for an order with one
    // recipient (with more there is no one address to take) and only when
    // the recipient's fields came with the submit. Company, e-mail, phone
    // and the tax fields stay the visitor's own billing answers. The copied
    // values are what the required-field checks, the order's billing columns
    // and the contact record read, so submit_order() must not read the
    // request again over them (it skips that for an express order).
    if ((string) $liveform->get_field_value('billing_same_as_shipping') === '1') {
        $pg_same_copied = false;
        $pg_same_recipients = db_items(
            "SELECT id FROM ship_tos WHERE order_id = '" . e($_SESSION['ecommerce']['order_id'] ?? '') . "'" . pg_ship_to_active_sql());
        if (is_array($pg_same_recipients) && (count($pg_same_recipients) === 1)) {
            $pg_same_prefix = 'shipping_' . (int) $pg_same_recipients[0]['id'] . '_';
            if ($liveform->field_in_session($pg_same_prefix . 'address_1')) {
                foreach (array('first_name', 'last_name', 'address_1', 'address_2', 'city', 'state', 'zip_code', 'country') as $pg_same_field) {
                    $liveform->set('billing_' . $pg_same_field, (string) $liveform->get_field_value($pg_same_prefix . $pg_same_field));
                }
                $pg_same_copied = true;
            }
        }
        // No single recipient address to take (several recipients, or a
        // designed form without the recipient's fields): untick the box, so
        // the form comes back with the billing fields shown next to their
        // required-field errors instead of errors on fields that are hidden.
        if (!$pg_same_copied) {
            $liveform->set('billing_same_as_shipping', '');
        }
    }

    // Identity / tax number for the invoice (contacts.tax_number, read by the
    // ERP and the e-document integrations): optional, but when a Turkish
    // billing address carries one it has to be a real one, 10 digits for a
    // company, 11 for a person. A Turkish number is kept as its digits, any
    // other as the buyer wrote it (pg_checkout_tax_number()).
    if ($liveform->field_in_session('tax_number')) {
        $pg_tax_number = pg_checkout_tax_number((string) $liveform->get_field_value('tax_number'), (string) $liveform->get_field_value('billing_country'));
        $liveform->set('tax_number', $pg_tax_number);
        if (($pg_tax_number !== '') && (strtoupper((string) $liveform->get_field_value('billing_country')) === 'TR')
            && !preg_match('/^[0-9]{10,11}$/', $pg_tax_number)) {
            $liveform->mark_error('tax_number', lang('The tax number is 10 digits, the identity number 11.'));
        }
    }
}

$liveform->clear_notices();

// The form names its page by id, and the quick add form its product, recipient, quantity and
// amount; each is one string. One posted as an array (page_id[]=) counts as empty, so every
// read of them below, and submit_order()'s, gets a string.
foreach (array('page_id', 'quick_add_product_id', 'quick_add_quantity', 'quick_add_amount', 'quick_add_ship_to', 'quick_add_add_name') as $pg_post_field) {
    if (isset($_POST[$pg_post_field]) && !is_string($_POST[$pg_post_field])) {
        $_POST[$pg_post_field] = '';
    }
}

$order_id = ($_SESSION['ecommerce']['order_id'] ?? '');

// The page's settings count while it is a checkout page. The order of one
// that is no longer goes on without them, and its buyer is led back to a page
// that shows the form. submit_order() reads the page the form named itself.
$pg_checkout_page = pg_checkout_page_now('express_order', $_POST['page_id'] ?? '');
$pg_settings_page_id = pg_checkout_page_serves('express_order', $_POST['page_id'] ?? '') ? (string) $_POST['page_id'] : '';

if (!$is_gateway_return) {
    $_POST['page_id'] = pg_checkout_back_page_id('express_order', $_POST['page_id'] ?? '');
}

// Get properties for the express order page.
$query =
    "SELECT
        shopping_cart_label,
        shipping_form,
        special_offer_code_label,
        form
    FROM express_order_pages
    WHERE page_id = ?";
$result = db_q($query, array($pg_settings_page_id)) or output_error('Query failed.');
// No row when no express order page serves the order: no custom forms then.
$row = pg_express_order_labels(mysqli_fetch_assoc($result) ?: array());

$shopping_cart_label = $row['shopping_cart_label'] ?? '';
$custom_shipping_form = $row['shipping_form'] ?? '';
$special_offer_code_label = $row['special_offer_code_label'] ?? '';
$custom_billing_form = $row['form'] ?? '';

// Nothing is added while the shop's prices are carried over to another base currency.
if ((!empty($_POST['pending_offers']) || !empty($_POST['quick_add'])) && pg_base_move_sale_refuse($liveform, 'quick_add_product_id')) {
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($_POST['page_id'] ?? '')));
    exit();
}

add_pending_offers($liveform);

// if quick add form was submitted
if (!empty($_POST['quick_add'])) {
    // A browser posts every quick add field, empty or not; one that a hand-made request (or a
    // designed layout without that field) leaves out counts as empty.
    foreach (array('quick_add_product_id', 'quick_add_quantity', 'quick_add_amount', 'quick_add_ship_to', 'quick_add_add_name') as $pg_post_field) {
        $_POST[$pg_post_field] = $_POST[$pg_post_field] ?? '';
    }

    // if a quick add product was selected, continue
    if ($_POST['quick_add_product_id']) {
        // get data for product
        $query =
            "SELECT
                name,
                enabled,
                short_description,
                price,
                shippable,
                selection_type,
                default_quantity,
                inventory,
                " . pg_stock_web_sql('products') . " AS inventory_quantity,
                backorder
            FROM products
            WHERE id = ?";
        $result = db_q($query, array((string) ($_POST['quick_add_product_id'] ?? ''))) or output_error('Query failed.');
        
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

        // if quick add product was found and the visitor may open it, continue
        if ((mysqli_num_rows($result) > 0) && !pg_catalog_product_closed($_POST['quick_add_product_id'])) {
            $row = mysqli_fetch_assoc($result);
            
            $name = $row['name'];
            $enabled = $row['enabled'];
            $short_description = $row['short_description'];
            $price = $row['price'];
            $shippable = $row['shippable'];
            $selection_type = $row['selection_type'];
            $default_quantity = $row['default_quantity'];
            $inventory = $row['inventory'];
            $inventory_quantity = $row['inventory_quantity'];
            $backorder = $row['backorder'];
            
            // If product is enabled and there are not any inventory issues,
            // then the product is available so add it.
            if (
                ($enabled == 1)
                &&
                (
                    ($inventory == 0)
                    || ($inventory_quantity > 0)
                    || ($backorder == 1)
                )
            ) {
                // if a recipient was not required to be selected or entered or a recipient was selected or entered, continue
                if ((ECOMMERCE_SHIPPING == false) || (ECOMMERCE_RECIPIENT_MODE == 'single recipient') || ($shippable == 0) || ($_POST['quick_add_ship_to'] != '') || ($_POST['quick_add_add_name'] != '')) {
                    // We use the following in order to remember if an order item has been added,
                    // so we know later if we need to refresh offers for this order.
                    $order_item_added = false;

                    switch ($selection_type) {
                        case 'checkbox':
                        case 'autoselect':
                            add_order_item($_POST['quick_add_product_id'], pg_product_default_quantity($default_quantity), 0, $_POST['quick_add_ship_to'], $_POST['quick_add_add_name']);
                            $order_item_added = true;
                            break;
                            
                        case 'quantity':
                            // Read with the site's separators: "1.250" on a
                            // site that writes 4.999,00 is 1250, "2,5" is no
                            // quantity (pg_cart_posted_quantity()).
                            $quick_add_quantity = pg_cart_posted_quantity(isset($_POST['quick_add_quantity']) ? $_POST['quick_add_quantity'] : '');

                            // if quantity entered is valid and greater than zero, then add order item
                            if ($quick_add_quantity > 0) {
                                add_order_item($_POST['quick_add_product_id'], $quick_add_quantity, 0, $_POST['quick_add_ship_to'], $_POST['quick_add_add_name']);
                                $order_item_added = true;
                            } else {
                                $liveform->mark_error('quick_add_quantity', lang('Please enter a valid quantity.'));
                            }
                            break;
                            
                        case 'donation':
                            // read the amount as typed (1.250,00 / 1,250.00 / 1250,5)
                            $typed_donation = $_POST['quick_add_amount'] ?? '';
                            $donation_amount = pg_parse_amount(is_string($typed_donation) ? $typed_donation : '');
                            
                            // Minor units: the cart's own currency in a market's cart, else
                            // the visitor's display currency divided back into base.
                            $donation_amount = pg_market_cart_typed_minor($donation_amount);
                            
                            // An amount that cannot be taken is refused beside its box.
                            $donation_refusal = pg_donation_amount_refusal($typed_donation, $donation_amount, pg_donation_amount_in_cart((int) $_POST['quick_add_product_id']));

                            if ($donation_refusal !== '') {
                                $liveform->mark_error('quick_add_amount', $donation_refusal);
                            } else {
                                add_order_item($_POST['quick_add_product_id'], 1, $donation_amount, $_POST['quick_add_ship_to'], $_POST['quick_add_add_name']);
                                $order_item_added = true;
                            }
                            break;
                    }

                    // A line over its quantity limit was refused by add_order_item().
                    $quantity_refusal = pg_line_quantity_refusal_take();
                    if ($quantity_refusal !== '') {
                        $order_item_added = false;
                        $liveform->mark_error('quick_add_quantity', pg_line_quantity_refusal_html($quantity_refusal));
                    }

                    // If a quick add order item was added, then offers for this order need to be refreshed,
                    // so that the subtotal in a cart region is accurate.
                    if ($order_item_added == true) {
                        update_order_item_prices();
                        apply_offers_to_cart();
                    }
                    
                    // clear quick add fields, because we are done with fields
                    $liveform->assign_field_value('quick_add_product_id', '');
                    $liveform->assign_field_value('quick_add_quantity', '');
                    $liveform->assign_field_value('quick_add_amount', '');
                    $liveform->assign_field_value('quick_add_ship_to', '');
                    $liveform->assign_field_value('quick_add_add_name', '');
                    
                // else ship to should have been selected or entered, so prepare error
                } else {
                    $liveform->mark_error('quick_add_ship_to', lang('The item that you attempted to add requires a recipient.'));
                    $liveform->mark_error('quick_add_add_name', '');
                }
                
            // else the product is not available, so add error
            } else {
                // The store name in one plain sentence, as on the product page:
                // nothing went wrong, so there is no "An error occurred:" above it.
                $liveform->mark_error('quick_add_product_id', lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => array(h(pg_product_store_name($short_description, $name))))), false);
            }
            
        // else product was not found, so prepare error
        } else {
            $liveform->mark_error('quick_add_product_id', lang('The item that you selected could not be found. Please select a different item to add.'));
        }
        
    // else no quick add product was selected, so prepare error
    } else {
        $liveform->mark_error('quick_add_product_id', lang('Please select an item to add.'));
    }
    
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($_POST['page_id']));
    exit();
}

// get all order items in cart
$query =
    "SELECT
        order_items.id,
        order_items.product_id,
        order_items.quantity,
        order_items.price,
        order_items.added_by_offer,
        order_items.recurring_number_of_payments,
        products.name,
        products.required_product,
        products.recurring,
        products.recurring_schedule_editable_by_customer,
        products.start,
        products.number_of_payments,
        products.payment_period,
        products.form,
        products.form_quantity_type,
        products.gift_card,
        products.submit_form,
        products.submit_form_custom_form_page_id,
        products.submit_form_update,
        products.submit_form_update_where_field,
        products.submit_form_update_where_value,
        products.submit_form_quantity_type
    FROM order_items
    LEFT JOIN products ON order_items.product_id = products.id
    WHERE order_items.order_id = ?" . pg_order_item_active_sql();
$result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');

$order_items = array();

// foreach product in cart, add product to array
while ($row = mysqli_fetch_assoc($result)) {
    $order_items[] = $row;
}

// assume that the order has not been submitted until we find out otherwise
$order_submitted = false;

// if purchase now button was clicked, or Continue to PayPal was clicked, or
// this is a return from PayPal / 3DS / Pay With Iyzico, then the order has
// been submitted and we must continue to submit_order.php (otherwise the
// no-submit branch at the bottom redirects to home, because $_POST['page_id']
// is empty during the iyzico callback — page_id only comes via GET there).
if (
    (isset($_POST['submit_purchase_now']) == true)
    || $is_gateway_return
) {
    $order_submitted = true;
}

// A changed "Use my store credit" choice is written and the page shown again
// with the new totals: a purchase is never charged for a total not seen.
if (!$is_gateway_return && pg_credit_checkout_take_post((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $_POST)) {
    $order_submitted = false;
}

// A quantity changed on the page and sent with "Complete Order" is written as
// an update and the page shown again: the order is never placed with the
// quantities the visitor changed, nor charged for a total not seen.
if ($order_submitted && !$is_gateway_return && pg_express_order_quantities_changed($order_items, $_POST['quantity'] ?? null)) {
    $order_submitted = false;
    $liveform->add_notice(lang('Your quantities have been updated. Please review the new total and submit the order again.'));
}

// A gift card code typed and sent with "Complete Order" is taken as an update
// takes it, and the page shown again: the order is never charged in full with
// the card left in its box. Asked before the offer code, so both are taken.
$gift_card_sent_with_purchase = false;
if ($order_submitted && !$is_gateway_return && pg_checkout_gift_card_typed($_POST['gift_card_code'] ?? null, ECOMMERCE_GIFT_CARD == TRUE)) {
    $gift_card_sent_with_purchase = true;
}

// So is an offer or affiliate code typed, replaced or emptied and sent with
// "Complete Order": the notice waits for the code to be accepted below.
$offer_code_sent_with_purchase = false;
if ($order_submitted && !$is_gateway_return && pg_express_order_code_changed($_POST['special_offer_code'] ?? null, db_value("SELECT special_offer_code FROM orders WHERE id = '" . e($_SESSION['ecommerce']['order_id'] ?? '') . "'"))) {
    $order_submitted = false;
    $offer_code_sent_with_purchase = true;
}

if ($gift_card_sent_with_purchase) {
    $order_submitted = false;
}

// if the order has not been submitted yet, then update order items
if ($order_submitted == false) {
    // The form posts its quantities and donation amounts as lists keyed by item
    // (quantity[<item>]=); one posted as a single value (quantity=5) counts as not given.
    foreach (array('quantity', 'donations') as $pg_post_field) {
        if (isset($_POST[$pg_post_field]) && !is_array($_POST[$pg_post_field])) {
            unset($_POST[$pg_post_field]);
        }
    }

    // The recipients whose shipping changes with a quantity.
    $pg_shipping_due = array();

    // loop through all order items in order
    foreach ($order_items as $key => $order_item) {
        // An item's donation amount and quantity are one string each; one posted as an
        // array (quantity[<item>][]=) counts as not given, and the item stays as it is.
        if (
            (isset($_POST['donations'][$order_item['id']]) && !is_string($_POST['donations'][$order_item['id']]))
            || (isset($_POST['quantity'][$order_item['id']]) && !is_string($_POST['quantity'][$order_item['id']]))
        ) {
            continue;
        }

        // if this order item is a donation
        if (isset($_POST['donations'][$order_item['id']]) == true) {
            // read the amount as typed (1.250,00 / 1,250.00 / 1250,5)
            $donation_amount = pg_parse_amount($_POST['donations'][$order_item['id']]);
            
            // Minor units: the cart's own currency in a market's cart, else
            // the visitor's display currency divided back into base; the
            // figure the box was filled with keeps the stored amount.
            $donation_amount = pg_market_cart_typed_minor($donation_amount, $order_item['price']);
            
            // A text with no figure is no amount, and one past what a line holds
            // is refused: the gift stays as it is.
            $donation_refusal = '';

            if (pg_donation_amount_unreadable($_POST['donations'][$order_item['id']])) {
                $donation_refusal = lang('Please enter an amount.');
            } elseif (pg_parse_amount($_POST['donations'][$order_item['id']]) > 0) {
                $donation_refusal = pg_donation_amount_refusal($_POST['donations'][$order_item['id']], max(1, $donation_amount));
            }

            if ($donation_refusal !== '') {
                $liveform->mark_error('donations[' . $order_item['id'] . ']', $donation_refusal);

            // if donation is less than or equal to 0, then remove order item from order
            } elseif ($donation_amount <= 0) {
                remove_order_item($order_item['id']);
                unset($order_items[$key]);
                
            // else donation is greater than zero, so update order item price with donation amount
            } else {
                $query = "UPDATE order_items SET price = ? WHERE id = ?";
                $result = db_q($query, array((string) $donation_amount, (string) $order_item['id'])) or output_error('Query failed.');
            }
        
        // else this order item is not a donation; a form without its quantity box
        // leaves the quantity as it is
        } elseif (isset($_POST['quantity'][$order_item['id']])) {
            // Read with the site's separators (pg_cart_posted_quantity()): "2,5"
            // on a site that writes 4.999,00 is no quantity, not 25.
            $posted_quantity = pg_cart_posted_quantity($_POST['quantity'][$order_item['id']]);

            // A gift line keeps the quantity its offer sets; only 0 removes it.
            if (!pg_cart_line_takes_posted_quantity($posted_quantity, $order_item['added_by_offer'])) {
                // nothing to write

            // A box that holds no whole number keeps the line's quantity and
            // says so, instead of falling back to the old figure in silence.
            } elseif ($posted_quantity === null) {
                $liveform->mark_error('quantity[' . $order_item['id'] . ']', lang('Please enter a valid quantity.'));

            // if quantity was set to 0, remove order item from order
            } elseif ($posted_quantity === 0) {
                remove_order_item($order_item['id']);
                unset($order_items[$key]);

            // A gift card line, or one with a product form for each piece, over its
            // limit keeps its quantity: the line would be charged for cards it never
            // issues or pieces nobody is asked about.
            } elseif (($quantity_refusal = pg_order_item_quantity_refusal($order_item['id'], $posted_quantity, 'cart')) !== '') {
                $liveform->mark_error('quantity[' . $order_item['id'] . ']', h($quantity_refusal));

            // else if new quantity is different from old quantity, then update quantity
            } elseif ($posted_quantity != $order_item['quantity']) {
                $query = "UPDATE order_items SET quantity = ? WHERE id = ?";
                $result = db_q($query, array((string) $posted_quantity, (string) $order_item['id'])) or output_error('Query failed.');

                // The units the line no longer holds and its recipient's shipping.
                $pg_shipping_due[] = pg_express_order_quantity_written($order_item['id'], $order_item['quantity'], $posted_quantity);

                $order_items[$key]['quantity'] = $posted_quantity;
            }
        }
    }

    if ($pg_shipping_due) {
        require_once(dirname(__FILE__) . '/shipping.php');
        pg_shipping_costs_update($pg_shipping_due);
    }

    // if a special offer code field existed
    if (isset($_POST['special_offer_code'])) {

        $sql_affiliate_code = "";
        $affiliate_code_values = array();

        $special_offer_code = $liveform->get('special_offer_code');

        // A typed code that is not found, or whose offers do not run today, is
        // refused: the order keeps the code it already had (and its discount)
        // instead of losing it to the typo.
        $special_offer_code_refused = false;
        
        // if a special offer code was entered
        if ($special_offer_code != '') {
            $offer_code = get_offer_code_for_special_offer_code($special_offer_code);
            
            // get offers for the code that the customer entered
            // there can be multiple offers that share the same code
            $query =
                "SELECT
                    offers.id,
                    offers.code,
                    offers.description,
                    offers.status,
                    offers.start_date,
                    offers.end_date,
                    offers.scope
                FROM offers
                WHERE offers.code = ?";
            $result = db_q($query, array((string) $offer_code)) or output_error('Query failed.');
            
            // if an offer was found for special offer code, then continue to check if there is an active offer
            if (mysqli_num_rows($result) > 0) {
                $offers = mysqli_fetch_items($result);
                
                // an active offer exists when at least one offer of the code runs today
                $current_date = date('Y-m-d');
                $active_offer_exists = pg_offers_any_running($offers, $current_date);

                // if an active offer exists, then determine if we should check if a valid offer exists
                if ($active_offer_exists == TRUE) {
                    // if a notice has not already been displayed to the user for this offer code, then continue to check if a valid offer exists
                    if (
                        (isset($_SESSION['ecommerce']['offer_codes_that_generated_notices']) == FALSE)
                        || (in_array($offer_code, $_SESSION['ecommerce']['offer_codes_that_generated_notices']) == FALSE)
                    ) {
                        // assume that a valid offer does not exist until we find out otherwise
                        $valid_offer_exists = FALSE;
                        
                        $ship_tos = array();
                        
                        // prepare variable that we will use to remember if ship tos have been retrieved
                        // so that we don't have to retrieve them multiple times (for performance)
                        $ship_tos_retrieved = FALSE;
                        
                        // loop through the offers, in order to determine if there is a valid offer
                        foreach ($offers as $offer) {

                            // if this offer has an order scope, then validate offer at the order level
                            if (
                                (ECOMMERCE_SHIPPING == FALSE)
                                || (ECOMMERCE_RECIPIENT_MODE == 'single recipient')
                                || ($offer['scope'] == 'order')
                            ) {
                                // if this offer is valid, then remember that and break out of loop
                                if (validate_offer($offer['id']) == TRUE) {
                                    $valid_offer_exists = TRUE;
                                    break;
                                }
                                
                            // else this offer has a recipient scope, so loop through recipients in order to validate offer at the recipient level
                            } else {
                                // if the ship tos have not been retrieved yet, then get them
                                if ($ship_tos_retrieved == FALSE) {
                                    $query = "SELECT id FROM ship_tos WHERE order_id = ?";
                                    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
                                    $ship_tos = mysqli_fetch_items($result);
                                    $ship_tos_retrieved = TRUE;
                                }
                                
                                // loop through the ship tos in order to determine if offer is valid for any
                                foreach ($ship_tos as $ship_to) {
                                    // if this offer is valid, then remember that and break out of ship to loop and offer loop
                                    if (validate_offer($offer['id'], $ship_to['id']) == TRUE) {
                                        $valid_offer_exists = TRUE;
                                        break 2;
                                    }
                                }
                            }
                        }
                        
                        // if a valid offer does not exist, then add notice
                        if ($valid_offer_exists == FALSE) {
                            // prepare variable that will keep track of descriptions that have been added
                            // so that we don't add the same description multiple times (multiple grouped offers might have the same description)
                            $descriptions = array();
                            
                            $output_descriptions = '';
                            
                            // loop through the offers in order to prepare descriptions
                            foreach ($offers as $offer) {
                                // an offer without a message is named by its code
                                $offer['description'] = pg_offer_public_label($offer);

                                // if this offer is active and this description has not already been added, then add it
                                if (
                                    pg_offer_is_running($offer, $current_date)
                                    && (in_array(trim(mb_strtolower($offer['description'])), $descriptions) == FALSE)
                                ) {
                                    // if a description has already been added, then add a comma and space for separation
                                    if ($output_descriptions != '') {
                                        $output_descriptions .= ', ';
                                    }
                                    
                                    $output_descriptions .= h($offer['description']);
                                    
                                    // remember that this description has been added
                                    $descriptions[] = trim(mb_strtolower($offer['description']));
                                }
                            }
                            
                            $liveform->add_notice(lang(array('string' => 'The {var:1} that you entered ({var:2}) is valid, but the offer cannot be applied to your {var:3} until the requirements of the offer are met.', 'vars' => array(h($special_offer_code_label), $output_descriptions, h($shopping_cart_label)))));
                            
                            // record that a notice has been displayed to the shopper for this offer, so that we do not display a notice again in the future
                            $_SESSION['ecommerce']['offer_codes_that_generated_notices'][] = $offer_code;
                        }
                    }
                    
                // else an active offer does not exist, so add error
                } else {
                    $liveform->mark_error('special_offer_code', lang(array('string' => 'The {var:1} that you entered ({var:2}) is not available at this time. Please try a different code.', 'vars' => array(h($special_offer_code_label), h($special_offer_code)))));
                    $special_offer_code_refused = true;
                }
            
            // else an offer was not found, so prepare error
            } else {
                $liveform->mark_error('special_offer_code', lang(array('string' => 'The {var:1} that you entered ({var:2}) could not be found. Please try a different code.', 'vars' => array(h($special_offer_code_label), h($special_offer_code)))));
                $special_offer_code_refused = true;
            }
            
            // if the affiliate program is enabled
            // then check if the special offer code is also an affiliate code, so we can set affiliate code for visitor and order
            // (only for a code the order keeps)
            if ((AFFILIATE_PROGRAM == TRUE) && !$special_offer_code_refused) {
                $query = "SELECT id FROM contacts WHERE (affiliate_code = ?) AND (affiliate_approved = '1')";
                $result = db_q($query, array((string) $special_offer_code)) or output_error('Query failed.');
                
                // if an affiliate was found then the special offer code is a valid affiliate code, so set affiliate code for visitor and order
                if (mysqli_num_rows($result) > 0) {
                    // if visitor tracking is on then set affiliate code for visitor
                    if (VISITOR_TRACKING == TRUE) {
                        $_SESSION['software']['affiliate_code'] = $special_offer_code;
                        pg_consent_setcookie('marketing', 'software[affiliate_code]', $special_offer_code, time() + 315360000);
                        
                        // (a bot, or a post without a page view first, has no visitor record)
                        if (!empty($_SESSION['software']['visitor_id'])) {
                            $query = "UPDATE visitors SET affiliate_code = ? WHERE id = ?";
                            $result = db_q($query, array((string) $special_offer_code, (string) $_SESSION['software']['visitor_id'])) or output_error('Query failed.');
                        }
                    }
                    
                    // prepare to update affiliate code for order
                    $sql_affiliate_code = ", affiliate_code = ?";
                    $affiliate_code_values = array((string) $special_offer_code);
                }
            }
        }
        
        // A refused code leaves the order's code as it was and puts it back in
        // the box, so the shopper sees which code still applies.
        if ($special_offer_code_refused) {
            $result = db_q("SELECT special_offer_code FROM orders WHERE id = ?", array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
            $stored_code_row = mysqli_fetch_assoc($result);
            $liveform->set('special_offer_code', $stored_code_row ? (string) $stored_code_row['special_offer_code'] : '');

        } else {
            $query =
                "UPDATE orders
                SET
                    special_offer_code = ?
                    $sql_affiliate_code
                WHERE id = ?";
            $result = db_q($query, array_merge(array((string) $special_offer_code), $affiliate_code_values, array((string) ($_SESSION['ecommerce']['order_id'] ?? '')))) or output_error('Query failed.');

            if ($offer_code_sent_with_purchase) {
                $liveform->add_notice(lang('Your offer code has been updated. Please review the new total and submit the order again.'));
            }
        }
    }
    
    // if gift cards are enabled, then check to see if a gift card code was entered
    if (ECOMMERCE_GIFT_CARD == TRUE) {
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
                    VALUES (
                        ?,
                        ?,
                        ?,
                        ?,
                        ?)";
                $result = db_q($query, array((string) $gift_card_id, (string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $gift_card_code, (string) $old_balance, (string) $givex)) or output_error('Query failed.');
                
                // clear the gift card code form field
                $liveform->assign_field_value('gift_card_code', '');

                if ($gift_card_sent_with_purchase) {
                    $liveform->add_notice(lang('Your gift card has been applied. Please review the new total and submit the order again.'));
                }
            }
        }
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

    // An EU VAT id typed for a member state other than the site's is checked
    // against VIES; the page comes back with the total that follows from it.
    $tax_exempt = pg_vat_checkout_apply($liveform, $tax_exempt, $_SESSION['ecommerce']['order_id'] ?? 0);
    
    $sql_offline_payment_allowed = "";
    
    // if offline payment is enabled and the visitor is logged in, then check if we need to update offline payment allowed for this order
    // A member back from a payment service while an update's database steps
    // have not run may have paid already: the order goes on with the choice its
    // submit saved, where validate_user() would lead to the installer.
    if ((ECOMMERCE_OFFLINE_PAYMENT == TRUE) && (isset($_SESSION['sessionusername']) == TRUE)
        && !($is_gateway_return && pg_upgrade_member_waits())) {
        $user = validate_user();
        
        // if the user is at least a manager or if the user has access to set offline payment, then prepare to update offline payment allowed for order
        // The designed checkout has no such check box, nor has a page that is no
        // checkout any more: what was set on the cart stays.
        if ((($user['role'] < 3) || ($user['set_offline_payment'] == TRUE))
            && ($pg_checkout_page !== null) && ($pg_checkout_page['widget'] === null)) {
            $sql_offline_payment_allowed = "offline_payment_allowed = '" . escape($liveform->get_field_value('offline_payment_allowed')) . "',";
        }
    }
    
    // A Turkish district is saved in its listed spelling.
    pg_place_liveform_fix($liveform, 'billing_');

    // A text longer than its column would lose its end in the database. Not
    // asked on the way back from a gateway: the payment may be taken already.
    if (!$is_gateway_return) {
        pg_address_liveform_lengths($liveform, 'billing_', array('tax_office', 'po_number'));
    }

    // update order information
    $query =
        "UPDATE orders
        SET
            billing_salutation = '" . escape($liveform->get_field_value('billing_salutation')) . "',
            billing_first_name = '" . escape($liveform->get_field_value('billing_first_name')) . "',
            billing_last_name = '" . escape($liveform->get_field_value('billing_last_name')) . "',
            billing_company = '" . escape($liveform->get_field_value('billing_company')) . "',
            billing_address_1 = '" . escape($liveform->get_field_value('billing_address_1')) . "',
            billing_address_2 = '" . escape($liveform->get_field_value('billing_address_2')) . "',
            billing_city = '" . escape($liveform->get_field_value('billing_city')) . "',
            billing_state = '" . escape($liveform->get_field_value('billing_state')) . "',
            billing_zip_code = '" . escape($liveform->get_field_value('billing_zip_code')) . "',
            billing_country = '" . escape($liveform->get_field_value('billing_country')) . "',
            billing_phone_number = '" . escape($liveform->get_field_value('billing_phone_number')) . "',
            billing_fax_number = '" . escape($liveform->get_field_value('billing_fax_number')) . "',
            billing_email_address = '" . escape($liveform->get_field_value('billing_email_address')) . "',
            custom_field_1 = '" . escape($liveform->get_field_value('custom_field_1')) . "',
            custom_field_2 = '" . escape($liveform->get_field_value('custom_field_2')) . "',
            opt_in = '$opt_in',
            tax_exempt = '$tax_exempt',
            po_number = '" . escape($liveform->get_field_value('po_number')) . "',
            $sql_offline_payment_allowed
            referral_source_code = '" . escape($liveform->get_field_value('referral_source')) . "',
            billing_complete = '0'
        WHERE id = '" . ($_SESSION['ecommerce']['order_id'] ?? '') . "'";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    // If a custom billing form is enabled, then add custom billing form data to database,
    // but don't require fields yet because update button was clicked and not submit button.
    if ($custom_billing_form) {

        submit_custom_form(array(
            'form' => $liveform,
            'page_id' => $pg_settings_page_id,
            'page_type' => 'express order',
            'form_type' => 'billing',
            'require' => false));
    }
    
    $require_state = false;
    $require_zip_code = false;

    // If a country has been selected and then determine if state and zip code are required.
    if ($liveform->get('billing_country')) {

        // If there is a state in this system for the selected country, then require state.
        if (db(
            "SELECT states.id
            FROM states
            LEFT JOIN countries ON countries.id = states.country_id
            WHERE countries.code = '" . e($liveform->get('billing_country')) . "'
            LIMIT 1")
        ) {
            $require_state = true;
        }

        // If this country requires a zip code, then require it.
        if (
            db(
                "SELECT zip_code_required FROM countries
                WHERE code = '" . e($liveform->get('billing_country')) . "'")
        ) {
            $require_zip_code = true;
        }
    }

    $user_id = '';
    $contact_id = '';
    
    // if an error does not exist, and if there is some billing info, then add/update the contact record for this order/user
    if (
        ($liveform->check_form_errors() == false)
        &&
        (
            ($liveform->get_field_value('billing_first_name') != '')
            && ($liveform->get_field_value('billing_last_name') != '')
            && ($liveform->get_field_value('billing_address_1') != '')
            && ($liveform->get_field_value('billing_city') != '')
            && ($liveform->get_field_value('billing_country') != '')
            && ($liveform->get_field_value('billing_phone_number') != '')
            && ($liveform->get_field_value('billing_email_address') != '')
            && (validate_email_address($liveform->get_field_value('billing_email_address')) == true)
            &&
            (
                ($require_state == false) 
                || (
                    ($require_state == true) 
                    && ($liveform->get('billing_state') != '')
                )
            )
            and (!$require_zip_code or $liveform->get('billing_zip_code'))
        )
    ) {

        // If the user is logged in and not ghosting, then use this user and contact.
        if (USER_LOGGED_IN and !$ghost) {
            $user_id = USER_ID;
            $contact_id = USER_CONTACT_ID;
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
            $new_contact_id = $contact_id;

            // if user is logged in, connect new contact record to user record
            if ($user_id) {
                $query = "UPDATE user SET user_contact = ? WHERE user_id = ?";
                $result = db_q($query, array((string) $contact_id, (string) $user_id)) or output_error('Query failed.');
            }
        }
        
        // add contact to the Orders contact group (unless already in it or the group
        // is filled by rules) and announce the join
        pg_audience_door_join($contact_id, pg_audience_orders_group_id());

        // update order record
        $query = "UPDATE orders
                 SET
                    user_id = ?,
                    contact_id = ?,
                    billing_complete = '1'
                 WHERE id = ?";
        $result = db_q($query, array((string) $user_id, (string) $contact_id, (string) (int) ($_SESSION['ecommerce']['order_id'] ?? 0))) or output_error('Query failed.');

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
                $sql_fax = "business_fax = '" . e($liveform->get('billing_fax_number')) . "', ";
            }

            // The tax fields only when the form had them: a layout without
            // them must not clear what the contact already carries.
            $sql_tax = '';
            if ($liveform->field_in_session('tax_number') || $liveform->field_in_session('tax_office')) {
                $sql_tax = "tax_number = '" . e(trim((string) $liveform->get_field_value('tax_number'))) . "', " .
                           "tax_office = '" . e(trim((string) $liveform->get_field_value('tax_office'))) . "', ";
            }
            
            // The box's answer where the screen drew it; without the box a contact
            // made above starts at 0 and one found keeps its own opt_in.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');
            $opt_in_written = pg_checkout_opt_in(($liveform->get_field_value('opt_in_displayed') === 'true'), !empty($new_contact_id), $opt_in, (int) $contact_id, $liveform->get_field_value('billing_email_address'), $user_id);
            $sql_opt_in = $opt_in_written['set'];

            $contact_old_email = db_value("SELECT email_address FROM contacts WHERE id = '" . (int) $contact_id . "'");

            // a contact made above is traced once it is filled in, as a create
            $audit_before = empty($new_contact_id) ? pg_audit_fetch('contacts', (int) $contact_id) : array();
            $query = "UPDATE contacts " .
                     "SET " .
                         "salutation = '" . escape($liveform->get_field_value('billing_salutation')) . "', " .
                         "first_name = '" . escape($liveform->get_field_value('billing_first_name')) . "', " .
                         "last_name = '" . escape($liveform->get_field_value('billing_last_name')) . "', " .
                         "company = '" . escape($liveform->get_field_value('billing_company')) . "', " .
                         "business_address_1 = '" . escape($liveform->get_field_value('billing_address_1')) . "', " .
                         "business_address_2 = '" . escape($liveform->get_field_value('billing_address_2')) . "', " .
                         "business_city = '" . escape($liveform->get_field_value('billing_city')) . "', " .
                         "business_state = '" . escape($liveform->get_field_value('billing_state')) . "', " .
                         "business_zip_code = '" . escape($liveform->get_field_value('billing_zip_code')) . "', " .
                         "business_country = '" . escape($liveform->get_field_value('billing_country')) . "', " .
                         "business_phone = '" . escape($liveform->get_field_value('billing_phone_number')) . "', " .
                         $sql_fax .
                         $sql_tax .
                         "email_address = '" . escape($liveform->get_field_value('billing_email_address')) . "', " .
                         "lead_source = '" . escape($liveform->get_field_value('referral_source')) . "', " .
                         $sql_opt_in .
                         "user = '$user_id', " .
                         "timestamp = UNIX_TIMESTAMP() " .
                     "WHERE id = '" . $contact_id . "'";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

            // An address that had unsubscribed stays so when the contact takes it
            // and the box was not drawn; an answer given here stands. The contact's
            // own 0 is a refusal only for a signed-in buyer: one found through the
            // order started at 0 because nobody was asked.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

            if (!$opt_in_written['answered'] && empty($new_contact_id) && pg_email_given($contact_old_email, $liveform->get_field_value('billing_email_address'))) {
                pg_email_keep_opt_out((int) $contact_id, $liveform->get_field_value('billing_email_address'), true, ((int) $user_id > 0));
            }

            // The other contacts of a proven address, and an answer that waits.
            pg_checkout_opt_in_spread($opt_in_written, (int) $contact_id, $liveform->get_field_value('billing_email_address'), $user_id);

            pg_email_move_waiting_mail($contact_old_email, $liveform->get_field_value('billing_email_address'));

            if (empty($new_contact_id)) {
                pg_audit_site_record('update', 'contacts', (int) $contact_id, $audit_before);
            }

            // The box's answer goes to the consent log as the contact now
            // holds it, here where the contact takes it: the order may never
            // be submitted, and the contact keeps the answer then too.
            pg_consent_log_checkout($liveform->get_field_value('billing_email_address'), $user_id, $contact_id, ($opt_in_written['answered'] ? 'true' : ''), $ghost, $opt_in,
                pg_checkout_sms_answers($opt_in_written, pg_consent_checkout_sms_answers($liveform->get_field_value('opt_in_sms_shown'), $ghost, $liveform->get_field_value('billing_phone_number'), $liveform->get_field_value('opt_in_sms'), $liveform->get_field_value('billing_country')),
                    (int) $contact_id, $liveform->get_field_value('billing_email_address'), (int) $user_id));
        } else {
            if ($liveform->field_in_session('tax_number')) {
                // The card is not updated from the billing block, but a card with no
                // tax number still takes the one typed here, for the customer's next
                // order; this one keeps its own (pg_order_tax_save_typed()).
                pg_checkout_fill_contact_tax((int) $contact_id, (string) $liveform->get_field_value('tax_number'), (string) $liveform->get_field_value('tax_office'), (string) $liveform->get_field_value('billing_country'), (int) $user_id, empty($new_contact_id));
            }

            // So does a card without a phone, when the form had no "Update my
            // contact info" box for the buyer to answer.
            pg_checkout_fill_contact_phone((int) $contact_id, (string) $liveform->get_field_value('billing_phone_number'), $liveform->get_field_value('update_contact_displayed'), (int) $user_id, empty($new_contact_id));

            // The marketing boxes are questions of their own: their answers are
            // written whether or not the contact takes the billing block.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');
            pg_checkout_opt_in_alone($liveform, (int) $contact_id, !empty($new_contact_id), (int) $user_id, empty($new_contact_id));
        }

        // Announced only now: the row above was created empty and has just been
        // filled in, so a receiver that fetches the customer gets a real one.
        if (!empty($new_contact_id)) {
            pg_audit_site_record('create', 'contacts', (int) $new_contact_id);
            pg_announce_contact_created($new_contact_id);
        }

        // if visitor tracking is on, update geographic data for visitor, using billing information
        // (a bot, or a post without a page view first, has no visitor record)
        if ((VISITOR_TRACKING == true) && !empty($_SESSION['software']['visitor_id'])) {
            $query = "UPDATE visitors
                     SET
                        city = ?,
                        state = ?,
                        zip_code = ?,
                        country = ?,
                        stop_timestamp = UNIX_TIMESTAMP()
                     WHERE id = ?";
            $result = db_q($query, array((string) ($liveform->get_field_value('billing_city')), (string) ($liveform->get_field_value('billing_state')), (string) ($liveform->get_field_value('billing_zip_code')), (string) ($liveform->get_field_value('billing_country')), (string) $_SESSION['software']['visitor_id'])) or output_error('Query failed.');
        }
    }
    
    update_order_item_prices();
    
    // if tax is on, apply taxes to order
    if (ECOMMERCE_TAX == true) {
        update_order_item_taxes();
    }
    
    apply_offers_to_cart();
}

// The forms the parts of the sets ask, for all lines at once.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
$pg_part_forms = pg_bundle_order_part_forms($order_id);
pg_bundle_part_answers_gone_drop($order_id);

// Loop through order items in order to validate and store recurring schedule,
// gift card data, and product form data if any exists.
foreach ($order_items as $order_item) {
    // if order item is a recurring order item, then save recurring data
    if ($order_item['recurring'] == 1) {
        // if the customer can set the recurring schedule for this order item then validate values that customer entered and possibly save values
        if ($order_item['recurring_schedule_editable_by_customer'] == 1) {
            // The schedule fields post one value each; one posted as an array counts as not
            // given, so a required one is reported missing.
            pg_liveform_single_values($liveform, array('recurring_payment_period_' . $order_item['id'], 'recurring_number_of_payments_' . $order_item['id'], 'recurring_start_date_' . $order_item['id']));

            // if the order has been submitted, then require recurring schedule fields
            if ($order_submitted == true) {
                $liveform->validate_required_field('recurring_payment_period_' . $order_item['id'], lang('Frequency is required.'));
                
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
                    $liveform->validate_required_field('recurring_number_of_payments_' . $order_item['id'], lang('Number of Payments is required.'));
                }
                
                // if credit/debit card payment method is not enabled or the payment gateway is not ClearCommerce, then require start date
                if ((ECOMMERCE_CREDIT_DEBIT_CARD == false) || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')) {
                    $liveform->validate_required_field('recurring_start_date_' . $order_item['id'], lang('Start Date is required.'));
                }
            }
            
            // A whole number (blank is no limit) in the gateway's range. What cannot
            // be read is refused and the line keeps the number it had.
            $payments_check = pg_of_payments_check($liveform->get_field_value('recurring_number_of_payments_' . $order_item['id']), ECOMMERCE_CREDIT_DEBIT_CARD == true, (string) ECOMMERCE_PAYMENT_GATEWAY);
            if (($payments_check[1] !== '') && ($liveform->check_field_error('recurring_number_of_payments_' . $order_item['id']) == false)) {
                $liveform->mark_error('recurring_number_of_payments_' . $order_item['id'], $payments_check[1]);
            }
            
            // if credit/debit card payment method is not enabled or the payment gateway is not ClearCommerce and there is a value for the start date, then validate start date
            if (
                (
                    (ECOMMERCE_CREDIT_DEBIT_CARD == false)
                    || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')
                )
                && ($liveform->get_field_value('recurring_start_date_' . $order_item['id']) != '')
            ) {
                // if the date is not valid, then mark error
                if (validate_date($liveform->get_field_value('recurring_start_date_' . $order_item['id'])) == false) {
                    $liveform->mark_error('recurring_start_date_' . $order_item['id'], lang('Start Date must contain a valid date.'));
                    
                // else the date is valid, so check if date is in the past
                } else {
                    $start_date_for_comparison = prepare_form_data_for_input($liveform->get_field_value('recurring_start_date_' . $order_item['id']), 'date');
                    
                    // if the date is in the past, then mark error
                    if ($start_date_for_comparison < date('Y-m-d')) {
                        $liveform->mark_error('recurring_start_date_' . $order_item['id'], lang('Start Date may not contain a date in the past.'));
                    }
                }
            }
            
            // set values that will be updated
            $recurring_payment_period = (string) $liveform->get_field_value('recurring_payment_period_' . $order_item['id']);

            // Only a period from the fixed option list may be stored, as in the
            // cart: the value comes straight from the customer's POST and is
            // later shown on the order and read by the recurring billing.
            // Anything else is dropped and the customer is asked to pick again.
            if (in_array($recurring_payment_period, array_values(get_payment_period_options()), true) == false) {
                $liveform->mark_error('recurring_payment_period_' . $order_item['id'], lang('Frequency is required.'));
                $recurring_payment_period = '';
            }
            $recurring_number_of_payments = ($payments_check[1] === '') ? $payments_check[0] : $order_item['recurring_number_of_payments'];
            
            // if credit/debit card payment method is not enabled or the payment gateway is not ClearCommerce, then set start date to the value that the customer entered
            if ((ECOMMERCE_CREDIT_DEBIT_CARD == false) || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')) {
                $recurring_start_date = prepare_form_data_for_input($liveform->get_field_value('recurring_start_date_' . $order_item['id']), 'date');
                
            // otherwise, set start date to today's date, because there was not a start date field
            } else {
                $recurring_start_date = date('Y-m-d');
            }
            
        // else the customer cannot set the recurring schedule for this order item, so use values from product
        } else {
            // if the payment period is blank, then default to Monthly
            if ($order_item['payment_period'] == '') {
                $recurring_payment_period = 'Monthly';
                
            // else the payment period is not blank, so set to the value in the product
            } else {
                $recurring_payment_period = $order_item['payment_period'];
            }
            
            $recurring_number_of_payments = $order_item['number_of_payments'];
            $recurring_start_date = _pg_cart_recurring_defaults(array('recurring_start_days' => $order_item['start']))['start_date'];
        }
        
        // update recurring fields for order item
        $query =
            "UPDATE order_items
            SET
                recurring_payment_period = ?,
                recurring_number_of_payments = ?,
                recurring_start_date = ?
            WHERE id = ?";
        $result = db_q($query, array((string) $recurring_payment_period, (string) $recurring_number_of_payments, (string) $recurring_start_date, (string) $order_item['id'])) or output_error('Query failed.');
    }

    // If this order item is a gift card, then save gift card data.
    if ($order_item['gift_card'] == 1) {
        // Delete existing gift card data for this order item, so that we can easily insert new data.
        db("DELETE FROM order_item_gift_cards WHERE order_item_id = '" . $order_item['id'] . "'");

        // If the quantity is 100 or less, then set the number of gift cards to the quantity.
        if ($order_item['quantity'] <= 100) {
            $number_of_gift_cards = $order_item['quantity'];
            
        // Otherwise the quantity is greater than 100, so set the number of gift cards to 100.
        } else {
            $number_of_gift_cards = 100;
        }
        
        // Loop through each gift card quantity.
        for ($quantity_number = 1; $quantity_number <= $number_of_gift_cards; $quantity_number++) {
            // The gift card's fields post one value each; one posted as an array counts as not
            // given, so a missing recipient email is reported.
            $pg_prefix = 'order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_';
            pg_liveform_single_values($liveform, array($pg_prefix . 'recipient_email_address', $pg_prefix . 'from_name', $pg_prefix . 'message', $pg_prefix . 'delivery_date'));

            // If the order has been submitted, then require recipient email address.
            if ($order_submitted == true) {
                $liveform->validate_required_field('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_recipient_email_address', lang('Recipient Email is required.'));
            }

            // If there is not already an error for the recipient email address field,
            // and a value has been entered, and the value is not a valid email address,
            // then add error.
            if (
                ($liveform->check_field_error('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_recipient_email_address') == false)
                && ($liveform->get_field_value('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_recipient_email_address') != '')
                && (validate_email_address($liveform->get_field_value('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_recipient_email_address')) == false)
            ) {
                $liveform->mark_error('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_recipient_email_address', lang('Please enter a valid email address for Recipient Email.'));
            }

            // If a delivery date has been entered, then validate it.
            if ($liveform->get_field_value('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_delivery_date') != '') {
                // If the date is not valid, then add error.
                if (validate_date($liveform->get_field_value('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_delivery_date')) == false) {
                    $liveform->mark_error('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_delivery_date', lang('Delivery Date must contain a valid date.'));
                    
                // Otherwise if the date is in the past, then add error.
                } else if (prepare_form_data_for_input($liveform->get_field_value('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_delivery_date'), 'date') < date('Y-m-d')) {
                    $liveform->mark_error('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_delivery_date', lang('Delivery Date may not contain a date in the past.'));
                }
            }

            $delivery_date = prepare_form_data_for_input($liveform->get_field_value('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_delivery_date'), 'date');

            // If the delivery date is less than or equal to today, then store blank (immediate)
            // value in the database.
            if ($delivery_date <= date('Y-m-d')) {
                $delivery_date = '';
            }

            // Save gift card data in database.
            db(
                "INSERT INTO order_item_gift_cards (
                    order_id,
                    order_item_id,
                    quantity_number,
                    from_name,
                    recipient_email_address,
                    message,
                    delivery_date)
                VALUES (
                    '" . ($_SESSION['ecommerce']['order_id'] ?? '') . "',
                    '" . $order_item['id'] . "',
                    '" . $quantity_number . "',
                    '" . escape($liveform->get_field_value('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_from_name')) . "',
                    '" . escape($liveform->get_field_value('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_recipient_email_address')) . "',
                    '" . escape($liveform->get_field_value('order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_gift_card_message')) . "',
                    '" . escape($delivery_date) . "')");
        }
    }
    
    // Save the form data of the order item: its own form, then those of the
    // parts of a set, each as an order item of the part.
    foreach (pg_bundle_line_forms($order_item, $pg_part_forms[$order_item['id']] ?? array()) as $order_item) {
        $pg_part = (int) ($order_item['part_product_id'] ?? 0);
        $pg_part_column = ($pg_part > 0) ? ', part_product_id' : '';
        $pg_part_value = ($pg_part > 0) ? ", '" . $pg_part . "'" : '';

        // get fields for this product form
        $query =
            "SELECT
                id,
                name,
                label,
                type,
                required,
                upload_folder_id,
                " . (pg_schema_has('form_fields', 'rules') ? 'rules' : 'NULL AS rules') . ",
                wysiwyg,
                multiple
            FROM form_fields
            WHERE (product_id = ?) AND (form_type = 'product') AND (type != 'information')
            ORDER BY sort_order";
        $result = db_q($query, array((string) $order_item['product_id'])) or output_error('Query failed.');
        
        $form_fields = array();
        
        // loop through all fields in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $form_fields[] = pg_bundle_form_field($row, $order_item);
        }
        
        // if there should be one form per quantity, then set the number of forms to the quantity of this order item
        if ($order_item['form_quantity_type'] == 'One Form per Quantity') {
            // if the quantity is 100 or less, then set the number of forms to the quantity
            if ($order_item['quantity'] <= 100) {
                $number_of_forms = $order_item['quantity'];
                
            // else the quantity is greater than 100, so set the number of forms to 100
            } else {
                $number_of_forms = 100;
            }
            
        // else there should be one form per product, so set the number of forms to 1
        } elseif ($order_item['form_quantity_type'] == 'One Form per Product') {
            $number_of_forms = 1;
        }

        // The line's answers are written again below; its File Upload
        // answers stay (a save without a new file keeps the stored one), but
        // not those of units above the number of forms.
        $pg_file_field_ids = array();

        foreach ($form_fields as $form_field) {
            if ($form_field['type'] == 'file upload') {
                $pg_file_field_ids[] = $form_field['id'];
            }
        }

        // A cart filled before the limit of one line keeps what was typed
        // for the pieces above it until the quantity is lowered.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
        pg_pfu_cart_reset($order_item['id'], $pg_file_field_ids, $number_of_forms,
            pg_product_form_pieces_without($order_item['form_quantity_type'], $order_item['quantity'], $number_of_forms) > 0, $pg_part);
        
        // create loop in order to loop through all forms for order item
        for ($quantity_number = 1; $quantity_number <= $number_of_forms; $quantity_number++) {
            // loop through all form fields, so that we can save form data
            foreach ($form_fields as $form_field) {
                $html_field_name = 'order_item_' . $order_item['id'] . '_quantity_number_' . $quantity_number . '_form_field_' . $form_field['id'];

                // A file is checked, placed or kept on its own path.
                if ($form_field['type'] == 'file upload') {
                    pg_pfu_cart_save_file($liveform, $html_field_name, $form_field, $_SESSION['ecommerce']['order_id'] ?? 0, $order_item['id'], $quantity_number, $order_submitted == true);
                    continue;
                }

                // Only a check box group or a multi-select keeps a list; any other field posted
                // as an array counts as not given.
                pg_cf_keep_posted_value($liveform, $html_field_name, $form_field);
                
                // if the order has been submitted and if field is required, then validate field
                if (($order_submitted == true) && ($form_field['required'] == 1)) {
                    $error_message = '';
                    
                    // if there is a field label, then prepare error message
                    if ($form_field['label']) {
                        $error_message = lang(array('string' => '{var:1} is required.', 'vars' => h($form_field['label'])));
                    }
                    
                    $liveform->validate_required_field($html_field_name, $error_message);
                }
                
                // validate data differently depending on field type
                switch ($form_field['type']) {
                    case 'date':
                        // if value is not blank and date is not valid, then mark error
                        if (($liveform->get_field_value($html_field_name) != '') && (validate_date($liveform->get_field_value($html_field_name)) == false)) {
                            $liveform->mark_error($html_field_name, lang(array('string' => 'Please enter a valid date for {var:1}', 'vars' => h($form_field['label']))));
                        }
                        
                        break;
                        
                    case 'date and time':
                        // if value is not blank and date and time is not valid, then mark error
                        if (($liveform->get_field_value($html_field_name) != '') && (validate_date_and_time($liveform->get_field_value($html_field_name)) == false)) {
                            $liveform->mark_error($html_field_name, lang(array('string' => 'Please enter a valid date &amp; time for {var:1}', 'vars' => h($form_field['label']))));
                        }
                        
                        break;
                        
                    case 'email address':
                        // if value is not blank and e-mail address is not valid, then mark error
                        if (($liveform->get_field_value($html_field_name) != '') && (validate_email_address($liveform->get_field_value($html_field_name)) == false)) {
                            $liveform->mark_error($html_field_name, lang(array('string' => 'Please enter a valid e-mail address for {var:1}', 'vars' => h($form_field['label']))));
                        }
                        
                        break;
                        
                    case 'time':
                        // if value is not blank and time is not valid, then mark error
                        if (($liveform->get_field_value($html_field_name) != '') && (validate_time($liveform->get_field_value($html_field_name)) == false)) {
                            $liveform->mark_error($html_field_name, lang(array('string' => 'Please enter a valid time for {var:1}', 'vars' => h($form_field['label']))));
                        }
                        
                        break;
                }

                // A pick list, radio button or check box value must be of the
                // field's option list; a hand-made request stored any value.
                if (pg_cf_type_has_options($form_field['type']) && ($liveform->check_field_error($html_field_name) == false)) {
                    $option_error = pg_cf_option_value_error($form_field, $liveform->get_field_value($html_field_name), (array) db_values("SELECT value FROM form_field_options WHERE form_field_id = '" . (int) $form_field['id'] . "'"));

                    if ($option_error !== null) {
                        $liveform->mark_error($html_field_name, $option_error);
                    }
                }

                // If product updates a submitted form and this is the reference code field,
                // and this is the first quantity number field or a submitted form is updated
                // for every quantity, and there is not already an error for this field
                // and the field is not blank, then check if reference code is valid.
                if (
                    ($order_item['submit_form'] == 1)
                    && ($order_item['submit_form_custom_form_page_id'])
                    && ($order_item['submit_form_update'] == 1)
                    && ($order_item['submit_form_update_where_field'] == 'reference_code')
                    && ($order_item['submit_form_update_where_value'] == '^^' . $form_field['name'] . '^^')
                    && (($quantity_number == 1) or ($order_item['submit_form_quantity_type'] == 'One Form per Quantity'))
                    && ($liveform->check_field_error($html_field_name) == false)
                    && ($liveform->get_field_value($html_field_name) != '')
                ) {
                    // Check if we can find a submitted form for the reference code and custom form page
                    // that is set for the product.
                    $reference_code = db_value(
                        "SELECT reference_code
                        FROM forms
                        WHERE
                            (page_id = '" . $order_item['submit_form_custom_form_page_id'] . "')
                            AND (reference_code = '" . escape($liveform->get_field_value($html_field_name)) . "')");

                    // If the reference code was not found, then it is not valid, so output error.
                    if (!$reference_code) {
                        $liveform->mark_error($html_field_name, lang(array('string' => 'Sorry, the value you entered for {var:1} is not valid.', 'vars' => h($form_field['label']))));
                    }
                }
                
                // if the field does not have an error, then store data for field
                if ($liveform->check_field_error($html_field_name) == false) {
                    // assume that the form data type is standard until we find out otherwise
                    $form_data_type = 'standard';
                    
                    // if the form field's type is date, date and time, or time, then set form data type to the form field type
                    if (
                        ($form_field['type'] == 'date')
                        || ($form_field['type'] == 'date and time')
                        || ($form_field['type'] == 'time')
                    ) {
                        $form_data_type = $form_field['type'];
                        
                    // else if the form field is a wysiwyg text area, then set type to html and prepare content for input
                    } elseif (($form_field['type'] == 'text area') && ($form_field['wysiwyg'] == 1)) {
                        $form_data_type = 'html';
                        
                        $liveform->assign_field_value($html_field_name, prepare_rich_text_editor_content_for_input(pg_sanitize_rich_text($liveform->get_field_value($html_field_name))));
                    }
                    
                    // if this field has multiple values (i.e. check box group or pick list)
                    if (is_array($liveform->get_field_value($html_field_name)) == true) {
                        foreach ($liveform->get_field_value($html_field_name) as $value) {
                            // store form data
                            $query =
                                "INSERT INTO form_data (
                                    order_id,
                                    order_item_id,
                                    quantity_number,
                                    form_field_id,
                                    data,
                                    name,
                                    type" . $pg_part_column . ")
                                VALUES (
                                    ?,
                                    ?,
                                    ?,
                                    ?,
                                    ?,
                                    ?,
                                    ?" . $pg_part_value . ")";
                            $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $order_item['id'], (string) $quantity_number, (string) $form_field['id'], (string) prepare_form_data_for_input($value, $form_field['type']), (string) $form_field['name'], (string) $form_data_type)) or output_error('Query failed.');
                        }

                    // else this field does not have multiple values
                    } else {
                        // store form data
                        $query =
                            "INSERT INTO form_data (
                                order_id,
                                order_item_id,
                                quantity_number,
                                form_field_id,
                                data,
                                name,
                                type" . $pg_part_column . ")
                            VALUES (
                                ?,
                                ?,
                                ?,
                                ?,
                                ?,
                                ?,
                                ?" . $pg_part_value . ")";
                        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $order_item['id'], (string) $quantity_number, (string) $form_field['id'], (string) prepare_form_data_for_input($liveform->get_field_value($html_field_name), $form_field['type']), (string) $form_field['name'], (string) $form_data_type)) or output_error('Query failed.');
                    }
                }
            }
        }
    }
}

// If shipping is enabled then deal with shipping
if (ECOMMERCE_SHIPPING) {

    // Get all recipients for this order.  It is important that we get fresh recipient info now from
    // the db, because order items might have been removed above (e.g. quantity updated to 0) which
    // would remove recipients.

    $recipients = db_items(
        "SELECT id, ship_to_name, address_verified
        FROM ship_tos
        WHERE order_id = '" . e($order_id) . "'" . pg_ship_to_active_sql() . "
        ORDER BY id");

    if ($recipients) {

        require_once(dirname(__FILE__) . '/shipping.php');

        // Get all active arrival dates, so later we know which arrival dates are valid for recipients
        $arrival_dates = db_items(
            "SELECT id, name, arrival_date, code, custom, custom_maximum_arrival_date
            FROM arrival_dates
            WHERE
                " . pg_arrival_dates_offered_sql(ECOMMERCE_END_OF_DAY_TIME),
            'id');

        $number_of_recipients = count($recipients);
    }

    // Loop through the recipients in order to deal with shipping info
    foreach ($recipients as $recipient) {

        // Get unique prefix for all shipping fields for this recipient, because there might be
        // multiple recipients.
        $prefix = 'shipping_' . $recipient['id'] . '_';

        // A Turkish district is saved in its listed spelling.
        pg_place_liveform_fix($liveform, $prefix);

        // Each recipient carries its own arrival date; one without a selection
        // must not inherit the previous recipient's row.
        $arrival_date = array('id' => '', 'code' => '', 'arrival_date' => '');

        // If there is more than one recipient, then prepare to add ship to name to the end of all
        // messages/errors, so visitor will understand the context of the error.

        $message_ship_to_name = '';
        $output_message_ship_to_name = '';

        if ($number_of_recipients > 1) {
            $message_ship_to_name = ' (' . $recipient['ship_to_name'] . ')';
            $output_message_ship_to_name = h($message_ship_to_name);
        }

        // Figure out if a state is required based on the selected country.  If there are states
        // in the db for a country, then a state is required.  Otherwise, the state is optional.
        // We are preparing this now because we will need it in a couple of areas below.

        $state_required = false;
        $zip_code_required = false;

        $state = $liveform->get($prefix . 'state');
        $zip_code = $liveform->get($prefix . 'zip_code');
        $country = $liveform->get($prefix . 'country');

        // If a country has been selected and then determine if state and zip code are required.
        if ($country) {

            // If there is a state in this system for the selected country, then require state.
            if (db(
                "SELECT states.id FROM states
                LEFT JOIN countries ON countries.id = states.country_id
                WHERE countries.code = '" . e($country) . "'
                LIMIT 1")
            ) {
                $state_required = true;
            }

            // If this country requires a zip code, then require it.
            if (
                db(
                    "SELECT zip_code_required FROM countries
                    WHERE code = '" . e($country) . "'")
            ) {
                $zip_code_required = true;
            }
        }

        // If the order has been submitted (not just updated), then require address fields
        if ($order_submitted) {

            $liveform->validate_required_field(
                $prefix . 'first_name',
                lang('First Name is required.') . $output_message_ship_to_name);

            $liveform->validate_required_field(
                $prefix . 'last_name',
                lang('Last Name is required.') . $output_message_ship_to_name);

            $liveform->validate_required_field(
                $prefix . 'address_1',
                lang('Address 1 is required.') . $output_message_ship_to_name);

            $liveform->validate_required_field(
                $prefix . 'city',
                lang('City is required.') . $output_message_ship_to_name);

            $liveform->validate_required_field(
                $prefix . 'country',
                lang('Country is required.') . $output_message_ship_to_name);

            if ($state_required) {
                $liveform->validate_required_field(
                    $prefix . 'state',
                    lang('State/Province is required.') . $output_message_ship_to_name);
            }

            if ($zip_code_required) {
                $liveform->validate_required_field(
                    $prefix . 'zip_code',
                    lang('Zip/Postal Code is required.') . $output_message_ship_to_name);
            }
        }

        // After the required fields: a required check takes back the error of
        // a field that holds a value.
        if (!$is_gateway_return) {
            pg_address_liveform_lengths($liveform, $prefix);
        }

        // If the country has been selected and the state has also been selected or the state is not
        // required, then check if items are valid for destination.

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_forced_methods.php');
        $refused_names = array();

        if ($country and ($state or !$state_required)) {

            $items = db_items(
                "SELECT
                    order_items.id,
                    order_items.product_id,
                    order_items.product_name AS name,
                    products.short_description
                FROM order_items
                LEFT JOIN products ON products.id = order_items.product_id
                WHERE
                    (order_items.order_id = '" . e($order_id) . "')" . pg_order_item_active_sql() . "
                    AND (order_items.ship_to_id = '" . e($recipient['id']) . "')
                ORDER BY order_items.id");

            // Every product that may not go there is named at once, under a
            // field of the recipient's own: errors of one field replace each
            // other, and the shopper would meet the products one by one.
            $refused_names = pg_shipping_refused_names($items, $country, $state);

            if (!empty($refused_names)) {
                $liveform->mark_error($prefix . 'destination', h(pg_shipping_refused_text($refused_names, ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE)) . $output_message_ship_to_name);
            }
        }

        $address_verified = $recipient['address_verified'];

        // If address verification is enabled and the country is US and all of the necessary
        // shipping fields have been completed then verify address.
        if (
            ECOMMERCE_ADDRESS_VERIFICATION
            and ($country == 'US' or $country == 'USA')
            and $liveform->get($prefix . 'address_1')
            and $liveform->get($prefix . 'city')
            and $state
            and $liveform->get($prefix . 'zip_code')
        ) {

            $address_verified = verify_address(array(
                'liveform' => $liveform,
                'address_type' => 'shipping',
                'prefix' => $prefix,
                'old_address_verified' => $address_verified,
                'ship_to_id' => $recipient['id']));
        }

        // If a custom shipping form is enabled, then submit form.
        if ($custom_shipping_form) {

            submit_custom_form(array(
                'form' => $liveform,
                'page_id' => $pg_settings_page_id,
                'page_type' => 'express order',
                'form_type' => 'shipping',
                'ship_to_id' => $recipient['id'],
                'prefix' => $prefix,
                // Require fields if order has been submitted
                'require' => $order_submitted));
        }

        // If the order has been submitted and there is at least one active arrival date, then
        // require arrival date
        if ($order_submitted and $arrival_dates) {
            $liveform->validate_required_field(
                $prefix . 'arrival_date',
                lang('Requested Arrival Date is required.') . $output_message_ship_to_name);
        }

        $arrival_date_id = $liveform->get($prefix . 'arrival_date');

        // If the visitor selected an arrival date, then validate it
        if ($arrival_date_id) {

            // Try to find an active/valid arrival date for the arrival date the visitor selected.
            // If the selected arrival date is active/valid, then continue to validate
            if (isset($arrival_dates[$arrival_date_id])) {
                $arrival_date = $arrival_dates[$arrival_date_id];

                // If the arrival date has a custom field, set arrival date to custom arrival date and require custom field
                if ($arrival_date['custom']) {
                    
                    $arrival_date['arrival_date'] = prepare_form_data_for_input(
                        $liveform->get($prefix . 'custom_arrival_date_' . $arrival_date['id']),
                        'date');

                    $liveform->validate_required_field(
                        $prefix . 'custom_arrival_date_' . $arrival_date['id'],
                        lang(array('string' => 'A custom arrival date is required, because you selected {var:1}.', 'vars' => h($arrival_date['name']))) . $output_message_ship_to_name);
                    
                    // If there is not already an error for the custom date field, then validate date
                    if (!$liveform->check_field_error($prefix . 'custom_arrival_date_' . $arrival_date['id'])) {

                        // split date into parts
                        $arrival_date_parts = explode('-', $arrival_date['arrival_date']);
                        $year = $arrival_date_parts[0];
                        $month = $arrival_date_parts[1];
                        $day = $arrival_date_parts[2];
                        
                        // if the first two digits of the year are "00", then the user probably entered a 2 digit year, so set the year to a 4 digit year with "20" at the beginning
                        if (mb_substr($year, 0, 2) == '00') {
                            $year = '20' . mb_substr($year, 2, 2);
                            $arrival_date['arrival_date'] = $year . '-' . $month . '-' . $day;
                            $liveform->set(
                                $prefix . 'custom_arrival_date_' . $arrival_date['id'],
                                prepare_form_data_for_output($arrival_date['arrival_date'], 'date'));
                        }
                        
                        // if custom date is not valid, then mark error
                        if (
                            !is_numeric($month) or !is_numeric($day) or !is_numeric($year)
                            or !checkdate($month, $day, $year)
                        ) {
                            $liveform->mark_error(
                                $prefix . 'custom_arrival_date_' . $arrival_date['id'],
                                lang('The custom arrival date is not valid.') . $output_message_ship_to_name);

                            $arrival_date['arrival_date'] = '';
                        }
                    }
                    
                    // if there is not already an error for the custom date field
                    // and there is a maximum arrival date
                    // and the submitted arrival date is greater than the maximum arrival date,
                    // then prepare error and clear arrival date
                    if (
                        !$liveform->check_field_error($prefix . 'custom_arrival_date_' . $arrival_date['id'])
                        and $arrival_date['custom_maximum_arrival_date'] != '0000-00-00'
                        and $arrival_date['arrival_date'] > $arrival_date['custom_maximum_arrival_date']
                    ) {
                        $liveform->mark_error(
                            $prefix . 'custom_arrival_date_' . $arrival_date['id'],
                            lang(array('string' => 'The custom arrival date that you entered is after the latest allowed arrival date. Please enter a date that is on or before {var:1}.', 'vars' => prepare_form_data_for_output($arrival_date['custom_maximum_arrival_date'], 'date'))) . $output_message_ship_to_name);

                        $arrival_date['arrival_date'] = '';
                    }
                }

            // Otherwise the selected arrival date is not active/valid, so prepare error
            } else {
                $liveform->mark_error(
                    $prefix . 'arrival_date',
                    lang('Sorry, that arrival date is not currently available.') . $output_message_ship_to_name);
            }
        }

        // No method is stored as 0, which the required check below would
        // take for an answer.
        if ((string)$liveform->get($prefix . 'method') !== '' && (int)$liveform->get($prefix . 'method') <= 0) {
            $liveform->set($prefix . 'method', '');
        }

        // If the order has been submitted then require shipping method. A
        // product that may not go there has its own message: the address and
        // the methods are not at fault, and no method is offered.
        if ($order_submitted && empty($refused_names)) {

            // Nothing picked because nothing could be: no enabled method
            // serves this address. "Please select a shipping method" sends
            // the visitor looking for a choice that is not on the page, so
            // say what is wrong and what they can do about it.
            if (((string) $liveform->get($prefix . 'method') === '') && ($country != '')) {
                $pg_offer = get_shipping_methods(array(
                    'ship_to_id' => $recipient['id'],
                    'address_1' => $liveform->get($prefix . 'address_1'),
                    'state' => $state,
                    'zip_code' => $zip_code,
                    'country' => $country,
                    // Any method at all, whatever the date: an arrival date
                    // no method can meet has its own message.
                    'arrival_date_id' => '',
                    'arrival_date' => ''));
                if (!is_array($pg_offer) || (($pg_offer['status'] ?? '') !== 'success') || empty($pg_offer['shipping_methods'])) {
                    $liveform->mark_error(
                        $prefix . 'method',
                        lang('The order could not be completed: no shipping method can deliver to this address. Check the country and address, or contact us.') . $output_message_ship_to_name);
                }
            }

            if (!$liveform->check_field_error($prefix . 'method')) {
                $liveform->validate_required_field(
                    $prefix . 'method',
                    lang('Please select a shipping method.') . $output_message_ship_to_name);
            }
        }

        $shipping_method_id = $liveform->get($prefix . 'method');
        $shipping_method = array();
        $zone = array();

        // If a shipping method was selected then make sure it is still available and valid for the
        // address and arrival date.
        if ($shipping_method_id) {

            $request = array(
                'shipping_method_id' => $shipping_method_id,
                'ship_to_id' => $recipient['id'],
                'address_1' => $liveform->get($prefix . 'address_1'),
                'state' => $state,
                'zip_code' => $zip_code,
                'country' => $country,
                'arrival_date' => $arrival_date['arrival_date']);

            $response = check_shipping_method($request);

            // If the shipping method is valid then store info for method and zone
            if ($response['status'] == 'success') {
                $shipping_method = $response['shipping_method'];
                $zone = $response['zone'];

            // Otherwise the shipping method is not valid, so add error
            } else {
                $refused_text = pg_shipping_method_refused_text($response, get_shipping_methods(array('chosen_method_id' => $shipping_method_id) + $request));
                $liveform->mark_error($prefix . 'method', h($refused_text) . $output_message_ship_to_name);

                // Log activity because it is important for an admin to know if there are shipping
                // method issues preventing orders from being completed.
                log_activity(pg_log_lang(array(
                    'string' => '{var:1} (Order ID: {var:2}, Reference Code: {var:3}, Ship to Name: {var:4}) Request: {var:5}',
                    'vars'   => array($response['message'], $order_id, db("SELECT reference_code FROM orders WHERE id = '" . e($order_id) . "'"), $recipient['ship_to_name'], print_r($request, true)))));
            }
        }

        // If there is a valid shipping method selected for this recipient, then we can mark the
        // recipient complete, which other logic in different areas uses for various purposes.
        if ($shipping_method) {
            $complete = 1;
        } else {
            $complete = 0;
        }

        // Update recipient in db
        db(
            "UPDATE ship_tos SET
                salutation = '" . e($liveform->get($prefix . 'salutation')) . "',
                first_name = '" . e($liveform->get($prefix . 'first_name')) . "',
                last_name = '" . e($liveform->get($prefix . 'last_name')) . "',
                company = '" . e($liveform->get($prefix . 'company')) . "',
                address_1 = '" . e($liveform->get($prefix . 'address_1')) . "',
                address_2 = '" . e($liveform->get($prefix . 'address_2')) . "',
                city = '" . e($liveform->get($prefix . 'city')) . "',
                state = '" . e($liveform->get($prefix . 'state')) . "',
                zip_code = '" . e($liveform->get($prefix . 'zip_code')) . "',
                country = '" . e($liveform->get($prefix . 'country')) . "',
                address_type = '" . e($liveform->get($prefix . 'address_type')) . "',
                address_verified = '" . e($address_verified) . "',
                phone_number = '" . e($liveform->get($prefix . 'phone_number')) . "',
                arrival_date_id = '" . e($arrival_date['id']) . "',
                arrival_date_code = '" . e($arrival_date['code']) . "',
                arrival_date = '" . e($arrival_date['arrival_date']) . "',
                shipping_method_id = '" . e($shipping_method['id'] ?? '') . "',
                shipping_method_code = '" . e($shipping_method['code'] ?? '') . "',
                zone_id = '" . e($zone['id'] ?? '') . "',
                complete = '$complete'"
                // Without a method the order holds no shipping for this recipient: the totals
                // add up every recipient's cost, complete or not.
                . ($complete ? '' : ", shipping_cost = 0, original_shipping_cost = 0, offer_id = 0")
                . pg_ship_to_district_address_sql($liveform->get($prefix . 'district'), $liveform->get($prefix . 'country'), $shipping_method['id'] ?? 0, $liveform->get($prefix . 'city')) . "
            WHERE id = '" . e($recipient['id']) . "'");

        // If the recipient is complete, then update shipping cost for recipient
        if ($complete) {
            update_shipping_cost_for_ship_to($recipient['id']);

            // A live rate that cannot be had now marks the recipient
            // incomplete and leaves its cost as it was (0 for a new one).
            // submit_order() checks the recipients' state only on a payment's
            // return, so the page stops here with an error on the method.
            if ((string) db_value("SELECT complete FROM ship_tos WHERE id = '" . e($recipient['id']) . "'") === '0') {
                $liveform->mark_error(
                    $prefix . 'method',
                    lang('Sorry, we could not find a shipping method for this recipient because we could not get the real-time rate. Please check that the address is correct.  If it is already correct, then you might try again in a few minutes.') . $output_message_ship_to_name);
            }
        }

        // If user is logged in and not ghosting, then update address book. Every
        // update saves the recipient before any field is required, so only a
        // whole address is copied: a half-typed one must not replace a saved one.
        if (USER_LOGGED_IN and !$ghost and pg_address_book_writable(array(
            'first_name' => $liveform->get($prefix . 'first_name'),
            'last_name'  => $liveform->get($prefix . 'last_name'),
            'address_1'  => $liveform->get($prefix . 'address_1'),
            'city'       => $liveform->get($prefix . 'city'),
            'state'      => $state,
            'zip_code'   => $zip_code,
            'country'    => $country,
        ), $state_required, $zip_code_required)) {

            // Try to find an existing recipient in address book; the customer's
            // own is found under the word of any language.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');
            $address_book_entry = pg_account_saved_address((int) USER_ID, (string) $recipient['ship_to_name']);
            $address_book_id = $address_book_entry['id'] ?? '';

            // A present sent to somebody else leaves the customer's own entry as it is.
            if (pg_address_book_own_left(
                $recipient['ship_to_name'],
                array('first_name' => $liveform->get($prefix . 'first_name'), 'last_name' => $liveform->get($prefix . 'last_name')),
                $address_book_entry,
                $address_book_id ? null : pg_address_book_account_name()
            )) {
                // Nothing to write: the order's recipient has the typed address.

            // If recipient is already in the address book, update recipient
            } else if ($address_book_id) {

                $sql_address_type = "";
                $address_type = $liveform->get($prefix . 'address_type');
                
                // If the visitor selected an address type, then update it. An address type field
                // might not appear on the form, so we don't want to update the address book unless
                // we have an actual value.
                if ($address_type) {
                    $sql_address_type = "address_type = '" . e($address_type) . "',";
                }
                
                db(
                    "UPDATE address_book SET
                        salutation = '" . e($liveform->get($prefix . 'salutation')) . "',
                        first_name = '" . e($liveform->get($prefix . 'first_name')) . "',
                        last_name = '" . e($liveform->get($prefix . 'last_name')) . "',
                        company = '" . e($liveform->get($prefix . 'company')) . "',
                        address_1 = '" . e($liveform->get($prefix . 'address_1')) . "',
                        address_2 = '" . e($liveform->get($prefix . 'address_2')) . "',
                        city = '" . e($liveform->get($prefix . 'city')) . "',
                        state = '" . e($liveform->get($prefix . 'state')) . "',
                        zip_code = '" . e($liveform->get($prefix . 'zip_code')) . "',
                        country = '" . e($liveform->get($prefix . 'country')) . "',
                        $sql_address_type
                        phone_number = '" . e($liveform->get($prefix . 'phone_number')) . "'
                    WHERE id = '" . e($address_book_id) . "'");

            // Otherwise recipient is not already in the address book, so create recipient
            } else {
                db(
                    "INSERT INTO address_book (
                        user,
                        ship_to_name,
                        salutation,
                        first_name,
                        last_name,
                        company,
                        address_1,
                        address_2,
                        city,
                        state,
                        zip_code,
                        country,
                        address_type,
                        phone_number)
                    VALUES (
                        '" . e(USER_ID) . "',
                        '" . e($recipient['ship_to_name']) . "',
                        '" . e($liveform->get($prefix . 'salutation')) . "',
                        '" . e($liveform->get($prefix . 'first_name')) . "',
                        '" . e($liveform->get($prefix . 'last_name')) . "',
                        '" . e($liveform->get($prefix . 'company')) . "',
                        '" . e($liveform->get($prefix . 'address_1')) . "',
                        '" . e($liveform->get($prefix . 'address_2')) . "',
                        '" . e($liveform->get($prefix . 'city')) . "',
                        '" . e($liveform->get($prefix . 'state')) . "',
                        '" . e($liveform->get($prefix . 'zip_code')) . "',
                        '" . e($liveform->get($prefix . 'country')) . "',
                        '" . e($liveform->get($prefix . 'address_type')) . "',
                        '" . e($liveform->get($prefix . 'phone_number')) . "')");
            }
        }
    }
}

// if the order has not been submitted yet, then forward user back to express order screen
if ($order_submitted == false) {
    // page_id falls back to GET because gateway callbacks (Iyzico /
    // PayPal / 3DS) come in via a fresh HTTP request that puts the id
    // on the query string, not in $_POST. Without the GET fallback this
    // redirect would land on the site homepage (empty page name → PATH
    // alone) instead of the express order page.
    $_eo_redirect_pid = !empty($_POST['page_id']) ? (int)$_POST['page_id']
                       : (!empty($_GET['page_id'])  ? (int)$_GET['page_id']  : 0);
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . get_page_name($_eo_redirect_pid));
    exit();

// else the order has been submitted, so perform validation and then submit order
} else {
    // The same checkout sent once more, after its order was placed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_sent_again.php');
    pg_order_sent_again_receipt('express_order');

    require(dirname(__FILE__) . '/submit_order.php');

    // validate billing and payment information and submit order
    submit_order('express order');
}