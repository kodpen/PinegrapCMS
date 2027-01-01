<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The bulk move of classic styles to the visual designer: what a run would
 * write for each chosen style (the dry run, pg_ltd_plan()) and the server
 * twins of the editor steps a run takes without a browser.
 *
 *   - Page regions into a page tree: pg_ltd_page_regions() and
 *     pg_ltd_page_region_splice(), the twin of _sdPageRegionsConvert() on
 *     the blocks of pg_page_region_blocks().
 *   - Region nodes of the style's frame component, and of its pages' trees
 *     and the components the run made, to components and widgets:
 *     pg_ltd_part_targets(), pg_ltd_frame_targets(), pg_ltd_widget_config(),
 *     pg_ltd_widget_name(), pg_ltd_widget_tree()
 *     (widgets_region_starters.php) and pg_ltd_frame_splice(), the twin of
 *     _sdRegionMakeWidget() (SD_REGION_WIDGETS, SD_REGION_WIDGETS_PLAIN,
 *     _swTypeDefaults(), _swAutoName(), _buildStarterTree()).
 *
 * The planner reads and never writes. The run itself uses the existing
 * converters (pg_common_region_component(), pg_designer_region_component(),
 * pg_classic_style_design_open(), pg_designer_save_page(),
 * pg_classic_style_convert_folder_pages(), pg_classic_style_mark_design()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_region_starters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_design_theme.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

/**
 * The classic data-driven regions a widget draws: the widget kind and the
 * setting that names the region. Twin of SD_REGION_WIDGETS
 * (style_designer.src.js).
 *
 * @return array  region type => array('kind' => widget kind, 'key' => setting)
 */
function pg_ltd_region_widgets()
{
    return array(
        'menu'          => array('kind' => 'menu_region',          'key' => 'menu_name'),
        'menu_sequence' => array('kind' => 'menu_sequence_region', 'key' => 'menu_name'),
        'ad'            => array('kind' => 'ad_region',            'key' => 'ad_region_name'),
        'tag_cloud'     => array('kind' => 'tag_cloud_region',     'key' => 'search_page_name'),
    );
}

/**
 * The session-aware regions and the comments block: the widget doing the
 * same job. They name no item the widget would read, so the widget starts
 * with its defaults (pg_ltd_widget_config()). Twin of
 * SD_REGION_WIDGETS_PLAIN (style_designer.src.js).
 *
 * @return array  region type => widget kind
 */
function pg_ltd_region_widgets_plain()
{
    return array('login' => 'login_region', 'cart' => 'cart_link', 'comments_block' => 'comments');
}

/**
 * What a run changes inside a tree: the named common region nodes (each
 * placed as its shared component), the named designer region nodes (each
 * becomes its shared component), the named menu, menu sequence, ad and tag
 * cloud region nodes and every login, cart and comments block node (each
 * becomes a widget, one per region and type, placed wherever the tree
 * names it), and the page region nodes it holds. Nested shared components
 * are not entered. A region whose "<regionType>\n<regionName>" is in $skip
 * (the component the tree belongs to and the ones above it) is left: it
 * would place a component inside itself.
 *
 * Pure: no query.
 *
 * @param array $tree
 * @param array $skip  "<regionType>\n<regionName>" keys left as they are
 * @return array  'common', 'designer' (names, each once), 'widgets' (list
 *                of array('type', 'name', 'kind', 'key'), each region once;
 *                'key' '' for a widget naming no item), 'page_regions' (int)
 */
function pg_ltd_part_targets($tree, $skip = array())
{
    $map = pg_ltd_region_widgets();
    $plain = pg_ltd_region_widgets_plain();
    $out = array('common' => array(), 'designer' => array(), 'widgets' => array(), 'page_regions' => 0);
    $seen = array_fill_keys(array_map('strval', (array)$skip), true);
    $walk = function ($node) use (&$walk, &$out, &$seen, $map, $plain) {
        if (!is_array($node)) return;
        $type = isset($node['type']) ? (string)$node['type'] : '';
        if ($type === 'shared_ref') return;
        if ($type === 'region') {
            $rtype = (string)($node['props']['regionType'] ?? '');
            $name = (string)($node['props']['regionName'] ?? '');
            $key = $rtype . "\n" . $name;
            if ($rtype === 'page') {
                ++$out['page_regions'];
            } elseif (isset($seen[$key])) {
                // Taken once, or the tree's own ancestor.
            } elseif ($name !== '' && ($rtype === 'common' || $rtype === 'designer')) {
                $seen[$key] = true;
                $out[$rtype][] = $name;
            } elseif ($name !== '' && isset($map[$rtype])) {
                $seen[$key] = true;
                $out['widgets'][] = array('type' => $rtype, 'name' => $name, 'kind' => $map[$rtype]['kind'], 'key' => $map[$rtype]['key']);
            } elseif (isset($plain[$rtype])) {
                $seen[$key] = true;
                $out['widgets'][] = array('type' => $rtype, 'name' => $name, 'kind' => $plain[$rtype], 'key' => '');
            }
        }
        foreach ((array)($node['children'] ?? array()) as $child) $walk($child);
    };
    $walk($tree);
    return $out;
}

/**
 * The "<regionType>\n<regionName>" keys of pg_ltd_part_targets()'s common
 * regions, designer regions and widgets, as pg_ltd_frame_splice() reads
 * them.
 *
 * Pure: no query.
 *
 * @param array $targets
 * @return array
 */
function pg_ltd_part_keys($targets)
{
    $keys = array();
    foreach (array('common', 'designer') as $kind) {
        foreach ((array)($targets[$kind] ?? array()) as $name) $keys[] = $kind . "\n" . $name;
    }
    foreach ((array)($targets['widgets'] ?? array()) as $w) $keys[] = $w['type'] . "\n" . $w['name'];
    return $keys;
}

/**
 * What a run changes inside a style's frame component: pg_ltd_part_targets()
 * without the common regions, which the run made components before the
 * frame was read and which the frame therefore places already. Nested
 * shared components are not entered: they are not the frame.
 *
 * Pure: no query.
 *
 * @param array $frame  the frame component's tree
 * @return array  'designer', 'widgets', 'page_regions' as pg_ltd_part_targets()
 */
function pg_ltd_frame_targets($frame)
{
    $out = pg_ltd_part_targets($frame);
    unset($out['common']);
    return $out;
}

/**
 * How a region the run turns into a widget is named in the dry run: its
 * name, or the widget's label for a login, cart or comments block region,
 * which has none.
 *
 * @param array $target  a pg_ltd_part_targets() widget entry
 * @return string
 */
function pg_ltd_widget_target_label($target)
{
    if ((string)($target['name'] ?? '') !== '') return (string)$target['name'];
    static $labels = array('login_region' => 'Login Region', 'cart_link' => 'Cart Link', 'comments' => 'Comments');
    $kind = (string)($target['kind'] ?? '');
    return isset($labels[$kind]) ? lang($labels[$kind]) : $kind;
}

/**
 * The region nodes of a tree replaced by shared_ref nodes: each node whose
 * region type and name are in $made takes that component's place, as
 * _sdRegionMakeWidget() and the designer region conversion put it. Nested
 * shared components are not entered.
 *
 * Pure: no query.
 *
 * @param array $tree
 * @param array $made  "<regionType>\n<regionName>" => array('id' => int, 'name' => string)
 * @param int   &$count  nodes replaced
 * @return array  the tree
 */
function pg_ltd_frame_splice($tree, $made, &$count = 0)
{
    if (!is_array($tree) || ($tree['type'] ?? '') === 'shared_ref' || empty($tree['children']) || !is_array($tree['children'])) return $tree;
    foreach ($tree['children'] as $i => $child) {
        if (is_array($child) && ($child['type'] ?? '') === 'region') {
            $key = (string)($child['props']['regionType'] ?? '') . "\n" . (string)($child['props']['regionName'] ?? '');
            if (isset($made[$key]) && (int)$made[$key]['id'] > 0) {
                $ref = pg_di_mk('shared_ref', array('sharedId' => (int)$made[$key]['id'], 'sharedName' => (string)$made[$key]['name']));
                if (!empty($child['_id'])) $ref['_id'] = $child['_id'];
                $tree['children'][$i] = $ref;
                ++$count;
                continue;
            }
        }
        $tree['children'][$i] = pg_ltd_frame_splice($child, $made, $count);
    }
    return $tree;
}

/**
 * The page region nodes of a page tree, the way the site fills them (the
 * Nth <pregion> tag takes the page's Nth row): 'own' counts those of the
 * page tree, 'shared' those inside the shared components it places, and
 * 'missing' tells a placed component whose tree was not given. Twin of
 * _sdPageRegionNodes().
 *
 * Pure: no query.
 *
 * @param array $tree
 * @param array $shared  component id => its tree (decoded), for the ones the tree places
 * @return array  'own' (int), 'shared' (int), 'missing' (bool)
 */
function pg_ltd_page_regions($tree, $shared)
{
    $out = array('own' => 0, 'shared' => 0, 'missing' => false);
    $open = array();
    $walk = function ($node, $in_shared) use (&$walk, &$out, &$open, $shared) {
        if (!is_array($node)) return;
        $type = (string)($node['type'] ?? '');
        if ($type === 'region' && ($node['props']['regionType'] ?? '') === 'page') {
            if ($in_shared) ++$out['shared']; else ++$out['own'];
        }
        if ($type === 'shared_ref') {
            $sid = (int)($node['props']['sharedId'] ?? 0);
            if ($sid <= 0 || isset($open[$sid])) return;
            if (!isset($shared[$sid]) || !is_array($shared[$sid])) {
                $out['missing'] = true;
                return;
            }
            $open[$sid] = true;
            $walk($shared[$sid], true);
            unset($open[$sid]);
            return;
        }
        foreach ((array)($node['children'] ?? array()) as $child) $walk($child, $in_shared);
    };
    $walk($tree, false);
    return $out;
}

/**
 * Every page region node of a page tree replaced, in document order, by
 * the block made from the page's row with the same number
 * (pg_page_region_blocks()). All of them or none, as the editor does: a node
 * left behind would be filled with another row once the ones before it are
 * gone. Twin of the splice in _sdPageRegionsConvert().
 *
 * Pure: no query.
 *
 * @param array $tree
 * @param array $blocks  one block per own page region node
 * @return array|null  the tree, null when the count does not match
 */
function pg_ltd_page_region_splice($tree, $blocks)
{
    $blocks = array_values((array)$blocks);
    $i = 0;
    $walk = function ($node) use (&$walk, &$i, $blocks) {
        if (!is_array($node) || ($node['type'] ?? '') === 'shared_ref' || empty($node['children']) || !is_array($node['children'])) return $node;
        foreach ($node['children'] as $k => $child) {
            if (is_array($child) && ($child['type'] ?? '') === 'region' && ($child['props']['regionType'] ?? '') === 'page') {
                $node['children'][$k] = isset($blocks[$i]) ? $blocks[$i] : null;
                ++$i;
                continue;
            }
            $node['children'][$k] = $walk($child);
        }
        return $node;
    };
    $out = $walk($tree);
    return ($i === count($blocks) && $i > 0) ? $out : null;
}

/**
 * A slug as the editor writes one into a widget's name: accented letters
 * as plain ones, lower case, runs of anything else one hyphen, at most 40
 * characters. Twin of _swSlug().
 *
 * Pure: no query.
 */
function pg_ltd_slug($s)
{
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(pg_transliterate_to_ascii($s))), '-');
    return substr($s, 0, 40);
}

