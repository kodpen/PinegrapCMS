<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stock per location (2026.11.0, 11.0.162): the locations, a product's
 * quantity at each, and the one writer that keeps the total.
 *
 * stock_locations are the places units are kept, product_stock one row per
 * product and location, stock_moves one row per change. The contract is the
 * sum rule: once a product has rows, products.inventory_quantity is the sum
 * of those at locations open to sale and is written only by
 * pg_stock_change() / pg_stock_set(), which change one row, record the move
 * and recompute the total in one transaction (pg_stock_sum_sql(), the one
 * place the sum is worded). Every reader of the total (catalogue, cart,
 * completion, marketplaces, ERP) keeps reading products.inventory_quantity.
 *
 * A location closed to sale (stock_locations.closed_to_sale: damaged goods,
 * a repair shelf) keeps its units in the books and out of the total, so no
 * reader can offer them. What sells takes nothing there; a transfer to an
 * open location puts the units back on sale. Closing and opening one is
 * includes/fn/stock_locations_closed.php.
 *
 * A site with no location row behaves as before: pg_stock_has_locations()
 * is one cached read, and the writer then changes the total itself. The
 * first location added becomes the default and gets one row per tracked
 * product, filled from its total, so the sum holds from the first moment.
 *
 * The writer announces nothing: its caller passes the returned before/after
 * to pg_product_stock_changed() once per product, as every stock writer does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Largest quantity a row or a total may hold (the columns are INT UNSIGNED, kept signed-safe). */
define('PG_STOCK_QUANTITY_MAX', 2147483647);

/** Longest location name kept (stock_locations.name is VARCHAR(100)). */
define('PG_STOCK_NAME_LENGTH', 100);

/** Longest reference and note kept on a move (VARCHAR(64) and VARCHAR(255)). */
define('PG_STOCK_REF_LENGTH', 64);
define('PG_STOCK_NOTE_LENGTH', 255);

/** Seconds pg_stock_locations() answers from the rows it read before it reads them again. */
define('PG_STOCK_LOCATIONS_KEEP_SECONDS', 1);

/**
 * Whether the upgrade has created the stock location tables.
 *
 * @return bool
 */
function pg_stock_ready()
{
    return function_exists('pg_schema_has')
        && pg_schema_has('stock_locations')
        && pg_schema_has('product_stock')
        && pg_schema_has('stock_moves');
}

/**
 * Whether the upgrade has added the mark of a location closed to sale.
 * Before it every location is open and no screen draws the switch.
 *
 * @return bool
 */
function pg_stock_closed_ready()
{
    return pg_stock_ready() && pg_schema_has('stock_locations', 'closed_to_sale');
}

/**
 * Whether a location is closed to sale. Pure.
 *
 * @param array $location a row of pg_stock_locations()
 * @return bool
 */
function pg_stock_location_is_closed(array $location)
{
    return isset($location['closed_to_sale']) && ((int) $location['closed_to_sale'] === 1);
}

/**
 * Whether units may be sold from a location: it is on and open to sale. Pure.
 *
 * @param array $location a row of pg_stock_locations()
 * @return bool
 */
function pg_stock_location_sells(array $location)
{
    return (!isset($location['enabled']) || ((int) $location['enabled'] === 1)) && !pg_stock_location_is_closed($location);
}

/**
 * The ids of the locations closed to sale. Pure.
 *
 * @param array $locations pg_stock_locations()
 * @return int[]
 */
function pg_stock_closed_ids(array $locations)
{
    $ids = array();

    foreach ($locations as $location) {
        if (pg_stock_location_is_closed($location)) {
            $ids[] = (int) $location['id'];
        }
    }

    return $ids;
}

/**
 * A location's name in a list the panel offers, with what sets it apart:
 * turned off, closed to sale. Plain text.
 *
 * @param array $location a row of pg_stock_locations()
 * @return string
 */
function pg_stock_location_label(array $location)
{
    return (string) $location['name']
        . ((isset($location['enabled']) && ((int) $location['enabled'] !== 1)) ? ' (' . lang('Off') . ')' : '')
        . (pg_stock_location_is_closed($location) ? ' (' . lang('Closed to sale') . ')' : '');
}

/**
 * The closed locations as they are now, kept from changing until the
 * caller's transaction ends: the writer sums by them, and closing one
 * (pg_stock_location_set_closed()) waits for the writers under way. Taken
 * before any row of product_stock or products is locked, in every
 * transaction, or a writer and a closing location could wait for each other.
 *
 * @return int[]|null null when the read failed
 */
