<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the grid and the row drawer of one Data table's screen
 * (workspace_wtables.php?id=N). A cell is one line cut with an ellipsis,
 * its whole text in the title; a column's type gives its cells a width
 * (number, money, date and checkbox narrow, text wide) and figures stand
 * right. The grid scrolls in its own box with the head row, the "#" column
 * and the totals rows held in view. A row opens in a form drawer, which is
 * also the New row form. A cell of a text, number, money, date, checkbox,
 * status, person or record link column is changed in the grid itself
 * (assets/js/workspace_wtable_grid.js), one cell a post through the
 * screen's row_cell action; a person is chosen from the team and a record
 * link from a search, in a dropdown under the cell. Nothing here reads the
 * database.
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
 * The width and alignment of a column's cells by the type they show (a
 * lookup or rollup passes the type of the column it reads). Pure.
 *
 * @param string $type    a column type
 * @param array  $options the column's options (a date's time)
 * @return array array('width' => narrow|medium|wide, 'end' => bool)
 */
function ws_wtable_grid_shape($type, $options = array())
{
    switch ((string) $type) {
        case 'number':
        case 'money':
            return array('width' => 'narrow', 'end' => true);

        case 'formula':
            return array('width' => 'medium', 'end' => true);

        case 'date':
            return array('width' => empty($options['time']) ? 'narrow' : 'medium', 'end' => false);

        case 'checkbox':
            return array('width' => 'narrow', 'end' => false);

        case 'text':
        case 'list':
            return array('width' => 'wide', 'end' => false);
    }

    return array('width' => 'medium', 'end' => false);
}

/**
 * One cell of the grid: one line in its width, the whole text as its title.
 * Pure.
 *
 * @param array  $shape ws_wtable_grid_shape()
 * @param string $html  what the cell shows, escaped
 * @param string $title the cell's whole text, raw; empty for none
 * @param string $attrs more attributes of the td, escaped, with a leading
 *                      space (the grid's column, editor and value)
 * @return string HTML
 */
function ws_wtable_grid_cell_html($shape, $html, $title, $attrs = '')
{
    $title = (string) $title;

    return '<td class="ws-wt-c ws-wt-c-' . h((string) $shape['width']) . (!empty($shape['end']) ? ' text-end' : '') . '"' . (string) $attrs . '>'
        . '<div class="ws-wt-cell"' . (($title !== '') ? ' title="' . str_replace(array("\r\n", "\r", "\n"), '&#10;', h($title)) . '"' : '') . '>' . $html . '</div></td>';
}

/**
 * The field a cell turns into when it is changed in the grid, '' when the
 * cell opens the row drawer instead: formula, lookup, rollup, person, record
 * link, row link and list cells, and a text that has more than one line
 * (one line of the grid would lose its breaks). A person cell opens the
 * people picker and a record link cell the record search. Pure.
 *
 * @param array $column type, options
 * @param mixed $value  the stored cell
 * @return string text, number, money, date, datetime, checkbox, status,
 *                person, link or ''
 */
function ws_wtable_grid_cell_editor($column, $value = null)
{
    $type = (string) ($column['type'] ?? '');

    switch ($type) {
        case 'text':
            return (is_string($value) && preg_match('/[\r\n]/', $value)) ? '' : 'text';

        case 'date':
            return empty($column['options']['time']) ? 'date' : 'datetime';

        case 'number':
        case 'money':
        case 'checkbox':
        case 'status':
        case 'person':
        case 'link':
            return $type;
    }

    return '';
}

/**
 * The kinds a record link column's picker searches, as the kind control
 * lists them: the column's own kinds in its order, of those the reader may
 * tag; every record kind the reader may tag when the column names none.
 * Pure.
 *
 * @param array $column type, options (kinds)
 * @param array $types  ws_ref_types() of the reader: key => label, record
 * @return array list of array('key', 'label')
 */
function ws_wtable_pick_kinds($column, $types)
{
    if ((string) ($column['type'] ?? '') !== 'link') {
        return array();
    }

    $named = array_values(array_filter((array) ($column['options']['kinds'] ?? array()), 'is_string'));
    $keys = empty($named) ? array_map('strval', array_keys((array) $types)) : $named;
    $out = array();

    foreach ($keys as $key) {
        if (isset($types[$key]) && (($types[$key]['record'] ?? true) !== false)) {
            $out[] = array('key' => $key, 'label' => (string) ($types[$key]['label'] ?? $key));
        }
    }

    return $out;
}

/**
 * The record search's answer (ws_ref_search() rows) as the picker draws
 * its rows: the value a link cell takes (kind:id), the kind, the id, the
 * name and a detail line. A row with no kind or id is left out. Pure.
 *
 * @param array $items
 * @return array list of array('value', 'kind', 'id', 'label', 'detail')
 */
function ws_wtable_pick_rows($items)
{
    $out = array();

    foreach ((array) $items as $item) {
        if (!is_array($item)) {
            continue;
        }

        $kind = (string) ($item['type'] ?? '');
        $id = (int) ($item['id'] ?? 0);

        if (!preg_match('/^[a-z_]{1,32}$/', $kind) || ($id <= 0)) {
            continue;
        }

        $out[] = array(
            'value'  => $kind . ':' . $id,
            'kind'   => $kind,
            'id'     => $id,
            'label'  => (string) ($item['label'] ?? ''),
            'detail' => (string) ($item['meta'] ?? ''),
        );
    }

    return $out;
}