/**
 * The name of a widget made inside a style's frame component:
 * "<design>-<kind>-widget", as _swAutoName() names one dropped into a
 * shared component. The server adds " [n]" when it is taken.
 *
 * @param string $style_name
 * @param string $kind  a pg_ltd_region_widgets() or pg_ltd_region_widgets_plain() kind
 */
function pg_ltd_widget_name($style_name, $kind)
{
    static $slugs = array('menu_region' => 'menu', 'menu_sequence_region' => 'menu-sequence',
                          'ad_region' => 'ad-region', 'tag_cloud_region' => 'tag-cloud',
                          'login_region' => 'login-region', 'cart_link' => 'cart-link', 'comments' => 'comments');
    $owner = pg_ltd_slug($style_name);
    if ($owner === '') $owner = pg_ltd_slug(lang('design'));
    if ($owner === '') $owner = 'design';
    // A page type's widget (the types step) is named by its kind.
    $info = isset($slugs[$kind]) ? pg_ltd_slug(lang($slugs[$kind])) : pg_ltd_slug(str_replace('_', '-', (string)$kind));
    return $owner . ($info !== '' ? '-' . $info : '') . '-widget';
}

/**
 * Whether the widget made from a region starts with the editor's own layout
 * in a moved design: the other kinds are drawn with the region's own markup
 * (legacy_region_starters.php) and look as before.
 *
 * @param string $kind
 * @return bool
 */
function pg_ltd_widget_new_look($kind)
{
    return in_array($kind, array('ad_region', 'comments'), true);
}

/**
 * The settings a widget made from a region node starts with: its kind and
 * the region's name, or for a login, cart or comments block region the
 * widget's defaults, the keys _swTypeDefaults() gives these kinds (the
 * comments ones those of pg_comments_widget_options()).
 *
 * Pure: no query.
 *
 * @param array $target  a pg_ltd_part_targets() widget entry
 * @return array
 */
function pg_ltd_widget_config($target)
{
    $kind = (string)$target['kind'];
    $cfg = array('regionType' => $kind);
    if ((string)($target['key'] ?? '') !== '') $cfg[(string)$target['key']] = (string)$target['name'];
    if ($kind === 'login_region') {
        $cfg['show_register_link'] = true;
    } elseif ($kind === 'comments') {
        // The new widget's look: the starter layout's options
        // (pg_comments_widget_new_look_options()).
        pg_widget_load('comments');
        $cfg += array('order' => 'oldest', 'featured' => 'first', 'per_page' => 0) + pg_comments_widget_new_look_options();
    }
    return $cfg;
}

/**
 * What a run would write for one style, from what the planner read. A
 * style the designer refuses, or one with none of its pages free, is
 * skipped with its reason. Pages that already have a tree keep it; pages
 * somebody holds in the designer are skipped and listed; the rest get the
 * tree placing the frame. Page region nodes inside the frame stay: the
 * frame is drawn with every page's rows, as the editor refuses to move them
 * into one page.
 *
 * Pure: no query.
 *
 * @param array $facts  'refusal' (string), 'common' (names of the style's
 *                      common regions still to make components), 'frame'
 *                      (pg_ltd_frame_targets() of the frame's shared
 *                      parts), 'frame_split' (bool: the page regions go
 *                      into the pages' trees), 'frame_parts' (shared
 *                      components of a split frame), 'frame_exists'
 *                      (bool), 'designer_made' (names of
 *                      designer regions already components), 'pages'
 *                      (rows: page_id, page_name, source 'own'|'folder',
 *                      has_tree, holder ('' when free), own_regions (page
 *                      region nodes of an existing tree)), 'warnings',
 *                      'theme_after' (the theme the design loads when the
 *                      classic head loaded CSS after it, else ''),
 *                      'stays' (pg_ltd_stay_targets()), 'custom_layouts'
 *                      (int), 'designer_php' (designer region names
 *                      holding PHP), 'types' (pg_ltd_type_target() rows),
 *                      'lost' (pg_legacy_own_files_lost())
 * @return array  'skip' ('' or a reason code), 'components' (list of
 *                array('kind' => 'common'|'designer', 'name', 'exists')),
 *                'frame' ('make'|'update'), 'frame_split', 'frame_parts',
 *                'pages' (rows with 'action': 'tree', 'keep', 'regions' or
 *                'held'), 'widgets', 'warnings', 'writes' (int),
 *                'stays', 'custom_layouts', 'designer_php', 'types',
 *                'lost' (the facts' own, empty for a refused style)
 */
function pg_ltd_plan_style($facts)
{
    $f = (array)$facts;
    $frame = isset($f['frame']) && is_array($f['frame']) ? $f['frame'] : array('designer' => array(), 'widgets' => array(), 'page_regions' => 0);
    $split = !empty($f['frame_split']);
    $none = array('common' => array(), 'designer' => array(), 'widgets' => array(), 'page_regions' => 0);
    $no_loss = array('files' => array(), 'when' => array(), 'php' => array());
    $out = array('skip' => '', 'components' => array(), 'frame' => empty($f['frame_exists']) ? 'make' : 'update',
                 'frame_split' => $split, 'frame_parts' => $split ? (int)($f['frame_parts'] ?? 0) : 0,
                 'pages' => array(), 'widgets' => $frame['widgets'],
                 'parts' => (isset($f['parts']) && is_array($f['parts'])) ? array_merge($none, $f['parts']) : $none,
                 'warnings' => array_values((array)($f['warnings'] ?? array())), 'writes' => 0,
                 'stays' => array_values((array)($f['stays'] ?? array())), 'custom_layouts' => (int)($f['custom_layouts'] ?? 0),
                 'types' => array_values((array)($f['types'] ?? array())),
                 'lost' => array_merge($no_loss, (array)($f['lost'] ?? array())),
                 'designer_php' => array_values(array_map('strval', (array)($f['designer_php'] ?? array()))));
    if ((string)($f['refusal'] ?? '') !== '') {
        $out['skip'] = 'refusal';
        $out['widgets'] = array();
        $out['parts'] = $none;
        $out['stays'] = array();
        $out['custom_layouts'] = 0;
        $out['types'] = array();
        $out['designer_php'] = array();
        $out['lost'] = $no_loss;
        return $out;
    }
    // The design prints its theme after all of its stylesheets; CSS the
    // classic head loaded after the theme now loses to it.
    if ((string)($f['theme_after'] ?? '') !== '') {
        $out['warnings'][] = lang(array('string' => 'The style\'s head loads stylesheets after its theme {var:1}. The design loads the theme after all of its stylesheets, so where both set the same rule the theme now wins.', 'vars' => array((string)$f['theme_after'])));
    }

    foreach ((array)($f['common'] ?? array()) as $name) {
        $out['components'][] = array('kind' => 'common', 'name' => (string)$name, 'exists' => false);
    }
    $made = array_flip(array_map('strval', (array)($f['designer_made'] ?? array())));
    foreach ($frame['designer'] as $name) {
        $out['components'][] = array('kind' => 'designer', 'name' => (string)$name, 'exists' => isset($made[$name]));
    }

    $free = 0;
    $folder_trees = 0;
    foreach ((array)($f['pages'] ?? array()) as $p) {
        $p = (array)$p;
        if ((string)($p['holder'] ?? '') !== '') {
            $p['action'] = 'held';
        } elseif (!empty($p['has_tree'])) {
            $p['action'] = ((int)($p['own_regions'] ?? 0) > 0) ? 'regions' : 'keep';
        } else {
            $p['action'] = 'tree';
        }
        if ($p['action'] === 'tree' || $p['action'] === 'regions') ++$free;
        if ($p['action'] === 'tree' && (string)($p['source'] ?? '') === 'folder') ++$folder_trees;
        $out['pages'][] = $p;
    }

    foreach ($out['components'] as $c) {
        if (!$c['exists']) ++$out['writes'];
    }
    // The frame's components, the style itself, the pages and the widgets.
    // A split frame's folder page is written twice: its tree, then its page
    // regions taken in.
    $out['writes'] += ($split ? $out['frame_parts'] : 1) + 1 + $free + ($split ? $folder_trees : 0) + count($out['widgets']);
    // The page_parts step: a component or widget a region inside the pages.
    $out['writes'] += count($out['parts']['common']) + count($out['parts']['designer']) + count($out['parts']['widgets']);
    return $out;
}

