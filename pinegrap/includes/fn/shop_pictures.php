<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product pictures a page of the shop draws: one whose file was deleted
 * in the File Manager is no picture, so the page draws what it draws for a
 * product without one and the browser asks for no file that is gone. A page
 * asks once for all its products. What counts as deleted is decided in
 * product_own_picture.php, which the panel's lists read too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * What a picture's alt text is kept under: its name without the case, as the
 * picture readers compare names. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_product_picture_key($name)
{
    return mb_strtolower(trim((string) $name), 'UTF-8');
}

/**
 * What a picture is looked up by from the address a page prints: its name in
 * Files, or the address itself for one on another site. Pure but for the
 * site's own address.
 *
 * @param string $address with a version, a copy's size or the site's host
 * @return string pg_product_picture_key(), '' for an address of no picture
 */
function pg_product_picture_address_key($address)
{
    $address = trim((string) $address);
    $path = (string) preg_replace('/[?#].*$/s', '', $address);

    if (preg_match('~^(?:https?:)?//([^/]*)(.*)$~is', $path, $m)) {
        if (pg_address_is_outside($address)) {
            return pg_product_picture_key(rawurldecode($address));
        }

        $path = $m[2];
    }

    $base = defined('PATH') ? PATH : '/';
    $name = (strpos($path, $base) === 0) ? substr($path, strlen($base)) : '';

    return (strpos($name, '/') === false) ? pg_product_picture_key(rawurldecode($name)) : '';
}

/**
 * The products whose pictures this request has drawn, and the alt texts read
 * for them so far.
 *
 * @return array unread (product id => product id), texts (product id =>
 *               picture => text, as stored), names (the products' names as keys)
 */
function &pg_shop_pictures_state()
{
    static $state = array('unread' => array(), 'texts' => array(), 'names' => array());

    return $state;
}

/**
 * Remembers products a page draws pictures of; their alt texts are read
 * together by the first that needs one.
 *
 * @param array $product_ids
 * @param array $row         the product's name and short_description, where at hand
 */
function pg_shop_pictures_note($product_ids, $row = array())
{
    $state = &pg_shop_pictures_state();

    foreach (array('name', 'product_name', 'short_description') as $key) {
        if (isset($row[$key])) {
            $state['names'][(string) $row[$key]] = true;
        }
    }

    foreach ((array) $product_ids as $id) {
        $id = (int) $id;

        if (($id > 0) && !isset($state['texts'][$id])) {
            $state['unread'][$id] = $id;
        }
    }
}

/**
 * The alt texts of products' pictures in the page's language: one query for
 * these and for every product drawn since the last.
 *
 * @param array|null $product_ids null for every product drawn so far
 * @return array product id => pg_product_picture_key() => text, those with a text alone
 */
function pg_shop_picture_texts($product_ids = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_text.php');

    $state = &pg_shop_pictures_state();
    pg_shop_pictures_note((array) $product_ids);

    if ($state['unread']) {
        $read = pg_product_image_alts($state['unread']);

        foreach ($state['unread'] as $id) {
            $state['texts'][$id] = $read[$id] ?? array();
        }

        $state['unread'] = array();
    }

    $texts = array_filter(($product_ids === null) ? $state['texts']
        : array_intersect_key($state['texts'], array_flip(array_map('intval', (array) $product_ids))));

    if ($texts && pg_tr_active()) {
        // The page's own pass reads the same map.
        pg_tr_load();
        pg_tr_map_load(pg_tr_language());

        foreach ($texts as $id => $of) {
            $texts[$id] = array_map('pg_tr_data_text', $of);
        }
    }

    return $texts;
}

/**
 * The text of one picture of a product.
 *
 * @param int    $product_id
 * @param string $name the picture's name
 * @return string '' for none
 */
function pg_shop_picture_text($product_id, $name)
{
    $texts = (trim((string) $name) === '') ? array() : pg_shop_picture_texts(array($product_id));

    return $texts ? (string) ($texts[(int) $product_id][pg_product_picture_key($name)] ?? '') : '';
}

/**
 * A page's share picture with the text of the product it shows.
 *
 * @param array|null $image      pg_og_image_from_file_name()
 * @param int        $product_id 0 for a product group's picture
 * @param string     $name       the picture's name
 * @return array|null
 */
function pg_shop_share_image($image, $product_id, $name)
{
    $text = ($image && ((int) $product_id > 0)) ? pg_shop_picture_text($product_id, $name) : '';

    return ($text === '') ? $image : array('alt' => $text) + $image;
}

/**
 * That text for a script's data: 'image_alt', and nothing without one.
 *
 * @param int    $product_id
 * @param string $name
 * @return array
 */
function pg_shop_picture_text_field($product_id, $name)
{
    $text = pg_shop_picture_text($product_id, $name);

    return ($text === '') ? array() : array('image_alt' => $text);
}

