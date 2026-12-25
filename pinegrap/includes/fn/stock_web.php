<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How many units of a product an order can take. With several stock
 * locations products.inventory_quantity is their sum, but an order takes its
 * units from one place, so what the shop offers is the most ONE of the places
 * an order can use holds, never the sum:
 *
 *   visitor  the page of this visitor: the default location and every one a
 *            shipping method this visitor may choose names
 *   public   what is built for nobody in particular (feeds, the API, notices,
 *            mails): the methods everybody may choose (pg_stock_web_places())
 *   channel  a marketplace's order, which takes its units from the default
 *            location alone (includes/api/outbound/orders.php)
 *
 * The figure is worded once, as an SQL expression over a products row
 * (pg_stock_web_sql()): a reader puts it in place of the column, in its
 * SELECT, its WHERE or its ORDER BY, and a list costs no query more. Where one
 * location holds the whole total the expression is the column itself.
 *
 * A bundle's column already is the public's figure (pg_bundle_stock_now());
 * it is worked out from the parts only for an asker with other places.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The config_text row that keeps the places the channels were last told by.
define('PG_STOCK_WEB_PLACES', 'stock_web_places');

/**
 * The locations whose units one order of the asker can take, or null when the
 * total is the answer: no locations, or one alone whose units it counts (one
 * turned off still counts in the total). Read once per request and asker.
 *
 * @param string $asker visitor, public or channel
 * @param bool   $reset forget what was read: a location or a method was written
 * @return array|null ids (int[]), default (int), stored (bool: the bundles'
 *                    column was counted by these places)
 */
function pg_stock_web_asked($asker = 'visitor', $reset = false)
{
    static $answers = array();

    if ($reset) {
        $answers = array();

        return null;
    }

    // Only a visitor who may choose the protected methods has other places
    // than the public. A refused file's request does not know them
    // (includes/file_access_ended.php).
    if (($asker === 'visitor') && (!defined('USER_LOGGED_IN') || !function_exists('get_protected_shipping_method_filter') || (get_protected_shipping_method_filter() !== ''))) {
        $asker = 'public';
    }

    if (!array_key_exists($asker, $answers)) {
        $locations = pg_stock_has_locations() ? pg_stock_locations() : array();
        $answers[$asker] = null;

        if (count($locations) - count(pg_stock_closed_ids($locations)) > 1) {
            $public = pg_stock_web_places($locations);
            $places = ($asker === 'public') ? $public : (($asker === 'channel')
                ? pg_stock_web_places_of($locations, array())
                : pg_stock_web_places($locations, true));

            $answers[$asker] = array(
                'ids'     => array_map('intval', array_column($places, 'id')),
                'default' => pg_stock_pick_default($locations),
                'stored'  => (array_column($places, 'id') === array_column($public, 'id')),
            );
        }
    }

    return $answers[$asker];
}

/**
 * The units one order can take, as an SQL expression over a products row, to
 * be named with AS where a caller reads it by the column's name.
 *
 * @param string $table the products table's name or alias in the query
 * @param string $asker visitor, public or channel
 * @return string
 */
function pg_stock_web_sql($table = 'products', $asker = 'visitor')
{
    $asked = pg_stock_web_asked($asker);

    return ($asked === null)
        ? preg_replace('/[^a-z0-9_]/i', '', (string) $table) . '.inventory_quantity'
        : pg_stock_web_sql_of($table, $asked, function_exists('pg_bundles_ready') && pg_bundles_ready());
}

/**
 * pg_stock_web_sql() for given places. A product without rows holds its total
 * at the default location, as pg_stock_available_at() counts it: MAX() over
 * no row is NULL, and the total stands in. Pure.
 *
 * @param string $table
 * @param array  $asked   pg_stock_web_asked()
 * @param bool   $bundles the bundle columns exist
 * @return string
 */
