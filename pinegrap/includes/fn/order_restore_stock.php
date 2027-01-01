<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the restore of a cancelled order takes from the stock again: the units
 * the cancel put back, as far as the order's location holds them now, and
 * goods that came in meanwhile for a line that waited.
 *
 * Loaded by includes/fn/order_restore_said.php, which every restore loads, not
 * by functions.php.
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
 * The units a restore takes again of one row: what was put back, but not the
 * units the order needs no more, refunded before they were sent. Units a
 * return settled are still counted as taken and are with nobody. Pure.
 *
 * @param array $row   returned, taken, asked (the row's units for the whole
 *                     line), each (units of the product in one of the line)
 * @param array $state the line in pg_units_to_send()
 * @param int   $settled units of the line a return said where they went
 * @return int
 */
function pg_stock_take_again_units(array $row, array $state, $settled)
{
    $each = max(1, (int) $row['each']);
    $needs = (int) $row['asked'] - $each * max(0, (int) ($state['refunded'] ?? 0));
    $holds = max(0, (int) $row['taken'] - $each * max(0, (int) $settled));

    return max(0, min((int) $row['returned'], $needs - $holds));
}

/**
 * The rows of an order that gave units back, with what a restore takes of
 * each (again) and whether the product still moves its stock (moves).
 *
 * @param int $order_id
 * @return array rows of row_table, id, order_item_id, product_id, name,
 *               short_description, returned, taken, asked, each, state
 *               (pg_units_to_send()), settled, moves, again
 */
