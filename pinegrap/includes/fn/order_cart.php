<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which incomplete orders are carts: the one condition the Orders list and
 * every figure that counts carts ask, so a figure and the list it opens hold
 * the same orders.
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
 * The condition that leaves an incomplete order without a line out. The order
 * is opened before the shop knows whether the product can be added
 * (initialize_order()), so a refused "Add to cart" leaves one behind that
 * nobody put anything in: it is no cart left without ordering. A line saved
 * for later counts, since the shopper did put it in. A placed order is kept
 * whatever its lines.
 *
 * Asked as one line's id, not with EXISTS: over a shop's long history MariaDB
 * answers an EXISTS inside an OR by reading every order line first, even for
 * the 50 newest carts. This one looks an order up by its index. Pure.
 *
 * @return string SQL over the outer query's `orders`, in parentheses
 */
function pg_order_cart_lines_sql()
{
    return "((orders.status <> 'incomplete') OR ((SELECT cart_line.id FROM order_items AS cart_line WHERE cart_line.order_id = orders.id LIMIT 1) IS NOT NULL))";
}
