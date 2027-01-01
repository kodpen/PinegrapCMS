<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: Frontend content: menus, submitted form content, catalog search and item URLs, image ids, layout rendering.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * A page's content with its first <system>name</system> tag (any case) filled
 * with a system region's output, the name matched as text, not as a pattern.
 *
 * get_page_content() renders each <system> tag of a layout in the order the
 * tags stand, so a widget placed twice (a side column and a footer region)
 * is rendered twice, each render with its own inline editing ids. Each render
 * fills its own tag: when the first filled every tag of the name, both copies
 * carried the first render's ids and the second could not be edited (#9129).
 * Pure.
 *
 * @param string $content
 * @param string $name   the system region's page name, '' for the page's own
 * @param string $output
 * @return string
 */
function pg_system_region_fill($content, $name, $output)
{
    $filled = preg_replace('/<system>' . preg_quote((string) $name, '/') . '<\/system>/i', pg_regex_replacement($output), (string) $content, 1);

    return is_string($filled) ? $filled : (string) $content;
}

/**
 * A page's name for a link printed on the site, '' when the page is gone.
 *
 * Widgets link to pages they keep by id (the catalog detail page, a member
 * widget's sign-in or redirect page, a list's record page), and a page with
 * several such widgets asked for the same name once per widget. Each id is
 * read once per request; a page renamed meanwhile keeps its old name until
 * the next request, as pg_menu_tree() does. Not for save paths.
 *
 * @param int $page_id
 * @return string
 */
function pg_page_name_for_link($page_id)
{
    static $names = array();
    $page_id = (int)$page_id;
    if ($page_id <= 0) return '';
    if (!isset($names[$page_id])) {
        $names[$page_id] = (string)db_value("SELECT page_name FROM page WHERE page_id = '" . $page_id . "' LIMIT 1");
    }
    return $names[$page_id];
}

/**
 * The items of one menu, read once per request in two queries whatever the
 * menu's size, for get_menu_content() and get_menu_sequence() to walk in
 * memory: a page that prints a menu runs no query per level or per item.
 *
 * Items come in printing order: sort_order, then id among items that share a
 * place (a query per level left those ties to the database, which gave them
 * by id). The number of items under an item is counted across every menu, so
 * an item whose only children belong to another menu still prints as a
 * parent with an empty list, as it always has.
 *
 * @param int $menu_id
 * @return array  see pg_menu_tree_from_rows()
 */
