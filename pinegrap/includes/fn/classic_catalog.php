<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The products of a group on the classic shop pages: lines that read the
 * same are told apart in a drop-down, and a variant set with every variant
 * off sale is treated as a product off sale. Loaded by the pages that use it.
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
 * The lines of a product list or drop-down, none read twice. A drop-down's
 * options are keyed by the shown text, so of two products with one line only
 * the later one could be chosen. Lines that read the same get the product's
 * SKU in front, and its id at the end when the SKU does not tell them apart;
 * a unique line stays as it is. Pure.
 *
 * @param array $labels product id => shown line
 * @param array $skus   product id => products.name, escaped as the lines are
 * @return array product id => line, in the order given
 */
function pg_catalog_distinct_labels(array $labels, array $skus)
{
    // A browser draws a run of spaces as one.
    $shown = function ($label) {
        return trim((string) preg_replace('/\s+/', ' ', (string) $label));
    };

    $repeated = function (array $labels) use ($shown) {
        $counts = array_count_values(array_map($shown, $labels));

        return array_filter($labels, function ($label) use ($counts, $shown) {
            return $counts[$shown($label)] > 1;
        });
    };

    foreach ($repeated($labels) as $id => $label) {
        $sku = isset($skus[$id]) ? trim((string) $skus[$id]) : '';

        // A product without a Product Name is already shown by its SKU.
        if (($sku !== '') && (strpos((string) $label, $sku . ' (') !== 0)) {
            $labels[$id] = $sku . ' - ' . $label;
        }
    }

    foreach ($repeated($labels) as $id => $label) {
        $labels[$id] = $label . ' #' . $id;
    }

    return $labels;
}

/**
 * The condition that leaves a variant set without a variant on sale out of a
 * query on product_groups. A browse group always passes. The subquery names
 * nothing of the outer row, so the products are read once for the whole list.
 *
 * @return string SQL
 */
function pg_catalog_set_on_sale_sql()
{
    return "((product_groups.display_type <> 'select') OR (product_groups.id IN (
        SELECT products_groups_xref.product_group
        FROM products_groups_xref
        INNER JOIN products ON products.id = products_groups_xref.product
        WHERE products.enabled = '1')))";
}

/**
 * Whether a product group is a variant set with no variant on sale.
 *
 * @param int  $group_id
 * @param bool $with_groups true where the page also lists the set's child
 *                          groups: one that is switched on keeps it open
 * @return bool
 */
function pg_catalog_set_off_sale($group_id, $with_groups = false)
{
    $group_id = (int) $group_id;

    if (!db_value("SELECT id FROM product_groups WHERE (id = '$group_id') AND NOT " . pg_catalog_set_on_sale_sql())) {
        return false;
    }

    return !$with_groups || !db_value("SELECT id FROM product_groups WHERE (parent_id = '$group_id') AND (enabled = '1') LIMIT 1");
}
