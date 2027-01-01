<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The private folder access of a subscription changed to another product. A
 * product without an Access duration gives its folder for the periods paid
 * with it: the folder of the product left closes at the first renewal charged
 * with another one, as the folders of an ended subscription do
 * (subscription_folder_access.php). Which product was left is read from the
 * orders the subscription was charged with, so a change that no charge took
 * leaves nothing behind.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access.php');

/**
 * The paid renewals of subscriptions that have an order, in the order they
 * were charged, each with the product of its order's first line.
 *
 * @param int[] $ids
 * @return array[] by subscription id, lists of event_id, order_id, product_id
 */
function pg_subscription_folder_access_charged(array $ids)
{
    $charged = array();

    if ($ids === array()) {
        return $charged;
    }

    foreach ((array) db_items("SELECT e.subscription_id, e.id AS event_id, e.order_id, oi.product_id
        FROM subscription_events AS e
        INNER JOIN order_items AS oi ON oi.order_id = e.order_id
        WHERE (e.subscription_id IN (" . implode(', ', array_map('intval', $ids)) . ")) AND (e.kind = 'renewed') AND (e.order_id > 0)
        ORDER BY e.id ASC, oi.id ASC") as $row) {
        $charged[(int) $row['subscription_id']][(int) $row['event_id']] = $charged[(int) $row['subscription_id']][(int) $row['event_id']] ?? $row;
    }

    return array_map('array_values', $charged);
}

/**
 * The orders of a subscription whose product a later charge left for another
 * one. Pure.
 *
 * @param array   $row     order_id and first_product_id, the first order's
 * @param array[] $charged its rows of pg_subscription_folder_access_charged()
 * @return array order id => the event id of the first renewal charged with
 *               another product
 */
function pg_subscription_folder_access_left($row, array $charged)
{
    $orders = array(array('event_id' => 0, 'order_id' => $row['order_id'], 'product_id' => $row['first_product_id'] ?? 0));
    $left = array();

    foreach (array_merge($orders, $charged) as $index => $order) {
        foreach (array_slice($charged, $index) as $later) {
            if ((int) $later['product_id'] !== (int) $order['product_id']) {
                $left[(int) $order['order_id']] = (int) $later['event_id'];
                break;
            }
        }
    }

    return $left;
}

/**
 * The latest charge, skip or skip taken back of a subscription before one of
 * its events.
 *
 * @param int $id
 * @param int $event_id
 * @return array|null kind and detail
 */
function pg_subscription_folder_access_before($id, $event_id)
{
    $event = db_item("SELECT kind, detail FROM subscription_events
        WHERE (subscription_id = '" . (int) $id . "') AND (kind IN ('renewed', 'skipped', 'skip_taken_back')) AND (id < '" . (int) $event_id . "')
        ORDER BY id DESC LIMIT 1");

    return is_array($event) ? $event : null;
}

/**
 * Closes the folders of the products a subscription has left, called by the
 * write of each paid renewal: those this charge left. A folder that stayed
 * open then, as another purchase gave it, closes with that one, and what the
 * shop opens by hand afterwards stays open. After a skipped delivery the folder
 * has closed with the skip, and the charge closes nothing.
 *
 * @param int $id
 * @param int $order_id the renewal's order, 0 when it could not be written:
 *                      nothing was given for the payment, and nothing closes
 * @return int the folders closed or shortened
 */
function pg_subscription_folder_access_changed($id, $order_id)
{
    $id = (int) $id;
    $charged = ((int) $order_id > 0) ? pg_subscription_folder_access_charged(array($id))[$id] ?? array() : array();
    $row = $charged ? db_item(pg_subscription_folder_access_sql("s.id = '" . $id . "'")) : null;
    $due = is_array($row) ? array_keys(pg_subscription_folder_access_left($row, $charged), (int) end($charged)['event_id'], true) : array();

    if ($due && ((string) (pg_subscription_folder_access_before($id, end($charged)['event_id'])['kind'] ?? '') === 'skipped')) {
        return 0;
    }

    $folders = $due ? pg_subscription_folder_access_close($row, $due) : array();

    if ($folders) {
        pg_subscription_event_write($id, 'folder_closed', 0, 0, '', implode(', ', array_column((array) db_items(
            "SELECT folder_name FROM folder WHERE folder_id IN (" . implode(', ', $folders) . ") ORDER BY folder_name ASC"), 'folder_name')));
    }

    return count($folders);
}

/**
 * The products whose folder access would end at the next charge, were it made
 * with this product: what pg_subscription_folder_access_changed() will close
 * and the customer then has no other way into. While a skip stands it is what
 * ends on the day left out and that charge would not open again; nothing once
 * that day has gone by. A right on a folder above, a
 * folder that is not private and a staff account lose nothing. Writes nothing.
 *
 * @param array $row        the subscriptions row: id, status, next_charge_at,
 *                          period
 * @param int   $product_id the product changed to
 * @return string[] product names, none when nothing closes
 */
function pg_subscription_folder_access_closing($row, $product_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

    $id = (int) $row['id'];
    $first = db_item(pg_subscription_folder_access_sql("s.id = '" . $id . "'"));

    if (!is_array($first)) {
        return array();
    }

    // Paused past its charge day, it is charged on the day a resume gives it.
    $resumed = ((string) $row['status'] === 'paused') ? pg_subscription_transition_fields($first + $row, 'active', time()) : null;
    $day = date('Y-m-d', (int) ($resumed['next_charge_at'] ?? $row['next_charge_at']));

    $skipped = pg_subscription_skip_left_out($first);

    if (($skipped !== '') && ($skipped < date('Y-m-d'))) {
        return array();
    }

    $charged = pg_subscription_folder_access_charged(array($id))[$id] ?? array();
    $charged[] = array('event_id' => PHP_INT_MAX, 'order_id' => 0, 'product_id' => (int) $product_id);
    $due = array_keys(pg_subscription_folder_access_left($first, $charged), PHP_INT_MAX, true);
    $new = (int) db_value("SELECT private_folder FROM products WHERE (id = '" . (int) $product_id . "') AND (grant_private_access = '1')");
    $sold = array_column($charged, 'product_id', 'order_id');
    $products = array();

    foreach ($due ? pg_subscription_folder_access_gave($first, $due) : array() as $given) {
        $above = pg_order_access_folder_and_above($given['folder']);

        if (in_array($new, $above, true)
            || ((int) db_value("SELECT COUNT(*) FROM user WHERE (user_id = '" . $given['user_id'] . "') AND (user_role = '3')") < 1)
            || ((string) db_value("SELECT folder_access_control_type FROM folder WHERE folder_id = '" . $given['folder'] . "'") !== 'private')) {
            continue;
        }

        $rights = array_column((array) db_items("SELECT aclfolder_folder, aclfolder_rights, expiration_date FROM aclfolder
            WHERE (aclfolder_user = '" . $given['user_id'] . "') AND (aclfolder_folder IN (" . implode(', ', $above) . "))"), null, 'aclfolder_folder');
        $own = $rights[$given['folder']] ?? null;
        unset($rights[$given['folder']]);

        if (!$own || ((int) $own['aclfolder_rights'] !== 1) || !pg_order_access_folder_given(array($own), ($skipped !== '') ? $skipped : $day) || pg_order_access_folder_given($rights, $day)) {
            continue;
        }

        $until = pg_order_folder_access_bought_until(array_filter(pg_order_folder_access_bought_lines($given['user_id'], $given['folder']), function ($line) use ($first, $due) {
            return !in_array((int) $line['order_id'], $due, true)
                || (((int) $line['order_id'] === (int) $first['order_id']) && ((int) $line['order_item_id'] !== (int) $first['order_item_id']));
        }));

        if (($until !== '0000-00-00') && ($until < $day)) {
            $products[] = (int) ($sold[(int) $given['order']['id']] ?? $first['first_product_id']);
        }
    }

    return !$products ? array() : array_map(function ($product) {
        return pg_product_store_name($product['short_description'], $product['name']);
    }, (array) db_items("SELECT name, short_description FROM products WHERE id IN (" . implode(', ', array_unique($products)) . ") ORDER BY id ASC"));
}
