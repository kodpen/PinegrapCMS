<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The widget map of the design templates read from a template file: which
 * system widgets and blocks each page places (through widget and shared
 * references), which feature words of `features` lack the map's carrier,
 * and the signs of a hand-built stand-in for a widget drawn outside any
 * widget's tree: a catalog product's price written as text, two or more
 * catalog products' names as headings of sibling nodes (a card row), an
 * event list, a calendar grid, form fields outside a form widget.
 * tests/design_template_widget_map_test.php checks every shipped template
 * with it; tools/template_widget_census.php reports it.
 *
 * Loaded on demand by its callers (require_once), never by functions.php:
 * nothing on a site's request reads it. Pure; pg_sw_widget_kind() names a
 * widget's kind.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * What each word of a template's `features` requires it to place: a list of
 * requirements, each met when one of its carriers is placed on one of its
 * pages (no pages: on any page). A carrier is a widget kind
 * (pg_sw_widget_kind()), a kind that counts only when a catalog product has
 * a flag ('<kind>?<flag>'), or a palette block marker ('block:<attribute>').
 * `workspace` has no widget. The map: docs/memory/designer/design-template-widget-map.md.
 *
 * @return array  feature => list of array('carriers' => string[], 'pages' => string[])
 */
function pg_design_template_widget_map_requirements()
{
    return array(
        'commerce'  => array(
            array('carriers' => array('catalog_listing'), 'pages' => array()),
            array('carriers' => array('catalog_item_view'), 'pages' => array('product')),
            array('carriers' => array('shopping_cart'), 'pages' => array('cart')),
            array('carriers' => array('express_order'), 'pages' => array('checkout')),
            array('carriers' => array('order_view'), 'pages' => array('order')),
        ),
        'tickets'   => array(array('carriers' => array('catalog_listing?gives_tickets', 'calendar_event_view'), 'pages' => array())),
        'courses'   => array(array('carriers' => array('block:data-pg-course', 'catalog_listing?private_folder'), 'pages' => array())),
        'calendars' => array(
            array('carriers' => array('calendar_view'), 'pages' => array()),
            array('carriers' => array('calendar_event_view'), 'pages' => array()),
        ),
        'forms'     => array(array('carriers' => array('custom_form'), 'pages' => array('contact'))),
        'maps'      => array(array('carriers' => array('block:data-pg-map'), 'pages' => array())),
        'site_push' => array(array('carriers' => array('block:data-pg-push-ask'), 'pages' => array('newsletter'))),
        'workspace' => array(),
    );
}

/**
 * The stand-in signs, each with what it means.
 *
 * @return array  sign => description
 */
function pg_design_template_widget_map_signs()
{
    return array(
        'product_price' => 'a catalog product\'s price written as text',
        'product_cards' => 'two or more catalog products\' names as headings of sibling nodes',
        'event_list'    => 'an event list drawn as plain blocks',
        'calendar_grid' => 'a calendar grid drawn as a table',
        'form_fields'   => 'form fields outside a form widget',
    );
}

/**
 * Lower case, trimmed, for comparing names.
 *
 * @param string $s
 * @return string
 */
function pg_design_template_widget_map_lower($s)
{
    return function_exists('mb_strtolower') ? mb_strtolower(trim((string) $s), 'UTF-8') : strtolower(trim((string) $s));
}

/**
 * A node's own text without tags and entities.
 *
 * @param array $props
 * @return string
 */
function pg_design_template_widget_map_text($props)
{
    return (isset($props['text']) && is_string($props['text'])) ? trim(html_entity_decode(strip_tags($props['text']), ENT_QUOTES, 'UTF-8')) : '';
}

/**
 * The attributes a node carries in its _attrs list, name => value.
 *
 * @param array $props
 * @return array
 */
function pg_design_template_widget_map_attrs($props)
{
    $names = array();
    if (isset($props['_attrs']) && is_array($props['_attrs'])) {
        foreach ($props['_attrs'] as $a) {
            if (is_array($a) && isset($a['name']) && is_string($a['name'])) {
                $names[$a['name']] = isset($a['value']) && is_scalar($a['value']) ? (string) $a['value'] : '';
            }
        }
    }
    return $names;
}

/**
 * A price written as a node's whole text ("$8.00", "from £12", "180 TL",
 * "€7 / month"): its currency and amount, or null.
 *
 * @param string $text
 * @return array|null  array('currency' => 'USD'|'EUR'|'GBP'|'TRY', 'amount' => float)
 */
