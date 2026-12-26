<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Closing a stock location to sale and opening it again
 * (stock_locations.closed_to_sale). A closed location holds goods that are
 * not for sale: damaged ones, a repair shelf, returns to a supplier. Its
 * units stay in the books and out of the product's total
 * (pg_stock_sum_sql()), so the catalogue, the cart and the marketplaces
 * never offer them.
 *
 * One writer, pg_stock_location_set_closed(), for the settings card, the
 * API and any later screen. It changes the mark and recounts the totals of
 * the products kept there in one transaction, in batches: a run that stops
 * half way leaves the mark and every total as they were. The stock writer
 * holds the same rows (pg_stock_closed_hold()), so an order under way is
 * counted before the location closes, and one that comes later finds it
 * closed.
 *
 * The products whose total changed are announced after the commit, each as
 * a stock change is (pg_product_stock_changed()). Where the announcing got
 * to is kept in config_text, written in the transaction, so what a request
 * has no time for, or loses, the general job goes on with.
 *
 * Loaded by its callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Products recounted by one statement. */
define('PG_STOCK_CLOSED_BATCH', 1000);

/** Seconds a request announces for before it leaves the rest to the job. */
define('PG_STOCK_CLOSED_ANNOUNCE_SECONDS', 8);

/** The config_text row of a location still being announced: this and its id. */
define('PG_STOCK_CLOSED_ANNOUNCE', 'stock_closed_announce_');

/**
 * The shipping methods customers collect at each location with, whether they
 * are on or not: one that is off may be turned on again.
 *
 * @return array location id => list of method names
 */
function pg_stock_location_methods()
{
    $methods = array();

    if (!pg_stock_has_locations()) {
        return $methods;
    }

    foreach (db_items("SELECT name, stock_location_id FROM shipping_methods WHERE stock_location_id > 0 ORDER BY name, id") as $row) {
        $methods[(int) $row['stock_location_id']][] = (string) $row['name'];
    }

    return $methods;
}

/**
 * Why a location cannot be closed to sale: it is the default one, or a
 * shipping method lets customers collect there. Pure.
 *
 * @param int   $id
 * @param int   $default_id the default location (after the save)
 * @param array $methods    pg_stock_location_methods()
 * @return string '' when it can, 'default' or 'method'
 */
function pg_stock_close_refusal($id, $default_id, array $methods)
{
    if ((int) $id === (int) $default_id) {
        return 'default';
    }

    return empty($methods[(int) $id]) ? '' : 'method';
}

/**
 * The sentence of a refusal. Plain text.
 *
 * @param string   $error   pg_stock_location_set_closed()'s error
 * @param string   $name    the location
 * @param string[] $methods the shipping methods that stand in the way
 * @return string
 */
function pg_stock_close_refusal_text($error, $name, array $methods = array())
{
    switch ($error) {
        case 'default':
            return lang(array('string' => '{var:1} is the default location, so it cannot be closed to sale. Make another location the default first.', 'vars' => array($name)));
        case 'method':
            $shown = implode(', ', array_slice($methods, 0, 5));

            if (count($methods) > 5) {
                $shown = lang(array('string' => '{var:1} and {var:2} more', 'vars' => array($shown, count($methods) - 5)));
            }

            return lang(array('string' => 'Customers pick up their orders at {var:1}, so it cannot be closed to sale. Choose another pickup location in these shipping methods first: {var:2}.', 'vars' => array($name, $shown)));
        case 'location':
            return lang('Choose a location from the list.');
        case 'not_ready':
            return lang('The database has not been upgraded yet. Run the software update first.');
    }

    return lang(array('string' => '{var:1} could not be changed and is as it was. Try again.', 'vars' => array($name)));
}

/**
 * The conditions of a product_stock row, joined to its product, whose units
 * count in the product's total: a tracked product that is no bundle (a
 * bundle's total is worked out from its parts).
 *
 * @return string conditions, each with its leading AND
 */
function pg_stock_closed_counted_sql()
{
    return " AND (product_stock.quantity > 0) AND (products.inventory = '1')"
        . (pg_bundles_ready() ? " AND (products.bundle <> '1')" : '');
}

/**
 * Write the totals of products again from their rows, and the sold-out mark
 * that follows from each.
 *
 * @param int[] $product_ids
 * @return bool
 */
