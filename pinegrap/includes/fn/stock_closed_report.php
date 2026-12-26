<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The units kept at stock locations closed to sale
 * (stock_locations.closed_to_sale), for the reports. products.
 * inventory_quantity leaves them out (pg_stock_sum_sql()), so a figure of
 * what the stock is worth adds them from here and shows them apart, and a
 * figure of what can be sold or must be ordered says how many it left out.
 *
 * On a site without a closed location everything here answers empty and no
 * stock row is read.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_locations_closed.php');

/**
 * The rows of tracked products at the closed locations, as FROM and WHERE;
 * '' on a site that keeps none.
 *
 * @param array $locations pg_stock_locations()
 * @return string
 */
function pg_stock_closed_from_sql(array $locations)
{
    $closed = pg_stock_closed_ids($locations);

    return !$closed ? '' : " FROM product_stock
        INNER JOIN products ON products.id = product_stock.product_id
        WHERE (product_stock.location_id IN (" . implode(',', $closed) . "))" . pg_stock_closed_counted_sql();
}

/**
 * The units of each product at the locations closed to sale.
 *
 * @param int[]|null $product_ids these products, null for every one
 * @return array product id => units, only the products that have some
 */
function pg_stock_closed_units($product_ids = null)
{
    $from = pg_stock_has_locations() ? pg_stock_closed_from_sql(pg_stock_locations()) : '';

    if (($from === '') || ($product_ids === array())) {
        return array();
    }

    $units = array();

    foreach ((array) db_items("SELECT product_stock.product_id, SUM(product_stock.quantity) AS units" . $from
        . (($product_ids === null) ? '' : " AND (product_stock.product_id IN (" . implode(',', array_map('intval', $product_ids)) . "))") . "
        GROUP BY product_stock.product_id") as $row) {
        $units[(int) $row['product_id']] = (int) $row['units'];
    }

    return $units;
}

/**
 * The closed units inside another query: of every product that has some, to
 * be joined, or of the product a column names.
 *
 * @param string $from       pg_stock_closed_from_sql(), not ''
 * @param string $product_id the product's id column in the query around it,
 *                           '' for every product
 * @return string a subquery in brackets: product_id and units, or the units
 */
function pg_stock_closed_units_sql($from, $product_id = '')
{
    return ($product_id === '')
        ? '(SELECT product_stock.product_id, SUM(product_stock.quantity) AS units' . $from . ' GROUP BY product_stock.product_id)'
        : '(SELECT COALESCE(SUM(product_stock.quantity), 0)' . $from . ' AND product_stock.product_id = ' . $product_id . ')';
}

/**
 * What all the locations closed to sale hold: the units, and their value at
 * the products' current price (a product whose count is a supplier's has none,
 * as on the stock screen). The Recycle Bin is left out.
 *
 * @return array pieces, value (minor units)
 */
function pg_stock_closed_sum()
{
    static $sum = null;

    if ($sum === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_supplier_held.php');
        $from = pg_stock_has_locations() ? pg_stock_closed_from_sql(pg_stock_locations()) : '';
        $row = ($from === '') ? null : db_item("SELECT SUM(product_stock.quantity) AS pieces, SUM(CASE WHEN " . pg_stock_supplier_held_where() . " THEN 0 ELSE products.price * product_stock.quantity END) AS value"
            . $from . pg_catalog_bin_live_sql('products'));
        $sum = array('pieces' => (int) ($row['pieces'] ?? 0), 'value' => (int) round((float) ($row['value'] ?? 0)));
    }

    return $sum;
}

/**
 * Give each row its product's units at the closed locations, as
 * closed_quantity. One read for all of them.
 *
 * @param array  $rows
 * @param string $key  the column holding the product's id
 * @return array
 */
function pg_stock_closed_attach(array $rows, $key = 'product_id')
{
    // Past some hundred products the whole list is the shorter read.
    $units = pg_stock_closed_units((count($rows) > 500) ? null : array_column($rows, $key));

    foreach ($rows as $index => $row) {
        $rows[$index]['closed_quantity'] = $units[(int) $row[$key]] ?? 0;
    }

    return $rows;
}

/**
 * The line a figure of what can be sold or must be ordered carries about the
 * units it leaves out. Plain text, '' when there are none.
 *
 * @param int $units
 * @return string
 */
function pg_stock_closed_note($units)
{
    return ((int) $units <= 0) ? '' : lang(array(
        'string' => '{var:1} unit{suffix:1} at a stock location closed to sale, not counted here.',
        'vars' => array(pg_format_number((int) $units, 0)),
        'suffix' => ((int) $units === 1) ? '' : 's'));
}

/**
 * The parts of a value of the stock, for the line under it. Plain text, ''
 * when nothing lies closed: the value is then all for sale.
 *
 * @param string $sale   the value of the units for sale, as text
 * @param string $closed the value of the closed ones, as text
 * @param int    $units  the closed units
 * @return string
 */
function pg_stock_closed_split_text($sale, $closed, $units)
{
    return ((int) $units <= 0) ? '' : lang(array('string' => 'For sale {var:1}, closed to sale {var:2}', 'vars' => array($sale, $closed)));
}
