<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stock per location at the points that take units away or count them in:
 * the order's location, the checkout's stock check, order completion, the
 * local sale, a bundle's components, the barcode scans, the inventory API
 * and the writers that work on the total (marketplace orders, ERP,
 * Workspace: pg_stock_total_write()).
 *
 * A site without locations takes none of these paths: an order's take is one
 * statement on products.inventory_quantity (pg_stock_order_take()), the other
 * callers keep their own. With locations every change goes through
 * pg_stock_change() (includes/fn/stock_locations.php), which keeps the
 * product's total as the sum of its rows.
 *
 * A sale takes its units from one location only. The checkout refuses what
 * that location cannot cover, as it refuses what the total cannot cover; a
 * completion that still finds too few units there (a parallel sale) takes
 * what is left, as the total's decrement stops at 0. Nothing is taken from
 * another location.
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
 * Which location an order takes its units from. The location already stored
 * on the order while it sells (it is on and open to sale), else the first
 * such location a recipient's shipping method names, else the default.
 *
 * @param array $locations           rows with id, enabled, is_default, closed_to_sale (pg_stock_locations())
 * @param int   $stored              orders.stock_location_id
 * @param array $method_location_ids shipping_methods.stock_location_id per recipient, in order
 * @return int 0 when there are no locations
 */
function pg_stock_pick_order_location(array $locations, $stored, array $method_location_ids)
{
    if (!$locations) {
        return 0;
    }

    $enabled = array();

    foreach ($locations as $location) {
        if (pg_stock_location_sells($location)) {
            $enabled[(int) $location['id']] = true;
        }
    }

    if (isset($enabled[(int) $stored])) {
        return (int) $stored;
    }

    foreach ($method_location_ids as $method_location_id) {
        if (isset($enabled[(int) $method_location_id])) {
            return (int) $method_location_id;
        }
    }

    return pg_stock_pick_default($locations);
}

/**
 * How many units a product has at a location, from its rows. A product with
 * no row yet holds its whole total at the default location (the writer seeds
 * that row on its first change) and nothing elsewhere.
 *
 * @param array $rows        location id => quantity (pg_stock_rows())
 * @param int   $location_id
 * @param int   $default_id
 * @param int   $total       products.inventory_quantity
 * @return int
 */
function pg_stock_available_at(array $rows, $location_id, $default_id, $total)
{
    if (!$rows) {
        return ((int) $location_id === (int) $default_id) ? max(0, (int) $total) : 0;
    }

    return isset($rows[(int) $location_id]) ? max(0, (int) $rows[(int) $location_id]) : 0;
}

/**
 * How many units a sale takes from a location that holds $at_location: the
 * line's quantity, or what is left there when that is less (a sale through
 * the stock leaves 0, as the total's decrement does).
 *
 * @param int $quantity
 * @param int $at_location
 * @return int
 */
function pg_stock_sale_amount($quantity, $at_location)
{
    return max(0, min((int) $quantity, (int) $at_location));
}

/**
 * Whether a table records the units a sale took (stock_taken, step
 * 11.0.268): order_items or order_item_components. Before the step the
 * takers write nothing and a cancel puts back the whole quantity.
 *
 * @param string $table
 * @return bool
 */
function pg_stock_taken_ready($table)
{
    return function_exists('pg_schema_has') && pg_schema_has((string) $table, 'stock_taken');
}

/**
 * Keep on an order line, or a bundle line's component row, the units its
 * sale took from the stock.
 *
 * @param string $table order_items or order_item_components
 * @param int    $id    the row
 * @param int    $taken units taken, 0 when the sale took none
 * @return void
 */
function pg_stock_taken_record($table, $id, $taken)
{
    if (((int) $id <= 0) || !in_array($table, array('order_items', 'order_item_components'), true) || !pg_stock_taken_ready($table)) {
        return;
    }

    db("UPDATE " . $table . " SET stock_taken = '" . max(0, (int) $taken) . "' WHERE id = '" . (int) $id . "'");
}

/**
 * How many units a cancel puts back: the smaller of what the sale took and
 * what is asked; all that is asked when nothing was recorded (a line from
 * before the column, or an untracked product). Pure.
 *
 * @param mixed $taken the row's stock_taken: null for not recorded
 * @param int   $asked
 * @return int
 */
function pg_stock_taken_put_back($taken, $asked)
{
    $asked = max(0, (int) $asked);

    if (($taken === null) || ($taken === '')) {
        return $asked;
    }

    return min($asked, max(0, (int) $taken));
}

/**
 * Lower a row's stock_taken by the units a cancel put back, so the same
 * cancel applied twice gives the stock back once. A row with nothing
 * recorded is left alone.
 *
 * @param string $table order_items or order_item_components
 * @param int    $id
 * @param int    $units
 * @return void
 */
