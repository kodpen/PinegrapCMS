<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

// Checks if at least one of many products is in cart and that there is a certain quantity.
// Just one of the passed products need to be cart for this function to return true. All of the
// passed products don't have to be in the cart. With 'items_only', a line that is money in another
// form (pg_offer_line_is_money(): a donation, a gift card) is not counted.

function check_for_products_in_cart($request) {

    $products = $request['products'];

    // If no required products were passed, then return false.
    if (!$products or !is_array($products)) {
        return false;
    }

    if (isset($request['quantity'])) {
        $quantity = $request['quantity'];
    } else {
        $quantity = 1;
    }

    $recipient = isset($request['recipient']) ? $request['recipient'] : array();

    // If there is no active order then return false. The guest view
    // (pg_offer_guest_view()) has an empty cart.
    if (!($_SESSION['ecommerce']['order_id'] ?? '') || pg_offer_guest_view()) {
        return false;
    }

    $sql_recipient = '';
    
    if (!empty($recipient['id'])) {
        $sql_recipient = "AND ship_to_id = '" . e($recipient['id']) . "'";
    }

    // Get the items the shopper put in the cart. A line an offer added
    // (added_by_offer) is left out, as in pg_offer_cart_quantity(): a gift
    // counted toward the rule that earns it kept its own offer alive once the
    // shopper took the paid items back out ("buy 2 from X or Y, get Y free"
    // stayed valid on one X and the free Y).
    $items = db_items("
        SELECT product_id, SUM(quantity) AS quantity,
            MAX(products.selection_type) AS product_selection_type, MAX(products.gift_card) AS product_gift_card
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE
            order_id = '" . e(($_SESSION['ecommerce']['order_id'] ?? '')) . "'" . pg_order_item_active_sql() . "
            AND (added_by_offer = '0')
            $sql_recipient
        GROUP BY product_id");

    $total_quantity = 0;

    // Loop through the items in the cart in order to determine if the required products and
    // quantity are in the cart.

    foreach ($items as $item) {

        if (!empty($request['items_only']) && pg_offer_line_is_money($item)) {
            continue;
        }

        // If this item is one of the required products, then increase the total quantity.
        if (array_finder($products, 'id', $item['product_id'])) {

            $total_quantity += $item['quantity'];

            // If we have found a total quantity that is greater than or equal to the required
            // quantity, then the required products and quantity are in the cart.
            if ($total_quantity >= $quantity) {
                return true;
            }
        }
    }

    // If we have gotten here then the required products and quantity were not found in cart.
    return false;
}