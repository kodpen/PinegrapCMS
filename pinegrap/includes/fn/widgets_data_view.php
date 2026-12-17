<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Data system widget (kind 'data_view'): a Data
 * table shown on a site page as a chart or a table. The description is the
 * widget's settings; what is read and drawn is includes/fn/data_view.php.
 * The widget's layout holds one part bound as section 'data_view', where the
 * view is placed; without it the view follows the layout.
 *
 * @author      Erdal Güral
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

// A module of functions.php: widgets_data_view.
//
// Who views: the signed-in account, or in an editor's Preview the visitor
// it is drawn as (pg_preview_as_viewer()); staff (a Manager or above, and
// every editor's Preview and canvas) see one muted line where a visitor
// sees nothing. A view for members or named people depends on who asks, so
// a signed-in visitor's page is marked personal for the page cache; an
// anonymous visitor's page prints nothing of it and stays cacheable.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The account a view is read for and whether its staff line is shown.
 * Pure.
 *
 * @param array $viewer   pg_preview_as_viewer()
 * @param int   $operator the signed-in account behind a Preview, 0 none
 * @param bool  $chips_on pg_sw_edit_chips_on(): a signed-in visit, not a
 *                        background render or an e-mail
 * @return array user_id, staff
 */
function pg_data_view_widget_viewer($viewer, $operator, $chips_on)
{
    $viewer = is_array($viewer) ? $viewer : array();
    $role = isset($viewer['role']) && is_numeric($viewer['role']) ? (int) $viewer['role'] : 99;
    $signed_in = !empty($viewer['signed_in']);

    // A Preview drawn as a signed-in visitor reads as its operator: the
    // sample account has no id a table could name.
    if (!empty($viewer['preview'])) {
        return array('user_id' => $signed_in ? max(0, (int) $operator) : 0, 'staff' => true);
    }

    return array(
        'user_id' => $signed_in ? max(0, (int) ($viewer['id'] ?? 0)) : 0,
        'staff'   => $signed_in && $chips_on && ($role < 3),
    );
}

/**
 * Whether a view makes its page personal: its table shows only to members
 * or named people and a signed-in visitor reads it. Pure.
 *
 * @param array|null $table   pg_data_view_table()
 * @param int        $user_id
 * @return bool
 */
function pg_data_view_widget_personal($table, $user_id)
{
    if (!is_array($table) || ((int) $user_id <= 0)) {
        return false;
    }

    return in_array(pg_data_site_level($table, 'view'), array(PG_DATA_SITE_NAMED, PG_DATA_SITE_MEMBERS), true);
}

/**
 * The widget's layout with its view's place marked: the children of the
 * first part bound as section 'data_view' become one marker. false when no
 * part is bound. Pure.
 *
 * @param array  $node   tree node, changed in place
 * @param string $marker
 * @return bool
 */
function pg_data_view_widget_mark(&$node, $marker)
{
    if (!is_array($node)) {
        return false;
    }

    if ((string) ($node['props']['_bindings']['section'] ?? '') === 'data_view') {
        $node['children'] = array(array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => $marker), 'children' => array()));

        return true;
    }

    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            if (pg_data_view_widget_mark($child, $marker)) {
                unset($child);

                return true;
            }
        }

        unset($child);
    }

    return false;
}

/**
 * The view placed in the widget's drawn layout: where the bound part's
 * marker stands, else after the layout. Nothing at all when the view
 * prints nothing. Pure.
 *
 * @param string $drawn  the layout as drawn, with the marker or without
 * @param string $marker
 * @param string $view   pg_data_view_html()
 * @return string
 */
function pg_data_view_widget_place($drawn, $marker, $view)
{
    if (trim((string) $view) === '') {
        return '';
    }

    $drawn = (string) $drawn;

    if (strpos($drawn, $marker) === false) {
        return $drawn . $view;
    }

    return str_replace($marker, $view, $drawn);
}

/**
 * The widget panel's rows of the Data tables a person manages, in the
 * order given: id, name, state (open: its View is open to the site and at
 * least one column the site reads; closed otherwise), the View level and,
 * for an open table only, the columns the site reads, in the table's
 * order. A column carries its name, kind, whether it is a number (a chart's
 * value), the comparisons a filter takes on it with their words, and a
 * status column its choices. Nothing of a closed column is listed. Pure but
 * for the words.
 *
 * @param array[]  $tables     rows with id, name, site_view, site_rules
 * @param callable $columns_of table id => columns (ws_wtable_columns())
 * @return array[]
 */