function pg_menu_tree($menu_id)
{
    static $trees = array();

    $menu_id = (int) $menu_id;

    if (isset($trees[$menu_id])) {
        return $trees[$menu_id];
    }

    $rows = db_items(
        "SELECT
            menu_items.id,
            menu_items.parent_id,
            menu_items.name,
            menu_items.link_page_id,
            page.page_name AS link_page_name,
            page.page_folder AS link_page_folder_id,
            menu_items.link_url,
            menu_items.link_target,
            menu_items.security,
            menu_items.class
        FROM menu_items
        LEFT JOIN page ON page.page_id = menu_items.link_page_id
        WHERE menu_items.menu_id = '" . $menu_id . "'
        ORDER BY menu_items.sort_order, menu_items.id");

    $counts = array();

    if ($rows) {
        $ids = array();

        foreach ($rows as $row) {
            $ids[] = (int) $row['id'];
        }

        foreach (db_items(
            "SELECT parent_id, COUNT(*) AS children
            FROM menu_items
            WHERE parent_id IN (" . implode(',', $ids) . ")
            GROUP BY parent_id") as $row) {
            $counts[(int) $row['parent_id']] = (int) $row['children'];
        }
    }

    $trees[$menu_id] = pg_menu_tree_from_rows($rows, $counts);

    return $trees[$menu_id];
}

/**
 * A menu's rows, in printing order, grouped under their parent.
 *
 * @param array $rows    menu items with id and parent_id, in printing order
 * @param array $counts  item id => how many items sit under it (any menu)
 * @return array  children (parent id => rows, in order), counts (item id => number)
 */
function pg_menu_tree_from_rows(array $rows, array $counts)
{
    $children = array();

    foreach ($rows as $row) {
        $children[(int) $row['parent_id']][] = $row;
    }

    return array('children' => $children, 'counts' => $counts);
}

/**
 * A menu's rows in listing order: depth first from the top level, each row
 * with its depth in 'level' (1 = top). An item whose parent is not in the
 * rows is never reached, and an item met a second time (a parent loop) is
 * not listed again.
 *
 * @param array $rows  menu items with id and parent_id, siblings in order
 * @return array  the rows reached from the top, each with 'level'
 */
function pg_menu_tree_flatten(array $rows)
{
    $tree = pg_menu_tree_from_rows($rows, array());
    $children = $tree['children'];
    $list = array();
    $visited = array();

    if (empty($children[0])) {
        return $list;
    }

    // An explicit stack of (siblings, position, level) keeps a deep menu off
    // the call stack.
    $stack = array(array($children[0], 0, 1));

    while ($stack) {
        $top = count($stack) - 1;
        list($siblings, $position, $level) = $stack[$top];

        if ($position >= count($siblings)) {
            array_pop($stack);
            continue;
        }

        $stack[$top][1] = $position + 1;
        $row = $siblings[$position];
        $id = (int) $row['id'];

        if (isset($visited[$id])) {
            continue;
        }

        $visited[$id] = true;
        $row['level'] = $level;
        $list[] = $row;

        if (!empty($children[$id])) {
            $stack[] = array($children[$id], 0, $level + 1);
        }
    }

    return $list;
}

/**
 * Whether a menu item is drawn for the visitor, as pg_menu_tree() reads it.
 *
 * An item linked to a page that no longer exists is never drawn: its link
 * would lead nowhere. An item with security on, or linked to a page that is
 * offline (in the Recycle Bin or the drafts folder, $offline), is drawn only
 * when the visitor may view the page's folder ($can_view). An item linked to
 * no page (a URL, or a heading for its sub-items) is always drawn.
 *
 * @param array         $item      a menu row (link_page_id, link_page_name,
 *                                 link_page_folder_id, security)
 * @param callable|null $can_view  folder id => bool (null: every page may be viewed)
 * @param callable|null $offline   folder id => bool (null: no page is offline)
 * @return bool
 */
function pg_menu_item_shown(array $item, $can_view = null, $offline = null)
{
    $page_id = isset($item['link_page_id']) ? (int) $item['link_page_id'] : 0;
    $page = isset($item['link_page_name']) ? (string) $item['link_page_name'] : '';

    if ($page === '') {
        return $page_id <= 0;
    }

    $folder = isset($item['link_page_folder_id']) ? $item['link_page_folder_id'] : 0;

    if (empty($item['security']) && (($offline === null) || !call_user_func($offline, $folder))) {
        return true;
    }

    return ($can_view === null) || (bool) call_user_func($can_view, $folder);
}

/**
 * Why the site leaves out a menu item for its page, for the menu items
 * screen: "Page deleted" when the linked page is gone, "Page not published"
 * when it is offline (Recycle Bin, drafts), '' otherwise. The site leaves
 * out the items under it too (pg_menu_item_shown()).
 *
 * @param array    $item     link_page_id, link_page_exists (the page's id
 *                           or null), link_page_folder_id
 * @param callable $offline  folder id => bool
 * @return string  translated note or ''
 */
function pg_menu_item_link_note(array $item, $offline)
{
    if (empty($item['link_page_id'])) {
        return '';
    }

    if (empty($item['link_page_exists'])) {
        return lang('Page deleted');
    }

    return call_user_func($offline, $item['link_page_folder_id']) ? lang('Page not published') : '';
}

/**
 * Whether the pages of a folder are offline: the Recycle Bin or below it,
 * or the drafts folder.
 *
 * @param int      $folder_id
 * @param int|null $draft_folder_id  pg_page_draft_folder_id(), for a caller
 *                                   that asks for many items: on a site with
 *                                   no drafts folder each call reads it again
 * @return bool
 */
function pg_menu_page_offline($folder_id, $draft_folder_id = null)
{
    if (function_exists('pg_folder_binned') && pg_folder_binned($folder_id)) {
        return true;
    }

    if ($draft_folder_id !== null) {
        return ($draft_folder_id > 0) && ((int) $folder_id === (int) $draft_folder_id);
    }

    return function_exists('pg_page_is_draft') && pg_page_is_draft($folder_id);
}

/**
 * The rel a menu link takes: noopener for one opened in a new window, so the
 * opened page gets no handle on the window of the site.
 *
 * @param string $target  the link's target ('_blank' or empty)
 * @return string
 */
function pg_menu_link_rel($target)
{
    return ($target === '_blank') ? 'noopener' : '';
}

/**
 * The common and designer regions behind <cregion> tags, read once per
 * request: the names a call asks for that no earlier call has read are read
 * together in one query, and what was read (a region, or that there is none)
 * is kept for the request. get_page_content() asks for every name of the page
 * before each of its region passes, so a page runs one query for the regions
 * its content names and one for the regions those designer regions name,
 * instead of a query for every tag in each pass.
 *
 * A name finds the region `cregion_name = '<name>'` finds, under the column's
 * collation (case, accents and trailing spaces do not count), and of several
 * such regions the one with the lowest id, as the query per tag gave it.
 *
 * @param array $names  region names, as written between the tags
 * @return array  name => row (cregion_id, cregion_content,
 *                cregion_designer_type, cregion_name), or null when no region
 *                has that name
 */
function pg_common_regions(array $names)
{
    static $read = array();

    return pg_common_regions_read($read, $names, 'db_items');
}

/**
 * pg_common_regions() with the request's store and the query runner passed
 * in. Names already in $read are not asked again; the rest are asked for at
 * most 100 at a time.
 *
 * @param array    $read    name => row or null, filled in place
 * @param array    $names   region names
 * @param callable $fetch   runs a SELECT and returns its rows (db_items())
 * @param callable $escape  escapes a string for a quoted SQL literal (e())
 * @return array  name => row or null, for every name asked for
 */
function pg_common_regions_read(array &$read, array $names, $fetch, $escape = 'e')
{
    $wanted = array();
    $seen = array();

    foreach ($names as $name) {
        $name = (string) $name;

        if (!array_key_exists($name, $read) && !isset($seen[$name])) {
            $seen[$name] = true;
            $wanted[] = $name;
        }
    }

    foreach (array_chunk($wanted, 100) as $chunk) {
        foreach (pg_common_regions_from_rows($chunk, call_user_func($fetch, pg_common_regions_query($chunk, $escape))) as $name => $row) {
            $read[$name] = $row;
        }
    }

    $regions = array();

    foreach ($names as $name) {
        $regions[(string) $name] = $read[(string) $name];
    }

    return $regions;
}

/**
 * The query that reads the regions of a list of names. Each row also says
 * which of the names it answers (pg_matches: their positions in the list,
 * comma-separated), compared by the database the way the WHERE clause
 * compares them, so a row found under another spelling is matched to the
 * names that found it without repeating the collation in PHP.
 *
 * @param array    $names   region names (a list)
 * @param callable $escape  escapes a string for a quoted SQL literal (e())
 * @return string
 */
function pg_common_regions_query(array $names, $escape = 'e')
{
    $literals = array();
    $matches = array();

    foreach (array_values($names) as $position => $name) {
        $literal = "'" . call_user_func($escape, (string) $name) . "'";
        $literals[] = $literal;
        $matches[] = "IF(cregion_name = " . $literal . ", " . $position . ", NULL)";
    }

    return
        "SELECT
            cregion_id,
            cregion_content,
            cregion_designer_type,
            cregion_name,
            CONCAT_WS(',', " . implode(', ', $matches) . ") AS pg_matches
        FROM cregion
        WHERE cregion_name IN (" . implode(', ', $literals) . ")
        ORDER BY cregion_id";
}

/**
 * Matches the rows of pg_common_regions_query() to the names it asked for:
 * each name gets the row with the lowest id among those that answer it, or
 * null when none does.
 *
 * @param array $names  region names, in the order the query listed them
 * @param array $rows   the query's rows, with pg_matches
 * @return array  name => row (without pg_matches) or null
 */
function pg_common_regions_from_rows(array $names, array $rows)
{
    $names = array_values($names);
    $regions = array();

    foreach ($names as $name) {
        $regions[(string) $name] = null;
    }

    foreach ($rows as $row) {
        $positions = explode(',', (string) $row['pg_matches']);
        unset($row['pg_matches']);

        foreach ($positions as $position) {
            if (($position === '') || !isset($names[(int) $position])) {
                continue;
            }

            $name = (string) $names[(int) $position];

            if (($regions[$name] === null) || ((int) $row['cregion_id'] < (int) $regions[$name]['cregion_id'])) {
                $regions[$name] = $row;
            }
        }
    }

    return $regions;
}

/**
 * The error status an inline region save of the edit mode
 * (save_region_content.php with inline=true) is refused with before
 * validate_user() and validate_token_field() run: 403 when nobody is signed
 * in or the posted token is not the session's, else 0. Those two answer 200
 * (a redirect to the login screen, an error page), which the inline editor
 * took for a save. Pure.
 *
 * @param mixed $session_user_id  $_SESSION['sessionuserid']
 * @param mixed $session_token    $_SESSION['software']['token']
 * @param mixed $posted_token     $_POST['token']
 * @return int
 */
function pg_region_content_inline_refusal($session_user_id, $session_token, $posted_token)
{
    if (((string) $session_user_id === '') || !is_string($session_token) || ($session_token === '')) {
        return 403;
    }

    if (!is_string($posted_token) || !hash_equals($session_token, $posted_token)) {
        return 403;
    }

    return 0;
}

/**
 * The stored page region at a place of a page (its order and collection),
 * 0 for none: the edit mode sends a region it opened empty with no id, and
 * the inline editor keeps none after the first save, so a later save of the
 * same region updates this row instead of inserting a second one, which
 * pushed every later region of the page one place down.
 *
 * @param mixed         $page_id
 * @param mixed         $order       1 for the first region
 * @param mixed         $collection  'a' published, 'b' draft
 * @param callable|null $lookup      function ($sql, $values) returning the
 *                                   first column of the first row (tests)
 * @return int
 */
function pg_pregion_slot_id($page_id, $order, $collection, $lookup = null)
{
    if (((int) $page_id < 1) || ((int) $order < 1)) {
        return 0;
    }

    if ($lookup === null) {
        $lookup = function ($sql, $values) {
            $result = db_q($sql, $values);
            $row = $result ? mysqli_fetch_row($result) : null;

            return $row ? $row[0] : null;
        };
    }

    return (int) call_user_func($lookup,
        "SELECT pregion_id
        FROM pregion
        WHERE
            (pregion_page = ?)
            AND (pregion_order = ?)
            AND (collection = ?)
        ORDER BY pregion_id
        LIMIT 1",
        array((string) $page_id, (string) $order, (string) $collection));
}

/**
 * The shared component category that marks a component made from a common
 * region (pg_common_region_component()); the classic <cregion> tag of that
 * region draws the component from then on.
 *
 * @param int $cregion_id
 * @return string
 */
function pg_common_region_component_category($cregion_id)
{
    return 'common_region:' . (int) $cregion_id;
}

/**
 * The shared components that draw converted common regions, read once per
 * request like pg_common_regions(): one query for the ids no earlier call
 * asked about.
 *
 * @param array $cregion_ids  common region ids
 * @return array  cregion_id => shared component id, 0 for a region that is
 *                not converted
 */
function pg_common_region_components(array $cregion_ids)
{
    static $read = array();

    return pg_common_region_components_read($read, $cregion_ids, 'db_items');
}

/**
 * pg_common_region_components() with the request's store and the query
 * runner passed in. Of several components made from one region (a second
 * conversion after the first row's category was changed by hand) the one
 * with the lowest id draws it, as the conversion gives that one back.
 *
 * @param array    $read   cregion_id => component id or 0, filled in place
 * @param array    $ids    common region ids
 * @param callable $fetch  runs a SELECT and returns its rows (db_items())
 * @return array  cregion_id => component id or 0, for every id asked for
 */
function pg_common_region_components_read(array &$read, array $ids, $fetch)
{
    $wanted = array();

    foreach ($ids as $id) {
        $id = (int) $id;

        if (($id > 0) && !array_key_exists($id, $read)) {
            $wanted[$id] = "'" . pg_common_region_component_category($id) . "'";
        }
    }

    foreach (array_chunk($wanted, 100, true) as $chunk) {
        foreach (array_keys($chunk) as $id) {
            $read[$id] = 0;
        }

        $rows = call_user_func($fetch,
            "SELECT id, category
            FROM shared_components
            WHERE
                category IN (" . implode(', ', $chunk) . ")
                AND ((system_region_config IS NULL) OR (system_region_config = ''))
            ORDER BY id");

        foreach ((is_array($rows) ? $rows : array()) as $row) {
            $id = (int) substr((string) $row['category'], strlen('common_region:'));

            if (isset($read[$id]) && ($read[$id] === 0)) {
                $read[$id] = (int) $row['id'];
            }
        }
    }

    $out = array();

    foreach ($ids as $id) {
        $id = (int) $id;
        $out[$id] = isset($read[$id]) ? $read[$id] : 0;
    }

    return $out;
}

/**
 * The common regions made shared components, every one of them: the screens
 * that list or write region rows leave these out (user grants, find and
 * replace, the image editor). One query, kept for the request.
 *
 * @return int[]  cregion ids
 */
function pg_common_region_converted_ids()
{
    static $ids = null;

    if ($ids === null) {
        $rows = pg_schema_has('shared_components')
            ? db_values("SELECT category FROM shared_components
                WHERE
                    category LIKE 'common\\_region:%'
                    AND ((system_region_config IS NULL) OR (system_region_config = ''))")
            : array();
        $ids = pg_common_region_ids_from_categories(is_array($rows) ? $rows : array());
    }

    return $ids;
}

/**
 * The region ids named by shared component categories of the
 * "common_region:<id>" form; any other category is passed over.
 *
 * @param array $categories
 * @return int[]  ids, each once, in ascending order
 */
function pg_common_region_ids_from_categories(array $categories)
{
    $ids = array();

    foreach ($categories as $category) {
        if (preg_match('/^common_region:([1-9][0-9]*)$/', (string) $category, $m)) {
            $ids[(int) $m[1]] = (int) $m[1];
        }
    }

    ksort($ids);

    return array_values($ids);
}

/**
 * An SQL condition leaving the converted common regions out, '1' when there
 * are none.
 *
 * @param string $column  the cregion id column as the query names it
 * @return string
 */
function pg_common_region_not_converted_sql($column = 'cregion_id')
{
    $ids = pg_common_region_converted_ids();

    return $ids ? '(' . $column . ' NOT IN (' . implode(',', $ids) . '))' : '1';
}

/**
 * The shared components that print a page region, directly or through a
 * component they place: a page placing one still reads its page region
 * rows. Read once per request.
 *
 * @return int[]
 */
function pg_page_region_component_ids()
{
    static $ids = null;

    if ($ids !== null) {
        return $ids;
    }

    $ids = array();
    $new = array_map('intval', (array) db_values("SELECT id FROM shared_components
        WHERE tree_json LIKE '%\"regionType\":\"page\"%'"));

    // Components placing one of those, until none is added (nesting is
    // shallow; the bound only stops a loop written by hand).
    for ($round = 0; $new && $round < 10; $round++) {
        foreach ($new as $id) {
            $ids[$id] = $id;
        }
        $like = array();
        foreach ($new as $id) {
            $like[] = "tree_json LIKE '%\"sharedId\":$id,%'";
            $like[] = "tree_json LIKE '%\"sharedId\":$id}%'";
            $like[] = "tree_json LIKE '%\"sharedId\":\"$id\"%'";
        }
        $new = array_diff(array_map('intval', (array) db_values("SELECT id FROM shared_components
            WHERE " . implode(' OR ', $like))), $ids);
    }

    $ids = array_values($ids);
    sort($ids);

    return $ids;
}

/**
 * An SQL condition keeping the page regions their page still draws: a page
 * whose content moved into its designer tree saves a tree that prints no
 * <pregion> tag and places no component printing one, and its rows are no
 * longer read. A classic page has no tree of its own; a row of no page is
 * kept as it was. '1' before the column exists.
 *
 * @param string $column  the pregion page column as the query names it
 * @return string
 */
function pg_page_region_read_sql($column = 'pregion_page')
{
    if (!pg_multi_page_design_ready()) {
        return '1';
    }

    $none = "page_tree_code NOT LIKE '%<pregion>%'";
    foreach (pg_page_region_component_ids() as $id) {
        $none .= " AND page_tree_code NOT LIKE '%<!--pg-shared-ref:" . (int) $id . "-->%'";
    }

    return "($column NOT IN (SELECT page_id FROM page
                WHERE page_tree_code IS NOT NULL AND page_tree_code <> '' AND $none))";
}

/**
 * The classes a classic menu gives an item, on its <li> and its link: its
 * level, the page shown, its place, its sub-items and its own Class field.
 * The Menu widget's __menu_item_class is the same text. Pure.
 *
 * @param string|null $own           the item's Class field
 * @param bool        $top_level
 * @param bool        $current       links to the page shown
 * @param string|null $active_class  the menu's class of its current item
 * @param bool        $first         the first item drawn on its level
 * @param bool        $parent        has items under it
 * @return string
 */
function pg_menu_item_class($own, $top_level, $current, $active_class, $first, $parent)
{
    return implode(' ', array_filter(array(
        $top_level ? 'top_level' : '',
        $current ? 'current' : '',
        $current ? (string) $active_class : '',
        $first ? 'first' : '',
        $parent ? 'parent' : '',
        (string) $own,
    ), 'strlen'));
}
/**
 * The script line that starts a classic menu's effect (software.init_menu(),
 * frontend.src.js) on the list with the id software_menu_<name>; '' for a
 * menu with no effect. Pure.
 *
 * @param array $menu  name, effect, first_level_popup_position, second_level_popup_position
 * @return string
 */
function pg_menu_effect_script($menu)
{
    if ($menu['effect'] == 'Pop-up') {
        return '<script>software.init_menu({name: "' . escape_javascript($menu['name']) . '", effect: "popup", first_level_popup_position: "' . mb_strtolower((string) $menu['first_level_popup_position']) . '", second_level_popup_position: "' . mb_strtolower((string) $menu['second_level_popup_position']) . '"})</script>';
    }
    if ($menu['effect'] == 'Accordion') {
        return '<script>software.init_menu({name: "' . escape_javascript($menu['name']) . '", effect: "accordion"})</script>';
    }
    return '';
}
// Outputs dynamic menu system using values from the database.
// We don't currently support multiple menu items being set as the current menu item
// because it causes problems for the accordion menu.  The logic for the accordion menu
// assumes there is only one current menu item.  If multiple are set,
// then menu items do not collapse properly.  We should eventually spend some time and resolve this
// in order to add support for multiple current menu items.
function get_menu_content($menu_id, $parent_id = 0, $current_menu_item_id = 0, $edit_mode = false, $edit_context = array(), $menu = null)
{
    // Fetch menu row only on the first (top-level) call; pass it down to recursive calls to avoid re-querying.
    if ($menu === null) {
        $menu = db_item("SELECT name, effect, class, active_item_class FROM menus WHERE id = '" . $menu_id . "'");
    }
    $output = '';
    // if parent_id is 0 then this is the first level of the menu
    if ($parent_id == 0) {
        $class = '';
        // If there is a custom class for the menu, then add a space on the beginning for
        // separation from the software_menu class.
        if ($menu['class']) {
            $class = ' ' . $menu['class'];
        }
        $output .= '<ul id="software_menu_' . $menu['name'] . '" class="software_menu' . h($class) . '">';
        // else, this is the second level of the menu
    } else {
        $output .= '<ul>';
    }
    // This level's items, from the menu read once for the request.
    $menu_tree = pg_menu_tree($menu_id);
    $menu_items = isset($menu_tree['children'][(int) $parent_id]) ? $menu_tree['children'][(int) $parent_id] : array();
    $first_menu_item = true;
    $output_edit_from = ($edit_mode && isset($edit_context['from'])) ? urlencode($edit_context['from']) : '';
    $output_edit_send_to = ($edit_mode && isset($edit_context['send_to'])) ? urlencode($edit_context['send_to']) : '';
    // loop through all menu items in order to get content
    foreach ($menu_items as $menu_item) {
        // On a page drawn in another language the item's name is read from
        // the translation table.
        if (defined('FRONTEND_LANGUAGE')) {
            $menu_item['name'] = pg_tr_text($menu_item['name'], 'text');
        }
        // An item and its child items are shown unless its page is gone, or
        // has security on or is offline while the visitor may not view it.
        if (pg_menu_item_shown($menu_item, function ($folder_id) { return check_view_access($folder_id) == true; }, 'pg_menu_page_offline')) {
            // A sub menu exists when any item sits under this one.
            $sub_menu_exists = !empty($menu_tree['counts'][(int) $menu_item['id']]);
            $output_link_href = '';
            $output_link_target = '';
            // if this is not an accordion menu or a sub-menu does not exist and there is a link, then prepare link
            if ((($menu['effect'] != 'Accordion') || ($sub_menu_exists == false)) && (($menu_item['link_page_name'] != '') || ($menu_item['link_url'] != ''))) {
                // if there is a link page name, then prepare link to page
                // A page name may hold ?, # or % (only spaces and & are
                // replaced when a page is saved), so it is encoded as a path.
                if ($menu_item['link_page_name']) {
                    $output_link_href = OUTPUT_PATH . h(encode_url_path($menu_item['link_page_name']));
                    pg_speculation_note(array(PATH . encode_url_path($menu_item['link_page_name'])));
                    // else there is not a link page name, so prepare link to URL
                } else {
                    $link_url = pg_menu_item_url_whole($menu_item['link_url'], PATH);
                    $output_link_href = h($link_url);
                    pg_speculation_note(array($link_url));
                }
                // if link should open in a new window, then prepare target
                if ($menu_item['link_target'] == 'New Window') {
                    $output_link_target = ' target="_blank" rel="' . pg_menu_link_rel('_blank') . '"';
                }
                // else there should not be a link, so disable link
            } else {
                $output_link_href = 'javascript:void(0)';
            }
            $output_menu_item_class = pg_menu_item_class($menu_item['class'], $parent_id == 0, $menu_item['id'] == $current_menu_item_id,
                $menu['active_item_class'], $first_menu_item, $sub_menu_exists);
            $first_menu_item = false;
            // If there is at least one class for the menu item, then prepare attribute.
            $output_li_class_attr = '';
            if ($output_menu_item_class != '') {
                $output_li_class_attr = ' class="' . h($output_menu_item_class) . '"';
            }
            // add opening li tag and optional edit button (in edit mode) and anchor to output
            $output .= '<li id="software_menu_item_' . $menu_item['id'] . '"' . $output_li_class_attr . '>';
            if ($edit_mode) {
                $output .= '<a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_menu_item.php?id=' . $menu_item['id'] . '&from=' . $output_edit_from . '&send_to=' . h($output_edit_send_to) . '" class="software_pinegrap_inline_edit_button design" title="' . lang('Edit Menu Item') . ': ' . h($menu_item['name']) . '"><i class="bi bi-pencil"></i></a>';
            }
            $output .= '<a href="' . $output_link_href . '"' . $output_link_target . $output_li_class_attr . '>' . h($menu_item['name']) . '</a>';
            // if sub menu exists, then add sub menu content to output
            if ($sub_menu_exists == true) {
                $output .= get_menu_content($menu_id, $menu_item['id'], $current_menu_item_id, $edit_mode, $edit_context, $menu);
            }
            // add closing li tag to output
            $output .= '</li>';
        }
    }
    // add closing ul tag
    $output .= '</ul>';
    return $output;
}
/**
 * The options of the parent pick list of a menu item: "-None-", then the
 * items of the menu in printing order, indented by level. The item edited and
 * everything under it is left out: it cannot be its own parent. Drawn from
 * pg_menu_tree(), so a menu of any size takes the same two queries; for a
 * screen that draws the form, not for a save path.
 *
 * @param int $menu_id
 * @param int $exception_menu_item_id  the item edited, 0 for a new one
 * @param int $parent_id               the item whose sub-items are listed
 * @param int $level                   1 = top
 * @param int $selected_id             the item preselected
 * @return string  option tags
 */
function get_menu_item_options($menu_id, $exception_menu_item_id = 0, $parent_id = 0, $level = 1, $selected_id = 0)
{
    $tree = pg_menu_tree($menu_id);

    return pg_menu_item_options_from_tree($tree['children'], $exception_menu_item_id, $parent_id, $level, $selected_id);
}

/**
 * get_menu_item_options() over the rows already read. Pure.
 *
 * @param array $children  parent id => its items in printing order (pg_menu_tree())
 * @param int   $exception_menu_item_id
 * @param int   $parent_id
 * @param int   $level
 * @param int   $selected_id
 * @return string  option tags
 */
function pg_menu_item_options_from_tree(array $children, $exception_menu_item_id = 0, $parent_id = 0, $level = 1, $selected_id = 0)
{
    // The first level starts with the -None- option.
    $options = ($level == 1) ? '<option value="0">-' . lang('None') . '-</option>' : '';
    $indent = str_repeat('&nbsp;&nbsp;&nbsp;&nbsp;', max(0, $level - 1));
    $items = isset($children[(int) $parent_id]) ? $children[(int) $parent_id] : array();

    foreach ($items as $item) {
        if ((int) $item['id'] === (int) $exception_menu_item_id) {
            continue;
        }

        $selected = ($selected_id == $item['id']) ? ' selected="selected"' : '';
        $options .= '<option value="' . $item['id'] . '"' . $selected . '>' . $indent . h($item['name']) . '</option>';

        if (!empty($children[(int) $item['id']])) {
            $options .= pg_menu_item_options_from_tree($children, $exception_menu_item_id, $item['id'], $level + 1, $selected_id);
        }
    }

    return $options;
}
// get page options for liveform pick list
// $access: "edit" or "view".  This defines whether only pages should be shown where
// user has edit access or if pages that user has view access should be shown.
//
// Pages in archived folders are left out, and the Recycle Bin is one, so a
// page sent to the bin is left out with it. A folder sent to the bin keeps its
// own folder_archived and carries its pages in: $include_recycled = false
// leaves those out too. $keep_id is the page the record being edited already
// points at: it stays whatever its folder and whatever the user's folder
// access, so saving the record does not drop it. In the bin it is marked and
// shown under the name it had before the bin parked it; in an archived folder
// it is marked archived. $page_type 'any form' lists every page that takes
// form submissions, classic custom form pages and visual-designer forms
// (pg_form_page_sql()), the set the Forms screen shows.
function get_page_options($page_id = '', $page_type = '', $access = 'edit', $include_recycled = true, $keep_id = 0)
{
    global $user;
    // If access is set to "edit", then get folders that user has edit access to.
    // We will use this further below in loop.
    $judged = array();
    if ($access == 'edit') {
        $folders_that_user_has_access_to = array();
        // if user is a basic user, then get folders that user has access to
        if ($user['role'] == 3) {
            $folders_that_user_has_access_to = get_folders_that_user_has_access_to($user['id']);
            // A draft is offered to who may edit the folder it is published to.
            $judged = pg_page_draft_judged_folders();
        }
    }
    // A posted value can be anything; only a whole id is kept.
    $keep_id = is_scalar($keep_id) ? (int) $keep_id : 0;
    $bin_folders = (($include_recycled == false) || ($keep_id > 0)) ? array_flip(pg_recycle_bin_folder_ids()) : array();
    $may_view = pg_page_view_checker();
    $page_options = array();
    // Setup first option
    $page_options['-' . lang(array('string' => 'Select {var:1}', 'vars' => array(lang('Page')))) . '-'] = '';
    // if a page type was given, prepare to only return pages with that page type
    $type_sql = pg_page_options_type_sql($page_type);
    if ($type_sql !== '') {
        $where = 'WHERE ' . $type_sql;
    } else {
        $where = '';
    }
    // if there is not already a where statement, then output the starting where part
    if ($where == '') {
        $where .= 'WHERE ';
        // else add and so that we can add the where condition
    } else {
        $where .= ' AND ';
    }
    // The kept page is let past the archived rule here; the loop below marks
    // it (pg_page_option_status()).
    $where .= ($keep_id > 0) ? '((folder.folder_archived = "0") OR (page.page_id = \'' . $keep_id . '\'))' : '(folder.folder_archived = "0")';
    // get pages
    $query = "SELECT

            page.page_id,

            page.page_name,

            page.page_folder,

            folder.folder_archived

        FROM page

        LEFT JOIN folder ON page.page_folder = folder.folder_id

        $where

        ORDER BY page.page_name";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        $kept = ((int) $row['page_id'] === $keep_id);
        $status = pg_page_option_status((string) $row['folder_archived'] !== '0', isset($bin_folders[(int) $row['page_folder']]), $include_recycled == true, $kept);
        if ($status === 'skip') {
            continue;
        }
        $page_name = $row['page_name'];
        if ($status === 'bin') {
            $page_name = pg_page_record_label($row['page_id'], $row, true);
        } elseif ($status === 'archived') {
            $page_name .= ' [' . lang('ARCHIVED') . ']';
        }
        // If access is set to "edit" and the user has edit access to this page,
        // or if access is set to "view" and the user has view access to this page,
        // then include it. The kept page is the record's own and stays.
        if ($kept || (($access == 'edit') && (check_folder_access_in_array($judged[(int) $row['page_id']] ?? $row['page_folder'], $folders_that_user_has_access_to) == true)) || (($access == 'view') && $may_view($row['page_id'], $row['page_folder']))) {
            $page_options[h($page_name)] = $row['page_id'];
        }
    }
    return $page_options;
}

/**
 * The condition get_page_options() puts on the page type: '' for every page,
 * pg_form_page_sql() for 'any form', else the type itself.
 *
 * @param string $page_type
 * @return string  SQL, '' when there is no condition
 */
function pg_page_options_type_sql($page_type)
{
    $page_type = (string) $page_type;

    if ($page_type === '') {
        return '';
    }

    if ($page_type === 'any form') {
        return pg_form_page_sql('page');
    }

    return "page.page_type = '" . escape($page_type) . "'";
}

/**
 * The name a list shows for the page a record points at: the page's name,
 * the name it had before the Recycle Bin parked it plus ' [IN RECYCLE BIN]'
 * while it is binned, '(deleted)' when its row is gone. The edit screens'
 * page pickers mark a binned page the same way (get_page_options()).
 *
 * @param int        $page_id  The stored page id, 0 for none
 * @param array|null $row      The page row ('page_name'), null when gone
 * @param bool       $binned   The page is in the bin or in a folder sent there
 * @return string  Plain text, not escaped; '' when no page is stored
 */
function pg_page_record_label($page_id, $row, $binned)
{
    $page_id = (int) $page_id;

    if ($page_id <= 0) {
        return '';
    }

    if (!is_array($row)) {
        return lang('(deleted)');
    }

    $page_name = (string) ($row['page_name'] ?? '');

    if (!$binned) {
        return $page_name;
    }

    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    $original = pg_recycle_parked_original($page_name, $page_id);

    return (($original !== '') ? $original : $page_name) . ' [' . lang('IN RECYCLE BIN') . ']';
}

/**
 * pg_page_record_label() for a stored page id, read from the database.
 *
 * @param int $page_id
 * @return string  Plain text, not escaped
 */
function pg_page_record_name($page_id)
{
    $page_id = (int) $page_id;

    if ($page_id <= 0) {
        return '';
    }

    $row = db_item("SELECT page_name, page_folder FROM page WHERE page_id = '" . $page_id . "'");
    $row = is_array($row) ? $row : null;
    $binned = $row && in_array((int) $row['page_folder'], pg_recycle_bin_folder_ids(), true);

    return pg_page_record_label($page_id, $row, $binned);
}

/**
 * How get_page_options() lists one page.
 *
 * @param bool $archived          The page's folder is archived (the Recycle Bin is one)
 * @param bool $binned            The page is in the bin or in a folder sent into it
 * @param bool $include_recycled  Pages in a folder sent into the bin are listed
 * @param bool $kept              The page is the one the edited record points at
 * @return string  'skip' (left out), 'show', 'bin' (kept, marked in the
 *                 Recycle Bin) or 'archived' (kept, marked archived)
 */
function pg_page_option_status($archived, $binned, $include_recycled, $kept)
{
    if ($kept) {
        if ($binned) {
            return 'bin';
        }

        return $archived ? 'archived' : 'show';
    }

    if ($archived || ($binned && !$include_recycled)) {
        return 'skip';
    }

    return 'show';
}

/**
 * The picker options a previewed form prints after its hooked date and time
 * fields. They are drawn once the page has loaded and all read the one
 * datetimepicker_options, so a form with a date and time field gets the
 * variant with the time wording; a date or time row the site's date order.
 *
 * @param array $picker_kinds  The hooked kinds as keys ('date', 'date and time', 'time').
 * @return string
 */
function pg_form_info_picker_format($picker_kinds)
{
    if (isset($picker_kinds['date and time'])) {
        return get_date_time_picker_format();
    }

    if ($picker_kinds) {
        return get_date_picker_format();
    }

    return '';
}

/**
 * The row shown under a product form's reference code field: the label of the
 * submitted form's title field and that form's title, both escaped as text.
 * No title, no row.
 */
function pg_form_reference_title_row($row_class, $hidden_style, $label_width_style, $title_label, $title)
{
    if ($title === '') {
        return '';
    }

    return '<tr' . $row_class . $hidden_style . '>

            <td style="' . $label_width_style . '">' . h($title_label) . '</td>

            <td>' . h($title) . '</td>

        </tr>';
}

/**
 * A page row read for a submitted custom billing or shipping form, with the
 * keys its callers read always present. The express order shipping form row
 * selects only the id (that form has no name or label width of its own), and a
 * missing row or a LEFT JOIN without a page comes back as null.
 *
 * @param array|null $row
 * @return array
 */
function pg_submitted_form_page($row)
{
    $row = is_array($row) ? $row : array();

    foreach (array('id', 'type', 'form_name', 'form_label_column_width') as $key) {
        if (!isset($row[$key])) {
            $row[$key] = '';
        }
    }

    return $row;
}

// get form info (i.e. field content, wysiwyg fields, file upload exists)
function get_form_info($page_id, $product_id, $order_item_id, $quantity_number, $label_column_width, $office_use_only, $liveform, $interface, $editable = false, $device_type = 'desktop', $folder_id_for_default_value = 0, $reference_code_field_id = 0, $express_order_form_type = '', $prefix = '')
{
    $form_info = array('content' => '');
    // if page id is not equal to 0, then this is a page form
    if ($page_id != 0) {
        // get page type
        $query = "SELECT page_type FROM page WHERE page_id = ?";
        $result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
        $row = mysqli_fetch_assoc($result);
        $page_type = $row['page_type'];
        $form_type = '';
        // get the form type by looking at the page type
        switch ($page_type) {
            case 'custom form':
                $form_type = 'custom';
                break;
            case 'express order':
                if ($express_order_form_type == 'shipping') {
                    $form_type = 'shipping';
                } else {
                    $form_type = 'billing';
                }
                break;
            case 'billing information':
                $form_type = 'billing';
                break;
            case 'shipping address and arrival':
                $form_type = 'shipping';
                break;
        }
        // else page id is 0, so this is a product form
    } else {
        $form_type = 'product';
    }
    // A billing or shipping form reads only the rows of its own form_type: a
    // page type change keeps the page's earlier form rows (e.g. 'custom').
    $sql_page_form_type = '';
    if ($form_type != 'product') {
        require_once(PG_FUNCTIONS_DIR . '/includes/forms/field_form.php');
        $sql_page_form_type = pg_field_form_page_type_filter($page_type, $express_order_form_type);
    }
    $connect_to_contact = '';
    // if there is a connect to contact passed in the URL string then prepare and save it
    // (only a string can be one; an array from connect_to_contact[]= counts as not passed)
    if ((isset($_GET['connect_to_contact']) == true) && is_string($_GET['connect_to_contact'])) {
        $connect_to_contact = trim(mb_strtolower($_GET['connect_to_contact']));
    }
    $contact = array();
    // If this form is a custom form, and if connect to contact is on,
    // and if user is logged in, then get contact info, because fields might need to be prefilled.
    if (($form_type == 'custom') && ($connect_to_contact != 'false') && (USER_LOGGED_IN == true)) {
        $query = "SELECT contacts.*

            FROM user

            LEFT JOIN contacts ON user.user_contact = contacts.id

            WHERE " . pg_email_address_sql('user.user_username', $_SESSION['sessionusername']);
        $result = db_q($query, array()) or output_error(lang('Query failed.'));
        $contact = mysqli_fetch_assoc($result);
    }
    $office_use_only_target_options = array();
    // If office use only fields will not appear on form, then get triggers for them,
    // so we can limit the options that appear in target pick lists.
    if ($office_use_only == false) {
        // if this is a product form, then prepare SQL
        if ($form_type == 'product') {
            // form_type is pinned as well as product_id: since 2026.4 the table
            // also holds product_group_id rows (a variant set's form template)
            // whose product_id is 0. They must never reach a rendered form.
            $sql_where = "(product_id = '" . e($product_id) . "') AND (form_fields.form_type = 'product')";
            // else this is a form for a page, so prepare SQL in a different way
        } else {
            $sql_where = "(page_id = '" . e($page_id) . "')" . $sql_page_form_type;
        }
        $office_use_only_fields = db_items("SELECT

                id,

                contact_field,

                default_value,

                use_folder_name_for_default_value

            FROM form_fields

            WHERE

                $sql_where

                AND (type = 'pick list')

                AND (office_use_only = '1')");
        // Loop through the office use only fields in order to check if we need to apply triggers.
        foreach ($office_use_only_fields as $office_use_only_field) {
            // Get default value for office use only field so we can find if there is a trigger for this value.
            $default_value = '';
            // If field is set to use folder name for default value, then use it.
            if ($office_use_only_field['use_folder_name_for_default_value'] == 1) {
                $default_value = db_value("SELECT folder_name FROM folder WHERE folder_id = '" . escape($folder_id_for_default_value) . "'");
                // Otherwise use default value from field.
            } else {
                $default_value = $office_use_only_field['default_value'];
            }
            // Check if there is an option for this default value that has a trigger.
            $option = db_item("SELECT

                    id,

                    target_form_field_id

                FROM form_field_options

                WHERE

                    (form_field_id = '" . $office_use_only_field['id'] . "')

                    AND (value = '" . escape($default_value) . "')

                    AND (target_form_field_id != '0')");
            // If an option with a trigger for the default value was found, then add target options to array.
            if ($option != '') {
                $target_options = db_items("SELECT value FROM target_options WHERE trigger_option_id = '" . $option['id'] . "'");
                $office_use_only_target_options[$option['target_form_field_id']] = array();
                // Loop through target options in order to add them to array.
                foreach ($target_options as $target_option) {
                    $office_use_only_target_options[$option['target_form_field_id']][] = mb_strtolower($target_option['value']);
                }
            }
        }
    }
    $sql_custom_form_fields = '';
    $sql_where = '';
    $sql_where_office_use_only = '';
    // if this is a product form, then prepare SQL
    if ($form_type == 'product') {
        // See the note above: template rows carry product_id 0 and are excluded
        // by pinning form_type.
        $sql_where = "product_id = '" . e($product_id) . "' AND form_type = 'product'";
        // else this is a form for a page, so prepare SQL in a different way
    } else {
        $sql_where = "(page_id = '" . e($page_id) . "')" . $sql_page_form_type;
        // if this is a custom form, then prepare other SQL
        if ($form_type == 'custom') {
            $sql_custom_form_fields = ",

                contact_field,

                office_use_only";
            // if office use only fields should not be displayed, prepare to only select non office use only fields
            if ($office_use_only == false) {
                $sql_where_office_use_only = " AND (office_use_only = 0)";
            }
        }
    }
    // get all fields for this form
    $query = "SELECT

            id,

            name,

            label,

            type,

            required,

            information,

            default_value,

            use_folder_name_for_default_value,

            size,

            maxlength,

            wysiwyg,

            `rows`, # Backticks for reserved word.

            cols,

            multiple,

            spacing_above,

            spacing_below,

            rules

            $sql_custom_form_fields

        FROM form_fields

        WHERE

            ($sql_where)

            $sql_where_office_use_only

        ORDER BY sort_order";
    $fields = db_items($query);
    if ($form_type == 'custom') {
        $fields = array_values(pg_cf_asked_fields($fields, (int) $page_id));
    }
    // No SMS, no number, no box: outside edit mode the SMS question goes
    // when the visitor cannot be asked it.
    if (($form_type == 'custom') && ($editable == false)) {
        $fields = pg_cf_drop_sms_question($fields, $contact, $_GET);
    }
    $label_column_width_added = false;
    $form_info['wysiwyg_fields'] = array();
    // Picker kinds of the hooked fields (backend only), for picker_scripts.
    $picker_kinds = array();
    foreach ($fields as $field) {
        $output_label_column_width = '';
        // if the label column width is not blank and it has not been added and this field type is not information, then add it to this field
        if (($label_column_width != '') && ($label_column_width_added == false) && ($field['type'] != 'information')) {
            $output_label_column_width = 'width: ' . $label_column_width . '%';
            $label_column_width_added = true;
        }
        // Assume that field will be shown until we find out otherwise.
        $show = true;
        // If a query string value was passed that says to not show field then remember that.
        if ((isset($_GET['show_' . $field['id']])) && ($_GET['show_' . $field['id']] == 'false')) {
            $show = false;
        }
        $output_hidden_style = '';
        // If the field should not be shown, then hide the row.
        // The field will still be outputted and the default value will
        // be outputted with the submitted form.
        if ($show == false) {
            $output_hidden_style = ' style="display: none"';
        }
        // create unique and valid css class for field
        $output_row_class = 'ff_' . get_class_name($field['name']);
        // if form is a custom form and field is for office use only, then prepare to apply office use only style to row; append field label as class
        if (($form_type == 'custom') && ($field['office_use_only'] == 1)) {
            $row_class = ' class="' . $output_row_class . ' software_office_use_only"';
        } else {
            $row_class = ' class="' . $output_row_class . '"';
        }
        if ($field['size'] == 0) {
            $field['size'] = '';
        }
        if ($field['maxlength'] == 0) {
            $field['maxlength'] = '';
        }
        if ($field['rows'] == 0) {
            $field['rows'] = '';
        }
        if ($field['cols'] == 0) {
            $field['cols'] = '';
        }
        // The label as written, for a control that prints its own label.
        $plain_label = $field['label'];
        if ($field['label'] && $field['required']) {
            $field['label'] .= '*';
        }
        $default_value = '';
        // An array (value_<id>[]=) is not a value for one field, so it counts as not passed.
        $value_from_query_string = trim((isset($_GET['value_' . $field['id']]) && is_string($_GET['value_' . $field['id']])) ? $_GET['value_' . $field['id']] : '');
        // If a default value was passed in the query string, then use that.
        if ($value_from_query_string != '') {
            $default_value = $value_from_query_string;
            // Otherwise if edit mode is off and the form is a custom form and a contact was found for user
            // and this field is connected to a contact field, then set the default value for the field
            // to the contact field's value
        } else if (($editable == false) && ($form_type == 'custom') && ($contact) && pg_cf_contact_column($field['contact_field'])) {
            $default_value = $contact[$field['contact_field']];
            // The SMS question has no contacts column: it starts from the
            // person's last answer in the consent log.
        } else if (($editable == false) && ($form_type == 'custom')
            && pg_cf_contact_sms($field['contact_field']) && (($sms_start_value = pg_cf_sms_start_value($contact)) !== '')) {
            $default_value = $sms_start_value;
            // Otherwise, if field is set to use folder name for default value, then use it.
        } else if ($field['use_folder_name_for_default_value'] == 1) {
            $default_value = db_value("SELECT folder_name FROM folder WHERE folder_id = '" . escape($folder_id_for_default_value) . "'");
            // Otherwise use default value from field.
        } else {
            $default_value = $field['default_value'];
        }
        // if field has options, get options
        if (($field['type'] == 'pick list') || ($field['type'] == 'radio button') || ($field['type'] == 'check box')) {
            $query = "SELECT

                    id,

                    label,

                    value,

                    default_selected

                FROM form_field_options

                WHERE form_field_id = ?

                ORDER BY sort_order";
            $options = array();
            foreach (db_q_rows($query, array((string) $field['id'])) as $row) {
                // If there are not target options for this field,
                // or this option is a target option, then include this option.
                // Target options in this case are the only options that a different office use only field require to appear in pick list.
                if ((isset($office_use_only_target_options[$field['id']]) == false) || (in_array(mb_strtolower($row['value']), $office_use_only_target_options[$field['id']]) == true)) {
                    $options[] = $row;
                }
            }
        }
        // office_use_only is only selected for custom forms
        $output_spacing_row_class = 'class="spacing_row' . (!empty($field['office_use_only']) ? ' software_office_use_only" ' : '" ');
        // if field should have spacing above, add spacing
        if ($field['spacing_above']) {
            $form_info['content'] .= '<tr ' . $output_spacing_row_class . $output_hidden_style . '>

                    <td colspan="2">&nbsp;</td>

                </tr>';
        }
        // if field needs it, then get html field name
        switch ($field['type']) {
            case 'text box':
            case 'email address':
            case 'text area':
            case 'pick list':
            case 'radio button':
            case 'check box':
            case 'file upload':
            case 'date':
            case 'date and time':
            case 'time':
                // get html field name differently based on the form type
                switch ($form_type) {
                    case 'custom':
                        $html_field_name = $field['id'];
                        break;
                    case 'billing':
                    case 'shipping':
                        $html_field_name = $prefix . 'field_' . $field['id'];
                        break;
                    case 'product':
                        $html_field_name = 'order_item_' . $order_item_id . '_quantity_number_' . $quantity_number . '_form_field_' . $field['id'];
                        break;
                }
                break;
        }
        // if field is a radio button or checkbox, then get html option id prefix
        switch ($field['type']) {
            case 'radio button':
            case 'check box':
                // get html option id prefix differently based on the form type
                switch ($form_type) {
                    case 'custom':
                    case 'billing':
                    case 'shipping':
                        $html_option_id_prefix = $prefix . 'software_option_';
                        break;
                    case 'product':
                        $html_option_id_prefix = 'order_item_' . $order_item_id . '_quantity_number_' . $quantity_number . '_software_option_';
                        break;
                }
                break;
        }
        $required = '';
        // If this field is required, and it is not a check box, or it is a check box and there is
        // just one check box option, then add required attribute.  We don't add the required
        // attribute, when there are multiple check box options, because it would require that all
        // of them be checked.
        if ($field['required'] and (($field['type'] != 'check box') or (count($options) == 1))) {
            $required = 'true';
        }
        // What the browser may fill in by itself: on a custom or billing form,
        // which asks for the visitor's own details.
        $autocomplete = in_array($form_type, array('custom', 'billing'), true)
            ? pg_cf_autocomplete($field['type'], $field['contact_field'] ?? '') : '';
        // prepare to output field
        switch ($field['type']) {
            case 'text box':
            case 'email address':
                if ($field['type'] == 'email address') {
                    $type = 'email';
                } else {
                    $type = 'text';
                }
                $output_title_row = '';
                // If this field is a product submit form reference code field,
                // and the field does not have an error and the
                // and the field has a value in it, then check if we can find a
                // submitted form for the reference code, and then get title for that form.
                // This will help the user understand which submitted form the reference code is related to.
                if (($field['id'] == $reference_code_field_id) && ($liveform->check_field_error($html_field_name) == false) && ($liveform->get_field_value($html_field_name) != '') && ($submitted_form = db_item("SELECT id, page_id FROM forms WHERE reference_code = '" . e($liveform->get_field_value($html_field_name)) . "'"))) {
                    $title_label = db_value("SELECT label

                        FROM form_fields

                        WHERE

                            page_id = '" . $submitted_form['page_id'] . "'

                            AND (rss_field = 'title')

                            AND (office_use_only = 0)

                        ORDER BY sort_order");
                    $title = get_submitted_form_title($submitted_form['id']);
                    $output_title_row = pg_form_reference_title_row($row_class, $output_hidden_style, $output_label_column_width, (string) $title_label, (string) $title);
                }
                $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                        <td style="' . $output_label_column_width . '">' . h($field['label']) . '</td>

                        <td>' . $liveform->output_field(array(
                                'type' => $type,
                                'name' => $html_field_name,
                                'autocomplete' => $autocomplete,
                                'value' => $default_value,
                                'size' => $field['size'],
                                'maxlength' => $field['maxlength'],
                                'class' => 'software_input_text',
                                'required' => $required
                            )) . '</td>

                    </tr>' . $output_title_row;
                break;
            case 'text area':
                // if field is wysiwyg, then prepare special values and output textarea so it takes up both columns
                if ($field['wysiwyg'] == 1) {
                    // add field to wysiwyg fields array, so that we can prepare JavaScript later
                    $form_info['wysiwyg_fields'][] = $html_field_name;
                    // if rows was not set, then set default rows so that WYSIWYG editor appears correctly
                    if (!$field['rows']) {
                        $field['rows'] = 15;
                    }
                    $style = '';
                    // if cols was not set, then set default width so that WYSIWYG editor appears correctly
                    if (!$field['cols']) {
                        $style = 'width: 95%';
                    }
                    $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                            <td colspan="2">

                                <div style="margin-bottom: .5em">' . h($field['label']) . '</div>

                                <div>' . $liveform->output_field(array(
                                    'type' => 'textarea',
                                    'name' => $html_field_name,
                                    'id' => $html_field_name,
                                    'value' => $default_value,
                                    'maxlength' => $field['maxlength'],
                                    'rows' => $field['rows'],
                                    'cols' => $field['cols'],
                                    'class' => 'software_textarea',
                                    'style' => $style,
                                    'required' => $required
                                )) . '</div>

                            </td>

                        </tr>';
                    // else the field is not wysiwyg, so output two columns like normal
                } else {
                    $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                            <td style="vertical-align: top; ' . $output_label_column_width . '">' . h($field['label']) . '</td>

                            <td style="vertical-align: top">' . $liveform->output_field(array(
                                    'type' => 'textarea',
                                    'name' => $html_field_name,
                                    'id' => $html_field_name,
                                    'value' => $default_value,
                                    'maxlength' => $field['maxlength'],
                                    'rows' => $field['rows'],
                                    'cols' => $field['cols'],
                                    'class' => 'software_textarea',
                                    'required' => $required
                                )) . '</td>

                        </tr>';
                }
                break;
            case 'pick list':
                $multiple = '';
                // if the pick list supports multiple selection, then alter html field name and setup pick list to allow multiple selection
                if ($field['multiple'] == 1) {
                    $html_field_name .= '[]';
                    $multiple = 'multiple';
                }
                $pick_list_options = array();
                foreach ($options as $option) {
                    $pick_list_options[$option['label']] = array(
                        'value' => $option['value'],
                        'default_selected' => $option['default_selected']
                    );
                }
                $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                        <td style="vertical-align: top; ' . $output_label_column_width . '">' . h($field['label']) . '</td>

                        <td style="vertical-align: top">' . $liveform->output_field(array(
                                'type' => 'select',
                                'name' => $html_field_name,
                                'autocomplete' => $autocomplete,
                                'value' => $default_value,
                                'options' => $pick_list_options,
                                'size' => $field['size'],
                                'multiple' => $multiple,
                                'class' => 'software_select',
                                'required' => $required
                            )) . '</td>

                    </tr>';
                break;
            case 'radio button':
                $output_options = '';
                // A refused submission's message comes once, after the last
                // option label, so no option is parted from its label.
                $feedback_id = $html_option_id_prefix . 'field_' . $field['id'] . '_feedback';
                foreach ($options as $option) {
                    // if this radio button should be selected by default, prepare to select by default
                    if ($option['value'] == $default_value) {
                        $checked = 'checked';
                    } else {
                        $checked = '';
                    }
                    $output_options .= $liveform->output_field(array(
                        'type' => 'radio',
                        'name' => $html_field_name,
                        'id' => $html_option_id_prefix . $option['id'],
                        'value' => $option['value'],
                        'checked' => $checked,
                        'class' => 'software_input_radio',
                        'required' => $required,
                        'feedback_id' => $feedback_id
                    )) . '<label for="' . $html_option_id_prefix . $option['id'] . '"> ' . h($option['label']) . '</label><br />';
                }
                $output_options .= $liveform->field_feedback($html_field_name, $feedback_id);
                $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                        <td style="vertical-align: top; ' . $output_label_column_width . '">' . h($field['label']) . '</td>

                        <td style="vertical-align: top">' . $output_options . '</td>

                    </tr>';
                break;
            case 'check box':
                $output_options = '';
                // The message after the last option label, as for radio
                // buttons; looked up by the name without the group's [].
                $feedback_id = $html_option_id_prefix . 'field_' . $field['id'] . '_feedback';
                $output_feedback = $liveform->field_feedback($html_field_name, $feedback_id);
                // if there is more than one option for this check box group, then prepare check boxes to support multiple check boxes
                if (count($options) > 1) {
                    $html_field_name .= '[]';
                }
                foreach ($options as $option) {
                    // if this checkbox should be selected by default, prepare to select by default
                    if (($option['default_selected'] == 1) || ($option['value'] == $default_value)) {
                        $checked = 'checked';
                    } else {
                        $checked = '';
                    }
                    $output_options .= $liveform->output_field(array(
                        'type' => 'checkbox',
                        'name' => $html_field_name,
                        'id' => $html_option_id_prefix . $option['id'],
                        'value' => $option['value'],
                        'checked' => $checked,
                        'class' => 'software_input_checkbox',
                        'required' => $required,
                        'feedback_id' => $feedback_id
                    )) . '<label for="' . $html_option_id_prefix . $option['id'] . '"> ' . h($option['label']) . '</label><br />';
                }
                $output_options .= $output_feedback;
                $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                        <td style="vertical-align: top; ' . $output_label_column_width . '">' . h($field['label']) . '</td>

                        <td style="vertical-align: top">' . $output_options . '</td>

                    </tr>';
                break;
            case 'file upload':
                $file_attributes = array(
                    'type' => 'file',
                    'name' => $html_field_name,
                    'size' => $field['size'],
                    'class' => 'software_input_file',
                    'required' => $required
                );
                $output_kept_file = '';
                // The types and the size beside the box, and in it for the
                // browser: the picker offers only the types the field takes.
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_box.php');
                $file_takes = ($form_type == 'product') ? pg_file_box_for_rule($field['rules'] ?? null) : pg_file_box_for_field($page_id, $field['id']);
                $file_attributes += pg_file_box_attributes($file_takes, $html_field_name);
                // A product form in a cart shows the file the line's answer
                // keeps (a save without a new file keeps it).
                if ($form_type == 'product') {
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
                    if ($order_item_id) {
                        $output_kept_file = pg_pfu_kept_file_html(pg_pfu_stored_file($order_item_id, $quantity_number, $field['id']), $html_field_name, OUTPUT_PATH);
                        // A kept file answers a required field already.
                        if ($output_kept_file !== '') {
                            $file_attributes['required'] = '';
                        }
                    }
                }
                $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                        <td style="vertical-align: top; ' . $output_label_column_width . '">' . h($field['label']) . '</td>

                        <td style="vertical-align: top">' . $output_kept_file . $liveform->output_field($file_attributes) . pg_file_box_line_html($file_takes, $html_field_name) . '</td>

                    </tr>';
                $form_info['file_upload_exists'] = true;
                break;
            case 'date':
                // Hooked for the date-and-time control: the panel preview
                // prints its scripts after the table, a site page gets them
                // from pg_site_datetime_inject().
                if ($interface == 'backend') {
                    $picker_kinds['date'] = true;
                }
                $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                        <td style="' . $output_label_column_width . '">' . h($field['label']) . '</td>

                        <td style="vertical-align: top">

                            ' . $liveform->output_field(array(
                                'type' => 'text',
                                'id' => $html_field_name,
                                'name' => $html_field_name,
                                'value' => $default_value,
                                'size' => $field['size'],
                                'maxlength' => '10',
                                'class' => 'software_input_text',
                                'required' => $required,
                                'data-pg-date' => ''
                            )) . '

                        </td>

                    </tr>';
                break;
            case 'date and time':
                if ($interface == 'backend') {
                    $picker_kinds['date and time'] = true;
                }
                $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                        <td style="' . $output_label_column_width . '">' . h($field['label']) . '</td>

                        <td style="vertical-align: top">

                            ' . $liveform->output_field(array(
                                'type' => 'text',
                                'id' => $html_field_name,
                                'name' => $html_field_name,
                                'value' => $default_value,
                                'size' => $field['size'],
                                'maxlength' => '22',
                                'class' => 'software_input_text',
                                'required' => $required,
                                'data-pg-datetime' => ''
                            )) . '

                        </td>

                    </tr>';
                break;
            case 'information':
                // if this is the back-end (e.g. preview form feature for product from) then prepare content for output
                if ($interface == 'backend') {
                    $field['information'] = prepare_rich_text_editor_content_for_output($field['information']);
                }
                if ($editable == true) {
                    // add the edit button to images in content
                    $field['information'] = add_edit_button_for_images('form_field', $field['id'], $field['information']);
                }
                $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                        <td colspan="2" style="vertical-align: top; ' . $output_label_column_width . '">' . $field['information'] . '</td>

                    </tr>';
                break;
            // A signature on a custom form: the pad of pg_signature_field(),
            // which prints its own label and required star, so the row spans
            // both cells. The screen loads the capture script for it.
            case 'signature':
                if (($form_type == 'custom') && function_exists('pg_signature_field')) {
                    $signature_field = $field;
                    $signature_field['label'] = $plain_label;
                    $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                        <td colspan="2" style="vertical-align: top">' . pg_signature_field($signature_field) . '</td>

                    </tr>';
                    $form_info['signature_exists'] = true;
                }
                break;
            case 'time':
                // The time row of the date-and-time control, in the panel
                // preview and on the site alike.
                if ($interface == 'backend') {
                    $picker_kinds['time'] = true;
                }
                $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                        <td style="' . $output_label_column_width . '">' . h($field['label']) . '</td>

                        <td style="vertical-align: top">' . $liveform->output_field(array(
                                'type' => 'text',
                                'id' => $html_field_name,
                                'name' => $html_field_name,
                                'value' => $default_value,
                                'size' => $field['size'],
                                'maxlength' => '11',
                                'class' => 'software_input_text',
                                'required' => $required,
                                'data-pg-time' => ''
                            )) . ' ' . ((pg_time_format_code() === 'H:i') ? lang('(Format: HH:mm)') : lang('(Format: h:mm AM/PM)')) . '</td>

                    </tr>';
                break;
            default:
                $form_info['content'] .= '<tr' . $row_class . $output_hidden_style . '>

                        <td style="' . $output_label_column_width . '">' . h($field['label']) . '</td>

                        <td style="vertical-align: top"></td>

                    </tr>';
                break;
        }
        // if field should have spacing below, add spacing
        if ($field['spacing_below']) {
            $form_info['content'] .= '<tr ' . $output_spacing_row_class . $output_hidden_style . '>

                    <td colspan="2">&nbsp;</td>

                </tr>';
        }
    }
    // What the hooked panel fields need, printed once after the table.
    $form_info['picker_scripts'] = pg_form_info_picker_format($picker_kinds);
    if ($picker_kinds) {
        $form_info['picker_scripts'] .= pg_fields_script();
    }
    return $form_info;
}
/**
 * An order line's product form answers matched to the product's form as it is
 * now. An answer keeps the id of the field it was given to; a variant set
 * writes its form anew on every change of it, so the same field has another
 * id later, and a field can be deleted after the sale. An answer of a field
 * that is gone goes to the field of the same name when that one has no answer
 * of its own, and else to a row of its own after the form's fields, titled
 * with the stored name. Pure.
 *
 * @param array $fields  the form's fields in order, each with id and name
 * @param array $answers form_data rows of one unit: form_field_id, name,
 *                       data, type
 * @return array 'fields' => $fields with a row added per answered field that
 *               is gone ('gone' => true), 'answers' => field id => rows
 */
