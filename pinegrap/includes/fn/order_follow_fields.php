<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order and the orders that follow it (an exchange, goods sent again) as
 * data: read for a whole list of orders at once for the Site API, and the
 * fields the order events carry.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_names.php');

/**
 * The orders each of these follows and is followed by: one query for the
 * list, and a second only where one of them follows another. An order not
 * completed yet follows nothing, as on View Order.
 *
 * @param array $rows orders rows: id, follows_order_id
 * @return array order id => number (the followed order's, null when it
 *               follows none or that one is gone), followed_by (rows of id,
 *               order_number, follows_kind, status, the oldest first); empty
 *               on a site whose update has not run yet
 */
function pg_orders_follow_chain(array $rows)
{
    $chain = array();
    $first = array();

    if (!$rows || !pg_order_send_again_ready()) {
        return $chain;
    }

    foreach ($rows as $row) {
        $chain[(int) $row['id']] = array('number' => null, 'followed_by' => array());

        if ((int) ($row['follows_order_id'] ?? 0) > 0) {
            $first[(int) $row['id']] = (int) $row['follows_order_id'];
        }
    }

    foreach ((array) db_items("SELECT id, order_number, follows_kind, status, follows_order_id FROM orders
        WHERE (follows_order_id IN (" . implode(',', array_keys($chain)) . ")) AND (status <> 'incomplete')
        ORDER BY id") as $row) {
        $of = (int) $row['follows_order_id'];
        unset($row['follows_order_id']);
        $chain[$of]['followed_by'][] = $row;
    }

    if ($first) {
        $numbers = array_column((array) db_items("SELECT id, order_number FROM orders WHERE id IN (" . implode(',', array_unique($first)) . ")"), 'order_number', 'id');

        foreach ($first as $id => $of) {
            $chain[$id]['number'] = isset($numbers[$of]) ? (string) $numbers[$of] : null;
        }
    }

    return $chain;
}

/**
 * What an order's events say of the order it follows. One row is read.
 *
 * @param int $order_id
 * @return array follows_kind ('' for a sale of its own), follows_order_id,
 *               follows_order_number; both null for one, the number alone
 *               when the followed order is gone
 */
function pg_order_follow_event_fields($order_id)
{
    $row = (((int) $order_id > 0) && pg_order_send_again_ready())
        ? db_item("SELECT orders.follows_kind, orders.follows_order_id, followed.order_number
            FROM orders
            LEFT JOIN orders AS followed ON (orders.follows_order_id > 0) AND (followed.id = orders.follows_order_id)
            WHERE orders.id = '" . (int) $order_id . "'")
        : null;
    $of = is_array($row) ? (int) $row['follows_order_id'] : 0;

    return array(
        'follows_kind'         => is_array($row) ? (string) $row['follows_kind'] : '',
        'follows_order_id'     => ($of > 0) ? $of : null,
        'follows_order_number' => (($of > 0) && ($row['order_number'] !== null)) ? (string) $row['order_number'] : null,
    );
}
