<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a catalog widget built from a classic shop page (its setting
 * classic_page, put there by pg_layout_convert()) draws as that page did:
 * the catalog's groups as one flat list, a product group's own words until a
 * variant is chosen, the option rows, and the classic page's option and
 * cross-sell scripts; what the shop page lists, in which order; and the answer
 * of a product page whose address shows nothing. Loaded by the two catalog widgets when they need it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_catalog.php');

// The classes the classic option script (software.init_product_attributes())
// finds a product's values by, for each value an element can be bound to.
function pg_classic_page_hooks()
{
    return array(
        '__image_url'               => 'image',
        '__short_description'       => 'short_description',
        '__price_formatted'         => 'price',
        '__description'             => 'full_description',
        '__details'                 => 'details',
        '__code'                    => 'code',
        '__preorder_label'          => 'preorder_label',
        '__customer_quantity_label' => 'customer_quantity_label',
    );
}

/**
 * One element of a classic product page's tree made ready for the draw: the
 * class the option script knows its value by, and the start and end marks of
 * an option row (pg_classic_page_option_rows()). Pure.
 *
 * @param array $node
 * @return array the nodes that stand for it
 */
function pg_classic_page_node($node)
{
    $bindings = isset($node['props']['_bindings']) && is_array($node['props']['_bindings']) ? $node['props']['_bindings'] : array();
    $add = function ($class) use (&$node) {
        $has = preg_split('/\s+/', trim((string)($node['props']['cssClass'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        if (!in_array($class, $has, true)) $node['props']['cssClass'] = implode(' ', array_merge($has, array($class)));
    };
    $hooks = pg_classic_page_hooks();
    foreach (array('src', 'text', 'html') as $prop) {
        if (isset($bindings[$prop]) && is_string($bindings[$prop]) && isset($hooks[$bindings[$prop]])) $add($hooks[$bindings[$prop]]);
    }
    if (($bindings['section'] ?? '') !== 'variant_row') return array($node);
    $add('attribute_^^__choice_id^^');
    $add('attribute_row');
    $mark = function ($html) {
        return array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => $html), 'children' => array());
    };
    return array($mark('<!--pg-option-row-->'), $node, $mark('<!--/pg-option-row-->'));
}

/**
 * The option rows of a drawn product page: what stands between the marks,
 * once for each attribute, with its id, its title and its options. Pure.
 *
 * @param string $html
 * @param array  $attributes pg_classic_page_attributes()
 * @param array  $picked     attribute id => option id
 * @return string
 */
function pg_classic_page_option_rows($html, $attributes, $picked)
{
    return preg_replace_callback('~<!--pg-option-row-->(.*?)<!--/pg-option-row-->~s', function ($m) use ($attributes, $picked) {
        $out = '';
        foreach ($attributes as $attribute) {
            $at = (int)($picked[$attribute['id']] ?? 0);
            $options = $at ? '' : '<option value=""></option>';
            foreach ($attribute['options'] as $option) {
                $options .= '<option value="' . (int)$option['id'] . '"' . (((int)$option['id'] === $at) ? ' selected' : '') . '>' . h($option['label']) . '</option>';
            }
            $out .= strtr($m[1], array('^^__choice_id^^' => (string)(int)$attribute['id'], '^^__choice_label^^' => h($attribute['label']), '^^__choice_options_html^^' => $options));
        }
        return $out;
    }, (string)$html);
}

/**
 * The attributes of a group's variants as the classic option script reads
 * them. Pure.
 *
 * @param array $vattrs   attribute id => label, options (option id => label), in order
 * @param array $listed   attribute id => sort_order, default_option_id, of the group
 * @param array $no_value attribute id => id of its "No Thanks" option
 * @return array
 */
function pg_classic_page_attributes($vattrs, $listed, $no_value)
{
    $out = array();
    foreach ($vattrs as $id => $attribute) {
        $options = array();
        foreach ($attribute['options'] as $option_id => $label) {
            $options[] = array('id' => (string)$option_id, 'label' => (string)$label, 'no_value' => (isset($no_value[$id]) && (int)$no_value[$id]['id'] === (int)$option_id) ? '1' : '0');
        }
        $out[] = array('id' => (string)$id, 'label' => (string)$attribute['label'], 'enabled' => true,
            'default_option_id' => (string)(int)($listed[$id]['default_option_id'] ?? 0), 'unselected' => false, 'options' => $options);
    }
    return $out;
}

/**
 * The option each attribute opens with: the one of the product a refused add
 * to cart named, else the only one, else the group's default option, as the
 * classic page chooses. An attribute without one is left out. Pure.
 *
 * @param array $attributes pg_classic_page_attributes()
 * @param array $typed      attribute id => option id of the product sent back
 * @return array attribute id => option id
 */
function pg_classic_page_picked($attributes, $typed = array())
{
    $out = array();
    foreach ($attributes as $attribute) {
        $ids = array_map('intval', array_column($attribute['options'], 'id'));
        foreach (array((int)($typed[$attribute['id']] ?? 0), (count($ids) === 1) ? $ids[0] : 0, (int)$attribute['default_option_id']) as $id) {
            if ($id > 0 && in_array($id, $ids, true)) {
                $out[$attribute['id']] = $id;
                break;
            }
        }
    }
    return $out;
}

/**
 * A product group's row in the place of its first product's: the words, the
 * code, the keywords and the picture are the group's, which the page shows
 * until one variant is chosen.
 *
 * @param array $p        the product's row
 * @param int   $group_id
 * @return array $p, with 'attributes' (the group's products are chosen by them)
 */
function pg_classic_page_group_row($p, $group_id)
{
    $group = db_item("SELECT name, image_name, short_description, full_description, keywords, details, code, attributes, parent_id FROM product_groups WHERE id = '" . (int)$group_id . "'");
    return is_array($group) ? $group + array('preorder' => 0) + $p : $p;
}

/**
 * The values the classic product page prints in its own way: the code with a
 * piece for each picture, the description with the out of stock message, and
 * a group's price range.
 *
 * @param array $p           the product's row, or its group's
 * @param int   $group_id    the group shown, 0 for a product
 * @param array $discounted  product id => price with an offer
 * @param array $product_ids the group's products
 * @return array token => value
 */
function pg_classic_page_values($p, $group_id, $discounted, $product_ids)
{
    $product = !$group_id;
    $id = $product ? (int)$p['id'] : (int)$group_id;
    $name = pg_product_store_name($p['short_description'], $p['name']);
    $pictures = pg_shop_item_pictures($p['image_name'], pg_shop_gallery($id, $product), $product);
    $addresses = array();
    foreach (array_merge(array($pictures['image_name']), $pictures['gallery']) as $picture) $addresses[] = pg_product_picture_url($picture, PATH);
    $texts = $product ? pg_shop_picture_texts(array($id)) : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');
    $out = array(
        '__code' => pg_shop_code_with_pictures($p['code'], $addresses, $name, $texts[$id] ?? array()),
        '__description' => (string)$p['full_description'],
        '__details' => pg_rich_text_fit((string)$p['details']),
    );
    if ($product) {
        if ((int)$p['inventory'] === 1 && (int)$p['inventory_quantity'] === 0) {
            if ($p['out_of_stock_message'] != '' && $p['out_of_stock_message'] != '<p></p>') $out['__description'] .= ' ' . $p['out_of_stock_message'];
            elseif ((int)$p['backorder'] !== 1) $out['__description'] .= ' <p>' . h(lang('Out of stock')) . '</p>';
        }
        $item = array('type' => 'product', 'id' => $id, 'price' => $p['price'], 'selection_type' => $p['selection_type']);
        $product_ids = array($id);
    } else {
        $item = array('type' => 'product group', 'id' => $id, 'display_type' => 'select', 'price_range' => get_price_range($id, $discounted));
        // A group's notes are its products': the option script writes them.
        $out += array('__image_url' => $addresses[0], '__image_alt' => $name, '__preorder_label' => '', '__customer_quantity_label' => '');
    }
    $out['__description'] = pg_rich_text_fit($out['__description']);
    $out['__price_formatted'] = get_price_info(array('item' => $item, 'discounted_product_prices' => $discounted)) . pg_withdrawal_exempt_note_html($product_ids);
    return $out;
}

// The lines of a group's products ($lines, one for each of $products) with
// their prices as the classic page prints them; none where the visitor types
// the amount. $base: product id => price before an offer.
function pg_classic_page_line_prices($lines, $products, $base, $discounted)
{
    foreach ($products as $i => $product) {
        $id = (int)$product['id'];
        $lines[$i]['__product_line_price_html'] = ($product['amount_asked'] === '1') ? ''
            : pg_product_price_output($id, $base[$id] ?? 0, isset($discounted[$id]), $discounted[$id] ?? null, 'html');
    }
    return $lines;
}

// The recipients as the classic page lists them: none chosen until the
// visitor picks one. Pure.
function pg_classic_page_recipients($options, $picked)
{
    $html = '';
    foreach ($options as $value => $label) {
        $html .= '<option value="' . h((string)$value) . '"' . (((string)$value === $picked) ? ' selected' : '') . '>' . h((string)$label) . '</option>';
    }
    return $html;
}

// A drawn layout without the marks of its bound elements: the stylesheet of
// the widgets hides an empty one by them, the classic page keeps its place.
// Pure.
function pg_classic_page_unbound($html)
{
    return preg_replace('/ data-pg-bind="[^"]*"/', '', (string)$html);
}

// The cross-sell container of a classic product page's tree. Pure.
function pg_classic_page_is_cross_sell($node)
{
    return ($node['props']['_bindings']['section'] ?? '') === 'cross_sell';
}

/**
 * The scripts of the classic product page: its options
 * (software.init_product_attributes()) and the products bought together
 * (software.cross_sell.init()), for what the tree holds.
 *
 * @param array $page 'attributes', 'rows' (the variants' rows), 'notes' (by
 *                    product id, its preorder_label and
 *                    customer_quantity_label), 'item' (the group's words), 'discounted', 'group_id', 'product_id',
 *                    'page_id', 'cross_sell' (how many, 0 for none)
 * @return string
 */
function pg_classic_page_scripts($page)
{
    $out = '';
    if ($page['attributes']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_choices_classic.php');
        $products = array();
        foreach ($page['rows'] as $row) {
            $id = (int)$row['product_id'];
            if (!isset($products[$id])) {
                $products[$id] = array('id' => (string)$id, 'name' => $row['product_name'], 'short_description' => $row['product_short_desc'],
                    'image_name' => pg_file_script_name($row['product_image']), 'price' => $row['product_price_cents'], 'selection_type' => $row['product_selection_type'],
                    'preorder_label' => $page['notes'][$id]['preorder_label'] ?? '', 'customer_quantity_label' => $page['notes'][$id]['customer_quantity_label'] ?? '', 'attributes' => array())
                    + pg_shop_picture_text_field($id, $row['product_image']);
            }
            if (!empty($row['option_id'])) $products[$id]['attributes'][] = array('id' => $row['attr_id'], 'option_id' => $row['option_id']);
        }
        $js = pg_market_js_products($products, (array)$page['discounted']);
        $drawn = pg_product_choices_drawn($page['attributes']);
        $item = $page['item'];
        $out .= pg_product_choices_script($drawn) . '<script>software.init_product_attributes(' . pg_product_choices_call($drawn, encode_json(array(
            'attributes'                => $drawn,
            'products'                  => array_values($js['products']),
            'default_image_name'        => pg_file_script_name($item['image_name']),
            'default_short_description' => (string)$item['short_description'],
            'default_full_description'  => (string)pg_version_html_answer($item['full_description']),
            'default_details'           => (string)pg_version_html_answer($item['details']),
            'default_code'              => (string)pg_version_html_answer($item['code']),
            'discounted_product_prices' => $js['discounted'],
            'visitor_currency_symbol'   => VISITOR_CURRENCY_SYMBOL,
            'visitor_currency_exchange_rate'   => (string)pg_market_js_rate(),
            'visitor_currency_code_for_output' => VISITOR_CURRENCY_CODE_FOR_OUTPUT,
        ))) . ');</script>';
    }
    if ($page['cross_sell'] > 0) {
        $source = $page['group_id'] ? array('product_group' => array('id' => (string)$page['group_id'])) : array('products' => array(array('id' => (string)$page['product_id'])));
        $out .= '<script>software.load({module: \'cross_sell\', complete: function() { software.cross_sell.init(' . encode_json(array('id' => 'cross-sell') + $source + array(
            'catalog_detail_page' => array('id' => (string)$page['page_id']), 'number_of_items' => (int)$page['cross_sell'], 'attribute_update' => true,
        )) . '); }});</script>';
    }
    return $out;
}

// The address of a card with the page to come back to, as the classic list
// writes it: the product page's back button reads it.
function pg_classic_page_item_url($url)
{
    return ($url === '#' || $url === '') ? $url : $url . ((strpos($url, '?') === false) ? '?' : '&') . 'previous_url_id=' . urlencode(pg_catalog_back_id());
}

// A card's price as the classic list prints it. $item: a product's or a
// group's row with its 'type'; $read: pg_classic_page_groups_read().
function pg_classic_page_price($item, $discounted, $read = null)
{
    if ($item['type'] === 'product group') $item['price_range'] = get_price_range((int)$item['id'], $discounted, $read);
    return (string)get_price_info(array('item' => $item, 'discounted_product_prices' => $discounted));
}

// What the price ranges of the listed groups need, read together.
function pg_classic_page_groups_read($groups)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
    $items = array();
    foreach ($groups as $group) $items[] = array('type' => 'product group', 'id' => $group['id']);
    return pg_catalog_items_read($items)['groups'];
}

/**
 * The browse groups of a catalog as the classic pages list them: one flat
 * list from the catalog's own group down, each moved in by its level, the
 * first of $current marked.
 *
 * @param string $url      the catalog page's address
 * @param int    $root     the catalog's group, 0 for the top one
 * @param array  $current  group ids
 * @param string $anchor   the place on the page the links lead to, '' for none
 * @return string the list's <li> elements
 */
function pg_classic_page_groups($url, $root, $current, $anchor = '')
{
    return pg_classic_page_groups_html(get_product_groups(array('id' => pg_classic_page_root($root), 'display_type' => 'browse', 'status' => 'enabled', 'address' => true)),
        rtrim($url, '/') . '/', '?previous_url_id=' . urlencode(pg_catalog_back_id()) . (($anchor !== '') ? '#' . $anchor : ''), $current);
}

// pg_classic_page_groups() for the groups read. Pure.
function pg_classic_page_groups_html($groups, $url, $query, $current)
{
    $out = '';
    $current = array_map('intval', (array)$current);
    foreach ($groups as $group) {
        $on = in_array((int)$group['id'], $current, true);
        if ($on) $current = array();
        $out .= '<li' . ($on ? ' class="active"' : '') . '><a href="' . h($url . encode_url_path((string)($group['address_name'] ?? '')) . $query) . '"'
            . (!empty($group['level']) ? ' style="padding-left: ' . (2 * (int)$group['level']) . 'em"' : '') . '> ' . h($group['name']) . ' </a></li>';
    }
    return $out;
}

// The group a classic shop page is set to, the shop's top one for 0.
function pg_classic_page_root($group_id)
{
    return ((int)$group_id > 0) ? (int)$group_id : (int)db_value("SELECT id FROM product_groups WHERE parent_id = '0'");
}

// The text searched for by the address a classic shop page took (<page id>_query,
// in older links and a product's keywords), its search box on or not; '' when
// the address gives the widget its own.
function pg_classic_page_old_query($page_id, $search_on)
{
    return ($search_on && isset($_GET['query'])) ? '' : pg_catalog_search_term((int)$page_id, get_layout_type((int)$page_id));
}

// The names a classic shop page's own search form sends: the search box of
// the widget takes their place. Pure.
function pg_classic_page_search_names($page_id)
{
    return array_map(function ($name) use ($page_id) {
        return (int)$page_id . '_' . $name;
    }, array('query', 'submit', 'clear', 'simple_submit', 'simple_clear'));
}

/**
 * What the classic shop page lists on one page: the groups and products of a
 * group in the one order the shop gave them, or a search's best matches.
 *
 * @param int    $group_id
 * @param string $query    the text searched for, '' while browsing
 * @param int    $page
 * @param int    $per_page
 * @return array 'items' (type and id, in order), 'groups' and 'products'
 *               (their ids), 'listed' (on all pages), 'total' (found),
 *               'limited' (a search that found more than it lists), 'cards'
 */
function pg_classic_page_list($group_id, $query, $page, $per_page)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog_pages.php');
    if ($query !== '') {
        $best = pg_catalog_search_best(pg_shop_search_items(get_catalog_search_results($query, $group_id, false), $query));
        $listed = count($best['items']);
        $at = pg_catalog_browse_page((string)$page, $listed, $per_page)['page'];
        return pg_classic_page_list_of(array_slice($best['items'], ($at - 1) * $per_page, $per_page), $listed, $best['total']);
    }
    $browse = pg_catalog_browse_read($group_id, (string)$page, $per_page);
    return pg_classic_page_list_of($browse['rows'], $browse['total'], $browse['total']);
}

