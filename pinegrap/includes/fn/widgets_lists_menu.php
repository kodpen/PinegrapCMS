<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the menu source of the lists inside a record
// (widgets_lists.php), drawn in the menu widget (widgets_menu.php).
//
// Loaded by functions.php through require_once, never on its own.
//
// A menu's items are kept in the menu screen (menu_items, edited by the
// users of users_menus_xref); the widget only draws them. Its main loop
// repeats the top-level items; a list of the sub-items of a menu item,
// keyed by ^^__menu_item_id^^, repeats the items under the row it stands
// in, and a list inside that list the level below. Outside the main loop
// the key reads 0: the top-level items. The rows are built here from the
// menu's rows (pg_menu_tree()), so the row shape is tested without a
// database.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The menu source, in the shape of pg_sw_list_sources(). The name comes
// first: the A to Z order compares a row's first value.
function pg_sw_list_menu_sources()
{
    return array(
        'menu.children' => array(
            'family'       => 'menu',
            'key'          => '__menu_item_id',
            'label'        => lang('Sub-items of a menu item'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__menu_item_name', lang('Menu item name')),
                array('__menu_item_id', lang('Menu item ID')),
                array('__menu_item_url', lang('Menu item address')),
                array('__menu_item_target', lang('Menu item window (_blank or empty)')),
                array('__menu_item_rel', lang('Menu item link relation (noopener or empty)')),
                array('__menu_item_has_children', lang('Has sub-items (1 or empty)')),
                array('__menu_item_is_current', lang('Links to the page shown (1 or empty)')),
                array('__menu_item_holds_current', lang('Holds the item of the page shown (1 or empty)')),
                array('__menu_item_class', lang('Menu item classes (as the classic menu writes them)')),
            ),
        ),
    );
}

/**
 * The item of the page shown: the first by id, among the items the visitor
 * sees, that links to page $page_id. An item left out for its page's access
 * (pg_menu_item_shown()), one under it and one under a parent that is gone
 * are not drawn, so none of them is the current item. 0: none. Shared by the
 * classic menu and the Menu widget.
 *
 * @param mixed         $items    the menu's rows as pg_menu_tree() reads them
 * @param int           $page_id
 * @param callable|null $can_view folder id => bool (null: every page may be viewed)
 * @param callable|null $offline  folder id => bool (null: no page is offline)
 * @return int
 */
function pg_menu_shown_current_id($items, $page_id, $can_view = null, $offline = null)
{
    $page_id  = (int)$page_id;
    $children = array();
    $linked   = false;
    foreach (is_array($items) ? $items : array() as $item) {
        if (!is_array($item) || empty($item['id'])) continue;
        $children[isset($item['parent_id']) ? (int)$item['parent_id'] : 0][] = $item;
        if (isset($item['link_page_id']) && (int)$item['link_page_id'] === $page_id) $linked = true;
    }
    if ($page_id <= 0 || !$linked) return 0;

    $current = 0;
    $seen    = array();
    $parents = array(0);
    while ($parents) {
        $parent = array_shift($parents);
        foreach (isset($children[$parent]) ? $children[$parent] : array() as $item) {
            $id = (int)$item['id'];
            if (isset($seen[$id])) continue;
            $seen[$id] = true;
            if (!pg_menu_item_shown($item, $can_view, $offline)) continue;
            $parents[] = $id;
            if (isset($item['link_page_id']) && (int)$item['link_page_id'] === $page_id
                && ($current === 0 || $id < $current)) {
                $current = $id;
            }
        }
    }
    return $current;
}

/**
 * A menu item's stored address, whole: where every reader of
 * menu_items.link_url takes it from. A row stored before the save made it
 * whole may lack its start: a browser read "about-us" against the page shown
 * (/blog/about-us on /blog/post) and "www.example.com" as a page of this
 * site. The first gets the site's path, the second https://. An address that
 * leads right as it is stays letter for letter: one with a scheme, a path,
 * an anchor, a query, {path}, ./ and ../, and a backslash, which a browser
 * reads as a slash. Pure.
 *
 * @param string $url
 * @param string $path  the site's path, ending with /
 * @return string
 */
