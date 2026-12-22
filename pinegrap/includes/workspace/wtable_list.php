<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Data list: the workflow tables a person reaches, on the
 * list table driver and printed whole (browser mode), as
 * workspace_wtables.php draws it without ?id=. The place is named Data; a
 * single one stays a table, and the address, the API names and the MCP
 * tools keep theirs.
 *
 * Here: the list's scopes and their counts, the columns and the cells of a
 * table and of a deleted one, and the segmented controls above the list.
 * The store (wtables.php, wtable_shares.php, wtable_bin.php) still decides
 * what a person reaches; this file only draws what it is given. Loaded by
 * the screen, after includes/fn/list_table.php, which it needs.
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
 * The list's name: its pg_list_state() key, its columns preferences and its
 * place in pg_list_table_printed_lists().
 */
const WS_WTABLE_LIST = 'workspace_wtables';

/**
 * The name of the list of deleted tables. It keeps no sort: the latest
 * deleted leads, as the bin gives them.
 */
const WS_WTABLE_LIST_DELETED = 'workspace_wtables_deleted';

/**
 * The scopes of the list, in the order the segmented control shows them.
 * The tables of channels are a scope of their own once the store has them.
 *
 * @param bool $channels whether the store keeps tables that belong to a
 *                       channel
 * @return array scope => label
 */
function ws_wtable_list_scopes($channels = false)
{
    $scopes = array('all' => lang('All'), 'mine' => lang('Mine'));

    if ($channels) {
        $scopes['channels'] = lang('Channels');
    }

    $scopes['shared'] = lang('Shared with me');

    return $scopes;
}

/**
 * The scope an address asks for; anything else is every table.
 *
 * @param mixed $value    $_GET['scope']
 * @param bool  $channels as ws_wtable_list_scopes() takes it
 * @return string all | mine | channels | shared
 */
function ws_wtable_list_scope($value, $channels = false)
{
    return (is_string($value) && ($value !== 'all') && array_key_exists($value, ws_wtable_list_scopes($channels))) ? $value : 'all';
}

/**
 * The scope a reached table falls in: a channel's (whatever the person may
 * do with it), the person's own, or somebody else's that reaches them
 * through a share.
 *
 * A table is a channel's only when the store found its channel: a
 * channel_id that names no channel any more leaves the table its maker's,
 * so the screen hands over the channels it resolved rather than the column.
 *
 * @param array $table    a ws_wtables_reached() row: id, access
 * @param array $channels table id => the channel the table belongs to, as
 *                        the store resolved it; empty while the store keeps
 *                        no channel tables
 * @return string channels | mine | shared
 */
function ws_wtable_list_scope_of($table, array $channels = array())
{
    if (isset($channels[(int) ($table['id'] ?? 0)])) {
        return 'channels';
    }

    return ((string) ($table['access'] ?? '') === 'owner') ? 'mine' : 'shared';
}

/**
 * How many tables each scope holds.
 *
 * @param array $tables   ws_wtables_reached($viewer, 'all')
 * @param array $channels as ws_wtable_list_scope_of() takes it
 * @return array all, mine, channels, shared => count
 */
function ws_wtable_list_counts(array $tables, array $channels = array())
{
    $counts = array('all' => count($tables), 'mine' => 0, 'channels' => 0, 'shared' => 0);

    foreach ($tables as $table) {
        $counts[ws_wtable_list_scope_of($table, $channels)]++;
    }

    return $counts;
}

/**
 * The tables of one scope, in the order they were given.
 *
 * @param array  $tables   ws_wtables_reached($viewer, 'all')
 * @param string $scope    ws_wtable_list_scope()
 * @param array  $channels as ws_wtable_list_scope_of() takes it
 * @return array
 */
function ws_wtable_list_pick(array $tables, $scope, array $channels = array())
{
    if ($scope === 'all') {
        return array_values($tables);
    }

    return array_values(array_filter($tables, function ($table) use ($scope, $channels) {
        return ws_wtable_list_scope_of($table, $channels) === $scope;
    }));
}

