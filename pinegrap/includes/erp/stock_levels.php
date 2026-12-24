<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - minimum stock levels.
 *
 * A product that tracks stock can be given a minimum (erp_stock_minimums,
 * 4.99): the lowest count it should have before it is bought again. A product
 * at or below its minimum is "low"; the stock screen and the ERP dashboard
 * list them, and the daily ERP notice can announce them.
 *
 * The count is the catalogue's own (products.inventory_quantity), the one the
 * store sells from; the ERP reads it and never writes it here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

if (!defined('ERP_STOCK_MINIMUM_MAX')) {
    define('ERP_STOCK_MINIMUM_MAX', 1000000);
}

/**
 * Whether the 4.99 table is there.
 *
 * @return bool
 */
function erp_stock_minimums_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_stock_minimums', 'min_quantity');
    }

    return $ready;
}

/**
 * The products that track stock, with their minimum.
 *
 * @param array $filters  search (string), show ('all' | 'set' | 'low': on sale only), limit
 * @return array
 */
function erp_stock_minimum_rows($filters = array())
{
    if (!erp_stock_minimums_ready()) {
        return array();
    }

    // A product in the catalogue's Recycle Bin was deleted by the operator:
    // it is not offered here, as no other catalogue list offers it.
    $where = array("p.inventory = '1'" . pg_catalog_bin_live_sql('p'));
    $search = trim((string) ($filters['search'] ?? ''));

    if ($search !== '') {
        $like = "'%" . escape(addcslashes($search, '%_\\')) . "%'";
        $where[] = "(p.name LIKE " . $like . " OR p.short_description LIKE " . $like . ")";
    }

    $show = (string) ($filters['show'] ?? 'all');

    if ($show === 'set') {
        $where[] = "m.min_quantity > 0";
    } elseif ($show === 'low') {
        // The same products erp_stock_low_count() counts.
        $where[] = erp_stock_low_sql();
    }

    $limit = max(1, min(2000, (int) ($filters['limit'] ?? 500)));

    return (array) db_items("SELECT p.id AS product_id, p.name AS product_sku, p.short_description AS product_name,
            p.inventory_quantity, p.enabled, COALESCE(m.min_quantity, 0) AS min_quantity
        FROM products p
        LEFT JOIN erp_stock_minimums m ON m.product_id = p.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY COALESCE(NULLIF(p.short_description, ''), p.name) ASC, p.id ASC
        LIMIT " . $limit);
}

/**
 * Save minimums as typed: a whole number sets it, empty or 0 clears it.
 * Only products that track stock take one.
 *
 * @param array $values   product_id => string
 * @param int   $user_id
 * @return array ['success' => bool, 'error' => string, 'changed' => int]
 */
function erp_stock_minimums_save($values, $user_id = 0)
{
    if (!erp_stock_minimums_ready()) {
        return array('success' => false, 'error' => lang('Minimum stock comes with the software update; run the update to use it.'), 'changed' => 0);
    }

    $ids = array();
    foreach ((array) $values as $product_id => $value) {
        if ((int) $product_id > 0) {
            $ids[] = (int) $product_id;
        }
    }

    if (empty($ids)) {
        return array('success' => true, 'error' => '', 'changed' => 0);
    }

    $tracked = array();
    foreach ((array) db_items("SELECT p.id, COALESCE(m.min_quantity, 0) AS min_quantity
        FROM products p LEFT JOIN erp_stock_minimums m ON m.product_id = p.id
        WHERE p.inventory = '1' AND p.id IN (" . implode(',', $ids) . ")") as $row) {
        $tracked[(int) $row['id']] = (int) $row['min_quantity'];
    }

    $changed = 0;

    foreach ((array) $values as $product_id => $value) {
        $product_id = (int) $product_id;

        if (!isset($tracked[$product_id])) {
            continue;
        }

        $value = trim((string) $value);

        if (($value !== '') && (preg_match('/^[0-9]{1,7}$/', $value) !== 1)) {
            return array('success' => false, 'error' => lang('A minimum is a whole number of pieces, or empty for none.'), 'changed' => $changed);
        }

        $minimum = min(ERP_STOCK_MINIMUM_MAX, (int) $value);

        if ($minimum === $tracked[$product_id]) {
            continue;
        }

        if ($minimum <= 0) {
            db("DELETE FROM erp_stock_minimums WHERE product_id = '" . $product_id . "'");
        } else {
            db("INSERT INTO erp_stock_minimums (product_id, min_quantity, updated_by, updated_at)
                VALUES ('" . $product_id . "', '" . $minimum . "', '" . (int) $user_id . "', '" . time() . "')
                ON DUPLICATE KEY UPDATE min_quantity = VALUES(min_quantity), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)");
        }

        $changed++;
    }

    return array('success' => true, 'error' => '', 'changed' => $changed);
}

/**
 * What a new purchase order asks for of the products that are already on
 * another one: what each needs to get back to its minimum, less what is
 * still to come, and at least one, as an order line holds no less. Pure.
 *
 * @param array $rows  products rows: id, min_quantity, inventory, inventory_quantity
 * @param array $open  product id => units still to come (erp_stock_plan_open_quantities())
 * @return array<int,int>  only the products with units to come
 */
function erp_stock_minimum_order_quantities(array $rows, array $open)
{
    $quantities = array();

    foreach ($rows as $row) {
        $coming = (float) ($open[(int) $row['id']] ?? 0);

        if ($coming > 0) {
            $current = ((int) $row['inventory'] === 1) ? (int) $row['inventory_quantity'] : 0;
            $quantities[(int) $row['id']] = erp_purchase_order_suggested_quantity((int) $row['min_quantity'], $current + $coming);
        }
    }

    return $quantities;
}

/**
 * The same, for the products picked on the Minimum stock screen: reads what
 * every open, sent and partly received purchase order still waits for.
 *
 * @param int[] $product_ids  erp_purchase_order_product_ids()
 * @return array<int,int>
 */
function erp_stock_minimum_on_order(array $product_ids)
{
    if (empty($product_ids) || !erp_stock_minimums_ready() || !erp_purchase_orders_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php');

    $progress = array();

    foreach ((array) db_items(erp_stock_plan_open_orders_sql()) as $order) {
        $progress[] = erp_purchase_order_order_progress($order);
    }

    $open = array_intersect_key(erp_stock_plan_open_quantities($progress), array_flip(array_map('intval', $product_ids)));

    if (empty($open)) {
        return array();
    }

    return erp_stock_minimum_order_quantities((array) db_items("SELECT p.id, p.inventory, p.inventory_quantity,
            COALESCE(m.min_quantity, 0) AS min_quantity
        FROM products p
        LEFT JOIN erp_stock_minimums m ON m.product_id = p.id
        WHERE p.id IN (" . implode(',', array_keys($open)) . ")"), $open);
}

/**
 * The minimum stock list's column that changes in place
 * (pg_list_edit_table()): the minimum, empty for none.
 *
 * @return array field => definition
 */
function erp_stock_minimum_edit_columns()
{
    return array(
        'min_quantity' => array('type' => 'integer', 'label' => lang('Minimum'), 'min' => 0, 'max' => ERP_STOCK_MINIMUM_MAX, 'empty' => true),
    );
}

/**
 * Whether a product is low: on sale, with a minimum set and its count at or
 * under it. A product off sale is not bought again, so it is never low. The
 * one rule of the Minimum stock screen and the ERP API; erp_stock_low_sql()
 * is its SQL twin and changes with it.
 *
 * @param array $row inventory_quantity, min_quantity and enabled of a product
 *                   (a row without enabled counts as on sale)
 * @return bool
 */
function erp_stock_level_low($row)
{
    $quantity = (int) $row['inventory_quantity'];
    $minimum = (int) $row['min_quantity'];
    $on_sale = !isset($row['enabled']) || ((string) $row['enabled'] === '1');

    return $on_sale && ($minimum > 0) && ($quantity <= $minimum);
}

/**
 * erp_stock_level_low() as a WHERE condition, for a query that reads products
 * as p and LEFT JOINs erp_stock_minimums as m.
 *
 * @return string
 */
function erp_stock_low_sql()
{
    return "m.min_quantity > 0 AND p.enabled = '1' AND p.inventory_quantity <= m.min_quantity";
}

/**
 * The minimum stock list's stock and minimum cells, drawn the one way the
 * list and the answer to a quick edit both use: the stock in red with a Low
 * badge at or below a minimum, the minimum or a dash for none. 'sort' is
 * what the browser sorts the column by (data-sort).
 *
 * @param array $row inventory_quantity, min_quantity and enabled of a product
 * @return array 'stock' and 'min_quantity' => array('html', 'class', 'sort')
 */
function erp_stock_minimum_cells($row)
{
    $quantity = (int) $row['inventory_quantity'];
    $minimum = (int) $row['min_quantity'];
    $low = erp_stock_level_low($row);

    return array(
        'stock' => array(
            'html'  => h(erp_quantity_text($quantity)) . ($low ? ' <span class="badge theme-danger">' . lang('Low') . '</span>' : ''),
            'class' => 'align-middle text-end' . ($low ? ' fg-danger fw-bold' : ''),
            'sort'  => $quantity,
        ),
        'min_quantity' => array(
            'html'  => ($minimum > 0) ? h(erp_quantity_text($minimum)) : '<span class="fg-secondary">—</span>',
            'class' => 'align-middle text-end',
            'sort'  => $minimum,
        ),
    );
}

/**
 * One minimum changed on the list, saved by erp_stock_minimums_save() like
 * the rest, and the answer to the quick edit: the minimum's cell and the
 * stock's, which turns low or back with it.
 *
 * @param int        $product_id
 * @param int|string $value   a whole number, or '' for none
 * @param int        $user_id
 * @return array the answer for pg_list_edit_reply()
 */
function erp_stock_minimum_quick_save($product_id, $value, $user_id)
{
    $product_id = (int) $product_id;

    $read = function () use ($product_id) {
        return db_item("SELECT p.id, p.name, p.short_description, p.inventory, p.inventory_quantity, p.enabled, COALESCE(m.min_quantity, 0) AS min_quantity
            FROM products p
            LEFT JOIN erp_stock_minimums m ON m.product_id = p.id
            WHERE p.id = '" . $product_id . "'" . pg_catalog_bin_live_sql('p'));
    };

    $before = $read();

    // A product in the Recycle Bin is not on the list, so a request naming
    // one is answered like a missing product.
    if (!$before) {
        return array('ok' => false, 'code' => 'not_found', 'message' => lang('Product not found.'));
    }

    // erp_stock_minimums_save() passes over a product that does not track
    // stock without a word; here that has to be said.
    if ((string) $before['inventory'] !== '1') {
        return array('ok' => false, 'code' => 'not_tracked', 'message' => lang('This product does not track stock. Turn stock tracking on in the product first.'));
    }

    $saved = erp_stock_minimums_save(array($product_id => (string) $value), $user_id);

    if (!$saved['success']) {
        return array('ok' => false, 'code' => 'invalid', 'message' => $saved['error']);
    }

    $after = $read();

    if ($saved['changed'] > 0) {
        log_activity(lang(array(
            'string' => 'erp minimum stock of product ({var:1}) was changed from {var:2} to {var:3}',
            'vars'   => array((string) $before['name'], (int) $before['min_quantity'], (int) $after['min_quantity']),
        )), $_SESSION['sessionusername'] ?? '');
    }

    $cells = erp_stock_minimum_cells($after);

    return array('ok' => true, 'value' => ((int) $after['min_quantity'] > 0) ? (string) (int) $after['min_quantity'] : '')
        + $cells['min_quantity']
        + array('cells' => array('stock' => $cells['stock']));
}

/**
 * The products at or below their minimum, the furthest below first. Only
 * products on sale; a switched-off product is not bought again, and one in
 * the catalogue's Recycle Bin is left out as the Low filter leaves it out.
 *
 * @param int $limit
 * @return array
 */
function erp_stock_low_products($limit = 50)
{
    if (!erp_stock_minimums_ready()) {
        return array();
    }

    return (array) db_items("SELECT p.id AS product_id, p.name AS product_sku, p.short_description AS product_name,
            p.inventory_quantity, m.min_quantity, (m.min_quantity - p.inventory_quantity) AS short_by
        FROM erp_stock_minimums m
        INNER JOIN products p ON p.id = m.product_id
        WHERE p.inventory = '1'" . pg_catalog_bin_live_sql('p') . " AND " . erp_stock_low_sql() . "
        ORDER BY (m.min_quantity - p.inventory_quantity) DESC, p.id ASC
        LIMIT " . max(1, (int) $limit));
}

/**
 * How many products on sale are at or below their minimum: the products the
 * Minimum stock screen's Low filter lists, so the Recycle Bin is left out.
 *
 * @return int
 */
function erp_stock_low_count()
{
    if (!erp_stock_minimums_ready()) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*)
        FROM erp_stock_minimums m
        INNER JOIN products p ON p.id = m.product_id
        WHERE p.inventory = '1'" . pg_catalog_bin_live_sql('p') . " AND " . erp_stock_low_sql() . "");
}

/**
 * The name a product is shown under.
 *
 * @param array $row  product_name, product_sku
 * @return string
 */
function erp_stock_product_label($row)
{
    return (trim((string) ($row['product_name'] ?? '')) !== '') ? (string) $row['product_name'] : (string) ($row['product_sku'] ?? '');
}
