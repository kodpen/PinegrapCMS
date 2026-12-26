<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site health hint of the classic System regions a visitor who is not
 * signed in sees nothing in: the region is on a page open to everybody and
 * names a page that is not (pg_region_page_shown(), page_answer.php).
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

// How many named pages the hint lists, and how many pages it names for each;
// the rest are counted.
const PG_REGION_RIGHT_NAMED = 20;
const PG_REGION_RIGHT_PAGES = 3;

/**
 * The page types a region draws for a page other than its own
 * (get_page_content.php). Pure.
 *
 * @return string[]
 */
function pg_region_right_types()
{
    return array(
        'folder view', 'photo gallery', 'custom form', 'form list view', 'form view directory', 'calendar view',
        'catalog', 'express order', 'order form', 'shopping cart', 'search results',
    );
}

/**
 * What a layout places: the pages its System regions name, the regions its
 * <cregion> tags name and the shared components it holds. Reads a page's or a
 * design's code and a component's stored tree alike. Pure.
 *
 * @param string $text
 * @return array array('system' => lower-case name => true, 'cregion' => the
 *               same, 'shared' => id => true)
 */
function pg_region_right_places($text)
{
    $text = (string) $text;
    $out = array('system' => array(), 'cregion' => array(), 'shared' => array());

    // A tree is JSON, where the closing tag's slash may be escaped.
    foreach (array('system', 'cregion') as $tag) {
        if (preg_match_all('/<' . $tag . '>([^<]+)<\\\\?\/' . $tag . '>/i', $text, $matches)) {
            foreach ($matches[1] as $name) {
                $out[$tag][mb_strtolower($name, 'UTF-8')] = true;
            }
        }
    }

    if (preg_match_all('/<!--pg-shared-ref:(\d+)-->/', $text, $matches)) {
        $out['shared'] += array_fill_keys(array_map('intval', $matches[1]), true);
    }

    $tree = (strncmp(ltrim($text), '{', 1) === 0) ? json_decode($text, true) : null;
    $nodes = is_array($tree) ? array($tree) : array();

    while ($nodes) {
        $node = array_pop($nodes);
        $props = is_array($node['props'] ?? null) ? $node['props'] : array();
        $name = is_scalar($props['regionName'] ?? null) ? mb_strtolower((string) $props['regionName'], 'UTF-8') : '';
        $type = $props['regionType'] ?? '';

        if ((($node['type'] ?? '') === 'region') && ($name !== '')) {
            if ($type === 'system') {
                $out['system'][$name] = true;
            } elseif (($type === 'common') || ($type === 'designer')) {
                $out['cregion'][$name] = true;
            }
        } elseif ((($node['type'] ?? '') === 'shared_ref') && is_scalar($props['sharedId'] ?? null) && ((int) $props['sharedId'] > 0)) {
            $out['shared'][(int) $props['sharedId']] = true;
        }

        foreach ((array) ($node['children'] ?? array()) as $child) {
            if (is_array($child)) {
                $nodes[] = $child;
            }
        }
    }

    return $out;
}

/**
 * The closed pages a layout names, by itself or through the designer regions
 * and components it places. Pure.
 *
 * @param array $places  pg_region_right_places()
 * @param array $closed  lower-case name => the closed page
 * @param array $regions lower-case designer region name => names => true
 * @param array $shared  component id => names => true
 * @return array lower-case name => true
 */
function pg_region_right_names(array $places, array $closed, array $regions, array $shared)
{
    $names = array_intersect_key($places['system'], $closed);

    foreach (array_intersect_key($regions, $places['cregion']) as $more) {
        $names += $more;
    }

    foreach (array_intersect_key($shared, $places['shared']) as $more) {
        $names += $more;
    }

    return $names;
}

/**
 * The same through holders that place each other: each holder's names, with
 * those of the holders it places, as deep as $depth. Holders without a name
 * are left out. Pure.
 *
 * @param array  $holders key => pg_region_right_places()
 * @param string $kind    'cregion' or 'shared', what the keys are
 * @param array  $closed
 * @param array  $regions the designer regions' names, for components
 * @param int    $depth
 * @return array key => names => true
 */
