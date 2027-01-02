<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The system widgets of the catalog: listing, item view, breadcrumb, cross-sell, RSS and JSON-LD.
//
// Loaded by pg_widget_load('catalog') (includes/fn/widget_load.php), never on
// its own. PG_FUNCTIONS_DIR is the software directory.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Render a system widget's catalog_listing — products from a single product_group
// (or all groups when product_group_id = 0). Loop-area aware, mirrors the structure
// of _render_system_widget_form_list:
//
//   1. _split_widget_tree pulls the loop_area out of the tree (replaced by a marker).
//   2. Static portion renders ONCE.
//   3. Loop_area's children are compiled into a per-product template; each product
//      gets a clone with ^^token^^ placeholders replaced.
//   4. Accumulated loop output replaces the marker in the static HTML.
//
// Token palette (per-product, expanded vs form_list_view to cover the products schema):
//
//   Basic:       ^^__id^^, ^^__name^^, ^^__short_description^^, ^^__description^^,
//                ^^__address_name^^, ^^__detail_url^^, ^^__sort_order^^,
//                ^^__created_at^^, ^^__updated_at^^
//   Price:       ^^__price^^, ^^__price_formatted^^
//   Image:       ^^__image_url^^, ^^__image_alt^^, ^^__thumbnail_url^^,
//                ^^__gallery_count^^
//   Stock:       ^^__inventory_tracked^^, ^^__inventory_quantity^^,
//                ^^__quantity_available^^, ^^__backorder^^, ^^__out_of_stock^^,
//                ^^__out_of_stock_label^^, ^^__out_of_stock_message^^
//   Identity:    ^^__sku^^ (=mpn), ^^__mpn^^, ^^__gtin^^, ^^__brand^^,
//                ^^__manufacturer^^ (alias of brand)
//   Physical:    ^^__weight^^ (the site's unit, bare), ^^__weight_with_unit^^,
//                ^^__shippable^^, ^^__taxable^^
//   Group:       ^^__category_id^^, ^^__category_name^^, ^^__featured^^, ^^__is_new^^
//   Custom:      ^^__custom_field_1^^ … ^^__custom_field_4^^
//   Reward/SEO:  ^^__reward_points^^, ^^__seo_score^^
//   Reviews:     ^^__rating_avg^^, ^^__rating_count^^ ('' without a verified,
//                starred review); "Show only when" has_rating / no_rating
//                per card (_pg_catalog_card_templates())
//   Bundle:      ^^__is_bundle^^ (1/0), ^^__bundle_saving_formatted^^ (''
//                without a saving); "Show only when" is_bundle /
//                has_bundle_saving; contents: the product.bundle_items list
//
// Group-context tokens (featured, is_new, sort_order) are populated from
// products_groups_xref. When product_group_id = 0 (all products), they are
// resolved from the FIRST xref row (lowest product_group id) — Phase 1
// trade-off; later phases can expose per-group context if needed.
//
// URL parameters (shared with form_list_view):  page_number, query

/**
 * The catalog listing's search condition over some columns, with the values
 * written in (the listing's count and page queries and the sub-group cards
 * are built as text): the word found in any of the columns, with I, İ, ı and
 * i as one letter (pg_list_search_where(), the rule of the site search and
 * the panel lists). Pure apart from e(), which adds slashes without a
 * connection.
 *
 * @param string $search_query
 * @param array  $columns SQL columns, written into the query as they are
 * @param string $charset pg_list_search_connection_charset(); '' leaves out the fold
 * @return string '(… OR …)'
 */
function pg_catalog_listing_search_sql($search_query, array $columns, $charset)
{
    return pg_list_search_filled(pg_list_search_where(array(pg_list_search_phrase($search_query)), $columns, array(), (string) $charset));
}

/**
 * The products that hold one text of the listing's search: in the source's
 * columns or, on a page in another language, in what the page shows. Pure
 * apart from e().
 *
 * @param string $term
 * @param array  $columns
 * @param string $charset
 * @param array  $shown   pg_tr_search_shop(), empty in the source language
 * @return string '(… OR …)'
 */
function pg_catalog_search_term_sql($term, array $columns, $charset, array $shown)
{
    $sql = pg_catalog_listing_search_sql($term, $columns, $charset);
    $term = pg_list_search_phrase($term);
    $more = '';

    if (!empty($shown[$term]['products'])) {
        $more .= ' OR products.id IN (' . implode(',', $shown[$term]['products']) . ')';
    }

    if (!empty($shown[$term]['options'])) {
        $more .= ' OR products.id IN (SELECT search_shown.product_id FROM products_attributes_xref AS search_shown'
            . ' WHERE search_shown.option_id IN (' . implode(',', $shown[$term]['options']) . '))';
    }

    return ($more === '') ? $sql : '(' . $sql . $more . ')';
}

/**
 * The products the listing's search finds: the whole text or, where several
 * words are typed, every word (pg_product_search_where()), each of them in
 * the source's columns or in what the page shows, so a brand and a
 * translated word find a product together. Pure apart from e().
 *
 * @param string $search_query
 * @param array  $columns
 * @param string $charset
 * @param array  $shown   pg_tr_search_shop(), empty in the source language
 * @return string '(…)'
 */
function pg_catalog_product_search_sql($search_query, array $columns, $charset, array $shown)
{
    if (!$shown) {
        return pg_list_search_filled(pg_product_search_where($search_query, $columns, $charset));
    }

    $sql = pg_catalog_search_term_sql($search_query, $columns, $charset, $shown);
    $words = array();

    foreach (pg_product_search_words($search_query) as $word) {
        $words[] = pg_catalog_search_term_sql($word, $columns, $charset, $shown);
    }

    return $words ? '(' . $sql . ' OR (' . implode(' AND ', $words) . '))' : $sql;
}

/**
 * The query of the groups directly under a group that the Catalog widget
 * lists: switched on, in their own order. A variant set with every variant
 * off sale is left out, as its link answers 404. Pure.
 *
 * @param int|int[] $parent_id a group, or several read together
 * @param string    $columns   the columns read, of product_groups
 * @param string    $and       a further condition on product_groups, or ''
 * @return string SQL
 */
function pg_catalog_child_groups_sql($parent_id, $columns, $and = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');

    return "SELECT $columns
        FROM product_groups
        WHERE product_groups.parent_id " . (is_array($parent_id) ? 'IN (' . implode(',', array_map('intval', $parent_id)) . ')' : "= '" . (int)$parent_id . "'") . "
          AND product_groups.enabled = 1
          AND " . pg_catalog_set_on_sale_sql() . (($and !== '') ? "
          AND " . $and : '') . "
        ORDER BY product_groups.sort_order ASC, product_groups.name ASC" . (is_array($parent_id) ? ', product_groups.id ASC' : '');
}

/**
 * The query of the products in the trees under the listing's group cards, one
 * row per group a product sits in. With the listing's filter conditions it
 * reads the products that meet them, which is what the product list shows in
 * those groups; without a filter it feeds the cards' price ranges alone and
 * leaves out the donations, unless the list reads them for its sets
 * (_pg_catalog_range_rows()); the type is read where donations may be among
 * the rows. The table is named `products`, as the conditions expect. Pure.
 *
 * @param array  $subtree    card's group id => ids of its tree (_pg_catalog_group_subtree_ids())
 * @param string $filter_sql the product list's filters, ' AND …', or ''
 * @param bool   $donations  read the donations without a filter too
 * @return string SQL
 */
function pg_catalog_card_products_sql($subtree, $filter_sql = '', $donations = false)
{
    $group_ids = array();
    foreach ((array)$subtree as $ids) {
        foreach ((array)$ids as $id) $group_ids[(int)$id] = true;
    }

    return "SELECT xref.product_group AS gid, products.id AS pid, products.price AS price"
        . (($filter_sql !== '' || $donations) ? ', products.selection_type AS selection_type' : '') . "
        FROM products_groups_xref xref
        INNER JOIN products ON products.id = xref.product
        WHERE xref.product_group IN (" . ($group_ids ? implode(',', array_keys($group_ids)) : '0') . ")
          AND products.enabled = 1
          " . (($filter_sql !== '' || $donations) ? $filter_sql : "AND products.selection_type != 'donation'");
}

/**
 * The cards whose tree holds at least one of the products read. Pure.
 *
 * @param array $subtree card's group id => ids of its tree
 * @param array $rows    rows of pg_catalog_card_products_sql()
 * @return int[]
 */
function pg_catalog_groups_with_match($subtree, $rows)
{
    $matched = array();
    foreach ((array)$rows as $row) $matched[(int)$row['gid']] = true;

    $kept = array();
    foreach ((array)$subtree as $root => $ids) {
        foreach ((array)$ids as $id) {
            if (isset($matched[(int)$id])) {
                $kept[] = (int)$root;
                break;
            }
        }
    }
    return $kept;
}

// ============================================================================
// Recursive helper: build a nested <ul>/<li> tree of product_groups starting
// at $parent_id. Used by both the new `group_tree` binding section and the
// (legacy) `^^__group_tree_html^^` token. Walks the tree depth-first; each
// row becomes one <li> with the group's display URL inside an <a>.
//
// The tree is scoped to the widget's "world": the caller passes
// $parent_id = configured root (or 0 for global top-level), and recursion
// only descends into that subtree. Ancestors above the configured root are
// intentionally invisible — outside the widget's world.
//
// Active group is highlighted with both an `.active` class on <li> and a
// `.fw-bold` class on the <a> (Bootstrap utility classes — designer can
// re-skin via custom CSS).
//
// Depth cap of 6 prevents infinite recursion if cycles ever appear in the
// data (shouldn't, but defensive).
// ============================================================================
function _pg_render_catalog_group_tree($parent_id, $listing_path_base, $listing_root_url, $active_group_id, $detail_url_prefix, $depth = 0, $filter_query = '')
{
    $levels = _pg_catalog_group_tree_read((int)$parent_id, 6 - $depth);
    $draw = function ($group_id, $depth) use (&$draw, $levels, $listing_path_base, $active_group_id, $detail_url_prefix, $filter_query) {
        if ($depth > 6 || empty($levels[$group_id])) return '';
        return pg_catalog_group_tree_level($levels[$group_id], $listing_path_base, $active_group_id, $detail_url_prefix, $depth, $draw, $filter_query);
    };
    return $draw((int)$parent_id, $depth);
}

// The groups the tree draws under $parent_id, a query a level down to $depth
// levels below the first: group id => its rows, without those closed to the
// visitor.
function _pg_catalog_group_tree_read($parent_id, $depth)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
    $levels = array();
    $parents = array($parent_id);
    for (; $depth >= 0 && $parents; $depth--) {
        $next = array();
        foreach ($parents as $id) $levels[$id] = array();
        foreach (array_chunk($parents, 1000) as $ids) {
            foreach ((array)db_items(pg_catalog_child_groups_sql($ids, 'id, name, address_name, display_type, parent_id')) as $r) {
                if (pg_catalog_closed_below($r['parent_id'], $r['id'])) continue;
                $levels[(int)$r['parent_id']][] = $r;
                // A parent_id ring: a group is read once.
                if (!isset($levels[(int)$r['id']])) $next[] = (int)$r['id'];
            }
        }
        $parents = $next;
    }
    return $levels;
}

/**
 * One level of the catalog's group tree: a <ul> of $rows, each group a <li>
 * with its link and, inside it, the markup $children returns for it (the
 * next level, or ''). Browse groups open on the listing page
 * ($listing_path_base), select groups on the detail page; the active group
 * is marked. Pure: the designer canvas draws its twin (_sdCatalogGroupTreeHtml()).
 *
 * @param array    $rows              id, name, address_name, display_type
 * @param string   $listing_path_base the listing page's address, ending in '/'
 * @param int      $active_group_id   the group the visitor is in
 * @param string   $detail_url_prefix the detail page's address, or ''
 * @param int      $depth             0 for the top level
 * @param callable $children          function ($group_id, $depth): string
 * @param string   $filter_query      the filter a browse group opens under (pg_catalog_group_filter_query())
 * @return string
 */
function pg_catalog_group_tree_level($rows, $listing_path_base, $active_group_id, $detail_url_prefix, $depth, $children, $filter_query = '')
{
    $lvl_cls = ($depth === 0) ? 'pg-sw-cl-tree pg-sw-cl-tree-root list-unstyled mb-0' : 'pg-sw-cl-tree-sub list-unstyled ms-3';
    $out = '<ul class="' . $lvl_cls . '">';
    foreach ($rows as $r) {
        // URL: browse → the group on the listing page $listing_path_base
        //      points at (this page, or the target page in 'page' mode);
        //      select → variant-chooser detail page.
        $url = '#';
        if ($r['display_type'] === 'browse' && !empty($r['address_name'])) {
            $url = pg_catalog_group_link($listing_path_base . encode_url_path((string)$r['address_name']), $filter_query);
        } elseif ($r['display_type'] === 'select' && $detail_url_prefix !== '' && !empty($r['address_name'])) {
            $url = $detail_url_prefix . encode_url_path((string)$r['address_name']);
        }
        $is_active = ((int)$r['id'] === (int)$active_group_id);
        $out .= '<li class="pg-sw-cl-tree-item' . ($is_active ? ' active' : '') . '">';
        $out .= '<a href="' . h($url) . '" class="text-decoration-none' . ($is_active ? ' fw-bold' : '') . '">'
              . h($r['name']) . '</a>';
        $out .= (string)$children((int)$r['id'], $depth + 1);
        $out .= '</li>';
    }
    $out .= '</ul>';
    return $out;
}

/**
 * The filter a visitor chose in the catalog listing, as the query string its
 * links to groups carry. Built from the values the listing read and checked,
 * so nothing else of the address (page number, search text, a filter the
 * widget does not offer) goes along. Pure.
 *
 * @param float|null $pmin  pg_catalog_price_filter_amount()
 * @param float|null $pmax  the same
 * @param bool|null  $stock "In stock only" as the visitor set it, null when it was not touched
 * @param array      $attrs attribute id => option id, or a range ("10..25", catalog_list_range.php)
 * @param string     $sort  the sort key, or ''
 * @return string           unescaped, without '?'; '' for no filter
 */
function pg_catalog_group_filter_query($pmin, $pmax, $stock, $attrs, $sort)
{
    $params = array();
    foreach (array('pmin' => $pmin, 'pmax' => $pmax) as $name => $amount) {
        // With a point and no thousands mark, whatever the page's language is.
        if ($amount !== null) $params[$name] = number_format($amount, (round($amount) == $amount) ? 0 : 2, '.', '');
    }
    if ($stock !== null) $params['stock'] = $stock ? '1' : '0';
    foreach ($attrs as $attribute_id => $chosen) $params['pg_attr_' . (int)$attribute_id] = $chosen;
    if ((string)$sort !== '') $params['sort'] = (string)$sort;
    return http_build_query($params, '', '&');
}

/**
 * A group's address on a listing page (/shop/shoes, or /?cat=shoes on the
 * home page) with the filter it opens under. Pure.
 *
 * @param string $url          the address, unescaped
 * @param string $filter_query pg_catalog_group_filter_query()
 * @return string
 */
function pg_catalog_group_link($url, $filter_query)
{
    if ($filter_query === '') return $url;
    return $url . ((strpos($url, '?') === false) ? '?' : '&') . $filter_query;
}

/**
 * Whether a Catalog List draws its sort box: the widget has it on and lists
 * products that can stand in another order, so more than one. Pure.
 *
 * @param bool $enabled     the widget's setting
 * @param bool $no_products the list draws no product
 * @param int  $count       the products found, variant sets and groups not counted
 * @return bool
 */
function pg_catalog_sort_shown($enabled, $no_products, $count)
{
    return $enabled && !$no_products && ((int) $count > 1);
}

/**
 * The value of ?stock= a click on "In stock only" asks for: '' where the
 * widget's default already is what the click wants. Pure.
 *
 * @param bool $active  whether only stocked products are shown now
 * @param bool $default whether the widget shows only those by itself
 * @return string '1', '0' or ''
 */
function pg_catalog_stock_toggle_value($active, $default)
{
    if ((bool)$active !== (bool)$default) return '';
    return $active ? '0' : '1';
}

/**
 * The chosen attribute options no product of the open group has, so that the
 * group's own filter list does not name them. Pure.
 *
 * @param array $active    attribute id => option id
 * @param array $available attribute id => attr_label, options (option_id, option_label)
 * @return array           the part of $active without a name
 */
function pg_catalog_filter_options_unnamed($active, $available)
{
    return array_filter($active, function ($option_id, $attribute_id) use ($available) {
        return !isset($available[$attribute_id])
            || !in_array((int)$option_id, array_map('intval', array_column($available[$attribute_id]['options'], 'option_id')), true);
    }, ARRAY_FILTER_USE_BOTH);
}

/**
 * A filter by a range: hidden inputs keep the other parameters, two amounts
 * and Apply. The boxes are text boxes: a number box drops the decimal mark the
 * browser's language does not use ("12,50" arrives as 1250) and holds back an
 * amount between two steps. Pure; the designer canvas draws its twin
 * (_sdCatalogRangeFormHtml()).
 *
 * @param string $class      the form's own classes
 * @param string $attributes more attributes, as HTML
 * @param string $hidden     the hidden inputs (_pg_sw_hidden_query_inputs())
 * @param string $before     HTML before the boxes
 * @param array  $boxes      two of name, value, placeholder, accessible name
 * @param string $after      HTML between the boxes and Apply
 * @param string $end        HTML after Apply
 * @return string
 */
function pg_catalog_range_form_html($class, $attributes, $hidden, $before, $boxes, $after = '', $end = '')
{
    $inputs = array();
    foreach ($boxes as $box) {
        $inputs[] = '<input type="text" inputmode="decimal" autocomplete="off" class="form-control form-control-sm" name="' . h($box[0]) . '" value="' . h($box[1]) . '" placeholder="' . h($box[2]) . '" aria-label="' . h($box[3]) . '" style="max-width:100px">';
    }
    return
            '<form method="get" class="' . $class . ' d-flex align-items-center gap-2 flex-wrap"' . $attributes . '>' .
                $hidden .
                $before .
                implode('<span class="text-muted" aria-hidden="true">–</span>', $inputs) .
                $after .
                '<button type="submit" class="btn btn-sm btn-outline-secondary">' . h(lang('Apply')) . '</button>' .
                $end .
            '</form>';
}

/**
 * The catalog listing's price filter form. Pure; the designer canvas draws
 * its twin (_sdCatalogPriceFilterHtml()).
 *
 * @param string $hidden  the hidden inputs (_pg_sw_hidden_query_inputs())
 * @param string $cur_min the minimum asked (pg_catalog_price_filter_text()), or ''
 * @param string $cur_max the maximum asked, or ''
 * @return string
 */
function pg_catalog_price_filter_html($hidden, $cur_min, $cur_max)
{
    return pg_catalog_range_form_html('pg-sw-price-filter mb-3', '', $hidden,
        '<span class="form-label mb-0 small text-muted">' . h(lang('Price')) . ':</span>', array(
            array('pmin', $cur_min, lang('Min'), lang('Minimum price')),
            array('pmax', $cur_max, lang('Max'), lang('Maximum price')),
        ));
}

/**
 * The catalog listing's in-stock filter: a check box whose click opens the
 * address $link_query gives. Pure.
 *
 * @param int    $widget_id  for the box's id
 * @param bool   $active     whether only stocked products are shown now
 * @param string $link_query the query string the click opens (unescaped)
 * @return string
 */
function pg_catalog_stock_filter_html($widget_id, $active, $link_query)
{
    $stock_filter_active = (bool)$active;
    $stock_link_query    = (string)$link_query;
    return
            '<div class="pg-sw-stock-filter form-check mb-3">' .
                '<input class="form-check-input" type="checkbox" id="pg-sw-stock-' . (int)$widget_id . '"' .
                       ($stock_filter_active ? ' checked' : '') .
                       ' onclick="window.location.search=\'?' . h($stock_link_query) . '\'">' .
                '<label class="form-check-label" for="pg-sw-stock-' . (int)$widget_id . '">' .
                    h(lang('In stock only')) .
                '</label>' .
            '</div>';
}

/**
 * The catalog listing's attribute filters: per attribute its label and its
 * options, as buttons ("All" first) or check boxes; a click opens the
 * address $query gives for the attribute's parameter and value. Pure.
 *
 * @param array    $available_attrs attr id => attr_label, options (option_id, option_label)
 * @param array    $active_attr_filters attr id => the option picked now
 * @param string   $attr_filter_style 'buttons' or 'checkboxes'
 * @param callable $query function ($param, $value): the query string (unescaped)
 * @param int      $widget_id for the boxes' ids
 * @param array    $looks attr id => kind and more, for those drawn by their kind (catalog_list_choice.php, catalog_list_range.php)
 * @return string
 */
function pg_catalog_attribute_filters_html($available_attrs, $active_attr_filters, $attr_filter_style, $query, $widget_id, $looks = array())
{
    $_afout = '<div class="pg-sw-attr-filters mb-3">';
    foreach ($available_attrs as $_afaid => $_afdef) {
        $_afpk  = 'pg_attr_' . $_afaid;
        $_afact = isset($active_attr_filters[$_afaid]) ? (int)$active_attr_filters[$_afaid] : 0;
        $_afout .= '<div class="pg-sw-attr-group mb-2">';
        if (isset($looks[$_afaid])) {
            $_afout .= (in_array($looks[$_afaid]['kind'], array(PG_ATTRIBUTE_KIND_NUMBER, PG_ATTRIBUTE_KIND_YESNO), true)
                ? pg_catalog_range_filter_html($_afaid, $_afdef, $looks[$_afaid], $widget_id)
                : pg_catalog_choice_filter_html($_afaid, $_afdef, $_afact, $looks[$_afaid], $query)) . '</div>';
            continue;
        }
        $_afout .= '<div class="small fw-semibold mb-1">' . h($_afdef['attr_label']) . '</div>';
        if ($attr_filter_style === 'buttons') {
            // Button group: "All" clears the param, each option sets it.
            $_afout .= '<div class="d-flex flex-wrap gap-1">';
            $_all_cls  = ($_afact === 0) ? 'btn-secondary' : 'btn-outline-secondary';
            $_all_href = '?' . h($query($_afpk, ''));
            $_afout   .= '<a href="' . $_all_href . '" class="btn btn-sm ' . $_all_cls . '">' . h(lang('All')) . '</a>';
            foreach ($_afdef['options'] as $_opt) {
                $_oid      = (int)$_opt['option_id'];
                $_opt_cls  = ($_afact === $_oid) ? 'btn-secondary' : 'btn-outline-secondary';
                $_opt_href = '?' . h($query($_afpk, $_oid));
                $_afout   .= '<a href="' . $_opt_href . '" class="btn btn-sm ' . $_opt_cls . '">'
                           . h($_opt['option_label']) . '</a>';
            }
            $_afout .= '</div>';
        } else {
            // Checkbox list: click toggles the option (on → off, off → on).
            foreach ($_afdef['options'] as $_opt) {
                $_oid       = (int)$_opt['option_id'];
                $_checked   = ($_afact === $_oid);
                $_tog_val   = $_checked ? '' : (string)$_oid;
                $_cb_id     = 'pg-af-' . (int)$widget_id . '-' . $_afaid . '-' . $_oid;
                $_qs        = h($query($_afpk, $_tog_val));
                $_afout    .=
                    '<div class="form-check">' .
                        '<input class="form-check-input" type="checkbox"' .
                               ($_checked ? ' checked' : '') .
                               ' id="' . $_cb_id . '"' .
                               ' onclick="window.location.search=\'?' . $_qs . '\'">' .
                        '<label class="form-check-label" for="' . $_cb_id . '">' .
                            h($_opt['option_label']) .
                        '</label>' .
                    '</div>';
            }
        }
        $_afout .= '</div>';
    }
    $_afout .= '</div>';
    return $_afout;
}

/**
 * The filters offcanvas's header and body ($off_id names its title): the
 * active filter chips, then the price, stock and attribute filters. The
 * section binding keeps the designer's element around it. Pure.
 *
 * @return string
 */
function pg_catalog_filters_offcanvas_inner_html($off_id, $filter_chips_html, $price_filter_html, $stock_filter_html, $attribute_filters_html)
{
    $_pg_off_id = (string)$off_id;
    return
            '<div class="offcanvas-header border-bottom">'
          .   '<h5 class="offcanvas-title mb-0" id="' . h($_pg_off_id) . 'Title">'
          .     '<i class="bi bi-funnel me-2"></i>' . h(lang('Filters'))
          .   '</h5>'
          .   '<button type="button" class="btn-close" data-bs-dismiss="offcanvas"'
          .          ' aria-label="' . h(lang('Close')) . '"></button>'
          . '</div>'
          . '<div class="offcanvas-body">'
          .   ($filter_chips_html !== '' ? '<div class="border-bottom pb-2 mb-3">' . $filter_chips_html . '</div>' : '')
          .   $price_filter_html
          .   $stock_filter_html
          .   $attribute_filters_html
          . '</div>';
}

// Every system widget kind that belongs to a site feature, with that feature:
// the designer's list, wider than pg_sw_feature_off()'s. Each of these draws
// nothing on the site while its feature is off, through its own renderer's
// guard (ADS, ERP_ENABLED, ECOMMERCE), except the affiliate sign up form,
// which is drawn but refuses the application. The canvas badges them and the
// widget's panel says so (_SD_WIDGET_FEATURE in style_designer.src.js, the
// twin to keep in step).
function pg_sw_widget_features()
{
    return array(
        'calendar_view'                => 'calendars',
        'calendar_event_view'          => 'calendars',
        'catalog_listing'              => 'ecommerce',
        'catalog_item_view'            => 'ecommerce',
        'wishlist'                     => 'ecommerce',
        'shopping_cart'                => 'ecommerce',
        'express_order'                => 'ecommerce',
        'cart_link'                    => 'ecommerce',
        'order_view'                   => 'ecommerce',
        'billing_information'          => 'ecommerce',
        'order_form'                   => 'ecommerce',
        'order_preview'                => 'ecommerce',
        'shipping_address_and_arrival' => 'ecommerce',
        'shipping_method'              => 'ecommerce',
        'ad_region'                    => 'ads',
        'account_invoices'             => 'erp',
        'affiliate_sign_up_form'       => 'affiliate_program',
    );
}

// The site's switches of the features pg_sw_widget_features() names, as the
// renderers read them; the designer's siteFlags carry the same keys.
function pg_sw_site_features()
{
    return array(
        'calendars'         => defined('CALENDARS') && CALENDARS,
        'ecommerce'         => defined('ECOMMERCE') && ECOMMERCE,
        'ads'               => defined('ADS') && ADS === true,
        'erp'               => defined('ERP_ENABLED') && ERP_ENABLED,
        'affiliate_program' => defined('AFFILIATE_PROGRAM') && AFFILIATE_PROGRAM,
    );
}

// The feature a widget kind belongs to when it is switched off now, '' when
// it is on or the kind needs none. $features overrides the site's switches
// (pg_sw_site_features() keys). The designer's twin: _sdWidgetFeatureKeyOff().
function pg_sw_widget_feature_off($region_type, $features = null)
{
    $needs = pg_sw_widget_features();
    if (!is_string($region_type) || !isset($needs[$region_type])) return '';
    if (!is_array($features)) $features = pg_sw_site_features();
    $feature = $needs[$region_type];
    return empty($features[$feature]) ? $feature : '';
}

// System widget kinds that need something set up elsewhere, with what they
// need. While it is missing the site draws them as nothing (the language
// switcher's has_languages, Google Reviews without pg_grev_place()), as one
// sentence (Booking: "No service can be booked online yet.") or with no
// products (Order Form). The canvas badges them and the widget's panel says
// so (_SD_WIDGET_SETUP in style_designer.src.js, the twin to keep in step).
function pg_sw_widget_setups()
{
    return array(
        'language_switcher' => 'languages',
        'booking'           => 'booking',
        'google_reviews'    => 'google_reviews',
        'order_form'        => 'order_form_groups',
    );
}

// What a widget kind still needs, '' when it is set up or needs nothing.
// $setups: languages (a second language is active), booking (a service can be
// booked online), google_reviews (key and Place ID set), each a bool, and
// order_form_groups (the enabled product groups holding an enabled product,
// pg_of_groups_with_products()). A state not given is not read as missing.
// The order form's group is its own, else the page's stored one ($page_group),
// as _render_system_widget_order_form() reads them: 'order_form_group' when
// neither chooses one, 'order_form_products' when the group offers nothing.
// The designer's twin: _sdWidgetSetupMissing().
function pg_sw_widget_setup_missing($region_type, $cfg, $setups, $page_group = 0)
{
    $needs = pg_sw_widget_setups();
    if (!is_string($region_type) || !isset($needs[$region_type])) return '';
    $need = $needs[$region_type];
    if (!is_array($setups) || !array_key_exists($need, $setups)) return '';
    if ($need !== 'order_form_groups') return $setups[$need] ? '' : $need;

    $group = (is_array($cfg) && isset($cfg['product_group_id'])) ? (int)$cfg['product_group_id'] : 0;
    if ($group <= 0) $group = (int)$page_group;
    if ($group <= 0) return 'order_form_group';
    return in_array($group, array_map('intval', (array)$setups[$need]), true) ? '' : 'order_form_products';
}

// Where each feature is switched on in Site Settings, for the settings
// categories in $may_open (the category keys the reader may open): feature =>
// 'welcome.php#settings/<category>[/<card>]'. A feature whose category the
// reader may not open is left out, so its panel line carries no link.
function pg_sw_feature_setting_links($may_open)
{
    $places = array(
        'calendars'         => array('features', 'pgset-features'),
        'ads'               => array('features', 'pgset-features'),
        'ecommerce'         => array('commerce', ''),
        'affiliate_program' => array('commerce', 'pgset-affiliate'),
        'erp'               => array('accounting', 'pgset-erp'),
        // What pg_sw_widget_setups() needs is set up there too.
        'languages'         => array('languages', 'pgset-languages'),
        'booking'           => array('bookings', 'pgset-booking-services'),
        'google_reviews'    => array('api', 'pgset-google-reviews'),
    );
    $may_open = is_array($may_open) ? $may_open : array();
    $links = array();
    foreach ($places as $feature => $place) {
        if (!in_array($place[0], $may_open, true)) continue;
        $links[$feature] = 'welcome.php#settings/' . $place[0] . ($place[1] !== '' ? '/' . $place[1] : '');
    }
    return $links;
}

// ============================================================================
// Walk a catalog_listing widget tree and convert section / action / value
// bindings on the designer's nodes into the concrete render-time HTML.
//
// Designer-friendly architecture: instead of telling the designer "drop this
// `^^__group_tree_html^^` token here", we let them drop a real <nav> element
// and pick "Category tree" from the data-binding panel. The element keeps its
// own CSS classes / attributes / selector chain — the binding only defines
// what content goes inside.
//
// Bindings recognized:
//   • _bindings.section = '<name>'  (on any container — div, nav, ul, ol)
//       (breadcrumb, filter_chips, active_filters: drawn by their default
//       parts before this pass, widgets_parts.php)
//       group_tree         → emits the nested group navigation tree HTML
//       filters_offcanvas  → emits the offcanvas with all filter forms
//       attribute_filters  → emits the standalone attribute filter UI block
//
//   • _bindings.action = '<name>'  on btn / form
//       open_filters     (btn)  → button that opens the filters offcanvas
//       clear_filters    (btn)  → anchor to the clear-all-filters URL
//       submit_search    (btn)  → submit button against the search form
//       search_form      (form) → GET form scoped to the catalog page
//
//   • _bindings.value = '<name>'  on input
//       search_query     (input) → name=query, value=current search text
//
// Each section binding mutates the node into a content/custom_html node
// carrying a placeholder token. The token gets resolved by the existing
// $page_tokens substitution loop at the end of the render function — so
// the bindings function doesn't need to compute the actual HTML, just
// stamp the right token.
// ============================================================================
// True when a node exists only to drive a catalog feature the widget's
// options panel has switched OFF.
//
// The designer places the search box / "Filtreler" button / offcanvas as real
// elements in the tree, so they render regardless of the toggles. That
// produced the worst possible combination: the toolbar showed a "Filtreler"
// button that opened a completely empty offcanvas, because the backend had
// no filter forms to put in it. Rather than force the designer to delete and
// re-add those elements every time they flip a toggle, we keep them in the
// tree and simply drop them from the FRONTEND output while the feature is
// off — the designer canvas fades them instead (see style_designer.js,
// _sdCatalogBindingDisabled) so the toggle stays a real on/off switch.
function _pg_catalog_binding_disabled($node, $context)
{
    if (!is_array($node)) return false;
    $paging_off = isset($context['paging_ui_enabled']) && !$context['paging_ui_enabled'];
    // The designed page links (pg_sw_list_paging_rows()) carry no binding.
    if ($paging_off && isset($node['type'], $node['props']['source'])
        && $node['type'] === 'loop_area' && $node['props']['source'] === 'paging.pages') return true;
    $b = (isset($node['props']['_bindings']) && is_array($node['props']['_bindings']))
            ? $node['props']['_bindings'] : array();
    if (!$b) return false;

    $search_on  = !empty($context['search_ui_enabled']);
    $filters_on = !empty($context['filters_ui_enabled']);

    $action  = isset($b['action'])  ? (string)$b['action']  : '';
    $section = isset($b['section']) ? (string)$b['section'] : '';
    $value   = isset($b['value'])   ? (string)$b['value']   : '';

    if (!$search_on) {
        // search_form drops the whole subtree (input + submit) in one go.
        if ($action === 'search_form' || $action === 'submit_search') return true;
        if ($value  === 'search_query') return true;
    }
    if (!$filters_on) {
        if ($action === 'open_filters' || $action === 'clear_filters') return true;
        if ($section === 'filters_offcanvas' || $section === 'attribute_filters') return true;
    }
    if ($paging_off) {
        $flag = isset($b['eo_visible_if']) ? (string)$b['eo_visible_if'] : '';
        $href = isset($b['href']) ? (string)$b['href'] : '';
        if (in_array($flag, array('has_prev_page', 'has_next_page', 'has_more_pages'), true)) return true;
        if ($href === '__prev_page_url' || $href === '__next_page_url') return true;
    }
    // The filter chip parts are not dropped: they draw nothing while no
    // filter is active.
    return false;
}

// The favourite heart (assets/js/pg_wishlist.js), on a button bound to
// `catalog_wishlist` (a listing card) or `wishlist` (the product page):
//   - a plain <button type="button">: the product page's heart sits inside
//     the add-to-cart form and must never submit it
//   - data-pg-wishlist = $product, the token the row or the page fills in
//     with the product's id
//   - aria-pressed="false", and an aria-label when the button has no words
//     of its own (an icon alone)
//   - data-pg-wishlist-hidden, which the script takes away once it knows
//     the visitor's list: a page without the script, or whose state request
//     fails, shows no control that does nothing. The page's rule on the
//     mark (pg_wishlist_inject()) hides it whatever display classes the
//     designer gave the button; a d-none would lose to a d-md-* class from
//     md up. The button's classes are left as they are.
//     $hidden is false for the editor's Preview and the canvas cards the
//     server draws, where no script runs and the heart shows as designed.
// No token and no form: the script reads the visitor's list and the session
// token from wishlist.php?action=state, so the page is the same for every
// visitor and stays cacheable. A component button and a <button> are
// hearts; the editor offers the actions on nothing else.
// Answers whether the node was made a heart.
function _pg_catalog_wishlist_heart(&$node, $product, $hidden = true)
{
    if (!is_array($node) || !isset($node['type'])) return false;

    $is_btn = ($node['type'] === 'component' && isset($node['props']['componentType']) && $node['props']['componentType'] === 'btn');
    $is_tag = ($node['type'] === 'semantic' && isset($node['props']['tag']) && strtolower((string)$node['props']['tag']) === 'button');
    if (!$is_btn && !$is_tag) return false;

    $managed = array('data-pg-wishlist' => 1, 'aria-pressed' => 1, 'aria-label' => 1, 'data-pg-wishlist-hidden' => 1);
    if ($is_tag) $managed['type'] = 1;

    $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array();
    $kept     = array();
    $label    = '';
    foreach ($existing as $a) {
        if (!is_array($a) || !isset($a['name'])) continue;
        $name = strtolower((string)$a['name']);
        // A name the button already has (the designer's, or ours from an
        // earlier pass) is kept and written again last.
        if ($name === 'aria-label') $label = trim(isset($a['value']) ? (string)$a['value'] : '');
        if (isset($managed[$name])) continue;
        $kept[] = $a;
    }

    if ($is_btn) {
        $node['props']['btnElement'] = 'button';
        $node['props']['btnType']    = 'button';
        $node['props']['href']       = '';
        // A freshly dropped button still says "Click Me": it gets the words
        // of the action instead, as add-to-cart does.
        $text = isset($node['props']['text']) && is_string($node['props']['text']) ? trim($node['props']['text']) : '';
        if ($text === 'Click Me' || $text === 'Button') $node['props']['text'] = lang('Add to favourites');
    } else {
        $kept[] = array('name' => 'type', 'value' => 'button');
    }

    $kept[] = array('name' => 'data-pg-wishlist', 'value' => (string)$product);
    $kept[] = array('name' => 'aria-pressed',     'value' => 'false');
    if ($label === '' && !_pg_catalog_node_has_words($node)) $label = lang('Add to favourites');
    if ($label !== '') $kept[] = array('name' => 'aria-label', 'value' => $label);

    // Hidden by the mark alone, also when the designer's classes hold a
    // d-none of their own (d-none d-md-inline-block): from md up their
    // d-md-* would show it before the script knows the list.
    if ($hidden) $kept[] = array('name' => 'data-pg-wishlist-hidden', 'value' => '1');
    $node['props']['_attrs'] = $kept;

    return true;
}

// Whether a node or anything inside it carries words a screen reader reads
// as its name: its text, the text of a child (a visually hidden label), a
// bound text or the words of a custom HTML piece. An icon has none.
function _pg_catalog_node_has_words($node)
{
    if (!is_array($node)) return false;
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    foreach (array('text', 'html') as $key) {
        if (isset($props[$key]) && is_string($props[$key]) && trim(strip_tags($props[$key])) !== '') return true;
    }
    if (!empty($props['_bindings']['text'])) return true;
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $child) {
            if (_pg_catalog_node_has_words($child)) return true;
        }
    }
    return false;
}

// Whether a node is a heart bound to $action that the page must not draw:
// the wishlist table is not there yet, so the script could neither read nor
// save the list.
function _pg_catalog_wishlist_dropped($node, $context, $action)
{
    if (!empty($context['wishlist_ready']) || !is_array($node)) return false;
    $b = (isset($node['props']['_bindings']) && is_array($node['props']['_bindings'])) ? $node['props']['_bindings'] : array();
    return isset($b['action']) && $b['action'] === $action;
}

// Takes the hearts out of a rendered card: a product group's card has no
// single product to save.
function _pg_catalog_wishlist_strip($html)
{
    if (strpos($html, 'data-pg-wishlist=') === false) return $html;
    return preg_replace('/<button\b[^>]*\sdata-pg-wishlist="[^"]*"[^>]*>.*?<\/button>/is', '', $html);
}

function _apply_catalog_listing_bindings(&$node, $context, &$bindings_used = null)
{
    if (!is_array($node)) return;
    if (!is_array($bindings_used)) $bindings_used = array();
    $bindings = (isset($node['props']['_bindings']) && is_array($node['props']['_bindings']))
                    ? $node['props']['_bindings'] : array();

    // ── "View / Expand" adaptive label ──────────────────────────────────
    // A single button whose caption depends on where the row's link goes:
    //   • product, or product group with display_type='select'  → detail page
    //   • product group with display_type='browse'              → drills down
    // The two captions are authored by the DESIGNER (props._labelDetail /
    // props._labelExpand) rather than emitted by the server, so they can be
    // renamed, translated per site, or replaced with an icon — the server
    // only decides WHICH of the two applies to each row.
    //
    // Each node gets its OWN token because the captions live on the node: two
    // buttons in the same template can carry different wording. The loop fills
    // these tokens per row (see the render function's label pass).
    if (isset($bindings['text']) && $bindings['text'] === '__link_label') {
        if (!isset($bindings_used['link_labels'])) $bindings_used['link_labels'] = array();
        $tok = '__link_label_' . count($bindings_used['link_labels']);
        $bindings_used['link_labels'][$tok] = array(
            // Empty string is a legitimate choice — the designer may want no
            // caption at all (icon-only button), so we do NOT fall back to a
            // default here. The property panel seeds the defaults instead.
            // On a page served in another language the captions are read in
            // it (pg_tr_node_fields() extracts them).
            'detail' => isset($node['props']['_labelDetail']) ? (string)pg_tr_text((string)$node['props']['_labelDetail']) : '',
            'expand' => isset($node['props']['_labelExpand']) ? (string)pg_tr_text((string)$node['props']['_labelExpand']) : '',
        );
        $node['props']['_bindings']['text'] = $tok;
        $bindings = $node['props']['_bindings'];
    }

    // ── Section markers — replace children with inner-only token ─────────
    // The designer's wrapping element (tag, cssClass, attrs) is preserved.
    // We swap their children for a single custom_html node carrying the
    // inner-only HTML token, which the $page_tokens substitution at the
    // end of catalog_listing resolves to the actual backend-computed
    // markup. This keeps the designer in full control of styling while
    // the inner content comes from the backend.
    //
    // Special case: filters_offcanvas REQUIRES specific Bootstrap classes
    // and an exact id to interop with the open_filters button. We auto-
    // stamp those onto the designer's element so they don't have to.
    //
    // $bindings_used (by-ref, populated as we walk): the catalog widget
    // renderer reads this set after the binding pass to SKIP auto-stitched
    // legacy duplicates — e.g. if `section_filters_offcanvas` is set, the
    // body composition omits the legacy offcanvas so the visitor doesn't
    // see two of them.
    if (isset($bindings['section'])) {
        $section_inner_token_map = array(
            'group_tree'        => '__group_tree_inner_html',
            'filters_offcanvas' => '__filters_offcanvas_inner_html',
            'attribute_filters' => '__attribute_filters_inner_html',
        );
        $sec = $bindings['section'];
        if (isset($section_inner_token_map[$sec])) {
            $bindings_used['section_' . $sec] = true;
            // For filters_offcanvas: stamp Bootstrap offcanvas classes + id
            // onto the designer's element. Without these the open_filters
            // button can't find its target and the offcanvas behaviour breaks.
            //
            // CRITICAL: `id` is a top-level prop in the tree node, NOT inside
            // _attrs. _render_extra_attrs explicitly SKIPS 'id' in the _attrs
            // loop (line ~24469) and only emits the top-level $props['id'].
            // So we must write to $node['props']['id'] directly. Same for
            // tabindex (no special handling — it goes through _attrs fine)
            // and aria-labelledby (also _attrs).
            if ($sec === 'filters_offcanvas' && !empty($context['filters_offcanvas_id'])) {
                $existing_cls = isset($node['props']['cssClass']) ? (string)$node['props']['cssClass'] : '';
                $required_cls = array('offcanvas', 'offcanvas-start', 'pg-sw-filters-offcanvas');
                $cls_arr = preg_split('/\s+/', $existing_cls);
                $cls_arr = array_filter($cls_arr, function ($c) { return $c !== ''; });
                foreach ($required_cls as $rc) {
                    if (!in_array($rc, $cls_arr, true)) $cls_arr[] = $rc;
                }
                $node['props']['cssClass'] = implode(' ', $cls_arr);
                // id goes directly on props (NOT in _attrs — render skips it there).
                $node['props']['id']       = $context['filters_offcanvas_id'];
                // tabindex + aria-labelledby through _attrs (those keys aren't skipped).
                $existing_attrs = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                                    ? $node['props']['_attrs'] : array();
                $managed_attrs  = array('tabindex' => 1, 'aria-labelledby' => 1);
                $kept_attrs     = array();
                foreach ($existing_attrs as $a) {
                    if (is_array($a) && isset($a['name']) && !isset($managed_attrs[$a['name']])) {
                        $kept_attrs[] = $a;
                    }
                }
                $kept_attrs[] = array('name' => 'tabindex',        'value' => '-1');
                $kept_attrs[] = array('name' => 'aria-labelledby', 'value' => $context['filters_offcanvas_id'] . 'Title');
                $node['props']['_attrs'] = $kept_attrs;
            }
            // Wrapper preserved; children replaced with inner-only token.
            $node['children'] = array(
                array(
                    'type'  => 'content',
                    'props' => array(
                        'contentType' => 'custom_html',
                        'html'        => '^^' . $section_inner_token_map[$sec] . '^^',
                    ),
                    'children' => array(),
                ),
            );
            return;  // wrapper preserved; no further recursion into the now-replaced inner.
        }
    }

    // ── Favourite heart, per card ───────────────────────────────────────
    // The row's product fills the mark (^^__id^^); a product group's card
    // loses the heart in the group loop. See _pg_catalog_wishlist_heart().
    if (isset($bindings['action']) && $bindings['action'] === 'catalog_wishlist'
        && _pg_catalog_wishlist_heart($node, '^^__id^^', empty($context['wishlist_preview']))) {
        $bindings_used['action_catalog_wishlist'] = true;
    }

    // ── Component btn: action bindings ──────────────────────────────────
    if (isset($node['type']) && $node['type'] === 'component'
        && isset($node['props']['componentType']) && $node['props']['componentType'] === 'btn'
        && isset($bindings['action'])) {
        $action = $bindings['action'];

        // Helper: replace boilerplate default text with a meaningful label.
        // Saved trees from older starters (or freshly-dragged btn components)
        // ship with `text: 'Click Me'` or 'Button'. When the designer pins
        // an action, we substitute a Turkish label so the visitor doesn't
        // see "Click Me" sitting on a Filtreler button. The designer can
        // still set a custom text — we only override the boilerplate.
        $_pg_default_text = function ($current, $fallback) {
            if (!is_string($current)) return $fallback;
            $trim = trim($current);
            if ($trim === '' || $trim === 'Click Me' || $trim === 'Button') return $fallback;
            return $current;
        };

        if ($action === 'catalog_add_to_cart') {
            // Per-card "Add to Cart" — bindable replacement for the legacy
            // `^^__add_to_cart_button^^` raw-HTML token. Mutate to
            // <button type="submit"> + stamp `data-pg-catalog-atc="1"` so
            // the catalog per-row render (in the product loop) can wrap
            // it in a mini-form pointing at catalog_detail.php. Designer
            // styles the button with the standard Button options panel
            // (variant, size, outline, icon …) — no special UI needed.
            $bindings_used['action_catalog_add_to_cart'] = true;
            $node['props']['btnElement'] = 'button';
            $node['props']['btnType']    = 'submit';
            $node['props']['href']       = '';
            $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                            ? $node['props']['_attrs'] : array();
            $managed  = array('data-pg-catalog-atc' => 1);
            $kept     = array();
            foreach ($existing as $a) {
                if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                    $kept[] = $a;
                }
            }
            $kept[] = array('name' => 'data-pg-catalog-atc', 'value' => '1');
            $node['props']['_attrs'] = $kept;
            $node['props']['text'] = $_pg_default_text(
                isset($node['props']['text']) ? $node['props']['text'] : '',
                lang('Add to Cart')
            );
        }
        elseif ($action === 'open_filters' && !empty($context['filters_offcanvas_id'])) {
            // Button that opens the filters offcanvas via Bootstrap data-bs-*.
            $bindings_used['action_open_filters'] = true;
            $node['props']['btnElement'] = 'button';
            $node['props']['btnType']    = 'button';
            $node['props']['text']       = $_pg_default_text(
                isset($node['props']['text']) ? $node['props']['text'] : '',
                lang('Filters')
            );
            $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                            ? $node['props']['_attrs'] : array();
            $managed  = array('data-bs-toggle' => 1, 'data-bs-target' => 1, 'aria-controls' => 1);
            $kept     = array();
            foreach ($existing as $a) {
                if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                    $kept[] = $a;
                }
            }
            $kept[] = array('name' => 'data-bs-toggle', 'value' => 'offcanvas');
            $kept[] = array('name' => 'data-bs-target', 'value' => '#' . $context['filters_offcanvas_id']);
            $kept[] = array('name' => 'aria-controls', 'value' => $context['filters_offcanvas_id']);
            $node['props']['_attrs'] = $kept;
        } elseif ($action === 'clear_filters' && !empty($context['clear_filters_url'])) {
            // Plain anchor to the precomputed clear-all URL.
            $bindings_used['action_clear_filters'] = true;
            $node['props']['btnElement'] = 'a';
            $node['props']['href']       = $context['clear_filters_url'];
            $node['props']['text']       = $_pg_default_text(
                isset($node['props']['text']) ? $node['props']['text'] : '',
                lang('Clear Filters')
            );
        } elseif ($action === 'submit_search') {
            // Submit button — visitor pressing Enter inside the search input
            // already submits the form, but a click target makes the search
            // discoverable on touch devices.
            $bindings_used['action_submit_search'] = true;
            $node['props']['btnElement'] = 'button';
            $node['props']['btnType']    = 'submit';
            $node['props']['text']       = $_pg_default_text(
                isset($node['props']['text']) ? $node['props']['text'] : '',
                lang('Search')
            );
        }
    }

    // ── Semantic <form>: search_form binding ────────────────────────────
    // Designer dropped a real <form>; we set method=GET + action=current
    // listing URL and inject hidden inputs that preserve every other GET
    // param the page is currently using (sort, filters, page_number, etc.)
    // so submitting the search form doesn't lose unrelated query state.
    if (isset($node['type']) && $node['type'] === 'semantic'
        && isset($node['props']['tag']) && $node['props']['tag'] === 'form'
        && isset($bindings['action']) && $bindings['action'] === 'search_form') {
        $bindings_used['action_search_form'] = true;
        $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                        ? $node['props']['_attrs'] : array();
        $managed  = array('action' => 1, 'method' => 1, 'role' => 1);
        $kept     = array();
        foreach ($existing as $a) {
            if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                $kept[] = $a;
            }
        }
        $kept[] = array('name' => 'action', 'value' => isset($context['search_action_url']) ? $context['search_action_url'] : '');
        $kept[] = array('name' => 'method', 'value' => 'get');
        $kept[] = array('name' => 'role',   'value' => 'search');
        $node['props']['_attrs'] = $kept;
        // Inject hidden inputs as a custom_html FIRST child. Marker
        // `_pg_search_hidden` prevents duplicates on subsequent passes.
        $has_hidden = false;
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $ch) {
                if (is_array($ch) && isset($ch['type']) && $ch['type'] === 'content'
                    && isset($ch['props']['contentType']) && $ch['props']['contentType'] === 'custom_html'
                    && !empty($ch['props']['_pg_search_hidden'])) {
                    $has_hidden = true; break;
                }
            }
        }
        if (!$has_hidden && !empty($context['search_hidden_html'])) {
            $hidden_node = array(
                'type'     => 'content',
                'props'    => array(
                    'contentType'        => 'custom_html',
                    'html'               => $context['search_hidden_html'],
                    '_pg_search_hidden'  => true,
                ),
                'children' => array(),
            );
            if (!isset($node['children']) || !is_array($node['children'])) $node['children'] = array();
            array_unshift($node['children'], $hidden_node);
        }
    }

    // ── Semantic <input>: search_query binding ──────────────────────────
    // Sets type=search (semantic), name=query (or whatever the catalog uses),
    // and value=current query so the field round-trips after submission.
    if (isset($node['type']) && $node['type'] === 'semantic'
        && isset($node['props']['tag']) && $node['props']['tag'] === 'input'
        && isset($bindings['value']) && $bindings['value'] === 'search_query') {
        $bindings_used['value_search_query'] = true;
        $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                        ? $node['props']['_attrs'] : array();
        $managed  = array('type' => 1, 'name' => 1, 'value' => 1, 'maxlength' => 1);
        $kept     = array();
        foreach ($existing as $a) {
            if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                $kept[] = $a;
            }
        }
        $kept[] = array('name' => 'type',      'value' => 'search');
        $kept[] = array('name' => 'name',      'value' => isset($context['search_query_param']) ? $context['search_query_param'] : 'query');
        $kept[] = array('name' => 'value',     'value' => isset($context['search_query']) ? $context['search_query'] : '');
        $kept[] = array('name' => 'maxlength', 'value' => '100');
        // A placeholder is no label: name a box the layout left unnamed.
        $named = false;
        foreach ($kept as $a) {
            if (($a['name'] === 'aria-label' || $a['name'] === 'aria-labelledby')
                && isset($a['value']) && trim((string)$a['value']) !== '') $named = true;
        }
        if (!$named && !empty($context['search_label'])) {
            $kept[] = array('name' => 'aria-label', 'value' => (string)$context['search_label']);
        }
        $node['props']['_attrs'] = $kept;
    }

    if (!empty($node['children']) && is_array($node['children'])) {
        // Drop children whose feature is switched off BEFORE recursing, so a
        // disabled search form takes its input and submit button with it
        // instead of leaving orphans behind.
        $kept_children = array();
        foreach ($node['children'] as $child) {
            if (is_array($child) && _pg_catalog_binding_disabled($child, $context)) continue;
            if (_pg_catalog_wishlist_dropped($child, $context, 'catalog_wishlist')) continue;
            $kept_children[] = $child;
        }
        $node['children'] = $kept_children;

        foreach ($node['children'] as &$child) {
            if (is_array($child)) _apply_catalog_listing_bindings($child, $context, $bindings_used);
        }
        unset($child);
    }
}

// ============================================================================
// The rating of a product in the catalog widgets.
//
// products.rating_avg and rating_count hold the published, starred reviews of
// verified purchases (includes/fn/reviews.php). Both tokens are empty while
// there is none, so a bound element collapses and no rating is shown without
// verified reviews behind it; has_rating / no_rating ("Show only when") read
// the same count, for a wrapper around the stars or a "(12)" label.
// ============================================================================

// Whether a product or group counts as new: its new_date (Y-m-d) lies within
// the last 30 days and not in the future. An empty or zero date is not new.
function pg_sw_catalog_is_new($new_date, $now = null)
{
    $new_date = (string)$new_date;
    if ($new_date === '' || $new_date === '0000-00-00') return false;
    $new_ts = strtotime($new_date);
    $now    = ($now === null) ? time() : (int)$now;

    return $new_ts && ($now - $new_ts) <= (30 * 86400) && $new_ts <= $now;
}

// The group a product listed without a group context takes its category,
// featured mark and new date from, by product id: its lowest group id among
// the groups a visitor can open, else its lowest group id of all. $rows are
// products_groups_xref rows with group_enabled from product_groups (a
// missing group reads as closed; binning writes enabled = 0, so a group in
// the Recycle Bin is closed too; group_recycled is read when given). Before,
// the lowest id won even when that group was binned or disabled, and the
// card named a group nobody could open.
function pg_sw_catalog_first_groups($rows)
{
    $first = array();
    $first_open = array();

    foreach ((array) $rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $pid = (int) ($row['product'] ?? 0);
        $gid = (int) ($row['product_group'] ?? 0);
        $open = ((string) ($row['group_enabled'] ?? '0') === '1') && ((string) ($row['group_recycled'] ?? '0') !== '1');

        if (!isset($first[$pid]) || $gid < (int) $first[$pid]['product_group']) {
            $first[$pid] = $row;
        }
        if ($open && (!isset($first_open[$pid]) || $gid < (int) $first_open[$pid]['product_group'])) {
            $first_open[$pid] = $row;
        }
    }

    return array_replace($first, $first_open);
}

/**
 * The SELECT columns the rating is read from. A column the table does not
 * have fails the whole query (a listing would show "No products found"), so
 * before the 11.0.14 columns exist the query reads zeros under the same names.
 *
 * @param bool   $ready        pg_reviews_ready()
 * @param string $alias_prefix prefix of the column aliases ('product_' in the variant query)
 * @return string
 */
function _pg_catalog_rating_columns($ready, $alias_prefix = '')
{
    $avg   = $alias_prefix . 'rating_avg';
    $count = $alias_prefix . 'rating_count';

    return $ready
        ? 'products.rating_avg AS ' . $avg . ', products.rating_count AS ' . $count
        : '0 AS ' . $avg . ', 0 AS ' . $count;
}

/**
 * The rating tokens of one product: the average with one decimal in the
 * site's number format, and the number of reviews behind it.
 *
 * @param float|int|string|null $rating_avg   products.rating_avg
 * @param int|string|null       $rating_count products.rating_count
 * @return array '__rating_avg' and '__rating_count', both '' without a review
 */
function _pg_catalog_rating_values($rating_avg, $rating_count)
{
    $count = (int)$rating_count;

    if ($count <= 0) {
        return array('__rating_avg' => '', '__rating_count' => '');
    }

    return array(
        '__rating_avg'   => pg_format_number($rating_avg, 1),
        '__rating_count' => (string)$count,
    );
}

/**
 * The bundle tokens of one product: __is_bundle (1 or 0) and the saving
 * against its components bought one by one at their own prices, with the
 * currency sign as the discount amount is written, '' when there is none.
 * The saving is read from the price the visitor pays (an offer included),
 * and a component the visitor pays less for on its own counts at that
 * price (pg_bundle_saving()). It is text, escaped with the card's other values: the sign stored as an
 * entity (&#8378;) is its character, as escaping the entity would show it
 * as "&#8378;".
 *
 * @param bool   $is_bundle
 * @param array  $contents        the bundle's components (pg_bundle_contents_of())
 * @param int    $price_cents     the price the visitor pays, in minor units;
 *                                in a market its own (pg_product_price_shown()),
 *                                as the components are then counted
 * @param string $currency_symbol
 * @param array  $visitor_prices  product_id => the price the visitor pays
 *                                (get_discounted_product_prices())
 * @return array '__is_bundle', '__bundle_saving_formatted'
 */
function _pg_catalog_bundle_values($is_bundle, $contents, $price_cents, $currency_symbol, $visitor_prices = array())
{
    if ($is_bundle && $contents && pg_market_pricing()) {
        $shown = pg_market_products_shown(array_column($contents, 'price', 'product_id'), $visitor_prices);
        foreach ($contents as $i => $component) {
            $contents[$i]['price'] = $shown[$component['product_id']]['list'];
        }
        $visitor_prices = array_column($shown, 'price', 'id');
    } elseif ($is_bundle && $contents) {
        // As the cart charges them: whole units in a currency without decimals.
        foreach ($contents as $i => $component) {
            $contents[$i]['price'] = pg_market_own_minor($component['price']);
        }
        $visitor_prices = array_map('pg_market_own_minor', (array) $visitor_prices);
    }
    $saving = $is_bundle ? pg_bundle_saving($contents, $price_cents, $visitor_prices) : 0;

    return array(
        '__is_bundle'               => $is_bundle ? '1' : '0',
        '__bundle_saving_formatted' => ($saving > 0) ? pg_shown_money_text($saving, $currency_symbol) : '',
    );
}

/**
 * The bundle flags of one product ("Show only when"): is_bundle, and
 * has_bundle_saving while its saving token holds a value.
 *
 * @param array $bundle_values _pg_catalog_bundle_values()
 * @return array
 */
function _pg_catalog_bundle_flags($bundle_values)
{
    return array(
        'is_bundle'         => $bundle_values['__is_bundle'] === '1',
        'has_bundle_saving' => $bundle_values['__bundle_saving_formatted'] !== '',
    );
}

/**
 * Card HTML without its add-to-cart buttons (the bound catalog_add_to_cart
 * button, data-pg-catalog-atc). A group row is not put in the cart: the
 * visitor opens a product first, so every group row loses the button.
 *
 * @param string $html
 * @return string
 */
function _pg_catalog_strip_add_to_cart($html)
{
    $html = (string)$html;
    $out = preg_replace('/<button[^>]*data-pg-catalog-atc="1"[^>]*>.*?<\/button>/is', '', $html);
    return ($out === null) ? $html : $out;
}

/**
 * Whether card HTML draws anything a visitor sees: text (a ^^token^^ in text
 * counts, it becomes a value) or an image, graphic, video or frame. A token
 * only in an attribute (a bound href, a class naming the row type) and the
 * contents of script, style and template elements draw nothing.
 *
 * @param string $html
 * @return bool
 */
function _pg_catalog_html_shows($html)
{
    $html = (string)$html;
    $seen = preg_replace('~<(script|style|template)\b[^>]*>.*?</\1\s*>~is', '', $html);
    if ($seen === null) $seen = $html;
    $seen = strip_tags($seen, '<img><svg><picture><video><audio><iframe><object><embed><canvas>');
    return trim(str_replace("\xC2\xA0", ' ', html_entity_decode($seen, ENT_QUOTES, 'UTF-8'))) !== '';
}

/**
 * The listing's card drawn once for each rating state. has_rating and
 * no_rating describe the product of a card, as is_bundle and
 * has_bundle_saving do, so only the card is marked: an element outside it,
 * or one carrying a flag no catalog evaluates, is drawn as before. Each
 * product row takes the template of its state (_pg_catalog_card_for()). A
 * group row has no rating or bundle state of its own, so its card draws no
 * flagged element; when that leaves nothing visible (two alternative cards,
 * one per state, side by side or inside one column or link) it takes the
 * card without a rating, so child groups are still drawn and can be clicked.
 *
 * @param array $nodes the loop_area's children, or the whole tree when it has none
 * @return array 'rated', 'unrated' and 'group' card HTML (a plain product's),
 *               'marked' the card before any state is resolved
 */
function _pg_catalog_card_templates($nodes)
{
    $card = array('type' => 'root', 'props' => array(), 'children' => $nodes);
    _pg_sw_mark_visibility($card, array_merge(array('has_rating', 'no_rating', 'is_bundle', 'has_bundle_saving'), array_keys(pg_catalog_row_flags(array()))));

    $html = '';
    foreach ($card['children'] as $child) {
        $html .= _render_tree_node($child, 0, 0);
    }

    // Resolved on the card alone, before any product's values go in, so a
    // span never holds a description long enough to exhaust PCRE.
    $plain   = array('is_bundle' => false, 'has_bundle_saving' => false);
    $unrated = trim(_pg_sw_resolve_visibility($html, array('has_rating' => false, 'no_rating' => true) + $plain));
    // No flag is set, so every marked span is cut. What is left can be empty
    // wrappers only (a column or a link around two alternative cards): with
    // nothing visible a group row would be drawn as a blank box, and with no
    // card at all the listing skips child groups, so both fall back to the
    // card without a rating. A token in an attribute (href, class) does not
    // make a wrapper visible, and neither does the add-to-cart button, which
    // every group row loses.
    $group   = trim(_pg_sw_resolve_visibility($html, array()));
    $group_shows = _pg_catalog_html_shows(_pg_catalog_strip_add_to_cart($group));
    return array(
        'rated'   => trim(_pg_sw_resolve_visibility($html, array('has_rating' => true, 'no_rating' => false) + $plain)),
        'unrated' => $unrated,
        'group'   => $group_shows ? $group : $unrated,
        'marked'  => $html,
        // A card with an element under a row flag (pg_catalog_row_flags())
        // is resolved for each row's own flags (_pg_catalog_card_for()).
        'row_flagged' => strpos($html, '<!--pg-vis:catalog_item_') !== false,
    );
}

/**
 * A listing row's own flags, read from its values: a picture, a short
 * description, a price (a classic catalog layout's conditions on the item),
 * and whether it is featured: a product as __featured gives it, in the group
 * it is listed from, a group by its own setting.
 *
 * @param array $values the row's token values (before escaping)
 * @return array
 */
function pg_catalog_row_flags($values)
{
    $catalog_row_flags = array(
        'catalog_item_has_image'             => (string)($values['__image_url'] ?? '') !== '',
        'catalog_item_has_short_description' => (string)($values['__short_description'] ?? '') !== '',
        'catalog_item_has_price'             => (string)($values['__price_formatted'] ?? '') !== '',
        'catalog_item_is_featured'           => (string)($values['__featured'] ?? '') === '1',
    );
    return $catalog_row_flags;
}

/**
 * Whether the listing is paged: its "Pagination" setting (`pagination`), on
 * unless it was switched off. Off, the listing shows its first page only and
 * prints no page links; the page number in the address belongs to another
 * list. Twin: _swCatalogPagingOn() in style_designer.src.js.
 *
 * @param mixed $cfg the widget's settings
 * @return bool
 */
function pg_catalog_paging_on($cfg)
{
    return !(is_array($cfg) && isset($cfg['pagination']) && in_array($cfg['pagination'], array(false, 0, '0'), true));
}

/**
 * The listing's flags outside the card: whether anything is listed, a
 * search is in force, one or more than one result was found, the visitor
 * can choose a currency.
 *
 * @param int   $count         the groups and products listed over all pages
 * @param bool  $search_active
 * @param array $currencies    pg_sw_currency_rows()
 * @param string $back_url     the page a classic shop list goes back to
 * @return array
 */
function pg_catalog_listing_flags($count, $search_active, $currencies, $back_url = '')
{
    $catalog_flags = array(
        'has_items'           => $count > 0,
        'no_items'            => $count <= 0,
        'has_query'           => (bool)$search_active,
        'no_query'            => !$search_active,
        'many_results'        => $count > 1,
        'one_result'          => $count === 1,
        'has_back_button'     => (string)$back_url !== '',
        'has_currency_choice' => count((array)$currencies) > 1,
        'no_currency_choice'  => count((array)$currencies) <= 1,
    );
    return $catalog_flags;
}

/**
 * The card of a product row's state: a plain product's from the templates,
 * a bundle's resolved from the marked card once per state and kept in
 * $cards.
 *
 * @param array $cards        _pg_catalog_card_templates(), extended in place
 * @param bool  $rated        the product has a rating
 * @param array $bundle_flags _pg_catalog_bundle_flags()
 * @param array $row_flags    pg_catalog_row_flags(), read when the card has
 *                            an element under one
 * @return string
 */
function _pg_catalog_card_for(&$cards, $rated, $bundle_flags, $row_flags = array())
{
    if (!empty($cards['row_flagged'])) {
        // Resolved for this row's state, kept by its flags.
        $catalog_row_flags = (array)$bundle_flags + (array)$row_flags + array('has_rating' => $rated, 'no_rating' => !$rated);
        $key = 'row:' . implode(',', array_keys(array_filter($catalog_row_flags)));
        if (!isset($cards[$key])) $cards[$key] = trim(_pg_sw_resolve_visibility($cards['marked'], $catalog_row_flags));
        return $cards[$key];
    }
    if (empty($bundle_flags['is_bundle'])) {
        return $rated ? $cards['rated'] : $cards['unrated'];
    }
    $key = 'bundle_' . ($rated ? 'rated' : 'unrated') . (empty($bundle_flags['has_bundle_saving']) ? '' : '_saving');
    if (!isset($cards[$key])) {
        $cards[$key] = trim(_pg_sw_resolve_visibility($cards['marked'], array('has_rating' => $rated, 'no_rating' => !$rated) + $bundle_flags));
    }
    return $cards[$key];
}

/**
 * Whether the variants of a select group differ in rating: some have a
 * verified, starred review and some none. Only then does the product page
 * keep both has_rating / no_rating states for the variant script to switch.
 *
 * @param array $products the variant payload's products ('rating_count' is '' without a review)
 * @return bool
 */
function _pg_catalog_rating_states_differ($products)
{
    $rated = false;
    $unrated = false;
    foreach ((array)$products as $vp) {
        if (is_array($vp) && isset($vp['rating_count']) && (string)$vp['rating_count'] !== '') {
            $rated = true;
        } else {
            $unrated = true;
        }
    }
    return $rated && $unrated;
}

/**
 * Whether the variants of a select group differ in stock: some can be asked
 * for when back in stock (out_of_stock '1') and some can be bought. Only then
 * does the product page keep both can_notify states for the variant script.
 *
 * @param array $products the variant payload's products
 * @return bool
 */
function _pg_catalog_stock_states_differ($products)
{
    $out = false;
    $buyable = false;
    foreach ((array)$products as $vp) {
        if (is_array($vp) && isset($vp['out_of_stock']) && (string)$vp['out_of_stock'] === '1') {
            $out = true;
        } else {
            $buyable = true;
        }
    }
    return $out && $buyable;
}

/**
 * Wires a control of the back-in-stock form (stock_notify.php): a button
 * bound to stock_notify submits the form $form_id names, a text input bound
 * to stock_notify_email becomes its address field, filled with the
 * signed-in visitor's address, and one bound to stock_notify_phone its
 * optional mobile number field (only while the notice can go out as a text
 * message, see _pg_catalog_stock_notify_dropped()). The form is printed after the widget's own,
 * since a form cannot sit inside the add-to-cart form. A control with no
 * "Show only when" of its own takes can_notify, so it never shows for a
 * product that can be bought.
 *
 * @param array  $node    a btn component, a <button> or an <input>
 * @param string $form_id
 * @param string $email   the signed-in visitor's address, '' for a guest
 * @return bool false when the node cannot be the control it is bound as
 */
function _pg_catalog_stock_notify_control(&$node, $form_id, $email)
{
    $bindings = (isset($node['props']['_bindings']) && is_array($node['props']['_bindings'])) ? $node['props']['_bindings'] : array();
    $type = isset($node['type']) ? $node['type'] : '';
    $tag = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';
    $is_button = ($type === 'component' && isset($node['props']['componentType']) && $node['props']['componentType'] === 'btn')
        || ($type === 'semantic' && $tag === 'button');
    $value_binding = isset($bindings['value']) ? $bindings['value'] : '';
    $phone = ($value_binding === 'stock_notify_phone');
    $field = $phone || ($value_binding === 'stock_notify_email');

    if ($field ? !($type === 'semantic' && $tag === 'input') : !$is_button) {
        return false;
    }

    $managed = array('type' => 1, 'form' => 1, 'formaction' => 1, 'formmethod' => 1, 'name' => 1, 'required' => 1, 'autocomplete' => 1, 'maxlength' => 1, 'inputmode' => 1);
    $kept = array();
    $value = '';
    foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $a) {
        $name = (is_array($a) && isset($a['name'])) ? strtolower((string)$a['name']) : '';
        if ($name === '' || isset($managed[$name])) continue;
        if ($field && $name === 'value') {
            $value = isset($a['value']) ? (string)$a['value'] : '';
            continue;
        }
        $kept[] = $a;
    }

    if ($phone) {
        $kept[] = array('name' => 'type', 'value' => 'tel');
        $kept[] = array('name' => 'name', 'value' => 'phone');
        $kept[] = array('name' => 'autocomplete', 'value' => 'tel');
        $kept[] = array('name' => 'inputmode', 'value' => 'tel');
        $kept[] = array('name' => 'maxlength', 'value' => '50');
        if ($value !== '') $kept[] = array('name' => 'value', 'value' => $value);
    } elseif ($field) {
        $kept[] = array('name' => 'type', 'value' => 'email');
        $kept[] = array('name' => 'name', 'value' => 'email_address');
        $kept[] = array('name' => 'autocomplete', 'value' => 'email');
        $kept[] = array('name' => 'maxlength', 'value' => '100');
        $kept[] = array('name' => 'required', 'value' => 'required');
        if ($value === '' && $email !== '') $value = $email;
        if ($value !== '') $kept[] = array('name' => 'value', 'value' => $value);
    } elseif ($type === 'component') {
        $node['props']['btnElement'] = 'button';
        $node['props']['btnType']    = 'submit';
        $node['props']['href']       = '';
        $text = isset($node['props']['text']) && is_string($node['props']['text']) ? trim($node['props']['text']) : '';
        if ($text === '' || $text === 'Click Me' || $text === 'Button') {
            $node['props']['text'] = lang('Notify me');
        }
    } else {
        $kept[] = array('name' => 'type', 'value' => 'submit');
    }

    $kept[] = array('name' => 'form', 'value' => (string)$form_id);
    $node['props']['_attrs'] = $kept;

    if (empty($bindings['eo_visible_if'])) {
        $node['props']['_bindings']['eo_visible_if'] = 'can_notify';
    }

    return true;
}

/**
 * Whether a node bound to the back-in-stock form is left out: the requests
 * have no table yet (no form), the node cannot be the control it is bound
 * as (a link, a select), or it is the number field while no notice goes out
 * as a text message. A switched-off feature draws nothing.
 *
 * @param array $node
 * @param array $context the item view's binding context (stock_notify_form,
 *                       stock_notify_sms)
 * @return bool
 */
function _pg_catalog_stock_notify_dropped($node, $context)
{
    $bindings = (is_array($node) && isset($node['props']['_bindings']) && is_array($node['props']['_bindings'])) ? $node['props']['_bindings'] : array();
    $value = isset($bindings['value']) ? $bindings['value'] : '';
    if (!(isset($bindings['action']) && $bindings['action'] === 'stock_notify')
        && $value !== 'stock_notify_email' && $value !== 'stock_notify_phone') {
        return false;
    }
    if (empty($context['stock_notify_form'])) return true;
    if ($value === 'stock_notify_phone' && empty($context['stock_notify_sms'])) return true;
    return !_pg_catalog_stock_notify_control($node, (string)$context['stock_notify_form'], '');
}

/**
 * $html with each element at its top level carrying
 * data-pg-variant-flag="<flag>", plus `hidden` when $hidden. The attribute
 * goes into the element's own opening tag, so no box is added around it: a
 * flagged column stays the direct child of its row, a flex or grid item
 * stays the item and a paragraph keeps its content. A run of text at the top
 * level has no tag of its own and goes into a <span> with the same
 * attributes; comments and whitespace stay as they are.
 *
 * @param string $html   the content of one flagged span
 * @param string $flag   its flag (has_rating, no_rating, can_notify)
 * @param bool   $hidden whether that state is off for the product drawn first
 * @return string|null null when the markup does not balance (an element that
 *                     is not closed, a closing tag with no opening one, a tag
 *                     or comment that does not end): no element end to find
 */
function _pg_catalog_variant_flag_mark($html, $flag, $hidden)
{
    $html  = (string)$html;
    $attrs = ' data-pg-variant-flag="' . preg_replace('/[^a-z0-9_]/', '', (string)$flag) . '"' . ($hidden ? ' hidden' : '');
    // The rest of a tag after its name; a quoted attribute value may hold '>'.
    $tag_rest = '(?=[\s\/>])(?:[^>"\']|"[^"]*"|\'[^\']*\')*>';
    $void = array('area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr');
    $out = '';
    $len = strlen($html);
    $pos = 0;
    while ($pos < $len) {
        if (substr($html, $pos, 4) === '<!--') {
            $close = strpos($html, '-->', $pos + 4);
            if ($close === false) return null;
            $out .= substr($html, $pos, $close + 3 - $pos);
            $pos = $close + 3;
            continue;
        }
        if (preg_match('/\G<\/[a-zA-Z]/', $html, $m, 0, $pos)) return null;
        if (preg_match('/\G<[a-zA-Z]/', $html, $m, 0, $pos)) {
            if (!preg_match('/\G<([a-zA-Z][a-zA-Z0-9-]*)' . $tag_rest . '/', $html, $open, 0, $pos)) return null;
            $name = $open[1];
            $end  = $pos + strlen($open[0]);
            if (!in_array(strtolower($name), $void, true) && substr($open[0], -2) !== '/>') {
                // Tags of the same name, counted from this one until it is
                // closed. The lookahead in $tag_rest keeps <path> from
                // counting as <p>.
                if (!preg_match_all('/<(\/?)' . preg_quote($name, '/') . $tag_rest . '/i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $pos)) return null;
                $end   = null;
                $depth = 0;
                foreach ($tags as $t) {
                    if ($t[1][0] === '/') {
                        $depth--;
                    } elseif (substr($t[0][0], -2) !== '/>') {
                        $depth++;
                    }
                    if ($depth === 0) {
                        $end = $t[0][1] + strlen($t[0][0]);
                        break;
                    }
                }
                if ($end === null) return null;
            }
            $at = $pos + 1 + strlen($name);
            $out .= substr($html, $pos, $at - $pos) . $attrs . substr($html, $at, $end - $at);
            $pos = $end;
            continue;
        }
        // Text up to the next tag or comment; a '<' that opens neither is text.
        $next = preg_match('/<(?:!--|\/?[a-zA-Z])/', $html, $m, PREG_OFFSET_CAPTURE, $pos + 1) ? $m[0][1] : $len;
        $text = substr($html, $pos, $next - $pos);
        $out .= (trim($text) === '') ? $text : '<span' . $attrs . '>' . $text . '</span>';
        $pos = $next;
    }
    return $out;
}

/**
 * The product page's elements of the flags a variant switch can change, kept
 * in both states, for a variant group whose variants differ in them (rating:
 * has_rating / no_rating; stock: can_notify): pg_civ_variants.js shows the
 * state of the variant picked. Each marked span of a switched flag loses its
 * markers, and every element at its top level carries
 * data-pg-variant-flag="<flag>", plus `hidden` when the flag is off for the
 * product drawn first; text at its top level goes into a span of its own
 * (_pg_catalog_variant_flag_mark()). Markup that does not balance has no
 * element end to mark and is kept or cut for the product drawn first, like
 * a span of any other flag.
 *
 * @param string $html     HTML marked by _pg_sw_mark_visibility()
 * @param array  $flags    flag => bool for the product drawn first
 * @param array  $switched the flags kept in both states
 * @return string
 */
function _pg_catalog_variant_flags_keep($html, $flags, $switched = array('has_rating', 'no_rating'))
{
    if (!is_string($html) || strpos($html, '<!--pg-vis:') === false) return $html;
    return preg_replace_callback('/<!--pg-vis:([a-z0-9_]+):(\d+)-->(.*?)<!--\/pg-vis:\2-->/s', function ($m) use ($flags, $switched) {
        $on = !empty($flags[$m[1]]);
        if (!in_array($m[1], $switched, true)) {
            return $on ? _pg_catalog_variant_flags_keep($m[3], $flags, $switched) : '';
        }
        $inner  = _pg_catalog_variant_flags_keep($m[3], $flags, $switched);
        $marked = _pg_catalog_variant_flag_mark($inner, $m[1], !$on);
        if ($marked === null) return $on ? $inner : '';
        return $marked;
    }, $html);
}

/**
 * One bound of the catalog's price filter as the address carries it, typed
 * with a decimal comma or a point (pg_parse_amount()). An exponent is read
 * too, as a number box let one through into addresses since shared.
 *
 * @param mixed $value ?pmin or ?pmax
 * @return float|null not below zero, rounded to the cent; null for no bound
 */
function pg_catalog_price_filter_amount($value)
{
    if (!is_scalar($value) || !preg_match('/[0-9]/', (string)$value)) return null;

    $value  = trim((string)$value);
    $amount = (is_numeric($value) && stripos($value, 'e') !== false) ? (float)$value : pg_parse_amount($value);

    return min(1e12, max(0.0, round($amount, 2)));
}

/**
 * A bound of the price filter as its box and its chip show it: in the page's
 * decimal mark, the cents only when there are any.
 *
 * @param float|null $amount pg_catalog_price_filter_amount()
 * @return string '' for no bound
 */
function pg_catalog_price_filter_text($amount)
{
    if ($amount === null) return '';

    return pg_format_input_amount($amount, (round($amount) == $amount) ? 0 : 2);
}

/**
 * One bound of the catalog price filter in base minor units. The visitor
 * types an amount in the currency prices are shown in; dividing by the
 * display rate gives a float that can carry noise (11 / 10 * 100 is
 * 110.00000000000001), so it is rounded to six places before the lower bound
 * goes down and the upper bound goes up to a whole cent. Pure.
 *
 * @param int|float $amount the typed amount in the display currency
 * @param float $rate pg_visitor_amount(1), always above zero
 * @param bool $upper true for the maximum, false for the minimum
 * @return int
 */
function pg_catalog_price_filter_minor($amount, $rate, $upper)
{
    $minor = round($amount / $rate * 100, 6);
    return (int)($upper ? ceil($minor) : floor($minor));
}

/**
 * The price a listing sorts and filters by, as SQL: the one its cards show.
 * An offer's price is in no column, so the products it reduces are named.
 * Pure.
 *
 * @param array $discounted product id => minor units (get_discounted_product_prices())
 * @return string
 */
function pg_catalog_listing_price_sql($discounted)
{
    $whens = '';

    foreach ((array) $discounted as $id => $price) {
        if (((int) $id > 0) && is_numeric($price)) {
            $whens .= ' WHEN ' . (int) $id . ' THEN ' . (int) round((float) $price);
        }
    }

    return ($whens === '') ? 'products.price' : '(CASE products.id' . $whens . ' ELSE products.price END)';
}

/**
 * The visitor's offer prices for the listings of a page, read once a request:
 * the visitor's order, offer code and cart do not change while a page draws,
 * and a page with four listings read every active offer four times.
 *
 * @return array product id => minor units
 */
function _pg_catalog_listing_offer_prices()
{
    static $prices = null;

    if ($prices === null) {
        $prices = pg_page_offer_prices();
    }

    return $prices;
}

/**
 * pg_product_price_shown() for several products, their fixed prices read in
 * one query.
 *
 * @param array $prices product id => products.price
 * @param array $offers product id => minor units (get_discounted_product_prices())
 * @return array  product id => id, list, price, market
 */
function pg_market_products_shown($prices, $offers = array())
{
    $shown = array();

    pg_market_prices_read(array_keys((array) $prices));

    foreach ((array) $prices as $id => $price) {
        $shown[$id] = array('id' => (int) $id) + pg_product_price_shown($id, $price, $offers[$id] ?? null);
    }

    return $shown;
}

/**
 * The price a product costs in a market as SQL, for a query on `products`
 * that sorts or filters by it: what pg_market_product_price_for() works out,
 * in the market's minor units. An offer's and a member's price are in no
 * column, so those products are named; any other has its fixed price there,
 * else its base price at the rate, rounded by the market's rule and to the
 * currency's smallest unit. Pure.
 *
 * @param array $state pg_market_cart_state_for()
 * @param array $named product id => minor units in the market's currency
 * @return string
 */
function pg_market_price_sql($state, $named)
{
    $step = (int) ($state['step'] ?? 1);
    $whole = function ($sql) use ($step) {
        return ($step > 1) ? 'ROUND(' . $sql . ' / ' . $step . ') * ' . $step : $sql;
    };
    $rate = rtrim(rtrim(sprintf('%.8F', $state['rate']), '0'), '.');
    $minor = ($rate === '1') ? 'products.price' : 'ROUND(products.price * ' . $rate . ')';

    switch ($state['rounding']) {
        case 'whole':
            $minor = 'SIGN(' . $minor . ') * CEIL(ABS(' . $minor . ') / 100) * 100';
            break;
        case 'end99':
            $minor = 'SIGN(' . $minor . ') * (CEIL((ABS(' . $minor . ') + 1) / 100) * 100 - 1)';
            break;
    }

    if (($step > 1) && ($state['rounding'] !== 'none')) {
        $minor = '(' . $minor . ')';
    }

    $list = pg_market_prices_ready()
        ? 'COALESCE((SELECT ' . $whole('market_prices.price') . ' FROM market_prices WHERE market_prices.market_id = ' . (int) $state['market_id']
            . ' AND market_prices.product_id = products.id), ' . $whole($minor) . ')'
        : '(' . $whole($minor) . ')';
    $whens = '';

    foreach ((array) $named as $id => $price) {
        if (((int) $id > 0) && is_numeric($price)) {
            $whens .= ' WHEN ' . (int) $id . ' THEN ' . (int) round((float) $price);
        }
    }

    return ($whens === '') ? $list : '(CASE products.id' . $whens . ' ELSE ' . $list . ' END)';
}

/**
 * The price a page's listings sort and filter by, as SQL: the one their
 * cards show and the cart charges. In a market it is the market's, in its
 * minor units (pg_market_price_sql()), with the products an offer or the
 * member's agreed price reaches named; worked out once a request. The page
 * is then kept per country, though it may print no price.
 *
 * @return string
 */
function _pg_catalog_visitor_price_sql()
{
    static $sql = null;

    if ($sql !== null) {
        return $sql;
    }

    pg_market_cache_note();
    $state = pg_market_visitor_state();

    if ($state === null) {
        return $sql = pg_catalog_listing_price_sql(_pg_catalog_listing_offer_prices());
    }

    $offers = _pg_catalog_listing_offer_prices();
    $ids = array_filter(array_map('intval', array_keys($offers + pg_market_visitor_offers() + pg_erp_member_prices())));
    $prices = $ids ? array_column((array) db_items("SELECT id, price FROM products WHERE id IN (" . implode(',', $ids) . ")"), 'price', 'id') : array();

    return $sql = pg_market_price_sql($state, array_column(pg_market_products_shown($prices, $offers), 'price', 'id'));
}

/**
 * The rate the price filter's typed amount is divided by before it is
 * compared with that price: none in a market, whose prices are in the
 * currency the visitor types.
 *
 * @return int|float
 */
function _pg_catalog_visitor_price_rate()
{
    return (pg_market_visitor_state() !== null) ? 1 : pg_visitor_amount(1);
}

/**
 * The prices of several groups' products as the products' own cards and pages
 * print them outside a market: whole units where the shop's currency has no
 * decimals (a bundle's worked-out price may be stored with a fraction), else
 * as they are stored.
 *
 * @param array $by_group group id => (product id => products.price)
 * @param array $offers   product id => the visitor's offer price
 * @return array prices, offers: the same two, rounded
 */
function pg_catalog_own_prices($by_group, $offers)
{
    if (pg_market_cart_step_for(null) <= 1) {
        return array('prices' => $by_group, 'offers' => $offers);
    }

    foreach ($by_group as $group_id => $prices) {
        $by_group[$group_id] = array_map('pg_market_own_minor', $prices);
    }

    return array('prices' => $by_group, 'offers' => array_map('pg_market_own_minor', $offers));
}

/**
 * What a group's card says of its products' prices: the lowest and highest
 * they sell at, whether an offer reduces any, and the price before the
 * discount, given only when all of them cost the same before and cost the
 * same now. Beside a range, one product's old price would read as the
 * group's. Pure.
 *
 * @param array $prices     product id => products.price
 * @param array $discounted product id => the visitor's offer price
 * @return array|null min, max, count, discounted, original (0 for none);
 *                    null without a product
 */
function pg_catalog_group_card_price($prices, $discounted)
{
    if (!$prices) {
        return null;
    }

    $now = array();

    foreach ($prices as $id => $price) {
        $now[$id] = isset($discounted[$id]) ? (int) round($discounted[$id]) : (int) $price;
    }

    $before = array_map('intval', $prices);
    $min = min($now);
    $max = max($now);
    $same = ($min === $max) && (min($before) === max($before));

    return array(
        'min'        => $min,
        'max'        => $max,
        'count'      => count($prices),
        'discounted' => (bool) array_filter($now, function ($price, $id) use ($before) {
            return $price < $before[$id];
        }, ARRAY_FILTER_USE_BOTH),
        'original'   => ($same && ($min < min($before))) ? min($before) : 0,
    );
}

/**
 * The ORDER BY part of the catalog listing for one sort field, and whether it
 * needs the products_groups_xref join. "Name" is the title the visitor reads
 * (short_description; products.name is the SKU). Catalog order lives on the
 * group row, so without a group it falls back to the product id. While the
 * join spans a group subtree (a search or filter is on) a product meets one
 * row per group it sits in under GROUP BY products.id, and a bare
 * xref.sort_order is whichever row the server keeps: the lowest one is used,
 * as the catalog feed does. Pure.
 *
 * @param string $field 'id', 'name', 'price', 'created_at' or 'sort_order'
 * @param string $dir 'ASC'; anything else is 'DESC'
 * @param int $active_group_id 0 without a group
 * @param bool $spans_subtree the join covers the group's whole subtree
 * @param string $price_sql pg_catalog_listing_price_sql()
 * @param string $name_collation pg_language_collation(): the alphabet the
 *               names stand in; '' for the column's own
 * @return array|null array('sql' => …, 'xref' => bool); null for an unknown field
 */
function pg_catalog_listing_sort_sql($field, $dir, $active_group_id, $spans_subtree, $price_sql = 'products.price', $name_collation = '')
{
    $dir = (strtoupper((string) $dir) === 'ASC') ? 'ASC' : 'DESC';

    switch ((string) $field) {
        case 'id':
            return array('sql' => 'products.id ' . $dir, 'xref' => false);
        case 'name':
            $name_sql = 'products.short_description';

            if ($name_collation !== '') {
                $name_sql = 'CONVERT(' . $name_sql . ' USING ' . strtok($name_collation, '_') . ') COLLATE ' . $name_collation;
            }

            return array('sql' => $name_sql . ' ' . $dir, 'xref' => false);
        case 'price':
            return array('sql' => $price_sql . ' ' . $dir, 'xref' => false);
        case 'created_at':
            // products.timestamp is the last edit, so the id, given in the
            // order the products were added, is read.
            return array('sql' => 'products.id ' . $dir, 'xref' => false);
        case 'sort_order':
            if ((int) $active_group_id <= 0) {
                return array('sql' => 'products.id ' . $dir, 'xref' => false);
            }

            return array('sql' => ($spans_subtree ? 'MIN(xref.sort_order) ' : 'xref.sort_order ') . $dir, 'xref' => true);
    }

    return null;
}

/**
 * The query string of the listing's "clear filters" address: the visitor's
 * parameters without the filters (pmin, pmax, stock, sort, attr and the
 * attribute filters' pg_attr_<id>), the page number and any array value,
 * keys and values encoded. The search text and a homepage catalog's group
 * (cat) stay: they are not filters. The caller passes
 * _pg_sw_query_params(), so the router's page name on a pretty address is
 * not repeated (/shop/shoes?page=shop%2Fshoes&query=x).
 *
 * @param array  $params     the query parameters
 * @param string $page_param the listing's page number parameter
 * @return string            without the leading '?', '' when nothing is left
 */
function _pg_catalog_clear_filters_query($params, $page_param)
{
    $drop  = array('pmin', 'pmax', 'stock', 'sort', 'attr', (string)$page_param);
    $pairs = array();
    foreach (is_array($params) ? $params : array() as $k => $v) {
        if (in_array((string)$k, $drop, true) || strncmp((string)$k, 'pg_attr_', 8) === 0 || is_array($v)) continue;
        $pairs[] = urlencode((string)$k) . '=' . urlencode((string)$v);
    }
    return implode('&', $pairs);
}

// $url without its cart_added parameters (the notice of an add to cart that
// came back to the page), the other parameters kept as they were written.
// The address a catalog add form returns to when catalog_detail.php refuses
// the add.
function _pg_catalog_return_url($url)
{
    $url = (string)$url;
    $hash = '';
    $hash_pos = strpos($url, '#');
    if ($hash_pos !== false) {
        $hash = substr($url, $hash_pos);
        $url  = substr($url, 0, $hash_pos);
    }
    $q_pos = strpos($url, '?');
    if ($q_pos === false) return $url . $hash;
    $kept = array();
    foreach (explode('&', substr($url, $q_pos + 1)) as $pair) {
        if ($pair === '') continue;
        $eq = strpos($pair, '=');
        if (urldecode($eq === false ? $pair : substr($pair, 0, $eq)) === 'cart_added') continue;
        $kept[] = $pair;
    }
    return substr($url, 0, $q_pos) . ($kept ? '?' . implode('&', $kept) : '') . $hash;
}

// The products a group card's price range is made of: donations are left out,
// their amount is the visitor's to choose. With $sets_only a group holding
// nothing but donations keeps them, and its range is that of the suggested
// amounts.
function _pg_catalog_range_rows($rows, $sets_only) {
    $priced = array();
    foreach ($rows as $row) {
        if (($row['selection_type'] ?? '') !== 'donation') $priced[(int)$row['gid']] = true;
    }

    return array_values(array_filter($rows, function ($row) use ($priced, $sets_only) {
        return ($row['selection_type'] ?? '') !== 'donation' || ($sets_only && !isset($priced[(int)$row['gid']]));
    }));
}

// One page of a list whose $set_count variant sets stand before its products,
// $limit items from the item $from on: how many sets and how many products it
// draws, and the product it goes on from. Pure.
function _pg_catalog_sets_page($set_count, $from, $limit)
{
    $sets = max(0, min($set_count - $from, $limit));
    return array('sets' => $sets, 'products' => $limit - $sets, 'from' => max(0, $from - $set_count));
}

function _render_system_widget_catalog_listing($product_group_id, $tree_json, $widget_id, $cfg = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');
    $product_group_id = (int)$product_group_id;  // 0 = all groups
    $widget_id        = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    // ── Resolve config values with defaults ───────────────────────────────
    // Built from a classic shop page (catalog_classic_page.php).
    $_pg_classic = is_array($cfg) && !empty($cfg['classic_page']);
    if ($_pg_classic) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_classic_page.php');
        $product_group_id = pg_classic_page_root($product_group_id);
    }
    $items_per_page = isset($cfg['items_per_page']) ? (int)$cfg['items_per_page'] : 10;
    if ($items_per_page <= 0)  $items_per_page = 10;
    if ($items_per_page > 500) $items_per_page = 500;

    $max_results = isset($cfg['max_results']) ? (int)$cfg['max_results'] : 0;
    if ($max_results < 0) $max_results = 0;
    if ($max_results > 100000) $max_results = 100000;

    $search_enabled = !empty($cfg['search_enabled']);
    $search_width_map = array('full' => 'w-100', 'half' => 'w-50', 'quarter' => 'w-25', 'auto' => 'w-auto');
    $search_width_key = (isset($cfg['search_width']) && isset($search_width_map[$cfg['search_width']]))
                            ? $cfg['search_width'] : 'full';
    $search_width_cls = $search_width_map[$search_width_key];
    $search_label = (isset($cfg['search_label']) && is_string($cfg['search_label']) && $cfg['search_label'] !== '')
                        ? mb_substr($cfg['search_label'], 0, 100, 'UTF-8') : (string)lang('Search...');

    $empty_message = (isset($cfg['empty_message']) && is_string($cfg['empty_message']) && $cfg['empty_message'] !== '')
                        ? $cfg['empty_message'] : (string)lang('No products found.');

    // Catalog order-by whitelist. Defaults to sort_order (per-group ranking) which
    // matches user expectation "as arranged in product_groups".
    $order_by_field    = isset($cfg['order_by_field']) ? (string)$cfg['order_by_field'] : 'sort_order';
    $order_by_direction = (isset($cfg['order_by_direction']) && strtoupper($cfg['order_by_direction']) === 'ASC') ? 'ASC' : 'DESC';
    $order_by_2_field    = isset($cfg['order_by_2_field']) ? (string)$cfg['order_by_2_field'] : '';
    $order_by_2_direction = (isset($cfg['order_by_2_direction']) && strtoupper($cfg['order_by_2_direction']) === 'ASC') ? 'ASC' : 'DESC';

    // ── Phase 2 config: drill-down + frontend sort/filter ─────────────────
    // Group click behaviour:
    //   none       → groups not navigable; widget always lists products of $product_group_id
    //   variant_sets → as none, and a variant set of the group (a 'select' group) is one more
    //                item of the list, before the products; other groups are not drawn
    //   drill_down → ?cat=N URL param activates a child group in-place (alt groups + their products)
    //   page       → group click redirects to a dedicated catalog page (group_nav_page_id)
    // Default is 'drill_down', NOT 'none' — a catalog that lists only products
    // and silently swallows its sub-categories doesn't match what anyone means
    // by "catalog". The legacy catalog page type has always rendered browsable
    // sub-groups alongside products in the same grid (see /shop-sidebar), and
    // that's the behaviour a designer expects the moment they drop the widget.
    // 'none' remains available as an explicit opt-out for single-group product
    // strips (e.g. a "featured products" band on a landing page).
    $group_navigation = isset($cfg['group_navigation']) ? (string)$cfg['group_navigation'] : 'drill_down';
    if (!in_array($group_navigation, array('none', 'variant_sets', 'drill_down', 'page'), true)) $group_navigation = 'drill_down';
    // Groups are not navigable there: but for the sets' cards it is 'none'.
    $_pg_sets_only = ($group_navigation === 'variant_sets');
    if ($_pg_sets_only) $group_navigation = 'none';
    $group_nav_page_id = isset($cfg['group_nav_page_id']) ? (int)$cfg['group_nav_page_id'] : 0;

    $sort_control_enabled = !empty($cfg['sort_control_enabled']);
    // Whitelist of which sort options the dropdown should expose. Stored as
    // an array of canonical keys; unknown keys are silently dropped.
    $valid_sort_options = array('sort_order', 'name_asc', 'name_desc', 'price_asc', 'price_desc', 'newest');
    $sort_options = array();
    if (isset($cfg['sort_options']) && is_array($cfg['sort_options'])) {
        foreach ($cfg['sort_options'] as $so) {
            if (in_array($so, $valid_sort_options, true)) $sort_options[] = $so;
        }
    }
    if (!$sort_options) $sort_options = $valid_sort_options;  // empty → enable all by default

    $price_filter_enabled = !empty($cfg['price_filter_enabled']);

    $stock_filter_enabled = !empty($cfg['stock_filter_enabled']);
    $stock_filter_default = !empty($cfg['stock_filter_default']);

    // ── Phase 2.5 config: attribute filters ──────────────────────────────
    // show_attribute_filters  — display attribute-based filter UI (checkboxes/buttons).
    // attribute_filter_style  — 'checkboxes' (default) or 'buttons'.
    $attr_filter_enabled = !empty($cfg['show_attribute_filters']);
    $attr_filter_style   = (isset($cfg['attribute_filter_style']) && $cfg['attribute_filter_style'] === 'buttons') ? 'buttons' : 'checkboxes';

    // ── URL params (shared) ───────────────────────────────────────────────
    // The page number reads the listing's own `page_param` when it has one,
    // else page_number, which running sites' addresses carry
    // (pg_sw_list_page_param()); `offset` skips the first products.
    $page_param     = pg_sw_list_page_param($cfg);
    $offset_records = pg_sw_list_offset($cfg);
    $query_param    = 'query';
    $paging_on      = pg_catalog_paging_on($cfg);
    $current_page   = ($paging_on && isset($_GET[$page_param])) ? max(1, (int)$_GET[$page_param]) : 1;
    // One value only (?query[]=x is no search), cut at 100 characters, not
    // bytes: a cut inside a multi-byte letter left invalid UTF-8, which h()
    // prints as nothing, so the search box came back empty.
    $search_query = ($search_enabled && isset($_GET[$query_param]) && is_scalar($_GET[$query_param])) ? trim((string)$_GET[$query_param]) : '';
    if ($_pg_classic && $search_query === '') $search_query = pg_classic_page_old_query(_pg_sw_current_page_id(), $search_enabled);
    if (mb_strlen($search_query) > 100) $search_query = mb_substr($search_query, 0, 100);
    $search_active = ($search_enabled || $_pg_classic) && $search_query !== '';

    // ── Active group resolution (path-based) ──────────────────────────────
    // Drill-down state lives in the URL path: /{liste_page}/{group_address_name}.
    // Router parses the leading segment as $page_name; the trailing segment is
    // the active group's address_name. We strip everything after the first '/'
    // (no multi-level drilldown URLs — folder hierarchy is reconstructed via
    // product_groups.parent_id, not the URL).
    //
    // Falls back to the widget's configured product_group_id when:
    //   - no path segment was supplied,
    //   - the segment is empty or too long, or
    //   - the slug doesn't match any enabled product group.
    $active_group_id   = $product_group_id;
    $url_drill_active  = false;  // true when URL path resolved an active group
    $url_segment_invalid = false;  // true when URL provided a segment but no group matched
    $base_path         = defined('PATH') ? PATH : '/';
    $page_slug_full    = isset($_GET['page']) ? (string)$_GET['page'] : '';
    $listing_page_slug = $page_slug_full;
    $_lps_pos = mb_strpos($listing_page_slug, '/', 0, 'UTF-8');
    if ($_lps_pos !== false) {
        $listing_page_slug = mb_substr($listing_page_slug, 0, $_lps_pos, 'UTF-8');
    }
    // Catalog hosted on the HOMEPAGE has no page slug ($listing_page_slug
    // empty). Path-based drill URLs like `/<group-slug>/` would 404 because
    // the router treats unknown slugs as missing pages — a `/<slug>` URL
    // would need a Pinegrap page named exactly that slug to exist.
    //
    // For the homepage case we therefore fall back to a query-string drill:
    //   /?cat=<group-slug>
    // The flag below switches both URL building (links use `?cat=…`) and
    // active group detection (read from `?cat=…` instead of the path).
    $is_homepage_catalog = ($listing_page_slug === '');
    // Base URL for drill-down links on this listing page.
    // When the catalog widget is on the homepage the page slug is empty —
    // in that case $base_path already ends with '/', so we MUST NOT append
    // another '/' or the resulting URL becomes '//<group_slug>' (broken,
    // routes to a different host in some browsers).
    $listing_path_base = $base_path . ($listing_page_slug !== ''
        ? encode_url_path($listing_page_slug) . '/'
        : '?cat=');
    // Bare URL for the listing page (no group segment) — used by "clear group"
    // / breadcrumb-root / chip-clear links. For homepage catalog this is
    // just $base_path (e.g. '/').
    $listing_root_url  = $base_path . encode_url_path($listing_page_slug);

    // Where a group link leads. Drill-down stays on this page; 'page' sends
    // it to the chosen catalog page, which takes the group the same way
    // (/<page>/<group> on a designed and a classic catalog page alike). A
    // target that is unset, unresolved or gone falls back to drill-down so
    // the groups still lead somewhere.
    $group_link_base = $listing_path_base;
    if ($group_navigation === 'page') {
        $_gn_name = $group_nav_page_id > 0
            ? (string)db_value("SELECT page_name FROM page WHERE page_id = '" . (int)$group_nav_page_id . "' LIMIT 1")
            : '';
        if ($_gn_name !== '') {
            $group_link_base = $base_path . encode_url_path($_gn_name) . '/';
        } else {
            $group_navigation = 'drill_down';
        }
    }

    // Resolve the active group from the URL.
    // Path-based mode (catalog on a dedicated page):
    //     `/<page-slug>/<group-slug>` — split at the first '/'.
    // Query-based mode (homepage catalog):
    //     `/?cat=<group-slug>` — read from $_GET['cat'].
    $segment = '';
    if ($is_homepage_catalog) {
        $segment = (isset($_GET['cat']) && is_scalar($_GET['cat'])) ? trim((string)$_GET['cat']) : '';
    } elseif ($page_slug_full !== '' && $_lps_pos !== false) {
        $segment = mb_substr($page_slug_full, $_lps_pos + 1, null, 'UTF-8');
        $next_slash = mb_strpos($segment, '/', 0, 'UTF-8');
        if ($next_slash !== false) $segment = mb_substr($segment, 0, $next_slash, 'UTF-8');
        $segment = urldecode(trim($segment));
        // Beside a record view with pretty addresses, a list that opens no
        // group by address leaves the segment to it: it is the record's name.
        if ($segment !== '' && $group_navigation === 'none' && pg_sw_record_reads_segment(pg_sw_page_widgets(_pg_sw_current_page_id()))) $segment = '';
    }
    // A group segment in the page's path is this widget's to answer: a
    // drill-down or its own 404 below.
    if (!$is_homepage_catalog && $segment !== '') pg_sw_segment_read(true);
    // The classic page searches its own group at every address.
    if ($_pg_classic && $search_active) $segment = '';
    if ($_pg_classic && $segment !== '' && !$is_homepage_catalog) {
        $_pg_answer = pg_classic_page_group_refused();
        if ($_pg_answer !== null) return $_pg_answer;
    }
    if ($segment !== '' && strlen($segment) <= 200) {
        $found_id = (int)db_value(
            "SELECT id FROM product_groups
             WHERE address_name = '" . e($segment) . "'
               AND enabled = 1
             LIMIT 1"
        );
        // A group that only pages closed to the visitor list is not there.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
        if (pg_catalog_group_closed($found_id)) $found_id = 0;
        if ($found_id > 0) {
            $active_group_id  = $found_id;
            $url_drill_active = true;
        } else {
            // Segment provided but no enabled group matched — treat as
            // a 404-ish URL. Catalog renders an alert instead of falling
            // through to the configured default group (which would be
            // misleading: visitor typed a category that doesn't exist).
            $url_segment_invalid = true;
        }
    }

    // Bail early when the URL carried an unmatched group segment, BEFORE
    // doing any expensive query / filter / pagination work: the widget is
    // drawn as its message area alone, carrying the empty message, so the
    // designer's container and message styling stay.
    if ($url_segment_invalid) {
        // A 404, not the page, unless a product detail widget on the same
        // page may still show a product by that address.
        $asked = true;
        foreach (pg_sw_page_widgets(_pg_sw_current_page_id()) as $w) {
            if (isset($w['cfg']['regionType']) && $w['cfg']['regionType'] === 'catalog_item_view') {
                $asked = false;
                break;
            }
        }
        if ($asked) pg_sw_item_missing(true);
        else pg_sw_catalog_left('catalog_listing');
        return '<div class="pg-sw-cl-not-found">'
             . _pg_sw_render_message_only(json_decode($tree_json, true), 'catalog_listing', h($empty_message), 'warning')
             . '</div>';
    }

    // ?sort=... — only honored when sort_control_enabled
    // One value only: ?sort[]=x is no sort (a cast array is a warning).
    $sort_url_key = ($sort_control_enabled && isset($_GET['sort']) && is_scalar($_GET['sort'])) ? (string)$_GET['sort'] : '';
    if (!in_array($sort_url_key, $valid_sort_options, true)) $sort_url_key = '';

    // ?pmin / ?pmax — values are in display units (TL, USD), converted to cents for SQL
    $pmin_param = ($price_filter_enabled && isset($_GET['pmin'])) ? pg_catalog_price_filter_amount($_GET['pmin']) : null;
    $pmax_param = ($price_filter_enabled && isset($_GET['pmax'])) ? pg_catalog_price_filter_amount($_GET['pmax']) : null;
    if ($pmin_param !== null && $pmax_param !== null && $pmax_param < $pmin_param) {
        $pmax_param = $pmin_param;  // swap-resistant: clamp upper to at least lower
    }

    // ?stock — explicit override of the configured default
    if ($stock_filter_enabled) {
        $stock_filter_active = isset($_GET['stock']) ? ((int)$_GET['stock'] === 1) : $stock_filter_default;
    } else {
        $stock_filter_active = false;
    }

    // ?pg_attr_{attr_id}={option_id} — attribute filter params.
    // Uses pg_attr_ prefix to avoid collision with page/form/generic params.
    // Only one option per attribute is supported; multiple attributes can be
    // combined (AND semantics — product must satisfy all selected attributes).
    // A number attribute is asked for by a range, a yes or no one by a tick
    // (catalog_list_range.php): $_pg_ranges names those, none in most shops.
    $active_attr_filters = array();  // [attribute_id(int) => option_id(int), or "10..25" for a range]
    $_pg_ranges = array();
    if ($attr_filter_enabled) {
        foreach ((array)$_GET as $_pgak => $_pgav) {
            if ((strncmp($_pgak, 'pg_attr_', 8) === 0) && is_scalar($_pgav) && (strpos((string)$_pgav, '..') === false)) {
                $_pgaid = (int)substr($_pgak, 8);
                $_pgaov = (int)$_pgav;
                if ($_pgaid > 0 && $_pgaov > 0) {
                    $active_attr_filters[$_pgaid] = $_pgaov;
                }
            }
        }
        // A way to look at the product narrows no list, also where an old
        // address asks for it.
        $active_attr_filters = pg_product_attribute_without_views($active_attr_filters);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_list_range.php');
        $_pg_ranges = pg_catalog_range_kinds();
        $active_attr_filters = pg_catalog_range_filters($active_attr_filters, $_GET, $_pg_ranges);
    }

    // Decode + split the widget tree into static + loop-template halves.
    $tree_decoded = json_decode($tree_json, true);
    if (!is_array($tree_decoded)) return '';

    // The filter chosen here goes along into a group: its card gives the
    // price range of the matching products, so the click shows those.
    $group_filter_query = pg_catalog_group_filter_query($pmin_param, $pmax_param,
        ($stock_filter_enabled && isset($_GET['stock'])) ? $stock_filter_active : null, $active_attr_filters, $sort_url_key);

    // Messages: liveform 'catalog_detail' — a card's add-to-cart posts to
    // catalog_detail.php, which sends a refusal (out of stock, bad quantity)
    // back to this page under that name. An unnamed node would take the
    // messages of a form beside it (the footer's sign-up form among them).
    _pg_inject_messages_node($tree_decoded, 'catalog_detail');

    // ── Designer bindings pre-process ────────────────────────────────────
    // Convert section / action / value bindings on user-placed nodes into
    // concrete attrs + placeholder tokens. Section bindings collapse into
    // custom_html nodes carrying tokens like ^^__group_tree_inner_html^^ that the
    // $page_tokens substitution at the end of this function resolves.
    //
    // Context bag: precompute the deterministic bits the binding pass needs
    // (offcanvas id, clear-all URL, search field name + current value, hidden
    // GET pairs to preserve other params). Anything that depends on later-
    // computed HTML stays out of the bag — those bind via tokens.
    $_pg_off_id = 'pgFilters' . (int)$widget_id;
    $_pg_clear_query_keys = array('cat', 'sort', 'pmin', 'pmax', 'stock', $query_param, $page_param);
    if (!empty($_GET) && is_array($_GET)) {
        foreach (array_keys($_GET) as $_pg_gk) {
            if (strncmp($_pg_gk, 'pg_attr_', 8) === 0) $_pg_clear_query_keys[] = $_pg_gk;
        }
    }
    // The router's page name on a pretty address is left out, as the
    // widget's own search box does: it would only repeat the path.
    $_pg_search_hidden = _pg_sw_hidden_query_inputs(array((string)$query_param, (string)$page_param));
    if ($_pg_classic) $_pg_search_hidden = _pg_sw_hidden_query_inputs(array_merge(array((string)$query_param, (string)$page_param), pg_classic_page_search_names(_pg_sw_current_page_id())));
    $_pg_bindings_used = array();
    _apply_catalog_listing_bindings($tree_decoded, array(
        'filters_offcanvas_id' => $_pg_off_id,
        'clear_filters_url'    => '?' . _build_clear_filters_query($_pg_clear_query_keys),
        // The classic form keeps the group's address, to come back to it cleared.
        'search_action_url'    => $_pg_classic ? (string)strtok(get_request_uri(), '?') : $listing_root_url,
        'search_query_param'   => $query_param,
        'search_query'         => $search_query,
        'search_hidden_html'   => $_pg_search_hidden,
        // Accessible name for a bound search box the layout left unnamed.
        'search_label'         => (string)lang('Search products'),
        // Feature switches — nodes bound to a switched-off feature are
        // dropped from the output entirely (see _pg_catalog_binding_disabled).
        'search_ui_enabled'    => $search_enabled,
        'filters_ui_enabled'   => ($price_filter_enabled || $stock_filter_enabled || $attr_filter_enabled),
        'paging_ui_enabled'    => $paging_on,
        // The favourite heart: left out without the wishlist table, drawn
        // as designed in the editor's Preview (_pg_catalog_wishlist_heart()).
        'wishlist_ready'       => pg_wishlist_ready(),
        'wishlist_preview'     => (bool)pg_sw_preview_overrides(),
    ), $_pg_bindings_used);

    // A layout's currency choice (a currency_id control): the visitor's
    // currencies, shown by has_currency_choice.
    $_pg_currencies = array();
    if (strpos((string)$tree_json, 'currency_id') !== false) {
        pg_widget_load('cart');
        $_pg_currencies = pg_sw_currency_rows();
        pg_sw_currency_picker($tree_decoded, $widget_id, $_pg_currencies, defined('VISITOR_CURRENCY_ID') ? (int)VISITOR_CURRENCY_ID : 0);
    }

    $split = _split_widget_tree($tree_decoded);

    // The card comes in two states, with and without a rating (has_rating /
    // no_rating); $loop_template is the one without. A bundle's card also
    // resolves is_bundle / has_bundle_saving (_pg_catalog_card_for()). A group row has no
    // rating state and takes $loop_template_group, which draws neither (or
    // the card without a rating when only empty wrappers would be left).
    if ($split['loop_children'] === null) {
        $_pg_cards     = _pg_catalog_card_templates(array($tree_decoded));
        $static_html   = '';
    } else {
        $_pg_cards     = _pg_catalog_card_templates($split['loop_children']);
        // The paging flags are known after the count: their parts of the
        // surround are marked here and kept or cut at the end.
        _pg_sw_mark_visibility($split['static_tree'], array_merge(array('has_prev_page', 'has_next_page', 'has_more_pages'), array_keys(pg_catalog_listing_flags(0, false, array()))));
        $static_html   = trim(_render_tree_node($split['static_tree'], 0, 0));
    }
    $loop_template       = $_pg_cards['unrated'];
    $loop_template_group = $_pg_cards['group'];

    // ── Resolve order_by → SQL clause (whitelist!) ────────────────────────
    // Catalog's sort_order lives on products_groups_xref (per-group), so a
    // group filter is required for it to be meaningful. Without group, we
    // fall back to the product id which is at least stable.
    //
    // URL `?sort=...` (when sort_control_enabled) takes precedence over the
    // configured order_by; otherwise the two-level configured order applies.
    // While a search or filter is on, the listing joins the group rows of
    // the whole subtree (see $_pg_narrowing_active below), so a product in
    // two of its groups has two sort orders.
    $_pg_spans_subtree = ($active_group_id > 0)
                         && ($search_active
                             || !empty($active_attr_filters)
                             || $pmin_param !== null
                             || $pmax_param !== null
                             || $stock_filter_active);
    $order_join_xref = false;
    $_resolve_order = function ($field, $dir) use (&$order_join_xref, $active_group_id, $_pg_spans_subtree) {
        $price_sql = ($field === 'price') ? _pg_catalog_visitor_price_sql() : 'products.price';
        $sort = pg_catalog_listing_sort_sql($field, $dir, $active_group_id, $_pg_spans_subtree, $price_sql,
            pg_language_collation(pg_tr_source_language(), pg_list_search_connection_charset()));
        if ($sort === null) return null;
        if ($sort['xref']) $order_join_xref = true;
        return $sort['sql'];
    };
    // URL sort key → (field, dir) mapping
    $url_sort_map = array(
        'sort_order' => array('sort_order', 'ASC'),
        'name_asc'   => array('name',       'ASC'),
        'name_desc'  => array('name',       'DESC'),
        'price_asc'  => array('price',      'ASC'),
        'price_desc' => array('price',      'DESC'),
        'newest'     => array('created_at', 'DESC'),
    );
    $order_parts = array();
    if ($sort_url_key !== '' && isset($url_sort_map[$sort_url_key])) {
        $r = $_resolve_order($url_sort_map[$sort_url_key][0], $url_sort_map[$sort_url_key][1]);
        if ($r) $order_parts[] = $r;
    }
    if (!$order_parts) {
        $primary = $_resolve_order($order_by_field, $order_by_direction);
        $order_parts[] = $primary ? $primary : "products.id $order_by_direction";
        if ($order_by_2_field !== '') {
            $secondary = $_resolve_order($order_by_2_field, $order_by_2_direction);
            if ($secondary) $order_parts[] = $secondary;
        }
        // The classic list's second order is the SKU.
        if ($_pg_classic) $order_parts[] = 'products.name ASC';
    }
    // Final tie-breaker so identical primary/secondary values don't reorder
    // mid-page on subsequent loads.
    $order_parts[] = "products.id DESC";
    $order_by_sql  = implode(', ', $order_parts);
    // The Preview's cases "Long" (the most text first) and "Sold out" (the
    // products that cannot be bought first).
    $order_by_sql  = pg_preview_as_order('long', "CHAR_LENGTH(COALESCE(products.name, '')) + CHAR_LENGTH(COALESCE(products.full_description, ''))")
                   . pg_preview_as_order('sold_out', "products.inventory = 1 AND " . pg_stock_web_sql() . " <= 0 AND products.backorder = 0")
                   . $order_by_sql;

    // ── Build the unified WHERE conditions array ─────────────────────────
    // Always: products.enabled = 1
    // Optional: search (name + short/full descriptions)
    //           price filter (BETWEEN — converts display units → cents)
    //           stock filter (excludes out-of-stock)
    $extra_conditions = '';
    if ($search_active) {
        // Multi-field search — visitor's text matches against ANY of the
        // searchable product columns OR any of the product's attribute
        // option labels. Previously we only checked name + short/full
        // description, which missed products findable by tag (keywords /
        // meta_keywords), by URL slug (address_name), or by variant value
        // ("yeşil" should find products with Renk=Yeşil attribute). Result
        // was inconsistent search ("kısmen çalışıyor"). Wider field set
        // makes search match visitor expectations across the board.
        // A % or _ the visitor types is a plain character, not a wildcard,
        // and I, İ, ı and i are one letter, as in the site search: a plain
        // LIKE under utf8mb4_unicode_ci keeps ı apart, so "LAMBASI" missed
        // "Masa Lambası".
        $_pg_search_charset = pg_list_search_connection_charset();
        $_pg_search_columns = array_merge(array(
            'products.name', 'products.short_description', 'products.full_description', 'products.details',
            'products.keywords', 'products.meta_keywords', 'products.meta_description', 'products.address_name',
        ), pg_product_search_columns('site'), pg_product_search_columns('options'));
        // On a page in another language the words it shows are found too.
        $_pg_search_shown = pg_tr_search_shop($search_query);
        $extra_conditions .= ' AND ' . pg_catalog_product_search_sql($search_query, $_pg_search_columns, $_pg_search_charset, $_pg_search_shown) . ' ';
    }
    // The text searched is kept apart: from here on $extra_conditions holds
    // the filters alone, which the group cards ask too.
    $_pg_search_where = $extra_conditions;
    $extra_conditions = '';
    // While a text is typed the products that carry it in their name stand
    // first (pg_shop_search_ids()), unless the visitor chose a sort;
    // going back to "Default order" in the sort box is choosing none.
    $_pg_best_first = $search_active && in_array($sort_url_key, array('', 'sort_order'), true);
    if ($pmin_param !== null || $pmax_param !== null) {
        // The visitor types the range in the currency the prices are shown
        // in; the stored prices are in the base currency, a market's in its own.
        $_pf_rate = _pg_catalog_visitor_price_rate();
        $_pf_price = _pg_catalog_visitor_price_sql();
        if ($pmin_param !== null) {
            $extra_conditions .= " AND $_pf_price >= '" . pg_catalog_price_filter_minor($pmin_param, $_pf_rate, false) . "' ";
        }
        if ($pmax_param !== null) {
            $extra_conditions .= " AND $_pf_price <= '" . pg_catalog_price_filter_minor($pmax_param, $_pf_rate, true) . "' ";
        }
    }
    if ($stock_filter_active) {
        // "Only items in stock" — invert the out-of-stock derivation.
        $extra_conditions .= " AND NOT (products.inventory = 1
                                    AND " . pg_stock_web_sql() . " <= 0
                                    AND products.backorder = 0) ";
    }

    // Attribute EXISTS filters — one correlated subquery per selected
    // {attribute_id, option_id} pair.  Multiple attributes are AND-combined:
    // a product must satisfy every selected attribute to appear in results.
    if ($active_attr_filters) {
        foreach ($active_attr_filters as $_af_aid => $_af_oid) {
            if (isset($_pg_ranges[$_af_aid])) {
                $extra_conditions .= pg_catalog_range_sql($_af_aid, $_pg_ranges[$_af_aid], $_af_oid);
                continue;
            }
            $extra_conditions .= " AND EXISTS (
                SELECT 1 FROM products_attributes_xref _pax
                WHERE _pax.product_id   = products.id
                  AND _pax.attribute_id = '" . (int)$_af_aid . "'
                  AND _pax.option_id    = '" . (int)$_af_oid . "'
            ) ";
        }
    }

    $search_where = $_pg_search_where . $extra_conditions;
    // The Preview's case "Empty": the listing as it is with no product.
    $search_where .= pg_preview_as_empty_where();

    // What the classic page lists, groups and products in one order, while
    // nothing chosen in the editor or by the visitor asks for another list.
    $_pg_classic_list = null;
    if ($_pg_classic && $group_navigation !== 'none' && $loop_template_group !== '' && $extra_conditions === '' && $sort_url_key === ''
        && $order_by_field === 'sort_order' && $order_by_direction === 'ASC' && $order_by_2_field === ''
        && $offset_records === 0 && $max_results === 0 && !pg_preview_as_flag('empty') && !pg_preview_as_flag('long') && !pg_preview_as_flag('sold_out')) {
        $_pg_classic_list = pg_classic_page_list($active_group_id, $search_active ? $search_query : '', $current_page, $items_per_page);
        $_pg_best_first = false;
    }

    // Group filter: when set, INNER JOIN xref WHERE xref.product_group = X.
    // Use $active_group_id (URL-overridable in drill-down mode) instead of
    // the bare config value — that's what makes ?cat=N actually filter rows.
    //
    // Scope depends on what the visitor is doing:
    //
    //   • Plain browsing → DIRECT members only. The grid is a folder listing:
    //     sub-category cards plus the products that live in this group itself.
    //     Pulling the whole subtree here would dump every descendant product
    //     next to the very category cards that lead to them.
    //
    //   • Search or any filter active → WHOLE SUBTREE. The moment the visitor
    //     narrows by attribute / price / stock / text they've stopped browsing
    //     folders and started asking "show me matching products, wherever they
    //     are". Direct-only scoping made that combination useless: the filter
    //     offcanvas offers options collected across the subtree (see the
    //     attribute query below), so picking "Renk: Yeşil" at a catalog root
    //     returned zero results even though the option was on the list — the
    //     chairs live in a sub-category. Widening only while filtering keeps
    //     the browse experience intact and makes the filters mean what they say.
    $_pg_narrowing_active = ($search_active
                             || !empty($active_attr_filters)
                             || $pmin_param !== null
                             || $pmax_param !== null
                             || $stock_filter_active);
    $group_join  = '';
    $group_where = '';
    if ($active_group_id > 0) {
        if ($_pg_narrowing_active) {
            $_pg_scope    = _pg_catalog_group_subtree_ids(array($active_group_id));
            $_pg_scope_ids = isset($_pg_scope[$active_group_id])
                                ? $_pg_scope[$active_group_id]
                                : array($active_group_id);
            $_pg_scope_list = implode(',', array_map('intval', $_pg_scope_ids));
            $group_join = "INNER JOIN products_groups_xref xref
                              ON xref.product = products.id
                             AND xref.product_group IN ($_pg_scope_list)";
        } else {
            $group_join = "INNER JOIN products_groups_xref xref
                              ON xref.product = products.id
                             AND xref.product_group = '" . (int)$active_group_id . "'";
        }
        // In the join, so that every query of the list reads it.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
        $_pg_open_products = pg_catalog_open_below_sql($active_group_id)['products'];
        if ($_pg_open_products !== '') $group_join .= " AND $_pg_open_products";
        $group_where = '';
    } elseif ($order_join_xref) {
        $group_join = "LEFT JOIN products_groups_xref xref ON xref.product = products.id";
    }

    // ── Build the search box HTML ─────────────────────────────────────────
    $search_html = '';
    if ($search_enabled) {
        $search_html = _pg_sw_search_box_html($query_param, $search_query, $search_label, $search_width_cls, $page_param);
    }

    // As an element the records' parent may hold (an item in a list, a column
    // in a grid row).
    $empty_html = pg_sw_state_message_html($empty_message, $split['loop_parent'], 'pg-sw-empty', pg_sw_row_cells($loop_template));

    // ── Resolve detail page URL prefix (catalog uses /slug/<address_name> path style) ──
    // INTENTIONALLY independent of $_GET / pagination state — see the form_list_view
    // counterpart for the longer rationale.
    //
    // Computed early so that breadcrumb / group_tree / child_groups (built
    // further down) have access even when we hit a "no products" early-exit.
    // The $detail_url_prefix is needed by the group tree to choose between
    // listing-drill URLs and select-group variant-chooser URLs.
    // No page picked: the site's catalog detail page (see the helper) —
    // otherwise every "View" button was a dead href="#".
    $detail_page_id    = isset($cfg['detail_page_id']) ? (int)$cfg['detail_page_id'] : 0;
    $detail_url_prefix = '';
    $detail_page_name  = pg_sw_catalog_detail_page_name($detail_page_id);
    if ($detail_page_name !== '') {
        $detail_url_prefix = $base_path . encode_url_path($detail_page_name) . '/';
    }

    // The choices drawn by their attribute's kind; null in a shop without one.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_list_choice.php');
    $_pg_choice = pg_catalog_choice_open($detail_url_prefix, $base_path, $active_attr_filters);

    // The views of the shop's products (a lamp lit and unlit); null in a shop
    // without one, and in an e-mail, where nothing could switch them.
    $_pg_view = null;
    $_pg_scope = pg_sw_finish_scope();
    if (empty($_pg_scope['email']) && pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_view_shop.php');
        $_pg_view = pg_product_view_list_open($base_path);
    }

    // Resolve the active group's name once (used for __category_name when
    // a group filter is in effect — including drill-down's URL-driven group).
    // When no group context, we look it up per-product in the batch step below.
    $active_group_name = '';
    $active_group_more = array();
    if ($active_group_id > 0) {
        $active_group_more = db_item(
            "SELECT name, full_description, code FROM product_groups WHERE id = '" . (int)$active_group_id . "' LIMIT 1"
        );
        $active_group_more = is_array($active_group_more) ? $active_group_more : array();
        $active_group_name = (string)($active_group_more['name'] ?? '');
    }

    // ── No-products fall-through flag ────────────────────────────────────
    // Instead of returning early when there are no products to loop, we set
    // this flag and continue down the function. The product loop body checks
    // it and emits an empty $loop_output; the body composition uses
    // $empty_html in the loop slot. This way breadcrumb / chips / offcanvas /
    // child_groups are still computed and the page_tokens substitution at
    // the END of the function runs — so the visitor sees a proper "no
    // products" page with breadcrumb intact instead of literal `^^…^^`
    // tokens leaking through bound containers.
    $no_products = false;

    // A card drawn only for a product with a rating, or only for a bundle,
    // is empty in the other states, and still a card.
    if (trim($_pg_cards['marked']) === '') {
        $no_products = true;
    }

    // ── The groups drawn as cards ─────────────────────────────────────────
    // Read before the count: a variant set of a 'variant_sets' list is an item
    // of the list, counted with its products. Their cards are built below.
    $children = array();
    $_pg_subtree = array();
    $_pg_pp_rows = array();
    // A list of the whole shop shows a set's variants one by one, and no set.
    if (($_pg_sets_only ? $active_group_id > 0 : $group_navigation !== 'none') && $loop_template_group !== '') {
        // At ROOT (no active group) → show TOP-LEVEL groups (parent_id = 0).
        // When DRILLED INTO a parent → show that parent's direct children.
        // Both cases use the same loop_template so the designer's card
        // design renders categories at the homepage and sub-categories
        // after a drill click.
        $_pg_parent_filter = $active_group_id > 0
            ? (int)$active_group_id
            : 0;

        $_pg_group_columns = 'id, name, address_name, image_name, short_description, display_type, sort_order,
                        full_description, details, keywords, featured, new_date';

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
        $_pg_open_groups = pg_catalog_open_below_sql($_pg_parent_filter)['groups'];
        if ($_pg_sets_only) $_pg_open_groups = "product_groups.display_type = 'select'" . (($_pg_open_groups !== '') ? ' AND ' . $_pg_open_groups : '');

        // Search-aware group filter: while the visitor searches, only the
        // groups whose own name, description or address matches are shown.
        // The product list already spans the whole subtree during a search
        // (see $_pg_narrowing_active), so a group card that was only there
        // because some product under it matched repeated those products
        // behind a click and quoted the whole group's price range, not the
        // matching items' — it read as a result that did not match.
        if ($_pg_classic_list) {
            $_pg_group_ids = implode(',', $_pg_classic_list['groups'] ?: array(0));
            $children = db_items("SELECT $_pg_group_columns FROM product_groups WHERE id IN ($_pg_group_ids) ORDER BY FIELD(id, $_pg_group_ids)");
        } elseif ($search_active) {
            $_q_sql = pg_catalog_listing_search_sql($search_query, array('product_groups.name', 'product_groups.short_description', 'product_groups.address_name'), pg_list_search_connection_charset());
            $_pg_shown_groups = $_pg_search_shown[pg_list_search_phrase($search_query)]['groups'] ?? array();
            if ($_pg_shown_groups) $_q_sql = '(' . $_q_sql . ' OR product_groups.id IN (' . implode(',', $_pg_shown_groups) . '))';
            $children = db_items(pg_catalog_child_groups_sql($_pg_parent_filter, $_pg_group_columns, $_q_sql . (($_pg_open_groups !== '') ? ' AND ' . $_pg_open_groups : '')));
            // The groups too: the name that carries the text first.
            if ($children && $_pg_best_first) {
                $_pg_groups_by_id = array_column($children, null, 'id');
                $children = array();
                foreach (pg_shop_search_ids($_pg_groups_by_id, $search_query) as $_pg_gid) $children[] = $_pg_groups_by_id[$_pg_gid];
            }
        } else {
            $children = db_items(pg_catalog_child_groups_sql($_pg_parent_filter, $_pg_group_columns, $_pg_open_groups));
        }
        // No picture whose file was deleted, asked once for the groups.
        $children = pg_shop_rows_pictures($children, '');
        // The products under every card, read once for all of them: which
        // cards a filter keeps, and their price ranges. Subtree expansion is
        // shared with the RSS/JSON-LD feed — see _pg_catalog_group_subtree_ids()
        // for why it walks the table in PHP instead of a recursive SQL CTE.
        $_pg_subtree = $children ? _pg_catalog_group_subtree_ids(array_column($children, 'id')) : array();
        $_pg_pp_rows = $_pg_subtree ? db_items(pg_catalog_card_products_sql($_pg_subtree, $extra_conditions, $_pg_sets_only)) : array();
        $_pg_pp_rows = is_array($_pg_pp_rows) ? $_pg_pp_rows : array();
        if ($_pg_choice) $_pg_pp_rows = pg_catalog_choice_group_rows($_pg_choice, $children, $_pg_pp_rows);
        if ($children && $extra_conditions !== '') {
            // A filter is on (price, stock, attributes): a card stays when a
            // product somewhere under it meets all of them, so it never leads
            // to a list that is empty under the same filter.
            $_pg_kept = array_flip(pg_catalog_groups_with_match($_pg_subtree, $_pg_pp_rows));
            $children = array_values(array_filter($children, function ($cg) use ($_pg_kept) {
                return isset($_pg_kept[(int)$cg['id']]);
            }));
        }
    }
    $_pg_set_count = $_pg_sets_only ? count($children) : 0;
    // While a filter reads the groups below too, the variants of a set that
    // has its card are left to it.
    if ($_pg_set_count > 0 && $_pg_narrowing_active) {
        $group_join .= ' AND xref.product_group NOT IN (' . implode(',', array_map('intval', array_column($children, 'id'))) . ')';
    }

    // ── Count total matching rows ─────────────────────────────────────────
    $total_records = 0;
    $_pg_sorted_count = 0;
    $_pg_best_ids = array();
    if (!$no_products) {
        if ($_pg_classic_list) {
            $total_records = $_pg_classic_list['listed'];
        } elseif ($_pg_best_first) {
            // Every product found, by id and name alone; the page's own are
            // read whole below. The ids are the count too.
            $_pg_whole_sql = pg_product_search_words($search_query)
                ? pg_catalog_search_term_sql($search_query, $_pg_search_columns, $_pg_search_charset, $_pg_search_shown)
                : '1';
            $_pg_found = pg_db_run(
                "SELECT products.id, products.name, products.short_description,
                        " . pg_product_search_whole_sql($search_query, 'products', $_pg_search_charset, false) . " AS is_code,
                        $_pg_whole_sql AS is_whole
                 FROM products
                 $group_join
                 WHERE products.enabled = 1
                   $search_where
                 GROUP BY products.id
                 ORDER BY $order_by_sql"
            );
            if ($_pg_found) $_pg_best_ids = pg_shop_search_ids($_pg_found, $search_query);
            $total_records = count($_pg_best_ids);
        } else {
            $total_records = (int)db_value(
                "SELECT COUNT(DISTINCT products.id)
                 FROM products
                 $group_join
                 WHERE products.enabled = 1
                   $search_where"
            );
        }
        // What the sort box sorts: the products, never the sets or the groups.
        $_pg_sorted_count = $total_records;
        // The pages run through the items after the offset.
        $total_records = max(0, $total_records + $_pg_set_count - $offset_records);
        if ($total_records === 0) {
            $no_products = true;
        }
    }

    // Apply max_results cap before pagination math.
    if ($max_results > 0 && $total_records > $max_results) {
        $total_records = $max_results;
    }

    // Pagination math — guarded for the $no_products case so we don't end up
    // with $total_pages=0 + $current_page>0 producing negative offsets.
    $total_pages = $no_products ? 0 : (int)ceil($total_records / $items_per_page);
    if (!$paging_on) $total_pages = min(1, $total_pages);
    // A page past the last one shows the last; with no pages it is page 1,
    // so an empty listing asked for ?page_number=5 links no page 4.
    $current_page = pg_sw_list_current_page($current_page, $total_pages);
    $offset = $no_products ? 0 : ($current_page - 1) * $items_per_page;
    $page_limit = $no_products ? 0 : $items_per_page;
    if (!$no_products && $max_results > 0) {
        $remaining = $max_results - $offset;
        if ($remaining < $page_limit) $page_limit = max(0, $remaining);
    }
    // The sets stand before the products: this page's part of them, and the
    // products that fill the rest of it.
    $_pg_product_from = $offset_records + $offset;
    if ($_pg_set_count > 0) {
        $_pg_page_parts = _pg_catalog_sets_page($_pg_set_count, $_pg_product_from, $page_limit);
        $children       = array_slice($children, $_pg_product_from, $_pg_page_parts['sets']);
        $page_limit     = $_pg_page_parts['products'];
        $_pg_product_from = $_pg_page_parts['from'];
    }
    // ^^__page_number^^, ^^__page_count^^, the previous / next page links and
    // the flags has_prev_page, has_next_page, has_more_pages, as a form list
    // gives them (pg_sw_list_paging()).
    $paging = pg_sw_list_paging($page_param, $current_page, $total_pages);

    // ── Pull product rows (page slice) ────────────────────────────────────
    // SELECT pulls only the columns we expose as tokens — keeps the row size
    // bounded even with very wide product schemas. Group-context columns
    // (xref.sort_order, xref.featured, xref.new_date) are joined in directly
    // when product_group_id > 0; otherwise resolved per-product below.
    $_pg_gallery = array();
    $products = array();  // initialized empty for the $no_products fall-through
    if (!$no_products && $page_limit > 0) {
        $xref_select = '';
        if ($active_group_id > 0) {
            $xref_select = ", xref.sort_order AS xref_sort_order,
                             xref.featured  AS xref_featured,
                             xref.new_date  AS xref_new_date";
        }
        $rating_cols = _pg_catalog_rating_columns(pg_reviews_ready());
        $preorder_cols = pg_preorder_select_sql('products', pg_product_preorder_ready());
        $preorder_today = pg_preorder_today();
        $_pg_page_where = $search_where;
        $_pg_page_order = "$order_by_sql
             LIMIT $page_limit OFFSET $_pg_product_from";
        if ($_pg_best_first) {
            // Sets alone may have matched, and then no product stands on the page.
            $_pg_page_ids   = implode(',', array_slice($_pg_best_ids, $_pg_product_from, $page_limit) ?: array(0));
            $_pg_page_where = " AND products.id IN ($_pg_page_ids) ";
            $_pg_page_order = "FIELD(products.id, $_pg_page_ids)";
        }
        if ($_pg_classic_list) {
            $_pg_page_ids   = implode(',', $_pg_classic_list['products'] ?: array(0));
            $_pg_page_where = " AND products.id IN ($_pg_page_ids) ";
            $_pg_page_order = "FIELD(products.id, $_pg_page_ids)";
        }
        $products = db_items(
            "SELECT
                 products.id, products.name, products.address_name,
                 products.short_description, products.full_description,
                 products.details,
                 products.price, products.image_name, products.timestamp,
                 products.selection_type,
                 products.inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, products.backorder,
                 products.out_of_stock_message,
                 products.mpn, products.gtin, products.brand, products.weight,
                 products.shippable, products.taxable, products.reward_points,
                 products.seo_score, $rating_cols$preorder_cols,
                 products.custom_field_1, products.custom_field_2,
                 products.custom_field_3, products.custom_field_4,
                 " . pg_product_day_added_select_sql() . "
                 " . pg_sw_entity_select('product', 'products') . "
                 $xref_select
             FROM products
             $group_join
             WHERE products.enabled = 1
               $_pg_page_where
             GROUP BY products.id
             ORDER BY $_pg_page_order"
        );
        if (!$products) {
            $no_products = true;
            $products = array();
        }
        // No picture whose file was deleted, asked once for the page; the
        // galleries with them for a card that says how many it has.
        if (strpos((string)$tree_json, '__gallery_count') !== false) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
            $_pg_gallery = pg_product_more_images(array_column($products, 'id'));
            $products = pg_product_rows_pictures_shown($products, 'image_name', $_pg_gallery);
        } else {
            $products = pg_shop_rows_pictures($products);
        }
    }
    // The products shown, in their order, for the page's ItemList
    // (get_page_content.php).
    if ($products) pg_jsonld_list_shown($widget_id, array('products' => $products, 'detail_page_name' => $detail_page_name));

    // ── Batch lookups for cross-table tokens ──────────────────────────────
    // Gallery count (0 for a card that does not say it) and per-product
    // first-group context (when no group filter is in effect), one query.
    // Skip when there are no products — empty IN() lists produce SQL errors.
    $product_ids = array();
    foreach ($products as $p) { $product_ids[] = (int)$p['id']; }
    $product_ids_str = implode(',', $product_ids);

    // The rows of the product lists the card template draws, read for the
    // products of this page (widgets_lists_product.php).
    // The bundles among them and their contents, read once for the bundle
    // tokens and the bundle contents list.
    $_pg_bundle_set = $products ? pg_bundle_ids_among($product_ids) : array();
    $_pg_bundles    = pg_bundle_contents_of(array_keys($_pg_bundle_set));
    $_pg_listed = pg_sw_list_wanted('product');
    if ($_pg_listed && $products) pg_sw_list_publish('product', pg_sw_list_product_read($products, $_pg_listed, $detail_page_id, $_pg_bundles));

    $gallery_counts = array_map('count', $_pg_gallery);

    $first_group_by_product = array();   // product_id → ['id'=>..., 'name'=>..., 'featured'=>0/1, 'new_date'=>'YYYY-MM-DD', 'sort_order'=>N]
    if ($active_group_id <= 0 && $product_ids_str !== '') {
        // No configured group → resolve each product's "first" xref row (the
        // lowest product_group id among the groups a visitor can open,
        // pg_sw_catalog_first_groups()) for category_id / category_name /
        // featured / is_new.
        $fg_rows = db_items(
            "SELECT xref.product, xref.product_group, xref.sort_order, xref.featured, xref.new_date,
                    product_groups.name AS group_name, product_groups.enabled AS group_enabled
             FROM products_groups_xref xref
             LEFT JOIN product_groups ON product_groups.id = xref.product_group
             WHERE xref.product IN ($product_ids_str)
             ORDER BY xref.product ASC, xref.product_group ASC"
        );
        if (is_array($fg_rows)) {
            foreach (pg_sw_catalog_first_groups($fg_rows) as $pid => $r) {
                if (!isset($first_group_by_product[$pid])) {
                    $first_group_by_product[$pid] = array(
                        'id'         => (int)$r['product_group'],
                        'name'       => isset($r['group_name']) ? (string)$r['group_name'] : '',
                        'sort_order' => isset($r['sort_order']) ? (int)$r['sort_order'] : 0,
                        'featured'   => !empty($r['featured']) ? 1 : 0,
                        'new_date'   => isset($r['new_date']) ? (string)$r['new_date'] : '',
                    );
                }
            }
        }
    }

    // ── Token replacement per product ─────────────────────────────────────
    // Currency symbol comes from VISITOR_CURRENCY_SYMBOL when defined; fallback '$'.
    $currency_symbol = defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '$';
    $base_path       = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';

    // ── Per-card "Sepete Ekle" destination settings ──────────────────────
    // The button itself is DESIGNER-OWNED: they place a real button and bind
    // `action='catalog_add_to_cart'`, and this renderer wraps the card in the
    // POST form. Only the destination is a widget setting, because it names a
    // page rather than describing markup:
    //   • cart_page_id > 0  → after add, jump straight to the cart page
    //   • stay_on_page == 1 → after add, return to the listing with
    //                          ?cart_added=1 so JS can fire a toast
    //
    // The old `^^__add_to_cart_button^^` token — which emitted a whole
    // server-built form with the caption, icon and Bootstrap classes baked in,
    // configured by add_to_cart_label / add_to_cart_button_class — is gone.
    // Two ways to render the same button meant the designer's styling silently
    // lost to widget settings (or vice versa) depending on which one a tree
    // happened to use.
    $atc_next_pid    = (int)(isset($cfg['add_to_cart_next_page_id']) ? $cfg['add_to_cart_next_page_id'] : 0);
    $atc_stay        = !empty($cfg['add_to_cart_stay_on_page']);
    // No cart page chosen: back to this listing with the toast, as the
    // product page does. catalog_detail.php would otherwise look for a
    // catalog_detail_pages row a designed page does not have and send the
    // visitor to the home page.
    $atc_back        = $atc_stay || $atc_next_pid <= 0;
    $atc_software_dir = defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software';
    $atc_action_url   = $base_path . $atc_software_dir . '/catalog_detail.php';
    // Where a refused add comes back to: without the ?cart_added= of an
    // earlier add, which would show "added to cart" beside the refusal.
    $atc_request_uri  = _pg_catalog_return_url(function_exists('get_request_uri') ? get_request_uri() : (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'));
    // Read once per request: every listing of the page asks for the same id.
    static $atc_page_ids = array();
    $atc_page_key = isset($_GET['page']) ? (string)$_GET['page'] : '';
    if (!isset($atc_page_ids[$atc_page_key])) {
        $atc_page_ids[$atc_page_key] = ($atc_page_key !== '')
            ? (int)db_value("SELECT page_id FROM page WHERE page_name = '" . e($atc_page_key) . "' LIMIT 1")
            : 0;
    }
    $atc_current_page_id = isset($_GET['page']) ? $atc_page_ids[$atc_page_key] : 0;

    // Pre-load offer-driven discounted prices ONCE for the whole loop —
    // the helper does its own internal queries (offers, offer_actions,
    // session order code, etc.), so calling per-product would be a hot
    // N+1. Result: [product_id => discounted_price_in_cents] for any
    // product currently qualifying for an order-scope offer. Used to
    // populate the per-card discount tokens (__original_price_formatted,
    // __has_discount, __discount_percent…) that drive the strike-through
    // discount visual.
    $_pg_disc_prices = _pg_catalog_listing_offer_prices();

    // The fixed prices of the visitor's market for every card and every
    // component of a bundle among them, in one query.
    $_pg_priced = array_column($products, 'id');
    foreach ($_pg_bundles as $_pg_components) $_pg_priced = array_merge($_pg_priced, array_column($_pg_components, 'product_id'));
    pg_market_prices_read($_pg_priced);

    // The price before the discount of every card, read for the whole page
    // at once (pg_price_reference_page()): the base price each card shows,
    // whether an offer reduces it, and the price before the offer, from
    // which a market's price is worked out.
    $_pg_ref_items = array();
    foreach ($products as $p) {
        $_ref_pid = (int)$p['id'];
        $_ref_cents = isset($_pg_disc_prices[$_ref_pid]) ? (int)round($_pg_disc_prices[$_ref_pid]) : (int)$p['price'];
        $_pg_ref_items[$_ref_pid] = array('price' => $_ref_cents, 'reduced' => $_ref_cents < (int)$p['price'], 'list' => (int)$p['price']);
    }
    $_pg_references = pg_price_reference_page($_pg_ref_items);

    // A ticket of an event is not put in the cart from a card, read at once.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
    $_pg_ticket_only = pg_event_ticket_only(array_column($products, 'id'));

    $loop_output = '';
    foreach ($products as $p) {
        $pid = (int)$p['id'];

        // Group-context resolution (sort_order / featured / new_date / category)
        if ($active_group_id > 0) {
            $sort_order_val = isset($p['xref_sort_order']) ? (int)$p['xref_sort_order'] : 0;
            $featured_val   = !empty($p['xref_featured']) ? 1 : 0;
            $new_date_val   = isset($p['xref_new_date']) ? (string)$p['xref_new_date'] : '';
            $category_id    = $active_group_id;
            $category_name  = $active_group_name;
        } else {
            $fg = isset($first_group_by_product[$pid]) ? $first_group_by_product[$pid] : null;
            $sort_order_val = $fg ? $fg['sort_order'] : 0;
            $featured_val   = $fg ? $fg['featured']   : 0;
            $new_date_val   = $fg ? $fg['new_date']   : '';
            $category_id    = $fg ? $fg['id']         : 0;
            $category_name  = $fg ? $fg['name']       : '';
        }

        $is_new = pg_sw_catalog_is_new($new_date_val) ? 1 : 0;

        // Stock derivation — see the catalog_item_view twin for the full
        // reasoning. `inventory` is the TRACKING switch: when 0 the product has
        // unlimited stock and `inventory_quantity` carries no meaning.
        // $oos_notice (show the message) ignores backorder; $out_of_stock
        // (block add-to-cart) honours it.
        $tracked = !empty($p['inventory']) ? 1 : 0;
        $qty     = (int)$p['inventory_quantity'];
        $backord = !empty($p['backorder']) ? 1 : 0;
        $oos_notice   = ($tracked && $qty <= 0) ? 1 : 0;
        $out_of_stock = ($oos_notice && !$backord) ? 1 : 0;
        $oos_label = $out_of_stock ? (string)lang('Out of stock') : '';

        // Image URL (primary). Empty image_name → empty token (designer can hide via CSS).
        $image_url = pg_product_picture_url($p['image_name'] ?? '', $base_path);

        // Detail URL — catalog uses path-style: /<detail_page_name>/<product.address_name>.
        // Fallback '#' when either is missing (matches form_list_view convention).
        $detail_url = '#';
        if ($detail_url_prefix !== '' && !empty($p['address_name'])) {
            $detail_url = $detail_url_prefix . encode_url_path((string)$p['address_name']);
        }
        if ($_pg_classic) $detail_url = pg_classic_page_item_url($detail_url);

        // Price formatting: Pinegrap stores cents (int); display as "{symbol}{N.NN}".
        // Effective price honors active offers via $_pg_disc_prices map; in
        // a market both are its own, in its currency (pg_product_price_shown()).
        // `__price` / `__price_formatted` reflect the EFFECTIVE price; the
        // `__original_*` tokens keep the sticker for strike-through display.
        // A percentage offer produces fractional cents (29995 * 0.9 =
        // 26995.5): they are rounded, as the cart does.
        $shown                = pg_product_price_shown($pid, $p['price'], $_pg_disc_prices[$pid] ?? null);
        $original_price_cents = $shown['list'];
        $price_cents          = $shown['price'];
        $price_decimal        = $price_cents / 100;
        $original_price_dec   = $original_price_cents / 100;
        // The price per kilo, litre, metre or piece, and "Tax included".
        $tax_note             = pg_unit_price_html($pid, $price_cents) . pg_tax_note_html($pid);
        $price_formatted      = pg_shown_money($price_cents, $currency_symbol) . $tax_note;
        $has_discount         = ($price_cents < $original_price_cents) ? 1 : 0;
        $disc_save_cents      = $original_price_cents - $price_cents;
        $disc_save_pct        = ($original_price_cents > 0 && $disc_save_cents > 0)
                                ? (int)round(($disc_save_cents / $original_price_cents) * 100) : 0;
        $price_block_html     = pg_shown_price_block($original_price_cents, $price_cents, $currency_symbol) . $tax_note;
        if ($_pg_classic) $price_block_html = $price_formatted = pg_classic_page_price(array('type' => 'product') + $p, $_pg_disc_prices);

        $ref_tokens = pg_price_reference_tokens(isset($_pg_references[$pid]) ? $_pg_references[$pid] : null, $currency_symbol);

        $rating = _pg_catalog_rating_values(
            isset($p['rating_avg']) ? $p['rating_avg'] : 0,
            isset($p['rating_count']) ? $p['rating_count'] : 0
        );
        $bundle = _pg_catalog_bundle_values(isset($_pg_bundle_set[$pid]), isset($_pg_bundles[$pid]) ? $_pg_bundles[$pid] : array(), $price_cents, $currency_symbol, $_pg_disc_prices);

        $values = array(
            // Basic
            '__id'                  => (string)$pid,
            '__name'                => isset($p['name']) ? (string)$p['name'] : '',
            '__address_name'        => isset($p['address_name']) ? (string)$p['address_name'] : '',
            '__short_description'   => pg_product_store_name($p['short_description'] ?? '', $p['name'] ?? ''),
            '__description'         => isset($p['full_description']) ? (string)$p['full_description'] : '',
            '__details'             => isset($p['details']) ? (string)$p['details'] : '',
            '__detail_url'          => $detail_url,
            '__sort_order'          => (string)$sort_order_val,
            '__created_at'          => pg_product_day_text($p['created_timestamp']),
            '__updated_at'          => pg_product_day_text($p['timestamp']),

            // Price — effective (post-discount when one applies).
            //   • __price (numeric, no symbol) — use for math / data attrs
            //   • __price_formatted — with currency symbol; AND when an
            //     offer is in effect this token expands to the strike+new
            //     HTML so a designer who only binds the formatted price
            //     still sees the discount visual without composing two
            //     spans.
            '__price'               => number_format($price_decimal, 2, '.', ''),
            '__price_formatted'     => $has_discount ? $price_block_html : $price_formatted,
            // Pre-rendered strike+new HTML — explicit alias so a designer
            // who wants to be sure they always see the discount visual
            // can bind to this instead of relying on __price_formatted's
            // conditional expansion.
            '__price_block_html'    => $price_block_html,
            // Phase 2 — single-product widgets (current Phase 2 scope) treat
            // every row as a fixed-price product so min/max collapse to the
            // same value. When the catalog widget is later extended to render
            // select-mode group cards (variant containers), these tokens will
            // pull from get_price_range() of the underlying group.
            '__price_min'           => number_format($price_decimal, 2, '.', ''),
            '__price_max'           => number_format($price_decimal, 2, '.', ''),
            '__price_range'         => $price_formatted,
            '__has_variants'        => '0',
            '__variant_count'       => '0',
            // Discount granular tokens — designer can compose their own
            // strike-through markup by binding the original to a strikethrough
            // span and the effective to a coloured span.
            // Discount granular tokens — when there's NO discount, the
            // `original_*` tokens are emitted as empty strings so any
            // designer-bound strike-through element renders empty (and
            // gets hidden by the `[data-pg-bind*="original_price"]:empty`
            // CSS rule). The `__price`/`__price_formatted` token is the
            // SOLE price visible in that case. When a discount IS active,
            // both tokens have values → the designer's strike-through +
            // discounted price both render. The two amounts are text,
            // escaped with the rest of the map below.
            '__original_price'           => $has_discount ? number_format($original_price_dec, 2, '.', '') : '',
            '__original_price_formatted' => $has_discount ? pg_shown_money_text($original_price_cents, $currency_symbol) : '',
            '__has_discount'             => (string)$has_discount,
            '__discount_amount'          => $disc_save_cents > 0 ? number_format($disc_save_cents / 100, 2, '.', '') : '',
            '__discount_amount_formatted'=> $disc_save_cents > 0 ? pg_shown_money_text($disc_save_cents, $currency_symbol) : '',
            '__discount_percent'         => $disc_save_pct > 0 ? (string)$disc_save_pct : '',
            // The price before the discount the shop's rule names
            // (Settings › Ecommerce › Reference Price); both empty when
            // there is none to show.
            '__reference_price'          => $ref_tokens['__reference_price'],
            '__reference_label'          => $ref_tokens['__reference_label'],

            // Image
            '__image_url'           => $image_url,
            '__image_alt'           => isset($p['name']) ? (string)$p['name'] : '',
            '__thumbnail_url'       => $image_url,  // alias — Pinegrap has no separate thumb yet
            '__gallery_count'       => (string)(isset($gallery_counts[$pid]) ? $gallery_counts[$pid] : 0),

            // Stock / inventory
            '__inventory_tracked'   => (string)$tracked,
            '__inventory_quantity'  => (string)$qty,
            '__quantity_available'  => (string)$qty,
            '__backorder'           => (string)$backord,
            '__out_of_stock'        => (string)$out_of_stock,
            '__out_of_stock_label'  => $oos_label,
            // Gated on $oos_notice — a back-orderable item is still off the
            // shelf. See the catalog_item_view twin.
            '__out_of_stock_message'=> ($oos_notice && !empty($p['out_of_stock_message']))
                                           ? _pg_rich_text_to_inline($p['out_of_stock_message']) : '',
            // __preorder, __preorder_date, __preorder_label (includes/fn/preorder.php).
        ) + pg_preorder_tokens($p, $preorder_today) + array(

            // Identity
            '__sku'                 => isset($p['mpn']) ? (string)$p['mpn'] : '',  // alias — Pinegrap uses MPN
            '__mpn'                 => isset($p['mpn']) ? (string)$p['mpn'] : '',
            '__gtin'                => isset($p['gtin']) ? (string)$p['gtin'] : '',
            '__brand'               => isset($p['brand']) ? (string)$p['brand'] : '',
            '__manufacturer'        => isset($p['brand']) ? (string)$p['brand'] : '',  // alias

            // Physical
            '__weight'              => pg_sw_entity_measure($p['weight'] ?? '', 'weight'),
            '__weight_with_unit'    => pg_sw_entity_measure($p['weight'] ?? '', 'weight', true),
        ) + pg_unit_price_tokens($pid, $price_cents) + array(
            '__shippable'           => !empty($p['shippable']) ? '1' : '0',
            '__taxable'             => !empty($p['taxable'])  ? '1' : '0',

            // Group / category
            '__category_id'         => (string)$category_id,
            '__category_name'       => $category_name,
            '__featured'            => (string)$featured_val,
            '__is_new'              => (string)$is_new,

            // Custom fields
            '__custom_field_1'      => isset($p['custom_field_1']) ? (string)$p['custom_field_1'] : '',
            '__custom_field_2'      => isset($p['custom_field_2']) ? (string)$p['custom_field_2'] : '',
            '__custom_field_3'      => isset($p['custom_field_3']) ? (string)$p['custom_field_3'] : '',
            '__custom_field_4'      => isset($p['custom_field_4']) ? (string)$p['custom_field_4'] : '',

            // Reward / SEO
            '__reward_points'       => isset($p['reward_points']) ? (string)$p['reward_points'] : '0',
            '__seo_score'           => isset($p['seo_score']) ? (string)$p['seo_score'] : '0',

            // Reviews — empty while no verified, starred review is published.
            '__rating_avg'          => $rating['__rating_avg'],
            '__rating_count'        => $rating['__rating_count'],

            // Bundle — 1 for a bundle; the saving empty without one.
            '__is_bundle'               => $bundle['__is_bundle'],
            '__bundle_saving_formatted' => $bundle['__bundle_saving_formatted'],

            // NOTE: `__add_to_cart_button` (a whole server-built form with the
            // caption, icon and Bootstrap classes baked in) has been removed.
            // The card's add-to-cart button is designer-owned: drop a real
            // button, bind `action='catalog_add_to_cart'`, and the binding pass
            // wraps the card in the same POST form using the SAME hidden
            // fields. Keeping both would mean two ways to render one button,
            // where the designer's styling silently loses to widget settings
            // depending on which mechanism the tree used.
            //
            // (This is the system-widget renderer. The legacy custom-style
            // catalog pages in get_catalog.php are untouched — those are live
            // on real sites.)
        );

        // The product's allow-listed values (widgets_entity_fields.php).
        $values += pg_sw_entity_values('product', $p, array('currency_symbol' => $currency_symbol));

        // Adaptive link captions — a product row ALWAYS opens the detail page,
        // so it takes the "detail" caption. (Group rows choose between the two
        // based on display_type; see the group loop.)
        if (!empty($_pg_bindings_used['link_labels'])) {
            foreach ($_pg_bindings_used['link_labels'] as $_lbl_tok => $_lbl_pair) {
                $values[$_lbl_tok] = isset($_lbl_pair['detail']) ? $_lbl_pair['detail'] : '';
            }
        }

        $_pg_row_flags = pg_catalog_row_flags($values);
        // Plain text is escaped once, here; the HTML-by-design keys are named
        // in pg_sw_raw_token_keys() and pass through untouched.
        $values = pg_sw_escape_token_values($values);

        // The card of this product's rating, bundle and row state.
        $rendered = _pg_catalog_card_for($_pg_cards, $rating['__rating_count'] !== '', _pg_catalog_bundle_flags($bundle), $_pg_row_flags);
        $values = pg_unit_price_once($rendered, $values);
        // Longest tokens first so '^^foo_bar^^' isn't truncated by '^^foo^^';
        // a format after a token is read (pg_sw_fill_longest()).
        $rendered = pg_sw_fill_longest($rendered, $values);
        // Not swept here: the page-level tokens (breadcrumb, group tree, filter
        // chips) are resolved further down, and a designer may put one inside
        // the loop_area. Sweeping now would delete it before it was filled.
        // The one sweep happens after that pass.

        // Uniquify Bootstrap component IDs per loop iteration so tabs, collapses
        // and dropdowns in different rows don't share the same id/target.
        // Using both widget_id and product's DB id as suffix prevents collisions
        // across multiple instances of the same widget on the same page.
        $rendered = pg_sw_uniquify_row_ids($rendered, $widget_id, $pid);
        if ($_pg_choice) $rendered = pg_catalog_choice_card($_pg_choice, $rendered, 'product', $pid, $image_url);
        if ($_pg_view) $rendered = pg_product_view_card($_pg_view, $rendered, 'product', $pid, $image_url);

        // Strip Sepete Ekle button + form wrap when the row should NOT
        // accept add-to-cart actions. Three cases:
        //   1. PRODUCT is out of stock (`$out_of_stock` is set above per
        //      row from products.inventory + inventory_quantity + backorder)
        //   2. PRODUCT is a donation whose amount the visitor types
        //      (pg_catalog_product_open_amount()): the card's link leads to
        //      the product page, where the amount is entered
        //   3. PRODUCT is only an event's ticket (pg_event_ticket_only()):
        //      the product page leads to the event, where the date is chosen
        // (Group rows are handled in the SEPARATE group rendering loop;
        // they never carry catalog_add_to_cart markers because group
        // values omit the bindable button. Browse-type group hide is
        // enforced in that loop.)
        if ((!empty($out_of_stock) || pg_catalog_product_open_amount($p) || isset($_pg_ticket_only[$pid]))
            && strpos($rendered, 'data-pg-catalog-atc="1"') !== false) {
            // Drop the entire <button …data-pg-catalog-atc="1"…>…</button>
            // element. We're not stripping the wrapping form (it's added
            // BELOW only when the button survived), so this also prevents
            // the form from being added at all.
            $rendered = preg_replace(
                '/<button[^>]*data-pg-catalog-atc="1"[^>]*>.*?<\/button>/is',
                '',
                $rendered
            );
        }

        // Per-card mini-form wrap — when the designer placed a btn with
        // `_bindings.action='catalog_add_to_cart'` (we marked it earlier
        // with `data-pg-catalog-atc="1"`), wrap THIS card in a tiny
        // <form> pointing at catalog_detail.php with the right hidden
        // fields. Mirrors the legacy `^^__add_to_cart_button^^` token's
        // mini-form, but lets the designer style the button via the
        // standard Button options panel.
        // The pencil for whoever may edit products — before the add-to-cart
        // form is put in front of the card, so it lands in the card.
        if (pg_sw_can_edit_products()) {
            $rendered = pg_sw_add_edit_chip($rendered, pg_sw_backend_edit_url('edit_product.php', $pid), lang('Edit the product'), 'ecommerce');
        }

        if (strpos($rendered, 'data-pg-catalog-atc="1"') !== false) {
            $_pg_atc_form_id = 'pgAtcForm_pgw' . $widget_id . 'r' . $pid;
            $_pg_atc_hidden = (function_exists('get_token_field') ? get_token_field() : '')
                . '<input type="hidden" name="product_id" value="' . (int)$pid . '">'
                . '<input type="hidden" name="quantity" value="1">'
                . '<input type="hidden" name="page_id" value="' . (int)$atc_current_page_id . '">'
                . '<input type="hidden" name="current_url" value="' . h($atc_request_uri) . '">'
                . ($atc_back
                    ? ('<input type="hidden" name="next_url" value="' . h(_pg_sw_append_query($atc_request_uri, 'cart_added', (string)$pid)) . '">')
                    : ('<input type="hidden" name="next_page_id" value="' . (int)$atc_next_pid . '">'));
            // Use HTML5 `form` attribute on the bindable button so the
            // form can sit OUTSIDE the card markup (avoids nesting issues
            // when the designer's card layout is itself a form-control
            // ancestor). Stamp the form attr onto every button in the
            // card carrying our marker.
            $rendered = preg_replace(
                '/(<button[^>]*data-pg-catalog-atc="1")/',
                '$1 form="' . $_pg_atc_form_id . '"',
                $rendered
            );
            $rendered = '<form id="' . $_pg_atc_form_id . '" method="post" action="' . h($atc_action_url) . '"' . pg_form_values_mark('cart')
                      . ' class="d-none" onsubmit="this.querySelector(\'button[type=submit]\')?.setAttribute(\'disabled\',\'\')">'
                      . $_pg_atc_hidden
                      . '</form>'
                      . $rendered;
        }

        $loop_output .= $rendered;
        if ($_pg_classic_list) $_pg_classic_list['cards']['product'][$pid] = $rendered;
    }

    // ── Pagination HTML (Bootstrap 5, ±2 windowing — same as form_list_view) ──
    // A design holding a list of the page links draws them itself: its rows
    // are published and the built-in pagination is left out.
    $pagination_html = '';
    if (pg_sw_list_wanted('paging')) {
        pg_sw_list_publish('paging', pg_sw_list_paging_rows($page_param, $current_page, $total_pages));
    } elseif ($total_pages > 1) {
        $pagination_html .= '<nav class="pg-sw-pagination" aria-label="' . h(lang('Page navigation')) . '"><ul class="pagination pagination-sm justify-content-center mt-3 mb-0">';
        if ($current_page > 1) {
            $pagination_html .= '<li class="page-item"><a class="page-link" href="?' .
                h(_pg_sw_build_query($page_param, $current_page - 1)) . '" aria-label="' . h(lang('Previous')) . '">&laquo;</a></li>';
        } else {
            $pagination_html .= '<li class="page-item disabled"><span class="page-link">&laquo;</span></li>';
        }
        $window = 2;
        $from = max(1, $current_page - $window);
        $to   = min($total_pages, $current_page + $window);
        if ($from > 1) {
            $pagination_html .= '<li class="page-item"><a class="page-link" href="?' .
                h(_pg_sw_build_query($page_param, 1)) . '">1</a></li>';
            if ($from > 2) $pagination_html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
        }
        for ($i = $from; $i <= $to; $i++) {
            if ($i === $current_page) {
                $pagination_html .= '<li class="page-item active"><span class="page-link">' . $i . '</span></li>';
            } else {
                $pagination_html .= '<li class="page-item"><a class="page-link" href="?' .
                    h(_pg_sw_build_query($page_param, $i)) . '">' . $i . '</a></li>';
            }
        }
        if ($to < $total_pages) {
            if ($to < $total_pages - 1) $pagination_html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
            $pagination_html .= '<li class="page-item"><a class="page-link" href="?' .
                h(_pg_sw_build_query($page_param, $total_pages)) . '">' . $total_pages . '</a></li>';
        }
        if ($current_page < $total_pages) {
            $pagination_html .= '<li class="page-item"><a class="page-link" href="?' .
                h(_pg_sw_build_query($page_param, $current_page + 1)) . '" aria-label="' . h(lang('Next')) . '">&raquo;</a></li>';
        } else {
            $pagination_html .= '<li class="page-item disabled"><span class="page-link">&raquo;</span></li>';
        }
        $pagination_html .= '</ul></nav>';
    }

    // ── Phase 2 frontend controls (sort / price / stock / chips / breadcrumb) ──
    // All controls submit GET params that the renderer reads at the top.
    // Filter changes reset page_number to 1 implicitly because the form/chip
    // links omit the page_number param, so the new page state doesn't outlive
    // a no-longer-valid page index.

    // Sort dropdown ----------------------------------------------------------
    // Group cards keep the order the shop gave them, so the box comes only
    // with products it can put in another order.
    $sort_html = '';
    $_pg_sort_shown = pg_catalog_sort_shown($sort_control_enabled, $no_products, $_pg_sorted_count);
    if ($_pg_sort_shown) {
        // Build options from the configured whitelist; preserve other GET params.
        $hidden_for_sort = _pg_sw_hidden_query_inputs(array('sort', (string)$page_param));
        $sort_labels = array(
            'sort_order' => lang('Default order'),
            'name_asc'   => lang('Name: A → Z'),
            'name_desc'  => lang('Name: Z → A'),
            'price_asc'  => lang('Price: Low to High'),
            'price_desc' => lang('Price: High to Low'),
            'newest'     => lang('Recently added'),
        );
        $opts = '';
        foreach ($sort_options as $key) {
            $opts .= '<option value="' . h($key) . '"' . ($sort_url_key === $key ? ' selected' : '') . '>' .
                     h($sort_labels[$key]) . '</option>';
        }
        // Two listings on one page must not share the select's id.
        static $sort_seq = 0;
        $sort_id = 'pg-sw-sort-' . (++$sort_seq);
        $sort_html =
            '<form method="get" class="pg-sw-sort mb-3 d-flex align-items-center gap-2" style="max-width:320px">' .
                $hidden_for_sort .
                '<label class="form-label mb-0 small text-muted" for="' . $sort_id . '">' . h(lang('Sort')) . ':</label>' .
                '<select name="sort" id="' . $sort_id . '" class="form-select form-select-sm" onchange="this.form.submit()">' . $opts . '</select>' .
                '<noscript><button type="submit" class="btn btn-sm btn-outline-secondary">' . h(lang('Apply')) . '</button></noscript>' .
            '</form>';
    }

    // Price filter form ------------------------------------------------------
    $price_filter_html = '';
    if ($price_filter_enabled) {
        $hidden_for_price = _pg_sw_hidden_query_inputs(array('pmin', 'pmax', (string)$page_param));
        $cur_min = pg_catalog_price_filter_text($pmin_param);
        $cur_max = pg_catalog_price_filter_text($pmax_param);
        $price_filter_html = pg_catalog_price_filter_html($hidden_for_price, $cur_min, $cur_max);
    }

    // Stock filter checkbox --------------------------------------------------
    $stock_filter_html = '';
    if ($stock_filter_enabled) {
        // A same-page link, not a form: going back to the widget's default
        // leaves the parameter out.
        $stock_target = pg_catalog_stock_toggle_value($stock_filter_active, $stock_filter_default);
        $stock_link_query = _pg_sw_build_query('stock', $stock_target, $page_param, '');
        $stock_filter_html = pg_catalog_stock_filter_html($widget_id, $stock_filter_active, $stock_link_query);
    }

    // Attribute filter HTML -------------------------------------------------
    // Fetches distinct attribute → option pairs visible under the current
    // group context (or all groups when active_group_id=0) for ENABLED
    // products. Results drive both the filter UI and the active-chip labels.
    //
    // ^^__attribute_filters_html^^  — the filter widget (checkboxes/buttons)
    // The active-attribute chips are the catalog.active_filters rows below.
    //
    // Note: always shows all available options for the group regardless of
    // other active filters (so user can combine/remove filters freely).
    $attribute_filters_html = '';
    $available_attrs        = array();  // [attr_id => ['attr_label'=>'', 'options'=>[...]]]
    $active_attr_chips_html = '';
    if ($attr_filter_enabled) {
        // A product closed to the visitor says nothing here, as it is not in
        // the list. A range has one row of its own (pg_catalog_range_facts()).
        $_af_open  = ($active_group_id > 0) ? $_pg_open_products : '';
        $_af_where = (($_af_open === '') ? '' : ' AND ' . str_replace('products.id', '_p.id', $_af_open))
                   . ($_pg_ranges ? ' AND _pax.attribute_id NOT IN (' . implode(',', array_keys($_pg_ranges)) . ')' : '');
        // Filter scope: products of the active group AND of every enabled
        // descendant group. A top-level catalog usually holds no products of
        // its own; they live in sub-groups, and filtering on the direct xref
        // alone would leave the panel empty while the listing shows products.
        // The descendant set is walked in PHP by _pg_catalog_group_subtree_ids()
        // and passed as an IN (...) list, the same way the listing scope is
        // built; a recursive CTE would need MySQL 8, and the product still
        // runs on MySQL 5.7.
        if ($active_group_id > 0) {
            $_af_scope     = _pg_catalog_group_subtree_ids(array($active_group_id));
            $_af_scope_ids = isset($_af_scope[$active_group_id])
                                ? $_af_scope[$active_group_id]
                                : array($active_group_id);
            $_af_scope_list = implode(',', array_map('intval', $_af_scope_ids));
            $_af_rows = db_items(
                "SELECT DISTINCT
                        pa.id    AS attr_id,
                        pa.name  AS attr_name,
                        pa.label AS attr_label,
                        pao.id          AS option_id,
                        pao.label       AS option_label,
                        pao.sort_order  AS opt_sort
                 FROM products _p
                 INNER JOIN products_groups_xref _pgx
                         ON _pgx.product = _p.id
                        AND _pgx.product_group IN ($_af_scope_list)
                 INNER JOIN products_attributes_xref _pax ON _pax.product_id   = _p.id
                 INNER JOIN product_attributes       pa   ON pa.id              = _pax.attribute_id
                 INNER JOIN product_attribute_options pao ON pao.id             = _pax.option_id
                 WHERE _p.enabled = 1$_af_where
                 ORDER BY pa.id ASC, pao.sort_order ASC, pao.id ASC"
            );
        } else {
            // No group filter — every enabled product is in scope.
            $_af_rows = db_items(
                "SELECT DISTINCT
                        pa.id    AS attr_id,
                        pa.name  AS attr_name,
                        pa.label AS attr_label,
                        pao.id          AS option_id,
                        pao.label       AS option_label,
                        pao.sort_order  AS opt_sort
                 FROM products _p
                 INNER JOIN products_attributes_xref _pax ON _pax.product_id   = _p.id
                 INNER JOIN product_attributes       pa   ON pa.id              = _pax.attribute_id
                 INNER JOIN product_attribute_options pao ON pao.id             = _pax.option_id
                 WHERE _p.enabled = 1$_af_where
                 ORDER BY pa.id ASC, pao.sort_order ASC, pao.id ASC"
            );
        }
        if (is_array($_af_rows)) {
            foreach ($_af_rows as $_ar) {
                $_af_id = (int)$_ar['attr_id'];
                if (!isset($available_attrs[$_af_id])) {
                    $_af_lbl = pg_product_attribute_title(isset($_ar['attr_label']) ? $_ar['attr_label'] : '', $_ar['attr_name']);
                    $available_attrs[$_af_id] = array('attr_label' => $_af_lbl, 'options' => array());
                }
                $available_attrs[$_af_id]['options'][] = array(
                    'option_id'    => (int)$_ar['option_id'],
                    'option_label' => (string)$_ar['option_label'],
                );
            }
        }

        $available_attrs = pg_product_attribute_without_views($available_attrs);

        if ($_pg_ranges) {
            $available_attrs = pg_catalog_range_facts($_pg_ranges, ($active_group_id > 0) ? $_af_scope_list : '', $_af_open) + $available_attrs;
            ksort($available_attrs);
        }

        if ($available_attrs) {
            $attribute_filters_html = pg_catalog_attribute_filters_html($available_attrs, $active_attr_filters, $attr_filter_style,
                function ($param, $value) use ($page_param) {
                    return _pg_sw_build_query($param, $value, $page_param, '');
                }, $widget_id, ($_pg_choice ? pg_catalog_choice_filter_looks($available_attrs) : array())
                    + ($_pg_ranges ? pg_catalog_range_looks($available_attrs, $active_attr_filters, $_pg_ranges, function ($param) use ($page_param) {
                        return _pg_sw_hidden_query_inputs(array($param, (string)$page_param));
                    }) : array()));
        }
    }

    // Breadcrumb -------------------------------------------------------------
    // Walks parent_id upward from the active group, STOPPING at the widget's
    // configured root (`$product_group_id` from cfg). This way the catalog's
    // "world" is the configured root + its descendants — any ancestors above
    // the root are intentionally hidden because they're outside this widget's
    // scope (a different catalog widget might surface them).
    //
    // Crumb composition:
    //   • "Main Catalog" link → catalog root URL (active group dropped from URL)
    //   • Each ancestor BETWEEN the root and the active group → linkable
    //   • The active group itself → text (current location)
    //
    // At ROOT (no drill, $active_group_id == $product_group_id): only the
    // "Main Catalog" crumb appears, marked active (current location). This
    // way a designer-bound <nav> still has visible content even on the
    // catalog landing page — the visitor sees their location consistently.
    //
    // When `$product_group_id == 0` (no configured root) the loop walks all
    // the way to parent_id=0, matching the legacy unbounded behaviour.
    //
    // The crumbs are published for the catalog.crumbs list the breadcrumb
    // part draws (widgets_parts.php); __has_breadcrumb (1 or empty) is the
    // list's key and the part's condition.
    $has_breadcrumb = '';
    if ($group_navigation !== 'none') {
        $crumbs = array();
        if ($active_group_id > 0 && $active_group_id !== (int)$product_group_id) {
            $cur = $active_group_id;
            $safety = 16;  // pathological depth guard
            $_pg_root_id = (int)$product_group_id;
            while ($cur > 0 && $safety-- > 0) {
                // Stop AT the configured root — don't include it as its own crumb
                // because "Main Catalog" already serves that role.
                if ($_pg_root_id > 0 && $cur === $_pg_root_id) break;
                $row = db_item(
                    "SELECT id, name, address_name, parent_id FROM product_groups WHERE id = '" . (int)$cur . "' LIMIT 1"
                );
                if (!$row) break;
                array_unshift($crumbs, $row);
                $cur = (int)$row['parent_id'];
            }
        }
        $has_breadcrumb = '1';
        if (pg_sw_list_wanted('crumbs')) {
            $_pg_crumb_rows = pg_sw_list_crumb_rows_listing($crumbs, $listing_root_url, $group_link_base);
            foreach ($_pg_crumb_rows as $_pg_ci => $_pg_crumb) {
                if ($_pg_crumb['__crumb_url'] !== '') $_pg_crumb_rows[$_pg_ci]['__crumb_url'] = pg_catalog_group_link($_pg_crumb['__crumb_url'], $group_filter_query);
            }
            pg_sw_list_publish('crumbs', array('catalog.crumbs' => array(1 => $_pg_crumb_rows)));
        }
    }

    // Group tree -------------------------------------------------------------
    // Nested <ul>/<li> navigation of every group in the widget's "world"
    // (configured root + all descendants). Designer can drop any container
    // (a <nav>, a sidebar div, an offcanvas body) and bind it to
    // `section: group_tree`; the binding pre-process replaces the bound
    // node's children with the `^^__group_tree_inner_html^^` token (wrapper
    // preserved). Or place `^^__group_tree_html^^` in custom HTML for the
    // full <nav>-wrapped version.
    //
    // When `$product_group_id == 0` the tree starts from top-level groups
    // (parent_id=0); when configured to a specific root, it starts from
    // that root's direct children — mirroring the breadcrumb scope.
    //
    // Only built when groups are navigable; otherwise the tree wouldn't
    // lead anywhere clickable.
    $group_tree_inner_html = '';
    $group_tree_html       = '';
    if ($_pg_classic) {
        $group_tree_inner_html = pg_classic_page_groups($listing_root_url, (int)$product_group_id, $search_active ? array() : array($active_group_id), (string)($cfg['group_anchor'] ?? ''));
    } elseif ($group_navigation !== 'none') {
        $_pg_tree_root = (int)$product_group_id;
        $group_tree_inner_html = _pg_render_catalog_group_tree(
            $_pg_tree_root,
            $group_link_base,
            $listing_root_url,
            $active_group_id,
            $detail_url_prefix,
            0,
            $group_filter_query
        );
        if ($group_tree_inner_html !== '') {
            $group_tree_html = '<nav class="pg-sw-cl-group-tree" aria-label="' . h(lang('Categories')) . '">'
                             . $group_tree_inner_html
                             . '</nav>';
        }
    }

    // Child groups — rendered with the SAME loop_template the designer wrote
    // for products, so groups and products share one card design and live in
    // one grid. Group rows fill in the universal subset of tokens (name,
    // image, short_description, address, url); product-only tokens
    // (price, inventory, mpn, gallery, …) collapse to empty via the final
    // ^^…^^ strip below — the designer template stays usable for both.
    // Elements shown only with or only without a rating (has_rating /
    // no_rating), or only for a bundle, are left out of a group card ($loop_template_group), unless
    // that leaves nothing visible: then it is the card without a rating.
    //
    // ^^__row_type^^ ('group' / 'product') lets the designer add type-aware
    // CSS / wrapper markup if they want a visual distinction.
    //
    // Sort order: group rows come BEFORE products in the same grid, each
    // sorted by their own sort_order — matches a folder-listing UX (folders
    // first, then files). True interleaved sort across both is a future step.
    $child_groups_html = '';
    $_pg_group_count = 0;
    $has_children = 0;
    if ($loop_template_group !== '') {
        if ($children && count($children) > 0) {
            $has_children = $_pg_sets_only ? 0 : 1;
            // Price range per child group.
            //
            // Three things a naive `MIN(price)/MAX(price) over direct xrefs`
            // gets wrong versus the legacy catalog's get_price_range():
            //   1. Nesting  — a browse group's range must span its WHOLE
            //      subtree. A category whose products all live in
            //      sub-categories otherwise shows no price at all.
            //   2. Offers   — legacy applies get_discounted_product_prices()
            //      BEFORE folding min/max, which is why the legacy card reads
            //      "₺269.96 - ₺299.95" where a raw-price query reads "₺299.95".
            //   3. Donations— excluded from ranges; a "pay what you want" row
            //      would otherwise drag every range down to its floor.
            //      Beside the products of a list, a set of donations alone
            //      keeps them, as the donation cards there show their amount.
            // While a filter is on, the range is that of the matching products.
            $_pg_grp_price = array();   // gid => [min, max, count, discounted, original]
            if ($_pg_subtree) {
                pg_tax_note_read(array_column($_pg_pp_rows, 'pid'));
                pg_unit_price_products(array_column($_pg_pp_rows, 'pid'));
                $_pg_sets = array_column($children, 'display_type', 'id');
                $_pg_prod_by_group = array();   // gid => [pid => original price cents]
                foreach (_pg_catalog_range_rows($_pg_pp_rows, $_pg_sets_only) as $_pg_pp) {
                    $_pg_prod_by_group[(int)$_pg_pp['gid']][(int)$_pg_pp['pid']] = (int)$_pg_pp['price'];
                }

                // Fold each subtree into one range, applying offer discounts.
                // Keyed by product id so a product xref'd to several groups in
                // the same subtree is only counted once. In a market the
                // products' own prices there are folded.
                $_pg_grp_now = $_pg_disc_prices;
                if (pg_market_pricing()) {
                    $_pg_grp_shown = $_pg_prod_by_group ? pg_market_products_shown(array_replace(...array_values($_pg_prod_by_group)), $_pg_disc_prices) : array();
                    $_pg_grp_now   = array_column($_pg_grp_shown, 'price', 'id');
                    foreach ($_pg_prod_by_group as $_i => $_pg_grp_products) {
                        foreach ($_pg_grp_products as $_pid => $_price) $_pg_prod_by_group[$_i][$_pid] = $_pg_grp_shown[$_pid]['list'];
                    }
                } else {
                    $_pg_own_prices    = pg_catalog_own_prices($_pg_prod_by_group, $_pg_disc_prices);
                    $_pg_prod_by_group = $_pg_own_prices['prices'];
                    $_pg_grp_now       = $_pg_own_prices['offers'];
                }
                foreach ($_pg_subtree as $_root => $_ids) {
                    $_seen = array();
                    foreach ($_ids as $_i) {
                        if (!isset($_pg_prod_by_group[$_i])) continue;
                        foreach ($_pg_prod_by_group[$_i] as $_pid => $_price) $_seen[$_pid] = $_price;
                    }
                    // The member with the color chosen in the filter, at its own price.
                    if (isset($_pg_choice['picks'][$_root])) $_seen = array_intersect_key($_seen, array($_pg_choice['picks'][$_root]['id'] => 1));
                    $_pg_folded = pg_catalog_group_card_price($_seen, $_pg_grp_now);
                    if ($_pg_folded === null) continue;
                    $_pg_lowest = null;
                    if (($_pg_sets[$_root] ?? '') === 'select') {
                        foreach ($_seen as $_pid => $_price) {
                            $_price = isset($_pg_grp_now[$_pid]) ? (int)round($_pg_grp_now[$_pid]) : $_price;
                            if ($_price === $_pg_folded['min']) $_pg_lowest = pg_unit_price_lowest($_pg_lowest, $_price, pg_unit_price_of($_pid, $_price));
                        }
                    }
                    $_pg_grp_price[(int)$_root] = $_pg_folded + array('unit_price' => $_pg_lowest['text'] ?? '', 'tax_note' => pg_unit_price_markup($_pg_lowest['text'] ?? '') . pg_tax_note_html(array_keys($_seen)));
                }
            }
            $g_rows = '';
            $_pg_classic_read = $_pg_classic ? pg_classic_page_groups_read($children) : null;
            foreach ($children as $cg) {
                // URL: browse → the group on this listing page, or on the
                //      target page in 'page' mode;
                //      select → variant-chooser detail page.
                $cg_url = '#';
                if ($cg['display_type'] === 'browse' && !empty($cg['address_name'])) {
                    $cg_url = pg_catalog_group_link($group_link_base . encode_url_path((string)$cg['address_name']), $group_filter_query);
                } elseif ($cg['display_type'] === 'select' && $detail_url_prefix !== '' && !empty($cg['address_name'])) {
                    $cg_url = $detail_url_prefix . encode_url_path((string)$cg['address_name']);
                }
                $cg_image_url = pg_product_picture_url($cg['image_name'] ?? '', $base_path);
                $_pg_pick = $_pg_choice['picks'][(int)$cg['id']] ?? null;
                if ($_pg_pick && $_pg_pick['url'] !== '') $cg_url = $_pg_pick['url'];
                if ($_pg_pick && $_pg_pick['image'] !== '') $cg_image_url = $_pg_pick['image'];
                if ($_pg_classic) $cg_url = pg_classic_page_item_url($cg_url);
                // Price range for this group — single price when min == max
                // (all products same effective price), otherwise "min - max".
                // Empty when the group has no priceable products.
                //
                // Display rules mirror legacy get_price_info():
                //   • exactly one product, discounted → strike-through original
                //     + new price (same visual the product cards use)
                //   • min == max                      → one price
                //   • otherwise                       → "min - max"
                $_pg_gp         = isset($_pg_grp_price[(int)$cg['id']]) ? $_pg_grp_price[(int)$cg['id']] : null;
                $_pg_min_cents  = $_pg_gp ? (int)$_pg_gp['min'] : 0;
                $_pg_max_cents  = $_pg_gp ? (int)$_pg_gp['max'] : 0;
                $_pg_min_str    = pg_shown_money($_pg_min_cents, $currency_symbol);
                $_pg_max_str    = pg_shown_money($_pg_max_cents, $currency_symbol);
                $_pg_grp_disc   = $_pg_gp ? !empty($_pg_gp['discounted']) : false;
                $_pg_grp_orig   = $_pg_gp ? (int)$_pg_gp['original'] : 0;
                $_pg_range_str  = $_pg_gp
                    ? (($_pg_min_cents === $_pg_max_cents) ? $_pg_min_str : ($_pg_min_str . ' - ' . $_pg_max_str)) . $_pg_gp['tax_note']
                    : '';
                // Strike-through block only makes sense for a single-product
                // group; with several products the range already communicates
                // "from X", and pairing it with one product's sticker price
                // would be misleading.
                $_pg_grp_block  = ($_pg_gp && $_pg_grp_disc && (int)$_pg_gp['count'] === 1 && $_pg_grp_orig > 0)
                    ? pg_shown_price_block($_pg_grp_orig, $_pg_min_cents, $currency_symbol) . $_pg_gp['tax_note']
                    : '';
                if ($_pg_classic) $_pg_grp_block = $_pg_range_str = pg_classic_page_price(array('type' => 'product group') + $cg, $_pg_disc_prices, $_pg_classic_read);
                $g_values = array(
                    '__row_type'          => 'group',
                    '__id'                => (string)(int)$cg['id'],
                    '__name'              => (string)$cg['name'],
                    '__address_name'      => (string)$cg['address_name'],
                    '__short_description' => pg_product_store_name($cg['short_description'], $cg['name']),
                    '__description'       => (string)$cg['full_description'],
                    '__details'           => (string)$cg['details'],
                    '__keywords'          => trim((string)$cg['keywords']),
                    // The group's own flags, the same 1/0 a product card has.
                    '__featured'          => !empty($cg['featured']) ? '1' : '0',
                    '__is_new'            => pg_sw_catalog_is_new((string)$cg['new_date']) ? '1' : '0',
                    '__detail_url'        => $cg_url,
                    '__display_type'      => (string)$cg['display_type'],
                    '__sort_order'        => (string)$cg['sort_order'],
                    '__image_url'         => $cg_image_url,
                    '__image_alt'         => (string)$cg['name'],
                    '__thumbnail_url'     => $cg_image_url,
                    // Price tokens — same names the product loop uses, so a
                    // single template can render either kind of row without
                    // an `if`. Min/max collapse to one when equal.
                    '__price'             => $_pg_gp ? number_format($_pg_min_cents / 100, 2, '.', '') : '',
                    '__price_formatted'   => ($_pg_grp_block !== '') ? $_pg_grp_block : $_pg_range_str,
                    '__price_block_html'  => ($_pg_grp_block !== '') ? $_pg_grp_block : $_pg_range_str,
                    '__price_min'         => $_pg_gp ? number_format($_pg_min_cents / 100, 2, '.', '') : '',
                    '__price_max'         => $_pg_gp ? number_format($_pg_max_cents / 100, 2, '.', '') : '',
                    '__price_range'       => $_pg_range_str,
                    '__unit_price'        => html_entity_decode($_pg_gp['unit_price'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    '__content'           => '',   // each product of the group has its own
                    // Discount tokens — parity with the product loop so a
                    // designer's "indirim" markup works on group cards too.
                    '__has_discount'             => $_pg_grp_disc ? '1' : '0',
                    '__original_price'           => ($_pg_grp_disc && $_pg_grp_orig > 0) ? number_format($_pg_grp_orig / 100, 2, '.', '') : '',
                    '__original_price_formatted' => ($_pg_grp_disc && $_pg_grp_orig > 0) ? pg_shown_money_text($_pg_grp_orig, $currency_symbol) : '',
                    '__has_variants'      => '1',
                    // Real product count in the subtree (was hard-coded 1/0).
                    '__variant_count'     => $_pg_gp ? (string)(int)($_pg_pick['count'] ?? $_pg_gp['count']) : '0',
                );
                // Adaptive link captions. A browse group EXPANDS in place; a
                // select group and every product open the detail page. See
                // _apply_catalog_listing_bindings for why each bound button
                // carries its own token.
                if (!empty($_pg_bindings_used['link_labels'])) {
                    $_lbl_kind = ($cg['display_type'] === 'browse') ? 'expand' : 'detail';
                    foreach ($_pg_bindings_used['link_labels'] as $_lbl_tok => $_lbl_pair) {
                        $g_values[$_lbl_tok] = isset($_lbl_pair[$_lbl_kind]) ? $_lbl_pair[$_lbl_kind] : '';
                    }
                }

                $_pg_g_flags = pg_catalog_row_flags($g_values);
                $g_values = pg_sw_escape_token_values($g_values);

                // A card under row flags takes the group's own; a group has
                // no rating or bundle state.
                $g_rendered = empty($_pg_cards['row_flagged']) ? $loop_template_group
                    : _pg_catalog_card_for($_pg_cards, false, array('no_rating' => false, 'is_bundle' => false, 'has_bundle_saving' => false), $_pg_g_flags);
                $g_values = pg_unit_price_once($g_rendered, $g_values);
                // Longest keys first so '__short_description' is replaced before '__description'.
                $g_rendered = pg_sw_fill_longest($g_rendered, $g_values);
                // Product-only tokens (inventory, mpn, gallery, …) have no answer
                // on a group row, and page-level tokens are not resolved yet.
                // Both are handled by the single sweep after the page pass.

                // Strip Sepete Ekle for groups — adding a GROUP to cart
                // doesn't make sense; the visitor must drill into a
                // specific product first. Removes both the bindable
                // button (data-pg-catalog-atc) and any wrapping form.
                // Browse groups land on a sub-listing, select groups
                // open a variant chooser — neither needs add-to-cart
                // at the card level.
                $g_rendered = _pg_catalog_strip_add_to_cart($g_rendered);
                $g_rendered = preg_replace(
                    '/<form[^>]*id="pgAtcForm_[^"]*"[^>]*>.*?<\/form>/is',
                    '',
                    $g_rendered
                );
                // The favourite heart too: the list keeps products, and a
                // group's card carries the group's id, no product of it. A
                // select group's page has the heart of the variant chosen.
                $g_rendered = _pg_catalog_wishlist_strip($g_rendered);

                // Same treatment the product loop forty lines up already gets:
                // without it every group card repeats the same ids, and a
                // collapse in the second card opens the first one's panel.
                // Runs after the add-to-cart strip so that regex still sees
                // the id it matches on.
                $g_rendered = pg_sw_uniquify_row_ids($g_rendered, $widget_id, (int)$cg['id']);
                if ($_pg_choice && $cg['display_type'] === 'select') $g_rendered = pg_catalog_choice_card($_pg_choice, $g_rendered, 'group', $cg['id'], $cg_image_url);
                if ($_pg_view && $cg['display_type'] === 'select') $g_rendered = pg_product_view_card($_pg_view, $g_rendered, 'group', $cg['id'], $cg_image_url);

                if (pg_sw_can_edit_products()) {
                    $g_rendered = pg_sw_add_edit_chip($g_rendered, pg_sw_backend_edit_url('edit_product_group.php', (int)$cg['id']), lang('Edit the product group'), 'ecommerce');
                }

                $g_rows .= $g_rendered;
                if ($_pg_classic_list) $_pg_classic_list['cards']['product group'][(int)$cg['id']] = $g_rendered;
                $_pg_group_count++;
            }
            $child_groups_html = $g_rows;
        }
    }
    if ($_pg_classic_list) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_classic_page.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog_pages.php');
        // The classic page's own links, under the whole layout.
        if ($pagination_html !== '') $_pg_classic_list['links'] = pg_catalog_browse_links_html($current_page, $total_pages, get_request_uri(), $page_param);
        $pagination_html = '';
        $loop_output = pg_classic_page_cards($_pg_classic_list);
        $child_groups_html = '';
    }

    // Active filter chips ---------------------------------------------------
    // Renders one chip per filter actually in effect, plus a "Clear all" link.
    $chips = array();
    if ($url_drill_active && $active_group_id > 0) {
        $chips[] = array(
            'label' => lang(array('string' => 'Category: {var:1}', 'vars' => array(pg_tr_data_text($active_group_name) ?: '#' . $active_group_id))),
            'href'  => pg_catalog_group_link($listing_root_url, $group_filter_query),
        );
    }
    if ($search_active) {
        $chips[] = array(
            'label' => lang(array('string' => 'Search: {var:1}', 'vars' => array($search_query))),
            'href'  => '?' . _pg_sw_build_query($query_param, '', $page_param, ''),
        );
    }
    if ($price_filter_enabled && ($pmin_param !== null || $pmax_param !== null)) {
        $lbl = lang(array('string' => 'Price: {var:1}', 'vars' => array(($pmin_param !== null ? pg_catalog_price_filter_text($pmin_param) : '∞') . '–' . ($pmax_param !== null ? pg_catalog_price_filter_text($pmax_param) : '∞'))));
        $chips[] = array(
            'label' => $lbl,
            'href'  => '?' . _pg_sw_build_query('pmin', '', $page_param, '') . (
                $pmax_param !== null ? '&' . _pg_sw_build_query('pmax', '', null, null) : ''
            ),
        );
        // Note: above href doesn't fully clear pmax; build via the cleaner path:
        $chips[count($chips)-1]['href'] = '?' . _build_clear_filters_query(array('pmin', 'pmax', $page_param));
    }
    if ($stock_filter_active && $stock_filter_enabled && !$stock_filter_default) {
        $chips[] = array(
            'label' => lang('In stock only'),
            'href'  => '?' . _pg_sw_build_query('stock', '0', $page_param, ''),
        );
    }
    if ($sort_url_key !== '' && $_pg_sort_shown) {
        $sort_lbls = array(
            'sort_order' => lang('Default order'), 'name_asc' => lang('Name ↑'), 'name_desc' => lang('Name ↓'),
            'price_asc' => lang('Price ↑'), 'price_desc' => lang('Price ↓'), 'newest' => lang('Recently added'),
        );
        $chips[] = array(
            'label' => lang(array('string' => 'Sort: {var:1}', 'vars' => array(isset($sort_lbls[$sort_url_key]) ? $sort_lbls[$sort_url_key] : $sort_url_key))),
            'href'  => '?' . _pg_sw_build_query('sort', '', $page_param, ''),
        );
    }

    // Attribute filter chips — one chip per active {attr, option} pair.
    // Added to the shared $chips array for inline rendering, and published
    // as the catalog.active_filters rows the filter chip parts draw
    // (widgets_parts.php); the offcanvas still prints them as markup.
    $_attr_chip_rows = array();
    if ($attr_filter_enabled && $active_attr_filters) {
        // A filter brought into a group with no such product keeps its name,
        // so its chip says what to take off.
        $_pg_chip_attrs = $available_attrs;
        $_pg_unnamed = pg_catalog_filter_options_unnamed(array_diff_key($active_attr_filters, $_pg_ranges), $available_attrs);
        if ($_pg_unnamed) require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
        $_pg_named = $_pg_unnamed ? db_items(
            "SELECT pa.id AS attr_id, pa.name AS attr_name, pa.label AS attr_label, pao.id AS option_id, pao.label AS option_label
             FROM product_attribute_options pao
             INNER JOIN product_attributes pa ON pa.id = pao.product_attribute_id
             WHERE pao.id IN (" . implode(',', array_map('intval', $_pg_unnamed)) . ")
               AND EXISTS (SELECT 1 FROM products_attributes_xref _pax
                           INNER JOIN products _p ON _p.id = _pax.product_id AND _p.enabled = 1" . pg_catalog_open_holders_sql('option_id', $_pg_unnamed, '_p') . "
                           WHERE _pax.option_id = pao.id)"
        ) : array();
        foreach (is_array($_pg_named) ? $_pg_named : array() as $_nr) {
            // An address may name an option under an attribute that is not its own.
            if (!isset($_pg_unnamed[(int)$_nr['attr_id']]) || $_pg_unnamed[(int)$_nr['attr_id']] !== (int)$_nr['option_id']) continue;
            $_pg_chip_attrs[(int)$_nr['attr_id']] = array(
                'attr_label' => pg_product_attribute_title($_nr['attr_label'], $_nr['attr_name']),
                'options'    => array(array('option_id' => (int)$_nr['option_id'], 'option_label' => (string)$_nr['option_label'])),
            );
        }
        if ($_pg_ranged = array_intersect_key($active_attr_filters, $_pg_ranges)) {
            $_pg_chip_attrs += pg_catalog_range_names(array_keys(array_diff_key($_pg_ranged, $_pg_chip_attrs)));
            foreach ($_pg_ranged as $_aid => $_value) {
                $_pg_chip_attrs[$_aid]['chip'] = pg_catalog_range_chip($_aid, $_pg_ranges[$_aid], $_value, (string)($_pg_chip_attrs[$_aid]['attr_label'] ?? ''));
            }
        }
        $_attr_chip_rows = pg_sw_list_active_filter_rows($active_attr_filters, $_pg_chip_attrs, function ($aid) use ($page_param) {
            return '?' . _pg_sw_build_query('pg_attr_' . $aid, '', $page_param, '');
        });
        $_attr_cs = '';
        foreach ($_attr_chip_rows as $_c_row) {
            $chips[] = array(
                'label' => $_c_row['__filter_chip_label'],
                'href'  => $_c_row['__filter_chip_url'],
            );
            $_attr_cs .=
                '<a href="' . h($_c_row['__filter_chip_url']) . '" class="badge text-bg-secondary text-decoration-none me-2 mb-1 d-inline-flex align-items-center" style="font-weight:normal">' .
                    h($_c_row['__filter_chip_label']) . ' <span class="bi bi-x-lg ms-2" style="font-size:.7em"></span>' .
                '</a>';
        }
        if ($_attr_cs) {
            $active_attr_chips_html = '<div class="pg-sw-attr-active-filters mb-3">' . $_attr_cs . '</div>';
        }
    }
    if (pg_sw_list_wanted('filter_chips')) {
        pg_sw_list_publish('filter_chips', array('catalog.active_filters' => array(1 => $_attr_chip_rows)));
    }

    $chips_html = '';
    if ($chips) {
        $cs = '';
        foreach ($chips as $chip) {
            $cs .= '<a href="' . h($chip['href']) . '" class="badge text-bg-secondary text-decoration-none me-2 mb-1 d-inline-flex align-items-center" style="font-weight:normal">' .
                       h($chip['label']) . ' <span class="bi bi-x-lg ms-2" style="font-size:.7em"></span>' .
                   '</a>';
        }
        // Clear-all removes every filter-controlled param including pg_attr_* keys.
        $_clear_all_params = array('cat', 'sort', 'pmin', 'pmax', 'stock', $query_param, $page_param);
        foreach (array_keys($active_attr_filters) as $_caid) {
            $_clear_all_params[] = 'pg_attr_' . $_caid;
        }
        $cs .= '<a href="?' . h(_build_clear_filters_query($_clear_all_params)) .
               '" class="small text-decoration-none ms-2">' . h(lang('Clear all')) . '</a>';
        $chips_html = '<div class="pg-sw-active-filters mb-3">' . $cs . '</div>';
    }

    // ── Compose offcanvas + Filtreler button + Clear-all ────────────────────
    // The `__filters_offcanvas` token wraps every filter form (price, stock,
    // attribute) inside a Bootstrap left-side offcanvas. The `__filters_button`
    // token renders the trigger that opens it. Active-filter chips appear
    // both INSIDE the offcanvas (top) and in the main page area (the filter
    // chip parts, widgets_parts.php), so the visitor can clear filters from
    // either place.
    $_pg_off_id = 'pgFilters' . (int)$widget_id;
    $_pg_any_filter_ui = ($price_filter_enabled || $stock_filter_enabled || $attr_filter_enabled);

    // The same address unescaped, for the clear button of the filter chip
    // parts (^^__clear_filters_url^^), which the token fill escapes once.
    $clear_url_raw = '?' . _pg_catalog_clear_filters_query(_pg_sw_query_params(), $page_param);
    $clear_url     = h($clear_url_raw);
    // `$stock_filter_active` reflects the CURRENT state — including the
    // configured default ("show only in-stock"). Treating that default as
    // "an active filter" makes the chip strip + clear button render on
    // every fresh page load, which the visitor sees as confusing UI clutter
    // (a "clear filters" button with nothing to clear). The right gate is:
    // stock counts as "active" only when the
    // visitor EXPLICITLY set ?stock= in the URL (i.e. opted out of or into
    // the default). Same intuition for any other configured-default filter
    // we add later.
    $has_active_filters = ($pmin_param !== null || $pmax_param !== null
                          || isset($_GET['stock'])
                          || !empty($active_attr_filters));
    $clear_button_html = $has_active_filters
        ? '<a href="' . $clear_url . '" class="btn btn-sm btn-outline-danger">'
          . '<i class="bi bi-x-circle me-1"></i>' . h(lang('Clear Filters')) . '</a>'
        : '';

    // Active chips block inside the offcanvas header: the attribute chips
    // and the clear button in a `<div class="pg-sw-filter-chips ...">`. In
    // the page the filter chip parts draw the same (widgets_parts.php).
    $filter_chips_inner_html = '';
    $filter_chips_html       = '';
    if ($has_active_filters) {
        $filter_chips_inner_html =
              $active_attr_chips_html
            . ($clear_button_html !== '' ? '<span class="ms-auto">' . $clear_button_html . '</span>' : '');
        $filter_chips_html =
            '<div class="pg-sw-filter-chips d-flex align-items-center gap-2 flex-wrap py-2">'
          . $filter_chips_inner_html
          . '</div>';
    }

    // Filtreler button — opens the offcanvas.
    $filters_button_html = $_pg_any_filter_ui
        ? '<button type="button" class="btn btn-outline-secondary"'
        . ' data-bs-toggle="offcanvas" data-bs-target="#' . h($_pg_off_id) . '"'
        . ' aria-controls="' . h($_pg_off_id) . '">'
        . '<i class="bi bi-funnel me-1"></i>' . h(lang('Filters'))
        . ($has_active_filters ? ' <span class="badge bg-primary ms-1">!</span>' : '')
        . '</button>'
        : '';

    // Filters offcanvas — left-side, with close button + active chips at top
    // + every filter form below. Bootstrap 5 offcanvas markup so its built-in
    // JS handles open/close/keyboard escape without extra plumbing.
    //
    // Two variants:
    //   • $filters_offcanvas_inner_html — header + body without the outer
    //     `.offcanvas` wrapper. Used when designer binds their own offcanvas
    //     div (with the right class + id) via section=filters_offcanvas.
    //   • $filters_offcanvas_html — full offcanvas div, used by the legacy
    //     `^^__filters_offcanvas^^` token.
    //
    // The id MUST match `pgFilters{widget_id}` so the open_filters button's
    // data-bs-target finds it. When a designer binds a div, they're expected
    // to leave id management to the framework — section binding adds it.
    $filters_offcanvas_inner_html = '';
    $filters_offcanvas_html       = '';
    if ($_pg_any_filter_ui) {
        $filters_offcanvas_inner_html = pg_catalog_filters_offcanvas_inner_html($_pg_off_id, $filter_chips_html, $price_filter_html, $stock_filter_html, $attribute_filters_html);
        $filters_offcanvas_html =
            '<div class="offcanvas offcanvas-start pg-sw-filters-offcanvas" tabindex="-1"'
          . ' id="' . h($_pg_off_id) . '" aria-labelledby="' . h($_pg_off_id) . 'Title">'
          . $filters_offcanvas_inner_html
          . '</div>';
    }

    // ── Stitch body ──────────────────────────────────────────────────────
    // Render order: search/sort/filters toolbar (single row) →
    // active filter chips (col-12) → child groups → product loop → pagination
    // → offcanvas (sibling of everything; positioned by Bootstrap CSS).
    //
    // The toolbar wraps sort + search + Filtreler-button in a flex row so
    // the search input naturally pushes to the right with `ms-md-auto`. On
    // mobile the items stack via flex-wrap.
    //
    // Auto-stitched legacy controls SUPPRESSION:
    // When the designer's tree already provides any of these UI elements
    // via bindings (action=search_form / open_filters / submit_search,
    // section=filter_chips / filters_offcanvas …), we skip
    // the auto-stitched legacy duplicate so the visitor doesn't see two
    // copies. Bindings are tracked in $_pg_bindings_used during the
    // pre-process pass above.
    $_skip_search_html  = !empty($_pg_bindings_used['action_search_form'])
                         || !empty($_pg_bindings_used['value_search_query'])
                         || !empty($_pg_bindings_used['action_submit_search']);
    $_skip_filters_btn  = !empty($_pg_bindings_used['action_open_filters']);
    $_toolbar_search    = $_skip_search_html  ? '' : $search_html;
    $_toolbar_filterbtn = $_skip_filters_btn  ? '' : $filters_button_html;

    $toolbar_html = '';
    if ($_toolbar_search !== '' || $sort_html !== '' || $_toolbar_filterbtn !== '') {
        $toolbar_html =
            '<div class="pg-sw-toolbar d-flex flex-wrap align-items-center gap-2 mb-3">'
          .   ($sort_html !== '' ? '<div class="pg-sw-toolbar-sort">' . $sort_html . '</div>' : '')
          .   ($_toolbar_search !== '' ? '<div class="pg-sw-toolbar-search ms-md-auto flex-grow-1 flex-md-grow-0">' . $_toolbar_search . '</div>' : '')
          .   ($_toolbar_filterbtn !== '' ? '<div class="pg-sw-toolbar-filters">' . $_toolbar_filterbtn . '</div>' : '')
          . '</div>';
    }

    // Toast notification for stay-on-page add-to-cart — fires when the
    // listing loads with `?cart_added=<id>` (set by the per-card form's
    // next_url). The JS is injected once per render; idempotent across
    // multiple catalog widgets on the same page via window flag. Uses
    // Bootstrap 5 Toast if available, otherwise a minimal inline fallback.
    // After firing, the cart_added param is stripped from the URL via
    // history.replaceState so a refresh doesn't re-fire the toast.
    $toast_html = $atc_back
        ? pg_sw_cart_toast_script(isset($cfg['add_to_cart_toast_message']) ? $cfg['add_to_cart_toast_message'] : '',
                                  pg_sw_cart_url($atc_next_pid))
        : '';

    // $chips_html is the legacy all-filters chip block (cat + sort + price +
    // stock + attr with "Tümünü Temizle"). It's kept as the canonical chip
    // display in the auto-stitched body. $filter_chips_html (a smaller subset
    // showing only price/stock/attr with our "Filtreleri Temizle" button)
    // lives INSIDE the offcanvas only — emitting both would duplicate.
    //
    // Same suppression rule as toolbar: when the designer placed these
    // blocks (the filter chip parts hold a catalog.active_filters list;
    // pg_sw_placed()) or bound a section, skip the auto-stitched
    // duplicates so the visitor doesn't see two copies.
    $_skip_chips      = pg_sw_placed($tree_decoded, array('catalog.active_filters', '__filter_chips', '__filter_chips_inner_html',
                                                      '__active_filters_html', '__active_filters_inner_html'));
    $_skip_offcanvas  = !empty($_pg_bindings_used['section_filters_offcanvas']);
    // When there are no products to loop, $loop_output is empty — substitute
    // the "Ürün bulunamadı" message in its place so the visitor sees a clear
    // signal instead of a void between the toolbar and the offcanvas.
    // Suppressed when child group cards ARE rendered (browse-type drill into
    // a parent that holds only sub-groups) — those groups already fill the
    // grid and an "empty" message would be misleading.
    $_loop_block = $loop_output;
    // A variant set of a 'variant_sets' list is in the count already.
    $_pg_result_count = $_pg_set_count ? $total_records : ($no_products ? 0 : $total_records) + $_pg_group_count;
    if ($_pg_classic_list) $_pg_result_count = $_pg_classic_list['total'];
    $_pg_listing_flags = pg_catalog_listing_flags($_pg_result_count, $search_active, $_pg_currencies, $_pg_classic ? pg_catalog_back_url() : '');
    if ($no_products && $_loop_block === '' && $child_groups_html === '') {
        $_loop_block = $empty_html;
    }
    $body =
        $toolbar_html .
        (($_skip_chips || $_pg_classic) ? '' : $chips_html) .
        $child_groups_html .
        $_loop_block .
        $pagination_html .
        ($_skip_offcanvas  ? '' : $filters_offcanvas_html) .
        $toast_html;

    // Apply page-level (non-per-record) tokens to the body. These were not
    // available during per-record token replacement because they're widget-
    // wide and may sit in the static_html OR in the loop_template (designer
    // could use them anywhere).
    // The group's full description and code, as the classic catalog page
    // prints them while browsing (not in search results).
    $page_tokens = array(
        '__active_cat_id'           => (string)$active_group_id,
        '__active_cat_name'         => $active_group_name,
        '__active_cat_description'  => $search_active ? '' : (string)($active_group_more['full_description'] ?? ''),
        '__back_url'                => $_pg_classic ? h(pg_catalog_back_url()) : '',
        '__back_label'              => h((string)($cfg['back_button_label'] ?? '') !== '' ? (string)$cfg['back_button_label'] : lang('Back')),
        '__active_cat_code'         => $search_active ? '' : (string)($active_group_more['code'] ?? ''),
        '__search_query'            => $search_active ? $search_query : '',
        '__result_count'            => (string)$_pg_result_count,
        '__has_breadcrumb'          => $has_breadcrumb,
        '__group_tree_html'         => $group_tree_html,
        '__has_children'            => (string)$has_children,
        // Phase 2.5 attribute filter tokens — designer can place them anywhere
        // in the template; they are also auto-injected into $controls_html.
        '__attribute_filters_html'  => $attribute_filters_html,
        // New offcanvas-based filter tokens (designer can place each piece
        // wherever in the layout, or use the auto-stitched body).
        '__filters_button'          => $filters_button_html,
        '__filters_offcanvas'       => $filters_offcanvas_html,
        '__has_active_filters'      => $has_active_filters ? '1' : '0',
        // The filter chip parts (widgets_parts.php): whether an attribute
        // filter is active (the key of catalog.active_filters) and where
        // their clear button leads.
        '__has_active_attr_filters' => $_attr_chip_rows ? '1' : '0',
        '__clear_filters_url'       => $clear_url_raw,
        '__clear_filters_button'    => $clear_button_html,

        // ── Inner-only variants (no outer wrapper) ─────────────────────
        // Used by the section-binding pre-process: when a designer marks
        // their own <nav>/<div>/<aside>/<ul> with section=group_tree
        // (or filters_offcanvas, etc.), the binding pass replaces
        // that node's children with one of these inner-only tokens — so
        // the designer's wrapping tag, classes, and attributes are
        // preserved while the inner markup comes from the backend.
        '__group_tree_inner_html'        => $group_tree_inner_html,
        '__filters_offcanvas_inner_html' => $filters_offcanvas_inner_html,
        '__attribute_filters_inner_html' => $attribute_filters_html,
    );
    // The paging values are escaped already.
    $page_tokens = pg_sw_escape_token_values($page_tokens) + $paging['tokens'];
    // In the map's order, as always; a format after a token is read.
    $body = _pg_catalog_fill_page_tokens($body, $page_tokens);
    // Everything the loops and this pass could answer has been answered; what
    // is left is unanswered. This is the loop halves' only sweep.
    $body = pg_sw_sweep_tokens($body);
    if ($static_html !== '') {
        // With nothing listed, a layout may cut the list's place with
        // has_items: the empty message is its own then.
        $catalog_flags = $paging['flags'] + $_pg_listing_flags;
        $static_html = _pg_sw_resolve_visibility($static_html, $catalog_flags);
        $static_html = _pg_catalog_fill_page_tokens($static_html, $page_tokens);
        // The loop halves are swept where they are built; the static surround
        // was not, so an identifier misspelled in a header printed itself.
        $static_html = pg_sw_sweep_tokens($static_html);
    }

    // No auto-prepended messages placeholder — designer drops a Messages
    // content node inside the widget tree to control where alerts render.
    $_pg_assets = _pg_widget_layout_css_once();  // price-block + discount-hide + variant-states CSS
    if ($_pg_ranges) $_pg_assets .= pg_catalog_range_assets($body . $static_html);
    if ($_pg_choice) {
        $body = pg_catalog_choice_draw($_pg_choice, $body);
        $_pg_assets .= pg_catalog_choice_assets($body . $static_html);
    }
    if ($_pg_view) {
        $_pg_drawn = pg_product_view_list_draw($_pg_view, $body, ($toolbar_html === '') ? '' : '<div class="pg-sw-toolbar d-flex flex-wrap align-items-center gap-2 mb-3">', $_pg_choice ? ($_pg_choice['picks'] ?? array()) : array());
        $body = $_pg_drawn['body'];
        if ($_pg_drawn['used']) $_pg_assets .= pg_product_view_assets();
        if ($_pg_drawn['attributes'] !== '') {
            $body = pg_product_view_root(($static_html === '') ? $body : str_replace('<!--pg-loop-slot-->', $body, $static_html), $_pg_drawn['attributes']);
            $static_html = '';
        }
    }
    // A currency picker's form, after the widget (pg_sw_currency_picker()).
    $_pg_currency_form = $_pg_currencies ? pg_sw_currency_form_html($widget_id, $_pg_currencies, get_request_uri()) : '';
    if ($_pg_classic) {
        $body = pg_classic_page_unbound($body);
        $static_html = pg_classic_page_unbound($static_html);
    }
    if ($static_html !== '') $body = str_replace('<!--pg-loop-slot-->', $body, $static_html);
    if ($_pg_classic_list) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_classic_page.php');
        $body = pg_classic_page_best_note($_pg_classic_list, $search_query) . $body . ($_pg_classic_list['links'] ?? '');
    }
    return $_pg_assets . $body . $_pg_currency_form;
}

// Fill the listing's page-level tokens (breadcrumb, group tree, filters) in
// the map's order, as they always were; a template with a format after a
// token goes through the typed pass (pg_sw_fill_typed()), which reads it.
function _pg_catalog_fill_page_tokens($html, $page_tokens)
{
    if (!is_string($html) || $html === '') return $html;
    if (strpos($html, '^^%%') !== false) return pg_sw_fill_typed($html, $page_tokens);
    foreach ($page_tokens as $k => $v) {
        $html = str_replace('^^' . $k . '^^', $v, $html);
    }
    return $html;
}

// ============================================================================
// Walk a catalog_item_view widget tree and convert action/value bindings on
// component (button) and semantic (input) nodes into the concrete props the
// renderer expects.
//
// Bindings the designer can attach (in `node.props._bindings`):
//   - On a btn component:
//       _bindings.action === 'add_to_cart'
//         → renders as <button type="submit"> inside the auto-wrapped form.
//   - On a btn component or a semantic <button>:
//       _bindings.action === 'wishlist'
//         → the favourite heart, a <button type="button"> that never
//           submits the form (_pg_catalog_wishlist_heart()).
//   - On a semantic <input> node:
//       _bindings.value === 'quantity'
//         → renders as <input type="text" inputmode="numeric" name="quantity"
//           min="1" …>; the page's scripts read min and max, and
//           catalog_detail.php holds them again
//         → max attribute is set when stock tracking is on AND backorder is off
//           (matches the Pinegrap rule: inventory=1 && backorder=0 ⇒ cap at
//           inventory_quantity; otherwise no max).
//
// The mutation is in-place. Designer-added attrs that don't collide with the
// managed keys are preserved; managed keys (type/name/min/max/value) are
// overwritten so a stale designer value can't sabotage the form.

// True for nodes that should NOT render in the current context — e.g. a
// recipient binding in a single-recipient site. Caller filters these out
// before recursing so the tree walker never visits them.
function _civ_should_skip_node($node, $context)
{
    if (!is_array($node)) return false;

    // A search form with no catalog page to search (a classic layout's
    // sidebar on a page no catalog links to).
    if (isset($node['props']['_bindings']['action']) && $node['props']['_bindings']['action'] === 'search_form'
        && empty($context['search_form_id'])) {
        return true;
    }

    // Single-recipient mode? Recipient picker UI is irrelevant. Skip every
    // node carrying recipient-related bindings (the inputs themselves), the
    // explicit `_bindings.section='recipient_picker'` marker (set on the
    // wrapping div in newer starter trees), AND any container whose direct
    // children include a recipient_select/recipient_name binding (heuristic
    // for older trees where the wrapping div has no marker but its children
    // are the picker inputs + a label paragraph). Without the heuristic the
    // label "Alıcı" rendered alone, with no controls beneath it.
    if (empty($context['multi_recipient_active'])) {
        $b = (isset($node['props']['_bindings']) && is_array($node['props']['_bindings']))
                ? $node['props']['_bindings'] : array();
        $val     = isset($b['value'])   ? $b['value']   : '';
        $section = isset($b['section']) ? $b['section'] : '';

        // 1) Direct binding on this node — the input/select itself.
        if ($val === 'recipient_select' || $val === 'recipient_name') return true;

        // 2) Explicit section marker on wrapping div.
        if ($section === 'recipient_picker') return true;

        // 3) Heuristic: container with at least one recipient-bound child
        //    counts as the picker wrapper. Drop the whole container.
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $_ch) {
                if (!is_array($_ch)) continue;
                $cb = (isset($_ch['props']['_bindings']) && is_array($_ch['props']['_bindings']))
                          ? $_ch['props']['_bindings'] : array();
                $cv = isset($cb['value']) ? $cb['value'] : '';
                if ($cv === 'recipient_select' || $cv === 'recipient_name') return true;
            }
        }
    }
    return false;
}

/**
 * Resolve the scope root for catalog_item_view breadcrumbs by inspecting the
 * catalog_listing widget on the linked catalog page.
 *
 * Walks page → style → style_tree_json to find shared_ref nodes pointing to
 * shared_components with regionType='catalog_listing'. Returns the first
 * matching widget's `product_group_id` from cfg.
 *
 * Why auto-derive? When a visitor lands on a product detail page that links
 * back to a catalog listing page, the breadcrumb should be CONFINED to the
 * categories WITHIN that listing's selected product group — not the absolute
 * root. Without this, the crumb walk leaks parent categories that live
 * outside the catalog's "world" (and offers links the visitor shouldn't see
 * inside this catalog context).
 *
 * Returns 0 when:
 *   • $page_id <= 0
 *   • Page has no style or no shared_refs
 *   • No referenced shared_component is a catalog_listing widget
 *   • The catalog_listing widget has product_group_id=0 (showing all → no scope)
 *
 * @param int $page_id
 * @return int
 */
function _civ_resolve_catalog_listing_root_group_id($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return 0;

    // Pull the page's layout tree once. Anonymous widgets live as shared_refs
    // inside this JSON; we match by sharedId substring (cheap + index-friendly
    // compared to JSON parsing the entire tree).
    $style_tree = pg_page_tree_json($page_id);
    if ($style_tree === '') return 0;

    // Candidate catalog_listing widgets — one of these is the listing on the
    // page. We could intersect via JSON_EXTRACT, but a LIKE scan + substring
    // match is portable across MySQL versions and the candidate set stays
    // small (one per catalog page, typically <10 across a whole site).
    $cl_rows = db_page_items(
        "SELECT id, system_region_config FROM shared_components
         WHERE system_region_config LIKE '%\"regionType\":\"catalog_listing\"%'"
    );
    if (!is_array($cl_rows)) return 0;

    foreach ($cl_rows as $r) {
        $cid = (int)$r['id'];
        if ($cid <= 0) continue;
        // Match `"sharedId":<id>` followed by `,` (more props after) or `}`
        // (last prop) to avoid substring collisions (id=1 vs id=10, etc).
        if (strpos($style_tree, '"sharedId":' . $cid . ',') === false &&
            strpos($style_tree, '"sharedId":' . $cid . '}') === false) {
            continue;
        }
        $cl_cfg = json_decode((string)$r['system_region_config'], true);
        if (is_array($cl_cfg) && !empty($cl_cfg['product_group_id'])) {
            return (int)$cl_cfg['product_group_id'];
        }
        // Found the widget but it shows ALL groups — no scope to apply.
        return 0;
    }
    return 0;
}

/**
 * The crumbs of the catalog_item_view breadcrumb — Main Catalog → Group → Subgroup → Product.
 *
 * Walks parent_id from the product's primary product_group up to the root
 * (or to the configured `catalog_listing_root_group_id` if set, mirroring
 * the catalog_listing widget's "world" scoping).
 *
 * URL strategy:
 *   • "Main Catalog" + group crumbs link to the catalog listing page when
 *     `cfg['catalog_listing_page_id']` is set. Each group crumb appends
 *     its `address_name` slug so the visitor lands on that group's
 *     drill-down view.
 *   • When no catalog page is configured, group crumbs render as plain
 *     non-link text (still useful for context).
 *   • The final crumb is the active product / select-group (text only).
 *
 * Out-of-scope handling: when $root_group_id > 0 and the walk doesn't reach
 * that root (product lives in a different branch of the product_group tree),
 * group crumbs are dropped to avoid leaking categories outside the catalog
 * scope. The "Main Catalog" link + final product crumb still render so the
 * visitor has a navigation anchor.
 *
 * @param array  $p              The active product row (id, name, short_description, …).
 * @param int    $select_group_id  Set when URL slug pointed at a select-group.
 * @param string $select_group_name Friendly name when select-group active.
 * @param int    $catalog_page_id   Optional listing page id for crumb URLs.
 * @param int    $root_group_id     Optional scope root (excludes ancestors above this).
 * @param string $root_label        Optional first crumb's words (blank: "Main Catalog").
 * @return array                  the catalog.crumbs rows (pg_sw_list_crumb_rows_item())
 */
function _civ_breadcrumb_rows($p, $select_group_id, $select_group_name, $catalog_page_id, $root_group_id, $root_label = '')
{
    $base_path = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $catalog_root_url = '';
    if ($catalog_page_id > 0) {
        $cat_page_name = db_value(
            "SELECT page_name FROM page WHERE page_id = '" . (int)$catalog_page_id . "' LIMIT 1"
        );
        if ($cat_page_name) {
            $catalog_root_url = $base_path . encode_url_path($cat_page_name);
        }
    }

    // Resolve the starting group:
    //   • If a select-group is active (URL slug = group slug), start from it
    //   • Otherwise, start from the product's primary product_group (lowest id)
    $start_group_id = 0;
    if ($select_group_id > 0) {
        $start_group_id = (int)$select_group_id;
    } elseif (is_array($p) && !empty($p['id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
        // The first one the visitor may open.
        foreach ((array)db_values(
            "SELECT product_group FROM products_groups_xref
             WHERE product = '" . (int)$p['id'] . "'
             ORDER BY sort_order ASC, product_group ASC"
        ) as $_civ_group_id) {
            if (pg_catalog_group_closed($_civ_group_id)) continue;
            $start_group_id = (int)$_civ_group_id;
            break;
        }
    }

    // Walk parent_id upward, collecting groups (excluding the configured root).
    // $reached_root tracks whether the walk landed inside the configured scope:
    //   • root not configured ($root_group_id == 0): always considered "reached"
    //   • root configured: only true when the walk actually hit it
    // When the walk doesn't reach a configured root, the product belongs to a
    // different branch of the tree (outside the catalog's "world") — drop the
    // group crumbs so we don't surface ancestors that aren't part of this
    // catalog scope.
    $crumbs = array();
    $cur = $start_group_id;
    $reached_root = ($root_group_id <= 0);
    $safety = 16;
    while ($cur > 0 && $safety-- > 0) {
        if ($root_group_id > 0 && $cur === $root_group_id) {
            $reached_root = true;
            break;
        }
        $row = db_item(
            "SELECT id, name, address_name, parent_id FROM product_groups WHERE id = '" . (int)$cur . "' LIMIT 1"
        );
        if (!$row) break;
        array_unshift($crumbs, $row);
        $cur = (int)$row['parent_id'];
    }
    if (!$reached_root) {
        // Out of scope — keep "Main Catalog" + final product crumb only.
        $crumbs = array();
    }

    // The product itself ends the path, unless a select-group is.
    $product_name = null;
    if ($select_group_id <= 0 && is_array($p) && !empty($p['id'])) {
        $product_name = !empty($p['short_description']) ? (string)$p['short_description'] : (string)$p['name'];
    }
    return pg_sw_list_crumb_rows_item($crumbs, $catalog_root_url, (int)$select_group_id > 0, $product_name, $root_label);
}

/**
 * Render the per-item product-form as EDITABLE INPUT controls.
 *
 * Some products (e.g. Hediye Kartı, Üyelik, Konferans Kaydı) attach an
 * order form. The visitor fills those fields INSIDE the cart row — the
 * legacy custom-layout cart did this and the new designer-built cart
 * keeps the same UX: text inputs, textareas, selects, date pickers,
 * etc. nested under the product row, pre-filled from any existing
 * form_data, and submitted alongside the cart-update POST.
 *
 * Field naming follows the legacy convention so cart_action.php can
 * detect + save with one regex:
 *
 *   order_item_<item_id>_quantity_number_<q>_form_field_<field_id>
 *
 * Quantity loop:
 *   • `One Form per Quantity` → render ONE form-block per qty unit
 *     (each with "<Product> (i / N)" header)
 *   • `One Form per Product`  → render a SINGLE block (qty=1)
 *
 * Empty when:
 *   • $order_item_id / $product_id is 0
 *   • Product carries no form_fields
 *
 * @param int    $order_item_id  PK in order_items
 * @param int    $product_id     FK products.id
 * @param int    $quantity       Cart quantity for this item
 * @param string $product_name   Friendly name for per-quantity headers
 * @param string $form_qty_type  products.form_quantity_type
 *                                ('One Form per Quantity' | 'One Form per Product')
 * @param string $cart_form_id   id of the wrapping cart form — input
 *                                elements use HTML5 `form="..."` so they
 *                                submit alongside the qty-update form
 *                                regardless of where they sit in the DOM.
 * @return string                HTML block; empty when product has no form.
 */
function _pg_render_cart_item_form_data($order_item_id, $product_id, $quantity, $product_name, $form_qty_type, $cart_form_id = '', $legend = '')
{
    return _pg_render_cart_item_form_html($order_item_id,
        _pg_cart_item_form($order_item_id, $product_id, $quantity, $product_name, $form_qty_type, $legend), $cart_form_id);
}

// The reads of _pg_cart_item_form(): the 'fields' of products, the 'answers'
// of order lines, the 'options' of fields. $with: a column to read besides,
// by which _pg_cart_item_forms_keep() deals out the rows of many. Pure but
// for pg_schema_has().
function _pg_cart_item_form_sql($what, $ids, $with = '')
{
    $ids = implode(',', array_map('intval', $ids));
    if ($what === 'fields') {
        // `rows` and `cols` are MySQL reserved words → must be backticked.
        // We alias them to underscore-suffixed names for cleaner PHP access.
        return "SELECT id, label, type, required, default_value, `rows` AS rows_, `cols` AS cols_,
                size, maxlength, multiple, information, wysiwyg, contact_field, " . (pg_schema_has('form_fields', 'rules') ? 'rules' : 'NULL AS rules') . $with . "
             FROM form_fields
             WHERE (product_id IN ($ids)) AND (form_type = 'product')
             ORDER BY sort_order ASC, id ASC";
    }
    if ($what === 'answers') {
        return "SELECT form_data.form_field_id, form_data.data, form_data.type AS data_type, form_data.quantity_number,
                form_data.file_id, files.size AS file_size" . $with . "
             FROM form_data
             LEFT JOIN files ON (files.id = form_data.file_id) AND (form_data.file_id > 0)
             WHERE form_data.order_item_id IN ($ids)
             ORDER BY form_data.quantity_number ASC, form_data.id ASC";
    }
    // The visible text of an option is its `label`.
    return "SELECT form_field_id, label, value
             FROM form_field_options
             WHERE form_field_id IN ($ids)
             ORDER BY sort_order ASC, id ASC";
}

// The ids of the fields among $fields whose choices are read. Pure.
function _pg_cart_item_form_choice_ids($fields)
{
    $ids = array();
    foreach ($fields as $f) {
        if (in_array($f['type'], array('pick list', 'radio button', 'check box'), true)) {
            $ids[] = (int)$f['id'];
        }
    }
    return $ids;
}

// Reads the product forms of all lines at once, so that _pg_cart_item_form()
// asks nothing for them while the page is drawn (pg_db_keeping()). $items:
// the lines, with item_id and product_id; $form: their column of the product's
// `form`.
function _pg_cart_item_forms_keep($items, $form = 'form')
{
    $products = array();
    $lines = array();
    foreach ((array)$items as $it) {
        if (!empty($it[$form]) && ((int)$it['product_id'] > 0) && ((int)$it['item_id'] > 0)) {
            $products[(int)$it['product_id']] = array();
            $lines[(int)$it['item_id']] = array();
        }
        // The forms of a set's parts, on a page that asks them.
        foreach ($it['part_forms'] ?? array() as $part => $asked) {
            $products[(int)$part] = array();
            $lines[(int)$it['item_id']] = array();
        }
    }
    if (((count($lines) < 2) && (count($products) < 2)) || !pg_db_is_keeping()) return;
    $deal = function ($rows, $column, &$groups) {
        foreach ($rows as $row) {
            $id = (int)$row[$column];
            unset($row[$column]);
            $groups[$id][] = $row;
        }
    };
    $deal(db_items(_pg_cart_item_form_sql('fields', array_keys($products), ', product_id')), 'product_id', $products);
    $deal(db_items(_pg_cart_item_form_sql('answers', array_keys($lines), ', form_data.order_item_id')), 'order_item_id', $lines);
    foreach ($lines as $id => $rows) {
        pg_db_keep('db_items', _pg_cart_item_form_sql('answers', array($id)), $rows);
    }
    $choices = array();
    foreach ($products as $id => $fields) {
        pg_db_keep('db_items', _pg_cart_item_form_sql('fields', array($id)), $fields);
        $choices[$id] = _pg_cart_item_form_choice_ids($fields);
    }
    $ids = array_values(array_unique(array_merge(array(), ...array_values($choices))));
    if (!$ids) return;
    $options = db_items(_pg_cart_item_form_sql('options', $ids));
    foreach (array_filter($choices) as $field_ids) {
        pg_db_keep('db_items', _pg_cart_item_form_sql('options', $field_ids), array_values(array_filter($options, function ($row) use ($field_ids) {
            return in_array((int)$row['form_field_id'], $field_ids, true);
        })));
    }
}

// The product form of a cart line as blocks of fields with the values its
// controls show (_pg_cart_item_form_blocks()), read for the line
// $order_item_id of product $product_id; empty when the product has no
// form fields. The arguments are _pg_render_cart_item_form_data()'s.
function _pg_cart_item_form($order_item_id, $product_id, $quantity, $product_name, $form_qty_type, $legend = '')
{
    if ($order_item_id <= 0 || $product_id <= 0) return array();
    $fields = db_items(_pg_cart_item_form_sql('fields', array($product_id)));
    if (!$fields) return array();

    // Pre-load existing form_data so we can pre-fill INPUT values on render;
    // an upload's answer brings its file's size.
    $existing = db_items(_pg_cart_item_form_sql('answers', array($order_item_id)));

    // Pre-load options for pick-list / radio / checkbox fields.
    // Single batched query, then index by field_id.
    $field_ids = _pg_cart_item_form_choice_ids($fields);
    $options_by_field = array();
    if ($field_ids) {
        $opt_rows = db_items(_pg_cart_item_form_sql('options', $field_ids));
        if (is_array($opt_rows)) {
            foreach ($opt_rows as $opt) {
                $options_by_field[(int)$opt['form_field_id']][] = array(
                    'name'  => (string)$opt['label'],
                    'value' => (string)$opt['value'],
                );
            }
        }
    }

    // Legend text comes from the DATA: the admin-set form name (products.
    // form_name), falling back to the product name. Callers used to print
    // their own heading above this block with an invented label and a
    // decorative icon — invented copy the operator can't edit, so it's gone.
    return _pg_cart_item_form_blocks($order_item_id, $fields, is_array($existing) ? $existing : array(), $options_by_field,
        $quantity, $form_qty_type, ($legend !== '') ? $legend : $product_name);
}

// The blocks of a cart line's product form: one per unit for 'One Form per
// Quantity', else one. $fields: the product's form_fields rows in their
// order (id, label, type, required, default_value, rows_, cols_, maxlength,
// multiple, information); $existing: the line's form_data rows
// (form_field_id, data, quantity_number); $options_by_field: field id =>
// its options (name, value); $legend: the form's name or the product's.
// A block: number, count, legend, has_legend (a name or more than one
// block), fields. A field: kind (info, input, textarea, select, choice,
// file), label, info, required, name and id as cart_action.php reads them,
// type (an input's, a choice's radio or checkbox), value as its control
// takes it (a stored date in the control's shape), maxlength, rows, cols,
// multiple, options (label, value, selected, id, name), control_required
// (required, but not for an upload whose file is kept), error (the save's
// message, _pg_cart_item_form_mark_errors()) and an upload's kept file:
// file (its name), file_size, file_url, file_image_url (an image's preview),
// file_remove (the name of its Remove check). A stored answer without a
// file_id keeps no file. Pure: the cart's part and the old block read it.
function _pg_cart_item_form_blocks($order_item_id, $fields, $existing, $options_by_field, $quantity, $form_qty_type, $legend)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_box.php');
    $order_item_id = (int)$order_item_id;
    $by_q = array();
    $given = array();   // every stored value: a field with several choices has a row for each
    foreach ((array)$existing as $r) {
        $by_q[max(1, (int)$r['quantity_number'])][(int)$r['form_field_id']] = $r;
        $given[max(1, (int)$r['quantity_number'])][(int)$r['form_field_id']][] = (string)$r['data'];
    }
    $is_per_qty = ($form_qty_type === 'One Form per Quantity');
    $count      = $is_per_qty ? max(1, (int)$quantity) : 1;
    $legend     = (string)$legend;
    $kinds      = array('text area' => 'textarea', 'pick list' => 'select', 'radio button' => 'choice',
                        'check box' => 'choice', 'file upload' => 'file', 'information' => 'info');
    $input_types = array('date' => 'date', 'date and time' => 'datetime-local', 'time' => 'time', 'email address' => 'email');

    $blocks = array();
    for ($q = 1; $q <= $count; $q++) {
        $val_map = isset($by_q[$q]) ? $by_q[$q] : array();
        $out = array();
        foreach ((array)$fields as $f) {
            $fid  = (int)$f['id'];
            $type = (string)$f['type'];
            $kind = isset($kinds[$type]) ? $kinds[$type] : 'input';
            $row  = isset($val_map[$fid]) ? $val_map[$fid] : null;
            $val  = $row ? (string)$row['data'] : (string)$f['default_value'];
            // Stored date/time fields use a unix timestamp. Convert for the
            // matching <input> shape (date / datetime-local / time).
            $val_for_input = $val;
            if ($val !== '' && is_numeric($val)) {
                if ($type === 'date')               $val_for_input = date('Y-m-d', (int)$val);
                elseif ($type === 'date and time')  $val_for_input = date('Y-m-d\TH:i', (int)$val);
                elseif ($type === 'time')           $val_for_input = date('H:i', (int)$val);
            }
            $multiple = ($kind === 'select' && !empty($f['multiple']));
            $name = 'order_item_' . $order_item_id . '_quantity_number_' . $q . '_form_field_' . $fid;
            $id   = 'pgCif_' . $order_item_id . '_q' . $q . '_f' . $fid;
            $kept = ($kind === 'file' && $row) ? pg_pfu_kept_file($row, defined('PATH') ? PATH : '/') : array();
            $required = !empty($f['required']) && $kind !== 'info';
            $takes = ($kind === 'file') ? pg_file_box_for_rule($f['rules'] ?? null) : array();
            $field = array(
                'kind'      => $kind,
                'label'     => (string)$f['label'],
                'info'      => ($kind === 'info') ? (string)$f['information'] : '',
                'required'  => $required,
                // A kept file answers a required upload: the browser does not
                // ask for another.
                'control_required' => $required && !$kept,
                'name'      => $name . (($multiple || $type === 'check box') ? '[]' : ''),
                'id'        => $id,
                'type'      => ($kind === 'choice') ? (($type === 'check box') ? 'checkbox' : 'radio')
                               : (isset($input_types[$type]) ? $input_types[$type] : (($kind === 'file') ? 'file' : 'text')),
                'value'     => ($kind === 'file') ? '' : $val_for_input,
                // A text area, an e-mail address and a text box take a maximum
            // length; a date, a time, a choice and an upload do not.
            'maxlength' => ($kind === 'textarea' || $kind === 'input' && ($type === 'email address' || !isset($input_types[$type])))
                               ? max(0, (int)$f['maxlength']) : 0,
                'rows'      => ($kind === 'textarea') ? max(1, (int)$f['rows_']) : 0,
                'cols'      => ($kind === 'textarea') ? max(1, (int)$f['cols_']) : 0,
                'multiple'  => $multiple,
                'options'   => array(),
                // The types the field takes: an iPhone turns a HEIC photo into
                // a JPEG for a box that asks for one.
                'accept'    => ($kind === 'file') ? pg_pfu_accept_attribute(pg_pfu_rule_clean($f['rules'] ?? null)) : '',
                // The line beside the box and what the browser checks a chosen file by.
                'file_takes' => $takes ? pg_file_box_line($takes) : '',
                'file_box'   => $takes ? pg_file_box_data($takes) : '',
                'file'      => $kept ? $kept['name'] : '',
                'file_size' => $kept ? $kept['size'] : '',
                'file_url'  => $kept ? $kept['url'] : '',
                'file_image_url' => $kept ? $kept['image_url'] : '',
                'file_remove' => $kept ? pg_pfu_remove_name($name) : '',
                'error'     => '',
            );
            if ($kind === 'select' || $kind === 'choice') {
                $options = isset($options_by_field[$fid]) ? $options_by_field[$fid] : array();
                $chosen  = pg_product_form_chosen($row ? $given[$q][$fid] : array($val), array_column($options, 'value'), $multiple || $type === 'check box');
                foreach ($options as $i => $opt) {
                    $ov = (string)$opt['value'];
                    $field['options'][] = array(
                        'label'    => (string)$opt['name'],
                        'value'    => $ov,
                        'selected' => isset($chosen[$ov]),
                        'id'       => $id . '_' . $i,
                    );
                }
            }
            $out[] = $field;
        }
        $blocks[] = array('number' => $q, 'count' => $count, 'legend' => $legend,
                          'has_legend' => ($legend !== '' || $count > 1), 'fields' => $out);
    }
    return $blocks;
}

// The cart line $order_item_id's product form ($blocks,
// _pg_cart_item_form_blocks()) as the block the cart printed before its
// form became a designable part: each control in the cart form $cart_form_id
// (HTML5 form="…", so it submits with the quantity update wherever it sits).
// Empty for no blocks.
function _pg_render_cart_item_form_html($order_item_id, $blocks, $cart_form_id = '')
{
    if (!$blocks) return '';
    $form_attr = $cart_form_id !== '' ? ' form="' . h($cart_form_id) . '"' : '';
    $out = '<div class="pg-cart-item-form mt-3" data-pg-cart-item-form="' . (int)$order_item_id . '">';
    foreach ($blocks as $b) {
        $out .= '<fieldset class="pg-cart-item-form-block border rounded p-3 mt-2">';
        if ($b['has_legend']) {
            // `float-none w-auto px-2` is the Bootstrap 5 recipe for a legend
            // that sits ON the fieldset border instead of stretching full width.
            $out .= '<legend class="float-none w-auto px-2 fs-6 fw-semibold">'
                  . h($b['legend'])
                  . ($b['count'] > 1 ? ' (' . $b['number'] . ' / ' . $b['count'] . ')' : '')
                  . '</legend>';
        }

        foreach ($b['fields'] as $f) {
            $kind = $f['kind'];
            // 'information' renders only the label / info HTML — no input.
            if ($kind === 'info') {
                if ($f['label'] !== '' || $f['info'] !== '') {
                    $out .= '<div class="mb-3 small">';
                    if ($f['label'] !== '') $out .= '<div class="fw-semibold">' . h($f['label']) . '</div>';
                    if ($f['info'] !== '')  $out .= '<div class="text-muted">' . $f['info'] . '</div>';
                    $out .= '</div>';
                }
                continue;
            }
            $req      = $f['required'] ? ' <span class="text-danger">*</span>' : '';
            $req_attr = !empty($f['control_required']) ? ' required' : '';
            $maxl     = $f['maxlength'] > 0 ? ' maxlength="' . (int)$f['maxlength'] . '"' : '';

            $out .= '<div class="mb-3">';
            $out .= '<label for="' . h($f['id']) . '" class="form-label">' . h($f['label']) . $req . '</label>';

            if ($kind === 'textarea') {
                $out .= '<textarea name="' . h($f['name']) . '" id="' . h($f['id']) . '"'
                      . ' class="form-control"'
                      . ' rows="' . (int)$f['rows'] . '"'
                      . ' cols="' . (int)$f['cols'] . '"'
                      . $maxl . $form_attr . $req_attr
                      . '>' . h($f['value']) . '</textarea>';
            } elseif ($kind === 'select') {
                $out .= '<select name="' . h($f['name']) . '" id="' . h($f['id']) . '"'
                      . ' class="form-select"' . ($f['multiple'] ? ' multiple' : '') . $form_attr . $req_attr . '>'
                      . _pg_cart_item_form_options_html($f) . '</select>';
            } elseif ($kind === 'choice') {
                // A check box group is never required as a whole.
                $out .= '<div>';
                foreach ($f['options'] as $opt) {
                    $out .= '<div class="form-check">'
                          . '<input class="form-check-input" type="' . $f['type'] . '"'
                          . ' name="' . h($f['name']) . '" id="' . h($opt['id']) . '"'
                          . ' value="' . h($opt['value']) . '"'
                          . $form_attr . ($f['type'] === 'radio' ? $req_attr : '') . ($opt['selected'] ? ' checked' : '') . '>'
                          . '<label class="form-check-label" for="' . h($opt['id']) . '">' . h($opt['label']) . '</label>'
                          . '</div>';
                }
                $out .= '</div>';
            } elseif ($kind === 'file') {
                $out .= '<input type="file" name="' . h($f['name']) . '" id="' . h($f['id']) . '"'
                      . ' class="form-control"' . ((($f['accept'] ?? '') !== '') ? ' accept="' . h($f['accept']) . '"' : '')
                      . ((($f['file_box'] ?? '') !== '') ? ' data-pg-file-box="' . h($f['file_box']) . '"' : '')
                      . ((($f['file_takes'] ?? '') !== '') ? ' aria-describedby="' . h($f['id']) . '-takes"' : '')
                      . $form_attr . $req_attr . '>'
                      . ((($f['file_takes'] ?? '') !== '') ? '<div id="' . h($f['id']) . '-takes" class="form-text pg-file-box-line">' . h($f['file_takes']) . '</div>' : '');
            } else {
                $out .= '<input type="' . $f['type'] . '" name="' . h($f['name']) . '" id="' . h($f['id']) . '"'
                      . ' class="form-control" value="' . h($f['value']) . '"'
                      . $maxl . $form_attr . $req_attr . '>';
            }

            if (($f['error'] ?? '') !== '') {
                $out .= '<div class="invalid-feedback d-block">' . h($f['error']) . '</div>';
            }

            if ($kind === 'file' && $f['file'] !== '') {
                $out .= _pg_cart_item_kept_file_html($f, $form_attr);
            }

            $out .= '</div>';
        }
        $out .= '</fieldset>';   // opened as <fieldset> above (border + legend)
    }
    $out .= '</div>';
    return $out;
}

// The kept file of the upload field $f (_pg_cart_item_form_blocks()) under
// its control, as the cart's part draws it: an image's preview, the file's
// name as a link and its size, the way to replace it, and a Remove check in
// the cart form ($form_attr).
function _pg_cart_item_kept_file_html($f, $form_attr)
{
    $remove_id = $f['id'] . '_remove';
    return '<div class="form-text small pg-cart-item-file">'
         . ($f['file_image_url'] !== ''
             ? '<img class="pg-cart-item-file-preview d-block rounded border mb-1" src="' . h($f['file_image_url']) . '" alt="' . h($f['file']) . '">'
             : '')
         . '<span>' . h(lang('Current file:')) . '</span> '
         . '<a href="' . h($f['file_url']) . '" target="_blank" rel="noopener">' . h($f['file']) . '</a>'
         . ($f['file_size'] !== '' ? ' <span class="text-muted">' . h($f['file_size']) . '</span>' : '')
         . ' <span>' . h(lang('Choose another file to replace it.')) . '</span>'
         . '<div class="form-check">'
         .   '<input class="form-check-input" type="checkbox" name="' . h($f['file_remove']) . '" id="' . h($remove_id) . '" value="1"' . $form_attr . '>'
         .   '<label class="form-check-label" for="' . h($remove_id) . '">' . h(lang('Remove')) . '</label>'
         . '</div>'
         . '</div>';
}

// The cart form's blocks ($blocks, _pg_cart_item_form_blocks()) with each
// field's message from the last save: $errors, the control's name =>
// its message as text.
function _pg_cart_item_form_mark_errors($blocks, $errors)
{
    foreach ($blocks as &$b) {
        foreach ($b['fields'] as &$f) {
            $name = preg_replace('/\[\]$/', '', $f['name']);
            if (isset($errors[$name]) && (string)$errors[$name] !== '') $f['error'] = (string)$errors[$name];
        }
        unset($f);
    }
    unset($b);
    return $blocks;
}

/**
 * The price a product detail page shows for ^^__price_formatted^^ and
 * ^^__price_range^^: the strike-through block while an offer lowers it
 * (_pg_format_price_with_discount()), else the amount. The variant
 * chooser's payload carries the same per variant, so a picked variant
 * shows what its own page shows. The figures are the ones to print
 * (pg_product_price_shown()): a market's are in its currency.
 *
 * @param int    $original_cents  Sticker price in cents.
 * @param int    $effective_cents Price after offers in cents.
 * @param string $currency_symbol Currency symbol as stored (may be an entity).
 * @return string                 Inline HTML.
 */
function _civ_price_shown($original_cents, $effective_cents, $currency_symbol)
{
    if ((int)$effective_cents < (int)$original_cents) {
        return pg_shown_price_block($original_cents, $effective_cents, $currency_symbol);
    }
    return pg_shown_money((int)$effective_cents, $currency_symbol);
}

/**
 * The picker's "No Thanks" options. A product of the set without an option
 * of an attribute stands for that attribute's no-value option, and the
 * option is offered only where such a product exists, as the classic
 * product page does. Without it the product matched no selection and could
 * not be picked.
 *
 * @param array $vproducts [pid => ['attrs' => [attr_id => option_id], …]]
 * @param array $vattrs    [attr_id => ['label' => …, 'options' => [oid => label]]]
 * @param array $no_value  [attr_id => ['id' => option id, 'label' => …]]
 * @return array array($vproducts, $vattrs)
 */
function _civ_variant_no_value_fill($vproducts, $vattrs, $no_value)
{
    foreach ($vattrs as $aid => $adef) {
        if (!isset($no_value[$aid])) continue;
        $nv_id = (int)$no_value[$aid]['id'];
        $lacking = false;
        foreach ($vproducts as $pid => $vp) {
            if (!isset($vp['attrs'][$aid])) {
                $vproducts[$pid]['attrs'][$aid] = $nv_id;
                $lacking = true;
            }
        }
        if ($lacking && !isset($vattrs[$aid]['options'][$nv_id])) {
            $vattrs[$aid]['options'][$nv_id] = (string)$no_value[$aid]['label'];
        }
    }
    return array($vproducts, $vattrs);
}

/**
 * The variant picker's attributes in the set's own order
 * (product_groups_attributes_xref.sort_order) and each attribute's options
 * in their own order (product_attribute_options.sort_order), ties by id, as
 * the classic product page lists them. An attribute the set does not list
 * comes last. The rows are read product by product, so without this the
 * picker followed the attribute ids and the order the products named their
 * options in.
 *
 * @param array $vattrs         [attr_id => ['label' => …, 'options' => [oid => label]]]
 * @param array $attribute_sort [attr_id => sort_order] of the set
 * @param array $option_sort    [option_id => sort_order]
 * @return array $vattrs reordered, keys kept
 */
function _civ_variant_attr_order($vattrs, $attribute_sort, $option_sort)
{
    $attribute_key = function ($aid) use ($attribute_sort) {
        return isset($attribute_sort[$aid]) ? array(0, (int)$attribute_sort[$aid], (int)$aid) : array(1, 0, (int)$aid);
    };

    uksort($vattrs, function ($a, $b) use ($attribute_key) {
        $ka = $attribute_key($a);
        $kb = $attribute_key($b);
        return ($ka < $kb) ? -1 : (($ka > $kb) ? 1 : 0);
    });

    foreach ($vattrs as $aid => $adef) {
        if (empty($adef['options']) || !is_array($adef['options'])) continue;
        $options = $adef['options'];
        uksort($options, function ($a, $b) use ($option_sort) {
            $ka = array(isset($option_sort[$a]) ? (int)$option_sort[$a] : 0, (int)$a);
            $kb = array(isset($option_sort[$b]) ? (int)$option_sort[$b] : 0, (int)$b);
            return ($ka < $kb) ? -1 : (($ka > $kb) ? 1 : 0);
        });
        $vattrs[$aid]['options'] = $options;
    }

    return $vattrs;
}

/**
 * Expand `<!--pg-variant-attr:base64(cfg)-->` markers in $html by cloning
 * the configured template once per shared attribute in $vattrs.
 *
 * Designer drops ONE `variant_attr` content node where they want the
 * variant chooser to appear. At render time, this helper finds every
 * marker in the rendered HTML and REPLACES it with the actual selector
 * UI — one copy per attribute. So a product with both "Renk" + "Beden"
 * gets two select/radio/btn-group blocks, each pre-wired to the variant
 * chooser JS via `.pg-civ-variant-attr` + `data-pg-civ-attr="<id>"`.
 *
 * Render styles supported (cfg.renderStyle):
 *   • select        — native <select>
 *   • radio         — vertical radio list
 *   • checkbox      — horizontal pill row (single-pick)
 *   • button_group  — Bootstrap btn-group radio toggle
 *   • button_list   — vertical stack of full-width btn-outline rows
 *
 * cfg.labelClass / controlClass / itemClass let the designer tune the
 * Bootstrap classes on each piece without touching backend code.
 *
 * The attribute's label names its control: `for` the list, aria-labelledby
 * on the radio group of the other styles. Later copies of a template placed
 * more than once end their ids and names in _2, _3 and so on, so each copy
 * is a radio group of its own; the variant script keeps them alike.
 *
 * The list, or the radios where the list beside them is hidden, are posted
 * as attribute_<id> (attribute_<id>_2, … from a later copy), so the choice
 * reaches the cart without scripts (pg_catalog_designed_options_product()).
 *
 * A marker of the list style, which is what a node says until its designer
 * picks another, draws an attribute of $looks by its kind: a radio group of
 * dots, small pictures or buttons, the chosen option's name beside the title.
 *
 * @param string $html       The rendered HTML containing markers.
 * @param array  $vattrs     [attr_id => ['label'=>..., 'options'=>[oid=>label, …]]]
 * @param array  $defaults   Selected option per attr — [attr_id => option_id]
 * @param array  $looks      pg_product_attribute_looks(); none for attributes that are lists
 * @return string            $html with all markers expanded.
 */
function _civ_expand_variant_attr_markers($html, $vattrs, $defaults = array(), $looks = array())
{
    if ($html === '' || empty($vattrs)) {
        // No attributes (or no markers) — strip any markers so they don't
        // leak as HTML comments to the visitor.
        return preg_replace('/<!--pg-variant-attr:[A-Za-z0-9+\/=]+-->/', '', $html);
    }
    if (!is_array($defaults)) $defaults = array();
    $copy = 0;

    return preg_replace_callback(
        '/<!--pg-variant-attr:([A-Za-z0-9+\/=]+)-->/',
        function ($m) use ($vattrs, $defaults, $looks, &$copy) {
            $copy++;
            $cfg = json_decode(base64_decode($m[1]), true);
            if (!is_array($cfg)) $cfg = array();
            $style    = isset($cfg['renderStyle']) ? $cfg['renderStyle'] : 'select';
            // The checkbox style was removed — variant attributes are
            // single-select. Legacy records still carrying 'checkbox'
            // automatically fall back to 'radio'.
            if ($style === 'checkbox') $style = 'radio';
            if (!in_array($style, array('select','radio','button_group','button_list'), true)) $style = 'select';
            $lblCls   = isset($cfg['labelClass'])   ? (string)$cfg['labelClass']   : 'form-label fw-semibold';
            $ctlCls   = isset($cfg['controlClass']) ? (string)$cfg['controlClass'] : '';
            $itmCls   = isset($cfg['itemClass'])    ? (string)$cfg['itemClass']    : '';
            $rootCls  = isset($cfg['cssClass'])     ? (string)$cfg['cssClass']     : 'mb-3';
            $rootCss  = isset($cfg['style'])        ? (string)$cfg['style']        : '';

            $out = '';
            foreach ($vattrs as $aid => $adef) {
                $aid_int  = (int)$aid;
                $sel_oid  = isset($defaults[$aid]) ? (int)$defaults[$aid] : 0;
                $label    = isset($adef['label']) ? (string)$adef['label'] : '';
                $options  = isset($adef['options']) && is_array($adef['options']) ? $adef['options'] : array();
                $id_base    = 'pg_civ_attr_' . $aid_int;
                $copy_end   = ($copy > 1) ? '_' . $copy : '';
                $label_id   = $id_base . '_label' . $copy_end;
                // Not pg_civ_attr_4_2: the first copy's radio of option 2.
                $list_id    = $id_base . ($copy > 1 ? '_list' . $copy_end : '');
                $post_name  = 'attribute_' . $aid_int . $copy_end;

                $out .= '<div class="pg-civ-variant-attr-wrap ' . h($rootCls) . '" data-pg-civ-attr-wrap="' . $aid_int . '"'
                      . ($rootCss !== '' ? ' style="' . h($rootCss) . '"' : '') . '>';

                if (($style === 'select') && isset($looks[$aid_int])) {
                    $out .= _civ_variant_attr_by_kind($aid_int, $label, $options, $sel_oid, $looks[$aid_int], $copy_end, array($lblCls, $ctlCls, $itmCls)) . '</div>';
                    continue;
                }

                $out .= '<label class="' . h($lblCls) . '" '
                      . ($style === 'select' ? 'for="' . $list_id . '"' : 'id="' . $label_id . '"')
                      . '>' . h($label) . '</label>';

                switch ($style) {
                    case 'radio':
                        $out .= '<div class="' . h($ctlCls) . '" role="radiogroup" aria-labelledby="' . $label_id . '" data-pg-civ-attr-control="' . $aid_int . '">';
                        // Hidden mirror <select> so the existing JS hook
                        // (.pg-civ-variant-attr) keeps working unchanged
                        // — the visible radios update its value on change.
                        // It has no name: only the radios are posted.
                        $out .= '<select class="pg-civ-variant-attr d-none" data-pg-civ-attr="' . $aid_int . '">';
                        $out .= '<option value="">' . h(lang('Select...')) . '</option>';
                        foreach ($options as $oid => $olbl) {
                            $sel = ((int)$oid === $sel_oid) ? ' selected' : '';
                            $out .= '<option value="' . (int)$oid . '"' . $sel . '>' . h((string)$olbl) . '</option>';
                        }
                        $out .= '</select>';
                        // Visible radios.
                        foreach ($options as $oid => $olbl) {
                            $rid = $id_base . '_' . (int)$oid . $copy_end;
                            $chk = ((int)$oid === $sel_oid) ? ' checked' : '';
                            $out .= '<div class="form-check ' . h($itmCls) . '">'
                                  . '<input class="form-check-input pg-civ-variant-attr-radio" type="radio"'
                                  . ' name="' . $post_name . '"'
                                  . ' id="' . h($rid) . '"'
                                  . ' value="' . (int)$oid . '"'
                                  . ' data-pg-civ-attr-mirror="' . $aid_int . '"'
                                  . $chk . '>'
                                  . '<label class="form-check-label" for="' . h($rid) . '">' . h((string)$olbl) . '</label>'
                                  . '</div>';
                        }
                        $out .= '</div>';
                        break;

                    case 'button_group':
                    case 'button_list':
                        $is_vertical = ($style === 'button_list');
                        // Options wider than the row go on to the next one, and
                        // a word wider than the screen breaks.
                        $grp_cls = $is_vertical ? 'btn-group-vertical w-100' : 'btn-group flex-wrap';
                        $out .= '<select class="pg-civ-variant-attr d-none" data-pg-civ-attr="' . $aid_int . '">';
                        $out .= '<option value="">' . h(lang('Select...')) . '</option>';
                        foreach ($options as $oid => $olbl) {
                            $sel = ((int)$oid === $sel_oid) ? ' selected' : '';
                            $out .= '<option value="' . (int)$oid . '"' . $sel . '>' . h((string)$olbl) . '</option>';
                        }
                        $out .= '</select>';
                        $out .= '<div class="' . $grp_cls . ' ' . h($ctlCls) . '" role="radiogroup" aria-labelledby="' . $label_id . '" data-pg-civ-attr-control="' . $aid_int . '">';
                        foreach ($options as $oid => $olbl) {
                            $rid    = $id_base . '_' . (int)$oid . $copy_end;
                            $chk    = ((int)$oid === $sel_oid) ? ' checked' : '';
                            $active = ((int)$oid === $sel_oid) ? ' active' : '';
                            $out .= '<input type="radio" class="btn-check pg-civ-variant-attr-radio"'
                                  . ' name="' . $post_name . '"'
                                  . ' id="' . h($rid) . '"'
                                  . ' value="' . (int)$oid . '"'
                                  . ' data-pg-civ-attr-mirror="' . $aid_int . '"'
                                  . ' autocomplete="off"' . $chk . '>'
                                  . '<label class="btn btn-outline-primary text-break' . $active . ' ' . h($itmCls) . '" for="' . h($rid) . '">'
                                  . h((string)$olbl) . '</label>';
                        }
                        $out .= '</div>';
                        break;

                    // 'checkbox' case removed — variant attributes are
                    // single-select by definition (a "Renk" can't be both
                    // Mavi AND Kırmızı simultaneously). Legacy 'checkbox'
                    // records fall back to 'radio' above.


                    case 'select':
                    default:
                        $out .= '<select class="form-select pg-civ-variant-attr ' . h($ctlCls) . '" name="' . $post_name . '" id="' . $list_id . '" data-pg-civ-attr="' . $aid_int . '">';
                        $out .= '<option value="">' . h(lang('Select...')) . '</option>';
                        foreach ($options as $oid => $olbl) {
                            $sel = ((int)$oid === $sel_oid) ? ' selected' : '';
                            $out .= '<option value="' . (int)$oid . '"' . $sel . '>' . h((string)$olbl) . '</option>';
                        }
                        $out .= '</select>';
                        break;
                }

                $out .= '</div>';
            }
            return $out;
        },
        $html
    );
}

/**
 * One attribute of a Variant Attribute node drawn by its kind: its title, the
 * chosen option's name beside it, and the options as a radio group. The
 * hidden list and the radios are those of the other styles, for the variant
 * script and for a page without scripts.
 *
 * @param int    $aid      attribute id
 * @param string $title
 * @param array  $options  option id => label
 * @param int    $picked   the chosen option, 0 for none
 * @param array  $look     the attribute's of pg_product_attribute_looks()
 * @param string $copy_end '' or _2, _3 … for a later copy of the template
 * @param array  $classes  the node's label, control and option classes
 * @return string HTML
 */
function _civ_variant_attr_by_kind($aid, $title, $options, $picked, $look, $copy_end, $classes)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_choice.php');

    $id_base  = 'pg_civ_attr_' . $aid;
    $label_id = $id_base . '_label' . $copy_end;
    // The copy of the template read out when the choice changes is the first.
    $chosen = '<span class="pg-attr-chosen' . (preg_match('/[:：]\s*$/u', $title) ? '' : ' pg-attr-colon') . '" data-pg-civ-attr-chosen="' . $aid . '"'
        . (($copy_end === '') ? ' aria-live="polite"' : '') . '>' . h(isset($options[$picked]) ? (string)$options[$picked] : '') . '</span>';
    $mirror = '<select class="pg-civ-variant-attr d-none" data-pg-civ-attr="' . $aid . '"><option value="">' . h(lang('Select...')) . '</option>';
    $items  = '';

    foreach ($options as $oid => $label) {
        $oid = (int)$oid;
        $row = array('label' => (string)$label) + (isset($look['options'][$oid]) ? $look['options'][$oid] : array());
        $rid = $id_base . '_' . $oid . $copy_end;
        $mirror .= '<option value="' . $oid . '"' . (($oid === $picked) ? ' selected' : '') . '>' . h((string)$label) . '</option>';
        $items  .= '<input class="pg-attr-input pg-civ-variant-attr-radio" type="radio" name="attribute_' . $aid . $copy_end . '" id="' . h($rid) . '"'
            . ' value="' . $oid . '" data-pg-civ-attr-mirror="' . $aid . '" autocomplete="off"' . (($oid === $picked) ? ' checked' : '') . '>'
            . pg_product_attribute_option_label($look['kind'], $row, $rid, $classes[2], defined('OUTPUT_PATH') ? OUTPUT_PATH : '/');
    }

    return '<label class="' . h($classes[0]) . '" id="' . $label_id . '">' . h($title) . '</label>' . $chosen . $mirror . '</select>'
        . '<div class="' . h(trim('pg-attr-options ' . $classes[1])) . '" role="radiogroup" aria-labelledby="' . $label_id . '" data-pg-civ-attr-control="' . $aid . '">' . $items . '</div>';
}

/**
 * Compute cross-sell item list for a product. Two-tier strategy:
 *   • Tier 1: order-history-based via legacy get_cross_sell_items()
 *   • Tier 2: same-product-group siblings (fallback for fresh sites OR
 *              for products with no order history yet)
 *
 * Returns a normalized array of items shaped like:
 *   [['id'=>…, 'name'=>…, 'short_description'=>…, 'image_name'=>…,
 *     'image_url'=>…, 'url'=>…, 'price'=>'199.95',
 *     'original_price'=>'199.95', 'has_discount'=>0|1], …]
 *
 * The same shape feeds the product.related list (the cross-sell part's
 * cards) and the `get_cross_sell_for_product` API action.
 *
 * @param int $product_id        Source product (the product being viewed).
 * @param int $catalog_detail_pid Page id used for per-card detail URLs.
 * @param int $count             Max number of items.
 * @param bool $with_references  Read the price before the discount of
 *                               the cards here (false: the caller reads
 *                               them with _civ_xsell_with_references()).
 * @return array                 Normalized items list (possibly empty).
 */
function _civ_get_cross_sell_items($product_id, $catalog_detail_pid, $count = 4, $with_references = true)
{
    $items = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
    if ($product_id <= 0 || pg_catalog_product_closed($product_id)) return $items;

    if (!function_exists('get_cross_sell_items')) {
        $cs_path = PG_FUNCTIONS_DIR . '/get_cross_sell_items.php';
        if (file_exists($cs_path)) require_once($cs_path);
    }
    $base_path = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';

    // Resolve detail page URL prefix (used by both tiers when present).
    $url_prefix = '';
    if ($catalog_detail_pid > 0) {
        $dp_name = db_value(
            "SELECT page_name FROM page WHERE page_id = '" . (int)$catalog_detail_pid . "' LIMIT 1"
        );
        if ($dp_name) $url_prefix = $base_path . encode_url_path($dp_name) . '/';
    }

    // Discount lookup — applied per item.
    $disc_prices = pg_page_offer_prices();

    // The products already in the visitor's cart are not offered again.
    $in_cart = _civ_xsell_cart_products();

    // ── Tier 1: order-history-based ─────────────────────────────────────
    if (function_exists('get_cross_sell_items')) {
        $request = array(
            'products'        => array(array('id' => $product_id)),
            'number_of_items' => $count + count($in_cart),
            'days'            => 365,
            'discounted'      => true,
        );
        if ($catalog_detail_pid > 0) {
            $request['catalog_detail_page'] = array('id' => $catalog_detail_pid);
        }
        $resp = @get_cross_sell_items($request);
        if (is_array($resp) && !empty($resp['items']) && $resp['status'] === 'success') {
            foreach (_civ_xsell_drop_in_cart($resp['items'], $in_cart, $count) as $it) {
                $items[] = _civ_normalize_xsell_item($it, $url_prefix, $disc_prices);
            }
        }
    }

    // ── Tier 2: same-group siblings ─────────────────────────────────────
    if (empty($items)) {
        // Read again without the closed ones, so that others take their place.
        for ($left_out = $in_cart, $try = 0; $try < 5; $try++) {
            $rows = db_items(_civ_xsell_sibling_sql($product_id, $count, $left_out));
            $closed = is_array($rows) ? pg_catalog_closed_products(array_column($rows, 'id')) : array();
            if (!$closed) break;
            $left_out += $closed;
            $rows = pg_catalog_open_items($rows);
        }
        if (is_array($rows)) {
            $rows = pg_shop_rows_pictures($rows);
            pg_market_prices_read($rows);
            foreach ($rows as $row) {
                $items[] = _civ_normalize_xsell_item(array(
                    'id'                => (int)$row['id'],
                    'name'              => (string)$row['name'],
                    'short_description' => (string)$row['short_description'],
                    'address_name'      => (string)$row['address_name'],
                    'image_name'        => (string)$row['image_name'],
                    'price_cents'       => (int)$row['price'],  // raw cents from DB
                ), $url_prefix, $disc_prices);
            }
        }
    }
    // The price before the discount, read for every card at once; a
    // caller drawing several products' cards reads them together instead.
    if ($with_references && $items) {
        $items = _civ_xsell_with_references($items, pg_price_reference_page(_civ_xsell_reference_items($items)),
            defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '$');
    }
    return $items;
}

// The query of the cross-sell fallback: up to $count enabled products
// sharing a group with product $product_id, newest first. Only groups
// that are switched on (a binned group is switched off) and not select
// groups count: a select group's products are the product's own variants,
// which the ordered-together tier leaves out too.
// $exclude (product id => true) is left out too: the products already in
// the visitor's cart.
function _civ_xsell_sibling_sql($product_id, $count, $exclude = array())
{
    $ids = array();
    foreach (array_keys(is_array($exclude) ? $exclude : array()) as $id) {
        if ((int)$id > 0) $ids[] = (int)$id;
    }
    $not_in = $ids ? "\n               AND p.id NOT IN (" . implode(',', $ids) . ")" : '';
    return "SELECT DISTINCT
                 p.id, p.name, p.short_description, p.address_name,
                 p.image_name, p.price
             FROM products p
             INNER JOIN products_groups_xref pgx1 ON pgx1.product = p.id
             WHERE p.enabled = 1
               AND p.id != '" . (int)$product_id . "'" . $not_in . "
               AND pgx1.product_group IN (
                   SELECT x.product_group FROM products_groups_xref x
                   INNER JOIN product_groups g ON g.id = x.product_group
                   WHERE x.product = '" . (int)$product_id . "'
                     AND g.enabled = '1'
                     AND g.display_type != 'select'
               )
             ORDER BY p.id DESC
             LIMIT " . (int)$count;
}

// The products on the visitor's cart lines (product id => true), a line
// saved for later left out; none without a cart.
function _civ_xsell_cart_products()
{
    $order_id = isset($_SESSION['ecommerce']['order_id']) && is_scalar($_SESSION['ecommerce']['order_id'])
        ? (int)$_SESSION['ecommerce']['order_id'] : 0;
    if ($order_id <= 0) return array();
    $out = array();
    $rows = db_items("SELECT DISTINCT product_id FROM order_items WHERE order_id = '" . $order_id . "'" . pg_order_item_active_sql());
    foreach (is_array($rows) ? $rows : array() as $row) {
        if ((int)$row['product_id'] > 0) $out[(int)$row['product_id']] = true;
    }
    return $out;
}

// The cross-sell items $items without the products in $in_cart (product
// id => true), at most $count. A variant group's item stays: its id is a
// group's.
function _civ_xsell_drop_in_cart($items, $in_cart, $count)
{
    $out = array();
    foreach (is_array($items) ? $items : array() as $it) {
        $is_product = !isset($it['type']) || $it['type'] !== 'product group';
        if ($is_product && isset($it['id']) && isset($in_cart[(int)$it['id']])) continue;
        $out[] = $it;
        if (count($out) >= (int)$count) break;
    }
    return $out;
}

// The cross-sell part of a catalog detail view's tree (the first node
// classed pg-civ-cross-sell, pg_sw_part_catalog_cross_sell()), null for none.
function _civ_cross_sell_part_node($node)
{
    if (!is_array($node)) return null;
    $cls = isset($node['props']['cssClass']) ? ' ' . (string)$node['props']['cssClass'] . ' ' : '';
    if (strpos($cls, ' pg-civ-cross-sell ') !== false) return $node;
    foreach (isset($node['children']) && is_array($node['children']) ? $node['children'] : array() as $child) {
        $found = _civ_cross_sell_part_node($child);
        if ($found !== null) return $found;
    }
    return null;
}

// Whether the detail view tree $node holds a list of the products bought
// together (product.related) that still shows with cross-sell switched
// off, when __has_related is empty: one that no condition on __has_related
// cuts, on a node above it. The cross-sell part's list stands under such
// conditions (pg_sw_part_catalog_cross_sell()), so with cross-sell off
// nothing is read for it; a list the design placed elsewhere is read as
// before. A condition that cannot be read draws nothing, and one on a
// node holding a required control is ignored, as in _render_tree_node().
// Of several conditions, only those on __has_related are known here: with
// 'all' one of them failing cuts the node, with 'any' all of them must be
// on __has_related and fail.
function _civ_related_list_shown_when_off($node)
{
    if (!is_array($node)) return false;
    if (pg_sw_list_is_sourced($node) && $node['props']['source'] === 'product.related') return true;
    $type = isset($node['type']) ? (string)$node['type'] : '';
    if (isset($node['props']) && pg_sw_cond_present($node['props']) && !in_array($type, array('root', 'loop_area', 'recipient_loop_area'), true)) {
        $cond = pg_sw_cond_specs($node['props']);
        if ($cond !== null && pg_sw_cond_holds_required($node)) $cond = null;
        if ($cond === false) return false;
        if (is_array($cond)) {
            $failed = 0;
            foreach ($cond['conds'] as $c) {
                if (strtolower($c['token']) === '__has_related' && !pg_sw_cond_eval($c['op'], '', $c['operand'])) $failed++;
            }
            if ($cond['join'] === 'any' ? ($failed === count($cond['conds'])) : ($failed > 0)) return false;
        }
    }
    foreach (isset($node['children']) && is_array($node['children']) ? $node['children'] : array() as $child) {
        if (_civ_related_list_shown_when_off($child)) return true;
    }
    return false;
}

// The cross-sell part $node drawn alone for product $product_id of widget
// $sid with the related rows $rows (pg_sw_list_product_related_rows()), as
// the detail view draws it: the design's own elements and classes, values
// of other tokens empty.
function _civ_cross_sell_part_draw($node, $sid, $product_id, $rows)
{
    return _civ_list_part_draw($node, $sid, $product_id, 'product.related', $rows, array('__has_related' => $rows ? '1' : ''));
}

// A part $node holding a list of $source drawn alone for product
// $product_id of widget $sid with the list's rows $rows, as the detail view
// draws it: the design's own elements and classes, the record's values
// $values, every other token empty.
function _civ_list_part_draw($node, $sid, $product_id, $source, $rows, $values = array())
{
    $scope = pg_sw_finish_open(array('sid' => (int)$sid, 'kind' => 'catalog_item_view', 'email' => false));
    try {
        $html = _render_tree_node($node, 0, 0);
        if (pg_sw_list_wanted('product')) pg_sw_list_publish('product', array($source => array((int)$product_id => $rows)));
        $values = pg_sw_escape_token_values(array('__id' => (string)(int)$product_id) + $values);
        $html = pg_sw_sweep_tokens(pg_sw_fill_longest($html, $values));
    } finally {
        pg_sw_finish_close();
    }
    return trim(pg_shop_html_with_texts(pg_sw_finish_widget_html($html, $scope)));
}

// The lists of a catalog detail view the variant script redraws for the
// variant picked: list source => the attribute marking its box.
function _civ_list_part_marks()
{
    return array(
        'product.quantity_prices' => 'data-pg-civ-qty-prices',
        'product.attributes'      => 'data-pg-civ-attributes',
    );
}

// The path (child indexes from the root) of the box of a catalog detail
// view's list of $source: around the first such list, the nearest element
// marked pg-hide-if-empty, else the element holding the list; null without
// such a list or an element around it.
function _civ_list_part_path($node, $source, $path = array(), $marked = null, $holder = null)
{
    if (!is_array($node)) return null;
    if (pg_sw_list_is_sourced($node) && $node['props']['source'] === $source) {
        return ($marked !== null) ? $marked : $holder;
    }
    $element = isset($node['type']) && ($node['type'] === 'semantic');
    if ($element && isset($node['props']['cssClass']) && preg_match('/(^|\s)pg-hide-if-empty(\s|$)/', (string)$node['props']['cssClass'])) {
        $marked = $path;
    }
    foreach (isset($node['children']) && is_array($node['children']) ? $node['children'] : array() as $i => $child) {
        $found = _civ_list_part_path($child, $source, array_merge($path, array($i)), $marked, $element ? $path : null);
        if ($found !== null) return $found;
    }
    return null;
}

// Mark the box of $tree's list of $source (_civ_list_part_path()) as the
// element the variant script redraws (_civ_list_part_marks()), and answer
// the box's node; null when the tree has none.
function _civ_list_part_mark(&$tree, $source)
{
    $marks = _civ_list_part_marks();
    $path  = _civ_list_part_path($tree, $source);
    if ($path === null) return null;
    $node = &$tree;
    foreach ($path as $i) $node = &$node['children'][$i];
    _pg_member_set_attr($node, $marks[$source], '1');
    return $node;
}

// The box of catalog detail widget $sid's list of $source drawn for the
// variant the visitor picked ($product_id, enabled), with the variant's own
// rows (pg_sw_list_product_read()); '' when the widget has no such box or
// the variant no row (the script then hides the box). The
// get_quantity_prices_for_product and get_attributes_for_product API
// actions answer with it.
function _civ_list_part_html($sid, $product_id, $source)
{
    $row = db_item("SELECT tree_json, system_region_config FROM shared_components WHERE id = '" . (int)$sid . "' LIMIT 1");
    $cfg = $row ? json_decode((string)$row['system_region_config'], true) : null;
    if (!is_array($cfg) || !isset($cfg['regionType']) || $cfg['regionType'] !== 'catalog_item_view') return '';
    $tree = json_decode(pg_sw_default_parts_apply((string)$row['tree_json'], 'catalog_item_view', $cfg), true);
    $node = is_array($tree) ? _civ_list_part_mark($tree, $source) : null;
    if ($node === null) return '';
    $p = db_item("SELECT id, price FROM products WHERE id = '" . (int)$product_id . "' AND enabled = 1 LIMIT 1");
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
    if (!$p || pg_catalog_product_closed($p['id'])) return '';
    $read = pg_sw_list_product_read(array($p), array($source => true));
    $rows = isset($read[$source][(int)$p['id']]) ? $read[$source][(int)$p['id']] : array();
    return $rows ? _civ_list_part_draw($node, (int)$sid, (int)$p['id'], $source, $rows) : '';
}

// The cross-sell part of catalog detail widget $sid drawn for a variant the
// visitor picked ($product_id, enabled), its cards linking to page
// $detail_page_id; '' when the widget has no such part, is switched off or
// the product has nothing to suggest (the script then keeps the cards it
// shows). The get_cross_sell_for_product API action answers with it.
function _civ_cross_sell_part_html($sid, $product_id, $detail_page_id)
{
    $row = db_item("SELECT tree_json, system_region_config FROM shared_components WHERE id = '" . (int)$sid . "' LIMIT 1");
    $cfg = $row ? json_decode((string)$row['system_region_config'], true) : null;
    if (!is_array($cfg) || !isset($cfg['regionType']) || $cfg['regionType'] !== 'catalog_item_view') return '';
    if (isset($cfg['cross_sell_enabled']) && !$cfg['cross_sell_enabled']) return '';
    $tree = json_decode(pg_sw_default_parts_apply((string)$row['tree_json'], 'catalog_item_view', $cfg), true);
    $node = _civ_cross_sell_part_node($tree);
    if ($node === null) return '';
    $p = db_item("SELECT id, image_name FROM products WHERE id = '" . (int)$product_id . "' AND enabled = 1 LIMIT 1");
    if (!$p) return '';
    $read = pg_sw_list_product_read(array($p), array('product.related' => true), (int)$detail_page_id);
    $rows = isset($read['product.related'][(int)$p['id']]) ? $read['product.related'][(int)$p['id']] : array();
    return $rows ? _civ_cross_sell_part_draw($node, (int)$sid, (int)$p['id'], $rows) : '';
}

/**
 * Normalize a cross-sell item from either tier into a stable shape.
 * Resolves URL, image URL, and adds discount fields from $disc_prices. In a
 * market the prices are its own, in its currency; the base ones stay beside
 * them for the price before the discount (_civ_xsell_reference_items()).
 */
function _civ_normalize_xsell_item($it, $url_prefix, $disc_prices)
{
    $base_path = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $currency  = defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '$';
    $pid = isset($it['id']) ? (int)$it['id'] : 0;

    // Tier 1 (get_cross_sell_items -> get_catalog_item) always returns 'price'
    // as a decimal currency amount; Tier 2 passes 'price_cents' (raw cents).
    // The unit follows the source, never the magnitude of the value.
    // A select (variant) group comes with its price_range in major units
    // and no price: the lowest price, with the sticker only for a single
    // discounted product, as get_price_info() shows it. Its id is a group's,
    // so no product's offer is looked up by it.
    $is_group = isset($it['type']) && $it['type'] === 'product group';
    if ($is_group) {
        $range      = isset($it['price_range']) && is_array($it['price_range']) ? $it['price_range'] : array();
        // A market's own range is in minor units already.
        $range_unit = isset($range['market']) ? 1 : 100;
        $range      = isset($range['market']) ? pg_price_range_shown($range) : $range;
        $eff_cents  = (int)round((float)(isset($range['smallest_price']) ? $range['smallest_price'] : 0) * $range_unit);
        $orig_cents = $eff_cents;
        if (!empty($range['discounted_products_exist']) && isset($range['number_of_products']) && (int)$range['number_of_products'] === 1) {
            $orig_cents = max($eff_cents, (int)round((float)(isset($range['original_price']) ? $range['original_price'] : 0) * $range_unit));
        }
    } elseif (isset($it['price_cents'])) {
        $orig_cents = (int)$it['price_cents'];
    } elseif (isset($it['price']) && is_numeric($it['price'])) {
        $orig_cents = (int)round((float)$it['price'] * 100);
    } else {
        $orig_cents = 0;
    }
    // A percentage offer leaves half a minor unit: it is rounded, as on the
    // product page and the listing.
    $base = array();
    if (!$is_group) {
        $shown = pg_product_price_shown($pid, $orig_cents, $disc_prices[$pid] ?? null);
        if ($shown['market']) {
            $base = array('base_price_cents' => isset($disc_prices[$pid]) ? (int)round($disc_prices[$pid]) : $orig_cents, 'base_list_cents' => $orig_cents);
        }
        $orig_cents = $shown['list'];
        $eff_cents  = $shown['price'];
    }
    $has_d     = ($eff_cents < $orig_cents) ? 1 : 0;
    $tax_note  = $is_group ? (pg_tax_note_range_html($range) !== '') : pg_tax_note_due($pid);
    $unit_price = $is_group ? ($range['unit_price']['text'] ?? '') : pg_unit_price_of($pid, $eff_cents);

    $image_name = isset($it['image_name']) ? (string)$it['image_name'] : '';
    $image_url  = pg_file_page_address($image_name, $base_path);
    $address    = isset($it['address_name']) ? (string)$it['address_name'] : '';
    // Built from the detail page the widget names, whichever tier gave the
    // item: get_cross_sell_items() writes '//address' without a page, a
    // link a browser opens as another host.
    $url        = ($url_prefix !== '' && $address !== '') ? $url_prefix . encode_url_path($address) : '#';

    return array(
        'id'                       => $pid,
        'name'                     => isset($it['name']) ? (string)$it['name'] : '',
        'short_description'        => isset($it['short_description']) ? (string)$it['short_description'] : '',
        'image_name'               => $image_name,
        'image_url'                => $image_url,
        'url'                      => $url,
        'price'                    => number_format($eff_cents / 100, 2, '.', ''),
        'price_cents'              => $eff_cents,
        'price_formatted'          => pg_shown_money($eff_cents, $currency),
        'original_price'           => number_format($orig_cents / 100, 2, '.', ''),
        'original_price_cents'     => $orig_cents,
        'original_price_formatted' => pg_shown_money($orig_cents, $currency),
        'has_discount'             => (string)$has_d,
        'discount_amount_formatted'=> $has_d ? pg_shown_money($orig_cents - $eff_cents, $currency) : '',
        'discount_percent'         => ($has_d && $orig_cents > 0) ? (string)((int)round((($orig_cents - $eff_cents) / $orig_cents) * 100)) : '',
        'price_block_html'         => pg_shown_price_block($orig_cents, $eff_cents, $currency)
            . pg_unit_price_markup($unit_price) . pg_tax_note_markup($tax_note),
        // The price per kilo, litre, metre or piece, '' for none.
        'unit_price'               => $unit_price,
        // Whether "Tax included" goes beside the price.
        'tax_note'                 => $tax_note,
        // Set by _civ_xsell_with_references(): the price before the
        // discount as text, and its words; '' when there is none.
        'reference_price'          => '',
        'reference_label'          => '',
        'is_group'                 => $is_group ? '1' : '0',
    ) + $base;
}

/**
 * The pg_price_reference_page() items of normalized cross-sell items
 * (_civ_normalize_xsell_item()): product id => the price shown and whether
 * an offer lowers it, both in the base currency, with the price before the
 * offer in a market, whose own is worked out from it. A product group's card
 * has none: its id is a group's.
 *
 * @param array $items normalized cross-sell items
 * @return array
 */
function _civ_xsell_reference_items($items)
{
    $out = array();
    foreach (is_array($items) ? $items : array() as $it) {
        if (!is_array($it) || empty($it['id']) || !empty($it['is_group'])) continue;
        $out[(int)$it['id']] = isset($it['base_list_cents']) ? array(
            'price'   => (int)$it['base_price_cents'],
            'reduced' => (int)$it['base_price_cents'] < (int)$it['base_list_cents'],
            'list'    => (int)$it['base_list_cents'],
        ) : array(
            'price'   => (int)$it['price_cents'],
            'reduced' => !empty($it['has_discount']),
        );
    }
    return $out;
}

/**
 * Normalized cross-sell items with their price before the discount
 * ($references: product id => pg_price_reference_page() result):
 * reference_price (the amount as text, the currency sign a character),
 * reference_label, and the line added after price_block_html, so a layout
 * printing the block shows it with no change.
 *
 * @param array  $items      normalized cross-sell items
 * @param array  $references pg_price_reference_page() of their products
 * @param string $currency   the currency symbol the cards print
 * @return array
 */
function _civ_xsell_with_references($items, $references, $currency)
{
    foreach (is_array($items) ? $items : array() as $i => $it) {
        if (!is_array($it) || !empty($it['is_group'])) continue;
        $pid = isset($it['id']) ? (int)$it['id'] : 0;
        $tokens = pg_price_reference_tokens(isset($references[$pid]) ? $references[$pid] : null, $currency);
        $items[$i]['reference_price'] = $tokens['__reference_price'];
        $items[$i]['reference_label'] = $tokens['__reference_label'];
        if ($tokens['__reference_label'] !== '') {
            $items[$i]['price_block_html'] = (isset($it['price_block_html']) ? (string)$it['price_block_html'] : '')
                . '<span class="pg-price-reference"><span class="pg-price-reference-label">' . h($tokens['__reference_label']) . ':</span> '
                . '<span class="pg-price-reference-amount">' . h($tokens['__reference_price']) . '</span></span>';
        }
    }
    return $items;
}

/**
 * The product page's flags a classic catalog detail layout's conditions
 * become (pg_layout_convert('catalog detail', …)): a product shown can be
 * ordered, the variant picker is drawn or not, a group's products are
 * picked from a list, one product is shown, the visitor picks a recipient,
 * a back link is drawn.
 *
 * @param bool   $orderable       a product shown can be added to the cart
 * @param int    $attr_count      the attributes of the variant picker
 * @param int    $product_count   the products shown: a group's, else 1
 * @param bool   $multi_recipient the site ships to several recipients and
 *                                the product is shipped
 * @param string $back_url        the page the visitor came from, '' for none
 * @param bool   $group           a product group is shown, not one product
 * @return array
 */
function pg_civ_layout_flags($orderable, $attr_count, $product_count, $multi_recipient, $back_url, $group = false)
{
    $orderable = (bool)$orderable;
    $choice = $orderable && (int)$attr_count === 0 && (int)$product_count > 1;
    // Named as the render's flags, which it joins.
    $_civ_flags = array(
        'has_products'         => $orderable,
        'no_products'          => !$orderable,
        'no_variant_choice'    => (int)$attr_count === 0,
        'has_product_row'      => $group && (int)$attr_count === 0,
        'has_product_choice'   => $choice,
        'no_product_choice'    => !$choice,
        'one_product'          => (int)$product_count <= 1,
        'many_products'        => (int)$product_count > 1,
        'has_recipient_choice' => $orderable && (bool)$multi_recipient,
        'has_back_button'      => (string)$back_url !== '',
    );
    return $_civ_flags;
}

/**
 * A product's line as the classic product page lists it: its short
 * description, its price in brackets and, when it is out of stock, its
 * message's first 50 characters. Markup (the price may be the
 * strike-through block).
 *
 * @param string $short_description
 * @param string $price_html            the price as shown (markup)
 * @param string $out_of_stock_message  rich text, '' while in stock
 * @param string $preorder_label        pg_preorder_label(), '' when it ships now
 * @return string
 */
function pg_civ_product_line($short_description, $price_html, $out_of_stock_message = '', $preorder_label = '')
{
    return pg_civ_product_line_markup(pg_civ_product_line_row($short_description, $price_html, $out_of_stock_message, $preorder_label));
}

// The pieces of such a line, a row of the product.lines list: plain text,
// but for the price, which is markup.
function pg_civ_product_line_row($short_description, $price_html, $out_of_stock_message = '', $preorder_label = '')
{
    $words = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)$out_of_stock_message), ENT_QUOTES, 'UTF-8')));
    if (mb_strlen($words, 'UTF-8') > 50) $words = mb_substr($words, 0, 50, 'UTF-8') . '...';
    return array(
        '__product_line_name'       => (string)$short_description,
        '__product_line_price_html' => (string)$price_html,
        '__product_line_stock'      => $words,
        '__product_line_preorder'   => (string)$preorder_label,
    );
}

// A line's markup from its pieces (pg_civ_product_line_row()).
function pg_civ_product_line_markup(array $row)
{
    return h($row['__product_line_name']) . (($row['__product_line_price_html'] !== '') ? ' (' . $row['__product_line_price_html'] . ')' : '')
        . ($row['__product_line_stock'] !== '' ? ' - ' . h($row['__product_line_stock']) : '')
        . h(pg_preorder_list_text($row['__product_line_preorder']));
}

// The lines a product page lists: a group's products ($products, the
// variant rows of a select group), else product $p alone.
function _civ_product_line_rows($p, array $products, $currency_symbol)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
    $rows = array();
    foreach ($products as $vp) {
        $rows[] = pg_civ_product_line_row($vp['short_description'], $vp['price_formatted'],
            ($vp['out_of_stock'] === '1') ? (string)$vp['out_of_stock_message'] : '', $vp['preorder_label'] ?? '');
    }
    if ($rows) return $rows;
    $disc = function_exists('get_discounted_product_prices') ? (array)get_discounted_product_prices() : array();
    $shown = pg_product_price_shown((int)$p['id'], $p['price'], $disc[(int)$p['id']] ?? null);
    $out = (!empty($p['inventory']) && (int)$p['inventory_quantity'] <= 0 && empty($p['backorder'])) ? (string)$p['out_of_stock_message'] : '';
    return array(pg_civ_product_line_row(pg_product_store_name($p['short_description'], $p['name'] ?? ''),
        _civ_price_shown($shown['list'], $shown['price'], $currency_symbol) . pg_unit_price_html((int)$p['id'], $shown['price']) . pg_tax_note_html((int)$p['id']) . pg_withdrawal_exempt_note_html((int)$p['id']), $out, pg_preorder_label($p, pg_preorder_today())));
}

// The products of a group shown without a choice (none can be ordered),
// one item a line; '' with none.
function pg_civ_product_lines_html(array $lines)
{
    if (!$lines) return '';
    $html = '';
    foreach ($lines as $line) $html .= '<li>' . $line . '</li>';
    return '<ul>' . $html . '</ul>';
}

// A list the server fills: the design's own <select> with its classes,
// attributes and conditions, holding the options of value $token alone
// (pg_cart_fill_section_box()). $set are the attributes the form is read by;
// the design's own of these names, and one that would stop the list from
// posting its one value, are left out.
function _civ_fill_list(&$node, $token, array $set)
{
    $attrs = array();
    foreach (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']) ? $node['props']['_attrs'] : array() as $a) {
        $name = (is_array($a) && isset($a['name'])) ? strtolower((string)$a['name']) : '';
        if ($name === '' || isset($set[$name]) || in_array($name, array('name', 'required', 'disabled', 'multiple', 'form', 'value'), true)) continue;
        $attrs[] = $a;
    }
    foreach ($set as $name => $value) $attrs[] = array('name' => $name, 'value' => $value);
    $node['props']['_attrs'] = $attrs;
    // The binding names the list; it is no value to write on the element.
    unset($node['props']['_bindings']['value']);
    pg_cart_fill_section_box($node, $token);
}

/**
 * The options of the recipient list. The prompt at the top is disabled, so it
 * is read in the open list and cannot be chosen; the first recipient is the
 * one chosen. The entry for a new name says "+ Add new recipient" and keeps
 * the value catalog_detail.php knows it by. Pure.
 *
 * @param array  $options get_recipient_options(false), names as typed
 * @param string $picked  the one a form sent back had chosen, '' for none
 * @return string '' without a recipient
 */
function pg_civ_recipient_options_html(array $options, $picked = '')
{
    $html = '';
    $picked = ($picked !== '') && in_array($picked, array_map('strval', array_keys($options)), true) ? $picked : null;
    $chosen = false;
    foreach ($options as $value => $label) {
        $value = (string)$value;
        if ($value === '' && (string)$label === '') continue;
        if ($value === lang('- add name below -')) {
            $html .= '<option value="' . h($value) . '" data-pg-recipient-add="1"' . (($value === $picked) ? ' selected' : '') . '>' . h(lang('+ Add new recipient')) . '</option>';
            continue;
        }
        $html .= '<option value="' . h($value) . '"' . ((($picked === null) ? !$chosen : ($value === $picked)) ? ' selected' : '') . '>' . h((string)$label) . '</option>';
        $chosen = true;
    }
    return ($html === '') ? '' : '<option value="" disabled>' . h(lang('Select recipient...')) . '</option>' . $html;
}

// The script that shows the box for a new recipient's name while the list's
// "+ Add new recipient" is chosen, and empties it for any other. Once a page.
function _civ_recipient_script()
{
    return '<script>(function(){'
        . 'if(window.__pgRecipBind)return;window.__pgRecipBind=1;'
        . 'document.addEventListener("change",function(e){'
        .   'var t=e.target;'
        .   'if(!t||t.getAttribute("data-pg-recipient-select")!=="1")return;'
        .   'var f=t.form||t.closest("form");if(!f)return;'
        .   'var inp=f.querySelector("[data-pg-recipient-input]");if(!inp)return;'
        .   'var opt=t.options[t.selectedIndex];'
        .   'var addPicked=opt&&opt.getAttribute("data-pg-recipient-add")==="1";'
        .   'inp.style.display=addPicked?"":"none";'
        .   'if(addPicked){try{inp.focus();}catch(_){}}else{inp.value="";}'
        . '});'
        . '})();</script>';
}

// The options of a group's product pick list: product id => its line as
// plain text, $selected the product shown.
function pg_civ_product_choice_options(array $choices, $selected)
{
    $html = '';
    foreach ($choices as $id => $label) {
        $html .= '<option value="' . (int)$id . '"' . (((int)$id === (int)$selected) ? ' selected' : '') . '>' . h((string)$label) . '</option>';
    }
    return $html;
}

// A product's keywords (comma separated) as the classic product page links
// them: each a search for it on the catalog page ($search_url ends in the
// query's "="), the words alone without a catalog page; '' with none.
function pg_civ_keywords_html($keywords, $search_url)
{
    $out = array();
    foreach (pg_civ_keyword_rows($keywords, $search_url) as $row) {
        $out[] = ($row['__keyword_url'] !== '')
            ? '<a href="' . h($row['__keyword_url']) . '">' . h($row['__keyword_text']) . '</a>'
            : h($row['__keyword_text']);
    }
    return implode("\n", $out);
}

// The keywords as rows of the product.keywords list: the word and the
// address of its search, '' without a catalog page. Plain text.
function pg_civ_keyword_rows($keywords, $search_url)
{
    $rows = array();
    foreach (explode(',', (string)$keywords) as $word) {
        $word = trim($word);
        if ($word === '') continue;
        $rows[] = array(
            '__keyword_text' => $word,
            '__keyword_url'  => ((string)$search_url !== '') ? $search_url . rawurlencode($word) : '',
        );
    }
    return $rows;
}

/**
 * The elements that take a product page's section's place when the designer
 * opens it ("Convert to design elements"), the twin of
 * _sdCatalogDetailPart(): the product lines (pg_civ_product_lines_html())
 * and the keywords (pg_civ_keywords_html()), each a list of the rows the
 * section prints. Empty for any other section.
 *
 * @param string $section
 * @return array tree nodes
 */
function pg_civ_part($section)
{
    $list = function ($source, $kids) {
        return array('type' => 'loop_area', 'props' => array('source' => $source), 'children' => $kids);
    };
    $when = function ($token) { return pg_sw_part_when($token, 'not_empty'); };
    if ($section === 'product_lines') {
        return array(pg_sw_part_el('ul', '', lang('Product lines'), array(), array(
            $list('product.lines', array(
                pg_sw_part_el('li', '', lang('Product line'), array(), array(
                    pg_sw_part_el('span', '', lang('Name'), array('_bindings' => array('text' => '__product_line_name'))),
                    pg_sw_part_sentence('span', '', lang('Price'), '({var:1})', '__product_line_price_html'),
                    pg_sw_part_sentence('span', '', lang('Out of stock message'), '- {var:1}', '__product_line_stock', $when('__product_line_stock')),
                    pg_sw_part_sentence('span', '', lang('Pre-order note'), '- {var:1}', '__product_line_preorder', $when('__product_line_preorder')),
                )),
            )),
        )));
    }
    if ($section === 'keywords') {
        return array($list('product.keywords', array(
            pg_sw_part_el('a', '', lang('Keyword'), array('href' => '#', 'text' => lang('Keyword'),
                '_bindings' => array('href' => '__keyword_url', 'text' => '__keyword_text') + $when('__keyword_url')['_bindings'],
                '_bindParams' => $when('__keyword_url')['_bindParams'])),
            // Without a catalog page to search, the word alone.
            pg_sw_part_el('span', '', lang('Keyword'), array(
                '_bindings' => array('text' => '__keyword_text') + pg_sw_part_when('__keyword_url', 'empty')['_bindings'],
                '_bindParams' => pg_sw_part_when('__keyword_url', 'empty')['_bindParams'])),
        )));
    }
    return array();
}

// The catalog page a product page searches and browses (a classic layout's
// sidebar): the widget's catalog_listing_page_id or _name, else the classic
// catalog page whose detail page $page_id is. Its address, the search's
// parameter (a designed listing reads `query`, a classic page
// `<id>_query`) and the group its tree starts from; null for none.
function _civ_catalog_page($cfg, $page_id)
{
    $id = !empty($cfg['catalog_listing_page_id']) ? (int)$cfg['catalog_listing_page_id'] : 0;
    if ($id <= 0 && !empty($cfg['catalog_listing_page_name'])) {
        $id = (int)db_value("SELECT page_id FROM page WHERE page_name = '" . e((string)$cfg['catalog_listing_page_name']) . "' LIMIT 1");
    }
    if ($id <= 0 && (int)$page_id > 0) {
        $id = (int)db_value("SELECT page_id FROM catalog_pages WHERE catalog_detail_page_id = '" . (int)$page_id . "' LIMIT 1");
    }
    $name = ($id > 0) ? (string)db_value("SELECT page_name FROM page WHERE page_id = '" . $id . "' LIMIT 1") : '';
    if ($name === '') return null;
    $param = $id . '_query';
    $root = null;
    foreach (pg_sw_page_widgets($id) as $w) {
        if (isset($w['cfg']['regionType']) && $w['cfg']['regionType'] === 'catalog_listing') {
            $param = 'query';
            $root = (int)($w['cfg']['product_group_id'] ?? 0);
            break;
        }
    }
    if ($root === null) $root = (int)db_value("SELECT product_group_id FROM catalog_pages WHERE page_id = '" . $id . "' LIMIT 1");
    return array('url' => (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . encode_url_path($name), 'param' => $param, 'root' => $root);
}

// A search form bound inside the product page: a form cannot hold another,
// so it becomes a <div role="search"> whose controls belong by their form
// attribute to form $form_id, printed after the widget's own.
function _civ_search_form_node(&$node, $form_id)
{
    $node['props']['tag'] = 'div';
    $node['props']['_attrs'] = array_values(array_filter(isset($node['props']['_attrs']) ? (array)$node['props']['_attrs'] : array(), function ($a) {
        return !(is_array($a) && isset($a['name']) && in_array($a['name'], array('action', 'method', 'role'), true));
    }));
    $node['props']['_attrs'][] = array('name' => 'role', 'value' => 'search');
    $walk = function (&$n) use (&$walk, $form_id) {
        $tag = isset($n['props']['tag']) ? (string)$n['props']['tag'] : '';
        $btn = isset($n['props']['componentType']) && $n['props']['componentType'] === 'btn';
        if (in_array($tag, array('input', 'button', 'select'), true) || $btn) {
            $attrs = array();
            foreach (isset($n['props']['_attrs']) ? (array)$n['props']['_attrs'] : array() as $a) {
                if (!(is_array($a) && isset($a['name']) && $a['name'] === 'form')) $attrs[] = $a;
            }
            $attrs[] = array('name' => 'form', 'value' => $form_id);
            $n['props']['_attrs'] = $attrs;
        }
        if (!empty($n['children']) && is_array($n['children'])) {
            foreach ($n['children'] as &$c) if (is_array($c)) $walk($c);
            unset($c);
        }
    };
    $walk($node);
}

// The values of a classic layout's product row and buttons for product
// $p (raw markup where pg_sw_raw_token_keys() says so): the product's code
// field, its line, a group's lines or pick list ($products: the variant
// rows of a select group, else none), the add and back buttons' words (the
// page's settings) and the page the visitor came from. $line_rows:
// _civ_product_line_rows() of the same product, null reads them here.
function _civ_layout_values($p, array $products, array $cfg, $back_url, $currency_symbol, $line_rows = null)
{
    $lines = array_map('pg_civ_product_line_markup', is_array($line_rows) ? $line_rows : _civ_product_line_rows($p, $products, $currency_symbol));
    $choices = array();
    foreach ($products as $vp) {
        $out = ($vp['out_of_stock'] === '1') ? (string)$vp['out_of_stock_message'] : '';
        $text = pg_civ_product_line($vp['short_description'], pg_shown_money_text((int)$vp['price_cents'], $currency_symbol), $out, $vp['preorder_label'] ?? '');
        $choices[(int)$vp['id']] = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
    }
    $label = function ($key, $default) use ($cfg) {
        return (isset($cfg[$key]) && is_string($cfg[$key]) && $cfg[$key] !== '') ? $cfg[$key] : $default;
    };
    return array(
        '__code'                   => isset($p['code']) ? (string)$p['code'] : '',
        '__product_line'           => $lines ? $lines[0] : '',
        '__product_lines_html'     => pg_civ_product_lines_html($lines),
        '__product_choice_options' => pg_civ_product_choice_options($choices, (int)$p['id']),
        '__add_button_label'       => $label('add_button_label', lang('Continue')),
        '__back_url'               => (string)$back_url,
        '__back_label'             => $label('back_button_label', lang('Back')),
    );
}

function _apply_catalog_item_view_bindings(&$node, $context)
{
    if (!is_array($node)) return;

    $bindings = (isset($node['props']['_bindings']) && is_array($node['props']['_bindings']))
                    ? $node['props']['_bindings'] : array();

    // A classic page's own list holds the groups, and its option rows the
    // options (catalog_classic_page.php).
    if (!empty($context['classic_page'])) {
        if (($bindings['section'] ?? '') === 'group_tree') {
            $node['children'] = array(array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '^^__group_tree_inner_html^^'), 'children' => array()));
            return;
        }
        if (($bindings['value'] ?? '') === 'variant_choice') {
            _civ_fill_list($node, '__choice_options_html', array('name' => 'attribute_^^__choice_id^^'));
            return;
        }
    }

    // (Messages content node formName auto-fill is handled centrally by
    // _pg_inject_messages_node — called by the widget render fn before
    // this binding pass, so messages are already scoped here.)

    // ── Section: recipient_picker container marker ────────────────────────
    // The recipient_picker section binding is just a hide-when-empty marker
    // for the container that wraps the Alıcı select + add_name input. We
    // ALSO stamp `data-pg-civ-section="recipient_picker"` on the element
    // so the variant-picker auto-injection (in catalog_item_view render)
    // can locate it via string-search and insert the variant picker JUST
    // BEFORE the recipient block — landing in the visually-correct spot
    // (Renk → Alıcı → Quantity + Sepete Ekle).
    if (isset($bindings['section']) && $bindings['section'] === 'recipient_picker') {
        if (!isset($node['props']['_attrs']) || !is_array($node['props']['_attrs'])) {
            $node['props']['_attrs'] = array();
        }
        // Drop any previous marker so re-renders don't accumulate duplicates.
        $node['props']['_attrs'] = array_values(array_filter($node['props']['_attrs'], function ($a) {
            return !(is_array($a) && isset($a['name']) && $a['name'] === 'data-pg-civ-section');
        }));
        $node['props']['_attrs'][] = array('name' => 'data-pg-civ-section', 'value' => 'recipient_picker');
    }

    // ── Sections filled by the token map ──────────────────────────────────
    // A group's products as lines (a classic layout's product row) and a
    // classic layout's sidebar: the catalog's group tree, the product's
    // keywords. The box stays, with its classes and conditions, and an
    // empty section takes it along.
    $filled = array(
        'product_lines' => '__product_lines_html',
        'group_tree'    => '__group_tree_inner_html',
        'keywords'      => '__keywords_html',
    );
    if (isset($bindings['section']) && is_string($bindings['section']) && isset($filled[$bindings['section']])) {
        pg_cart_fill_section_box($node, $filled[$bindings['section']]);
        return;
    }
    // The sidebar's search form and its box (_civ_search_form_node()).
    if (isset($node['props']['tag']) && $node['props']['tag'] === 'form'
        && isset($bindings['action']) && $bindings['action'] === 'search_form' && !empty($context['search_form_id'])) {
        _civ_search_form_node($node, (string)$context['search_form_id']);
    }
    if (isset($node['props']['tag']) && $node['props']['tag'] === 'input'
        && isset($bindings['value']) && $bindings['value'] === 'search_query' && !empty($context['search_form_id'])) {
        $attrs = array();
        foreach (isset($node['props']['_attrs']) ? (array)$node['props']['_attrs'] : array() as $a) {
            if (!(is_array($a) && isset($a['name']) && in_array($a['name'], array('type', 'name', 'value', 'form'), true))) $attrs[] = $a;
        }
        $attrs[] = array('name' => 'type', 'value' => 'search');
        $attrs[] = array('name' => 'name', 'value' => (string)$context['search_param']);
        $attrs[] = array('name' => 'form', 'value' => (string)$context['search_form_id']);
        $node['props']['_attrs'] = $attrs;
    }
    // The pick list of a group's products. Not `required`: one of its options
    // is always chosen, and a node that holds a required control is drawn
    // whatever its conditions say (pg_sw_cond_holds_required()).
    if (isset($node['type']) && $node['type'] === 'semantic'
        && isset($node['props']['tag']) && $node['props']['tag'] === 'select'
        && isset($bindings['value']) && $bindings['value'] === 'product_choice') {
        _civ_fill_list($node, '__product_choice_options', array('name' => 'product_id'));
        return;
    }

    // ── Button: Add-to-Cart action ───────────────────────────────────────────
    if (isset($node['type']) && $node['type'] === 'component'
        && isset($node['props']['componentType']) && $node['props']['componentType'] === 'btn'
        && isset($bindings['action']) && $bindings['action'] === 'add_to_cart') {
        $node['props']['btnElement'] = 'button';
        $node['props']['btnType']    = 'submit';
        // href becomes meaningless on a real <button>; clear so the renderer
        // doesn't emit a stray attribute.
        $node['props']['href']       = '';
        // Stamp `data-pg-civ-action="add_to_cart"` on the button so the
        // variant-picker auto-inject (and any future enhancement targeting
        // the cart button) can locate it via string-search. Acts as a
        // fallback anchor when no recipient_picker section exists in the
        // tree (e.g. digital products like e-gift cards that don't ship).
        if (!isset($node['props']['_attrs']) || !is_array($node['props']['_attrs'])) {
            $node['props']['_attrs'] = array();
        }
        $node['props']['_attrs'] = array_values(array_filter($node['props']['_attrs'], function ($a) {
            return !(is_array($a) && isset($a['name']) && $a['name'] === 'data-pg-civ-action');
        }));
        $node['props']['_attrs'][] = array('name' => 'data-pg-civ-action', 'value' => 'add_to_cart');
    }

    // ── Button: favourite heart ──────────────────────────────────────────────
    // The product shown fills the mark (^^__id^^). On a select group's page
    // pg_civ_variants.js announces the variant picked, and pg_wishlist.js
    // moves the heart to it. type="button": it sits in the add-to-cart form.
    if (isset($bindings['action']) && $bindings['action'] === 'wishlist') {
        _pg_catalog_wishlist_heart($node, '^^__id^^', empty($context['wishlist_preview']));
    }

    // ── Back-in-stock form: the address and number fields and the button ──
    // A control that cannot be one (a link, a select) is dropped below.
    if ((isset($bindings['action']) && $bindings['action'] === 'stock_notify')
        || (isset($bindings['value']) && in_array($bindings['value'], array('stock_notify_email', 'stock_notify_phone'), true))) {
        _pg_catalog_stock_notify_control($node,
            isset($context['stock_notify_form']) ? (string)$context['stock_notify_form'] : '',
            isset($context['stock_notify_email']) ? (string)$context['stock_notify_email'] : '');
        return;
    }

    // ── Input: recipient_name (free-form new recipient) ─────────────────────
    // The new-recipient input is HIDDEN by default — only revealed when the
    // user picks "+ Yeni alıcı ekle" from the recipient_select dropdown. The
    // companion JS (_civ_recipient_script()) toggles `display` based on the
    // sibling select's value. Marker `data-pg-recipient-input` is the hookup
    // anchor; `style="display:none"` is the initial state so SSR matches the
    // first JS pass without flicker.
    if (isset($node['type']) && $node['type'] === 'semantic'
        && isset($node['props']['tag']) && $node['props']['tag'] === 'input'
        && isset($bindings['value']) && $bindings['value'] === 'recipient_name') {
        $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                        ? $node['props']['_attrs'] : array();
        $managed  = array('type' => 1, 'name' => 1, 'data-pg-recipient-input' => 1, 'style' => 1);
        $kept     = array();
        // Preserve any pre-existing inline style the designer set; merge our
        // display:none in front so the runtime JS can toggle it cleanly via
        // `el.style.display = ''`.
        $existing_style = '';
        foreach ($existing as $a) {
            if (is_array($a) && isset($a['name'])) {
                if ($a['name'] === 'style') {
                    $existing_style = isset($a['value']) ? (string)$a['value'] : '';
                } elseif (!isset($managed[$a['name']])) {
                    $kept[] = $a;
                }
            }
        }
        $kept[] = array('name' => 'type', 'value' => 'text');
        $kept[] = array('name' => 'name', 'value' => 'add_name');
        $kept[] = array('name' => 'data-pg-recipient-input', 'value' => '1');
        $merged_style = trim('display:none;' . ($existing_style !== '' ? ' ' . $existing_style : ''));
        $kept[] = array('name' => 'style', 'value' => $merged_style);
        $node['props']['_attrs'] = $kept;
    }

    // ── Carousel: auto-fill slides from product gallery ────────────────────
    // catalog_item_view renders a single product, so the carousel inside
    // pulls images from `products.image_name` (main) + `products_images_xref`
    // (gallery). Pre-process collected the URLs into context['gallery']; this
    // walker just stamps them onto every carousel node it finds.
    if (isset($node['type']) && $node['type'] === 'content'
        && isset($node['props']['contentType']) && $node['props']['contentType'] === 'carousel'
        && isset($context['gallery']) && is_array($context['gallery'])) {
        $node['props']['slides'] = $context['gallery'];
    }

    // ── Semantic <select>: recipient_select (existing recipients dropdown) ──
    // Filled with pg_civ_recipient_options_html(). Not `required`: the prompt
    // is disabled, so the list always has a value. The caption above it is an
    // element of the design's own, so the list carries its name: the one the
    // design gives it, else "Recipient".
    if (isset($node['type']) && $node['type'] === 'semantic'
        && isset($node['props']['tag']) && $node['props']['tag'] === 'select'
        && isset($bindings['value']) && $bindings['value'] === 'recipient_select') {
        $named = false;
        foreach (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']) ? $node['props']['_attrs'] : array() as $a) {
            if (is_array($a) && isset($a['name'], $a['value']) && in_array($a['name'], array('aria-label', 'aria-labelledby'), true)
                && trim((string)$a['value']) !== '') $named = true;
        }
        _civ_fill_list($node, '__recipient_options_inner_html', array('name' => 'ship_to', 'data-pg-recipient-select' => '1')
            + ($named ? array() : array('aria-label' => lang('Recipient'))));
        return;
    }

    // ── Input: quantity binding ──────────────────────────────────────────────
    if (isset($node['type']) && $node['type'] === 'semantic'
        && isset($node['props']['tag']) && $node['props']['tag'] === 'input'
        && isset($bindings['value']) && $bindings['value'] === 'quantity') {
        $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                        ? $node['props']['_attrs'] : array();
        $managed  = array('type' => 1, 'name' => 1, 'min' => 1, 'max' => 1, 'value' => 1, 'step' => 1, 'inputmode' => 1, 'autocomplete' => 1);
        $kept     = array();
        foreach ($existing as $a) {
            if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                $kept[] = $a;
            }
        }
        // A number box loses a comma typed in it ("1,5" is sent as 15).
        $kept[] = array('name' => 'type',  'value' => 'text');
        $kept[] = array('name' => 'inputmode', 'value' => 'numeric');
        $kept[] = array('name' => 'autocomplete', 'value' => 'off');
        $kept[] = array('name' => 'name',  'value' => 'quantity');
        $min_qty = isset($context['min_quantity']) ? (int)$context['min_quantity'] : 1;
        if ($min_qty < 1) $min_qty = 1;
        $kept[] = array('name' => 'min',   'value' => (string)$min_qty);
        $default_qty = isset($context['default_quantity']) ? (int)$context['default_quantity'] : $min_qty;
        if ($default_qty < $min_qty) $default_qty = $min_qty;
        $kept[] = array('name' => 'value', 'value' => (string)$default_qty);
        $max_qty = isset($context['max_quantity']) ? (int)$context['max_quantity'] : 0;
        if ($max_qty > 0) {
            // Sanity: max must be >= min, otherwise no quantity fits.
            if ($max_qty < $min_qty) $max_qty = $min_qty;
            $kept[] = array('name' => 'max', 'value' => (string)$max_qty);
        }
        $node['props']['_attrs'] = $kept;
    }

    if (!empty($node['children']) && is_array($node['children'])) {
        // Filter children: drop any node tagged as context-skipped (e.g. a
        // recipient picker on a single-recipient site). Done BEFORE recursion
        // so a skipped subtree's bindings never run.
        $kept = array();
        foreach ($node['children'] as &$child) {
            if (is_array($child) && _civ_should_skip_node($child, $context)) continue;
            if (_pg_catalog_wishlist_dropped($child, $context, 'wishlist')) continue;
            if (_pg_catalog_stock_notify_dropped($child, $context)) continue;
            _apply_catalog_item_view_bindings($child, $context);
            if (!empty($context['classic_page']) && is_array($child)) {
                $kept = array_merge($kept, pg_classic_page_node($child));
                continue;
            }
            $kept[] = $child;
        }
        unset($child);
        $node['children'] = $kept;
    }
}

// ── Reviews frame ──────────────────────────────────────────────────────────
// The starters put the classic comments block (a comments_block region) in a
// "Reviews" tab or section. The block draws nothing while the page's
// comments are off or a comments widget on the page shows the thread
// (get_page_content.php), so its frame is left out then: no empty tab.

// Whether the comments block of a product page draws: the page's comments
// are on and no comments widget (a thread, not a recent list) on the page
// shows the reviews. Pure.
function pg_civ_comments_block_draws($comments_on, $has_thread_widget)
{
    return (bool)$comments_on && !$has_thread_widget;
}

// pg_civ_comments_block_draws() for page $page_id: its comment settings
// (the Preview's unsaved ones included) and its widgets (the page tree only:
// a comments widget placed inside a shared component is not seen). Null
// when there is no page (an e-mail, an unsaved Preview).
function _pg_civ_comments_block_will_draw($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return null;
    pg_widget_load('comments');
    $row = _pg_comments_widget_page_row($page_id);
    if (!is_array($row)) return null;
    $settings = pg_comments_settings(pg_comments_page_override($row, pg_comments_preview_page()));
    $widget = pg_sw_page_widget($page_id, 'comments', function ($c) { return pg_sw_widget_kind($c) === 'comments'; });
    return pg_civ_comments_block_draws(!empty($settings['enabled']), $widget !== null);
}

function _pg_civ_has_class($node, $class)
{
    $classes = (isset($node['props']['cssClass']) && is_string($node['props']['cssClass'])) ? $node['props']['cssClass'] : '';
    return in_array($class, preg_split('/\s+/', trim($classes)), true);
}

function _pg_civ_add_classes(&$node, $add)
{
    $classes = (isset($node['props']['cssClass']) && is_string($node['props']['cssClass'])) ? trim($node['props']['cssClass']) : '';
    $list = ($classes === '') ? array() : preg_split('/\s+/', $classes);
    foreach ($add as $class) {
        if (!in_array($class, $list, true)) $list[] = $class;
    }
    $node['props']['cssClass'] = implode(' ', $list);
}

function _pg_civ_attr($node, $name)
{
    foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $a) {
        if (is_array($a) && isset($a['name']) && $a['name'] === $name) return isset($a['value']) ? (string)$a['value'] : '';
    }
    return null;
}

function _pg_civ_set_attr(&$node, $name, $value)
{
    $attrs = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array();
    foreach ($attrs as &$a) {
        if (is_array($a) && isset($a['name']) && $a['name'] === $name) {
            $a['value'] = $value;
            $node['props']['_attrs'] = $attrs;
            return;
        }
    }
    unset($a);
    $attrs[] = array('name' => $name, 'value' => $value);
    $node['props']['_attrs'] = $attrs;
}

// Whether a node is a comments_block region.
function _pg_civ_is_comments_block($node)
{
    return is_array($node) && isset($node['type'], $node['props']['regionType'])
        && $node['type'] === 'region' && $node['props']['regionType'] === 'comments_block';
}

// Whether a node is bound to the payment_methods section.
function _pg_civ_is_payment_section($node)
{
    return is_array($node) && isset($node['props']['_bindings']['section'])
        && $node['props']['_bindings']['section'] === 'payment_methods';
}

// The paths (child indexes from the root) of every node $match accepts,
// outermost only.
function _pg_civ_matching_paths($node, $match, $path = array(), &$out = array())
{
    if (!is_array($node)) return $out;
    if ($match($node)) {
        $out[] = $path;
        return $out;
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) {
            _pg_civ_matching_paths($child, $match, array_merge($path, array($i)), $out);
        }
    }
    return $out;
}

function &_pg_civ_node_at(&$tree, $path)
{
    $node = &$tree;
    foreach ($path as $i) $node = &$node['children'][$i];
    return $node;
}

// A heading: an h1-h6 element of any node type.
function _pg_civ_is_heading($node)
{
    return is_array($node) && isset($node['props']['tag']) && is_string($node['props']['tag'])
        && preg_match('/^h[1-6]$/', $node['props']['tag']);
}

// The path of the tab trigger aiming at '#$pane_id' (data-bs-target or
// href), with its li / nav-item holder when it has one; null when none.
function _pg_civ_tab_trigger_path($node, $pane_id, $path = array())
{
    if (!is_array($node)) return null;
    $target = '#' . $pane_id;
    $href = (isset($node['props']['href']) && is_string($node['props']['href'])) ? $node['props']['href'] : null;
    if (_pg_civ_attr($node, 'data-bs-target') === $target || _pg_civ_attr($node, 'href') === $target || $href === $target) {
        return $path;
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) {
            $found = _pg_civ_tab_trigger_path($child, $pane_id, array_merge($path, array($i)));
            if ($found !== null) return $found;
        }
    }
    return null;
}

// The first tab trigger (data-bs-toggle tab or pill) under $node.
function &_pg_civ_first_trigger(&$node)
{
    $none = null;
    if (!is_array($node)) return $none;
    if (in_array(_pg_civ_attr($node, 'data-bs-toggle'), array('tab', 'pill'), true)) return $node;
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            $found = &_pg_civ_first_trigger($child);
            if ($found !== null) return $found;
        }
    }
    return $none;
}

function _pg_civ_remove_at(&$tree, $path)
{
    $last = array_pop($path);
    $parent = &_pg_civ_node_at($tree, $path);
    array_splice($parent['children'], $last, 1);
}

// Leaves out the frame of each comments block in a widget tree
// (_pg_civ_drop_frames()).
function _pg_civ_drop_comments_frame(&$tree)
{
    _pg_civ_drop_frames($tree, '_pg_civ_is_comments_block');
}

// Leaves out each node $match accepts with its frame, for a section that
// draws nothing: a) the tab pane holding it, its trigger and the trigger's
// li / nav-item (the first tab left opens when the pane was the open one);
// b) else the nearest element around it holding nothing else but headings
// (a "Reviews" section); c) else the node alone.
function _pg_civ_drop_frames(&$tree, $match)
{
    // Each pass removes one node with its frame; paths are read again as
    // a removal shifts the indexes after it.
    while (($paths = _pg_civ_matching_paths($tree, $match)) !== array()) {
        $path = $paths[0];
        if ($path === array()) break;
        $drop = $path;

        // a) A tab pane around it.
        for ($n = count($path) - 1; $n >= 0; $n--) {
            $ancestor_path = array_slice($path, 0, $n);
            $ancestor = _pg_civ_node_at($tree, $ancestor_path);
            if (!_pg_civ_has_class($ancestor, 'tab-pane')) continue;

            $was_active = _pg_civ_has_class($ancestor, 'active');
            $pane_id = (isset($ancestor['props']['id']) && is_scalar($ancestor['props']['id'])) ? (string)$ancestor['props']['id'] : '';
            $panes_path = array_slice($ancestor_path, 0, -1);
            _pg_civ_remove_at($tree, $ancestor_path);

            $nav_path = null;
            $trigger = ($pane_id !== '') ? _pg_civ_tab_trigger_path($tree, $pane_id) : null;
            if ($trigger !== null) {
                $holder = $trigger;
                if (count($trigger) > 0) {
                    $parent = _pg_civ_node_at($tree, array_slice($trigger, 0, -1));
                    if ((isset($parent['props']['tag']) && $parent['props']['tag'] === 'li') || _pg_civ_has_class($parent, 'nav-item')) {
                        $holder = array_slice($trigger, 0, -1);
                    }
                }
                $nav_path = array_slice($holder, 0, -1);
                _pg_civ_remove_at($tree, $holder);
            }

            if ($was_active) {
                $panes = &_pg_civ_node_at($tree, $panes_path);
                foreach ($panes['children'] as &$pane) {
                    if (!_pg_civ_has_class($pane, 'tab-pane')) continue;
                    _pg_civ_add_classes($pane, _pg_civ_has_class($pane, 'fade') ? array('show', 'active') : array('active'));
                    break;
                }
                unset($pane, $panes);
                if ($nav_path !== null) {
                    $nav = &_pg_civ_node_at($tree, $nav_path);
                    $first = &_pg_civ_first_trigger($nav);
                    if ($first !== null) {
                        _pg_civ_add_classes($first, array('active'));
                        _pg_civ_set_attr($first, 'aria-selected', 'true');
                    }
                    unset($first, $nav);
                }
            }
            if ($nav_path !== null) _pg_civ_drop_empty_tab_set($tree, $nav_path, $panes_path);
            continue 2;
        }

        // b) An element holding only headings beside it.
        if (count($path) > 0) {
            $parent_path = array_slice($path, 0, -1);
            $parent = _pg_civ_node_at($tree, $parent_path);
            $only_headings = true;
            foreach ($parent['children'] as $i => $child) {
                if ($i !== end($path) && !_pg_civ_is_heading($child)) {
                    $only_headings = false;
                    break;
                }
            }
            if ($only_headings && count($parent_path) > 0) $drop = $parent_path;
        }

        // c) The region alone, or the element of b).
        _pg_civ_remove_at($tree, $drop);
    }
}

// Takes a tab set with no tab left out of the tree: the menu at $nav_path and
// the frame at $panes_path when each is empty, then the element around the
// menu when it held nothing else.
function _pg_civ_drop_empty_tab_set(&$tree, $nav_path, $panes_path)
{
    $nav = _pg_civ_node_at($tree, $nav_path);
    if ($nav_path === array() || !empty($nav['children'])) return;

    $panes = _pg_civ_node_at($tree, $panes_path);
    $drop = array($nav_path);
    if ($panes_path !== array() && empty($panes['children']) && _pg_civ_has_class($panes, 'tab-content')) $drop[] = $panes_path;

    // The later one first, so the other's path still holds.
    usort($drop, function ($a, $b) {
        for ($i = 0; isset($a[$i], $b[$i]); $i++) {
            if ($a[$i] !== $b[$i]) return $b[$i] - $a[$i];
        }
        return count($b) - count($a);
    });
    foreach ($drop as $path) _pg_civ_remove_at($tree, $path);

    $around_path = array_slice($nav_path, 0, -1);
    if ($around_path === array()) return;
    $around = _pg_civ_node_at($tree, $around_path);
    if (empty($around['children']) && isset($around['props']['tag']) && in_array($around['props']['tag'], array('div', 'section'), true)
        && (!isset($around['props']['text']) || $around['props']['text'] === '')) {
        _pg_civ_remove_at($tree, $around_path);
    }
}

// The product starter's Details pane on a page saved before the starter
// marked it: given pg-hide-if-empty for this drawing, so a product without
// details shows no empty tab (pg_sw_finish_drop_tabs()). Only the starter's
// own pane (id civtab_…) holding nothing but the element bound to the
// product's details; one the designer changed is left as it is.
function _pg_civ_mark_details_pane(&$node)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return;

    if (_pg_civ_has_class($node, 'tab-pane')) {
        $only = (count($node['children']) === 1) ? reset($node['children']) : null;
        if (isset($node['props']['id']) && is_string($node['props']['id']) && strpos($node['props']['id'], 'civtab_') === 0
            && isset($only['props']['_bindings']['text']) && $only['props']['_bindings']['text'] === '__details') {
            _pg_civ_add_classes($node, array('pg-hide-if-empty'));
        }
        return;
    }

    foreach ($node['children'] as &$child) _pg_civ_mark_details_pane($child);
    unset($child);
}

// ── Checkout Options table ─────────────────────────────────────────────────
// A container bound to the payment_methods section (the starter's table
// body) gets one row per payment method the checkout would offer, with its
// real fee; none on: the section is left out with its tab or frame
// (_pg_civ_drop_frames()). Saved trees with a static table are untouched.

// The store's payment settings the table follows. $visitor: the methods the
// checkout would offer whoever is on the page for an order with $product
// (pg_product_payment_ways()); false asks only whether each method is on (the
// editor's canvas).
function _pg_civ_payment_settings($visitor = true, $product = array())
{
    if (!defined('ECOMMERCE') || !ECOMMERCE) return array('ecommerce' => false);
    $gateway = defined('ECOMMERCE_PAYMENT_GATEWAY') ? (string)ECOMMERCE_PAYMENT_GATEWAY : '';
    if ($visitor) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_payment_ways.php');
        $ways = pg_product_payment_ways(is_array($product) ? $product : array());
    } else {
        $ways = array_merge(array_keys(array_filter(pg_payment_builtin_switches())), array_keys(pg_payment_driver_methods(true)));
        if (defined('ERP_OPEN_ACCOUNT_PAYMENT') && ERP_OPEN_ACCOUNT_PAYMENT) $ways[] = 'On Account';
        if (in_array('Offline Payment', $ways, true) && pg_sms_code_on('cod')) $ways[] = 'Cash on Delivery';
    }
    $offered = function ($method) use ($ways) { return in_array($method, $ways, true); };
    return array(
        'ecommerce'    => true,
        'card'         => $offered('Credit/Debit Card') && $gateway !== '',
        'surcharge'    => defined('ECOMMERCE_SURCHARGE_PERCENTAGE') ? (float)ECOMMERCE_SURCHARGE_PERCENTAGE : 0.0,
        'offline'      => $offered('Offline Payment'),
        'cod'          => $offered('Cash on Delivery'),
        'installments' => ($gateway === 'Iyzipay' && defined('ECOMMERCE_IYZIPAY_INSTALLMENT')) ? (int)ECOMMERCE_IYZIPAY_INSTALLMENT : 0,
        'paypal'       => $offered('PayPal Express Checkout'),
        'iyzico'       => $offered('Pay With Iyzico'),
        'services'     => array_map('pg_payment_method_label', array_values(array_intersect(array_keys(pg_payment_driver_methods()), $ways))),
        'on_account'   => $offered('On Account'),
    );
}

// The table's rows from the settings, each array(method, description, fee).
// Only the card carries a fee: the surcharge the checkout adds to a card
// payment ("0%" when none); every other fee cell stays empty rather than
// naming a figure the store never set. Pure.
function pg_civ_payment_method_rows($s)
{
    $rows = array();
    if (empty($s['ecommerce'])) return $rows;
    if (!empty($s['card'])) {
        $pct = isset($s['surcharge']) ? max(0.0, (float)$s['surcharge']) : 0.0;
        $pct = rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.');
        $rows[] = array(lang('Credit/Debit Card'), lang('Pay securely by card'),
            lang(array('string' => '{var:1}%', 'vars' => array($pct))));
        $count = isset($s['installments']) ? (int)$s['installments'] : 0;
        if ($count >= 2) {
            $rows[] = array(lang('Installments'),
                lang(array('string' => 'Up to {var:1} installments by card', 'vars' => array($count))), '');
        }
    }
    if (!empty($s['offline'])) {
        $rows[] = array(lang('Bank Transfer / EFT'), lang('A direct transfer to our bank account'), '');
    }
    if (!empty($s['cod'])) {
        $rows[] = array(lang('Cash on Delivery'), lang('Pay when your order is delivered'), '');
    }
    if (!empty($s['paypal'])) {
        $rows[] = array(lang('PayPal'), lang('Pay with your PayPal account'), '');
    }
    if (!empty($s['iyzico'])) {
        $rows[] = array(lang('iyzico'), lang('Pay with your iyzico account'), '');
    }
    foreach (isset($s['services']) ? (array)$s['services'] : array() as $service) {
        $rows[] = array($service, lang('You pay on the payment service\'s own page'), '');
    }
    if (!empty($s['on_account'])) {
        $rows[] = array(lang('On account'), lang('Charged to your customer account'), '');
    }
    return $rows;
}

// Sets the text of the first content node in $node (the node itself when
// it holds none); false when there is none.
function _pg_civ_set_first_text(&$node, $text)
{
    if (!is_array($node)) return false;
    if (isset($node['type']) && $node['type'] === 'content') {
        $node['props']['text'] = $text;
        return true;
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            if (_pg_civ_set_first_text($child, $text)) return true;
        }
        unset($child);
    }
    return false;
}

// One table row: a copy of $template (the section's first row, so the
// designer's look stays) with each cell's text set, or a plain row of
// three cells when there is no row to copy. Pure.
function _pg_civ_payment_row($template, $values)
{
    $cell = function ($text, $class) {
        return array('type' => 'semantic', 'props' => array('tag' => 'td', 'cssClass' => $class), 'children' => array(
            array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => $text, 'cssClass' => 'mb-0'), 'children' => array()),
        ));
    };
    if (!is_array($template) || empty($template['children']) || !is_array($template['children'])) {
        return array('type' => 'semantic', 'props' => array('tag' => 'tr', 'cssClass' => ''), 'children' => array(
            $cell(h($values[0]), ''), $cell(h($values[1]), ''), $cell(h($values[2]), 'text-end'),
        ));
    }
    $row = $template;
    unset($row['id']);
    foreach ($row['children'] as $i => &$td) {
        $text = isset($values[$i]) ? h($values[$i]) : '';
        if (!_pg_civ_set_first_text($td, $text)) {
            $td['children'] = array(array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => $text, 'cssClass' => 'mb-0'), 'children' => array()));
        }
    }
    unset($td);
    return $row;
}

// Fills every payment_methods section of a widget tree with $rows
// (pg_civ_payment_method_rows()); with no rows, leaves each out with its
// frame. Pure.
function _pg_civ_fill_payment_methods(&$tree, $rows)
{
    if (!is_array($tree)) return;
    if (!$rows) {
        _pg_civ_drop_frames($tree, '_pg_civ_is_payment_section');
        return;
    }
    foreach (_pg_civ_matching_paths($tree, '_pg_civ_is_payment_section') as $path) {
        $section = &_pg_civ_node_at($tree, $path);
        $template = null;
        foreach ((isset($section['children']) && is_array($section['children'])) ? $section['children'] : array() as $child) {
            if (is_array($child) && isset($child['props']['tag']) && $child['props']['tag'] === 'tr') {
                $template = $child;
                break;
            }
        }
        $section['children'] = array();
        foreach ($rows as $values) $section['children'][] = _pg_civ_payment_row($template, $values);
        unset($section);
    }
}

/**
 * The inline script that hands a product group's variants to
 * pg_civ_variants.js. Tags and ampersands in the JSON are written as \u
 * escapes, so a description holding "</script>" cannot end the script.
 *
 * @param array $variant_data
 * @return string
 */
function pg_civ_variants_script($variant_data)
{
    return '<script>window.pgCivVariants = window.pgCivVariants || [];'
        . 'window.pgCivVariants.push(' . json_encode($variant_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ');'
        . '</script>';
}

/**
 * The most the quantity box of a designed product page lets through, for the
 * product the page is drawn with and for each variant the visitor can pick:
 * the widget's own maximum, else the stock of a product that tracks stock
 * and takes no back orders, else none. Never under the box's minimum.
 *
 * @param int        $configured the widget's quantity_max, 0 when not set
 * @param int        $min        the box's minimum
 * @param array|null $product    inventory, inventory_quantity, backorder
 * @return int 0 = no limit
 */
function _civ_quantity_limit($configured, $min, $product)
{
    $limit = (int)$configured;
    if ($limit <= 0 && $product && !empty($product['inventory']) && empty($product['backorder'])) {
        $limit = (int)$product['inventory_quantity'];
    }
    return $limit > 0 ? max($limit, (int)$min) : 0;
}

/**
 * Why a quantity posted from a designed product page does not fit the least
 * and the most the widget is set to; '' when it does. The box is a text box,
 * so the browser holds neither. The stock is checked by the caller. Pure.
 *
 * @param int        $quantity
 * @param array|null $cfg the widget's config: quantity_min, quantity_max (0 = not set)
 * @return string
 */
function pg_civ_quantity_refusal($quantity, $cfg)
{
    $min = max(1, (int)($cfg['quantity_min'] ?? 0));
    $max = _civ_quantity_limit($cfg['quantity_max'] ?? 0, $min, null);
    if ((int)$quantity < $min) {
        return lang(array('string' => 'The smallest quantity you can order is {var:1}.', 'vars' => array($min)));
    }
    if (($max > 0) && ((int)$quantity > $max)) {
        return lang(array('string' => 'The largest quantity you can order is {var:1}.', 'vars' => array($max)));
    }
    return '';
}

// ============================================================================
// Render a catalog_item_view system widget — single product detail.
//
// Companion to _render_system_widget_catalog_listing: the listing's
// ^^__detail_url^^ token links here (path-style: /page_name/product_slug).
// This renderer resolves the product from the current URL and applies tokens
// to the loop_area template ONCE (no iteration).
//
// URL resolution (in priority order):
//   a. Path-style: $_GET['page'] = 'page_name/product_address_name'
//      → product_address_name is extracted from path after first '/'.
//      Matches how catalog_listing builds its ^^__detail_url^^ links.
//   b. Query param: ?pid=N → direct product ID lookup (fallback / testing).
//
// Tokens (loop_area template + static portion):
//   All tokens from _render_system_widget_catalog_listing, PLUS:
//   ^^__not_found_message^^        — configured message when product not found; '' when found
//   ^^__gallery_image_1^^  — first extra gallery image URL (products_images_xref row 1)
//   ^^__gallery_image_2^^  — …row 2
//   ^^__gallery_image_3^^, ^^__gallery_image_4^^, ^^__gallery_image_5^^
//   The rating (^^__rating_avg^^, ^^__rating_count^^) is in the variant
//   payload too. "Show only when" has_rating / no_rating / can_notify is
//   resolved after the product is read (the tree is drawn before): the state
//   that does not fit is cut, unless the variant script is on the page and
//   the variants differ in it; then both states stay, the one that is off
//   hidden, and the script shows the state of the variant picked
//   (_pg_catalog_variant_flags_keep()). can_notify: the product can be asked
//   for when back in stock; a field bound to stock_notify_email and a button
//   bound to stock_notify post the form printed after the widget's own
//   (stock_notify.php) and take can_notify when they have no flag of their
//   own (_pg_catalog_stock_notify_control()).
//
// Config (system_region_config) keys:
//   product_group_id   int     0 = no group filter; >0 = restrict to this group (security)
//   not_found_message  string  shown via ^^__not_found_message^^ when product missing
//
function _render_system_widget_catalog_item_view($product_group_id, $tree_json, $widget_id, $cfg = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_donation_box.php');
    $product_group_id = (int)$product_group_id;  // 0 = no group filter
    $widget_id        = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    $_civ_classic = !empty($cfg['classic_page']);
    if ($_civ_classic) require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_classic_page.php');
    // An add sent back with a refusal: the Messages node empties it below.
    $_civ_sent_back = $_SESSION['software']['liveforms']['catalog_detail'][0] ?? null;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_page_refused.php');
    $_civ_typed_back = pg_product_page_typed($_civ_sent_back);
    // A set drawn at its own address opens on the variant that was sent back.
    $_civ_kept_first = ($_civ_typed_back['product_id'] > 0) ? "(products.id = '" . $_civ_typed_back['product_id'] . "') DESC, " : '';

    // ── Config resolution ─────────────────────────────────────────────────
    $not_found_message = (isset($cfg['not_found_message']) && is_string($cfg['not_found_message']) && $cfg['not_found_message'] !== '')
                            ? $cfg['not_found_message'] : (string)lang('No products found.');
    // next_page_id: where to redirect after a successful add-to-cart submit.
    // 0 / empty → back to this product page with ?cart_added (the form's
    // next_url), where pg_sw_cart_toast_script() says it worked and links to
    // the cart. Legacy alias `cart_page_id` accepted for forward-compat with
    // any saved configs that used the older name.
    $next_page_id = 0;
    if (isset($cfg['next_page_id']) && (int)$cfg['next_page_id'] > 0) {
        $next_page_id = (int)$cfg['next_page_id'];
    } elseif (isset($cfg['cart_page_id']) && (int)$cfg['cart_page_id'] > 0) {
        $next_page_id = (int)$cfg['cart_page_id'];
    }

    // ── Pre-process: action/value binding pass ────────────────────────────
    // Bindings on btn / input nodes need product context (default_quantity,
    // inventory + backorder for max). The full product fetch happens further
    // down with the complete column set; here we run a lightweight lookup so
    // the binding pass can mutate `tree_json` BEFORE the main decode + split
    // sees it. Mutating the JSON is cheaper than refactoring the entire
    // render pipeline to push product lookup above tree split.
    $_civ_pre_addr = '';
    $_civ_pre_pid  = 0;
    $_civ_page_full = isset($_GET['page']) ? (string)$_GET['page'] : '';
    if ($_civ_page_full !== '') {
        $_civ_slash = mb_strpos($_civ_page_full, '/', 0, 'UTF-8');
        if ($_civ_slash !== false) {
            $_civ_seg = mb_substr($_civ_page_full, $_civ_slash + 1, null, 'UTF-8');
            $_civ_next = mb_strpos($_civ_seg, '/', 0, 'UTF-8');
            if ($_civ_next !== false) $_civ_seg = mb_substr($_civ_seg, 0, $_civ_next, 'UTF-8');
            $_civ_seg = urldecode(trim($_civ_seg));
            if ($_civ_seg !== '' && strlen($_civ_seg) <= 200) $_civ_pre_addr = $_civ_seg;
        }
    }
    if ($_civ_pre_addr === '' && isset($_GET['pid']) && (int)$_GET['pid'] > 0) {
        $_civ_pre_pid = (int)$_GET['pid'];
    }
    $_civ_pre_p = null;
    // The classic page opens any group by its address, before a product.
    $_civ_classic_item  = ($_civ_classic && $_civ_pre_addr !== '') ? pg_classic_page_item() : null;
    $_civ_classic_group = $_civ_classic_item ? $_civ_classic_item['group_id'] : 0;
    if ($_civ_pre_addr !== '') {
        $_civ_pre_p = $_civ_classic_group ? null : db_item(
            "SELECT id, inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, backorder, default_quantity, shippable, recurring, price, selection_type
             FROM products WHERE enabled = 1 AND address_name = '" . e($_civ_pre_addr) . "' LIMIT 1"
        );
        // Select-group fallback — same logic as the main fetch below, but
        // with the lightweight column set the bindings context needs.
        if (!$_civ_pre_p) {
            $_civ_grp_id = $_civ_classic_group ?: _civ_select_group_id($_civ_pre_addr);
            if ($_civ_grp_id > 0) {
                $_civ_pre_p = db_item(
                    "SELECT products.id, products.inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity,
                            products.backorder, products.default_quantity, products.shippable,
                            products.recurring, products.price, products.selection_type
                     FROM products
                     INNER JOIN products_groups_xref pgx ON pgx.product = products.id
                     WHERE products.enabled = 1
                       AND pgx.product_group = '$_civ_grp_id'
                     ORDER BY {$_civ_kept_first}pgx.sort_order ASC, products.id ASC
                     LIMIT 1"
                );
            }
        }
    } elseif ($_civ_pre_pid > 0) {
        $_civ_pre_p = db_item(
            "SELECT id, inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, backorder, default_quantity, shippable, recurring, price, selection_type
             FROM products WHERE enabled = 1 AND id = '" . (int)$_civ_pre_pid . "' LIMIT 1"
        );
    }
    $_civ_pre_tree = json_decode($tree_json, true);
    // The catalog page a classic layout's sidebar, and a list of the
    // product's keywords, search and browse.
    $_civ_catalog = (strpos((string)$tree_json, 'search_form') !== false || strpos((string)$tree_json, '"group_tree"') !== false
                     || strpos((string)$tree_json, '"keywords"') !== false || strpos((string)$tree_json, '"product.keywords"') !== false)
        ? _civ_catalog_page($cfg, _pg_sw_current_page_id()) : null;
    $_civ_search_form = $_civ_catalog ? 'pg-civ-search-' . $widget_id : '';
    // The id of the back-in-stock form, '' while the requests have no table.
    static $_civ_notify_seq = 0;
    $_civ_notify_form = pg_stock_notify_ready() ? 'pg-stock-notify-' . (++$_civ_notify_seq) : '';
    if (is_array($_civ_pre_tree)) {
        // Quantity context — config overrides win, product fallbacks otherwise.
        //   min (default 1)    : cfg.quantity_min  > 0
        //   max (default auto) : _civ_quantity_limit()
        //   default (start val): cfg.quantity_default > 0
        //                        else products.default_quantity > 0
        //                        else 1
        $_civ_min_cfg = isset($cfg['quantity_min'])     ? (int)$cfg['quantity_min']     : 0;
        $_civ_max_cfg = isset($cfg['quantity_max'])     ? (int)$cfg['quantity_max']     : 0;
        $_civ_def_cfg = isset($cfg['quantity_default']) ? (int)$cfg['quantity_default'] : 0;
        $_civ_min     = $_civ_min_cfg > 0 ? $_civ_min_cfg : 1;
        $_civ_max     = _civ_quantity_limit($_civ_max_cfg, $_civ_min, $_civ_pre_p);
        if ($_civ_def_cfg > 0) {
            $_civ_default = $_civ_def_cfg;
        } elseif ($_civ_pre_p && (int)$_civ_pre_p['default_quantity'] > 0) {
            $_civ_default = (int)$_civ_pre_p['default_quantity'];
        } else {
            $_civ_default = 1;
        }
        // Recipient context — site needs multi-recipient mode AND product
        // must be shippable for the recipient picker bindings to render.
        // Otherwise _civ_should_skip_node strips them from the tree.
        $_civ_multi_recip = (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING == true
                             && defined('ECOMMERCE_RECIPIENT_MODE') && ECOMMERCE_RECIPIENT_MODE == 'multi-recipient'
                             && $_civ_pre_p && !empty($_civ_pre_p['shippable']));
        $_civ_recip_opts = ($_civ_multi_recip && function_exists('get_recipient_options'))
                                ? get_recipient_options(false) : array();
        // Carousel gallery — main image + xref images. The path prefix matches
        // legacy templates (OUTPUT_PATH for visitor-facing URLs). Empty file
        // names are filtered out so the carousel doesn't render broken slides.
        $_civ_gallery   = array();
        $_civ_pictures  = array();
        if ($_civ_pre_p) {
            $_civ_pid       = (int)$_civ_pre_p['id'];
            $_civ_path      = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
            $_civ_main_img  = db_value("SELECT image_name FROM products WHERE id = '$_civ_pid' LIMIT 1");
            // The pictures whose file was not deleted, asked once: the tokens
            // of the same product below read them too.
            $_civ_pictures[$_civ_pid] = pg_shop_item_pictures($_civ_main_img, pg_shop_gallery($_civ_pid));
            $_civ_gallery[] = pg_product_picture_url($_civ_pictures[$_civ_pid]['image_name'], $_civ_path);
            foreach ($_civ_pictures[$_civ_pid]['gallery'] as $_civ_extra_img) {
                $_civ_gallery[] = pg_product_picture_url($_civ_extra_img, $_civ_path);
            }
            $_civ_gallery = array_values(array_filter($_civ_gallery, 'strlen'));
        }
        // Per-widget messages — inject/scope BEFORE binding pass so any
        // existing messages node gets formName='catalog_detail' and legacy
        // trees missing one get an auto-prepended fallback.
        _pg_inject_messages_node($_civ_pre_tree, 'catalog_detail');

        _apply_catalog_item_view_bindings($_civ_pre_tree, array(
            'min_quantity'           => $_civ_min,
            'default_quantity'       => $_civ_default,
            'max_quantity'           => $_civ_max,
            'multi_recipient_active' => $_civ_multi_recip,
            'gallery'                => $_civ_gallery,
            // The favourite heart, as in the listing.
            'wishlist_ready'         => pg_wishlist_ready(),
            'wishlist_preview'       => (bool)pg_sw_preview_overrides(),
            // The back-in-stock form the field and the button belong to.
            'stock_notify_form'      => $_civ_notify_form,
            'stock_notify_sms'       => ($_civ_notify_form !== '') && pg_stock_notify_phone_asked(),
            'stock_notify_email'     => pg_preview_as_viewer()['signed_in'] ? pg_preview_as_viewer()['email'] : pg_stock_notify_typed_email(),
            // A classic layout's search form (_civ_search_form_node()).
            'search_form_id'         => $_civ_search_form,
            'search_param'           => $_civ_catalog ? $_civ_catalog['param'] : '',
            'classic_page'           => $_civ_classic,
        ));
        $_civ_remuxed = json_encode($_civ_pre_tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($_civ_remuxed !== false) $tree_json = $_civ_remuxed;
    }

    // Decode + split the widget tree into static + loop-template halves.
    // The loop_area renders ONCE (single product). Matches form_item_view pattern.
    $tree_decoded = json_decode($tree_json, true);
    if (!is_array($tree_decoded)) return '';
    // Per-widget messages safety net — auto-prepends a Messages content node
    // if the designer hasn't placed one. Same scope the pre-binding pass above
    // sets: passing '' here left the node unscoped whenever that pass did not
    // run, and the detail page then showed every message the session carried
    // rather than its own.
    _pg_inject_messages_node($tree_decoded, 'catalog_detail');
    // How often a subscription is charged, above Add to Cart of a layout
    // that says it nowhere.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/renewal_words.php');
    pg_renewal_place_product($tree_decoded);
    // A layout's currency choice (a currency_id control): the visitor's
    // currencies, by their own form after the widget's.
    $_civ_currencies = array();
    if (strpos((string)$tree_json, 'currency_id') !== false) {
        pg_widget_load('cart');
        $_civ_currencies = pg_sw_currency_rows();
        pg_sw_currency_picker($tree_decoded, $widget_id, $_civ_currencies, defined('VISITOR_CURRENCY_ID') ? (int)VISITOR_CURRENCY_ID : 0);
    }
    // The comments block draws nothing while the page's comments are off or
    // a comments widget on the page shows the reviews: its tab or section
    // is left out with it. No page (an e-mail, an unsaved Preview): as it is.
    // The Checkout Options table: the payment methods the checkout would offer
    // for this product, or the section left out with its tab when none is.
    if (_pg_civ_matching_paths($tree_decoded, '_pg_civ_is_payment_section')) {
        _pg_civ_fill_payment_methods($tree_decoded, pg_civ_payment_method_rows(_pg_civ_payment_settings(true, $_civ_pre_p)));
    }
    $_civ_ctx = pg_sw_render_context();
    if (_pg_civ_comments_block_will_draw(isset($_civ_ctx['page_id']) ? $_civ_ctx['page_id'] : 0) === false) {
        _pg_civ_drop_comments_frame($tree_decoded);
    }
    _pg_civ_mark_details_pane($tree_decoded);
    // "Show only when" has_rating / no_rating / can_notify: the tree is drawn
    // before the product is read, so the elements are marked here and kept
    // or cut once the product is known (below). Another widget's flag stays
    // drawn.
    // quantity_asked: the quantity box, which gives way to an amount box for a
    // donation without a price.
    pg_product_quantity_condition($tree_decoded);
    _pg_sw_mark_visibility($tree_decoded, array('has_rating', 'no_rating', 'can_notify', 'is_bundle', 'has_bundle_saving', 'quantity_asked'));
    // A classic layout's conditions (pg_civ_layout_flags()) likewise.
    _pg_sw_mark_visibility($tree_decoded, array_merge(array_keys(pg_civ_layout_flags(false, 0, 1, false, '')), array('has_keywords', 'has_currency_choice', 'no_currency_choice')));
    // The boxes the variant script redraws for the variant picked: the
    // quantity prices and the attributes (_civ_list_part_html()).
    foreach (array_keys(_civ_list_part_marks()) as $_civ_list_source) _civ_list_part_mark($tree_decoded, $_civ_list_source);
    $split = _split_widget_tree($tree_decoded);

    // Without a product the layout drawn below is thrown away for the message
    // area alone, and its Messages node has used up the refusal of the Add to
    // Cart that sent the buyer back here: kept for that area.
    $_civ_refusal = '';
    if (!$_civ_pre_p && !pg_sw_messages_held_back()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php');
        $_civ_refusal = pg_catalog_refusal_pending($_SESSION['software']['liveforms']['catalog_detail'][0] ?? null);
    }

    if ($split['loop_children'] === null) {
        // No loop_area → render the whole tree as the per-product template.
        $loop_template = trim(_render_tree_node($tree_decoded, 0, 0));
        $static_html   = '';
    } else {
        $loop_template = '';
        foreach ($split['loop_children'] as $child) {
            $loop_template .= _render_tree_node($child, 0, 0);
        }
        $loop_template = trim($loop_template);
        $static_html   = trim(_render_tree_node($split['static_tree'], 0, 0));
    }

    // ── Resolve the product from URL ──────────────────────────────────────
    // Primary: path-style /page_name/product_address_name
    //   When catalog_listing links to a detail page via detail_url_prefix, the
    //   full URL is /<page_name>/<product_address_name>. The router resolves the
    //   page by the leading segment and stores the full path in $_GET['page'],
    //   so we strip the page segment (everything before the first '/') and
    //   URL-decode the remainder to get the product address_name.
    // Fallback: ?pid=N for direct integer product ID access (testing / deep links).
    $product_address_name = '';
    $product_id_direct    = 0;

    $page_slug_full = isset($_GET['page']) ? (string)$_GET['page'] : '';
    if ($page_slug_full !== '') {
        $slash_pos = mb_strpos($page_slug_full, '/', 0, 'UTF-8');
        if ($slash_pos !== false) {
            $segment = mb_substr($page_slug_full, $slash_pos + 1, null, 'UTF-8');
            // Strip any further path segments — keep only the first after the page name.
            $next_slash = mb_strpos($segment, '/', 0, 'UTF-8');
            if ($next_slash !== false) $segment = mb_substr($segment, 0, $next_slash, 'UTF-8');
            $segment = urldecode(trim($segment));
            if ($segment !== '' && strlen($segment) <= 200) {
                $product_address_name = $segment;
                // The product named here answers for the segment (a 404 of
                // its own when it is not there).
                pg_sw_segment_read(true);
            }
        }
    }
    if ($product_address_name === '' && isset($_GET['pid']) && (int)$_GET['pid'] > 0) {
        $product_id_direct = (int)$_GET['pid'];
    }

    // ── Fetch the product row ─────────────────────────────────────────────
    // Group filter is applied as a subquery (no additional SELECT columns needed).
    $group_filter = '';
    if ($product_group_id > 0) {
        $group_filter = "AND products.id IN (
                            SELECT product FROM products_groups_xref
                            WHERE product_group = '" . (int)$product_group_id . "'
                         )";
    }

    // Track whether the URL slug actually matched a product_group (display_
    // type=select). When TRUE, $p points to the FIRST product in the group
    // (the visitor's "default variant") so the page renders something
    // sensible while the variant chooser UI is being built. The token map
    // also flips $is_select_group so designer templates can branch on it
    // (e.g. show attribute pickers only when the route is a group).
    $is_select_group         = false;
    $select_group_id         = 0;
    $select_group_name       = '';
    $select_group_short_desc = '';
    $select_by_address       = false;

    $_civ_rating_cols = _pg_catalog_rating_columns(pg_reviews_ready());
    // The AI marks of the product's texts (^^__ai_generated^^), read only
    // where the upgrade added the column.
    $_civ_ai_col = pg_ai_fields_ready('product') ? ', products.ai_fields' : '';
    // The pre-order's columns and the payment schedule's.
    $_civ_preorder_cols = pg_preorder_select_sql('products', pg_product_preorder_ready()) . pg_renewal_product_select_sql('products');

    $_civ_columns = "products.id, products.name, products.address_name,
         products.short_description, products.full_description,
         products.details, products.code,
         products.price, products.selection_type, products.image_name, products.timestamp,
         products.inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, products.backorder,
         products.out_of_stock_message,
         products.mpn, products.gtin, products.brand, products.weight,
         products.shippable, products.taxable, products.reward_points,
         products.seo_score, $_civ_rating_cols$_civ_ai_col$_civ_preorder_cols,
         products.custom_field_1, products.custom_field_2,
         products.custom_field_3, products.custom_field_4,
         " . pg_product_day_added_select_sql() . "
         " . pg_sw_entity_select('product', 'products');

    $p = null;
    if ($product_address_name !== '') {
        $p = $_civ_classic_group ? null : db_item(
            "SELECT
                 $_civ_columns
             FROM products
             WHERE products.enabled = 1
               AND products.address_name = '" . e($product_address_name) . "'
               $group_filter
             LIMIT 1"
        );
        // ── Branch A: URL slug matched a PRODUCT directly ────────────────
        // If that product is a member of a display_type='select' group,
        // we ALSO activate the variant chooser — pre-selecting the URL's
        // product as the default. This lets the visitor land on a deep
        // product link (e.g. /urun/Mocha-Office-Chair) AND still get the
        // attribute selectors for switching to siblings (Yeşil / Turuncu)
        // without losing context.
        // The classic page shows a variant at its own address alone.
        if ($p && !$_civ_classic) {
            $_pg_owning_group = db_item(
                "SELECT pg.id, pg.name, pg.short_description
                 FROM product_groups pg
                 INNER JOIN products_groups_xref pgx ON pgx.product_group = pg.id
                 WHERE pgx.product = '" . (int)$p['id'] . "'
                   AND pg.enabled = 1
                   AND pg.display_type = 'select'
                 LIMIT 1"
            );
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
            if (is_array($_pg_owning_group) && !pg_catalog_group_closed($_pg_owning_group['id'])) {
                $is_select_group         = true;
                $select_group_id         = (int)$_pg_owning_group['id'];
                $select_group_name       = (string)$_pg_owning_group['name'];
                $select_group_short_desc = (string)$_pg_owning_group['short_description'];
            }
        }
        // ── Branch B: URL slug matched a SELECT GROUP ────────────────────
        // No product hit — try resolving the slug as a select-type
        // product_group. The visitor is on /<detail-page>/<group-slug>
        // because catalog_listing's group card linked here. We pull the
        // group's first enabled product as the default representative
        // (sorted by xref.sort_order — designer-controlled "starts on"
        // variant) so price/image/etc. tokens have real values to render.
        if (!$p) {
            $_pg_grp_row = db_item(
                "SELECT id, name, short_description
                 FROM product_groups
                 WHERE " . ($_civ_classic_group ? "id = '$_civ_classic_group'" : "address_name = '" . e($product_address_name) . "'
                   AND enabled = 1
                   AND display_type = 'select'") . "
                 LIMIT 1"
            );
            if (is_array($_pg_grp_row)) {
                $is_select_group         = true;
                $select_by_address       = true;
                $select_group_id         = (int)$_pg_grp_row['id'];
                $select_group_name       = (string)$_pg_grp_row['name'];
                $select_group_short_desc = (string)$_pg_grp_row['short_description'];
                // Default variant = first enabled product in this group
                // ordered by xref.sort_order. Designer can change which
                // variant lands as default by editing sort_order in the
                // group's product list.
                $p = db_item(
                    "SELECT
                         $_civ_columns
                     FROM products
                     INNER JOIN products_groups_xref pgx ON pgx.product = products.id
                     WHERE products.enabled = 1
                       AND pgx.product_group = '" . $select_group_id . "'
                     ORDER BY {$_civ_kept_first}pgx.sort_order ASC, products.id ASC
                     LIMIT 1"
                );
                // The classic page shows a group without a product too: its words alone.
                if (!$p && $_civ_classic_group) $p = pg_classic_page_no_product($_civ_columns);
            }
        }
    } elseif ($product_id_direct > 0) {
        $p = db_item(
            "SELECT
                 $_civ_columns
             FROM products
             WHERE products.enabled = 1
               AND products.id = '" . (int)$product_id_direct . "'
               $group_filter
             LIMIT 1"
        );
    }

    // What only pages closed to the visitor list is not there: the set when
    // the address names one, the product otherwise.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
    if ($p && (($select_group_id > 0 && $select_by_address) ? pg_catalog_group_closed($select_group_id) : pg_catalog_product_closed($p['id']))) {
        $p = null;
        $is_select_group         = false;
        $select_group_id         = 0;
        $select_group_name       = '';
        $select_group_short_desc = '';
    }

    // Tell visitor tracking which product this system widget resolved. The
    // three branches above all land here, so a slug hit, a select-group
    // default variant and a direct ?pid= are all recorded the same way.
    // Pages built with the visual designer are page_type 'standard', so the
    // legacy catalog detail hook never fires for them.
    if (is_array($p) && !empty($p['id'])) {
        // A classic page's group is noted as one where its address is read.
        if (!$_civ_classic_group) pg_track_content('product', $p['id']);

        // Its pictures whose file was not deleted.
        if (!isset($_civ_pictures[(int)$p['id']])) {
            $_civ_pictures[(int)$p['id']] = pg_shop_item_pictures($p['image_name'], pg_shop_gallery($p['id']));
        }
        $p['image_name'] = $_civ_pictures[(int)$p['id']]['image_name'];
        pg_shop_pictures_note(array($p['id']), $p);
    }

    // The classic page's words and status for what its address does not show.
    if ($_civ_classic_item && $_civ_classic_item['refusal'] !== '') {
        $_civ_answer = pg_classic_page_refused($_civ_classic_item['refusal'], $tree_json);
        if ($_civ_answer !== null) return $_civ_answer;
    }
    // The address named a product that is not there: a 404, not the page.
    // A catalog listing on the same page reads the segment first (a group
    // it drills into) and answers for it.
    if (!$p && ($product_address_name !== '' || $product_id_direct > 0)) {
        $asked = true;
        foreach (pg_sw_page_widgets(_pg_sw_current_page_id()) as $w) {
            if (isset($w['cfg']['regionType']) && $w['cfg']['regionType'] === 'catalog_listing') {
                $asked = false;
                break;
            }
        }
        if ($asked) pg_sw_item_missing(true);
        elseif ($product_address_name !== '') pg_sw_catalog_left('catalog_item_view');
    }
    // The bare product page asked for none: noindex (pg_sw_item_view_bare()),
    // or the classic page's answer on a page converted from that type.
    if (!$p && $product_address_name === '' && $product_id_direct === 0 && pg_sw_request_segment() === '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/converted_page.php');
        $converted_answer = ($_civ_classic && ($_GET['from'] ?? '') !== 'control_panel') ? pg_classic_page_refused('missing', $tree_json) : pg_converted_bare_item_answer('catalog_item_view');
        if ($converted_answer !== null) return $converted_answer;
        pg_sw_item_view_bare(true);
    }

    $base_path       = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $currency_symbol = defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '$';

    // ── Variant chooser (select-type product groups) ─────────────────────
    // When the URL slug pointed at a display_type='select' product_group,
    // build:
    //   • $variant_picker_html — one <select> per shared attribute (e.g.
    //     "Renk: [Mocha/Yeşil/Turuncu]"). Backend stamps onchange handlers
    //     that the JS init wires to the variant-switching logic.
    //   • $variant_data — JS-side payload listing every product in the group
    //     with its attribute combination + a minimal field map so the JS
    //     can find "the product matching the chosen attribute combination"
    //     and update bound elements without a server round-trip.
    //
    // Strategy: data is preloaded (no AJAX needed for basic fields), but
    // when the visitor picks a complete combination, the JS ALSO calls
    // /api.php?action=get_product to refresh stock + computed fields like
    // price_formatted. This balances first-paint speed with stock accuracy.
    $variant_picker_html = '';
    $variant_data        = array();
    $variant_attr_count  = 0;
    // Pre-load offer-driven discounted prices once. Returns
    // [product_id => discounted_price_in_cents] for every product that
    // currently qualifies for an order-scope offer. We use this to compute
    // both the SSR price tokens (so the first paint shows the discount)
    // AND the per-variant payload (so JS can show the right strike-through
    // when the visitor switches variants).
    $_civ_disc_prices = pg_page_offer_prices();
    if ($is_select_group && $select_group_id > 0) {
        // Pull every enabled product in the group along with their
        // attribute → option assignments, without the attributes a product
        // can have several of: they are no choice. One JOIN-rich query keeps
        // it to a single round-trip.
        $_civ_var_rating_cols = _pg_catalog_rating_columns(pg_reviews_ready(), 'product_');
        $_civ_preorder_today = pg_preorder_today();
        $_civ_var_rows = db_items(
            "SELECT
                 products.id            AS product_id,
                 products.name          AS product_name,
                 products.address_name  AS product_address,
                 products.short_description AS product_short_desc,
                 products.full_description  AS product_full_desc,
                 products.details       AS product_details,
                 products.price         AS product_price_cents,
                 products.selection_type AS product_selection_type,
                 products.image_name    AS product_image,
                 products.inventory     AS product_inv,
                 " . pg_stock_web_sql() . " AS product_inv_qty,
                 products.backorder     AS product_backorder,
                 products.out_of_stock_message AS product_oos_msg,
                 products.mpn           AS product_mpn,
                 products.gtin          AS product_gtin,
                 products.brand         AS product_brand,
                 products.weight        AS product_weight,
                 products.length        AS product_length,
                 products.width         AS product_width,
                 products.height        AS product_height,
                 products.shippable     AS product_shippable,
                 products.custom_field_1 AS product_cf1,
                 products.custom_field_2 AS product_cf2,
                 products.custom_field_3 AS product_cf3,
                 products.custom_field_4 AS product_cf4,
                 $_civ_var_rating_cols$_civ_preorder_cols,
                 pa.id          AS attr_id,
                 pa.name        AS attr_name,
                 pa.label       AS attr_label,
                 pao.id         AS option_id,
                 pao.label      AS option_label,
                 pao.sort_order AS option_sort
             FROM products
             INNER JOIN products_groups_xref pgx ON pgx.product = products.id
             LEFT JOIN products_attributes_xref pax ON pax.product_id = products.id" . pg_product_attribute_several_sql('pax.attribute_id') . "
             LEFT JOIN product_attributes        pa  ON pa.id  = pax.attribute_id
             LEFT JOIN product_attribute_options pao ON pao.id = pax.option_id
             WHERE products.enabled = 1
               AND pgx.product_group = '" . (int)$select_group_id . "'
             ORDER BY pgx.sort_order ASC, products.id ASC, pa.id ASC, pao.sort_order ASC"
        );

        // Re-key into:
        //   $vproducts[pid] = ['name'=>…, 'fields'=>[…], 'attrs'=>[attr_id=>option_id]]
        //   $vattrs[attr_id] = ['label'=>…, 'options'=>[option_id=>label, …]]
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_screens.php');
        $_civ_customer_quantity = pg_customer_quantity_labels(is_array($_civ_var_rows) ? array_column($_civ_var_rows, 'product_id') : array());
        $vproducts = array();
        $vattrs    = array();
        $_civ_looks = array();
        $_civ_option_sort = array();
        // The variants' pictures whose file was not deleted, main and gallery,
        // asked once for all of them.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
        $_civ_var_covers = array();
        foreach (is_array($_civ_var_rows) ? $_civ_var_rows : array() as $_vr) {
            $_civ_var_covers[(int)$_vr['product_id']] = array('id' => (int)$_vr['product_id'], 'image_name' => (string)$_vr['product_image']);
        }
        $_civ_var_more = pg_product_more_images(array_keys($_civ_var_covers));
        $_civ_var_covers = pg_product_rows_pictures_shown($_civ_var_covers, 'image_name', $_civ_var_more);
        foreach (is_array($_civ_var_rows) ? $_civ_var_rows : array() as $_vi => $_vr) {
            $_civ_var_rows[$_vi]['product_image'] = $_civ_var_covers[(int)$_vr['product_id']]['image_name'];
        }
        if (is_array($_civ_var_rows)) {
            pg_market_prices_read(array_unique(array_column($_civ_var_rows, 'product_id')));
            pg_withdrawal_exempt_products(array_column($_civ_var_rows, 'product_id'));
            foreach ($_civ_var_rows as $_vr) {
                $_pid = (int)$_vr['product_id'];
                if (!isset($vproducts[$_pid])) {
                    // Apply offer-driven discount when this product has an
                    // active order-scope offer. $_civ_disc_prices is keyed
                    // by product id; presence means a discount applies. In a
                    // market both figures are its own, in its currency.
                    $_p_shown       = pg_product_price_shown($_pid, $_vr['product_price_cents'], $_civ_disc_prices[$_pid] ?? null);
                    $_p_orig_cents  = $_p_shown['list'];
                    $_p_disc_cents  = $_p_shown['price'];
                    $_p_has_disc    = ($_p_disc_cents < $_p_orig_cents) ? 1 : 0;
                    $_p_save_cents  = $_p_orig_cents - $_p_disc_cents;
                    $_p_save_pct    = ($_p_orig_cents > 0 && $_p_save_cents > 0)
                        ? (int)round(($_p_save_cents / $_p_orig_cents) * 100)
                        : 0;
                    // Same two-conclusion split as the main render path:
                    // $_p_oos_notice decides whether the "unavailable" copy is
                    // shown (backorder irrelevant — the item is still off the
                    // shelf), $_p_oos decides whether add-to-cart is blocked
                    // (backorder lifts it). `product_inv` is the TRACKING
                    // switch: 0 means unlimited stock and the quantity carries
                    // no meaning at all.
                    $_p_inv         = !empty($_vr['product_inv']) ? 1 : 0;
                    $_p_inv_qty     = (int)$_vr['product_inv_qty'];
                    $_p_back        = !empty($_vr['product_backorder']) ? 1 : 0;
                    $_p_oos_notice  = ($_p_inv && $_p_inv_qty <= 0) ? 1 : 0;
                    $_p_oos         = ($_p_oos_notice && !$_p_back) ? 1 : 0;
                    // Drawn by a script when the variant is picked, so with its
                    // version here: the page's output does not reach it.
                    $_p_image_url   = pg_file_page_address((string)$_vr['product_image'], $base_path);
                    $_p_tax_note    = pg_unit_price_html($_pid, $_p_disc_cents) . pg_tax_note_html($_pid) . pg_withdrawal_exempt_note_html($_pid);
                    $_p_unit_price  = pg_unit_price_tokens($_pid, $_p_disc_cents);
                    $_p_rating      = _pg_catalog_rating_values($_vr['product_rating_avg'], $_vr['product_rating_count']);
                    // Plain text stays raw: pg_civ_variants.js writes a value
                    // as text unless its key holds markup (HTML_FIELDS there:
                    // the rich text and the formatted prices), as the tokens
                    // below escape the same text once.
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');
                    $vproducts[$_pid] = array(
                        'id'              => $_pid,
                        'name'            => (string)$_vr['product_name'],
                        'address_name'    => (string)$_vr['product_address'],
                        'short_description' => pg_product_store_name($_vr['product_short_desc'], $_vr['product_name']),
                        'description'     => pg_rich_text_fit(pg_version_html_answer($_vr['product_full_desc'])),
                        'details'         => pg_rich_text_fit(pg_version_html_answer($_vr['product_details'])),
                        // Price tokens — `price` reflects the EFFECTIVE
                        // price (after discount when one applies);
                        // `price_formatted` and `price_range` are what the
                        // page's tokens show (_civ_price_shown(): the
                        // strike-through block during an offer).
                        // `original_price` keeps the pre-discount sticker
                        // for the strike-through. `has_discount` (1/0) lets
                        // the designer hide-when-empty markup for the
                        // "indirim" badge.
                        'price'           => number_format($_p_disc_cents / 100, 2, '.', ''),
                        'price_cents'     => $_p_disc_cents,
                        'price_formatted' => _civ_price_shown($_p_orig_cents, $_p_disc_cents, $currency_symbol) . $_p_tax_note,
                        'price_range'     => _civ_price_shown($_p_orig_cents, $_p_disc_cents, $currency_symbol) . $_p_tax_note,
                        'price_block_html' => pg_shown_price_block($_p_orig_cents, $_p_disc_cents, $currency_symbol) . $_p_tax_note,
                        // The price to pay as plain text, for the words said
                        // when the variant is picked.
                        'price_text'      => pg_shown_money_text($_p_disc_cents, $currency_symbol),
                        'unit_price'      => $_p_unit_price['__unit_price'],
                        'content'         => $_p_unit_price['__content'],
                        'original_price'           => number_format($_p_orig_cents / 100, 2, '.', ''),
                        'original_price_cents'     => $_p_orig_cents,
                        'original_price_formatted' => pg_shown_money($_p_orig_cents, $currency_symbol),
                        'has_discount'             => (string)$_p_has_disc,
                        'discount_amount'          => $_p_save_cents > 0 ? number_format($_p_save_cents / 100, 2, '.', '') : '',
                        'discount_amount_formatted' => $_p_save_cents > 0 ? pg_shown_money($_p_save_cents, $currency_symbol) : '',
                        'discount_percent'         => $_p_save_pct > 0 ? (string)$_p_save_pct : '',
                        'image_url'       => $_p_image_url,
                        'image_alt'       => pg_product_store_name($_vr['product_short_desc'], $_vr['product_name']),
                        'thumbnail_url'   => $_p_image_url,
                        'mpn'             => (string)$_vr['product_mpn'],
                        'gtin'            => (string)$_vr['product_gtin'],
                        'brand'           => (string)$_vr['product_brand'],
                        'shippable'       => !empty($_vr['product_shippable']) ? '1' : '0',
                        'custom_field_1'  => (string)$_vr['product_cf1'],
                        'custom_field_2'  => (string)$_vr['product_cf2'],
                        'custom_field_3'  => (string)$_vr['product_cf3'],
                        'custom_field_4'  => (string)$_vr['product_cf4'],
                        'inventory_quantity' => $_p_inv_qty,
                        // The quantity box's max while this variant is
                        // picked, 0 for none.
                        'quantity_max'    => _civ_quantity_limit($_civ_max_cfg, $_civ_min, array(
                            'inventory'          => $_p_inv,
                            'inventory_quantity' => $_p_inv_qty,
                            'backorder'          => $_p_back,
                        )),
                        'out_of_stock'    => (string)$_p_oos,
                        // Empty unless THIS variant is actually off the shelf.
                        // The payload feeds the client-side variant swap, which
                        // writes straight into the bound element — sending the
                        // operator's copy for every variant made an in-stock
                        // (or untracked) variant announce "not available" the
                        // moment the visitor switched to it.
                        'out_of_stock_message' => $_p_oos_notice ? _pg_rich_text_to_inline($_vr['product_oos_msg']) : '',
                        // This variant's rating; empty without a verified,
                        // starred review, so the bound element collapses.
                        'rating_avg'      => $_p_rating['__rating_avg'],
                        'rating_count'    => $_p_rating['__rating_count'],
                        'attrs'           => array(),
                    // This variant's weight and sizes, bare and with their unit.
                    ) + pg_sw_entity_variant_measures(array(
                        'weight' => $_vr['product_weight'],
                        'length' => $_vr['product_length'],
                        'width'  => $_vr['product_width'],
                        'height' => $_vr['product_height'],
                    // This variant's pre-order note (preorder,
                    // preorder_date, preorder_label); empty while it ships
                    // now, so the note drawn for another variant clears.
                    )) + pg_preorder_variant_fields(array(
                        'preorder'           => $_vr['preorder'],
                        'preorder_date'      => $_vr['preorder_date'],
                        'preorder_parts_date' => $_vr['preorder_parts_date'] ?? '',
                        'preorder_ships'      => $_vr['preorder_ships'] ?? null,
                        'preorder_limit'      => $_vr['preorder_limit'] ?? null,
                        'preorder_product_id' => $_vr['preorder_product_id'] ?? 0,
                        'inventory'          => $_p_inv,
                        'inventory_quantity' => $_p_inv_qty,
                    ), $_civ_preorder_today) + array(
                        // The most one customer can buy of this variant.
                        'customer_quantity_label' => (string) ($_civ_customer_quantity[$_pid] ?? ''),
                        // How often this variant is charged; empty for one
                        // sold once.
                        'renewal_words'      => pg_renewal_product_words(array('price' => $_vr['product_price_cents']) + $_vr),
                        // '1' for a donation whose amount the visitor types.
                        'amount_asked'       => pg_product_donation_asked(array('id' => $_pid, 'selection_type' => $_vr['product_selection_type'], 'price' => $_vr['product_price_cents'])) ? '1' : '0',
                    );
                    // It has no price to show, only the notes under one.
                    if ($vproducts[$_pid]['amount_asked'] === '1') {
                        $vproducts[$_pid] = array_merge($vproducts[$_pid], array('price_formatted' => $_p_tax_note, 'price_range' => $_p_tax_note, 'price_block_html' => $_p_tax_note, 'price_text' => ''));
                    }
                }
                $_aid = isset($_vr['attr_id']) ? (int)$_vr['attr_id'] : 0;
                $_oid = isset($_vr['option_id']) ? (int)$_vr['option_id'] : 0;
                if ($_aid > 0 && $_oid > 0) {
                    $vproducts[$_pid]['attrs'][$_aid] = $_oid;
                    if (!isset($vattrs[$_aid])) {
                        $_albl = pg_product_attribute_title(isset($_vr['attr_label']) ? $_vr['attr_label'] : '', $_vr['attr_name']);
                        $vattrs[$_aid] = array('label' => $_albl, 'options' => array());
                    }
                    if (!isset($vattrs[$_aid]['options'][$_oid])) {
                        $vattrs[$_aid]['options'][$_oid] = pg_product_attribute_value_text($_aid, (string)$_vr['option_label']);
                        $_civ_option_sort[$_oid] = (int)$_vr['option_sort'];
                    }
                }
            }
        }

        // "No Thanks" options for the attributes some product of the set has
        // no option of.
        if ($vattrs && $vproducts) {
            $_civ_no_value = array();
            $_civ_nv_rows = db_items(
                "SELECT id, product_attribute_id, label, sort_order FROM product_attribute_options
                 WHERE no_value = 1
                   AND product_attribute_id IN (" . implode(',', array_map('intval', array_keys($vattrs))) . ")
                 ORDER BY sort_order ASC, id ASC"
            );
            foreach (is_array($_civ_nv_rows) ? $_civ_nv_rows : array() as $_nv) {
                $_nv_aid = (int)$_nv['product_attribute_id'];
                if (!isset($_civ_no_value[$_nv_aid])) {
                    $_civ_no_value[$_nv_aid] = array('id' => (int)$_nv['id'], 'label' => (string)$_nv['label']);
                    $_civ_option_sort[(int)$_nv['id']] = (int)$_nv['sort_order'];
                }
            }
            list($vproducts, $vattrs) = _civ_variant_no_value_fill($vproducts, $vattrs, $_civ_no_value);

            // The set's attribute order; the table has no unique key, so an
            // attribute linked twice takes its first place.
            $_civ_attr_sort = array();
            $_civ_attr_rows = db_items(
                "SELECT attribute_id, MIN(sort_order) AS sort_order FROM product_groups_attributes_xref
                 WHERE product_group_id = '" . (int)$select_group_id . "'
                 GROUP BY attribute_id"
            );
            foreach (is_array($_civ_attr_rows) ? $_civ_attr_rows : array() as $_ga) {
                $_civ_attr_sort[(int)$_ga['attribute_id']] = (int)$_ga['sort_order'];
            }
            $vattrs = _civ_variant_attr_order($vattrs, $_civ_attr_sort, $_civ_option_sort);
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_choice.php');
            $_civ_looks = pg_product_attribute_looks($vattrs);
        }
        // The classic page's options and the group's own words, until one of
        // its products is chosen.
        $_civ_choices = array();
        if ($_civ_classic && $p) {
            $p = pg_classic_page_group_row($p, $select_group_id);
            if (empty($p['attributes'])) $vattrs = array();
            $_civ_choices = pg_classic_page_attributes($vattrs, db_items("SELECT attribute_id AS id, default_option_id FROM product_groups_attributes_xref WHERE product_group_id = '" . (int)$select_group_id . "'", 'id'), $_civ_no_value ?? array());
            $_civ_picked = pg_classic_page_picked($_civ_choices, $vproducts[$_civ_typed_back['product_id']]['attrs'] ?? array());
        }

        // Gallery URLs per product, in the order the shop saved — one batched
        // lookup so we don't issue a query per variant. Fed into the JS payload
        // as `gallery: [url, …]`.
        $variant_attr_count = count($vattrs);
        if ($vproducts) {
            foreach ($vproducts as &$_vp_ref) { $_vp_ref['gallery'] = array(); }
            unset($_vp_ref);
            foreach ($_civ_var_more as $_pid => $_gx_names) {
                foreach ($_gx_names as $_gx_name) {
                    $vproducts[$_pid]['gallery'][] = pg_file_page_address($_gx_name, $base_path);
                }
            }
            // Prepend the main image to each product's gallery (so the
            // gallery list always starts with the primary image).
            foreach ($vproducts as $_pid => &$_vp_ref2) {
                if ($_vp_ref2['image_url'] !== '') {
                    array_unshift($_vp_ref2['gallery'], $_vp_ref2['image_url']);
                }
            }
            unset($_vp_ref2);
            // The alt text of each picture of the gallery, for the script.
            foreach (pg_shop_picture_texts(array_keys($vproducts)) as $_pid => $_civ_texts) {
                foreach (array_merge(array($_civ_var_covers[$_pid]['image_name']), $_civ_var_more[$_pid] ?? array()) as $_civ_name) {
                    if ($_civ_name !== '') $vproducts[$_pid]['picture_texts'][] = (string)($_civ_texts[pg_product_picture_key($_civ_name)] ?? '');
                }
            }
        }

        // Default selection — the attr→option map of the currently-rendered
        // product ($p). When the visitor lands on /urun/Mocha-Office-Chair
        // the picker should already show "Renk: Mocha" + Sepete Ekle enabled,
        // not force them to re-pick the same colour they already navigated
        // to. The JS reads `default_selection` on init and pre-selects
        // those <option>s, treating them as a valid complete combination.
        // Computed BEFORE the auto-inject below so the SSR markup also
        // carries the `selected`/`checked` attribute on the active option —
        // essential for radio / button_group styles where there's no JS-side
        // pre-fill (the DOM IS the source of truth on first paint).
        $default_selection = array();
        if ($p && isset($vproducts[(int)$p['id']])) {
            $default_selection = $vproducts[(int)$p['id']]['attrs'];
        }

        // Auto-injected variant picker — uses the SAME render logic as the
        // designer-placed variant_attr content type (via a synthetic marker
        // run through _civ_expand_variant_attr_markers). That way the
        // widget-level cfg['variant_render_style'] setting (select / radio
        // / button_group / button_list) controls the auto-injected picker
        // identically to a designer-placed variant_attr template.
        // Without that setting each attribute is drawn by its kind; with it,
        // the list included, all are drawn in the one style.
        $_civ_va_style = isset($cfg['variant_render_style']) ? (string)$cfg['variant_render_style'] : '';
        $_civ_va_looks = ($_civ_va_style === '') ? $_civ_looks : array();
        if (!in_array($_civ_va_style, array('select','radio','button_group','button_list'), true)) {
            $_civ_va_style = 'select';
        }
        if ($vattrs && !$_civ_classic) {
            $_civ_synth_cfg = array(
                'renderStyle'  => $_civ_va_style,
                'labelClass'   => 'form-label fw-semibold',
                'controlClass' => '',
                'itemClass'    => '',
                'cssClass'     => 'mb-3',
            );
            $_civ_synth_marker = '<!--pg-variant-attr:'
                . base64_encode(json_encode($_civ_synth_cfg))
                . '-->';
            // Expansion handles the per-attribute loop + style switch.
            // Pass `$default_selection` so radios / btn-group items render
            // with `checked` + `active` on the option matching the URL-resolved
            // product. Without this the picker shows nothing pre-selected
            // even though the visitor IS already on a specific variant.
            // Wrap in pg-civ-variant-picker so the JS anchor lookup AND the
            // styling stay consistent with the legacy marker.
            $variant_picker_html = '<div class="pg-civ-variant-picker mb-3" data-pg-civ-group-id="' . (int)$select_group_id . '">'
                . _civ_expand_variant_attr_markers($_civ_synth_marker, $vattrs, $default_selection, $_civ_va_looks)
                . '</div>';
        }
        // The price before the discount of every variant, in one read for
        // the group (pg_price_reference_page()); the variant script swaps
        // reference_price / reference_label with the rest. It writes the
        // payload's prices as HTML (innerHTML), so the token's text is
        // escaped for it; the label is written as text.
        // The items are base figures, a market's price is worked out from
        // the price before the offer.
        $_civ_ref_items = array();
        foreach (array_column((array)$_civ_var_rows, 'product_price_cents', 'product_id') as $_pid => $_p_base) {
            $_p_base_now = isset($_civ_disc_prices[$_pid]) ? (int)round($_civ_disc_prices[$_pid]) : (int)$_p_base;
            $_civ_ref_items[$_pid] = array('price' => $_p_base_now, 'reduced' => $_p_base_now < (int)$_p_base, 'list' => (int)$_p_base);
        }
        $_civ_references = pg_price_reference_page($_civ_ref_items);
        foreach ($vproducts as $_pid => &$_vp_ref3) {
            $_vp_ref_tokens = pg_price_reference_tokens(isset($_civ_references[$_pid]) ? $_civ_references[$_pid] : null, $currency_symbol);
            $_vp_ref3['reference_price'] = h($_vp_ref_tokens['__reference_price']);
            $_vp_ref3['reference_label'] = $_vp_ref_tokens['__reference_label'];
        }
        unset($_vp_ref3);
        // Build the JS payload — embedded as a script tag at the end of
        // the widget's HTML. Loaded by pg_civ_variants.js (separate file)
        // which wires the attribute selects to DOM update logic.
        $variant_data = array(
            'group_id'          => (int)$select_group_id,
            'group_name'        => (string)$select_group_name,
            'attrs'             => $vattrs,
            'products'          => array_values($vproducts),
            'default_product_id'=> $p ? (int)$p['id'] : 0,
            'default_selection' => $default_selection,
            'currency_symbol'   => $currency_symbol,
            'api_url'           => $base_path . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software') . '/api.php',
            // The widget, whose cross-sell part and "Quantity prices" box
            // the server draws again for a variant picked
            // (_civ_cross_sell_part_html(), _civ_list_part_html()).
            'widget_id'         => (int)$widget_id,
            // Visitor-facing text the script renders itself.
            'labels'            => array(
                'no_match'           => lang('No products match this selection.'),
                'out_of_stock'       => lang('Out of stock'),
                // After the name of an option no variant has with those
                // chosen before it; the script fills their names in.
                'not_available_with' => lang(array('string' => 'Not available with {var:1}', 'vars' => array('{option}'))),
                // The words of pg_carousel_image_label(), numbers filled in
                // by the script when it rebuilds the gallery.
                'image_of'           => lang(array('string' => 'Image {var:1} of {var:2}', 'vars' => array('{n}', '{total}'))),
            ),
        );
        // The amounts are a market's: the server's answer for a variant
        // picked (get_product) keeps its bare numbers in the base currency,
        // so the script leaves the ones here.
        if (pg_market_pricing()) $variant_data['market_prices'] = 1;
    }

    // ── Rating: its tokens and "Show only when" ──────────────────────────
    // has_rating / no_rating read the same count as the two tokens, so an
    // element shown only with a rating never wraps an empty one. The spans
    // marked before the split are kept or cut here, before the variant
    // picker looks for its anchors and before any value is filled in.
    $_civ_rating = _pg_catalog_rating_values(
        ($p && isset($p['rating_avg'])) ? $p['rating_avg'] : 0,
        ($p && isset($p['rating_count'])) ? $p['rating_count'] : 0
    );
    // The bundle tokens and is_bundle / has_bundle_saving, from the price
    // the visitor pays. A variant switch keeps the state of the product
    // shown first.
    $_civ_pid    = $p ? (int)$p['id'] : 0;
    $_civ_bundle_set = $_civ_pid ? pg_bundle_ids_among(array($_civ_pid)) : array();
    $_civ_bundles    = pg_bundle_contents_of(array_keys($_civ_bundle_set));
    $_civ_bundle = _pg_catalog_bundle_values(
        isset($_civ_bundle_set[$_civ_pid]),
        isset($_civ_bundles[$_civ_pid]) ? $_civ_bundles[$_civ_pid] : array(),
        $p ? pg_product_price_shown($_civ_pid, $p['price'], $_civ_disc_prices[$_civ_pid] ?? null)['price'] : 0,
        $currency_symbol,
        is_array($_civ_disc_prices) ? $_civ_disc_prices : array()
    );
    // can_notify: the product can be asked for when back in stock (it tracks
    // stock, none is left, no back order), the rule of __out_of_stock.
    $_civ_flags = array(
        'is_bundle'         => $_civ_bundle['__is_bundle'] === '1',
        'has_bundle_saving' => $_civ_bundle['__bundle_saving_formatted'] !== '',
        'has_rating' => $_civ_rating['__rating_count'] !== '',
        'no_rating'  => $_civ_rating['__rating_count'] === '',
        // A classic layout's sidebar.
        'has_keywords'        => $p && trim(str_replace(',', '', isset($p['keywords']) ? (string)$p['keywords'] : '')) !== '',
        'has_currency_choice' => count($_civ_currencies) > 1,
        'no_currency_choice'  => count($_civ_currencies) <= 1,
        'can_notify' => ($_civ_notify_form !== '') && $p && pg_stock_notify_product_out(array(
            'enabled'            => '1',
            'inventory'          => isset($p['inventory']) ? $p['inventory'] : '0',
            'inventory_quantity' => isset($p['inventory_quantity']) ? $p['inventory_quantity'] : '0',
            'backorder'          => isset($p['backorder']) ? $p['backorder'] : '0',
        )),
    );
    // With the variant script on the page and variants that differ in
    // rating or in stock, a switch can change the state: both states stay,
    // each element marked with its flag and the one that does not fit $p
    // hidden, and the script shows the state of the variant picked.
    // Otherwise the state that does not fit is cut here.
    // A classic layout's product row: the group's products (or the product
    // alone), whether one can be ordered, the page the visitor came from.
    $_civ_products = ($is_select_group && !empty($vproducts)) ? array_values($vproducts) : array();
    $_civ_orderable = false;
    foreach ($_civ_products as $_civ_vp) {
        if ($_civ_vp['out_of_stock'] === '0') $_civ_orderable = true;
    }
    if (!$_civ_products && $p) {
        $_civ_orderable = !(!empty($p['inventory']) && (int)$p['inventory_quantity'] <= 0 && empty($p['backorder']));
    }
    $_civ_back_url = '';
    if (isset($_GET['previous_url_id']) && is_string($_GET['previous_url_id'])
        && isset($_SESSION['software']['urls'][$_GET['previous_url_id']])) {
        $_civ_back_url = (string)$_SESSION['software']['urls'][$_GET['previous_url_id']];
    }
    if ($_civ_classic) $_civ_back_url = pg_catalog_back_url();
    if (!empty($cfg['show_only'])) $_civ_orderable = false;
    $_civ_flags += pg_civ_layout_flags($_civ_orderable, $variant_attr_count, $_civ_products ? count($_civ_products) : 1,
        !empty($_civ_multi_recip), $_civ_back_url, $is_select_group);
    if ($_civ_classic_group && !$_civ_products) $_civ_flags = array_merge($_civ_flags, pg_classic_page_no_product_flags());

    $_civ_variants_scripted = !$_civ_classic && $is_select_group && !empty($variant_data['products']) && !empty($variant_data['attrs']);
    $_civ_switched = array();
    if ($_civ_variants_scripted && _pg_catalog_rating_states_differ($variant_data['products'])) {
        $_civ_switched[] = 'has_rating';
        $_civ_switched[] = 'no_rating';
    }
    if ($_civ_variants_scripted && ($_civ_notify_form !== '') && _pg_catalog_stock_states_differ($variant_data['products'])) {
        $_civ_switched[] = 'can_notify';
    }
    // Which products are given by an amount the visitor types: the one shown,
    // or those the visitor can pick on the page.
    $_civ_asks    = $p ? array((int)$p['id'] => pg_product_donation_asked($p)) : array();
    $_civ_amount  = in_array(true, $_civ_asks, true);
    $_civ_ask_names = array();
    if ($_civ_variants_scripted || preg_match('/<select\b[^>]*\sname="product_id"/', $loop_template . $static_html) === 1) {
        foreach ($_civ_products as $_civ_vp) {
            $_civ_asks[(int)$_civ_vp['id']]      = ($_civ_vp['amount_asked'] === '1');
            $_civ_ask_names[(int)$_civ_vp['id']] = array('name' => $_civ_vp['short_description'], 'asked' => $_civ_vp['amount_asked'] === '1');
        }
    }
    $_civ_ask_any = in_array(true, $_civ_asks, true);
    $_civ_ask_all = $_civ_ask_any && !in_array(false, $_civ_asks, true);
    $_civ_ask_switched = $_civ_variants_scripted && $_civ_ask_any && !$_civ_ask_all;
    $_civ_flags['quantity_asked'] = !($_civ_ask_switched ? $_civ_amount : $_civ_ask_all);
    if ($_civ_ask_switched) $_civ_switched[] = 'quantity_asked';
    if ($_civ_switched) {
        $loop_template = _pg_catalog_variant_flags_keep($loop_template, $_civ_flags, $_civ_switched);
        $static_html   = _pg_catalog_variant_flags_keep($static_html, $_civ_flags, $_civ_switched);
    } else {
        $loop_template = _pg_sw_resolve_visibility($loop_template, $_civ_flags);
        $static_html   = _pg_sw_resolve_visibility($static_html, $_civ_flags);
    }

    // ── Build token map ───────────────────────────────────────────────────
    // The same keys are produced regardless of found/not-found so the designer's
    // template renders consistently. ^^__not_found_message^^ distinguishes the two states.
    if (!$p) {
        // Product not found (no URL param, bad slug, or group mismatch).
        // All product tokens collapse to empty strings so unresolved tokens in
        // the designer's "not found" region render cleanly via the final preg_replace.
        $values = array(
            '__id'                   => '',
            '__name'                 => '',
            '__address_name'         => '',
            '__short_description'    => '',
            '__description'          => '',
            '__details'              => '',
            '__detail_url'           => '#',
            '__sort_order'           => '',
            '__created_at'           => '',
            '__updated_at'           => '',
            '__price'                => '',
            '__price_formatted'      => '',
            '__price_min'            => '',
            '__price_max'            => '',
            '__price_range'          => '',
            '__has_variants'         => '0',
            '__variant_count'        => '0',
            '__image_url'            => '',
            '__image_alt'            => '',
            '__thumbnail_url'        => '',
            '__gallery_count'        => '0',
            '__gallery_image_1'      => '',
            '__gallery_image_2'      => '',
            '__gallery_image_3'      => '',
            '__gallery_image_4'      => '',
            '__gallery_image_5'      => '',
            '__inventory_tracked'    => '0',
            '__inventory_quantity'   => '0',
            '__quantity_available'   => '0',
            '__backorder'            => '0',
            '__out_of_stock'         => '0',
            '__out_of_stock_label'   => '',
            '__out_of_stock_message' => '',
            '__preorder'             => '0',
            '__preorder_date'        => '',
            '__preorder_label'       => '',
            '__customer_quantity_label' => '',
            '__renewal_words'        => '',
            '__sku'                  => '',
            '__mpn'                  => '',
            '__gtin'                 => '',
            '__brand'                => '',
            '__manufacturer'         => '',
            '__weight'               => '',
            '__weight_with_unit'     => '',
            '__shippable'            => '0',
            '__taxable'              => '0',
            '__category_id'          => '0',
            '__category_name'        => '',
            '__featured'             => '0',
            '__is_new'               => '0',
            '__custom_field_1'       => '',
            '__custom_field_2'       => '',
            '__custom_field_3'       => '',
            '__custom_field_4'       => '',
            '__reward_points'        => '0',
            '__seo_score'            => '0',
            '__rating_avg'           => $_civ_rating['__rating_avg'],
            '__rating_count'         => $_civ_rating['__rating_count'],
            '__is_bundle'               => $_civ_bundle['__is_bundle'],
            '__bundle_saving_formatted' => $_civ_bundle['__bundle_saving_formatted'],
            '__ai_generated'         => '',
            '__not_found_message'            => $not_found_message,
            // A classic layout's product row and buttons.
            '__code'                   => '',
            '__product_line'           => '',
            '__product_lines_html'     => '',
            '__product_choice_options' => '',
            '__recipient_options_inner_html' => '',
            '__add_button_label'       => '',
            '__back_url'               => '',
            '__back_label'             => '',
            '__keywords_html'          => '',
            '__group_tree_inner_html'  => '',
            // Select-group tokens — empty/zero in not-found state.
            '__is_select_group'      => '0',
            '__select_group_id'      => '0',
            '__select_group_name'    => '',
            '__variant_picker'       => '',
            '__has_related'          => '',
            // No breadcrumb in not-found state.
            '__has_breadcrumb'       => '',
            // Discount tokens — empty in not-found state so designer's
            // strike-through markup renders as nothing.
            '__original_price'           => '',
            '__original_price_formatted' => '',
            '__has_discount'             => '0',
            '__discount_amount'          => '',
            '__discount_amount_formatted'=> '',
            '__discount_percent'         => '',
            '__reference_price'          => '',
            '__reference_label'          => '',
        );
    } else {
        $p_id = (int)$p['id'];

        // Breadcrumb — its crumbs, published for the catalog.crumbs list.
        // Source order for the catalog listing page id (used for crumb
        // links + cross-sell card URLs):
        //   1. cfg['catalog_listing_page_id']    — explicit numeric id
        //   2. cfg['catalog_listing_page_name']  — slug (designer-friendly)
        //   3. 0 — crumbs render as plain text (no links)
        //
        // Scope root (where the walk stops) — three-tier resolution:
        //   1. cfg['catalog_listing_root_group_id'] — explicit override (any value, incl. 0)
        //   2. Auto-derived from the catalog page's catalog_listing widget's
        //      product_group_id — this is the "natural" scope: when the
        //      catalog page lists products under group X, the breadcrumb on
        //      the linked detail page should be confined to descendants of X.
        //   3. 0 — no scope, walks to absolute root (legacy behaviour).
        $_civ_cat_pid = 0;
        if (!empty($cfg['catalog_listing_page_id'])) {
            $_civ_cat_pid = (int)$cfg['catalog_listing_page_id'];
        } elseif (!empty($cfg['catalog_listing_page_name'])) {
            $_civ_cat_pid = (int)db_value(
                "SELECT page_id FROM page WHERE page_name = '"
                . e((string)$cfg['catalog_listing_page_name']) . "' LIMIT 1"
            );
        }
        if (isset($cfg['catalog_listing_root_group_id'])) {
            $_civ_cat_root = (int)$cfg['catalog_listing_root_group_id'];
        } else {
            $_civ_cat_root = $_civ_cat_pid > 0
                ? _civ_resolve_catalog_listing_root_group_id($_civ_cat_pid)
                : 0;
        }
        if (pg_sw_list_wanted('crumbs')) {
            // cfg['catalog_root_label'] (set by a design template, no editor
            // field) names the first crumb instead of "Main Catalog".
            $_civ_root_label = isset($cfg['catalog_root_label']) && is_string($cfg['catalog_root_label']) ? $cfg['catalog_root_label'] : '';
            pg_sw_list_publish('crumbs', array('catalog.crumbs' => array(1 => _civ_breadcrumb_rows($p, (int)$select_group_id, (string)$select_group_name, $_civ_cat_pid, $_civ_cat_root, $_civ_root_label))));
        }

        // The first ten gallery images in the order the shop saved (up to 5
        // named tokens + total count).
        $gallery_urls = array();
        foreach (array_slice($_civ_pictures[$p_id]['gallery'] ?? array(), 0, 10) as $_civ_gallery_name) {
            $_civ_gallery_url = pg_product_picture_url($_civ_gallery_name, $base_path);
            if ($_civ_gallery_url !== '') $gallery_urls[] = $_civ_gallery_url;
        }
        $gallery_count = count($gallery_urls);

        // Group-context tokens: use the configured group when set; otherwise
        // resolve the product's first xref row (lowest product_group id).
        $category_id    = $product_group_id;
        $category_name  = '';
        $sort_order_val = 0;
        $featured_val   = 0;
        $new_date_val   = '';

        if ($product_group_id > 0) {
            $xref_row = db_item(
                "SELECT sort_order, featured, new_date
                 FROM products_groups_xref
                 WHERE product = '" . (int)$p_id . "' AND product_group = '" . (int)$product_group_id . "'
                 LIMIT 1"
            );
            if ($xref_row) {
                $sort_order_val = (int)$xref_row['sort_order'];
                $featured_val   = !empty($xref_row['featured']) ? 1 : 0;
                $new_date_val   = (string)$xref_row['new_date'];
            }
            $category_name = (string)db_value(
                "SELECT name FROM product_groups WHERE id = '" . (int)$product_group_id . "' LIMIT 1"
            );
        } else {
            $fg_rows = db_items(
                "SELECT xref.product, xref.product_group, xref.sort_order, xref.featured, xref.new_date,
                        product_groups.name AS group_name, product_groups.enabled AS group_enabled
                 FROM products_groups_xref xref
                 LEFT JOIN product_groups ON product_groups.id = xref.product_group
                 WHERE xref.product = '" . (int)$p_id . "'
                 ORDER BY xref.product_group ASC"
            );
            $fg_groups = pg_sw_catalog_first_groups(is_array($fg_rows) ? $fg_rows : array());
            $fg_row = isset($fg_groups[(int)$p_id]) ? $fg_groups[(int)$p_id] : null;
            if ($fg_row) {
                $category_id    = (int)$fg_row['product_group'];
                $category_name  = isset($fg_row['group_name']) ? (string)$fg_row['group_name'] : '';
                $sort_order_val = isset($fg_row['sort_order']) ? (int)$fg_row['sort_order'] : 0;
                $featured_val   = !empty($fg_row['featured']) ? 1 : 0;
                $new_date_val   = isset($fg_row['new_date']) ? (string)$fg_row['new_date'] : '';
            }
        }

        $is_new = pg_sw_catalog_is_new($new_date_val) ? 1 : 0;

        // Stock derivation — same logic as catalog_listing.
        //
        // `inventory` is the TRACKING switch, not a quantity. When it's 0 the
        // product has unlimited stock and `inventory_quantity` is meaningless
        // (it is routinely left at 0), so nothing about stock may be inferred
        // from it. Only a tracked product can be out of stock.
        //
        //   inventory=0            → unlimited stock (quantity irrelevant)
        //   inventory=1, qty>0     → stokta
        //   inventory=1, qty<=0    → stokta yok
        //
        // Two SEPARATE conclusions follow, and conflating them was the bug:
        //   • $out_of_stock  — blocks add-to-cart. Backorder overrides it:
        //                      the visitor may still order.
        //   • $oos_notice    — shows the operator's "sorry, unavailable"
        //                      message. Backorder does NOT override it: the
        //                      item genuinely isn't on the shelf and the
        //                      customer should be told, even though they can
        //                      place a back order.
        $tracked      = !empty($p['inventory']) ? 1 : 0;
        $qty          = (int)$p['inventory_quantity'];
        $backord      = !empty($p['backorder']) ? 1 : 0;
        $oos_notice   = ($tracked && $qty <= 0) ? 1 : 0;
        $out_of_stock = ($oos_notice && !$backord) ? 1 : 0;
        $oos_label    = $out_of_stock ? (string)lang('Out of stock') : '';

        // Image URL (primary product image).
        $image_url = pg_product_picture_url($p['image_name'] ?? '', $base_path);

        // Self URL (canonical page URL — same page the user is already on).
        // Reconstruct from $_GET['page'] so ^^__detail_url^^ can serve as
        // og:url / canonical link or "share this product" href.
        $self_url = '#';
        if (defined('PATH') && isset($_GET['page']) && (string)$_GET['page'] !== '') {
            $self_url = PATH . encode_url_path((string)$_GET['page']);
        }

        // Price formatting (cents → display) — with offer-driven discount.
        // $price_cents/$price_decimal reflect the EFFECTIVE price (after
        // order-scope offers); $original_* keep the sticker price for the
        // strike-through. `__has_discount` (1/0) toggles the designer's
        // "indirim" badge / strike-through visibility via hide-when-empty
        // markup. In a market both are its own, in its currency.
        $_civ_shown               = pg_product_price_shown($p_id, $p['price'], $_civ_disc_prices[$p_id] ?? null);
        $original_price_cents     = $_civ_shown['list'];
        $price_cents              = $_civ_shown['price'];
        // The price per kilo, litre, metre or piece, "Tax included", and "No
        // right of withdrawal", each on a line under the price.
        $_civ_tax_note            = pg_unit_price_html($p_id, $price_cents) . pg_tax_note_html($p_id) . pg_withdrawal_exempt_note_html($p_id);
        $price_decimal            = $price_cents / 100;
        $original_price_decimal   = $original_price_cents / 100;
        $has_discount             = ($price_cents < $original_price_cents) ? 1 : 0;
        $discount_save_cents      = $original_price_cents - $price_cents;
        // The variant read above already holds the product shown; a plain
        // product is read alone.
        if (!isset($_civ_ref_items[$p_id])) {
            $_civ_base_now   = isset($_civ_disc_prices[$p_id]) ? (int)round($_civ_disc_prices[$p_id]) : (int)$p['price'];
            $_civ_references = pg_price_reference_page(array($p_id => array('price' => $_civ_base_now, 'reduced' => $_civ_base_now < (int)$p['price'], 'list' => (int)$p['price'])));
        }
        $_civ_ref_tokens = pg_price_reference_tokens(isset($_civ_references[$p_id]) ? $_civ_references[$p_id] : null, $currency_symbol);
        $discount_save_pct        = ($original_price_cents > 0 && $discount_save_cents > 0)
                                    ? (int)round(($discount_save_cents / $original_price_cents) * 100) : 0;

        // The page a cross-sell card or a related product links to, read
        // once when asked: cfg['catalog_detail_page_id'], else the current
        // page (the visitor IS on the detail page).
        $_civ_detail_page = null;
        $_civ_detail_pid  = function () use (&$_civ_detail_page, $cfg) {
            if ($_civ_detail_page === null) {
                $_civ_detail_page = (isset($cfg['catalog_detail_page_id']) && (int)$cfg['catalog_detail_page_id'] > 0)
                    ? (int)$cfg['catalog_detail_page_id']
                    : (int)db_page_value("SELECT page_id FROM page WHERE page_name = '"
                                    . e(isset($_GET['page']) ? explode('/', (string)$_GET['page'])[0] : '')
                                    . "' LIMIT 1");
            }
            return $_civ_detail_page;
        };
        $_civ_listed         = pg_sw_list_wanted('product');
        $_civ_xsell_off      = isset($cfg['cross_sell_enabled']) && !$cfg['cross_sell_enabled'];
        // Switched off, the cross-sell part draws nothing (__has_related
        // stays empty): the products bought together are read only for a
        // list of them the design placed where it still shows.
        if ($_civ_xsell_off && isset($_civ_listed['product.related']) && !_civ_related_list_shown_when_off($tree_decoded)) {
            unset($_civ_listed['product.related']);
        }
        // The lines and the keywords, as their sections print them and as
        // rows of their lists.
        $_civ_line_rows  = _civ_product_line_rows($p, $_civ_products, $currency_symbol);
        if ($_civ_classic) $_civ_line_rows = pg_classic_page_line_prices($_civ_line_rows, $_civ_products, array_column($_civ_var_rows ?? array(), 'product_price_cents', 'product_id'), $_civ_disc_prices);
        // The line of a donation whose amount the visitor types, alone on its page.
        if ($_civ_amount && !$_civ_products) $_civ_line_rows[0]['__product_line_price_html'] = $_civ_tax_note;
        $_civ_search_url = $_civ_catalog ? $_civ_catalog['url'] . '?' . ($_civ_classic ? 'previous_url_id=' . urlencode(pg_catalog_back_id()) . '&' : '') . $_civ_catalog['param'] . '=' : '';
        // The variant script asks the server to draw the cross-sell part
        // again with cards linking to the same page.
        if ($variant_data && !$_civ_xsell_off) $variant_data['detail_page_id'] = $_civ_detail_pid();

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_screens.php');
        $values = array(
            // Basic
            '__id'                   => (string)$p_id,
            '__name'                 => isset($p['name']) ? (string)$p['name'] : '',
            '__address_name'         => isset($p['address_name']) ? (string)$p['address_name'] : '',
            '__short_description'    => pg_product_store_name($p['short_description'] ?? '', $p['name'] ?? ''),
            '__description'          => isset($p['full_description']) ? (string)$p['full_description'] : '',
            '__details'              => isset($p['details']) ? (string)$p['details'] : '',
            // A sentence while a text shown here is a "Write with AI" draft
            // as used (pg_ai_fields_note()), else empty.
            '__ai_generated'         => pg_ai_fields_note('product', $p),
            '__detail_url'           => $self_url,
            '__sort_order'           => (string)$sort_order_val,
            '__created_at'           => pg_product_day_text($p['created_timestamp']),
            '__updated_at'           => pg_product_day_text($p['timestamp']),

            // Price — effective (post-discount when one applies).
            //   • __price (numeric, no symbol) — for math / data attrs
            //   • __price_formatted — with currency symbol; AND when an
            //     offer is in effect this token expands to the strike+new
            //     HTML so a designer who only binds the formatted price
            //     still sees the discount visual without composing two
            //     spans.
            '__price'                => number_format($price_decimal, 2, '.', ''),
            // No "0.00" for a donation whose amount the visitor types.
            '__price_formatted'      => ($_civ_amount ? '' : _civ_price_shown($original_price_cents, $price_cents, $currency_symbol)) . $_civ_tax_note,
            '__price_min'            => number_format($price_decimal, 2, '.', ''),
            '__price_max'            => number_format($price_decimal, 2, '.', ''),
            '__price_range'          => ($_civ_amount ? '' : _civ_price_shown($original_price_cents, $price_cents, $currency_symbol)) . $_civ_tax_note,
            // Price — sticker (pre-discount, for strike-through display).
            // EMPTY when no discount applies → the designer's bound
            // strike-through element auto-hides (via CSS :empty rule).
            // Only when an actual offer is in effect do these tokens
            // carry the original price for visible strike-through. The
            // amounts are text, escaped with the rest of the map.
            '__original_price'           => $has_discount ? number_format($original_price_decimal, 2, '.', '') : '',
            '__original_price_formatted' => $has_discount ? pg_shown_money_text($original_price_cents, $currency_symbol) : '',
            '__has_discount'             => (string)$has_discount,
            '__discount_amount'          => $discount_save_cents > 0 ? number_format($discount_save_cents / 100, 2, '.', '') : '',
            '__discount_amount_formatted'=> $discount_save_cents > 0 ? pg_shown_money_text($discount_save_cents, $currency_symbol) : '',
            '__discount_percent'         => $discount_save_pct > 0 ? (string)$discount_save_pct : '',
            // The price before the discount the shop's rule names; the
            // variant payload carries the same per variant.
            '__reference_price'          => $_civ_ref_tokens['__reference_price'],
            '__reference_label'          => $_civ_ref_tokens['__reference_label'],
            // Pre-rendered strike+new HTML — the unified discount visual
            // across catalog/cart/cross-sell/upsell. Drop this single
            // token in place of __price_formatted to get the discount
            // strike-through "for free" (red strike + green discounted).
            '__price_block_html'         => ($_civ_amount ? '' : pg_shown_price_block($original_price_cents, $price_cents, $currency_symbol)) . $_civ_tax_note,
            '__has_variants'         => '0',
            '__variant_count'        => '0',

            // Image
            '__image_url'            => $image_url,
            '__image_alt'            => pg_product_store_name(isset($p['short_description']) ? $p['short_description'] : '', isset($p['name']) ? $p['name'] : ''),
            '__thumbnail_url'        => $image_url,   // alias — no separate thumb yet
            '__gallery_count'        => (string)$gallery_count,
            '__gallery_image_1'      => isset($gallery_urls[0]) ? $gallery_urls[0] : '',
            '__gallery_image_2'      => isset($gallery_urls[1]) ? $gallery_urls[1] : '',
            '__gallery_image_3'      => isset($gallery_urls[2]) ? $gallery_urls[2] : '',
            '__gallery_image_4'      => isset($gallery_urls[3]) ? $gallery_urls[3] : '',
            '__gallery_image_5'      => isset($gallery_urls[4]) ? $gallery_urls[4] : '',

            // Stock / inventory
            '__inventory_tracked'    => (string)$tracked,
            '__inventory_quantity'   => (string)$qty,
            '__quantity_available'   => (string)$qty,
            '__backorder'            => (string)$backord,
            '__out_of_stock'         => (string)$out_of_stock,
            '__out_of_stock_label'   => $oos_label,
            // Gated on $oos_notice, NOT $out_of_stock: a back-orderable item is
            // still off the shelf, so the notice belongs there too — only the
            // add-to-cart block is lifted. products.out_of_stock_message is
            // usually populated (add_product.php writes a default), so it must
            // never be returned unconditionally; a product without one is
            // noted by the label. Empty string collapses the bound element
            // via the standard token cleanup.
            '__out_of_stock_message' => pg_civ_stock_note($oos_notice, $p['out_of_stock_message'], $oos_label),
            // __preorder, __preorder_date, __preorder_label (includes/fn/preorder.php).
        ) + pg_preorder_tokens($p, pg_preorder_today()) + array(
            '__customer_quantity_label' => (string) (pg_customer_quantity_labels(array($p['id']))[(int) $p['id']] ?? ''),
            '__renewal_words'        => h(pg_renewal_product_words($p)),

            // Identity
            '__sku'                  => isset($p['mpn']) ? (string)$p['mpn'] : '',  // alias
            '__mpn'                  => isset($p['mpn']) ? (string)$p['mpn'] : '',
            '__gtin'                 => isset($p['gtin']) ? (string)$p['gtin'] : '',
            '__brand'                => isset($p['brand']) ? (string)$p['brand'] : '',
            '__manufacturer'         => isset($p['brand']) ? (string)$p['brand'] : '',  // alias

            // Physical
            '__weight'               => pg_sw_entity_measure($p['weight'] ?? '', 'weight'),
            '__weight_with_unit'     => pg_sw_entity_measure($p['weight'] ?? '', 'weight', true),
        ) + pg_unit_price_tokens($p_id, $price_cents) + array(
            '__shippable'            => !empty($p['shippable']) ? '1' : '0',
            '__taxable'              => !empty($p['taxable'])   ? '1' : '0',

            // Group / category
            '__category_id'          => (string)$category_id,
            '__category_name'        => $category_name,
            '__featured'             => (string)$featured_val,
            '__is_new'               => (string)$is_new,

            // Custom fields
            '__custom_field_1'       => isset($p['custom_field_1']) ? (string)$p['custom_field_1'] : '',
            '__custom_field_2'       => isset($p['custom_field_2']) ? (string)$p['custom_field_2'] : '',
            '__custom_field_3'       => isset($p['custom_field_3']) ? (string)$p['custom_field_3'] : '',
            '__custom_field_4'       => isset($p['custom_field_4']) ? (string)$p['custom_field_4'] : '',

            // Reward / SEO
            '__reward_points'        => isset($p['reward_points']) ? (string)$p['reward_points'] : '0',
            '__seo_score'            => isset($p['seo_score']) ? (string)$p['seo_score'] : '0',

            // Reviews — empty while no verified, starred review is published.
            '__rating_avg'           => $_civ_rating['__rating_avg'],
            '__rating_count'         => $_civ_rating['__rating_count'],
            '__is_bundle'               => $_civ_bundle['__is_bundle'],
            '__bundle_saving_formatted' => $_civ_bundle['__bundle_saving_formatted'],

            // not_found: empty when product is found so the designer's not-found region
            // renders blank. The token is exposed so conditional visibility can be bound.
            '__not_found_message'            => '',
            // Select-group state — TRUE when the URL slug matched a
            // display_type='select' product group rather than a product
            // directly. The visitor lands here from a catalog_listing
            // group card click. Designer can hide/show the variant picker
            // section based on `__is_select_group`. Group title takes
            // precedence over the resolved-default-product's title via
            // `__select_group_name` (full title) and `__select_group_id`
            // (numeric id for further lookups).
            '__is_select_group'      => $is_select_group ? '1' : '0',
            '__select_group_id'      => (string)$select_group_id,
            '__select_group_name'    => $select_group_name,
            // Variant picker — populated by the select-group block above.
            // When the URL slug pointed at a display_type='select' group,
            // this contains <select> elements (one per shared attribute).
            // For direct-product URLs this stays empty.
            '__variant_picker'       => $variant_picker_html,
            // Breadcrumb — Main Catalog → Group → Subgroup → Product/Variant,
            // drawn by the catalog.crumbs list (key and condition: 1).
            // cfg['catalog_listing_page_id'] enables crumb URLs pointing
            // back at the listing page; without it crumbs render as words.
            '__has_breadcrumb'       => '1',

            // Products bought together (the cross-sell part, a
            // product.related list): set below from the rows read.
            '__has_related'          => '',
        ) + _civ_layout_values($p, $_civ_products, $cfg, $_civ_back_url, $currency_symbol, $_civ_line_rows) + array(
            '__recipient_options_inner_html' => $_civ_classic ? pg_classic_page_recipients(isset($_civ_recip_opts) ? $_civ_recip_opts : array(), (string)$_civ_typed_back['ship_to']) : pg_civ_recipient_options_html(isset($_civ_recip_opts) ? $_civ_recip_opts : array(), (string)$_civ_typed_back['ship_to']),
            // A classic layout's sidebar: the keywords as searches, the
            // catalog's group tree with the product's group marked.
            '__keywords_html'         => pg_civ_keywords_html(isset($p['keywords']) ? $p['keywords'] : '', $_civ_search_url),
            '__group_tree_inner_html' => ($_civ_catalog && strpos((string)$tree_json, '"group_tree"') !== false)
                ? ($_civ_classic ? pg_classic_page_groups($_civ_catalog['url'], (int)$_civ_catalog['root'], $is_select_group ? array($p['parent_id']) : db_values("SELECT product_group FROM products_groups_xref WHERE product = '" . $p_id . "'"), (string)($cfg['group_anchor'] ?? ''))
                    : _pg_render_catalog_group_tree((int)$_civ_catalog['root'], $_civ_catalog['url'] . '/', $_civ_catalog['url'], (int)$category_id,
                    (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . encode_url_path(explode('/', $_civ_page_full)[0]) . '/'))
                : '',
        );
        if ($_civ_classic) $values = pg_classic_page_values($p, $is_select_group ? $select_group_id : 0, $_civ_disc_prices, array_keys($vproducts ?? array())) + $values;

        // The rows of the product lists the tree draws, read for this
        // product alone (widgets_lists_product.php).
        // __has_related draws the cross-sell part: empty with
        // cfg['cross_sell_enabled'] switched off (a list the design placed
        // itself stays as it is), else 1 with products to suggest, 0
        // without (the part's empty box the variant script fills).
        if ($_civ_listed) {
            $_civ_list_rows = pg_sw_list_product_read(array($p), $_civ_listed,
                (isset($_civ_listed['product.related']) || isset($_civ_listed['product.bundle_items'])) ? $_civ_detail_pid() : 0, $_civ_bundles);
            $_civ_list_rows['product.lines'][(int)$p_id] = $_civ_line_rows;
            if (isset($_civ_listed['product.keywords'])) $_civ_list_rows['product.keywords'][(int)$p_id] = pg_civ_keyword_rows($p['keywords'] ?? '', $_civ_search_url);
            pg_sw_list_publish('product', $_civ_list_rows);
            if (!$_civ_xsell_off) $values['__has_related'] = !empty($_civ_list_rows['product.related'][(int)$p_id]) ? '1' : '0';
        }
    }

    // The product's allow-listed values (widgets_entity_fields.php), empty
    // when no product was found.
    $_civ_entity = pg_sw_entity_values('product', $p ? $p : null, array('currency_symbol' => $currency_symbol));
    $values += $_civ_entity;
    // The product is the page's record (page_facts.php).
    pg_page_record_publish('product', $p ? $_civ_entity : null);

    $values_shown = $values;

    // Both branches escape here, so the not-found map cannot drift from the
    // found one.
    $values = pg_sw_escape_token_values($values);

    // ── Auto-inject variant picker BEFORE recipient picker section ───────
    // Smart placement: when the designer hasn't placed
    // `^^__variant_picker^^` explicitly, we inject a placeholder marker
    // BEFORE the recipient_picker section in the rendered HTML — so the
    // picker lands in a sensible spot (Renk: …  /  Alıcı: …  /  Quantity
    // + Sepete Ekle). When no recipient picker exists, we fall back to
    // prepending the loop_template (better than nothing).
    //
    // The marker `<!--pg-variant-picker-slot-->` is stamped into the
    // recipient_picker section's _attrs as a `data-pg-civ-section` data
    // attribute so we can string-find it in the rendered HTML and inject
    // the picker just before that opening tag.
    //
    // First: tag the recipient_picker container with a recognizable
    // data attribute. This requires walking $_civ_pre_tree before the
    // binding pass — done in _civ_tag_section_for_variant_picker_slot.
    if ($is_select_group && $variant_picker_html !== '') {
        $_picker_token = '^^__variant_picker^^';
        // Designer-controlled placement signals — when ANY of these is in
        // the tree, skip the auto-inject. The designer chose where the
        // picker goes:
        //   • `^^__variant_picker^^` token (legacy explicit placement)
        //   • `<!--pg-variant-attr:...-->` markers (new variant_attr
        //     content type — rendered by _civ_expand_variant_attr_markers
        //     after token substitution, with full per-attribute cloning)
        $_marker_re_va = '/<!--pg-variant-attr:[A-Za-z0-9+\/=]+-->/';
        $_already_placed = (strpos($loop_template, $_picker_token) !== false)
                        || (strpos($static_html,   $_picker_token) !== false)
                        || preg_match($_marker_re_va, $loop_template)
                        || preg_match($_marker_re_va, $static_html);
        if (!$_already_placed) {
            // Smart placement, in order of preference:
            //   1. Before the recipient_picker section's container (typical
            //      shippable products with multi-recipient support)
            //   2. Before the Sepete Ekle button's row/grid wrapper (digital
            //      products + sites without multi-recipient — landing the
            //      picker right above the "add" action)
            //   3. Loop_template prepend (final fallback when neither anchor
            //      exists — at least the picker is visible somewhere)
            //
            // For #2 we walk back from the Sepete Ekle button to the closest
            // structural ancestor (a row / col / form-control container) by
            // matching a ROW-LIKE wrapper just before the button. Cheap heuristic
            // that lands the picker in a sensible spot without a full DOM walk.
            $_re_recipient = '/<([a-zA-Z][a-zA-Z0-9]*)\s+([^>]*data-pg-civ-section="recipient_picker"[^>]*)>/';
            $_re_sepete_row = '/(<div[^>]*class="[^"]*(?:row|d-grid|d-flex|input-group)[^"]*"[^>]*>(?:(?!<\/div>).)*?<button[^>]*data-pg-civ-action="add_to_cart")/s';
            $_re_sepete_btn = '/<button[^>]*data-pg-civ-action="add_to_cart"/';
            $_injected = false;

            // Scan loop_template first (where bound elements typically sit),
            // then static_html (chrome).
            foreach (array('loop_template', 'static_html') as $_target) {
                $_html = $$_target;
                if ($_html === '') continue;

                if (preg_match($_re_recipient, $_html)) {
                    $$_target = preg_replace(
                        $_re_recipient,
                        pg_regex_replacement($variant_picker_html) . '<$1 $2>',
                        $_html,
                        1
                    );
                    $_injected = true; break;
                }
                if (preg_match($_re_sepete_row, $_html)) {
                    $$_target = preg_replace(
                        $_re_sepete_row,
                        pg_regex_replacement($variant_picker_html) . '$1',
                        $_html,
                        1
                    );
                    $_injected = true; break;
                }
                if (preg_match($_re_sepete_btn, $_html)) {
                    $$_target = preg_replace(
                        $_re_sepete_btn,
                        pg_regex_replacement($variant_picker_html) . '$0',
                        $_html,
                        1
                    );
                    $_injected = true; break;
                }
            }

            // Final fallback — prepend to loop_template (or static slot)
            // so the picker still appears even when none of the anchors
            // were found.
            if (!$_injected) {
                if ($loop_template !== '') {
                    $loop_template = $variant_picker_html . $loop_template;
                } elseif ($static_html !== '') {
                    $static_html = str_replace(
                        '<!--pg-loop-slot-->',
                        $variant_picker_html . '<!--pg-loop-slot-->',
                        $static_html
                    );
                }
            }
        }
    }

    // ── Breadcrumb placement is designer-controlled ──────────────────────
    // A breadcrumb shows only where the tree places one: its default part
    // (widgets_parts.php), which the old content type, section binding and
    // tokens are given before this render. Never auto-injected.

    // A design that writes the unit price itself has none under its prices,
    // for a variant picked neither (unit_price_placed in the script).
    if (pg_unit_price_placed($loop_template . $static_html)) {
        $values = pg_unit_price_once($loop_template . $static_html, $values);
        if (!empty($variant_data['products'])) {
            $variant_data['unit_price_placed'] = 1;
            foreach ($variant_data['products'] as $_civ_i => $_civ_row) {
                $variant_data['products'][$_civ_i] = pg_unit_price_once($loop_template . $static_html, $_civ_row);
            }
        }
    }

    if ($_civ_classic) {
        $loop_template = pg_classic_page_option_rows($loop_template, $_civ_choices ?? array(), $_civ_picked ?? array());
        $static_html   = pg_classic_page_option_rows($static_html, $_civ_choices ?? array(), $_civ_picked ?? array());
    }

    // ── Apply tokens to template + static_html (single render, NO loop) ──
    // Longest keys first so '^^__out_of_stock_message^^' is replaced before
    // '^^__out_of_stock^^' (prefix-safe replacement order).
    // A format after a token is read (pg_sw_fill_longest()).
    $rendered = pg_sw_fill_longest($loop_template, $values);
    $static   = pg_sw_fill_longest($static_html, $values);
    // Strip any remaining unresolved tokens (matches form_item_view convention).
    $rendered = pg_sw_sweep_tokens($rendered);
    if ($static !== '') $static = pg_sw_sweep_tokens($static);

    $_civ_html = ($static === '') ? $rendered : str_replace('<!--pg-loop-slot-->', $rendered, $static);
    // The comments at the end of a classic page hold a form of their own:
    // after the widget's.
    $_civ_after = '';
    if ($_civ_classic) {
        $_civ_html = preg_replace('/<!--pg-comments-block-->\s*$/', '', $_civ_html, 1, $_civ_last);
        if ($_civ_last) $_civ_after = '<!--pg-comments-block-->';
    }

    // The pencil on the product (or, on a variant group's page, the group),
    // in the widget's first element: in the loop's first element it sat on
    // a part inside the product, such as a section heading.
    if ($p && pg_sw_can_edit_products()) {
        $_civ_html = ($is_select_group && $select_group_id > 0)
            ? pg_sw_add_edit_chip($_civ_html, pg_sw_backend_edit_url('edit_product_group.php', $select_group_id), lang('Edit the product group'), 'ecommerce')
            : pg_sw_add_edit_chip($_civ_html, pg_sw_backend_edit_url('edit_product.php', (int)$p['id']), lang('Edit the product'), 'ecommerce');
    }

    // ── Expand variant_attr markers (designer-placed templates) ──────────
    // Designer dropped one or more `variant_attr` content nodes in the
    // tree. They emit `<!--pg-variant-attr:base64(cfg)-->` markers in the
    // rendered HTML. _civ_expand_variant_attr_markers replaces each
    // marker with one selector block PER attribute the active
    // product/group has — so a single template call yields multiple
    // selectors when the product has multiple shared attributes
    // (Renk + Beden + Boyut → three blocks from one template).
    if ($is_select_group && !empty($vattrs)) {
        $_civ_html = _civ_expand_variant_attr_markers(
            $_civ_html,
            $vattrs,
            isset($default_selection) ? $default_selection : array(),
            $_civ_looks
        );
    } else {
        // Strip stray markers (no attrs available, e.g. direct-product URL
        // outside any select group). Markers as HTML comments would leak
        // to the visitor's source view.
        $_civ_html = preg_replace('/<!--pg-variant-attr:[A-Za-z0-9+\/=]+-->/', '', $_civ_html);
    }

    // ── Empty / mismatched URL → the message area alone ─────────────────
    // If no product was resolved (URL had no trailing address_name segment,
    // or the segment didn't match an enabled product), the designer's layout
    // would render with empty tokens (no name, no price, broken image src) —
    // worse, the form would POST a blank product_id. The widget is drawn as
    // its message area only, carrying the not-found message, the way the
    // other widgets show a state with nothing else to show: the designer's
    // container and message styling stay. Designer's not_found_message
    // (config "Bulunamadı mesajı") drives the text; default falls back to
    // the legacy "Sorry, the item could not be found." equivalent in TR.
    // The classic page's link to the shop follows it: a product's page is
    // opened from old e-mails, in a tab with nothing to go back to.
    if (!$p) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php');
        if ($_civ_refusal !== '') {
            // Read in place of the not-found message, by this visitor alone.
            $_civ_lf = new liveform('catalog_detail');
            $_civ_lf->mark_error('product_id', $_civ_refusal, false);
            pg_page_cache_personal('message');
        }
        return '<div class="pg-sw-civ-not-found">'
             . _pg_sw_render_message_only($tree_decoded, 'catalog_detail', ($_civ_refusal !== '') ? '' : h($not_found_message), 'warning', pg_catalog_item_gone_link_html(pg_wishlist_widget_shop_url(0)))
             . '</div>';
    }

    // A sold-out product with nothing else to pick: Add to Cart is drawn
    // disabled. While a variant can be bought the variant script switches it.
    if (pg_civ_sold_out($p, $_civ_products, $_civ_variants_scripted || preg_match('/<select\b[^>]*\sname="product_id"/', $_civ_html) === 1)) {
        $_civ_html = pg_civ_submits_disabled($_civ_html);
    }
    // A product that is only an event's ticket: its date is chosen on the
    // event's page. A group's variants are refused by catalog_detail.php.
    if ($p && !$_civ_products) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
        foreach (pg_event_ticket_only(array($p['id'])) as $_civ_event) {
            $_civ_html = pg_event_ticket_only_buttons($_civ_html, $_civ_event, 'data-pg-civ-action="add_to_cart"');
        }
    }

    // The amount box of a donation without a price, above Add to Cart.
    if ($_civ_ask_any) {
        $_civ_typed = pg_product_donation_typed($_civ_sent_back, array_keys($_civ_asks));
        $_civ_html  = pg_product_donation_place($_civ_html, pg_product_donation_box_html(array(
            'id'       => 'pg-donation-amount-' . $widget_id,
            'symbol'   => defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '',
            'code'     => defined('VISITOR_CURRENCY_CODE_FOR_OUTPUT') ? VISITOR_CURRENCY_CODE_FOR_OUTPUT : '',
            'for'      => $_civ_ask_switched ? '' : pg_product_donation_box_for($_civ_ask_names),
            'switched' => $_civ_ask_switched,
            'hidden'   => $_civ_ask_switched && !$_civ_amount,
        ) + $_civ_typed), '/<button\b[^>]*\sdata-pg-civ-action="add_to_cart"/');
    }

    // A refused add to cart: what was typed is back in its boxes, and the
    // quantity alone is marked, when it was the one refused.
    if (in_array($_civ_typed_back['product_id'], array_merge(array((int)$p['id']), array_keys($_civ_asks)), true)) {
        pg_page_cache_personal('message');
        $_civ_html = pg_product_page_typed_boxes($_civ_html, $_civ_typed_back, $_civ_typed_back['ship_to'] === lang('- add name below -'));
        if ($_civ_typed_back['quantity_error']) {
            pg_widget_load('cart');
            $_civ_html = pg_cart_refused_qty_box($_civ_html, 'quantity', new pg_liveform_snapshot($_civ_sent_back));
        }
    }

    // ── Auto-wrap in <form> targeting catalog_detail.php ──────────────────
    // Every catalog_item_view widget is wrapped — designer doesn't need to
    // place a form node. The wrapper carries the hidden fields catalog_detail
    // expects (CSRF, product_id, current_url). Designer-bound buttons rendered
    // via _bindings.action='add_to_cart' submit this form; everything else
    // (links, etc.) inside the wrapper still works normally.
    //
    // URL shape: OUTPUT_PATH + OUTPUT_SOFTWARE_DIRECTORY + '/catalog_detail.php'
    // Mirrors how legacy custom-style detail templates (get_catalog_detail.php)
    // build the form action — catalog_detail.php lives in the software/ dir.
    $_civ_out_path = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $_civ_sw_dir   = defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software';
    $_civ_action   = $_civ_out_path . $_civ_sw_dir . '/catalog_detail.php';

    // current_url is the redirect target catalog_detail.php uses on the
    // ERROR path (lines 49/95/118/151 of catalog_detail.php). It MUST
    // always point back to the product page so the visitor can read the
    // server-side validation message and fix their input — sending them
    // to /cart on error would make the message appear on the wrong page
    // and strand them away from the product.
    //
    // SUCCESS path uses next_page_id below, NOT current_url.
    // Without the ?cart_added= of an earlier add: a refusal coming back
    // here would otherwise also show the "added to cart" notice.
    $_civ_current_url = _pg_catalog_return_url((isset($_SERVER['REQUEST_URI']) && $_SERVER['REQUEST_URI'] !== '')
                            ? (string)$_SERVER['REQUEST_URI']
                            : ($_civ_out_path . $_civ_page_full));

    $_civ_pid_for_form = ($p && isset($p['id'])) ? (int)$p['id'] : 0;
    // The classic page names no product of a group until one is chosen; its
    // option script finds the field by its class.
    if ($_civ_classic && count($_civ_products) > 1) $_civ_pid_for_form = 0;
    $_civ_hidden = get_token_field()
        . (($_civ_classic && $_civ_flags['has_product_choice']) ? '' : '<input type="hidden" name="product_id" value="' . ($_civ_pid_for_form ?: '') . '"' . ($_civ_classic ? ' class="product_id"' : '') . '>')
        // Whose quantity limits catalog_detail.php holds.
        . '<input type="hidden" name="pg_widget_id" value="' . (int)$widget_id . '">'
        . '<input type="hidden" name="current_url" value="' . h($_civ_current_url) . '">'
        // next_page_id: the "Sonraki Sayfa" widget config. catalog_detail.php
        // honors this on the SUCCESS path (preferred over the legacy
        // catalog_detail_pages table lookup) so a system-layout product page
        // can pick its own post-add destination without needing a
        // catalog_detail_pages row.
        . ($next_page_id > 0 ? '<input type="hidden" name="next_page_id" value="' . (int)$next_page_id . '">' : '')
        // No next page chosen: back to this product, where a notice with a
        // link to the cart says the add worked. (catalog_detail.php would
        // otherwise fall back to a catalog_detail_pages row a designed
        // product page does not have, and land the visitor on the home page.)
        . ($next_page_id > 0 ? '' : '<input type="hidden" name="next_url" value="' . h(_pg_sw_append_query($_civ_current_url, 'cart_added', (string)$_civ_pid_for_form)) . '">');
    $_civ_toast = ($next_page_id > 0) ? ''
        : pg_sw_cart_toast_script(isset($cfg['add_to_cart_toast_message']) ? $cfg['add_to_cart_toast_message'] : '',
                                  pg_sw_cart_url(0));

    // ── Variant chooser script + data payload ────────────────────────────
    // Only emitted when the URL slug pointed at a select-type product group
    // AND the group has at least one shared attribute. The payload is a
    // self-contained JSON blob carrying every variant's bound fields plus
    // the attribute → option map, so the JS can find the matching product
    // for the visitor's chosen combination without a server round-trip.
    //
    // The script (pg_civ_variants.js) wires:
    //   • change handler on every .pg-civ-variant-attr <select>
    //   • when ALL attributes are chosen → find matching product
    //   • update [data-pg-bind="prop:field;…"] elements with new values
    //   • refresh the product_id hidden input + Sepete Ekle disabled state
    //   • optional API call to confirm stock + grab any field not preloaded
    $_civ_variant_script = '';
    if ($_civ_variants_scripted) {
        $_civ_v_base = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/')
                     . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software')
                     . '/assets/js/';
        $_civ_v_v   = '26';  // bump on pg_civ_variants.js source changes
        $_civ_variant_script = pg_civ_variants_script($variant_data)
            . '<script src="' . h($_civ_v_base) . 'pg_civ_variants.js?v=' . $_civ_v_v . '" defer></script>';
    }

    // The product's own text first, where another product on the page shows
    // the same picture.
    if ($p) $_civ_html = pg_shop_html_with_texts($_civ_html, array((int)$p['id']));

    // The controls a shopper sees the product by another view with, over its
    // pictures. In an e-mail nothing could switch them.
    $_civ_scope = pg_sw_finish_scope();
    if (empty($_civ_scope['email']) && pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_view_shop.php');
        $_civ_html = pg_product_view_page($_civ_html, $_civ_variants_scripted ? array_keys($vproducts) : array($p ? (int)$p['id'] : 0),
            $p ? (int)$p['id'] : 0, $base_path, PG_PRODUCT_VIEW_BOUND);
    }

    // Both states of a switched flag kept: the one that is off carries
    // `hidden`, which a design's display utility (Bootstrap's d-flex is
    // !important) or its own display rule would beat. Two attribute selectors
    // with !important win over both. Printed before the elements so the
    // first paint obeys it.
    $_civ_flag_css = $_civ_switched
        ? '<style>[data-pg-variant-flag][hidden]{display:none!important}</style>'
        : '';

    // The styles of the options drawn by their kind, once a page.
    $_civ_choice_css = '';
    if (!empty($_civ_looks) && (strpos($_civ_html, 'pg-attr-options') !== false)) {
        $_civ_once = &_pg_once_state();
        if (empty($_civ_once['attribute_options'])) $_civ_choice_css = pg_product_attribute_option_styles();
        $_civ_once['attribute_options'] = true;
    }

    // A set drawn at an address of its own or of one variant: stock_notify.php,
    // and catalog_detail.php with an add to cart it refuses, send the visitor
    // back to the variant asked for. Not where the widget's group filter
    // leaves a variant without a page of its own.
    // $_civ_ask_names holds the products the page lets the visitor pick from.
    $_civ_own_pages = $is_select_group && $_civ_ask_names && ($product_address_name !== '')
            && (($product_group_id <= 0) || !array_diff(array_keys($vproducts), array_map('intval', db_values(
                "SELECT product FROM products_groups_xref WHERE product_group = '" . $product_group_id . "'"))));
    $_civ_drawn_address = ($_civ_variants_scripted && $_civ_own_pages) ? $product_address_name : '';

    if ($_civ_own_pages) {
        $_civ_hidden .= '<input type="hidden" name="drawn_address" value="' . h($product_address_name) . '">';
    }

    // The back-in-stock form, when a field or a button of it is drawn: the
    // controls sit in the add-to-cart form and name this one (form=""). On a
    // select group's page the variant script moves its product_id with the
    // variant picked (data-pg-stock-notify on the widget's form).
    $_civ_notify_html = (($_civ_notify_form !== '') && ($_civ_pid_for_form > 0) && (strpos($_civ_html, 'form="' . $_civ_notify_form . '"') !== false))
        ? '<form id="' . h($_civ_notify_form) . '" action="' . h($_civ_out_path . $_civ_sw_dir . '/stock_notify.php') . '" method="post" class="d-none"' . pg_form_values_mark('cart') . '>'
            . get_token_field()
            . '<input type="hidden" name="product_id" value="' . $_civ_pid_for_form . '">'
            . '<input type="hidden" name="send_to" value="' . h($_civ_current_url) . '">'
            . '<input type="hidden" name="drawn_address" value="' . h($_civ_drawn_address) . '">'
            . '</form>'
        : '';

    // The hidden form of the notice's "Stop waiting" button, while the
    // session offers to take a product's request back.
    if ($_civ_notify_html !== '') {
        $_civ_notify_html .= pg_stock_notify_withdraw_form_once('product', $_civ_out_path . $_civ_sw_dir . '/stock_notify.php', $_civ_current_url);
    }

    $_civ_classic_html = '';
    if ($_civ_classic) {
        $_civ_classic_html = pg_classic_page_scripts(array(
            'attributes' => $_civ_choices ?? array(), 'rows' => $_civ_var_rows ?? array(), 'notes' => $vproducts ?? array(),
            'item' => array('image_name' => $p['image_name'], 'short_description' => $values_shown['__short_description'], 'full_description' => $values_shown['__description'], 'details' => $values_shown['__details'], 'code' => $values_shown['__code']),
            'discounted' => $_civ_disc_prices, 'group_id' => $is_select_group ? $select_group_id : 0, 'product_id' => (int)$p['id'],
            'page_id' => _pg_sw_current_page_id(), 'cross_sell' => _pg_civ_matching_paths($tree_decoded, 'pg_classic_page_is_cross_sell') ? (int)($cfg['cross_sell_items'] ?? 3) : 0,
        ));
        $_civ_html = pg_classic_page_unbound($_civ_html);
    }

    pg_widget_load('cart');
    // No auto-prepended messages placeholder — designer controls placement
    // via a Messages content node inside the widget tree.
    return _pg_widget_layout_css_once()
         . $_civ_flag_css
         . $_civ_choice_css
         . '<form action="' . h($_civ_action) . '" method="post" data-pg-civ-form="1"' . ($_civ_classic ? ' class="software_catalog_detail"' : '') . pg_form_values_mark('cart')
         . ($_civ_notify_html !== '' ? ' data-pg-stock-notify="' . h($_civ_notify_form) . '"' : '') . '>'
         . $_civ_hidden
         . $_civ_html
         . $_civ_variant_script
         . ((strpos($_civ_html, ' data-pg-recipient-select="1"') !== false) ? _civ_recipient_script() : '')
         . _pg_qty_stepper_inline_js()
         . $_civ_classic_html
         . '</form>'
         . $_civ_notify_html
         . $_civ_after
         // A classic layout's search and currency forms, which its
         // controls name (form="").
         . ($_civ_search_form !== '' ? '<form id="' . h($_civ_search_form) . '" action="' . h($_civ_catalog['url']) . '" method="get" class="d-none"></form>' : '')
         . (count($_civ_currencies) > 1 ? pg_sw_currency_form_html($widget_id, $_civ_currencies, $_civ_current_url) : '')
         . $_civ_toast;
}

/**
 * Whether a product's page has nothing to add to the cart: the product shown
 * is out of stock (tracked, none left, no back order) and no other product
 * the page lets the visitor pick can be bought. Pure.
 *
 * @param array|null $product  row with inventory, inventory_quantity, backorder
 * @param array      $variants the group's products, each with out_of_stock '1' or '0'
 * @param bool       $choice   the page draws a choice between them
 * @return bool
 */
function pg_civ_sold_out($product, $variants = array(), $choice = false)
{
    if (!$product || !_pg_product_is_out_of_stock($product)) return false;
    foreach ($choice ? $variants : array() as $variant) {
        if ((string)$variant['out_of_stock'] !== '1') return false;
    }
    return true;
}

/**
 * Markup with `disabled` on every button that submits the form around it. A
 * button naming another form (form="…": "Notify me", the search) and one
 * already disabled stay as they are. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_civ_submits_disabled($html)
{
    $done = preg_replace_callback('/<(button|input)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/i', function ($m) {
        // The attributes without their values, but for the type's.
        $names = ' ' . strtolower(preg_replace('/=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+)/', '', $m[2])) . ' ';
        if (!preg_match('/\stype\s*=\s*["\']?submit\b/i', $m[2]) || preg_match('/\s(?:form|disabled)[\s\/]/', $names)) {
            return $m[0];
        }
        return '<' . $m[1] . ' disabled' . $m[2] . '>';
    }, (string)$html);
    return ($done === null) ? (string)$html : $done;
}

/**
 * The notice a page shows after an add to cart that stayed on it: the
 * message and, when the site has a cart page, a link to it. Fires when the
 * page loads with ?cart_added=<id> (the add form's next_url), then drops the
 * parameter so a refresh does not repeat it. Emitted once per page however
 * many widgets ask; the message is set as text, never as markup.
 */
function pg_sw_cart_toast_script($message, $cart_url)
{
    static $emitted = false;
    if ($emitted) return '';
    $emitted = true;
    $message = trim((string)$message);
    $data = array(
        'msg'   => ($message !== '') ? $message : lang('Product added to cart.'),
        'url'   => (string)$cart_url,
        'label' => lang('Go to cart'),
        'close' => lang('Close'),
    );
    return '<script>(function(){'
        . 'document.addEventListener("DOMContentLoaded",function(){try{'
        .   'var u=new URL(window.location.href);if(!u.searchParams.get("cart_added"))return;'
        .   'u.searchParams.delete("cart_added");history.replaceState({},"",u.pathname+u.search+u.hash);'
        .   'var d=' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
        .   'var c=document.createElement("div");c.className="pg-cart-toast";'
        .   'c.style.cssText="position:fixed;top:1rem;right:1rem;z-index:2147483600;min-width:260px;max-width:380px";'
        .   'c.innerHTML=\'<div class="toast align-items-center text-bg-success border-0 show" role="status" aria-live="polite"><div class="d-flex align-items-center"><div class="toast-body d-flex flex-wrap align-items-center gap-2 flex-grow-1"><i class="bi bi-cart-check" aria-hidden="true"></i><span class="pg-cart-toast-msg"></span></div><button type="button" class="btn-close btn-close-white me-2"></button></div></div>\';'
        .   'c.querySelector(".pg-cart-toast-msg").textContent=d.msg;'
        .   'if(d.url){var a=document.createElement("a");a.href=d.url;a.className="btn btn-sm btn-light ms-auto";a.textContent=d.label;c.querySelector(".toast-body").appendChild(a);}'
        .   'var x=c.querySelector(".btn-close");x.setAttribute("aria-label",d.close);x.addEventListener("click",function(){c.remove();});'
        .   'document.body.appendChild(c);'
        .   'var t=setTimeout(function(){c.remove();},6000);'
        .   'c.addEventListener("mouseenter",function(){clearTimeout(t);});'
        . '}catch(_){}});'
        . '})();</script>';
}

// ============================================================================
// Catalog RSS feed + structured data (JSON-LD) — system widget support
// ============================================================================
// Legacy Pinegrap already ships both an RSS feed (`?rss=true`) and
// schema.org JSON-LD structured data for products — see get_page.php's
// `elseif (isset($_GET['rss'])...)` branch and get_page_content.php's
// STRUTURED_DATA splice. BUT both of those are gated on `page.page_type`
// being one of the legacy values ('catalog', 'catalog detail', …) — a page
// built with the visual designer's "Katalog Ürünleri" (catalog_listing) /
// "Ürün Detay" (catalog_item_view) system widgets is typically
// page_type='standard' and never matches, so it silently got neither
// feature. The functions below extend both features to those pages,
// reusing the same product-resolution conventions as
// _render_system_widget_catalog_listing / _render_system_widget_catalog_item_view
// so the feed/structured-data always matches what the visitor actually sees.

// Resolve the "active" product group for RSS/structured-data purposes the
// same way _render_system_widget_catalog_listing resolves it for HTML
// rendering: the widget's configured product_group_id, overridable via the
// URL's drill-down segment (/<page-slug>/<group-slug>) or ?cat=<slug> on a
// homepage-hosted catalog. Intentionally simpler than the full HTML
// renderer's resolution (no search/attribute-filter state) — a feed
// represents "which product set", not one visitor's current query.
function _pg_catalog_listing_resolve_active_group($product_group_id, $page_slug_full)
{
    $active_group_id   = (int)$product_group_id;
    $listing_page_slug = $page_slug_full;
    $slash = mb_strpos($listing_page_slug, '/', 0, 'UTF-8');
    if ($slash !== false) $listing_page_slug = mb_substr($listing_page_slug, 0, $slash, 'UTF-8');
    $is_homepage = ($listing_page_slug === '');

    $segment = '';
    if ($is_homepage) {
        $segment = (isset($_GET['cat']) && is_scalar($_GET['cat'])) ? trim((string)$_GET['cat']) : '';
    } elseif ($page_slug_full !== '' && $slash !== false) {
        $segment = mb_substr($page_slug_full, $slash + 1, null, 'UTF-8');
        $next = mb_strpos($segment, '/', 0, 'UTF-8');
        if ($next !== false) $segment = mb_substr($segment, 0, $next, 'UTF-8');
        $segment = urldecode(trim($segment));
    }
    if ($segment !== '' && strlen($segment) <= 200) {
        $found = (int)db_value(
            "SELECT id FROM product_groups WHERE address_name = '" . e($segment) . "' AND enabled = 1 LIMIT 1"
        );
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
        if ($found > 0 && !pg_catalog_group_closed($found)) $active_group_id = $found;
    }
    return $active_group_id;
}

// Expand each of $root_ids into [self + every enabled descendant group id].
//
// Product groups nest, and almost every catalog operation that says "the
// products in this group" actually means "the products anywhere under this
// group" — the legacy catalog's get_products_in_product_group() and
// get_price_range() are both recursive for exactly this reason. A shop root
// typically holds NO products directly; they all live in sub-categories, so a
// direct-membership query returns nothing at all.
//
// Walks product_groups in PHP rather than issuing a recursive SQL CTE. The
// product runs on MySQL 5.7, which has no CTEs, so every place in this module
// that needs a group subtree (listing scope, attribute filter panel, group
// search, price ranges, feeds) goes through this helper and an IN (...) list.
// The table is small and the walk is cheap on ordinary catalog renders.
//
// Returns array(root_id => array(ids…)). Cycles and pathological depth are
// guarded; a group is never visited twice.
function _pg_catalog_group_subtree_ids($root_ids)
{
    $roots = array();
    foreach ((array)$root_ids as $r) {
        $r = (int)$r;
        if ($r > 0) $roots[$r] = true;
    }
    if (!$roots) return array();

    $rows = db_items("SELECT id, parent_id FROM product_groups WHERE enabled = 1");
    $kids = array();
    if (is_array($rows)) {
        foreach ($rows as $r) {
            $kids[(int)$r['parent_id']][] = (int)$r['id'];
        }
    }

    $out = array();
    foreach (array_keys($roots) as $root) {
        $acc   = array();
        $stack = array($root);
        $guard = 5000;
        while ($stack && $guard-- > 0) {
            $cur = array_pop($stack);
            if (isset($acc[$cur])) continue;   // also guards cycles
            $acc[$cur] = true;
            if (isset($kids[$cur])) {
                foreach ($kids[$cur] as $k) $stack[] = $k;
            }
        }
        $out[$root] = array_keys($acc);
    }
    return $out;
}

// Column set shared by every product row we pull for RSS / JSON-LD — kept in
// one place so the feed and the structured data always describe the product
// identically. Mirrors the columns _render_system_widget_catalog_listing /
// _render_system_widget_catalog_item_view already select for HTML rendering.
function _pg_catalog_rss_product_columns()
{
    return "products.id, products.name, products.title, products.address_name,
            products.short_description, products.full_description,
            products.meta_description, products.price, products.image_name,
            products.timestamp, products.inventory, " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity,
            products.backorder, products.mpn, products.gtin, products.brand,
            products.google_product_category, products.selection_type"
            . pg_preorder_select_sql('products', pg_product_preorder_ready());
}

// The feed's ORDER BY for the listing's own sort setting: 'created_at',
// 'newest' and 'id' are the order the products were added, as in
// pg_catalog_listing_sort_sql(). In a group anything else is the group's
// order (_pg_sort); without one, the products added last come first.
function _pg_catalog_rss_order_sql($field, $direction, $in_group, $price_sql = 'products.price')
{
    $direction = ($direction === 'ASC') ? 'ASC' : 'DESC';

    switch ((string) $field) {
        case 'name':
            return 'products.short_description ' . $direction . ', products.id DESC';
        case 'price':
            return $price_sql . ' ' . $direction . ', products.id DESC';
        case 'newest':
        case 'created_at':
        case 'id':
            return 'products.id ' . $direction;
    }

    return $in_group ? ('_pg_sort ' . $direction . ', products.id DESC') : 'products.id DESC';
}

// Pull the enabled product rows a catalog_listing RSS/JSON-LD feed should
// list, without the search/attribute-filter/pagination state (a feed lists
// the browsable set, not one visitor's current page/query).
//
// Membership is resolved over the group's WHOLE SUBTREE, matching the legacy
// catalog feed's get_products_in_product_group($id, $multilevel = true). A
// direct-membership query is wrong here: a shop root usually has no products
// of its own — every product hangs off a sub-category — so direct membership
// yields an empty <channel> even though the page clearly lists products.
//
// Capped at $limit rows so a huge catalog can't produce an unbounded feed.
function _pg_catalog_listing_rss_products($active_group_id, $order_by_field = 'sort_order', $order_by_direction = 'DESC', $limit = 250)
{
    $active_group_id    = (int)$active_group_id;
    $limit               = max(1, min(1000, (int)$limit));
    $order_by_direction  = (strtoupper($order_by_direction) === 'ASC') ? 'ASC' : 'DESC';

    $group_join    = '';
    $extra_select  = '';
    // A feed is everybody's: the offer prices of a visitor with no account.
    $price_sql     = ($order_by_field === 'price') ? pg_catalog_listing_price_sql(get_discounted_product_prices(false)) : 'products.price';
    if ($active_group_id > 0) {
        $subtree = _pg_catalog_group_subtree_ids(array($active_group_id));
        $ids     = isset($subtree[$active_group_id]) ? $subtree[$active_group_id] : array($active_group_id);
        $id_list = implode(',', array_map('intval', $ids));

        $group_join = "INNER JOIN products_groups_xref xref
                          ON xref.product = products.id
                         AND xref.product_group IN ($id_list)";
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
        $open_products = pg_catalog_open_below_sql($active_group_id)['products'];
        if ($open_products !== '') $group_join .= " AND $open_products";
        // A product can sit in several groups of the same subtree, so the
        // per-group sort_order has to be aggregated rather than read raw —
        // otherwise which row wins is arbitrary.
        $extra_select = ", MIN(xref.sort_order) AS _pg_sort";
        $order_sql = _pg_catalog_rss_order_sql($order_by_field, $order_by_direction, true, $price_sql);
    } else {
        $order_sql = _pg_catalog_rss_order_sql($order_by_field, $order_by_direction, false, $price_sql);
    }

    return db_items(
        "SELECT " . _pg_catalog_rss_product_columns() . $extra_select . "
         FROM products
         $group_join
         WHERE products.enabled = 1
         GROUP BY products.id
         ORDER BY $order_sql
         LIMIT $limit"
    );
}

// Resolve the single product a catalog_item_view widget is currently
// showing — mirrors the address_name/pid resolution + select-type
// product_group → representative-variant fallback already implemented in
// _render_system_widget_catalog_item_view (functions.php, above), trimmed
// to only the columns RSS/JSON-LD need. When the URL doesn't pin a specific
// product (e.g. the feed URL just points at the widget's page with no
// /<slug> or ?pid=), falls back to the group's first enabled product —
// same "representative" convention the widget itself uses.
function _pg_catalog_item_resolve_product($product_group_id)
{
    $product_group_id     = (int)$product_group_id;
    $product_address_name = '';
    $product_id_direct    = 0;

    $page_full = isset($_GET['page']) ? (string)$_GET['page'] : '';
    if ($page_full !== '') {
        $slash = mb_strpos($page_full, '/', 0, 'UTF-8');
        if ($slash !== false) {
            $seg  = mb_substr($page_full, $slash + 1, null, 'UTF-8');
            $next = mb_strpos($seg, '/', 0, 'UTF-8');
            if ($next !== false) $seg = mb_substr($seg, 0, $next, 'UTF-8');
            $seg = urldecode(trim($seg));
            if ($seg !== '' && strlen($seg) <= 200) $product_address_name = $seg;
        }
    }
    if ($product_address_name === '' && isset($_GET['pid']) && (int)$_GET['pid'] > 0) {
        $product_id_direct = (int)$_GET['pid'];
    }

    $cols = _pg_catalog_rss_product_columns();
    $group_filter = ($product_group_id > 0)
        ? "AND EXISTS (SELECT 1 FROM products_groups_xref pgx WHERE pgx.product = products.id AND pgx.product_group = '" . $product_group_id . "')"
        : '';

    $p = null;
    if ($product_address_name !== '') {
        $p = db_page_item(
            "SELECT $cols FROM products
             WHERE products.enabled = 1 AND products.address_name = '" . e($product_address_name) . "' $group_filter
             LIMIT 1"
        );
        if (!$p) {
            // Slug may point at a select-type product_group (variant chooser
            // landing page) — fall back to its first enabled product.
            $grp_id = _civ_select_group_id($product_address_name);
            if ($grp_id > 0) {
                $p = db_page_item(
                    "SELECT $cols FROM products
                     INNER JOIN products_groups_xref pgx ON pgx.product = products.id
                     WHERE products.enabled = 1 AND pgx.product_group = '$grp_id'
                     ORDER BY pgx.sort_order ASC, products.id ASC LIMIT 1"
                );
            }
        }
    } elseif ($product_id_direct > 0) {
        $p = db_page_item(
            "SELECT $cols FROM products
             WHERE products.enabled = 1 AND products.id = '" . $product_id_direct . "' $group_filter
             LIMIT 1"
        );
    } elseif ($product_group_id > 0) {
        $p = db_page_item(
            "SELECT $cols FROM products
             INNER JOIN products_groups_xref pgx ON pgx.product = products.id
             WHERE products.enabled = 1 AND pgx.product_group = '" . $product_group_id . "'
             ORDER BY pgx.sort_order ASC, products.id ASC LIMIT 1"
        );
    }

    // Asked for by its address; the group chosen for the page is the page's
    // own to show.
    if ($p && ($product_address_name !== '' || $product_id_direct > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
        if (!empty($grp_id) ? pg_catalog_group_closed($grp_id) : pg_catalog_product_closed($p['id'])) $p = null;
    }
    return $p;
}

// The id of the select group (variant chooser) an address names, 0 for none.
function _civ_select_group_id($address_name)
{
    return (int)db_page_value(
        "SELECT id FROM product_groups
         WHERE address_name = '" . e($address_name) . "' AND enabled = 1 AND display_type = 'select'
         LIMIT 1"
    );
}

// The product a page's address names for its catalog_item_view widget
// (/<page>/<product address>, or ?pid= on the bare page), as
// _pg_catalog_item_resolve_product() finds it; null when the address names
// none (the bare page, a group's address). On a page that carries a
// catalog_listing beside the widget, such an address is the product's page.
function _pg_catalog_item_address_product($product_group_id)
{
    $full = isset($_GET['page']) ? (string)$_GET['page'] : '';
    $slash = mb_strpos($full, '/', 0, 'UTF-8');
    $segment = '';
    if ($slash !== false) {
        $segment = mb_substr($full, $slash + 1, null, 'UTF-8');
        $next = mb_strpos($segment, '/', 0, 'UTF-8');
        if ($next !== false) $segment = mb_substr($segment, 0, $next, 'UTF-8');
        $segment = urldecode(trim($segment));
    }
    if (strlen($segment) > 200) return null;
    $by_pid = ($segment === '') && isset($_GET['pid']) && is_scalar($_GET['pid']) && ((int)$_GET['pid'] > 0);
    if (($segment === '') && !$by_pid) return null;

    $product = _pg_catalog_item_resolve_product($product_group_id);
    if (!is_array($product)) return null;

    // Another address is a group's: a drill-down or a variant chooser.
    if (($segment !== '') && (mb_strtolower((string)$product['address_name'], 'UTF-8') !== mb_strtolower($segment, 'UTF-8'))) {
        return null;
    }
    return $product;
}

// True when a tracked product with no backorder has zero quantity left —
// same derivation used throughout the codebase (legacy RSS branch, JSON-LD
// splice, catalog widgets).
function _pg_product_is_out_of_stock($product)
{
    return (!empty($product['inventory']) && empty($product['backorder']) && (int)$product['inventory_quantity'] <= 0);
}

// gid => "Root > Child > Grandchild" for every group under $root_id (root
// included, and used as the first path segment). Feeds this to <g:product_type>,
// which Google Shopping expects as a ' > '-delimited category trail — legacy
// builds the same string while recursing in get_products_in_product_group().
// $say gives each group's name another wording (pg_jsonld_page_text()).
function _pg_catalog_group_paths($root_id, $say = null)
{
    $root_id = (int)$root_id;
    if ($root_id <= 0) return array();

    $rows = db_items("SELECT id, parent_id, name FROM product_groups WHERE enabled = 1");
    $by_id = array();
    $kids  = array();
    if (is_array($rows)) {
        foreach ($rows as $r) {
            $by_id[(int)$r['id']] = ($say === null) ? (string)$r['name'] : (string)$say((string)$r['name']);
            $kids[(int)$r['parent_id']][] = (int)$r['id'];
        }
    }
    if (!isset($by_id[$root_id])) return array();

    $paths = array();
    $stack = array(array($root_id, $by_id[$root_id]));
    $guard = 5000;
    while ($stack && $guard-- > 0) {
        list($cur, $path) = array_pop($stack);
        if (isset($paths[$cur])) continue;   // cycle guard
        $paths[$cur] = $path;
        if (isset($kids[$cur])) {
            foreach ($kids[$cur] as $k) {
                if (!isset($by_id[$k])) continue;
                $stack[] = array($k, $path . ' > ' . $by_id[$k]);
            }
        }
    }
    return $paths;
}

// product_id => group path, for every product anywhere under $root_id.
// A product can belong to several groups in the same subtree; we keep the
// DEEPEST path, since the most specific category is the useful one for a
// shopping feed (an office chair variant reads "Ofis Malzemeleri > Ofis
// Sandalyesi", not just "Ofis Malzemeleri"). $say as in _pg_catalog_group_paths().
function _pg_catalog_product_group_paths($root_id, $say = null)
{
    $paths = _pg_catalog_group_paths($root_id, $say);
    if (!$paths) return array();

    $id_list = implode(',', array_map('intval', array_keys($paths)));
    $rows = db_items(
        "SELECT product AS pid, product_group AS gid
         FROM products_groups_xref
         WHERE product_group IN ($id_list)"
    );
    $out = array();
    if (is_array($rows)) {
        foreach ($rows as $r) {
            $pid = (int)$r['pid'];
            $gid = (int)$r['gid'];
            if (!isset($paths[$gid])) continue;
            if (!isset($out[$pid]) || substr_count($paths[$gid], '>') > substr_count($out[$pid], '>')) {
                $out[$pid] = $paths[$gid];
            }
        }
    }
    return $out;
}

// Build one Google-Shopping-namespaced RSS <item> for a product row (as
// returned by _pg_catalog_listing_rss_products / _pg_catalog_item_resolve_product).
// Field mapping mirrors the legacy get_page.php RSS branch's <item> (title,
// link, description, g:price, g:condition, g:id, g:availability, …) — see
// that file's `elseif (isset($_GET['rss'])...)` block for the original.
// $extra accepts:
//   'sale_price_cents' — offer-discounted price, emitted as <g:sale_price>
//   'product_type'     — " > "-delimited category trail for <g:product_type>
//   'gallery'          — gallery file names (_pg_product_rss_galleries()) for
//                        <g:additional_image_link>; given only under the
//                        Structured data switch
//   'content'          — the product's row of pg_unit_price_feed_products()
//                        for <g:unit_pricing_measure>
// A donation with an open amount has no price to name, and a feed item may
// not go without one or say 0.00: no item ('').
function _pg_build_product_rss_item($product, $detail_url, $extra = array())
{
    if (pg_catalog_product_open_amount($product)) {
        return '';
    }

    if (!is_array($extra)) $extra = array();
    $currency_code = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '';
    $title       = _pg_product_rss_title($product);
    $description = _pg_product_rss_description($product);
    $price_decimal = sprintf('%01.2f', ((int)$product['price']) / 100);

    // Offer-driven sale price. Only emitted when it actually undercuts the
    // sticker price, so a same-value offer doesn't produce a pointless tag.
    $sale_price = '';
    $paid_cents = (int)$product['price'];
    if (isset($extra['sale_price_cents'])) {
        $_sale_cents = (int)round($extra['sale_price_cents']);
        if ($_sale_cents > 0 && $_sale_cents < (int)$product['price']) {
            $paid_cents = $_sale_cents;
            $sale_price = '<g:sale_price>' . sprintf('%01.2f', $_sale_cents / 100) . ' ' . h($currency_code) . '</g:sale_price>';
        }
    }
    $product_type = (isset($extra['product_type']) && $extra['product_type'] !== '')
        ? '<g:product_type>' . h($extra['product_type']) . '</g:product_type>'
        : '';

    $image_link = '';
    if (!empty($product['image_name'])) {
        $image_url = pg_product_picture_url($product['image_name'], URL_SCHEME . HOSTNAME_SETTING . (defined('PATH') ? PATH : '/'));
        $image_link = ($image_url !== '') ? '<g:image_link>' . h($image_url) . '</g:image_link>' : '';
    }
    if (!empty($extra['gallery'])) {
        $image_link .= _pg_product_rss_additional_images_xml(
            isset($product['image_name']) ? $product['image_name'] : '',
            $extra['gallery'],
            URL_SCHEME . HOSTNAME_SETTING . (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/')
        );
    }
    $category = '';
    if (!empty($product['google_product_category'])) {
        $category = '<g:google_product_category>' . h(trim($product['google_product_category'])) . '</g:google_product_category>';
    }
    $gtin = pg_product_feed_gtin($product['gtin'] ?? '');
    $gtin = ($gtin !== '') ? '<g:gtin>' . h($gtin) . '</g:gtin>' : '';
    $brand = !empty($product['brand']) ? '<g:brand>' . h(trim($product['brand'])) . '</g:brand>' : '';
    $mpn   = !empty($product['mpn'])   ? '<g:mpn>' . h(trim($product['mpn'])) . '</g:mpn>' : '';
    $pubdate = !empty($product['timestamp']) ? '<pubDate>' . h(date('r', (int)$product['timestamp'])) . '</pubDate>' : '';

    return '<item>
            <title>' . h($title) . '</title>
            <link>' . h($detail_url) . '</link>
            <guid isPermaLink="true">' . h($detail_url) . '</guid>
            ' . $pubdate . '
            <description>' . h($description) . '</description>
            ' . $image_link . '
            <g:price>' . $price_decimal . ' ' . h($currency_code) . '</g:price>
            ' . $sale_price . pg_unit_price_google_xml($extra['content'] ?? null, $paid_cents, $currency_code) . '
            <g:condition>new</g:condition>
            <g:id>' . (int)$product['id'] . '</g:id>
            ' . $category . '
            ' . $gtin . '
            ' . $brand . '
            ' . $mpn . '
            ' . $product_type . '
            ' . _pg_product_rss_stock_xml($product, pg_preorder_today()) . '
        </item>';
}

// What a catalog page's feed, designed or classic, says of a product's stock:
// a running pre-order with its day, as in the shopping feeds, out of stock
// once its limit is reached. $product: inventory, inventory_quantity,
// backorder and the columns of pg_preorder_select_sql(); $full null reads
// pg_preorder_full().
function _pg_product_rss_stock_xml($product, $today, $full = null)
{
    $date = pg_preorder_active_date($product, $today);

    if (($full === null) ? pg_preorder_full($product, $today) : $full) {
        $availability = 'out of stock';
        $date = '';
    } elseif ($date !== '') {
        $availability = 'preorder';
    } else {
        $availability = _pg_product_is_out_of_stock($product) ? 'out of stock' : 'in stock';
    }

    return '<g:availability>' . $availability . '</g:availability>'
        . (($date !== '') ? '<g:availability_date>' . h(pg_preorder_moment($date)) . '</g:availability_date>' : '');
}

// The <g:additional_image_link> elements of a product feed item: the
// gallery file names $gallery after the item's picture $image_name, in the
// order given, each address once and never the picture's own, ten at most
// (Merchant Center reads no more). $base_url is scheme, host and site path,
// ending in "/". Pure.
function _pg_product_rss_additional_images_xml($image_name, $gallery, $base_url)
{
    $main = trim((string)$image_name);
    $seen = array('' => true, pg_product_picture_url($main, $base_url) => true);
    $xml  = '';
    $count = 0;
    foreach ((array)$gallery as $file_name) {
        $url = pg_product_picture_url($file_name, $base_url);
        if (isset($seen[$url])) continue;
        $seen[$url] = true;
        $xml .= '<g:additional_image_link>' . h($url) . '</g:additional_image_link>';
        if (++$count >= 10) break;
    }
    return $xml;
}

// The gallery of products $product_ids for their feed items: file names
// in the order the shop saved (pg_product_more_images()), as the product page,
// its JSON-LD and the product feeds give it, only files every visitor opens
// (pg_product_pictures_given()) and pictures on another site. Product id =>
// list of names; none under the Structured data switch turned off.
function _pg_product_rss_galleries($product_ids)
{
    if (!pg_feed_structured_data_on() || !function_exists('pg_files_public_sql')) {
        return array();
    }
    $galleries = pg_product_more_images($product_ids);
    if (!$galleries) return array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
    $open = pg_product_pictures_given(call_user_func_array('array_merge', array_values($galleries)));
    $out  = array();
    foreach ($galleries as $id => $names) {
        $names = pg_product_pictures_keep_open($names, $open);
        if ($names) $out[$id] = $names;
    }
    return $out;
}

// Resolve the absolute detail-page URL for a product listed in a
// catalog_listing feed. Prefers the widget's configured detail_page_id
// (same convention _render_system_widget_catalog_listing uses for its
// "İncele" links); falls back to the listing page itself with a ?pid=
// query param when no detail page is configured.
function _pg_catalog_listing_product_url($product, $listing_page_name, $detail_page_name)
{
    $base_path = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    if ($detail_page_name !== '' && !empty($product['address_name'])) {
        return URL_SCHEME . HOSTNAME_SETTING . $base_path . encode_url_path($detail_page_name) . '/' . encode_url_path($product['address_name']);
    }
    return URL_SCHEME . HOSTNAME_SETTING . $base_path . encode_url_path($listing_page_name) . '?pid=' . (int)$product['id'];
}

// The address of a catalog feed's page as it was asked for: $base (scheme,
// host and site path, as OUTPUT_PATH writes it), the page name and the
// address segment that follows it in $page_full ($_GET['page'], already
// decoded), each percent-encoded. Safe in XML as it is. Pure.
function _pg_catalog_feed_page_link($base, $page_name, $page_full)
{
    $page_full = (string)$page_full;
    $slash     = mb_strpos($page_full, '/', 0, 'UTF-8');
    $segment   = ($slash !== false) ? mb_substr($page_full, $slash + 1, null, 'UTF-8') : '';
    return (string)$base . encode_url_path((string)$page_name) . ($segment !== '' ? '/' . encode_url_path($segment) : '');
}

// The name and description a catalog list's feed takes from its active
// group: title, else short description, else name; meta description, else
// the full description as text, else the name. $page_name for both when
// the group is 0 or gone. Returns array('title' => , 'description' => ),
// neither escaped.
function _pg_catalog_group_channel($group_id, $page_name)
{
    $out = array('title' => (string)$page_name, 'description' => (string)$page_name);
    if ((int)$group_id <= 0) return $out;
    $grp = db_item(
        "SELECT name, title, short_description, meta_description, full_description
         FROM product_groups WHERE id = '" . (int)$group_id . "' LIMIT 1"
    );
    if (!is_array($grp)) return $out;
    if (!empty($grp['title']))                  $out['title'] = trim($grp['title']);
    elseif (!empty($grp['short_description']))  $out['title'] = trim($grp['short_description']);
    elseif (!empty($grp['name']))               $out['title'] = trim($grp['name']);

    if (!empty($grp['meta_description']))       $out['description'] = trim($grp['meta_description']);
    elseif (!empty($grp['full_description']))   $out['description'] = trim(convert_html_to_text($grp['full_description']));
    else                                        $out['description'] = $out['title'];
    return $out;
}

// Build the RSS channel pieces (title/link/description/items) for a
// catalog_listing system widget's page. Returned as an array rather than a
// full <rss> document because the caller (get_page.php) needs to slot these
// into the SAME $output_channel_* variables the legacy rss branch already
// assembles into the final XML — see that file's fallback `else` block.
function _pg_build_catalog_listing_rss_parts($page_id, $page_name, $widget)
{
    $cfg = $widget['cfg'];
    $active_group_id = _pg_catalog_listing_resolve_active_group(
        $widget['product_group_id'],
        isset($_GET['page']) ? (string)$_GET['page'] : ''
    );
    $order_by_field     = isset($cfg['order_by_field']) ? (string)$cfg['order_by_field'] : 'sort_order';
    $order_by_direction = (isset($cfg['order_by_direction']) && strtoupper($cfg['order_by_direction']) === 'ASC') ? 'ASC' : 'DESC';
    $max_results = (isset($cfg['max_results']) && (int)$cfg['max_results'] > 0) ? (int)$cfg['max_results'] : 250;

    $products = _pg_catalog_listing_rss_products($active_group_id, $order_by_field, $order_by_direction, $max_results);

    $detail_page_id   = isset($cfg['detail_page_id']) ? (int)$cfg['detail_page_id'] : 0;
    $detail_page_name = ($detail_page_id > 0)
        ? (string)db_value("SELECT page_name FROM page WHERE page_id = '" . $detail_page_id . "' LIMIT 1")
        : '';

    // Channel link mirrors the URL that produced the feed, so a drilled feed
    // (/<page>/<group-slug>?rss=true) points back at that sub-category rather
    // than the catalog root.
    $base_path = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $channel_link = _pg_catalog_feed_page_link(URL_SCHEME . HOSTNAME_SETTING . $base_path, $page_name, isset($_GET['page']) ? (string)$_GET['page'] : '');

    // Channel title / description describe the ACTIVE GROUP, falling back to
    // the host page — same precedence chain the legacy catalog feed uses
    // (group title → group short_description → page title → page name;
    //  group meta_description → plain-text full_description → page name).
    $_channel      = _pg_catalog_group_channel($active_group_id, $page_name);
    $channel_title = $_channel['title'];
    $channel_desc  = $_channel['description'];

    // Offer prices + category trails, resolved once for the whole feed.
    $_disc  = function_exists('get_discounted_product_prices') ? get_discounted_product_prices(false) : array();
    if (!is_array($_disc)) $_disc = array();
    $_paths = ($active_group_id > 0) ? _pg_catalog_product_group_paths($active_group_id) : array();

    $items = '';
    if (is_array($products)) {
        // No picture whose file was deleted and no placeholder, asked once for the feed.
        $products = pg_shop_rows_pictures_given($products);
        $_gallery = _pg_product_rss_galleries(array_column($products, 'id'));
        $_contents = pg_unit_price_feed_products(array_column($products, 'id'));
        foreach ($products as $product) {
            $_pid = (int)$product['id'];
            $items .= _pg_build_product_rss_item(
                $product,
                _pg_catalog_listing_product_url($product, $page_name, $detail_page_name),
                array(
                    'sale_price_cents' => isset($_disc[$_pid]) ? $_disc[$_pid] : null,
                    'product_type'     => isset($_paths[$_pid]) ? $_paths[$_pid] : '',
                    'gallery'          => isset($_gallery[$_pid]) ? $_gallery[$_pid] : array(),
                    'content'          => $_contents[$_pid] ?? null,
                )
            );
        }
    }

    return array(
        'title'       => h($channel_title),
        'link'        => $channel_link,
        'description' => h(html_entity_decode($channel_desc, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
        'items'       => $items,
    );
}

// Build the RSS channel pieces for a catalog_item_view system widget's page
// — a single-item feed for whichever product the URL currently resolves to
// (see _pg_catalog_item_resolve_product). Same return shape as
// _pg_build_catalog_listing_rss_parts.
function _pg_build_catalog_item_rss_parts($page_id, $page_name, $widget)
{
    $product = _pg_catalog_item_resolve_product($widget['product_group_id']);

    $base_path = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $channel_link = _pg_catalog_feed_page_link(URL_SCHEME . HOSTNAME_SETTING . $base_path, $page_name, isset($_GET['page']) ? (string)$_GET['page'] : '');

    $items = '';
    $title = $page_name;
    if (is_array($product)) {
        $_pid   = (int)$product['id'];
        $product['image_name'] = pg_shop_picture_given($product['image_name'], $_pid);
        $_disc  = function_exists('get_discounted_product_prices') ? get_discounted_product_prices(false) : array();
        if (!is_array($_disc)) $_disc = array();
        $_paths = ($widget['product_group_id'] > 0) ? _pg_catalog_product_group_paths($widget['product_group_id']) : array();
        $_gallery = _pg_product_rss_galleries(array($_pid));
        $items  = _pg_build_product_rss_item($product, $channel_link, array(
            'sale_price_cents' => isset($_disc[$_pid]) ? $_disc[$_pid] : null,
            'product_type'     => isset($_paths[$_pid]) ? $_paths[$_pid] : '',
            'gallery'          => isset($_gallery[$_pid]) ? $_gallery[$_pid] : array(),
            'content'          => pg_unit_price_feed_products(array($_pid))[$_pid] ?? null,
        ));
        $title  = _pg_product_rss_title($product);
    }

    return array(
        'title'       => h($title),
        'link'        => $channel_link,
        'description' => h($title),
        'items'       => $items,
    );
}

// ── Structured data (JSON-LD) ────────────────────────────────────────────
// Single Product JSON-LD (schema.org), field-mapped to match the legacy
// get_page_content.php STRUTURED_DATA splice (name/description/sku/brand/
// mpn/gtin/offers.price/offers.availability/…) — see that file's `case
// 'catalog detail':` block. The legacy "review"/"aggregateRating" hard-coded
// placeholder block is intentionally NOT replicated here — that was a
// stop-gap ("google require it so we set random" per its own comment) and
// shipping fabricated ratings from a NEW code path isn't something to carry
// forward by default. The real aggregateRating is added only when the
// page's comments widget shows this product's reviews with their stars
// ($rating_shown, pg_comment_product_view_rating_shown()): markup may
// describe only reviews a visitor can read on the page.
//
// $questions: the product's answered questions the page shows
// (pg_product_question_jsonld()), carried as the Product's subjectOf.
// $category_root: the group the page's products come from; the trail down to
// the product's group is its category (pg_product_jsonld_category()).
// On a page in another language the name, the description and the category
// are the words that page shows (pg_jsonld_page_text()); codes and brand stay.
function _pg_build_product_jsonld($product, $canonical_url, $rating_shown = false, $questions = array(), $category_root = 0)
{
    $description = pg_product_jsonld_description($product);

    $data = array(
        '@context'    => 'https://schema.org/',
        '@type'       => 'Product',
        'name'        => pg_jsonld_product_name($product),
    );
    if ($description !== '') $data['description'] = $description;
    $data['sku'] = isset($product['name']) ? $product['name'] : '';
    if (!empty($product['brand']))  $data['brand'] = array('@type' => 'Brand', 'name' => $product['brand']);
    if (!empty($product['mpn']))    $data['mpn']  = $product['mpn'];
    // Digits with a right check digit, or none: an ISBN is stored with its dashes.
    $gtin = pg_product_feed_gtin($product['gtin'] ?? '');
    if ($gtin !== '')               $data['gtin'] = $gtin;

    // The offer price everybody gets is the price the page shows a visitor
    // who is not signed in (pg_page_offer_prices(false)); in a
    // market it is the market's, in its currency.
    $offer_ends = array();
    $offer_prices = pg_page_offer_prices(false, $offer_ends);
    $product_id = isset($product['id']) ? (int)$product['id'] : 0;
    $offer_price = isset($offer_prices[$product_id]) ? $offer_prices[$product_id] : null;
    $price = pg_product_jsonld_price($product_id, isset($product['price']) ? $product['price'] : 0, $offer_price,
        isset($offer_ends[$product_id]) ? $offer_ends[$product_id] : null, date('Y-m-d'));

    // A donation with an open amount has no price to name: no offer, rather
    // than one of 0.00.
    if (!pg_catalog_product_open_amount($product)) {
        $data['offers'] = array(
            '@type'           => 'Offer',
            'url'             => $canonical_url,
            'priceCurrency'   => $price['currency'],
            'price'           => sprintf('%01.2f', $price['cents'] / 100),
            'itemCondition'   => 'https://schema.org/NewCondition',
        ) + pg_product_jsonld_stock($product, date('Y-m-d'));

        // Google's merchant listing facts ride on the offer (shipping cost and
        // time, return policy): the values of Settings, else the shipping
        // methods'; nothing for digital products.
        if (pg_merchant_jsonld_configured()) {
            $merchant_shippable = isset($product['shippable'])
                ? (int) $product['shippable']
                : (int) db_value("SELECT shippable FROM products WHERE id = '" . e(isset($product['id']) ? $product['id'] : 0) . "'");

            foreach (pg_product_merchant_jsonld_parts($merchant_shippable, $product_id, $data['offers']) as $merchant_key => $merchant_value) {
                $data['offers'][$merchant_key] = $merchant_value;
            }
        }
    }

    if ($rating_shown && (($aggregate_rating = pg_review_product_aggregate_jsonld(isset($product['id']) ? $product['id'] : 0)) !== null)) {
        $data['aggregateRating'] = $aggregate_rating;
    }

    if (is_array($questions) && $questions) {
        $data['subjectOf'] = array_values($questions);
    }

    // The picture and gallery, the category and a real end of the price,
    // as the classic catalog detail page writes them.
    return pg_product_jsonld_apply_parts($data, array(
        'image'             => pg_product_jsonld_images($product_id, isset($product['image_name']) ? $product['image_name'] : ''),
        'category'          => pg_product_jsonld_category($product_id, $category_root),
        'meanings'          => pg_product_jsonld_meanings($product_id),
        'price_valid_until' => $price['valid_until'],
        'unit_price'        => pg_product_jsonld_unit_price($product_id, $price),
    ));
}

// ItemList JSON-LD for a catalog list: one ListItem per product given, in
// that order (pg_catalog_list_jsonld()); null for no product.
function _pg_build_catalog_listing_jsonld($products, $listing_page_name, $detail_page_name = '')
{
    return pg_catalog_list_jsonld($products, URL_SCHEME . HOSTNAME_SETTING . (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/'),
        (string) $listing_page_name, (string) $detail_page_name);
}
