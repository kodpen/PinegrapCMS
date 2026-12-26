<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Data system widget (kind 'data_view'): a Data
 * table shown on a site page as a chart or a table. The description is the
 * widget's settings; what is read and drawn is includes/fn/data_view.php.
 * The widget's layout holds one part bound as section 'data_view', where the
 * view is placed; without it the view follows the layout. An opened chart is
 * the layout's own elements: its heading, its legend (a list of the series)
 * and its empty words, with the drawing in the part bound as 'data_chart'.
 *
 * @author      Erdal Güral
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

// Loaded by pg_widget_load('data_view') (includes/fn/widget_load.php).
//
// Who views: the signed-in account, or in an editor's Preview the visitor
// it is drawn as (pg_preview_as_viewer()); staff (a Manager or above, and
// every editor's Preview and canvas) see one muted line where a visitor
// sees nothing. Only JSON (show 'json') prints the rows as a JSON script
// element alone, no layout, and the line naming it only on the canvas; a
// chart or table may add them as JSON too.
// A view for members or named people depends on who asks, so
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
 * A description written in the page's language: one without a format of
 * its own (en | tr) takes Turkish on a Turkish page, English on an English
 * one, and on any other how that language writes 1234.56
 * (pg_tr_number_sample()), so its figures read as the page does; the dates
 * are then the English form.
 *
 * @param array  $description
 * @param string $language    pg_page_language()
 * @return array
 */
function pg_data_view_widget_format($description, $language)
{
    $description = is_array($description) ? $description : array();

    if (!in_array($description['format'] ?? '', array('en', 'tr'), true)) {
        $language = (string) $language;
        $description['format'] = (strtolower($language) === 'tr') ? 'tr' : 'en';
        $sample = in_array(strtolower($language), array('en', 'tr'), true) ? '' : pg_tr_number_sample($language);

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw_data.php');

        if (pg_image_draw_data_separators($sample) !== null) {
            $description['format'] = $sample;
        }
    }

    return $description;
}

/**
 * The widget's layout with its view's place marked: the children of the
 * first part bound as section $section become one marker. false when no
 * part is bound. Pure.
 *
 * @param array  $node    tree node, changed in place
 * @param string $marker
 * @param string $section data_view, or data_chart: an opened chart's drawing
 * @return bool
 */
