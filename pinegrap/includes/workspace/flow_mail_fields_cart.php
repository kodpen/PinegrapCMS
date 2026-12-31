<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a flow's e-mail box fills in a run a left cart started
 * (order.abandoned): the fields a campaign profile's reminder fills, the code
 * that opens the cart among them, from the cart as it stands when the mail
 * goes, and why a reminder is no longer due.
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
 * The cart and whose it is: contact_id 0 and no address for one left by
 * whoever had the contact's number before (pg_contact_since_rows()).
 *
 * @param array $payload the event's data (id is the order)
 * @return array|null null when the order is gone
 */
function ws_flow_mail_cart_row($payload)
{
    $row = db_item("SELECT orders.id, orders.status, orders.contact_id, orders.order_date, orders.reference_code, contacts.email_address AS contact_email_address
        FROM orders
        LEFT JOIN contacts ON contacts.id = orders.contact_id
        WHERE orders.id = '" . (int) ($payload['id'] ?? 0) . "'");

    if (!is_array($row)) {
        return null;
    }

    $row = pg_contact_since_rows('orders', array($row))[0];

    return ((int) $row['contact_id'] > 0) ? $row : array('contact_id' => 0, 'contact_email_address' => '') + $row;
}

/**
 * Who a reminder goes to: a cart has no billing address yet, so its contact,
 * in the language the cart was filled in.
 *
 * @param array $payload the event's data
 * @return array email, contact_id, language ('' for the site's own)
 */
function ws_flow_mail_cart_person($payload)
{
    $row = ws_flow_mail_cart_row($payload);

    return array(
        'email'      => (string) ($row['contact_email_address'] ?? ''),
        'contact_id' => (int) ($row['contact_id'] ?? 0),
        'language'   => $row ? pg_auto_campaign_order_language((int) $row['id']) : '',
    );
}

/**
 * The fields of one mail, or why none is sent.
 *
 * @param string $event
 * @param array  $payload the event's data
 * @param array  $owner   the flow's owner, whose right to the order is asked
 *                        as it is now
 * @param array  $to      person, copied (ws_flow_mail_family())
 * @param int    $now
 * @return array ws_flow_mail_family()
 */
function ws_flow_mail_cart_build($event, $payload, $owner, $to, $now)
{
    $row = ws_flow_mail_cart_row($payload);
    $readable = $row && ws_step_record_get_read($owner, 'order', (int) $row['id']);

    // Only the customer's own mail stops: a notice to anybody else goes
    // whatever became of the cart.
    if (empty($to['person'])) {
        return array('fields' => ws_flow_mail_cart_fields($readable ? (int) ($payload['found_at'] ?? $now) : 0, ''));
    }

    if ($row && !$readable) {
        return array('not_due' => lang('The flow\'s owner may not read the record the run is about, so no e-mail was sent.'));
    }

    $why = ws_flow_mail_cart_not_due($row);

    if ($why !== '') {
        return array('not_due' => $why);
    }

    return array('fields' => ws_flow_mail_cart_fields((int) ($payload['found_at'] ?? $now), empty($to['copied']) ? (string) $row['reference_code'] : ''));
}

/**
 * Why the customer is no longer reminded of a cart: what the general job
 * asked before it told the flows (job.php), and what e-mail campaigns ask
 * before a reminder goes, as it is now.
 *
 * @param array|null $row ws_flow_mail_cart_row()
 * @return string '' while the reminder is due
 */
function ws_flow_mail_cart_not_due($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_left_flow.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');

    if (!$row || ((string) $row['status'] !== 'incomplete')) {
        return lang('The cart was ordered or is no longer there, so nothing was sent.');
    }

    $id = (int) $row['id'];

    if (!ECOMMERCE
        || !db_value("SELECT orders.id FROM orders WHERE orders.id = '" . $id . "' AND " . pg_abandoned_order_lines_sql(pg_order_item_active_sql()))
        || pg_abandoned_order_places_lapsed($id)) {
        return lang('The cart holds nothing that can be ordered now, so nothing was sent.');
    }

    if (pg_cart_left_ordered_since($row)) {
        return lang('The customer has placed another order since, so nothing was sent.');
    }

    // Staff filled the cart as the customer (pg_cart_staff_unreminded()), or
    // called its reminder off.
    if (db_value("SELECT id FROM email_campaigns WHERE order_id = '" . $id . "' AND action = 'order_abandoned' AND status = 'cancelled' LIMIT 1")) {
        return lang('The reminder of this cart was cancelled, so nothing was sent.');
    }

    if (pg_email_campaign_account_disabled('order_abandoned', (string) $row['contact_email_address'])) {
        return lang('The customer\'s account is disabled, so nothing was sent.');
    }

    return '';
}

/**
 * The fields, both always there. Pure.
 *
 * @param int    $found_at when the cart was found left, 0 for not told
 * @param string $code     orders.reference_code, which opens the cart for
 *                         whoever holds it; '' for a mail that may not
 * @return array replace_variables() fields, `link` on the code
 */
function ws_flow_mail_cart_fields($found_at, $code)
{
    return array(
        array('name' => 'action_date_and_time', 'data' => ((int) $found_at > 0) ? date('Y-m-d H:i:s', (int) $found_at) : '', 'type' => 'date and time'),
        array('name' => 'order_reference_code', 'data' => (string) $code, 'type' => '', 'link' => true),
    );
}

/**
 * The fields "Add value" offers for the start.
 *
 * @param string $event
 * @return array of array key, label, word
 */
function ws_flow_mail_cart_words($event)
{
    return array(
        array('key' => 'order_reference_code', 'label' => lang('Cart link code'), 'word' => lang('the code at the end of a link that opens the cart again (cart page address, then ?r= and this value)')),
        array('key' => 'action_date_and_time', 'label' => lang('Cart found left'), 'word' => lang('the day and time the cart was found left')),
    );
}
