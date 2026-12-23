<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A recipient whose address and shipping method are already chosen: whether
 * they still hold for its lines when one comes back to it or the shopper goes
 * on to the checkout, and what the shopper is told when they do not. Used by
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
 * Checks the address and method of a complete recipient against its lines.
 * Shipping that still holds is charged for the lines there are now, by the
 * zone the method serves now; otherwise the recipient is marked incomplete,
 * which stops the order until the shopper has been through its shipping again
 * (submit_order.php).
 *
 * @param array $ship_to     the recipient's id, address_1, state, zip_code,
 *                           country, arrival_date and shipping_method_id
 * @param array $product_ids the products that must be allowed at the address
 * @return string '' when the shipping holds, 'destination' or 'method'
 */
function pg_cart_shipping_problem($ship_to, $product_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/shipping.php');

    $problem = '';

    foreach ($product_ids as $product_id) {
        if (!validate_product_for_destination($product_id, $ship_to['country'], $ship_to['state'])) {
            $problem = 'destination';
            break;
        }
    }

    if ($problem === '') {
        $check = check_shipping_method(array(
            'shipping_method_id' => $ship_to['shipping_method_id'],
            'ship_to_id' => $ship_to['id'],
            'address_1' => $ship_to['address_1'],
            'state' => $ship_to['state'],
            'zip_code' => $ship_to['zip_code'],
            'country' => $ship_to['country'],
            'arrival_date' => $ship_to['arrival_date']));

        if ($check['status'] === 'success') {
            db("UPDATE ship_tos SET zone_id = '" . (int) ($check['zone']['id'] ?? 0) . "' WHERE id = '" . (int) $ship_to['id'] . "'");
            update_shipping_cost_for_ship_to($ship_to['id']);

            return '';
        }

        $problem = 'method';
    }

    db("UPDATE ship_tos SET complete = 0 WHERE id = '" . (int) $ship_to['id'] . "'");

    return $problem;
}

/**
 * Checks a complete recipient again after a line came back to it.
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

    $problem = pg_cart_shipping_problem($ship_to, array($product_id));

    return ($problem === '') ? '' : pg_cart_restored_shipping_text($problem !== 'destination', $product_name);
}

/**
 * Checks every complete recipient of the cart again on the way to the
 * checkout, as the classic cart's Checkout button does (shopping_cart.php): a
 * line added since, or a method switched off since, may leave the chosen
 * shipping unusable. A recipient that fails is asked for its shipping again.
 *
 * @param int $order_id
 */
function pg_cart_checkout_shipping_check($order_id)
{
    $ship_tos = db_items(
        "SELECT id, address_1, state, zip_code, country, arrival_date, shipping_method_id
        FROM ship_tos
        WHERE (order_id = '" . (int) $order_id . "') AND (complete = 1)" . pg_ship_to_active_sql());

    foreach ((array) $ship_tos as $ship_to) {
        pg_cart_shipping_problem($ship_to, (array) db_values(
            "SELECT DISTINCT order_items.product_id
            FROM order_items
            WHERE order_items.ship_to_id = '" . (int) $ship_to['id'] . "'" . pg_order_item_active_sql('order_items')));
    }
}
