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

    if (!$ids) {
        return array();
    }

    $in = implode(',', $ids);

    // The names two products of an order share are found once for the order: each
    // line beside every other one would be 90,000 pairs in an order of 300 lines.
    // The outer of the two tables, with its LIMIT, keeps MariaDB from working the
    // inner one out again for each line.
    return array_column((array) db_items(
        "SELECT order_items.id, order_items.product_name
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        INNER JOIN (SELECT named.*
            FROM (SELECT other.order_id, " . pg_order_line_title_sql('other', 'other_product') . " AS line_title
                FROM order_items AS other
                LEFT JOIN products AS other_product ON other_product.id = other.product_id
                WHERE other.order_id IN (SELECT asked.order_id FROM order_items AS asked WHERE asked.id IN (" . $in . "))
                GROUP BY other.order_id, line_title
                HAVING MIN(other.product_name) <> MAX(other.product_name)) AS named
            LIMIT 9223372036854775807) AS shared
            ON shared.order_id = order_items.order_id AND shared.line_title = " . pg_order_line_title_sql() . "
        WHERE order_items.id IN (" . $in . ")"), 'product_name', 'id');
}

/**
 * What the buyer typed on the product's form, for the lines whose product
 * stands on another line of the same order too: twelve shirts of one size,
 * each with its own name. It is the buyer's text, so a caller shows it to who
 * reads the order and keeps it in no card and no log.
 *
 * @param array $ids order_items ids
 * @return array order line id => plain text; a line told without it, or with
 *               nothing typed, is left out
 */
function pg_order_line_apart_texts(array $ids)
{
    $ids = array_filter(array_map('intval', $ids));
    $alike = $ids ? array_column((array) db_items(
        "SELECT order_items.id
        FROM order_items
        WHERE order_items.id IN (" . implode(',', $ids) . ")
            AND EXISTS (SELECT 1
                FROM order_items AS other
                WHERE other.order_id = order_items.order_id
                    AND other.id <> order_items.id
                    AND other.product_name = order_items.product_name)
        ORDER BY order_items.id"), 'id') : array();
    $texts = array();

    if (!$alike) {
        return $texts;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_pieces.php');

    foreach (pg_return_pieces_lines(array_map(function ($id) { return array('order_item_id' => (int) $id); }, $alike)) as $line) {
        $text = implode(' / ', array_filter($line['texts'], 'strlen'));

        if ($text !== '') {
            $texts[(int) $line['order_item_id']] = (mb_strlen($text, 'UTF-8') > 80) ? mb_substr($text, 0, 79, 'UTF-8') . '…' : $text;
        }
    }

    return $texts;
}

/**
 * What stands behind a line's name for the buyer and for who works on the
 * order: the code of pg_order_line_apart_codes() and the text of
 * pg_order_line_apart_texts().
 *
 * @param array $ids order_items ids
 * @return array order line id => plain text, for pg_order_line_apart_name()
 */
function pg_order_line_apart_told(array $ids)
{
    $told = pg_order_line_apart_codes($ids);

    foreach (pg_order_line_apart_texts($ids) as $id => $text) {
        $told[$id] = isset($told[$id]) ? $told[$id] . ', ' . $text : $text;
    }

    return $told;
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