// pg_classic_page_list() of the rows read. Pure.
function pg_classic_page_list_of($rows, $listed, $total)
{
    $out = array('items' => array(), 'groups' => array(), 'products' => array(), 'listed' => (int)$listed, 'total' => (int)$total,
        'limited' => $total > $listed, 'cards' => array());
    foreach ($rows as $row) {
        $out['items'][] = array('type' => $row['type'], 'id' => (int)$row['id']);
        $out[($row['type'] === 'product') ? 'products' : 'groups'][] = (int)$row['id'];
    }
    return $out;
}

// The drawn cards of a pg_classic_page_list(), in its order. Pure.
function pg_classic_page_cards($list)
{
    $html = '';
    foreach ($list['items'] as $item) $html .= $list['cards'][$item['type']][$item['id']] ?? '';
    return $html;
}

// The sentence the classic page prints over a search that found more than it
// lists; '' otherwise.
function pg_classic_page_best_note($list, $query)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
    return $list['limited'] ? '<div style="margin-bottom: 1em; font-weight: bold">' . pg_catalog_search_best_text(count($list['items']), $query) . '</div>' : '';
}

/**
 * What the address of a converted product page names, as the classic page
 * reads it: a group of any kind before a product.
 *
 * @return array 'refusal' (pg_catalog_item_refusal()) and 'group_id', 0 for
 *               a product or a refusal
 */
