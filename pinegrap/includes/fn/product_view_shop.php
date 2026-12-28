<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The attributes a shopper looks at a product by (their use is "view": a lamp
 * lit and unlit) on the shop's pages: the control in the tools row of a
 * designed Catalog List and over the pictures of a product page, designed or
 * classic, and each picture bound to an option. Required by those pages only
 * in a shop that has such an attribute. The script that switches the pictures
 * is assets/js/pg_product_view.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_choice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

/**
 * The views a kind of page draws.
 *
 * @param bool $list true for a list, false for a product page
 * @return array attribute id => PG_ATTRIBUTE_VIEW_SWITCH or PG_ATTRIBUTE_VIEW_HOVER, by id
 */
function pg_product_view_ways($list)
{
    $ways = array();

    foreach (pg_product_attribute_settings() as $id => $setting) {
        if ($setting['role'] !== PG_ATTRIBUTE_ROLE_VIEW) {
            continue;
        }

        if ($list && ($setting['view_list'] !== PG_ATTRIBUTE_VIEW_OFF)) {
            $ways[$id] = $setting['view_list'];
        } elseif (!$list && $setting['view_product']) {
            $ways[$id] = PG_ATTRIBUTE_VIEW_SWITCH;
        }
    }

    return $ways;
}

/**
 * The end of the attribute data-pg-view-… of each view: its name in small
 * ASCII letters, digits and hyphens. A name with none of them is its id, and
 * of two that come out the same the later one carries its id. Pure.
 *
 * @param array $names attribute id => product_attributes.name, every view of the shop
 * @return array attribute id => string
 */
function pg_product_view_slugs($names)
{
    $slugs = array();
    ksort($names);

    foreach ($names as $id => $name) {
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(pg_transliterate_to_ascii((string) $name))), '-');
        $slug = ($slug === '') ? (string) (int) $id : $slug;
        $slugs[(int) $id] = in_array($slug, $slugs, true) ? $slug . '-' . (int) $id : $slug;
    }

    return $slugs;
}

/**
 * The pictures some products have by the views, and the views they belong to.
 * One query where none of the products has any.
 *
 * A picture whose file is gone or in a folder not every visitor may open is
 * no picture.
 *
 * @param int[]  $product_ids
 * @param int[]  $attribute_ids
 * @param string $base          the site's root
 * @return array pictures (attribute id => product id => option id => address)
 *               and views (attribute id => slug, title, options (option id => label, in the shop's order))
 *               and texts (product id => address => alt text, of the pictures that have one)
 */