function pg_product_form_answers_matched($fields, $answers)
{
    $ids = array();
    $by_name = array();

    foreach ($fields as $field) {
        $ids[(int) $field['id']] = true;

        if (($field['type'] ?? '') === 'information') {
            continue;
        }

        $name = mb_strtolower(trim((string) ($field['name'] ?? '')), 'UTF-8');

        if (($name !== '') && !isset($by_name[$name])) {
            $by_name[$name] = (int) $field['id'];
        }
    }

    $matched = array();
    $gone = array();

    foreach ($answers as $answer) {
        $id = (int) $answer['form_field_id'];

        if (isset($ids[$id])) {
            $matched[$id][] = $answer;
        } else {
            $gone[$id][] = $answer;
        }
    }

    $own = $matched;

    foreach ($gone as $id => $rows) {
        $name = trim((string) ($rows[0]['name'] ?? ''));
        $key = mb_strtolower($name, 'UTF-8');

        if (($key !== '') && isset($by_name[$key]) && !isset($own[$by_name[$key]])) {
            $id = $by_name[$key];
            $own[$id] = true;
        } else {
            $type = (string) ($rows[0]['type'] ?? '');
            $fields[] = array(
                'id' => $id,
                'name' => $name,
                'label' => $name,
                'type' => ($type === 'html') ? 'text area' : $type,
                'information' => '',
                'wysiwyg' => ($type === 'html') ? 1 : 0,
                'spacing_above' => 0,
                'spacing_below' => 0,
                'gone' => true,
            );
        }

        $matched[$id] = $rows;
    }

    return array('fields' => $fields, 'answers' => $matched);
}

/**
 * The answers of one unit of an order line, in the order they were given, for
 * pg_product_form_answers_matched().
 *
 * @param int $order_item_id
 * @param int $quantity_number
 * @param int $part a product of the line's bundle, 0 for the line's own form
 * @return array
 */