/**
 * How many columns each table has, in one query.
 *
 * @param array $table_ids
 * @return array table id => count, 0 for a table without columns
 */
function ws_wtable_list_column_counts(array $table_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $table_ids), function ($id) {
        return $id > 0;
    })));
    $counts = array_fill_keys($ids, 0);

    if (empty($ids) || !ws_wtables_ready()) {
        return $counts;
    }

    foreach ((array) db_items("SELECT table_id, COUNT(*) AS column_count FROM ws_wtable_columns
        WHERE table_id IN ('" . implode("','", $ids) . "') GROUP BY table_id") as $row) {
        $counts[(int) $row['table_id']] = (int) $row['column_count'];
    }

    return $counts;
}

/**
 * The line under the screen's name: how many tables the person reaches.
 *
 * @param int $count
 * @return string plain text
 */
function ws_wtable_list_count_text($count)
{
    $count = (int) $count;

    return ($count === 1) ? lang('1 table') : lang(array('string' => '{var:1} tables', 'vars' => $count));
}

/**
 * A segmented control whose segments are addresses (look A's .pg-seg): the
 * chosen one is the current page, a count sits beside a label that has one.
 * Segments with an icon make the control .pg-seg-icons: below 576 px only
 * the chosen one shows its label, the others their icon, the label kept
 * for screen readers and as the tooltip.
 *
 * @param string $label the control's accessible name
 * @param array  $items list of array('label', 'url', 'current' (bool),
 *                      'count' (left out for a segment without one),
 *                      'icon' (a Bootstrap icon name, optional))
 * @param string $class extra classes on the control
 * @return string
 */
function ws_wtable_list_segments($label, array $items, $class = '')
{
    $html = '';
    $icons = false;

    foreach ($items as $item) {
        $current = !empty($item['current']);
        $text = h((string) $item['label'])
            . (isset($item['count']) ? ' <span class="pg-seg-count">' . (int) $item['count'] . '</span>' : '');

        if (!empty($item['icon'])) {
            $icons = true;
            $text = '<i class="bi ' . h((string) $item['icon']) . '" aria-hidden="true"></i><span class="pg-seg-label">' . $text . '</span>';
        }

        $html .= '<a class="pg-seg-item' . ($current ? ' is-active' : '') . '" href="' . h((string) $item['url']) . '"'
            . (!empty($item['icon']) ? ' title="' . h((string) $item['label']) . '"' : '')
            . ($current ? ' aria-current="page"' : '') . '>' . $text . '</a>';
    }

    return '<span class="pg-seg' . ($icons ? ' pg-seg-icons' : '') . (((string) $class !== '') ? ' ' . h((string) $class) : '') . '" role="group" aria-label="' . h((string) $label) . '">' . $html . '</span>';
}

/**
 * The Data list's bar, one line in the rounder look (.pg-round): New table,
 * Import from file, the scopes with their counts (a segmented control, and
 * one select the stylesheet shows when the bar is narrow); the grow slot;
 * the list's search and Deleted tables as an icon button at the end. The
 * scopes stay addresses, so a choice is a page as before.
 *
 * Under 576 px (board L1): the round filled "new", the search taking the
 * free width, the select, and "⋯" holding Import from file and Deleted
 * tables. An empty list's bar has no New table: the empty screen's own
 * button is the one "new" on the screen.
 *
 * @param string     $list    the printed list's name, which its search names
 * @param array      $scopes  the scopes as ws_wtable_list_segments() takes them
 * @param array|null $deleted null while the bin is not installed, else
 *                            array('url', 'current' (bool), 'count' (int))
 * @param bool       $empty   whether the list shows the empty screen
 * @return string
 */
