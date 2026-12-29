<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How many of a set one order line may hold when a product inside it is asked
 * for details once a piece: sets times pieces in a set, at most as many as
 * one line has forms for (pg_product_form_pieces()). Asked by the helpers
 * every door that writes a quantity goes through. Loaded by its callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

/**
 * The part of each set that fills its forms first: the one with the most
 * pieces among those asked once a piece. Each product is read once a request.
 *
 * @param array $product_ids
 * @return array set's product id => pieces (in one set), name,
 *               short_description of the part; a product that is no such set
 *               is not there
 */
function pg_bundle_piece_limits(array $product_ids)
{
    static $known = array();

    $ids = array_values(array_unique(array_filter(array_map('intval', $product_ids))));
    $new = array_diff($ids, array_keys($known));

    if ($new && pg_bundles_ready() && pg_form_data_part_ready()) {
        list($joins, $where) = pg_bundle_part_asks_sql();
        $known += array_fill_keys($new, null);

        foreach ((array) db_items(
            "SELECT product_bundle_items.bundle_id, SUM(product_bundle_items.quantity) AS pieces, products.name, products.short_description
            FROM product_bundle_items
            " . $joins . "
            WHERE (product_bundle_items.bundle_id IN (" . implode(',', $new) . ")) AND " . $where . "
                AND (products.form_quantity_type = 'One Form per Quantity') AND (bundles.selection_type != 'donation')
            GROUP BY product_bundle_items.bundle_id, products.id, products.name, products.short_description
            ORDER BY pieces DESC, products.id") as $row) {
            $known[(int) $row['bundle_id']] = $known[(int) $row['bundle_id']] ?? $row;
        }
    }

    return array_filter(array_intersect_key($known, array_flip($ids)));
}

/**
 * The most of a set one line may hold, 0 when one set alone has more pieces
 * than a line has forms for. Pure.
 *
 * @param array $limit a row of pg_bundle_piece_limits()
 * @return int
 */
function pg_bundle_piece_most(array $limit)
{
    return intdiv(pg_product_form_pieces('One Form per Quantity', PHP_INT_MAX, 0), max(1, (int) $limit['pieces']));
}

/**
 * The sentence for a set over it, plain text: the set, the part, the limit
 * and how many sets a line may hold.
 *
 * @param array  $set    products row of the set: name, short_description
 * @param array  $limit  a row of pg_bundle_piece_limits()
 * @param string $reader see pg_product_form_line_quantity_error()
 * @return string
 */
function pg_bundle_piece_error(array $set, array $limit, $reader = '')
{
    $staff = in_array($reader, array('staff', 'quote'), true);
    $most = pg_bundle_piece_most($limit);
    $vars = array(
        pg_tr_data_text(pg_product_store_name($set['short_description'] ?? '', $set['name'] ?? '')),
        pg_tr_data_text(pg_product_store_name($limit['short_description'], $limit['name'])),
        pg_product_form_pieces('One Form per Quantity', PHP_INT_MAX, 0),
        $most,
    );

    if ($most < 1) {
        return lang(array('string' => '{var:1}: each piece of {var:2} in it has its own details to fill in, and one line holds at most {var:3} of them. This set holds more, so it cannot be ordered here.', 'vars' => $vars));
    }

    return $staff
        ? lang(array('string' => '{var:1}: each piece of {var:2} in it has its own details to fill in, and one line holds at most {var:3} of them. Lower the quantity to {var:4} or less and put the rest on a second order.', 'vars' => $vars))
        : lang(array('string' => '{var:1}: each piece of {var:2} in it has its own details to fill in, and one line holds at most {var:3} of them. Lower the quantity to {var:4} or less and put the rest on a second order, or write to the shop.', 'vars' => $vars));
}

/**
 * Those of these lines or additions whose set is over it, as the sentence to
 * show. One query, and one more only when a line is over.
 *
 * @param array  $lines  key => product_id, quantity
 * @param string $reader see pg_product_form_smaller_limit()
 * @return array key => sentence
 */
function pg_bundle_quantity_refusals(array $lines, $reader = '')
{
    $limits = pg_bundle_piece_limits(array_column($lines, 'product_id'));
    $over = array();

    foreach ($limits ? $lines : array() as $key => $line) {
        $limit = $limits[(int) $line['product_id']] ?? null;

        if ($limit && ((int) $line['quantity'] > pg_bundle_piece_most($limit))) {
            $over[$key] = (int) $line['product_id'];
        }
    }

    if (!$over) {
        return array();
    }

    // As pg_product_form_quantity_refusals() reads the stock.
    $stock = ($reader === 'staff') ? 'products.inventory_quantity' : pg_stock_web_sql('products');
    $sets = array_column((array) db_items(
        "SELECT id, name, short_description, maximum_quantity, inventory, " . $stock . " AS inventory_quantity, backorder
        FROM products
        WHERE id IN (" . implode(',', array_unique($over)) . ")"), null, 'id');
    $refusals = array();

    foreach ($over as $key => $product_id) {
        $limit = $limits[$product_id];

        if (isset($sets[$product_id]) && !pg_product_form_smaller_limit($sets[$product_id], $reader, pg_bundle_piece_most($limit))) {
            $refusals[$key] = pg_bundle_piece_error($sets[$product_id], $limit, $reader);
        }
    }

    return $refusals;
}

/**
 * The same for one line of a cart. The other lines of its order are read with
 * it, so a save of many lines asks once.
 *
 * @param int|string $order_item_id
 * @param int        $quantity the quantity it would hold
 * @param string     $reader
 * @return string '' when it may
 */
function pg_bundle_order_item_refusal($order_item_id, $quantity, $reader = '')
{
    static $lines = array();

    $order_item_id = (int) $order_item_id;

    if (($order_item_id <= 0) || !pg_bundles_ready() || !pg_form_data_part_ready()) {
        return '';
    }

    if (!isset($lines[$order_item_id])) {
        $lines += array_column((array) db_items(
            "SELECT line.id, line.product_id
            FROM order_items AS asked
            INNER JOIN order_items AS line ON line.order_id = asked.order_id
            WHERE asked.id = '" . $order_item_id . "'"), 'product_id', 'id');
        pg_bundle_piece_limits($lines);
    }

    $refusals = isset($lines[$order_item_id])
        ? pg_bundle_quantity_refusals(array(array('product_id' => $lines[$order_item_id], 'quantity' => $quantity)), $reader)
        : array();

    return (string) reset($refusals);
}
