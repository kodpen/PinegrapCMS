<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the tables bound to a canvas (ws_canvas_tables, 2026.11.0
 * step 11.0.190). A canvas is the message that carries a live page; it
 * names the workflow tables its page may read, or read and write, and the
 * page's bridge (page_bridge.php) answers for those tables and no other,
 * with the rights of the person looking.
 *
 * Who binds: a person who may write in the canvas's channel and may write
 * the table (ws_wtable_may(…, 'write'), for a read binding too, so nobody
 * binds a table they could only look at to a page others run).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most tables one canvas binds.
define('WS_CANVAS_MAX_TABLES', 20);

/**
 * Has the step that brings the bindings run?
 *
 * @return bool
 */
function ws_canvas_tables_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_canvas_tables', 'bound_by_kind') && function_exists('ws_wtables_ready') && ws_wtables_ready();
    }

    return $ready;
}

/**
 * The kinds of binding.
 *
 * @return string[]
 */
function ws_canvas_table_accesses()
{
    return array('read', 'write');
}

/**
 * Why a binding may not be written, '' when it may. Pure.
 *
 * @param array $facts access (read|write), count (bindings the canvas has),
 *                     bound (the table is bound already), may_post,
 *                     table_write (may the person write the table), table
 *                     (the table is there and reached)
 * @return string '' or access_invalid, forbidden, not_found, too_many
 */
function ws_canvas_table_bind_refusal($facts)
{
    if (!in_array((string) ($facts['access'] ?? ''), ws_canvas_table_accesses(), true)) {
        return 'access_invalid';
    }

    if (empty($facts['table'])) {
        return 'not_found';
    }

    if (empty($facts['may_post']) || empty($facts['table_write'])) {
        return 'forbidden';
    }

    if (empty($facts['bound']) && ((int) ($facts['count'] ?? 0) >= WS_CANVAS_MAX_TABLES)) {
        return 'too_many';
    }

    return '';
}

/**
 * The words of a refusal.
 *
 * @param string $code ws_canvas_table_bind_refusal()
 * @return string
 */
function ws_canvas_table_refusal_text($code)
{
    $texts = array(
        'access_invalid' => lang('Choose read, or read and write.'),
        'not_found'      => lang('That table could not be found.'),
        'forbidden'      => lang('Only someone who may write in this channel and change the table may bind it to the page.'),
        'too_many'       => sprintf(lang('A canvas uses at most %d tables.'), WS_CANVAS_MAX_TABLES),
        'not_page'       => lang('That message could not be found.'),
    );

    return $texts[$code] ?? $code;
}

/**
 * The bindings of a canvas, oldest first.
 *
 * @param int $message_id
 * @return array[] table_id, access, bound_by_kind, bound_by_id, created_at
 */
function ws_canvas_tables($message_id)
{
    return ws_canvas_tables_map(array($message_id))[(int) $message_id] ?? array();
}

/**
 * The bindings of several canvases, in one query.
 *
 * @param int[] $message_ids
 * @return array message id => rows as ws_canvas_tables() gives them; a
 *               canvas with none is left out
 */
