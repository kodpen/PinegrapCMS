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
 * A site without locations takes none of these paths: each caller keeps its
 * own statement on products.inventory_quantity, so its writes are the ones
 * it made before. With locations every change goes through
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
 * on the order while it is an enabled location, else the first enabled
 * location a recipient's shipping method names, else the default.
 *
 * @param array $locations           rows with id, enabled, is_default (pg_stock_locations())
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
        if (!isset($location['enabled']) || ((int) $location['enabled'] === 1)) {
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
 * What a sale took from the stock: with stock locations what the location
 * gave ($given); without them the smaller of the stock before and what was
 * asked, the unsigned column stopping at 0. A later line of the same
 * product passes the stock the line before left, so each line records its
 * own share. Pure.
 *
 * @param int      $before the stock before this line
 * @param int      $asked  units the line asked for
 * @param int|null $given  units the location gave, null without locations
 * @return int
 */
function pg_stock_taken_of($before, $asked, $given = null)
{
    if ($given !== null) {
        return max(0, (int) $given);
    }

    return max(0, min((int) $before, (int) $asked));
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
 * Whether a line took fewer units than it asked: stock_taken recorded and
 * below the quantity. A line with nothing recorded (an untracked product, an
 * order from before the column) is never short. Pure.
 *
 * @param mixed $taken the row's stock_taken: null for not recorded
 * @param int   $asked
 * @return bool
 */
function pg_stock_taken_short($taken, $asked)
{
    if (($taken === null) || ($taken === '')) {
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
 *                    (stock_taken, null for not recorded), backorder
 * @return int[]
 */
function pg_stock_oversold_products(array $rows)
{
    $products = array();

    foreach ($rows as $row) {
        $product_id = (int) ($row['product_id'] ?? 0);

        if (($product_id <= 0) || ((int) ($row['backorder'] ?? 0) === 1)
            || !pg_stock_taken_short($row['taken'] ?? null, $row['asked'] ?? 0)
            || in_array($product_id, $products, true)) {
            continue;
        }

        $products[] = $product_id;
    }

    return $products;
}

/**
 * After a sale's takers ran (checkout, counter sale, marketplace import):
 * one bell line, kind oversold, when the order sold a product beyond its
 * stock (pg_stock_oversold_products()). The line carries the order number
 * as its title and the number of products in order_total, and reaches
 * whoever the out_stock line reaches. Nothing is cancelled, refunded or
 * held: the shop decides what to do with the order.
 *
 * @param int    $order_id
 * @param string $actor        user name on the line
 * @param string $order_number shown on the line; read from the order when ''
 * @return int[] the products sold beyond their stock
 */
function pg_stock_oversold_warn($order_id, $actor = '', $order_number = '')
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_stock_taken_ready('order_items')) {
        return array();
    }

    // db_items(): db() answers with the row itself (or a list of rows), never
    // a result to walk.
    $rows = (array) db_items("SELECT order_items.product_id, order_items.quantity AS asked, order_items.stock_taken AS taken, products.backorder
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . $order_id . "' AND order_items.stock_taken IS NOT NULL");

    // A bundle line asks its components for per-bundle x bundles sold.
    if (pg_stock_taken_ready('order_item_components')) {
        $components = db_items("SELECT order_item_components.product_id, (order_item_components.quantity * order_items.quantity) AS asked, order_item_components.stock_taken AS taken, products.backorder
            FROM order_item_components
            INNER JOIN order_items ON order_items.id = order_item_components.order_item_id
            INNER JOIN products ON products.id = order_item_components.product_id
            WHERE order_item_components.order_id = '" . $order_id . "' AND order_item_components.stock_taken IS NOT NULL");

        $rows = array_merge($rows, (array) $components);
    }

    $products = pg_stock_oversold_products($rows);

    if (!$products || !function_exists('create_notification')) {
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
        'order_total' => (string) count($products),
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
 * the site has no locations (the checkout then counts the total).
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

    return pg_stock_available_at(pg_stock_rows($product_id), $location_id, pg_stock_default_location(), $total);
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
 * when the site has no locations: the caller then runs its own decrement of
 * the total, as before.
 *
 * @param int    $product_id
 * @param int    $quantity
 * @param int    $location_id 0 = the default location
 * @param string $reason      checkout, local_sale or marketplace
 * @param string $ref         the order number or id
 * @return array|null taken (units), location (id, name, quantity left there)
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
        $reason, $ref);

    $taken = $result['ok'] ? -$result['delta'] : 0;

    $rows = pg_stock_rows($product_id);

    return array(
        'taken'    => $taken,
        'location' => array(
            'id'       => $location_id,
            'name'     => pg_stock_location_name($location_id),
            'quantity' => isset($rows[$location_id]) ? (int) $rows[$location_id] : 0,
        ),
    );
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
 * The location picker of a barcode scan screen: a select of the enabled
 * locations, the default first and chosen. '' without locations.
 *
 * @return string HTML
 */
function pg_stock_scan_location_field()
{
    if (!pg_stock_has_locations()) {
        return '';
    }

    $options = '';

    foreach (pg_stock_locations(true) as $location) {
        $options .= '<option value="' . (int) $location['id'] . '"' . ((int) $location['is_default'] === 1 ? ' selected' : '') . '>' . h($location['name']) . '</option>';
    }

    return '<label class="form-control form-adorn my-3">
            <span class="form-adorn-text" aria-hidden="true">' . lang('Stock Location') . ':</span>
            <select class="form-ghost" id="scanner_location_input" aria-label="' . h(lang('Stock Location')) . '">' . $options . '</select>
        </label>';
}

/**
 * Whether a table records the units a cancel put back (stock_returned, step
 * 11.0.299): order_items or order_item_components.
 *
 * @param string $table
 * @return bool
 */
function pg_stock_returned_ready($table)
{
    return function_exists('pg_schema_has') && pg_schema_has((string) $table, 'stock_returned');
}

/**
 * The statement that records a put-back on a row: stock_taken goes down by
 * the units (a row with nothing recorded, which gave its whole quantity, is
 * left at 0, so a second cancel gives nothing) and stock_returned goes up by
 * them. '' when there is nothing to write. Pure.
 *
 * @param string $table        order_items or order_item_components
 * @param int    $id
 * @param int    $units        units put back
 * @param bool   $has_taken    the table has stock_taken
 * @param bool   $has_returned the table has stock_returned
 * @return string
 */
function pg_stock_put_back_sql($table, $id, $units, $has_taken, $has_returned)
{
    $units = (int) $units;

    if (((int) $id <= 0) || ($units <= 0) || !in_array($table, array('order_items', 'order_item_components'), true) || (!$has_taken && !$has_returned)) {
        return '';
    }

    $set = array();

    if ($has_taken) {
        $set[] = "stock_taken = GREATEST(0, CAST(COALESCE(stock_taken, " . $units . ") AS SIGNED) - " . $units . ")";
    }

    if ($has_returned) {
        $set[] = "stock_returned = COALESCE(stock_returned, 0) + " . $units;
    }

    return "UPDATE " . $table . " SET " . implode(', ', $set) . " WHERE id = '" . (int) $id . "'";
}

/**
 * How many units a restore takes again: the smaller of what the cancel put
 * back and what the stock holds now, never below 0. Pure.
 *
 * @param mixed $returned  the row's stock_returned
 * @param int   $available the stock now (at the order's location with locations)
 * @return int
 */
function pg_stock_take_again_amount($returned, $available)
{
    return max(0, min((int) $returned, (int) $available));
}

/**
 * The statement that records a restore's take on a row: stock_taken goes up
 * by what was taken and stock_returned is cleared, so the row holds its stock
 * again and a second restore takes nothing. Pure.
 *
 * @param string $table order_items or order_item_components
 * @param int    $id
 * @param int    $taken
 * @return string '' for a row that is not one
 */
function pg_stock_take_again_sql($table, $id, $taken)
{
    if (((int) $id <= 0) || !in_array($table, array('order_items', 'order_item_components'), true)) {
        return '';
    }

    return "UPDATE " . $table . " SET stock_taken = COALESCE(stock_taken, 0) + " . max(0, (int) $taken) . ", stock_returned = NULL WHERE id = '" . (int) $id . "'";
}

/**
 * Whether a put-back or a take-again on an order stays quiet (stamp and
 * marketplace queue, no inventory.changed or stock.low): only where the
 * order's own take was quiet, a marketplace order's plain line
 * (mp_order_take_stock(), the catalogue bulk rule). A bundle's components
 * announce on every order, as pg_bundle_take_stock() announces them. Pure.
 *
 * @param string $source
 * @param bool   $component a bundle line's component row
 * @return bool
 */
function pg_stock_put_back_quiet($source, $component)
{
    return ((string) $source === 'marketplace') && !$component;
}

/**
 * The active lines of an order with their product and, for a bundle line,
 * the component rows it was sold with: the rows a put-back and a take-again
 * work on. A line saved for later took nothing and is left out.
 *
 * @param int $order_id
 * @return array lines with product_id, quantity, stock_taken, stock_returned,
 *               inventory, inventory_quantity, name, short_description and
 *               components (the same keys plus per-bundle quantity)
 */
function pg_order_stock_lines($order_id)
{
    $order_id = (int) $order_id;
    $columns = function ($table) {
        return (pg_stock_taken_ready($table) ? $table . '.stock_taken' : 'NULL AS stock_taken') . ', '
            . (pg_stock_returned_ready($table) ? $table . '.stock_returned' : 'NULL AS stock_returned');
    };

    $lines = array();

    foreach ((array) db_items("SELECT order_items.id, order_items.product_id, order_items.quantity, " . $columns('order_items') . ",
            products.inventory, products.inventory_quantity, products.name, products.short_description
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . $order_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.id") as $line) {
        $line['components'] = array();
        $lines[(int) $line['id']] = $line;
    }

    if (!$lines || !function_exists('pg_bundles_ready') || !pg_bundles_ready()) {
        return $lines;
    }

    foreach ((array) db_items("SELECT order_item_components.id, order_item_components.order_item_id, order_item_components.product_id, order_item_components.quantity, " . $columns('order_item_components') . ",
            products.inventory, products.inventory_quantity, products.name, products.short_description
        FROM order_item_components
        INNER JOIN products ON products.id = order_item_components.product_id
        WHERE order_item_components.order_id = '" . $order_id . "'
        ORDER BY order_item_components.id") as $component) {
        if (isset($lines[(int) $component['order_item_id']])) {
            $lines[(int) $component['order_item_id']]['components'][] = $component;
        }
    }

    return $lines;
}

/**
 * Tell the site about a put-back or a take-again on a product: quiet where
 * pg_stock_put_back_quiet() says so, else as a sale's take is announced.
 *
 * @param int        $product_id
 * @param int        $before   stock before the write
 * @param string     $source
 * @param bool       $component
 * @param array|null $location id, name, quantity left there
 * @return void
 */
function pg_order_stock_announce($product_id, $before, $source, $component, $location)
{
    if (pg_stock_put_back_quiet($source, $component)) {
        // The stamp lets a system syncing with GET /products?updated_since=
        // list the product; the marketplace queue goes first.
        db("UPDATE products SET timestamp = UNIX_TIMESTAMP() WHERE id = '" . (int) $product_id . "'");
        pg_marketplace_product_changed($product_id, 1);

        return;
    }

    pg_product_stock_changed($product_id, $before, null, $source, $location);
}

/**
 * Put back one row's units: the line's own product, or one component of a
 * bundle line. Untracked products are skipped; only what the sale took goes
 * back (pg_stock_taken_put_back()), the whole asked quantity once when
 * nothing was recorded.
 *
 * @param string $table       order_items or order_item_components
 * @param array  $row         a row of pg_order_stock_lines()
 * @param int    $asked       units the row asked for
 * @param int    $location_id 0 = the default location
 * @param string $source
 * @param string $ref
 * @return int units put back
 */
function pg_order_stock_put_back_row($table, array $row, $asked, $location_id, $source, $ref)
{
    if ((string) $row['inventory'] !== '1') {
        return 0;
    }

    $product_id = (int) $row['product_id'];
    $units = pg_stock_taken_put_back($row['stock_taken'], $asked);

    if ($units === 0) {
        return 0;
    }

    // Read now, not from the order's first read: a product on two rows of
    // one order has moved since.
    $before = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . $product_id . "'");
    $location = null;
    $written = pg_stock_total_write($product_id, 'adjust', $units, $location_id, 'cancel', $ref);

    if ($written === null) {
        db("UPDATE products SET inventory_quantity = inventory_quantity + " . $units . " WHERE id = '" . $product_id . "'");
    } elseif (empty($written['ok'])) {
        return 0;
    } else {
        $before = (int) $written['total_before'];
        $location = array(
            'id'       => (int) $written['location_id'],
            'name'     => pg_stock_location_name($written['location_id']),
            'quantity' => (int) $written['after'],
        );
    }

    $sql = pg_stock_put_back_sql($table, $row['id'], $units, pg_stock_taken_ready($table), pg_stock_returned_ready($table));

    if ($sql !== '') {
        db($sql);
    }

    db("UPDATE products SET out_of_stock = '0' WHERE (id = '" . $product_id . "') AND (inventory_quantity > 0)");

    pg_order_stock_announce($product_id, $before, $source, ($table === 'order_item_components'), $location);

    return $units;
}

/**
 * Put back in the stock what a cancelled order took. Active lines only; a
 * bundle line gives back the components it was sold with, a plain line its
 * product; both go to the order's own location (the default when it names
 * none). Each row's stock_taken goes down and its stock_returned up by the
 * units, so a second call gives nothing.
 *
 * @param int    $order_id
 * @param string $source the writer, for pg_product_stock_changed()
 * @return int units put back
 */
function pg_order_stock_put_back($order_id, $source)
{
    $lines = pg_order_stock_lines($order_id);

    if (!$lines) {
        return 0;
    }

    $ref = (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $order_id . "'");
    $location_id = pg_stock_order_item_location(key($lines));
    $units = 0;

    foreach ($lines as $line) {
        $quantity = max(1, (int) $line['quantity']);

        if ($line['components']) {
            foreach ($line['components'] as $component) {
                $units += pg_order_stock_put_back_row('order_item_components', $component, max(1, (int) $component['quantity']) * $quantity, $location_id, $source, $ref);
            }

            continue;
        }

        $units += pg_order_stock_put_back_row('order_items', $line, $quantity, $location_id, $source, $ref);
    }

    return $units;
}

/**
 * Take again one row's put-back units, as far as the stock holds.
 *
 * @param string $table
 * @param array  $row         a row of pg_order_stock_lines()
 * @param int    $location_id 0 = the default location
 * @param string $source
 * @param string $ref
 * @return array taken, short
 */
function pg_order_stock_take_again_row($table, array $row, $location_id, $source, $ref)
{
    $returned = max(0, (int) $row['stock_returned']);

    if ($returned === 0) {
        return array('taken' => 0, 'short' => 0);
    }

    $product_id = (int) $row['product_id'];

    // A product that stopped tracking stock has none to take: the record
    // is cleared and nothing counts as short.
    if ((string) $row['inventory'] !== '1') {
        db(pg_stock_take_again_sql($table, $row['id'], 0));

        return array('taken' => 0, 'short' => 0);
    }

    $before = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . $product_id . "'");
    $location = null;
    $sale = pg_stock_sale_take($product_id, $returned, $location_id, 'checkout', $ref);

    if ($sale === null) {
        $taken = pg_stock_take_again_amount($returned, $before);

        if ($taken > 0) {
            db("UPDATE products SET inventory_quantity = GREATEST(0, CAST(inventory_quantity AS SIGNED) - " . $taken . ") WHERE id = '" . $product_id . "'");
        }
    } else {
        $taken = max(0, (int) $sale['taken']);
        $location = $sale['location'];
    }

    db(pg_stock_take_again_sql($table, $row['id'], $taken));

    if ($taken > 0) {
        // Taking the last units raises the out-of-stock warning once, as a
        // sale does.
        db("UPDATE products SET out_of_stock = '1', out_of_stock_timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $product_id . "' AND inventory_quantity <= 0 AND out_of_stock != '1'");

        if ((mysqli_affected_rows(db::$con) > 0) && function_exists('create_notification')) {
            if (function_exists('pg_page_cache_mark_dirty')) {
                pg_page_cache_mark_dirty();
            }

            create_notification(array(
                'action'     => 'out_stock',
                'type'       => 'warning',
                'title'      => $row['name'] . ' - ' . $row['short_description'],
                'product_id' => $product_id));
        }

        pg_order_stock_announce($product_id, $before, $source, ($table === 'order_item_components'), $location);
    }

    return array('taken' => $taken, 'short' => $returned - $taken);
}

/**
 * Take again what a cancel put back, for an order being restored: every
 * line and component row with stock_returned above 0 takes the smaller of
 * that and the stock now, at the order's location. The stored component
 * rows are used as they are (pg_bundle_take_stock() would add new ones).
 *
 * @param int    $order_id
 * @param string $source the writer, for pg_product_stock_changed()
 * @return array taken (units taken again), short (units the stock could not give)
 */
function pg_order_stock_take_again($order_id, $source)
{
    $result = array('taken' => 0, 'short' => 0);

    if (!pg_stock_returned_ready('order_items')) {
        return $result;
    }

    $lines = pg_order_stock_lines($order_id);

    if (!$lines) {
        return $result;
    }

    $ref = (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $order_id . "'");
    $location_id = pg_stock_order_item_location(key($lines));

    foreach ($lines as $line) {
        $rows = $line['components'] ? $line['components'] : array($line);
        $table = $line['components'] ? 'order_item_components' : 'order_items';

        foreach ($rows as $row) {
            $row_result = pg_order_stock_take_again_row($table, $row, $location_id, $source, $ref);
            $result['taken'] += $row_result['taken'];
            $result['short'] += $row_result['short'];
        }
    }

    return $result;
}
