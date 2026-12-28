<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Has a product a picture of its own? Its main picture (products.image_name)
 * or a picture of its gallery (products_images_xref) that is no placeholder
 * tile (product_placeholder.php) and whose file is in the File Manager; one
 * given as an address on another site is one too. The pictures of its product groups are not
 * its own: the cart, the order, a list and the feeds draw the product's
 * alone, and a new variant gets copies of its set's. An attribute and its
 * options have none.
 *
 * One condition, pg_product_no_picture_sql(), is read by the products list's
 * view, by the SEO check and by pg_products_picture_missing(), which the
 * product screens and the Workspace ask before they say that a product is on
 * sale without one. A product without a picture has none yet ('none') or
 * names a file that was deleted ('gone'): the first needs a photo, the second
 * the old one put back or replaced.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');

/**
 * The condition on `files` of a file that is a picture of a product's own:
 * in the File Manager and no placeholder tile.
 *
 * @return string SQL condition on files
 */
function pg_product_own_picture_file_sql()
{
    return pg_product_picture_here_sql() . ' AND (COALESCE(files.folder, 0) != COALESCE((' . pg_product_placeholder_folder_sql() . '), 0))';
}

/**
 * The records that have a picture of their own among some names, as a
 * subquery that names nothing of the outer row.
 *
 * The files are joined, not looked up in a list: files.name is indexed, and
 * a list of every file's name had to be built and compared by the name's
 * collation, which took three times as long.
 *
 * @param string   $from  the table with the names, under an alias
 * @param string   $id    alias.column of the record's id
 * @param string   $name  alias.column of the name
 * @param int[]    $ids   these records alone; all when empty
 * @return string SELECT of one column, never NULL
 */
function pg_product_own_picture_ids_sql($from, $id, $name, $ids = array())
{
    return 'SELECT ' . $id . ' FROM ' . $from . '
        LEFT JOIN files ON (files.name = ' . $name . ') AND ' . pg_product_own_picture_file_sql() . '
        WHERE ((files.name IS NOT NULL) OR ' . pg_product_picture_address_sql($name) . ')'
        . ($ids ? ' AND (' . $id . ' IN (' . implode(',', array_map('intval', $ids)) . '))' : '');
}

/**
 * The condition a product without a picture of its own meets; of a product
 * group the main picture alone is asked.
 *
 * The subqueries name nothing of the outer row: the server reads each table
 * once and looks every product up in the result, where a correlated EXISTS
 * would read the gallery table again for each product.
 *
 * @param string $table products or product_groups
 * @param int[]  $ids   the records asked for, when the query names them: the
 *                      subqueries then read no others
 * @return string SQL condition on the table
 */
function pg_product_no_picture_sql($table = 'products', $ids = array())
{
    $sql = '(' . $table . '.id NOT IN (' . pg_product_own_picture_ids_sql($table . ' AS covers', 'covers.id', 'covers.image_name', $ids) . '))';

    if ($table === 'products') {
        $sql .= '
        AND (products.id NOT IN (' . pg_product_own_picture_ids_sql('products_images_xref AS gallery', 'gallery.product', 'gallery.file_name', $ids) . '))';
    }

    return '(' . $sql . ')';
}

/**
 * The condition of a name that is there and is no placeholder tile: the
 * picture of a record without one of its own was deleted.
 *
 * @param string $column table.column that holds the name
 * @return string SQL condition
 */
function pg_product_picture_gone_name_sql($column)
{
    return '((' . $column . " != '') AND (" . $column . ' NOT IN (' . pg_product_placeholder_names_sql() . ')))';
}

/**
 * What is wrong with a record's picture, as a value: 'none', 'gone', or ''
 * when it has one.
 *
 * @param string $table products or product_groups
 * @param int[]  $ids   pg_product_no_picture_sql()'s
 * @return string SQL expression on the table
 */
