<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The readiness report of the move to the visual designer
 * (legacy_to_designer.php): every classic style (a `style` row that is not
 * a visual design) with the pages that use it, own and by folder, the
 * region placeholders of its code by type, what stays classic after a
 * conversion (dynamic regions, custom layouts), what stops one (the
 * refusal of pg_classic_style_refusal(), PHP in the style's code, a page
 * somebody holds in the designer) and a ready / needs-attention state.
 * Styles that load the same stylesheets and scripts with the same settings
 * form a set (pg_ltd_set_key(), pg_ltd_sets()), moved as one Legacy design.
 *
 * Read only: nothing here writes a row. The conversions stay the existing
 * ones (includes/fn/classic_style_design.php and the region converters).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_style_design.php');

/**
 * The region placeholders of a classic style's code, in order, and whether
 * the code holds PHP. A tag inside a comment, a script, a style, a text
 * area or the title is text there, as pg_di_classic_placeholders() reads
 * it; the comments block marker counts as a region. PHP is looked for
 * everywhere: the page is evaluated as PHP whatever element holds it.
 *
 * Pure: no query.
 *
 * @param string $style_code
 * @return array  'regions' (list of array('type' => region type as the
 *                designer names it, 'name' => text of the tag)), 'php' (bool)
 */
function pg_ltd_style_tags($style_code)
{
    static $types = array('pregion' => 'page', 'system' => 'system', 'cregion' => 'common', 'dregion' => 'dynamic',
                          'menu' => 'menu', 'menu_sequence' => 'menu_sequence', 'login' => 'login', 'ad' => 'ad',
                          'cart' => 'cart', 'tcloud' => 'tag_cloud', 'mobile_switch' => 'mobile_switch', 'pdf' => 'pdf');
    $code = (string)$style_code;
    $out = array('regions' => array(), 'php' => (bool)preg_match('/<\?(?:php\b|=|\s)/i', $code));

    $parts = preg_split('~(<!--(?!pg-comments-block-->).*?-->|<(?:script|style|textarea|title)\b[^>]*>.*?</(?:script|style|textarea|title)\s*>)~is',
        $code, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ((array)$parts as $i => $part) {
        if ($i % 2 === 1) continue;
        preg_match_all('~<!--pg-comments-block-->|<(pregion|system|cregion|dregion|menu_sequence|menu|login|ad|cart|tcloud|mobile_switch|pdf)(\s+"[^"<>]*")?\s*>([^<]*)</\1\s*>~i',
            $part, $m, PREG_SET_ORDER);
        foreach ($m as $hit) {
            if (!isset($hit[1]) || $hit[1] === '') {
                $out['regions'][] = array('type' => 'comments_block', 'name' => '');
                continue;
            }
            $tag = strtolower($hit[1]);
            // An attribute is the dynamic region's only; the importer leaves
            // any other tag carrying one as text.
            if ($hit[2] !== '' && $tag !== 'dregion') continue;
            $out['regions'][] = array(
                'type' => $types[$tag],
                'name' => html_entity_decode($hit[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            );
        }
    }
    return $out;
}

/**
 * The external stylesheets and scripts a classic style's code loads, in
 * document order: each <link> whose rel names a stylesheet, by its href, and
 * each <script> with a src. A tag inside a comment (a conditional comment
 * too), a script or a style block is text there, as the HTML importer reads
 * the code. {path} and {software_directory} are filled the way a design's
 * linked row is filled (pg_designer_resolve_output_placeholders()), so
 * "{path}x.css" and "/x.css" are one file; each address counts once, where
 * it first stands. Inline <style> and <script> blocks are not listed.
 *
 * Pure: no query.
 *
 * @param string $style_code
 * @param string $path                PATH
 * @param string $software_directory  SOFTWARE_DIRECTORY
 * @return array  'css' (addresses), 'js' (addresses)
 */
function pg_ltd_style_refs($style_code, $path, $software_directory)
{
    $out = array('css' => array(), 'js' => array());
    $code = preg_replace('~<!--.*?-->~s', '', (string)$style_code);
    $attr = function ($attrs, $name) {
        if (!preg_match('~\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i', ' ' . $attrs, $m)) return null;
        $value = (string)$m[1];
        if (isset($m[2]) && $m[2] !== '') $value = $m[2];
        if (isset($m[3]) && $m[3] !== '') $value = $m[3];
        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };
    preg_match_all('~<script\b([^>]*)>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<link\b([^>]*)>~is', (string)$code, $hits, PREG_SET_ORDER);
    foreach ($hits as $hit) {
        if (isset($hit[2]) && $hit[2] !== '') {
            $rel = $attr($hit[2], 'rel');
            if ($rel === null || stripos($rel, 'stylesheet') === false) continue;
            $kind = 'css';
            $address = $attr($hit[2], 'href');
        } elseif (isset($hit[1]) && stripos($hit[0], '<script') === 0) {
            $kind = 'js';
            $address = $attr($hit[1], 'src');
        } else {
            continue;
        }
        $address = trim(pg_designer_resolve_output_placeholders(trim((string)$address), (string)$path, (string)$software_directory));
        if ($address !== '' && !in_array($address, $out[$kind], true)) $out[$kind][] = $address;
    }
    return $out;
}

/**
 * A classic style's set key: the ordered stylesheet and script addresses
 * (pg_ltd_style_refs()), the collection and the theme file. Order counts;
 * inline blocks do not (they become rows kept to the pages of the style that
 * had them). The layout override and the sharing buttons' position do not
 * split a set either: the design holds the value most of its styles carry
 * (pg_ltd_set_setting()), and the dry run names each style that differs.
 *
 * Pure: no query.
 *
 * @param array $refs  pg_ltd_style_refs()
 * @param array $row   collection, theme_id
 * @return string  sixteen hex characters
 */
function pg_ltd_set_key($refs, $row)
{
    $r = (array)$row;
    $parts = array(
        'css'        => array_values(array_map('strval', (array)($refs['css'] ?? array()))),
        'js'         => array_values(array_map('strval', (array)($refs['js'] ?? array()))),
        'collection' => (string)($r['collection'] ?? ''),
        'theme'      => (int)($r['theme_id'] ?? 0),
    );
    return substr(sha1((string)json_encode($parts)), 0, 16);
}

/**
 * The value of a setting a set's design holds once: the one most of its
 * styles carry, the first of them on a tie.
 *
 * Pure: no query.
 *
 * @param array $values  the styles' values, in the report's order
 * @return string
 */
function pg_ltd_set_setting($values)
{
    // Counted in the order each value first stands, so the first of the
    // values with the highest count wins.
    $counts = array();
    foreach ((array)$values as $v) {
        $v = (string)$v;
        $counts[$v] = (isset($counts[$v]) ? $counts[$v] : 0) + 1;
    }
    $best = '';
    $most = 0;
    foreach ($counts as $v => $n) {
        if ($n > $most) {
            $most = $n;
            $best = (string)$v;
        }
    }
    return $best;
}

/**
 * The name a set's design is shown under: its first style's.
 *
 * @param string $first_style_name
 */
function pg_ltd_set_name($first_style_name)
{
    return lang(array('string' => '{var:1} set', 'vars' => array((string)$first_style_name)));
}

/**
 * The report's styles grouped into sets: two or more styles with the same
 * set key. A style the designer refuses and a style no other style shares
 * its files with move alone, as before. A style some folder or page uses as
 * its mobile style joins its set like any other: a set's move leaves every
 * classic style row as it is, so phones keep getting it. Sets with the most
 * styles come first, then by their first style's name.
 *
 * Pure: no query.
 *
 * @param array $report  pg_ltd_report() entries: id, name, state, set_key,
 *                       own, folder, refs, theme, theme_id, collection,
 *                       social_position, layout_type
 * @return array  'sets' (list of array('key', 'name', 'styles' (ids in
 *                report order), 'pages', 'refs', 'theme', 'theme_id',
 *                'collection', 'settings' (social_networking_position and
 *                layout_type the design holds, pg_ltd_set_setting()))),
 *                'alone' (style id => 'blocked' or 'single')
 */
function pg_ltd_sets($report)
{
    $groups = array();
    $alone = array();
    foreach ((array)$report as $s) {
        $id = (int)($s['id'] ?? 0);
        if ((string)($s['state'] ?? '') === 'blocked') {
            $alone[$id] = 'blocked';
            continue;
        }
        $groups[(string)($s['set_key'] ?? '')][] = $s;
    }
    $sets = array();
    foreach ($groups as $key => $members) {
        if (count($members) < 2) {
            $alone[(int)$members[0]['id']] = 'single';
            continue;
        }
        $ids = array();
        $pages = 0;
        $social = array();
        $layout = array();
        foreach ($members as $m) {
            $ids[] = (int)$m['id'];
            $pages += count((array)($m['own'] ?? array())) + count((array)($m['folder'] ?? array()));
            $social[] = (string)($m['social_position'] ?? '');
            $layout[] = (string)($m['layout_type'] ?? '');
        }
        $first = $members[0];
        $sets[] = array(
            'key'        => (string)$key,
            'name'       => pg_ltd_set_name((string)$first['name']),
            'first'      => (string)$first['name'],
            'styles'     => $ids,
            'pages'      => $pages,
            'refs'       => (array)($first['refs'] ?? array('css' => array(), 'js' => array())),
            'theme'      => (string)($first['theme'] ?? ''),
            'theme_id'   => (int)($first['theme_id'] ?? 0),
            'collection' => (string)($first['collection'] ?? ''),
            'settings'   => array('social_networking_position' => pg_ltd_set_setting($social), 'layout_type' => pg_ltd_set_setting($layout)),
        );
    }
    // usort() is not stable before PHP 8: the order is spelled out in full.
    usort($sets, function ($a, $b) {
        if (count($a['styles']) !== count($b['styles'])) return count($b['styles']) - count($a['styles']);
        $by_name = pg_geo_label_compare($a['first'], $b['first']);
        return $by_name !== 0 ? $by_name : $a['styles'][0] - $b['styles'][0];
    });
    foreach ($sets as $i => $set) unset($sets[$i]['first']);
    return array('sets' => $sets, 'alone' => $alone);
}

/**
 * The regions of a style counted by what the designer makes of them. A
 * common region tag is split by its row: a designer region
 * (cregion_designer_type 'yes'), a common region already made a shared
 * component, a common region still to convert, or a name with no row
 * (it prints nothing today, and nothing after).
 *
 * Pure: no query.
 *
 * @param array $regions        pg_ltd_style_tags()'s 'regions'
 * @param array $cregions       region name => array('id' => int, 'designer' => bool)
 * @param array $converted_ids  common region ids made shared components
 * @return array  'counts' (type => n; common tags as 'common',
 *                'common_converted', 'designer', 'missing'), 'missing'
 *                (names with no row, each once)
 */
function pg_ltd_region_counts($regions, $cregions, $converted_ids)
{
    $converted = array();
    foreach ((array)$converted_ids as $id) $converted[(int)$id] = true;

    $counts = array();
    $missing = array();
    foreach ((array)$regions as $r) {
        $type = (string)($r['type'] ?? '');
        if ($type === 'common') {
            $name = (string)($r['name'] ?? '');
            $row = isset($cregions[$name]) ? $cregions[$name] : null;
            if (!is_array($row)) {
                $type = 'missing';
                if (!in_array($name, $missing, true)) $missing[] = $name;
            } elseif (!empty($row['designer'])) {
                $type = 'designer';
            } elseif (isset($converted[(int)$row['id']])) {
                $type = 'common_converted';
            }
        }
        if ($type === '') continue;
        $counts[$type] = (isset($counts[$type]) ? $counts[$type] : 0) + 1;
    }
    return array('counts' => $counts, 'missing' => $missing);
}

/**
 * The pages of each style: its own (page_style names it) and those that
 * take it from their folder (no page_style, the folder's style by
 * pg_classic_style_folder_styles()). Binned pages are left out by the
 * caller.
 *
 * Pure: no query.
 *
 * @param array $pages          rows: page_id, page_name, page_folder,
 *                              page_style, has_tree (bool), custom_layout (bool),
 *                              page_regions (int)
 * @param array $folder_styles  folder_id => style id
 * @return array  style id => array('own' => rows, 'folder' => rows)
 */
function pg_ltd_pages_by_style($pages, $folder_styles)
{
    $out = array();
    foreach ((array)$pages as $p) {
        if (!is_array($p)) continue;
        $style = (int)($p['page_style'] ?? 0);
        $kind = 'own';
        if ($style <= 0) {
            $folder = (int)($p['page_folder'] ?? 0);
            $style = isset($folder_styles[$folder]) ? (int)$folder_styles[$folder] : 0;
            $kind = 'folder';
        }
        if ($style <= 0) continue;
        if (!isset($out[$style])) $out[$style] = array('own' => array(), 'folder' => array());
        $out[$style][$kind][] = $p;
    }
    return $out;
}

/**
 * A style's state in the report. 'blocked': the designer refuses to open
 * it (the refusal is the reason). 'attention': it opens, but something
 * needs a look first (PHP in its code, which the importer does not keep, a page somebody holds, a common
 * region tag with no row, the style open in the designer right now).
 * 'ready' otherwise. Notes say what stays classic after the move (dynamic
 * regions, custom layouts) or that no page uses the style; they never
 * change the state.
 *
 * Pure: no query.
 *
 * @param array $facts  'refusal' (string), 'php' (bool), 'locked' (int),
 *                      'open' (int), 'missing' (int), 'dynamic' (int),
 *                      'custom_layouts' (int), 'pages' (int)
 * @return array  'state', 'reasons' (codes), 'notes' (codes)
 */
function pg_ltd_style_state($facts)
{
    $f = (array)$facts;
    $notes = array();
    if ((int)($f['dynamic'] ?? 0) > 0)        $notes[] = 'dynamic';
    if ((int)($f['custom_layouts'] ?? 0) > 0) $notes[] = 'custom_layout';
    if ((int)($f['pages'] ?? 0) === 0)        $notes[] = 'no_pages';

    if ((string)($f['refusal'] ?? '') !== '') {
        return array('state' => 'blocked', 'reasons' => array('refusal'), 'notes' => $notes);
    }
    $reasons = array();
    if (!empty($f['php']))                $reasons[] = 'php';
    if ((int)($f['missing'] ?? 0) > 0)    $reasons[] = 'missing';
    if ((int)($f['locked'] ?? 0) > 0)     $reasons[] = 'locked';
    if ((int)($f['open'] ?? 0) > 0)       $reasons[] = 'open';
    return array('state' => $reasons ? 'attention' : 'ready', 'reasons' => $reasons, 'notes' => $notes);
}

/**
 * What stays classic after every style is moved, for the report's summary:
 * styles the designer refuses (they stay as they are), dynamic regions
 * (they stay PHP, edited from their node), pages with a custom layout (it
 * keeps drawing inside the system region) and a card gateway with no
 * payment driver (its code stays in submit_order.php; a converted checkout
 * posts to it unchanged). Items with nothing to list are left out.
 *
 * Pure: no query.
 *
 * @param array  $report  pg_ltd_report() entries
 * @param string $frozen_gateway  the card gateway when no driver serves it, else ''
 * @return array  list of array('code', 'count', 'styles' (names))
 */
function pg_ltd_stays_classic($report, $frozen_gateway = '')
{
    $items = array(
        'blocked'       => array('code' => 'blocked', 'count' => 0, 'styles' => array()),
        'dynamic'       => array('code' => 'dynamic', 'count' => 0, 'styles' => array()),
        'custom_layout' => array('code' => 'custom_layout', 'count' => 0, 'styles' => array()),
    );
    foreach ((array)$report as $s) {
        $name = (string)($s['name'] ?? '');
        if ((string)($s['state'] ?? '') === 'blocked') {
            ++$items['blocked']['count'];
            $items['blocked']['styles'][] = $name;
        }
        $dynamic = (int)($s['regions']['counts']['dynamic'] ?? 0);
        if ($dynamic > 0) {
            $items['dynamic']['count'] += $dynamic;
            $items['dynamic']['styles'][] = $name;
        }
        $custom = (int)($s['custom_layouts'] ?? 0);
        if ($custom > 0) {
            $items['custom_layout']['count'] += $custom;
            $items['custom_layout']['styles'][] = $name;
        }
    }
    $out = array();
    foreach ($items as $item) {
        if ($item['count'] > 0) $out[] = $item;
    }
    if ((string)$frozen_gateway !== '') {
        $out[] = array('code' => 'gateway', 'count' => 1, 'styles' => array(), 'gateway' => (string)$frozen_gateway);
    }
    return $out;
}

/**
 * The region nodes left in a page's tree and in the components it places,
 * by kind (the node's regionType). A page with none is fully editable: what
 * is left is drawn by classic code (a System, Dynamic, Mobile Switch or PDF
 * region) or waits for a converter (a common or designer region, a menu,
 * menu sequence, ad, tag cloud, login, cart or comments block).
 *
 * A Page region (`page`) is not counted: it is the page's own content area,
 * edited as the page. Each placed component is walked once a page, so a
 * component placed twice or a component placing its own ancestor counts
 * its regions once and never loops. A component missing from $components
 * is passed over.
 *
 * Pure: no query.
 *
 * @param mixed $tree        a page tree (its root node, or a list of nodes)
 * @param array $components  shared component id => its decoded tree
 * @return array  'total' (int), 'kinds' (kind => count, by kind name),
 *                'components' (the placed ids walked, ascending),
 *                'editable' (bool: total is 0)
 */
function pg_classic_closed_census($tree, $components = array())
{
    $kinds = array();
    $walked = array();
    $stack = array();
    if (is_array($tree)) {
        $stack[] = isset($tree['type']) ? $tree : array('type' => 'root', 'children' => $tree);
    }
    while ($stack) {
        $node = array_pop($stack);
        if (!is_array($node)) continue;
        $type = isset($node['type']) ? (string)$node['type'] : '';
        $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
        if ($type === 'region') {
            $kind = isset($props['regionType']) ? (string)$props['regionType'] : '';
            if ($kind === 'page') continue;
            if ($kind === '') $kind = 'unknown';
            $kinds[$kind] = (isset($kinds[$kind]) ? $kinds[$kind] : 0) + 1;
            continue;
        }
        if ($type === 'shared_ref') {
            $id = isset($props['sharedId']) ? (int)$props['sharedId'] : 0;
            if ($id > 0 && !isset($walked[$id]) && isset($components[$id]) && is_array($components[$id])) {
                $walked[$id] = true;
                $placed = $components[$id];
                $stack[] = isset($placed['type']) ? $placed : array('type' => 'root', 'children' => $placed);
            }
            continue;
        }
        if (isset($node['children']) && is_array($node['children'])) {
            foreach (array_reverse($node['children']) as $child) $stack[] = $child;
        }
    }
    ksort($kinds);
    $ids = array_keys($walked);
    sort($ids);
    $total = (int)array_sum($kinds);
    return array('total' => $total, 'kinds' => $kinds, 'components' => $ids, 'editable' => ($total === 0));
}

/**
 * The move screen's four figures from the census of every page a Legacy
 * design serves: pages fully editable, pages with a classic part, styles
 * still classic, designs moved; and on how many pages each kind is left,
 * most pages first, then by kind name.
 *
 * Pure: no query.
 *
 * @param array $censuses  list of pg_classic_closed_census() results
 * @param int   $styles    classic styles left to move (pg_ltd_moved_styles() taken off)
 * @param int   $designs   Legacy designs
 * @return array  'pages', 'editable', 'classic', 'styles', 'designs', 'kinds'
 */
function pg_ltd_closed_figures($censuses, $styles, $designs)
{
    $pages = 0;
    $editable = 0;
    $kinds = array();
    foreach ((array)$censuses as $c) {
        ++$pages;
        if ((int)($c['total'] ?? 0) === 0) {
            ++$editable;
            continue;
        }
        foreach ((array)($c['kinds'] ?? array()) as $kind => $n) {
            if ((int)$n > 0) $kinds[(string)$kind] = (isset($kinds[(string)$kind]) ? $kinds[(string)$kind] : 0) + 1;
        }
    }
    $names = array_keys($kinds);
    $counts = array_values($kinds);
    array_multisort($counts, SORT_DESC, SORT_NUMERIC, $names, SORT_ASC, SORT_STRING);
    return array(
        'pages' => $pages,
        'editable' => $editable,
        'classic' => $pages - $editable,
        'styles' => (int)$styles,
        'designs' => (int)$designs,
        'kinds' => $names ? array_combine($names, $counts) : array(),
    );
}

/**
 * The classic styles already moved: they have no page left, and a page of a
 * Legacy design came from them, or the run moved them with a set whose
 * design stands. They are kept so that Back to classic can give them their
 * pages again.
 *
 * Pure: no query.
 *
 * @param array $report   pg_ltd_report() entries
 * @param array $designs  pg_ltc_designs()
 * @param array $runs     pg_ltc_runs()
 * @return array  style id => true
 */
function pg_ltd_moved_styles($report, $designs, $runs)
{
    $from = array();
    $standing = array();
    foreach ((array)$designs as $d) {
        if (empty($d['pages'])) continue;
        $standing[(int)$d['id']] = true;
        foreach ($d['pages'] as $p) $from[(int)$p['origin']] = true;
    }
    foreach ((array)$runs as $run) {
        foreach ((array)($run['sets'] ?? array()) as $set) {
            if (!isset($standing[(int)($set['design'] ?? 0)])) continue;
            foreach ((array)($set['styles'] ?? array()) as $id) $from[(int)$id] = true;
        }
    }
    $out = array();
    foreach ((array)$report as $s) {
        if (isset($from[(int)$s['id']]) && !$s['own'] && !$s['folder']) $out[(int)$s['id']] = true;
    }
    return $out;
}

/**
 * The census of every page a Legacy design serves (a page with a tree whose
 * own style, else its folder's, is a visual design with the `legacy`
 * framework), binned pages left out, and the number of Legacy designs.
 * The components a page places are read once each, as the walk meets them.
 *
 * @return array  'censuses' (page id => pg_classic_closed_census()),
 *                'designs' (int), 'pages' (page id => its design's id),
 *                'components' (id => decoded tree, null when unreadable:
 *                the ones the pages place)
 */
function pg_ltd_closed_measure()
{
    $out = array('censuses' => array(), 'designs' => 0, 'pages' => array(), 'components' => array());
    if (!pg_multi_page_design_ready() || !pg_style_framework_ready()) return $out;
    $legacy = array();
    foreach ((array)db_items("SELECT style_id FROM style WHERE style_layout = 'visual_designer' AND style_framework = 'legacy'") as $r) {
        $legacy[(int)$r['style_id']] = true;
    }
    $out['designs'] = count($legacy);
    if (!$legacy) return $out;

    $folders = db_items("SELECT folder_id, folder_parent, folder_style, folder_level FROM folder");
    $folder_styles = pg_classic_style_folder_styles(is_array($folders) ? $folders : array());
    $rows = db_items("SELECT page_id, page_folder, page_style, page_tree_json FROM page
                      WHERE page_tree_json IS NOT NULL AND page_tree_json <> ''" . pg_designer_not_binned_sql() . "
                      ORDER BY page_id ASC");
    $components = array();
    foreach ((is_array($rows) ? $rows : array()) as $r) {
        $style = (int)$r['page_style'];
        if ($style <= 0) $style = (int)($folder_styles[(int)$r['page_folder']] ?? 0);
        if (!isset($legacy[$style])) continue;
        $tree = json_decode((string)$r['page_tree_json'], true);
        // Read the components this page places, and the ones they place,
        // before the census walks them; each row once for the whole screen.
        $want = pg_ltd_placed_ids($tree);
        while ($want) {
            $ids = array();
            foreach ($want as $id) {
                if (!array_key_exists($id, $components)) $ids[] = (int)$id;
            }
            $want = array();
            if (!$ids) break;
            foreach ($ids as $id) $components[$id] = null;
            $found = db_items("SELECT id, tree_json FROM shared_components WHERE id IN (" . implode(',', $ids) . ")");
            foreach ((is_array($found) ? $found : array()) as $c) {
                $t = json_decode((string)$c['tree_json'], true);
                $components[(int)$c['id']] = is_array($t) ? $t : null;
                if (is_array($t)) $want = array_merge($want, pg_ltd_placed_ids($t));
            }
        }
        $out['censuses'][(int)$r['page_id']] = pg_classic_closed_census($tree, $components);
        $out['pages'][(int)$r['page_id']] = $style;
    }
    $out['components'] = $components;
    return $out;
}

/**
 * The shared component ids a tree places (its `shared_ref` nodes), in
 * order of first appearance.
 *
 * Pure: no query.
 *
 * @param mixed $tree
 * @return int[]
 */
function pg_ltd_placed_ids($tree)
{
    $ids = array();
    $stack = is_array($tree) ? array($tree) : array();
    while ($stack) {
        $node = array_pop($stack);
        if (!is_array($node)) continue;
        if (isset($node['type']) && $node['type'] === 'shared_ref') {
            $id = (int)($node['props']['sharedId'] ?? 0);
            if ($id > 0) $ids[$id] = $id;
            continue;
        }
        $children = isset($node['type']) ? ($node['children'] ?? array()) : $node;
        if (is_array($children)) {
            foreach (array_reverse($children) as $child) $stack[] = $child;
        }
    }
    return array_values($ids);
}

/**
 * The readiness report: one entry per classic style, by name. Reads the
 * styles, folders, pages (binned ones left out), common regions, page
 * region counts and the designer's live page locks and presence.
 *
 * @return array  list of array('id', 'name', 'type', 'theme', 'refusal',
 *                'php', 'regions' (pg_ltd_region_counts()), 'own', 'folder'
 *                (page rows), 'trees' (pages already drawn from a tree),
 *                'page_regions', 'custom_layouts', 'locked' (page rows
 *                with 'holder'), 'open' (user names with the style open),
 *                'state', 'reasons', 'notes', 'refs' (pg_ltd_style_refs()),
 *                'set_key', 'theme_id', 'collection', 'social_position',
 *                'layout_type', 'mobile' (folders and
 *                pages naming it as their mobile style), 'mobile_pages' (its
 *                pages that have a mobile style), 'style_head' (bool),
 *                'body_classes', 'set' (its set's key, '' when it moves
 *                alone), 'alone' (pg_ltd_sets()'s reason, '' in a set))
 */
function pg_ltd_report()
{
    $styles = db_items(
        "SELECT style.style_id, style.style_name, style.style_type, style.style_layout, style.style_code,
                style.collection, style.layout_type, style.social_networking_position, style.theme_id,
                style.style_head, style.additional_body_classes,
                files.name AS theme_name
         FROM style
         LEFT JOIN files ON style.theme_id = files.id
         WHERE style.style_layout <> 'visual_designer'
         ORDER BY style.style_name ASC, style.style_id ASC");
    $styles = is_array($styles) ? $styles : array();
    if (!$styles) return array();

    $folders = db_items("SELECT folder_id, folder_parent, folder_style, folder_level, mobile_style_id FROM folder");
    $folders = is_array($folders) ? $folders : array();
    $folder_styles = pg_classic_style_folder_styles($folders);
    // The mobile style each folder works out to, walked as get_style()
    // walks it for a phone, and how many folders and pages name each style
    // as their own mobile style.
    $mobile_of = array();
    $mobile_folders = array();
    foreach ($folders as $f) {
        $mobile = (int)$f['mobile_style_id'];
        if ($mobile > 0) $mobile_of[$mobile] = (isset($mobile_of[$mobile]) ? $mobile_of[$mobile] : 0) + 1;
        $f['folder_style'] = $mobile;
        $mobile_folders[] = $f;
    }
    $folder_mobile = pg_classic_style_folder_styles($mobile_folders);

    $tree_ready = pg_multi_page_design_ready();
    $region_counts = array();
    foreach ((array)db_items("SELECT pregion_page, COUNT(*) AS n FROM pregion GROUP BY pregion_page") as $r) {
        $region_counts[(int)$r['pregion_page']] = (int)$r['n'];
    }
    $rows = db_items(
        "SELECT page_id, page_name, page_folder, page_style, mobile_style_id, page_type, layout_type"
        . ($tree_ready ? ", (page_tree_json IS NOT NULL AND page_tree_json <> '') AS has_tree" : ", 0 AS has_tree") . "
         FROM page
         WHERE 1" . pg_designer_not_binned_sql() . "
         ORDER BY page_name ASC, page_id ASC");
    $pages = array();
    foreach ((is_array($rows) ? $rows : array()) as $r) {
        $id = (int)$r['page_id'];
        $mobile = (int)$r['mobile_style_id'];
        if ($mobile > 0) $mobile_of[$mobile] = (isset($mobile_of[$mobile]) ? $mobile_of[$mobile] : 0) + 1;
        if ($mobile <= 0 && isset($folder_mobile[(int)$r['page_folder']])) $mobile = (int)$folder_mobile[(int)$r['page_folder']];
        $pages[] = array(
            'page_id'       => $id,
            'page_name'     => (string)$r['page_name'],
            'page_folder'   => (int)$r['page_folder'],
            'page_style'    => (int)$r['page_style'],
            'mobile_style'  => $mobile,
            'has_tree'      => (bool)(int)$r['has_tree'],
            'custom_layout' => (string)$r['layout_type'] === 'custom' && check_if_page_type_supports_layout((string)$r['page_type']),
            'page_regions'  => isset($region_counts[$id]) ? $region_counts[$id] : 0,
        );
    }
    $by_style = pg_ltd_pages_by_style($pages, $folder_styles);

    $cregions = array();
    foreach ((array)db_items("SELECT cregion_id, cregion_name, cregion_designer_type FROM cregion") as $r) {
        $cregions[(string)$r['cregion_name']] = array('id' => (int)$r['cregion_id'], 'designer' => (string)$r['cregion_designer_type'] === 'yes');
    }
    $converted = pg_common_region_converted_ids();

    // Who holds a page, and who has a style open, in the designer now.
    $holders = array();
    $open = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
    if (pg_collab_ready()) {
        $cut = time() - PG_COLLAB_STALE;
        foreach ((array)db_items("SELECT l.page_id, u.user_username FROM designer_page_lock l
                                  LEFT JOIN user u ON u.user_id = l.user_id
                                  WHERE l.last_seen >= '$cut'") as $r) {
            $holders[(int)$r['page_id']] = (string)$r['user_username'];
        }
        foreach ((array)db_items("SELECT DISTINCT p.style_id, u.user_username FROM designer_presence p
                                  LEFT JOIN user u ON u.user_id = p.user_id
                                  WHERE p.last_seen >= '$cut'") as $r) {
            $open[(int)$r['style_id']][] = (string)$r['user_username'];
        }
    }

    $out = array();
    foreach ($styles as $s) {
        $id = (int)$s['style_id'];
        $tags = pg_ltd_style_tags((string)$s['style_code']);
        $regions = pg_ltd_region_counts($tags['regions'], $cregions, $converted);
        $own = isset($by_style[$id]) ? $by_style[$id]['own'] : array();
        $folder = isset($by_style[$id]) ? $by_style[$id]['folder'] : array();

        $trees = 0;
        $page_regions = 0;
        $custom_layouts = 0;
        $mobile_pages = 0;
        $locked = array();
        foreach (array_merge($own, $folder) as $p) {
            if ($p['mobile_style'] > 0) ++$mobile_pages;
            if ($p['has_tree']) {
                ++$trees;
                continue;
            }
            $page_regions += $p['page_regions'];
            if ($p['custom_layout']) ++$custom_layouts;
            if (isset($holders[$p['page_id']])) {
                $p['holder'] = $holders[$p['page_id']];
                $locked[] = $p;
            }
        }
        $refusal = pg_classic_style_refusal($s);
        $state = pg_ltd_style_state(array(
            'refusal'        => $refusal,
            'php'            => $tags['php'],
            'locked'         => count($locked),
            'open'           => isset($open[$id]) ? count($open[$id]) : 0,
            'missing'        => count($regions['missing']),
            'dynamic'        => isset($regions['counts']['dynamic']) ? $regions['counts']['dynamic'] : 0,
            'custom_layouts' => $custom_layouts,
            'pages'          => count($own) + count($folder),
        ));
        $refs = pg_ltd_style_refs((string)$s['style_code'], defined('PATH') ? PATH : '/', defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : '');
        $out[] = array(
            'id'             => $id,
            'name'           => (string)$s['style_name'],
            'type'           => (string)$s['style_type'],
            'theme'          => (string)$s['theme_name'],
            'refusal'        => $refusal,
            'php'            => $tags['php'],
            'regions'        => $regions,
            'own'            => $own,
            'folder'         => $folder,
            'trees'          => $trees,
            'page_regions'   => $page_regions,
            'custom_layouts' => $custom_layouts,
            'locked'         => $locked,
            'open'           => isset($open[$id]) ? $open[$id] : array(),
            'state'          => $state['state'],
            'reasons'        => $state['reasons'],
            'notes'          => $state['notes'],
            'refs'           => $refs,
            'set_key'        => pg_ltd_set_key($refs, $s),
            'theme_id'       => (int)$s['theme_id'],
            'collection'     => (string)$s['collection'],
            'social_position' => (string)$s['social_networking_position'],
            'layout_type'    => (string)$s['layout_type'],
            'mobile'         => isset($mobile_of[$id]) ? $mobile_of[$id] : 0,
            'mobile_pages'   => $mobile_pages,
            'style_head'     => trim((string)$s['style_head']) !== '',
            'body_classes'   => trim((string)$s['additional_body_classes']),
        );
    }

    $sets = pg_ltd_sets($out);
    $set_of = array();
    foreach ($sets['sets'] as $set) {
        foreach ($set['styles'] as $id) $set_of[$id] = $set['key'];
    }
    foreach ($out as $i => $s) {
        $out[$i]['set'] = isset($set_of[$s['id']]) ? $set_of[$s['id']] : '';
        $out[$i]['alone'] = isset($sets['alone'][$s['id']]) ? $sets['alone'][$s['id']] : '';
    }
    return $out;
}

/**
 * What "Open in the Page Design Studio" on All Page Styles ticks on the move
 * screen: the set the style belongs to, else the style alone; nothing for a
 * style the report does not list (already a design, or gone).
 *
 * Pure: no query.
 *
 * @param array $sets      pg_ltd_sets()
 * @param int   $style_id
 * @return array  'styles' (ids), 'sets' (keys)
 */
function pg_ltd_door_choice($sets, $style_id)
{
    $id = (int)$style_id;
    $none = array('styles' => array(), 'sets' => array());
    if ($id <= 0) return $none;
    foreach ((array)($sets['sets'] ?? array()) as $set) {
        if (in_array($id, array_map('intval', (array)$set['styles']), true)) return array('styles' => array(), 'sets' => array((string)$set['key']));
    }
    if (isset($sets['alone'][$id])) return array('styles' => array($id), 'sets' => array());
    return $none;
}
