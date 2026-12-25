<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The recipient a checkout asks for next when one is done or has left the
 * order, or the cart goes on to the checkout (shipping_method.php,
 * remove_item_from_cart.php, cart_action.php). Loaded by its callers.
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

/**
 * Where the designer cart's Checkout goes on to when its next page is the
 * address step of the step by step checkout: that page takes one recipient
 * at a time and refuses a visitor who names none, so the first one without
 * shipping is named, as the classic cart does (shopping_cart.php). With every
 * recipient's shipping chosen the billing or order preview page is next. Any
 * other page, an express order page included, is left as it is.
 *
 * @param int    $order_id
 * @param string $checkout_to the path the cart page asked for
 * @param int    $cart_page_id
 * @return string
 */
function pg_cart_checkout_url($order_id, $checkout_to, $cart_page_id)
{
    $ecommerce = $_SESSION['ecommerce'] ?? array();
    $address_page_id = (int) ($ecommerce['shipping_address_and_arrival_page_id'] ?? 0);
    $name = ($address_page_id > 0) ? (string) get_page_name($address_page_id) : '';

    if (($name === '') || ($checkout_to !== PATH . encode_url_path($name)) || pg_checkout_page_is_express($address_page_id)) {
        return $checkout_to;
    }

    $ship_to_id = pg_checkout_next_recipient($order_id, 0);

    if ($ship_to_id > 0) {
        return $checkout_to . '?ship_to_id=' . $ship_to_id;
    }

    $next_page_id = (int) ($ecommerce['order_preview_page_id'] ?? 0);

    if (($next_page_id <= 0) || !db_value("SELECT billing_complete FROM orders WHERE id = '" . (int) $order_id . "'")) {
        $next_page_id = pg_checkout_next_page_id('shopping_cart', (int) $cart_page_id, (int) ($ecommerce['billing_information_page_id'] ?? 0));
    }

    $name = ($next_page_id > 0) ? (string) pg_live_page_name($next_page_id) : '';

    return ($name === '') ? $checkout_to : PATH . encode_url_path($name);
}