function pg_product_picture_missing_sql($table, $ids = array())
{
    $gone = pg_product_picture_gone_name_sql($table . '.image_name');

    if ($table === 'products') {
        $gone .= '
            OR (products.id IN (SELECT gallery.product FROM products_images_xref AS gallery
                WHERE ' . pg_product_picture_gone_name_sql('gallery.file_name')
                . ($ids ? ' AND (gallery.product IN (' . implode(',', array_map('intval', $ids)) . '))' : '') . '))';
    }

    return '(CASE WHEN NOT ' . pg_product_no_picture_sql($table, $ids) . " THEN '' WHEN (" . $gone . ") THEN 'gone' ELSE 'none' END)";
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
 * The condition of the products list's view "Picture on another site": the
 * main picture or one of the gallery is an address (pg_product_picture_outside()),
 * on sale or not.
 *
 * @return string SQL condition on products
 */
function pg_product_outside_picture_where()
{
    return '(' . pg_product_picture_address_sql('products.image_name') . '
        OR (products.id IN (SELECT gallery.product FROM products_images_xref AS gallery WHERE ' . pg_product_picture_address_sql('gallery.file_name') . ')))';
}

/**
 * Those of some products that have no picture of their own, on sale or not,
 * with what is wrong.
 *
 * @param array  $ids
 * @param string $table products, or product_groups for groups
 * @return array id => 'none' (no picture yet) or 'gone' (its file was deleted)
 */
function pg_products_picture_missing($ids, $table = 'products')
{
    $table = ($table === 'product_groups') ? 'product_groups' : 'products';
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids), function ($id) {
        return $id > 0;
    })));
    $missing = array();

    if (!$ids) {
        return $missing;
    }

    foreach ((array) db_items('SELECT ' . $table . '.id, ' . pg_product_picture_missing_sql($table, $ids) . ' AS missing
        FROM ' . $table . ' WHERE ' . $table . '.id IN (' . implode(',', $ids) . ') ORDER BY ' . $table . '.id') as $row) {
        if ((string) $row['missing'] !== '') {
            $missing[(int) $row['id']] = (string) $row['missing'];
        }
    }

    return $missing;
}

/**
 * The products of pg_products_picture_missing().
 *
 * @param array $product_ids
 * @return int[]
 */
function pg_products_without_picture($product_ids)
{
    return array_keys(pg_products_picture_missing($product_ids));
}

/**
 * What the File Manager knows of some picture names, asked once for many
 * products (pg_product_pictures_missing()).
 *
 * @param mixed $names
 * @return array own, tiles: lower-case name => true
 */
function pg_product_pictures_read($names)
{
    return array(
        'own'   => pg_product_pictures_with_file((array) $names, pg_product_own_picture_file_sql()),
        'tiles' => pg_product_pictures_with_file((array) $names, 'files.folder = (' . pg_product_placeholder_folder_sql() . ')'),
    );
}

/**
 * Those of some file names that may leave the site as a picture of the
 * product, to a marketplace, a feed or a search engine: files every visitor
 * can open (pg_product_pictures_open()) that are no placeholder.
 *
 * @param string[] $names products.image_name and products_images_xref names
 * @return array lower-case name => true
 */
function pg_product_pictures_given($names)
{
    return pg_product_pictures_with_file($names, pg_product_own_picture_file_sql() . ' AND ' . pg_files_public_sql());
}

/**
 * The same question of the pictures a product is about to get.
 *
 * @param mixed      $names file names
 * @param array|null $read  pg_product_pictures_read() of these names or more
 * @return string '' when one is a picture of its own, 'none' or 'gone'
 */
function pg_product_pictures_missing($names, $read = null)
{
    $names = array_filter(array_map(function ($name) {
        return trim((string) $name);
    }, (array) $names), 'strlen');

    if (!$names) {
        return 'none';
    }

    $read = is_array($read) ? $read : pg_product_pictures_read($names);
    $missing = 'none';

    foreach ($names as $name) {
        $key = mb_strtolower($name, 'UTF-8');

        if (isset($read['own'][$key]) || pg_product_picture_is_address($name)) {
            return '';
        }

        if (!isset($read['tiles'][$key])) {
            $missing = 'gone';
        }
    }

    return $missing;
}