function pg_product_view_read($product_ids, $attribute_ids, $base)
{
    $none = array('pictures' => array(), 'views' => array(), 'texts' => array());
    $product_ids = array_unique(array_filter(array_map('intval', $product_ids)));

    if (!$product_ids || !$attribute_ids) {
        return $none;
    }

    $rows = (array) db_items("SELECT product_id, attribute_id, option_id, image_name FROM products_attributes_xref
        WHERE product_id IN (" . implode(',', $product_ids) . ")
          AND attribute_id IN (" . implode(',', array_map('intval', $attribute_ids)) . ")
          AND image_name != ''");

    if (!$rows) {
        return $none;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');

    $rows = pg_product_rows_pictures_shown($rows);
    $rows = pg_product_attribute_open_pictures($rows, pg_product_pictures_open(array_column($rows, 'image_name')));
    $found = array();
    $texts = array();

    foreach ($rows as $row) {
        if ($row['image_name'] !== '') {
            $address = pg_file_page_address($row['image_name'], $base);
            $text = pg_shop_picture_text($row['product_id'], $row['image_name']);
            $found[(int) $row['attribute_id']][(int) $row['product_id']][(int) $row['option_id']] = $address;

            if ($text !== '') {
                $texts[(int) $row['product_id']][$address] = $text;
            }
        }
    }

    return $found ? array('pictures' => $found, 'views' => pg_product_view_names(), 'texts' => $texts) : $none;
}

/**
 * Every view of the shop with its options, in the shop's order.
 *
 * @return array attribute id => slug, title, options (option id => label)
 */
function pg_product_view_names()
{
    $ids = pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW);
    $views = array();
    $names = array();

    if (!$ids) {
        return $views;
    }

    foreach ((array) db_items("SELECT product_attributes.id, product_attributes.name, product_attributes.label,
            product_attribute_options.id AS option_id, product_attribute_options.label AS option_label
        FROM product_attributes
        INNER JOIN product_attribute_options ON product_attribute_options.product_attribute_id = product_attributes.id
        WHERE product_attributes.id IN (" . implode(',', $ids) . ")
        ORDER BY product_attributes.id ASC, product_attribute_options.sort_order ASC, product_attribute_options.id ASC") as $row) {
        $id = (int) $row['id'];
        $names[$id] = (string) $row['name'];
        $views[$id]['title'] = pg_product_attribute_title_alone(pg_product_attribute_title($row['label'], $row['name']));
        $views[$id]['options'][(int) $row['option_id']] = (string) $row['option_label'];
    }

    foreach (pg_product_view_slugs($names) as $id => $slug) {
        $views[$id]['slug'] = $slug;
    }

    return $views;
}

/**
 * The options a control draws: the first of the attribute, which a page opens
 * with, and those some product here has a picture of. Pure.
 *
 * @param array $options  option id => label, in the shop's order
 * @param array $pictures product id => option id => address
 * @return array option id => label; empty where there is nothing to switch to
 */
function pg_product_view_options($options, $pictures)
{
    $had = array();

    foreach ($pictures as $of) {
        $had += $of;
    }

    reset($options);
    $had[key($options)] = '';
    $drawn = array_intersect_key($options, $had);

    return (count($drawn) > 1) ? $drawn : array();
}

/**
 * Whether a list draws a view's control: at least half of its products have
 * a picture of an option other than the first. Pure.
 *
 * @param array $options  option id => label, in the shop's order
 * @param array $pictures product id => option id => address
 * @param array $shown    card => product id, a card of the page each
 * @return bool
 */
function pg_product_view_enough($options, $pictures, $shown)
{
    reset($options);
    $first = key($options);
    $with = 0;

    foreach ($shown as $product_id) {
        $with += array_diff_key($pictures[$product_id] ?? array(), array($first => 1)) ? 1 : 0;
    }

    return ($with > 0) && ($with * 2 >= count($shown));
}

/**
 * One view's control: its title and a group of radios, two options joined as
 * a switch, more as a row of buttons. Hidden until the script runs, which
 * alone can switch a picture. Pure.
 *
 * @param int   $id      the attribute
 * @param array $view    slug, title
 * @param array $options option id => label
 * @return string
 */
function pg_product_view_control($id, $view, $options)
{
    $buttons = '';

    foreach ($options as $option => $label) {
        $first = ($buttons === '');
        $buttons .= '<button type="button" class="pg-view-option" role="radio" aria-checked="' . ($first ? 'true' : 'false') . '" tabindex="' . ($first ? '0' : '-1') . '" data-pg-view-option="' . (int) $option . '">'
            . h($label) . '</button>';
    }

    return '<div class="pg-view" data-pg-view-control="' . (int) $id . '" data-pg-view-name="' . h($view['slug']) . '" hidden>'
        . '<span class="pg-view-title" aria-hidden="true">' . h($view['title']) . '</span>'
        . '<div class="pg-view-options' . ((count($options) === 2) ? ' pg-view-switch' : '') . '" role="radiogroup" aria-label="' . h($view['title']) . '">' . $buttons . '</div></div>';
}

/**
 * The styles of the controls. The chosen option is told by its ring.
 *
 * @return string
 */
function pg_product_view_styles()
{
    return '<style>'
        . '.pg-view{display:flex;flex-wrap:wrap;align-items:center;gap:4px 12px}'
        . '.pg-view[hidden],.pg-view-option[hidden]{display:none}'
        . '.pg-views .pg-view{margin-bottom:12px}'
        . '.pg-view-title{font-weight:600}'
        . '.pg-view-options{display:flex;flex-wrap:wrap;gap:8px;max-width:100%}'
        . '.pg-view-switch{flex-wrap:nowrap;gap:2px;padding:3px;border:1px solid;border-color:color-mix(in srgb,currentColor 50%,transparent);border-radius:24px}'
        . '.pg-view-option{min-width:44px;min-height:40px;margin:0;padding:4px 14px;border:1px solid;border-color:color-mix(in srgb,currentColor 50%,transparent);border-radius:6px;background:none;color:inherit;font:inherit;line-height:1.3;overflow-wrap:anywhere;cursor:pointer;outline:0 solid currentColor}'
        . '.pg-view-switch .pg-view-option{min-height:36px;border-color:transparent;border-radius:20px}'
        . '.pg-view-option[aria-checked=true]{border-color:currentColor;box-shadow:inset 0 0 0 1px currentColor;background:color-mix(in srgb,currentColor 10%,transparent)}'
        . '.pg-view-option:focus-visible{outline-width:2px;outline-offset:3px}'
        // The sorting form's own margin would lift it off the control's line.
        . '.pg-sw-toolbar:has(.pg-view:not([hidden])) .pg-sw-sort{margin-bottom:0!important}'
        . '</style>';
}

/**
 * The styles and the script, once a page, before what they work on: the
 * script sets the choice of the visit while the page is still being read, so
 * no picture is seen and then swapped.
 *
 * @return string
 */
function pg_product_view_assets()
{
    $once = &_pg_once_state();

    if (!empty($once['product_view'])) {
        return '';
    }

    $once['product_view'] = true;

    // bump v on every change of the script
    return pg_product_view_styles() . '<script src="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY) . '/assets/js/pg_product_view.js?v=2"></script>';
}

/**
 * JSON for an attribute of an element. Pure.
 *
 * @param array $value
 * @return string
 */
function pg_product_view_json($value)
{
    return h(json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

/**
 * The picture of some HTML and the place over it, out of every element that
 * takes no block or no control in it (a link, a paragraph, a heading). Pure.
 *
 * @param string $html
 * @param string $match   what of a tag's attributes makes it the picture: a pattern
 * @param string $address or the picture's address in its src, '' for none
 * @return array|null array(end of the picture's tag name, place); null without it
 */
function pg_product_view_image($html, $match, $address = '')
{
    static $outside = array('a' => 1, 'p' => 1, 'h1' => 1, 'h2' => 1, 'h3' => 1, 'h4' => 1, 'h5' => 1, 'h6' => 1, 'span' => 1, 'strong' => 1, 'em' => 1, 'b' => 1, 'i' => 1, 'button' => 1, 'label' => 1, 'picture' => 1, 'figure' => 1);

    if (!preg_match_all('~<!--.*?-->|<(script|style|svg|textarea|template)\b.*?</\1\s*>|<(/?)([a-z][a-z0-9-]*)((?:[^>"\']++|"[^"]*"|\'[^\']*\')*+)>~is', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return null;
    }

    $open = array();

    foreach ($tags as $tag) {
        if (!isset($tag[3])) {
            continue;
        }

        $type = strtolower($tag[3][0]);

        if (isset($outside[$type])) {
            if ($tag[2][0] !== '/') {
                $open[] = array($type, $tag[0][1]);
                continue;
            }

            for ($i = count($open) - 1; $i >= 0; $i--) {
                if ($open[$i][0] === $type) {
                    array_splice($open, $i);
                    break;
                }
            }
        } elseif (($type === 'img') && (preg_match($match, $tag[4][0])
            || (($address !== '') && preg_match('/\ssrc\s*=\s*["\']([^"\']*)/i', $tag[4][0], $src) && (html_entity_decode($src[1], ENT_QUOTES, 'UTF-8') === $address)))) {
            return array($tag[3][1] + strlen($type), $open ? $open[0][1] : $tag[0][1]);
        }
    }

    return null;
}

/** An <img> of a card or a page the designer bound to the product's picture. */
define('PG_PRODUCT_VIEW_BOUND', '/\sdata-pg-bind\s*=\s*["\'](?:[^"\']*;)?\s*src:(?:image|thumbnail)_url\s*(?:;|["\'])/i');

/** The picture of a classic page, as its own script finds it (frontend.src.js). */
define('PG_PRODUCT_VIEW_CLASSIC', '/\sclass\s*=\s*["\'](?:[^"\']*\s)?image[\s"\']/i');

/**
 * The state of one list's views, for the functions below.
 *
 * @param string $base the site's root
 * @return array|null null where no view shows in a list
 */
function pg_product_view_list_open($base)
{
    $ways = pg_product_view_ways(true);

    return $ways ? array('ways' => $ways, 'base' => (string) $base, 'cards' => array()) : null;
}

/**
 * A drawn card with its picture marked for pg_product_view_list_draw().
 *
 * @param array  $view    pg_product_view_list_open()
 * @param string $html    the card
 * @param string $type    product or group (a variant set)
 * @param int    $id
 * @param string $picture the address the card has its picture at, '' for none
 * @return string
 */
function pg_product_view_card(&$view, $html, $type, $id, $picture)
{
    $card = $type . '-' . (int) $id;
    $view['cards'][$card] = array('type' => $type, 'id' => (int) $id, 'picture' => (string) $picture);
    $image = pg_product_view_image($html, PG_PRODUCT_VIEW_BOUND, (string) $picture);

    if (!$image) {
        return $html;
    }

    $html = substr($html, 0, $image[0]) . ' data-pg-view-card="' . $card . '"' . substr($html, $image[0]);

    // What is pointed at or holds the focus: the card's outer element.
    return in_array(PG_ATTRIBUTE_VIEW_HOVER, $view['ways'], true)
        ? preg_replace('/^(\s*<[a-z][a-z0-9-]*)(?=[\s>])/i', '$1 data-pg-view-box', $html, 1)
        : $html;
}

/**
 * Which product each card shows: a variant set's is the member the filter
 * chose, else the one whose picture the set has, else its first that the
 * visitor may see.
 *
 * @param array $cards card => type, id, picture
 * @param array $picks set id => id, the member a filter chose (pg_catalog_choice_group_rows())
 * @param string $base the site's root
 * @return array card => id, own (whether the picture on it is that product's)
 */
function pg_product_view_shown($cards, $picks, $base)
{
    $shown = array();
    $sets = array();

    foreach ($cards as $card => $of) {
        if ($of['type'] === 'product') {
            $shown[$card] = array('id' => $of['id'], 'own' => true);
        } elseif (!empty($picks[$of['id']]['id'])) {
            $shown[$card] = array('id' => (int) $picks[$of['id']]['id'], 'own' => true);
        } elseif (!pg_catalog_group_closed($of['id'])) {
            $sets[$of['id']] = $card;
        }
    }

    if (!$sets) {
        return $shown;
    }

    $members = (array) db_items("SELECT products_groups_xref.product_group, products.id, products.image_name
        FROM products_groups_xref
        INNER JOIN products ON products.id = products_groups_xref.product
        WHERE products_groups_xref.product_group IN (" . implode(',', array_keys($sets)) . ") AND products.enabled = 1
        ORDER BY products_groups_xref.sort_order ASC, products.name ASC, products.id ASC");
    $closed = pg_catalog_closed_products(array_column($members, 'id'));

    foreach ($members as $member) {
        $card = $sets[(int) $member['product_group']];
        $own = ($member['image_name'] !== '') && (pg_file_page_address($member['image_name'], $base) === $cards[$card]['picture']);

        if (!isset($closed[(int) $member['id']]) && (!isset($shown[$card]) || ($own && !$shown[$card]['own']))) {
            $shown[$card] = array('id' => (int) $member['id'], 'own' => $own);
        }
    }

    return $shown;
}

/**
 * An address with the copy's size and the like that a card's own had after
 * the picture's address. Pure.
 *
 * @param string $src     the card's src
 * @param string $picture the picture's address in it
 * @param string $address the picture that takes its place
 * @return string
 */
function pg_product_view_src($src, $picture, $address)
{
    $rest = (($picture !== '') && (strpos($src, $picture) === 0)) ? ltrim(substr($src, strlen($picture)), '?&') : '';

    return $address . (($rest === '') ? '' : ((strpos($address, '?') === false) ? '?' : '&') . $rest);
}

/**
 * The list with its cards' pictures by the views, the controls in its tools
 * row and the marks of its root.
 *
 * @param array  $view  pg_product_view_list_open(), with its cards
 * @param string $body  the tools row and the cards
 * @param string $tools the beginning of the tools row in it, '' where it has none
 * @param array  $picks pg_product_view_shown()
 * @return array body, attributes (of the list's root, '' where no control is drawn), used (whether a view is drawn)
 */
function pg_product_view_list_draw($view, $body, $tools, $picks)
{
    $shown = $view['cards'] ? pg_product_view_shown($view['cards'], $picks, $view['base']) : array();
    $ids = array_map(function ($card) { return $card['id']; }, $shown);
    $read = pg_product_view_read($ids, array_keys($view['ways']), $view['base']);
    $controls = '';
    $attributes = '';
    $switched = array();
    $opens = array();
    $hover = array();

    foreach ($view['ways'] as $id => $way) {
        $pictures = $read['pictures'][$id] ?? array();
        $names = $read['views'][$id] ?? null;

        if (!$pictures || !$names) {
            continue;
        }

        reset($names['options']);
        $first = key($names['options']);

        if ($way === PG_ATTRIBUTE_VIEW_HOVER) {
            next($names['options']);
            $second = key($names['options']);

            foreach ($pictures as $product => $of) {
                if (isset($of[$second]) && !isset($hover[$product])) {
                    $hover[$product] = $of[$second];
                }
            }

            continue;
        }

        $options = pg_product_view_options($names['options'], array_intersect_key($pictures, array_flip($ids)));

        if (!$options || !pg_product_view_enough($names['options'], $pictures, $ids)) {
            continue;
        }

        $controls .= pg_product_view_control($id, $names, $options);
        $attributes .= ' data-pg-view-' . $names['slug'] . '="' . $first . '"';

        foreach ($pictures as $product => $of) {
            $opens += isset($of[$first]) ? array($product => $of[$first]) : array();
            unset($of[$first]);

            if ($of) {
                $switched[$product][$id] = $of;
            }
        }
    }

    $drawn = preg_replace_callback('~<img data-pg-view-card="([a-z]+-\d+)"((?:[^>"\']++|"[^"]*"|\'[^\']*\')*+)>~i', function ($m) use ($view, $shown, $switched, $opens, $hover, $read) {
        $card = $shown[$m[1]] ?? null;
        $rest = $m[2];

        if (!$card) {
            return '<img' . $rest . '>';
        }

        // A set's own picture that is no member's stays until a view is chosen.
        if ($card['own'] && isset($opens[$card['id']])) {
            $rest = preg_replace_callback('/(\ssrc\s*=\s*)("[^"]*"|\'[^\']*\')/i', function ($src) use ($view, $m, $opens, $card) {
                return $src[1] . '"' . h(pg_product_view_src(html_entity_decode(substr($src[2], 1, -1), ENT_QUOTES, 'UTF-8'), $view['cards'][$m[1]]['picture'], $opens[$card['id']])) . '"';
            }, $rest, 1);
        }

        return '<img' . (isset($switched[$card['id']]) ? ' data-pg-view-pictures="' . pg_product_view_json($switched[$card['id']]) . '"' : '')
            . (isset($hover[$card['id']]) ? ' data-pg-view-hover="' . h($hover[$card['id']]) . '"' : '')
            . (isset($read['texts'][$card['id']]) ? ' data-pg-view-texts="' . pg_product_view_json($read['texts'][$card['id']]) . '"' : '') . $rest . '>';
    }, $body);
    $body = is_string($drawn) ? $drawn : $body;

    if ($controls !== '') {
        $at = ($tools === '') ? false : strpos($body, $tools);
        $body = ($at === false)
            ? '<div class="pg-sw-toolbar d-flex flex-wrap align-items-center gap-2 mb-3">' . $controls . '</div>' . $body
            : substr_replace($body, $controls, $at + strlen($tools), 0);
        $attributes = ' data-pg-view-list' . $attributes;
    }

    return array('body' => $body, 'attributes' => $attributes, 'used' => ($controls !== '') || $hover);
}

/**
 * A list's HTML with attributes on its root: its only outer element, else one
 * around it that has no box of its own, so the page's grid is as it was. Pure.
 *
 * @param string $html
 * @param string $attributes with a space before each
 * @return string
 */
function pg_product_view_root($html, $attributes)
{
    $depth = 0;
    $roots = 0;
    $at = null;
    $void = array('area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr');

    preg_match_all('~<!--.*?-->|<(script|style|svg|textarea|template)\b.*?</\1\s*>|<(/?)([a-z][a-z0-9-]*)(?:[^>"\']++|"[^"]*"|\'[^\']*\')*+>~is', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

    foreach ($tags as $tag) {
        if (!isset($tag[3])) {
            $roots += (($depth === 0) && isset($tag[1])) ? 1 : 0;
            continue;
        }

        if ($tag[2][0] === '/') {
            $depth--;
            continue;
        }

        if ($depth === 0) {
            $roots++;
            $at = $tag[3][1] + strlen($tag[3][0]);
        }

        $depth += in_array(strtolower($tag[3][0]), $void, true) ? 0 : 1;
    }

    return (($roots === 1) && ($depth === 0) && ($at !== null) && ($html[strlen(rtrim($html)) - 1] === '>') && (ltrim($html)[0] === '<'))
        ? substr_replace($html, $attributes, $at, 0)
        : '<div' . $attributes . ' style="display:contents">' . $html . '</div>';
}

/**
 * A product page with the controls over its pictures.
 *
 * @param string $html        the page's HTML
 * @param int[]  $product_ids the product, or the members of the set
 * @param int    $now         the product whose picture the page draws, 0 for a set's own:
 *                            that one stays until another view is chosen
 * @param string $base        the site's root
 * @param string $match       what makes an <img> the page's picture (pg_product_view_image())
 * @param string $address     or its address, '' for none
 * @return string the HTML as it was where no product has a picture by a view
 */
function pg_product_view_page($html, $product_ids, $now, $base, $match, $address = '')
{
    $ways = pg_product_view_ways(false);
    $product_ids = array_values(array_map('intval', $product_ids));
    $read = ($ways && $product_ids) ? pg_product_view_read($product_ids, array_keys($ways), $base) : array('pictures' => array(), 'texts' => array());
    $controls = '';
    $of = array();

    foreach ($read['pictures'] as $id => $pictures) {
        $options = isset($read['views'][$id]) ? pg_product_view_options($read['views'][$id]['options'], $pictures) : array();

        if (!$options) {
            continue;
        }

        $controls .= pg_product_view_control($id, $read['views'][$id], $options);

        foreach ($pictures as $product => $addresses) {
            $of[$product][$id] = $addresses;
        }
    }

    if ($controls === '') {
        return $html;
    }

    // The gallery, else the picture.
    $gallery = strpos($html, '<div class="pg-carousel-wrapper');
    $image = ($gallery === false) ? pg_product_view_image($html, $match, $address) : null;

    if (($gallery === false) && !$image) {
        return $html;
    }

    if ($image) {
        $html = substr_replace($html, ' data-pg-view-picture', $image[0], 0);
    }

    $with = array_values(array_intersect($product_ids, array_keys($of)));

    return pg_product_view_assets() . substr_replace($html, '<div class="pg-views" data-pg-view-page="'
        . pg_product_view_json(array('now' => (int) $now, 'first' => $with[0], 'of' => $of) + ($read['texts'] ? array('texts' => $read['texts']) : array())) . '">' . $controls . '</div>', $image ? $image[1] : $gallery, 0);
}

/**
 * What the designer's canvas draws over a Catalog List and a product's
 * pictures: the shop's own controls, shown. Empty in a shop without a view.
 *
 * @return array styles, list and page (HTML, '' where that page draws none) and
 *               groups (pg_product_view_groups()), or none
 */
function pg_product_view_canvas_sample()
{
    $sample = array('list' => '', 'page' => '');

    if (!pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW)) {
        return array();
    }

    $names = pg_product_view_names();

    foreach (array_keys($sample) as $place) {
        foreach (array_intersect(pg_product_view_ways($place === 'list'), array(PG_ATTRIBUTE_VIEW_SWITCH)) as $id => $way) {
            if (isset($names[$id]) && (count($names[$id]['options']) > 1)) {
                $sample[$place] .= str_replace('" hidden><span', '"><span', pg_product_view_control($id, $names[$id], $names[$id]['options']));
            }
        }
    }

    return (implode('', $sample) === '') ? array() : $sample + array('styles' => pg_product_view_styles(), 'groups' => pg_product_view_groups());
}

/**
 * The product groups with a product seen by a view, the groups above them
 * included: a list of another group never prints the control.
 *
 * @return array product group ids
 */
function pg_product_view_groups()
{
    $groups = array();
    $parents = array();

    foreach ((array) db_items("SELECT id, parent_id FROM product_groups") as $row) {
        $parents[(int) $row['id']] = (int) $row['parent_id'];
    }

    $with = (array) db_values("SELECT DISTINCT g.product_group FROM products_groups_xref AS g
        INNER JOIN products_attributes_xref AS a ON a.product_id = g.product
        WHERE a.attribute_id IN (" . implode(',', array_map('intval', pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW))) . ")
          AND a.image_name != ''");

    foreach (array_map('intval', $with) as $id) {
        // A group met before has its parents in already, a loop included.
        while ($id && !isset($groups[$id])) {
            $groups[$id] = $id;
            $id = isset($parents[$id]) ? $parents[$id] : 0;
        }
    }

    return array_values($groups);
}