function pg_design_template_widget_map_price($text)
{
    $symbols = array('$' => 'USD', '€' => 'EUR', '£' => 'GBP', '₺' => 'TRY', 'TL' => 'TRY');
    $text = trim((string) $text);
    if (preg_match('/^(?:from\s+)?([\$€£₺])\s?(\d{1,3}(?:,\d{3})*(?:\.\d+)?|\d+(?:\.\d+)?)/iu', $text, $m)) {
        return array('currency' => $symbols[$m[1]], 'amount' => (float) str_replace(',', '', $m[2]));
    }
    if (preg_match('/^(?:from\s+)?(\d+(?:[.,]\d+)?)\s?(€|₺|TL)(?![a-z])/iu', $text, $m)) {
        return array('currency' => $symbols[strtoupper($m[2]) === 'TL' ? 'TL' : $m[2]], 'amount' => (float) str_replace(',', '.', $m[1]));
    }
    return null;
}

/**
 * A date in running text: "12 March", "Mar 12", "Saturday 4".
 *
 * @param string $text
 * @return bool
 */
function pg_design_template_widget_map_is_date($text)
{
    $m = '(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec)[a-z]*\.?';
    return (bool) preg_match('/\b(\d{1,2}(st|nd|rd|th)?\s+' . $m . '|' . $m . '\s+\d{1,2}(st|nd|rd|th)?)\b|\b(Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]*\s+\d{1,2}\b/', (string) $text);
}

/**
 * The names a product goes by on a page: its title, the part after its last
 * ': ' ("Theatre Ticket: Stalls" is "Stalls" in a price list) and the part
 * before its first ', ' ("Orbit Mini, 128 GB" is "Orbit Mini"); lower case.
 *
 * @param string $title
 * @return string[]
 */
function pg_design_template_widget_map_name_forms($title)
{
    $low = pg_design_template_widget_map_lower($title);
    $forms = array($low);
    if (($i = strrpos($low, ': ')) !== false) {
        $forms[] = trim(substr($low, $i + 2));
    }
    if (($i = strpos($low, ', ')) !== false) {
        $forms[] = trim(substr($low, 0, $i));
    }
    return array_values(array_unique(array_filter($forms, 'strlen')));
}

/**
 * The catalog a template sells: its products' names (lower case => as
 * written), the names they go by (pg_design_template_widget_map_name_forms(),
 * form => titles), their prices (currency => cents => titles) and the
 * product flags any of them sets (gives_tickets, private_folder).
 *
 * @param array $tpl  a template file's array
 * @return array  array('titles' => array, 'forms' => array, 'prices' => array, 'flags' => string[])
 */
function pg_design_template_widget_map_catalog($tpl)
{
    $out = array('titles' => array(), 'forms' => array(), 'prices' => array(), 'flags' => array());
    $groups = (isset($tpl['catalog']['groups']) && is_array($tpl['catalog']['groups'])) ? $tpl['catalog']['groups'] : array();
    foreach ($groups as $g) {
        foreach ((isset($g['products']) && is_array($g['products'])) ? $g['products'] : array() as $p) {
            if (!is_array($p)) {
                continue;
            }
            if (!isset($p['title']) || !is_string($p['title']) || trim($p['title']) === '') {
                continue;
            }
            $low = pg_design_template_widget_map_lower($p['title']);
            $out['titles'][$low] = trim($p['title']);
            foreach (pg_design_template_widget_map_name_forms($p['title']) as $form) {
                $out['forms'][$form][$low] = true;
            }
            $prices = isset($p['price']) ? $p['price'] : null;
            if (is_array($prices)) {
                foreach ($prices as $cur => $amount) {
                    if (is_numeric($amount) && $amount > 0) {
                        $out['prices'][strtoupper((string) $cur)][(int) round($amount * 100)][$low] = true;
                    }
                }
            }
            foreach (array('gives_tickets', 'private_folder') as $flag) {
                if (!empty($p[$flag]) && !in_array($flag, $out['flags'], true)) {
                    $out['flags'][] = $flag;
                }
            }
        }
    }
    return $out;
}

/**
 * Whether a node, outside widget references, holds a widget reference.
 *
 * @param array $node
 * @return bool
 */