/**
 * HTML of the shop with the alt texts of its products' pictures; as it is
 * where none of them has one.
 *
 * @param string     $html
 * @param array|null $product_ids null for every product drawn so far
 * @return string
 */
function pg_shop_html_with_texts($html, $product_ids = null)
{
    if (($product_ids === null) && !array_filter(pg_shop_pictures_state())) {
        return $html;
    }

    $texts = pg_shop_picture_texts($product_ids);

    return $texts ? pg_product_picture_texts_html($html, pg_product_picture_texts_by_key($texts), pg_shop_pictures_state()['names']) : $html;
}

/**
 * The rows of a page of the shop with the pictures it may draw: a name whose
 * file was deleted becomes the first picture of the product's gallery that is
 * there, or ''. A product group has its main picture alone.
 *
 * The File Manager is asked once for all rows, in two queries for up to 200
 * names; the gallery is read only for the products whose main picture is
 * gone.
 *
 * @param array  $rows     with their keys; a row whose 'type' is another kind
 *                         of record than 'product' is no product
 * @param string $id_key   the column of the product's id, '' for rows that
 *                         are no products
 * @param string $name_key the column of the picture's name
 * @return array the rows
 */
function pg_shop_rows_pictures($rows, $id_key = 'id', $name_key = 'image_name')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    $rows = is_array($rows) ? $rows : array();
    $shown = pg_product_rows_pictures_shown($rows, $name_key);
    $gone = array();

    // One entry a product: an order can have several lines of it.
    foreach ($rows as $index => $row) {
        $id = ($id_key !== '') ? (int) ($row[$id_key] ?? 0) : 0;

        if (($id > 0) && (($row['type'] ?? 'product') === 'product') && (trim((string) ($row[$name_key] ?? '')) !== '')) {
            pg_shop_pictures_note(array($id), $row);

            if ($shown[$index][$name_key] === '') {
                $gone[$id] = array('id' => $id, 'image_name' => $row[$name_key]);
            }
        }
    }

    $more_images = $gone ? pg_product_more_images(array_keys($gone)) : array();

    if (!$more_images) {
        return $shown;
    }

    $instead = pg_product_rows_pictures_shown($gone, 'image_name', $more_images);

    foreach ($shown as $index => $row) {
        $id = (int) ($row[$id_key] ?? 0);

        if (isset($instead[$id]) && (($row['type'] ?? 'product') === 'product')) {
            $shown[$index][$name_key] = $instead[$id]['image_name'];
        }
    }

    return $shown;
}

/**
 * pg_shop_rows_pictures() for a picture that leaves the site: a feed,
 * MailChimp, the picture a shared page carries. A placeholder is no picture
 * there: the first of the gallery that is the product's own stands in, or ''.
 *
 * @param array  $rows     as pg_shop_rows_pictures()
 * @param string $id_key
 * @param string $name_key
 * @return array the rows
 */
function pg_shop_rows_pictures_given($rows, $id_key = 'id', $name_key = 'image_name')
{
    $shown = pg_shop_rows_pictures($rows, $id_key, $name_key);
    $names = array_filter(array_map('strval', array_column($shown, $name_key)), 'strlen');
    $tiles = $names ? pg_product_pictures_read($names)['tiles'] : array();

    if (!$tiles) {
        return $shown;
    }

    $ids = array();

    foreach ($shown as $index => $row) {
        if (isset($tiles[pg_product_picture_key($row[$name_key] ?? '')])) {
            $shown[$index][$name_key] = '';
            $ids[$index] = (($id_key !== '') && (($row['type'] ?? 'product') === 'product')) ? (int) ($row[$id_key] ?? 0) : 0;
        }
    }

    $wanted = array_unique(array_filter($ids));
    $galleries = $wanted ? pg_product_more_images($wanted) : array();
    $own = $galleries ? pg_product_pictures_read(call_user_func_array('array_merge', array_values($galleries)))['own'] : array();

    foreach ($ids as $index => $id) {
        $shown[$index][$name_key] = (string) (pg_product_pictures_keep_open($galleries[$id] ?? array(), $own)[0] ?? '');
    }

    return $shown;
}

/**
 * The names of an item's further pictures, in the order the shop saved.
 *
 * @param int  $id
 * @param bool $product false for a product group
 * @return string[]
 */
function pg_shop_gallery($id, $product = true)
{
    $id = (int) $id;

    if ($product) {
        return pg_product_more_images(array($id))[$id] ?? array();
    }

    return db_values("SELECT file_name FROM product_groups_images_xref WHERE product_group = '" . $id . "'");
}