function pg_data_view_widget_mark(&$node, $marker, $section = 'data_view')
{
    if (!is_array($node)) {
        return false;
    }

    if ((string) ($node['props']['_bindings']['section'] ?? '') === $section) {
        $node['children'] = array(array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => $marker), 'children' => array()));

        return true;
    }

    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            if (pg_data_view_widget_mark($child, $marker, $section)) {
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
 * The tables of a reached list the person reads (their access gives the
 * right to read), by id, in the order given. Pure.
 *
 * @param array[] $tables ws_wtables_reached() rows with access
 * @return array[] table id => row
 */
function pg_data_view_widget_readable($tables)
{
    $read = array();

    foreach ((array) $tables as $table) {
        if (is_array($table) && ((int) ($table['id'] ?? 0) > 0) && ws_wtable_may((string) ($table['access'] ?? ''), 'read')) {
            $read[(int) $table['id']] = $table;
        }
    }

    return $read;
}

/**
 * The Data tables a person reads in the Workspace (ws_wtables_reached()
 * with the right to read), by id, each with its site access. The one rule
 * of the widget's panel list, of the view drawn on the canvas for the
 * person designing and of the Preview's visitor offer, so a table that can
 * be chosen can be drawn. Kept per account for the request. Empty when
 * Data is off for them or the step that brings site access has not run.
 *
 * @param array $user validate_user()
 * @return array[] table id => ws_wtables row with access, site_* columns
 */
function pg_data_view_widget_read_tables($user)
{
    static $kept = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_view.php');
    $uid = is_array($user) ? (int) ($user['id'] ?? 0) : 0;

    if (($uid <= 0) || !pg_data_user_may($user) || !pg_data_site_ready()) {
        return array();
    }

    if (isset($kept[$uid])) {
        return $kept[$uid];
    }

    pg_data_view_load();
    $read = pg_data_view_widget_readable(ws_wtables_reached(ws_viewer($user), 'all'));

    if ($read) {
        foreach ((array) db_items("SELECT id, site_view, site_add, site_update, site_delete, site_rules FROM ws_wtables
            WHERE id IN ('" . implode("','", array_keys($read)) . "')") as $site) {
            $read[(int) $site['id']] = array_merge($read[(int) $site['id']], $site);
        }
    }

    return $kept[$uid] = $read;
}

/**
 * The tables the widget panel offers a person (designer/data_view_tables):
 * those they read (pg_data_view_widget_read_tables()), 200 at most. ready
 * false when Data is off for them or the step that brings site access has
 * not run.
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

    $read = array_slice(array_values(pg_data_view_widget_read_tables($user)), 0, 200);

    return array('ready' => true, 'tables' => pg_data_view_widget_tables_shape($read, 'ws_wtable_columns'));
}

/**
 * The account the canvas draws Data views for: set by designer/
 * preview_widgets when the canvas asks (never by the Preview), cleared
 * after. A view is then drawn for that person when they read its table
 * (pg_data_view_widget_read_tables()), whatever its View level above
 * Nobody: the columns the site reads and no other.
 *
 * @param array|false|null $user validate_user() to set, false to clear,
 *                               null to read
 * @return array|null
 */
function pg_data_view_widget_designer($user = null)
{
    static $designer = null;

    if ($user === false) {
        $designer = null;
    } elseif (is_array($user)) {
        $designer = $user;
    }

    return $designer;
}

/**
 * Whether the Preview offers "Visitor" for a Data view: its table shows
 * only to signed-in members or named people, so "Signed in" (read as the
 * operator) can draw what "Signed out" does not.
 *
 * @param mixed $cfg the widget's settings
 * @return bool
 */
function pg_data_view_widget_offers_visitor($cfg)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_view.php');
    $table_id = (is_array($cfg) && isset($cfg['table']) && is_numeric($cfg['table'])) ? (int) $cfg['table'] : 0;
    $table = ($table_id > 0) ? pg_data_view_table($table_id) : null;

    return is_array($table) && in_array(pg_data_site_level($table, 'view'), array(PG_DATA_SITE_NAMED, PG_DATA_SITE_MEMBERS), true);
}

/**
 * Whether a widget's settings ask for Only JSON (show 'json'): the rows
 * are put on the page as JSON alone, with no layout drawn around them.
 * Pure.
 *
 * @param mixed $cfg the widget's settings
 * @return bool
 */
function pg_data_view_widget_json_only($cfg)
{
    return is_array($cfg) && (($cfg['show'] ?? '') === 'json');
}

/**
 * Token values escaped once for the page: h(), and a caret written as
 * &#94;, so a cell holding ^^__data_title^^ is never filled as a token.
 * Pure.
 *
 * @param array $values token => raw text
 * @return array token => escaped text
 */
function pg_data_view_widget_escape($values)
{
    $out = array();

    foreach ((array) pg_sw_escape_token_values($values) as $key => $value) {
        $out[$key] = str_replace('^', '&#94;', (string) $value);
    }

    return $out;
}

/**
 * A sample cell's text in the designed table starter, by the column's
 * type: what the canvas shows until real rows are drawn there.
 *
 * @param string $type
 * @return string
 */
function pg_data_view_rows_sample_text($type)
{
    switch ((string) $type) {
        case 'number':
        case 'formula':
            return '1,250';
        case 'money':
            return '1,250.00';
        case 'date':
            return date('Y-m-d');
        case 'checkbox':
            return "\u{2713}";
    }

    return lang('Sample text');
}

/**
 * The designed table starter of a Data widget (show 'rows'), node for node
 * the editor's _sdDataViewRowsTree(): the ready table's look (a caption
 * bound to the title, a head row of column names, one loop row of cells,
 * a number column to the end), then the empty-state line and the line
 * saying how many rows were left out. $columns: each id, name and type,
 * twelve at most; null gives three sample columns bound to nothing. Also
 * the server's fallback for a designed view whose layout holds no main
 * loop (pg_data_view_widget_rows_view()). Pure but for lang().
 *
 * @param array|null $columns
 * @return array
 */
function pg_data_view_rows_default_tree($columns = null)
{
    $sem = function ($tag, $props = array(), $children = array()) {
        return array('type' => 'semantic', 'props' => array('tag' => $tag) + $props, 'children' => $children);
    };

    if (!is_array($columns)) {
        $columns = array(
            array('id' => '', 'name' => lang('Name'), 'type' => 'text'),
            array('id' => '', 'name' => lang('Amount'), 'type' => 'money'),
            array('id' => '', 'name' => lang('Date'), 'type' => 'date'),
        );
    }

    $heads = array();
    $cells = array();

    foreach (array_slice(array_values($columns), 0, PG_DATA_VIEW_COLUMNS_MAX) as $column) {
        $id = (string) ($column['id'] ?? '');
        $type = (string) ($column['type'] ?? '');
        $end = in_array($type, array('number', 'money', 'formula'), true) ? 'text-end' : '';
        $head = array('cssClass' => $end, 'text' => (string) ($column['name'] ?? ''), 'customName' => lang('Column heading'),
            '_attrs' => array(array('name' => 'scope', 'value' => 'col')));
        $cell = array('cssClass' => $end, 'text' => pg_data_view_rows_sample_text($type), 'customName' => (string) ($column['name'] ?? ''));

        if ($id !== '') {
            $head['_bindings'] = array('text' => '__data_head_' . $id);
            $cell['_bindings'] = array('text' => '__data_col_' . $id);
        }

        $heads[] = $sem('th', $head);
        $cells[] = $sem('td', $cell);
    }

    return array('type' => 'root', 'props' => array(), 'children' => array(
        $sem('div', array('cssClass' => 'table-responsive', 'customName' => lang('Data table')), array(
            $sem('table', array('cssClass' => 'table table-sm align-middle', 'customName' => lang('Table')), array(
                $sem('caption', array('cssClass' => 'caption-top', 'text' => lang('Data'), 'customName' => lang('Title'),
                    '_bindings' => array('text' => '__data_title'))),
                $sem('thead', array('cssClass' => '', 'customName' => lang('Table Head')), array(
                    $sem('tr', array('cssClass' => '', 'customName' => lang('Header Row')), $heads),
                )),
                $sem('tbody', array('cssClass' => '', 'customName' => lang('Table Body')), array(
                    array('type' => 'loop_area', 'props' => array(), 'children' => array(
                        $sem('tr', array('cssClass' => '', 'customName' => lang('Data row')), $cells),
                    )),
                )),
            )),
        )),
        $sem('p', array('cssClass' => 'text-body-secondary small mb-0', 'text' => lang('No rows to show.'), 'customName' => lang('No rows'),
            '_bindings' => array('eo_visible_if' => 'no_data_rows'))),
        $sem('p', array('cssClass' => 'text-body-secondary small mb-0 pg-hide-if-empty', 'text' => str_replace('%d', '12', lang('%d more rows')),
            'customName' => lang('More rows'), '_bindings' => array('text' => '__data_more_rows'))),
    ));
}

/**
 * The columns a designed table starter takes from a view that is shown:
 * the description's chosen columns in their order, else the open columns
 * in the table's order, twelve at most; each id, name and type. Only the
 * open columns pg_data_view_rows() handed out. Pure.
 *
 * @param array $read pg_data_view_rows() of a view that is shown
 * @return array
 */
function pg_data_view_rows_starter_columns($read)
{
    $open = (array) ($read['columns'] ?? array());
    $ids = array();

    foreach ((array) ($read['data']['columns'] ?? array()) as $id) {
        if (isset($open[$id]) && !in_array((string) $id, $ids, true)) {
            $ids[] = (string) $id;
        }
    }

    if (!$ids) {
        $ids = array_map('strval', array_keys($open));
    }

    $out = array();

    foreach (array_slice($ids, 0, PG_DATA_VIEW_COLUMNS_MAX) as $id) {
        $out[] = array('id' => $id, 'name' => (string) ($open[$id]['name'] ?? ''), 'type' => (string) ($open[$id]['type'] ?? ''));
    }

    return $out;
}

/**
 * Designed rows (show 'rows'): the widget's layout with its main loop
 * (_split_widget_tree()) printed once per visible row, each row's parts
 * reading __data_col_<column id>, the rest of the layout printed once with
 * __data_title, __data_more_rows and __data_head_<column id>; the flags
 * has_data_rows and no_data_rows keep or drop parts. Only the open columns
 * pg_data_view_rows() hands out have tokens: a part bound to another reads
 * empty. A view that cannot be shown prints no layout: nothing for a
 * visitor, the staff line for staff. On the canvas for the person
 * designing, the line saying who sees it follows; the rows as JSON when
 * the description asks for them.
 *
 * @param array      $tree      the widget's layout
 * @param mixed      $cfg       the stored description
 * @param int        $user_id   the account read for, 0 signed out
 * @param bool       $staff     whether the staff line shows
 * @param array|null $reader    pg_data_view_reader() (tests give their own)
 * @param array|null $table     pg_data_view_table() (tests give their own)
 * @param array      $options   as pg_data_view_html()
 * @param int        $widget_id
 * @return string
 */
function pg_data_view_widget_rows_view($tree, $cfg, $user_id, $staff, $reader, $table, $options, $widget_id)
{
    static $placement = 0;

    $got = pg_data_view_read($cfg, $user_id, $staff, $reader, $table, $options);

    if ($got['read'] === null) {
        return $got['line'];
    }

    $read = $got['read'];
    $widget_id = (int) $widget_id;
    $tree = is_array($tree) ? $tree : array('type' => 'root', 'props' => array(), 'children' => array());

    // A layout with no main loop (a chart's or a ready table's, or none)
    // draws the designed table starter from the view's columns.
    if (_split_widget_tree($tree)['loop_children'] === null) {
        $tree = pg_data_view_rows_default_tree(pg_data_view_rows_starter_columns($read));
    }

    $static_tokens = pg_data_view_static_tokens($read);

    _eo_apply_visibility_bindings($tree, array('has_data_rows' => (bool) $read['rows'], 'no_data_rows' => !$read['rows']));
    _pg_inject_messages_node($tree, 'data_view');

    // A page may place one view twice: its rows' ids stay apart.
    $placed = ++$placement;
    $again = pg_sw_widget_drawn_before($widget_id) ? $placed : 0;
    $split = _split_widget_tree($tree);
    $rows = '';

    if ($split['loop_children'] !== null) {
        $template = '';

        foreach ($split['loop_children'] as $child) {
            $template .= _render_tree_node($child, 0, 0);
        }

        $template = trim($template);

        foreach ($read['rows'] as $i => $row) {
            $html = pg_sw_sweep_tokens(_pg_sw_fill_tokens($template, pg_data_view_widget_escape(pg_data_view_row_tokens($read, $row) + $static_tokens)));
            $rows .= pg_sw_uniquify_loop_row_ids($html, $widget_id, $i + 1, $again);
        }
    }

    $static = '';

    foreach ((array) ($split['static_tree']['children'] ?? array()) as $child) {
        $static .= _render_tree_node($child, 0, 0);
    }

    $static = pg_sw_uniquify_row_ids(pg_sw_sweep_tokens(_pg_sw_fill_tokens(trim($static), pg_data_view_widget_escape($static_tokens))), $widget_id, 1000 + $placed);
    $under = $got['designing'] ? pg_data_view_audience_line($read['level']) : '';
    $json = (($widget_id > 0) && $read['data']['json'] && !empty($options['json'])) ? pg_data_view_json_html($read, $widget_id) : '';

    return str_replace('<!--pg-loop-slot-->', $rows, $static) . $under . $json;
}

/**
 * Whether the layout draws the widget's chart as its own elements: a part
 * bound as section 'data_chart' stands anywhere in it while the view is
 * shown as a chart. The editor's _sdDataViewChartOpen() asks the same.
 * Pure.
 *
 * @param mixed $tree the widget's layout, or a node of it
 * @param mixed $cfg  the stored description
 * @return bool
 */
function pg_data_view_widget_chart_open($tree, $cfg)
{
    if (!is_array($tree) || (is_array($cfg) && in_array($cfg['show'] ?? '', array('table', 'json', 'rows'), true))) {
        return false;
    }

    if ((string) ($tree['props']['_bindings']['section'] ?? '') === 'data_chart') {
        return true;
    }

    foreach ((array) ($tree['children'] ?? array()) as $child) {
        if (pg_data_view_widget_chart_open($child, $cfg)) {
            return true;
        }
    }

    return false;
}

/**
 * The parts of a layout bound as section 'data_chart' taken out: an empty
 * chart has no drawing, and a view that cannot be read has none. Pure.
 *
 * @param array $node tree node, changed in place
 * @return void
 */
function pg_data_view_widget_drop_chart(&$node)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) {
        return;
    }

    $kept = array();

    foreach ($node['children'] as $child) {
        if ((string) ($child['props']['_bindings']['section'] ?? '') !== 'data_chart') {
            pg_data_view_widget_drop_chart($child);
            $kept[] = $child;
        }
    }

    $node['children'] = $kept;
}