function ws_wtable_list_bar($list, array $scopes, $deleted, $empty = false)
{
    $options = '';
    $chosen = false;

    foreach ($scopes as $item) {
        $current = !empty($item['current']);
        $chosen = $chosen || $current;
        $options .= '<option value="' . h((string) $item['url']) . '"' . ($current ? ' selected' : '') . '>'
            . h((string) $item['label'] . (isset($item['count']) ? ' (' . (int) $item['count'] . ')' : '')) . '</option>';
    }

    // The deleted tables are no scope: the select names them while they show.
    if ($deleted !== null && !empty($deleted['current']) && !$chosen) {
        $options .= '<option value="' . h((string) $deleted['url']) . '" selected>' . h(lang('Deleted tables')) . '</option>';
    }

    $views = '<div class="ws-bar-views">' . ws_wtable_list_segments(lang('Show'), $scopes, 'ws-bar-views-seg')
        . '<select class="pg-input pg-input-sm ws-bar-views-select" data-ws-bar-go aria-label="' . h(lang('Show')) . '">' . $options . '</select></div>';

    $search = '<label class="pg-input pg-input-sm ws-bar-search"><i class="bi bi-search" aria-hidden="true"></i>'
        . '<input type="search" data-pg-list-search="' . h((string) $list) . '" placeholder="' . h(lang('Search')) . '" aria-label="' . h(lang('Search')) . '"></label>';

    $import = ' data-bs-toggle="dialog" data-bs-target="#ws_wt_import_new"';
    $more = array(array('label' => lang('Import from file'), 'icon' => 'bi-upload', 'attrs' => $import));
    $bin = '';

    if ($deleted !== null) {
        $count = (int) ($deleted['count'] ?? 0);
        $name = $count ? lang(array('string' => 'Deleted tables ({var:1})', 'vars' => $count)) : lang('Deleted tables');
        $current = !empty($deleted['current']);
        $bin = '<a class="pg-icon-button ws-bar-icon d-none sm:d-inline-grid' . ($current ? ' is-active' : '') . '" href="' . h((string) $deleted['url']) . '" title="' . h($name) . '" aria-label="' . h($name) . '"'
            . ($current ? ' aria-current="page"' : '') . '><i class="bi bi-trash3" aria-hidden="true"></i></a>';
        $more[] = array('label' => $name, 'icon' => 'bi-trash3', 'url' => (string) $deleted['url'], 'current' => $current);
    }

    $new = $empty ? '' : '<button type="button" class="pg-button pg-button-fill d-none sm:d-inline-flex" data-bs-toggle="dialog" data-bs-target="#ws_wt_new"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('New table')) . '</button>'
        . ws_bar_new_html(lang('New table'), ' data-bs-toggle="dialog" data-bs-target="#ws_wt_new"');

    return '<div class="ws-bar-frame pg-round"><nav class="pg-toolbar ws-bar ws-bar-list" aria-label="' . h(lang('Button Bar')) . '">'
        . $new
        . '<button type="button" class="pg-button pg-button-quiet d-none sm:d-inline-flex"' . $import . '><i class="bi bi-upload" aria-hidden="true"></i>' . h(lang('Import from file')) . '</button>'
        . $views
        . '<div class="pg-toolbar-grow"></div>'
        . $search . $bin
        . ws_more_menu_html($more, 'sm:d-none')
        . '</nav></div>';
}

/**
 * The columns of the list, as pg_list_table_printed() takes them. The name
 * leads (it opens the table); the row's buttons do not sort. Canvases are
 * the Workspace's, so with it switched off the list has no Canvases column.
 *
 * @param bool $with_canvases ws_enabled()
 * @return array key => spec
 */
function ws_wtable_list_columns($with_canvases = true)
{
    $columns = array(
        'name'    => array('heading' => lang('Name'), 'kind' => 'link'),
        'rows'    => array('heading' => lang('Rows'), 'kind' => 'number'),
        'columns' => array('heading' => lang('Columns'), 'kind' => 'number'),
        'canvases' => array('heading' => lang('Canvases')),
        'place'   => array('heading' => lang('Where')),
        'updated' => array('heading' => lang('Updated'), 'kind' => 'date'),
        'actions' => array('heading' => lang('Action'), 'kind' => 'actions'),
    );

    if (!$with_canvases) {
        unset($columns['canvases']);
    }

    return $columns;
}