function pg_stock_taken_returned($table, $id, $units)
{
    if (((int) $id <= 0) || ((int) $units <= 0) || !in_array($table, array('order_items', 'order_item_components'), true) || !pg_stock_taken_ready($table)) {
        return;
    }

    db("UPDATE " . $table . " SET stock_taken = GREATEST(0, CAST(stock_taken AS SIGNED) - " . (int) $units . ")
        WHERE id = '" . (int) $id . "' AND stock_taken IS NOT NULL");
}

/**
 * Whether a table records the units a cancel put back (stock_returned, step
 * 11.0.299): order_items or order_item_components. Before the step a cancel
 * only lowers stock_taken and a restore takes nothing again.
 *
 * @param string $table
 * @return bool
 */
function pg_stock_returned_ready($table)
{
    return function_exists('pg_schema_has') && pg_schema_has((string) $table, 'stock_returned');
}

/**
 * A row's stock_taken and stock_returned after a cancel put $units back:
 * taken lowered, never below 0; a tracked row with nothing recorded (a line
 * from before stock_taken) counts as having taken $held, so what stays out is
 * recorded and the next cancel gives nothing twice; returned raised by the units. The SQL of
 * pg_stock_put_back_record() writes the same. Pure.
 *
 * @param mixed $taken    the row's stock_taken: null for not recorded
 * @param mixed $returned the row's stock_returned: null for nothing put back
 * @param int   $units
 * @param int   $held     the units the row held (pg_stock_taken_put_back()),
 *                        no fewer than $units
 * @return array array(taken, returned)
 */
function pg_stock_put_back_after($taken, $returned, $units, $held = 0)
{
    $units = max(0, (int) $units);
    $taken = (($taken === null) || ($taken === '')) ? max($units, (int) $held) : (int) $taken;

    return array(max(0, $taken - $units), max(0, (int) $returned) + $units);
}

/**
 * Keep on a row the units a cancel put back (pg_stock_put_back_after()).
 * Before step 11.0.299 only stock_taken is lowered, as it was.
 *
 * @param string $table order_items or order_item_components
 * @param int    $id
 * @param int    $units
 * @param int    $held  the units the row held, as pg_stock_put_back_after()
 * @return void
 */
function pg_stock_put_back_record($table, $id, $units, $held = 0)
{
    if (((int) $id <= 0) || ((int) $units <= 0) || !in_array($table, array('order_items', 'order_item_components'), true) || !pg_stock_taken_ready($table)) {
        return;
    }

    if (!pg_stock_returned_ready($table)) {
        pg_stock_taken_returned($table, $id, $units);
        return;
    }

    db("UPDATE " . $table . "
        SET stock_taken = GREATEST(0, CAST(COALESCE(stock_taken, " . max((int) $units, (int) $held) . ") AS SIGNED) - " . (int) $units . "),
            stock_returned = COALESCE(stock_returned, 0) + " . (int) $units . "
        WHERE id = '" . (int) $id . "'");
}

/**
 * Whether a cancelled or restored row moves its product's stock: the product
 * tracks stock and is not a bundle. A bundle's stock is a cache of its
 * components' (pg_bundle_refresh()): a line sold before the product was
 * switched into a bundle has no components to give back, and units written
 * on the bundle would show, and send to the marketplaces, stock its
 * components do not have. Pure.
 *
 * @param mixed $inventory products.inventory (1 tracks stock)
 * @param mixed $bundle    products.bundle, null before the bundle step
 * @return bool
 */
function pg_stock_row_moves_stock($inventory, $bundle)
{
    return ((string) $inventory === '1') && ((string) $bundle !== '1');
}

/**
 * The products.out_of_stock assignments for an UPDATE that works the new
 * count out in SQL, for its SET list before inventory_quantity: MySQL applies
 * them left to right, so the expression and the flag are still read as they
 * stand. The "out of stock since" stamp is written only on the way in, as
 * pg_product_out_of_stock_sql() does for a count known in PHP. Pure.
 *
 * @param string $quantity_sql the new count as an SQL expression
 * @return string the assignments, without a trailing comma
 */
function pg_stock_out_flag_sql($quantity_sql)
{
    return "out_of_stock_timestamp = IF((" . $quantity_sql . ") <= 0 AND out_of_stock <> '1', UNIX_TIMESTAMP(), out_of_stock_timestamp), "
        . "out_of_stock = IF((" . $quantity_sql . ") <= 0, '1', '0')";
}

/**
 * Put a cancelled line's units back on a tracked product at the order's
 * location, record them on the line (pg_stock_put_back_record()) and
 * announce the product as a sale's take announces it
 * (pg_product_stock_changed(): updated_since stamp, inventory.changed,
 * stock.low, the marketplace queue).
 *
 * @param string $table       order_items or order_item_components
 * @param int    $row_id      the line or component row
 * @param int    $product_id
 * @param int    $units       above 0 (pg_stock_taken_put_back())
 * @param int    $location_id 0 = the default location
 * @param string $source      the writer, for pg_product_stock_changed()
 * @param string $ref         the order number, kept on the stock move
 * @param string $note        the stock move's note
 * @param int    $held        the units the row held, when it gives a part
 * @param bool   $serves      the waiting orders take the units though the
 *                            line's order stands: it needs them no more
 * @return int the units put back, 0 when the write was refused
 */
function pg_stock_put_back_units($table, $row_id, $product_id, $units, $location_id, $source, $ref, $note = '', $held = 0, $serves = false)
{
    $product_id = (int) $product_id;
    $units = (int) $units;

    // A product switched into a bundle since the sale: its stock is a cache
    // of its components', so nothing is written (pg_stock_row_moves_stock()).
    if (pg_bundle_ids_among(array($product_id))) {
        return 0;
    }

    $before = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . $product_id . "'");

    $written = pg_stock_total_write($product_id, 'adjust', $units, $location_id, 'cancel', (string) $ref, array('note' => (string) $note));
    $location = null;

    if ($written === null) {
        db("UPDATE products SET inventory_quantity = inventory_quantity + '" . $units . "' WHERE id = '" . $product_id . "'");
    } elseif (!$written['ok']) {
        return 0;
    } else {
        $before = (int) $written['total_before'];
        $location = array(
            'id'       => (int) $written['location_id'],
            'name'     => pg_stock_location_name($written['location_id']),
            'quantity' => (int) $written['after'],
        );
    }

    pg_stock_put_back_record($table, $row_id, $units, $held);

    // The orders that already wait take the units first, as they take goods
    // that come in: one freed unit on open sale would also end a pre-order
    // that is still owed. Not while the line's own order stands (it is about
    // to be deleted, or a marketplace drops one line of it): the order would
    // take back what it gives. A refund's units ($serves) it owes no more.
    $table_name = ($table === 'order_item_components') ? 'order_item_components' : 'order_items';
    $status = (string) db_value("SELECT orders.status FROM " . $table_name . " INNER JOIN orders ON orders.id = " . $table_name . ".order_id WHERE " . $table_name . ".id = '" . (int) $row_id . "'");

    if ($serves || ($status === 'cancelled')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

        if ((pg_stock_give_waiting($product_id, $before) > 0) && ($location !== null)) {
            $location['quantity'] = (int) (pg_stock_rows($product_id)[$location['id']] ?? 0);
        }
    }

    db("UPDATE products SET out_of_stock = '0' WHERE (id = '" . $product_id . "') AND (inventory_quantity > 0) AND (out_of_stock != '0')");

    // Back on sale: the stored lists that say sold out are made old, also
    // when the job cancels the order.
    if ((mysqli_affected_rows(db::$con) > 0) && function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    pg_product_stock_changed($product_id, $before, null, $source, $location);

    // A marketplace's own cancel sends the stock back to the marketplaces
    // first in their queue, as its put-back always did.
    if ((string) $source === 'marketplace') {
        pg_marketplace_product_changed($product_id, 1);
    }

    return $units;
}

/**
 * The units of a put-back that are still in the shop: what the row would
 * give less what left with the sent units of its line. Pure.
 *
 * @param int $held the units the row would give (pg_stock_taken_put_back())
 * @param int $each units of the product in one unit of the line (a bundle's
 *                  component), 1 for a plain line
 * @param int $sent units of the line that left
 * @return int
 */
function pg_stock_put_back_here($held, $each, $sent)
{
    return max(0, (int) $held - max(1, (int) $each) * max(0, (int) $sent));
}

/**
 * The units a row holds by where they are: still here, or gone with the sent
 * units of its line. Units a return settled are in neither; they are among
 * those that left as far as so many did, and are never taken off twice.
 * Every put-back and every count shown before one goes through here. Pure.
 *
 * @param int $held    the units the row would give (pg_stock_taken_put_back())
 * @param int $each    units of the product in one unit of the line
 * @param int $sent    units of the line that left
 * @param int $settled units of the line a return said where they went
 *                     (pg_return_stock_settled())
 * @param int $loose   units that left beside those of the sent bundles, in a
 *                     parcel their bundle is not whole in
 *                     (pg_pack_orders_loose())
 * @return array here, sent
 */
function pg_stock_put_back_parts($held, $each, $sent, $settled, $loose = 0)
{
    $all = pg_stock_put_back_here($held, $each, $settled);
    $here = min($all, pg_stock_put_back_here(pg_stock_put_back_here($held, $each, $sent), 1, $loose));

    return array('here' => $here, 'sent' => $all - $here);
}

/**
 * The units of pg_stock_put_back_parts() that were asked for. Pure.
 *
 * @param array $units here, sent (units)
 * @param array $parts here, sent (bool)
 * @return int
 */
function pg_stock_put_back_asked(array $units, array $parts)
{
    return (empty($parts['here']) ? 0 : $units['here']) + (empty($parts['sent']) ? 0 : $units['sent']);
}

/**
 * The FROM and WHERE of the order lines a put-back reads. A line whose
 * product was deleted is read too, with no product columns: a bundle deleted
 * after the sale still gives back the components it took, and a plain line
 * has no stock to go to and gives nothing. Pure.
 *
 * @param array  $order_ids
 * @param string $active    pg_order_item_active_sql()
 * @return string
 */
function pg_stock_put_back_lines_sql(array $order_ids, $active)
{
    return "FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id IN (" . implode(',', array_map('intval', $order_ids)) . "))" . $active;
}

/**
 * Put back what a cancelled order took from the stock. Only the lines in
 * the order (pg_order_item_active_sql(): a line saved for later took
 * nothing); a product that does not track stock is skipped. Each line and
 * each bundle component gives pg_stock_taken_put_back() of what it took,
 * back to the order's own location, and records it (stock_taken lowered,
 * stock_returned raised), so the same cancel applied twice gives the stock
 * back once and a restore can take it again (pg_order_stock_take_again()).
 *
 * @param int    $order_id
 * @param string $source   the writer, for pg_product_stock_changed()
 * @param string $note     the stock moves' note (a deleted order)
 * @param array  $sent     order line id => units that left the shop
 *                         (pg_order_cancel_stock_sent(),
 *                         pg_order_delete_stock_offer())
 * @param array  $parts    which units go back: here (those still in the
 *                         shop), sent (those of $sent)
 * @return int the units put back
 */
function pg_order_stock_put_back($order_id, $source, $note = '', array $sent = array(), array $parts = array('here' => true, 'sent' => false))
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return 0;
    }

    $taken_column = pg_stock_taken_ready('order_items') ? 'order_items.stock_taken' : 'NULL AS stock_taken';

    $items = (array) db_items("SELECT order_items.id, order_items.product_id, order_items.quantity, " . $taken_column . ", products.inventory
        " . pg_stock_put_back_lines_sql(array($order_id), pg_order_item_active_sql()) . "
        ORDER BY order_items.id");

    if (!$items) {
        return 0;
    }

    $ref = (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'");
    $location_id = pg_stock_order_item_location($items[0]['id']);
    $put_back = 0;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');
    $mark = pg_stock_put_back_mark();

    // Units a return of the order already said where they went stay there.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');

    $settled = pg_return_stock_settled(array($order_id));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');
    $loose = pg_pack_orders_loose(array($order_id));

    foreach ($items as $item) {
        $quantity = max(1, (int) $item['quantity']);

        // A bundle line puts back the components it took, as recorded when
        // it was sold.
        $bundle = pg_bundle_return_stock($item['id'], $quantity, $source, $note, $sent[(int) $item['id']] ?? 0, $settled[(int) $item['id']] ?? 0, $parts, $loose[(int) $item['id']] ?? array());

        if ($bundle !== false) {
            $put_back += $bundle;
            continue;
        }

        if ((string) $item['inventory'] !== '1') {
            continue;
        }

        // Only what the sale took goes back; nothing taken, nothing written
        // and nothing announced.
        $held = pg_stock_taken_put_back($item['stock_taken'], $quantity);
        $units = pg_stock_put_back_asked(pg_stock_put_back_parts($held, 1, $sent[(int) $item['id']] ?? 0, $settled[(int) $item['id']] ?? 0), $parts);

        if ($units === 0) {
            continue;
        }

        $put_back += pg_stock_put_back_units('order_items', $item['id'], $item['product_id'], $units, $location_id, $source, $ref, $note, $held);
    }

    // Units at a location turned off or closed to sale are for sale nowhere: the log
    // says so for every cancel, also one nobody sits in front of.
    if ($put_back > 0) {
        pg_stock_put_back_log($order_id, $ref, $mark);
    }

    return $put_back;
}

/**
 * The units pg_order_stock_put_back() would give, from the rows it reads:
 * an untracked product gives none, each other row pg_stock_taken_put_back()
 * of what it took. Pure.
 *
 * @param array $rows list of ['inventory', 'stock_taken', 'asked'], a plain
 *                    line or a bundle component (asked: per bundle ×
 *                    the line's quantity), with each and settled (units of
 *                    the line a return already said where they went)
 * @return int
 */
function pg_order_stock_put_back_preview(array $rows)
{
    $units = 0;

    foreach ($rows as $row) {
        if ((string) ($row['inventory'] ?? '') !== '1') {
            continue;
        }

        $units += pg_stock_put_back_here(pg_stock_taken_put_back($row['stock_taken'] ?? null, $row['asked'] ?? 0), $row['each'] ?? 1, $row['settled'] ?? 0);
    }

    return $units;
}

/**
 * The rows pg_order_stock_put_back_preview() counts, by order.
 *
 * @param int[] $order_ids whole numbers above 0
 * @return array order id => rows, each also with table and row (the stored
 *               row's id), product, item (the order line's id), each (units of the product in one unit of the line),
 *               settled (pg_return_stock_settled()) and, of a bundle's
 *               component, loose (pg_pack_orders_loose())
 */
function pg_orders_stock_put_back_rows(array $order_ids)
{
    if (!$order_ids) {
        return array();
    }

    $ids = implode(',', array_map('intval', $order_ids));

    $taken_column = pg_stock_taken_ready('order_items') ? 'order_items.stock_taken' : 'NULL AS stock_taken';
    $bundle_column = pg_bundles_ready() ? 'products.bundle' : 'NULL AS bundle';
    $items = (array) db_items("SELECT order_items.id, order_items.order_id, order_items.product_id, order_items.quantity, " . $taken_column . ", products.inventory, " . $bundle_column . "
        " . pg_stock_put_back_lines_sql($order_ids, pg_order_item_active_sql()));

    if (!$items) {
        return array();
    }

    $components = array();

    if (pg_bundles_ready()) {
        $component_taken = pg_stock_taken_ready('order_item_components') ? 'order_item_components.stock_taken' : 'NULL AS stock_taken';
        $component_rows = (array) db_items("SELECT order_item_components.id, order_item_components.order_item_id, order_item_components.product_id, order_item_components.quantity, " . $component_taken . ", products.inventory
            FROM order_item_components
            INNER JOIN order_items ON order_items.id = order_item_components.order_item_id
            INNER JOIN products ON products.id = order_item_components.product_id
            WHERE (order_items.order_id IN (" . $ids . "))" . pg_order_item_active_sql());

        foreach ($component_rows as $component) {
            $components[(int) $component['order_item_id']][] = $component;
        }
    }

    $rows = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
    $settled = pg_return_stock_settled($order_ids);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');
    $loose = $components ? pg_pack_orders_loose($order_ids) : array();

    foreach ($items as $item) {
        $quantity = max(1, (int) $item['quantity']);
        $away = $settled[(int) $item['id']] ?? 0;

        if (isset($components[(int) $item['id']])) {
            foreach ($components[(int) $item['id']] as $component) {
                $rows[(int) $item['order_id']][] = array(
                    'table'       => 'order_item_components',
                    'row'         => (int) $component['id'],
                    'product'     => (int) $component['product_id'],
                    'item'        => (int) $item['id'],
                    'each'        => max(1, (int) $component['quantity']),
                    'inventory'   => $component['inventory'],
                    'stock_taken' => $component['stock_taken'],
                    'asked'       => max(1, (int) $component['quantity']) * $quantity,
                    'settled'     => $away,
                    'loose'       => $loose[(int) $item['id']][(int) $component['product_id']] ?? 0,
                );
            }
            continue;
        }

        $rows[(int) $item['order_id']][] = array('table' => 'order_items', 'row' => (int) $item['id'], 'product' => (int) $item['product_id'], 'item' => (int) $item['id'], 'each' => 1, 'inventory' => pg_stock_row_moves_stock($item['inventory'], $item['bundle']) ? '1' : '0', 'stock_taken' => $item['stock_taken'], 'asked' => $quantity, 'settled' => $away);
    }

    return $rows;
}

/**
 * The units a cancel of the order put back and a restore takes again: the
 * stock_returned of its lines and bundle components. 0 before the step that
 * adds the column.
 *
 * @param int $order_id
 * @return int
 */
function pg_order_stock_returned_units($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_stock_returned_ready('order_items')) {
        return 0;
    }

    $units = (int) db_value("SELECT COALESCE(SUM(stock_returned), 0) FROM order_items WHERE order_id = '" . $order_id . "'");

    if (pg_stock_returned_ready('order_item_components')) {
        $units += (int) db_value("SELECT COALESCE(SUM(order_item_components.stock_returned), 0)
            FROM order_item_components
            INNER JOIN order_items ON order_items.id = order_item_components.order_item_id
            WHERE order_items.order_id = '" . $order_id . "'");
    }

    return $units;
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
 *               short_description, returned, taken, asked, each, moves, again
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
        $rows[$index]['again'] = pg_stock_take_again_units($row, $units[(int) $row['order_item_id']] ?? array(), $settled[(int) $row['order_item_id']] ?? 0);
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
 * @return array rows of product_id, label (plain text), asked, had, closed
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
 * (pg_stock_order_take()), raises stock_taken by what it got and clears
 * stock_returned. Units refunded before they were sent stay in the stock and
 * in stock_returned (pg_stock_take_again_units()). It works on the stored component rows, so a bundle edited
 * since the sale changes nothing. A product that stopped tracking stock, or became a bundle, takes nothing and
 * is not short (pg_stock_row_moves_stock()).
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

        $kept = 0;

        if ($row['moves']) {
            $kept = (int) $row['returned'] - $row['again'];
            $take = ($row['again'] > 0) ? pg_stock_order_take($product_id, $row['again'], $location_id, $reason, $ref) : $take;
            $result['short'] += $row['again'] - $take['taken'];
        }

        $taken = $take['taken'];
        $had[$product_id] = ($had[$product_id] ?? 0) + $taken;

        db("UPDATE " . $table . "
            SET stock_taken = COALESCE(stock_taken, 0) + " . $taken . ", stock_returned = " . (($kept > 0) ? $kept : 'NULL') . "
            WHERE id = '" . (int) $row['id'] . "'");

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

/**
 * Whether a line took fewer units than it asked: stock_taken recorded and
 * below the quantity, for a product that tracks stock. A line with nothing
 * recorded (an order from before the column) is never short, nor is a line
 * of an untracked product, which records 0 as it takes nothing. Pure.
 *
 * @param mixed $taken   the row's stock_taken: null for not recorded
 * @param int   $asked
 * @param mixed $tracked the product's inventory flag (1 tracks stock)
 * @return bool
 */
function pg_stock_taken_short($taken, $asked, $tracked = true)
{
    if (($taken === null) || ($taken === '') || !$tracked || ((string) $tracked === '0')) {
        return false;
    }

    return max(0, (int) $taken) < max(0, (int) $asked);
}

/**
 * The products a completed sale sold beyond their stock: a line, or a
 * bundle line's component row, that took fewer units than it asked while
 * its product takes no back orders. A product with back orders on is
 * allowed to sell beyond its stock and is left out. Each product once, in
 * the order of its first short line. Pure.
 *
 * @param array $rows product_id, asked (units the line asked for), taken
 *                    (stock_taken, null for not recorded), backorder,
 *                    inventory (the product tracks stock; tracked when
 *                    missing)
 * @return int[]
 */
function pg_stock_oversold_products(array $rows)
{
    $products = array();

    foreach ($rows as $row) {
        $product_id = (int) ($row['product_id'] ?? 0);

        if (($product_id <= 0) || ((int) ($row['backorder'] ?? 0) === 1)
            || !pg_stock_taken_short($row['taken'] ?? null, $row['asked'] ?? 0, $row['inventory'] ?? true)
            || in_array($product_id, $products, true)) {
            continue;
        }

        $products[] = $product_id;
    }

    return $products;
}

/**
 * What an oversold bell line keeps in its order_total: the products short of
 * stock, and behind them the event places asked and left when places were
 * short too ("1", "0/4/3"). Pure.
 *
 * @param int   $products
 * @param array $places   pg_reservation_spots_short()
 * @return string
 */
function pg_stock_oversold_counts($products, array $places)
{
    $asked = (int) ($places['asked'] ?? 0);

    return (int) $products . (($asked > 0) ? '/' . $asked . '/' . (int) ($places['had'] ?? 0) : '');
}

/**
 * The reverse of pg_stock_oversold_counts(). Pure.
 *
 * @param mixed $counts notifications.order_total
 * @return array products, asked, had
 */
function pg_stock_oversold_counts_read($counts)
{
    $parts = array_map('intval', explode('/', (string) $counts));

    return array('products' => $parts[0], 'asked' => $parts[1] ?? 0, 'had' => $parts[2] ?? 0);
}

/**
 * After a sale's takers ran (checkout, counter sale, marketplace import):
 * one bell line, kind oversold, when the order sold a product beyond its
 * stock (pg_stock_oversold_products()) or reserved more event places than
 * were left. The line carries the order number as its title and the counts
 * in order_total (pg_stock_oversold_counts()), and reaches whoever the
 * out_stock line reaches. Nothing is cancelled, refunded or held: the shop
 * decides what to do with the order.
 *
 * @param int    $order_id
 * @param string $actor        user name on the line
 * @param string $order_number shown on the line; read from the order when ''
 * @param array  $places       pg_reservation_spots_short()
 * @return int[] the products sold beyond their stock
 */
function pg_stock_oversold_warn($order_id, $actor = '', $order_number = '', array $places = array())
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return array();
    }

    // db_items(): db() answers with the row itself (or a list of rows), never
    // a result to walk.
    $rows = pg_stock_taken_ready('order_items') ? (array) db_items("SELECT order_items.product_id, order_items.quantity AS asked, order_items.stock_taken AS taken, products.backorder, products.inventory
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . $order_id . "' AND order_items.stock_taken IS NOT NULL") : array();

    // A bundle line asks its components for per-bundle x bundles sold.
    if (pg_stock_taken_ready('order_item_components')) {
        $components = db_items("SELECT order_item_components.product_id, (order_item_components.quantity * order_items.quantity) AS asked, order_item_components.stock_taken AS taken, products.backorder, products.inventory
            FROM order_item_components
            INNER JOIN order_items ON order_items.id = order_item_components.order_item_id
            INNER JOIN products ON products.id = order_item_components.product_id
            WHERE order_item_components.order_id = '" . $order_id . "' AND order_item_components.stock_taken IS NOT NULL");

        $rows = array_merge($rows, (array) $components);
    }

    $products = pg_stock_oversold_products($rows);

    if ((!$products && ((int) ($places['asked'] ?? 0) <= 0)) || !function_exists('create_notification')) {
        return $products;
    }

    if ((string) $order_number === '') {
        $order_number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'");
    }

    create_notification(array(
        'action'      => 'oversold',
        'type'        => 'warning',
        'title'       => ((string) $order_number !== '') ? (string) $order_number : (string) $order_id,
        'order_id'    => $order_id,
        'order_total' => pg_stock_oversold_counts(count($products), $places),
        'user'        => (string) $actor
    ));

    return $products;
}

/**
 * The change a stock API call makes at a location that holds $at_location:
 * set writes the quantity (below 0 is 0), adjust moves by the signed amount
 * and stops at 0, as the total's GREATEST(0, ...) does.
 *
 * @param string $op          set or adjust
 * @param int    $quantity
 * @param int    $at_location
 * @return int the delta for pg_stock_change()
 */
function pg_stock_api_delta($op, $quantity, $at_location)
{
    $quantity = (int) $quantity;
    $at_location = max(0, (int) $at_location);

    if ($op === 'set') {
        return max(0, $quantity) - $at_location;
    }

    return max($quantity, -$at_location);
}

/**
 * The location keys an inventory.changed or stock.low payload carries when
 * the site keeps stock per location. Empty without a location, so a site
 * without locations sends the payloads it sent before.
 *
 * @param array|null $location id, name, quantity (left at the location)
 * @return array
 */
function pg_stock_event_location_fields($location)
{
    if (!is_array($location) || empty($location['id'])) {
        return array();
    }

    return array(
        'location_id'       => (int) $location['id'],
        'location_name'     => (string) ($location['name'] ?? ''),
        'location_quantity' => (int) ($location['quantity'] ?? 0),
    );
}

/**
 * A location's name, '' for none. Read once per request.
 *
 * @param int $location_id
 * @return string
 */
function pg_stock_location_name($location_id)
{
    static $names = null;

    if ($names === null) {
        $names = array();

        foreach (pg_stock_locations() as $location) {
            $names[(int) $location['id']] = (string) $location['name'];
        }
    }

    return $names[(int) $location_id] ?? '';
}

/**
 * The location id a request names, checked: 0 for none or for a site
 * without locations, the id when it is a location, null when it is not one.
 *
 * @param mixed $value
 * @return int|null
 */
function pg_stock_requested_location($value)
{
    if (($value === null) || ($value === '') || ((string) $value === '0')) {
        return 0;
    }

    $id = pg_stock_whole_number($value);

    if (($id === null) || ($id < 1) || !pg_stock_has_locations()) {
        return null;
    }

    $resolved = pg_stock_resolve_location(pg_stock_locations(), $id);

    return $resolved ? (int) $resolved : null;
}

/**
 * The location an order takes its units from, read from the order and its
 * recipients' shipping methods. 0 when the site has no locations.
 *
 * @param int $order_id
 * @return int
 */
function pg_stock_order_location($order_id)
{
    if (!pg_stock_has_locations()) {
        return 0;
    }

    $order_id = (int) $order_id;

    $method_location_ids = db_values(
        "SELECT shipping_methods.stock_location_id
        FROM ship_tos
        LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
        WHERE (ship_tos.order_id = '" . $order_id . "') AND (shipping_methods.id IS NOT NULL)
        ORDER BY ship_tos.id");

    $stored = (int) db_value("SELECT stock_location_id FROM orders WHERE id = '" . $order_id . "'");

    return pg_stock_pick_order_location(pg_stock_locations(true), $stored, $method_location_ids);
}

/**
 * The location an order line's units go back to: the location saved on its
 * order while it is still a location, else 0 (the default). 0 without
 * locations.
 *
 * @param int $order_item_id
 * @return int
 */
function pg_stock_order_item_location($order_item_id)
{
    if (!pg_stock_has_locations()) {
        return 0;
    }

    $stored = (int) db_value(
        "SELECT orders.stock_location_id
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE order_items.id = '" . (int) $order_item_id . "'");

    return $stored ? (int) pg_stock_resolve_location(pg_stock_locations(), $stored) : 0;
}

/**
 * Store the order's location on the order at completion and answer it.
 * 0 (nothing written) when the site has no locations.
 *
 * @param int $order_id
 * @return int
 */
function pg_stock_order_location_save($order_id)
{
    $location_id = pg_stock_order_location($order_id);

    if ($location_id > 0) {
        db("UPDATE orders SET stock_location_id = '" . (int) $location_id . "' WHERE id = '" . (int) $order_id . "'");
    }

    return $location_id;
}

/**
 * A product's units at a location as the checkout counts them, or null when
 * the site has no locations (the checkout then counts the total). A location
 * closed to sale has none for sale.
 *
 * @param int $product_id
 * @param int $location_id
 * @param int $total products.inventory_quantity
 * @return int|null
 */
function pg_stock_quantity_at($product_id, $location_id, $total)
{
    if (!$location_id || !pg_stock_has_locations()) {
        return null;
    }

    if (in_array((int) $location_id, pg_stock_closed_ids(pg_stock_locations()), true)) {
        return 0;
    }

    return pg_stock_available_at(pg_stock_rows($product_id), $location_id, pg_stock_default_location(), $total);
}

/**
 * pg_stock_quantity_at() of several products, their rows read once.
 *
 * @param array $totals      product id => products.inventory_quantity
 * @param int   $location_id
 * @return array product id => units; empty without locations
 */
function pg_stock_quantities_at(array $totals, $location_id)
{
    if (!$totals || !$location_id || !pg_stock_has_locations()) {
        return array();
    }

    if (in_array((int) $location_id, pg_stock_closed_ids(pg_stock_locations()), true)) {
        return array_fill_keys(array_keys($totals), 0);
    }

    $rows = pg_stock_rows_by_product(array_keys($totals));
    $default_id = pg_stock_default_location();
    $units = array();

    foreach ($totals as $product_id => $total) {
        $units[$product_id] = pg_stock_available_at($rows[$product_id] ?? array(), $location_id, $default_id, $total);
    }

    return $units;
}

/**
 * Change a product's units at a location by a delta worked out from what the
 * location holds, read again when a parallel writer moved the row between
 * the read and the guarded update.
 *
 * @param int      $product_id
 * @param int      $location_id
 * @param callable $delta_for function (int $at_location, int $total): int
 * @param string   $reason
 * @param string   $ref
 * @param array    $options   see pg_stock_change()
 * @return array pg_stock_change()'s answer, plus delta (what was applied)
 */
function pg_stock_change_from_row($product_id, $location_id, $delta_for, $reason, $ref, array $options = array())
{
    $result = array();

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $rows = pg_stock_rows($product_id);
        $total = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $product_id . "'");
        $delta = (int) $delta_for(pg_stock_available_at($rows, $location_id, pg_stock_default_location(), $total), $total);

        $result = pg_stock_change($product_id, $location_id, $delta, $reason, $ref, $options);
        $result['delta'] = $delta;

        if ($result['error'] !== 'not_enough') {
            break;
        }
    }

    return $result;
}

/**
 * Take a sale's units off a product at the order's location. Answers null
 * when the site has no locations: pg_stock_order_take(), which every seller
 * calls, then lowers the total itself. A location closed to sale gives none,
 * whatever the reason: a restored order names a person's one.
 *
 * @param int    $product_id
 * @param int    $quantity
 * @param int    $location_id 0 = the default location
 * @param string $reason      checkout, local_sale or marketplace
 * @param string $ref         the order number or id
 * @return array|null taken (units), total_before (the product's stock before
 *                    it, null for a refused write), location (id, name,
 *                    quantity left there)
 */
function pg_stock_sale_take($product_id, $quantity, $location_id, $reason, $ref = '')
{
    if (!pg_stock_has_locations()) {
        return null;
    }

    $location_id = (int) $location_id ? (int) $location_id : pg_stock_default_location();

    $result = pg_stock_change_from_row($product_id, $location_id,
        function ($at_location) use ($quantity) {
            return -pg_stock_sale_amount($quantity, $at_location);
        },
        $reason, $ref, array('sells' => true));

    $taken = $result['ok'] ? -$result['delta'] : 0;

    $rows = pg_stock_rows($product_id);

    return array(
        'taken'        => $taken,
        'total_before' => $result['total_before'],
        'location'     => array(
            'id'       => $location_id,
            'name'     => pg_stock_location_name($location_id),
            'quantity' => isset($rows[$location_id]) ? (int) $rows[$location_id] : 0,
        ),
    );
}

/**
 * The statement that takes a sale's units off a product's total, down to 0,
 * and hands back the stock it found: LAST_INSERT_ID(value) keeps the value
 * for this connection alone, so what was taken is read from the write and
 * not from a SELECT another order can come between. It needs no transaction,
 * so it holds on a MyISAM table too. A product that tracks no stock, or has
 * none left, matches no row. Pure.
 *
 * @param int $product_id
 * @param int $units
 * @return string
 */
function pg_stock_order_take_sql($product_id, $units)
{
    return "UPDATE products
        SET inventory_quantity = LAST_INSERT_ID(inventory_quantity) - LEAST(inventory_quantity, " . max(0, (int) $units) . ")
        WHERE (id = '" . (int) $product_id . "') AND (inventory = '1') AND (inventory_quantity > 0)";
}

/**
 * Take an order's units off a tracked product: the one take of every seller
 * (checkout, counter sale, API order, renewal, marketplace import, a
 * bundle's components, a restored order). What it answers comes from the
 * write itself, so of two orders for the last piece one took 1 and the other
 * 0, and their cancels give back one.
 *
 * Without stock locations one statement lowers the total
 * (pg_stock_order_take_sql()); with them the units come off the order's
 * location only (pg_stock_sale_take()). Each take is a write of its own, so
 * two orders that take the same products in another order never wait for
 * each other.
 *
 * @param int    $product_id
 * @param int    $units       units the line asks for
 * @param int    $location_id 0 = the default location
 * @param string $reason      a key of pg_stock_reasons(), for the stock move
 * @param string $ref         the order number, kept on the stock move
 * @return array taken (units, 0 for an untracked product or none left),
 *               before (the product's stock this take found), location (id,
 *               name, quantity left there; null without locations)
 */
function pg_stock_order_take($product_id, $units, $location_id, $reason, $ref = '')
{
    $product_id = (int) $product_id;
    $units = max(0, (int) $units);
    $none = array('taken' => 0, 'before' => 0, 'location' => null);

    if (($product_id <= 0) || ($units === 0)) {
        return $none;
    }

    if (pg_stock_has_locations()) {
        $now = db_item("SELECT inventory, inventory_quantity FROM products WHERE id = '" . $product_id . "' LIMIT 1");

        if (!$now || ((string) $now['inventory'] !== '1') || ((int) $now['inventory_quantity'] <= 0)) {
            return $none;
        }

        $sale = pg_stock_sale_take($product_id, $units, $location_id, $reason, $ref);

        return array('taken' => (int) $sale['taken'], 'before' => (int) $sale['total_before'], 'location' => $sale['location']);
    }

    db(pg_stock_order_take_sql($product_id, $units));

    if (mysqli_affected_rows(db::$con) < 1) {
        return $none;
    }

    // The value LAST_INSERT_ID() was given in the statement above.
    $before = (int) mysqli_insert_id(db::$con);

    return array('taken' => pg_stock_sale_amount($units, $before), 'before' => $before, 'location' => null);
}

/**
 * The change a writer that names no stock row (a marketplace order, ERP,
 * Workspace) makes at a location that holds $at_location: set asks for a
 * new total, adjust moves by the signed amount. An increase lands whole at
 * the location; a decrease takes only what the location holds, never from
 * another location.
 *
 * @param string $op          set or adjust
 * @param int    $quantity    the total asked for (set) or the signed amount (adjust)
 * @param int    $at_location
 * @param int    $total       products.inventory_quantity
 * @return int the delta for pg_stock_change()
 */
function pg_stock_total_delta($op, $quantity, $at_location, $total)
{
    $quantity = (int) $quantity;
    $delta = ($op === 'set') ? max(0, $quantity) - max(0, (int) $total) : $quantity;

    return max($delta, -max(0, (int) $at_location));
}

/**
 * Change a tracked product's stock for a writer that works on the total
 * (marketplace orders and their cancellation, ERP documents and counts,
 * Workspace). Answers null when the site has no locations or the product
 * does not track stock (it has no rows): the caller then runs its own
 * statement on products.inventory_quantity, as before. With locations the
 * change goes through pg_stock_change() at $location_id, so the rows and
 * the total stay one sum and the move is recorded.
 *
 * @param int    $product_id
 * @param string $op          set or adjust (see pg_stock_total_delta())
 * @param int    $quantity
 * @param int    $location_id 0 = the default location
 * @param string $reason      a key of pg_stock_reasons()
 * @param string $ref         what caused it (an order number, a document id)
 * @param array  $options     see pg_stock_change() (transaction => false inside a caller's transaction)
 * @return array|null pg_stock_change()'s answer, plus delta (what was applied)
 */
function pg_stock_total_write($product_id, $op, $quantity, $location_id, $reason, $ref = '', array $options = array())
{
    if (!pg_stock_has_locations()) {
        return null;
    }

    if ((string) db_value("SELECT inventory FROM products WHERE id = '" . (int) $product_id . "'") !== '1') {
        return null;
    }

    $location_id = (int) $location_id ? (int) $location_id : pg_stock_default_location();

    return pg_stock_change_from_row($product_id, $location_id,
        function ($at_location, $total) use ($op, $quantity) {
            return pg_stock_total_delta($op, $quantity, $at_location, $total);
        },
        $reason, $ref, $options);
}

/**
 * A barcode scan at a location: an increase adds the units there, a
 * decrease takes what the location holds, down to 0 (the scan screens'
 * rule for the total). Answers null when the site has no locations: the
 * screen then writes the total itself, as before.
 *
 * @param int $product_id  a product that tracks stock
 * @param int $location_id 0 = the default location
 * @param int $quantity    signed: + for an increase, - for a decrease
 * @return array|null ok, error, total_before, total, location (id, name, quantity left there)
 */
function pg_stock_scan($product_id, $location_id, $quantity)
{
    if (!pg_stock_has_locations()) {
        return null;
    }

    $location_id = (int) $location_id ? (int) $location_id : pg_stock_default_location();
    $quantity = (int) $quantity;

    $result = pg_stock_change_from_row($product_id, $location_id,
        function ($at_location) use ($quantity) {
            return ($quantity < 0) ? -pg_stock_sale_amount(-$quantity, $at_location) : $quantity;
        },
        'barcode', '');

    $rows = pg_stock_rows($product_id);

    return array(
        'ok'           => $result['ok'],
        'error'        => $result['error'],
        'total_before' => (int) $result['total_before'],
        'total'        => (int) $result['total'],
        'location'     => array(
            'id'       => $location_id,
            'name'     => pg_stock_location_name($location_id),
            'quantity' => isset($rows[$location_id]) ? (int) $rows[$location_id] : 0,
        ),
    );
}

/**
 * Why no units are taken out of a location closed to sale, and what to do
 * instead. Plain text.
 *
 * @param string $name the location
 * @return string
 */
function pg_stock_closed_take_text($name)
{
    return lang(array('string' => '{var:1} is closed to sale, so no units are taken from it. Transfer them to an open location first.', 'vars' => array((string) $name)));
}

/**
 * The location picker of a barcode scan screen: a select of the enabled
 * locations, the default first and chosen. '' without locations. A scan
 * that takes units out is not offered the ones closed to sale.
 *
 * @param bool $takes the screen takes units out
 * @return string HTML
 */
function pg_stock_scan_location_field($takes = false)
{
    if (!pg_stock_has_locations()) {
        return '';
    }

    $options = '';

    foreach (pg_stock_locations(true) as $location) {
        if ($takes && pg_stock_location_is_closed($location)) {
            continue;
        }

        $options .= '<option value="' . (int) $location['id'] . '"' . ((int) $location['is_default'] === 1 ? ' selected' : '') . '>' . h(pg_stock_location_label($location)) . '</option>';
    }

    return '<label class="form-control form-adorn my-3">
            <span class="form-adorn-text" aria-hidden="true">' . lang('Stock Location') . ':</span>
            <select class="form-ghost" id="scanner_location_input" aria-label="' . h(lang('Stock Location')) . '">' . $options . '</select>
        </label>';
}

/**
 * The units a barcode decrease really took: what the stock went down by,
 * never below 0. A decrease stops at 0 (the scan screens' rule), so it can
 * take fewer units than were scanned.
 *
 * @param int|string $before the stock before the scan
 * @param int|string $after  the stock after it
 * @return int
 */
function pg_barcode_scan_taken($before, $after)
{
    return max(0, (int) $before - (int) $after);
}

/**
 * The note under a barcode decrease that took fewer units than were
 * scanned, '' when it took them all. Plain text: the screen writes it
 * with .text().
 *
 * @param int    $scanned  the units scanned
 * @param int    $taken    the units taken (pg_barcode_scan_taken())
 * @param string $location the stock location's name, '' without locations
 * @return string
 */
function pg_barcode_scan_short_text($scanned, $taken, $location)
{
    $scanned = (int) $scanned;
    $taken = (int) $taken;

    if ($taken >= $scanned) {
        return '';
    }

    if ((string) $location !== '') {
        return lang(array(
            'string' => '{var:1} scanned, {var:2} taken: {var:3} had no more.',
            'vars' => array($scanned, $taken, (string) $location)));
    }

    return lang(array(
        'string' => '{var:1} scanned, {var:2} taken: there was no more in stock.',
        'vars' => array($scanned, $taken)));
}
