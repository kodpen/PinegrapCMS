<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the product sources of the lists inside a
// record (widgets_lists.php), drawn in the catalog detail and listing widgets.
//
// Loaded by functions.php through require_once, never on its own.
//
// A product list repeats what one product holds: its images, its attribute
// values, the products bought with it, the contents of a bundle, its
// quantity prices, lines and keywords (the last three in the detail view
// only). The catalog detail and listing
// renderers read the rows of the sources their tree lists
// (pg_sw_list_wanted()) for the products they show and publish them
// (pg_sw_list_publish('product', …)); the finish pass draws each span from
// them, keyed by ^^__id^^ (a group card in a listing reads none:
// pg_sw_list_key_guard()). The rows
// are built here from what the queries return, so the row shape is tested
// without a database.
//
// The crumbs of the catalog path (catalog.crumbs) are the page's, not a
// product's: their own family, keyed by ^^__has_breadcrumb^^ (1 when the
// widget draws a path), so a list of them stands anywhere in the widget.
// So are a listing's active attribute filters (catalog.active_filters),
// keyed by ^^__has_active_attr_filters^^.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The product sources, in the shape of pg_sw_list_sources(). None takes
// an arg: a product list lists what the product shown holds.
function pg_sw_list_product_sources()
{
    return array(
        'product.images' => array(
            'family'       => 'product',
            'key'          => '__id',
            'label'        => lang('Images of the product'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__gallery_url', lang('Image address')),
            ),
        ),
        'product.attributes' => array(
            'family'       => 'product',
            'key'          => '__id',
            'label'        => lang('Attributes of the product'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__attr_name', lang('Attribute')),
                array('__attr_value', lang('Attribute value')),
            ),
        ),
        'product.related' => array(
            'family'       => 'product',
            'key'          => '__id',
            'label'        => lang('Products bought together'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__related_name', lang('Product ID / SKU')),
                array('__related_short_description', lang('Product name (shown in the store)')),
                array('__related_url', lang('Product address')),
                array('__related_image_url', lang('Image address')),
                array('__related_price', lang('Price')),
                array('__related_original_price', lang('Price before the discount')),
                array('__related_reference_price', lang('Price before the discount (the reference price rule, with symbol)')),
                array('__related_reference_label', lang('Reference price label (e.g. lowest price of the last 30 days)')),
            ),
        ),
        'product.bundle_items' => array(
            'family'       => 'product',
            'key'          => '__id',
            'label'        => lang('Contents of the bundle'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__bundle_item_name', lang('Product ID / SKU')),
                array('__bundle_item_short_description', lang('Product name (shown in the store)')),
                array('__bundle_item_quantity', lang('Quantity in the bundle')),
                array('__bundle_item_url', lang('Product address')),
                array('__bundle_item_image_url', lang('Image address')),
            ),
        ),
        'product.quantity_prices' => array(
            'family'       => 'product',
            'key'          => '__id',
            'label'        => lang('Quantity prices'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__qty_break_quantity', lang('Smallest quantity')),
                array('__qty_break_price', lang('Price of one piece')),
                array('__qty_break_label', lang('Quantity and price')),
            ),
        ),
        // The catalog detail's opened parts (pg_civ_part()); the renderer
        // files their rows from what it has read, not
        // pg_sw_list_product_read().
        'product.lines' => array(
            'family'       => 'product',
            'key'          => '__id',
            'label'        => lang('Product lines'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__product_line_name', lang('Product name (shown in the store)')),
                array('__product_line_price_html', lang('Price (HTML)')),
                array('__product_line_stock', lang('Out of stock message')),
                array('__product_line_preorder', lang('Pre-order note')),
            ),
        ),
        'product.keywords' => array(
            'family'       => 'product',
            'key'          => '__id',
            'label'        => lang('Keywords of the product'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__keyword_text', lang('Keyword')),
                array('__keyword_url', lang('Address of its search')),
            ),
        ),
    );
}

// The rows of an images list: the product's main image first, then its
// other images in the order given, each address once. $main: the
// product's image_name; $extra: its other file names, as
// pg_product_more_images() gives them.
function pg_sw_list_product_image_rows($main, $extra)
{
    $base  = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $names = array((string)$main);
    foreach (is_array($extra) ? $extra : array() as $name) $names[] = (string)$name;
    $out  = array();
    $seen = array();
    foreach ($names as $name) {
        if (trim($name) === '' || isset($seen[$name])) continue;
        $seen[$name] = true;
        $url = pg_product_picture_url($name, $base);
        if ($url !== '') $out[] = array('__gallery_url' => $url);
    }
    return $out;
}