/**
 * The picture a screen may draw for a name: the name itself, or '' when its
 * file was deleted, so the screen shows its icon and no broken picture. A
 * placeholder tile and an address on another site are drawn.
 *
 * @param mixed      $name products.image_name
 * @param array|null $read pg_product_pictures_read() of this name or more
 * @return string
 */
function pg_product_picture_shown($name, $read = null)
{
    $name = trim((string) $name);

    return (($name !== '') && (pg_product_pictures_missing($name, $read) === 'gone')) ? '' : $name;
}

/**
 * The rows of a list with the pictures it may draw: a name whose file was
 * deleted becomes '', so the list draws its icon or its empty place. The
 * File Manager is asked once for all of them, in two queries for up to 200
 * names, and not at all when no row has a picture of this site.
 *
 * A list that opens a product's other pictures gives them too: those that
 * are gone are left out, and the first that is there stands in for a cover
 * that is gone.
 *
 * @param array      $rows        with their keys
 * @param string     $key         the column of the name
 * @param array|null $more_images pg_product_more_images() of the rows'
 *                                products; a row whose 'type' is another
 *                                kind of record has none
 * @return array the rows
 */
function pg_product_rows_pictures_shown($rows, $key = 'image_name', &$more_images = null)
{
    $names = array();

    foreach (array_merge(array(array_column((array) $rows, $key)), array_values((array) $more_images)) as $list) {
        foreach ((array) $list as $name) {
            if ((trim((string) $name) !== '') && !pg_product_picture_is_address($name)) {
                $names[] = $name;
            }
        }
    }

    if (!$names) {
        return $rows;
    }

    $read = pg_product_pictures_read($names);

    foreach ((array) $more_images as $id => $list) {
        $more_images[$id] = array_values(array_filter($list, function ($name) use ($read) {
            return pg_product_picture_shown($name, $read) !== '';
        }));
    }

    foreach ($rows as $index => $row) {
        if (trim((string) ($row[$key] ?? '')) === '') {
            continue;
        }

        $rows[$index][$key] = pg_product_picture_shown($row[$key], $read);

        $id = (int) ($row['id'] ?? 0);

        if (($rows[$index][$key] === '') && !empty($more_images[$id]) && (($row['type'] ?? 'product') === 'product')) {
            $rows[$index][$key] = array_shift($more_images[$id]);
        }
    }

    return $rows;
}

/**
 * How many of a count of products without a picture had one whose file was
 * deleted, to stand after the sentence with the count. Pure but for lang().
 *
 * @param int $gone
 * @return string '' when none had
 */
function pg_product_pictures_gone_text($gone)
{
    return ($gone > 0) ? ' ' . lang(array('string' => '{var:1} of them had one, but its file was deleted.', 'vars' => array((int) $gone))) : '';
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

    $missing = pg_products_picture_missing(array_keys($on_sale));

    if (!$missing) {
        return '';
    }

    $first = (int) key($missing);
    $gone = ($missing[$first] === 'gone');

    $link = function ($url, $label) {
        return ' <a href="' . h($url) . '">' . h($label) . '</a>';
    };

    if ($here) {
        return h($gone
            ? lang('This product is on sale without a picture: the file of its picture was deleted.')
            : lang('This product is on sale without a picture of its own.')) . $link('#pg_pb_sec_images', lang('Add a picture'));
    }

    if (count((array) $product_ids) === 1) {
        return h($gone
            ? lang(array('string' => '{var:1} is on sale without a picture: the file of its picture was deleted.', 'vars' => array($on_sale[$first])))
            : lang(array('string' => '{var:1} is on sale without a picture of its own.', 'vars' => array($on_sale[$first])))) . $link(pg_product_pictures_url($first), lang('Add a picture'));
    }

    return h(lang(array('string' => 'On sale without a picture of their own: {var:1} of {var:2} products.', 'vars' => array(count($missing), count((array) $product_ids))))
        . pg_product_pictures_gone_text(count(array_keys($missing, 'gone', true))))
        . $link(pg_product_no_picture_list_url(), lang('Show them in the products list'));
}