/**
 * The name cell of a table or a deleted one: its tile, its name and, in
 * the second text, its description.
 *
 * @param array  $table name, description
 * @param string $url   the address the name opens, '' for a name that
 *                      opens nothing (a deleted table)
 * @return string
 */
function ws_wtable_list_name_html($table, $url, $meta = '')
{
    $name = h((string) ($table['name'] ?? ''));
    $description = trim((string) ($table['description'] ?? ''));

    // Inline parts, so a long description ends in the cell's ellipsis; one
    // wrapper, so a phone's card (a flex cell under its label) keeps them
    // together as one value that wraps. Under 576 px the Data list's card
    // puts the description under the name (two lines at most) and shows
    // the muted meta line the wide list leaves to its columns.
    return '<span class="ws-wt-name">'
        . '<span class="pg-icon-tile d-inline-grid align-middle me-3 ' . (($url !== '') ? 'pg-tone-teal' : 'pg-tone-gray') . '" aria-hidden="true"><span class="bi bi-table"></span></span>'
        . (($url !== '') ? '<a href="' . h($url) . '" data-pg-open>' . $name . '</a>' : '<span>' . $name . '</span>')
        . (($description !== '') ? ' <span class="pg-text-2 fg-secondary ws-wt-description"><span class="ws-wt-dot">· </span>' . h($description) . '</span>' : '')
        . (((string) $meta !== '') ? '<span class="pg-text-meta ws-wt-card-meta">' . h((string) $meta) . '</span>' : '')
        . '</span>';
}

/**
 * The muted line of a table's card on a phone: its rows, its columns and
 * where it belongs ("2 rows · 8 columns · Mine").
 *
 * @param int    $rows    the table's row count
 * @param int    $columns its column count
 * @param string $where   where it belongs, plain text: "Mine", its channel's
 *                        name or its owner's
 * @return string plain text
 */
function ws_wtable_list_card_meta($rows, $columns, $where)
{
    $rows = (int) $rows;
    $columns = (int) $columns;
    $parts = array(
        ($rows === 1) ? lang('1 row') : lang(array('string' => '{var:1} rows', 'vars' => $rows)),
        ($columns === 1) ? lang('1 column') : lang(array('string' => '{var:1} columns', 'vars' => $columns)),
    );

    if ((string) $where !== '') {
        $parts[] = (string) $where;
    }

    return implode(' · ', $parts);
}

/**
 * Where a table belongs, as the phone card's meta line names it: its
 * channel, "Mine", or its owner.
 *
 * @param array      $table   access (owner | edit | view)
 * @param array|null $owner   the owner's brief (ws_people()) or null
 * @param array|null $channel the channel it belongs to (name) or null
 * @return string plain text
 */
function ws_wtable_list_where_text($table, $owner, $channel = null)
{
    if (is_array($channel)) {
        return '#' . (string) ($channel['name'] ?? '');
    }

    if ((string) ($table['access'] ?? '') === 'owner') {
        return lang('Mine');
    }

    return is_array($owner) ? (string) $owner['name'] : lang('Former member');
}

/**
 * Where a table belongs, for the person looking: its channel, their own,
 * or its owner with what the share lets them do.
 *
 * @param array      $table   access (owner | edit | view)
 * @param array|null $owner   the owner's brief (ws_people()), null when
 *                            it is not known
 * @param array|null $channel the channel the table belongs to (name, kind),
 *                            null for a person's table
 * @return string
 */