// The rows of an attributes list from the product's attribute rows (name,
// label, option_label, no_value, sort_order): the attribute's label (its
// name without one) and the option the product has, in the order the
// product's attributes were given (products_attributes_xref.sort_order, as
// the product builder, the feeds and the API keep it), rows of the same
// order as given. An option marked as no value, and an empty one, give no
// row. A quality with dots or small pictures beside its words (option_html)
// gives them as attr_value_drawn (pg_sw_lists_draw_values()).
function pg_sw_list_product_attr_rows($rows)
{
    $rows = array_values(is_array($rows) ? $rows : array());
    $keys = array_keys($rows);
    // A stable sort: usort() keeps no order between equal rows before PHP 8.
    usort($keys, function ($a, $b) use ($rows) {
        $sa = (is_array($rows[$a]) && isset($rows[$a]['sort_order'])) ? (int)$rows[$a]['sort_order'] : 0;
        $sb = (is_array($rows[$b]) && isset($rows[$b]['sort_order'])) ? (int)$rows[$b]['sort_order'] : 0;
        return ($sa !== $sb) ? ($sa < $sb ? -1 : 1) : ($a < $b ? -1 : ($a > $b ? 1 : 0));
    });
    $out = array();
    foreach ($keys as $key) {
        $row = $rows[$key];
        if (!is_array($row) || !empty($row['no_value'])) continue;
        $value = isset($row['option_label']) ? trim((string)$row['option_label']) : '';
        if ($value === '') continue;
        $label = pg_product_attribute_title(isset($row['label']) ? $row['label'] : '', isset($row['name']) ? $row['name'] : '');
        $out[] = array('__attr_name' => $label, '__attr_value' => $value)
            + (isset($row['option_html']) ? array('attr_value_drawn' => (string)$row['option_html']) : array());
    }
    return $out;
}

// The dots and small pictures of the qualities among some products' option
// rows (pg_product_several_rows()), of the kinds color and swatch: option id
// => HTML that stands before its word. No query without such a quality.
function pg_sw_list_product_quality_marks($by_product)
{
    $qualities = array();
    foreach (array_flip(pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_QUALITY)) as $aid => $i) {
        if (in_array(pg_product_attribute_setting($aid)['kind'], array(PG_ATTRIBUTE_KIND_COLOR, PG_ATTRIBUTE_KIND_SWATCH), true)) $qualities[$aid] = array('options' => array());
    }
    if (!$qualities) return array();
    foreach ((array)$by_product as $rows) {
        foreach ((array)$rows as $row) {
            if (isset($qualities[(int)$row['attribute_id']])) $qualities[(int)$row['attribute_id']]['options'][(int)$row['option_id']] = true;
        }
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_choice.php');
    $marks = array();
    foreach (pg_product_attribute_looks($qualities) as $look) {
        foreach ($look['options'] as $oid => $option) {
            $mark = pg_product_attribute_option_mark($look['kind'], $option, defined('OUTPUT_PATH') ? OUTPUT_PATH : '/', true);
            if ($mark !== '') $marks[$oid] = $mark;
        }
    }
    return $marks;
}

