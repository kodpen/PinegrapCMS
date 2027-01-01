<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contact of an order that becomes a sale again after its contact was
 * deleted: a payment that comes late, a subscription's renewal, a cancelled
 * order restored, a replacement. Without a contact nobody can invoice the
 * order, and it stands in no list that would say so.
 *
 * As the checkout does for a cart whose contact is gone, the buyer's account
 * answers with its own contact, else a contact is made from the order's
 * billing details, opted out of mailings, and becomes the account's. The
 * order keeps it, so what comes next finds the same one. An erased person's order names nobody and gets
 * none.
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
 * The columns of a contact made from an order's billing details; none for an
 * order that names nobody. Pure.
 *
 * @param array $order billing_* columns of orders
 * @return array contacts column => value
 */
function pg_order_contact_gone_values(array $order)
{
    if (pg_privacy_order_erased($order)) {
        return array();
    }

    $columns = array(
        'salutation'         => array('billing_salutation', 50),
        'first_name'         => array('billing_first_name', 50),
        'last_name'          => array('billing_last_name', 50),
        'company'            => array('billing_company', 255),
        'email_address'      => array('billing_email_address', 100),
        'business_phone'     => array('billing_phone_number', 50),
        'business_address_1' => array('billing_address_1', 255),
        'business_address_2' => array('billing_address_2', 255),
        'business_city'      => array('billing_city', 50),
        'business_state'     => array('billing_state', 50),
        'business_zip_code'  => array('billing_zip_code', 50),
        'business_country'   => array('billing_country', 50),
    );
    $values = array();

    foreach ($columns as $column => $from) {
        $values[$column] = mb_substr(trim((string) ($order[$from[0]] ?? '')), 0, $from[1]);
    }

    return (implode('', array($values['first_name'], $values['last_name'], $values['company'], $values['email_address'])) === '') ? array() : $values;
}

/**
 * The contact an order belongs to now. One that is there is answered as it
 * is; for one that is gone, or whose number went to somebody else after the
 * order, the order is given the contact of its buyer.
 *
 * @param int $order_id
 * @return int contact id, 0 for an order without one
 */
function pg_order_contact_there($order_id)
{
    $order_id = (int) $order_id;
    $typed = pg_schema_has('orders', 'type');
    $order = db_item("SELECT id, user_id, contact_id, order_date, " . ($typed ? 'type' : "'' AS type") . ",
            billing_salutation, billing_first_name, billing_last_name, billing_company, billing_address_1, billing_address_2, billing_city, billing_state,
            billing_zip_code, billing_country, billing_phone_number, billing_email_address
        FROM orders WHERE id = '" . $order_id . "'");
    $contact_id = is_array($order) ? (int) $order['contact_id'] : 0;

    if ($contact_id <= 0) {
        return 0;
    }

    $there = function ($id) {
        return ((int) $id > 0) ? (int) db_value("SELECT id FROM contacts WHERE id = '" . (int) $id . "'") : 0;
    };

    if (($there($contact_id) > 0) && (((int) $order['order_date'] <= 0) || pg_contact_since_holds($contact_id, (int) $order['order_date']))) {
        return $contact_id;
    }

    // The user_id of a counter sale is whoever rang it up.
    $account = ((string) $order['type'] !== 'local') ? db_item("SELECT user_id, user_contact FROM user WHERE user_id = '" . (int) $order['user_id'] . "' AND user_id > 0") : null;
    $now = $account ? $there($account['user_contact']) : 0;

    if ($now === 0) {
        $now = pg_order_contact_make(pg_order_contact_gone_values($order));

        // An account without a contact takes the new one, as at the checkout.
        if ($account && ($now > 0)) {
            db_q("UPDATE user SET user_contact = ? WHERE user_id = ?", array((string) $now, (string) $account['user_id']));
        }
    }

    if ($now > 0) {
        db_q("UPDATE orders SET contact_id = ? WHERE id = ? AND contact_id = ?", array((string) $now, (string) $order_id, (string) $contact_id));
    }

    return $now;
}

/**
 * The buyer of an order whose payment comes after the checkout, as they are
 * now: an account deleted meanwhile leaves a guest's order, a contact that is
 * gone is taken anew (pg_order_contact_there()), and an erased person has no
 * address to write to or to open an account for.
 *
 * @param array $order orders row: id, user_id, contact_id, billing_email_address
 * @return array the row with the three columns as they hold now
 */
function pg_order_buyer_now(array $order)
{
    if (((int) $order['user_id'] > 0) && ((int) db_value("SELECT user_id FROM user WHERE user_id = '" . (int) $order['user_id'] . "'") === 0)) {
        $order['user_id'] = 0;
    }

    $order['contact_id'] = pg_order_contact_there((int) $order['id']);
    $order['billing_email_address'] = pg_privacy_shown_address($order['billing_email_address']);

    return $order;
}

/**
 * Adds the contact of pg_order_contact_gone_values().
 *
 * @param array $values
 * @return int contact id, 0 when there is nobody to add or it failed
 */
function pg_order_contact_make(array $values)
{
    if (!$values) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');
    $contact_id = pg_contact_insert(implode(' = ?, ', array_keys($values)) . " = ?, description = '', " . pg_contact_opt_in_sql(false, true, 0) . ", timestamp = UNIX_TIMESTAMP()", array_values($values));

    if ($contact_id > 0) {
        pg_audit_site_record('create', 'contacts', $contact_id);
        pg_audience_door_join($contact_id, pg_audience_orders_group_id());
    }

    return $contact_id;
}