function ws_wtable_list_place_html($table, $owner, $channel = null)
{
    if (is_array($channel)) {
        return '<span class="d-inline-flex align-items-center gap-2 pg-text-2">'
            . '<i class="bi ' . (((string) ($channel['kind'] ?? '') === 'private') ? 'bi-lock' : 'bi-hash') . ' fg-secondary" aria-hidden="true"></i>'
            . '<span>' . h((string) ($channel['name'] ?? '')) . '</span></span>';
    }

    $access = (string) ($table['access'] ?? '');
    $levels = array('edit' => lang('Can edit'), 'view' => lang('Can view'));

    // The name stands beside the picture, so the picture itself says nothing.
    $picture = is_array($owner) ? pg_avatar_markup(array('name' => '', 'presence' => '') + $owner, 'xs') : '';
    $text = ($access === 'owner')
        ? h(lang('Mine'))
        : h(is_array($owner) ? (string) $owner['name'] : lang('Former member')) . (isset($levels[$access]) ? ' · ' . h($levels[$access]) : '');

    return '<span class="d-inline-flex align-items-center gap-2 pg-text-2">' . $picture . '<span>' . $text . '</span></span>';
}

/**
 * The cells of one table the person reaches.
 *
 * @param array $table a ws_wtables_reached() row: id, name, description,
 *                     row_count, updated_at, access
 * @param array $facts url (the screen's address), columns (the table's
 *                     column count), owner (the owner's brief or null),
 *                     channel (the channel it belongs to, or null), confirm
 *                     (the question a delete asks, for the owner), canvases
 *                     (ws_canvas_uses() of this table)
 * @return array key => pg_list_cell()
 */
function ws_wtable_list_cells(array $table, array $facts)
{
    $id = (int) $table['id'];
    $url = (string) ($facts['url'] ?? '') . '?id=' . $id;
    $rows = (int) $table['row_count'];
    $columns = (int) ($facts['columns'] ?? 0);

    $download = $url . '&download=xlsx';
    $actions = '<a class="pg-icon-button pg-icon-button-sm" href="' . h($download) . '" download'
        . ' title="' . h(lang('Download as Excel')) . '" aria-label="' . h(lang('Download as Excel')) . '"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i></a>';
    // The phone card's "⋯" (board L2 line 2) holds the same actions and the
    // driver's Details, which the card no longer draws as a line.
    $menu = array(
        array('label' => lang('Download as Excel'), 'icon' => 'bi-file-earmark-spreadsheet', 'url' => $download, 'attrs' => ' download'),
        array('label' => lang('Details'), 'icon' => 'bi-layout-sidebar-reverse', 'attrs' => ' data-ws-wt-details'),
    );

    // Only the owner deletes a table; the store checks it again.
    if (ws_wtable_may((string) $table['access'], 'manage')) {
        $delete = ' data-action="table_delete" data-table="' . $id . '" data-confirm="' . h((string) ($facts['confirm'] ?? '')) . '"';
        $actions .= '<button type="button" class="pg-icon-button pg-icon-button-sm ws-wt-action"' . $delete
            . ' title="' . h(lang('Delete table')) . '" aria-label="' . h(lang('Delete table')) . '"><i class="bi bi-trash" aria-hidden="true"></i></button>';
        $menu[] = array('label' => lang('Delete table'), 'icon' => 'bi-trash', 'class' => 'ws-wt-action', 'attrs' => $delete, 'danger' => true);
    }

    $actions = '<span class="ws-wt-row-tools">' . $actions . '</span>' . ws_more_menu_html($menu, 'ws-wt-card-menu', '', true);
    $meta = ws_wtable_list_card_meta($rows, $columns, ws_wtable_list_where_text($table, $facts['owner'] ?? null, $facts['channel'] ?? null));

    return array(
        'name'    => pg_list_cell(ws_wtable_list_name_html($table, $url, $meta), 'align-middle', array('data-pg-sort-value' => (string) $table['name'])),
        'rows'    => pg_list_cell_export(pg_list_cell((string) $rows, 'align-middle pg-tabular', array('data-pg-sort-value' => $rows)), 'number', (int) $rows),
        'columns' => pg_list_cell_export(pg_list_cell((string) $columns, 'align-middle pg-tabular', array('data-pg-sort-value' => $columns)), 'number', (int) $columns),
        // The canvases whose live page uses the table (canvas_tables.php),
        // sorted by how many.
        'canvases' => pg_list_cell(ws_canvas_uses_html((array) ($facts['canvases'] ?? array())), 'align-middle',
            array('data-pg-sort-value' => count((array) ($facts['canvases'] ?? array())))),
        'place'   => pg_list_cell(ws_wtable_list_place_html($table, $facts['owner'] ?? null, $facts['channel'] ?? null)),
        'updated' => pg_list_table_when_cell((int) $table['updated_at']),
        'actions' => pg_list_cell($actions),
    );
}