function pg_stock_web_sql_of($table, array $asked, $bundles)
{
    $table = preg_replace('/[^a-z0-9_]/i', '', (string) $table);
    $ids = array_map('intval', $asked['ids']);
    $units = "COALESCE((SELECT MAX(IF(web_stock.location_id IN (" . implode(',', $ids) . "), web_stock.quantity, 0))
        FROM product_stock AS web_stock WHERE web_stock.product_id = " . $table . ".id), " . $table . ".inventory_quantity)";

    if (!$bundles) {
        return $units;
    }

    $sets = array();

    foreach ($asked['stored'] ? array() : $ids as $id) {
        $part = "COALESCE((SELECT MAX(IF(web_stock.location_id = " . $id . ", web_stock.quantity, 0))
            FROM product_stock AS web_stock WHERE web_stock.product_id = web_part.id), " . (($id === (int) $asked['default']) ? 'web_part.inventory_quantity' : '0') . ")";

        $sets[] = "COALESCE((SELECT MIN(FLOOR(" . $part . " / GREATEST(1, web_items.quantity)))
            FROM product_bundle_items AS web_items
            INNER JOIN products AS web_part ON web_part.id = web_items.product_id
            WHERE (web_items.bundle_id = " . $table . ".id) AND (web_part.inventory = 1)), 0)";
    }

    $bundle = $sets ? ((count($sets) > 1) ? 'GREATEST(' . implode(', ', $sets) . ')' : $sets[0]) : $table . '.inventory_quantity';

    return "IF(" . $table . ".bundle = 1, " . $bundle . ", " . $units . ")";
}

/**
 * The units one order can take of some products, in one query.
 *
 * @param int[]  $product_ids
 * @param string $asker visitor, public or channel
 * @return array product id => units
 */
