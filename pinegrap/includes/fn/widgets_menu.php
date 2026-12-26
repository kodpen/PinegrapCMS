<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Menu system widget (kind 'menu_region'): one of
 * the site's menus, the classic <menu> region drawn by the designer. The
 * items stay in the menu screen (view_menu_items.php) and with the users
 * who may edit that menu (users_menus_xref); the widget reads them on
 * every request, so a change there shows on every page at once.
 *
 * The main loop repeats the top-level items; the sub-items of a row are a
 * list (source menu.children, widgets_lists_menu.php), nested for deeper
 * levels.
 *
 * The Menu Sequence widget (kind 'menu_sequence_region', the classic
 * <menu_sequence> region) walks the pages of a menu in order: the links to
 * the page before and after the one shown.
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
 * Give every link whose address is a menu item's the item's window and its
 * rel (noopener for a new window): the target and rel props, unless the
 * designer set them. The tokens are row values of the main loop and of the
 * sub-item lists alike.
 *
 * @param array $node a widget tree node, changed in place
 */
function pg_mw_stamp_targets(&$node)
{
    if (!is_array($node)) return;
    if (isset($node['props']['_bindings']['href']) && $node['props']['_bindings']['href'] === '__menu_item_url'
        && empty($node['props']['target'])) {
        $node['props']['target'] = '^^__menu_item_target^^';
    }
    if (isset($node['props']['_bindings']['href']) && $node['props']['_bindings']['href'] === '__menu_item_url'
        && empty($node['props']['rel'])) {
        $node['props']['rel'] = '^^__menu_item_rel^^';
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) pg_mw_stamp_targets($child);
        unset($child);
    }
}

/**
 * Give the starter's plain top-level link its address and name back. The
 * starter wrote its condition in the place of both bindings, so on every
 * saved widget made from it an item without sub-items read "Menu item" and
 * led to "#". Only that link is changed: an <a> with that one binding, that
 * condition and no address of its own.
 *
 * @param array $node a widget tree node, changed in place
 */
function pg_mw_heal_starter_links(&$node)
{
    if (!is_array($node)) return;
    $props = isset($node['props']) && is_array($node['props']) ? $node['props'] : array();
    if (isset($props['tag'], $props['_bindings']) && $props['tag'] === 'a'
        && $props['_bindings'] === array('show_if' => '__menu_item_has_children')
        && isset($props['_bindParams']['show_if']['op']) && $props['_bindParams']['show_if']['op'] === 'empty'
        && (!isset($props['href']) || in_array($props['href'], array('', '#'), true))) {
        $node['props']['_bindings'] += array('href' => '__menu_item_url', 'text' => '__menu_item_name');
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) pg_mw_heal_starter_links($child);
        unset($child);
    }
}

/**
 * The rows of a menu with every address that is an anchor ("#contact")
 * under a word of its own. A widget's own anchors get its rows' suffix
 * (pg_sw_uniquify_row_ids()), so each copy finds its own part; an item's
 * anchor names a part of the page and led nowhere with the suffix.
 * pg_mw_open_anchors() writes them back on the drawn markup.
 *
 * $void: 'none' leaves every other address; 'empty' gives an item without
 * one the address the classic menu gives it (javascript:void(0), which
 * stays on the spot where "#" goes to the page's top), 'parents' an item
 * with sub-items too, as an accordion's.
 *
 * @param array  $by_parent pg_sw_list_menu_rows()
 * @param string $void
 * @return array
 */
function pg_mw_hold_anchors($by_parent, $void = 'none')
{
    foreach ($by_parent as $parent => $rows) {
        foreach ($rows as $i => $row) {
            if (($void !== 'none' && $row['__menu_item_url'] === '#') || ($void === 'parents' && $row['__menu_item_has_children'] !== '')) {
                $by_parent[$parent][$i]['__menu_item_url'] = 'pg-menu-void';
                $by_parent[$parent][$i]['__menu_item_target'] = $by_parent[$parent][$i]['__menu_item_rel'] = '';
                continue;
            }
            if (strlen($row['__menu_item_url']) > 1 && $row['__menu_item_url'][0] === '#') {
                $by_parent[$parent][$i]['__menu_item_url'] = 'pg-menu-anchor/' . substr($row['__menu_item_url'], 1);
            }
        }
    }
    return $by_parent;
}

/**
 * @param string $html drawn from pg_mw_hold_anchors() rows
 * @return string
 */
function pg_mw_open_anchors($html)
{
    return str_replace(array('href="pg-menu-anchor/', 'href="pg-menu-void"'), array('href="#', 'href="javascript:void(0)"'), $html);
}

