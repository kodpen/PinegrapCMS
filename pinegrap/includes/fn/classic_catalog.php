<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The products of a group on the classic shop pages: lines that read the
 * same are told apart in a drop-down, and a variant set with every variant
 * off sale is treated as a product off sale. Also the product the options of
 * a posted add to cart form stand for, of a classic and of a designed page.
 * And how many matches of a search those pages print, and the number the
 * product page's quantity box starts with. Loaded by the pages that use it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How many matches of a search a classic shop page prints.
if (!defined('PG_CATALOG_SEARCH_BEST')) {
    define('PG_CATALOG_SEARCH_BEST', 100);
}

/**
 * The part of a catalog search a classic page prints: the first matches, as
 * the search lists the best ones first, with the number found before the
 * cut. Called before an item's address, price range or picture is read. Pure.
 *
 * @param array $items get_catalog_search_results(), in the order shown
 * @return array items, total (all that were found) and limited (whether some
 *               were left out)
 */
function pg_catalog_search_best(array $items)
{
    $total = count($items);

    return array(
        'items' => array_slice($items, 0, PG_CATALOG_SEARCH_BEST),
        'total' => $total,
        'limited' => $total > PG_CATALOG_SEARCH_BEST,
    );
}

/**
 * What a list of catalog items asks for each of them, read together: the
 * address names, the groups and products get_price_range() reads for a
 * product group, and what the products' prices ask for
 * (pg_market_prices_read()).
 *
 * @param array $items rows with type ('product group' or 'product') and id
 * @return array addresses (type => id => address name) and groups
 *               (_pg_sw_search_groups_read())
 */
function pg_catalog_items_read(array $items)
{
    $read = array('addresses' => array(), 'groups' => array('groups' => array(), 'products' => array()));
    $ids = array('product group' => array(), 'product' => array());

    foreach ($items as $item) {
        $ids[($item['type'] === 'product group') ? 'product group' : 'product'][(int) $item['id']] = true;
    }

    foreach (array('product group' => 'product_groups', 'product' => 'products') as $type => $table) {
        foreach (array_chunk(array_keys($ids[$type]), 1000) as $chunk) {
            foreach ((array) db_items("SELECT id, address_name FROM $table WHERE id IN (" . implode(',', $chunk) . ')') as $row) {
                $read['addresses'][$type][(int) $row['id']] = (string) $row['address_name'];
            }
        }
    }

    if ($ids['product group']) {
        $read['groups'] = _pg_sw_search_groups_read(array_keys($ids['product group']));
    }

    pg_market_prices_read($items);

    return $read;
}

/**
 * The address name of an item of the list. A deleted item has none, as in
 * get_catalog_item_address_name_from_id(). Pure.
 *
 * @param array $read pg_catalog_items_read()
 * @param array $item its row
 * @return string
 */
function pg_catalog_items_address(array $read, array $item)
{
    return $read['addresses'][($item['type'] === 'product group') ? 'product group' : 'product'][(int) $item['id']] ?? '';
}

/**
 * The sentence of a search page that prints only the best matches.
 *
 * @param int    $shown how many results the page prints
 * @param string $query the typed text
 * @return string HTML
 */