/**
 * The asset rows of a set's design. A stylesheet or script file is a row
 * once, on every page: every style of the set loads the same ones in the
 * same order (pg_ltd_set_key()). An inline block (the importer's 'css' or
 * 'js' row of a style) that every style with pages has is a row on every
 * page too; one only some styles have is a row kept to their pages
 * ('pages', read by pg_design_asset_on_page()), named after the first of
 * them. A style with no page adds no inline row: there is nowhere to load it.
 *
 * Pure: no query.
 *
 * @param array $styles  list of array('id', 'name', 'pages' (page ids), 'css',
 *                       'js' (the importer's asset entries of its code))
 * @param string $path                PATH
 * @param string $software_directory  SOFTWARE_DIRECTORY; "{path}x.css" and
 *                                    "/x.css" are one file
 * @return array  'css', 'js': asset entries in the order they first stand;
 *                a kept row carries 'pages' and 'styles' (the names)
 */
function pg_ltd_set_assets($styles, $path, $software_directory)
{
    $with_pages = 0;
    foreach ((array)$styles as $s) {
        if (!empty($s['pages'])) ++$with_pages;
    }
    $out = array('css' => array(), 'js' => array());
    foreach (array('css', 'js') as $kind) {
        $files = array();
        $inline = array();
        $order = array();
        foreach ((array)$styles as $s) {
            $pages = array_map('intval', (array)($s['pages'] ?? array()));
            foreach ((array)($s[$kind] ?? array()) as $a) {
                if (!is_array($a)) continue;
                $type = (string)($a['type'] ?? '');
                $content = (string)($a['content'] ?? '');
                if ($type === 'css' || $type === 'js') {
                    if (!$pages) continue;
                    $k = $type . '|' . (empty($a['module']) ? '' : 'module|') . md5($content);
                    if (!isset($inline[$k])) {
                        $inline[$k] = array('entry' => $a, 'styles' => array(), 'pages' => array());
                        $order[] = array('inline', $k);
                    }
                    if (!in_array((string)$s['name'], $inline[$k]['styles'], true)) {
                        $inline[$k]['styles'][] = (string)$s['name'];
                        $inline[$k]['pages'] = array_merge($inline[$k]['pages'], $pages);
                    }
                    continue;
                }
                $k = $type . '|' . pg_designer_resolve_output_placeholders($content, (string)$path, (string)$software_directory);
                if (!isset($files[$k])) {
                    $files[$k] = $a;
                    $order[] = array('file', $k);
                }
            }
        }
        foreach ($order as $o) {
            if ($o[0] === 'file') {
                $out[$kind][] = $files[$o[1]];
                continue;
            }
            $row = $inline[$o[1]];
            $entry = $row['entry'];
            if (count($row['styles']) < $with_pages) {
                $name = (string)($entry['name'] ?? '');
                $at = strpos($name, '-inline');
                $slug = pg_ltd_slug($row['styles'][0]);
                $entry['name'] = ($slug !== '' ? $slug : 'style') . ($at !== false ? substr($name, $at) : '-inline.' . $kind);
                $entry['pages'] = array_values(array_unique($row['pages']));
                $entry['styles'] = $row['styles'];
                $entry['id'] = 'imp_' . substr(md5($entry['type'] . '|' . $entry['name'] . '|' . $entry['content'] . '|' . implode(',', $entry['pages'])), 0, 10);
            }
            $out[$kind][] = $entry;
        }
    }
    return $out;
}

/**
 * What a run would write for a set: one Legacy design (its own style row,
 * with the set's asset rows), then per style what pg_ltd_plan_style() lists
 * (its frame component, its pages, components and widgets) but no flip of
 * the classic style stays as it is, its pages take the
 * design as their style. A common or designer region several styles place
 * becomes one shared component, listed (and counted) under the first of
 * them. A style the designer refuses is skipped with its reason; a set none
 * of whose styles can move is skipped as 'empty', one whose moving styles
 * have no page (a set moved before) as 'no_pages'.
 *
 * Pure: no query.
 *
 * @param array $facts  'key', 'name' (the design's), 'theme' (its theme
 *                      file's name, '' for the activated theme),
 *                      'collection', 'settings' (pg_ltd_sets()'s), 'social_on'
 *                      (the site shows sharing buttons), 'mobile_on' (the
 *                      site serves phones their mobile style), 'styles' (list of
 *                      array('id', 'name', 'state', 'facts'
 *                      (pg_ltd_plan_style()'s), 'body_classes', 'style_head'
 *                      (bool), 'mobile_pages', 'mobile', 'social_position',
 *                      'layout_type')), 'assets' (pg_ltd_set_assets())
 * @return array  'kind' => 'set', 'key', 'name', 'theme', 'collection',
 *                'settings', 'social_on', 'assets', 'styles' (each id, name,
 *                state, pg_ltd_plan_style()'s keys, 'folder_pages' (folder
 *                pages that move), 'body_classes', 'style_head',
 *                'mobile_pages', 'mobile', 'changes' (list of
 *                array('setting', 'from', 'to'): what its pages would show
 *                differently), 'writes' (its own, the design not counted)),
 *                'mobile_pages' (pages of its moving styles that have a
 *                mobile style), 'lost' (pg_legacy_own_files_lost()'s lists,
 *                each entry => names of the moving styles it holds for),
 *                'skip' ('', 'empty' or 'no_pages'), 'writes'
 */
function pg_ltd_plan_set($facts)
{
    $f = (array)$facts;
    $out = array('kind' => 'set', 'key' => (string)($f['key'] ?? ''), 'name' => (string)($f['name'] ?? ''),
                 'theme' => (string)($f['theme'] ?? ''), 'collection' => (string)($f['collection'] ?? ''),
                 'settings' => (array)($f['settings'] ?? array()), 'social_on' => !empty($f['social_on']),
                 'mobile_on' => !empty($f['mobile_on']),
                 'assets' => isset($f['assets']) && is_array($f['assets']) ? $f['assets'] : array('css' => array(), 'js' => array()),
                 'styles' => array(), 'mobile_pages' => 0, 'lost' => array('files' => array(), 'when' => array(), 'php' => array()), 'skip' => '', 'writes' => 0);
    $moving = 0;
    $pages = 0;
    $made_common = array();
    $made_designer = array();
    foreach ((array)($f['styles'] ?? array()) as $s) {
        // A region an earlier style of the set makes a component is there
        // already when the run reaches this one.
        $sf = (array)($s['facts'] ?? array());
        $common = array();
        foreach ((array)($sf['common'] ?? array()) as $name) {
            if (!isset($made_common[(string)$name])) $common[] = (string)$name;
        }
        $sf['common'] = $common;
        $sf['designer_made'] = array_merge(array_map('strval', (array)($sf['designer_made'] ?? array())), array_map('strval', array_keys($made_designer)));
        $plan = pg_ltd_plan_style($sf);
        if ($plan['skip'] === '') {
            foreach ($plan['components'] as $c) {
                if ($c['kind'] === 'common') $made_common[$c['name']] = true;
                else $made_designer[$c['name']] = true;
            }
        }
        $folder = 0;
        foreach ($plan['pages'] as $p) {
            if (($p['source'] ?? '') === 'folder' && ($p['action'] === 'tree' || $p['action'] === 'regions')) ++$folder;
        }
        // The settings the design holds once, where this style had another.
        $changes = array();
        foreach (array('social_networking_position' => 'social_position', 'layout_type' => 'layout_type') as $setting => $field) {
            if ($setting === 'social_networking_position' && !$out['social_on']) continue;
            $to = (string)($out['settings'][$setting] ?? '');
            $from = (string)($s[$field] ?? '');
            if ($from !== $to) $changes[] = array('setting' => $setting, 'from' => $from, 'to' => $to);
        }
        $out['styles'][] = array_merge(
            array('id' => (int)($s['id'] ?? 0), 'name' => (string)($s['name'] ?? ''), 'state' => (string)($s['state'] ?? '')),
            $plan,
            array('folder_pages' => $folder, 'body_classes' => trim((string)($s['body_classes'] ?? '')),
                  // Mobile styles are read only while the site serves them.
                  'style_head' => !empty($s['style_head']), 'mobile_pages' => $out['mobile_on'] ? (int)($s['mobile_pages'] ?? 0) : 0,
                  'mobile' => $out['mobile_on'] ? (int)($s['mobile'] ?? 0) : 0, 'changes' => $changes,
                  // pg_ltd_plan_style() counts the style's flip; here the
                  // design is one row of its own, counted once below.
                  'writes' => $plan['skip'] === '' ? $plan['writes'] - 1 : 0));
        if ($plan['skip'] !== '') continue;
        ++$moving;
        $pages += count($plan['pages']);
        foreach (array_keys($out['lost']) as $kind) {
            foreach ($plan['lost'][$kind] as $text) $out['lost'][$kind][(string)$text][] = (string)($s['name'] ?? '');
        }
        $out['writes'] += $plan['writes'] - 1;
        if ($out['mobile_on']) $out['mobile_pages'] += (int)($s['mobile_pages'] ?? 0);
    }
    if ($moving === 0 || $pages === 0) {
        // A set moved before keeps its classic styles, with no page left.
        $out['skip'] = ($moving === 0) ? 'empty' : 'no_pages';
        $out['writes'] = 0;
    } else {
        ++$out['writes'];
    }
    return $out;
}

/**
 * What the dry run reads for one style of the report: its common regions
 * still to make components, its frame's targets, the frame component made
 * before, its pages with their holders, the importer's warnings and asset
 * entries ('_css', '_js', the style's own design files made managed ones as
 * the editor's open makes them), its code ('_code').
 *
 * @param array $s          a pg_ltd_report() entry
 * @param array $converted  common region id => true for those already components
 * @return array  pg_ltd_plan_style()'s facts plus '_css', '_js', '_code'
 */