/**
 * The rows of the list, as pg_list_table_printed() takes them.
 *
 * @param array $tables the tables of the chosen scope
 * @param array $facts  url, counts (table id => column count), people
 *                      (user id => brief, the owners), channels (table id
 *                      => the channel a table belongs to), confirms (table
 *                      id => the delete question), canvases (ws_canvas_uses())
 * @return array list of array('id', 'cells')
 */
function ws_wtable_list_rows(array $tables, array $facts)
{
    $rows = array();

    foreach ($tables as $table) {
        $id = (int) $table['id'];

        $rows[] = array('id' => $id, 'cells' => ws_wtable_list_cells($table, array(
            'url'     => (string) ($facts['url'] ?? ''),
            'columns' => (int) ($facts['counts'][$id] ?? 0),
            'owner'   => $facts['people'][(int) $table['user_id']] ?? null,
            'channel' => $facts['channels'][$id] ?? null,
            'confirm' => (string) ($facts['confirms'][$id] ?? ''),
            'canvases' => $facts['canvases'][$id] ?? array(),
        )));
    }

    return $rows;
}

/**
 * The columns of the deleted tables' list.
 *
 * @return array key => spec
 */
function ws_wtable_list_deleted_columns()
{
    return array(
        'name'    => array('heading' => lang('Name')),
        'rows'    => array('heading' => lang('Rows'), 'kind' => 'number'),
        'deleted' => array('heading' => lang('Deleted'), 'kind' => 'date'),
        'expires' => array('heading' => lang('Deleted for good on'), 'kind' => 'date'),
        'actions' => array('heading' => lang('Action'), 'kind' => 'actions'),
    );
}

/**
 * The cells of one deleted table of the person's own: it opens nothing and
 * is restored whole.
 *
 * @param array $table a ws_wtables_binned() row: id, name, description,
 *                     row_count, deleted_at, expires_at
 * @return array key => pg_list_cell()
 */
function ws_wtable_list_deleted_cells(array $table)
{
    $rows = (int) $table['row_count'];
    $expires = (int) $table['expires_at'];

    $restore = '<button type="button" class="pg-button pg-button-quiet pg-button-sm ws-wt-action" data-action="table_restore" data-table="' . (int) $table['id'] . '">'
        . '<i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . h(lang('Restore')) . '</button>';

    return array(
        'name'    => pg_list_cell(ws_wtable_list_name_html($table, ''), 'align-middle', array('data-pg-sort-value' => (string) $table['name'])),
        'rows'    => pg_list_cell_export(pg_list_cell((string) $rows, 'align-middle pg-tabular', array('data-pg-sort-value' => $rows)), 'number', (int) $rows),
        'deleted' => pg_list_table_when_cell((int) $table['deleted_at']),
        'expires' => pg_list_cell_export(pg_list_cell(h(pg_short_time_text($expires, 'date')), 'align-middle pg-tabular', array('data-pg-sort-value' => $expires)), 'date', pg_list_export_time($expires)),
        'actions' => pg_list_cell($restore),
    );
}