function pg_stock_web_quantities(array $product_ids, $asker = 'visitor')
{
    $ids = array_filter(array_unique(array_map('intval', $product_ids)));
    $quantities = array();

    if ($ids) {
        foreach ((array) db_items("SELECT products.id, " . pg_stock_web_sql('products', $asker) . " AS quantity
            FROM products WHERE products.id IN (" . implode(',', $ids) . ")") as $row) {
            $quantities[(int) $row['id']] = max(0, (int) $row['quantity']);
        }
    }

    return $quantities;
}

/**
 * One product's units for a reader that has its row already: the row's total
 * where that is the answer, without a query.
 *
 * @param array  $product row with id, inventory_quantity
 * @param string $asker   visitor, public or channel
 * @return int
 */
function pg_stock_web_row_quantity(array $product, $asker = 'visitor')
{
    $total = max(0, (int) ($product['inventory_quantity'] ?? 0));

    return (pg_stock_web_asked($asker) === null) ? $total : (pg_stock_web_quantities(array($product['id']), $asker)[(int) $product['id']] ?? $total);
}

/**
 * Units of a product went from one open location to another. The total is as
 * it was, so nothing is announced, but what one order can take may not be.
 *
 * @param int $product_id
 * @return void
 */
function pg_stock_web_moved($product_id)
{
    db("UPDATE products SET timestamp = UNIX_TIMESTAMP() WHERE id = '" . (int) $product_id . "' LIMIT 1");

    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    // The bundles that hold it first, then the queue.
    pg_marketplace_product_changed($product_id);
}

/**
 * The places as they are kept between two looks of the general job, and what
 * differs from the kept ones. Pure.
 *
 * @param string $kept    the config_text row, '' for none yet
 * @param int    $default the default location
 * @param int[]  $public  the ids of the public's places
 * @return array value (string to keep), changed (bool), locations (int[], those
 *               that joined or left; null when nothing was kept yet)
 */
function pg_stock_web_places_diff($kept, $default, array $public)
{
    $public = array_map('intval', $public);
    sort($public);
    $value = (int) $default . ':' . implode(',', $public);

    if ((string) $kept === $value) {
        return array('value' => $value, 'changed' => false, 'locations' => array());
    }

    if (!preg_match('/^(\d+):([\d,]*)$/', (string) $kept, $was)) {
        return array('value' => $value, 'changed' => true, 'locations' => null);
    }

    $before = array_map('intval', array_filter(explode(',', $was[2])));
    $moved = array_merge(array_diff($before, $public), array_diff($public, $before));

    if ((int) $was[1] !== (int) $default) {
        $moved[] = (int) $was[1];
        $moved[] = (int) $default;
    }

    return array('value' => $value, 'changed' => true, 'locations' => array_values(array_unique($moved)));
}

/**
 * The general job's look at the places: when they are others than last time,
 * the channels are sent the products kept there, a system that asks the API
 * for products changed since is given them, and the stored pages are made
 * old. Once after the update that counts by location, for every listed
 * product; then when a location or a shipping method was written, or a
 * method's start or end date passed, which no writer sees. Otherwise a few
 * small reads; a site where the total is the answer has none after the
 * locations'.
 *
 * @return bool whether they were others
 */
function pg_stock_web_places_due()
{
    $asked = pg_schema_has('config_text') ? pg_stock_web_asked('public') : null;

    if ($asked === null) {
        return false;
    }

    $diff = pg_stock_web_places_diff((string) db_value("SELECT value FROM config_text WHERE name = '" . PG_STOCK_WEB_PLACES . "'"), $asked['default'], $asked['ids']);

    if (!$diff['changed']) {
        return false;
    }

    // Kept first: a run broken off below is not repeated on every tick.
    pg_config_text_save(PG_STOCK_WEB_PLACES, $diff['value']);

    if ($diff['locations']) {
        db("UPDATE products SET timestamp = UNIX_TIMESTAMP()
            WHERE id IN (SELECT product_id FROM product_stock WHERE (location_id IN (" . implode(',', $diff['locations']) . ")) AND (quantity > 0))");
    }

    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    $connectors = PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php';

    if (is_file($connectors) && ($diff['locations'] !== array())) {
        require_once($connectors);
        mp_enqueue_at_locations($diff['locations']);
    }

    return true;
}

/**
 * Whether a change of a product's stock at one location may have moved what
 * the pages say while the total did not reach or leave zero: the location ran
 * out, or was empty before. Pure.
 *
 * @param int|null   $before   the total before
 * @param int        $after    the total after
 * @param array|null $location the changed location, quantity: what is left there
 * @return bool
 */
function pg_stock_web_place_flips($before, $after, $location)
{
    if (($before === null) || !is_array($location) || !isset($location['quantity'])) {
        return false;
    }

    $left = (int) $location['quantity'];

    return ($left <= 0) !== ($left - ((int) $after - (int) $before) <= 0);
}

/**
 * Units of a product that lie where no order of the web shop can take them:
 * on and open to sale, but the default is another location and no shipping
 * method names it. Pure.
 *
 * @param array $locations pg_stock_locations()
 * @param array $places    pg_stock_web_places()
 * @param array $rows      location id => units (pg_stock_rows())
 * @return array rows: location (its row), units
 */
function pg_stock_web_unsold(array $locations, array $places, array $rows)
{
    $sold = array_map('intval', array_column($places, 'id'));
    $unsold = array();

    foreach ($locations as $location) {
        $units = (int) ($rows[(int) $location['id']] ?? 0);

        if (($units > 0) && pg_stock_location_sells($location) && !in_array((int) $location['id'], $sold, true)) {
            $unsold[] = array('location' => $location, 'units' => $units);
        }
    }

    return $unsold;
}

/**
 * The line of pg_stock_web_unsold() for a product's stock by location, in the
 * words the Bundle card uses for whole sets (pg_bundle_parts_apart_note()).
 *
 * @param array $rows location id => units (pg_stock_rows())
 * @return string HTML, '' when the shop sells from every location with units
 */
function pg_stock_web_unsold_note(array $rows)
{
    $locations = $rows ? pg_stock_locations() : array();
    $lines = array();

    foreach ($locations ? pg_stock_web_unsold($locations, pg_stock_web_places($locations), $rows) : array() as $unsold) {
        $lines[] = lang(array(
            'string' => ($unsold['units'] === 1)
                ? '{var:1} unit lies at {var:2}, which no shipping method sells from.'
                : '{var:1} units lie at {var:2}, which no shipping method sells from.',
            'vars' => array(pg_format_number($unsold['units'], 0), h($unsold['location']['name']))));
    }

    return $lines ? '<div class="alert theme-info" role="status">' . implode('<br>', $lines) . '</div>' : '';
}