/**
 * An opened chart (pg_data_view_widget_chart_open()): the layout drawn as
 * designed, the chart's drawing alone in the part bound as 'data_chart'.
 * __data_heading reads the title when one is set, and the tokens of
 * pg_data_view_static_tokens() are at hand; the list data.series is the
 * legend; the flags has_data_rows, no_data_rows and has_data_series keep or
 * drop parts, no_data_rows following the drawing: a donut with no value
 * above zero is empty too. A view that cannot be shown draws what a closed
 * chart does there: nothing for a visitor, the staff line in the widget's
 * part for staff. The line saying who sees it and the rows as JSON follow
 * as with designed rows. Parameters as pg_data_view_widget_rows_view().
 *
 * @param array      $tree
 * @param mixed      $cfg
 * @param int        $user_id
 * @param bool       $staff
 * @param array|null $reader
 * @param array|null $table
 * @param array      $options
 * @param int        $widget_id
 * @return string
 */
function pg_data_view_widget_chart_view($tree, $cfg, $user_id, $staff, $reader, $table, $options, $widget_id)
{
    static $placement = 0;

    $got = pg_data_view_read($cfg, $user_id, $staff, $reader, $table, $options);

    if ($got['read'] === null) {
        return pg_data_view_widget_closed_view($tree, $got['line'], $widget_id);
    }

    $read = $got['read'];
    $widget_id = (int) $widget_id;
    $chart = pg_data_view_chart($read, true);
    $table_id = (int) $read['data']['table'];
    $tokens = array('__data_heading' => (string) $read['data']['title'], 'data_table_id' => (string) $table_id) + pg_data_view_static_tokens($read);

    _eo_apply_visibility_bindings($tree, array(
        'has_data_rows'   => !$chart['empty'],
        'no_data_rows'    => $chart['empty'],
        'has_data_series' => (bool) $chart['series'],
    ));

    $marker = '<!--pg-data-chart-' . $widget_id . '-->';

    if ($chart['empty']) {
        pg_data_view_widget_drop_chart($tree);
    } else {
        pg_data_view_widget_mark($tree, $marker, 'data_chart');
    }

    $drawn = '';

    foreach ((array) ($tree['children'] ?? array()) as $child) {
        $drawn .= _render_tree_node($child, 0, 0);
    }

    pg_sw_list_publish('data', pg_sw_list_data_rows($table_id, $chart['series'], pg_data_view_paint()));

    $drawn = pg_sw_uniquify_row_ids(pg_sw_sweep_tokens(_pg_sw_fill_tokens(trim($drawn), pg_data_view_widget_escape($tokens))), $widget_id, 1000 + (++$placement));
    $under = $got['designing'] ? pg_data_view_audience_line($read['level']) : '';
    $json = (($widget_id > 0) && $read['data']['json'] && !empty($options['json'])) ? pg_data_view_json_html($read, $widget_id) : '';

    return str_replace($marker, $chart['svg'], $drawn) . $under . $json;
}