/**
 * Whether the tree holds the classic menu's own list: an element whose id is
 * software_menu_<name of the menu>, written out or with the menu name's
 * token. That list is drawn as the classic region draws it: it keeps its id
 * (a theme styles it, software.init_menu() looks for it) and has the menu's
 * effect.
 *
 * @param array  $node
 * @param string $menu_name
 * @return bool
 */
function pg_mw_has_classic_list($node, $menu_name)
{
    if (!is_array($node) || $menu_name === '') return false;
    $id = isset($node['props']['id']) && is_string($node['props']['id']) ? $node['props']['id'] : '';
    if ($id === 'software_menu_^^__menu_name^^' || $id === 'software_menu_' . $menu_name) return true;
    foreach (isset($node['children']) && is_array($node['children']) ? $node['children'] : array() as $child) {
        if (pg_mw_has_classic_list($child, $menu_name)) return true;
    }
    return false;
}

/**
 * Whether the user may edit the items of menu $menu_id, as the classic
 * region's edit button asks: a manager or above, or a user granted the
 * menu.
 *
 * @param int $menu_id
 * @return bool
 */
function pg_mw_can_edit_menu($menu_id)
{
    if (!pg_sw_edit_chips_on()) return false;
    if (defined('USER_ROLE') && (int)USER_ROLE < 3) return true;
    return defined('USER_ID') && in_array((string)(int)$menu_id, array_map('strval', (array)get_items_user_can_edit('menus', USER_ID)), true);
}

// ============================================================================
// menu_region
// ============================================================================