function pg_stock_closed_hold()
{
    if (!pg_stock_closed_ready()) {
        return array();
    }

    // Every row is read, not only the closed ones: a location about to be
    // closed is one of the others.
    $result = db_q("SELECT id, closed_to_sale FROM stock_locations ORDER BY id LOCK IN SHARE MODE");

    if (!$result) {
        return null;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    return pg_stock_closed_ids($rows);
}

/**
 * Whether a change of this reason may lower the units at a location closed
 * to sale: a person correcting the shelf, a count, an import, a transfer or
 * a return put right (its units leave the shelf it had put them on).
 * Whatever sells or scans goods out, and a program over the API, may not.
 * Units may be added there for any reason. Pure.
 *
 * @param string $reason a key of pg_stock_reasons()
 * @return bool
 */
function pg_stock_reason_lowers_closed($reason)
{
    return in_array((string) $reason, array('panel', 'bulk_edit', 'import', 'count', 'transfer', 'return'), true);
}

/**
 * Whether the site keeps stock per location: at least one location exists.
 * Read once per request; pass true to read again after a location is added,
 * the kept rows of pg_stock_locations() too.
 *
 * @param bool $reset
 * @return bool
 */
function pg_stock_has_locations($reset = false)
{
    static $answer = null;

    if ($reset) {
        $answer = null;
        pg_stock_locations_forget();
    }

    if ($answer === null) {
        $answer = pg_stock_ready()
            && ((int) db_value("SELECT COUNT(*) FROM stock_locations") > 0);
    }

    return $answer;
}

/**
 * The reasons a move may carry. A move with another reason is refused, so
 * the history can be filtered by a fixed list.
 *
 * @return array
 */
function pg_stock_reasons()
{
    return array(
        'panel', 'bulk_edit', 'import', 'checkout', 'local_sale', 'cancel', 'return',
        'barcode', 'api', 'transfer', 'count', 'marketplace', 'erp', 'workspace',
        'supplier_feed',
    );
}

/**
 * A quantity as a whole number from 0 to PG_STOCK_QUANTITY_MAX, or null.
 * Accepts an int, or a numeric string or float with no fraction.
 *
 * @param mixed $value
 * @return int|null
 */
function pg_stock_clean_quantity($value)
{
    $number = pg_stock_whole_number($value);

    if (($number === null) || ($number < 0) || ($number > PG_STOCK_QUANTITY_MAX)) {
        return null;
    }

    return $number;
}

/**
 * A delta as a whole number from -PG_STOCK_QUANTITY_MAX to PG_STOCK_QUANTITY_MAX,
 * or null.
 *
 * @param mixed $value
 * @return int|null
 */
function pg_stock_clean_delta($value)
{
    $number = pg_stock_whole_number($value);

    if (($number === null) || (abs($number) > PG_STOCK_QUANTITY_MAX)) {
        return null;
    }

    return $number;
}

/**
 * A value as an int when it is a whole number, else null. Booleans, lists,
 * fractions and text are refused.
 *
 * @param mixed $value
 * @return int|null
 */
function pg_stock_whole_number($value)
{
    if (is_int($value)) {
        return $value;
    }

    if (is_float($value)) {
        return (is_finite($value) && (floor($value) == $value) && (abs($value) <= PHP_INT_MAX))
            ? (int) $value
            : null;
    }

    if (is_string($value) && (preg_match('/^\s*-?[0-9]{1,12}(\.0+)?\s*$/', $value) === 1)) {
        return (int) trim($value);
    }

    return null;
}

/**
 * Which location a write goes to, from the locations that exist.
 *
 * Returns 0 when the site has no locations (the writer then changes the
 * product's total itself), the id asked for when it exists, the default
 * location's id when none was asked for (0), and null when the id asked
 * for is not a location.
 *
 * @param array $locations rows with id and is_default (pg_stock_locations())
 * @param int   $location_id
 * @return int|null
 */
function pg_stock_resolve_location(array $locations, $location_id)
{
    if (!$locations) {
        return 0;
    }

    $location_id = (int) $location_id;

    if ($location_id === 0) {
        return pg_stock_pick_default($locations);
    }

    foreach ($locations as $location) {
        if ((int) $location['id'] === $location_id) {
            return $location_id;
        }
    }

    return null;
}

/**
 * The default location's id among the rows: the one marked default, else
 * the first enabled one, else the first; 0 when there are none. One closed
 * to sale is passed over: it is never the default.
 *
 * @param array $locations
 * @return int
 */
function pg_stock_pick_default(array $locations)
{
    foreach ($locations as $location) {
        if (((int) $location['is_default'] === 1) && !pg_stock_location_is_closed($location)) {
            return (int) $location['id'];
        }
    }

    foreach ($locations as $location) {
        if (pg_stock_location_sells($location)) {
            return (int) $location['id'];
        }
    }

    $first = reset($locations);

    return $first ? (int) $first['id'] : 0;
}

/**
 * What a change does to a product's rows, without writing: the model the
 * writer's statements follow.
 *
 * $rows is location id => quantity. A location with no row counts as 0.
 * A change that would leave the location below 0 is refused (nothing is
 * taken from another location); one that would pass PG_STOCK_QUANTITY_MAX
 * is refused too. The totals leave out the locations closed to sale.
 *
 * @param array $rows
 * @param int   $location_id
 * @param int   $delta
 * @param int[] $closed      ids of the locations closed to sale
 * @return array ok, error ('' | 'delta' | 'not_enough' | 'too_many'),
 *               rows, before / after (at the location), total_before, total
 */
function pg_stock_plan(array $rows, $location_id, $delta, array $closed = array())
{
    $location_id = (int) $location_id;
    $delta = pg_stock_clean_delta($delta);

    $total_before = (int) array_sum(array_diff_key($rows, array_flip($closed)));
    $counts = !in_array($location_id, $closed, true);
    $before = isset($rows[$location_id]) ? (int) $rows[$location_id] : 0;

    $result = array(
        'ok'           => false,
        'error'        => '',
        'rows'         => $rows,
        'before'       => $before,
        'after'        => $before,
        'total_before' => $total_before,
        'total'        => $total_before,
    );

    if ($delta === null) {
        $result['error'] = 'delta';
        return $result;
    }

    $after = $before + $delta;

    if ($after < 0) {
        $result['error'] = 'not_enough';
        return $result;
    }

    if (($after > PG_STOCK_QUANTITY_MAX) || ($counts && ($total_before + $delta > PG_STOCK_QUANTITY_MAX))) {
        $result['error'] = 'too_many';
        return $result;
    }

    $rows[$location_id] = $after;

    $result['ok'] = true;
    $result['rows'] = $rows;
    $result['after'] = $after;
    $result['total'] = $total_before + ($counts ? $delta : 0);

    return $result;
}

/**
 * The guarded statement that changes one row by $delta. A decrease only
 * matches while the row holds enough units, so two parallel writers can
 * never take the row below 0: the second one changes no row and is refused.
 *
 * @param int $product_id
 * @param int $location_id
 * @param int $delta
 * @param int $now
 * @return string
 */
function pg_stock_change_sql($product_id, $location_id, $delta, $now)
{
    $delta = (int) $delta;

    $where = "(product_id = '" . (int) $product_id . "') AND (location_id = '" . (int) $location_id . "')";

    if ($delta < 0) {
        return "UPDATE product_stock
            SET quantity = quantity - " . abs($delta) . ", updated_at = '" . (int) $now . "'
            WHERE " . $where . " AND (quantity >= " . abs($delta) . ")";
    }

    return "UPDATE product_stock
        SET quantity = quantity + " . $delta . ", updated_at = '" . (int) $now . "'
        WHERE " . $where . " AND (quantity <= " . (PG_STOCK_QUANTITY_MAX - $delta) . ")";
}

/**
 * The statement that writes the sum of a product's rows at the locations
 * open to sale into its total; for a list, each product's own sum.
 *
 * @param int|int[] $product_ids
 * @return string
 */
function pg_stock_sum_sql($product_ids)
{
    $open = pg_stock_closed_ready()
        ? " AND (location_id NOT IN (SELECT id FROM stock_locations WHERE closed_to_sale = '1'))"
        : '';

    $ids = array_map('intval', (array) $product_ids);
    $id = is_array($product_ids) ? 'products.id' : "'" . (int) $product_ids . "'";

    return "UPDATE products
        SET inventory_quantity = (
            SELECT COALESCE(SUM(quantity), 0) FROM product_stock WHERE product_id = " . $id . $open . ")
        WHERE id " . (is_array($product_ids) ? 'IN (' . ($ids ? implode(',', $ids) : '0') . ')' : '= ' . $id);
}

/**
 * The guarded statement that changes a product's total when the site has
 * no locations, the same shape as the inventory API's atomic decrement.
 *
 * @param int $product_id
 * @param int $delta
 * @return string
 */
function pg_stock_total_sql($product_id, $delta)
{
    $delta = (int) $delta;
    $where = "id = '" . (int) $product_id . "'";

    if ($delta < 0) {
        return "UPDATE products
            SET inventory_quantity = inventory_quantity - " . abs($delta) . "
            WHERE " . $where . " AND (inventory_quantity >= " . abs($delta) . ")";
    }

    return "UPDATE products
        SET inventory_quantity = inventory_quantity + " . $delta . "
        WHERE " . $where . " AND (inventory_quantity <= " . (PG_STOCK_QUANTITY_MAX - $delta) . ")";
}

/**
 * The locations, default first, then in their order. One closed to sale is
 * among them: pg_stock_location_sells() says where units may be sold from.
 *
 * Screens ask once a line, so the rows are kept for the request, for
 * PG_STOCK_LOCATIONS_KEEP_SECONDS at most: a job that runs for minutes goes
 * on seeing what others change. Whatever writes a location drops them with
 * pg_stock_locations_forget(). Quantities are never among them.
 *
 * @param bool $enabled_only
 * @param bool $fresh read them now, for a writer of stock
 * @return array rows with id, name, address, enabled, is_default,
 *               sort_order, closed_to_sale (0 before its column exists)
 */
function pg_stock_locations($enabled_only = false, $fresh = false)
{
    if (!pg_stock_ready()) {
        return array();
    }

    $kept = &pg_stock_locations_kept();
    $age = $kept ? (microtime(true) - $kept['read_at']) : 0;

    // A negative age is a clock that was set back.
    if (!$kept || $fresh || ($age < 0) || ($age >= PG_STOCK_LOCATIONS_KEEP_SECONDS)) {
        // Timed before the query: the rows age from its start.
        $read_at = microtime(true);
        $rows = db_items(
            "SELECT id, name, address, enabled, is_default, sort_order, "
                . (pg_stock_closed_ready() ? 'closed_to_sale' : '0 AS closed_to_sale') . "
            FROM stock_locations
            ORDER BY is_default DESC, sort_order, id");

        // No rows may be a read that failed, so that answer is not kept.
        $kept = $rows ? array('read_at' => $read_at, 'rows' => $rows) : null;
    } else {
        $rows = $kept['rows'];
    }

    if (!$enabled_only) {
        return $rows;
    }

    return array_values(array_filter($rows, function ($row) {
        return (int) $row['enabled'] === 1;
    }));
}

/**
 * Where pg_stock_locations() keeps its rows.
 *
 * @return array|null by reference: read_at, rows
 */
function &pg_stock_locations_kept()
{
    static $kept = null;

    return $kept;
}

/**
 * Drop the kept rows, so that the next pg_stock_locations() reads them.
 * Called after every write of stock_locations, or after the commit or the
 * rollback that ends it.
 *
 * @return void
 */
function pg_stock_locations_forget()
{
    $kept = &pg_stock_locations_kept();
    $kept = null;
}

/**
 * The default location's id, 0 when the site has no locations.
 *
 * @return int
 */
function pg_stock_default_location()
{
    if (!pg_stock_has_locations()) {
        return 0;
    }

    return pg_stock_pick_default(pg_stock_locations());
}

/**
 * A product's quantity per location, location id => quantity. Empty when
 * the site has no locations or the product has no rows.
 *
 * @param int $product_id
 * @return array
 */
function pg_stock_rows($product_id)
{
    if (!pg_stock_has_locations()) {
        return array();
    }

    $rows = array();

    foreach (db_items("SELECT location_id, quantity FROM product_stock WHERE product_id = '" . (int) $product_id . "'") as $row) {
        $rows[(int) $row['location_id']] = (int) $row['quantity'];
    }

    return $rows;
}

/**
 * Add a location. The first one becomes the default and gets one row per
 * tracked product, filled from the product's total (those rows carry no
 * move: the total does not change).
 *
 * @param string $name
 * @param string $address
 * @return array ok, id, error ('' | 'not_ready' | 'name' | 'write')
 */
function pg_stock_location_add($name, $address = '')
{
    if (!pg_stock_ready()) {
        return array('ok' => false, 'id' => 0, 'error' => 'not_ready');
    }

    $name = trim((string) $name);

    if (($name === '') || (mb_strlen($name) > PG_STOCK_NAME_LENGTH)) {
        return array('ok' => false, 'id' => 0, 'error' => 'name');
    }

    $now = time();
    $first = !pg_stock_has_locations(true);

    $order = (int) db_value("SELECT MAX(sort_order) FROM stock_locations") + 1;

    $saved = db_q(
        "INSERT INTO stock_locations (name, address, enabled, is_default, sort_order, created_at, updated_at)
        VALUES (?, ?, 1, ?, ?, ?, ?)",
        array($name, trim((string) $address), $first ? 1 : 0, min($order, 65535), $now, $now));

    if (!$saved) {
        return array('ok' => false, 'id' => 0, 'error' => 'write');
    }

    $id = (int) mysqli_insert_id(db::$con);

    if ($first) {
        // INSERT IGNORE keeps a row that is already there, so a second run
        // after a broken request fills only what is missing.
        db("INSERT IGNORE INTO product_stock (product_id, location_id, quantity, updated_at)
            SELECT id, '" . $id . "', inventory_quantity, '" . $now . "'
            FROM products
            WHERE inventory = '1'");
    }

    pg_stock_has_locations(true);

    return array('ok' => true, 'id' => $id, 'error' => '');
}

/**
 * Give a product that has no row yet one row at the default location,
 * filled from its total, so the sum rule holds before its first change.
 * A product whose tracking was switched on after the first location was
 * added is the case it serves.
 *
 * @param int $product_id
 * @param int $default_id
 * @return void
 */
function pg_stock_seed_product($product_id, $default_id)
{
    $product_id = (int) $product_id;

    if ((int) db_value("SELECT COUNT(*) FROM product_stock WHERE product_id = '" . $product_id . "'") > 0) {
        return;
    }

    db("INSERT IGNORE INTO product_stock (product_id, location_id, quantity, updated_at)
        SELECT id, '" . (int) $default_id . "', inventory_quantity, '" . time() . "'
        FROM products
        WHERE (id = '" . $product_id . "') AND (inventory = '1')");
}

/**
 * Bring products' rows in line with their tracking after a write that may
 * have switched it: a product that does not track stock has no rows (they
 * are deleted, no move: the total is unchanged), a tracked product with no
 * row gets its default row from its total, as the first location seeds
 * every product. Rerunnable; nothing without locations. Units at a location
 * closed to sale are not in the total that stays, so they are kept nowhere
 * any more: the screen says so (pg_stock_closed_forgotten_text()).
 *
 * @param int[] $product_ids
 * @return void
 */
function pg_stock_tracking_sync(array $product_ids)
{
    $ids = array();

    foreach ($product_ids as $product_id) {
        if ((int) $product_id > 0) {
            $ids[(int) $product_id] = (int) $product_id;
        }
    }

    if (!$ids || !pg_stock_has_locations()) {
        return;
    }

    $list = "'" . implode("', '", $ids) . "'";

    foreach (pg_stock_closed_ready() ? db_items("SELECT stock_locations.name, SUM(product_stock.quantity) AS units
        FROM product_stock
        INNER JOIN products ON products.id = product_stock.product_id
        INNER JOIN stock_locations ON stock_locations.id = product_stock.location_id
        WHERE (product_stock.product_id IN (" . $list . ")) AND (products.inventory <> '1')
            AND (stock_locations.closed_to_sale = '1') AND (product_stock.quantity > 0)
        GROUP BY stock_locations.id, stock_locations.name") : array() as $row) {
        pg_stock_closed_forgotten($row['name'], $row['units']);
    }

    db("DELETE product_stock FROM product_stock
        INNER JOIN products ON products.id = product_stock.product_id
        WHERE (product_stock.product_id IN (" . $list . ")) AND (products.inventory <> '1')");

    foreach (db_values("SELECT id FROM products WHERE (id IN (" . $list . ")) AND (inventory = '1')") as $product_id) {
        pg_stock_seed_product((int) $product_id, pg_stock_default_location());
    }
}

/**
 * The units at locations closed to sale that this request stopped keeping,
 * since their products no longer track stock. With a name they are added,
 * without one what was kept is answered and cleared.
 *
 * @param string|null $name
 * @param int         $units
 * @return array location name => units
 */
function pg_stock_closed_forgotten($name = null, $units = 0)
{
    static $kept = array();

    if ($name !== null) {
        $kept[(string) $name] = ($kept[(string) $name] ?? 0) + (int) $units;

        return $kept;
    }

    $answer = $kept;
    $kept = array();

    return $answer;
}

/**
 * The one sentence a save says about them, for all its products. Plain text.
 *
 * @return string '' when there are none
 */
function pg_stock_closed_forgotten_text()
{
    $places = array();

    foreach (pg_stock_closed_forgotten() as $name => $units) {
        $places[] = $name . ' (' . pg_format_number($units, 0) . ')';
    }

    if (!$places) {
        return '';
    }

    return lang(array('string' => 'Stock tracking was switched off, so the units at locations closed to sale are no longer kept: {var:1}.', 'vars' => array(implode(', ', $places))));
}

/**
 * Who a stock move is written for when its writer names nobody: the person
 * signed in, over the API the owner of the application, as in the audit trail
 * (pg_audit_actor()) and for a transfer. A shopper's own call through a shop
 * front is the shopper's, never the owner's; 0 for a guest or a job.
 *
 * @return int
 */
function pg_stock_moved_by()
{
    $buyer = function_exists('pg_buyer') ? pg_buyer() : array('named' => false);

    if (!empty($buyer['named'])) {
        return (int) $buyer['id'];
    }

    if (defined('USER_ID') && ((int) USER_ID > 0)) {
        return (int) USER_ID;
    }

    $app = (defined('PG_API_ENTRY') && function_exists('api_current_app')) ? api_current_app() : null;

    return is_array($app) ? (int) ($app['owner']['id'] ?? ($app['owner_user_id'] ?? 0)) : 0;
}

/**
 * Change a product's stock at one location by $delta: the guarded row
 * update, the move, then the sum into products.inventory_quantity, in one
 * transaction. Without locations the product's total is changed by the
 * same guarded shape and no move is written.
 *
 * Options: user_id (default pg_stock_moved_by()), note, transaction (false when the
 * caller holds one, as a transfer's two changes do), sells (the units go to
 * an order whatever the reason: none from a location closed to sale).
 *
 * @param int    $product_id
 * @param int    $location_id 0 = the default location
 * @param int    $delta
 * @param string $reason a key of pg_stock_reasons()
 * @param string $ref    what caused it (an order number, an API key id)
 * @param array  $options
 * A product that does not track inventory has no rows and is refused
 * ('untracked') while the site has locations. Units are not taken from a
 * location closed to sale by what sells them ('closed',
 * pg_stock_reason_lowers_closed()).
 *
 * @return array ok, error ('' | 'reason' | 'delta' | 'location' | 'product'
 *               | 'untracked' | 'closed' | 'not_enough' | 'too_many' | 'write'), location_id, before,
 *               after (at the location), total_before, total (both of the
 *               locations open to sale)
 */
function pg_stock_change($product_id, $location_id, $delta, $reason, $ref = '', array $options = array())
{
    $product_id = (int) $product_id;

    $refuse = function ($error, $location = 0) {
        return array('ok' => false, 'error' => $error, 'location_id' => $location,
            'before' => null, 'after' => null, 'total_before' => null, 'total' => null);
    };

    if (!in_array((string) $reason, pg_stock_reasons(), true)) {
        return $refuse('reason');
    }

    $delta = pg_stock_clean_delta($delta);

    if ($delta === null) {
        return $refuse('delta');
    }

    $product = db_item("SELECT id, inventory, inventory_quantity FROM products WHERE id = '" . $product_id . "'");

    if (!$product) {
        return $refuse('product');
    }

    if (!pg_stock_has_locations()) {
        return pg_stock_change_total($product_id, (int) $product['inventory_quantity'], $delta);
    }

    if ((int) $product['inventory'] !== 1) {
        return $refuse('untracked');
    }

    $locations = pg_stock_locations(false, true);
    $location_id = pg_stock_resolve_location($locations, $location_id);

    if (!$location_id) {
        return $refuse('location');
    }

    $own_transaction = !isset($options['transaction']) || ($options['transaction'] !== false);

    if ($own_transaction) {
        db("START TRANSACTION");
    }

    // Read again under the lock: a location closed since the list above was
    // read counts as closed.
    $closed = pg_stock_closed_hold();

    if (($closed === null) || (($delta < 0) && in_array($location_id, $closed, true) && (!empty($options['sells']) || !pg_stock_reason_lowers_closed($reason)))) {
        if ($own_transaction) {
            db("ROLLBACK");
        }

        return $refuse(($closed === null) ? 'write' : 'closed', $location_id);
    }

    pg_stock_seed_product($product_id, pg_stock_pick_default($locations));

    $rows = array();

    // FOR UPDATE holds the product's rows until the commit, so the total
    // written below is the sum of what this writer saw.
    foreach (db_items("SELECT location_id, quantity FROM product_stock WHERE product_id = '" . $product_id . "' FOR UPDATE") as $row) {
        $rows[(int) $row['location_id']] = (int) $row['quantity'];
    }

    $plan = pg_stock_plan($rows, $location_id, $delta, $closed);

    if (!$plan['ok']) {
        if ($own_transaction) {
            db("ROLLBACK");
        }

        return $refuse($plan['error'], $location_id);
    }

    $done = array(
        'ok'           => true,
        'error'        => '',
        'location_id'  => $location_id,
        'before'       => $plan['before'],
        'after'        => $plan['after'],
        'total_before' => $plan['total_before'],
        'total'        => $plan['total'],
    );

    // Nothing to change: no row touched, no move recorded.
    if ($delta === 0) {
        if ($own_transaction) {
            db("COMMIT");
        }

        return $done;
    }

    $now = time();

    if (!isset($rows[$location_id])) {
        db("INSERT IGNORE INTO product_stock (product_id, location_id, quantity, updated_at)
            VALUES ('" . $product_id . "', '" . $location_id . "', 0, '" . $now . "')");
    }

    $changed = db_q(pg_stock_change_sql($product_id, $location_id, $delta, $now));

    if (!$changed || (mysqli_affected_rows(db::$con) < 1)) {
        if ($own_transaction) {
            db("ROLLBACK");
        }

        return $refuse($changed ? 'not_enough' : 'write', $location_id);
    }

    $user_id = isset($options['user_id'])
        ? (int) $options['user_id']
        : pg_stock_moved_by();

    db_q(
        "INSERT INTO stock_moves (product_id, location_id, delta, quantity_after, reason, ref, note, user_id, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        array(
            $product_id,
            $location_id,
            $delta,
            $plan['after'],
            $reason,
            mb_substr((string) $ref, 0, PG_STOCK_REF_LENGTH),
            mb_substr(isset($options['note']) ? (string) $options['note'] : '', 0, PG_STOCK_NOTE_LENGTH),
            $user_id,
            $now,
        ));

    db(pg_stock_sum_sql($product_id));

    if ($own_transaction) {
        db("COMMIT");
    }

    return $done;
}

/**
 * Set a product's stock at one location to $quantity: the difference to
 * the row goes through pg_stock_change(), so it is guarded and recorded
 * like any change. Without locations the product's total is set.
 *
 * @param int    $product_id
 * @param int    $location_id 0 = the default location
 * @param int    $quantity
 * @param string $reason
 * @param string $ref
 * @param array  $options see pg_stock_change()
 * @return array see pg_stock_change(); error 'quantity' for a bad quantity
 */
function pg_stock_set($product_id, $location_id, $quantity, $reason, $ref = '', array $options = array())
{
    $quantity = pg_stock_clean_quantity($quantity);

    if ($quantity === null) {
        return array('ok' => false, 'error' => 'quantity', 'location_id' => 0,
            'before' => null, 'after' => null, 'total_before' => null, 'total' => null);
    }

    if (!pg_stock_has_locations()) {
        $current = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $product_id . "'");

        return pg_stock_change($product_id, 0, $quantity - $current, $reason, $ref, $options);
    }

    $locations = pg_stock_locations(false, true);
    $resolved = pg_stock_resolve_location($locations, $location_id);

    // A product with no row yet gets its default row first, so the
    // difference below is taken from what the writer will find.
    if ($resolved) {
        pg_stock_seed_product($product_id, pg_stock_pick_default($locations));
    }

    $current = $resolved
        ? (int) db_value("SELECT quantity FROM product_stock WHERE product_id = '" . (int) $product_id . "' AND location_id = '" . (int) $resolved . "'")
        : 0;

    // A parallel change between this read and the guarded update makes the
    // row land off $quantity by that change, never below 0.
    return pg_stock_change($product_id, $resolved ? $resolved : $location_id, $quantity - $current, $reason, $ref, $options);
}

/**
 * The writer's path for a site without locations: the total changed by the
 * guarded statement, no row and no move.
 *
 * @param int $product_id
 * @param int $before
 * @param int $delta
 * @return array see pg_stock_change()
 */
function pg_stock_change_total($product_id, $before, $delta)
{
    $plan = pg_stock_plan(array(0 => $before), 0, $delta);

    $result = array(
        'ok'           => false,
        'error'        => $plan['error'],
        'location_id'  => 0,
        'before'       => $before,
        'after'        => $before,
        'total_before' => $before,
        'total'        => $before,
    );

    if (!$plan['ok']) {
        return $result;
    }

    if ($delta !== 0) {
        $changed = db_q(pg_stock_total_sql($product_id, $delta));

        if (!$changed) {
            $result['error'] = 'write';
            return $result;
        }

        if (mysqli_affected_rows(db::$con) < 1) {
            $result['error'] = 'not_enough';
            return $result;
        }
    }

    // Read back: a parallel writer may have moved the total since $before
    // was read, and the guarded statement applied $delta to what it found.
    $after = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $product_id . "'");

    $result['ok'] = true;
    $result['before'] = $after - $delta;
    $result['after'] = $after;
    $result['total_before'] = $after - $delta;
    $result['total'] = $after;

    return $result;
}

/**
 * The locations an order of the web shop can take its units from: the
 * default, and every one a shipping method the public can choose names, a
 * delivery as well as a pickup. Only those that are on and open to sale. An
 * order uses one of them, so what the shop offers is the most one holds,
 * never a sum. Pure.
 *
 * @param array $locations pg_stock_locations()
 * @param array $named     location ids the public's shipping methods name
 * @return array rows of $locations, the default first; never empty while the
 *               site has locations
 */
function pg_stock_web_places_of(array $locations, array $named)
{
    $places = array();
    $default_id = pg_stock_pick_default($locations);
    $named = array_map('intval', $named);

    foreach ($locations as $location) {
        if ((int) $location['id'] === $default_id) {
            array_unshift($places, $location);
        } elseif (pg_stock_location_sells($location) && in_array((int) $location['id'], $named, true)) {
            $places[] = $location;
        }
    }

    return $places;
}

/**
 * pg_stock_web_places_of() as the site stands. The public's methods count,
 * whoever asks: on, not protected and within their dates. The weekday and
 * the cut-off time are not asked, or a figure built from the places would
 * change every day. A site where one location sells asks no methods. With
 * $protected the methods only the staff may choose count too: the places of
 * such a visitor's own page (pg_stock_web_asked()).
 *
 * @param array|null $locations pg_stock_locations(), when the caller has them
 * @param bool       $protected
 * @return array empty without locations
 */
function pg_stock_web_places($locations = null, $protected = false)
{
    if (!pg_stock_has_locations()) {
        return array();
    }

    $locations = ($locations === null) ? pg_stock_locations() : $locations;
    $named = (count(array_filter($locations, 'pg_stock_location_sells')) < 2) ? array() : db_values(
        "SELECT DISTINCT stock_location_id
        FROM shipping_methods
        WHERE (stock_location_id > 0)
            AND (status = 'enabled')" . ($protected ? '' : "
            AND (protected = '0')") . "
            AND (start_time <= NOW())
            AND (end_time >= NOW())");

    return pg_stock_web_places_of($locations, (array) $named);
}

/**
 * The places may be others than before: a stock location or a shipping
 * method was written. Works out again what is stored by them: the stock of
 * the bundles, and the pages kept in the page cache are made old. What the
 * channels and the API are told follows with the general job
 * (pg_stock_web_places_due()), once however many writes there were; so do the
 * back in stock notices, whose pass reads the figure itself. Nothing without
 * locations.
 *
 * @return void
 */
function pg_stock_web_places_changed()
{
    pg_stock_web_asked('', true);

    if (pg_stock_has_locations()) {
        pg_bundle_refresh_all();

        if (function_exists('pg_page_cache_mark_dirty')) {
            pg_page_cache_mark_dirty();
        }
    }
}