function pg_ltd_plan_facts($s, $converted)
{
    $facts = array('refusal' => $s['refusal'], 'common' => array(), 'pages' => array(), 'warnings' => array(),
                   'designer_made' => array(), 'frame_exists' => false, '_css' => array(), '_js' => array(), '_code' => '');
    // What the pages' trees will hold for the page_parts step: the frame's
    // page content, copied into each page, the trees kept and the page
    // regions taken in.
    $part_nodes = array();
    $split = null;
    if ($s['refusal'] === '') {
        $code = (string)db_value("SELECT style_code FROM style WHERE style_id = '" . (int)$s['id'] . "' LIMIT 1");
        $common = array();
        foreach (pg_ltd_style_tags($code)['regions'] as $r) {
            if ($r['type'] !== 'common' || isset($common[$r['name']])) continue;
            $row = db_item("SELECT cregion_id FROM cregion WHERE cregion_name = '" . e($r['name']) . "' AND cregion_designer_type = 'no' LIMIT 1");
            if (is_array($row) && !isset($converted[(int)$row['cregion_id']])) $common[$r['name']] = true;
        }
        $facts['common'] = array_keys($common);

        // Common regions still to convert are placed as components by
        // the run; read as region nodes here, they change no target. Of a
        // split frame only the shared parts are worked: a region in the
        // page content stays a region node in each page's tree.
        $frame = pg_classic_style_frame($code, pg_classic_style_region_lookup());
        $split = pg_classic_style_frame_split($frame['frame']);
        $shared = $frame['frame'];
        if ($split !== null) {
            $shared = pg_di_root(array_map(function ($part) {
                return pg_di_root($part['nodes']);
            }, $split['parts']));
        }
        $facts['frame'] = pg_ltd_frame_targets($shared);
        if ($split !== null) $part_nodes[] = pg_di_root($split['children']);
        $facts['frame_split'] = $split !== null;
        $facts['frame_parts'] = $split !== null ? count($split['parts']) : 0;
        $facts['warnings'] = $frame['warnings'];
        $files = pg_classic_style_frame_assets($frame);
        $facts['_css'] = $files['css'];
        $facts['_js'] = $files['js'];
        $facts['_code'] = $code;
        foreach ($facts['frame']['designer'] as $name) {
            $made = db_value("SELECT sc.id FROM shared_components sc
                              JOIN cregion ON sc.category = CONCAT('cregion:', cregion.cregion_id)
                              WHERE cregion.cregion_name = '" . e($name) . "' AND cregion.cregion_designer_type = 'yes' LIMIT 1");
            if ($made) $facts['designer_made'][] = $name;
        }
        $facts['frame_exists'] = (bool)db_value("SELECT id FROM shared_components WHERE "
            . ($split !== null
                ? "category LIKE '" . e(pg_classic_style_part_category_like($s['id'])) . "'"
                : "category = '" . e(pg_classic_style_component_category($s['id'])) . "'") . " LIMIT 1");
        // The theme the design will load, when the head loaded CSS after it.
        if (pg_legacy_style_css_after_theme(pg_legacy_own_files_mask(pg_legacy_own_files_code($code))['code'])) {
            $active = pg_legacy_design_activated_themes();
            $theme = pg_legacy_design_theme(array(
                'own'         => db_item("SELECT files.id, files.name FROM style JOIN files ON style.theme_id = files.id
                                          WHERE style.style_id = '" . (int)$s['id'] . "' LIMIT 1"),
                'classic'     => true,
                'device'      => 'desktop',
                'desktop'     => $active['desktop'],
                'mobile'      => $active['mobile'],
                'rows'        => array(),
                'output_path' => OUTPUT_PATH,
            ));
            $facts['theme_after'] = $theme ? $theme['name'] : '';
        }
    }

    $holders = array();
    foreach ($s['locked'] as $p) $holders[$p['page_id']] = $p['holder'] !== '' ? $p['holder'] : lang('Unknown');
    // The pages whose own System region the run can put a widget in place
    // of: a page with a tree that still holds it, a page without one when
    // the style's code has it.
    $own_system = array();
    $style_system = ($s['refusal'] === '') && pg_ltd_frame_page_system($frame['frame']);
    foreach (array('own' => $s['own'], 'folder' => $s['folder']) as $source => $rows) {
        foreach ($rows as $p) {
            $own_regions = 0;
            if ($p['has_tree']) {
                $tree = json_decode((string)db_value("SELECT page_tree_json FROM page WHERE page_id = '" . (int)$p['page_id'] . "' LIMIT 1"), true);
                $own_regions = is_array($tree) ? pg_ltd_page_regions($tree, array())['own'] : 0;
                if (is_array($tree)) $part_nodes[] = $tree;
                if (is_array($tree) && pg_ltd_tree_has_own_system($tree)) $own_system[(int)$p['page_id']] = (string)$p['page_name'];
            } elseif ($style_system) {
                $own_system[(int)$p['page_id']] = (string)$p['page_name'];
            }
            if ($s['refusal'] === '' && (($split !== null && !$p['has_tree']) || $own_regions > 0)) {
                $part_nodes[] = pg_ltd_content_region_nodes((int)$p['page_id'], (int)$s['id']);
            }
            $facts['pages'][] = array(
                'page_id'     => (int)$p['page_id'],
                'page_name'   => (string)$p['page_name'],
                'source'      => $source,
                'has_tree'    => (bool)$p['has_tree'],
                'holder'      => isset($holders[$p['page_id']]) ? $holders[$p['page_id']] : '',
                'own_regions' => $own_regions,
            );
        }
    }
    // A region the frame turns into a widget shares that widget.
    $facts['parts'] = pg_ltd_part_targets(pg_di_root($part_nodes), isset($facts['frame']) ? pg_ltd_part_keys($facts['frame']) : array());
    // What stays code: the regions left as they are, in the frame and in
    // the pages, the pages a custom layout draws and the designer regions
    // whose PHP blocks become Custom PHP elements.
    $facts['stays'] = array();
    $facts['custom_layouts'] = (int)($s['custom_layouts'] ?? 0);
    $facts['types'] = array();
    if ($own_system) {
        // Drawn by this style's layout type override until the move.
        $facts['types'] = array_column(pg_ltd_type_targets($own_system, (string)($s['layout_type'] ?? '')), 'target');
    }
    $facts['designer_php'] = array();
    if ($s['refusal'] === '') {
        $facts['stays'] = pg_ltd_stay_targets(pg_di_root(array_merge(array($shared), $part_nodes)));
        $designer = array_values(array_unique(array_merge(array_map('strval', $facts['frame']['designer']), $facts['parts']['designer'])));
        if ($designer) {
            $facts['designer_php'] = array_map('strval', db_values("SELECT cregion_name FROM cregion WHERE cregion_designer_type = 'yes'
                AND cregion_name IN ('" . implode("','", array_map('e', $designer)) . "') AND cregion_content LIKE '%<?%' ORDER BY cregion_name"));
        }
    }
    return $facts;
}

/**
 * The region placeholders of a page's own page regions as region nodes, a
 * <cregion> naming a designer region a designer one, as pg_page_region_blocks()
 * converts them; read in the collection of the style being moved, which a
 * folder page (no page_style until the run moves it) takes from its folder.
 *
 * @param int $page_id
 * @param int $style_id  the classic style the page moves from
 * @return array  a root node
 */
function pg_ltd_content_region_nodes($page_id, $style_id)
{
    static $designer = null;
    if ($designer === null) $designer = array_flip(array_map('strval', db_values("SELECT cregion_name FROM cregion WHERE cregion_designer_type = 'yes'")));
    $pid = (int)$page_id;
    $collection = (string)db_value("SELECT collection FROM style WHERE style_id = '" . (int)$style_id . "' LIMIT 1");
    $code = implode("\n", db_values("SELECT pregion_content FROM pregion WHERE pregion_page = '$pid' AND collection = '" . e($collection) . "' ORDER BY pregion_order ASC"));
    $nodes = array();
    foreach (pg_ltd_style_tags($code)['regions'] as $r) {
        $type = ($r['type'] === 'common' && isset($designer[$r['name']])) ? 'designer' : $r['type'];
        $nodes[] = pg_di_mk('region', array('regionType' => $type, 'regionName' => $r['name']));
    }
    return pg_di_root($nodes);
}

/**
 * The dry run: for each chosen set and each style chosen alone what a run
 * would write, read from the readiness report, the style's code through the
 * frame importer and the stored rows. A style ticked alone and inside a
 * chosen set is shown in its set. Writes nothing.
 *
 * @param array $style_ids
 * @param array $set_keys  pg_ltd_sets() keys
 * @return array  sets first (pg_ltd_plan_set()), then styles: array('kind'
 *                => 'style', 'id', 'name', 'state') + pg_ltd_plan_style()
 */
function pg_ltd_plan($style_ids, $set_keys = array())
{
    $want = array();
    foreach ((array)$style_ids as $id) {
        if ((int)$id > 0) $want[(int)$id] = true;
    }
    $want_sets = array();
    foreach ((array)$set_keys as $key) {
        if (is_string($key) && preg_match('/^[0-9a-f]{16}$/', $key)) $want_sets[$key] = true;
    }
    if (!$want && !$want_sets) return array();

    $report = pg_ltd_report();
    $by_id = array();
    foreach ($report as $s) $by_id[$s['id']] = $s;
    $converted = array_flip(pg_common_region_converted_ids());
    $out = array();
    foreach (($want_sets ? pg_ltd_sets($report)['sets'] : array()) as $set) {
        if (!isset($want_sets[$set['key']])) continue;
        $styles = array();
        $assets = array();
        foreach ($set['styles'] as $id) {
            $s = $by_id[$id];
            unset($want[$id]);
            $facts = pg_ltd_plan_facts($s, $converted);
            $styles[] = array('id' => $s['id'], 'name' => $s['name'], 'state' => $s['state'], 'facts' => $facts,
                              'body_classes' => $s['body_classes'], 'style_head' => $s['style_head'], 'mobile_pages' => $s['mobile_pages'],
                              'mobile' => $s['mobile'], 'social_position' => $s['social_position'], 'layout_type' => $s['layout_type']);
            $pages = array();
            foreach (array_merge($s['own'], $s['folder']) as $p) $pages[] = (int)$p['page_id'];
            $assets[] = array('id' => $s['id'], 'name' => $s['name'], 'pages' => $pages, 'css' => $facts['_css'], 'js' => $facts['_js']);
        }
        // Every page of the set loads the set's rows: what one style's code
        // loads is looked for in them.
        $rows = pg_ltd_set_assets($assets, PATH, SOFTWARE_DIRECTORY);
        foreach ($styles as $i => $s) $styles[$i]['facts']['lost'] = pg_legacy_own_files_lost($s['facts']['_code'], $rows, PATH, SOFTWARE_DIRECTORY);
        $out[] = pg_ltd_plan_set(array('key' => $set['key'], 'name' => $set['name'], 'theme' => $set['theme'],
                                       'collection' => $set['collection'], 'settings' => $set['settings'],
                                       'social_on' => defined('SOCIAL_NETWORKING') && SOCIAL_NETWORKING,
                                       'mobile_on' => defined('MOBILE') && MOBILE,
                                       'styles' => $styles, 'assets' => $rows));
    }
    foreach ($report as $s) {
        if (!isset($want[$s['id']])) continue;
        $facts = pg_ltd_plan_facts($s, $converted);
        $facts['lost'] = pg_legacy_own_files_lost($facts['_code'], array('css' => $facts['_css'], 'js' => $facts['_js']), PATH, SOFTWARE_DIRECTORY);
        $out[] = array_merge(array('kind' => 'style', 'id' => $s['id'], 'name' => $s['name'], 'state' => $s['state']), pg_ltd_plan_style($facts));
    }
    return $out;
}

/**
 * The lines of one style's dry run: the components it makes, its frame,
 * its pages, widgets, the page regions inside its frame and the importer's
 * warnings. Alone the style itself becomes the design; in a set it stays
 * classic and its pages take the set's design, so the lines say how its
 * folder pages, body classes, Head code and mobile style fall instead.
 *
 * @param array $p       a pg_ltd_plan_style() result with 'name' (in a set,
 *                       a pg_ltd_plan_set() style)
 * @param bool  $in_set
 * @return string  <li> items
 */
function pg_ltd_plan_items($p, $in_set = false)
{
    $line = function ($text, $tone = '') {
        return '<li' . ($tone !== '' ? ' class="' . $tone . '"' : '') . '>' . h($text) . '</li>';
    };
    $names = function ($rows) {
        $out = array();
        foreach ($rows as $r) $out[] = (string)$r['page_name'];
        return implode(', ', $out);
    };
    if ($p['skip'] === 'refusal') {
        return $line(lang('Skipped: the Page Design Studio does not open this style.'), 'fg-danger');
    }
    $items = '';
    foreach ($p['components'] as $c) {
        if ($c['exists']) continue;
        $items .= $line($c['kind'] === 'common'
            ? lang(array('string' => 'The common region "{var:1}" becomes a shared component.', 'vars' => array($c['name'])))
            : lang(array('string' => 'The designer region "{var:1}" becomes a shared component in the frame.', 'vars' => array($c['name']))));
    }
    if (empty($p['frame_split'])) {
        $items .= $line($p['frame'] === 'make' ? lang('The style\'s frame is made a shared component.') : lang('The style\'s frame component made before is used.'));
    } elseif ($p['frame_parts'] === 0) {
        $items .= $line(lang('The style\'s frame holds nothing but the page content: each page gets all of it in its tree.'));
    } elseif ($p['frame'] === 'make') {
        $items .= $line(lang(array('string' => 'The style\'s frame is split into {var:1} shared components: what comes before and after the page content.', 'vars' => array($p['frame_parts']))));
    } else {
        $items .= $line(lang('The style\'s frame components made before are used.'));
    }
    if (!empty($p['frame_split'])) {
        $items .= $line(lang('The page regions go into each page\'s own tree: their content is edited in the page in the Page Design Studio, no longer on the site itself.'), 'fg-secondary');
    }
    $by = array('tree' => array(), 'keep' => array(), 'regions' => array(), 'held' => array());
    foreach ($p['pages'] as $page) $by[$page['action']][] = $page;
    if ($by['tree']) {
        $items .= $line(lang(array('string' => 'Pages given a tree placing the frame ({var:1}): {var:2}', 'vars' => array(count($by['tree']), $names($by['tree'])))));
    }
    if ($by['regions']) {
        $items .= $line(lang(array('string' => 'Pages whose page regions move into their tree ({var:1}): {var:2}', 'vars' => array(count($by['regions']), $names($by['regions'])))));
    }
    if ($by['keep']) {
        $items .= $line(lang(array('string' => 'Pages that keep their tree ({var:1}): {var:2}', 'vars' => array(count($by['keep']), $names($by['keep'])))), 'fg-secondary');
    }
    foreach ($by['held'] as $page) {
        $items .= $line(lang(array('string' => 'Skipped: "{var:1}" is being edited by {var:2}.', 'vars' => array($page['page_name'], $page['holder']))), 'fg-warning');
    }
    foreach ($p['widgets'] as $w) {
        $items .= $line(lang(array('string' => 'The region "{var:1}" becomes a widget you design: {var:2}', 'vars' => array(pg_ltd_widget_target_label($w), pg_ltd_widget_name($p['name'], $w['kind'])))));
    }
    $parts = isset($p['parts']) && is_array($p['parts']) ? $p['parts'] : array();
    if (!empty($parts['common'])) {
        $items .= $line(lang(array('string' => 'Common regions inside the pages are placed as their shared components ({var:1}): {var:2}', 'vars' => array(count($parts['common']), implode(', ', $parts['common'])))));
    }
    if (!empty($parts['designer'])) {
        $items .= $line(lang(array('string' => 'Designer regions inside the pages become shared components ({var:1}): {var:2}', 'vars' => array(count($parts['designer']), implode(', ', $parts['designer'])))));
    }
    if (!empty($parts['widgets'])) {
        $items .= $line(lang(array('string' => 'Regions inside the pages become widgets you design ({var:1}): {var:2}', 'vars' => array(count($parts['widgets']), implode(', ', array_map('pg_ltd_widget_target_label', $parts['widgets']))))));
    }
    if (!$in_set) {
        $items .= $line(lang('The style becomes a design.'));
    } else {
        if ($p['folder_pages'] > 0) {
            $items .= $line(lang(array('string' => '{var:1} of these pages take the style from their folder: they get the design as their own style, and the folder keeps the classic style.', 'vars' => array($p['folder_pages']))), 'fg-secondary');
        }
        if ($p['body_classes'] !== '') {
            $items .= $line(lang(array('string' => 'Its body classes "{var:1}" go on its pages.', 'vars' => array($p['body_classes']))), 'fg-secondary');
        }
        if ($p['style_head']) {
            $items .= $line(lang('Its Head code was not printed on its classic pages and is not carried into the design.'), 'fg-secondary');
        }
        if ($p['mobile'] > 0) {
            $items .= $line(lang('A folder or page uses it as its mobile style: the classic style stays and keeps serving phones.'), 'fg-secondary');
        }
        foreach ($p['changes'] as $c) {
            $vars = array(pg_ltd_setting_label($c['setting'], $c['from']), pg_ltd_setting_label($c['setting'], $c['to']));
            $items .= $line($c['setting'] === 'layout_type'
                ? lang(array('string' => 'Layout type override: {var:1} on its classic pages, {var:2} in the design.', 'vars' => $vars))
                : lang(array('string' => 'Social Networking Position: {var:1} on its classic pages, {var:2} in the design.', 'vars' => $vars)), 'fg-warning');
        }
    }
    foreach ($p['warnings'] as $w) $items .= $line((string)$w, 'fg-warning');
    return $items;
}

/**
 * A setting's value as the custom style form names it.
 *
 * @param string $setting  'social_networking_position' or 'layout_type'
 * @param string $value
 * @return string
 */
function pg_ltd_setting_label($setting, $value)
{
    if ($setting === 'layout_type') {
        if ($value === 'system') return lang('System');
        if ($value === 'custom') return lang('Custom');
        return lang('No override (the page type layout)');
    }
    $labels = array('top_left' => lang('Top Left'), 'top_right' => lang('Top Right'), 'bottom_left' => lang('Bottom Left'),
                    'bottom_right' => lang('Bottom Right'), 'disabled' => lang('Disabled'));
    return isset($labels[$value]) ? $labels[$value] : $labels['bottom_left'];
}

/**
 * A chosen style or set of the dry run on the report screen: what a run
 * would write, what it skips and why.
 *
 * @param array $p  a pg_ltd_plan() entry
 * @return string
 */
function pg_ltd_plan_html($p)
{
    $groups = pg_ltd_plan_groups_html(pg_ltd_plan_groups($p));
    if (($p['kind'] ?? '') === 'set') {
        $detail = pg_ltd_plan_set_html($p);
    } else {
        $detail = '
        <div class="mb-5">
            <h3 class="h6 mb-1">' . h($p['name']) . ($p['skip'] === '' ? ' <span class="small fg-secondary fw-normal">' . h(lang(array('string' => '{var:1} writes', 'vars' => array(pg_format_number($p['writes'], 0))))) . '</span>' : '') . '</h3>
            <ul class="small mb-0 ps-12">' . pg_ltd_plan_items($p) . '</ul>
        </div>';
    }
    // What the pages lose, then the three groups; every line of what is written stays folded
    // under them.
    return '
        <section class="ltd-plan mb-7" aria-label="' . h($p['name']) . '">
            <h3 class="h6 mb-3">' . h($p['name']) . '</h3>' . pg_ltd_plan_lost_html($p) . $groups . '
            <details class="small mt-3"><summary>' . h(lang('What is written, line by line')) . '</summary>' . $detail . '</details>
        </section>';
}

/**
 * The warning over a set (or a style moved alone) whose pages would load
 * other files than their classic style's code loads: each lost file by its
 * address, the PHP that may load more by its text, and the files a condition
 * held back. The move stays possible.
 *
 * @param array $p  a pg_ltd_plan() entry
 * @return string  '' when nothing is lost
 */
function pg_ltd_plan_lost_html($p)
{
    $lost = (array)($p['lost'] ?? array());
    $set = ($p['kind'] ?? '') === 'set';
    if (($p['skip'] ?? '') !== '') return '';
    // A set names the styles of each entry; a style moved alone lists the
    // entries themselves.
    $list = function ($entries) use ($set) {
        $rows = '';
        foreach ($entries as $text => $names) {
            $rows .= '<li><code class="text-break">' . h($set ? $text : $names) . '</code>'
                . ($set ? ' <span class="fg-secondary">' . h(implode(', ', array_slice($names, 0, 5)) . (count($names) > 5 ? ' +' . pg_format_number(count($names) - 5, 0) : '')) . '</span>' : '') . '</li>';
        }
        return '<ul class="list-unstyled small mt-2 mb-0">' . $rows . '</ul>';
    };
    $files = (array)($lost['files'] ?? array());
    $parts = array();
    if ($files) {
        $parts[] = '<div class="fw-semibold">' . h(lang(array('string' => 'These pages will look or work differently after the move: the design does not load {var:1} of the stylesheets, scripts and links of the classic pages.', 'vars' => array(pg_format_number(count($files), 0))))) . '</div>'
            . $list($files)
            . '<div class="small mt-2">' . h(lang('To keep a file, write its plain address in the classic style before the move, or add the file to the design afterwards.')) . '</div>';
    }
    if (!empty($lost['php'])) {
        $parts[] = '<div class="fw-semibold">' . h(lang('This PHP may load more files. It does not run in the design: check the pages after the move.')) . '</div>' . $list((array)$lost['php']);
    }
    if (!empty($lost['when'])) {
        $parts[] = '<div class="fw-semibold">' . h(lang('The classic pages load these files only under a condition; the design loads them on every page.')) . '</div>' . $list((array)$lost['when']);
    }
    if (!$parts) return '';
    return '
            <div class="alert theme-warning d-flex align-items-start gap-3 mb-5" role="note">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <div class="flex-grow-1 min-w-0 d-flex flex-column gap-4"><div>' . implode('</div><div>', $parts) . '</div></div>
            </div>';
}

/**
 * A set of the dry run: the one design (its theme file, the stylesheets and
 * scripts on every page), then each style with its frame, its pages and the
 * rows kept to them.
 *
 * @param array $p  a pg_ltd_plan_set() result
 * @return string
 */
function pg_ltd_plan_set_html($p)
{
    $line = function ($text, $tone = '') {
        return '<li' . ($tone !== '' ? ' class="' . $tone . '"' : '') . '>' . h($text) . '</li>';
    };
    $every = array();
    $kept = array();
    foreach (array('css', 'js') as $kind) {
        foreach ((array)($p['assets'][$kind] ?? array()) as $a) {
            if (!empty($a['pages'])) $kept[] = $a;
            else $every[] = (string)($a['name'] ?? '');
        }
    }
    $items = '';
    if ($p['skip'] === 'empty') {
        $items .= $line(lang('Skipped: no style of this set can be moved.'), 'fg-danger');
    } elseif ($p['skip'] === 'no_pages') {
        $items .= $line(lang('Skipped: no page uses a style of this set any more. A set moved before keeps its classic styles.'), 'fg-secondary');
    } else {
        $items .= $line(lang(array('string' => 'One Legacy design "{var:1}" is made for these {var:2} styles: their pages take it as their style, and the classic styles stay as they are.', 'vars' => array($p['name'], count($p['styles'])))));
        $items .= $line($p['theme'] !== ''
            ? lang(array('string' => 'Theme file: {var:1}', 'vars' => array($p['theme'])))
            : lang('Theme file: none of its own, so the site\'s activated theme loads, as on the classic pages.'));
        if ($every) {
            $items .= $line(lang(array('string' => 'Stylesheets and scripts on every page ({var:1}): {var:2}', 'vars' => array(count($every), implode(', ', $every)))));
        }
        if ($p['social_on']) {
            $items .= $line(lang(array('string' => 'Social Networking Position: {var:1}', 'vars' => array(pg_ltd_setting_label('social_networking_position', (string)($p['settings']['social_networking_position'] ?? ''))))));
        }
        if ((string)($p['settings']['layout_type'] ?? '') !== '') {
            $items .= $line(lang(array('string' => 'Layout type override: {var:1}', 'vars' => array(pg_ltd_setting_label('layout_type', (string)$p['settings']['layout_type'])))));
        }
        if ($p['mobile_pages'] > 0) {
            $items .= $line(lang(array('string' => '{var:1} of these pages have a mobile style: on a phone they are still drawn with that style, not with the design.', 'vars' => array(pg_format_number($p['mobile_pages'], 0)))), 'fg-warning');
        }
    }
    $styles = '';
    // A set moved before writes nothing; its styles have nothing to show.
    foreach (($p['skip'] === 'no_pages' ? array() : $p['styles']) as $s) {
        $only = array();
        foreach ($kept as $a) {
            if (in_array($s['name'], (array)($a['styles'] ?? array()), true)) $only[] = (string)$a['name'];
        }
        // A style with something to look at opens by itself.
        $look = $s['skip'] !== '' || $s['changes'] || $s['warnings'];
        foreach ($s['pages'] as $page) {
            if ($page['action'] === 'held') $look = true;
        }
        $styles .= '
            <details class="mt-2"' . ($look ? ' open' : '') . '><summary><h4 class="d-inline fs-sm fw-semibold mb-0">' . h($s['name']) . '</h4>'
            . ($s['skip'] === '' ? ' <span class="small fg-secondary">' . h(lang(array('string' => '{var:1} writes', 'vars' => array(pg_format_number($s['writes'], 0))))) . '</span>' : '') . '</summary>
            <ul class="small mb-0 mt-1 ps-12">' . pg_ltd_plan_items($s, true)
            . ($only && $s['skip'] === '' ? $line(lang(array('string' => 'Only on its pages: {var:1}', 'vars' => array(implode(', ', $only))))) : '') . '</ul></details>';
    }
    return '
        <div class="mb-5">
            <h3 class="h6 mb-1">' . h($p['name']) . ' <span class="badge theme-secondary fw-normal">' . h(lang('Legacy')) . '</span>'
            . ($p['skip'] === '' ? ' <span class="small fg-secondary fw-normal">' . h(lang(array('string' => '{var:1} writes', 'vars' => array(pg_format_number($p['writes'], 0))))) . '</span>' : '') . '</h3>
            <ul class="small mb-0 ps-12">' . $items . '</ul>' . $styles . '
        </div>';
}


/**
 * The region nodes a run leaves as they are: Dynamic, System, Mobile Switch
 * and PDF regions, each type and name once, in document order. Nested
 * shared components are not entered, as pg_ltd_part_targets() does not.
 *
 * Pure: no query.
 *
 * @param array $tree
 * @return array  list of array('type', 'name')
 */
function pg_ltd_stay_targets($tree)
{
    $kinds = array('dynamic' => true, 'system' => true, 'mobile_switch' => true, 'pdf' => true);
    $out = array();
    $seen = array();
    $walk = function ($node) use (&$walk, &$out, &$seen, $kinds) {
        if (!is_array($node)) return;
        $type = isset($node['type']) ? (string)$node['type'] : '';
        if ($type === 'shared_ref') return;
        if ($type === 'region') {
            $rtype = (string)($node['props']['regionType'] ?? '');
            $name = (string)($node['props']['regionName'] ?? '');
            if (isset($kinds[$rtype]) && !isset($seen[$rtype . "\n" . $name])) {
                $seen[$rtype . "\n" . $name] = true;
                $out[] = array('type' => $rtype, 'name' => $name);
            }
        }
        foreach ((array)($node['children'] ?? array()) as $child) $walk($child);
    };
    $walk($tree);
    return $out;
}

/**
 * Whether a page given a classic style's frame tree holds its own System
 * region, as the types step reads it (pg_ltd_tree_has_own_system()): only
 * when the frame is split at its page regions and the System region sits in
 * the page content. In a frame with no page region, or in a part before or
 * after the content, it is drawn by a shared component and stays a region.
 *
 * Pure: no query.
 *
 * @param array $frame  pg_classic_style_frame()'s 'frame'
 * @return bool
 */
function pg_ltd_frame_page_system($frame)
{
    $split = pg_classic_style_frame_split($frame);
    return $split !== null && pg_ltd_tree_has_own_system(pg_di_root($split['children']));
}

/**
 * Whether a page's tree still holds the page's own System region: a
 * `region` node of type `system` with no name, outside a shared component.
 * Pure.
 *
 * @param array $tree
 * @return bool
 */
function pg_ltd_tree_has_own_system($tree)
{
    if (!is_array($tree)) return false;
    $type = isset($tree['type']) ? (string)$tree['type'] : '';
    if ($type === 'shared_ref') return false;
    if ($type === 'region' && (string)($tree['props']['regionType'] ?? '') === 'system'
        && (string)($tree['props']['regionName'] ?? '') === '') {
        return true;
    }
    foreach ((array)($tree['children'] ?? array()) as $child) {
        if (pg_ltd_tree_has_own_system($child)) return true;
    }
    return false;
}

/**
 * The widget kinds whose pages were measured to look the same after the
 * run's types step, on both starting sites, on a wide screen and a phone:
 * the only ones it converts. None is yet: the starter layouts are drawn in
 * another look than a classic theme's, and a converted layout file loses the
 * theme's own arrangement on most pages.
 *
 * @return array  widget kinds
 */
function pg_ltd_type_kinds_measured()
{
    return array();
}

/**
 * What the run's types step does with a page whose own System region a
 * widget stands in for: 'convert' (a kind measured to look the same,
 * pg_ltd_type_kinds_measured()), 'look' (any other kind: its widget would
 * change how the page looks), 'held' (a type setting the widget cannot hold,
 * named in 'held') or 'file' (its own layout file, which drops pieces the
 * widget has no element for, or was not read). A page whose layout file the
 * converter takes whole ($facts 'dropped' empty, pg_layout_convert()) has
 * 'file' true. A hosted site draws no layout file, so its pages are never
 * 'file'. Pure.
 *
 * @param string $page_name
 * @param array  $facts   a pg_classic_type_facts() entry, with 'dropped'
 *                        (pg_ltd_type_file_dropped()) for a layout file read
 * @param bool   $hosted
 * @param array|null $measured  the kinds that convert,
 *                              pg_ltd_type_kinds_measured() when null
 * @return array  'page_name', 'kind', 'state', 'held' (codes), 'file' (true
 *                for a layout file that drops nothing)
 */
function pg_ltd_type_target($page_name, $facts, $hosted, $measured = null)
{
    if ($measured === null) $measured = pg_ltd_type_kinds_measured();
    $held = array_values(array_map('strval', (array)($facts['held'] ?? array())));
    $file = !empty($facts['modified']) && !$hosted;
    if ($file && (!isset($facts['dropped']) || !is_array($facts['dropped']) || $facts['dropped'])) {
        $state = 'file';
    } else {
        $state = $held ? 'held' : (in_array((string)($facts['kind'] ?? ''), $measured, true) ? 'convert' : 'look');
    }
    $out = array('page_name' => (string)$page_name, 'kind' => (string)($facts['kind'] ?? ''), 'state' => $state, 'held' => $held);
    if ($file && $state !== 'file') $out['file'] = true;
    return $out;
}

/**
 * The pages of $names whose page type has a widget, each with what the types
 * step does with it: the dry runs and the run read them here, so they never
 * decide differently. What a layout file drops is read first
 * (pg_ltd_type_file_dropped()).
 *
 * @param array  $names        page id => page name
 * @param string $layout_type  the layout type override of the style or design
 *                             that draws them
 * @return array  page id => array('target' => pg_ltd_type_target(),
 *                'facts' => the page's pg_classic_type_facts() entry)
 */
function pg_ltd_type_targets($names, $layout_type)
{
    if (!$names) return array();
    $hosted = pg_hosted();
    $out = array();
    foreach (pg_classic_type_facts(array_keys($names), $layout_type) as $page_id => $facts) {
        if (!empty($facts['modified']) && !$hosted) $facts['dropped'] = pg_ltd_type_file_dropped($page_id, $facts);
        $out[(int)$page_id] = array('target' => pg_ltd_type_target($names[$page_id], $facts, $hosted), 'facts' => $facts);
    }
    return $out;
}

/**
 * The names of the pages that convert ('convert') and of those that stay
 * because their widget would change how they look ('look'), each once: the
 * count the dry run shows and the one the run reports. Pure.
 *
 * @param array $targets  pg_ltd_type_target() rows
 * @return array  'convert', 'look' (lists of page names)
 */
function pg_ltd_type_names($targets)
{
    $out = array('convert' => array(), 'look' => array());
    foreach ((array)$targets as $t) {
        $state = (string)($t['state'] ?? '');
        if (isset($out[$state])) $out[$state][] = (string)$t['page_name'];
    }
    return array_map(function ($names) { return array_values(array_unique($names)); }, $out);
}

/**
 * What a page's own layout file drops when it converts into its page
 * type's widget (pg_layout_convert()): the dropped list, or null when the
 * type has no piece map or the file cannot be read or parsed.
 *
 * @param int   $page_id
 * @param array $facts  the page's pg_classic_type_facts() entry
 * @return array|null
 */
function pg_ltd_type_file_dropped($page_id, $facts)
{
    $code = pg_ltd_type_file_code($page_id, $facts);
    if ($code === null) return null;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
    $r = pg_layout_convert((string)$facts['type'], $code, array('state' => (array)($facts['state'] ?? array())));
    return $r['ok'] ? $r['dropped'] : null;
}

/**
 * A page's own layout file as it is on disk, null for a type the converter
 * has no piece map for or a file that cannot be read.
 *
 * @param int   $page_id
 * @param array $facts  the page's pg_classic_type_facts() entry
 * @return string|null
 */
function pg_ltd_type_file_code($page_id, $facts)
{
    return pg_layout_type_file_code($page_id, (string)($facts['type'] ?? ''));
}

/**
 * A dry run entry in three groups: what becomes editable (page content,
 * common regions, designer regions, menus and widgets, each with the names
 * behind its count), what stays code and is drawn as on the site (each
 * thing with its reason) and what is skipped (held pages, refused styles,
 * a set with nothing to move). A set gathers its styles' groups. A page
 * type that stays can be converted by hand: 'by_hand' says one is listed.
 *
 * Pure: no query.
 *
 * @param array $p  a pg_ltd_plan() entry
 * @return array  'editable' (list of array('key', 'label', 'names')),
 *                'code' (list of array('label', 'count', 'names',
 *                'reason'), a row a kind), 'skipped'
 *                (list of array('label', 'reason')), 'common' (bool: a
 *                common region becomes a component), 'by_hand' (bool)
 */
function pg_ltd_plan_groups($p)
{
    $out = array('editable' => array(), 'code' => array(), 'skipped' => array(), 'common' => false, 'by_hand' => false);
    $editable = array('content' => array(), 'common' => array(), 'designer' => array(), 'widgets' => array(), 'new_look' => array(), 'types' => array());
    $code = array();
    $layouts = 0;
    // Page name lists by the type setting that keeps a page a System region.
    $held = array();
    $types = array();
    $add = function ($s) use (&$out, &$editable, &$code, &$layouts, &$held, &$types) {
        if ($s['skip'] === 'refusal') {
            $out['skipped'][] = array('label' => (string)$s['name'], 'reason' => lang('The Page Design Studio does not open this style.'));
            return;
        }
        foreach ((array)$s['pages'] as $page) {
            if ($page['action'] === 'tree' || $page['action'] === 'regions') {
                $editable['content'][] = (string)$page['page_name'];
            } elseif ($page['action'] === 'held') {
                $out['skipped'][] = array('label' => (string)$page['page_name'],
                    'reason' => lang(array('string' => 'Being edited by {var:1}: it is left as it is.', 'vars' => array((string)$page['holder']))));
            }
        }
        // A design moved earlier lists the components its run does not enter.
        foreach ((array)($s['skipped'] ?? array()) as $k) $out['skipped'][] = array('label' => (string)$k['label'], 'reason' => (string)$k['reason']);
        foreach ((array)$s['components'] as $c) {
            if (!$c['exists']) $editable[$c['kind'] === 'common' ? 'common' : 'designer'][] = (string)$c['name'];
        }
        $parts = (array)($s['parts'] ?? array());
        foreach ((array)($parts['common'] ?? array()) as $name) $editable['common'][] = (string)$name;
        foreach ((array)($parts['designer'] ?? array()) as $name) $editable['designer'][] = (string)$name;
        foreach (array_merge((array)$s['widgets'], (array)($parts['widgets'] ?? array())) as $w) {
            $editable[pg_ltd_widget_new_look((string)$w['kind']) ? 'new_look' : 'widgets'][] = pg_ltd_widget_target_label($w);
        }
        foreach ((array)($s['stays'] ?? array()) as $r) $code[$r['type'] . "\n" . $r['name']] = $r;
        foreach ((array)($s['designer_php'] ?? array()) as $name) $code["designer_php\n" . $name] = array('type' => 'designer_php', 'name' => (string)$name);
        $layouts += (int)($s['custom_layouts'] ?? 0);
        foreach ((array)($s['types'] ?? array()) as $t) {
            $types[] = $t;
            // A layout file that drops nothing is not one with pieces that
            // have no element: its page has a row of its own.
            if (!empty($t['file'])) --$layouts;
            if (($t['state'] ?? '') !== 'held') continue;
            foreach ((array)$t['held'] as $c) $held[(string)$c][] = (string)$t['page_name'];
        }
    };
    if (($p['kind'] ?? '') === 'set') {
        if ($p['skip'] === 'empty') {
            $out['skipped'][] = array('label' => (string)$p['name'], 'reason' => lang('No style of this set can be moved.'));
        } elseif ($p['skip'] === 'no_pages') {
            $out['skipped'][] = array('label' => (string)$p['name'], 'reason' => lang('No page uses a style of this set any more.'));
            return $out;
        }
        foreach ((array)$p['styles'] as $s) $add($s);
    } else {
        $add($p);
    }

    $type_names = pg_ltd_type_names($types);
    $editable['types'] = $type_names['convert'];
    $labels = array('content' => lang('Page content'), 'common' => lang('Common regions'),
                    'designer' => lang('Designer regions'), 'widgets' => lang('Menus and widgets'),
                    'new_look' => lang('New look'), 'types' => lang('Page types'));
    foreach ($editable as $key => $names) {
        $names = array_values(array_unique($names));
        if ($names) $out['editable'][] = array('key' => $key, 'label' => $labels[$key], 'names' => $names)
            + ($key === 'new_look' ? array('reason' => lang('They look different after the move: check them.')) : array());
    }
    $out['common'] = !empty($editable['common']);

    $kinds = array(
        'dynamic'       => array(lang('Dynamic regions'), lang('PHP code: it stays code and runs on the site as written.')),
        'system'        => array(lang('System regions'), lang('The page type draws it: it stays as on the site.')),
        'mobile_switch' => array(lang('Mobile switches'), lang('Drawn as on the site; it has no design element.')),
        'pdf'           => array(lang('PDF regions'), lang('Drawn as on the site; it has no design element.')),
        'designer_php'  => array(lang('Designer regions with PHP'), lang('Its PHP blocks stay code as Custom PHP elements.')),
    );
    // One row a kind: its regions share the reason.
    $by_kind = array();
    foreach ($code as $r) {
        if (!isset($by_kind[$r['type']])) $by_kind[$r['type']] = array('count' => 0, 'names' => array());
        ++$by_kind[$r['type']]['count'];
        if ($r['name'] !== '' && !in_array($r['name'], $by_kind[$r['type']]['names'], true)) $by_kind[$r['type']]['names'][] = $r['name'];
    }
    foreach ($kinds as $type => $kind) {
        if (!isset($by_kind[$type])) continue;
        $out['code'][] = array('label' => $kind[0], 'count' => $by_kind[$type]['count'], 'names' => $by_kind[$type]['names'], 'reason' => $kind[1]);
    }
    if ($type_names['look']) {
        $out['code'][] = array('label' => lang('Page types'), 'count' => count($type_names['look']), 'names' => $type_names['look'],
                               'reason' => lang('Its widget would change how the page looks: these pages stay System regions.'));
    }
    $out['by_hand'] = ($type_names['look'] || $held || $layouts > 0);
    if ($layouts > 0) {
        $out['code'][] = array('label' => lang('Pages with a custom layout'), 'count' => $layouts, 'names' => array(),
                               'reason' => lang('Its layout has pieces that have no design element.'));
    }
    foreach ($held as $c => $names) {
        $names = array_values(array_unique($names));
        $out['code'][] = array('label' => pg_layout_held_label($c), 'count' => count($names), 'names' => $names,
                               'reason' => lang('The page type\'s widget has no setting for it: these pages stay System regions.'));
    }
    return $out;
}

/**
 * The three groups of pg_ltd_plan_groups() as list rows under their labels:
 * a row a kind or a thing, five names on the row and the rest behind
 * "Show all N".
 *
 * @param array $groups  pg_ltd_plan_groups()
 * @return string
 */
function pg_ltd_plan_groups_html($groups)
{
    $row = function ($tone, $icon, $title, $count, $text) {
        return '<div class="pg-list-row"><span class="pg-icon-tile ' . $tone . '" aria-hidden="true"><span class="bi ' . $icon . '"></span></span>'
            . '<div class="pg-list-row-main"><div class="pg-list-row-head"><span class="pg-list-row-title">' . h($title)
            . ($count !== '' ? '<span class="pg-count">' . h($count) . '</span>' : '') . '</span></div>' . $text . '</div></div>';
    };
    $names = function ($names) {
        if (count($names) <= 5) return '<div class="pg-list-row-text">' . h(implode(', ', $names)) . '</div>';
        return '<div class="pg-list-row-text">' . h(implode(', ', array_slice($names, 0, 5))) . ' …</div>'
            . '<details class="pg-list-row-text"><summary>' . h(lang(array('string' => 'Show all {var:1}', 'vars' => array(pg_format_number(count($names), 0))))) . '</summary>'
            . h(implode(', ', $names)) . '</details>';
    };
    $label = function ($text, $n) {
        return '<div class="pg-group-label">' . h($text) . ' <span class="pg-group-label-count">' . h(pg_format_number($n, 0)) . '</span></div>';
    };
    $icons = array('content' => 'bi-file-earmark-richtext', 'common' => 'bi-layers', 'designer' => 'bi-bounding-box', 'widgets' => 'bi-grid-1x2', 'new_look' => 'bi-palette', 'types' => 'bi-window-stack');

    $out = '';
    if ($groups['editable']) {
        $total = 0;
        $rows = '';
        foreach ($groups['editable'] as $r) {
            $total += count($r['names']);
            $rows .= $row(isset($r['reason']) ? 'pg-tone-amber' : 'pg-tone-teal', $icons[$r['key']], $r['label'], pg_format_number(count($r['names']), 0),
                (isset($r['reason']) ? '<div class="pg-list-row-text">' . h($r['reason']) . '</div>' : '') . $names($r['names']));
        }
        $out .= $label(lang('Becomes editable'), $total) . '<div class="ltd-plan-rows">' . $rows . '</div>';
    }
    if ($groups['code']) {
        $rows = '';
        $total = 0;
        foreach ($groups['code'] as $r) {
            $total += (int)$r['count'];
            $rows .= $row('pg-tone-amber', 'bi-code-slash', $r['label'], pg_format_number((int)$r['count'], 0),
                '<div class="pg-list-row-text">' . h($r['reason']) . '</div>' . ($r['names'] ? $names($r['names']) : ''));
        }
        $out .= $label(lang('Stays code, drawn as on the site'), $total) . '<div class="ltd-plan-rows">' . $rows . '</div>';
        if (!empty($groups['by_hand'])) {
            $out .= '<p class="pg-field-help"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>'
                . h(lang('To convert a page type by hand, open the page in the Page Design Studio, select its System region and press "Convert to design elements". You see the page before you save it.')) . '</p>';
        }
    }
    if ($groups['skipped']) {
        $rows = '';
        foreach ($groups['skipped'] as $r) {
            $rows .= $row('pg-tone-gray', 'bi-skip-forward', $r['label'], '', '<div class="pg-list-row-text">' . h($r['reason']) . '</div>');
        }
        $out .= $label(lang('Skipped'), count($groups['skipped'])) . '<div class="ltd-plan-rows">' . $rows . '</div>';
    }
    return $out;
}

/**
 * The widget kinds whose starter layout the run's types step needs: the
 * kinds of the pages the dry run will convert ('convert' type targets) in
 * the styles and sets it does not skip. The move screen builds these
 * starters in the browser at Convert (StyleDesigner.starterTree()).
 *
 * Pure: no query.
 *
 * @param array $plan  pg_ltd_plan() entries
 * @return array  kinds, sorted, each once
 */
function pg_ltd_plan_type_kinds($plan)
{
    $kinds = array();
    foreach ((array)$plan as $p) {
        if ((string)($p['skip'] ?? '') !== '') continue;
        $styles = (($p['kind'] ?? '') === 'set') ? (array)($p['styles'] ?? array()) : array($p);
        foreach ($styles as $s) {
            if ((string)($s['skip'] ?? '') !== '') continue;
            foreach ((array)($s['types'] ?? array()) as $t) {
                $kind = (string)($t['kind'] ?? '');
                if (($t['state'] ?? '') === 'convert' && $kind !== '') $kinds[$kind] = true;
            }
        }
    }
    $kinds = array_keys($kinds);
    sort($kinds);
    return $kinds;
}

/**
 * The page's own System region (pg_ltd_tree_has_own_system()) replaced by
 * $node, the first one only; a shared component is not entered.
 *
 * Pure: no query.
 *
 * @param array $tree
 * @param array $node  the shared_ref of the page type's widget
 * @param int   &$count  1 when it was replaced
 * @return array
 */
function pg_ltd_type_splice($tree, $node, &$count)
{
    if (!is_array($tree) || $count > 0 || (string)($tree['type'] ?? '') === 'shared_ref') return $tree;
    if (!isset($tree['children']) || !is_array($tree['children'])) return $tree;
    foreach ($tree['children'] as $i => $child) {
        if ($count > 0) break;
        if (is_array($child) && (string)($child['type'] ?? '') === 'region'
            && (string)($child['props']['regionType'] ?? '') === 'system'
            && (string)($child['props']['regionName'] ?? '') === '') {
            if (!empty($child['_id'])) $node['_id'] = $child['_id'];
            $tree['children'][$i] = $node;
            $count = 1;
            break;
        }
        $tree['children'][$i] = pg_ltd_type_splice($child, $node, $count);
    }
    return $tree;
}

/**
 * The tree with the fixed comments block right after the page's own System
 * region (pg_ltd_tree_has_own_system()), the first one only: what then takes
 * the region's place (pg_ltd_type_splice()) is followed by the comments, as
 * the classic region printed them at its end.
 *
 * Pure: no query.
 *
 * @param array $tree
 * @param bool  &$done  true once it was put in
 * @return array
 */
function pg_ltd_type_comments($tree, &$done)
{
    if ($done || !is_array($tree) || (string)($tree['type'] ?? '') === 'shared_ref' || !is_array($tree['children'] ?? null)) return $tree;
    foreach ($tree['children'] as $i => $child) {
        if (is_array($child) && (string)($child['type'] ?? '') === 'region' && pg_ltd_tree_has_own_system($child)) {
            array_splice($tree['children'], $i + 1, 0, array(pg_di_mk('region', array('regionType' => 'comments_block', 'regionName' => ''))));
            $done = true;
            return $tree;
        }
        $tree['children'][$i] = pg_ltd_type_comments($child, $done);
        if ($done) return $tree;
    }
    return $tree;
}

/**
 * Whether a converted page needs the fixed comments block after its widget:
 * its comments are on, and neither the page nor a component it places shows
 * them. The classic System region printed them at its end; the widget in
 * its place does not.
 *
 * Pure: no query.
 *
 * @param bool  $on     the page's comments setting
 * @param array $shown  pg_comments_page_census_facts() of the page with its
 *                      widget
 * @return bool
 */
function pg_ltd_type_needs_comments($on, $shown)
{
    return $on && empty($shown['widgets']) && empty($shown['blocks']);
}

