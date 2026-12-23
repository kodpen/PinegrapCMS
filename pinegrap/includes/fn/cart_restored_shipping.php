<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A line that comes back to a recipient whose address and shipping method are
 * already chosen: whether that method still carries everything the recipient
 * holds, and what the shopper is told when it does not. Used by
 * cart_action.php. Loaded by its callers.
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
 * What the shopper is told when a line came back to a recipient that cannot
 * be shipped as chosen.
 *
 * @param bool   $deliverable whether the product may go to the address at all
 * @param string $product     the line's name, plain text
 * @return string HTML
 */
function pg_cart_restored_shipping_text($deliverable, $product)
{
    if (!$deliverable) {
        return lang(array('string' => 'Sorry, {var:1} cannot be delivered to its shipping address. Please remove it or change the address.', 'vars' => array(h($product))));
    }

    return lang(array('string' => 'The shipping method you chose cannot be used with {var:1}. Please choose the shipping again.', 'vars' => array(h($product))));
}

/**
 * Checks a complete recipient again after a line came back to it. Shipping
 * that still holds is charged for the lines there are now; otherwise the
 * recipient is marked incomplete, which stops the order until the shopper has
 * been through its shipping again (submit_order.php).
 *
 * @param int    $ship_to_id
 * @param int    $product_id   the product that came back
 * @param string $product_name
 * @return string HTML of the message for the shopper, '' when the shipping holds
 */
function pg_cart_restored_shipping_check($ship_to_id, $product_id, $product_name)
{
    $ship_to = db_item(
        "SELECT id, address_1, state, zip_code, country, arrival_date, shipping_method_id, complete
        FROM ship_tos
        WHERE id = '" . (int) $ship_to_id . "'");

    if (!$ship_to || ($ship_to['complete'] != 1)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/shipping.php');

    $deliverable = validate_product_for_destination($product_id, $ship_to['country'], $ship_to['state']);

    if ($deliverable) {
        $check = check_shipping_method(array(
            'shipping_method_id' => $ship_to['shipping_method_id'],
            'ship_to_id' => $ship_to['id'],
            'address_1' => $ship_to['address_1'],
            'state' => $ship_to['state'],
            'zip_code' => $ship_to['zip_code'],
            'country' => $ship_to['country'],
            'arrival_date' => $ship_to['arrival_date']));

        if ($check['status'] === 'success') {
            update_shipping_cost_for_ship_to($ship_to['id']);

            return '';
        }
    }

    db("UPDATE ship_tos SET complete = 0 WHERE id = '" . (int) $ship_to['id'] . "'");

    return pg_cart_restored_shipping_text($deliverable, $product_name);
}
