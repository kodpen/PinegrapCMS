<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product that changed while it was in a cart: the lines whose product was
 * deleted, taken off sale or moved to the Recycle Bin, a product that became
 * shippable, a required product that cannot be bought. Used by
 * update_order_item_prices() and check_quantity() (includes/fn/ecommerce.php)
 * and by the checkout. Loaded by its callers.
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
 * Keeps the name of a line the pricing of the cart took off because its
 * product can no longer be sold, until a cart or checkout page tells the
 * shopper (pg_cart_gone_line_notices()). The pricing often runs in a request
 * that shows nothing. Kept in the session, per order.
 *
 * @param int   $order_id
 * @param array $line product_name (the line's own), short_description
 * @return void
 */
function pg_cart_gone_line_keep($order_id, $line)
{
    $name = trim((string) ($line['short_description'] ?? ''));

    if ($name === '') {
        $name = trim((string) ($line['product_name'] ?? ''));
    }

    if ($name === '') {
        $name = lang('an item');
    }

    $_SESSION['ecommerce']['gone_lines'][(int) $order_id][$name] = true;
}

/**
 * What the shopper reads about the lines kept for this order: the checkout's
 * own sentence, once for each product. HTML. The names are forgotten, those
 * of an earlier cart too.
 *
 * @param int $order_id
 * @return string[]
 */
function pg_cart_gone_line_notices($order_id)
{
    $kept = $_SESSION['ecommerce']['gone_lines'][(int) $order_id] ?? array();
    unset($_SESSION['ecommerce']['gone_lines']);
    $notices = array();

    foreach (array_keys(is_array($kept) ? $kept : array()) as $name) {
        $notices[] = lang(array('string' => 'We are sorry, {var:1} has been removed from your order because it is not currently available.', 'vars' => array(h((string) $name))));
    }

    return $notices;
}

/**
 * Takes the lines whose product can no longer be sold off a cart and keeps
 * their names, as update_order_item_prices() does when it meets one.
 *
 * @param int $order_id
 * @return void
 */
function pg_cart_take_gone_lines($order_id)
{
    if ((int) $order_id <= 0) {
        return;
    }

    $lines = (array) db_items(
        "SELECT order_items.id, order_items.product_name, products.short_description
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND ((products.id IS NULL) OR (products.enabled != '1'))
        ORDER BY order_items.id");

    foreach ($lines as $line) {
        pg_cart_gone_line_keep($order_id, $line);
        remove_order_item($line['id']);
    }
}