function pg_design_template_widget_map_has_widget($node)
{
    if (!is_array($node)) {
        return false;
    }
    if (isset($node['props']['templateWidget'])) {
        return true;
    }
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $c) {
        if (pg_design_template_widget_map_has_widget($c)) {
            return true;
        }
    }
    return false;
}

/**
 * How many nodes under $node, widget references left out, are a <time> or
 * hold a date.
 *
 * @param array $node
 * @return int
 */
function pg_design_template_widget_map_count_dates($node)
{
    if (!is_array($node) || isset($node['props']['templateWidget'])) {
        return 0;
    }
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $n = ((isset($props['tag']) && $props['tag'] === 'time') || pg_design_template_widget_map_is_date(pg_design_template_widget_map_text($props))) ? 1 : 0;
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $c) {
        $n += pg_design_template_widget_map_count_dates($c);
    }
    return $n;
}

/**
 * How many nodes under $node read as a weekday alone ("Mon", "Tuesday").
 *
 * @param array $node
 * @return int
 */
function pg_design_template_widget_map_count_weekdays($node)
{
    if (!is_array($node)) {
        return 0;
    }
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $n = preg_match('/^(Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]*\.?$/', pg_design_template_widget_map_text($props)) ? 1 : 0;
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $c) {
        $n += pg_design_template_widget_map_count_weekdays($c);
    }
    return $n;
}

/**
 * A node's name in a path: its designer label, else its tag, else its type.
 *
 * @param array $node
 * @return string
 */
function pg_design_template_widget_map_node_name($node)
{
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    if (isset($props['_label']) && is_string($props['_label']) && $props['_label'] !== '') {
        return $props['_label'];
    }
    if (isset($props['tag']) && is_string($props['tag']) && $props['tag'] !== '') {
        return $props['tag'];
    }
    return isset($node['type']) ? (string) $node['type'] : 'node';
}

/**
 * Walk one tree. Widget kinds and block markers are collected through
 * widget and shared references; the signs only outside widget trees.
 * Returns the catalog product names found as whole-text nodes under $node,
 * outside widget trees, as array(depth below $node => names), for the card
 * row sign of its parent; a node that already made a card row returns none.
 *
 * @param array  $node
 * @param array  $ctx   template, widget kinds, catalog, event names
 * @param array  $out   kinds, signs, in_search_form; written
 * @param bool   $in_widget
 * @param array  $path  node names from the page's root
 * @param int    $depth references followed
 * @return array
 */