function ws_canvas_tables_map($message_ids)
{
    $ids = array_unique(array_filter(array_map('intval', (array) $message_ids), function ($id) {
        return $id > 0;
    }));
    $map = array();

    if (!$ids || !ws_canvas_tables_ready()) {
        return $map;
    }

    foreach ((array) db_items("SELECT message_id, table_id, access, bound_by_kind, bound_by_id, created_at FROM ws_canvas_tables
        WHERE message_id IN (" . implode(',', $ids) . ") ORDER BY id") as $row) {
        $map[(int) $row['message_id']][] = array(
            'table_id'      => (int) $row['table_id'],
            'access'        => $row['access'],
            'bound_by_kind' => $row['bound_by_kind'],
            'bound_by_id'   => (int) $row['bound_by_id'],
            'created_at'    => (int) $row['created_at'],
        );
    }

    return $map;
}

/**
 * One binding, or null when the canvas does not bind the table.
 *
 * @param int $message_id
 * @param int $table_id
 * @return array|null
 */
function ws_canvas_table_binding($message_id, $table_id)
{
    foreach (ws_canvas_tables($message_id) as $row) {
        if ($row['table_id'] === (int) $table_id) {
            return $row;
        }
    }

    return null;
}

/**
 * Is the message a canvas with a live page the person reads, and may they
 * write in its channel?
 *
 * @param array      $viewer
 * @param array|null $message
 * @return array|null read (bool), may_post (bool); null when it is no page
 *                    the person reads
 */
function ws_canvas_page_reach($viewer, $message)
{
    if (!is_array($message) || ((int) ($message['deleted_at'] ?? 0) > 0) || empty($viewer['member'])) {
        return null;
    }

    $channel = ws_channel($message['channel_id']);

    // The page part: the message's own file, or a page added beside its
    // drawing (canvas_parts.php).
    if (!$channel || !ws_can_read_channel($viewer, $channel) || (ws_canvas_part_file($message, 'page') <= 0)) {
        return null;
    }

    return array('read' => true, 'may_post' => (bool) ws_can_post_channel($viewer, $channel));
}

/**
 * Why this person may not bind this table to this canvas, '' when they
 * may. The panel's action and the API route both ask it, the API before
 * its dry run stops.
 *
 * @param array      $viewer
 * @param array|null $message
 * @param int        $table_id
 * @param string     $access read | write
 * @return string '' or not_page, access_invalid, not_found, forbidden, too_many
 */
function ws_canvas_table_bind_check($viewer, $message, $table_id, $access)
{
    $reach = ws_canvas_tables_ready() ? ws_canvas_page_reach($viewer, $message) : null;

    if (!$reach) {
        return 'not_page';
    }

    $table = ws_wtable_for($viewer, (int) $table_id, 'view');

    return ws_canvas_table_bind_refusal(array(
        'access'      => (string) $access,
        'table'       => (bool) $table,
        'may_post'    => $reach['may_post'],
        'table_write' => $table && ws_wtable_may($table['access'], 'write'),
        'bound'       => (bool) ws_canvas_table_binding((int) $message['id'], (int) $table_id),
        'count'       => count(ws_canvas_tables((int) $message['id'])),
    ));
}

/**
 * Binds a table to a canvas, or changes the access of a binding.
 *
 * @param array      $viewer
 * @param array|null $message
 * @param int        $table_id
 * @param string     $access read | write
 * @param array|null $by     kind (app|user) and id of the binder; the
 *                           person themselves when null (the panel)
 * @return array ok, error (code), text
 */
function ws_canvas_table_bind($viewer, $message, $table_id, $access, $by = null)
{
    $code = ws_canvas_table_bind_check($viewer, $message, $table_id, $access);

    if ($code !== '') {
        return array('ok' => false, 'error' => $code, 'text' => ws_canvas_table_refusal_text($code));
    }

    $bound = ws_canvas_table_binding((int) $message['id'], (int) $table_id);
    $kind = (is_array($by) && ((string) ($by['kind'] ?? '') === 'app')) ? 'app' : 'user';
    $by_id = ($kind === 'app') ? (int) ($by['id'] ?? 0) : (int) $viewer['id'];

    if ($bound) {
        db("UPDATE ws_canvas_tables SET access = '" . escape($access) . "', bound_by_kind = '" . escape($kind) . "', bound_by_id = '" . $by_id . "'
            WHERE message_id = '" . (int) $message['id'] . "' AND table_id = '" . (int) $table_id . "'");
    } else {
        // INSERT IGNORE: two presses at once write one row (the unique key).
        db("INSERT IGNORE INTO ws_canvas_tables (message_id, table_id, access, bound_by_kind, bound_by_id, created_at)
            VALUES ('" . (int) $message['id'] . "', '" . (int) $table_id . "', '" . escape($access) . "', '" . escape($kind) . "', '" . $by_id . "', UNIX_TIMESTAMP())");
    }

    // An application's binding shows in the channel as a line with Undo
    // (canvas_binding_lines.php); binding again with the same access is
    // no change and writes none.
    if (($kind === 'app') && ($by_id > 0) && (!$bound || ((string) $bound['access'] !== (string) $access))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_binding_lines.php');

        ws_canvas_binding_line_post($message, (int) $table_id, (string) $access, $bound ? (string) $bound['access'] : '', $by_id);
    }

    return array('ok' => true, 'error' => '', 'text' => '');
}

/**
 * Takes a table off a canvas. Whoever may bind it may take it off; a table
 * the person no longer reaches may be taken off by anyone who may write in
 * the channel, so a binding never outlives the reach of everybody.
 *
 * @param array      $viewer
 * @param array|null $message
 * @param int        $table_id
 * @return string '' or not_page, forbidden
 */
function ws_canvas_table_unbind_check($viewer, $message, $table_id)
{
    $reach = ws_canvas_tables_ready() ? ws_canvas_page_reach($viewer, $message) : null;

    if (!$reach) {
        return 'not_page';
    }

    $table = ws_wtable_for($viewer, (int) $table_id, 'view');

    if (!$reach['may_post'] || ($table && !ws_wtable_may($table['access'], 'write'))) {
        return 'forbidden';
    }

    return '';
}

/**
 * Takes a table off a canvas; the check above says who may.
 *
 * @param array      $viewer
 * @param array|null $message
 * @param int        $table_id
 * @return array ok, error, text
 */
function ws_canvas_table_unbind($viewer, $message, $table_id)
{
    $code = ws_canvas_table_unbind_check($viewer, $message, $table_id);

    if ($code !== '') {
        return array('ok' => false, 'error' => $code, 'text' => ws_canvas_table_refusal_text($code));
    }

    db("DELETE FROM ws_canvas_tables WHERE message_id = '" . (int) $message['id'] . "' AND table_id = '" . (int) $table_id . "'");

    return array('ok' => true, 'error' => '', 'text' => '');
}

/**
 * Removes every binding of a table (its final delete).
 *
 * @param int $table_id
 */
function ws_canvas_tables_forget_table($table_id)
{
    if (ws_canvas_tables_ready() && ((int) $table_id > 0)) {
        db("DELETE FROM ws_canvas_tables WHERE table_id = '" . (int) $table_id . "'");
    }
}

/**
 * The card's line of tables for the person looking: each bound table with
 * its name when they reach it (a table they do not reach shows nameless,
 * so the line still says how many the page uses), and whether they may
 * bind more.
 *
 * @param array $viewer
 * @param array $message
 * @param bool  $may_post
 * @param array|null $read what a page of messages read for its cards
 *                         (ws_canvas_cards_read()): rows alone, no right.
 *                         A table missing from it is one not reached.
 * @return array tables [{id, name, access, reached}], can_bind
 */
function ws_canvas_tables_card($viewer, $message, $may_post, $read = null)
{
    $out = array();
    $id = (int) $message['id'];

    foreach (is_array($read) ? ($read['bindings'][$id] ?? array()) : ws_canvas_tables($id) as $row) {
        // Whether this person reaches the table is asked for every card.
        $table = is_array($read)
            ? ws_wtable_given($viewer, $read['tables'][$row['table_id']] ?? null, $read['shares'][$row['table_id']] ?? array(), 'view')
            : ws_wtable_for($viewer, $row['table_id'], 'view');
        $out[] = array(
            'id'      => $row['table_id'],
            'name'    => $table ? (string) $table['name'] : '',
            'access'  => (string) $row['access'],
            'reached' => (bool) $table,
        );
    }

    return array('tables' => $out, 'can_bind' => ws_canvas_tables_ready() && (bool) $may_post);
}

/**
 * The tables the person may bind: those they may write, with the access a
 * binding of each has now ('' for none).
 *
 * @param array $viewer
 * @param array $message
 * @return array[] id, name, bound
 */
function ws_canvas_tables_choices($viewer, $message)
{
    $bound = array();

    foreach (ws_canvas_tables((int) $message['id']) as $row) {
        $bound[$row['table_id']] = (string) $row['access'];
    }

    $out = array();

    foreach (ws_wtables_reached($viewer) as $table) {
        if (ws_wtable_may((string) $table['access'], 'write')) {
            $out[] = array('id' => (int) $table['id'], 'name' => (string) $table['name'], 'bound' => $bound[(int) $table['id']] ?? '');
        }
    }

    return $out;
}

/**
 * The canvases that bind each of these tables, by table: their message ids,
 * oldest binding first. One read for the whole list.
 *
 * @param int[] $table_ids
 * @return array table id => int[] message ids
 */
function ws_canvas_tables_by_table(array $table_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $table_ids))));

    if (!ws_canvas_tables_ready() || empty($ids)) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT table_id, message_id FROM ws_canvas_tables WHERE table_id IN (" . implode(',', $ids) . ") ORDER BY id") as $row) {
        $out[(int) $row['table_id']][] = (int) $row['message_id'];
    }

    return $out;
}

