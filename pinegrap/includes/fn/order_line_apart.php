<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which size of a set an order line is, where its name alone does not say it:
 * the sizes of a product are products of their own and often share one name.
 * The withdrawal page, the return form and the mails about both then print
 * the product's code after the name.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * The codes of the lines whose name another product of the same order has too.
 * One product on several lines, a ticket on two days, shares it with none.
 *
 * @param array $ids order_items ids
 * @return array order line id => code; a line told by its name is left out
 */
function pg_order_line_apart_codes(array $ids)
{
    $ids = array_filter(array_map('intval', $ids));

    return $ids ? array_column((array) db_items(
        "SELECT order_items.id, order_items.product_name
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.id IN (" . implode(',', $ids) . ")
            AND EXISTS (SELECT 1
                FROM order_items AS other
                LEFT JOIN products AS other_product ON other_product.id = other.product_id
                WHERE other.order_id = order_items.order_id
                    AND other.product_name <> order_items.product_name
                    AND " . pg_order_line_title_sql('other', 'other_product') . " = " . pg_order_line_title_sql() . ")"), 'product_name', 'id') : array();
}

/**
 * A line's name with its code behind it. The name comes in the reader's
 * language: a translation is found by the name alone. Pure.
 *
 * @param mixed $name
 * @param mixed $code pg_order_line_apart_codes()'s, '' or null for none
 * @return string plain text
 */
function pg_order_line_apart_name($name, $code)
{
    $code = trim((string) $code);

    return (($code === '') || ($code === trim((string) $name))) ? (string) $name : $name . ' (' . $code . ')';
}
