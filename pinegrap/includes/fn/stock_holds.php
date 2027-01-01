<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stock holds: units claimed for an order for a few minutes while its
 * payment runs, so two orders cannot both take the last unit. Kept in
 * stock_holds (2026.11.0, 11.0.253): the order, the product, the stock
 * location (0 on a site without locations), the units, expires_at and
 * created_at. One row per order, product and location; placing again
 * replaces the order's rows.
 *
 * created_at 0 is a mark, not a time: the order's payment was asked and no
 * answer came, so the units stay when the shopper returns to the cart. Only
 * pg_stock_hold_unclear() sets it and only pg_stock_hold_release_left() reads
 * it. Placing again writes the time and so lifts the mark; a try that ends
 * without an answer sets it again, also when no new charge was sent because
 * the first payment, asked before it, still gives none. The mark never moves
 * expires_at, and nothing about the payment is decided from it: a product
 * without stock tracking has no row, and rows are swept.
 *
 * A row is a claim, never a stock figure: products.inventory_quantity and
 * the per-location rows are read here, never written. Units free for an
 * order are the stock (at the order's location, with locations) less the
 * unexpired holds of other orders (pg_stock_hold_units_free()); a row that
 * ran out counts for nothing from that second and the general job deletes it
 * a day later (pg_stock_hold_sweep_daily()).
 *
 * Placing (pg_stock_hold_place()) takes the products the order needs in id
 * order, each under its own short GET_LOCK for the read and the write only,
 * never across a payment. A bundle line holds its tracked components, one
 * pool with the same product bought alone. Products that do not track stock
 * or take back orders are never held for their stock. A pre-order with a limit
 * (products.preorder_limit) claims its pieces the same way, in a row without
 * a location, so two checkouts cannot both take the last one.
 *
 * Releasing: pg_stock_hold_release() (completion, a failed payment, the
 * return to the cart, a deleted order); a deleted product takes its rows
 * (pg_stock_hold_forget_product()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How long a hold lasts after it is placed.
define('PG_STOCK_HOLD_MINUTES', 15);

// How long a product's lock is waited for; a lock not got counts as "not
// enough".
define('PG_STOCK_HOLD_LOCK_WAIT', 5);

// Rows the sweep deletes per statement, and statements per run.
define('PG_STOCK_HOLD_SWEEP_ROWS', 1000);
define('PG_STOCK_HOLD_SWEEP_BATCHES', 20);

/**
 * Whether the stock_holds table of 2026.11.0 (11.0.253) is there: files land
 * before the upgrade runs.
 *
 * @return bool
 */
function pg_stock_holds_ready()
{
    return pg_schema_has('stock_holds');
}

/**
 * Units free for an order: the stock less the unexpired holds of other
 * orders, never below 0. The order's own rows are not counted against it; a
 * row whose expires_at is now or earlier counts for nothing. Pure.
 *
 * @param int   $stock    units in stock (at the location, with locations)
 * @param array $holds    rows with order_id, quantity, expires_at
 * @param int   $order_id the order asking; 0 counts every hold
 * @param int   $now      Unix time
 * @return int
 */
function pg_stock_hold_units_free($stock, array $holds, $order_id, $now)
{
    $held = 0;
    $order_id = (int) $order_id;
    $now = (int) $now;

    foreach ($holds as $hold) {
        if (($order_id > 0) && ((int) $hold['order_id'] === $order_id)) {
            continue;
        }

        if ((int) $hold['expires_at'] <= $now) {
            continue;
        }

        $held += max(0, (int) $hold['quantity']);
    }

    return max(0, max(0, (int) $stock) - $held);
}

/**
 * The units an order needs held, product id => units, in id order (the order
 * the locks are taken in, so two placings never wait on each other in a
 * circle). A plain line holds its product; a bundle line holds each
 * component for its quantity per bundle times the line's quantity, added to
 * the same product bought alone (one pool, as pg_bundle_cart_allowance()
 * counts). A product that does not track stock, takes back orders or is not
 * in $stock is never held, except a component of a bundle line marked
 * 'backorder' => false: the bundle's own Backorder is off, so it is sold only
 * from every tracked component's stock (pg_bundle_cart_allowance()). Pure.
 *
 * @param array $lines rows with product_id, quantity and, for a bundle,
 *                     components: rows with product_id and quantity, and
 *                     optional backorder (the bundle's cached backorder)
 * @param array $stock product_id => array(tracked, backorder)
 * @return array
 */
function pg_stock_hold_order_needs(array $lines, array $stock)
{
    $needs = array();

    $add = function ($product_id, $units, $no_backorder = false) use (&$needs, $stock) {
        $product_id = (int) $product_id;
        $units = (int) $units;

        if (($product_id <= 0) || ($units <= 0) || !isset($stock[$product_id])) {
            return;
        }

        if (empty($stock[$product_id]['tracked']) || (!$no_backorder && !empty($stock[$product_id]['backorder']))) {
            return;
        }

        $needs[$product_id] = (isset($needs[$product_id]) ? $needs[$product_id] : 0) + $units;
    };

    foreach ($lines as $line) {
        $quantity = (int) $line['quantity'];

        if ($quantity <= 0) {
            continue;
        }

        if (isset($line['components']) && is_array($line['components'])) {
            $no_backorder = array_key_exists('backorder', $line) && empty($line['backorder']);

            foreach ($line['components'] as $component) {
                $add($component['product_id'], (int) $component['quantity'] * $quantity, $no_backorder);
            }

            continue;
        }

        $add($line['product_id'], $quantity);
    }

    ksort($needs);

    return $needs;
}

/**
 * A location id as a hold row keeps it: 0 for none. Pure.
 *
 * @param mixed $location_id
 * @return int
 */
function pg_stock_hold_location($location_id)
{
    return max(0, (int) $location_id);
}

/**
 * The name of a product's hold lock. GET_LOCK names belong to the whole
 * database server, so the database is part of the name, hashed to stay
 * within the 64 characters a name may have. Pure.
 *
 * @param int    $product_id
 * @param string $database
 * @return string
 */
function pg_stock_hold_lock_name($product_id, $database = '')
{
    $prefix = ((string) $database === '') ? '' : substr(md5((string) $database), 0, 16) . '_';

    return 'pg_stock_hold_' . $prefix . (int) $product_id;
}

/**
 * The sweep's statement: rows that ran out a day ago or more, in a batch.
 * Pure.
 *
 * @param int $now
 * @param int $limit
 * @return string
 */
function pg_stock_hold_sweep_query($now, $limit)
{
    return "DELETE FROM stock_holds WHERE expires_at < " . ((int) $now - 86400) . " LIMIT " . max(1, (int) $limit);
}

/**
 * The order's lines and the stock flags of the products they hold, as
 * pg_stock_hold_order_needs() reads them: active lines only (a line saved
 * for later is not bought), a bundle line with its components.
 *
 * @param int $order_id
 * @return array array(lines, stock)
 */
function pg_stock_hold_order_lines($order_id)
{
    $rows = db_items(
        "SELECT
            order_items.product_id,
            order_items.quantity,
            products.inventory,
            products.backorder
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    $bundle_ids = array();

    if ($rows && pg_bundles_ready()) {
        $bundle_ids = pg_bundle_ids_among(array_column($rows, 'product_id'));
    }

    $lines = array();
    $stock = array();
    $contents = array();

    foreach ($rows as $row) {
        $product_id = (int) $row['product_id'];
        $line = array('product_id' => $product_id, 'quantity' => (int) $row['quantity']);

        if (isset($bundle_ids[$product_id])) {
            if (!isset($contents[$product_id])) {
                $contents[$product_id] = pg_bundle_items($product_id);
            }

            // The bundle's cached backorder: off, every tracked component
            // is held, as the cart check limits it by every one.
            $line['backorder'] = ((string) $row['backorder'] === '1');
            $line['components'] = array();

            foreach ($contents[$product_id] as $component) {
                $component_id = (int) $component['product_id'];
                $line['components'][] = array('product_id' => $component_id, 'quantity' => (int) $component['quantity']);
                $stock[$component_id] = array(
                    'tracked'   => ((string) $component['inventory'] === '1'),
                    'backorder' => ((string) $component['backorder'] === '1'));
            }
        } elseif ($row['inventory'] !== null) {
            $stock[$product_id] = array(
                'tracked'   => ((string) $row['inventory'] === '1'),
                'backorder' => ((string) $row['backorder'] === '1'));
        }

        $lines[] = $line;
    }

    return array($lines, $stock);
}

/**
 * The unexpired hold rows of a product at a location.
 *
 * @param int $product_id
 * @param int $location_id
 * @param int $now
 * @return array rows with order_id, quantity, expires_at
 */
function pg_stock_hold_live_rows($product_id, $location_id, $now)
{
    return db_items(
        "SELECT order_id, quantity, expires_at
        FROM stock_holds
        WHERE
            (product_id = '" . (int) $product_id . "')
            AND (location_id = '" . pg_stock_hold_location($location_id) . "')
            AND (expires_at > '" . (int) $now . "')");
}

/**
 * Units of a product free for an order now: what the product holds (at the
 * location, with locations) less other orders' live holds. A product with no
 * holds table yet answers its stock.
 *
 * @param int $product_id
 * @param int $location_id 0 without locations
 * @param int $total       products.inventory_quantity
 * @param int $order_id
 * @return int
 */
function pg_stock_hold_free_now($product_id, $location_id, $total, $order_id)
{
    $stock = (int) $total;
    $at_location = pg_stock_quantity_at((int) $product_id, (int) $location_id, $stock);

    if ($at_location !== null) {
        $stock = (int) $at_location;
    }

    if (!pg_stock_holds_ready()) {
        return max(0, $stock);
    }

    $now = time();

    return pg_stock_hold_units_free($stock, pg_stock_hold_live_rows($product_id, $location_id, $now), $order_id, $now);
}

/**
 * Units other orders hold now, product id => units: rows of the order asking
 * and rows that ran out are left out. Pure.
 *
 * @param array $holds    rows with product_id, order_id, quantity, expires_at
 * @param int   $order_id the order asking; 0 counts every hold
 * @param int   $now      Unix time
 * @return array
 */
function pg_stock_hold_held_by_others(array $holds, $order_id, $now)
{
    $held = array();
    $order_id = (int) $order_id;

    foreach ($holds as $hold) {
        $product_id = (int) $hold['product_id'];
        $units = max(0, (int) $hold['quantity']);

        if (($order_id > 0) && ((int) $hold['order_id'] === $order_id)) {
            continue;
        }

        if (((int) $hold['expires_at'] <= (int) $now) || ($units === 0)) {
            continue;
        }

        $held[$product_id] = (isset($held[$product_id]) ? $held[$product_id] : 0) + $units;
    }

    return $held;
}

/**
 * The stock a cart check counts: the stock as it is when nothing is held, so
 * a site with no holds checks exactly as before; else the stock less the
 * held units, never below 0. Pure.
 *
 * @param int $stock units in stock (at the location, with locations)
 * @param int $held  units other orders hold
 * @return int
 */
function pg_stock_hold_less_held($stock, $held)
{
    if ((int) $held <= 0) {
        return (int) $stock;
    }

    return max(0, (int) $stock - (int) $held);
}

/**
 * Units other orders hold now of the given products at a location, product
 * id => units, read in one query for check_inventory() and
 * pg_bundle_check_inventory(). Empty before the upgrade.
 *
 * @param array $product_ids
 * @param int   $location_id 0 without locations
 * @param int   $order_id    the cart's order
 * @return array
 */
function pg_stock_hold_held_for(array $product_ids, $location_id, $order_id)
{
    $ids = array();

    foreach ($product_ids as $product_id) {
        if ((int) $product_id > 0) {
            $ids[(int) $product_id] = (int) $product_id;
        }
    }

    if (!$ids || !pg_stock_holds_ready()) {
        return array();
    }

    $now = time();

    $rows = db_items(
        "SELECT product_id, order_id, quantity, expires_at
        FROM stock_holds
        WHERE
            (product_id IN (" . implode(',', $ids) . "))
            AND (location_id = '" . pg_stock_hold_location($location_id) . "')
            AND (expires_at > '" . $now . "')");

    return pg_stock_hold_held_by_others($rows ? $rows : array(), $order_id, $now);
}

/**
 * The rows an order's holds take, product id => (location id => units), in
 * id order: its stock at the order's location, and a limited pre-order's
 * pieces in the row without a location. Without locations both are the one
 * row, which then holds the larger number. Pure.
 *
 * @param array $needs       pg_stock_hold_order_needs()
 * @param int   $location_id
 * @param array $preorder    pg_preorder_order_needs()
 * @return array
 */
function pg_stock_hold_claims(array $needs, $location_id, array $preorder)
{
    $claims = array();

    foreach ($preorder as $product_id => $units) {
        $claims[(int) $product_id][0] = (int) $units;
    }

    foreach ($needs as $product_id => $units) {
        $claims[(int) $product_id][(int) $location_id] = max((int) $units, $claims[(int) $product_id][(int) $location_id] ?? 0);
    }

    ksort($claims);

    return $claims;
}

/**
 * Hold the units an order needs for PG_STOCK_HOLD_MINUTES. Each product is
 * taken in id order under its own lock, held for the read of its free units
 * and the write of the row only. When any product cannot be covered, or its
 * lock is not got in time, every hold of the order is removed and the
 * product is named. Rows of products the order no longer needs go. The pieces
 * of a limited pre-order are counted and claimed under the same lock.
 *
 * Before the upgrade has run nothing is held and the answer is placed.
 *
 * @param int $order_id
 * @return array array(placed => bool, product_id => the product short, 0)
 */
function pg_stock_hold_place($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_stock_holds_ready()) {
        return array('placed' => true, 'product_id' => 0);
    }

    list($lines, $stock) = pg_stock_hold_order_lines($order_id);
    $needs = pg_stock_hold_order_needs($lines, $stock);
    $location_id = pg_stock_hold_location(pg_stock_order_location($order_id));

    $preorder = pg_preorder_order_needs($order_id);
    $claims = pg_stock_hold_claims($needs, $location_id, $preorder);
    $kept = array();

    foreach ($claims as $product_id => $rows) {
        $kept[] = "((product_id = '" . (int) $product_id . "') AND (location_id IN (" . implode(',', array_keys($rows)) . ")))";
    }

    db("DELETE FROM stock_holds WHERE (order_id = '" . $order_id . "')" . ($kept ? " AND NOT (" . implode(' OR ', $kept) . ")" : ''));

    $database = defined('DB_DATABASE') ? (string) DB_DATABASE : (string) db_value("SELECT DATABASE()");

    foreach ($claims as $product_id => $rows) {
        $lock = e(pg_stock_hold_lock_name($product_id, $database));

        if ((int) db_value("SELECT GET_LOCK('" . $lock . "', " . PG_STOCK_HOLD_LOCK_WAIT . ")") !== 1) {
            pg_stock_hold_release($order_id);

            return array('placed' => false, 'product_id' => $product_id);
        }

        $enough = true;

        if (isset($needs[$product_id])) {
            $total = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $product_id . "'");
            $enough = (pg_stock_hold_free_now($product_id, $location_id, $total, $order_id) >= $needs[$product_id]);
        }

        if ($enough && isset($preorder[$product_id])) {
            $left = pg_preorder_left_now($product_id, $order_id);
            $enough = (($left === null) || ($left >= $preorder[$product_id]));
        }

        foreach ($enough ? $rows : array() as $row_location => $units) {
            $now = time();

            db(
                "INSERT INTO stock_holds (order_id, product_id, location_id, quantity, expires_at, created_at)
                VALUES ('" . $order_id . "', '" . (int) $product_id . "', '" . (int) $row_location . "', '" . (int) $units . "', '" . ($now + PG_STOCK_HOLD_MINUTES * 60) . "', '" . $now . "')
                ON DUPLICATE KEY UPDATE quantity = VALUES(quantity), expires_at = VALUES(expires_at), created_at = VALUES(created_at)");
        }

        db("SELECT RELEASE_LOCK('" . $lock . "')");

        if (!$enough) {
            pg_stock_hold_release($order_id);

            return array('placed' => false, 'product_id' => $product_id);
        }
    }

    return array('placed' => true, 'product_id' => 0);
}

/**
 * Remove every hold of an order: it completed, its payment failed, the
 * visitor came back to the cart, or it was deleted.
 *
 * @param int $order_id
 * @return void
 */
function pg_stock_hold_release($order_id)
{
    return pg_db_not_keeping(function () use ($order_id) {
        $order_id = (int) $order_id;

        if (($order_id > 0) && pg_stock_holds_ready()) {
            db("DELETE FROM stock_holds WHERE order_id = '" . $order_id . "'");
        }
    });
}

/**
 * Marks the units an order holds while it may have been paid without anybody
 * knowing, or takes the mark off. Marked units outlast the way back to the
 * cart, which those of a payment that was only left do not. The mark is on the
 * rows (created_at 0), so every visit and the storefront API find it.
 *
 * @param int  $order_id
 * @param bool $unclear  false once the payment's result is known
 * @return void
 */
function pg_stock_hold_unclear($order_id, $unclear)
{
    pg_db_not_keeping(function () use ($order_id, $unclear) {
        if (((int) $order_id > 0) && pg_stock_holds_ready()) {
            db("UPDATE stock_holds SET created_at = '" . ($unclear ? 0 : time()) . "' WHERE (order_id = '" . (int) $order_id . "')" . ($unclear ? '' : " AND (created_at = 0)"));
        }
    });
}

/**
 * Frees the units of a payment the visitor left, when the cart is opened or
 * drawn again. An order that may have been paid keeps them until they run out.
 *
 * @param int $order_id
 * @return void
 */
function pg_stock_hold_release_left($order_id)
{
    pg_db_not_keeping(function () use ($order_id) {
        if (((int) $order_id > 0) && pg_stock_holds_ready()
            && !db_value("SELECT COUNT(*) FROM stock_holds WHERE (order_id = '" . (int) $order_id . "') AND (created_at = 0) AND (expires_at > '" . time() . "')")) {
            pg_stock_hold_release($order_id);
        }
    });
}

/**
 * The order's holds after a completed line took its units: a product's held
 * units drop by what the line took, a row taken in full goes. Units that
 * left the stock are no longer held, so no other checkout counts them twice
 * (once off the stock, once as held) while the rest of the completion runs.
 * Pure.
 *
 * @param array $held  product_id => units the order holds
 * @param array $taken product_id => units the line took
 * @return array array(held => the new map, delete => product ids whose row
 *               goes, lower => product_id => units the row drops by)
 */
function pg_stock_hold_after_take(array $held, array $taken)
{
    $delete = array();
    $lower = array();

    foreach ($taken as $product_id => $units) {
        $product_id = (int) $product_id;
        $units = (int) $units;

        if (($units <= 0) || !isset($held[$product_id])) {
            continue;
        }

        if ($units >= (int) $held[$product_id]) {
            unset($held[$product_id]);
            $delete[] = $product_id;
        } else {
            $held[$product_id] = (int) $held[$product_id] - $units;
            $lower[$product_id] = $units;
        }
    }

    return array('held' => $held, 'delete' => $delete, 'lower' => $lower);
}

/**
 * The units an order holds, product id => units, at any location: read once
 * by the completion, which frees them line by line as they are taken. Empty
 * before the upgrade.
 *
 * @param int $order_id
 * @return array
 */
function pg_stock_hold_order_held($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_stock_holds_ready()) {
        return array();
    }

    $held = array();

    foreach (db_items("SELECT product_id, quantity FROM stock_holds WHERE order_id = '" . $order_id . "'") as $row) {
        $product_id = (int) $row['product_id'];
        $held[$product_id] = (isset($held[$product_id]) ? $held[$product_id] : 0) + (int) $row['quantity'];
    }

    return $held;
}

/**
 * Free the units a completed line took from its order's holds, right after
 * the line's stock stage: a plain line its product's quantity, a bundle line
 * each component's units as the sale stored them (order_item_components).
 * Nothing is read or written while the order holds nothing.
 *
 * @param int   $order_id
 * @param array $held     pg_stock_hold_order_held(), kept up to date here
 * @param array $line     the completed line: order_item_id, product_id, quantity
 * @return void
 */
function pg_stock_hold_taken($order_id, array &$held, array $line)
{
    $order_id = (int) $order_id;

    if (!$held || ($order_id <= 0)) {
        return;
    }

    $quantity = max(0, (int) $line['quantity']);
    $order_item_id = (int) ($line['order_item_id'] ?? 0);
    $taken = array();

    $components = ($order_item_id > 0)
        ? db_items("SELECT product_id, quantity FROM order_item_components WHERE order_item_id = '" . $order_item_id . "'")
        : array();

    if ($components) {
        foreach ($components as $component) {
            $product_id = (int) $component['product_id'];
            $taken[$product_id] = (isset($taken[$product_id]) ? $taken[$product_id] : 0) + (int) $component['quantity'] * $quantity;
        }

        // The bundle's own row, while its pre-order has a limit.
        $taken[(int) $line['product_id']] = $quantity;
    } else {
        $taken[(int) $line['product_id']] = $quantity;
    }

    $answer = pg_stock_hold_after_take($held, $taken);
    $held = $answer['held'];

    if ($answer['delete']) {
        db("DELETE FROM stock_holds WHERE (order_id = '" . $order_id . "') AND (product_id IN (" . implode(',', array_map('intval', $answer['delete'])) . "))");
    }

    foreach ($answer['lower'] as $product_id => $units) {
        db(
            "UPDATE stock_holds
            SET quantity = IF(quantity > '" . (int) $units . "', quantity - '" . (int) $units . "', 0)
            WHERE (order_id = '" . $order_id . "') AND (product_id = '" . (int) $product_id . "')");
    }
}

/**
 * Remove the holds of a deleted product, so a product given the same id
 * after a MySQL 5.7 restart starts with none.
 *
 * @param int $product_id
 * @return void
 */
function pg_stock_hold_forget_product($product_id)
{
    $product_id = (int) $product_id;

    if (($product_id > 0) && pg_stock_holds_ready()) {
        db("DELETE FROM stock_holds WHERE product_id = '" . $product_id . "'");
    }
}

/**
 * The general job's sweep, once a day: rows that ran out a day ago, in
 * batches. Expired rows already count for nothing; this only keeps the table
 * small.
 *
 * @return int rows deleted
 */
function pg_stock_hold_sweep_daily()
{
    if (!pg_stock_holds_ready()) {
        return 0;
    }

    $path = PG_FUNCTIONS_DIR . '/data/temp/stock_holds_swept.txt';
    $last = is_file($path) ? (int) @file_get_contents($path) : 0;
    $now = time();

    if (($now - $last) < 86400) {
        return 0;
    }

    @file_put_contents($path, (string) $now, LOCK_EX);

    $removed = 0;
    $delete = pg_stock_hold_sweep_query($now, PG_STOCK_HOLD_SWEEP_ROWS);

    for ($batch = 0; $batch < PG_STOCK_HOLD_SWEEP_BATCHES; $batch++) {
        db($delete);
        $affected = max(0, (int) mysqli_affected_rows(db::$con));
        $removed += $affected;

        if ($affected < PG_STOCK_HOLD_SWEEP_ROWS) {
            break;
        }
    }

    return $removed;
}

/**
 * Whether other checkouts' holds took units a cart line needed: a product of
 * the line (itself, or a bundle's components) has units held by other orders
 * and had stock for them to take. The line's notice then says the units may
 * free up. Pure.
 *
 * @param array $product_ids the line's product, or a bundle's components
 * @param array $stock       product_id => units before the holds came off
 * @param array $held        product_id => units other orders hold
 * @return bool
 */
function pg_stock_hold_line_held(array $product_ids, array $stock, array $held)
{
    foreach ($product_ids as $product_id) {
        $product_id = (int) $product_id;

        if (isset($held[$product_id], $stock[$product_id]) && ((int) $held[$product_id] > 0) && ((int) $stock[$product_id] > 0)) {
            return true;
        }
    }

    return false;
}

/**
 * The words a cart notice ends with when other checkouts hold the units:
 * '' when they took nothing, so the notice reads as before.
 *
 * @param bool $line_held pg_stock_hold_line_held()
 * @return string
 */
function pg_stock_hold_notice_words($line_held)
{
    if (!$line_held) {
        return '';
    }

    return ' ' . lang('Other shoppers are checking out with some of its units; they may free up in a few minutes.');
}

/**
 * Edit Product's "Held in checkouts" line: shown while any unit is held,
 * with "none free" once the holds reach the stock. Pure.
 *
 * @param int $held  units every order holds now
 * @param int $stock the product's stock
 * @return array array(show => bool, none_free => bool)
 */
function pg_stock_hold_screen_line($held, $stock)
{
    $held = (int) $held;

    if ($held <= 0) {
        return array('show' => false, 'none_free' => false);
    }

    return array('show' => true, 'none_free' => ($held >= (int) $stock));
}

/**
 * Units of a product every order holds now, at every location. A product
 * that stopped tracking stock or takes back orders counts none: the checkout
 * reads no hold for it, and its rows only wait to run out. 0 before the
 * upgrade.
 *
 * @param int $product_id
 * @return int
 */
function pg_stock_hold_units_held($product_id)
{
    if (((int) $product_id <= 0) || !pg_stock_holds_ready()) {
        return 0;
    }

    return (int) db_value(
        "SELECT COALESCE(SUM(stock_holds.quantity), 0)
        FROM stock_holds
        INNER JOIN products ON products.id = stock_holds.product_id
        WHERE
            (stock_holds.product_id = '" . (int) $product_id . "')
            AND (stock_holds.expires_at > '" . time() . "')
            AND (products.inventory = '1')
            AND (products.backorder = '0')");
}
