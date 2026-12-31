<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A left cart as a start of automation flows (order.abandoned): whether a
 * flow waits for one, which carts and customers of the week were already
 * told to the flows, and the announcement. The general job's left-cart pass
 * (job.php) finds the cart by the rules it makes the reminder of a campaign
 * profile by.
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
 * Whether pg_event_record() would keep an order.abandoned now: flows or the
 * Workspace run and a live start waits for the event. Asked before the pass
 * reads a cart for it.
 *
 * @return bool
 */
function pg_cart_left_flow_waits()
{
    $workspace = defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED;

    return ($workspace || pg_flows_enabled())
        && pg_schema_has('ws_events_in') && pg_schema_has('ws_flow_runs')
        && pg_event_workspace_kept('order.abandoned', $workspace, pg_event_workspace_waiting_rules('order.abandoned', !$workspace));
}

/**
 * The carts told to the flows since a moment, with whose they are: one query
 * for the pass, however many carts it holds. An event is kept a week after it
 * was taken, so it also names a cart whose start still waits its turn or was
 * passed over; a run names one that began after such a wait. A cart left by
 * whoever had the contact's number before comes with contact_id 0.
 *
 * @param int $since
 * @return array[] id, contact_id, order_date, contact_email_address
 */
function pg_cart_left_flow_rows($since)
{
    // The order's number behind "key:order.abandoned:" and in "_key".
    return pg_contact_since_rows('orders', (array) db_items(
        "SELECT orders.id, orders.contact_id, orders.order_date, contacts.email_address AS contact_email_address
        FROM (
            SELECT CAST(SUBSTRING(start_key, 21) AS UNSIGNED) AS order_id
            FROM ws_flow_runs
            WHERE start_key LIKE 'key:order.abandoned:%' AND started_at >= '" . (int) $since . "'
            UNION
            SELECT CAST(SUBSTRING_INDEX(payload, '\"_key\":\"', -1) AS UNSIGNED) AS order_id
            FROM ws_events_in
            WHERE event = 'order.abandoned' AND created_at >= '" . (int) $since . "'
        ) AS told
        INNER JOIN orders ON orders.id = told.order_id
        LEFT JOIN contacts ON contacts.id = orders.contact_id"));
}

/**
 * What holds a cart back, out of the carts told. One left by whoever had the
 * contact's number before (contact_id 0, pg_contact_since_rows()) names its
 * cart alone. Pure.
 *
 * @param array[] $rows id, contact_id, contact_email_address
 * @param array   $told what the pass has so far
 * @return array orders, contacts, addresses, each value => true
 */
function pg_cart_left_flow_told(array $rows, array $told = array())
{
    $told += array('orders' => array(), 'contacts' => array(), 'addresses' => array());

    foreach ($rows as $row) {
        $told['orders'][(int) $row['id']] = true;

        if ((int) $row['contact_id'] === 0) {
            continue;
        }

        $told['contacts'][(int) $row['contact_id']] = true;

        foreach (((string) $row['contact_email_address'] !== '') ? pg_email_spellings(array($row['contact_email_address'])) : array() as $address) {
            $told['addresses'][$address] = true;
        }
    }

    return $told;
}

/**
 * Whether a cart is told to no flow: it was already, or another cart of the
 * same customer was within the week. The customer is known by contact and by
 * address, as the reminder of a campaign profile knows them. Pure.
 *
 * @param array $told  pg_cart_left_flow_told()
 * @param array $order id, contact_id, contact_email_address
 * @return bool
 */
function pg_cart_left_flow_held(array $told, array $order)
{
    if (isset($told['orders'][(int) $order['id']]) || isset($told['contacts'][(int) $order['contact_id']])) {
        return true;
    }

    foreach (pg_email_spellings(array($order['contact_email_address'])) as $address) {
        if (isset($told['addresses'][$address])) {
            return true;
        }
    }

    return false;
}

/**
 * Tells the flows of a left cart. The code of its link is no part of it: the
 * e-mail box reads that as the mail goes (flow_mail_fields_cart.php).
 *
 * @param int $order_id
 * @param int $now
 * @return void
 */
function pg_cart_left_flow_announce($order_id, $now)
{
    pg_event_record('order.abandoned', array(
        'id'           => (int) $order_id,
        'order_number' => null,
        'found_at'     => (int) $now,
        '_key'         => (string) (int) $order_id,
    ));
}

/**
 * Whether the customer of a cart has ordered since: a later order, likely
 * the same shopping, of the contact or of any contact with the address. An
 * order of whoever had a contact's number before is not the customer's.
 *
 * @param array $order contact_id, contact_email_address, order_date
 * @return bool
 */
function pg_cart_left_ordered_since(array $order)
{
    return (bool) db_value(
        "SELECT orders.id
        FROM orders
        LEFT JOIN contacts ON orders.contact_id = contacts.id
        WHERE
            (orders.status != 'incomplete')
            AND (orders.order_date > '" . (int) $order['order_date'] . "')
            AND
            (
                (orders.contact_id = '" . (int) $order['contact_id'] . "')
                OR (" . pg_email_address_sql('contacts.email_address', $order['contact_email_address']) . ")
            )" . pg_contact_since_sql('orders', null) . "
        LIMIT 1");
}