/**
 * The canvases that use each table, as the person looking may see them:
 * only a live page in a channel they read, by its name and its place in
 * the channel. A canvas they do not reach is left out, as in the channel.
 *
 * @param array $viewer
 * @param int[] $table_ids
 * @return array table id => [{id, name, url}]
 */
function ws_canvas_uses($viewer, array $table_ids)
{
    $reached = array();
    $out = array();

    foreach (ws_canvas_tables_by_table($table_ids) as $table_id => $message_ids) {
        foreach ($message_ids as $message_id) {
            if (!array_key_exists($message_id, $reached)) {
                $message = ws_message($message_id);
                $reached[$message_id] = ws_canvas_page_reach($viewer, $message)
                    ? array('id' => $message_id, 'name' => ws_canvas_name($message),
                        'url' => 'workspace.php?channel=' . (int) $message['channel_id'] . '&message=' . $message_id)
                    : null;
            }

            if ($reached[$message_id] !== null) {
                $out[$table_id][] = $reached[$message_id];
            }
        }
    }

    return $out;
}

/**
 * A canvas's name: its page file's name without .html. Pure.
 *
 * @param array $message file_name
 * @return string
 */
function ws_canvas_name($message)
{
    // A canvas whose message carries its drawing has a .png file name
    // (ws_canvas_file_name()); one that carries its page an .html one.
    return (string) preg_replace('/\.(html?|png)$/i', '', (string) ($message['file_name'] ?? ''));
}