// Render a 'menu_region' system widget.
//
// loop_area: one row per top-level item the visitor may see. Row tokens
// (the main loop and the menu.children lists alike, pg_sw_list_menu_rows()):
// ^^__menu_item_name^^, ^^__menu_item_id^^, ^^__menu_item_url^^,
// ^^__menu_item_target^^ and ^^__menu_item_rel^^ (stamped on the links of
// an item's address),
// ^^__menu_item_has_children^^, ^^__menu_item_is_current^^,
// ^^__menu_item_holds_current^^ ('1' or empty, for conditions),
// ^^__menu_item_class^^ (the classic menu's classes of the item).
// Tokens: ^^__menu_name^^; ^^__menu_item_id^^ reads 0 outside the main
// loop, so a list there lists the top level.
// Flags: has_menu_items, no_menu_items. Messages: 'menu_region' (nothing
// posts to it; a header block must not take the page's alerts).
// A tree with the classic menu's own list (pg_mw_has_classic_list(), what the
// bulk move of classic styles writes) keeps that list's id and gets the
// menu's Pop-up or Accordion effect.
// cfg: menu_name (the menu, by its name as the classic region names it).
function _render_system_widget_menu_region($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    static $placement = 0;
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';

    $menu_name = isset($cfg['menu_name']) && is_string($cfg['menu_name']) ? trim($cfg['menu_name']) : '';
    $menu = ($menu_name !== '') ? db_item("SELECT id, name, effect, first_level_popup_position, second_level_popup_position, active_item_class FROM menus WHERE name = '" . e($menu_name) . "'") : null;
    $menu_id = is_array($menu) ? (int)$menu['id'] : 0;
    $classic = $menu_id > 0 && pg_mw_has_classic_list($tree, (string)$menu['name']);

    $by_parent = array();
    if ($menu_id > 0) {
        $menu_tree = pg_menu_tree($menu_id);
        $items = array();
        foreach ((array)$menu_tree['children'] as $level) {
            foreach ($level as $item) $items[] = $item;
        }
        $by_parent = pg_sw_list_menu_rows($items, _pg_sa_page_id(),
            function ($folder_id) { return pg_preview_as_view_access($folder_id) == true; },
            defined('FRONTEND_LANGUAGE') ? function ($name) { return pg_tr_text($name, 'text'); } : null,
            'pg_menu_page_offline', (string)$menu['active_item_class']);
        // The items' addresses for the page's prefetch list (speculation.php).
        foreach ($by_parent as $level) {
            foreach ($level as $row) pg_speculation_note(array(html_entity_decode($row['__menu_item_url'], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }
        $by_parent = pg_mw_hold_anchors($by_parent, !$classic ? 'none' : ($menu['effect'] === 'Accordion' ? 'parents' : 'empty'));
    }
    $top = isset($by_parent[0]) ? $by_parent[0] : array();

    _eo_apply_visibility_bindings($tree, array('has_menu_items' => (bool)$top, 'no_menu_items' => !$top));
    pg_mw_heal_starter_links($tree);
    pg_mw_stamp_targets($tree);
    _pg_inject_messages_node($tree, 'menu_region');

    $split = _split_widget_tree($tree);
    $loop_template = '';
    if ($split['loop_children'] === null) {
        $static_html = trim(_render_tree_node($tree, 0, 0));
    } else {
        foreach ($split['loop_children'] as $child) $loop_template .= _render_tree_node($child, 0, 0);
        $loop_template = trim($loop_template);
        $static_html = trim(_render_tree_node($split['static_tree'], 0, 0));
    }
    // The sub-item lists' rows, filed once the tree is drawn: only a widget
    // that drew such a list keeps them.
    pg_sw_list_publish('menu', array('menu.children' => $by_parent));

    // A header and an offcanvas menu may both carry it.
    $placed = ++$placement;
    $again  = pg_sw_widget_drawn_before($widget_id) ? $placed : 0;
    $loop_rendered = '';
    if ($loop_template !== '') {
        foreach ($top as $row) {
            $row_html = pg_sw_sweep_tokens(_pg_sw_fill_tokens($loop_template, pg_sw_escape_token_values($row)));
            $loop_rendered .= pg_mw_open_anchors(pg_sw_uniquify_loop_row_ids($row_html, $widget_id, (int)$row['__menu_item_id'], $again));
        }
    }

    $static_values = pg_sw_escape_token_values(array(
        '__menu_name'    => is_array($menu) ? (string)$menu['name'] : '',
        // The key a sub-item list reads outside the main loop: the top level.
        '__menu_item_id' => '0',
    ));
    $static_html = pg_sw_uniquify_row_ids(pg_sw_sweep_tokens(_pg_sw_fill_tokens($static_html, $static_values)), $widget_id, 1000 + $placed);
    if ($classic) {
        $id = ' id="software_menu_' . h((string)$menu['name']);
        $static_html = str_replace($id . '_pgw' . $widget_id . 'r' . (1000 + $placed) . '"', $id . '"', $static_html);
    }
    $html = str_replace(array(' target=""', ' rel=""'), '', str_replace('<!--pg-loop-slot-->', $loop_rendered, $static_html));
    // The effect needs the site's own script: an e-mail and a Preview widget
    // have none.
    if ($classic && $mode !== 'background' && !pg_preview_as_viewer()['preview'] && empty(pg_sw_render_context()['email'])) {
        $html .= pg_menu_effect_script($menu);
    }

    if ($menu_id > 0 && $mode !== 'background' && pg_mw_can_edit_menu($menu_id)) {
        $html = pg_sw_add_edit_chip($html, pg_sw_backend_edit_url('view_menu_items.php', $menu_id, array('from' => 'pages')),
            lang('Menu') . ': ' . (string)$menu['name'], 'page');
    }
    return $html;
}

// ============================================================================
// menu_sequence_region
// ============================================================================

/**
 * The pages of a menu in reading order, as get_menu_sequence() walks them:
 * each item before the items under it, an item that links to no page left
 * out, a page listed once (its first item). No access check: the classic
 * region shows every page of the menu, but an offline page (in the Recycle
 * Bin or the drafts folder) is left out, as its link would lead nowhere.
 *
 * @param array         $items   the menu's rows as pg_menu_tree() reads them, in sort order
 * @param callable|null $offline folder id => bool (null: no page is offline)
 * @return array of array('name', 'page' (page name), 'page_id')
 */
function pg_mw_sequence($items, $offline = null)
{
    $children = array();
    foreach (is_array($items) ? $items : array() as $item) {
        if (!is_array($item) || empty($item['id'])) continue;
        $children[isset($item['parent_id']) ? (int)$item['parent_id'] : 0][] = $item;
    }
    $out   = array();
    $pages = array();
    $seen  = array();
    $walk  = function ($parent) use (&$walk, &$out, &$pages, &$seen, $children, $offline) {
        if (empty($children[$parent])) return;
        foreach ($children[$parent] as $item) {
            $id = (int)$item['id'];
            if (isset($seen[$id])) continue;
            $seen[$id] = true;
            $page = isset($item['link_page_name']) ? (string)$item['link_page_name'] : '';
            if ($page !== '' && $offline !== null && call_user_func($offline, isset($item['link_page_folder_id']) ? $item['link_page_folder_id'] : 0)) {
                $page = '';
            }
            if ($page !== '' && !isset($pages[$page])) {
                $pages[$page] = true;
                $out[] = array(
                    'name'    => isset($item['name']) ? (string)$item['name'] : '',
                    'page'    => $page,
                    'page_id' => isset($item['link_page_id']) ? (int)$item['link_page_id'] : 0,
                );
            }
            $walk($id);
        }
    };
    $walk(0);
    return $out;
}

/**
 * The flags and raw token values of a menu sequence for page $page_id, as
 * the classic region draws it: the page before (none on the first page)
 * and the page after, which on the last page is the first again. A page
 * the sequence does not hold gets nothing.
 *
 * @param array    $sequence pg_mw_sequence()
 * @param int      $page_id  the page shown
 * @param callable $name_of  translates a name (null: as stored)
 * @return array array('flags' => …, 'tokens' => …)
 */
function pg_mw_sequence_values($sequence, $page_id, $name_of = null)
{
    $base  = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $seq   = is_array($sequence) ? array_values($sequence) : array();
    $at    = null;
    foreach ($seq as $i => $step) {
        if ((int)$page_id > 0 && $step['page_id'] === (int)$page_id) {
            $at = $i;
            break;
        }
    }
    $name = function ($step) use ($name_of) {
        return ($name_of !== null) ? (string)call_user_func($name_of, $step['name']) : $step['name'];
    };
    $prev = ($at !== null && $at > 0) ? $seq[$at - 1] : null;
    $next = ($at === null) ? null : (isset($seq[$at + 1]) ? $seq[$at + 1] : $seq[0]);
    return array(
        'flags' => array(
            'in_sequence'     => $at !== null,
            'not_in_sequence' => $at === null,
            'has_previous'    => $prev !== null,
            'next_wraps'      => $at !== null && !isset($seq[$at + 1]),
        ),
        'tokens' => array(
            '__previous_name'     => $prev ? $name($prev) : '',
            '__previous_url'      => $prev ? $base . encode_url_path($prev['page']) : '',
            '__next_name'         => $next ? $name($next) : '',
            '__next_url'          => $next ? $base . encode_url_path($next['page']) : '',
            '__sequence_position' => ($at !== null) ? (string)($at + 1) : '',
            '__sequence_count'    => (string)count($seq),
        ),
    );
}

// Render a 'menu_sequence_region' system widget: no loop.
//
// Tokens: ^^__menu_name^^, ^^__previous_name^^, ^^__previous_url^^,
// ^^__next_name^^, ^^__next_url^^, ^^__sequence_position^^ (the page's
// place, from 1), ^^__sequence_count^^ (pages in the sequence).
// Flags: in_sequence, not_in_sequence, has_previous, next_wraps (the next
// link goes back to the first page). Messages: 'menu_sequence_region'.
// cfg: menu_name (the menu, by its name as the classic region names it).
function _render_system_widget_menu_sequence_region($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    static $placement = 0;
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';

    $menu_name = isset($cfg['menu_name']) && is_string($cfg['menu_name']) ? trim($cfg['menu_name']) : '';
    $menu = ($menu_name !== '') ? db_item("SELECT id, name FROM menus WHERE name = '" . e($menu_name) . "'") : null;
    $menu_id = is_array($menu) ? (int)$menu['id'] : 0;

    $sequence = array();
    if ($menu_id > 0) {
        $menu_tree = pg_menu_tree($menu_id);
        $items = array();
        foreach ((array)$menu_tree['children'] as $level) {
            foreach ($level as $item) $items[] = $item;
        }
        $sequence = pg_mw_sequence($items, 'pg_menu_page_offline');
    }
    $values = pg_mw_sequence_values($sequence, _pg_sa_page_id(),
        defined('FRONTEND_LANGUAGE') ? function ($name) { return pg_tr_text($name, 'text'); } : null);

    _eo_apply_visibility_bindings($tree, $values['flags']);
    _pg_inject_messages_node($tree, 'menu_sequence_region');

    $split = _split_widget_tree($tree);
    $html = str_replace('<!--pg-loop-slot-->', '', trim(_render_tree_node($split['static_tree'], 0, 0)));
    $tokens = pg_sw_escape_token_values($values['tokens'] + array(
        '__menu_name' => is_array($menu) ? (string)$menu['name'] : '',
    ));
    $html = pg_sw_uniquify_row_ids(pg_sw_sweep_tokens(_pg_sw_fill_tokens($html, $tokens)), $widget_id, 1000 + (++$placement));

    if ($menu_id > 0 && $mode !== 'background' && pg_mw_can_edit_menu($menu_id)) {
        $html = pg_sw_add_edit_chip($html, pg_sw_backend_edit_url('view_menu_items.php', $menu_id, array('from' => 'pages')),
            lang('Menu') . ': ' . (string)$menu['name'], 'page');
    }
    return $html;
}