// The rows of a related products list from the cross-sell items
// (_civ_get_cross_sell_items(): the products ordered with this one, else
// those of its groups). The prices are plain text: the price paid, the
// sticker price only when a discount applies, and the price before the
// discount with its words (_civ_xsell_with_references(), '' for none). pg_visitor_money()
// writes them with the currency sign as stored, an entity for some
// (&#8378;, &euro;); the sign itself is kept, since the list pass escapes
// every row value once and an entity would show as its text.
function pg_sw_list_product_related_rows($items)
{
    $out = array();
    foreach (is_array($items) ? $items : array() as $it) {
        if (!is_array($it) || empty($it['id'])) continue;
        $out[] = array(
            '__related_name'              => isset($it['name']) ? (string)$it['name'] : '',
            '__related_short_description' => pg_product_store_name($it['short_description'] ?? '', $it['name'] ?? ''),
            '__related_url'               => isset($it['url']) ? (string)$it['url'] : '#',
            '__related_image_url'         => isset($it['image_url']) ? (string)$it['image_url'] : '',
            '__related_price'             => isset($it['price_formatted'])
                ? html_entity_decode((string)$it['price_formatted'], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                    . ((($it['unit_price'] ?? '') === '') ? '' : ' (' . html_entity_decode((string)$it['unit_price'], ENT_QUOTES | ENT_HTML5, 'UTF-8') . ')')
                    . (empty($it['tax_note']) ? '' : ' ' . lang('Tax included')) : '',
            '__related_original_price'    => (!empty($it['has_discount']) && isset($it['original_price_formatted']))
                ? html_entity_decode((string)$it['original_price_formatted'], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '',
            '__related_reference_price'   => isset($it['reference_price']) ? (string)$it['reference_price'] : '',
            '__related_reference_label'   => isset($it['reference_label']) ? (string)$it['reference_label'] : '',
        );
    }
    return $out;
}

// The rows of a bundle contents list from the bundle's components
// (pg_bundle_contents_of()), in the bundle's order: name, short
// description, how many of it the bundle holds, its address on the detail
// page ($url_prefix ending in '/', '' for none: '#') and its main image.
// A component switched off is sold inside the bundle all the same, so it is
// listed by its name and quantity alone: its page is not open to the
// visitor, so its address is not drawn as a link ('unlinked',
// pg_sw_lists_unlink()), it has no image, and its name stands for its code.
function pg_sw_list_product_bundle_rows($items, $url_prefix)
{
    $base = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $out  = array();
    foreach (is_array($items) ? $items : array() as $it) {
        if (!is_array($it) || empty($it['product_id'])) continue;
        $off     = isset($it['enabled']) && (string)$it['enabled'] !== '1';
        $name    = pg_product_store_name($it['short_description'] ?? '', $it['name'] ?? '');
        $address = isset($it['address_name']) ? (string)$it['address_name'] : '';
        $image   = isset($it['image_name']) ? (string)$it['image_name'] : '';
        $row = array(
            '__bundle_item_name'              => $off ? $name : (isset($it['name']) ? (string)$it['name'] : ''),
            '__bundle_item_short_description' => $name,
            '__bundle_item_quantity'          => (string)max(1, (int)(isset($it['quantity']) ? $it['quantity'] : 1)),
            '__bundle_item_url'               => $off ? '' : (((string)$url_prefix !== '' && $address !== '') ? $url_prefix . encode_url_path($address) : '#'),
            '__bundle_item_image_url'         => $off ? '' : pg_product_picture_url($image, $base),
        );
        if ($off) $row['unlinked'] = '__bundle_item_url';
        $out[] = $row;
    }
    return $out;
}

// The rows of a quantity prices list from the product's breaks
// (pg_offer_quantity_breaks(): quantity, price in minor units), in their
// order: the smallest quantity, the price of one piece as text and the
// sentence "10 or more: each for …". The price is written as the product
// page writes its own (pg_shown_money_text()), the sign as a character:
// the list pass escapes every row value once. $symbol null is the
// visitor's currency.
function pg_sw_list_product_quantity_price_rows($breaks, $symbol = null)
{
    $out = array();
    foreach (is_array($breaks) ? $breaks : array() as $b) {
        if (!is_array($b) || empty($b['quantity'])) continue;
        $quantity = (int)$b['quantity'];
        $price    = pg_shown_money_text((int)(isset($b['price']) ? $b['price'] : 0), $symbol);
        $out[] = array(
            '__qty_break_quantity' => (string)$quantity,
            '__qty_break_price'    => $price,
            '__qty_break_label'    => lang(array('string' => '{var:1} or more: each for {var:2}', 'vars' => array($quantity, $price))),
        );
    }
    return $out;
}

// What a catalog renderer publishes for the products it shows ($products:
// rows with their id and image_name): source => product id => rows, for
// each source in $sources (source => true). One query per source for all
// the products, but the products bought together: one cross-sell lookup
// per product (only the detail view offers them). $detail_page_id is the
// page a related product links to (0: none, as the cross-sell block); a
// bundle's component links to it too, else to the site's detail page.
// $bundles (bundle id => contents, pg_bundle_contents_of()) is what the
// renderer already read for the bundle tokens; null reads it here.
function pg_sw_list_product_read($products, $sources, $detail_page_id = 0, $bundles = null)
{
    $out   = array();
    $main  = array();
    $price = array();
    foreach (is_array($products) ? $products : array() as $p) {
        $pid = (is_array($p) && isset($p['id'])) ? (int)$p['id'] : 0;
        if ($pid > 0) {
            $main[$pid]  = isset($p['image_name']) ? (string)$p['image_name'] : '';
            $price[$pid] = isset($p['price']) ? (int)$p['price'] : 0;
        }
    }
    if (!$main || !is_array($sources)) return $out;
    $ids = implode(',', array_keys($main));

    if (isset($sources['product.images'])) {
        $by = pg_product_more_images(array_keys($main));
        // No picture whose file was deleted, asked once for the products.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
        $covers = array();
        foreach ($main as $pid => $image) $covers[$pid] = array('id' => $pid, 'image_name' => $image);
        $covers = pg_product_rows_pictures_shown($covers, 'image_name', $by);
        foreach ($covers as $pid => $cover) {
            $out['product.images'][$pid] = array_slice(pg_sw_list_product_image_rows($cover['image_name'], isset($by[$pid]) ? $by[$pid] : array()), 0, 100);
        }
    }
    if (isset($sources['product.attributes'])) {
        // An attribute the product has several options of is one row.
        $by    = pg_product_several_rows(array_keys($main));
        $marks = pg_sw_list_product_quality_marks($by);
        foreach (array_keys($main) as $pid) {
            $out['product.attributes'][$pid] = array_slice(pg_sw_list_product_attr_rows(pg_product_several_fold_rows(isset($by[$pid]) ? $by[$pid] : array(), $marks)), 0, 100);
        }
    }
    // The price before the discount of every related card is read once,
    // for all the products' cards together (pg_price_reference_page()).
    if (isset($sources['product.related'])) {
        $related = array();
        $ref_items = array();
        foreach (array_keys($main) as $pid) {
            $related[$pid] = _civ_get_cross_sell_items($pid, (int)$detail_page_id, 12, false);
            $ref_items += _civ_xsell_reference_items($related[$pid]);
        }
        $references = $ref_items ? pg_price_reference_page($ref_items) : array();
        $currency = defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '$';
        foreach ($related as $pid => $items) {
            $out['product.related'][$pid] = pg_sw_list_product_related_rows(_civ_xsell_with_references($items, $references, $currency));
        }
    }
    if (isset($sources['product.bundle_items'])) {
        if ($bundles === null) $bundles = pg_bundle_contents_of(array_keys(pg_bundle_ids_among(array_keys($main))));
        // The contents of all the bundles as one list, so their pictures are
        // asked once: none whose file was deleted.
        $parts = array();
        foreach ((array)$bundles as $pid => $rows) {
            foreach ((array)$rows as $row) $parts[] = array('bundle_of' => $pid) + (array)$row;
        }
        $bundles = array();
        foreach (pg_shop_rows_pictures($parts, 'product_id') as $row) $bundles[$row['bundle_of']][] = $row;
        $page   = $bundles ? pg_sw_catalog_detail_page_name((int)$detail_page_id) : '';
        $prefix = ($page !== '') ? (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . encode_url_path($page) . '/' : '';
        foreach (array_keys($main) as $pid) {
            $out['product.bundle_items'][$pid] = isset($bundles[$pid]) ? pg_sw_list_product_bundle_rows($bundles[$pid], $prefix) : array();
        }
    }
    // The visitor's own price is the list price, or a member's agreed
    // price where the ERP gives one: a break must be cheaper than it.
    if (isset($sources['product.quantity_prices'])) {
        $member = pg_erp_member_prices();
        pg_market_prices_read(array_keys($price));
        foreach ($price as $pid => $list) {
            $own = (isset($member[$pid]['price']) && (int)$member[$pid]['price'] < $list) ? (int)$member[$pid]['price'] : $list;
            $out['product.quantity_prices'][$pid] = pg_sw_list_product_quantity_price_rows(pg_offer_quantity_breaks($pid, $list, $own));
        }
    }
    return $out;
}

// The crumbs source, in the shape of pg_sw_list_sources(): the catalog
// path the detail and listing widgets draw as a breadcrumb.
function pg_sw_list_crumb_sources()
{
    return array(
        'catalog.crumbs' => array(
            'family'       => 'crumbs',
            'key'          => '__has_breadcrumb',
            'label'        => lang('Crumbs of the catalog path'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__crumb_label', lang('Crumb')),
                array('__crumb_url', lang('Crumb address')),
                array('__crumb_kind', lang('Kind of crumb (link, text, active)')),
            ),
        ),
    );
}

// The active filter source, in the shape of pg_sw_list_sources(): the
// attribute filters a catalog listing applies, each a chip whose link
// drops it, keyed by ^^__has_active_attr_filters^^ (1 when there are any),
// so a list of them stands anywhere in the listing.
function pg_sw_list_active_filter_sources()
{
    return array(
        'catalog.active_filters' => array(
            'family'       => 'filter_chips',
            'key'          => '__has_active_attr_filters',
            'label'        => lang('Active attribute filters'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__filter_chip_label', lang('Filter (attribute: option)')),
                array('__filter_chip_url', lang('Address without the filter')),
            ),
        ),
    );
}

// One active filter: its words ("Colour: Red") and the address of the
// listing without it.
function pg_sw_list_active_filter_row($label, $url)
{
    return array(
        '__filter_chip_label' => (string)$label,
        '__filter_chip_url'   => (string)$url,
    );
}

// The active attribute filters of a listing ($active: attribute id =>
// option id) as rows, in that order: the attribute's label and the
// option's from $available (attribute id => attr_label, options of
// option_id and option_label), "Attribute" and "#<option id>" for one
// not read; $url_without(attribute id) gives the address without it. Both
// come in the page's language, as the joined line has no translation.
function pg_sw_list_active_filter_rows($active, $available, $url_without)
{
    $out = array();
    foreach (is_array($active) ? $active : array() as $aid => $oid) {
        $attr  = isset($available[$aid]) ? $available[$aid] : null;
        // A range or a tick has its words whole (pg_catalog_range_chip()).
        if (isset($attr['chip'])) {
            $out[] = pg_sw_list_active_filter_row($attr['chip'], call_user_func($url_without, $aid));
            continue;
        }
        $label = $attr ? pg_product_attribute_title_alone($attr['attr_label']) : lang('Attribute');
        $opt   = '';
        foreach ($attr ? $attr['options'] : array() as $o) {
            if ((int)$o['option_id'] === (int)$oid) {
                $opt = pg_tr_data_text($o['option_label'], 'text', 'option');
                break;
            }
        }
        if ($opt === '') $opt = '#' . $oid;
        $out[] = pg_sw_list_active_filter_row($label . ': ' . $opt, call_user_func($url_without, $aid));
    }
    return $out;
}

// One crumb: its words, its address ('' for none) and its kind: 'link'
// (a link), 'text' (words without a link) or 'active' (where the visitor
// is).
function pg_sw_list_crumb_row($label, $url, $kind)
{
    return array(
        '__crumb_label' => (string)$label,
        '__crumb_url'   => (string)$url,
        '__crumb_kind'  => (string)$kind,
    );
}

// The crumbs of a catalog listing: "Main Catalog" linking to the listing's
// root, each group between the root and the open group ($groups, root
// side first: id, name, address_name) linking to its own view, the open
// group last as where the visitor is. At the root, "Main Catalog" alone is
// where the visitor is.
function pg_sw_list_crumb_rows_listing($groups, $root_url, $group_link_base)
{
    $groups = array_values(is_array($groups) ? $groups : array());
    if (!$groups) return array(pg_sw_list_crumb_row(lang('Main Catalog'), '', 'active'));
    $out  = array(pg_sw_list_crumb_row(lang('Main Catalog'), $root_url, 'link'));
    $last = count($groups) - 1;
    foreach ($groups as $i => $g) {
        $name = isset($g['name']) ? $g['name'] : '';
        if ($i === $last) {
            $out[] = pg_sw_list_crumb_row($name, '', 'active');
            continue;
        }
        $url = !empty($g['address_name']) ? $group_link_base . encode_url_path((string)$g['address_name']) : $root_url;
        $out[] = pg_sw_list_crumb_row($name, $url, 'link');
    }
    return $out;
}

// The crumbs of a catalog detail view: "Main Catalog" (a link to the
// catalog page when there is one), the product's groups root side first
// ($groups: id, name, address_name; a link to the group's view on the
// catalog page when both are known, else words), then the product's
// $product_name (null: none) as where the visitor is. On a group shown as
// one product ($on_group) that group is where the visitor is and no
// product follows. $root_label (the widget's catalog_root_label, already
// translated) replaces "Main Catalog" when it is not blank, so a catalog
// page called Tickets is named as such.
function pg_sw_list_crumb_rows_item($groups, $catalog_root_url, $on_group, $product_name, $root_label = '')
{
    $catalog_root_url = (string)$catalog_root_url;
    $root_label = trim((string)$root_label);
    if ($root_label === '') $root_label = lang('Main Catalog');
    $out = array(pg_sw_list_crumb_row($root_label, $catalog_root_url, $catalog_root_url !== '' ? 'link' : 'text'));
    $groups = array_values(is_array($groups) ? $groups : array());
    $last = count($groups) - 1;
    foreach ($groups as $i => $g) {
        $name = isset($g['name']) ? $g['name'] : '';
        $url  = ($catalog_root_url !== '' && !empty($g['address_name']))
              ? $catalog_root_url . '/' . encode_url_path((string)$g['address_name']) : '';
        if ($on_group && $i === $last) $out[] = pg_sw_list_crumb_row($name, '', 'active');
        elseif ($url !== '') $out[] = pg_sw_list_crumb_row($name, $url, 'link');
        else $out[] = pg_sw_list_crumb_row($name, '', 'text');
    }
    if (!$on_group && $product_name !== null) $out[] = pg_sw_list_crumb_row($product_name, '', 'active');
    return $out;
}
