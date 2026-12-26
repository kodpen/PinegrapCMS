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
 * A set (a bundle product) keeps no stock of its own, so it is never bought
 * itself: the minimum typed on it is what its parts have to have on the shelf
 * (pg_product_stock_need()), and a part that is also sold alone is held to
 * the larger of the two, as both read the same units.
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
 * The columns a stock level is read with beside the product's own: its own
 * minimum, whether it is a set, and what the sets that hold it need. For a
 * query over products as p with erp_stock_minimums LEFT JOINed as m.
 *
 * @return string
 */
function erp_stock_minimum_columns_sql()
{
    return "COALESCE(m.min_quantity, 0) AS min_quantity, " . (pg_bundles_ready() ? 'p.bundle' : "'0' AS bundle") . ", "
        . pg_product_stock_set_minimum_sql('p') . " AS set_minimum";
}

/**
 * pg_product_stock_need() as an expression over the same query.
 *
 * @param bool|null $sets null asks pg_product_stock_set_minimums_used()
 * @return string
 */
function erp_stock_need_sql($sets = null)
{
    if (!(($sets === null) ? pg_product_stock_set_minimums_used() : $sets)) {
        return 'm.min_quantity';
    }

    return "IF(p.bundle = '1', 0, GREATEST(IF(p.enabled = '1', COALESCE(m.min_quantity, 0), 0), " . pg_product_stock_set_minimum_sql('p', true) . "))";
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
        $where[] = pg_product_search_sql($search, 'p');
    }

    $show = (string) ($filters['show'] ?? 'all');

    if ($show === 'set') {
        $where[] = pg_product_stock_set_minimums_used() ? "(m.min_quantity > 0 OR " . erp_stock_need_sql() . " > 0)" : "m.min_quantity > 0";
    } elseif ($show === 'low') {
        // The same products erp_stock_low_count() counts.
        $where[] = erp_stock_low_sql();
    }

    $limit = max(1, min(2000, (int) ($filters['limit'] ?? 500)));

    return (array) db_items("SELECT p.id AS product_id, p.name AS product_sku, p.short_description AS product_name,
            p.inventory_quantity, p.enabled, " . erp_stock_minimum_columns_sql() . "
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

    if ($changed > 0) {
        pg_product_stock_set_minimums_used(true);
    }

    return array('success' => true, 'error' => '', 'changed' => $changed);
}

/**
 * What a new purchase order asks for of the products that are already on
 * another one: what each needs to get back to its minimum, less what is
 * still to come, and at least one, as an order line holds no less. Pure.
 *
 * @param array $rows  products rows: id, min_quantity, inventory, inventory_quantity;
 *                     set_minimum, bundle and enabled for what the sets need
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
            $quantities[(int) $row['id']] = erp_purchase_order_suggested_quantity(erp_stock_order_need($row), $current + $coming);
        }
    }

    return $quantities;
}

/**
 * What an order brings a picked product back to: the larger of its own
 * minimum, on sale or not as somebody picked it, and what the sets need. Pure.
 *
 * @param array $row min_quantity, set_minimum, bundle
 * @return int
 */
function erp_stock_order_need($row)
{
    return pg_product_stock_need(array('enabled' => '1') + $row);
}

/**
 * The products an order is started with, each set replaced by the parts that
 * have to be bought for it: those at or under their need, or all of them when
 * none is short. A part picked itself, or held by two picked sets, is there
 * once; a part that tracks no stock is not bought by a minimum. Pure.
 *
 * @param int[] $ids   the picked products, in order
 * @param array $parts set id => rows of its parts: id, inventory,
 *                     inventory_quantity and erp_stock_order_need()'s keys
 * @return int[]
 */
function erp_stock_minimum_order_parts(array $ids, array $parts)
{
    $out = array();

    foreach ($ids as $id) {
        if (!isset($parts[(int) $id])) {
            $out[(int) $id] = (int) $id;
            continue;
        }

        $tracked = array();
        $short = array();

        foreach ($parts[(int) $id] as $row) {
            if ((int) $row['inventory'] !== 1) {
                continue;
            }

            $tracked[(int) $row['id']] = (int) $row['id'];

            if ((int) $row['inventory_quantity'] <= erp_stock_order_need($row)) {
                $short[(int) $row['id']] = (int) $row['id'];
            }
        }

        $out += $short ? $short : $tracked;
    }

    return array_values($out);
}

/**
 * erp_stock_minimum_order_parts() of the store's own sets.
 *
 * @param int[] $ids erp_purchase_order_product_ids()
 * @return int[]
 */