function pg_region_right_spread(array $holders, $kind, array $closed, array $regions, $depth)
{
    $found = array();

    do {
        $before = $found;

        foreach ($holders as $key => $places) {
            $names = pg_region_right_names($places, $closed, ($kind === 'cregion') ? $before : $regions, ($kind === 'shared') ? $before : array());

            if ($names) {
                $found[$key] = $names;
            }
        }
    } while (($found != $before) && ($depth-- > 0));

    return $found;
}

/**
 * The design a folder's pages are drawn with when they choose none: its own,
 * else the nearest above. Pure.
 *
 * @param array  $folders folder id => row
 * @param int    $id
 * @param string $column  folder_style or mobile_style_id
 * @return int
 */
function pg_region_right_folder_style(array $folders, $id, $column)
{
    $seen = array();
    $id = (int) $id;

    while (isset($folders[$id]) && !isset($seen[$id])) {
        $seen[$id] = true;

        if ((int) $folders[$id][$column] > 0) {
            return (int) $folders[$id][$column];
        }

        $id = (int) $folders[$id]['folder_parent'];
    }

    return 0;
}

/**
 * The rows of the hint: each named page with the pages it is named on, linked
 * to where the named page is edited, and one row that counts those not
 * listed. Pure.
 *
 * @param array[] $found name, pages (names), href
 * @return array[]
 */
function pg_region_right_rows(array $found)
{
    $rows = array();

    foreach (array_slice($found, 0, PG_REGION_RIGHT_NAMED) as $named) {
        $pages = implode(', ', array_slice($named['pages'], 0, PG_REGION_RIGHT_PAGES));
        $more = count($named['pages']) - PG_REGION_RIGHT_PAGES;

        $rows[] = array(
            'label' => ($more > 0)
                ? lang(array('string' => '{var:1}, in a region on {var:2} and {var:3} more', 'vars' => array($named['name'], $pages, pg_format_number($more, 0))))
                : lang(array('string' => '{var:1}, in a region on {var:2}', 'vars' => array($named['name'], $pages))),
            'state' => 'info',
            'when'  => '',
            'href'  => $named['href'],
        );
    }

    if (count($found) > count($rows)) {
        $rows[] = array(
            'label' => lang(array('string' => '{var:1} more', 'vars' => pg_format_number(count($found) - count($rows), 0))),
            'state' => 'info',
            'when'  => '',
        );
    }

    return $rows;
}

/**
 * The regions a visitor who is not signed in sees nothing in, for Site
 * health. The layouts are searched by the database, once each, and only while
 * a page of a type a region draws is closed; a layout is read here only when
 * it names a page, or places a region or component that does.
 *
 * @return array|null count (the closed pages regions name) and rows
 *                    (pg_region_right_rows()), null when there is none
 */