function pg_order_stock_again_rows($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_stock_returned_ready('order_items')) {
        return array();
    }

    $bundle_column = pg_bundles_ready() ? 'products.bundle' : 'NULL AS bundle';
    $rows = (array) db_items("SELECT 'order_items' AS row_table, order_items.id, order_items.id AS order_item_id, order_items.product_id, order_items.quantity AS asked, 1 AS `each`,
            order_items.stock_taken AS taken, order_items.stock_returned AS returned, products.name, products.short_description, products.inventory, " . $bundle_column . "
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . $order_id . "') AND (order_items.stock_returned > 0)
        ORDER BY order_items.id");

    if (pg_stock_returned_ready('order_item_components')) {
        $rows = array_merge($rows, (array) db_items("SELECT 'order_item_components' AS row_table, order_item_components.id, order_item_components.order_item_id, order_item_components.product_id,
                order_item_components.quantity * order_items.quantity AS asked, order_item_components.quantity AS `each`,
                order_item_components.stock_taken AS taken, order_item_components.stock_returned AS returned, products.name, products.short_description, products.inventory, " . $bundle_column . "
            FROM order_item_components
            INNER JOIN order_items ON order_items.id = order_item_components.order_item_id
            INNER JOIN products ON products.id = order_item_components.product_id
            WHERE (order_items.order_id = '" . $order_id . "') AND (order_item_components.stock_returned > 0)
            ORDER BY order_item_components.id"));
    }

    if (!$rows) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
    $units = pg_orders_units_to_send(array($order_id))[$order_id] ?? array();
    $settled = pg_return_stock_settled(array($order_id));

    foreach ($rows as $index => $row) {
        $rows[$index]['moves'] = pg_stock_row_moves_stock($row['inventory'], $row['bundle']);
        $rows[$index]['state'] = $units[(int) $row['order_item_id']] ?? array();
        $rows[$index]['settled'] = $settled[(int) $row['order_item_id']] ?? 0;
        $rows[$index]['again'] = pg_stock_take_again_units($row, $rows[$index]['state'], $rows[$index]['settled']);
    }

    return $rows;
}

/**
 * What of a restored order's units the stock gives, product by product: one
 * row for a product on several lines or in a bundle. Pure.
 *
 * @param array  $rows     pg_order_stock_again_rows()
 * @param array  $had      product id => units the stock has for the order
 * @param string $location the order's stock location, '' without locations
 * @param string $closed   the same when it is closed to sale, else ''
 * @return array rows of product_id, name (plain text), label (the name with
 *               the location), asked, had, closed
 */
function pg_order_stock_restore_products(array $rows, array $had, $location = '', $closed = '')
{
    $products = array();

    foreach ($rows as $row) {
        $product_id = (int) $row['product_id'];

        if (!$row['moves'] || ($row['again'] <= 0)) {
            continue;
        }

        if (!isset($products[$product_id])) {
            $name = pg_product_title_text($row['short_description']);
            $name = ($name !== '') ? $name : (string) $row['name'];
            $products[$product_id] = array(
                'product_id' => $product_id,
                'name'       => $name,
                'label'      => $name . ((((string) $location !== '') && ((string) $closed === '')) ? ' (' . $location . ')' : ''),
                'asked'      => 0,
                'had'        => max(0, (int) ($had[$product_id] ?? 0)),
                'closed'     => (string) $closed,
            );
        }

        $products[$product_id]['asked'] += (int) $row['again'];
    }

    return array_values($products);
}

/**
 * The units a restore of a cancelled order would ask of each product and what
 * the stock has of it now, at the order's location, for the question before
 * the restore.
 *
 * @param int $order_id
 * @return array pg_order_stock_restore_products()
 */
function pg_order_stock_restore_preview($order_id)
{
    $rows = pg_order_stock_again_rows($order_id);

    if (!$rows) {
        return array();
    }

    $location = pg_order_stock_restore_location($rows);
    $had = array();

    foreach ((array) db_items("SELECT id, inventory_quantity FROM products WHERE id IN (" . implode(',', array_unique(array_map('intval', array_column($rows, 'product_id')))) . ")") as $product) {
        $total = (int) $product['inventory_quantity'];
        $had[(int) $product['id']] = pg_stock_quantity_at((int) $product['id'], $location['id'], $total) ?? $total;
    }

    return pg_order_stock_restore_products($rows, $had, $location['name'], $location['closed']);
}

/**
 * Where a restore takes an order's units.
 *
 * @param array $rows pg_order_stock_again_rows(), not empty
 * @return array id (0 without locations), name ('' without), closed (the name
 *               when it is closed to sale and so gives none, else '')
 */
function pg_order_stock_restore_location(array $rows)
{
    if (!pg_stock_has_locations()) {
        return array('id' => 0, 'name' => '', 'closed' => '');
    }

    $id = (int) pg_stock_order_item_location($rows[0]['order_item_id']);
    $id = ($id > 0) ? $id : (int) pg_stock_default_location();
    $name = pg_stock_location_name($id);

    return array('id' => $id, 'name' => $name, 'closed' => in_array($id, pg_stock_closed_ids(pg_stock_locations()), true) ? $name : '');
}

/**
 * The log line of a restore that took stock again: the units taken and the
 * units the stock could not give. '' when the cancel put nothing back.
 *
 * @param string $order_log_number pg_order_log_number()
 * @param int    $taken
 * @param int    $short
 * @param string $closed           the location the units stay at because it
 *                                 is closed to sale, '' for none
 * @return string
 */
function pg_order_restore_stock_line($order_log_number, $taken, $short, $closed = '')
{
    $taken = max(0, (int) $taken);
    $short = max(0, (int) $short);

    if (((string) $closed !== '') && ($short > 0)) {
        return pg_log_lang(array(
            'string' => 'Order #{var:1} restored: {var:2} units stay at {var:3}, which is closed to sale, and were not taken for the order.',
            'vars'   => array((string) $order_log_number, $short, (string) $closed)));
    }

    if (($taken === 0) && ($short === 0)) {
        return '';
    }

    if ($short === 0) {
        return pg_log_lang(array(
            'string' => 'Order #{var:1} restored: {var:2} units taken from the stock again.',
            'vars'   => array((string) $order_log_number, $taken)));
    }

    return pg_log_lang(array(
        'string' => 'Order #{var:1} restored: {var:2} units taken from the stock again; {var:3} units were not in stock.',
        'vars'   => array((string) $order_log_number, $taken, $short)));
}

/**
 * Take again what a cancel put back, for a cancelled order that is
 * restored: every line and bundle component with stock_returned above 0
 * takes it at the order's location as far as the stock holds
 * (pg_stock_order_take()), raises stock_taken by what it got and lowers
 * stock_returned by the same. What stays there is in the stock already, or
 * was sold from it since: units it could not take again, which a return of
 * the order may not put there a second time (pg_return_stock_cancelled()),
 * and units refunded before they were sent (pg_stock_take_again_units()). It
 * works on the stored component rows, so a bundle edited since the sale
 * changes nothing. A product that stopped tracking stock, or became a bundle,
 * takes nothing and is not short (pg_stock_row_moves_stock()).
 *
 * The order stands again by now, so goods that come in at this moment are
 * given to it as to any order that waits. Each row is read again under the
 * product's lock of those takes: what it got meanwhile is not taken twice.
 *
 * @param int    $order_id
 * @param string $source   the writer: a key of pg_stock_reasons() for the
 *                         stock move ('panel' otherwise), and the source the
 *                         announcement carries
 * @return array taken (units taken again), short (units the stock could not
 *               give), closed (the order's location when it is closed to
 *               sale and so gives none, else ''), products (what each product
 *               was asked and gave, pg_order_stock_restore_products())
 */
function pg_order_stock_take_again($order_id, $source)
{
    $order_id = (int) $order_id;
    $result = array('taken' => 0, 'short' => 0, 'closed' => '', 'products' => array());

    if (($order_id <= 0) || !pg_stock_returned_ready('order_items')) {
        return $result;
    }

    $rows = pg_order_stock_again_rows($order_id);

    if (!$rows) {
        pg_order_stock_take_arrived($order_id, $source);

        return $result;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');
    $ref = (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'");
    $location = pg_order_stock_restore_location($rows);
    $location_id = $location['id'];
    $result['closed'] = $location['closed'];
    $had = array();

    $reason = in_array((string) $source, pg_stock_reasons(), true) ? (string) $source : 'panel';

    foreach ($rows as $row) {
        $table = ($row['row_table'] === 'order_item_components') ? 'order_item_components' : 'order_items';
        $product_id = (int) $row['product_id'];
        $take = array('taken' => 0, 'before' => 0, 'location' => null);

        $met = 0;
        $locked = $row['moves'] && pg_stock_waiting_lock($product_id);

        if ($row['moves']) {
            $now = (array) db_item("SELECT stock_taken AS taken, stock_returned AS returned FROM " . $table . " WHERE id = '" . (int) $row['id'] . "'");
            $again = min($row['again'], pg_stock_take_again_units($now + $row, $row['state'], $row['settled']));
            $take = ($again > 0) ? pg_stock_order_take($product_id, $again, $location_id, $reason, $ref) : $take;
            $met = $row['again'] - $again;
            $result['short'] += $again - $take['taken'];
        }

        $taken = $take['taken'];
        $had[$product_id] = ($had[$product_id] ?? 0) + $taken + $met;

        if ($taken > 0) {
            db("UPDATE " . $table . "
                SET stock_taken = COALESCE(stock_taken, 0) + " . $taken . ", " . pg_stock_returned_taken_sql($taken) . "
                WHERE id = '" . (int) $row['id'] . "'");
        }

        if ($locked) {
            pg_stock_waiting_unlock($product_id);
        }

        if ($taken === 0) {
            continue;
        }

        $result['taken'] += $taken;

        // The same flag and warning a sale raises when it empties a product.
        db("UPDATE products SET out_of_stock = '1', out_of_stock_timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $product_id . "' AND inventory_quantity <= 0 AND out_of_stock != '1'");

        if (mysqli_affected_rows(db::$con) > 0) {
            if (function_exists('pg_page_cache_mark_dirty')) {
                pg_page_cache_mark_dirty();
            }

            create_notification(array(
                'action'     => 'out_stock',
                'type'       => 'warning',
                'title'      => pg_product_pair_name($row['name'], $row['short_description']),
                'product_id' => $product_id));
        }

        pg_product_stock_changed($product_id, $take['before'], null, $source, $take['location']);
    }

    $result['products'] = pg_order_stock_restore_products($rows, $had, $location['name'], $location['closed']);
    pg_order_stock_take_arrived($order_id, $source);

    return $result;
}

/**
 * A restored order waits again for the units its sale did not find. Goods
 * that came in while it was cancelled passed it by and stand on sale: they
 * are given as goods that come in now are, to the lines that wait
 * (includes/fn/stock_waiting.php).
 *
 * @param int    $order_id
 * @param string $source   the writer, for pg_product_stock_changed()
 * @return int the units given
 */
function pg_order_stock_take_arrived($order_id, $source)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

    $order_id = (int) $order_id;
    $given = 0;
    $ids = "SELECT product_id FROM order_items WHERE order_id = '" . $order_id . "'";

    if (pg_stock_taken_ready('order_item_components')) {
        $ids .= " UNION SELECT order_item_components.product_id
            FROM order_item_components
            INNER JOIN order_items ON order_items.id = order_item_components.order_item_id
            WHERE order_items.order_id = '" . $order_id . "'";
    }

    $products = (array) db_items("SELECT id, inventory_quantity FROM products
        WHERE (inventory = '1') AND (inventory_quantity > 0) AND (id IN (" . $ids . "))
        ORDER BY id");

    foreach ($products as $product) {
        $waits = array_filter((array) pg_stock_waiting_lines(array((int) $product['id'])), function ($line) use ($order_id) {
            return (int) $line['order_id'] === $order_id;
        });
        $units = $waits ? pg_stock_waiting_serve((int) $product['id'], false) : 0;

        if ($units > 0) {
            $given += $units;
            pg_product_stock_changed((int) $product['id'], (int) $product['inventory_quantity'], null, $source);
        }
    }

    return $given;
}