/**
 * The canvases as chips linking to each in its channel, at most $most
 * named and the rest counted ("+2"); '' for none. Pure but for the words.
 *
 * @param array[] $canvases ws_canvas_uses() of one table
 * @param int     $most
 * @return string HTML
 */
function ws_canvas_uses_html(array $canvases, $most = 3)
{
    if (empty($canvases)) {
        return '';
    }

    $chips = array();

    foreach (array_slice($canvases, 0, max(1, (int) $most)) as $canvas) {
        $chips[] = '<a class="badge badge-subtle theme-secondary text-decoration-none d-inline-flex align-items-center gap-1" href="' . h((string) $canvas['url']) . '">'
            . '<i class="bi bi-window-stack" aria-hidden="true"></i><span>' . h((string) $canvas['name']) . '</span></a>';
    }

    $more = count($canvases) - count($chips);

    if ($more > 0) {
        $chips[] = '<span class="pg-text-2 fg-secondary">' . '+' . (int) $more . '</span>';
    }

    return '<span class="d-inline-flex flex-wrap align-items-center gap-1">' . implode(' ', $chips) . '</span>';
}

/**
 * The texts of the card's tables.
 *
 * @return array key => text
 */
function ws_canvas_tables_js_strings()
{
    return array(
        'page_tables'       => lang('Tables it uses'),
        'page_table_read'   => lang('reads only'),
        'page_table_write'  => lang('reads, writes'),
        'page_table_hidden' => lang('A table you do not reach'),
        'page_bind'         => lang('Bind a table'),
        'page_bind_none'    => lang('You have no table you may change.'),
        'page_bind_read'    => lang('Read only'),
        'page_bind_write'   => lang('Read and write'),
        'page_unbind'       => lang('Remove'),
    );
}

/**
 * A cell as a data layer draws it: what the table's screen shows rather
 * than what the row stores. A money cell is its figure (1250 minor units
 * with two decimals is 12.5), a status its choice's label, a person or a
 * row link its name, a checkbox Yes or No, a lookup or rollup as the column
 * it shows; a text, number, formula, date or list cell stays as stored, so
 * a list keeps its items and a date sorts. Pure but for lang().
 *
 * @param array $column ws_wtable_columns() item
 * @param mixed $value  the stored cell
 * @param array $people user id => brief (name), for person and link cells
 * @return mixed
 */
function ws_canvas_data_cell($column, $value, $people = array())
{
    $type = (string) ($column['type'] ?? '');

    if (in_array($type, array('', 'text', 'number', 'formula', 'date', 'list'), true) || !function_exists('ws_wtable_export_cell')) {
        return $value;
    }

    $out = ws_wtable_export_cell($column, $value, $people);

    // A lookup of a date column comes back as the workbook's date.
    return is_array($out) ? (string) ($out['date'] ?? '') : $out;
}