function pg_region_right_status()
{
    $types = implode("','", array_map('e', pg_region_right_types()));
    $closed = array();

    foreach ((array) db_items("SELECT page_id, page_name, page_folder FROM page WHERE page_type IN ('" . $types . "')") as $row) {
        if (get_access_control_type($row['page_folder']) !== 'public') {
            $closed[mb_strtolower((string) $row['page_name'], 'UTF-8')] = $row;
        }
    }

    if (!$closed) {
        return null;
    }

    // Designer regions, which may hold one another one level deep, then the
    // components.
    $holders = array();

    foreach ((array) db_items("SELECT cregion_name, cregion_content FROM cregion
        WHERE (cregion_designer_type = 'yes') AND ((cregion_content LIKE '%<system>%') OR (cregion_content LIKE '%<cregion>%'))") as $row) {
        $holders[mb_strtolower((string) $row['cregion_name'], 'UTF-8')] = pg_region_right_places($row['cregion_content']);
    }

    $regions = pg_region_right_spread($holders, 'cregion', $closed, array(), 1);
    $holders = array();

    foreach ((array) db_items("SELECT id, tree_json FROM shared_components
        WHERE ((system_region_config IS NULL) OR (system_region_config = ''))
        AND ((tree_json LIKE '%\"regionName\"%') OR (tree_json LIKE '%<system>%') OR (tree_json LIKE '%<cregion>%') OR (tree_json LIKE '%\"sharedId\"%'))") as $row) {
        $holders[(int) $row['id']] = pg_region_right_places($row['tree_json']);
    }

    $shared = pg_region_right_spread($holders, 'shared', $closed, $regions, 8);
    unset($holders);

    // The layouts that name a page or place one of those. A page's code, which
    // the editor writes, is searched as bytes: a third of the time a search by
    // the column's collation takes. A design's code may be typed by hand, its
    // tags in any letter case.
    $where = function ($column, $generated) use ($regions, $shared) {
        $text = $generated ? "CAST(" . $column . " AS BINARY)" : $column;
        $parts = array("((" . $text . " LIKE '%<system>%') AND (REPLACE(" . $column . ", '<system></system>', '') LIKE '%<system>%'))");

        // However many regions and components there are, a layout is searched
        // for their tags once.
        if ($regions) {
            $tags = array();

            foreach (array_keys($regions) as $name) {
                $tags[] = "(" . $column . " LIKE '%" . e(escape_like('<cregion>' . $name . '</cregion>')) . "%')";
            }

            $parts[] = "((" . $text . " LIKE '%<cregion>%') AND (" . implode(' OR ', $tags) . "))";
        }

        if (count($shared) === 1) {
            $parts[] = "(" . $text . " LIKE '%<!--pg-shared-ref:" . (int) key($shared) . "-->%')";
        } elseif ($shared) {
            $parts[] = "(" . $text . " LIKE '%<!--pg-shared-ref:%')";
        }

        return '(' . implode(' OR ', $parts) . ')';
    };

    $styles = array();

    foreach ((array) db_items("SELECT style_id, style_code FROM style WHERE " . $where('style_code', false)) as $row) {
        $names = pg_region_right_names(pg_region_right_places($row['style_code']), $closed, $regions, $shared);

        if ($names) {
            $styles[(int) $row['style_id']] = $names;
        }
    }

    $own_code = pg_multi_page_design_ready();
    $page_names = array();
    $after = 0;

    while ($own_code) {
        $chunk = (array) db_items("SELECT page_id, page_tree_code FROM page
            WHERE (page_id > '" . $after . "') AND " . $where('page_tree_code', true) . " ORDER BY page_id LIMIT 100");

        foreach ($chunk as $row) {
            $after = (int) $row['page_id'];
            $names = pg_region_right_names(pg_region_right_places($row['page_tree_code']), $closed, $regions, $shared);

            if ($names) {
                $page_names[$after] = $names;
            }
        }

        if (count($chunk) < 100) {
            break;
        }
    }

    if (!$styles && !$page_names) {
        return null;
    }

    $folders = array();

    foreach ((array) db_items("SELECT folder_id, folder_parent, folder_style, mobile_style_id, folder_archived FROM folder") as $row) {
        $folders[(int) $row['folder_id']] = $row;
    }

    $drawn_on = array();

    foreach ((array) db_items("SELECT page_id, page_name, page_folder, page_style, mobile_style_id, " . ($own_code ? "(COALESCE(page_tree_code, '') <> '')" : '0') . " AS own_code
        FROM page ORDER BY page_name") as $page) {
        $folder = (int) $page['page_folder'];
        $names = $page_names[(int) $page['page_id']] ?? array();

        // A page without a layout of its own is drawn with its design, the
        // folder's when it chooses none.
        if (!$page['own_code']) {
            $style = (int) $page['page_style'] ?: pg_region_right_folder_style($folders, $folder, 'folder_style');
            $names += $styles[$style] ?? array();

            if (defined('MOBILE') && MOBILE) {
                $style = (int) $page['mobile_style_id'] ?: pg_region_right_folder_style($folders, $folder, 'mobile_style_id');
                $names += $styles[$style] ?? array();
            }
        }

        if (!$names || !empty($folders[$folder]['folder_archived']) || (get_access_control_type($folder) !== 'public')) {
            continue;
        }

        foreach (array_keys($names) as $name) {
            $drawn_on[$name][] = (string) $page['page_name'];
        }
    }

    ksort($drawn_on);
    $found = array();

    foreach ($drawn_on as $name => $pages) {
        // Only the listed ones are asked for their address.
        $href = (count($found) < PG_REGION_RIGHT_NAMED) ? pg_page_edit_url_by_id((int) $closed[$name]['page_id']) : '';
        $found[] = array(
            'name'  => (string) $closed[$name]['page_name'],
            'pages' => $pages,
            'href'  => ($href === '') ? '' : OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $href,
        );
    }

    return $found ? array('count' => count($found), 'rows' => pg_region_right_rows($found)) : null;
}