/**
 * The row change one cell typed in the grid writes: that cell alone, read
 * as the row drawer reads its field (ws_wtable_screen_cell_from_form()), on
 * the revision the row was drawn with. Null for a column the grid does not
 * change. Pure.
 *
 * @param string|int $column_id
 * @param array      $column
 * @param mixed      $raw      the field's value as posted
 * @param mixed      $revision
 * @return array|null cells, revision (ws_wtable_row_update() input)
 */
function ws_wtable_grid_cell_change($column_id, $column, $raw, $revision)
{
    if (ws_wtable_grid_cell_editor($column) === '') {
        return null;
    }

    return array(
        'cells'    => array((string) (int) $column_id => ws_wtable_screen_cell_from_form($column, is_scalar($raw) ? (string) $raw : '')),
        'revision' => is_scalar($revision) ? (int) $revision : 0,
    );
}

/**
 * What a person changed on a row that somebody else may have written since:
 * the cells typed other than they stood when the form was drawn, those of
 * them that may be laid over the row as it is now, and those the other
 * person changed too, to another value. A cell both gave the same value is
 * neither. A cell whose earlier value is not known counts as the other's
 * when it differs from what is stored. Pure.
 *
 * @param array $columns column id => column
 * @param array $stored  column id => value the row holds now
 * @param array $was     column id => the field's value when it was drawn
 * @param array $typed   column id => the field's value as posted
 * @return array changed (ids), cells (id => value to write), clash (ids)
 */
function ws_wtable_grid_cells_onto($columns, $stored, $was, $typed)
{
    $out = array('changed' => array(), 'cells' => array(), 'clash' => array());

    foreach ($columns as $id => $column) {
        $id = (string) $id;

        if (!isset($typed[$id]) || !is_string($typed[$id]) || !ws_wtable_type_stores((string) $column['type'])) {
            continue;
        }

        // Read as the store would be given them, so that a browser's line
        // breaks or a figure written another way are no change.
        $read = function ($raw) use ($column) {
            return json_encode(ws_wtable_screen_cell_from_form($column, str_replace(array("\r\n", "\r"), "\n", $raw)), JSON_PARTIAL_OUTPUT_ON_ERROR);
        };
        $now = $read(ws_wtable_screen_cell_to_form($column, $stored[$id] ?? null));
        $before = (isset($was[$id]) && is_string($was[$id])) ? $read($was[$id]) : null;
        $mine = $read($typed[$id]);

        if ($mine === (($before === null) ? $now : $before)) {
            continue;
        }

        $out['changed'][] = $id;

        if ($mine === $now) {
            continue;
        }

        if ($before === $now) {
            $out['cells'][$id] = ws_wtable_screen_cell_from_form($column, $typed[$id]);
        } else {
            $out['clash'][] = $id;
        }
    }

    return $out;
}

/**
 * Write a change made in the grid or the row drawer. When the row was
 * written meanwhile, the cells the person changed are laid over it as it
 * is now, so that two people filling two cells of one row both keep their
 * figure; a cell both changed is refused (clash) and nothing is written.
 *
 * @param array      $viewer
 * @param array      $table
 * @param array      $row     ws_wtable_row()
 * @param array      $change  cells, revision (ws_wtable_row_update() input)
 * @param array      $columns column id => column
 * @param array      $typed   column id => the field's value as posted
 * @param array|null $was     column id => the field's value when it was
 *                            drawn; null when the form did not say
 * @return array ws_wtable_row_update()'s answer; clash: ids both changed
 */
function ws_wtable_grid_row_save($viewer, $table, $row, $change, $columns, $typed, $was)
{
    $result = ws_wtable_row_update($viewer, $table, $row, $change);

    // Another write may come between the read and the write: read again.
    for ($try = 0; ($try < 3) && is_array($was) && ($result['error'] === 'changed_meanwhile'); $try++) {
        $now = ws_wtable_row((int) $table['id'], (int) $row['id']);

        if (!$now) {
            return ws_wtable_refusal('not_found', '', 404);
        }

        $onto = ws_wtable_grid_cells_onto($columns, ws_wtable_cells_decode($now['cells'] ?? null), $was, $typed);

        if (!empty($onto['clash'])) {
            return $result + array('clash' => $onto['clash']);
        }

        if (empty($onto['cells'])) {
            return array('ok' => true, 'error' => '', 'field' => '', 'status' => 200, 'revision' => (int) $now['revision']);
        }

        $result = ws_wtable_row_update($viewer, $table, $now, array('cells' => $onto['cells'], 'revision' => (int) $now['revision']));
    }

    return $result;
}

/**
 * A refused cell in the store's words: the code the store gave that cell,
 * else the refusal as a whole (a key taken names its rows). Pure but for
 * lang().
 *
 * @param array      $result    a store refusal
 * @param string|int $column_id
 * @return string
 */
function ws_wtable_grid_cell_refusal_text($result, $column_id)
{
    $errors = (array) ($result['errors'] ?? array());

    if (isset($errors[(string) (int) $column_id]) && is_string($errors[(string) (int) $column_id])) {
        return ws_wtable_screen_error_text($errors[(string) (int) $column_id]);
    }

    return ws_wtable_screen_refusal_text($result);
}

/**
 * A row's cells as the grid draws them, by column id: the text one line in
 * its width, a status as its badge, a formula's error as #CODE. A person
 * who may change the row gets on each cell its column, and on a cell the
 * grid changes its field and the value the field opens with. Pure but for
 * lang().
 *
 * @param array $columns  column id => column
 * @param array $shapes   column id => ws_wtable_grid_shape()
 * @param array $row      a row as read (cells, formula_errors)
 * @param array $people   ws_people() with link and lookup texts
 * @param bool  $can_write
 * @return array column id => td HTML
 */
