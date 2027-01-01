<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The customer a paid order names when the visitor comes back from the
 * payment page with nobody signed in.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The account and the contact an order left for the payment page with, for a
 * return that nobody is signed in to: the sign-in can end while the customer
 * pays. pg_order_complete_from_payment() reads the same two columns, so the
 * return and the service's own message name one customer.
 *
 * Only for a request pg_payment_return_gate() let through, which submit_order()
 * asks first: any other request must not bind an order to an account.
 *
 * @param mixed $mode     the request's mode parameter
 * @param int   $order_id the session's order
 * @return array|null user_id ('' for a guest's order, or one whose account is gone) and contact_id (0 when
 *                    neither the order's nor the account's contact exists);
 *                    null when the request is no payment return
 */
function pg_payment_return_customer($mode, $order_id)
{
    if (!pg_payment_is_return_mode($mode)) {
        return null;
    }

    $order = db_item("SELECT user_id, contact_id FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order)) {
        return null;
    }

    // An account deleted during the payment leaves a guest's order.
    $user_id = ((int) $order['user_id'] > 0) ? (int) db_value("SELECT user_id FROM user WHERE user_id = '" . (int) $order['user_id'] . "'") : 0;
    $contact_id = (int) db_value("SELECT id FROM contacts WHERE id = '" . (int) $order['contact_id'] . "'");

    // The order's contact was deleted during the payment: the account's own.
    if (($contact_id <= 0) && ($user_id > 0)) {
        $contact_id = (int) db_value("SELECT contacts.id FROM user INNER JOIN contacts ON contacts.id = user.user_contact WHERE user.user_id = '" . $user_id . "'");
    }

    return array('user_id' => ($user_id > 0) ? $user_id : '', 'contact_id' => $contact_id);
}
