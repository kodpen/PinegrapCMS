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

// Include-only: opened by its address, nothing has defined the constant.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Used directly after a user logs in, in order to connect user to order, so we have someone to
// email for abandon cart emails.

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');

function connect_user_to_order() {

    // If there is no order in session, or user is not logged in, or user is ghosting, then we don't
    // need to do anything.
    if (
        !($_SESSION['ecommerce']['order_id'] ?? '')
        or !isset($_SESSION['sessionusername'])
        or !empty($_SESSION['software']['ghost'])
    ) {
        return;
    }

    $order = db_item(
        "SELECT id, user_id, contact_id, billing_email_address FROM orders
        WHERE (id = '" . e(($_SESSION['ecommerce']['order_id'] ?? '')) . "') AND (status = 'incomplete')");

    // If the order was not found, then we don't need to do anything.
    if (!$order) {
        return;
    }

    // The next cart or checkout page works the prices and offers out for the
    // account (pg_cart_follow_sign_in()).
    $_SESSION['ecommerce']['signed_in_order_id'] = (int) $order['id'];

    if (!pg_order_joins_at_sign_in($order)) {
        return;
    }

    // Get user id and contact id.
    $user = db_item(
        "SELECT
            user_id AS id,
            user_contact AS contact_id,
            user_email AS email
        FROM user
        WHERE " . pg_email_address_sql('user_username', $_SESSION['sessionusername']));

    // An order whose payment has started keeps its customer until the payment
    // is settled.
    if (!$user || !pg_order_under_payment_may_bind($order['id'])) {
        return;
    }

    // Update user and contact for order.
    db(
        "UPDATE orders
        SET
            user_id = '" . e($user['id']) . "',
            contact_id = '" . (int) $user['contact_id'] . "'
        WHERE id = '" . e(($_SESSION['ecommerce']['order_id'] ?? '')) . "'");

    // An address typed a moment ago stays in the shipping forms.
    pg_guest_addresses_note($order, $user);
    pg_payment_order_unlock($order['id']);

    // The browser keeps the cart as the account's from here on.
    pg_cart_saved_remember();
}