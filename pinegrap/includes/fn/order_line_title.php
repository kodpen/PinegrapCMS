<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The name of an order line. A line keeps the product's name as the buyer saw
 * it when the order was placed (order_items.product_title), in the language
 * the order was placed in, so a product renamed later does not change what
 * an order says was sold. order_items.product_name beside it is the product's
 * code (products.name).
 *
 * A line written before the column has no title and shows the product's name
 * of today, and its code where the product is gone. A cart's line has none
 * either: it follows the catalogue until the order is placed.
 *
 * Every screen, paper, e-mail and answer that names a line of a placed order
 * reads pg_order_line_title_sql() or pg_order_line_name_sql(), never
 * products.short_description beside them (tests/order_line_title_test.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most characters order_items.product_title holds.
define('PG_ORDER_LINE_TITLE_MAX', 255);

/**
 * Whether the upgrade has added order_items.product_title.
 *
 * @return bool
 */
function pg_order_line_title_ready()
{
    return pg_schema_has('order_items', 'product_title');
}

/**
 * The SQL of a line's name without its last resort, the code: the stored
 * title, else the product's name of today, NULL or '' where there is neither.
 * For a reader that prints the code itself or falls back to it; it takes the
 * place of products.short_description in such a query.
 *
 * @param string    $line    the alias of order_items
 * @param string    $product the alias of products
 * @param bool|null $ready   whether the column is there; null asks, which
 *                           get_file.php cannot (it has no pg_schema_has())
 * @return string
 */
function pg_order_line_title_sql($line = 'order_items', $product = 'products', $ready = null)
{
    return (($ready === null) ? pg_order_line_title_ready() : $ready)
        ? "COALESCE(NULLIF(" . $line . ".product_title, ''), " . $product . ".short_description)"
        : $product . ".short_description";
}

/**
 * The SQL of a line's name: the stored title, else the product's name of
 * today, else the line's code.
 *
 * @param string $line    the alias of order_items
 * @param string $product the alias of products
 * @return string
 */
function pg_order_line_name_sql($line = 'order_items', $product = 'products')
{
    return "COALESCE(NULLIF(" . pg_order_line_title_sql($line, $product) . ", ''), " . $line . ".product_name)";
}

/**
 * A name as a line stores it: trimmed and cut to the column's length at a
 * character, never inside one. '' for text that is not UTF-8. Pure.
 *
 * @param mixed $title
 * @return string
 */
function pg_order_line_title_cut($title)
{
    $title = is_scalar($title) ? (string) $title : '';

    if (!mb_check_encoding($title, 'UTF-8')) {
        return '';
    }

    return trim(mb_substr(trim($title), 0, PG_ORDER_LINE_TITLE_MAX, 'UTF-8'));
}

/**
 * A product's name as the request's language shows it: its translation, else
 * the name itself.
 *
 * @param mixed $short_description products.short_description
 * @return string
 */
function pg_order_line_title_seen($short_description)
{
    $product = pg_tr_product_fields(array('short_description' => (string) $short_description));

    return pg_order_line_title_cut($product['short_description']);
}

/**
 * Writes the title of each line of an order being placed that has none yet;
 * a title already there (a marketplace's, one the API was given) stays. The
 * names are read in the request's language, which the caller sets to the
 * order's. A product without a name leaves its line without a title.
 *
 * @param int $order_id
 * @return void
 */
function pg_order_line_titles_keep($order_id)
{
    if (((int) $order_id <= 0) || !pg_order_line_title_ready()) {
        return;
    }

    $lines = db_items("SELECT order_items.id, products.short_description
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (order_items.product_title = '')");

    foreach (is_array($lines) ? $lines : array() as $line) {
        $title = pg_order_line_title_seen($line['short_description']);

        if ($title !== '') {
            db_q("UPDATE order_items SET product_title = ? WHERE id = ?", array($title, (string) (int) $line['id']));
        }
    }
}