/**
 * The most tables one bulk Delete takes.
 */
const WS_WTABLE_LIST_BULK_MAX = 200;

/**
 * The table ids a bulk Delete posted: positive whole numbers, each once,
 * in the order sent, no more than $max. Pure.
 *
 * @param mixed $input the posted wt_tables[] value
 * @param int   $max
 * @return array list of ints
 */
function ws_wtable_list_bulk_ids($input, $max = WS_WTABLE_LIST_BULK_MAX)
{
    if (!is_array($input)) {
        return array();
    }

    $ids = array();

    foreach ($input as $value) {
        if ((is_int($value) || (is_string($value) && ctype_digit($value))) && ((int) $value > 0)) {
            $ids[(int) $value] = (int) $value;
        }
    }

    return array_slice(array_values($ids), 0, max(0, (int) $max));
}

/**
 * The bulk Delete of the selection bar: the single delete done for each
 * chosen table, which checks the person's right on that table. A table the
 * person reads but may not delete is left and named; one out of their
 * reach (or gone) is only counted, so its name never shows.
 *
 * @param array         $viewer
 * @param array         $ids    ws_wtable_list_bulk_ids()
 * @param callable|null $load   id => table or null (ws_wtable())
 * @param callable|null $delete (viewer, table) => result (ws_wtable_delete())
 * @return array deleted (the deleted tables), left (names), unreached (count)
 */
function ws_wtable_list_bulk_delete($viewer, array $ids, $load = null, $delete = null)
{
    $load = $load ?: 'ws_wtable';
    $delete = $delete ?: 'ws_wtable_delete';
    $result = array('deleted' => array(), 'left' => array(), 'unreached' => 0);

    foreach ($ids as $id) {
        $table = call_user_func($load, (int) $id);
        $outcome = call_user_func($delete, $viewer, $table);

        if (!empty($outcome['ok'])) {
            $result['deleted'][] = $table;
        } elseif ($table && (($outcome['error'] ?? '') === 'forbidden')) {
            $result['left'][] = (string) $table['name'];
        } else {
            $result['unreached']++;
        }
    }

    return $result;
}

/**
 * What the screen says after a bulk Delete: a notice counting the deleted
 * tables and naming each one left, or an error when none was deleted.
 * Pure but for lang().
 *
 * @param int   $deleted   how many were deleted
 * @param array $left      the names of the tables left
 * @param int   $unreached the chosen tables out of reach
 * @param int   $bin_days  the bin's days, 0 when a delete is for good
 * @return array notice, error (one of them '')
 */
function ws_wtable_list_bulk_delete_texts($deleted, array $left, $unreached, $bin_days)
{
    $deleted = (int) $deleted;
    $parts = array();

    if ($deleted > 0) {
        if ((int) $bin_days > 0) {
            $parts[] = ($deleted === 1)
                ? lang('1 table was deleted. It is in Deleted tables, where you can restore it.')
                : lang(array('string' => '{var:1} tables were deleted. They are in Deleted tables, where you can restore them.', 'vars' => $deleted));
        } else {
            $parts[] = ($deleted === 1)
                ? lang('1 table was deleted.')
                : lang(array('string' => '{var:1} tables were deleted.', 'vars' => $deleted));
        }
    }

    if ($left) {
        $parts[] = lang(array('string' => 'Left, as only a table\'s owner deletes it: {var:1}.', 'vars' => implode(', ', $left)));
    }

    if ((int) $unreached > 0) {
        $parts[] = ((int) $unreached === 1)
            ? lang('1 chosen table could not be found.')
            : lang(array('string' => '{var:1} chosen tables could not be found.', 'vars' => (int) $unreached));
    }

    if (!$parts) {
        $parts[] = lang('No table was chosen.');
    }

    $text = implode(' ', $parts);

    return ($deleted > 0) ? array('notice' => $text, 'error' => '') : array('notice' => '', 'error' => $text);
}