function pg_classic_page_item()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
    $item = get_catalog_item_from_url();
    $refusal = pg_catalog_item_refusal($item);
    return array('refusal' => $refusal, 'group_id' => ($refusal === '' && $item['type'] === 'product group') ? (int)$item['id'] : 0);
}

/**
 * The classic product page's answer for an address that names no item, or one
 * that is off sale: its words, 404 or 410, the link to the shop page and,
 * where the widget's tree holds them, the page's comments under it. Null where
 * no visitor opens the page (pg_converted_page()): the widget says it in its
 * own words.
 *
 * @param string $refusal   pg_catalog_item_refusal()
 * @param string $tree_json
 * @return string|null HTML
 */
function pg_classic_page_refused($refusal, $tree_json)
{
    $words = ($refusal === 'missing') ? lang('This product is no longer in our shop, or its address is not complete.') : lang('This product is not on sale at the moment.');
    $answer = pg_classic_page_gone('catalog_item_view', $words, ($refusal === 'missing') ? 404 : 410);
    if ($answer === null) return null;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php');
    return pg_catalog_gone_answer_html(new liveform('catalog_detail'), $answer) . pg_classic_page_shop_link()
        . ((strpos((string)$tree_json, 'comments_block') !== false) ? '<!--pg-comments-block-->' : '');
}