function pg_stock_recount(array $product_ids)
{
    if (!$product_ids) {
        return true;
    }

    return db_q(pg_stock_sum_sql($product_ids))
        && db_q("UPDATE products SET " . pg_stock_out_flag_sql('inventory_quantity') . "
            WHERE (id IN (" . implode(',', array_map('intval', $product_ids)) . ")) AND (inventory = '1')");
}

/**
 * Close a location to sale, or open it. Nothing moves and no stock move is
 * written: the units stay where they are and only what the totals count
 * changes. Announces the products afterwards, for
 * PG_STOCK_CLOSED_ANNOUNCE_SECONDS at most; the general job does the rest.
 *
 * @param int    $location_id
 * @param bool   $closed
 * @param string $source      who changed it, for the announcement: panel, api
 * @return array ok, error ('' | 'not_ready' | 'location' | 'default'
 *               | 'method' | 'write'), changed (bool), products (whose total
 *               was counted again), methods (names, with 'method')
 */
function pg_stock_location_set_closed($location_id, $closed, $source = 'panel')
{
    $location_id = (int) $location_id;
    $closed = (bool) $closed;
    $answer = array('ok' => false, 'error' => '', 'changed' => false, 'products' => 0, 'methods' => array());

    if (!pg_stock_closed_ready()) {
        return array('error' => 'not_ready') + $answer;
    }

    db("START TRANSACTION");

    // Every writer of a stock row holds these rows until it commits
    // (pg_stock_closed_hold()): this waits for those under way, and the next
    // ones wait for the commit below.
    $result = db_q("SELECT id, enabled, is_default, closed_to_sale FROM stock_locations ORDER BY id FOR UPDATE");
    $locations = array();

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $locations[(int) $row['id']] = $row;
    }

    $methods = $closed ? pg_stock_location_methods() : array();
    $error = '';

    if (!$result) {
        $error = 'write';
    } elseif (!isset($locations[$location_id])) {
        $error = 'location';
    } elseif ($closed) {
        $error = pg_stock_close_refusal($location_id, pg_stock_pick_default(array_values($locations)), $methods);
    }

    if (($error !== '') || (pg_stock_location_is_closed($locations[$location_id]) === $closed)) {
        db("ROLLBACK");

        return array('ok' => ($error === ''), 'error' => $error, 'methods' => ($error === 'method') ? $methods[$location_id] : array()) + $answer;
    }

    $written = (bool) db_q("UPDATE stock_locations SET closed_to_sale = ?, updated_at = ? WHERE id = ?", array($closed ? 1 : 0, time(), $location_id));
    $held = db_values(
        "SELECT product_stock.product_id
        FROM product_stock
        INNER JOIN products ON products.id = product_stock.product_id
        WHERE (product_stock.location_id = '" . $location_id . "')" . pg_stock_closed_counted_sql() . "
        ORDER BY product_stock.product_id");

    foreach (array_chunk($held, PG_STOCK_CLOSED_BATCH) as $batch) {
        $written = $written && pg_stock_recount($batch);
    }

    if ($written && $held) {
        $written = pg_config_text_save(PG_STOCK_CLOSED_ANNOUNCE . $location_id, pg_stock_closed_announce_value($source, $closed, 0));
    }

    $written = $written && db_q("COMMIT");

    if (!$written) {
        db("ROLLBACK");
    }

    pg_stock_locations_forget();

    if (!$written) {
        // A products table still on MyISAM keeps what was counted through
        // the rollback, so it is counted again with the mark as it was.
        foreach (array_chunk($held, PG_STOCK_CLOSED_BATCH) as $batch) {
            pg_stock_recount($batch);
        }

        return array('error' => 'write') + $answer;
    }

    // What an order can take is asked again below, with the location as it is now.
    pg_stock_web_asked('', true);

    if ($held) {
        if (function_exists('pg_page_cache_mark_dirty')) {
            pg_page_cache_mark_dirty();
        }

        if (!$closed) {
            pg_stock_closed_serve_waiting($held);
        }

        pg_stock_closed_refresh_bundles($location_id);
        pg_stock_closed_announce($location_id, PG_STOCK_CLOSED_ANNOUNCE_SECONDS);
    }

    return array('ok' => true, 'changed' => true, 'products' => count($held)) + $answer;
}

/**
 * A location was opened: its units came in as goods do, so the orders that
 * already wait take theirs before anything is announced as on sale.
 *
 * @param int[] $product_ids the products kept there
 * @return void
 */
function pg_stock_closed_serve_waiting(array $product_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

    foreach (array_chunk($product_ids, PG_STOCK_CLOSED_BATCH) as $batch) {
        $lines = pg_stock_waiting_lines($batch);

        foreach (array_unique(array_column($lines ? $lines : array(), 'product_id')) as $product_id) {
            pg_stock_waiting_serve((int) $product_id, false);
        }
    }
}

/**
 * Work the bundles with a part at the location out again at once: their
 * stock is a stored figure, which would offer the closed units until the
 * part itself is announced.
 *
 * @param int $location_id
 * @return void
 */
function pg_stock_closed_refresh_bundles($location_id)
{
    if (!pg_bundles_ready()) {
        return;
    }

    pg_bundle_refresh_many(db_values(
        "SELECT DISTINCT product_bundle_items.bundle_id
        FROM product_bundle_items
        INNER JOIN product_stock ON product_stock.product_id = product_bundle_items.product_id
        WHERE (product_stock.location_id = '" . (int) $location_id . "') AND (product_stock.quantity > 0)"));
}

/**
 * Where the announcing of a location stands, as kept in config_text. Pure.
 *
 * @param string $source
 * @param bool   $closed the location was closed (its units left the totals)
 * @param int    $after  the last product announced
 * @return string
 */
function pg_stock_closed_announce_value($source, $closed, $after)
{
    return (string) $source . ':' . ($closed ? 'closed' : 'open') . ':' . (int) $after;
}

/**
 * pg_stock_closed_announce_value() read back. Pure.
 *
 * @param mixed $value
 * @return array|null source, closed, after
 */
function pg_stock_closed_announce_read($value)
{
    if (preg_match('/^([a-z_]{1,32}):(closed|open):(\d{1,10})$/', (string) $value, $match) !== 1) {
        return null;
    }

    return array('source' => $match[1], 'closed' => ($match[2] === 'closed'), 'after' => (int) $match[3]);
}

/**
 * A product's total before the location was closed or opened, from its
 * total now and the units it has there. Pure.
 *
 * @param int  $total
 * @param int  $units
 * @param bool $closed
 * @return int
 */
function pg_stock_closed_total_before($total, $units, $closed)
{
    return $closed ? (int) $total + (int) $units : max(0, (int) $total - (int) $units);
}

/**
 * Announce the products of a location that was closed or opened, from where
 * the last run stopped, until they are done or the time is up. The place is
 * kept after each product, so a run that ends without a word repeats one
 * product at most. A location changed again meanwhile starts over with its
 * new state.
 *
 * @param int $location_id
 * @param int $seconds
 * @return bool whether it is done
 */
function pg_stock_closed_announce($location_id, $seconds)
{
    $location_id = (int) $location_id;
    $name = PG_STOCK_CLOSED_ANNOUNCE . $location_id;
    $lock = "CONCAT('pg_stock_closed_', MD5(DATABASE()), '_" . $location_id . "')";

    // One run at a time: the job starts on the row the request just wrote.
    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 0)") !== 1) {
        return false;
    }

    $until = microtime(true) + max(1, (int) $seconds);
    $done = false;

    try {
        while (!$done) {
            $value = (string) db_value("SELECT value FROM config_text WHERE name = '" . e($name) . "'");
            $at = pg_stock_closed_announce_read($value);
            $rows = !$at ? array() : db_items(
                "SELECT product_stock.product_id, product_stock.quantity, products.inventory_quantity
                FROM product_stock
                INNER JOIN products ON products.id = product_stock.product_id
                WHERE (product_stock.location_id = '" . $location_id . "') AND (product_stock.product_id > '" . $at['after'] . "')"
                    . pg_stock_closed_counted_sql() . pg_catalog_bin_live_sql('products') . "
                ORDER BY product_stock.product_id
                LIMIT 200");

            if (!$rows) {
                db_q("DELETE FROM config_text WHERE (name = ?) AND (value = ?)", array($name, $value));
                $done = ($value === '') || (mysqli_affected_rows(db::$con) > 0);
                continue;
            }

            foreach ($rows as $row) {
                $before = pg_stock_closed_total_before($row['inventory_quantity'], $row['quantity'], $at['closed']);

                // Waiting orders the opening request did not get to.
                if (!$at['closed']) {
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');
                    pg_stock_give_waiting((int) $row['product_id'], $before);
                }

                pg_product_stock_changed((int) $row['product_id'], $before, null, $at['source'],
                    array('id' => $location_id, 'name' => pg_stock_location_name($location_id), 'quantity' => (int) $row['quantity']));

                $next = pg_stock_closed_announce_value($at['source'], $at['closed'], (int) $row['product_id']);
                db_q("UPDATE config_text SET value = ? WHERE (name = ?) AND (value = ?)", array($next, $name, $value));

                // Closed or opened again meanwhile: from its start.
                if (mysqli_affected_rows(db::$con) < 1) {
                    break;
                }

                $value = $next;

                if (microtime(true) >= $until) {
                    return false;
                }
            }
        }
    } finally {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }

    return $done;
}

/**
 * The general job's pass: the locations a request did not finish
 * announcing.
 *
 * @param int $seconds
 * @return void
 */
function pg_stock_closed_announce_waiting($seconds)
{
    if (!pg_stock_closed_ready() || !pg_schema_has('config_text')) {
        return;
    }

    $until = microtime(true) + max(1, (int) $seconds);

    foreach (db_values("SELECT name FROM config_text WHERE name LIKE '" . e(escape_like(PG_STOCK_CLOSED_ANNOUNCE)) . "%'") as $name) {
        $left = (int) floor($until - microtime(true));

        if ($left < 1) {
            return;
        }

        pg_stock_closed_announce((int) substr($name, strlen(PG_STOCK_CLOSED_ANNOUNCE)), $left);
    }
}