function pg_catalog_search_best_text($shown, $query)
{
    return lang(array('string' => 'Showing {var:1} of the most relevant results for: {var:2}', 'vars' => array(pg_format_number($shown, 0), h($query))));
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
 * The one product of a set that has every chosen option. Pure.
 *
 * @param array $products product id => (attribute id => its option ids)
 * @param array $chosen   attribute id => array(id: option id, no_value: the
 *                        option that stands for having none)
 * @return int 0 when none or several fit
 */
function pg_catalog_chosen_product_id(array $products, array $chosen)
{
    if (!$chosen) {
        return 0;
    }

    $matches = array();

    foreach ($products as $product_id => $options) {
        $fits = true;

        foreach ($chosen as $attribute_id => $choice) {
            $option_ids = isset($options[$attribute_id]) ? array_map('intval', (array) $options[$attribute_id]) : array();

            // The "No Thanks" option picks the product that has none.
            $fits = $fits && ($option_ids ? in_array((int) $choice['id'], $option_ids, true) : !empty($choice['no_value']));
        }

        if ($fits) {
            $matches[] = (int) $product_id;
        }
    }

    return (count($matches) === 1) ? $matches[0] : 0;
}

/**
 * The catalog page of a classic product page: the row of the page that names
 * it as its detail page, or the same keys empty where none does. A site's own
 * layout file prints its id too. Pure.
 *
 * @param mixed $row id, name, product_group_id; null or false without one
 * @return array
 */
function pg_catalog_detail_shop_page($row)
{
    return (is_array($row) ? $row : array()) + array('id' => null, 'name' => null, 'product_group_id' => null);
}

/**
 * The place and the default option of an attribute in a product group's own
 * list. One the products carry and the group does not list comes after the
 * others and has no default. Pure.
 *
 * @param array $listed the group's rows by attribute id
 * @param int   $attribute_id
 * @return array sort_order, default_option_id
 */
function pg_catalog_group_attribute(array $listed, $attribute_id)
{
    return array(
        'sort_order'        => $listed[$attribute_id]['sort_order'] ?? 9999999,
        'default_option_id' => $listed[$attribute_id]['default_option_id'] ?? 0,
    );
}

/**
 * A drawn product page without the search form of a catalog page it does not
 * have: the form whose field would carry that page's id and is named "_query"
 * without one. Plain string searches find the form's ends, as a pattern over
 * a long page could reach the limit of the engine. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_catalog_detail_without_search($html)
{
    $from = 0;

    while (preg_match('/\sname\s*=\s*["\']_query["\']/', $html, $field, PREG_OFFSET_CAPTURE, $from)) {
        $at = $field[0][1];
        $from = $at + strlen($field[0][0]);
        $before = substr($html, 0, $at);
        $open = strripos($before, '<form');
        $close = stripos($html, '</form', $from);
        $end = ($close !== false) ? strpos($html, '>', $close) : false;

        // A field outside every form stays.
        if (($open === false) || ($end === false) || (stripos($before, '</form', $open) !== false)) {
            continue;
        }

        $html = substr($html, 0, $open) . substr($html, $end + 1);
        $from = $open;
    }

    return $html;
}

/**
 * The product the options of a posted add to cart form stand for
 * (attribute_<id>=<option id>), read from the product set the form's page
 * shows. The page's script fills product_id from them; a browser without
 * scripts posts the options alone.
 *
 * @param array  $post the posted fields
 * @param string $page the path of the page the form was on (current_url)
 * @return int 0 when they do not name exactly one product on sale
 */
function pg_catalog_posted_options_product_id(array $post, $page)
{
    $option_ids = array();

    foreach ($post as $name => $value) {
        if (!preg_match('/^attribute_([1-9][0-9]{0,9})$/', (string) $name, $match)) {
            continue;
        }

        // A list left at its empty line: the choice is not complete.
        if (!is_string($value) || !ctype_digit($value) || ((int) $value === 0)) {
            return 0;
        }

        $option_ids[(int) $match[1]] = (int) $value;
    }

    // A page drawn before an attribute was marked still posts it.
    $option_ids = pg_product_attribute_without_several($option_ids);

    // /shop-product/Office_Chair?x=1: the set's address name follows the
    // page's name.
    $path = rawurldecode((string) parse_url((string) $page, PHP_URL_PATH));
    $slash = strrpos($path, '/');
    $address_name = ($slash === false) ? '' : substr($path, $slash + 1);

    if (!$option_ids || ($address_name === '')) {
        return 0;
    }

    $group_id = (int) db_value("SELECT id FROM product_groups WHERE (address_name = '" . e($address_name) . "') AND (display_type = 'select') AND (enabled = '1') LIMIT 1");

    if ($group_id === 0) {
        return 0;
    }

    $chosen = array();

    foreach (db_items("SELECT id, product_attribute_id, no_value FROM product_attribute_options WHERE id IN (" . implode(',', $option_ids) . ")") as $option) {
        $attribute_id = (int) $option['product_attribute_id'];

        if (isset($option_ids[$attribute_id]) && ($option_ids[$attribute_id] === (int) $option['id'])) {
            $chosen[$attribute_id] = array('id' => (int) $option['id'], 'no_value' => (int) $option['no_value']);
        }
    }

    // An option of another attribute, or one deleted since: nothing is guessed.
    if (count($chosen) !== count($option_ids)) {
        return 0;
    }

    return pg_catalog_chosen_product_id(pg_catalog_set_product_options($group_id), $chosen);
}

/**
 * The options a designed product page's form posts: attribute_<id>, and
 * attribute_<id>_2 and so on from a design that places the attributes more
 * than once (_civ_expand_variant_attr_markers()). Pure.
 *
 * @param array $post the posted fields
 * @return array attribute id => the option id of each copy, 0 for none
 */
function pg_catalog_designed_options(array $post)
{
    $options = array();

    foreach ($post as $name => $value) {
        if (preg_match('/^attribute_([1-9][0-9]{0,9})(?:_[1-9][0-9]{0,3})?$/', (string) $name, $match)) {
            $options[(int) $match[1]][] = (is_string($value) && ctype_digit($value)) ? (int) $value : 0;
        }
    }

    // A page drawn before an attribute was marked still posts it.
    return pg_product_attribute_without_several($options);
}

/**
 * The product of a set that a designed page's posted options stand for. The
 * posted product stays when it has them: the page's script posts the product
 * it chose, and a page left as it was drawn posts the one drawn. Else the
 * options decide. Pure.
 *
 * @param array $products  product id => (attribute id => its option ids)
 * @param int   $posted_id the posted product
 * @param array $own       the posted product's options, as in $products
 * @param array $options   pg_catalog_designed_options()
 * @param array $no_value  option ids that stand for having none, as keys
 * @return array array(id, error); id 0 with the error 'incomplete' (an
 *               attribute has no option chosen, or its copies differ) or
 *               'none' (no product or several fit)
 */
function pg_catalog_designed_options_match(array $products, $posted_id, array $own, array $options, array $no_value)
{
    $has = function (array $product, $attribute_id, $option_id) use ($no_value) {
        return !empty($product[$attribute_id])
            ? in_array($option_id, array_map('intval', $product[$attribute_id]), true)
            : (($option_id === 0) || isset($no_value[$option_id]));
    };

    $chosen = array();
    $incomplete = false;
    $as_posted = true;

    foreach ($options as $attribute_id => $copies) {
        $copies = array_values(array_unique($copies));

        // Without scripts only the copy the visitor used moves away from the
        // option the page was drawn with.
        if (count($copies) > 1) {
            $moved = array_values(array_filter($copies, function ($option_id) use ($has, $own, $attribute_id) {
                return !$has($own, $attribute_id, $option_id);
            }));
            $copies = $moved ? $moved : array($copies[0]);
        }

        $option_id = (count($copies) === 1) ? $copies[0] : 0;
        $incomplete = $incomplete || ($option_id === 0);
        $as_posted = $as_posted && (count($copies) === 1) && $has($own, $attribute_id, $option_id);
        $chosen[$attribute_id] = array('id' => $option_id, 'no_value' => isset($no_value[$option_id]) ? 1 : 0);
    }

    if ($as_posted) {
        return array((int) $posted_id, '');
    }

    // Radios with none picked are not posted at all.
    foreach ($products as $product) {
        $incomplete = $incomplete || array_diff_key(array_filter($product), $chosen);
    }

    if ($incomplete) {
        return array(0, 'incomplete');
    }

    $product_id = pg_catalog_chosen_product_id($products, $chosen);

    return array($product_id, ($product_id > 0) ? '' : 'none');
}

/**
 * The product a designed product page's add to cart form stands for. Its
 * hidden product_id is the variant the page was drawn with until the page's
 * script writes another, so the posted options are compared with it.
 *
 * @param array  $post      the posted fields
 * @param int    $posted_id the posted product_id
 * @param string $page      the path of the page the form was on (current_url)
 * @return array array(id, error) as pg_catalog_designed_options_match()
 *               gives them; the posted product when no option was posted
 */
function pg_catalog_designed_options_product(array $post, $posted_id, $page)
{
    $posted_id = (int) $posted_id;
    $options = pg_catalog_designed_options($post);

    if (!$options || ($posted_id <= 0)) {
        return array($posted_id, '');
    }

    $no_value = array();
    $option_ids = array_filter(array_merge(...array_values($options)));

    if ($option_ids) {
        foreach (db_items("SELECT id, product_attribute_id FROM product_attribute_options WHERE (no_value = '1') AND (id IN (" . implode(',', $option_ids) . "))") as $option) {
            if (isset($options[(int) $option['product_attribute_id']])) {
                $no_value[(int) $option['id']] = true;
            }
        }
    }

    $own = array();

    foreach (db_items("SELECT attribute_id, option_id FROM products_attributes_xref WHERE product_id = '" . $posted_id . "'") as $row) {
        $own[(int) $row['attribute_id']][] = (int) $row['option_id'];
    }

    list($product_id) = pg_catalog_designed_options_match(array(), $posted_id, $own, $options, $no_value);

    if ($product_id > 0) {
        return array($product_id, '');
    }

    // The set the page drew: the one its address names, else, at a product's
    // own address, the one _render_system_widget_catalog_item_view() reads
    // for the product, with the same query.
    $path = array_filter(explode('/', rawurldecode((string) parse_url((string) $page, PHP_URL_PATH))), 'strlen');
    $group_id = $path ? (int) db_value(
        "SELECT pg.id
        FROM product_groups pg
        INNER JOIN products_groups_xref pgx ON pgx.product_group = pg.id
        WHERE pgx.product = '" . $posted_id . "'
          AND pg.enabled = 1
          AND pg.display_type = 'select'
          AND pg.address_name IN ('" . implode("', '", array_map('e', $path)) . "')
        LIMIT 1") : 0;

    if ($group_id === 0) {
        $group_id = (int) db_value(
            "SELECT pg.id
            FROM product_groups pg
            INNER JOIN products_groups_xref pgx ON pgx.product_group = pg.id
            WHERE pgx.product = '" . $posted_id . "'
              AND pg.enabled = 1
              AND pg.display_type = 'select'
            LIMIT 1");
    }

    // No set on sale any more: an option left open is said first, else
    // nothing fits.
    return pg_catalog_designed_options_match(($group_id > 0) ? pg_catalog_set_product_options($group_id) : array(), $posted_id, $own, $options, $no_value);
}

/**
 * The products on sale of a product group with the options they are chosen
 * by: none of an attribute a product can have several of.
 *
 * @param int $group_id
 * @return array product id => (attribute id => its option ids)
 */
function pg_catalog_set_product_options($group_id)
{
    $products = array();
    $rows = db_items(
        "SELECT products.id, products_attributes_xref.attribute_id, products_attributes_xref.option_id
        FROM products_groups_xref
        INNER JOIN products ON products.id = products_groups_xref.product
        LEFT JOIN products_attributes_xref ON (products_attributes_xref.product_id = products.id)" . pg_product_attribute_several_sql('products_attributes_xref.attribute_id') . "
        WHERE (products_groups_xref.product_group = '" . (int) $group_id . "') AND (products.enabled = '1')");

    foreach ($rows as $row) {
        $product_id = (int) $row['id'];

        if (!isset($products[$product_id])) {
            $products[$product_id] = array();
        }

        if ((int) $row['attribute_id'] > 0) {
            $products[$product_id][(int) $row['attribute_id']][] = (int) $row['option_id'];
        }
    }

    return $products;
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

/**
 * Why the classic product page has no product or product group to show.
 *
 * @param array $item get_catalog_item_from_url(), or an empty array when the
 *                    address names none
 * @return string '' when it is shown, 'missing' (answered 404) or 'off'
 *                (switched off, or a variant set with no variant on sale: 410)
 */
function pg_catalog_item_refusal($item)
{
    if (empty($item['id'])) {
        return 'missing';
    }

    return (!$item['enabled'] || (($item['type'] === 'product group') && pg_catalog_set_off_sale($item['id']))) ? 'off' : '';
}

/**
 * Why the classic shop page does not list a product group.
 *
 * @param array|null $group      its row (enabled), null for none
 * @param int        $group_id
 * @param bool       $by_address the page's address names the group. The page's
 *                               own group is not asked for a set off sale: the
 *                               link to the shop would lead back to the page.
 * @return string '' when it is listed, 'missing' (answered 404; also a group
 *                that only pages closed to the visitor list), 'off' or
 *                'off sale' (410)
 */
function pg_catalog_group_refusal($group, $group_id, $by_address)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

    if (!is_array($group) || ($by_address && pg_catalog_group_closed($group_id))) {
        return 'missing';
    }

    if (!$group['enabled']) {
        return 'off';
    }

    return ($by_address && pg_catalog_set_off_sale($group_id, true)) ? 'off sale' : '';
}

/**
 * Whether a classic Catalog or Catalog Detail page answers "not found" or
 * "not on sale" at the address asked for, before it is drawn: the page's head
 * is then its own and names nothing of the item. get_catalog() and
 * get_catalog_detail() ask the same two functions.
 *
 * @param string $page_type
 * @param int    $page_id
 * @return bool
 */
function pg_catalog_address_gone($page_type, $page_id)
{
    $page_type = (string) $page_type;

    // The search index and the SEO pass draw a page without its address; a
    // page drawn while the shop is off has a rule of its own.
    if (!in_array($page_type, array('catalog', 'catalog detail'), true) || pg_shop_off() || pg_seo_rendering() || !isset($_GET['page'])) {
        return false;
    }

    $slash = mb_strpos($_GET['page'], '/');

    if ($page_type === 'catalog detail') {
        // The panel's preview of the page draws a note in place of the item.
        return (($_GET['from'] ?? '') !== 'control_panel')
            && (pg_catalog_item_refusal(($slash !== false) ? get_catalog_item_from_url() : array()) !== '');
    }

    // Only an address that names a group: the page's own group is no item.
    if (($slash === false) || (pg_catalog_search_term($page_id, get_layout_type($page_id)) !== '')) {
        return false;
    }

    $group = db_item("SELECT id, enabled FROM product_groups WHERE address_name = '" . e(mb_substr($_GET['page'], $slash + 1)) . "'");

    return pg_catalog_group_refusal($group ?: null, $group ? (int) $group['id'] : 0, true) !== '';
}

/**
 * The number the quantity box of the classic product page starts with: the
 * Default Quantity of the product, or the one all products of a group agree
 * on, as they share one box; else 1. A donation has no box. Pure.
 *
 * @param array $products rows with selection_type, default_quantity
 * @return int
 */
function pg_catalog_quantity_start(array $products)
{
    $starts = array();

    foreach ($products as $product) {
        if (($product['selection_type'] ?? '') !== 'donation') {
            $starts[pg_product_default_quantity($product['default_quantity'] ?? null)] = true;
        }
    }

    return (count($starts) === 1) ? (int) key($starts) : 1;
}
