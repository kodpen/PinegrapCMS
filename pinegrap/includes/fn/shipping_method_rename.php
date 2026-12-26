<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What another name does to a shipping method orders already use, in the one
 * sentence every door that renames a method gives: Edit Shipping Method, the
 * list's quick edit, POST /store/shipping-methods/{id} and the Workspace's
 * change. It is said, and the save goes through.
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
 * Whether an order past the cart goes with a shipping method: one row is
 * enough, nothing is counted. STRAIGHT_JOIN keeps ship_tos first, so the
 * read ends at the method's first order.
 *
 * @param int $shipping_method_id
 * @return bool
 */
function pg_shipping_method_has_orders($shipping_method_id)
{
    $result = db_q(
        "SELECT 1
        FROM ship_tos
        STRAIGHT_JOIN orders ON orders.id = ship_tos.order_id
        WHERE ship_tos.shipping_method_id = ? AND orders.status != 'incomplete'
        LIMIT 1", array((int) $shipping_method_id));

    return $result && ($result->num_rows > 0);
}

/**
 * What another name does to a method orders already use: an order keeps the
 * method's id, and its screens and papers read the name of today.
 *
 * @return string
 */
function pg_shipping_method_rename_text()
{
    return lang('Orders that already used this method, and their papers, show the new name too. For a new carrier, create a shipping method of its own.');
}

/**
 * The sentence for a change that gives a method another name: '' while the
 * name stays, which asks the database nothing, and '' when no order uses the
 * method.
 *
 * @param int    $shipping_method_id
 * @param string $stored the name before the change
 * @param string $new    the name it gives
 * @return string plain text
 */
function pg_shipping_method_renamed_text($shipping_method_id, $stored, $new)
{
    if (((string) $stored === (string) $new) || !pg_shipping_method_has_orders($shipping_method_id)) {
        return '';
    }

    return pg_shipping_method_rename_text();
}