function pg_product_form_answers_read($order_item_id, $quantity_number, $part = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

    if ((int) $part > 0) {
        $answers = pg_order_part_answers($order_item_id, $part, $quantity_number);
        array_multisort(array_map('intval', array_column($answers, 'id')), $answers);

        return $answers;
    }

    return (array) db_items(
        "SELECT form_field_id, data, type, " . pg_form_data_name_sql() . " AS name, " . pg_pfu_order_file_name_sql() . " AS file_name
        FROM form_data
        WHERE (order_item_id = '" . (int) $order_item_id . "')
            AND (order_item_id != '0')
            AND (quantity_number = '" . (int) $quantity_number . "')" . pg_form_data_part_sql(0) . "
        ORDER BY id");
}

/**
 * The form of an order line's product as it stands now, for
 * get_submitted_product_form_content_with_form_fields().
 *
 * @param int $order_item_id
 * @return array fields (form_fields rows in their order), label_column_width
 */
function pg_product_form_line_read($order_item_id)
{
    // get product info
    $query = "SELECT

            products.id,

            products.form_label_column_width

        FROM order_items

        LEFT JOIN products ON order_items.product_id = products.id

        WHERE order_items.id = ?";
    $result = db_q($query, array((string) $order_item_id)) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);
    $product_id = $row['id'];
    $label_column_width = $row['form_label_column_width'];
    // The join above is a LEFT JOIN, so a product that has since been deleted
    // comes back as NULL. Falling through with an empty $product_id turns the
    // next query into "product_id = ''", which MySQL reads as 0 and which
    // matches every row that belongs to no product — page forms, and since
    // 2026.4 variant set form templates as well. An order line whose product is
    // gone has no form left, only what the buyer answered.
    $product_id = max(0, (int) $product_id);
    // get all fields for this form
    $query = "SELECT

            id,

            name,

            label,

            type,

            information,

            wysiwyg,

            spacing_above,

            spacing_below

        FROM form_fields

        WHERE (product_id = ?) AND (product_id > 0) AND (form_type = 'product')

        ORDER BY sort_order";
    $result = db_q($query, array((string) $product_id)) or output_error(lang('Query failed.'));
    $form_fields = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $form_fields[] = $row;
    }

    return array('fields' => $form_fields, 'label_column_width' => $label_column_width);
}

/**
 * The table rows of a submitted product form, with the labels of the form's
 * fields.
 *
 * @param int        $order_item_id
 * @param int        $quantity_number the piece
 * @param int        $part            a product of the line's bundle, whose own
 *                                    form is drawn; 0 for the line's
 * @param array|null $form            pg_product_form_line_read(), for a caller
 *                                    that draws several pieces of the line
 * @return string
 */
function get_submitted_product_form_content_with_form_fields($order_item_id, $quantity_number, $part = 0, $form = null)
{
    if ((int) $part > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
        $form = pg_order_part_form($part);

        return pg_product_form_content_rows($form['fields'], $form['label_column_width'], pg_product_form_answers_read($order_item_id, $quantity_number, $part));
    }

    $form = $form ?? pg_product_form_line_read($order_item_id);

    return pg_product_form_content_rows($form['fields'], $form['label_column_width'], pg_product_form_answers_read($order_item_id, $quantity_number));
}

/**
 * The table rows of a product form as it is now with the answers given to it.
 *
 * @param array           $form_fields        form_fields rows in order
 * @param int|string|null $label_column_width products.form_label_column_width
 * @param array           $answers            pg_product_form_answers_read()
 * @return string HTML
 */
