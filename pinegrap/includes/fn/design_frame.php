<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The frame a new page of a design starts with: the shared components more
 * than half of the design's pages carry, standing before and after an empty
 * main element as they do on those pages.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php. Read by the design chooser (the choice under the
// design), the editor's start action, the API's page create, the Workspace
// assistant's new form and the page an import writes. It only
// reads: no page a site holds is changed.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The shared components one page tree places at its top level, each once, and
 * the side of the main content it stands on. Pure.
 *
 * The main content is the page's main element; without one, its first top
 * part that is not a shared component. A page that holds nothing but shared
 * components says nothing about the side ('').
 *
 * @param array|null $tree a page tree
 * @return array shared id => array(side: 'before' | 'after' | '', at: place, node)
 */
function pg_design_frame_parts($tree)
{
    $parts = array();
    if (!is_array($tree) || !isset($tree['type']) || $tree['type'] !== 'root') return $parts;
    $children = (isset($tree['children']) && is_array($tree['children'])) ? array_values($tree['children']) : array();
    $main = -1;
    $first = -1;
    foreach ($children as $i => $node) {
        if (!is_array($node) || !isset($node['type']) || $node['type'] === 'shared_ref') continue;
        if ($first === -1) $first = $i;
        if ($node['type'] === 'semantic' && isset($node['props']['tag']) && $node['props']['tag'] === 'main') {
            $main = $i;
            break;
        }
    }
    if ($main === -1) $main = $first;
    foreach ($children as $i => $node) {
        if (!is_array($node) || !isset($node['type']) || $node['type'] !== 'shared_ref') continue;
        $id = isset($node['props']['sharedId']) ? (int)$node['props']['sharedId'] : 0;
        if ($id <= 0 || isset($parts[$id])) continue;
        $parts[$id] = array('side' => $main === -1 ? '' : ($i < $main ? 'before' : 'after'), 'at' => $i, 'node' => $node);
    }
    return $parts;
}

/**
 * The value most of $values have, the first met on a tie; '' for none. Pure.
 *
 * @param array $values strings
 * @return string
 */
function _pg_design_frame_most($values)
{
    $count = array();
    foreach ($values as $value) {
        $key = 'v' . $value;
        $count[$key] = isset($count[$key]) ? $count[$key] + 1 : 1;
    }
    $best = '';
    $most = 0;
    foreach ($count as $key => $n) {
        if ($n > $most) {
            $most = $n;
            $best = substr($key, 1);
        }
    }
    return $best;
}

/**
 * A design's frame from its page trees. Pure.
 *
 * A component counts when more than half of all the pages place it at their
 * top level. It stands on the side most of those pages have it, in the order
 * of its average place there, with the props most of them place it with (the
 * variant, its own fields). The root takes the CSS class more than half of
 * the pages have.
 *
 * @param array $trees  the trees of the pages that place a shared component
 * @param int   $pages  how many pages the design has, those without included
 * @param array $names  shared id => name of the components that may count
 * @return array array(props, before, after, names) as pg_feature_pages_frame()
 *               gives it, and the names in page order
 */
function pg_design_frame_of($trees, $pages, $names)
{
    $frame = array('props' => array(), 'before' => array(), 'after' => array(), 'names' => array());
    $pages = max((int)$pages, count($trees));
    $met = array();
    $classes = array();
    foreach ($trees as $tree) {
        foreach (pg_design_frame_parts($tree) as $id => $part) {
            if (isset($names[$id])) $met[$id][] = $part;
        }
        if (isset($tree['props']['cssClass']) && is_string($tree['props']['cssClass']) && trim($tree['props']['cssClass']) !== '') {
            $classes[] = trim($tree['props']['cssClass']);
        }
    }

    $sides = array('before' => array(), 'after' => array());
    foreach ($met as $id => $parts) {
        if (count($parts) * 2 <= $pages) continue;
        $votes = array();
        $props = array();
        foreach ($parts as $part) {
            if ($part['side'] !== '') $votes[] = $part['side'];
            $own = (isset($part['node']['props']) && is_array($part['node']['props'])) ? $part['node']['props'] : array();
            // What belongs to that page alone: a note left on the element
            // and the sketch section it was built from.
            unset($own['_notes'], $own['_sketchId']);
            $props[] = json_encode($own);
        }
        $side = $votes ? _pg_design_frame_most($votes) : 'before';
        $sum = 0;
        $of = 0;
        foreach ($parts as $part) {
            if ($part['side'] !== '' && $part['side'] !== $side) continue;
            $sum += $part['at'];
            $of++;
        }
        $own = json_decode(_pg_design_frame_most($props), true);
        if (!is_array($own)) $own = array();
        $own['sharedId'] = (int)$id;
        $own['sharedName'] = (string)$names[$id];
        $sides[$side][] = array('at' => $of ? $sum / $of : 0, 'id' => (int)$id,
            'node' => array('type' => 'shared_ref', 'props' => $own, 'children' => array()));
    }

    foreach ($sides as $side => $list) {
        usort($list, function ($a, $b) {
            if ($a['at'] == $b['at']) return $a['id'] - $b['id'];
            return $a['at'] < $b['at'] ? -1 : 1;
        });
        foreach ($list as $one) {
            $frame[$side][] = $one['node'];
            $frame['names'][] = $one['node']['props']['sharedName'];
        }
    }

    $class = _pg_design_frame_most($classes);
    if ($class !== '' && count(array_keys($classes, $class, true)) * 2 > $pages) $frame['props']['cssClass'] = $class;
    return $frame;
}

/**
 * Whether a collection's own page holds nothing of the design: it places no
 * component that may count. Visitors never open such a page, so it is no
 * page of the design that lacks the header; counted, the first collection
 * of a small design would take the frame from every page made after it.
 * _sdFrameBare() (style_designer.src.js) is the twin. Pure.
 *
 * @param array|null $tree  the page's tree
 * @param array      $names shared id => name of the components that may count
 * @return bool
 */
function _pg_design_frame_bare($tree, $names)
{
    return !array_intersect_key(pg_design_frame_parts($tree), $names);
}

/**
 * A design's frame, read from its pages: drafts and e-mail pages count too,
 * a page in the Recycle Bin and a collection's own bare page do not. A system
 * widget is not part of a frame, and a component that no longer exists is
 * left out.
 *
 * @param int $style_id the design
 * @return array pg_design_frame_of()
 */
function pg_design_frame($style_id)
{
    $style_id = (int)$style_id;
    $none = array('props' => array(), 'before' => array(), 'after' => array(), 'names' => array());
    if ($style_id <= 0) return $none;

    $where = "page.page_style = '" . $style_id . "'" . pg_designer_not_binned_sql();
    $ids = array_map('intval', db_values("SELECT page.page_id FROM page WHERE " . $where . " ORDER BY page.page_id"));
    if (!$ids) return $none;

    $names = array();
    foreach (db_items("SELECT id, name FROM shared_components WHERE system_region_config IS NULL OR system_region_config = ''") as $row) {
        $names[(int)$row['id']] = (string)$row['name'];
    }
    if (!$names) return $none;

    // A few pages at a time, and of each tree only its top level is kept: a
    // design may hold hundreds of long pages.
    $trees = array();
    $pages = count($ids);
    $collections = pg_coll_ready()
        ? array_flip(array_map('intval', db_values("SELECT custom_form_pages.page_id FROM custom_form_pages INNER JOIN page ON page.page_id = custom_form_pages.page_id WHERE custom_form_pages.collection = 1 AND " . $where)))
        : array();
    foreach (array_chunk($ids, 20) as $some) {
        $rows = db_items(
            "SELECT page.page_id, " . pg_page_tree_sql_expr() . " AS tree_json
             FROM page
             INNER JOIN style ON style.style_id = page.page_style
             WHERE page.page_id IN (" . implode(',', $some) . ")
             ORDER BY page.page_id");
        foreach ($rows as $row) {
            $json = (string)$row['tree_json'];
            $collection = isset($collections[(int)$row['page_id']]);
            if (!$collection && strpos($json, 'shared_ref') === false) continue;
            $tree = json_decode($json, true);
            if ($collection && _pg_design_frame_bare($tree, $names)) {
                $pages--;
                continue;
            }
            if (!is_array($tree)) continue;
            foreach ((isset($tree['children']) && is_array($tree['children'])) ? $tree['children'] : array() as $i => $child) {
                if (is_array($child)) $tree['children'][$i]['children'] = array();
            }
            $trees[] = $tree;
        }
    }
    return pg_design_frame_of($trees, $pages, $names);
}

/**
 * The tree a new page starts with in a frame: its components around an empty
 * main element. Null when the frame has none: such a page starts blank. Pure.
 *
 * @param array $frame pg_design_frame()
 * @return array|null
 */
function pg_design_frame_tree($frame)
{
    if (empty($frame['before']) && empty($frame['after'])) return null;
    return pg_feature_pages_framed_tree($frame, array());
}

/**
 * The shared components a tree places anywhere, id => true. Pure.
 *
 * @param array $nodes
 * @return array
 */
function _pg_design_frame_placed($nodes)
{
    $ids = array();
    foreach ((array)$nodes as $node) {
        if (!is_array($node)) continue;
        if (isset($node['type'], $node['props']['sharedId']) && $node['type'] === 'shared_ref') $ids[(int)$node['props']['sharedId']] = true;
        if (!empty($node['children']) && is_array($node['children'])) $ids += _pg_design_frame_placed($node['children']);
    }
    return $ids;
}

/**
 * Whether a container stands anywhere in the nodes. Pure.
 *
 * @param array $nodes
 * @return bool
 */
function _pg_design_frame_contained($nodes)
{
    foreach ((array)$nodes as $node) {
        if (!is_array($node)) continue;
        if (isset($node['type']) && $node['type'] === 'container') return true;
        if (!empty($node['children']) && _pg_design_frame_contained($node['children'])) return true;
    }
    return false;
}

/**
 * A page made with content of its own, in the design's frame: the frame's
 * components before and after that content. Pure.
 *
 * Content with no main element goes into one, as on a page "Add Page" makes,
 * and into a container unless it brings its own: it would stand at the
 * screen's edge under a header that does not.
 * A component the page places already is not placed a second time. Without a
 * frame the page stays as it was made. _sdFramePut() (style_designer.src.js)
 * is the twin for a page that has its main: a rule changed in one is changed
 * in both.
 *
 * @param array $frame pg_design_frame()
 * @param array $tree  the page's tree
 * @return array
 */
function pg_design_frame_around($frame, $tree)
{
    if (empty($frame['before']) && empty($frame['after'])) return $tree;
    $children = (isset($tree['children']) && is_array($tree['children'])) ? array_values($tree['children']) : array();
    $placed = _pg_design_frame_placed($children);
    foreach (array('before', 'after') as $side) {
        $frame[$side] = array_values(array_filter($frame[$side], function ($node) use ($placed) {
            return !isset($placed[(int)$node['props']['sharedId']]);
        }));
    }
    $has_main = false;
    foreach ($children as $node) {
        if (isset($node['type'], $node['props']['tag']) && $node['type'] === 'semantic' && $node['props']['tag'] === 'main') $has_main = true;
    }
    if ($has_main) {
        $tree['children'] = array_merge($frame['before'], $children, $frame['after']);
    } else {
        if ($children && !_pg_design_frame_contained($children)) {
            $children = array(array('type' => 'container', 'props' => array('fluid' => false, 'cssClass' => 'py-5'), 'children' => $children));
        }
        $framed = pg_feature_pages_framed_tree($frame, $children);
        $tree['children'] = $framed['children'];
    }
    if (!isset($tree['props']) || !is_array($tree['props'])) $tree['props'] = array();
    if (empty($tree['props']['cssClass']) && isset($frame['props']['cssClass'])) $tree['props']['cssClass'] = $frame['props']['cssClass'];
    return $tree;
}