function pg_design_template_widget_map_walk($node, $ctx, &$out, $in_widget, $path, $depth = 0)
{
    if (!is_array($node) || $depth > 8) {
        return array();
    }
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $tpl = $ctx['tpl'];
    if (isset($props['templateWidget']) && is_string($props['templateWidget'])) {
        $key = $props['templateWidget'];
        $out['kinds'][isset($ctx['kinds'][$key]) ? $ctx['kinds'][$key] : '?'] = true;
        if (isset($tpl['widgets'][$key]['tree']) && is_array($tpl['widgets'][$key]['tree'])) {
            pg_design_template_widget_map_walk($tpl['widgets'][$key]['tree'], $ctx, $out, true, $path, $depth + 1);
        }
        return array();
    }
    if (isset($props['templateShared']) && is_string($props['templateShared'])) {
        $key = $props['templateShared'];
        if (isset($tpl['shared'][$key]['tree']) && is_array($tpl['shared'][$key]['tree'])) {
            return pg_design_template_widget_map_walk($tpl['shared'][$key]['tree'], $ctx, $out, $in_widget, $path, $depth + 1);
        }
        return array();
    }
    $attrs = pg_design_template_widget_map_attrs($props);
    foreach (array('data-pg-map', 'data-pg-push-ask', 'data-pg-course') as $marker) {
        if (isset($attrs[$marker])) {
            $out['kinds']['block:' . $marker] = true;
        }
    }
    $path[] = pg_design_template_widget_map_node_name($node);
    $where = implode(' > ', array_slice($path, -4));
    $names = array();
    if (!$in_widget) {
        $text = pg_design_template_widget_map_text($props);
        $tag  = (isset($props['tag']) && is_string($props['tag'])) ? $props['tag'] : '';
        if (isset($props['_label']) && is_string($props['_label']) && $props['_label'] !== '') {
            $out['names'][pg_design_template_widget_map_lower($props['_label'])] = true;
        }
        if ($text !== '') {
            $low = pg_design_template_widget_map_lower($text);
            $out['names'][$low] = true;
            if (isset($ctx['catalog']['titles'][$low])) {
                $names[0][$low] = true;
            }
            if (isset($ctx['events'][$low])) {
                pg_design_template_widget_map_sign($out, 'event_list', $where, $text);
            }
            // A price is a product's when a product of that price is named
            // on the same page; it is checked once the page is read.
            $price = pg_design_template_widget_map_price($text);
            $cents = $price !== null ? (int) round($price['amount'] * 100) : 0;
            if ($price !== null && isset($ctx['catalog']['prices'][$price['currency']][$cents])) {
                $out['prices'][] = array('node' => $where, 'what' => $text, 'titles' => array_keys($ctx['catalog']['prices'][$price['currency']][$cents]));
            }
        }
        // Form fields that post outside a form widget. A GET search form
        // (role=search) going to the search or catalog page, a radio or
        // checkbox that only toggles the page, and the map's own search box
        // are not stand-ins.
        if (in_array($tag, array('input', 'select', 'textarea'), true)) {
            $type = isset($attrs['type']) ? $attrs['type'] : '';
            if (!$out['in_search_form'] && !in_array($type, array('radio', 'checkbox', 'search'), true) && !isset($attrs['data-pg-map-search'])) {
                pg_design_template_widget_map_sign($out, 'form_fields', $where, $tag . ($type !== '' ? '[' . $type . ']' : ''));
            }
        }
        if ($tag === 'form' && !(isset($attrs['role']) && $attrs['role'] === 'search')) {
            pg_design_template_widget_map_sign($out, 'form_fields', $where, 'form');
        }
        // A section about events, without a widget, that lists three dates
        // or times or more: an event list drawn as plain blocks.
        if ($tag === 'section' && isset($props['_label']) && is_string($props['_label'])
            && preg_match('/event|what.s on|programme|calendar|upcoming|line-?up|gigs|tour dates|schedule|timetable|fixtures|performances/i', $props['_label'])
            && !pg_design_template_widget_map_has_widget($node) && pg_design_template_widget_map_count_dates($node) >= 3) {
            pg_design_template_widget_map_sign($out, 'event_list', $where, $props['_label']);
        }
        // A table headed with five weekdays or more: a calendar grid. An
        // opening hours table is no calendar.
        $table_label = isset($props['_label']) ? (string) $props['_label'] : '';
        if ($tag === 'table' && !preg_match('/hours/i', $table_label) && pg_design_template_widget_map_count_weekdays($node) >= 5) {
            pg_design_template_widget_map_sign($out, 'calendar_grid', $where, $table_label !== '' ? $table_label : 'table');
        }
    }
    $search_form = (isset($props['tag']) && $props['tag'] === 'form' && isset($attrs['role']) && $attrs['role'] === 'search');
    if ($search_form) {
        $out['in_search_form'] = true;
    }
    // Card row: children of the same tag holding product names at the same
    // depth, two different names or more among them.
    $groups = array();
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        $found = pg_design_template_widget_map_walk($child, $ctx, $out, $in_widget, $path, $depth);
        $ctag = (is_array($child) && isset($child['props']['tag']) && is_string($child['props']['tag'])) ? $child['props']['tag'] : (is_array($child) && isset($child['type']) ? (string) $child['type'] : '');
        foreach ($found as $d => $set) {
            $groups[$ctag . '|' . $d][] = $set;
            foreach ($set as $low => $unused) {
                $names[$d + 1][$low] = true;
            }
        }
    }
    if ($search_form) {
        $out['in_search_form'] = false;
    }
    foreach ($groups as $sets) {
        if (count($sets) < 2) {
            continue;
        }
        $all = array();
        foreach ($sets as $set) {
            $all += $set;
        }
        if (count($all) >= 2) {
            $shown = array();
            foreach (array_keys($all) as $low) {
                $shown[] = $ctx['catalog']['titles'][$low];
            }
            pg_design_template_widget_map_sign($out, 'product_cards', $where, implode(' | ', $shown));
            return array();
        }
    }
    return $names;
}

/**
 * Whether one of the products $titles (lower case) is named on a page whose
 * whole node texts and labels are $names, by any name it goes by.
 *
 * @param string[] $titles
 * @param array    $names  lower-case text => true
 * @return bool
 */