function pg_menu_item_url_whole($url, $path)
{
    $url  = (string) $url;
    $bare = trim($url);

    if (($bare === '') || preg_match('~^(?:[/\\\\#?.{]|[a-z][a-z0-9+.-]*:)~i', $bare)) {
        return $url;
    }

    return ((stripos($bare, 'www.') === 0) ? 'https://' : (string) $path) . $bare;
}

// The rows of a menu, by the id of the item they sit under (0: the top
// level), in the menu's order: what the menu widget's main loop and its
// lists draw. $items: the menu's rows as pg_menu_tree() reads them (id,
// parent_id, name, link_page_id, link_page_name, link_page_folder_id,
// link_url, link_target, security), in sort order. As the classic menu
// draws them (pg_menu_item_shown()): an item linked to a page that is gone,
// or with security on or linked to an offline page ($offline(folder id),
// null: none is) that the visitor may not view ($can_view(folder id), null:
// every page may be viewed), is left out with everything under it; the address is the page's (its name
// encoded as a path: it may hold ?, # or %), else the
// URL (pg_menu_item_url_whole()), else '#'; a new window, with rel noopener, only for an item that
// links somewhere. The
// item of the page shown is pg_menu_shown_current_id()'s; the
// items above it hold it. $name_of translates a name (null: as stored).
// __menu_item_class is the classic menu's class text (pg_menu_item_class()),
// $active_class the menu's class of its current item.
// Raw values: the renderer and the list pass escape them once.
function pg_sw_list_menu_rows($items, $page_id, $can_view = null, $name_of = null, $offline = null, $active_class = '')
{
    $base      = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $children  = array();
    $parent_of = array();
    $current   = pg_menu_shown_current_id($items, $page_id, $can_view, $offline);
    foreach (is_array($items) ? $items : array() as $item) {
        if (!is_array($item) || empty($item['id'])) continue;
        $id = (int)$item['id'];
        $parent_of[$id] = isset($item['parent_id']) ? (int)$item['parent_id'] : 0;
        $children[$parent_of[$id]][] = $item;
    }

    // The items above the current one; a loop in the stored parents ends
    // the walk.
    $holds = array();
    $at = $current;
    while ($at > 0 && isset($parent_of[$at]) && $parent_of[$at] > 0 && !isset($holds[$parent_of[$at]])) {
        $at = $parent_of[$at];
        $holds[$at] = true;
    }

    $out  = array();
    $seen = array();
    $walk = function ($parent) use (&$walk, &$out, &$seen, $children, $can_view, $name_of, $offline, $current, $holds, $base, $active_class) {
        if (empty($children[$parent])) return;
        foreach ($children[$parent] as $item) {
            $id = (int)$item['id'];
            if (isset($seen[$id])) continue;
            $seen[$id] = true;
            $page = isset($item['link_page_name']) ? (string)$item['link_page_name'] : '';
            if (!pg_menu_item_shown($item, $can_view, $offline)) {
                continue;
            }
            $walk($id);
            $url  = pg_menu_item_url_whole($item['link_url'] ?? '', defined('PATH') ? PATH : '/');
            $href = ($page !== '') ? $base . encode_url_path($page) : (($url !== '') ? $url : '');
            $target = ($href !== '' && isset($item['link_target']) && $item['link_target'] === 'New Window') ? '_blank' : '';
            $name = isset($item['name']) ? (string)$item['name'] : '';
            if ($name_of !== null) $name = (string)call_user_func($name_of, $name);
            $out[$parent][] = array(
                '__menu_item_name'          => $name,
                '__menu_item_id'            => (string)$id,
                '__menu_item_url'           => ($href !== '') ? $href : '#',
                '__menu_item_target'        => $target,
                '__menu_item_rel'           => pg_menu_link_rel($target),
                '__menu_item_has_children'  => !empty($out[$id]) ? '1' : '',
                '__menu_item_is_current'    => ($id === $current) ? '1' : '',
                '__menu_item_holds_current' => isset($holds[$id]) ? '1' : '',
                '__menu_item_class'         => pg_menu_item_class($item['class'] ?? '', $parent === 0, $id === $current,
                    $active_class, empty($out[$parent]), !empty($children[$id])),
            );
        }
    };
    $walk(0);
    return $out;
}
