<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether a classic menu is drawn on any page, and the shared components
 * whose links a visitor sees in its place.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/region_right_status.php');

// How many pages are looked at before all of them are.
const PG_MENU_USE_FIRST = 20;

/**
 * A menu's name as two spellings of it are compared: letter case and the
 * marks of the letters left out, as the database's collation does. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_menu_use_fold($name)
{
    $name = mb_strtolower(str_replace(array('İ', 'I', 'ı'), 'i', trim((string) $name)), 'UTF-8');

    return strtr($name, array('ç' => 'c', 'ğ' => 'g', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u', 'é' => 'e', 'è' => 'e', 'ä' => 'a', 'ß' => 'ss'));
}

/**
 * What a layout, a region or a component places: the menus it names, by a
 * tag, a menu region, a Menu widget's own settings or a placement of one, and
 * the regions and components that may name more (pg_region_right_places()).
 * Pure.
 *
 * @param string $text   code, or a stored tree
 * @param string $config a system widget's settings (JSON)
 * @return array menu (folded name => true), cregion (lower-case name => true),
 *               shared (id => true)
 */
function pg_menu_use_places($text, $config = '')
{
    $text = (string) $text;
    $places = pg_region_right_places($text);
    $names = array();

    if (preg_match_all('/<menu(?:_sequence)?>([^<]+)<\\\\?\/menu/i', $text, $matches)) {
        foreach ($matches[1] as $name) {
            $names[] = html_entity_decode($name, ENT_QUOTES, 'UTF-8');
        }
    }

    $widget = json_decode((string) $config, true);

    if (is_array($widget) && in_array($widget['regionType'] ?? '', array('menu_region', 'menu_sequence_region'), true)) {
        $names[] = $widget['menu_name'] ?? '';
    }

    $tree = (strncmp(ltrim($text), '{', 1) === 0) ? json_decode($text, true) : null;
    $nodes = is_array($tree) ? array($tree) : array();

    while ($nodes) {
        $node = array_pop($nodes);
        $props = is_array($node['props'] ?? null) ? $node['props'] : array();

        if ((($node['type'] ?? '') === 'region') && in_array($props['regionType'] ?? '', array('menu', 'menu_sequence'), true)) {
            $names[] = $props['regionName'] ?? '';
        } elseif (is_array($props['placement'] ?? null)) {
            $names[] = $props['placement']['menu_name'] ?? '';
        }

        foreach ((array) ($node['children'] ?? array()) as $child) {
            if (is_array($child)) {
                $nodes[] = $child;
            }
        }
    }

    $menus = array();

    foreach ($names as $name) {
        if (is_scalar($name) && (pg_menu_use_fold($name) !== '')) {
            $menus[pg_menu_use_fold($name)] = true;
        }
    }

    return array('menu' => $menus, 'cregion' => $places['cregion'], 'shared' => $places['shared']);
}

/**
 * The menus each region and component draws, by itself or through those it
 * places, at any depth. Pure.
 *
 * @param array $regions lower-case region name => pg_menu_use_places()
 * @param array $shared  component id => the same
 * @return array array('cregion' => name => menus, 'shared' => id => menus)
 */
function pg_menu_use_spread(array $regions, array $shared)
{
    $places = array('cregion' => $regions, 'shared' => $shared);
    $found = array('cregion' => array(), 'shared' => array());

    do {
        $before = $found;

        foreach ($places as $kind => $holders) {
            foreach ($holders as $key => $holder) {
                $menus = pg_menu_use_of($holder, $found);

                if ($menus) {
                    ksort($menus);
                    $found[$kind][$key] = $menus;
                }
            }
        }
    } while ($found != $before);

    return $found;
}

/**
 * The menus a layout draws. Pure.
 *
 * @param array $places  pg_menu_use_places()
 * @param array $holders pg_menu_use_spread()
 * @return array folded name => true
 */
function pg_menu_use_of(array $places, array $holders)
{
    $menus = $places['menu'];

    foreach (array('cregion', 'shared') as $kind) {
        foreach (array_intersect_key($holders[$kind], $places[$kind]) as $more) {
            $menus += $more;
        }
    }

    return $menus;
}

/**
 * The condition that a page's own code holds a text of the software's own,
 * compared as bytes: a tenth of what a LIKE in the column's collation costs.
 * Pure.
 *
 * @param string $text plain ASCII, without a quote or a backslash
 * @return string
 */
function pg_menu_use_bytes_sql($text)
{
    return "(LOCATE(BINARY '" . $text . "', page.page_tree_code) > 0)";
}

/**
 * The condition that a page's own code draws a menu. The tags the editor
 * writes are searched as bytes, faster than by the column's collation; a name
 * by the collation, as the menu is looked up when the page is drawn. Pure but
 * for the escaping.
 *
 * @param string $name    the menu's name
 * @param array  $holders pg_menu_use_spread()
 * @return string
 */