// The classic shop page's answer for an address that names no group, or one
// that is switched off or off sale; null where it lists the group, and where
// no visitor opens the page.
function pg_classic_page_group_refused()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
    $group = db_item("SELECT id, enabled FROM product_groups WHERE address_name = '" . e(pg_catalog_address_from_page_parameter($_GET['page'] ?? '')) . "'");
    $refusal = pg_catalog_group_refusal($group ?: null, (int)($group['id'] ?? 0), true);
    if ($refusal === '') return null;
    $words = array('missing' => lang('Sorry, the item could not be found.'), 'off' => lang('Sorry, the item is not currently available.'), 'off sale' => lang('This product is not on sale at the moment.'));
    $answer = pg_classic_page_gone('catalog_listing', $words[$refusal], ($refusal === 'missing') ? 404 : 410);
    return ($answer === null || $refusal !== 'off sale') ? $answer : $answer . pg_classic_page_shop_link();
}

// The classic pages' box with $words and its status, the head naming nothing
// of the address; null where no visitor opens the page.
function pg_classic_page_gone($kind, $words, $code)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/converted_page.php');
    if (pg_converted_page($kind) === null) return null;
    pg_sw_item_missing(true, $code);
    return error($words, $code);
}

// The link to the shop under such an answer: the page the classic one links
// to, as a converted shop page keeps its type.
function pg_classic_page_shop_link()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php');
    $shop = pg_page_type_live_row('catalog', 'page_name');
    return pg_catalog_item_gone_link_html($shop ? PATH . encode_url_path((string)$shop['page_name']) : pg_wishlist_widget_shop_url(0));
}

// A product's row with nothing in it, for a group that has no product.
// $columns: the SQL of the columns the page reads.
function pg_classic_page_no_product($columns)
{
    $row = db_item("SELECT $columns FROM (SELECT 1 AS one) AS one LEFT JOIN products ON products.id = 0");
    return is_array($row) ? array_merge(array_map('strval', $row), array('id' => 0)) : null;
}

// The flags of a group's page that has no product: neither a line of one nor
// a way to order it. Pure.
function pg_classic_page_no_product_flags()
{
    return array('has_products' => false, 'no_products' => true, 'has_product_row' => false, 'has_product_choice' => false,
        'no_product_choice' => true, 'has_recipient_choice' => false, 'can_notify' => false);
}