function erp_stock_minimum_order_ids(array $ids)
{
    if (empty($ids) || !erp_stock_minimums_ready() || !pg_bundles_ready()) {
        return $ids;
    }

    $sets = array_map('intval', array_keys(pg_bundle_ids_among($ids)));

    if (empty($sets)) {
        return $ids;
    }

    $parts = array_fill_keys($sets, array());

    foreach ((array) db_items("SELECT i.bundle_id, p.id, p.inventory, p.inventory_quantity, p.enabled, " . erp_stock_minimum_columns_sql() . "
        FROM product_bundle_items i
        INNER JOIN products p ON p.id = i.product_id
        LEFT JOIN erp_stock_minimums m ON m.product_id = p.id
        WHERE i.bundle_id IN (" . implode(',', $sets) . ")" . pg_catalog_bin_live_sql('p') . "
        ORDER BY i.bundle_id ASC, i.sort_order ASC, i.id ASC") as $row) {
        $parts[(int) $row['bundle_id']][] = $row;
    }

    return erp_stock_minimum_order_parts($ids, $parts);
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
            " . erp_stock_minimum_columns_sql() . "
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
 * one rule of the Minimum stock screen and the ERP API, answered by the
 * panel's own function (pg_product_stock_low()) without the shop's threshold;
 * erp_stock_low_sql() is its SQL twin and changes with it.
 *
 * A set is never low, and one of its parts may be while off sale itself
 * (pg_product_stock_need()).
 *
 * @param array $row inventory_quantity, min_quantity, enabled, bundle and
 *                   set_minimum of a product (without enabled it counts as on
 *                   sale)
 * @return bool
 */
function erp_stock_level_low($row)
{
    return pg_product_stock_low($row, 0);
}

/**
 * erp_stock_level_low() as a WHERE condition, for a query that reads products
 * as p and LEFT JOINs erp_stock_minimums as m.
 *
 * @param bool|null $sets null asks pg_product_stock_set_minimums_used()
 * @return string
 */
function erp_stock_low_sql($sets = null)
{
    if (($sets === null) ? pg_product_stock_set_minimums_used() : $sets) {
        return "GREATEST(p.inventory_quantity, 1) <= " . erp_stock_need_sql(true);
    }

    return "m.min_quantity > 0 AND p.enabled = '1' AND p.inventory_quantity <= m.min_quantity";
}

/**
 * The minimum stock list's stock and minimum cells, drawn the one way the
 * list and the answer to a quick edit both use: the stock in red with a Low
 * badge at or below a minimum, the minimum or a dash for none. 'sort' is
 * what the browser sorts the column by (data-sort). Under a set's minimum
 * stands that its parts are bought for it, under a part's what its sets need.
 *
 * @param array $row inventory_quantity, min_quantity, enabled, bundle and
 *                   set_minimum of a product
 * @return array 'stock' and 'min_quantity' => array('html', 'class', 'sort')
 */
function erp_stock_minimum_cells($row)
{
    $quantity = (int) $row['inventory_quantity'];
    $minimum = (int) $row['min_quantity'];
    $low = erp_stock_level_low($row);
    $for_sets = (int) ($row['set_minimum'] ?? 0);
    $note = '';

    if (((string) ($row['bundle'] ?? '0') === '1') && ($minimum > 0)) {
        $note = lang('Its parts are bought');
    } elseif ($for_sets > 0) {
        $note = lang(array('string' => 'For bundles: {var:1}', 'vars' => erp_quantity_text($for_sets)));
    }

    return array(
        'stock' => array(
            'html'  => h(erp_quantity_text($quantity)) . ($low ? ' <span class="badge theme-danger">' . lang('Low') . '</span>' : ''),
            'class' => 'align-middle text-end' . ($low ? ' fg-danger fw-bold' : ''),
            'sort'  => $quantity,
        ),
        'min_quantity' => array(
            'html'  => (($minimum > 0) ? h(erp_quantity_text($minimum)) : '<span class="fg-secondary">—</span>')
                . (($note !== '') ? '<div class="pg-text-meta">' . h($note) . '</div>' : ''),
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
        return db_item("SELECT p.id, p.name, p.short_description, p.inventory, p.inventory_quantity, p.enabled, " . erp_stock_minimum_columns_sql() . "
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
 * The tables the low products are read from: the few rows of the minimums, or
 * the products when a set asks for parts that have no minimum of their own.
 *
 * @param bool|null $sets null asks pg_product_stock_set_minimums_used()
 * @return string
 */
function erp_stock_low_from_sql($sets = null)
{
    return (($sets === null) ? pg_product_stock_set_minimums_used() : $sets)
        ? 'FROM products p LEFT JOIN erp_stock_minimums m ON m.product_id = p.id'
        : 'FROM erp_stock_minimums m INNER JOIN products p ON p.id = m.product_id';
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
            p.inventory_quantity, " . erp_stock_need_sql() . " AS min_quantity, (" . erp_stock_need_sql() . " - p.inventory_quantity) AS short_by
        " . erp_stock_low_from_sql() . "
        WHERE p.inventory = '1'" . pg_catalog_bin_live_sql('p') . " AND " . erp_stock_low_sql() . "
        ORDER BY short_by DESC, p.id ASC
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
        " . erp_stock_low_from_sql() . "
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