/**
 * A table's rows as a data layer of the Design Canvas reads them: each
 * column by its name, each row's cells by column id as the table's screen
 * shows them (ws_canvas_data_cell()), in the table's order, 5000 rows at
 * most (pg_image_draw_data_max()). Pure but for lang().
 *
 * @param array $columns ws_wtable_columns()
 * @param array $rows    ws_wtable_rows(), lookups filled for the reader
 * @param array $people  user id => brief (name), for person and link cells
 * @return array columns {id: {name}}, rows [{cells}]
 */
function ws_canvas_data_rows_shape($columns, $rows, $people = array())
{
    $out = array('columns' => array(), 'rows' => array());

    foreach ((array) $columns as $id => $column) {
        $out['columns'][(string) $id] = array('name' => (string) ($column['name'] ?? ''));
    }

    foreach (array_slice(array_values((array) $rows), 0, 5000) as $row) {
        $cells = (is_array($row) && is_array($row['cells'] ?? null)) ? $row['cells'] : array();

        foreach ($cells as $id => $value) {
            if (isset($columns[$id]) && is_array($columns[$id])) {
                $cells[$id] = ws_canvas_data_cell($columns[$id], $value, $people);
            }
        }

        $out['rows'][] = array('cells' => $cells);
    }

    return $out;
}

/**
 * The one read of a data layer's rows, with the reader's rights: a table
 * they may not read (or that is gone) gives state refused, which the layer
 * draws as an empty board that says so. Lookups and rollups are worked
 * out for the reader, as on the table's own screen. A data layer writes
 * nothing to its table. Whether a canvas may name the table is its
 * caller's question.
 *
 * @param array $viewer
 * @param int   $table_id
 * @return array columns, rows (ws_canvas_data_rows_shape()); or state refused
 */
function ws_canvas_data_rows($viewer, $table_id)
{
    $table = (function_exists('ws_wtables_ready') && ws_wtables_ready() && ((int) $table_id > 0)) ? ws_wtable_for($viewer, (int) $table_id, 'view') : null;

    if (!$table) {
        return array('state' => 'refused');
    }

    $columns = ws_wtable_columns((int) $table['id']);
    $rows = ws_wtable_joined_fill($viewer, $columns, array_slice(ws_wtable_rows((int) $table['id'], $columns), 0, 5000));

    return ws_canvas_data_rows_shape($columns, $rows, ws_canvas_data_people($viewer, $columns, $rows));
}

/**
 * The names a data layer's person, row link and lookup cells are written
 * with, as the table's Excel download gathers them.
 *
 * @param array $viewer
 * @param array $columns ws_wtable_columns()
 * @param array $rows    ws_wtable_rows(), lookups filled for the reader
 * @return array user id => brief (name)
 */
function ws_canvas_data_people($viewer, $columns, $rows)
{
    $targets = ws_wtable_joined_targets($viewer, $columns);
    $ids = ws_wtable_lookup_person_ids($targets, $rows);

    foreach ($rows as $row) {
        foreach ($columns as $id => $column) {
            if ((($column['type'] ?? '') === 'person') && !empty($row['cells'][$id])) {
                $ids[] = (int) $row['cells'][$id];
            }
        }
    }

    return ws_wtable_people_with_lookups(ws_wtable_people_with_links(empty($ids) ? array() : ws_people(array_unique($ids)), ws_wtable_link_texts($viewer, $columns, $rows)), $targets);
}

/**
 * The tables a data layer an agent writes may name: a table id => its
 * column ids when the viewer may read it, else null
 * (ws_canvas_data_write_check()).
 *
 * @param array $viewer
 * @return callable
 */
function ws_canvas_data_table_resolver($viewer)
{
    return function ($table_id) use ($viewer) {
        $table = (function_exists('ws_wtables_ready') && ws_wtables_ready() && ((int) $table_id > 0)) ? ws_wtable_for($viewer, (int) $table_id, 'view') : null;

        return $table ? array_map('strval', array_keys((array) ws_wtable_columns((int) $table['id']))) : null;
    };
}
