<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How many pieces of an offer's gift the stock leaves for a cart. The gift
 * is counted as a line of the cart, by the cart's own check
 * (check_inventory()): a gift that check would take out again is not put in.
 * Loaded by its callers in includes/fn/ecommerce.php.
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
 * The cart's lines and the stock they draw on, as pg_bundle_cart_allowance()
 * reads them, with the gift among them: in the place of the line that holds
 * it already, else after every other. Pure.
 *
 * @param array $rows     the cart's lines: id, product_id, quantity,
 *                        inventory, inventory_quantity, backorder,
 *                        minimum_quantity
 * @param array $gift     the gift's row in the same shape; its id is the line
 *                        that holds it, 0 for none
 * @param array $contents bundle id => rows of pg_bundle_items()
 * @return array lines and stock
 */
function pg_offer_gift_pool(array $rows, array $gift, array $contents)
{
    $placed = false;

    foreach ($rows as $key => $row) {
        if ((int) $row['id'] === (int) $gift['id']) {
            $rows[$key] = $gift;
            $placed = true;
        }
    }

    if (!$placed) {
        $rows[] = $gift;
    }

    $lines = array();
    $stock = array();
    $entry = function ($row) {
        return array(
            'tracked'   => ((string) $row['inventory'] === '1'),
            'quantity'  => (int) $row['inventory_quantity'],
            'backorder' => ((string) $row['backorder'] === '1'));
    };

    foreach ($rows as $row) {
        $product_id = (int) $row['product_id'];
        $line = array('id' => (int) $row['id'], 'product_id' => $product_id, 'quantity' => (int) $row['quantity'], 'minimum' => (int) $row['minimum_quantity']);

        if (isset($contents[$product_id])) {
            $line['backorder'] = ((string) $row['backorder'] === '1');
            $line['components'] = $contents[$product_id];

            foreach ($contents[$product_id] as $component) {
                $stock[(int) $component['product_id']] = $entry($component);
            }
        } elseif ($row['inventory'] !== null) {
            $stock[$product_id] = $entry($row);
        }

        $lines[] = $line;
    }

    return array('lines' => $lines, 'stock' => $stock);
}

/**
 * How many pieces of a gift can be given to a cart: the pieces the offer
 * gives, or what the stock leaves after the cart's other lines and the units
 * other checkouts hold. While the order is being paid the cart's check cuts
 * nothing, and neither does this.
 *
 * @param int $order_id
 * @param int $product_id the gift
 * @param int $wanted     the pieces the offer gives
 * @param int $line_id    the cart line that holds the gift already, 0 for none
 * @return int
 */
function pg_offer_gift_units($order_id, $product_id, $wanted, $line_id = 0)
{
    $order_id = (int) $order_id;
    $product_id = (int) $product_id;
    $wanted = (int) $wanted;

    if (pg_cart_checks_wait()) {
        return $wanted;
    }

    $gift = db_item("SELECT inventory, inventory_quantity, backorder, minimum_quantity FROM products WHERE id = '" . $product_id . "'");
    $bundles = pg_bundles_ready() ? pg_bundle_ids_among(array($product_id)) : array();

    // Nothing limits a product that tracks no stock or takes back orders.
    if (!$gift || (!$bundles && (((string) $gift['inventory'] !== '1') || ((string) $gift['backorder'] === '1')))) {
        return $wanted;
    }

    $gift += array('id' => (int) $line_id, 'product_id' => $product_id, 'quantity' => $wanted);
    $rows = (array) db_items(
        "SELECT
            order_items.id,
            order_items.product_id,
            order_items.quantity,
            products.inventory,
            products.inventory_quantity,
            products.backorder,
            products.minimum_quantity
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE (order_items.order_id = '" . $order_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    if (pg_bundles_ready()) {
        $bundles += pg_bundle_ids_among(array_column($rows, 'product_id'));
    }

    $pool = pg_offer_gift_pool($rows, $gift, $bundles ? pg_bundle_items_of(array_keys($bundles)) : array());

    // The pieces the gift gets when the cart is counted at a location.
    $units_at = function ($location_id) use ($pool, $order_id, $line_id) {
        $at_location = array();

        foreach ($pool['stock'] as $id => $entry) {
            if ($entry['tracked']) {
                $at_location[$id] = pg_stock_quantity_at($id, $location_id, $entry['quantity']);
            }
        }

        $stock = pg_bundle_stock_less_held(
            pg_bundle_stock_at_location($pool['stock'], $at_location),
            pg_stock_hold_held_for(array_keys($pool['stock']), $location_id, $order_id));
        $allowance = pg_bundle_cart_allowance($pool['lines'], $stock);

        return $allowance[(int) $line_id]['allowed'];
    };

    // The cart is counted at the location that covers it with the gift in it.
    $covers = pg_stock_pickup_cart_covers($order_id);
    $location_id = pg_stock_pickup_cart_location($order_id, function ($place_id) use ($covers, $units_at, $wanted) {
        return $covers($place_id) && ($units_at($place_id) >= $wanted);
    });

    return $units_at($location_id);
}
