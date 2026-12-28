<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's choice on the designed Catalog List, drawn by the kind of its
 * attribute (product_attribute_choice.php): the dots of a variant set on its
 * card, the options of the filter, and the member a card shows while a color
 * or a swatch is chosen in the filter. Loaded by the listing
 * (widgets_catalog.php), not by functions.php. In a shop whose attributes are
 * all lists pg_catalog_choice_open() gives null and nothing here draws.
 *
 * A card is drawn with a mark in the place of its dots; the marks are filled
 * at the end, when every card of the page is known, so the dots of a page are
 * read together.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_choice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

/** The most dots a card draws; the rest are a number. */
define('PG_CATALOG_CHOICE_DOTS', 5);

/**
 * The state of one listing's choices, for the other functions here.
 *
 * @param string $detail_url_prefix address of the product page, '' without one
 * @param string $base              the site's root, for the pictures
 * @param array  $filters           attribute id => the option chosen in the filter
 * @return array|null null in a shop with no attribute drawn by its kind
 */
function pg_catalog_choice_open($detail_url_prefix, $base, $filters)
{
    $dots = array();
    $pressed = false;
    $follow = false;

    foreach (pg_product_attribute_settings() as $id => $setting) {
        if (($setting['role'] === PG_ATTRIBUTE_ROLE_VIEW) || !pg_product_attribute_kind_pressed($setting['kind'])) {
            continue;
        }

        $pressed = true;

        if ($setting['kind'] === PG_ATTRIBUTE_KIND_BUTTON) {
            continue;
        }

        $follow = $follow || !empty($filters[$id]);

        if ($setting['role'] === PG_ATTRIBUTE_ROLE_CHOICE) {
            $dots[$id] = $id;
        }
    }

    return $pressed ? array(
        'prefix' => (string) $detail_url_prefix,
        'base'   => (string) $base,
        'dots'   => $dots,
        'follow' => $follow,
        'cards'  => array(),
        'sets'   => array(),
        'picks'  => array(),
    ) : null;
}

/**
 * What the filter draws its attributes with (pg_product_attribute_looks()).
 *
 * @param array $available_attrs attribute id => attr_label, options (option_id, option_label)
 * @return array attribute id => kind, options
 */
function pg_catalog_choice_filter_looks($available_attrs)
{
    $attributes = array();

    foreach ($available_attrs as $id => $attribute) {
        $attributes[$id] = array('options' => array_column($attribute['options'], 'option_label', 'option_id'));
    }

    return pg_product_attribute_looks($attributes);
}

/**
 * One option as a link that is a radio of its group: a dot, a small picture,
 * or a button with the label where the option lacks what its kind needs.
 *
 * @param string $kind    PG_ATTRIBUTE_KIND_…
 * @param array  $option  label, color, color2, image_name
 * @param string $href    the address, not escaped
 * @param bool   $checked
 * @param string $base    the site's root for the picture
 * @param string $picture the picture the card shows for it, '' for none
 * @param string $text    that picture's alt text, '' for the card's own
 * @return string
 */
function pg_catalog_choice_link($kind, $option, $href, $checked, $base, $picture = '', $text = '')
{
    $mark = pg_product_attribute_option_mark($kind, $option, $base);
    $label = h((string) $option['label']);

    return '<a class="pg-attr-option pg-attr-' . (($mark === '') ? PG_ATTRIBUTE_KIND_BUTTON : $kind) . '" role="radio" aria-checked="' . ($checked ? 'true' : 'false') . '" href="' . h($href) . '"'
        . (($mark === '') ? '' : ' title="' . $label . '"') . (($picture === '') ? '' : ' data-pg-picture-of="' . h($picture) . '"')
        . (($text === '') ? '' : ' data-pg-picture-text="' . h($text) . '"') . '>'
        . $mark . '<span class="pg-attr-name">' . $label . '</span></a>';
}

