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

/**
 * Whether a required product can be put in the cart now: it is there, on
 * sale and in stock. Pure.
 *
 * @param array|null $product enabled, selection_type, inventory,
 *                            inventory_quantity, backorder; null when deleted
 * @return bool
 */
function pg_required_product_sold($product)
{
    return is_array($product) && ((int) ($product['enabled'] ?? 0) === 1) && (pg_cart_add_stock_refusal($product, 1) === '');
}

/**
 * Puts the product another one requires in the cart. False when it cannot be
 * bought now; the caller then shows pg_required_product_error().
 *
 * @param int $product_id
 * @return bool
 */
function pg_required_product_add($product_id)
{
    $product = db_item("SELECT enabled, selection_type, inventory, inventory_quantity, backorder FROM products WHERE id = '" . (int) $product_id . "'");

    return pg_required_product_sold($product ? $product : null) && (add_order_item($product_id, 1, 0, '', '') !== false);
}

/**
 * Why a product whose required product cannot be bought holds the order. HTML.
 *
 * @param string $name the product in the cart
 * @return string
 */
function pg_required_product_error($name)
{
    return lang(array('string' => 'Sorry, {var:1} cannot be ordered now, because it requires a product that is not currently available. Please remove it from your order to continue.', 'vars' => array(h($name))));
}

/**
 * Whether a cart line has to be given a recipient: shipping is on, its
 * product ships and the line goes to nobody, because the product did not
 * ship when it was added. Pure.
 *
 * @param bool       $shipping   ECOMMERCE_SHIPPING
 * @param int|string $shippable  products.shippable
 * @param int|string $ship_to_id order_items.ship_to_id
 * @return bool
 */
function pg_cart_line_needs_recipient($shipping, $shippable, $ship_to_id)
{
    return $shipping && ((int) $shippable === 1) && ((int) $ship_to_id === 0);
}

/**
 * Gives a line that goes to nobody the recipient an add to cart without a
 * name gets. The recipient's shipping has to be chosen again: what it holds
 * has changed.
 *
 * @param int $order_item_id
 * @return void
 */
function pg_cart_line_give_recipient($order_item_id)
{
    $ship_to_id = (int) create_or_get_ship_to('', '');
    db_q("UPDATE order_items SET ship_to_id = ? WHERE id = ?", array($ship_to_id, (int) $order_item_id));
    db_q("UPDATE ship_tos SET complete = 0 WHERE id = ?", array($ship_to_id));
}