function pg_product_form_content_rows(array $form_fields, $label_column_width, array $answers)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    $matched = pg_product_form_answers_matched($form_fields, $answers);
    $form_fields = $matched['fields'];
    $content = '';
    $label_column_width_added = false;
    // loop through form fields
    foreach ($form_fields as $form_field) {
        $output_label_column_width = '';
        // if the label column width is not blank and it has not been added and this field type is not information, then add it to this field
        if (($label_column_width != '') && ($label_column_width_added == false) && ($form_field['type'] != 'information')) {
            $output_label_column_width = '; width: ' . $label_column_width . '%';
            $label_column_width_added = true;
        }
        // if field should have spacing above, add spacing
        if ($form_field['spacing_above']) {
            $content .= '<tr>

                    <td colspan="2">&nbsp;</td>

                </tr>';
        }
        // if field has an information type, then don't get data for field
        if ($form_field['type'] == 'information') {
            $content .= '<tr>

                    <td colspan="2" style="vertical-align: top' . $output_label_column_width . '">' . $form_field['information'] . '</td>

                </tr>';
            // else field does not have an information type, so get data for field
        } else {
            $data = '';
            $file_html = '';
            $answers = $matched['answers'][(int) $form_field['id']] ?? array();
            // A File Upload answer prints its file (a link, or its name in an e-mail).
            if (count($answers) == 1) {
                $file_html = pg_pfu_order_answer_html($answers[0]['file_name'], 'frontend');
            }
            // Several values of one field are joined with a comma and a space.
            foreach ($answers as $answer) {
                if ($data != '') {
                    $data .= ', ';
                }
                $data .= $answer['data'];
            }
            // A file prints as drawn; if this form field is wysiwyg, then do not prepare for html; the markup is filtered instead
            if ($file_html !== '') {
                $data = $file_html;
            } elseif ($form_field['wysiwyg'] == 1) {
                $data = prepare_form_data_for_output(pg_sanitize_rich_text($data), $form_field['type'], $prepare_for_html = false);
                // else this form field is not wysiwyg, so prepare for html
            } else {
                $data = prepare_form_data_for_output($data, $form_field['type'], $prepare_for_html = true);
            }
            $content .= '<tr>

                    <td style="vertical-align: top' . $output_label_column_width . '">' . h($form_field['label']) . '</td>

                    <td style="vertical-align: top">' . $data . '</td>

                </tr>';
        }
        // if field should have spacing below, add spacing
        if ($form_field['spacing_below']) {
            $content .= '<tr>

                    <td colspan="2">&nbsp;</td>

                </tr>';
        }
    }
    return $content;
}
// get the table rows of content for a submitted product form from its answers alone, because the form fields might not exist; the label is read where it does
function get_submitted_product_form_content_without_form_fields($order_item_id, $quantity_number, $interface, $part = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
    // get form data items for order item
    $query = "SELECT

            form_field_id,

            data,

            " . pg_pfu_order_file_name_sql() . " AS file_name,

            " . pg_pfu_order_file_given_sql() . " AS file_given,

            " . pg_form_data_name_sql() . " AS name,

            " . pg_form_data_label_sql() . " AS label,

            type,

            count(*) as number_of_values

        FROM form_data

        WHERE

            (order_item_id = ?)

            AND (quantity_number = ?)" . pg_form_data_part_sql(0) . "

        GROUP BY form_field_id

        ORDER BY " . pg_pfu_answer_order_sql();
    $form_data_items = array();
    // a product of the line's bundle: its answers are read for the whole order at once
    if ((int) $part > 0) {
        $form_data_items = pg_order_part_answers_by_field(pg_order_part_answers($order_item_id, $part, $quantity_number));
    } else {
        $result = db_q($query, array((string) $order_item_id, (string) $quantity_number)) or output_error(lang('Query failed.'));
        // loop through form data items in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $form_data_items[] = $row;
        }
    }
    $output_form_data_rows = '';
    // loop through form data items in order to prepare rows of data
    foreach ($form_data_items as $form_data_item) {
        $data = '';
        // if there is more than one value, then get all values so data can be set to all values
        if (($form_data_item['number_of_values'] > 1) && ((int) $part === 0)) {
            $query = "SELECT data

                FROM form_data

                WHERE

                    (order_item_id = ?)

                    AND (quantity_number = ?)" . pg_form_data_part_sql(0) . "

                    AND (form_field_id = ?)

                ORDER BY id";
            $result = db_q($query, array((string) $order_item_id, (string) $quantity_number, (string) $form_data_item['form_field_id'])) or output_error(lang('Query failed.'));
            while ($row = mysqli_fetch_assoc($result)) {
                // if data is not empty, then add comma and space
                if ($data != '') {
                    $data .= ', ';
                }
                $data .= $row['data'];
            }
            // else there is just one value, or a part's are joined already, so set data
        } else {
            $data = $form_data_item['data'];
        }
        // A File Upload answer (one value) prints its file: a link, a panel
        // thumbnail for an image, or its name in an e-mail.
        $file_html = ($form_data_item['number_of_values'] > 1) ? '' : pg_pfu_order_answer_html($form_data_item['file_name'], (string) $interface, $form_data_item['file_given']);
        // A file prints as drawn; if form data item type is html, then don't prepare output for html, because data is already html
        if ($file_html !== '') {
            $output_data = $file_html;
        } elseif ($form_data_item['type'] == 'html') {
            $output_data = prepare_form_data_for_output($data, $form_data_item['type'], $prepare_for_html = false);
            // else form data item type is not html, so prepare output for html
        } else {
            $output_data = prepare_form_data_for_output($data, $form_data_item['type'], $prepare_for_html = true);
        }
        $output_form_data_rows .= '<tr>

                <td style="vertical-align: top">' . h(pg_form_answer_question($form_data_item['label'], $form_data_item['name'])) . ':</td>

                <td style="vertical-align: top">' . $output_data . '</td>

            </tr>';
    }
    return $output_form_data_rows;
}
// Create function that is used to show data for a submitted custom form
// for various different screens (e.g. order preview, order receipt)
// for custom billing forms that appear on express order and billing information pages
// and for custom shipping forms that appear on shipping address & arrival pages.
// This function gets all info for the form, including labels.
function get_submitted_form_content_with_form_fields($properties)
{
    $type = $properties['type'];
    $order_id = isset($properties['order_id']) ? $properties['order_id'] : '';

    // Only passed for shipping forms.
    $ship_to_id = isset($properties['ship_to_id']) ? $properties['ship_to_id'] : '';
    // A receipt leaves out a field the customer left empty: a label with no
    // answer under the address says nothing.
    $skip_empty = !empty($properties['skip_empty']);
    // Prepare where part of queries differently based on the custom form type.
    switch ($type) {
        case 'custom_billing_form':
            $sql_where = "(order_id = '" . escape($order_id) . "')

                AND (order_id != '0')

                AND (ship_to_id = '0')

                AND (order_item_id = '0')";
            break;
        case 'custom_shipping_form':
            $sql_where = "(ship_to_id = '" . escape($ship_to_id) . "')";
            break;
    }
    // Get a field id for any submitted form data,
    // in order determine if there is a submitted form
    // and which page it came from.
    $field_id = db_value("SELECT form_field_id

        FROM form_data

        WHERE $sql_where

        LIMIT 1");
    // If the visitor has not submitted form data, then return empty string.
    if ($field_id == '') {
        return '';
    }
    // Get page info for the field of data.
    $page = pg_submitted_form_page(db_item("SELECT

            page.page_id AS id,

            page.page_type AS type

        FROM form_fields

        LEFT JOIN page ON form_fields.page_id = page.page_id

        WHERE form_fields.id = '$field_id'"));
    // If a page was not found for some reason or the page type does not support a custom form,
    // then return empty string.
    if (($page['id'] == '') || (($page['type'] != 'express order') && ($page['type'] != 'billing information') && ($page['type'] != 'shipping address and arrival'))) {
        return '';
    }
    $page_type_table_name = str_replace(' ', '_', $page['type']) . '_pages';
    $page_type = $page['type'];
    // Get more page type info for the page and verify that form is enabled for the page.
    // The properties for a custom shipping form on express order are unique, because
    // shipping and billing forms can appear on express order, so get values in unique way
    if ($page_type == 'express order' and $type == 'custom_shipping_form') {
        $page = pg_submitted_form_page(db_item("SELECT page_id AS id

            FROM $page_type_table_name

            WHERE

                (page_id = '" . $page['id'] . "')

                AND (shipping_form = '1')"));
    } else {
        $page = pg_submitted_form_page(db_item("SELECT

                page_id AS id,

                form_name,

                form_label_column_width

            FROM $page_type_table_name

            WHERE

                (page_id = '" . $page['id'] . "')

                AND (form = '1')"));
    }
    // If page type properties could not be found, or the page does not have a form
    // enabled anymore, then return empty string.
    if ($page['id'] == '') {
        return '';
    }
    $form_name = $page['form_name'];
    $label_column_width = $page['form_label_column_width'];
    // Only the rows of the form's own form_type (a page type change keeps
    // the page's earlier form rows).
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/field_form.php');
    $sql_field_where = "(form_fields.page_id = '" . e($page['id']) . "')"
        . pg_field_form_page_type_filter($page_type, ($type == 'custom_shipping_form') ? 'shipping' : 'billing');
    // Get all fields for this form.
    $fields = db_items("SELECT

            id,

            label,

            type,

            information,

            wysiwyg,

            spacing_above,

            spacing_below

        FROM form_fields

        WHERE $sql_field_where

        ORDER BY sort_order ASC");
    $output_rows = '';
    $label_column_width_added = false;
    // The answered fields written, for a receipt that leaves the empty out.
    $answered = 0;
    // Loop through form fields.
    foreach ($fields as $field) {
        $output_label_column_width = '';
        // If the label column width is not blank and it has not been added and this field type is not information,
        // then add it to this field.
        if (($label_column_width != '') && ($label_column_width_added == false) && ($field['type'] != 'information')) {
            $output_label_column_width = '; width: ' . $label_column_width . '%';
            $label_column_width_added = true;
        }
        // If field should have spacing above, add spacing.
        if ($field['spacing_above']) {
            $output_rows .= '<tr>

                    <td colspan="2">&nbsp;</td>

                </tr>';
        }
        // If field has an information type, then don't get data for field.
        if ($field['type'] == 'information') {
            $output_rows .= '<tr>

                    <td colspan="2" style="vertical-align: top' . $output_label_column_width . '">' . $field['information'] . '</td>

                </tr>';
            // Otherwise field does not have an information type, so get data for field.
        } else {
            $data = '';
            $query = "SELECT data

                FROM form_data

                WHERE

                    $sql_where

                    AND (form_field_id = '" . $field['id'] . "')

                ORDER BY id ASC";
            $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
            // If there is one value, then set data to value.
            if (mysqli_num_rows($result) == 1) {
                $row = mysqli_fetch_assoc($result);
                $data = $row['data'];
                // Otherwise there is more than one value, so set data for multiple values.
            } elseif (mysqli_num_rows($result) > 1) {
                while ($row = mysqli_fetch_assoc($result)) {
                    // if there is already data, then add a comma and a space
                    if ($data != '') {
                        $data .= ', ';
                    }
                    $data .= $row['data'];
                }
            }
            if ($skip_empty && (trim((string) $data) === '')) {
                continue;
            }
            $answered++;
            // If this form field is wysiwyg, then do not prepare for html; the markup is filtered instead.
            if ($field['wysiwyg'] == 1) {
                $data = prepare_form_data_for_output(pg_sanitize_rich_text($data), $field['type'], $prepare_for_html = false);
                // Otherwise this form field is not wysiwyg, so prepare for html.
            } else {
                $data = prepare_form_data_for_output($data, $field['type'], $prepare_for_html = true);
            }
            $output_rows .= '<tr>

                    <td style="vertical-align: top' . $output_label_column_width . '">' . h($field['label']) . '</td>

                    <td style="vertical-align: top">' . $data . '</td>

                </tr>';
        }
        // If field should have spacing below, add spacing.
        if ($field['spacing_below']) {
            $output_rows .= '<tr>

                    <td colspan="2">&nbsp;</td>

                </tr>';
        }
    }
    // A receipt draws no form whose fields were all left empty.
    if ($skip_empty && ($answered === 0)) {
        return '';
    }
    // If there is a form name, then output fieldset and legend with table of rows.
    if ($form_name != '') {
        return '<div style="margin-top: .5em; margin-bottom: .5em">

                <fieldset class="software_fieldset">

                    <legend class="software_legend">' . h($form_name) . '</legend>

                    <table>

                        ' . $output_rows . '

                    </table>

                </fieldset>

            </div>';
        // Otherwise there is not a form name, so just output table without a fieldset.
    } else {
        return '<div style="margin-top: .5em; margin-bottom: .5em">

                <table>

                    ' . $output_rows . '

                </table>

            </div>';
    }
}
// This is used to get custom shipping/billing/product form field data that customer
// has entered so it can be displayed in custom layouts for review on
// express order, order preview, and order receipt.
function get_form_review_info($properties)
{
    // Which of these the caller passes depends on the form type, so fill in the rest.
    $properties = $properties + array(
        'order_id'        => '',
        'ship_to_id'      => '',
        'order_item_id'   => '',
        'quantity_number' => '',
        'product_id'      => '',
        // A product of the line's bundle whose form it is; 0 for the line's own.
        'part'            => 0);

    $type = $properties['type'];
    $order_id = $properties['order_id'];
    $ship_to_id = $properties['ship_to_id'];
    $order_item_id = $properties['order_item_id'];
    $quantity_number = $properties['quantity_number'];
    $product_id = $properties['product_id'];
    // Prepare where part of queries differently based on the custom form type.
    switch ($type) {
        case 'custom_billing_form':
            $sql_where = "(order_id = '" . e($order_id) . "')

                AND (order_id != '0')

                AND (ship_to_id = '0')

                AND (order_item_id = '0')";
            break;
        case 'custom_shipping_form':
            $sql_where = "(ship_to_id = '" . e($ship_to_id) . "')";
            break;
        case 'product_form':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
            $sql_where = "(order_item_id = '" . e($order_item_id) . "')

                AND (quantity_number = '" . e($quantity_number) . "')" . pg_form_data_part_sql($properties['part']);
            break;
    }
    // Get a field id for any submitted form data,
    // in order determine if there is a submitted form
    // and which page it came from.
    $field_id = db_value("SELECT form_field_id

        FROM form_data

        WHERE $sql_where

        LIMIT 1");
    // If the visitor has not submitted form data, then return false.
    if ($field_id == '') {
        return false;
    }
    $title = '';
    // Get info about the source of the form differently based on the type.
    switch ($type) {
        case 'custom_billing_form':
        case 'custom_shipping_form':
            // Get page info for the field of data.
            $page = pg_submitted_form_page(db_item("SELECT

                    page.page_id AS id,

                    page.page_type AS type

                FROM form_fields

                LEFT JOIN page ON form_fields.page_id = page.page_id

                WHERE form_fields.id = '$field_id'"));
            // If a page was not found for some reason or the page type does not support a custom form,
            // then return false.
            if (($page['id'] == '') || (($page['type'] != 'express order') && ($page['type'] != 'billing information') && ($page['type'] != 'shipping address and arrival'))) {
                return false;
            }
            $page_type_table_name = str_replace(' ', '_', $page['type']) . '_pages';
            $page_type = $page['type'];
            // Get more page type info for the page and verify that form is enabled for the page.
            // The properties for a custom shipping form on express order are unique, because
            // shipping and billing forms can appear on express order, so get values in unique way
            if ($page_type == 'express order' and $type == 'custom_shipping_form') {
                $page = pg_submitted_form_page(db_item("SELECT page_id AS id

                    FROM $page_type_table_name

                    WHERE

                        (page_id = '" . $page['id'] . "')

                        AND (shipping_form = '1')"));
            } else {
                $page = pg_submitted_form_page(db_item("SELECT

                        page_id AS id,

                        form_name

                    FROM $page_type_table_name

                    WHERE

                        (page_id = '" . $page['id'] . "')

                        AND (form = '1')"));
            }
            // If page type properties could not be found, or the page does not have a form
            // enabled anymore, then return false.
            if ($page['id'] == '') {
                return false;
            }
            $title = $page['form_name'];
            // Only the rows of the form's own form_type (a page type change keeps
            // the page's earlier form rows).
            require_once(PG_FUNCTIONS_DIR . '/includes/forms/field_form.php');
            $sql_field_where = "(form_fields.page_id = '" . e($page['id']) . "')"
                . pg_field_form_page_type_filter($page_type, ($type == 'custom_shipping_form') ? 'shipping' : 'billing');
            break;
        case 'product_form':
            // Product 0 would match the forms that belong to no product.
            $sql_field_where = "product_id = '" . (int) $product_id . "' AND product_id > 0 AND form_type = 'product'";
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
            break;
    }
    // Get all fields for this form.
    $fields = db_items("SELECT

            id,

            name,

            label,

            type,

            information,

            wysiwyg,

            spacing_above,

            spacing_below

        FROM form_fields

        WHERE $sql_field_where

        ORDER BY sort_order ASC");
    // A product form's answers are matched to the form as it is now.
    $product_answers = null;
    if ($type == 'product_form') {
        $matched = pg_product_form_answers_matched($fields, pg_product_form_answers_read($order_item_id, $quantity_number, $properties['part']));
        $fields = $matched['fields'];
        $product_answers = $matched['answers'];
    }
    // Create a variable that we will use to remember if there
    // is at least one field that has data, so a designer
    // can decide if he/she wants to output form if it has no data.
    $data = false;
    // Loop through form fields.
    foreach ($fields as $key => $field) {
        // If this is not an information field, then get data that customer entered.
        if ($field['type'] != 'information') {
            $field['data'] = '';
            $file_html = '';
            if ($product_answers !== null) {
                $answers = $product_answers[(int) $field['id']] ?? array();
                // A product form's File Upload answer prints its file (a link, or its name in an e-mail).
                if (count($answers) == 1) {
                    $file_html = pg_pfu_order_answer_html($answers[0]['file_name'], 'frontend');
                }
            } else {
                $answers = db_items("SELECT data

                    FROM form_data

                    WHERE

                        $sql_where

                        AND (form_field_id = '" . $field['id'] . "')

                    ORDER BY id ASC");
            }
            // Several values of one field are joined with a comma and a space.
            foreach ($answers as $answer) {
                if ($field['data'] != '') {
                    $field['data'] .= ', ';
                }
                $field['data'] .= $answer['data'];
            }
            if ($field['data'] != '') {
                $data = true;
            }
            // A file prints as drawn; if this form field is wysiwyg, then do not prepare for html; the markup is filtered instead.
            if ($file_html !== '') {
                $field['data_info'] = $file_html;
            } elseif ($field['wysiwyg'] == 1) {
                $field['data_info'] = prepare_form_data_for_output(pg_sanitize_rich_text($field['data']), $field['type'], $prepare_for_html = false);
                // Otherwise this form field is not wysiwyg, so prepare for html.
            } else {
                $field['data_info'] = prepare_form_data_for_output($field['data'], $field['type'], $prepare_for_html = true);
            }
        }
        $fields[$key] = $field;
    }
    $info = array();
    $info['title'] = $title;
    $info['fields'] = $fields;
    $info['data'] = $data;
    return $info;
}
// Create function that is used to show data for a submitted custom billing or shipping form
// for the front-end and back-end view order screens.  The original form might have changed
// since the order was submitted, so we don't show labels in this function.
// We just output name and value for each field.
function get_submitted_form_content_without_form_fields($properties)
{
    $type = $properties['type'];
    $order_id = isset($properties['order_id']) ? $properties['order_id'] : '';

    // Only passed for shipping forms.
    $ship_to_id = isset($properties['ship_to_id']) ? $properties['ship_to_id'] : '';

    $style = $properties['style'];
    // Prepare where part of queries differently based on the custom form type.
    switch ($type) {
        case 'custom_billing_form':
            $sql_where = "(order_id = '" . escape($order_id) . "')

                AND (order_id != '0')

                AND (ship_to_id = '0')

                AND (order_item_id = '0')";
            break;
        case 'custom_shipping_form':
            $sql_where = "(ship_to_id = '" . escape($ship_to_id) . "')";
            break;
    }
    // Get form data items for order item.
    $form_data_items = db_items("SELECT

            form_field_id,

            data,

            name,

            " . pg_form_data_label_sql() . " AS label,

            type,

            count(*) as number_of_values

        FROM form_data

        WHERE $sql_where

        GROUP BY form_field_id

        ORDER BY id");
    // If there is no form data, then return empty string.
    if (count($form_data_items) == 0) {
        return '';
    }
    $output_rows = '';
    // Loop through form data items in order to prepare rows of data.
    foreach ($form_data_items as $form_data_item) {
        $data = '';
        // If there is more than one value, then get all values so data can be set to all values.
        if ($form_data_item['number_of_values'] > 1) {
            $query = "SELECT data

                FROM form_data

                WHERE

                    $sql_where

                    AND (form_field_id = '" . $form_data_item['form_field_id'] . "')

                ORDER BY id";
            $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
            while ($row = mysqli_fetch_assoc($result)) {
                // If data is not empty, then add comma and space.
                if ($data != '') {
                    $data .= ', ';
                }
                $data .= $row['data'];
            }
            // Otherwise there is just one value, so set data.
        } else {
            $data = $form_data_item['data'];
        }
        // If form data item type is html, then don't prepare output for html, because data is already html.
        if ($form_data_item['type'] == 'html') {
            $output_data = prepare_form_data_for_output($data, $form_data_item['type'], $prepare_for_html = false);
            // Otherwise form data item type is not html, so prepare output for html.
        } else {
            $output_data = prepare_form_data_for_output($data, $form_data_item['type'], $prepare_for_html = true);
        }
        $output_rows .= '<tr>

                <td style="vertical-align: top">' . h(pg_form_answer_question($form_data_item['label'], $form_data_item['name'])) . ':</td>

                <td style="vertical-align: top">' . $output_data . '</td>

            </tr>';
    }
    if ($style) {
        $output_style = $style;
    } else {
        $output_style = 'margin-top: .5em; margin-bottom: .5em';
    }
    return '<div style="' . $output_style . '">

            <table>

                ' . $output_rows . '

            </table>

        </div>';
}
function send_user_to_login_home()
{
    // The page or account screen named below stays in the language of the
    // address it is reached from: a script has this already, a sign-in page
    // opened by somebody signed in (/de/sign-in) does not.
    pg_header_callback_add('pg_tr_redirect_hook');

    // get user information
    $user = validate_user();
    // get home page name, '' for one this user cannot open now
    $home_page_name = pg_user_start_page_name($user['id'], $user['role'], $user['home']);
    // if there is a send to, then forward user to the send to; a page that
    // refused the visitor only when this account may open it, and the site's
    // own page after the sign-in only while it is not closed to this user
    $send_to = '';
    if ((isset($_REQUEST['send_to']) == true) && ($_REQUEST['send_to'] != '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');
        $send_to = pg_sign_in_landing($_REQUEST['send_to'], $user['id']);
    }
    if (($send_to != '') && !pg_sign_in_site_page_closed($user['id'], $user['role'], $send_to)) {
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to));
        exit();
        // else if user has a home page, then forward user to that page; not
        // when the country restriction keeps the user to the control panel,
        // where the home page, a page of the site, would refuse them
    } elseif (($home_page_name != '') && !pg_sign_in_kept_to_panel()) {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path($home_page_name));
        exit();
        // else if user's role is administrator, designer, or manager
        // or user has edit rights
        // or user has access to control panel
        // then forward user to control panel welcome screen
    } elseif (($user['role'] < 3) || (no_acl_check($user['id']) == true) || ($user['manage_calendars'] == true) || ($user['manage_forms'] == true) || ($user['manage_visitors'] == true) || ($user['manage_contacts'] == true) || ($user['manage_emails'] == true) || ($user['manage_ecommerce'] == true) || $user['manage_ecommerce_reports'] || !empty($user['manage_erp']) || !empty($user['manage_workspace']) || !empty($user['manage_packing']) || pg_waiting_user_is_staff($user) || (count(get_items_user_can_edit('ad_regions', $user['id'])) > 0)) {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/' . pg_panel_first_screen($user));
        exit();
        // else send user to my account page
    } else {
        go(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY));
    }
}
/**
 * The panel screen a user reaches the panel on: the Accountant screen for a
 * user whose only panel right is the ERP's read-only one
 * (erp_accountant_access_lands_on_screen()), the dashboard for everybody
 * else. The caller has decided that the user reaches the panel.
 *
 * @param array $user  as validate_user() gives it
 * @return string  the file name under the software directory
 */
function pg_panel_first_screen($user)
{
    // Only a read-only ERP user can land elsewhere, so nobody else pays for
    // the access queries below.
    if (!is_array($user) || ((int) ($user['role'] ?? 0) !== 3) || empty($user['manage_erp_readonly'])) {
        return 'welcome.php';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_accountant_access.php');

    $other_access = (no_acl_check($user['id']) == true)
        || pg_waiting_user_is_staff($user)
        || (count(get_items_user_can_edit('ad_regions', $user['id'])) > 0);

    return erp_accountant_access_lands_on_screen($user, $other_access, defined('ERP_ENABLED') && ERP_ENABLED) ? 'erp_accountant.php' : 'welcome.php';
}

// get the charset from HTML content
function get_charset($content)
{
    // Look for the charset in a meta tag. The name is a token (RFC 2978), so
    // the match stops at the closing quote: the rest of the line, further
    // tags included, would otherwise land in the message's CharSet header.
    preg_match('/<meta[^>]*http-equiv[^>]*charset=\s*["\']?\s*([A-Za-z0-9!#$%&+\-^_`{}~.:]+)/i', $content, $matches);
    // if the charset was found, then return the charset
    if (isset($matches[1]) == true) {
        return mb_strtolower(trim($matches[1]));
    } else {
        return '';
    }
}
function get_month_name_from_number($month_number)
{
    switch ($month_number) {
        case '01':
            return lang('January');
            break;
        case '02':
            return lang('February');
            break;
        case '03':
            return lang('March');
            break;
        case '04':
            return lang('April');
            break;
        case '05':
            return lang('May');
            break;
        case '06':
            return lang('June');
            break;
        case '07':
            return lang('July');
            break;
        case '08':
            return lang('August');
            break;
        case '09':
            return lang('September');
            break;
        case '10':
            return lang('October');
            break;
        case '11':
            return lang('November');
            break;
        case '12':
            return lang('December');
            break;
    }
}
function get_thumbnail_dimensions($image_width, $image_height, $max_dimension)
{
    // Get the aspect ratio of the image.
    $width_percentage = 0;
    if ($image_width != 0) {
        $width_percentage = $max_dimension / $image_width;
    }
    $height_percentage = 0;
    if ($image_height != 0) {
        $height_percentage = $max_dimension / $image_height;
    }
    // If the image width is wider than the maximum width allowed then continue the code.
    if ($image_width >= $max_dimension) {
        // If the width percentage ratio is smaller than or equal to the height percentage ratio then continue the code.
        if ($width_percentage <= $height_percentage) {
            // NOTE: the following will scale the image and keep the original aspect ratio.
            // Set the thumbnail width to the value of the width percentage multiplied by the current image width.
            $thumbnail_width = $width_percentage * $image_width;
            // Set the thumbnail height to the value of the width percentage multiplied by the current image height.
            $thumbnail_height = $width_percentage * $image_height;
            // If the height percentage ratio is greater than the width then continue the code.
        } else {
            // Set the thumbnail width to the value of the height percentage multiplied by the current image width.
            $thumbnail_width = $height_percentage * $image_width;
            // Set the thumbnail height to the value of the height percentage multiplied by the current image height.
            $thumbnail_height = $height_percentage * $image_height;
        }
        // If the image width is less than the maximum width allowed but the height is greater than the allowed amount then continue the code.
    } else if ($image_height >= $max_dimension) {
        // If the width percentage ratio is smaller than or equal to the height percentage ratio then continue the code.
        if ($width_percentage <= $height_percentage) {
            // NOTE: the following will scale the image and keep the original aspect ratio.
            // Set the thumbnail width to the value of the width percentage multiplied by the current image width.
            $thumbnail_width = $width_percentage * $image_width;
            // Set the thumbnail height to the value of the width percentage multiplied by the current image height.
            $thumbnail_height = $width_percentage * $image_height;
        } else {
            // Set the thumbnail width to the value of the height percentage multiplied by the current image width.
            $thumbnail_width = $height_percentage * $image_width;
            // Set the thumbnail height to the value of the height percentage multiplied by the current image height.
            $thumbnail_height = $height_percentage * $image_height;
        }
        // If the image is smaller than or equal to the allowed image size then keep original size.
    } else {
        $thumbnail_width = $image_width;
        $thumbnail_height = $image_height;
    }
    // Output thumbnail size.
    return array(
        'width' => $thumbnail_width,
        'height' => $thumbnail_height
    );
}
/**
 * A file size for display: "1.3 MB".
 *
 * @param float|int|string $bytes
 * @param int|string       $round      Decimals for every unit (0 by default,
 *                                     which site output keeps), or 'auto':
 *                                     B and KB whole, MB and up one decimal,
 *                                     as the File Manager's upload window
 *                                     writes them; or 'floor': the same, cut
 *                                     down instead of rounded, so an upload
 *                                     limit is never shown above itself.
 * @param array|null       $separators decimal/thousands; the panel's
 *                                     (pg_number_separators()) when null
 * @return string
 */
function convert_bytes_to_string($bytes, $round = 0, $separators = null)
{
    $sizes = array(
        'B',
        'KB',
        'MB',
        'GB',
        'TB',
        'PB',
        'EB',
        'ZB',
        'YB'
    );
    $total = count($sizes);
    if (($round === 'auto') || ($round === 'floor')) {
        $bytes = is_numeric($bytes) ? max(0.0, (float) $bytes) : 0.0;
        for ($i = 0; ($bytes >= 1024) && ($i < $total - 1); $i++)
            $bytes /= 1024;
        $decimals = ($i >= 2) ? 1 : 0;
        $factor = pow(10, $decimals);
        // The small offset keeps 155.0 from flooring to 154.9 on a float
        // that lands just under it.
        $value = ($round === 'floor')
            ? floor($bytes * $factor + 1e-9) / $factor
            : round($bytes, $decimals);
        // 1023.6 KB rounds to 1024 KB: write it as the next unit instead.
        if (($value >= 1024) && ($i < $total - 1)) {
            $i++;
            $decimals = ($i >= 2) ? 1 : 0;
            $value = round($value / 1024, $decimals);
        }
        if (!is_array($separators)) {
            return pg_format_number($value, $decimals) . ' ' . $sizes[$i];
        }
        return number_format($value, $decimals, $separators['decimal'], $separators['thousands']) . ' ' . $sizes[$i];
    }
    for ($i = 0; $bytes > 1024 && $i < $total; $i++)
        $bytes /= 1024;
    if (is_array($separators)) {
        return number_format(round($bytes, $round), $round, $separators['decimal'], $separators['thousands']) . ' ' . $sizes[$i];
    }
    return pg_format_number(round($bytes, $round), $round) . ' ' . $sizes[$i];
}
function generate_url_id()
{
    // if the URL array in the session has not been initialized yet, then initialize it
    if (isset($_SESSION['software']['urls']) == false) {
        $_SESSION['software']['urls'] = array();
    }
    // get current request uri
    $request_uri = get_request_uri();
    // check to see if the current URL has already been stored
    $url_id = array_search($request_uri, $_SESSION['software']['urls']);
    // if a URL id was found, then return it
    if ($url_id !== false) {
        return $url_id;
        // else a URL id was not found, so store URL in session and return URL id
    } else {
        $_SESSION['software']['urls'][] = $request_uri;
        return count($_SESSION['software']['urls']) - 1;
    }
}
// The term a catalog page searches for on this request, '' when it shows its
// product group. get_catalog() searches for it and the page's RSS link, which
// a catalog only offers without a search, reads the same answer.
// System layout: the simple search's Clear button (<id>_simple_clear) means no
// term; otherwise <id>_query, and only when that is not given, the general
// ?query= of older links. Custom layout: its form's Clear (<id>_clear) means no
// term; otherwise <id>_query, read from the request as the layout's form reads
// it. A value sent as a list (?query[]=x) counts as not given.
function pg_catalog_search_term($page_id, $layout_type)
{
    if ($layout_type == 'system') {
        if (isset($_GET[$page_id . '_simple_clear'])) {
            return '';
        }

        if (isset($_GET[$page_id . '_query']) && is_string($_GET[$page_id . '_query'])) {
            return trim($_GET[$page_id . '_query']);
        }

        if (isset($_GET['query']) && is_string($_GET['query'])) {
            return trim($_GET['query']);
        }

        return '';
    }

    if (isset($_REQUEST[$page_id . '_clear'])) {
        return '';
    }

    if (isset($_REQUEST[$page_id . '_query']) && is_string($_REQUEST[$page_id . '_query'])) {
        return trim($_REQUEST[$page_id . '_query']);
    }

    return '';
}
// One product of a browsed product group on a legacy catalog page
// (get_catalog.php), from its row of products and products_groups_xref. Both
// layouts read selection_type: a donation prints no price and gets no
// reference price. $full_description adds the column the custom layout's
// templates read. A column the row lacks is ''. Pure.
function pg_catalog_browse_product_item($row, $full_description)
{
    $row = is_array($row) ? $row : array();
    $item = array();

    foreach (array('id', 'name', 'sort_order', 'short_description', 'full_description', 'keywords', 'image_name', 'price', 'selection_type', 'inventory', 'inventory_quantity') as $column) {
        if (($column === 'full_description') && !$full_description) {
            continue;
        }

        $item[$column] = isset($row[$column]) ? $row[$column] : '';
    }

    $item['type'] = 'product';

    return $item;
}

/**
 * The product groups and products of a catalog page in the order the visitor
 * sees them: by the position given to each, then by name in the order of the
 * page's language (pg_geo_label_compare()), so "Çanta" stands after "Bardak"
 * and not after "Zarf". Items equal in both keep their order. Pure.
 *
 * @param array $items each with 'name' and, where it has one, 'sort_order'
 * @return array
 */
function pg_catalog_browse_sort($items)
{
    $items = array_values((array) $items);
    $order = array_keys($items);
    // Without intl the names are compared by their bytes in lower case.
    $lower = !class_exists('Collator');

    usort($order, function ($x, $y) use ($items, $lower) {
        $by_position = (int) ($items[$x]['sort_order'] ?? 0) - (int) ($items[$y]['sort_order'] ?? 0);

        if ($by_position !== 0) {
            return $by_position;
        }

        $name_x = (string) ($items[$x]['name'] ?? '');
        $name_y = (string) ($items[$y]['name'] ?? '');
        $by_name = $lower ? strcmp(mb_strtolower($name_x), mb_strtolower($name_y)) : pg_geo_label_compare($name_x, $name_y);

        return ($by_name !== 0) ? $by_name : ($x - $y);
    });

    return array_map(function ($at) use ($items) {
        return $items[$at];
    }, $order);
}

// get product groups and products that should appear in search results for the site search and for the catalog search
// the logic below might seem more complex than necessary, which is because we are trying to minimize the number of database queries,
// in order to get good performance for sites with many product groups and products
// $details false: each item only with what puts it in order (id, name, short_description, type), for a
// page that prints a few of them and asks pg_catalog_search_item_details() for those
function get_catalog_search_results($search_query, $product_group_id, $details = true)
{
    // If the product group is disabled, then return an empty array of results.
    if (!db_value("SELECT enabled FROM product_groups WHERE id = '" . e($product_group_id) . "'")) {
        return array();
    }
    // get all product groups so we can determine which product groups can appear in search results
    // (the address of a variant set with every variant disabled answers 410, so it is left out)
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
    $query = "SELECT

            id,

            parent_id,

            display_type

        FROM product_groups

        WHERE enabled = '1'

            AND " . pg_catalog_set_on_sale_sql();
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    $product_groups = array();
    // add each product group to an array
    while ($row = mysqli_fetch_assoc($result)) {
        $product_groups[] = $row;
    }
    // get all relationships between products and product groups so we can determine which products can appear in search results
    $query = "SELECT

            product as product_id,

            product_group as product_group_id

        FROM products_groups_xref";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    $products_product_groups_xrefs = array();
    // add each relationship to an array
    while ($row = mysqli_fetch_assoc($result)) {
        $products_product_groups_xrefs[] = $row;
    }
    $items_that_can_appear_in_search_results = get_catalog_items_that_can_appear_in_search_results($product_group_id, $product_groups, $products_product_groups_xrefs);
    // without what only pages closed to the visitor list
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
    $items_that_can_appear_in_search_results = pg_catalog_open_search_ids($items_that_can_appear_in_search_results);
    // the rows are in the lists of ids now; a large shop's are let go before the search
    unset($product_groups, $products_product_groups_xrefs);
    // initialize array for storing product groups and products that have been added to the items array, so that we don't add duplicate items
    $added_items = array();
    $added_items['product_groups'] = array();
    $added_items['products'] = array();
    // initialize array for storing items
    $items = array();
    // on a page served in another language, the items whose translated texts
    // match come first
    $search_results = get_catalog_search_results_translated($search_query, $items_that_can_appear_in_search_results, $added_items);
    $items = array_merge($items, $search_results['items']);
    $added_items = array_merge($added_items, $search_results['added_items']);
    // get search results for keywords matches
    $search_results = get_catalog_search_results_for_field('keywords', 'contains', $search_query, $items_that_can_appear_in_search_results, $added_items);
    $items = array_merge($items, $search_results['items']);
    $added_items = array_merge($added_items, $search_results['added_items']);
    // get search results for exact name matches
    $search_results = get_catalog_search_results_for_field('name', 'is equal to', $search_query, $items_that_can_appear_in_search_results, $added_items);
    $items = array_merge($items, $search_results['items']);
    $added_items = array_merge($added_items, $search_results['added_items']);
    // get search results for partial name matches
    $search_results = get_catalog_search_results_for_field('name', 'contains', $search_query, $items_that_can_appear_in_search_results, $added_items);
    $items = array_merge($items, $search_results['items']);
    $added_items = array_merge($added_items, $search_results['added_items']);
    // get search results for MPN and GTIN matches
    $search_results = get_catalog_search_results_for_codes('site', $search_query, $items_that_can_appear_in_search_results, $added_items);
    $items = array_merge($items, $search_results['items']);
    $added_items = array_merge($added_items, $search_results['added_items']);
    // get search results for short description matches
    $search_results = get_catalog_search_results_for_field('short_description', 'contains', $search_query, $items_that_can_appear_in_search_results, $added_items);
    $items = array_merge($items, $search_results['items']);
    $added_items = array_merge($added_items, $search_results['added_items']);
    // get search results for full description matches
    $search_results = get_catalog_search_results_for_field('full_description', 'contains', $search_query, $items_that_can_appear_in_search_results, $added_items);
    $items = array_merge($items, $search_results['items']);
    $added_items = array_merge($added_items, $search_results['added_items']);
    // get search results for details matches
    $search_results = get_catalog_search_results_for_field('details', 'contains', $search_query, $items_that_can_appear_in_search_results, $added_items);
    $items = array_merge($items, $search_results['items']);
    $added_items = array_merge($added_items, $search_results['added_items']);
    // get search results for meta keywords matches
    $search_results = get_catalog_search_results_for_field('meta_keywords', 'contains', $search_query, $items_that_can_appear_in_search_results, $added_items);
    $items = array_merge($items, $search_results['items']);
    $added_items = array_merge($added_items, $search_results['added_items']);
    // get search results for attribute option matches (the models a part fits)
    $search_results = get_catalog_search_results_for_codes('options', $search_query, $items_that_can_appear_in_search_results, $added_items);
    $items = array_merge($items, $search_results['items']);
    $added_items = array_merge($added_items, $search_results['added_items']);
    // last, the items that hold every typed word, each in any of the fields
    $search_results = get_catalog_search_results_for_words($search_query, $items_that_can_appear_in_search_results, $added_items);
    $items = array_merge($items, $search_results['items']);
    $added_items = array_merge($added_items, $search_results['added_items']);
    unset($search_results, $added_items, $items_that_can_appear_in_search_results);

    return $details ? pg_catalog_search_item_details($items) : $items;
}

/**
 * The items of a catalog search with what a page prints of each: the picture,
 * the price, the selection type and the stock. Read by id, a thousand at a
 * time, so a page that prints a hundred of fifty thousand reads a hundred.
 *
 * @param array $items get_catalog_search_results(), in the order shown
 * @return array the same items in the same order
 */
function pg_catalog_search_item_details(array $items)
{
    $sources = array(
        'product group' => array('product_groups', array('image_name')),
        'product' => array('products', array('image_name', 'price', 'inventory', 'inventory_quantity', 'selection_type')),
    );

    foreach ($sources as $type => $source) {
        list($table, $columns) = $source;
        $places = array();

        foreach ($items as $at => $item) {
            if ($item['type'] === $type) {
                $places[(int) $item['id']] = $at;
            }
        }

        foreach (array_chunk($places, 1000, true) as $chunk) {
            foreach (db_items("SELECT id, " . str_replace('inventory_quantity', pg_stock_web_sql('products') . ' AS inventory_quantity', implode(', ', $columns)) . " FROM $table WHERE id IN (" . implode(',', array_keys($chunk)) . ")") as $row) {
                $at = $chunk[(int) $row['id']];

                foreach ($columns as $column) {
                    $items[$at][$column] = $row[$column];
                }
            }

            foreach ($chunk as $at) {
                foreach ($columns as $column) {
                    $items[$at][$column] = $items[$at][$column] ?? '';
                }
            }
        }
    }

    return $items;
}
/**
 * What a page's product group covers, for all who read it: the search of the
 * shop, the tag cloud of a search page and the Search Results and Tag Cloud
 * widgets. The browse groups reached from it through browse groups, itself
 * among them, and the variant sets listed there; a page set to a variant set
 * covers that set. The rows are sorted by their parent once and the tree is
 * walked down from there. Which rows count (all groups, or those on sale) is
 * the caller's choice. Pure.
 *
 * @param int|string $group_id       the page's group, 0 for the whole shop
 * @param array      $product_groups rows with id, parent_id and display_type
 * @return array sets and browse, each a list of ids, each id once
 */
function pg_product_group_covers($group_id, $product_groups)
{
    $group_id = (int) $group_id;
    $child_groups = array();
    $covers = array('sets' => array(), 'browse' => array());
    $is_set = false;

    foreach ($product_groups as $product_group) {
        $child_groups[(int) $product_group['parent_id']][] = $product_group;

        if (((int) $product_group['id'] === $group_id) && ($product_group['display_type'] == 'select')) {
            $is_set = true;
            $covers['sets'][$group_id] = $group_id;
        }
    }

    $walk = function ($at) use (&$walk, &$child_groups, &$covers) {
        $children = isset($child_groups[$at]) ? $child_groups[$at] : array();
        // a group is walked once, also in a tree that leads back to it
        unset($child_groups[$at]);

        foreach ($children as $child) {
            $child_id = (int) $child['id'];

            if ($child['display_type'] == 'select') {
                $covers['sets'][$child_id] = $child_id;
            } else {
                $walk($child_id);
            }
        }

        $covers['browse'][$at] = $at;
    };
    $walk($group_id);

    // no group has the number 0, and a set is listed itself
    if (($group_id === 0) || $is_set) {
        unset($covers['browse'][$group_id]);
    }

    return array('sets' => array_values($covers['sets']), 'browse' => array_values($covers['browse']));
}
/**
 * The product groups and products a search may list: the variant sets the
 * group covers and the products of the browse groups it covers
 * (pg_product_group_covers()), each once. Pure.
 *
 * @param int|string $parent_product_group_id
 * @param array      $product_groups                rows with id, parent_id and display_type
 * @param array      $products_product_groups_xrefs rows with product_id and product_group_id
 * @return array product_groups and products, each a list of ids
 */
function get_catalog_items_that_can_appear_in_search_results($parent_product_group_id, $product_groups, $products_product_groups_xrefs)
{
    $covers = pg_product_group_covers($parent_product_group_id, $product_groups);
    $group_products = array();
    foreach ($products_product_groups_xrefs as $products_product_groups_xref) {
        $group_products[$products_product_groups_xref['product_group_id']][] = $products_product_groups_xref['product_id'];
    }
    // id => id, so a product met again keeps its first place
    $products = array();
    foreach ($covers['browse'] as $group_id) {
        foreach (isset($group_products[$group_id]) ? $group_products[$group_id] : array() as $product_id) {
            $products[$product_id] = $product_id;
        }
    }

    return array(
        'product_groups' => $covers['sets'],
        'products' => array_values($products)
    );
}
/**
 * The condition a product or product group column meets for a catalog search
 * word ('contains' or 'is equal to'). I, İ, ı and i are one letter: the
 * column is folded by REPLACE and the word by pg_list_search_fold(), as the
 * panel lists do, so "LAMBASI" and "lambasi" find "Masa Lambası" and "Işık"
 * finds "ışık"; utf8mb4_unicode_ci alone folds I with i but keeps ı apart.
 * Folding only adds matches, so it runs whatever the site's language. Pure.
 *
 * @param string $column  SQL column, written into the query as it is
 * @param string $operator 'contains' or 'is equal to'
 * @param string $search_query
 * @param string $charset the connection charset for CONVERT() ('utf8mb4' or
 *                        'utf8'); '' leaves out the fold
 * @return array array('sql' => '(…)', 'params' => values for db_q())
 */
function pg_catalog_search_condition($column, $operator, $search_query, $charset)
{
    $search_query = (string) $search_query;
    $charset = (string) $charset;

    if ($operator === 'contains') {
        $where = pg_list_search_where(array($search_query), array($column), array(), $charset);

        return array('sql' => $where['sql'], 'params' => $where['params']);
    }

    $alternatives = array($column . ' = ?');
    $params = array($search_query);

    if (($charset !== '') && preg_match('/[iIıİ]/u', $search_query)) {
        $alternatives[] = 'REPLACE(REPLACE(CONVERT(' . $column . ' USING ' . $charset . "), 'İ', 'i'), 'ı', 'i') = ?";
        $params[] = pg_list_search_fold($search_query);
    }

    return array('sql' => '(' . implode(' OR ', $alternatives) . ')', 'params' => $params);
}

// initialize a function for getting all items for search results for a certain field, operator, and search query
// we have created a function for this so that we don't have to duplicate this large amount of code for every field that needs to be searched
function get_catalog_search_results_for_field($field, $operator, $search_query, $items_that_can_appear_in_search_results, $added_items)
{
    $charset = pg_list_search_connection_charset();
    $group_condition = pg_catalog_search_condition($field, $operator, $search_query, $charset);
    $product_condition = pg_catalog_search_condition('products.' . $field, $operator, $search_query, $charset);

    return get_catalog_search_results_for_condition($group_condition, $product_condition, $items_that_can_appear_in_search_results, $added_items);
}

/**
 * The items a search of several words finds by its words, in any order and
 * each in any of the fields the search reads (pg_product_search_words()).
 *
 * @return array array('items' => …, 'added_items' => …)
 */
function get_catalog_search_results_for_words($search_query, $items_that_can_appear_in_search_results, $added_items)
{
    $words = pg_product_search_words($search_query);

    if (!$words) {
        return array('items' => array(), 'added_items' => $added_items);
    }

    $charset = pg_list_search_connection_charset();
    $fields = array('name', 'keywords', 'short_description', 'full_description', 'details', 'meta_keywords');
    $columns = array();

    foreach ($fields as $field) {
        $columns[] = 'products.' . $field;
    }

    return get_catalog_search_results_for_condition(
        pg_list_search_where($words, $fields, array(), $charset),
        pg_list_search_where($words, array_merge($columns, pg_product_search_columns('site'), pg_product_search_columns('options')), array(), $charset),
        $items_that_can_appear_in_search_results,
        $added_items
    );
}

/**
 * The products a search finds by columns only a product has: its MPN and
 * GTIN ('site') or its attribute options ('options'), as the shop's search
 * box reads them. A variant set comes for its variant, under
 * the rules of every other field.
 *
 * @param string $where 'site' or 'options'
 * @return array array('items' => …, 'added_items' => …)
 */
function get_catalog_search_results_for_codes($where, $search_query, $items_that_can_appear_in_search_results, $added_items)
{
    return get_catalog_search_results_for_condition(
        array('sql' => '(1 = 0)', 'params' => array()),
        pg_list_search_where(array((string) $search_query), pg_product_search_columns($where), array(), pg_list_search_connection_charset()),
        $items_that_can_appear_in_search_results,
        $added_items
    );
}

/**
 * The catalog items a search finds in the translated texts of a page served
 * in another language (pg_tr_search_catalog()), in its order, under the same
 * rules as the source search; none in the source language.
 *
 * @return array array('items' => …, 'added_items' => …)
 */
function get_catalog_search_results_translated($search_query, $items_that_can_appear_in_search_results, $added_items)
{
    $keys = function_exists('pg_tr_search_catalog') ? pg_tr_search_catalog($search_query) : array();

    if (!$keys) {
        return array('items' => array(), 'added_items' => $added_items);
    }

    $ids = array('product' => array(0), 'product_group' => array(0));

    foreach ($keys as $key) {
        list($type, $id) = explode(':', $key);
        $ids[$type][] = (int) $id;
    }

    return get_catalog_search_results_for_condition(
        array('sql' => '(id IN (' . implode(',', $ids['product_group']) . '))', 'params' => array()),
        array('sql' => '(products.id IN (' . implode(',', $ids['product']) . '))', 'params' => array()),
        $items_that_can_appear_in_search_results,
        $added_items,
        array_flip($keys)
    );
}

/**
 * The sort key of a catalog search item: its lower-cased name, or, for a
 * ranked (translated) search, the position of the row that found it. Pure.
 *
 * @param array|null $rank key => position
 * @param string     $key  "product:<id>" or "product_group:<id>"
 * @param string     $name
 * @return string|int
 */
function _catalog_search_sort_key($rank, $key, $name)
{
    if ($rank === null) {
        return mb_strtolower((string) $name);
    }

    return isset($rank[$key]) ? (int) $rank[$key] : PHP_INT_MAX;
}

/**
 * The select product groups and the products (or their select groups) that
 * meet a condition and may appear in the search, each once; sorted by name,
 * or by $rank ("product:<id>" / "product_group:<id>" => position) when given.
 */
function get_catalog_search_results_for_condition($group_condition, $product_condition, $items_that_can_appear_in_search_results, $added_items, $rank = null)
{
    // initialize array that will store items
    $items = array();
    // initialize array that will store data for sorting, read by a ranked search only
    $item_names = array();
    // The lists come and go as plain lists of ids; they are asked for every
    // matched row, so here they are keyed by id.
    $allowed_groups = array_fill_keys($items_that_can_appear_in_search_results['product_groups'], true);
    $allowed_products = array_fill_keys($items_that_can_appear_in_search_results['products'], true);
    $listed_groups = array_fill_keys($added_items['product_groups'], true);
    $listed_products = array_fill_keys($added_items['products'], true);
    // get all select product groups where the field matches the comparison
    $query = "SELECT

            id,

            name,

            short_description

        FROM product_groups

        WHERE

            (enabled = '1')

            AND (display_type = 'select')

            AND " . $group_condition['sql'];
    $result = db_q($query, $group_condition['params']) or output_error(lang('Query failed.'));
    // loop through product groups in order to add them to array
    while ($row = mysqli_fetch_assoc($result)) {
        // if this product group can appear in search results and it has not been added already, then add it
        if (isset($allowed_groups[$row['id']]) && !isset($listed_groups[$row['id']])) {
            $items[] = array(
                'id' => $row['id'],
                'name' => $row['name'],
                'short_description' => $row['short_description'],
                'display_type' => 'select',
                'type' => 'product group'
            );
            if ($rank !== null) {
                $item_names[] = _catalog_search_sort_key($rank, 'product_group:' . $row['id'], $row['name']);
            }
            // remember that this product group has been added
            $added_items['product_groups'][] = $row['id'];
            $listed_groups[$row['id']] = true;
        }
    }
    // get all products that are in a product group where the product's field matches the comparison
    $query = "SELECT

            products.id as product_id,

            products.name as product_name,

            products.short_description as product_short_description,

            product_groups.id as product_group_id,

            product_groups.name as product_group_name,

            product_groups.short_description as product_group_short_description,

            product_groups.display_type as product_group_display_type

        FROM products_groups_xref

        LEFT JOIN products ON products_groups_xref.product = products.id

        LEFT JOIN product_groups ON products_groups_xref.product_group = product_groups.id

        WHERE

            (products.enabled = '1')

            AND (product_groups.enabled = '1')

            AND " . $product_condition['sql'];
    $result = db_q($query, $product_condition['params']) or output_error(lang('Query failed.'));
    // loop through products in order to add the product or its product group to the array
    while ($row = mysqli_fetch_assoc($result)) {
        // if this product's product group is a browse product group, then add continue to determine if product should be added to array
        if ($row['product_group_display_type'] == 'browse') {
            // if this product can appear in search results and it has not been added already, then add it
            if (isset($allowed_products[$row['product_id']]) && !isset($listed_products[$row['product_id']])) {
                $items[] = array(
                    'id' => $row['product_id'],
                    'name' => $row['product_name'],
                    'short_description' => $row['product_short_description'],
                    'type' => 'product'
                );
                if ($rank !== null) {
                    $item_names[] = _catalog_search_sort_key($rank, 'product:' . $row['product_id'], $row['product_name']);
                }
                // remember that this product has been added
                $added_items['products'][] = $row['product_id'];
                $listed_products[$row['product_id']] = true;
            }
            // else this product's product group is a select product group, so continue to determine if we should add product group to array
            // because we don't want to forward the customer directly to the product
        } else {
            // if this product group can appear in search results and it has not been added already, then add it
            if (isset($allowed_groups[$row['product_group_id']]) && !isset($listed_groups[$row['product_group_id']])) {
                $items[] = array(
                    'id' => $row['product_group_id'],
                    'name' => $row['product_group_name'],
                    'short_description' => $row['product_group_short_description'],
                    'display_type' => 'select',
                    'type' => 'product group'
                );
                if ($rank !== null) {
                    $item_names[] = _catalog_search_sort_key($rank, 'product:' . $row['product_id'], $row['product_group_name']);
                }
                // remember that this product group has been added
                $added_items['product_groups'][] = $row['product_group_id'];
                $listed_groups[$row['product_group_id']] = true;
            }
        }
    }
    // the rows are in the items now; a large shop's are let go before the sort
    mysqli_free_result($result);
    // sort the items by name, or by their translated rank
    if ($rank === null) {
        $items = pg_catalog_browse_sort($items);
    } else {
        array_multisort($item_names, $items);
    }

    return array(
        'items' => $items,
        'added_items' => $added_items
    );
}
function require_cookies()
{
    // if cookies are required and the session cookie did not come, then output error to the visitor
    if ((isset($_POST['require_cookies']) == true) && ($_POST['require_cookies'] == 'true') && (isset($_COOKIE[session_name()]) == false)) {
        output_error(pg_session_refusal_page($_COOKIE));
    }
}
function get_query_string_for_page_url($page_type, $item_id, $item_type)
{
    $query_string = '';
    // if there is an item id, then check certain page types to see if a query string needs to be added
    if ($item_id != '0') {
        // switch between the different item types and add any needed URL parameters
        switch ($page_type) {
            case 'catalog':
            case 'catalog detail':
                $address_name = '';
                // get the address name
                $address_name = get_catalog_item_address_name_from_id($item_id, $item_type);
                // if the address name is not blank, then set the query string to it
                if ($address_name != '') {
                    $query_string = '/' . $address_name;
                    // else set the query string to blank
                } else {
                    $query_string = '';
                }
                break;
            case 'calendar event view':
                $query_string = '?id=' . $item_id;
                break;
            case 'form item view':
                // get the reference code for this item
                $query = "SELECT reference_code FROM forms WHERE id = ?";
                $result = db_q($query, array((string) $item_id)) or output_error(lang('Query failed.'));
                $row = mysqli_fetch_assoc($result);
                $query_string = '?r=' . $row['reference_code'];
                break;
            default:
                // A designed page that shows one product (a catalog_item_view
                // widget, pg_comment_thread_page_type()) holds the comments
                // of the product or group in its address, as catalog detail.
                if (($item_type === 'product') || ($item_type === 'product_group')) {
                    $address_name = get_catalog_item_address_name_from_id($item_id, $item_type);
                    $query_string = ($address_name != '') ? '/' . $address_name : '';
                }
                break;
        }
    }
    return $query_string;
}
// The first n for which "<address name>[n]" is free in both tables. $excluded
// (pg_catalog_address_excluded_ids()) skips the item being saved, so its own
// "[n]" counts as free and a save does not move it to the next number.
function get_duplicate_catalog_item_address_name_number($address_name, $number = 1, $excluded = null)
{
    if (!is_array($excluded)) {
        $excluded = pg_catalog_address_excluded_ids(0);
    }
    // assume that the address name does not already exist until we find out otherwise
    $address_name_exists = false;
    // check products table to see if there is already a product with an address name that matches the one we want to use
    $query = "SELECT id FROM products where address_name = ? AND id != ?";
    $result = db_q($query, array($address_name . '[' . $number . ']', $excluded['products'])) or output_error(lang('Query failed.'));
    // if there is a result, then there is already a product with that address name
    if (mysqli_num_rows($result) > 0) {
        $address_name_exists = true;
    }
    // check product groups table to see if there is already a product group with an address name that matches the one we want to use
    $query = "SELECT id FROM product_groups where address_name = ? AND id != ?";
    $result = db_q($query, array($address_name . '[' . $number . ']', $excluded['product_groups'])) or output_error(lang('Query failed.'));
    // if there is a result, then there is already a product group with that address name
    if (mysqli_num_rows($result) > 0) {
        $address_name_exists = true;
    }
    // if the address name already exists, then use recursion to try to get a different address name
    if ($address_name_exists == true) {
        return get_duplicate_catalog_item_address_name_number($address_name, $number + 1, $excluded);
    } else {
        return $number;
    }
}
// Latin letters carrying a mark, written as the letter without it.
//
// Not a general transliteration: it covers the alphabets this software is
// actually used in, which is what a URL segment needs. Turkish first, because
// its dotless i and dotted I are the pair that most often breaks an address.
//
// The table itself is pg_transliterate_ascii_table(); this applies it.
//
// For comparing, sorting and searching. An address or a file name is spelled
// by pg_address_to_ascii() (address_letters.php), which knows more letters;
// they are not added here, or a Cyrillic value would equal a Latin one.
function pg_transliterate_to_ascii($text)
{
    static $accented = null;
    static $plain = null;

    if ($accented === null) {
        $table = pg_transliterate_ascii_table();
        $accented = array_keys($table);
        $plain = array_values($table);
    }

    return str_replace($accented, $plain, (string) $text);
}

// The accented letters pg_transliterate_to_ascii() replaces, as
// accented => plain. pg_address_ascii_table() starts with them.
function pg_transliterate_ascii_table()
{
    static $table = null;

    if ($table !== null) {
        return $table;
    }

    $accented = array(
        'ı','İ','ş','Ş','ğ','Ğ','ü','Ü','ö','Ö','ç','Ç',
        'á','à','â','ä','ã','å','ā','Á','À','Â','Ä','Ã','Å','Ā',
        'é','è','ê','ë','ē','É','È','Ê','Ë','Ē',
        'í','ì','î','ï','ī','Í','Ì','Î','Ï','Ī',
        'ó','ò','ô','õ','ø','ō','Ó','Ò','Ô','Õ','Ø','Ō',
        'ú','ù','û','ũ','ū','Ú','Ù','Û','Ũ','Ū',
        'ñ','Ñ','ý','ÿ','Ý','ć','č','Ć','Č','ď','đ','Ď','Đ',
        'ł','Ł','ń','ň','Ń','Ň','ř','Ř','ś','š','Ś','Š',
        'ť','Ť','ź','ż','ž','Ź','Ż','Ž','æ','Æ','œ','Œ','ß');

    $plain = array(
        'i','I','s','S','g','G','u','U','o','O','c','C',
        'a','a','a','a','a','a','a','A','A','A','A','A','A','A',
        'e','e','e','e','e','E','E','E','E','E',
        'i','i','i','i','i','I','I','I','I','I',
        'o','o','o','o','o','o','O','O','O','O','O','O',
        'u','u','u','u','u','U','U','U','U','U',
        'n','N','y','y','Y','c','c','C','C','d','d','D','D',
        'l','L','n','n','N','N','r','R','s','s','S','S',
        't','T','z','z','z','Z','Z','Z','ae','AE','oe','OE','ss');

    $table = array_combine($accented, $plain);

    return $table;
}

/**
 * The id each table's clash check skips for an item being saved: its own row,
 * in its own table only. A product and a product group share no id space, so
 * product 5 must still see product group 5's address name. An unnamed type
 * skips the id in both tables, as callers that do not pass one always did.
 * Pure.
 *
 * @param int|string $item_id   '' or 0 for a new item
 * @param string     $item_type 'product', 'product_group' or ''
 * @return array products, product_groups (ids as strings, '0' for none)
 */
function pg_catalog_address_excluded_ids($item_id, $item_type = '')
{
    $id = (string) (int) $item_id;

    return array(
        'products'       => (($item_type === '') || ($item_type === 'product')) ? $id : '0',
        'product_groups' => (($item_type === '') || ($item_type === 'product_group')) ? $id : '0',
    );
}

/**
 * The path segment a catalog name becomes, before it is made unique: the
 * letters spelled in ASCII, anything else an underscore, no runs or ends of
 * them, 'item' when nothing is left. Pure.
 *
 * @param string $address_name
 * @return string
 */
function pg_catalog_address_slug($address_name)
{
    return pg_catalog_address_of_ascii(pg_address_to_ascii(trim($address_name)));
}

/**
 * The same from a name whose letters are already spelled in ASCII. Pure.
 *
 * @param string $address_name
 * @return string
 */
function pg_catalog_address_of_ascii($address_name)
{
    // Everything that is not allowed becomes an underscore rather than
    // disappearing, so two different names cannot collapse into one.
    $address_name = preg_replace('/[^A-Za-z0-9\[\]_-]/', '_', $address_name);

    // A run of separators reads as one, and neither end should start or finish
    // on one.
    $address_name = preg_replace('/_{2,}/', '_', $address_name);
    $address_name = trim($address_name, '_');

    // address_name is varchar(255). The name is cut here, before the
    // uniqueness check, leaving room for a "[n]" suffix: cut later by the
    // column, two long names and their suffixes would end up the same.
    if (strlen($address_name) > 245) {
        $address_name = trim(substr($address_name, 0, 245), '_');
    }

    // An address written entirely in a script this cannot transliterate -
    // Arabic, Hebrew, Chinese - reduces to nothing. An empty path segment is
    // not an address, so fall back to a placeholder and let the duplicate
    // numbering make each one unique.
    if ($address_name === '') {
        $address_name = 'item';
    }

    return $address_name;
}

/**
 * @param string     $address_name
 * @param int|string $item_id   the item being saved, '' for a new one
 * @param string     $item_type 'product' or 'product_group' when $item_id is
 *                              given (pg_catalog_address_excluded_ids())
 * @return string
 */
function prepare_catalog_item_address_name($address_name, $item_id = '', $item_type = '')
{
    $excluded = pg_catalog_address_excluded_ids($item_id, $item_type);
    // Prepare the address name for the database.
    //
    // This value becomes a path segment: /katalog/<address name>. Anything
    // outside plain ASCII cannot survive that reliably - IIS decodes the
    // request path and re-encodes it into the server's ANSI codepage, so a
    // product called "kahve-fincani" with Turkish letters in it ends up at an
    // address that does not match what is stored, and the product cannot be
    // reached by its own URL at all. The same trap is documented for page
    // names in seo.php, where it is only reported; here it is prevented.
    //
    // Turkish letters are transliterated rather than dropped, so "Çay Bardağı"
    // becomes "Cay_Bardagi" and still reads as itself.
    //
    // Square brackets stay: get_duplicate_catalog_item_address_name_number()
    // appends "[1]" to make a duplicate unique, and this function runs again
    // over an address that already carries one. Hyphen and underscore stay
    // because they are the ordinary word separators in an address.
    $address_name = pg_catalog_address_slug($address_name);
    // assume that the address name does not already exist until we find out otherwise
    $address_name_exists = false;
    // check products table to see if there is already a product with an address name that matches the one we want to use
    $query = "SELECT id FROM products where address_name = ? AND id != ?";
    $result = db_q($query, array((string) $address_name, $excluded['products'])) or output_error(lang('Query failed.'));
    // if there is a result, then there is already a product with that address name
    if (mysqli_num_rows($result) > 0) {
        $address_name_exists = true;
    }
    // check product groups table to see if there is already a product group with an address name that matches the one we want to use
    $query = "SELECT id FROM product_groups where address_name = ? AND id != ?";
    $result = db_q($query, array((string) $address_name, $excluded['product_groups'])) or output_error(lang('Query failed.'));
    // if there is a result, then there is already a product group with that address name
    if (mysqli_num_rows($result) > 0) {
        $address_name_exists = true;
    }
    // if the address name already exists then create a unique address name
    if ($address_name_exists == true) {
        $address_name .= '[' . get_duplicate_catalog_item_address_name_number($address_name, 1, $excluded) . ']';
    }
    return $address_name;
}
/**
 * The catalog item address in a page parameter ("urun-detay/masa-lambasi"):
 * the part after the first slash; '' when there is no slash, nothing after
 * it, or the parameter is not a string (page[]=…). Pure.
 *
 * @param mixed $page_parameter $_GET['page']
 * @return string
 */
function pg_catalog_address_from_page_parameter($page_parameter)
{
    if (!is_string($page_parameter)) {
        return '';
    }

    $slash = strpos($page_parameter, '/');

    if ($slash === false) {
        return '';
    }

    return (string) substr($page_parameter, $slash + 1);
}

function get_catalog_item_from_url($forget = false)
{
    // Memoised per request. The render path calls this between two and five
    // times for a single catalog detail page (get_page_content.php lines 2172,
    // 3074, 3409, 3431, 5043), and every call re-ran the same two lookups.
    // Visitor tracking calls it once more at the end of the request, so
    // caching also keeps the new tracking free rather than adding a query.
    //
    // "Per request" holds for a request, which renders one page. A process that
    // renders many - the search indexer, the SEO structure pass - has to be
    // able to forget, or every catalog detail page after the first resolves to
    // the first one's product.
    static $cached = null;

    if ($forget) {
        $cached = null;
        return null;
    }

    if ($cached !== null) {
        return $cached;
    }

    $address_name = pg_catalog_address_from_page_parameter(isset($_GET['page']) ? $_GET['page'] : '');
    $item_id = '';
    $item_image_name = '';
    $item_type = '';
    $item_name = '';
    $item_enabled = '';
    $item_short_description = '';
    $item_full_description = '';
    $item_address_name = '';
    $item_price = '';
    $item_selection_type = '';
    $item_brand = '';
    $item_meta_description = '';
    $item_mpn = '';
    $item_gtin = '';
    $item_inventory = '';
    $item_inventory_quantity = '';
    $item_backorder = '';
    $item_preorder = array();

    // get the product group if there is one
    $query = "SELECT
            id,
            image_name,
            name,
            enabled,
            short_description,
            full_description,
            address_name
        FROM product_groups

        WHERE address_name = ?";
    // An empty address shows no item: a lookup would find any row whose
    // address name is blank.
    $result = false;

    if ($address_name !== '') {
        $result = db_q($query, array($address_name)) or output_error(lang('Query failed.'));
    }

    // if a product group was found, then set its information
    if ($result && (mysqli_num_rows($result) > 0)) {
        $row = mysqli_fetch_assoc($result);
        $item_id = $row['id'];
        $item_image_name = $row['image_name'];
        $item_type = 'product group';
        $item_name = $row['name'];
        $item_enabled = $row['enabled'];
        $item_short_description = $row['short_description'];
        $item_full_description = $row['full_description'];
        $item_address_name = $row['address_name'];
        // else a product group was not found, so check for a product
    } elseif ($address_name !== '') {
        $query = "SELECT
                id,
                name,
                image_name,
                enabled,
                short_description,
                full_description,
                address_name,
                products.price as price,
                products.selection_type as selection_type,
                products.brand as brand,
                products.meta_description as meta_description,
                products.mpn as mpn,
                products.gtin as gtin,
                inventory,
                " . pg_stock_web_sql('products') . " AS inventory_quantity,
                backorder" . pg_preorder_select_sql('products', pg_product_preorder_ready()) . "
            FROM products

            WHERE address_name = ?";
        $result = db_q($query, array($address_name)) or output_error(lang('Query failed.'));
        // if a product was found, then set its information
        if (mysqli_num_rows($result) > 0) {
            $row = mysqli_fetch_assoc($result);
            $item_id = $row['id'];
            $item_image_name = $row['image_name'];
            $item_type = 'product';
            $item_name = $row['name'];
            $item_enabled = $row['enabled'];
            $item_short_description = $row['short_description'];
            $item_full_description = $row['full_description'];
            $item_address_name = $row['address_name'];
            $item_price = $row['price'];
            $item_selection_type = $row['selection_type'];
            $item_brand = $row['brand'];
            $item_meta_description = $row['meta_description'];
            $item_mpn = $row['mpn'];
            $item_gtin = $row['gtin'];
            $item_inventory = $row['inventory'];
            $item_inventory_quantity = $row['inventory_quantity'];
            $item_backorder = $row['backorder'];
            $item_preorder = array_intersect_key($row, array('preorder' => 0, 'preorder_date' => 0, 'preorder_parts_date' => 0, 'preorder_limit' => 0, 'preorder_product_id' => 0));
        }
    }
    // What only pages closed to the visitor list is not there. A background
    // pass that names an item scores its page for the site's own reports.
    if (($item_id !== '') && !pg_seo_rendering()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

        if (($item_type === 'product group') ? pg_catalog_group_closed($item_id) : pg_catalog_product_closed($item_id)) {
            $item_id = $item_image_name = $item_type = $item_name = $item_enabled = $item_short_description = $item_full_description = '';
            $item_address_name = $item_price = $item_selection_type = $item_brand = $item_meta_description = $item_mpn = $item_gtin = '';
            $item_inventory = $item_inventory_quantity = $item_backorder = '';
            $item_preorder = array();
        }
    }

    // Tell visitor tracking which catalog item this request actually showed.
    // Without this the hourly report only ever sees the host page name, which
    // is the same string ('urun-detay') for every product on the site.
    if ($item_id !== '') {
        pg_track_content(($item_type == 'product group') ? 'product_group' : 'product', $item_id);
    }

    $cached = array(
        'id' => $item_id,
        'image_name' => $item_image_name,
        'type' => $item_type,
        'name' => $item_name,
        'enabled' => $item_enabled,
        'short_description' => $item_short_description,
        'full_description' => $item_full_description,
        'address_name' => $item_address_name,
        'price' => $item_price,
        'selection_type' => $item_selection_type,
        'brand' => $item_brand,
        'meta_description' => $item_meta_description,
        'mpn' => $item_mpn,
        'gtin' => $item_gtin,
        'inventory' => $item_inventory,
        'inventory_quantity' => $item_inventory_quantity,
        'backorder' => $item_backorder
    ) + $item_preorder;

    return $cached;
}
function get_catalog_item_address_name_from_id($item_id, $item_type)
{
    // if the item type is product group then set sql table accordingly
    if (($item_type == 'product group') || ($item_type == 'product_group')) {
        $sql_table = 'product_groups';
        // else the item type is a product so set the sql tabel accordingly
    } else {
        $sql_table = 'products';
    }
    // get the item id based off of the item type
    $query = "SELECT address_name FROM $sql_table WHERE id = ?";
    $result = db_q($query, array((string) $item_id)) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);
    // A deleted item (a stale catalog menu or link) has no address name.
    $address_name = $row ? $row['address_name'] : '';
    // return the address name
    return $address_name;
}
function get_checkboxes_for_items_user_can_edit($item_type, $selected_ids = array())
{
    $output = '';
    $sql_table = '';
    $sql_columns = '';
    $sql_where = '';
    // prepare tables and columns for sql
    switch ($item_type) {
        case 'ad_regions':
            $sql_table = 'ad_regions';
            $sql_columns = '

                id,

                name';
            break;
        case 'common_regions':
            $sql_table = 'cregion';
            $sql_columns = '

                cregion_id as id,

                cregion_name as name';
            $sql_where = '

                WHERE cregion_designer_type = "no"
                AND ' . pg_common_region_not_converted_sql() . '';
            break;
        case 'shared_components':
            // The visual designer's components a designer opened to content
            // editors (schema 11.0.8); a system widget never opens.
            if (!pg_schema_has('shared_components', 'content_editable')) {
                return '';
            }
            $sql_table = 'shared_components';
            $sql_columns = 'id, name';
            $sql_where = "WHERE (content_editable = 1) AND ((system_region_config IS NULL) OR (system_region_config = ''))";
            break;
        case 'menus':
            $sql_table = 'menus';
            $sql_columns = '

                id,

                name';
            break;
    }
    $items = array();
    // get items from database
    $query = "SELECT

            $sql_columns

        FROM $sql_table

        $sql_where

        ORDER BY name ASC";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        $items[] = $row;
    }
    // format item type for checkboxes
    $item_type = mb_substr($item_type, 0, -1);
    // loop through each item and build checkbox options
    foreach ($items as $item) {
        $checked = '';
        // if the item id is in the selected items array, then check this checkbox
        if (in_array($item['id'], $selected_ids) == true) {
            $checked = ' checked="checked"';
        }
        $output .= '<div class="form-field"><input type="checkbox" name="' . $item_type . '_' . $item['id'] . '" id="' . $item_type . '_' . $item['id'] . '" value="1" class="check multiselect-checkbox"' . $checked . ' /><label class="" for="' . $item_type . '_' . $item['id'] . '">' . h($item['name']) . '</label></div>';
    }
    return $output;
}
function get_items_user_can_edit($item_type, $user_id)
{
    $sql_table = '';
    $sql_columns = '';
    // prepare tables and columns for sql
    switch ($item_type) {
        case 'ad_regions':
            $sql_table = 'users_ad_regions_xref';
            $sql_columns = 'ad_region_id';
            break;
        case 'common_regions':
            $sql_table = 'users_common_regions_xref';
            $sql_columns = 'common_region_id';
            break;
        case 'shared_components':
            if (!pg_schema_has('users_shared_components_xref')) {
                return array();
            }
            $sql_table = 'users_shared_components_xref';
            $sql_columns = 'shared_component_id';
            break;
        case 'contact_groups':
            $sql_table = 'users_contact_groups_xref';
            $sql_columns = 'contact_group_id';
            break;
        case 'calendars':
            $sql_table = 'users_calendars_xref';
            $sql_columns = 'calendar_id';
            break;
        case 'menus':
            $sql_table = 'users_menus_xref';
            $sql_columns = 'menu_id';
            break;
    }
    $items_user_can_edit = array();
    // get the items that this user can edit
    $query = "SELECT $sql_columns as id

        FROM $sql_table

        WHERE user_id = ?";
    $result = db_q($query, array((string) $user_id)) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        $items_user_can_edit[] = $row['id'];
    }
    return $items_user_can_edit;
}

/**
 * Write a user's grants on shared components from a submitted user form
 * (fields shared_component_<id> = 1).
 *
 * The form lists only the components open to content editors, so only their
 * rows are rewritten: a grant on a component a designer closed again stays,
 * and is in force again when the component is opened.
 *
 * @param int   $user_id
 * @param array $source  the submitted fields, usually $_POST
 */
function pg_save_shared_component_grants($user_id, array $source)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !pg_schema_has('users_shared_components_xref') || !pg_schema_has('shared_components', 'content_editable')) {
        return;
    }

    $open = array_map('intval', (array) db_values(
        "SELECT id FROM shared_components
         WHERE (content_editable = 1) AND ((system_region_config IS NULL) OR (system_region_config = ''))"));

    if (!$open) {
        return;
    }

    $given = array_diff(array_map('intval', (array) db_values("SELECT shared_component_id FROM users_shared_components_xref WHERE user_id = '$user_id'")), $open);

    foreach ($open as $id) {
        if ((string) ($source['shared_component_' . $id] ?? '') === '1') {
            $given[] = $id;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php');
    pg_list_links_replace('users_shared_components_xref', 'user_id', $user_id, 'shared_component_id', $given) or output_error('Query failed.');
}
function add_edit_button_for_images($object_type = '', $object_id = 0, $content = '', $column_to_update = '')
{
    // If this is for a form list view or form item view, then do not add buttons for GIF's,
    // because for GIF's we have to save a new copy as a PNG because of a Image Editor limitation,
    // and we do not currently support saving a new copy for images in form list views and form item views.
    if (($object_type == 'form_list_view') || ($object_type == 'form_item_view')) {
        $allowed_file_extensions = 'jpg|jpeg|png';
        // Otherwise this is not for a form list view or form item view, so include GIF as an allowed format.
    } else {
        $allowed_file_extensions = 'gif|jpg|jpeg|png';
    }
    // if curl is installed, and if there are image tags in the content, then add edit container to the images
    if ((function_exists('curl_init') == true) && (preg_match_all('/(<img.*?src="(.*?(' . $allowed_file_extensions . '))".*?>)/i', $content, $matches, PREG_SET_ORDER) != 0)) {
        // loop through all images in order to add an edit button to each image
        foreach ($matches as $match) {
            $image_source = trim($match[2]);
            // Remove {path} from the image source so that we can find the image name.
            $image_source = str_replace('{path}', '', $image_source);
            // If there is a slash in the image source,
            // then get image name by looking at content after last slash.
            if (mb_strpos($image_source, '/') !== false) {
                $position_of_last_slash = mb_strrpos($image_source, '/');
                $image_name = mb_substr($image_source, $position_of_last_slash + 1);
                // Otherwise, the image name is the whole source.
            } else {
                $image_name = $image_source;
            }
            $image_name = trim($image_name);
            $image_name = rawurldecode($image_name);
            // get the image content
            $image_content = $match[0];
            // if there is an ID for the image, then set image id to it so that it can be passed into javascript function
            if (preg_match('/id="(.*?)"/i', $image_content, $id) != 0) {
                $image_id = unhtmlspecialchars($id[1]);
                // else, add an ID to the image
            } else {
                // get a unique image id
                $image_id = 'software_image_' . get_unique_image_id($image_name);
                // update the image tag with the id
                $image_content = preg_replace('/<img(.*?)>/i', '<img$1 id="' . h($image_id) . '">', $image_content, 1);
            }
            // if there is a mouseover event for the image, then add our js function call to it
            if (preg_match('/onmouseover=".*?"/i', $image_content) != 0) {
                $image_content = preg_replace('/onmouseover="(.*?)"/i', 'onmouseover="software_show_or_hide_image_edit_button(\'' . h(escape_javascript($image_id)) . '\', event); $1"', $image_content, 1);
                // else, add onmouseover event to image tag
            } else {
                $image_content = preg_replace('/<img(.*?)>/i', '<img$1 onmouseover="software_show_or_hide_image_edit_button(\'' . h(escape_javascript($image_id)) . '\', event);">', $image_content, 1);
            }
            // if there is a onmouseout event for the image, then add our js function call to it
            if (preg_match('/onmouseout=".*?"/i', $image_content) != 0) {
                $image_content = preg_replace('/onmouseout="(.*?)"/i', 'onmouseout="software_show_or_hide_image_edit_button(\'' . h(escape_javascript($image_id)) . '\', event); $1"', $image_content, 1);
                // else, add onmouseover event to image tag
            } else {
                $image_content = preg_replace('/<img(.*?)>/i', '<img$1 onmouseout="software_show_or_hide_image_edit_button(\'' . h(escape_javascript($image_id)) . '\', event);">', $image_content, 1);
            }
            // remove any left over spaces
            $image_content = str_replace('  ', ' ', $image_content);
            // The edit button opens the image editor on this page
            // (pg_image_editor_includes()); a copy is put in this content.
            $image_content .= '<a id="software_edit_button_for_' . h($image_id) . '" href="#" data-pg-image-edit="' . h($image_name) . '" data-pg-image-object="' . h($object_type) . '" data-pg-image-object-id="' . h($object_id) . '" data-pg-image-column="' . h($column_to_update) . '" style="background: #7a7a7a63;cursor:pointer;border: 1px dashed #fff;height:auto;position: absolute; left: 0px; top: 0px; display: none; padding: .5em; margin: 0; text-decoration: none; z-index: 9;border-bottom-right-radius: 5px !important;" title="' . lang('Edit in Artifact Canvas') . ' (' . h($image_name) . ')" onmouseover="software_show_or_hide_image_edit_button(\'' . h(escape_javascript($image_id)) . '\', event);" onmouseout="software_show_or_hide_image_edit_button(\'' . h(escape_javascript($image_id)) . '\', event);"><img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/pinegrap-mascot.svg" width="32" height="32" alt="' . lang('Edit in Artifact Canvas') . '"></a>';
            // output the image we created above with a link around it
            $content = preg_replace('/' . escape_regex($match[0]) . '/i', pg_regex_replacement($image_content), $content, 1);
        }
    }
    return $content;
}
// global array used to create unique image id
$image_ids_in_array = array();
// the following function is used in order to generate id's for images, so that the image edit button can be added
function get_unique_image_id($image_name, $number = 0)
{
    global $image_ids_in_array;
    $image_id = '';
    // if the number is greater than zero, then add an underscore with the number to the image name
    if ($number > 0) {
        $image_id = $image_name . '_' . $number;
        // else just use the image name as the id
    } else {
        $image_id = $image_name;
    }
    // if the current image name is already in the array, then call this function again until a unique id is found
    if (in_array($image_id, $image_ids_in_array) === true) {
        return get_unique_image_id($image_name, $number + 1);
    }
    // add the image id to the array
    $image_ids_in_array[] = $image_id;
    return $image_id;
}
function update_image_in_content($content, $original_image_name, $new_image_name)
{
    return pg_update_image_in_content($content, $original_image_name, $new_image_name, function ($name) {
        $size = @getimagesize(FILE_DIRECTORY_PATH . '/' . $name);

        return is_array($size) ? array((int) $size[0], (int) $size[1]) : null;
    });
}

/**
 * update_image_in_content() with the image size read through $image_size
 * (file name => array(width, height), or null when it cannot be read), so
 * the tag rewrite itself has no file system. Pure apart from that callable.
 *
 * Every tag of the image is replaced as written: the rest of the content and
 * the tag's other attributes ("$5 off" in an alt text) are never read as
 * back references.
 *
 * @param string   $content
 * @param string   $original_image_name
 * @param string   $new_image_name
 * @param callable $image_size
 * @return string
 */
function pg_update_image_in_content($content, $original_image_name, $new_image_name, $image_size)
{
    // if there are image tags in the content that are in the files directory, then find the image that needs to be updated and update it's attributes
    if (preg_match_all('/<img.*?src="(.*?)".*?>/i', $content, $matches) != 0) {
        // split image tags and names into their own arrays
        $image_tags = $matches[0];
        $image_sources = $matches[1];
        // Loop through the image sources and see if they match the image we are needing to update.
        foreach ($image_sources as $key => $image_source) {
            // Remove {path} from the image source so that we can find the image name.
            $image_source = str_replace('{path}', '', $image_source);
            // The version a saved region may hold (?v=) and a fragment are no
            // part of the name; an encoded ? or # is.
            $image_source = preg_replace('/[?#].*$/s', '', $image_source);
            // If there is a slash in the image source,
            // then get image name by looking at content after last slash.
            if (mb_strpos($image_source, '/') !== false) {
                $position_of_last_slash = mb_strrpos($image_source, '/');
                $image_name = mb_substr($image_source, $position_of_last_slash + 1);
                // Otherwise, the image name is the whole source.
            } else {
                $image_name = $image_source;
            }
            $image_name = trim($image_name);
            // If this is the image that we need to update, then update it.
            if (($image_name == $original_image_name) || ($image_name == encode_url_path($original_image_name))) {
                // set the image tag content in a variable
                $image_content = $image_tags[$key];
                // If the orignal file name is different than the current file name,
                // then update the src, title and alt attributes in the image tag.
                if ($original_image_name != $new_image_name) {
                    $image_content = preg_replace('/src=".*?"/i', pg_regex_replacement('src="{path}' . h($new_image_name) . '"'), $image_content);
                    $image_content = preg_replace('/alt=".*?"/i', pg_regex_replacement('alt="' . h($new_image_name) . '"'), $image_content);
                    $image_content = preg_replace('/title=".*?"/i', pg_regex_replacement('title="' . h($new_image_name) . '"'), $image_content);
                }
                // Get the dimensions of the new image; a file whose size
                // cannot be read keeps the tag's own dimensions.
                $dimensions = call_user_func($image_size, $new_image_name);
                if (!is_array($dimensions)) {
                    $content = str_replace($image_tags[$key], $image_content, $content);
                    continue;
                }
                $image_width = (int) $dimensions[0];
                $image_height = (int) $dimensions[1];
                // Update the width and height attributes in the image tag.
                // The standard image plugin for CKEditor uses style="width: 100px; height: 100px;"
                // instead of width="100" height="100", so we have added support for that
                // format also.  We have left the code for the old width="100" height="100"
                // for images that were entered with old editor or if someone manually enters
                // that type of format.
                // Only the width and height names themselves: not preceded by
                // a letter or dash (max-width, border-width, line-height,
                // data-height keep their values), and a style value only when
                // it is a number of pixels (100% or auto stays as written).
                $image_content = preg_replace('/(?<![\w-])width="[^"]*"/i', 'width="' . $image_width . '"', $image_content);
                $image_content = preg_replace('/(?<![\w-])width\s*:\s*[0-9.]+\s*px/i', 'width: ' . $image_width . 'px', $image_content);
                $image_content = preg_replace('/(?<![\w-])height="[^"]*"/i', 'height="' . $image_height . '"', $image_content);
                $image_content = preg_replace('/(?<![\w-])height\s*:\s*[0-9.]+\s*px/i', 'height: ' . $image_height . 'px', $image_content);
                // return the updated image tag
                $content = str_replace($image_tags[$key], $image_content, $content);
            }
        }
    }
    // return the content
    return $content;
}
// this function is responsible for checking content for variables, and replacing any variables with the content from the submitted form
function get_variable_submitted_form_data_for_content($current_page_id, $submitted_form_id, $content, $prepare_for_html = true)
{
    // if the content contains variables then replace them with data
    if (mb_strpos($content, '^^') !== false) {
        // get standard fields
        $standard_fields = get_standard_fields_for_view();

        // built up in the loop below, so it has to start out empty
        $sql_field_selects = '';

        // loop through all standard fields in order to prepare filters
        foreach ($standard_fields as $standard_field) {
            if ($sql_field_selects) {
                $separator = ",\n";
            } else {
                $separator = '';
            }
            $sql_field_selects .= $separator . $standard_field['sql_name'] . " as " . $standard_field['value'];
        }
        // get submitted form
        $query = "SELECT

                forms.id,

                forms.user_id as submitter_id,

                forms.form_editor_user_id,

                forms.page_id as custom_form_page_id,

                submitter.user_badge AS submitter_badge,

                submitter.user_badge_label AS submitter_badge_label,

                last_modifier.user_badge AS last_modifier_badge,

                last_modifier.user_badge_label AS last_modifier_badge_label,

                newest_comment_submitter.user_badge AS newest_comment_submitter_badge,

                newest_comment_submitter.user_badge_label AS newest_comment_submitter_badge_label,

                $sql_field_selects

            FROM forms

            LEFT JOIN user as submitter ON forms.user_id = submitter.user_id

            LEFT JOIN user as last_modifier ON forms.last_modified_user_id = last_modifier.user_id

            LEFT JOIN submitted_form_info ON ((forms.id = submitted_form_info.submitted_form_id) AND (submitted_form_info.page_id = ?))

            LEFT JOIN comments AS newest_comment ON submitted_form_info.newest_comment_id = newest_comment.id

            LEFT JOIN user AS newest_comment_submitter ON newest_comment.created_user_id = newest_comment_submitter.user_id

            WHERE forms.id = ?";
        $result = db_q($query, array((string) $current_page_id, (string) $submitted_form_id)) or output_error(lang('Query failed.'));
        $submitted_form = mysqli_fetch_assoc($result);
        // get form data for all custom fields
        $query = "SELECT

                form_data.form_field_id,

                form_data.data,

                form_data.type as data_type,

                count(*) as number_of_values,

                form_fields.name,

                form_fields.type,

                form_fields.office_use_only as office_use_only,
                " . (pg_schema_has('form_fields', 'rules') ? "form_fields.rules," : "NULL AS rules,") . "

                files.name as file_name

            FROM form_data

            LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id

            LEFT JOIN files on form_data.file_id = files.id

            WHERE form_data.form_id = ?

            GROUP BY form_data.form_field_id";
        $result = db_q($query, array((string) $submitted_form['id'])) or output_error(lang('Query failed.'));
        // initialize array to remember which fields have data, for use with conditionals later
        $custom_fields_with_data = array();
        $fields = array();
        while ($row = mysqli_fetch_assoc($result)) {
            $fields[] = $row;
        }
        // The fields whose answer is the code of a record or the id of a
        // product or a page, and the stored rows of each.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reference_titles.php');
        $reference_kinds = pg_submitted_form_reference_kinds(array_column($fields, 'form_field_id'));
        $reference_values = array();
        // Field id => how its answer is stored, 'html' for a rich text.
        $data_types = array();
        // Field id => the stored answers of a field with options.
        $choices = array();
        // loop through all field data
        foreach ($fields as $field) {
            // if there is more than one value, get all values
            if ($field['number_of_values'] > 1) {
                $query = "SELECT data

                    FROM form_data

                    WHERE (form_id = ?) AND (form_field_id = ?)

                    ORDER BY id";
                $result = db_q($query, array((string) $submitted_form['id'], (string) $field['form_field_id'])) or output_error(lang('Query failed.'));
                $field['data'] = array();
                while ($row = mysqli_fetch_assoc($result)) {
                    $field['data'][] = $row['data'];
                }
            }
            $data = '';
            // if there are multiple data parts, prepare data string with commas for separation
            if (is_array($field['data']) == true) {
                foreach ($field['data'] as $data_part) {
                    if ($data != '') {
                        $data .= ', ';
                    }
                    $data .= $data_part;
                }
                // else there are not multiple data parts
            } else {
                // if there is a file name, use file name for data
                if ($field['file_name']) {
                    $data = $field['file_name'];
                    // else there is not a file name, so just use data
                } else {
                    // A star rating's number reads "4 / 5" (pg_cf_kind_answer_text()).
                    $data = pg_cf_kind_answer_text($field, $field['data']);
                }
            }
            $submitted_form['field_' . $field['form_field_id']] = $data;
            $data_types[(int) $field['form_field_id']] = (string) ($field['data_type'] ?? '');
            if (pg_cf_type_has_options($field['type'])) {
                $choices[(int) $field['form_field_id']] = $field['data'];
            }
            if (isset($reference_kinds[(int) $field['form_field_id']])) {
                $reference_values[(int) $field['form_field_id']] = (array) $field['data'];
            }
            // if there is data for this field, remember that for conditionals later;
            // an answer of blanks alone says nothing
            if (trim((string) $data) !== '') {
                $custom_fields_with_data[$field['name']] = true;
            }
        }
        // get custom fields
        $query = "SELECT

                id,

                name,

                type,

                wysiwyg

            FROM form_fields

            WHERE page_id = ?";
        $result = db_q($query, array((string) $submitted_form['custom_form_page_id'])) or output_error(lang('Query failed.'));
        $custom_fields = array();
        while ($row = mysqli_fetch_assoc($result)) {
            $custom_fields[] = $row;
        }
        // A form's own order_number or paid field is read before the payment
        // column of that name, whose value then stays out of the [[...]]
        // check below as well.
        $content_standard_fields = pg_form_view_standard_fields($standard_fields, $custom_fields);
        foreach ($standard_fields as $standard_field) {
            if (!in_array($standard_field, $content_standard_fields, true)) {
                unset($submitted_form[$standard_field['value']]);
            }
        }
        // get all conditionals
        preg_match_all('/\[\[(.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', $content, $conditionals, PREG_SET_ORDER);
        // loop through all conditionals
        foreach ($conditionals as $conditional) {
            $whole_string = $conditional[0];
            $positive_string = $conditional[1];
            $negative_string = $conditional[4] ?? '';
            $field_name = $conditional[2];
            // if field name is reference code and there is another field, use the other field,
            // because we don't want to use reference code for conditional checking
            if (($field_name == 'reference_code') && (preg_match('/\[\[(.*?\^\^reference_code\^\^.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', $whole_string, $conditional))) {
                $field_name = $conditional[2];
            }
            // assume that the field name is not valid, until we find out otherwise
            // we don't want to replace the conditional if the field name is not valid, so that a ^^name^^ conditional will be left alone if used with an e-mail campaign
            $field_name_valid = false;
            // loop through the standard fields in order to determine if the field name is a valid standard field name
            foreach ($content_standard_fields as $standard_field) {
                // if this standard field value matches the field name, then the field name is valid, so remember that and break out of the loop
                if ($standard_field['value'] == $field_name) {
                    $field_name_valid = true;
                    break;
                }
            }
            // if we don't know if the field name is valid yet, then loop through the custom fields in order to check if the field name is a valid custom field
            if ($field_name_valid == false) {
                foreach ($custom_fields as $custom_field) {
                    // if this custom field name matches the field name, then the field name is valid, so remember that and break out of the loop
                    if ($custom_field['name'] == $field_name) {
                        $field_name_valid = true;
                        break;
                    }
                }
            }
            // if the field name is valid, then replace conditional
            if ($field_name_valid == true) {
                // if there is data to output, use first part of conditional
                // $field_name comes from the layout and refers to a form field that the site owner
                // defined, so it can be any name at all.  Neither array is guaranteed to have a
                // matching key.
                if ((($submitted_form[$field_name] ?? '') != '') || (($custom_fields_with_data[$field_name] ?? false) == true)) {
                    $content = str_replace($whole_string, $positive_string, $content);
                    // else there is no data to output, so use second part of conditional
                } else {
                    $content = str_replace($whole_string, $negative_string, $content);
                }
            }
        }
        // get all variables so they can be replaced with data
        preg_match_all('/\^\^(.*?)\^\^(%%(.*?)%%)?/i', $content, $variables, PREG_SET_ORDER);
        // The variables are filled in the order they stand in, each search
        // starting after the one before: a filled in answer that holds
        // ^^name^^ itself is never read as a variable.
        $filled_to = 0;
        // A chosen option prints its text where a reader reads it
        // (form_mail_options.php); an address keeps the stored value.
        $option_texts = array();
        $option_places = array();
        if ($choices && $variables) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_mail_options.php');
            $option_texts = pg_form_mail_option_texts($submitted_form['custom_form_page_id']);
            $option_places = $option_texts ? pg_form_mail_option_places($content, $prepare_for_html) : array();
        }
        // loop through the variables in order to replace them with data
        foreach ($variables as $variable_index => $variable) {
            $whole_string = $variable[0];
            $variable_at = strpos($content, $whole_string, $filled_to);
            $filled_to = $variable_at + strlen($whole_string);
            $field_name = $variable[1];
            $date_format = '';
            // if a date format was passed along with the variable, then store that
            if (isset($variable[3]) == true) {
                $date_format = $variable[3];
                // if prepare for HTML is enabled, then that means
                // we have to use unhtmlspecialchars() because the date format was created
                // in the rich-text editor, so there might be HTML entities (e.g. &lt;)
                // and the date() function would convert those characters into date elements
                if ($prepare_for_html == true) {
                    $date_format = unhtmlspecialchars($date_format);
                }
            }
            // assume that the field name is not valid, until we find out otherwise
            $field_name_valid = false;
            $field_group = '';
            $field_type = '';
            $field_id = '';
            $field_wysiwyg = '';
            // loop through the standard fields in order to determine
            // if the field name is valid and to get field info
            foreach ($content_standard_fields as $standard_field) {
                // if this standard field value matches the field name, then the field name is valid,
                // so remember that, store field info, and break out of the loop
                if ($standard_field['value'] == $field_name) {
                    $field_name_valid = true;
                    $field_group = 'standard';
                    $field_type = $standard_field['type'];
                    break;
                }
            }
            // if we don't know if the field name is valid yet, then loop through the custom fields
            // in order to check if the field name is a valid custom field and to get field info
            if ($field_name_valid == false) {
                foreach ($custom_fields as $custom_field) {
                    // if this custom field name matches the field name, then the field name is valid,
                    // so remember that, store field info, and break out of loop
                    if ($custom_field['name'] == $field_name) {
                        $field_name_valid = true;
                        $field_group = 'custom';
                        $field_id = $custom_field['id'];
                        $field_type = $custom_field['type'];
                        $field_wysiwyg = $custom_field['wysiwyg'];
                        break;
                    }
                }
            }
            // if the field name is valid, then continue to replace variable with data
            if ($field_name_valid == true) {
                $data = '';
                // set prepare for html value to global value, until we find it should be set to something else
                $prepare_this_field_for_html = $prepare_for_html;
                // get values differently based on the field group
                switch ($field_group) {
                    case 'standard':
                        $data = pg_form_standard_shown($field_name, $submitted_form[$field_name] ?? '');
                        // The newest comment is cut before it is escaped, so the cut
                        // never splits an entity or a line break's <br />.
                        if ($field_name == 'newest_comment') {
                            $data = pg_form_view_newest_comment($data);
                        }
                        break;
                    case 'custom':
                        // A field the visitor left empty (an unticked box) has no form_data row.
                        $data = $submitted_form['field_' . $field_id] ?? '';
                        // What the answer points at is printed by its title,
                        // told only of what everyone may open: the text may
                        // go to a visitor or to staff.
                        if (isset($reference_values[(int) $field_id])) {
                            $data = pg_form_reference_titles($reference_kinds[(int) $field_id], $reference_values[(int) $field_id]);
                        }
                        // A plain text has no tags: a rich text answer goes in
                        // as text. A "<" typed into a plain field stays.
                        if (!$prepare_for_html && ($field_type == 'text area')) {
                            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');

                            if (pg_form_answer_is_rich($data, $data_types[(int) $field_id] ?? '', $field_wysiwyg == 1)) {
                                $data = pg_form_rich_answer_text($data);
                            }
                        }
                        // if this field is a WYSIWYG field, then do not prepare for HTML
                        if ($field_wysiwyg == 1) {
                            $prepare_this_field_for_html = false;
                        }
                        break;
                }
                // ^^name^^%%Yes|No%% on a check box prints one of the two texts as
                // written in the content instead of the stored value.
                $checkbox_text = ($field_type == 'check box') ? pg_cf_checkbox_format_text($data, $variable[3] ?? '') : null;
                if ($checkbox_text !== null) {
                    $data = $checkbox_text;
                } else {
                    if (isset($option_texts[(int) $field_id], $choices[(int) $field_id]) && !empty($option_places[$variable_index])) {
                        $data = pg_form_mail_option_text($option_texts[(int) $field_id], $choices[(int) $field_id]) ?? $data;
                    }
                    // The drawing opens only to whom the site shows the record,
                    // and a mail program asks for it with no session.
                    if (($field_type == 'signature') && ($data != '')) {
                        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_view_signature.php');
                        $data = pg_form_view_signature_words(true, false, pg_signature_file_method_note($data));
                        $field_type = '';
                    }
                    $data = prepare_form_data_for_output($data, $field_type, $prepare_this_field_for_html, $date_format);
                }
                // if this is a standard field, then do some extra things for standard fields
                if ($field_group == 'standard') {
                    // If this is the number of views or number of comments field then do some things for the numeric value.
                    if (($field_name == 'number_of_views') || ($field_name == 'number_of_comments')) {
                        // If the value is blank, then set it to 0.
                        if ($data == '') {
                            $data = 0;
                            // Otherwise the value is not blank, so format the number,
                            // so that it has commas in the thousands place.
                        } else {
                            $data = pg_format_number($data, 0);
                        }
                    }
                    // The newest comment's name: no name, or the stored 'Anonymous', reads in the site language.
                    if (($field_name == 'newest_comment_name') && (($data == '') || ($data === 'Anonymous')) && ($submitted_form['newest_comment_id'] != '')) {
                        $data = lang('Anonymous');
                    }
                    // If this is the submitter field and badge is enabled for the submitter,
                    // or if this is the last modifier field and badge is enabled for the last modifier,
                    // or if this is the newest comment name field and badge is enabled for the newest comment submitter,
                    // then add badge
                    if ((($field_name == 'submitter') && ($submitted_form['submitter_badge'] == 1) && (($submitted_form['submitter_badge_label'] != '') || (BADGE_LABEL != ''))) || (($field_name == 'last_modifier') && ($submitted_form['last_modifier_badge'] == 1) && (($submitted_form['last_modifier_badge_label'] != '') || (BADGE_LABEL != ''))) || (($field_name == 'newest_comment_name') && ($submitted_form['newest_comment_submitter_badge'] == 1) && (($submitted_form['newest_comment_submitter_badge_label'] != '') || (BADGE_LABEL != '')))) {
                        $badge_label = '';
                        // Get the user's badge label differently based on the field.
                        switch ($field_name) {
                            case 'submitter':
                                $badge_label = $submitted_form['submitter_badge_label'];
                                break;
                            case 'last_modifier':
                                $badge_label = $submitted_form['last_modifier_badge_label'];
                                break;
                            case 'newest_comment_name':
                                $badge_label = $submitted_form['newest_comment_submitter_badge_label'];
                                break;
                        }
                        // If the user's badge label is blank, then use default label.
                        if ($badge_label == '') {
                            $badge_label = BADGE_LABEL;
                        }
                        // If this field is being prepared for HTML, then add HTML version of badge.
                        if ($prepare_this_field_for_html == true) {
                            $data .= ' <span class="software_badge ' . h(get_class_name($badge_label)) . '">' . h($badge_label) . '</span>';
                            // Otherwise this field is being prepared for plain text, so add plain text version of badge.
                        } else {
                            $data .= ' [' . $badge_label . ']';
                        }
                    }
                    // If this is the comment attachments field and the data is not blank,
                    // then output the comment attachments as links.
                    if (($field_name == 'comment_attachments') && ($data != '')) {
                        $comment_attachments = explode('||', $data);
                        $output_comment_attachments = '';
                        foreach ($comment_attachments as $comment_attachment) {
                            if ($output_comment_attachments != '') {
                                $output_comment_attachments .= ', ';
                            }
                            // If this field is being prepared for HTML, then output links for comment attachments.
                            if ($prepare_this_field_for_html == true) {
                                $output_comment_attachments .= '<a href="' . OUTPUT_PATH . h(encode_url_path($comment_attachment)) . '" target="_blank">' . h($comment_attachment) . '</a>';
                                // Otherwise this field is being prepared for plain text, so just output attachment name.
                            } else {
                                $output_comment_attachments .= $comment_attachment;
                            }
                        }
                        $data = $output_comment_attachments;
                    }
                }
                // replace this one variable with the data
                $content = substr_replace($content, (string) $data, $variable_at, strlen($whole_string));
                $filled_to = $variable_at + strlen((string) $data);
            }
        }
    }
    // return the content
    return $content;
}
// this function searches the content for links, then disables them and returns the new content
function disable_links_in_content($content)
{
    // if there are links in the content, then loop through them all and disable their links
    if (preg_match_all('/<a.*?href=["|\'\'](.*?)["|\'\'].*?>.*?<\/a>/', $content, $matches) > 0) {
        foreach ($matches[1] as $match) {
            // if the link is not an ad region link, then disable the link
            if (preg_match('/#software_ad_.*?/i', $match) == 0) {
                $content = preg_replace('/<a(.*?)href=["|\'\']' . escape_regex($match) . '["|\'\'](.*?)>(.*?)<\/a>/si', '<a$1href="javascript:void(0)"$2>$3</a>', $content, 1);
            }
        }
    }
    return $content;
}
// Create a function that allows us to get a valid class name for CSS
// from some general content.  For example, if a style name is "home page!",
// then this function will convert the name into "home_page".
function get_class_name($content)
{
    $class_name = $content;
    // convert spaces to underscores so that CSS does not treat it as separate classes
    $class_name = str_replace(' ', '_', $class_name);
    // remove any characters that are not valid for a class name
    $class_name = preg_replace('/[^A-Za-z0-9-_]/', '', $class_name);
    return $class_name;
}

function render_layout($properties)
{
    extract($properties);
    // If a page id was supplied, then get page info.
    if ($page_id) {
        $page = db_item("SELECT
                page_type AS type,
                layout_type,
                layout_modified
            FROM page
            WHERE page_id = '" . e($page_id) . "'");
        // Otherwise a page id was not supplied,
        // because we are loading a system screen, like forgot password,
        // where a page for that system screen does not exist.
    } else {
        $page['layout_type'] = 'system';
        $page['type'] = $page_type;
    }
    // If the style that is being used for the current page,
    // has an override layout type, then use it.
    if (pg_render_layout_type()) {
        $page['layout_type'] = pg_render_layout_type();
    }
    ob_start();
    if ($page['layout_type'] == 'system') {
        $template_name = str_replace(' ', '_', $page['type']) . '_system.php';
        include(PG_FUNCTIONS_DIR . '/includes/templates/' . $template_name);
    } else {
        require_once(PG_FUNCTIONS_DIR . '/generate_layout_content.php');
        // A modified layout is a PHP file written from the control panel and
        // included as it stands. A hosted site keeps to the generated layout,
        // and so does a page marked modified whose file is missing
        // (pg_layout_own_file()).
        $pg_own_layout = pg_layout_own_file(LAYOUT_DIRECTORY_PATH, $page_id, $page['layout_modified'] ?? 0, pg_hosted());
        if ($pg_own_layout !== '') {
            include($pg_own_layout);
        } else {
            $template_name = str_replace(' ', '_', $page['type']) . '.php';
            include(PG_FUNCTIONS_DIR . '/includes/templates/' . $template_name);
        }
    }
    // A site's own layout file knows no alt text of a product's picture.
    return pg_shop_html_with_texts(ob_get_clean());
}

function render($properties)
{
    extract($properties);
    ob_start();
    include(PG_FUNCTIONS_DIR . '/includes/templates/' . $template);
    return ob_get_clean();
}

// The query for the page of a page type meant to have one page (login,
// logout, forgot password, registration entrance, change password...) that
// is still on the site. A deleted page goes to the Recycle Bin with its
// page_type kept, so a lookup by type alone found the deleted legacy login
// page of an older starter site and drew it as the sign-in screen (#12591).
// $bin_ids is pg_recycle_bin_folder_ids(). Pure.
function pg_page_type_live_sql($page_type, $columns, $bin_ids)
{
    return "SELECT " . $columns . " FROM page WHERE page_type = '" . e($page_type) . "'"
        . pg_designer_not_binned_sql_for($bin_ids, 'page_folder')
        . " ORDER BY page_id LIMIT 1";
}

// The row ($columns) of that page, or null when the site has none outside
// the bin.
function pg_page_type_live_row($page_type, $columns = 'page_id')
{
    $row = db_item(pg_page_type_live_sql($page_type, $columns, pg_recycle_bin_folder_ids()));
    return is_array($row) ? $row : null;
}

// Gets a URL for a page type that should just have one page (e.g. change password).
function get_page_type_url($page_type)
{
    $row = pg_page_type_live_row($page_type, 'page_name');
    $page_name = $row ? (string) $row['page_name'] : '';
    if ($page_name != '') {
        return PATH . encode_url_path($page_name);
    }
    // A site built with the page designer has no page of the legacy type;
    // a page carrying the widget that stands in for it answers instead.
    $widget_url = pg_sw_page_type_widget_url($page_type);
    if ($widget_url !== '') {
        return $widget_url;
    }
    return false;
}
function get_layout_type($page_id)
{
    // If the style that is being used for the current page,
    // has an override layout type, then use it.
    if (pg_render_layout_type()) {
        return pg_render_layout_type();
        // Otherwise use the page's layout type.
    } else {
        return db_value("SELECT layout_type FROM page WHERE page_id = '" . e($page_id) . "'");
    }
}