function pg_menu_use_code_sql($name, array $holders)
{
    $tags = array();
    $spellings = array_unique(array((string) $name, htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8')));

    foreach ($spellings as $spelling) {
        $tags[] = "page.page_tree_code LIKE '%>" . e(escape_like($spelling)) . "</menu%'";
    }

    $parts = array("((" . pg_menu_use_bytes_sql('<menu') . " OR " . pg_menu_use_bytes_sql('<MENU') . ") AND (" . implode(' OR ', $tags) . "))");
    $fold = pg_menu_use_fold($name);

    foreach ($holders['shared'] as $id => $menus) {
        if (isset($menus[$fold])) {
            $parts[] = pg_menu_use_bytes_sql('<!--pg-shared-ref:' . (int) $id . '-->');
        }
    }

    $tags = array();

    foreach ($holders['cregion'] as $region => $menus) {
        if (isset($menus[$fold])) {
            $tags[] = "page.page_tree_code LIKE '%<cregion>" . e(escape_like(htmlspecialchars((string) $region, ENT_QUOTES, 'UTF-8'))) . "</cregion>%'";
        }
    }

    if ($tags) {
        $parts[] = "(" . pg_menu_use_bytes_sql('<cregion>') . " AND (" . implode(' OR ', $tags) . "))";
    }

    return '(' . implode(' OR ', $parts) . ')';
}

/**
 * Which menus are drawn: a menu is placed by its name, in the code of a page
 * outside the Recycle Bin, of the design a page without code of its own is
 * drawn with, or of a region, component or pop-up one of those shows. Said
 * for all the menus asked at once, with a fixed number of queries; what is
 * found early is not searched for again. A site with none of them left to
 * find reads no page.
 *
 * @param array $menus menu id => name
 * @return array menu id => bool
 */
function pg_menu_use(array $menus)
{
    $left = array();

    foreach ($menus as $id => $name) {
        if (pg_menu_use_fold($name) !== '') {
            $left[(int) $id] = (string) $name;
        }
    }

    $asked = $left;

    if ($left) {
        pg_menu_use_find($left);
    }

    $out = array();

    foreach (array_keys($menus) as $id) {
        $out[$id] = isset($asked[(int) $id]) && !isset($left[(int) $id]);
    }

    return $out;
}

/**
 * Takes the drawn menus out of a list, the cheap places first.
 *
 * @param array $left menu id => name, by reference: the undrawn ones stay
 * @return void
 */
function pg_menu_use_find(array &$left)
{
    $drop = function (array $drawn) use (&$left) {
        foreach ($left as $id => $name) {
            if (isset($drawn[pg_menu_use_fold($name)])) {
                unset($left[$id]);
            }
        }
    };

    $regions = array();
    $region_names = array();

    foreach ((array) db_items("SELECT cregion_id, cregion_name, cregion_content FROM cregion
        WHERE (cregion_content LIKE '%<menu%') OR (cregion_content LIKE '%<cregion>%') OR (cregion_content LIKE '%<!--pg-shared-ref:%')") as $row) {
        $regions[mb_strtolower((string) $row['cregion_name'], 'UTF-8')] = pg_menu_use_places($row['cregion_content']);
    }

    $shared = array();
    $widgets = false;

    foreach ((array) db_items("SELECT id, category, tree_json, system_region_config FROM shared_components
        WHERE (system_region_config LIKE '%\"menu_name\"%') OR (category LIKE 'common\\_region:%') OR (tree_json LIKE '%<menu%') OR (tree_json LIKE '%\"regionName\"%')
        OR (tree_json LIKE '%<cregion>%') OR (tree_json LIKE '%\"sharedId\"%')") as $row) {
        $shared[(int) $row['id']] = pg_menu_use_places($row['tree_json'], $row['system_region_config']);
        $widgets = $widgets || (strpos((string) $row['system_region_config'], '"menu_') !== false);

        // A component made from a common region is drawn by that region's tag.
        if (preg_match('/^common_region:(\d+)$/', (string) $row['category'], $match)) {
            $region_names[(int) $match[1]][] = (int) $row['id'];
        }
    }

    if ($region_names) {
        foreach ((array) db_items("SELECT cregion_id, cregion_name FROM cregion WHERE cregion_id IN (" . implode(',', array_keys($region_names)) . ")") as $row) {
            $key = mb_strtolower((string) $row['cregion_name'], 'UTF-8');
            $regions[$key] = $regions[$key] ?? pg_menu_use_places('');
            $regions[$key]['shared'] += array_fill_keys($region_names[(int) $row['cregion_id']], true);
        }
    }

    $holders = pg_menu_use_spread($regions, $shared);

    foreach (array_intersect_key($holders['shared'], array_flip(_pg_tpl_pop_up_component_ids())) as $drawn) {
        $drop($drawn);
    }

    // What a dynamic region prints is known only as it runs: a tag written in
    // its code counts.
    if ($left) {
        foreach ((array) db_values("SELECT dregion_code FROM dregion WHERE dregion_code LIKE '%<menu%'") as $code) {
            $drop(pg_menu_use_of(pg_menu_use_places($code), $holders));
        }
    }

    $binned = pg_designer_not_binned_sql('page.page_folder');

    if ($left) {
        foreach ((array) db_values("SELECT pregion.pregion_content FROM pregion JOIN page ON page.page_id = pregion.pregion_page
            WHERE (pregion.pregion_content LIKE '%<menu%')" . $binned) as $content) {
            $drop(pg_menu_use_places($content)['menu']);
        }
    }

    // A page is drawn with its own code, else with its design. One pass tells
    // both, over the newest pages first: a menu of the site's header is on
    // any of them.
    $styles = $left ? pg_menu_use_styles($left, $holders) : array();
    $folders = array();

    if ($styles) {
        foreach ((array) db_items("SELECT folder_id, folder_parent, folder_style, mobile_style_id FROM folder") as $row) {
            $folders[(int) $row['folder_id']] = $row;
        }
    }

    $own_code = pg_multi_page_design_ready();

    foreach (array(" ORDER BY page.page_id DESC LIMIT " . PG_MENU_USE_FIRST, '') as $limit) {
        if (!$left) {
            return;
        }

        $marks = '';

        foreach ($own_code ? $left : array() as $id => $name) {
            $marks .= ", MAX(" . pg_menu_use_code_sql($name, $holders) . ") AS m" . $id;
        }

        $groups = (array) db_items("SELECT page.page_folder, page.page_style, page.mobile_style_id, page.bare" . $marks . "
            FROM (SELECT page.page_folder, page.page_style, page.mobile_style_id, " . ($own_code
                ? "page.page_tree_code, (COALESCE(LENGTH(page.page_tree_code), 0) = 0)" : '1') . " AS bare
                FROM page WHERE (1 = 1)" . $binned . $limit . ") AS page
            GROUP BY page.page_folder, page.page_style, page.mobile_style_id, page.bare");

        foreach ($groups as $group) {
            if ($group['bare']) {
                foreach (array('page_style' => 'folder_style', 'mobile_style_id' => 'mobile_style_id') as $own => $inherited) {
                    $drop($styles[(int) $group[$own] ?: pg_region_right_folder_style($folders, $group['page_folder'], $inherited)] ?? array());
                }
            }

            foreach (array_keys($left) as $id) {
                if (!empty($group['m' . $id])) {
                    unset($left[$id]);
                }
            }
        }
    }

    // A placement of a Menu widget may name another menu; the page's tree
    // tells it in words, its code does not.
    if ($left && $widgets && pg_multi_page_design_ready()) {
        foreach ((array) db_values("SELECT page.page_tree_json FROM page
            WHERE (page.page_tree_code LIKE '%<!--pg-placement:%') AND (page.page_tree_json LIKE '%\"menu_name\"%')" . $binned) as $tree) {
            $drop(pg_menu_use_places($tree)['menu']);
        }
    }

    // A page's layout file, written by hand.
    if ($left && defined('LAYOUT_DIRECTORY_PATH')) {
        foreach ((array) db_values("SELECT page.page_id FROM page WHERE (page.layout_type = 'custom')" . $binned) as $page_id) {
            $file = LAYOUT_DIRECTORY_PATH . '/' . (int) $page_id . '.php';
            $drop(is_file($file) ? pg_menu_use_places((string) file_get_contents($file))['menu'] : array());
        }
    }
}

/**
 * The menus each design draws, of those asked.
 *
 * @param array $left    menu id => name
 * @param array $holders pg_menu_use_spread()
 * @return array style id => (folded name => true)
 */
function pg_menu_use_styles(array $left, array $holders)
{
    $wanted = array_fill_keys(array_map('pg_menu_use_fold', $left), true);
    $styles = array();

    foreach ((array) db_items("SELECT style_id, style_code FROM style
        WHERE (style_code LIKE '%<menu%') OR (style_code LIKE '%<cregion>%') OR (style_code LIKE '%<!--pg-shared-ref:%')") as $row) {
        $drawn = array_intersect_key(pg_menu_use_of(pg_menu_use_places($row['style_code']), $holders), $wanted);

        if ($drawn) {
            $styles[(int) $row['style_id']] = $drawn;
        }
    }

    return $styles;
}

/**
 * The words of a tree's links, one entry a link: a link or a button, whatever
 * stands inside a link element, and the links written in a text. Pure.
 *
 * @param mixed $tree a decoded tree
 * @return string[]
 */
function pg_menu_use_link_texts($tree)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tree_search.php');

    $texts = array();
    $nodes = is_array($tree) ? array(array($tree, false)) : array();

    while ($nodes) {
        list($node, $inside) = array_pop($nodes);
        $props = is_array($node['props'] ?? null) ? $node['props'] : array();
        $type = (string) ($node['type'] ?? '');
        $inside = $inside || (($type === 'content') && (($props['contentType'] ?? '') === 'link'))
            || (($type === 'component') && (($props['componentType'] ?? '') === 'btn'))
            || (($type === 'semantic') && (strtolower((string) ($props['tag'] ?? '')) === 'a'));

        foreach (pg_tree_search_node_formats($type, $props) as $field => $format) {
            $value = (string) (pg_tr_field_get($props, $field) ?? '');

            if ($inside && ($field === 'text')) {
                $texts[] = trim(implode(' ', pg_tree_search_runs($value, $format)));
            } elseif (($format === 'inline') && preg_match_all('/<a\b[^>]*>(.*?)<\/a>/is', $value, $matches)) {
                foreach ($matches[1] as $words) {
                    $texts[] = trim(html_entity_decode(strip_tags($words), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
            }
        }

        foreach (array_reverse((array) ($node['children'] ?? array())) as $child) {
            if (is_array($child)) {
                $nodes[] = array($child, $inside);
            }
        }
    }

    return array_values(array_filter($texts, 'strlen'));
}

/**
 * The shared components on pages outside the Recycle Bin that hold one of the
 * words as a link's text, or, asked without a word, those with several links
 * (a header, a footer); the ones on the most pages first. A component placed
 * in another is on the pages of that one.
 *
 * @param string[] $words
 * @param int      $max
 * @return array[] id, name, pages, words (the link texts that matched)
 */
function pg_menu_use_link_components(array $words, $max)
{
    $words = array_values(array_unique(array_filter(array_map('pg_menu_use_fold', $words), 'strlen')));
    $found = array();
    $placed = array();
    $after = 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tree_search.php');

    do {
        $rows = (array) db_items("SELECT id, name, tree_json FROM shared_components
            WHERE (id > '" . $after . "') AND ((system_region_config IS NULL) OR (system_region_config = '')) ORDER BY id LIMIT 20");

        foreach ($rows as $row) {
            $after = (int) $row['id'];
            $tree = json_decode((string) $row['tree_json'], true);

            foreach (pg_tree_search_shared_ids($tree) as $id) {
                $placed[$id][] = $after;
            }

            $links = pg_menu_use_link_texts($tree);
            $held = array_values(array_unique(array_filter($links, function ($text) use ($words) {
                foreach ($words as $word) {
                    if (strpos(pg_menu_use_fold($text), $word) !== false) {
                        return true;
                    }
                }

                return false;
            })));

            if ($words ? $held : (count($links) > 1)) {
                $found[$after] = array('id' => $after, 'name' => (string) $row['name'], 'pages' => 0, 'words' => array_slice($held, 0, 3));
            }
        }
    } while (count($rows) === 20);

    foreach ($found as $id => $component) {
        $ids = array($id => $id);
        $queue = array($id);

        while ($queue) {
            foreach ($placed[array_pop($queue)] ?? array() as $holder) {
                if (!isset($ids[$holder])) {
                    $ids[$holder] = $holder;
                    $queue[] = $holder;
                }
            }
        }

        $found[$id]['held_by'] = array_values($ids);
    }

    return pg_menu_use_page_counts($found, (int) $max);
}

/**
 * Counts the pages of pg_menu_use_link_components(), all in one query, and
 * leaves out the components on none.
 *
 * @param array $found id => component with held_by, the ids that place it
 * @param int   $max
 * @return array[]
 */
function pg_menu_use_page_counts(array $found, $max)
{
    $sums = array();

    foreach (pg_multi_page_design_ready() ? $found : array() as $id => $component) {
        $marks = array();

        foreach ($component['held_by'] as $holder) {
            $marks[] = pg_menu_use_bytes_sql('<!--pg-shared-ref:' . (int) $holder . '-->');
        }

        $sums[] = "SUM(" . implode(' OR ', $marks) . ") AS c" . (int) $id;
    }

    $counts = $sums ? (array) db_item("SELECT " . implode(', ', $sums) . " FROM page
        WHERE (page.page_tree_code <> '')" . pg_designer_not_binned_sql('page.page_folder')) : array();

    foreach ($found as $id => $component) {
        unset($found[$id]['held_by']);
        $found[$id]['pages'] = (int) ($counts['c' . $id] ?? 0);

        if ($found[$id]['pages'] === 0) {
            unset($found[$id]);
        }
    }

    usort($found, function ($a, $b) {
        return ($b['pages'] <=> $a['pages']) ?: ($a['id'] <=> $b['id']);
    });

    return array_slice($found, 0, $max);
}
