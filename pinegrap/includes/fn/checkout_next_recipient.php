<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The recipient a checkout asks for next when one is done or has left the
 * order (shipping_method.php, remove_item_from_cart.php). Loaded by its
 * callers.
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
 * The next of the recipients still to be asked: the first after the current
 * one, else the first of those before it, which was passed over.
 *
 * @param array $waiting ids of the recipients without shipping, in order
 * @param int   $current the recipient just left
 * @return int 0 when none is waiting
 */
function pg_checkout_next_recipient_pick($waiting, $current)
{
    $first = 0;

    foreach ($waiting as $id) {
        $id = (int) $id;

        if ($id > (int) $current) {
            return $id;
        }

        if (($first === 0) && ($id !== (int) $current)) {
            $first = $id;
        }
    }

    return $first;
}

/**
 * The next recipient of an order whose shipping is not chosen yet. One whose
 * every line is saved for later is not asked.
 *
 * @param int $order_id
 * @param int $current the recipient just left
 * @return int ship_tos.id, 0 when none is waiting
 */
function pg_checkout_next_recipient($order_id, $current)
{
    return pg_checkout_next_recipient_pick(db_values(
        "SELECT id
        FROM ship_tos
        WHERE (order_id = '" . (int) $order_id . "') AND (complete = 0)" . pg_ship_to_active_sql() . "
        ORDER BY id"), $current);
}