function ws_wtable_grid_row_cells($columns, $shapes, $row, $people, $can_write)
{
    $out = array();

    foreach ($columns as $column_id => $column) {
        $value = $row['cells'][$column_id] ?? null;
        $text = ws_wtable_screen_cell_text($column, $value, $people);

        if (($column['type'] === 'formula') && isset($row['formula_errors'][$column_id])) {
            $text = (string) $row['formula_errors'][$column_id];
            $cell = '<span class="fg-danger">#' . h(strtoupper($text)) . '</span>';
        } elseif (($column['type'] === 'status') && ($text !== '')) {
            $color = '';

            foreach ((array) ($column['options']['choices'] ?? array()) as $choice) {
                if (((string) $choice['key'] === (string) $value) && ((string) ($choice['color'] ?? '') !== '')) {
                    $color = ' style="background: ' . h($choice['color']) . '; color: #fff;"';
                }
            }

            $cell = '<span class="badge theme-secondary fw-normal"' . $color . '>' . h($text) . '</span>';
        } else {
            // One line: the line breaks of a text show as spaces, the
            // whole text in the title.
            $cell = h($text);
        }

        $attrs = '';

        if ($can_write) {
            $editor = ws_wtable_grid_cell_editor($column, $value);
            $attrs = ' data-ws-wt-col="' . (int) $column_id . '" tabindex="-1"'
                . (($editor !== '') ? ' data-ws-wt-edit="' . $editor . '" data-ws-wt-value="' . h(ws_wtable_screen_cell_to_form($column, $value)) . '"' : '');
        }

        $out[(string) $column_id] = ws_wtable_grid_cell_html($shapes[(string) $column_id] ?? ws_wtable_grid_shape($column['type']), $cell, $text, $attrs);
    }

    return $out;
}

/**
 * What the grid's script needs to turn a cell into its field: where it
 * posts, the table, each column's name, a money column's currency, a
 * status column's choices, a record link column's kinds
 * (ws_wtable_pick_kinds()), the team a person column picks from, and its
 * texts. Pure but for lang().
 *
 * @param string $url      the screen's address
 * @param int    $table_id
 * @param string $token    the form token
 * @param array  $columns  column id => column
 * @param array  $types    ws_wtable_kind_types() of the reader
 * @param array  $team     ws_team_members(): id, name, title
 * @param string $back     the page's query (ws_wtable_grid_back_qs()), sent
 *                         with a cell so its answer totals the same rows
 * @return array
 */
