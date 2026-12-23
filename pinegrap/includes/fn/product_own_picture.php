<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Has a product a picture of its own? Its main picture (products.image_name)
 * or a picture of its gallery (products_images_xref) that is no placeholder
 * tile (product_placeholder.php). The pictures of its product groups are not
 * its own: the cart, the order, a list and the feeds draw the product's
 * alone, and a new variant gets copies of its set's. An attribute and its
 * options have none.
 *
 * One condition, pg_product_no_picture_sql(), is read by the products list's
 * view and by pg_products_without_picture(), which the product screens and
 * the Workspace ask before they say that a product is on sale without one.
 *
 * Loaded where it is used, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_placeholder.php');

/**
 * The condition a product without a picture of its own meets. Pure but for
 * the escaping.
 *
 * products_images_xref and files.folder have no index, so the subqueries
 * name nothing of the outer row: the server reads each table once and looks
 * every product up in the result, where a correlated EXISTS would read the
 * whole gallery table again for each product.
 *
 * @return string SQL condition on products
 */
function pg_product_no_picture_sql()
{
    $tiles = pg_product_placeholder_names_sql();

    return "(((products.image_name = '') OR (products.image_name IN (" . $tiles . ")))
        AND (products.id NOT IN (SELECT products_images_xref.product FROM products_images_xref
            WHERE (products_images_xref.file_name != '') AND (products_images_xref.file_name NOT IN (" . $tiles . ')))))';
}

/**
 * The condition of the products list's view: on sale, with no picture of
 * its own.
 *
 * @return string SQL condition on products
 */
function pg_product_on_sale_no_picture_where()
{
    return "((products.enabled = '1') AND " . pg_product_no_picture_sql() . ')';
}

/**
 * Those of some products that have no picture of their own, on sale or not.
 *
 * @param array $product_ids
 * @return int[]
 */
function pg_products_without_picture($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids) {
        return array();
    }

    return array_map('intval', (array) db_values('SELECT products.id FROM products WHERE (products.id IN (' . implode(',', $ids) . ')) AND '
        . pg_product_no_picture_sql() . ' ORDER BY products.id'));
}

/**
 * The same question of the pictures a product is about to get: is there
 * none among them but placeholder tiles?
 *
 * @param mixed $names file names
 * @return bool
 */
function pg_product_pictures_none($names)
{
    $names = array_filter(array_map(function ($name) {
        return trim((string) $name);
    }, (array) $names), 'strlen');

    return !$names || !array_udiff($names, pg_product_placeholder_names($names), 'strcasecmp');
}

/**
 * The panel's address, which a screen of it is named after; '' where no
 * request has set it.
 *
 * @return string
 */
function pg_product_picture_panel_url()
{
    return (defined('PATH') && defined('SOFTWARE_DIRECTORY')) ? PATH . SOFTWARE_DIRECTORY . '/' : '';
}

/**
 * The address of a product's screen at its Pictures card, not escaped.
 *
 * @param int $product_id
 * @return string
 */
function pg_product_pictures_url($product_id)
{
    return pg_product_picture_panel_url() . 'edit_product.php?id=' . (int) $product_id . '#pg_pb_sec_images';
}

/**
 * The address of the products list's view, not escaped.
 *
 * @return string
 */
function pg_product_no_picture_list_url()
{
    return pg_product_picture_panel_url() . 'view_products.php?filter=no_picture_products';
}

/**
 * The warning a product screen shows, or queues for the list its save lands
 * on, when products it wrote are on sale without a picture: HTML, '' when
 * none is.
 *
 * @param array $product_ids the products written; those off sale are not told
 * @param bool  $here        the product's own screen, whose Pictures card is
 *                           further down
 * @return string
 */
function pg_product_no_picture_warning($product_ids, $here = false)
{
    $on_sale = array();

    foreach ((array) db_items("SELECT id, name FROM products WHERE (enabled = '1') AND (id IN (" . implode(',', array_merge(array(0), array_map('intval', (array) $product_ids))) . '))') as $row) {
        $on_sale[(int) $row['id']] = (string) $row['name'];
    }

    $without = pg_products_without_picture(array_keys($on_sale));

    if (!$without) {
        return '';
    }

    $link = function ($url, $label) {
        return ' <a href="' . h($url) . '">' . h($label) . '</a>';
    };

    if ($here) {
        return h(lang('This product is on sale without a picture of its own.')) . $link('#pg_pb_sec_images', lang('Add a picture'));
    }

    if (count((array) $product_ids) === 1) {
        return h(lang(array('string' => '{var:1} is on sale without a picture of its own.', 'vars' => array($on_sale[$without[0]])))) . $link(pg_product_pictures_url($without[0]), lang('Add a picture'));
    }

    return h(lang(array('string' => 'On sale without a picture of their own: {var:1} of {var:2} products.', 'vars' => array(count($without), count((array) $product_ids)))))
        . $link(pg_product_no_picture_list_url(), lang('Show them in the products list'));
}