/**
 * One attribute of the filter drawn by its kind: its title with the option
 * chosen now, then "All" and the options, as one group of radios.
 *
 * @param int      $attribute_id
 * @param array    $attribute attr_label, options (option_id, option_label)
 * @param int      $chosen    the option chosen now, 0 for none
 * @param array    $look      kind and options of pg_product_attribute_looks()
 * @param callable $query     function ($param, $value): the query string (unescaped)
 * @return string
 */
function pg_catalog_choice_filter_html($attribute_id, $attribute, $chosen, $look, $query)
{
    $param = 'pg_attr_' . $attribute_id;
    $name = '';
    $links = pg_catalog_choice_link(PG_ATTRIBUTE_KIND_BUTTON, array('label' => lang('All')), '?' . $query($param, ''), $chosen === 0, null);

    foreach ($attribute['options'] as $option) {
        $id = (int) $option['option_id'];
        $label = (string) $option['option_label'];
        $name = ($id === $chosen) ? $label : $name;
        $links .= pg_catalog_choice_link($look['kind'], array('label' => $label) + ($look['options'][$id] ?? array()), '?' . $query($param, $id), $id === $chosen, null);
    }

    $title = (string) $attribute['attr_label'];

    return '<div class="small fw-semibold mb-1">' . h($title)
        . (($name === '') ? '' : '<span class="pg-attr-chosen' . ((substr(rtrim($title), -1) === ':') ? '' : ' pg-attr-colon') . '">' . h($name) . '</span>') . '</div>'
        . '<div class="pg-attr-options" role="radiogroup" aria-label="' . h($title) . '">' . $links . '</div>';
}

/**
 * Where a drawn card takes its dots: after the element with the product's
 * name, or after the picture where the card names nothing. Never inside a
 * link, a heading, the picture's frame or a row of a list or a table. Pure.
 *
 * @param string $html    the drawn card
 * @param string $picture the picture's address as the card has it, '' for none
 * @return array|null array(end of the picture's tag name, place of the dots);
 *                    null for a card without its picture or without a place
 */