function pg_design_template_widget_map_named($titles, $names)
{
    foreach ($titles as $title) {
        foreach (pg_design_template_widget_map_name_forms($title) as $form) {
            if (isset($names[$form])) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Note one sign once per node and sign.
 *
 * @param array  $out
 * @param string $sign
 * @param string $where  the node's path
 * @param string $what   the text or labels that make the sign
 * @return void
 */
function pg_design_template_widget_map_sign(&$out, $sign, $where, $what)
{
    $out['signs'][$sign . "\n" . $where] = array('sign' => $sign, 'node' => $where, 'what' => $what);
}

/**
 * Every page of a template: the widget kinds and block markers it places,
 * and the stand-in signs drawn outside any widget's tree.
 *
 * @param array $tpl  a template file's array
 * @return array  page key => array('kinds' => string[], 'signs' => list of array('sign', 'node', 'what'), 'requires' => string, 'rating' => bool)
 */
function pg_design_template_widget_map_scan($tpl)
{
    $ctx = array('tpl' => $tpl, 'kinds' => array(), 'catalog' => pg_design_template_widget_map_catalog($tpl), 'events' => array());
    foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $key => $w) {
        $ctx['kinds'][$key] = pg_sw_widget_kind(isset($w['config']) ? $w['config'] : null);
    }
    if (!empty($tpl['events']['items']) && is_array($tpl['events']['items'])) {
        foreach ($tpl['events']['items'] as $e) {
            if (isset($e['name']) && is_string($e['name'])) {
                $ctx['events'][pg_design_template_widget_map_lower($e['name'])] = true;
            }
        }
    }
    $pages = array();
    foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $i => $page) {
        $key = isset($page['key']) ? (string) $page['key'] : (string) $i;
        $out = array('kinds' => array(), 'signs' => array(), 'in_search_form' => false, 'names' => array(), 'prices' => array());
        if (isset($page['tree']) && is_array($page['tree'])) {
            pg_design_template_widget_map_walk($page['tree'], $ctx, $out, false, array());
        }
        foreach ($out['prices'] as $candidate) {
            if (pg_design_template_widget_map_named($candidate['titles'], $out['names'])) {
                pg_design_template_widget_map_sign($out, 'product_price', $candidate['node'], $candidate['what']);
            }
        }
        $pages[$key] = array(
            'kinds'    => array_keys($out['kinds']),
            'signs'    => array_values($out['signs']),
            'requires' => isset($page['requires']) ? (string) $page['requires'] : '',
            'rating'   => !empty($page['comments']['rating']),
        );
    }
    return $pages;
}

/**
 * Whether a carrier is placed on a page whose kinds are $kinds, given the
 * catalog product flags.
 *
 * @param string   $carrier  kind, '<kind>?<flag>' or 'block:<attribute>'
 * @param string[] $kinds
 * @param string[] $flags
 * @return bool
 */
function pg_design_template_widget_map_placed($carrier, $kinds, $flags)
{
    $flag = '';
    if (strpos($carrier, '?') !== false) {
        list($carrier, $flag) = explode('?', $carrier, 2);
    }
    return in_array($carrier, $kinds, true) && ($flag === '' || in_array($flag, $flags, true));
}

/**
 * The requirements of a template's `features` it does not meet.
 *
 * @param array $tpl   a template file's array
 * @param array $scan  pg_design_template_widget_map_scan($tpl)
 * @return array  list of array('feature' => string, 'carriers' => string[], 'pages' => string[])
 */
function pg_design_template_widget_map_missing($tpl, $scan)
{
    $missing = array();
    $flags = pg_design_template_widget_map_catalog($tpl)['flags'];
    $all = pg_design_template_widget_map_requirements();
    foreach ((isset($tpl['features']) && is_array($tpl['features'])) ? $tpl['features'] : array() as $feature) {
        foreach (isset($all[$feature]) ? $all[$feature] : array() as $req) {
            $met = false;
            foreach ($scan as $key => $page) {
                if ($req['pages'] && !in_array((string) $key, $req['pages'], true)) {
                    continue;
                }
                foreach ($req['carriers'] as $carrier) {
                    if (pg_design_template_widget_map_placed($carrier, $page['kinds'], $flags)) {
                        $met = true;
                        break 2;
                    }
                }
            }
            if (!$met) {
                $missing[] = array('feature' => (string) $feature, 'carriers' => $req['carriers'], 'pages' => $req['pages']);
            }
        }
    }
    return $missing;
}