/**
 * The pictures one product page may draw: the main one, with the first of the
 * gallery that is there in place of one that is gone, and the rest of the
 * gallery.
 *
 * @param mixed $image_name the main picture
 * @param array $gallery    the other names, in the shop's order
 * @param bool  $product    false for a product group, whose main picture
 *                          nothing stands in for
 * @return array image_name, gallery
 */
function pg_shop_item_pictures($image_name, $gallery, $product = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    $more_images = array(1 => array_values((array) $gallery));
    $rows = pg_product_rows_pictures_shown(array(
        array('id' => 1, 'type' => $product ? 'product' : 'product group', 'image_name' => (string) $image_name),
    ), 'image_name', $more_images);

    return array('image_name' => (string) $rows[0]['image_name'], 'gallery' => $more_images[1]);
}

/**
 * The picture of one product or product group.
 *
 * @param mixed $image_name
 * @param int   $product_id 0 for a product group
 * @return string '' for none
 */
function pg_shop_picture($image_name, $product_id = 0)
{
    $rows = pg_shop_rows_pictures(array(array('id' => (int) $product_id, 'image_name' => (string) $image_name)));

    return (string) $rows[0]['image_name'];
}

/**
 * The picture of one product or product group where it leaves the site
 * (pg_shop_rows_pictures_given()).
 *
 * @param mixed $image_name
 * @param int   $product_id 0 for a product group
 * @return string '' for none
 */
function pg_shop_picture_given($image_name, $product_id = 0)
{
    $rows = pg_shop_rows_pictures_given(array(array('id' => (int) $product_id, 'image_name' => (string) $image_name)));

    return (string) $rows[0]['image_name'];
}

/**
 * The picture an Order Form page shares: its product group's, none while the
 * shop is switched off or the group is, as the form lists nothing then.
 *
 * @param int      $page_id
 * @param int|null $group_id the group of the form the page drew, 0 for none;
 *                           null when it drew no form: the group of the
 *                           page's own settings
 * @return string '' for none
 */
function pg_order_form_share_picture($page_id, $group_id = null)
{
    if (pg_shop_off() || (($group_id !== null) && ((int) $group_id <= 0))) {
        return '';
    }

    $group = ($group_id !== null) ? (string) (int) $group_id
        : '(SELECT product_group_id FROM order_form_pages WHERE page_id = ' . (int) $page_id . ' LIMIT 1)';

    return pg_shop_picture_given(db_value("SELECT image_name FROM product_groups WHERE (id = $group) AND (enabled = 1)"));
}

/**
 * The pictures of some products by their ids for the catalog's feed, read
 * once for all of them (pg_shop_rows_pictures_given()).
 *
 * @param array $product_ids
 * @return array product id => name, '' or no entry for none
 */
function pg_shop_product_pictures($product_ids)
{
    $ids = array_unique(array_filter(array_map('intval', (array) $product_ids)));

    return $ids ? array_column(pg_shop_rows_pictures_given(db_items(
        "SELECT id, image_name FROM products WHERE (id IN (" . implode(',', $ids) . ")) AND (image_name != '')")), 'image_name', 'id') : array();
}

/**
 * The pictures of the products of an order, read once for all its lines and
 * recipients.
 *
 * @param int $order_id
 * @return array product id => name, '' for none
 */
function pg_shop_order_pictures($order_id)
{
    return array_column(pg_shop_rows_pictures(db_items(
        "SELECT DISTINCT products.id, products.image_name
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (products.image_name != '')")), 'image_name', 'id');
}

/**
 * The code of a catalog item with its picture loop written out: the part
 * between ^^image_loop_start^^ and ^^image_loop_end^^ once for each picture.
 * Without a picture the code is not printed. Pure.
 *
 * @param string   $code
 * @param string[] $addresses the pictures' addresses
 * @param string   $alt       what ^^image_alt^^ says
 * @param array    $texts     the alt texts of a product's pictures (pg_shop_picture_texts()),
 *                            in place of $alt for those that have one
 * @return string $code as it is when it has no picture loop
 */
function pg_shop_code_with_pictures($code, $addresses, $alt, $texts = array())
{
    $code = (string) $code;
    $start = strpos($code, '^^image_loop_start^^');
    $end = strpos($code, '^^image_loop_end^^');

    if (($start === false) || ($end === false) || ($end < $start) || (strpos($code, '^^image_url^^') === false)) {
        return $code;
    }

    $part = substr($code, $start + 20, $end - $start - 20);
    $pictures = '';

    foreach ($addresses as $address) {
        if ((string) $address !== '') {
            $text = $texts ? (string) ($texts[pg_product_picture_address_key($address)] ?? '') : '';
            $pictures .= str_replace('^^image_url^^', $address, str_replace('^^image_alt^^', ($text !== '') ? h($text) : $alt, $part));
        }
    }

    return ($pictures !== '') ? substr($code, 0, $start) . $pictures . substr($code, $end + 18) : '';
}