function pg_data_view_widget_tables_shape($tables, $columns_of)
{
    $words = ws_wtable_where_operators();
    $out = array();

    foreach ((array) $tables as $table) {
        if (!is_array($table) || ((int) ($table['id'] ?? 0) <= 0)) {
            continue;
        }

        $level = pg_data_site_level($table, 'view');
        $columns = ($level > PG_DATA_SITE_NOBODY) ? (array) call_user_func($columns_of, (int) $table['id']) : array();
        $open = ($level > PG_DATA_SITE_NOBODY) ? pg_data_view_open_ids($table, $columns) : array();
        $shown = array();

        foreach ($columns as $id => $column) {
            if (!in_array((string) $id, $open, true)) {
                continue;
            }

            $type = (string) ($column['type'] ?? '');
            $ops = array();

            foreach (ws_wtable_where_type_operators($type) as $op) {
                $ops[] = array($op, (string) ($words[$op] ?? $op));
            }

            $item = array(
                'id'     => (string) $id,
                'name'   => (string) ($column['name'] ?? ''),
                'type'   => $type,
                'number' => ws_wtable_total_type($type),
                'ops'    => $ops,
            );

            if ($type === 'status') {
                $item['choices'] = array();

                foreach ((array) ($column['options']['choices'] ?? array()) as $choice) {
                    if (is_array($choice) && isset($choice['key'], $choice['label'])) {
                        $item['choices'][] = array((string) $choice['key'], (string) $choice['label']);
                    }
                }
            }

            $shown[] = $item;
        }

        $out[] = array(
            'id'      => (int) $table['id'],
            'name'    => (string) ($table['name'] ?? ''),
            'state'   => $shown ? 'open' : 'closed',
            'view'    => $level,
            'columns' => $shown,
        );
    }

    return $out;
}

/**
 * The tables the widget panel offers a person (designer/data_view_tables):
 * those they reach with the right to manage (ws_wtable_may() 'manage'), 200
 * at most, each with its site access read here. ready false when Data is
 * off for them or the step that brings site access has not run.
 *
 * @param array $user validate_user()
 * @return array ready, tables (pg_data_view_widget_tables_shape())
 */
function pg_data_view_widget_tables($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_view.php');

    if (!pg_data_user_may($user) || !pg_data_site_ready()) {
        return array('ready' => false, 'tables' => array());
    }

    pg_data_view_load();
    $viewer = ws_viewer($user);
    $managed = array();

    foreach (ws_wtables_reached($viewer, 'all') as $table) {
        if (ws_wtable_may((string) ($table['access'] ?? ''), 'manage')) {
            $managed[(int) $table['id']] = $table;
        }

        if (count($managed) >= 200) {
            break;
        }
    }

    if ($managed) {
        foreach ((array) db_items("SELECT id, site_view, site_add, site_update, site_delete, site_rules FROM ws_wtables
            WHERE id IN ('" . implode("','", array_keys($managed)) . "')") as $site) {
            $managed[(int) $site['id']] = array_merge($managed[(int) $site['id']], $site);
        }
    }

    return array('ready' => true, 'tables' => pg_data_view_widget_tables_shape(array_values($managed), 'ws_wtable_columns'));
}

/**
 * Render a 'data_view' system widget: its layout with the Data view in the
 * part bound as section 'data_view'. Nothing in an e-mail. A view with no
 * table chosen prints nothing; staff see a line saying so.
 *
 * @param string $tree_json
 * @param int    $widget_id
 * @param array  $cfg       system_region_config: the view's description
 * @param string $mode
 * @return string
 */
function _render_system_widget_data_view($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_view.php');

    $ctx = pg_sw_render_context();

    if (!empty($ctx['email'])) {
        return '';
    }

    $tree = json_decode((string) $tree_json, true);

    if (!is_array($tree)) {
        $tree = array('type' => 'root', 'props' => array(), 'children' => array());
    }

    $cfg = is_array($cfg) ? $cfg : array();
    $description = $cfg;
    unset($description['regionType']);

    foreach (array_keys($description) as $key) {
        if (is_string($key) && ($key !== '') && ($key[0] === '_')) {
            unset($description[$key]);
        }
    }

    $viewer = pg_data_view_widget_viewer(
        pg_preview_as_viewer(),
        (defined('USER_ID') && is_scalar(USER_ID)) ? (int) USER_ID : 0,
        pg_sw_edit_chips_on()
    );
    $table_id = (isset($description['table']) && is_numeric($description['table'])) ? (int) $description['table'] : 0;

    if ($table_id <= 0) {
        $view = $viewer['staff'] ? '<p class="text-body-secondary small mb-0">' . h(lang('Choose a Data table for this view in its panel.')) . '</p>' . "\n" : '';
    } elseif (!pg_data_enabled()) {
        $view = pg_data_view_html($description, $viewer['user_id'], $viewer['staff']);
    } else {
        $table = pg_data_view_table($table_id);

        if (pg_data_view_widget_personal($table, $viewer['user_id'])) {
            pg_page_cache_personal('data_view');
        }

        $view = pg_data_view_html($description, $viewer['user_id'], $viewer['staff'], null, is_array($table) ? $table : array());
    }

    // No form posts to this widget: its Messages block, if a layout
    // carries one, is named for it alone and takes no other form's alerts.
    _pg_inject_messages_node($tree, 'data_view');
    $marker = '<!--pg-data-view-' . (int) $widget_id . '-->';
    pg_data_view_widget_mark($tree, $marker);
    $drawn = '';

    foreach ((array) ($tree['children'] ?? array()) as $child) {
        $drawn .= _render_tree_node($child, 0, 0);
    }

    return pg_data_view_widget_place(trim($drawn), $marker, $view);
}