function pg_catalog_choice_place($html, $picture)
{
    static $void = array('area' => 1, 'base' => 1, 'br' => 1, 'col' => 1, 'embed' => 1, 'hr' => 1, 'img' => 1, 'input' => 1, 'link' => 1, 'meta' => 1, 'source' => 1, 'track' => 1, 'wbr' => 1);
    static $inline = array('a' => 1, 'span' => 1, 'p' => 1, 'h1' => 1, 'h2' => 1, 'h3' => 1, 'h4' => 1, 'h5' => 1, 'h6' => 1, 'strong' => 1, 'em' => 1, 'b' => 1, 'i' => 1, 'small' => 1, 'button' => 1, 'label' => 1);
    static $rows = array('ul' => 1, 'ol' => 1, 'dl' => 1, 'table' => 1, 'thead' => 1, 'tbody' => 1, 'tr' => 1, 'select' => 1);

    $pattern = '~<!--.*?-->|<(script|style|svg|textarea|template)\b.*?</\1\s*>|<(/?)([a-z][a-z0-9-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>~is';

    if (!preg_match_all($pattern, $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return null;
    }

    $nodes = array();
    $open = array();
    $image = null;
    $name = null;

    foreach ($tags as $tag) {
        if (!isset($tag[3])) {
            continue;
        }

        $type = strtolower($tag[3][0]);
        $end = $tag[0][1] + strlen($tag[0][0]);

        if ($tag[2][0] === '/') {
            // Up to the tag it closes; a stray closing tag closes nothing.
            for ($i = count($open) - 1; $i >= 0; $i--) {
                if ($nodes[$open[$i]]['tag'] === $type) {
                    $nodes[$open[$i]]['end'] = $end;
                    array_splice($open, $i);
                    break;
                }
            }

            continue;
        }

        $attributes = $tag[4][0];
        $class = preg_match('/\sclass\s*=\s*["\']([^"\']*)/i', $attributes, $m) ? ' ' . $m[1] . ' ' : '';
        $binds = preg_match('/\sdata-pg-bind\s*=\s*["\']([^"\']*)/i', $attributes, $m) ? ';' . $m[1] . ';' : '';
        $index = count($nodes);
        $nodes[] = array('tag' => $type, 'parent' => $open ? end($open) : null, 'class' => $class, 'end' => isset($void[$type]) ? $end : null);

        if (($image === null) && ($type === 'img') && (preg_match('/;src:(?:image|thumbnail)_url;/', $binds)
            || (($picture !== '') && preg_match('/\ssrc\s*=\s*["\']([^"\']*)/i', $attributes, $m) && (html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') === $picture)))) {
            $image = $index;
            $image_tag = $tag[3][1] + strlen($type);
        }

        if (($name === null) && preg_match('/;text:(?:short_description|name);/', $binds)) {
            $name = $index;
        }

        if (!isset($void[$type]) && (substr(rtrim($attributes), -1) !== '/')) {
            $open[] = $index;
        } elseif ($nodes[$index]['end'] === null) {
            $nodes[$index]['end'] = $end;
        }
    }

    if ($image === null) {
        return null;
    }

    $above = function ($index) use ($nodes) {
        $line = array();

        while (($index = $nodes[$index]['parent']) !== null) {
            $line[] = $index;
        }

        return $line;
    };

    $over_image = array_flip($above($image));
    $at = ($name === null) ? $image : $name;

    foreach ($above($at) as $index) {
        $node = $nodes[$index];
        $frame = ($node['tag'] === 'picture') || ($node['tag'] === 'figure') || preg_match('/ ratio(?:-\S+)? /', $node['class']);
        // Beside the name in a row would stand between the name and the price.
        $line = ($name !== null) && !isset($over_image[$index]) && (strpos($node['class'], ' d-flex ') !== false) && !preg_match('/ flex-(?:\w+-)?column/', $node['class']);

        if (isset($inline[$node['tag']]) || $frame || $line) {
            $at = $index;
        }
    }

    $parent = $nodes[$at]['parent'];

    if (($parent === null) || isset($rows[$nodes[$parent]['tag']]) || ($nodes[$at]['end'] === null)) {
        return null;
    }

    return array($image_tag, $nodes[$at]['end']);
}

/**
 * The card with the mark of its dots, and its picture marked for the script;
 * the card as it is where it has no place for them.
 *
 * @param array  $choice  pg_catalog_choice_open()
 * @param string $html    the drawn card
 * @param string $type    'product' or 'group'
 * @param int    $id      the product or the set
 * @param string $picture the picture's address on the card
 * @return string
 */
function pg_catalog_choice_card(&$choice, $html, $type, $id, $picture)
{
    if (!$choice['dots'] || ($choice['prefix'] === '')) {
        return $html;
    }

    $place = pg_catalog_choice_place($html, $picture);

    if ($place === null) {
        return $html;
    }

    $card = $type . '-' . (int) $id;
    $choice['cards'][$card] = array('type' => $type, 'id' => (int) $id);

    // The later place first, so that the other stays where it was.
    $parts = array($place[0] => ' data-pg-card-picture', $place[1] => '<!--pg-choice:' . $card . '-->');
    krsort($parts);

    foreach ($parts as $offset => $part) {
        $html = substr($html, 0, $offset) . $part . substr($html, $offset);
    }

    return $html;
}

/**
 * The members of variant sets a visitor may see, in the set's order, with
 * the options they are chosen by: two queries for any number of sets.
 *
 * @param int[] $group_ids
 * @return array set id => product id => address_name, image_name, options (attribute id => option id)
 */
function pg_catalog_choice_members($group_ids)
{
    $group_ids = array_unique(array_filter(array_map('intval', $group_ids)));

    if (!$group_ids) {
        return array();
    }

    $rows = (array) db_items("SELECT xref.product_group AS gid, products.id AS pid, products.address_name, products.image_name
        FROM products_groups_xref xref
        INNER JOIN products ON products.id = xref.product
        WHERE xref.product_group IN (" . implode(',', $group_ids) . ")
          AND products.enabled = 1
        ORDER BY xref.sort_order ASC, products.id ASC");
    $closed = pg_catalog_closed_products(array_column($rows, 'pid'));
    $sets = array();
    $ids = array();

    foreach ($rows as $row) {
        $id = (int) $row['pid'];

        if (!isset($closed[$id]) && ((string) $row['address_name'] !== '')) {
            $sets[(int) $row['gid']][$id] = array('address_name' => $row['address_name'], 'image_name' => $row['image_name'], 'options' => array());
            $ids[$id] = $id;
        }
    }

    $options = array();

    if ($ids) {
        foreach ((array) db_items("SELECT product_id, attribute_id, option_id FROM products_attributes_xref
            WHERE product_id IN (" . implode(',', $ids) . ")" . pg_product_attribute_several_sql('attribute_id')) as $row) {
            $options[(int) $row['product_id']][(int) $row['attribute_id']] = (int) $row['option_id'];
        }
    }

    foreach ($sets as $gid => $members) {
        foreach ($members as $id => $member) {
            $sets[$gid][$id]['options'] = $options[$id] ?? array();
        }
    }

    return $sets;
}

/**
 * The rows of the products under the group cards without those closed to the
 * visitor. While a color or a swatch is chosen in the filter, each set's
 * first member that meets the filters is kept in $choice['picks']: the card
 * takes its picture, price and link.
 *
 * @param array $choice   pg_catalog_choice_open()
 * @param array $children the group cards' rows
 * @param array $rows     rows of pg_catalog_card_products_sql()
 * @return array the rows
 */
function pg_catalog_choice_group_rows(&$choice, $children, $rows)
{
    $closed = pg_catalog_closed_products(array_column($rows, 'pid'));

    if ($closed) {
        $rows = array_values(array_filter($rows, function ($row) use ($closed) {
            return !isset($closed[(int) $row['pid']]);
        }));
    }

    if (!$choice['follow']) {
        return $rows;
    }

    $match = array();

    foreach ($rows as $row) {
        $match[(int) $row['gid']][(int) $row['pid']] = true;
    }

    $ids = array();

    foreach ($children as $child) {
        if (($child['display_type'] === 'select') && isset($match[(int) $child['id']])) {
            $ids[] = (int) $child['id'];
        }
    }

    $choice['sets'] += pg_catalog_choice_members($ids);
    $picks = array();

    foreach ($ids as $gid) {
        $members = array_intersect_key($choice['sets'][$gid] ?? array(), $match[$gid]);

        if ($members) {
            $id = key($members);
            $picks[$gid] = array('id' => $id, 'count' => count($members)) + $members[$id];
        }
    }

    foreach (pg_shop_rows_pictures($picks) as $gid => $pick) {
        $choice['picks'][$gid] = array(
            'id'    => $pick['id'],
            'count' => $pick['count'],
            'image' => pg_product_picture_url($pick['image_name'], $choice['base']),
            'url'   => ($choice['prefix'] === '') ? '' : $choice['prefix'] . encode_url_path($pick['address_name']),
        );
    }

    return $rows;
}

/**
 * The options a card draws and the member each leads to. A set is drawn by
 * its first attribute, in the set's order, with two options or more among
 * its members. The member that shares the most other options with the card's
 * own product stands for an option; the first in the set's order otherwise.
 * An own option past the last place takes that place. Pure.
 *
 * @param array $members    product id => options (attribute id => option id), in the set's order
 * @param int[] $attributes the attributes drawn as dots, in the set's order
 * @param array $order      option id => its place among the options
 * @param int   $own        the product the card shows, 0 for none
 * @return array|null attribute, options (option id => product id), more, own (option id)
 */
function pg_catalog_choice_options($members, $attributes, $order, $own = 0)
{
    $own_options = $members[$own]['options'] ?? array();

    foreach ($attributes as $attribute) {
        $found = array();
        $shared = array();

        foreach ($members as $id => $member) {
            $option = $member['options'][$attribute] ?? 0;

            if (!$option || !isset($order[$option])) {
                continue;
            }

            $same = ($id === $own) ? PHP_INT_MAX : count(array_intersect_assoc($member['options'], $own_options));

            if (!isset($found[$option]) || ($same > $shared[$option])) {
                $found[$option] = $id;
                $shared[$option] = $same;
            }
        }

        if (count($found) < 2) {
            continue;
        }

        uksort($found, function ($a, $b) use ($order) {
            return $order[$a] - $order[$b];
        });

        $drawn = array_slice($found, 0, PG_CATALOG_CHOICE_DOTS, true);
        $chosen = $own_options[$attribute] ?? 0;

        if (isset($found[$chosen]) && !isset($drawn[$chosen])) {
            array_pop($drawn);
            $drawn[$chosen] = $found[$chosen];
        }

        return array('attribute' => $attribute, 'options' => $drawn, 'more' => count($found) - count($drawn), 'own' => $chosen);
    }

    return null;
}

/**
 * The listing with the dots in the place of their marks. Everything they
 * need is read here for all the cards together.
 *
 * @param array  $choice pg_catalog_choice_open()
 * @param string $html
 * @return string
 */
function pg_catalog_choice_draw($choice, $html)
{
    if (!$choice['cards']) {
        return $html;
    }

    $set_of = array();
    $products = array();

    foreach ($choice['cards'] as $card => $of) {
        if ($of['type'] === 'group') {
            $set_of[$card] = $of['id'];
        } else {
            $products[$of['id']] = $card;
        }
    }

    if ($products) {
        foreach ((array) db_items("SELECT xref.product, xref.product_group FROM products_groups_xref xref
            INNER JOIN product_groups ON product_groups.id = xref.product_group
            WHERE xref.product IN (" . implode(',', array_keys($products)) . ")
              AND product_groups.enabled = 1 AND product_groups.display_type = 'select'
            ORDER BY xref.product_group") as $row) {
            $card = $products[(int) $row['product']];

            if (!isset($set_of[$card]) && !pg_catalog_group_closed($row['product_group'])) {
                $set_of[$card] = (int) $row['product_group'];
            }
        }
    }

    $sets = $choice['sets'] + pg_catalog_choice_members(array_diff($set_of, array_keys($choice['sets'])));
    $used = array();

    foreach (array_unique($set_of) as $gid) {
        foreach ($sets[$gid] ?? array() as $member) {
            foreach (array_intersect_key($member['options'], $choice['dots']) as $attribute => $option) {
                $used[$attribute][$option] = $option;
            }
        }
    }

    $cards = $used ? pg_catalog_choice_cards($choice, $set_of, $sets, $used) : array();

    return preg_replace_callback('/<!--pg-choice:([a-z]+-\d+)-->/', function ($m) use ($cards) {
        return $cards[$m[1]] ?? '';
    }, $html);
}

/**
 * The dots of each card (pg_catalog_choice_draw()).
 *
 * @param array $choice pg_catalog_choice_open()
 * @param array $set_of card => its set's id
 * @param array $sets   pg_catalog_choice_members()
 * @param array $used   attribute id => option id => option id, those of the members
 * @return array card => HTML
 */
function pg_catalog_choice_cards($choice, $set_of, $sets, $used)
{
    $titles = array();
    $places = array();

    foreach ((array) db_items("SELECT product_attributes.id, product_attributes.name, product_attributes.label, xref.product_group_id, xref.sort_order
        FROM product_attributes
        LEFT JOIN product_groups_attributes_xref xref ON xref.attribute_id = product_attributes.id AND xref.product_group_id IN (" . implode(',', array_unique($set_of)) . ")
        WHERE product_attributes.id IN (" . implode(',', array_keys($used)) . ")") as $row) {
        $titles[(int) $row['id']] = pg_product_attribute_title($row['label'], $row['name']);

        if ($row['product_group_id'] !== null) {
            $places[(int) $row['product_group_id']][(int) $row['id']] = (int) $row['sort_order'];
        }
    }

    $labels = array();
    $order = array();

    foreach ((array) db_items("SELECT id, label FROM product_attribute_options
        WHERE id IN (" . implode(',', array_merge(...array_values($used))) . ") ORDER BY sort_order ASC, id ASC") as $row) {
        $order[(int) $row['id']] = count($order);
        $labels[(int) $row['id']] = (string) $row['label'];
    }

    $looks = pg_product_attribute_looks(array_map(function ($options) {
        return array('options' => $options);
    }, $used));
    $drawn = array();
    $pictures = array();

    foreach ($set_of as $card => $gid) {
        $of = $choice['cards'][$card];
        $own = ($of['type'] === 'product') ? $of['id'] : ($choice['picks'][$gid]['id'] ?? 0);
        $attributes = array_keys($used);
        $place = $places[$gid] ?? array();

        // As the product page orders them (_civ_variant_attr_order()).
        usort($attributes, function ($a, $b) use ($place) {
            return array($place[$a] ?? PHP_INT_MAX, $a) < array($place[$b] ?? PHP_INT_MAX, $b) ? -1 : 1;
        });

        $options = pg_catalog_choice_options($sets[$gid] ?? array(), $attributes, $order, $own);

        if ($options) {
            $drawn[$card] = $options;

            foreach ($options['options'] as $id) {
                $pictures[$id] = array('id' => $id) + $sets[$gid][$id];
            }
        }
    }

    $pictures = pg_shop_rows_pictures($pictures);
    $cards = array();

    foreach ($drawn as $card => $options) {
        $look = $looks[$options['attribute']];
        $links = '';

        foreach ($options['options'] as $option => $id) {
            $links .= pg_catalog_choice_link(
                $look['kind'],
                array('label' => $labels[$option]) + ($look['options'][$option] ?? array()),
                $choice['prefix'] . encode_url_path($pictures[$id]['address_name']),
                $option === $options['own'],
                $choice['base'],
                pg_file_page_address($pictures[$id]['image_name'], $choice['base']),
                pg_shop_picture_text($id, $pictures[$id]['image_name'])
            );
        }

        $cards[$card] = '<div class="pg-attr-dots" data-pg-dots><div class="pg-attr-options" role="radiogroup" aria-label="' . h($titles[$options['attribute']]) . '">' . $links . '</div>'
            . (($options['more'] > 0) ? '<span class="pg-attr-more"><span aria-hidden="true">+' . $options['more'] . '</span><span class="pg-attr-why">' . h(lang(array('string' => 'And {var:1} more.', 'vars' => $options['more']))) . '</span></span>' : '')
            . '</div>';
    }

    return $cards;
}

/**
 * The styles and the script of the choices, once a page, for a listing that
 * draws one: before the listing, so its first paint has them.
 *
 * @param string $html the listing
 * @return string
 */
function pg_catalog_choice_assets($html)
{
    if (strpos($html, 'pg-attr-options') === false) {
        return '';
    }

    $once = &_pg_once_state();
    $assets = empty($once['attribute_options']) ? pg_product_attribute_option_styles() : '';
    $once['attribute_options'] = true;

    if (empty($once['catalog_choice'])) {
        $once['catalog_choice'] = true;
        // bump v on every change of the script
        $assets .= '<style>'
            . '.pg-attr-dots{position:relative;z-index:2;display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:0 0 8px}'
            . '.pg-attr-dots .pg-attr-options{gap:10px}'
            . '.pg-attr-dots .pg-attr-color,.pg-attr-dots .pg-attr-color .pg-attr-mark{width:26px;height:26px}'
            . '.pg-attr-dots .pg-attr-swatch,.pg-attr-dots .pg-attr-swatch .pg-attr-mark{width:32px;height:32px}'
            . '.pg-attr-dots .pg-attr-button{min-width:28px;min-height:28px;padding:2px 8px;font-size:13px;line-height:1.3}'
            . '.pg-attr-more{position:relative;font-size:13px}'
            . '</style>'
            . '<script src="' . h((defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software')) . '/assets/js/pg_catalog_choice.js?v=3" defer></script>';
    }

    return $assets;
}
