<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which address an e-mail about a placed order goes to: a return, a
 * cancellation, a refund. The customer may have another address since the day
 * they ordered; the one kept on their contact is the one they read now. One
 * function decides it, and the screens name the address it gives.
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
 * Whether an order's e-mails follow the address of its contact: the contact
 * is still the person who placed the order. Pure.
 *
 * Not for an order a marketplace sold: its address is the relay made for that
 * one order, while the contact is shared by all of the buyer's. A contact with
 * an account is the order's customer when that account placed the order or is
 * known to be older than it.
 *
 * @param array $row type, user_id and order_date of the order; account_id
 *                   and account_created (unix time, 0 while unknown) of the
 *                   contact's account, 0 for none
 * @return bool
 */
function pg_order_mail_address_follows($row)
{
    if ((string) ($row['type'] ?? '') === 'marketplace') {
        return false;
    }

    $account_id = (int) ($row['account_id'] ?? 0);

    if (($account_id <= 0) || ($account_id === (int) ($row['user_id'] ?? 0))) {
        return true;
    }

    $created = (int) ($row['account_created'] ?? 0);

    return ($created > 0) && ($created <= (int) ($row['order_date'] ?? 0));
}

/**
 * The address of the two: the contact's while the order follows it and it is
 * one, else the order's. Pure.
 *
 * @param array $row billing_email_address, contact_email_address and what
 *                   pg_order_mail_address_follows() reads
 * @return string '' when neither is an address
 */
function pg_order_mail_address_of($row)
{
    $contact = trim((string) ($row['contact_email_address'] ?? ''));

    if ((strpos($contact, '@') !== false) && pg_order_mail_address_follows($row)) {
        return $contact;
    }

    $order = trim((string) ($row['billing_email_address'] ?? ''));

    return (strpos($order, '@') !== false) ? $order : '';
}

/**
 * The address an e-mail about a placed order goes to.
 *
 * Of several accounts on one contact the one that placed the order counts,
 * else the newest.
 *
 * @param int $order_id
 * @return string '' when there is none
 */
function pg_order_mail_address($order_id)
{
    $created = pg_schema_has('user', 'user_created') ? 'user.user_created' : '0';

    $row = db_item(
        "SELECT
            orders.billing_email_address,
            orders.user_id,
            orders.order_date,
            " . (pg_schema_has('orders', 'type') ? 'orders.type' : "''") . " AS type,
            contacts.email_address AS contact_email_address,
            user.user_id AS account_id,
            " . $created . " AS account_created
        FROM orders
        LEFT JOIN contacts ON (orders.contact_id > 0) AND (contacts.id = orders.contact_id)
        LEFT JOIN user ON (contacts.id > 0) AND (user.user_contact = contacts.id)
        WHERE orders.id = '" . (int) $order_id . "'
        ORDER BY (user.user_id <=> orders.user_id) DESC, account_created DESC, user.user_id DESC
        LIMIT 1");

    return is_array($row) ? pg_order_mail_address_of($row) : '';
}