/**
 * The widget's layout around a view that is not drawn from it: $view in the
 * part bound as section 'data_view', whatever that part holds, else after
 * the layout; nothing when $view prints nothing. The parts of an opened
 * chart standing elsewhere have no value to show, whatever the view is
 * shown as now: the drawing is taken out and the tokens read empty.
 *
 * @param array  $tree
 * @param string $view
 * @param int    $widget_id
 * @return string
 */
function pg_data_view_widget_closed_view($tree, $view, $widget_id)
{
    $opened = pg_data_view_widget_chart_open($tree, array());

    $marker = '<!--pg-data-view-' . (int) $widget_id . '-->';
    pg_data_view_widget_mark($tree, $marker);

    if ($opened) {
        _eo_apply_visibility_bindings($tree, array('has_data_rows' => false, 'no_data_rows' => false, 'has_data_series' => false));
        pg_data_view_widget_drop_chart($tree);
    }

    $drawn = '';

    foreach ((array) ($tree['children'] ?? array()) as $child) {
        $drawn .= _render_tree_node($child, 0, 0);
    }

    $drawn = trim($opened ? pg_sw_sweep_tokens($drawn) : $drawn);

    return pg_data_view_widget_place($drawn, $marker, $view);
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

    // No form posts to this widget: its Messages block, if a layout
    // carries one, is named for it alone and takes no other form's alerts.
    _pg_inject_messages_node($tree, 'data_view');

    $cfg = is_array($cfg) ? $cfg : array();
    $description = $cfg;
    unset($description['regionType']);

    foreach (array_keys($description) as $key) {
        if (is_string($key) && ($key !== '') && ($key[0] === '_')) {
            unset($description[$key]);
        }
    }

    $description = pg_data_view_widget_format($description, pg_page_language());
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

        $designer = $viewer['staff'] ? pg_data_view_widget_designer() : null;
        $read = $designer ? pg_data_view_widget_read_tables($designer) : array();
        $operator = (defined('USER_ID') && is_scalar(USER_ID)) ? (int) USER_ID : 0;
        $options = array(
            // The canvas: drawn for the person designing when they read
            // the table; its rows and open columns they already read.
            'designing' => isset($read[$table_id]),
            // The canvas, whether or not they read the table: an Only
            // JSON view shows its line there, never on the site.
            'canvas'    => $designer !== null,
            // A Preview drawn signed out names the bar's "Visitor" >
            // "Signed in" when the operator would see the view.
            'operator'  => (pg_preview_as_viewer()['preview'] ?? false) && !$designer && ($viewer['user_id'] === 0) ? $operator : 0,
            // The rows as JSON, when the description asks for it, carry
            // the widget's id for tools to find them.
            'json'      => (int) $widget_id,
        );

        // Designed rows: the layout is the view, its main loop one row per
        // visible row.
        if (($description['show'] ?? '') === 'rows') {
            return pg_data_view_widget_rows_view($tree, $description, $viewer['user_id'], $viewer['staff'], null, is_array($table) ? $table : array(), $options, $widget_id);
        }

        // An opened chart: its heading, legend and empty words are the
        // layout's own elements.
        if (pg_data_view_widget_chart_open($tree, $description)) {
            return pg_data_view_widget_chart_view($tree, $description, $viewer['user_id'], $viewer['staff'], null, is_array($table) ? $table : array(), $options, $widget_id);
        }

        $view = pg_data_view_html($description, $viewer['user_id'], $viewer['staff'], null, is_array($table) ? $table : array(), $options);
    }

    // Only JSON draws nothing a visitor sees, so no layout stands around
    // it: a heading over an empty box would be all of it.
    if (pg_data_view_widget_json_only($description)) {
        return trim((string) $view) === '' ? '' : $view;
    }

    return pg_data_view_widget_closed_view($tree, $view, $widget_id);
}