function ws_wtable_grid_script_config($url, $table_id, $token, $columns, $types = array(), $team = array(), $back = '')
{
    $out = array();
    $person = false;

    foreach ($columns as $column_id => $column) {
        if (ws_wtable_grid_cell_editor($column) === '') {
            continue;
        }

        $item = array('name' => (string) $column['name']);

        if (($column['type'] === 'money') && ((string) ($column['options']['currency'] ?? '') !== '')) {
            $item['currency'] = (string) $column['options']['currency'];
        }

        if ($column['type'] === 'status') {
            $item['choices'] = array();

            foreach ((array) ($column['options']['choices'] ?? array()) as $choice) {
                $item['choices'][] = array('key' => (string) $choice['key'], 'label' => (string) $choice['label']);
            }
        }

        if ($column['type'] === 'link') {
            $item['kinds'] = ws_wtable_pick_kinds($column, $types);

            // The column names no kind the site has: the picker says so.
            if (empty($item['kinds'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_kinds.php');
                $known = ws_wtable_site_kinds();
                $missing = ws_wtable_kinds_missing($column['options'], $known);

                if (!empty($missing) && (count($missing) === count((array) $column['options']['kinds']))) {
                    $item['note'] = ws_wtable_kinds_hint($column['options'], $known);
                }
            }
        }

        $person = $person || ($column['type'] === 'person');
        $out[(string) (int) $column_id] = $item;
    }

    $people = array();

    foreach ($person ? (array) $team : array() as $member) {
        $people[] = array('id' => (int) $member['id'], 'name' => (string) $member['name'], 'detail' => (string) ($member['title'] ?? ''));
    }

    return array(
        'url'     => (string) $url,
        'table'   => (int) $table_id,
        'token'   => (string) $token,
        'back'    => (string) $back,
        'columns' => $out,
        'people'  => $people,
        'texts'   => array(
            'none'      => lang('(none)'),
            'saving'    => lang('Saving…'),
            'saved'     => lang('The cell was saved.'),
            'error'     => lang('Something went wrong. Please try again.'),
            'keys'      => lang('Enter saves, Escape gives it up, Tab goes to the next cell.'),
            'date'      => ws_wtable_screen_error_text('not_date'),
            'search'    => lang('Search'),
            'searching' => lang('Searching…'),
            'nothing'   => lang('Nothing found.'),
            'remove'    => lang('Remove'),
            'kind'      => lang('Kind'),
            'pick_keys' => lang('Up and down arrows to move, Enter to choose, Escape to close. kind:id, such as contact:12, is taken as typed.'),
        ),
    );
}

/**
 * The page of rows a post from the grid came from, as the address's query
 * after ?id=N: the conditions, the sort and the totals switch read again as
 * the screen reads them (ws_wtable_query_from_get()), then the page, an
 * offset (from) while a query is on, else the position the page starts
 * after (after, after_id); on the calendar view its date column and month
 * instead of the page, on the gallery its cover column and offset. Anything else the post carried is dropped. Pure.
 *
 * @param mixed $raw the page's query as the form sent it (wt_back)
 * @return string '' or '&…', ready to follow ?id=N
 */
function ws_wtable_grid_back_qs($raw)
{
    if (!is_string($raw) || ($raw === '') || (strlen($raw) > 8000)) {
        return '';
    }

    $get = array();
    parse_str(ltrim($raw, '&?'), $get);

    $params = ws_wtable_query_params(ws_wtable_query_from_get($get));
    $active = !empty($params);

    if (is_string($get['totals'] ?? null) && ($get['totals'] === 'all')) {
        $params['totals'] = 'all';
    }

    $qs = empty($params) ? '' : '&' . http_build_query($params);
    $number = function ($key) use ($get) {
        return (is_string($get[$key] ?? null) && ctype_digit($get[$key])) ? (int) $get[$key] : 0;
    };

    // The calendar view shows every row of its month: no page, but its date
    // column and month.
    // The gallery: its cover column and the offset of its page of cards.
    if (($get['view'] ?? '') === 'gallery') {
        return $qs . '&view=gallery' . (($number('by') > 0) ? '&by=' . $number('by') : '') . (($number('from') > 0) ? '&from=' . $number('from') : '');
    }

    if (($get['view'] ?? '') === 'calendar') {
        return $qs . '&view=calendar' . (($number('by') > 0) ? '&by=' . $number('by') : '')
            . ((is_string($get['month'] ?? null) && preg_match('/^\d{4}-\d{2}$/', $get['month'])) ? '&month=' . $get['month'] : '');
    }

    if ($active) {
        return $qs . (($number('from') > 0) ? '&from=' . $number('from') : '');
    }

    return $qs . ws_wtable_screen_after_qs($number('after'), $number('after_id'));
}

/**
 * The entries of a column's head menu (ws_wtable_screen_menu_entries()):
 * Sort ascending and descending, Filter by this column, then for a writer
 * Rename and Change type (opening the Columns drawer at the column), Move
 * left and right as far as the column's place allows, and Delete with the
 * confirm the Columns drawer asks. Pure but for lang().
 *
 * @param int        $column_id
 * @param int        $place     the column's place, 1-based
 * @param int        $count     the table's columns
 * @param array|null $sort      asc, desc (addresses), now ('', asc, desc);
 *                              null for a column that sorts nothing
 * @param bool       $filter    the Filter box takes the column
 * @param bool       $can_write
 * @param bool       $retype    the column's type may change
 * @param string     $name      the column's name, for the delete confirm
 * @return array
 */
function ws_wtable_grid_column_menu_items($column_id, $place, $count, $sort, $filter, $can_write, $retype, $name = '')
{
    $column_id = (int) $column_id;
    $reads = array();
    $writes = array();

    if (is_array($sort)) {
        $reads[] = array('label' => lang('Sort ascending'), 'icon' => 'bi-sort-up', 'href' => (string) $sort['asc'], 'current' => ((string) $sort['now'] === 'asc'));
        $reads[] = array('label' => lang('Sort descending'), 'icon' => 'bi-sort-down', 'href' => (string) $sort['desc'], 'current' => ((string) $sort['now'] === 'desc'));
    }

    if ($filter) {
        $reads[] = array('label' => lang('Filter by this column'), 'icon' => 'bi-funnel', 'attrs' => 'data-ws-wt-filter-col="' . $column_id . '"');
    }

    if ($can_write) {
        $prefix = 'ws_wt_col_' . $column_id;
        $writes[] = array('label' => lang('Rename'), 'icon' => 'bi-pencil', 'attrs' => 'data-ws-wt-goto="ws-wt-col-' . $column_id . '" data-ws-wt-focus="' . $prefix . '_name"');

        if ($retype) {
            $writes[] = array('label' => lang('Change type'), 'icon' => 'bi-arrow-left-right', 'attrs' => 'data-ws-wt-goto="ws-wt-col-' . $column_id . '" data-ws-wt-focus="' . $prefix . '_to"');
        }

        if ((int) $place > 1) {
            $writes[] = array('label' => lang('Move left'), 'icon' => 'bi-arrow-left', 'action' => 'column_move',
                'data' => array('column' => $column_id, 'position' => (int) $place - 1, 'target' => 'rows'));
        }

        if ((int) $place < (int) $count) {
            $writes[] = array('label' => lang('Move right'), 'icon' => 'bi-arrow-right', 'action' => 'column_move',
                'data' => array('column' => $column_id, 'position' => (int) $place + 1, 'target' => 'rows'));
        }

        $writes[] = array('divider' => true);
        $writes[] = array('label' => lang('Delete'), 'icon' => 'bi-trash', 'danger' => true, 'action' => 'column_delete',
            'data' => array('column' => $column_id, 'target' => 'rows'),
            'confirm' => lang(array('string' => 'Delete the column {var:1}? Its cells cannot be brought back.', 'vars' => (string) $name)));
    }

    return (!empty($reads) && !empty($writes)) ? array_merge($reads, array(array('divider' => true)), $writes) : array_merge($reads, $writes);
}

/**
 * The entries of a row's menu: Move up and Move down while the rows stand
 * in the table's own order (no filter, no sort) and the row is not at that
 * end of the table, then its Delete. A move posts the row's new place to
 * ws_wtable_row_move(). Pure but for lang().
 *
 * @param array  $row        a row as read (id, position, revision)
 * @param int    $row_count  the table's rows
 * @param bool   $order_free the rows are shown in the table's order
 * @param string $confirm    the delete's confirm
 * @return array
 */
function ws_wtable_grid_row_menu_items($row, $row_count, $order_free, $confirm)
{
    $id = (int) $row['id'];
    $position = (int) $row['position'];
    $items = array();

    if ($order_free && ($position > 1)) {
        $items[] = array('label' => lang('Move up'), 'icon' => 'bi-arrow-up', 'action' => 'row_move', 'data' => array('row' => $id, 'position' => $position - 1));
    }

    if ($order_free && ($position < (int) $row_count)) {
        $items[] = array('label' => lang('Move down'), 'icon' => 'bi-arrow-down', 'action' => 'row_move', 'data' => array('row' => $id, 'position' => $position + 1));
    }

    if (!empty($items)) {
        $items[] = array('divider' => true);
    }

    $items[] = array('label' => lang('Delete'), 'icon' => 'bi-trash', 'danger' => true, 'action' => 'row_delete',
        'data' => array('row' => $id, 'revision' => (int) $row['revision']), 'confirm' => (string) $confirm);

    return $items;
}

/**
 * A menu of the grid: its toggle and the entries under it, placed fixed on
 * the page and opened in the body, so that neither the grid's scrolling box
 * cuts it nor its sticky head and totals rows draw over it. '' when no
 * entry is left.
 *
 * @param string $class the toggle's classes
 * @param string $label the toggle's name, for its title and screen readers
 * @param string $inner the toggle's content, HTML
 * @param array  $items ws_wtable_screen_menu_entries()
 * @return string HTML
 */
function ws_wtable_grid_menu($class, $label, $inner, $items)
{
    $entries = ws_wtable_screen_menu_entries($items);

    if ($entries === '') {
        return '';
    }

    return '<span class="pg-menu-wrap"><button type="button" class="' . h($class) . '" data-bs-toggle="menu" data-bs-strategy="fixed" data-bs-container="body" aria-expanded="false" title="' . h($label) . '" aria-label="' . h($label) . '">'
        . $inner . '</button><ul class="menu ws-wt-menu">' . $entries . '</ul></span>';
}

/**
 * How many rows a text field of the row drawer takes to show its value
 * whole: a line each, a line longer than the drawer's width counted as the
 * lines it wraps to, two at least. Pure.
 *
 * @param string $value
 * @param int    $per_line letters a line holds in the drawer
 * @param int    $max      the most rows, past which the field scrolls
 * @return int
 */
function ws_wtable_grid_text_rows($value, $per_line = 56, $max = 30)
{
    $rows = 0;

    foreach (preg_split('/\r\n|\r|\n/', (string) $value) as $line) {
        $length = function_exists('mb_strlen') ? mb_strlen($line, 'UTF-8') : strlen($line);
        $rows += max(1, (int) ceil($length / max(1, (int) $per_line)));
    }

    return min((int) $max, max(2, $rows));
}

/**
 * The row drawer (#ws-wt-row-form): one row's fields, or a new row's. The
 * form posts as the card under the grid did; Delete stands at the left of
 * an existing row, Save or Add at the right, and the cross or Escape closes
 * it. Pure.
 *
 * @param array $drawer action, title, icon, form (hidden fields and fields,
 *                      HTML), submit (the button's text), delete (HTML, or
 *                      empty on a new row), refused (why the last save was
 *                      refused, said above the fields: the page's notice
 *                      stands behind the drawer)
 * @return string HTML
 */
function ws_wtable_grid_row_drawer($drawer)
{
    $new = ((string) $drawer['delete'] === '');
    $refused = (string) ($drawer['refused'] ?? '');

    return '
    <dialog class="drawer drawer-end ws-wt-drawer" id="ws-wt-row-form" aria-labelledby="ws-wt-row-form-title"' . ($new ? ' data-ws-wt-new="1"' : '') . '>
        <form method="post" action="' . h((string) $drawer['action']) . '" class="d-contents disable_shortcut">
            <div class="drawer-header">
                <span class="pg-icon-tile pg-tone-blue" aria-hidden="true"><i class="bi ' . h((string) $drawer['icon']) . '"></i></span>
                <h5 class="drawer-title flex-grow-1 mb-0" id="ws-wt-row-form-title">' . h((string) $drawer['title']) . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="drawer-body">' . (($refused !== '') ? '<div class="alert theme-danger small mb-3" role="alert">' . h($refused) . '</div>' : '') . $drawer['form'] . '</div>
            <div class="drawer-footer d-flex align-items-center gap-3">'
                . ($new ? '<span class="flex-grow-1"></span>' : '<span class="me-auto">' . $drawer['delete'] . '</span>')
                . '<button type="submit" class="pg-button pg-button-fill pg-button-sm">' . h((string) $drawer['submit']) . '</button>
            </div>
        </form>
    </dialog>';
}

/**
 * The totals lines under the grid ("Sum", "Average", "Smallest",
 * "Largest"): each line's word at the grid's left edge in the meta text
 * style, held in view with the "#" column but not widening it, and a
 * column's figure under it. A line with no figure in any column is not
 * drawn. Pure.
 *
 * @param array $column_ids the grid's columns in order
 * @param array $texts      column id => array(line key => the figure as
 *                          text, '' for none); a column without totals is
 *                          left out
 * @param array $names      line key => its word, in the lines' order
 * @param int   $tail       empty cells after the columns (a writer's "+"
 *                          head and row menu)
 * @return string HTML, '' when no line has a figure
 */
function ws_wtable_grid_totals_foot($column_ids, $texts, $names, $tail = 0)
{
    $lines = '';

    foreach ($names as $key => $label) {
        $cells = '';
        $any = false;

        foreach ($column_ids as $column_id) {
            $text = (string) ($texts[(string) $column_id][$key] ?? '');
            $any = $any || ($text !== '');
            $cells .= ($text !== '') ? '<td class="text-end text-nowrap">' . h($text) . '</td>' : '<td></td>';
        }

        if ($any) {
            $lines .= '<tr><th scope="row" class="ws-wt-total-name"><span>' . h((string) $label) . '</span></th>' . $cells . str_repeat('<td></td>', max(0, (int) $tail)) . '</tr>';
        }
    }

    return ($lines !== '') ? '<tfoot class="ws-wt-totals">' . $lines . '</tfoot>' : '';
}

/**
 * The totals lines of rows (ws_wtable_grid_totals_foot()): the sum, the
 * average, the smallest and the largest of each number, money and formula
 * column. The page and the answer of a cell saved in the grid both draw
 * them here. Pure but for lang() and the site's separators.
 *
 * @param array   $columns   column id => column
 * @param array[] $rows      as read
 * @param bool    $can_write the grid has a writer's two columns more
 * @return string HTML, '' without a row or a column that is totalled
 */
function ws_wtable_grid_totals_html($columns, $rows, $can_write)
{
    if (empty($rows)) {
        return '';
    }

    $names = array('sum' => lang('Sum'), 'avg' => lang('Average'), 'min' => lang('Smallest'), 'max' => lang('Largest'));
    $texts = array();

    foreach (ws_wtable_rows_totals($columns, $rows) as $column_id => $totals) {
        foreach ($names as $key => $label) {
            $texts[(string) $column_id][$key] = ws_wtable_query_total_text($columns[$column_id], ($key === 'avg') ? ws_wtable_average_short($columns[$column_id], $totals[$key]) : $totals[$key]);
        }
    }

    return ws_wtable_grid_totals_foot(array_keys($columns), $texts, $names, $can_write ? 2 : 0);
}

/**
 * The ids of the rows the grid shows, as a cell's save names them
 * ("11,12"): whole numbers above 0, each once, a page of rows at most. Pure.
 *
 * @param mixed $raw
 * @return int[]
 */
function ws_wtable_grid_shown_ids($raw)
{
    $ids = array();

    foreach (is_string($raw) ? explode(',', $raw, 101) : array() as $id) {
        if (ctype_digit($id) && ((int) $id > 0)) {
            $ids[(int) $id] = (int) $id;
        }
    }

    return array_slice(array_values($ids), 0, 100);
}

/**
 * The rows "All rows" and "All matching rows" total once a cell is saved:
 * those the filter keeps, and those the grid still shows, as a row the save
 * took out of the filter stays on the screen until the page is loaded
 * again. Pure.
 *
 * @param array      $columns column id => column
 * @param array[]    $rows    every row of the table, as read
 * @param array|null $query   ws_wtable_query(), null for none
 * @param int[]      $shown   ws_wtable_grid_shown_ids()
 * @return array[]
 */
function ws_wtable_grid_total_rows($columns, $rows, $query, $shown)
{
    if (!$query || empty($query['where'])) {
        return $rows;
    }

    $kept = array_flip($shown) + array_flip(array_column(ws_wtable_rows_where($columns, $rows, $query['where'], $query['join']), 'id'));

    return array_values(array_filter($rows, function ($row) use ($kept) {
        return isset($kept[(int) $row['id']]);
    }));
}

/**
 * The filter of the page a cell was saved on, null for none and for one
 * that does not fit the table, which filters nothing on the page either.
 * Pure but for lang().
 *
 * @param array  $columns     column id => column
 * @param array  $get         the page's query as parameters
 * @param array  $people      user id => brief (name)
 * @param string $date_format DATE_FORMAT
 * @return array|null ws_wtable_query()
 */
function ws_wtable_grid_back_query($columns, $get, $people, $date_format)
{
    $query = ws_wtable_query_from_screen($columns, ws_wtable_query_from_get($get), $people, $date_format);

    return (!empty($query['where']) && (ws_wtable_query_refusal($columns, $query) === '')) ? $query : null;
}

/**
 * The totals lines after a cell is saved in the grid, over the rows the
 * page totals: the rows it shows, read by their ids, or with "All rows"
 * every row its filter keeps, read as the page's load reads them.
 *
 * @param int    $table_id
 * @param array  $columns column id => column
 * @param int[]  $shown   ws_wtable_grid_shown_ids()
 * @param string $back_qs the page's query (ws_wtable_grid_back_qs())
 * @return string HTML
 */
function ws_wtable_grid_saved_totals($table_id, $columns, $shown, $back_qs)
{
    $get = array();
    parse_str(ltrim($back_qs, '&'), $get);

    if (($get['totals'] ?? '') !== 'all') {
        return ws_wtable_grid_totals_html($columns, ws_wtable_rows_by_id($table_id, $columns, $shown), true);
    }

    $names = array();

    foreach (isset($get['q']) ? ws_team_members() : array() as $person) {
        $names[(int) $person['id']] = array('name' => (string) $person['name']);
    }

    $query = ws_wtable_grid_back_query($columns, $get, $names, defined('DATE_FORMAT') ? (string) DATE_FORMAT : '');

    return ws_wtable_grid_totals_html($columns, ws_wtable_grid_total_rows($columns, ws_wtable_rows($table_id, $columns), $query, $shown), true);
}

/**
 * The grid's own rules, printed on the table's screen only: the box that
 * scrolls both ways, the head row and the totals rows held at its edges,
 * the "#" column held at its start (with an edge while the grid is
 * scrolled sideways, data-ws-wt-scrolled), one-line cells in their widths,
 * figures in tabular digits, the column heads as menu buttons and a row's
 * drag handle with the line where it would land.
 *
 * @return string HTML
 */
function ws_wtable_grid_style()
{
    return '<style>
@layer custom {
    .ws-wt-grid {
        overflow: auto;
        max-height: max(20rem, calc(100dvh - 16rem));
        overscroll-behavior-x: contain;
    }
    .ws-wt-grid:last-child {
        border-radius: 0 0 var(--pg-radius-card) var(--pg-radius-card);
    }
    .ws-wt-grid tr > .ws-wt-num {
        width: 1%;
        padding-inline-start: 1.25rem;
        text-align: start;
    }
    .ws-wt-grid tr > :last-child {
        padding-inline-end: 1.25rem;
    }
    .ws-wt-totals > tr > * {
        font-size: var(--pg-text-meta);
        font-weight: var(--pg-weight-regular);
        color: var(--pg-fg-3);
        /* A collapsed border stays behind when the foot is held at the edge
           and the rows show through its place: the line is drawn in the
           cells, and one above them covers the top edge of the foot. */
        border-block: 0;
        box-shadow: inset 0 -1px 0 var(--pg-border-color), 0 -1px 0 var(--pg-border-color);
    }
    .ws-wt-total-name > span {
        position: absolute;
        inset-block: 0 1px;
        inset-inline-start: 0;
        display: flex;
        align-items: center;
        padding-inline: 1.25rem .5rem;
        white-space: nowrap;
        background-color: inherit;
        z-index: 1;
    }
    .ws-wt-grid > .table {
        margin: 0;
    }
    .ws-wt-grid thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        white-space: nowrap;
    }
    .ws-wt-grid tfoot {
        position: sticky;
        bottom: 0;
        z-index: 2;
    }
    .ws-wt-grid tr > :first-child {
        position: sticky;
        inset-inline-start: 0;
        z-index: 1;
        white-space: nowrap;
    }
    .ws-wt-grid thead tr > :first-child {
        z-index: 3;
    }
    .ws-wt-grid[data-ws-wt-scrolled] tr > :first-child::after {
        content: "";
        position: absolute;
        inset-block: 0;
        inset-inline-end: -6px;
        width: 6px;
        border-inline-start: 1px solid var(--pg-border-color);
        background: linear-gradient(to right, color-mix(in srgb, var(--pg-fg-body) 10%, transparent), transparent);
        pointer-events: none;
    }
    [dir="rtl"] .ws-wt-grid[data-ws-wt-scrolled] tr > :first-child::after {
        background: linear-gradient(to left, color-mix(in srgb, var(--pg-fg-body) 10%, transparent), transparent);
    }
    .ws-wt-grid .text-end {
        font-variant-numeric: tabular-nums;
    }
    .ws-wt-cell {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .ws-wt-c-narrow .ws-wt-cell {
        max-width: 9rem;
    }
    .ws-wt-c-medium .ws-wt-cell {
        max-width: 14rem;
    }
    .ws-wt-c-wide .ws-wt-cell {
        min-width: 10rem;
        max-width: 24rem;
    }
    .ws-wt-grid tbody tr[data-ws-wt-open] {
        cursor: pointer;
    }
    .ws-wt-grid .ws-wt-open {
        color: inherit;
        text-decoration: none;
    }
    .ws-wt-grid .ws-wt-open:focus-visible {
        outline: 2px solid var(--pg-link-color);
        outline-offset: 2px;
    }
    .ws-wt-grid td[data-ws-wt-col]:focus-visible {
        outline: 2px solid var(--pg-link-color);
        outline-offset: -2px;
    }
    .ws-wt-grid td[data-ws-wt-edit] {
        cursor: cell;
    }
    .ws-wt-grid td.ws-wt-editing {
        padding-block: 0;
    }
    .ws-wt-grid td.ws-wt-editing .pg-input {
        min-width: 8rem;
    }
    .ws-wt-grid .ws-wt-cell-note {
        max-width: 24rem;
        white-space: normal;
    }
    /* Narrower than its column, a figure still ends at the edge of its cell. */
    .ws-wt-grid td.text-end > .ws-wt-cell,
    .ws-wt-grid td.text-end > .ws-wt-cell-note {
        margin-inline-start: auto;
    }
    .ws-wt-col-button {
        display: inline-flex;
        align-items: center;
        gap: .375rem;
        max-width: 100%;
        padding: 0;
        border: 0;
        background: none;
        color: inherit;
        font: inherit;
        text-align: inherit;
    }
    .ws-wt-col-button:focus-visible {
        outline: 2px solid var(--pg-link-color);
        outline-offset: 2px;
    }
    .ws-wt-col-caret {
        color: var(--pg-fg-3);
    }
    .ws-wt-handle {
        cursor: grab;
        color: var(--pg-fg-3);
        margin-inline-end: .25rem;
    }
    .ws-wt-grid tbody tr.ws-wt-dragging {
        opacity: .5;
    }
    .ws-wt-grid tbody tr.ws-wt-drop-before > * {
        box-shadow: inset 0 2px 0 var(--pg-link-color);
    }
    .ws-wt-grid tbody tr.ws-wt-drop-after > * {
        box-shadow: inset 0 -2px 0 var(--pg-link-color);
    }
}
</style>';
}

/**
 * The grid on paper, printed after ws_wtable_grid_style(): the panel's own
 * print rules (backend.src.css, "A panel screen on paper") do not know its
 * scroll box, so every row and column is let out of it, nothing is held at
 * an edge, a long text goes on in the next line and what is only there to
 * be pressed is left out. Pure.
 *
 * @return string a <style> element
 */
function ws_wtable_grid_paper_style()
{
    return '<style>
.ws-wt-paper {
    display: none;
}
@layer custom {
    @media print {
        .ws-wt-paper {
            display: block !important;
        }
        .ws-wt-grid {
            overflow: visible !important;
            max-height: none !important;
        }
        .ws-wt-grid > .table {
            width: 100% !important;
        }
        /* The room under the card could make an empty last sheet. */
        #ws-wt-rows {
            margin-bottom: 0 !important;
        }
        .ws-shell-main:has(.ws-wt-grid) {
            padding-bottom: 0 !important;
        }
        .ws-wt-grid tr > :first-child,
        .ws-wt-grid thead th,
        .ws-wt-grid tfoot,
        .ws-wt-total-name > span {
            position: static !important;
        }
        .ws-wt-grid tr > :first-child::after {
            content: none !important;
        }
        .ws-wt-total-name > span {
            padding: 0 !important;
        }
        /* Paper has no shadows: the lines of the totals are borders again. */
        .ws-wt-totals > tr > * {
            border-bottom: 1px solid var(--pg-border-color) !important;
            box-shadow: none !important;
        }
        .ws-wt-grid > .table > * > tr > :is(th, td) {
            width: auto !important;
            height: auto !important;
            padding: 3px 4px !important;
            font-size: 11px !important;
            line-height: 1.3 !important;
            vertical-align: top;
        }
        .ws-wt-grid .ws-wt-cell {
            min-width: 0 !important;
            max-width: none !important;
            overflow: visible;
            white-space: normal;
            overflow-wrap: break-word;
        }
        .ws-wt-col-button {
            display: contents !important;
        }
        .ws-wt-col-caret,
        .ws-wt-handle,
        .ws-wt-cell-note,
        .ws-wt-pager,
        .ws-wt-grid:has(.ws-wt-add-head) > .table > * > tr > :nth-last-child(-n+2) {
            display: none !important;
        }
    }
}
</style>';
}

/**
 * What the paper says while the page lists some of the rows alone: how many
 * of how many, and what lists them all. '' when every row is listed. Pure
 * but for lang().
 *
 * @param int $listed the rows on the page
 * @param int $kept   the rows of the view: all, or those the filter keeps
 * @return string HTML, seen on paper only
 */
function ws_wtable_grid_paper_note($listed, $kept)
{
    if ((int) $listed >= (int) $kept) {
        return '';
    }

    return '<p class="ws-wt-paper p-4">' . h(lang(array('string' => 'This print holds {var:1} of {var:2} rows. "List every row" under the table prints them all.',
        'vars' => array((int) $listed, (int) $kept)))) . '</p>';
}

/**
 * The rules of the person and record link pickers
 * (assets/js/workspace_wtable_grid.js), printed with the script on this
 * screen only, in the custom layer with the look's tokens: the dropdown
 * floats under a grid cell, or opens under the row drawer's field. Pure.
 *
 * @return string a <style> element
 */
function ws_wtable_pick_style()
{
    return '<style>
@layer custom {
    .ws-wt-pick {
        display: flex;
        flex-direction: column;
        gap: .5rem;
    }
    .ws-wt-pick.ws-wt-pick-float {
        position: fixed;
        z-index: 1060;
        max-width: 28rem;
        padding: .5rem;
    }
    .ws-wt-pick-chips {
        display: flex;
        flex-wrap: wrap;
        gap: .25rem;
    }
    .ws-wt-pick-chip {
        display: inline-flex;
        align-items: center;
        gap: .25rem;
        max-width: 100%;
        border-radius: var(--pg-radius-chip);
    }
    .ws-wt-pick-chip-name {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .ws-wt-pick-search {
        display: flex;
        align-items: center;
        gap: .5rem;
    }
    .ws-wt-pick-search > input {
        flex: 1 1 auto;
        min-width: 0;
        border: 0;
        outline: 0;
        background: transparent;
        color: inherit;
    }
    .ws-wt-pick-list {
        max-height: 16rem;
        margin: 0;
        padding: 0;
        overflow-y: auto;
        list-style: none;
    }
    .ws-wt-pick-list.is-waiting {
        opacity: .6;
    }
    .ws-wt-pick-row {
        display: flex;
        align-items: center;
        gap: .5rem;
        cursor: pointer;
    }
    .ws-wt-pick-row.ws-wt-pick-chosen {
        font-weight: var(--pg-weight-medium, 500);
    }
    .ws-wt-pick-name {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
    }
    .ws-wt-pick-label,
    .ws-wt-pick-detail {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .ws-wt-pick-detail,
    .ws-wt-pick-id,
    .ws-wt-pick-status,
    .ws-wt-pick-keys {
        font-size: var(--pg-text-meta);
        color: var(--pg-fg-3);
    }
    /* The row the keys stand on is filled: its small texts take that ink. */
    .ws-wt-pick-row.active .ws-wt-pick-detail,
    .ws-wt-pick-row.active .ws-wt-pick-id,
    .ws-wt-pick-row.active .pg-pill {
        color: inherit;
    }
    .ws-wt-pick-id {
        font-variant-numeric: tabular-nums;
    }
    .ws-wt-pick-status:empty {
        display: none;
    }
    .ws-wt-pick-field {
        position: relative;
    }
    .ws-wt-pick-field .ws-wt-pick-results {
        position: absolute;
        inset-inline: 0;
        top: 100%;
        z-index: 5;
        margin-top: .25rem;
        padding: .5rem;
    }
    .ws-wt-pick-field:not(.is-open) .ws-wt-pick-results {
        display: none;
    }
    @media (max-width: 575.98px), (hover: none) {
        .ws-wt-pick-keys {
            display: none;
        }
    }
}
</style>';
}
